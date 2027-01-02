# API Social du Marketing — L'Atelier By

L'API PHP de la partie **Social & Ads** du Marketing (publication et publicité Meta du réseau, espace
boutique des franchisés). Les écrans sont dans le Marketing : `src/views/social/` (réseau, routes `social-*`)
et `src/views/franchise/` (espace boutique, `/marketing/franchise/`). Jusqu'au 06/11/2026 c'était un module
à part (dépôt `social`, puis dossier `social/`), avec ses propres écrans `.dc.html` ; ils ont été réécrits.

- **API** : `/marketing/social/api/v1/social/{domaine}/{ressource}` (aussi `/social/api/v1/social/…`, que Meta appelle)
- **Dossier serveur** : `/var/www/social` (les visuels déposés, `public/uploads`, y restent)
- **Installation** : `bin/deploy.sh`, lancé par le job « Déploiement API Social » de `.github/workflows/marketing-ci.yml` (Apache, cron, tables)
- **Recette** : `php bin/tests.php` (MySQL, Graph Meta simulé), job « Recette API Social »
- **Anciennes adresses** : `public/.htaccess` renvoie chaque ancien écran (`SA ….dc.html`) à son écran du
  Marketing, `espace/.htaccess` chaque page de `/social_franchisee` à l'espace boutique.
- **Documentation** : `docs/social/`.

## Relié au BO consultant

Le module a son propre dépôt, son dossier, son URL et son déploiement, mais il
partage **tous les accès** du BO consultant :

| Accès | D'où il vient |
|---|---|
| Base MySQL | identifiants lus dans `/var/www/consulant_bo/config/config.php` |
| Connexion utilisateur | **toujours exigée** (29/11/2026 : « comme le BO » laissait le module ouvert à quiconque avait l'adresse, le cockpit n'ayant pas d'écran de connexion). Entrent : une session **réseau** du Marketing (cookie `mar_session`, identifiants de l'ERP, rôle BRAND_ADMIN, vérifiée avec `MAR_SESSION_SECRET` lu dans `erp_cles` `mar.marketing.…` ou le `.env` du Marketing à côté de `master.key`) ; la session du cockpit (`cockpit_s`) quand le BO a son écran de connexion ; en **lecture (GET) seulement**, le jeton de service `erp_jeton_service` (Troop, l'assistant du PDG), ou celui du socle Trooper, la clé commune `trooper_jeton_service` tirée par le cockpit (en-tête `X-Trooper-Jeton`, 04/12/2026 ; présenté et faux, ou hors GET, il n'ouvre rien et rien d'autre ne prend le relais). Seule une config explicite (`'auth' => false`) ou la recette (`SOCIAL_SANS_CONNEXION=1`) ouvre le module. Le déploiement vérifie que la session du Marketing est reconnue (`/status` → `connexion.marketing`) et que `/state` répond 401 sans connexion |
| Boutiques | `ceo_shop` (fermées exclues) |
| Pages Facebook | Brand Guard (`brand_guard_pages.page_id`) |
| Adresse, position GPS | caisse du panel (`shops`, via `ceo_shop.pwa_shop_id`) |
| Ventes (retour sur campagne) | caisse du panel (`transaction`, `transaction_product`, `product`) |
| Opérations | les campagnes commerciales du **Marketing du BO**, lues par son API (`GET /api/v1/marketing/campaigns`, `/campaigns/{id}`, `/shops`) — jamais créées ni modifiées ici |
| Clés Meta | celles de Brand Guard, **recopiées une fois** dans `mar_variable` / `mar_keys` (module `social`) au premier lancement ; un champ resté **vide** reprend la **connexion partagée du CRM candidat** (lignes `meta_*` communes d'`erp_cles`, voir plus bas) |
| Journal | chaque geste s'écrit aussi dans `ceo_journal_entry` (écran Journal du cockpit, type « Social & Ads ») |

Le module n'écrit **jamais** dans les tables `ceo_*`, `brand_guard_*` ni dans
celles du panel (à part la ligne de journal).

## Connexion Meta commune de l'ERP (`erp_cles`)

Choix du client (oct. 2026) : **la même application Meta** que les formulaires de
candidature du CRM ; 7 nov. 2026 : toutes les clés de l'ERP dans **une table commune**,
`erp_cles` — à part les clés, les portails sont indépendants.

- Les lignes `meta_*` de portail `commun` (`meta_app_id`, `meta_app_secret`,
  `meta_system_token`, `meta_verify_token`, `meta_page_id`, `meta_page_token`,
  `meta_graph_version`…) sont **tenues par le CRM** (à chaque « Connecter et tester » de ses
  Paramètres → Connexions → Meta). Le module les **lit** : `Meta::config()` prend la
  clé du module (`erp_cles`, `mar.social.*`, chiffrée), et seulement si elle est vide la clé commune
  (`socMetaConnexion`). L'écran l'indique (« · repris du CRM ») et
  **« ↺ Reprendre la connexion du CRM »** (`POST /parametres/cles/crm`) vide les
  clés saisies ici. Les secrets ne partent jamais au navigateur.
- **Webhook** : une application Meta n'a qu'UNE adresse de rappel pour les
  Pages — celle de l'API de la page franchise. Elle relaie ici, corps et
  signature de Meta tels quels, les leads des formulaires qu'elle n'a pas validés — elle
  ne lit plus nos tables : le webhook répond `formulaires` (les nôtres, `mar_sa_meta_objet`), et
  `GET /integration/formulaires` (jeton de service `erp_jeton_service`, en-tête
  `X-Service-Token`) lui donne la liste pour son rattrapage horaire. Le module y inscrit l'adresse de son webhook
  (`meta_relais_social` d'`erp_cles` = `url_publique` + `api/v1/social/webhook`,
  `socMetaRelaisInscrire`, à chaque démarrage du module — `socInstall`). Son webhook
  ignore un lead d'un formulaire qui n'est pas le sien (une candidature du
  CRM peut voisiner avec les nôtres dans le même envoi). Le cron continue de
  relire nos formulaires (`socLeadsSync`).
- **Le community manager du dashboard magasin** (`src/agentboutique.php`, 09/12/2026, Sam : « l'agent doit être capable
  de créer des posts en nombre, de les poster », « bloqué sur le shop en question et les directives de la marque ») :
  dans l'Assistant IA du dashboard (cockpit, `panel/src/assistant_posts.php`), l'agent propose un post par jour choisi
  et, au clic du franchisé, les programme. Trois routes au jeton de service (`X-Service-Token`) :
  `GET /integration/franchise/calendrier?shop=`, `POST /integration/franchise/propositions`,
  `POST /integration/franchise/posts`. Les propositions sont celles du community manager de Troop, relues ; le texte
  est celui du modèle, le visuel est dessiné par le serveur (jamais reçu), le post part par `sfPostCreer` (toutes les
  règles de l'espace) ; un post refusé l'est pour lui seul, un lot rejoué ne crée rien en double. Contrat :
  `docs/openapi/social-agent-boutique.yaml`, `docs/API_REGISTRY.md` §17.
  **« En faire un post »** (10/12/2026) : `POST /integration/franchise/affiches` programme le post d'une affiche de Troop
  (déclinée en 1080 × 1350, le texte choisi par le franchisé parmi ceux de Troop) par « Avec Trooper » ; fermé par le
  réseau : 403, et `affiches.ouvert` du calendrier le dit.
  **Le message du magasin** (16/12/2026, maquette consultant_BO `panel/docs/maquettes/cm-message-cadre`) :
  `POST /integration/franchise/annonces` (`src/agentannonce.php`) — `cadre` (ce que Trooper peut dire : promotions de TF Buddy,
  produits, campagnes, fiche), `apercu` (le visuel dessiné ici), `programmer` (refusé sans la charte du réseau « conforme »,
  textes et montants relus, visuel redessiné, « Avec Trooper », une clé un post). **Le message de la campagne** (voie 4,
  16/12/2026) : `cm_say` / `cm_avoid` d'une campagne du Marketing (migration 065) passent par `socOperation` (`say`,
  `avoid`) et `socTrOperations` (`dire`, `eviter`) jusqu'au cadre (`campagnes[].dire`, `eviter`, `enCours`) ; les
  montants de « ce qu'il faut dire » des campagnes de la boutique sont permis à `programmer` (`sfAnCampagnesDire`).
  **Les posts prêts** (10/12/2026, maquette consultant_BO `panel/docs/maquettes/posts-variations`, « Code A as drawn ») :
  `GET /integration/franchise/produits` (la gamme en cours et les campagnes du réseau, rien d'autre), `POST …/prets` (sans
  IA : modèle × fond, « Plus de variations » par `exclure`), `POST …/apercus` (un post redessiné), `GET …/pub-options` (le
  dark post au budget de Troop). Quatre fonds (`SOC_VA_FONDS` : Crème, Ruby, Abricot, Noir) ; une illustration du
  catalogue prend la couleur claire d'un fond foncé. `POST …/posts` reçoit `fond`, `fb`, `ig`, `type` (`dark`) et `pub`.
  **Les six mises en page** (10/12/2026, Sam : « Coder les six », maquette consultant_BO `panel/docs/maquettes/posts-gabarits`) :
  `SOC_VA_MISES` (Vitrine, Plein cadre, Le prix, Deux tons, La gamme, L'étiquette — à la place de L'arche le 11/12/2026, « arche » se lit `etiquette` ; un autre nom est la Vitrine), dessinées par
  `socVaSvgMise` ; une proposition porte `mise`, la clé d'un post prêt devient `modele|produit|fond|mise`, `…/prets` prend
  `mises` (cochées ; toutes par défaut). **« La gamme »** est un modèle du réseau, `fp-gamme` (`sfModeleGamme`, semé une
  fois, `gamme: true`, texte du réseau) : deux ou trois produits du catalogue ensemble dans une gamme en cours ou une
  campagne (`sfAbGammeSource`, refusé sinon), seulement par les posts prêts du dashboard — ni Troop, ni le kit, ni
  l'espace boutique (`sfPostCreer` le refuse hors de `via: assistant`), ni les propositions de l'agent.
  **Avec ou sans prix, les promotions du réseau** (11/12/2026, Sam : « un toggle avec ou sans prix », « les promotions
  liées avec les produits », maquette consultant_BO `panel/docs/maquettes/posts-prix-promos`, « Coder avec tes choix ») :
  une proposition porte `sansPrix` (ni prix au visuel, ni phrase du prix dans le texte : `sfSansPrix` ; ignoré pour un
  modèle au prix ; gardé dans les champs du post) et `promotion`, le numéro d'une promotion du réseau du produit (TF Buddy,
  par `socPromotions`, sans doublon ni promotion muette : `sfAbPromos`, `sfPromotionsDe`) — relue au serveur
  (`sfAbRelire`) : finie ou pas commencée au jour du post, ou d'un autre produit, c'est une erreur de la proposition ; sur
  un modèle à remise ou à prix, le post passe au modèle à promotion (`sfAbModelePromo`). La pastille dit sa forme courte,
  le bandeau ses dates, le texte son libellé et sa mention ; à la programmation, l'offre est celle de `sfOffres`.
  `…/produits` donne les `promotions` de chaque produit ; `…/prets` prend `sansPrix` et `promos` (un post de plus par
  produit qui en a une, clé `…|p{id}`, `jourApercu` du post).
  **Le visuel des posts de l'agent, au dessin de Trooper** (`src/visuel_affiche.php`, 10/12/2026, Sam : « Coder A en
  4:5 », maquette consultant_BO `panel/docs/maquettes/posts-visuels-trooper`) : 1080 × 1350, la famille des modèles
  produit-4x5 et annonce-4x5 de Troop, dessinée par des règles (gratuit, le même rendu pour les mêmes données) — cadre
  Ruby, logo, nom de la boutique, accroche manuscrite du modèle, titre en Vank, la photo du webshop **détourée** quand
  son fond est uni (`socVaDetourer`, le fond des quatre coins rendu transparent par GD, comme `tr_visuel_detourer` de
  Troop ; un décor : la photo dans un cadre arrondi), le prix, la remise ou l'offre dans la pastille Ruby, la période ou
  « En vitrine » et les horaires dans le bandeau Abricot, l'adresse et le téléphone en pied. Sans produit (un
  événement) : la phrase, l'heure qu'elle cite en grand, et la **façade de la boutique** lue sur la landing
  (`lp_api.php?r=shops`, `shops[].illus` ; réglage **`landing_url`**, Paramètres, sinon `http://127.0.0.1/landing` comme
  Troop ; la liste gardée un jour, `landing_facades`), sinon l'illustration de saison. Prix, remise, offre et dates
  viennent du serveur. « Créer un post » de l'espace boutique garde le dessin de son modèle (`src/visuel.php`).
