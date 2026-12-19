# Trooper (« Troop ») — l'assistant vocal du PDG

Une page mobile : on parle à Troop, il répond à voix haute. Il est relié aux
dépôts GitHub et aux API de l'entreprise, range tout ce que le PDG sait
(idées, décisions, savoir-faire, personnes, risques), documente les classes,
lance des audits avec des sous-agents, et sert d'outil de passation pour le
futur repreneur. Son caractère et ses algorithmes sont une table que le PDG
affine (chaque changement est une version, réversible).

Design : le design system de L'Atelier By pour l'interface (Ruby Red #8D1D2C,
Beige #EAE4DC, Abricot ; Gotham pour le texte, Vank pour les titres — polices
dans `public/trooper/fonts/`), et le robot des planches du paquet de design
(`public/trooper/trooper-robot.js`, design v2 : la bouche suit la voix en continu, et `public/trooper/motions.css`).
L'humeur de Troop colore le halo derrière lui.

## L'écran

- **La scène** (onglet Trooper) : les bulles s'empilent à droite, celles de Troop pointent vers le robot en bas à
  gauche ; l'échange qui se termine passe dans le fil, pâli (deux échanges gardés).
- **Le repos** : à l'ouverture, après « Nouvelle » et une minute sans geste après la dernière réponse, plus de bulles
  ni de fil : le robot en grand au centre, sa phrase dessous. La question suivante remet la scène.
