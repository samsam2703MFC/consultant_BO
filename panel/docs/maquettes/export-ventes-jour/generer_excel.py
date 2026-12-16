"""L'export des ventes du jour, tel que le franchisé le recevrait (maquette du 16/12/2026).

Données FICTIVES, tirées d'une graine fixe : un mardi de décembre d'un magasin de démonstration. Rien n'est lu dans
TF Buddy. Le code réel lira les tickets du jour et leurs lignes par l'API de TF Buddy, comme Caisse › Tickets.

    python3 panel/docs/maquettes/export-ventes-jour/generer_excel.py
    → Ventes-Gosselies-2026-12-15.xlsx, resume.json (les chiffres repris dans l'e-mail de la maquette)
"""
import json
import random
from collections import defaultdict
from pathlib import Path

from openpyxl import Workbook
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
from openpyxl.utils import get_column_letter

ICI = Path(__file__).resolve().parent
random.seed(1512)

JOUR, JOUR_LIB, J7_LIB = '2026-12-15', 'mardi 15 décembre 2026', 'mardi 8 décembre'
MAGASIN = "L'Atelier By Gosselies"
EUR = '#,##0.00 "€"'
PCT = '0.0 %'

# famille, catégorie, produit, prix TTC, TVA, coût matière, poids de vente
PRODUITS = [
    ('Boulangerie', 'Pains', 'Baguette tradition', 1.60, 6, 0.38, 40),
    ('Boulangerie', 'Pains', 'Pain demi-gris tranché', 3.10, 6, 0.71, 18),
    ('Boulangerie', 'Pains', 'Pain aux céréales', 3.60, 6, 0.86, 10),
    ('Boulangerie', 'Viennoiseries', 'Croissant au beurre', 1.30, 6, 0.36, 34),
    ('Boulangerie', 'Viennoiseries', 'Pain au chocolat', 1.50, 6, 0.42, 28),
    ('Boulangerie', 'Viennoiseries', 'Couque suisse', 2.20, 6, 0.61, 12),
    ('Pâtisserie', 'Pâtisseries individuelles', 'Éclair au chocolat', 3.40, 6, 1.02, 9),
    ('Pâtisserie', 'Pâtisseries individuelles', 'Tarte au riz', 3.20, 6, 0.88, 8),
    ('Pâtisserie', 'Entremets', 'Bûche praliné 6 pers.', 28.50, 6, 9.40, 2),
    ('Traiteur', 'Sandwichs', 'Sandwich jambon-fromage', 4.90, 6, 1.72, 16),
    ('Traiteur', 'Sandwichs', 'Wrap poulet curry', 5.60, 6, 2.05, 8),
    ('Traiteur', 'Plats', 'Cannelloni ricotta', 8.90, 6, 3.35, 5),
    ('Traiteur', 'Plats', 'Quiche lorraine', 4.80, 6, 1.60, 6),
    ('Boissons', 'Chaud', 'Café', 2.40, 6, 0.32, 14),
    ('Boissons', 'Froid', "Jus d'orange 25 cl", 2.90, 6, 0.95, 6),
    ('Épicerie', 'Emballages', 'Sac isotherme', 2.50, 21, 1.10, 1),
]
VENDEUSES = ['Lina K.', 'Tom V.', 'Sarah M.', 'Inès B.']
CAISSES = {9: 'Traiteur', 11: 'Boulangerie'}
PAIEMENTS = [('Bancontact', 58), ('Espèces', 22), ('Payonic', 9), ('Sodexo', 5), ('Monizze', 4), ('Webshop', 2)]
CLIENTS = [(4120 + i, n, t) for i, (n, t) in enumerate([
    ('Camille D.', 'Particulier'), ('Marc L.', 'Particulier'), ('Julie R.', 'Particulier'), ('Nadia S.', 'Particulier'),
    ('Pierre G.', 'Particulier'), ('Élise F.', 'Particulier'), ('Hugo T.', 'Particulier'), ('Sofia P.', 'Particulier'),
    ('Garage Dumont SRL', 'Entreprise'), ('Cabinet Lemaire', 'Entreprise'), ('Biopark Office SA', 'Entreprise')])]
