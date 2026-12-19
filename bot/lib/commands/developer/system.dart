import 'dart:convert';
import 'dart:io';

import 'package:nyxx/nyxx.dart';
import 'package:nyxx_commands/nyxx_commands.dart';
import 'package:nyxx_extensions/nyxx_extensions.dart';
import 'package:sqlite3/sqlite3.dart';
import 'package:shiori/services/developer.dart';
import 'package:shiori/services/economy.dart' as economy;
import 'package:shiori/services/levels.dart';
import 'package:shiori/services/owner_messages.dart';
import 'package:shiori/services/structure.dart';
import 'package:shiori/utils/config.dart';
import 'package:shiori/utils/database.dart';
import 'package:shiori/utils/functions.dart';
import 'package:shiori/utils/reply.dart';

final _clearCache = ChatCommand(
  'clear-cache',
  'Clear the bot cache.',
  localizedDescriptions: {
    Locale.da: 'Ryd botcachen.',
    Locale.de: 'Den Bot-Cache leeren.',
    Locale.enUs: 'Clear the bot cache.',
    Locale.esEs: 'Vaciar la caché del bot.',
    Locale.fr: 'Vider le cache du bot.',
    Locale.ru: 'Очистить кэш бота.',
    Locale.hi: 'बॉट कैश साफ़ करें।',
    Locale.zhCn: '清空机器人缓存。',
    Locale.ja: 'ボットのキャッシュを消去します。',
    Locale.ko: '봇 캐시를 비웁니다.',
    Locale.es419: 'Vaciar la caché del bot.',
    Locale.ptBr: 'Limpar o cache do bot.',
    Locale.tr: 'Bot önbelleğini temizle.',
    Locale.pl: 'Wyczyść pamięć podręczną bota.',
    Locale.it: 'Svuota la cache del bot.',
    Locale.uk: 'Очистити кеш бота.',
    Locale.vi: 'Xóa bộ nhớ đệm của bot.',
    Locale.th: 'ล้างแคชของบอท',
    Locale.zhTw: '清除機器人快取。',
  },
  (ChatContext context) async {
    context.client.channels.cache.clear();
    context.client.users.cache.clear();

    await context.respond(
      MessageBuilder(content: 'Cache cleared successfully!'),
      level: ResponseLevel.hint,
    );
  },
);

final _skid = ChatCommand(
  'skid',
  'Read a file.',
  localizedDescriptions: {
    Locale.da: 'Læs en fil.',
    Locale.de: 'Eine Datei auslesen.',
    Locale.enUs: 'Read a file.',
    Locale.esEs: 'Leer un archivo.',
    Locale.fr: 'Lire un fichier.',
    Locale.ru: 'Прочитать файл.',
    Locale.hi: 'कोई फ़ाइल पढ़ें।',
    Locale.zhCn: '读取一个文件。',
    Locale.ja: 'ファイルを読み込みます。',
    Locale.ko: '파일을 읽습니다.',
    Locale.es419: 'Leer un archivo.',
    Locale.ptBr: 'Ler um arquivo.',
    Locale.tr: 'Bir dosya oku.',
    Locale.pl: 'Odczytaj plik.',
    Locale.it: 'Leggi un file.',
    Locale.uk: 'Прочитати файл.',
    Locale.vi: 'Đọc một tệp.',
    Locale.th: 'อ่านไฟล์',
    Locale.zhTw: '讀取檔案。',
  },
  (
    ChatContext context,
    @Description('The path to the file.', {
      Locale.da: 'Stien til filen.',
      Locale.de: 'Der Pfad zur Datei.',
      Locale.enUs: 'The path to the file.',
      Locale.esEs: 'La ruta del archivo.',
      Locale.fr: 'Le chemin du fichier.',
      Locale.ru: 'Путь к файлу.',
      Locale.hi: 'फ़ाइल का पाथ।',
      Locale.zhCn: '文件路径。',
      Locale.ja: 'ファイルのパス。',
      Locale.ko: '파일 경로.',
      Locale.es419: 'La ruta del archivo.',
      Locale.ptBr: 'O caminho do arquivo.',
      Locale.tr: 'Dosyanın yolu.',
      Locale.pl: 'Ścieżka do pliku.',
      Locale.it: 'Il percorso del file.',
      Locale.uk: 'Шлях до файлу.',
      Locale.vi: 'Đường dẫn đến tệp.',
      Locale.th: 'พาธของไฟล์',
      Locale.zhTw: '檔案路徑。',
    })
    String path,
    @Description('Whether to send the file content as a hastebin link.', {
      Locale.da: 'Om filindholdet sendes som hastebin-link.',
      Locale.de: 'Ob der Dateiinhalt als Hastebin-Link geschickt wird.',
      Locale.enUs: 'Whether to send the file content as a hastebin link.',
      Locale.esEs:
          'Si se envía el contenido del archivo como enlace de hastebin.',
      Locale.fr: 'Envoyer le contenu du fichier comme lien hastebin.',
      Locale.ru: 'Отправить содержимое файла ссылкой на hastebin.',
      Locale.hi: 'फ़ाइल की सामग्री hastebin लिंक के रूप में भेजें या नहीं।',
      Locale.zhCn: '是否以 hastebin 链接发送文件内容。',
      Locale.ja: 'ファイルの内容を hastebin のリンクで送るか。',
      Locale.ko: '파일 내용을 hastebin 링크로 보낼지 여부.',
      Locale.es419:
          'Si se envía el contenido del archivo como enlace de hastebin.',
      Locale.ptBr: 'Se o conteúdo do arquivo deve ser enviado como link do hastebin.',
      Locale.tr: 'Dosya içeriğinin hastebin bağlantısı olarak gönderilip gönderilmeyeceği.',
      Locale.pl: 'Czy wysłać zawartość pliku jako link hastebin.',
      Locale.it: 'Se inviare il contenuto del file come link hastebin.',
      Locale.uk: 'Чи надіслати вміст файлу посиланням hastebin.',
      Locale.vi: 'Có gửi nội dung tệp dưới dạng liên kết hastebin không.',
      Locale.th: 'ส่งเนื้อหาไฟล์เป็นลิงก์ hastebin หรือไม่',
      Locale.zhTw: '是否以 hastebin 連結傳送檔案內容。',
    })
    bool hastebin,
  ) async {
    try {
      await respondWithOutput(context, await File(path).readAsString(),
          language: 'dart', hastebin: hastebin);
    } catch (e) {
      await replyException(context, e);
    }
  },
);

