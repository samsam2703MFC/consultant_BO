# Visites, lot 3 « Rapport automatique » — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** une visite d'un type « rapport automatique » peut être enregistrée (avec l'accord du franchisé), sur place par la tablette ou en visio au bureau, ou par un fichier déposé ; le son est transcrit par ElevenLabs Scribe, l'IA en tire un brouillon de rapport que le consultant valide champ par champ à l'étape 5, et rien ne part au franchisé tant qu'un champ proposé n'est pas validé.

**Architecture :** un module serveur nouveau `consultant/src/visites_audio.php` (préfixe `va`) reçoit les tranches, garde l'accord, transcrit (par `shared/src/elevenlabs.php`, nouveau) et rédige le brouillon (par `Anthropic::json`) dans une passe de cron à part, verrouillée. Le rapport existant (`suivi.php`) lit le brouillon, et `suRapportEnvoyer` refuse d'envoyer tant qu'il n'est pas relu. La tablette (`visites.js`) gagne l'accord et un enregistreur (`visites-enreg.js`, nouveau) qui garde ses tranches dans IndexedDB ; l'étape 5 (`suivi-vals.js`, `suivi-tpl.js`) gagne la transcription et la validation.

**Tech Stack :** PHP 8.3 sans framework (`Db`, `setting()`, `viSettingSet`), MySQL en production et SQLite `:memory:` dans les bancs, JS sans framework (MediaRecorder, getDisplayMedia, IndexedDB), ElevenLabs Scribe v2, Anthropic (`shared/src/anthropic.php`).

**Spec :** `docs/superpowers/specs/2026-12-09-visites-types-controles-rapport-design.md` (§3 anti-objectifs, §5.1, §5.3, §6, §7 lot 3, §8). Maquettes validées par Sam le 10/12/2026 : `consultant/docs/maquettes/types-visite/lot3/LISEZMOI.md` (et ses `apres-*.png`).

## Global Constraints

- Lire `CLAUDE.md` (racine) et `consultant/CLAUDE.md` avant de coder ; tables `con_` seulement ; clés par `erpCle()` seulement (`elevenlabs_api_key`, `anthropic_api_key`), **aucune variable d'environnement nouvelle** (un réglage `setting()` pour ce qui se règle).
- Écrans : pas de badges ni de pastilles ; l'état s'écrit en texte coloré ou par un point de 8 px ; rectangles aux coins arrondis ; **jamais de bande de couleur au bord d'une carte** (`docs/DESIGN_SYSTEM.md` §2). Interface en français ; reprendre les textes des maquettes à la lettre.
- Anti-objectifs (spec §3) : aucun rapport écrit par l'IA ne part sans qu'une personne du bureau l'ait relu ; personne n'est enregistré sans accord ; **l'audio ne reste pas sur le serveur après usage** (effacé dès la transcription faite, au plus tard après `visitesAudioJours` = 7 jours).
- Dossier de l'audio : `/var/lib/consulant_bo/prive/visites-audio/<visite>/` (hors web, hors livraison), surchargeable par le réglage `visitesAudioDossier` (bancs). Créé par `shared/bin/deploy.sh` (700, www-data) comme `prive/cartes`.
- Tout le lot ne vaut que pour une visite dont le type a `rapportAuto` (figé dans la visite à la création, colonne `rapport_auto`) ; sans accord, la visite et le rapport se font exactement comme aujourd'hui.
- Scribe : `POST {base}/v1/speech-to-text`, en-tête `xi-api-key`, `model_id=scribe_v2`, `diarize=true`, `tag_audio_events=false`, **pas de `language_code`** (langue détectée), `keyterms` répétés (nom du magasin, du franchisé, du consultant, libellés des produits de la checklist), délai curl 900 s. Base : réglage `elevenlabsUrl`, défaut `https://api.elevenlabs.io`.
- Le brouillon : langue `suLangue($shop)` ; champs de `suRapportContenu` (`phrase`, `positif`, `sentiment`, `execution`, `clients`, `causes`, `diagnostic`, `reco`) ; valeurs fermées reprises de la tablette (`execution` ∈ standards | raccourcis | ecarts ; `clients` ∈ satisfaits | mitiges | insatisfaits ; `causes` : les clés acceptées par `wr_suivi_rapport`) ; un champ déjà rempli par le consultant n'est **jamais** écrasé.
- Garde-fou de l'envoi, dans `suRapportEnvoyer` (bouton **et** horloge) : bloqué tant qu'un champ « proposé » n'est pas validé, ou tant que la transcription est en cours ; débloqué avec « pas de brouillon : à rédiger à la main » 24 h après la dernière tranche reçue sans brouillon, ou après 2 échecs (ElevenLabs ou IA), l'échec journalisé (`journalAdd`).
- Routes à la forme des routes de visite (`shared/public/api/index.php`), décrites dans `shared/docs/contrat-api.md` ; toutes siège/consultant (hors `ACCES_FRANCHISE`), la route de cron par `?jeton=` (`visitesJeton`).
- Commits en français terminés par les lignes `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>` et `Claude-Session: https://claude.ai/code/session_01BN39E2Km6SeeX1mEMh854f` ; une ligne horodatée dans `shared/deploy.trigger` par tâche qui change du code servi.
- Bancs toujours verts : `php shared/bin/tests_noms_globaux.php`, `php shared/bin/test_chargement.php`, `php shared/bin/tests.php`, `php consultant/bin/tests_suivi.php`, `php consultant/bin/tests_visites_types.php`, `php consultant/bin/tests_visites_tfb.php`.