- **Posts Facebook de Troop** (l'assistant vocal du PDG, `trooper/` du cockpit ; 29/11/2026, Sam : « tu dois pouvoir me
  créer des posts Facebook, me montrer ce que ça donne, et quand je te demande de les poster, tu me les postes ») :
  `src/troop.php`, au jeton de service `erp_jeton_service` (en-tête `X-Service-Token`), ou au jeton du socle Trooper
  `trooper_jeton_service` (en-tête `X-Trooper-Jeton`, 04/12/2026). `GET /integration/pages` (la
  marque et les boutiques du réseau), `POST /integration/posts` (un **brouillon**, rien ne part : texte, `texteNl`,
  image https ou le visuel que Troop compose au design system, rendu en PNG `data:`, lien, `pages` ; rend l'aperçu Page par Page, `socMessage`), `GET /integration/posts/{id}`,
  `POST /integration/posts/{id}/publier` (« Publier maintenant », seulement un brouillon `troop-…`, Facebook seul ;
  Troop ne l'appelle qu'après la confirmation du PDG sur son écran), `POST /integration/posts/{id}/programmer`
  (03/12/2026, Sam : « ça doit être le Trooper » : `date`, `heure`, à venir ; passe le brouillon en « Programmé », la file le
  publie à l'heure dite ; les Pages disent leurs `langues`, Halle en néerlandais). Les posts vivent dans le calendrier comme les
  autres ; la page de marque garde son repost automatique.
  Depuis le 04/12/2026 (Sam : « faire dessiner les styles des modèles par le serveur, en SVG » et « ajouter un champ
  `modele` à `POST /integration/posts` »), Troop publie aussi avec les **modèles de « Créer un post »** de l'espace
  franchisé : `GET /integration/modeles` (ce que chacun demande), `GET /integration/catalogue?page=&q=` (les produits
  d'une boutique), puis `POST /integration/posts` avec `modele` et ses champs (`produit`, `remise`, `offre`, `prixPromo`,
  `du`, `au`, `phrase`, `photo`, `format`, `lien`) ; `essai: true` rend l'aperçu sans rien créer. Le texte est celui du
  modèle ; le visuel est dessiné par le serveur (`src/visuel.php` : le canevas de `src/views/franchise/VisuelPost.tsx`
  porté en SVG, rendu par **rsvg-convert**, paquet `librsvg2-bin`, avec les polices de `public/fonts`), un par prix et par
  langue de Page. Les règles du modèle s'appliquent ; celles du calendrier franchisé (délai, quota, jours, heures,
  validation) non : c'est le calendrier du siège et le PDG confirme. **Les deux dessins (canevas et serveur) doivent
  rester identiques** : changer l'un, c'est changer l'autre.
- **« Créer un post » du siège avec Trooper** (17/12/2026, maquettes `docs/maquettes/trooper-siege-tous-magasins/`,
  `trooper-siege-instagram/`, `editeur-unique/`, `siege-instagram-modeles/`) : l'écran du siège a la structure de
  celui du franchisé (Trooper · Ses propositions · Moi-même) et « Pour quels magasins ? » — un post par Page de
  magasin, dans la langue de sa Page, à son prix, avec son visuel au modèle du réseau ; « Moi-même » reste l'éditeur.
  La carte est celle du dashboard du magasin : mises en page, fond, Prix, Promo (TF Buddy), La phrase (du réseau ou
  adaptée, en néerlandais pour les Pages flamandes), un produit du catalogue ou plusieurs d'une catégorie (« Modifier ») ;
  la ligne des magasins montre le post de chacun, et chaque réglage le redessine. À la programmation, un post par
  magasin (origine siège : ni quota ni validation du réseau). « Sur quels réseaux ? » (Facebook, Instagram) : le post
  Instagram d'un magasin part sur le compte relié à sa Page ; un magasin sans compte reste en Facebook (dit sur la
  carte) ; en Instagram unique (le seul compte de la marque), ces posts n'y partent pas (bouton grisé, Instagram seul
  refusé). Sous le texte Facebook, « Instagram · son propre post » pour le magasin regardé : trois modèles en
  1080 × 1350 (Éditorial plein cadre, Carrousel, L'annonce ; le conseil de Trooper est dit), le texte Instagram
  retouchable par magasin (accroche de 125 signes au plus, pas de lien, cinq hashtags au plus), le texte alternatif et
  le lieu ; un message à Trooper qui dit « Instagram » l'allume, et choisit le modèle s'il le nomme. Facebook ne
  change pas.
- **Une seule application Meta pour l'ERP : la nôtre** (client, 7 nov. 2026 : « garde une seule application
  Meta, celle de Social »). `socMetaPartager` publie l'application du module (identifiant — le nôtre, sinon
  celui que Meta donne pour notre jeton —, clé secrète, jeton de l'utilisateur système) dans les lignes
  communes `meta_*` d'`erp_cles`, APRÈS la preuve de Meta (`debug_token` : jeton valide et de cette
  application). L'ancienne connexion commune, si c'était une autre application, est gardée dans
  `meta_avant_social` (« Revenir à l'application précédente » du CRM) et son jeton de Page retiré. Une fois
  (`socMetaPartagerUneFois` dans `socInstall`, drapeau `meta_partage_2026_11`, nouvel essai une heure plus tard
  si Meta refuse), de nouveau quand un jeton est enregistré ici alors que la connexion commune est la nôtre,
  et à la demande (`POST /parametres/cles/partager`). Le CRM termine par « Connecter et tester » (jeton de sa
  Page, abonnement de l'application à l'adresse de l'API franchise, nos autres champs gardés).

## Ce qui a changé le 18/12/2026

Maquettes `docs/maquettes/publication-agent-cm/`, `carte-post-textes-animation/`, `heure-24h/` ; spec et plan
`docs/superpowers/specs/2026-12-18-publication-fb-ig-agent-cm-design.md`, `…/plans/2026-12-18-publication-fb-ig-agent-cm.md`
et `…/specs/2026-12-18-carte-post-textes-positions-animation-design.md` (racine du dépôt) ; routes : `docs/API_REGISTRY.md`.

- **La publication Facebook et Instagram par le community manager** (`src/cmpublication.php`, écrans
  `src/views/social/PanneauCm.tsx` et `ValidationCm.tsx`) : un panneau à droite, « Nouvelle publication », où le
  community manager de Troop (MET-26) pose **une question à la fois**, dans cet ordre : « On publie quoi ? », « À partir
  de quoi ? » (Vidéo écran magasin, Mon animation), « Pour quel magasin ? » (seules les Pages reliées à Meta), « Laquelle ? »
  (les films de la régie), « Sur quels réseaux ? » (Instagram seulement si le magasin a son compte, hors Instagram
  unique), « Quand ? » (Maintenant, le meilleur créneau des Pages, Autre date / Autre heure), « Je la booste ? ». Ce que le
  point d'entrée sait n'est pas redemandé. On y répond par les boutons, par écrit ou au micro. Les questions sont fixes
  (pas de Claude ici). La conversation est gardée (`mar_sa_cm_conversation`) : rouverte, elle reprend à la dernière
  question (« On reprend où on s'était arrêtés. »), sur ce poste ou un autre, avec « Recommencer ».
  - **Trois points d'entrée** : le Calendrier marketing (« + Nouvelle publication », ou un clic sur un jour à venir, qui
    n'est plus redemandé), l'assistant campagne (nouvelle étape **« Publications »**, entre Contenus et Budget &
    validation, jamais bloquante : les posts rattachés à la campagne et « + Nouvelle publication », bornés à ses magasins
    et à sa période), et la régie (« Publier en story », film et magasin connus ; le magasin arrive par son nom).
    « Créer une animation » ouvre l'éditeur de film de la régie au format Story dans « Marketing en magasin », sans
    fermer la conversation, qui reprend quand l'animation est enregistrée.
  - **Lot 1 : la story seulement**, pour un seul magasin. Un autre type (Post photo, Reel, Carrousel, Événement) clôt la
    conversation : « Pas encore : seule la story passe par moi pour l'instant. Utilisez Créer un post. » **Pas de boost
    pour une story** : la question reste, avec « Non » seul (« Le boost d'une story arrive dans une prochaine version :
    celle-ci part sans boost. »), et le serveur refuse un montant (422).
  - **Soumettre à validation** : « Voir l'aperçu → » fait rendre la story par la régie (1080 × 1920, MP4 ; 120 s au plus),
    puis le Social relit le MP4 et son image chez la régie de ce serveur (réglage `regie_interne`, défaut
    `http://127.0.0.1:8080/signage` ; seul le numéro du rendu est gardé) et les verse dans la **médiathèque de TF Buddy**
    (compte admin, `POST /admin/media-library`, catégorie « Stories », 40 Mo au plus). Le post (type Story, « À valider »,
    `origine: cm`, `storyTfbId`) et sa validation en attente (`mar_sa_validation`) sont créés ; rien n'entre dans la file.
    Story de 3 à 60 s. Les écrans lisent la vidéo et l'image par `GET …/siege/publications/medias/{id}/video|apercu`
    (renvoi vers un lien de TF Buddy signé 15 min) ; Meta reçoit un lien signé demandé au moment de publier. Plus de
    stockage S3 : le réglage `regie_s3_base` et son champ, ajoutés le même jour, ont été retirés (plus aucune lecture
    dans le code).
  - **Validation et suivi** : au Calendrier éditorial, une story du community manager s'ouvre dans sa fenêtre (« Story à
    valider » : film et story côte à côte, les bandes de 250 px et 300 px hachurées ; Où, Compte, Quand, Boost, Campagne,
    Expire en rouge) : **Approuver et programmer**, **Corriger** (renvoie au community manager, qui reprend à « Quand ? »)
    ou **Refuser** (motif obligatoire pour les deux). L'échéance est l'heure de publication prévue (« Maintenant » =
    dans 15 minutes) ; passée sans décision, la story est « Expiré » (tâche `cm` du cron). Refus ou expiration : rien
    n'est publié, rien n'est payé. La file (`socRunQueue`) retire sans l'envoyer toute ligne d'un post `origine: cm` non
    approuvé. Qui valide : Paramètres & connexions › Droits › « Valider les publications du community manager »
    (`cm_valideurs`, identifiants du Marketing ; vide : toute session réseau). Une story du community manager ne se
    déplace pas à la main au calendrier et l'ancien « Approuver » ne s'y applique pas. Après la décision : l'état
    rendu par Meta réseau par réseau, **« Relancer »** (seulement ce qui a échoué), puis les **Résultats** J+1 et J+7.
  - **Story Facebook en vidéo** (`src/publish.php`) : `/{page}/video_stories` en trois temps (start, envoi par
    `file_url`, finish) ; une story photo garde `/{page}/photo_stories`. Instagram : `media_type` STORIES.
  - **Relevés J+1 / J+7** (`mar_sa_releve`, tâche `cm` du cron, une fois par publication et par jour) : portée,
    interactions, clics, dépense ; ce que Meta ne rend pas reste vide, avec son motif. Les relevés J+7 des stories
    rattachées à une campagne comptent dans ses résultats (`socResultsSync`).
  - **L'espace boutique** n'a pas de validation : la story du réseau pour sa Page apparaît à son calendrier, en lecture
    seule, « À valider par le réseau » puis « En correction au réseau » selon le cas (`sfPostVue`, `sfEtat`). Aucun
    message n'est envoyé au franchisé par ce module, bien que la fenêtre de validation dise « Le franchisé … est
    prévenu ».
- **La carte du post** (`src/views/social/CarteSiege.tsx`, siège et magasin ; `src/visuel_affiche.php`, `src/anime.php`) :
  - **« Les textes du visuel »** : Accroche, Titre, Bandeau, Pied, pré-remplis par Trooper, changeables **magasin par
    magasin** (40, 45, 48 et 70 signes au plus ; ni lien, ni @, ni #), « Reprendre ceux de Trooper ». Au magasin, un texte
    changé passe le post « À valider ».
  - **« Le texte »** : En haut, À gauche, En bas — sur « La vitrine » seulement (grisé pour les autres mises en page).
  - **« Le post » : Photo | Animation** (une animation demande un produit et impose La vitrine) : Le texte entre, Zoom sur
    le produit, Le prix apparaît, Les produits défilent (avec « Plusieurs d'une catégorie »). Pas d'animation pour La
    gamme, un événement, un dark post, une story ou un carrousel. La carte montre le SVG animé ; à la programmation il est
    rangé (`uploads/anime/`), la régie en fait un MP4 1080 × 1350 (route interne `/api/v1/rendus-svg`) dès 36 h avant
    l'heure, le Social le verse dans la médiathèque de TF Buddy (catégorie « Posts animés ») et la Page Facebook le reçoit
    en vidéo (`/{page}/videos`). **Instagram garde la photo.** Sans vidéo à l'heure (150 s d'attente, trois rendus
    manqués), le post part en photo et `anime.erreur` dit pourquoi.
- **L'heure en 24 h partout** (`src/components/Heure24.tsx`) : une liste « HH:MM » remplace le champ d'heure du
  navigateur, qui affichait « 11:00 AM » sur un poste réglé en anglais. Par quart d'heure dans les bornes du champ (de
  06:00 à 22:00 pour les cartes de Trooper), par 5 minutes pour « Planifier » ; une heure déjà enregistrée hors du pas
  reste proposée. Écrans : les cartes de Trooper (siège et magasin), Publier, l'édition d'un post de Trooper, Planifier,
  la plage d'une publicité, le repost, la passe de vérification, les heures permises d'un franchisé, « Autre date » du
  community manager.
- **« Se connecter avec mon téléphone »** (écran de connexion du Marketing, dont la session ouvre ce module) : sans
  session, `GET /api/v1/marketing/session` rend `connexion_commune` (l'« aller » du cockpit vers le Marketing) ; le
  bouton bordeaux mène à la connexion commune par SMS puis revient connecté ; le compte de l'ERP passe dessous
  (« Se connecter avec l'ERP »). Sans adresse publiée par le cockpit, l'écran reste celui d'avant.

## Ce qui a changé le 01/01/2027

Maquettes `docs/maquettes/assistant-campagnes-pub/` (validée) et `docs/maquettes/agent-marketing-campagnes-pub/`
(la correction de l'agent) ; spec `docs/superpowers/specs/2027-01-01-campagnes-pub-agent-cm-design.md` (racine du
dépôt) ; routes : `docs/API_REGISTRY.md`. Demande de Sam : monter soi-même les campagnes publicitaires, pour les
magasins et pour la marque, par trois chemins. Ses trois choix devant la maquette : l'agent, il **crée en pause**,
**siège seul**.

**Qui est l'agent** : le **Spécialiste marketing, MET‑22**. Le lot a d'abord été codé pour le community manager
(MET‑26) ; Sam l'a corrigé le soir même : « l'agent IA responsable marketing, pas le community manager. Le community
manager rédige les posts et crée les designs suivant le design system. Le marketing décide quoi, quand et combien. »
MET‑26 garde donc les posts, les stories et les visuels — et c'est à lui que l'agent passe la main à l'étape 4 quand
il n'y a pas de publication à reprendre.

- **« Par quoi commencez-vous ? »** (`src/views/social/NouvellePub.tsx`, `ParOuCommencer`) : l'étape 1 de
  « Nouvelle publicité » s'ouvre désormais sur un écran d'entrée. D'abord **Pour qui** — Un magasin, Plusieurs
  magasins, La marque (le choix remplit `account`, `boutique` ou `reseau`, et n'est plus redemandé ensuite). Puis
  trois chemins, le même assistant derrière :
  1. **Reprendre une campagne** — amène au bloc « Repartir d'une pub existante », déjà là ; il est désactivé s'il
     n'y a rien à reprendre, et le compte affiché est celui de la liste réelle.
  2. **Copier telle quelle chez Meta** — une liste et un bouton « Copier, en pause ».
  3. **Partir d'une idée, avec le spécialiste marketing** — ouvre le panneau de l'agent.
  L'avertissement du bas n'apparaît que si Meta a signalé quelque chose sur le compte : c'est la note posée par la
  récupération (`src/metacampagnes.php`), pas une phrase écrite d'avance.
- **Reprendre une campagne faite hors du module** (`src/pubreprise.php`) : jusqu'ici « Repartir d'une pub
  existante » écartait d'un trait les campagnes récupérées de Meta — elles n'ont pas de `spec` d'assistant. Le
  serveur le fabrique maintenant en relisant la campagne chez Meta (campagne, ensembles avec leur `targeting`
  entier, publicités avec leur `object_story_spec`). La liste est en deux groupes : **Créées ici** et **Faites hors
  du module (récupérées de Meta)**. Sous la liste, deux lignes : « Repris de Meta : … » et, en rouge, « À refaire,
  parce que Meta ne le rend pas : … ». Ce qui ne se transpose pas est **nommé**, jamais deviné — les publics
  enregistrés du compte de l'agence, un dark post à choisir, les réglages de ciblage que le module ne gère pas. À
  noter : l'import ne demande à Meta que `targeting{geo_locations}`, mais la reprise demande le ciblage entier, donc
  l'âge, le genre, les centres d'intérêt, les langues et les plateformes se reprennent vraiment. Le brouillon rendu
  est toujours en `PAUSED`.
  `GET /pub/reprise/{id}` → `{spec, lu, manque, campagne}` ; 404 si la pub est inconnue, 422 si elle a été créée ici
  ou si le jeton Meta manque.
- **Copier telle quelle** (`src/pubreprise.php`) : duplication native de Meta (`POST /{campaign_id}/copies`,
  `deep_copy`, `status_option=PAUSED`) — copie fidèle et **en pause**. Deux points d'entrée : le chemin 2 de l'écran
  d'entrée, et le bouton « Copier telle quelle chez Meta » sur la fiche d'une campagne récupérée
  (`PublicitesView.tsx`, `CopierCampagne`). Ce que dit l'écran, et qui est vrai : la copie revient par la
  récupération comme une campagne importée, donc **hors des contrôles du module et du Retour sur campagne** ; pour
  la repasser par les contrôles, il faut la reprendre dans l'assistant à l'étape 1.
  `POST /pub/copier` `{id, nom?}` → `{metaId, de, statut, lien}` ; 422 sur une pub créée ici, 502 si Meta ne rend
  pas l'identifiant.
- **Le spécialiste marketing monte une campagne publicitaire** (`src/pubagent.php`, écran
  `src/views/social/PanneauMktPub.tsx`) : même mécanique que la publication FB/IG du 18/12/2026 — une question à la
  fois, déterministe (pas de Claude ici), la conversation gardée (`mar_sa_pub_conversation`, `spec.parAgent` =
  `MET-22`) et reprise à la dernière question, sur ce poste ou un autre. Le panneau reprend le CSS de `PanneauCm.tsx`
  et le portrait de MET‑22 (`PORTRAIT_MKT`). Le raccourci **« Avec le spécialiste marketing »** reste dans la barre
  de l'écran Publicités Meta.
  - **Sept questions, dans cet ordre** : « Pour qui ? » (Un magasin, Plusieurs magasins, La marque) · « Lequel ? » /
    « Lesquels ? » (sautée pour la marque : c'est le compte réseau qui paie, donc tous les magasins, même ceux sans
    compte à eux) · « Elle doit faire quoi ? » (les cinq buts de l'écran, copiés à l'identique pour que les deux
    chemins donnent la même campagne : faire venir en boutique, envoyer vers le site, récolter des contacts, faire
    connaître, recevoir des messages) · « On met en avant quoi ? » (vos publications parues sur **toutes** les Pages
    visées — Meta fait la pub Page par Page, une publication qui manque à l'une ferait échouer la création) ·
    « On l'appelle comment ? » (80 signes) · « Elle tourne combien de temps ? » (2 semaines, 1 mois, Autres dates) ·
    « Combien voulez-vous y mettre ? » (refusé sous le minimum que Meta impose au compte, dit en clair avec le
    plancher). Ce que le point d'entrée sait déjà n'est pas redemandé.
  - **L'agent n'a aucun chemin à lui vers Meta** : il remplit le même `spec` que l'assistant, le fait passer par les
    mêmes contrôles (`socPubControles`) et le pose dans la même table ; c'est `socAdCreate` qui crée, et `PAUSED` y
    est déjà le défaut. Les magasins viennent du réseau, le minimum quotidien du compte publicitaire chez Meta, les
    visuels des publications que le module a réellement publiées, le bénéficiaire DSA du réglage `meta_dsa`.
  - **Trois sorties à la création** : `{adId, statut: PAUSED, pub}` ; `{aSuivre: 'etape4', spec}` quand le visuel
    reste à choisir — il revient au community manager, à l'étape 4, et l'agent ne le devine pas ; `{aSuivre: 'controles', controles}`
    quand un contrôle bloque, et **rien n'est créé**. C'est le siège qui réveille la campagne.
  - **Le siège seul** : pas de création depuis l'espace boutique.
  - Routes : `POST /pub/agent/conversations` `{origine: publicites|campagne, campagneId?, pour?, magasins?}` ·
    `GET /pub/agent/conversations/en-cours` · `GET /pub/agent/conversations/{id}` (`question`, `connu`, `compte` —
    devise et minimum quotidien chez Meta) · `POST /pub/agent/conversations/{id}/reponses` `{cle, valeur}` (409 si
    ce n'est pas la question en cours, 422 si la valeur n'est pas permise) ·
    `POST /pub/agent/conversations/{id}/abandon` · `POST /pub/agent/conversations/{id}/creer`.
- **Ce qui n'a pas changé** : le compte publicitaire de l'agence est toujours marqué « impayé » chez Meta
  (`account_status` 3) et facturé en **złotys** ; tant qu'il ne l'est plus, ce qui est créé ou copié reste sans
  diffusion. Les montants ne sont pas convertis en euros.

## Tout est en base : tables `mar_sa_*`

Toutes les données **et toutes les clés** sont stockées et lues dans la base
(aucun secret en fichier ni en variable d'environnement côté module) :

| Table | Contenu |
|---|---|
| `mar_variable` / `mar_keys` (module `social`) | tables communes du module marketing : les réglages en clair dans `mar_variable` (`meta_version`, `meta_dsa`, `meta_compte_reseau`, `url_publique`, `url_bo`, `utilisateur`, `marge`, `catalogue`…), les secrets **chiffrés** dans `erp_cles`, lignes `mar.social.*` (`meta_system_token`, `meta_app_secret`, `meta_verify_token`, comptes TFBuddy — jamais renvoyés au navigateur), avec la clé maîtresse du module Marketing (`master.key`, hors de la base). L’ancienne `social_parametre` est vidée dans ces deux tables au premier démarrage |
| `mar_sa_content` | les posts (titre, statut, date, heure, boutiques, canaux, textes FR/NL, image, erreur…) |
| `mar_sa_campagne` | ancienne table des opérations locales — plus utilisée (les opérations viennent du Marketing du BO) |
| `mar_sa_publicite` | les publicités (objectif, statut Meta, budget, plafond, dépense, motif de refus) |
| `mar_sa_formulaire` | les formulaires de leads, une ligne par version |
| `mar_sa_lead` | les leads reçus |
| `mar_sa_groupe` / `mar_sa_modele` | groupes de boutiques / modèles de posts |
| `mar_sa_boutique` | langues, horaires, identifiants Meta (`page_id`, `ad_account_id`, `instagram_user_id`, `pixel_id`), état des connexions |
| `mar_sa_publication` | la file de publication (post × boutique × canal, heure prévue, résultat Meta) |
| `mar_sa_meta_objet` | objets créés chez Meta (campagne, ad set, créa, pub, formulaire) |
| `mar_sa_resultat` | résultats Meta + ventes caisse par campagne et boutique |
| `mar_sa_rattachement` | le lien seul entre une publication lue chez Meta (`mfb-…`, `mig-…`) et une opération du Marketing (`bo-…`) |
| `mar_sa_instagram_media` | les 30 dernières publications de chaque compte Instagram (grille du profil) |
| `mar_sa_commentaire` | les commentaires reçus sur les dark posts (Facebook et Instagram), masqués ou non |
| `mar_sa_modele_franchise` | les modèles de post ouverts aux boutiques (espace franchisé) |
| `mar_sa_repost` | les publications de la Page de la marque vues par le repost automatique : reprises, exclues (et pourquoi) ou retirées, avec le post du module qui les porte (`rp-…`) |
| `mar_sa_repost_cible` | le sort de chaque publication dans chaque boutique : automatique, à valider, validé, refusé (motif), sans réponse, forcé par le réseau, retiré |
| `mar_sa_cm_conversation` | la conversation du community manager qui prépare une story (contexte, réponses, statut en_cours / soumise / abandonnee, post créé) — 18/12/2026 |
| `mar_sa_validation` | la validation d'une story du community manager (en_attente, approuvee, refusee, expiree, a_corriger ; échéance = heure prévue ; qui, quand, motif) — 18/12/2026 |
| `mar_sa_releve` | les relevés J+1 et J+7 de chaque publication de ces stories (portée, interactions, clics, dépense, motif) — 18/12/2026 |
| `mar_sa_pub_brouillon` | le brouillon de l'assistant « Nouvelle publicité », un par personne (étape, description complète de la pub, heure) |
| `mar_sa_pub_conversation` | la conversation du spécialiste marketing (MET-22) qui monte une campagne publicitaire (contexte, réponses, statut, pub créée) — 01/01/2027 |
| `mar_sa_activite` | le journal d'activité |

Chaque table a des colonnes typées (lisibles en SQL) et une colonne `data` qui
garde l'objet complet de l'écran (réglages du studio visuel, ciblage de
l'assistant Publicités, questions d'un formulaire). Tables créées au premier
appel (`src/schema.php`), sans migration, comme le BO.

**Passage sous le préfixe `mar_` (novembre 2026).** Le module marketing entier
doit pouvoir être déplacé dans un autre projet : ses tables portent toutes le
préfixe `mar_`. Les tables de Social s'appellent `mar_sa_*` (`mar_social_*`
appartient déjà au cockpit). Au premier démarrage qui suit la mise en ligne,
`socMigrerPrefixe()` renomme les anciennes `social_*` en une seule instruction
`RENAME TABLE` (atomique : données, index et clés suivent ; retour arrière par
le renommage inverse). Si une table existe sous les deux noms avec des lignes
des deux côtés, rien n'est touché et le conflit est écrit au journal.
`socMigrerParametres()` verse ensuite l'ancienne table de paramètres dans
`mar_variable` / `mar_keys` ; un secret n'y passe que si son chiffrement puis
son déchiffrement réussissent avec la clé maîtresse, sinon il reste où il était
et continue d'être lu.

Les clés Meta se saisissent dans **Paramètres → API Meta → Clés d'accès Meta**
(un champ vide ne change rien ; la valeur n'est jamais réaffichée).

## API TFBuddy : la source principale

Le module lit l'API TFBuddy (`https://atelierby.tfbuddy.com/api/v1`, swagger
`/api/swagger/openapi.json`) avant la base du BO, pour pouvoir être déplacé :
boutiques (`/public/shops`, `/shops`), catalogue et prix
(`/shops/{id}/products/available`, `?lang_code=nl`), gammes
(`/product-availability-periods`), ventes par produit et tickets
(`/shops/{id}/statistics/sales/product-category-groups` et `/kpis`, avec
`date_from`/`date_to`). Comptes admin et consultant dans `mar_variable` / `mar_keys` (module `social`)
(repris une fois du BO), modifiables dans **Paramètres → API TFBuddy**.

**Créer un post → catalogue** (`src/catalogue.php`, `GET /catalogue/nav?shop=`, `GET /catalogue/offres`) :
on choisit par **catégorie** (groupe de catégories du webshop, ex. « Traiteur ») → **sous-catégorie**
(« Sandwiches garnis ») → **produit**, ou par **gamme** (« Automnale »), ou on retient toute une
catégorie, sous-catégorie ou gamme. Source : l'appel du webshop
`GET /shops/{id}/products/available?webshop_active=1&alias_type=webshop&include=webshop,portions,availability_periods,webshop_availability`
(photo du produit, illustrations des catégories et sous-catégories, gammes, `portion_price` = prix de
vente de la boutique) et `GET /product-availability-periods` (photo des gammes) — mis en cache 30 min.
Le **prix** d'une boutique ciblée seule est son prix de vente ; **plusieurs boutiques** : le prix de
chacune est lu dans TFBuddy (`GET /catalogue/prix?produit=&shops=`, `socPrixParBoutique`) et montré sous
la ligne « Prix » du générateur. Même prix partout : un seul visuel. Prix différents : un visuel par prix,
exporté à l'enregistrement (`parBoutique[shop].media`) ; chaque Page publie le sien (`socMedias($post,
$shop)`), `{prix}` du texte est le prix de la boutique (`prixParBoutique`), et le prix de chaque
boutique est revérifié avant publication. Un clic sur une boutique (sous « Prix » ou dans l'aperçu)
montre son visuel. Instagram unique : le compte du réseau reçoit le visuel de la première boutique. Les
**promotions et bundles** actifs (`GET /admin/promotions/{bundles|buy-x-get-y|quantity|scheduled-product-discount}/{id}`,
cache 15 min) sont liés quand ils visent le produit, sa sous-catégorie ou l'un des produits de la
sélection, avec leur portée (toutes les boutiques ou lesquelles) ; les **formules** d'un produit viennent
de `GET /webshop/shops/{id}/products/{p}/menus`. « Utiliser » met l'offre dans le bandeau promo du
visuel et dans le texte. Démonstration : un instantané réel du webshop de Halle (`public/demo-catalogue.json`).
Le choix pose aussi le **lien du post** (sauf un lien saisi à la main) : la page du webshop du produit,
de la sous-catégorie ou de la catégorie. Les **photos du webshop** sont sur Cloudflare R2, sans en-tête
CORS : un visuel qui les dessine ne s'exporte pas. Le module les sert donc lui-même
(`GET /media/webshop?u=` : https, hôte R2 public `*.r2.dev` ou hôte d'image du catalogue en cache,
pas de redirection, image reconnue à ses octets) et l'écran les remet en JPEG avant de composer le
visuel. En ligne, un visuel composé qui ne s'exporte pas **bloque** l'enregistrement avec un message,
au lieu de partir en photo brute (sans logo ni titre).

Les boutiques ne viennent pas que de l'API : une Page Facebook du portefeuille Meta
(relu chaque heure) qui n'est ni celle de la marque ni celle d'une boutique de
l'API devient un **magasin test**, hors caisse (« L'Atelier by - Gembloux » →
« Gembloux », identifiant `pg` + chiffres de la Page). Il reste **hors du circuit** :
jamais compris dans « Tout le réseau » / « Toutes », ni dans les opérations du réseau,
les groupes, le suivi des boutiques, le graphique du calendrier, les publicités ou
l'espace franchisé (`socReseau()` côté serveur, `SA.SHOPS` côté écrans ; les magasins
test sont à part dans `SA.TEST_SHOPS`). On le vise en cochant sa pastille « (test) »
dans Créer un post : sa Page seulement, jamais l'Instagram du réseau. Ses connexions et
identifiants restent visibles dans Paramètres. Sans caisse : ni webshop, ni ventes.

Ce même onglet liste **les routes qui fonctionnent et celles qui ne
fonctionnent pas** sur le serveur : audit de toutes les routes GET du swagger
(bouton, ou cron chaque nuit à 5 h 20), résultat dans `mar_sa_api_audit`.
Rapport complet : **`docs/AUDIT.md`**.

## Portefeuille Business Manager

**Paramètres → API Meta → Portefeuille Business Manager → Rafraîchir** relit
chez Meta les Pages, comptes publicitaires, comptes Instagram et pixels visibles
du System User (Business trouvé automatiquement ou saisi), les rapproche des
boutiques et de la **marque**, puis « Remplir les identifiants vides » ou « Tout
remplacer » complète le tableau « Identifiants Meta par boutique » (la marque
y a sa ligne ; son compte publicitaire est le compte réseau).

**Mise à jour automatique** (bandeau au-dessus du tableau des identifiants) : le
cron relit le portefeuille toutes les heures (à la 37e minute ; ou toutes les 6 h /
24 h) et remplit les identifiants vides — ou les remplace tous si « Remplacer aussi
les identifiants saisis à la main » est coché — puis revérifie les connexions des
boutiques modifiées. Elle part aussi dès qu'un nouveau token est enregistré, et à la
demande (« Mettre à jour maintenant »). Le journal ne garde que les changements.
Réglages en base : `meta_ids_auto` (`mar_variable`, module `social`) (dernier passage :
`meta_ids_auto_dernier`).

## Ce que fait le serveur chez Meta

Le navigateur n'appelle **jamais** Meta. Référence complète des appels :
`docs/meta-api-reference.md`.

- **Assistant « Nouvelle publicité »** (écran Publicités Meta, 04/12/2026 ; `src/pubassistant.php`, écran
  `src/views/social/NouvellePub.tsx`). Il produit la même description de pub (`spec`) que l'ancien assistant
  (resté derrière « Mode avancé ») ; la création chez Meta reste `socAdCreate`. Ce qu'il ajoute :
  - `budgets` (part de chaque boutique, par jour ou au total) : chaque boutique a son budget, partagé entre ses
    ensembles de langue ; `repartition` = `egal`, `ventes` (au prorata du CA de caisse des 28 derniers jours, lu dans
    TFBuddy comme les ventes des campagnes : `statistics/sales/product-category-groups`, gardé 6 h ; illisible →
    parts égales, et c'est dit) ou `main` ;
  - `lienMode` : `webshop` (`https://webshop.atelierby.be/?shop={n° de caisse}`, `socWebshopUrl`), `produit`
    (la fiche du produit dans le webshop de la boutique : `&product=ID&open=product`), `page` ou `libre` (`link`) ;
  - `utmAuto` : `utm_source=facebook&utm_medium=paid&utm_campaign={opération}&utm_content={boutique}` (sinon
    `urlTags` saisis) ;
  - `media` : le visuel d'un dark post choisi sans post du module (médiathèque, photos du webshop) — image,
    carrousel (10 cartes) ou vidéo ;
  - `publics` : `abonnes` (aiment la Page), `visiteurs` et `acheteurs` (pixel, 30 jours), inclus ou exclus —
    publics enregistrés créés une fois par compte publicitaire (`{act}/customaudiences`, mémorisés
    `meta_publics`), mis dans `custom_audiences` / `excluded_custom_audiences`. Le fichier clients du CRM n'est
    **pas** proposé tant que le consentement RGPD n'est pas confirmé ;
  - `startTime` / `endTime` (07:00 / 22:00 par défaut), `descriptionNl`, `{boutique}` dans les textes (= `{ville}`) ;
    « Envoyer un message » part vers Messenger / WhatsApp (`app_destination`), pas vers une adresse.

  Routes : `GET|PUT|DELETE /pub/brouillon` · `POST /pub/liens` {spec} (lien et UTM de chaque boutique) ·
  `POST /pub/repartition` {shops, total, mode} · `POST /pub/controles` {spec} (erreurs, conseils et ok, chacun avec
  l'étape où le corriger : longueurs que Meta coupe — titre 40, description 30 bloquants, texte 125 en conseil —,
  visuel et taille, version NL obligatoire pour une boutique néerlandophone, lien vérifié en code 200 (adresse publique
  seulement), zones qui se chevauchent, dates, minimum de Meta, DSA) · `POST /pub/estimation` {spec}
  (`{act}/delivery_estimate` : taille du public, courbe de diffusion lue au budget de chaque boutique ; sans Meta,
  `source: module`) · `POST /pub/traduire` {message, headline, description} (proposition NL de la rédaction IA, à
  relire ; un texte qui perd une variable est écarté) · `GET /pub/publics`.

  Depuis le 01/01/2027, l'étape 1 s'ouvre sur « Par quoi commencez-vous ? » (pour qui, puis reprendre / copier /
  le community manager) : voir « Ce qui a changé le 01/01/2027 ».

- **Repost automatique** (écran « Repost automatique », `public/SA Repost.dc.html`, `src/repost.php` ;
  menu du Marketing : Réseaux sociaux › Repost automatique) — chaque nouvelle publication de la Page
  Facebook de la **marque** est reprise sur les Pages des boutiques cochées. Le cron (`repost`, toutes
  les 5 minutes, ou « Relire la Page de la marque ») lit `GET /{page de la marque}/published_posts`
  depuis l'activation (jamais l'historique, 3 jours au plus) ; une publication qui contient un mot
  exclu (`recrute`, `franchise`, `concours` par défaut, sans tenir compte des majuscules ni des
  accents), qui partage une autre publication ou qui n'a ni texte ni visuel est **exclue**, avec son
  motif. Une publication reprise devient un post du module (`rp-…`, type « Repost ») : même file,
  même calendrier, mêmes échecs, même relance. Facebook : **partager** = `POST /{page}/feed` avec
  `link` = le lien du post de la marque et le texte de la boutique au-dessus (`{ville}`,
  `{adresse}`, `{horaires}`, `{webshop}`) ; **copier** = le même visuel (photo, album) et le même
  texte, puis celui de la boutique ; une vidéo ou un lien ne se copient pas : ils sont partagés.
  Instagram n'a pas de repost : copie sur le compte de la boutique, seulement si les boutiques ont le
  leur (jamais en Instagram unique). Délai après la marque, plage horaire (hors plage : à
  l'ouverture suivante). Boutique par boutique : **automatique**, ou **le franchisé valide** dans son
  Calendrier (carte « Le réseau vous propose » : Publier sur ma Page / Refuser avec un motif) ; sans
  réponse dans le délai (1 à 24 h) : publié quand même, ou rien. L'écran (onglet Suivi) met une
  publication par ligne et une boutique par colonne, les chiffres, les échecs par boutique avec le
  motif de Meta et « Relancer » ; un clic sur une case donne le détail et « Reposter quand même »
  (refus, sans réponse, boutique pas visée), « Publier sans attendre » (à valider) ; « Retirer »
  supprime le repost des Pages des boutiques. Le réglage du moment est figé avec chaque publication.
  En tête du tableau, **À venir** : les posts de la marque pas encore sortis, avec ce que le repost
  en fera selon le réglage d'aujourd'hui — l'heure prévue dans chaque boutique automatique, « à
  valider » jusqu'à quand dans les autres, « par le post » pour les boutiques que le post vise déjà,
  exclu (et pourquoi), ou rien tant que le repost est en pause. Une prévision : c'est à sa sortie que
  le guet reprend le post. Deux sources : les posts programmés **dans le module** (« Créer un post »,
  ligne **Page de la marque** cochée — la file les connaît d'avance, bouton « Programmer un post de
  la marque », `?marque=1`), et ceux programmés par l'API sur sa Page (`scheduled_posts`, gardés
  2 minutes, relus par « Relire la Page de la marque »). **Meta ne donne à aucun accès de l'API les
  posts du planificateur de Business Suite** (sonde du 29/10/2026 sur la Page « L'Atelier by » :
  `scheduled_posts` vide, `promotable_posts` retiré, `feed` et `ads_posts` sans eux) : ceux-là
  n'apparaissent qu'à leur sortie.
- **Page de la marque dans « Créer un post »** — une ligne en tête du tableau des boutiques : le post
  (`marque: true`, canaux dans `ch.marque`) part aussi sur la Page Facebook de la marque, à l'heure
  dite, par la file (`mar_sa_publication`, boutique `marque`, canal `fb`), au nom de la marque et dans
  ses deux langues ; son Instagram, en Instagram unique, est le compte du réseau (une seule
  publication avec celle des boutiques). Le repost le reprend ensuite chez les boutiques, sauf chez
  celles que le post visait déjà (`data.direct` du repost, case « par le post »).
  Routes : `GET /repost?jours=`, `POST /repost/reglage`, `/repost/relire`, `/repost/relancer`
  `{source?, shop?}`, `/repost/forcer {source, shop?}`, `/repost/retirer {source}` ; espace
  franchisé : `GET /franchise/reposts`, `POST /franchise/reposts/repondre {source, accepter, motif}`.
  Réglage : `repost` (`mar_variable`, module `social`) ; dernier passage : `repost_guet` ; posts programmés lus :
  `repost_avenir`.
- **Posts** — file tenue par le backend (`mar_sa_publication`) : « Programmé » =
  en file à l'heure dite, étalée de `X / (n−1)` minutes par Page ; « Publier
  maintenant » = publié dans la requête. Variables `{ville}`, `{adresse}`,
  `{horaires}`, `{prix}`, `{produit_du_jour}` résolues boutique par boutique, dans
  la langue de la Page (bilingue : NL puis FR). Facebook : `/photos`, `/feed`
  (+ `attached_media`), `/videos`. Instagram : `/media` → `/media_publish`.
  Échecs remontés au calendrier avec le motif et le code Meta (190, 368, 2) :
  statut « Échec » ou « Partiel », bouton **Relancer** réel.
- **Montages Instagram** (écran « Créer un post », `public/montage.js`, dessinés
  dans le navigateur sur un canvas, aux couleurs et polices de la marque) :
  - *Carrousel panoramique* — un visuel large découpé en 2 à 10 images 1080 × 1350
    (4:5) ; la photo et le bandeau bordeaux traversent les découpes, le titre et la
    pastille prix restent entiers dans la 1re image (la seule visible sur le
    profil), les éléments du bandeau (séparés par « · ») sont répartis un par
    image. Publié en **un** post : carrousel Instagram (`is_carousel_item` ×n →
    `media_type=CAROUSEL` → `media_publish`), album Facebook (`/photos`
    `published=false` ×n → `/feed` + `attached_media`).
  - *Collage 4:5* — gabarits Duo, Trio, Quatuor en une image 1080 × 1350.
  - *Frise de grille* (franchiseur) — un visuel découpé en 3 posts qui forment une
    ligne du profil. Le profil recadre chaque post en 3:4 (1012,5 × 1350) : le
    visuel est dessiné sur la largeur visible et chaque tuile 1080 × 1350 déborde
    de 33,75 px sur ses voisines. Instagram : les 3 conteneurs sont préparés
    d'abord (un refus ne publie rien), puis publiés à la suite, tuile 3 → 2 → 1 ;
    les ids publiés sont notés dans le post (`frise.ig`), une relance ne republie
    pas une tuile en ligne. Facebook reçoit le visuel entier en une photo. Verrou :
    aucun autre post Instagram de la boutique dans la demi-heure avant et après
    (refus à l'écran et côté serveur, le post reste en brouillon avec le motif).
  Les images partent en pleine définition, sont écrites en fichiers par le serveur
  (`public/uploads/`) ; les réglages et les photos sources restent dans le post
  (`montage`) pour le rouvrir et le modifier.
- **Grille Instagram** (écran du même nom) — par boutique, le profil tel qu'il
  sera : les posts programmés (calendrier) au-dessus des 30 dernières publications
  relues chez Instagram (`GET /{ig_user_id}/media`, table
  `mar_sa_instagram_media`, cron horaire + bouton « Relire chez Instagram »).
  Contrôles : alignement de chaque frise (programmée ou déjà en ligne), posts « à
  valider » qui la décaleraient s'ils étaient refusés, demi-heure autour des
  frises. Glisser une case programmée sur une autre échange leurs créneaux.
  À droite de la grille, **les abonnés du compte sur 30 jours** (`GET /instagram/abonnes?shop=`,
  `socIgAbonnes` dans `src/vues.php`, lu en direct, rien en base) : abonnés, gagnés, net ;
  **courbe de l'évolution du total** (le total d'aujourd'hui moins les gains et pertes des jours
  suivants — tracée seulement si Meta donne les désabonnements), **gagnés / perdus jour par jour**
  (`follows_and_unfollows`, un jour par requête, toutes envoyées en un seul lot Graph `batch` ;
  repli : nouveaux abonnés seuls, `follower_count`) et **comptes touchés** (`reach`, jours
  incomplets chez Meta laissés en blanc). Jours de publication marqués, repère et infobulle au
  survol (`public/graphes.js`, moteur des graphiques partagé avec l'espace franchisé).
- **Dark posts** (pub uniquement) — dans « Créer un post », destination
  « Réservé à la publicité » : le post n'est jamais publié (statut « Dark post »,
  hors file, hors grille Instagram) et ouvre l'assistant des publicités. En
  « Dark post », la créa suit le format du post : image, carrousel (ordre fixe pour
  un panorama ou une frise) ou vidéo (`advideos` + `video_data`). Jusqu'à 3
  variantes A/B/C (visuel et/ou texte) : une créa et une pub par variante, résultats
  par variante dans le suivi. Après création, le serveur relit l'id du dark post
  (`effective_object_story_id`, `effective_instagram_media_id`) : liens, réutilisation
  dans une autre pub (« Sponsoriser un post existant », likes et commentaires
  cumulés), commentaires relus toutes les heures (`mar_sa_commentaire`), masquables
  depuis l'écran Publicités.
- **Post → modèle franchisé** — dans « Créer un post », « Enregistrer comme modèle
  franchisé » fige le visuel du post (studio, montage ou photos) et son texte en un
  modèle de l'espace franchisé (`visual.style = fixe`) : la boutique le publie sur sa
  Page à la date de son choix ({ville}, {adresse}, {horaires} remplis pour elle ;
  produit du post écrit en clair ; phrase libre de 90 caractères si ouverte ;
  validation au choix). Réglable ensuite dans Espace franchisé → Modèles.
- **Instagram unique du réseau** (`socIgUnique()`, src/instagram.php) — un seul
  compte Instagram (celui de la marque) pour toutes les boutiques : réglage
  `instagram_unique`, sinon automatique dès que la marque a son Instagram et
  qu'aucune boutique n'en a un autre. Un post qui coche Instagram pour une ou
  plusieurs boutiques part **une seule fois** sur ce compte ({ville} devient la
  liste des boutiques visées), la Grille Instagram n'a qu'une grille, les
  connexions Instagram des boutiques reprennent celle de la marque. Instagram est
  **réservé au franchiseur** : l'espace franchisé ne propose pas ce canal et n'en a
  qu'une vue en lecture (« Grille Instagram du réseau », `GET /franchise/instagram`,
  en direct chez Meta, avec au-dessus ce que le réseau y a programmé).
- **Calendriers des Pages et comptes Instagram** (`src/calendriers.php`, lecture
  directe, rien en base) — le Calendrier montre, à côté des posts du module, ce que
  chaque Page Facebook et chaque compte Instagram visibles du System User ont
  publié (ou programmé dans Meta Business Suite) sur la période affichée
  (`GET /{page}/published_posts`, `/scheduled_posts`, `GET /{ig}/media`), relu à
  chaque changement de mois et au bouton « Actualiser ». Une pastille par compte,
  avec sa photo de profil, sert de filtre (elle compte aussi les posts du module
  qui visent ce compte). Ces publications ne se modifient pas ici (lien vers Facebook
  ou Instagram, réactions, commentaires, partages), mais peuvent être supprimées ; elles
  ne sont jamais enregistrées ni mises en file ; celles faites par le module ne sont pas montrées deux fois.
  Supprimer (fiche du post, `POST /posts/supprimer`) : un post pas encore en ligne quitte le
  calendrier et la file ; un post publié est supprimé, au choix, aussi de Facebook
  (`DELETE /{post-id}`, token de la Page) et d'Instagram (`DELETE /{ig-media-id}`, permission
  `instagram_manage_contents` ; une frise : ses 3 publications), ou du module seul ; une
  publication faite hors du module est supprimée chez Meta. Tant que Meta refuse une
  suppression, le post reste au calendrier avec le motif par Page et par canal ; une
  publication déjà absente chez Meta compte comme supprimée. Un dark post se retire depuis
  l'écran Publicités. La fenêtre de confirmation signale les publicités actives du post.
  Ouvrir une publication lit ses chiffres en direct (`GET /meta/post-stats?id=&compte=`) :
  vues, personnes touchées, réactions, commentaires, partages, clics (Facebook) ou
  enregistrements (Instagram). Les vues demandent `read_insights` (Facebook) et
  `instagram_manage_insights` (Instagram) ; sans elles, la fiche le dit.
- **Contrôle** (maquette, `public/SA Controle.dc.html`, rien n'est envoyé ni
  enregistré) — les publications déjà en ligne sur les Pages des boutiques, lues
  en direct chez Meta sur 7, 30 ou 90 jours (comme le Calendrier), plus les posts
  publiés depuis l'espace franchisé ; aussi depuis la fiche d'un post publié dans
  le Calendrier (« Contrôler → »). Annotation au stylo ou au carré rouge
  (coordonnées en %, comme le contrôle des tâches du BO), grille de la charte,
  gravité, échéance, puis « Valider et envoyer par mail » avec l'aperçu du mail
  (visuel annoté, points numérotés). Verdicts gardés dans l'onglet seulement.
  L'envoi réel et l'enregistrement des verdicts restent à décider.
- **Contrôle des posts › Vérification du community manager** (10/12/2026, `src/verifcm.php`, écrans
  `ControleView.tsx` et `VerificationCm.tsx`, maquettes `docs/maquettes/verification-posts-cm/`) — le community manager
  de la marque relit les posts **de Trooper et du siège** (pas ceux des franchisés, ni les reposts, les publications lues
  chez Meta ou les dark posts) : une mission à chaque post émis, créé ou programmé, et une passe chaque semaine (d'office
  le lundi à 08:00) sur les posts programmés des 14 jours qui viennent ; une passe manquée est rattrapée pendant 6 h.
  Huit contrôles : logo, typographies, prix et promotions, dates et gammes, langue de chaque Page, photo, ton, liens et
  mentions externes. L'IA du module (clé « Rédaction IA ») ne juge que l'image hors gabarit, la netteté et l'orthographe,
  et propose le texte corrigé ; sans clé, ces contrôles restent « non vérifiés ». Mode **Conseiller** (d'office : le post
  garde sa date, rien n'est retenu) ; le mode **Bloquer** est retiré le 17/12/2026 : la vérification est pour
  information, plus aucun post n'est retenu à la publication, un « bloquer » déjà enregistré se lit « conseiller ».
  Depuis le 17/12/2026 l'IA reçoit aussi la fiche de chaque Page (adresse, heures d'ouverture), source officielle du
  magasin ; un écart est « signalé, à votre appréciation » (phrase de Trooper, rapport, courriel, export), le verdict
  écrit en couleur, sans badge. Sur l'écran du post : la carte « Vérification du community manager »
  (les contrôles, la correction avant/après, « Appliquer la correction » — le texte est remplacé et le post repart en
  vérification —, « Garder tel quel », « Revérifier ») et la carte « Mission de vérification ». Contrôle des posts a trois
  onglets : « Posts à contrôler » (l'écran d'avant), « Vérification automatique » (les réglages) et « Rapport de la
  semaine » (tuiles, tableau, export CSV ; `?onglet=auto|rapport`). Le rapport part aussi par e-mail après la passe, aux
  adresses du siège, par la boîte d'envoi commune de l'ERP. Trooper lit les missions (`GET /verifications`).
- **Contrôle des publications** (Boutiques, 10/12/2026, `src/horsmodule.php`, écran `HorsModuleView.tsx`) — les
  publications faites sur les Pages Facebook et les comptes Instagram **des boutiques** (jamais ceux de la marque) sans
  passer par le module. Un guet toutes les heures les lit depuis la date de départ et garde chacune avec sa capture
  (texte et image en base). **Le retrait automatique est éteint par défaut** : l'écran liste ce qu'il voit, rien n'est
  retiré tant qu'on n'allume pas « Retrait automatique » (une confirmation est demandée). Allumé, une publication est
  retirée 24 h après sa détection (délai de grâce réglable), avec le jeton de la Page ; un refus de Meta la laisse
  « Non retiré » avec le motif et « Réessayer ». Jamais retirés : les posts de la file du module, ce que le même compte
  publie à moins de 20 min d'un post du module, les posts diffusés par une pub du réseau et les boosts acceptés, ce qui
  précède la date de départ, les boutiques exclues ; le partage d'une publication de la marque est gardé d'office.
  Réglages : retrait automatique, délai de grâce, Instagram, date de départ. Sur la fiche : la capture, « Garder »
  (exception, avec un motif facultatif), « Retirer maintenant », « Voir l'e-mail de Trooper ». Après un retrait, le
  Cockpit (`POST /integration/social/publications-retirees`, jeton de service) ajoute une entrée au **fil du franchisé**
  (étiquettes « Mauvaise communication » et « Problème de communication », la capture en pièce, auteur « Trooper
  (automatique) ») et envoie au franchisé un **e-mail de Trooper** (FR ou NL selon la boutique, le consultant en copie,
  un bouton « Republier avec Trooper ») ; une seule fois par publication.
- **Suivi des boutiques** (`src/suivi.php`, lecture directe, rien en base) — par
  Page (et son Instagram) sur 7, 28 ou 90 jours : abonnés actuels
  (`followers_count`), gagnés et perdus par jour (insights `page_daily_follows_unique`
  / `page_daily_unfollows_unique`, repli `page_follows` ; Instagram `follower_count`,
  30 jours au plus), budget dépensé par jour (insights des comptes publicitaires au
  niveau pub, rapportés à la Page qui porte la pub), coût par abonné gagné, effet
  de la pub (abonnés par jour avec et sans budget) et classement. Permissions :
  `read_insights` et `instagram_manage_insights` pour l'historique ; sans elles,
  le total actuel et le budget s'affichent avec le motif.
  Dans l'espace franchisé, l'onglet **Suivi de ma boutique** (Mes réseaux) montre la même chose pour la
  seule Page de la boutique (`GET /franchise/suivi`, règle « Voir le suivi de sa
  boutique ») ; le compte Instagram, commun à tout le réseau, n'y est pas attribué.
- **Publicités** — l'assistant envoie sa description complète ; le serveur crée
  campagne → ad set → créa → pub, un jeu par compte boutique ou un jeu réseau
  (un ad set par boutique, pour lire les résultats boutique par boutique).
  Boutique bilingue : un ad set et une créa par langue (`targeting.locales`).
  Centres d'intérêt et langues résolus par Targeting Search, montants en
  centimes, position de la boutique (caisse, sinon adresse géocodée).
  Pause / reprise / arrêt / plafond appliqués chez Meta.
- **Campagnes déjà chez Meta** (`src/metacampagnes.php`) — bouton « Récupérer les
  campagnes Meta » (Publicités Meta, et depuis Opérations) et synchro horaire : chaque
  compte publicitaire du portefeuille (plus ceux de la marque et des boutiques) est
  relu — campagnes non supprimées (archivées : 13 derniers mois), ensembles, pubs,
  statistiques `date_preset=maximum` — et chaque campagne créée hors du module
  (Gestionnaire de publicités, agence…) devient une pub « Récupérée de Meta »
  (`meta-{campaign_id}`) : statut, budget (campagne, sinon somme des ensembles),
  plafond, dates (« en continu » sans fin), dépense, impressions, couverture, clics,
  CTR, CPC, CPM, répétition, vignette, lien vers le Gestionnaire. Boutique déduite
  de la Page de chaque pub (sinon du compte, sinon du nom). Les campagnes créées par
  le module ne sont jamais réimportées. Depuis l'écran : pause, reprise, arrêt et
  plafond (au niveau de la campagne Meta) et rattachement à une opération du module
  (sa dépense et ses résultats comptent alors dans le Retour sur opération). Une
  campagne disparue chez Meta passe « Arrêtée ». Les montants restent dans la devise
  du compte (affichée si ce n'est pas l'euro). Compte rendu du dernier passage :
  `meta_campagnes_import` (`mar_variable`, module `social`).
- **Formulaires de leads** — `POST /{page_id}/leadgen_forms` sur chaque Page ;
  nouvelle version = nouveau formulaire + archivage de l'ancien ; les pubs
  reçoivent une nouvelle créa avec le nouveau formulaire.
- **Synchronisation** (cron) — statut et dépense des pubs, leads
  (`GET /{form_id}/leads`), résultats de campagne. Le webhook `leadgen`
  (`/social/api/v1/social/webhook`) est prêt, mais l'app Meta n'a qu'une URL de
  webhook par objet Page, déjà utilisée par Brand Guard : le cron fait donc le
  rattrapage toutes les heures.
- **Liens du webshop** — variables `{webshop}` (le webshop de la boutique :
  `https://webshop.atelierby.be/?shop={n° de caisse}`), `{webshop_produit}` /
  `{webshop_produit:ID}`, `{webshop_categorie}` / `{webshop_categorie:ID}` et
  `{webshop_groupe:ID}`, résolues boutique par boutique dans le lien et dans le texte du
  post (`socWebshopUrl`, `src/publish.php` ; adresse de base : réglage `webshop_url`), aux
  paramètres que le webshop lit lui-même : catégorie `?shop=4&category=group:28`,
  sous-catégorie `…&sub=category:31000` (sans groupe : `category=category:31000`), produit :
  sa sous-catégorie + `&product={id}&open=product`, qui ouvre la fiche du produit (dépôt
  WebShop, branche `claude/wizardly-ritchie-irymdu` : le webshop lisait ces paramètres sans
  s'en servir). **Toggle « Ouvrir la fiche du produit »** sous le lien de Créer un post :
  décoché, la variable devient `{webshop_produit:ID:liste}` (ou `{webshop_produit:liste}`) et
  le lien garde `&product={id}` sans `&open=product` : on arrive sur la sous-catégorie, fiche
  fermée. « Garder par défaut » enregistre le choix (réglage `lien_fiche`, oui sans réglage).
  L'espace franchisé suit les mêmes variables et l'adresse `webshop_url`. Le groupe
  d'une catégorie et la catégorie d'un produit viennent du catalogue lu (`socWebshopPlan`).
  Magasin test (hors caisse) : la page du webshop sans boutique. Une boutique sans horaires :
  la phrase qui cite `{horaires}` disparaît (plus de « Ouvert . »). Boutons « Lien rapide »
  sous le champ Lien.
- **Générateur de visuel : recadrage, fond, illustration** — le format est choisi dans le
  générateur (Créer un post → Visuel composé, et le studio Posts Facebook) : Carré 1:1
  (1080 × 1080), Portrait 4:5 (1080 × 1350), Paysage 1,91:1 (1200 × 630, sans bandes sur
  ordinateur) ; l'image part aux dimensions choisies, Facebook n'a plus à la recadrer. En
  paysage, Épuré, Ruby et Noir passent en deux colonnes. Le **fond** se choisit dans la palette
  du design system (`DS_FONDS`, `public/ds-catalogue.js` : crème, beige, beige clair, blanc,
  abricot ; ruby, noir, pop-up, ambre foncé), dans le ton du style pour que le texte reste
  lisible (Plein cadre : le fond est la photo). Une **illustration** du design system
  (`DS_ILLUS`, catégorie Illustrations) se pose sur le visuel : position (9 repères + ↔ ↕),
  taille, trait d'origine ou recoloré dans la palette (`DS_TRAITS`, masque CSS ; « Auto » :
  abricot sur un style foncé). Le tout est gardé avec le post (`visual.v.format`, `fond`, `illus`).
- **Textes sur le visuel** — une promotion, un bundle ou une formule (« Sur le visuel » dans
  « Promotions, bundles et formules liés »), ou un texte libre (« + Texte »), posé sur la photo :
  forme (étiquette, pastille, bandeau, texte seul), police du design system (`DS_POLICES` :
  Vank, Gotham Medium, Gotham Light, Playwrite), couleur du texte et du fond dans la palette
  (`DS_FONDS`), taille, rotation, position (9 repères, ou glissé sur l'aperçu). Modèles
  d'étiquette : ceux du design system (`DS_ETIQUETTES`) et ceux enregistrés depuis le
  générateur (réglage `etiquettes_modeles`, `POST /parametres`, nettoyé par
  `socEtiquettesModeles`). Gardés avec le post (`visual.v.textes`) et exportés dans l'image.
  « Texte de l'offre » : le libellé de la promotion, du bundle ou de la formule, modifiable ; on
  en reprend tout ou le passage sélectionné (« → Texte », « → Sous-texte ») pour le badge.
- **Styles plein cadre** — en plus de « Plein cadre » : Plein · bandeau (bandeau ruby en bas),
  Plein · encart (encart crème arrondi), Plein · titre haut (titre en haut, prix en pastille
  ruby), Plein · filet (filet crème intérieur, titre et prix centrés en bas). La photo occupe
  tout le visuel ; fond : la photo. « Fondu sur la photo » règle l'intensité du dégradé sombre
  (0 à 100 %, 60 % = le dessin d'origine ; `visual.v.fondu`, variable CSS `--fade`).
  Un texte posé s'efface par son × (sur l'aperçu, au survol ou sélectionné, ou sur sa
  pastille dans la liste) ; le × n'est jamais dans l'image exportée.
- **Assistant de rédaction (Claude)** — dans « Texte du post » : « Proposer 3 textes » (FR/NL selon
  les boutiques), « Plus court », « Plus gourmand », « Plus urgent », titres pour le visuel,
  hashtags (marque + thématiques + `{hashtag_ville}`). Serveur seulement (`src/redaction.php`,
  `POST /redaction/proposer`) : clé `anthropic_api_key` (secrète, Paramètres → Rédaction IA &
  charte), modèle = réglage `ia_modele` ou le plus récent de la famille Opus accessible à la clé
  (Models API, relu chaque jour), sortie JSON imposée par schéma, effort moyen, repli serveur
  (`fallbacks: default`). Le prompt ne donne que les vraies données de l'écran et interdit d'en
  inventer. Pas de SDK : le module n'a pas de dépendance (curl, comme Meta et TFBuddy).
  **Relecteur** (« ✓ Corriger » sous le texte du post, « ✓ Corriger les textes » d'un formulaire de leads
  en brouillon ; `POST /redaction/corriger {textes: [{cle, langue, texte}], contexte}`) : orthographe,
  grammaire, typographie française, néerlandais de Belgique, et la charte (vouvoiement, emojis, mots à
  éviter), **sans réécrire** ; chaque correction est montrée avec sa raison et rien n'est remplacé avant
  « Appliquer » (un texte retouché entre-temps est gardé). Les variables `{…}` sont protégées : une
  correction qui en perd une est refusée pour ce texte.
- **Charte éditoriale et relecture** — réglage `charte_editoriale` (ton, vouvoiement, emojis au
  plus, mots à éviter, hashtags, accroche, signature) suivi par l'assistant et vérifié en direct
  sous le texte (emojis, mots à éviter, tutoiement, accroche trop longue, points d'exclamation,
  capitales, prix du texte ≠ prix de vente, place du lien).
- **Offres exactes** — « Utiliser » ajoute au texte le libellé de l'offre et sa mention tirée de
  l'API (« Offre valable du … au …, à Halle et Wavre. », NL aussi) ; le post garde l'offre
  (`offre`). Avant de publier et au moment de publier (file), `socVerifierOffres` relit TFBuddy :
  prix de vente du produit choisi changé, promotion plus active, hors de ses dates ou pas valable
  dans la boutique → publication arrêtée (« Publication bloquée, offre à revoir : … »). TFBuddy
  injoignable : rien n'est affirmé, la publication suit son cours.
- **Idées de posts · ce qui marche** — en tête de « Créer un post » (nouveau post, en ligne ;
  `src/recommandations.php`). **Idées** (`GET /idees`) : promotion active (TFBuddy) sans post
  depuis 30 jours, opération du Marketing du BO en cours ou dans les 3 semaines sans post ni
  publication rattachée, gamme qui commence dans les 3 semaines, et le créneau creux de chaque
  boutique (BO, `GET /api/cockpit/creux`, lecture seule, cookie du cockpit transmis, gardé 6 h
  dans `creux_cache`). « Créer ce post » préremplit boutiques, date et heure, opération, offre
  (libellé et mention), élément du catalogue et l'**objectif** donné à l'assistant de rédaction
  (champ modifiable sous ses boutons). Une source muette est nommée, les autres suivent.
  **Ce qui marche** (`GET /recommandations`, `?cache=1` : l'analyse gardée seulement,
  `?forcer=1` : relire) : les publications des 90 derniers jours de toutes les Pages et de tous
  les comptes Instagram (celles du module comprises), chacune rapportée à l'habitude de son
  compte — indice = (interactions + 1) / (médiane du compte + 1), interactions = réactions +
  commentaires + partages —, groupées par jour, créneau, type, longueur du texte, prix ou promo,
  question, emoji, lien, réseau, style et format du visuel. Un groupe parle à partir de 4
  publications, un écart à partir de ×1,3. Le meilleur jour et le meilleur créneau donnent
  « Programmer samedi à 09:15 ». Seuls les agrégats sont gardés (`reco_cache`, 12 h). Les
  tendances du texte (longueur, question, emoji, prix, lien) sont données à l'assistant.
  « Créer ce post » repart d'un post vierge (confirmation si le post en cours a déjà du contenu) ;
  5 idées affichées, les autres sur demande.
- **Aperçu téléphone, story, grille** — l'aperçu de Créer un post a quatre vues : Facebook,
  Instagram, **Story** (l'interface d'Instagram — barre de progression, compte, champ « Envoyer
  un message » — posée par-dessus le visuel 9:16, sans gêner le glisser des textes ; un visuel
  d'un autre format propose « Passer le visuel en Story 9:16 ») et **Grille** (le profil
  Instagram : ce post, recadré en 3:4, parmi les posts programmés et les publications en ligne
  relues par Grille Instagram, `GET /instagram/grille`). « Téléphone » met l'aperçu dans un
  cadre de téléphone, à la taille réelle de son écran.
- **Vidéo animée (9:16)** — le visuel rendu en story, fondu d'entrée et léger zoom, 6 s,
  enregistré par le navigateur (canvas + MediaRecorder). En **H.264** (Chrome, Edge à jour),
  « Publier la vidéo à la place de l'image » l'envoie avec le post : reel Instagram, vidéo
  Facebook (l'image reste la vignette du calendrier). Sans H.264 (VP9, WebM : refusés par Meta
  pour un reel), elle se télécharge seulement.
- **Vidéo importée** — lue en `data:` comme les photos (45 Mo au plus) : le serveur l'écrit
  sous `uploads/` et Meta la télécharge. Elle s'ajoute dans tous les modes (bouton « Vidéo », ou
  « Importer » avec les photos du téléphone ou de l'ordinateur) et depuis la **médiathèque**, qui range
  aussi les vidéos (vignette tirée de la première seconde) : le post passe alors en « Photos telles
  quelles » (une vidéo ne se compose pas dans un visuel), une photo sert de couverture. La vidéo d'un
  post revient avec lui à la réouverture. Auparavant gardée en adresse `blob:`, locale au
  navigateur, elle ne pouvait pas être publiée.
- **Détourage des photos** — bouton ✂ sur chaque photo du post (`POST /media/detourer`,
  `src/detourage.php`) : remove.bg retire le fond, la photo devient un PNG transparent posé
  « détouré ». Clé `removebg_api_key` (secrète, Paramètres → Rédaction IA & charte) ; image
  acceptée : `data:`, photo du catalogue du webshop ou fichier du module ; rien n'est gardé
  côté serveur. Crédits épuisés, clé refusée : message clair.
- **Verdict A/B des variantes** — à chaque relecture des pubs (`socAdsSync`), `socAbVerdict`
  compare la variante au meilleur taux de clic à chacune des autres (test de deux proportions,
  unilatéral) : « trop tôt » sous 500 impressions ou 20 clics par variante, « gagnante » à 95 %
  face à toutes, « devant sans certitude » à 80 %, sinon « pas d'écart net » (`ads[].ab`,
  affiché sous « Résultats par variante » dans Publicités).
- **Story 9:16** — quatrième format (1080 × 1920, stories Facebook et Instagram). Le haut et le
  bas (≈ 250 px, consigne de Meta) sont couverts par l'interface d'Instagram : en story, chaque
  style se resserre au centre (`.pf-root`, bandes de `--sh` = 200 px) ; le fond, la photo plein
  cadre, son dégradé, le bandeau ruby, le filet et la colonne du Duo restent bord à bord
  (`.pf-bleed`, `.pf-bas`, `.pf-cadre`, `.pf-colonne`).
- **Contrôle du visuel** — sous le format, relu en direct sur l'aperçu (`controle()` du studio,
  exposé par `onApi`) : texte qui dépasse du visuel (**bloque** la publication, pas le
  brouillon) ; contraste texte/fond sous 3:1 ; texte dans les zones recadrées (interface de la
  story, grille 3:4 du profil Instagram pour un carré) ; texte de moins de 20 px ; photo trop
  petite pour la place qu'elle prend (floue) ; fondu sous 25 % en plein cadre ; pas de logo.
- **Modèles de visuel** — « Enregistrer ce visuel comme modèle » garde le style, le format, le
  fond, le logo, le fondu, l'illustration, les textes posés et les mentions affichées, jamais le
  produit, le titre, le prix ni la photo (réglage `visuels_modeles`, `POST /parametres`, nettoyé
  par `socVisuelsModeles` : valeurs sur liste blanche, illustration du design system seulement,
  30 modèles au plus). Un clic sur la pastille l'applique au post en cours.
- **Kit multi-format** — « Télécharger le kit (4 formats) » : le même visuel en carré, portrait,
  story et paysage, aux dimensions de Meta, dans un zip (`nom-kit.zip`, JSZip 3.10.1 MIT
  embarqué dans `public/vendor/`, chargé au premier clic).
- **Couleur de chaque texte** — dans « Textes sur le visuel », une pastille à côté de chaque
  texte (surtitre, nom du produit, phrase, prix, unité, offre, sous-texte de l'offre, site) ouvre
  la palette de la marque (`DS_FONDS`, plus le gris) ; « A » = la couleur du style. Gardé avec le
  post (`visual.v.couleurs`, la phrase dans `phraseColor`) et dans les modèles de visuel ; tous
  les styles et formats (classes `pf-t-…` sur les textes, variables `--c-…` posées par
  `applyTheme`). « Tout en automatique » rend les couleurs du style. Le contrôle du visuel
  signale un contraste trop faible. **Un clic sur un texte de l'aperçu** ouvre aussi sa couleur,
  juste sous l'aperçu (`onTextPick`) ; le texte choisi y est entouré, jamais dans l'image exportée.
- **Logo du visuel** — selon le style, ou au choix : Foncé (`img/logo.png`, apostrophe dorée),
  Clair (`img/logo-white.png`), ou recoloré dans la palette (noir, ruby, abricot, crème : masque
  CSS sur le logo blanc ; `DS_LOGOS`). Gardé avec le post (`visual.v.logo`).
- **Texte du lien** — le lien publié suit un texte d'introduction : « Commandez ici 👉
  https://… » (`socMessage`). Meta n'accepte pas de lien caché sous un mot dans le texte d'une
  publication : l'adresse reste visible juste après ce texte. Le texte se règle par post (champ
  « Texte du lien », FR/NL) et par défaut (« Garder par défaut » → réglage `lien_texte`). La
  variable `{lien}` le place dans le texte ; les textes proposés par le catalogue la mettent en
  dernière ligne. Sans `{lien}`, il est ajouté à la fin d'un post avec photo ou vidéo (sans média,
  Facebook fait une carte cliquable du lien). Instagram : un lien de légende n'est pas
  cliquable, `{lien}` disparaît.
