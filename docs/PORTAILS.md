# Les quatre domaines — registre de la réorganisation

## Les portails vus du siège (12/12/2026, Sam)

Sam : « on a donc Marketing · Recrutement · Formation · Pilotage », puis « rajoute un portail spécifique pour les Agents
AI ». Ce sont les portails entre lesquels le SIÈGE passe, par une liste déroulante en tête de chaque rail (« Portail ▾ ») :

| Portail | Où | Adresse (rendue par `/acces/moi` → `portails`, siège seulement) |
|---|---|---|
| Marketing | `marketing/app/` (ce dépôt) | `mar_api_url` d'`erp_cles` sans `/api` (sinon `marketingApi` de la configuration) |
| Recrutement | `recrutement/` (le CRM ; son dépôt `atelier-espace-candidat` jusqu'au 12/12/2026) | `rec_api_url` d'`erp_cles` sans `/api` |
| Formation | `formation/` (ce dépôt) | `/formation/` |
| Ouvertures | `formation/` (ce dépôt ; ajouté le 16/12/2026) | `/ouvertures/` |
| Pilotage | le cockpit (`consultant/`, `panel/`, `shared/`…) | `cockpitUrl` de la configuration |
| Agents IA | `trooper/` (le back office de Troop, 12/12/2026) | `tro_url` d'`erp_cles`, sinon `/trooper/`, + `admin/` |
| Commercial | `commercial/` (ce dépôt) | `/commercial/` |

- **Formation est un portail à part dans ce dépôt** : son code (`formation/`), ses tables (`for_`), sa page `/formation/` et
  son rail ; il garde le routeur de l'API du cockpit (`/formation/api/cockpit/…`), sa connexion (siège seulement) et sa mise
  en ligne. Le « Retour au cockpit » de son rail et l'entrée « Formation ↗ » du groupe Applications du cockpit sont
  remplacés par le sélecteur.
- **Le sélecteur** : `shared/public/assets/js/portails.js` + `css/portails.css`, copiés tels quels dans
  `formation/public/formation/` (Formation sert ses fichiers depuis son dossier) — `php shared/bin/tests_portails.php`
  vérifie les adresses (`accesPortailsDe`, `shared/src/acces.php`) et que les copies sont identiques. Le CRM a son
  équivalent React (`Portails.tsx`), au même dessin. Aussi copiés dans `trooper/public/trooper/admin/` (le back office de
  Troop, API du cockpit `../../consulant_bo/api/cockpit`) ; le Commercial les charge par son alias `/commercial/assets/`. La
  garde (`garde.js`) est copiée dans `formation/public/formation/` : `../assets/` ne mène nulle part sous `/formation/` (la page
  restait ouverte, sans sélecteur). L'application Marketing (`marketing/app/`, 12/12/2026, à la place de « Retour à l'ERP ») :
  `src/components/Portails.tsx`, copie de celui du CRM ; sa liste vient de `portails` de `GET /api/v1/marketing/session`,
  pour une session ouverte par le ticket du cockpit seulement (une connexion par l'ERP n'a pas de sélecteur).
- **Ouvertures est un portail à part depuis le 16/12/2026** (Sam : « un portail à part pour ne pas mélanger la formation
  pré-ouverture — rétro, Gantt, app, suivi, compétences — et la formation SOP, manuel opératoire »). Deux moteurs sous une
  adresse, un seul menu : la page `/ouvertures/` (`formation/public/ouvertures/`, le noyau `sf.js` et les écrans du Suivi
  franchisé et de la Formation des candidats) et l'application de Formation servie une seconde fois sous
  `/ouvertures/formation/` (mêmes fichiers, mode « ouvertures » : Formations pré-ouverture et ouverture, Guide et
  démarches, Compétences du franchisé, Guide formations et compétences, Banque de questions). Le menu est défini une fois,
  `formation/public/formation/ouvertures.js` (`MENU`, `portailDeRoute`), lu par les deux ; un écran de l'autre portail
  (un favori `/formation/#/rfcompetences/C-012`) s'ouvre à l'adresse de l'autre. `/suivi-franchise/` et
  `/formation-candidats/` (leurs pages) y renvoient, `?de=` et écran gardés ; leurs applications (`/suivi-franchise/app/`,
  `/suivi-franchise/formation/`) et leur API ne bougent pas. La matrice a une colonne Ouvertures : la route
  `/formation/suivi-franchise/…` lui appartient, et un compte Ouvertures lit les autres routes de `/formation/`. Le jour de
  la séparation, chaque compte qui avait Formation a reçu Ouvertures (une fois, réglage `ouvertures_seme`,
  `connexionOuverturesSemer`). Le compte connecté signe dans le suivi (« Nom · Ouvertures »), avant l'identité gardée du
  CRM. Spec et plan : `docs/superpowers/specs|plans/2026-12-16-portail-ouvertures*` ; maquettes
  `docs/maquettes/portail-ouvertures/`. Tests : `node formation/bin/tests_portail_ouvertures.cjs`,
  `php formation/bin/tests_sf_qui.php`, `php shared/bin/tests_connexion_routes.php`.
- Le Recrutement vit dans ce dépôt depuis le 12/12/2026 (`recrutement/`, avec l'historique de son ancien dépôt), comme une
  application à part : il garde son API, ses tables `crm_`, sa livraison (`recrutement-deploy.yml`) et ses adresses.
- Conception : `docs/superpowers/specs/2026-12-12-selecteur-portails-design.md`.

### Le rail commun et les compteurs (17/12/2026, Sam : « il faut que la structure et le rail soient les mêmes », puis « ajoute les compteurs »)

- **Un même rail pour les sept portails** : logo, liste des portails (le sélecteur ci-dessus, qui sert de titre),
  recherche là où elle existe, au plus une action, groupes, pied de compte ; 246 px, haut et pied fixes, tiroir sous
  1024 px. `shared/public/assets/js/rail.js` + `css/rail.css` font référence, copiés tels quels dans
  `formation/public/formation/` et `trooper/public/trooper/admin/` (le Commercial les charge par `/commercial/assets/`) ;
  le Marketing et le CRM ont `Rail.tsx` et sa copie de `rail.css` (`marketing/app/src/components/` et
  `src/styles/`, `recrutement/app/crm/web/src/`).
  `php shared/bin/tests_portails.php` vérifie les copies ; dessin et règles : `docs/DESIGN_SYSTEM.md` §8 ; le contenu de
  chaque rail : l'annexe de la spec.
- **Les compteurs** : chaque portail compte l'ouverture de ses écrans dans le registre du cockpit, table
  `ceo_ecran_vue` (par jour, par écran, par personne), une fois tant qu'on reste sur l'écran ; la mesure part en
  arrière-plan, son échec ne se voit pas. Clé `<portail>-<écran>` (`[A-Za-z0-9_-]`, 40 caractères au plus :
  `formation-accueil`, `marketing-social-cal`, `agents-poste-<id>`) ; les clés du **Pilotage n'ont pas de préfixe** (une
  clé sans préfixe connu est la sienne : les lignes d'avant le 17/12/2026 restent lisibles). Routes du cockpit :
  `POST /ecrans/vue` {ecran, qui} ; `POST /ecrans/rail` {portail, entrees} (le rail se déclare au plus une fois par jour :
  ses entrées, leur groupe et, pour une entrée à onglets, ses écrans ; gardé dans `ceo_app_setting` sous `rail:<portail>`,
  fusionné à la liste gardée, une entrée non redéclarée depuis 7 jours ne se montre plus) ; `GET /ecrans/vues?jours=30|90&portail=<clé>`.
  Module : `shared/src/usage_portails.php`.
- **Qui compte** : toute identité du siège connectée, quel que soit son portail (`/ecrans/vue` et `/ecrans/rail` sont
  « communs » dans la matrice) ; une identité de magasin ne compte rien. Le Pilotage, la Formation, Ouvertures et le
  Commercial appellent l'API du cockpit qu'ils appellent déjà (`rail.js`, `Rail.vue` / `Rail.declarer` ; le cockpit par
  `vueEcran`). Les autres relaient par leur API : le **Marketing** (`POST /api/v1/marketing/usage/ecran|rail`,
  `UsageController.php`) et le **CRM** (`POST /usage/ecran|rail`, `lib/usage_relais.php`) appellent le cockpit de
  serveur à serveur avec le jeton des portails (`X-Service-Token`), qui n'admet que leurs clés (`marketing-…`,
  `recrutement-…`) ; **Troop** relaie par son back office (`api/admin.php`, ops `usage_ecran` et `usage_rail`) avec le
  lien du siège (cookie signé, `tr_cockpit_api`). Les compteurs sont **réservés au siège** : l'espace boutique du
  Marketing, une session de franchisé ou le mode cadre (`?cadre=cockpit`) ne comptent pas.
- **L'écran « Usage des portails »** (Pilotage › Administration › Journal & diagnostic, `#/journal/usage`, à la place
  d'« Usage de la console ») : un portail et une période (30 / 90 jours) ; une ligne par entrée du rail déclaré, rangée
  comme le rail, ses onglets dessous ; ouvertures, personnes, dernière ouverture ; une entrée jamais ouverte en gris ;
  « Hors du rail » pour un écran ouvert par un lien. Les boutons (vu / cliqué) restent pour le Pilotage seul.
- Spec et plan : `docs/superpowers/specs|plans/2026-12-17-rail-unifie-portails*` ; maquettes `docs/maquettes/rail-unifie/`.
  Tests : `php shared/bin/tests_usage_portails.php`, `node shared/bin/tests_rail.cjs`, `node shared/bin/tests_usage_ecran.cjs`,
  `php trooper/tests/usage.php` ; l'essai des sept rails dans un navigateur : `node shared/bin/essai_rails.cjs`.

### La connexion commune (12/12/2026, Sam : « un log in général pour tous les consultants, une matrice des accès ; l'accès
par le numéro de téléphone et un SMS »)

