# Visites : types modifiables, contrôles liés aux tâches TF Buddy, rapport écrit depuis l'enregistrement

Conception du 09/12/2026, rédigée avec Sam. Domaine `consultant/` (tables `con_`), écran Franchisés › Visites (`#/franchises`).

## 1. Ce qui est demandé, et pourquoi

Sam veut trois choses :

1. **Modifier un type de visite depuis l'écran** : son nom, sa durée, si elle est annoncée ou inopinée, et son **mode**, sur
   place ou en visioconférence.
2. **Un rapport qui s'écrit à partir de ce qui s'est dit pendant la visite**, sur place comme en visio. Les pistes
   évoquées : Otter, Google Meet, ou un outil à nous avec ElevenLabs. Choix retenu : **un outil à nous, avec ElevenLabs**
   (§4).
3. **Que chaque visite suive un format préétabli**, et que ses points de contrôle viennent du **système de tâches**, avec
   ou sans photo, avec ou sans réponse, et avec ou sans type de réponse. Choix retenu : **la tâche reste dans TF Buddy, le
   cockpit y ajoute la réponse** (option C, §4), et **le formulaire de chaque type de visite est une checklist TF Buddy**,
   créée et tenue à jour par le cockpit avec les routes de tâches et de checklists du swagger (choix de Sam, 09/12/2026).

Le but : le consultant ne recopie plus la visite après coup, et un même contrôle (par exemple « vitrine pleine à 16 h ») a
la même définition pour le magasin, qui le fait chaque jour, et pour le consultant, qui le vérifie en visite.

## 2. Ce qui existe aujourd'hui

- **Types de visite** : 8 types écrits en dur (`vcTypesDefaut`, `consultant/src/visites_cadre.php:130`). Ils peuvent être
  surchargés par le réglage `visitesTypes` (JSON dans `ceo_app_setting`, fusion par `vcTypes`, l.212). Les routes
  `GET|PUT /visites/cadre` (l.384-458) savent tout enregistrer : types, checklists, tâches, profils. **Aucun écran ne les
  appelle** depuis le retrait de « Gestion consultant » le 18/10/2026 (maquette restée :
  `consultant/docs/maquettes/gestion-consultant/d-cadre-visite.html`). « Qui fait quoi » (`PUT /suivi/regles`) ne change
  que « annoncée ». La tablette (Réglages, `PUT /visites/reglages`) ne modifie que la checklist de la Régulière.
- **Points d'une checklist** (`viPointNormalise`, `consultant/src/visites_questions.php:43`) : `ref`, libellé FR et NL,
  aide, `photo` (oui/non), `type` (etat, ouinon, note, pct, nombre, choix, multi, texte), `score`, `poids`, `choix`,
  `min`/`max`/`unite`. Ils sont rangés en modules. Les réponses vont dans `con_visite_point`.
- **Tâches TF Buddy** (swagger de production et spécification de test, lus le 09/12/2026) : une tâche (`/api/v1/tasks`)
  porte `name`, `description`, `requires_photo`, `is_mandatory`, `priority`, `frequency`, `reference_image`,
  sous-catégorie, section, poste. **Elle n'a aucun type de réponse.** Son exécution vaut fait / raté, avec une note et une
  photo ; son contrôle (`task-reviews`) vaut accepté, une note de 1 à 5 et un commentaire. Le cockpit les lit déjà par
  `PanelApi` (`consultant/src/franchises.php:434`, `task_cadre.php:147`). **Piège** : `PATCH /tasks/{id}` remet à zéro les
  champs omis.
- **Réunions TF Buddy** (`/admin/meetings`) : elles ont un `external_link` (lien de visio), sans compte rendu ni
  transcription. Rien ne les relie aux visites.
- **Rapport** : il est saisi sur la tablette, puis adapté et envoyé au bureau (`suivi.php:971-1130`, contenu
  `suRapportContenu` l.896). L'envoi est automatique « tel quel » après 48 h si le réglage `rapportTard` le dit
  (`suivi.php:2192`). **Aucune rédaction par IA.**