- **Les agents, à faire défiler** (au siège seulement) : au repos, un glissement à gauche ou à droite (ou les flèches du
  clavier) passe de Troop à chaque agent : son portrait à son humeur du jour, son nom, une petite jauge ronde de son score
  (sur 150 %, à la couleur de l'humeur, le score au centre), l'humeur et le ton à côté, et l'heure de la mesure. Un agent
  pas encore mesuré aujourd'hui affiche « pas encore mesuré ». Sous le robot, **l'anneau** : Troop et les agents en mini,
  chacun à son humeur, sur un cercle en perspective ; il tourne au glissement, et toucher un mini le montre au centre.
  Retour à Troop après 2 minutes sans geste, et à chaque question. Les humeurs sont remesurées par le serveur toutes les
  5 minutes pour les postes dont la mesure a plus d'une heure (3 à la fois, sans Claude) : l'écran ne calcule rien à
  l'ouverture.
  **Son humeur et pourquoi** (03/12/2026) : la carte d'un agent montre « H2 · content », une phrase courte qui donne
  la raison, et l'heure de la mesure ; si l'agent reste montré un instant (0,7 s), Troop la dit à voix haute (un autre
  glissement coupe la voix). Une seule raison, le fait seul (« 179 références sous le stock minimum. », « On finirait à
  98 % de l'objectif, encore 5 h d'ouverture. ») ; quand ça coince, la vraie cause. L'objectif du jour est jugé sur la
  projection de fin de journée (réalisé + ce que les heures restantes rapportent d'habitude), pas sur le réalisé du
  matin ; l'accueil (« on est à xx % ») reste sur le réalisé.
- **Les positions de Troop** : au repos, après 30 secondes sans geste, il change de position toutes les 40 à 60 secondes
  (assis sur un tabouret, au téléphone, couché, zen, rêveur, il chante, lit, bâille…) ; la nuit (22 h – 6 h), il est couché
  ou dort. Après un quart d'heure sans geste, il se couche et dort. Un toucher le réveille.
- **L'ouverture** : une salutation de sapeur, toujours nouvelle (préparée d'avance) ; une ancienne erreur n'est plus
  réaffichée, la dernière réponse est dans Questions.
- **Questions** : les missions en cours et terminées, et ce qui attend la confirmation du PDG (« Confirmer » /
  « Refuser ») : un SMS, une suppression dans la Formation, une pull request.
- **La pastille d'état** dit « serveur en panne » (ou « hors ligne » sans réseau), la raison en message ; la roue
  s'ouvre quand même et dit pourquoi.
- **Le caractère** : accent standard (plus d'accent street), plus franc et cynique, réponses écrites courtes (3 à
  8 lignes) ; il crie de temps en temps quand quelque chose ne va pas.

## En ligne (consultant_BO)

`https://185.180.206.46/trooper/` — livré avec le cockpit (`shared/bin/deploy.sh` : alias `/trooper/`, dossier privé
`/var/lib/consulant_bo/prive/trooper`). Pas de mot de passe pour le moment (la connexion du siège du cockpit revient
avec `TR_CONNEXION_EXIGEE`). Le micro demande https.

Une vraie application (PWA) : roue → Application → « Installer Troop » (sur iPhone, Safari : Partager → « Sur l'écran
d'accueil ») ; l'icône est la tête du robot, un appui long ouvre Questions ou Mémoire, la page se rouvre sans réseau
(l'API, elle, demande le réseau). Roue → Conversation → Notifications : prévenu quand une mission finit,
téléphone verrouillé.

Troop ne tourne qu'ici : il n'y a plus de copie sur WSB.

## Les clés

Toutes se règlent dans la roue → Clé API (ou Dépôts et API pour GitHub), et ne vont jamais vers le téléphone.

- **Claude** : la clé qui existe déjà. Troop la cherche dans cet ordre : celle
  collée dans sa roue, `config.php` du projet, celle du cockpit (Paramètres ›
  Connecteurs), la clé commune `anthropic_api_key` d'`erp_cles`, puis
  `ANTHROPIC_API_KEY` / `WSM_ANTHROPIC_API_KEY`.
- **Crédit Anthropic** : Anthropic ne donne pas le solde par API. Le PDG relève
  le solde dans la Console et le note dans la roue ; Troop affiche « ≈ … $ » en
  soustrayant ce qui est dépensé depuis — toute l'organisation avec une clé
  admin (roue, ou `erp_cles` « anthropic_admin_key »), sinon Troop seulement.
- **ElevenLabs** (voix et dictée) : la roue, sinon `erp_cles` sous
  `elevenlabs_api_key`, sinon `ELEVENLABS_API_KEY`.
- **SMSAPI** (SMS) : le jeton et l'expéditeur dans la roue, sinon `erp_cles`
  « smsapi_token », sinon `SMSAPI_TOKEN`.
- **GitHub** : les 28 dépôts de l'entreprise (samsam2703MFC, ThaiZu) sont
  connus ; les publics se lisent sans jeton, les 6 privés en attendent un, à
  coller dans la roue → Dépôts et API ou à ranger dans `erp_cles` sous
  `github_token`. À la première ouverture, une synchronisation part seule.
  L'écriture ne sert qu'aux pull requests que le PDG confirme à l'écran.
- **API de l'entreprise** : le registre est rempli par la synchronisation
  (hôtes trouvés dans le code, noms des variables de clés) et par les audits.
  Troop n'appelle une API (en GET seulement) que si le PDG l'a permis et a
  collé une clé de lecture pour elle.

## Ce que Troop lit et écrit

- **Le cockpit, en lecture** : les mêmes données que les dashboards et le back
  office (ventes, exploitation, production, réseau, visites, marketing,
  fidélité, formation, qualité, tablettes…). Fermés : le coffre-fort, les accès,
  l'administration et les routes qui lancent un travail (cron, sync, envoi…).
  Depuis le 04/12/2026, Troop s'y présente avec un jeton réservé (`trooper_jeton_service` d'`erp_cles`, tiré sur le
  serveur par `php shared/bin/trooper_jeton.php`) : il n'est ni le siège ni un magasin, n'ouvre que les lectures,
  l'aperçu des rapports et la Formation (jamais les tablettes), et ne reçoit aucun lien qui connecte quelqu'un ou
  permet d'écrire.
- **La Formation, en lecture et en écriture** ; une suppression attend la
  confirmation du PDG dans Questions.
- **Le module Marketing et le site public Landing**, en lecture.
- **Les SMS** : Troop prépare le SMS, il ne part qu'après « Confirmer et
  envoyer » dans Questions.
- **Posts Facebook et affiches** (03/12/2026) : Troop prépare un post pour une
  Page du module Social ; il ne part qu'après confirmation dans Questions. Il peut
  le **programmer** (une date et une heure, de 10 minutes à 90 jours) : le bouton
  dit alors « Programmer le lundi 30/11 à 19:00 », et le post passe « Programmé »
  dans le calendrier du siège du module Social. Une Page qui ne publie qu'en
  néerlandais refuse un post sans texte néerlandais. Il prépare aussi une
  **affiche A4** : l'aperçu s'affiche dans la réponse, avec « Télécharger le PDF
  (A4) » ; rien n'est imprimé ni envoyé.
- **Les modèles de « Créer un post »** (04/12/2026) : Troop peut préparer un post à partir d'un modèle du module
  Social (produit, remise, offre, dates, phrase, photo…) pour les Pages des magasins : le module écrit le texte et
  dessine le visuel, un par magasin (son prix, sa langue). En essai, les textes et les visuels reviennent à Troop et rien
  n'est créé. Le post ne part qu'après la confirmation du PDG.
- **Les liens Instagram et Facebook qu'on lui partage** (04/12/2026) : un lien collé dans la question (instagram.com,
  facebook.com, m.facebook.com, fb.watch, fb.com) va tout de suite au community manager ; le module Social lit le post
  (réseau, genre, auteur, texte) et en donne une analyse (sujet, ton, mise en page, idée). Troop ne recopie jamais le
  texte ni l'image de l'autre compte ; sur demande, il propose un post à la manière de L'Atelier By. Un lien d'un autre
  site est refusé avant tout appel.
- **La recette d'un produit, pour un nombre de pièces** (04/12/2026, outil `recette_produit`) : le produit par son nom
  ou son numéro, un nombre de pièces, un magasin. Les quantités sont multipliées sur le serveur (pièces ÷ rendement),
  sous-recettes comprises ; Troop rend aussi les étapes (« aucune étape » quand l'ERP n'en a pas, jamais inventées), les
  allergènes et, au siège seulement, le coût matière. Plusieurs produits portent le nom : il les liste avec leurs
  numéros ; aucun : il le dit. La fonction « Recettes des produits » est hors des profils par défaut : le PDG l'ouvre au
  back office → Accès.
- **Le suivi des offres des magasins** (04/12/2026) : le Spécialiste vente lit, magasin par magasin, le suivi des offres
  du dashboard (Vendre › Offres) : le mode, ce qui est à valider, à appeler, les relances, les offres suivies et
  converties sur 30 jours, et celles qui attendent le magasin — sans texte ni contact du client, en lecture seule.
- **Les visuels** : Troop part d'un modèle éprouvé (annonce 4:5, annonce A4,
  produit 4:5), regarde son propre rendu et le corrige (3 essais au plus) avant de
  le proposer ; les photos viennent du site de la marque et de la **Médiathèque de
  l'ERP**, en lecture seulement.

