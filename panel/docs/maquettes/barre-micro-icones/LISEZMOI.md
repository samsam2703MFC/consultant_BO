# La barre du haut : trois micro-icônes toujours visibles — maquette (05/12/2026)

Sam, le 05/12/2026 : « je ne vois pas dans le dashboard les vignettes concernant les royalties et le système de caisse
[…] je ne vois pas non plus le Stripe Connect », puis, à la question de vignettes toujours visibles : « oui toujours
visible (micro icône), fais un screenshot mockup ».

**Statut : maquette, en attente de validation. Rien n'est codé.**

## Aujourd'hui
`GET /dashboard/barre/alertes` (`panel/src/barre_tfb.php`, `barre.js`) : une ligne de texte devant Rechercher, seulement
quand il y a quelque chose à faire (licence pas active, redevances en retard ou à échéance dans les 7 jours), et
seulement avec le compte TF Buddy du magasin connecté. Tout à jour, ou pas de compte : rien à l'écran. Stripe n'y est pas.

## Proposé
Trois micro-icônes devant Rechercher, sur chaque page (à l'ordinateur ; le téléphone garde son rond « Plus ») :

| Icône | Ce qu'elle dit | Lu dans TF Buddy | Un clic ouvre |
|---|---|---|---|
| caisse | le système de caisse : la licence TF Buddy | `/panel/billing/status` | Réglages TF Buddy › Abonnement |
| pour-cent | les redevances | `/panel/royalties/billing-status` | Trésorerie › Redevances |
| carte | les paiements en ligne : Stripe Connect | `/panel/shops/{s}/webshop-stripe/status` | Boutique en ligne › Paiements |

- L'état par la couleur du trait, sans badge ni pastille : **vert** à jour, **or** bientôt ou à compléter (échéance dans
  les 7 jours, licence en essai, Stripe à compléter), **bordeaux** à traiter (retard, paiement échoué, compte bloqué),
  **gris** pas lu.
- Au survol (et au focus clavier) : une bulle, le nom, l'état en une ligne, où mène le clic.
- À traiter (bordeaux) : le texte d'aujourd'hui reste écrit devant les icônes. Bientôt (or) : l'icône seule, le détail
  dans la bulle (le texte gris d'aujourd'hui disparaît).
- Sans le compte TF Buddy du magasin : les trois icônes en gris ; un clic ouvre la connexion du compte.
- Une lecture de plus toutes les trente minutes (l'état de Stripe), avec les deux d'aujourd'hui. Rien n'est gardé.

Captures : `avant-<état>.png` (la vraie barre au banc, la réponse des alertes fixée par état), `apres-<état>.png` (les
icônes posées dans le DOM par `capturer.cjs`), `planche.png`. États : `a-jour`, `bientot`, `retard`, `sans-compte`.

## À décider
1. Trois icônes, ou deux (sans Stripe) ?
2. À jour : en vert (proposé), ou en gris foncé comme les autres icônes de la barre ?
3. Échéance proche : l'icône en or seule (proposé), ou garder aussi le texte ?

## Refaire les captures
En-tête de `capturer.cjs` (banc servi, TF Buddy simulé, données fictives).
