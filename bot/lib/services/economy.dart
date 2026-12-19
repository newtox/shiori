import 'dart:math';

import 'package:mysql1/mysql1.dart';
import 'package:shiori/models/economy.dart';

export 'package:shiori/models/economy.dart';

/// The XP needed to get from [level] to the next level.
int xpToNext(int level) => 100 * level + 100;

/// Works out the level from the total XP, plus the XP inside the current level and what this level needs.
LevelProgress levelFromXp(int xp) {
  var level = 1;
  var rest = max(0, xp);
  while (rest >= xpToNext(level)) {
    rest -= xpToNext(level);
    level++;
  }
  return LevelProgress(level, rest, xpToNext(level));
}

/// Creates the user's row with the default language and color if it doesn't exist yet.
Future<void> ensureUser(MySqlConnection connection, String userId) async {
  await connection.query(
    'INSERT IGNORE INTO `users` (`id`, `language`, `color`) VALUES (?, ?, ?);',
    [userId, 'en_us', '#7289da'],
  );
}

/// Adds credits to a user and logs the transaction. [reason] is shown in the credit history,
/// [reference] identifies a payout that may only happen once.
Future<void> addCredits(
  MySqlConnection connection,
  String userId,
  int amount,
  String reason, {
  String? reference,
}) async {
  await ensureUser(connection, userId);
  await connection.query(
    'INSERT INTO `credit_transactions` (`user`, `amount`, `reason`, `reference`, `created_at`) '
    'VALUES (?, ?, ?, ?, UTC_TIMESTAMP());',
    [userId, amount, reason, reference],
  );
  await connection.query(
    'UPDATE `users` SET `credits` = `credits` + ? WHERE `id` = ?;',
    [amount, userId],
  );
}

Future<int> getCredits(MySqlConnection connection, String userId) async {
  final rows = await connection.query(
    'SELECT `credits` FROM `users` WHERE `id` = ?;',
    [userId],
  );
  return rows.isEmpty ? 0 : rows.first['credits'] as int;
}

/// Gives a user XP for a message, globally if [global] is true and on the server if [guildId] is set.
/// XP is only given once per [cooldown] seconds. Every new global level pays [levelUpReward] times
/// the level in credits, and each level is only paid once, even if two messages arrive at the same time.
///
/// The result says whether global XP was given, which global levels were reached and the new server level.
Future<XpResult> applyXp(
  MySqlConnection connection,
  String userId, {
  String? guildId,
  required bool global,
  required int amount,
  required int cooldown,
  required int levelUpReward,
}) async {
  await ensureUser(connection, userId);

  final levelUps = <int>[];
  var gotGlobal = false;
  if (global) {
    final updated = await connection.query(
      'UPDATE `users` SET `xp` = `xp` + ?, `xp_at` = UTC_TIMESTAMP() '
      'WHERE `id` = ? AND (`xp_at` IS NULL OR `xp_at` <= UTC_TIMESTAMP() - INTERVAL ? SECOND);',
      [amount, userId, cooldown],
    );
    gotGlobal = (updated.affectedRows ?? 0) > 0;
  }
  if (gotGlobal) {
    final rows = await connection.query(
      'SELECT `xp`, `level_rewarded` FROM `users` WHERE `id` = ?;',
      [userId],
    );
    final xp = rows.first['xp'] as int;
    final rewarded = rows.first['level_rewarded'] as int? ?? 0;
    final before = levelFromXp(xp - amount).level;
    final after = levelFromXp(xp).level;
    if (after > rewarded) {
      final claimed = await connection.query(
        'UPDATE `users` SET `level_rewarded` = ? WHERE `id` = ? AND `level_rewarded` < ?;',
        [after, userId, after],
      );
      if ((claimed.affectedRows ?? 0) > 0) {
        for (var level = max(before, rewarded) + 1; level <= after; level++) {
          await addCredits(
              connection, userId, level * levelUpReward, 'level_up');
          levelUps.add(level);
        }
      }
    }
  }

  if (guildId == null) return XpResult(gotGlobal, levelUps, null);

  final updated = await connection.query(
    'UPDATE `member_levels` SET `xp` = `xp` + ?, `xp_at` = UTC_TIMESTAMP() '
    'WHERE `guild` = ? AND `user` = ? AND (`xp_at` IS NULL OR `xp_at` <= UTC_TIMESTAMP() - INTERVAL ? SECOND);',
    [amount, guildId, userId, cooldown],
  );
  var gotServer = (updated.affectedRows ?? 0) > 0;
  if (!gotServer) {
    final inserted = await connection.query(
      'INSERT IGNORE INTO `member_levels` (`guild`, `user`, `xp`, `xp_at`) VALUES (?, ?, ?, UTC_TIMESTAMP());',
      [guildId, userId, amount],
    );
    gotServer = (inserted.affectedRows ?? 0) > 0;
  }
  if (!gotServer) return XpResult(gotGlobal, levelUps, null);

  final rows = await connection.query(
    'SELECT `xp` FROM `member_levels` WHERE `guild` = ? AND `user` = ?;',
    [guildId, userId],
  );
  final xp = rows.first['xp'] as int;
  final before = levelFromXp(xp - amount).level;
  final after = levelFromXp(xp).level;
  return XpResult(gotGlobal, levelUps, after > before ? after : null);
}