- **Espace franchisé aligné** — « Opérations du réseau » (`GET /franchise/operations`) :
  chaque campagne du Marketing où figure la boutique, avec ce qui y est rattaché en
  lecture seule (posts du module, publications de sa Page et de l'Instagram du réseau
  relues chez Meta, publicités) et ses métriques (budget dépensé, portée,
  impressions, interactions, vues vidéo, ventes et CA additionnel estimés,
  tickets, quantités, coût par ticket gagné, objectif à sa part du budget). Les clics
  ne sont pas montrés dans l'espace boutique : ni ici, ni dans les publicités en cours,
  ni dans la fiche d'une publication, ni dans les avis Google (clics sur le lien d'avis) —
  l'API franchisé ne les envoie pas. Les modèles franchisés
  portent une opération et un lien (webshop de la boutique, produit, catégorie) : le
  post de la boutique en hérite ; dans « Publier », la boutique garde ou retire ce lien,
  ou choisit son webshop — jamais un lien libre. Le calendrier franchisé montre
  l'opération de chaque post.
- **Ciblage** — une pastille on/off par boutique dans « Créer un post » (Toutes = tout le réseau).
- **Opérations** (`src/operations.php`) — ce sont les campagnes commerciales du
  Marketing du BO, lues en direct par son API (adresse : Paramètres → API Marketing,
  par défaut `http://127.0.0.1/consulant_bo/api/v1/marketing`). Une boutique du
  Marketing (code `erp-N`) est la boutique N du module ; une campagne « réseau »
  sans boutique choisie vise tout le réseau. Produits = articles de l'offre,
  objectif = premier levier chiffré, budget par boutique = budget local. Le module
  ne les crée ni ne les modifie (bouton « Créer dans le Marketing du BO ↗ ») : il y
  rattache ses posts et ses publicités (`bo-{id}`) et en calcule le retour.
  Rattacher (`POST /operations/rattacher {kind: post|ad, id, operation}`) : depuis la
  fiche d'un post du Calendrier (sélecteur « Opération », posts du module comme
  publications déjà en ligne sur les Pages), depuis une publicité (Publicités Meta),
  ou depuis l'opération (panneau « Rattacher » : posts et pubs de la période, à
  cocher). Post du module et publicité : leur champ `campaign` ; publication lue
  chez Meta : le lien seul, table `mar_sa_rattachement`.
