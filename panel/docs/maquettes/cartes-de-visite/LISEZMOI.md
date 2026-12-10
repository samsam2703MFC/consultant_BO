# Les cartes de visite, dans le Marketing du dashboard franchisé

**Statut (10/12/2026)** : la page est **validée et codée** (Sam : « Oui code A » : variante A, le logo choisi par le
magasin, les coordonnées en lecture). Une **seconde maquette, à valider**, y ajoute la couleur, la police du nom et une
illustration de la médiathèque (section « Maquette 2 » plus bas) : rien de cette seconde maquette n'est codé.

Le 10/12/2026, Sam : « rajouter le générateur de cartes de visite dans le dashboard franchisé ». Le générateur existe
dans l'application Marketing (Imprimés › Cartes de visite, vue Réseau, 27/11/2026 :
`marketing/app/src/views/catalogue/BusinessCards.tsx`, `docs/DONNEES-IMPRESSION.md` §12). Le dashboard en reçoit la même
carte, pour le seul magasin ouvert.

## Les captures

| Capture | Ce qu'elle montre |
|---|---|
| `0-avant-apres.png` | les deux côte à côte |
| `1-avant.png` | le vrai dashboard en ligne (lecture seule), Gosselies, Marketing › QR codes |
| `2-apres.png` | l'entrée « Cartes de visite » au bout du groupe Marketing (cadre orange : le nouveau) et sa page : recto couleur, QR du webshop |
| `3-apres-papier-maps.png` | la même page, recto papier, QR Google Maps |
| `4-planche-recto.png`, `4-planche-verso.png` | la planche A4 de l'imprimante du magasin (2 × 5 cartes, recto puis verso) |

