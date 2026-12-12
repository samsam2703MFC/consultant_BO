#!/usr/bin/env python3
"""Maquettes « Manuel opératoire » dans le CRM : trois propositions (A, B, C).

Chaque planche = l'écran d'édition du CRM (gauche) + la tablette du magasin (droite).
Contenu : les procédures réelles du panel TF Buddy (Nettoyage quotidien magasin, Encodage
commande simple, Recuisson…), les routines AC-01/02/03 et les formations FO du référentiel
v25 (champ « procedure » = « MO §… »). Aucun nom de personne : des rôles.
"""
import os

import shutil

ICI = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(ICI, 'a')
WEB = os.path.join(ICI, '..', '..', '..', 'app', 'crm', 'web')
# Polices, logo et photos du dépôt, recopiés à côté des pages (le dossier a/ n'est pas versionné).
os.makedirs(OUT, exist_ok=True)
for f in ('src/fonts/Inter-latin.woff2', 'src/fonts/Gotham_Light.otf', 'src/fonts/Gotham_Medium.otf', 'public/img/logo.png',
          'public/img/agences/croissant.jpg', 'public/img/agences/bread-1.jpg', 'public/img/agences/cake.jpg', 'public/img/agences/sandwiches.jpg'):
    shutil.copy(os.path.join(WEB, f), OUT)
shutil.copy(os.path.join(ICI, 'maquette.css'), OUT)

# --------------------------------------------------------------------------- icônes
def ic(d, cls='ico'):
    return f'<svg class="{cls}" viewBox="0 0 24 24">{d}</svg>'

I_LIVRE = '<path d="M4 4.5A1.5 1.5 0 0 1 5.5 3H19v15H5.5A1.5 1.5 0 0 0 4 19.5z"/><path d="M4 19.5A1.5 1.5 0 0 0 5.5 21H19v-3"/><path d="M8 7h7M8 10.5h5"/>'
I_TAB = '<rect x="4" y="2.5" width="16" height="19" rx="2.5"/><path d="M10.5 18h3"/>'
I_RECR = '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.4-5.5 6.5-5.5s5.7 1.9 6.5 5.5"/>'
I_PARAM = '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>'
I_AIDE = '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 0 1 4.9.7c0 1.7-2.4 2-2.4 3.6"/><path d="M12 17h.01"/>'
I_CHERCHE = '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>'
I_ALERTE = '<path d="M12 3 2 20h20z"/><path d="M12 10v4M12 17h.01"/>'
I_HORL = '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'
I_CHAP = '<path d="M3 9l9-5 9 5-9 5z"/><path d="M7 11v5c1.5 1.3 3.2 2 5 2s3.5-.7 5-2v-5"/>'
I_PHOTO = '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="12" cy="12" r="3.5"/><path d="M8 5l1.5-2h5L16 5"/>'
I_VIDEO = '<rect x="3" y="5" width="13" height="14" rx="2"/><path d="m16 10 5-3v10l-5-3"/>'
I_OK = '<path d="m5 12.5 4.5 4.5L19 7.5"/>'
I_GAUCHE = '<path d="m15 18-6-6 6-6"/>'
I_DROITE = '<path d="m9 18 6-6-6-6"/>'
I_POIGNEE = '<circle cx="9" cy="6" r="1"/><circle cx="15" cy="6" r="1"/><circle cx="9" cy="12" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="9" cy="18" r="1"/><circle cx="15" cy="18" r="1"/>'
I_PLUS = '<path d="M12 5v14M5 12h14"/>'
I_OEIL = '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>'
I_SYNC = '<path d="M20 11a8 8 0 0 0-14.3-4.9L4 8"/><path d="M4 4v4h4"/><path d="M4 13a8 8 0 0 0 14.3 4.9L20 16"/><path d="M20 20v-4h-4"/>'

# --------------------------------------------------------------------------- données (réelles)
PARTIES = [('Pré-ouverture', 6), ('Ouverture', 5), ('Opérationnel', 24), ('Formation continue', 7)]

SOMMAIRE = [
    ('Ouverture & fermeture', [
        ('AC-01', 'Ouverture du magasin', 'maj'),
        ('AC-02', 'Fermeture du magasin', 'pub'),
        ('AC-03', 'Sécurisation finale', 'brou'),
    ]),
    ('Expérience client', [
        ('SOP-11', 'Accueil & service, charte < 3 s', 'pub'),
        ('SOP-12', 'Encodage commande simple', 'pub'),
        ('SOP-13', 'Réclamation d’un client', 'brou'),
    ]),
    ('Production & cuissons', [
        ('SOP-21', 'Recuisson', 'pub'),
        ('SOP-22', 'Réception ProdAtelier', 'pub'),
    ]),
    ('Hygiène & conformité', [
        ('SOP-31', 'Nettoyage quotidien magasin', 'pub'),
        ('SOP-32', 'Relevé des températures', 'pub'),
        ('SOP-33', 'Allergènes : répondre au client', 'pub'),
    ]),
    ('Caisse', [
        ('SOP-41', 'Clôture de caisse journalière', 'pub'),
    ]),
]
ETAT = {'pub': ('pub', 'Publié'), 'brou': ('brou', 'Brouillon'), 'maj': ('maj', 'Modifié')}

