#!/usr/bin/env python3
"""Le plan des posts de fin d'année 2026 (demande de Sam du 24/12/2026) : écrit plan.json.
Prix, noms et photos : TF Buddy, GET /shops/{s}/products/available du 24/12/2026 (copie donnée en argument, un fichier p{shop}.json par magasin)."""
import json, sys
D = sys.argv[1]
SHOPS = [
    {'id': '2', 'nom': 'Corbais', 'langue': 'fr', 'adresse': 'Grand Route 20, 1435 Corbais', 'tel': '010.65.83.83', 'webshop': True},
    {'id': '3', 'nom': 'Gosselies', 'langue': 'fr', 'adresse': 'Rue du Pircha 202, 6041 Gosselies', 'tel': '071.218.001', 'webshop': False},
    {'id': '4', 'nom': 'Halle', 'langue': 'nl', 'adresse': 'Auguste Demaeghtlaan 227, 1500 Halle', 'tel': '02.779.97.64', 'webshop': True},
    {'id': '5', 'nom': 'Sombreffe', 'langue': 'fr', 'adresse': 'Chaussée de Nivelles 136/D, 5140 Sombreffe', 'tel': '071.195.862', 'webshop': True},
]
# id : (nom français, nom néerlandais) écrits sur les visuels.
PRODUITS = {
    6700299: ('Chocolat', 'Chocolade'), 6700154: ('Chocolat & Praliné', 'Chocolade & Praliné'),
    6700298: ('Cheesecake Citron & Fruits des Bois', 'Cheesecake Citroen & Bosvruchten'),
    4100013: ('Galette Frangipane', 'Frangipane Galette'),
    1210003: ('Noisettes', 'Hazelnoten'), 1210011: ('Noix & Raisins', 'Noten & Rozijnen'),
    1210005: ('4 Céréales', '4 Granen'), 1210004: ('Oignons & Lardons', 'Ui & Spek'),
    1610006: ('Croissant', 'Croissant'), 1610004: ('Pain au Chocolat', 'Chocoladebroodje'), 6700170: ('Couque au Beurre', 'Boterkoek'),
}
G = 4100013
CMD = {'fr': '{commande}', 'nl': '{commande}'}
def p(id, serie, jour, heure, mise, fond, produits, fr, nl, tfr, tnl):
    k = ('accroche', 'titre', 'bandeau')
    return {'id': id, 'serie': serie, 'jour': jour, 'heure': heure, 'mise': mise, 'fond': fond, 'produits': produits,
            'visuel': {'fr': dict(zip(k, fr)), 'nl': dict(zip(k, nl))}, 'texte': {'fr': tfr, 'nl': tnl}}
