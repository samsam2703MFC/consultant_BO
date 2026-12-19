# CLAUDE.md — formation/ (domaine Formation · tables `for_`)

Lire d'abord le `CLAUDE.md` de la racine (règles des quatre domaines, clés, migrations).

- **Périmètre** : le Manuel du réseau (référentiel commun, guides, SOP en français et néerlandais, versions, suivi par
  personne), les postes et le référentiel v25, les tablettes des magasins (accès par PIN, code de gestion).
- **Tables** : `for_*` (`for_sop*`, `for_ref_*`, `for_manuel_*`, `for_tablette_*`, `for_mediatheque_video`, `for_equipe_ia_texte`).
- **Code** : `src/` (`formation.php`, `sop.php`, `referentiel*.php`, `tablettes.php`…), l'écran `formation/public/formation/`
  servi à `/formation/` (son API à `/formation/api/cockpit/…`), les contenus `formation/data/formation/`, les outils
  `formation/tools/formation/` (à lancer depuis `formation/`).
- **Un portail à part** (12/12/2026, Sam : « sors le module Formation en portail à part, on le laisse dans le repo ») : le
  rail commence par le sélecteur des portails (Marketing · Recrutement · Formation · Ouvertures · Pilotage · Agents IA, siège seulement),
  `portails.js` / `portails.css` de ce dossier = COPIES IDENTIQUES de `shared/public/assets/` (`php shared/bin/tests_portails.php`).
  La page de connexion dit « Portail Formation » quand on vient d'ici (« Portail Ouvertures » depuis /ouvertures/). Détail : `docs/PORTAILS.md`.
- **Le portail Ouvertures** (16/12/2026, Sam : « ne pas mélanger la formation pré-ouverture et la formation SOP ») : la
  pré-ouverture sort du portail Formation. `public/ouvertures/` servi à `/ouvertures/` (le Suivi franchisé et la Formation
  des candidats réunis : `SF_PAGE.cle = 'ouvertures'`, toutes les vues de `sf.js` y vivent) et l'application de Formation
  servie une seconde fois à `/ouvertures/formation/` (mode « ouvertures », `window.FormationPortail.mode`). Le menu commun
  ET la règle « à quel portail appartient cet écran » : `public/formation/ouvertures.js` (`MENU`, `portailDeRoute`,
  `phasesDe`) ; ne pas écrire ces entrées ailleurs. Le rail de `/formation/` n'a plus Formations, Examens théoriques ni
  Compétences. Depuis le rail commun (17/12/2026, `rail.js`, `FormationPortail.rail` de `portail.js`) ses groupes sont
  Formation · SOP du magasin · Rédaction (dont « Compétences ↔ SOP » et « Compétences produit ») · Médiathèque ·
  Documents ; les collections de vidéos n'y sont plus. `public/suivi-franchise/index.html`
  et `public/formation-candidats/index.html` ne sont plus que des renvois vers `/ouvertures/` (les applications et l'API
  de `/suivi-franchise/` restent). Garde : `data-portail-chemin="/ouvertures/=ouvertures"`. Tests :
  `node formation/bin/tests_portail_ouvertures.cjs`, `php formation/bin/tests_sf_qui.php`. Détail : `docs/PORTAILS.md`.
  L'outil de captures du suivi (`tools/suivi_franchise/captures.cjs`) vise encore les deux anciennes pages : à refaire.
- **Lu par les autres domaines** : `GET /formation/ref`, `/formation/v25`, `/formation/referentiel`,
  `/formation/procedure` (jeton de service pour les autres portails).
- **Le catalogue lu par un magasin** (05/12/2026 ; le dashboard y mène : Formations et suivi › Manuels à feuilleter) : quand
  la session est exigée, un magasin lit `GET /formation/sop/liste`, `/formation/sop/fiche/{id}`, `/formation/ref` et
  `/formation/v25` (`ACCES_FRANCHISE_LECTURE`, GET seulement) et reçoit sa vue (`foPourMagasin`, `src/sop.php`) : le
  contenu publié — ni brouillon, ni versions, ni source, ni auteur, ni progression du réseau, ni manques du référentiel.
  Une lecture de plus ouverte aux magasins passe par cette règle. Tests : `php formation/bin/tests_manuels_magasin.php`.
  Depuis le 18/12/2026, quand la connexion des magasins est exigée, la page du catalogue demande la connexion du magasin
  (garde `data-magasin="1"`) ; la tablette du poste y lit sans elle, avec le jeton de son appareil (`ACCES_CATALOGUE_TABLETTE`
  de `shared/src/acces.php`, `data-tablette="1"`).