# AC-01 : « équipements, HACCP matinale, vitrine, propreté, briefing 5 min » (référentiel v25).
ETAPES = [
    ('Désactiver l’alarme, allumer l’éclairage puis les équipements dans l’ordre : fours, vitrines froides, machine à café.', None, '3 min', None),
    ('Relever la température de chaque frigo et vitrine froide sur la fiche HACCP du matin.', 'Au-dessus de 4 °C : retirer les produits et prévenir le responsable.', '3 min', 'FO-02'),
    ('Mettre en place la vitrine selon le plan du jour : FIFO, étiquettes prix et allergènes.', None, '6 min', 'FO-20'),
    ('Recuire les viennoiseries du matin selon la fiche technique (procédure Recuisson).', None, '8 min', None),
    ('Contrôler la propreté du magasin : 0 trace, 0 poussière, 0 odeur.', None, '2 min', None),
    ('Ouvrir la caisse et compter le fond de caisse.', 'Écart constaté : le noter avant la première vente.', '2 min', 'FO-14'),
    ('Briefing de 5 minutes avec l’équipe : objectif du jour, produit à mettre en avant.', None, '5 min', 'FO-01'),
]
FO = {
    'FO-01': ('Formation Vendeur', 'MO §7.5 · 5 évaluations'),
    'FO-02': ('HACCP & Hygiène', 'MO §2.4 · obligatoire, annuelle'),
    'FO-20': ('Vitrine & merchandising visuel', 'MO §3.11 · trimestrielle'),
    'FO-14': ('Encaissement & gestion caisse', 'MO §7.8 · semestrielle'),
    'FO-19': ('Upselling / cross-selling', 'MO §7.12 · semestrielle'),
}

# --------------------------------------------------------------------------- morceaux communs
def rail(entrees_expl):
    g = lambda t, b=None: f'<div class="nav-g">{t}{f"<span class=b>{b}</span>" if b else ""}<span class="f">▸</span></div>'
    exp = ''.join(entrees_expl)
    return f'''<aside class="nav">
  <img class="nav-logo" src="logo.png" alt="">
  <div class="nav-sous">Recrutement & Développement</div>
  <div class="nav-cherche">Rechercher…</div>
  {g('Recrutement', 12)}{g('Développement')}{g('Légal', 1)}{g('Suivi candidat franchisé', 3)}
  <div class="nav-g">Exploitation<span class="f">▾</span></div>
  {exp}
  <div class="nav-sep"></div>
  <div class="nav-it">{ic(I_PARAM)}Paramètres</div>
  <div class="nav-it">{ic(I_AIDE)}Aide</div>
  <div class="nav-pied"><i>CO</i>Compte consultant</div>
</aside>'''

def it(icone, label, on=False, extra='', sub=False):
    cls = 'nav-it' + (' on' if on else '') + (' sub' if sub else '')
    i = '' if sub else ic(icone)
    return f'<div class="{cls}">{i}<span>{label}</span>{extra}</div>'

def fenetre(url, rail_html, main_html):
    return f'''<div><div class="cadre-l">CRM · édition (bureau)</div>
<div class="fen"><div class="fen-barre"><i></i><i></i><i></i><span>crm / #/manuel-operatoire/{url}</span></div>
<div class="fen-corps">{rail_html}<div class="main">{main_html}</div></div></div></div>'''

def tablette(contenu, heure='06:41'):
    return f'''<div><div class="cadre-l">Tablette du magasin · app « Manuel » (PIN du magasin)</div>
<div class="tab"><div class="ecran"><div class="statut"><span>{heure}</span><span>L’Atelier By · tablette du magasin</span><span>100 %</span></div>{contenu}</div></div></div>'''

def planche(lettre, titre, phrase, points, gauche, droite):
    pts = ''.join(f'<div class="ph-pt"><b>{t}</b>{x}</div>' for t, x in points)
    return f'''<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Manuel opératoire · {lettre}</title>
<link rel="stylesheet" href="maquette.css"></head><body><div class="planche">
<div class="ph"><div class="ph-lettre">{lettre}</div><div class="ph-t"><h1>{titre}</h1><p>{phrase}</p></div><div class="ph-pts">{pts}</div></div>
<div class="duo">{gauche}{droite}</div></div></body></html>'''

def puces_parties(on='Opérationnel'):
    return '<div class="puces">' + ''.join(
        f'<span class="puce{" on" if p == on else ""}">{p}<em>{n}</em></span>' for p, n in PARTIES) + '</div>'

def sommaire_crm(sel='AC-01', large=True):
    h = []
    for chap, procs in SOMMAIRE:
        h.append(f'<div style="font-size:10.5px;font-weight:600;letter-spacing:.12em;text-transform:uppercase;color:#86868B;padding:12px 8px 5px">{chap}</div>')
        for code, t, e in procs:
            k, l = ETAT[e]
            fond = 'background:#EDEDF2;' if code == sel else ''
            badge = f'<span class="bdg {k}" style="width:70px">{l}</span>' if large else ''
            h.append(f'<div style="display:flex;align-items:center;gap:8px;padding:7px 8px;border-radius:8px;{fond}">'
                     f'<span class="code" style="width:50px;flex:0 0 50px">{code}</span>'
                     f'<span style="flex:1 1 auto;font-size:13px;font-weight:{600 if code == sel else 500};white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{t}</span>{badge}</div>')
    return ''.join(h)

def fo_crm(code, etape=None):
    t, s = FO[code]
    et = f'étape {etape}' if etape else 'toute la procédure'
    return (f'<div style="display:flex;align-items:center;gap:8px;padding:8px 10px;border-top:1px solid #F0F0F3">'
            f'<span class="bdg fo" style="width:52px">{code}</span>'
            f'<span style="flex:1 1 auto;min-width:0"><span style="display:block;font-size:12.5px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{t}</span>'
            f'<span style="display:block;font-size:11px;color:#86868B;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{s.split(" · ")[0]} · {et}</span></span>'
            f'<span style="font-size:12px;color:#8D1D2C;font-weight:500;white-space:nowrap;flex:0 0 auto">Guide ›</span></div>')

