#!/usr/bin/env python3
"""
Commune belge → arrondissement → app/crm/web/src/arrondissements.data.ts

Source : les codes INS (REFNIS) des communes, lus dans Wikidata (P1567) —
tools/fixtures/communes-ins.csv (colonnes ins, nomfr, nomnl). Les deux premiers
chiffres du code INS = l'arrondissement administratif (ARR, la même table que
le Scouting). Chaque commune de la table bpost (cpBelgique.data.ts) est
cherchée par son nom, puis par ses localités (fusions de 2025).

    python3 tools/arrondissements-be.py > app/crm/web/src/arrondissements.data.ts

Pour rafraîchir le CSV : requête SPARQL dans l'en-tête du fichier généré.
"""
import csv, re, sys, unicodedata, os

ICI = os.path.dirname(os.path.abspath(__file__))
ARR = {11: 'Anvers', 12: 'Malines', 13: 'Turnhout', 21: 'Bruxelles-Capitale', 23: 'Hal-Vilvorde', 24: 'Louvain',
       25: 'Nivelles', 31: 'Bruges', 32: 'Dixmude', 33: 'Ypres', 34: 'Courtrai', 35: 'Ostende', 36: 'Roulers', 37: 'Tielt',
       38: 'Furnes', 41: 'Alost', 42: 'Termonde', 43: 'Eeklo', 44: 'Gand', 45: 'Audenarde', 46: 'Saint-Nicolas', 51: 'Ath',
       52: 'Charleroi', 53: 'Mons', 54: 'Mouscron', 55: 'Soignies', 56: 'Thuin', 57: 'Tournai', 58: 'La Louvière', 61: 'Huy',
       62: 'Liège', 63: 'Verviers', 64: 'Waremme', 71: 'Hasselt', 72: 'Maaseik', 73: 'Tongres', 81: 'Arlon',
       82: 'Bastogne', 83: 'Marche-en-Famenne', 84: 'Neufchâteau', 85: 'Virton', 91: 'Dinant', 92: 'Namur',
       93: 'Philippeville'}
# Noms que la liste bpost écrit autrement que Wikidata : leur arrondissement.
MAIN = {'Beloeil': 51, 'Bornem': 12, 'Bouillon': 84, 'Charleroi': 52, 'Gistel': 35, 'Ham-sur-Heure': 56,
        'Koekelberg': 21, 'Le Roeulx': 55, 'Saint-Ghislain': 53, 'Zottegem': 41, 'Mons': 53}

def n(s):
    return unicodedata.normalize('NFD', s).encode('ascii', 'ignore').decode().lower().replace('-', ' ').replace("'", ' ').strip()

# Province de bpost (rang dans PROVINCES_BE) → premiers chiffres INS admis : deux communes de même nom
# (Saint-Nicolas à Liège, Sint-Niklaas = « Saint-Nicolas » en Flandre-Orientale) ne se confondent pas.
PROV_INS = {0: (21,), 1: (25,), 2: (23, 24), 3: (11, 12, 13), 4: (71, 72, 73), 5: (41, 42, 43, 44, 45, 46),
            6: (31, 32, 33, 34, 35, 36, 37, 38), 7: (51, 52, 53, 54, 55, 56, 57, 58), 8: (61, 62, 63, 64),
            9: (91, 92, 93), 10: (81, 82, 83, 84, 85)}
idx = {}
for r in csv.DictReader(open(os.path.join(ICI, 'fixtures', 'communes-ins.csv'))):
    a = int(r['ins'][:2])
    if a not in ARR:
        continue
    for k in (r['nomfr'], r['nomnl']):
        if k:
            idx.setdefault(n(k), set()).add(a)

def cherche(nom, prov):
    ok = [a for a in idx.get(n(nom), ()) if a in PROV_INS.get(prov, ())]
    return ok[0] if ok else None

src = open(os.path.join(ICI, '..', 'app', 'crm', 'web', 'src', 'cpBelgique.data.ts')).read()
cpbe = re.search(r'CP_BE = "([^"]*)"', src).group(1)
out, manque = {}, []
for e in cpbe.split(';'):
    p = e.split('|')
    com, prov = p[2], int(p[1])
    if com in out:
        continue
    locs = p[3].split(',') if len(p) > 3 else []
    a = MAIN.get(com) or cherche(com, prov) or next((x for x in (cherche(l, prov) for l in locs) if x), None)
    if a is None:
        manque.append(com)
        continue
    out[com] = a
if manque:
    print('// sans arrondissement : ' + ', '.join(manque), file=sys.stderr)
codes = sorted(ARR)
print('// GÉNÉRÉ par tools/arrondissements-be.py (codes INS de Wikidata + table bpost) — ne pas modifier à la main.')
print('// Format ARR_COMMUNES : « commune|n » (n = rang dans ARRONDISSEMENTS_BE).')
print('export const ARRONDISSEMENTS_BE = ' + str([ARR[c] for c in codes]).replace("'", '"'))
print('export const ARR_COMMUNES = "' + ';'.join(f'{c}|{codes.index(a)}' for c, a in sorted(out.items())) + '"')