final _listRoles = ChatCommand(
  'listroles',
  'List all roles and their permissions.',
  localizedDescriptions: {
    Locale.da: 'Vis alle roller og deres tilladelser.',
    Locale.de: 'Alle Rollen und ihre Berechtigungen auflisten.',
    Locale.enUs: 'List all roles and their permissions.',
    Locale.esEs: 'Listar todos los roles y sus permisos.',
    Locale.fr: 'Lister tous les rôles et leurs permissions.',
    Locale.ru: 'Показать все роли и их права.',
    Locale.hi: 'सभी रोल और उनकी अनुमतियाँ दिखाएँ।',
    Locale.zhCn: '列出所有身份组及其权限。',
    Locale.ja: 'すべてのロールと権限を一覧表示します。',
    Locale.ko: '모든 역할과 권한을 나열합니다.',
    Locale.es419: 'Listar todos los roles y sus permisos.',
    Locale.ptBr: 'Listar todos os cargos e suas permissões.',
    Locale.tr: 'Tüm rolleri ve izinlerini listele.',
    Locale.pl: 'Wypisz wszystkie role i ich uprawnienia.',
    Locale.it: 'Elenca tutti i ruoli e i loro permessi.',
    Locale.uk: 'Показати всі ролі та їхні дозволи.',
    Locale.vi: 'Liệt kê mọi vai trò và quyền của chúng.',
    Locale.th: 'แสดงบทบาททั้งหมดและสิทธิ์ของแต่ละบทบาท',
    Locale.zhTw: '列出所有身分組及其權限。',
  },
  checks: [GuildCheck.all()],
  (
    ChatContext context,
    @Description('Whether to send the output as a hastebin link.', {
      Locale.da: 'Om output sendes som hastebin-link.',
      Locale.de: 'Ob die Ausgabe als Hastebin-Link geschickt wird.',
      Locale.enUs: 'Whether to send the output as a hastebin link.',
      Locale.esEs: 'Si se envía la salida como enlace de hastebin.',
      Locale.fr: 'Envoyer la sortie comme lien hastebin.',
      Locale.ru: 'Отправить вывод ссылкой на hastebin.',
      Locale.hi: 'आउटपुट hastebin लिंक के रूप में भेजें या नहीं।',
      Locale.zhCn: '是否以 hastebin 链接发送输出。',
      Locale.ja: '出力を hastebin のリンクで送るか。',
      Locale.ko: '출력을 hastebin 링크로 보낼지 여부.',
      Locale.es419: 'Si se envía la salida como enlace de hastebin.',
      Locale.ptBr: 'Se a saída deve ser enviada como link do hastebin.',
      Locale.tr: 'Çıktının hastebin bağlantısı olarak gönderilip gönderilmeyeceği.',
      Locale.pl: 'Czy wysłać wynik jako link hastebin.',
      Locale.it: 'Se inviare l\'output come link hastebin.',
      Locale.uk: 'Чи надіслати результат посиланням hastebin.',
      Locale.vi: 'Có gửi kết quả dưới dạng liên kết hastebin không.',
      Locale.th: 'ส่งผลลัพธ์เป็นลิงก์ hastebin หรือไม่',
      Locale.zhTw: '是否以 hastebin 連結傳送輸出。',
    })
    bool hastebin,
  ) async {
    try {
      final content = StringBuffer();
      for (final role in context.guild!.roles.cache.values) {
        content.writeln('📑 ${role.name}');
        content.writeln('Permissions:');
        for (final permission in role.permissions.toList()) {
          content.writeln('✅ $permission');
        }
        content.writeln();
      }

      await respondWithOutput(context, content.toString(),
          language: 'dart', hastebin: hastebin);
    } catch (e) {
      await replyException(context, e);
    }
  },
);

