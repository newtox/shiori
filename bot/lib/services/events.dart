import 'package:mysql1/mysql1.dart';
import 'package:nyxx/nyxx.dart';
import 'package:nyxx_commands/nyxx_commands.dart';
import 'package:nyxx_extensions/nyxx_extensions.dart';
import 'package:shiori/commands/configuration/announcements.dart';
import 'package:shiori/commands/configuration/autorole.dart';
import 'package:shiori/commands/configuration/color.dart';
import 'package:shiori/commands/configuration/language.dart';
import 'package:shiori/commands/configuration/setup.dart';
import 'package:shiori/commands/developer/system.dart';
import 'package:shiori/commands/events/event.dart';
import 'package:shiori/commands/fun/eightball.dart';
import 'package:shiori/commands/fun/someone.dart';
import 'package:shiori/commands/general/generate.dart';
import 'package:shiori/commands/general/info.dart';
import 'package:shiori/commands/general/invite.dart';
import 'package:shiori/commands/general/ping.dart';
import 'package:shiori/commands/general/vote.dart';
import 'package:shiori/commands/image/neko.dart';
import 'package:shiori/commands/image/waifu.dart';
import 'package:shiori/commands/levels/levels.dart';
import 'package:shiori/commands/levels/slots.dart';
import 'package:shiori/commands/moderation/lock.dart';
import 'package:shiori/commands/moderation/mod.dart';
import 'package:shiori/commands/roleplay/roleplay.dart';
import 'package:shiori/commands/tags/tag.dart';
import 'package:shiori/commands/tickets/ticket.dart';
import 'package:shiori/services/blacklist.dart';
import 'package:shiori/services/client_language.dart';
import 'package:shiori/services/levels.dart';
import 'package:shiori/services/nickname.dart';
import 'package:shiori/services/premium.dart';
import 'package:shiori/services/protection.dart';
import 'package:shiori/utils/config.dart';
import 'package:shiori/utils/database.dart';
import 'package:shiori/utils/functions.dart';
import 'package:shiori/utils/reply.dart';

const _modalCommands = {'tag create', 'tag edit', 'system eval', 'system message'};

const _joinColor = '#57f287';

const _leaveColor = '#ed4245';

const _commandColor = '#7289da';

const _removalCheckDelay = Duration(seconds: 3);

const _removalWindow = Duration(seconds: 30);

final Set<Snowflake> currentGuildIds = {};

late DateTime botStartTime;

bool isBotReady = false;

final Map<Snowflake, (String, int)> _knownGuilds = {};

/// Posts a colored line to the bot's own log channel, e.g. when it joins a server.
Future<void> _sendLog(NyxxGateway client, String color, String text) async {
  final channel = await client.channels[logChannel].get();
  if (channel is! TextChannel) return;

  await channel.sendMessage(MessageBuilder(
    allowedMentions: noMentions,
    embeds: [
      EmbedBuilder(
        timestamp: DateTime.now().toUtc(),
        color: DiscordColor.parseHexString(color),
        description: text,
      )
    ],
  ));
}

/// The username, with the display name in brackets if it is different.
String _userLabel(User? user) {
  if (user == null) return '';
  final name = user.globalName;
  return name == null || name == user.username
      ? user.username
      : '${user.username} ($name)';
}

/// Whether a member who left was banned or kicked, so no goodbye message is sent for them.
/// Waits a moment first, because the ban or kick shows up a little later than the leave.
Future<bool> _removedByModerator(Guild guild, Snowflake userId) async {
  await Future.delayed(_removalCheckDelay);

  try {
    await guild.manager.fetchBan(guild.id, userId);
    return true;
  } catch (_) {}

  try {
    final kicks =
        await guild.auditLogs.list(type: AuditLogEvent.memberKick, limit: 10);
    final since = DateTime.now().subtract(_removalWindow);
    return kicks.any((entry) =>
        entry.targetId == userId && entry.id.timestamp.isAfter(since));
  } catch (e) {
    print('Checking the audit log for a kick failed: $e');
    return false;
  }
}

