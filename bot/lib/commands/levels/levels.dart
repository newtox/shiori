import 'package:nyxx/nyxx.dart';
import 'package:nyxx_commands/nyxx_commands.dart';
import 'package:nyxx_extensions/nyxx_extensions.dart';
import 'package:shiori/services/economy.dart' as economy;
import 'package:shiori/services/levels.dart';
import 'package:shiori/utils/config.dart';
import 'package:shiori/utils/database.dart';
import 'package:shiori/utils/functions.dart';
import 'package:shiori/utils/reply.dart';

/// The name to show on the leaderboard: server nickname, then display name, then a mention
/// if the user can't be loaded anymore.
Future<String> _leaderboardName(ChatContext context, String userId) async {
  final id = Snowflake.parse(userId);
  String? name;
  try {
    final member = await context.guild!.members.get(id);
    name = member.nick ?? member.user?.globalName ?? member.user?.username;
  } catch (_) {}
  try {
    if (name == null) {
      final user = await context.client.users.get(id);
      name = user.globalName ?? user.username;
    }
  } catch (_) {}
  if (name == null) return '<@$userId>';
  return '**${escapeMarkdown(name)}**';
}

final profile = ChatCommand(
  'profile',
  'Show your profile card or someone else\'s.',
  localizedDescriptions: {
    Locale.de: 'Deine Profilkarte oder die von jemand anderem anzeigen.',
    Locale.enUs: 'Show your profile card or someone else\'s.',
    Locale.da: 'Vis dit profilkort eller en andens.',
    Locale.esEs: 'Mostrar tu tarjeta de perfil o la de otra persona.',
    Locale.fr: 'Afficher ta carte de profil ou celle de quelqu\'un d\'autre.',
    Locale.ru: 'Показать свою карточку профиля или чужую.',
    Locale.hi: 'अपना या किसी और का प्रोफ़ाइल कार्ड दिखाएँ।',
    Locale.zhCn: '显示你或其他人的资料卡。',
    Locale.ja: '自分または他の人のプロフィールカードを表示します。',
    Locale.ko: '내 프로필 카드나 다른 사람의 카드를 표시합니다.',
    Locale.es419: 'Mostrar tu tarjeta de perfil o la de otra persona.',
    Locale.ptBr: 'Mostrar seu cartão de perfil ou o de outra pessoa.',
    Locale.tr: 'Kendi profil kartını ya da başkasınınkini göster.',
    Locale.pl: 'Pokaż swoją kartę profilu albo kogoś innego.',
    Locale.it: 'Mostra la tua scheda profilo o quella di qualcun altro.',
    Locale.uk: 'Показати свою картку профілю або чужу.',
    Locale.vi: 'Xem thẻ hồ sơ của bạn hoặc của người khác.',
    Locale.th: 'แสดงการ์ดโปรไฟล์ของคุณหรือของคนอื่น',
    Locale.zhTw: '顯示你或別人的個人檔案卡。',
  },
  (
    ChatContext context, [
    @Description('Whose profile you want to see. Defaults to you.', {
      Locale.de: 'Wessen Profil du sehen möchtest. Standardmäßig deins.',
      Locale.enUs: 'Whose profile you want to see. Defaults to you.',
      Locale.da: 'Hvis profil du vil se. Standard er dig.',
      Locale.esEs: 'De quién quieres ver el perfil. Por defecto, el tuyo.',
      Locale.fr: 'De qui tu veux voir le profil. Par défaut, le tien.',
      Locale.ru: 'Чей профиль хочешь увидеть. По умолчанию твой.',
      Locale.hi: 'आप किसकी प्रोफ़ाइल देखना चाहते हैं। डिफ़ॉल्ट रूप से आपकी।',
      Locale.zhCn: '你想查看谁的资料。默认是你自己。',
      Locale.ja: '見たいプロフィールの持ち主。既定は自分。',
      Locale.ko: '보고 싶은 프로필의 주인. 기본값은 나.',
      Locale.es419: 'De quién quieres ver el perfil. Por defecto, el tuyo.',
      Locale.ptBr: 'De quem é o perfil que você quer ver. Por padrão, o seu.',
      Locale.tr: 'Kimin profilini görmek istediğin. Varsayılan olarak seninki.',
      Locale.pl: 'Czyj profil chcesz zobaczyć. Domyślnie twój.',
      Locale.it: 'Di chi vuoi vedere il profilo. Di default il tuo.',
      Locale.uk: 'Чий профіль ти хочеш побачити. Типово твій.',
      Locale.vi: 'Hồ sơ của ai bạn muốn xem. Mặc định là của bạn.',
      Locale.th: 'โปรไฟล์ของใครที่อยากดู ค่าเริ่มต้นคือของคุณ',
      Locale.zhTw: '想看誰的個人檔案。預設是你自己。',
    })
    User? target,
  ]) async {
    final user = context.user;
    final who = target ?? user;
    try {
      if (who.isBot) {
        await replyError(context, 'profile_bot');
        return;
      }

      final card = await fetchProfileCard(who.id, guildId: context.guild?.id);
      if (card != null) {
        await context.respond(
          MessageBuilder(
            allowedMentions: noMentions,
            attachments: [
              AttachmentBuilder(data: card.data, fileName: card.fileName),
            ],
          ),
        );
        return;
      }

      final stats = await withConnection((connection) async {
        final guildId = context.guild?.id.toString();
        final server = guildId != null &&
            await economy.serverLevelsEnabled(connection, guildId);
        return economy.profileStats(
          connection,
          who.id.toString(),
          guildId: server ? guildId : null,
        );
      });
      final progress = levelFromXp(stats.xp);
      await context.respond(
        MessageBuilder(
          allowedMentions: noMentions,
          embeds: [
            EmbedBuilder(
              color: await getUserColorFromDatabase(who.id),
              title: escapeMarkdown(who.globalName ?? who.username),
              thumbnail: EmbedThumbnailBuilder(url: who.avatar.url),
              fields: [
                EmbedFieldBuilder(
                  name: await getString(user, 'profile_level'),
                  value:
                      '${progress.level} (${formatNumber(progress.current)} / ${formatNumber(progress.needed)} XP)',
                  isInline: true,
                ),
                if (stats.serverXp != null)
                  EmbedFieldBuilder(
                    name: await getString(user, 'profile_server_level'),
                    value: levelFromXp(stats.serverXp ?? 0).level.toString(),
                    isInline: true,
                  ),
                if (stats.serverXp != null)
                  EmbedFieldBuilder(
                    name: await getString(user, 'profile_server_rank'),
                    value: stats.serverRank == null
                        ? '–'
                        : '#${formatNumber(stats.serverRank!)}',
                    isInline: true,
                  ),
                EmbedFieldBuilder(
                  name: await getString(user, 'profile_credits'),
                  value: formatNumber(stats.credits),
                  isInline: true,
                ),
                EmbedFieldBuilder(
                  name: await getString(user, 'profile_commands'),
                  value: formatNumber(stats.commands),
                  isInline: true,
                ),
              ],
            ),
          ],
        ),
      );
    } catch (e) {
      await replyCommandError(context, 'levels_error', 'profile', e);
    }
  },
);

