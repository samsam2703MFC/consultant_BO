# Proposer un horaire à partir des fiches (29/12/2026)

Demande de Sam : « rajouter dans le Trooper RH une proposition d'horaire … sur la fiche rajouter les désidérata de chacun
(pas les weekends, pas les après-midis), ok pour travailler en équipe ou non, enfin on fout toutes les conditions. Puis en
fonction du CA, du jour, etc. ça nous pond un horaire ». Seul au comptoir : « Oui, si sa fiche le dit ».
**Validé par Sam le 29/12/2026 (« Coder la maquette »), codé le même jour.** La conception : `docs/superpowers/specs/2026-12-29-proposition-horaire-design.md`.

| Avant | Après | Ce qui change |
|---|---|---|
| `avant-1-fiche.png` | `apres-1-fiche-horaire.png` | la fiche d'une personne a un onglet « Horaire » : disponibilités (oui, à éviter, jamais), heures et jours par semaine, week-ends par mois, avec qui, seul·e au comptoir, ouvrir, fermer |
| `avant-2-partir-de-quoi.png` | `apres-2-partir-de-quoi.png` | l'assistant de la semaine a une première carte de plus, « Proposer un horaire » ; les deux autres restent |
| `avant-3-qui-adapter.png` | `apres-3-horaire-propose.png` | l'horaire proposé, corrigeable comme aujourd'hui ; un créneau que personne ne peut tenir reste vide, avec la raison |
| `avant-4-specialiste-rh.png` | `apres-4-specialiste-rh.png` | le Spécialiste R.H. répond à « Propose-moi l'horaire… » et ouvre l'horaire proposé |

**Comment elles sont faites.** `capturer.cjs` : le vrai dashboard, site assemblé servi en local, avec la fausse API des vidéos
(« Magasin démo », prénoms inventés) ; les écrans « après » sont posés par-dessus. L'horaire vient de `proposition.js`, un
prototype jetable : les conditions et les créneaux à tenir y sont inventés, le placement est vraiment calculé (27 créneaux
sur 28, un trou, un souhait pas tenu). Ce n'est pas le code livré.

## Le vrai écran (`code-*.png`)

`capturer-code.cjs` : le dashboard codé et le vrai calcul (`panel/src/equipe_horaire.php`, par
`panel/tools/videos/horaire_demo.php`), avec les mêmes prénoms inventés. Une épreuve par situation ; `CAPTURES=1` refait les
images, `SCENE=1` à `5` n'en joue qu'une partie.

| Capture | Ce qu'on voit |
|---|---|
| `code-1-fiche-horaire.png` | l'onglet « Horaire » de la fiche |
| `code-2-partir-de-quoi.png` | la première carte de l'assistant |
| `code-3-horaire-propose.png`, `code-3b-choisir.png`, `code-3c-absente.png` | l'horaire proposé ; quelqu'un choisi pour le créneau vide ; une absence, l'horaire refait |
| `code-4-verifier.png` | la dernière étape, avant d'écrire dans TF Buddy |
| `code-5-deja-remplie.png`, `code-6-fiches-vides.png` | une semaine déjà tenue ; aucune fiche remplie |
| `code-7-telephone.png` | l'horaire proposé au téléphone |
| `code-8-specialiste-rh.png` | la réponse du Spécialiste R.H. |
| `code-9-jour-ferie.png` | un jour férié : « Le magasin ferme » le retire du calcul et du budget |
| `code-10-a-revoir.png` | « à revoir » : qui reste seul·e au comptoir, ou personne |

Écarts avec la maquette : « Propose-moi l'horaire de la semaine prochaine » est la première des questions toutes prêtes du
Spécialiste R.H. ; les chiffres viennent du vrai calcul (budget 146–171,5 h, 18,4 %).
