#!/usr/bin/env python3
"""Détoure les photos que le détourage automatique du moteur déchire (papier blanc, ombre portée) : photos/{id}.webp -> photos/{id}.png.
  python3 detourer.py <aperçu.jpg> [id …]   (opencv-python-headless, numpy)"""
import sys
import cv2, numpy as np
E = lambda n: cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (n, n))
IDS = {4100013: 0, 1610004: 25, 6700170: 25, 1610006: 9, 1210005: 25}   # id : ce qui dépasse et fait moins que cette largeur est une bavure
PAPIER = {4100013}   # la galette garde son papier (Sam, 24/12/2026) : on suit le bord du papier, plus clair que le fond gris de la photo
aper = []
def ecrire(i, im, a, retrait):
    al = cv2.GaussianBlur((cv2.erode(a, E(retrait)) * 255).astype(np.float32), (0, 0), 1.6 if retrait > 3 else 1.1)
    cv2.imwrite(f'photos/{i}.png', np.dstack([im, al.astype(np.uint8)]))
    q = al[..., None] / 255
    aper.append(np.vstack([(im * q + np.array(b) * (1 - q)).astype(np.uint8) for b in ((44, 29, 141), (228, 239, 245))]))
for i in [int(x) for x in sys.argv[2:]] or IDS:
    im = cv2.imread(f'photos/{i}.webp', cv2.IMREAD_COLOR)
    s = cv2.cvtColor(im, cv2.COLOR_BGR2HSV)[..., 1]
    if i in PAPIER:
        a = ((cv2.GaussianBlur(cv2.cvtColor(im, cv2.COLOR_BGR2GRAY), (0, 0), 1) > 233) | (s > 60)).astype(np.uint8)
        a = cv2.morphologyEx(a, cv2.MORPH_CLOSE, E(9))
        c, _ = cv2.findContours(a, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_NONE)
        a[:] = 0; cv2.drawContours(a, [max(c, key=cv2.contourArea)], -1, 1, -1)
        a = cv2.morphologyEx(a, cv2.MORPH_OPEN, E(9))
        ecrire(i, im, a, 3)
        continue
    m = np.full(im.shape[:2], cv2.GC_BGD, np.uint8)
    m[s > 40] = cv2.GC_PR_BGD; m[s > 75] = cv2.GC_PR_FGD
    m[cv2.erode((s > 110).astype(np.uint8), np.ones((9, 9))) > 0] = cv2.GC_FGD
    cv2.grabCut(im, m, None, np.zeros((1, 65)), np.zeros((1, 65)), 6, cv2.GC_INIT_WITH_MASK)
    a = ((m == 1) | (m == 3)).astype(np.uint8)
    c, _ = cv2.findContours(a, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_NONE)
    a[:] = 0; cv2.drawContours(a, [max(c, key=cv2.contourArea)], -1, 1, -1)
    a = cv2.morphologyEx(cv2.morphologyEx(a, cv2.MORPH_OPEN, E(IDS.get(i, 25))), cv2.MORPH_CLOSE, E(25))
    ecrire(i, im, a, 5)
cv2.imwrite(sys.argv[1], cv2.resize(np.hstack(aper), None, fx=.5, fy=.5, interpolation=cv2.INTER_AREA))