# tickets par heure d'ouverture (6 h – 19 h)
AFFLUENCE = {6: 6, 7: 31, 8: 38, 9: 22, 10: 18, 11: 24, 12: 41, 13: 26, 14: 12, 15: 14, 16: 21, 17: 23, 18: 11}

def r2(x):
    return round(x + 1e-9, 2)

def eur(x):
    return f'{x:,.2f} €'.replace(',', ' ').replace('.', ',')

tickets, lignes = [], []
num = 18640
for h, n in AFFLUENCE.items():
    for _ in range(n):
        num += 1
        mn = random.randint(0, 59)
        heure = f'{h:02d}:{mn:02d}'
        vend = random.choices(VENDEUSES, weights=[5, 4, 3, 2] if h < 13 else [2, 3, 4, 5])[0]
        caisse = random.choices([11, 9], weights=[3, 2] if h not in (11, 12, 13) else [1, 2])[0]
        cli = random.choices([None, 'p', 'e'], weights=[80, 16, 4])[0]
        client = None
        if cli == 'p':
            client = random.choice([c for c in CLIENTS if c[2] == 'Particulier'])
        elif cli == 'e':
            client = random.choice([c for c in CLIENTS if c[2] == 'Entreprise'])
        pay = random.choices([p for p, _ in PAIEMENTS], weights=[w for _, w in PAIEMENTS])[0]
        if client and client[2] == 'Entreprise':
            pay = 'Paiement différé'
        poids = [p[6] * (2.2 if (p[1] in ('Sandwichs', 'Plats') and 11 <= h <= 13) else 1)
                 * (1.8 if (p[1] in ('Viennoiseries', 'Chaud') and h < 10) else 1) for p in PRODUITS]
        nb = random.choices([1, 2, 3, 4, 5], weights=[30, 32, 20, 11, 7])[0]
        if client and client[2] == 'Entreprise':
            nb += 4
        choisis = defaultdict(int)
        for p in random.choices(PRODUITS, weights=poids, k=nb):
            choisis[p] += 1 if p[1] != 'Pains' or random.random() < .7 else 2
        tot = ht = remise = 0.0
        arts = 0
        for p, q in choisis.items():
            fam, cat, nom, pu, tva, cout, _ = p
            rem = r2(pu * q * .1) if (client and client[2] == 'Entreprise') else 0.0
            ttc = r2(pu * q - rem)
            lht = r2(ttc / (1 + tva / 100))
            lignes.append(dict(ticket=num, heure=heure, vend=vend, client=client, fam=fam, cat=cat, nom=nom, q=q, pu=pu,
                               rem=rem, ttc=ttc, tva=tva, ht=lht, cout=r2(cout * q)))
            tot += ttc; ht += lht; remise += rem; arts += q
        tickets.append(dict(num=num, heure=heure, caisse=caisse, vend=vend, client=client, pay=pay, arts=arts,
                            rem=r2(remise), ttc=r2(tot), ht=r2(ht)))
tickets.sort(key=lambda t: (t['heure'], t['num']))
renum = {t['num']: 18641 + i for i, t in enumerate(tickets)}   # la caisse numérote dans l'ordre des heures
for t in tickets:
    t['num'] = renum[t['num']]
for l in lignes:
    l['ticket'] = renum[l['ticket']]
lignes.sort(key=lambda l: (l['heure'], l['ticket']))

CA = r2(sum(t['ttc'] for t in tickets)); HT = r2(sum(t['ht'] for t in tickets)); N = len(tickets)
TVA = defaultdict(lambda: [0.0, 0.0])
for l in lignes:
    TVA[l['tva']][0] += l['ht']; TVA[l['tva']][1] += l['ttc'] - l['ht']
CA_J7, N_J7 = r2(CA / 1.043), N - 9
CORRECTIONS = [('10:42', tickets[60]['num'], 'Produit abîmé', 'Espèces', -3.40), ('16:18', tickets[250]['num'], 'Erreur de caisse', 'Bancontact', -1.60)]