def fo_tab(code, sous=None, court=False):
    t, s = FO[code]
    return (f'<div class="fo-c"><span class="n">{code}</span><span class="t">{t}<small>{sous or s}</small></span>'
            f'<span class="go">{"Guide ›" if court else "Guide de formation ›"}</span></div>')

# =========================================================================== A · Classeur
def maquette_a():
    etapes = []
    for i, (txt, crit, duree, fo) in enumerate(ETAPES, 1):
        crit_h = f'<span style="display:block;margin-top:3px;font-size:12px;color:#A0610A">⚠ {crit}</span>' if crit else ''
        photo = f'<span style="color:#86868B;display:inline-flex;vertical-align:-4px;margin-left:6px">{ic(I_PHOTO)}</span>' if i in (3, 4) else ''
        fo_b = f'<span class="bdg fo" style="width:52px">{fo}</span>' if fo else '<span style="width:52px;flex:0 0 52px"></span>'
        etapes.append(f'<div style="display:flex;align-items:flex-start;gap:10px;padding:8px 10px;border-top:1px solid #F0F0F3">'
                      f'<span style="color:#C7C7CC;padding-top:2px">{ic(I_POIGNEE)}</span>'
                      f'<span style="width:22px;height:22px;flex:0 0 22px;border-radius:50%;background:#F2F2F7;font-size:11.5px;font-weight:600;display:flex;align-items:center;justify-content:center">{i}</span>'
                      f'<span style="flex:1 1 auto;font-size:13px;line-height:1.4">{txt}<span style="color:#86868B"> · {duree}</span>{photo}{crit_h}</span>{fo_b}</div>')
    champs = ''.join(f'<div><div class="lbl">{l}</div><div class="champ">{v}</div></div>' for l, v in [
        ('Partie', 'Opérationnel ▾'), ('Chapitre', 'Ouverture & fermeture ▾'), ('Qui', 'Vendeur d’ouverture, responsable'),
        ('Quand', 'Chaque jour, 06:30'), ('Durée', '25 min')])
    main = f'''
<div class="mtete"><h2>Manuel opératoire</h2><span style="width:14px"></span>{puces_parties()}<span class="sp"></span>
  <span class="bt">{ic(I_SYNC)}TF Buddy · 7 procédures</span><span class="bt p">{ic(I_PLUS)}Nouvelle procédure</span></div>
<div style="display:flex;flex:1 1 auto;min-height:0;border-top:1px solid #E5E5EA">
  <div style="width:310px;flex:0 0 310px;border-right:1px solid #E5E5EA;padding:12px 12px;overflow:hidden">
    <div class="champ" style="color:#98989D;margin-bottom:4px">Chercher une procédure…</div>
    {sommaire_crm()}
  </div>
  <div style="flex:1 1 auto;min-width:0;padding:18px 22px;overflow:hidden">
    <div style="display:flex;align-items:center;gap:10px">
      <span class="bdg ac" style="width:56px;height:24px;font-size:12px">AC-01</span>
      <span style="font-size:22px;font-weight:600;letter-spacing:-.01em">Ouverture du magasin</span>
      <span class="bdg maj" style="width:70px">Modifié</span>
      <span class="sp" style="flex:1"></span>
      <span class="bt">{ic(I_OEIL)}Aperçu tablette</span><span class="bt p">Publier la v4</span>
    </div>
    <div style="display:grid;grid-template-columns:140px 190px 1fr 170px 80px;gap:10px;margin:16px 0 14px">{champs}</div>
    <div style="display:flex;gap:18px;align-items:flex-start">
      <div style="flex:1 1 auto;min-width:0">
        <div class="lbl">Objectif</div>
        <div class="champ" style="line-height:1.45;margin-bottom:12px">Un magasin prêt, propre et sûr à l’heure d’ouverture : équipements en marche, températures relevées, vitrine en place, équipe briefée.</div>
        <div class="carte">
          <div style="display:flex;align-items:center;padding:10px 12px"><span class="sec-t" style="margin:0">Étapes · 7</span><span style="flex:1"></span>
            <span class="bt s">{ic(I_PHOTO)}Photo</span>&nbsp;<span class="bt s">{ic(I_VIDEO)}Vidéo</span>&nbsp;<span class="bt s">{ic(I_PLUS)}Étape</span></div>
          {''.join(etapes)}
        </div>
      </div>
      <div style="width:300px;flex:0 0 300px;display:flex;flex-direction:column;gap:12px">
        <div class="carte"><div style="padding:10px 12px 6px" class="sec-t">Formations liées · guide</div>
          {fo_crm('FO-01')}{fo_crm('FO-02', 2)}{fo_crm('FO-20', 3)}{fo_crm('FO-14', 6)}
          <div style="padding:8px 10px;border-top:1px solid #F0F0F3;font-size:12.5px;color:#8D1D2C;font-weight:500">＋ Lier une formation</div></div>
        <div class="carte" style="padding:10px 12px"><div class="sec-t">Compétence évaluée (TF Buddy)</div>
          <div style="display:flex;gap:8px;align-items:center;font-size:12.5px"><span class="bdg ac" style="padding:0 8px">C-PLAN.Ouverture</span>Ouvrir le magasin</div></div>
        <div class="carte" style="padding:10px 12px"><div class="sec-t">Diffusion</div>
          <div style="font-size:12.5px;line-height:1.6;color:#3A3A3C">4 tablettes de magasin · v3 lue partout<br><span style="color:#86868B">Dernière publication : 28/10/2026</span></div></div>
      </div>
    </div>
  </div>
</div>'''
    gauche = fenetre('operationnel/AC-01', rail([it(I_LIVRE, 'Manuel opératoire', True), it(I_TAB, 'Tablettes', extra='<span class="bdg brou" style="margin-left:auto;height:18px">4</span>')]), main)

    # --- tablette : sommaire + page
    som = []
    for chap, procs in SOMMAIRE[:4]:
        som.append(f'<div style="font-size:11.5px;letter-spacing:.14em;text-transform:uppercase;color:#8A847C;padding:16px 14px 6px;font-weight:500">{chap}</div>')
        for code, t, e in procs:
            if e == 'brou':
                continue
            sel = code == 'AC-01'
            som.append(f'<div style="display:flex;gap:10px;align-items:center;padding:11px 14px;border-radius:12px;{"background:#EBE3D8;" if sel else ""}">'
                       f'<span style="width:52px;flex:0 0 52px;font-size:12px;color:#8A847C">{code}</span>'
                       f'<span style="font-size:16px;{"font-weight:500" if sel else ""}">{t}</span></div>')
    etapes_t = ''.join(
        f'<div style="display:flex;gap:14px;padding:12px 0;border-top:1px solid rgba(35,34,32,.08)">'
        f'<span style="width:30px;height:30px;flex:0 0 30px;border-radius:50%;border:1.5px solid #8D1D2C;color:#8D1D2C;font-size:14px;font-weight:500;display:flex;align-items:center;justify-content:center">{i}</span>'
        f'<span style="font-size:16.5px;line-height:1.45">{txt}</span></div>'
        for i, (txt, _c, _d, _f) in list(enumerate(ETAPES, 1))[:5])
    parties_t = ''.join(f'<span style="padding:9px 16px;border-radius:10px;font-size:15px;{"background:#8D1D2C;color:#fff;font-weight:500" if p == "Opérationnel" else "color:#5E5852"}">{p}</span>' for p, _ in PARTIES)
    contenu = f'''
<div style="display:flex;align-items:center;gap:18px;padding:10px 22px 12px;border-bottom:1px solid rgba(35,34,32,.08)">
  <img src="logo.png" style="width:118px" alt=""><span style="font-size:20px;font-weight:300">Manuel opératoire</span>
  <span style="flex:1"></span><div style="display:flex;gap:4px;background:#F2ECE3;border-radius:12px;padding:4px">{parties_t}</div>
  <span style="width:44px;height:44px;border-radius:12px;background:#F2ECE3;display:flex;align-items:center;justify-content:center">{ic(I_CHERCHE)}</span></div>
<div style="display:flex;flex:1 1 auto;min-height:0">
  <div style="width:330px;flex:0 0 330px;border-right:1px solid rgba(35,34,32,.08);padding:4px 10px;overflow:hidden">{''.join(som)}</div>
  <div style="flex:1 1 auto;padding:22px 30px;overflow:hidden">
    <div style="font-size:13px;letter-spacing:.12em;text-transform:uppercase;color:#8A847C">Opérationnel · Ouverture & fermeture · AC-01</div>
    <div style="font-size:36px;font-weight:300;letter-spacing:-.02em;margin:6px 0 12px">Ouverture du magasin</div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px"><span class="t-chip">{ic(I_HORL)}25 min</span><span class="t-chip">Chaque jour, 30 min avant l’ouverture</span><span class="t-chip">Vendeur d’ouverture</span><span class="t-chip r">v4 · nouveau</span></div>
    <div style="display:flex;gap:26px">
      <div style="flex:1 1 auto;min-width:0">{etapes_t}<div style="padding-top:10px;font-size:15px;color:#8D1D2C">+ 2 étapes · lire la suite</div></div>
      <div style="width:320px;flex:0 0 320px;display:flex;flex-direction:column;gap:14px">
        <div class="photo" style="height:170px;background-image:url(croissant.jpg);position:relative"><span style="position:absolute;left:12px;bottom:12px;background:rgba(0,0,0,.55);color:#fff;border-radius:8px;padding:6px 10px;font-size:13px;display:flex;gap:6px;align-items:center">{ic(I_VIDEO)}Vidéo · 1 min 40</span></div>
        <div class="t-alerte">{ic(I_ALERTE)}<span><b>Point critique, étape 2.</b> Au-dessus de 4 °C : retirer les produits et prévenir le responsable.</span></div>
        <div style="font-size:12.5px;letter-spacing:.12em;text-transform:uppercase;color:#8A847C;margin-top:4px">Se former</div>
        {fo_tab('FO-02', 'Étape 2 · températures', True)}{fo_tab('FO-20', 'Étape 3 · vitrine', True)}
      </div>
    </div>
  </div>
</div>'''
    droite = tablette(contenu)
    return planche('A', 'Classeur : le manuel se lit comme un livre',
                   'Sommaire à gauche (4 parties → chapitres → procédures), la procédure à droite. Le même découpage au CRM et sur la tablette.',
                   [('Édition', 'Sommaire et éditeur côte à côte : objectif, étapes, points critiques, photos, vidéos. Brouillon puis « Publier » (versions v1, v2…).'),
                    ('Tablette', 'Lecture : parties en haut, sommaire, page de la procédure, recherche. Gros textes, lisible au comptoir.'),
                    ('Formations', 'Chaque procédure liste ses formations FO (avec l’étape concernée) ; « Guide de formation › » ouvre la fiche.')],
                   gauche, droite)

