"""Mini App sahifasini boshqa saytga (masalan surovnoma.ttysi.uz/tg/murojaat/) qo'yish uchun tayyor fayl yasaydi.
Ishlatilishi:  python tools/export_static.py https://BOT-API-MANZILI
Natija: dist/murojaat/index.html  -> shu papkani saytning public/tg/murojaat/ ga ko'chiring.
Bot .env: WEBAPP_URL=https://surovnoma.ttysi.uz/tg/murojaat/  va  WEBAPP_CORS_ORIGINS=https://surovnoma.ttysi.uz"""
import pathlib
import sys

if len(sys.argv) != 2 or not sys.argv[1].startswith("https://"):
    sys.exit("Ishlatilishi: python tools/export_static.py https://BOT-API-MANZILI   (https:// bilan, oxirida / siz)")
api = sys.argv[1].rstrip("/")
root = pathlib.Path(__file__).resolve().parent.parent
html = (root / "webapp" / "index.html").read_text(encoding="utf-8")
html = html.replace("<head>", f'<head>\n<script>window.API_ORIGIN = "{api}";</script>', 1)
out = root / "dist" / "murojaat"
out.mkdir(parents=True, exist_ok=True)
(out / "index.html").write_text(html, encoding="utf-8")
print(f"Tayyor: {out / 'index.html'}\nAPI manzili: {api}")
