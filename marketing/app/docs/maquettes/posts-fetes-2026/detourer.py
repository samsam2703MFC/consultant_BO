#!/usr/bin/env python3
"""Détoure les photos que le détourage automatique du moteur déchire (papier blanc, ombre portée) : photos/{id}.webp -> photos/{id}.png.
  python3 detourer.py <aperçu.jpg> [id …]   (opencv-python-headless, numpy)"""
import sys
import cv2, numpy as np
E = lambda n: cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (n, n))
IDS = {4100013: 0, 1610004: 25, 6700170: 25, 1610006: 9, 1210005: 25}   # id : ce qui dépasse et fait moins que cette largeur est une bavure
PAPIER = {4100013}   # la galette garde son papier (Sam, 24/12/2026) : on suit le bord du papier, plus clair que le fond gris de la photo
GATEAUX = {6700299, 6700298}   # avec leur carton noir, dont on suit le bord
SEUIL = {6700154: (30, 5, 3), 1210003: (36, 13, 15), 1210011: (58, 13, 15)}   # la couleur suffit : id : (saturation à partir de laquelle c'est le produit, lissage du bord, creux comblés)
TACHE = {1210003: ((130, 395), (28, 25))}   # une tache grise de la croûte, recouverte : centre, rayons
HORS = {1210011: [(200, 335), (264, 335), (257, 367), (218, 391), (200, 394)]}   # un raisin noir détaché au bord du pain
aper = []
def ecrire(i, im, a, retrait):
    if i in SEUIL:
        # Le fond gris déteint sur le bord : les derniers pixels prennent la couleur du produit la plus proche.
        d, l = cv2.distanceTransformWithLabels(1 - cv2.erode(a, E(retrait + 3)), cv2.DIST_L2, 5, labelType=cv2.DIST_LABEL_PIXEL)
        n = np.zeros((l.max() + 1, 3), np.uint8); n[l[d == 0]] = im[d == 0]
        im = np.where(((d > 0) & (d < 16))[..., None], n[l], im)
    al = cv2.GaussianBlur((cv2.erode(a, E(retrait)) * 255).astype(np.float32), (0, 0), 1.6 if retrait > 3 else 1.1)
    cv2.imwrite(f'photos/{i}.png', np.dstack([im, al.astype(np.uint8)]))
    q = al[..., None] / 255
    aper.append(np.vstack([(im * q + np.array(b) * (1 - q)).astype(np.uint8) for b in ((44, 29, 141), (228, 239, 245))]))
for i in [int(x) for x in sys.argv[2:]] or [*IDS, *GATEAUX, *SEUIL]:
    im = cv2.imread(f'photos/{i}.webp', cv2.IMREAD_COLOR)
    if i in TACHE:
        (x, y), r = TACHE[i]; m = np.zeros(im.shape[:2], np.uint8); cv2.ellipse(m, (x, y), r, 0, 0, 360, 255, -1)
        im = cv2.seamlessClone(np.roll(im, (-60, -62), (0, 1)), im, m, (x, y), cv2.NORMAL_CLONE)
    s = cv2.cvtColor(im, cv2.COLOR_BGR2HSV)[..., 1]
    if i in PAPIER:
        a = ((cv2.GaussianBlur(cv2.cvtColor(im, cv2.COLOR_BGR2GRAY), (0, 0), 1) > 233) | (s > 60)).astype(np.uint8)
        a = cv2.morphologyEx(a, cv2.MORPH_CLOSE, E(9))
        c, _ = cv2.findContours(a, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_NONE)
        a[:] = 0; cv2.drawContours(a, [max(c, key=cv2.contourArea)], -1, 1, -1)
        a = cv2.morphologyEx(a, cv2.MORPH_OPEN, E(9))
        ecrire(i, im, a, 3)
        continue
    if i in SEUIL:
        a = cv2.morphologyEx((cv2.GaussianBlur(s, (0, 0), 1) > SEUIL[i][0]).astype(np.uint8), cv2.MORPH_CLOSE, E(SEUIL[i][2]))
        c, _ = cv2.findContours(a, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_NONE)
        a[:] = 0; cv2.drawContours(a, [max(c, key=cv2.contourArea)], -1, 1, -1)
        if i in HORS: cv2.fillPoly(a, [np.array(HORS[i])], 0)
        ecrire(i, im, cv2.morphologyEx(a, cv2.MORPH_OPEN, E(SEUIL[i][1])), 5)
        continue
    if i in GATEAUX:
        v = cv2.cvtColor(im, cv2.COLOR_BGR2GRAY)
        a = cv2.morphologyEx(((s > 46) | (v < 150)).astype(np.uint8), cv2.MORPH_CLOSE, E(9))
        c, _ = cv2.findContours(a, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_NONE)
        a[:] = 0; cv2.drawContours(a, [max(c, key=cv2.contourArea)], -1, 1, -1)
        m = np.full(im.shape[:2], cv2.GC_BGD, np.uint8)
        m[cv2.dilate(a, E(15)) > 0] = cv2.GC_PR_BGD; m[a > 0] = cv2.GC_PR_FGD; m[cv2.erode(a, E(9)) > 0] = cv2.GC_FGD
        cv2.grabCut(im, m, None, np.zeros((1, 65)), np.zeros((1, 65)), 4, cv2.GC_INIT_WITH_MASK)
        a = cv2.morphologyEx(((m == 1) | (m == 3)).astype(np.uint8), cv2.MORPH_OPEN, E(7))
        c, _ = cv2.findContours(a, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_NONE)
        a[:] = 0; cv2.drawContours(a, [max(c, key=cv2.contourArea)], -1, 1, -1)
        # Le carton est une ellipse : sous son point le plus large, son bord est lissé.
        y = int(np.argmax(a.sum(1))); b = a.copy(); b[:y] = 0
        cv2.drawContours(a, [cv2.convexHull(cv2.findNonZero(b))], -1, 1, -1)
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