/// Counts a used command for the user's stats.
Future<void> countCommand(MySqlConnection connection, String userId) async {
  await ensureUser(connection, userId);
  await connection.query(
    'UPDATE `users` SET `commands_used` = `commands_used` + 1 WHERE `id` = ?;',
    [userId],
  );
}

/// Whether server levels are turned on for the server.
Future<bool> serverLevelsEnabled(
  MySqlConnection connection,
  String guildId,
) async {
  final rows = await connection.query(
    'SELECT `levels_enabled` FROM `guilds` WHERE `id` = ? LIMIT 1;',
    [guildId],
  );
  return rows.isNotEmpty && rows.first['levels_enabled'] == 1;
}

/// How level-ups are announced on the server: whether at all, in which channel
/// (null means the channel of the message) and whether by direct message.
Future<(bool, String?, bool)> levelUpSettings(
  MySqlConnection connection,
  String guildId,
) async {
  final rows = await connection.query(
    'SELECT `levelup_enabled`, `levelup_channel`, `levelup_dm` FROM `guilds` WHERE `id` = ? LIMIT 1;',
    [guildId],
  );
  if (rows.isEmpty) return (false, null, false);
  return (
    rows.first['levelup_enabled'] == 1,
    rows.first['levelup_channel'] as String?,
    rows.first['levelup_dm'] == 1,
  );
}

/// Gives the user their daily credits if the last claim is at least a day ago.
/// The reward grows with the streak of days in a row. If it is too early, the result says how long to wait.
Future<DailyResult> claimDaily(
  MySqlConnection connection,
  String userId, {
  required int reward,
  required int streakBonus,
}) async {
  await ensureUser(connection, userId);
  final rows = await connection.query(
    'SELECT `daily_streak`, TIMESTAMPDIFF(SECOND, `daily_at`, UTC_TIMESTAMP()) AS `since` '
    'FROM `users` WHERE `id` = ?;',
    [userId],
  );
  final since = rows.first['since'] as int?;
  const day = 24 * 3600;

  if (since != null && since < day) return DailyResult.wait(day - since);

  final streak = since != null && since < 2 * day
      ? (rows.first['daily_streak'] as int) + 1
      : 1;
  final amount = reward + (streak - 1).clamp(0, 10) * streakBonus;

  final updated = await connection.query(
    'UPDATE `users` SET `daily_at` = UTC_TIMESTAMP(), `daily_streak` = ? '
    'WHERE `id` = ? AND (`daily_at` IS NULL OR `daily_at` <= UTC_TIMESTAMP() - INTERVAL 1 DAY);',
    [streak, userId],
  );
  if ((updated.affectedRows ?? 0) == 0) return const DailyResult.wait(60);

  await addCredits(connection, userId, amount, 'daily');
  return DailyResult.claimed(amount, streak);
}

/// Collects balance, streak, the time until the next daily reward and the latest transactions.
Future<CreditsOverview> creditsOverview(
  MySqlConnection connection,
  String userId,
) async {
  final rows = await connection.query(
    'SELECT `credits`, `daily_streak`, TIMESTAMPDIFF(SECOND, `daily_at`, UTC_TIMESTAMP()) AS `since` '
    'FROM `users` WHERE `id` = ?;',
    [userId],
  );
  final history = await connection.query(
    'SELECT `amount`, `reason`, `created_at` FROM `credit_transactions` '
    'WHERE `user` = ? ORDER BY `id` DESC LIMIT 10;',
    [userId],
  );
  final entries = history.map(CreditEntry.fromRow).toList();
  if (rows.isEmpty) return CreditsOverview(0, 0, null, entries);

  const day = 24 * 3600;
  final since = rows.first['since'] as int?;
  final streak =
      since != null && since < 2 * day ? rows.first['daily_streak'] as int : 0;
  final nextDaily = since != null && since < day
      ? DateTime.now().toUtc().add(Duration(seconds: day - since))
      : null;

  return CreditsOverview(
      rows.first['credits'] as int, streak, nextDaily, entries);
}