final daily = ChatCommand(
  'daily',
  'Collect your daily credits.',
  localizedDescriptions: {
    Locale.de: 'Deine täglichen Credits abholen.',
    Locale.enUs: 'Collect your daily credits.',
    Locale.da: 'Hent dine daglige credits.',
    Locale.esEs: 'Recoger tus créditos diarios.',
    Locale.fr: 'Récupérer tes crédits quotidiens.',
    Locale.ru: 'Забрать ежедневные кредиты.',
    Locale.hi: 'अपने रोज़ाना क्रेडिट लें।',
    Locale.zhCn: '领取每日积分。',
    Locale.ja: 'デイリークレジットを受け取ります。',
    Locale.ko: '일일 크레딧을 받습니다.',
    Locale.es419: 'Recoger tus créditos diarios.',
    Locale.ptBr: 'Pegar seus créditos diários.',
    Locale.tr: 'Günlük kredilerini topla.',
    Locale.pl: 'Odbierz swoje codzienne kredyty.',
    Locale.it: 'Ritira i tuoi crediti giornalieri.',
    Locale.uk: 'Забрати щоденні кредити.',
    Locale.vi: 'Nhận credit hằng ngày.',
    Locale.th: 'รับเครดิตรายวันของคุณ',
    Locale.zhTw: '領取每日點數。',
  },
  (ChatContext context) async {
    final user = context.user;
    try {
      final result = await withConnection(
        (connection) => economy.claimDaily(
          connection,
          user.id.toString(),
          reward: dailyReward,
          streakBonus: dailyStreakBonus,
        ),
      );
      final claimed = result.claimed;
      final waitSeconds = result.waitSeconds;
      final amount = result.amount;
      final streak = result.streak;

      if (!claimed) {
        final next = DateTime.now().toUtc().add(Duration(seconds: waitSeconds));
        await replyError(context, 'daily_wait', replace: {
          '&time': '<t:${next.millisecondsSinceEpoch ~/ 1000}:R>',
        });
        return;
      }

      await context.respond(
        MessageBuilder(
          embeds: [
            EmbedBuilder(
              color: DiscordColor.parseHexString(successColor),
              title: await getString(user, 'daily_title'),
              description: await localized(user, 'daily_claimed', {
                '&amount': formatCredits(amount),
                '&streak': streak.toString(),
              }),
            ),
          ],
        ),
      );
    } catch (e) {
      await replyCommandError(context, 'levels_error', 'daily', e);
    }
  },
);

