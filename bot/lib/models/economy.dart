import 'package:mysql1/mysql1.dart';

class LevelProgress {
  final int level;
  final int current;
  final int needed;

  const LevelProgress(this.level, this.current, this.needed);
}

class XpResult {
  final bool global;

  final List<int> globalLevelUps;

  final int? serverLevelUp;

  const XpResult(this.global, this.globalLevelUps, this.serverLevelUp);
}

class DailyResult {
  final bool claimed;

  final int waitSeconds;
  final int amount;
  final int streak;

  const DailyResult.claimed(this.amount, this.streak)
      : claimed = true,
        waitSeconds = 0;

  const DailyResult.wait(this.waitSeconds)
      : claimed = false,
        amount = 0,
        streak = 0;
}

const shopItemTypes = ['background', 'frame', 'bar'];

class ShopItem {
  final int id;
  final String name;
  final String type;
  final bool animated;
  final int price;
  final String? skuId;
  final bool active;

  /// Start and end of the item's season as "MM-DD", repeated every year. Null for items that are always sold.
  final String? seasonFrom;
  final String? seasonTo;

  ShopItem.fromRow(ResultRow row)
      : id = row['id'] as int,
        name = row['name'] as String,
        type = row['type'] as String? ?? 'background',
        animated = row['animated'] == 1,
        price = row['price'] as int,
        skuId = row['sku_id']?.toString(),
        active = row['active'] != 0,
        seasonFrom = row['season_from']?.toString(),
        seasonTo = row['season_to']?.toString();

  bool get forMoney => skuId != null && skuId!.isNotEmpty;

  bool get isFree => price == 0 && !forMoney;

  bool get isSeasonal => seasonFrom != null && seasonTo != null;

  bool get inSeason =>
      !isSeasonal || seasonContains(seasonFrom!, seasonTo!, seasonDay());

  /// Whether the item can be bought right now: it is in the shop and in season.
  bool get available => active && inSeason;

  String get column => shopItemColumn(type);
}

/// Today (UTC) as "MM-DD", the format of the season columns.
String seasonDay([DateTime? day]) {
  final date = (day ?? DateTime.now()).toUtc();
  return '${date.month.toString().padLeft(2, '0')}-${date.day.toString().padLeft(2, '0')}';
}

/// Whether [day] ("MM-DD") lies in a season. Seasons may wrap around New Year, e.g. 12-01 to 01-06.
bool seasonContains(String from, String to, String day) =>
    from.compareTo(to) <= 0
        ? day.compareTo(from) >= 0 && day.compareTo(to) <= 0
        : day.compareTo(from) >= 0 || day.compareTo(to) <= 0;

String shopItemColumn(String type) => switch (type) {
      'frame' => 'frame_id',
      'bar' => 'bar_id',
      _ => 'background_id',
    };

class ProfileStats {
  final int xp;
  final int credits;
  final int commands;
  final int? serverXp;
  final int? serverRank;

  const ProfileStats(
    this.xp,
    this.credits,
    this.commands,
    this.serverXp,
    this.serverRank,
  );
}

class CreditEntry {
  final int amount;
  final String reason;
  final DateTime? createdAt;

  CreditEntry.fromRow(ResultRow row)
      : amount = row['amount'] as int,
        reason = row['reason'] as String,
        createdAt = (row['created_at'] as DateTime?)?.toUtc();
}

class CreditsOverview {
  final int credits;
  final int streak;
  final DateTime? nextDaily;
  final List<CreditEntry> entries;

  const CreditsOverview(
      this.credits, this.streak, this.nextDaily, this.entries);
}
