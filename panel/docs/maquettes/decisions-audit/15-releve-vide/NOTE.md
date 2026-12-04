# 15 · Proposer un relevé de concurrent vide ? (part 7, D5)

**Rien à coder : on garde la recopie seule** (option B ci-dessous). Le relevé vide reste en maquette (`apres.png`, `apres-suite.png`).

**Question** : « Nouveau relevé » ne fait que recopier le dernier relevé. Faut-il y ajouter « Relevé vide » ?

**Panel TF Buddy** (`views/benchmark/observation/overview_by_competitor.twig:335-355`) : le modal « Nouvelle observation »
demande une date, une note et un mode. « Créer une observation vide » est choisi **par défaut**, l'autre mode est « Cloner la
dernière ». Le panel ouvre ensuite la page des prix (`:432`), où ils s'ajoutent un par un.
**Le dashboard** : `wr_concurrents_releve` (`panel/src/concurrents_tfb.php:366-422`) recopie seulement. Le premier prix se pose
par « + Relevé terrain » (`consultant/src/benchmark.php:1080-1147`), qui crée au besoin le concurrent et le relevé du jour. Dans
un relevé ouvert (`concurrents.js:150-175`), on corrige ou on supprime un prix, on ne peut pas en ajouter.
**Options** : A, comme le panel : « Recopier · Relevé vide », puis « Ajouter un prix » dans le relevé. B, rien.
**Recommandation : B.**
- « + Relevé terrain » crée déjà un relevé avec son premier prix ; la recopie couvre les suivants.
- Un relevé vide abandonné deviendrait le « dernier relevé » (`concurrents_tfb.php:94`) : le concurrent paraîtrait à jour, sans prix.
- La recopie suivante serait alors refusée : « n'a plus de prix à recopier » (`:392`).

**Plan si A** :
- `concurrents_tfb.php:371` : `mode=vide`, qui fait seulement le POST `/competitors/{c}/observations`, même sans relevé.
- Une route `POST /dashboard/concurrents/prix` : `…/observations/{o}/items`, avec les contrôles de `:264-297`.
- `concurrents.js:103, 111-118, 150-175` : le choix du mode, « Nouveau relevé » même sans relevé, « Ajouter un prix ».
- Les tests (`tests_concurrents.php`) et le banc (`concurrents_sim.php`).
**Incertain** : les créations ne se vérifient qu'au banc (ce sont des écritures chez TF Buddy). Avec B, un produit vu en plus ne
s'ajoute pas au relevé recopié : « + Relevé terrain » le met dans le relevé du jour.