final credits = ChatCommand(
  'credits',
  'Show your credits, your daily streak and what you earned and spent.',
  localizedDescriptions: {
    Locale.de:
        'Deine Credits, deine Daily-Serie und deine Einnahmen und Ausgaben anzeigen.',
    Locale.enUs:
        'Show your credits, your daily streak and what you earned and spent.',
    Locale.da:
        'Vis dine credits, din daglige stime og hvad du har tjent og brugt.',
    Locale.esEs:
        'Mostrar tus créditos, tu racha diaria y lo que has ganado y gastado.',
    Locale.fr:
        'Afficher tes crédits, ta série quotidienne et ce que tu as gagné et dépensé.',
    Locale.ru: 'Показать кредиты, серию ежедневных наград, доходы и расходы.',
    Locale.hi: 'अपने क्रेडिट, डेली स्ट्रीक और कमाई व खर्च दिखाएँ।',
    Locale.zhCn: '显示你的积分、每日连签以及收支情况。',
    Locale.ja: 'クレジット、デイリー連続日数、収支を表示します。',
    Locale.ko: '크레딧, 일일 연속 기록, 수입과 지출을 표시합니다.',
    Locale.es419:
        'Mostrar tus créditos, tu racha diaria y lo que has ganado y gastado.',
    Locale.ptBr: 'Mostrar seus créditos, sua sequência diária e o que você ganhou e gastou.',
    Locale.tr: 'Kredilerini, günlük serini ve ne kazanıp ne harcadığını göster.',
    Locale.pl: 'Pokaż swoje kredyty, codzienną serię oraz historię zarobków i wydatków.',
    Locale.it: 'Mostra i tuoi crediti, la serie giornaliera e cosa hai guadagnato e speso.',
    Locale.uk: 'Показати свої кредити, щоденну серію та історію заробітків і витрат.',
    Locale.vi: 'Xem credit, chuỗi hằng ngày và lịch sử thu chi của bạn.',
    Locale.th: 'แสดงเครดิต สตรีครายวัน และประวัติรายรับรายจ่ายของคุณ',
    Locale.zhTw: '顯示你的點數、連續簽到和收支紀錄。',
  },
  (ChatContext context) async {
    final user = context.user;
    try {
      final overview = await withConnection(
        (connection) => economy.creditsOverview(connection, user.id.toString()),
      );

      final lines = <String>[];
      for (final entry in overview.entries) {
        final sign = entry.amount >= 0 ? '+' : '−';
        final label = await getString(user, 'credits_reason_${entry.reason}');
        final time = entry.createdAt == null
            ? ''
            : ' · <t:${entry.createdAt!.millisecondsSinceEpoch ~/ 1000}:R>';
        lines.add(
            '`$sign${formatNumber(entry.amount.abs())}` ${label.isEmpty ? entry.reason : label}$time');
      }

      final next = overview.nextDaily;
      await context.respond(
        MessageBuilder(
          embeds: [
            EmbedBuilder(
              color: await getUserColorFromDatabase(user.id),
              title: await getString(user, 'credits_title'),
              description: await localized(user, 'credits_balance',
                  {'&amount': formatCredits(overview.credits)}),
              fields: [
                EmbedFieldBuilder(
                  name: await getString(user, 'credits_streak'),
                  value: await localized(user, 'credits_streak_days',
                      {'&streak': '${overview.streak}'}),
                  isInline: true,
                ),
                EmbedFieldBuilder(
                  name: await getString(user, 'credits_daily'),
                  value: next == null
                      ? await getString(user, 'credits_daily_ready')
                      : '<t:${next.millisecondsSinceEpoch ~/ 1000}:R>',
                  isInline: true,
                ),
                EmbedFieldBuilder(
                  name: await getString(user, 'credits_history'),
                  value: lines.isEmpty
                      ? await getString(user, 'credits_history_empty')
                      : lines.join('\n'),
                  isInline: false,
                ),
              ],
            ),
          ],
        ),
        level: ResponseLevel.hint,
      );
    } catch (e) {
      await replyCommandError(context, 'levels_error', 'credits', e);
    }
  },
);