- **Une page** `/connexion/` (volet Siège) : le mobile → un SMS (code à 6 chiffres et lien, 15 min, FIXE : « L'Atelier By :
  votre code de connexion est … ») → la session `erp_s` (24 h, cookie de l'hôte) → « Bonjour <prénom>, où allez-vous ? »
  (les seuls portails cochés ; un seul = on y va). Le lien du SMS est POSTÉ par la page (un antivirus ne le consomme pas).
- **La matrice** `/connexion/comptes/` : chaque consultant × Marketing · Recrutement · Formation · Pilotage · Agents IA ·
  Commercial, Administrateur, état (Actif · SMS envoyé · Désactivé), fiche, « Envoyer un SMS de connexion »,
  « Déconnecter partout », et l'interrupteur **« Retirer les anciennes connexions »** (grisé tant qu'aucun administrateur
  ne s'est connecté par SMS). Le dernier administrateur actif est protégé. Ouverte aussi par l'ancien mot de passe du
  siège tant que l'interrupteur est éteint. Premier administrateur : la matrice par l'ancien mot de passe, ou
  `php shared/bin/connexion_admin.php "<mobile>" "<Nom>"` (seulement s'il n'y en a aucun ; `--force` en secours).
  Secours si les SMS ne partent plus : `php shared/bin/connexion_admin.php --debloquer` rétablit les anciennes connexions.
  Depuis GitHub : action « Connexion commune — administrateur » (`etat` en lecture seule, `CREER`, `debloquer`).
- **Relecture du 12/12/2026** : le lien du SMS ne suit jamais l'en-tête Host (cockpitUrl absolue, sinon `pil_api_url`) ;
  essais comptés avant la comparaison ; freins par numéro ET adresse (un inconnu ne bloque pas un consultant), trois codes
  vivants ; réponse avant le SMS (rien sur l'existence d'un compte) ; écritures `/acces/*` en JSON seulement ; codes des
  magasins réservés au Pilotage ; fins en secondes (epoch : fuseaux PHP différents).
- **Siège seulement** : dès qu'un administrateur actif existe, les pages (`data-siege="1"`, garde.js) et routes du siège
  demandent une identité du siège (session `erp_s` ou ancien mot de passe) ; les pages et routes des magasins restent
  ouvertes (mode « ouvert » du 13/11/2026). Un consultant n'ouvre que ses portails : `/formation/*` Formation,
  `/commercial/*` `/prospection/*` `/scouting/demarchage` Commercial, le reste Pilotage (`data-portail` des pages).
- **D'un hôte à l'autre** : le menu « Portail » passe par `api/cockpit/acces/aller?vers=<portail>` — un ticket d'une
  minute (`?erp_ticket=`) pour le Recrutement et le Marketing (leurs propres sessions) ou un autre hôte ; le CRM l'échange
  (`POST /erp/ticket`). Troop lit `erp_s` lui-même (même hôte). L'application Marketing (12/12/2026) : son écran lit
  `?erp_ticket=`, le retire de l'adresse et le présente à son API (`POST /api/v1/marketing/session/ticket`), qui le passe
  au cockpit (`POST /acces/ticket`, jeton de service seul, portail `marketing` exigé) et pose sa session `mar_session`
  (jamais plus longue que la session d'origine) : les identifiants ne sont plus redemandés.
  Le cockpit y rend aussi les portails permis au compte et l'adresse de son « aller » vue du navigateur (`cockpitUrl` +
  `api/cockpit/acces/aller`) : la session du Marketing les garde (`p`, `a` du cookie signé) et chaque lien de son
  sélecteur passe par cet « aller ».
- **Sans se reconnecter d'un portail à l'autre** (18/12/2026, Sam : « sauter d'un portail à l'autre sans jamais me
  reloguer » ; audit et maquette `docs/maquettes/passage-portails/`) :
  · le cookie `erp_s` vaut pour le **domaine parent** (`erpc_domaine_cookie` : atelierby.be, donc www et crm aussi) ; sur
    une adresse IP ou localhost il reste propre à l'hôte. Un ancien cookie propre à l'hôte est retiré à l'écriture et
    les deux sont lus (`erpc_cookies`, le premier valide gagne) ; une session lue est réécrite au domaine
    (`erpc_session`, au plus toutes les 5 min) ; « se déconnecter » ferme toutes les sessions lues ;
  · l'« aller » rendu avec le ticket est ABSOLU (`connexionCockpitAbsolu` : `cockpitUrl`, sinon `pil_api_url` en https),
    jamais l'IP vue par le Marketing ; la page de connexion aussi (le `?retour=` d'un « aller » sans session y revient) ;
  · `?retour=` accepte un chemin, le même hôte, ou une adresse https d'un hôte du même domaine (`erpc_meme_domaine`,
    `connexionRetour` ; `permise()` de `connexion.js`) — jamais un autre site ni de l'http vers un autre hôte ;
  · le CRM ouvre sa session tout seul depuis `erp_s` (`GET /session`, `crm_ouvrir_depuis_erp`, la règle du ticket :
    portail `recrutement`, compte actif, rattachement par mot de passe une fois) ; sa déconnexion ferme aussi `erp_s` ;
  · le Marketing propose « Se connecter avec mon téléphone » (bordeaux) au-dessus du compte de l'ERP : `GET …/session`
    sans session rend `connexion_commune` = `pil_api_url` + `/acces/aller?vers=marketing` (null sans adresse publiée).
    Son adresse reste l'IP en http (décision de Sam, 18/12/2026) : la connexion commune s'y fait par le ticket.
- **Tables `erp_`** (communes) : `erp_comptes`, `erp_connexion_codes`, `erp_sessions`, `erp_tickets`,
  `erp_connexion_essais`, `erp_connexion_reglages`. **`shared/src/erp_connexion.php`** = COPIE IDENTIQUE dans le CRM
  (`app/crm/api/lib/erp_connexion.php`). Le SMS part par le CRM (SMSAPI, `POST …/integration/recrutement/sms-connexion`).
- Spec et plan : `docs/superpowers/specs|plans/2026-12-12-connexion-commune*` ; maquettes `docs/maquettes/connexion-commune/`.
  Tests : `php shared/bin/tests_connexion.php`, `php shared/bin/tests_connexion_routes.php`, `php trooper/tests/acces.php`.


## Décision du 19/11/2026 (elle remplace celle du 06/11, gardée plus bas pour l'historique)

Quatre domaines, un dossier et un préfixe de tables chacun, dans le dépôt `consultant_BO` :

| Domaine | Dossier | Tables | Avant |
|---|---|---|---|
| Marketing | `marketing/` | `mar_` | `mar_`, `ceo_md_*`, `ceo_fid_*`, `ceo_promo*`, `ceo_prospect` |
| Formation | `formation/` | `for_` | `ceo_sop*`, `ceo_ref_*`, `ceo_manuel_*`, `ceo_tablette_*` (le registre du 06/11 prévoyait `frm_`) |
| Pilotage (consultant) | `consultant/` | `con_` | `con_`, la plupart des `ceo_*`, `pla_`, `hdk_`, `pil_cq_*`, `pil_fil*` (prévu `pil_`) |
| Dashboard / day panel franchisé | `panel/` | `panel_` | `aia_`, `mot_`, `pil_boite_*`, `pil_tresorerie_plan`… (prévu `pil_`) |
| Partagé | `shared/` | noms conservés | `ceo_shop`, `ceo_app_setting`, `ceo_journal_entry`, `ceo_push_abonnement`, `ceo_ecran_vue`, `ceo_action_usage`, `ceo_connecteur`, `erp_cles` |

- **Le portail Commercial** (19/11/2026, demande de Sam) : dossier `commercial/`, tables `sm_`, page `/commercial/` et API
  `/commercial/api/cockpit/commercial/…` (même routeur, même déploiement). Il lit les leads (MétaDonnée) et les
  catalogues du Marketing par leurs fonctions ou leur API, jamais dans leurs tables. Maquettes :
  `docs/maquettes/portail-commercial/`. La **Prospection** y est passée le 19/11/2026 (Sam : « transvaser tout le
  /prospection/ dans le /commercial ») : page `/commercial/prospection/`, code `commercial/src/prospection.php` et
  `scouting_osm.php`, table `sm_prospect` (migration 006) ; l'ancienne adresse `/consulant_bo/prospection/` y renvoie.
- **Les investisseurs** (02/01/2027, demande de Sam) : dossier `invest/`, tables `inv_`, page `/invest/` et API
  `/invest/api/cockpit/invest/…` (même routeur, même déploiement). Pas un portail de l'équipe : il n'est pas dans le
  sélecteur ; ses visiteurs (investisseurs, candidats) ont leurs propres comptes, et seule `/invest/gestion/` demande le
  siège. Il lit les emplacements et les candidats par la route d'intégration du CRM
  (`/v1/integration/recrutement/investissements`), jamais par ses tables. Règles : `invest/CLAUDE.md`.
- **Trooper (« Troop »), l'assistant vocal du PDG** (28/11/2026, demande de Sam) : dossier `trooper/`, tables `ai_tro_` (`troop_` jusqu'au 29/11/2026, migration 007),
  page `/trooper/` et son API à côté d'elle (`trooper/public/trooper/api/`), derrière le mot de passe du siège. Relié aux
  dépôts GitHub et aux API de l'entreprise, il range ce que sait le PDG (idées, décisions, savoir-faire), audite avec des
  sous-agents et rédige le dossier de passation. Il lit la clé Claude par `erpCle` et le réglage `anthropic` du cockpit,
  n'écrit que ses tables — et la Formation (28/11/2026), par l'API du cockpit en siège, jamais dans les tables `for_`
  (suppressions sur confirmation) — et lit les mêmes données que le dashboard magasin et le back office (toute l'API du
  cockpit en lecture, sauf coffre-fort, accès, administration et routes qui lancent un travail), et lit le module Marketing
  (son API, jeton de service) et le site public Landing (`lp_api.php`). Même code que `projets/trooper/` du dépôt WSB. Détail : `trooper/README.md`.
  **Dans le cockpit** (09/12/2026, Sam : « déplacer le trooper dans consultant BO ») : le groupe **Assistant IA**, en tête
  du rail, le MONTRE sans déplacer son code — « Assistant de la marque » (`#/assistant-marque`, la page `/trooper/?cadre=cockpit` :
  la frise des postes, la scène et la saisie à gauche, sa réponse ou le poste choisi à droite), « Agents des magasins »
  (l'ancien « Assistant · agents », sorti d'Outils magasin) et « Paramètres » (`#/assistant-parametres?s=<section>` :
  `/trooper/admin/?cadre=cockpit`, ses sections en onglets du cockpit, « Moteur et clés » = `/trooper/?cadre=cockpit#reglages`).
  Les cadres et le cockpit ne se parlent que par `postMessage` ({troop: 'section' | 'hauteur' | 'aller'}), à l'origine de
  la clé `tro_url` d'erp_cles (vide : `/trooper/` de ce serveur) ; jamais par le DOM ni par l'ancre du cadre. La connexion
  reste celle de Troop (son cookie, dans le cadre). `/trooper/` garde son adresse.
