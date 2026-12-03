# Livraison : un assistant en tiroir pour chaque création

**Statut : validée et codée le 03/12/2026** (« ok valide, 1 cacher les inactives, 2 dernier arrêt, code-le »). Les
captures `code-*.png` montrent le code ; les captures numérotées sont la maquette.

Le 03/12/2026, après la mise en ligne de Livraison, Sam a demandé un champ Tournée dans « Nouveau site », puis :

- « je pas rajouter de api » (pas de nouvelle API) ;
- « utiliser seulement ce que permet le swagger » ;
- « faire un wizard pour chaque nouveau bureau - livraison - tournée en drawer côté droit s'ouvrant vers la gauche ».

Lecture retenue : les trois créations de Livraison (un bureau, un site de livraison, une tournée) deviennent chacune un
assistant par étapes, dans un tiroir à droite qui glisse vers la gauche. Le gabarit est celui de « Ajouter un bureau »,
qui est déjà un tiroir : titre, étape, barre des étapes, corps, pied avec Retour et Suivant. Les assistants s'enchaînent
comme la chaîne de TF Buddy : un bureau a un site, un site a une tournée. « Créer une tournée », depuis un bureau ou un
site, ouvre un second tiroir par-dessus le premier, un peu plus étroit. Quand on le ferme, on revient où l'on était.

| Capture | Ce qu'elle montre |
|---|---|
| `0-avant-apres.png` | Nouveau site, côte à côte : la fenêtre d'aujourd'hui et le tiroir proposé (étape 2) |
| `1-avant-nouveau-site.png` | aujourd'hui : une fenêtre au centre, sans tournée (elle se choisit ensuite dans la liste) |
| `2-avant-nouvelle-tournee.png` | aujourd'hui : l'assistant en quatre étapes, dans une fenêtre au centre |
| `3-avant-bureau-creer-tournee.png` | aujourd'hui : « Créer une tournée » depuis l'étape Sites du bureau, une fenêtre posée sur le tiroir |
| `4-apres-site-1.png` | Nouveau site, étape 1 · Le site : nom, adresse (TF Buddy propose les adresses), code postal, ville, temps sur place |
| `5-apres-site-2.png` | étape 2 · Tournée et bureau : les tournées en petit tableau (jours, créneau, arrêts), « Aucune pour l'instant », « Créer une tournée » ; le bureau livré à ce site |
| `6-apres-site-3.png` | étape 3 · Récapitulatif, puis « Créer le site » |
| `7-apres-nouvelle-tournee.png` | Nouvelle tournée : le même assistant en quatre étapes, dans le tiroir |
| `8-apres-bureau-creer-tournee.png` | Ajouter un bureau › Sites › « Créer une tournée » : le tiroir de la tournée sur celui du bureau |

## Ce qui part vers TF Buddy (seulement le swagger)

Aucune route nouvelle, ni au cockpit ni dans TF Buddy. Les routes de TF Buddy sont celles du swagger
(`test.tfbuddy.com/docs/openapi.json`) que le cockpit appelle déjà.

- **Nouveau site, avec une tournée** : un seul `POST …/franchise/delivery-routes/wizard`. Il reçoit la tournée (`route`,
  avec son `id` et sa `version`) et ses arrêts dans l'ordre (`sites`). Le nouveau site y figure en dernier, sans `id`, avec
  les champs suivants :
  - `name`, `address` ;
  - `postal_code`, `city`, `place_id`, `latitude`, `longitude` ;
  - `access_minutes`, `office_id`.

  Le swagger décrit ces arrêts avec les mêmes champs que `delivery-sites/save` : un arrêt sans `id` est un site créé. Le
  panel TF Buddy fait pareil (`delivery-route-builder.js`, « + nouveau site »). Le site et sa place dans la tournée partent
  ensemble : si TF Buddy refuse (tournée changée entre-temps, 409), rien n'est créé.
- **Nouveau site, sans tournée** : `POST …/franchise/delivery-sites/save`, comme aujourd'hui (`office_id` pour le bureau).
  Ce point de TF Buddy n'a pas de champ tournée.