final pay = ChatCommand(
  'pay',
  'Send some of your credits to another member.',
  localizedDescriptions: {
    Locale.de: 'Einem anderen Mitglied Credits schicken.',
    Locale.enUs: 'Send some of your credits to another member.',
    Locale.da: 'Send nogle af dine credits til et andet medlem.',
    Locale.esEs: 'Enviar parte de tus créditos a otro miembro.',
    Locale.fr: 'Envoyer une partie de tes crédits à un autre membre.',
    Locale.ru: 'Отправить часть своих кредитов другому участнику.',
    Locale.hi: 'अपने कुछ क्रेडिट किसी दूसरे सदस्य को भेजें।',
    Locale.zhCn: '把你的一些积分转给另一位成员。',
    Locale.ja: '自分のクレジットを他のメンバーに送ります。',
    Locale.ko: '내 크레딧을 다른 멤버에게 보냅니다.',
    Locale.es419: 'Enviar parte de tus créditos a otro miembro.',
    Locale.ptBr: 'Enviar parte dos seus créditos para outro membro.',
    Locale.tr: 'Kredilerinin bir kısmını başka bir üyeye gönder.',
    Locale.pl: 'Wyślij część swoich kredytów innemu członkowi.',
    Locale.it: 'Invia parte dei tuoi crediti a un altro membro.',
    Locale.uk: 'Надіслати частину своїх кредитів іншому учаснику.',
    Locale.vi: 'Gửi một phần credit của bạn cho thành viên khác.',
    Locale.th: 'ส่งเครดิตบางส่วนให้สมาชิกคนอื่น',
    Locale.zhTw: '把部分點數送給其他成員。',
  },
  (
    ChatContext context,
    @Description('Who gets the credits.', {
      Locale.de: 'Wer die Credits bekommt.',
      Locale.enUs: 'Who gets the credits.',
      Locale.da: 'Hvem der får dine credits.',
      Locale.esEs: 'Quién recibe los créditos.',
      Locale.fr: 'Qui reçoit les crédits.',
      Locale.ru: 'Кто получит кредиты.',
      Locale.hi: 'क्रेडिट किसे मिलेंगे।',
      Locale.zhCn: '谁会收到积分。',
      Locale.ja: 'クレジットを受け取る人。',
      Locale.ko: '크레딧을 받을 사람.',
      Locale.es419: 'Quién recibe los créditos.',
      Locale.ptBr: 'Quem recebe os créditos.',
      Locale.tr: 'Kredileri kimin alacağı.',
      Locale.pl: 'Kto dostaje kredyty.',
      Locale.it: 'Chi riceve i crediti.',
      Locale.uk: 'Хто отримає кредити.',
      Locale.vi: 'Ai sẽ nhận credit.',
      Locale.th: 'ใครจะได้รับเครดิต',
      Locale.zhTw: '誰會收到點數。',
    })
    User target,
    @Description('How many credits you send.', {
      Locale.de: 'Wie viele Credits du schickst.',
      Locale.enUs: 'How many credits you send.',
      Locale.da: 'Hvor mange credits du sender.',
      Locale.esEs: 'Cuántos créditos envías.',
      Locale.fr: 'Combien de crédits tu envoies.',
      Locale.ru: 'Сколько кредитов ты отправляешь.',
      Locale.hi: 'आप कितने क्रेडिट भेजते हैं।',
      Locale.zhCn: '你要转出的积分数量。',
      Locale.ja: '送るクレジットの数。',
      Locale.ko: '보낼 크레딧 수.',
      Locale.es419: 'Cuántos créditos envías.',
      Locale.ptBr: 'Quantos créditos você envia.',
      Locale.tr: 'Kaç kredi göndereceğin.',
      Locale.pl: 'Ile kredytów wysyłasz.',
      Locale.it: 'Quanti crediti invii.',
      Locale.uk: 'Скільки кредитів ти надсилаєш.',
      Locale.vi: 'Bạn gửi bao nhiêu credit.',
      Locale.th: 'จำนวนเครดิตที่ส่ง',
      Locale.zhTw: '要送出多少點數。',
    })
    @UseConverter(IntConverter(min: 1, max: 1000000000))
    int amount,
  ) async {
    final user = context.user;
    try {
      if (target.id == user.id) {
        await replyError(context, 'pay_self');
        return;
      }
      if (target.isBot) {
        await replyError(context, 'pay_bot');
        return;
      }

      final (error, balance) = await withConnection((connection) async {
        final error = await economy.transferCredits(
          connection,
          user.id.toString(),
          target.id.toString(),
          amount,
        );
        return (
          error,
          await economy.getCredits(connection, user.id.toString())
        );
      });

      if (error != null) {
        await replyError(context, error,
            replace: {'&amount': formatCredits(balance)});
        return;
      }

      await context.respond(
        MessageBuilder(
          content: target.mention,
          allowedMentions: AllowedMentions(users: [target.id]),
          embeds: [
            EmbedBuilder(
              color: DiscordColor.parseHexString(successColor),
              description: await localized(user, 'pay_success', {
                '&from': user.mention,
                '&to': target.mention,
                '&amount': formatCredits(amount),
              }),
            ),
          ],
        ),
      );
    } catch (e) {
      await replyCommandError(context, 'levels_error', 'pay', e);
    }
  },
);