/// Loads the shop items, optionally only of one [type] or with one [name].
/// Without [includeRetired], only items that can be bought right now (in the shop and in season).
Future<List<ShopItem>> shopItems(
  MySqlConnection connection, {
  String? type,
  String? name,
  bool includeRetired = false,
}) async {
  final rows = await connection.query(
    'SELECT `id`, `name`, `type`, `animated`, `price`, `sku_id`, `active`, `season_from`, `season_to` FROM `backgrounds` '
    'WHERE ${includeRetired ? '1 = 1' : '`active` = 1'} ${type != null ? 'AND `type` = ? ' : ''}${name != null ? 'AND `name` = ? ' : ''}'
    'ORDER BY `sort`, `price`, `id`;',
    [if (type != null) type, if (name != null) name],
  );
  final items = rows.map(ShopItem.fromRow);
  return (includeRetired ? items : items.where((item) => item.inSeason))
      .toList();
}

/// The IDs of the items the user owns.
Future<Set<int>> ownedItems(
  MySqlConnection connection,
  String userId,
) async {
  final rows = await connection.query(
    'SELECT `background_id` FROM `user_backgrounds` WHERE `user` = ?;',
    [userId],
  );
  return rows.map((row) => row['background_id'] as int).toSet();
}

/// Items the user may equip whose name contains [search], for autocomplete:
/// items they own plus free items in the shop. At most 24, like Discord allows.
Future<List<(String, String)>> usableItems(
  MySqlConnection connection,
  String userId,
  String search, {
  String? type,
}) async {
  final rows = await connection.query(
    'SELECT `b`.`name`, `b`.`type` FROM `backgrounds` AS `b` '
    'LEFT JOIN `user_backgrounds` AS `ub` ON `ub`.`background_id` = `b`.`id` AND `ub`.`user` = ? '
    'WHERE `b`.`name` LIKE ? ${type != null ? 'AND `b`.`type` = ? ' : ''}'
    'AND (`ub`.`id` IS NOT NULL OR (`b`.`active` = 1 AND `b`.`price` = 0 AND `b`.`sku_id` IS NULL AND $_inSeasonSql)) '
    'ORDER BY `b`.`type`, `b`.`sort`, `b`.`id` LIMIT 24;',
    [userId, '%$search%', if (type != null) type, ...List.filled(3, seasonDay())],
  );
  return rows
      .map((row) => (row['name'] as String, row['type'] as String))
      .toList();
}

/// SQL condition for items of `b` that are in season today. Takes today's season day three times as parameters.
const _inSeasonSql = '(`b`.`season_from` IS NULL OR `b`.`season_to` IS NULL '
    'OR (`b`.`season_from` <= `b`.`season_to` AND ? BETWEEN `b`.`season_from` AND `b`.`season_to`) '
    'OR (`b`.`season_from` > `b`.`season_to` AND (? >= `b`.`season_from` OR ? <= `b`.`season_to`)))';

/// Buys an item if the user doesn't own it yet and equips it unless [equip] is false.
/// With [allowBuy] false, only owned items can be equipped.
/// Free items in the shop count as owned. Returns null on success, otherwise a translation key.
Future<String?> buyOrEquip(
  MySqlConnection connection,
  String userId,
  ShopItem item, {
  bool allowBuy = true,
  bool equip = true,
}) async {
  await ensureUser(connection, userId);

  final bought = (await ownedItems(connection, userId)).contains(item.id);
  final owned = bought || (item.isFree && item.available);

  if (!owned) {
    if (item.forMoney) return 'shop_for_money';
    if (!item.active) return 'background_not_owned';
    if (!allowBuy) return 'background_not_owned';
    if (!item.inSeason) return 'shop_out_of_season';

    if (item.price > 0) {
      final paid = await connection.query(
        'UPDATE `users` SET `credits` = `credits` - ? WHERE `id` = ? AND `credits` >= ?;',
        [item.price, userId, item.price],
      );
      if ((paid.affectedRows ?? 0) == 0) return 'shop_not_enough';
    }

    final added = await connection.query(
      'INSERT IGNORE INTO `user_backgrounds` (`user`, `background_id`, `created_at`) VALUES (?, ?, UTC_TIMESTAMP());',
      [userId, item.id],
    );
    if ((added.affectedRows ?? 0) == 0) {
      if (item.price > 0) {
        await connection.query(
          'UPDATE `users` SET `credits` = `credits` + ? WHERE `id` = ?;',
          [item.price, userId],
        );
      }
    } else if (item.price > 0) {
      await connection.query(
        'INSERT INTO `credit_transactions` (`user`, `amount`, `reason`, `created_at`) VALUES (?, ?, ?, UTC_TIMESTAMP());',
        [userId, -item.price, 'purchase'],
      );
    }
  }

  if (owned && !bought) {
    await connection.query(
      'INSERT IGNORE INTO `user_backgrounds` (`user`, `background_id`, `created_at`) VALUES (?, ?, UTC_TIMESTAMP());',
      [userId, item.id],
    );
  }

  if (equip) {
    await connection.query(
      'UPDATE `users` SET `${item.column}` = ? WHERE `id` = ?;',
      [item.id, userId],
    );
  }
  return null;
}

