#!/usr/bin/env python3
"""Recopie le module Scouting du BO consultant (consultant_BO) dans le CRM.

Client, oct. 2026 : « copie tout le module scouting dans le CRM, il restera là
pour toujours ». Copie FIDÈLE ; seules les adaptations au CRM sont faites ici
(serveur : base, réglages, journal, CA du réseau par le Cockpit — voir
lib/scouting/socle.php, écrit à la main ; écran : API, Leaflet, grille de
population, neutres du style A). Relancer = réécrire les fichiers copiés :
lib/scouting/{osm,google_api,dossier,pdf,routes}.php et
web/src/scouting/{scouting.js,scouting-tpl.js,scouting-bo.css}.

Usage : python3 tools/scouting-recopie.py /chemin/vers/consultant_bo
"""
import os, re, shutil, sys
BO_RACINE = sys.argv[1] if len(sys.argv) > 1 else '../consultant_bo'
DEPOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))

# ---- serveur ----
import re, sys
BO = BO_RACINE + '/src/'
OUT = DEPOT + '/app/crm/api/lib/scouting/'
ENTETE = """<?php
declare(strict_types=1);

/*
 * Scouting — recopié du BO consultant (consultant_BO, octobre 2026) : le CRM
 * en garde SA copie, pour toujours (client : « copie tout le module scouting
 * dans le CRM, il restera là pour toujours »). Même code, mêmes tables
 * (ceo_scouting_*, base commune) ; adaptations au CRM dans socle.php.
 */
"""

def lire(f): return open(BO + f, encoding='utf-8').read()

def fonctions(src, noms):
    L = src.split('\n'); out = []; i = 0
    while i < len(L):
        m = re.match(r'^function (\w+)\b', L[i])
        if m and re.fullmatch(noms, m.group(1)):
            j = i
            while j > 0 and (L[j-1].startswith(' *') or L[j-1].startswith('/**') or L[j-1].startswith('//') or L[j-1].startswith(' */')):
                j -= 1
            k = i
            while L[k] != '}': k += 1
            out.append('\n'.join(L[j:k+1])); i = k
        i += 1
    return out

def adapter(code):
    code = re.sub(r'(?<![\w>$:])setting\(', 'sc_reglage(', code)
    return code

def corps(f):
    s = lire(f)
    s = re.sub(r'^<\?php\s*\ndeclare\(strict_types=1\);\s*\n', '', s)
    return s

# 1. ScoutingOsm, tel quel
open(OUT + 'osm.php', 'w').write(ENTETE + adapter(corps('scouting_osm.php')))

# 2. GoogleApi : la clé du CRM d'abord, puis celle du BO
g = corps('google_api.php')
g = g.replace("""        $s = setting('google');
        if (!is_array($s)) { $s = []; }
        $cle = trim((string) ($s['cle'] ?? ''));
        if ($cle === '') { $cle = (string) (Db::config()['googleApiKey'] ?? ''); }""",
"""        // CRM : sa propre clé (Paramètres → Intégrations → Scouting), sinon
        // celle du connecteur Google du BO consultant (même base), sinon
        // celle de l'environnement.
        $s = sc_reglage('google');
        if (!is_array($s)) { $s = []; }
        $cle = trim((string) (setting('scouting_google_key') ?? ''));
        if ($cle === '') { $cle = trim((string) ($s['cle'] ?? '')); }""")
assert "scouting_google_key" in g
open(OUT + 'google_api.php', 'w').write(ENTETE + g)

# 3. Dossier PDF (zone, plan d'expansion)
d = adapter(corps('scouting_dossier.php'))
open(OUT + 'dossier.php', 'w').write(ENTETE + d)

# 4. Rendu PDF (wkhtmltopdf, puis Chromium) — les fonctions du BO, telles quelles
r = lire('rapports.php')
pdf = fonctions(r, r'rapPdfRendu|rapNettoyer|rapPdfHtml|rapPdfPiedHtml|rapLogoDataUri')
assert len(pdf) == 5, len(pdf)
p = '\n\n'.join(pdf)
p = p.replace("$chemin = __DIR__ . '/../public/assets/img/logo.png';\n    $uri = is_file($chemin) ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($chemin)) : '';",
"""$uri = '';
    // le logo du CRM : la page publiée, sinon les sources de l'écran
    foreach ([__DIR__ . '/../../../public/img/logo.png', __DIR__ . '/../../public/img/logo.png', __DIR__ . '/../../../web/public/img/logo.png'] as $chemin) {
        if (is_file($chemin)) { $uri = 'data:image/png;base64,' . base64_encode((string) file_get_contents($chemin)); break; }
    }""")
assert 'logo du CRM' in p
open(OUT + 'pdf.php', 'w').write(ENTETE + adapter(p) + '\n')

# 5. Routes : lectures et écritures du BO
e = lire('endpoints.php'); w = lire('writes.php')
ep = fonctions(e, r'ep_scouting(_etude|_demarchage|_tile)?|scoutingReferences')
wr = fonctions(w, r'wr_scouting\w*|scoutingZoneJson|scoutingTerrainJson')
noms = [re.search(r'^function (\w+)', x, re.M).group(1) for x in ep + wr]
print(noms)
types = re.search(r"^const SCOUTING_TYPES = .*;$", w, re.M).group(0)
routes = '\n\n'.join(ep + wr)
open(OUT + 'routes.php', 'w').write(ENTETE + types + '\n\n' + adapter(routes) + '\n')
print('ok')

