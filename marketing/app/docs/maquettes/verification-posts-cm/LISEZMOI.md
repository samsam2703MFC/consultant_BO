# Vérification des posts par le community manager de la marque (maquettes, 09/12/2026)

Demande de Sam : le community manager Trooper de la marque (poste MET-26) vérifie les posts, une fois par semaine
ou à chaque post émis. Chaque vérification est une mission Trooper.

- `1-post-verifie.png` : l'écran d'un post (`?ecran=social-post`) avec la vérification. On y voit le verdict, les
  8 contrôles, la correction proposée et la mission.
- `2-mission-reglages.png` : Contrôle des posts, onglet « Vérification automatique ». On y règle quand vérifier,
  quels posts, conseiller ou bloquer, ce qui est contrôlé et le rapport.
- `3-rapport-hebdo.png` : le rapport de la passe du lundi.
- `4-parcours.png` : la planche des trois écrans.

Le post de Halle est SUPPOSÉ. Le serveur 185.180.206.46 n'est pas joignable depuis la session, donc le vrai post
`troop-20261208-083938-1423a2` n'a pas été lu. Les deux écarts montrés sont des exemples :
« -20% op alle kerststronken » (prix) et « Tot 31 januari », alors que les gammes de fêtes finissent le 15/01.

Questions à valider :
1. Le déclenchement : à chaque post émis, la passe du lundi, ou les deux. Les deux sont proposés.
2. Le périmètre : posts de Trooper, posts du siège, posts des franchisés.
3. Conseiller (le post part quand même, le PDG confirme) ou bloquer. Conseiller est proposé.

Regénérer les captures : `node generer.cjs` (`SEUL=2-mission-reglages` pour un seul écran).
