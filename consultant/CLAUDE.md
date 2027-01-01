# CLAUDE.md — consultant/ (domaine Pilotage consultant · tables `con_`)

Lire d'abord le `CLAUDE.md` de la racine (règles des quatre domaines, clés, migrations).

- **Périmètre** : le cockpit du siège pour piloter le réseau — visites et PWA du consultant, suivi des franchisés et
  fil du franchisé, scoring, plans de développement, audits fournisseurs, rapports, KPI, budgets et perfs des
  magasins, vérification (recettes, matières, CA), production et catalogue, assortiment, planogramme, stocks et
  invendus, centrale d'achat, benchmark, contrôles des tâches et leur assistant IA, helpdesk des franchisés,
  autocontrôle qualité des produits (tablette du magasin, grilles et résultats au siège, 24/11/2026).
- **Tables** : `con_*` (dont `con_pla_*` pour le planogramme, `con_hdk_*` pour le helpdesk, `con_aq_*` pour
  l'autocontrôle qualité). Registre historique des visites : `consultant/src/con_tables.php`.
- **Code** : `src/` (63 modules), écrans `public/` (`visites/`, `suivi/`, `controle/`, `task/`, `planogramme/`,
  `caisse/`, `audit/`, `audits/`, `autocontrole/` et les scripts du cockpit dans `assets/js/`). La SPA du cockpit et
  son routeur sont dans `shared/`.
- **Autocontrôle qualité** (`src/autocontrole.php`, grilles d'exemple `src/data/autocontrole_grilles.json`) : la
  tablette `autocontrole/?shop=` (`&produit=` ouvre un produit, `&essai=1` enregistre à part, `&role=` qui contrôle :
  équipe, manager, franchisé, consultant), le siège `autocontrole/grilles.html` (résultats, grilles par catégorie,
  publication), l'onglet Qualité de la fiche produit du cockpit (réglages par produit). Dans la visite (26/11/2026) :
  l'étape « Le contrôle qualité de 3 produits » de `visites.js` ouvre la tablette dans un cadre (`&visite=&cadre=1`) ;
  les contrôles (`con_aq_controle.visite_id`) entrent dans le rapport (`suQualite*`). Maquettes et choix :
  `formation/docs/maquettes/autocontrole-qualite/LISEZMOI.md`.
- **Crons** : `consultant/bin/rapports_cron.sh`, `consultant/bin/visites_cron.sh`, `consultant/bin/stock_cron.sh`, `consultant/bin/visites_audio_cron.sh` (toutes les 5 minutes : la transcription de l'audio des visites, puis le brouillon, puis la purge),
  `consultant/bin/helpdesk_cron.sh` (relances SMS du helpdesk), `consultant/bin/ia_controles_cron.sh` (le contrôle IA
  automatique, à :01 et :31) ; `consultant/bin/push_stock.php`.
- **Contrôle IA automatique** (28/11/2026, `src/ia_controles_auto.php`) : toutes les 30 minutes aux heures réglées
  (07:00–22:00 par défaut), les photos à contrôler sans proposition passent à l'IA (`iaProposerUne`, la même proposition
  que l'écran, gardée dans `con_cq_ia`) ; quand la file est vide, un SMS à Sam (par défaut celui des SMS au bureau du
  helpdesk). L'IA propose seulement : rien ne part au panel sans le consultant. Réglage dans la bande de l'assistant
  (Contrôle des tâches, mode assisté) ; routes `GET|PUT /ia/controles/auto`, `POST /ia/controles/auto/lancer`,
  `GET /ia/controles/cron?jeton=`. Tests : `php consultant/bin/tests_ia_controles_auto.php`.
  Une photo rendue entre deux passages passe au suivant. L'écran, lui, ne lisait la liste des tâches qu'à l'ouverture
  du cockpit : une photo lue pour une tâche encore dite « non rendue » lui fait relire la journée (05/12/2026,
  `ctrlTachesRelire` dans `shared/public/assets/js/app.js`).
- **Photos guides des tâches** (09/12/2026, Sam, `src/ia_guides.php`, table `con_cq_guide`) : dans Entraînement de l'IA,
  carte de l'assistant, « Ce que la photo doit montrer » : pour chaque sujet (un rayon, ou `tache:<nom>`), des photos,
  chacune avec ses textes, en nombre illimité (« + »). L'IA reçoit tous les textes et les 6 premières photos
  (`IA_GUIDES_ENVOYES`) avec chaque photo à noter (`ep_ia_note`, `iaGuidesRegles`) ; le volet de notation les montre
  (`guides` de `/pwa/tasks/detail`) ; pas les magasins. Les tâches du panel à photo pas encore évaluées entrent dans la
  liste des sujets. Routes `GET|POST /ia/guides`, `PUT|DELETE /ia/guides/{id}`. Maquettes :
  `docs/maquettes/photos-guides-taches/LISEZMOI.md`. Tests : `php consultant/bin/tests_ia_guides.php`.
- **Catégories et sections** (29/11/2026, `src/categories_sections.php`, écran `assets/js/categories-sections-*.js`, Produits ›
  Catégories et sections, siège seul) : la zone de production (`id_production_area`) de chaque catégorie de la marque,
  écrite dans TF Buddy (`PATCH /product-categories/{id}`) puis relue ; les catégories sans zone d'abord, par leurs ventes
  des 8 dernières semaines du réseau. Sert le planning par section de Mon équipe (phase 2). Tests :
  `php consultant/bin/tests_categories_sections.php`.
- **Complétude ERP** (29/11/2026, section du rail : Jauges de complétude, Catégories et sections, Recettes à corriger,
  Paramétrage produits ; `src/completude_erp.php`, écran `assets/js/completude-erp-*.js`) : huit jauges pondérées par les
  ventes des 8 dernières semaines (catégorie → section, produit → secteur, recette, coût complet, allergènes, marge attendue)
  et « Matières reliées aux recettes » (v2 du 29/11 : comptée en matières, les doublons possibles ; elle lit le résumé que
  l'analyse de Recettes à corriger garde, `vfRegles` › `matieres`, rien de relu), les formules (groupe « Bundle & Promotion »)
  écartées, **tout par l'API de TF Buddy** (Sam : « tout est api tf buddy »). Sous les jauges, **les marges brutes par catégorie**
  (`cplMarges`, 29/11/2026) : le poids de chaque catégorie (part du CA HT, part du volume), sa marge pondérée par le CA et par le
  volume, ce qu'il faut gagner pour la marge technique 2,85 HT (`CPL_COEF` ; `CPL_FC_CIBLE` = 100 ÷ 2,85 = 35,1 % de food cost,
  d'abord 37 %, aligné sur 2,85 le 29/11/2026 ; cette page seule, la cible du réseau reste 40 %), et par pièce le prix de vente TTC à monter ou le prix d'achat HT à baisser (`cplParPiece`,
  sur les produits sous l'objectif), le food cost de chaque magasin ; les seuls produits au coût complet. Puis **les produits,
  marge technique 2,85** (`cplProduits`, `CPL_COEF`) : prix de vente, marge technique actuelle, prix d'achat théorique (vente ÷
  2,85), actuel, différence par pièce et sur 8 semaines, filtre par catégorie ; un coût au-dessus du prix de vente sort du
  classement (« recette à vérifier »). **Tout en HT** (Sam, 29/11/2026). Tests : `php consultant/bin/tests_completude_erp.php`.
- **Franchisés Master** (03/12/2026, `src/masters.php`, écrans `assets/js/masters-*.js` et `assets/css/masters.css`, section
  du rail Franchisés Master › Zones & cheptels, Rémunération, Vue du Master, Le rôle du Master ; siège seul) : un Master a une zone de codes postaux
  (`con_master`, `con_master_cp` : un code, un Master), dessinée sur la carte du CRM (`assets/geo/`, outils cercle,
  commune, province, à la main) ; les magasins dont le code postal y est forment son cheptel. Rémunération (v2 du
  03/12/2026, Sam) : 1 % du CA HT du mois de chaque magasin (TF Buddy, groupes de catégories), et un bonus trimestriel (annuel jusqu'au
  03/12/2026) de 0,5 % du CA HT du trimestre, versé en une fois le mois suivant (avril, juillet, octobre, janvier ; `mstMoisTrimestre`), quand le scoring du trimestre (moyenne des scores de ses mois, seuil 80) et l'objectif de CA du trimestre (CA TTC
  sur budget, 100 %) sont atteints, magasin par magasin ; les champs gardent leur nom d'avant (`tauxAnnuel`, `annuel`, `annuelAcquis`). Le scoring : note Google, % de l'objectif de CA, notes des
  tâches (moyenne sur 5 de `con_tache_jour.note`, une tâche pas faite vaut 0), résultat de la visite de marque
  (`con_visite.score` du protocole, la dernière des 3 mois), 25 chacun, par paliers ; sans mesure, le critère ne compte
  pas. Hors zone Master (Zones & cheptels) : leur CA moyen par mois et, en gris, la cible (ce qu'un Master toucherait). Zones & cheptels : « Par an » = 12 mois du 1 %, puis la colonne « Bonus trimestriel théorique » (0,5 % de 3 mois, comme s'il était acquis). Magasins à ouvrir : un toggle (`con_master_magasin.compte`, CA prévu `ca_prevu`, vide : la moyenne du réseau) les compte dans la rémunération prévue du Master (Zones & cheptels), jamais dans la réelle. Glisser-déposer (Zones & cheptels) : une ligne de magasin lâchée sur un Master y fait passer son code postal et sa zone de chalandise (peints à sa couleur sur la carte), avec les magasins de ces codes ; lâchée sur Hors zone Master, ceux de son Master en sortent (`PUT /masters/magasins/{sid}/master` `{master: id|null}`, calcul `mstDeplacement`). Magasin pilote (03/12/2026, `con_master.pilote`, schéma 4) : un magasin du cheptel par Master, désigné d'un clic sur la boule devant son nom (`PUT /masters/{id}` `{pilote: sid|null}`), une boule en or sur les cartes (cockpit, page du Master) ; `GET /masters/carte` le donne au CRM. Le rôle du Master (04/12/2026, 4e onglet, `assets/js/masters-role.js`) : ce qui qualifie un Master, ses responsabilités, ce qu'il touche ; variables (ancienneté, CA HT par an de son magasin, scoring et sa durée, 5 000 € par franchisé formé) dans `mastersRole` (`GET|PUT /masters/role`), export PDF (impression du navigateur) ; la prime de formation n'est pas dans le calcul. Repris par la marque (04/12/2026, `mstRepris`) : un magasin 3 mois de suite sous 70 de scoring (sur les 12 mois) revient à la marque dès le mois suivant, son 1 % et son bonus avec, jusqu'au premier mois revenu à 80 (`repriseSeuil`, `repriseMois`, `retourSeuil` dans `mastersRole`). Scoring partagé cockpit / page du Master : `assets/js/masters-score.js`. Réglages v1 (redevance 1,5 %) ignorés ;
  actions fantômes : un magasin vaut 0,7 × son CA HT
  annuel, chaque Master touche 1 ‰ de la valeur du réseau. Tout se règle (`mastersReglages`). Zones de chalandise des
  magasins : `con_master_chalandise` (le CRM n'a pas de route pour les lire). Page du Master : `public/masterzone/`
  (`/masterzone/`, lien personnel `?m=&jeton=`, secret `mastersJeton`) ; son contenu est `assets/js/masters-page.js`, que le
  cockpit montre aussi dans Vue du Master (le Master choisi dans une liste, 03/12/2026). Maquettes et choix :
  `docs/maquettes/franchises-master/LISEZMOI.md`. Tests : `php consultant/bin/tests_masters.php`. L'assistant « Ajouter un
  Master » (03/12/2026, `POST /masters/assistant`, une transaction) : le Master, sa zone avec les magasins qu'elle prend,
  leurs zones de chalandise et les magasins à ouvrir (`con_master_magasin`, clé `p{id}`, sur la carte et pour le CRM, sans
  chiffre), le récapitulatif. Le CRM lit `GET /masters/carte` (zones, magasins ouverts et à ouvrir, chalandises) avec le
  jeton de service (`X-Service-Token`, `erpRouteIntegration`), comme `GET /visibilite` (sans la clé `connecteur`).
- **Frais fixes** (05/12/2026, `src/frais_fixes.php`, `shared/src/frais_structure.php`, écran `assets/js/frais-fixes-*.js`
  et `assets/css/frais-fixes.css`, préfixe `frf-` ; Vérification › Frais fixes, siège seul) : la marque donne la structure
  des frais (groupes avec un repère en % du CA hors TVA, postes avec leur TVA ; réglage
  `fraisStructure`, brouillon puis publiée ; « Reprendre de Halle et Sombreffe » lit leurs lignes pour le brouillon). Une
  fois publiée, le magasin ne remplit que ces postes (dashboard, Trésorerie › Frais : `panel/src/frais.php`,
  `POST /exploitation/frais/poste`, son compte TF Buddy seul, sans mention d'une correction de la marque). Les montants
  restent dans TF Buddy, et les postes y sont des **types de frais** (Sam, 05/12/2026 : pas de liste en double) :
  publier reprend le type qui porte le nom du poste, renomme celui qu'il tenait ou le crée (`ffxTypes`, `POST /costs`,
  `PATCH /costs/{id}`, compte du cockpit ; aucun type supprimé, jamais deux du même nom). Un poste = les lignes du mois
  qui portent son nom, un libellé qu'il cumule, ou son type sans nommer un autre poste (`ffNomDeLigne`, le nom d'abord).
  **Standardiser** (Sam, 05/12/2026) : un poste « cumule aussi » des libellés (`aussi`), proposés à la reprise quand ils
  ressemblent à un seul poste (`ffRessemble`), rangés à la main dans Structure (« Cumuler dans… », « retirer ») ou posés
  depuis une ligne hors structure (« Toujours », `POST /frais-fixes/cumuler`) — rien ne se cumule sans être écrit dans la
  structure ; « Réécrire les lignes dans TF Buddy » (`POST /frais-fixes/reecrire`, un magasin et un mois par appel)
  donne à chaque ligne le nom et le type de son poste, montant et date inchangés. Le siège corrige un montant (le saisi du
  franchisé reste barré au cockpit, `con_frais_fixes_corr`), rattache une ligne hors structure à un poste ou l'efface, et
  marque le mois vérifié (`con_frais_fixes_verif`) : ces écritures partent dans TF Buddy **avec le compte du cockpit**
  (Sam, 05/12/2026). La TVA ne se règle que dans la structure, la même pour tous : elle sert à lire les frais hors TVA
  face au CA hors TVA (groupes de catégories). Maquettes, choix et captures : `docs/maquettes/frais-fixes/LISEZMOI.md`.
  Tests : `php consultant/bin/tests_frais_fixes.php`.
- **Accès & usage** (18/12/2026, `src/acces_usage.php`, préfixe `acu` ; écran `assets/js/acces-usage-*.js`,
  `assets/css/acces-usage.css`, `acu-` ; Franchisés › Accès & usage, siège seul ; maquette
  `docs/maquettes/acces-dashboard-magasin`) : les minutes du dashboard par magasin et par jour (7, 30, 90 jours), la
  dernière connexion, les sessions ouvertes ; un magasin en tiroir (ses connexions, ses pages, « Fermer ses sessions ») ;
  « Données à compléter » (e-mail, téléphone, adresse, TVA, IBAN de la fiche TF Buddy, GSM des Alertes SMS : rempli ou
  non, jamais la valeur ; « pas lu » si TF Buddy ne répond pas) ; le réglage « Exiger la connexion des magasins »
  (409 tant que la connexion du siège n'est pas fermée) ; « Les applications des magasins » (18/12/2026, `applications`
  de la réponse, `ACCES_APPLICATIONS` de `shared/src/acces.php`) : chaque application et son accès quand c'est exigé
  (connexion du magasin, appareil ouvert, lien personnel). Quand c'est exigé, les liens du suivi (`/suivi/`) et de
  l'audit des fournisseurs (`/audit/`) demandent aussi la connexion du magasin du lien (détail : `shared/CLAUDE.md`). Captures au banc : `node
  docs/maquettes/acces-dashboard-magasin/capturer-code.cjs`. Tests : `php shared/bin/tests_acces_magasin_tel.php`.
- **Coût incomplet · TF Buddy** (18/12/2026, Sam : « Le résumé du jour (TF Buddy) — take from dashboard franchisé,
  retravailler tout le manquant dans le cockpit de pilotage (recette, emballage…) », puis « Fais avec reco » ; maquette et
  captures `docs/maquettes/cout-incomplet/`) : 3e onglet de Complétude ERP › Recettes à corriger (`vm-bascule`), siège
  seul. `src/cout_incomplet.php` (préfixe `cin`) lit par l'API de TF Buddy, en GET seulement (jamais `flatten`) : les
  ventes `COST_INCOMPLETE` de 30 jours (`statistics/sales/product-category-groups`), la raison de chaque produit
  (`daily-summary › cost_details`, un jour par appel, gardé 40 jours), `products/available` (`id_recipe`, `id_package`),
  `recipes/{id}/cost` (un jour) et `packages/{id}/cost`. Trois groupes : **Emballages** (une ligne par emballage, le
  tiroir : ses matières et leur prix par magasin, « Poser le prix » → fiche matière, ses produits), **Recettes** (sans
  recette, formule, vide, à configurer, emballage dans la recette, matière sans prix, pesé, supplément, portion : les
  gestes de Recettes à corriger) et **Coût gardé à la vente** (recette complète aujourd'hui : rien à faire). Quand
  `daily-summary` est refusé, la cause est **déduite** (recette et emballage lus) et c'est écrit. Routes
  `GET /verification/cout-incomplet[?rafraichir=1]` (analyse gardée 1 h) et `GET /verification/cout-incomplet/emballage?id=`.
  Écrans `assets/js/verification-cout-{vals,tpl}.js`, styles `cim-` de `verification.css`. Le dashboard ne dit plus le
  coût (`ep_caisse_resume_jour`, `panel/`). Tests : `php consultant/bin/tests_cout_incomplet.php` ; captures :
  `node docs/maquettes/cout-incomplet/capturer-code.cjs <analyse.json> <fixtures>`.
- **Checklist « Période de Fêtes »** (04/12/2026, Sam) : `bin/checklist_periode_fetes.php` crée au panel, par le moteur de
  l'assistant Tâches (`tkConstruire`) et le compte du cockpit, « 1.2.03 · Période de Fêtes » : dégustations de bûches et de
  galettes samedi et dimanche, photo des bons de commande sur le comptoir chaque jour, toutes à 11:00, obligatoires, photo
  requise ; tous les niveaux de poste sauf « 1 », « Indépandant », « Master » et « Candidat Franchisé » (`exclureNiveaux`,
  Sam, 04/12/2026 ; `--niveaux` les détache des tâches déjà créées, le champ « niveaux » de l'action en ajoute d'autres) ; contrôleurs de 2.2.02. Forme et jours repris de 1.3.02 et 1.1.02. Lancé par
  `.github/workflows/checklist-periode-fetes.yml` (essai, ECRIRE, PAUSE, NIVEAUX) ; pause automatique le 31/01 à 22:00 UTC. Tests :
  `php consultant/bin/tests_checklist_periode_fetes.php`.
- **Adapter une sous-recette** (04/12/2026, Sam) : `bin/adapter_sous_recette.php` écrit dans TF Buddy, avec le compte admin du
  cockpit, une sous-recette d'après un plan (`docs/recettes/*.json` : nom, rendement, matières, étapes, recettes de produit dont
  les étapes suivent) : `PATCH /subrecipes/{id}` complet (le contrat remplace ce qu'on n'envoie pas), puis les étapes des recettes,
  tout relu. Une matière se nomme par son numéro ou par des mots cherchés parmi les matières en grammes ; aucune ou plusieurs :
  rien n'est écrit, l'essai liste les proches et le champ « choix » (clé:numéro) tranche. Une matière absente dont la ligne porte
  un bloc « creer » (nom, matière modèle pour la catégorie et l'origine, TVA, allergènes) est créée (`POST /materials`) avec le
  prix d'achat HT donné au lancement (champ « prix », clé:prix/quantité, masqué : **jamais de prix dans le dépôt, il est public**) ;
  ce prix se pose aussi sur une matière trouvée sans prix de référence, jamais par-dessus un prix. Premier plan : la « Ganache
  Noisette » n° 632 devient l'« Enrobage Rocher-Noisette ». Créer une sous-recette (04/12/2026, « Ganache Montée »,
  `docs/recettes/ganache-montee.json`) : `sous_recette.creer.comme` (la sous-recette modèle : stockage, catégorie, marque) au
  lieu d'un numéro ; cherchée par son nom dans `GET /subrecipes`, créée seulement absente (`POST /subrecipes`) ; une recette du
  plan qui porte `quantite` la reçoit pour ce poids (`etapes: false` lui laisse ses étapes). Poser des allergènes (05/12/2026,
  lait et soja sur le Callebaut 811) : une ligne nommée par son numéro qui porte `allergenes` les reçoit en plus de ceux
  que la matière a déjà (`PATCH /materials/{id}`, liste entière ; lus et relus dans le coût de la sous-recette), jamais à la
  place. Renommer une matière (05/12/2026, la crème n° 397) : `renommer` sur une ligne nommée par son numéro, qui la
  reconnaît sous l'ancien nom (`nom`) comme sous le nouveau (`PATCH /materials/{id} {name}`, relu ; rien si une autre matière
  porte ce nom). Remplacer un prix (les prix se vérifient sur bruyerre.be, Sam, 05/12/2026) : une ligne
  marquée `remplacer_prix` donne à sa matière le prix donné, même par-dessus un prix (`PATCH
  /admin/open-material-prices/{id}`, puis au besoin `PATCH /materials/{id}` et `POST /materials/{id}/manual-price`), relu sur la
  fiche et dans le coût de chaque magasin. Lancé par `.github/workflows/adapter-sous-recette.yml` (essai, ECRIRE ; le champ
  « recettes » ne garde que certaines recettes du plan). Tests :
  `php consultant/bin/tests_adapter_sous_recette.php`.
- **Créer un produit** (11/12/2026, Sam : « Croutons au Thym », petit 100 g à 1,90 €, grand 200 g à 3,50 €, Épicerie) :
  `bin/creer_produit.php` crée dans TF Buddy, avec le compte admin du cockpit, les produits d'un plan (`docs/produits/*.json` :
  produit modèle, catégorie, magasins, champs, et pour chaque produit nom, poids, prix TTC) : `POST /products` (réglages du
  modèle, sans sa recette ; les textes de la fiche, `information_1` FR et `information_2` NL, portent la composition), puis le prix
  de chaque magasin (`PATCH /shops/{s}/products/{id}` `{portion_price, sale_enabled: 1}`, jamais `max_portion_price`), tout relu.
  Un produit du même nom n'est pas recréé ; ses textes du plan qui diffèrent (`information_1`, `information_2`, `allergene`) sont
  mis à jour (`PATCH /products/{id}`, relu). `allergene` : le texte que la tablette lit en entier (« Céréales contenant du gluten »),
  posé par le plan, jamais repris du modèle (Sam, « Poser le gluten », 11/12/2026). `POST /products` en production veut aussi
  `nutriscore`, `allergene`, `expected_margin`… (sans eux : HTTP 500 `FAILED_INSERT_PRODUCT`). Lancé par
  `.github/workflows/creer-produit.yml` (essai, ECRIRE). Tests : `php consultant/bin/tests_creer_produit.php`.
- **Composer un produit** (23/12/2026, Sam : recettes et allergènes des « Zakouskis » n° 6700300, d'après sa fiche) :
  `bin/composer_produit.php` donne à un produit existant, d'après un plan (`docs/compositions/*.json`), son texte `allergene`
  (contient et traces : TF Buddy n'a pas de champ « traces »), une matière à la pièce par composant avec ses allergènes
  (`POST /materials`, sans prix : le coût reste incomplet) et sa recette (`POST /recipes`), dont viennent les ingrédients et
  les allergènes du webshop. Les pièces par boîte se disent au lancement, jamais devinées ; sans elles, seul le texte
  s'écrit. Une recette déjà là n'est jamais remplacée. Lancé par `.github/workflows/composer-produit.yml` (essai, ECRIRE).
  Tests : `php consultant/bin/tests_composer_produit.php`.
- **Créer une promotion** (22/12/2026, Sam : plateaux de fromage, 1 pain tradition ou 1 baguette offert par 2 personnes,
  arrondi vers le haut, sans le pain noix & sésame) : `bin/creer_promotion.php` crée dans TF Buddy, avec le compte admin du
  cockpit, les promotions « achetez X, recevez Y » d'un plan (`docs/promotions/*.json`) : `POST /admin/promotions/buy-x-get-y`,
  relue par `GET …/{id}` ; une promotion du même nom n'est pas recréée, et réécrite (`PATCH`) seulement avec `--remplacer` ;
  `--magasin=` la limite à un magasin pour l'essai. Chaque produit du plan est relu sous le nom que le plan lui donne, un
  produit « exclus » ne peut pas y être offert. Arrondi par deux promotions (A par paire, B pour le plateau resté seul),
  à vérifier au premier essai : `docs/promotions/LISEZMOI.md`. Lancé par `.github/workflows/creer-promotion.yml` (essai,
  ECRIRE, magasin, REMPLACER). Tests : `php consultant/bin/tests_creer_promotion.php`.
- **Photo du webshop et médiathèque** (12/12/2026, Sam : « Canneloni ricotta epinard, à mettre online webshop et sur la
  médiathèque », « rajoute aussi les info 1 et 2 si pas visible ») : `bin/photo_webshop.php` écrit dans TF Buddy, avec le compte
  admin du cockpit, d'après un plan (`docs/produits/photos/*.json`, la photo à côté) : `information_1` / `information_2` s'ils sont
  vides (jamais par-dessus), la photo (`POST /products/{id}/webshop-image` `{photo_base64}` ; le webshop range des WebP carrés de
  1 000 px sur fond gris clair, TF Buddy recadre au centre ; une photo déjà là est gardée sans `--remplacer-photo`),
  `webshop_active` 1, puis la photo versée dans la médiathèque (`POST /admin/media-library` en multipart ; sur un 422, un second
  envoi fichier et titre seuls, réponses gardées entières pour le refus `MEDIA_INVALID`), tout relu. Lancé par
  `.github/workflows/photo-webshop.yml` (essai, ECRIRE).
- **Types de visite** (09/12/2026, lot 1, Sam ; conception `docs/superpowers/specs/2026-12-09-visites-types-controles-rapport-design.md`) :
  le réglage `visitesTypes` porte pour chaque type `mode` (`sur_place`, `visio`, `au_choix`) et `rapportAuto` (sans effet avant
  le lot 3) ; `PUT /visites/cadre` accepte `copieDe`, garde la checklist et les tâches d'un type envoyé sans elles, refuse en 422
  « Une visio est toujours annoncée : <type> » et « Type absent de l’envoi » sans rien écrire (Qui fait quoi, `PUT /suivi/regles`, le refuse aussi) ; changer le mode ou le lien d'une visite met l'invitation du consultant à jour. `con_visite` : `mode`, `visio_lien`,
  `checklist` gelée à la création (`VC_SCHEMA` 2). Le lien de visio part dans le courriel (`{visio}`), l'ICS et la page du
  franchisé ; un mode ou un lien changé après l'ordre du jour le fait repartir, à jour (Sam, 09/12/2026). Écrans : étape 2 de « Créer une visite » (mode, lien ; Inopinée grisée en visio) et onglet « Types de visite » de
  `#/franchises` (`suivi-vals.js`, `suivi-tpl.js`). Maquettes : `docs/maquettes/types-visite/`. Banc :
  `php consultant/bin/tests_visites_types.php`.
- **Formulaires de visite dans TF Buddy** (10/12/2026, lot 2, Sam ; plan `docs/superpowers/plans/2026-12-10-visites-lot2-formulaires-tfbuddy.md`) :
  le contrôle d'un type de visite est une tâche TF Buddy (« Visites › Visites › <module> », sans fréquence), la checklist du type
  est « Visite · <nom du type> » ; le cockpit n'écrit que par le compte de `PanelApi` (`PanelApi::utiliser`). Module
  `consultant/src/visites_tfb.php` (préfixe `vt`), table `con_controle` (référence, module, photo, réponse, score, poids par tâche ;
  la sous-catégorie TF Buddy ne se garde que sous un nom que TF Buddy a, réglage `visitesTfbModules`). Routes (siège seul) :
  `PUT /visites/types/{code}/formulaire` (424 quand TF Buddy refuse ou n'a pas l'ordre demandé), `GET /visites/controles`,
  `GET /visites/taches-tfb`, `PUT /visites/controles/{tache}`, `POST /visites/controles`. Une tâche du magasin n'est jamais
  modifiée (seuls les réglages du cockpit s'écrivent). Un point `aucune` (« sans réponse ») ne compte ni au score ni aux écarts ;
  la Régulière, quand elle a un formulaire, ne s'écrit plus par `PUT /visites/reglages` (422). Photos à envoyer avant une visio :
  `suPhotosAvantVisio`, `POST /suivi/franchise/photo-visio`, `{photos}` dans l'ordre du jour. Écrans : onglets « Types de
  visite » et « Contrôles » (`suivi-vals.js`, `suivi-tpl.js`). Banc : `php consultant/bin/tests_visites_tfb.php`. Porte :
  `consultant/bin/visites_tfb_test.php` (`visites-tfb-test.yml`, environnement de test de TF Buddy, rien en production) ; `compte=consultant` s'y connecte avec le compte consultant du cockpit, et lit la liste des employés du magasin, refusée au consultant, avec le compte admin du cockpit, en lecture seule (Sam, 10/12/2026) ; conclu « invisible »
  le 10/12/2026 à 19:22 UTC (écritures ouvertes). Tant qu'elle n'a pas conclu « invisible » (sa sortie 0 pose le réglage `visitesTfbOuvert`), toute
  écriture dans TF Buddy est refusée en 409 (`vtEcrituresOuvertes`, routes et `vtEcrire`), `--appliquer` du passage aussi (sortie 2).
  Passage des 8 types : `consultant/bin/visites_types_tfb.php` (`visites-types-tfb.yml`, `essai` | `ECRIRE`), après la porte ; fait le
  10/12/2026 (19:55 UTC : 6 checklists « Visite · … », 81 tâches de visite ; section, catégorie, sous-catégorie et tâche partent avec une
  description, sans elle TF Buddy rend 201 et `inserted_id` 0 sans rien garder) ;
  les 5 conflits relevés (références materiel, tenues, prix, obligatoires d'Ouverture ; module msp) sont tranchés par Sam
  (10/12/2026, `VTT_RESOLUTIONS`) : Ouverture a ses références `*_ouverture`, « Client mystère » son module `mystere` (néerlandais
  « Mysterieklant ») ; `ECRIRE` refuse toujours (sortie 2) tant qu'un autre conflit reste. Maquettes et captures réelles : `docs/maquettes/types-visite/lot2/`. L'assistant des types (10/12/2026, Sam ; conception `docs/superpowers/specs/2026-12-10-visites-assistant-types-design.md`) : « + Nouveau type » et « Assistant du type » construisent un type en 4 étapes (le type, partir de rien, d'un type ou de checklists TF Buddy lues par `GET /visites/checklists-tfb` et `GET /visites/checklists-tfb/{id}/taches`, les contrôles, vérifier et écrire par `PUT /visites/cadre` puis `PUT /visites/types/{code}/formulaire` et les réglages changés ; porte fermée : l'étape 4 n'écrit rien, bouton grisé, d'après `ecrituresOuvertes` de `GET /visites/controles`), et « + Checklist TF Buddy » en reprend une dans le type ouvert ; écrans `assets/js/suivi-assistant.js` et `suivi-assistant-tpl.js`, captures et vérifications `docs/maquettes/types-visite/assistant/reel.js`. Le visuel de l'ajout (17/12/2026, `docs/maquettes/checklists-visuel/LISEZMOI.md`) : une barre « Contrôles » (+ Tâche, + Checklist TF Buddy, + Module) au-dessus de la liste, l'ajout ouvert dessous, un seul module par checklist reprise, des modules repliables avec « + ici ». Les questions écrites (17/12/2026, Sam, `src/visites_questions_ia.php`, `docs/maquettes/types-visite/questions/LISEZMOI.md`) : 4e source de l'étape 2, « De questions écrites » — une question par ligne, mise en forme par Claude (`POST /visites/questions-ia` mode `forme`, siège seul, rien d'écrit ; 503 sans clé Anthropic : l'écran fait alors la mise en forme simple, sans IA) ou proposée (mode `proposer`) ; les questions gardées deviennent des tâches de visite à créer, écrites à l'étape 4. Tests : `php consultant/bin/tests_visites_questions_ia.php`, `node consultant/docs/maquettes/types-visite/questions/reel.js`. Retirer (18/12/2026, `docs/maquettes/types-visite/retirer-helpdesk/`) : × par ligne, « Retirer le module », « Tout retirer », « Tout remettre » ; une tâche retirée sort de la checklist « Visite · … » à l'enregistrement et reste dans TF Buddy ; un type sans contrôle ne s'enregistre pas (422 au serveur, bouton grisé). Le réglage « Formulaire du helpdesk » du type (`formulaireHelpdesk`, oui par défaut) ouvre ou non le formulaire de la page du lien d'une visio. Changer le module d'une tâche de visite la déplace dans sa sous-catégorie TF Buddy (`vtPatchTache` avec `sousCategorie`, depuis `PUT /visites/controles/{tache}` et `PUT /visites/types/{code}/formulaire` ; refus : 424, le module du cockpit ne change pas) ; une tâche du magasin, jamais.
- **Réunion opérationnelle visio** (18/12/2026, Sam : « Point consultant / franchisé en visio », 10 questions, la checklist
  principale de la réunion hebdomadaire de 45 min ; maquette `docs/maquettes/reunion-visio/`) : 9e type livré,
  `reunion_visio` (`vcTypeReunionVisio`), visio, 45 min, annoncée, formulaire du helpdesk à Oui, sans rapport automatique ;
  4 modules (`rv_*`), 10 questions en texte libre (hors score, FR et NL), 6 tâches. Le cadre compte aussi par semaine
  (`VC_PAR`, attendu du mois = nb × ses lundis) ; le type pose d'office « 1 / sem. » dans chaque magasin (`cadreDefaut`,
  `vcCadreParDefaut`, lignes `defaut`) tant que le cadre réglé ne le nomme pas ; la visite due ne compte pas les types en
  visio. Dans TF Buddy : l'action « visites-types-tfb » (essai, ECRIRE). Banc : `php consultant/bin/tests_visites_types.php`.
  Reprise dans un autre type (18/12/2026, Sam : « je load une checklist et les tâches qui vont avec ») : « + Checklist TF Buddy »
  trouve aussi les checklists « Visite · … » ; une tâche de visite y garde son module (`module` / `moduleNom` de
  `GET /visites/checklists-tfb/{id}/taches`), sans « Dans le module » quand toutes ont le leur : rien ne se déplace dans TF
  Buddy. Geste et captures : `node consultant/docs/maquettes/reunion-visio/capturer-checklist.cjs`.
- **Visites 100 % TF Buddy, lot A** (18/12/2026, Sam : « je ne veux que du 100 % TF Buddy », puis « Coder le lot A » ; la
  liste des manques et le détail : `docs/visites-100-tfbuddy.md`) : le nom, le néerlandais et le module d'un contrôle sont lus
  dans TF Buddy (`vtControleSelonTfb`) ; une visio est une réunion TF Buddy et ses sujets cochés y sont rattachés, une visite
  terminée laisse ses points OK / écart en `task-reviews` au cron des visites (`src/visites_tfb_sync.php`, préfixe `vsy` ;
  `con_visite.tfb_reunion_id`, `tfb_sync`, `tfb_revues_dues` ; réglage `visitesTfbSynchro` ; jamais bloquant, porte
  `vtEcrituresOuvertes`) ; le planning et les commandes de la visite par l'API (`visites_equipe.php`, `viOutilApi`). Bancs :
  `php consultant/bin/tests_visites_tfb_sync.php`, `tests_visites_tfb.php`, `tests_suivi.php`.
- **Rapport automatique** (10/12/2026, lot 3, Sam ; conception `docs/superpowers/specs/2026-12-09-visites-types-controles-rapport-design.md`) :
  pour un type de visite à `rapportAuto` (figé dans la visite à la création, colonne `con_visite.rapport_auto`, avec
  `enreg_accord_le` / `enreg_accord_par`, `VC_SCHEMA` 3), la visite est enregistrée avec l'accord du franchisé, transcrite, et
  l'IA propose un brouillon du rapport que le bureau relit. Module `consultant/src/visites_audio.php` (préfixe `va`), table
  `con_visite_transcription` (tranches, segments, voix, brouillon, échecs) ; `shared/src/elevenlabs.php` (classe `ElevenLabs`,
  Scribe v2, envoi en flux ; clé `elevenlabs_api_key` par `erpCle()`, le brouillon par la clé `anthropic_api_key`, aucune variable
  d'environnement). Routes (siège et consultant) : `POST /visites/{id}/accord`, `POST /visites/{id}/audio?segment=&index=`
  (tranche en corps brut, rejouée : 200 sans réécrire), `POST /visites/{id}/audio/fin`, `POST /visites/{id}/audio/fichier?depot=&index=&total=`
  (le fichier déposé, découpé par l'écran en morceaux de 5 Mo en corps brut, segment `f1` ; à transcrire quand tous sont là ; un second dépôt qui commence remplace le premier, dont les morceaux suivants sont refusés en 409 `remplace`, 11/12/2026),
  `GET /visites/audio/cron?jeton=` ; `PUT /suivi/rapport/{id}` accepte `valides` / `repris` ; `GET /suivi/rapport` rend
  `transcription`, `brouillon`, `envoiBloque`, `sansBrouillon` ; `GET /visites/app` rend `rapportAuto` et `enreg`. Réglages
  `visitesAudioDossier` (défaut `/var/lib/consulant_bo/prive/visites-audio`, créé par `shared/bin/deploy.sh`, hors web),
  `visitesAudioJours` (7), `visitesAudioFichierMo` (1024 : la taille maximale d'un fichier déposé, 413 au-delà, 11/12/2026), `elevenlabsUrl`. Cron : une visite par passage, puis le brouillon, puis la purge ; **l'audio est effacé
  dès la transcription faite, au plus tard après 7 jours** ; personne n'est enregistré sans accord ; sans accord, la visite et le
  rapport sont ceux d'avant. Garde-fou : rien ne part chez le franchisé (bouton et horloge `tel_quel` de 48 h, qui relance au lieu
  d'envoyer) tant qu'un champ proposé n'est pas validé ou que la transcription est en cours, débloqué 24 h après la dernière
  tranche sans brouillon ou après 2 échecs journalisés ; un champ déjà rempli par le consultant n'est jamais écrasé ; corriger un
  champ proposé le valide, le vider non (il garde la proposition, revue finale), sauf vidé puis « Valider » : il reste vide, validé par la personne (11/12/2026) ; un fichier déposé en pleine visite n'est
  transcrit qu'à sa fin (ou 12 h après le dépôt) ; les segments de la tablette portent une part tirée au sort (`s1k2x9`) ; deux tablettes sur la même visite : la fin de chacune s'ajoute à celle de l'autre, et un segment reçu sans sa fin fait attendre la transcription (12/12/2026) ; la note du panel laisse de côté les champs proposés ; hors tablette (`visites/`), le constat n'est
  facultatif que lorsque le serveur a des tranches. Écrans : tablette `public/assets/js/visites-enreg.js` (`Enregistreur` : carte
  d'accord, bande d'enregistrement, tranches gardées dans IndexedDB, ligne sur les autres écrans), visio au bureau (partage de
  l'onglet + micro, fichier déposé, `{enregistrement}` dans l'ordre du jour), étape 5 (transcription à côté du rapport,
  « · proposé » / « · validé », Valider / Reprendre ; l'écran n'envoie que les champs changés, la phrase par défaut est
  `suRapportPhraseDefaut`). Banc : `php consultant/bin/tests_visites_rapport_auto.php`. Captures du code réel et vérifications :
  `node consultant/docs/maquettes/types-visite/lot3/reel-tablette.js`, `reel-courriel.js`, `reel-rapport.js` (`LISEZMOI.md`, « Après réel »).
- **Tâches du bureau** (18/12/2026, Sam : « je dois aussi pouvoir moi-même rajouter une tâche au helpdesk vers un autre
  consultant ou franchisé », puis « Coder avec les recos » ; maquette `docs/maquettes/helpdesk-nouvelle-tache`) : « + Nouvelle
  tâche » de Franchisés › Demandes des franchisés (`helpdesk-vals.js` `valsNouvelle`, `helpdesk-tpl.js` `nouvelle`) ;
  `POST /helpdesk/taches` et `GET /helpdesk/consultants` (`/panel/consultants`), siège seul (`src/helpdesk.php`, table
  `con_hdk_tache`). Pour un consultant : `POST /cases` SANS `shop_id`, attribuée (`PATCH /cases/{id}/consultant`), le magasin
  gardé au cockpit et jamais montré au magasin (`hdkFiltrerMagasin`, aussi dans `panel/src/assistance_tfb.php`). Pour le
  franchisé : sous son magasin, « tâche du bureau » dans Assistance › Mes demandes, où il répond
  (`POST /dashboard/assistance/tache/repondre`, gardée dans `con_hdk_tache` : TF Buddy n'a pas de commentaire sur une
  demande). Toujours « En cours » avec sa date limite ; SMS au consultant (son numéro de « SMS au bureau ») ou au franchisé
  (`suTel`) ; sans réponse : « issue incertaine », jamais renvoyée. Pas des actions du plan (lues dans son fil, 18/12/2026), sauf
  cochée « Dans le plan d'action » (18/12/2026, Sam ; `docs/maquettes/helpdesk-tache-plan`) : pour le franchisé seul
  (422 pour un consultant), l'échéance est alors 7, 14, 30, 60 ou 90 jours (`HDK_PLAN_DELAIS`, `delaisPlan` de
  `GET /helpdesk/consultants`) et `hdkTacheAuPlan` crée aussi l'action (`con_visite_action`, `client_id`
  `hdk-tache-<n°>`, une fois ; « tâche du bureau » dans le fil, qui ne montre pas la tâche une seconde fois). Pas encore vu en ligne : que
  TF Buddy accepte `POST /cases` sans `shop_id` avec le compte admin. Tests : `php consultant/bin/tests_helpdesk_taches.php` ;
  gestes : `node consultant/docs/maquettes/helpdesk-nouvelle-tache/capturer-code.cjs`.
- **Le fil du Plan d'action** (18/12/2026, Sam : « dans le plan d'action on doit pouvoir avoir un fil (comme celui de
  franchisé suivi) … », puis « Coder avec les recos » ; maquette `docs/maquettes/plan-action-fil`) : `src/plan_fil.php`
  (préfixe `paf`), écran `panel/public/dashboard/plan-fil.js` (remplace la liste du Plan d'action du dashboard). Routes sous
  `/dashboard/plan-action/` (session du magasin, son seul magasin) : `GET …/fil?shop=&mois=` (actions sans `propose` ni
  `interne`, rapports envoyés par `suRapportFranchiseVue` — la vue de « Mon suivi » —, prochaine visite, client mystère
  montré ; selon `voit` ; 12 mois, 36 au plus ; jamais le commentaire d'un pas ni le fil interne du siège), `POST …/correction`,
  `…/photo-visio`, `…/lu` (les gestes de « Mon suivi » : `suCorrectionDuMagasin`, `suPhotoVisioDuMagasin`,
  `suRapportLuParMagasin`, que les routes au jeton appellent aussi). La visite active (18/12/2026, maquette
  `panel/docs/maquettes/visite-active`) : `GET …/visite-active?shop=` (`pafVisiteActive` : la visite du jour, annoncée et
  montrée si `voit.prochaine`, sinon une fois commencée ; en cours 15 minutes avant jusqu'à 30 après la fin ; jamais de
  jeton) et `POST …/sujets {shop, visite}` (`pafLienSujets` : le lien de la page des sujets du participant franchisé). Les tâches du bureau y sont lues par l'écran
  (`/dashboard/assistance/demandes`), sans devenir des actions. Au téléphone on lit. Tests :
  `php consultant/bin/tests_plan_fil.php` ; gestes : `node consultant/docs/maquettes/plan-action-fil/capturer-code.cjs`.
- **Visio : lien, sujets, compte rendu, preuve** (18/12/2026, Sam, puis « Coder avec les recos » ; maquettes et choix
  `docs/maquettes/visio-sujets/LISEZMOI.md`) : `src/visio_reunion.php` (préfixe `vio`), `src/helpdesk_courriels.php` (`hdc`).
  Une visite en visio a ses participants (`con_visio_participant`, un jeton par personne, **jamais rendu au cockpit**, R31) et
  ses sujets (`con_visio_sujet`, les demandes du helpdesk du magasin, ouvertes cochées par défaut). L'ordre du jour d'une visio
  à participants part à chacun avec son lien (`/reunion/?j=`, page publique : la réunion seule, le formulaire du helpdesk tel
  quel, les photos avant la visio ; routes `/visio/reunion…` avant la garde). Au bureau, `assets/js/visio-cr.js` sous la
  visite (visites/) : la réponse et le statut après la visio de chaque sujet (repartent au helpdesk), les actions (Pour
  franchisé ou franchiseur, Qui, P0/P1/P2, échéance d'après `suRegles` › delais) ; « Terminer et envoyer » est rejouable
  (client_id `vio-<visite>-<clé>`) puis 409, le PDF part à chaque participant. Une action est `PA-<id>` ; celle du franchiseur
  (`con_visite_action.pour`) se lit chez le magasin, sans photo (409 sur `POST /suivi/franchise/correction` et `PUT /plans`).
  `POST /plans/{id}/terminer` exige une preuve (capture d'écran, photo genre `preuve`, ou courriel reçu à helpdesk@), puis
  la confirmation part de helpdesk@ aux participants (une fois, `confirme_le`). La boîte helpdesk@ est relevée par IMAP au
  cron du helpdesk (`GET /helpdesk/courriels/cron?jeton=`) dès que ses clés existent (`helpdesk_imap_serveur`,
  `helpdesk_imap_utilisateur`, `helpdesk_imap_mot_de_passe`, `helpdesk_courriel`) ; « PA-n » dans l'objet rattache le
  courriel. La page du lien parle français et néerlandais (18/12/2026 : la langue du magasin, le français au consultant,
  « FR · NL » en haut, `?l=` ; `vioLangue`, `vioT`) ; courriels et PDF en français. Le formulaire n'y est que si le type de la visite a « Formulaire du helpdesk » à Oui (`vioFormulaireHelpdesk`, 18/12/2026 ; sinon 409), et pour le seul participant consultant (18/12/2026, Sam : « c'est le consultant qui remplit le helpdesk, donc le franchisé a seulement la vue » : 409 pour les autres, la phrase « Une question de plus ? » du courriel au consultant seul). Tests : `php consultant/bin/tests_visio_reunion.php` ;
  gestes : `node docs/maquettes/visio-sujets/capturer-etape2.cjs`, `capturer-code.cjs`, `capturer-nl.cjs`.
- **Relecture du rapport : la checklist entière, la revue du contrôle qualité** (18/12/2026, Sam, puis « Coder avec les
  recos » ; maquette et captures `docs/maquettes/checklist-franchise-ia/LISEZMOI.md`) : `src/rapport_relecture.php` (préfixe
  `rrl`). À l'étape 5, la carte « La checklist » liste tous les points (`suChecklistPoints`) ; « Corriger via IA »
  (`POST /suivi/rapport/{id}/corriger`, Claude, orthographe et mise en forme seulement, rien d'écrit) propose dans des cases,
  « Valider » garde (`POST …/commentaires`, dans `con_visite.rapport` › `commentaires` ; la tablette n'est jamais réécrite).
  La revue du contrôle qualité : la photo et le score sur 5 lus (`aqScore`, déduit du bilan : 5, −1 par « à surveiller »,
  2 au plus avec un non conforme, 1 avec deux), la note « Pourquoi ? » du franchisé corrigée par l'IA puis validée
  (`POST …/qualite`, `qualiteNotes`). Tout est refusé (409) une fois le rapport envoyé. Le franchisé (fil du Plan d'action,
  « Mon suivi », PDF) lit la checklist par module (`suChecklistFranchise`) et la revue (photo, score, note ; sans photo
  sur la page au lien, qui n'a pas de session). Tests : `php consultant/bin/tests_rapport_relecture.php`,
  `php consultant/bin/tests_autocontrole.php` ; gestes : `node docs/maquettes/checklist-franchise-ia/capturer-code.cjs`.
- **Origine des demandes du helpdesk** (18/12/2026, Sam ; `docs/maquettes/origine-demandes/LISEZMOI.md`) : colonne
  « Origine » après « Réf. » dans Demandes des franchisés, son filtre et son choix sur la fiche. Déduite
  (`hdkOrigineDeduite` : Automatique pour `webshop_billing_vat_conflict`, Formulaire quand la ligne de `con_hdk_demande` a
  ses photos, Réunion sur place sur `meeting_title` / `meeting_date`, sinon TF Buddy) ou choisie (`POST
  /helpdesk/demandes/{id}/origine`, `HDK_ORIGINES`, colonnes `origine`, `origine_par`, `origine_le`) : le choix l'emporte.
  Une ligne que le cockpit crée pour autre chose que le formulaire a toujours `photos` NULL. Tests :
  `php consultant/bin/tests_helpdesk.php`, `node consultant/docs/maquettes/origine-demandes/verifier.cjs`.
- **Coefficient producteur** (01/01/2027, Sam : « son chiffre d'affaires net de la boulangerie-pâtisserie, donc tarte,
  quiche, viennoiserie, pain, boulangerie. On ne prend pas le traiteur sauf les quiches, et tu le divises par sa moyenne
  achetée à l'année » ; la pâtisserie dedans, réponse du même jour) : `src/coef_producteur.php` (préfixe `cfp`), carte
  sous la courbe des douze mois de Résultat › Mois (`public/assets/js/coef-producteur-vals.js` et `-tpl.js`), une ligne
  par magasin puis le réseau. `GET /coef-producteur[?shop=][&mois=12]`. Le CA est hors TVA **ligne par ligne**
  (`tvaCaHtLigne`, TTC ÷ 1 + taux du produit), jamais `sales_net` (décision 15 de l'audit complet) ; les groupes retenus
  sont Boulangerie, Viennoiserie, Pâtisserie, Tartes, Quiches, un libellé composé (« Traiteur · Quiches ») tranché sur la
  catégorie de la ligne, l'indécis compté à part. Les achats au producteur (`cfpFournisseurs` : SLFood, Atelier Vro,
  réglage `cfpFournisseurs`) n'ont **aucune route d'API** (`/material-orders` : 404) : ils sont lus en base, dans la copie
  du panel (`material_order_item_delivery_log` × `material_order`, `delivered_pack_qty × pack_price`), table et colonnes
  cherchées avant d'être lues. Le coefficient ne porte que sur les mois couverts par les deux sources, la carte dit ce
  qui manque (mois courts, dernière livraison en base, autres fournisseurs). Un mois clos est gravé (`cfpM{sid}:{mois}`).
  Tests : `php consultant/bin/tests_coef_producteur.php`.
- **Lit en direct** des tables d'autres applications (ERP TF Buddy, PWA consultant `mac_*`) : écart connu, à passer par
  leurs API (REORG_PLAN.md §8).
- **Absences de Mon équipe** (27/11/2026, `panel/src/equipe_absences.php`) : l'équipe de la visite (`viEquipeJour`) montre une
  absence payée à part, pas à noter ; les ventes par heure (`ventes.php`) écartent ses heures (`eqaSansAbsencesSql`).
- **Tests** : `php consultant/bin/tests_*.php` (suivi, visites, vérification, audits, benchmark…) ; les primes et le
  pointage sont dans `panel/`.