Les coordonnées sont les vraies de Gosselies (TF Buddy, fiche du magasin ; `donnees.json`). Deux choses diffèrent de la
vraie carte : **le logo** est celui du dashboard (celui du magasin, choisi dans le Marketing, n'a pas pu être lu : le
Marketing n'a pas répondu) et **les couleurs** sont celles de la marque (Ruby, crème, Abricot), pas la charte publiée.

## La page

- Recto et verso à l'échelle, à côté les choix : recto Couleur / Papier, QR Webshop / Google Maps / Aucun, langue,
  horaires, nom du magasin sous le logo (les mêmes que dans le Marketing).
- Deux sorties : **Planche A4 · 10 cartes** (l'imprimante du magasin, recto verso bord long, à 100 %) et **PDF pour
  l'imprimeur** (3 mm de fond perdu, traits de coupe).
- Rien ne se saisit : les coordonnées sont celles de la fiche du magasin ; une erreur se signale au siège.
- Pas au téléphone, comme le reste du Marketing.

## À trancher

1. **Où** : A, une entrée « Cartes de visite » au bout du groupe Marketing (la maquette) ; ou B, un onglet de Mon catalogue.
2. **Le logo du magasin** : le franchisé peut-il le choisir ici (le même champ que ses catalogues, tenu par magasin), ou
   le lit-il seulement, le siège le choisissant dans le Marketing ? Sans logo, pas de carte imprimable (règle du Marketing).
3. **Les coordonnées** en lecture, avec « la signaler au siège » : d'accord ?

## Le code prévu (après accord)

- Marketing (`marketing/app/`) : une route d'intégration, `GET …/integration/marketing/shops/{shopId}/business-card`
  (la ligne de la boutique telle que la lisent les cartes du Marketing, et les couleurs de la charte publiée), jeton de service.
- Cockpit : le relais dans `panel/src/catalogues_magasin.php` (`GET /dashboard/catalogues/carte-visite`), la page
  `panel/public/dashboard/cartes.js` + `.css` (le dessin de la carte repris de `business-card-pages.css`, les deux sorties
  par la fenêtre d'impression du navigateur), la vue `cartes` dans `dashboard.js`, `RQ_ONGLETS`, tests.

Captures : `php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &`, puis
`node panel/docs/maquettes/cartes-de-visite/capturer.cjs`.

## Code (variante A, validée le 10/12/2026)

- Marketing v1.33 : `GET` et `PUT …/integration/marketing/shops/{shopId}/business-card` (la ligne de la boutique telle que
  la lisent les cartes du Marketing, les couleurs de la charte publiée ; le PUT n'écrit que `logoMediaId`, une image de la
  médiathèque du réseau ou de la boutique, ou null). OpenAPI `catalogues.yaml` 1.33.0, registre § 14.z, `smoke.php`.
- Cockpit : le relais `GET|PUT /dashboard/catalogues/carte-visite` (`panel/src/catalogues_magasin.php` ; un Marketing
  d'avant la v1.33 : « mise à jour à déployer ») ; la page `panel/public/dashboard/cartes.js` + `cartes.css` ; la vue
  `cartes` au bout du groupe Marketing (`dashboard.js`). Tests : `php panel/bin/tests_cartes_visite.php` (le relais face à
  un Marketing simulé, puis la page).
- Captures du code au banc (`capturer-code.cjs` : la vraie page, les lectures du cockpit en ligne, la carte rendue par le
  banc avec les vraies coordonnées et le vrai logo de Gosselies, rien n'est écrit) : `code-1-sans-logo.png`,
  `code-2-choisir-logo.png`, `code-3-couleur-webshop.png`, `code-4-papier-maps-nl.png`. Les captures des deux
  impressions (fenêtre d'impression) ne se font pas encore au banc : la fenêtre se ferme sous Playwright.
- Livraison : le Marketing (v1.33) avant ou avec le cockpit ; une ligne dans `marketing/app/deploy.trigger` et dans
  `shared/deploy.trigger` (pas encore faite : pas demandée).

## Maquette 2 : couleur, police du nom, illustration (à valider)

Le 10/12/2026, Sam : « rajouter comme dans les catalogues, choix des couleurs et type de typo, rajouter une illustration de
la médiathèque », « faire un mockup screenshot ». Sur la vraie page codée (`maquette-options.js`, `.css`, posés par
`capturer-options.cjs`), les ajouts cadrés en orange :

| Capture | Ce qu'elle montre |
|---|---|
| `0b-avant-apres-options.png` | la page codée et la maquette, côte à côte |
| `5-apres-motif-recto.png` | couleur Principale, police Vank, l'illustration « Motif » au recto, en filigrane dans le coin |
| `6-apres-choisir-illustration.png` | le choix de l'illustration dans la médiathèque du réseau et du magasin |
| `7-apres-papier-accent-manuscrite.png` | recto papier, couleur Accent, police manuscrite, « Saint-Nicolas » au verso |
| `8-apres-encre-gotham-galette.png` | couleur Encre, police Gotham, « Galette des rois » au recto |
| `0c-avant-apres-lignes.png` | les lignes de la carte : toutes allumées, puis téléphone et webshop éteints (`9-avant-lignes.png`, `9-apres-lignes.png`) |

- **Couleur** : les couleurs de la charte publiée (Principale, Accent, Encre), comme les textes des pages de la marque
  des catalogues. Elle colore le fond du recto couleur, le nom, l'adresse du webshop, le libellé du QR et l'illustration ;
  le logo du magasin garde ses couleurs sur le papier.
- **Police du nom** : Vank, Gotham ou la manuscrite (Playwrite), les trois polices des catalogues. Elle vaut pour le nom
  au verso et le nom sous le logo ; le reste du texte reste en Gotham.
- **Illustration** : une image de la médiathèque (les dessins au trait du réseau : Motif, Saint-Nicolas, Galette des
  rois…), reprise à la couleur de la carte ; au recto en filigrane dans le coin, ou au verso au-dessus du QR.

- **Lignes de la carte** (Sam, 10/12/2026 : « rajouter un toggle sur les lignes non obligatoires ») : une liste des lignes
  avec leur valeur. Le nom et l'adresse sont toujours imprimés (« toujours »). Les autres ont l'interrupteur du design system
  (`.switch`) : nom sous le logo, téléphone, téléphone 2, e-mail, horaires, adresse du webshop. Elle remplace les deux
  cases « Horaires » et « Nom du magasin sous le logo ». Une ligne vide dans la fiche n'a pas d'interrupteur : elle ne
  s'imprime pas. Une ligne éteinte ne compte plus dans « Inconnu, donc non imprimé ».

À trancher :

1. Les trois choix, d'accord tels quels ?
2. **Gardés** avec la carte du magasin (le Marketing les enregistre, comme le logo : il faut une évolution de sa route,
   v1.34) ou **choisis à chaque impression** (rien n'est gardé, comme la langue aujourd'hui) ?
3. L'illustration : les deux places (recto en filigrane, verso au-dessus du QR), ou une seule ?
4. Les lignes obligatoires : le nom et l'adresse seulement ?
