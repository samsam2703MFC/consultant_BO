# Visites : passer à 100 % TF Buddy — ce qui existe, ce qui peut passer, ce qui manque

Demande de Sam (18/12/2026) : « réadapte tout le code, je ne veux que du 100 % TF Buddy, et fais-moi une liste de ce qui
manquerait ». Périmètre : les visites (types, contrôles, la visite et son rapport, le plan d'actions, la visio).

Sources : le contrat de production (`atelierby.tfbuddy.com/api/documentation/api.php`, 933 chemins), celui de
l'environnement de test (`test.tfbuddy.com/docs/openapi.json`, 1 355 chemins), lus le 18/12/2026, et le code
`consultant/src/visites*.php`, `visio_reunion.php`. Rien n'a été écrit dans TF Buddy pour faire cette liste.

## 1. Déjà dans TF Buddy

| Donnée du cockpit | Dans TF Buddy |
|---|---|
| Un type de visite = sa checklist | `operational-framework/checklists` « Visite · <type> », ordre par `tasks/reorder` |
| Un contrôle = une tâche de visite | `POST /tasks` (nom, description, photo obligatoire `requires_photo`) |
| Le néerlandais d'un contrôle | `PATCH /tasks/{id}/name-aliases` |
| Le module d'un contrôle | la sous-catégorie sous « Visites › Visites » |
| Les demandes du helpdesk | `/cases` (statut, réponse, pièces jointes) |

## 2. Peut passer dans TF Buddy avec les routes qui existent déjà

| Gardé aujourd'hui dans le cockpit | Route TF Buddy | Ce qui ne passe pas |
|---|---|---|
| `con_controle.module` (le code du module) | la sous-catégorie de la tâche, déjà lue (`sousCategorie`) | rien : le doublon disparaît |
| `con_controle.nom`, `nom_nl` | le nom de la tâche et `name-aliases` | rien |
| `con_controle.photo` = obligatoire | `requires_photo` | « facultative » et « aucune » ne se distinguent pas |
| La visio : date, heure, durée, lien, magasin (`con_visite.prevu_le`, `debut_h`, `duree_min`, `visio_lien`) | `POST /admin/meetings` (`type` individual, `id_shop`, `external_link`, `duration_minutes`, `agenda`) | le type de visite, le statut, l'heure réelle de début et de fin |
| Les participants qui ont un compte (`con_visio_participant`) | `participants` de la réunion (CONSULTANT, OWNER) | les invités par e-mail sans compte, le lien personnel de chacun |
| Les sujets de la visio (`con_visio_sujet`) | `PATCH /cases/{id}/meeting`, `GET /admin/meetings/{id}/assignable-cases` | rien |
| La réponse et le statut d'un sujet après la visio | `PATCH /cases/{id}/reply`, `PATCH /cases/{id}/status` | rien |
| Le résultat d'un contrôle : OK ou écart, note, commentaire (`con_visite_point.etat`, `note`, `commentaire`) | `POST /consultant/shops/{s}/task-reviews` (`checklist_id`, `task_id`, `review_date`, `is_accepted`, `rating` 1-5, `comment`) | la valeur (%, nombre), le choix, la réponse en texte, les causes, la photo ; et aucune route ne les relit (POST seulement) |
| La photo d'un contrôle (`con_visite_photo`) | `POST /consultant/tasks/{id}/mark-as-done` (statut, note, photo), relue par `GET /consultant/tasks/completions/{id}` | la géolocalisation, plusieurs photos par contrôle |
| Le constat et le compte rendu en texte | `POST /consultant/shops/{s}/notes` avec un type de note « Visite » (`/admin/consultant-note-types`), photos par `notes/{id}/comments` | les rubriques (sentiment, météo, positif, diagnostic, reco…), l'envoi et le « lu » du magasin |
| Une action du plan (`con_visite_action`) | `POST /cases` (`title`, `description`, `shop_id`, `id_meeting`, `meta` libre), statut, preuves en pièces jointes | voir le point 3 : échéance, priorité, « pour qui », historique |
| Les 6 tâches du consultant d'un type (`con_consultant_tache`) | à vérifier : `GET /consultant/tasks` et `…/mark-as-done` existent, la création d'une tâche du consultant n'est pas décrite | |
| Lectures SQL directes d'autres tables (écart connu) | `franchisee_employee_schedule` → `GET /shops/{s}/schedule` ; `material_order` → `GET /consultant/shops/{s}/material-orders` (décrit en test seulement) | `mac_task_review` : pas de route de lecture des notes du consultant |

Palliatifs possibles, que je ne recommande pas sans ton accord : coder le type de réponse, le score et le poids d'un
contrôle en **étiquettes** (`operational-framework/tags` sur `task` : « Réponse · Texte libre », « Hors score »,
« Poids ×2 ») ou dans la **note de la tâche dans la checklist** (`PATCH /checklists/{id}/tasks/{taskId}/note`, du texte
libre). Ça marche, mais l'équipe TF Buddy peut changer ces champs sans savoir que le cockpit les lit.

## 3. Ce qui manque à TF Buddy (à demander à son équipe)

1. **Le type de réponse d'une tâche** : état (OK / écart / N.A.), oui / non, pourcentage, nombre avec min, max et unité,
   liste de choix, texte libre ; avec **score oui / non** et **poids**. Aujourd'hui une tâche n'a que `requires_photo`,
   `is_mandatory`, `priority`, la fréquence (`con_controle.reponse`, `choix`, `min`, `max`, `unite`, `score`, `poids`).
2. **Photo « facultative »** distincte de « pas de photo » (seul `requires_photo` 0/1 existe).
3. **Une visite** (ou une réunion plus riche) : le type de visite (lien vers sa checklist), le mode (sur place, visio),
   le statut (prévue, en cours, faite, annulée), l'heure réelle de début et de fin, le consultant, le score obtenu
   (`con_visite`). `/admin/meetings` n'a ni statut fait, ni checklist, ni score ; une visite sur place n'y a pas sa place.
4. **Les réponses d'une visite, contrôle par contrôle**, et une **route pour les relire** : valeur, choix, texte,
   causes, plusieurs photos avec lieu et heure (`con_visite_point`, `con_visite_photo`). `task-reviews` n'a qu'accepté,
   note 1-5 et commentaire, et ne se relit pas.
5. **Le rapport de visite** : ses rubriques (sentiment, météo, positif, notes, exécution, clients, causes, diagnostic,
   recommandations, évaluation, outils, personnel), l'envoi au magasin, la date de lecture par le magasin.
6. **Le plan d'actions** : sur une demande (`/cases`) ou un objet à part, il manque l'échéance, la priorité P0-P2, la
   personne assignée côté magasin, « pour le franchisé / pour le franchiseur », le contrôle qui l'a fait naître, et
   **l'historique** (changement de statut avec commentaire et photo : `con_visite_action_evt`). TF Buddy n'a pas de
   commentaire sur une demande.
7. **Les participants sans compte** d'une réunion (e-mail, nom) et un lien personnel par participant.
8. **Le compte rendu d'une réunion** (texte et PDF), et sa **transcription** (l'audio, le texte, les voix, le
   brouillon de l'IA : `con_visite_transcription`). La transcription peut rester un traitement du cockpit, mais son
   résultat n'a nulle part où aller dans TF Buddy.
9. **Les réglages d'un type de visite** : mode, durée, annoncée ou inopinée, profil du consultant, rapport automatique,
   formulaire du helpdesk, actif (`visitesTypes`). Une checklist n'a que nom, description, poste et heure.
10. **Le cadre des visites** : combien de visites de quel type par magasin, par semaine, mois ou trimestre
    (`visitesCadre`), et les tâches avant / pendant / après d'un type (`con_consultant_tache`).
11. **Les réglages du réseau pour les visites** : seuils, charte, profils, photos, fréquence (`visitesSeuils`,
    `visitesCharte`, `visitesProfils`, `visitesPhotos`, `visitesFrequence`) : aucun espace de réglages par marque.
12. **Les notes des tâches données par le consultant** : une route de lecture (le cockpit lit `mac_task_review` en SQL).
13. **Accès** : avec le compte du cockpit, ces routes répondent ; depuis une session cloud, `/tasks` et
    `/operational-framework/checklists` rendent 401. Pas un manque de TF Buddy, mais on ne peut pas tout vérifier d'ici.

## 4. Ordre proposé

- **Lot A, faisable tout de suite** (point 2) : le module et les noms lus dans TF Buddy seulement ; la visio en réunion
  TF Buddy (`/admin/meetings`) avec ses sujets en demandes liées ; les résultats OK / écart en `task-reviews` ; le planning
  et les commandes par l'API au lieu du SQL. Le cockpit garde ce que TF Buddy ne sait pas encore stocker.
- **Lot B, quand TF Buddy aura les points 1 à 6** : la visite, ses réponses, son rapport et le plan d'actions passent dans
  TF Buddy ; les tables `con_visite*` ne servent plus qu'à relire l'historique.
- **Lot C, points 7 à 12** : réglages et cadre, puis on retire les tables du cockpit.

## 5. Lot A, codé (18/12/2026, Sam : « Coder le lot A »)

| Pièce | Ce qui a changé | Où |
|---|---|---|
| A1 · module et noms | Le nom et le néerlandais d'un contrôle sont ceux de TF Buddy dès que le cache des tâches les a ; le module d'une tâche de visite est sa sous-catégorie TF Buddy quand elle porte le nom d'un module connu. `con_controle` ne sert plus que de repli (TF Buddy pas encore lu) et pour ce que TF Buddy n'a pas (réponse, score, poids, photo facultative). Une tâche du magasin garde le module du cockpit. | `vtControleSelonTfb` (`src/visites_tfb.php`) |
| A2 · la visio est une réunion TF Buddy | Une visite en visio planifiée, confirmée ou en cours a sa réunion (`POST /admin/meetings`, individuelle, sous le magasin : titre « Visite · <type> — <magasin> », date, heure, durée, lien, ordre du jour = le type et les sujets cochés, 255 caractères). Déplacée, lien ou sujets changés : `PATCH` (seulement si le corps a changé ; 404 : recréée). Annulée, effacée ou repassée sur place : `PATCH …/cancel`. Terminée : elle reste. Les sujets cochés sont rattachés (`PATCH /cases/{id}/meeting`), les décochés détachés (`id_meeting` null). Compte administrateur du cockpit. Pas de participants : TF Buddy veut un `auth_user_id`, que le cockpit ne tient pas. | `src/visites_tfb_sync.php` (`vsyReunion`, `vsySujetsLier`), appelé par `vcApresPlanification`, `vcApresChangement`, `PUT /visites/{id}/visio`, `POST /visio/sujet` |
| A3 · résultats en `task-reviews` | Une visite terminée : chaque point OK ou en écart d'un contrôle TF Buddy part en revue de tâche dans la checklist « Visite · … » du type (`is_accepted` 1 ou 0, `rating` = la note 1-5 s'il y en a une, `comment`, `review_date` = le jour de la visite). Au cron des visites (`GET /visites/cron`, 3 visites par passage), pas pendant le geste. Un point corrigé ensuite repart seul ; un refus est retenté 3 passages puis reste lisible. Compte de PanelApi (le consultant du cockpit). Pas de revue : « sans objet », sans réponse, points hors TF Buddy, type sans checklist TF Buddy. | `vsyRevues`, `vsyCron` |
| A4 · planning et commandes | Le planning de l'équipe de la visite vient de `GET /shops/{s}/schedule` seulement (plus de lecture SQL de `franchisee_employee_schedule`) ; les commandes clients de `GET /shops/{s}/client-orders`, les commandes fournisseur de `GET /consultant/shops/{s}/material-orders`. TF Buddy muet : c'est écrit, rien n'est lu ailleurs. | `src/visites_equipe.php`, `viOutilApi` (`src/visites_outils.php`) |

L'état de chaque écriture est gardé dans `con_visite.tfb_sync` (JSON : `reunion`, `sujets`, `revues`, `essais`), l'identifiant de
la réunion dans `con_visite.tfb_reunion_id`, la marque « revues à envoyer » dans `con_visite.tfb_revues_dues`. Rien ne bloque un
geste du cockpit. La porte des écritures (`vtEcrituresOuvertes`) vaut aussi ici ; le réglage `visitesTfbSynchro` à `false`
coupe tout. Banc : `php consultant/bin/tests_visites_tfb_sync.php`.

Reste lu en SQL dans les outils de la visite, faute de route : `mac_task_review` (les notes des tâches données par le
consultant, point 12), et des tables du cockpit lui-même (`panel_tresorerie_plan`, `con_tache_jour`, `panel_revue_soir`).

Pas encore vu en ligne : que `/admin/meetings` accepte le compte administrateur du cockpit et que la réunion se voie au panel
du magasin ; que `task-reviews` accepte le compte consultant du cockpit pour tous les magasins (403 sinon : l'erreur reste
dans `tfb_sync`).
