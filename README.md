# TTYSI rahbariyatiga murojaat boti

Telegram bot: institut rahbariyatiga **bot orqali** murojaat yuboriladi, rahbar o'z Telegramida xabarni oladi va
shu yerning o'zidan javob yozadi (ikki tomonlama yozishma). Tillar: O'zbekcha, Русский, English.

## Imkoniyatlar
- Rahbarni **lavozimi yoki ismi** bo'yicha tanlash (yoki matn yozib qidirish); tanlanganda rasmli kartochka chiqadi (13 ta rahbar: `bot/leaders.py`)
- Murojaatchi: **F.I.Sh., status, telefon** (bir marta so'raladi va saqlanadi) + murojaat (matn / rasm / fayl / ovoz)
- Tasdiqlash oynasi, soatiga 5 tagacha yangi murojaat (spamdan himoya)
- Rahbar **o'z Telegramida** oladi: «↩️ Javob berish», «✅ Yopish» tugmalari yoki xabarga *reply* qilib yozish
- Foydalanuvchi ham javobga yozishni davom ettira oladi; «📨 Murojaatlarim» bo'limi
- Rahbar hali ulanmagan bo'lsa, murojaat saqlanadi va ulanganda avtomatik yetkaziladi; adminlarga ogohlantirish boradi
- Admin: `/leaders` (ulanish havolalari), `/bind`, `/unbind`, `/stats`, `/ban`, `/unban`

## Ishga tushirish
```bash
python -m venv .venv && source .venv/bin/activate
pip install -r requirements.txt
cp .env.example .env      # BOT_TOKEN, ADMIN_IDS, BOT_USERNAME ni to'ldiring
python -m bot.main
```
1. @BotFather → `/newbot` → token va username oling → `.env` ga yozing.
2. Botni ishga tushiring, admin akkauntdan `/leaders` yuboring.
3. Har bir rahbarga **o'zining** havolasini yuboring (`https://t.me/<bot>?start=lead_...`). Rahbar havolani ochib «Start» bosadi — shu bilan ulanadi.
   Havola shaxsiy kalit — uni boshqalarga bermang.

## Kartochkalar
`assets/cards/*.jpg` tayyor kartalar (YouTube yozuvi `ttysi`, yangilangan inspektor rasmi, yangi xodim kartasi).
Rasmlar: `assets/cards/NN.jpg` — saytdagi (ttysi.uz) rasmlar; ism va lavozim rasm ostiga caption sifatida yoziladi.

## Test
`python -m tests.test_flow` — Telegram'siz to'liq oqim testi (soxta sessiya).


## Mini App (bot ichida oyna)

Bot ichida ochiladigan veb-ilova: rahbarlar ro'yxati, murojaat yozish, rahbar bilan Telegram uslubidagi yozishma,
"Murojaatlar" (yuborilgan / kelgan), admin va rahbarlar uchun yil → oy → kun arxivi, profil. Dizayn surovnoma.ttysi.uz uslubida.
Bot va Mini App bitta bazadan foydalanadi: Mini App'dan yozilgan xabar rahbarga Telegramda ham boradi va aksincha
(Telegramdan kelgan rasm/fayl Mini App'da "📎 Telegramda ko'ring" deb chiqadi).

1. Ochiq **HTTPS** manzil kerak (Telegram boshqasini qabul qilmaydi). `.env` ga yozing: `WEBAPP_URL=https://murojaat.ttysi.uz`, `WEBAPP_PORT=8080`.
   Server: nginx/Caddy orqali `127.0.0.1:8080` ga proxy qiling. Kompyuterda sinash: `cloudflared tunnel --url http://127.0.0.1:8080` — berilgan `https://...trycloudflare.com` ni `WEBAPP_URL` ga qo'ying.
2. Botni ishga tushiring (`python -m bot.main`): pastki "Murojaat" menyu tugmasi va klaviaturadagi "📱 Ilovani ochish" paydo bo'ladi (u inline «Ochish» tugmasi chiqaradi: klaviatura tugmasi Mini App'ga initData bermaydi).
3. Chat ro'yxatidagi **«Открыть»** tugmasi uchun @BotFather → `/mybots` → bot → *Bot Settings* → *Configure Mini App* → *Enable Mini App* → o'sha `WEBAPP_URL` ni kiriting.

Xavfsizlik: har bir API so'rovi Telegram `initData` (HMAC-SHA256, bot tokeni bilan) orqali tekshiriladi; murojaatni faqat egasi, shu rahbar va adminlar ko'radi.
Test: `python -m tests.test_webapp`.

## Rahbar ma'lumotlarini adminlar o'zgartiradi

`ADMIN_IDS` dagilar rahbarning ism, lavozim (uz/ru/en) va rasmini o'zgartira oladi; o'zgarish bazaga saqlanadi (`data/`), qayta ishga tushirishda ham qoladi.
- **Mini App:** Rahbarlar → rahbarni tanlang → «✏️ Ma'lumotni tahrirlash».
- **Bot:** `/setname rektor uz Familiya Ism Sharif`, `/setpost rektor en The Rector`, rasm — rasmni yuborib izohiga `/setphoto rektor` yozing. Id'lar: `/leaders`; yordam: `/editleader`.
- Yuklangan rasmlar `data/photos/` da saqlanadi (serverda bu papkani zaxiralang).

## Mini App'ni surovnoma.ttysi.uz/tg/murojaat/ manzilida ochish (bot alohida serverda)

Bot va surovnoma alohida serverlarda qoladi; foydalanuvchi faqat `https://surovnoma.ttysi.uz/tg/murojaat/` ni ko'radi.
**Eng oson yo'l — surovnoma serveridagi nginx shu yo'lni bot serveriga yo'naltiradi (reverse proxy):**

```nginx
location = /tg/murojaat { return 301 /tg/murojaat/; }
location /tg/murojaat/ {
    proxy_pass http://BOT_SERVER_IP:8080/;      # oxiridagi "/" muhim: /tg/murojaat/ prefiksini olib tashlaydi
    proxy_http_version 1.1;
    proxy_set_header Host $host;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_buffering off;                        # real vaqt chat (SSE) uchun shart
    proxy_read_timeout 1h;
}
```

1. Bot serveri `.env`: `WEBAPP_URL=https://surovnoma.ttysi.uz/tg/murojaat/`. 8080-port faqat surovnoma serveri IP'sidan ochiq bo'lsin (firewall); bir serverda bo'lsa `WEBAPP_HOST=127.0.0.1`.
2. @BotFather → bot → Bot Settings → Configure Mini App → shu `https://surovnoma.ttysi.uz/tg/murojaat/` manzil.
3. Sahifa (UI) botning o'zidan beriladi, shuning uchun UI yangilansa, surovnomada hech narsa o'zgartirish shart emas.

**Muqobil (UI fayli surovnomaning o'zida turadi):** `webapp/index.html` ni `/tg/murojaat/index.html` sifatida qo'ying va uning `<head>` iga
`<script>window.API_ORIGIN="https://BOT-API-DOMEN"</script>` qo'shing; bot `.env` ga `WEBAPP_CORS_ORIGINS=https://surovnoma.ttysi.uz` yozing. Bu holda botning API'si alohida HTTPS domen talab qiladi.

## nginx'siz ishga tushirish

Bot o'zi HTTPS bera oladi: `.env` ga `WEBAPP_SSL_CERT=/yo'l/fullchain.pem`, `WEBAPP_SSL_KEY=/yo'l/privkey.pem`, `WEBAPP_PORT=443` (yoki 8443), `WEBAPP_HOST=0.0.0.0` va `WEBAPP_URL=https://BOT-DOMEN` yozing.
Sertifikat: `certbot certonly --standalone -d BOT-DOMEN` (80-port vaqtincha bo'sh bo'lsin). Boshqa web-server bo'lsa (Apache/Caddy) ularning proxy sozlamasi ham ishlaydi.

## Rasm tayyorlash

Yuklangan rasm avtomatik 4:5 (portret) JPEG ga keltiriladi (`bot/imaging.py`: aylantirish, kesish, 1200×1500 gacha). Eng yaxshi natija uchun:
- botga rasmni **«Fayl»** (Document) sifatida yuboring (Telegram "Rasm" sifatida siqadi), izohiga `/setphoto rektor` yozing, yoki Mini App'dan yuklang;
- yoki oldindan tayyorlang: `python tools/prepare_photo.py kirish.jpg chiqish.jpg`.
Yuz tepada, kamida ~1000 px balandlikdagi aniq rasm tanlang.