/// Takes off the equipped item of a [type].
Future<void> unequip(
  MySqlConnection connection,
  String userId,
  String type,
) async {
  await ensureUser(connection, userId);
  await connection.query(
    'UPDATE `users` SET `${shopItemColumn(type)}` = NULL WHERE `id` = ?;',
    [userId],
  );
}

/// The ten members with the most XP on the server.
Future<List<(String, int)>> leaderboard(
  MySqlConnection connection, {
  required String guildId,
}) async {
  final rows = await connection.query(
    'SELECT `user`, `xp` FROM `member_levels` WHERE `guild` = ? AND `xp` > 0 ORDER BY `xp` DESC, `user` LIMIT 10;',
    [guildId],
  );
  return rows.map((row) => (row['user'].toString(), row['xp'] as int)).toList();
}

/// The users who used the most commands, plus the total number of commands and of active users.
Future<(List<(String, int, int)>, int, int)> activeUsers(
  MySqlConnection connection, {
  int limit = 15,
}) async {
  final rows = await connection.query(
    'SELECT `id`, `commands_used`, `xp` FROM `users` WHERE `commands_used` > 0 ORDER BY `commands_used` DESC, `id` LIMIT ?;',
    [limit],
  );
  final totals = await connection.query(
    'SELECT CAST(COALESCE(SUM(`commands_used`), 0) AS UNSIGNED) AS `total`, COUNT(*) AS `users` FROM `users` WHERE `commands_used` > 0;',
  );
  return (
    [
      for (final row in rows)
        (row['id'].toString(), row['commands_used'] as int, row['xp'] as int),
    ],
    num.parse(totals.first['total'].toString()).toInt(),
    totals.first['users'] as int,
  );
}

/// The user's global XP, credits and used commands, plus XP and rank on the server if [guildId] is set.
Future<ProfileStats> profileStats(
  MySqlConnection connection,
  String userId, {
  String? guildId,
}) async {
  final rows = await connection.query(
    'SELECT `xp`, `credits`, `commands_used` FROM `users` WHERE `id` = ?;',
    [userId],
  );
  int? serverXp;
  int? serverRank;
  if (guildId != null) {
    final member = await connection.query(
      'SELECT `xp`, (SELECT COUNT(*) FROM `member_levels` AS `m` WHERE `m`.`guild` = ? AND `m`.`xp` > `member_levels`.`xp`) + 1 AS `rank` '
      'FROM `member_levels` WHERE `guild` = ? AND `user` = ?;',
      [guildId, guildId, userId],
    );
    serverXp = member.isEmpty ? 0 : member.first['xp'] as int;
    serverRank = serverXp > 0 ? member.first['rank'] as int : null;
  }
  if (rows.isEmpty) return ProfileStats(0, 0, 0, serverXp, serverRank);
  final row = rows.first;
  return ProfileStats(
    row['xp'] as int,
    row['credits'] as int,
    row['commands_used'] as int,
    serverXp,
    serverRank,
  );
}

/// Sends credits from one user to another and logs it for both.
/// Returns null on success, otherwise a translation key.
Future<String?> transferCredits(
  MySqlConnection connection,
  String fromId,
  String toId,
  int amount,
) async {
  await ensureUser(connection, fromId);
  final paid = await connection.query(
    'UPDATE `users` SET `credits` = `credits` - ? WHERE `id` = ? AND `credits` >= ?;',
    [amount, fromId, amount],
  );
  if ((paid.affectedRows ?? 0) == 0) return 'pay_not_enough';

  await ensureUser(connection, toId);
  await connection.query(
    'UPDATE `users` SET `credits` = `credits` + ? WHERE `id` = ?;',
    [amount, toId],
  );
  await connection.query(
    'INSERT INTO `credit_transactions` (`user`, `amount`, `reason`, `reference`, `created_at`) '
    'VALUES (?, ?, ?, NULL, UTC_TIMESTAMP()), (?, ?, ?, NULL, UTC_TIMESTAMP());',
    [fromId, -amount, 'transfer_out', toId, amount, 'transfer_in'],
  );
  return null;
}

