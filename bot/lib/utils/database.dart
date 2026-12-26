import 'dart:convert';
import 'dart:io';

import 'package:mysql1/mysql1.dart';
import 'package:nyxx/nyxx.dart';
import 'package:shiori/utils/config.dart';
import 'package:shiori/utils/connection_pool.dart';
import 'package:yaml/yaml.dart';

/// How long a server's data is kept after the bot left it.
const _leftGuildRetention = Duration(days: 30);

// The language file doesn't change while the bot runs, so it's parsed once instead of for every text.
YamlMap? _languages;

/// Looks up a text in the language file, falling back to English.
Future<String> _translation(String language, String key) async {
  final languages = _languages ??= loadYaml(await File(
          '${Directory.current.path}/lib/utils/languages.yaml')
      .readAsString()) as YamlMap;

  return languages[language]?[key] ?? languages['en_us'][key] ?? '';
}

/// Creates the server's settings row if it's missing, e.g. after a reset in the dashboard.
/// If the bot is back on a server it had left, the server's data is no longer due for deletion.
Future<void> checkForDatabase(PartialGuild guild) async {
  try {
    // Discord forgets the bot's nickname when it leaves, so it has to be set again after a return.
    // MySQL runs the assignments in order, that's why left_at is cleared last.
    await withConnection((connection) => connection.query(
        'INSERT INTO `guilds` (`id`) VALUES (?) ON DUPLICATE KEY UPDATE '
        '`bot_nickname_set` = IF(`left_at` IS NULL, `bot_nickname_set`, 0), `left_at` = NULL;',
        [guild.id.toString()]));
  } catch (e) {
    print('Error in checkForDatabase: $e');
  }
}

/// Remembers when the bot left a server. Its data is deleted by [clearOldGuilds] once
/// [_leftGuildRetention] is over, so it's still there if the bot is added again before that.
Future<void> markGuildLeft(Snowflake guildId) => withConnection((connection) =>
    connection.query(
        'INSERT INTO `guilds` (`id`, `left_at`) VALUES (?, UTC_TIMESTAMP()) '
        'ON DUPLICATE KEY UPDATE `left_at` = COALESCE(`left_at`, UTC_TIMESTAMP());',
        [guildId.toString()]));

/// Deletes the data of a server the bot left. Server levels are kept in case the bot is added again.
/// The settings row goes last, so an interrupted deletion is tried again.
Future<void> deleteGuildData(Snowflake guildId) =>
    withConnection((connection) async {
      final id = guildId.toString();
      await connection.query(
          'DELETE FROM `ticket_messages` WHERE `ticket_id` IN (SELECT `id` FROM `tickets` WHERE `guild` = ?);',
          [id]);
      await connection.query(
          'DELETE FROM `guild_event_invites` WHERE `event_id` IN (SELECT `id` FROM `guild_events` WHERE `guild` = ?);',
          [id]);
      for (final table in [
        'stream_subscriptions',
        'mod_cases',
        'mod_actions',
        'warn_rules',
        'verifications',
        'tickets',
        'ticket_types',
        'unban_appeals',
        'starboard_posts',
        'server_tags',
        'tag_guild_blocks',
        'guild_events',
      ]) {
        await connection.query('DELETE FROM `$table` WHERE `guild` = ?;', [id]);
      }
      await connection.query('DELETE FROM `guilds` WHERE `id` = ?;', [id]);
    });

/// A text in the user's bot language. Creates the user's row with the default language if needed.
Future<String> getString(User user, String dbString) async {
  final connection = await getMySqlConnection();

  try {
    final userId = user.id.toString();

    final results = await connection
        .query('SELECT * FROM `users` WHERE `id` = ? LIMIT 1;', [userId]);

    String language;

    if (results.isEmpty) {
      if (user.isBot) return '';

      language = 'en_us';
      await connection.query(
          'INSERT INTO `users` (`id`, `language`, `color`) VALUES (?, ?, ?);',
          [userId, language, '#7289da']);
    } else {
      final blobData = results.first['language'];
      List<int> languageBytes =
          blobData is Blob ? blobData.toBytes() : blobData;
      language = utf8.decode(languageBytes);
    }

    return await _translation(language, dbString);
  } catch (e) {
    print('Error in getString: $e');
  } finally {
    await connection.close();
  }

  return '';
}

/// A text in the user's bot language, English if they never picked one.
/// Unlike [getString] it doesn't create a row for the user.
Future<String> getUserString(Snowflake userId, String key) async {
  try {
    final language = await withConnection((connection) async {
      final rows = await connection.query(
          'SELECT `language` FROM `users` WHERE `id` = ? LIMIT 1;',
          [userId.toString()]);
      return rows.isEmpty ? null : textOrNull(rows.first['language']);
    });
    return await _translation(
        language == null || language.isEmpty ? 'en_us' : language, key);
  } catch (e) {
    print('Error in getUserString: $e');
    return _translation('en_us', key);
  }
}

/// A text in the server's language, English if it has none or the database can't be reached.
Future<String> getGuildString(String guildId, String key) async {
  try {
    final language = await withConnection((connection) async {
      final rows = await connection.query(
          'SELECT `language` FROM `guilds` WHERE `id` = ? LIMIT 1;', [guildId]);
      return rows.isEmpty ? null : textOrNull(rows.first['language']);
    });
    return await _translation(
        language == null || language.isEmpty ? 'en_us' : language, key);
  } catch (e) {
    print('Error in getGuildString: $e');
    return _translation('en_us', key);
  }
}

/// Deletes the data of servers the bot left more than [_leftGuildRetention] ago. Servers it was removed from
/// while it was offline (Discord answers 403 or 404) are only marked as left now.
Future<void> clearOldGuilds(NyxxGateway client) async {
  try {
    final rows = await withConnection((connection) => connection.query(
        'SELECT `id`, `left_at` IS NOT NULL AS `is_left`, '
        '`left_at` <= UTC_TIMESTAMP() - INTERVAL ${_leftGuildRetention.inDays} DAY AS `expired` FROM `guilds`;'));

    for (final row in rows) {
      final guildId = Snowflake.parse(textValue(row['id']));
      try {
        final guild = await client.guilds.fetch(guildId);
        if (row['is_left'] == 1) await checkForDatabase(guild);
      } on HttpResponseError catch (e) {
        if (e.statusCode != 403 && e.statusCode != 404) continue;
        if (row['expired'] == 1) {
          await deleteGuildData(guildId);
        } else {
          await markGuildLeft(guildId);
        }
      }
    }
  } catch (e) {
    print('Error in clearOldGuilds: $e');
  }
}

final _pool = ConnectionPool(() => MySqlConnection.connect(ConnectionSettings(
    host: env['db_host']!,
    port: int.tryParse(env['db_port'] ?? '') ?? 3306,
    user: env['db_user'],
    password: env['db_password'],
    db: env['db_name'],
    timeout: const Duration(seconds: 30))));

/// Borrows a database connection from the pool. It has to be closed after use, which gives it back.
Future<MySqlConnection> getMySqlConnection() => _pool.acquire();

/// Borrows a database connection for [action] and always gives it back afterwards.
Future<T> withConnection<T>(
  Future<T> Function(MySqlConnection connection) action,
) async {
  final connection = await getMySqlConnection();
  try {
    return await action(connection);
  } finally {
    await connection.close();
  }
}

/// Turns a database value into text. Text columns can come back as a [Blob].
String textValue(Object? value) => switch (value) {
      Blob blob => utf8.decode(blob.toBytes()),
      null => '',
      _ => value.toString(),
    };

String? textOrNull(Object? value) => value == null ? null : textValue(value);
