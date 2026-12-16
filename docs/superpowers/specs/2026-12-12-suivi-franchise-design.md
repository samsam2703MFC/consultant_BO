# « Suivi franchisé » : un cockpit à part, de la signature du contrat à l'ouverture (12/12/2026)

## Intention

Sam (12/12/2026) : « le module formations et suivi doit être déplacé dans un module complètement à part (créer un nouveau
cockpit) et déplacer l'application de formation… et compagnie » ; « à rajouter dans le dépôt de formation » →
`consultant_BO` ; « le countdown part aussi » ; « après signature du contrat on bascule sur le nouveau portail » ;
« oui, déménager tel quel » ; maquette validée (`formation/docs/maquettes/suivi-franchise/` : 01 dossiers, 02 dossier,
03 bascule CRM).

Le CRM (dépôt `atelier-espace-candidat`) reste l'outil du **recrutement** : prospects, candidats, DIP, bail, contrat,
DocuSign, moteur de documents. Tout ce qui suit **la signature du contrat** — le chantier d'ouverture, la formation du
franchisé, son examen, son application — part dans un cockpit à lui, rangé dans le domaine **Formation** de
`consultant_BO` (tables `for_`), comme le registre des portails le prévoyait déjà (« Formations : `crm_fmt_` repris du
CRM », `docs/PORTAILS.md`).

## Objectifs

1. Une page **« Suivi franchisé »** (`/suivi-franchise/`), son rail, ses écrans au design system du cockpit (maquette 01, 02).
2. Le **code serveur** du CRM qui sert après la signature déménage **tel quel** dans `formation/src/` (pas de réécriture
   de la logique : même règles, mêmes calculs, mêmes textes fixes FR / NL / EN).
3. Les **deux applications** (celle du franchisé : rétro-agenda + compétences + examen ; celle des formateurs) partent
   **telles quelles** (React, mêmes écrans), construites et livrées par `consultant_BO`.
4. Les **données** ne voyagent pas (même base `atelierby_db`) : les tables sont **renommées** `crm_…` → `for_…`.
5. Au CRM, la **signature du contrat** fait passer le dossier dans le Suivi franchisé (maquette 03) ; le CRM ne garde
   qu'une lecture de son état.
6. **Rien de ce qu'ont déjà les gens ne casse** : liens et QR des applications (dans des e-mails, des SMS et des PDF
   signés), applications installées sur les téléphones, abonnements aux notifications.

## Non-objectifs

- Pas de réécriture des applications ni de la logique (une réécriture au style du cockpit reste possible plus tard).
- Pas de nouvelle fonction : ce qui existe déménage. Seuls s'ajoutent le passage de relais, la lecture inverse par le
  CRM et le fil des échanges propre au cockpit (maquette 02 ③).
- Le moteur de documents (modèles, Conditions du contrat, Registre légal, PDF), le DIP, le contrat, les avenants et le
  bail restent au CRM. Les **guides** (Guide pré-ouverture, Guide des formations) restent des documents générés par le
  CRM ; ils lisent ce qui a déménagé par l'API.
