# Proposer un horaire à partir des fiches (maquette, 29/12/2026)

Demande de Sam : « rajouter dans le Trooper RH une proposition d'horaire … sur la fiche rajouter les désidérata de chacun
(pas les weekends, pas les après-midis), ok pour travailler en équipe ou non, enfin on fout toutes les conditions. Puis en
fonction du CA, du jour, etc. ça nous pond un horaire ». Seul au comptoir : « Oui, si sa fiche le dit ».
**À valider : rien n'est codé.** La conception : `docs/superpowers/specs/2026-12-29-proposition-horaire-design.md`.

| Avant | Après | Ce qui change |
|---|---|---|
| `avant-1-fiche.png` | `apres-1-fiche-horaire.png` | la fiche d'une personne a un onglet « Horaire » : disponibilités (oui, à éviter, jamais), heures et jours par semaine, week-ends par mois, avec qui, seul·e au comptoir, ouvrir, fermer |
| `avant-2-partir-de-quoi.png` | `apres-2-partir-de-quoi.png` | l'assistant de la semaine a une première carte de plus, « Proposer un horaire » ; les deux autres restent |
| `avant-3-qui-adapter.png` | `apres-3-horaire-propose.png` | l'horaire proposé, corrigeable comme aujourd'hui ; un créneau que personne ne peut tenir reste vide, avec la raison |
| `avant-4-specialiste-rh.png` | `apres-4-specialiste-rh.png` | le Spécialiste R.H. répond à « Propose-moi l'horaire… » et ouvre l'horaire proposé |

**Comment elles sont faites.** `capturer.cjs` : le vrai dashboard, site assemblé servi en local, avec la fausse API des vidéos
(« Magasin démo », prénoms inventés) ; les écrans « après » sont posés par-dessus. L'horaire vient de `proposition.js`, un
prototype jetable : les conditions et les créneaux à tenir y sont inventés, le placement est vraiment calculé (27 créneaux
sur 28, un trou, un souhait pas tenu). Ce n'est pas le code à livrer.
