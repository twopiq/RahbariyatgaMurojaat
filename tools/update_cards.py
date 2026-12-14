"""Tayyor kartalardagi matnni (ism / lavozim) yangilash.
Ishlatilishi: python tools/update_cards.py <cards_papkasi> <fonts_papkasi>
Fon: barcha kartalarning matnsiz medianasi. Matn uslubi make_cards.py bilan bir xil
(o' -> ö, g' -> ğ, ch -> ç, sh -> ş: Anton shriftida oʻ/gʻ belgisi yo'q)."""
import sys
import numpy as np
from PIL import Image, ImageDraw, ImageFont
from scipy.ndimage import binary_dilation

CARDS, FONTS = sys.argv[1:3]
W, CX = 1410, 715
cards = {n: Image.open(f"{CARDS}/{n:02d}.jpg").convert("RGB") for n in range(1, 14)}

stack, valid = [], []
for im in cards.values():
    a = np.array(im).astype(np.float32)
    stack.append(a); valid.append(~binary_dilation(a.mean(2) < 195, iterations=4))
bg = np.nanmedian(np.where(np.stack(valid)[..., None], np.stack(stack), np.nan), axis=0)
bg = np.where(np.isnan(bg), 255, bg).astype(np.uint8)

name_f = lambda s=88.6: ImageFont.truetype(f"{FONTS}/Anton-Regular.ttf", s)
def title_f(s):
    f = ImageFont.truetype(f"{FONTS}/OpenSans.ttf", s); f.set_variation_by_axes([700, 100]); return f

# card -> (ism yoki None, sarlavha qatorlari)
UPD = {
    7: ("Bulanov Ismailjon Abdulmomunoviç", ["Xalqaro hamkorlik böyiça prorektor"]),
    8: (None, ["Iqtisodiyot fakulteti dekani"]),
    9: (None, ["Töqimaçilik muhandisligi", "fakulteti dekani"]),
    10: (None, ["Sanoat texnologiyalari va", "mexanika fakulteti dekani"]),
    11: (None, ["Dizayn va texnologiyalar", "fakulteti dekani"]),
}
for n, (name, lines) in UPD.items():
    im = np.array(cards[n])
    y0 = 1420 if name else 1600
    im[y0:1885] = bg[y0:1885]
    img = Image.fromarray(im); d = ImageDraw.Draw(img)
    if name:
        bb = d.textbbox((0, 0), name, font=name_f())
        d.text((CX - (bb[0] + bb[2]) / 2, 1462 - bb[1]), name, font=name_f(), fill=(40, 47, 57))
    size = 76
    while max(d.textlength(l, font=title_f(size)) for l in lines) > 1300: size -= 2
    base = [1707] if len(lines) == 1 else [1707, 1814]
    for ln, b in zip(lines, base):
        d.text((CX, b), ln, font=title_f(size), fill=(2, 73, 170), anchor="ms")
    img.save(f"{CARDS}/{n:02d}.jpg", quality=90, optimize=True, progressive=True)
    print("yangilandi", n, size)
