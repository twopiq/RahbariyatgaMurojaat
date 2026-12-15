import os
from pathlib import Path
from dotenv import load_dotenv

load_dotenv()
ROOT = Path(__file__).resolve().parent.parent
BOT_TOKEN = os.getenv("BOT_TOKEN", "")
def _ids(raw: str) -> set:
    out = set()
    for x in raw.replace(" ", "").split(","):
        if not x:
            continue
        if x.lstrip("-").isdigit():
            out.add(int(x))
        else:
            print(f"⚠️ ADMIN_IDS: '{x}' raqam emas — o'tkazib yuborildi (.env ni tekshiring)")
    return out


ADMIN_IDS = _ids(os.getenv("ADMIN_IDS", ""))
BOT_USERNAME = os.getenv("BOT_USERNAME", "").lstrip("@")
DB_PATH = ROOT / os.getenv("DB_PATH", "data/bot.sqlite3")
CARDS_DIR = ROOT / "assets" / "cards"
PHOTOS_DIR = DB_PATH.parent / "photos"      # adminlar yuklagan rasmlar
MAX_APPEALS_PER_HOUR = 5
MAX_TEXT = 3500

# Sinov rejimi: ro'yxatga "Test" rahbari qo'shiladi va birinchi adminga avtomatik ulanadi (serverda 0 qiling)
TEST_MODE = os.getenv("TEST_MODE", "0") == "1"
PAGE_SIZE = 5

# Mini App (bot ichida oyna). WEBAPP_URL — ochiq HTTPS manzil (bo'sh bo'lsa Mini App o'chiq)
WEBAPP_URL = os.getenv("WEBAPP_URL", "").rstrip("/")
WEBAPP_HOST = os.getenv("WEBAPP_HOST", "0.0.0.0")
WEBAPP_PORT = int(os.getenv("WEBAPP_PORT", "8080"))
WEBAPP_DIR = ROOT / "webapp"

# UI boshqa domenda turib API'ga to'g'ridan-to'g'ri murojaat qilsa: ruxsat berilgan manzillar (vergul bilan), masalan https://surovnoma.ttysi.uz
WEBAPP_CORS_ORIGINS = {x.strip().rstrip("/") for x in os.getenv("WEBAPP_CORS_ORIGINS", "").split(",") if x.strip()}

# Botning o'zi HTTPS bersin (nginx/proxy ishlatilmasa): sertifikat va kalit fayllari yo'li (masalan Let's Encrypt)
WEBAPP_SSL_CERT = os.getenv("WEBAPP_SSL_CERT", "")
WEBAPP_SSL_KEY = os.getenv("WEBAPP_SSL_KEY", "")
