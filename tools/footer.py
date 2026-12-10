"""Karta pastki qismidagi ijtimoiy tarmoq yozuvlarini tuzatish: YouTube -> 'ttysi'."""
import numpy as np, cv2
from PIL import Image

def _runs(cols, gap):
    idx = np.where(cols)[0]
    runs, s, p = [], idx[0], idx[0]
    for i in idx[1:]:
        if i - p > gap:
            runs.append((s, p)); s = i
        p = i
    runs.append((s, p))
    return runs

def fix_footer(img: Image.Image) -> Image.Image:
    a = np.array(img.convert("RGB"))
    H, W = a.shape[:2]
    y0, y1 = 1880, 2000
    band = a[y0:y1].astype(int)
    dark = (band[..., 0] < 90) & (band[..., 1] < 110) & (band[..., 2] < 170)
    ys = np.where(dark.any(1))[0]
    by0, by1 = ys.min() - 3 + y0, ys.max() + 4 + y0
    cols = dark.any(0)
    runs = []
    for g0, g1 in _runs(cols, 14):          # 4 ta guruh: ikona + yozuv
        sub_cols = cols[g0:g1 + 1]
        split = None
        for k in range(1, len(sub_cols)):   # birinchi >=6 px bo'shliq = ikona/yozuv chegarasi
            if not sub_cols[k]:
                j = k
                while not sub_cols[j]:
                    j += 1
                if j - k >= 6:
                    split = (k - 1, j); break
        assert split, (g0, g1)
        runs += [(g0, g0 + split[0]), (g0 + split[1], g1)]
    assert len(runs) == 8, runs
    # alpha: qorong'ilik (navy) piksel uchun
    sub = a[by0:by1].astype(np.float32)
    lum = sub.mean(2)
    alpha = np.clip((190 - lum) / (190 - 50), 0, 1)
    navy = np.array([9, 32, 105], np.float32)
    # fon: matn/ikonalarni inpaint qilib tozalash
    mask = (cv2.dilate((alpha > 0.05).astype(np.uint8), np.ones((5, 5), np.uint8)) * 255)
    bg = cv2.inpaint(np.ascontiguousarray(sub.astype(np.uint8)), mask, 6, cv2.INPAINT_TELEA)
    # YouTube yorlig'i: "ttysi" qismini qirqish (pastki chiziqdan oldingi 'i' dan keyin)
    yl0, yl1 = runs[5]
    up = (alpha[: int((by1 - by0) * 0.55), yl0:yl1 + 1] > 0.3).any(0)  # yuqori qism (underscore yo'q)
    # eng katta bo'shliq = 'i' bilan 'u' orasi (underscore pastda) -> 'ttysi' oxiri
    idx = np.where(up)[0]
    k = int(np.argmax(np.diff(idx)))
    cut = yl0 + idx[k] + 1
    ink = [(runs[i][0], runs[i][1] + 1) for i in range(8)]   # [s, e) siyoh chegaralari
    ink[5] = (yl0, cut)                                       # 'ttysi'
    gaps = [runs[i + 1][0] - (runs[i][1] + 1) for i in range(7)]
    total = sum(e - s for s, e in ink) + sum(gaps)
    center = (runs[0][0] + runs[7][1] + 1) / 2
    x = int(round(center - total / 2))
    out = bg.astype(np.float32)
    PAD = 2
    for i, (s, e) in enumerate(ink):
        s2, e2 = s - PAD, e + PAD
        al = alpha[:, s2:e2, None]
        d0 = x - PAD
        out[:, d0:d0 + (e2 - s2)] = out[:, d0:d0 + (e2 - s2)] * (1 - al) + navy * al
        x += (e - s) + (gaps[i] if i < 7 else 0)
    res = a.copy()
    res[by0:by1] = np.clip(out, 0, 255).astype(np.uint8)
    return Image.fromarray(res)

if __name__ == "__main__":
    import sys
    fix_footer(Image.open(sys.argv[1])).save(sys.argv[2], quality=95)
