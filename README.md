# Rahbariyatga murojaat — TTYSI (Telegram bot, Laravel)

Toshkent to'qimachilik va yengil sanoat instituti rahbariyatiga murojaatlar Telegram bot orqali. Faqat **Laravel 13 (PHP 8.3+)** — Python yo'q,
**nginx / veb-server sozlamalariga o'zgartirish kerak emas** (bot `getUpdates` rejimida o'zi Telegramga ulanadi).

* Murojaatchi ism / status / telefonini kiritadi va rahbarni tanlaydi (rasmli kartochka, uz / ru / en).
* Rahbar murojaatni o'z Telegramida oladi va shu yerning o'zida javob beradi; yozishma davom etadi.
* Admin (va rahbar) uchun arxiv: `/murojaatlar` — yil → oy → kun → murojaat.
* Admin rahbar ism / lavozim / rasmini bot orqali o'zgartira oladi.
* «Rektorga murojaat» veb-sahifasi bu loyihada **yo'q** — u alohida tizimda bo'ladi.

## Tuzilma

| Joy | Vazifa |
|---|---|
| `app/Bot/BotHandler.php` | Bot mantiqi: menyu, forma, tasdiqlash, yozishma, arxiv, admin buyruqlari |
| `app/Services/` | Telegram API, murojaat yetkazish, rasm tayyorlash (GD), rahbar tahriri |
| `app/Console/Commands/MurojaatPolling.php` | `php artisan murojaat:polling` — botni ishga tushiradi |
| `app/Console/Commands/MurojaatWebhook.php` | Ixtiyoriy: webhook rejimi (HTTPS kerak) |
| `database/data/leaders.json` | Boshlang'ich rahbarlar ro'yxati (uz / ru / en) |
| `resources/cards/` | Rahbar rasmlari (adminlar yuklagani `storage/app/photos` da) |
| `resources/i18n/bot.json` | Bot matnlari |

## O'rnatish

Talab: PHP 8.3+ (`gd`, `exif`, `curl`, `mbstring`, `pdo_sqlite` yoki `pdo_mysql`), Composer.

```bash
git clone <repo> /var/www/murojaat && cd /var/www/murojaat
composer install --no-dev --optimize-autoloader
cp .env.example .env && php artisan key:generate
touch database/database.sqlite          # (MySQL kerak bo'lsa .env da DB_* ni kiriting)
php artisan migrate --seed --force      # jadvallar + boshlang'ich rahbarlar
```

`.env` ni to'ldiring: `BOT_TOKEN`, `BOT_USERNAME`, `ADMIN_IDS` (Telegram ID lar, vergul bilan).

**Ishga tushirish:**

```bash
php artisan murojaat:polling
```

Doimiy ishlashi uchun `deploy/murojaat-bot.conf` ni Supervisor'ga qo'shing (yoki `systemd` / `screen` / `nohup`). Eski Python botni **o'chiring** —
bir token bilan ikkita bot bir vaqtda ishlamaydi.

> Webhook kerak bo'lsa (ixtiyoriy): `.env` da `APP_URL=https://domen`, so'ng `php artisan murojaat:webhook`. Bunda loyiha veb-serverda xizmat qilishi va
> `QUEUE_CONNECTION=database` bilan `php artisan queue:work` ishlab turishi kerak. Polling rejimiga qaytish: `php artisan murojaat:webhook --delete`.

## Rektorga murojaat (veb-sayt + bot)

Domen ildizida (`/`) veb-sayt ishlaydi: til (uz, ўз, ru, en) → taklif yoki e'tiroz → kim ekani → matn, fayl → F.I.Sh. va telefon.
Murojaat botdagi **Rektor maslahatchisiga** (`rektor_maslahatchi`) tushadi, u botda javob yozadi.
Botda ham «🏛 Rektorga murojaat» tugmasi bor (xuddi shu maslahatchiga).

