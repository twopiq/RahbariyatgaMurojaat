# Rahbariyatga murojaat — TTYSI

Toshkent to'qimachilik va yengil sanoat instituti rahbariyatiga murojaatlar tizimi: **Telegram bot** + **Mini App (kichik sayt)**.
Laravel 13 (PHP 8.3+), hammasi bitta loyihada. Sayt manzili: **https://surovnoma.ttysi.uz/tg/murojaat/**

* Murojaatchi ism / status / telefonini kiritadi va rahbarni tanlaydi (rasmli kartochka, uz / ru / en).
* Rahbar murojaatni o'z Telegramida oladi va shu yerning o'zida javob beradi (yoki Mini App'da — Telegram'ga o'xshash chat, real vaqtda).
* Admin (va rahbar) uchun arxiv: yil → oy → kun → murojaat. Admin rahbar ism / lavozim / rasmini o'zgartira oladi.
* Bot Telegram **webhook** orqali ishlaydi (alohida jarayon / Python kerak emas).

## Tuzilma

| Joy | Vazifa |
|---|---|
| `app/Bot/BotHandler.php` | Bot mantiqi: menyu, forma, tasdiqlash, yozishma, arxiv, admin buyruqlari |
| `app/Http/Controllers/ApiController.php` | Mini App API (+ real vaqt oqimi / SSE) |
| `app/Http/Middleware/TelegramAuth.php` | Telegram `initData` imzosini har bir so'rovda tekshiradi |
| `app/Services/` | Telegram API, murojaat yetkazish, rasm tayyorlash (GD), rahbar tahriri |
| `resources/webapp/index.html` | Mini App (bitta sahifa, surovnoma.ttysi.uz dizayni) |
| `resources/cards/` | Rahbar rasmlari (adminlar yuklagani `storage/app/photos` da) |
| `database/data/leaders.json` | Boshlang'ich rahbarlar ro'yxati (uz / ru / en) |
| `resources/i18n/bot.json` | Bot matnlari |
| `deploy/` | nginx va supervisor namunalari |

## O'rnatish (serverda)

Talab: PHP 8.3+ (`gd`, `exif`, `curl`, `mbstring`, `pdo_sqlite` yoki `pdo_mysql`), Composer, nginx + php-fpm, HTTPS.

```bash
git clone <repo> /var/www/murojaat && cd /var/www/murojaat
composer install --no-dev --optimize-autoloader
cp .env.example .env && php artisan key:generate
```

`.env` ni to'ldiring: `APP_URL` (HTTPS domen), `BOT_TOKEN`, `BOT_USERNAME`, `ADMIN_IDS`. Ma'lumotlar bazasi: standart SQLite
(`touch database/database.sqlite`); MySQL kerak bo'lsa `DB_CONNECTION=mysql` va `DB_*` ni kiriting.

```bash
php artisan migrate --seed --force      # jadvallar + boshlang'ich rahbarlar
sudo chown -R www-data:www-data storage bootstrap/cache database
```

**nginx.** `deploy/nginx-murojaat.conf` dagi `location` blokini `surovnoma.ttysi.uz` ning mavjud `server { }` bloki ichiga qo'shing
(yo'llar va php-fpm versiyasini moslang), keyin `sudo nginx -t && sudo systemctl reload nginx`. Faqat `/tg/murojaat` yo'li shu loyihaga
yo'naladi — surovnoma saytining qolgan qismiga ta'sir qilmaydi.

**Navbat ishchisi** (albom — bir nechta rasm bitta murojaat bo'lishi uchun): `deploy/murojaat-queue.conf` ni Supervisor'ga qo'shing
(yoki `php artisan queue:work` ni doimiy ishga tushiring). `.env` da `QUEUE_CONNECTION=database`.

**Botni ulash** (bir marta, va `APP_URL` / token o'zgarganda):

```bash
php artisan murojaat:webhook
```

Bu webhook, `/start` buyrug'i va botdagi «Murojaat» menyu tugmasini (Mini App) o'rnatadi. @BotFather da ham: *Bot Settings → Configure Mini App*
(yoki Menu Button) manzili — `https://surovnoma.ttysi.uz/tg/murojaat/`.

Eski Python botni **o'chiring** (bir token bilan ham getUpdates, ham webhook ishlamaydi).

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

Xuddi shu tahrir Mini App'da ham bor: rahbar sahifasi → «✏️ Ma'lumotni tahrirlash» (faqat adminlarga).

## Mahalliy ishlab chiqish

```bash
composer install && cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed
php artisan murojaat:polling      # bot (webhooksiz, getUpdates) — Ctrl+C bilan to'xtatiladi
php artisan serve                  # Mini App uchun (Telegramda ochish uchun HTTPS tunnel kerak, masalan cloudflared)
php artisan test                   # testlar (Telegram so'rovlari soxtalashtiriladi)
```

`TEST_MODE=1` bo'lsa ro'yxatga «Test» rahbari qo'shiladi va birinchi adminga ulanadi — o'zingiz bilan o'zingiz sinab ko'rish uchun.

## Eski (Python) ma'lumotlarni ko'chirish

Eski `data/bot.sqlite3` jadvallari nomi va tuzilishi bilan farq qiladi. Murojaatlar tarixini ko'chirish kerak bo'lsa ayting — skript yoziladi.
Yangi tizimda rahbarlarni `/leaders` havolalari orqali qaytadan ulash kerak.
