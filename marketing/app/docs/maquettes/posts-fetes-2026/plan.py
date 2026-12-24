#!/usr/bin/env python3
"""Le plan des posts de fin d'année 2026 (demande de Sam du 24/12/2026) : écrit plan.json (python3 plan.py).
« Faire les posts sans prix et sans nom du magasin » (Sam, 24/12/2026) : un visuel et un texte par langue, les mêmes pour tous les magasins.
Noms et photos des produits : TF Buddy, GET /shops/{s}/products/available du 24/12/2026."""
import json, re
# Où chaque post part (depot.php) ; rien de cela n'est écrit sur un visuel ni dans un texte.
SHOPS = [
    {'id': '2', 'nom': 'Corbais', 'langue': 'fr', 'webshop': True},
    {'id': '3', 'nom': 'Gosselies', 'langue': 'fr', 'webshop': False},
    {'id': '4', 'nom': 'Halle', 'langue': 'nl', 'webshop': True},
    {'id': '5', 'nom': 'Sombreffe', 'langue': 'fr', 'webshop': True},
]
# id : (nom français, nom néerlandais), pour les listes des textes.
PRODUITS = {
    6700299: ('Chocolat', 'Chocolade'), 6700154: ('Chocolat & praliné', 'Chocolade & praliné'),
    6700298: ('Cheesecake citron & fruits des bois', 'Cheesecake citroen & bosvruchten'),
    1210003: ('Noisettes', 'Hazelnoten'), 1210011: ('Noix & raisins', 'Noten & rozijnen'),
    1210005: ('4 céréales', '4 granen'),
    1610006: ('Croissant', 'Croissant'), 1610004: ('Pain au chocolat', 'Chocoladebroodje'), 6700170: ('Couque au beurre', 'Boterkoek'),
}
G = 4100013
def p(id, serie, jour, heure, mise, fond, produits, fr, nl, tfr, tnl):
    k = ('accroche', 'titre', 'bandeau')
    return {'id': id, 'serie': serie, 'jour': jour, 'heure': heure, 'mise': mise, 'fond': fond, 'produits': produits,
            'visuel': {'fr': dict(zip(k, fr)), 'nl': dict(zip(k, nl))}, 'texte': {'fr': tfr, 'nl': tnl}}