- La page « Appels aux franchisés » (`/api/v/<jeton>`, avant la signature) reste au CRM.
- Pas de domaine (nom d'hôte) nouveau pour le cockpit.

## Anti-objectifs (ce qui ferait échouer le projet même si tout « marche »)

- Un franchisé dont l'application installée ne s'ouvre plus, qui doit retaper son PIN sans qu'on le lui ait dit, ou
  qui ne reçoit plus ses rappels.
- Un QR imprimé dans un Guide pré-ouverture signé qui mène à une page morte.
- Deux sources de vérité pour la même chose (l'étape d'un dossier, ses cases, ses dates) entre le CRM et le cockpit.
- Le CRM qui lit ou écrit les tables `for_` (et l'inverse, après la bascule) : on passe par l'API (règle 1 des portails).
- Un dossier signé qui n'arrive pas dans le cockpit, ou qui y arrive deux fois.

## Contraintes

- **Même serveur, même base** : le cockpit (`/var/www/consulant_bo`, adresse `https://185.180.206.46/consulant_bo`,
  aucun nom d'hôte) et le CRM (`/var/www/crm`, servi à `/crm/` sur son domaine public, `crm_public_url`) tournent sur
  185.180.206.46 et utilisent `atelierby_db`.
- **Règles de `consultant_BO`** (`CLAUDE.md`, `shared/CLAUDE.md`, `formation/CLAUDE.md`) : tables `for_` du domaine ;
  clés seulement par `shared/src/erp_cles.php` (`erpCle` ne lit pas le portail `rec`) ; un module expose
  `xxRoute($method, $path): ?array`, branché dans `shared/public/api/index.php` ; tables créées par le module
  (`CREATE TABLE IF NOT EXISTS`, `ensureX()`), renommages par migration `shared/db/migrations/NNN_*.php` +
  `shared/src/reorg_tables.php` (les tests exigent qu'aucun ancien nom ne reste dans `*/src`) ;
  `tests_noms_globaux.php` refuse un nom de fonction global en double (un fichier avec `namespace` est ignoré) ;
  `test_chargement.php` bloquant ; mise en ligne par PR dans `claude/new-session-deedox` + ligne dans
  `shared/deploy.trigger`, puis avance rapide de `claude/deploiement-application-serveur-lmz1bm`.
- **Règles du CRM** (`CLAUDE.md` du dépôt CRM) : pas de texte d'aide à l'écran, badges en colonnes fixes, pas d'emoji en
  couleur, design system v2 (Gotham UI, gris chauds, bordeaux) — le cockpit a le même (`docs/DESIGN_SYSTEM.md`).
- **Préfixe `/suivi/franchise` déjà pris** dans le cockpit (page publique des visites) : ne pas l'utiliser.
- **Trooper** peut écrire sur tout `/formation/…` (`shared/src/trooper_service.php`) : exclure les nouvelles routes
  (`TROOPER_INTERDITS`, `TROOPER_LIENS` pour les liens personnels PIN / QR).
- **Accès** : le cockpit n'a que deux rôles (siège, magasin), mot de passe du siège ; en production le mode d'accès est
  `ouvert`. Le Suivi franchisé est réservé au siège (`garde.js` avec `data-siege="1"`). Qui agit : voir « L'équipe ».

## Approches considérées

- **A. Déménager tel quel — retenue (Sam : « oui, déménager tel quel »).** Serveur porté dans `formation/src`, tables
  renommées, écrans du cockpit au style du cockpit (JavaScript sans compilation, comme `/formation/` et `/commercial/`),
  les deux applications React déménagées sans les réécrire. Le plus sûr et le plus rapide ; deux façons d'écrire des
  écrans cohabitent dans le domaine Formation.
- B. Tout réécrire au style du cockpit, applications comprises : homogène, mais ~1 300 lignes d'applications à refaire
  et retester, risque fort sur ce que les franchisés utilisent.
- C. Une section du portail `/formation/` : moins de travail, mais mélange le contenu du réseau (siège) et le suivi de
  personnes ; ce n'est pas « un cockpit à part ».

## Le découpage (décidé)

**Part dans le cockpit** (inventaire complet dans l'annexe A) :
- les **étapes du parcours après « Signature »** (production : Montage financier, Formation, Journée test & examen,
  Soft opening, Ouverture), leurs cases à cocher, dates, délais et règles de blocage ;
- le **countdown** : modèle, dossiers, points, pièces, PIN, appareils, rappels Web Push et e-mails « en retard »,
  l'application du franchisé (rétro-agenda, compétences, examen) ;
- la **formation** des candidats franchisés : formateurs, liens et QR, validations par bloc (photos, signatures),
  rapport et attestation, l'application des formateurs ;
- le **passage de l'examen théorique** (ouverture, essais, passages ; la banque de questions est déjà dans le portail
  Formation) ;
- les **guides par dossier** : équipe, renouvellements, règles d'étape, rappels ;
- les **échanges** (e-mails, SMS, notes) avec le franchisé après la signature : un fil propre au cockpit.

**Reste au CRM** : tout jusqu'à l'étape « Signature » comprise ; le moteur de documents (DIP, contrat, avenants, guides
générés, pack de signature — voir plus bas) ; Registre légal, Conditions du contrat ; l'historique des échanges d'avant
la signature ; la page publique « Appels aux franchisés ».

## Ce qui change pour qui

### Le cockpit « Suivi franchisé » (maquettes 01 et 02)

Page `formation/public/suivi-franchise/` servie à `/suivi-franchise/` (bloc Apache comme `/commercial/` dans
`shared/bin/deploy.sh`, et `/consulant_bo/suivi-franchise/` par l'assemblage), API à `/suivi-franchise/api/cockpit/…`,
routes `/formation/suivi-franchise/…`. Rail (maquette 01) :
- **Ouvertures** : Dossiers en ouverture · Countdown et tâches · Agenda des ouvertures ;
- **Formation** : Candidats en formation · Formateurs · Examens théoriques · Renouvellements ;
- **Après l'ouverture** : Équipes des magasins ;
- Réglages (modèle du countdown, étapes après la signature et leurs cases, règles d'étape) ; liens « CRM —
  recrutement ↗ » et « Portail Formation ↗ ».

Écrans : ce sont ceux du CRM d'aujourd'hui, réécrits au style du cockpit sans changer ce qu'ils font —
- **Dossiers en ouverture** (01) = la vue « Candidats franchisés › Countdown et tâches » + l'avancement formation /
  examen / application, une ligne par dossier, colonnes fixes ; indicateurs en tête (arrivés du CRM, points en retard,
  en formation, examens à ouvrir, prochaine ouverture) ;
- **Le dossier** (02) = l'assistant candidat franchisé (`AssistantContrat.tsx`) pour la partie après la signature :
  frise datée (contrat signé, application créée, étapes 10 à 14, points du countdown, documents ; liseré de la phase
  Formation, ligne « Aujourd'hui »), l'étape en cours (blocs de formation, cases à cocher, « Valider l'étape » grisé
  avec sa raison, « ↩ Étape précédente », « Arrêter »), le fil des échanges, l'application (PIN, QR, lien, appareils,
  renvoyer l'accès), le countdown du dossier, ses formateurs ; « Fiche au CRM ↗ » ;
- **Countdown et tâches** = `VueCountdown.tsx` (liste des dossiers, éditeur, modèle par défaut) ;
- **Candidats en formation / Formateurs** = `VueAppMobile.tsx` ; **Régler l'application** = `AssistantApplication.tsx`,
  ouvert sur un dossier dont le countdown existe déjà (créé au passage de relais) : mêmes quatre étapes (dossier,
  ouverture et points ✓ / ✗ / qui, formateurs, accès), qui modifient au lieu de créer ; « Créer » devient « Enregistrer
  et envoyer l'accès » ;
- **Examens théoriques, Renouvellements, Équipes** = `VueGuides.tsx` (onglets « Par dossier » et « Examen et
  renouvellements ») ;
- **Agenda des ouvertures** : les dates d'ouverture et les rendez-vous du countdown par mois (la seule vue neuve, faite
  des données déjà là).

### Les applications

- **Application du franchisé** (`src/app/`, `AppOuverture.tsx`, `Examen.tsx`) et **application des formateurs**
  (`src/formation/`, `AppFormation.tsx`) déménagent dans `formation/apps/suivi-franchise/` (Vite, React) avec leurs
  manifestes, service workers et polices ; mêmes écrans, mêmes textes.
- **Leurs adresses ne changent pas** : `<crm_public_url>/app/` (`#pin=`) et `<crm_public_url>/formation/` (`#f=`,
  `#c=`), et leurs API relatives `…/api/app/*`, `…/api/formation-app/*`, `…/api/app/pieces/…`. Même origine = la
  session gardée dans le navigateur, le cookie `cdn_app`, l'application installée et l'abonnement aux notifications
  continuent de marcher. Comment (voir « Laissé au builder ») : les fichiers construits sont servis à ces adresses
  depuis l'arbre du cockpit, et ces chemins d'API sont routés vers l'API du cockpit — par des alias Apache sur le domaine
  du CRM (même serveur), sinon par un relais PHP minimal dans l'API du CRM qui transmet la requête à 127.0.0.1.
- Les **clés** restent les mêmes : la paire VAPID des notifications (`vapid_public` réglage du CRM, `vapid_private`
  d'`erp_cles`) et `cdn_cle` (liens signés des pièces) sont recopiées UNE fois dans des lignes `frm` d'`erp_cles`
  (lecture par `erpClesLire(…, 'rec')`) : changer la paire VAPID rendrait muets les téléphones abonnés.

### Au CRM (maquette 03)

- **Passage de relais** : quand le contrat est signé — étape « Signature » validée OU contrat DocuSign déposé (la règle
  `estSigne` d'aujourd'hui) —, le CRM appelle `POST /formation/suivi-franchise/dossiers` du cockpit (jeton de service)
  avec le dossier : identifiant CRM du candidat, nom, e-mail, téléphone, langue, emplacement (id, ville), consultant,
  date de signature, date d'ouverture prévue si connue. Le cockpit crée le dossier, le countdown et le PIN
  (idempotent : un deuxième appel pour le même identifiant ne crée rien et rend le dossier). Échec = le CRM le dit et
  le propose de nouveau (« Envoyer au Suivi franchisé ») ; jamais de création silencieuse en double. Aujourd'hui c'est
  le navigateur qui crée le countdown (`advanceStage`, `AssistantContrat`) : ce sera le serveur du CRM.
- **Assistant candidat franchisé** : s'arrête à l'étape « Signature » (« Le contrat est signé » + « Ouvrir dans le
  Suivi franchisé ↗ » + « ＋ Avenant »). Ses sections et panneaux d'après la signature partent.
- **Fiche** : une pastille « Suivi franchisé · <étape> · J-n ↗ » lue par `GET /formation/suivi-franchise/dossiers/{id}`
  (jeton de service, lecture seule) ; plus de gestes d'après la signature. Le parcours du CRM s'arrête à « Signature » :
  les étapes 10 à 14 ne se valident plus au CRM (l'étape et ses dates se lisent du cockpit).
- **Rail** : SUIVI CANDIDAT FRANCHISÉ garde « Candidats franchisés » (DIP → signature) et prend « Suivi franchisé ↗ » ;
  partent Application mobile, Countdown (Paramètres), Pack et examen.
- **Ce que le CRM continue de lire** chez le cockpit (jeton de service) : l'état d'un dossier (fiche), la date
  d'ouverture et le countdown d'un emplacement (Réseau, `reseau.php`), les points du countdown d'un dossier et son lien
  d'application pour les guides générés (`gd_html`, sections `data-guide`, QR du rétro-planning), le référentiel de
  formation pour les documents (déjà lu chez le portail Formation).
- **Ce que le CRM demande au cockpit** : effacement RGPD et « Recommencer le parcours » / « Remettre au DIP » d'un
  candidat déjà passé (route d'effacement du dossier, `DELETE`, jeton de service), renommage (mise à jour du nom).
- **Pack de signature** : reste au CRM (il joint des documents du CRM) ; il est envoyé APRÈS la création du dossier dans
  le cockpit, dont il cite le lien et le PIN de l'application.
- **Ouverture** : quand le cockpit valide la dernière étape, il prévient le CRM (route d'intégration du CRM) qui pose
  « parcours abouti » sur la fiche — le Réseau et les statistiques du CRM le lisent aujourd'hui.

## Décisions prises après la relecture (12/12/2026)

- **L'équipe** (Sam : « il faut compiler les deux ; tous les portails consultant, développement et formation font partie
  du module consultant back office pour la marque ») : la liste de l'équipe du Suivi franchisé = les comptes ACTIFS du
  CRM (`crm_users`, lus par une route d'intégration du CRM, jeton de service) **réunis** avec les consultants de l'ERP
  que le cockpit connaît déjà (`user_membership(app='CONSULTANT') ⨝ user_profile`, `shared/src/endpoints.php`),
  dédoublonnés par e-mail (casse ignorée), sinon par nom. Elle sert partout où le CRM lisait `crm_users` : consultant
  référent d'un dossier (son e-mail et son téléphone dans l'application), « qui » d'un point du countdown et d'une
  étape, formateurs proposés. **Qui agit** (Sam, 12/12 : « en fonction de où il se logue, adresse du cockpit, on sait quelle est la
  fonction ») : aucune question à l'écran ; l'identité et la fonction viennent de l'endroit d'où l'on arrive —
  depuis le CRM (« Ouvrir dans le Suivi franchisé ↗ », lien signé par le CRM : compte connecté, HMAC du jeton de service,
  durée courte, gardé ensuite dans la session du cockpit) → « Pierre B. · Recrutement & développement » ; depuis le
  cockpit des consultants avec un compte de l'ERP → « Nadia K. · Consultante » ; depuis le portail Formation →
  « … · Formation » ; sinon, mot de passe du siège seul → « Siège ». Chaque écriture porte « nom · fonction »
  (`fait_par`, notes, journaux).
- **E-mails et SMS d'étape** : les étapes d'après la signature gardent leurs envois au franchisé (objet, e-mail, SMS, NL
  / EN, annexes d'étape par langue), recopiés une fois dans `for_sf_etapes` avec leurs traductions, et envoyés par le
  cockpit au moment de « Valider l'étape », après un aperçu (comme au CRM). Les DOCUMENTS générés (Guide des formations,
  aujourd'hui relié à l'étape « Formation ») sont générés par le CRM à la signature : leur lien d'étape passe sur
  « Signature » (reprise au CRM).
- **Étapes du CRM** : les étapes d'après « Signature » quittent `crm_stages` une fois reprises par le cockpit. Un
  dossier passé est marqué au CRM (`crm_candidates.suivi_franchise_le`, date du passage de relais) et son `stage_idx`
  reste sur « Signature » ; ses dates et cases d'après la signature partent au cockpit. Les lectures « a signé » du CRM
  (`aSigne` / `proj_a_signe`, public « signés » des newsletters, `legal_suivi`, Candidats franchisés, badge
  Formulaire) acceptent « au-delà de Signature OU passé au Suivi franchisé ». Les phases du CRM s'arrêtent à la
  phase Contrat ; la phase Formation vit dans le cockpit, même couleur.
- **Création** : le passage de relais crée le dossier, le countdown et le PIN tout seul (Sam, 12/12 : « dans la foulée
  automatiquement créer l'application ») ; l'accès part avec le Pack de signature du CRM, qui cite le lien et le PIN
  rendus par le cockpit ; sans date d'ouverture, le countdown est « à dater » (comme aujourd'hui). L'ajout à la main
  d'un candidat pas encore signé (« Ajouter un candidat… » d'Application mobile) disparaît : le cockpit ne reçoit que
  des dossiers signés.
- **Formateurs désignés** : le cockpit en est propriétaire (table `for_fmt_designations`, reprise une fois des valeurs
  `formateur_<n>` de `crm_doc_valeurs`). Le CRM les lit par l'API quand il génère le Guide des formations ; la fiche du
  CRM les montre en lecture.
- **Fil des échanges** (`for_sf_fil`) : les e-mails, SMS et notes partis du cockpit. Les réponses du franchisé (relève
  IMAP, SMS reçus, accusés de réception SMS) continuent d'arriver au CRM, qui les range sur la fiche : le cockpit les
  lit par une route d'intégration (messages du candidat depuis la signature) et les montre dans le même fil, en
  lecture. Les messages d'avant la signature restent au CRM. Les envois du cockpit sont aussi tracés dans le fil de la
  fiche du CRM (route d'intégration d'écriture, étiquette « Suivi franchisé ») pour que « À traiter » et « SMS non
  reçu » voient tout.
- **Arrêter** dans le cockpit ferme aussi la fiche du CRM (motif et note, sans e-mail) ; rouvrir la rouvre ; la dernière
  étape (« Ouverture ») pose « parcours abouti ». Une seule route d'intégration du CRM (`POST
  /v1/integration/recrutement/dossier-statut`).

## Les données

- **Renommées** (migration `shared/db/migrations/008_*`, groupe `FOR` de `reorg_tables.php`, une seule commande
  `RENAME TABLE`, jamais de DROP) : `crm_cdn_*` → `for_cdn_*` (9 tables), `crm_fmt_*` → `for_fmt_*` (4),
  `crm_exam_ouverture` / `crm_exam_passage` → `for_exam_ouverture` / `for_exam_passage`, `crm_gd_equipe` /
  `crm_gd_recyclages` / `crm_gd_rappels` → `for_gd_*`. Pendant la bascule, une **vue à l'ancien nom** garde le code du
  CRM pas encore mis à jour en vie (règle 3 des portails) ; elles sont retirées quand le CRM n'en parle plus.
- **Clé du dossier** : aujourd'hui tout est rattaché au NOM du candidat (`prospect`). Le cockpit garde le nom (affichage)
  mais rattache par l'**identifiant CRM du candidat** (`crm_candidates.id`), posé une fois sur les lignes existantes par
  la reprise (correspondance par nom, homonymes nommés et non rattachés) et donné par le passage de relais ensuite.
- **Nouvelles tables** `for_fmt_designations` (voir plus haut), `for_sf_dossiers` (identité reçue du CRM, étape courante, dates et cases des étapes d'après la
  signature, consultant, statut ouvert / arrêté / ouvert au public) et `for_sf_fil` (échanges avec le franchisé).
  `for_sf_etapes` : les étapes d'après « Signature » et leurs cases (`jalons`), reprises une fois de `crm_stages`
  (noms, ordre, cases, délais, « qui »), ensuite réglées dans le cockpit.
- **Reprise des dossiers en cours** : chaque countdown existant devient un dossier ; son étape et ses dates viennent de
  `crm_candidates.stage_idx` / `stage_dates` / `jalons_etat` pour les étapes d'après « Signature ».
- **Réglages** du CRM recopiés une fois dans le cockpit (`ceo_app_setting`) : `guides_regles`, `formation_poles`,
  `formation_repere`, `formation_blocs_heures`, et les drapeaux de semis du countdown (pour ne rien semer deux fois).
- Les reprises sont idempotentes et laissent un bilan lisible (comme les reprises du CRM).

## La bascule (ordre de mise en ligne)

1. **Cockpit** : module, tables renommées + vues de compatibilité, reprise, page, applications construites, routes
   d'intégration. Le CRM continue de tourner sur les vues ; personne ne voit encore rien.
2. **Adresses des applications** routées vers le cockpit (alias ou relais) — vérifié avec un vrai téléphone installé.
3. **CRM** : passage de relais, lectures par l'API, retrait des modules, écrans et entrées de rail.
4. **Retrait des vues** de compatibilité quand le CRM n'en lit plus aucune (la même preuve que C11 :
   `performance_schema`, quelques jours).

Chaque étape est mise en ligne séparément, après accord de Sam.

## Laissé au builder

- Comment servir les adresses `/crm/app/`, `/crm/formation/` et leurs API depuis le cockpit (alias Apache sur le domaine
  du CRM ou relais PHP), après avoir lu la configuration Apache du serveur.
- Construire les applications dans `deploy.yml` (`actions/setup-node`, Node 22) ou committer leurs fichiers construits
  (précédent : `panel/public/tablette/`) ; dans les deux cas, exclure le bundle du `node --check`.
- Espace de noms PHP (`namespace`) ou préfixe court pour le code porté (les deux respectent `tests_noms_globaux.php`).
- Remplacement des fonctions du CRM par celles du cockpit : `smtp_send` → `Smtp::envoyer` + `docMail`,
  `sms_api_send` → `smsPartir`, `docpdf_rendre` → `rapPdfRendu`, `setting` → `setting()` / `settingEcrire()`,
  Web Push → `pushEnvoyer` (abonnements gardés dans `for_cdn_push`, pas `ceo_push_abonnement`), traductions des textes
  saisis (`cdn_traduire`) → cache propre au domaine + `Anthropic` du cockpit, ou appel au CRM.
- Tests des modules à la manière de `formation/bin/tests_*.php` (SQLite en mémoire), test de chargement, recette sur le
  banc.

## Annexe A — inventaire de ce qui part (CRM, 12/12/2026)

API (`app/crm/api/lib/`) : `countdown.php` (1 422 lignes), `formation.php` (1 843 ; ses `fmt_*_html` qui fabriquent des
sections de documents restent au CRM), `examens.php` (394 ; les routes `sources-examen` restent au CRM), `guides.php`
(830 ; `gd_html` reste au CRM et lit le cockpit). Routes : `/countdown*`, `/formation/suivi|formateur|envoyer|
nouveau-lien|rouvrir|rapport|attestation`, `/examens/*`, `/guides*` sauf `/guides/html`, publiques `/app/*`,
`/formation-app/*` ; passes `cdn_passe`, `gd_passe` (cron et `read_state`).
Écran (`app/crm/web/src/`) : `VueCountdown.tsx`, `VueAppMobile.tsx`, `VueGuides.tsx`, `AssistantApplication.tsx`,
`PanneauxFranchise.tsx` (sauf `PanneauBail`), la partie « Countdown et tâches » de `VueFranchises.tsx`, les sections
d'après la signature d'`AssistantContrat.tsx`, `src/app/*`, `src/formation/*`.
Dépendances inverses au CRM à reprendre : `candidat_effacement`, `candidat_recommencer`, `candidat_remise_dip`,
renommage `/candidates/rename`, `reseau.php`, `recherche.php`, `crm_passes`, `read_state`, les reprises de cases
d'étapes d'après la signature, `docmerge.ts` / `GenererDossier.tsx` (guides), `App.tsx`, `route.ts`, `CommandBar.tsx`.
