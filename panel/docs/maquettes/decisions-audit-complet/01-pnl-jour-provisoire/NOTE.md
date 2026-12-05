# 01 · Le P&L court de la journée, avant la fermeture

**Décision de Sam.** « oui : « provisoire » jusqu'à la fermeture, frais au prorata des heures d'ouverture écoulées »
(part 1, A4).

**Aujourd'hui.** La carte « Le P&L court de la journée » (`cascade(m, d)`, `panel/public/dashboard/dashboard.js:9196` ;
Opérationnel, Chiffres › Jour et le résultat du jour au téléphone, `maHerosExp`) rend la ligne du magasin de
`/exploitation/jour` (`exJourCalcul`, `shared/src/endpoints.php`), calculée par `phPnl` (`shared/src/pnl_ht.php`) :
résultat = marge brute − invendus − personnel − frais.

| Poste | D'où il vient aujourd'hui (`endpoints.php:2461-2479`) | Proratisé ? |
|---|---|---|
| Frais | `shop_cost` du daily-summary du jour, sinon frais du mois ÷ jours ouverts | non : la journée entière |
| Personnel | `labour.value` de `/consultant/shops/{id}/pnl` (aujourd'hui seulement), sinon personnel du mois ÷ jours ouverts | non |

À 11 h 07, le CA de la matinée paie donc les frais (et le personnel) de toute la journée : `avant.png`, − 284 €.

**Les heures d'ouverture.** Elles sont déjà dans la réponse : `ouvertureHabituelle` et `fermetureHabituelle`
(`endpoints.php:2606-2611`), les heures où ce jour de semaine fait au moins 1 % de ses ventes (le profil horaire,
`profilHeureLire`, rebâti chaque semaine), à l'heure de Bruxelles. Trooper les lit déjà (`trooper/src/jauges.php:902`).
Le dashboard ne les lit pas. Il n'y a pas d'horaire du magasin saisi : ceux de `panel/src/boutique_tfb.php` sont les
horaires de retrait du webshop.

**Proposé.** Aujourd'hui seulement, tant que l'heure de Bruxelles est avant `fermetureHabituelle` :
- part = (maintenant − ouverture) ÷ (fermeture − ouverture), de 0 à 1 ; frais retirés = frais du jour × part ;
- à côté de « = Résultat hors TVA », le mot « provisoire », en gris (pas un badge) ;
- sous « − Frais généraux hors TVA » : « seuil 13,5 % · 34 % de la journée » ; à droite : « 250 € à la fermeture Frais ▸ » ;
- à la fermeture, et pour toute date passée : l'écran d'aujourd'hui, sans le mot (`apres-fermeture.png`).

Exemple calculé (`calcul.php`, le vrai `phPnl` ; `calcul.json`) : magasin de démo, 11 h 07, ouvert de 7 h à 19 h, soit
4 h 07 sur 12 h = 34,3 %. Frais d'un jour 250 € HT ; personnel du jour 511 € au planning, dont 200 € d'heures faites.

| | Personnel | Frais | Résultat |
|---|---|---|---|
| Aujourd'hui | 511 € | 250 € | − 284 € |
| A · les frais au prorata (la décision à la lettre) | 511 € | 86 € | − 119 € « provisoire » |
| B · les frais au prorata, le personnel des heures faites | 200 € | 86 € | + 191 € « provisoire » |
| Après la fermeture (19 h 05) | 511 € | 250 € | + 506 € |

**Recommandation : B.** Avec A, le personnel de toute la journée reste retiré : le résultat de 11 h 07 est encore une
perte alors que la journée est en avance. B compte le personnel comme les frais, à l'heure dite : les heures déjà
faites des salariés au planning (`planning[]` de la même réponse : `debut`, `fin`, `cout`, sans les franchisés ni les
absences, comme `planningCout`). Sous « − Personnel » : « cible 17,0 % · heures faites » ; à droite : « 511 € à la
fermeture ». Sans planning : le personnel du jour × part.

**À coder.**
- `shared/src/endpoints.php`, `exJourCalcul` : la part et les deux montants avant `phPnl` (ligne 2489 ; les heures habituelles, lues plus bas, sont à lire avant), et quatre champs
  de plus dans la ligne : `provisoire`, `provisoirePart`, `overheadJour`, `labourJour`. Deux fonctions pures à côté de
  `phPnl` (`shared/src/pnl_ht.php`) : la part de la journée, le personnel des heures faites.
- `panel/public/dashboard/dashboard.js`, `cascade` : le mot et les deux lignes de note quand `m.provisoire`.
- Aucune lecture de plus dans TF Buddy, aucune écriture, rien de gardé au cockpit.

**Tests.** `panel/bin/tests_pnl_ht.php` : 11 h 07 entre 7 h et 19 h → 34,3 % ; avant l'ouverture → 0 ; à la fermeture
et après → 1, pas « provisoire » ; une date passée → jamais « provisoire » ; sans heures habituelles → pas de prorata ;
le personnel des heures faites sur le planning de l'exemple → 200,23 €. À l'écran : `capturer.cjs` (banc 8710).

**Incertain.**
- **`labour.value` à 11 h** : toute la journée planifiée, ou les heures déjà faites ? Le commentaire du code dit
  « mesurée en direct » ; le relevé de l'audit (11 h 18) va vers la journée entière. À lire en réel par la session
  principale (`GET /consultant/shops/{id}/pnl` un matin, à comparer au `planningCout` de `/exploitation/jour`). Si ce
  sont déjà les heures faites, A et B donnent le même écran.
- La fermeture est l'heure **habituelle** du profil, pas un horaire saisi : un jour de fermeture avancée garde le mot
  jusqu'à l'heure habituelle. Un magasin sans profil (neuf) : pas de prorata ; je propose « provisoire » jusqu'à minuit.
- Les autres lecteurs de `/exploitation/jour` (le résultat au téléphone, `resultat-mobile`, Trooper) recevront le
  résultat provisoire : le mot est à y écrire aussi, ou le champ `net` reste celui d'aujourd'hui et le provisoire va
  dans un champ à part. À trancher au moment de coder.
- Les images : la fausse API des vidéos compte le personnel et les frais en % du CA ; la ligne du magasin est réécrite
  (planning de la journée, 8 400 € de frais au mois sur 30 jours) pour reproduire ce que rend le serveur.