- **Maslahatchini ulash:** admin `/leaders` yozadi, `rektor_maslahatchi` havolasini maslahatchi o'z Telegramida ochib Start bosadi (yoki `/bind rektor_maslahatchi <telegram_id>`).
- **Javob:** sayt yuborilgach murojaat raqami (8 belgi) va «Telegramda javob olish» tugmasi chiqadi (`/start web_KOD`). Ulansa, javob botga keladi. Ulanmasa, maslahatchining **matnli** javobi `/status` sahifasida (raqam + telefon bo'yicha) ko'rinadi.
- **Fayllar:** `storage/app/private/appeals/<id>/`; maslahatchiga Telegramda hujjat sifatida yuboriladi.
- **Navbat:** sayt murojaatini `DeliverWebTicket` job yetkazadi; uni `murojaat:polling` bajaradi (alohida ishchi shart emas).
- **Veb-server:** domenning hujjatlar ildizi (document root) loyihaning **`public/`** papkasiga qaratilishi shart. `.env`, `vendor/`, `storage/` internetga ochiq bo'lmasligi kerak.

## So'rovnomalar

Saytdagi «So'rovnoma» bo'limi: murojaatchi kim ekanligini (xodim / talaba / ota-ona) tanlaydi, shu toifa uchun **faol** so'rovnoma chiqadi (bir yoki bir nechta javobli savollar, «Boshqa» varianti, progress, majburiy F.I.Ş. + telefon). Dastlabki uchta so'rovnoma (har biri 5 savol) migratsiya bilan yuklanadi (`database/data/surveys.json`).

Admin panelda **«So'rovnomalar»** (`/panel/surveys`, faqat admin):
- so'rovnoma yaratish, savol/variant qo'shish va tahrirlash (uz, oz, ru, en; tarjima bo'sh bo'lsa o'zbekcha ko'rinadi);
- **Anonim** tugmasi har so'rovnoma uchun alohida: yoqilsa ism va telefon so'ralmaydi va saqlanmaydi;
- natijalar (variantlar bo'yicha son va foiz, «Boshqa» matnlari), CSV yuklab olish;
- javob beruvchi shaxsi yashirin; ochish uchun sabab yoziladi (30 daqiqa, audit jurnaliga tushadi);
- javoblar kelgach savol turi va o'zbekcha variantlarni o'zgartirib bo'lmaydi (natijalar buzilmasligi uchun).

Sayt matnlarida o'zbekcha yangi lotin alifbosi ishlatiladi: `ö`, `ğ`, `ş`, `ç`, `’` (namuna sayt bilan bir xil).

## Veb-panel (admin / moderator)

`/panel` — login bilan kiriladi (hudud cheklovidan tashqarida). Foydalanuvchi yaratish:

```
php8.4 artisan murojaat:user maslahatchi@ttysi.uz moderator --name="Familiya Ism" --tg=<telegram_id>
php8.4 artisan murojaat:user admin@ttysi.uz admin --name="Admin" --tg=<telegram_id>
# Admin kirishida 2-bosqich majburiy: paroldan keyin botga 6 xonali kod keladi (5 daqiqa, 5 urinish).
# Admin --tg siz kira olmaydi; avval botda /start bosilgan bo'lishi kerak. Moderator "Xavfsizlik" bo'limida o'zi yoqadi.
```

- **Moderator** (maslahatchi, `--tg` leaders.tg_id bilan bir xil bo'lsa) o'ziga yo'llangan murojaatlarni to'liq ko'radi: qabul qiladi, javob yozadi (matn + fayl), ichki izoh qoldiradi, yopadi.
- **Admin** ro'yxat, holat va statistikani ko'radi. Murojaat matni va murojaatchi shaxsi yopiq: «Ochish» uchun sabab yoziladi, 30 daqiqa ochiladi va audit jurnaliga tushadi.
- **Holatlar:** Yangi → Qabul qilindi → Jarayonda → Javob berildi → Yopilgan (`tickets.state`; eski `closed` ustuni u bilan sinxron).
- **Audit:** `audit_logs` jadvali (kirish, ko'rish, javob, yopish, shaxsni ochish, fayl yuklab olish).
- **Ma'lumotlar bazasi:** SQLite (standart) yoki PostgreSQL (`DB_CONNECTION=pgsql` va `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`). Testlar ikkalasida ham o'tadi.

## Rahbarlarni ulash

Admin botda `/leaders` yozadi — har bir rahbar uchun ulanish havolasi chiqadi. Rahbar havolani o'z Telegramida ochib «Start» bosadi — shundan keyin
unga yo'llangan murojaatlar shu yerga keladi (ulanguncha kelgan murojaatlar saqlanadi va ulanganda yetkaziladi). Qo'lda: `/bind <rahbar_id> <telegram_id>`.

## Admin buyruqlari

| Buyruq | Vazifa |
|---|---|
| `/leaders` | Rahbarlar va ulanish havolalari |
| `/setname <id> <uz\|ru\|en> <matn>` | Rahbar F.I.Sh. |
| `/setpost <id> <uz\|ru\|en> <matn>` | Rahbar lavozimi |
| rasm / **fayl** + izoh `/setphoto <id>` | Rahbar rasmi (4:5 JPEG ga keltiriladi; sifat uchun «Fayl» sifatida yuboring) |
| `/bind`, `/unbind`, `/ban`, `/unban`, `/stats`, `/murojaatlar` | Ulash, bloklash, statistika, arxiv |

## Mahalliy ishlab chiqish

```bash
composer install && cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed
php artisan murojaat:polling      # Ctrl+C bilan to'xtatiladi
php artisan test                  # testlar (Telegram so'rovlari soxtalashtiriladi)
```

`TEST_MODE=1` bo'lsa ro'yxatga «Test» rahbari qo'shiladi va birinchi adminga ulanadi — o'zingiz bilan o'zingiz sinab ko'rish uchun.

**Chat tozaligi.** Bot faqat o'zining vaqtinchalik «ekran» xabarlarini (menyu, tanlovlar, savollar) yangisi chiqqach o'chiradi; yangisi AVVAL yuboriladi. Foydalanuvchi xabarlari (`/start`, forma javoblari, murojaat matni), «yuborildi» tasdig'i va rahbar javoblari hech qachon o'chirilmaydi. Butunlay o'chirmaslik uchun `.env` da `CLEAN_CHAT=0`.
