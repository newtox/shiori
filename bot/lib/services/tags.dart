import 'dart:math';

import 'package:nyxx/nyxx.dart';
import 'package:nyxx_extensions/nyxx_extensions.dart';
import 'package:nyxx_commands/nyxx_commands.dart';
import 'package:shiori/models/server_tag.dart';
import 'package:shiori/models/tag.dart';
import 'package:shiori/utils/config.dart';
import 'package:shiori/utils/database.dart';

final tagNamePattern = RegExp(r'^[a-z0-9_-]{1,32}$');

final _invitePattern = RegExp(
  r'(discord\.gg|discord(app)?\.com/invite|dsc\.gg)/[A-Za-z0-9-]+',
  caseSensitive: false,
);

final _massMentionPattern = RegExp(r'@(everyone|here)|<@[!&]?\d+>|&mention');

/// Autocomplete choices for tag names, most used first. With [ownOnly] only the user's own tags.
Future<Iterable<CommandOptionChoiceBuilder<String>>> _autocomplete(
  AutocompleteContext context, {
  required bool ownOnly,
}) async {
  try {
    final query = '${context.currentValue.toLowerCase()}%';
    return await withConnection((connection) async {
      final results = await connection.query(
        ownOnly
            ? 'SELECT `name` FROM `tags` WHERE `owner` = ? AND `name` LIKE ? ORDER BY `uses` DESC LIMIT 25;'
            : 'SELECT `name` FROM `tags` WHERE `name` LIKE ? ORDER BY `uses` DESC LIMIT 25;',
        [if (ownOnly) context.user.id.toString(), query],
      );
      return results.map(
        (row) => CommandOptionChoiceBuilder(
          name: row['name'] as String,
          value: row['name'] as String,
        ),
      );
    });
  } catch (e) {
    print('Error in tag autocomplete: $e');
    return const [];
  }
}

/// The server's own tag names that match the query, most used first.
Future<List<String>> _serverTagNames(Snowflake guild, String query) =>
    withConnection((connection) async {
      final results = await connection.query(
        'SELECT `name` FROM `server_tags` WHERE `guild` = ? AND `name` LIKE ? ORDER BY `uses` DESC LIMIT 25;',
        [guild.toString(), query],
      );
      return results.map((row) => row['name'] as String).toList();
    });

/// Loads a server tag by name, or null if the server has none with that name.
Future<ServerTag?> findServerTag(Snowflake guild, String name) =>
    withConnection((connection) async {
      final results = await connection.query(
        'SELECT `id`, `name`, `content` FROM `server_tags` WHERE `guild` = ? AND `name` = ? LIMIT 1;',
        [guild.toString(), name.toLowerCase()],
      );
      return results.isEmpty ? null : ServerTag.fromRow(results.first);
    });

Future<void> countServerTagUse(ServerTag tag) => withConnection(
      (connection) => connection.query(
        'UPDATE `server_tags` SET `uses` = `uses` + 1 WHERE `id` = ?;',
        [tag.id],
      ),
    );

/// Loads a global tag by name, or null if there is none.
Future<Tag?> findTag(String name) => withConnection((connection) async {
      final results = await connection.query(
        'SELECT * FROM `tags` WHERE `name` = ? LIMIT 1;',
        [name.toLowerCase()],
      );
      return results.isEmpty ? null : Tag.fromRow(results.first);
    });

Future<int> countTags(Snowflake owner) => withConnection((connection) async {
      final results = await connection.query(
        'SELECT COUNT(*) AS `count` FROM `tags` WHERE `owner` = ?;',
        [owner.toString()],
      );
      return results.first['count'] as int;
    });

/// How many tags the user may own: the free limit plus the bought slots, capped at the maximum.
Future<int> tagLimit(Snowflake owner) => withConnection((connection) async {
      final results = await connection.query(
        'SELECT `tag_slots` FROM `users` WHERE `id` = ? LIMIT 1;',
        [owner.toString()],
      );
      final slots =
          results.isEmpty ? 0 : (results.first['tag_slots'] as int? ?? 0);
      return min(maxTagLimit, freeTagLimit + slots * tagSlotSize);
    });