# ---------------------------------------------------------------------------------------------------------------- Excel
wb = Workbook()
GRAS, GRIS, BORD = Font(bold=True), Font(color='777777', italic=True), Font(bold=True, color='8D1D2C')
ENTETE = PatternFill('solid', fgColor='F5EFE4')
FILET = Border(bottom=Side(style='thin', color='8D1D2C'))
TOTAL = Border(top=Side(style='thin', color='222222'))

def feuille(titre, entetes, rangees, formats, largeurs, total=None, note=None, premiere=True):
    ws = wb.active if premiere else wb.create_sheet()
    ws.title = titre
    ws.append([f'{MAGASIN} · {JOUR_LIB} · {titre}'])
    ws['A1'].font = Font(bold=True, size=12)
    ws.append([note or ''])
    ws['A2'].font = GRIS
    ws.append(entetes)
    for c in ws[3]:
        c.font, c.fill, c.border = GRAS, ENTETE, FILET
        c.alignment = Alignment(vertical='center', wrap_text=True)
    for r in rangees:
        ws.append(r)
    if total:
        ws.append(total)
        for c in ws[ws.max_row]:
            c.font, c.border = GRAS, TOTAL
    for i, f in enumerate(formats, 1):
        if f:
            for row in ws.iter_rows(min_row=4, min_col=i, max_col=i):
                row[0].number_format = f
    for i, w in enumerate(largeurs, 1):
        ws.column_dimensions[get_column_letter(i)].width = w
    ws.freeze_panes = 'A4'
    ws.auto_filter.ref = f'A3:{get_column_letter(len(entetes))}{3 + len(rangees)}'
    ws.page_setup.orientation = 'landscape'
    ws.page_setup.fitToWidth, ws.page_setup.fitToHeight = 1, 0
    ws.sheet_properties.pageSetUpPr.fitToPage = True
    return ws

# 1 · Résumé
arts = sum(t['arts'] for t in tickets)
res = [
    ('Chiffre d’affaires TTC', CA, EUR, f'{(CA / CA_J7 - 1) * 100:+.1f} % face au {J7_LIB} ({eur(CA_J7)})'.replace('.', ',', 1)),
    ('Chiffre d’affaires HT', HT, EUR, ''),
    *[(f'TVA {t} %', r2(v[1]), EUR, f'sur {eur(r2(v[0]))} HT') for t, v in sorted(TVA.items())],
    ('Tickets', N, '0', f'{N - N_J7:+d} face au {J7_LIB}'),
    ('Panier moyen TTC', r2(CA / N), EUR, ''),
    ('Articles vendus', arts, '0', ''),
    ('Remises accordées', r2(sum(t['rem'] for t in tickets)), EUR, 'remises des clients pro'),
    ('Corrections de vente', r2(sum(c[4] for c in CORRECTIONS)), EUR, f'{len(CORRECTIONS)} corrections, détail dans « Mouvements de caisse »'),
    ('Contrôle', 'rapproché du rapport de caisse (Z)', None, 'le total des tickets = le Z du jour, au centime'),
]
ws = feuille('Résumé', ['Mesure', 'Valeur', 'Commentaire'], [(a, b, d) for a, b, _, d in res], [None, None, None], [30, 34, 62],
             note='Données de démonstration (fictives). Montants en euros.')
for i, (_, _, f, _) in enumerate(res, 4):
    if f:
        ws.cell(i, 2).number_format = f
    ws.cell(i, 2).alignment = Alignment(horizontal='left')
ws.auto_filter.ref = None

def nom_client(c):
    return c[1] if c else 'Comptoir'