# =========================================================================== B · Pas à pas
def maquette_b():
    cartes = []
    for i, (txt, crit, duree, fo) in enumerate(ETAPES[:4], 1):
        img = ['bread-1.jpg', 'cake.jpg', 'croissant.jpg', 'croissant.jpg'][i - 1]
        sel = 'border:1.5px solid #8D1D2C;' if i == 2 else ''
        crit_h = (f'<div style="margin-top:8px;background:#FBEFD9;color:#7A4A06;border-radius:6px;padding:6px 8px;font-size:12px;display:flex;gap:6px;align-items:center">{ic(I_ALERTE)}{crit}</div>' if crit else '')
        fo_h = (f'<span class="bdg fo" style="padding:0 8px">Formation {fo} · {FO[fo][0]}</span>' if fo else '<span class="bdg brou" style="padding:0 8px">＋ Formation</span>')
        cartes.append(f'''<div class="carte" style="display:flex;gap:12px;padding:12px;{sel}">
  <span style="color:#C7C7CC;padding-top:4px">{ic(I_POIGNEE)}</span>
  <div class="photo" style="width:132px;height:96px;flex:0 0 132px;background-image:url({img})"></div>
  <div style="flex:1 1 auto;min-width:0">
    <div style="display:flex;gap:8px;align-items:center;margin-bottom:5px"><span class="sec-t" style="margin:0;color:#8D1D2C">Étape {i}</span><span style="flex:1"></span>
      <span class="bdg brou" style="width:56px">{duree}</span><span class="bdg {"maj" if crit else "brou"}" style="width:96px">{"⚠ critique : oui" if crit else "critique : non"}</span></div>
    <div style="font-size:13.5px;line-height:1.45">{txt}</div>{crit_h}
    <div style="margin-top:8px;display:flex;gap:6px">{fo_h}</div>
  </div></div>''')
    liste = []
    for chap, procs in SOMMAIRE[:4]:
        for code, t, e in procs:
            k, _ = ETAT[e]
            liste.append(f'<div style="display:flex;gap:8px;align-items:center;padding:8px;border-radius:8px;{"background:#EDEDF2;" if code == "AC-01" else ""}">'
                         f'<span class="code" style="width:48px;flex:0 0 48px">{code}</span><span style="flex:1;font-size:12.5px;font-weight:500;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{t}</span>'
                         f'<i style="width:8px;height:8px;border-radius:50%;flex:0 0 8px;background:{"#1A6629" if k == "pub" else "#A0610A" if k == "maj" else "#C7C7CC"}"></i></div>')
    # aperçu tablette miniature (étape 2)
    mini = f'''<div style="width:330px;flex:0 0 330px;padding:14px 16px;background:#F8F8FA;border-left:1px solid #E5E5EA">
  <div class="sec-t">Aperçu tablette · étape 2</div>
  <div style="border-radius:18px;background:#1C1C1E;padding:9px"><div style="border-radius:10px;background:#FCFBF8;font-family:Gotham;overflow:hidden">
    <div style="display:flex;gap:3px;padding:8px 10px">{''.join(f'<i style="flex:1;height:3px;border-radius:2px;background:{"#8D1D2C" if n <= 2 else "#E6DED3"}"></i>' for n in range(1, 8))}</div>
    <div style="display:flex;gap:8px;padding:2px 10px 10px"><div class="photo" style="width:120px;height:120px;border-radius:8px;background-image:url(cake.jpg)"></div>
    <div style="flex:1;font-size:10.5px;line-height:1.4;color:#232220"><div style="font-size:8px;letter-spacing:.12em;color:#8A847C;text-transform:uppercase">Étape 2 sur 7</div>Relever la température de chaque frigo et vitrine froide sur la fiche HACCP du matin.
      <div style="margin-top:6px;background:#F6E8E9;color:#6E1622;border-radius:6px;padding:5px;font-size:9px">⚠ Au-dessus de 4 °C : retirer les produits.</div></div></div>
    <div style="display:flex;gap:6px;padding:0 10px 10px"><span style="flex:1;border-radius:6px;background:#F2ECE3;font-size:9px;padding:6px;text-align:center">‹ Précédente</span><span style="flex:2;border-radius:6px;background:#8D1D2C;color:#fff;font-size:9px;padding:6px;text-align:center">Fait, étape suivante</span></div>
  </div></div>
  <div class="sec-t" style="margin-top:18px">Fin de la procédure</div>
  <div class="carte" style="padding:10px 12px;font-size:12.5px;line-height:1.6">Checklist à signer sur la tablette<br><span style="color:#86868B">Rôle qui signe : vendeur d’ouverture</span></div>
  <div class="sec-t" style="margin-top:18px">Formations liées</div>
  <div class="carte">{fo_crm('FO-01')}{fo_crm('FO-02', 2)}{fo_crm('FO-20', 3)}</div>
</div>'''
    main = f'''
<div class="mtete"><h2>Manuel opératoire</h2><span style="width:14px"></span>{puces_parties()}<span class="sp"></span>
  <span class="bt">{ic(I_SYNC)}TF Buddy · 7 procédures</span><span class="bt p">{ic(I_PLUS)}Nouvelle procédure</span></div>
<div style="display:flex;flex:1 1 auto;min-height:0;border-top:1px solid #E5E5EA">
  <div style="width:250px;flex:0 0 250px;border-right:1px solid #E5E5EA;padding:12px 10px;overflow:hidden">{''.join(liste)}</div>
  <div style="flex:1 1 auto;min-width:0;padding:16px 20px;overflow:hidden">
    <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px">
      <span class="bdg ac" style="width:56px;height:24px;font-size:12px">AC-01</span><span style="font-size:21px;font-weight:600">Ouverture du magasin</span>
      <span class="bdg maj" style="width:70px">Modifié</span><span style="flex:1"></span><span class="bt p">Publier</span></div>
    <div style="display:flex;gap:8px;margin-bottom:12px;font-size:12.5px;color:#5A5A5F"><span class="puce">Opérationnel</span><span class="puce">Ouverture & fermeture</span><span class="puce">Vendeur d’ouverture</span><span class="puce">7 étapes · 29 min</span></div>
    <div style="display:flex;flex-direction:column;gap:10px">{''.join(cartes)}
      <div style="display:flex;gap:8px"><span class="bt">+ 3 étapes</span><span class="bt">{ic(I_PLUS)}Ajouter une étape</span></div></div>
  </div>
  {mini}
</div>'''
    gauche = fenetre('operationnel/AC-01/etapes', rail([it(I_LIVRE, 'Manuel opératoire', True), it(I_TAB, 'Tablettes', extra='<span class="bdg brou" style="margin-left:auto;height:18px">4</span>')]), main)

    seg = ''.join(f'<i style="flex:1;height:5px;border-radius:3px;background:{"#8D1D2C" if n <= 2 else "#E6DED3"}"></i>' for n in range(1, 8))
    contenu = f'''
<div style="display:flex;align-items:center;gap:16px;padding:10px 24px 8px">
  <span class="t-bt g" style="padding:11px 16px;font-size:15px">{ic(I_GAUCHE)}Manuel</span>
  <div style="flex:1;text-align:center"><div style="font-size:13px;letter-spacing:.12em;text-transform:uppercase;color:#8A847C">AC-01 · Ouverture du magasin</div></div>
  <span style="font-size:15px;color:#5E5852">Étape <b style="font-weight:500;color:#232220">2</b> sur 7</span></div>
<div style="display:flex;gap:6px;padding:4px 24px 0">{seg}</div>
<div style="display:flex;gap:30px;padding:22px 24px 0;flex:1 1 auto;min-height:0">
  <div class="photo" style="width:520px;flex:0 0 520px;height:520px;border-radius:18px;background-image:url(cake.jpg)"></div>
  <div style="flex:1 1 auto;display:flex;flex-direction:column;gap:18px">
    <div style="font-size:14px;letter-spacing:.12em;text-transform:uppercase;color:#8D1D2C;font-weight:500">Étape 2 · températures</div>
    <div style="font-size:31px;font-weight:300;line-height:1.3;letter-spacing:-.01em">Relevez la température de chaque frigo et vitrine froide sur la fiche HACCP du matin.</div>
    <div class="t-alerte" style="font-size:17px">{ic(I_ALERTE)}<span><b>Point critique.</b> Au-dessus de 4 °C : retirez les produits et prévenez le responsable.</span></div>
    <div style="display:flex;gap:8px"><span class="t-chip">{ic(I_HORL)}3 min</span><span class="t-chip">Fiche HACCP du matin</span></div>
    <div style="flex:1"></div>
    <div style="font-size:13px;letter-spacing:.12em;text-transform:uppercase;color:#8A847C">Pas sûr ?</div>
    {fo_tab('FO-02', 'Le passage sur les températures · 4 min')}
  </div>
</div>
<div style="display:flex;gap:14px;padding:18px 24px 22px">
  <span class="t-bt g" style="flex:0 0 260px">{ic(I_GAUCHE)}Étape précédente</span>
  <span class="t-bt" style="flex:1 1 auto;font-size:19px">{ic(I_OK)}Fait, étape suivante</span></div>'''
    droite = tablette(contenu)
    return planche('B', 'Pas à pas : la tablette guide le geste',
                   'Chaque procédure est une suite d’étapes (photo, consigne, point critique, durée). Au magasin on la suit écran par écran, puis on signe la checklist.',
                   [('Édition', 'Constructeur d’étapes en cartes (glisser pour réordonner), aperçu tablette en direct à droite, signature de fin réglée par rôle.'),
                    ('Tablette', 'Mode « suivre » : une étape par écran, photo en grand, gros bouton « Fait ». Trace : qui a fait l’ouverture, à quelle heure.'),
                    ('Formations', 'Le lien est posé sur l’ÉTAPE concernée : « Pas sûr ? » ouvre le guide de formation au bon passage.')],
                   gauche, droite)