- **ElevenLabs** : déjà branché dans Trooper (`trooper/src/voix.php`). La clé `elevenlabs_api_key` est dans `erp_cles`, la
  dictée passe par Scribe (`/v1/speech-to-text`) avec une liste de mots de la maison. **IA** :
  `shared/src/anthropic.php` (clé `anthropic_api_key`, modèle réglable).
- **Tablette** : PWA hors réseau (IndexedDB, file d'écritures, `consultant/public/assets/js/visites.js:639`).

## 3. Objectifs, non-objectifs, anti-objectifs

**Objectifs**
- Un écran « Types de visite » où l'on crée, modifie, duplique et désactive un type : nom, mode, durée, annoncée ou
  inopinée, profil, rapport automatique oui/non, liste ordonnée de contrôles rangés en modules, tâches du consultant.
- **Le formulaire de chaque type dans TF Buddy** : une checklist par type, ses contrôles en sont les tâches. Le cockpit
  y ajoute, par tâche, la réponse (sans réponse, ou avec un type de réponse), la photo facultative et le score.
- L'enregistrement de la visite, sur place (tablette) ou en visio (navigateur du bureau), après l'accord du franchisé. Il
  est transcrit par ElevenLabs, puis l'IA en tire un **brouillon** de rapport que le consultant relit à l'étape 5.

**Non-objectifs (pas dans ce projet)**
- Otter et l'API de Google Meet : pas d'intégration. Un fichier audio exporté de n'importe quel outil peut être déposé
  (§5.3), et cela suffit.
- Dans TF Buddy, le cockpit n'écrit que les checklists de visite et leurs tâches (§5.2) : ni réunion créée, ni
  `mark-as-done` ou `task-reviews` depuis une visite, ni modification d'une tâche que le magasin fait déjà, hors de son
  ajout à une checklist de visite.
- Pas de vidéo, pas de transcription en direct.
- Pas de nouveau type de réponse chez TF Buddy : le jour où il existera, on lira le sien à la place du nôtre (§5.2).

**Anti-objectifs (échec même si « ça marche »)**
- Un rapport écrit par l'IA qui part au franchisé sans qu'une personne du bureau l'ait relu.
- Une personne enregistrée sans le savoir, ou un enregistrement qui reste sur le serveur après usage.
- Un contrôle dont le libellé ou la photo diffèrent entre le magasin (TF Buddy) et la visite (cockpit).
- Une tâche de visite qui apparaît dans les tâches du jour des employés du magasin.
- Une tâche TF Buddy dont un réglage est effacé par le cockpit (`PATCH /tasks/{id}` remet à zéro ce qu'on n'envoie pas).
- Un écran chargé : pas de badges ni de pastilles, des rectangles aux coins arrondis, pas de bande de couleur au bord des
  cartes (`docs/DESIGN_SYSTEM.md` §2).
- Une visite déjà planifiée ou faite qui change de contenu parce qu'on a modifié son type après coup.

## 4. Les approches

**Rapport automatique**

| Approche | Pour | Contre |
|---|---|---|
| Otter | outil fini | l'API de transcription est réservée à l'offre Enterprise ; un compte de plus ; ne sert pas sur place sans téléphone |
| Google Meet (API `conferenceRecords.transcripts`) | rien à enregistrer soi-même | visio Meet seulement, selon l'édition Workspace ; transcriptions effacées après 30 jours ; ne couvre pas une visite sur place |
| **Enregistrement à nous + ElevenLabs Scribe** (retenu par Sam) | un seul circuit sur place et en visio ; clé et code déjà là (Trooper) ; distingue qui parle ; environ 0,22 à 0,40 $ par heure d'audio | à construire : l'enregistrement, l'envoi, la conservation et l'accord |

**Origine des contrôles**

| Approche | Pour | Contre |
|---|---|---|
| A. Tout dans le cockpit | simple | deux définitions du même contrôle (magasin, visite) |
| B. TF Buddy d'abord | une seule source | attendre que TF Buddy ajoute le type de réponse |
| **C. Les deux liés** (retenu par Sam) | la tâche reste dans TF Buddy ; le cockpit ajoute la réponse ; on commence tout de suite | une lecture de TF Buddy à garder à jour |

**Où vit le formulaire d'un type** (question de Sam : « est-ce que tu crées le formulaire via les API task et checklist ? »)

| Approche | Pour | Contre |
|---|---|---|
| 1. Lecture seule : la liste du type reste dans le cockpit | rien n'est écrit dans TF Buddy | deux listes ; les contrôles propres au cockpit n'existent pas dans TF Buddy |
| **2. Une checklist TF Buddy par type** (retenu par Sam) | tout le format dans TF Buddy, en une seule liste ; « tout est API TF Buddy » | le cockpit écrit dans TF Buddy : il faut tenir les tâches hors des tâches du jour et ne rien effacer |

## 5. La conception

### 5.1 Type de visite

Le type reste dans le réglage `visitesTypes` (aucune table nouvelle pour lui), lu par `vcTypes` et écrit par
`PUT /visites/cadre`. Champs ajoutés à chaque type :

- `mode` : `sur_place` | `visio` | `au_choix`. Par défaut `sur_place` pour les 8 types existants. Une visio est toujours
  annoncée (c'est l'ordre du jour qui porte le lien) : l'écran refuse « visio » avec « inopinée », et une visite inopinée
  d'un type « au choix » se fait sur place.
- `rapportAuto` : booléen, faux par défaut.
- `tfbChecklistId` : le numéro de la checklist TF Buddy qui porte le formulaire du type (§5.2). Les types dynamiques
  (Suivi plan d'action, Revisite) n'en ont pas : leurs points restent calculés comme aujourd'hui.
- `checklist` (les points écrits en entier, d'aujourd'hui) n'est plus lu pour un type qui a sa checklist TF Buddy ; il
  reste lu pour les autres, tant que leur passage dans TF Buddy n'est pas fait (§7).

**Gel à la planification** : quand une visite est créée, la checklist résolue (tâches TF Buddy lues et réglages du
cockpit compris) est copiée dans la visite (nouvelle colonne `con_visite.checklist` JSON). La tablette et le rapport lisent cette copie, pas le
type. Modifier un type ne touche donc que les visites créées ensuite. Les visites existantes, qui n'ont pas de copie,
continuent de lire le type comme aujourd'hui (`suChecklistBilan`).

**La visite elle-même** prend le mode du type (modifiable à la création si le type dit `au_choix`) et, en visio, un
**lien de visio** (`con_visite.visio_lien`, Meet, Teams, Zoom… sans contrôle de l'outil). Le lien part dans l'ordre du
jour (modèle de courriel `annonce`) et dans l'invitation .ics (champ `LOCATION` et `URL`). En visio, la tablette n'est
pas nécessaire : la checklist se remplit au bureau, sur le même écran que la tablette ouverte dans le navigateur.

**Contrôles avec photo en visio** : ils passent dans l'ordre du jour comme « photos à envoyer avant la visio ». Le
franchisé les dépose sur sa page (`consultant/public/suivi/`), par le même circuit que ses photos de correction, et elles
arrivent dans la checklist de la visite.

### 5.2 Le formulaire d'un type : une checklist TF Buddy

**Dans TF Buddy** (écrit par le cockpit, avec son compte, comme la checklist « Période de Fêtes » par `tkConstruire`) :
- une checklist par type de visite, nommée « Visite · <nom du type> » (`POST /operational-framework/checklists`,
  `PATCH …/{id}` qui demande le nom complet) ;
- ses tâches dans l'ordre du formulaire (`POST …/checklists/{id}/tasks`, `…/tasks/reorder`, retrait par
  `DELETE …/tasks/{taskId}`) ;
- **une tâche que le magasin fait déjà** (par exemple « Vitrine pleine à 16 h ») est seulement ajoutée à la checklist :
  ni son nom, ni sa photo, ni sa fréquence ne changent ;
- **une tâche propre à la visite** (par exemple « Pain blanc — tête, croûte, cuisson ») est créée par le cockpit
  (`POST /tasks`), **sans fréquence** et rattachée à **aucun niveau de poste** : elle n'entre pas dans les tâches du jour
  des employés. Elle est rangée dans une section « Visites » de la structure TF Buddy, une sous-catégorie par module
  (Produit, Hygiène, Visuel…). Son néerlandais s'écrit dans ses traductions (`PATCH /tasks/{id}/name-aliases`,
  `lang_code` nl). La modifier passe par `PATCH /tasks/{id}` avec **tous** ses champs, relus juste avant, puis relus après.
- Les modules d'un type sont les sous-catégories de ses tâches, dans l'ordre où elles apparaissent.

**Dans le cockpit** (table `con_controle`, une ligne par tâche TF Buddy utilisée dans une visite) : ce que TF Buddy n'a pas.

| Colonne | Sens |
|---|---|
| `tfb_task_id` (unique) | la tâche |
| `photo` | `facultative` ou `obligatoire` (`requires_photo` de la tâche) ou `aucune` |
| `reponse` | `aucune` ou un type de `VI_TYPES_REPONSE` (etat, ouinon, note, pct, nombre, choix, multi, texte) |
| `choix`, `min`, `max`, `unite` | selon le type de réponse, comme `viPointNormalise` |
| `score`, `poids` | comme aujourd'hui ; pas de score sans réponse |
| `modifie_le`, `par` | |

Règles :
- Nom, description, image de référence, photo obligatoire et néerlandais se lisent dans TF Buddy (`GET /tasks`,
  `/tasks/name-aliases`, `/tasks/description-aliases`, par `PanelApi`, gardés en cache un jour, relus à l'enregistrement
  d'un type). Si la tâche demande une photo, le cockpit ne descend pas sous « obligatoire ».
- **« Sans réponse »** : le point attend seulement la photo (ou d'être vu, s'il n'a pas de photo). Il ne compte pas dans
  le score.
- Une tâche disparue ou désactivée chez TF Buddy s'affiche « tâche introuvable » dans le type ; les visites déjà créées
  gardent leur copie gelée.
- Si TF Buddy refuse une écriture, rien n'est enregistré côté cockpit et l'écran dit ce qui a été refusé ; une écriture
  à moitié faite (tâche créée, ajout à la checklist refusé) est relue et reprise au prochain enregistrement, jamais
  doublée (une tâche se retrouve par son numéro gardé dans `con_controle`).
- `viPointNormalise` reçoit un point déjà résolu (tâche + réglages du cockpit) ; la tablette, le score et le rapport ne
  voient pas la différence.

**À vérifier avant toute écriture en production**, sur l'environnement de test de TF Buddy (`test.tfbuddy.com`) : qu'une
checklist sans niveau de poste et des tâches sans fréquence n'apparaissent dans aucune liste des employés ni du magasin.
Si on n'a pas de compte de test, le demander à Sam avant le lot 2.

**Le passage des 8 types existants** : un script (`consultant/bin/visites_types_tfb.php`, lancé par une action GitHub en
essai puis en écriture, comme `checklist_periode_fetes`) crée les checklists et les tâches propres aux visites à partir
des points d'aujourd'hui (`viChecklistDefaut`, `vcTypesDefaut`, réglages `visitesChecklist` et `visitesTypes`), puis
remplit `con_controle` avec leurs réglages (photo, réponse, score). L'essai liste ce qui serait créé ; Sam le valide.

### 5.3 Enregistrement, transcription, brouillon

**Accord** : avant tout enregistrement, l'écran demande l'accord du franchisé (case et nom de qui accepte, horodatés dans
`con_visite.enreg_accord_le`, `enreg_accord_par`). En visio, l'ordre du jour annonce l'enregistrement et la case se coche
au début de l'appel. Sans accord, pas d'enregistrement, et le rapport se fait comme aujourd'hui. Le texte de l'accord dit
que les membres de l'équipe présents sont enregistrés aussi, et que le son est transcrit par ElevenLabs, qui le garde selon
ses conditions habituelles (offre standard, choix de Sam du 09/12/2026 : pas de mode « zéro rétention », réservé à
l'offre Enterprise).

**Sur place** : la tablette enregistre le micro (`MediaRecorder`, audio Opus), par tranches d'une minute gardées dans
IndexedDB, puis envoyées dès qu'il y a du réseau (`POST /visites/{id}/audio`, une tranche numérotée, idempotente). Une
pause et une reprise sont possibles. L'écran montre seulement la durée enregistrée et l'état de l'envoi.

**En visio** : l'écran de la visite au bureau enregistre l'onglet de l'appel et le micro (`getDisplayMedia` avec le son
de l'onglet, mélangé au micro ; Chrome et Edge). Par le même envoi par tranches. **Repli** : déposer un fichier audio
exporté de l'outil de visio (`POST /visites/{id}/audio/fichier`).

**Conservation** : les tranches sont rangées dans le dossier privé du serveur (`/var/lib/consulant_bo/prive/visites-audio/<visite>/`,
hors web et hors livraison), puis assemblées. L'audio est
**supprimé dès que la transcription est faite**, ou au plus tard après 7 jours (réglage `visitesAudioJours`). La
transcription est gardée avec la visite (table `con_visite_transcription` : visite, texte, segments par locuteur,
langue, durée, coût, modèle, `cree_le`).

**Transcription** : un passage du cron des visites (`consultant/bin/visites_cron.sh`) envoie l'audio complet à ElevenLabs
Scribe (`/v1/speech-to-text`, `model_id` Scribe v2, `diarize`, langue détectée par Scribe : une visite à Halle peut se
tenir en néerlandais ou mêler les deux langues, mots clés : nom du magasin, du
franchisé, du consultant, des produits cités dans la checklist). L'appel à ElevenLabs passe dans un module partagé
`shared/src/elevenlabs.php`, écrit d'après `trooper/src/voix.php` (clé lue par `erpCle('elevenlabs_api_key')`).
`trooper/` n'est pas touché : Troop devient un socle séparé (décision du 04/12/2026) et ne doit pas être lié davantage
au cockpit.

**Brouillon** : l'IA (`shared/src/anthropic.php`) reçoit la transcription, le bilan de la checklist
(`suChecklistBilan`), le dossier de la visite et les plans ouverts. Elle rédige dans la langue du rapport du magasin
(`suLangue`). Elle rend du JSON :
- les champs de `suRapportContenu` : phrase, positif, exécution, clients, causes, diagnostic, reco ;
- des plans d'action proposés (statut `propose`, comme ceux de la tablette) ;
- pour chaque champ, les passages de la transcription qui le justifient.

Un champ déjà rempli par le consultant n'est jamais écrasé : la proposition s'affiche à côté.

**La tablette, quand la visite est enregistrée** : l'étape « Vu sur place et recommandation » (`cle: 'constat'`,
`visites.js`, bloquante par défaut) devient facultative, avec la mention « le brouillon viendra de l'enregistrement ». Le
consultant peut toujours y écrire ; ce qu'il écrit l'emporte sur la proposition. Sans accord ni enregistrement, rien ne
change.

**Étape 5 « Le rapport »** : la transcription est à droite, les champs proposés à gauche, marqués « proposé » jusqu'à ce
que le consultant les valide ou les corrige. Tant qu'un champ proposé n'est pas validé, le rapport **ne part pas**, ni
par le bouton ni par l'envoi automatique : la règle « envoyé tel quel après 48 h » (`rapportTard`) ne fait plus que
relancer le consultant quand le rapport contient un brouillon non relu. Valide qui fait l'étape 5 au bureau ; son nom et
l'heure sont gardés par champ.

**Attendre la transcription** : quand un enregistrement a été accepté, l'envoi attend aussi le brouillon (bouton grisé,
« transcription en cours », et pas d'envoi automatique). Si le brouillon n'existe pas 24 h après la dernière tranche
reçue, ou si ElevenLabs ou l'IA échouent deux fois, l'envoi se débloque avec la mention « pas de brouillon : à rédiger à
la main », et l'échec est journalisé.

### 5.4 L'écran « Types de visite »

Un onglet « Types de visite » à côté de « Créer une visite », « Points décidés » et « Non signées ». À gauche, la liste
des types dans un petit tableau (nom, mode, durée, contrôles, actif). À droite, le type choisi : ses réglages en haut,
puis ses modules et contrôles dans l'ordre, avec, sur chaque ligne, la tâche (« aussi au magasin » ou « visite
seulement »), la photo, la réponse et le score, écrits en texte. On les glisse pour les réordonner. « Ajouter un
contrôle » cherche dans les tâches TF Buddy, ou crée une tâche de visite. « Enregistrer le type » écrit la checklist dans
TF Buddy puis la relit. Un second onglet, « Contrôles », liste toutes les tâches utilisées en visite et leurs réglages.
Siège seulement.
La maquette avant / après est dans `consultant/docs/maquettes/types-visite/` ; elle est validée avant tout code.

## 6. Contraintes

- Toute donnée de TF Buddy se lit et s'écrit par son API, jamais en SQL. Écritures permises : les checklists « Visite · … »,
  leurs tâches propres aux visites, leurs traductions, et l'ajout de tâches existantes à ces checklists.
- Les clés restent dans `erp_cles` (`elevenlabs_api_key`, `anthropic_api_key`). Aucune variable d'environnement nouvelle.
- Les tables : `con_controle`, `con_visite_transcription`, plus des colonnes de `con_visite`. Elles sont créées par les
  `ensure…()` du module, comme `con_visite`, et ajoutées au registre `consultant/src/con_tables.php`.
- Les routes suivent la forme des routes de visite existantes (écart connu du standard, REORG_PLAN.md §8). Elles sont
  déclarées dans `shared/public/api/index.php` et décrites dans `shared/docs/contrat-api.md`.
- Une maquette avant / après de chaque écran touché, validée par Sam avant le code.
- Tests : un `consultant/bin/tests_visites_types.php`, avec ElevenLabs et l'IA remplacés par des doublures locales
  (comme `trooper/tests/faux_elevenlabs.php`), sans données inventées en base de production.

## 7. Découpage en lots

1. **Types de visite** : l'écran (réglages du type), le mode, le lien de visio, le gel de la checklist à la
   planification ; les contrôles restent ceux d'aujourd'hui.
2. **Formulaires dans TF Buddy** : la vérification sur l'environnement de test, `con_controle`, l'écriture et la lecture
   des checklists et des tâches, l'édition des contrôles dans l'écran, l'onglet « Contrôles », le script de passage des 8
   types, les photos à envoyer avant une visio.
3. **Rapport automatique** : l'accord, l'enregistrement (tablette puis bureau), le dépôt d'un fichier, la transcription,
   le brouillon, l'étape 5 côte à côte, la garde-fou de l'envoi.

Chaque lot est mis en ligne seul (PR fusionnée dans la branche par défaut, puis avance de la branche de déploiement).

## 8. Laissé au constructeur

- Le découpage exact des routes et des fonctions, et le nom des réglages nouveaux.
- La taille des tranches d'audio et la façon de les assembler (concaténation WebM ou conversion par `ffmpeg` si présent
  sur le serveur).
- Le texte de la consigne donnée à l'IA, et le choix du modèle (le réglage existant, par défaut).
