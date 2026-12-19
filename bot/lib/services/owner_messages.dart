import 'package:nyxx/nyxx.dart';
import 'package:shiori/utils/config.dart';
import 'package:shiori/utils/database.dart';
import 'package:shiori/utils/reply.dart';

// Same as the dashboard's message page, so both look alike.
const _color = 0x5865F2;

// Embed descriptions may hold up to 4096 characters.
const ownerMessageMaxLength = 4000;

/// Sends [text] to the user with [userId] as a direct message from Shiori, the same way the
/// dashboard's message page does. Title, footer and button are in the user's bot language.
/// Returns false if the message couldn't be delivered, e.g. because their DMs are closed.
Future<bool> sendOwnerMessage(
    NyxxGateway client, Snowflake userId, String text) async {
  try {
    final support = supportInvite;
    final dm = await client.users.createDm(userId);
    await dm.sendMessage(MessageBuilder(
      allowedMentions: noMentions,
      embeds: [
        EmbedBuilder(
          color: DiscordColor(_color),
          title: await getUserString(userId, 'owner_message_title'),
          description: text.trim(),
          footer: EmbedFooterBuilder(
              text: await getUserString(userId, 'owner_message_footer')),
        ),
      ],
      components: [
        if (support != null && support.isNotEmpty)
          ActionRowBuilder(components: [
            ButtonBuilder.link(
                label: await getUserString(userId, 'invite_support'),
                url: Uri.parse(support)),
          ]),
      ],
    ));
    return true;
  } catch (_) {
    return false;
  }
}
