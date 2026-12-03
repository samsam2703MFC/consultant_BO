"""Prépare les images des maquettes du viseur à partir des vraies photos de Gosselies (../controles-qualite/photos).

- biais.jpg   : la photo du comptoir Viennoiseries telle qu'elle a été prise (de biais) ;
- droit.jpg   : la même, redressée par une transformation de perspective — ce que donnerait une prise face au plateau ;
- decale.jpg  : la photo redressée, légèrement tournée et décalée (pour la maquette « presque aligné ») ;
- reperes.json : où tombe le cadre du modèle sur chaque vue (le quadrilatère rouge des maquettes) ;
- floue.jpg   : la photo redressée, floutée (pour la maquette « photo refusée ») ;
- tarte.jpg   : la photo du comptoir Pains, où la tarte est vue en angle (pour le viseur « produit à plat »).
Lancer : python3 consultant/docs/maquettes/viseur-photo-qualite/preparer_images.py (depuis la racine du dépôt).
"""
import json
import math
import os
import numpy as np
from PIL import Image, ImageEnhance, ImageFilter

ICI = os.path.dirname(os.path.abspath(__file__))
PHOTOS = os.path.join(ICI, '..', 'controles-qualite', 'photos')
SORTIE = os.path.join(ICI, 'images')
W, H = 720, 960


def coefficients(dst, src):
    a, b = [], []
    for (x, y), (X, Y) in zip(dst, src):
        a.append([x, y, 1, 0, 0, 0, -X * x, -X * y]); b.append(X)
        a.append([0, 0, 0, x, y, 1, -Y * x, -Y * y]); b.append(Y)
    return np.linalg.solve(np.array(a, float), np.array(b, float)).tolist()


def ouvrir(nom):
    return Image.open(os.path.join(PHOTOS, nom)).convert('RGB').resize((W, H), Image.LANCZOS)


biais = ouvrir('1207.jpg')
biais.save(os.path.join(SORTIE, 'biais.jpg'), quality=88)

# Le plateau des viennoiseries, ses quatre coins sur la photo (en pixels de l'image 720 × 960).
plateau = [(x * 1.5, y * 1.5) for x, y in [(210, 255), (345, 212), (365, 505), (75, 500)]]
cadre = [(70, 165), (W - 70, 165), (W - 70, 742), (70, 742)]
droit = biais.transform((W, H), Image.PERSPECTIVE, coefficients(cadre, plateau), Image.BICUBIC)
droit = ImageEnhance.Brightness(droit.filter(ImageFilter.UnsharpMask(radius=2, percent=80, threshold=2))).enhance(1.08)
droit.save(os.path.join(SORTIE, 'droit.jpg'), quality=88)

ANGLE, DECALAGE, ZOOM, COUPE = 4.5, (-26, 34), 1.05, (18, 24)
decale = droit.rotate(ANGLE, resample=Image.BICUBIC, translate=DECALAGE, fillcolor=(20, 18, 16))
decale = decale.resize((int(W * ZOOM), int(H * ZOOM)), Image.BICUBIC).crop((COUPE[0], COUPE[1], COUPE[0] + W, COUPE[1] + H))
decale.save(os.path.join(SORTIE, 'decale.jpg'), quality=88)


def vers_decale(x, y):
    # rotate() de PIL tourne dans le sens inverse des aiguilles, autour du centre, puis décale.
    a = math.radians(ANGLE)
    dx, dy = x - W / 2, y - H / 2
    xr = W / 2 + dx * math.cos(a) + dy * math.sin(a) + DECALAGE[0]
    yr = H / 2 - dx * math.sin(a) + dy * math.cos(a) + DECALAGE[1]
    return xr * ZOOM - COUPE[0], yr * ZOOM - COUPE[1]


# Où se trouve le cadre du modèle sur chaque vue (ce que l'analyse d'image calculerait), en pixels de l'écran 768 × 1024.
ECRAN = 768 / W
reperes = {
    'cible': [(round(x * ECRAN), round(y * ECRAN)) for x, y in cadre],
    'biais': [(round(x * ECRAN), round(y * ECRAN)) for x, y in plateau],
    'decale': [(round(vers_decale(x, y)[0] * ECRAN), round(vers_decale(x, y)[1] * ECRAN)) for x, y in cadre],
}
with open(os.path.join(SORTIE, 'reperes.json'), 'w') as f:
    json.dump(reperes, f)

droit.filter(ImageFilter.GaussianBlur(5)).save(os.path.join(SORTIE, 'floue.jpg'), quality=88)
ouvrir('1267.jpg').save(os.path.join(SORTIE, 'tarte.jpg'), quality=88)
print('images prêtes :', sorted(os.listdir(SORTIE)))
