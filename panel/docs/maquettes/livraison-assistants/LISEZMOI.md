# Livraison : un assistant en tiroir pour chaque création

**Statut : maquette proposée le 03/12/2026, à valider.** Rien n'est codé.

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

## À trancher

1. **Tournées inactives** : l'étape 2 les montre (en clair, « inactive »). Y mettre un site le laisse « sans tournée
   active », en rouge dans la liste. Les montrer ou les cacher ?
2. **Place du site dans la tournée** : il devient le dernier arrêt. Livraison ne change pas encore l'ordre des arrêts
   d'une tournée (le panel TF Buddy le fait). Ou bien demander à TF Buddy d'optimiser l'ordre à la création ? Le
   paramètre `optimize` de `wizard` le permet, mais il peut alors déplacer les autres arrêts de la tournée.
3. **Au téléphone** : le tiroir prend toute la largeur, et le second tiroir recouvre le premier.

## Refaire les captures

```bash
php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
node panel/docs/maquettes/livraison-assistants/capturer.cjs
```

Le banc simule TF Buddy (données fictives). Le reste est lu en production, en lecture seule, et rien n'est envoyé. Les
écrans « après » sont les vrais écrans, retouchés dans la page.