- **Plan de posts d'une campagne** (`src/plan.php`, panneau de l'opération) — durée (toute la
  campagne, 1 à 8 semaines ou dates choisies ; jamais avant demain), réseaux et rythme par semaine
  (Facebook + Instagram — le même post —, Facebook seul, Instagram seul, stories) et un mix
  préétabli de sujets (équilibré, lancement, promotion, notoriété) → la liste des posts : chaque
  semaine les meilleurs jours de « Ce qui marche » (indice du jour, pas deux jours de suite sur un
  réseau, pas deux posts le même jour sur un même fil quand la semaine le permet), à l'heure des
  bonnes publications du meilleur créneau (09:00 sans statistiques), les sujets au prorata du mix
  et entrelacés, les annonces en première semaine et les rappels en dernière, le format du sujet
  (photo, carrousel, reel, story) et son type de post. `GET /campagnes/plan` (options),
  `POST /campagnes/plan/proposer {du, au, rythme, mix}` (rien n'est écrit), `POST
  /campagnes/plan/creer {campagne, …, remplacer}` : des **brouillons** rattachés à la campagne,
  sur ses boutiques, avec le sujet et le format (`plan`) — jamais en file de publication ;
  `remplacer` retire d'abord les brouillons d'un plan précédent restés vides (ni texte ni visuel).
- **Retour sur campagne** — CA additionnel = CA des produits de la campagne
  pendant la période − moyenne des mêmes jours sur les 6 semaines précédentes
  (**estimation**, affichée comme telle).

## Google : fiches des boutiques, Google Ads, Google Analytics 4

`src/googleapi.php` est le seul point du module qui parle aux API Google (les avis lus par Google Places
restent ceux du BO, `src/google.php`). Un seul compte Google, autorisé une fois : l'ID du client OAuth, sa
clé secrète et un jeton de rafraîchissement, saisis dans **Paramètres → Google** (`POST /parametres/google`,
les deux derniers secrets) ; le jeton d'accès se redemande à Google. Google Ads n'a plus de jeton
développeur (9 septembre 2026) : l'accès suit le projet Google Cloud du client OAuth.

- `POST /google/connexion/verifier` : le compte, les autorisations accordées et un premier appel à chaque
  API (fiches, Ads, Analytics), avec la raison de ce qui attend encore un accès chez Google ;
- `POST /google/decouvrir` : les fiches (Business Profile), comptes Google Ads et propriétés GA4 du compte ;
- `POST /google/ids` : le rattachement — par boutique sa fiche et son compte Ads, pour le réseau son compte
  Ads et la propriété GA4 du webshop. La fiche proposée est celle dont l'identifiant Google est celui de la
  Réputation digitale du BO, sinon celle dont le nom cite la boutique ;
- `POST /google/deconnecter` : le jeton est révoqué chez Google et oublié.

Les démarches chez Google (projet, API à activer, consentement, client OAuth, jeton, accès à demander) :
**docs/GOOGLE.md**.

## Espace franchisé (`/social_franchisee`)

**Ce qui a changé le 17/12/2026** (maquettes `docs/maquettes/magasin-sans-instagram/`,
`docs/maquettes/editeur-unique-magasin/`) :

- **Le magasin sans Instagram** : l'espace boutique ne parle plus que de la Page Facebook du magasin. Plus de canal
  Instagram dans « Créer un post », plus de compte Instagram au calendrier, dans les vues et le boost ; les pages
  **Messages privés** et **Grille Instagram** sont retirées (un ancien lien ouvre le calendrier ; un onglet pas
  rechargé reçoit 403 « Rechargez la page »). Les messages privés ne sont plus confiés aux boutiques : le réseau les
  compte tous. Le siège garde Instagram. Ce qui est dit plus bas d'Instagram pour l'espace boutique décrit l'état
  d'avant.
- **Un seul éditeur de posts** : « Créer un post » du magasin est l'éditeur de Trooper du siège, bloqué sur le magasin
  et sa langue (lus dans la session), sur sa seule Page Facebook (Instagram refusé), avec son calendrier, ses places et
  le dark post ; les règles du réseau s'appliquent à la programmation. Il remplace l'ancien community manager de
  l'écran (« Avec le community manager », plus bas) ; l'audit Google reste. « Préparer mes posts » du dashboard du
  magasin y mène.

Un outil de communication et de marketing pour chaque boutique, entièrement cadré
par le franchiseur (écran **Espace franchisé** du module, dans le rail) :

- **La boutique voit** son calendrier (ses posts et ceux du réseau qui la
  concernent), ses promotions, les campagnes du réseau où elle figure et leurs
  résultats pour elle — jamais les autres boutiques.
- **Elle publie uniquement depuis les modèles ouverts** : texte FR/NL, titre et
  visuel figés (style du studio, mention) ; elle ne remplit que les champs que le
  modèle ouvre — un produit de *son* catalogue (API TFBuddy), une remise bornée,
  une offre d'une liste, un prix promotionnel, une période, une phrase courte (sans
  lien, @ ni #), sa photo. L'écran franchiseur montre le visuel exact obtenu.
- **Règles du réseau**, vérifiées par le serveur : espace ouvert ou fermé, validation
  (toujours / selon le modèle / jamais), posts par semaine, délai minimum, horizon,
  jours et heures de publication, canaux, remise maximale, durée maximale d'une
  promotion, ce que la boutique peut voir. Les posts « à valider » arrivent dans le
  calendrier du franchiseur ; un refus est motivé et la boutique voit le motif.
- **Accès par l'ERP, sans connexion propre à l'espace** : pas de page de connexion,
  ni compte, ni code d'accès. Le gérant entre depuis l'ERP, où il est déjà connecté :
  l'ERP rend ses boutiques par le point d'accroche `franchise_session` de
  `config/hote.php` (voir `docs/INTEGRATION-ERP.md`), et le lien qu'il ouvre porte la
  boutique (`/social_franchisee/calendrier?shop=4`) — une boutique qui n'est
  pas à lui est refusée. Sans session de l'ERP, l'espace affiche « Ouvrez votre espace
  boutique depuis l'ERP ». Seul autre accès : « Voir comme cette boutique » (écran
  franchiseur), un aperçu dans un cookie signé limité à une boutique, qui se ferme
  depuis l'espace (« Fermer l'aperçu »). **En attendant l'ERP** (pas de
  `franchise_session` configuré), la règle « accès ouvert » (`accesLibre`, écran
  Espace franchisé → 3 · Accès) ouvre l'espace **sans connexion sur les boutiques
  cochées** : chaque lien `?shop=` ouvre la sienne, `/social_franchisee/` arrive sur la
  première, une boutique non cochée est refusée (l'écran le dit, sans se rabattre sur
  une autre) ; dès que l'ERP est branché, elle ne joue plus. L'ancienne table `social_acces_franchise`
  (codes d'accès) n'est plus créée ni lue ; une base qui l'a encore peut la garder.
- **Des adresses propres, sans « .dc.html »** : `/social_franchisee/calendrier`, `publier`,
  `operations` (Opérations du réseau), `instagram` (grille) — réécrites vers les fichiers par
  `franchisee/.htaccess` (mod_rewrite ; en local : `php -S … -t DEST bin/franchisee-router.php`).
  `bin/franchisee-build.sh` les active (`propres: true` dans `config.js`, 4ᵉ argument `0` pour un hôte
  sans réécriture : les liens restent alors en `.dc.html`). Les anciennes adresses en `.dc.html`
  restent valables (liens de l'ERP, favoris) et s'affichent sous leur nom propre au chargement.
- **La boutique est dans l'adresse** : chaque lien de l'espace porte `?shop=<id>`
  (ex. `calendrier?shop=4`), l'adresse du navigateur l'affiche toujours
  (ajoutée ou corrigée au chargement). Le calendrier y ajoute sa vue, sa date et la publication ouverte
  (`&vue=semaine&date=2026-10-15&post=mfb-…`) : un lien partagé rouvre le même écran.
- **Mes réseaux (ex-« Mon calendrier ») est un menu déroulant** (`FNav.dc.html`, déplié sur ses pages,
  replié ailleurs, ouvert ou fermé à la main et gardé par le navigateur) **et une rangée d'onglets**
  (`FOnglets.dc.html`) : **Calendrier**, **Vues et abonnés** (si « voir les vues et les abonnés » est
  ouvert), **Suivi de ma boutique** (si « voir le suivi » est ouvert) et **Créer un post**.
  Calendrier, vues et suivi changent sans recharger la page (`calendrier?vue=analyse&jours=28`,
  `?vue=suivi&jours=28`) ; l'ancienne adresse `Suivi.dc.html` y mène.
  « Mes promotions » est retiré du menu : les posts et promotions de la boutique sont au
  calendrier (l'ancienne adresse `Promotions.dc.html` ouvre sa vue liste) et ceux à
  valider ou refusés se signalent par la pastille de « Mes réseaux ».
  Le suivi superpose, jour par jour, le budget publicitaire, les **publications de la
  Page** (points bleus : lues chez Meta et parties de l'espace) et les abonnés gagnés /
  perdus, avec deux constats (jours avec / sans publicité, jours avec / sans
  publication) ; un clic sur un jour l'ouvre au calendrier, en semaine. Chaque jour où
  l'on peut encore publier (délai, horizon, jours ouverts) a son « + » : « Créer un
  post » s'ouvre à cette date (`publier?date=…`).
- **Vues et abonnés** (`GET /franchise/vues?jours=7|28|90`, `src/vues.php`, règle `voirAnalyse`,
  lu en direct chez Meta, rien en base, sans le budget publicitaire) : pour la Page de la boutique
  et son Instagram (celui du réseau en Instagram unique, signalé comme tel), sur les 7, 28 ou 90
  derniers jours jusqu'à hier — indicateurs (vues, abonnés, publication la plus vue), **courbe des
  vues de la Page jour par jour** (insights `page_media_view`, repli `page_impressions` puis
  `page_views_total`, dites alors « visites ») avec les jours de publication marqués,
  **Instagram : comptes touchés jour par jour** (`reach`, 30 jours au plus) et vues de la période
  (`views`, par tranches de 30 jours), **vues par publication** (barres, les plus vues d'abord, lues
  avec la liste par `insights.metric(…)`, sinon une à une ; un clic ouvre la publication),
  **abonnés de la Page : évolution** (le total d'aujourd'hui moins les gains et pertes des jours
  suivants), **gagnés / perdus par jour** (barres de part et d'autre de la ligne de base) et
  **nouveaux abonnés Instagram par jour**. Une série par graphique, sur un seul axe ; au survol,
  un repère commun à tous les graphiques et l'infobulle du jour ; un clic ouvre ce jour au
  calendrier, en semaine. Constats (meilleur jour, effet d'une publication, meilleur jour de la
  semaine), tableau des chiffres jour par jour. Motifs lisibles quand Meta ne partage pas un
  chiffre, sans détail technique ; rien des autres boutiques.
- **Onglet Calendrier = calendrier Meta de la boutique** (`GET /franchise/calendrier?du=&au=`,
  `src/franchise.php` → `socCalendriersLire` limité à ses comptes) : les publications de
  *sa* Page Facebook (et de son Instagram, ou de celui du réseau en Instagram unique si
  « voir les posts du réseau » est ouvert), lues en direct chez Meta pour la période
  affichée, y compris celles faites dans Meta Business Suite et ce qui y est programmé,
  à côté de ses posts et de ceux du réseau. Vues Mois / Semaine / Liste, une pastille par
  source avec la photo de profil (filtre), indicateurs (publications et réactions de sa
  Page), fiche avec réactions, commentaires, partages et — à l'ouverture — vues,
  personnes touchées, sans les clics (`GET /franchise/calendrier/stats`, refusé pour une
  publication qui n'est pas à ses comptes). Rien des autres boutiques, ni le détail
  technique des erreurs Meta ; rien n'est copié en base.
- **Grille Instagram** (retirée le 17/12/2026, voir plus haut ; `instagram`, fichier `Instagram.dc.html`, `GET /franchise/instagram?shop=`) : comme
  la Grille du franchiseur, en lecture seule — le profil (photo, abonnés) et ses 30
  dernières publications lues en direct (j'aime, commentaires, frises publiées), et
  au-dessus, du plus récent au plus ancien, ce qui y est programmé (une frise = 3 cases,
  ses posts « à valider » signalés). Compte du réseau en Instagram unique, sinon celui
  de la boutique. À droite, les mêmes graphiques que la grille du franchiseur (évolution des
  abonnés, gagnés / perdus, comptes touchés ; `GET /franchise/instagram/abonnes`, règle
  `voirAnalyse`) et les **interactions des 12 dernières publications** (j'aime + commentaires,
  moyenne et part des abonnés ; un clic montre la publication dans la grille).
- **Format et répétition** (Publier) : **Post (fil)**, **Story seule** (le visuel en 9:16 part en story sur
  la Page et l'Instagram de la boutique, 24 h, ni texte ni lien) ou **Post + story** (le post dans le fil,
  puis la même création en story à la même heure : l'écran exporte deux visuels, celui du fil et celui de
  l'onglet « Story » de l'aperçu). Côté file (`src/publish.php`) : canaux `fb_story` (la photo non publiée,
  puis `/{page}/photo_stories`) et `ig_story` (`media_type` STORIES, puis `media_publish`), à côté de `fb` /
  `ig` ; le serveur refuse une story dont le visuel n'est pas en 9:16 (`sfFormatStory`). **Post récurrent** :
  chaque jour, chaque semaine, toutes les 2 semaines ou chaque mois, de 2 à `recurrenceMax` fois (règle du
  réseau, 8 par défaut, 0 = fermé) : une occurrence par date, chacune un post à part (validée, publiée,
  annulée séparément) lié aux autres par `serie` ; chaque date suit les règles (horizon, jours, heures,
  quota de sa semaine, dates de la promotion utilisée), l'écran les liste et marque celles qui sortent des
  règles ; une promotion datée ne se répète pas. Au calendrier : « Annuler cette date » ou « Annuler toute
  la série » (les dates encore à venir). Règles du franchiseur : « Publier en story » (`story`) et « Post
  récurrent : au plus N fois » (`recurrenceMax`).
- **Le community manager de Troop** (« Créer un post », mode « Avec le community manager », 04/12/2026,
  `src/assistant.php`) : son cerveau vit dans Troop (consultant_BO, `trooper/src/boutiques.php`), appelé de serveur à
  serveur (réglage `troop_boutiques_api`, défaut `http://127.0.0.1/trooper/api/boutique.php` ; jeton
  `erp_jeton_service`). Il demande combien de posts (1 à 9) et quels jours (calendrier de trois semaines : jours, délai,
  horizon et places du quota du réseau), propose un post par jour (modèle ouvert sans photo à déposer, produit du
  catalogue, offre dans les bornes, heure), que le module relit contre les règles avant de les montrer ; son humeur
  (portrait et ton) suit la jauge du community manager de Troop (bilan de la semaine : posts PUBLIÉS sur 7 jours, à
  traiter, en retard, note Google). Il parle (voix de Troop) et on lui répond par écrit ou à la voix (dictée). Budget :
  100 € par boutique et par mois montrés, réglés dans le back office de Troop (coefficient : le coût réel en est une
  part). « Modifier » ouvre un éditeur dans la carte (produit, offre, dates, heure, phrase, photo ; le modèle ne change
  pas), le pas-à-pas complet reste à un clic. Programmer passe par `POST /franchise/posts`. Recette :
  `TroopCm::$transport` simule Troop.