/// Registers the checks and listeners that run around every command.
CommandsPlugin setupCommandHandler(CommandsPlugin commands) {
  commands.check(blacklistCheck);
  commands.check(clientLanguageCheck);

  commands.addCommand(announcements);
  commands.addCommand(autorole);
  commands.addCommand(color);
  commands.addCommand(language);
  commands.addCommand(setup);

  commands.addCommand(system);

  commands.addCommand(eightball);
  commands.addCommand(generate);
  commands.addCommand(someone);

  commands.addCommand(info);
  commands.addCommand(invite);
  commands.addCommand(ping);
  commands.addCommand(vote);

  commands.addCommand(neko);
  commands.addCommand(waifu);

  commands.addCommand(background);
  commands.addCommand(bar);
  commands.addCommand(credits);
  commands.addCommand(daily);
  commands.addCommand(frame);
  commands.addCommand(leaderboard);
  commands.addCommand(pay);
  commands.addCommand(profile);
  commands.addCommand(shop);
  commands.addCommand(slots);

  commands.addCommand(lock);
  commands.addCommand(mod);

  commands.addCommand(event);

  commands.addCommand(tag);
  commands.addCommand(ticket);

  commands.addCommand(roleplay);

  return commands;
}

/// Runs once the bot is connected: on the first connect it remembers the start time and syncs
/// Discord store purchases, then it sets the status and removes data of servers the bot was removed from.
void setupReadyHandler(NyxxGateway client) async {
  client.onReady.listen((event) async {
    if (!isBotReady) {
      botStartTime = DateTime.now();
      isBotReady = true;
      syncEntitlements(client);
    }

    print(
        'Client logged in as ${event.user.username} with ${event.guilds.length} guilds on ${event.totalShards} shards.');
    currentGuildIds.addAll(event.guilds.map((guild) => guild.id));

    randomStatus(event);
    clearOldGuilds(client);
  });
}

/// Handles joining a server: leaves blacklisted ones, creates the settings row,
/// sets the nickname and logs new servers. Servers the bot was already on are only prepared, not logged.
void setupGuildCreateHandler(NyxxGateway client) async {
  client.onGuildCreate.listen((event) async {
    try {
      if (event is! GuildCreateEvent) return;

      final guild = event.guild;
      if (await leaveIfBlacklisted(client, guild.id)) return;
      _knownGuilds[guild.id] = (guild.name, event.memberCount);
      await checkForDatabase(guild);
      await applyJapaneseNickname(client, event);

      if (currentGuildIds.contains(guild.id)) {
        return;
      }
      currentGuildIds.add(guild.id);

      await _sendLog(client, _joinColor,
          'Joined Server: ${guild.name} which has ${event.memberCount} members.');
    } catch (e) {
      print('Error in setupGuildCreateHandler: $e');
    }
  });
}

/// Handles a new member: runs the join protection first, then gives the autorole
/// (not while they still have to verify) and sends the welcome message.
void setupGuildMemberAddHandler(NyxxGateway client) async {
  client.onGuildMemberAdd.listen((event) async {
    final connection = await getMySqlConnection();

    try {
      final fullGuild = await client.guilds.get(event.guild.id);

      final result = await connection.query(
          'SELECT * FROM `guilds` WHERE `id` = ? LIMIT 1;',
          [fullGuild.id.toString()]);

      final protection = await protectJoin(client, fullGuild, event.member);
      if (protection.removed) return;

      if (result.isNotEmpty) {
        var guildSettings = result.first;

        if (guildSettings['autorole'] != null && !protection.verifying) {
          try {
            await event.member
                .addRole(Snowflake(int.parse(guildSettings['autorole'])));
          } catch (e) {
            print('Failed to add autorole: $e');
            return;
          }
        }

        if (guildSettings['welcome_msg'] != null &&
            guildSettings['welcome_channel'] != null) {
          final welcomeChannelId =
              Snowflake(int.parse(guildSettings['welcome_channel']));
          final welcomeChannel = await client.channels[welcomeChannelId].get();

          if (welcomeChannel is TextChannel) {
            String welcomeMessage = (guildSettings['welcome_msg'] as Blob?)
                    ?.toString()
                    .replaceAll(
                        '&user', escapeMarkdown(_userLabel(event.member.user)))
                    .replaceAll('&server', fullGuild.name)
                    .replaceAll('&mention', "<@${event.member.id}>") ??
                'Default message if welcome_msg is null';

            try {
              await welcomeChannel
                  .sendMessage(MessageBuilder(content: welcomeMessage));
              return;
            } catch (e) {
              print('Failed to send welcome message: $e');
              return;
            }
          } else {
            print(
                'Welcome channel not found or not a text channel: $welcomeChannelId');
            return;
          }
        }
      }
    } catch (e) {
      print('Error in setupGuildMemberAddHandler: $e');
      return;
    } finally {
      await connection.close();
    }
  });
}

