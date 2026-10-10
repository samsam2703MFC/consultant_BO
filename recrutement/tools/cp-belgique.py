#!/usr/bin/env python3
"""
Codes postaux belges → app/crm/web/src/cpBelgique.data.ts

Source : la liste officielle de bpost (« Localités par code postal »,
https://www.bpost.be/fr/outil-de-validation-de-codes-postaux → fichier .xls) :
code postal, localité, sous-commune, commune principale, province.

    pip install xlrd
    python3 tools/cp-belgique.py zipcodes_num_fr_2025.xls > app/crm/web/src/cpBelgique.data.ts

À relancer quand bpost publie une nouvelle liste (fusions de communes :
2025 a fait passer Zwijndrecht en Flandre-Orientale — une règle par
tranches de codes postaux se serait trompée).
"""
import json
import sys
import xlrd

PROVINCES = {
    'BRUXELLES': 'Bruxelles-Capitale', 'BRABANT WALLON': 'Brabant wallon', 'BRABANT FLAMAND': 'Brabant flamand',
    'ANVERS': 'Anvers', 'LIMBOURG': 'Limbourg', 'FLANDRE-ORIENTALE': 'Flandre-Orientale',
    'FLANDRE-OCCIDENTALE': 'Flandre-Occidentale', 'HAINAUT': 'Hainaut', 'LIEGE': 'Liège',
    'NAMUR': 'Namur', 'LUXEMBOURG': 'Luxembourg',
}
ORDRE = list(PROVINCES.values())

# La liste « fr » de bpost nomme les communes bruxelloises en néerlandais :
# l'équipe travaille en français.
BRUXELLES = {
    'Brussel': 'Bruxelles', 'Laken': 'Laeken', 'Schaarbeek': 'Schaerbeek', 'Elsene': 'Ixelles',
    'Sint-Gillis': 'Saint-Gilles', 'Sint-Jans-Molenbeek': 'Molenbeek-Saint-Jean',
    'Sint-Agatha-Berchem': 'Berchem-Sainte-Agathe', 'Sint-Pieters-Woluwe': 'Woluwe-Saint-Pierre',
    'Oudergem': 'Auderghem', 'Watermaal-Bosvoorde': 'Watermael-Boitsfort', 'Ukkel': 'Uccle',
    'Vorst': 'Forest', 'Sint-Lambrechts-Woluwe': 'Woluwe-Saint-Lambert',
    'Sint-Joost-ten-Node': 'Saint-Josse-ten-Noode',
}

# Communes de Wallonie (à facilités, ou de la Communauté germanophone) que
# cette liste nomme en néerlandais ou en allemand : leur nom français, celui
# de l'ancienne liste « fr » de bpost.
WALLONIE_FR = {
    'Moeskroen': 'Mouscron', 'Dottenijs': 'Dottignies', 'Komen': 'Comines', 'Komen-Waasten': 'Comines-Warneton',
    'Neerwaasten': 'Bas-Warneton', 'Waasten': 'Warneton', 'Edingen': 'Enghien', 'Lettelingen': 'Petit-Enghien',
    'Mark': 'Marcq', 'Vloesberg': 'Flobecq', 'Weismes': 'Waimes', 'Kelmis': 'La Calamine', 'Büllingen': 'Bullange',
    'Amel': 'Amblève', 'Sankt-Vith': 'Saint-Vith',
}
WALLONIE = {'Brabant wallon', 'Hainaut', 'Liège', 'Namur', 'Luxembourg'}

# Communes principales sans localité du même nom (fusions) : bpost ne les
# donne qu'en majuscules. Graphie officielle, relue.
COMMUNES = {
    'NAZARETH-DE PINTE': 'Nazareth-De Pinte', "MONT-DE-L'ENCLUS": "Mont-de-l'Enclus",
    'FRASNES-LEZ-ANVAING': 'Frasnes-lez-Anvaing', 'OTTIGNIES-LOUVAIN-LA-NEUVE': 'Ottignies-Louvain-la-Neuve',
    'LA BRUYÈRE': 'La Bruyère', 'LES BONS VILLERS': 'Les Bons Villers',
}
PETITS = {'la', 'le', 'les', 'lez', 'de', 'du', 'des', 'sur', 'sous', 'en', 'aux', 'ten', 'op', 'aan', 'bij'}


def cp1252(t):
    """xlrd lit certains caractères Windows-1252 comme des contrôles (« Petit-R\\x9culx ») : œ."""
    return ''.join(c.encode('latin-1').decode('cp1252') if '\x80' <= c <= '\x9f' else c for c in str(t))


def casse(nom):
    """MAJUSCULES de bpost → « Aiseau-Presles », « Puurs-Sint-Amands »."""
    if nom in COMMUNES:
        return COMMUNES[nom]
    out, debut = [], True
    for i, mot in enumerate(nom.lower().split('-')):
        parts = []
        for j, m in enumerate(mot.split(' ')):
            premier = i == 0 and j == 0
            parts.append(m if (m in PETITS and not premier) else m[:1].upper() + m[1:])
        out.append(' '.join(parts))
    return '-'.join(out)


def main(chemin):
    sh = xlrd.open_workbook(chemin).sheet_by_index(0)
    entete = [str(v).strip() for v in sh.row_values(0)]
    assert entete[:5] == ['Code postal', 'Localité', 'Sous-commune', 'Commune principale', 'Province'], entete
    par_cp = {}
    propre = {}   # COMMUNE → graphie d'une localité « Non » du même nom
    lignes = []
    for r in range(1, sh.nrows):
        cp, loc, sous, princ, prov = sh.row_values(r)[:5]
        prov = str(prov).strip()
        if not prov:   # institutions, codes spéciaux (Sinterklaas…) : pas un lieu de vie
            continue
        cp = '%04d' % int(cp)
        prov = PROVINCES[prov]
        loc, princ = cp1252(loc).strip(), cp1252(princ).strip()
        loc = BRUXELLES.get(loc, loc)
        if prov in WALLONIE:
            loc = WALLONIE_FR.get(loc, loc)
        lignes.append((cp, loc, sous.strip(), princ, prov))
        if sous.strip() == 'Non':
            propre[princ] = loc
    for cp, loc, sous, princ, prov in lignes:
        e = par_cp.setdefault(cp, {'prov': prov, 'commune': propre.get(princ) or casse(princ), 'locs': []})
        assert e['prov'] == prov, (cp, prov)
        if loc not in e['locs']:
            e['locs'].append(loc)
    morceaux = []
    for cp in sorted(par_cp):
        e = par_cp[cp]
        for t in [e['commune'], *e['locs']]:
            assert not any(c in t for c in '|;,'), t
        locs = '' if e['locs'] == [e['commune']] else ','.join(e['locs'])
        morceaux.append('|'.join([cp, str(ORDRE.index(e['prov'])), e['commune']] + ([locs] if locs else [])))
    print('// GÉNÉRÉ par tools/cp-belgique.py depuis la liste des codes postaux de bpost —')
    print('// ne pas modifier à la main : relancer le script sur la nouvelle liste.')
    print('// Format : « cp|province|commune principale[|localités séparées par des virgules] »')
    print('// (localités omises quand la seule est la commune elle-même).')
    print('export const PROVINCES_BE = ' + json.dumps(ORDRE, ensure_ascii=False))
    print('export const CP_BE = ' + json.dumps(';'.join(morceaux), ensure_ascii=False))


if __name__ == '__main__':
    main(sys.argv[1])