NA, GA = 'nouvel-an', 'galette'
POSTS = [
 p('na-1-trio', NA, '2026-12-26', '11:00', 'selection', 'creme', [6700299, 6700154, 6700298],
   ('Pour votre soir de réveillon', 'Nos gâteaux de Réveillon', 'À commander pour le 31 décembre'),
   ('Voor uw oudejaarsavond', 'Onze feesttaarten', 'Te bestellen voor 31 december'),
   "Quel gâteau pour votre réveillon du Nouvel An ?\n{liste}\n{commande}",
   "Welke taart kiest u voor oudejaarsavond?\n{liste}\n{commande}"),
 p('na-2-chocolat', NA, '2026-12-26', '17:00', 'vitrine', 'abricot', [6700299],
   ('Pour votre soir de réveillon', 'Réveillon Chocolat', 'À commander pour le 31 décembre'),
   ('Voor uw oudejaarsavond', 'Feesttaart Chocolade', 'Te bestellen voor 31 december'),
   "Pour les amateurs de chocolat : notre gâteau de Réveillon tout chocolat, à {prix} €.\n{commande}",
   "Voor wie van chocolade houdt: onze feesttaart vol chocolade, {prix} €.\n{commande}"),
 p('na-3-praline', NA, '2026-12-27', '11:00', 'vitrine', 'ruby', [6700154],
   ('Pour votre soir de réveillon', 'Réveillon Chocolat & Praliné', 'À commander pour le 31 décembre'),
   ('Voor uw oudejaarsavond', 'Feesttaart Chocolade & Praliné', 'Te bestellen voor 31 december'),
   "Chocolat, praliné et une ganache aux noisettes caramélisées : notre gâteau de Réveillon, à {prix} €.\n{commande}",
   "Chocolade, praliné en een ganache met gekarameliseerde hazelnoten: onze feesttaart, {prix} €.\n{commande}"),
 p('na-4-cheesecake', NA, '2026-12-28', '11:00', 'vitrine', 'ruby', [6700298],
   ('Pour votre soir de réveillon', 'Cheesecake Citron & Fruits des Bois', 'À commander pour le 31 décembre'),
   ('Voor uw oudejaarsavond', 'Cheesecake Citroen & Bosvruchten', 'Te bestellen voor 31 december'),
   "Envie de fraîcheur après le repas ? Notre gâteau de Réveillon façon cheesecake, au citron et aux fruits des bois, à {prix} €.\n{commande}",
   "Zin in iets fris na het feestmaal? Onze feesttaart in cheesecakestijl, met citroen en bosvruchten, {prix} €.\n{commande}"),
 p('na-5-pains', NA, '2026-12-29', '11:00', 'selection', 'abricot', [1210003, 1210011, 1210005, 1210004],
   ('Nos pains Tradition', 'Le pain de vos repas de fêtes', 'À commander pour le 31 décembre'),
   ('Onze traditiebroden', 'Het brood voor uw feestmaal', 'Te bestellen voor 31 december'),
   "Fromages, foie gras, plateaux à partager : il y a un pain Tradition pour chaque plat de fête.\n{liste}\n{commande}",
   "Kaas, foie gras, schotels om te delen: bij elk feestgerecht past een traditiebrood.\n{liste}\n{commande}"),
 p('na-6-viennoiseries', NA, '2026-12-30', '11:00', 'groupe', 'creme', [1610006, 1610004, 6700170],
   ('Commandez vos viennoiseries', 'Le petit-déjeuner du 1er janvier', 'À retirer le 1er janvier au matin'),
   ('Bestel uw koffiekoeken', 'Uw ontbijt op 1 januari', 'Af te halen op 1 januari in de ochtend'),
   "Commencez l’année en douceur : commandez vos viennoiseries pour le 1er janvier au matin.\n{liste}\n{commande}",
   "Begin het jaar rustig: bestel nu uw koffiekoeken voor de ochtend van 1 januari.\n{liste}\n{commande}"),

 p('ga-01', GA, '2026-12-27', '17:00', 'vitrine', 'creme', [G],
   ('Bientôt en vitrine', 'La galette des rois arrive', 'Disponible dès le 1er janvier'),
   ('Binnenkort in de etalage', 'De driekoningentaart komt eraan', 'Verkrijgbaar vanaf 1 januari'),
   "La galette des rois arrive : elle sera chez L’Atelier By {ville} dès le 1er janvier.\nÀ la frangipane, pur beurre, à {prix} €.\n{commande}",
   "De driekoningentaart komt eraan: vanaf 1 januari bij L’Atelier By {ville}.\nMet frangipane en pure boter, {prix} €.\n{commande}"),
 p('ga-02', GA, '2026-12-28', '17:00', 'etiquette', 'creme', [G],
   ('Commandez la vôtre', 'Galette Frangipane', 'Disponible dès le 1er janvier'),
   ('Bestel de uwe', 'Frangipane Galette', 'Verkrijgbaar vanaf 1 januari'),
   "Vous recevez pour la nouvelle année ? Commandez déjà votre galette des rois, disponible dès le 1er janvier à {prix} €.\n{commande}",
   "Krijgt u bezoek met Nieuwjaar? Bestel nu al uw driekoningentaart, verkrijgbaar vanaf 1 januari voor {prix} €.\n{commande}"),
 p('ga-03', GA, '2026-12-29', '17:00', 'mot', 'abricot', [G],
   ('', 'Dès le 1er janvier', 'Pur beurre, généreuse en frangipane et à partager.'),
   ('', 'Vanaf 1 januari', 'Pure boter, veel frangipane en om samen te delen.'),
   "Notre galette des rois, c’est simple : du beurre, une frangipane généreuse et l’envie de partager.\nDès le 1er janvier chez L’Atelier By {ville}.\n{commande}",
   "Onze driekoningentaart is eenvoudig: boter, veel frangipane en zin om te delen.\nVanaf 1 januari bij L’Atelier By {ville}.\n{commande}"),
 p('ga-04', GA, '2026-12-30', '17:00', 'plein', 'ruby', [G],
   ('Plus que deux jours', 'Galette des rois', 'Disponible dès le 1er janvier'),
   ('Nog twee dagen', 'Driekoningentaart', 'Verkrijgbaar vanaf 1 januari'),
   "Plus que deux jours avant la galette des rois.\nÀ la frangipane, pur beurre, à {prix} €, dès le 1er janvier.\n{commande}",
   "Nog twee dagen tot de driekoningentaart.\nMet frangipane en pure boter, {prix} €, vanaf 1 januari.\n{commande}"),
 p('ga-05', GA, '2026-12-31', '11:00', 'vitrine', 'abricot', [G],
   ('Bon réveillon !', 'Demain, la galette est là', 'Dès le 1er janvier en boutique'),
   ('Prettig eindejaar!', 'Morgen is de driekoningentaart er', 'Vanaf 1 januari in de winkel'),
   "Bon réveillon à toutes et à tous ! Et dès demain matin, la galette des rois vous attend chez L’Atelier By {ville}.",
   "Een prettig eindejaar voor iedereen! En vanaf morgenochtend ligt de driekoningentaart klaar bij L’Atelier By {ville}."),
 p('ga-06', GA, '2027-01-01', '08:00', 'vitrine', 'ruby', [G],
   ('Bonne année !', 'La galette des rois est là', 'En vitrine dès ce matin'),
   ('Gelukkig Nieuwjaar!', 'De driekoningentaart is er', 'Vanaf vanochtend in de etalage'),
   "Bonne année ! Toute l’équipe de {ville} vous souhaite une année gourmande.\nLa galette des rois est en vitrine dès ce matin, à {prix} €.",
   "Gelukkig Nieuwjaar! Het hele team van {ville} wenst u een lekker jaar.\nDe driekoningentaart ligt vanaf vanochtend in de etalage, voor {prix} €."),
 p('ga-07', GA, '2027-01-02', '09:00', 'prix', 'creme', [G],
   ('En vitrine ce week-end', 'Galette des rois', 'À la frangipane, pur beurre'),
   ('Dit weekend in de etalage', 'Driekoningentaart', 'Met frangipane en pure boter'),
   "En famille ou entre amis, ce week-end, on partage la galette des rois : {prix} € chez L’Atelier By {ville}.\n{commande}",
   "Met familie of vrienden: dit weekend delen we de driekoningentaart, {prix} € bij L’Atelier By {ville}.\n{commande}"),
 p('ga-08', GA, '2027-01-03', '09:00', 'deux-tons', 'creme', [G],
   ('C’est dimanche', 'On tire les rois ?', 'En vitrine aujourd’hui'),
   ('Het is zondag', 'Wie wordt koning?', 'Vandaag in de etalage'),
   "Dimanche en famille : et si on tirait les rois ?\nLa galette à la frangipane vous attend chez L’Atelier By {ville}, à {prix} €.",
   "Zondag met de familie: wie wordt vandaag koning?\nDe driekoningentaart met frangipane wacht op u bij L’Atelier By {ville}, {prix} €."),
 p('ga-09', GA, '2027-01-04', '09:00', 'etiquette', 'abricot', [G],
   ('Pour bien commencer la semaine', 'La galette des collègues', 'À partager au bureau'),
   ('Een goed begin van de week', 'Taart voor de collega’s', 'Om te delen op kantoor'),
   "Pour bien commencer la semaine, la galette se partage aussi au bureau.\nÀ {prix} € chez L’Atelier By {ville}.\n{commande}",
   "Een goed begin van de week: de driekoningentaart deelt u ook op kantoor.\n{prix} € bij L’Atelier By {ville}.\n{commande}"),
 p('ga-10', GA, '2027-01-05', '11:00', 'plein', 'ruby', [G],
   ('Demain, c’est l’Épiphanie', 'Pensez à la galette', 'À commander pour demain'),
   ('Morgen is het Driekoningen', 'Denk aan de taart', 'Te bestellen voor morgen'),
   "Demain, c’est l’Épiphanie. Pensez à votre galette des rois : {prix} € chez L’Atelier By {ville}.\n{commande}",
   "Morgen is het Driekoningen. Denk aan uw driekoningentaart: {prix} € bij L’Atelier By {ville}.\n{commande}"),
 p('ga-11', GA, '2027-01-06', '08:00', 'vitrine', 'abricot', [G],
   ('Aujourd’hui, c’est l’Épiphanie', 'Bonne fête des rois', 'La galette vous attend en boutique'),
   ('Vandaag is het Driekoningen', 'Fijne Driekoningen', 'De taart wacht op u in de winkel'),
   "Aujourd’hui, c’est l’Épiphanie : bonne fête des rois !\nLa galette à la frangipane vous attend chez L’Atelier By {ville}, à {prix} €.",
   "Vandaag is het Driekoningen: een fijne feestdag!\nDe driekoningentaart met frangipane wacht op u bij L’Atelier By {ville}, {prix} €."),
]
# Sam, 24/12/2026 : « tout les prix sont a 24.90 » — les gâteaux de Réveillon et la galette, dans les quatre magasins ; TF Buddy en a d'autres ce jour-là
# (gâteaux 19,90 à Corbais et Sombreffe, 26,00 à Gosselies ; galette 19,90 à Sombreffe). Les pains et les viennoiseries gardent leur prix TF Buddy.
PRIX_SAM = {i: 24.90 for i in (6700299, 6700154, 6700298, G)}
prix = {}
for s in SHOPS:
    cat = {q['id']: q for q in json.load(open(f"{D}/p{s['id']}.json"))}
    prix[s['id']] = {}
    for i in PRODUITS:
        v = PRIX_SAM.get(i, float(cat[i]['portion_price']))
        assert v > 0, (s['nom'], i)
        prix[s['id']][str(i)] = f"{v:.2f}".replace('.', ',')