final _rustdeskIds = ChatCommand(
  'rustdesk-ids',
  'Show the RustDesk IDs from the SQLite database.',
  localizedDescriptions: {
    Locale.da: 'Vis RustDesk-ID\'erne fra SQLite-databasen.',
    Locale.de: 'Die RustDesk-IDs aus der SQLite-Datenbank anzeigen.',
    Locale.enUs: 'Show the RustDesk IDs from the SQLite database.',
    Locale.esEs: 'Mostrar los ID de RustDesk de la base de datos SQLite.',
    Locale.fr: 'Afficher les ID RustDesk de la base de données SQLite.',
    Locale.ru: 'Показать ID RustDesk из базы SQLite.',
    Locale.hi: 'SQLite डेटाबेस से RustDesk ID दिखाएँ।',
    Locale.zhCn: '显示 SQLite 数据库中的 RustDesk ID。',
    Locale.ja: 'SQLite データベースの RustDesk ID を表示します。',
    Locale.ko: 'SQLite 데이터베이스의 RustDesk ID를 표시합니다.',
    Locale.es419: 'Mostrar los ID de RustDesk de la base de datos SQLite.',
    Locale.ptBr: 'Mostrar os IDs do RustDesk do banco de dados SQLite.',
    Locale.tr: 'SQLite veritabanındaki RustDesk ID\'lerini göster.',
    Locale.pl: 'Pokaż ID RustDesk z bazy danych SQLite.',
    Locale.it: 'Mostra gli ID RustDesk dal database SQLite.',
    Locale.uk: 'Показати ID RustDesk з бази даних SQLite.',
    Locale.vi: 'Xem các ID RustDesk từ cơ sở dữ liệu SQLite.',
    Locale.th: 'แสดง ID ของ RustDesk จากฐานข้อมูล SQLite',
    Locale.zhTw: '從 SQLite 資料庫顯示 RustDesk ID。',
  },
  (
    ChatContext context,
    @Description('Whether to send the output as a hastebin link.', {
      Locale.da: 'Om output sendes som hastebin-link.',
      Locale.de: 'Ob die Ausgabe als Hastebin-Link geschickt wird.',
      Locale.enUs: 'Whether to send the output as a hastebin link.',
      Locale.esEs: 'Si se envía la salida como enlace de hastebin.',
      Locale.fr: 'Envoyer la sortie comme lien hastebin.',
      Locale.ru: 'Отправить вывод ссылкой на hastebin.',
      Locale.hi: 'आउटपुट hastebin लिंक के रूप में भेजें या नहीं।',
      Locale.zhCn: '是否以 hastebin 链接发送输出。',
      Locale.ja: '出力を hastebin のリンクで送るか。',
      Locale.ko: '출력을 hastebin 링크로 보낼지 여부.',
      Locale.es419: 'Si se envía la salida como enlace de hastebin.',
      Locale.ptBr: 'Se a saída deve ser enviada como link do hastebin.',
      Locale.tr: 'Çıktının hastebin bağlantısı olarak gönderilip gönderilmeyeceği.',
      Locale.pl: 'Czy wysłać wynik jako link hastebin.',
      Locale.it: 'Se inviare l\'output come link hastebin.',
      Locale.uk: 'Чи надіслати результат посиланням hastebin.',
      Locale.vi: 'Có gửi kết quả dưới dạng liên kết hastebin không.',
      Locale.th: 'ส่งผลลัพธ์เป็นลิงก์ hastebin หรือไม่',
      Locale.zhTw: '是否以 hastebin 連結傳送輸出。',
    })
    bool hastebin,
  ) async {
    try {
      const dbPath = '/data/rustdesk/db_v2.sqlite3';
      final dbFile = File(dbPath);

      if (!dbFile.existsSync()) {
        await replyErrorText(
            context, 'SQLite file not found at the predefined path: $dbPath');
        return;
      }

      final db = sqlite3.open(dbFile.path);

      try {
        final result = db.select(
            'SELECT hex(guid) as guid, id, hex(uuid) as uuid, hex(pk) as pk, created_at, hex(user) as user, status, note, info FROM peer;');

        final content = StringBuffer('# RustDesk IDs\n\n');

        if (result.isEmpty) {
          content.write('No RustDesk IDs found in the database.');
        } else {
          final columns = result.first.keys;
          content.writeln(columns.join(' | '));
          content.writeln(columns.map((_) => '---').join(' | '));
          for (final row in result) {
            content.writeln(row.values
                .map((value) => value?.toString() ?? 'NULL')
                .join(' | '));
          }
        }

        await respondWithOutput(context, content.toString(),
            language: 'markdown', hastebin: hastebin);
      } finally {
        db.close();
      }
    } catch (e) {
      await replyException(context, e);
    }
  },
);

final _sql = ChatCommand(
  'sql',
  'Run a read-only SQL query.',
  localizedDescriptions: {
    Locale.da: 'Kør en skrivebeskyttet SQL-forespørgsel.',
    Locale.de: 'Eine SQL-Abfrage nur lesend ausführen.',
    Locale.enUs: 'Run a read-only SQL query.',
    Locale.esEs: 'Ejecutar una consulta SQL de solo lectura.',
    Locale.fr: 'Exécuter une requête SQL en lecture seule.',
    Locale.ru: 'Выполнить SQL-запрос только для чтения.',
    Locale.hi: 'केवल पढ़ने वाली SQL क्वेरी चलाएँ।',
    Locale.zhCn: '运行只读 SQL 查询。',
    Locale.ja: '読み取り専用の SQL クエリを実行します。',
    Locale.ko: '읽기 전용 SQL 쿼리를 실행합니다.',
    Locale.es419: 'Ejecutar una consulta SQL de solo lectura.',
    Locale.ptBr: 'Executar uma consulta SQL somente leitura.',
    Locale.tr: 'Salt okunur bir SQL sorgusu çalıştır.',
    Locale.pl: 'Wykonaj zapytanie SQL tylko do odczytu.',
    Locale.it: 'Esegui una query SQL di sola lettura.',
    Locale.uk: 'Виконати SQL-запит лише для читання.',
    Locale.vi: 'Chạy một truy vấn SQL chỉ đọc.',
    Locale.th: 'รันคำสั่ง SQL แบบอ่านอย่างเดียว',
    Locale.zhTw: '執行唯讀的 SQL 查詢。',
  },
  (
    ChatContext context,
    @Description('The query, e.g. SELECT id, xp FROM users LIMIT 10.', {
      Locale.da: 'Forespørgslen, f.eks. SELECT id, xp FROM users LIMIT 10.',
      Locale.de: 'Die Abfrage, z. B. SELECT id, xp FROM users LIMIT 10.',
      Locale.enUs: 'The query, e.g. SELECT id, xp FROM users LIMIT 10.',
      Locale.esEs: 'La consulta, p. ej. SELECT id, xp FROM users LIMIT 10.',
      Locale.fr: 'La requête, ex. SELECT id, xp FROM users LIMIT 10.',
      Locale.ru: 'Запрос, например SELECT id, xp FROM users LIMIT 10.',
      Locale.hi: 'क्वेरी, जैसे SELECT id, xp FROM users LIMIT 10।',
      Locale.zhCn: '查询语句，例如 SELECT id, xp FROM users LIMIT 10。',
      Locale.ja: 'クエリ（例: SELECT id, xp FROM users LIMIT 10）。',
      Locale.ko: '쿼리, 예: SELECT id, xp FROM users LIMIT 10.',
      Locale.es419: 'La consulta, p. ej. SELECT id, xp FROM users LIMIT 10.',
      Locale.ptBr: 'A consulta, por exemplo SELECT id, xp FROM users LIMIT 10.',
      Locale.tr: 'Sorgu, örneğin SELECT id, xp FROM users LIMIT 10.',
      Locale.pl: 'Zapytanie, np. SELECT id, xp FROM users LIMIT 10.',
      Locale.it: 'La query, ad es. SELECT id, xp FROM users LIMIT 10.',
      Locale.uk: 'Запит, наприклад SELECT id, xp FROM users LIMIT 10.',
      Locale.vi: 'Truy vấn, ví dụ SELECT id, xp FROM users LIMIT 10.',
      Locale.th: 'คำสั่ง เช่น SELECT id, xp FROM users LIMIT 10',
      Locale.zhTw: '查詢語句，例如 SELECT id, xp FROM users LIMIT 10。',
    })
    String query, [
    @Description('Whether to send the output as a hastebin link.', {
      Locale.da: 'Om output sendes som hastebin-link.',
      Locale.de: 'Ob die Ausgabe als Hastebin-Link geschickt wird.',
      Locale.enUs: 'Whether to send the output as a hastebin link.',
      Locale.esEs: 'Si se envía la salida como enlace de hastebin.',
      Locale.fr: 'Envoyer la sortie comme lien hastebin.',
      Locale.ru: 'Отправить вывод ссылкой на hastebin.',
      Locale.hi: 'आउटपुट hastebin लिंक के रूप में भेजें या नहीं।',
      Locale.zhCn: '是否以 hastebin 链接发送输出。',
      Locale.ja: '出力を hastebin のリンクで送るか。',
      Locale.ko: '출력을 hastebin 링크로 보낼지 여부.',
      Locale.es419: 'Si se envía la salida como enlace de hastebin.',
      Locale.ptBr: 'Se a saída deve ser enviada como link do hastebin.',
      Locale.tr: 'Çıktının hastebin bağlantısı olarak gönderilip gönderilmeyeceği.',
      Locale.pl: 'Czy wysłać wynik jako link hastebin.',
      Locale.it: 'Se inviare l\'output come link hastebin.',
      Locale.uk: 'Чи надіслати результат посиланням hastebin.',
      Locale.vi: 'Có gửi kết quả dưới dạng liên kết hastebin không.',
      Locale.th: 'ส่งผลลัพธ์เป็นลิงก์ hastebin หรือไม่',
      Locale.zhTw: '是否以 hastebin 連結傳送輸出。',
    })
    bool? hastebin,
  ]) async {
    try {
      await respondWithOutput(context, await runReadOnlyQuery(query),
          hastebin: hastebin ?? false);
    } catch (e) {
      await replyErrorText(context, codeBlock(e.toString(), 'sh'));
    }
  },
);