## Review Focus

1. Une tranche envoyée deux fois (réseau qui coupe après l'écriture) : un seul fichier, réponse 200 la seconde fois, rien de doublé dans la durée — test `tranche rejouée` (Task 1).
2. La tablette rechargée en pleine visite : une nouvelle session d'enregistrement ouvre un **nouveau segment** (sans en-tête WebM, les tranches d'un segment ne se lisent pas) ; la transcription met les segments bout à bout avec leurs décalages — test `deux segments` (Task 2).
3. ElevenLabs ou l'IA qui échouent, ou une visite dont `fin` n'arrive jamais : jamais de rapport bloqué pour toujours — tests `deux échecs débloquent`, `24 h sans brouillon débloquent`, `fin jamais reçue` (Tasks 2 et 4).
4. L'horloge `tel_quel` (48 h) sur un rapport au brouillon non relu : elle relance, elle n'envoie pas — test `horloge ne part pas` (Task 4).
5. Une visite sans accord, ou d'un type sans `rapportAuto` : aucune différence avec aujourd'hui (pas de carte d'accord, constat bloquant, envoi libre) — tests `sans accord rien ne change` (Tasks 1, 4) et la capture `reel-tablette-sans-accord.png` (Task 5).

---

### Task 1 : l'accord, la visite figée, les tranches reçues

**Files :**
- Modify : `consultant/src/visites_cadre.php` (`VC_SCHEMA` 2 → 3, colonnes ; `rapport_auto` posé à la création de la visite depuis `vcType($code)['rapportAuto']`)
- Create : `consultant/src/visites_audio.php` (préfixe `va`)
- Modify : `consultant/src/visites.php` (`viVisiteLigne` : `rapportAuto`, `enreg`), `consultant/src/con_tables.php`, `shared/public/api/index.php`, `shared/docs/contrat-api.md`, `shared/bin/deploy.sh` (créer `prive/visites-audio`), les points d'entrée qui chargent `visites.php` (pour `visites_audio.php`)
- Test : `consultant/bin/tests_visites_rapport_auto.php` (nouveau, banc SQLite de `tests_visites_types.php` : même `Db`, mêmes doublures)

**Interfaces :**
- Produces :
  - colonnes `con_visite` : `rapport_auto TINYINT NOT NULL DEFAULT 0`, `enreg_accord_le DATETIME NULL`, `enreg_accord_par VARCHAR(120) NULL`.
  - table `con_visite_transcription` (`ensureVisitesAudio()`) : `visite_id INT PRIMARY KEY`, `statut VARCHAR(16)` (`enregistrement` | `a_transcrire` | `transcrite` | `brouillon` | `echec`), `segments_attendus TEXT NULL` (JSON `{segment: nombre}`), `derniere_tranche_le DATETIME NULL`, `texte MEDIUMTEXT NULL`, `segments MEDIUMTEXT NULL` (JSON), `locuteurs TEXT NULL` (JSON), `langue VARCHAR(8) NULL`, `duree_s INT NULL`, `cout_usd DECIMAL(8,3) NULL`, `modele VARCHAR(40) NULL`, `brouillon MEDIUMTEXT NULL` (JSON), `essais INT NOT NULL DEFAULT 0`, `erreur VARCHAR(500) NULL`, `audio_efface_le DATETIME NULL`, `cree_le DATETIME`, `maj_le DATETIME`. Entrée `CON_TABLES` (famille Visites, `api` `/consultant/visit-transcriptions`, clé `visite_id`).
  - `vaDossier(int $visite): string` (crée le dossier, 0700) ; `vaSegmentValide(string $s): bool` (`^[a-z0-9]{1,16}$`).
  - Routes (siège/consultant) :
    - `POST /visites/{id}/accord` `{par}` → pose `enreg_accord_le` (maintenant) et `enreg_accord_par` ; 422 si `par` vide ou si la visite n'a pas `rapport_auto` ; rejouée : garde la première heure.
    - `POST /visites/{id}/audio?segment=&index=` corps brut (`Content-Type: audio/webm` ou `audio/ogg` ou `audio/mp4`), ≤ 5 Mo (413) → écrit `<segment>-<index 5 chiffres>.<ext>` ; 409 sans accord ; même tranche rejouée → 200 sans réécrire ; met `derniere_tranche_le` et le statut `enregistrement`.
    - `POST /visites/{id}/audio/fin` `{segments: {s1: 63, s2: 6}}` → `segments_attendus`.
    - `POST /visites/{id}/audio/fichier` multipart `fichier` (audio/* ou video/mp4, plafond `docMaxOctets()`) → segment `f1` index 0, statut `a_transcrire` ; 409 sans accord.
  - `viVisiteLigne` ajoute `rapportAuto: bool` et `enreg: {accordLe, accordPar, statut, tranches}` (`tranches` = nombre de fichiers reçus).

- [ ] **Step 1 : tests qui échouent** dans `tests_visites_rapport_auto.php` (dossier d'audio = un dossier temporaire par `visitesAudioDossier`) :
  - `figée à la création` : une visite d'un type `rapportAuto` a `rapport_auto = 1` ; changer le type ensuite ne la change pas.
  - `accord requis` : `POST …/audio` sans accord → 409, aucun fichier ; `POST …/accord {par:''}` → 422.
  - `accord gardé` : `{par:'Franchisé A'}` → `enreg_accord_par = 'Franchisé A'`, heure posée ; rejoué une heure plus tard → la première heure reste.
  - `tranche rejouée` : `segment=s1&index=3` deux fois → un seul fichier `s1-00003.webm`, deux réponses 200.
  - `segment refusé` : `segment=../x` → 422 ; corps de 6 Mo → 413.
  - `sans accord rien ne change` : la ligne `viVisiteLigne` d'une visite sans `rapport_auto` a `rapportAuto: false` et `enreg.accordLe: null`.
- [ ] **Step 2 :** `php consultant/bin/tests_visites_rapport_auto.php` → KO (fonctions absentes).
- [ ] **Step 3 :** implémenter (le corps brut par `file_get_contents('php://input')` ; le multipart sur le modèle de `wr_coffre_document`, `coffre.php:360`) ; `deploy.sh` : `prive/visites-audio` créé à côté de `prive/cartes` (l. ~230).
- [ ] **Step 4 :** le banc passe ; les bancs de « Global Constraints » passent.
- [ ] **Step 5 :** commit `Visites lot 3 : accord, visite figée, tranches d'audio reçues`.

### Task 2 : la transcription (ElevenLabs Scribe) et l'effacement de l'audio

**Files :**
- Create : `shared/src/elevenlabs.php`
- Modify : `consultant/src/visites_audio.php` ; `shared/public/api/index.php` (route de cron) ; `consultant/bin/visites_audio_cron.sh` (nouveau) ; `shared/bin/deploy.sh` (la ligne de cron, à côté de celle de `visites_cron.sh`, l. ~772) ; `shared/docs/contrat-api.md`
- Test : `consultant/bin/tests_visites_rapport_auto.php`

**Interfaces :**
- Consumes : Task 1 (`con_visite_transcription`, `vaDossier`).
- Produces :
  - `final class ElevenLabs` : `public static ?Closure $transport` (`fn(string $url, array $champs, string $fichier, string $mime): array{0:int,1:array}`) ; `ElevenLabs::transcrire(string $fichier, string $mime, array $mots, int $delai = 900): array{texte:string, langue:string, duree:float, mots:list<array{texte:string,debut:float,fin:float,locuteur:string}>}` ; lève `ElevenLabsErreur` (message sans clé). Multipart écrit à la main (champs `keyterms` répétés), comme `tr_el_transcrire` (`trooper/src/voix.php:215`), sans toucher `trooper/`. Mots-clés : 2 à 50 caractères chacun, 10 000 caractères au plus ; un 400 qui parle de « keyword » → un second essai avec la moitié.
  - `vaSegmentsParLocuteur(array $mots, float $decalage): list<array{locuteur:string, debut:float, fin:float, texte:string}>` (mots consécutifs du même locuteur réunis ; `locuteur` préfixé du segment : `s1:speaker_0`).
  - `vaPrete(array $t, array $fichiers, int $maintenant): bool` : vrai si la visite est `terminee` et que tous les segments attendus sont là, ou si `derniere_tranche_le` a plus de 2 h (fin jamais reçue), ou statut `a_transcrire`.
  - `vaTranscrire(int $visite): array{ok:bool, erreur:?string}` : par segment (ordre : `f1`, puis `s1`, `s2`… par numéro), les tranches concaténées dans l'ordre en un fichier, envoyées à Scribe ; décalage = somme des durées des segments précédents ; écrit `texte`, `segments`, `langue`, `duree_s`, `modele = scribe_v2`, `cout_usd` (0,40 $ par heure), statut `transcrite`, **efface le dossier** et pose `audio_efface_le`. Un échec : `essais + 1`, `erreur`, et à 2 essais statut `echec` + `journalAdd`.
  - `vaPurger(int $maintenant): int` : efface tout dossier de visite plus vieux que `setting('visitesAudioJours', 7)` jours, et pose `audio_efface_le`.
  - `vaHorloge(): array` : `GET_LOCK('visites_audio', 0)` (repli sans verrou sous SQLite), **une** visite par passage (la plus ancienne prête), puis le brouillon (Task 3) s'il existe, puis `vaPurger`. Route `GET /visites/audio/cron?jeton=` ; `visites_audio_cron.sh` (curl `-m 960`, toutes les 5 minutes, sur le modèle de `ia_controles_cron.sh`).
- [ ] **Step 1 : tests qui échouent** (Scribe remplacé par `ElevenLabs::$transport`, qui renvoie des `words` avec `speaker_id`) :
  - `champs de Scribe` : le transport reçoit `model_id=scribe_v2`, `diarize=true`, `tag_audio_events=false`, pas de `language_code`, les `keyterms` du magasin et du consultant.
  - `segments par locuteur` : mots `[a(sp0),b(sp0),c(sp1)]` → deux segments, textes `a b` et `c`.
  - `deux segments` : `s1` (2 tranches) puis `s2` (1 tranche) → deux appels, le second décalé de la durée du premier ; locuteurs `s1:speaker_0`, `s2:speaker_0` distincts.
  - `audio effacé` : après succès, le dossier n'existe plus, `audio_efface_le` posé, statut `transcrite`.
  - `deux échecs débloquent` : transport en 500 deux fois → statut `echec`, un `journalAdd`, le dossier gardé jusqu'à la purge.
  - `fin jamais reçue` : statut `enregistrement`, dernière tranche il y a 3 h, visite terminée → `vaPrete` vrai.
  - `purge à 7 jours` : un dossier de 8 jours effacé, un de 6 jours gardé.
- [ ] **Step 2 :** banc → KO.
- [ ] **Step 3 :** implémenter.
- [ ] **Step 4 :** banc et bancs globaux verts.
- [ ] **Step 5 :** commit `Visites lot 3 : transcription ElevenLabs, audio effacé`.

### Task 3 : le brouillon par l'IA

**Files :**
- Modify : `consultant/src/visites_audio.php`
- Test : `consultant/bin/tests_visites_rapport_auto.php`

**Interfaces :**
- Consumes : Task 2 (`con_visite_transcription.segments`), `suRapportContenu`, `suChecklistBilan`, `suLangue`, `Anthropic::json(string $system, string $texte, array $schema, int $maxTokens, ?string $modele, int $delai)` (`shared/src/anthropic.php:506`, doublure `Anthropic::$transport`).
- Produces :
  - `vaBrouillonDemande(array $v, array $t): array{system:string, texte:string, schema:array}` : le texte donne la transcription numérotée (un segment par ligne, `[n] locuteur mm:ss texte`), le bilan de la checklist, le dossier de la visite et les plans ouverts ; le schéma demande `champs` (`phrase`, `positif`, `sentiment` 1-5, `execution`, `clients`, `causes`, `diagnostic`, `reco`, chacun `{valeur, passages: list<int>}` aux valeurs fermées de « Global Constraints »), `plans` (`{titre, detail, priorite: P0|P1|P2, echeanceJours, passages}`), `locuteurs` (`{"s1:speaker_0": "consultant" | "franchise" | "equipe" | "inconnu"}`). Rédigé dans la langue `suLangue`.
  - `vaBrouillonAppliquer(array $v, array $b, string $maintenant): void` : écrit dans `con_visite.rapport` (JSON) la clé `brouillon` : `{champ: {valeur, passages, statut: "propose" | "a_cote", par: null, le: null}}` — `a_cote` quand le champ est déjà rempli par le consultant (sa valeur n'est pas touchée) ; sinon la valeur proposée est écrite dans le champ ; les plans en `con_visite_action` (`statut = 'propose'`, `cree_par = 'IA (enregistrement)'`, un événement « proposé d'après l'enregistrement ») et `rapport.plans[id] = false` (décochés) ; garde `locuteurs` ; statut `brouillon`.
  - `vaBrouillon(int $visite): array{ok:bool, erreur:?string}` (appelée par `vaHorloge` après `transcrite`) : échec = `essais + 1`, à 2 → `echec` + `journalAdd`.
- [ ] **Step 1 : tests qui échouent** (`Anthropic::$transport` rend un JSON fixe) :
  - `jamais écrasé` : `positif` déjà écrit par le consultant → sa valeur reste, `brouillon.positif.statut = 'a_cote'` avec la proposition.
  - `proposé écrit` : `reco` vide → la valeur proposée est dans le champ, statut `propose`.
  - `plans décochés` : deux plans proposés → deux lignes `propose` dans `con_visite_action`, `rapport.plans[id] === false`.
  - `langue du magasin` : un magasin `nl` → le `system` demande le néerlandais.
  - `valeurs fermées` : `execution: 'parfait'` rendu par l'IA → le champ est ignoré (pas écrit, pas proposé).
  - `échec IA` : transport en erreur deux fois → `echec`, `journalAdd`.
- [ ] **Step 2 :** banc → KO.
- [ ] **Step 3 :** implémenter (`maxTokens` 8000, délai 180 s).
- [ ] **Step 4 :** banc et bancs globaux verts.
- [ ] **Step 5 :** commit `Visites lot 3 : brouillon du rapport par l'IA`.

### Task 4 : la lecture et la validation du brouillon, le garde-fou de l'envoi

**Files :**
- Modify : `consultant/src/suivi.php` (`suRapportVue`, `wr_suivi_rapport`, `suRapportEnvoyer`, `suHorloge`), `consultant/src/visites_audio.php`, `shared/docs/contrat-api.md`
- Test : `consultant/bin/tests_visites_rapport_auto.php` (et `tests_suivi.php` reste vert)

**Interfaces :**
- Consumes : Tasks 1 à 3.
- Produces :
  - `vaEnvoiBloque(array $v, int $maintenant): ?string` : `null` (libre) ; `'transcription en cours'` (accord donné, statut ni `brouillon` ni `echec`, dernière tranche il y a moins de 24 h) ; `'<n> champs proposés à valider'` (`n` = champs `statut = 'propose'` ; un seul : `'1 champ proposé à valider'`). Statut `echec`, ou plus de 24 h sans brouillon → `null`.
  - `vaSansBrouillon(array $v, int $maintenant): bool` (pour l'écran : « pas de brouillon : à rédiger à la main »).
  - `suRapportVue` ajoute `transcription` (`{statut, segments, locuteurs, duree, langue, audioEffaceLe}` ou `null`), `brouillon` (la clé du rapport), `envoiBloque` (`vaEnvoiBloque`), `sansBrouillon`.
  - `PUT /suivi/rapport/{id}` accepte `valides: list<string>` (champs validés ou corrigés) et `repris: list<string>` (proposition `a_cote` reprise : la valeur proposée remplace celle du champ) : chaque champ passe `valide`, `par = viQui(body)`, `le = maintenant`.
  - `suRapportEnvoyer` : si `vaEnvoiBloque` rend une raison → 409 `{error: raison}`, rien n'est envoyé.
  - `suHorloge` : un rapport bloqué n'est pas envoyé `tel_quel` ; il reçoit les relances (`rappel1`, `rappel2`) dont le texte dit « brouillon non relu ».
- [ ] **Step 1 : tests qui échouent** :
  - `envoi bloqué` : 2 champs `propose` → `POST …/envoyer` 409 `2 champs proposés à valider`, statut du rapport inchangé, aucun courriel.
  - `validé puis envoyé` : `PUT` avec `valides: ['reco','phrase']` → statut `valide`, `par` et `le` posés ; l'envoi passe.
  - `a côté ne bloque pas` : seul un champ `a_cote` → envoi libre ; `repris: ['positif']` met la proposition dans le champ.
  - `transcription en cours` : accord donné, dernière tranche il y a 1 h, statut `enregistrement` → 409 `transcription en cours`.
  - `24 h sans brouillon débloquent` : dernière tranche il y a 25 h, pas de brouillon → envoi libre, `sansBrouillon` vrai.
  - `horloge ne part pas` : `rapportTard = tel_quel`, 49 h passées, 1 champ proposé → pas d'envoi, `rappel1` posé.
  - `sans accord rien ne change` : visite sans accord → `envoiBloque` null, `transcription` null.
- [ ] **Step 2 :** banc → KO.
- [ ] **Step 3 :** implémenter.
- [ ] **Step 4 :** banc, `tests_suivi.php` et bancs globaux verts.
- [ ] **Step 5 :** commit `Visites lot 3 : brouillon relu, envoi gardé`.

### Task 5 : la tablette, l'accord et l'enregistrement sur place

**Files :**
- Create : `consultant/public/assets/js/visites-enreg.js` (l'enregistreur et l'envoi des tranches)
- Modify : `consultant/public/assets/js/visites.js` (carte de démarrage, bande d'enregistrement, étape `constat`, `Idb` version 2), `consultant/public/controle/index.html` (charge `visites-enreg.js`), `consultant/public/controle/sw.js` (liste du cache), le CSS de la tablette si besoin
- Test : `consultant/docs/maquettes/types-visite/lot3/reel-tablette.js` (nouveau, sur le modèle de `lot2/reel-tablette.js` : API simulée en local) → `reel-tablette-accord.png`, `reel-tablette-enregistrement.png`, `reel-tablette-sans-accord.png`

**Interfaces :**
- Consumes : Task 1 (`rapportAuto`, `enreg` dans `/visites/app` ; routes `accord`, `audio`, `audio/fin`).
- Produces :
  - `Idb` (`visites.js:647`) en version 2, store `audio` (keyPath `cle` = `"<visite>|<segment>|<index>"`, valeur `{cle, visite, segment, index, mime, blob}`).
  - `class Enregistreur` (global, `visites-enreg.js`) : `constructor({visite, api, flux?})`, `demarrer(): Promise<void>` (micro par `getUserMedia({audio:true})`, ou le flux donné), `pause()`, `reprendre()`, `arreter(): Promise<void>` (envoie `audio/fin`), `etat(): {duree, envoyees, enAttente, actif, enPause}`, `onChange(fn)`. Un `MediaRecorder` (`audio/webm;codecs=opus`, repli `audio/mp4`) par session, `start(60000)` : chaque `dataavailable` = une tranche (index croissant) écrite dans `Idb.audio` **avant** l'envoi ; un nouveau segment (`s` + n° croissant gardé dans `Idb.cache`) à chaque session (rechargement compris) ; envoi en série (`POST /visites/{id}/audio?segment=&index=`), la tranche effacée d'IndexedDB sur 200 ; relancé sur `online` et au démarrage de la page.
  - Carte « Visite pas encore démarrée » (`tabControle`, ~l. 2509) : pour `rapportAuto`, la carte « Enregistrer la visite ? » de `apres-tablette-accord.png` (case, nom, « accepté à HH:MM », « Démarrer et enregistrer », « Démarrer sans enregistrer », « sans accord, la visite se fait comme aujourd'hui ») ; l'accord part par `ecrire()` (`POST /visites/{id}/accord`).
  - Bande d'enregistrement de `apres-tablette-enregistrement.png` (point de 8 px, durée, « N tranches envoyées · M en attente de réseau », Pause/Reprendre, Arrêter).
  - Étape `constat` : quand la visite a un accord, `etapeBloquante('constat')` rend faux et l'étape dit « Facultatif : le brouillon viendra de l'enregistrement. Ce que vous écrivez ici l'emporte sur la proposition. » ; l'onglet d'étape écrit « facultatif ».
- [ ] **Step 1 :** écrire `reel-tablette.js` (MediaRecorder et getUserMedia simulés dans la page) avec ses vérifications : la carte d'accord est là pour un type `rapportAuto` et absente sinon ; « Démarrer et enregistrer » est grisé tant que la case et le nom manquent ; après démarrage, la bande montre la durée et « tranches envoyées » ; une tranche passe par `POST /visites/{id}/audio?segment=s1&index=0` ; réseau coupé → « 1 en attente de réseau », rétabli → envoyée ; « Suivant » passe l'étape constat vide avec accord, et la bloque sans accord.
- [ ] **Step 2 :** `node consultant/docs/maquettes/types-visite/lot3/reel-tablette.js` → échecs.
- [ ] **Step 3 :** implémenter.
- [ ] **Step 4 :** le script passe (sortie 0) ; comparer les trois captures aux `apres-*.png` et noter les écarts dans `lot3/LISEZMOI.md` (« Après réel »).
- [ ] **Step 5 :** commit `Visites lot 3 : accord et enregistrement sur la tablette`.

### Task 6 : la visio au bureau, le fichier déposé, l'ordre du jour

**Files :**
- Modify : `consultant/public/assets/js/visites.js`, `consultant/public/assets/js/visites-enreg.js` ; le gabarit `annonce` et son rendu (`{enregistrement}`, à côté de `{visio}` et `{photos}`) dans `consultant/src/suivi.php` ; `shared/docs/contrat-api.md`
- Test : `lot3/reel-tablette.js` (cas visio) → `reel-bureau-visio.png` ; `consultant/bin/tests_visites_rapport_auto.php` (courriel) ; `reel-courriel.png` (sur le modèle de `lot2/reel-franchise.php`)

**Interfaces :**
- Consumes : Task 5 (`Enregistreur`), Task 1 (`audio/fichier`).
- Produces :
  - Visite `mode = 'visio'` ouverte au bureau (`controle/#controle/{id}`) : la carte de `apres-bureau-visio.png` (lien de la visio, accord « au début de l'appel », « Enregistrer l'appel », « Déposer un fichier audio »). « Enregistrer l'appel » : `getDisplayMedia({video:true, audio:true})` (la piste vidéo arrêtée aussitôt) + `getUserMedia({audio:true})`, mélangés par `AudioContext` dans un `MediaStreamDestination` passé à `new Enregistreur({flux})`. Sans son d'onglet (navigateur autre que Chrome ou Edge, ou case « partager l'audio » décochée) : un message le dit et propose le dépôt d'un fichier.
  - « Déposer un fichier audio » : `POST /visites/{id}/audio/fichier` (multipart), avec l'état « reçu, transcription en cours ».
  - `{enregistrement}` dans l'ordre du jour d'une visite en visio d'un type `rapportAuto` : le paragraphe de `apres-courriel.png` ; vide sinon.
- [ ] **Step 1 : tests qui échouent** : `courriel visio` (type `rapportAuto`, mode visio → le paragraphe est dans le courriel ; sur place ou sans `rapportAuto` → absent) ; dans `reel-tablette.js` : visite visio → la carte du bureau, « Enregistrer l'appel » appelle `getDisplayMedia` (simulé), le dépôt d'un fichier part en multipart.
- [ ] **Step 2 :** banc et script → KO.
- [ ] **Step 3 :** implémenter.
- [ ] **Step 4 :** verts ; captures `reel-bureau-visio.png`, `reel-courriel.png` notées dans `LISEZMOI.md`.
- [ ] **Step 5 :** commit `Visites lot 3 : visio au bureau, fichier déposé, ordre du jour`.

### Task 7 : l'étape 5, la transcription à côté du rapport

**Files :**
- Modify : `consultant/public/assets/js/suivi-vals.js` (`rapVals` ~l. 1011, `rapCorps`, `rapSauver` ~l. 1154), `consultant/public/assets/js/suivi-tpl.js` (`tplRapport` l. 334), `shared/public/assets/css/app.css` si besoin
- Test : `consultant/docs/maquettes/types-visite/lot3/reel-rapport.js` (nouveau, sur le modèle de `lot2/reel.js` ; réponses de `GET /suivi/rapport` données par le vrai code comme `lot3/rapport.php`) → `reel-rapport.png`, `reel-rapport-transcription.png`, `reel-rapport-sans-brouillon.png`

**Interfaces :**
- Consumes : Task 4 (`transcription`, `brouillon`, `envoiBloque`, `sansBrouillon` ; `valides`, `repris` du `PUT`).
- Produces : l'écran de `apres-rapport.png` : chaque champ du rapport écrit « · proposé » (couleur de la maquette) puis « · validé » avec « <qui> · <jj/mm HH:MM> » ; « Valider » ; corriger un champ proposé le valide ; « N passages » surligne ses passages dans la carte « La transcription » (en tête de la colonne de droite : « 1 h 08 · 3 voix · français », un clic sur un champ, « toute la transcription », la mention « Le son a été effacé le … ») ; une proposition `a_cote` montrée à côté du champ avec « Reprendre » ; les voix nommées d'après `locuteurs` (« Consultant A » = le nom du consultant, « Franchisé A » = le franchisé, sinon « Voix N ») ; les points proposés décochés, « proposé d'après l'enregistrement » ; « Envoyer au franchisé » grisé avec le texte de `envoiBloque` ; les variantes « transcription en cours » et « pas de brouillon : à rédiger à la main » (`apres-rapport-transcription.png`, `apres-rapport-sans-brouillon.png`). Sans transcription, l'écran est celui d'aujourd'hui.
- [ ] **Step 1 :** écrire `reel-rapport.js` avec ses vérifications : 4 « proposé » et « 4 champs proposés à valider » ; « Valider » sur un champ → le `PUT` porte `valides: [champ]` ; « Reprendre » → `repris` ; un clic sur « 4 passages » surligne 4 segments ; le bouton d'envoi grisé puis actif quand tout est validé ; les deux variantes ; une visite sans transcription a l'écran d'aujourd'hui (même HTML que la branche par défaut pour la carte du rapport).
- [ ] **Step 2 :** script → échecs.
- [ ] **Step 3 :** implémenter.
- [ ] **Step 4 :** verts ; captures notées dans `LISEZMOI.md` avec les écarts.
- [ ] **Step 5 :** commit `Visites lot 3 : étape 5, transcription et validation`.

### Task 8 : notes, contrat, mise en ligne

**Files :**
- Modify : `consultant/CLAUDE.md` (entrée « Rapport automatique » : module, table, routes, cron, réglages `visitesAudioDossier`, `visitesAudioJours`, `elevenlabsUrl`, bancs et scripts de captures), `consultant/docs/maquettes/types-visite/lot3/LISEZMOI.md` (« Après réel » complet), `shared/deploy.trigger`
- Test : tous les bancs de « Global Constraints » et `tests_visites_rapport_auto.php` ; les trois scripts `reel-*.js` du lot 3

- [ ] **Step 1 :** relire `shared/docs/contrat-api.md` : chaque route nouvelle y est (accord, audio, audio/fin, audio/fichier, audio/cron, `valides`/`repris` du PUT, champs nouveaux de `GET /suivi/rapport` et de `/visites/app`).
- [ ] **Step 2 :** écrire les notes ; tous les bancs et scripts verts.
- [ ] **Step 3 :** commit `Visites lot 3 : notes et contrat`.
