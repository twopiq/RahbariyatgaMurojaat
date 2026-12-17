"""Rasmni bot uchun tayyor formatga keltiradi (4:5, JPEG, 1200x1500).
Ishlatilishi: python tools/prepare_photo.py kirish.jpg chiqish.jpg
Chiqqan faylni botga «Fayl» sifatida yuboring, izohiga /setphoto rektor yozing (yoki Mini App orqali yuklang)."""
import pathlib
import sys

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent.parent))
from bot.imaging import normalize  # noqa: E402

if len(sys.argv) != 3:
    sys.exit(__doc__)
src, dst = pathlib.Path(sys.argv[1]), pathlib.Path(sys.argv[2])
dst.write_bytes(normalize(src.read_bytes()))
print(f"Tayyor: {dst}")