- **La page du Franchisé Master** (03/12/2026, demande de Sam) : `/masterzone/`, page du domaine Pilotage
  (`consultant/public/masterzone/`, module `consultant/src/masters.php`, tables `con_master*`), son API à côté d'elle
  (`/masterzone/api/cockpit/masterzone/public`, même routeur). Lecture seule, par le lien personnel que le siège donne
  au Master (`?m=&jeton=`, HMAC du secret `mastersJeton` et du sel du Master, renouvelable), sans mot de passe, comme
  `audit/` : il n'y voit que son cheptel. Le siège la règle dans le cockpit (Franchisés Master › Zones & cheptels,
  Rémunération).
- **L'application Marketing est versée dans ce dépôt** (décision de Sam du 09/12/2026, qui remplace celle du
  21/11/2026 ci-dessous) : le dépôt `marketing` (samsam2703MFC/marketing) entre sous **`marketing/app/`**, tel quel et
  avec son historique (fusion en sous-arbre de `main`, PR 130 du dépôt marketing). Ce qui a été réorganisé à l'entrée :
  - **dossiers** : `marketing/src`, `marketing/public`, `marketing/bin` restent le marketing du cockpit (PHP sans
    framework, servi par `shared/`) ; `marketing/app/` est l'application construite (Vite, React, API PHP 8.3, API
    Social). La régie (`signage/`) n'y est pas : elle était sortie du dépôt `marketing` le même jour, à la racine
    (paragraphe suivant), et le dépôt versé ici est celui d'après sa sortie. Deux exécutions qui ne se chargent jamais ensemble : la frontière reste l'API (`mar_api_url`,
    jetons de service), aucune lecture de tables ni de fichiers de l'une par l'autre ;
  - **clés** : `erp_cles`, par un accesseur et lui seul dans chaque exécution — `shared/src/erp_cles.php` (cockpit),
    `marketing/app/api/src/Support/Keys.php` (API), `marketing/app/api/social/src/cles.php` (API Social, créé à
    l'entrée : ses requêtes étaient dans cinq fichiers). `php shared/bin/tests_cles_acces.php` le vérifie pour tout le
    dépôt. Aucune valeur n'a bougé : les lignes `mar.{module}.{nom}` restent chiffrées, les clés `commun` en clair ;
  - **tables** : `mar_`, comme avant ; les migrations du module restent les siennes
    (`marketing/app/db/migrations/`, rejouées par sa CI sur MySQL 8, préfixe contrôlé) ;
  - **CI et livraison** : ses workflows sont à la racine, préfixés `marketing-` ; les tests tournent sur une pull
    request qui touche `marketing/app/` ; la livraison suit la règle du dépôt (branche de déploiement, déclencheur
    `marketing/app/deploy.trigger`), vers les mêmes dossiers du serveur (`/var/www/html/marketing`, `/var/www/social`). Le cockpit n'emporte pas `marketing/app/` ;
  - **documents** : un seul `docs/API_STANDARD.md` (les deux copies étaient identiques). Restent en double, parce
    qu'ils ont divergé des deux côtés et se fusionnent à la main : `docs/DESIGN_SYSTEM.md` et
    `marketing/app/docs/DESIGN_SYSTEM.md`, ce registre et `marketing/app/docs/PORTAILS.md` (l'avancement détaillé du
    dépôt marketing au 09/12/2026). Ceux de la racine font référence.

  **Écarts connus du module à son entrée, non corrigés** : la régie (`signage/`) garde ses clés hors d'`erp_cles`
  (`/etc/signage/signage.env`, écrit par sa livraison depuis les secrets GitHub : comptes de la régie, compte TF Buddy,
  clé Anthropic, clés S3) — elle est en SQLite et ne lit pas la base de l'ERP pour ses réglages ; le module a son
  propre compte TF Buddy et ses propres adresses (`mar_variable`) à côté des clés communes `tfbuddy_*` ; sa livraison
  reste un second workflow (le « un seul déploiement » ne vaut que pour le cockpit) ; ses routes ne sont pas au format
  du standard (`marketing/app/docs/API_REGISTRY.md`). La bascule de la livraison : « À faire hors du code », plus bas.
- **Le signage est dans ce dépôt** (09/12/2026, demande de Sam : « transfère repo signage dans le repo consultant_BO
  sous le dossier signage ») : la régie d'affichage quitte le dépôt `marketing` (où elle était entrée le 20/11/2026)
  pour le dossier `signage/` d'ici, avec son historique. Rien ne change pour elle : Node.js, base SQLite, tables
  `mar_sig_`, service `signage`, `/var/www/signage`, adresses `/signage` et `/film`. Sa livraison est
  `.github/workflows/deploy-signage.yml` d'ici, sur la branche de déploiement ; celle du dépôt `marketing` est retirée
  dans le même mouvement, pour qu'un ancien code ne soit jamais relivré. Le module Marketing l'affiche toujours dans
  un cadre (« Marketing en magasin », `VITE_SIGNAGE_BASE`), et la régie lui demande toujours qui est connecté
  (`server/marketing-sso.js`) : les deux se parlent par HTTP, pas par le dépôt.
- **Historique — l'application Marketing dans son dépôt** (décision du 21/11/2026, remplacée le 09/12/2026) : le module Marketing autonome — campagnes,
  catalogues imprimés, Social, signage, ses migrations `0xx` (dont la 045 des tables reprises du cockpit) et son API
  (`mar_api_url` d'`erp_cles`) — vit dans le dépôt `marketing` (samsam2703MFC/marketing), qui ne sera pas versé ici :
  l'étape « 0b » du plan du 06/11 est abandonnée pour lui. Le dossier `marketing/` d'ici est le marketing du cockpit
  (newsletter, avis, Brand Guard, MétaDonnée, fidélité, promotions, visibilité Google) ; il parle au module par son API
  d'intégration (`…/v1/integration/marketing/…`). L'ancienne copie de l'API du module (`marketing/public/api/marketing/`)
  est retirée le 21/11/2026. Depuis le même jour, le cockpit n'écrit plus aucune table du module : le fonds
  (mouvements, frais récurrents, redevances) et les types de campagne passent par son API (`marketingAppel`, jeton de
  service `X-Marketing-Service`, migration 053 du module pour `is_investment`), et les écritures de campagnes, sans
  écran, sont retirées (410). Les **lectures** suivent, par lots (décision du 21/11/2026) : le grand livre du fonds,
  ses leviers, ses frais récurrents, les boutiques et les campagnes se lisent au module depuis le 21/11/2026
  (`marketing/src/fonds.php`, GET /fonds), le calendrier, les campagnes et les types (GET /marketing) et les campagnes
  du budget des campagnes aussi (`marketing/src/campagnes.php`), et la mesure des campagnes (`marketing/src/mesure.php` :
  campagnes datées, boutiques, produits de l'offre, coefficient d'objectif et levier du type, à la fiche de la campagne).
  La note de campagne aussi (`marketing/src/mkt_brief.php`, à la fiche de la campagne : type et levier, boutiques,
  cibles par levier, canaux et agences, visuel maître, formats, rétroplanning). Le hub du marketing et « Mon marketing »
  du dashboard, les campagnes des visites, les objectifs produits, l'existence d'une campagne pour ses annexes et ses
  objectifs, les KPI par levier aussi (lot 5a : liste des campagnes avec leurs boutiques, `allLevers`), et les agences
  (lot 5b, `marketing/src/mkt_agences.php` : liste, agence qui signe la note, création, modification, retrait par
  `…/agencies`, marketing#81). Le cockpit ne lit ni n'écrit plus aucune des tables propres au module (contrôle du
  21/11/2026 sur les 98 tables qui ne sont pas reprises du cockpit par la migration 045).
- **Le Recrutement n'est plus un des quatre domaines** (décision du 19/11/2026). Le scouting (`ceo_scouting_*`) et le
  module RH (`hr_dimona_*`) restent dans `pilotage-reseau/`, hors périmètre, jusqu'à la décision de la phase 4.
- **Les clés** : toujours `erp_cles` (la « erp_keys » de la réorganisation), non renommée, seule source des clés ;
  ses codes de portail (`commun`, `rec`, `mar`, `pil`, `frm`) ne changent pas, d'autres dépôts les lisent.
- **Les renommages** : 144 tables, une migration par domaine (`shared/db/migrations/002` à `005`), registre
  `shared/src/reorg_tables.php`. Détail, correspondances et risques : `REORG_PLAN.md`, `REORG_REPORT.md`.
- **Un seul déploiement** pour les quatre domaines (`shared/bin/deploy.sh`) ; aucune adresse publique n'a changé.
- **La purge** (phase 4) ne touche que des tables créées par ce dépôt, jamais celles des autres applications de la base.

---

# Historique — les quatre portails du 06/11/2026 (remplacés le 19/11/2026)

Décision du 06/11/2026 : il ne reste que **quatre portails**, chacun avec **son préfixe de tables**, tous dans
la base de l'ERP, chacun exportable seul vers l'ERP à la fin du bac à sable.

**Un seul dépôt, `consultant_BO`, quatre dossiers** (décision du 06/11/2026, remplace « quatre dépôts ») :

```
consultant_BO/
├── recrutement-developpement/   ← atelier-espace-candidat + scouting
├── marketing/                   ← marketing (Social compris, signage à venir)
├── pilotage-reseau/             ← le cockpit + pwa_consultant
├── formations/                  ← module Formation sorti du cockpit
├── docs/                        ← ce registre, le design system, le standard d'API (communs)
└── .github/workflows/           ← un déploiement par dossier, déclenché par son seul dossier
```

| Portail | Préfixe | Dossier (dépôt d'origine) | Ce qu'il absorbe |
|---|---|---|---|
| **Recrutement & développement** | `rec_` | `recrutement-developpement/` (`atelier-espace-candidat`) | CRM candidats, espace candidat, page franchise, agences, expansion, réseau, guides, newsletters du réseau, **scouting** (dépôt `scouting`, vide, archivé) |
| **Marketing** | `mar_` | `marketing/` (`marketing`) | **Social** (`mar_sa_`), les tables `mar_` du cockpit (newsletter clients, avis, contrôle des posts, campagnes), MétaDonnée, fidélité, **signage** (`sig_` → `mar_sig_`) |
| **Pilotage réseau** | `pil_` | `pilotage-reseau/` (`consultant_BO`) | cockpit CEO (`ceo_`), visites (`con_`), **PWA consultant** (`mac_`), dashboard magasin, contrôles, suivi, **planogramme** (`pla_`), **app employés et primes** (`mot_`), **assistant IA du dashboard** (`aia_`, 17/11/2026) |
| **Formations** | `frm_` | `formations/` (nouveau) | module Formation et livret des vendeuses du cockpit, manuel opératoire (`crm_mo_`) et formateurs (`crm_fmt_`) du CRM |

Restent hors des portails : l'ERP lui-même (sa copie `/production`, tables `n_` / `tfb_`, sort du cockpit
pour vivre avec l'ERP), le site public `landing` (`lp_`, **à décider**), et les dépôts sans rapport
(webshop, kitchen, msc…).

## Règles communes (ce qui rend un portail exportable)

1. **Une base** : celle de l'ERP. Un portail ne crée, ne modifie et ne supprime **que** ses tables
   `préfixe_`. Les tables de l'ERP sont en lecture ; celles d'un **autre portail ne sont jamais lues** :
   on passe par son API.
2. **Réglages et secrets** : `préfixe_variable` (réglages) ; **toutes les clés dans `erp_cles`**, la
   table des clés commune à l'ERP (décision du 7 nov. 2026 : « les clés sont dans une table commune pour
   tout l'ERP ; à part les clés, tous les portails doivent être indépendants » — elle remplace les
   `préfixe_keys` et le projet `master_variable_keys`). Une ligne par clé : `cle`, `valeur`, `secret`,
   `indice`, `portail` (`commun` = intégration partagée — Meta, e-mail, SMS, IA, Google, TF Buddy, jeton
   de service `erp_jeton_service`, adresses des API `rec_api_url` / `pil_api_url` ; sinon le portail
   propriétaire `rec` / `mar` / `pil` / `frm`), `integration`, `maj_le`, `maj_par`. Un portail chiffre au
   besoin SES lignes (Marketing : `mar.{module}.{nom}`) ; les lignes `commun` sont en clair, lues par leur
   nom. Même définition dans les quatre portails (CREATE TABLE IF NOT EXISTS). Seules tables hors préfixe :
   `erp_`. Dans l'environnement : l'accès à la base, la clé maîtresse et l'identité de développement, rien
   d'autre.
3. **Migrations** : `db/migrations/`, rejouables deux fois ; une vue n'a qu'une définition, dans un
   fichier `_vues`. Pendant une bascule de nom, une vue `ancien_nom` → `nouveau_nom` garde l'ancien
   code en vie ; elle est supprimée quand plus rien ne la lit.
4. **Connexion commune** : faite le 12/12/2026 — le téléphone et un SMS, une matrice des accès (voir « La connexion
   commune » en tête) ; jeton de service entre portails. Même rail, même design system
   (`docs/DESIGN_SYSTEM.md`).
5. **Kit d'export** : chaque dépôt a un `bin/export.sh` qui sort ses tables `préfixe_%` (structure et
   données), ses migrations et la liste des réglages et clés à reporter. Installé dans l'ERP, il
   n'a besoin d'aucun autre portail.

## Les API

- **Écrans** : `/api/v1/{app}/{portail}/{ressource}` — `app` ∈ `admin | consultant | franchise | public
  | pwa`, portail ∈ `recrutement | marketing | pilotage | formations`. Exemple :
  `/api/v1/public/recrutement/candidatures`, `/api/v1/consultant/pilotage/visites`.
- **Entre portails** : `/api/v1/integration/{portail}/{ressource}`, jeton de service (`erp_jeton_service`
  d'`erp_cles`, en-tête `X-Service-Token`). En place (7 nov. 2026) : le Cockpit accepte ce jeton sur ses
  lectures `/stores` (avec `franchise` et `cp`), `/stores/perf`, `/exploitation/pro`, `/marketing/avis`,
  `/formation/ref`…, `/fidelite/programme` (25/11/2026, lu par le Recrutement pour l'annexe 2 du Guide pré-ouverture) et publie son adresse https dans `pil_api_url` ; le Recrutement sert
  `/crm/api/v1/integration/recrutement/scouting-reseau` (positions et données d'étude des magasins, lues
  par le Cockpit) ; Social sert `…/social/integration/formulaires` ; le dashboard magasin du Cockpit relaie « Mon catalogue » au Marketing
  (`…/integration/marketing/shops/{shopId}/catalogues`, adresse `mar_api_url` d'`erp_cles`, 14 nov. 2026). Exemples :
  Pilotage lit les campagnes de Marketing ; Recrutement pousse un franchisé signé vers Pilotage ;
  Recrutement lit les chiffres des magasins chez Pilotage (déjà le cas, `GET /stores`) ; Social lit
  les avis et la réputation des boutiques chez Pilotage au lieu de `ceo_shop_review`.
- **TFBuddy (`atelierby.tfbuddy.com/api/v1`)** : **un seul client HTTP par portail** ; adresse dans
  `préfixe_variable` (`tfbuddy.baseUrl`), jeton dans `préfixe_keys`. Les appels dispersés (cockpit,
  Formation, app employés, CRM, Social) passent par ce client.
- C'est la **bascule v2** décidée explicitement : les anciens chemins restent servis pendant la
  fenêtre de dépréciation, le temps de basculer les écrans ; chaque route est notée dans
  `docs/API_REGISTRY.md` de son portail.

## Ordre de mise en place

Chaque étape est mise en ligne séparément, après accord.

1. Ce registre.
2. **Marketing** : Social versé dans le dépôt (servi à la même adresse `/marketing/social/`) ; les
   tables `mar_` du cockpit reprises par Marketing (un seul propriétaire) ; design system sur Social ;
   signage versé (`mar_sig_`, SQLite → MySQL). **Fait le 20/11/2026** pour le code et les noms : dépôt `marketing`,
   dossier `signage/`, tables `sig_` → `mar_sig_` (base SQLite de la régie et sa copie MariaDB) ; la régie reste en
   SQLite (le passage à MySQL est un autre chantier). **Depuis le 09/12/2026** ce dossier `signage/` est dans
   `consultant_BO` (mêmes tables, même service, mêmes adresses).
3. **Formations** : module extrait du cockpit, `crm_mo_` / `crm_fmt_` repris du CRM.
4. **Pilotage** : `ceo_` / `con_` / `pla_` / `mot_` / `mac_` → `pil_` (vues de bascule), PWA consultant
   versée.
5. **Recrutement** : `atelierby_db` déplacée dans la base de l'ERP sous `rec_`, scouting versé.
6. API v2 et client TFBuddy unique dans chaque portail.
7. Kits d'export, répétition d'un export sur une base vierge.

## Avancement

| Étape | État |
|---|---|
| 1. Registre | fait (ce document) |
| 2a. Social versé dans `marketing/social/` | fait — déploiement `.github/workflows/social.yml`, adresses inchangées |
| 2b. Design system sur Social | fait — `social/public/_ds/marketing.css` + styles en ligne |
| 2c. Tables `mar_` du cockpit | **définitions** reprises par la migration `045_tables_reprises_du_cockpit.sql` (23 tables, sans clé étrangère vers `ceo_shop`). **Reste** : le code du cockpit qui les lit et les écrit (voir l'écart ci-dessous) |
| 2d. Signage | fait — dans `marketing/signage/` le 20/11/2026 (tables `mar_sig_`), puis dans `signage/` de ce dépôt le 09/12/2026 ; déploiement `.github/workflows/deploy-signage.yml`, adresses inchangées |
| 0. Dépôt unique : le cockpit dans `pilotage-reseau/` | en cours |
| 0b. `marketing/`, `recrutement-developpement/`, `formations/` versés dans le dépôt | `formation/` fait le 19/11/2026 ; le Recrutement n'est plus un domaine (19/11) ; le dépôt `marketing` versé dans `marketing/app/` le 09/12/2026 (il restait séparé depuis le 21/11) — code, CI et règles faits, bascule de la livraison à faire (voir « À faire hors du code ») |
| 0c. Table commune des clés : `erp_cles` (remplace `master_variable_keys`) | fait le 7 nov. 2026 — Recrutement, Marketing (Social compris) et Pilotage y lisent et écrivent leurs clés ; plus aucune lecture croisée de tables (Scouting du Recrutement dans `crm_scouting_*`, réglages dans `crm_settings`, boutiques par l'API du Cockpit) |
| 3 à 7 | à faire |

### Écart ouvert : le cockpit écrit encore dans les tables reprises du Marketing

Depuis le 21/11/2026, le cockpit ne lit ni n'écrit plus les tables propres au module (fonds, campagnes, types,
leviers, boutiques des campagnes, agences : par son API, `marketingAppel`) ; l'ancienne copie de l'API du module
(`public/api/marketing/`) est retirée. Il lit et écrit encore des tables `mar_` reprises du cockpit : la mesure des
campagnes (`src/mesure.php` : `mar_campagne_mesure`, `…_snapshot`, `…_releve`), les objectifs
(`mar_campagne_objectif`, `mar_campagne_produit`), le contrôle des posts (`src/brand_guard.php`, `src/fbcontrole.php`),
les posts sociaux (`src/social_publication.php`, `mar_social_*`), la newsletter clients (`src/newsletter*.php`) et les
avis (`mar_avis*`). Chaque bloc passe dans le Marketing (écran +
API) ; le cockpit garde, au besoin, une lecture par `/api/v1/integration/marketing/…`. Jusque-là, le
cockpit ne crée plus ces tables : c'est la migration 045 du Marketing qui les définit.

## À faire hors du code

- Copier dans les secrets de `consultant_BO` ceux des dépôts versés (noms donnés à chaque étape, jamais les
  valeurs), puis archiver `social`, `signage`, `atelier-espace-candidat`, `scouting`, `pwa_consultant` une fois
  versés.
- **La bascule du Marketing** (dépôt `marketing` versé le 09/12/2026 dans `marketing/app/`), dans cet ordre — faite le
  09/12/2026 pour les étapes 2 à 4 (gel : marketing#133 ; première livraison d'ici : consultant_BO#580 et #582) :
  1. *Secrets et variables.* Recopier dans `consultant_BO` ceux qui sont posés dans le dépôt `marketing` (Settings →
     Secrets and variables → Actions ; les valeurs ne se lisent pas, elles se ressaisissent). Secrets :
     `MAR_DB_NAME`, `MAR_DB_USER`, `MAR_DB_PASSWORD`, `MAR_DB_HOST`, `MAR_DB_PORT` (s'ils y sont : sinon le `.env` du
     serveur reste tel quel), `MAR_WEBSHOP_API_TOKEN`, `SSH_KNOWN_HOSTS` (ceux de la régie : point « Signage »
     ci-dessous). Variables : `DEPLOY_DIR`,
     `DEPLOY_DIR_FRANCHISE`, `CONFIG_DIR`, `SSH_PORT`, `COCKPIT_PATH`, `MAR_BRAND_NAME`, `MAR_DEV_AUTH`,
     `MAR_ERP_AUTH_BASE`, `MAR_ERP_SHOPS_TABLE`, `MAR_ERP_PRODUCTS_TABLE`, `MAR_ERP_CUSTOMERS_TABLE`,
     `MAR_ERP_ROYALTY_INVOICE_TABLE`, `MAR_ERP_ROYALTY_LINE_TABLE`, `MAR_WEBSHOP_API_BASE`. L'accès SSH n'est pas à
     recopier s'il est celui du cockpit (`185.180.206.46`, `root`, `DEPLOY_SSH_PASSWORD`) : les workflows s'y replient.
     Un secret absent ne retire rien du serveur ; seule `MAR_DEV_AUTH` compte par son absence (sans `1`, l'identité
     de développement est retirée du `.env` à la livraison).
  2. *Geler le dépôt `marketing`* : plus de fusion dans son `main` (sa CI y livrerait encore, depuis un code qui ne
     suit plus). La branche `claude/wizardly-mccarthy-1ab9p4` de ce dépôt-là retire sa livraison et renvoie ici ;
     la fusionner, puis archiver le dépôt. Un travail en cours là-bas se reporte ici : `git subtree pull
     --prefix=marketing/app <dépôt marketing> <branche>` tant que `marketing/app/` n'a pas divergé, sinon à la main.
  3. *Première livraison d'ici* : une PR qui crée `marketing/app/deploy.trigger` (une ligne : date, objet), fusionnée
     dans la branche par défaut, puis l'avance rapide de la branche de déploiement.
  4. *Trooper* : repointé le 09/12/2026 (`TR_DEPOTS_VERSES`, `trooper/src/depots.php`) — `marketing` et `social` mènent à
     `marketing/app/` de ce dépôt, `signage` à `signage/` ; l'ancien dépôt n'est plus ni copié, ni fouillé, ni audité.
- Signage (09/12/2026) : sa livraison marche avec le seul `DEPLOY_SSH_PASSWORD` du cockpit, et un secret absent garde
  la valeur du serveur (`/etc/signage/signage.env`). À recopier du dépôt `marketing` vers celui-ci pour que les tests
  live d'après livraison soient complets : `SIG_ADMIN_PASSWORD` ; et, pour pouvoir changer ces valeurs depuis GitHub :
  `SIG_AGENCY_PASSWORD`, `TFBUDDY_PHONE`, `TFBUDDY_PASSWORD`, `ANTHROPIC_API_KEY`, `OVH_S3_ENDPOINT`, `OVH_S3_BUCKET`,
  `OVH_S3_ACCESS_KEY`, `OVH_S3_SECRET_KEY`, `OVH_S3_REGION`.

## Registre des tables

Inventaire du 06/11/2026, tiré des `CREATE TABLE` des sept dépôts. « = » : le nom ne change pas. Une
même table déclarée par deux dépôts apparaît deux fois : le portail cible en devient le seul
propriétaire. `ceo_app_setting` et `crm_settings` du CRM se fondent dans `rec_variable`.

### Recrutement — 122 table(s)

| Dépôt actuel | Table actuelle | Nom cible | Note |
|---|---|---|---|
| atelier-espace-candidat | `ceo_app_setting` | `rec_variable` | réglages → table _variable du portail |
| atelier-espace-candidat | `ceo_scouting_candidate` | `rec_scouting_candidate` |  |
| atelier-espace-candidat | `ceo_scouting_competitor` | `rec_scouting_competitor` |  |
| atelier-espace-candidat | `ceo_scouting_etude` | `rec_scouting_etude` |  |
| atelier-espace-candidat | `ceo_scouting_population` | `rec_scouting_population` |  |
| atelier-espace-candidat | `ceo_scouting_tile` | `rec_scouting_tile` |  |
| atelier-espace-candidat | `crm_agence_biens` | `rec_agence_biens` |  |
| atelier-espace-candidat | `crm_agence_contacts` | `rec_agence_contacts` |  |
| atelier-espace-candidat | `crm_agence_pistes` | `rec_agence_pistes` |  |
| atelier-espace-candidat | `crm_agence_recherches` | `rec_agence_recherches` |  |
| atelier-espace-candidat | `crm_agences` | `rec_agences` |  |
| atelier-espace-candidat | `crm_appointments` | `rec_appointments` |  |
| atelier-espace-candidat | `crm_audit_log` | `rec_audit_log` |  |
| atelier-espace-candidat | `crm_campaign_emplacements` | `rec_campaign_emplacements` |  |
| atelier-espace-candidat | `crm_campaigns` | `rec_campaigns` |  |
| atelier-espace-candidat | `crm_cand_photos` | `rec_cand_photos` |  |
| atelier-espace-candidat | `crm_candidate_docs` | `rec_candidate_docs` |  |
| atelier-espace-candidat | `crm_candidates` | `rec_candidates` |  |
| atelier-espace-candidat | `crm_cd_agenda_slots` | `rec_cd_agenda_slots` |  |
| atelier-espace-candidat | `crm_cd_applications` | `rec_cd_applications` |  |
| atelier-espace-candidat | `crm_cd_appointments` | `rec_cd_appointments` |  |
| atelier-espace-candidat | `crm_cd_badges` | `rec_cd_badges` |  |
| atelier-espace-candidat | `crm_cd_candidate_badges` | `rec_cd_candidate_badges` |  |
| atelier-espace-candidat | `crm_cd_candidate_steps` | `rec_cd_candidate_steps` |  |
| atelier-espace-candidat | `crm_cd_candidates` | `rec_cd_candidates` |  |
| atelier-espace-candidat | `crm_cd_documents` | `rec_cd_documents` |  |
| atelier-espace-candidat | `crm_cd_investors` | `rec_cd_investors` |  |
| atelier-espace-candidat | `crm_cd_journey_steps` | `rec_cd_journey_steps` |  |
| atelier-espace-candidat | `crm_cd_locations` | `rec_cd_locations` |  |
| atelier-espace-candidat | `crm_cd_opportunities` | `rec_cd_opportunities` |  |
| atelier-espace-candidat | `crm_cd_password_resets` | `rec_cd_password_resets` |  |
| atelier-espace-candidat | `crm_cd_video_progress` | `rec_cd_video_progress` |  |
| atelier-espace-candidat | `crm_cd_videos` | `rec_cd_videos` |  |
| atelier-espace-candidat | `crm_cdn_acces` | `rec_cdn_acces` |  |
| atelier-espace-candidat | `crm_cdn_events` | `rec_cdn_events` |  |
| atelier-espace-candidat | `crm_cdn_modele` | `rec_cdn_modele` |  |
| atelier-espace-candidat | `crm_cdn_notifs` | `rec_cdn_notifs` |  |
| atelier-espace-candidat | `crm_cdn_pieces` | `rec_cdn_pieces` |  |
| atelier-espace-candidat | `crm_cdn_pin_essais` | `rec_cdn_pin_essais` |  |
| atelier-espace-candidat | `crm_cdn_points` | `rec_cdn_points` |  |
| atelier-espace-candidat | `crm_cdn_projets` | `rec_cdn_projets` |  |
| atelier-espace-candidat | `crm_cdn_push` | `rec_cdn_push` |  |
| atelier-espace-candidat | `crm_chat_messages` | `rec_chat_messages` |  |
| atelier-espace-candidat | `crm_chat_stage_questions` | `rec_chat_stage_questions` |  |
| atelier-espace-candidat | `crm_doc_pdf` | `rec_doc_pdf` |  |
| atelier-espace-candidat | `crm_doc_template_stages` | `rec_doc_template_stages` |  |
| atelier-espace-candidat | `crm_doc_templates` | `rec_doc_templates` |  |
| atelier-espace-candidat | `crm_doc_termes` | `rec_doc_termes` |  |
| atelier-espace-candidat | `crm_doc_types` | `rec_doc_types` |  |
| atelier-espace-candidat | `crm_doc_valeurs` | `rec_doc_valeurs` |  |
| atelier-espace-candidat | `crm_doc_variables` | `rec_doc_variables` |  |
| atelier-espace-candidat | `crm_documents` | `rec_documents` |  |
| atelier-espace-candidat | `crm_erased` | `rec_erased` |  |
| atelier-espace-candidat | `crm_expansion_agences` | `rec_expansion_agences` |  |
| atelier-espace-candidat | `crm_expansions` | `rec_expansions` |  |
| atelier-espace-candidat | `crm_fl_geo_cache` | `rec_fl_geo_cache` |  |
| atelier-espace-candidat | `crm_fl_leads` | `rec_fl_leads` |  |
| atelier-espace-candidat | `crm_fl_meta_leads` | `rec_fl_meta_leads` |  |
| atelier-espace-candidat | `crm_fl_photos` | `rec_fl_photos` |  |
| atelier-espace-candidat | `crm_fl_videos` | `rec_fl_videos` |  |
| atelier-espace-candidat | `crm_followup_logs` | `rec_followup_logs` |  |
| atelier-espace-candidat | `crm_form_answers` | `rec_form_answers` |  |
| atelier-espace-candidat | `crm_form_fields` | `rec_form_fields` |  |
| atelier-espace-candidat | `crm_form_score_queue` | `rec_form_score_queue` |  |
| atelier-espace-candidat | `crm_form_tokens` | `rec_form_tokens` |  |
| atelier-espace-candidat | `crm_forms` | `rec_forms` |  |
| atelier-espace-candidat | `crm_gd_equipe` | `rec_gd_equipe` |  |
| atelier-espace-candidat | `crm_gd_rappels` | `rec_gd_rappels` |  |
| atelier-espace-candidat | `crm_gd_recyclages` | `rec_gd_recyclages` |  |
| atelier-espace-candidat | `crm_geo_cache` | `rec_geo_cache` |  |
| atelier-espace-candidat | `crm_immersion_days` | `rec_immersion_days` |  |
| atelier-espace-candidat | `crm_immersion_evals` | `rec_immersion_evals` |  |
| atelier-espace-candidat | `crm_keys` | `rec_keys` |  |
| atelier-espace-candidat | `crm_legal_docs` | `rec_legal_docs` |  |
| atelier-espace-candidat | `crm_loc` | `rec_loc` |  |
| atelier-espace-candidat | `crm_loc_files` | `rec_loc_files` |  |
| atelier-espace-candidat | `crm_loc_fournisseurs` | `rec_loc_fournisseurs` |  |
| atelier-espace-candidat | `crm_loc_overrides` | `rec_loc_overrides` |  |
| atelier-espace-candidat | `crm_loc_ref` | `rec_loc_ref` |  |
| atelier-espace-candidat | `crm_loc_ref_four_choix` | `rec_loc_ref_four_choix` |  |
| atelier-espace-candidat | `crm_loc_ref_fournisseurs` | `rec_loc_ref_fournisseurs` |  |
| atelier-espace-candidat | `crm_loc_ref_lignes` | `rec_loc_ref_lignes` |  |
| atelier-espace-candidat | `crm_loc_ref_postes` | `rec_loc_ref_postes` |  |
| atelier-espace-candidat | `crm_loc_ref_prix_m2` | `rec_loc_ref_prix_m2` |  |
| atelier-espace-candidat | `crm_login_log` | `rec_login_log` |  |
| atelier-espace-candidat | `crm_messages` | `rec_messages` |  |
| atelier-espace-candidat | `crm_meta_connexion` | `rec_meta_connexion` |  |
| atelier-espace-candidat | `crm_meta_resultat` | `rec_meta_resultat` |  |
| atelier-espace-candidat | `crm_msg_templates` | `rec_msg_templates` |  |
| atelier-espace-candidat | `crm_nl_cache` | `rec_nl_cache` |  |
| atelier-espace-candidat | `crm_nl_docs` | `rec_nl_docs` |  |
| atelier-espace-candidat | `crm_nl_editions` | `rec_nl_editions` |  |
| atelier-espace-candidat | `crm_nl_images` | `rec_nl_images` |  |
| atelier-espace-candidat | `crm_nl_interets` | `rec_nl_interets` |  |
| atelier-espace-candidat | `crm_nl_types` | `rec_nl_types` |  |
| atelier-espace-candidat | `crm_notes` | `rec_notes` |  |
| atelier-espace-candidat | `crm_opp_zone` | `rec_opp_zone` |  |
| atelier-espace-candidat | `crm_opp_zone_cp` | `rec_opp_zone_cp` |  |
| atelier-espace-candidat | `crm_password_resets` | `rec_password_resets` |  |
| atelier-espace-candidat | `crm_proj_files` | `rec_proj_files` |  |
| atelier-espace-candidat | `crm_proj_meta` | `rec_proj_meta` |  |
| atelier-espace-candidat | `crm_proj_vues` | `rec_proj_vues` |  |
| atelier-espace-candidat | `crm_push_subs` | `rec_push_subs` |  |
| atelier-espace-candidat | `crm_reminders` | `rec_reminders` |  |
| atelier-espace-candidat | `crm_reseau_clients` | `rec_reseau_clients` |  |
| atelier-espace-candidat | `crm_reseau_contact` | `rec_reseau_contact` |  |
| atelier-espace-candidat | `crm_reseau_statut` | `rec_reseau_statut` |  |
| atelier-espace-candidat | `crm_reseau_valid` | `rec_reseau_valid` |  |
| atelier-espace-candidat | `crm_settings` | `rec_variable` |  |
| atelier-espace-candidat | `crm_stage_docs` | `rec_stage_docs` |  |
| atelier-espace-candidat | `crm_stage_files` | `rec_stage_files` |  |
| atelier-espace-candidat | `crm_stage_modules` | `rec_stage_modules` |  |
| atelier-espace-candidat | `crm_stages` | `rec_stages` |  |
| atelier-espace-candidat | `crm_template_files` | `rec_template_files` |  |
| atelier-espace-candidat | `crm_translations` | `rec_translations` |  |
| atelier-espace-candidat | `crm_users` | `rec_users` |  |
| atelier-espace-candidat | `crm_zones` | `rec_zones` |  |
| consultant_BO | `ceo_scouting_candidate` | `rec_scouting_candidate` |  |
| consultant_BO | `ceo_scouting_competitor` | `rec_scouting_competitor` |  |
| consultant_BO | `ceo_scouting_etude` | `rec_scouting_etude` |  |
| consultant_BO | `ceo_scouting_population` | `rec_scouting_population` |  |
| consultant_BO | `ceo_scouting_tile` | `rec_scouting_tile` |  |

### Marketing — 218 table(s)

| Dépôt actuel | Table actuelle | Nom cible | Note |
|---|---|---|---|
| consultant_BO | `ceo_fid_regle` | `mar_fid_regle` | fidélité |
| consultant_BO | `ceo_fid_visite` | `mar_fid_visite` | fidélité |
| consultant_BO | `ceo_md_form` | `mar_md_form` | MétaDonnée (formulaires de prospects Meta) |
| consultant_BO | `ceo_md_journal` | `mar_md_journal` | MétaDonnée (formulaires de prospects Meta) |
| consultant_BO | `ceo_md_lead` | `mar_md_lead` | MétaDonnée (formulaires de prospects Meta) |
| consultant_BO | `ceo_md_shop` | `mar_md_shop` | MétaDonnée (formulaires de prospects Meta) |
| consultant_BO | `ceo_promo` | `mar_promo` | à fondre dans mar_promotion |
| consultant_BO | `ceo_promo_mecanique` | `mar_promo_mecanique` | à fondre dans mar_promotion |
| consultant_BO | `mar_agency` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_agency_ask` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_agency_campaign` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_asset_render` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_avis` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_avis_fiche` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_b2b_option` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_b2b_prospect` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_b2b_prospect_sector` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_b2b_sector` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_bg_controle` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_bg_page` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_bg_regle` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_campagne_annexe` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_campagne_annexe_type` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_campagne_mesure` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_campagne_objectif` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_campagne_objectif_produit` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_campagne_produit` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_campagne_releve` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_campagne_snapshot` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_channel` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_client_target` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_cost_kind` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_crm_lead` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_crm_lead_event` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_crm_segment` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_format` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_lead_status` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_nl_campagne` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_nl_contact` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_nl_envoi` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_nl_magasin` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_nl_segment` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_nl_source` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_nl_voucher` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_offer_item` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_offer_item_season` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_offer_template` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_offer_template_item` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_pos_answer_type` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_position` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_promotion_mechanic` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_retroplanning_default` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_retroplanning_step` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_review_platform` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_sales_channel` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_shop_revenue` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_shop_user` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_social_ecart` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_social_post` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_social_publication` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_tone` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_uniform` | = | propriétaire unique : Marketing |
| consultant_BO | `mar_voucher` | = | propriétaire unique : Marketing |
| marketing | `mar_agency` | = |  |
| marketing | `mar_agency_ask` | = |  |
| marketing | `mar_agency_campaign` | = |  |
| marketing | `mar_approval_request` | = |  |
| marketing | `mar_asset_render` | = |  |
| marketing | `mar_b2b_option` | = |  |
| marketing | `mar_b2b_prospect` | = |  |
| marketing | `mar_b2b_prospect_sector` | = |  |
| marketing | `mar_b2b_sector` | = |  |
| marketing | `mar_brand` | = |  |
| marketing | `mar_bundle` | = |  |
| marketing | `mar_bundle_item` | = |  |
| marketing | `mar_campaign` | = |  |
| marketing | `mar_campaign_agency_ask` | = |  |
| marketing | `mar_campaign_asset` | = |  |
| marketing | `mar_campaign_b2b_option` | = |  |
| marketing | `mar_campaign_b2b_sector` | = |  |
| marketing | `mar_campaign_brochure` | = |  |
| marketing | `mar_campaign_challenge_prize` | = |  |
| marketing | `mar_campaign_channel` | = |  |
| marketing | `mar_campaign_erp_voucher` | = |  |
| marketing | `mar_campaign_kit` | = |  |
| marketing | `mar_campaign_kit_link` | = |  |
| marketing | `mar_campaign_kit_shop` | = |  |
| marketing | `mar_campaign_kpi_snapshot` | = |  |
| marketing | `mar_campaign_lever_target` | = |  |
| marketing | `mar_campaign_message` | = |  |
| marketing | `mar_campaign_offer` | = |  |
| marketing | `mar_campaign_offer_item` | = |  |
| marketing | `mar_campaign_pos_question` | = |  |
| marketing | `mar_campaign_production` | = |  |
| marketing | `mar_campaign_production_shop` | = |  |
| marketing | `mar_campaign_shop` | = |  |
| marketing | `mar_campaign_shop_item_target` | = |  |
| marketing | `mar_campaign_status` | = |  |
| marketing | `mar_campaign_type` | = |  |
| marketing | `mar_campaign_uniform` | = |  |
| marketing | `mar_channel` | = |  |
| marketing | `mar_client_target` | = |  |
| marketing | `mar_consultant` | = |  |
| marketing | `mar_cost_kind` | = |  |
| marketing | `mar_crm_campaign_target` | = |  |
| marketing | `mar_crm_customer` | = |  |
| marketing | `mar_crm_customer_segment` | = |  |
| marketing | `mar_crm_lead` | = |  |
| marketing | `mar_crm_lead_event` | = |  |
| marketing | `mar_crm_segment` | = |  |
| marketing | `mar_format` | = |  |
| marketing | `mar_fund_movement` | = |  |
| marketing | `mar_fund_recurrence` | = |  |
| marketing | `mar_fund_source` | = |  |
| marketing | `mar_keys` | = |  |
| marketing | `mar_kit` | = |  |
| marketing | `mar_kit_activation` | = |  |
| marketing | `mar_kit_asset` | = |  |
| marketing | `mar_lead_status` | = |  |
| marketing | `mar_lever` | = |  |
| marketing | `mar_local_budget` | = |  |
| marketing | `mar_media` | = |  |
| marketing | `mar_media_category` | = |  |
| marketing | `mar_media_season` | = |  |
| marketing | `mar_offer_item` | = |  |
| marketing | `mar_offer_item_season` | = |  |
| marketing | `mar_offer_template` | = |  |
| marketing | `mar_offer_template_item` | = |  |
| marketing | `mar_pos_answer_type` | = |  |
| marketing | `mar_position` | = |  |
| marketing | `mar_promotion` | = |  |
| marketing | `mar_promotion_mechanic` | = |  |
| marketing | `mar_retroplanning_default` | = |  |
| marketing | `mar_retroplanning_step` | = |  |
| marketing | `mar_review` | = |  |
| marketing | `mar_review_platform` | = |  |
| marketing | `mar_review_reply` | = |  |
| marketing | `mar_review_template` | = |  |
| marketing | `mar_roi_cost` | = |  |
| marketing | `mar_royalty_rate` | = |  |
| marketing | `mar_sales_channel` | = |  |
| marketing | `mar_schema_migration` | = |  |
| marketing | `mar_shop` | = |  |
| marketing | `mar_shop_presence` | = |  |
| marketing | `mar_shop_revenue` | = |  |
| marketing | `mar_shop_support` | = |  |
| marketing | `mar_shop_user` | = |  |
| marketing | `mar_tone` | = |  |
| marketing | `mar_tracking_action` | = |  |
| marketing | `mar_uniform` | = |  |
| marketing | `mar_variable` | = |  |
| marketing | `mar_voucher` | = |  |
| marketing | `mar_voucher_channel` | = |  |
| marketing | `mar_voucher_redemption` | = |  |
| signage | `sig_aliases` | `mar_sig_aliases` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_bundles` | `mar_sig_bundles` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_campaigns` | `mar_sig_campaigns` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_dayplans` | `mar_sig_dayplans` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_dayplans_new` | `mar_sig_dayplans_new` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_element_types` | `mar_sig_element_types` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_heartbeats` | `mar_sig_heartbeats` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_ingredients` | `mar_sig_ingredients` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_langs` | `mar_sig_langs` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_lib_categories` | `mar_sig_lib_categories` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_media` | `mar_sig_media` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_module_items` | `mar_sig_module_items` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_modules` | `mar_sig_modules` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_modules_new` | `mar_sig_modules_new` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_players` | `mar_sig_players` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_playlist` | `mar_sig_playlist` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_playlist_items` | `mar_sig_playlist_items` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_playlists` | `mar_sig_playlists` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_product_categories` | `mar_sig_product_categories` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_product_moments` | `mar_sig_product_moments` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_product_prices` | `mar_sig_product_prices` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_products` | `mar_sig_products` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_promo_types` | `mar_sig_promo_types` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_publications` | `mar_sig_publications` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_screen_groups` | `mar_sig_screen_groups` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_seasons` | `mar_sig_seasons` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_sequence_items` | `mar_sig_sequence_items` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_sequences` | `mar_sig_sequences` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_sessions` | `mar_sig_sessions` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_settings` | `mar_sig_settings` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_snapshots` | `mar_sig_snapshots` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_store_unavailable` | `mar_sig_store_unavailable` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_stores` | `mar_sig_stores` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_tfb_promos` | `mar_sig_tfb_promos` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_translations` | `mar_sig_translations` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_users` | `mar_sig_users` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| signage | `sig_weekplans` | `mar_sig_weekplans` | régie d’affichage ; renommée le 20/11/2026 (SQLite + copie MariaDB) |
| social | `mar_keys` | = |  |
| social | `mar_sa_activite` | = |  |
| social | `mar_sa_api_audit` | = |  |
| social | `mar_sa_avis_scan` | = |  |
| social | `mar_sa_boost_demande` | = |  |
| social | `mar_sa_boutique` | = |  |
| social | `mar_sa_campagne` | = |  |
| social | `mar_sa_commentaire` | = |  |
| social | `mar_sa_content` | = |  |
| social | `mar_sa_conversation` | = |  |
| social | `mar_sa_formulaire` | = |  |
| social | `mar_sa_google_suivi` | = |  |
| social | `mar_sa_groupe` | = |  |
| social | `mar_sa_instagram_media` | = |  |
| social | `mar_sa_lead` | = |  |
| social | `mar_sa_message` | = |  |
| social | `mar_sa_meta_objet` | = |  |
| social | `mar_sa_modele` | = |  |
| social | `mar_sa_modele_franchise` | = |  |
| social | `mar_sa_parametre` | = |  |
| social | `mar_sa_publication` | = |  |
| social | `mar_sa_publicite` | = |  |
| social | `mar_sa_rattachement` | = |  |
| social | `mar_sa_repost` | = |  |
| social | `mar_sa_repost_cible` | = |  |
| social | `mar_sa_resultat` | = |  |
| social | `mar_variable` | = |  |

### Pilotage — 111 table(s)

`ceo_parcours` et `ceo_parcours_etape` (parcours de chaque personne) : retirées du registre le 06/11/2026 — le parcours est
supprimé et ses tables sont effacées à la mise en ligne (pilotage-reseau/docs/formation.md, « Parcours retiré »).

| Dépôt actuel | Table actuelle | Nom cible | Note |
|---|---|---|---|
| consultant_BO | `ceo_action_usage` | `pil_action_usage` |  |
| consultant_BO | `ceo_alert_rule` | `pil_alert_rule` |  |
| consultant_BO | `ceo_app_setting` | `pil_variable` | réglages → table _variable du portail |
| consultant_BO | `ceo_ca_demande` | `pil_ca_demande` |  |
| consultant_BO | `ceo_combo` | `pil_combo` |  |
| consultant_BO | `ceo_connecteur` | `pil_connecteur` |  |
| consultant_BO | `ceo_crois_cache` | `pil_crois_cache` |  |
| consultant_BO | `ceo_doc` | `pil_doc` |  |
| consultant_BO | `ceo_ecran_vue` | `pil_ecran_vue` |  |
| consultant_BO | `ceo_email_template` | `pil_email_template` |  |
| consultant_BO | `ceo_journal_entry` | `pil_journal_entry` |  |
| consultant_BO | `ceo_kpi_def` | `pil_kpi_def` |  |
| consultant_BO | `ceo_kpi_valeur` | `pil_kpi_valeur` |  |
| consultant_BO | `ceo_magasin_fiche` | `pil_magasin_fiche` |  |
| consultant_BO | `ceo_matiere_code` | `pil_matiere_code` |  |
| consultant_BO | `ceo_network_target` | `pil_network_target` |  |
| consultant_BO | `ceo_operateur_remarque` | `pil_operateur_remarque` |  |
| consultant_BO | `ceo_person` | `pil_person` |  |
| consultant_BO | `ceo_plan_action` | `pil_plan_action` |  |
| consultant_BO | `ceo_plan_engagement` | `pil_plan_engagement` |  |
| consultant_BO | `ceo_plan_revue` | `pil_plan_revue` |  |
| consultant_BO | `ceo_plan_trimestre` | `pil_plan_trimestre` |  |
| consultant_BO | `ceo_plano_photo` | `pil_plano_photo` |  |
| consultant_BO | `ceo_plano_std_emplacement` | `pil_plano_std_emplacement` |  |
| consultant_BO | `ceo_plano_std_montage` | `pil_plano_std_montage` |  |
| consultant_BO | `ceo_plano_std_photo` | `pil_plano_std_photo` |  |
| consultant_BO | `ceo_plano_std_zone` | `pil_plano_std_zone` |  |
| consultant_BO | `ceo_prod_fin` | `pil_prod_fin` |  |
| consultant_BO | `ceo_prod_product` | `pil_prod_product` |  |
| consultant_BO | `ceo_prod_revue` | `pil_prod_revue` |  |
| consultant_BO | `ceo_product` | `pil_product` |  |
| consultant_BO | `ceo_product_month_sales` | `pil_product_month_sales` |  |
| consultant_BO | `ceo_project` | `pil_project` |  |
| consultant_BO | `ceo_project_cost` | `pil_project_cost` |  |
| consultant_BO | `ceo_project_crm` | `pil_project_crm` |  |
| consultant_BO | `ceo_project_levid` | `pil_project_levid` |  |
| consultant_BO | `ceo_project_milestone` | `pil_project_milestone` |  |
| consultant_BO | `ceo_project_task` | `pil_project_task` |  |
| consultant_BO | `ceo_project_template` | `pil_project_template` |  |
| consultant_BO | `ceo_prospect` | `pil_prospect` |  |
| consultant_BO | `ceo_push_abonnement` | `pil_push_abonnement` |  |
| consultant_BO | `ceo_pwa_client` | `pil_pwa_client` |  |
| consultant_BO | `ceo_pwa_jour` | `pil_pwa_jour` |  |
| consultant_BO | `ceo_pwa_visite` | `pil_pwa_visite` |  |
| consultant_BO | `ceo_rapport` | `pil_rapport` |  |
| consultant_BO | `ceo_rapport_run` | `pil_rapport_run` |  |
| consultant_BO | `ceo_reclamation_photo` | `pil_reclamation_photo` |  |
| consultant_BO | `ceo_report_schedule` | `pil_report_schedule` |  |
| consultant_BO | `ceo_shop` | `pil_shop` |  |
| consultant_BO | `ceo_shop_budget` | `pil_shop_budget` |  |
| consultant_BO | `ceo_shop_budget_line` | `pil_shop_budget_line` |  |
| consultant_BO | `ceo_shop_budget_month` | `pil_shop_budget_month` |  |
| consultant_BO | `ceo_shop_charge_month` | `pil_shop_charge_month` |  |
| consultant_BO | `ceo_shop_day_note` | `pil_shop_day_note` |  |
| consultant_BO | `ceo_shop_month_note` | `pil_shop_month_note` |  |
| consultant_BO | `ceo_shop_month_perf` | `pil_shop_month_perf` |  |
| consultant_BO | `ceo_shop_profil_heure` | `pil_shop_profil_heure` |  |
| consultant_BO | `ceo_shop_profil_jour` | `pil_shop_profil_jour` |  |
| consultant_BO | `ceo_stock_evenement` | `pil_stock_evenement` |  |
| consultant_BO | `ceo_stock_releve` | `pil_stock_releve` |  |
| consultant_BO | `ceo_supplier` | `pil_supplier` |  |
| consultant_BO | `ceo_tablette_remarque` | `pil_tablette_remarque` |  |
| consultant_BO | `ceo_task_annotation` | `pil_task_annotation` |  |
| consultant_BO | `ceo_task_issue` | `pil_task_issue` |  |
| consultant_BO | `ceo_x` | `pil_x` |  |
| consultant_BO | `con_consultant` | `pil_con_consultant` | visites consultants |
| consultant_BO | `con_consultant_checklist` | `pil_con_consultant_checklist` | visites consultants |
| consultant_BO | `con_consultant_tache` | `pil_con_consultant_tache` | visites consultants |
| consultant_BO | `con_consultant_visit` | `pil_con_consultant_visit` | visites consultants |
| consultant_BO | `con_equipe_releve` | `pil_con_equipe_releve` | visites consultants |
| consultant_BO | `con_franchise_meteo` | `pil_con_franchise_meteo` | visites consultants |
| consultant_BO | `con_msp` | `pil_con_msp` | visites consultants |
| consultant_BO | `con_rayon_photo` | `pil_con_rayon_photo` | visites consultants |
| consultant_BO | `con_scoring_google` | `pil_con_scoring_google` | visites consultants |
| consultant_BO | `con_scoring_msp` | `pil_con_scoring_msp` | visites consultants |
| consultant_BO | `con_tache_jour` | `pil_con_tache_jour` | visites consultants |
| consultant_BO | `con_tache_jour_etat` | `pil_con_tache_jour_etat` | visites consultants |
| consultant_BO | `con_visite` | `pil_con_visite` | visites consultants |
| consultant_BO | `con_visite_action` | `pil_con_visite_action` | visites consultants |
| consultant_BO | `con_visite_action_evt` | `pil_con_visite_action_evt` | visites consultants |
| consultant_BO | `con_visite_photo` | `pil_con_visite_photo` | visites consultants |
| consultant_BO | `con_visite_point` | `pil_con_visite_point` | visites consultants |
| consultant_BO | `mac_report_share` | `pil_mac_report_share` | PWA consultant |
| consultant_BO | `mot_grand_prix` | `pil_mot_grand_prix` | primes |
| consultant_BO | `mot_profil` | `pil_mot_profil` | primes |
| consultant_BO | `pla_contenant` | `pil_pla_contenant` | planogramme |
| consultant_BO | `pla_format` | `pil_pla_format` | planogramme |
| consultant_BO | `pla_meuble` | `pil_pla_meuble` | planogramme |
| consultant_BO | `pla_montage` | `pil_pla_montage` | planogramme |
| consultant_BO | `pla_niveau` | `pil_pla_niveau` | planogramme |
| consultant_BO | `pla_note` | `pil_pla_note` | planogramme |
| consultant_BO | `pla_placement` | `pil_pla_placement` | planogramme |
| consultant_BO | `pla_slot` | `pil_pla_slot` | planogramme |
| consultant_BO | `pla_zone` | `pil_pla_zone` | planogramme |
| consultant_BO | `pil_tresorerie_plan` | = | dashboard magasin › Trésorerie, créée sous son nom cible (14/11/2026) |
| pwa_consultant | `mac_checklist_day_snapshot` | `pil_mac_checklist_day_snapshot` | PWA consultant |
| pwa_consultant | `mac_consultant_lever_action` | `pil_mac_consultant_lever_action` | PWA consultant |
| pwa_consultant | `mac_consultant_param` | `pil_mac_consultant_param` | PWA consultant |
| pwa_consultant | `mac_consultant_perf` | `pil_mac_consultant_perf` | PWA consultant |
| pwa_consultant | `mac_consultant_visit` | `pil_mac_consultant_visit` | PWA consultant |
| pwa_consultant | `mac_google_rating_snapshot` | `pil_mac_google_rating_snapshot` | PWA consultant |
| pwa_consultant | `mac_kpi_threshold` | `pil_mac_kpi_threshold` | PWA consultant |
| pwa_consultant | `mac_network_day` | `pil_mac_network_day` | PWA consultant |
| pwa_consultant | `mac_report_share` | `pil_mac_report_share` | PWA consultant |
| pwa_consultant | `mac_shop_monthly_pnl` | `pil_mac_shop_monthly_pnl` | PWA consultant |
| pwa_consultant | `mac_task_review` | `pil_mac_task_review` | PWA consultant |
| social | `ceo_app_setting` | `pil_variable` | réglages → table _variable du portail |
| social | `ceo_journal_entry` | `pil_journal_entry` | lue par Social : passer par l’API Pilotage |
| social | `ceo_shop` | `pil_shop` | lue par Social : passer par l’API Pilotage |
| social | `ceo_shop_reputation` | `pil_shop_reputation` | lue par Social : passer par l’API Pilotage |
| social | `ceo_shop_review` | `pil_shop_review` | lue par Social : passer par l’API Pilotage |

### Formations — 29 table(s)

| Dépôt actuel | Table actuelle | Nom cible | Note |
|---|---|---|---|
| atelier-espace-candidat | `crm_fmt_formateurs` | `frm_fmt_formateurs` | formateurs du nouveau franchisé |
| atelier-espace-candidat | `crm_fmt_photos` | `frm_fmt_photos` | formateurs du nouveau franchisé |
| atelier-espace-candidat | `crm_fmt_suivis` | `frm_fmt_suivis` | formateurs du nouveau franchisé |
| atelier-espace-candidat | `crm_fmt_validations` | `frm_fmt_validations` | formateurs du nouveau franchisé |
| atelier-espace-candidat | `crm_mo_acces` | `frm_mo_acces` | manuel opératoire (à fusionner avec le module Formation) |
| atelier-espace-candidat | `crm_mo_chapitres` | `frm_mo_chapitres` | manuel opératoire (à fusionner avec le module Formation) |
| atelier-espace-candidat | `crm_mo_execs` | `frm_mo_execs` | manuel opératoire (à fusionner avec le module Formation) |
| atelier-espace-candidat | `crm_mo_magasins` | `frm_mo_magasins` | manuel opératoire (à fusionner avec le module Formation) |
| atelier-espace-candidat | `crm_mo_medias` | `frm_mo_medias` | manuel opératoire (à fusionner avec le module Formation) |
| atelier-espace-candidat | `crm_mo_pin_essais` | `frm_mo_pin_essais` | manuel opératoire (à fusionner avec le module Formation) |
| atelier-espace-candidat | `crm_mo_procedures` | `frm_mo_procedures` | manuel opératoire (à fusionner avec le module Formation) |
| consultant_BO | `ceo_manuel_formation` | `frm_manuel_formation` | ancien Manuel en ligne (retiré au lot 6) : partie de chaque formation |
| consultant_BO | `ceo_manuel_procedure` | `frm_manuel_procedure` | ancien Manuel en ligne (retiré au lot 6) |
| consultant_BO | `ceo_ref_bloc` | `frm_ref_bloc` | référentiel commun : blocs du Guide des formations |
| consultant_BO | `ceo_ref_corresp` | `frm_ref_corresp` | référentiel commun : compétence C-… ↔ compétence du panel |
| consultant_BO | `ceo_ref_domaine` | `frm_ref_domaine` | référentiel commun : 8 domaines du v25 |
| consultant_BO | `ceo_ref_formation` | `frm_ref_formation` | référentiel commun : phases de chaque formation (portail du 06/11/2026) |
| consultant_BO | `ceo_ref_item` | `frm_ref_item` | référentiel commun : points des blocs (critère « réussi si ») |
| consultant_BO | `ceo_ref_po_point` | `frm_ref_po_point` | référentiel commun : points du Guide pré-ouverture |
| consultant_BO | `ceo_ref_po_section` | `frm_ref_po_section` | référentiel commun : sections du Guide pré-ouverture |
| consultant_BO | `ceo_ref_souscat` | `frm_ref_souscat` | référentiel commun : 36 sous-catégories du v25 |
| consultant_BO | `ceo_sop` | `frm_sop` | standards (SOP) du Manuel opérationnel |
| consultant_BO | `ceo_sop_personne` | `frm_sop_personne` | standards : réglages par personne (langue, postes, valideur) |
| consultant_BO | `ceo_sop_suivi` | `frm_sop_suivi` | standards : lu, quiz, vu faire par personne |
| consultant_BO | `ceo_sop_version` | `frm_sop_version` | standards : versions publiées |
| consultant_BO | `ceo_tablette_acces` | `frm_tablette_acces` | tablette du magasin : appareils ouverts par le PIN du magasin |
| consultant_BO | `ceo_tablette_essai` | `frm_tablette_essai` | tablette du magasin : essais de PIN |
| consultant_BO | `ceo_tablette_gestion_essai` | `frm_tablette_gestion_essai` | tablette du magasin : essais du code de gestion |
| consultant_BO | `ceo_tablette_magasin` | `frm_tablette_magasin` | tablette du magasin : une par magasin, PIN du magasin |

### ERP (lecture) — 8 table(s)

| Dépôt actuel | Table actuelle | Nom cible | Note |
|---|---|---|---|
| consultant_BO | `kpi` | = | table de l’ERP recréée seulement dans un test : jamais par un portail |
| consultant_BO | `of_tag` | = | table de l’ERP recréée seulement dans un test : jamais par un portail |
| consultant_BO | `position` | = | table de l’ERP recréée seulement dans un test : jamais par un portail |
| consultant_BO | `shops` | = | table de l’ERP recréée seulement dans un test : jamais par un portail |
| social | `product` | = | table de l’ERP recréée seulement dans un test : jamais par un portail |
| social | `shops` | = | table de l’ERP recréée seulement dans un test : jamais par un portail |
| social | `transaction` | = | table de l’ERP recréée seulement dans un test : jamais par un portail |
| social | `transaction_product` | = | table de l’ERP recréée seulement dans un test : jamais par un portail |

### À décider — 70 table(s)

| Dépôt actuel | Table actuelle | Nom cible | Note |
|---|---|---|---|
| landing | `lp_app_section` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_candidates` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_collaborations` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_audit` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_campaigns` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_collectibles` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_collections` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_consents` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_customer_collectibles` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_customers` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_events` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_fraud_events` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_hits` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_idempotency` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_plays` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_redemptions` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_ref_friends` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_refs` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_rewards` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_rules` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_tokens` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_transactions` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_fd_vouchers` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_footer_links` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_franchise_i18n` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_franchise_photos` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_franchise_zones` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_galette_codes` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_galette_gifts` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_galette_i18n` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_galette_mails` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_galette_order` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_galette_photos` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_galette_rois` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_galette_sections` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_hero_slides` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_highlights` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_i18n` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_legal` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_mail_log` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_mail_params` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_nav_items` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_od_faqs` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_od_form_fields` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_od_i18n` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_od_list` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_od_offers` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_od_photos` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_od_products` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_od_rollout` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_od_shops` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_od_specs` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_od_steps` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_od_testimonials` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_od_usecases` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_od_zones` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_offers` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_offers_section` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_office_lead_log` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_params` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_product_families` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_products` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_season_photos` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_seasonal_items` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_seasons` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_sections` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_seo` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_services` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_shop_info` | = | site public (landing) — hors des 4 portails pour l’instant |
| landing | `lp_shop_photos` | = | site public (landing) — hors des 4 portails pour l’instant |

### Hérité — 4 table(s)

| Dépôt actuel | Table actuelle | Nom cible | Note |
|---|---|---|---|
| social | `brand_guard_pages` | = | nom sans préfixe : à vérifier puis supprimer ou préfixer |
| social | `meta_connexion` | = | nom sans préfixe : à vérifier puis supprimer ou préfixer |
| social | `social_lead` | = | nom sans préfixe : à vérifier puis supprimer ou préfixer |
| social | `social_parametre` | = | nom sans préfixe : à vérifier puis supprimer ou préfixer |
