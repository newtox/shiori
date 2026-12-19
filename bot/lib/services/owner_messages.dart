import 'dart:convert';

import 'package:crypto/crypto.dart';
import 'package:http/http.dart' as http;
import 'package:nyxx/nyxx.dart';
import 'package:shiori/utils/config.dart';
import 'package:shiori/utils/database.dart';
import 'package:shiori/utils/reply.dart';

// Must match OwnerMessenger::MAX_LENGTH in the dashboard, which checks it again.
const ownerMessageMaxLength = 2000;

// Custom IDs of the buttons the dashboard puts under the messages, see OwnerMessenger.
const _replyButton = 'owner_reply';
const _answerPrefix = 'owner_answer:';

const _timeout = Duration(seconds: 30);

enum MessageResult { delivered, notDelivered, notAllowed, tooMany, unavailable }

/// Hands a message to the dashboard, which translates, sends and saves it, so messages look the same
/// whether they were written in Discord or on the dashboard. [toOwner] is true for a user's reply,
/// false for a message from the owner to the user with [userId]. The request is signed with the bot token.
Future<MessageResult> passOwnerMessage({
  required bool toOwner,
  required Snowflake userId,
  required String text,
  String? userName,
}) async {
  final base = dashboardUrl;
  if (base == null) return MessageResult.unavailable;

  final body = jsonEncode({
    'time': DateTime.now().millisecondsSinceEpoch ~/ 1000,
    'direction': toOwner ? 'to_owner' : 'to_user',
    'user': userId.toString(),
    'user_name': userName,
    'text': text.trim(),
  });
  final signature =
      Hmac(sha256, utf8.encode(botToken)).convert(utf8.encode(body)).toString();

  try {
    final response = await http
        .post(
          Uri.parse('$base/internal/messages'),
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Shiori-Signature': signature,
          },
          body: body,
        )
        .timeout(_timeout);
    return switch (response.statusCode) {
      200 => jsonDecode(response.body)['delivered'] == true
          ? MessageResult.delivered
          : MessageResult.notDelivered,
      403 => MessageResult.notAllowed,
      429 => MessageResult.tooMany,
      _ => MessageResult.unavailable,
    };
  } catch (e) {
    print('Passing an owner message to the dashboard failed: $e');
    return MessageResult.unavailable;
  }
}

/// Shortens the title to what Discord accepts for modals, at most 45 characters.
String modalTitle(String title) =>
    title.length > 45 ? '${title.substring(0, 44)}…' : title;

/// A modal with one paragraph field called text.
ModalBuilder ownerMessageModal(String customId, String title, String label) =>
    ModalBuilder(
      customId: customId,
      title: modalTitle(title),
      components: [
        ActionRowBuilder(components: [
          TextInputBuilder(
            customId: 'text',
            style: TextInputStyle.paragraph,
            label: label,
            maxLength: ownerMessageMaxLength,
            isRequired: true,
          ),
        ]),
      ],
    );

/// Handles the reply button under owner messages and the answer button under replies the owner gets:
/// both open a modal, and its text goes to the dashboard. Only the owner can use the answer button.
void setupOwnerMessageHandlers(NyxxGateway client) {
  client.onMessageComponentInteraction.listen((event) async {
    final interaction = event.interaction;
    final customId = interaction.data.customId;
    final user = interaction.member?.user ?? interaction.user;
    if (user == null) return;

    try {
      if (customId == _replyButton) {
        // Both texts at once, because Discord only waits 3 seconds for the modal.
        final [title, label] = await Future.wait([
          getUserString(user.id, 'owner_reply_modal'),
          getUserString(user.id, 'owner_reply_label'),
        ]);
        await interaction.respondModal(
            ownerMessageModal(_replyButton, title, label));
      } else if (customId.startsWith(_answerPrefix) && user.id == ownerId) {
        final target = await client.users
            .get(Snowflake.parse(customId.substring(_answerPrefix.length)));
        final [title, label] = await Future.wait([
          localized(user, 'system_message_modal',
              {'&user': target.globalName ?? target.username}),
          getString(user, 'system_message_label'),
        ]);
        await interaction.respondModal(
            ownerMessageModal(customId, title, label));
      }
    } catch (e) {
      print('Error in owner message button $customId: $e');
    }
  });

  client.onModalSubmitInteraction.listen((event) async {
    final interaction = event.interaction;
    final customId = interaction.data.customId;
    final isReply = customId == _replyButton;
    if (!isReply && !customId.startsWith(_answerPrefix)) return;
    final user = interaction.member?.user ?? interaction.user;
    if (user == null || (!isReply && user.id != ownerId)) return;

    try {
      await interaction.acknowledge(isEphemeral: true);
      final text = modalText(interaction);
      final String reply;
      if (isReply) {
        final result = await passOwnerMessage(
          toOwner: true,
          userId: user.id,
          userName: user.globalName ?? user.username,
          text: text,
        );
        reply = await getUserString(
            user.id,
            switch (result) {
              MessageResult.delivered => 'owner_reply_sent',
              MessageResult.tooMany => 'owner_reply_limit',
              _ => 'owner_reply_failed',
            });
      } else {
        final targetId =
            Snowflake.parse(customId.substring(_answerPrefix.length));
        final result = await passOwnerMessage(
            toOwner: false, userId: targetId, text: text);
        reply = await localized(user, ownerResultKey(result),
            {'&user': '<@$targetId>'});
      }
      await interaction.updateOriginalResponse(MessageUpdateBuilder(
          content: reply, allowedMentions: noMentions));
    } catch (e) {
      print('Error in owner message modal $customId: $e');
    }
  });
}

/// The language key that tells the owner how sending a message went.
String ownerResultKey(MessageResult result) => switch (result) {
      MessageResult.delivered => 'system_message_sent',
      MessageResult.notDelivered => 'system_message_failed',
      _ => 'system_message_unavailable',
    };

/// The text a user typed into the modal from [ownerMessageModal].
String modalText(ModalSubmitInteraction interaction) {
  for (final row in interaction.data.components) {
    final inputs = row is SubmittedActionRowComponent ? row.components : [row];
    for (final input in inputs) {
      if (input is SubmittedTextInputComponent && input.customId == 'text') {
        return input.value ?? '';
      }
    }
  }
  return '';
}
