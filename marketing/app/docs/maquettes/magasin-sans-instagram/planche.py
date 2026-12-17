# Planche de la maquette : chaque module, avant à gauche, après à droite (python3 planche.py).
from PIL import Image, ImageDraw, ImageFont
F = '../../../public/fonts/Gotham_Medium.otf'
f1, f2 = ImageFont.truetype(F, 34), ImageFont.truetype(F, 24)
L = 1300  # largeur d'une capture sur la planche
rangs = [
  ('Le menu de l’espace', '1-menu-avant.png', '1-menu-apres.png', 'Sans « Messages privés » (Instagram seulement) ni « Grille Instagram ».'),
  ('Calendrier', '2-calendrier-avant.png', '2-calendrier-apres.png', 'Titre « Facebook », plus de publications Instagram ni de légende Instagram.'),
  ('Créer un post › Moi-même', '3-moi-meme-avant.png', '3-moi-meme-apres.png', 'Facebook seul : plus de case Instagram ni d’onglet d’aperçu Instagram.'),
  ('Créer un post › Ses propositions', '4-propositions-avant.png', '4-propositions-apres.png', '« Partager un lien Facebook ».'),
  ('Les deux pages qui partent', '5-messages-avant.png', '6-grille-avant.png', 'Messages privés (Instagram du réseau) et Grille Instagram : retirées du menu et de l’onglet du dashboard.'),
]
ims = []
for t, a, b, n in rangs:
    A, B = Image.open(a).convert('RGB'), Image.open(b).convert('RGB')
    l = 420 if 'menu' in a else L
    A = A.resize((l, int(A.height * l / A.width))); B = B.resize((l, int(B.height * l / B.width)))
    h = max(A.height, B.height); h = min(h, 1100 if 'menu' in a else 1700)
    r = Image.new('RGB', (2 * L + 120, h + 130), '#f7f3ee'); d = ImageDraw.Draw(r)
    d.text((40, 22), t, font=f1, fill='#232220'); d.text((40, 72), n, font=f2, fill='#6b625a')
    gauche = 'Avant' if 'partent' not in t else 'Avant · Messages privés'
    droite = 'Après' if 'partent' not in t else 'Avant · Grille Instagram'
    d.text((40 + L, 26), gauche, font=f2, fill='#8D1D2C', anchor='ra'); d.text((80 + 2 * L, 26), droite, font=f2, fill='#8D1D2C', anchor='ra')
    r.paste(A.crop((0, 0, A.width, min(A.height, h))), (40, 120)); r.paste(B.crop((0, 0, B.width, min(B.height, h))), (80 + L, 120))
    ims.append(r)
P = Image.new('RGB', (ims[0].width, sum(i.height for i in ims)), '#f7f3ee'); y = 0
for i in ims: P.paste(i, (0, y)); y += i.height
P.save('planche.png', optimize=True); print(P.size)