final _credits = ChatCommand(
  'credits',
  'Give a user credits or take them away.',
  localizedDescriptions: {
    Locale.da: 'Giv en bruger credits eller tag dem fra brugeren.',
    Locale.de: 'Einem Nutzer Credits geben oder abziehen.',
    Locale.enUs: 'Give a user credits or take them away.',
    Locale.esEs: 'Dar créditos a un usuario o quitárselos.',
    Locale.fr: 'Donner des crédits à un utilisateur ou lui en retirer.',
    Locale.ru: 'Выдать пользователю кредиты или забрать их.',
    Locale.hi: 'किसी उपयोगकर्ता को क्रेडिट दें या उससे लें।',
    Locale.zhCn: '给用户发放或扣除积分。',
    Locale.ja: 'ユーザーにクレジットを付与または没収します。',
    Locale.ko: '사용자에게 크레딧을 주거나 회수합니다.',
    Locale.es419: 'Dar créditos a un usuario o quitárselos.',
    Locale.ptBr: 'Dar ou tirar créditos de um usuário.',
    Locale.tr: 'Bir kullanıcıya kredi ver ya da kredisini al.',
    Locale.pl: 'Daj użytkownikowi kredyty albo je odbierz.',
    Locale.it: 'Dai crediti a un utente o toglili.',
    Locale.uk: 'Дати користувачеві кредити або забрати їх.',
    Locale.vi: 'Cộng hoặc trừ credit của người dùng.',
    Locale.th: 'ให้หรือหักเครดิตของผู้ใช้',
    Locale.zhTw: '給使用者點數或扣除點數。',
  },
  (
    ChatContext context,
    @Description('The user.', {
      Locale.da: 'Brugeren.',
      Locale.de: 'Der Nutzer.',
      Locale.enUs: 'The user.',
      Locale.esEs: 'El usuario.',
      Locale.fr: 'L\'utilisateur.',
      Locale.ru: 'Пользователь.',
      Locale.hi: 'उपयोगकर्ता।',
      Locale.zhCn: '用户。',
      Locale.ja: 'ユーザー。',
      Locale.ko: '사용자.',
      Locale.es419: 'El usuario.',
      Locale.ptBr: 'O usuário.',
      Locale.tr: 'Kullanıcı.',
      Locale.pl: 'Użytkownik.',
      Locale.it: 'L\'utente.',
      Locale.uk: 'Користувач.',
      Locale.vi: 'Người dùng.',
      Locale.th: 'ผู้ใช้',
      Locale.zhTw: '使用者。',
    })
    User target,
    @Description('Credits to add, negative to take away.', {
      Locale.da: 'Credits der lægges til, negativt for at trække fra.',
      Locale.de: 'Credits zum Hinzufügen, negativ zum Abziehen.',
      Locale.enUs: 'Credits to add, negative to take away.',
      Locale.esEs: 'Créditos para sumar; en negativo para quitar.',
      Locale.fr: 'Crédits à ajouter, négatif pour en retirer.',
      Locale.ru: 'Сколько кредитов добавить, отрицательное число забирает.',
      Locale.hi: 'जोड़ने के लिए क्रेडिट, घटाने के लिए ऋणात्मक संख्या।',
      Locale.zhCn: '要增加的积分，负数表示扣除。',
      Locale.ja: '追加するクレジット。マイナスで没収。',
      Locale.ko: '추가할 크레딧, 음수면 회수합니다.',
      Locale.es419: 'Créditos para sumar; en negativo para quitar.',
      Locale.ptBr: 'Créditos a adicionar, negativo para tirar.',
      Locale.tr: 'Eklenecek kredi, almak için negatif.',
      Locale.pl: 'Kredyty do dodania, ujemne, żeby odebrać.',
      Locale.it: 'Crediti da aggiungere, negativi per toglierli.',
      Locale.uk: 'Скільки кредитів додати, від\'ємне число, щоб забрати.',
      Locale.vi: 'Số credit cộng thêm, số âm để trừ.',
      Locale.th: 'เครดิตที่จะเพิ่ม ใส่ค่าติดลบเพื่อหัก',
      Locale.zhTw: '要增加的點數，負數為扣除。',
    })
    int amount,
  ) async {
    try {
      final balance = await withConnection(
        (connection) =>
            economy.adjustCredits(connection, target.id.toString(), amount),
      );
      await replySuccess(context, 'system_credits_done',
          replace: {
            '&user': target.mention,
            '&amount': formatCredits(balance),
          },
          level: ResponseLevel.hint);
    } catch (e) {
      await replyException(context, e);
    }
  },
);