- **Médiathèque** (23/11/2026, refaite le 26/11 : sections du rail, pages, onglets, titres, recherche) : le catalogue des
  manuels (`public/formation/catalogue/`, `#/videos`, `#/videos/<page>`) range les vidéos d'instruction du dashboard
  magasin, lues dans leur registre `panel/public/dashboard/videos/videos.json` (fichier public, à l'adresse du cockpit) :
  rien à faire ici quand une vidéo s'ajoute (`panel/src/LISEZMOI.md`).
  **Collections** (26/11/2026) : Utilisation du dashboard (ce registre), Production, Vente et comptoir, Hygiène et
  sécurité, Ouverture et fermeture. Les vidéos filmées (`src/mediatheque.php`, table `for_mediatheque_video`) s'ajoutent
  dans le portail, rail › **Médiathèque** › Gérer les vidéos (`public/formation/mediatheque.js`) : un fichier (MP4, MOV
  ou WebM, envoyé en morceaux de 4 Mo, rangé dans `public/uploads/formation/videos/`) ou un lien (YouTube, Vimeo, Google
  Drive, fichier https). Le catalogue lit `GET /formation/mediatheque/liste` (ouverte aux magasins) ; les adresses
  `#/videos/c/<collection>[/<catégorie>]` et `#/videos/v/<id>` (le lien du lecteur du dashboard).
- **Le Formateur de Trooper** (04/12/2026) : le composant de Trooper (`trooper/public/trooper/formateur/formateur.js` et
  `.css`, servi à `/trooper/formateur/`) pose le poste formateur dans le catalogue (Médiathèque et Manuel opératoire) et
  dans l'onglet Manuel › Manuel opératoire de la tablette (`public/formation/sop/tablette.js`, objet `hoteFormateur`) ; il
  parle par l'API de Trooper (`trooper/api/formateur.php`, détail dans `trooper/CLAUDE.md`). Le catalogue lui dit où l'on
  est (`window.CtCatalogue.ou()`, événement `ct:ou` à chaque page tournée, `catalogue.js`) ; la tablette lui passe
  l'article, la partie ouverte et sa langue (FR/NL). Sur la tablette, c'est l'appareil qui parle : sans jeton, la bulle
  demande une fois le code PIN du magasin (route existante `sop/tablette/appareil/ouvrir`) ; la lecture reste ouverte sans
  PIN. Rien n'est écrit dans les tables `for_` ; Trooper lit la Formation par l'API du cockpit, le contenu des manuels
  seulement, et vérifie le jeton de la tablette par `GET sop/tablette/appareil`.
- **Le manuel « L'équipe IA »** (05/12/2026, `src/equipe_ia.php`, 7e manuel du catalogue : `#/m/equipe-ia`) : une page
  générale, le tableau « Qui fait quoi », puis chaque agent (pour le magasin, puis au siège), en FR et NL. **Il n'a pas de
  texte à lui** : `GET /formation/equipe-ia` (ouverte aux magasins) assemble ce que Troop a réglé (son entrée de serveur à
  serveur, op `manuel`, gardée 10 minutes dans le dossier privé ; Troop muet : la dernière réponse lue) et les règles du
  dashboard (`panel/src/assistant_agents.php`, `offres_agent.php`). Ne rien écrire d'un agent dans `catalogue.js` : changer
  le réglage chez Troop ou la règle du dashboard, le manuel suit. Le néerlandais : une traduction par texte français —
  le semis `data/formation/equipe-ia/nl.json`, puis la table `for_equipe_ia_texte`, écrite par
  `PUT /formation/equipe-ia/textes` (siège) ; un texte sans traduction se lit en français et la réponse le nomme
  (`aTraduire`). Conception et captures : `docs/maquettes/manuel-agents-ia/LISEZMOI.md`.
- **Examens théoriques** (26/11/2026, `src/examens.php`, tables `for_exam_*`, écran `#/rfexamens` — `examens.js`) : la
  banque de questions des candidats franchisés (dix thèmes, sources suivies par empreinte), relue chaque mois
  (`bin/examens_cron.sh`, cron 06:20, une fois par mois) ; le CRM la lit (`GET /formation/examens/banque`, jeton de
  service) et fait passer l'examen dans l'application du candidat. Rien n'entre dans un examen sans validation ici.
  Contrat : `shared/docs/contrat-api.md` § Formation · Examens théoriques.
- **Suivi franchisé** (12/12/2026, de la signature du contrat à l'ouverture) : le code serveur dans
  `src/suivi_franchise/` (espace de noms `SuiviFranchise`, tables `for_sf_*`, `for_cdn_*`, `for_fmt_*`, `for_exam_*`,
  `for_gd_*` ; routes branchées par `routes.php`), la page autonome `public/suivi-franchise/` servie à `/suivi-franchise/`
  (alias Apache de `shared/bin/deploy.sh`, comme `/commercial/`) et son API à côté d'elle,
  `/suivi-franchise/api/cockpit/formation/suivi-franchise/…` (garde du siège, identité signée par le CRM `?de=` puis
  cookie `sf_qui`, rien tant que `sf.actif` ≠ '1'). JavaScript sans compilation : `sf.js` (le noyau `window.SF` : API,
  rail, routage `#vue?cle=val`, états) puis un fichier par groupe d'écrans (`ecr-*.js`, `SF.vue(…)`). Banc local :
  `formation/tools/suivi_franchise/banc.php` (sème une base de développement désignée par `COCKPIT_DB_*`, imprime
  l'adresse signée) ; captures : `node formation/tools/suivi_franchise/captures.cjs` (Playwright, chaque écran de
  `ECRANS`, page par page, PNG dans `docs/maquettes/suivi-franchise/captures/`). Tests serveur :
  `formation/bin/tests_suivi_franchise.php` (base MySQL `SF_TEST_DSN`) et `php formation/bin/sf_port_verifier.php`.
  · **Les deux applications** (plan 3, 12/12/2026) : celle du franchisé (rétro-agenda, compétences, examen ; PIN) et celle
  des formateurs (jeton `#f=` / candidat `#c=`), recopiées TELLES QUELLES du CRM dans le projet Vite
  `apps/suivi-franchise/` (sources, `package-lock.json`). Le construit est COMMITÉ dans `public/suivi-franchise/app/`,
  `public/suivi-franchise/formation/` et `public/suivi-franchise/apps-assets/` (pas de Node au déploiement) :
  `apps/suivi-franchise/construire.sh` reconstruit, `verifier.sh` refuse un construit qui ne correspond pas aux sources.
  Elles appellent `../api/app/…` et `../api/formation-app/…`, donc `/suivi-franchise/api/app/…` et
  `/suivi-franchise/api/formation-app/…` : le contrôleur de l'API (`shared/public/api/index.php`) les ramène à
  `/formation/suivi-franchise/app|formation-app/…`, les routes publiques du suivi (`sfRoutePublique`), et RIEN d'autre (une
  autre route par ces adresses = 404) ; `sf.actif` ≠ '1' ⇒ 503 `{"error":"suivi_franchise_eteint"}`, JAMAIS 401 (l'application
  efface le jeton du téléphone à la moindre 401). La même règle vaut pour l'adresse que vise le relais du CRM,
  `/api/cockpit/formation/suivi-franchise/app|formation-app/…` (comparée décodée) : jamais le contrôle de session du
  cockpit. Apache : `AliasMatch` avant
  `Alias /suivi-franchise/`, et `index.html` / `sw.js` des deux applications jamais en cache (`deploy.sh`). Le cookie du
  PIN (`cdn_app`) prend le chemin de l'adresse appelée (`/suivi-franchise/api/app/`). Deux adresses : le cockpit en
  direct (`/suivi-franchise/app/`, `/suivi-franchise/formation/`), et — au plan 4, quand `sf.actif` puis le relais du CRM
  (`sf_apps_cockpit`) s'allument (retour en arrière : dans l'ordre inverse) — les adresses du CRM (`/crm/app/`, `/crm/formation/`, `/crm/api/app/*`,
  `/crm/api/formation-app/*`), transmises au cockpit par ce relais.
  · **Routes ajoutées pour la bascule du CRM** (plan 4, 16/12/2026 ; procédure `docs/BASCULE-SUIVI-FRANCHISE.md`,
  contrat `shared/docs/contrat-api.md` § Formation · Suivi franchisé — routes d'intégration) : `GET integration/etat`
  (jeton de service, servi éteint et avant la migration, sans lire de table `for_*` : `{actif, migration, crmUrl}`, admis
  dans la liste blanche `erpRouteIntegration`) ; `POST dossiers/{id}/premier-mail` (session du siège : le premier e-mail du
  suivi, aperçu puis envoi, l'étape n'avance pas ; 409 `premier_deja` une fois parti ; seuls les dossiers reçus par le
  passage de relais — `for_sf_dossiers.recu_le` — portent la carte) ; `id` (le n° du dossier) dans `GET
  integration/dossiers/{cand}` et `consultant {nom, email, telephone}` dans `GET integration/guide/{cand}` ; `DELETE
  integration/dossiers/{cand}?nom=<nom>` (l'effacement RGPD du CRM : sans dossier pour ce candidat, les lignes rangées
  sous ce nom sont effacées et la réponse est `{ok, sansDossier: true}`, 409 `homonyme` si un dossier porte ce nom ; sans
  `?nom=`, 404 comme avant) ; `&rgpd=1` (l'effacement RGPD seulement, `sf_journal_pseudonymiser`) : dans la même
  transaction, les traces `suivi-franchise` de `ceo_journal_entry` qui portent le nom (ou un ancien nom, traces
  `dossier_renomme`) deviennent « candidat effacé », et la trace de l'effacement ne porte pas le nom — sans `rgpd`
  (remise, recommencer), le journal ne change pas ; `PUT integration/dossiers/{cand} {statut: 'arrete'|'ouvert', motif,
  par}` (« Arrêter » / « Rouvrir » une fiche passée au CRM, `sf_dossier_statut_crm`) : le dossier prend cet état comme par
  le geste du cockpit (motif, note au fil), SANS rappeler le CRM (pas de boucle) ; déjà dans cet état = `change` faux,
  arrêter un dossier abouti = 409 `abouti`, arrêt sans motif = 422.
  · **Premier allumage** (`sf.allume_le`, posé une fois par `sf_activer`) : une reprise rejouée ensuite (après un retour en
  arrière, même éteinte) n'écrase plus aucun dossier existant (étape, dates, cases, statut, désignations) — elle n'ajoute
  que les manquants (bilan `gardes`, `allume_le`), et ne remplace plus les étapes d'après la signature ni leurs annexes
  (`for_sf_etapes`, `for_sf_etape_fichiers` : bilan `etapes_gardees`, fichiers `deja`) ; le mode `etat` de `bascule.php` le dit. Pendant un retour en arrière,
  les dossiers passés n'avancent pas au CRM (procédure, point 3).
  · **La bascule, côté cockpit** (plan 4, 16/12/2026) : ni bouton ni geste à la main — le workflow « Suivi franchisé —
  bascule (cockpit) » (`.github/workflows/suivi-franchise-bascule.yml`, Run workflow, entrée `mode`) envoie
  `tools/suivi_franchise/bascule.php` au serveur sur stdin et le lance dans le cockpit déployé (`php -- <mode>`, depuis
  `/var/www/consulant_bo`). Modes : `etat` (défaut, lecture seule : `sf.actif`, migration 008, clés VAPID, bilan de la
  dernière reprise en nombres, dossiers par statut, passes quotidiennes du cockpit et rappels posés aujourd'hui) ·
  `reprise-simulation` (`sf_reprise(false)` + `sf_reprise_fichiers(false)`) · `reprise` (les mêmes en écrivant) ·
  `allumer` (`sf_activer()`, refusé — et il dit ce qui manque — sans les deux drapeaux `sf.reprise_2026_12` et
  `sf.reprise_fichiers_2026_12` ET les deux DERNIERS bilans (`…_bilan`) sans erreur : une reprise ratée ne retire pas le
  drapeau d'un succès plus ancien ; puis l'état relu) · `eteindre` (`sf.actif` = '0', puis l'état). Le script refuse de tourner hors CLI, un mode
  inconnu ne fait rien (sortie 2), un refus ou une erreur sort en 1 ; la sortie n'a que des nombres et des états (une
  erreur par son code SQLSTATE, jamais son texte, qui peut porter une valeur de ligne). Ordre et contrôles :
  `docs/BASCULE-SUIVI-FRANCHISE.md`.
- **Formation des candidats** (12/12/2026, décision du propriétaire : à part du Suivi franchisé, et pas le Portail de
  formation `/formation/` — « pour ne pas le mélanger avec la formation ») : la page `public/formation-candidats/` servie à
  `/formation-candidats/` (alias Apache à côté de celui de `/suivi-franchise/`, même API à côté d'elle, même identité :
  cookie `sf_qui`, chemin `/`). Elle n'a que son `index.html` : feuilles, logo, noyau et écrans sont ceux du Suivi
  franchisé, chargés en `../suivi-franchise/…`. Rail : Candidats en formation · Formateurs · Examens théoriques ·
  Renouvellements ; « Régler l'application » et Équipes des magasins restent au Suivi franchisé. Chaque page déclare
  `window.SF_PAGE` (son rail, ses écrans, ses liens, ses compteurs) avant `sf.js` ; un écran pointe vers un autre par
  `SF.lien(vue, params)` (`#vue?…` sur la même page, `../<page>/#vue?…` sur l'autre : le noyau sait où vit chaque vue,
  `ECRANS` de `sf.js`), jamais un chemin écrit à la main ; une vue de l'autre page ouverte ici (un ancien favori) y mène
  (`location.replace`). Des changements non enregistrés (`SF.retenir`) protègent aussi la sortie de la page (beforeunload).
- **Tests** : `php formation/bin/tests_formation.php`, `php formation/bin/tests_manuel_chiffres.php`, `php formation/bin/tests_mediatheque.php`,
  `php formation/bin/tests_manuels_magasin.php`, `php formation/bin/tests_equipe_ia.php` (il lance le vrai code de Troop sur une base neuve),
  `node formation/bin/tests_rail_formation.cjs` (le rail commun : groupes, entrée allumée, clés comptées, compte du pied).