final shop = ChatCommand(
  'shop',
  'Browse and buy backgrounds, avatar frames and progress bars.',
  localizedDescriptions: {
    Locale.de:
        'Hintergründe, Avatar-Rahmen und Fortschrittsbalken ansehen und kaufen.',
    Locale.enUs: 'Browse and buy backgrounds, avatar frames and progress bars.',
    Locale.da: 'Se og køb baggrunde, avatarrammer og statuslinjer.',
    Locale.esEs: 'Ver y comprar fondos, marcos de avatar y barras de progreso.',
    Locale.fr:
        'Parcourir et acheter des fonds, cadres d\'avatar et barres de progression.',
    Locale.ru: 'Смотреть и покупать фоны, рамки аватара и полоски прогресса.',
    Locale.hi: 'बैकग्राउंड, अवतार फ़्रेम और प्रोग्रेस बार देखें और खरीदें।',
    Locale.zhCn: '浏览并购买背景、头像框和进度条。',
    Locale.ja: '背景、アバターフレーム、進行バーを見て購入します。',
    Locale.ko: '배경, 아바타 테두리, 진행 막대를 둘러보고 구매합니다.',
    Locale.es419: 'Ver y comprar fondos, marcos de avatar y barras de progreso.',
    Locale.ptBr: 'Ver e comprar fundos, molduras de avatar e barras de progresso.',
    Locale.tr: 'Arka planlara, avatar çerçevelerine ve ilerleme çubuklarına göz at ve satın al.',
    Locale.pl: 'Przeglądaj i kupuj tła, ramki awatara i paski postępu.',
    Locale.it: 'Sfoglia e compra sfondi, cornici avatar e barre di avanzamento.',
    Locale.uk: 'Переглядати й купувати фони, рамки аватара та смуги прогресу.',
    Locale.vi: 'Xem và mua hình nền, khung ảnh đại diện và thanh tiến trình.',
    Locale.th: 'ดูและซื้อพื้นหลัง กรอบอวตาร์ และแถบความคืบหน้า',
    Locale.zhTw: '瀏覽並購買背景、頭像框和進度條。',
  },
  (ChatContext context) async {
    final user = context.user;
    try {
      final purchased = context is InteractionChatContext
          ? context.interaction.entitlements
              .where((entitlement) => !entitlement.isDeleted)
              .map((entitlement) => entitlement.skuId.toString())
              .toList()
          : const <String>[];
      final (items, owned, credits) = await withConnection((
        connection,
      ) async {
        await economy.ensureUser(connection, user.id.toString());
        await economy.grantPurchasedItems(
            connection, user.id.toString(), purchased);
        return (
          await economy.shopItems(connection),
          await economy.ownedItems(connection, user.id.toString()),
          await economy.getCredits(connection, user.id.toString()),
        );
      });

      if (items.isEmpty) {
        await replyError(context, 'shop_empty');
        return;
      }

      final color = await getUserColorFromDatabase(user.id);
      final balance = await localized(user, 'shop_balance', {
        '&amount': formatCredits(credits),
      });
      final types = economy.shopItemTypes
          .where((type) => items.any((item) => item.type == type))
          .toList();
      final typeLabels = {
        for (final type in types)
          type: await getString(user, 'shop_type_$type'),
      };

      final type = types.length == 1
          ? types.first
          : await context.getSelection<String>(
              types,
              MessageBuilder(
                allowedMentions: noMentions,
                embeds: [
                  EmbedBuilder(
                    color: color,
                    title: await getString(user, 'shop_title'),
                    description: await getString(user, 'shop_pick_category'),
                    footer: EmbedFooterBuilder(text: balance),
                  ),
                ],
              ),
              level: ResponseLevel.hint,
              timeout: const Duration(minutes: 2),
              toSelectMenuOption: (type) => SelectMenuOptionBuilder(
                label: typeLabels[type]!,
                value: type,
                description:
                    '${items.where((item) => item.type == type).length}',
              ),
            );

      final choices =
          items.where((item) => item.type == type).take(25).toList();

      bool isOwned(economy.ShopItem item) =>
          owned.contains(item.id) || item.isFree;

      String status(economy.ShopItem item) {
        if (isOwned(item)) return '✅';
        if (item.forMoney) return '💎';
        return formatCredits(item.price);
      }

      final ownedLabel = await getString(user, 'shop_owned');
      final exclusiveLabel = await getString(user, 'shop_exclusive');
      final animatedLabel = await getString(user, 'shop_animated');
      final seasonalLabel = await getString(user, 'shop_seasonal');

      final choice = await context.getSelection<economy.ShopItem>(
        choices,
        MessageBuilder(
          allowedMentions: noMentions,
          embeds: [
            EmbedBuilder(
              color: color,
              title:
                  '${await getString(user, 'shop_title')} · ${typeLabels[type]}',
              description: '${await getString(user, 'shop_intro')}\n\n'
                  '${choices.map((item) => '**${item.name}**${item.animated ? ' ✨' : ''}${item.isSeasonal ? ' ⏳' : ''} · ${status(item)}').join('\n')}',
              footer: EmbedFooterBuilder(text: balance),
            ),
          ],
        ),
        level: ResponseLevel.hint,
        timeout: const Duration(minutes: 2),
        toSelectMenuOption: (item) => SelectMenuOptionBuilder(
          label: item.name,
          value: item.id.toString(),
          description: [
            isOwned(item)
                ? ownedLabel
                : item.forMoney
                    ? exclusiveLabel
                    : formatCredits(item.price),
            if (item.animated) animatedLabel,
            if (item.isSeasonal) seasonalLabel,
          ].join(' · '),
        ),
      );

      final card = await fetchProfileCard(
        user.id,
        guildId: context.guild?.id,
        preview: choice,
      );

      final String question;
      final buyInDiscord = choice.forMoney && !isOwned(choice);
      if (buyInDiscord) {
        question = await getString(user, 'shop_in_discord');
      } else if (isOwned(choice)) {
        question = await localized(user, 'shop_equip_question', {
          '&name': choice.name,
        });
      } else {
        question = await localized(user, 'shop_buy_question', {
          '&name': choice.name,
          '&price': formatCredits(choice.price),
          '&amount': formatCredits(credits),
        });
      }

      final preview = MessageBuilder(
        allowedMentions: noMentions,
        embeds: [
          EmbedBuilder(
            color: color,
            title: choice.name,
            description: question,
            image: card == null
                ? null
                : EmbedImageBuilder(
                    url: Uri.parse('attachment://${card.fileName}'),
                  ),
          ),
        ],
        attachments: card == null
            ? null
            : [AttachmentBuilder(data: card.data, fileName: card.fileName)],
      );

      if (buyInDiscord) {
        preview.components = [
          ActionRowBuilder(components: [
            ButtonBuilder.link(
              label: await getString(user, 'shop_buy_in_discord'),
              url: Uri.parse(
                  'https://discord.com/application-directory/${context.client.user.id}/store/${choice.skuId}'),
            ),
          ]),
        ];
        await context.respond(preview, level: ResponseLevel.hint);
        return;
      }

      final alreadyOwned = isOwned(choice);
      final labels = {
        'equip': await getString(
            user, alreadyOwned ? 'shop_equip' : 'shop_buy_equip'),
        'buy': await getString(user, 'shop_buy_only'),
        'cancel': await getString(user, 'shop_cancel'),
      };
      final action = await context.getButtonSelection<String>(
        ['equip', if (!alreadyOwned) 'buy', 'cancel'],
        preview,
        styles: {
          'equip': ButtonStyle.success,
          'buy': ButtonStyle.primary,
          'cancel': ButtonStyle.secondary,
        },
        toButton: (value) => ButtonBuilder(
          style: ButtonStyle.secondary,
          label: labels[value],
          customId: value,
        ),
        level: ResponseLevel.hint,
        timeout: const Duration(minutes: 2),
      );
      if (action == 'cancel') {
        await context.respond(
          MessageBuilder(content: await getString(user, 'shop_cancelled')),
          level: ResponseLevel.hint,
        );
        return;
      }

      final error = await withConnection(
        (connection) => economy.buyOrEquip(
          connection,
          user.id.toString(),
          choice,
          equip: action == 'equip',
        ),
      );
      if (error != null) {
        await replyError(context, error);
        return;
      }

      await replySuccess(
          context,
          alreadyOwned
              ? 'shop_equipped'
              : action == 'equip'
                  ? 'shop_bought'
                  : 'shop_bought_only',
          replace: {'&name': choice.name},
          level: ResponseLevel.hint);
    } on InteractionTimeoutException {
      return;
    } catch (e) {
      await replyCommandError(context, 'levels_error', 'shop', e);
    }
  },
);