- **Nouvelle tournée** : inchangé (`delivery-routes/save`, puis un `delivery-hub/schedule-save` par jour et un
  `closure-save` par fermeture ; l'aperçu par `delivery-routes/preview`).
- **Ajouter un bureau** : inchangé (`offices/onboard`) ; seule la tournée créée en chemin change de contenant.

Au cockpit, `POST /dashboard/livraison/site` prend en plus la tournée choisie. C'est un champ de plus sur une route qui
existe déjà.

## Tranché le 03/12/2026

1. **Tournées inactives : cachées.** L'étape 2 ne propose que les tournées actives. Une tournée créée en chemin et
   laissée inactive n'est pas choisie : l'étape le dit. Le serveur refuse aussi une tournée devenue inactive entre-temps
   (409, la page se relit).
2. **Place du site : le dernier arrêt.** Pas d'`optimize` : les autres arrêts gardent leur ordre. Le récapitulatif le
   dit (« le 5e, le dernier » quand la tournée a quatre arrêts).
3. **Au téléphone** : le tiroir prend toute la largeur ; le second tiroir recouvre le premier. Tant qu'un tiroir est
   ouvert, l'en-tête et les onglets du bas du dashboard s'effacent (ils en cachaient le titre et le pied, Retour et
   Suivant), et la phrase d'aide du pied aussi.

## Ce qui est codé

- **Nouveau site** (`livraison.js`, `tirSite`) : l'assistant en trois étapes, Le site → Tournée et bureau →
  Récapitulatif. Échap ferme le tiroir à l'étape 1 seulement. La modification d'un site garde sa fenêtre (`fenSite`).
- **Nouvelle tournée** (`clients.js`, `fenTournee`) : l'assistant en quatre étapes devient un tiroir, seul (Livraison ›
  Tournées) ou par-dessus un autre (« Créer une tournée » depuis Ajouter un bureau ou Nouveau site). Échap ferme la
  tournée seule, et seulement à son étape 1. Créée depuis Nouveau site, la tournée revient choisie, et l'itinéraire le
  dit : le nouveau site la rejoint en dernier arrêt.
- **Serveur** (`livraison.php`, `livNouveauSite`) : `POST /dashboard/livraison/site` prend `tournee`. Un seul
  `delivery-routes/wizard`, le nouveau site en dernier arrêt, sans `id`. `livDeplacer` (changer la tournée d'un site)
  refuse désormais, lui aussi, une tournée dont un arrêt ne se relit pas : le `wizard` remplace tous les arrêts, un
  arrêt oublié en serait retiré.

| Capture | Ce qu'elle montre |
|---|---|
| `code-1-site-etape-1.png` | Nouveau site, étape 1 · Le site, l'adresse proposée par TF Buddy |
| `code-2-site-etape-2.png` | étape 2 · les tournées actives seulement, Midi choisie, le bureau |
| `code-3-site-recapitulatif.png` | étape 3 · le récapitulatif : le 5e arrêt de Midi, le dernier |
| `code-4-site-cree.png` | le site créé, dans Midi, avec son bureau ; le message sous le titre |
| `code-5-tournee-sur-le-site.png` | « Créer une tournée » depuis l'étape 2 : le tiroir de la tournée par-dessus |
| `code-6-tournee-choisie.png` | la tournée créée revient choisie à l'étape 2 |
| `code-7-nouvelle-tournee.png` | Livraison › Tournées › « Nouvelle tournée », le tiroir seul |
| `code-8-bureau-creer-tournee.png` | Ajouter un bureau › Sites › « Créer une tournée », le tiroir par-dessus |
| `code-9-telephone.png` | au téléphone (390 × 844), l'étape 2 |

## Refaire les captures

```bash
php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
node panel/docs/maquettes/livraison-assistants/capturer-code.cjs   # le code, avec ses vérifications
node panel/docs/maquettes/livraison-assistants/capturer.cjs        # la maquette
```

Le banc simule TF Buddy (données fictives) et reçoit les écritures de Livraison et de Clients ; le reste est lu en
production, en lecture seule, et rien d'autre n'est envoyé. `capturer-code.cjs` vérifie ce qui part (un seul `wizard`,
le site en dernier, son bureau ; la tournée créée en chemin) et affiche `ok` ou `KO` par point.
