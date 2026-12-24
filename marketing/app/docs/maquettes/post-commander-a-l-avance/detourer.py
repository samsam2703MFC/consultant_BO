#!/usr/bin/env python3
"""Détoure la baguette tradition (1300003) et le pain 10 céréales (1200002) : la farine se confond avec le fond gris et son ombre. La farine est un peu
jaune, le fond et l'ombre sont gris : on sépare sur la couleur seule, pas sur la clarté.  python3 detourer.py [id …]  (opencv, numpy)"""
import sys
import cv2, numpy as np
E = lambda n: cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (n, n))
for i in sys.argv[1:] or ["1300003", "1200002"]:
    im = cv2.imread(f'photos/{i}.webp', cv2.IMREAD_COLOR)
    lab = cv2.GaussianBlur(cv2.cvtColor(im, cv2.COLOR_BGR2LAB), (0, 0), 1.6).astype(np.float32)
    ab = np.linalg.norm(lab[..., 1:] - np.median(lab[:40, :40, 1:].reshape(-1, 2), 0), axis=1 + 1)
    a = cv2.morphologyEx((ab > (11 if i == "1300003" else 7)).astype(np.uint8), cv2.MORPH_CLOSE, E(21))
    c, _ = cv2.findContours(a, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_NONE)
    a[:] = 0; cv2.drawContours(a, [max(c, key=cv2.contourArea)], -1, 1, -1)
    a = cv2.morphologyEx(a, cv2.MORPH_OPEN, E(25))
    al = cv2.GaussianBlur((cv2.erode(a, E(9 if i == "1300003" else 5)) * 255).astype(np.float32), (0, 0), 1.6)
    cv2.imwrite(f'photos/{i}.png', np.dstack([im, al.astype(np.uint8)]))