# 2 · Tickets
feuille('Tickets', ['N° ticket', 'Heure', 'Caisse', 'Vendeuse', 'Client', 'N° client', 'Type', 'Paiement', 'Articles', 'Remise', 'Total TTC', 'Total HT', 'TVA'],
        [(t['num'], t['heure'], CAISSES[t['caisse']], t['vend'], nom_client(t['client']), t['client'][0] if t['client'] else None,
          t['client'][2] if t['client'] else 'Comptoir', t['pay'], t['arts'], t['rem'], t['ttc'], t['ht'], r2(t['ttc'] - t['ht'])) for t in tickets],
        [None, None, None, None, None, None, None, None, '0', EUR, EUR, EUR, EUR], [10, 7, 12, 11, 20, 9, 11, 16, 8, 10, 11, 11, 10],
        total=('Total', None, None, None, None, None, None, None, arts, r2(sum(t['rem'] for t in tickets)), CA, HT, r2(CA - HT)),
        note='Une ligne par ticket. Le client : nom et numéro seulement (ni e-mail ni téléphone).', premiere=False)

# 3 · Lignes
feuille('Lignes', ['N° ticket', 'Heure', 'Vendeuse', 'Client', 'Famille', 'Catégorie', 'Produit', 'Quantité', 'PU TTC', 'Remise', 'Total TTC', 'TVA %', 'Total HT'],
        [(l['ticket'], l['heure'], l['vend'], nom_client(l['client']), l['fam'], l['cat'], l['nom'], l['q'], l['pu'], l['rem'], l['ttc'], l['tva'] / 100, l['ht']) for l in lignes],
        [None, None, None, None, None, None, None, '0', EUR, EUR, EUR, '0 %', EUR], [10, 7, 11, 20, 13, 22, 26, 9, 9, 9, 11, 7, 11],
        total=('Total', None, None, None, None, None, None, arts, None, r2(sum(l['rem'] for l in lignes)), CA, None, HT),
        note='Une ligne par article vendu : de quoi tout recompter (tableau croisé dynamique).', premiere=False)

# 4 · Par vendeuse
pv = defaultdict(lambda: dict(n=0, a=0, ttc=0.0, ht=0.0, h=[]))
for t in tickets:
    v = pv[t['vend']]; v['n'] += 1; v['a'] += t['arts']; v['ttc'] += t['ttc']; v['ht'] += t['ht']; v['h'].append(t['heure'])
feuille('Par vendeuse', ['Vendeuse', 'Tickets', 'Articles', 'CA TTC', 'CA HT', 'Panier moyen', 'Part du CA', 'Première vente', 'Dernière vente'],
        [(k, v['n'], v['a'], r2(v['ttc']), r2(v['ht']), r2(v['ttc'] / v['n']), v['ttc'] / CA, min(v['h']), max(v['h'])) for k, v in sorted(pv.items(), key=lambda x: -x[1]['ttc'])],
        [None, '0', '0', EUR, EUR, EUR, PCT, None, None], [16, 9, 9, 12, 12, 13, 11, 14, 14],
        total=('Total', N, arts, CA, HT, r2(CA / N), 1, tickets[0]['heure'], tickets[-1]['heure']),
        note='La vendeuse qui a encaissé le ticket.', premiere=False)

# 5 · Par heure
ph = defaultdict(lambda: [0, 0.0])
for t in tickets:
    ph[t['heure'][:2]][0] += 1; ph[t['heure'][:2]][1] += t['ttc']
feuille('Par heure', ['Heure', 'Tickets', 'CA TTC', 'Panier moyen', 'Part du CA'],
        [(f'{h}:00 – {int(h) + 1:02d}:00', v[0], r2(v[1]), r2(v[1] / v[0]), v[1] / CA) for h, v in sorted(ph.items())],
        [None, '0', EUR, EUR, PCT], [16, 9, 12, 13, 11], total=('Total', N, CA, r2(CA / N), 1), premiere=False)

# 6 · Par produit
pp = defaultdict(lambda: [0, 0.0, 0.0, 0.0])
meta = {p[2]: p for p in PRODUITS}
for l in lignes:
    x = pp[l['nom']]; x[0] += l['q']; x[1] += l['ttc']; x[2] += l['ht']; x[3] += l['cout']
rows = []
for nom, (q, ttc, ht, cout) in sorted(pp.items(), key=lambda x: (meta[x[0]][0], meta[x[0]][1], -x[1][1])):
    rows.append((meta[nom][0], meta[nom][1], nom, q, r2(ttc), r2(ht), r2(cout), r2(ht - cout), cout / ht if ht else None, ttc / CA))
