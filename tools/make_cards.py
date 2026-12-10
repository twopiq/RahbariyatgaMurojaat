"""Rahbar kartochkalarini tayyorlash:
 - inspektor rasmini yangisiga almashtirish
 - yangi xodim kartasini yasash (Baxriddinova D.A.)
 - hamma kartalarda YouTube yozuvini 'ttysi' qilish
Ishlatilishi: python tools/make_cards.py <manba_rasmlar_papkasi> <fonts_papkasi> <chiqish_papkasi>
manba: 1.jpg..12.jpg (eski kartalar), 13.jpg (yangi inspektor rasmi), 14.webp (yangi xodim rasmi)
"""
import sys, os
import numpy as np
from PIL import Image, ImageDraw, ImageFont
sys.path.insert(0, os.path.dirname(__file__))
from footer import fix_footer

SRC, FONTS, OUT = sys.argv[1:4]
os.makedirs(OUT, exist_ok=True)
W, H = 1410, 2000
PHOTO_BOX = (28, 22, 1385, 1385)   # x0, y0, x1, y1
RADIUS = 190

cards = {n: Image.open(f"{SRC}/{n}.jpg").convert("RGB") for n in range(1, 13)}

# ---- toza fon (matnsiz) : barcha kartalar bo'yicha median ----
stack, valid = [], []
for im in cards.values():
    a = np.array(im).astype(np.float32)
    lum = a.mean(2)
    txt = lum < 195
    from scipy.ndimage import binary_dilation
    txt = binary_dilation(txt, iterations=4)
    stack.append(a); valid.append(~txt)
stack, valid = np.stack(stack), np.stack(valid)
bgm = np.where(valid[..., None], stack, np.nan)
bg = np.nanmedian(bgm, axis=0)
bg = np.where(np.isnan(bg), 255, bg).astype(np.uint8)

def rounded_mask(box, r):
    m = Image.new("L", (W, H), 0)
    ImageDraw.Draw(m).rounded_rectangle(box, r, fill=255)
    return m

def paste_photo(canvas, photo, crop):
    x0, y0, x1, y1 = PHOTO_BOX
    p = photo.crop(crop).resize((x1 - x0, y1 - y0), Image.LANCZOS)
    layer = Image.new("RGB", (W, H), "white"); layer.paste(p, (x0, y0))
    canvas.paste(layer, (0, 0), rounded_mask(PHOTO_BOX, RADIUS))

# ---- 1) inspektor: eski kartaning matni saqlanadi, rasm almashadi ----
insp = cards[1].copy()
ImageDraw.Draw(insp).rectangle((0, 0, W, 1384), fill="white")
photo = Image.open(f"{SRC}/13.jpg").convert("RGB")           # 1500x2000
paste_photo(insp, photo, (0, 0, 1500, 1492))
cards[1] = insp

# ---- 2) yangi karta: Baxriddinova ----
new = Image.fromarray(bg.copy())
ImageDraw.Draw(new).rectangle((0, 0, W, 1384), fill="white")
new_arr = np.array(new); new_arr[1900:] = np.array(cards[2])[1900:]; new = Image.fromarray(new_arr)
photo = Image.open(f"{SRC}/14.webp").convert("RGB")           # 1280x1166
paste_photo(new, photo, (54, 0, 1226, 1166))
d = ImageDraw.Draw(new)
name_f = ImageFont.truetype(f"{FONTS}/Anton-Regular.ttf", 88.6)
title_f = ImageFont.truetype(f"{FONTS}/OpenSans.ttf", 76); title_f.set_variation_by_axes([700, 100])
CX = 715
name = "Baxriddinova Dilrabo Amanboyevna"
bb = d.textbbox((0, 0), name, font=name_f)
d.text((CX - (bb[0] + bb[2]) / 2, 1462 - bb[1]), name, font=name_f, fill=(40, 47, 57))
lines = ["Xotin-qizlar masalalari böyiça", "rektor maslahatçisi"]
for i, ln in enumerate(lines):          # baseline: 1707, 1814 (boshqa kartalardagi 2 qatorli sarlavha bilan bir xil)
    d.text((CX, 1707 + i * 107), ln, font=title_f, fill=(2, 73, 170), anchor="ms")
cards[13] = new

# ---- 3) footer: YouTube -> 'ttysi' + saqlash ----
for n, im in cards.items():
    out = fix_footer(im)
    out.save(f"{OUT}/{n:02d}.jpg", quality=90, optimize=True, progressive=True)
    print("saved", n)