/// Changes a user's credits as the bot owner. Taking away never goes below zero. Returns the new balance.
Future<int> adjustCredits(
  MySqlConnection connection,
  String userId,
  int amount,
) async {
  await ensureUser(connection, userId);
  final balance = await getCredits(connection, userId);
  final change = amount < 0 ? -min(balance, -amount) : amount;
  if (change != 0) {
    await addCredits(connection, userId, change, 'owner');
  }
  return balance + change;
}

/// Gives a user an item for free. Returns false if they already have it.
Future<bool> giveItem(
  MySqlConnection connection,
  String userId,
  ShopItem item,
) async {
  await ensureUser(connection, userId);
  final added = await connection.query(
    'INSERT IGNORE INTO `user_backgrounds` (`user`, `background_id`, `created_at`) VALUES (?, ?, UTC_TIMESTAMP());',
    [userId, item.id],
  );
  return (added.affectedRows ?? 0) > 0;
}

/// Takes an item away and unequips it if it was equipped. Returns false if the user didn't have it.
Future<bool> takeItem(
  MySqlConnection connection,
  String userId,
  ShopItem item,
) async {
  final removed = await connection.query(
    'DELETE FROM `user_backgrounds` WHERE `user` = ? AND `background_id` = ?;',
    [userId, item.id],
  );
  await connection.query(
    'UPDATE `users` SET `${item.column}` = NULL WHERE `id` = ? AND `${item.column}` = ?;',
    [userId, item.id],
  );
  return (removed.affectedRows ?? 0) > 0;
}

/// All shop items whose name contains the search, for the owner commands' autocomplete.
Future<List<(String, String)>> allItems(
  MySqlConnection connection,
  String search,
) async {
  final rows = await connection.query(
    'SELECT `name`, `type` FROM `backgrounds` WHERE `name` LIKE ? '
    'ORDER BY `type`, `sort`, `id` LIMIT 25;',
    ['%$search%'],
  );
  return rows
      .map((row) => (row['name'] as String, row['type'] as String))
      .toList();
}

/// When the user was last paid for a vote, or null if never.
Future<DateTime?> lastVote(MySqlConnection connection, String userId) async {
  final rows = await connection.query(
    'SELECT `created_at` FROM `credit_transactions` '
    'WHERE `user` = ? AND `reason` = ? ORDER BY `id` DESC LIMIT 1;',
    [userId, 'vote'],
  );
  return rows.isEmpty ? null : rows.first['created_at'] as DateTime?;
}

/// Takes the [bet] and pays out [payout] for a slots game and logs the difference.
/// Returns the new balance, or null if the user can't afford the bet.
Future<int?> settleSlots(
  MySqlConnection connection,
  String userId,
  int bet,
  int payout,
) async {
  await ensureUser(connection, userId);
  final paid = await connection.query(
    'UPDATE `users` SET `credits` = `credits` - ? WHERE `id` = ? AND `credits` >= ?;',
    [bet, userId, bet],
  );
  if ((paid.affectedRows ?? 0) == 0) return null;

  final change = payout - bet;
  if (payout > 0) {
    await connection.query(
      'UPDATE `users` SET `credits` = `credits` + ? WHERE `id` = ?;',
      [payout, userId],
    );
  }
  if (change != 0) {
    await connection.query(
      'INSERT INTO `credit_transactions` (`user`, `amount`, `reason`, `created_at`) VALUES (?, ?, ?, UTC_TIMESTAMP());',
      [userId, change, 'slots'],
    );
  }
  return getCredits(connection, userId);
}

/// Whether the slots game is allowed on the server. It is unless the server turned it off.
Future<bool> slotsAllowed(MySqlConnection connection, String guildId) async {
  final rows = await connection.query(
    'SELECT `slots_enabled` FROM `guilds` WHERE `id` = ? LIMIT 1;',
    [guildId],
  );
  return rows.isEmpty || rows.first['slots_enabled'] != 0;
}

/// Gives the user the items that belong to the Discord store SKUs they bought.
Future<void> grantPurchasedItems(
  MySqlConnection connection,
  String userId,
  List<String> skuIds,
) async {
  if (skuIds.isEmpty) return;
  await connection.query(
    'INSERT IGNORE INTO `user_backgrounds` (`user`, `background_id`, `created_at`) '
    'SELECT ?, `id`, UTC_TIMESTAMP() FROM `backgrounds` WHERE `sku_id` IN (${List.filled(skuIds.length, '?').join(', ')});',
    [userId, ...skuIds],
  );
}
