import 'package:nyxx/nyxx.dart';
import 'package:shiori/models/live_role_settings.dart';
import 'package:shiori/utils/database.dart';

final Map<Snowflake, (LiveRoleSettings?, DateTime)> _settingsCache = {};

/// Loads the server's live role settings and caches them for a while. Null if the live role is off.
Future<LiveRoleSettings?> _settings(Snowflake guildId) async {
  final cached = _settingsCache[guildId];
  if (cached != null &&
      DateTime.now().difference(cached.$2) < const Duration(minutes: 1)) {
    return cached.$1;
  }

  final connection = await getMySqlConnection();
  try {
    final rows = await connection.query(
        'SELECT `live_role`, `live_role_required` FROM `guilds` WHERE `id` = ? LIMIT 1;',
        [guildId.toString()]);
    final role = rows.isEmpty ? null : rows.first['live_role'] as String?;
    final required =
        rows.isEmpty ? null : rows.first['live_role_required'] as String?;
    final settings = role == null
        ? null
        : LiveRoleSettings(Snowflake.parse(role),
            required == null ? null : Snowflake.parse(required));
    _settingsCache[guildId] = (settings, DateTime.now());
    return settings;
  } finally {
    await connection.close();
  }
}

/// Gives members the live role while they stream and takes it away afterwards.
/// If the server set a required role, only members with that role get it.
void setupLiveRoleHandler(NyxxGateway client) {
  client.onPresenceUpdate.listen((event) async {
    final guildId = event.guildId;
    final userId = event.user?.id;
    if (guildId == null || userId == null || event.activities == null) return;

    try {
      final settings = await _settings(guildId);
      if (settings == null) return;

      final streaming = event.activities!
          .any((activity) => activity.type == ActivityType.streaming);

      final member = await client.guilds[guildId].members.get(userId);
      if (member.user?.isBot ?? false) return;

      final hasRole = member.roleIds.contains(settings.role);
      final allowed = settings.required == null ||
          member.roleIds.contains(settings.required);

      if (streaming && allowed && !hasRole) {
        await member.addRole(settings.role,
            auditLogReason: 'Started streaming');
      } else if ((!streaming || !allowed) && hasRole) {
        await member.removeRole(settings.role,
            auditLogReason: 'Stopped streaming');
      }
    } catch (e) {
      print('Error in live role handler: $e');
    }
  });
}
