# Les cartes de visite, dans le Marketing du dashboard franchisé

**Statut : maquette, à valider (10/12/2026).** Rien n'est codé.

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
