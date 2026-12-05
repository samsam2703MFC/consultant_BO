"""Deux captures côte à côte, chacune sous son titre : python3 -I planche.py <gauche> <titre> <droite> <titre> <sortie>."""
import sys
from PIL import Image, ImageDraw, ImageFont

g, tg, d, td, sortie = sys.argv[1:6]
a, b = Image.open(g).convert('RGB'), Image.open(d).convert('RGB')
h = max(a.height, b.height)
marge, entete, gouttiere = 48, 110, 64
W = a.width + b.width + 2 * marge + gouttiere
out = Image.new('RGB', (W, h + entete + marge), (247, 243, 238))
try:
    f = ImageFont.truetype('/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf', 44)
except OSError:
    f = ImageFont.load_default()
dr = ImageDraw.Draw(out)
dr.text((marge, 36), tg, fill=(36, 28, 26), font=f)
dr.text((marge + a.width + gouttiere, 36), td, fill=(141, 29, 44), font=f)
out.paste(a, (marge, entete))
out.paste(b, (marge + a.width + gouttiere, entete))
out.save(sortie, optimize=True)
print(sortie, out.size)