## Troop hors de sa page (04/12/2026)

- **Le Formateur, dans les manuels et les vidéos** : une bulle du poste Formateur dans le catalogue des manuels
  (Médiathèque et Manuel opératoire), à droite de la vidéo dans le lecteur du dashboard des magasins, et dans l'onglet
  Manuel › Manuel opératoire de la tablette (en français ou en néerlandais, la langue de la tablette). Il sait où l'on
  est (la page, la vidéo, l'étape) et répond en 1 à 3 phrases, avec 2 ou 3 suites proposées et des liens du catalogue
  seulement ; il lit le contenu des manuels et cherche dans les vidéos, sans rien inventer. Il écrit, il ne parle pas :
  le micro de la bulle est la dictée du navigateur.
  - *Qui* : toujours une vraie connexion — le téléphone et le mot de passe de l'ERP, demandés dans la bulle, ou la
    session du siège. Sur la tablette partagée, c'est la tablette qui parle : la bulle demande une fois le code PIN du
    magasin ; la conversation est oubliée après 10 minutes sans toucher l'écran.
  - *Combien* : son budget à lui, 0,50 € par personne et par jour, 0,50 € par tablette et par jour, 5 € par jour pour
    tout le réseau hors PDG (back office → Budget → « Le Formateur des manuels »). Le reste de Troop ne s'ouvre pas avec lui.
  - *Ce qu'il montre hors du siège* : le contenu des manuels seulement (documents, fiches, procédures, référentiel,
    recherche, Médiathèque) ; les examens, le suivi des personnes, les équipes et les tablettes restent au siège.