- **Pas de validation du réseau** pour les posts des franchisés (décision du 04/12/2026, « ni par Trooper, ni par
  modèle ») : règle `validation` à « jamais » par défaut, et passée une fois à « jamais » sur les règles déjà
  enregistrées (`sfValidationDecision`, noté `franchise_validation_041226`) ; le franchiseur peut la rouvrir.
- **Promotions, bundles et formules du produit** (Publier, `GET /franchise/catalogue/offres?produit=`,
  `sfOffres`) : dès qu'un produit est choisi, celles de TFBuddy qui visent le produit ou sa catégorie
  et valent dans la boutique (comme « Créer un post » du franchiseur), avec leur portée et leurs dates.
  « Utiliser » met l'offre sur le visuel (à côté du prix) et, à l'envoi, le serveur la relit (jamais
  prise telle quelle de l'écran), ajoute au texte son libellé puis sa mention (« Offre valable du … au
  …, à Halle. », NL : « Aanbod geldig … »), avant la ligne du lien, et garde `offre` sur le post : à
  la publication, `socVerifierOffres` la revérifie (toujours active, dans ses dates, valable dans la
  boutique), sinon la publication s'arrête. Modèle « offre spéciale » : la promotion du réseau remplace
  l'offre de la liste et ses dates la période ; modèle à remise ou à prix promo : il garde la sienne
  (la promotion du réseau se publie avec un modèle sans remise). « Poser sur la photo » la pose en texte.
