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