cout_t = r2(sum(r[6] for r in rows))
feuille('Par produit', ['Famille', 'Catégorie', 'Produit', 'Quantité', 'CA TTC', 'CA HT', 'Coût matière', 'Marge brute', 'Food cost', 'Part du CA'],
        rows, [None, None, None, '0', EUR, EUR, EUR, EUR, PCT, PCT], [13, 24, 26, 9, 11, 11, 12, 12, 10, 10],
        total=('Total', None, None, arts, CA, HT, cout_t, r2(HT - cout_t), cout_t / HT, 1),
        note='Coût matière : le coût de la recette dans TF Buddy. Food cost = coût matière ÷ CA HT.', premiere=False)

# 7 · Par client
pc = defaultdict(lambda: [0, 0.0, ''])
for t in tickets:
    k = t['client'] or (None, 'Comptoir (client non reconnu)', 'Comptoir')
    x = pc[k]; x[0] += 1; x[1] += t['ttc']; x[2] = max(x[2], t['heure'])
rows = [(k[1], k[0], k[2], v[0], r2(v[1]), r2(v[1] / v[0]), v[2]) for k, v in sorted(pc.items(), key=lambda x: ({'Entreprise': 0, 'Particulier': 1, 'Comptoir': 2}[x[0][2]], -x[1][1]))]
feuille('Par client', ['Client', 'N° client', 'Type', 'Tickets', 'CA TTC', 'Panier moyen', 'Dernier passage'],
        rows, [None, None, None, '0', EUR, EUR, None], [30, 10, 12, 9, 12, 13, 15], total=('Total', None, None, N, CA, r2(CA / N), None),
        note='Les entreprises (clients pro) d’abord, puis les particuliers reconnus par la caisse, puis le comptoir.', premiere=False)

# 8 · Mouvements de caisse
pm = defaultdict(lambda: [0, 0.0])
for t in tickets:
    pm[t['pay']][0] += 1; pm[t['pay']][1] += t['ttc']
ws = feuille('Mouvements de caisse', ['Moyen de paiement', 'Tickets', 'Montant', 'Part'],
             [(k, v[0], r2(v[1]), v[1] / CA) for k, v in sorted(pm.items(), key=lambda x: -x[1][1])],
             [None, '0', EUR, PCT], [24, 12, 22, 14, 14], total=('Total encaissé et différé', N, CA, 1),
             note='Les encaissements du jour par moyen de paiement (flux de caisse de TF Buddy).', premiere=False)
ws.append([])
ws.append(['Corrections de vente'])
ws.cell(ws.max_row, 1).font = BORD
ws.append(['Heure', 'N° ticket', 'Motif', 'Remboursé en', 'Montant'])
for c in ws[ws.max_row]:
    c.font, c.fill, c.border = GRAS, ENTETE, FILET
for c in CORRECTIONS:
    ws.append(list(c)); ws.cell(ws.max_row, 5).number_format = EUR
ws.append([])
ws.append(['Retraits et versements d’espèces : TF Buddy ne les rend pas en lecture, ils ne sont pas dans ce fichier.'])
ws.cell(ws.max_row, 1).font = GRIS
ws.merge_cells(start_row=ws.max_row, start_column=1, end_row=ws.max_row, end_column=5)

nom = f'Ventes-Gosselies-{JOUR}.xlsx'
wb.save(ICI / nom)
(ICI / 'resume.json').write_text(json.dumps({
    'fichier': nom, 'ca': CA, 'ht': HT, 'tickets': N, 'panier': r2(CA / N), 'caJ7': CA_J7, 'evolution': round(CA / CA_J7 - 1, 4),
    'articles': arts, 'lignes': len(lignes), 'meilleureVendeuse': max(pv.items(), key=lambda x: x[1]['ttc'])[0],
    'heureForte': max(ph.items(), key=lambda x: x[1][1])[0], 'taille_ko': round((ICI / nom).stat().st_size / 1024),
}, ensure_ascii=False, indent=2))
print('✓', nom, N, 'tickets', CA, '€')