/// Buys one more batch of tag slots with credits. Returns null on success, otherwise a translation key.
Future<String?> buyTagSlots(Snowflake owner) =>
    withConnection((connection) async {
      final userId = owner.toString();
      await connection.query(
        'INSERT IGNORE INTO `users` (`id`, `language`, `color`) VALUES (?, ?, ?);',
        [userId, 'en_us', '#7289da'],
      );
      final current = await connection.query(
        'SELECT `tag_slots` FROM `users` WHERE `id` = ?;',
        [userId],
      );
      final slots = current.first['tag_slots'] as int? ?? 0;
      if (freeTagLimit + slots * tagSlotSize >= maxTagLimit) {
        return 'tag_slots_max';
      }
      final paid = await connection.query(
        'UPDATE `users` SET `credits` = `credits` - ?, `tag_slots` = `tag_slots` + 1 '
        'WHERE `id` = ? AND `credits` >= ? AND `tag_slots` = ?;',
        [tagSlotPrice, userId, tagSlotPrice, slots],
      );
      if ((paid.affectedRows ?? 0) == 0) return 'tag_slots_not_enough';
      await connection.query(
        'INSERT INTO `credit_transactions` (`user`, `amount`, `reason`, `created_at`) VALUES (?, ?, ?, UTC_TIMESTAMP());',
        [userId, -tagSlotPrice, 'tag_slots'],
      );
      return null;
    });

/// Whether a global tag may be used on the server: tags must be on and the tag not blocked there.
/// Outside of servers every tag is allowed.
Future<bool> isTagAllowedInGuild(Tag tag, Snowflake? guild) async {
  if (guild == null) return true;
  return withConnection((connection) async {
    final settings = await connection.query(
      'SELECT `tags_enabled` FROM `guilds` WHERE `id` = ? LIMIT 1;',
      [guild.toString()],
    );
    if (settings.isNotEmpty && settings.first['tags_enabled'] == 0) {
      return false;
    }
    final blocked = await connection.query(
      'SELECT 1 FROM `tag_guild_blocks` WHERE `guild` = ? AND `tag_id` = ? LIMIT 1;',
      [guild.toString(), tag.id],
    );
    return blocked.isEmpty;
  });
}

/// Checks the content of a tag. Returns the translation key of the first problem
/// (empty, server invite or mass mention), or null if the content is fine.
String? tagContentProblem(String content) {
  if (content.trim().isEmpty) return 'tag_content_empty';
  if (_invitePattern.hasMatch(content)) return 'tag_content_invite';
  if (_massMentionPattern.hasMatch(content)) return 'tag_content_mention';
  return null;
}

bool isTagOwnerOrBotOwner(Tag tag, User user) =>
    tag.owner == user.id || user.id == ownerId;

/// Fills in the placeholders of a tag: &user, &mention, &server and &membercount.
/// The server is only loaded if the content needs it.
Future<String> fillTagPlaceholders(String content, ChatContext context) async {
  var result = content
      .replaceAll('&mention',
          escapeMarkdown(context.user.globalName ?? context.user.username))
      .replaceAll('&user',
          escapeMarkdown(context.user.globalName ?? context.user.username));

  if (context.guild != null &&
      (result.contains('&server') || result.contains('&membercount'))) {
    final guild = await context.client.guilds.fetch(
      context.guild!.id,
      withCounts: true,
    );
    result = result.replaceAll('&server', guild.name).replaceAll(
          '&membercount',
          (guild.approximateMemberCount ?? 0).toString(),
        );
  } else {
    result = result.replaceAll('&server', '').replaceAll('&membercount', '');
  }
  return result;
}

Future<Iterable<CommandOptionChoiceBuilder<String>>> allTags(
  AutocompleteContext context,
) =>
    _autocomplete(context, ownOnly: false);

Future<Iterable<CommandOptionChoiceBuilder<String>>> ownTags(
  AutocompleteContext context,
) =>
    _autocomplete(context, ownOnly: true);

/// Autocomplete choices for /tag show: the server's own tags first, then global tags.
Future<Iterable<CommandOptionChoiceBuilder<String>>> shownTags(
  AutocompleteContext context,
) async {
  final guild = context.guild;
  final global = await _autocomplete(context, ownOnly: false);
  if (guild == null) return global;

  try {
    final names = await _serverTagNames(
      guild.id,
      '${context.currentValue.toLowerCase()}%',
    );
    final seen = names.toSet();
    return [
      ...names.map(
        (name) => CommandOptionChoiceBuilder(name: name, value: name),
      ),
      ...global.where((choice) => !seen.contains(choice.value)),
    ].take(25);
  } catch (e) {
    print('Error in server tag autocomplete: $e');
    return global;
  }
}