final background = ChatCommand(
  'background',
  'Change the background of your profile card.',
  localizedDescriptions: {
    Locale.de: 'Den Hintergrund deiner Profilkarte wechseln.',
    Locale.enUs: 'Change the background of your profile card.',
    Locale.da: 'Skift baggrunden på dit profilkort.',
    Locale.esEs: 'Cambiar el fondo de tu tarjeta de perfil.',
    Locale.fr: 'Changer le fond de ta carte de profil.',
    Locale.ru: 'Сменить фон карточки профиля.',
    Locale.hi: 'अपने प्रोफ़ाइल कार्ड का बैकग्राउंड बदलें।',
    Locale.zhCn: '更换资料卡的背景。',
    Locale.ja: 'プロフィールカードの背景を変更します。',
    Locale.ko: '프로필 카드의 배경을 변경합니다.',
    Locale.es419: 'Cambiar el fondo de tu tarjeta de perfil.',
    Locale.ptBr: 'Mudar o fundo do seu cartão de perfil.',
    Locale.tr: 'Profil kartının arka planını değiştir.',
    Locale.pl: 'Zmień tło swojej karty profilu.',
    Locale.it: 'Cambia lo sfondo della tua scheda profilo.',
    Locale.uk: 'Змінити фон своєї картки профілю.',
    Locale.vi: 'Đổi hình nền thẻ hồ sơ của bạn.',
    Locale.th: 'เปลี่ยนพื้นหลังการ์ดโปรไฟล์ของคุณ',
    Locale.zhTw: '更換個人檔案卡的背景。',
  },
  (
    ChatContext context,
    @Description('One of your backgrounds, or the default.', {
      Locale.de: 'Einer deiner Hintergründe oder der Standard.',
      Locale.enUs: 'One of your backgrounds, or the default.',
      Locale.da: 'En af dine baggrunde eller standard.',
      Locale.esEs: 'Uno de tus fondos o el predeterminado.',
      Locale.fr: 'Un de tes fonds ou celui par défaut.',
      Locale.ru: 'Один из твоих фонов или стандартный.',
      Locale.hi: 'आपका कोई बैकग्राउंड या डिफ़ॉल्ट।',
      Locale.zhCn: '你的一个背景，或默认背景。',
      Locale.ja: '持っている背景、または既定のもの。',
      Locale.ko: '보유한 배경 또는 기본값.',
      Locale.es419: 'Uno de tus fondos o el predeterminado.',
      Locale.ptBr: 'Um dos seus fundos, ou o padrão.',
      Locale.tr: 'Arka planlarından biri ya da varsayılan.',
      Locale.pl: 'Jedno z twoich teł albo domyślne.',
      Locale.it: 'Uno dei tuoi sfondi, o quello predefinito.',
      Locale.uk: 'Один із твоїх фонів або стандартний.',
      Locale.vi: 'Một trong các hình nền của bạn, hoặc mặc định.',
      Locale.th: 'พื้นหลังหนึ่งของคุณ หรือค่าเริ่มต้น',
      Locale.zhTw: '你的其中一個背景，或預設背景。',
    })
    @Autocomplete(backgroundChoices)
    String name,
  ) =>
      equipItem(context, 'background', name),
);

