# Correctifs de l'audit complet, part 2 : Mon équipe

**05/12/2026 · part 2 (Mon équipe) · 30 faits (17 B, 7 D, 5 A, 1 constat en passant), 0 pas fait, 2 à décider (A1 ; la rechute de B1). B4 passé : déjà corrigé et en ligne (`profilEquipeRefus`).**

Tout est essayé au banc (TF Buddy simulé, ports 8720 / 8820 / 8920, données fictives) et dans la base de TEST `cockpit_test_p2`.
Rien n'est parti vers le vrai TF Buddy ni vers le cockpit en ligne : Playwright coupait toute requête hors de 127.0.0.1.
Toute écriture du planning reste au compte du magasin (`eqpBonMagasin` puis `eqpEcrire`), comme le veut la décision du 04/12.
Aucun fichier partagé n'est modifié : tout est sous `panel/`.

Captures : `2-<id>-<sujet>-avant.png` et `-apres.png` dans ce dossier. Elles sont prises au banc, en `deviceScaleFactor: 2`, recadrées.

## Le tableau

| Point | État | Ce qui change | Fichiers | Preuve |
|---|---|---|---|---|
| B1 | fait | Le jour d'une maladie se compte depuis le début de l'incapacité. Un certificat qui commence au plus le lendemain du précédent en est la suite (`eqaDebutChaine`). Ce calcul vaut à la pose, au planning (`eqaJours`) et dans la fenêtre (`absDebut`). | `src/equipe_absences.php`, `src/equipe.php`, `public/dashboard/equipe.js` | Tests B1 (12 cas). Captures `2-B1-prolongation` : 758 € à 100 % devient 651 € à 85,88 %, avec la note « le lun 14 est son 8e jour ». Une maladie de 30 jours prolongée passe à la mutuelle dès le 31e jour. |
| B2 | fait | Dans l'assistant, un absent garde son coût s'il est payé : ses services restent au planning et entrent dans le budget. À la création, ils sont créés et son absence est posée (POST `/dashboard/equipe/absence`, au compte du magasin). | `equipe.js`, `equipe.css` | Captures `2-B2-assistant-qui` et `2-B2-assistant-chiffre`. Avant : « 16,3 % dans la cible ». Après : « 44,5 h de trop, dont 758 € d'absences payées, 23,4 % ». Au banc : semaine/creer, absence (6 lignes en base), tâches. |
| B3 | fait | Heures et coût compte les absences payées. Les heures sont pondérées par la part du magasin, et la note dit « X h d'absence payée ». | `equipe.js` | Captures `2-B3-fiche-heures-cout` : 160 h et 2 528 € deviennent 208 h et 3 286 €, comme la vue Mois. La semaine du 14 passe de « — » à 48 h et 758 €. |
| B4 | passé | Déjà corrigé et en ligne (`profilEquipeRefus`). | — | — |
| B5 | fait | « Retirer de l'horaire » ne supprime plus que les services à venir (`eqpAVenir`, heure de Bruxelles). La réponse rend `passes`, et la question comme le message les disent. | `src/equipe.php`, `equipe.js` | Tests B5. Au banc, le samedi 05/12 : avant, 6 DELETE du 30/11 au 06/12 ; après, un seul (`DELETE /schedule/26120661`), avec « 1 service à venir supprimé ; 5 services passés gardés ». Capture `2-B5-retirer-semaine-apres` (avant : la boîte native, qui ne se capture pas). |
| B6 | fait | Le levier du budget prend le coût moyen des seules heures payées (taux > 0), et le texte le dit (`heuresBudget`). Les heures à 0 €/h restent dans les heures. | `equipe.js` | Captures `2-B6-budget-levier` : « −65,5 h au coût moyen de 10,42 €/h » devient « −44 h au coût moyen des heures payées, 15,44 €/h ». Test chiffré : 153,3 h au lieu de 170 h. |
| B7 | fait | « Revenir à la matrice de départ » remplit seulement la fenêtre, avec `matriceDepart` rendu par le serveur. Ensuite, « Enregistrer » enregistre et « Annuler » garde l'actuelle. | `src/equipe.php`, `equipe.js` | Tests B7. Captures `2-B7-matrice-depart`. Au banc, le serveur reste inchangé après « départ » puis Annuler. |
| B8 | fait | Le nom et le nom affiché vides sont refusés, comme le prénom. | `src/equipe_fiche.php` | Tests B8. Avant : `PATCH /employees/{id} {"display_name":""}` partait. Après : 422 « le nom affiché ne peut pas être vide », et rien ne part. |
| B9 | fait | Selon le cas, le texte dit « pas de CA prévu cette semaine » ou « la semaine n'est pas lue ici ». | `equipe.js` | Captures `2-B9-semaine-sans-ca`. |
| B10 | fait | Le message nomme ce qui ne tient pas : le créneau, la lettre, la semaine (`eqpMatriceValide($m, $err)`). | `src/equipe.php` | Tests B10 (6 messages). Captures `2-B10-matrice-creneau` : « le matin finit à 05:00, avant son début (06:00) ». |
| B11 | fait | Le refus du serveur est gardé (`F.refus`) dans les trois fenêtres de `personnel.js`. | `public/dashboard/personnel.js` | Test B11. Captures `2-B11-autre-magasin` : « Le compte TF Buddy connecté est celui d'un autre magasin… ». |
| B12 | fait | « Statut gardé au cockpit : … » s'affiche dans la fiche, plus derrière son voile. | `equipe.js` | Captures `2-B12-statut`. |
| B13 | fait | Un clic sur le voile ou Échap demande confirmation si quelque chose est saisi (`absSig`, `absFermer`). | `equipe.js` | Captures `2-B13-voile-absence`. |
| B14 | fait | Pour la matrice et le roulement, le message est fixe (« la base du cockpit ne répond pas, réessayez dans un instant ») et le détail va au journal du serveur. La synchro du planning fait de même. | `src/equipe.php`, `src/planning_sync.php` | Tests B14. Avant : 503 `{"error":"la matrice ne s'enregistre pas : SQLSTATE[HY000] …"}`. Après : 503 avec le message fixe, et `SQLSTATE` seulement dans `error_log`. |
| B15 | fait | Les lectures du planning et des tâches sont limitées à un an (`eqpDansLAn`). Retirer de l'horaire et poser des tâches sont limités à la période d'un mois avant à quatre mois après, comme les autres écritures. | `src/equipe.php` | Tests B15. Avant : `GET …/planning?du=2029-…` en 200 (7 lectures à TF Buddy). Après : 422 « du : à un an au plus d'aujourd'hui », et rien n'est lu. |
| B16 | fait | Sous 480 px : les motifs sur une colonne, les cartes de l'assistant sur deux colonnes, les jours sur deux rangées, le tableau qui défile, le pied qui passe à la ligne. | `public/dashboard/equipe.css` | Captures `2-B16-mobile-absence` et `2-B16-mobile-assistant` : au banc, 260/260 et 280/280 px, plus rien ne déborde. |
| B17 | fait | Élision devant une voyelle (`deNom`) : « d'Emma », « le PIN d'Anna », partout où un prénom suit « de » (fiche, planning, absence, accès). | `equipe.js`, `personnel.js` | Captures `2-B17-elision` : « L'ABSENCE D'EMMA ». |
| B18 | fait | La fenêtre est effacée puis réécrite dans une seule transaction. Le DELETE ne vise que les magasins relus, et une panne remet l'ancienne fenêtre (`rollBack`). | `src/planning_sync.php` | `tests_planning_sync.php` (SQLite, 12 cas). Essai MariaDB dans `cockpit_test_p2`, processus tué au milieu : voir « B18 dans la base de TEST » ci-dessous. |
| D1 | fait | Les paliers ont un fond teinté de leur état (`--prize-soft`, `--stop-soft`, encre teintée) au lieu d'un aplat sous du blanc. Le point de 8 px de la vue Mois garde sa couleur pleine. | `equipe.css` | Visible dans `2-X1-bloc-absences-apres`, `2-B1-prolongation-apres`, `2-B2-assistant-chiffre-apres` et `2-B16-mobile-assistant-apres`. |
| D2 | fait | La bulle du budget et « trop court » ont un fond teinté. | `equipe.css` | Captures `2-D2-bulle-trop-court`. |
| D3 | fait | Les six `window.confirm` sont remplacés par la `.confirm` du design system (`confirmer`). Elle se ferme par Échap ou par le voile, et le focus va à Annuler. | `equipe.js`, `equipe.css` | Test de lecture du code. Capture `2-B5-retirer-semaine-apres` (la question, au banc). |
| D4 | fait | Plus de badge : « à compléter », « (test) », « à remplacer » et les trous de l'assistant se disent par la couleur du texte. | `equipe.js`, `equipe.css` | Captures `2-D4-a-completer`, `2-D4-shift-maker-test` et `2-D4-a-remplacer`. |
| D5 | fait | Un seul primaire par zone : « Fiche complète », « Lancer l'assistant » et « Assistant de la semaine » deviennent des boutons simples. | `equipe.js` | Captures `2-D5-resp-primaires` et `2-D5-semaine-vide`. |
| D6 | fait | Échap ferme la fenêtre du dessus : fiche, options, assistant, absence, service, matrice, recopie, affectations. Il passe son tour si une question ou une fenêtre de `personnel.js` est ouverte. | `equipe.js` | Test de lecture du code. Au banc, Échap ferme la fiche. |
| D7 | fait | Le tableau de l'assistant passe en poids 400 (le 700 reste aux KPI). | `equipe.css` | Diff CSS et test (aucun `font-weight:700` sous `.eqp-as-t`). |
| A1 | à décider | Le taux horaire dans Nouvelle personne. | — | Voir « À décider ». |
| A2 | fait | Le filtre du secteur filtre aussi les lignes. | `equipe.js` | Captures `2-A2-filtre-secteur` : « Pâtisserie » passe de 6 lignes à 1. |
| A3 | fait | Le prénom prend le focus à l'ouverture, une seule fois. | `personnel.js` | Captures `2-A3-focus-prenom`. Au banc, le focus passe de `BUTTON` à `INPUT#pst-prenom`. |
| A4 | fait | Sans le compte du magasin, la route des niveaux le dit (`sansMagasin`) et la fiche propose « Connecter le compte TF Buddy du magasin ». Une fois connecté, elle relit. | `src/equipe_fiche.php`, `equipe.js` | Tests A4. Captures `2-A4-competences-connecter`. Avant : 502 `{"error":"TF Buddy ne rend pas les postes et niveaux"}`. Après : 502 `{"error":"… sans le compte du magasin","sansMagasin":true}`. |
| A5 | fait | Le planning rend les maladies en cours la veille (`suites`, `eqaSuites`). Pour un nouveau certificat, la fenêtre dit « Suite de la maladie commencée le … : le … est son Ne jour ». | `src/equipe_absences.php`, `src/equipe.php`, `equipe.js` | Tests A5. Capture `2-B1-prolongation-apres`. |
| A6 | fait | À l'étape 2, « Absent·e » demande le motif (congé payé, maladie, circonstance, non payée). Le pied et l'étape 3 se recalculent sans redessiner la vue. L'étape 5 crée les services et pose l'absence. | `equipe.js`, `equipe.css` | Test de lecture du code. Capture `2-B2-assistant-qui-apres`. Au banc : « non payée » donne 16,3 % (le coût sort), « congé payé » donne 23,4 %. |
| X1 (en passant) | fait | Dans le bloc des absences, le nom ne s'écrase plus sous les jours. | `equipe.css` | Captures `2-X1-bloc-absences`. |