- **Publier** reprend le générateur dans le cadre du modèle : la **photo du webshop**
  du produit (Cloudflare R2, rapatriée par `GET /franchise/media/webshop` pour que le
  visuel s'exporte), **détourée par défaut** (04/12/2026 : `GET /franchise/media/webshop/detouree`,
  remove.bg avec la clé du réseau, gardée dans `uploads/detourees/` : une photo, un crédit, une
  fois ; sans clé, la photo garde son fond), la même avec son fond, l'illustration du catalogue
  ou sa photo (si le modèle l'ouvre) ;
  et, si la règle « Personnaliser le visuel » est ouverte (`persoVisuel`, par défaut oui),
  **tous les réglages du visuel de « Créer un post » du franchiseur** (section « Visuel ·
  tous les réglages ») : photos ajoutées (import, médiathèque du design system) et leur
  zoom / cadrage, **modèles de visuel du réseau** (`visuels_modeles`), format (carré,
  portrait, story, paysage), contrôle du visuel, fond et fondu, logo, illustration,
  **textes posés** (modèles d'étiquette du design system et du réseau, forme, police,
  couleurs, position, taille, rotation), les **26 styles** (photo unique et montages),
  le contenu, l'affichage et la **couleur de chaque texte** (aussi par un clic sur le
  texte dans l'aperçu) et la police de la phrase. Le visuel part de celui du modèle (avec
  le produit, le prix, l'offre saisis) ; « Revenir au visuel du modèle » annule les
  réglages. Le texte du post reste celui du modèle ; l'aperçu dans le fil Facebook, Instagram
  (si le post y part) ou **dans un téléphone** ; et **le jour choisi** : ce qui est déjà
  prévu sur sa Page (posts de l'espace, publications lues chez Meta), avec une alerte à
  moins de 2 h d'un autre post.
- Démonstration : `/social_franchisee/?demo=1`.
- **Trooper, le community manager** (04/12/2026, `src/trooper.php`) : « Créer un post » s'ouvre sur lui quand le modèle
  du réseau `fp-trooper` (« Avec Trooper », posé une fois par `sfSeed`) est ouvert. Il propose les posts de la semaine
  depuis les gammes de saison de la boutique (périodes de TF Buddy), les promotions du réseau, les opérations, la caisse
  du mois dernier et le calendrier ; il écrit les textes (IA si configurée, sinon textes simples), lit les liens Instagram
  ou Facebook que la boutique lui partage, et l'écran dessine tous les visuels (ses modèles, le visuel des posts du
  réseau, les gabarits chiffre) et l'affiche A4. Le post part par `POST /franchise/posts` avec `fp-trooper` : toutes les
  règles ci-dessus, un texte par date pour une série. Routes : `docs/API_REGISTRY.md` §16 ; Troop lit les liens par
  `GET /integration/liens`.
- **Le budget pub de Trooper** (04/12/2026, `src/pubposts.php`, table `mar_sa_pub_post`) : à l'étape « Quand », Trooper
  propose trois budgets (« Sans pub » et deux pubs calculées par Troop selon ce qui reste du budget du mois de la
  boutique : 500 € montrés, 100 € réels, pub et jetons de Trooper compris). L'estimation de chaque budget est celle de
  Meta pour la boutique. Le montant est engagé chez Troop à la programmation ; le cron lance la pub (Notoriété, compte
  publicitaire du réseau, rayon autour de la boutique, Facebook seul) quand le post est publié, au taux de la BCE dans
  la devise du compte, et rend le budget si le post ne part pas ou si Meta refuse la pub. Fermé dans un espace ouvert
  sans l'ERP (lien libre : n'importe qui dépenserait l'argent du réseau).

## Transport dans l'ERP

Le module se déplace d'un bloc (tables `mar_sa_*`, `src/`, `public/`, `franchisee/`,
`bin/`). Ses six liens à l'hôte — base, session, utilisateur, journal, boutiques,
session des franchisés — se remplacent dans un seul fichier, `config/hote.php`
(modèle : `config/hote.example.php`), sans toucher au code. Mode d'emploi complet :
**`docs/INTEGRATION-ERP.md`**.