# ---- écran ----
BO = BO_RACINE + '/public/assets/'
OUT = DEPOT + '/app/crm/web/src/scouting/'
ENTETE = ('/* Scouting — recopié du BO consultant (consultant_BO, octobre 2026) : le CRM en\n'
          ' * garde SA copie, pour toujours. Seules différences : l\'API (celle du CRM),\n'
          ' * Leaflet (celui du CRM), la grille de population (public/geo) et les neutres\n'
          ' * froids du style A — voir tools/scouting-recopie.py. */\n')
# style A : plus de beiges (CLAUDE.md), graisses 400 · 500 · 600
NEUTRES = {'#7a736a': '#86868B', '#7A736A': '#86868B', '#221E1A': '#1D1D1F', '#221e1a': '#1D1D1F', '#222222': '#1D1D1F',
           '#e6e0d8': '#E5E5EA', '#E6E0D8': '#E5E5EA', '#fbf9f5': '#FBFBFD', '#FBF9F5': '#FBFBFD', '#EAE3D8': '#E5E5EA', '#eae3d8': '#E5E5EA',
           '#EDE7DE': '#F2F2F7', '#ede7de': '#F2F2F7', '#f1ede6': '#F2F2F7', '#F1EDE6': '#F2F2F7', '#d8d0c4': '#D1D1D6', '#D8D0C4': '#D1D1D6',
           '#EEE9E1': '#F2F2F7', '#eee9e1': '#F2F2F7', '#F7F3EC': '#F8F8FA', '#f4efe8': '#F2F2F7', '#DED6C9': '#E5E5EA', '#8b8177': '#86868B',
           'rgba(34,28,24,': 'rgba(0,0,0,', 'rgba(34,34,34,': 'rgba(60,60,67,'}
def neutres(s):
    for a, b in NEUTRES.items(): s = s.replace(a, b)
    s = re.sub(r'font: ?(700|800|900) ', 'font: 600 ', s)
    s = re.sub(r'font-weight: ?(700|800|900)\b', 'font-weight:600', s)
    return s

js = open(BO + 'js/scouting.js', encoding='utf-8').read()
def remplacer(s, a, b):
    assert a in s, a
    return s.replace(a, b)
js = remplacer(js, "import { API_BASE } from './api.js';",
    "// l'API du CRM (même règle que api.ts : VITE_API_BASE, sinon ./api)\n"
    "const API_BASE = (import.meta.env.VITE_API_BASE || './api').replace(/\\/$/, '');")
js = remplacer(js, "useApi(){ return !!(this.app && this.app.source === 'api'); }", "useApi(){ return true; }   // le CRM a toujours son API")
js = remplacer(js, "goParams(){ if (this.app && typeof this.app.setState === 'function') this.app.setState({ screen: 'parametres', gq: '' }); }",
    "goParams(){ if (this.app && typeof this.app.allerReglages === 'function') this.app.allerReglages(); }   // CRM : Paramètres → Intégrations")
js = remplacer(js, "const GRID_URL = 'assets/data/population_grid_2021.json';", "const GRID_URL = 'geo/population_grid_2021.json';")
open(OUT + 'scouting.js', 'w').write(ENTETE + neutres(js))

tpl = open(BO + 'js/scouting-tpl.js', encoding='utf-8').read()
open(OUT + 'scouting-tpl.js', 'w').write(ENTETE + neutres(tpl))

css = open(BO + 'css/app.css', encoding='utf-8').read().split('\n')
# les blocs du scouting dans app.css du BO : son en-tête (carte, info-bulles) et
# de « Scouting · assistant » jusqu'au bloc suivant qui n'est plus le sien
deb1 = next(i for i, l in enumerate(css) if 'Scouting commercial' in l)
fin1 = next(i for i in range(deb1 + 1, len(css)) if css[i].startswith('/* --- ') and 'couting' not in css[i])
deb2 = next(i for i, l in enumerate(css) if l.startswith('/* --- Scouting · assistant'))
fin2 = next(i for i in range(deb2 + 1, len(css)) if css[i].startswith('/* --- ') and 'couting' not in css[i])
hv = [l for l in css if l.startswith('.hv-bg:hover') or l.startswith('.hv-line:hover') or l.startswith('.hv-fade:hover')]
bloc = '\n'.join(hv + [''] + css[deb1:fin1] + css[deb2:fin2])
bloc = bloc.replace('border-radius: 999px', 'border-radius: 6px').replace('border-radius:999px', 'border-radius:6px')
open(OUT + 'scouting-bo.css', 'w').write('/* Recopié du BO consultant (app.css, bloc Scouting) — neutres du style A. */\n' + neutres(bloc) + '\n')
shutil.copy(BO + 'data/population_grid_2021.json', DEPOT + '/app/crm/web/public/geo/population_grid_2021.json')
print('ok', deb1, fin1, deb2, fin2)
