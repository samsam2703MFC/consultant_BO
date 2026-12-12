#!/usr/bin/env python3
"""Police d'emojis MONOCHROME du CRM (client, oct. 2026 : « éviter les icônes
et emojis en couleur, garder un style épuré type Apple »).

Noto Emoji (OFL, au trait) est découpée en deux morceaux rangés dans la famille
'Inter' de app/crm/web/src/styles.css :
  - NotoEmoji-crm.woff2    : les emojis que le code du CRM affiche (+ quelques
                             courants), chargé d'office (~85 Ko) ;
  - NotoEmoji-autres.woff2 : tous les autres, chargé seulement si un texte saisi
                             en contient.
Les flèches (U+2190-21FF, ➡, ⬅⬆⬇, ▶◀) restent au texte, et rien ne recouvre les
plages d'Inter (Latin-1, ‼ ⁉ ™).

À relancer quand un nouvel emoji entre dans le code (sinon il reste monochrome,
mais tire le gros morceau) :
  python3 -m venv /tmp/v && /tmp/v/bin/pip install fonttools brotli
  curl -LO 'https://raw.githubusercontent.com/google/fonts/main/ofl/notoemoji/NotoEmoji%5Bwght%5D.ttf'
  /tmp/v/bin/python tools/emoji-mono.py 'NotoEmoji[wght].ttf'
puis `npm run build` dans app/crm/web.
"""
import os
import re
import sys

from fontTools import subset
from fontTools.ttLib import TTFont

RACINE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
WEB = os.path.join(RACINE, 'app', 'crm', 'web', 'src')
FONTS = os.path.join(WEB, 'fonts')
CSS = os.path.join(WEB, 'styles.css')

# Courants dans les textes saisis (notes, modèles) : gardés dans le petit morceau.
COURANTS = "✔✖❗❓❔❕⭐🔴🟢🟡🟠⚪⚫🔵🎉🙏😊🙂😀👍👎✋👏💡🔥📢📣🗣🏠🏡🍞🥐🥖🎂🍰☕📲📧📨📋📑🗃🧑👨👩"

EXCLUS = (set(range(0, 0x100)) | {0x203C, 0x2049, 0x2122} | set(range(0x2190, 0x2200))
          | {0x2934, 0x2935, 0x27A1, 0x2B05, 0x2B06, 0x2B07, 0x25B6, 0x25C0})


def plages(cps):
    out, debut, prec = [], None, None
    for c in cps:
        if debut is None:
            debut = prec = c
        elif c == prec + 1:
            prec = c
        else:
            out.append((debut, prec))
            debut = prec = c
    if debut is not None:
        out.append((debut, prec))
    return ', '.join(f'U+{a:X}' if a == b else f'U+{a:X}-{b:X}' for a, b in out)


def morceau(src, cps, sortie):
    opts = subset.Options()
    opts.flavor = 'woff2'
    opts.layout_features = ['*']
    opts.notdef_outline = False
    opts.name_IDs = [0, 1, 2, 3, 4, 5, 6, 13, 14]
    s = subset.Subsetter(opts)
    s.populate(unicodes=cps)
    f = TTFont(src)
    s.subset(f)
    f.flavor = 'woff2'
    f.save(sortie)
    print(f'{os.path.relpath(sortie, RACINE)} : {len(cps)} caractères, {os.path.getsize(sortie) // 1024} Ko')


def main():
    if len(sys.argv) != 2:
        sys.exit(__doc__)
    src = sys.argv[1]
    cmap = TTFont(src).getBestCmap()
    vus = set()
    for racine, _, fichiers in os.walk(WEB):
        for nom in fichiers:
            if nom.endswith(('.tsx', '.ts', '.css', '.js')):
                with open(os.path.join(racine, nom), encoding='utf-8') as fh:
                    vus.update(ord(ch) for ch in fh.read() if ord(ch) > 0x2000)
    vus.update(ord(ch) for ch in COURANTS)
    crm = sorted({c for c in vus if c in cmap and c not in EXCLUS}
                 | {0x200D, 0xFE0F} | {c for c in (0x20E3, *range(0x1F3FB, 0x1F400)) if c in cmap})
    autres = sorted(c for c in cmap if c not in EXCLUS and c not in set(crm))
    morceau(src, crm, os.path.join(FONTS, 'NotoEmoji-crm.woff2'))
    morceau(src, autres, os.path.join(FONTS, 'NotoEmoji-autres.woff2'))
    with open(CSS, encoding='utf-8') as fh:
        css = fh.read()
    for nom, cps in (('crm', crm), ('autres', autres)):
        css, n = re.subn(r"(src:url\('\./fonts/NotoEmoji-" + nom + r"\.woff2'\)[^}]*unicode-range: )[^;]*;",
                         lambda m: m.group(1) + plages(cps) + ';', css)
        if n != 1:
            sys.exit(f'styles.css : la règle @font-face NotoEmoji-{nom} est introuvable')
    with open(CSS, 'w', encoding='utf-8') as fh:
        fh.write(css)
    print('styles.css : plages mises à jour')


if __name__ == '__main__':
    main()