- **L'équipe des agents dans l'Assistant IA du dashboard** : le dashboard d'un magasin demande à Troop, de serveur à
  serveur, les postes actifs avec leur humeur pour ce magasin (sinon celle du réseau, dite comme telle), leur phrase et
  leurs questions, et le poste qu'une question regarde. Lecture de la mesure gardée : ni mesure, ni Claude. L'agent
  parle à UN magasin : jamais « chaque magasin », jamais le nom ni le chiffre d'une autre boutique.
- **Le community manager des boutiques** : dans « Créer un post » du module Social, la boutique connectée voit le
  community manager de Troop avec son humeur, lui parle (écrit ou voix, 80 phrases dites ou dictées par boutique et par
  jour) et reçoit ses propositions de posts ; le module Social les vérifie et les programme. Le budget montré à la
  boutique est de 500 € par mois (100 € réels : coefficient 5) ; il couvre ses conversations, la pub de ses posts et les
  textes de « Avec Trooper ». Pour la pub, Troop propose trois budgets : Sans pub, Coup de pouce (3 jours, 8 km), Temps
  fort (7 jours, 15 km). Le back office (Budget) voit le montré et le réel, et la colonne « Dont pub ».
- **L'audit Google de la boutique** (05/12/2026) : le bouton « Audit Google » du community manager, dans « Créer un post »,
  montre la fiche Google, le classement sur les recherches suivies et les avis. Le module Social calcule les faits (le
  relevé de Visibilité Google du cockpit, relu chaque lundi à 6 h 40) ; Troop n'en écrit que les phrases et, pour chaque
  idée de post, un texte à coller sur la fiche Google (750 caractères au plus, sans lien, ni @, ni #). Chaque nombre de sa
  phrase est vérifié contre les faits avant d'être gardé pour « Écouter » ; sinon, une phrase sans chiffre. L'audit est
  compté au budget du mois de la boutique ; épuisé, il sort sans les mots de Troop.
- **Le même budget pour l'Assistant IA du dashboard** (05/12/2026) : chaque question posée aux agents dans l'Assistant IA
  du magasin est comptée au budget de la boutique (le même que « Créer un post », 500 € montrés par mois). Le dashboard
  montre la jauge (« reste … € sur 500 € », le détail : questions, posts écrits, publicité) ; budget épuisé, la question
  est fermée jusqu'au 1ᵉʳ du mois suivant, les agents et leurs « à faire » restent. Le magasin lit son budget, il ne le
  règle pas.
- **Le manuel « L'équipe IA »** (05/12/2026) : le septième manuel du catalogue de la Formation (français et néerlandais)
  est assemblé à partir de chaque poste actif tel qu'il est réglé ici (fiche validée, questions, échelle des humeurs).
  Un texte de fiche changé au back office change le manuel à sa lecture suivante. Rien de technique n'en sort.
- **La voix et le micro de l'Assistant IA, comptés** (09/12/2026) : dans l'Assistant IA du dashboard, « Écouter » sous
  une réponse fait dire à Troop la partie parlée de la réponse (400 caractères au plus ; une seconde pression l'arrête),
  et le micro (60 s au plus) écrit la question dans la saisie, sans l'envoyer seul. La voix et l'écoute d'une boutique
  (community manager de « Créer un post » compris) sont payées au budget du mois de la boutique, au prix d'ElevenLabs
  (0,30 € par 1 000 caractères dits, 0,01 € par minute écoutée, réglables au back office → Budget) × le coefficient ;
  la jauge du dashboard les montre (« Voix et écoute »). Budget épuisé : ni « Écouter » ni micro, l'écrit reste.
- **Le Directeur financier et les impayés des magasins** (09/12/2026) : le dashboard (Factures › Émises › Impayés)
  rappelle les factures impayées des entreprises — rappel doux à J+7, rappel à J+14, puis e-mail et SMS tous les
  7 jours, « à appeler » après 3 rappels. Les trois délais sont ceux du réseau : ils se règlent au back office, sur la
  page du poste Directeur financier (7 · 14 · 7 par défaut, de 1 à 60 jours) ; le magasin les lit, il ne les change pas.
  Le siège lit le suivi magasin par magasin (mode, échu, à valider, à appeler, envoyés, payés après rappel), sans
  contact ni texte. La fiche du poste le dit, avec un point de contrôle : aucune facture échue de plus de 7 jours sans
  rappel.

## Troop dans le cockpit (09/12/2026)

Le cockpit du siège montre Troop sans changer son adresse (`/trooper/` reste ouvert) : le groupe **Assistant IA**, en
tête du rail.

- **Assistant de la marque** : la page de Troop, au bureau en deux colonnes — la frise des postes en haut (l'humeur à
  la couleur du nom), la scène, les onglets et la saisie à gauche (1/3), à droite (2/3) « Sa réponse » et « Le poste
  choisi » (portrait, humeur, phrase, heure de la mesure, ses trois derniers rapports).
- **Agents des magasins** : l'ancien « Assistant · agents » (sorti d'Outils magasin).
- **Paramètres** : le back office de Troop sans sa barre ni son rail, ses sections en onglets du cockpit ; « Moteur et
  clés » ouvre les Réglages. Les tiroirs s'ouvrent dans la partie visible ; Précédent et les liens du cockpit suivent
  les onglets.
- La connexion reste celle de Troop (dans le cadre).

**Pour les agents des magasins (10/12/2026)** : Troop compose les **affiches A4, A3 et A1** que le community manager
du dashboard magasin lui demande (« fais-moi une affiche A1 pour les bûches » : aperçu et PDF), et décline une affiche
en **post 4:5** (1080 × 1350) avec trois textes (le néerlandais d'abord en Flandre). Les deux sont comptés au budget IA
du mois de la boutique (« Affiches » dans sa jauge) et jamais payés deux fois ; rien n'est imprimé, et le post ne part
qu'au clic du franchisé (« Programmer ce post »). La voix d'un agent du dashboard (« Écouter ») suit son humeur du jour :
H5 crie, H1 à H4 parlent.

## En direct, au back office (09/12/2026)

Back office → Suivi → **En direct**, relu toutes les 3 secondes :

- **les prompts en cours** (Troop et le Formateur) : leurs étapes Reçu → Contexte → Claude réfléchit → Outils →
  Réponse → Voix, l'outil en cours et ce qu'il lit, les outils d'avant et leur durée, le tour, le modèle, les jetons
  et le coût ; une fiche finie reste 2 minutes, une fiche sans nouvelle depuis 30 minutes s'efface ;
- **les sous-agents et missions** en cours, avec leur progression ;
- **chaque boutique** du mois (« Créer un post », audit Google) : en live d'abord, sinon au repos, ce qu'elle demande,
  sa dernière phrase et son budget montré (le réel en infobulle). Une question posée à l'Assistant IA du dashboard
  apparaît comme dernière demande, sans son avancement (elle ne passe pas par Troop).

## Ce qui a changé le 12/12 et le 16/12/2026

- **Consommation et Bilan des agents** (12/12/2026) : back office → Suivi → **Consommation** — les jetons et les euros
  de chaque agent, magasin par magasin et pour le réseau (période : ce mois, le mois dernier, 30 ou 90 jours), et qui
  l'utilise ; Les postes → **Bilan des agents** — qui utilise quoi (questions par personne et par agent) et les jetons
  des 12 dernières semaines glissantes, en lignes fines, puis un petit graphique par agent à la même échelle. Le coût
  réel, jamais le montré ; les questions de l'Assistant IA du dashboard sont sur une ligne « Assistant IA des magasins ».
- **La pub des posts en euros payés à Meta** (16/12/2026) : un budget à part du budget IA de la boutique, en euros réels.
  Le réseau règle au back office → **Budget** les montants par jour (1 à 5 € par défaut), les durées (3, 5 ou 7 jours) et
  le plafond du mois (200 € par magasin) ; la carte de la pub montre la pub de chaque boutique. Le franchisé choisit dans
  ces bornes, au dashboard et dans « Créer un post » ; il ne les règle pas. Les pubs engagées avant restent au budget IA.
- **Le message d'un magasin** (16/12/2026) : quand le franchisé dit au community manager du dashboard le message à faire
  passer, Troop le relit contre les faits lus par le Marketing (promotions, catalogue et prix de TF Buddy, campagnes du
  réseau, fiche du magasin) — chaque chose dite est acceptée, « chez nous », à choisir ou hors du cadre — puis écrit le
  titre, le bandeau et les textes ; jamais un montant, un lien ou une promotion hors des faits. Le titre du visuel est la
  phrase écrite sur l'image, sans prix. Quand une campagne du réseau dit « ce qu'il faut dire » et « ce qu'il ne faut pas
  dire », c'est le cadre ; ses promotions de TF Buddy reliées sont citées avec leurs conditions. Si la charte du réseau
  demande une correction, Troop réécrit une fois. Au budget du mois de la boutique (« posts écrits ») ; rien n'est
  programmé ni publié par Troop.

## Ce qui a changé le 17/12/2026

- **Back office › Activité** : les questions du PDG y sont aussi (elles n'y apparaissaient jamais), sous le nom « PDG » ;
  les rapports et les alertes automatiques restent écartés, comme au Bilan des agents.
- **Le message d'un magasin garde les mots du gérant** : l'action (« en dégustation » ne devient pas « disponible »), le
  jour, la date et l'heure restent tels quels sur l'image et dans chaque texte ; le bandeau précise la date. Quand il en
  manque, le dashboard demande une réécriture, qui a son propre titre (« Des mots du gérant manquent… »).
- **Le texte du gérant** : quand le franchisé écrit son texte (« Mon texte » au dashboard), Troop le corrige
  (orthographe, accents, ponctuation, jamais le sens) et écrit trois versions — corrigé, court, chaleureux — dans chaque
  langue de la Page, 500 caractères au plus, sans lien, @, # ni montant hors des faits. Au budget du mois de la boutique.
- **Le back office prend le rail commun des portails** (portail « Agents IA ») : logo, liste des portails, groupes
  Qui · Les postes · Troop · Suivi · Applications (« Ouvrir Troop »), le compte de la session au pied et « Se
  déconnecter », un tiroir sous 1024 px (bouton Menu). La barre « Troop · Back office » du haut n'est plus ; la bande des
  postes reste en tête de la page. Chaque écran ouvert est compté au cockpit (écran « Usage des portails ») ; rien n'est
  compté quand le back office est montré dans le cockpit.

## Ce qui a changé le 18/12/2026

- **Le community manager ne promet plus Instagram aux boutiques** : une boutique publie sur sa Page Facebook ; Instagram
  reste au siège (un post à part sur le compte de chaque magasin), les messages privés aussi. Son poste (ce qu'il prend,
  ce dont il rend compte : commentaires sans réponse au lieu de messages), sa fiche d'origine (responsabilités, KPI,
  sources) et les consignes des boutiques (« Créer un post », message du magasin, correcteur du texte du gérant, post
  d'une affiche) parlent de la Page Facebook. Une fiche déjà réécrite au back office garde sa version.
- **L'Assistant IA du dashboard n'a plus que les douze agents de Troop** : Mr. Pierre, le Coach et le Coach Vente sont
  effacés (seul reste le métier du Spécialiste vente, son ton réécrit, avec son portrait de Troop) ; une question sans
  agent n'est plus posée au modèle. Les questions posées avant à ces trois-là se lisent « Avant les agents (jusqu'au
  04/12/2026) », en gris, en dernier. Le changement est dans le dashboard (`panel/CLAUDE.md`) ; aucun fichier de
  `trooper/` ne change.

## La voix et la dictée

- **Voix ElevenLabs**, active dès que la clé est là ; voix par défaut Siba, au
  choix dans la roue. « Rapide (Flash) » par défaut, « Qualité » au choix. La
  bouche du robot suit le minutage de la voix ; effet robot réglable. En panne,
  la voix du téléphone reprend (« Navigateur »).
- **Dictée ElevenLabs Scribe** (par défaut) : le téléphone enregistre, Scribe
  transcrit après coup, avec les noms du cockpit (magasins, franchisés,
  consultants, catégories, fournisseurs, produits) relus chaque jour, ou par
  « Relire le cockpit maintenant », plus les mots ajoutés dans la roue. En
  panne, la dictée du téléphone reprend pour la session.

## Le moteur

- API Messages en flux, version `2026-10-21`, appel HTTP direct comme les
  autres appels Claude de WSB (`lib/claude.php`).
- **Le modèle** : celui choisi dans la roue ; Fable 5.2 depuis le 03/12/2026
  (Sonnet 5.5 du 29/11 au 03/12), un autre choix fait ensuite dans la roue est
  gardé. Le plafond du jour de la roue reste en place (il est atteint environ
  4 fois plus vite qu'avec Sonnet). « Toujours le plus puissant » reste au choix :
  `GET /v1/models` une fois par jour, le plus haut de gamme (Fable > Mythos > Opus
  > Sonnet > Haiku, puis la version), `claude-opus-5-5` en relais.
- **Effort automatique** (roue → Effort, actif par défaut) : rapide pour un
  bonjour ou une question simple, Extra (`xhigh`) dès qu'il y a du travail
  (chiffres, code, analyses, SMS…) ; désactivé, Extra pour tout ; les
  sous-agents restent en Extra. Réflexion adaptative avec les
  notes de progrès entre les outils ; relais côté serveur si le modèle refuse
  (`fallbacks: "default"`).
- Historique en ajout seulement : le prompt système d'une conversation est
  figé ; le contexte du moment et les changements de caractère arrivent en
  message « system » ajouté. Une conversation par jour (roue → Conversation →
  « Nouvelle » pour repartir de zéro, la mémoire reste).
- Sous-agents : chacun dans son processus PHP (`worker.php`), 6 au plus en
  même temps par défaut (réglable dans la roue) ; un processus mort est relancé (3 essais).

## Fichiers

```
public/trooper/index.html, app.js, app.css   la page (onglets Trooper · Questions · Mémoire, la roue)
public/trooper/voix.js                       voix (ElevenLabs ou navigateur, bouche synchronisée, bips) et oreille (Scribe ou téléphone)
public/trooper/trooper-robot.js, motions.css le robot du design (v2, bouche paramétrique)
public/trooper/manifest.webmanifest, sw.js, troop-*.png   la PWA (manifeste, service worker, icônes)
public/trooper/api/*.php                     parler (flux), etat, questions, reglages, caractere, memoire, depots, dossier,
                                             voix, ecoute, credit, salut, connexion, affiche (aperçu PNG, PDF A4)
visuel/modeles/*.svg               les modèles des visuels (annonce 4:5, annonce A4, produit 4:5)
src/*.php                          base, schéma, caractère, Claude, dépôts, outils, boucle, missions, voix, SMS, crédit
src/formateur.php, public/trooper/api/formateur.php, public/trooper/formateur/formateur.js, .css
                                   le Formateur des manuels et des vidéos (un composant, monté par chaque écran)
src/boutiques.php, src/equipe_boutique.php, public/trooper/api/boutique.php
                                   le community manager des boutiques et l'équipe d'une boutique (de serveur à serveur)
src/recettes.php                   la recette d'un produit pour un nombre de pièces
bin/worker.php                     un sous-agent (ligne de commande)
tests/e2e_trooper.php              le test de bout en bout (faux serveur Claude, SQLite, vrais processus)
tests/e2e_cockpit.php              le mode cockpit (base MySQL de test)
tests/recettes.php                 la recette d'un produit pour un nombre de pièces (faux ERP, faux cockpit)
tests/formateur.php                le Formateur (faux Claude)
tests/boutiques.php, tests/equipe_boutique.php   le community manager des boutiques, l'équipe d'une boutique
```

## Vérifier

```bash
php trooper/tests/e2e_trooper.php
php trooper/tests/reparation_historique.php
php trooper/tests/recettes.php
php trooper/tests/formateur.php
php trooper/tests/boutiques.php
php trooper/tests/equipe_boutique.php
php trooper/tests/usage.php          # les compteurs du rail du back office
```
