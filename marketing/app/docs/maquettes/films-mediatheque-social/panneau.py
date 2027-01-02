# Ce que donnerait un post dont le FOND est un instant d'un film de la médiathèque.
# MONTAGE DE LA MAQUETTE : composé ici avec de vraies pièces de la marque (le film rendu par la régie,
# le dessin au trait, le logo, les polices) ; ce n'est PAS un rendu du moteur de visuels du Social.
from PIL import Image, ImageDraw, ImageFont, ImageEnhance
import subprocess, pathlib

A = pathlib.Path('/home/user/consultant_BO/docs/maquettes/cm-films/a')
OUT = pathlib.Path('/home/user/consultant_BO/marketing/app/docs/maquettes/films-mediatheque-social')
TMP = pathlib.Path('/tmp/illus')
W, H = 1080, 1350
RUBIS, CREME, ABRICOT, TERRE = (141, 29, 44), (245, 239, 228), (201, 123, 74), (110, 74, 43)

# 1. Le fond : un instant du film « Cerise au crayon », rendu par la régie (1080 × 1920 → 1080 × 1350).
subprocess.run(['ffmpeg', '-y', '-loglevel', 'error', '-ss', '2.4', '-i',
                '/home/user/consultant_BO/signage/data/stories/3bc375b1059f5cb245d6d6da.mp4',
                '-frames:v', '1', str(TMP / 'fond.png')], check=True)
fond = Image.open(TMP / 'fond.png').convert('RGB')
fond = fond.crop((0, (1920 - 1350) // 2, 1080, (1920 - 1350) // 2 + 1350))
# Le décor passe EN ARRIÈRE : fondu sur le crème de la marque, pour que le produit se lise au-dessus.
im = Image.blend(Image.new('RGB', (W, H), CREME), fond, 0.40)
d = ImageDraw.Draw(im)

# 2. Le dessin au trait du produit, recoloré en rubis (le masque : l'alpha porte le trait).
trait = Image.open(A / 'galette.png').convert('LA')
alpha = trait.split()[1].resize((860, 860), Image.LANCZOS)
plein = Image.new('RGBA', alpha.size, RUBIS + (255,))
plein.putalpha(alpha)
im.paste(plein, ((W - 860) // 2, 400), plein)

# 3. Le logo officiel.
logo = Image.open(A / 'logo.png').convert('RGBA')
logo = logo.resize((420, int(420 * logo.height / logo.width)), Image.LANCZOS)
im.paste(logo, ((W - logo.width) // 2, 120), logo)

vank = lambda n: ImageFont.truetype(str(A / 'GC_Vank.ttf'), n)
goth = lambda n: ImageFont.truetype(str(A / 'Gotham_Medium.otf'), n)
light = lambda n: ImageFont.truetype(str(A / 'Gotham_Light.otf'), n)
centre = lambda y, t, f, c: d.text((W // 2, y), t, font=f, fill=c, anchor='ma')

centre(250, "Aujourd'hui en vitrine", light(38), TERRE)
centre(305, 'GALETTE DES ROIS', vank(92), RUBIS)

# La pastille du prix.
d.ellipse((760, 1000, 1000, 1240), fill=RUBIS)
d.text((880, 1090), '9,90 €', font=vank(54), fill=(255, 255, 255), anchor='ma')

# Le bandeau des heures.
d.rounded_rectangle((110, 1215, 700, 1285), 14, fill=ABRICOT)
d.text((405, 1233), 'OUVERT 7H00 – 19H00', font=goth(30), fill=(255, 255, 255), anchor='ma')

im.save(OUT / '9-ce-que-ca-donne.png')

# La bande : le film, ses instants, puis le post.
bande = Image.new('RGB', (1560, 560), CREME)
bd = ImageDraw.Draw(bande)
x = 40
for i in range(4):
    subprocess.run(['ffmpeg', '-y', '-loglevel', 'error', '-ss', str(0.6 + i * 1.0), '-i',
                    '/home/user/consultant_BO/signage/data/stories/3bc375b1059f5cb245d6d6da.mp4',
                    '-frames:v', '1', '-vf', 'scale=230:408', str(TMP / f'b{i}.png')], check=True)
    v = Image.open(TMP / f'b{i}.png')
    bande.paste(v, (x, 90))
    if i == 2:
        bd.rectangle((x - 4, 86, x + 233, 502), outline=RUBIS, width=5)
    x += 250
bd.text((40, 36), "Le film de la médiathèque, et l'instant choisi", font=goth(28), fill=TERRE)
bd.text((1080, 36), 'Le post', font=goth(28), fill=TERRE)
post = im.resize((326, 408), Image.LANCZOS)
bande.paste(post, (1080, 90))
bd.rectangle((1076, 86, 1410, 502), outline=RUBIS, width=5)
bande.save(OUT / '10-du-film-au-post.png')
print('ok', (OUT / '9-ce-que-ca-donne.png').stat().st_size, (OUT / '10-du-film-au-post.png').stat().st_size)