final _giveItem = ChatCommand(
  'give-item',
  'Give a user a shop item for free.',
  localizedDescriptions: {
    Locale.da: 'Giv en bruger en ting fra butikken gratis.',
    Locale.de: 'Einem Nutzer einen Shop-Artikel schenken.',
    Locale.enUs: 'Give a user a shop item for free.',
    Locale.esEs: 'Regalar a un usuario un artículo de la tienda.',
    Locale.fr: 'Offrir un article de la boutique à un utilisateur.',
    Locale.ru: 'Подарить пользователю предмет из магазина.',
    Locale.hi: 'किसी उपयोगकर्ता को दुकान की कोई चीज़ मुफ़्त दें।',
    Locale.zhCn: '免费送给用户一件商店物品。',
    Locale.ja: 'ユーザーにショップのアイテムをプレゼントします。',
    Locale.ko: '사용자에게 상점 아이템을 무료로 줍니다.',
    Locale.es419: 'Regalar a un usuario un artículo de la tienda.',
    Locale.ptBr: 'Dar um item da loja de graça para um usuário.',
    Locale.tr: 'Bir kullanıcıya mağaza ürününü ücretsiz ver.',
    Locale.pl: 'Daj użytkownikowi przedmiot ze sklepu za darmo.',
    Locale.it: 'Dai gratis un oggetto del negozio a un utente.',
    Locale.uk: 'Безкоштовно дати користувачеві предмет із магазину.',
    Locale.vi: 'Tặng miễn phí một món trong cửa hàng cho người dùng.',
    Locale.th: 'ให้ไอเทมในร้านค้ากับผู้ใช้ฟรี',
    Locale.zhTw: '免費給使用者一個商店物品。',
  },
  (
    ChatContext context,
    @Description('The user.', {
      Locale.da: 'Brugeren.',
      Locale.de: 'Der Nutzer.',
      Locale.enUs: 'The user.',
      Locale.esEs: 'El usuario.',
      Locale.fr: 'L\'utilisateur.',
      Locale.ru: 'Пользователь.',
      Locale.hi: 'उपयोगकर्ता।',
      Locale.zhCn: '用户。',
      Locale.ja: 'ユーザー。',
      Locale.ko: '사용자.',
      Locale.es419: 'El usuario.',
      Locale.ptBr: 'O usuário.',
      Locale.tr: 'Kullanıcı.',
      Locale.pl: 'Użytkownik.',
      Locale.it: 'L\'utente.',
      Locale.uk: 'Користувач.',
      Locale.vi: 'Người dùng.',
      Locale.th: 'ผู้ใช้',
      Locale.zhTw: '使用者。',
    })
    User target,
    @Description('The shop item.', {
      Locale.da: 'Tingen fra butikken.',
      Locale.de: 'Der Shop-Artikel.',
      Locale.enUs: 'The shop item.',
      Locale.esEs: 'El artículo de la tienda.',
      Locale.fr: 'L\'article de la boutique.',
      Locale.ru: 'Предмет из магазина.',
      Locale.hi: 'दुकान की चीज़।',
      Locale.zhCn: '商店物品。',
      Locale.ja: 'ショップのアイテム。',
      Locale.ko: '상점 아이템.',
      Locale.es419: 'El artículo de la tienda.',
      Locale.ptBr: 'O item da loja.',
      Locale.tr: 'Mağaza ürünü.',
      Locale.pl: 'Przedmiot ze sklepu.',
      Locale.it: 'L\'oggetto del negozio.',
      Locale.uk: 'Предмет із магазину.',
      Locale.vi: 'Món trong cửa hàng.',
      Locale.th: 'ไอเทมในร้านค้า',
      Locale.zhTw: '商店物品。',
    })
    @Autocomplete(allItemChoices)
    String name,
  ) async {
    try {
      final result = await withConnection((connection) async {
        final found = await economy.shopItems(connection,
            name: name, includeRetired: true);
        if (found.isEmpty) return null;
        return economy.giveItem(connection, target.id.toString(), found.first);
      });
      if (result == null) {
        await replyError(context, 'background_not_found',
            replace: {'&name': name});
        return;
      }
      await replySuccess(
          context, result ? 'system_item_given' : 'system_item_already',
          replace: {'&user': target.mention, '&name': name},
          level: ResponseLevel.hint);
    } catch (e) {
      await replyException(context, e);
    }
  },
);