final frame = ChatCommand(
  'frame',
  'Change the avatar frame of your profile card.',
  localizedDescriptions: {
    Locale.de: 'Den Avatar-Rahmen deiner Profilkarte wechseln.',
    Locale.enUs: 'Change the avatar frame of your profile card.',
    Locale.da: 'Skift avatarrammen på dit profilkort.',
    Locale.esEs: 'Cambiar el marco de avatar de tu tarjeta de perfil.',
    Locale.fr: 'Changer le cadre d\'avatar de ta carte de profil.',
    Locale.ru: 'Сменить рамку аватара на карточке профиля.',
    Locale.hi: 'अपने प्रोफ़ाइल कार्ड का अवतार फ़्रेम बदलें।',
    Locale.zhCn: '更换资料卡的头像框。',
    Locale.ja: 'プロフィールカードのアバターフレームを変更します。',
    Locale.ko: '프로필 카드의 아바타 테두리를 변경합니다.',
    Locale.es419: 'Cambiar el marco de avatar de tu tarjeta de perfil.',
    Locale.ptBr: 'Mudar a moldura de avatar do seu cartão de perfil.',
    Locale.tr: 'Profil kartının avatar çerçevesini değiştir.',
    Locale.pl: 'Zmień ramkę awatara na swojej karcie profilu.',
    Locale.it: 'Cambia la cornice avatar della tua scheda profilo.',
    Locale.uk: 'Змінити рамку аватара на картці профілю.',
    Locale.vi: 'Đổi khung ảnh đại diện trên thẻ hồ sơ.',
    Locale.th: 'เปลี่ยนกรอบอวตาร์บนการ์ดโปรไฟล์',
    Locale.zhTw: '更換個人檔案卡的頭像框。',
  },
  (
    ChatContext context,
    @Description('One of your avatar frames, or none.', {
      Locale.de: 'Einer deiner Avatar-Rahmen oder keiner.',
      Locale.enUs: 'One of your avatar frames, or none.',
      Locale.da: 'En af dine avatarrammer eller ingen.',
      Locale.esEs: 'Uno de tus marcos de avatar o ninguno.',
      Locale.fr: 'Un de tes cadres d\'avatar ou aucun.',
      Locale.ru: 'Одна из твоих рамок аватара или без рамки.',
      Locale.hi: 'आपका कोई अवतार फ़्रेम या कोई नहीं।',
      Locale.zhCn: '你的一个头像框，或不使用。',
      Locale.ja: '持っているアバターフレーム、またはなし。',
      Locale.ko: '보유한 아바타 테두리 또는 없음.',
      Locale.es419: 'Uno de tus marcos de avatar o ninguno.',
      Locale.ptBr: 'Uma das suas molduras de avatar, ou nenhuma.',
      Locale.tr: 'Avatar çerçevelerinden biri ya da hiçbiri.',
      Locale.pl: 'Jedna z twoich ramek awatara albo żadna.',
      Locale.it: 'Una delle tue cornici avatar, o nessuna.',
      Locale.uk: 'Одна з твоїх рамок аватара або жодної.',
      Locale.vi: 'Một trong các khung của bạn, hoặc không khung.',
      Locale.th: 'กรอบอวตาร์หนึ่งของคุณ หรือไม่ใช้กรอบ',
      Locale.zhTw: '你的其中一個頭像框，或不使用。',
    })
    @Autocomplete(frameChoices)
    String name,
  ) =>
      equipItem(context, 'frame', name),
);