def texte(post, s):
    L = s['langue']; nl = L == 'nl'
    liste = '\n'.join('– ' + PRODUITS[i][nl] + (': ' if nl else ' : ') + prix[s['id']][str(i)] + ' €' for i in post['produits'])
    url = f"https://webshop.atelierby.be/?shop={s['id']}"
    cmd = (('Bestel in de winkel of online: ' if nl else 'Commandez en boutique ou en ligne : ') + url) if s['webshop'] else ('Bestel in de winkel.' if nl else 'Commandez en boutique.')
    t = post['texte'][L].replace('{liste}', liste).replace('{prix}', prix[s['id']][str(post['produits'][0])]).replace('{ville}', s['nom']).replace('{commande}', cmd)
    assert '{' not in t and len(t.split('\n')[0]) <= 130, t
    return t + f"\n\n#latelierby #{s['nom']}"
for q in POSTS:
    for L in ('fr', 'nl'):
        v = q['visuel'][L]; mx = {'accroche': 40, 'titre': 45, 'bandeau': 52 if q['mise'] == 'mot' else 48}
        for k in mx: assert len(v[k]) <= mx[k], (q['id'], L, k, len(v[k]))
    q['textes'] = {s['id']: texte(q, s) for s in SHOPS}
    del q['texte']
json.dump({'source': 'Demande de Sam du 24/12/2026 ; noms, photos et prix lus chez TF Buddy le 24/12/2026, sauf les gâteaux de Réveillon et la galette : 24,90 € partout (Sam).', 'magasins': SHOPS,
           'produits': {str(k): {'fr': a, 'nl': b} for k, (a, b) in PRODUITS.items()}, 'prix': prix, 'posts': sorted(POSTS, key=lambda q: (q['jour'], q['heure']))},
          open('plan.json', 'w'), ensure_ascii=False, indent=1)
print(len(POSTS), 'posts ×', len(SHOPS), 'magasins')
