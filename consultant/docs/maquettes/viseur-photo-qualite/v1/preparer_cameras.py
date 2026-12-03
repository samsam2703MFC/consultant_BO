"""Les photos de la maquette en vidéos YUV4MPEG2 720 × 960 : la caméra simulée de Chromium pour capturer.cjs.
python3 preparer_cameras.py <dossier de sortie>"""
import sys
import numpy as np
from PIL import Image
from pathlib import Path

src, out = Path(__file__).resolve().parent.parent / 'images', Path(sys.argv[1])
out.mkdir(parents=True, exist_ok=True)
W, H = 720, 960
for nom in ['droit', 'decale', 'biais', 'tarte', 'floue']:
    im = Image.open(src / f'{nom}.jpg').convert('RGB')
    w, h = im.size
    if w / h > W / H:
        nw = int(h * W / H); im = im.crop(((w - nw) // 2, 0, (w - nw) // 2 + nw, h))
    else:
        nh = int(w * H / W); im = im.crop((0, (h - nh) // 2, w, (h - nh) // 2 + nh))
    a = np.asarray(im.resize((W, H), Image.LANCZOS)).astype(np.float32)
    R, G, B = a[..., 0], a[..., 1], a[..., 2]
    Y = np.clip(16 + 0.257 * R + 0.504 * G + 0.098 * B, 16, 235).astype(np.uint8)
    sous = lambda c: np.clip(c.reshape(H // 2, 2, W // 2, 2).mean(axis=(1, 3)), 16, 240).astype(np.uint8)
    U, V = sous(128 - 0.148 * R - 0.291 * G + 0.439 * B), sous(128 + 0.439 * R - 0.368 * G - 0.071 * B)
    image = b'FRAME\n' + Y.tobytes() + U.tobytes() + V.tobytes()
    (out / f'{nom}.y4m').write_bytes(f'YUV4MPEG2 W{W} H{H} F10:1 Ip A1:1 C420mpeg2 XCOLORRANGE=LIMITED\n'.encode() + image * 2)