final bar = ChatCommand(
  'bar',
  'Change the progress bar of your profile card.',
  localizedDescriptions: {
    Locale.de: 'Den Fortschrittsbalken deiner Profilkarte wechseln.',
    Locale.enUs: 'Change the progress bar of your profile card.',
    Locale.da: 'Skift statuslinjen på dit profilkort.',
    Locale.esEs: 'Cambiar la barra de progreso de tu tarjeta de perfil.',
    Locale.fr: 'Changer la barre de progression de ta carte de profil.',
    Locale.ru: 'Сменить полоску прогресса на карточке профиля.',
    Locale.hi: 'अपने प्रोफ़ाइल कार्ड का प्रोग्रेस बार बदलें।',
    Locale.zhCn: '更换资料卡的进度条。',
    Locale.ja: 'プロフィールカードの進行バーを変更します。',
    Locale.ko: '프로필 카드의 진행 막대를 변경합니다.',
    Locale.es419: 'Cambiar la barra de progreso de tu tarjeta de perfil.',
    Locale.ptBr: 'Mudar a barra de progresso do seu cartão de perfil.',
    Locale.tr: 'Profil kartının ilerleme çubuğunu değiştir.',
    Locale.pl: 'Zmień pasek postępu na swojej karcie profilu.',
    Locale.it: 'Cambia la barra di avanzamento della tua scheda profilo.',
    Locale.uk: 'Змінити смугу прогресу на картці профілю.',
    Locale.vi: 'Đổi thanh tiến trình trên thẻ hồ sơ.',
    Locale.th: 'เปลี่ยนแถบความคืบหน้าบนการ์ดโปรไฟล์',
    Locale.zhTw: '更換個人檔案卡的進度條。',
  },
  (
    ChatContext context,
    @Description('One of your progress bars, or the default.', {
      Locale.de: 'Einer deiner Fortschrittsbalken oder der Standard.',
      Locale.enUs: 'One of your progress bars, or the default.',
      Locale.da: 'En af dine statuslinjer eller standard.',
      Locale.esEs: 'Una de tus barras de progreso o la predeterminada.',
      Locale.fr: 'Une de tes barres de progression ou celle par défaut.',
      Locale.ru: 'Одна из твоих полосок прогресса или стандартная.',
      Locale.hi: 'आपका कोई प्रोग्रेस बार या डिफ़ॉल्ट।',
      Locale.zhCn: '你的一个进度条，或默认进度条。',
      Locale.ja: '持っている進行バー、または既定のもの。',
      Locale.ko: '보유한 진행 막대 또는 기본값.',
      Locale.es419: 'Una de tus barras de progreso o la predeterminada.',
      Locale.ptBr: 'Uma das suas barras de progresso, ou a padrão.',
      Locale.tr: 'İlerleme çubuklarından biri ya da varsayılan.',
      Locale.pl: 'Jeden z twoich pasków postępu albo domyślny.',
      Locale.it: 'Una delle tue barre di avanzamento, o quella predefinita.',
      Locale.uk: 'Одна з твоїх смуг прогресу або стандартна.',
      Locale.vi: 'Một trong các thanh tiến trình của bạn, hoặc mặc định.',
      Locale.th: 'แถบความคืบหน้าหนึ่งของคุณ หรือค่าเริ่มต้น',
      Locale.zhTw: '你的其中一個進度條，或預設進度條。',
    })
    @Autocomplete(barChoices)
    String name,
  ) =>
      equipItem(context, 'bar', name),
);

final leaderboard = ChatCommand(
  'leaderboard',
  'Show the members of this server with the most XP.',
  localizedDescriptions: {
    Locale.de: 'Die Mitglieder dieses Servers mit den meisten XP anzeigen.',
    Locale.enUs: 'Show the members of this server with the most XP.',
    Locale.da: 'Vis medlemmerne på denne server med mest XP.',
    Locale.esEs: 'Mostrar los miembros de este servidor con más XP.',
    Locale.fr: 'Afficher les membres de ce serveur avec le plus d\'XP.',
    Locale.ru: 'Показать участников этого сервера с наибольшим XP.',
    Locale.hi: 'इस सर्वर के सबसे ज़्यादा XP वाले सदस्य दिखाएँ।',
    Locale.zhCn: '显示此服务器经验值最多的成员。',
    Locale.ja: 'このサーバーで XP が最も多いメンバーを表示します。',
    Locale.ko: '이 서버에서 XP가 가장 많은 멤버를 표시합니다.',
    Locale.es419: 'Mostrar los miembros de este servidor con más XP.',
    Locale.ptBr: 'Mostrar os membros deste servidor com mais XP.',
    Locale.tr: 'Bu sunucuda en çok XP\'ye sahip üyeleri göster.',
    Locale.pl: 'Pokaż członków tego serwera z największą ilością XP.',
    Locale.it: 'Mostra i membri di questo server con più XP.',
    Locale.uk: 'Показати учасників цього сервера з найбільшим XP.',
    Locale.vi: 'Xem các thành viên có nhiều XP nhất máy chủ này.',
    Locale.th: 'แสดงสมาชิกในเซิร์ฟเวอร์นี้ที่มี XP มากที่สุด',
    Locale.zhTw: '顯示這個伺服器中 XP 最多的成員。',
  },
  (ChatContext context) async {
    final user = context.user;
    try {
      final guild = context.guild;
      if (guild == null) {
        await replyError(context, 'leaderboard_no_server');
        return;
      }
      final guildId = guild.id.toString();
      final enabled = await withConnection(
          (connection) => economy.serverLevelsEnabled(connection, guildId));
      if (!enabled) {
        await replyError(context, 'leaderboard_disabled');
        return;
      }
      final rows = await withConnection(
        (connection) => economy.leaderboard(connection, guildId: guildId),
      );

      final medals = ['🥇', '🥈', '🥉'];
      final names = await Future.wait(
          rows.map((row) => _leaderboardName(context, row.$1)));
      final lines = <String>[];
      for (final (place, (userId, xp)) in rows.indexed) {
        final prefix = place < 3 ? medals[place] : '`#${place + 1}`';
        final you = userId == user.id.toString() ? ' ←' : '';
        lines.add(
          '$prefix ${names[place]} · Level ${levelFromXp(xp).level} · ${formatNumber(xp)}\u00a0XP$you',
        );
      }

      await context.respond(
        MessageBuilder(
          allowedMentions: noMentions,
          embeds: [
            EmbedBuilder(
              color: await getUserColorFromDatabase(user.id),
              title: await getString(user, 'leaderboard_server'),
              description: lines.isEmpty
                  ? await getString(user, 'leaderboard_empty')
                  : lines.join('\n'),
            ),
          ],
        ),
      );
    } catch (e) {
      await replyCommandError(context, 'levels_error', 'leaderboard', e);
    }
  },
);
