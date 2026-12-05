# La barre du haut : trois micro-icônes toujours visibles (05/12/2026)

Sam, le 05/12/2026 : « je ne vois pas dans le dashboard les vignettes concernant les royalties et le système de caisse
[…] je ne vois pas non plus le Stripe Connect », puis, à la question de vignettes toujours visibles : « oui toujours
visible (micro icône), fais un screenshot mockup ».

**Statut : maquette validée (« parfait ») et codée le 05/12/2026.** Voir « Code » en bas.

## Avant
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

## Décidé
Sam, devant la planche : « parfait ». Donc, comme proposé : trois icônes (Stripe compris) ; à jour en vert ; une échéance
proche = l'icône en or seule, sans texte.

## Code
- Serveur, `panel/src/barre_tfb.php` : `GET /dashboard/barre/alertes` rend en plus `etats`, toujours trois avec le compte
  du magasin, dans l'ordre licence, redevances, stripe : `{quoi, ton, titre, detail, aller}`, ton `ok` | `att` | `ko` |
  `faible` (pas lu). `barEtatLicence`, `barEtatRedevances` (la règle des alertes : une alerte donne le ton et le texte,
  son absence dit « à jour »), `barEtatStripe` (`btqStripeDe` ; jamais le code brut de Stripe). Une lecture muette met
  son icône en gris, les autres restent dites. `alertes` garde son contrat : le téléphone (« Plus ») et un onglet ouvert
  avant la mise en ligne le lisent encore. Sans le compte du magasin : `alertes` et `etats` vides, en silence.
- Écran, `barre.js` (`etats()`, le geste `etat`) et `barre.css` (`.bar-ets`, `.bar-e`, `.bar-e-b`) : la bulle est dans le
  bouton, ouverte au survol et au focus par la feuille de style seule. Deux écarts avec la maquette, imposés par les
  règles de la barre (test D1) : pas d'ombre sous la bulle (une bordure), le titre en 700 (la maquette avait 500).
  Sans compte, un clic ouvre la connexion puis tout se relit.
- Tests : `php panel/bin/tests_barre.php` (les trois états, la route, l'écran).
- Le vrai code au banc : `node panel/docs/maquettes/barre-micro-icones/capturer.cjs code` — les quatre états (la réponse
  de la route dans la forme du serveur) et le banc tel quel de bout en bout : couleurs, texte gardé seulement en bordeaux,
  bulle au survol et au clavier, dans l'écran, le clic vers les trois pages, la connexion sans compte. Captures
  `code-<état>.png`, `code-banc.png`, `planche-code.png`.
- Pas vérifié : avec les vraies réponses de TF Buddy (les routes `/panel/*` demandent le compte d'un magasin).

## Refaire les captures
En-tête de `capturer.cjs` (banc servi, TF Buddy simulé, données fictives).
