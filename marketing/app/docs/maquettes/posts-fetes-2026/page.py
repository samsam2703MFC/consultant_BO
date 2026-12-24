#!/usr/bin/env python3
"""La page de relecture des posts : python3 page.py <dossier de sortie> (écrit index.html ; les images sont dans img/)."""
import json, sys
d = json.load(open('plan.json'))
D = {'langues': [{'id': 'fr', 'nom': 'Français', 'pour': 'Corbais, Gosselies et Sombreffe'}, {'id': 'nl', 'nom': 'Nederlands', 'pour': 'Halle'}],
     'posts': [{k: p[k] for k in ('id', 'serie', 'jour', 'heure', 'textes')} for p in d['posts']]}
H = open('page.html').read()
open(sys.argv[1] + '/index.html', 'w').write(H.replace('/*DONNEES*/null', json.dumps(D, ensure_ascii=False).replace('<', '\\u003c')))
