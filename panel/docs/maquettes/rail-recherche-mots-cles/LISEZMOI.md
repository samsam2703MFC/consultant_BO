# Recherche du rail : les mots qu'on tape vraiment — maquette (05/12/2026)

Sam, le 05/12/2026 : « je ne vois pas dans le dashboard les vignettes concernant les royalties et le système de caisse
[…] je ne vois pas non plus le Stripe Connect », puis « je ne voyais pas dans le search bar ».

**Statut : codé le 05/12/2026** (Sam : « c'est bon push online », la proposition telle quelle). Le code :
`panel/public/dashboard/dashboard.js` (`RQ_ONGLETS` et ses mots-clés, `rqIndex`, `rqTrouver`, `rqListe`, `rqOuvrir`),
`dashboard.css` (`.rq-mot`). Captures du code : `code-<mot>.png`. `node capturer.cjs code` (banc servi, voir l'en-tête)
tape dans la vraie case et vérifie : chaque mot de la planche, « frais », « stripe connect », « systeme de caisse » sans
accent, « abonnement » et « per » inchangés, le gras du mot-clé, Entrée sur « royal » (Trésorerie › Redevances), « frais »
depuis la Trésorerie, « stripe » (Boutique en ligne › Paiements), un clic sur « licence » (Réglages TF Buddy › Abonnement).

## Constaté
Les trois écrans existent et sont en ligne (Trésorerie › Redevances, la roue › Abonnement, Boutique en ligne ›
Paiements). La case « Aller à une page… » (`rqTrouver`, `panel/public/dashboard/dashboard.js`) ne les trouve pas :

- les onglets de la Trésorerie (Redevances, Frais) ne sont pas dans `RQ_ONGLETS` ;
- la recherche ne compare que le libellé de la page ou de l'onglet : « royalties », « stripe », « licence »,
  « système de caisse » ne sont écrits dans aucun libellé.

Avant (la vraie case, au banc) : `avant-redevances.png`, `avant-royalties.png`, `avant-stripe.png`,
`avant-licence.png` → « Aucune page » ; `avant-caisse.png` → Caisse, En caisse.

## Proposé
1. **Redevances** et **Frais** entrent dans la liste, comme les onglets des autres pages (la page en gris à droite).
2. Des **mots-clés** sur quelques entrées, jamais affichés tant qu'ils ne servent pas :
   - Redevances : « royalties » ;
   - Paiements (Boutique en ligne) : « Stripe Connect » ;
   - Abonnement (Réglages TF Buddy) : « licence », « système de caisse ».
3. Une ligne trouvée par un mot-clé a deux étages, comme la ligne « Chercher dans TF Buddy » : le libellé, puis dessous,
   en gris, le mot-clé (la partie tapée en gras) et la page. Pas de badge.
4. L'ordre ne change pas : ce qui est trouvé par son libellé d'abord, les mots-clés ensuite (« caisse » : Caisse, En
   caisse, puis Abonnement).

Après (la même case, la liste proposée posée dans le DOM par `capturer.cjs`) : `apres-*.png`. Planche : `planche.png`.

Rien n'est lu au serveur ; aucun écran ne change en dehors de la liste de la recherche.

## Hors de cette maquette
- Des vignettes toujours visibles pour la licence et les redevances (aujourd'hui : une ligne de texte en haut, seulement
  quand il y a quelque chose à faire, compte du magasin connecté) : à décider à part.
- Le retour de Stripe (404 en ligne, audit complet du 05/12/2026, part 8, B1) : laissé de côté (« tout sauf Stripe »).

## Refaire les captures
En-tête de `capturer.cjs` (banc servi, TF Buddy simulé, données fictives).