NA, GA = 'nouvel-an', 'galette'
POSTS = [
 p('na-1-trio', NA, '2026-12-26', '11:00', 'bandes', 'abricot', [6700299, 6700154, 6700298],
   ('Pour finir l’année en douceur', 'Nos gâteaux de Réveillon', 'À commander pour le 31 décembre'),
   ('Voor uw oudejaarsavond', 'Onze feesttaarten', 'Nu bestellen, afhalen op 31 december'),
   "Quel gâteau pour votre réveillon du Nouvel An ?\n{liste}\n{commande}",
   "Welke taart kiest u voor oudejaarsavond?\n{liste}\n{commande}"),
 p('na-2-chocolat', NA, '2026-12-26', '17:00', 'vitrine', 'creme', [6700299],
   ('Pour finir l’année en douceur', 'Réveillon Chocolat', 'À commander pour le 31 décembre'),
   ('Voor uw oudejaarsavond', 'Feesttaart Chocolade', 'Nu bestellen, afhalen op 31 december'),
   "Pour les amateurs de chocolat : notre gâteau de réveillon tout chocolat.\n{commande}",
   "Voor wie van chocolade houdt: onze feesttaart vol chocolade, voor uw oudejaarsavond.\n{commande}"),
 p('na-3-praline', NA, '2026-12-27', '11:00', 'vitrine', 'ruby', [6700154],
   ('Pour finir l’année en douceur', 'Réveillon Chocolat & Praliné', 'À commander pour le 31 décembre'),
   ('Voor uw oudejaarsavond', 'Feesttaart Chocolade & Praliné', 'Nu bestellen, afhalen op 31 december'),
   "Chocolat, praliné et ganache aux noisettes caramélisées : notre gâteau de réveillon.\n{commande}",
   "Chocolade, praliné en een ganache met gekarameliseerde hazelnoten: onze feesttaart voor oudejaarsavond.\n{commande}"),
 p('na-4-cheesecake', NA, '2026-12-28', '11:00', 'vitrine', 'abricot', [6700298],
   ('Pour votre soir de réveillon', 'Cheesecake Citron & Fruits des Bois', 'À commander pour le 31 décembre'),
   ('Voor uw oudejaarsavond', 'Cheesecake Citroen & Bosvruchten', 'Nu bestellen, afhalen op 31 december'),
   "Envie de fraîcheur après le repas ? Notre gâteau de réveillon façon cheesecake, au citron et aux fruits des bois.\n{commande}",
   "Zin in een fris dessert na het feestmaal? Onze cheesecake met citroen en bosvruchten, voor uw oudejaarsavond.\n{commande}"),
 p('na-5-pains', NA, '2026-12-29', '11:00', 'vitrine', 'ruby', [1210003, 1210011, 1210005],
   ('Nos pains Tradition', 'Le pain de vos repas de fêtes', 'À commander pour le 31 décembre'),
   ('Onze traditiebroden', 'Het brood voor uw feestmaal', 'Nu bestellen, afhalen op 31 december'),
   "Fromages, foie gras, plateaux à partager : il y a un pain Tradition pour chaque plat de fête.\n{liste}\n{commande}",
   "Kaas, foie gras, schotels om te delen: bij elk feestgerecht past een traditiebrood.\n{liste}\n{commande}"),
 p('na-6-viennoiseries', NA, '2026-12-30', '11:00', 'vitrine', 'creme', [1610004, 1610006],
   ('Commandez vos viennoiseries', 'Le petit-déjeuner du 1er janvier', 'À retirer le 1er janvier au matin'),
   ('Bestel uw koffiekoeken', 'Uw nieuwjaarsontbijt', 'Af te halen op 1 januari, ’s ochtends'),
   "Commencez l’année en douceur : commandez vos viennoiseries pour le 1er janvier au matin.\n{liste}\n{commande}",
   "Een zoet begin van het nieuwe jaar: bestel nu uw koffiekoeken voor nieuwjaarsochtend.\n{liste}\n{commande}"),

 p('ga-01', GA, '2026-12-27', '17:00', 'vitrine', 'creme', [G],
   ('Bientôt en vitrine', 'La galette des rois arrive', 'Disponible dès le 1er janvier'),
   ('Binnenkort in de winkel', 'De driekoningentaart komt eraan', 'Verkrijgbaar vanaf 1 januari'),
   "La galette des rois arrive : elle sera en boutique dès le 1er janvier.\nÀ la frangipane, pur beurre.\n{commande}",
   "De driekoningentaart komt eraan: vanaf 1 januari in de winkel.\nMet frangipane en roomboter.\n{commande}"),
 p('ga-02', GA, '2026-12-28', '17:00', 'table', 'ruby', [G],
   ('Pour bien commencer l’année', 'Commandez votre galette des rois', 'Disponible dès le 1er janvier'),
   ('Voor een zoet begin van het jaar', 'Bestel uw driekoningentaart', 'Verkrijgbaar vanaf 1 januari'),
   "Vous recevez pour la nouvelle année ? Pensez à la galette des rois, disponible dès le 1er janvier.\n{commande}",
   "Krijgt u bezoek met Nieuwjaar? Denk aan de driekoningentaart, verkrijgbaar vanaf 1 januari.\n{commande}"),
 p('ga-03', GA, '2026-12-29', '17:00', 'horizon', 'abricot', [G],
   ('', 'Dès le 1er janvier', 'Galette des rois pur beurre, généreuse en frangipane'),
   ('', 'Vanaf 1 januari', 'Driekoningentaart met roomboter en veel frangipane'),
   "Notre galette des rois, c’est simple : du beurre, une frangipane généreuse et l’envie de partager.\nDisponible dès le 1er janvier.\n{commande}",
   "Onze driekoningentaart? Heel eenvoudig: roomboter, veel frangipane en zin om te delen.\nVerkrijgbaar vanaf 1 januari.\n{commande}"),
 p('ga-04', GA, '2026-12-30', '17:00', 'plein', 'ruby', [G],
   ('Plus que deux jours', 'Galette des rois', 'Disponible dès le 1er janvier'),
   ('Nog twee dagen', 'Driekoningentaart', 'Verkrijgbaar vanaf 1 januari'),
   "Plus que deux jours avant la galette des rois.\nÀ la frangipane, pur beurre, dès le 1er janvier.\n{commande}",
   "Nog twee dagen tot de driekoningentaart.\nMet frangipane en roomboter, vanaf 1 januari.\n{commande}"),
 p('ga-05', GA, '2026-12-31', '11:00', 'vitrine', 'abricot', [G],
   ('Bon réveillon !', 'Demain, la galette est là', 'Dès le 1er janvier en boutique'),
   ('Fijne oudejaarsavond!', 'Morgen is de driekoningentaart er', 'Vanaf 1 januari in de winkel'),
   "Bon réveillon à toutes et à tous ! Et dès demain matin, la galette des rois vous attend chez L’Atelier By.",
   "Fijne oudejaarsavond allemaal! En vanaf morgenochtend ligt de driekoningentaart klaar bij L’Atelier By."),
 p('ga-06', GA, '2027-01-01', '08:00', 'vitrine', 'ruby', [G],
   ('Bonne année !', 'La galette des rois est là', 'En vitrine dès ce matin'),
   ('Gelukkig Nieuwjaar!', 'De driekoningentaart is er', 'Vanaf vandaag in de winkel'),
   "Bonne année ! Toute l’équipe de L’Atelier By vous souhaite une année gourmande.\nLa galette des rois est en vitrine dès ce matin.",
   "Gelukkig Nieuwjaar! Het hele team van L’Atelier By wenst u een jaar vol lekkers.\nDe driekoningentaart ligt vanaf vandaag in de winkel."),
 p('ga-07', GA, '2027-01-02', '09:00', 'geant', 'creme', [G],
   ('En vitrine ce week-end', 'Galette des rois', 'À la frangipane, pur beurre'),
   ('Dit weekend in de winkel', 'Driekoningentaart', 'Met frangipane en roomboter'),
   "En famille ou entre amis, ce week-end, on partage la galette des rois.\n{commande}",
   "Met familie of vrienden: dit weekend delen we de driekoningentaart.\n{commande}"),
 p('ga-08', GA, '2027-01-03', '09:00', 'deux-tons', 'creme', [G],
   ('C’est dimanche', 'On tire les rois ?', 'En vitrine aujourd’hui'),
   ('Het is zondag', 'Wie wordt koning?', 'Vandaag in de winkel'),
   "Dimanche en famille : et si on tirait les rois ?\nLa galette à la frangipane vous attend en boutique.",
   "Zondag met de familie: wie wordt vandaag koning?\nDe driekoningentaart met frangipane ligt voor u klaar in de winkel."),
 p('ga-09', GA, '2027-01-04', '09:00', 'etiquette', 'abricot', [G],
   ('Pour bien commencer la semaine', 'La galette des collègues', 'À partager au bureau'),
   ('Een goed begin van de week', 'Driekoningentaart voor de collega’s', 'Om te delen op kantoor'),
   "Pour bien commencer la semaine, la galette se partage aussi au bureau.\n{commande}",
   "Een goed begin van de week: deel de driekoningentaart ook eens op kantoor.\n{commande}"),
 p('ga-10', GA, '2027-01-05', '11:00', 'plein', 'ruby', [G],
   ('Demain, c’est l’Épiphanie', 'Pensez à la galette', 'À commander pour demain'),
   ('Morgen is het Driekoningen', 'Vergeet uw taart niet', 'Vandaag bestellen, morgen afhalen'),
   "Demain, c’est l’Épiphanie. Pensez à votre galette des rois.\n{commande}",
   "Morgen is het Driekoningen. Vergeet uw taart met frangipane niet.\n{commande}"),
 p('ga-11', GA, '2027-01-06', '08:00', 'vitrine', 'abricot', [G],
   ('Aujourd’hui, c’est l’Épiphanie', 'Bonne fête des rois', 'La galette vous attend en boutique'),
   ('Vandaag is het feest', 'Fijne Driekoningen', 'De taart ligt voor u klaar in de winkel'),
   "Aujourd’hui, c’est l’Épiphanie : bonne fête des Rois !\nLa galette à la frangipane vous attend en boutique.",
   "Vandaag is het Driekoningen: een fijne feestdag!\nDe driekoningentaart met frangipane ligt voor u klaar in de winkel."),
]
# Les produits cités dans le texte. Sur le visuel : un ou deux (Sam, 24/12/2026), sauf les trois gâteaux « ensemble » et les « 3 pains avec le nom du pain ».
LISTE = {'na-1-trio': [6700299, 6700154, 6700298], 'na-5-pains': [1210003, 1210011, 1210005], 'na-6-viennoiseries': [1610006, 1610004, 6700170]}
WEB = 'https://webshop.atelierby.be'   # l'accueil commun, « Choisissez votre boutique »
def texte(post, L, web):
    nl = L == 'nl'
    liste = '\n'.join('– ' + PRODUITS[i][nl] for i in LISTE.get(post['id'], []))
    cmd = (('Bestel in de winkel of online: ' if nl else 'Commandez en boutique ou en ligne : ') + WEB) if web else ('Bestel in de winkel.' if nl else 'Commandez en boutique.')
    t = post['texte'][L].replace('{liste}', liste).replace('{commande}', cmd) + '\n\n#latelierby'
    if not nl: t = re.sub(r' (?=[?!:])', '\u00a0', t)   # espace insécable : le signe ne passe pas seul à la ligne
    assert '{' not in t and len(t.split('\n')[0]) <= 130, t
    return t