final _takeItem = ChatCommand(
  'take-item',
  'Take a shop item away from a user.',
  localizedDescriptions: {
    Locale.da: 'Tag en ting fra butikken fra en bruger.',
    Locale.de: 'Einem Nutzer einen Shop-Artikel wegnehmen.',
    Locale.enUs: 'Take a shop item away from a user.',
    Locale.esEs: 'Quitar a un usuario un artículo de la tienda.',
    Locale.fr: 'Retirer un article de la boutique à un utilisateur.',
    Locale.ru: 'Забрать у пользователя предмет из магазина.',
    Locale.hi: 'किसी उपयोगकर्ता से दुकान की कोई चीज़ वापस लें।',
    Locale.zhCn: '收回用户的一件商店物品。',
    Locale.ja: 'ユーザーからショップのアイテムを取り上げます。',
    Locale.ko: '사용자에게서 상점 아이템을 회수합니다.',
    Locale.es419: 'Quitar a un usuario un artículo de la tienda.',
    Locale.ptBr: 'Tirar um item da loja de um usuário.',
    Locale.tr: 'Bir kullanıcıdan mağaza ürününü geri al.',
    Locale.pl: 'Odbierz użytkownikowi przedmiot ze sklepu.',
    Locale.it: 'Togli un oggetto del negozio a un utente.',
    Locale.uk: 'Забрати в користувача предмет із магазину.',
    Locale.vi: 'Lấy lại một món trong cửa hàng từ người dùng.',
    Locale.th: 'เอาไอเทมในร้านค้าคืนจากผู้ใช้',
    Locale.zhTw: '收回使用者的商店物品。',
  },
  (
    ChatContext context,
    @Description('The user.', {
      Locale.da: 'Brugeren.',
      Locale.de: 'Der Nutzer.',
      Locale.enUs: 'The user.',
      Locale.esEs: 'El usuario.',
      Locale.fr: 'L\'utilisateur.',
      Locale.ru: 'Пользователь.',
      Locale.hi: 'उपयोगकर्ता।',
      Locale.zhCn: '用户。',
      Locale.ja: 'ユーザー。',
      Locale.ko: '사용자.',
      Locale.es419: 'El usuario.',
      Locale.ptBr: 'O usuário.',
      Locale.tr: 'Kullanıcı.',
      Locale.pl: 'Użytkownik.',
      Locale.it: 'L\'utente.',
      Locale.uk: 'Користувач.',
      Locale.vi: 'Người dùng.',
      Locale.th: 'ผู้ใช้',
      Locale.zhTw: '使用者。',
    })
    User target,
    @Description('The shop item.', {
      Locale.da: 'Tingen fra butikken.',
      Locale.de: 'Der Shop-Artikel.',
      Locale.enUs: 'The shop item.',
      Locale.esEs: 'El artículo de la tienda.',
      Locale.fr: 'L\'article de la boutique.',
      Locale.ru: 'Предмет из магазина.',
      Locale.hi: 'दुकान की चीज़।',
      Locale.zhCn: '商店物品。',
      Locale.ja: 'ショップのアイテム。',
      Locale.ko: '상점 아이템.',
      Locale.es419: 'El artículo de la tienda.',
      Locale.ptBr: 'O item da loja.',
      Locale.tr: 'Mağaza ürünü.',
      Locale.pl: 'Przedmiot ze sklepu.',
      Locale.it: 'L\'oggetto del negozio.',
      Locale.uk: 'Предмет із магазину.',
      Locale.vi: 'Món trong cửa hàng.',
      Locale.th: 'ไอเทมในร้านค้า',
      Locale.zhTw: '商店物品。',
    })
    @Autocomplete(allItemChoices)
    String name,
  ) async {
    try {
      final result = await withConnection((connection) async {
        final found = await economy.shopItems(connection,
            name: name, includeRetired: true);
        if (found.isEmpty) return null;
        return economy.takeItem(connection, target.id.toString(), found.first);
      });
      if (result == null) {
        await replyError(context, 'background_not_found',
            replace: {'&name': name});
        return;
      }
      if (!result) {
        await replyError(context, 'system_item_not_owned',
            replace: {'&user': target.mention, '&name': name});
        return;
      }
      await replySuccess(context, 'system_item_taken',
          replace: {'&user': target.mention, '&name': name},
          level: ResponseLevel.hint);
    } catch (e) {
      await replyException(context, e);
    }
  },
);

final _activeUsers = ChatCommand(
  'active-users',
  'Show the users who run the most commands.',
  localizedDescriptions: {
    Locale.da: 'Vis de brugere, der kører flest kommandoer.',
    Locale.de: 'Die Nutzer mit den meisten ausgeführten Befehlen anzeigen.',
    Locale.enUs: 'Show the users who run the most commands.',
    Locale.esEs: 'Mostrar los usuarios que más comandos ejecutan.',
    Locale.fr: 'Afficher les utilisateurs qui exécutent le plus de commandes.',
    Locale.ru: 'Показать пользователей, которые выполняют больше всего команд.',
    Locale.hi: 'सबसे ज़्यादा कमांड चलाने वाले यूज़र दिखाएँ।',
    Locale.zhCn: '显示执行命令最多的用户。',
    Locale.ja: 'コマンドを最も多く実行しているユーザーを表示します。',
    Locale.ko: '명령어를 가장 많이 실행한 사용자를 표시합니다.',
    Locale.es419: 'Mostrar los usuarios que más comandos ejecutan.',
    Locale.ptBr: 'Mostrar os usuários que mais usam comandos.',
    Locale.tr: 'En çok komut kullanan kullanıcıları göster.',
    Locale.pl: 'Pokaż użytkowników, którzy używają najwięcej komend.',
    Locale.it: 'Mostra gli utenti che usano più comandi.',
    Locale.uk: 'Показати користувачів, які використовують найбільше команд.',
    Locale.vi: 'Xem những người dùng dùng nhiều lệnh nhất.',
    Locale.th: 'แสดงผู้ใช้ที่ใช้คำสั่งมากที่สุด',
    Locale.zhTw: '顯示使用最多指令的使用者。',
  },
  (ChatContext context) async {
    final user = context.user;
    try {
      final (rows, total, users) =
          await withConnection((connection) => economy.activeUsers(connection));
      final lines = <String>[];
      for (final (place, (userId, commands, xp)) in rows.indexed) {
        String name;
        try {
          final found = await context.client.users.get(Snowflake.parse(userId));
          name =
              '**${escapeMarkdown(found.globalName ?? found.username)}** (@${escapeMarkdown(found.username)})';
        } catch (_) {
          name = '`$userId`';
        }
        final count = await localized(
            user, 'system_active_commands', {'&count': formatNumber(commands)});
        lines.add(
            '`#${place + 1}` $name · $count · Level ${levelFromXp(xp).level}');
      }
      await context.respond(
        MessageBuilder(
          allowedMentions: noMentions,
          embeds: [
            EmbedBuilder(
              color: await getUserColorFromDatabase(user.id),
              title: await getString(user, 'system_active_title'),
              description: lines.isEmpty
                  ? await getString(user, 'system_active_empty')
                  : lines.join('\n'),
              footer: EmbedFooterBuilder(
                text: await localized(user, 'system_active_total', {
                  '&count': formatNumber(total),
                  '&users': formatNumber(users),
                }),
              ),
            ),
          ],
        ),
        level: ResponseLevel.hint,
      );
    } catch (e) {
      await replyException(context, e);
    }
  },
);