## Mode démonstration

Si l'API ne répond pas (ou avec `?demo=1`), les écrans tournent sur les données
d'exemple de la maquette, dans le navigateur, avec un bandeau « Mode
démonstration ». Rien n'est alors envoyé à Meta.

## Écran intégré dans une autre application

Avec `?embed=1`, un écran du module s'affiche sans son rail : c'est ainsi que le
module Marketing (`/marketing/`, groupes « Social & Ads » du menu, et le bouton
« Créer un post pour cette campagne » du suivi de campagne) affiche tous les
écrans `SA *.dc.html` dans un cadre. Chaque lien interne garde le paramètre, la
navigation reste donc dans le cadre ; chaque écran annonce sa clé de page à
l'application hôte (`postMessage` `{type: 'social:page', page}`, même origine),
dont le menu suit sans recharger le cadre. `?op=bo-19` (ou `?op=19`, l'identifiant de la
campagne dans le Marketing) présélectionne l'« Opération liée » d'un nouveau post.

## Installation / déploiement

Automatique : avec l'application Marketing (workflow `.github/workflows/marketing-ci.yml` : recette sur MySQL puis
déploiement SSH, quand `marketing/app/deploy.trigger` change sur la branche de déploiement). Secret GitHub :
`DEPLOY_SSH_PASSWORD` (le même que le BO), à défaut de ceux du Marketing.