/// Sends the goodbye message when a member leaves, unless a moderator kicked or banned them.
void setupGuildMemberRemoveHandler(NyxxGateway client) async {
  client.onGuildMemberRemove.listen((event) async {
    final connection = await getMySqlConnection();

    try {
      if (client.guilds.cache.containsKey(event.guild.id)) {
        final fullGuild = await client.guilds.get(event.guild.id);

        final result = await connection.query(
            'SELECT * FROM `guilds` WHERE `id` = ? LIMIT 1;',
            [fullGuild.id.toString()]);

        if (result.isNotEmpty) {
          var guildSettings = result.first;

          if (guildSettings['bye_msg'] != null &&
              guildSettings['bye_channel'] != null) {
            final byeChannelId =
                Snowflake(int.parse(guildSettings['bye_channel']));
            final byeChannel = await client.channels[byeChannelId].get();

            if (byeChannel is TextChannel) {
              if (await _removedByModerator(fullGuild, event.user.id)) return;

              String byeMessage = (guildSettings['bye_msg'] as Blob?)
                      ?.toString()
                      .replaceAll(
                          '&user', escapeMarkdown(_userLabel(event.user)))
                      .replaceAll('&server', fullGuild.name)
                      .replaceAll('&mention', '<@${event.user.id}>') ??
                  'Default message if bye_msg is null';

              try {
                await byeChannel
                    .sendMessage(MessageBuilder(content: byeMessage));
                return;
              } catch (e) {
                print('Failed to send message: $e');
                return;
              }
            } else {
              print('Channel not found or not a text channel: $byeChannelId');
              return;
            }
          }
        }
      }
    } catch (e) {
      print('Error in setupGuildMemberRemoveHandler: $e');
      return;
    } finally {
      await connection.close();
    }
  });
}

/// Logs when the bot leaves a server. Servers that are only unavailable during a Discord outage are skipped.
void setupGuildDeleteHandler(NyxxGateway client) async {
  client.onGuildDelete.listen((event) async {
    try {
      if (event.isUnavailable) return;

      final id = event.guild.id;
      final known = _knownGuilds.remove(id);
      currentGuildIds.remove(id);

      final name = event.deletedGuild?.name ?? known?.$1 ?? id.toString();
      final members = known == null ? '' : ' which had ${known.$2} members';
      await _sendLog(client, _leaveColor, 'Left Server: $name$members.');
    } catch (e) {
      print('Error in setupGuildDeleteHandler: $e');
    }
  });
}

/// Answers command errors with a fitting message, e.g. wrong input, blacklisted user or a failed check.
void setupErrorHandler(CommandsPlugin commands) async {
  commands.onCommandError.listen((error) async {
    if (error is ConverterFailedException) {
      if (error.context case CommandContext context) {
        await replyErrorText(context, codeBlock(error.input.remaining, 'sh'));
        return;
      }
    } else if (error is CheckFailedException) {
      if (error.context case CommandContext context) {
        if (error.failed.name == blacklistCheckName) {
          await replyError(context, 'blacklisted');
          return;
        }
        await replyException(context, error);
        return;
      }
    } else {
      print('Uncaught error: $error');
      return;
    }
  });
}

/// Prepares every command: creates the server's settings row if needed and acknowledges
/// the interaction right away, unless the command opens a modal.
void setupCommandPreCallHandler(
    CommandsPlugin commands, NyxxGateway client) async {
  commands.onPreCall.listen((context) async {
    try {
      if (context.channel.type == ChannelType.guildText) {
        final fullGuild = await client.guilds.get(context.guild!.id);
        await checkForDatabase(fullGuild);
      }

      final opensModal = context is ChatContext &&
          _modalCommands.contains(context.command.fullName);
      if (context is InteractionInteractiveContext && !opensModal) {
        await (context as InteractionInteractiveContext).acknowledge();
      }
    } catch (e) {
      print('Error in setupCommandPreCallHandler: $e');
      return;
    }
  });
}

/// Logs every used command to the log channel, except the owner's.
void setupCommandPostCallHandler(
    CommandsPlugin commands, NyxxGateway client) async {
  commands.onPostCall.listen((context) async {
    countCommand(client, context);

    try {
      if (context.user.id == ownerId) return;

      final user = context.user;
      final command = context is ChatContext
          ? context.command.fullName
          : context.command.name;
      await _sendLog(client, _commandColor,
          '${user.globalName ?? user.username} (${user.id}) executed ${bold(command)}.');
    } catch (e) {
      print('Error in setupCommandPostCallHandler: $e');
    }
  });
}
