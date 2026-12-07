import os
from pathlib import Path
from dotenv import load_dotenv

load_dotenv()
ROOT = Path(__file__).resolve().parent.parent
BOT_TOKEN = os.getenv("BOT_TOKEN", "")
ADMIN_IDS = {int(x) for x in os.getenv("ADMIN_IDS", "").replace(" ", "").split(",") if x}
BOT_USERNAME = os.getenv("BOT_USERNAME", "").lstrip("@")
DB_PATH = ROOT / os.getenv("DB_PATH", "data/bot.sqlite3")
CARDS_DIR = ROOT / "assets" / "cards"
MAX_APPEALS_PER_HOUR = 5
MAX_TEXT = 3500