### B18 dans la base de TEST

Le script est hors dépôt. Il crée des tables minimales (`shops`, `franchisee_employee`, `franchisee_employee_schedule`) dans `cockpit_test_p2`, puis les supprime.

| Situation | Services présents | Avant | Après |
|---|---|---|---|
| Départ | 100 (hors fenêtre), 101 (magasin 1), 201 (magasin 2), 301 (magasin 3, inactif) | — | — |
| Processus tué (SIGKILL) au deuxième service réécrit | — | `[100, 121]` : les services 101, 201 et 301 sont perdus, la fenêtre est à moitié vide | `[100, 101, 201, 301]` : rien n'a changé (la transaction n'est jamais validée) |
| Passage normal | — | Le service 301 du magasin inactif est effacé | Le service 301 reste |

## À décider

1. **La rechute (B1).**
   - **Ce qui est fait.** Le correctif enchaîne les certificats collés : le nouveau commence au plus le lendemain de la fin du précédent.
   - **Ce qui reste ouvert.** Une rechute après quelques jours de reprise n'est pas enchaînée. La loi du 3 juillet 1978 (art. 52 pour les ouvriers, art. 70 pour les employés) dit qu'une nouvelle incapacité dans les 14 jours qui suivent la fin de la précédente ne rouvre pas de salaire garanti : seule la part restante des 30 jours est due, sauf si une autre maladie est prouvée.
   - **Ce qu'il faudrait pour l'enchaîner.** Il faudrait poser la question « même maladie ? » dans la fenêtre.
   - **Cas fictifs.** Un·e ouvrier·ère, 8 h par jour à 15,80 €/h, soit 126,40 € par jour :

     | Cas | A : nouvelle incapacité (aujourd'hui) | B : suite (art. 52) |
     |---|---|---|
     | Maladie du 07 au 09/12, rechute du 16 au 20/12 (5 services) | 632,00 € | 614,15 € (jours 4 à 8 de l'incapacité) |
     | Maladie du 07 au 20/12, rechute du 28/12 au 03/01 (6 services) | 758,40 € | 196,27 € (jours 15 à 21, à 25,88 %) |

   - **Proposition.** Si la maladie finit moins de 14 jours avant, la fenêtre pose la question « même maladie ? ». « Oui » enchaîne (`EQA_SUITE_JOURS` jusqu'à 15, en comptant les jours d'incapacité), « non » rouvre le salaire garanti. Le compte des jours reste à faire confirmer par le secrétariat social.
2. **A1, le taux horaire dans Nouvelle personne.**
   - **La raison.** `money_per_hour` est dans la liste des champs que la consigne interdit de lire ou de recopier. L'envoyer à la création serait une nouvelle écriture de ce champ, et je ne sais pas si la route de création de TF Buddy le prend.
   - **Proposition.** Après la création, la même fenêtre enchaîne le PATCH du taux que la fiche fait déjà (même compte du magasin), si Sam le veut.

## À dire à TF Buddy

- `PATCH /employees/{id}` accepte `display_name: ""` et `surname: ""` (B8). Le cockpit les refuse maintenant, mais TF Buddy devrait les refuser aussi : la caisse, Kitchen et le planning imprimé n'auraient plus de nom.

## Textes à mettre à jour

Je ne les ai pas modifiés : c'est à la session principale de le faire.

- **`panel/CLAUDE.md`, paragraphe « Les absences ».**
  - Le salaire garanti se compte depuis le début de l'incapacité : un certificat collé au précédent en est la suite (`eqaDebutChaine`, 05/12/2026).
  - L'assistant de la semaine pose les absences payées, avec le motif choisi à l'étape 2.
  - « Retirer de l'horaire de la semaine » ne retire que les services à venir.
  - Dans la liste des tests, ajouter `php panel/bin/tests_planning_sync.php`.
- **`docs/DESIGN_SYSTEM.md`.**
  - §7.9 (chips) : écrire la règle de Sam : pas de badge, l'état se dit par la couleur du texte. Les « chips » d'état n'y ont plus cours.
  - §7.11 : la confirmation `.confirm` vaut aussi au-dessus d'une fenêtre de module (`.eqp-conf .confirm`, z-index 80).

## Constats en passant (non corrigés)

- **`[data-eqp-ab-xnom]` / `[data-eqp-ab-xtaux]`.** Dans la fenêtre d'absence, le nom et le taux d'un extérieur redessinent toute la vue sur `change`, ce qui peut perdre un clic.
- **L'éditeur de service a deux boutons primaires** : « Enregistrer » et « Enregistrer et suivant ».
- **Bornes en heure du serveur.** `eqaCadre` et la borne de B15 comptent « aujourd'hui » avec `date()` (l'heure du serveur, pas Europe/Brussels). L'écart est d'une heure au plus, sur une borne d'un mois.
- **Rubans des paliers.** Dans l'en-tête de la semaine, ils (`eqp-rib`) gardent leur forme.

## Tests

- `php panel/bin/tests_equipe.php` : 365 ok, 0 KO (avant : 300). Ajouts :
  - B1 et A5 : la chaîne, le jour 8, la mutuelle au 31e jour, `eqaPlan`, `eqaSuites`, `eqaJours`, la route ;
  - B5, B7, B8, B10, B14, B15 et A4 ;
  - la lecture de `equipe.js` et `equipe.css` ;
  - le calcul de l'écran rejoué par node (721,39 € au lieu de 840 € ; 153,3 h au lieu de 170 h).
- `php panel/bin/tests_personnel.php` : 103 ok (B11, A3, B17).
- `php panel/bin/tests_planning_sync.php` (nouveau) : 12 ok. Contre l'ancien code, le magasin inactif perd son service et l'arrêt au milieu est fatal.
- Les autres tests de la part, tous à 0 KO :

  | Test | ok |
  |---|---|
  | `tests_equipe_chiffre` | 29 |
  | `tests_primes` | 305 |
  | `tests_planning_moi` | 37 |
  | `tests_employes_relus` | 15 |
  | `tests_profil` | 74 |
  | `tests_temps_morts` | 27 |
  | `tests_grands_prix` | 32 |
  | `tests_pointages` | 25 |
  | `consultant/bin/tests_suivi.php` | 150 |
  | `pilotage-reseau/tests/hr/run.php` | 141 |

  Tous les `panel/bin/tests_*.php` et `shared/bin/tests_*.php` sont verts. `tests_boite_pilote` n'est pas lancé, car il lui faut une boîte de test.
- `php shared/bin/tests_noms_globaux.php` : aucune fonction en double. `php shared/bin/test_chargement.php` : tous les points d'entrée se chargent.
- `php -l` passe sur les quatre fichiers `src` touchés et les trois tests. `node --check` passe sur `equipe.js` et `personnel.js`.