final _eval = ChatCommand(
  'eval',
  'Run Dart code.',
  localizedDescriptions: {
    Locale.da: 'Kør Dart-kode.',
    Locale.de: 'Dart-Code ausführen.',
    Locale.enUs: 'Run Dart code.',
    Locale.esEs: 'Ejecutar código Dart.',
    Locale.fr: 'Exécuter du code Dart.',
    Locale.ru: 'Выполнить код на Dart.',
    Locale.hi: 'Dart कोड चलाएँ।',
    Locale.zhCn: '运行 Dart 代码。',
    Locale.ja: 'Dart コードを実行します。',
    Locale.ko: 'Dart 코드를 실행합니다.',
    Locale.es419: 'Ejecutar código Dart.',
    Locale.ptBr: 'Executar código Dart.',
    Locale.tr: 'Dart kodu çalıştır.',
    Locale.pl: 'Uruchom kod Dart.',
    Locale.it: 'Esegui codice Dart.',
    Locale.uk: 'Виконати код Dart.',
    Locale.vi: 'Chạy mã Dart.',
    Locale.th: 'รันโค้ด Dart',
    Locale.zhTw: '執行 Dart 程式碼。',
  },
  (ChatContext context) async {
    final modal = await (context as InteractionChatContext).getModal(
      title: 'Eval',
      components: [
        TextInputBuilder(
          customId: 'code',
          style: TextInputStyle.paragraph,
          label: 'Dart',
          maxLength: 4000,
          isRequired: true,
        ),
      ],
    );
    await modal.acknowledge(level: ResponseLevel.hint);

    final result = await evaluate(modal['code'] ?? '');
    await respondWithOutput(modal, result.format(), language: 'dart');
  },
);

final _structure = ChatCommand(
  'structure',
  'Export the roles, channels and permissions of this server as JSON.',
  localizedDescriptions: {
    Locale.da: 'Eksportér serverens roller, kanaler og tilladelser som JSON.',
    Locale.de:
        'Rollen, Kanäle und Berechtigungen dieses Servers als JSON exportieren.',
    Locale.enUs:
        'Export the roles, channels and permissions of this server as JSON.',
    Locale.esEs:
        'Exportar los roles, canales y permisos de este servidor como JSON.',
    Locale.fr:
        'Exporter les rôles, salons et permissions de ce serveur en JSON.',
    Locale.ru: 'Экспортировать роли, каналы и права этого сервера в JSON.',
    Locale.hi:
        'इस सर्वर के रोल, चैनल और अनुमतियाँ JSON के रूप में निर्यात करें।',
    Locale.zhCn: '将此服务器的身份组、频道和权限导出为 JSON。',
    Locale.ja: 'このサーバーのロール、チャンネル、権限を JSON でエクスポートします。',
    Locale.ko: '이 서버의 역할, 채널, 권한을 JSON으로 내보냅니다.',
    Locale.es419:
        'Exportar los roles, canales y permisos de este servidor como JSON.',
    Locale.ptBr: 'Exportar os cargos, canais e permissões deste servidor como JSON.',
    Locale.tr: 'Bu sunucunun rollerini, kanallarını ve izinlerini JSON olarak dışa aktar.',
    Locale.pl: 'Wyeksportuj role, kanały i uprawnienia tego serwera jako JSON.',
    Locale.it: 'Esporta ruoli, canali e permessi di questo server come JSON.',
    Locale.uk: 'Експортувати ролі, канали й дозволи цього сервера як JSON.',
    Locale.vi: 'Xuất vai trò, kênh và quyền của máy chủ này dưới dạng JSON.',
    Locale.th: 'ส่งออกบทบาท ช่อง และสิทธิ์ของเซิร์ฟเวอร์นี้เป็น JSON',
    Locale.zhTw: '將此伺服器的身分組、頻道和權限匯出為 JSON。',
  },
  checks: [GuildCheck.all()],
  (ChatContext context) async {
    try {
      final guild = context.guild!;
      final json = await exportGuildStructure(context.client, guild);
      await context.respond(
        MessageBuilder(
          attachments: [
            AttachmentBuilder(
              data: utf8.encode(json),
              fileName: 'structure-${guild.id}.json',
            ),
          ],
        ),
        level: ResponseLevel.hint,
      );
    } catch (e) {
      await replyException(context, e);
    }
  },
);

