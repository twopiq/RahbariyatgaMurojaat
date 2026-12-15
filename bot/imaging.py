"""Rahbar rasmlarini bir xil formatga keltirish: 4:5 (portret), JPEG, ko'pi bilan 1200x1500.
Telegram siqib yuborgan yoki turli o'lchamdagi rasmlar ham bir xil, toza ko'rinadi."""
import io

from PIL import Image, ImageOps

TARGET = (1200, 1500)          # 4:5
RATIO = TARGET[0] / TARGET[1]
Image.MAX_IMAGE_PIXELS = 60_000_000


def normalize(data: bytes, quality: int = 92) -> bytes:
    im = Image.open(io.BytesIO(data))
    im = ImageOps.exif_transpose(im)               # telefon rasmlarining burilishi
    if im.mode in ("RGBA", "LA", "P"):             # shaffof fon -> oq
        im = im.convert("RGBA")
        bg = Image.new("RGB", im.size, "white")
        bg.paste(im, mask=im.split()[-1])
        im = bg
    else:
        im = im.convert("RGB")
    w, h = im.size
    if w / h > RATIO:                              # keng rasm: markazdan kesamiz
        nw = round(h * RATIO)
        x = (w - nw) // 2
        im = im.crop((x, 0, x + nw, h))
    else:                                          # baland rasm: tepadan (yuz) saqlab pastdan kesamiz
        nh = round(w / RATIO)
        y = min(round((h - nh) * 0.2), h - nh)
        im = im.crop((0, y, w, y + nh))
    if im.size[0] > TARGET[0]:
        im = im.resize(TARGET, Image.LANCZOS)      # kichik rasmni kattalashtirmaymiz (sifat tushmasligi uchun)
    out = io.BytesIO()
    im.save(out, "JPEG", quality=quality, optimize=True, progressive=True)
    return out.getvalue()