# =========================================================================== C · Ma journée par poste
def maquette_c():
    postes = ['Vente', 'Production', 'Traiteur', 'Responsable']
    lignes = [
        ('Avant l’ouverture', [('06:30', 'AC-01', 'Ouverture du magasin', [1, 0, 0, 1], ['FO-01', 'FO-02'], 'pub'),
                                ('06:45', 'SOP-21', 'Recuisson du matin', [1, 1, 0, 0], ['FO-12'], 'pub'),
                                ('06:50', 'SOP-32', 'Relevé des températures', [1, 1, 1, 0], ['FO-02'], 'pub')]),
        ('Pendant le service', [('—', 'SOP-11', 'Accueil & service, charte < 3 s', [1, 0, 0, 1], ['FO-01', 'FO-15'], 'pub'),
                                 ('—', 'SOP-12', 'Encodage commande simple', [1, 0, 1, 0], ['FO-14'], 'pub'),
                                 ('—', 'SOP-33', 'Allergènes : répondre au client', [1, 0, 1, 0], ['FO-16'], 'pub')]),
        ('Après chaque rush', [('—', 'SOP-31', 'Nettoyage quotidien magasin', [1, 1, 1, 0], ['FO-02'], 'pub')]),
        ('Fermeture', [('18:30', 'AC-02', 'Fermeture du magasin', [1, 0, 0, 1], ['FO-14'], 'pub'),
                        ('19:00', 'AC-03', 'Sécurisation finale', [0, 0, 0, 1], [], 'brou')]),
        ('Chaque semaine', [('lun.', 'SOP-22', 'Réception ProdAtelier', [0, 1, 1, 1], ['FO-26'], 'pub')]),
    ]
    rows = []
    for moment, procs in lignes:
        rows.append(f'<div style="font-size:10.5px;font-weight:600;letter-spacing:.12em;text-transform:uppercase;color:#86868B;padding:12px 10px 5px">{moment}</div>')
        for h, code, t, dots, fos, e in procs:
            k, l = ETAT[e]
            sel = 'background:#EDEDF2;' if code == 'AC-01' else ''
            d = ''.join(f'<span style="width:80px;flex:0 0 80px;text-align:center"><i style="display:inline-block;width:12px;height:12px;border-radius:50%;{"background:#8D1D2C" if v else "border:1.5px solid #D1D1D6"}"></i></span>' for v in dots)
            f = ''.join(f'<span class="bdg fo" style="width:50px;margin-right:4px">{c}</span>' for c in fos)
            rows.append(f'<div style="display:flex;align-items:center;gap:8px;padding:8px 10px;border-top:1px solid #F0F0F3;border-radius:6px;{sel}">'
                        f'<span style="width:44px;flex:0 0 44px;font-size:12.5px;color:#5A5A5F;font-variant-numeric:tabular-nums">{h}</span>'
                        f'<span class="code" style="width:52px;flex:0 0 52px">{code}</span>'
                        f'<span style="flex:1 1 auto;min-width:0;font-size:13px;font-weight:500;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{t}</span>{d}'
                        f'<span style="width:112px;flex:0 0 112px">{f}</span><span class="bdg {k}" style="width:70px">{l}</span></div>')
    tete = (f'<div style="display:flex;align-items:center;gap:8px;padding:6px 10px;font-size:11px;color:#86868B;font-weight:600">'
            f'<span style="width:44px">Heure</span><span style="width:52px">Code</span><span style="flex:1">Procédure</span>'
            + ''.join(f'<span style="width:80px;flex:0 0 80px;text-align:center">{p}</span>' for p in postes)
            + '<span style="width:112px">Formations</span><span style="width:70px">État</span></div>')
    tiroir = f'''<div style="width:310px;flex:0 0 310px;border-left:1px solid #E5E5EA;padding:16px;background:#FBFBFD">
  <div style="display:flex;gap:8px;align-items:center"><span class="bdg ac" style="width:56px;height:24px">AC-01</span><span style="font-size:17px;font-weight:600">Ouverture du magasin</span></div>
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:14px 0">
    <div><div class="lbl">Moment</div><div class="champ">Avant l’ouverture ▾</div></div><div><div class="lbl">Heure</div><div class="champ">06:30</div></div>
    <div style="grid-column:1/3"><div class="lbl">Postes</div><div class="puces"><span class="puce on">Vente</span><span class="puce">Production</span><span class="puce">Traiteur</span><span class="puce on">Responsable</span></div></div>
    <div style="grid-column:1/3"><div class="lbl">Signée par</div><div class="champ">Le vendeur d’ouverture ▾</div></div></div>
  <div class="carte" style="padding:10px 12px;margin-bottom:12px"><div class="sec-t">Contenu</div><div style="font-size:12.5px;line-height:1.6">7 étapes · 2 points critiques · 3 photos · 1 vidéo</div>
    <div style="margin-top:8px"><span class="bt s">Ouvrir l’éditeur ›</span></div></div>
  <div class="carte"><div style="padding:10px 12px 6px" class="sec-t">Formations liées</div>{fo_crm('FO-01')}{fo_crm('FO-02', 2)}</div>
  <div class="carte" style="padding:10px 12px;margin-top:12px"><div class="sec-t">Faite ce matin</div><div style="font-size:12.5px;line-height:1.7">4 magasins sur 4 · la plus tardive à 06:58</div></div>
</div>'''
    main = f'''
<div class="mtete"><h2>Manuel opératoire</h2><span style="width:14px"></span>
  <div class="puces"><span class="puce">Par partie</span><span class="puce on">Par poste et moment</span></div><span class="sp"></span>
  <span class="bt">{ic(I_SYNC)}TF Buddy · 7 procédures</span><span class="bt p">{ic(I_PLUS)}Nouvelle procédure</span></div>
<div style="display:flex;flex:1 1 auto;min-height:0;border-top:1px solid #E5E5EA">
  <div style="flex:1 1 auto;min-width:0;padding:8px 14px;overflow:hidden">{tete}{''.join(rows)}</div>{tiroir}
</div>'''
    gauche = fenetre('postes', rail([it(I_LIVRE, 'Manuel opératoire', True), it(I_TAB, 'Tablettes', extra='<span class="bdg brou" style="margin-left:auto;height:18px">4</span>')]), main)

    # --- tablette : ma journée
    jour = [
        ('06:30', 'AC-01', 'Ouverture du magasin', 'fait', 'Fait à 06:52 · signé vente'),
        ('06:45', 'SOP-21', 'Recuisson du matin', 'encours', 'En cours · étape 3 sur 5'),
        ('06:50', 'SOP-32', 'Relevé des températures', 'afaire', '3 min · point critique'),
        ('Après chaque rush', 'SOP-31', 'Nettoyage quotidien magasin', 'afaire', '0 trace, 0 poussière, 0 odeur'),
        ('18:30', 'AC-02', 'Fermeture du magasin', 'plus', 'Inventaire, comptage caisse, nettoyage'),
    ]
    cartes = []
    for h, code, t, e, s in jour:
        rond = {'fait': f'<span style="width:34px;height:34px;border-radius:50%;background:#EFE9E1;color:#1A6629;display:flex;align-items:center;justify-content:center">{ic(I_OK)}</span>',
                'encours': '<span style="width:34px;height:34px;border-radius:50%;border:2px solid #8D1D2C;display:flex;align-items:center;justify-content:center"><i style="width:12px;height:12px;border-radius:50%;background:#8D1D2C"></i></span>',
                'afaire': '<span style="width:34px;height:34px;border-radius:50%;border:2px solid #D6CDC1"></span>',
                'plus': '<span style="width:34px;height:34px;border-radius:50%;border:2px dashed #D6CDC1"></span>'}[e]
        fond = 'background:#fff;border:1.5px solid #8D1D2C;' if e == 'encours' else 'background:#fff;border:1px solid rgba(35,34,32,.10);'
        cartes.append(f'''<div style="display:flex;gap:14px;align-items:center">
  <span style="width:92px;flex:0 0 92px;text-align:right;font-size:15px;color:#5E5852">{h}</span>{rond}
  <div style="flex:1;border-radius:16px;padding:14px 16px;{fond}{"opacity:.6;" if e == "plus" else ""}display:flex;align-items:center;gap:12px">
    <span style="flex:1"><span style="display:block;font-size:12px;color:#8A847C">{code}</span><span style="display:block;font-size:18px">{t}</span><span style="display:block;font-size:13.5px;color:#8A847C;margin-top:2px">{s}</span></span>
    {'<span class="t-bt" style="padding:12px 18px;font-size:15px">Reprendre</span>' if e == 'encours' else ''}{'<span class="t-bt g" style="padding:12px 18px;font-size:15px">Commencer</span>' if e == 'afaire' else ''}
  </div></div>''')
    seg = ''.join(f'<span style="padding:10px 18px;border-radius:10px;font-size:15.5px;{"background:#8D1D2C;color:#fff;font-weight:500" if p == "Vente" else "color:#5E5852"}">{p}</span>' for p in postes)
    tuiles = ''.join(f'<div style="border-radius:14px;background:#F6F1EA;padding:12px 14px"><div style="font-size:15px">{p}</div><div style="font-size:13px;color:#8A847C">{n} procédures</div></div>' for p, n in PARTIES)
    contenu = f'''
<div style="display:flex;align-items:center;gap:18px;padding:10px 24px 12px">
  <div><div style="font-size:14px;color:#8A847C">Mardi 4 novembre</div><div style="font-size:30px;font-weight:300;letter-spacing:-.02em">Ma journée</div></div>
  <span style="flex:1"></span><div style="display:flex;gap:4px;background:#F2ECE3;border-radius:12px;padding:4px">{seg}</div></div>
<div style="display:flex;gap:26px;padding:4px 24px 20px;flex:1 1 auto;min-height:0">
  <div style="flex:1 1 auto;display:flex;flex-direction:column;gap:12px">{''.join(cartes)}</div>
  <div style="width:360px;flex:0 0 360px;display:flex;flex-direction:column;gap:12px">
    <div style="display:flex;gap:10px;align-items:center;border-radius:14px;background:#F2ECE3;padding:13px 14px;color:#8A847C;font-size:15.5px">{ic(I_CHERCHE)}Chercher dans le manuel…</div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">{tuiles}</div>
    <div style="font-size:12.5px;letter-spacing:.12em;text-transform:uppercase;color:#8A847C;margin-top:6px">Me former · poste vente</div>
    <div class="fo-c"><span class="n">FO-01</span><span class="t">Formation Vendeur<small>3 évaluations sur 5 validées</small><i style="display:block;height:4px;border-radius:2px;background:#E6DED3;margin-top:6px"><i style="display:block;width:60%;height:4px;border-radius:2px;background:#8D1D2C"></i></i></span><span class="go">›</span></div>
    <div class="fo-c"><span class="n">FO-19</span><span class="t">Upselling / cross-selling<small>à commencer</small></span><span class="go">›</span></div>
    <div class="fo-c"><span class="n">FO-14</span><span class="t">Encaissement & gestion caisse<small>validée</small></span><span class="go">›</span></div>
    <div class="t-alerte" style="background:#FBEDE0;color:#78554B;font-size:14.5px">{ic(I_LIVRE)}<span><b>Nouveau dans le manuel :</b> AC-01 Ouverture du magasin, v4.</span></div>
  </div>
</div>'''
    droite = tablette(contenu)
    return planche('C', 'Ma journée : rangé par poste et par moment',
                   'Chaque procédure porte ses postes et son moment de la journée. La tablette s’ouvre sur la journée du poste choisi ; le manuel complet reste à un geste.',
                   [('Édition', 'Une matrice procédure × poste (Vente, Production, Traiteur, Responsable) et moment ; le tiroir règle heure, postes, signature. L’éditeur complet reste celui de A ou B.'),
                    ('Tablette', 'Accueil = « Ma journée » : ouverture, recuisson, températures, nettoyage après rush, fermeture ; chaque procédure se coche et se signe.'),
                    ('Formations', '« Me former » liste les formations du poste choisi avec la progression lue dans TF Buddy ; chaque procédure garde ses liens vers le guide.')],
                   gauche, droite)


if __name__ == '__main__':
    for lettre, f in (('A', maquette_a), ('B', maquette_b), ('C', maquette_c)):
        with open(os.path.join(OUT, f'{lettre}.html'), 'w', encoding='utf-8') as fh:
            fh.write(f())
    print('ok')
