# CLAUDE.md — trooper/ (Troop, l'assistant vocal du PDG · L'Atelier By)

Lire aussi le `CLAUDE.md` de la racine et `shared/CLAUDE.md`.

## Ce dossier (ajouté le 28/11/2026, demande de Sam : « push it on consultant bo, and online »)
- `public/trooper/` : la page mobile (onglets Trooper · Questions · Mémoire) et son API à côté. Plus de roue sur
  l'écran (29/11/2026, Sam : « take off paramètre dans l'application ») : les RÉGLAGES DE TROOP (la « roue » de ce
  document : moteur, effort, voix, clés, dépôts et API, crédit, budget…) s'ouvrent à l'adresse `/trooper/#reglages`, par
  le lien « Réglages de Troop » du rail du back office ; un consultant ou un franchisé y trouve sa déconnexion
  d'elle (`public/trooper/api/*.php`), servie à `/trooper/` (alias Apache de `shared/bin/deploy.sh`).
- `src/` : le code serveur (base, schéma, caractère, Claude, dépôts, outils, boucle, missions). Il ne se charge PAS
  dans l'API du cockpit (`trooper` n'est pas dans `DEPOT_DOMAINES`) : chaque fichier commence par
  `defined('TROOPER') || exit;`.
- `bin/worker.php` : un sous-agent, dans son propre processus (lancé par l'ordonnanceur de `src/missions.php`).
- `tests/e2e_trooper.php` : le test de bout en bout (faux serveur Claude `tests/faux_claude.php`, SQLite, vrais
  processus) : `php trooper/tests/e2e_trooper.php`. `tests/e2e_cockpit.php` : le mode cockpit sur une base MySQL de
  test (connexion du siège, clé d'erp_cles, sous-agents, Formation sur `tests/faux_cockpit.php`).

## Règles propres
- **Tables** : préfixe `ai_tro_` (29/11/2026, Sam : « toutes les tables de la suite sont ai_tro_ » ; `troop_` avant) :
  ai_tro_reglages, ai_tro_regles, ai_tro_regles_hist, ai_tro_conversations, ai_tro_messages, ai_tro_questions,
  ai_tro_missions, ai_tro_actions, ai_tro_memoire, ai_tro_depots, ai_tro_classes, ai_tro_api, ai_tro_dossier, créées
  au premier appel (`src/schema.php`). Aucune autre table n'est écrite. Le renommage : migration
  `shared/db/migrations/007_trooper_tables.php` (registre `shared/src/reorg_tables.php`, groupe TRO), et
  `tr_schema_renommer` fait la même chose si Troop passe avant elle (jamais de tables vides à côté des anciennes ; index
  renommés). Test : `php trooper/tests/renommage_tables.php`.
- **Tout Trooper est dans ce dossier** (29/11/2026, Sam : « recentrer tout ce qui est Trooper dans un dossier ») : code,
  page, API, tests, polices, et les vérifications de fin de livraison (`bin/deploy_verifier.sh`, lu par
  `shared/bin/deploy.sh`). Restent dehors, parce qu'ils appartiennent à d'autres : l'alias Apache `/trooper/` et le
  paquet `librsvg2-bin` (`shared/bin/deploy.sh`, qui configure tout le serveur), et le point d'entrée de Troop dans le
  module Social (`marketing/app/api/social/src/troop.php`, l'application Marketing).
- **Lu dans le cockpit, jamais écrit** : `ceo_app_setting` (authSecret, authPasswordHash, réglage `anthropic`) et la
  clé `anthropic_api_key` / `anthropic_workspace_id` par `erpCle()` — le seul accès à `erp_cles` (avec, depuis, les jetons
  GitHub, SMSAPI, la clé admin Anthropic et le jeton de service `erp_jeton_service`, tous par `erpCle()`).
- **La Formation, en lecture et en écriture** (28/11/2026, Sam : « Troop est relié aussi à la formation, lecture et
  écriture ») : par l'API du cockpit, jamais dans les tables `for_` — outils `formation_lire` (GET) et
  `formation_ecrire` (POST, PUT, PATCH ; DELETE seulement après confirmation du PDG à l'écran), `src/outils.php`.
  Appel à `TROOPER_COCKPIT_URL` (défaut `http://127.0.0.1`) + `/formation/api/cockpit/formation/…`, en siège (cookie
  `cockpit_s` signé de 5 minutes). Chaque écriture est gardée dans `ai_tro_actions` (genre `formation`). Les routes des
  tablettes (`/formation/sop/tablette/…`) sont refusées.
- **Les données du cockpit, en lecture** (28/11/2026, Sam : « relie aussi Troop au marketing en lecture », puis « il
  doit avoir accès aux mêmes données que les dashboards et le back office ») : outil `cockpit_lire`, GET sur toute l'API
  du cockpit (`TROOPER_COCKPIT_CHEMIN`, défaut `/consulant_bo`, + `/api/cockpit/…`, en siège) — ventes, exploitation,
  production, réseau, visites, marketing, fidélité, formation, tablettes… Fermées à Troop (`TR_COCKPIT_INTERDITS`) : le
  coffre-fort, `auth`, `acces`, `admin`, et les routes qui lancent un travail (cron, sync, envoi, import, publier…).
  Aucun outil n'y écrit, sauf la Formation. Hors des outils, le back office compte ses ouvertures (domaine `usage` de
  `tr_cockpit_api` : `POST /ecrans/vue` et `POST /ecrans/rail` seulement, voir « Le back office au bureau »).
- **Le module Marketing et le site public Landing, en lecture** (28/11/2026, Sam : « relie aussi landing et marketing
  à Troop ») : `marketing_module_lire` (GET `TROOPER_MARKETING_URL`, défaut `http://127.0.0.1/marketing/api/v1/marketing`,
  avec le jeton de service `X-Marketing-Service` du fichier `service-token` que lit déjà `marketingAppel` — jamais
  renvoyé à Claude ; `/session`, `print`, `generate`, `export` fermés) et `landing_lire` (GET
  `TROOPER_LANDING_URL`, défaut `http://127.0.0.1/landing`, `lp_api.php?r=…`, routes publiques de contenu). Leur code :
  `marketing/app/` de ce dépôt (depuis le 09/12/2026) et le dépôt `landing`, lus par GitHub comme les autres (jetons).
- **Tous les dépôts de l'entreprise** (28/11/2026, Sam : « relie aussi les autres repos à Troop ») : `TR_DEPOTS_CONNUS`
  (`src/depots.php`) liste les 28 dépôts (samsam2703MFC et ThaiZu). Les publics se lisent SANS jeton (API GitHub
  anonyme, 60 requêtes/heure) ; les 6 privés attendent un jeton. À la première ouverture de Troop sans aucun dépôt
  connu, une synchronisation part seule (une fois ; `TROOPER_SANS_SYNCHRO_AUTO` pour l'empêcher).
  **Les dépôts versés** (09/12/2026, Sam : « repointe Trooper vers consultant_BO ») : `TR_DEPOTS_VERSES` — `marketing` →
  `consultant_BO`, dossier `marketing/app` ; `signage` → dossier `signage` ; `social` (fondu dans le Marketing le 06/11) →
  `marketing/app`. Leur nom mène au dossier du dépôt d'accueil (`tr_depot` : `dossier`, `verse_de`) : lire, lister,
  chercher, classes, historique et pull request s'y limitent et y rapportent les chemins (`tr_depot_chemin`) ; un audit
  n'y est pas enregistré (celui de consultant_BO reste le sien). Leur ligne d'`ai_tro_depots` est inactive (schéma 11, puis
  chaque synchronisation : `tr_depots_verses_retirer` retire aussi l'index des classes et la copie locale) : jamais le code
  gelé à la place du vrai. Test : `e2e_trooper.php`.
- **La voix ElevenLabs** (28/11/2026, Sam : « meilleurs modèles vocaux », choix ElevenLabs) : `src/voix.php`,
  `public/trooper/api/voix.php` (text-to-speech « with-timestamps », mp3, réglage de voix par volume). Clé : la roue
  de Troop, sinon `erp_cles` sous `elevenlabs_api_key`, sinon `ELEVENLABS_API_KEY` ; jamais envoyée au téléphone. La
  page joue l'audio, cale la bouche sur le minutage des caractères et ajoute l'effet robot (Web Audio) ; en panne,
  elle reprend la voix du navigateur. Actif dès que la clé est là (Sam : « mettre ElevenLabs actif ») : sans voix
  choisie, `tr_el_voix_choisie` prend d'office une voix d'homme du compte (essai raté retenté après 10 min). Voix par
  défaut : **Siba** (`TR_EL_VOIX_DEFAUT`, homme parisien ; Sam : « mets Siba comme voix par défaut »), posée une fois
  (`voix.defaut_pose`) ; un choix fait ensuite dans la roue est gardé.
- **La langue de la PWA : un drapeau en haut** (02/01/2027, Sam : « met le choix de la langue au-dessus (drop flag)
  french polish and english », puis « rends-le le plus fluide possible », « même fluidité que lorsque je dicte à Claude
  Code » ; maquette `docs/maquettes/langue-et-dictee/`, validée : le drapeau commande « Tout, réponse comprise », la
  relecture « Oui, par défaut ») : une pilule `🇫🇷 FR ▾` dans l'en-tête de `/trooper/` (`index.html`, `.langue` d'`app.css`,
  `langueRendre` / `langueMenu` / `langueChoisir` d'`app.js`), trois langues — `TR_LANGUES` de `src/base.php`
  (`fr-FR`, `pl-PL`, `en-GB` ; pour chacune : son code Scribe `fra` / `pol` / `eng`, son drapeau, son nom, sa consigne).
  `tr_langue()`, `tr_langue_poser()`, `tr_langue_champ()` ; le choix va dans le réglage `langue` (au PDG seul) et dans le
  téléphone (`localStorage troop.langue`, qui l'emporte : le changement est immédiat, rien n'attend le serveur). Chaque
  appel de l'API porte `?l=<langue>`, que `api/_amorce.php` pose. **Ce que le drapeau commande** : la dictée Scribe
  (`language_code` de `tr_el_transcrire`), la dictée du téléphone (`r.lang`), la voix (`language_code` de
  `tr_el_dire` — défaut `fr-FR` : les agents des magasins, `src/boutiques.php`, restent en français), les mots de l'écran
  (dictionnaire `MOTS` d'`app.js` : onglets, micro, saisie, accueil), le salut (`TR_ACCUEIL` de `src/caractere.php`) et
  **la réponse de Troop** (une ligne du CONTEXTE, `tr_contexte` de `src/agent.php` : elle vaut dès la question suivante,
  sans conversation neuve). Le reste (back office, agents des magasins, Formateur, rapports) ne bouge pas.
- **La dictée aussi fluide que celle de Claude Code** (02/01/2027, même demande) : l'API de Claude **ne prend pas
  l'audio** (texte, images, PDF seulement) — ce qui rapproche la dictée de Troop de celle de l'appli Claude, c'est Scribe
  **puis** une relecture. Trois choses, toutes coupables dans Réglages de Troop → Dictée :
  - **le texte en direct** (`ecoute.direct`, 1 par défaut) : `ecouteDirecte()` de `voix.js` fait tourner la dictée du
    navigateur EN PARALLÈLE de l'enregistrement (`interimResults`, relancée sur `onend`) ; les mots s'écrivent pendant
    qu'il parle, puis le texte de Scribe les remplace. Si Scribe tombe, la phrase entendue en direct part quand même
    (`surErreur(e, scribe, secours)` d'`app.js`, avec un mot d'explication) au lieu d'être perdue ;
  - **la relecture par Claude** (`ecoute.relecture`, 1 par défaut ; `ecoute.relecture_modele`, Haiku 5.5) :
    `tr_dictee_relire` de `src/voix.php` — ponctuation, « euh » retirés, nombres et montants en chiffres, noms de la
    maison, dans la langue du drapeau ; JAMAIS le sens, jamais une réponse à la place du texte. Elle ne part que si le
    texte en vaut la peine (`tr_dictee_a_relire` : plus de 18 caractères et 4 mots, et un signe — tics, pas de
    ponctuation finale, nombres en lettres, longue phrase sans virgule), avec `thinking: disabled` et l'effort `low` ;
    garde-fou anti-dérive (longueur entre 0,5× et 1,4× du brut, sinon le brut part tel quel), refusée au-delà de 70 % du
    plafond du jour, et toute panne rend le brut. ≈ 0,0002 € la dictée. `api/ecoute.php` rend `{texte, brut, relu,
    secondes, langue}` ;
  - **une panne de Scribe ne condamne plus la séance** : `S.scribeEnPanne` garde l'heure, la dictée suivante réessaie
    Scribe passé 5 minutes (avant : tout le reste de la séance partait sur la dictée du téléphone).
  Vérifié dans un navigateur sur le code livré : `node trooper/docs/maquettes/langue-et-dictee/verif.cjs` (17 points,
  mode cadre compris). La relecture n'a pas pu être essayée contre la vraie API (aucune clé Anthropic dans la session).
- **Le flux ne doit pas rester muet** : `api/parler.php` écrit un commentaire SSE toutes les 10 s pendant les attentes
  (`tr_signe_de_vie`, branché sur les curl par `tr_curl_vivant()` et entre deux outils) ; si le flux coupe quand même
  (« network error » sur le téléphone), la page suit la question (`questions.php?id=`) jusqu'à sa réponse.
- **Règles dictées après la version 1** (`TR_CARACTERE_AJOUTS`, `src/caractere.php`) : écrites une fois dans
  `ai_tro_regles` (auteur « pdg », nouvelle version du caractère), puis retouchables comme les autres ; une entrée
  « retirer » (7e champ) passe une règle existante en « retirée », une fois (marque `….retrait`).
- **Le salut de l'assistant, ton Iago** (29/11/2026, Sam : « on retire tous les sapeurs et compagnie. On garde un ton
  cynique type Iago (dans Aladdin) », puis « il est l'assistant, donc il devrait lui dire : Hello, on est à xxx % de
  l'objectif aujourd'hui. Comment puis-je t'aider ? ») : règles `salut_assistant` et `ton_iago` ; retirées : les
  règles de sapeur (`salutation`, `salutation_toujours`) et `salut_chef`. Le chiffre : `tr_objectif_jour` (la journée
  du jour de `/exploitation/periode` du cockpit : CA réalisé ÷ objectif du jour, gardé 5 min dans `objectif.jour` ;
  null sans objectif ou hors cockpit — jamais inventé) ; `tr_phrase_accueil` ; `api/accueil.php` pour l'ouverture de
  la page ; le contexte le donne quand le PDG salue. `api/salut.php` et `worker.php salut` n'existent plus.
- **Les SMS par SMSAPI** (28/11/2026, Sam : « rajoute la possibilité d'envoyer des SMS via SMSAPI ») : `src/sms.php`.
  L'outil `envoyer_sms` PRÉPARE un SMS (`ai_tro_actions`, genre `sms`) ; il ne part qu'après la confirmation du PDG à
  l'écran (`questions.php`, op confirmer). Jeton : roue → Clé API → SMSAPI (réglage secret `sms.smsapi_cle`), sinon
  `erp_cles` « smsapi_token », sinon `SMSAPI_TOKEN`. Plateformes .com puis .pl (celle qui marche est retenue,
  `sms.plateforme`), expéditeur `sms.expediteur` (refusé → reparti sans), indicatif par défaut `sms.pays` (32).
  Test : faux SMSAPI `tests/faux_smsapi.php`.
- **Plus rapide** (28/11/2026, Sam : « comment accélérer les réponses ? », puis « fais les trois ») :
  - effort automatique (`tr_effort_pour`, réglage `effort.auto`, 1 par défaut) : `low` pour un bonjour, `medium` pour
    une phrase courte sans travail, l'effort du travail (Élevé depuis le 29/11/2026, Extra au choix) dès qu'il y a
    chiffres, code, analyse, SMS… ;
  - voix ElevenLabs **Flash** (`eleven_flash_v2_5`) par défaut, mesurée deux fois plus rapide que Multilingual
    (0,3 s contre 0,6 s) ; « Qualité » dans la roue ;
  - dictée **ElevenLabs Scribe v2** (`api/ecoute.php`, `tr_el_transcrire`) : le téléphone enregistre, Scribe
    transcrit en français avec les mots de la maison (`TR_ECOUTE_MOTS` + `ecoute.mots` de la roue). En panne, la page
    repasse sur la dictée du téléphone pour la session. Testé contre le vrai Scribe.
  - les mots de Scribe viennent aussi du cockpit (28/11/2026, Sam : « rajoute tous les termes : noms de magasins,
    produits, catégories, franchisés, consultants, fournisseurs ») : `TR_ECOUTE_SOURCES` (`/stores`, `/consultants`,
    `/fournisseurs`, `/produits/parametrage/liste`, produits inactifs sautés), relus chaque jour en tâche de fond
    (`worker.php mots`, `tr_ecoute_mots_relire`) ou par « Relire le cockpit » dans la roue. Budget de Scribe : 5 000
    jetons (mesuré : 1 000 mots refusés) → `TR_ECOUTE_BUDGET` caractères, par priorité maison > roue > magasins,
    franchisés, consultants > catégories, fournisseurs > produits ; refus « keyword » → réessai avec moitié moins.
- **Design v2 du robot** (28/11/2026, second zip du design) : `public/trooper/trooper-robot.js` est la v2 (même API que la
  v1, plus la bouche paramétrique : 16 visèmes dont EU, AN, ON, IN, CH ; `buildTimeline`, `sampleMouth`, `MouthSpring`,
  `speakParams`, `headBob`). `voix.js` anime la bouche en continu à chaque image, sur le minutage d'ElevenLabs (mots
  de l'alignement ↔ timeline) ou sur la vitesse de la voix recalée à chaque début de mot ; l'ancien système par
  visèmes reste en repli si le moteur n'a pas la v2.
- **Une vraie PWA** (28/11/2026, Sam : « faire de Trooper une vraie PWA, avec le logo en icône ») : `manifest.webmanifest`
  (id, raccourcis Questions et Mémoire `?vue=`, icônes « any » et « maskable »), `sw.js` (la coquille : réseau d'abord,
  cache en secours ; l'API `/api/` jamais en cache ; clic sur une notification → Troop), icônes `troop-*.png` (la tête
  du robot du design sur le rouge rubis, rendues par `trooper-robot.js`), bouton « Installer Troop » dans la roue
  (consignes Safari sur iPhone), notifications par le service worker (Chrome Android refuse `new Notification`).
  Le serveur a un certificat Let's Encrypt d'adresse IP : le service worker s'enregistre. Vérifié dans Chromium :
  aucun obstacle à l'installation, page rouverte hors ligne.
- **Le crédit Anthropic dans la roue** (28/11/2026, Sam : « rajoute dans la roue le montant de crédit chez Anthropic
  Console ») : `src/credit.php`, `api/credit.php`. Anthropic n'expose PAS le solde prépayé par API (Admin API et API
  Usage and Cost Analytics vérifiées : coûts « avant crédits ») : le PDG relève le solde dans la Console (roue → Clé
  API, `anthropic.solde`, daté `anthropic.solde_le`), Troop soustrait les dépenses depuis — toute l'organisation avec
  une clé admin (`anthropic.cle_admin` secret, sinon `erp_cles` « anthropic_admin_key », `GET
  /v1/organizations/analytics/cost`, beta `analytics-usage-cost-2026-08-24`, 31 jours par requête, retard 4 à 24 h),
  sinon les seules dépenses de Troop (jetons de `ai_tro_messages.conso` × `TR_PRIX_MODELES`). Cache 15 min.
- **Écrit concis** (28/11/2026, Sam : « faire en sorte que l'output qu'il écrit soit concis ») : règle dictée « À l'écrit »
  (`TR_CARACTERE_AJOUTS`, réponse d'abord, 3 à 8 lignes, pas d'introduction ni de conclusion) et curseur Concision
  posé à 90 une fois (un ajout « force » ; chaque ajout a sa marque `caractere.ajout.<type>.<clé>`, un déplacement
  ultérieur dans la roue est gardé). La conversation en cours l'apprend par un message système.
- **Mode de secours des outils serveur** (28/11/2026, « source tool … not found for tool use block … ») : si l'API refuse
  de relire des blocs d'outils serveur de l'historique, la conversation passe en `conv.<id>.sans_serveur` (réglage) et
  ses anciennes réponses repartent sans ces blocs (`tr_messages_sans_serveur`) ; la question repart une fois.
  `worker.php diag` (journal du déploiement) détaille ces blocs (type, fin d'identifiant, nom, appelant, champs).
- **Le dialogue en scène** (28/11/2026, Sam choisit la maquette C2 : « ça doit rester rapide à l'utilisation ») : les
  bulles s'empilent à droite (`#pile`), celles de Troop pointent vers le robot fixé en bas à gauche ; l'échange qui se
  termine passe dans le fil (`archiver`, deux échanges gardés, sans leur détail), pâli. Pas d'appel ni d'animation en
  plus. Les maquettes : A messagerie, B robot en haut, C1/C2/C3 bande dessinée.
- **Le repos** (28/11/2026, Sam : « si pas de réponse, retirer les bulles, Troop revient au milieu de l'écran ») : classe
  `repos` sur `#vue-troop` à l'ouverture, après « Nouvelle » et une minute sans geste après la dernière réponse
  (`auRepos`, `repos`) : plus de bulles ni de fil, le robot en grand au centre, sa phrase dessous sans bulle. La
  question suivante remet la scène.
- **Plus d'accent street, plus cynique, il crie** (28/11/2026, Sam : « retirer l'effet street, mais fais-le plus
  cynique, de temps en temps il doit crier si tout ne va pas bien ») : ajouts `accent` standard et `franchise` 95
  (« force »), règles `cynique` et `crier` (`[[voix:crie]]` avec [[fache]]/[[alerte]] quand quelque chose ne va pas,
  pas à chaque réponse ; `hurle` pour le grave) ; le protocole dit « crie quand quelque chose ne va pas ».
- **Économe** (29/11/2026, Sam devant la Console — 24 $ ce mois, 15 $ et 5 millions de jetons d'entrée en un jour, solde
  négatif : « une utilisation pareille est beaucoup de trop ») :
  - Sonnet 5.5 par défaut (4 fois moins cher que Fable 5.2, qui reste au choix dans la roue : « toujours le plus
    puissant ») — **remplacé le 03/12/2026** (Sam : « passe sur Fable ») : Fable 5.2 est le modèle choisi, posé UNE fois
    (`tr_economie_poser`, marque `fable.pose`), un autre choix fait ensuite dans la roue est gardé. Le plafond du jour
    reste celui de la roue (3 € à l'origine ; 10 € sur le serveur le 03/12/2026) : il est atteint environ 4 fois plus vite qu'avec
    Sonnet ; effort du travail Élevé (`high`, Extra au choix) ; 3 sous-agents à la fois ; salutation de sapeur sur
    Haiku 5.5. Posé UNE fois sur l'installation existante (`tr_economie_poser`, marque `economie.posee`) ;
  - conversation neuve à 100 000 jetons de contexte (600 000 avant : chaque question renvoyait tout), après 2 h sans
    question, et quand le modèle change (la réflexion d'un modèle ne se relit pas avec un autre) ;
  - retours d'outils à 15 000 caractères (`TR_SORTIE_MAX`, 40 000 avant) ;
  - **plafond du jour en euros** (29/11/2026, Sam : « ça doit me coûter max 3 euros par jour » ; `budget.jour`, 3 € ;
    roue → Clé API ; 0 = sans limite), sur les dépenses estimées de Troop depuis minuit (`tr_cout_conso` : jetons et
    recherches web ; comptées 1 € = 1 $ par prudence, `TR_DOLLARS_PAR_EURO`) : à 70 % → effort rapide, pas de mission
    ni d'audit, pas de nouvelle salutation ; au plafond moins une marge (0,50 € pour 3 €) → plus AUCUN appel à Claude
    jusqu'à minuit, vérifié avant chaque appel (`tr_boucle` : tours longs et sous-agents compris). Sortie plafonnée à
    16 000 jetons par appel. Les voix et la dictée ElevenLabs (abonnement à part) n'y sont pas comptées (celles des
    boutiques, si : leur budget du mois, voir « Le community manager des boutiques ») ;
  - autonomie des sous-agents posée à 50 (ajout « force ») : il demande avant de lancer une mission ;
  - `worker.php diag` (journal du déploiement) commence par les dépenses des 7 derniers jours par jour, modèle et genre
    de conversation (`tr_depenses_resume`).
- **Analyse complète et audit, seulement à la demande expresse du PDG** (29/11/2026, Sam : « mets un bouton analyse
  complète et audit, seulement sur demande expresse de ma part » ; il choisit : code ET entreprise, plafond à part) :
  bouton de la roue (`api/analyse.php`, confirmation) et bouton « Analyse complète et audit » de la page Dépôts
  (`depots.php` op `audit`). `tr_analyse_complete_lancer` : synchro des dépôts + 5 analystes du cockpit (`TR_ANALYSES` :
  ventes, exploitation et qualité, réseau, marketing, formation), puis un auditeur par dépôt, puis la synthèse ; une à la
  fois. Troop ne la lance JAMAIS : son outil `lancer_audit` la PROPOSE (action `audit` à confirmer à l'écran). Plafond
  à part, en euros (`budget.audit`, 15 €, pris au lancement, dans les paramètres de la mission) : ses conversations
  sont du type `expres`, hors du plafond du jour (`tr_depense_troop(…, true)`), comptées par `tr_expres_depense`,
  arrêt avant chaque appel à 90 % (`tr_expres_arret`), plus d'auditeurs lancés une fois le plafond atteint.
- **Il annonce la durée** (29/11/2026, Sam : « quand tu cherches, annonce-moi combien de temps et donne-moi quelque chose à
  faire, va boire un café (3 min), va faire un jogging (60 min)… 3 variantes, de 5 s (attends, je suis prêt) à va dormir
  (6 h) ») : règle dictée `duree` (barème de 9 durées × 3 variantes), recalée sur ses durées réelles que le contexte
  lui donne (`tr_durees_reelles` : médiane et plus long des 30 dernières réponses, médiane des 10 dernières missions).
- **Les posts Facebook** (29/11/2026, Sam : « tu dois pouvoir me créer des posts Facebook, me montrer ce que ça donne, et
  quand je te demande de les poster, tu me les postes » ; il choisit : la page de marque par défaut, un magasin quand il
  le nomme ; des photos existantes) : `src/facebook.php`, par le module Social du Marketing (dépôt marketing,
  `api/social/src/troop.php`, `TROOPER_SOCIAL_URL`, défaut `http://127.0.0.1/marketing/social/api/v1/social`), au
  jeton de service `erp_jeton_service` d'`erp_cles` (en-tête `X-Service-Token`, jamais montré). Jamais Meta en direct.
  `preparer_post_facebook` crée un BROUILLON dans le calendrier Social (rien ne part) et une action `facebook` en
  attente : l'écran montre le post comme la Page le montrera (`carteFacebook`). Il part par le bouton « Publier sur
  Facebook » (`questions.php`, op confirmer) ou par `publier_post_facebook`, que le serveur refuse si la dernière
  question du PDG ne le demande pas en toutes lettres (`tr_fb_demande_explicite` : poste-le, publie-le…). Test : faux
  module `tests/faux_social.php`.
- **Les visuels des posts, au design system SEULEMENT** (29/11/2026, Sam : « tu devrais pouvoir faire avec le design
  system comme dans Claude », puis « attention, n'utiliser que les typos et le reste du design system — voir le
  Marketing et la médiathèque ») : `src/visuel.php`. Le design system vient de SA source, `ds-catalogue.js` du module
  Social (dépôt marketing, servi à `/marketing/social/`, `TROOPER_DS_URL`, lu une heure en cache `ds.cache`) : palette
  (DS_FONDS, DS_TRAITS), étiquettes, logos, illustrations (`ds-…`). Outil `design_system_visuels` ; Troop compose le
  visuel en SVG (`preparer_post_facebook`, paramètre `visuel`), le serveur le VÉRIFIE (`tr_visuel_verifier` : polices
  `TR_DS_POLICES` — Vank, Gotham Medium, Gotham Light, Playwrite —, couleurs de la palette, images = logos et
  illustrations par leur id, photos de la médiathèque du Marketing et du catalogue R2 ; ni script, ni lien, ni DOCTYPE ;
  formats 1080×1350, 1080×1080, 1080×1920, 1200×630) et le rend en PNG ×2 (`rsvg-convert`, paquet `librsvg2-bin`
  installé par `deploy.sh`, polices de la marque dans `trooper/visuel/polices` par un `fonts.conf` à part). Le PNG part
  au module Social en `data:` (écrit sous ses uploads/). Essai à chaque déploiement : `worker.php visuel`.
  **Le logo** (Sam : « le logo de la marque doit être l'officiel, et en fallback s'il n'y a pas le logo du
  franchisé ») : le visuel pose le logo officiel (`logo-clair` / `logo-fonce`, DS_LOGOS) ; sur la Page d'UN magasin qui a
  son logo dans le Marketing (catalogue → boutique, `GET /catalogue-charter/checks`, `logoUrl`, relu chaque jour,
  `tr_logo_franchise`), le serveur met le logo du franchisé dans la même case.
- **L'annonce d'un magasin, de bout en bout** (03/12/2026, Sam : « ça doit être le Trooper », devant la fermeture de Halle du
  30/11 faite à la main dans une autre session : affiche A4 en PDF, visuel Facebook 4:5, post programmé à 19 h sur la Page de
  Halle, en néerlandais) :
  - **la langue de la Page** : le module Social dit les `langues` de chaque Page (`GET /integration/pages`) ; une Page qui ne
    publie pas en français (néerlandais seul) refuse un post sans `texte_nl`, et Troop entend la langue dans la réponse ;
  - **programmer** : `preparer_post_facebook` prend `date` et `heure` (10 minutes à 90 jours) ; le brouillon attend comme
    avant, l'écran dit « Programmer le lundi 30/11 à 19:00 » ; à la confirmation (bouton, ou « programme-le » en toutes
    lettres : `tr_fb_demande_explicite`), `tr_fb_publier` appelle `POST /integration/posts/{id}/programmer` (dépôt marketing) :
    le post passe « Programmé » dans le calendrier du siège, la file le publie à l'heure dite. Les règles de l'espace
    franchisé (délai, quota, validation) ne sont pas en jeu : c'est le calendrier du siège, comme à l'écran ; aucune route
    sans jeton ;
  - **l'affiche A4** : outil `preparer_affiche` (fonction `facebook`, renommée « Posts Facebook et affiches ») — SVG au design
    system, viewBox `0 0 1240 1754` (`TR_DS_A4`), vérifié comme un visuel (`tr_visuel_verifier(…, $formats)`), rendu en PDF A4
    (210 × 297 mm, `rsvg-convert --format=pdf`) et en aperçu PNG, rangé dans `donnees/affiches/`, action `affiche` (faite) ;
    l'écran montre l'aperçu et « Télécharger le PDF (A4) » (`api/affiche.php?id=&f=pdf|png`, au PDG ou à l'auteur de la
    question). Rien n'est imprimé ni envoyé ;
  - **les images** : celles du site de la marque (`TR_VISUEL_SITES` : atelierby.be, latelierby.be — façades, produits ;
    `landing_lire r=all` pour l'adresse et le téléphone) et la **Médiathèque de l'ERP** (Sam colle la doc « Mediateka » de
    TFBuddy) : `src/mediatheque.php`, outil `mediatheque_erp`, en LECTURE seulement — `GET /media-library` (liste, tags,
    filtres de l'ERP passés tels quels) et `GET /media-library/{id}/preview` (lien signé) ; jamais `/admin/media-library`
    (dépôt, archive, tags, studio). Jeton : celui de la personne connectée par l'ERP, sinon, au siège, le jeton admin que le
    cockpit garde (`erpAdminToken`, lu seulement) ; jamais montré à Claude. Dans un visuel ou une affiche :
    `<image href="erp-media:<id>"/>`, récupérée par son lien signé. Tests : `e2e_trooper.php` (faux ERP, faux Social).
- **Des visuels aussi bons qu'à la main** (03/12/2026, Sam : « le résultat via Troop est moins bon que via le prompt », puis « Troop
  doit être meilleur » — son post du croissant : la photo du webshop sur son fond gris posée au milieu ; l'annonce de Halle faite à
  la main : cadre, hiérarchie, façade dessinée, ajustée en regardant chaque rendu). Ce qui manquait à Troop, rendu :
  - **il voit son rendu** : outil `essayer_visuel` (post ou affiche) — vérifié et rendu comme pour de vrai, rien n'est créé, l'IMAGE
    (JPEG réduit, 540×675 / 558×789) revient à Claude dans le résultat de l'outil ; il corrige (3 essais au plus) avant
    `preparer_post_facebook` / `preparer_affiche`. Hors du tour en cours, l'image devient « (rendu regardé plus tôt) »
    (`tr_messages_photos`) ;
  - **il part d'un modèle éprouvé** : `visuel/modeles/` (`TR_VISUEL_MODELES`, outil `modele_visuel`) — `annonce-4x5` et
    `annonce-a4` (l'annonce de Halle, au design system : Crème, cadre Ruby, logo, magasin, Vank, date en Gotham Medium, raison,
    encadré Abricot, mot manuscrit Playwrite, façade du magasin, adresse) et `produit-4x5` (la photo du webshop détourée, le prix
    dans la pastille Ruby) ; la méthode « directeur artistique » est dans `design_system_visuels` et la compétence du community
    manager ;
  - **#detourer** : une image dont l'adresse finit par `#detourer` perd son fond uni (couleur médiane des coins → transparent, en
    fondu ; `tr_visuel_detourer`, GD) : les photos du webshop (fond gris), les façades du site (`shops[].illus`), la Médiathèque ;
  - les photos des produits et des façades se trouvent dans `landing_lire r=all` (`catalog` → `products[].image`, prix, `hook_fr` /
    `hook_nl` ; `shops[]` : `illus`, adresse, téléphone) ;
  - l'essai du déploiement (`worker.php visuel`) rend aussi les trois modèles avec leurs vraies images.
  Le modèle reste celui des Réglages (Fable 5.2 depuis le 03/12/2026, plafond du jour).
- **Tout le module Social, en lecture** (29/11/2026, Sam : « Troop doit avoir accès à tout », quand le module Social est
  fermé sans connexion) : outil `social_lire`, GET sur toute l'API du module (`/state`, `/bilan`, `/meta/calendriers`,
  `/commentaires`, `/messages`, `/google`…) au jeton de service `erp_jeton_service` ; jamais `forcer` (calculs payants),
  ni `/integration/…` (ses écritures ont leurs outils), ni `/media/webshop`, `/google/connexion`.
- **Les liens Instagram et Facebook qu'on lui partage** (04/12/2026, Sam : « rajouter dans les attributs du community
  manager agent : Faudrait mettre une option de pouvoir lui partager des liens Instagram ou fb ») : outil `lire_lien_social`
  (`src/facebook.php`, fonction `facebook` « Posts Facebook et affiches »). Un post à imiter (« fais-en un comme ça »), à
  commenter, un concurrent : le lien collé est vérifié AVANT tout appel (`tr_lien_social_valide` : http ou https, hôtes de
  `TR_LIENS_SOCIAUX_HOTES` seulement, instagram.com, www.instagram.com, facebook.com, www.facebook.com, m.facebook.com,
  fb.watch, fb.com ; ni identifiant ni port ; « https:// » ajouté s'il manque), puis lu par le module Social
  (`GET /integration/liens?url=`, dépôt marketing, au même jeton que les autres appels de `tr_social`) : `lien` (réseau, genre
  post / reel / page / autre, auteur, texte, titre, `lu` oembed / og / rien) et `analyse` (sujet, ton, mise en page, idée) ;
  422 pour un lien que le module refuse, 502 s'il est illisible. Claude reçoit le texte (à ne JAMAIS recopier) et l'analyse,
  pas l'adresse de l'image de l'autre compte (jamais reprise) ; sur demande, il propose un post à la manière de L'Atelier By,
  au design system (`modele_visuel`, `essayer_visuel`, `preparer_post_facebook`). Le community manager le sait : une ligne de
  `TR_FICHE_COMPETENCES` (sa fiche fait 4 300 caractères dans une question, 5 500 avec son rapport, coupe à 6 000) et son rôle
  (`TR_ROLES` : « liens Instagram ou Facebook partagés »). Une question qui contient un tel lien va à lui tout de suite
  (`TR_LIEN_SOCIAL_RE`, dans `tr_role_devine` avant les mots des autres postes : une adresse en /photos/ partait chez
  l'assistant technique, fb.watch et fb.com chez personne). Une fiche déjà réécrite au back office garde sa version : la
  ligne s'y ajoute par l'onglet « Ce qu'il sait faire » ou par `poste_savoir_faire`. Test : `e2e_trooper.php` (faux module
  `tests/faux_social.php`, route `/integration/liens`).
- **Les modèles de « Créer un post »** (04/12/2026, Sam : « faire dessiner les styles des modèles par le serveur » et « ajouter
  un champ `modele` à `POST /integration/posts` ») : outil `modeles_post` (`GET /integration/modeles`, et avec `magasin` le
  catalogue du magasin, `GET /integration/catalogue`) ; `preparer_post_facebook` accepte `modele` et ses champs (`produit`,
  `remise`, `offre`, `prix_promo` → `prixPromo`, `du`, `au`, `phrase`, `photo`, `format`, `lien`) : le module Social écrit le
  texte du modèle et dessine son visuel, un par magasin (son prix, sa langue), et applique les règles du modèle ; Pages des
  magasins seulement, sans `texte` / `visuel` / `image`. `essai` : les textes et les visuels (réduits à 540 px) reviennent à
  Claude, rien n'est créé (`tr_fb_preparer_modele`, `src/facebook.php`). Les règles du calendrier des franchisés (délai,
  quota, jours, heures, validation) ne s'appliquent pas à ce chemin : c'est le PDG qui confirme. Le savoir-faire du community
  manager (version 0) le dit. Test : `e2e_trooper.php` (faux module `tests/faux_social.php`).
- **L'équipe d'une boutique** (04/12/2026, `src/equipe_boutique.php`, pour l'Assistant IA du dashboard des magasins) :
  deux demandes de plus à l'entrée de serveur à serveur `public/trooper/api/boutique.php` (même jeton, client et boutique
  dans chaque demande) — `equipe` : les postes actifs, chacun avec son humeur **pour la boutique** (la ligne de la boutique
  dans la mesure du jour, reconnue par son numéro ou l'un de ses noms : `boutique.autres`) ou, sans ligne pour elle, celle
  du réseau (`portee` : `boutique` ou `reseau`), sa phrase, son portrait, et ses questions, la plus basse d'abord (valeur
  lue, normale, % de l'objectif, humeur, chemin lu) ; `concerne` : le poste qu'une question regarde (`tr_role_devine`).
  Lecture seule de la mesure gardée : ni mesure, ni cockpit, ni Claude à cette lecture ; jamais le nom ni le chiffre d'une
  autre boutique dans la réponse. **Dit à UN magasin** (04/12/2026, Sam : « il ne peut pas dire chaque magasin, il est agent
  pour un magasin dans cette situation ») : aucun texte de la réponse (phrase, texte et question de chaque ligne, constat d'un
  contrôle) ne dit « chaque magasin », « magasin par magasin » ni « par magasin », que le chiffre soit celui de la boutique ou
  celui du réseau — `tr_eqb_libelle` (`TR_EQB_LIBELLES` : « Posts de la semaine », « Planning d'hier »),
  `tr_eqb_indicateur_boutique` (l'objet ou l'attribut d'une question dont le sujet est « chaque magasin ») et le filet
  `tr_eqb_une_boutique`, par lequel tout texte passe avant de partir (« le réseau » → « le magasin », « des franchisés » retiré
  quand le chiffre est le sien). Les phrases du siège (`tr_humeur_phrase`) ne changent pas.
  **`manuel`** (05/12/2026, `tr_eqb_manuel`, pour le manuel « L'équipe IA » de la Formation) : chaque poste actif tel
  qu'il est réglé — la fiche à sa dernière version validée (mission, responsabilités, limites, points de contrôle, rapport),
  ses questions (dites au siège et au magasin, point haut, point bas, poids, unité ; pour un contrôle oui ou non : son heure
  et ce qui part), son échelle des humeurs, la pente et la garde de la jauge. Lecture seule, sans boutique, sans mesure ; rien
  de technique n'en sort (`tr_eqb_sans_route` retire routes, outils et séries de graphique). Un texte de fiche changé
  ici change le manuel à sa lecture suivante.
  Tests : `php trooper/tests/equipe_boutique.php` (toutes les questions et tous les contrôles de départ y passent).
- **Le community manager des boutiques** (04/12/2026, Sam : « un vrai agent Troop community manager avec ses humeurs dans
  l'assistant de création de post » ; A, « 100 € par boutique par mois, une jauge et un coefficient : montré 100 et en fait
  le coût est 50 », règles du modèle sans validation du réseau, la voix et l'écrit) : `src/boutiques.php` et l'entrée de
  SERVEUR À SERVEUR `public/trooper/api/boutique.php` (sans session ; jeton de service des portails `X-Service-Token`, le
  même que Troop présente au module Social ; `X-Trooper: 1`). Le module Social l'appelle pour la boutique connectée à
  « Créer un post » : `etat` (humeur de la boutique par la jauge du community manager, magasin par magasin, reconnu par son
  nom ; portrait SVG ; phrase d'accueil sans Claude ; budget montré), `proposer` (genre proposer / message / autre : une
  conversation par boutique et par séance, type `boutique`, rôle `boutique` avec deux outils de fin, `proposer_posts` et `rendre_audit` (l'audit Google, op `audit_google`) ; Troop
  propose, le module Social vérifie et programme par la route des franchisés), `voix` (il ne dit que SA dernière phrase,
  gardée dans `btq.phrase.<client>.<boutique>`), `ecoute` (dictée Scribe) ; 80 phrases dites ou dictées par boutique et
  par jour. Socle multi-clients : chaque demande porte `client` et `boutique`, gardés sur `ai_tro_conversations`
  (colonnes `client`, `boutique`, schéma 9). Budget : `boutique.budget_mois` (montré, **500**) ÷ `boutique.coef` (**5**) =
  coût réel au plus, 100 € (04/12/2026, Sam : « mettre le plafond à 500 euros par mois (en vrai à 100 euros par mois) ») ;
  un réglage `….<client>` passe devant ; la boutique ne voit que le montré, le back office (Budget) voit les deux, et la
  colonne « Dont pub ». Le budget couvre ses conversations, **la pub de ses posts et la rédaction de « Avec Trooper »**
  (Sam : « qui reprend les posts + les tokens de Trooper ») : table `ai_tro_btq_depenses` (schéma 10 : `client`,
  `boutique`, `ref` unique par client, `genre` pub | ia, `reel`, `statut` engage | rendu). Opérations de l'entrée de
  serveur à serveur, pour le module Social : `audit_google {faits}` (05/12/2026 : l'audit Google de la boutique — le module Social
  calcule les faits, Troop n'écrit que les phrases, par l'outil de fin `rendre_audit` : `phrase`, `fiche`, `classement`, `avis`
  et, pour chaque idée de post, `actions [{theme, google}]` (texte Google, 750 caractères, sans lien ni @ ni #) ; compté au budget
  du mois de la boutique comme `proposer`, 402 sans appel à Claude quand il est épuisé, 422 sans fiche, classement ni avis ;
  `tr_btq_audit`), `pub_budgets {jours_max}` (les budgets que Trooper propose : 1 · Sans pub ;
  2 · Coup de pouce, la moitié d'une semaine du reste du mois, 3 jours, 8 km ; 3 · Temps fort, la semaine entière,
  7 jours, 15 km ; montrés arrondis à 5 € en dessous, 1 € réel par jour au moins, `jours_max` borné par la fin de la
  promotion ; le réel accompagne chaque option pour le module Social, jamais pour l'écran), `pub_engager {ref, montre,
  libelle}` (à la programmation du post ; au-delà de ce qui reste : 402 ; la même `ref` ne se compte pas deux fois),
  `pub_liberer {ref}` (post retiré, refusé ou pas parti, pub refusée par Meta : le montant revient), `conso {ref, modele,
  usage, libelle}` (les textes de « Avec Trooper », comptés au prix de Troop ; **et, depuis le 05/12/2026, les questions de
  l'Assistant IA du dashboard**, réf. `assistant:<n°>`, `TR_BTQ_REF_QUESTION`), `budget` (avec `detail: true` : ce qui est
  dépensé, en montré, par usage — `questions`, `textes`, `pub` ; `tr_btq_budget_detail`, pour la jauge du dashboard). Le module Social crée la pub
  lui-même (`api/social/src/pubposts.php` du dépôt marketing). Ces conversations ne comptent ni dans le plafond du PDG ni
  dans ceux des personnes. Test : `php trooper/tests/boutiques.php`.
  **La voix et l'écoute comptées** (09/12/2026, Sam : « la voix ElevenLabs de Troop pour les magasins, comptée au prix
  d'ElevenLabs », le community manager compris) : chaque `voix`, `voix_agent` et `ecoute` d'une boutique est une dépense
  déclarée (`ai_tro_btq_depenses`, genre `voix`), au prix réel de `boutique.prix_voix` (€ par 1 000 caractères dits,
  `TR_BTQ_PRIX_VOIX` 0,30) et `boutique.prix_ecoute` (€ par minute écoutée, `TR_BTQ_PRIX_ECOUTE` 0,01), réglés dans le
  back office › Budget (un réglage `….<client>` passe devant), puis × le coefficient comme le reste ; `budget` avec
  `detail` rend aussi `voix`. Budget épuisé : 402 `{erreur, type}` sans appeler ElevenLabs (la voix et le micro se
  taisent, l'écrit reste) ; une autre erreur, 502. **`voix_agent`** `{client, boutique: {id, nom}, texte, humeur}`
  (`tr_btq_voix_agent`) : la voix d'un agent de l'Assistant IA du dashboard ; le serveur du dashboard n'envoie que la
  partie parlée d'une réponse qu'il a GARDÉE (jamais un texte du navigateur), 400 caractères au plus. `humeur` est celle du jour de l'agent qui a
  répondu (10/12/2026, Sam : « Humeur ») : 5 → `crie`, 1 à 4 → `parle`, la même règle que le community manager.
- **La pub des posts, en euros payés à Meta** (12/12/2026, Sam : « max 5 euros par jour par post (avec un plafond de 200
  euros par mois) », « en euros payés à Meta » ; maquette `panel/docs/maquettes/pub-euros-meta`, « Oui code la maquette ») :
  la pub a son budget à elle, **à part du budget IA** (un budget IA de 500 € montrés = 100 € réels ne tenait pas 200 €).
  Réglages du réseau (`TR_BTQ_PUB_DEFAUT`, `pub.<clé>`, un réglage `pub.<clé>.<client>` passe devant ; back office › Budget,
  carte « La pub des posts, en euros payés à Meta », op `budget_pub` d'`api/admin.php`) : `jour_max` 5 €, `mois_max` 200 € par
  boutique (0 : la pub est fermée), `montants` « 1, 2, 3, 4, 5 », `durees` « 3, 5, 7 » (14 jours au plus), `rayon` 8 km, le
  conseil `conseil_jour` 3 € × `conseil_jours` 5. `pub_budgets {jours_max}` (`tr_btq_pub_budgets`) rend une option par montant
  × durée qui tient dans ce qui reste du mois (`n` = centimes par jour × 100 + jours : 3 € × 5 jours = 30005 ; 1 = Sans pub ;
  montré = réel = le total payé à Meta, `par_jour`), le conseil (celui du réseau s'il tient, sinon la plus grosse option sous
  ses bornes) et `grille` (montants, durées, `jours_max`, `jour_max`, rayon, conseil, `mois` : `tr_btq_pub_mois`, plafond,
  engagé, reste, dark posts). `pub_engager` (avec `n`) refuse une option au-dessus du plafond par jour (422) et au-delà de ce
  qui reste du mois (402), et la range au genre **`meta`**, que le budget IA ne compte pas (`tr_btq_depenses_declarees`) ;
  `pub_liberer` rend une pub `pub` ou `meta`. Les anciennes lignes `pub` restent au budget IA. Le back office › Budget montre,
  boutique par boutique, la pub du mois (`tr_btq_pub_du_mois` : engagé, reste, dark posts, rendue). Le Marketing relaie
  `grille` en camelCase (`socPpOptions`, `parJour`) et `mar_sa_pub_post.option_n` passe en INT. Test : `php trooper/tests/boutiques.php`.
- **Les affiches des boutiques** (10/12/2026, Sam, devant l'Assistant IA de Corbais : « pourquoi il ne crée pas les visuels
  comme dans /trooper ? » ; maquette `panel/docs/maquettes/cm-visuels-reseaux`, « Oui code-le ») : `src/affiches_boutique.php`,
  ops `affiche {client, boutique: {id, nom, ville}, demande, format: a4|a3|a1, nouvelle?}` et `affiche_fichier {client,
  boutique, id, f: pdf|png, format}` de `api/boutique.php`. Le community manager du dashboard compose une affiche pour
  UN magasin : conversation `btq_affiche` (une par boutique et par séance : même jour, moins de 2 h, sous le plafond de
  jetons ; les retouches s'y suivent), rôle `btq_affiche`, outil de fin `rendre_affiche {visuel, titre, phrase}`, et
  cinq outils seulement (`TR_BTQA_OUTILS` : `design_system_visuels`, `modele_visuel`, `essayer_visuel`, `landing_lire`,
  `rendre_affiche`), imposés par `$ctx['permis']` dans `tr_outil_executer` (liste stricte, même pour le PDG). Le serveur
  vérifie l'affiche (`tr_visuel_verifier`, viewBox `TR_DS_A4`) ; refusée, la raison repart à Troop, trois essais au plus
  (502 ensuite). Un dessin, trois PDF (A4, A3, A1 : la même proportion, `tr_visuel_dimensions`) et un aperçu PNG,
  `donnees/affiches/btq-*`, action `affiche` (params : client, boutique, formats). Le fichier ne sort qu'à la boutique
  qui l'a demandé (404 sinon). Au budget du mois de la boutique (`TR_BTQ_TYPES`, détail `affiches`), 402 sans appel à
  Claude quand il est épuisé ; hors du plafond du PDG. Rien n'est imprimé ni publié. Test : `php trooper/tests/boutiques.php`
  (faux Claude : branche « le faiseur d'AFFICHES »).
  **Le post d'une affiche** (10/12/2026, Sam : « Oui code comme dessiné ») : op `affiche_post {client, boutique, id,
  langues}` — Troop décline l'affiche de la boutique en post 4:5 (1080 × 1350, `TR_BTQA_POST_DIM`) et écrit trois textes
  (`tr_btqa_textes` : exactement trois, chaque langue demandée, 700 caractères, ni lien, ni @, ni #). Conversation à part,
  close dès sa création (les retouches de l'affiche ne la reprennent pas), du même type `btq_affiche` (budget
  « Affiches ») ; rôle `btq_post`, outils `TR_BTQA_POST_OUTILS` (`rendre_post {visuel, titre, phrase, textes}` au lieu de
  `rendre_affiche`), trois essais. La même affiche et les mêmes langues : la composition gardée, sans repayer (`deja`).
  Action `affiche_post` ; le PNG par `affiche_fichier` avec `f=post`. Le post n'est jamais programmé par Troop : le
  dashboard le remet au Marketing au clic du franchisé (`panel/CLAUDE.md`). Faux Claude : « le faiseur de POSTS D'AFFICHE ».
- **Le message d'un magasin** (16/12/2026, Sam : « il faut permettre à Trooper d'écrire le message que le franchisé veut
  donner », puis « Valider et coder » ; maquette `panel/docs/maquettes/cm-message-cadre`) : `src/annonces_boutique.php`, op
  `annonce {client, boutique: {id, nom, ville}, langues, message, faits, choix?, corriger?}` de `api/boutique.php`, appelée par
  le dashboard (`panel/src/assistant_annonce.php`). Troop RELIT le message contre les faits que le Marketing a lus (promotions,
  catalogue et prix de TF Buddy, campagnes du réseau, fiche du magasin) : chaque chose dite est `ok`, `magasin` (« chez
  nous »), `choisir` (deux ou trois options) ou `hors` (pas écrite), puis il écrit titre, bandeau et textes (rôle
  `btq_annonce`, outil de fin `rendre_annonce`). Le serveur refuse un montant, un nombre, un lien, un @, un #, un produit ou
  une promotion hors des faits (`tr_btqn_valider`), trois essais (502 ensuite). `corriger {textes, ecarts}` : la réécriture
  demandée par la charte du réseau (Brand Guard), une fois. Au budget du mois de la boutique (« posts écrits »), 402 sans
  appel à Claude quand il est épuisé. Rien n'est programmé ni publié ici. Test : `php trooper/tests/boutiques.php`.
  **Le message d'une campagne** (voie 4, 16/12/2026, « Coder la voie 4 ») : `faits.campagnes[]` porte `dire` et `eviter`
  (le message de la campagne pour le community manager, Marketing) ; « ce qu'il faut dire » est le cadre du post (une
  demande vague l'écrit, ses nombres sont des faits), « ce qu'il ne faut pas dire » est `hors` et n'ouvre aucun nombre
  (`tr_btqn_valider` le retire des faits avant de compter).
  **Les promotions reliées à une campagne** (16/12/2026, « Coder la maquette », `marketing/app/docs/maquettes/campagne-promotions-tfbuddy`) :
  `faits.campagnes[].promotions [{nom, detail}]` (le résumé que le Marketing a copié au lien : mécanique, conditions,
  dates, boutiques), dit « promotion de TF Buddy reliée » dans les faits ; Troop la cite avec ses conditions, n'en change
  ni n'en invente rien, et la met `hors` dans un magasin qu'elle ne nomme pas ; ses nombres sont des faits.
  **Les mots du gérant** (17/12/2026, Sam : « si le message donne une date ou un jour, il faut la garder », « et garder aussi
  l'action dégustation, disponible ») : la consigne (`tr_btqn_systeme`, « LES MOTS DU GÉRANT ») garde tels quels l'action, le
  jour, la date et l'heure, dans l'image et dans chaque texte (« le vendredi » ne devient pas « dès vendredi », « en
  dégustation » ne devient pas « disponible ») ; le bandeau précise la date. Le dashboard vérifie et, s'il en manque, rend des
  écarts `mots-du-gerant` par `corriger` : leur réécriture a son titre (« Des mots du gérant manquent… »), pas celui de la charte.
  **Le texte du gérant** (17/12/2026, Sam : « un input texte … avec une correction automatique et un choix éventuel des 3
  versions », « Coder la maquette » ; maquette `panel/docs/maquettes/cm-message-texte-libre`) : op `annonce_texte {client,
  boutique, langues, texte, faits, nuances}` (`tr_btqn_textes`) — Troop CORRIGE le texte du gérant (orthographe, accents,
  ponctuation, jamais le sens) et écrit trois versions, `corrige`, `court`, `chaleureux` (`TR_BTQN_VERSIONS`), dans chaque langue
  demandée, par l'outil de fin `rendre_textes {corrections [{avant, apres}], versions}` (rôle `btq_annonce_texte`, effort `low`,
  conversation close dès sa création). Le serveur refuse une version vide, de plus de 500 caractères (`TR_BTQN_LIBRE_MAX`), avec
  un lien, un @ ou un #, un montant hors des faits ou un autre nombre ni dans les faits ni dans le texte ; une correction dont
  « avant » n'est pas dans le texte est écartée (`tr_btqn_textes_valider`) ; trois essais (502 ensuite). Les mots du gérant
  (`nuances`) sont dans la consigne. Au budget du mois de la boutique (402 sans appel quand il est épuisé). Faux Claude : « le
  CORRECTEUR du texte du gérant ».
- **Les films au trait** (01/01/2027, Sam : « les nouveautés … pour la génération de vidéos avec les illustrations
  animées comme dans Red Bull … rajoute tout ça dans le Community Manager Trooper Agent » ; spec
  `docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md`, **lot 1, le moteur**) :
  `src/film.php`, trois outils de la fonction `films` — `modele_film` (les deux modèles livrés,
  `films/modeles/*.json`, les dessins que la régie sert, les couleurs SANS LE NOIR, les polices, la forme d'une scène),
  `essayer_film` (la régie rend un aperçu par scène, les IMAGES reviennent à Claude dans le résultat de l'outil : il
  regarde et corrige, 3 essais au plus) et `preparer_film` (la régie rend le MP4 1080 × 1920 et sa version légère
  720 × 1280 pour Facebook ; action `film`, faite). **Rien n'est publié** : le PDG regarde le film sous la réponse
  (carte `films(q)` d'`app.js`) et le télécharge.
  - **Par la régie des écrans** (dossier `signage/`), en HTTP, routes internes `/api/v1/films-trait/…`
    (`tr_film_regie`, réglage `film.regie_url`, sinon `TROOPER_SIGNAGE_URL`, sinon `http://127.0.0.1:8080/signage`) :
    c'est SON moteur de scènes qui dessine, jamais une seconde copie ici. Les adresses qu'elle rend sont remontées sur
    le préfixe de cette URL (`tr_film_adresse`) : elle écrit le chemin de son service, Apache la sert sous `/signage`.
  - **Les règles de la marque sont vérifiées ICI, avant tout appel** (`tr_film_verifier`) : 6 scènes au plus, 20 s au
    plus, les couleurs du design system seulement et **jamais de noir**, les trois polices, les gestes et les
    animations connus, les images de la régie (`assets/…`, `media/…`) seulement, au moins un calque `trait`, et
    **aucun calque « prix »** (il vient d'un magasin, pas d'un film de la marque). Le produit n'est jamais redessiné.
  - **Le portrait** (`tr_film_portrait`) : la régie lit `p` et `boxP` en 1080 × 1920 et, à défaut, recentre tout ; un
    film au trait se compose toujours en portrait, donc la place demandée y est recopiée avant l'appel.
  - **Fermée par défaut** : la fonction `films` est SENSIBLE (`TR_FONCTIONS`), absente de `TR_PROFILS_DEFAUT` — le PDG
    l'a toujours, un consultant ou un franchisé seulement si le back office → Personnes la lui ouvre.
  - Le community manager (MET-26) le sait : une ligne de `TR_FICHE_COMPETENCES`, une règle de sa fiche, ses sources,
    et les mots du film dans `TR_ROLES_MOTS`. Sa fiche avec son rapport fait 6 500 caractères : `TR_FICHE_MAX` est
    passé de 6 000 à 7 000 (sinon ses leçons, qui priment sur la fiche, étaient coupées).
  - **Le film au trait d'une BOUTIQUE** (lot 2, `src/films_boutique.php`) : ops `film {client, boutique: {id, nom, ville},
    demande, produit, trait, couleur}`, `film_choix` et `film_fichier {id, f: mp4|leger|apercu}` d'`api/boutique.php`,
    sur le modèle des affiches du 10/12/2026 — conversation `btq_film`, rôle `btq_film`, trois outils seulement
    (`TR_BTQF_OUTILS` : `modele_film`, `essayer_film`, `rendre_film`) imposés par `$ctx['permis']`, trois essais, 3 scènes
    et 12 s au plus, la palette SANS les fonds clairs ni le noir. Au budget du mois de la boutique (détail `films`), 402
    sans appel à Claude quand il est épuisé ; le fichier ne sort qu'à la boutique qui l'a demandé (404 sinon). Le rôle est
    déclaré DANS `tr_outils()` ET DANS `tr_outils_envoyes()` (sinon la matrice par personne vide sa liste d'outils).
    **Rien n'est publié** : le dashboard le remet au Marketing au clic du franchisé (`panel/CLAUDE.md`), et Sam valide
    chaque post un par un. Le décor IA n'est pas ouvert : 409 `{type: decor}`, que `boutique.php` laisse passer tel quel
    (sa liste de codes repris porte 402, 404, 409 et 429 ; le reste devient 502). L'op rend `url` et `url_leger`, les
    adresses de la régie, pour le serveur du dashboard SEUL (le Marketing y reprend le MP4) : jamais pour un navigateur.
  - **Les décors IA, au back office → Budget** (lot 2, carte « Les décors IA des films », maquette validée
    `docs/maquettes/films-au-trait/5-budget-apres.png`) : `TR_FILM_DECOR_DEFAUT` (`films.decor_reseau`,
    `films.decor_magasin` en CRÉDITS Higgsfield par mois, **0 = fermé, le défaut** ; `films.decor_duree` 4 s, de 2 à 10),
    op `budget_decors` d'`api/admin.php`, `tr_film_decor_etat()` dans l'état du back office. Le solde est celui qu'on a
    relevé (`films.decor_solde`, `films.decor_solde_le`), jamais lu en direct : il n'y a ni clé ni crédits (0,08 crédit
    le 01/01/2027). Les décors se comptent genre `decor` dans `ai_tro_btq_depenses` — des crédits, que le budget en
    euros des boutiques ne somme JAMAIS (`tr_btq_depenses_declarees` les écarte avec `meta`).
  - **La bibliothèque de mini-films est faite** (lot 3, 01/01/2027) : elle vit dans la régie et dans le Marketing, pas
    ici — l'écran « Créer un mini-film » et la cinquième source du tiroir (`signage/CLAUDE.md`), les mouvements de la
    médiathèque et les trois sorties du Social (`marketing/app/CLAUDE.md`). Troop n'a pas d'outil nouveau pour elles.
  - **Pas encore fait** (lot 4 de la spec) : la génération d'un décor IA par Higgsfield (`decor_ia`) et la reprise
    vidéo → vidéo — elles attendent une clé et des crédits (0,08 crédit le 01/01/2027). Le solde relevé est à deux
    endroits, chacun pour son appelant : `films.decor_solde` ici (les décors des agents, en crédits par mois et par
    magasin) et `minifilm_solde` dans la régie (son panneau) ; aucun des deux n'est lu en direct.
  - Tests : `php trooper/tests/film.php` (52 vérifications, fausse régie par `$GLOBALS['tr_film_transport']`) et
    `php trooper/tests/boutiques.php` (la boutique, fausse régie HTTP `tests/fausse_regie.php`, faux Claude : branche
    « le faiseur de FILMS AU TRAIT ») ; le rendu pour de vrai est vérifié par la régie (`cd signage && npm test`).
- **Les rôles de Troop** (29/11/2026, Sam : « en fonction des questions, mets un des profils de Troop, de très content à pas
  content du tout », « quand la question est pour un des rôles, c'est le poste spécifique qui revient », « une matrice de
  quel profil fait quoi et rend quoi comme compte ») : la matrice `TR_ROLES` (`src/caractere.php` : assistant de
  direction, spécialiste marketing, contrôle qualité, recruteur, directeur financier, community manager ; pour chacun
  les questions qu'il prend, ce qu'il lit, ce dont il rend compte, son échelle H1 → H5) est dans le protocole ; Troop
  écrit `[[role:<id>]]` et `[[bilan:hN]]`, `tr_decouper` rend `role`, `bilan`, `portrait`. Le personnage du poste
  (pack M04 « Direction & bureau », second jeu du design, « je refais les visuels pour les utiliser comme Troop » :
  `public/trooper/metiers/`, 6 rôles × 5 humeurs, fond beige retiré à la copie, halo de l'humeur gardé) prend la place
  du robot, et son nom va dans la bulle ; une question générale garde le robot.
  Le poste est DEVINÉ dès la question (`tr_role_devine`, mots de `TR_ROLES_MOTS` : post → community manager, CA →
  directeur financier…), envoyé à la page (événement SSE `role`) avant la réponse de Claude, qui le confirme ou le
  change ; une erreur le laisse en « pas content du tout ». Les erreurs de l'API sont dites en français
  (`tr_erreur_lisible` : crédit épuisé, saturation, trop de demandes, clé refusée).
  « Présente tes postes » (`tr_presentation_demandee` : présente/liste/quels sont… postes, rôles, métiers, équipe ;
  « présente-toi ») : aucun poste seul ; la fiche de l'équipe (`tr_equipe` : les six, portrait content, ce qu'ils
  prennent, ce dont ils rendent compte) arrive tout de suite (événement SSE `equipe`, et `equipe` dans la réponse),
  la bulle prend toute la largeur ; Troop les nomme à l'oral. Les packs M01–M03 (métiers d'usine) ne sont
  pas pour Troop.
- **La danse** (29/11/2026, Sam : « si on dépasse les 100 %, un Trooper dansant ») : quand le réseau dépasse 100 % de
  l'objectif du jour (`tr_objectif_jour`), Troop danse à l'ouverture (`accueil.php` renvoie `danse`) et quand le PDG le
  salue (événement SSE `danse`). Les clips sont ceux du design (`danses/`, 10 danses × 6 moments, SVG animés) : le pack
  suit l'heure (D01 5–7 h, D02 7–11 h, D03 11–14 h, D04 14–18 h, D05 18–22 h, D06 22–5 h), la danse est tirée au
  hasard. Elle passe **5 s en plein écran** (Sam : « 5 s en plein écran en fond, puis revenir à Troop ») : le clip
  entier à la largeur de l'écran, son ciel prolongé au-dessus et son sol en dessous (`DANSE_FONDS`), puis il s'efface
  et Troop revient ; un toucher l'arrête. Dans le ciel, le chiffre (Sam : « rajouter 100 % objectif ») : « 112 % » en
  GC Vank, « de l'objectif du jour » en Gotham dessous (blanc la nuit) ; sans chiffre, « 100 % objectif »
  (`danser(pct)` / `finDanse()` dans `app.js`, `window.Troop.danser(112)` pour l'essayer). Hors cockpit, pas d'objectif, pas de danse.
- **L'ouverture : qui a accès à quoi** (29/11/2026, Sam : « je l'ouvre à moi, accès complet, mais aussi aux franchisés
  (commandes, consulter les KPI…) et aux consultants comme moi, mais plus fin » ; il choisit : connexion par les
  identifiants de l'ERP, budget réglé au back office, périmètre des consultants réglé par personne) :
  - `src/acces.php` : les FONCTIONS (`TR_FONCTIONS`, chacune ouvre des outils ; « sensibles » = affaires du siège), les
    PROFILS (PDG : tout, toujours ; consultant ; franchisé — `TR_PROFILS_DEFAUT`, réglage `acces.profils`), les PERSONNES
    (`ai_tro_personnes` : profil, magasins, fonctions en plus/en moins, budget, actif). `tr_moi()` : qui parle (le PDG,
    personne 0, sans session). `tr_outils_permis` filtre les outils envoyés à Claude, et `tr_outil_executer` refuse un
    outil hors droits même appelé. Budget : `budget.jour` reste celui du PDG (ses seules conversations) ; les autres ont
    celui de leur profil ou le leur (0 € = Troop ne leur répond pas, c'est le défaut) ET celui de tout le réseau
    (`budget.reseau`, 0 = fermé) — `tr_budget_refus`, vérifié avant chaque appel.
  - `src/session.php` : connexion par l'ERP (TFBuddy, `tr_erp_base` : `TROOPER_ERP_URL`, sinon le réglage `erpAdmin` du
    cockpit) : `POST /{realm}/auth/login` avec realm admin (siège), consultant, owner (franchisé). **Le réalm se trouve
    d'après le téléphone** (Sam : « en fonction du téléphone, on dit quelle session il a ») : celui de son profil s'il est
    au back office, sinon siège, consultant, franchisé — le premier où l'ERP dit oui ; l'écran ne demande que le téléphone
    et le mot de passe (le back office impose `admin`). Aucun mot de passe
    gardé ; les jetons de l'ERP chiffrés (sodium, clé `prive/trooper/cles/session.key`, hors base et hors web), renouvelés
    par `/auth/refresh` ; cookie `troop_s` (numéro + secret, empreinte seule en base, `ai_tro_sessions`, 30 jours). Les
    magasins d'un consultant ou d'un franchisé : `GET /consultant/shops` ou `/owner/shops` avec SON jeton. Les PDG :
    téléphones du réglage `acces.pdg` ; **mise en route : le premier compte du siège qui se connecte devient le PDG**
    (le back office le montre et le change). Un autre compte du siège : consultant par défaut.
  - Cloisonnement : conversations, questions, actions, missions, mémoire ont `personne_id` (0 = le PDG). Un consultant ou
    un franchisé : son propre prompt (`tr_systeme_personne` : « tu ne parles PAS au PDG », rien du siège), son contexte
    (ni missions, ni actions, ni budget du siège ; il ne « consomme » pas les nouvelles du PDG), ses questions seulement
    (`questions.php`), un état sans réglages ni bout de clé (`etat.php`), pas de chiffre du réseau ni de danse (accueil).
    Pages au siège seul (`TR_PDG_SEUL`) : mémoire, dépôts, réglages, caractère, crédit, dossier, analyse, back office.
    Son outil : `erp_mes_magasins` (GET sur les routes de son réalm, `TR_ERP_ROUTES`, avec son jeton ; un magasin qui
    n'est pas dans ses magasins du back office est refusé).
  - `acces.ouvert` (0 par défaut) : fermé, Troop répond comme avant (le PDG, sans connexion) ; ouvert, une connexion est
    exigée pour tout le monde (ERP, ou cookie du siège du cockpit pour le PDG).
  - Test : `php trooper/tests/acces.php` (faux ERP `tests/faux_erp.php`, faux Claude, vraies pages : 56 vérifications).
- **Le back office** (29/11/2026, Sam : « un vrai back office complet et super paramétrable, avec les humeurs, les
  danses… ») : `/trooper/admin/` (`public/trooper/admin/`, API `api/admin.php`), au PDG seul et TOUJOURS avec une vraie
  connexion (ERP ou siège), même avant l'ouverture. Sections : Accès (ouverture, téléphones des PDG, matrice fonctions ×
  profils, budget par profil), Personnes (tiroir : profil, magasins, fonctions Profil/Oui/Non, budget, actif, note),
  Budget (PDG, audit, réseau, dépenses du jour), Postes (les six métiers : nom, ce qu'ils prennent, lisent, rendent
  compte, échelle, mots-clés en plus, actif — `src/personnalisation.php`, `tr_roles()`, réglage `postes`), Humeurs (les
  noms des cinq bilans, crier ou non, curseurs du caractère), Danses (actif, à l'ouverture, au salut, seuil, durée,
  texte, danses permises — `tr_danse_cfg`, réglage `danse`), Activité (les questions posées aux agents, celles du PDG comprises depuis le 17/12/2026 ; sans les rapports ni les
  alertes). Lien
  depuis la roue du PDG.
  **Le mode cadre** (09/12/2026, Sam : « déplacer le trooper dans consultant BO ») : `?cadre=cockpit` pose la classe
  `cadre` sur `<html>` de la page et du back office, que le cockpit montre (Assistant IA › Assistant de la marque et
  › Paramètres ; `docs/PORTAILS.md`). Le back office y perd son rail (et le bouton Menu du tiroir), la bande des postes passe dans le flux ; il n'y compte
  pas ses ouvertures (le cockpit compte déjà l'écran qui le montre).
  La page, sur 900 px et plus : la frise des postes en haut (`#frise`, l'humeur à la couleur du nom), la scène, les
  onglets et la saisie à gauche (1/3), à droite (2/3) « Sa réponse » (`#sous-bulle` et `#puces`, déplacés dans
  `#cadre-droite` au démarrage) et « Le poste choisi » (portrait, humeur, phrase, heure de la mesure, ses trois derniers
  rapports lus dans `questions.php`). Vers le parent, toujours à `location.origin` : `{troop: 'section'}` (le back office,
  à chaque page) et `{troop: 'hauteur'}` (les deux) ; reçu, de la même origine et de la fenêtre parente seulement :
  `{troop: 'aller', section}` (le back office y va sans entrée d'historique, `location.replace` ; la page n'accepte que
  `reglages`, qui rouvre les Réglages même fermés à la même adresse) et `{troop: 'vue', haut, h}` (le back office : la
  partie du cadre que l'écran montre, en `--vue-haut` / `--vue-h` ; ses tiroirs et son message s'y placent).
  Sans `cadre`, rien ne change. Le jour où Troop a son domaine, la liste des origines permises se lira des deux côtés
  (spec `docs/superpowers/specs/2026-12-09-assistant-trooper-design.md`).
- **En direct** (09/12/2026, Sam : « rajouter dans le admin de Trooper le visuel de où en est le prompt, et aussi pour
  chaque shop que son prompt est en live » ; maquette `docs/maquettes/en-direct/`, validée : « ok code-le et push online ») :
  back office → Suivi → **En direct**, relu toutes les 3 s (`GET api/admin.php?direct=1`, `tr_direct_etat`, sans le reste
  du back office), `src/direct.php`. Chaque prompt suivi a sa fiche, un réglage interne `direct.<clé>` (hors des réglages
  publics) : `q.<n° de question>` (Troop : `tr_parler` ; le Formateur : `tr_formateur_parler`) et `b.<client>.<boutique>`
  (« Créer un post » et l'audit Google, enveloppés par `tr_direct_btq` dans `api/boutique.php`). Étapes Reçu → Contexte →
  Claude réfléchit → Outils → Réponse → Voix (boutique : Reçu → Contexte → Claude → Rendu) ; `tr_boucle` les avance par
  `$ctx['direct']` (l'appel à Claude, son premier bloc, chaque outil et sa durée, jetons et coût de chaque réponse) ; la
  voix (`api/voix.php`) passe la dernière question finie de la personne à « Voix ». Une fiche finie reste 2 min
  (`TR_DIRECT_GARDE`), une fiche sans nouvelle depuis 30 min s'efface (`TR_DIRECT_PERDU`) ; une boutique garde sa dernière
  demande. Les sous-agents et missions en cours viennent d'`ai_tro_missions` (progression, étape). Les boutiques : celles du
  mois (`tr_btq_budgets_du_mois`) et celles qui parlent maintenant, en live d'abord ; ce qu'elles demandent (une question
  plus récente à l'Assistant IA du dashboard se lit dans `ai_tro_btq_depenses`, réf. `assistant:` — elle ne passe pas par
  Troop, son avancement n'est pas visible), la dernière phrase gardée, le budget MONTRÉ (le réel en infobulle). Une panne
  du suivi ne casse jamais le prompt (erreurs journalisées). Test : `php trooper/tests/direct.php`.
- **Consommation et Bilan des agents** (12/12/2026, Sam : « la consommation en jetons et en euros de chaque agent, répartie
  dans chaque magasin, pour voir la rentabilité de chacun et qui utilise », « le bilan, c'est surtout qui utilise quoi », « un
  graphique des jetons sur les 12 dernières semaines glissantes, à ligne fine » ; maquette
  `docs/maquettes/consommation-et-bilan-agents/`, « Oui code-le ») : back office → Suivi → **Consommation** (agents × magasins
  + Réseau, en € ou en jetons ; qui l'utilise) et Les postes → **Bilan des agents** (qui utilise quoi : questions par
  personne et par agent ; jetons des 12 semaines glissantes, puis un petit graphique par agent à la même échelle). Lu à part,
  `GET api/admin.php?conso=1&periode=mois|mois_dernier|30j|90j` (`tr_conso_etat`, `src/consommation.php`), en LECTURE seule,
  sans colonne nouvelle : chaque réponse gardée (`ai_tro_messages.conso`) est rattachée après coup, le passé compris — à
  l'agent de la dernière question de sa conversation posée avant elle, au poste d'un rapport, au poste de la question d'où
  part une mission (en remontant ses parents), au poste d'une révision ; « Créer un post », l'audit et les affiches des
  boutiques : le community manager ; les manuels : le formateur ; sans poste : « Troop » ; au magasin de la boutique, sinon
  au magasin d'une personne qui n'en a qu'un, sinon « Réseau ». Les dépenses déclarées des boutiques (`ai_tro_btq_depenses`
  engagées) en euros sans jetons ; les questions de l'Assistant IA du dashboard ne disent pas quel agent a répondu : ligne
  « Assistant IA des magasins ». Coût réel (`tr_cout_conso`, 1 € = 1 $), jamais le montré. Les questions de « qui utilise
  quoi » : `ai_tro_questions` hors rapports et alertes ; les boutiques : leurs demandes écrites. Test :
  `php trooper/tests/consommation.php`.
- **Les graphiques** (29/11/2026, Sam : « est-ce que Troop est capable de rendre des graphiques ? ») : outil `graphique`
  (barres, barres empilées, courbe, aire, camembert ; `tr_graphique_valider` : une valeur par étiquette, des nombres, 6
  séries et 60 étiquettes au plus, camembert à une série et 6 parts) ; rangé en action `graphique` (faite) avec la
  question, dessiné par `public/trooper/graphique.js` en SVG sous la réponse : au design system (voir plus bas), une seule échelle (0
  inclus pour barres et aires, la courbe suit ses valeurs), bulle au survol, « Voir le tableau ».
- **La fiche des postes, leurs 5 humeurs, leur formation continue** (29/11/2026, Sam : « pour chaque poste, les specs de
  ce poste et comment, en formation continue, améliorer le prompt, sa vision et sa connaissance du sujet », puis « chaque
  poste a ses 5 humeurs ») : `src/formation_postes.php`, table `ai_tro_savoir`.
  - La FICHE (`TR_FICHE_CHAMPS`) : mission, responsabilités, KPI et seuils, sources, méthode, règles, vision, limites, ton,
    et ses 5 HUMEURS (`humeur_1` … `humeur_5` : ce qui le met dans chacune ; son bilan [[bilan:hN]] et son portrait
    suivent). Version 0 dans le code (`TR_FICHES`, `TR_FICHE_HUMEURS`) ; chaque changement validé est une ligne de
    `ai_tro_savoir` (genre `fiche`), l'ancienne passe « remplacée » : historique, retour à une version, version d'origine.
  - HUIT POSTES depuis le 29/11/2026 (Sam : « rajouter 2 métiers : Spécialiste Vente et Planogramme et Assistant Technique
    (possibilité de mettre une photo) : est-ce que c'est poussé, est-ce bien cuit ? ») : `specialiste-vente` (MET-27) et
    `assistant-technique` (MET-28), avec rôle, mots-clés, fiche, 5 humeurs, rapport, points de contrôle, savoir-faire, blocs du
    cockpit et questions chiffrées VÉRIFIÉES sur le cockpit (panier et articles par ticket de la semaine, aux seuils du KPI du
    cockpit ; photos types des rayons ; invendus d'hier en % du CA ; recettes et allergènes de /produits/completude). Portraits :
    le générateur du design (`docs/maquettes/nouveaux-metiers/` : les deux scènes ajoutées à `trooper-metiers.js`, puis le
    format du pack livré : halo, sans décor). La PHOTO : bouton appareil de l'écran (à droite), réduite à 1 600 px en JPEG,
    envoyée avec la question (`parler.php` `photo`, par défaut « Est-ce bien poussé ? Est-ce bien cuit ? ») ;
    `tr_photo_ranger` la vérifie (JPEG, PNG, WebP, 6 Mo) et la range dans `donnees/photos/` ; le message garde son chemin
    (`{type: image, tr_photo}`), `tr_messages_photos` la remet en base64 pour le tour de sa question seulement (un rappel
    ensuite) ; une photo sans autre indice va à l'assistant technique, avec sa consigne (`TR_PHOTO_CONSIGNE`) ;
    l'ASSISTANT TECHNIQUE, c'est surtout l'ANALYSE DE PHOTOS (29/11/2026, Sam) : outil `photos_taches` (fonction `reseau_kpi`)
    → `/pwa/tasks/photos?shop=&date=` : les photos des tâches d'un magasin un jour (filtres : mot de la checklist, à noter,
    sous conforme ; 8 au plus), rendues en IMAGES à Claude par leur adresse signée (20 min) ; `tr_messages_photos` les
    remplace par un rappel hors du tour en cours. Ses questions : photos conformes (note 4–5 parmi les notées) et photos
    en attente d'avis, sur `/controles/qualite` ; un compte (#) ne double plus un magasin nommé en court (reconnu par son
    numéro). Il propose les avis, le consultant les pose au cockpit ;
  - LE SPÉCIALISTE VENTE SUIT LES OFFRES DES MAGASINS (04/12/2026, Sam : « ajoute le suivi des offres dans la fiche du poste
    Troop ») : son poste du dashboard (Vendre › Offres, `panel/src/offres_agent.php`) se lit au siège par
    `GET /reseau/offres-suivi` (`oaReseau` ; fermé aux magasins, ouvert au jeton Trooper comme toute lecture) : par magasin,
    le mode, à valider, à appeler, relances, suivies et converties sur 30 jours, l'humeur, et les offres qui attendent le
    magasin (n°, quoi, depuis quand), sans texte ni contact du client. Sa fiche (version 0) le cite : responsabilités, KPI
    (conversion à 30 jours, les seuils de l'humeur du dashboard), sources, règle « en lecture seule », « Ce qu'il sait faire »,
    un point de contrôle, la section 5 du rapport ; ses mots (`TR_ROLES_MOTS` : devis, offres des magasins / en cours / aux
    clients / sans réponse, suivi des offres, relance d'offre, offres à envoyer / appeler / relancer) passent avant le
    marketing (« offres » seul y reste : une promotion) ; `TR_COCKPIT_ROUTES` la décrit. Sa fiche avec rapport fait 5 800
    caractères (coupe à 6 000). Une fiche déjà réécrite au back office garde sa version pour les champs réécrits ;
  - LE DIRECTEUR FINANCIER RAPPELLE LES IMPAYÉS DES MAGASINS (09/12/2026, Sam : « rappel automatique 7 jours = rappel doux,
    14 jours rappel, ensuite mail + SMS tous les 7 jours », « le siège, pour tout le réseau ») : son poste du dashboard
    (Factures › Émises › Impayés, `panel/src/rappels_agent.php`) envoie les rappels depuis la boîte du magasin ; ICI, ses
    trois délais (`src/rappels_paiement.php` : réglage `rappels.delais`, 7 · 14 · 7 par défaut, des entiers de 1 à 60, le
    rappel après le doux), réglés sur la page du poste au back office (carte `M.rappels` d'`admin.js`, op `rappels_delais`
    d'`api/admin.php`) et lus par le dashboard de serveur à serveur (op `rappels` d'`api/boutique.php`). Le suivi se lit au
    siège par `GET /reseau/rappels-paiement` (par magasin : mode, échu, à valider, à appeler, envoyés 7 jours, payés après
    rappel 30 jours, sans contact ni texte). Sa fiche (version 0) le cite : responsabilités, sources, une règle, « Ce qu'il
    sait faire », un point de contrôle (aucune facture échue de plus de 7 jours sans rappel), la section 5 du rapport ; ses
    mots (`TR_ROLES_MOTS` : impayés, rappels / relances de paiement, créances). Une fiche déjà réécrite au back office garde
    sa version. Test : `php trooper/tests/rappels_paiement.php`.
  - DOUZE POSTES (29/11/2026, Sam : « que manque-t-il comme postes pour un groupe de franchise de boulangerie ? » → « 1 - 2 -
    3 - 6 ») : `animateur-reseau` (MET-29, âgé, lunettes rondes, une canne : Sam), `acheteur` (MET-30), `responsable-production`
    (MET-31), `formateur` (MET-32), chacun complet (portrait, fiche, savoir-faire, rapport, contrôles, humeurs, blocs) et des
    questions lues sur le cockpit : /visites/synthese (CA 7 jours vs objectif, signaux d'alerte `motifs.#`), /helpdesk/a-traiter,
    /centrale/commandes (PENDING), /centrale/stock (alerte), /exploitation/invendus, /produits/completude, /formation/carte
    (manques). Portraits : `docs/maquettes/nouveaux-metiers/quatre.js`. Les mots : l'acheteur APRÈS le contrôle qualité
    (« réclamations aux fournisseurs » reste au contrôle qualité) ;
  - CE QU'IL SAIT FAIRE (champ `competences`, 29/11/2026, Sam : « un tableau avec ce qu'il doit savoir faire : créer des
    posts suivant le design system (= community manager), vérifier et adapter les posts, proposer des posts Facebook en
    fonction des campagnes commerciales… ») : une ligne par savoir-faire, « - ce qu'il sait faire → avec quoi (outils de
    Troop, routes, règles) → bien fait quand ». Version 0 : `TR_FICHE_COMPETENCES` (les six postes) ; lu par
    `tr_competences`, écrit par `tr_competences_ecrire` (une version de la fiche, validée). Partagé (consultants et
    franchisés aussi), il part dans le prompt du poste — la fiche est coupée à 6 000 caractères (4 000 coupait ses leçons).
    Back office : onglet « Ce qu'il sait faire » de chaque poste (tableau éditable) et, sur « Tous les postes », un tableau
    de tous les postes. Troop : outil `poste_savoir_faire` (fonction `former_postes`) : lire, ajouter, modifier, retirer.
  - Les LEÇONS (genre `lecon`) : une idée chacune ; elles priment sur la fiche. « Partagée » : aussi pour les consultants
    et franchisés (sinon au siège).
  - La FORMATION CONTINUE, tout PROPOSÉ puis validé par le PDG (back office → Postes → « Fiche et formation ») : Troop
    propose une leçon quand le PDG le corrige (outil `proposer_lecon`, fonction `former_postes`, au siège) ; le PDG écrit
    lui-même (validé d'office) ; « Former maintenant » (`tr_poste_reviser`) : Claude relit fiche, leçons et 25 dernières
    réponses du poste (`ai_tro_questions.role`) et propose 3 champs et 5 leçons au plus (conversation `formation`, sur
    le budget du PDG, refusée à 70 % du plafond). Réglage `formation.auto_valider` : les leçons de Troop s'appliquent
    sans attendre.
  - Dans le PROMPT : une question pour un poste (deviné, `tr_role_devine`) emporte sa fiche et ses leçons dans le contexte
    (`tr_fiche_texte`, 4 000 caractères au plus) ; l'outil commun `fiche_poste` la donne sinon (`TR_OUTILS_COMMUNS`).
    Un consultant ou un franchisé n'en reçoit que `TR_FICHE_PARTAGEE` (ni vision, ni sources du siège) et les leçons
    partagées. Test : `php trooper/tests/postes_formation.php`.
- **Les rapports des postes** (29/11/2026, Sam : « un système de reporting : une fois par semaine le community manager,
  etc., l'assistant tous les jours, ou à la demande ») : `src/rapports.php`. Rythme par poste (`TR_RAPPORTS_DEFAUT` :
  l'assistant chaque jour 07:30 ; financier, community manager, marketing, qualité le lundi 07:40–08:10 ; recruteur le
  vendredi 16:00 ; réglage `rapports`, back office → Rapports : jamais, jour, semaine + jour, mois + jour, heure). Un
  rapport = une mission (genre `rapport`) : un sous-agent (rôle `rapport` : outils de lecture + `graphique`) suit la
  fiche du poste et rend rapport, résumé et bilan (`rendre_rapport`, champ `bilan`) ; il arrive dans Questions (genre
  `rapport`, `role`, `bilan` → portrait du poste à son humeur, `tr_question` : `portrait`, `role_nom`) avec ses
  graphiques. L'horloge : `/etc/cron.d/trooper-rapports` (toutes les 5 min, www-data, `worker.php rapports`, posé par
  `bin/deploy_verifier.sh`) et l'ouverture de Troop par le PDG ; un créneau en retard de plus de 6 h est sauté, au-delà
  de 70 % du budget du jour il attend ; à la demande : bouton « Faire le rapport maintenant » ou outil `lancer_rapport`
  (« fais le rapport du community manager »). Marque `rapports.dernier.<poste>`. Test : `php trooper/tests/rapports.php`.
  **Le rapport de chaque poste** (Sam : « faire les rapports pour chaque poste ») : un champ de sa fiche, `rapport`
  (`TR_FICHE_RAPPORTS` : ses sections dans l'ordre, la route où il lit chaque chiffre, son graphique — assistant : à
  confirmer, missions, noté hier, objectif d'hier, la priorité ; financier : CA réseau S-1 et N-1, clients et panier,
  3 hauts et 3 bas, marge, décisions ; community manager : publié, en souffrance, avis Google, abonnés, idées ;
  marketing : campagnes et ROI, fidélité, newsletter, fonds ; qualité : conformité, magasins sous 85 / 70 %,
  réclamations, contrôle IA, actions, risque sanitaire d'abord ; recruteur : heures / CA, trous de planning,
  formations, absences). Le sous-agent le suit EXACTEMENT ; il ne part que dans un rapport (`tr_fiche_texte(…, true,
  true)`), pas dans chaque question ; il est au siège. Modifiable dans Rapports (« Son rapport ») ou dans la fiche, et
  amélioré par la formation. « Faire tous les rapports maintenant » (`tr_rapports_tous`, op `rapports_tous`) et
  `lancer_rapport` poste « tous ».
  **Ses points de contrôle** (Sam : « structurer aussi : est-ce que leurs tâches et contrôles sont faits, est-ce qu'il y
  a des posts… ») : champ `controles` de la fiche (`TR_FICHE_CONTROLES`, 5 questions oui / non par poste avec leur
  source : tâches faites et contrôlées, ventes remontées, posts de chaque magasin, réponses aux commentaires et avis,
  autocontrôles, températures, plannings…). Le rapport commence par « ## Les contrôles » : un tableau | Point | Réponse
  | Magasins en défaut |, ✅ / ❌ / ❓. **Tout en tableaux** (Sam : « des tableaux pour toutes ces données, c'est plus
  compréhensible ») : chaque chiffre dans un tableau (une ligne par magasin, S-1 / N-1 / Écart, ligne Réseau) ; la page
  (`md()` d'`app.js`) rend la première ligne en en-tête, les chiffres à droite, ✅ / ❌ / ❓ en couleur, défilement de côté.
  **Les rapports du Cockpit CEO repris** (Sam : « récupérer les rapports de consultant_BO CEO, et les adapter pour
  Troop ») : `src/rapports_cockpit.php`. Chaque poste a ses blocs du reporting du cockpit (`TR_RAPPORT_BLOCS`, réglage
  `rapports.blocs`, back office → Rapports) ; le worker du rapport demande au cockpit un APERÇU (`POST
  /rapports/apercu`, sans `envoyer` ni destinataires : jamais d'e-mail ; la seule écriture permise au cockpit hors
  Formation, `tr_cockpit_rapport_apercu`), lit son HTML (`GET /rapports/run/<id>`), le remet en markdown
  (`tr_html_vers_md`, tableaux gardés) et le donne au sous-agent comme base (« ses chiffres sont sûrs »). L'outil
  `rapport_cockpit` (fonction `reseau_kpi`) le fait à la demande. Test : `e2e_cockpit.php` (faux cockpit).
- **Les contrôles automatiques** (29/11/2026, Sam : « certaines questions ont une API spécifique, avec un si oui et un
  si non ; la réponse peut être une notification ou un SMS », puis « est-ce que les tâches ont été faites ? GET… est-ce
  qu'elles ont été notées ? GET… ») : `src/controles_auto.php`, table `ai_tro_controles`. Une question oui / non d'un
  poste, sa route GET (cockpit ou Social ; `{shop}` = magasin par magasin ; `{hier}`, `{aujourdhui}`, `{mois}`,
  `{mois_hier}`), ou une LISTE qui rend tous les magasins (liste, filtre `champ=valeur`, groupe = le champ du magasin),
  le chiffre lu (`a.b`, `dernier`, `#` combien, `#etat=a_noter` combien de lignes), la règle (= ≠ > ≥ < ≤ vide non_vide
  contient), et SI OUI / SI NON : rien, notification (une alerte `genre = 'alerte'` dans Questions, au PDG ou au
  franchisé du magasin ; la page la notifie), SMS (PDG, franchisé du magasin, ou un numéro ; sans confirmation à l'écran :
  le PDG les a réglés à l'avance). Une même alerte une fois par jour et par magasin (`ctrl.fait.…`). Sans Claude, sans
  coût. Vérifiés à leur heure (horloge des rapports, `tr_controles_echus`) et avec le rapport du poste (tableau donné
  au sous-agent, `tr_controles_tableau`). Contrôles de départ (`TR_CONTROLES_GRAINE`, une fois, contrôle qualité,
  notification au PDG) : tâches obligatoires d'hier faites (`/taches/classement?date={hier}`, `obligatoiresManquees`
  = 0), photos d'hier notées et rendues (`/controles/qualite?m={mois_hier}`, `#etat=a_noter` / `#etat=non_rendue` = 0).
  Back office → Rapports (liste, Tester, Modifier, Ajouter) ; Troop : `creer_controle` (créé INACTIF, testé, au siège).
  Test : `php trooper/tests/controles_auto.php`.
- **Le back office au bureau** (Sam : « optimisé pour un ordinateur : toute la largeur, et un rail ») : depuis le 17/12/2026,
  le RAIL COMMUN des portails (spec `docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md`, annexe « Agents IA ») :
  `rail.js` / `rail.css` (copies identiques de ceux du cockpit, `shared/bin/tests_portails.php`), rendu par `rendre()`
  d'`admin.js` (`railDef`) dans `#menu` ; logo `admin/img/logo.png` (copie de `shared/public/assets/img/logo.png`), liste
  des portails (portail `agents`), groupes Qui · Les postes · Troop · Suivi · Applications (« Ouvrir Troop ↗ »), compte de
  la session au pied (`S.moi.nom`, `S.moi.profil_nom`) et « Se déconnecter » (la déconnexion de Troop, seulement avec une
  session de Troop), tiroir sous 1024 px (bouton Menu en tête de `#tete`). La barre « Troop · Back office » du haut n'est
  plus ; la bande des postes est dans l'en-tête de la page (`#tete`, collé en haut). « Tous les postes » porte les pages
  des postes (`poste-<id>`) et, en chiffre, les propositions à valider. Les COMPTEURS : chaque écran ouvert (une fois tant
  qu'on y reste) part à `api/admin.php` (op `usage_ecran {section}`), qui relaie au cockpit `POST /ecrans/vue`
  `{ecran: agents-<section>, qui: <nom de la session>}` par `tr_cockpit_api(…, 'usage', 5)` (cookie du siège) ; le rail
  se déclare une fois par jour (op `usage_rail {entrees}` → `POST /ecrans/rail`, portail `agents`). Réponse `{ok: true}`
  même si le relais échoue (journalisé sans donnée de la personne). Test : `php trooper/tests/usage.php`.
- **Une page par poste, des onglets pour chaque partie du poste** (29/11/2026, Sam : « pour les postes, une page par
  fonction et les onglets pour chaque fonction du poste ») : chaque poste a son entrée (portrait, nom, pastille des
  propositions à valider) — depuis le 29/11/2026 (Sam : « mettre les postes en horizontal et dynamique ») dans une BANDE
  horizontale fixée sous l'en-tête (`#bande-postes`, `rendre()` d'`admin.js`), plus dans le rail : « Tous les postes », puis
  chaque poste en tuile HORIZONTALE (Sam : « avatar, poste à la ligne, pastille », puis « horizontal ; ok avec la couleur de la
  pastille en shadow », « à mesurer doit être centré par rapport à l'avatar ») : à gauche le portrait à son humeur mesurée et,
  centrée sous lui, la pastille (`.doux.hN` : le score ou « à mesurer », fond blanc, texte et OMBRE de la couleur de l'humeur ;
  l'humeur Hn dans l'infobulle) ; à droite le nom (3 lignes au plus, coupure des mots longs) ; le poste ouvert surligné ; les tuiles se
  partagent la largeur (12 postes sur une ligne au bureau), la bande défile sur un petit écran ; sa page (`#poste:<id>/<onglet>`, `pagePoste` d'`admin/admin.js`) a les onglets
  Résumé (chiffres, son rôle, ses 5 humeurs, derniers rapports), Fiche, Ses 5 humeurs, Formation (à valider, Former
  maintenant, leçons), Rapport, Contrôles, Historique. « Tous les postes » et « Tous les rapports » restent les vues
  d'ensemble ; le tiroir « Fiche et formation » n'existe plus. Les morceaux communs : `M` d'`admin.js`.
- **Tout en tableaux au back office** (Sam : « points de contrôle et rapport doivent être en tableaux », puis « les rapports
  du cockpit dans un tableau, les KPI qu'il prend et les demandes à l'API qu'il génère, pour tous les postes ») :
  - les points de contrôle (# | le point | où le vérifier) et le modèle du rapport (en-tête, # | section | ce qu'il y
    met et où il le lit, graphique) sont des tableaux qu'on modifie ligne par ligne (+ / ✕) ; ils sont relus et
    réécrits dans le MÊME texte de la fiche (`T` d'`admin.js` : « - question → source », « 1. Section : contenu ») —
    rien ne change pour le serveur ni pour le sous-agent ; l'aller-retour des six fiches d'origine est exact ;
  - le rapport du cockpit d'un poste : un tableau des 22 blocs (pris, levier, les KPI qu'il prend, seuil, source lue
    par le cockpit — `TR_BLOCS_KPI`, `src/rapports_cockpit.php`) ; pour tous les postes, la matrice blocs × postes de
    « Tous les rapports » (cocher, Enregistrer) ;
  - les appels à l'API que génère le rapport d'un poste (`tr_rapport_appels`, dans `tr_rapports_bo` → `appels`) :
    l'aperçu `POST /api/cockpit/rapports/apercu` (son corps : blocs, période, A-1 ; jamais d'e-mail), `GET
    /rapports/run/{id}`, les routes de ses contrôles automatiques, celles que citent ses points de contrôle et son modèle
    (cockpit, ou `/social` pour le community manager) ; un tableau par poste et celui de tous les postes ;
  - les contrôles automatiques et les derniers rapports sont aussi en tableaux.
- **Les 5 humeurs par seuils** (29/11/2026, Sam : « seuil haut, bas, et on divise par 5, pour avoir les 5 shades of humor
  of the agent ») : `src/jauges.php`. Chaque poste peut avoir sa JAUGE (réglage `humeurs.jauges`) : un indicateur — l'objectif
  du jour du réseau (`tr_objectif_jour`), ou un chiffre lu en GET sur le cockpit ou le module Social, comme un contrôle
  automatique (route, liste + groupe + filtre, champ ou `#etat=…`, réseau = somme ou moyenne des magasins ; pas de
  `{shop}`, routes fermées refusées) —, un sens (plus haut = mieux, ou plus bas = mieux), un seuil bas et un seuil haut.
  L'écart se divise en 5 tranches égales (`tr_jauge_humeur`, `tr_jauge_tranches`) : H1 au bon bout, H5 au mauvais,
  au-delà des seuils H1 ou H5 ; la borne commune va à la meilleure tranche (« ≥ 100 », « 95 – 100 »… « < 85 » ; plus
  bas = mieux : « ≤ 4 »… « > 16 »). Mesure gardée 10 min (`humeurs.mesure.<poste>`), sans Claude. Quand elle mesure,
  c'est ELLE qui donne le bilan : dans le prompt du poste (`tr_jauge_texte` : seuils, tranches, « C'EST ton bilan »),
  à la fin d'un rapport (`tr_rapport_finir`) et d'une réponse de poste au PDG (`tr_question`, portrait compris) ; sans
  jauge ou sans mesure, il juge sur sa fiche, comme avant. D'origine (`TR_JAUGES_DEFAUT`) : l'assistant (objectif du
  jour, 80 → 105 %), le financier (85 → 110 %), le contrôle qualité (photos d'hier à noter, plus bas = mieux, 0 → 20) ;
  les autres à régler. Back office : page du poste → Ses 5 humeurs (la jauge, Mesurer maintenant, la tranche sous
  chaque portrait, recalculée en direct, celle de maintenant encadrée), Résumé (l'humeur du moment), Troop → Humeurs
  (les seuils de tous les postes, Mesurer tous les postes). Test : `php trooper/tests/jauges.php` (et `e2e_cockpit.php` :
  87 % → H4).
  En tableaux (Sam : « faire des tableaux, c'est plus compréhensible ») : la jauge (indicateur | lu où | sens | seuil bas |
  seuil haut | unité | une tranche, puis la route) et les 5 humeurs (portrait | humeur | sa tranche | ce qui le met dans
  cette humeur | Enregistrer), celle de maintenant marquée.
- **Le tableau des indicateurs de chaque poste** (29/11/2026, Sam : « chaque poste a aussi un tableau, avec chaque fois les
  demandes (API) pour le poste, le type de réponse qu'on veut, seuil haut et bas », « fais un tableau intelligible », « le
  contrôle qualité doit checker les contrôles qualité des magasins et les réclamations aux fournisseurs ») : la jauge unique
  devient une LISTE d'indicateurs par poste (`humeurs.jauges`, poste → liste ; l'ancien format se relit). Chacun : une
  demande GET (objectif du jour, cockpit ou Social ; liste de magasins, champ du magasin, filtre, chiffre), la réponse
  attendue (`TR_JAUGE_TYPES`), le sens, le seuil bas et haut. Une LISTE : les seuils jugent CHAQUE magasin (un compte `#…` :
  un magasin ouvert absent compte zéro). L'humeur d'une ligne = celle de ses magasins, celle du poste = celle de ses lignes,
  combinées par la moyenne arrondie ou la pire (`humeurs.combinaison` ; le contrôle qualité : la pire). D'origine, le
  contrôle qualité a 4 lignes : photos d'hier à noter, jamais rendues (`/controles/qualite`), réclamations aux fournisseurs
  ouvertes et ouvertes depuis plus de 7 jours (`/fournisseurs/reclamations?mois=3`, filtre `ouverte=1&age>7`). Les filtres
  de liste (contrôles automatiques compris) acceptent `= != > >= < <=` (`tr_ctrl_filtres`, `TR_CTRL_FILTRE_RE`) et
  `true`/`false` pour les booléens. Le prompt du poste reçoit les deux tableaux (demandes et seuils ; magasin par magasin).
  Back office, page du poste → **Indicateurs** (le tableau : demande, réponse attendue, seuils, H1 → H5, maintenant,
  humeur ; puis Magasin par magasin, le pire en haut) ; Ses 5 humeurs : une colonne de tranches par indicateur ;
  Troop → Humeurs : les indicateurs de tous les postes.
- **L'assistant d'un indicateur** (Sam : « via un wizard, je dois pouvoir ajouter un rapport : sélectionner dans la
  bibliothèque d'API, + − une seconde API, mettre les variables, faire un test, la donnée basse et haute, si H1 est en haut
  ou en bas ») : `W` d'`admin.js`, 5 étapes — 1. la demande (`TR_JAUGE_BIBLIOTHEQUE`, ou une autre route) ; 2. les
  variables ({hier}, {aujourdhui}, {mois}, {mois_hier}) et le TEST (op `jauge_essai`, `tr_jauge_essai` : rien n'est
  enregistré ; la forme de la réponse, `tr_jauge_structure` : ses listes et leurs champs, ses nombres — on clique
  « magasin », « chiffre », « #= ») ; 3. la seconde API (`TR_JAUGE_OPS` : A + B, A − B, A × B, A ÷ B, A ÷ B en % ;
  magasin par magasin quand les deux sont des listes, le réseau = A du réseau op B du réseau, une division par zéro
  écarte le magasin) ; 4. la donnée basse et haute, H1 en haut ou en bas, l'unité, la réponse attendue (les 5 tranches en
  direct, où tombe le réseau, combien de magasins par tranche) ; 5. le nom, Enregistrer et mesurer. L'indicateur voyage
  dans `jauge` (op `jauge`) : son champ `op` n'est pas l'opération du back office. Test : `php trooper/tests/jauges.php`.
- **Les questions de chaque poste : contrôles et rapport dans un seul tableau, pondérés** (29/11/2026, Sam : « l'humeur de
  chaque poste dépend du % de l'objectif : normal est H3 ; chaque demande est pondérée pour avoir en dessous un chiffre qui
  détermine l'humeur du poste ; chaque rapport doit être créé avec une bibliothèque d'API disponible », « contrôles et
  rapport sont à fusionner dans un tableau, avec un très bien construit wizard pour créer les questions et pondérer les
  réponses », « H1 de 90 à 95 : dans un tableau, c'est 2 variables, avec le ton qui va avec », « les tableaux seront mis à
  jour avec les ordres que je donne à chaque Trooper », « le Trooper doit toujours me demander, à chaque nouveau contrôle,
  quel est le point haut et bas ») — `src/jauges.php` :
  - trois SORTES de questions, un tableau (back office, page du poste → **Questions et contrôles**) : UN CHIFFRE (réglage
    `humeurs.jauges`), OUI / NON magasin par magasin (les contrôles automatiques, `ai_tro_controles`, avec leurs alertes ;
    poids et points dans `humeurs.ctrl`), DANS SON RAPPORT (les points de contrôle de sa fiche, sans poids) ;
  - chaque question chiffrée ou oui / non a un POINT HAUT (H1) et un POINT BAS (H5) ; sa réponse devient un % de l'objectif
    en ligne droite (`tr_jauge_pct` : le milieu des points = le normal = 100 %, le point haut = 115 %, le point bas = 85 % ;
    0 à 150 %) ; le sens se lit dans les points (point haut 0, point bas 4 : moins, c'est mieux). Un oui / non : la part des
    magasins qui répondent oui (points 100 % / 80 % par défaut). Les anciens formats (jauge seule, seuils et sens, objectif)
    se relisent (`tr_jauge_normale`) ;
  - le SCORE du poste = Σ (poids × %) ÷ Σ poids ; magasin par magasin aussi. Le POIDS est une PART du score, en % (29/11/2026,
    Sam : « mettre plutôt en % de la somme totale ») : `tr_poids_part($role, $cle, $part)` fixe la part d'une question
    (0 à 100) et les autres questions pondérées se partagent le reste dans leurs proportions (somme 100) ; admin op `part`
    (et `part` avec `jauge` / `controle`), outil `poste_question` paramètre `part`. Les poids d'avant (1, 2, 3…) se lisent
    toujours en proportion, jusqu'au premier réglage d'une part ; il tombe dans l'ÉCHELLE du poste
    (`humeurs.echelle`, `tr_echelle` : H1 → H5, de … à … % et le TON qui va avec ; d'origine H1 ≥ 115, H3 95–105, H5 < 85 ;
    onglet **Ses 5 humeurs**) : humeur, portrait et ton du poste (prompt `tr_jauge_texte` : « TON TON : … », rapports,
    réponses). Une échelle où 100 % n'est pas en H3 est signalée, pas refusée ;
  - le FOOD COST du mois (directeur financier) lit `/leviers/magasins` (`mois.food.v`, le chiffre des leviers du cockpit),
    points 36 / 44 (normal = 40 %, la cible du réseau). Il lisait `/analyse/pnl/mois` (`cumul.matierePct`) : le P&L
    quotidien du panel y rend un coût matière à 0, donc 0 % partout (29/11/2026, Sam : « ne fonctionne pas »). La question
    déjà rangée est réparée à la lecture (`TR_JAUGES_REPAREES`, `tr_jauge_reparee` : demande remplacée, poids gardé, points
    gardés s'ils ont été changés). Une liste sans aucun magasin lisible est une ERREUR, plus un zéro ;
    la MAIN-D'ŒUVRE du mois (Spécialiste R.H.) aussi : `/leviers/magasins` (`mois.labour.v`), points 14 / 20 (normal =
    17 %, `PERSONNEL_CIBLE` ; 20 % = seuil critique du cockpit), réparée de même ;
  - la BIBLIOTHÈQUE d'API (`tr_api_bibliotheque`) : les lectures du cockpit lues dans son routeur
    (`shared/public/api/index.php`, bloc des GET, ~350 routes, sans les routes fermées) + `TR_SOCIAL_BIBLIOTHEQUE` ; une
    question (chiffre comme oui / non, `tr_controle_ecrire` compris) hors bibliothèque est refusée ;
  - l'ASSISTANT (`W` d'`admin.js`) suit la sorte : la question et sa sorte ; la demande (recherche dans la bibliothèque,
    les recommandées d'abord) ; variables et test (rien n'est enregistré ; on clique dans la réponse) ; seconde API (chiffre) ou
    règle du oui (oui / non) ; points haut et bas, sa part du score en % (une jauge et un champ synchronisés ; aperçu : la réponse testée en % et son humeur, les réponses qui
    donnent chaque humeur, les magasins par humeur, la part du score) ; alertes (oui / non) ; récapitulatif ;
  - les ORDRES du PDG à Troop (fonction `former_postes`) : `poste_questions` (lire le tableau), `poste_question` (ajouter,
    changer, retirer ; un oui / non avec SMS est créé INACTIF), `poste_echelle` ; `creer_controle` exige aussi ses points.
    Les points d'une question nouvelle (ou changés) doivent être dans la question du PDG (`tr_points_dits`) : sinon refus,
    Troop doit les lui demander. Test : `php trooper/tests/jauges.php`.
- **Les tableaux de tous les postes, remplis** (29/11/2026, Sam : « remplis tous les tableaux de tous les postes ») : chaque
  poste a ses questions d'origine (`TR_JAUGES_DEFAUT`), toutes dans la bibliothèque, sur des champs relevés dans le code des
  routes (pas de champ deviné) — assistant : objectif du jour, tâches d'hier (`/taches/classement`, `taux`) ; financier :
  objectif du jour, CA de la semaine face à N-1 (`/exploitation/reseau?periode=semaine`, `ecart`, +10 / −10), food cost du
  mois (`/analyse/pnl/mois?tous=1`, `cumul.matierePct`, 30 / 38) ; recruteur : main-d'œuvre du mois (`cumul.labourPct`,
  25 / 35), CA par heure planifiée hier (`/exploitation/jour`, `ca` ÷ `planningHeures`, 95 / 60 €/h), et le oui / non
  « chaque magasin ouvert hier avait-il un planning ? » ; marketing : note Google (`/marketing/avis`, 4,7 / 4,2), campagnes en
  cours (`/marketing/hub`) ; community manager (Social, `/bilan?periode=semaine`) : posts ÷ quota, à traiter, en retard,
  note ; contrôle qualité : ses réclamations et ses trois oui / non. Les points sont des propositions, réglables au tableau.
  Les questions d'origine rejoignent un tableau déjà réglé ; une question d'origine retirée par le PDG ne revient pas
  (`humeurs.jauges.retirees`) ; les contrôles de départ sont posés un à un (`controles.graine.faites`), un contrôle supprimé
  n'est pas reposé. Non retenus : `/fidelite/programme` (la fonction n'est pas chargée par le routeur), `/autocontrole/…`
  (hors du bloc des GET du routeur), le CA par ETP (aucune route ne le rend). Test : `jauges.php` ; `e2e_cockpit.php` lit le
  journal du faux cockpit sans les lectures des questions (elles s'y intercalaient quand la mesure gardée avait expiré : les
  « 3 échecs intermittents »), et passe sans plafond du jour (la base de test garde les dépenses des passages d'avant).
- **Le recruteur devient « Spécialiste R.H. »** (29/11/2026, Sam : « changer le recruteur en Spécialiste R.H. ») : le nom
  d'origine (`TR_ROLES`, et la page `app.js`) ; l'identifiant `recruteur` reste (tableaux, fiche, rapports, portraits
  `MET-24_recruteur_…` — leur titre SVG garde « Recruteur », fichiers signés C2PA, non retouchés). Un nom d'avant enregistré
  tel quel au back office suit le nouveau (`TR_NOMS_ANCIENS`) ; un nom choisi par le PDG est gardé. Mots-clés en plus :
  « ressources humaines », « spécialiste RH ».
- **Les agents à faire défiler sur l'écran principal** (01/12/2026, Sam : « je dois pouvoir swiper sur l'écran principal tous
  les agents un par un, en voyant directement quelle est leur humeur du jour ») : au repos, un glissement à gauche ou à droite
  (ou les flèches) passe de Troop à chaque agent : son portrait à son humeur du jour, son nom, et la VIGNETTE (`vignette` :
  une petite jauge ronde du score sur 150 %, à la couleur de l'humeur, le score au centre ; l'humeur et le ton à côté), l'heure
  de la mesure (`montrerAgent` d'`app.js`). L'ANNEAU (Sam : « retravailler le swipe, avec des mini Troopers de plus en plus
  petits qui vont en cercle ») : Troop et les agents en mini, chacun à son humeur, sur un cercle vu en perspective autour des
  pieds du poste montré (plus petits et pâles derrière) ; il tourne au glissement, un mini touché vient au centre
  (`pointsAgents`, `#anneau`). Les données :
  `accueil.php` → `agents` (au siège seulement), `tr_humeurs_du_jour` (src/jauges.php : la dernière mesure si elle est
  d'aujourd'hui, jamais de calcul à l'ouverture). Elles restent fraîches : l'horloge (worker `rapports`, toutes les 5 min)
  remesure les postes dont la mesure a plus d'une heure, 3 à la fois, les plus anciennes d'abord (`tr_humeurs_rafraichir` ;
  lectures du cockpit, sans Claude). Retour à Troop après 2 min sans geste, et à chaque question.
  **Son humeur et pourquoi** (03/12/2026, Sam : « à chaque fois que je sélectionne un poste, il me donne son humeur et une phrase
  qui explique son humeur et pourquoi : tout va bien, on est à 98 % et il reste 5 h d'ouverture ») : `tr_humeur_phrase`
  (src/jauges.php, `phrase` de `tr_humeurs_du_jour`), sans Claude, depuis la dernière mesure : l'état (H1 « Tout va très bien »
  … H5 « Ça ne va pas du tout »), la question citée (la plus lourde quand ça va, plus une sous 95 % ; la plus basse quand ça
  coince), le magasin le plus en retard (H3 et plus), et pour un poste qui suit l'objectif du jour les heures d'ouverture
  (« il reste 5 h d'ouverture », « ouverture à 7 h », « les magasins sont fermés »). Les heures : `tr_ouverture_jour`, lues une
  fois par jour dans `/exploitation/jour` du cockpit (`ouvertureHabituelle` / `fermetureHabituelle` de chaque magasin ouvert,
  ajoutés ce jour-là : les heures qui font au moins 1 % de ce jour de semaine, profil horaire des six mêmes jours ; la médiane
  des magasins, pas le plus tardif), réglage interne
  `ouverture.jour`. **Une phrase courte, une seule raison** (03/12/2026, Sam : « toujours 1 phrase par topic — ceci est trop trop
  long ») : « 179 références sous le stock minimum. », « On finirait à 98 % de l'objectif, encore 5 h d'ouverture. » — le FAIT
  seul, sans « Ça coince » ni « Tout va bien » (Sam : « arrête avec les ça coince », « je vois à l'humeur de l'agent ») ; ni
  seconde question ni magasin en retard ; « Combien de… » sans verbe ni faute (« campagnes en cours : 0 », « 115 commandes des
  franchisés en attente », « 113 compétences sans procédure ») ; quand ça coince (H4, H5), la VRAIE cause, la question la plus
  basse, même si l'objectif tient (les heures d'ouverture ne viennent qu'avec l'objectif) ; la question dite en quelques mots (`tr_humeur_libelle` : « Combien
  de X » → « 179 X », sinon le sujet de la question sans article, « CA de la semaine : -13 % vs N-1 »).
  `ouverture.jour`. La carte montre « H2 · content », la phrase, l'heure de la mesure ; Troop la DIT si l'agent reste montré
  0,7 s (`direAgent` d'`app.js` ; un autre glissement coupe la voix).
  **Jugé sur la projection de fin de journée** (03/12/2026, Sam : « oui, juge sur la projection de fin de journée » — à 8 h, le
  réalisé face à l'objectif de toute la journée mettait l'assistant et le financier en H5 tous les matins) : la question
  « objectif du jour » (source `objectif`) lit `tr_projection_jour` — `/exploitation/jour`, magasin par magasin : réalisé +
  ce que les heures restantes rapportent d'habitude (`ca` + `projectionReste`), sommé sur les magasins ouverts qui ont un
  objectif et déjà une vente (les autres, objectif compris, laissés de côté), gardé 10 min (`projection.jour`) ; son % est
  celui du réseau (pondéré par les objectifs), ses magasins donnent « le plus en retard ». Sans projection (aucune vente
  encore), la question ne compte pas. La phrase : « la journée finirait à 98 % de l'objectif (13 % fait) », l'objectif cité
  d'abord. L'accueil (« on est à xx % ») et la danse restent sur le RÉALISÉ (`tr_objectif_jour`).
- **Les positions de Troop** (01/12/2026, Sam : « auto-créer de nouvelles positions de Troop — quand il dort, couché, assis,
  au téléphone — de façon régulière ») : au repos, sans geste depuis 30 s, il change de position toutes les 40 à 60 s
  (`CYCLE_JOUR` : assis sur un tabouret avec sa tasse, au téléphone, couché, zen, rêveur, chante, lit, bâille… ; la nuit,
  22 h – 6 h, `CYCLE_NUIT` : couché ou dort) ; après un quart d'heure, il se couche et dort ; un toucher le réveille.
  `POSES` / `poseSVG` d'`app.js` : le robot du design (`trooper-robot.js`, jamais redessiné ni modifié) posé dans une scène
  (tabouret, matelas et coussin, téléphone), tourné pour « couché » (son ombre retirée, « Zzz » droits) ; le bras du téléphone
  (`BRAS_TEL`) s'ajoute aux bras du design au chargement. `window.Troop.pose('assis')` pour l'essayer.
- **La danse, mieux** (Sam : « j'ai 100 % et il ne danse pas » — le serveur disait oui, la page ne regardait qu'à
  l'ouverture et pas quand une question était en cours) : à l'ouverture toujours, et la page revérifie toutes les
  5 minutes : il danse dès que l'objectif est atteint, une fois par jour (`localStorage` `troop.danse`).
- **Les graphiques au design system, fins** (29/11/2026, Sam : « les graphiques gardés via le design system », « le plus
  fin possible », « par exemple le trafic du magasin de Halle sur les 5 dernières semaines ») : les couleurs de
  `docs/DESIGN_SYSTEM.md` — chaque série peut avoir un rôle (`realise` --chart-real #B03048, `precedent` --chart-prev
  #EBD3D8 en barres / --muted en courbe pointillée, `objectif` --chart-goal #1B6FA8 pointillé, `reseau` --muted) ; sinon
  les couleurs d'identification dans l'ordre #B03048, #1B6FA8, #1E8E3E, #6B4FBB, #D6286F (validé ; jamais les couleurs
  d'état) ; 5 séries au plus ; encres --ink / --muted, filets --line. Traits de 1,5 px, points de 2,5 px, barres de
  12 px au plus aux bouts de 2 px, texte de 9,5 px ; un nombre par barre seulement pour une série seule. Le trafic d'un
  magasin : `/ventes/semaines?shop=<id>&vue=semaine&n=5` (tickets, et `n1` l'an passé), dit dans `TR_COCKPIT_ROUTES`.
- **La qualité dans les routes connues** : `/autocontrole/controles`, `/autocontrole/grilles`, `/autocontrole/produits/<id>`,
  `/controles/qualite`, `/ia/controles/auto` (lecture, `cockpit_lire`).
- **Paires d'outils serveur entre deux tours** (28/11/2026, diagnostic du serveur) : le code lancé par la recherche web
  filtrée continue d'un tour à l'autre (appel dans une réponse ; recherches avec `caller` et résultat dans la suivante,
  après les outils de Troop). `tr_messages_paires_serveur` lit les paires sur toute la conversation et retire un bloc
  lancé par un code absent. Le faux serveur applique la même règle.

- **La recette d'un produit, pour un nombre de pièces** (04/12/2026, Sam : « est-ce que l'assistant de production est capable de
  donner les recettes liées aux produits, et la recette pour un nombre compté de pièces ? » → « oui, construis-le et
  adapte-le ») : `src/recettes.php`, outil `recette_produit` (`produit` par son nom ou son numéro, `pieces`, `magasin`), dans
  les outils de lecture de tous les rôles sauf la boutique et le Formateur ; fonction `recettes` (`TR_FONCTIONS`, « Recettes des
  produits », hors des profils par défaut : le PDG l'ouvre au back office → Accès).
  - **Ce qu'il fait** : trouve le produit dans le magasin nommé, sinon dans le premier magasin de la personne où il existe
    (`tr_recette_chercher` : le même nom, au pluriel près, l'emporte seul ; sinon tous ceux qui portent chaque mot — plusieurs :
    il les liste avec leurs numéros et ne lit aucune recette ; aucun : jamais un voisin à la place), lit sa recette, et
    MULTIPLIE les quantités sur le serveur (`tr_recette_calculer` : pièces ÷ rendement ; rendement absent ou nul = 1 pièce,
    comme au cockpit ; une sous-recette : sa quantité, puis ses matières en dessous, que l'ERP a déjà ramenées à la recette).
    Il rend les étapes de préparation (peu de recettes en ont dans l'ERP : « aucune étape », jamais inventée), les allergènes
    (ceux du produit, sinon ceux de la recette) et, au siège seulement, le coût matière (tu quand il est incomplet ou nul).
    Grammes en kilos et millilitres en litres à partir de 1 000 ; les unités sont celles de l'ERP, sans autre conversion.
  - **Par où** (`tr_recette_lire`) : trois lectures de l'ERP et rien d'autre — `/shops/{s}/products/available` (toutes les
    pages), `/shops/{s}/recipes/{r}/cost`, `/recipes/{r}` ; jamais `/recipes/flatten` (il reconstruit les index) ni la liste
    `/recipes`. Avec le jeton de l'ERP de la personne connectée (ses droits ; un franchisé ou un consultant : ses magasins du
    back office seulement ; un refus de l'ERP, 401 ou 403, est dit tel quel). Au siège, sans jeton de l'ERP ou s'il est
    refusé : le relais du cockpit `GET /verification/recettes/source?chemin=` (`consultant/src/verification.php`,
    `VF_SOURCE_CHEMINS` : les trois mêmes lectures avec le compte du panel ; les magasins : `/stores`). Jamais le compte admin
    d'`ErpApi`. Le calcul ne connaît que les formes de l'ERP : sur le socle multi-clients, seule la voie change.
  - Le responsable production le sait (version 0 de sa fiche : une ligne de `TR_FICHE_COMPETENCES`, ses sources, une règle
    « aucune quantité calculée de tête, aucune étape inventée ») ; une fiche déjà réécrite au back office garde sa version
    pour les champs réécrits (la ligne s'y ajoute par « Ce qu'il sait faire »).
  - Non vérifié depuis une session cloud : ce que l'ERP ouvre au jeton d'un franchisé ou d'un consultant sur ces trois routes.
  - Test : `php trooper/tests/recettes.php` (46 vérifications ; faux ERP et faux cockpit), et le relais dans
    `consultant/bin/tests_verification.php`.
- **Le Formateur dans les manuels et les vidéos** (04/12/2026, Sam : « il faut que l'agent Trooper formation soit dans la vidéo
  et le Manuel opératoire, pour demander comment il peut aider » ; maquette validée, puis « ouvrir aux franchisés », « ici » ;
  puis la suite validée : « 1 oui, 2 A, 3 oui ») : `src/formateur.php`, `public/trooper/api/formateur.php` ; l'écran est
  UN composant de Trooper, `public/trooper/formateur/formateur.js` et `.css` (`window.TrFormateur` : `monter(hôte)`,
  `rendre`, `actualiser`, `ouvrir`, `fermer`, `dire`, `oublier` ; un hôte chargé avant lui attend dans
  `window.TrFormateurAttente`), monté par trois écrans qui disent chacun où il est (`ou()`, une indication nettoyée par
  `tr_formateur_page`, jamais un ordre) :
  - le **catalogue des manuels** (`formation/public/formation/catalogue/catalogue.js`) : Médiathèque (`#/videos…`) et Manuel
    opératoire (`#/m/operatoire…`) ;
  - le **lecteur des vidéos du dashboard** (`panel/public/dashboard/tutos.js`, vue `lecteur`) : une colonne à droite de la
    vidéo (`.tu-scene` / `.tu-trf`, la fenêtre s'élargit), ses liens `#/videos/v/<id>` rouvrent le lecteur sans perdre la
    conversation ; la connexion est celle du catalogue (téléphone et mot de passe de l'ERP, dans la bulle) ;
  - l'**onglet Manuel › Manuel opératoire de la tablette** (`formation/public/formation/sop/tablette.js`, vue `tablette`) :
    en ligne sous la liste et sous la carte de l'étape, ouvert à droite (portrait : en bas), dans la langue de la tablette
    (FR/NL, `langue` passée au prompt). Sur la tablette partagée **c'est la tablette qui parle** (Sam, « 2 A ») : la bulle
    demande une fois le code PIN du magasin (route existante `sop/tablette/appareil/ouvrir`, l'appareil reçoit son jeton),
    l'écran envoie TOUJOURS `X-Tablette` (`aucun` sans jeton) et `tr_formateur_identite` vérifie le jeton par l'API de la
    Formation (`GET /formation/api/cockpit/formation/sop/tablette/appareil`), sans lire ses tables ; un jeton faux ou
    `aucun` ne retombe JAMAIS sur une session personnelle de l'ERP ouverte dans le même navigateur. La tablette est une
    personne de profil `tablette` (téléphone `tab:<id>`, cachée de la liste du back office). Conversation oubliée après
    10 minutes sans toucher l'écran.
  - **Qui** : une vraie connexion, toujours (`tr_formateur_identite`) — la session de Troop par l'ERP (la bulle propose le
    téléphone et le mot de passe, `api/connexion.php`, réalm « auto »), ou le cookie du siège du cockpit (le PDG). Jamais le
    « PDG sans connexion » d'avant l'ouverture : le catalogue est ouvert à tous les magasins.
  - **Combien** : son budget à lui (`formateur.budget_personne` 0,50 € par personne et par jour, `formateur.budget_tablette`
    0,50 € par tablette et par jour, `formateur.budget_reseau` 5 € par jour pour tous hors PDG, tablettes comprises ; back
    office → Budget → « Le Formateur des manuels »), compté sur ses conversations
    (type `formateur`, `tr_formateur_depense`), qui sortent des budgets de Troop (`tr_depense_personne`, `tr_depense_reseau`) ;
    le PDG reste sur son plafond du jour. Vérifié avant chaque appel (`tr_boucle`, `refus`). Le reste de Troop ne s'ouvre pas
    avec lui (budget des profils inchangé, 0 € par défaut). Il faut la fonction `formation_lire` à la personne.
  - **Comment** : son prompt (`tr_formateur_systeme` : la fiche PARTAGÉE du poste et ses leçons partagées, à qui il parle,
    bulle de 1 à 3 phrases, `[[ecran]]` pour le détail, `[[choix: …]]` pour 2 ou 3 suites, liens du catalogue seulement,
    jamais d'invention), sa conversation (une par personne et par jour, neuve à 60 000 jetons, après 2 h ou au changement de
    modèle), son modèle (`formateur.modele`, Sonnet 5.5), DEUX outils (`formation_lire` et `videos_chercher` : le registre des
    vidéos du dashboard `panel/public/dashboard/videos/videos.json` et les vidéos filmées de `/formation/mediatheque/liste`).
    Il écrit, il ne parle pas : pas de voix ElevenLabs ; le micro de la bulle est la dictée du navigateur.
  - **Ce que la Formation montre hors du siège** (`TR_FORMATION_OUVERTE`, `tr_formation_ouverte`) : pour toute personne qui
    n'est pas le PDG — dans le Formateur ET dans Troop —, `formation_lire` ne lit que le contenu des manuels (documents et
    fiches, manuel, procédures, référentiel, recherche, Médiathèque) ; examens, suivi des personnes, carte des équipes du
    réseau, tablettes, formation continue des boutiques restent au siège (refus en français). Les paramètres qui
    désignent un magasin, une personne, une équipe ou un jeton (`tr_formation_parametres`) sont retirés de la requête
    hors PDG : un chemin ouvert ne sert pas à lire l'équipe ou le suivi d'une boutique.
  - Le flux (`api/formateur.php`, SSE) n'envoie à l'écran que question, texte, statut et fin ; `GET ?q=<id>` rend une de SES
    questions au Formateur (l'écran la suit si le flux coupe). Test : `php trooper/tests/formateur.php` (63 vérifications ;
    faux Claude : branche « Tu es le Formateur », et celle du résumé d'une vidéo du lecteur). Les trois écrans, de bout en
    bout dans un navigateur : `node formation/docs/maquettes/formateur-trooper/code.cjs` (catalogue) et
    `node formation/docs/maquettes/formateur-trooper/suite/code.cjs` (lecteur du dashboard, tablette).
- **GitHub** : les jetons se collent dans la roue de Troop, ou se rangent dans `erp_cles` sous `github_token` (un ou
  plusieurs, séparés par des virgules), lus par `erpCle`.
- **La source est ici** (28/11/2026, Sam : « non, sur le serveur 185.180.206.46 », puis « take off /wsb ») : Troop ne
  tourne que sur le serveur du cockpit, à `/trooper/`. Sa première version venait de `projets/trooper/` du dépôt WSB,
  qui l'a retirée ; `src/base.php` reconnaît encore les deux maisons (`tr_cockpit()`), mais il n'y a plus qu'une copie.
- **Historique réparé à la lecture** (`tr_messages_reparer`, `src/agent.php`) : un tour coupé pendant l'exécution des
  outils laissait des `tool_use` sans `tool_result` et l'API refusait toute la suite. Test :
  `php trooper/tests/reparation_historique.php`.
- **Les outils côté serveur** (recherche web, lecture de page : l'API y fait tourner du code ; 28/11/2026, erreur
  « unexpected tool_use_id found in code_execution_tool_result blocks ») : un tour en pause (`pause_turn`) est renvoyé
  tel quel et la suite COMPLÈTE la même réponse (`tr_message_completer`) ; à la lecture, deux réponses de Troop à la
  suite sont fusionnées et les résultats serveur sans appel retirés (`tr_messages_paires_serveur`) ; après un relais
  (`fallback`), la règle de la documentation (`tr_contenu_rejouable` : paires serveur gardées, réflexion, `tool_use`
  et appels serveur sans résultat retirés avant la frontière).