final _message = ChatCommand(
  'message',
  'Send a user a direct message from Shiori.',
  localizedDescriptions: {
    Locale.da: 'Send en bruger en direkte besked fra Shiori.',
    Locale.de: 'Einem Nutzer eine Direktnachricht von Shiori schicken.',
    Locale.enUs: 'Send a user a direct message from Shiori.',
    Locale.esEs: 'Enviar a un usuario un mensaje directo de Shiori.',
    Locale.fr: 'Envoyer un message privé de Shiori à un utilisateur.',
    Locale.ru: 'Отправить пользователю личное сообщение от Shiori.',
    Locale.hi: 'किसी उपयोगकर्ता को Shiori की ओर से सीधा संदेश भेजें।',
    Locale.zhCn: '以 Shiori 的身份给用户发送私信。',
    Locale.ja: 'Shiori からユーザーに DM を送ります。',
    Locale.ko: 'Shiori 이름으로 사용자에게 DM을 보냅니다.',
    Locale.es419: 'Enviar a un usuario un mensaje directo de Shiori.',
    Locale.ptBr: 'Enviar a um usuário uma mensagem direta da Shiori.',
    Locale.tr: 'Bir kullanıcıya Shiori üzerinden özel mesaj gönder.',
    Locale.pl: 'Wyślij użytkownikowi prywatną wiadomość od Shiori.',
    Locale.it: 'Invia a un utente un messaggio diretto da Shiori.',
    Locale.uk: 'Надіслати користувачеві особисте повідомлення від Shiori.',
    Locale.vi: 'Gửi tin nhắn riêng từ Shiori cho một người dùng.',
    Locale.th: 'ส่งข้อความส่วนตัวจาก Shiori ถึงผู้ใช้',
    Locale.zhTw: '以 Shiori 的身分傳私訊給使用者。',
  },
  (
    ChatContext context,
    @Description('The user. Pick them with @ or paste their ID.', {
      Locale.da: 'Brugeren. Vælg med @ eller indsæt deres ID.',
      Locale.de: 'Der Nutzer. Mit @ auswählen oder die ID einfügen.',
      Locale.enUs: 'The user. Pick them with @ or paste their ID.',
      Locale.esEs: 'El usuario. Elígelo con @ o pega su ID.',
      Locale.fr: 'L\'utilisateur. Choisis-le avec @ ou colle son ID.',
      Locale.ru: 'Пользователь. Выбери через @ или вставь ID.',
      Locale.hi: 'उपयोगकर्ता। @ से चुनें या उनकी ID चिपकाएँ।',
      Locale.zhCn: '用户。用 @ 选择或粘贴其 ID。',
      Locale.ja: 'ユーザー。@ で選ぶか ID を貼り付けます。',
      Locale.ko: '사용자. @로 고르거나 ID를 붙여 넣으세요.',
      Locale.es419: 'El usuario. Elígelo con @ o pega su ID.',
      Locale.ptBr: 'O usuário. Escolha com @ ou cole o ID.',
      Locale.tr: 'Kullanıcı. @ ile seç ya da ID\'sini yapıştır.',
      Locale.pl: 'Użytkownik. Wybierz przez @ albo wklej ID.',
      Locale.it: 'L\'utente. Sceglilo con @ o incolla il suo ID.',
      Locale.uk: 'Користувач. Вибери через @ або встав ID.',
      Locale.vi: 'Người dùng. Chọn bằng @ hoặc dán ID.',
      Locale.th: 'ผู้ใช้ เลือกด้วย @ หรือวาง ID',
      Locale.zhTw: '使用者。用 @ 選擇或貼上 ID。',
    })
    User target,
  ) async {
    final user = context.user;
    if (target.isBot) {
      await replyError(context, 'system_message_bot');
      return;
    }

    final name = target.globalName ?? target.username;
    // Both texts at once, because Discord only waits 3 seconds for the modal.
    final [title, label] = await Future.wait([
      localized(user, 'system_message_modal', {'&user': name}),
      getString(user, 'system_message_label'),
    ]);
    final modal = await (context as InteractionChatContext).getModal(
      title: modalTitle(title),
      components: [
        TextInputBuilder(
          customId: 'text',
          style: TextInputStyle.paragraph,
          label: label,
          maxLength: ownerMessageMaxLength,
          isRequired: true,
        ),
      ],
    );
    await modal.acknowledge(level: ResponseLevel.hint);

    final result = await passOwnerMessage(
        toOwner: false, userId: target.id, text: modal['text'] ?? '');
    final replace = {'&user': target.mention};
    if (result == MessageResult.delivered) {
      await replySuccess(modal, ownerResultKey(result),
          replace: replace, level: ResponseLevel.hint);
    } else {
      await replyError(modal, ownerResultKey(result), replace: replace);
    }
  },
);

final system = ChatGroup(
  'system',
  'Internal tools for Shiori.',
  localizedDescriptions: {
    Locale.da: 'Interne værktøjer til Shiori.',
    Locale.de: 'Interne Werkzeuge für Shiori.',
    Locale.enUs: 'Internal tools for Shiori.',
    Locale.esEs: 'Herramientas internas de Shiori.',
    Locale.fr: 'Outils internes de Shiori.',
    Locale.ru: 'Внутренние инструменты Shiori.',
    Locale.hi: 'Shiori के अंदरूनी टूल।',
    Locale.zhCn: 'Shiori 内部工具。',
    Locale.ja: 'Shiori の内部ツールです。',
    Locale.ko: 'Shiori 내부 도구입니다.',
    Locale.es419: 'Herramientas internas de Shiori.',
    Locale.ptBr: 'Ferramentas internas da Shiori.',
    Locale.tr: 'Shiori için dahili araçlar.',
    Locale.pl: 'Narzędzia wewnętrzne Shiori.',
    Locale.it: 'Strumenti interni di Shiori.',
    Locale.uk: 'Внутрішні інструменти Shiori.',
    Locale.vi: 'Công cụ nội bộ của Shiori.',
    Locale.th: 'เครื่องมือภายในของ Shiori',
    Locale.zhTw: 'Shiori 的內部工具。',
  },
  checks: [UserCheck.id(ownerId)],
  children: [
    _clearCache,
    _skid,
    _listRoles,
    _structure,
    _message,
    _credits,
    _giveItem,
    _takeItem,
    _activeUsers,
    _rustdeskIds,
    _sql,
    _eval,
  ],
);