INTERDIT = re.compile(r'€|\d+[,.]\d\d|\beuro|shop=|' + '|'.join(s['nom'] for s in SHOPS), re.I)   # ni prix, ni nom de magasin
for q in POSTS:
    for L in ('fr', 'nl'):
        v = q['visuel'][L]; mx = {'accroche': 40, 'titre': 45, 'bandeau': 52 if q['mise'] == 'horizon' else 48}
        for k in mx: assert len(v[k]) <= mx[k], (q['id'], L, k, len(v[k]))
    if len(q['produits']) > 1:
        for n, L in enumerate(('fr', 'nl')): q['visuel'][L]['noms'] = [PRODUITS[i][n] for i in q['produits']]
    q['textes'] = {'fr': texte(q, 'fr', True), 'nl': texte(q, 'nl', True)}
    # Gosselies n'est pas sur le webshop : sa Page reçoit le même texte, sans la commande en ligne.
    q['textesMagasins'] = {s['id']: texte(q, s['langue'], s['webshop']) for s in SHOPS}
    del q['texte']
    assert not INTERDIT.search(json.dumps([q['visuel'], q['textes'], q['textesMagasins']], ensure_ascii=False)), q['id']
json.dump({'source': 'Demande de Sam du 24/12/2026 ; noms et photos des produits lus chez TF Buddy le 24/12/2026.', 'magasins': SHOPS,
           'posts': sorted(POSTS, key=lambda q: (q['jour'], q['heure']))}, open('plan.json', 'w'), ensure_ascii=False, indent=1)
print(len(POSTS), 'posts × 2 langues')