À la main, sur le serveur : `sudo bin/deploy.sh` — copie vers `/var/www/social`,
alias Apache `/social`, `config/config.php` (chemin du BO, aucun secret),
tables `mar_sa_*`, cron `/etc/cron.d/social` :

```
* * * * *   php bin/cron.php queue   # posts échus
0-59/5 * * * * php bin/cron.php repost  # repost automatique (Page de la marque, validations échues)
7 * * * *   php bin/cron.php sync    # pubs, leads, résultats
40 6 * * *  php bin/cron.php conn    # contrôle des connexions Meta
37 * * * *  php bin/cron.php ids     # portefeuille Business Manager
20 5 * * *  php bin/cron.php audit   # audit des appels à l'API
12 * * * *  php bin/cron.php hors    # publications hors module (Contrôle des publications)
* * * * *   php bin/cron.php verif   # vérification du community manager (missions, passe de la semaine)
* * * * *   php bin/cron.php cm      # community manager : validations expirées, relevés J+1 / J+7, vidéos des posts animés
```

Développement :

```bash
SOCIAL_BO_DIR=/chemin/vers/consultant_BO php -S 0.0.0.0:8090 -t public public/router.php
```

## Recette

```bash
SOCIAL_TEST_DSN='mysql:host=127.0.0.1;dbname=social_test' SOCIAL_TEST_USER=… SOCIAL_TEST_PASS=… php bin/tests.php
```

113 contrôles sur une vraie base (vidée : son nom doit contenir « test ») et un
Graph Meta et API TFBuddy simulés : tables, clés en base, boutiques lues dans le BO, file de
publication, échecs partiels et relance, pubs, formulaires, leads, ventes,
session du cockpit.

## Structure

```
public/            écrans de la maquette (SA *.dc.html) + social-data.js (couche de données)
  montage.js       montages Instagram (carrousel panoramique, frise, collages 4:5) dessinés sur canvas
  franchise-visuel.js  visuel figé d'un modèle franchisé (partagé avec l'espace franchisé)
franchisee/        espace boutique /social_franchisee (calendrier Meta, publier, promotions, opérations, suivi, grille Instagram ; accès par l'ERP)
config/            config.example.php (premier lancement), hote.example.php (points d'accroche de l'hôte)
  api/index.php    contrôleur frontal de l'API
  vendor/          React, ReactDOM, Babel, html-to-image (embarqués, aucun CDN)
src/
  bootstrap.php    lien BO : config, base, session, réglages (mar_variable / erp_cles), journal
  schema.php       tables mar_sa_*
  store.php        état des écrans (lecture, enregistrement par différences)
  shops.php        boutiques du BO + test des connexions Meta
  meta.php         client Graph / Marketing API
  publish.php      file et publication des posts
  ads.php          publicités
  leads.php        formulaires, leads, webhook
  results.php      insights Meta + ventes caisse
  instagram.php    grille du profil (lecture des publications), frise (publication, verrou)
  darkposts.php    dark posts : relecture chez Meta, réutilisation, commentaires (lecture, masquage)
  metacampagnes.php  campagnes existantes chez Meta : récupération, rafraîchissement, pilotage
  calendriers.php  publications des Pages et Instagram lues en direct pour le Calendrier
  suivi.php        suivi des boutiques : abonnés gagnés / perdus face au budget (en direct)
  vues.php         vues d'une Page (jour par jour), d'un Instagram et de chaque publication (en direct)
  franchise.php    espace franchisé : règles, modèles, accès, sessions, publication depuis un modèle
  cmpublication.php  publication par le community manager : conversation, soumission, validation, suivi, relevés
  pubreprise.php   reprendre une campagne faite hors du module (spec relue chez Meta) et la copier telle quelle
  pubagent.php     le community manager monte une campagne publicitaire : conversation, création en pause
  anime.php        posts animés : SVG animé, rendu par la régie, versement dans la médiathèque de TF Buddy
  api.php          routes
bin/               cron.php, deploy.sh, franchisee-build.sh, tests.php
```
