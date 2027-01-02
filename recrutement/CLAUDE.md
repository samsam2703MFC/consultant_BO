# Mémo projet — L'Atelier By

**Où l'on est** (12/12/2026) : ce CRM avait son dépôt (`samsam2703MFC/atelier-espace-candidat`) ; il vit maintenant dans
`consultant_BO`, sous `recrutement/`, avec son historique. Lire d'abord le `CLAUDE.md` de la racine. Les chemins de ce
fichier (`app/`, `tools/`, `docs/`…) partent de `recrutement/` ; « le BO », « le Cockpit », « consultant_BO » désignent
désormais le reste de CE dépôt. Les workflows cités ici par leur ancien nom (`deploy.yml`, `scouting-relecture.yml`,
`diag-*.yml`…) sont à la racine : `.github/workflows/recrutement-<ancien nom>`. La mise en ligne suit la règle du
dépôt : fusion dans la branche par défaut, puis avance rapide de la branche de déploiement (plus de push sur `main`).

## Règles d'UI (demandes explicites du client)

- **Badges toujours alignés en colonnes** : tout badge ou pastille affiché dans une
  liste (lignes du Parcours, badges de lieu, etc.) doit
  vivre dans sa **propre colonne de largeur fixe** (`width` fixe + `flex: '0 0 auto'`),
  jamais accolé à un texte de longueur variable — les badges doivent rester alignés
  verticalement d'une ligne à l'autre. Voir les colonnes existantes (badge de
  fraîcheur, pastilles micro-modules, badge d'étape x/y) dans `app/crm/web/src/App.tsx`.
- **Design system du module Marketing — TOUT le CRM** (client, 6 nov. 2026 : « tout le CRM au Marketing », puis
  `docs/design-system/DESIGN_SYSTEM.md` **v2**, « Décisions du 06/11/2026 » — il REMPLACE le style A « Apple clair »
  d'octobre 2026 — Inter, gris froids, menu #F5F5F7 — ne pas y revenir) :
  · **Police Gotham, deux fichiers** (`styles.css`, famille `'Gotham UI'`) : **400 = `Gotham_Medium.otf`** (le trait
  du texte), **700 = `Gotham_Regular.otf`** (trait appuyé). **Pas de 500 ni de 600.** La famille `'Gotham'` (sept
  graisses) reste celle des documents imprimés et des e-mails (`DossierImpl.tsx`, `docmerge.ts`) : on n'y touche pas.
  · **Pas de gras** : tout le texte en 400 (titres d'écran compris). 700 SEULEMENT pour l'entrée active du rail (et le
  nom de son rond) et les valeurs d'indicateurs (KPI, chiffres ≥ 22 px, code PIN). `<b>` / `<strong>` sont ramenés à
  400 (`#root b, #root strong`), sauf l'aperçu de newsletter (`.crm-nl-canvas`) et les documents (`.dos-doc`,
  `.doc-page`). Une nouvelle `fontWeight` s'écrit 400 (700 pour un chiffre-clé).
  · **Jetons** (`:root` de `styles.css`) : encre `#1c1a17` · `--muted-2` `#5c5852` (ce sur quoi on clique) ·
  `--muted` `#7a736a` (ce qui explique) · `--faint` `#B8B2A8` (ce qui range) · fond de page PAPIER `#faf7f2` ·
  en-tête de tableau / panneaux `#FBF9F5` · puce / piste `#EDE7DE` · TOUS les filets `#e6e0d8` · séparations
  `rgba(34,34,34,.06)` · bordeaux `#8D1D2C` (action principale, sélection, focus) · danger `#b3261e` · vert
  `#3f7a52` · or `#B0792A` / `#F6E7CE` / `#7A5207` · arrêt `#A32014`. Gris CHAUDS, jamais bleutés. Les écrans
  écrivent encore leurs couleurs en ligne : elles ont été converties UNE fois (`#1D1D1F` → `#1C1A17`,
  `#5A5A5F`/`#3A3A3C` → `#5C5852`, `#86868B` → `#7A736A`, `#AEAEB2`/`#C7C7CC` → `#B8B2A8`, `#E5E5EA`… →
  `#E6E0D8`, `#F2F2F7` → `#EDE7DE`, `#F8F8FA`/`#FBFBFD`/`#F5F5F7` → `#FBF9F5`, `#EDEDF2` → `#F6EDEE`,
  `rgba(60,60,67,x)` → `rgba(34,34,34,x)`) ; une nouvelle couleur s'écrit avec ces jetons, jamais un gris froid.
  · **Aucune pilule** (v2) : badges, pastilles d'état, étiquettes = RECTANGLES de **6 px** (dans leur colonne de
  largeur fixe — la règle des colonnes tient) ; 4 étiquette d'avertissement · 7 onglet de sélecteur · **8 boutons,
  champs, filtres** · 9 entrées du rail · 10 cartouches · **12 cartes, blocs, fenêtres**. Jamais 999 / 14 px et plus.
  Restent ronds : avatars, ronds du rail, points d'état (8 px), piste et bouton d'un interrupteur.
  · **Boutons** : l'action principale en bordeaux plein (UNE par écran) ; les autres BLANCS à filet `#e6e0d8` qui
  fonce au survol (`#5c5852`). Les boutons du CRM dessinés en gris clair (fond `#EDE7DE`) le deviennent par une
  règle de `styles.css` (sélecteur sur leur style en ligne) — un nouveau bouton secondaire s'écrit directement
  blanc à filet. Filtre choisi = bordeaux plein. Focus clavier : contour bordeaux 2 px partout.
  · Cartes blanches à filet SANS ombre sur le fond papier.
  · **Mode incorporé** : ouvert par le Marketing dans un cadre avec `?embed=1` (`main.tsx`, classe `is-embedded`),
  le CRM masque son rail et sa barre d'onglets ; les liens internes ne changent que le `#…`, `embed=1` reste.
  · Hors du système, et c'est voulu : les aperçus de ce qui part ou s'imprime (e-mails, questionnaire public,
  cartes et pages du DIP, annexe 6 — `docmerge.ts`, `presentation.ts`, `carteZone.ts`, `reseau.ts`,
  `ApercuQuestionnaire.tsx`, `DossierImpl.tsx`) et les applications à part (countdown, tablette, formation),
  qui ont leur charte crème. Le § 13 du document v2 (gabarits des documents et e-mails « version A ») n'est PAS
  encore appliqué aux modèles : à décider avec le client.
  · Écarts encore ouverts : les fenêtres (modales) gardent leur ombre ; les tailles de texte du CRM ne sont pas
  toutes ramenées à l'échelle du Marketing ; pas de barre supérieure commune (chaque écran porte son titre).
- **Rail commun des portails** (17/12/2026, plan `2026-12-17-rail-unifie-portails`) : il REMPLACE le rail A décrit
  ci-dessous (ronds, actions rapides, « ↻ Rafraîchir » sous le logo, groupes repliables, pastille d'initiales : retirés ;
  « Rafraîchir » reste dans la barre de commande ⌘K). `web/src/Rail.tsx` et `web/src/rail.css` sont des COPIES
  IDENTIQUES de ceux du Marketing (`php shared/bin/tests_portails.php`) : on n'y touche pas ici, un écart se corrige dans
  `styles.css`. Groupes et entrées : `web/src/railCrm.ts` (Candidats · Acquisition · Développement · Dossiers ·
  Administration ; « Agences » porte trois onglets Agences · Retours · Biens proposés, `#/retours` et `#/biens` y
  mènent). Compteurs d'usage : `POST /usage/ecran` et `/usage/rail` (`api/lib/usage_relais.php`, consultant du siège
  seul, relayés au Cockpit avec le jeton de service ; Cockpit injoignable = `{ok:true}`, rien à l'écran). Sous 1024 px
  le rail devient un tiroir (`.crm-tete-tiroir`) ; au téléphone la barre d'onglets du bas reste.
  **« Nouveaux » en or, « Questionnaires » en vert** (client, 02/01/2027 : « je ne vois pas les nouveaux en doré
  lorsqu'il y a des nouvelles candidatures » ; maquette B validée, `docs/maquettes/rail-nouveaux-or/`) : les deux
  teintes du rail A avaient disparu avec le rail commun et ne restaient qu'au téléphone (`.crm-ong-or`,
  `.crm-ong-vert`). Remises dans `styles.css` (pas dans `Rail.tsx` ni `rail.css`, qui sont des copies) : fond or pâle
  `--prize-soft` / encre `--prize-ink`, fond vert `rgba(63,122,82,.13)` / encre `--green`, plus soutenus au survol et
  quand l'écran est ouvert. `:has(.sidebar__count)` : la teinte ne s'allume qu'avec le compteur (rendu à partir de 1),
  donc seulement s'il y a des nouveaux ou des questionnaires à lire. Rail.tsx ne pose pas d'identifiant sur ses
  entrées : la règle les désigne par leur place dans le premier groupe (`:nth-of-type(2)` et `(3)`), ordre tenu par
  `tests/railCrm.test.ts` — déplacer une entrée de « Candidats » déplace la couleur.
- **Rail A** (REMPLACÉ le 17/12/2026, voir ci-dessus ; client, 6 nov. 2026 : « réorganiser le rail, les actions les plus utilisées en icônes rondes » —
  trois maquettes, **A « raccourcis en tête » retenue**) : `Navigation.tsx` / `.crm-nav*` — rail BLANC de **280 px** (élargi le 6 nov. 2026, client : « élargir le rail de gauche ») ;
  logo (26 px de haut), « RECRUTEMENT & DÉVELOPPEMENT » en bordeaux, recherche ; puis les écrans les plus ouverts
  en RONDS de 44 px, trois par ligne, nom dessous et pastille (prop `favoris` : Candidats · Nouveaux (or) ·
  Messages · Leads · Agenda · Questionnaires (vert, depuis le 12 nov. 2026 — il remplace Lieux, qui reste dans le menu) ; le rond de l'écran affiché en bordeaux plein) ; trois actions rapides
  (prop `actions` : « ＋ Candidat » = Nouveau candidat, « Note » = note rapide, « Aller à » = barre de commande) ;
  puis les menus, DÉPLIÉS d'office comme avant le rail A (client, 6 nov. 2026 : « revenir au rail précédent
  (fonctionnement) », puis « garder les 6 et déplier » — un titre replie son menu, choix du poste
  `atelierby.crm.navReplies2` (clé neuve : les anciens replis ne reviennent pas), celui de l'écran affiché reste ouvert ; les modes par section proposés en maquettes ne sont PAS retenus), libellé en capitales 10 px ; entrées accolées 13 px en 400, l'active teintée de bordeaux en 700 ; compteur =
  un nombre bordeaux à droite, sans pastille pleine. Paramètres, Aide, puis le compte en cartouche. Tablette :
  ronds et actions masqués (la ligne qui défile) ; téléphone : la barre d'onglets du bas, inchangée.
  **« ↻ Rafraîchir » sous le logo** (client, 6 nov. 2026 : « un bouton en haut, en dessous du logo, qui rafraîchit les
  leads Facebook, les mails et les boîtes mails — tout ce qui a à rafraîchir ») : prop `rafraichir` de `NavLaterale`
  (`.crm-nav-rafraichir`), `toutRafraichir` (`App.tsx`) — relève IMAP (`fetchInbox`, réponses des candidats ET des
  agences), rattrapage Meta de 3 jours (`metaRefresh`, TOUJOURS silencieux — client, 7 nov. 2026 : « rends-le silencieux, ils vont
  dans Nouveaux » : un lead rattrapé devient une fiche sans accusé, SMS ni alerte et attend dans ✦ Nouveaux ; le bilan dit
  « N leads Facebook → ✦ Nouveaux » ; le rattrapage horaire du cron, lui, prévient comme avant), puis `/state`, les rappels, les non lus, et remonte l'écran affiché (`rafraichi` = clé du `<main>`) pour
  qu'il relise ses données ; pendant une saisie (`editingRef`), ni l'état ni l'écran ne sont touchés. Bilan en message
  (« Rafraîchi — 3 e-mails reçus · 1 lead Facebook · 2 non lus »). Sous 1000 px il passe à côté du logo.
- **Pas de textes d'aide à l'écran** (client, oct. 2026 : « Cliquez une étape
  pour la consulter : ses pièces… — retirer tous ces genres de textes pour
  affiner l'UX, dans tout le CRM ») : plus de phrases « mode d'emploi »
  (« Cliquez… », « Choisissez… », « Chaque envoi est journalisé… »), ni de
  paragraphes gris d'introduction sous les titres d'écran, de bloc ou de
  modale, ni de longs sous-titres sous les options. Une explication utile va
  dans un `title=` (info-bulle) sur le titre, le libellé ou le bouton concerné.
  RESTENT à l'écran : les alertes et erreurs qui disent un état réel avec leur
  remède (⚠, e-mail non connecté, traduction manquante, raison d'un bouton
  grisé, plans réservés aux signés), les données, les états vides courts, les
  pas à pas chez un fournisseur externe (Meta, SMSAPI, cron), les panneaux
  d'aide ouverts À LA DEMANDE (« ? », « i ») et l'écran Aide. Le contenu
  imprimé ou envoyé (dossier d'implantation, e-mails, questionnaires) n'est pas
  concerné. Ne pas en remettre.
- **Aucun emoji ni icône en couleur** (client, 31 oct. 2026 : « éviter les
  icônes et emojis en couleur, garder un style épuré type Apple ») : les emojis
  du CRM sont dessinés AU TRAIT, dans la couleur du texte, par **Noto Emoji**
  (OFL, `src/fonts/NotoEmoji-*.woff2`) rangée DANS la famille `'Gotham UI'` par
  `unicode-range` (`styles.css`) — toute pile qui commence par `'Gotham UI'` en
  profite, rien à changer ailleurs. **Leurs `@font-face` portent les MÊMES graisses
  que Gotham UI** (400 et 700, une déclaration chacune) : déclarés en `100 900`,
  Chromium les rangeait dans un autre groupe et ne les chargeait jamais — tous les
  emoji sortaient en couleur (relevé au téléphone, 9 nov. 2026). Deux morceaux : `NotoEmoji-crm` (ceux du
  code + quelques courants, ~85 Ko, chargé d'office) et `NotoEmoji-autres`
  (chargé seulement quand un texte saisi en contient) ; les flèches restent au
  texte. **Jamais de U+FE0F** (le sélecteur invisible de « ✉️ », « ⚠️ »…) : le
  navigateur repasse alors l'emoji en couleur — retiré du code ; une icône
  venue de la base passe par `mono()` (`data.ts`). **Pas d'emoji dans un
  `<option>`** (menu natif du Mac : toujours en couleur). Une nouvelle icône =
  un symbole au trait ou un SVG en `currentColor`, jamais une image en couleur.
  Nouvel emoji dans le code : `tools/emoji-mono.py` régénère les deux morceaux
  et leurs plages. Le contenu envoyé ou imprimé (e-mails, newsletters,
  documents) et les pages publiques ne sont pas concernés.

- **Impressions PDF soignées** (client, 4 nov. 2026 : « bien soigner les layouts des impressions PDF par la
  suite ») : tout PDF produit par le CRM (documents générés, rapports, dossiers, brochures) est RELU page
  par page avant la mise en ligne (`pdftoppm`, vignettes) — marges sur chaque feuille, n° « n / N »,
  jamais un titre, une annonce (« … : ») ou un bandeau seul en bas de page (`break-after: avoid`), une
  rangée de photos, un cadre de signatures ou une ligne de tableau jamais coupés (`break-inside: avoid`,
  un bloc `.garde` qui tient le titre avec son contenu), l'en-tête d'un tableau répété (`<thead>`), pas
  de page presque vide. Tester avec le moteur de PRODUCTION (wkhtmltopdf : pas de flexbox, de grid, de
  variables CSS ni d'`object-fit` — mise en page en tableaux et en mm, images recadrées par GD) ; le
  diagnostic des données (`tools/diag-docpdf.php`) le permet avant la mise en ligne.

## Badges de fraîcheur (pipeline + localisation)

- Logique dans `app/crm/web/src/data.ts` (`freshness`, `freshTip`) : point vert < 24 h
  après l'encodage, puis le nombre de jours selon l'**inactivité** (le compteur repart à
  zéro à chaque validation d'étape via `stageChangedAt`, sinon il court depuis `createdAt`).
  Paliers : 2 j neutre · 4 j ambre · 7 j bordeaux · 10 j piste morte (💀).
- Rendu (client, oct. 2026 : « refaire les badges en rectangle avec coin arrondi ») :
  **rectangle aux coins arrondis** (5 px) de la largeur de sa colonne (70 px), même
  hauteur (20 px) que les autres badges de la ligne (`BADGE_LIGNE`, `App.tsx` ;
  `.crm-fresh*`, `styles.css`) — jamais de largeur variable. Texte : les jours
  (« 4 j », « 💀 12 j ») à la couleur du palier ; l'ambre du palier 4 j est PÂLE,
  l'abricot plein étant réservé à « Nouveau ».
  Info-bulle : « Encodé le … par … · dernière étape validée le … ».
- **« Nouveau » en abricot** (client : « rajouter badges abricot si nouveau »),
  dans la même colonne, à la place des jours : `estNouveauDossier` (`data.ts`) —
  dossier ouvert à qui **aucun e-mail n'est encore PARTI** (client : « une fois
  que le premier mail a été envoyé — étape 1, Dossier reçu — il n'est plus
  nouveau » ; l'accusé automatique compte, un brouillon ou un échec non), et au
  plus : encore à la 1re étape, arrivé (`lead_at`, sinon `created_at`) depuis
  moins de `NOUVEAU_DOSSIER_JOURS` (7), OU encodé depuis moins de 24 h (l'ancien
  point vert). `premierMailAt` = `read_state` (MIN `crm_messages.created_at`,
  sortant, e-mail, statut `envoye`/`sent`, par NOM ou à son ADRESSE —
  `premier_mail_etats` ; lu, jamais écrit) ; le CRM
  le pose aussi lui-même dès qu'un e-mail d'étape ou un message libre part
  (`marquerMailParti`) — l'envoi n'avance pas la révision de l'état. Ce n'est
  pas le motif « À appeler » de « À traiter ».
- **Remis à zéro UNE fois** (client, oct. 2026 : « retire tout le badge
  Nouveau, one shot — on a moitié importé, moitié enregistré à la main ») :
  `crm_nouveau_raz_2026_10()` (drapeau `nouveau_raz_2026_10`, appelée par
  `read_state` avant la révision) pose `crm_candidates.nouveau_retire` sur
  TOUTES les fiches existantes (jamais avant leur propre arrivée, `GREATEST`).
  Colonne serveur seule (hors `write_state`), lue en `nouveauRetire` ;
  `estNouveauDossier` : une fiche dont l'arrivée (`lead_at`, sinon
  `created_at`) n'est pas POSTÉRIEURE à cette date n'est plus « Nouveau ». Une
  fiche créée ensuite (NULL) ou une nouvelle demande (lead_at avancé) le
  reprend jusqu'à son premier e-mail. « À appeler » n'est pas touché.
- **Visible sections repliées** (client : « je dois avoir le badge Nouveau
  au-dessus, sinon il est invisible quand les emplacements sont repliés ») :
  l'en-tête de chaque lieu compte ses dossiers « N nouveaux » (abricot, colonne
  fixe de 96 px) et ses formulaires tout juste remplis « 📝 N » (vert, 56 px),
  vides sinon (props `estNouveau` / `formulaireNouveau` de `ListeParcours`) ;
  le badge de lieu du filtre porte un « +N » abricot avant son compteur
  (« Tous les lieux » compris). Sous 1000 px l'en-tête passe en texte court
  (`.crm-pl-long` / `.crm-pl-court` : « +3 », « ✉ 3 »).
- Colonne `crm_candidates.stage_changed_at` (DATETIME NULL, auto-migration dans
  `ensure_crm_marketing_schema`), aller-retour via `read_state`/`write_state`.
- Où : sur CHAQUE ligne du Parcours (`FreshBadge`, colonne « Fraîcheur » de
  70 px après le badge « Formulaire »). Il vivait dans l'ancien tableau « Candidats
  par emplacement » ; retiré avec lui, il serait sorti du CRM sans bruit.

## Archivage des dossiers immobiles (3 mois — 02/01/2027)

- Client : « retire les candidats qui n'ont pas bougé depuis 3 mois, pour tous les endroits » · « les mettre en
  archivé ». Audit `docs/audit-candidats-immobiles-2027-01-02.md`, maquette `docs/maquettes/archivage-3-mois/`,
  décisions de Sam : **les dossiers déjà immobiles sont archivés dès le premier passage**, **aucune exception**
  (ni rappel posé, ni rendez-vous, ni étape avancée), et un archivé reste joignable **comme un arrêté** côté
  newsletters. Relevé du 02/01/2027 : 34 des 111 dossiers ouverts, dont 32 déjà affichés « Dormants ».
- **Ce n'est pas un nouvel état** : `crm_candidates.auto_archived` existait déjà (transporté par
  `read_state`/`write_state`, lu partout comme `closed || autoArchived`, remis à 0 par les quatre chemins de
  réactivation). Seule la fonction qui l'allumait avait disparu avec l'écran « Archives → Archivés auto ».
- **Passe serveur** `crm_archivage_immobiles()` (`api/index.php`), dans `crm_passes()` : une fois par jour
  (`archivage_immobiles_last`), seuil `archivage_immobiles_jours` (**90** par défaut, `ARCHIVAGE_IMMOBILES_JOURS` ;
  **0 éteint la règle** sans mise en ligne), 500 fiches par passage. « Bougé » =
  `GREATEST(stage_changed_at, last_activity_at, created_at)` — la règle de `bouge()` (`web/src/data.ts`), en SQL.
  Sous le verrou `state_rev FOR UPDATE` de `write_state` et **`state_rev` avancé** : un onglet resté ouvert ne peut
  pas réécrire `auto_archived = 0` avec son ancien état (409, il relit). Une note au fil (`crm_messages`, canal
  `note`, étiquette « Archivage ») dit la raison — jamais `crm_notes`, que `write_state` réécrit. Bilan
  `archivage_immobiles_bilan` + `audit_log`. **Rien ne part au candidat.** Elle est appelée DEUX fois : dans
  `crm_passes()` (cron, `POST /passes` — qui rend `archives`, dit dans le bilan de « Rafraîchir ») **et dans
  `read_state`**, comme le countdown et les baux. La seconde est la seule qui tourne vraiment : le cron n'est pas
  installé chez l'hébergeur et le rail n'a plus de « ↻ Rafraîchir » depuis sa refonte du 17/12/2026 (il ne reste
  que dans ⌘K) — `passes_last_run` était resté au **11/12/2026**, trois semaines sans la moindre tâche de fond.
  **Une nouvelle passe quotidienne s'accroche à `read_state`, jamais à `crm_passes` seul.** Les passes qui n'y
  sont pas (`ann_passe`, `exp_passe`, sonde et rattrapage Meta, relances d'immersion) ne tournent donc plus :
  à reprendre. `tools/diag-donnees.php` dit si la passe a tourné (`passes_last_run`, `archivage_immobiles_last`,
  `_jours`, `_bilan`).
- **`estFerme(c)` (`data.ts`) est la SEULE lecture autorisée** : `!!c.closed || !!c.autoArchived`. Un écran qui
  teste `!c.closed` seul recompte les archivés — c'était le cas de 17 fichiers du front (Accueil, Analyse,
  Localisations, newsletters, Écrire à un groupe, Retenir, assistants, Parcours, Contrats, Franchisés,
  Implantations, Fichiers, appli mobile, barre de commande) et de 5 requêtes du serveur (`lib/reseau.php`,
  `lib/expansion_retours.php`, `lib/sf_cockpit.php`, `index.php` DIP DocuSign et leads de campagne), tous alignés
  le 02/01/2027. Un nouvel écran qui compte des dossiers ouverts lit `estFerme`.
- **À l'écran** : badge gris « Archivé » dans la MÊME colonne fixe que « Nouveau » (règle des badges alignés),
  seulement si `autoArchived && !closed` ; `ouLigne` dit « Archivé — aucun mouvement depuis N jours » ; la fiche
  affiche « Archivé automatiquement » en gris (pas en bordeaux : ce n'est pas un arrêt décidé) et son bouton
  devient « ↺ Réactiver » (le même `followupReactivate` que « Rouvrir »). Tests :
  `tests/archivageImmobiles.test.ts`.

## Localité et province (à côté du code postal)

- Demande client (oct. 2026) : « en plus du code postal, la localité et la
  province ». Table **bpost** (liste officielle « Localités par code postal »,
  2025) mise en forme par `tools/cp-belgique.py` → `cpBelgique.data.ts`
  (GÉNÉRÉ, ne pas éditer ; ~46 Ko, **chargé à la demande** : morceau séparé,
  `useTableCp()`). Règles dans `cpBelgique.ts` : `lieuDeVie`, `localiteDuCp`,
  `localiteAEnregistrer`.
- **Province = déduite du code postal, jamais saisie ni stockée.** Côté
  serveur `be_province()` (tranches) dit la même chose — seule exception dans
  la liste bpost : 2070 (Zwijndrecht/Burcht, Flandre-Orientale depuis la
  fusion de 2025), traitée des deux côtés.
- **Localité** : `crm_candidates.localite` (VARCHAR 80, auto-migration),
  choisie parmi celles du code (1480 = Clabecq, Oisquercq, Saintes, Tubize ;
  liste « Localité — Commune »). Vide = celle que le code désigne seul (la
  commune quand il en couvre plusieurs) : une fiche qui n'a qu'un CP affiche
  déjà « 1480 Tubize · Brabant wallon ». Code inconnu ou étranger : saisie
  libre, pas de province. Changer le CP efface une localité qui n'en est pas.
  Aller-retour `read_state`/`write_state` : **clé absente = conservée**.
- Un seul jeu de champs, `ChampLocalite` / `ChampProvince`
  (`ChampLocalite.tsx`) : formulaire « Nouveau candidat / Compléter la fiche »
  (sous E-mail · Téléphone · CP ; prérempli par la ville du formulaire Meta,
  « ↙ repris ») et onglet Profil de la fiche. Lead Meta : la ville du profil
  (`meta_lead_coord` → `ville`) devient la localité d'une fiche NOUVELLE
  (`fl_enregistrer_lead`, colonne `localite`).
- Noms : bpost nomme Bruxelles et les communes wallonnes à facilités ou
  germanophones en néerlandais/allemand (Moeskroen, Edingen, Weismes,
  Sankt-Vith…) — le script les remet en français ; la Flandre garde ses noms
  officiels. Relancer le script quand bpost publie une nouvelle liste.

## Emplacement d'un candidat (socle du wizard)

- Un candidat ne vise **qu'un seul** emplacement (décision client) : une colonne
  `crm_candidates.opp_id` → `crm_cd_opportunities.id`, pas de table de liaison.
- `crm_candidates.zone` reste le **libellé affiché** et l'historique ; il ne peut
  pas servir de clé (« Namur », « namur » et « Namur — Centre » y sont trois
  endroits différents). Toute question du type « qui travaille sur X ? » doit
  passer par `opp_id`.
- Reprise : `candidates_link_opps()` + route `/candidates/link-opps`
  (GET = simulation, POST = écriture). Trois règles, de la plus sûre à la plus
  large — libellé exact, code postal, ville seule — et on **n'écrit que les
  certaines** : plusieurs correspondances = « ambigu », rendu au métier.
  Idempotent (les fiches déjà rattachées sont ignorées).
- Aller-retour : `oppId` dans `read_state`/`write_state`. **Clé absente =
  rattachement conservé** (un navigateur qui ignore le champ ne doit rien
  effacer) ; `null` explicite = effacement volontaire.

## Formule franchisé (1 · 2 · 3) sur la fiche

- Document d'entretien du client (oct. 2026, « Devenir franchisé : choisir sa
  formule », FR/NL) ; quatre maquettes, choix client : « seulement le choix de
  formule avec une explication, c'est tout, pas plus de chiffres ». Les montants
  restent dans le document d'entretien, JAMAIS dans le CRM.
- `crm_candidates.formule` (TINYINT NULL, auto-migration) : 1 « J'ai l'apport
  et le crédit » (référence) · 2 « Pas d'apport, mais je prends le crédit » ·
  3 « Je n'ai rien » (locataire-gérant) ; NULL = pas encore choisie.
  Aller-retour `formule` dans `read_state`/`write_state` : **clé absente =
  conservée**.
- Textes : `FORMULES` (`data.ts` : titre, nom, explication sans montant,
  couleur). Écran : `ChoixFormule.tsx`, pastille à la couleur de la formule
  dans l'en-tête de la fiche, à côté du lieu souhaité (« Formule ? » sinon) ;
  un clic ouvre les trois formules avec leur explication, « Retirer la
  formule ». `choisirFormule` (`App.tsx`) l'enregistre et pose une note au fil
  (étiquette « Formule » : la nouvelle, l'ancienne, qui).

## Page franchise : deux formules, franchise et location-gérance (16 déc. 2026)

- Sam : « adapter la page franchise avec le même design system que la landing ; une page avec deux onglets stylés,
  franchise et location-gérance » ; maquette validée (« all good you can code it »), choix a : le formulaire garde le
  choix de formule, l'onglet Franchise est ouvert à l'arrivée.
- **Design system de la landing** (`ds.css` du dépôt landing) sur toute la page : page `#EAE4DC`, cartes blanches,
  fond secondaire `#F4EFE8`, texte `#222` / `#666`, titres en **Vank**, accent manuscrit **Playwrite DEVA**
  (`src/fonts/*.woff2`), Gotham Book en 400, pas de 600 ; boutons rectangles de 10 px (`.fo-btn`), sélecteur de langue
  segmenté (`.fo-seg`), aucune pilule, aucun liseré de couleur. En-tête blanc avec « Recevoir le dossier ».
- **`Formules.tsx`** : le héros (« Ouvrez votre boulangerie. » · « Avec un apport, ou sans. ») et les deux onglets
  (`role="tablist"`, flèches ← →) — Franchise « Dès 15.000 € » · Location-gérance « Sans crédit » (15.000 € d'apport aussi) (parcours tremplin ; Sam, 16/12/2026 : « location-gérance aussi 15.000 € d'apport, mais pas de crédit d'investissement ») —
  avec trois étapes et quatre chiffres chacun ; `Comparaison` (section `#comparer`, avant le contact) ; `ChoixFormule`
  (comparaison ET formulaire, même état). **Montants montrés : l'apport, le salaire (5.000 € brut au minimum) et le
  bénéfice (8 à 12 % du CA) SEULEMENT** — jamais ce que le franchisé verse au réseau, l'épargne ni le rachat (règle de
  Sam pour les documents du tremplin). Textes FR dans le JSX, NL (« huur-uitbating », « springplanktraject ») et EN
  dans `i18n.ts` (clés `fo.*`).
- **Formulaire** : champ « Formule souhaitée » (`formule` = franchise · location · indecis) ; un bouton « Recevoir le
  dossier … » d'un onglet la coche. API franchise `POST /lead` : `FL_FORMULES` → « Formule souhaitée : … » en tête du
  message (e-mail à l'équipe, `crm_fl_leads.message`) et en note sur la fiche. Ce n'est PAS la formule 1·2·3 de la
  fiche (choix de l'équipe).
- **« Emplacement souhaité »** (16/12/2026, Sam : « la listbox ne rend pas bien ») : `ListeEmplacements.tsx` remplace le
  `<select>` natif — bouton au style des champs, carte blanche, ↑ ↓ / Entrée / Échap ; champ caché `zone` = le NOM EXACT
  (le serveur le compare tel quel). Affichage par `libelleLieu` (sans « L'Atelier By » ni ville répétée : « Vlaams-Brabant —
  L'Atelier By — Vlaams-Brabant » → « Vlaams-Brabant »), aussi dans la liste des emplacements et les bulles de la carte.
- **Rangés par province** (Sam, 16/12/2026 : « organiser par province, ensuite les zones ») : `/zones` rend `prov` et
  `toute` (`fl_lieu_province` : code postal, sinon le libellé « Province de … », « Oost-Vlaanderen ») ; `parProvince` /
  `libelleDansProvince` (`ListeEmplacements.tsx`) : en-tête par province, « Toute la province » (« Toute la région » pour
  Bruxelles) d'abord, puis les villes. Même rangement dans la liste du formulaire. Chiffres clés : seulement « 15.000 € de
  droit d'entrée, pour les deux formules ». Franchise : salaire libre, 25 % du CA pour les rémunérations ; location-gérance :
  5.000 € brut minimum, bénéfice 8 à 12 %, rachat à prix déterminé dès la 3e année. Carte : tuiles OpenStreetMap (CARTO exige une clé).

## Rail → « Questionnaires » remplis à lire (12 nov. 2026)

- Client : « lorsqu'un candidat a rempli son questionnaire, je dois le voir dans le rail, comme quand on a des nouveaux
  candidats » ; trois maquettes, **B retenue** (un rond vert dans les raccourcis + l'entrée du menu).
- **Rail** : entrée verte « Questionnaires » juste sous ✦ Nouveaux (`EntreeNav.vert`, `.crm-nav-vert`) et rond vert dans
  les raccourcis (`.crm-nav-fav-vert`, à la place de « Lieux »), pastille = questionnaires **à lire**, tous lieux
  (`questTotal`) ; barre de commande « Questionnaires ». Téléphone : dans « Plus » (`.crm-ong-vert`).
- C'est le périmètre `questionnaires` de l'écran Candidats (comme `nouveaux`) : `#/questionnaires` (à lire) ·
  `#/questionnaires/tous` (`SECTIONS.questionnaires`, état `questVue`). **À lire = la règle du badge « 📝 Nouveau »**
  (`formulaireBadge` → `nouveau` : rempli, rien n'a bougé sur le dossier depuis, 30 jours au plus, dossier ouvert —
  `questALire`) : il en sort au premier geste (appel consigné, note, e-mail, étape) **ou dès que ses réponses sont LUES**
  (client, 11 déc. 2026 : « une fois lu, il ne se remet plus en nouveau questionnaire rempli ») — modale des réponses
  (`openAnswers`), volet de droite affiché 1,5 s (`ReponsesVolet` prop `onLu` ; le volet garde ce candidat, la liste le
  perd), onglet Questionnaires de la fiche (`onQuestionnairesLus`) → `questLu` (App) → `POST /forms/lu` :
  `crm_candidates.quest_lu_le` (serveur seul, lu en `questLuAt`, `state_seen` avancé, remis à zéro par « Recommencer le
  parcours ») ; `formulaireBadge` : un questionnaire rempli avant cette date n'est plus « 📝 Nouveau » (pastille verte
  du rail, « 📝 N » des en-têtes de lieu, badge de la ligne). Un questionnaire rempli ENSUITE redevient nouveau. « Tous les remplis » = un
  questionnaire rempli ces 30 derniers jours, dossier ouvert (`questRempli`). Le plus récemment rempli en haut.
- Liste du milieu : le lieu · le nom du questionnaire, « il y a 2 h » en colonne FIXE de 78 px (vert). À droite
  (`VueQuestionnaires.tsx`, `ReponsesVolet`) : les réponses du candidat choisi (sinon le premier), le questionnaire le
  plus récent d'abord (onglets s'il en a rempli plusieurs), photo, « 📅 Mettre à l'agenda » d'un créneau, `tel:` et
  « Ouvrir la fiche › » — on agit sur la fiche (règle « une seule surface »). Sous 1280 px un clic ouvre la fiche ET la
  fenêtre des réponses (`openAnswers`).
- **Réponses dans la langue du candidat** (client, 11 déc. 2026 : « dans le questionnaire, mettre les questions dans le CRM
  en néerlandais » — choix : la lecture des réponses) : volet de droite (`ReponsesVolet`) et fenêtre des réponses
  (`CorpsReponses`) lisent `reponsesLangue.tsx` — pour un candidat NL / EN, nom du questionnaire, questions et choix
  (`choice`, `multi` séparés par « · », moments de `dispo`) dans SA langue d'office, bascule FR | NL (`BasculeLangue`) ;
  même cache que la page publique (`/translations/lire`, contexte questionnaire), jamais traduit à l'ouverture : un texte
  sans traduction reste en français, surligné, compté, « ✨ Traduire les N » (`ManquantsTrad`). Oui / Non, jours de la
  semaine et « (41 ans) » écrits en dur ; ce que le candidat a tapé reste tel quel.
- « Mettre à l'agenda » (`actionAgenda`) n'est plus proposé sur une date de naissance ni sur une date passée de plus
  de 30 jours (il proposait un rendez-vous en 1985).

## Une seule surface pour le parcours : la fiche candidat

- **`FicheCandidat.tsx` est l'UNIQUE endroit** (en modale, ou dans le volet de
  droite de l'écran Candidats — prop `inline`, voir « Refonte visuel 3 ») où l'on suit et fait avancer un
  candidat. Tous les écrans l'ouvrent via `ouvrirParcours(idx)` : Parcours
  (« À traiter » et filtre Lieu compris), recherche, barre de
  commande, lien `#candidat=`. L'ancien tiroir, l'ancienne modale d'étape (`stageModalOpen`,
  `stageStep`), `StageWizard`, `Requalify` ont été **supprimés** : trois
  chemins pour le même geste, et l'arrêt s'y perdait (« je ne sais plus
  arrêter le parcours »). Ne pas en recréer un deuxième.
- Barre du bas, toujours la même : **Valider l'étape** (ou, à la dernière,
  **🏁 Clôturer — parcours abouti**) · ★ Retenir pour <lieu> · **⛔ Arrêter le
  parcours**, toujours à droite. Validation grisée avec sa raison si l'étape
  est bloquante et qu'il manque une pièce (`bloque`).
- **Revenir à une étape précédente** (client, oct. 2026 : « réajouter revenir
  à une étape précédente » — le geste avait disparu avec l'ancienne modale
  d'étape) : « ↩ Étape précédente » à gauche de « Valider l'étape » (un cran),
  et, en consultant une étape déjà franchie sur le rail, « ↩ Ramener le dossier
  à cette étape » dans le bandeau de consultation. `ramenerEtape(k)`
  (`App.tsx`) : confirmation qui dit quelles étapes redeviennent à faire,
  `stageIdx = k`, dates de validation des étapes ≥ k retirées de `stageDates`
  (rail, grille, délais), cases cochées GARDÉES (des faits), note « Retour à
  l'étape n » au fil (étiquette « Retour d'étape », qui et d'où). **Rien n'est
  envoyé au candidat.** Dossier arrêté : rouvrir d'abord.
- **Une seule fenêtre d'arrêt** (`ouvrirArret('stop' | 'abouti')` →
  `confirmClosure`) : motif, note, puis « Prévenir le candidat » (e-mail
  facultatif). **Deux issues dès le premier écran** (client, oct. 2026 :
  « la possibilité d'arrêter le parcours en n'envoyant pas de mail ») :
  « Arrêter sans e-mail » (`confirmClosure({ sansMail: true })` — rien ne
  part, quoi que dise la case, aucun blocage de traduction) et « E-mail au
  candidat → » (l'écran du message, dont la case décochée dit aussi
  « Arrêter sans e-mail »). Rendue **au-dessus** de la fiche (z-index 250 > 240) — à 130
  elle s'ouvrait dessous, invisible. Elle pose une note « Arrêt parcours »
  dans le fil. La fiche reste ouverte et propose « Rouvrir le parcours ».
- **« Le garder autrement »** vit DANS cette fenêtre (onglet à côté de
  « Arrêter », qui reste le choix par défaut) : Newsletter · À recontacter ·
  Mauvais moment · Profil à revoir (`STATUTS_GARDER`, `data.ts`). Le parcours
  reste **ouvert** ; seul `leadStatus` change (`confirmGarder`), une note
  « Requalification » rejoint le fil, et une date facultative pose un rappel
  — c'est lui qui ramène le dossier dans « En cours ». « Aucun statut »
  (`GARDER_AUCUN`) retire le statut. Le statut s'affiche en pastille à côté
  du nom sur la fiche (il était enregistré mais plus montré nulle part — y
  compris « RDV conjoint à planifier » posé par l'immersion).
- Onglet **Profil** de la fiche = ce que faisait « voir la fiche » dans le
  tiroir : prénom/nom (renommage serveur : rendez-vous, messages, documents
  ET rappels suivent le nouveau nom, à l'écran comme en base — un rappel
  resté sur l'ancien nom ne s'affichait plus nulle part), e-mail, téléphone,
  CP, sexe, âge, couleur agenda, journal d'activité, emplacement visé,
  impression du suivi.
- **Couches au-dessus de la fiche (240)** : toute fenêtre qu'on peut ouvrir
  pendant qu'elle est affichée doit être à **250 ou plus** — arrêt, renvoi,
  réponses au questionnaire (255), aperçu d'e-mail d'étape (260), formulaire de rendez-vous (265 — à 258 il s'ouvrait SOUS l'aperçu), « Écrire » (250), Retenir (260),
  bannières de conflit d'enregistrement (280), toast (300). En dessous, elle
  s'ouvre invisible. Échap ferme ces couches **une à la fois** avant la fiche,
  et Échap dans un champ de la fiche quitte le champ, pas la fiche.
- Changer de fiche remet à zéro la fenêtre d'arrêt, le renvoi et le
  rendez-vous : sinon ils resurgissaient, pré-remplis, sur le candidat suivant.
- Impression depuis la fiche : `#root:has(> .crm-app) > *:not(.crm-print)`
  est masqué à l'impression (la fiche est en position fixe hors de `.crm-app`
  et s'imprimait par-dessus chaque page).
- Fil de la fiche : les notes **épinglées** y figurent en tête (★, colonne
  fixe pour désépingler) ; une note est **privée par défaut**, ✨ Corriger
  disponible. Les notes internes du fil partent en `direction: 'sortant'` et
  `channel: 'note'` n'est jamais compté comme e-mail non lu.
- **Un seul geste par intention** sur la fiche : « ✉️ Écrire » (en-tête) =
  message libre (`Compose`) — e-mail OU **SMS** (client, oct. 2026 :
  « rajouter envoyer un SMS, avec une drop list de templates intelligente qui
  s'enregistre quand on en fait un nouveau ») : choix « 💬 Envoyer un SMS »
  (grisé sans mobile ou sans SMS connecté, prop `smsPret`) → liste des modèles
  SMS (`crm_msg_templates`, canal sms, LES MÊMES que la diffusion groupée), le
  dernier servi en tête (`used_at`, `uses`, `POST /msg-templates/{id}/utilise`) ;
  choisir un modèle le remplit pour CE candidat ({prenom} {nom} {ville}
  {lieu}) ; un texte NOUVEAU s'enregistre en partant (case « Ajouter à mes
  modèles » cochée, nom = ses premiers mots, modifiable), rendu GÉNÉRIQUE
  (`generaliser` : son nom, son lieu, sa ville, son prénom redeviennent des
  variables) ; un texte identique à un modèle ne crée pas de doublon (il le fait
  remonter). 🗑 retire un modèle (pour l'équipe). Compteur `coutSms`, bandeau de
  langue en `genre: 'sms'`. Composeur : `ComposeurSms.tsx` (partagé avec la
  réponse sous les bulles du Fil — voir « Réponses SMS »). Envoi `POST /sms` (tags SMS + Message libre, fil +
  copie de supervision). `{ville}` = `lieu_ville()` (« Hannut — Place … » →
  « Hannut »), compris aussi par `/sms-broadcast` et `/newsletter`. Essais
  locaux : `SMSAPI_BASE` vers un faux serveur.
  Ailleurs sur la fiche : « ↻ Renvoyer l'e-mail » (Fil) = le message de
  l'étape ; « 📞 Appel » (Fil) ouvre « Que s'est-il passé ? » dans la carte
  Prochaine étape — l'issue est consignée ET la relance posée. Les anciens
  boutons « Répondu / Sans réponse » (une note, pas de suite) ont disparu.
- **Confirmation de rendez-vous : une seule.** `POST /appointments` reçoit
  `notifyCandidate` (+ `attachDocumentIds`) ; le serveur envoie la
  confirmation (dans sa langue, .ics + annexes) et répond `notified`. Le CRM
  n'envoie plus rien lui-même : le candidat recevait deux e-mails.

## Pièces jointes d'un e-mail : validées dans l'aperçu, jamais en silence

- L'aperçu de l'e-mail d'étape (`stagePreview`, `App.tsx`) liste les pièces
  que le serveur joindrait (`GET /messages/attachments`, même règle que
  l'envoi) avec **une case par pièce** et un sélecteur « ＋ Joindre un
  document » (documents du candidat + génériques de la bibliothèque, jamais
  le document personnalisé d'un autre candidat). Décocher ne touche pas au
  réglage de l'étape : c'est pour CET envoi.
- Chaque pièce automatique porte une **clé stable** posée par le serveur
  (`doc:<id>` document, `sf:<id>` annexe d'étape, `tf:<id>` annexe de
  modèle). `POST /messages` reçoit `attachKeys` (les clés gardées) : une
  pièce automatique absente ne part pas ; **clé `attachKeys` absente du
  corps = tout part** (ancien comportement, autres appelants). Les documents
  ajoutés à la main (`attachDocumentId[s]`) ne sont jamais filtrés, et une
  même clé ne part qu'une fois.
- « Message libre » (`Compose.tsx`) : plusieurs pièces (dix au plus, limite
  serveur), documents du candidat ET génériques.
- **Chaque pièce s'OUVRE avant l'envoi** (client, oct. 2026 : « avant l'envoi,
  donner la possibilité de visualiser le mail et les annexes ») : « 👁 Voir »
  dans sa colonne fixe de 82 px (`VoirPiece`, `App.tsx`) sur les pièces
  automatiques ET ajoutées l'affiche dans le VOLET DE DROITE de l'aperçu
  (`Visionneuse.tsx`, voir « Volet de droite » sous « Premier e-mail de
  contact » ; « ↗ Ouvrir dans un onglet » au-dessus) → `GET /pieces/voir?key=` (`piece_par_cle` : `sf:`
  annexe d'étape, `tf:` annexe de modèle, `doc:` document — les MÊMES lecteurs
  que l'envoi ; session exigée ; HTML servi en `Content-Security-Policy:
  sandbox`). Nouvel onglet, `inline`.
- **Modifier l'e-mail avant l'envoi** (client, oct. 2026 : « pouvoir éditer
  un mail venant d'un template avant de l'envoyer ») : « ✎ Modifier » dans
  l'en-tête de l'aperçu (`pvEdit`) → objet et texte éditables (le texte DÉJÀ
  composé pour ce candidat, dans sa langue ; « 👉 Libellé : URL » = bouton),
  « ✓ Aperçu » pour relire le rendu. Pour CET envoi seulement : le modèle de
  l'étape ne change pas (`orig` garde le texte composé, « ↺ Revenir au texte
  du modèle », pastille « ✎ Texte modifié »). Sur le texte retouché, les
  variables restées entre accolades et le lien du questionnaire effacé sont
  relus (`manquesPv`, `liensPv`, `formUrl`) ; les données vides du modèle
  restent dites mais ne bloquent plus (« Envoyer l'e-mail modifié »).
  Recomposer (« Compléter maintenant ») ou fermer l'aperçu demande d'abord
  confirmation (`garderRetouches`) ; Échap dans un champ quitte le champ.
- **Rendez-vous cité déjà passé** (client, oct. 2026 : « je dois pouvoir
  adapter la date avec le date picker, régénérer le mail avec les bonnes
  dates ») : la ligne « Le rendez-vous cité est passé » porte « 📅 Changer la
  date et recomposer l'e-mail » → LE formulaire de rendez-vous
  (`RendezVousForm`, `kind: 'modifier'` sur `stagePreview.appt`, case
  « prévenir » décochée : c'est l'e-mail d'étape qui annonce la nouvelle date)
  → l'e-mail est recomposé (`sendStageEmail`) : date, heure ET lien « Ajouter à
  mon calendrier ». Texte retouché à la main : la ligne dit que l'agenda et le
  lien gardent l'ancienne date (corriger le texte ne change pas le rendez-vous).
- **« ＋ Importer un fichier »** (client, oct. 2026 : « s'il n'est pas là,
  l'importer avec le petit wizard, nom en français et néerlandais, dans la
  médiathèque des documents à envoyer ; ensuite demander s'il doit être dans
  tous les mails ») : sous les pièces jointes de l'aperçu d'étape ET de
  « Écrire → Message libre ». `ImporterPiece.tsx` (z-index 270, Échap = lui
  seul) : fichier (PDF, JPG, PNG, WEBP), nom FR, nom NL et fichier NL
  facultatifs → document(s) GÉNÉRIQUE(S) de la bibliothèque (`/documents/upload`,
  la version NL = un second document, nommé en néerlandais ; sans fichier NL,
  le même fichier) ; puis « Le joindre à tous les e-mails de l'étape « X » ? »
  — Oui = annexe(s) de l'étape (`POST /stage-files/depuis-document`, copie du
  fichier de la bibliothèque, `lang` fr/nl quand une version NL existe, sinon
  toutes langues ; « Annexes de l'étape » réactivées si elles étaient
  éteintes) ; Non = jointe à ce message seulement (la version de SA langue).
- **✕ sur une annexe d'étape** de l'aperçu (colonne fixe de 18 px, `sf:`
  seulement ; client : « une petite croix — l'enlever de l'étape ? oui,
  confirmer ») : confirmation, puis `POST /stage-files/{id}/retirer` — elle
  ne part plus avec les e-mails de son étape (l'étape suivante pour une pièce
  « étape suivante »), pour personne. Le fichier n'est JAMAIS perdu : un
  document générique de même nom et même taille est déjà dans la
  bibliothèque, sinon il y est copié (`doc_depuis_contenu`) ; copie
  impossible = rien n'est retiré. La case, elle, ne vaut que pour cet envoi.
- **« 👁 Voir l'e-mail automatique »** (Paramètres → Étapes du parcours →
  étape 1 → 2. Envois, au-dessus du modèle) : l'accusé d'une nouvelle demande
  part TOUT SEUL, personne ne le relisait. `ApercuAccuse.tsx` (z-index 270,
  Échap = elle seule) montre en FR · NL · EN objet, rendu/texte et annexes
  ouvrables, avec alertes (traduction incomplète → français, pas de modèle,
  e-mail non connecté, annexe qui ne partirait pas). Composé PAR L'API DE LA
  PAGE FRANCHISE : `GET /accuse/apercu` (CRM) → `meta_appel_franchise` →
  `POST /accuse/apercu` (API franchise, `X-Sync-Token`) → **`fl_accuse_composer`**
  — la fonction de l'envoi réel (objet, corps traduit, {formulaire}, annexes
  de la langue), sur un candidat d'exemple (« Marie Dupont », compte ouvert,
  mot de passe masqué), lien de questionnaire d'exemple (`#q=exemple`, aucun
  jeton créé). Rien n'est envoyé ni écrit. Exige l'adresse de l'API franchise
  figée (`meta_callback_url`, « Connecter et tester »).

## Un seul formulaire de rendez-vous

- **`RendezVousForm.tsx`** est l'UNIQUE fenêtre qui crée ou modifie un
  rendez-vous. Il y en avait quatre : « Valider le rendez-vous » (fiche),
  « Nouveau / Modifier » (écran Rendez-vous, `ApptDrawer`), le panneau
  « Mettre à l'agenda » (réponse de questionnaire) et les trois champs
  « Compléter maintenant » de l'aperçu d'e-mail. Ne pas en recréer.
- Entrées : fiche « 📅 Rendez-vous » et barre de commande (`rdvPourEtape` +
  `etapeRdv` : l'étape suivante si elle exige un rendez-vous) · Rendez-vous →
  « Éditer » · « 📅 Mettre à l'agenda » (créneau lu dans la réponse, case
  « prévenir » décochée, rappel interne la veille via `apres`) · aperçu
  d'e-mail « 📅 Saisir lieu, date et heure » (case décochée : c'est l'e-mail
  d'étape qui l'annonce ; l'e-mail est recomposé ensuite ; « Visite physique »
  présélectionnée quand l'e-mail cite {rdv_lieu}). Client, oct. 2026 : « je
  dois pouvoir insérer là le lieu, la date et l'heure » — le formulaire
  s'ouvrait sous l'aperçu (258 < 260), le bouton semblait ne rien faire. État `rdvForm`
  dans `App.tsx`, `edition` dans `Appointments.tsx`.
- **Site du rendez-vous dans l'aperçu** (client, oct. 2026, capture « ⚠ Cet
  e-mail part avec des trous — {responsable_site} {tel_responsable_site}
  {email_responsable_site} » : « mettre un picker qui met directement les
  bonnes données dans le mail ») : ces variables viennent du SITE (Paramètres →
  Lieux, `apptLocations`) que désigne le lieu du rendez-vous (`siteDuRdv` :
  « Nom — adresse » ou l'un des deux ; la même lecture que `buildVars`). Dans
  « Compléter maintenant » : liste des sites (présélection = celui du RDV,
  « responsable à renseigner » quand il manque, « ＋ Nouveau site… »),
  responsable / téléphone / e-mail ENREGISTRÉS SUR LE SITE (la fois suivante il
  se remplit seul), case « Mettre ce site sur le rendez-vous du jj/mm » quand le
  RDV porte un autre lieu (PUT complet, `notifyCandidate: false` — c'est
  l'e-mail qui l'annonce), puis l'e-mail est recomposé (`sendStageEmail` avec
  `site` et `reglages` : la closure gardait les anciens réglages — le remède
  « Paramètres → Contacts » recomposait aussi avec l'ancienne valeur).
- **Une seule règle pour le candidat : la case décide.** Elle s'affiche dès
  qu'un e-mail peut partir — création, horaire ou statut changé (le serveur
  n'écrit que dans ces cas) — et `saveAppointmentNotify` envoie
  `notifyCandidate` en POST comme en PUT (le PUT répond aussi `notified`).
  Modifier une date dans l'agenda écrivait au candidat sans le dire.
- **Confirmation par SMS** (client, oct. 2026 : « rajouter confirmation de
  contact par SMS ») : sous la case de l'e-mail, « Confirmer aussi par SMS »
  (« Prévenir aussi par SMS » pour une annulation), dans les mêmes cas
  (création, horaire ou statut changé ; pas pour « Terminé »), cochée comme
  l'e-mail. Texte FIXE dans la langue du candidat (`rdv.sms`, `rdv.sms.modif`,
  `rdv.sms.annule` + `rdv.sms.tel` / `.visio` / `.lieu`, `langue.tsx` — relu,
  jamais d'IA, tout en GSM-7 : 1 SMS), modifiable (zone de texte, compteur
  `coutSms`, « ↺ Texte proposé »). Il part APRÈS l'enregistrement du
  rendez-vous par `POST /sms` (fil de la fiche, copie de supervision, accusé de
  réception), étiqueté « Rendez-vous ». Grisée avec sa raison : SMS non
  connecté, aucun numéro, numéro fixe (`e164` / `smsMobile`, exportés de
  `PremierMailGroupe.tsx`, la règle de `sms_mobile`). Props `telephone` /
  `smsPret` (fiche et écran Rendez-vous).
- Dans la liste de l'agenda, « Confirmé / Terminé » sont du suivi interne
  (`notifyCandidate: false`) ; « Annulé » ouvre le formulaire, case
  « Prévenir le candidat de l'annulation ». **Supprimer** ne prévient plus
  personne (`DELETE …?notify=1` pour l'ancien comportement) — la
  confirmation le dit et renvoie vers « Annulé ».
- Le formulaire gère Échap lui-même (capture sur `window`) : il se ferme
  seul, sans fermer la fiche ou l'aperçu dessous.
- Retirés car morts : onglet « Relances » de l'étape (moteur éteint), « Date
  proposée du rendez-vous », « En attente du candidat », Paramètres →
  « Localisation » (doublon de l'écran Implantations), Archives → « Archivés
  auto ».
- Toutes les étapes se consultent depuis le rail, y compris **à venir**
  (préparer ses pièces, envoyer son message en avance).
- `wizCand` (fiche affichée) et `s.openCand` (données) doivent rester égaux :
  un effet ferme la fiche dès que `openCand` repasse à null (Échap,
  navigation), sinon ses boutons ne faisaient plus rien.

## Refonte « visuel 3 » : menu · liste · détail (oct. 2026)

- Demande client : « rendre le CRM plus facile, il y a beaucoup d'info partout
  — travailler en entonnoir » ; quatre visuels proposés, **le 3 retenu** (menu
  à gauche, liste au milieu, détail à droite) ; « Candidats ou Localisations à
  l'arrivée ? — **les deux** » ; « le plus avancé = **l'étape la plus haute** »
  (à étape égale : le mouvement le plus récent, `bouge`).
- **`Navigation.tsx`** (`NavLaterale`) remplace la barre du haut : logo,
  recherche globale (mêmes résultats qu'avant, liste élargie), entrées avec
  pastilles (Candidats = dossiers « À traiter », Messagerie = non lus), entrées
  du bas, compte. Sous 1000 px : une barre en haut, entrées sur une ligne qui
  défile (`.crm-nav*`, `styles.css`) ; au téléphone (≤ 760 px) une barre
  d'onglets en bas (voir « Téléphone »). Classes `.crm-shell` / `.crm-corps`.
- **Candidats** (`VueCandidats.tsx`, vue `parcours`) : au milieu la liste
  CLASSÉE (étape la plus haute d'abord, séparateurs par étape ; « À traiter »
  garde l'ordre de ses motifs), avec recherche, « Afficher » (À traiter · En
  cours · Dormants · Tous · Arrêtés — les anciens périmètres), « 📍 Lieu »
  (liste déroulante, même clé `lieuDe`), « ✉ Écrire à ces N », le bandeau du
  1er e-mail en une ligne, et une colonne FIXE de 50 px par ligne (badge
  d'étape, « Nouveau » abricot dessous). À droite : **la fiche du candidat
  choisi — `FicheCandidat` elle-même, prop `inline`** (même composant, mêmes
  gestes : la règle « une seule surface » tient ; `ficheEl(inline)` dans
  `App.tsx`), seulement à partir de **1280 px** (`ficheInline`) ; en dessous,
  la fiche s'ouvre en modale comme avant. Sans candidat choisi : **vue
  d'ensemble** (`VueEnsemble`) = l'entonnoir des 14 étapes (un clic filtre la
  liste : `etapeFiltre`, puce « Étape n ✕ ») ET les localisations classées
  par leur candidat le plus avancé (un clic ouvre le lieu) — « les deux ».
- **Encore plus simple** (client : « encore faciliter la compréhension ») :
  · sous le nom, **le lieu seul**, court (`lieuCourt`). Les petites phrases
  de geste (« Rien de prévu · 21 j sans mouvement », « Rappel en retard : … »,
  « Appeler · nouveau lead… », `gesteLigne`) ont été **retirées** (client,
  oct. 2026 : « retirer tous les petits textes type rien de prévu, 21 j sans
  mouvement, rappel en retard… ») — de la liste, de « Commencer ici », de
  l'onglet Nouveaux et de « Ses candidats » d'un lieu (qui montre le nom de
  l'étape). Ne pas les remettre : ce qu'attend un dossier se lit sur sa fiche,
  dans « À traiter » et dans « Pour développer » d'un lieu ; la vue « ⊞
  Tableau » garde ses colonnes (motif, immobile, rappel) ;
  · avatars NEUTRES : une seule couleur porte un sens sur la ligne, celle de
  l'étape (badge « 3/14 ») ;
  · filtres : deux puces **À traiter · En cours** (les listes qu'on travaille)
  et « Plus… » (Dormants · sans nouvelles, Tous, Arrêtés) ; « 📍 Lieu »,
  « ✉ » (écrire à la liste) et « ⊞ » (vue tableau) sur une ligne ;
  · **« ? »** à côté du titre : comment lire la liste (couleurs, badges,
  périmètres), sans paragraphe permanent ;
  · vue d'ensemble : carte **« Commencer ici »** en tête — les 5 premiers
  dossiers de « À traiter » (même ordre, `ordreUrgence`, tous lieux), leur
  lieu et « Ouvrir » ; « ✓ Rien en attente » quand la file est vide.
- **« 📝 Questionnaires remplis » EN TÊTE de la vue d'ensemble** (client,
  oct. 2026 : « le plus important est la liste de personnes qui ont rempli le
  formulaire par localisation et le % de remplissage par total candidat ; le
  reste des données n'est pas grave ») : `QuestionnairesParLieu`
  (`VueCandidats.tsx`, données `formsLieux` d'`App.tsx`). Total = dossiers
  OUVERTS du lieu (`lieuxVue`, clé `lieuDe`) ; « rempli » = une réponse à son
  adresse (`formulairesDe`, la lecture du badge « Formulaire ») — sans e-mail,
  pas de rattachement. En-tête : % et « x / y candidats » de tout le réseau,
  liste « Tous les questionnaires » ou l'un d'eux. Une carte par lieu où
  quelqu'un a rempli (classées par nombre) : « x/y » et % en colonnes fixes
  (vert ≥ 50 %, ambre ≥ 20 %, rouge dessous), barre, puis les personnes —
  badge d'étape · nom · « Nouveau » (colonne de 62 px) · date ; un clic ouvre
  sa fiche ET ses réponses (client : « arriver directement là où ils ont
  rempli le questionnaire » — `openAnswers`, la modale du lien
  `#candidat=…&form=` ; questionnaire choisi, sinon le dernier rempli), le nom
  du lieu filtre la liste. `openAnswers` ne reprend les réponses déjà chargées
  que si elles sont celles de CE candidat (même formulaire, autre fiche). Les lieux à 0 % tiennent sur une
  ligne dessous. **C'est tout le contenu de la vue d'ensemble** (client, oct.
  2026 : « retire Commencer ici, Où en sont les N dossiers ouverts et
  Localisations · le plus avancé d'abord ») — ne pas les remettre : « À
  traiter » est la file, Localisations a son écran. L'entonnoir d'une étape
  (`VueEtape`) s'ouvre en cliquant le SÉPARATEUR d'étape de la liste du milieu
  (`.crm-vsep-btn`, « ÉTAPE 3 · … »).
- **« ⊞ Tableau »** : l'ancienne liste du Parcours (`ListeParcours`, colonnes,
  grille du lieu, sections, « Ranger par ») reste à un clic — une autre
  présentation de la MÊME liste, pas une seconde liste ; « ◧ Vue en volets »
  pour revenir. Choix retenu sur le poste (`localStorage`
  `atelierby.crm.vueTableau`). `LARGEUR_PARCOURS` ne vaut plus que pour elle.
- **Localisations** (`VueLieux.tsx`, vue `lieux`) : au milieu les lieux
  (`lieuxVue`, `App.tsx`) — chaque emplacement actif MÊME sans candidat (il est
  à développer), puis les libellés saisis sans emplacement, « Sans lieu », les
  attribués — classés par leur candidat le plus avancé ; badge d'étape et
  pastille « à faire » en colonnes fixes. À droite le lieu choisi : chiffres
  (en cours, le plus avancé, arrivés en 30 j, à faire), **« Pour développer »**
  (gestes déduits, du plus urgent au plus lointain : chaque motif « À traiter »
  `gesteDe`, faire passer le plus avancé à l'étape suivante, relancer les
  dormants, aucun candidat → campagne, pré-étude à déposer, étude complète dès
  l'immersion — elle part avec le DIP —, dossier d'implantation dès l'étape 6,
  lieu non créé dans le CRM), **« Ses candidats »** (classés ; un clic ouvre la
  fiche en modale, on revient au lieu) et **« Le lieu lui-même »** (pré-étude,
  étude complète, photo, page franchise, carte, campagne active — par
  `emplacementIds` —, dossier d'implantation — `listImplantations`, `oppId`).
  Libellés de statut = ceux de « Gérer les emplacements » (`KINDS`). Sous
  1000 px le détail remplace la liste (« ‹ Toutes les localisations »).
- Ce qui a changé de place : Emplacements (carte et gestion) et Implantations
  dans le menu DÉVELOPPEMENT (voir « Portail Recrutement & Développement ») et
  depuis Localisations (« 🗺 Carte », « ✎ Gérer ») ; Paramètres, Aide et
  Déconnexion en bas du menu (plus de menu du compte).
- **L'entonnoir DANS une étape** (client : « l'entonnoir dans chaque étape ») :
  cliquer le séparateur d'une étape dans la liste filtre la liste ET ouvre à droite
  `VueEtape.tsx` — les paliers sont les **cases « À cocher » de l'étape**
  (`stage.jalons`, dans leur ordre) en chevrons : « à l'étape » → chaque case
  (combien l'ont franchie, cumulé) → « prêts à valider ». Modèle séquentiel :
  un dossier est bloqué à sa PREMIÈRE case non faite. Une carte par palier
  bloquant (qui, pourquoi selon le type de case, noms cliquables, délai
  « dès le … ») et UN geste de groupe : case `mail` de l'étape 1 → l'envoi
  groupé du 1er e-mail (`PremierMailGroupe`, seulement les `rienRecu`) ; case
  `formulaire` → « ✉ Relancer les N » ; sinon « Ouvrir le premier » ; partout
  « ✉ Écrire aux N ». La VALIDATION reste dans la fiche (e-mail relu, pièces,
  délai). Étape sans cases : on le dit, lien vers les réglages.
  · **Une seule règle des cases** : `casesPour(c, i, sources)` (`App.tsx`),
  lue par la fiche (`casesEtape`, sources = fil, rendez-vous, questionnaires
  et immersions du candidat ouvert) ET par l'entonnoir (sources de TOUS :
  `GET /messages/etapes` → `mailsEtapes()` — e-mails sortants partis, tags et
  date, sans corps —, `listAppointments()`, `listImmersions()`, réponses aux
  questionnaires). Ne pas en écrire une seconde.
- **Grand écran** (client : « optimaliser toutes les pages pour desktop
  view ») : chaque écran a sa largeur utile (`LARGEUR_VUE`, `App.tsx` — Leads
  et Messagerie 1680, Emplacements 1480-1600, Implantations 1520, Analyse
  1480, Rendez-vous et Documents 1440, Paramètres 1320 : des phrases et des
  champs, plus étroits pour se lire ; 1120 par défaut). À partir de 1500 px :
  six indicateurs de l'Analyse sur trois colonnes (`.crm-tiles-6`),
  Messagerie avec colonne des noms et fil élargis ; écran haut : les listes de
  la Messagerie prennent la hauteur de la fenêtre. À partir de 1700 px : liste
  des volets à 420 px, vue d'ensemble en trois colonnes (Commencer ici ·
  étapes · lieux, `.crm-ens-grille`), détail d'un lieu en trois colonnes
  (`.crm-lieu-grille`, `.crm-lieu-droite` en `display: contents`).

## Téléphone (≤ 760 px) : le CRM comme une application (oct. 2026)

- Client : « retravailler toutes les vues mobiles si je veux l'utiliser sur
  mon téléphone ». Tout passe par des classes et `@media (max-width: 760px)`
  (`styles.css`, bloc « Téléphone ») : **rien ne change au-delà de 760 px**
  (tablette 761-1000 : la barre du haut d'avant ; bureau : le menu latéral).
- **Menu** (`NavLaterale`, `Navigation.tsx`) : en haut le logo et la recherche
  seulement ; les écrans dans une **barre d'onglets en bas** (`.crm-tabbar`,
  `.crm-ong*`) — Candidats · ✦ Nouveaux (doré) · Leads · Messagerie (prop
  `onglets`, pastilles comprises) · « ••• Plus » = une feuille (`.crm-plus`)
  avec tous les autres écrans en grille, le compte et la déconnexion ; « Plus »
  prend le nom de l'écran ouvert quand c'en est un (« Analyse »). Échap ferme
  la feuille. Le bouton « Note rapide » (`.crm-fab`) et les messages
  (`.crm-flash`, pleine largeur) passent au-dessus de la barre.
- **Fiche candidat** (`FicheCandidat.tsx`, `.crm-fiche-*`) : plein écran ; en
  tête nom, badges (langue, lieu souhaité, formule, statut) puis « 📞 Appeler »
  (lien `tel:`) et « ✉️ Écrire » sur toute la largeur ; le rail sans les dates
  (`.crm-rail-date`), l'étape et « qui » dessous ; UNE colonne qui défile
  (coordonnées, À cocher, Arrivée, Prochaine étape, puis les onglets Fil ·
  Documents… collés en haut) ; barre du bas : **Valider l'étape** sur toute la
  largeur, puis « ↩ Précédente · ★ Retenir · ⛔ Arrêter » sur une ligne
  (`.crm-fb-*`, libellés courts `.crm-m-court` / `.crm-m-long`), la raison
  d'un blocage au-dessus. Mêmes gestes qu'au bureau : la règle « une seule
  surface » tient.
- **Tableaux → cartes** (cellules vides masquées, en-têtes réduits à la case
  « tout sélectionner » et aux tris utiles) : Leads → Réponses & tri
  (`.crm-rt-*` : case · nom · tri proposé · formule, puis lieu/étape/arrivée/
  statut, puis les réponses en badges) · Newsletters → Destinataires
  (`.crm-nll-*`) et Types (`.crm-nl-t-*`) · Rendez-vous (`.crm-rdv-*` : le
  titre ne s'écrase plus mot par mot) · Documents (`.crm-doc-*`). Au bureau,
  les colonnes FIXES restent (règle des badges alignés).
- **Grandes fenêtres en plein écran** (`.crm-plein-fond` sur le fond ; la
  carte est son DERNIER enfant) : aperçu d'e-mail d'étape, réponses au
  questionnaire, Nouveau candidat, Écrire, Informer un groupe, envoi groupé du
  1er e-mail, rendez-vous, importer une pièce, e-mail automatique, éditeur de
  newsletter (envoi), saisie d'un questionnaire. Les petites confirmations
  restent centrées. Une nouvelle grande fenêtre prend la même classe.
- **Aperçus d'e-mail** : `apercuEtroit()` (`docmerge.ts`) resserre le gabarit
  de 600 px à la largeur du cadre — APERÇU seulement, l'e-mail envoyé ne
  change pas (au-delà de 600 px, rien ne bouge).
- Leads : la raison et le remède de la **Sonde Meta** se déplient avec
  « Pourquoi · que faire » (`.crm-sonde-long`) — le bandeau occupait tout le
  premier écran ; le titre rouge (l'état) reste visible.
- Localisations : sans lieu choisi, le détail du premier lieu ne s'ajoute plus
  sous la liste (sous 1000 px, le détail REMPLACE la liste).
- Champs à 16 px au téléphone : sinon iOS zoome à chaque saisie.
- **Lisibilité au téléphone, 9 nov. 2026** (client, capture de la Messagerie : « certaines vues et fonctions sont
  illisibles sur mobile ») : **Messagerie** — sous 820 px, UNE liste déroulante (`.crm-msg-dossier-mob` : Dossiers ·
  Étiquettes · Prospects qui ont des messages, avec leurs nombres) remplace les colonnes qui défilaient de côté ;
  « Auto : 10 s » et « Relever les e-mails » restent au bureau (`.crm-msg-auto`, `.crm-msg-relever`) ; recherche
  « Rechercher… » (le dossier au survol). **Analyse** — `Cols` (colonnes verticales) passe en barres couchées (`Bars`)
  sous 760 px dès qu'il y a plus de six colonnes (`useEtroit`) : les noms des 14 étapes s'empilaient. **Newsletters →
  Calendrier** — mois en colonne de 64 px, titre de l'édition sur plusieurs lignes (`.crm-nl-mois`, `.crm-nl-titre`,
  `.crm-nl-statut`). **Étude de faisabilité** — sous 760 px la carte d'abord (60 % de la hauteur), puis le panneau de gauche et celui de droite, empilés (`.sc-haut`, `.sc-corps`, `.sc-carte`, `.sc-gauche`, `.sc-droite`, `scouting.css`). **Réseau → Échéances des baux** — chaque bail en carte : magasin et « à faire » en haut, la frise sur toute la largeur, prochaine échéance et loyer dessous (`.crm-bx-*`). **Réseau** — la carte garde 760 px et défile de côté (`.crm-res-carte`), la colonne Magasin reste en place quand le tableau défile (`.crm-res-mag`, collante). **Paramètres → Qui fait quoi** — nom et nombre sur une ligne, les étapes dessous (`.crm-qfq-*`). **Application mobile** — chaque candidat et chaque bloc en carte, en-têtes masqués (`.crm-am-*`). **Emplacements** — le nom passe à la ligne au lieu d'être coupé (`.crm-emp-txt`, `.crm-emp-nom`, `.crm-emp-nature`). Agences : les boutons de l'en-tête passent à la ligne. Recherches au texte court (« Rechercher… », les exemples au survol : Paramètres, Biens proposés, Candidats franchisés, Retours agences). Contrôle : Playwright 390 × 844, un écran après l'autre.
- **Installable sur l'écran d'accueil** : `public/manifest.webmanifest`
  (« Atelier CRM », plein écran `standalone`), icônes `public/img/icone-*.png`
  et `apple-touch-icon.png` (le « A » blanc sur bordeaux de l'onglet),
  `viewport-fit=cover` + marges `env(safe-area-inset-*)` (encoche, barre
  d'accueil de l'iPhone). Installé, l'iPhone accepte les notifications Web
  Push du CRM (`sw.js`).
- Vérifier une page au téléphone : Playwright 360 × 800 et 390 × 844 (`isMobile`),
  `document.documentElement.scrollWidth` = largeur de l'écran.

## Portail Recrutement & Développement (oct. 2026)

- Client : « le CRM devient portail de recrutement et développement — copie
  tout le module scouting dans le CRM (il restera là pour toujours), rajoute
  une section agence (contact avec agences immo et developers, récupérer via
  mail les infos, en faire des newsletters pour les nouvelles localisations) ;
  dans le rail deux menus, Recrutement et Développement ; les sous-menus de
  Recrutement restent les mêmes ».
- **Rail** (`NavLaterale`, prop `groupes`, `Navigation.tsx`) : RECRUTEMENT (les
  écrans d'avant, inchangés) · DÉVELOPPEMENT (Étude de faisabilité, Agences,
  Biens proposés, Emplacements, Implantations) · LÉGAL (Contrats, Registre
  légal — voir « Légal ») · SUIVI CANDIDAT FRANCHISÉ (Franchisés, Countdown ; client,
  31 oct. 2026 : « Countdown doit être dans un nouveau menu (Suivi Candidat
  Franchisé) » — voir « Franchisés et assistant franchisé ») ;
  chaque titre replie son groupe (choix du poste, `localStorage`
  `atelierby.crm.navReplies`), un groupe replié garde la somme de ses pastilles,
  celui de l'écran affiché reste ouvert ; tablette : titres en séparateurs sur
  la ligne qui défile ; téléphone : la feuille « Plus » range ses écrans sous
  Recrutement · Développement · Légal · Outils. Sous-titre du logo « Recrutement &
  Développement ».
- **Étude de faisabilité = le Scouting du BO consultant, RECOPIÉ** (vue
  `scouting`, `VueScouting.tsx`, chargé à la demande) : le code du BO tel quel —
  écran `web/src/scouting/scouting.js` + `scouting-tpl.js` + `scouting-bo.css`
  + `scouting-plan-i18n.js` (une instance par session, la carte gardée d'un
  affichage à l'autre),
  serveur `api/lib/scouting/{osm,google_api,dossier,pdf,routes}.php` (routes
  `/scouting/*` du BO, sous l'API du CRM). **Le BO a retiré l'écran le
  31/10/2026** : ces fichiers sont désormais la SEULE version, on les modifie
  ici. La copie suit la version EN PRODUCTION du BO (sa branche livrée,
  `claude/deploiement-application-serveur-lmz1bm`), pas sa branche `main`, qui
  était en retard : dossier d'implantation et plan d'expansion en français OU
  en néerlandais (sélecteur FR | NL `.sc-seg`, `scouting-plan-i18n.js`,
  `scoutingPlanLib` dans `dossier.php`, pied de PDF `genereLib`). L'ancien script de
  recopie (`tools/scouting-recopie.py`) est retiré — il relisait des sources du
  BO qui n'existent plus, et le relancer contre un BO ancien écraserait le
  CRM. Adaptations faites à la copie : API du CRM, Leaflet du CRM sur
  `window.L`, grille de population `public/geo/population_grid_2021.json`,
  neutres froids et graisses du style A, `setting()` → `sc_reglage()`. Les
  adaptations écrites à la main vivent dans **`lib/scouting/socle.php`** (classe `Db` sur la connexion du CRM,
  `sc_reglage` = réglage JSON de `crm_settings` (depuis le 7 nov. 2026, C2), `journalAdd` → audit du CRM,
  `magasinConnu`, `sc_schema` qui crée les tables si la base ne les a pas,
  routeur `scouting_route`) et `scouting.css` (jetons `--color-*`/`--font-*`
  du BO aux valeurs du style A, classes `btn-primary`/`btn-secondary`…).
  · **Ses propres données** (7 nov. 2026, C1 — avant : les mêmes que le BO) : tables `crm_scouting_*` (tuiles OSM des 9
  secteurs, concurrents et leurs notes, zones retenues, études locales,
  populations StatBel) et réglages `scoutingParams` / `scoutingReferences` /
  `scoutingReseau` / `scoutingMagasins` de `crm_settings` — copiés UNE fois du Cockpit
  avec le BO, qui ne garde que deux lectures pour ses écrans Développement
  commercial et Prospection (`GET /scouting/reseau` — les positions pointées
  ICI —, `GET /scouting/demarchage`) ; le CRM crée les tables s'il est seul.
  · **Relecture OpenStreetMap** (le cache `crm_scouting_tile` : 9 secteurs de
  commerces 0–8, zoning d'activité 100–108) : venue du BO avec l'écran (son
  cron `/etc/cron.d/cockpit-scouting`, retiré). Workflow **« Scouting —
  relecture OpenStreetMap »** (`.github/workflows/scouting-relecture.yml`) :
  chaque dimanche 2 h 15 UTC, et à la main (Run workflow : tout / commerces /
  zoning, forcer, secteurs). Il envoie `tools/scouting-relecture.php` par SSH
  sur stdin (rien n'est déposé) ; le script charge le CRM déployé
  (`/var/www/crm/public/api` : `db.php` + `lib/scouting/socle.php`), ne relit
  que les secteurs absents ou vieux de plus de six jours (`FRAICHEUR_S`) sauf
  `--force`, commerces puis zoning, verrou MySQL `GET_LOCK('crm_scouting_relecture')`
  — une à trois minutes par secteur ; code de sortie ≠ 0 au moindre échec (ou
  base injoignable : `db()` sort par un `exit` muet). L'écran, lui, ne relit
  qu'un secteur absent ou sur « Recharger les données ».
  · **Grille de population** : `tools/scouting-grille.py` (venu du BO) la
  reconstruit depuis le recensement Eurostat/GISCO — étapes dans son en-tête ;
  à rejouer seulement pour une nouvelle édition du recensement.
  · **CA réel des magasins** (`/scouting/reseau`, le calage) : le Cockpit
  (`/stores`, `/stores/perf`, `nl_cockpit_get` — l'API des newsletters), douze
  derniers mois clos ; position pointée sur la carte, sinon la fiche Google de
  la réputation du BO. Le panier = le dernier mois clos.
  · **Clé Google Places** (notes, avis, signe de vie des concurrents) :
  Paramètres → Intégrations → « 🔎 Étude de faisabilité (Scouting) »
  (`scouting_google_key`, jamais renvoyée — empreinte et source) ; vide = celle
  du connecteur Google du BO (plus depuis le 7 nov. 2026 : la clé de `erp_cles` seule, copiée une fois), sinon
  `GOOGLE_API_KEY`. « ⚙ Paramètres » du Scouting y mène.
  · PDF (dossier d'implantation, plan d'expansion) : wkhtmltopdf puis Chromium
  sur le serveur (`pdf.php`, la chaîne du BO, logo du CRM).
  · Point étudié à l'ouverture : prop `cible` (bien d'une agence, lien
  `#scouting=lat,lng` / `#scouting=&cp=…` → `localiserLieu`) : la carte
  attend la fin du chargement (2 min au plus) puis `evaluate(lat, lng)`.
  · Barre de commande : « Étude de faisabilité », « Agences ».
  · **Onglet « CA potentiel »** (client, 11 nov. 2026 : « dans la carte, un onglet où la carte de Belgique est la heat map du
  CA par an, suivant la concurrence et les calculs, de rouge < 500 000 € à vert + de 1 500 000 € ») : entre « Carte » et
  « Zones candidates » ; ouvre la carte sur toute la Belgique avec la couche `caHeat` (aussi dans « Ce que la carte montre »
  → « CA potentiel par an »). `grilleCa()` (`scouting.js`) : une maille d'environ 1,5 km sur l'emprise de la grille de
  population, seulement là où des gens habitent ; CA TTC du MODÈLE au point = la règle d'`evaluate` (ménages du rayon ×
  dépense × emprise réduite par les concurrents du rayon, forts × 1,5, ÷ (1 − passage)) ; mémorisée par jeu d'hypothèses
  (rayon, dépense, emprise, sensibilité, passage, seuil, données). `peindreCa()` : une seule image (canvas → `L.imageOverlay`,
  lignes espacées en Mercator), opacité 0,62, sous les autres tracés ; couleur `couleurCa` (`CA_ROUGE` 500 000 →
  `CA_VERT` 1 500 000, du rouge au vert) ; légende en tête. Un clic sur la carte évalue toujours le point.
  · **Plan d'expansion « Mes zones candidates »** (client, 11 nov. 2026 : « faire un plan d'expansion aussi avec les zones
  candidates, sélectionnées avec l'aide de la map — choix en toggle » ; maquette validée) : bascule en tête du plan
  « Automatique · N par province | Mes zones candidates · N » (`planSource` 'auto' | 'cand', choix du poste
  `atelierby.scouting.planSource`, `setSourcePlan`). En « cand », `planSelectionCandidates()` = TOUTES les zones retenues
  (`state.candidates`, `crm_scouting_candidate`) des provinces cochées (et de l'arrondissement filtré), au score — ni plafond
  par province, ni écart minimum, ni seuil ; province = celle gardée à l'ajout, sinon la commune la plus proche
  (`provCodeDe`). Même document, PDF FR | NL, CSV et « ✦ Assistant expansion » ; titre, sous-titre et méthode propres
  (`titreCand`, `sousCand`, `methodeCand`, `scouting-plan-i18n.js`). Sur la carte : le bouton de la fiche s'appelle
  « ＋ Retenir comme zone candidate » (déjà retenue à 300 m près : « ✓ Zone candidate nº N · Plan d'expansion › »), les zones
  retenues sont des ronds verts NUMÉROTÉS dans l'ordre du plan (`candidatesOrdre`), et l'onglet « CA potentiel » porte
  l'encart « Mes zones candidates · N » (les 5 premières, « Plan d'expansion › » = le plan en mode cand,
  `ouvrirPlanCandidates`).
- **Agences** (vue `agences`, `VueAgences.tsx`, `api/lib/agences.php`, routes
  `/agences*`) : liste au milieu, fiche à droite (comme Localisations ; sous
  1000 px la fiche remplace la liste).
  · Tables : `crm_agences` (nom, type agence / promoteur / autre, site,
  **domaine des e-mails** — saisi ou déduit du site / de l'e-mail général,
  jamais un domaine public `AG_DOMAINES_PUBLICS` —, adresse, zone couverte,
  statut actif / à contacter / en pause, notes) · `crm_agence_contacts`
  (prénom, nom, fonction, e-mail, téléphone, langue, `nl_choix` = « Ne reçoit
  pas », `nl_stop` = désinscrit) · `crm_agence_biens` (titre, adresse, CP,
  ville, surface, loyer / mois, prix, lien, statut proposé → à étudier →
  visité → retenu / refusé, `msg_id` e-mail d'origine, `opp_id` emplacement
  créé, lat/lng). Schéma : `ag_schema` (drapeau `agences_schema_v`).
  · **E-mails « récupérés »** : rien n'est recopié — les e-mails que la relève
  IMAP range dans `crm_messages` appartiennent à l'agence dont un contact a
  l'adresse (expéditeur ou destinataire) ou dont le domaine est le sien
  (`ag_where_mails`). Fiche : la liste, dépliable ; ouvrir l'agence les marque
  lus. **« E-mails à rattacher »** en tête de la liste : e-mails reçus (180
  jours) sans fiche candidat ni agence, rangés par domaine, quand le domaine,
  l'objet ou le texte parlent d'immobilier (`ag_a_rattacher`) → « ＋ Créer »
  préremplit l'agence (nom tiré du domaine, site, contacts trouvés) ; jamais
  créée seule.
  · **Un e-mail → un bien** : « ＋ En faire un bien » lit adresse, CP + ville,
  surface (m²), loyer (€ / mois), prix, lien (`bienDepuisMail`) — à vérifier
  avant d'enregistrer. Un bien : « 🔎 Étudier » (situé par `localiserLieu` s'il
  n'a pas de position, passe « à étudier », ouvre l'Étude de faisabilité sur
  lui) · « ＋ Emplacement » (l'assistant `NouvelEmplacement`, prop `initial` :
  ville, CP, adresse, surface, position ; à la création le bien passe
  « Retenu » avec son `oppId`).
  · **Biens proposés** (vue `biens`, `VueBiens.tsx`, menu Développement ;
  client, oct. 2026 : proposition validée « fais 1, 2 et 3 ») : TOUS les biens
  de toutes les agences (`GET /agences/biens`, agence et type compris) en
  colonnes Proposé · À étudier · Visité · Retenu (« Refusés N » les ajoute) ;
  glisser une carte change son statut (au téléphone : la liste du statut sur la
  carte, colonnes empilées ; deux colonnes sous 1100 px). Sur chaque carte les
  MÊMES gestes que la fiche d'agence : « 🔎 Étudier » (`etudierBien`, exporté
  de `VueAgences.tsx`), « ＋ Emplacement » (l'assistant prérempli, le bien
  passe « Retenu »), le nom de l'agence ouvre sa fiche (prop `ouvrir` de
  `VueAgences`). Recherche (adresse, ville, agence) et filtre par agence.
  · « ✉ Écrire » : un e-mail par contact coché (`{prenom}` `{nom}`
  `{agence}`), tracé dans `crm_messages` (`prospect` NULL, étiquettes
  « Agence,<nom> ») — il apparaît dans la fiche de l'agence.
  · **Newsletter « Nos nouvelles localisations »** : public **« Agences
  immobilières »** (`agences`, `NL_PUBLICS` / `PUBLICS`) = les contacts des
  agences (`GET /agences/contacts`), sauf « Ne reçoit pas » et désinscrits ;
  l'envoi (`/nl/editions/{id}/envoyer`) reconnaît une adresse de contact
  d'agence (nom, langue, choix), la trace porte « Agence,<nom> », le pied dit
  « … en contact avec L'Atelier By pour ses recherches de locaux »
  (`pourquoi_agence`) et la désinscription (`/nl/stop`) pose
  `crm_agence_contacts.nl_stop`. Type semé UNE fois (`nl_agences_2026_10`) :
  tous les 3 mois (le 20), titre, texte « Voici les emplacements où nous
  cherchons un local commercial et un franchisé… », bloc emplacements libres,
  bouton ; NL / EN fournis (« ia », à relire). « ✉ Newsletter » en tête de
  l'écran Agences ouvre les Newsletters.

## Agences : trouver les agences de toute la Belgique et leur écrire (1er nov. 2026)

- Client : « récupérer les agences immobilières et créer les fiches ; leur envoyer un mail type
  (français ou néerlandais) avec une annexe — brochure de présentation et ce qu'on cherche comme
  emplacement » ; « même pour toute la Belgique » ; choix : Google autour des lieux, PDF généré par
  le CRM, envoi groupé + fil. Serveur `lib/agences_prospection.php` (chargé par `agences_route`
  pour `/agences/(recherche|pistes|modele|envoi|brochure)`), écran `ProspectionAgences.tsx`
  (`TrouverAgences`, `EnvoiAgences`), boutons « 🔎 Trouver » et « ✉ Envoi » en tête de l'écran Agences.
- **Trouver** : Google Places (la clé du Scouting, `GoogleApi::config()`), « agence immobilière à
  <commune> » / « immokantoor in <commune> » (langue d'après le CP), `includedType`
  real_estate_agency, 3 pages au plus (60) par commune ; l'écran envoie les communes de la table
  bpost (`chargerCp`, une par commune, le plus petit CP) par lots de 4 — « Toute la Belgique » ou une
  province ; barre d'avancement, « ■ Arrêter ». Résultats dans **`crm_agence_pistes`** (clé = fiche
  Google : jamais en double ; nom, adresse, CP, ville, province `be_province`, langue `agp_lang_cp` —
  1500-3999 et 8000-9999 = NL, sinon FR —, site, téléphone, note) ; chaque commune cherchée dans
  `crm_agence_recherches` : passée pendant 30 jours sauf « Refaire » (une recherche nationale
  reprend où elle s'est arrêtée). Coût : 1 à 3 appels Google par commune (~580 communes).
  `GOOGLE_PLACES_BASE` pour les essais.
- **E-mail** (Google ne le donne pas) : « 🔎 Chercher les e-mails » → `POST /agences/pistes/emails`
  (6 par appel) — page d'accueil du site puis jusqu'à deux pages « contact » (`agp_email_du_site` :
  mailto, texte, « [at] » ; images, sentry/wix, no-reply écartés ; même domaine et info@/contact@
  d'abord, les autres au survol). Lecture prudente `agp_lire_page` : http(s), ports 80/443, IP
  PUBLIQUE seulement (résolue puis épinglée, redirections suivies à la main), 6 s, 600 Ko
  (`AGP_LOCAL_OK=1` : essais locaux seulement). États : trouvé · introuvable sur le site · site
  illisible · pas de site ; un clic sur l'e-mail le corrige (`/agences/pistes/maj`, « manuel »).
- **Créer** : cases cochées → `POST /agences/pistes/creer` : fiche d'agence (statut « à contacter »,
  zone = province, note Google, `crm_agences.place_id`) + un contact « Agence » (e-mail, téléphone,
  langue) ; une agence déjà connue (même fiche Google, même domaine ou même nom) n'est pas recréée
  (« Déjà connue »). « Écarter » range une piste à part. Rien n'est créé sans clic.
- **Brochure PDF, deux pages A4** (`GET /agences/brochure?lang=fr|nl`, session ; `agp_brochure_html` →
  `docpdf_rendre` ; client, 2 nov. 2026 : « qui nous sommes, 100 à 150 m² si possible casco, parking de
  15 places min, des candidats dans toute la Belgique, des photos de l'intérieur et de l'extérieur de
  nos boulangeries, le site, Facebook et Instagram ») : page 1 = logo, titre, « Qui sommes-nous », une
  bande de trois photos de produits (`public/img/agences/*.jpg`, `agp_produits`), « Ce que nous
  cherchons » en cases (une ligne « Libellé : valeur » des critères = une case), bandeau bordeaux des
  candidats ; page 2 = « Où nous cherchons » (dix villes au plus, les autres nommées dessous :
  `agp_emplacements`, Disponible / Prospection ni archivés ni attribués), « Nos boulangeries » (quatre
  photos), conclusion, contact, liens. Photos de nos boulangeries (`agp_photos_dispo`) = images des
  📁 Fichiers des emplacements « Ouvert » et du projet « Réseau » (0) — jamais d'un lieu à l'étude —,
  extérieur puis intérieur d'office, ou celles cochées (`photos`, 4 au plus) ; recadrées par GD au format
  de leur case (`agp_img`, data: — wkhtmltopdf ignore object-fit) ; à défaut, des produits (« Nos
  produits »). Les photos rapetissent quand le tableau s'allonge : la page 2 reste UNE page. Liens
  (`liens` : site, page franchise, Facebook, Instagram ; vide = pas affiché ; Facebook et Instagram À
  RENSEIGNER par le client). Textes FR / NL éditables (« ✎ Texte de la brochure » : titre,
  présentation, critères, phrase des candidats, conclusion, contact, liens, photos à cocher,
  « ＋ Photo » → Fichiers → Réseau → Photos), réglage `agences_prospection` (`GET|PUT /agences/modele`,
  `photosDispo`). Un réglage qui portait encore les anciens textes par défaut (70-150 m², e-mail sans
  critères) prend les nouveaux (`AGP_ANCIENS`) ; un texte écrit par le client reste.
- **Brochure « Emplacements » de la marque** (client, 5 nov. 2026 : « ce sont les annexes pour l'envoi aux
  agences immobilières ») : deux PDF de deux pages (150–200 m², 10 places de parking, loyer 48 000 €/an max.,
  situation, bâtiment, commerces voisins, contact Pierre Boseret ; page 2 = visuels des boutiques) rangés dans
  `lib/agences/emplacements-fr.pdf` / `-nl.pdf` (photos recompressées en JPEG par Ghostscript : 6,5 Mo → 540 Ko,
  texte et polices intacts). **C'est la brochure jointe d'office** (réglage `agences_prospection.source` =
  `fichier`, nom « L’Atelier By - Emplacements.pdf » / « … - Locaties.pdf ») ; puces « Emplacements (PDF) ·
  Générée par le CRM » dans l'Envoi (`crm` = la brochure composée ci-dessus, « ✎ Texte de la brochure » ne
  s'affiche qu'alors). `agp_brochure_pdf($lang, $source)`, `GET /agences/brochure?source=`. L'Assistant
  expansion joint la même. Le mail type par défaut dit les mêmes critères (150 à 200 m², 10 places, 48 000 €) ;
  l'ancien défaut est dans `AGP_ANCIENS`. Une nouvelle version de la brochure = remplacer les deux fichiers.
- **Envoi** (`EnvoiAgences`) : contacts des agences (Jamais contactées par défaut · Déjà · Toutes,
  province, langue, recherche ; sans e-mail / désinscrit / « Ne reçoit pas » grisés), mail type FR | NL
  éditable (`{salutation}` = « Bonjour Marie, » / « Madame, Monsieur, », NL « Beste Marie, » /
  « Geachte heer, mevrouw, » ; `{agence}` `{ville}` `{prenom}` `{nom}` `{moi}`), « Joindre la brochure
  PDF » (celle de SA langue), « 👁 Aperçu » (`apercu: true`, rien ne part), puis `POST /agences/envoi`
  par lots de 5 : trace dans `crm_messages` (étiquettes « Agence,<nom>,Prospection », le fil de
  l'agence), `crm_agence_contacts.prospecte_le`, l'agence « à contacter » passe « active ». Un contact
  contacté il y a moins de 90 jours est signalé à la confirmation. Les réponses arrivent par la relève
  IMAP, rangées sur l'agence. Ligne « répondez STOP » au bas du mail type : un STOP se pose à la main
  (« Ne reçoit pas » sur le contact).
- **SMS après l'e-mail** (client, 1er nov. 2026 : « rajouter envoyer un SMS : Bonjour, je vous ai envoyé
  un mail ; si pas visible, aller voir dans vos spams. Merci, Pierre ») : case « + SMS » de l'Envoi
  (cochée d'office, grisée sans SMS connecté), texte FR / NL éditable (bloc `sms` du réglage
  `agences_prospection`, tout en GSM-7 : 1 SMS ; compteur `coutSms`). Il ne part qu'APRÈS un e-mail
  parti et seulement vers un MOBILE (numéro du contact, sinon de l'agence — `sms_e164`, `sms_mobile` ;
  colonne FIXE « SMS » de 54 px : mobile / fixe / —), avec accusé de réception et la copie de
  supervision (`sms_copie_numero`) ; trace `crm_messages` canal `sms` (`to_addr` = l'e-mail du contact :
  il apparaît dans le fil de l'agence, étiquettes « Agence,<nom>,SMS »). `GET /agences/sms-pret`.

## Agences : accusé de lecture et brochure en lien suivi (7 nov. 2026)

- Client : « est-ce qu'on peut récupérer les confirmations d'ouverture des mails des agences ? » — trois options
  proposées (pixel invisible écarté : faux « ouvert » d'Apple Mail, Outlook qui bloque les images, consentement) ;
  **2 et 3 combinées**, maquette validée « ok code ». Serveur `lib/agences_suivi.php`, écran `SuiviEnvoi.tsx`.
- **Deux interrupteurs** (46 × 27, `BlocSuiviEnvoi`) dans l'Envoi des Agences ET l'étape 3 de l'Assistant expansion,
  allumés d'office, choix du poste (`atelierby.crm.agencesSuivi`, `lireSuiviEnvoi`) ; la relance des Retours les suit.
  `POST /agences/envoi` reçoit `lien` et `accuse` :
  · **Brochure en lien** : pas de PDF joint ; un bouton « 👉 Voir la brochure : <lien> » (NL « Bekijk de brochure »)
  dans l'e-mail (`ags_texte_avec_lien` : `{brochure}` dans le texte = à cet endroit ; sinon « en pièce jointe » /
  « In bijlage » deviennent « ci-dessous » / « Hieronder » et le bouton suit ce paragraphe ; à défaut après le 2e).
  Lien PERSONNEL par contact : `<crm_public_url>/api/brochure/<jeton 32 hex>` → page publique (FR/NL de l'envoi : logo,
  « Pour <agence> », « Nous cherchons un local commercial à <lieu> », 150–200 m² · 10 places · 48 k€, « Voir la
  brochure (PDF) », « Télécharger », « Proposer un bien » = mailto à l'adresse d'envoi). **Une ouverture ne compte que
  si la page la signale en JavaScript** (`POST …/vu`, 1,5 s après l'affichage) ou si le PDF est téléchargé
  (`…/pdf`), jamais dans les 20 s après l'envoi (`AGP_SUIVI_DELAI`, horloge de la base) ni pour un robot (User-Agent) :
  les antivirus de messagerie ouvrent les liens tout seuls.
  · **Accusé de lecture** : `Disposition-Notification-To` + `X-Confirm-Reading-To` et notre `Message-ID: <agp-<jeton>@…>`
  (`ags_entetes`, posés pour CET envoi par `$GLOBALS['smtp_entetes_suivants']`, lu puis vidé par `smtp_send`). La
  messagerie de l'agence PROPOSE de le renvoyer : « Pas d'accusé » ≠ « pas lu ». La relève IMAP reconnaît l'accusé
  (`disposition-notification` dans l'en-tête, ou objet « Lu : / Read: / Gelezen: … ») → `ags_accuse_recu` : par
  l'Original-Message-ID (`agp-<jeton>`), sinon le dernier envoi avec accusé à cette adresse (puis à son domaine, hors
  domaines publics) ; noté (`lu_le`), et le message est MASQUÉ (`hidden`, étiquette « Accusé de lecture » : ce n'est pas
  une réponse — il ne compte pas dans les Retours).
- Tables `crm_agence_suivi` (un envoi à un contact : jeton, msg_id, contact, agence, `expansion_id`, langue, objet, lieu,
  accuse, lien, envoye_le, lu_le, ouvertures, telechargements, première / dernière ouverture) · `crm_agence_suivi_evt`
  (chaque accusé, ouverture, téléchargement). Drapeau `agences_suivi_v`. Route publique dans `index.php` (avant
  l'authentification) : `/brochure/<jeton>[/vu|/pdf]`.
- Écrans : liste des agences = colonne FIXE de 84 px (« Brochure N× » / « Lu » / « Écrit jj/mm ») ; fiche = carte
  **« Suivi des envois »** (`SuiviAgence` : E-mail envoyé · Accusé de lecture · Brochure · Réponse, puis chaque
  évènement) et, sous chaque contact, « Écrit le … » + badges Accusé (118 px) et Brochure (150 px, ambre « Pas
  ouverte » après 3 jours) ; Retours agences → Par lieu = colonnes FIXES « Accusé » (104) et « Brochure » (120) après
  Réponses, tuiles « Accusé de lecture », « Brochure ouverte », « Aucun signe ≥ 7 j » (ni réponse, ni accusé, ni
  brochure) — `exp_retours_stats` : `lues`, `brochure`, `accuseDemande`, `lienEnvoye`, `sansSigne`.

## Localisations → « Par province » : province › arrondissement › localité, score et CA du Scouting (11 nov. 2026)

- Client : « diviser, pour les candidats et les emplacements, les provinces, ensuite arrondissement, ensuite localité ;
  sur un bouton directement dans cette liste, générer un score et un CA via le Scouting, avec édition ou correction
  manuelle possible » ; maquettes a (arbre) et b (localité dépliée, fenêtre de correction) validées, « ok code tout ».
- **Écran** `VueProvinces.tsx` : Localisations → « 🗂 Par province » (`#/localisations/par-province`, état `lieuxOnglet`
  d'App, `SECTIONS.localisations`) ; « ◧ Liste des lieux » revient aux volets. Afficher Candidats et emplacements ·
  Candidats · Emplacements ; Déplier Provinces · Arrondissements · Localités ; recherche (déplie ce qu'elle trouve).
  Colonnes FIXES : candidats 72 · emplacements 96 · score 58 (rectangle : vert ≥ 65, ambre ≥ 50, rouge dessous) ·
  CA / an HT 104 · Scouting 158. Une localité dépliée montre ses EMPLACEMENTS (Type en colonne de 96 px, score et CA
  propres) et ses CANDIDATS (badge d'étape, nom, lieu ; un clic ouvre la fiche). Au téléphone : nom, puis « 2 cand. ·
  1 empl. », score, CA, bouton (`.crm-lp-*`).
- **Tout est déduit** : localité = la COMMUNE du code postal (table bpost) ; un candidat est rangé par l'emplacement qu'il
  vise (`oppDe`), son propre code postal quand il vise une zone (« Province de … ») ou rien, sinon « Sans localité » ;
  un emplacement (ni archivé ni zone) par son code postal, sinon sa ville. Arrondissement = code INS de la commune :
  `arrondissements.data.ts` (GÉNÉRÉ par `tools/arrondissements-be.py` depuis `tools/fixtures/communes-ins.csv` —
  Wikidata — et la table bpost, ne pas éditer ; chargé à la demande), province = celle du code postal.
- **Scouting** : « ⚡ Estimer » (localité ou emplacement), « ⚡ Estimer les N » (province : celles pas encore estimées),
  « ⚡ Estimer tout le réseau » (action principale), « ↻ » relance, « ■ Arrêter ». Une file, UNE à la fois, par le moteur
  du Scouting (`etudierZone`, `moteurScouting.ts`) : la commune = tous ses codes postaux ; un emplacement = sa zone de
  chalandise, sinon sa position, sinon son code postal ; relu jusqu'à ce que le Scouting ne bouge plus (12 s au plus).
- **Serveur** `lib/localites.php` : `crm_localite_estim` (clé `c:<commune>` / `o:<id>` ; Scouting : score, CA TTC / HT
  = TTC ÷ 1,06, ménages, concurrents, codes, date, qui ; correction : score, CA HT, motif, date, qui ; drapeau
  `localites_schema_v`). `GET /localites/estimations`, `PUT /localites/estimations` {cle, scouting} ou {cle, manuel}
  (`manuel: null` = retirée). **La correction l'emporte et relancer le Scouting ne l'écrase pas.** Un clic sur score / CA
  ouvre la fenêtre (z-index 250, Échap) : la valeur du Scouting, score, CA HT, pourquoi, « ↺ Valeur du Scouting ».
  Audit `localite_correction`.

## Biens proposés → « Annonces trouvées » : les sites des agences (11 nov. 2026)

- Client : « un récupérateur d'annonces avec photos — chercher les annonces pertinentes et en créer des fiches » ;
  maquette validée, « ok code la maquette avec les sites des agences ». Immoweb, Zimmo et Immovlan interdisent et bloquent
  la récupération automatique : **seuls les sites des agences déjà en fiche (`crm_agences.site`) sont lus**.
- **Serveur** `lib/annonces.php` (`annonces_route`, routes `/annonces*` branchées dans `index.php`) — lecture d'un site
  (`ann_lire_site`, 40 s et 14 pages d'annonce au plus) : l'accueil, ses pages de liste qui parlent de commerce ou de
  location (`ann_listes`, la page 2 d'une liste paginée), puis son `sitemap.xml` ; les liens du même site classés
  (`ann_candidates` : commerce, location, identifiant ; vente, appartement, contact… écartés) ; chaque page d'annonce
  lue (`ann_analyser`) : schema.org (JSON-LD), Open Graph, puis le texte — titre, adresse, CP, ville, surface (« m² »
  près de « surface / oppervlakte »), loyer (montant en € près de « loyer / huur / mois », jamais les charges ni la
  garantie), parking (« 14 places de parking », « 6 parkeerplaatsen »), disponibilité, photos (15 au plus, logos et
  icônes écartés). On ne garde qu'un **COMMERCE À LOUER** (une vente seule, un appartement sont écartés) qui dit au
  moins sa surface ou son loyer. Lecture prudente `ann_http` = la règle d'`agp_lire_page` (http/https, ports 80/443,
  IP publique épinglée, redirections à la main ; `AGP_LOCAL_OK=1` pour les essais locaux).
- Tables `crm_annonces` (clé = l'adresse de la page, `url_h` ; statut `nouvelle` · `ignoree` · `creee`, `bien_id`),
  `crm_annonce_sites` (dernière lecture d'un site : état ok · aucune · illisible · sans_site, pages, trouvées),
  `crm_agence_bien_photos` (photos d'un bien, EN BASE, JPEG ≤ 1600 px) ; drapeau `annonces_schema_v`. Critères
  `annonces_criteres` {surfMin 150, surfMax 200, loyerMax 4000, parkingMin 10, rayon 15} (`PUT /annonces/criteres`).
- Routes : `GET /annonces` (annonces, critères, sites) · `POST /annonces/chercher` {agenceId} (un site par appel) ·
  `POST /annonces/{id}/statut` · `POST /annonces/{id}/bien` (`ann_creer_bien` : le bien de l'agence par
  `ag_bien_enregistrer`, parking, disponibilité, `expansion_id`, position, puis les photos COCHÉES — 8 au plus —
  téléchargées, réduites et gardées en base ; l'annonce passe « creee ») · `GET /annonces/{id}/photo/{i}?l=` (la photo
  servie par le CRM, réduite, cache du dossier temporaire 7 jours) · `GET /annonces/bien-photo/{id}`. `GET
  /agences/biens` rend `photoId` / `photos` (vignette sur la carte du tableau). Supprimer un bien retire ses photos et
  remet son annonce « à trier » ; supprimer une agence retire ses annonces.
- Tâche de fond : `ann_passe()` dans `crm_passes` (cron et « ↻ Rafraîchir ») — au plus une fois par heure, le site pas
  relu depuis 24 h le plus ancien (15 s).
- **Écran** : Biens proposés → onglets « Tableau des biens · N » | « Annonces trouvées · N » (`#/biens-proposes/annonces`,
  état `biensOnglet` d'App) → `VueAnnonces.tsx` : « ↻ Chercher maintenant » (les sites un par un, « Lecture de « … »… n /
  N », « ■ Arrêter »), bandeau RECHERCHE (critères cliquables → `EditeurCriteres`, « 📍 Autour des lieux de l'Assistant
  expansion · 15 km » = seulement les annonces proches d'un lieu, une annonce sans code postal reste ; « Sites des N
  agences connues » → la liste des sites lus, colonnes fixes, « ↻ » par site), puces À trier · Dans les critères
  (surface et loyer dans les critères, parking pas trop petit — inconnu accepté) · Fiches créées · Ignorées, recherche,
  lieu, tri (récentes / plus proches d'un lieu). Carte : photo, « 📷 N photos », « Nouvelle » (48 h), titre, adresse,
  distance au lieu le plus proche (centre du code postal, `centreDuCp`), surface · loyer · parking, TROIS badges de
  92 px (`criteresDe` : vert dans le critère, ambre hors critère, rouge loyer trop cher, gris inconnu), source, « ＋ Créer
  la fiche » · « Voir l'annonce ↗ » · « Ignorer » / « ↺ Remettre ». **« Créer la fiche du bien »** (`CreerFicheAnnonce`,
  portail z-index 250, Échap, plein écran au téléphone) : grande photo et vignettes à cocher (6 d'office, 8 au plus),
  texte de l'annonce, champs préremplis et corrigeables (titre, adresse, CP, ville, surface, loyer, parking,
  disponibilité, lieu de l'Assistant expansion — le plus proche à 2 × le rayon d'office —, statut), lien, « N critères sur
  3 » et le score / CA du lieu ; « Annuler » · « Créer seulement » · « Créer le bien et l'étudier 🔎 » (`etudierBien`).
  Rien n'est créé tout seul.
- **Rangées par province › arrondissement › ville** (client, 11 nov. 2026, maquette validée : « toujours trier par province
  puis arrondissement, une ligne et un carrousel pour chaque proposition », puis « des boutons filtre province, ensuite
  arrondissement, ensuite ville ») : TOUJOURS (pas de bascule). Lieu d'une annonce = `geoBe.ts` (`useGeoBe` : table bpost
  par code postal, sinon nom de commune ou de localité ; arrondissement = code INS, `arrondissements.data.ts` — la règle
  partagée avec Localisations › Par province et la newsletter des Emplacements) ; illisible = « Sans localisation », en
  dernier. Trois lignes de filtres en puces (`LignePuces`) : Province (toutes, grisées à 0 — masquées au téléphone,
  `.crm-ann-zero`) › Arrondissement (ceux de la province choisie) › Ville (ceux de l'arrondissement), chaque puce avec son
  nombre, « Filtre : … › … » et « ✕ Tout effacer ». Une carte par province (repliable, « Tout replier / déplier » : nombre,
  dans les critères, nouvelles en colonnes fixes), un en-tête par arrondissement (« Score des localités : Wavre 72 · … »,
  `crm_localite_estim`), puis une LIGNE par annonce (`LigneAnnonce`) : `Carrousel` (photo 300 × 168, ‹ ›, « n / N », vignettes
  dessous), titre, adresse, distance, extrait, agence ; colonnes FIXES Surface · Loyer / mois · Parking (96 px, valeur +
  badge du critère) · Localité (104 px : score et CA HT de la commune, « à estimer ») · actions (172 px). Les colonnes passent
  sous le texte quand la place manque (`.crm-ann-droite` en flex-wrap) ; au téléphone, une carte (`.crm-ann-*`).

## Emplacements → newsletter aux candidats de la ville, de l'arrondissement ou de la province (11 nov. 2026)

- Client : « dans les emplacements, une icône envoyer newsletter (suivant template) aux candidats reliés à l'arrondissement,
  la ville ou la province liés à un ou plusieurs emplacements validés » ; maquette validée (« ok code les deux maquettes »).
- **Gérer les emplacements** (`Emplacements.tsx`, props `candidates`, `oppDe`, `nEtapes`, `phases`, `onFlash`,
  `onEditeurNl` passées par App) : une case par ligne, et sous le badge de type « ✓ validé / à valider · N candidats »
  (`.crm-emp-nl` ; N = candidats de son ARRONDISSEMENT, dossiers ouverts) ; « ✉ » en tête des actions. **Un emplacement
  précis doit être validé pour le réseau** (code postal et CA, fiche → bloc Réseau : `GET /reseau` → `valides`) — sinon
  case et ✉ grisés, avec la raison ; une zone (province, région) s'écrit sans. Dès qu'une case est cochée, barre bordeaux
  « N emplacements sélectionnés · … » + « ✉ Newsletter aux candidats de ces lieux · N ».
- **Fenêtre** `NewsletterEmplacements.tsx` (portail z-index 250, Échap, plein écran au téléphone) : type de newsletter
  (les types actifs de l'écran Newsletters ; d'office celui qui parle d'emplacement / localisation) · Candidats reliés =
  La ville · L'arrondissement (d'office) · La province, chacun avec son nombre, « Dossiers arrêtés aussi » · ce que couvre
  chaque emplacement (commune · arrondissement · province ; deux lieux de la même zone = « même zone ») · destinataires
  cochés d'office (colonnes fixes : localité · étape · langue · état Reçoit / Ne reçoit pas / Désabonné(e) / Sans e-mail —
  les trois derniers jamais cochables ; une fiche « retirée » de la liste de diffusion n'apparaît pas) · à droite l'aperçu
  FR | NL (`POST /nl/apercu` sur les blocs du type, contexte = les villes ; `apercuEtroit`). Relié = `candidatsRelies` :
  la commune du candidat (`lieuCandidat`, `geoBe.ts` — l'emplacement qu'il vise, sinon son code postal / sa localité, sinon
  son lieu saisi ; la règle de Par province) dans la zone, OU un candidat qui vise l'un de ces emplacements.
- **Envoi** : une édition PONCTUELLE du type (`POST /nl/editions`, cle `libre`, titre « <type> — <villes> », contexte
  {lieu, ville, oppId}) créée au premier geste (test, éditeur ou envoi), puis `envoyerNl` par lots de 40 — la route des
  newsletters (sa langue, « Ne pas envoyer » et désabonnés écartés, trace au fil). « M'envoyer un test » ;
  « Ouvrir dans l'éditeur › » ouvre cette édition dans Newsletters (prop `ouvrirEdition` de `Newsletters`, état `nlOuvrir`
  d'App) pour la retoucher avant l'envoi. Bilan : envoyés, échecs, non traduits, écartés, déjà reçue.

## Emplacements → « ✦ Assistant nouveaux emplacements » (11 nov. 2026)

- Client : « un assistant : générer les nouveaux emplacements, valider les nouveaux emplacements, envoyer une newsletter
  aux candidats (avec ou sans SMS) » ; maquette validée (« oui code le »). Bouton à côté de « + Ajouter un emplacement »
  (Gérer les emplacements) → `AssistantEmplacements.tsx` (portail z-index 230, rail de 4 étapes, Échap / ✕ demandent
  confirmation dès qu'un emplacement est créé — il reste dans la liste).
  1. **Générer** : propositions des annonces « dans les critères » (`criteresDe`), des zones candidates du Scouting
  (`GET /expansions` → `zones` ; CA HT = TTC ÷ 1,06) et des biens « Retenu » sans emplacement (`/agences/biens`), filtrables
  par source, plus « ＋ À la main » par code postal ; colonnes fixes (source · surface · loyer · score · CA HT · « Déjà là ? »).
  Un code postal qui a déjà un emplacement (non archivé, pas une zone) ou un autre lieu coché (« même code postal ») n'est
  pas recréé. Type à la création : Prospection (d'office) ou Disponible. « Créer » = `saveOpportunity` (nature emplacement,
  CA prévu = le CA proposé) ; un bien d'agence reçoit son `oppId`.
  2. **Valider** : code postal, zone de chalandise (« à tracer » se fait dans Éditer — avertissement, pas un blocage), CA
  potentiel HT (champ ; « ⚡ Estimer (Scouting) » = `etudierZone` sur le code postal), score, pré-étude (« 📄 Créer le PDF » =
  `pdfZone` puis `market-file` slot pre), « Valider » = `validerReseau` (la case du bloc Réseau ; exige code postal et CA).
  3. **Newsletter** : `useNlLieux` / `NlReglages` / `NlApercu` (`NewsletterEmplacements.tsx`, LA même fenêtre que le ✉ des
  emplacements) sur les seuls emplacements validés, plus **« Prévenir aussi par SMS »** (grisé sans SMS connecté) : textes
  FIXES FR / NL / EN `SMS_EMPLACEMENT` modifiables ({prenom} {ville} {moi}), compteur `coutSms`, colonne SMS des
  destinataires (mobile · « ⚠ fixe » · « sans mobile », `e164` / `smsMobile`), aperçu en bulle.
  4. **Envoyer** : récapitulatif (créés, validés, e-mails par langue, portée, SMS) → e-mails par la route des newsletters
  (édition ponctuelle du type), PUIS les SMS (`POST /sms`, étiquettes « Newsletter, Nouvel emplacement » : fil de la fiche,
  copie de supervision, accusé) aux mobiles dont l'e-mail est parti ; bilan e-mails + SMS.

## Relève des e-mails reçus : client IMAP du CRM (9 nov. 2026)

- Client : « j'ai des réponses de mail des agences mais je les vois pas ». Cause (diagnostic du 9 nov.) : le serveur web
  est passé en **PHP 8.4** fin août 2026 ; l'extension `imap` a quitté PHP 8.4 (PECL) et seul `php8.1-imap` était
  installé → `imap_open` n'existait plus, AUCUN e-mail n'était relevé depuis le **6 août 2026** (réponses des
  candidats, des agences, rebonds, accusés). 116 e-mails aux agences partis, 0 réponse en base.
  · **Et surtout** (même diagnostic, une fois la boîte lisible) : la boîte OVH de l'adresse d'envoi (ssl0.ovh.net,
  MX de atelierby.be toujours chez OVH) ne contient que 22 e-mails, le plus récent arrivé le **6 août 2026** — les
  e-mails reçus depuis n'y RESTENT pas (redirection OVH sans copie locale, ou un logiciel de messagerie en POP qui les
  efface du serveur). Remède côté client : OVH Manager → E-mails → l'adresse → Redirections « conserver une copie »,
  ou le logiciel en IMAP / « laisser une copie sur le serveur ». Le CRM ne peut relever que ce qui est dans la boîte.
- **`lib/imap_client.php`** : le CRM parle IMAP lui-même (TLS par `stream_socket_client`, certificat non vérifié comme
  avant) — `imapc_ouvrir` (LOGIN, **EXAMINE** : lecture seule, rien n'est marqué lu), `imapc_chercher` (UID SEARCH
  SINCE), `imapc_message` (UID FETCH BODY.PEEK[]<0.800000>), puis la lecture du message ici : `imapc_entete`,
  `imapc_decoder_entete` (iconv), `imapc_adresse`, `imapc_texte` (première partie text/plain, sinon text/html sans
  balises ; base64 / quoted-printable ; jeu de caractères → UTF-8). Plus AUCUNE fonction `imap_*` de PHP :
  `imap_disponible()` (= openssl) remplace `function_exists('imap_open')` (`imapAvailable` de `/settings`).
- `imap_fetch` relève **tous** les e-mails pas encore relevés (clé `ext_uid` = hôte:utilisateur:UID), les plus
  anciens d'abord, 150 par passage (`IMAP_LOT`, 45 s au plus), `restants` rendu ; `fetchInbox` (`api.ts`) enchaîne
  jusqu'à 6 passages. Avant : les 40 plus RÉCENTS seulement — au-delà de 40 e-mails entre deux relèves (rebonds et
  réponses après un envoi groupé), les plus anciens n'étaient jamais relevés. Fenêtre : 30 jours, ou depuis le dernier
  e-mail relevé moins un jour s'il est plus ancien (rattrapage), **120 jours au plus**. `imap_dernier` = dernière relève.
- **Accusé de lecture = un VRAI accusé seulement** (`imap_est_accuse` : `report-type=disposition-notification` /
  `message/disposition-notification`, ou l'objet « Lu : / Read: / Gelezen: … ») — avant, la seule présence de
  « disposition-notification » dans les en-têtes suffisait : une réponse d'agence qui DEMANDE elle-même un accusé
  (`Disposition-Notification-To`, Outlook) était prise pour un accusé et MASQUÉE. `ags_accuse_recu` suit la même règle.
- La relève ne tourne que sur « ↻ Rafraîchir », l'ouverture de la Messagerie (et son intervalle) — le cron
  `/cron/fetch` n'est toujours pas installé chez l'hébergeur (0 appel).
- **« ↻ Rafraîchir » fait aussi le travail du cron** (client, 9 nov. 2026 : « faire tourner avec bouton rafraîchir ») :
  après la relève et le rattrapage Meta, `POST /passes` → **`crm_passes(false)`** = les passes de `/cron/fetch` sauf la
  relève (vues de compatibilité, textes du DIP, countdown, renouvellements, Publicités Meta, baux, relances
  d'immersion, leads sans réponse, sonde / relecture / leads en attente Meta) — PAS le rattrapage Meta horaire qui
  prévient (le bouton fait déjà le sien, silencieux). Le cron appelle `crm_passes(true)`. Chaque passe garde sa cadence
  (1×/jour, 1×/heure) : cliquer souvent ne refait rien. `passes_last_run` = dernier passage. Bilan du bouton :
  « N relances envoyées », « N dossiers clôturés sans réponse », « tâches de fond : échec ».
- Diagnostic : workflow « Diagnostic des réponses des agences » (`diag-agences-mails.yml`,
  `tools/diag-agences-mails.php`, lecture seule, NOMBRES seulement) — relève, dossiers de la boîte (e-mails d'agences
  par dossier, jamais relevés), e-mails d'agences en base (visibles, masqués, comptés dans Retours), PHP du serveur.

## Assistant expansion et Publicités Meta (5 nov. 2026)

- Client : « suivant les points décidés dans le plan d'expansion, envoyer les mails aux agences
  immobilières de la région (+ xx km) avec la brochure dans la langue désirée, ensuite créer une
  publicité Meta (formulaire) — tout interlié » ; « copier depuis Social l'intégralité du code nécessaire
  (et la clé en paramètre) pour que le CRM soit indépendant ; tables en crm_, clés d'intégration en
  crm_keys » ; choix : rayon 15 km d'office, pas d'emplacement créé tout seul, brochure générale dans la
  langue du lieu, agence contactée = inactive pour les suivantes, 10 €/jour pendant 60 jours, l'app de
  Social, DSA = ASIMA, visuel = image, vidéo (fichier ou lien) ou publication de la Page. Maquette v2 validée.
- **Écran** `VueExpansion.tsx` (vue `expansion`, `#/assistant-expansion`, rail DÉVELOPPEMENT juste après
  Étude de faisabilité, barre de commande « Assistant expansion ») : à gauche le point et ses cinq étapes,
  puis la liste des lieux (« ＋ Depuis le plan d'expansion », « ＋ Un lieu » par code postal) ; à droite
  l'étape. **Scouting → plan d'expansion → « ✦ Assistant expansion »** (`scouting.js`, action `expansion`,
  évènement `crm-expansion` écouté par App) : chaque point du plan devient un lieu (code postal = contour
  le plus proche ; un lieu actif de même commune + CP n'est pas recréé).
  **Zones candidates retenues** (client, 5 nov. 2026 : « je dois avoir les zones candidates retenues et partir de
  celles-là pour l'assistant ») : en tête du rail, les zones retenues dans l'Étude de faisabilité
  (`crm_scouting_candidate`, rendues par `GET /expansions` → `zones`, `exp_zones_retenues`, triées par score) — score en
  colonne fixe, nom, commune · CA k€ · état du lieu ; « Démarrer » crée le lieu depuis la zone (code postal = contour le
  plus proche de son centre, score, CA, `crm_expansions.cand_id` — `expansion_schema_v` 2) ; un lieu de même commune et
  CP déjà ouvert s'y rattache au lieu d'être dédoublé ; ensuite « Ouvrir › ». `crm_expansions.cand_id` est un BIGINT (v3, 6 nov. 2026 : l'id d'une zone du Scouting ne tenait pas en INT, « Démarrer » répondait server_error). Aucune zone : « Étude de faisabilité › ».
  **Potentiel et concurrents sur « Le lieu »** (client, 6 nov. 2026 : « le CA prévu et le score dans un beau tableau, avec
  la liste des concurrents, avis Google et photos, si pas déjà récupérés » — trois maquettes, **C retenue**) :
  `GET /expansions/{id}/potentiel` (`exp_potentiel`, LECTURE seule, aucun appel Google) — la zone retenue du Scouting
  (`crm_scouting_candidate` du lieu par `cand_id`, sinon la plus proche à 2,5 km) : **CA prévu HT = TTC du modèle ÷ 1,06**
  (le CA gardé par le Scouting est TTC — le sous-titre disait « HT » à tort, corrigé), TTC dessous, rang parmi les zones
  retenues, **score** en anneau ; « Ce qui fait le score » = ménages, marché, concurrence (boulangeries fortes : moins =
  barre pleine), emprise (gardée en fraction, rendue en %), CA au m² — chaque barre = la part de la meilleure zone retenue,
  rang « 2e/6 » en colonne fixe ; « ⤢ Voir l'étude » (`scoutingUrl`). **Concurrents** = boulangeries et pâtisseries des
  relevés OpenStreetMap du Scouting (`crm_scouting_tile`, seuls les secteurs qui touchent le cercle) dans le rayon du lieu,
  la plus proche d'abord (60 au plus), avec ce que Google en a déjà dit (`crm_scouting_competitor` : note, avis, extraits,
  lien, statut, photo — photos des 18 plus proches seulement) : numérotés et cerclés à la couleur de leur note sur la carte
  (`CarteRayon` prop `pins` : vert ≥ 4,5 · or 4–4,5 · rouge < 4 · gris sans note) et dans la liste (colonnes fixes note ·
  avis · distance, fermé grisé) ; « Photos des concurrents · Google » en grille. Ceux que l'étude n'a pas lus :
  « ↻ Lire les avis et photos » → `POST /scouting/concurrents/google` (la route du Scouting, 10 par appel, 40 au plus,
  fiche gardée 30 jours), grisé sans clé Google. Sans zone retenue : « Aucune étude de potentiel… Étude de faisabilité ↗ ».
  1. **Le lieu** : emplacement « Aucun » · « Rattacher… » (liste) · « ＋ Créer l'emplacement »
  (`NouvelEmplacement` prérempli, type Prospection) — JAMAIS créé d'office ; rayon 5-25 km (agences ET pub) ;
  communes et codes postaux du rayon (centres des contours `contoursCp.ts`, communes bpost) ; langue du lieu
  (CP 1500-3999 / 8000-9999 = NL, modifiable, « ≠ CP » si changée) ; carte Leaflet du cercle.
  2. **Agences** : « 🔎 Chercher sur Google » = `/agences/recherche` par lots de 4 communes (une commune vue
  il y a < 30 jours est passée) · « E-mails des sites » · « Créer les fiches » (les routes de la prospection)
  ; liste `POST /expansions/{id}/agences {cps}` : pistes situées dans le rayon (distance) + fiches des codes
  postaux du rayon, chaque contact **joignable** ou **inactif** (colonne FIXE de 150 px : « contacté le jj/mm
  · <lieu> » — écrit il y a moins de 90 jours, `prospecte_le` ou `crm_expansion_agences` —, « sans e-mail »,
  « ne reçoit pas ») ; les joignables sont cochés d'office, un inactif ne se coche pas.
  **Liste filtrée** (client, 6 nov. 2026 : « la liste est trop longue ») : chaque agence a UN état — Joignables · À créer
  · Sans e-mail · Déjà écrites · Toutes —, puces avec compteur (d'office Joignables, sinon À créer), recherche (agence,
  ville, e-mail), 25 lignes à la fois (« Voir 25 de plus » · « Tout voir »).
  **E-mails des agences sans e-mail** (client, 6 nov. 2026 : « rajouter à l'étape Agences : rechercher les e-mails des
  agences sans e-mail ») : « 🔎 Chercher les e-mails manquants (N) » lit le site des pistes Google jamais lues ET des FICHES
  déjà créées dont aucun contact n'a d'adresse (`POST /agences/emails-manquants` {ids}, 6 par appel, `agp_emails_manquants` :
  le site de la fiche, sinon celui de sa piste ; l'adresse générale de la fiche passe d'abord) — trouvé = l'e-mail de la
  fiche s'il est vide et le premier contact sans adresse (sinon un contact « Agence » créé, langue d'après le CP) ; état
  sur la fiche `crm_agences.email_etat` / `email_cherche_le` (`agences_prospection_v` 2), une fiche lue n'est pas relue.
  « ↻ Relire les introuvables (N) » reprend les « e-mail introuvable » / « site illisible ». Les contacts devenus
  joignables sont cochés ; badges de la colonne de 150 px : e-mail à chercher · introuvable · site illisible · pas de site.
  **Nom de la ville dans la langue de la ville** (client, 6 nov. 2026) : le Scouting nomme les communes en français
  (« Louvain », « Gand ») ; `exp_nom_local($commune, $cp, $lang)` (`lib/expansion.php`) rend le nom local d'après le code
  postal — Flandre → néerlandais (`EXP_NOMS_NL` : Leuven, Gent, Sint-Niklaas…), Wallonie → français (`EXP_NOMS_FR` :
  Luik → Liège…), 4700-4791 → allemand (`EXP_NOMS_DE` : Sankt Vith, Kelmis…), Bruxelles (bilingue) → la langue du lieu
  (`EXP_NOMS_BXL` : Ixelles / Elsene…) ; un nom absent des listes reste tel quel. Rendu `communeLocale` par `exp_ligne` :
  `{lieu}` de l'e-mail aux agences, titre et texte proposés de la pub Meta (`exp_pub_defaut`), en-tête, carte et
  emplacement créé depuis le lieu. `commune` reste le nom stocké (une pub déjà retouchée garde son texte).
  3. **E-mail + brochure** : le mail type des Agences dans la LANGUE DU LIEU (`lang` forcé, `mail` retouché
  pour ce lieu seulement, gardé dans `crm_expansions.mail` ; `{ville}` d'office remplacé par `{lieu}` = la
  commune), brochure PDF de cette langue, SMS après l'e-mail (mobiles), « 👁 Aperçu », envoi par lots de 5
  (`POST /agences/envoi` + `expansionId` → `exp_agence_noter`).
  4. **Publicité Meta** : budget/jour, durée, début, rayon, âges, texte, titre, description ; visuel =
  **Image** (📁 Fichiers de l'emplacement, sinon Réseau, ou « ＋ Importer ») · **Vidéo** (« ＋ Importer » MP4/MOV
  dans 📁 Fichiers — `proj_mime` accepte mp4/mov/m4v, signature « ftyp » — ou un lien DIRECT vers le fichier)
  · **Publication de la Page** (`GET /meta-ads/publications` : sa vidéo ou sa photo reprise) ; formulaire =
  nom, e-mail, téléphone, code postal + les TROIS questions des formulaires franchise (mêmes mots FR / NL :
  `lead_reponses_norm` les lit, « Réponses & tri ») + « De quel apport disposez-vous ? » (case, ÉTEINTE
  d'office) ; « Créer chez Meta (en pause) » puis « ▶ Publier » / « ⏸ Mettre en pause ».
  5. **Retours** (client, 6 nov. 2026 : « une boîte mails avec les retours par emplacement qui génère un emplacement (à
  valider) — un flow rapide et minimaliste » ; « triée via l'adresse d'envoi, ou le @xxxx.be » ; maquette validée) —
  `lib/expansion_retours.php`, `EtapeRetours` (`VueExpansion.tsx`). Une réponse = un e-mail ENTRANT (hors rebonds) venu
  d'une adresse écrite par l'assistant ou du même domaine (jamais un domaine public `AG_DOMAINES_PUBLICS` : l'adresse
  exacte seulement), arrivé APRÈS l'envoi ; elle revient au lieu qui a écrit à cette agence le plus récemment avant elle
  (`exp_retours_tous`), « ⇄ Autre lieu… » la range ailleurs (`crm_expansion_retours` : msg_id, expansion_id, etat '' ·
  rien · repondu). Tuiles : écrites · ont répondu (% , délai moyen) · biens · à valider · emplacements · sans réponse ≥ 7 j
  (« ↻ Relancer les N »). Onglets : **Réponses** (À traiter · Biens détectés · Classées · Toutes ; à droite le mail, le
  bien lu dans le texte — `bienDepuisMail` + parking, disponibilité ; rues flamandes d'un mot reconnues — en champs à
  vérifier, « 🏠 En faire un bien à valider » (`crm_agence_biens.expansion_id`, `parking`, `dispo`, situé par
  `localiserLieu`), « ✗ Rien pour nous », « ↩ Répondre » (e-mail tracé « Agence,<nom>,Réponse »)) · **Biens à valider**
  (cartes : surface, loyer, parking, distance au point, drapeaux ambre hors critères 150–200 m² · 10 places · ≤ 4 000 €/mois ;
  « 🔎 Étudier dans le Scouting », « ✓ Valider → emplacement » = `NouvelEmplacement` (Prospection) → bien « Retenu » +
  `oppId`, rattaché au lieu s'il n'en a pas, « 📅 Visiter » (date, heure → statut visité, note), « ✗ » = motif (Trop
  petit · Trop cher · Mauvaise situation · Pas de parking · Autre) et « Prévenir l'agence » COCHÉ d'office, e-mail court
  dans la langue du lieu (`texteRefus`, textes fixes), `crm_agence_biens.motif`) · **Publicité & candidats** (l'ancien
  Suivi : dépense, prospects, candidats) · **Tous les lieux** (tableau à colonnes fixes). Relance = un BOUTON (pas
  d'automatique) : agences écrites il y a ≥ 7 jours, sans réponse, pas encore relancées — `/agences/envoi` avec
  `relance` (texte `RELANCE` FR/NL, `{date}` = premier envoi, brochure, SMS facultatif ; `crm_expansion_agences.relance_le`,
  la date du premier envoi est GARDÉE ; étiquette « Relance »). Routes : `GET /expansions/retours`, `GET
  /expansions/{id}/retours`, `POST …/retours/classer|bien|repondre`, `POST /expansions/{id}/biens/{bid}` ; drapeau
  `expansion_retours_v`.
  **Sous-menu « Retours agences »** (client, 6 nov. 2026 : « les retours dans un sous-menu, en tableau » — maquette
  validée « c'est parfait, tu peux tout coder ») : vue `retours`, `#/retours-agences`, rail DÉVELOPPEMENT juste après
  Assistant expansion, barre de commande ; pastille = réponses à traiter + biens à valider (tous lieux). `VueRetours.tsx`
  = LE tableau (l'étape 5 de l'assistant l'affiche filtré sur son lieu, prop `lieu`, plus l'onglet « Publicité &
  candidats » — l'ancien Suivi) : tuiles, onglets Réponses · Biens à valider · Par lieu, filtre « Tous les lieux » et
  recherche. Réponses = tableau à colonnes FIXES (point non lu · reçu · agence · lieu + langue · objet et extrait · bien lu
  · état) ; un clic OUVRE la ligne sur place (le texte, les champs du bien, les boutons). Biens = tableau (bien · agence ·
  lieu · m² · loyer · parking · distance · « 🔎 Étudier » · statut · « ✓ Valider → emplacement » · 📅 · ✗). Par lieu =
  le tableau d'analyse, un clic filtre les réponses du lieu, « ↻ Relancer les N » ouvre la relance. **Publicité Meta par lieu** (client, 6 nov. 2026 : « un V si la publicité Meta est active et le nombre de
  leads liés, toutes les infos nécessaires ») : colonnes FIXES après « Sans réponse » — Pub Meta 104 (« ✓ Active » vert ·
  En pause · En revue ambre · Refusée rouge · Terminée ; début, durée, budget, vues, clics, relu le, refus au survol) ·
  Leads 56 (prospects de `crm_meta_resultat`) · Candidats 80 (fiches de la campagne du lieu, `crm_candidates.campaign_id` :
  ouvertes / toutes) · Dépense 80 · Coût/lead 80 ; « — » sans pub. Tuile « Leads Meta » (pubs actives, dépense, coût par
  lead). Serveur `exp_retours_pubs()` (`exp_retours_lieux` : un lieu qui n'a qu'une pub y figure aussi). Lecture unique
  `GET /expansions/retours/tout` (`exp_retours_tout` : réponses et biens de tous les lieux, chiffres par lieu).
- **Serveur** `lib/expansion.php` (`expansion_route`, routes `/expansions*` et `/meta-ads*`) : tables
  `crm_expansions` (point, rayon, langue, `opp_id`, `mail`, `pub`, `meta` = ids Meta en JSON, statut, erreur,
  `campaign_id`), `crm_expansion_agences` (qui a été écrit, quand), `crm_meta_resultat` (par jour : dépense,
  vues, clics, prospects) ; drapeau `expansion_schema_v`. Créer la pub (`exp_meta_creer`) : le formulaire
  devient un formulaire VALIDÉ du CRM (`meta_forms[formId] = {lang, oppId}` : ses leads deviennent des
  candidats du lieu, dans sa langue, par le même chemin que les autres leads Meta) et une campagne du CRM
  (`crm_campaigns`, plateforme Meta, coût = budget × jours, `meta_campaign_id`, magasin relié). `exp_passe`
  (cron, une fois par jour) relit les pubs. Un lieu avec une pub s'archive, ne se supprime pas.
- **Publicités Meta** `lib/meta_ads.php` = le code de Social & Ads RECOPIÉ (`Meta::call` → `mads_call`
  avec ses reprises, `pageTokens` → `mads_page_token`, `socLeadformBody` → `mads_formulaire_corps`,
  `socAdImageHash`, `socAdVideo` — lien `file_url` ou fichier envoyé à graph-video —, `socCreative`,
  `socAdCreate` → `mads_creer`, `socAdsSync` → `mads_lire`) : campagne OUTCOME_LEADS, ensemble
  LEAD_GENERATION (cercle autour du lieu, âge, Facebook + Instagram, budget journalier, dates de Bruxelles,
  DSA bénéficiaire et payeur), créa `link_data` (image) ou `video_data` (vidéo) avec le bouton « S'inscrire »
  vers le formulaire, pub — TOUT EN PAUSE ; au moindre échec la campagne vide est supprimée et le formulaire
  archivé. Réglages : Paramètres → Intégrations → **« 📣 Publicités Meta »** (`#/parametres/integrations/
  publicites-meta`) : compte publicitaire et Page (listes lues chez Meta après « Vérifier »), DSA (défaut ASIMA), page de
  confidentialité. **L'application = la connexion Meta COMMUNE** (client, 7 nov. 2026 : « mets aussi les Publicités Meta sur
  l'application de Social ») : `mads_config` lit `meta_app_id`, `meta_app_secret`, `meta_system_token` d'erp_cles (celle de
  Social) ; l'écran ne montre plus que « Application Meta : <id> · <qui l'a écrite> » (lecture). Les anciennes clés propres
  (`meta_ads_app_id`, `meta_ads_app_secret`, `meta_ads_system_token`) sont mises de côté UNE fois dans
  `meta_ads_avant_2026_11` (erp_cles, secret, JSON relu avant de les retirer ; `mads_commune_2026_11`, drapeau
  `meta_ads_commune_2026_11`) ; `PUT /meta-ads/reglages` n'écrit plus d'application. Le workflow « Meta — connecter
  l'application commune » (`etat`) dit aussi si le compte publicitaire et la Page sont parmi les ressources du jeton. (L'ancien « ⇄ Reprendre les clés de Social & Ads », qui déchiffrait les tables de Social
  avec sa clé maîtresse, est RETIRÉ le 7 nov. 2026 : le CRM ne lit plus rien chez Social.)
  Essais : `META_GRAPH_BASE` (faux Graph : routes `act_88/*`, `555/leadgen_forms`, `published_posts`).
- **Formulaires de Social** : l'API franchise ne lit plus ses tables — Social dit lui-même quels formulaires
  sont les siens (réponse du relais, `GET …/social/integration/formulaires`) ; voir « Connexion Meta commune ».

## Clés : erp_cles, la table commune de tout l'ERP · portails indépendants (7 nov. 2026)

- Client, 7 nov. 2026 : « les clés sont dans une table commune pour tout l'ERP ; à part les clés, tous les
  portails doivent être indépendants ; les tables et la structure intelligibles (même préfixe) » — puis
  « erp_cles oui, ajoute les dépôts, fais le tout » (propositions C1 à C12). Elle remplace `crm_keys` (5 nov.)
  et le projet `master_variable_keys` du registre des portails (`consultant_BO/docs/PORTAILS.md`).
- **`erp_cles`** (même définition dans les quatre portails, `CREATE TABLE IF NOT EXISTS`) : `cle` (clé
  primaire), **`valeur` = la clé, en clair** (choix du client du 5 nov. : « la valeur des clés en base »),
  `secret` (1 = jamais au navigateur ni au journal ; 0 = identifiant d'une intégration partagée), `indice`
  (4 derniers caractères d'un secret), `portail` (`commun` = intégration partagée ; `rec` / `mar` / `pil` /
  `frm`), `integration`, `maj_le`, `maj_par`. Le Marketing y range SES secrets chiffrés (`mar.{module}.{nom}`,
  portail `mar`, sa migration 046) ; le Cockpit y lit les clés communes et publie les siennes.
- **`lib/cles.php`** — COPIE IDENTIQUE dans `app/crm/api/lib/`, `app/api/`, `app/franchise/api/`
  (`tools/check-traduction.sh`). C'est le SEUL code du CRM qui écrit une requête sur `erp_cles` (12/12/2026 : les
  outils `deepl-sonde.php`, `diag-schema.php` — par `cles_resume`, sans valeur — et `diag-tfbuddy.php` passent par lui ;
  `php shared/bin/tests_cles_acces.php` le vérifie pour tout le dépôt, `recrutement/` compris). `CLES_NOMS` = les secrets (Meta `meta_app_secret`, `meta_page_token`,
  `meta_verify_token`, **`meta_system_token`** ; Publicités Meta ; `smtp_pass`, `imap_pass`, `smsapi_token`,
  `anthropic_api_key`, `scouting_google_key`, Google Agenda, DocuSign, **`tfbuddy_password`**, le jeton de
  service entre portails **`erp_jeton_service`**, les secrets internes `cron_token`, `nl_cle`, `cdn_cle`,
  `sms_reponse_cle`, `vapid_private`) ; `CLES_PARTAGEES` = les identifiants partagés (`meta_app_id`,
  `meta_page_id`, `meta_callback_url`, `meta_graph_version`, `meta_system_token_type/_expire`,
  `meta_relais_social`, `meta_relais_dernier`, `smtp_host/_port/_secure/_user/_from/_from_name`,
  `tfbuddy_base`, `tfbuddy_phone`, les adresses des API `rec_api_url` / `pil_api_url` / `mar_api_url`) ;
  `CLES_REC` = ceux propres au Recrutement (portail `rec`), le reste est `commun`. `setting()`,
  `tr_setting`, `sms_reglage`, `mailer.php` lisent d'abord `cles_lire()` ; `setting_put` d'un de ces noms →
  `cles_ecrire` (la ligne de `crm_settings` est retirée ; date et auteur ne bougent que si la valeur change).
- **Reprise UNE fois** `cles_migrer` (drapeau `cles_erp_2026_11`, sous `GET_LOCK`, faite par la première des
  trois applications qui lit une clé — `cles_migrer_une_fois`, marque dans le dossier temporaire ; garde
  contre l'appel imbriqué) : les lignes de `crm_keys` (une ligne encore chiffrée de la toute première version
  est déchiffrée au passage), les réglages partagés de `crm_settings` et la connexion Meta de
  `crm_meta_connexion` (`system_token`, `relais_social`…) passent dans `erp_cles`, chacune relue ; `crm_keys`
  est SUPPRIMÉE si toutes ses lignes se relisent. Écran : Paramètres → Connexions → « 🔐 Clés d'intégration »
  (administrateur, `GET /cles` : nom, **portail** — colonne FIXE de 92 px « Commune » / « Recrutement »… —,
  intégration, indice, date, lisible ; jamais une valeur, jamais un identifiant non secret).
- **Jeton de service entre portails** `erp_jeton_service` (`cles_jeton_service` : créé par le premier qui en a
  besoin ; `cles_jeton_service_ok` : en-tête `X-Service-Token`, temps constant). Routes d'intégration :
  · Recrutement → `GET /crm/api/v1/integration/recrutement/scouting-reseau|scouting-magasins` (positions des
  magasins pointées sur la carte et données d'étude saisies — lues par le Cockpit ; AVANT l'authentification,
  401 sans jeton) ; `rec_api_url` = `crm_public_url` + `/api` (`crm_retenir_url_publique`).
  · Cockpit → accepte le jeton sur ses LECTURES `/stores`, `/stores/perf`, `/exploitation/pro`,
  `/marketing/avis`, `/formation/ref|v25|referentiel|procedure` ; le CRM l'envoie sur chaque appel
  (`nl_http_get`) et prend `pil_api_url` (https par NOM de domaine, publiée par le Cockpit) avant
  `cockpit_api` et l'ancienne adresse IP en http (`nl_cockpit_base`) — **C10**.
  · Social → `GET …/social/integration/formulaires` (ses formulaires de prospects).
- **Ce que le CRM ne lit plus chez les autres** (reprises UNE fois, documentées, puis plus rien) :
  · **C1 Scouting** : tables `crm_scouting_*` (tile, competitor, candidate, etude, population) — copiées une
  fois des `ceo_scouting_*` du Cockpit (`sc_reprise_2026_11` : tables créées d'abord avec toutes leurs colonnes,
  puis `INSERT IGNORE … SELECT` des colonnes communes — en production deux `crm_scouting_*` existaient déjà,
  vides ; drapeau `scouting_reprise_2026_11b`, `scouting_schema_v` = 3 posé seulement après), le Cockpit garde
  les siennes ;
  · **C2** réglages `scoutingParams`, `scoutingReferences`, `scoutingReseau`, `scoutingMagasins` dans
  `crm_settings` (`sc_reglage` / `sc_reglage_put`, copiés une fois de `ceo_app_setting`) ;
  · **C4** plus aucune lecture des tables de Social (`mar_variable`, `mar_keys`, `mar_sa_*`, clé maîtresse) :
  les boutons « ⇄ Reprendre la connexion / les clés de Social & Ads » (Formulaires, Publicités Meta,
  Assistant expansion) et `meta_social_connexion`, `mads_social_lire`, `mads_reprendre_social` sont RETIRÉS ;
  « ↩ Revenir à l'application précédente » reste (données du CRM) ;
  · **C5** TF Buddy : `tfbuddy_base` / `_phone` / `_password` d'`erp_cles` (publiés par le Cockpit à
  l'enregistrement de « Mon compte » ; copiés une fois de `panelApi`, `tfb_reprise_2026_11`) ;
  · **C6** Google : `scouting_google_key` d'`erp_cles` seule (copiée une fois du connecteur du Cockpit), plus
  de repli sur `ceo_app_setting.google` ;
  · **C7** `shops` : `franchise` et `cp` de `/stores` (le Cockpit les rend) — `reseau_vue`, `reseau_boutiques` ;
  · **C8** `ceo_shop` / `ceo_shop_reputation` : noms des magasins par `/stores`, fiches Google par
  `/marketing/avis` (`placeId`) ;
  · **C9** l'API franchise ne lit plus `mar_sa_meta_objet` : voir « Connexion Meta commune » ;
  · **C12** `pwa_rec_own` a son propre `config.local.php` (posé une fois par `deploy.yml`, copie de celui du
  CRM, jamais écrasé) et ne lit plus celui du CRM.
- **C11 · vues de compatibilité** (`cd_*`, `fl_*`, `meta_connexion`) et table `crm_meta_connexion` :
  `crm_vues_retirer_2026_11()` (une fois par jour, cron et `read_state`) ne les retire que PROUVÉ inutilisées —
  aucune requête qui les nomme dans `performance_schema.events_statements_summary_by_digest` depuis 3 jours,
  comptés depuis le premier regard ; `performance_schema` illisible OU qui ne mesure pas nos propres requêtes
  (`crm_settings` absent des empreintes) = RIEN n'est retiré (dit). `crm_meta_connexion` est sauvegardée en
  JSON (`meta_connexion_sauvegarde_2026_11`) avant d'être retirée ; `prefixe_crm.php` ne recrée pas une vue
  retirée. Bilan `vues_retirer_2026_11` (diagnostic des données → `tools/diag-schema.php`, qui montre aussi
  les lignes d'`erp_cles` par portail, les reprises et l'état de `performance_schema`). `mar_keys` (Marketing)
  reste lue en repli jusqu'à sa suppression par le Marketing.
- Tests faits en local (7 nov. 2026) : reprise complète rejouée sur une copie de la base (crm_keys,
  réglages SMTP/Meta, jeton système, tables et réglages du Scouting, clé Google, compte TF Buddy) ; route
  d'intégration (401 / 200) ; relais Meta (formulaire de Social appris de sa réponse, non traité ; validé et
  inconnu traités) ; Social 701 tests, Marketing 615, MétaDonnée 121, Cockpit 92 — tous verts.

## Développement → Réseau et annexe 6 du DIP (1er nov. 2026)

- Client : « un sous-menu Réseau : au-dessus une carte avec les codes postaux des magasins
  ouverts, en ouverture, en recherche ; en dessous un tableau en 3 sections — magasin, code postal,
  CA potentiel, CA N-3, N-2, N-1, cette année, franchisé depuis (année) ; cette section servira
  aussi d'annexe pour le DIP » ; trois maquettes, **A pour l'écran, C dans le DIP** (« annexe 6
  c'est parfait », « le CA avec évolution en % »).
- **Serveur** `lib/reseau.php` (`GET /reseau[?frais=1]`, `PUT /reseau/annexe`), TOUT déduit :
  · Ouverts = boutiques « Ouvert » du Cockpit (`/stores`) ; CA = `/stores/perf` additionné par année
  civile (N-3, N-2, N-1) et « cette année » = les mois CLOS (`ytd`, comparé aux mêmes mois de N-1,
  `ytdRef`) ; « depuis » = l'année de `opened` ; franchise / CP = champs `franchise` / `cp` de `/stores` (7 nov. 2026 ; avant : la table `shops`) quand
  la colonne existe ; exploitant = `fr` du Cockpit. Une boutique est reliée à son emplacement par la
  ville (`reseau_ville`) : CA potentiel et CP de l'emplacement.
  · Les autres sections = le TYPE de la fiche (voir « Statuts du Réseau = Type de la fiche ») :
  En travaux · Signé (date d'ouverture du countdown) · Prospection (candidats en cours, étape la plus
  haute). CA potentiel = CA plan du dossier d'implantation, sinon CA saisi
  (`reseau_montant`, la lecture de Générer).
  · Réglage `reseau_annexe` {ouverture, recherche} : ce que montre l'annexe 6 — `ouverture` = En
  travaux + Signés, `recherche` = Prospection (défaut : ouverts + travaux + signés, pas la prospection).
- **Écran** `VueReseau.tsx` (vue `reseau`, `#/reseau`, menu Développement, barre de commande) :
  puces des quatre statuts (cachent / montrent), « ↻ Cockpit », « 🗺 Zones de chalandise » (poste,
  `atelierby.crm.reseauZones`), « ⬇ Exporter » (CSV), « 🖨 Annexe 6 du DIP » (aperçu FR | NL, cases
  « En travaux et signés » / « Prospection », imprimer) ; la carte, puis le tableau à colonnes FIXES (code postal
  170 · potentiel 104 · CA par année 104 avec % · année en cours 116 « janv.–oct. » · depuis 108) ;
  un clic ouvre l'emplacement, « Countdown › ». Un lieu sans code postal est NOMMÉ sous la carte.
- **Valider code postal et CA potentiel = la fiche de l'emplacement** (client, 1er nov. 2026 : « pour
  chaque magasin une fenêtre, type emplacement, pour valider les codes postaux et le CA potentiel » —
  « liée à la fiche de l'emplacement, ça peut être la même ») : un clic sur une ligne du Réseau ouvre
  « Éditer l'emplacement » ; une boutique du Cockpit sans emplacement ouvre une fiche NOUVELLE
  préremplie (ville, CP proposé ; Bail signé, archivée) déjà reliée à la boutique (prop `nouveau`
  d'`Emplacements`, `emplNouveau` d'App). Bloc **« Réseau · annexe 6 du DIP »** (`BlocReseau.tsx`) :
  boutique du Cockpit reliée (liste, « reliée à un autre emplacement » dit), code postal = celui de
  la fiche (commune · province bpost), CA potentiel (proposé : CA plan du dossier d'implantation,
  sinon CA prévu — « ↙ reprendre »), case « Valider le code postal et le CA potentiel pour le
  réseau » ; enregistré par le MÊME « Enregistrer » (`validerReseau`). Table `crm_reseau_valid`
  (`cle` = `opp:<id>` : cp, potentiel, par, le ; `store:<id>` : le lien `opp_id` d'une boutique),
  `PUT /reseau/valider` {cle, cp, potentiel, storeId, lienSeul} (le CP validé est aussi écrit sur
  l'emplacement), `DELETE /reseau/valider?cle=`. Les valeurs validées l'emportent (écran Réseau,
  annexe 6) ; colonne FIXE « Validé » de 96 px (« ✓ validé » / « à valider »), « N à valider » au-dessus.
  · **Ouverte depuis Réseau, la case est cochée d'office** (client, 1er nov. 2026 : « quand je valide un
  emplacement il reste en à valider » — en production trois fiches avaient été enregistrées sans la
  case : le lien boutique était écrit, pas la validation) : prop `depuisReseau` d'`Emplacements`
  (`emplDepuisReseau` d'App, ligne du Réseau ou fiche nouvelle), `validerDefaut` de `BlocReseau` — il
  faut un code postal sur la fiche. Sans boutique reliée, le bloc propose celle de la même ville.
  · **Boutique → emplacement par la ville** (`reseau_villes_boutique`) : la zone du Cockpit, puis le nom
  après le dernier tiret (« Atelier by Berlo - Corbais » → Corbais) ; parmi plusieurs emplacements de
  même ville, celui déjà validé, puis celui attribué ; un emplacement relié à la main à une autre
  boutique n'est jamais pris. Diagnostic des données → `tools/diag-reseau.php` (lecture seule).
  · **Écran sans pourcentage** (client : « retirer les % ») : CA en k€ seulement ; l'évolution en % reste
  dans l'annexe 6 du DIP (demandée ainsi).
  · **Zones de chalandise plus marquées** (client : « plus marquées au niveau couleur ») : teinte
  `STATUTS[s].zone` (plus soutenue que `bg`) et bord extérieur à la couleur du statut (`bordZone`).
  · **Habitants · Clients / mois · Pénétration** (client, 1er nov. 2026 : « le nombre de personnes qui
  habitent dans les codes postaux, et le nombre de clients mensuels uniques — on ne sait pas encore
  chiffrer — pour un taux de pénétration par zone ») : trois colonnes FIXES (104 · 104 · 92) de chaque
  ligne. Habitants = Σ des codes postaux de la zone de chalandise de l'emplacement (« N CP »), sinon du
  code postal du lieu seul (« CP seul », ambre) — `populationCp.ts` : la grille 1 km² du recensement
  2021 (`public/geo/population_grid_2021.json`, celle du Scouting), chaque maille rangée dans le
  contour de code postal qui contient son centre ; ESTIMATION (contours de Voronoï), dite au survol.
  Clients / mois : « à chiffrer » (aucune source encore) ; pénétration = clients ÷ habitants dès qu'ils
  existeront. Export CSV : habitants et codes postaux de la zone.
  · **Clients uniques par mois = estimation saisie sur la fiche** (client : « le % doit se retrouver
  dans le tableau ») : champ « Clients uniques par mois (estimation) » du bloc Réseau (`BlocReseau`,
  `ReseauEd.clients`), table `crm_reseau_clients` (opp_id, clients ; serveur seul), `clients` de
  `PUT /reseau/valider` (vide = retiré), rendu `clients` sur chaque ligne ; la colonne Pénétration
  affiche alors clients ÷ habitants en %. Le Cockpit ne connaît pas les clients uniques.
  · **Statuts du Réseau = Type de la fiche** (client, 1er nov. 2026 : « unifier les statuts du tableau
  avec ceux de la liste de la fiche emplacement : ouvert, en travaux, signé, prospection ») : MÊMES mots,
  MÊMES couleurs — `STATUTS` (`reseau.ts` : ouvert vert `#1A6629` · travaux bordeaux `#8D1D2C` · signé
  ambre `#A0610A` · prospection bleu `#2457A6`) et `KINDS` (`Emplacements.tsx` : Disponible ·
  Prospection · Signé · En travaux · Ouvert ; NL `KINDS_NL` Beschikbaar · Prospectie · Ondertekend · In
  werken · Open ; `STATUT` de `VueLieux.tsx`). Serveur (`reseau_vue`) : boutique du Cockpit reliée OU
  Type `open` → Ouverts (`open` sans boutique : sans chiffres, « Boutique du Cockpit à relier » en
  ambre, `sansCockpit`) · `works` → `travaux` · `signed`, ou un countdown (créé à la signature) →
  `signes` · `prospect` / `avail` actifs (ou avec un candidat retenu) → `prospection` ; lignes
  `ReseauLieu` (kind, candidat, ouverture, countdownId, candidats, étape). Pour changer le statut :
  le Type de la fiche. Seul autre choix sur la fiche (bloc Réseau) : la case « Hors du réseau »
  (`crm_reseau_statut` = 'hors', `statut` de `PUT /reseau/valider`, '' = retiré ; `hors` = les
  emplacements masqués) ; les anciens choix « En ouverture / En recherche » sont ignorés.
  · **« DIP signé » / « Contrat signé »** (client, 5 nov. 2026 : « dans Éditer, Type (affiché), rajouter DIP / Contrat
  signé ») : nouvelle valeur `dip` de `kind` (« DIP signé », NL « DIP ondertekend » ; ENUM élargi par
  `opp_ensure_market_columns`, `schema.sql`, `atelierby_db.sql`) ; « Signé » (`signed`) s'appelle « Contrat signé »
  (NL « Contract ondertekend »). Réseau : un « DIP signé » est rangé dans « Signé » (client, 7 nov. 2026 : « j'ai des magasins en signé qui n'apparaissent pas » — Dour et Anderlues étaient en Prospection), sous-titre « DIP signé » / « Contrat signé » à l'écran et dans l'annexe 6 ; page franchise : en recherche.
  · **Type « Ouvert »** (il s'appelait « Magasin en activité (signé) », client, 1er nov. 2026) : valeur
  `open` de `crm_cd_opportunities.kind` (l'ENUM est élargi par `opp_ensure_market_columns`,
  `schema.sql` / `atelierby_db.sql` aussi). Page franchise : pas de punaise pour lui (le magasin
  ouvert vient de `shops`). Jamais proposé sur la page franchise (seul « Disponible »).

## Réseau → Échéances des baux (7 nov. 2026)

- Client : maquette 15 validée (« coder 15 · Échéances des baux : une frise de 9 ans par boutique — triennats,
  renouvellement, indexation —, avec des alertes 6 mois et 1 mois avant chaque échéance »). Serveur `lib/baux.php`.
- **Le bail se saisit UNE fois, sur la fiche de l'emplacement** : bloc « Bail commercial » (`BlocBail.tsx`, sous le bloc
  Réseau d'« Éditer l'emplacement ») — prise d'effet (`FrDateInput`), durée (9 ans d'office), loyer mensuel, préavis du
  preneur (6 mois), « Indexation annuelle », « Prévenir aussi l'exploitant » (grisé sans e-mail de contact du bloc
  Réseau) ; enregistré par le MÊME « Enregistrer » (`Emplacements.save` → `ecrireBail`, `PUT /baux/{opp}` ; sans date
  de prise d'effet = retiré). Table `crm_baux` (opp_id, debut, duree_ans, loyer, preavis_mois, indexation, prevenir,
  note, par, le).
- **Les dates de la loi de 1951 sont CALCULÉES, jamais saisies** (`baux_echeances`, une seule règle — l'écran lit ce que
  rend le serveur) : fin de chaque triennat (effet + 3 / + 6 ans − 1 jour) et le dernier jour du préavis (« préavis
  avant le … » = lendemain de la fin du triennat − préavis) ; demande de renouvellement entre le 18e et le 15e mois
  avant la fin ; fin du bail ; indexation à chaque anniversaire. `baux_out` : `prochaine` (la toute prochaine),
  `demarche` (la prochaine qui demande un geste : congé, renouvellement, fin — elle donne la couleur : rouge ≤ 31 jours,
  ambre ≤ 6 mois), `ecoule` (position sur la frise), `fin`.
- **Écran** : Développement → Réseau, bascule « Carte et tableau | Échéances des baux » (`#/reseau/baux`, état
  `reseauOnglet` d'App, `SECTIONS.reseau`) → `VueBaux.tsx` : une ligne par magasin ouvert, en travaux ou signé (et tout
  emplacement qui a un bail), le plus urgent d'abord ; colonnes FIXES magasin 200 · frise (triennats, fin en bordeaux,
  le rond = aujourd'hui) · prochaine 150 · à faire 210 (badge à la couleur) · loyer 116 ; « N échéances dans les 6
  mois », « N baux à renseigner » ; un clic ouvre la fiche de l'emplacement.
- **Alertes** (`baux_passe`, une fois par jour dès 8 h — `/cron/fetch` et `read_state`, comme le countdown) : 6 mois et
  1 mois avant chaque échéance (l'indexation : 1 mois), e-mail à l'équipe (« Prévenir à chaque nouveau lead », lien
  `#/reseau/baux`) et à l'exploitant si sa case est cochée (texte à part, sans « [CRM] ») ; une alerte part UNE fois
  (`crm_bail_alertes`, clé opp + échéance + palier ; le palier d'un mois marque aussi celui de six mois) ; RIEN parti
  (e-mail non connecté) = les alertes repartiront au passage suivant ; dates du bail changées = l'historique des
  alertes est remis à zéro. Bilan `baux_passe_bilan` ; `POST /baux/passe` (admin) force un passage.

## Estimer via le Scouting, pré-étude PDF (fiche de l'emplacement, 1er nov. 2026)

- Client : « générer via le Scouting une réponse rapide du potentiel de CA ; si validation, modale
  et créer une étude de potentiel sur les codes postaux validés, et enregistrer le PDF dans la
  pré-étude » ; maquette validée (« fais le tout »).
- **`moteurScouting.ts`** : LA seule instance du Scouting de la session (aussi celle de l'écran
  Étude de faisabilité, `VueScouting` l'y prend) ; écran pas affiché = montée dans un hôte invisible
  (Leaflet exige une taille) et reprise telle quelle par l'écran ensuite. `scoutingPret` (attend
  communes, commerces, grille), `etudierZone(cps, centre)` : contour des codes de la zone
  (`contourZone`, `contoursCp.ts` : les côtés de `bordZone` mis bout à bout, le plus grand anneau)
  → `evaluateZone` du Scouting (le modèle d'un polygone dessiné) ; sans zone, le rayon autour du
  lieu (`evaluate`). `lireEstimation` : CA TTC du modèle, **HT = TTC ÷ 1,06** (TVA boulangerie,
  `TVA_BOULANGERIE`), score, ménages, marché, boulangeries (fortes), emprise ; relu quelques
  secondes (le Scouting affine : distances par la route, temps de trajet). `pdfZone(lang)` =
  `ouvrirDossier` + `dossierPdfBlob()` (scouting.js : la partie de `telechargerPdf` qui attend
  l'étude locale, les isochrones et les avis Google puis rend le PDF du serveur, sans le
  télécharger ; 150 s pour la réponse du serveur).
- **Fiche** (`BlocReseau`) : « 🔎 Estimer (Scouting) » à côté du CA potentiel → encadré « Scouting :
  N k€ HT / an · score » + « ↙ Utiliser » (le CA arrondi au millier dans le champ, rien n'est écrit
  avant « Enregistrer »), « ⤢ Voir l'étude », « 📄 Créer la pré-étude (PDF) ». Cocher « Valider »
  à la main sans pré-étude ouvre la fenêtre.
- **`EtudePotentiel.tsx`** (portail, z-index 260, Échap = elle seule) : la carte du dossier
  (`carteStatique`), CA HT et TTC, score, quatre chiffres, comparaison au CA réel du Cockpit (dernière
  année close), « ↙ Remplacer par … », FR | NL, « 📄 Créer la pré-étude PDF et l'enregistrer » :
  emplacement existant → `POST /opportunities/{id}/market-file` (slot pre) tout de suite ; nouveau
  → il part avec « Enregistrer ». Nom : `pre-etude-scouting-<lieu>-<date>.pdf`.
- **PDF du Scouting toujours récupérable** (client, 5 nov. 2026 : « je n'arrive pas à générer le PDF de l'étude de
  potentiel » — le serveur rendait bien les PDF, journal à l'appui : 200, 340 Ko à 1,4 Mo) : « Télécharger le PDF »
  (dossier) et « PDF du plan » sont GRISÉS pendant la préparation et un clic de plus ne relance rien (chaque clic
  envoyait un PDF de plus au serveur, puis autant de téléchargements que le navigateur bloquait) ; le
  téléchargement automatique part après une longue attente, hors du geste, et peut être ignoré : le PDF produit
  reste proposé dans la barre (« ⬇ Enregistrer le PDF » · « Ouvrir », `garderPdf` / `oublierPdf`, état
  `dossierPdf` / `planPdf`, oublié en changeant de zone ou de langue). Étude de potentiel : « 👁 Ouvrir le PDF » ·
  « ⬇ Télécharger » sous le bouton, même si l'enregistrement sur la fiche échoue. Diagnostic : workflow
  « Diagnostic du PDF du Scouting » (`diag-scouting-pdf.yml`, `tools/diag-scouting-pdf.php` : appels de
  `/scouting/dossier.pdf` et `market-file` au journal, erreurs PHP, rendu d'exemple par moteur — lecture seule).
- **Une étude remplacée n'est plus perdue** : `opp_market_file` copie l'ancienne (pré-étude,
  complète, certifiée) dans 📁 Fichiers → Études de marché du lieu (`opp_market_garder`,
  « Pré-étude de marché (remplacée le jj/mm/aaaa).pdf »).
- **PDF du Scouting réparé** : `pdf.php` appelait `rapHauteursVignettes()` restée dans le BO —
  tout PDF du Scouting (dossier, plan d'expansion) répondait « server_error » et l'écran
  basculait sur la fenêtre d'impression. Définie dans `pdf.php` (règles des vignettes, sans effet
  sur le Scouting).
- **Carte et annexe** `reseau.ts` : `carteReseauSvg` (contours des codes postaux, `contoursCp.ts` ;
  code du magasin plein à la couleur du statut, sa zone de chalandise en pâle, étiquettes placées
  sans chevauchement), `cpDeVille` (table bpost : une boutique sans CP), `annexeReseauHtml`. **Annexe 6
  du DIP** (lib v23, FR + NL) : « Les points de vente du réseau » + `<section data-reseau="annexe">`
  (remplacée à la génération par la carte, la légende, le tableau — CA par année AVEC l'évolution
  en %, note : CA hors TVA du Cockpit, potentiel = estimation, ni prévision ni garantie). Générer :
  « 🗺 N ouverts » dans la colonne de l'annexe, bouton grisé tant que le réseau se lit.
- **Exploitant de chaque magasin, plus de liste « Les entreprises du réseau »** (client, 1er nov.
  2026 : « retirer Berdiff, JDSO, Max & Sandra, Sweet & Cake, Antalarmo de l'annexe 6, mais dans le
  tableau des magasins avec le nom du propriétaire et l'e-mail de contact » ; lib **v26**, FR + NL) :
  l'annexe 6 s'arrête au tableau ; colonne « Exploitant » (NL « Uitbater ») après « Magasin » — nom,
  e-mail dessous. Saisis sur la fiche de l'emplacement, bloc Réseau : « Propriétaire / exploitant »
  et « E-mail de contact » (`BlocReseau`, enregistrés par le même « Enregistrer » →
  `PUT /reseau/valider` {proprietaire, contactEmail} ; clés absentes = conservés, les deux vides =
  retirés, e-mail illisible = 422). Table `crm_reseau_contact` (opp_id, proprietaire, email, par, le ;
  serveur seul). Lus sur chaque ligne (`proprietaire`, `contactEmail`) ; à défaut : l'exploitant du
  Cockpit (`fr`) pour un ouvert, le candidat retenu pour travaux / signés. Écran Réseau : colonne
  FIXE « Exploitant » de 200 px (e-mail en lien `mailto`), export CSV « Exploitant », « E-mail de
  contact ».

## Légal : suivi des contrats et registre légal (oct. 2026)

- Client : « une section légal, contrat et autres » ; propositions validées
  (« fais 1, 2 et 3 ») : un menu LÉGAL avec le suivi DIP → signature, le
  registre des documents de la marque et les Conditions du contrat ;
  Emplacements et Implantations rangés sous Développement ; tableau des biens
  proposés (voir « Agences »).
- **Contrats** (vue `contrats`, `VueContrats.tsx`, deux onglets ; prop
  `onglet`, état `contratsOnglet` d'`App.tsx`) :
  · « Suivi des contrats » = chaque candidat arrivé à l'étape dont le nom
  contient « DIP » (ou qui a un DIP / contrat généré / un envoi DocuSign), une
  ligne aux colonnes FIXES : candidat · étape 44 · DIP généré 92 · DIP remis
  92 (validation de l'étape DIP, `dateEtape`) · **Signature possible** 132 (le
  délai réglé sur l'étape « Signature », `delaiEtape`, sinon un mois après le
  DIP — art. X.27 ; « le jj/mm · J-n » ambre, « ✓ depuis le … » vert) ·
  contrat généré 92 · DocuSign 92 · signé 92 (`aSigne`, la règle des
  Fichiers). TOUT est déduit : dates d'étape de l'état, documents générés
  (modèles `dip` / `dip-annexe-7`) et notes « Signature demandée — … »
  (étiquette DocuSign) lus par `GET /legal/suivi` (`legal_suivi`). Trois
  tuiles (Délai légal en cours · Signature possible · Signés), puces En cours
  · Tous (arrêtés compris), recherche ; un clic ouvre la fiche — on agit là
  (générer, valider l'étape). Sans étape « DIP » / « Signature » : dit en
  rouge. Au téléphone : cartes, chaque date avec son libellé (`data-l`).
  · « Conditions du contrat » = `ConditionsContrat` (voir « DIP »).
  · **Sélection d'une ligne, assistant, avenants** (client, oct. 2026 : « un
  assistant : créer un DIP avec les variables générales, une fois le DIP signé
  le contrat et ses variables ; on a la période de 31 jours de blocage » et
  « des avenants après le DIP : rajouter un avenant, sélectionner la ligne,
  mettre l'avenant et générer le document ») : un clic SÉLECTIONNE la ligne
  (gris `#EDEDF2`, « Fiche ↗ » en colonne fixe de 64 px l'ouvre, double-clic
  aussi) ; colonnes FIXES « Associé » 92 (contrat d'associé généré) et
  « Avenants » 70 (leur nombre, `COUNT(DISTINCT name)` : un avenant régénéré
  garde son nom « Avenant n° N — … »). **« ✍ Assistant franchisé »** (il
  s'appelait « Assistant DIP → contrat » ; six étapes depuis le 31 oct. 2026 —
  voir « Franchisés et assistant franchisé » ; ce qui suit décrit les cinq
  étapes d'avant, toujours vraies pour le DIP, la remise et les 31 jours)
  (`AssistantContrat.tsx`, z-index 230 — la fenêtre Générer s'ouvre au-dessus) :
  candidat (liste des dossiers ouverts) puis cinq étapes au rail numéroté —
  1. le DIP : les VARIABLES GÉNÉRALES qui s'appliqueront (conditions `GROUPES`,
  📍 lieu > réseau > défaut, « à saisir ») et « Générer le DIP et ses N
  annexes » · 2. remise : n° du DIP, date de remise/signature saisie →
  `retenirDocValeurs(date_signature_dip)` (le contrat la cite, art. 28 ; le
  suivi la lit, `legal_suivi` → `remise`), état DocuSign (« ⚠ pas encore
  envoyé — au plus tard le … », trois jours) · 3. **31 jours** (jauge, J-n) ·
  4. « Générer le contrat et le contrat d'associé » GRISÉ tant que le délai
  court · 5. avenants. **« ＋ Avenant »** (ligne avec un contrat) : la fenêtre
  Générer sur le modèle `avenant-contrat`, n° suivant et date du contrat posés
  (`initiales`), pas d'avertissement « déjà généré » (`sansDeja`). Rien ne se
  génère dans l'assistant : chaque bouton passe par `onGenerer` → App →
  `GenererDossier` (prop `avec` : documents générés ensemble ; `initiales` ;
  les champs `avenant_*` ne sont jamais retenus pour le candidat ; une
  variable `…_texte` = zone de texte, sauts de ligne gardés `pre-line`).
  · **Prêt de la marque** (client, 31 oct. 2026 : « s'il y a un prêt de la
  marque (toggle), qui ouvre alors le pacte et la convention de prêt » ; « le
  prêt est après les jours ») : interrupteur (46 × 27) en tête de l'étape 4 de
  l'assistant (Contrat, APRÈS les 31 jours — pas à la remise du DIP), retenu
  pour le candidat dans `crm_doc_valeurs` sous la clé **`pacte_pret`** (`oui` /
  `non`) — la MÊME clé que la condition du pacte d'actionnaires : le pacte
  généré ailleurs (fiche) la reprend. Activé, l'étape 4 liste et génère AUSSI
  la convention de prêt et le pacte (`avec` : `contrat-associe`,
  `convention-pret`, `pacte-actionnaires`, `initiales` `{pacte_pret: 'oui'}` →
  « Générer les 4 documents ») ; l'étape n'est faite qu'avec les quatre. Ligne
  du suivi : colonne FIXE « Prêt » de 92 px après « Associé » (`CelPret` :
  « — » sans prêt · « Prêt · à faire » / « Prêt · 1/2 » ambre · « ✓ jj/mm/aa »
  vert) ; `legal_suivi` rend `pret` / `pacte` (dates des générés) et
  `pretMarque` (par candidat). Basculer relit le suivi (`onMaj`).
- **Registre légal** (vue `marque`, `VueMarque.tsx` ; barre de commande
  « Registre légal ») = `crm_legal_docs` (`lib/legal.php`, `legal_schema`,
  drapeau `legal_schema_v`) : catégorie (`LEGAL_CATEGORIES` : marque,
  société, finances, marché, assurances, RGPD, contrats, autre), nom, fichier
  EN BASE (PDF, JPEG, PNG, DOCX reconnus au contenu, 8 Mo), date du document,
  **expiration** et rappel N jours avant (30 par défaut), notes. États
  (`legal_etat`) : À déposer · À jour · ⚠ À renouveler (dans le rappel) ·
  Expiré ; pastille du menu = à renouveler + expirés (`aRenouveler`, lue au
  chargement du CRM). Sept documents attendus posés UNE fois sans fichier
  (`LEGAL_ATTENDUS`, drapeau `legal_docs_2026_10`). Colonnes FIXES état 112 ·
  date 80 · expire le 84 · annexe du DIP 166 · annexe du contrat 166 · actions 150 ; puces Tous · À
  renouveler · À déposer · À jour, séparateurs par catégorie.
  · **Annexe du DIP** : un document peut alimenter une annexe à pièce exigée
  (`dip-annexe-N`, `legal_annexes` — certificats → 2, état du marché → 3,
  bilans et BCE → 5) : `legal_joindre` COPIE le fichier dans les pièces
  jointes du modèle de l'annexe (`crm_template_files`, en base, au nom du
  document) — « 📎 joint » ; chaque nouvelle version déposée remplace la
  pièce (le registre reste LA source des pièces de la marque) ; changer
  d'annexe ou la retirer détache l'ancienne (`legal_detacher`, seulement une
  pièce en base). Générer le DIP voit alors « 📎 N pièces » au lieu de
  « ⚠ fichier à déposer ».
  · **Plusieurs fichiers pour une annexe** (client, 5 nov. 2026 : « dans l'annexe 5 pouvoir loader plusieurs
  PDF, car plusieurs années ») : « ＋ PDF » (colonne d'actions, 180 px) sur un document qui a une annexe du DIP
  et un fichier — choix MULTIPLE ; chaque fichier devient un document du registre (même catégorie, même
  annexe, nom « <document> — exercice 2024 » quand le nom du fichier porte une année), déposé puis joint à la
  même annexe, dans l'ordre choisi. `POST /legal/docs` rend `id`. Générer et le PDF du dossier les montrent
  tous (une puce par fichier).
  · **Annexe 5 = comptes annuels d'Asima 2023-2025** (client, 24 nov. 2026, observations du candidat de Dour : « traduire,
  mettre en euros et mettre dans les annexes », puis « rajouter l'annexe 5 dans le dossier général ») :
  `lib/legal/asima-comptes-annuels-2023-2025.pdf` (17 pages — comptes de résultat et bilans traduits en français, en PLN et
  en EUR au cours de la BCE : moyenne annuelle 4,5420 · 4,3058 · 4,2397 pour les résultats, fin d'exercice 4,3395 · 4,2750 ·
  4,2210 pour les bilans ; puis les originaux polonais de Symfonia ; `lib/legal/.htaccess` = jamais servi). Reprise UNE fois
  `legal_annexe5_2026_11()` (dans `legal_schema`, drapeau du même nom, bilan `…_bilan`) : il devient le fichier du document
  « … trois derniers exercices » de l'annexe 5 (renommé « Comptes annuels 2023, 2024 et 2025 … »), joint au modèle ; les
  autres documents financiers de l'annexe 5 (« exercice », « bilan », « comptes ») en sont DÉTACHÉS (restent au registre,
  sans annexe). **Extrait KRS** (même jour, client : « tu sais pas le faire d'ici ») : `lib/legal/asima-extrait-krs.pdf`
  (extrait du 02/10/2026, 5 pages ; le PESEL de l'associé est MASQUÉ — pages 2 et 3 redessinées en image, le numéro
  n'est plus dans le texte) remplace UNE fois le fichier de l'« Extrait de la Banque-Carrefour des Entreprises » de
  l'annexe 5, renommé « Extrait du registre des sociétés polonais (KRS 0000960478) — Asima sp. z o.o. »
  (`legal_krs_2026_11`, drapeau et bilan du même nom). Vérification : workflow « Annexe 5 du DIP — registre légal »
  (`annexe5-registre.yml`, `tools/annexe5-registre.php` : déclenche les reprises, liste les documents et fichiers joints).
  De nouveaux comptes = un nouveau dépôt dans le Registre légal, plus une reprise.
  · **Annexe choisie + fichier = joint, toujours** (client, 1er nov. 2026 : « Annexe 2 »
  choisie, certificat déposé, et Générer disait « ⚠ Aucun fichier déposé ») : enregistrer la
  fiche du document renvoyait son annexe et la DÉTACHAIT, et une annexe choisie avant le
  dépôt n'était jamais jointe. Désormais seule une AUTRE annexe détache ; le dépôt et
  l'enregistrement joignent (`legal_joindre_si_annexe`) ; `legal_reparer_pieces` (lecture du
  registre ET `templates_all`, une fois par requête) rejoint toute pièce manquante sur son
  modèle — DIP comme contrat.
  · **Annexe du contrat** (client, oct. 2026 : « mettre aussi annexe du
  contrat, de la même façon que celui du DIP ») : colonne FIXE de 166 px à
  côté, numéro de la SÉRIE UNIQUE (voir « Version 25 » : `LEGAL_SERIE`,
  1 à 30 `LEGAL_CONTRAT_MAX` ; ceux que le CRM produit sont grisés « (CRM) »
  et refusés par le serveur, 422 ; « · prise » quand un autre document l'a) → `legal_joindre_contrat` COPIE le fichier dans les pièces
  jointes du modèle du contrat de franchise (`dip-annexe-7`,
  `legal_contrat_modele`), nommée « Annexe N — <document> », rangée à son
  numéro (`position` 1000 + N) ; renuméroter la renomme, « — » la retire
  (`legal_detacher_contrat`), une nouvelle version la remplace, un numéro
  choisi avant le dépôt reçoit le fichier au dépôt. Colonnes
  `crm_legal_docs.contrat_annexe` / `contrat_tf_id` (`legal_schema_v` = 2).
  Un même document peut être annexe du DIP ET du contrat : il part avec le
  contrat (étape Signature) et avec le dossier du DIP (le projet de contrat,
  annexe 7) — `stage_document_attachments` ne joint qu'UNE fois un même
  fichier (empreinte du contenu). Attendu posé UNE fois : « Modèle de
  pratique comptable » = annexe 16 (art. 5.2.7 ; drapeau
  `legal_contrat_2026_10` — il était l'annexe 5 du contrat avant la série unique).
  · **Onglet « DIP et contrat »** (client, oct. 2026 : « dans le registre légal
  je dois avoir le DIP et le contrat de franchise, avec les variables et ce qui
  a été fait précédemment » ; `ModelesLegaux.tsx`, `#/registre-legal/dip-et-contrat`,
  état `registreOnglet`) — une LECTURE, rien ne s'y saisit : les deux modèles
  (`dip`, `dip-annexe-7` : mise à jour, étapes, nombre de variables, d'annexes,
  de générés ; « 👁 Aperçu » = le texte avec les valeurs du réseau et les
  défauts posés, conditions appliquées, données du candidat SURLIGNÉES ;
  **« 🖨 Imprimer en PDF »** (client, 31 oct. 2026 : « un bouton imprimer en PDF,
  que je puisse valider les sauts de page ») — sur chaque carte et dans l'aperçu :
  la mise en page des documents (`applyLayout` : marges, n° de page, paraphe),
  `rendreModele` (le texte de l'aperçu) ; sur la carte du DIP « PDF du DIP + N
  annexes » = le dossier entier tel qu'il se génère (annexe 7 = « Projet de
  contrat », `dans_dossier=oui`), TF Buddy et budget lus d'avance ; les autres
  modèles seuls (le contrat = celui de l'étape Signature) ;
  « ✎ Modifier le texte » → Paramètres → Documents ; « Conditions du
  contrat → ») ; annexes du DIP (contenu : texte · 📎 N pièces · ⚠ fichier à
  déposer · étude de marché ; document du registre qui l'alimente) ; annexes
  du contrat (registre + zone de chalandise) ; TOUTES les variables en colonnes
  fixes (clé · libellé · DIP · Contrat · source Condition / Fiche / À la
  génération · valeur du réseau, sinon défaut, sinon « à saisir ») ; « Déjà
  générés » = chaque DIP / contrat de `crm_documents` (candidat → sa fiche,
  étape, statut, date, auteur). Données déjà chargées : `listTemplates`,
  `lireDocTermes`, `listDocuments`.
  · L'onglet liste aussi le **Contrat d'associé**, l'**Avenant**, la
  **Convention de prêt avec garantie** et le **Pacte d'actionnaires** (cartes,
  variables côté « Contrat », badges « Associé » / « Avenant » / « Prêt » /
  « Pacte » des générés).
  · Routes : `GET /legal/docs`, `POST /legal/docs`, `PUT|DELETE
  /legal/docs/{id}`, `POST /legal/docs/{id}/fichier` (multipart),
  `GET /legal/docs/{id}/fichier[?dl=1]` (session exigée), `POST
  /legal/docs/{id}/annexe`, `POST /legal/docs/{id}/detacher`,
  `GET /legal/suivi` ; audit `legal_doc`. `PUT /legal/docs/{id}`
  `{contratAnnexe: n | null}` pose / retire l'annexe du contrat.

## Chaîne des contrats (Registre légal → DIP et contrat, 31 oct. 2026)

- Client : « une liste drag and drop avec les conditions et déclencheurs pour la
  suite des contrats, et en toggle un tableau avec les données communes et pour
  chaque contrat » ; maquette validée (« ok code la maquette »). L'onglet « DIP et
  contrat » (`ModelesLegaux.tsx`) a deux présentations (bascule, `localStorage`
  `atelierby.crm.registreVue`) — les cartes de modèles ont disparu, leurs gestes
  (👁 Aperçu, 🖨 PDF, ✎ Modifier le texte) sont dans le détail de chaque maillon :
  · **⇅ Chaîne des contrats** : la liste ORDONNÉE des modèles de contrat (glisser
  par la poignée ⋮⋮, souris ou doigt — copie flottante, emplacement en pointillés ;
  flèches ↑ ↓ au clavier), colonnes FIXES : n° · contrat · **déclencheur** 250 (une
  étape « Étape n · … » · « Avec « X » » = dans le même geste qu'un autre maillon ·
  « À la demande, après la signature ») · **condition** 200 (`CONDS_CHAINE` : toujours,
  si prêt de la marque `pacte_pret`, si contrat d'associé `associe_contrat`, si société
  constituée / en formation `franchise_statut`, si deuxième personne, si le contrat
  est signé) · **obligatoire** 96 (interrupteur) · « Pour ce dossier » 118 · ›. Entre
  deux maillons, ce qui les relie (le délai de l'étape en bordeaux : « 31 jours de
  blocage depuis « Remise du DIP » »). « ⚠ ordre » : un maillon placé avant celui
  avec lequel il se génère, ou dont l'étape vient avant celle d'un maillon précédent.
  Barre **Dossier** : « Dossier simulé » (interrupteurs) ou un vrai candidat arrivé au
  DIP (ses valeurs retenues, `lireDocValeurs`, et ses documents : « ✓ jj/mm ») — les
  maillons dont la condition n'est pas remplie s'éteignent (« Pas pour ce dossier »).
  « ＋ Ajouter un modèle à la chaîne » (modèle actif qui a un code, pas une annexe —
  sauf le contrat), « ✕ Retirer de la chaîne » dans le détail. Rien n'est écrit avant
  **« Enregistrer la chaîne »** (« Annuler »). Dessous : annexes du DIP, annexes du
  contrat, déjà générés (comme avant).
  · **▦ Données** : une ligne par variable des modèles de la chaîne (le DIP avec ses
  annexes qui ne sont pas des maillons), une colonne FIXE de 74 px par maillon (● =
  utilisée ; un clic sur l'en-tête = seulement ses données), « N » ; source
  (`sourceDe` : Fiche · Conditions · Emplacement · Cockpit · Assistant · remise /
  contrat · À la génération · Date du jour) ; valeur = celle du dossier choisi (retenue,
  fiche), sinon réseau / défaut. Puces Toutes · Communes (≥ 2 contrats, trait bordeaux)
  · Propres à un contrat, recherche, groupes (`GROUPES_DONNEES`).
- **Serveur** : `lib/chaine.php`, réglage `contrats_chaine` (JSON `[{code, dec:
  etape|avec|demande, avec?, cond, oblig}]`), `GET /contrats/chaine` (`chaine`,
  `enregistree`, `defaut` = l'ancien comportement en dur : DIP · contrat · associé
  avec le contrat si associé · convention avec le contrat si prêt · pacte avec la
  convention si prêt · avenant à la demande si signé), `PUT /contrats/chaine`
  (`chaine_nettoyer` : codes connus et uniques, `avec` vers un autre maillon, boucles
  rompues ; une étape inconnue = 422 `etape` + le code, RIEN n'est écrit ; audit
  `contrats_chaine`). **L'étape d'un maillon n'est pas stockée** : c'est le lien du
  modèle à l'étape (`crm_doc_template_stages`) — `etape` n'est envoyé qu'au PUT, qui
  relie chaque modèle à l'étape de son déclencheur (la sienne, ou celle du maillon
  racine pour un « avec »), retire ses autres liens SAUF ceux de son modèle principal
  (l'annexe 7 part avec le DIP), garde le déclencheur manuel / automatique, reporte
  « obligatoire » ; « à la demande » ne touche à rien. Un renommage d'étape ne laisse
  donc rien de périmé.
- **Assistant franchisé** : l'étape « Contrat », sa frise et son sous-titre lisent la
  chaîne (`chaine.ts` : `geste`, `racine`, `condRemplie`, `dossierDe`,
  `CHAINE_DEFAUT` tant qu'elle n'est pas lue) — générés avec le contrat = les maillons
  « avec » le contrat (transitivement) dont la condition est remplie, dans l'ordre de la
  chaîne (`avec` de la fenêtre Générer) ; l'étape est faite quand les OBLIGATOIRES sont
  générés ; un maillon relié à une autre étape s'affiche « à l'étape « … » » (il se
  génère depuis la fiche) ; frise : « si prêt », « si associé »… (`siCond`).

## Suivi franchisé : routes d'intégration (12/12/2026)

- Le Suivi franchisé du cockpit lit et écrit les fiches par `/v1/integration/recrutement/…` (`lib/suivi_franchise.php`, jeton de service `erp_jeton_service`, 401 sans lui, avant l'authentification) : `GET equipe` (comptes actifs, `crmUrl`, `leadMailTo`, représentant du franchiseur et formateurs du réseau des Conditions du contrat) · `GET dossier-documents?cand=<id>` ou `?cands=<id,id…>` (200 au plus ; `legal_suivi`, validation des étapes DIP / Signature, remise, pack de signature) · `GET messages?cand=&depuis=` (e-mails et SMS entrants, statut SMS) · `POST fil` (une ligne sortante étiquetée « Suivi franchisé ») · `POST dossier-statut` (`arrete` sans e-mail, `ouvert`, `abouti`, note au fil, `state_rev` + 1 sous verrou).
- Tout se rattache à la fiche par son NOM : un homonyme donne 409 `homonyme` (`?cands=` : `{homonyme: true}`), jamais d'écriture sur un nom ambigu. Les lignes de `POST fil` sont sortantes : elles comptent comme « un e-mail est parti » pour la règle du 1er e-mail (sans effet après la signature). `messages` écarte les rebonds et retards.
- `POST fil` reçoit l'issue réelle de l'envoi, `statut` (`envoye` · `echec` · `brouillon` ; absent = `envoye`, autre valeur = 422 — un échec n'est jamais montré comme parti), et pour un SMS parti son id SMSAPI `smsId` : la ligne prend `sms_id` + `sms_statut` « QUEUE » (`sms_suivi_poser`), et l'accusé `/sms/statut` s'y rattache. Limite connue jusqu'au plan 4 : le cockpit envoie ses SMS sans l'adresse d'accusé du CRM (`notify_url`, `sms_suivi_url`), l'accusé n'arrive donc pas encore. Dates des dossiers (`remise` = `date_signature_dip`, texte français « 5 novembre 2026 ») lues par `legal_date_lue` (`sf_jour`), illisible = ''.
- Après la migration 008 du cockpit, `crm_cdn_*`, `crm_fmt_*`, `crm_exam_ouverture`, `crm_exam_passage`, `crm_gd_*` sont des VUES sur ses tables `for_*` (`SELECT *`, colonnes figées) jusqu'au plan 4 : ne JAMAIS faire d'`ALTER` sur ces noms depuis le CRM.
- Le téléphone de l'équipe est rendu vide : `crm_users` n'en porte pas. Contrôle en lecture seule : `app/crm/api/tools/diag-integration-sf.php`.
- Corrigé : `cdn_projet_creer` écrasait ses options `$o` par une requête quand le candidat avait un emplacement (fatal à la lecture de `nom`).
- **Relais des deux applications vers le cockpit** (plan 3, `lib/sf_relais.php`) — **ÉTEINT d'office** : réglage `sf_apps_cockpit` (`crm_settings`) absent ou ≠ `'1'` ⇒ `sf_relais()` rend false et `/app/*`, `/formation-app/*` répondent comme avant (vérifié : mêmes codes, en-têtes et corps). Le plan 4 l'allume EN MÊME TEMPS que `sf.actif` du cockpit. Appelé dans `index.php` juste avant ces routes, avant l'authentification, seulement pour ces deux préfixes (le chemin est regardé avant le réglage). **Forme stricte** (`sf_relais_chemin_ok`) : `^/(app|formation-app)(/[A-Za-z0-9_-]+)+$` — ni `.` / `..`, ni `%`, ni segment vide (`index.php` coupe le chemin au DERNIER « /api » de l'adresse brute : « …/api/app/../../X » atteindrait sinon n'importe quelle route du cockpit avec le jeton de service) ; une requête qui porte un espace, un caractère de contrôle ou `#` n'est pas relayée non plus — allumé, une telle requête (chemin ou requête de forme douteuse) reçoit **400** `{"error":"chemin"}`, contrôlée AVANT `session_write_close()`, et ne retombe jamais dans les routes `/app/*` du CRM (éteint : `false`, le CRM répond à tout comme avant) ; cURL avec `CURLOPT_PATH_AS_IS` (le chemin n'est jamais réécrit). Jeton de service illisible ou vide : 502, RIEN ne part (sans lui le cockpit ne croit pas `X-Forwarded-For` et tous les téléphones partageraient la limite de PIN). Allumé : la requête part à `nl_cockpit_base()` + `/formation/suivi-franchise` + le chemin + la requête d'origine, **toujours par le serveur lui-même** (`sf_relais_cible`, la règle de `nl_http_get` : https par nom = même adresse résolue en 127.0.0.1, certificat vérifié ; http = 127.0.0.1 + `Host` d'origine ; https par adresse IP = refusé ; jamais de proxy) — le cockpit ne croit `X-Forwarded-For` que d'une requête locale qui porte le jeton de service : par l'adresse publique, tous les téléphones partageraient une limite d'essais de PIN. Transmis : `Content-Type`, le seul cookie `cdn_app`, `X-App-Token`, `X-Forwarded-For` = `REMOTE_ADDR` du CRM (UNE adresse, celui du client jamais repris), `X-Forwarded-Proto` = la requête du CRM, `X-Service-Token` (`cles_jeton_service`), `User-Agent` (300 caractères au plus, sans caractère de contrôle : le cockpit en tire le nom de l'appareil), le corps brut (JSON : les applications n'envoient pas de multipart). Rendu : le code, `Content-Type`, `Content-Disposition`, `Cache-Control`, le corps à l'octet près (PDF, photos), chaque `Set-Cookie` remis au chemin de l'API du CRM (`<…>/api/app/`, celui que pose `app_route` ; partie de `REQUEST_URI` avant « ? », acceptée seulement faite de `[A-Za-z0-9/_.-]` et finie par `/app/`, sinon `/crm/api/app/` — l'en-tête est écrit à la main, « ;Domain=… » dans l'adresse ajouterait des attributs), sans `Domain`, `Secure` en https seulement (`sf_relais_cookie`) ; redirections pas suivies. Cockpit injoignable ou muet : **502** `{"error":"suivi_franchise_injoignable"}` en 20 s au plus (45 s pour les routes lentes, plan 4 : voir « Suivi franchisé : la bascule »). Journal : `crm sf-relais: <méthode> <chemin sans requête> → <code>`, jamais une donnée personnelle. Tests : `php app/crm/api/tools/test-sf-relais.php` (deux `php -S` : faux cockpit et entrée réduite au relais, `tools/fixtures/` ; `tools/.htaccess` les ferme à Apache, et les bancs refusent de tourner hors de `php -S`).
  · **Passes quotidiennes au cockpit** : relais allumé (`sf_passes_au_cockpit()`, même réglage `sf_apps_cockpit`), `cdn_passe()` et `gd_passe()` du CRM rendent tout de suite `{passe: false, cockpit: true}` (même forcées par `POST /countdown/passe`) — le cockpit envoie les rappels J-7 / J-1 / matin, les retards et les renouvellements ; deux passes = chaque rappel deux fois. Test : `php app/crm/api/tools/test-sf-passes.php` (sans base).

## Suivi franchisé : la bascule (plan 4, 16 déc. 2026)

- Le plan 4 prépare au CRM tout ce qui fait passer un dossier signé au Suivi franchisé du cockpit : passage de relais, lectures et demandes par les routes d'intégration du cockpit, écrans d'après la signature masqués. Le tout derrière UN interrupteur réversible ; la procédure (avant, allumage, le jour même, le lendemain, retour en arrière), chaque point avec sa commande et son résultat attendu, est `formation/docs/BASCULE-SUIVI-FRANCHISE.md`. Le nettoyage définitif (retrait des modules, écrans et entrées Vite qui partent, étapes d'après « Signature ») est le plan 5, après une bascule vérifiée en production.
- **L'interrupteur** est le réglage `sf_apps_cockpit` (`crm_settings`) du plan 3, lu par `sf_bascule_active()` (`lib/sf_cockpit.php`, la même chose que `sf_relais_actif()`) : un seul réglage commande le relais des deux applications, l'arrêt des passes quotidiennes, le passage de relais, les lectures, les demandes et les écrans — deux interrupteurs laisseraient une fenêtre où le cockpit et le CRM feraient avancer les étapes chacun de leur côté. Éteint (le défaut), AUCUN comportement du CRM ne change : mêmes routes, mêmes réponses, mêmes écrans, et le CRM travaille sur les vues `crm_cdn_*`, `crm_fmt_*`… posées par la migration 008 du cockpit. Il se pose dans Paramètres › Connexions › Données du réseau › Suivi franchisé (administrateur, `SuiviFranchiseBlock`) par `PUT /suivi-franchise/bascule {actif}` (`sf_bascule_ecrire` ; 403 `forbidden` hors administrateur, 422 si `actif` n'est pas un booléen, audit `sf_bascule`). L'allumage exige un cockpit prêt — `GET integration/etat` joignable, migration faite, `sf.actif` = 1 —, sinon 409 `cockpit` avec sa raison en clair (`sf_cause_etat` : jeton refusé, cockpit muet, code reçu) et rien n'est écrit ; l'extinction (« Revenir au CRM ») est toujours acceptée, même cockpit injoignable. L'allumage lance aussitôt un rattrapage (`sf_rattraper`, dix fiches) qui marque les dossiers que la reprise du cockpit a repris : réponse `rattrapage: {passes, echecs}` ; son échec ne défait jamais l'allumage (une exception est dite dans `rattrapage.erreur`, le rattrapage horaire reprend). Ordre d'allumage : reprise rejouée au cockpit, `sf.actif` = 1, puis la bascule du CRM ; retour en arrière dans l'ordre inverse. Côté cockpit, la reprise et `sf.actif` ne se font ni par un bouton ni à la main : par le workflow « Suivi franchisé — bascule (cockpit) » (`.github/workflows/suivi-franchise-bascule.yml`, modes `etat`, `reprise-simulation`, `reprise`, `allumer`, `eteindre` ; voir `formation/CLAUDE.md`). `GET /suivi-franchise/etat` rend `{actif, cockpit: {joignable, actif, migration, code, erreur}}` ; `settings_public()` rend `suiviFranchise: {actif, page}`.
- **Tout appel au cockpit passe par `sf_cockpit($method, $chemin, $corps, $delai, $requete)`** : `nl_cockpit_base()` + `/formation/suivi-franchise/integration/` + le chemin, qui doit avoir la forme `^[a-z-]+(/\d+)?$` (sinon une exception, et rien ne part). Le jeton de service part dans `X-Service-Token` (`cles_jeton_service()` ; illisible ou vide : code 0 `jeton`, rien ne part), toujours par le serveur lui-même (`sf_relais_requete`, la règle de `sf_relais_cible`), avec un délai de 8 s pour une lecture et de 15 s pour une écriture. Un corps que `json_encode` ne sait pas écrire ne part pas (code 0 `corps`) ; un cockpit muet rend le code 0 `injoignable` ; une réponse rend son code, son JSON et `erreur` (le champ `error` de la réponse, `http` à défaut, null pour un 2xx). Les paramètres d'adresse (`?nom=`) ne vont jamais au journal, qui ne porte que `crm sf-cockpit: <méthode> <chemin> → <code>`. Le lien vers un dossier est signé au nom de qui l'ouvre (`sf_lien_dossier` : `?de=` = base64url d'un JSON {nom, fonction « Recrutement & développement », expiration à 5 minutes} suivi de son HMAC-SHA256 par le jeton de service, puis `#dossier?id=<n>`) ; `GET /suivi-franchise/lien?cand=<id>` le rend (404 `pas_passe` pour une fiche pas encore passée ; 0 = la page des dossiers), le numéro du dossier étant lu par `GET integration/dossiers/{cand}`.
- **Le passage de relais** (`sf_passer`, `POST integration/dossiers`, idempotent côté cockpit sur `candId`) n'envoie qu'une fiche ouverte et signée. Signée (`sf_signe_le`) veut dire l'un des trois cas : l'étape courante est au-delà de « Signature », la date de validation de « Signature » est posée (basculé, l'étape courante reste sur Signature), ou le contrat signé (pièce `contrat-docusign`) est déposé ; la date envoyée est celle de la validation, sinon celle de la pièce, sinon aujourd'hui (`sf_signe_le` dit sa source : `fiche`, `piece`, `defaut`) — la note du passage ne cite « contrat signé le … » que si la date vient de la fiche ou de la pièce, jamais la date par défaut. Le corps porte {candId, nom, email, telephone, lang, oppId, ville, consultant, signeLe, crmUrl}. Trois chemins le déclenchent, tous rejouables sans risque : le bouton de la fiche (`POST /suivi-franchise/passer {cand, valider}` — avec `valider`, `sf_valider_signature` pose d'abord la date de Signature côté serveur, sous le verrou de `write_state` ; la validation n'est bloquée que par l'écran, qui garde le bouton grisé), le dépôt du contrat signé (`sf_passer_contrat_depose`, son résultat dans `suivi` de la réponse ; le dépôt réussit toujours, et deux fiches du même nom au CRM ne passent pas), et le rattrapage (`sf_rattrapage_passe` dans `crm_passes`, une fois par heure au plus, dix fiches). Réussi, il pose `suivi_franchise_le` (la date du premier passage est gardée) et, à la PREMIÈRE marque seulement, une note « Passé au Suivi franchisé » au fil et `state_rev` + 1 sous son verrou — un rejeu sans changement ne fait pas recharger les onglets, et un rejeu après une écriture ratée écrit quand même la note, une fois. Les refus propres à la fiche (`homonyme`, `countdown_existant`) sont gardés dans `sf_rattrapage_refus` : le rattrapage ne les retente plus, seul le bouton le fait, et un passage réussi les efface. Les refus globaux (`inactif`, `crm_url`, `injoignable`, `jeton`) arrêtent le lot sans rien garder : les fiches restent à rattraper. Chaque refus a son message en clair (`sf_passer_message`) et la fiche n'est pas marquée. Rien n'est envoyé au candidat par le CRM : le premier e-mail du suivi part du cockpit, après son aperçu (carte « Premier e-mail du suivi », `POST dossiers/{id}/premier-mail`).
- **Les lectures** du CRM basculé passent par `sf_lire` (une lecture `GET integration/<chemin>` gardée pour la requête ; un cockpit muet n'est plus rappelé pendant la requête, pour qu'une page qui lit trente emplacements n'attende pas trente fois 8 s). Le guide d'un dossier (`GET integration/guide/{cand}`, `sf_guide_dossier` : points du countdown, lien direct, PIN, ouverture et consultant {nom, email, telephone}) nourrit `gd_countdown` — le Guide pré-ouverture imprimé prend le QR du lien direct du cockpit et garde la ligne « Votre consultant » — et le pack de signature (`gd_pack`) : fiche pas passée = 422 `pas_passe` « Envoyez d'abord le dossier au Suivi franchisé », guide illisible = 502 `guide`, jamais un pack sans lien ni PIN ; le pack cite le lien direct de l'application (rétro-agenda et onglet Compétences) et plus le lien `#c=` de l'application de formation. Les formateurs d'un dossier (`GET integration/formateurs/{cand}`, `sf_formateurs_valeurs`) l'emportent sur `crm_doc_valeurs.formateur_<n>` dans `fmt_noms` et `GET /doc-valeurs`. L'ouverture et le countdown d'un emplacement (`GET integration/emplacement/{opp}`, `sf_emplacement`) nourrissent le Réseau (`reseau_vue`). « Signé » (`proj_a_signe` côté serveur, `aSigne` côté écran) est vrai aussi pour une fiche qui porte `suivi_franchise_le`. La recherche saute ses sources countdown et formateur. `sf_fiche_passee($nom)` rend la fiche de ce nom qui est passée (une seule, sinon null). Basculé, le CRM ne lit plus `crm_cdn_*`, `crm_fmt_*`, `crm_exam_*` ni `crm_gd_*` hors des modules qui partent au plan 5 (`lib/countdown.php`, `formation.php`, `examens.php`, `guides.php` sauf `gd_html` et `gd_pack`) ; chaque lecture qui reste ailleurs est dans une branche marquée `// éteint seulement`.
- **Les demandes** : basculé, le CRM demande au cockpit avant de toucher à une fiche (`sf_fiches_a_demander`, `sf_demander_retrait`, `sf_demander_renommage`, `lib/sf_cockpit.php`). L'**effacement RGPD** appelle d'abord `DELETE integration/dossiers/{cand}?nom=<nom>` pour CHAQUE fiche, signée ou non (`?nom=` seulement quand le nom ne désigne qu'elle) — sans dossier, le cockpit efface ce qu'il range sous ce nom (suivi de formation ajouté à la main, countdown) et répond `{ok, sansDossier}`, 409 `homonyme` si le dossier d'une autre fiche porte ce nom. « Recommencer le parcours », « Remettre le dossier au DIP » et le renommage ne demandent que pour une fiche qui peut avoir un dossier — marquée (`suivi_franchise_le`) ou signée (`sf_signe_le`, la règle du passage de relais : un dossier repris est au-delà de la Signature, sans la marque). 200 ou 404 : le CRM continue ; autre chose : 409 `suivi_franchise_injoignable` et son message, RIEN n'est fait au CRM ; un nouvel essai termine le travail (le cockpit répond 404). Fiche illisible (`sf_fiches_a_demander` → null) : 409 `suivi_franchise_lecture`, jamais le cockpit passé en silence. Recommencer et remise vident `suivi_franchise_le` dans leur transaction ; basculée, la remise y ramène AUSSI l'étape (cible) et retire dates et cases des étapes suivantes (`remise_dip_fiche`), sous le verrou de `write_state` (`state_rev` + 1, rendu en `rev` et adopté par l'écran : un autre onglet ne réécrit plus l'ancienne étape) — sinon le rattrapage repasserait le dossier avant que l'écran n'enregistre. Le renommage : `PUT integration/dossiers/{cand} {nom}`, 404 continue, 409 `homonyme` = refus 409 `homonyme`. La simulation liste « Dossier du Suivi franchisé (cockpit), s'il existe » (`SF_DOSSIER_COCKPIT`, `suiviFranchise` de la remise) et n'appelle rien. Basculé, ces gestes ne touchent plus `crm_cdn_*` / `crm_fmt_*` (vues sur les tables du cockpit). L'effacement RGPD (seulement lui) envoie aussi `rgpd=1` : le cockpit pseudonymise son journal (« candidat effacé »). Éteint : inchangé, SAUF l'effacement RGPD (Ruling 36) — après l'effacement du CRM, il demande aussi au cockpit (`sf_effacer_eteint`, `?nom=&rgpd=1`, au mieux : le cockpit peut garder une copie après une reprise ou un retour en arrière) ; 200, 404 ou 503 `migration` = rien à faire ; autre chose (muet, jeton, homonyme…) ne bloque jamais l'effacement du CRM, et « Dossier du Suivi franchisé (cockpit) … » rejoint la liste « à faire à la main » (`SF_DOSSIER_COCKPIT_MANUEL`). La simulation éteinte ne change pas. **« Arrêter » / « Rouvrir » une fiche passée** (`suivi_franchise_le`, basculé) : l'écran appelle d'abord `POST /suivi-franchise/statut {cand, statut: 'arrete'|'ouvert', motif}` (`sf_statut_fiche` → `PUT integration/dossiers/{cand} {statut, motif, par}`) — 200 ou 404 = on continue (`confirmClosure`, `onRouvrir` d'App) ; cockpit muet ou refus (409 `abouti`…) = l'arrêt (la réouverture) est refusé à l'écran avec le message, rien n'est changé. Éteint ou fiche pas passée : rien n'est demandé. Sur une fiche passée (basculé), la fenêtre d'arrêt ne propose QUE « Arrêter » (avec ou sans e-mail) — ni « Le garder autrement », ni le motif « Parcours abouti » (filtré, `isSuccessClosure`), ni « 🏁 Clôturer » (`onCloturer` absent) : le cockpit pose « abouti » à l'étape Ouverture (Ruling 41, `passeAuSuivi`, `ABOUTI_AU_COCKPIT` ; `confirmClosure` refuse aussi un motif abouti). Le chemin inverse (le cockpit arrête un dossier : `POST dossier-statut`, `lib/suivi_franchise.php`) écrit la fiche sans rappeler le cockpit. Test : `test-sf-bascule.php` (« Demander au cockpit » : la vraie `index.php` chargée en bibliothèque, `tools/fixtures/crm-index-cli.php`).
- **Les écrans basculés** (tout sous `settings.suiviFranchise.actif` = `sfActif` d'App — éteint, rendu identique, captures comparées) : le CRM s'arrête à l'étape « Signature ». Fiche (`SuiviFiche`, `gesteSuivi`, `PastilleSuivi`, `FicheCandidat.tsx` ; même règle dans `PanneauEtape` des assistants) : à la Signature, « Valider l'étape » devient « → Envoyer au Suivi franchisé » (grisé avec sa raison tant que l'étape est bloquée — le serveur ne revérifie pas), au-delà sans marque « Envoyer » sans valider, échec = « Pas encore dans le Suivi franchisé · <raison> » + « ↻ Réessayer… » ; signée selon la règle du serveur sans être passée (pièce DocuSign comprise, `signe` de la pastille) = « Envoyer » aussi avant l'étape Signature (un passage automatique raté se relance à la main) ; passée (`suiviFranchiseLe`) = « Ouvrir dans le Suivi franchisé ↗ », plus de « ↩ Étape précédente » ni de retour d'étape (« Remettre au DIP » retire aussi le dossier du cockpit), et la pastille « Suivi franchisé · <étape> · J-n ↗ » à côté de la formule (sous le nom dans le volet étroit). `advanceStage` : basculé, plus de `creerCountdown` ni de validation après Signature ; `POST /suivi-franchise/passer {cand, valider}` puis l'état relu en entier (`relireApresSuivi`). `read_state` rend `id` (n° de la fiche) seulement basculé ; une bascule faite en session relit l'état complet (`getState(true)`). Pastille : `GET /suivi-franchise/dossier?cand=` (`sf_dossier_pastille` : fiche pas marquée = `{passe:false, signe}` sans appel au cockpit ; marquée = dossier du cockpit sans le lien de l'app, gardé 60 s dans le dossier temporaire, 404 = `{passe:false, signe}` ; `signe` jamais gardé ; éteint = `{passe:false}`, muet = 502, fiche inconnue = 404). `lienSuivi` distingue `pasPasse` d'un échec ; `ouvrirSuivi` ouvre l'onglet avant de lire le lien signé. Éteint (ou réglages pas encore lus), la lecture des countdowns (pastille des Paramètres d'App, grille de Candidats franchisés) part tout de suite, comme avant le plan 4 ; basculé, elle n'est pas faite et un résultat déjà en route est ignoré. Assistant franchisé (`basculeSuivi`, null = réglages pas encore lus) : cinq étapes, la frise s'arrête à « Passé au Suivi franchisé », le dépôt du contrat signé dit « Envoi au Suivi franchisé… » (jusqu'à 15 s) puis le résultat du serveur (`suivi`). Rail : « Suivi franchisé ↗ » remplace Application mobile ; barre de commande idem ; Countdown, Application mobile, Pack et examen et Paramètres › Countdown = la carte « Dans le Suivi franchisé · Ouvrir ↗ » ; Candidats franchisés sans « Countdown et tâches » ni « Pack et examen », colonne « 6 · Suivi » ; Réseau : « Suivi franchisé ↗ » au lieu de « Countdown › ». Paramètres › Connexions › Données du réseau › **Suivi franchisé** (administrateur, `SuiviFranchiseBlock`) : l'état (CRM, cockpit joignable, reprise, sf.actif), « Basculer » / « Revenir au CRM ». Recette : Playwright sur l'écran construit, API simulée (`page.route`).
- **Le relais renforcé** (`lib/sf_relais.php`, plan 4) : seules GET, POST, DELETE et HEAD passent (les deux applications n'emploient que les trois premières) — une autre méthode reçoit 405 `{"error":"methode"}` avec `Allow`, au journal, et rien ne part au cockpit. Dès que le relais retient une requête (bon chemin, interrupteur allumé), il libère la session du CRM (`session_write_close()`) : sinon la session restait verrouillée pendant toute l'attente du cockpit et bloquait les autres requêtes du même navigateur. Il rend aussi `X-Content-Type-Options` du cockpit ; en HEAD, ni corps ni `Content-Length`. Le délai d'attente est de 45 s pour `/app/projet`, `/formation-app/rapport` et `/formation-app/attestation` (`sf_relais_delai`, `SF_RELAIS_LENTES`), de 20 s ailleurs. Tests : `test-sf-relais.php` (HEAD sans corps, PUT = 405, nosniff transmis, délai long, session libérée pendant un relais de 2 s).
- **Le diagnostic de la bascule**, en lecture seule et sans nom, adresse ni jeton : `app/crm/api/tools/diag-sf-bascule.php` (charge l'API en bibliothèque, `CRM_API_DIR`), lancé par le workflow « Diagnostic de la bascule du Suivi franchisé » (`.github/workflows/recrutement-diag-sf-bascule.yml`, SSH et stdin). Il dit la forme de `pil_api_url` et l'adresse que le CRM emploie (https par nom = ok, https par adresse IP = « 502 permanent »), `GET integration/etat`, la réponse de `app/projet` sans session par le chemin du relais (503 tant que `sf.actif` ≠ 1, 401 `acces` ensuite), l'interrupteur, les dates des passes quotidiennes du CRM (countdown, guides : restées au jour de la bascule une fois basculé) et ses dernières passes (cron, « ↻ Rafraîchir »), le nombre de fiches signées pas encore passées et les refus gardés, et les limites de PHP (ligne de commande et serveur web) ; le workflow ajoute `apache2ctl -t`, l'adresse `/suivi-franchise/api/app/projet` et les dernières lignes du relais au journal. `GET /suivi-franchise/diag` (administrateur, `sf_suivi_route`) rend ce que PHP voit de la requête : `{https, remoteAddr, proxy}` — la production doit dire `https: true` et `proxy: false`, sinon le relais n'enverrait pas la vraie adresse des téléphones. Les deux sont testés dans `test-sf-bascule.php` (le diagnostic contre le faux cockpit : chaque partie lisible, aucun nom ni adresse e-mail).

## Écrans (après la simplification d'octobre 2026)

- **Menu latéral** (refonte « visuel 3 », voir la section suivante) : deux
  menus (voir « Portail Recrutement & Développement ») — RECRUTEMENT :
  **Candidats · ✦ Nouveaux (doré) · Localisations · 📁 Fichiers · Leads · Commerciaux · Rendez-vous · Messagerie · Newsletters · Documents ·
  Analyse** ; DÉVELOPPEMENT : **Étude de faisabilité · Assistant expansion · Agences · Biens proposés · Emplacements · Réseau** (le référentiel d'implantation est dans Paramètres) ;
  LÉGAL : **Contrats** ; SUIVI CANDIDAT FRANCHISÉ : **Candidats franchisés · Application mobile · Portail de formation ↗** (Registre légal, Conditions du contrat et
  Countdown sont dans les Paramètres depuis le 6 nov. 2026 — voir « Paramètres : un réglage, un seul endroit ») ; plus de groupe EXPLOITATION (voir « Guides, Manuel du réseau et Tablettes : dans le portail de formation ») ; en bas : Paramètres, Aide, puis le
  compte et la déconnexion. « Pilotage de marque ↗ » (lien vers le
  consultant_BO, `PILOTAGE_MARQUE_URL` dans `data.ts`) a été RETIRÉ du rail
  (client, 31 oct. 2026 : « retirer le Pilotage de marque du rail »). (Avant :
  une barre d'onglets en haut et un menu du compte.) **Candidats (vue `parcours`, l'ancien Parcours) est l'écran
  d'arrivée** (état initial, après connexion ; `#analyse/<tuile>` ouvre
  l'Analyse).
- **L'Accueil a été retiré** (oct. 2026, client : « elle ne sert à rien »).
  Salutation, quatre compteurs et panneau Rendez-vous sont abandonnés pour de
  bon : les e-mails non lus sont la pastille de l'onglet Messagerie, les
  rendez-vous ont leur écran. Ne pas le recréer. Ce qui servait — « Actions
  requises » — est devenu le filtre **« À traiter »** du Parcours.
- **Parcours** absorbe l'ancien **Répertoire** (recherche nom/e-mail/tél/lieu/
  notes, « ✉ Écrire à ces N »), les anciennes **Archives** (périmètre
  « Arrêtés » : dossiers clos ou auto-archivés) et l'ancien **Accueil**
  (périmètre « À traiter »). L'impression d'un dossier et de sa
  correspondance se fait depuis la fiche (onglet Profil).
- **« À traiter »** : premier filtre du Parcours (le défaut reste « En
  cours »), compteur à la couleur d'accent dès qu'il n'est pas vide. Dossiers
  ouverts (ni clos ni auto-archivés) ayant au moins un motif, **déduit,
  jamais saisi** (`motifATraiter`, `data.ts`) : **À appeler** (nouveau lead,
  `estNouveauLead` ; badge « À appeler ») · **💬 Réponse SMS** (réponse SMS
  non lue, `smsNonLu` — voir « Réponses SMS ») · **Mail revenu** / **Rien
  reçu** (premier e-mail revenu ou jamais parti — voir « Premier e-mail de
  contact ») · **Rappel échu** (rappel ouvert dû avant ce soir) ·
  **Bloqué** (`waiting` sur une étape bloquante) · **Sans e-mail**. Ordre fixe,
  quel que soit le tri : nouveaux (le plus ancien d'abord), réponses SMS,
  e-mails revenus, premiers e-mails jamais partis, rappels (le plus
  en retard d'abord), blocages, sans e-mail — les boutons de tri y cèdent la
  place à cette phrase. Lieu, recherche et « ✉ Écrire à ces N » y marchent
  comme ailleurs. Pas de croix : un dossier en sort par le geste qu'il attend
  (appel, note, e-mail, étape, rappel, arrêt). Arriver sur le Parcours relit
  `/state` (`rafraichirATraiter`) — **gardé par `authRef`** : écran
  d'arrivée, l'effet tourne au chargement, avant la session ; une lecture
  partie avant celle de `[auth]` lui faisait répondre « inchangé » et la
  sauvegarde automatique ne se débloquait jamais. Barre de commande :
  « À traiter ».
- **Une seule horloge** (`horloge`, remise à l'heure à l'arrivée sur le
  Parcours puis chaque minute) : les motifs sont calculés UNE fois
  (`motifs`, mémorisé) et lus par la pastille, la liste, son titre, les
  badges et la colonne Rappel. Chacun sa `Date.now()`, la pastille disait
  « 5 » au-dessus de « 4 dossiers à traiter » après minuit.
- Quitter l'Analyse retire `#analyse/<tuile>` de l'adresse (`replaceState`) :
  sinon chaque rechargement rouvrait la tuile au lieu du Parcours.
- **Badges de la ligne = rectangles aux coins arrondis** (client, oct. 2026),
  hauteur 20 px, largeur de leur colonne (`BADGE_LIGNE`) ; les filtres
  (périmètres, tri, lieux), le compteur d'une section et les bandes de phase
  aussi (coins de 9 / 6 / 4 px). Sous 1000 px une case de badge VIDE est masquée
  (`.crm-pl-vide`) : la ligne repliée ne garde pas de trou.
- **Badge « Formulaire »** (colonne 80 px, client : « un badge si un nouveau
  formulaire a été rempli », puis « je dois pouvoir voir s'ils ont répondu au
  formulaire ») : **📝 Nouveau** (vert plein) = un formulaire rempli et RIEN
  n'a bougé sur le dossier depuis (la réponse avance elle-même
  `last_activity_at` : comparaison à 2 min près ; 30 jours au plus) ; sinon,
  sur les questionnaires **REÇUS** = ceux des étapes atteintes, la sienne
  comprise (`questionnairesRecus` ; un formulaire rempli hors parcours compte
  aussi) : **✓ Rempli** (vert pâle, tous) · **✓ 1/2** (ambre pâle, une partie)
  · **✗ Pas rempli** (contour rouge, aucun) ; rien s'il n'en a reçu aucun.
  Info-bulle = chaque questionnaire, rempli le … / pas encore (étape n).
  Avant, seul celui de l'étape EN COURS comptait : celui de l'étape 1
  (« Quand pouvons-nous vous contacter ? ») disparaissait à l'étape 2, et
  « En attente » cachait un questionnaire déjà rempli. L'onglet
  Questionnaires de la fiche liste aussi tous les questionnaires reçus.
  `formulaireBadge` (`App.tsx`) ; `GET /forms/answered` rend, par adresse et
  formulaire, `at` (dernière réponse) et `nom` (`listAnsweredForms` → `Map`,
  clé « email|formId »).
- **Badge de motif** sur CHAQUE ligne du Parcours, tous périmètres : UN badge
  (À appeler > Réponse SMS > Mail revenu > Rien reçu > Rappel échu > Bloqué >
  Sans e-mail ; « À appeler » s'appelait
  « Nouveau » — le mot est passé au badge abricot) dans sa colonne de 84 px
  (`MOTIF_COL`, `flex: '0 0 auto'`) entre le nom et la pastille de
  questionnaire, vide quand il n'y a rien — les lignes restent alignées. Un
  rappel dû plus tard dans la journée n'est pas « échu » : son badge dit
  l'heure (« Rappel 17:00 »), comme la colonne Rappel de la même ligne, et
  « Rappel échu » une fois l'heure passée. Un
  nouveau lead dit sous ses pastilles d'où il vient et depuis quand il attend
  (« Facebook · arrivé il y a 3 h », `origineLead`, `ilYa`).
- **Liste du Parcours = une ligne par candidat, rangée par emplacement**
  — depuis la refonte « visuel 3 », c'est la vue « ⊞ Tableau » de l'écran
  Candidats (`ParcoursListe.tsx`, `ListeParcours` ; client, oct. 2026, parmi trois
  maquettes : « comme le A, avec des drop lists par emplacement et une
  sélection rapide en badges au-dessus »). Avant : une carte haute par
  candidat (bande de phase + 14 pastilles + phrase), six dossiers par écran.
  Colonnes FIXES : nom (sous-titre : origine d'un nouveau lead, motif d'arrêt,
  sinon le lieu saisi) · à faire 84 · **1er e-mail 84** (voir « Premier
  e-mail de contact ») · formulaire 80 · fraîcheur 70 · étape
  (badge « 3/14 » à la couleur de la phase + nom) · **parcours 252 = la
  GRILLE DU LIEU** (voir « La feuille du parcours » ; `Grille`, `GrilleTete`) :
  une case par étape — ✓ vert franchie · ruby en cours · vide à venir · ✕ là
  où le parcours s'est arrêté, date au survol ; les phases nommées et les
  numéros d'étapes coiffent les colonnes UNE fois (en-tête de la liste ET de
  chaque section dépliée, `.crm-pl-gtete`) ; sous les cases, un liseré à la
  couleur de chaque phase, plein pour celle du dossier, garde les trois phases
  lisibles sur chaque ligne (client : « je dois voir les 3 étapes ») ; au
  téléphone le numéro passe DANS la case (`.crm-pl-sqn`) ; parcours abouti
  tout vert · immobile 56 (`bouge`) · rappel 118. Une section DÉPLIABLE par lieu (`lieuDe`, même ordre
  que les badges : alphabétique, « Sans lieu » en dernier) : en-tête = nom,
  nombre, barre des phases, « ✉ Écrire aux N » (dossiers ouverts) ;
  **repliées par défaut** (client, oct. 2026 : on lit la liste des lieux, on
  ouvre celui qu'on travaille), « Tout déplier / Tout replier » ; un lieu choisi
  par son badge (section seule) s'ouvre de lui-même. Les badges de lieu au-dessus
  restent le filtre (sélection rapide : un clic = cette section seule).
  **« Ranger par 📍 Lieu · 🪜 Étape »** (client, oct. 2026 : « un toggle, un tri
  par étape, tout magasin confondu ») sur la ligne de « Tout déplier »
  (prop `outils`) : en Étape, une section par étape dans l'ordre du parcours
  (badge « 3/14 » à la couleur de la phase + nom ; mêmes compteurs nouveaux /
  📝 / 💬, même « ✉ Écrire aux N »), tous emplacements confondus — le lieu
  reste en sous-titre de chaque ligne ; le filtre Lieu et le tri valent
  toujours. Prop `rangement` de `ListeParcours`, choix retenu sur le poste
  (`localStorage` `atelierby.crm.parcoursRangement`).
  **« À traiter » n'a pas de sections** : c'est une file, l'ordre des motifs
  passe avant le lieu. Le Parcours est plus large que les autres écrans
  (`LARGEUR_PARCOURS` = 1240 px, en-tête compris) depuis la colonne « 1er
  e-mail ». Entre 1000 et 1200 px la ligne se COMPACTE (écarts 10 px, grille
  196 px, nom de l'étape au survol du badge « 3/14 », `.crm-pl-etnom`) ; sous
  1000 px (`.crm-pl-*`, `styles.css` ; 900 avant cette colonne) : en-tête de
  colonnes masqué, ligne repliée — nom, motif, 1er e-mail, questionnaire,
  fraîcheur en haut ; étape, immobile, rappel dessous ; les trois phases en
  dernier, pleine largeur.
- **Emplacements** = un onglet, deux vues (`VuesLieux`) : « Carte des
  emplacements » (vue `locations`, ex-« Candidats par emplacement ») et « Gérer
  les emplacements » (vue `emplacements`).
- **Noms des emplacements bien écrits** (client, oct. 2026 : « retravaille
  l'orthographe et la mise en forme des noms de localisation, en minuscule
  avec une majuscule ») : `opp_nom_propre()` (`app/crm/api/index.php`) sur la
  ville ET l'adresse, à chaque enregistrement (`opp_save`) — un nom tout en
  capitales ou tout en minuscules prend une majuscule par mot sauf les petits
  mots (« Province d'Anvers », « Braine-l'Alleud », « Mont-sur-Marchienne ») ;
  un nom qui mêle les deux est gardé (première lettre relevée) ; orthographe
  des provinces (« Vlaams-Brabant », « Oost-Vlaanderen », « West-Vlaanderen »,
  « Brabant wallon »…) et de Louvain-la-Neuve. Reprise UNE fois des noms
  existants : `crm_opp_noms_2026_10()` (drapeau `opp_noms_2026_10`, appelée par
  `GET /opportunities`, `read_state` et le contrôle « inchangé » de
  `GET /state`) — le libellé `zone` des fiches qui portaient l'ancien nom (même
  clé que `zoneKey`, sinon le lieu se dédoublait) et la fiche d'implantation
  née de l'emplacement (`crm_loc_ville`, « L'Atelier By — <ville> ») suivent ;
  `state_rev` avancé sous le verrou de `write_state` ; bilan dans
  `opp_noms_2026_10_bilan` (diagnostic des données).
- **Zone de chalandise d'un emplacement** (client, oct. 2026 : « récupérer dans
  back_office_ws_franchisor la possibilité de générer une zone de chalandise
  sur map avec des formes géométriques sur les codes postaux, à intégrer dans
  l'édition de chaque localisation » ; maquette validée « ok code ») :
  « Éditer l'emplacement » s'élargit en DEUX colonnes (`.crm-empl-cols`,
  empilées sous 1100 px) — à gauche l'édition d'avant, à droite
  **`ZoneChalandise.tsx`** : carte Leaflet (OSM, rendu canvas) des contours
  des codes postaux — les MÊMES que le back-office marque
  (`public/geo/codes_postaux.geojson`, polygones de Voronoï autour de chaque
  code, chargé à la demande ; dessinés dans un rayon de 45 km autour du lieu +
  la zone) ; communes/provinces = la table bpost (`cpBelgique`). Outils :
  **◯ Cercle** (5 · 8 · 10 · 15 km autour du lieu, centre des codes dans le
  cercle — exige lat/lng, sinon « 📍 Localiser par le code postal ») ·
  **⬠ Forme libre** (clic = un sommet, double-clic ou « Fermer la forme »,
  centre du code dans la forme) · **🏘 Commune · province** (recherche sans
  accents : une commune = tous ses codes, une province, un code) · clic sur un
  contour = l'ajouter / le retirer. Aperçu violet en pointillés avant
  « Ajouter les N ». Tableau à colonnes fixes (CP · commune · localités ·
  province · origine ◯/⬠/🏘/🗺/✎ · distance · ✕), « Territoire exclusif »
  (interrupteur). **UN code postal n'appartient qu'à UNE zone** : un code de
  la zone d'un autre emplacement (gris, nommé sur la carte) est refusé et
  nommé (« ⚠ N codes non ajoutés — déjà dans une autre zone : « Halle » (…) »).
  Serveur : `crm_opp_zone_cp` (`cp` clé primaire, `opp_id`, `origine`) +
  `crm_opp_zone` (`exclusif`), `GET /opportunities/zones`,
  `PUT /opportunities/{id}/zone` {cps, exclusif} (remplace ; conflit = 409 et
  RIEN n'est écrit, `opp_zone_ecrire` sous `FOR UPDATE`) ; supprimer
  l'emplacement libère ses codes. Enregistrée par le MÊME « Enregistrer » que
  la fiche (échec dit, fenêtre gardée ouverte). **DIP** : la variable
  `territoire` (annexe 1, contrat) est proposée depuis la zone de
  l'emplacement du candidat (« Le territoire concédé couvre les codes postaux
  suivants : 1420 (Braine-l'Alleud), … — soit N codes postaux. », source
  « 🗺 zone ») — après la valeur retenue du candidat et la condition du lieu,
  avant le réseau.
- **Créer un emplacement = l'assistant** (client, oct. 2026 : « un super nice
  wizard lors de la création de la localisation — mettre la zone de
  chalandise, toutes les variables nécessaires ») : « + Ajouter un
  emplacement » ouvre `NouvelEmplacement.tsx` (z-index 200, au-dessus de la
  barre d'onglets du téléphone — la fenêtre « Éditer » aussi) ; « Éditer »
  reste la fenêtre d'édition. Cinq étapes, rail numéroté cliquable (une fois
  la ville saisie) et APERÇU de la fiche à droite (masqué sous 1100 px) :
  1. **Le lieu** — code postal (ville et « commune · province » déduites de la
  table bpost), ville, adresse (Google si la clé existe), photo, type en puces ;
  « 📍 Situer » et, à défaut, situé d'office par le code postal en passant à
  l'étape 2 (un code changé efface des coordonnées tirées du code) ;
  2. **Zone de chalandise** — `ZoneChalandise` (codes des autres zones refusés) ;
  3. **Le projet** — surface, échéance, CA, investissement, pré-étude et étude
  complète (PDF) ; « 🔎 Générer dans le Scouting ↗ » (voir ci-dessous) ;
  4. **Conditions du contrat** — « Le point de vente » (`pdv_adresse`,
  `pdv_surface` proposés depuis l'adresse et la surface, `pdv_surface_vente`),
  le territoire LU depuis la zone (`texteTerritoire`, `contoursCp.ts`, la même
  phrase que Générer — jamais enregistré : il suit la zone), puis « Conditions
  du réseau » repliées (vide = réseau ; colonne fixe « 📍 adaptée / = réseau /
  défaut / non fixée ») — libellés et défauts lus dans les modèles du DIP
  (`defsConditions`, `GROUPES`, `ConditionsContrat.tsx`) ;
  5. **Publication** — « Proposer sur la page franchise » (Disponible
  seulement) et le récapitulatif (un clic ramène à l'étape).
  RIEN n'est écrit avant « Créer l'emplacement » : fiche (`opp_save`, page
  franchise comprise), photo, études, zone (`ecrireZone`), conditions
  (`ecrireDocTermes('opp:<id>')`) ; l'écran final dit ce qui est enregistré et
  ce qui a échoué. Échap demande confirmation si quelque chose est saisi.
- **Pré-étude de marché = l'Étude de faisabilité** (le Scouting, recopié du BO
  consultant dans le CRM — voir « Portail Recrutement & Développement ») : il
  choisit le point et la zone sur sa carte, compte ménages et concurrence (OSM,
  StatBel, Google), estime le CA et un score, et son « PDF » télécharge le
  dossier d'implantation — à déposer comme « Pré-étude de marché ». Bouton
  « 🔎 Étude de faisabilité ↗ » (nouvel onglet, `scoutingUrl` → `./#scouting=lat,lng`
  ou `#scouting=&cp=…&lieu=…`, le CRM s'ouvre sur l'écran et étudie le point)
  à côté des études de marché : assistant (étape 3) et « Éditer ».
- **Une localisation par province** (client, 5 nov. 2026 : « crée des localisations pour chaque province de
  Belgique ») : `crm_opp_provinces_2026_11()` (drapeau `opp_provinces_2026_11`, appelée par `GET /opportunities`
  et `read_state`, liste `OPP_PROVINCES_2026_11`) pose UNE fois dix emplacements « Province d'Anvers » … « Province
  de Namur » — type Prospection, code postal et coordonnées du chef-lieu, jamais sur la page franchise, SANS zone
  de chalandise (une province entière prendrait les codes postaux de ses villes), « Hors du réseau »
  (`crm_reseau_statut`). Une province déjà là sous un autre nom (« Vlaams-Brabant », « Hainaut », « Province
  de … ») n'est pas recréée ; une VILLE chef-lieu (« Namur ») ne compte pas. Bilan `opp_provinces_2026_11_bilan`.
  **Bruxelles-Capitale** (client, même jour : « ajoute aussi Bruxelles-Capitale ») : « Région de
  Bruxelles-Capitale » (1000, mêmes règles) posée UNE fois par la même fonction, drapeau à part
  `opp_bruxelles_2026_11` (`OPP_BRUXELLES_2026_11`, `crm_opp_regions_poser($drapeau, $liste)`) ; la ville
  « Bruxelles » ne compte pas comme la région.
- **Sans emplacement ciblé → la zone de la province** (client, 5 nov. 2026 : « si on n'a pas de match du formulaire
  pour un emplacement ciblé, on prend la zone de la province ») : `fl_enregistrer_lead` (API franchise — leads Meta ET
  page franchise), quand rien n'a désigné d'emplacement (sinon « En attente ») et que rien n'est imposé, appelle
  `fl_zone_province` : province du code postal de la fiche (`fl_province_du_cp`, les tranches de `be_province`), sinon
  un code postal écrit dans la demande, sinon un nom de province (`FL_PROVINCES` : « Oost-Vlaanderen », « Hainaut »…)
  → la localisation « Province de … » / « Région de Bruxelles-Capitale » (non archivée ; une VILLE chef-lieu ne compte
  pas). `zone` + `opp_id` posés, note « Aucun emplacement ciblé : rattaché à la zone « … » (code postal 9470) » ; la
  demande reste notée (« Emplacement souhaité »). CRM : 4e règle de « Rattacher les fiches à leur emplacement »
  (`candidates_link_opps`, `opp_zones_province`) pour une fiche sans emplacement trouvé.
  **Reclassement UNE fois** (client : « reclasser tous les candidats en attente suivant leur province ») :
  `crm_en_attente_province_2026_11()` (drapeau `en_attente_province_2026_11`, après `crm_opp_provinces_2026_11`, appelée
  par `read_state` et le contrôle « inchangé » de `GET /state`) — chaque fiche sans `opp_id` dont le lieu est vide ou
  « En attente » rejoint sa province (code postal, sinon code postal ou nom de province de sa demande
  `crm_fl_leads.zone_wish`), note « Rattaché à la zone « … » » au fil (auteur « Reclassement par province »), sous le
  verrou de `write_state` (`state_rev` + 1) ; bilan sans nom `en_attente_province_2026_11_bilan` (reclassés, par code
  postal / par demande, sans indice, province absente).
- **Une lecture ratée n'est jamais une liste vide** (client : « Aucun
  emplacement… ne vois pas les emplacements dans la liste ») : « Gérer les
  emplacements » lit par `lireOpportunites` (null = échec) et dit « n'ont pas
  pu être lus — Réessayer » ; tant que la première lecture n'est pas revenue,
  « Lecture des emplacements… » (la liste vide de départ disait « Aucun
  emplacement » pendant la requête — cause la plus probable du signalement :
  le diagnostic de production ne montrait ni erreur ni donnée manquante). Côté serveur, `out()` (`app/crm/api/index.php`)
  répare un octet hors UTF-8 (« � », `JSON_INVALID_UTF8_SUBSTITUTE`) au lieu de
  renvoyer un corps vide, et l'écrit au journal (`crm api: réponse JSON
  réparée …`). Le diagnostic (`diagnostic-donnees.yml`) vérifie que la liste
  des emplacements s'encode et montre les lignes `crm api:` du journal.
- **UNE seule liste de candidats : le Parcours** (client, oct. 2026 :
  « Candidats par emplacement et Parcours offrent-ils la même chose ? » —
  proposition A retenue parmi quatre maquettes). Les tuiles puis le tableau
  « Candidats par emplacement » listaient les mêmes personnes une seconde fois :
  **retirés, ne pas les recréer**. Les candidats d'un lieu = Parcours + badge du
  lieu ; « ✉ Écrire à ces N » leur écrit ; Archiver / Libérer un lieu =
  « Gérer les emplacements ».
- **Carte des emplacements = une VUE seule** (`LieuxVues.tsx`, `VueCarte` ;
  client : « pas d'édition de candidat, seulement une vue de la carte avec
  badges distribués, emplacement filtre ») : aucun candidat ni geste dessus.
  Leaflet + OSM, une pastille par lieu (`crm_cd_opportunities.lat/lng`, emplacements
  actifs + attribués) — chiffre = parcours **en cours** au sens du Parcours
  (ni clos, ni auto-archivé, `estVivant`), couleur = phase du plus avancé, nom
  et répartition au survol. Au-dessus, filtre en **badges en grille** (comme le
  filtre Lieu du Parcours : `auto-fit, minmax(160px, 1fr)`, compteur dans sa
  case, « Tous les lieux » en premier) ; un badge ou une pastille isole le lieu
  et zoome dessus, le recliquer revient à tous ; un lieu isolé propose « Voir
  ces N candidats dans le Parcours → » (périmètre En cours, filtre Lieu posé,
  recherche vidée). Lieux sans coordonnées : badge en pointillés, inactif, et
  NOMMÉS sous la carte.
  **Zones de chalandise sur la carte** (client, oct. 2026 : « afficher les
  zones sur la carte des emplacements ») : la zone de chaque lieu
  (`GET /opportunities/zones`, celle d'« Éditer l'emplacement ») est dessinée
  SOUS les pastilles, en lecture seule — une seule couleur (bordeaux), le bord
  extérieur seul (`bordZone`, `contoursCp.ts` : les côtés qu'aucun autre code
  de la zone ne partage), pointillés = territoire non exclusif ; au survol
  « 1480 Tubize — Zone « … » · N codes postaux » ; un clic sur la zone isole
  le lieu. Lieu isolé : cadrage sur SA zone, ses codes postaux écrits, les
  autres zones en gris avec leur nom. Un lieu sans coordonnées mais avec une
  zone est sur la carte (badge actif). Puce « 🗺 Zones de chalandise N »
  (bordeaux = affichées) au-dessus de la carte, choix retenu sur le poste
  (`localStorage` `atelierby.crm.carteZones`). Contours des codes postaux :
  `contoursCp.ts` (chargés une fois, partagés avec `ZoneChalandise`).
- **Une clé de lieu, deux écrans** : `lieuDe(c)` (`App.tsx`) = l'emplacement de
  la fiche (`oppDe` : `opp_id`, puis libellé complet, puis ville) → `o:<id>` ;
  à défaut le libellé saisi normalisé → `z:<zoneKey>` ; sinon « Sans lieu ». Le
  filtre Lieu du Parcours (badges, compteurs des périmètres, « Écrire à ces N »)
  ET la carte l'utilisent : mêmes lieux, mêmes nombres. Avant, le Parcours
  groupait par libellé et l'écran des emplacements par rattachement — l'un
  disait « Louvain-la-Neuve », l'autre « VLAAMS BRABANT » pour les mêmes fiches.
- **Coordonnées des emplacements PAR LE CODE POSTAL** (client : « le faire via
  le code postal » — la recherche Google de « Gérer les emplacements » exige une
  clé Maps, absente en production : aucun lieu n'avait de lat/lng). Ouvrir la
  Carte appelle `POST /opportunities/geocode` (`opp_geocoder`) : chaque lieu
  sans lat/lng est cherché chez OpenStreetMap/Nominatim (`geo_lookup`, cache
  `crm_geo_cache`, 1 requête/s, budget 8 par appel, `pending` → le navigateur
  rappelle) par `opp_geo_requetes` : « 1480, Belgique » (la requête qui situe
  déjà les candidats de l'analyse de campagne — cache partagé), puis code
  postal + ville, puis ville (province comprise, « VLAAMS BRABANT » →
  « VLAAMS-BRABANT »), puis l'adresse. Les coordonnées trouvées sont
  ENREGISTRÉES (carte de la page franchise comprise), jamais par-dessus une
  saisie. Introuvables : nommés (« ajoutez ou corrigez le code postal ») ;
  service muet : `error: 'reseau'`, et rien n'est mis en cache (un échec
  réseau mémorisé rendait l'adresse introuvable pour toujours). Fiche d'un
  emplacement : « 📍 Localiser par le code postal » (`POST /geo/lieu`, même
  règle) remplit lat/lng avant « Enregistrer ». Colonnes lat/lng créées par
  `opp_ensure_market_columns` si la migration landing-map.sql manque. Tests :
  `NOMINATIM_BASE` vers un faux serveur.
- **Analyse** s'ouvre sur les six indicateurs (`Indicateurs`, seul contenu
  restant de `Dashboard.tsx`), route de tuile `#analyse/<tuile>`.
  **Leads par jour** (client, 5 nov. 2026 : « un graphique avec le nombre de leads par jour ») sous les indicateurs :
  `LeadsParJour.tsx` — une barre par jour (fiches arrivées ce jour, `createdAt` = jour du formulaire pour un import
  Meta), mêmes filtres que l'écran (période — « Toute la période » = 90 jours —, localisation, campagne) ; total,
  moyenne / jour, record ; survol = le jour, le nombre et d'où ils viennent (Facebook, Instagram, Page franchise,
  Encodé à la main). SVG dessiné à la largeur réelle (ResizeObserver) : lisible au téléphone.
- **Documents** : on y génère et on y classe ; les modèles se créent et se
  modifient UNIQUEMENT dans Paramètres → Documents & mise en page (l'ancien
  second éditeur a été supprimé).

## Paramètres : un réglage, un seul endroit

- **Cinq familles, un sous-menu à gauche** (client, 5 nov. 2026 : « retravailler toute la page Paramètres pour avoir
  quelque chose de logique et construit » — maquette A retenue) : `parametres.ts` (`FAMILLES`, `RUBRIQUES`, `rubriqueDe`),
  `.crm-param*` (`styles.css` ; sous 1000 px le sous-menu passe au-dessus, en ligne qui défile).
  · **Recrutement** : Parcours (sous-onglets « Étapes, phases & qui fait quoi » · « Motifs d'arrêt & leads sans
  réponse ») · Questionnaires · Rendez-vous (créneaux, lieux et responsables) · Campagnes · Page franchise ;
  · **Documents** : Modèles · Mise en page (documents, e-mails) · Conditions du contrat (↗ Légal → Contrats) ;
  · **Développement** : Référentiel implantation ;
  · **Connexions** : E-mail · SMS · Meta (formulaires + publicités) · Google · Signature · Intelligence artificielle ·
  Données du réseau (Cockpit, TF Buddy, Étude de faisabilité) · Clés d'intégration (admin) ;
  · **Équipe** : Contacts & notifications · Consultants (admin) · Outils de reprise (admin : corriger le partage,
  rattacher les fiches).
  Adresse `#/parametres/<rubrique>/<bloc>` (`route.ts`) ; les anciens onglets (`etapes`, `general`, `integrations`…) et
  leurs ancres restent lisibles (`rubriqueDe` : `#/parametres/integrations/publicites-meta` → Meta). `allerReglages(t,
  ancre)` accepte une rubrique ou un ancien onglet. Les textes « Paramètres → … » des écrans suivent les nouveaux noms.
  Un nouveau bloc va dans SA rubrique (`SettingsHub`, prop `rubrique`), jamais dans un fourre-tout.
- **Menu reconstruit, sous-menus** (client, 6 nov. 2026 : « les Conditions du contrat doivent être dans les Paramètres »,
  « Registre légal est aussi un paramètre », « élargir et reconstruire le menu Paramètres avec des sous-menus », « le Countdown
  est aussi un sous-menu des Paramètres ») : menu de 280 px (`.crm-param*`), familles DÉPLIABLES (un titre replie, choix du
  poste `atelierby.crm.paramReplies`, celle de la rubrique affichée reste ouverte), et sous la rubrique affichée ses
  SOUS-MENUS (`sous` de `ItemRubrique`, `.crm-param-sous`) : Parcours (Étapes, phases & qui fait quoi · Motifs d'arrêt &
  leads sans réponse) · Registre légal (Documents de la marque · DIP et contrat) · Référentiel implantation (Compte de
  résultat · Financement · Catalogue des postes · Prix au m² & fournisseurs — prop `partie` d'`Implantations`, ses onglets
  disparaissent) · Countdown (Countdowns des franchisés · Modèle par défaut). Le titre de la page dit « Famille › Rubrique ›
  Sous-menu ». Familles : Recrutement · **Légal & documents** (Conditions du contrat — `ConditionsContrat` rendu ICI —,
  Registre légal — `VueMarque integre` —, Modèles, Mise en page) · Développement · **Suivi franchisé** (Countdown —
  `VueCountdown integre`) · Connexions · Équipe. Page Paramètres à 1640 px (`LARGEUR_VUE`). Pastilles : documents à
  renouveler (Registre légal) et points en retard (Countdown) sur leur rubrique ET sur « Paramètres » en bas du rail.
  Adresses : `#/parametres/conditions-du-contrat`, `#/parametres/registre-legal[/dip-et-contrat]`,
  `#/parametres/countdown[/modele|/<id>]`, `#/parametres/referentiel-implantation[/financement|/catalogue|/references]` ; une
  clé interne tapée telle quelle est lue aussi (`lireRoute`). **Les anciens chemins y mènent** (liens envoyés, barre de
  commande, « Countdown › » des Franchisés et des Guides, `allerConditions` de Générer) : `#/contrats/conditions`,
  `#/registre-legal…`, `#/countdown/…` — un effet d'`App.tsx` passe la vue `marque` / `countdown` / contrats+conditions sur
  les Paramètres (l'adresse n'est pas écrite entre-temps : le retour du navigateur ne boucle pas). Contrats ne garde que le
  suivi, avec « Conditions du contrat ↗ » qui mène aux Paramètres.
- **Paramètre › sous-paramètre, un bloc par page** (client, 6 nov. 2026 : « réorganiser les paramètres, que ce soit
  lisible — paramètre, sous-paramètre ; audit complet de la logique et de la visibilité ») : toute rubrique qui portait
  plusieurs blocs a ses sous-menus (`sous` de `FAMILLES`) et la page n'en montre qu'UN, ouvert d'office, sans repli
  (`SettingsHub` prop `sous`, contexte `seul` de `Section`) — Parcours (Étapes, phases & qui fait quoi · Motifs d'arrêt ·
  Arrivée d'un lead) · Rendez-vous (Créneaux proposés · Lieux & responsables de site) · Page franchise (Offre, chiffres &
  équipe · Carrousel photos · Carrousel vidéos) · Mise en page (Documents · E-mails) · Meta (Formulaires de prospects ·
  Publicités) · Données du réseau (Cockpit · TF Buddy · Étude de faisabilité) · Contacts & notifications (Contacts ·
  Notifications). Le sous-menu est dans l'adresse (`#/parametres/meta/publicites` ; `sousDe`, `SOUS_PAR_ANCRE`,
  `sousCourant` d'App) et les anciennes ancres de blocs y mènent (`#/parametres/integrations/publicites-meta` → Meta ›
  Publicités, `…/motifs-et-leads-sans-reponse` → Parcours › Motifs d'arrêt). En-tête sur UNE ligne : « Rechercher un
  réglage » (résultats en liste déroulante, chemin « Famille › Rubrique › Sous-menu » lu dans `parametres.ts` —
  `cheminDe`, il ne peut plus mentir) et l'état de la configuration (« N à régler · N facultatifs », le détail au clic, la
  date de compilation dedans) ; « Régler › » et la recherche ouvrent le BON sous-menu (`allerReglages(rubrique, sous)`).
  Point bordeaux dans le menu sur une rubrique qui a un réglage indispensable manquant (`rubriquesARegler`,
  `SettingsGuide.tsx` — la même règle que l'état). Countdown dans les Paramètres : la liste des dossiers ne porte plus le
  « Modèle par défaut » (c'est son sous-menu) et le modèle s'affiche seul, pleine largeur ; « Dossiers · N en cours · N
  archivés ». Sous 1000 px : une liste déroulante des rubriques (par famille) et la ligne de ses sous-menus
  (`.crm-param-mob`) — le menu à colonnes prenait un écran entier au téléphone.
- Les écrans **renvoient** aux Paramètres au lieu d'en garder une copie :
  « ⚙ E-mail » (Messagerie), « ⚙ Google Agenda » (Rendez-vous), « ⚙ IA »
  (Documents) appellent `allerReglages('integrations')` dans `App.tsx`.
  L'intervalle d'actualisation de la Messagerie vit dans le bloc E-mail.
- Outils de reprise (« Corriger le partage », « Rattacher les fiches à leur
  emplacement ») : **admin seulement** — ce sont des outils, pas des réglages.
- WhatsApp n'existe pas chez SMSAPI : plus proposé nulle part.
- Une seule mesure d'inactivité textuelle : `bouge()` (`data.ts`, la plus
  récente des trois dates), lue par la vue Tableau (colonne « immobile ») et
  le filtre Dormants. La fiche ne l'affiche plus (client, oct. 2026 : « retire
  aussi le « 5 jours sans mouvement » de la fiche »), la liste des volets non
  plus (voir « Encore plus simple »). Le badge de fraîcheur garde sa propre règle (client).
- Parcours : deux tris seulement (Immobilité, Prochain rappel), chacun dans
  son sens naturel ; le filtre Lieu remplace l'ancien tri par lieu. « À
  traiter » n'a pas de tri : son ordre est celui des motifs.
- **Filtre Lieu = badges** (demande client, oct. 2026 — c'était une liste
  déroulante) : rectangles arrondis en GRILLE sous l'en-tête du Parcours, sur
  toute la largeur de la liste (`auto-fit, minmax(160px, 1fr)` : colonnes
  égales, badges alignés, nouvelles rangées quand les emplacements augmentent),
  compteur dans sa propre case ; « Tous les lieux » en premier, « Sans lieu » en
  dernier ; recliquer le lieu actif revient à « Tous les lieux ». Clé = `lieuDe`
  (l'emplacement rattaché d'abord), la même que la Carte des emplacements.

## La feuille du parcours (cases à cocher, dates, délai, grille du lieu)

- Demande client (oct. 2026, feuille manuscrite « LE SITE » : par étape ce
  qu'on coche — date, mail d'invitation, présent/annulé, résumé, documents
  remis, verrou « finances + capacité terrain », 30 j entre DIP et signature,
  droit d'entrée — plus une carte « Candidat X — Lieu souhaité » et une grille
  « LIEU X » candidats × étapes). Maquettes validées (variante A de la fiche) ;
  **les étapes encodées n'ont PAS été changées** (client : « ne pas changer les
  étapes, celles qui sont encodées restent »).
- **Cases d'une étape** = `crm_stages.jalons` (JSON `[{k, label, type,
  requis}]`, `crm_stage_jalons`, vingt au plus ; `k` stable, l'état s'y
  rattache). Types (`JALON_TYPES`, `data.ts`) : `case` (à la main, + un mot) ·
  `mail` (AUTO : e-mail tagué du nom de l'étape parti ; étape 1 :
  `premierMailAt`) · `rdv` (AUTO : rendez-vous dont le TITRE contient le nom de
  l'étape — le formulaire le titre « <étape> — <candidat> » ; étape
  d'immersion : la journée d'immersion) · `presence` (Présent / Annulé : la
  case ET le rendez-vous de l'agenda passent à terminé / annulé, SANS prévenir
  le candidat ; un rendez-vous déjà terminé/annulé la coche) · `resume` (une
  NOTE privée du fil, `type: 'resume'`, `subType` = clé de la case — imprimée,
  cherchable) · `remis` · `montant` (date + montant) · `formulaire` (AUTO :
  un questionnaire rempli) · `immersion` (AUTO : évaluations rendues). Toute
  case auto se coche aussi « ✓ Fait » à la main. **Requise** = « Valider
  l'étape » grisé, raison écrite (`bloqueFeuille`, `App.tsx`), indépendamment
  du drapeau « bloquante ».
- **Délai minimum** : `crm_stages.delai_min` + `delai_unite` (jours | mois),
  compté depuis la validation de l'étape `delai_depuis` (`delaiDepuis`, une
  étape ANTÉRIEURE ; NULL = la précédente) — en production le Bail s'intercale
  entre DIP et Signature, le mois légal part du DIP ; « Valider » grisé jusqu'au
  jour dit (`delaiEtape`, `data.ts` : un mois = même jour du mois suivant,
  jamais 30 jours). Début inconnu (dossier d'avant) : bloqué, la carte demande
  la date ; « ✎ Corriger la date de départ » (DIP remis en main propre un autre
  jour) écrit `stageDates[ref]`. Réglage : « 5. À cocher » → « Compté depuis la
  validation de ». Déplacer / supprimer une étape suit `delaiDepuis`.
- **Dates d'étape** : `crm_candidates.stage_dates` (JSON `{idx: date}`),
  posée à chaque validation (`advanceStage`) ; un dossier d'avant n'a que
  `stageChangedAt` (= date de l'étape qui précède la courante, `dateEtape`) —
  figée dans `stage_dates` à la validation suivante. Cases cochées à la main :
  `crm_candidates.jalons_etat` (`{idx: {k: {at, par, mot?, valeur?}}}`,
  `crm_cand_jalons`). Aller-retour `stageDates` / `jalons` (fiche) et
  `jalons` / `delaiMin` / `delaiUnite` (étape) : **clé absente = conservée**,
  objets JSON forcés (`crm_json_etapes`, `crm_json_objet`). Déplacer ou
  supprimer une étape réécrit leurs clés (`remapEtapes`, comme `docState`).
- **Reprise** `crm_jalons_feuille_2026_10()` (drapeau `jalons_feuille_2026_10`,
  appelée par `read_state` AVANT la lecture de la révision) : pose UNE fois les
  cases de la feuille sur les étapes reconnues à leur NOM (dossier reçu,
  analyse, questionnaire, découverte/visite, immersion, conjoint = le verrou
  REQUIS — à défaut l'étape avant le DIP —, DIP, signature = droit d'entrée +
  délai 1 mois, montage/financ, bail, formation) ; une étape qui a déjà des
  cases ou un délai n'est pas touchée.
- **Correctif** `crm_jalons_correctif_2026_10()` (drapeau, après la reprise),
  d'après les VRAIES étapes de production (1 Dossier reçu · 2 Premier contact ·
  3 Entretien découverte · 4 Prise de contact pour la date d'une journée
  d'immersion · 5 Immersion · 6 Analyse & validation · 7 DIP · 8 Bail ·
  9 Signature du contract · 10 Montage financier · 11 Formation · 12 Journée
  Test & Examen · 13 Soft Opening · 14 Ouverture) : « Checklist remplie / Il nous
  a rappelés » → Premier contact (le verrou reste seul sur Analyse &
  validation) ; Prise de contact… immersion = invitation + date, Immersion =
  résumé + retours ; délai de Signature depuis le DIP. N'agit que sur des cases
  restées EXACTEMENT celles de la reprise.
- **Fiche** (variante A) : badge « 📍 Lieu souhaité : … » à côté du nom ; date
  sous chaque point franchi du rail (`ParcoursLigne` prop `dates`) ; colonne
  de gauche (292 px) : carte **« À cocher — <étape consultée> »**
  (`CarteACocher`, `FicheCandidat.tsx`) — délai en tête (jauge, « dès le … »),
  puis chaque case (pastilles AUTO / REQUIS, date et auteur, ✕ pour décocher).
  Réglage : Paramètres → Étapes du parcours → l'étape → **« 5. À cocher »**
  (libellé, type, requise, ordre ; délai minimum).
- **Grille du lieu** : voir « Liste du Parcours » (colonne parcours 252).

## Fiche → résumé d'appel par l'IA (7 nov. 2026)

- Client : maquette 13 validée (« vous dictez après l'appel ; l'IA propose la note, les cases à cocher, le rappel et les
  champs de la fiche à remplir ; rien n'est écrit avant « Enregistrer » »). « 📞 Appel » → « Que s'est-il passé ? » →
  **« 🎙 Dicter le résumé de l'appel »** ouvre `ResumeAppel.tsx` (z-index 255, Échap = elle seule, confirmation s'il y a
  du texte) : à gauche l'issue (A répondu · En attente · Pas de réponse) et la dictée — reconnaissance vocale DU
  NAVIGATEUR (`SpeechRecognition` / `webkitSpeechRecognition`, `fr-BE` ; sans elle, on tape) —, à droite ce que l'IA
  propose, chaque ligne cochée d'office, corrigeable : la note du fil, les cases de l'étape (seulement celles qui se
  cochent à la main et ne le sont pas), le rappel (date et motif), les champs de la fiche et du dossier DIP.
- **Serveur, LECTURE SEULE** : `POST /appel/resume` (`lib/appel_ia.php`, `appel_resume`) — la clé et le modèle de
  Paramètres → IA (`ai_key`, `ai_model`), la date du jour de Bruxelles (« jeudi » → la date), puis `appel_relire` ne
  garde que le permis : cases de l'étape envoyées par l'écran, champs `APPEL_FICHE` (téléphone, code postal 4 chiffres,
  localité, adresse, naissance AAAA-MM-JJ, lieu de naissance, nationalité, situation matrimoniale, deuxième personne) et
  `APPEL_DOSSIER` (apport, associé, statut « en formation » / « constituée », dénomination, forme, fiduciaire,
  comptable), rappel dans le futur (2 ans au plus). Crédit Anthropic épuisé : dit en clair (« consignez l'appel sans
  résumé »). `ANTHROPIC_BASE` pour les essais (faux serveur).
- **« Enregistrer »** (`resumeAppel.enregistrer`, App) : UNE note « Appel — … » au fil (l'issue + le résumé, étiquettes
  « Appel, Résumé »), le rappel ouvert soldé et le nouveau posé, les cases cochées (`majJalon`, mot « appel »), la fiche
  (`lireNationalite` / `lireSituation` : un mot reconnu devient le code de la fiche ; `personne2.nom`, interrupteur
  allumé), le dossier (`retenirDocValeurs`) ; ce qui n'a pas pu s'écrire est dit. Sans proposition, la dictée part telle
  quelle en note. La consignation sans IA (« Enregistrer » du panneau) ne change pas.

## Fiche → case « Appels aux franchisés » (7 nov. 2026)

- Client : maquette 10 validée (« le candidat reçoit les coordonnées de franchisés à appeler ; après l'appel, le
  franchisé donne son avis en deux questions, et sa réponse coche la case de l'étape »). Nouveau type de case
  **`franchises`** (`JALON_TYPES`, `data.ts` et `index.php`) — AUTO : cochée à **2 appels confirmés** (`FV_REQUIS`) ;
  détail « 2 franchisés appelés · 1 très bon · 1 à creuser » (`casesPour`, lu dans `fvAppels` de `read_state` :
  `fv_resumes`, lecture seule). À poser dans Paramètres → Étapes → l'étape → « 5. À cocher » (pas posée d'office).
  Sur la case : « Franchisés à appeler › » / « Voir les avis › » → `AppelsFranchises.tsx` (z-index 255).
- **Franchisés proposés** = emplacements ouverts (Type « Ouvert » ou boutique du Cockpit reliée) dont l'exploitant est
  renseigné sur la fiche de l'emplacement, bloc Réseau : nom, e-mail et désormais **téléphone (mobile)**
  (`crm_reseau_contact.telephone`, `contactTel` de `PUT /reseau/valider` — clé absente = conservé) ; langue = celle du
  code postal de la boutique (Flandre → NL). « ＋ Un autre franchisé » = saisi à la main (nom, boutique, mobile,
  e-mail, FR | NL). Table `crm_fv_appels` (prospect = NOM, opp_id, nom, tel, email, lieu, lang, jeton 12 caractères,
  envoye_le, franchise_le + canal, relance_le, appel oui/non, avis bon · creuser · reserve, mot, repondu_le).
- **« Envoyer »** (`POST /validation/envoyer`, cases cochées : ceux pas encore envoyés d'office) : au candidat un e-mail
  (`msg_create`, sa langue FR/NL/EN, textes FIXES `fv_textes`) et/ou un SMS (mobile, accusé, copie de supervision) avec
  les noms, boutiques et numéros ; à chaque franchisé un SMS (sinon un e-mail) « {candidat} (projet à {lieu}) va vous
  appeler… 2 questions : {lien} » — `fv_prevenir_franchise` ; tout est tracé au fil (étiquette « Appels
  franchisés »). « Relancer » renvoie le lien ; « ✕ » retire un franchisé qui n'a pas répondu.
- **La page du lien** `GET|POST /api/v/<jeton>` (PUBLIQUE, avant l'authentification, `fv_page`, FR | NL) : 1. « Le
  candidat vous a-t-il appelé ? » Oui / Non, 2. « Votre impression » Très bon profil · À creuser · Réservé, un mot (vu
  seulement par l'équipe) ; GET ne change rien (antivirus de messagerie), POST enregistre (on peut répondre à nouveau),
  pose « Avis de <franchisé> (<boutique>) : … » au fil et fait avancer `state_seen`. CSP stricte, `noindex`.

## Qui fait quoi (consultant par étape)

- Demande client (oct. 2026) : « dans les étapes, quel consultant fait quoi ».
  Chaque étape porte **un ou plusieurs consultants** :
  `crm_stages.owner_ids` (JSON d'ids `crm_users`, nettoyé par
  `crm_stage_owner_ids` : entiers, uniques, dix au plus) — **par id, jamais par
  nom** : un renommage ne détache personne. Aller-retour `ownerIds` dans
  `read_state`/`write_state` ; **clé absente = conservée** (`$flagsBefore`,
  comme les autres réglages d'étape), `[]` = personne. Nouvelle étape :
  `ownerIds: []`.
- L'équipe vient de `GET /consultants` → `equipe` (`{id, name, active}` de
  chaque compte, désactivés compris, ni e-mail ni rôle — ouvert à tout compte
  connecté) ; `listEquipe()`, état `equipe` d'`App.tsx`, `quiEtape(i)`
  (« Pierre · Loïc », un compte désactivé resté sur l'étape est nommé
  « (inactif) »).
- Où : Paramètres → Étapes du parcours → engrenage → 1. L'étape → **« Qui s'en
  occupe »** (badges des comptes actifs, re-cliquer retire) ; bloc **« 👤 Qui
  fait quoi »** au-dessus de la liste (par consultant, ses étapes cliquables ;
  « Personne de désigné » en ambre) ; sur chaque carte d'étape, colonne FIXE
  de 170 px (`crm-etape-qui`, repliée parmi les pastilles sous 760 px) ; sur
  la fiche, sous le nom de l'étape affichée en haut à droite (prop `qui` de
  `FicheCandidat`, suit l'étape consultée sur le rail).

## Une seule liste de campagnes

- **`crm_campaigns`** (Paramètres → Paramètres généraux → « 🎯 Campagnes »,
  `CampaignsBlock`) est la SEULE liste : nom, type, plateforme, dates, coût,
  magasins (`crm_campaign_emplacements`). Les candidats s'y rattachent
  (`campaign_id`) ; l'Analyse en tire le coût par lead, le **total des coûts
  de recrutement** et la répartition du coût **par magasin** (parts égales,
  candidats comptés par `oppId`, à défaut par libellé).
- L'ancienne liste « 📣 Publicité » (réglage JSON `ad_campaigns` : nom,
  prestataire, montant, emplacements par LIBELLÉ) faisait saisir la même
  campagne deux fois, avec deux montants. Elle est reprise une fois pour
  toutes par `campaigns_absorb_ad()` (appelée par
  `ensure_crm_marketing_schema`) : montant → coût, prestataire → plateforme,
  libellés → magasins. Une campagne de **même nom** est complétée, jamais
  dupliquée (coût repris seulement s'il était à 0). Drapeau
  `ad_campaigns_merged` ; le réglage `ad_campaigns` reste en base en
  sauvegarde, mais n'est plus ni servi ni écrit par `/settings`.
- Le champ « Publicité » des coûts de recrutement reste : c'est la dépense
  **hors campagnes** (`costAds`).

## Formulaires Facebook / Instagram (Meta Lead Ads)

- Un formulaire de prospects rempli sur une publicité Meta devient une fiche
  par le **même chemin** qu'une demande de la page franchise :
  `fl_enregistrer_lead()` (`app/franchise/api/index.php`) — fiche CRM étape 1,
  compte espace candidat, langue, accusé de réception, notification équipe.
  `POST /lead` l'appelle aussi : ne pas recréer un second chemin.
- **Webhook dans l'API de la page franchise** : `GET /meta/leads` (vérification
  `hub.challenge` avec `meta_verify_token`), `POST /meta/leads` (signature
  `X-Hub-Signature-256` = HMAC du corps brut avec `meta_app_secret`, sinon 403 ;
  réponse immédiate puis traitement). Le webhook ne porte que `leadgen_id` :
  `fl_meta_traiter()` lit le lead par la Graph API (`meta_graph.php`, **v25.0**,
  jeton `meta_page_token`) puis le formulaire (`name`, `locale` → langue).
- **Une seule création par lead** : table `crm_fl_meta_leads` (clé = id du lead,
  verrou `recu/erreur → encours`), journal affiché dans le CRM. Statuts : `ok`
  (fiche créée) · `existant` (déjà suivi : une NOTE, pas une seconde fiche) ·
  `erreur` (raison en clair, retenté au rattrapage). Sans e-mail valide, pas de
  fiche : c'est dit dans le journal.
- Correspondance des champs : `email`, `full_name` / `first_name` + `last_name`,
  `phone_number`, `city`, `zip`… ; une question qui parle d'emplacement
  (`emplacement|localisation|commune|région…`) → emplacement souhaité ; TOUTES
  les autres réponses et les cases de consentement
  (`custom_disclaimer_responses`) partent en note sur la fiche.
- **Campagne** : par `crm_campaigns.meta_campaign_id`, sinon par nom, sinon
  créée (coût 0, à compléter dans « Campagnes » pour le coût par lead).
  `campaign_name` demande la permission `ads_management` : sans elle on relit
  le lead sans les champs publicitaires plutôt que de le perdre.
- **CRM** (Paramètres → Intégrations → « Formulaires Facebook / Instagram ») :
  ID et clé secrète de l'application, ID et jeton de la Page (secrets jamais
  renvoyés), adresse de rappel = `franchise_api_url` (que l'API franchise
  retient d'elle-même à chaque `/zones`) + `/meta/leads`, ou saisie à la main.
  « Connecter et tester » (`POST /meta/connect`) vérifie la Page et les
  formulaires, abonne la Page (`subscribed_apps`, `leadgen`) ET l'application à
  l'adresse de rappel (`/{app}/subscriptions`, jeton d'application).
- **Rattrapage** : `POST /meta/sync` (CRM) → `POST /meta/sync` de l'API
  franchise (en-tête `X-Sync-Token` = `cron_token`), qui relit les leads des N
  derniers jours de tous les formulaires (`filtering time_created`). Aussi dans
  `/cron/fetch`, au plus une fois par heure, sur 3 jours.
- **Jeton** : on colle le jeton de l'**utilisateur système** (ou un jeton de
  Page). « Connecter et tester » le passe à `debug_token` (même app ? permissions ?
  expiration ?) puis, s'il n'est pas de type PAGE, l'échange contre le jeton de
  la Page (`GET /{page}?fields=access_token`) et l'enregistre à sa place —
  `subscribed_apps` et `leadgen_forms` exigent un jeton de Page. Un jeton créé
  pour une autre app (« Graph API Explorer ») est refusé : sinon tout était vert
  et aucun webhook n'arrivait. L'abonnement de la Page est relu après coup.
  Un jeton d'utilisateur **court** (Explorateur de l'API Graph, 1-2 h) est
  d'abord **prolongé par le CRM** (`oauth/access_token`, `fb_exchange_token`,
  clé secrète de l'app) : le jeton de Page qu'on en tire n'expire alors pas.
  L'étape « Jeton de la Page » dit l'expiration du jeton réellement gardé.
- **Adresse de rappel figée** : l'API franchise ne propose son adresse que
  d'une requête https vers un NOM de domaine (jamais l'IP de la sonde) ; le CRM
  ne l'accepte que sur le même domaine que lui, et la **fige** dans
  `meta_callback_url` au premier « Connecter et tester » réussi. Le rattrapage
  n'utilise QUE cette valeur (il y envoie `cron_token`) : un en-tête Host forgé
  ne peut plus rien détourner. Bloc Meta, `/meta/connect`, `/meta/sync`,
  `/meta/journal` et les destinataires des leads : **ouverts à tout compte
  connecté** (décision client, oct. 2026 : « laisse tout ouvert »).
- **Jamais sans administrateur** : un CRM sans administrateur actif était
  verrouillé (seul un admin nomme un admin — cas d'une équipe d'un seul
  compte créé « consultant »). `crm_admin_si_aucun()` (appelée par
  `crm_current_user()` et au login) passe alors le compte connecté
  administrateur, en base, avec une entrée `role_auto_admin` au journal
  d'audit. Dès qu'un admin actif existe, rien ne change.
- **Emplacement** : une réponse explicite (« quel emplacement ? ») l'emporte
  TOUJOURS sur la ville du profil ; retenue seulement si elle désigne UN seul
  emplacement publié (nom, ville, début de nom en mot entier — « Ath » n'est
  pas « Athus ») → `zone` + `opp_id`. Le CP va dans `postal_code`. Source =
  « Facebook » / « Instagram » seul (le formulaire est dans la note).
- Les réponses Meta ne sont **pas** journalisées comme e-mail entrant (elles
  faisaient croire que le lead avait répondu) ; la langue du formulaire ne
  s'applique qu'à une fiche NOUVELLE. Lead sans e-mail → statut terminal
  `sans_email`, téléphone au journal, l'équipe prévenue une fois.
- **Dossier déjà suivi qui refait une demande** (Meta ou page franchise) : pas
  de second « Dossier reçu » (sauf compte portail tout juste ouvert : son mot de
  passe n'est que là), note + `last_activity_at` + `lead_at`, et l'équipe reçoit
  « Lead déjà suivi — étape x/y » (ou arrêté, avec date et motif).
- Mod_php en production : `POST /meta/leads` ferme la réponse à la main
  (Content-Length, Connection: close, tampons vidés) avant de traiter.
- **Campagne Facebook → emplacement** (demande client) : dans « 🎯 Campagnes »,
  chaque campagne porte son **ID campagne Facebook** (`meta_campaign_id`,
  chiffres seuls, unique parmi les campagnes actives — 409 sinon, avec
  « Reprendre ses leads ici » quand l'autre n'est que la campagne créée par un
  premier lead) et ses **magasins** (`crm_campaign_emplacements`). Un lead Meta
  trouve son emplacement dans cet ordre (`fl_meta_traiter`) : a. sa réponse à la
  question d'emplacement (parmi les magasins de la campagne, puis les
  emplacements publiés) — elle l'emporte toujours ; b. la campagne n'a qu'UN
  magasin libre → celui-là ; c. plusieurs → la ville du profil départage, entre
  eux seulement ; d. aucun magasin → la ville parmi les emplacements publiés ;
  e. sinon « En attente », avec une note qui le dit. Le choix venu de la
  campagne passe par `zoneForcee` (accepté même hors page franchise, jamais
  pour un emplacement archivé/attribué) ; une fiche déjà suivie n'est jamais
  déplacée. La pastille de la ligne dit où iront ses leads.
- Relier une campagne à son magasin **après coup** rattache ses leads restés
  « En attente » (`campaign_route_leads`), seulement quand la sauvegarde la fait
  passer à UN magasin, seulement les fiches arrivées d'elles-mêmes, et pas
  celles dont la demande nommait un autre lieu — elles sont nommées, pas
  oubliées. Note dans le fil, journal, `state_rev`.
- Sans `ads_management`, Meta ne rend pas la campagne du lead : la note de la
  fiche le dit (« emplacement non déduit de la campagne »).
- **Écran « Leads »** (barre du haut, après Parcours ; `Leads.tsx`, vue `leads`,
  barre de commande « Leads ») = l'exploitation des leads Meta ; Paramètres →
  Intégrations ne garde que la CONNEXION (champs, « Prévenir à chaque nouveau
  lead », « Connecter et tester ») et renvoie vers l'écran (« Voir les leads → »).
  · Le bouton d'en-tête **« ↻ Rafraîchir » (3 jours) a été RETIRÉ** (client,
  oct. 2026 : « retire le rafraîchir du haut » — un seul Rafraîchir, celui de
  « Récupérer tous mes leads chez Meta ») ; le cron fait le rattrapage horaire.
  La route `POST /meta/refresh` reste : le rattrapage horaire à la main
  (3 jours) ; TOUJOURS SILENCIEUX depuis le 7 nov. 2026 (avant : tant que la
  porte du cron était fermée, `meta_cron_ouvert()`) — les leads rattrapés vont
  dans ✦ Nouveaux, le premier e-mail part de l'envoi groupé, aperçu d'abord. Il ne touche pas `meta_cron_last/_result`.
  · **Formulaires à valider** (`GET /meta/forms`, réglage `meta_forms` =
  `{formId: {lang, oppId}}`) — section **repliée d'office** (client : « en
  drop list ») ; son en-tête dit « N à valider » ou « ✓ tous validés » : par formulaire Meta, la **langue** (FR/NL/EN,
  « Langue de Meta » par défaut) et l'**emplacement** ; suggestion d'après le
  nom du formulaire (ville en mot entier), jamais retenue avant « Valider ».
  Pastilles « à valider » / « ✓ validé » / « modifié » ; « Tout valider »
  n'enregistre pas un formulaire déclaré en anglais chez Meta resté sur
  « Langue de Meta ». Emplacement inactif refusé par le serveur
  (`metaFormsRefus`). Ordre de rattachement : réponse du candidat > formulaire >
  campagne > ville.
  · **Formulaire non validé = pas de candidat** (client, oct. 2026 : « si le
  formulaire de Meta n'est pas coché, ne pas l'introduire en tant que
  candidat ») : « validé » = une entrée dans `meta_forms` (même « Langue de
  Meta, aucun »). `fl_meta_traiter` (API franchise), APRÈS la lecture du lead
  et le contrôle RGPD, AVANT tout le reste : formulaire absent de
  `meta_forms` → statut **`attente`** au journal (`crm_fl_meta_leads`, réponses
  gardées + **`brut`** = le lead tel que lu, `form_name`, `form_locale`,
  `pub`) — pas de fiche, pas d'accusé, pas d'alerte « sans e-mail », pas de
  note sur une fiche déjà suivie. Tous les chemins y passent (webhook,
  rattrapage, « Récupérer », fichier, relecture). Lead sans n° de formulaire :
  traité comme avant (il ne pourrait jamais être validé). L'équipe (« Prévenir
  à chaque nouveau lead ») reçoit UN e-mail par formulaire, au premier lead
  qui l'attend (`fl_meta_alerte_formulaire`), jamais pendant un import
  silencieux — un formulaire laissé exprès sans validation (recrutement de
  vendeurs…) n'inonde pas la boîte. Valider le formulaire (« Valider » /
  « Tout valider ») → l'écran appelle `POST /meta/attente` (CRM) →
  `POST /meta/attente` (API franchise, `X-Sync-Token`) → **`fl_meta_attente`**
  : chaque lead en attente d'un formulaire désormais validé repasse par
  `fl_meta_traiter` avec `$fourni` = `brut` (sans relire Meta : marche aussi
  application bloquée ou lead de fichier), `via = 'validation'`, 40 par
  passage (`restants`) ; accusé + alerte pour un lead rempli il y a moins de
  3 jours une fois le rattrapage horaire démarré (`meta_cron_ouvert`),
  silencieux sinon ; `brut` vidé une fois traité (et par l'effacement RGPD).
  Le cron (`/cron/fetch`) reprend ce qui reste (`meta_attente_validee`).
  Écran : pastille « ⏸ N leads en attente » sur l'en-tête de la section,
  colonne fixe de 96 px « ⏸ N en attente » par formulaire, statut « en
  attente » et filtre « En attente — formulaire non validé » (affiché quand il
  n'est pas vide) au journal, ligne dépliée avec la raison et « Formulaires à
  valider ↑ », bilan après validation. `GET /meta/forms` rend `attente` par
  formulaire, ajoute ceux que Meta ne liste plus mais qui ont des leads en
  attente (« supprimé chez Meta »), et, **Meta muet** (application bloquée),
  se replie sur les formulaires connus par le journal et ceux déjà réglés
  (`avertissement`, en ambre) : sans ce repli, un lead en attente ne pourrait
  jamais devenir une fiche. Bilans : clé `enAttente` (rattrapage — comptée
  dans `restants`, sinon « Rafraîchir » bouclait —, fichier, relecture).
  · **Fiches nées AVANT la règle** : celles des formulaires « RECRUTEMENT
  B2B HALLE » (FR + NL, 13 en production) ont été arrêtées UNE fois, sans
  e-mail (client, 27 oct. 2026 : « oui ») — `crm_arret_b2b_halle_2026_10()`
  (drapeau `arret_b2b_halle_2026_10`, appelée par `read_state` ET par le
  contrôle « inchangé » de `GET /state`, sinon un onglet ouvert l'attendait),
  motif `ARRET_B2B_HALLE_MOTIF`, auteur « Arrêt groupé », note « Arrêt
  parcours » au fil, `state_rev` avancé sous le verrou de `write_state`.
  Laissées ouvertes (comptées) : formulaire validé entre-temps, fiche arrivée
  aussi par la page franchise ou un autre formulaire Meta VALIDÉ, fiche
  avancée au-delà de l'étape 1, candidat retenu. Bilan sans nom dans
  `arret_b2b_halle_2026_10_bilan` (diagnostic des données). Réouvrables
  depuis la fiche.
  · **Derniers leads reçus** (`GET /meta/journal`, 200, plus récents d'abord,
  avec la fiche trouvée par e-mail : nom, emplacement, close) ; filtres Tous ·
  **À rattacher** · À rappeler (sans e-mail) · Erreurs. **Présenté comme le
  tableau monday.com du client** (capture, oct. 2026) : un groupe par
  CAMPAGNE (à défaut « Formulaire « … » », sinon « Sans campagne »), en-tête
  de colonnes, puis des colonnes FIXES (`COL`) Rempli le · Nom complet
  (plateforme et formulaire en petit) · **Téléphone · Mail · CP · Localité**
  (province en petit dessous, 150 px) · Emplacement · Statut. Coordonnées = le
  journal (ce que Meta a donné), sinon la fiche ; CP = la fiche, sinon la
  réponse « Code postal » (`cpDesReponses`) ; localité/province : voir
  « Localité et province ». L'export CSV a les colonnes Localité et Province.
  La raison d'un « sans e-mail » / d'une erreur est dans la ligne DÉPLIÉE (elle
  noyait le tableau). Les pierres tombales RGPD (`efface`) ne s'affichent pas.
  Sous 900 px : en-tête masqué, colonnes repliées sous le nom.
  · **Transformer un lead en candidat** (demandes client : « mapper les leads
  avec leurs données vers un emplacement pour commencer le process » puis
  « récupérer mail, téléphone, emplacement — utiliser le formulaire de nouveau
  candidat déjà en place ») : un clic DÉPLIE la ligne — à gauche ses réponses
  (notes « Formulaire Facebook / Instagram » de la fiche), à droite ce que porte
  la fiche (📍 emplacement, e-mail, téléphone, CP, manques en ambre) et
  **« Compléter la fiche → »**, qui ouvre **`AddCandidateModal`** (le
  formulaire « Nouveau candidat », PAS un second formulaire) prérempli
  (`ouvrirFormulaireLead`, `App.tsx`). Avec une fiche il la **complète**
  (`completerLead` : renommage serveur si le nom change, `zone` + `oppId`
  ensemble, note privée facultative — seule la note compte comme mouvement ; il
  ne touche pas `lastActivityAt` sinon : le lead reste « Nouveau » jusqu'à
  l'appel), jamais une seconde fiche ; puis la fiche s'ouvre. Lead
  `sans_email` (pas de fiche) : **« Créer le candidat → »**, même formulaire,
  l'e-mail se demande au téléphone ; la création refuse une adresse déjà
  suivie, met les réponses Meta en note, puis `POST /meta/journal/lier`
  (e-mail + statut `sans_email` → `ok`) : le lead quitte « À rappeler ». Une
  adresse corrigée passe aussi par `/meta/journal/lier` (la ligne garde sa fiche).
  · Le formulaire relit le lead chez Meta (`GET /meta/lead?id=`, refusé pour un
  lead `efface`) : TOUTES ses réponses (panneau « Ses réponses au
  formulaire ») et ses coordonnées par **`meta_lead_coord()`**
  (`meta_graph.php`, deux copies) — la MÊME lecture que l'arrivée du lead
  (`fl_meta_traiter`) : champs standard, puis question personnalisée qui en
  parle ET en a la forme (« Votre adresse mail », « Numéro de GSM », « Code
  postal ») — un formulaire qui posait sa propre question e-mail donnait un
  lead « sans e-mail ». Les valeurs Meta ne remplissent que les champs VIDES
  (« ↙ repris du formulaire Facebook »). « À rattacher » = fiche OUVERTE sans
  `oppId` ; ce filtre s'ouvre d'office quand il n'est pas vide. Suggestions
  d'emplacement (« Nommé dans ses réponses », `suggererLieux`) : ville en mot
  entier, d'abord ce que la personne a écrit, l'en-tête (formulaire, magasins
  de la campagne) seulement à défaut ; jamais présélectionnées.
  · **E-mail et réponses de CHAQUE lead** (demande client : « récupérer le
  mail et les réponses aux questions pour chaque lead ») : `fl_meta_traiter`
  garde TOUTES les réponses au journal (`crm_fl_meta_leads.reponses`, JSON
  `[{label, valeur}]`, `meta_lead_reponses()` dans `meta_graph.php`,
  coordonnées et cases de consentement comprises), fiche ou pas. La ligne
  dépliée les montre en grille (la note d'arrivée de la fiche en dessous,
  repliée). `reponses IS NULL` = lead arrivé avant : bandeau « N leads arrivés
  avant… » + **« ↻ Récupérer e-mails et réponses »** → `POST /meta/relire`
  (CRM) → `POST /meta/relire` (API franchise, `X-Sync-Token`) →
  `fl_meta_relire()` : relit chez Meta 40 leads par passage (l'écran enchaîne
  tant que ça avance) ; un `sans_email` dont l'adresse est retrouvée
  (`meta_lead_coord`) repasse par `fl_meta_traiter` (via `relecture`,
  **silencieux** sauf case « Envoyer l'accusé ») ; les autres ne gardent que
  leurs réponses (et le téléphone manquant) — aucune fiche ne bouge. On relit
  AVANT de retraiter : un lead illisible chez Meta garde son statut (sinon
  « erreur », repris avec accusé) et reçoit `reponses = '[]'` pour sortir de la
  file. Effacement RGPD : `reponses` vidé avec le reste.
  · **Retrouver l'e-mail coûte que coûte** (client : « je dois absolument
  récupérer les mails dans les formulaires ») : `meta_lead_coord` cherche
  l'adresse dans le champ standard, puis une question qui parle d'e-mail,
  puis N'IMPORTE QUELLE réponse qui en est une (« Comment vous joindre ? ») ;
  `meta_email_propre()` répare ce qui ne change pas l'adresse (espaces,
  majuscules, `mailto:`, point final, virgule après l'arobase, adresse dans
  une phrase ; accents permis avant l'arobase). Sinon `emailBrut` = ce que la
  personne a tapé : dit au journal (« Adresse donnée mais illisible : « … » »)
  et posé dans le formulaire « Créer le candidat », en rouge, à corriger.
  **`META_LECTEUR_V`** (`meta_graph.php`) : version de cette lecture, à
  AUGMENTER quand elle apprend quelque chose ; colonne
  `crm_fl_meta_leads.lecteur_v`. Un `sans_email` lu par une version plus ancienne
  est « à relire » (`fl_meta_a_relire` / `meta_a_relire`, même règle des deux
  côtés) : bandeau de l'écran Leads ET un passage silencieux par heure dans
  `/cron/fetch` (`meta_relire_last`) — une adresse retrouvée devient une
  fiche sans qu'on clique. Le CRM crée lui-même les colonnes `reponses` /
  `lecteur_v` (`meta_journal_colonnes`) : sans elles le compteur restait à 0 et
  la relecture qui les crée ne partait jamais.
  · **Onglet « Réponses & tri »** (client, oct. 2026 : « un tableau avec tous
  les leads et les réponses aux questions du form, pour les classer en
  prospect formule 3 ou à recontacter » — maquette A retenue parmi quatre :
  tableau complet, piles, matrice, tri à valider) : `ReponsesTri.tsx`, onglets
  « Leads reçus · Réponses & tri » en tête de l'écran Leads. Les formulaires
  franchise (FR comme NL) posent les TROIS mêmes questions ; `GET
  /leads/reponses` (`leads_reponses()`, `lead_reponses_norm()`) les ramène à des
  codes par adresse — démarche `bientot·echanger·reflexion·rien`, investir
  `pret·cond·tard·non`, motivation `creer·local·concept·decouvrir` (la plus
  récente l'emporte, question par question ; un formulaire de recrutement ne
  donne rien) — plus les réponses du questionnaire du CRM qui comptent pour la
  formule (fonds propres, propriétaire, échéance, activité principale ; champs
  reconnus à leur libellé). Une ligne par fiche (ouvertes ; « Avec les dossiers
  arrêtés »), colonnes FIXES : case · nom (clic = fiche) · lieu · étape · arrivé ·
  démarche · prêt à investir · motivation · fonds · proprio · **tri proposé** ·
  formule (posée = pleine, suggérée = pointillés « F3? ») · statut. **Tri
  proposé = `triDe`, DÉDUIT, jamais saisi** : à qualifier (aucune réponse) →
  formule 3 probable (veut échanger / démarre mais « pas tout de suite » /
  « non », ou 0–10 k€ sans être propriétaire) → à appeler (questionnaire rempli,
  ou motivé, prêt / oui sous conditions, pas seulement « découvrir ») → à
  recontacter (en réflexion) → newsletter (pas de projet, « découvrir », non).
  Formule suggérée (`formuleSuggeree`) : ≥ 40 k€ → 1 · 10–40 k€ ou propriétaire →
  2 · 0–10 k€ → 3 — jamais de montant de formule à l'écran. Puces par tri avec
  compteurs, lieu, recherche, clic sur une réponse = filtre (puce « Démarche :
  … ✕ »), clic sur un titre = tri, « ? » = la règle, export CSV de la liste
  affichée. Gestes de groupe = ceux qui EXISTENT : formule 1·2·3
  (`poserFormule`, la même que la fiche, note « Formule » au fil) · « À
  recontacter » + rappel dans 3 mois et « Newsletter » (`garderGroupe` = « Le
  garder autrement » en groupe : statut, note « Requalification », rappel) ·
  « ✉ Écrire aux N » (`EcrireGroupe`). Rien n'est posé sans clic.
  · **« ⬇ Exporter (N) »** : la liste AFFICHÉE (filtre compris) en CSV pour
  Excel (`;`, BOM UTF-8) — dates, plateforme, formulaire, campagne, nom,
  e-mail, téléphone, statut, fiche, emplacement, puis une colonne par
  question. Numéros écrits `="…"` (Excel mangeait le 0 et le +) ; une valeur
  commençant par `= + - @` est neutralisée par une apostrophe (réponses venues
  de l'extérieur : pas de formule exécutée).
  · **« 🔍 Pourquoi des e-mails manquent ? »** (client : « pourquoi je ne sais
  pas récupérer les mails ») : `GET /meta/diagnostic` (`meta_diagnostic()`,
  LECTURE SEULE) interroge Meta avec les vrais réglages et répond en clair —
  le jeton (valide ? `leads_retrieval` ?, `debug_token`) ; les formulaires
  (`leadgen_forms` avec `questions{key,label,type}` : lesquels ne posent PAS
  de question e-mail — Meta n'a alors aucune adresse, aucune application ne
  peut la récupérer ; un formulaire publié ne se modifie pas : le dupliquer) ;
  puis les 8 derniers leads `sans_email` et 4 en `erreur`, relus un par un
  (champs réellement rendus, adresse devenue lisible, adresse mal tapée,
  formulaire sans e-mail…). `meta_cause_erreur()` traduit les erreurs de Meta :
  accès aux prospects (Business Suite → Paramètres de l'entreprise →
  Intégrations → Accès aux prospects ; un outil comme monday.com seul autorisé
  bloque les autres), jeton expiré (190), permission (10/200), lead disparu
  (100, > 90 jours), limite d'appels.
  · **« Récupérer tous mes leads chez Meta »** (client : « je veux récupérer
  la totalité de mes leads et toutes les données du formulaire via Meta » —
  PAS monday.com, essayé puis retiré à sa demande) : section **repliée
  d'office** au-dessus du tableau (client : « en drop list, avec seulement un
  bouton Rafraîchir sur la ligne de titre ») — la ligne de titre porte la
  pastille du dernier passage (« N nouveaux » / « ✓ rien de nouveau » /
  « échec ») et **« ↻ Rafraîchir »** ; la section **s'ouvre d'elle-même** quand
  un passage rapporte du nouveau (fiches, déjà suivis, sans e-mail, erreurs)
  ou qu'il en reste à traiter, et reste fermée sur « rien de nouveau ». Dedans :
  l'explication, la case « Envoyer l'accusé… », le bilan, les leads de plus de
  90 jours. Ce « ↻ Rafraîchir » = `metaSync(90)` sur TOUS
  les formulaires (actifs et archivés), passages enchaînés tant qu'il reste
  des leads (`restants`, 150 fiches par passage), puis « Récupérer e-mails et
  réponses » pour les leads déjà là. **Silencieux par défaut** (case
  « Envoyer l'accusé et prévenir l'équipe » décochée) — fiches créées sans
  AUCUN e-mail ni compte espace candidat, datées du jour où le formulaire a
  été rempli (`created_time` → `created_at`/`lead_at`), note « Importé depuis
  Facebook le … ». Le direct (webhook) garde accusé + alerte équipe.
  · **Meta ne rend que ≈ 90 jours** de leads par son API (et ses
  téléchargements) : au-delà, seul un FICHIER téléchargé chez Meta à l'époque
  les contient. « Leads de plus de 90 jours » : dépôt du fichier
  (`lireFichierLeads`, `api.ts` : UTF-16 à tabulations du Gestionnaire de
  publicités, ou UTF-8 à virgules/points-virgules ; colonne `id` exigée,
  sinon refus) → `POST /meta/fichier` (CRM, lots de 100) → `POST /meta/fichier`
  (API franchise, `X-Sync-Token`) → `fl_meta_fichier()` → **`fl_meta_traiter`
  avec `$fourni`** (le lead du fichier remis dans la forme de la Graph API :
  `field_data`, `form_id`, `platform`, `campaign_*`) — même lecture, même
  emplacement, même fiche, même journal (`via = 'fichier'`). Préfixes de Meta
  retirés (`l:` n°, `p:+32…` téléphone). Un n° de lead déjà reçu → `deja`.
  · **RGPD** : un import SILENCIEUX (historique, fichier) ne recrée pas une
  personne effacée — `fl_efface()` lit l'empreinte sha256 de l'adresse dans
  `crm_erased` (écrite par l'effacement) ; la ligne devient `efface`. Un lead
  qu'elle envoie elle-même en direct reste une nouvelle demande.
- **Page de confidentialité** : `app/franchise/web/public/confidentialite/`
  (FR/NL/EN, https://franchise.atelierby.be/confidentialite/, suppression :
  `#suppression` — URLs déclarées chez Meta, ne pas renommer). Hébergeur
  OVHcloud ; conservation 3 ans après le dernier contact (validé) ; newsletter
  seulement avec l'accord du candidat noté dans le fil (règle d'équipe).
  Reste au client : dénomination légale, adresse, n° BCE (`#responsable`).
- **Oct. 2026 : « (200) API access blocked »** — Meta a bloqué l'APPLICATION
  (le diagnostic des données, `tools/diag-meta.php`, GET seulement, montre que
  même le jeton d'application et `debug_token` sont refusés : ni le jeton de
  Page ni les permissions ne sont en cause). Le déblocage se fait chez Meta
  (developers.facebook.com → l'app → bandeau / Alertes). En attendant, l'import
  par fichier (« Leads de plus de 90 jours ») marche : avec `$fourni`,
  `fl_meta_traiter` ne lit rien chez Meta (nom du formulaire repris du
  fichier) ; le message de `meta_cause_erreur` le dit.
- **Sonde Meta** (client : « mettre une sonde pour la raison ») :
  `meta_sonde()` (`app/crm/api/index.php`) vérifie en **GET seulement** chaque
  maillon — clé de l'application (`oauth/access_token` client_credentials ;
  le jeton rendu n'est jamais gardé), l'application, `debug_token` du jeton de
  Page, la Page, `leadgen_forms` — et garde tout ce que Meta répond (code,
  sous-code, `error_user_*`, `fbtrace_id` pour le support, en-têtes
  `x-app-usage`/`x-business-use-case-usage`/`www-authenticate`). Verdict
  (`ok` · `bloquee` · `secret` · `jeton` · `permission` · `limite` · `reseau` ·
  `erreur`), cause, conseil (lien direct vers le tableau de bord de l'app).
  `meta_sonde_passer()` : réglage `meta_sonde` (+ `depuis`, qui ne bouge pas
  tant que l'état dure) et `meta_sonde_hist` (30 derniers changements) ;
  **e-mail à l'équipe (« Prévenir à chaque nouveau lead ») seulement quand
  l'état CHANGE** (premier passage OK : rien). Passages : `/cron/fetch` au plus
  une fois par heure, `GET /meta/sonde` (nouveau passage si > 15 min), `POST`
  = tout de suite. Écran Leads : `SondeMeta.tsx` — bandeau rouge (verdict,
  depuis, mot pour mot, que faire, « ↻ Sonder maintenant », « Ouvrir
  l'application chez Meta ↗ », détail par maillon en colonnes fixes,
  historique), une ligne verte quand tout répond. Meta ne donne PAS le motif
  d'un « API access blocked » par l'API : la sonde le dit et renvoie au
  bandeau de son tableau de bord. Le diagnostic des données affiche aussi le
  dernier passage du cron et l'état de la sonde. Tests : faux Graph avec
  `bloque.flag`.
- `meta_graph.php` existe en **deux copies identiques** (CRM `lib/` et API
  franchise) : `tools/check-traduction.sh` le vérifie. Tests locaux : variable
  d'environnement `META_GRAPH_BASE` vers un faux serveur Graph.

## Connexion Meta commune (table `erp_cles`, lignes `meta_*`)

- Client, oct. 2026 : « copier les connexions Meta du CRM vers Social & Ads (ou les mettre dans une table
  spécifique de la base) » ; choix : **table commune**, la **MÊME application Meta**, les webhooks **relayés** ;
  7 nov. 2026 : la table commune est `erp_cles` (voir « Clés : erp_cles »). Les réglages du bloc Meta SONT les
  lignes communes (`meta_app_id`, `meta_app_secret`*, `meta_page_id`, `meta_page_token`*, `meta_verify_token`*,
  `meta_callback_url`) ; « Connecter et tester » y garde le **jeton de l'utilisateur système**
  (`meta_system_token`*, son type et son expiration — prolongé s'il le fallait) AVANT de l'échanger contre le
  jeton de la Page : Social en a besoin (Pages des boutiques, comptes publicitaires). `meta_connexion_put/_get`
  (`index.php`) écrivent et lisent ces lignes (`meta_cle_erp` : `webhook_url` → `meta_callback_url`, sinon
  `meta_<clé>`) ; `meta_connexion_publier` ne pose plus que `meta_graph_version`. (* secret.) L'ancienne table
  `crm_meta_connexion` a été reprise une fois (`cles_migrer`) puis attend son retrait (C11).
- **Relais (C9)** : une application Meta n'a qu'UNE adresse de rappel pour les Pages — celle de l'API
  franchise (`POST /meta/leads`). Les leads d'un formulaire **validé** par le CRM (`meta_forms`) y sont traités ;
  ceux d'un autre formulaire et tout autre champ que `leadgen` sont relayés à `meta_relais_social`
  (`fl_meta_relayer`, corps et signature de Meta TELS QUELS) — **le CRM ne lit plus la table des formulaires de
  Social** : Social RÉPOND quels formulaires sont les siens (`formulaires`), retenus dans
  `crm_settings.meta_forms_social` (`fl_forms_social_retenir`, 500 au plus) ; ses leads-là ne sont pas traités,
  les autres attendent leur validation (statut « attente », comme avant). Le rattrapage horaire demande d'abord
  la liste à Social (`fl_forms_social_sync` → `GET …/social/integration/formulaires`, jeton de service, une fois
  par heure au plus) et saute ses formulaires. Adresse publique muette (même serveur) : repli par 127.0.0.1.
  Résultat dans `meta_relais_dernier` (signature refusée = la clé secrète gardée par Social diffère).
- Écran : Paramètres → Connexions → Meta, une ligne d'état sous les champs (`metaPartage` de `/settings`) :
  « ✓ Connexion commune (Marketing, Pilotage) — jeton de l'utilisateur système (expire / n'expire pas) » ou
  « ⚠ Les autres portails ne peuvent pas encore s'en servir : collez le jeton… », puis le dernier relais.
- Côté Social (dépôt `marketing`, `api/social`) : `Meta::config()` prend sa propre clé (`erp_cles`,
  `mar.social.*`, chiffrée), et la clé commune quand la sienne est VIDE (`socMetaConnexion` : lignes `meta_*`
  de portail `commun`) ; `socMetaRelaisInscrire()` écrit `meta_relais_social` ; son webhook répond
  `formulaires` ; « ↺ Reprendre la connexion du CRM » vide ses clés. Côté Cockpit (MétaDonnée, `mdMetaCrm`) :
  les mêmes lignes communes, jamais écrites.
- **Une seule application Meta : celle de Social** (client, 7 nov. 2026 : « garde une seule application Meta, celle de
  Social » — en production le CRM avait la sienne, 2028736351303891, bloquée par Meta ; Social la sienne, 2319340498885802,
  jeton système valide qui n'expire pas). **Social publie** son application dans les lignes communes (`socMetaPartager`,
  `api/social/src/meta.php` : identifiant — le sien, sinon celui que Meta donne pour son jeton —, clé secrète et jeton de
  l'utilisateur système, déchiffrés chez lui ; RIEN n'est publié sans la preuve de Meta, `debug_token` : jeton valide et
  de CETTE application). Une fois au premier passage (`socMetaPartagerUneFois`, drapeau `meta_partage_2026_11` du module,
  nouvel essai une heure plus tard si Meta refuse), à nouveau quand Social enregistre un nouveau jeton alors que la
  connexion commune est la sienne, et à la demande (`POST /parametres/cles/partager`). L'ancienne connexion commune (une
  AUTRE application : identifiant, clé secrète, jetons de Page et système, `vers`) est gardée dans `erp_cles`
  **`meta_avant_social`** (secret, ajouté à `CLES_NOMS`) ; le jeton de Page de l'ancienne est retiré, la Page gardée.
  Social garde aussi sa propre copie chiffrée (ses champs priment chez lui).
  · **Le CRM termine** par « Connecter et tester » = **`meta_connecter()`** (`index.php`, aussi appelée par
  `tools/meta-connecter.php`) : jeton à vérifier = celui de la Page, sinon — vide, invalide ou d'une autre application —
  celui de l'utilisateur système commun, échangé contre le jeton de la Page ; l'abonnement de l'application à l'adresse de
  rappel GARDE ses autres champs « page » (`GET {app}/subscriptions` puis union avec `leadgen`). Réussie, elle note
  `crm_settings.meta_connecte_app`. **`meta_a_reconnecter()`** : l'application commune n'est pas celle de la dernière
  connexion réussie (sans trace : `meta_avant_social.vers` = l'application commune) → ligne ambre « ⚠ Application Meta
  changée (celle de Social) : « Connecter et tester »… » dans le bloc Meta (`metaPartage.aReconnecter`, `appSource`).
  « ↩ Revenir à l'application précédente » remet l'ancienne (jeton système compris s'il a été gardé) et demande de
  reconnecter.
  · Workflow **« Meta — connecter l'application commune »** (`meta-connecter.yml`, Run workflow : `etat` = lecture seule —
  application commune et qui l'a écrite, à quelle application appartiennent les jetons, abonnements de l'application —,
  `connecter` = `meta_connecter()`) ; aucun secret affiché.
  · La Page de recrutement (`meta_page_id`) doit être parmi les ressources de l'utilisateur système de Social, et
  l'application de Social avoir l'accès aux prospects : sinon « Connecter et tester » le dit (étape « Jeton de la Page »).
  Une fois connectée, l'API franchise reçoit les webhooks de l'application de Social (signature = sa clé secrète) et relaie
  à Social ce qui le concerne.
  · Les **Publicités Meta** du CRM (Assistant expansion) utilisent la même application (voir « Assistant expansion et
  Publicités Meta ») : une seule application Meta pour tout l'ERP.

## Rail → sélecteur des portails du siège (12 déc. 2026)

- Sam : « sors le module Formation en portail à part » (il reste dans le dépôt consultant_BO, avec son propre front-end
  `/formation/`), « on a donc Marketing · Recrutement · Formation · Pilotage », « une drop list stylée design avec les 4
  portails », puis « un portail spécifique pour les Agents AI ». Le même sélecteur en tête des rails du CRM, du Cockpit et
  de Formation (registre : `docs/PORTAILS.md` de consultant_BO).
- CRM : `Portails.tsx` sous le logo du rail (`.crm-nav-portails`, masqué sous 1000 px), menu en portail dans `<body>`
  (position fixe sous le bouton : le rail défile), clavier ↑ ↓ / Échap (qui ne ferme que lui), styles `.portails*` de
  `styles.css` = ceux de `portails.css` du Cockpit. Adresses : `portails` de `GET /settings` = `crm_portails_de()`
  (`index.php`) — Pilotage = `nl_cockpit_base()` sans `/api/cockpit`, Formation et Agents IA = l'origine https du Cockpit
  + `/formation/` / `/trooper/` (`tro_url` d'erp_cles d'abord, ajoutée à `CLES_PARTAGEES`, trois copies de `cles.php`),
  Marketing = `mar_api_url` sans `/api`. Une adresse illisible ou pas en https = le portail grisé (« Adresse inconnue »).

## Connexion commune des consultants : téléphone, SMS, matrice des accès (12 déc. 2026)

- Sam : « un log in général pour tous les consultants, avec une matrice de quel consultant a accès à quel portail ; l'accès
  sera le numéro de téléphone et on envoie un SMS de connexion » ; maquettes validées (« Coder les maquettes »), « Siège
  seulement », Commercial = sa propre colonne. Spec et plan : `consultant_BO/docs/superpowers/specs|plans/2026-12-12-connexion-commune*`.
- **Le service est dans le cockpit** (`shared/src/connexion.php`) : page `/connexion/` (numéro → SMS avec code à 6 chiffres
  et lien, 15 min → « Bonjour <prénom>, où allez-vous ? », les seuls portails permis), matrice `/connexion/comptes/`
  (six colonnes : Marketing · Recrutement · Formation · Pilotage · Agents IA · Commercial, Administrateur), session `erp_s`
  de 24 h. Tables `erp_` communes : `erp_comptes`, `erp_connexion_codes`, `erp_sessions`, `erp_tickets`,
  `erp_connexion_essais`, `erp_connexion_reglages` (`telephone_seule`).
- **`lib/erp_connexion.php`** = COPIE IDENTIQUE de `consultant_BO/shared/src/erp_connexion.php` (`tools/check-traduction.sh`
  compare quand `../consultant_bo` est là ; `CONSULTANT_BO=` sinon). Ne pas la modifier ici seule.
- **CRM** : `POST /v1/integration/recrutement/sms-connexion` (jeton de service, avant l'authentification) — le SMS de
  connexion part par SMSAPI d'ici (texte commençant par « L'Atelier By : votre code de connexion », sans copie de
  supervision). `GET /connexion-commune` (publique) → l'adresse de la page du cockpit (https seulement), « Se connecter avec
  mon téléphone » de `LoginGate.tsx` (l'e-mail devient secondaire). Le cockpit revient par `acces/aller?vers=recrutement`
  avec `?erp_ticket=` (une minute, un usage), échangé au chargement (`echangerTicket`, `App.tsx`) par `POST /erp/ticket` :
  compte `crm_users` relié par `erp_compte_id` (colonne ajoutée) ; un compte du CRM qui porte l'e-mail de la matrice n'est
  JAMAIS relié d'office (relecture : un administrateur du cockpit prendrait n'importe quel compte, admin compris) — 409
  `lier`, l'écran de connexion demande UNE fois le mot de passe de ce compte (`/login` confirme la liaison en attente,
  10 min, même quand la connexion par e-mail est retirée) ; sinon un compte créé consultant ; le rôle d'un compte existant ne
  change pas. Session PHP + `crm_erp` / `crm_erp_expire` / `crm_erp_session` : `crm_erp_session_valide()` (dans
  `crm_current_user`) la fait tomber à la fin des 24 h, si la session d'origine du cockpit est fermée (« Déconnecter
  partout », numéro changé), si le compte est désactivé ou perd « Recrutement ». La route des SMS n'accepte que le texte
  EXACT du SMS de connexion (expression régulière). `telephone_seule` = 1 : `/login` et `/password/reset`
  refusés (403), une session ouverte par mot de passe tombe. `/settings` → `portails` filtrés par la matrice ; 6e portail
  `commercial` (`/commercial/` du cockpit).
- **Sans clic depuis le cockpit** (18/12/2026, Sam : « sauter d'un portail à l'autre sans jamais me reloguer ») : le cookie
  `erp_s` vaut pour atelierby.be et ses sous-domaines (crm compris) ; `GET /session` sans session du CRM le lit
  (`erpc_session`) et, si le compte a « Recrutement », ouvre la session par `crm_ouvrir_depuis_erp` (la règle de
  `POST /erp/ticket`, qui l'appelle aussi : 403 portail · 409 lier · 403 compte inactif). Un compte à relier rend
  `lier` (e-mail) et l'écran demande le mot de passe une fois. `POST /logout` ferme aussi `erp_s` (`erpc_sortir`) : sinon
  `/session` rouvrirait aussitôt.

## Recrutement → Commerciaux : postes reliés à un formulaire Meta (18 nov. 2026)

- Client : « adapter le CRM pour le recrutement des consultants commerciaux : poste lié à un forms Meta — un commercial
  FR / NL qui développe les B2B et les bureaux, qui les engage sur le site web ; créer la feuille de mission, la
  rémunération (fixe, %, mixte, CA apporté, pendant xx temps), type de contrat (B2B, flexi…) ; recrutement simple et
  lean mais avec étapes, mail, contact tél, entrevues, contrat ; plusieurs commerciaux, un par secteur » ; maquette
  `docs/maquettes/consultants-commerciaux/` validée (« ok code la maquette »). **Le CRM ne fait que le RECRUTEMENT** :
  le suivi de son travail (sociétés visitées, vouchers, catalogues — imprimés par la marque) se fait dans le Cockpit et
  dans son application, pas ici. « Commerciaux » (pas « Consultants » : ce mot désigne les comptes de l'équipe).
- **Rail RECRUTEMENT → « Commerciaux »** (après Leads ; vue `commerciaux`, `#/commerciaux[/<id candidature>]`, état
  `rcSel` d'App ; barre de commande « Commerciaux » ; pastille = candidatures à l'étape « Reçu », `GET /commerciaux/compte`
  au chargement, `onCompte`). `VueCommerciaux.tsx` : les **postes** en cartes (titre, secteur, langues, statut Ouvert ·
  Pourvu · Fermé, compteurs, formulaires Meta reliés — sinon « Relier › » vers Leads ; un clic filtre la liste,
  « ✎ » = la fenêtre du poste avec son annonce et sa **feuille de mission type**) ; la **liste** rangée par étape
  (badge 86 px · nom + secteur · langue 34 px · date 44 px ; « Écartés · N » replié) ; la **fiche** à droite (sous
  1100 px elle remplace la liste, `.crm-rc-*`) : poste (liste), e-mail / téléphone (`tel:`), « ✎ Coordonnées » (nom,
  e-mail, téléphone, langue), les étapes en boutons (un clic pose l'étape, rien n'est envoyé), « ✉ E-mail » · « 📞
  Appeler » · « Consigner un appel » · « 📅 Entrevue » · « 📝 Feuille de mission » · « Écarter » (motif + « Écarter
  sans e-mail » ou « E-mail de réponse → ») / « Reprendre » ; blocs Feuille de mission (contrat, rémunération en une
  ligne `remuResume`, PDF FR | NL, « Envoyer par e-mail », « Contrat signé le » → étape Engagé), Entrevues (statut
  prévue · faite · annulée, avis favorable · réservé · défavorable, compte rendu), réponses au formulaire, Fil (notes)
  et « Effacer la candidature » (RGPD : fil et entrevues partent avec). Fenêtres en portail, z-index 250, Échap.
- **Étapes** `recu` · `mail` · `tel` · `entrevue` · `contrat` · `engage` · `ecarte` (`RC_ETAPES`) : un e-mail parti
  passe « E-mail », un appel « A répondu » passe « Contact tél. », une entrevue planifiée « Entrevue », la feuille de
  mission envoyée « Contrat », la date de signature « Engagé » — sans jamais reculer (`rc_avancer`) ; le modèle
  « Réponse négative » envoyé passe « Écarté ».
- **E-mails** : `smtp_send` direct, tracés au fil de la candidature (pas dans `crm_messages`) ; modèles de l'équipe
  (voir « Modèles d'e-mail de l'équipe » ci-dessous), modifiables avant l'envoi, « Message libre ».
- **Modèles d'e-mail de l'équipe** (client, 19 nov. 2026 : « intégrer la possibilité d'envoyer un mail avec templates dans
  les candidats commerciaux ») : table `crm_rc_modeles` (nom unique, objet + texte FR requis, NL facultatif — objet ET
  texte, ou rien —, `suite` = l'étape où passe la candidature à l'envoi : '' · mail · tel · entrevue · contrat · ecarte,
  `mission` = feuille de mission jointe d'office, `uses` / `used_at` : le dernier servi en tête). Les quatre e-mails
  fixes d'avant y sont posés UNE fois (`RC_MODELES_BASE`, colonne `base` merci · entrevue · mission · refus, drapeau
  `rc_modeles_2026_11`), modifiables. Variables `{prenom}` `{nom}` `{poste}` `{secteur}` `{date_entrevue}`
  `{lieu_entrevue}` `{questionnaire}` (dernière entrevue prévue, sinon « [date et heure] » — l'écran dit « ⚠ À compléter ») `{moi}` ;
  « Bonjour {prenom}, » sans prénom → « Bonjour, » (`rc_remplir`). Composition `rc_composer` : NL si la candidature est
  néerlandophone ET le modèle a sa version NL, sinon le français (`repli`, dit en ambre) — jamais d'IA. Écran :
  « Modèles d'e-mail » (en-tête) et « ✎ Modèles » des fenêtres → `ModelesFenetre` (liste, FR | NL, variables à insérer
  au curseur, étape après l'envoi, feuille jointe) ; fenêtre « E-mail » de la fiche : liste des modèles + « Message
  libre », « ＋ Enregistrer comme modèle » (le texte redevient générique : `rc_generaliser` — son nom, son prénom, le
  poste, le secteur, mon prénom en fin de ligne). **« ✉ Écrire aux N »** (en-tête : les candidatures en cours de la
  liste affichée ; « ✉ » sur chaque séparateur d'étape) → `GroupeFenetre` : destinataires cochés d'office (sauf
  écartés et sans e-mail, colonnes fixes langue 34 · étape 86), modèle, FR | NL, « 👁 Aperçu » (composé pour le
  premier coché), envoi par lots de 10 (`POST /commerciaux/mail-groupe` {ids ≤ 20, modeleId, objetFr, texteFr, objetNl,
  texteNl, apercu}) ; jamais de feuille de mission dans un envoi groupé (un modèle « contrat » y vaut « E-mail »).
  Chaque envoi au fil (« · envoi groupé · modèle « … » »). Routes `GET|POST /commerciaux/modeles`,
  `PUT|DELETE /commerciaux/modeles/{id}` ; `POST …/candidats/{id}/mail` reçoit `modele` = l'id (ou 'libre'). Les
  fenêtres de l'écran s'empilent : Échap ne ferme que celle du dessus (`PILE`).
- **SMS avec modèles** (client, 19 nov. 2026 : « rajoute aussi l'envoi de SMS avec templates ») : `crm_rc_modeles.canal`
  (`mail` · `sms` ; colonne ajoutée et trois SMS de départ posés UNE fois, `RC_SMS_BASE` — Merci, je vous appelle · Appel
  manqué · Rappel de l'entrevue, FR + NL en GSM-7, `base` sms_*, drapeau `rc_modeles_sms_2026_11`). Un modèle SMS = un
  texte FR (NL facultatif), pas d'objet ni de feuille jointe, étape après l'envoi « Ne change pas » d'office. Fiche :
  « 💬 SMS » (grisé avec sa raison : SMS non connecté, pas de numéro, numéro fixe — `e164` / `smsMobile`) → fenêtre :
  modèle ou message libre, compteur `coutSms`, « ＋ Enregistrer comme modèle » (rendu générique), « ✎ Modèles ».
  `POST /commerciaux/candidats/{id}/sms` {texte, modele} → `rc_sms_envoyer` : `sms_api_send`, puis la copie de
  supervision (`sms_bcc`, `sms_copie_texte`), trace « 💬 SMS au +32… » au fil, l'étape du modèle. « ✉ Écrire aux N » a
  deux onglets ✉ E-mail · 💬 SMS (`GroupeFenetre` : en SMS, cochés d'office ceux qui ont un MOBILE ; numéro ou sa raison
  sous le nom) → `POST /commerciaux/sms-groupe` {ids ≤ 20, modeleId, texteFr, texteNl, apercu}. `GET /commerciaux` rend
  `smsPret`. La fenêtre « Modèles » a deux onglets E-mails · SMS. Pas d'accusé de réception (le fil n'est pas
  `crm_messages`). `rc_remplir` : une variable VIDE part avec l'espace qui la précède, la ponctuation française reste.
- **Questionnaire candidat commercial** (client, 19 nov. 2026 : « le questionnaire à envoyer aux commerciaux, dans la même
  veine et le même principe de fonctionnement que les leads pour la franchise » — document Word du client) : un
  questionnaire du CRM (Paramètres → Questionnaires, FR · NL · EN), `RC_QUESTIONNAIRE_2026_11` posé UNE fois
  (`rc_questionnaire_semer`, drapeau `rc_questionnaire_2026_11`, id dans `rc_questionnaire_id`, NL / EN « ia » à relire) :
  adresse, date et lieu de naissance · Français / Néerlandais (langue maternelle · très bien · bien · basique) ·
  informatique et réseaux sociaux · occupation actuelle · jours (lun.–sam.) et heures de disponibilité · 3 expériences
  de vente B2B (produits, société, mission, résultats + « que retenez-vous ») · motivations · un atout · « Quand
  pouvons-nous vous appeler ? » (type `dispo`). Prénom, nom, e-mail non redemandés (lien nominatif). Un poste peut en
  désigner un autre (`crm_rc_postes.form_id`, fenêtre du poste). **Variable `{questionnaire}`** des modèles d'e-mail ET
  de SMS : laissée telle quelle à la composition, remplacée À L'ENVOI par le lien `#q=<jeton>` (60 jours,
  `form_lien_public` — `rc_poser_questionnaire` : adresse exigée, questionnaire actif) ; le fil garde « [lien du
  questionnaire] » (pas de jeton). Le modèle « Merci » de départ (s'il n'était pas retouché) devient « Merci —
  questionnaire à compléter » (sinon un modèle à part, base `merci_q`) ; SMS « SMS · Questionnaire à compléter »
  (`sms_quest`). Colonnes `quest_envoye_le`, `quest_form_id`, `quest_lu_le` (`rc_quest_schema`). État par adresse
  (`rc_quest_etats` : envoyé · lien ouvert `crm_form_tokens.opened_at` · rempli `crm_form_answers` · `nouveau` = rempli
  pas encore lu) → colonne FIXE de 74 px de la liste (📝 Nouveau · ✓ Rempli · Ouvert · Envoyé) ; fiche → carte
  « Questionnaire » (état, « ✉ Envoyer / Renvoyer le questionnaire », « 💬 Par SMS », réponses dans l'ordre, sections,
  « 📞 Quand pouvons-nous vous appeler ? » en vert). Ouvrir la candidature la marque lue (`POST …/quest-lu`) ; la
  pastille du rail = « Reçu » + questionnaires non lus. **Page publique** (`app/api`, `rc_quest_candidature`) : un
  questionnaire commercial est reconnu (réglage ou `form_id` d'un poste) → ligne « 📝 Questionnaire … rempli / mis à
  jour » au fil de la candidature + e-mail « [CRM] 📝 Questionnaire commercial — <nom> (<poste>) » (réponses, joignable,
  lien `#/commerciaux/<id>`) à « Prévenir à chaque nouveau lead » — ni score, ni rappel, ni fiche franchise. Langue de
  la page : `crm_rc_candidats.lang` (3e lecture de `lang_for_email`). Effacer la candidature retire ses réponses et
  ses liens de questionnaire commercial.
- **Aperçu HTML et questionnaire dans « E-mail à … »** (client, 19 nov. 2026 : « montrer le mail en HTML, plus le
  questionnaire relié ») : la fenêtre passe sur deux colonnes (`.crm-rc-mailcols`, empilées sous 900 px) — à droite
  `ApercuMail` (`VueCommerciaux.tsx`) : onglet « ✉ E-mail » = l'e-mail rendu par le serveur TEL QU'IL PART
  (`POST /commerciaux/candidats/{id}/apercu` {objet, texte} → `rc_mail_apercu` : `rc_mail_html` = la mise en page
  e-mail des Paramètres via `mail_html_for`, sinon le corps seul ; `{questionnaire}` = un lien d'EXEMPLE `#q=exemple`,
  aucun jeton créé), relu 0,5 s après la frappe, objet et pièce jointe au-dessus, puis la bulle du SMS ; onglet
  « 📝 Questionnaire » = `ApercuQuestionnaire` (le questionnaire du poste, dans la langue de la candidature), avertit si
  `{questionnaire}` n'est pas dans le texte. Les envois (seul et groupé) partent désormais avec la même mise en page
  (`rc_mail_html`). **« + SMS après l'e-mail »** (client, même jour : « envoyer avec le mail un SMS — Pierre, regarde
  dans tes spams ») : case cochée d'office quand un SMS peut partir (`raisonSms` : SMS connecté, mobile), texte FIXE
  modifiable `RC_SMS_APRES_MAIL` FR / NL (« Bonjour {prenom}, je vous ai envoyé un e-mail. S'il n'est pas visible,
  regardez dans vos spams. Merci, {moi} », GSM-7, 1 SMS ; composé par `rc_sms_apres_texte`, rendu `smsApres` par
  `GET …/modeles`), compteur `coutSms` ; `POST …/mail` reçoit `sms` et l'envoie APRÈS l'e-mail parti
  (`rc_sms_envoyer` : copie de supervision, fil « · après l'e-mail ») — échec dit (`sms` de la réponse). « ✉ Écrire
  aux N » → onglet E-mail : même case (« N mobiles sur M »), `mail-groupe` {sms: true} : le SMS dans la langue de
  chacun, après chaque e-mail parti, mobiles seulement (`smsEnvoyes`, `smsSans` au bilan).
- **Feuille de mission** (JSON `crm_rc_candidats.mission`, `rc_mission_propre` ; départ = la feuille type du poste) :
  type de contrat `RC_CONTRATS` (indépendant B2B · agent commercial · flexi-job · salarié CDI · CDD · étudiant), secteur,
  langues, début, durée en mois (0 = indéterminée), temps de travail, missions (liste ; les cinq par défaut ont leur
  version NL écrite, une mission tapée reste telle quelle), **rémunération** : mode fixe · commission · mixte, fixe
  (par mois · heure · jour presté — heure d'office pour flexi et étudiant), commission % sur le CA HT des clients
  apportés ou de ceux du secteur, pendant N mois depuis la 1re commande de chaque client (0 = toute la mission), prime
  par nouveau client, plafond, frais ; objectifs, conditions particulières. PDF `GET /commerciaux/candidats/{id}/mission
  ?lang=fr|nl[&dl=1]` (`rc_mission_html` → `docpdf_rendre`, tableaux et blocs pour wkhtmltopdf, une page, cadre de
  signatures) — elle accompagne le contrat du type retenu, qui seul engage les parties (dit dans le PDF).
- **Serveur** `lib/commerciaux.php` (`rc_route`, routes `/commerciaux*`) + **`lib/commerciaux_leads.php`** (COPIE
  IDENTIQUE dans `app/franchise/api/`, `tools/check-traduction.sh` : schéma `rc_schema` et `rc_lead_enregistrer`). Tables
  `crm_rc_postes` (titre, secteur, langues, annonce, statut, mission_type) · `crm_rc_candidats` (poste_id, nom, email,
  telephone, lang, etape, motif, source, form_name, leadgen_id UNIQUE, reponses, mission, mission_envoye_le, signe_le) ·
  `crm_rc_fil` · `crm_rc_entrevues`. Routes : `GET /commerciaux`, `GET /commerciaux/compte`, `POST|PUT|DELETE
  /commerciaux/postes[/{id}]` (un poste qui a des candidatures ne se supprime pas : 409, le fermer), `POST
  /commerciaux/candidats`, `GET|PUT|DELETE /commerciaux/candidats/{id}` (PUT : nom, email, telephone, lang, posteId,
  etape + motif, mission, signeLe), `GET …/modeles`, `GET …/mission`, `POST …/note|appel|entrevues|mail`, `PUT|DELETE
  /commerciaux/entrevues/{id}`. Audit `commercial_poste`, `commercial_efface`.
- **Formulaire Meta → poste** : Leads → « Formulaires à valider », la liste d'emplacement porte un second groupe
  « Recrutement d'un commercial · poste » (valeur `p:<id>`) ; réglage `meta_forms[formId] = {lang, oppId: null, poste}`
  (`meta_forms_cfg`, `PUT /settings` refuse un poste inconnu → `metaFormsRefus` ; `GET /meta/forms` rend `postes`).
  `fl_meta_traiter` (API franchise), après le contrôle du formulaire validé : un formulaire de poste fait du lead une
  **candidature** à ce poste (`rc_lead_enregistrer` : nom, e-mail, téléphone, langue du formulaire, plateforme,
  réponses ; même lead = rien ; même adresse déjà candidate au même poste = une ligne au fil), statut **`poste`** au
  journal (« → Commerciaux » dans Leads), JAMAIS une fiche de candidat franchisé ni un « Dossier reçu » ; un lead sans
  e-mail y entre aussi. Poste supprimé entre-temps : le lead attend (« attente »). Nouvelle candidature (hors import
  silencieux) : e-mail « [CRM] Candidature commercial — <poste> : <nom> » aux adresses de « Prévenir à chaque nouveau
  lead », lien `#/commerciaux/<id>` (`fl_rc_alerte`).
- **Depuis GitHub** : workflow « Commerciaux — poste et formulaire Meta » (`commerciaux-poste.yml` →
  `tools/commerciaux-poste.php` par SSH/stdin) — `liste` (lecture seule : postes, formulaires de la Page avec leur
  réglage et leurs leads par statut, « ★ » = nom de recrutement) · `creer` (secteur, n° de formulaires : poste créé ou
  repris, formulaires reliés, leads en attente → candidatures ; les leads déjà devenus des fiches franchisées sont
  comptés, pas déplacés). 18 nov. 2026 : poste #1 « Commercial B2B & bureaux — Brabant wallon » créé, les trois
  formulaires « RECRUTEMENT B2B HALLE » (FR, NL, v1) y sont reliés (choix du client), 7 leads en attente sont devenus des
  candidatures. Puis (client : « déplace les 13 aussi ») mode `deplacer` (`deplacer-simulation` d'abord) : chaque lead de
  ces formulaires devenu fiche franchisée → candidature au poste (réponses du journal, notes de la fiche copiées au fil) ;
  la fiche franchisée est retirée par `candidat_effacement` SANS pierre tombale (`crm_erased` retirée, journal Meta
  restauré, statut `poste`) seulement si elle n'appartient qu'à ce lead (arrêtée, étape 1, pas d'autre formulaire Meta,
  pas de demande page franchise — `crm_fl_leads.source = 'franchise-landing'` : les leads Meta s'y écrivent aussi avec la
  source « facebook » —, pas retenue). Fait le 18 nov. 2026 : 13 candidatures, 12 fiches retirées, 1 gardée (dossier
  ouvert, aussi venu d'un formulaire franchise) ; le poste compte 20 candidatures.

## Note d'arrivée d'un lead Meta, lisible sur la fiche

- Client, oct. 2026 (capture du Fil : « importation illisible — faire dans la
  fiche candidat comme dans les listes de leads ») ; trois maquettes, **B
  retenue** : la note posée par `fl_meta_traiter` (auteur « Formulaire
  Facebook / Instagram ») s'affichait d'un bloc en gras, réponses Meta en clés
  (« oui,_mais_je_souhaite… »).
- **`noteLead.tsx`** la RELIT telle qu'elle est en base (`lireNoteLead` :
  ligne « Importé depuis … — formulaire rempli le … », ligne « Lead Facebook —
  formulaire « … » », en-tête jusqu'à la ligne vide — campagne, routage,
  publicité —, puis une réponse « Question : réponse » par ligne) : les fiches
  déjà importées en profitent, rien à réimporter, le serveur ne change pas.
- Fil de la fiche (`CarteLead`, via `timelineItems` → `FilItem.lead`) : badge
  FACEBOOK / INSTAGRAM (colonne fixe 88 px) + « Formulaire « … » », ligne
  « Rempli le … · campagne « … » · importé, aucun e-mail parti » (ambre), puis
  l'essentiel en badges à colonnes fixes — 📍 code postal · démarche · prêt à
  investir · motivation, mêmes mots et couleurs que « Réponses & tri »
  (`DEMARCHE`, `INVESTIR`, `MOTIVATION`, exportés de `noteLead.tsx` et lus
  par `ReponsesTri.tsx`) — et « ▸ Ses N réponses en entier » qui déplie le
  routage et **`GrilleReponses`**. Date du Fil = celle du formulaire rempli.
- Codes : `codesLead` = la MÊME règle que `lead_reponses_norm`
  (`app/crm/api/index.php`) — corriger l'une, c'est corriger l'autre.
- **`GrilleReponses`** = LA grille question / réponse : ligne dépliée de Leads,
  fiche, panneau « Ses réponses au formulaire » de « Compléter la fiche ».
  `valeurMeta` remet une clé Meta en français (« _ » → espaces, majuscule) ;
  une réponse libre ou une adresse (jean_dupont@…) reste telle quelle. Au
  téléphone la question passe au-dessus de la réponse (`.crm-lead-grille`).

## Suivi des leads entrants par les consultants

- **« Nouveau lead à appeler »** = motif **Nouveau**, en tête de **Parcours →
  « À traiter »** (`estNouveauLead` + `arriveeLead`, `data.ts`, seule
  implémentation) — déduit, jamais saisi : dossier ouvert à l'étape 1, arrivé
  de lui-même il y a moins de 30 jours (`crm_candidates.lead_at`, posé par
  l'API franchise à la création ET à chaque nouvelle demande ; à défaut
  `createdAt` d'une fiche sans auteur), sans rappel ouvert ni mouvement depuis
  son arrivée (+5 min). Un clic sur la ligne ouvre la fiche ; tout geste l'en
  sort (appel consigné — `marquerActivite` par le NOM, avant les appels
  réseau —, note, e-mail libre, étape, rappel, arrêt). Pas de croix pour
  l'écarter.
- **E-mail à l'équipe** à chaque lead, avec le lien direct
  `https://…/crm/#candidat=<e-mail>` (`crm_public_url`, retenue par le CRM sur
  une requête authentifiée en https). Destinataires : **« Prévenir à chaque
  nouveau lead »** (`lead_mail_to`, plusieurs adresses séparées par des virgules),
  dans le bloc Facebook / Instagram — le SEUL endroit où il se règle ; l'espace
  candidat (chatbox, micro-module) découpe la liste aussi (`smtp_send_equipe`).
- **Plus de faux conflit** : une fiche NOUVELLE créée hors CRM fait avancer
  `state_seen`, pas `state_rev` (un onglet ouvert ne peut plus l'effacer :
  `write_state` ne supprime pas les fiches absentes). `GET /state?rev=&seen=`
  ne répond « inchangé » que si les deux concordent. Une fiche EXISTANTE
  modifiée hors CRM (note, langue, activité) fait toujours avancer `state_rev`.
- **Cron** : `GET /cron/fetch` (toutes les 5 min, chez l'hébergeur) porte le
  rattrapage Meta horaire et les relances d'immersion (les leads sans réponse sont retirés, 11 nov. 2026).
  Il note `cron_last_run` ; le bloc Meta dit en rouge s'il ne tourne plus
  (> 2 h) et affiche l'échec du dernier rattrapage automatique (`meta_cron_result`).
- **Arrivée d'un lead : rien ne part tout seul au candidat** (client, 11 nov. 2026 : « retire l'envoi par mail
  automatique des candidats » ; maquette validée) — l'accusé « Dossier reçu » (et le SMS qui le suit) d'un NOUVEAU lead
  (page franchise, Meta direct) ne part que si le réglage `lead_accuse_auto` vaut '1' (`lead_mails`, API franchise ;
  ÉTEINT d'office). L'équipe est toujours prévenue ; le lead attend dans ✦ Nouveaux, le premier e-mail part de l'envoi
  groupé (aperçu d'abord). Paramètres → Recrutement → Parcours → **« Arrivée d'un lead »** (`ArriveeLeadBlock`,
  `leadAccuseAuto` de `/settings`) : deux interrupteurs — l'e-mail « Dossier reçu » tout seul, et le SMS tout seul
  (`smsPremierAuto`, grisé quand l'e-mail est éteint). Les anciennes ancres « leads sans réponse » y mènent.

## Premier e-mail de contact — qui l'a reçu, qui ne l'a pas reçu

- Client, oct. 2026 : « je ne sais pas qui a reçu le premier et qui ne l'a
  pas reçu ». Trois maquettes ; retenue : **B (colonne sur chaque ligne du
  Parcours) avec l'envoi groupé de A**. En production à ce moment-là : 102
  dossiers ouverts, 30 jamais contactés (28 leads Facebook importés en
  silence), 5 rebonds non lus dans la boîte de l'équipe.
- **État DÉDUIT, jamais saisi** : `premier_mail_etats()` (`app/crm/api/
  index.php`), lu par `read_state` → `premierMail` (lecture seule) ; même
  calcul pour `premierMailAt` (1er e-mail parti par son NOM ou à son
  ADRESSE). Un message compte pour la fiche par le nom ou par l'adresse ; un
  e-mail parti à une ANCIENNE adresse ne compte pas pour la nouvelle
  (« jamais », `ancienne`). Statuts : **📝 Reçu** = preuve APRÈS le 1er envoi
  (questionnaire rempli · réponse par e-mail +60 s, hors message de la page
  franchise et rebonds · **lien du questionnaire ouvert**) · **✓ jj/mm** =
  parti, pas encore de signe · **↩ Revenu** = un rebond pour cette adresse
  arrivé après le DERNIER envoi, sans preuve ultérieure · **✗ Échec** =
  seulement des échecs (brouillon = e-mail non connecté) · **✉ Jamais** ·
  **Sans adresse**. Pas de pixel « ouvert » (faux « lu » de Gmail/Apple,
  traceur RGPD) — c'est dit dans la maquette validée.
- **Lien ouvert** : `crm_form_tokens.opened_at` (créée par
  `ensure_forms_schema`), posée à la PREMIÈRE ouverture par les deux pages
  publiques (`GET /public/form` du CRM et de l'espace candidat).
- **Rebonds** : `rebonds_rattacher()` lit chaque e-mail entrant qui en a la
  forme (`REBOND_SQL` : mailer-daemon, postmaster, « Undelivered », « Non
  remis »…) UNE fois — étiquette `tags = 'Rebond'` (ou `'Retard'` pour un
  « Delay », qui n'est pas un échec), adresse refusée dans `to_addr`, raison
  du serveur dans `error` (`rebond_lire` : Final-Recipient, Diagnostic-Code,
  « 550 5.1.1 … », « Address not found »), et la FICHE qui porte cette
  adresse dans `prospect` (il apparaît dans son Fil). Appelée par la relève
  IMAP (texte BRUT du rebond, partie delivery-status comprise) et par
  `read_state` avant la lecture des compteurs (rebonds relevés avant la
  règle) ; un rebond rattaché fait avancer `state_seen`. Un rebond compte
  comme « signe de vie » pour « Leads sans réponse » (pas de relance vers une
  adresse refusée, pas de clôture dans le doute).
- **Parcours** : colonne FIXE « 1er e-mail » de 84 px après « À faire »
  (`PremierMailBadge`, `App.tsx` ; info-bulle : sujet, date, auteur, preuve,
  raison du rebond). Motifs de « À traiter » (`data.ts`) : **Mail revenu**
  (`mailRevenu` : dossier ouvert, toute étape) et **Rien reçu** (`rienRecu` :
  ouvert, ENCORE À LA 1re ÉTAPE, adresse, jamais/échec — aux étapes
  suivantes le premier contact a eu lieu autrement et l'accusé serait faux) ;
  un nouveau lead garde « À appeler ». **Bandeau en tête du Parcours**, EN OR
  comme l'onglet ✦ Nouveaux tant qu'il y a des nouveaux à qui écrire (client,
  7 nov. 2026 : « doit être en couleur gold comme l'icône Nouveaux » — vue
  Tableau et vue en volets), rouge seulement quand il ne reste que des e-mails
  revenus, tant qu'il en reste (obéit au filtre de lieu ; « dont N importés de
  Facebook en silence » = note « Importé depuis », `importeEnSilence`) :
  « Voir les N » = « À traiter » + puce « Seulement : 1er e-mail jamais parti
  ou revenu ✕ » (`filtreMail`, retirée par tout changement de périmètre) ;
  « ✉ Envoyer aux N — aperçu d'abord ». Fiche : la case « mail » de l'étape 1
  dit « ↩ revenu le … — adresse refusée » au lieu de cochée.
- **Envoi groupé** (`PremierMailGroupe.tsx`, z-index 250) : liste FIGÉE à
  l'ouverture, cases (cochées sauf langue sans traduction — décochée et
  NOMMÉE), colonnes fixes (case · nom · langue · état), et l'e-mail de CHAQUE
  candidat tel qu'il partira (`GET /accuse/apercu?email=` → API franchise :
  rien n'est créé, lien d'exemple), annexes ouvrables. Envoi par lots de 5 :
  `POST /premier-mail/envoyer` (CRM) → `POST /accuse/envoyer` (API franchise,
  `X-Sync-Token`, 10 au plus) → **`fl_premier_mail()`** = le MÊME e-mail que
  l'accusé automatique (`fl_accuse_composer` : sa langue, annexes de sa
  langue, lien nominatif de son questionnaire), journalisé dans son fil au nom
  du consultant (`lead_log` : `par`, étiquettes « <étape 1> » + « Envoi
  groupé »). Refus nommés : `deja` (un e-mail est déjà parti à CETTE adresse
  — double clic, autre onglet), `non_traduit` (pas de français en silence),
  `arrete`, `introuvable`, `adresse_invalide`, `sans_smtp`. Un compte espace
  candidat n'est ouvert que si le modèle cite `{acces_portail}`/`{mdp}`
  (`fl_compte_creer`, aussi utilisé par `fl_enregistrer_lead`), retiré si
  l'envoi échoue. Un envoi fait avancer `state_seen` ; le CRM met la colonne
  à jour tout de suite puis relit (`marquerMailParti` en fait autant pour un
  e-mail envoyé depuis la fiche, « Revenu » compris).
- **« Renvoyer l'étape 1 »** (client, oct. 2026 : « renvoyer l'étape 1 à tous
  les candidats d'une localisation — e-mail + SMS fonctionne beaucoup mieux » ;
  règles validées) : la MÊME fenêtre (`PremierMailGroupe`, prop `renvoi`) et le
  MÊME e-mail + SMS, pour les dossiers OUVERTS d'un lieu — liste « 📍 » en tête
  de la fenêtre (clé `lieuDe`, « Tous les lieux » possible), y compris ceux qui
  l'ont déjà reçu. Cochés d'office (`raisonRenvoiE1`, `App.tsx`) : encore à
  l'étape 1, questionnaire de l'étape 1 pas rempli, adresse pas revenue, aucun
  e-mail depuis 7 jours (`premierMail.dernier`) ; les autres restent dans la
  liste, décochés, leur raison à la place de l'adresse (« déjà à l'étape 3 »,
  « questionnaire rempli le … », « e-mail parti le … ») ; « Les proposés »
  remet la règle. Colonne d'état : 📝 Reçu · ✓ jj/mm (dernier e-mail) · ↩
  Revenu · ✉ Jamais. Serveur : `renvoi` (`POST /premier-mail/envoyer` →
  `/accuse/envoyer` → `fl_premier_mail(…, $renvoi)`) — « déjà parti » ne vaut
  plus que pour un e-mail parti à l'adresse depuis moins de 24 h (statut
  `recent`, « Parti < 24 h » : double clic, autre onglet) ; étiquette « Renvoi
  groupé » au fil, audit `premier_mail_renvoi`. Entrées : Candidats → bouton
  « ↻ » (lieu choisi dans « 📍 Lieu »), Localisations → le lieu → « ↻ Renvoyer
  l'étape 1 », barre de commande « Renvoyer l'étape 1 ». Au téléphone la ligne
  se replie (`.crm-pmg-*` : nom et raison, puis SMS et état).
- **Réponses au formulaire Meta sous chaque nom** (envoi groupé ET renvoi ;
  client, oct. 2026 : « rajouter à côté de chaque personne les réponses au
  questionnaire Meta ») : démarche · prêt à investir · motivation, mêmes mots
  et couleurs que « Réponses & tri » (`DEMARCHE`, `INVESTIR`, `MOTIVATION` de
  `noteLead.tsx` ; données `GET /leads/reponses` par adresse), trois colonnes
  FIXES (118 · 140 · 128 px, `.crm-pmg-meta`) sous le nom ; une réponse non
  reconnue s'affiche telle quelle en gris ; question et réponse au survol,
  formulaire et date sur la ligne. Rien quand la personne n'a pas rempli de
  formulaire Meta. Au téléphone la ligne passe à la ligne.
- **Volet de droite de l'envoi groupé ET de l'aperçu d'e-mail d'étape**
  (client, oct. 2026 : « rajouter à droite un visualiseur de pièces jointes et
  un visualiseur de questionnaire, dans la bonne langue », puis « faire pareil
  dans l'aperçu de l'e-mail d'étape ») : UN composant, **`Visionneuse.tsx`**
  (onglet piloté par l'appelant, `ongletValide`). Envoi groupé : fenêtre de
  1500 px, trois colonnes (destinataires · e-mail · ce que le candidat
  OUVRIRA). Aperçu d'étape (`stagePreview`) : 1440 px, deux colonnes, le volet
  collant (`sticky`) ; pièces = automatiques (décochées montrées barrées, « ne
  partira pas ») + ajoutées ; `formId` = le questionnaire relié à l'étape dont
  le lien est composé (avertissement si le lien n'est pas dans le message).
  Onglets : une pièce
  jointe par onglet (« 📄 nom », iframe `urlPiece(key)` — les annexes de SA
  langue, déjà choisies par `tr_annexes_langue` ; « ✓ version NL, sa langue »,
  « même fichier pour toutes les langues » ou, en ambre, « version française —
  pas de version en … ») et « 📝 Questionnaire » = `ApercuQuestionnaire.tsx` :
  le questionnaire dont l'e-mail porte le lien (`formId` rendu par
  `fl_accuse_composer` → `/accuse/apercu`, 0 = pas de lien), dans la langue du
  candidat — textes de la base lus dans le cache (`/translations/lire`, même
  clé que `tx_lot` de l'espace candidat), textes fixes de la page recopiés de
  `app/web/src/lib/i18n.ts` (relus, jamais d'IA). Rien n'est traduit à
  l'ouverture : un texte sans traduction reste en français, SURLIGNÉ et compté,
  avec « ✨ Traduire les N » (`traduireLot`, contexte questionnaire). Les
  boutons « 👁 Voir » sous l'e-mail affichent la pièce dans ce volet ;
  « ↗ Ouvrir dans un onglet » reste.
- Diagnostic des données : rebonds rangés / rattachés, liens ouverts.
- **Onglet doré « ✦ Nouveaux »** du menu (client, oct. 2026 : « un onglet gold
  avec les nouveaux — ceux à qui on doit envoyer le premier mail »), juste
  sous Candidats, pastille = leur nombre (tous lieux) ; `.crm-nav-or`
  (`Navigation.tsx`, prop `or`). C'est le périmètre `nouveaux` de l'écran
  Candidats (même liste, même fiche dans le volet) : dossiers OUVERTS encore à
  la 1re étape que le premier e-mail n'a pas atteints — `groupeNouveau`
  (`data.ts`) : **à envoyer** (`rienRecu`), **revenu** (adresse à corriger),
  **sans adresse** (à demander) ; séparateurs par groupe, le plus ancien
  d'abord, sous le nom, le lieu seul. Barre dorée « N sans 1er
  e-mail — Envoyer, aperçu d'abord » et volet `VueNouveaux.tsx` (une carte par
  groupe, « Ouvrir », envoi groupé = `PremierMailGroupe`). Un dossier en sort
  dès que l'e-mail part. Barre de commande : « Nouveaux ». Le bandeau rouge et
  « À traiter » restent (mails revenus à toute étape).
- Fil de la fiche : un e-mail en échec ou en brouillon dit « ⚠ E-mail non
  parti (échec : raison) » / « ⚠ Brouillon — non envoyé » — il se lisait
  « E-mail envoyé ».

## Langue du candidat (FR · NL · EN) — tout contact dans SA langue

- `crm_candidates.lang` (`fr` défaut · `nl` · `en`), posée par la page
  franchise, l'espace candidat (sélecteur) ou la fiche (onglet Profil,
  pastille NL/EN à côté du nom ; aussi à l'encodage). Aller-retour
  `read_state`/`write_state` : **clé absente = langue conservée** (comme
  `oppId`). Toute écriture hors CRM incrémente `state_rev`.
- **Le français est la SEULE source** des modèles. `lib/traduction.php` —
  **copie identique** dans `app/api/` et `app/franchise/api/`
  (`tools/check-traduction.sh` échoue si elles divergent) — rend la version
  NL/EN : traduction **relue** (`crm_translations.origin = 'manuel'`), sinon
  traduction **IA** (clé Anthropic des Paramètres) mise en cache, sinon le
  français. Clé = empreinte du français : corriger le français redemande
  une traduction.
- On traduit le **gabarit** AVANT d'y placer les `{variables}` ; l'IA doit
  rendre exactement les mêmes variables, liens et e-mails (`tr_invariants`),
  sinon on garde le français. Une traduction relue qui perd une variable
  est **refusée** (`PUT /translations` → 422).
- Textes FIXES du code (boutons 👉, pied de mise en page, rendez-vous, .ics,
  objet DocuSign) : dictionnaires relus, jamais d'IA — `tr_dict()` côté
  PHP, `langue.tsx` (`fixe()`) et `docmerge.ts` (`BTN`) côté CRM. Dates
  localisées (`tr_date`, `localeOf`).
- **Pas de français en silence** : sans traduction possible, l'aperçu
  d'e-mail le dit en rouge ; un SMS, une diffusion groupée, la relance
  « leads sans réponse » ne partent PAS à ce candidat et il est nommé.
- Messages LIBRES (Écrire, Messagerie) : jamais traduits d'office — bandeau
  « lit le néerlandais » + bouton « ✨ Traduire ».
- **E-mail d'arrêt du parcours** (client, oct. 2026 : capture « Prévenir le
  candidat » — néerlandophone, texte en français sous un bandeau « traduit
  dans sa langue ») : les trois modèles (`CLOSURE_TEMPLATES`, `App.tsx`) ont
  leur version `nl` / `en` ÉCRITE dans le code (textes fixes : jamais d'IA) ;
  un modèle personnalisé sans version passe par `traduire`. Le bandeau dit la
  langue RÉELLE du texte (`stopTrad` : version écrite · traduit
  automatiquement · ⚠ resté en français) ; un français posé faute de
  traduction ne part pas tel quel (`stopEnFrancais` : bouton grisé tant qu'il
  n'est pas réécrit, sauf « Il lit le français : l'envoyer tel quel »).
- Le nom de l'étape n'est demandé à la traduction QUE si le modèle cite
  `{etape}` (e-mail d'étape, arrêt, SMS) : sa traduction manquante marquait
  tout l'e-mail « non traduit ». Diagnostic des données →
  `tools/diag-modeles-textes.php` : chaque nom, objet, e-mail, SMS et relance
  d'étape avec ses versions NL / EN (lecture seule).
- **Messages d'étape traduits sans l'IA** (même relevé, 20 oct. 2026 : 24
  dossiers ouverts en néerlandais, seuls l'objet et l'e-mail de l'étape 1
  avaient une version NL) : `crm_modeles_trad_2026_10()` (drapeau
  `modeles_trad_2026_10`, liste `MODELES_TRAD_2026_10`, appelée par
  `ensure_crm_marketing_schema`) pose UNE fois NL + EN des noms d'étapes, des
  objets et des corps d'e-mail des étapes 1 à 14 (+ l'anglais du SMS de
  l'étape 1) — origine « ia », à relire dans « 🌐 Traductions » ; seulement si
  le français en base dit encore la même chose (comparaison à espaces,
  apostrophes et casse près ; la clé du cache reste le texte EXACT de la
  base, rogné comme l'envoi le rogne) ; jamais par-dessus une traduction
  existante. Un texte corrigé ensuite repasse par l'IA.
- Relire/corriger : Paramètres → Étapes du parcours → 2. Envois → DEUX blocs
  « 🌐 Traductions » (NL et EN), chacun sous son texte : sous le **SMS**
  (le SMS + le nom de l'étape s'il cite `{etape}` ; compteur caractères/SMS
  sous chaque traduction, `coutSms` — le compteur du français aussi) et sous
  l'**e-mail** (nom de l'étape, objet, corps). Les deux lisent le texte TEL
  QUE L'ENVOI LE TRADUIT (sans blancs autour) : sinon bloc et envoi ne
  tombaient pas sur la même entrée du cache.
- **SMS = `genre: 'sms'`** (`traduire(…, 'sms')` → `POST /translate`
  `genre` → `tr_text`/`tr_ai` `$genre`) : l'IA le garde aussi bref que le
  français (160 caractères par SMS). L'envoi d'un SMS d'étape ne demande la
  traduction du nom de l'étape que si le texte cite `{etape}`.
- **Traductions manquantes des SMS d'étape d'un coup** : workflow « Traduire
  les SMS d'étape » (`traduire-sms.yml`, langues `nl`/`en`) →
  `tools/traduire-sms.php` par SSH/stdin : n'écrit QUE les manquantes
  (origine « automatique », à relire), ne touche jamais une existante, affiche
  chaque SMS FR → traduit. Essai local : `CRM_API_DIR`.
- Un refus de l'API Anthropic est journalisé AVEC son message
  (`tr_ai_erreur` : « not_found_error: model… », crédit épuisé…) — un
  « HTTP 400 » seul ne permettait pas de savoir pourquoi rien n'était traduit.
- **Oct. 2026 : crédit Anthropic épuisé en production** (« credit balance is
  too low », relevé par « Traduire les SMS d'étape ») — aucune traduction
  automatique ne se produit tant qu'il n'est pas rechargé ; seules les
  traductions déjà en cache partent. Le SMS « Dossier reçu » a reçu son NL
  FOURNI (`crm_sms_nl_2026_10`, drapeau `sms_nl_2026_10`, origine « ia » à
  relire, posé seulement si le français en base dit encore la même chose).
- Routes : `POST /translate` (textes → traduits, `ok`/`manquants`),
  `POST /translations/lire`, `PUT /translations` (txt vide = effacer).
- **Espace candidat** (`app/web`, `app/api`) : interface FR/NL/EN
  (`lib/i18n.ts`, `useT`), sélecteur `LangSwitch` (en-tête + connexion) ;
  connecté = la langue de la fiche, `POST /me/lang` l'enregistre (et
  incrémente `state_rev`). Contenus de la base (étapes, documents, vidéos,
  questionnaires) traduits à l'affichage, **plafonnés** (12 appels IA ou 6 s
  par requête, le reste en français jusqu'au passage suivant). Les réponses
  aux questionnaires restent les valeurs FRANÇAISES (le score en dépend) :
  seuls les libellés sont traduits. E-mails du portail (mot de passe,
  confirmation de rendez-vous + .ics) dans la langue.
- **Page franchise** : FR/NL/EN (détection navigateur, choix retenu dans
  `localStorage` `atelierby.lang`, partagé avec le portail) ; la langue part
  avec la demande (`POST /lead` : `lang`, `langExplicit`) et s'écrit sur
  `crm_fl_leads`, `crm_candidates`, `crm_cd_candidates`. Une fiche CRM existante ne
  change de langue que sur un choix EXPLICITE. Contenus éditables : les
  champs NL saisis dans le CRM l'emportent ; EN = traduction du français.
- **Questionnaire (page `#q=` et espace candidat) : TOUT dans la langue
  choisie** (demande client, oct. 2026 : « bien vérifier si tout est traduit en
  fonction du toggle »). `form_for_display` passe d'abord TOUS ses textes (nom,
  intro, questions, aides, choix) par **`tx_lot`** (`app/api/index.php`) : ce
  que le cache ignore part en lots de 40, UN appel IA par lot
  (`tr_ai_lot`, au plus `TX_LOTS_MAX` = 4 lots), avec le contexte
  `tr_contexte('questionnaire')` (`traduction.php`, partagé avec le CRM). Avant,
  `tx` texte par texte sous plafond de 12 appels : mesuré sur un questionnaire de
  43 textes, **31 restaient en français** au premier affichage NL. Le lieu des
  créneaux suit (`slots_for_display`) ; jour et heure sont recomposés par le
  navigateur. Les VALEURS restent françaises (score). Bascule FR · NL · EN :
  relance `/public/form?lang=` ; les réponses déjà saisies sont gardées.
- **Relire les traductions d'un questionnaire** : Paramètres → Formulaires →
  le formulaire → « 🌐 Traductions » (`TraductionsModele contexte="questionnaire"`,
  sur le texte ENREGISTRÉ) — chaque question, aide et choix, NL et EN ;
  « Traduire les manquants » passe par `/translate/lot` (même contexte).
- **Non traduits par l'IA à l'envoi** : les documents générés (DIP, contrats) ont
  une version néerlandaise ÉCRITE dans les modèles (voir « Registre légal bilingue »),
  jamais traduite à la volée ; Mr Pierre (dormant) non plus. Le dossier
  d'implantation, lui, se traduit (voir « Dossier d'implantation »).

## Vivant ou dormant (écran Parcours)

- Sur dix contacts, huit ne donnent jamais suite (curiosité, lead mort). Le
  Parcours les séparait pas : trois filtres — **En cours · Dormants · Tous**
  (encadrés par « À traiter » en tête et « Arrêtés » en fin).
- La règle est **déduite**, jamais saisie (`estVivant` dans `App.tsx`). Un
  dossier est vivant si **l'un** des trois est vrai :
  1. un rappel ouvert est posé,
  2. il a dépassé la première étape,
  3. il a bougé depuis moins de `JOURS_DORMANT` (30) jours.
- Conséquence voulue : poser un rappel sur un dormant le ramène aussitôt dans
  « En cours ». C'est le geste qui réveille un dossier, pas un statut à saisir.

## Phases du parcours (bandes colorées)

- Quatorze étapes alignées se lisent mal. Une **phase** groupe des étapes
  contiguës sous un nom et une couleur ; sur la fiche, la bande coiffe la
  ligne du candidat **au-dessus** des pastilles — jamais à leur place : le vert
  franchi / ruby en cours / gris à venir reste le seul langage de l'avancement.
  Dans la liste du Parcours, les bandes nommées coiffent la grille du lieu
  (en-tête et sections) et chaque ligne garde un liseré par phase sous ses
  cases (plein pour celle du dossier) ; la phase colore aussi le badge
  « 3/14 » et la barre de chaque section de lieu.
- Une phase ne se règle que par son **début** (`start`, index d'étape) ; sa fin
  est le début de la suivante. Les intervalles saisis à la main finissent
  toujours par se chevaucher ou laisser un trou quand on réorganise les
  étapes — avec un seul point de réglage c'est structurellement impossible.
- La première phase est ramenée à l'étape 1, deux phases ne peuvent pas
  démarrer au même endroit. Invariant appliqué **des deux côtés** :
  `normalizePhases` (`data.ts`) et `crm_clean_phases` (`app/crm/api/index.php`).
- Stockage : `crm_settings.stage_phases` (JSON), champ `phases` de
  `/settings`. **Clé absente = découpage proposé** (Précontrat 1-5 · Contrat
  6-9 · Formation 10+) ; **liste vide = phases éteintes**, c'est un choix
  valable et il ne faut pas le confondre avec l'absence.
- Réglage : Paramètres → Étapes du parcours → « Phases du parcours »
  (`PhasesBlock.tsx`), avec aperçu en direct, sélecteur de couleur libre et
  palette maison.

## Relances

- L'ancien moteur par étape est **retiré** (7 nov. 2026 : `followup_run`, `followup_next`, les routes
  `/followup/next|dry-run|run|logs|stats` et le réglage `followupDefaults` ; seule `POST /followup/reactivate`
  reste — « Rouvrir le parcours »). Une relance de parcours = un rappel posé à la main, ou par
  « 📞 Traiter l'appel » qui en pose un selon l'issue : a répondu (libre) ·
  en attente (J+7) · pas de réponse (J+2).
- « Leads sans réponse » (`lead_silence_run` : relance du 1er e-mail à J+7, clôture à J+14) est **RETIRÉ** (client,
  11 nov. 2026 : « retire aussi la relance ») — fonctions, route `/leads-silence/apercu`, réglages `lead_silence*`
  (restés en base, plus lus) et son passage dans `crm_passes`. Ne pas le remettre.
- Visible à deux endroits : colonne « Rappel » du Parcours (triable) et
  carte « Prochaine étape » de la fiche. Les rappels échus (ou du jour)
  remontent en plus dans **Parcours → « À traiter »** (badge « Rappel échu »,
  ou « Rappel HH:MM » tant que l'heure n'est pas passée ; le plus en retard
  d'abord) ; un clic ouvre la fiche, où « 📞 Appel » le
  solde — un rappel se solde par une action, pas par une croix. (L'ancien
  Accueil, et son bloc « Ma journée », ont été retirés.)

## SMS (SMSAPI)

- **Deux plateformes séparées, `.com` (international) et `.pl` (Pologne).**
  Un jeton n'existe que sur la sienne ; présenté à l'autre il répond
  « Authorization failed (101) » — la configuration paraît bonne et rien ne
  part jamais. Réglable dans Paramètres → SMS ; le message d'erreur nomme
  désormais l'adresse appelée.
- Le jeton doit être un jeton **OAuth** (pas le mot de passe API) et porter
  la permission `sms`. Les deux erreurs donnent le même code 101.
- **Code 112 = pays bloqué sur le compte SMSAPI**, pas un défaut du CRM :
  panneau SMSAPI → « Limitation des pays d'envoi » → autoriser la Belgique.
  Un compte polonais y est souvent restreint à la Pologne par défaut.
- `encoding=utf-8` est **obligatoire** dans la requête : sans lui SMSAPI
  encode en windows-1250 et les accents ressortent en caractères de
  remplacement. Un accent fait aussi passer la limite de 160 à 70
  caractères par SMS.
- Le bouton de test interroge le SERVEUR : il refuse de partir tant qu'une
  saisie n'est pas enregistrée, sinon on teste les anciens réglages sans le
  savoir.
- **Réponses SMS** (maquette validée par le client, oct. 2026) : un NOM
  d'expéditeur (« AtelierBy ») ne peut PAS recevoir de réponse chez SMSAPI —
  il faut un **numéro 2-way** activé par leur service client. Paramètres →
  Intégrations → SMS → « 💬 Recevoir les réponses des candidats » : case
  (`sms_reponses`) + numéro (`sms_reponse_from`) → `sms_reponses_on()` ; tous
  les SMS partent alors de ce numéro (`from` de `sms_api_send`). L'adresse à
  coller chez SMSAPI (Callback « 2Way SMS ») = `crm_public_url` +
  `/api/sms/recu?k=<sms_reponse_cle>` (`sms_reponse_url()`, bouton Copier) ;
  « Dernière réponse reçue » = `sms_reponse_dernier`.
  · `POST|GET /sms/recu` est PUBLIQUE (avant `require_crm_auth`), protégée par
  la clé (`hash_equals`, 403 sinon), répond le texte **« OK »** (SMSAPI
  l'exige, un 200 ne suffit pas) ; champs `sms_from`, `sms_to`, `sms_text`,
  `sms_date`, `MsgId` (un `MsgId` déjà reçu n'est pas réenregistré : `ext_uid`
  = `sms:<MsgId>`). `sms_recu_enregistrer()` : le candidat retrouvé par son
  numéro (`sms_e164`, dossier ouvert d'abord puis le plus récemment actif),
  ligne `crm_messages` entrante `channel = 'sms'` NON LUE (l'ENUM reçoit
  'sms' : `msgs_canal_sms()`), `last_activity_at` + `state_rev` avancés, e-mail
  « 💬 X a répondu par SMS » (texte, étape, lien `#candidat=`) aux adresses de
  « Prévenir à chaque nouveau lead ». Numéro inconnu : rangé sans fiche
  (Messagerie, pastille « 💬 SMS »), l'équipe prévenue.
  · `read_state` rend `smsNonLu` ({n, texte, at}) → motif **« 💬 Réponse
  SMS »** de « À traiter » (bleu, juste après « À appeler » ; sous-titre = la
  réponse elle-même et son âge ; en-tête du lieu « 💬 N »). Ouvrir la fiche la
  marque lue (`POST /sms/lu`, une fois le fil chargé : la bulle garde
  « nouveau » le temps de la lecture), répondre aussi.
  · Fiche → Fil : les SMS (envoyés : étiquette « SMS » ; reçus : canal sms) se
  lisent en **bulles** (envoyé à droite, reçu à gauche, « nouveau » cerclé de
  bleu, « Répondre ») ; bouton « 💬 SMS » et réponse ouverte d'office quand une
  réponse attend. Le composeur est **`ComposeurSms.tsx`**, le MÊME que
  « Écrire → SMS » (modèles qui apprennent) — ne pas en recréer un.
  Essais locaux : POST sur `/api/sms/recu?k=…` + `SMSAPI_BASE`.
- **SMS « je viens de vous envoyer un e-mail »** qui suit le PREMIER e-mail
  (client, oct. 2026 : « quand j'envoie le premier mail, un SMS disant que je
  viens d'envoyer un mail, avec mon SMS en copie et le prénom » ; test réel
  envoyé, trois maquettes, **C retenue**, « copie complète, laisse 725 »).
  Règles dans **`lib/sms.php`**, DEUX copies identiques (`app/crm/api/lib/`,
  `app/franchise/api/sms.php` — `tools/check-traduction.sh`) : client SMSAPI
  (`sms_api_envoyer`, que le `sms_api_send` du CRM appelle), `sms_e164`,
  `sms_mobile` (BE/FR/NL/LU : mobiles seulement, un fixe est refusé),
  `sms_premier_composer` / `sms_premier_envoyer`, copie `sms_copie_texte`.
  · **Quand** : accusé automatique d'un NOUVEAU lead (page franchise, Meta
  direct ; `lead_mails` → `fl_sms_accuse`) tout seul **de 8 h à 21 h, heure de
  Bruxelles** (`sms_premier_auto_ouvert`, réglage `sms_premier_auto`) — la
  nuit, rien ; jamais sur un import silencieux ni un dossier déjà suivi ;
  envoi groupé du 1er e-mail (`PremierMailGroupe` : case « + SMS » cochée
  d'office si le SMS est connecté, colonne FIXE de 124 px — mobile, « — sans
  mobile », « ⚠ fixe », « ⚠ SMS non traduit », puis le résultat —, le SMS du
  candidat choisi sous son e-mail ; `POST /premier-mail/envoyer` `sms` →
  `fl_premier_mail` `$smsMoi`) ; aperçu de l'e-mail d'étape **1** sur la fiche
  (`pvSms`, case cochée tant qu'aucun e-mail ne lui est parti, bouton « … +
  SMS » ; `GET`/`POST /sms/premier-mail`). Le SMS ne suit qu'un e-mail PARTI.
  « ↻ Renvoyer l'e-mail » de l'étape 1 : SMS d'étape décoché d'office.
  · **Texte** : Paramètres → Intégrations → SMS → « SMS qui suit le premier
  e-mail » (`sms_dossier_body`, vide = `SMS_PREMIER_DEFAUT` ; l'ancien texte
  d'usine « Merci de votre intérêt… » vaut le nouveau), `{prenom}` `{nom}`
  `{moi}` (= prénom du compte qui envoie ; accusé automatique : réglage
  `sms_premier_moi`, défaut « Pierre »), compteur, « 🌐 Traductions ». Tout en
  GSM-7, 143 caractères = 1 SMS (mesuré chez SMSAPI). NL/EN écrits
  (`SMS_PREMIER_DEFAUT_TRAD`, posés une fois par `crm_sms_premier_2026_10`,
  « ia » à relire). Pas de français en silence : non traduit = pas de SMS,
  dit (colonne, aperçu ; accusé automatique : une note « SMS non parti » au
  fil, comme un refus de SMSAPI).
  · **Copie COMPLÈTE** au numéro de supervision (`sms_bcc`, +48 725 038 049 —
  le client garde ce numéro) : « Copie - Nom +32… : <le SMS> » (2 SMS). Ce
  format vaut pour TOUTES les copies (`POST /sms` compris) : l'ancien « [Nom ·
  num] » mettait tout le message en UCS-2 (« · » hors GSM-7).
  · Fil : note `SMS envoyé au …` étiquetée « SMS, 1er e-mail » (bulle), au nom
  de qui envoie (« Accusé automatique » sinon). Ne touche pas
  `last_activity_at` : un nouveau lead reste « À appeler ».
  · `coutSms` (`EcrireGroupe.tsx`) suit le VRAI alphabet GSM-7 (é, è, à en
  font partie ; À, ç, ï, ’, · non) — il comptait tout accent comme UCS-2.
  · Fiche venue de la page franchise : le téléphone de la demande est
  désormais posé sur la fiche NOUVELLE (il ne l'était pas : ni « Appeler », ni
  SMS).
  · Test réel : workflow « SMS de test » (`sms-test.yml` → `tools/sms-test.php`,
  numéro + prénom ; envoie le SMS et sa copie au numéro saisi, affiche ce que
  SMSAPI facture). Essais locaux : `SMSAPI_BASE`.
- **Accusés de réception des SMS** (client, oct. 2026 : « comment être sûr
  que le SMS est arrivé chez le destinataire ? » — maquette validée « ajoute
  le ») : chaque SMS SUIVI (fiche/Écrire/étape `POST /sms`, diffusion
  `/sms-broadcast`, SMS du premier e-mail — PAS la copie de supervision ni le
  SMS de test) part avec `notify_url` = `crm_public_url` +
  `/api/sms/statut?k=<sms_reponse_cle>` (`sms_suivi_url`, `lib/sms.php` ; ''
  tant que le CRM ne connaît pas son adresse = pas d'accusé, rien ne casse).
  `crm_messages.sms_id` / `sms_statut` / `sms_statut_at` (`sms_suivi_colonnes`,
  auto-migration ; `sms_suivi_poser` pose l'id et « QUEUE » sur la ligne du
  fil). `GET|POST /sms/statut` PUBLIQUE (avant l'authentification, clé des
  réponses SMS, 403 sinon, répond « OK ») → `sms_suivi_recevoir` : MsgId,
  status, status_name, donedate (plusieurs statuts séparés par des virgules ;
  codes 401-412 → `SMS_STATUTS`) ; un statut définitif n'est jamais remplacé
  par un statut d'attente arrivé en retard ; `state_seen` avancé,
  `sms_statut_dernier`. Écran : sous la bulle du SMS dans le fil
  (`smsStatutVue`, `api.ts`) « ✓ Reçu sur son téléphone · HH:MM » · « ⏳ Chez
  l'opérateur » · « ✗ Non délivré · numéro injoignable » / « ✗ Expiré »
  (code de l'opérateur au survol). Pas d'accusé de LECTURE (n'existe pas en
  SMS). `read_state` → **`smsNonDelivre`** = le dernier SMS suivi jamais
  remis (`SMS_STATUTS_ECHEC`), seulement s'il visait le numéro ACTUEL de la
  fiche ; un SMS suivant remis l'efface. Motif **« SMS non reçu »**
  (`sms_ko`, `smsNonDelivre`, `data.ts`) dans « À traiter », juste après
  « Mail revenu » ; il en sort par un mouvement postérieur à l'accusé (appel
  consigné, note…), un numéro corrigé ou un SMS suivant remis. Fiche, sous le
  téléphone : « 📵 Dernier SMS non reçu · raison ». Paramètres → SMS : ligne
  « ● Accusés de réception : actifs — dernier reçu le … » ou « ⚠ inactifs »
  (`smsSuivi`, `smsStatutDernier`). La colonne SMS de l'envoi groupé garde
  « SMS parti » : l'accusé arrive après, il se lit sur la fiche.
- **Mode flash écarté** (client) : le message ne reste pas dans la boîte de
  réception, or ce CRM envoie surtout des choses à relire. Code dans
  l'historique (`cedda8d`) si un jour une alerte ponctuelle le justifie.

## Immersion en boutique

- Une **journée** (`crm_immersion_days`) porte N **évaluations**
  (`crm_immersion_evals`), une par accompagnant : plusieurs personnes
  encadrent la même journée et chacune note ce qu'elle a vu.
- L'accompagnant est souvent un franchisé **sans compte CRM** : il reçoit un
  lien à jeton (`#immersion=…`) rendu AVANT l'écran de connexion, à usage
  unique. Sel distinct de celui des questionnaires.
- Le score est recalculé **côté serveur**, jamais lu du navigateur. Il ne
  décide pas : un GO à 22/50 passe, il exige seulement une justification.
- Consolidation : tous GO → statut « RDV conjoint à planifier » + rappel
  J+3 · tous NO GO → clôture motif immersion · **avis divergents → rien**,
  l'arbitrage est humain · un accompagnant qui n'a pas rendu → rien non plus.
- Relances internes J+1 (accompagnant) et J+3 (responsable), idempotentes.
  **Aucun envoi au candidat, à aucun moment.**

## DIP (document d'information précontractuelle) et ses annexes

- Client, oct. 2026 : « créer un nouveau modèle de document : le DIP, très
  important — repérer les variables », puis « retirer les annexes du DIP et
  les créer dans le CRM comme annexes requises du DIP ». Source : le Google Doc
  « DIP - GBXATL - V2.0 », avec les corrections de langue de « DIP_HALLE »
  (« Le Candidat », « réglementation », accents des titres, « trois dernières
  années ») ; les chiffres du réseau restent ceux de la V2.0 (plus récents).
- **Annexes d'un modèle** : `crm_doc_templates.annexe_de` (id du modèle
  principal) + `annexe_no` ; `piece_exigee` (l'annexe n'existe que par ses
  fichiers joints : certificats, bilans…) ; `joint_etude` (le document part
  avec l'étude de marché COMPLÈTE de l'emplacement rattaché au candidat,
  `opp_id` → `market_full_file`, clé `etude:<opp>` — `etude_emplacement_piece`,
  lue par `stage_document_attachments`, `single_document_attachment` et
  `piece_par_cle`). Un seul niveau (l'annexe d'une annexe est refusée,
  `template_annexe_save`) ; aller-retour `annexeDe`/`annexeNo`/`pieceExigee`/
  `jointEtude` : **clé absente = conservé** ; supprimer un modèle rend ses
  annexes autonomes.
- **Reprise UNE fois** `crm_dip_2026_10()` (drapeau `dip_2026_10`, appelée par
  `templates_all`, bilan `dip_2026_10_bilan`) : le DIP + ses 9 annexes, chacune
  un modèle (codes `dip`, `dip-annexe-1`…`9`, type « DIP »), tous reliés à
  l'étape dont le nom contient « DIP » (production : 7 « DIP ») comme
  OBLIGATOIRES, déclencheur manuel. Textes : `app/crm/api/lib/dip_2026_10.php`
  (GÉNÉRÉ depuis l'export Word du Google Doc, aucune donnée de candidat ;
  ensuite les textes vivent dans Paramètres → Documents). Un modèle de code
  `dip` déjà là arrête tout. La **numérotation des articles du contrat**
  (annexe 7 : 1 à 28, 26.1.2…) avait disparu du Google Doc (numérotation
  automatique perdue) : elle est RÉTABLIE d'après la mise en forme (gras +
  petites capitales = article, gras = x.y, souligné = x.y.z) et vérifiée
  contre chaque renvoi du texte (3.2.6, 4.4.1, 8.3.4, 12.1.2, 26.4.1…).
- **Variables** — une clé = une valeur pour TOUS les documents (client : « les
  3 documents doivent être cohérents » : DIP, contrat type, contrat signé) :
  candidat (`civilite`, `nom`, `naissance`, `adresse_domicile`, `email`,
  `telephone` — clé du registre `candidate.phone` —, `zone`, `date`) ;
  **termes, SANS valeur par défaut là où le DIP et le contrat se
  contredisaient** (client : « tout ça doit être des variables ») :
  `com_lancement`, `garantie_bancaire` (retirée en v37 : montant fixé par l'organisme de crédit), `formation_theorique`,
  `formation_pratique`, `redevance_marque`, `redevance_assistance`,
  `com_numerique`, `delai_mobilier` (art. 15.4) ; avec défaut :
  `droit_entree`, `droit_entree_cession`, `redevance_marketing` (1,5 %),
  **`redevance_caisse`** (« 350 € HT … par mois », système de caisse, webshop
  et annexes — contrat art. 8.2.4 / 26.2.4) et **`redevance_cashdro`**
  (« 150 € HT … par mois », monnayeur CashDro OBLIGATOIRE — art. 8.2.5 /
  26.2.5 ; client, oct. 2026 : « dans Redevances, ajouter système de caisse et
  webshop et annexe 350 euros + CashDro 150 euros » ; aussi dans les deux
  listes des redevances mensuelles du DIP ; groupe « Redevances » des
  Conditions du contrat ; lib version 10),
  `ref_territoire` (« l'annexe « Zone de chalandise » »), `territoire`,
  `reseau_points_vente` (3) / `reseau_franchises` (2). **Parties du
  contrat** — l'en-tête et les articles 20 à 23 lisent les MÊMES variables (le
  contrat exemple nommait une société et un associé dans l'en-tête, d'autres
  aux art. 20-21) : `franchise_statut` (« en formation » / « constituée »,
  liste), `franchise_denomination`, `_forme`, `_capital`, `_bce`, `_siege`,
  `_representant`, `associe`, `nationalite`, `situation_matrimoniale`,
  `associe_parts`, `pdv_adresse`, `pdv_surface`, `pdv_surface_vente` (« [-] »
  par défaut : le projet joint au DIP garde ses blancs) ; dates
  `date_contrat` (aujourd'hui, modifiable), `date_signature_dip`, `date_effet`.
- **Paragraphes conditionnels** : `<section data-si="clé=valeur">…</section>`
  (`appliquerSi`, `conditionsDe`, `docmerge.ts`) — le bloc ne reste que si la
  variable vaut cette valeur (casse et accents ignorés), appliqué par
  `mergeDocStrict` (rendus finaux ; l'éditeur garde tout). La génération montre
  une LISTE pour une variable de condition. Utilisés : article 20 et en-tête
  (société en formation / constituée) ; titre « ANNEXE 7 : PROJET DE CONTRAT »
  seulement `dans_dossier=oui` (posé par la génération du dossier : le contrat
  généré seul à l'étape « Signature » s'ouvre sur « CONTRAT DE FRANCHISE »).
- **Valeurs retenues par candidat** : `crm_doc_valeurs` (prospect = NOM, comme
  `crm_documents` ; suit le renommage, part avec l'effacement RGPD), `GET|PUT
  /doc-valeurs`. La génération reprend ce qui a été saisi (auto > retenu >
  défaut) et retient les variables manuelles : le contrat généré à l'étape
  « Signature » reprend les termes du DIP. Le contrat (annexe 7) est relié
  AUSSI à l'étape dont le nom contient « signature » (`dip_lier_signature`) :
  la fiche l'y montre seul (une annexe n'a pas de ligne à part seulement là où
  son modèle principal est relié).
- **Conditions du contrat — réseau, adaptées par lieu** (client, oct. 2026 :
  « les variables des contrats sont les mêmes pour tous les DIP, avec
  possibilité de varier ou adapter pour chaque localisation si nécessaire ») :
  **Légal → Contrats → « Conditions du contrat »** (`ConditionsContrat.tsx` ;
  il vivait dans Paramètres → Documents & mise en page, qui n'en garde qu'un
  lien « Ouvrir Légal → Conditions du contrat → », `onConditions`) — liste « Tout le réseau — tous les DIP » ou
  « 📍 <emplacement> — N adaptées » ; une ligne par condition (montants,
  redevances, formation, contrat, bail commercial, réseau, le lieu : `GROUPES`, libellés et
  défauts lus dans les modèles `dip*`), colonnes fixes (valeur · source
  « 📍 adaptée » / « = réseau » / « défaut » · ↺). Les données du candidat et
  des parties n'y sont PAS (elles restent par candidat). Table
  `crm_doc_termes` (`portee` = `reseau` | `opp:<id>`, `var_key`, `valeur`),
  `GET|PUT /doc-termes` (`doc_termes_lire/_ecrire`, valeur vide = retour au
  réseau / au défaut, audit `doc_termes`). Dans Générer, ces conditions sont en
  LECTURE SEULE (voir « Générer le DIP : fiche, conditions, Cockpit, zone,
  deuxième personne ») ; le DIP lui-même prend celles d'aujourd'hui (lieu >
  réseau > défaut, pas la valeur retenue), le contrat celles de SON DIP. **Ordre à la génération**
  (`GenererDossier`) : source auto → valeur déjà retenue pour le candidat (son
  DIP : `crm_doc_valeurs`) → son emplacement (`oppId`) → (pour `territoire`,
  la zone de chalandise de l'emplacement) → le réseau → défaut du modèle ;
  l'origine est dite à côté du libellé (« ce candidat », « 📍 lieu »,
  « 🗺 zone », « réseau »). Changer une condition du réseau ne touche pas un candidat dont
  le DIP est déjà généré : son contrat reprend SES valeurs.
- **Délai légal (art. X.27 CDE)** : quand `date_signature_dip` et
  `date_contrat` se lisent (`dateFr` : « 1er décembre 2025 », « 26 déc.
  2025 », « 26/12/2025 »), la génération refuse un contrat daté à moins d'un
  mois du DIP (même jour du mois suivant) et le dit.
- **Corrections du DIP demandées par le client** : « marché tunisien » →
  « marché belge » ; « vingt jours » (droit français) → « un mois » (art.
  X.27) aux deux endroits de la conclusion ; extrait de registre du
  franchiseur en Annexe 5 (pas 1, le territoire) ; « testé depuis 2001 » ;
  « Résiliés » (pas « Réalisés ») ; année 2023 ajoutée au tableau du réseau
  (chiffres du DIP « Halle ») ; notes internes d'après la liste des annexes
  retirées. **Formation initiale du Franchisé COMPRISE dans le droit
  d'entrée** (client, oct. 2026 : « formation comprise dans le droit d'entrée,
  uniformiser » — le DIP disait « comprise », le contrat « non comprise ») :
  art. 8.1 (et sa citation dans le DIP), art. 4.1.1, liste de l'art. 26.3.1
  et section 6 du DIP ; puis (« la formation manager aussi comprise ») celle
  du manager / Responsable aussi — seules les formations SUPPLÉMENTAIRES du
  Responsable restent à convenir et facturées (lib versions 7 et 8). Renvois « article 0 » du contrat exemple : propres au fichier Word,
  le modèle du CRM porte 26.2.2 / 26.2.3.
- **Annexe 9 « Programme de formation et compétences à acquérir »** (client,
  oct. 2026 : « rajouter une annexe avec la liste des formations et
  compétences à acquérir ») — section 3 ALIMENTÉE PAR TF BUDDY (voir
  « TF Buddy ») : organisation (`formation_theorique` /
  `formation_pratique`, les MÊMES variables que la section 6 du DIP et
  l'art. 4.1.1 / 26.3.1 du contrat), validation par le formateur, le
  consultant qualité et le Franchiseur (des RÔLES, jamais de noms), les 25
  modules et leurs heures (184 h, « Suivi des compétences » du client) et
  les 60 compétences C001-C060 en cinq blocs (« Tableau Compétences et
  Évaluations ») ; trois descriptions recopiées par erreur dans la feuille
  (pain et petite boulangerie, choux, gâteaux d'anniversaire) ont été
  remplacées par une phrase neutre. Le DIP la cite dans la liste des annexes
  et en section 6. Base existante : créée par `crm_dip_maj` (version 4,
  `dip_annexe_creer` : sous le DIP, ses étapes et son type).
- **Le contrat de franchise = l'annexe 7** (client, oct. 2026 : « le contrat
  de franchise n'est pas encore dans les modèles ») : un seul modèle, un seul
  texte, nommé « Contrat de franchise », type « Contrat » (`dip_type_de`, lib
  `'type' => 'contrat'`), relié à l'étape DIP (annexe 7, titre « ANNEXE 7 :
  PROJET DE CONTRAT » via `dans_dossier`) ET à l'étape « Signature » (généré
  seul : « CONTRAT DE FRANCHISE »). Les listes de modèles (Documents → Modèles,
  Paramètres → Documents) lui donnent EN PLUS sa propre ligne (`aussiSeul`,
  `GenererDossier.tsx` : une annexe reliée à une étape où son modèle principal
  ne l'est pas), « aussi annexe 7 du DIP ». Renommé en base par `crm_dip_maj`
  seulement si le nom est encore celui de la lib (`DIP_ANCIENS_NOMS`).
- **Sauts de page** (client, oct. 2026 : « attention vraiment aux sauts de
  page ») — mesurés sur le PDF du dossier complet (110 pages) : avec
  `@page{margin:0}` et les marges en padding d'un seul `.doc-page`, à partir de
  la 2e page le texte s'imprimait AU RAS du papier, les longues lignes de la
  table des définitions laissaient des demi-pages blanches, des titres et
  « Le Candidat : » restaient seuls en bas de page. Désormais :
  · `PRINT_PAGES` (`docmerge.ts`, glissé en tête par `applyLayout`, pour toute
  mise en page) : `.doc-page` répète ses marges sur chaque feuille
  (`box-decoration-break: clone`), orphelines/veuves 3, titres et phrase
  suivie d'une liste/d'un tableau gardés avec la suite, `thead` répété ;
  · `PRINT_NUMEROS` (glissé APRÈS les styles de la mise en page, seulement si
  elle règle ses marges par les variables `--doc-pad-*` — la nôtre ET celle
  enregistrée en production, `doc_layout`, copie de l'ancienne par défaut — et
  n'a pas déjà ses propres `@bottom-…`) : `@page` 10 mm haut/bas + n° de page
  « n / N » en bas à droite, padding réduit d'autant, `min-height: 277mm` (une
  page d'une feuille reste d'une feuille) ;
  · textes du DIP (`STYLE` de la lib) : longues lignes de tableau coupées
  proprement (`tr` sans `break-inside: avoid`, cellules à orphelines/veuves),
  ligne d'en-tête → `<thead>`, `p.dip-intro` = courte phrase finissant par
  « : » ou sous-titre tout en gras (« 11.2 Agrément du successeur ») gardé
  avec la suite. Contrôle : PDF de Chromium relu page par page (marges,
  titres et annonces en bas de page, pages courtes) — zéro anomalie.
  Un document déjà généré garde sa mise en page d'alors. Le diagnostic des
  données dit si la production a une mise en page propre (`doc_layout`).
- **Pied « Paraphe des parties » sur chaque feuille** (client, oct. 2026 :
  « dans Générer — Contrat de franchise et DIP il faut un footer où je peux
  signer sur toutes les pages, comme dans le fichier Word ») : chaque corps de
  la lib finit par `<div class="doc-paraphe">` (« Paraphe des parties : » + une
  case par partie, comme le pied du Word) — DIP et annexes : Le Franchiseur ·
  Le Candidat ; le contrat (annexe 7) en porte deux sous condition :
  `dans_dossier=oui` → celles du DIP, `dans_dossier=` (généré seul, étape
  « Signature ») → Le Franchiseur · Le Franchisé · L'Associé. `applyLayout`
  (`docmerge.ts`, `printParaphe`) le fait répéter en bas de CHAQUE feuille à
  l'impression (position fixe ; `.doc-page` réserve 24 mm), à l'écran il reste
  à la fin ; UN seul par impression (le premier : le DIP imprimé avec ses
  annexes garde le sien, `RE_PARAPHE`). Relu sur le PDF : 116 pages du dossier
  et 59 du contrat, pied partout, aucun texte dessous. Sous-titres gardés avec
  la suite (STYLE) : gras centré, « (a) <u>…</u> », et tout paragraphe qui
  finit par « : » (classe `dip-intro`, v9 — « … la formule suivante : »
  restait en bas de page, la formule sur la suivante). Contrôle refait avec la
  mise en page de production ET celle par défaut : aucun titre ni annonce seul
  en bas de page ; seules pages courtes = les annexes courtes (chacune sur sa
  page) et la fin du tableau de l'annexe 8. Un document déjà généré
  garde son ancienne mise en page : le régénérer.
- **Version 11 (client, oct. 2026)** — « à la signature du contrat nous
  demandons l'acompte de 50 % du droit d'entrée » : `acompte_droit_entree`
  (« 50 % (cinquante pour cent) », groupe Montants) dans le DIP (tableau
  « Au démarrage » + citation de l'art. 26.1) ET le contrat (26.1.1 : acompte à
  la signature, solde à la prise d'effet, art. 25). **Contrat** : « nom de
  société, siège social, n° de société, fiduciaire, comptable + contact » — n°
  BCE ajouté à l'en-tête (société constituée), `fiduciaire_nom`,
  `comptable_nom`, `comptable_contact` (art. 5.2.7, à côté de l'accès du
  Franchiseur au comptable) ; **annexe « Déclaration d'apport personnel »**
  (« une annexe où le franchisé déclare son apport réel » : `apport_montant`,
  `apport_detail`, `apport_compte`, certification, « Lu et approuvé »), citée à
  l'art. 22 ; art. 28 : « DIP n° {{ dip_numero }} ». **DIP** : **annexe 10**
  « Exemple de bail commercial et notions obligatoires » (loi du 30 avril 1951 :
  9 ans, triennats, renouvellement 3 × 9 ans — demande du 18e au 15e mois —,
  révision ±15 %, cession, transformations, état des lieux, enregistrement,
  garantie ; puis un bail type à compléter, clause de cession au franchiseur) ;
  **annexe 11** « Budget indicatif sur cinq ans » (« le montant donné à
  maturité — 5e année —, 7,5 % par an, un ramp de CA sur 5 ans, les % du
  référentiel ») : bloc `<section data-budget="5ans">` développé à la
  génération (`expandBudget`, `docmerge.ts`) par le compte de résultat du
  référentiel (Implantations → Référentiel, `GET /implantations-ref` →
  `chargerBudget` / `useBudget`, `tfbuddy.ts`) : CA année n = année n+1 ÷ (1 +
  `croissance_ca` %), rubriques / postes / sous-totaux en % et en €, jusqu'à
  l'EBITDA ; `ca_maturite` proposé depuis le CA de l'emplacement (« 640 k€ »
  lu ×1000, source « 📍 emplacement » ; condition par lieu possible) ;
  avertissement (hypothèses, pas des prévisions — le DIP dit que les
  prévisionnels sont ceux du candidat et de son expert-comptable) ; **annexe
  12** « Recherche de subsides et d'aides publiques » (démarche, aides
  régionales / fédérales / communales et où s'informer, tableau de suivi) ;
  **annexe 13 = DERNIÈRE FEUILLE** « Accusé de réception du DIP » (n° du DIP
  `dip_numero` proposé « DIP-AAAA-MMJJ-INITIALES » et retenu, candidat,
  domicile, e-mail/tél, projet, date / lieu / mode de remise, « envoyé par
  DocuSign dans les trois jours », 31 jours, annexes reçues à cocher, double
  signature). **Deux modèles autonomes** (`'seul' => true` dans la lib,
  `dip_modele_seul_creer`, type Contrat, jamais annexe) : **Contrat d'associé**
  (« rajouter le contrat d'associé — en document » : engagement personnel de
  l'Associé — déclarations, solidarité art. 21, implication, contrôle art. 10-11,
  confidentialité art. 14, non-concurrence art. 13, droit art. 19 —, relié à
  l'étape « Signature », généré AVEC le contrat par l'assistant) et **Avenant
  au contrat de franchise** (`avenant_no`, `_objet`, `_articles`, `_texte`,
  `_effet`, `_date`). **31 jours** : `DELAI_DIP_JOURS` / `finDelaiDip`
  (`GenererDossier.tsx`, lus par Générer — refus d'un contrat daté trop tôt,
  plus pour le DIP ni l'avenant —, l'assistant et le suivi) ; l'étape
  « Signature » réglée « 1 mois » passe UNE fois à 31 jours
  (`crm_delai_signature_31j_2026_10`, drapeau du même nom, `state_rev`).
- **Version 12 : l'annexe 10 devient le « Cadre de bail commercial et exemple
  de bail »** (client, oct. 2026 : son « Cadre de bail L'Atelier By — v3 » +
  « vérifier le socio-économique », clauses à ajouter, « réadapte le fichier, le
  générer et le mettre en annexe pour le DIP ») : 1. le cadre (durée et sortie,
  loyer, puis les SEPT clauses que le BAILLEUR signe dans le bail — caractère
  accessoire, lié et subordonné au contrat ; substitution et cession libre,
  reprise gratuite par le franchiseur ou un tiers désigné ; sous-location ;
  droit de préemption sur l'immeuble ; clause suspensive de financement, bail
  nul, loyers dus jusqu'à la rupture payés ; permis socio-économique ; fin du
  bail —, puis « 1.4 À vérifier avant de signer » : permis socio-économique
  (implantation commerciale, en général au-delà de 400 m² nets), urbanisme,
  environnement, commerce alimentaire, validation par le franchiseur) ; le
  rappel DIP → un mois (31 jours) → contrat, le bail JOINT au contrat ; 2. les
  notions obligatoires (loi de 1951) ; 3. un bail type conforme au cadre (le
  franchiseur intervient pour les articles 3, 11, 12 et 16). Variables du
  groupe « Bail commercial » des Conditions du contrat (adaptables par lieu) :
  `bail_preavis`, `bail_paliers`, `bail_deduction`, `bail_preemption_delai`,
  `bail_financement_delai`, `bail_permis_delai`. Le DIP (§ 4, liste des
  annexes), le contrat (art. 23) et l'accusé (annexe 13) le citent ; nom de
  l'annexe changé par `DIP_ANCIENS_NOMS`. **Aucun tiret long (— ni –) dans les
  annexes du bail** (client : « retirer les tirets longs ») : virgules, deux-points,
  parenthèses ; « Article 1 : Objet ». Le même cadre en PDF (2 pages, charte de la
  marque) : `lib/cadre-bail-v4.pdf`, joint au point « Bail commercial » du
  countdown (voir « Countdown »).
- **Version 13 : « Convention de prêt avec garantie »** (client, 31 oct. 2026 :
  son document Word « Convention prêt CC garantie V01 », « c'est un vrai document,
  récupère les variables ») : modèle AUTONOME `convention-pret` (type Contrat,
  `'seul'`), relié à l'étape « Signature » SANS être obligatoire (`'facultatif'`
  → `dip_lier_signature($id, false)` : à générer si nécessaire). Le Prêteur
  (`preteur_texte`, zone de texte) prête à la société du franchisé (MÊMES clés
  que le contrat : `franchise_forme`, `_denomination`, `_siege`, `_bce`,
  `date_contrat`) `pret_montant` pour `pret_objet` au taux `pret_taux` (4,5 %,
  groupe « Convention de prêt » des Conditions du contrat) ; garantie =
  conversion des sommes dues en actions des `pret_actionnaires` (pacte
  d'actionnaires en annexe 4) ; `pret_actions_franchiseur` (considérant B),
  `pret_date`. Annexes citées : contrat de franchise, échéancier, mandat de
  prélèvement, pacte d'actionnaires. Corrigé par rapport au Word : la date
  d'échéance est « reprise en Annexe 2 » (l'échéancier ; le Word disait 3, le
  mandat) ; ajoutés : « Fait à … », signature des actionnaires visés à l'art. 3
  (le texte les dit signataires), paraphe Prêteur · Société. Aucune donnée de
  la société du Word (dénomination, siège, BCE) dans le modèle. Carte et
  « 🖨 Imprimer en PDF » dans Registre légal → DIP et contrat (badge « Prêt »
  des générés).
- **Versions 14 et 15 : « Pacte d'actionnaires »** (client, 31 oct. 2026 : son
  Word « Pacte » rédigé par l'avocat, l'annexe 4 de la convention de prêt ; puis
  ses réponses aux notes de l'avocat) : modèle AUTONOME `pacte-actionnaires`
  (type Contrat, `'seul'`, facultatif à l'étape « Signature », comme la
  convention). Parties : (1) **ASIMA**, l'Actionnaire Franchiseur (client :
  « Asima » — c'est aussi le franchiseur du contrat, la note de l'avocat sur la
  licence de marque tombe), siège, BCE et représentant en conditions du réseau
  (`franchiseur_siege`, `franchiseur_bce`, `franchiseur_representant` = « Monsieur
  Sam Verheyden » ; groupe « Le franchiseur (ASIMA) ») ; (2) l'Actionnaire
  Franchisé (`associe`, `adresse_domicile`) ; en présence de (3) la Société (les
  clés `franchise_*` du contrat, `franchise_representant` compris) et, quand une
  convention de prêt l'accompagne, de (4) **le Prêteur** (`preteur_texte`, la clé
  de la convention ; client : « oui » à la question de l'avocat) — il signe et
  paraphe (quatre cases), « Les Parties sub (1) à (4) ». `date_contrat`,
  `pacte_date` (aujourd'hui). Actionnariat : `pacte_actions_franchise` et
  `pret_actions_franchiseur` (la MÊME clé que la convention), parts
  `pacte_part_franchise` / `pacte_part_franchiseur` (95 % / 5 %). Groupe
  « Pacte d'actionnaires » des Conditions du contrat (réseau, adaptable par
  lieu) : les deux parts, `pacte_seuil_impaye` (10.000,00 euros, art. 4.1 et
  6.1.1), `pacte_multiple_ebe` (4,5, la formule de valorisation de l'art.
  6.3.1 : note de l'avocat « adopter la meilleure formule »), `pacte_duree`
  (« neuf (9) » : l'avocat recommande la durée du contrat de franchise).
  `pacte_pret` (oui / non, liste à la génération) garde ou retire tout ce qui
  parle du prêt : le Prêteur partie (4), cas (g) de l'art. 6.1.1, paiement par
  transfert de la créance du prêt (6.3.1), annexe 3. **En ROUGE
  (`color:#B42318`) les clauses que l'avocat doit confirmer** (client : « à
  confirmer, mettre en rouge ») : 6.2.4 (créance transférée = remboursée), la
  phrase ajoutée d'après sa note « si le Prêteur n'est pas l'Actionnaire
  Franchiseur, le prêt est considéré comme remboursé à due concurrence », et le
  paiement du prix sous 45 jours (6.3.1). Une fois confirmées : retirer le
  rouge (Paramètres → Documents, ou nouvelle version de la lib). Compte
  « CARPA » (français) → « compte de tiers (compte qualité) de l'avocat »
  (client : « oui »). Annexe 2 « Acte d'adhésion » reproduite (nouvelle page ;
  date du pacte et Société remplies, le reste en pointillés). Corrigé par
  rapport au Word (forme seulement) : renvoi cassé « Erreur ! Source du renvoi
  introuvable » → Annexe 2 ; « Offrant » défini à l'art. 7.2.1 (pas 7.1.1) ;
  la Notification de Cession est faite par l'Actionnaire Cédant (7.3.1, pas
  « l'Actionnaire Offrant ») ; « à la Centrale » → « à l'Actionnaire
  Franchiseur » (6.3.1) ; titres renumérotés I à V (deux « TITRE III ») ;
  « Action d'adhésion » → « Acte » ; annexe de la convention = 3 (le Word disait
  2 sur sa page) ; « de de », accents, accords ; « (15) jours ouvrés » →
  « quinze (15) » ; parties numérotées. Liste des annexes, puis « Fait à » et
  signatures, chacun d'un seul tenant (`break-inside: avoid`). Sans tiret long.
  Aucune donnée du Word (sociétés, personnes, BCE) dans le modèle.
  `defsConditions` (`ConditionsContrat.tsx`) lit aussi `convention-pret` et
  `pacte-actionnaires` : le groupe « Convention de prêt » restait caché.
  L'ancien modèle « Pacte d'associé » (`pacte-d-associe`, créé à la main en
  production, 0 document généré) est DÉSACTIVÉ une fois (client : « take
  off ») par `crm_pacte_associe_retire_2026_10()` (drapeau du même nom,
  `templates_all` et `read_state`, bilan `…_bilan` lu par le diagnostic des
  données) : plus dans la fiche ni dans Générer ; rien n'est effacé, il se
  réactive dans Paramètres → Documents.
- **Version 20 : texte français corrigé** (client, 31 oct. 2026 : « corrige le texte
  français ») — erreurs du texte source relevées à la traduction NL : contrat art. 15.4
  (« mention du droit du Franchiseur »), art. 8.3.4 (« à première demande du
  Franchiseur »), art. 19 (phrase tronquée → « tribunaux de l'entreprise francophones du
  siège social du Franchiseur, même en cas de référé… »), « bases de données des marques
  Benelux », « légitimement » ; DIP : « article I.11, 2° » (×3), « signée par ASIMA »,
  « signé le 25/08/2022 avec JDSO FOOD », « dans la base de données des marques Benelux »,
  « état général du marché (article X.28 du CDE). », « franchisés du Réseau », « Point de
  Vente » au lieu de « restaurant » (§ III.2), perspective d'ouverture sans redite. La NL du
  DIP suit (`DIP_ANCIENS_NL`). Restent au client / à l'avocat : la forme juridique d'ASIMA
  (bv ?), la relecture juridique de la NL.
- **Version 21 : les « à compléter » deviennent des variables** (client, 1er nov. 2026 :
  « me sortir tous les champs à compléter ») — la marque (`marque_office`,
  `marque_titulaire`, `marque_date`, `marque_numero`, `marque_classes` : définition du DIP,
  définition « Marque » et art. II.1 du contrat ; l'ancien texte disait « numéro
  020230282ATELIERBY dans les classes Marque figurative »), `nom_domaine` (groupe
  « Contrat »), `formation_cessionnaire` (« Formation », art. 26.3.1 C), `stock_depart`
  (« Montants », DIP chapitre III) des Conditions du contrat (vides = « À fixer ») ;
  l'indexation (art. 26.5 : `indexation_debut`, `indexation_indice`, « [-] » dans le projet
  joint au DIP) ; « [dénomination sociale du Franchisé] » lit `franchise_denomination`.
  Restent des blancs VOULUS : le bail type de l'annexe 10 ([montant], [IBAN]…, à remplir avec
  le bailleur), les « Fait à ……… » des signatures, l'acte d'adhésion (annexe 2 du pacte).
- **Variables d'ANNEXE : la marque** (client, 1er nov. 2026 : « les variables de la marque
  ne sont pas des variables de contrat : les mettre dans l'annexe, dans une fenêtre variables
  de l'annexe, avec lecture du PDF qui reconnaît les champs » ; « les variables du DIP sont
  seulement celles de ce DIP, pas des données générales identiques à chaque DIP ») :
  `VariablesAnnexe.tsx` (`ANNEXE_VARS`, `CLES_ANNEXE` : annexe 2 → les cinq `marque_*` + l'office
  en NL `marque_office.nl`), z-index au-dessus de Générer, Échap = elle seule — les certificats
  déposés pour l'annexe (lisible / « scan · illisible » / N champs reconnus, « Texte » = ce que
  pdftotext en tire, 👁 Voir), puis chaque variable : valeur · ce qui est LU (« ↙ » pour
  reprendre, « Reprendre tout ce qui est lu »). Lecture : `GET /legal/annexe-lire/<code>`
  (`legal_annexe_lire`, `legal_lire_marque`, `lib/legal.php`) — codes INID de l'OMPI des
  certificats EUIPO / OBPI ((111) n°, (151) date d'enregistrement, (220) dépôt, (732)
  titulaire, (511) classes), sinon les libellés FR / NL / EN ; office reconnu (EUIPO, OBPI) avec
  son nom FR et NL ; date en jj/mm/aaaa, classes « 30, 35, 43 » (neutres en NL). Rangées comme
  valeurs du réseau (`crm_doc_termes` « reseau ») ; depuis le 5 nov. 2026 AUSSI dans le groupe « La marque »
  des Conditions du contrat (même stockage ; voir « Données du DIP : la fiche ou le référentiel »). Dans
  Générer : jamais un champ ; manquantes = « À compléter dans l'annexe : Annexe 2 — variables
  … » et « ⚠ variables » dans la colonne de l'annexe ; bouton « ⚙ Variables de l'annexe n/5 »
  dans l'onglet de l'annexe ; aussi Registre légal → DIP et contrat (colonne FIXE « Variables »
  de 128 px des annexes du DIP). **Les conditions générales du réseau** sont REPLIÉES dans
  Générer (« Conditions générales du réseau · N à fixer / N ✓ ») : le formulaire ne montre que
  ce qui est propre au dossier ; les conditions manquantes restent nommées en bas.
- **Version 22 : trois études de marché sur l'emplacement** (client, 1er nov. 2026 : « annexe 4 du DIP
  = pré-étude de marché ; rajouter une annexe pour le contrat avec l'étude de marché certifiée,
  aussi à uploader dans la fiche de l'emplacement ») : Emplacements → Éditer → Études de marché =
  Pré-étude (« Annexe 4 du DIP ») · Étude complète · **Étude certifiée** (« Annexe du contrat »,
  `crm_cd_opportunities.market_cert_file`, slot `cert` de `/opportunities/{id}/market-file`, Fichiers
  `om:<opp>:cert`, `marketCert`). `crm_doc_templates.joint_etude` dit QUELLE étude part avec un
  modèle : 0 aucune · 1 complète · 2 pré-étude · 3 certifiée (`template_joint_etude` → '' / full /
  pre / cert, API `etude`, Paramètres → Documents : liste « Joint l'étude de marché ») ; l'annexe 4
  passe à 2, le contrat (annexe 7) à 3 (`crm_dip_maj`, seulement depuis l'ancien réglage). Le
  contrat a une annexe « ÉTUDE DE MARCHÉ CERTIFIÉE » (FR/NL) : généré seul, « jointe à la présente
  annexe » (`data-etude="certifiee"`) ; dans le DIP (`dans_dossier=oui`) « sera jointe lors de sa
  signature ». **La certifiée ne part qu'avec un document qui porte ce marqueur**
  (`etude_pour_document`) : le projet de contrat du DIP ne l'emporte jamais. Clés de pièce
  `etude:<opp>` (complète), `etude:<opp>:pre`, `etude:<opp>:cert`. Générer : « 📎 pré-étude /
  ⚠ pas de pré-étude » sur l'annexe 4 ; contrat seul : « Annexe du contrat : … » sous le
  formulaire. Localisations : « Pré-étude (annexe 4 du DIP) » urgente dès l'étape 5, « Étude
  certifiée » dès l'étape 7. Texte de l'annexe à faire relire (avocat).
- **Version 24 : une seule série d'annexes, DIP et contrat** (client, 1er nov. 2026 : « rajouter une
  annexe 14 pour l'étude de marché certifiée (à cocher pour contrat) » ; « territoire concédé et zone
  de chalandise sont la même annexe ») : liste des annexes du DIP — « ANNEXE 1 : TERRITOIRE CONCÉDÉ
  (ZONE DE CHALANDISE) », « ANNEXE 14 : ÉTUDE DE MARCHÉ CERTIFIÉE (JOINTE AU CONTRAT DE FRANCHISE LORS
  DE SA SIGNATURE) » ; accusé de réception (annexe 13, toujours la DERNIÈRE feuille du DIP : l'annexe
  14 ne part qu'avec le contrat) — case « Annexe 14 · Étude de marché certifiée, à cocher à la
  signature du contrat de franchise » ; contrat — « ANNEXE 1 : TERRITOIRE CONCÉDÉ (ZONE DE
  CHALANDISE) » avec la MÊME carte que l'annexe 1 du DIP (`data-carte="zone"`), « ANNEXE 14 : ÉTUDE DE
  MARCHÉ CERTIFIÉE » ; `ref_territoire` = « l'annexe 1 « Territoire concédé » » (NL « bijlage 1
  “Toegekend grondgebied” », l'ancien défaut remplacé en base seulement s'il était encore celui de la
  lib). FR + NL.
- **Version 25 : UNE série d'annexes pour le DIP et le contrat** (client, 1er nov. 2026 : « série
  unique de document, choisis la plus complète ») — 0 à 13 = le DIP (13 = accusé, dernière feuille
  du DIP), 14 = étude de marché certifiée, **15 = Déclaration d'apport personnel** (texte du
  contrat, art. 22 ; contrat d'associé : « l'annexe 15 »), **16 = Modèle de pratique comptable**
  (art. 5.2.7 ; « ANNEXE 16 » dans le contrat : joint / « sera remis lors de la signature »), 17 et
  18 = annexes du DIP v29 (voir « Version 29 »), 19 = créer sa société (v66), 20 = communication et concept (v67), 21 à 30 libres pour d'autres pièces du contrat. Le DIP les liste toutes (IV - Liste des annexes : 15 et
  16 « jointe / remis à la signature du contrat ») et l'accusé (annexe 13) a leurs cases « à cocher
  à la signature » ; titre de l'annexe 1 du DIP « (ZONE DE CHALANDISE) ». Un numéro = la MÊME
  annexe partout : dans le registre, « Annexe du contrat » propose la série (`LEGAL_SERIE`,
  `legal_serie()` rendu par `GET /legal/docs` en `serie`, `legal_contrat_libre`) — seuls 2
  (certificats), 3 (marché général), 5 (bilans), 16 et 21-30 accueillent une pièce du registre, les
  autres viennent du CRM (texte, carte, étude de l'emplacement) : grisés, 422 au serveur. Reprise
  UNE fois `legal_serie_2026_11()` (drapeau du même nom, bilan `…_bilan`) : le modèle de pratique
  comptable 5 → 16, un document au numéro de SON annexe du DIP le garde, les autres → 17, 18… ;
  les pièces jointes au contrat sont renommées (« Annexe 16 — … », position 1016). Le seed du
  modèle comptable ne tournait plus sur une base neuve (`legal_schema_v` === '2' jamais vu) :
  `>= 2`. Registre → DIP et contrat : « Annexes du contrat » rangées par numéro (1 · 2 · 14 · 15 ·
  16…). Les conventions de prêt et pacte gardent LEURS annexes (1 à 4 / 1 à 3) : autres documents.
- **Modèles lus = jamais « introuvables » sur un échec** (client, 1er nov. 2026 : Registre légal → DIP et
  contrat disait « ⚠ Les modèles du DIP et du contrat de franchise sont introuvables » alors qu'ils
  étaient en base — la lecture de `/doc-templates` avait raté pendant une mise en ligne, et `listTemplates`
  rendait `[]`) : `lireTemplates` (`api.ts`, null = échec), `relireTemplates` (App : seconde tentative
  après 4 s), état `templatesLus` ('lecture' · 'ok' · 'echec', props de `VueMarque` / `ModelesLegaux`) →
  « Lecture des modèles… » puis « n'ont pas pu être lus » + « ↻ Réessayer » ; « introuvables » seulement
  quand la lecture a réussi sans eux. Diagnostic des données : lectures de `/doc-templates` (journal d'accès).
- **Version 23** : annexe 6 = le réseau (voir « Développement → Réseau et annexe 6 du DIP »).
- **Version 26** : annexe 6 sans « Les entreprises du réseau » (l'exploitant passe dans le tableau).
- **Version 27** : annexe 11 — « Le chiffre d'affaires de la cinquième année, celle d'un Point de
  Vente arrivé à maturité, est le chiffre d'affaires potentiel retenu pour ce Point de Vente à
  l'issue de la pré-étude de marché (annexe 4) » (FR + NL) ; le montant est celui validé sur la fiche.
- **Version 28 : « Période de lancement » du contrat** (client, 1er nov. 2026 : « Période de
  lancement et garant d'ouverture » + la clause qui la verrouille ; choix : contrat seul, article
  4.5, prolongation à la charge du franchisé, le garant évalue pour le parcours tremplin) :
  **article 4.5** à la fin de l'article 4 (aucun article renuméroté) — 4.5.1 objet (les six
  premières semaines, « Période de Lancement ») · 4.5.2 garant d'ouverture (à temps plein ; depuis la v35 au
  rythme `lancement_garant_presence`), compris dans la redevance forfaitaire initiale · 4.5.3 paramètres fixés par le franchiseur (volumes par
  famille, assortiment, horaires, effectif minimum par créneau, présentation), demande d'adaptation
  tranchée sous 48 h · 4.5.4 fin : six semaines, ou plus tôt si rupture avant 17 h sous
  `lancement_rupture_max`, production à ± `lancement_ecart_production`, panier et tickets / heure au
  niveau cible communiqué avant l'ouverture ; présence réduite dès la 4e semaine (v35 : en deçà du
  rythme de 4.5.2) · 4.5.5
  prolongation par semaine, au plus `lancement_prolongation_max`, **à la charge du franchisé** ·
  4.5.6 évaluation écrite du franchisé pour le **parcours tremplin**, EN ROUGE (terme à définir,
  à confirmer par l'avocat) · 4.5.7 manquement au sens de **12.1.2** (avec mise en demeure ; la
  liste de 12.1.2 cite 4.5). **4.3.3** « Aide à l'ouverture » renvoie à 4.5 (l'« animateur 4 jours »
  le contredisait). **Art. 8.1** : la redevance forfaitaire initiale comprend aussi le garant pendant
  les six premières semaines. 8.1 et la liste de 12.1.2 changent AUSSI dans leur citation par le
  DIP. **NL** : même squelette et mêmes variables (« Lanceringsperiode », « openingsbegeleider »,
  « springplanktraject »), défauts NL, à relire par le juriste. Groupe « Période de lancement » des
  Conditions du contrat ; `lancement_rupture_max` SANS défaut (à fixer avant le prochain DIP), les
  deux autres avec celui du texte (10 %, quatre semaines). Le texte explicatif de la période
  (procédure d'ouverture) n'est ni dans le DIP ni dans le contrat.
- **Version 29 : annexes 17 à 20 et redevances 2 % · 2 % · 2,5 %** (client, 2 nov. 2026 : grille des
  contrôles, « Marque 2 %, Assistance 2 %, Marketing 2,5 % — redevance mensuelle », ce que comprennent
  le droit d'entrée et les royalties, rétro-planning depuis la signature, « Accompagnement commercial à
  l'ouverture et programme de fidélisation ») — FR + NL, NL à relire :
  · **Annexe 17** « Ce que comprennent le droit d'entrée et les redevances » : tableau des redevances
  (variables), compris / non compris, formation continue (= redevance d'assistance, art. 26.3.2 — la
  « formation 2 % » du client), business plan et investissement (base prudente), recommandations
  financières (`bfr_conseille` 15.000 €, `ligne_credit_conseillee` 30.000 €, leasing). EN ROUGE « [À
  CONFIRMER] » (TOUS tranchés en v35 : compris, texte aligné) les points du client qui contredisaient le contrat : première publicité de lancement
  comprise (le contrat fait payer `com_lancement`, art. 7.1), accompagnement 7 premiers jours et coach
  du 5e au 15e jour à `coach_tarif` (350 €/jour ; tranché en v35 : retiré) — l'art. 4.5 donne SIX semaines de garant compris —,
  plans d'architecte, étude « Geo Consulting » (le DIP la met à charge du candidat, II.A.8).
  · **Annexe 18** « Grille des contrôles » : autocontrôle chaque jour, consultant 1×/mois annoncé,
  Marque 1×/trimestre annoncée ou non, client mystère 1×/trimestre, visite surprise 1×/semestre ;
  bordereau de l'art. 4.4.3 ; contrat 4.4.3 y renvoie.
  · **Annexe 19** « Rétro-planning de l'ouverture » : S (signature) → J (ouverture) → lancement, repères
  du countdown (J-120 bail, J-90 permis, travaux J-61 à J-23…), `delai_signature_ouverture` (« quatre
  à six mois… », indicatif, à vérifier).
  · **Annexe 20** « Accompagnement commercial à l'ouverture et programme de fidélisation » : suivi sur
  place (art. 4.5, 7.1, 7.2, annexe 18), parcours de 4 visites (vouchers, 3/3/5/7 €, cadeaux 10/15 € et
  tarte 19,90 € de simulation), modalités et financement « [À CONFIRMER] » (l'« usine »), 13 470 € de
  valeur publique, simulation 108,33 €/client/mois (8 125 à 32 500 €, 390 000 € sur 12 mois, sans
  garantie), avis Google sans condition ; liste rouge « À confirmer avant la remise ».
  · **Redevances** : défauts de la lib et conditions du RÉSEAU posées une fois
  (`crm_redevances_2026_11`, drapeau `redevances_2026_11`, ancienne valeur dans
  `redevances_avant_2026_11`, une condition adaptée pour un LIEU n'est pas touchée et nommée dans
  `redevances_2026_11_bilan`) ; 8.2.3 calculée sur le CA (plus « forfaitaire ») ; 8.2.2 dit que
  l'assistance couvre la formation permanente. Un DIP déjà généré garde ses valeurs.
  · DIP : liste des annexes, renvois (II.A.6, II.A.9, II.E, III.5), accusé (annexe 13) avec 17-18.
  **L'accusé reste la DERNIÈRE feuille** : `rangAnnexe` (`api.ts`) le range après 17-18 (Générer, lecture
  du dossier, Registre légal). Série unique : 17-18 produites par le CRM (`LEGAL_SERIE`), 19-30 libres (19 repris par la v66, 20 par la v67) ;
  un document du registre qui portait 17-20 est passé à 21+ une fois (`legal_serie_17_20_2026_11`, bilan).
  Conditions du contrat : `bfr_conseille`, `ligne_credit_conseillee` (Montants), groupe « Ouverture et
  accompagnement » (`delai_signature_ouverture` ; `coach_tarif` retiré en v35).
  · **Les annexes 19 et 20 ont quitté le DIP en v30** : voir « Version 30 ».
- **Version 30 : « Guide pré-ouverture », hors DIP et hors contrat** (client, 4 nov. 2026 : « mettre
  les annexes 19 et 20 dans le Guide pré-ouverture, hors DIP et hors contrat, mais comme document à
  gérer au niveau des annexes ») — modèle AUTONOME `guide-pre-ouverture` (type « Guide »,
  `dip_type_de`, `'seul'`, relié à l'étape « Signature » SANS être obligatoire) : page de garde
  (franchisé, point de vente, date ; document d'accompagnement, le Contrat prévaut ; sommaire) et SES
  annexes, gérées comme celles du DIP (`annexe_de` / `annexe_no`, clé `'parent'` dans la lib,
  `dip_annexe_creer($m['parent'])`) : **Annexe 1** `guide-pre-ouverture-annexe-1` « Rétro-planning de
  l'ouverture » (l'ancienne annexe 19) · **Annexe 2** `guide-pre-ouverture-annexe-2` « Accompagnement
  commercial à l'ouverture et programme de fidélisation » (l'ancienne 20, rouges « [À CONFIRMER] »
  gardés). Générer + 2 annexes depuis la fiche (étape Signature) ou Documents → Modèles. FR + NL
  (« Gids vóór de opening », NL à relire). Base existante : `crm_dip_maj` RENOMME d'abord les codes
  `dip-annexe-19` / `-20` (mêmes lignes : un document généré garde son modèle ; cible déjà là =
  l'ancienne désactivée), puis les rattache au guide (`annexe_de`, n° 1 / 2, liens d'étape du guide ;
  bilan « (rattachée) »). Le DIP (IV, III.6-7) et l'accusé (cases 19-20) ne les citent plus ; renvois
  explicites dans le guide (« annexe 10 du DIP », « annexe 18 du DIP »…). `LEGAL_SERIE` : 19 et 20
  redeviennent libres. Conditions du contrat : `defsConditions` lit aussi `guide-pre-ouverture*`.
  · **Dans la chaîne des contrats** (client, 4 nov. 2026 : « ajoute le guide dans la chaîne des
  contrats ») : maillon `guide-pre-ouverture` — déclencheur l'étape « Signature », condition « Si le
  contrat est signé », facultatif — juste avant l'avenant (`chaine_defaut`, `CHAINE_DEFAUT`) ; une
  chaîne déjà enregistrée le reçoit UNE fois (`chaine_guide_2026_11`, appelée par `chaine_lire`).
  Assistant franchisé : frise de l'étape 5 (« si signé » avant, puis à générer / ✓ date) et liste de
  l'étape 4 (« à l'étape « … » »). « Enregistrer la chaîne » fait suivre aux ANNEXES d'un maillon qui
  ne sont pas elles-mêmes des maillons l'étape de leur modèle principal (`chaine_ecrire`).
- **Version 31 : « Guide des formations et compétences », l'annexe 9 du DIP y renvoie** (client, 4 nov.
  2026 : « ajouter aussi dans la chaîne le Guide des formations et compétences » puis « créer un nouveau
  guide et l'annexe renvoie au guide de formation & compétence ») — modèle AUTONOME
  `guide-formations-competences` (type « Guide », `'seul'`, `'etape_formation'` : relié à la première
  étape dont le nom contient le MOT « formation » — `dip_etape_formation`, « Information » ne compte
  pas —, à défaut « Signature » ; facultatif) : en-tête (franchisé, point de vente, date), document
  d'accompagnement (le Contrat prévaut), 1. organisation (`formation_theorique` / `formation_pratique`,
  les mêmes variables), 2. les 25 modules, 3. compétences et 4. évaluations lues dans TF Buddy
  (`data-tfbuddy`, déplacés de l'annexe 9). **L'annexe 9** garde son titre et l'organisation, puis
  « 2. Programme détaillé : le Guide des formations et compétences » (remis avant la formation
  initiale, consultable sur demande avant la signature) — plus de TF Buddy dans le DIP. FR + NL
  (« Gids voor opleidingen en competenties », NL à relire). Chaîne des contrats : maillon après le
  Guide pré-ouverture (condition « si signé », facultatif ; reprise `chaine_guide_formation_2026_11`).
  Un guide déjà en base n'est plus relié de nouveau à « Signature » par `crm_dip_maj` (la chaîne a pu
  le déplacer). Assistant franchisé : les deux guides dans la frise de l'étape 5.
- **Version 32 : le Guide des formations et compétences en DIX BLOCS** (client, 4 nov. 2026 : le
  référentiel v25 — 53 formations, 56 compétences, 4 plans par profil — et son tableau « qui forme quoi,
  quand, compris dans » ; « pour chaque candidat le nom des formateurs pour chaque section, qui doivent
  signer en fin de cours et confirmer les compétences » ; maquette validée) : en-tête, **tableau de suivi**
  (bloc · formations · formateur `{{ formateur_n }}` + rôle · points · validé le), 1 organisation, 2 les 25
  modules, 3 qui forme quoi et quand (la ligne incomplète du client en rouge « [À CONFIRMER] » ; la
  « redevance de formation » = la redevance d'assistance, art. 8.2.2), 4 catalogue (53 FO), 5 compétences
  (56), 6 plans par profil, 7 évaluations TF Buddy (`<section data-tfbuddy="formations" data-no="7">` :
  `data-no` = le numéro du titre, `expandTfbuddy`), 8 **une fiche de validation par bloc** (formateur,
  dates, chaque point Acquise / À revoir, signatures formateur + franchisé). Les blocs : `lib/formation_blocs.php`
  (GÉNÉRÉ depuis le référentiel, aucun nom ni budget) — les MÊMES que l'application mobile. Variables
  `formateur_1` … `formateur_10` (manuelles, défaut « …………… », retenues pour le candidat ; PAS dans les
  Conditions du contrat : c'est propre au candidat — elles se posent dans « Application mobile »). FR + NL.
- **Version 33 : phases, niveaux, bloc 11** (client, 4 nov. 2026 : « dans la gestion de compétences pouvoir
  noter des niveaux, ensuite si elles sont pré-ouverture, à l'ouverture ou en continu » ; maquette validée,
  « ok pour les 3 ») : ONZE blocs (11 = Formation continue, 10 formations FO-06, 18, 29, 43, 45, 13, 19, 24,
  05, 41) ; le tableau de suivi (colonne Phase) et les fiches de validation (Phase · Visé · niveau atteint à
  entourer 1-5) sont des `<section data-formation="suivi|fiches">` que la génération remplace par le HTML
  du serveur (`fmt_guide_html`, rendu par `GET /formation/referentiel` → `guide`, posé par `chargerTfbuddy`
  → `poserFormation`, `expandFormation` dans `expandDocCharts`) : le guide imprimé suit les réglages du CRM ;
  le contenu de la section (référentiel de départ) ne sert que si la lecture échoue. `formateur_11`. FR + NL.
- **Version 34** : fiches de validation du guide = Bloquante · Réussi ☐ · Pas réussi ☐, et sous chaque
  formation notée les 5 pôles à entourer de 1 à 5 (`fmt_guide_html`, suit les réglages du CRM).
- **Version 35 : rythme du garant d'ouverture** (client, 5 nov. 2026 : « 2 sem 5/7 + 4 sem 3/7 ») —
  variable **`lancement_garant_presence`** (groupe « Période de lancement » des Conditions du contrat,
  adaptable par lieu ; défaut « cinq (5) jours sur sept (7) pendant les deux (2) premières semaines,
  puis trois (3) jours sur sept (7) pendant les quatre (4) semaines suivantes », NL « vijf (5) dagen op
  zeven (7)… ») lue par : contrat 4.5.2 (plus « à temps plein »), 4.5.4 (indicateurs atteints = présence
  réduite « en deçà du rythme prévu à l'article 4.5.2 », plus « dès la 4e semaine »), 8.1 et sa citation
  dans le DIP (« selon le rythme prévu à l'article 4.5.2 »), annexe 17 (compris : l'accompagnement avant
  l'ouverture puis le garant six semaines à ce rythme — le point rouge « 7 premiers jours + coach du 5e
  au 15e jour à 350 €/jour » est TRANCHÉ et retiré, `coach_tarif` supprimé ; non compris : la
  prolongation au-delà des six semaines, art. 4.5.5, sans tarif dans le texte), Guide pré-ouverture
  annexe 1 (ligne « J à J + 6 semaines »). Puis (« rajouter frais de recrutement et de suivi pré-ouverture ») :
  art. 8.1 (et sa citation dans le DIP) et l'annexe 17 comptent dans le droit d'entrée **les frais de
  recrutement et de sélection du franchisé** (analyse de la candidature, entretiens, journée d'immersion,
  validation du dossier) et **le suivi pré-ouverture** (de la signature à l'ouverture : rétro-planning,
  countdown partagé, points de suivi avec le consultant). Enfin (« 1. oui 2. oui, retirer le à confirmer ;
  rajouter que le franchisé doit donner son aval pour l'emplacement ») : **tarif de la prolongation**
  `lancement_prolongation_tarif` (« 350 € HT … par jour de présence du garant d'ouverture », NL « 350 € excl.
  btw … », groupe « Période de lancement ») cité par 4.5.5 et l'annexe 17 (non compris) ; les trois
  « [À CONFIRMER] » rouges de l'annexe 17 sont TRANCHÉS (compris) et le texte suit : **recherche du local** =
  assistance du franchiseur comprise dans la redevance initiale (contrat 4.3.1, préambule (e), DIP chap. II
  « 4 - Recherche du local ») et **aucun emplacement sans l'AVAL ÉCRIT du franchisé**, qui reste seul
  responsable du choix ; **plans de l'Architecte** (adaptation et exécution) compris (4.3.2) ; **conception du
  plan de communication de lancement et première publicité** compris (7.1), le budget `com_lancement` s'y
  ajoute (non compris) ; **étude de marché Geo Consulting** comprise (DIP II.A.8 : seule une étude
  complémentaire reste à charge). FR + NL (NL à relire). PDF relus (DIP 145 p., contrat 66 p.).
  · **Relecture de concordance** (client, 5 nov. 2026 : « refais un check si tous les documents sont
  concordants ») — contrôle mécanique des 25 modèles (variables déclarées, mêmes variables, mêmes balises
  et mêmes `data-si` en FR et NL : aucun écart) puis sujet par sujet (garant, redevances, droit d'entrée,
  local, architecte, communication, études, délais, numéros d'annexes). Corrigé : **annexe 8** — la ligne
  « Plans d'adaptation… et plans d'exécution » disait 14.000 € à charge du candidat → « Compris dans le
  droit d'entrée · Article 4.3.2 du Contrat » ; son titre (« … et autres dépenses spécifiques liées à
  l'Enseigne », accents) repris dans la liste des annexes du DIP et l'accusé (libellé court : une ligne de
  plus ajoutait une page presque vide au DIP) ; « Autres dépenses relatives à l'Enseigne » tenu avec son
  tableau (bloc `page-break-inside: avoid` : le titre restait seul en bas de page) · **communication
  locale** du DIP (deux tableaux) = les mots de l'art. 26.4.2 (« 1 % du Chiffre d'Affaires mensuel du
  Franchisé », plus « l'ensemble des Point de Ventes du Territoire ») · « communication numérique » comme
  l'art. 7.3 (plus « et nationale » : le national est la redevance marketing) · **contrat 26.3.2** :
  formation permanente « comprise dans la redevance d'assistance (8.2.2) » (« royalties ») · **DIP II.A.5** :
  la redevance de communication de lancement s'ajoute à la conception et à la première publicité,
  comprises. Diagnostic des données : section « Concordance des montants » (Conditions du contrat du
  réseau, défauts des modèles, lieux adaptés, référentiel du dossier d'implantation : postes droits,
  formation, honoraires et leurs lignes).
- **Version 36** : le 5e pôle des fiches imprimées du guide des formations devient « Organisation » (NL
  « Organisatie »).
- **Défaut du territoire** (`territoire`, annexe 1 et contrat, sans zone tracée) : « L'emplacement exact
  n'étant pas encore défini… » (il disait « exacte ») — lib et base, UNE fois (`dip_territoire_2026_11`, en
  tête de `crm_dip_maj`, seulement là où le défaut est encore l'ancien `DIP_TERRITOIRE_DEFAUT_AVANT`).
- **Version 37 : garantie bancaire sans montant fixé** (client, 5 nov. 2026 : « la garantie bancaire est
  estimée et décidée par l'organisme financier qui octroie le crédit ») — la variable `garantie_bancaire` quitte
  les modèles (DIP, contrat, Guide pré-ouverture annexe 1) et les Conditions du contrat (groupe Montants ; la
  valeur « 0 » posée en production n'est plus lue) ; DIP II.A.7 « dont le montant est estimé et fixé par
  l'organisme financier qui octroie le crédit », contrat 8.3.4 « fixé conformément à l'article 27 », art. 27 :
  estimé et fixé par cet organisme, le franchisé communique le montant avec l'attestation de la garantie ;
  rétro-planning du Guide pré-ouverture idem. FR + NL. La garantie reste exigée (à première demande, avant
  l'ouverture, pendant toute la durée du contrat).
  · **Conditions du réseau saisies sans unité** (même jour, client : « oui, corrige-les ») : le contrat
  imprimait « une formation théorique de 5 », « système de caisse : 399 € HT ». Reprise UNE fois
  `crm_conditions_unites_2026_11()` (`CONDITIONS_UNITES_2026_11`, drapeau `conditions_unites_2026_11`,
  appelée par `read_state` et `doc_termes_lire`) : `formation_theorique` « 5 (cinq) jours » ·
  `formation_pratique` « 14 (quatorze) jours » · `redevance_caisse` « 399 € HT (trois cent nonante-neuf
  euros hors taxes) par mois » · `redevance_cashdro` « 150 € HT (cent cinquante euros hors taxes) par
  mois » · `com_numerique` « 0 € (aucune redevance) » — et leurs `.nl` (« 5 (vijf) dagen »… « 0 € (geen
  bijdrage) »), sinon le DIP néerlandais reprenait le français. Seulement si la valeur du réseau vaut
  encore le chiffre nu relevé ; une valeur changée depuis est gardée et nommée ; les lieux ne sont pas
  touchés. Anciennes valeurs `conditions_unites_avant_2026_11`, bilan `conditions_unites_2026_11_bilan`
  (diagnostic des données, « Concordance des montants »). PDF relus : DIP 145 p., contrat 66 p.
- **Version 38 : le Guide pré-ouverture lit l'écran Guides** — `<section data-guide="preouverture"></section>`
  (corps du guide, avant « Contenu du guide ») et `<section data-guide="retroplanning"></section>` (annexe 1,
  avant « 3. Après l'ouverture ») sont remplacés à la génération par `GET /guides/html?prospect=&lang=`
  (`gd_html`) : les sections et points réglés dans Guides → Guide pré-ouverture, datés depuis l'ouverture du
  countdown du dossier (J-), et « Votre calendrier » = les points de SON countdown. FR + NL.
- **Version 39 : redevances caisse et CashDro indexables** (client, 5 nov. 2026 : « les redevances caisse et webshop
  de 399 et du monnayeur de 150 : mentionner que c'est indexable ») — contrat 8.2.4 et 8.2.5 (« Ce montant est
  indexable : il est actualisé chaque année conformément à l'article 26.5 »), 26.2.4 et 26.2.5, les deux listes des
  redevances mensuelles du DIP et l'annexe 17 le disent ; l'indexation elle-même reste celle de l'article 26.5
  (`indexation_debut`, `indexation_indice`). FR + NL (« indexeerbaar »).
- **Version 40 : page de garde du DIP** (client, 5 nov. 2026 : « je ne vois pas la page de garde dans le DIP » — le
  DIP commençait par son titre et le sommaire) : en tête du corps du DIP, `<div class="dip-couv">` — logo de la mise en
  page (`var(--logo)`, classe `.dip-couv-logo`, jamais en style en ligne : la valeur porte des guillemets), « Réseau de
  franchise L’Atelier By », « Document d’information précontractuelle », « Livre X, titre 2 du CDE », puis Remis à
  (`civilite` `nom`, et `civilite_2` `nom_2` sous `data-si="deuxieme_personne=oui"`), Projet (« L’Atelier By {{ zone }} »),
  DIP n° (`dip_numero`, désormais déclaré par le DIP lui-même), Date (`date`), mention confidentielle (art. X.26 à X.33) ;
  `page-break-after: always`. **Sans cases « Paraphe des parties »** (client : « sans les signatures page de
  garde ») : `docpdf_a_couverture` → le pied de wkhtmltopdf (`docpdf_pied_html`, `$sansPremiere`) masque le paraphe
  sur la page 1 du fichier (premier morceau d'un dossier seulement) ; « 1 / N » reste ; `DOCPDF_PAPIER_V` = 4 (les PDF
  gardés se refont). L'impression du navigateur (🖨) garde son pied fixe. Mise en page en blocs et en mm (wkhtmltopdf). FR + NL (« Precontractueel
  informatiedocument », « Overhandigd aan »). Relue avec le moteur de production (diagnostic des données sur la branche :
  une feuille, paraphe et « 1 / 48 ») ; le DIP d'exemple (`tools/fixtures/docpdf-exemple.json`) la porte. Un DIP déjà
  généré n'en a pas : le régénérer.
- **Version 41 : la photo principale sur la page de garde** (client, 5 nov. 2026 : « rajouter dans la page de garde
  les photos de l'annexe 0 (la principale) » ; trois maquettes, **A « bandeau » retenue**) : logo, puis
  `<section data-couv="photo">` (bandeau 178 × 80 mm, étiquette « Visualisation extérieure » / « Buitenaanzicht »,
  légende « L’Atelier By {{ zone }} · photo de l’emplacement (annexe 0) »), titre, puis « Remis à / Projet » et
  « DIP n° / Date » sur DEUX colonnes (tableau `dip-couv-infos` : wkhtmltopdf), mention confidentielle. Générer
  (`photoCouverture`, `couvertureHtml`, `MARQUE_COUV`, `presentation.ts`) y pose la photo principale de la
  présentation — la vue « Extérieur », à défaut la photo de présentation de la fiche, sinon la première photo qui n'est
  pas un plan — RECADRÉE au format du bandeau dans le navigateur (wkhtmltopdf ignore object-fit) ; l'étiquette ne
  reste que pour une vraie vue extérieure ; sans photo, un espace (`dip-couv-sans`). Bouton grisé tant que la photo se
  prépare. Registre légal (aperçu, 🖨) : le cadre gris. Relu avec le moteur de production : une feuille (à 92 mm de
  haut, la page de garde glissait en page 2). FR + NL. Un DIP déjà généré garde l'ancienne page de garde.
- **Version 42 : la page de garde est un document à part, AVANT le DIP** (client, 5 nov. 2026 : « la page de garde
  ne doit pas contenir le sommaire, la créer comme une annexe mais avant le DIP ») : modèle `dip-page-garde`
  « DIP · Page de garde » (NL « DIP · Titelpagina ») — annexe du DIP SANS numéro (`annexe_no` NULL : lib `'n' => null`),
  générée, lue, régénérée et remise au DIP avec lui ; le corps du DIP commence à son titre et au sommaire. Rangée AVANT
  le DIP partout : `rangAnnexe` (-1), `CODE_PAGE_GARDE` / `estPageGarde` (`api.ts`), onglets et aperçu de Générer
  (`docs`, enregistrement : le DIP d'abord), `piecesDossier` + `DossierGenere.avant` (`DocumentsGeneres.tsx` : lecture,
  « PDF du dossier », PDF pour DocuSign de l'assistant), Registre légal (« PDF + N annexes »), listes de modèles
  (« Garde »). **Sans « Paraphe des parties »** (v44, client : « pas de Paraphe des parties dans la page de garde ») : le
  pied du dossier assemblé est celui du PREMIER document qui en porte vraiment un (`docpdf_rendre`, lu par
  `docpdf_paraphe` — pas le CSS du pied, qui nomme toujours la classe), masqué sur la page 1 par `docpdf_a_couverture`. Relu avec le moteur de production : page de garde 1 page sans paraphe, DIP 47
  pages, dossier : page 1 = garde, paraphe dès la page 2. Les e-mails joignent sa page en PDF à part.
- **« ↻ Mettre à jour » le DIP** (client, 6 nov. 2026 : « je change juste la date de naissance : je dois pouvoir rééditer les
  DIP — bouton refresh et télécharge — tant que je n'ai pas importé la version DocuSign ») : sur le DERNIER DIP généré
  (`DocumentsGeneres`, prop `onMettreAJour` — fiche → Documents, assistant étape 1) et dans l'assistant étape 2 (carte « PDF du
  DIP pour DocuSign »). Ouvre LA fenêtre Générer en mode **express** (`DemandeGeneration.express`, prop `express` de
  `GenererDossier`) : elle lit tout (fiche — elle passe avant une valeur retenue —, valeurs retenues, conditions, emplacement,
  zone, photos, réseau, verrou), puis, si rien ne manque, génère seule le DIP et ses annexes (nouvelles versions : seule la
  dernière part par e-mail) et télécharge le PDF du dossier (« candidat n° DIP - DIP - lieu ») ; bandeau d'état, « ⬇
  Télécharger le PDF » et « Fermer » à la fin. Il manque quelque chose / DIP verrouillé : le bandeau le dit et le formulaire
  reste ouvert. Pas de bouton quand le DIP est verrouillé (DIP signé ou scan de remise déposé).
- **Date de signature RÉELLE du DIP au dépôt DocuSign** (même demande : « la mettre en input — c'est là que commencent les 31
  jours ») : la carte « DIP signé (DocuSign) » de l'assistant (étape 2) porte un champ date (d'office la date de remise
  connue, sinon aujourd'hui), exigé pour déposer ; au dépôt (et « Enregistrer » ensuite pour la corriger) : `date_signature_dip`
  retenue pour le candidat, la date d'effet suit (remise + 31 j, sauf choisie autrement) et la date de validation de l'étape
  « DIP » de la fiche aussi (`onDateDip`, App : `stageDates[dip]`, seulement si l'étape est franchie) — le délai de l'étape
  « Signature » part du même jour que celui de l'assistant. Rappel « 31 jours → contrat possible dès le … ».
- **Date d'effet du contrat (art. 25) = remise du DIP + 31 jours** (client, 5 nov. 2026 : « changer Date d'effet du
  contrat, art. 25 — ____ — et marquer comme réponse à partir du 31e jour + date de signature du DIP ») :
  `effetDuDip` (`GenererDossier.tsx`, `finDelaiDip`, écrite en toutes lettres FR / NL). Générer la propose (origine
  « DIP + 31 j ») — une date retenue pour le candidat l'emporte ; pour le DIP lui-même (projet de contrat), depuis le
  jour du DIP — et la recalcule quand on tape la date de remise, tant qu'elle n'a pas été changée à la main. Fiche →
  Dossier DIP et contrat (dates en « jj/mm/aaaa », `FrDateInput`) et assistant franchisé (étape 2) : poser la date de
  remise pose aussi la date d'effet (sauf une autre date choisie) ; « ↙ <date> (remise + 31 j) » sinon.
- **Version 43 : « Réseau du DIP » éditable en tableau** (client, 5 nov. 2026 : « B - Liste des entreprises appartenant
  au réseau et le nombre d'exploitants des trois dernières années doivent être éditables dans un tableau, les données
  reprises ne sont pas bonnes ») : Légal → Contrats → Conditions du contrat (portée « Tout le réseau ») → bloc
  `ReseauDipBloc.tsx` — B : filiales / succursales en Belgique, dans d'autres pays (nombres ; 0 = la phrase « il
  n'existe aucune… »), points de vente en franchise en Belgique (vide = le Cockpit ; saisi, il l'emporte sur lui pour
  `reseau_franchises`) ; C : une ligne par année (membres du réseau, accords conclus, résiliés par L'Atelier By, par
  les membres, non-renouvelés ; « ＋ Année », ✕), départ = les chiffres du modèle. Réglage du réseau `reseau_dip`
  (JSON, `crm_doc_termes`), « Enregistrer le tableau ». Lib v43 : `<section data-reseau="filiales-be|filiales-autres|
  evolution">` (FR + NL) remplacées par `appliquerReseauDip` (`reseauDip.ts`, phrases et en-têtes FR / NL écrits) à la
  génération et dans l'aperçu du Registre légal ; rien d'enregistré = le texte du modèle. Un DIP déjà généré garde ses
  chiffres.
  · **Raison des résiliations** (client, 6 nov. 2026 : « une colonne à côté de résilié avec la raison : familiale ») :
  colonne texte après « Résiliés par membres » (`resilRaison`, 120 caractères, liste `RAISONS_RESIL` : Familiale,
  Santé, Financière, Accord mutuel, Départ à la retraite, Déménagement, Vente du fonds de commerce, Manquement au
  contrat — saisie libre aussi). Dans le DIP : une ligne « Raison des résiliations » / « Reden van de beëindigingen »
  sous « Résiliés par membres », seulement quand elle est remplie ; une raison de la liste est écrite en néerlandais
  dans un DIP NL (`raisonDansLaLangue`), une raison tapée autrement reste telle quelle.
- **Dates au calendrier, lieu de la remise qui retient** (client, 5 nov. 2026 : « Date de la remise [-] : un date picker
  à la génération du DIP ; Lieu de la remise …… : une drop list intelligente qui retient ce qu'on rajoute, par défaut
  Corbais - Belgique ») : dans Générer, toute variable manuelle `date_…` / `…_date` (`estVarDate`) se saisit au calendrier
  (`FrDateInput`, jj/mm/aaaa) et s'écrit en toutes lettres dans la langue du document (`dateLongue`) ; vidée = son défaut
  (« [-] »). `lieu_remise` : champ + liste (`<datalist>`) des lieux déjà retenus pour un candidat — `GET
  /doc-valeurs/choix?cle=` (`crm_doc_valeurs`, le plus utilisé d'abord, placeholders écartés) — un nouveau lieu tapé
  rejoint la liste dès qu'il est retenu (génération, fiche) ; défaut `LIEU_REMISE_DEFAUT` « Corbais - Belgique » / NL
  « Corbais - België » (l'ancien défaut « …… » de la lib dans `DIP_ANCIENS_DEFAUTS`). Même liste sur la fiche (Dossier DIP
  et contrat).
- **Version 45 : annexe 8 = le Catalogue des postes** (client, 5 nov. 2026 : « revoir l'annexe 8 en fonction du
  référentiel des emplacements, séparer le matériel de la finition du bâtiment » ; trois maquettes, **C retenue** ; « ici
  j'ai les bons montants » = Implantations → Catalogue des postes) : le tableau d'exemple (« 200 m² », « 3000 €/m² »…) est
  un `<section data-amenagement="annexe8">` remplacé à la génération par `amenagementHtml` (`amenagement.ts`, via
  `expandAmenagement` de `expandDocCharts`, référentiel posé par `chargerReferentiel`, `tfbuddy.ts`) : récapitulatif en
  trois cases (bâtiment et son € / m² sur la surface du point de vente — dossier d'implantation, sinon l'emplacement,
  clé `__surface_pdv` — · matériel « dont N finançables en leasing » · enseigne), puis A. Finition et aménagement du
  bâtiment (chaque LIGNE des postes « Bâtiment ») · B. Matériel et équipements (postes au forfait, crédit / leasing) ·
  C. Identité de l'Enseigne · total. Montant d'un poste = `posteBrut` (somme de ses lignes). La nature d'un poste =
  colonne FIXE « Annexe 8 » (112 px) du catalogue (`crm_loc_ref_postes.crm_loc_refp_annexe8` : batiment · materiel ·
  enseigne · '' hors annexe ; posée une fois d'après le code, `CRM_LOC_ANNEXE8_DEFAUT` ; `PUT /implantations-postes/{code}`
  `{annexe8}`). Droits, formation, provision et modules sont hors annexe. Le tableau « Autres dépenses relatives à
  l'Enseigne » (informatique, sono, visite, plans) a été RETIRÉ en v46 (client : « take off »). NL : postes et
  lignes lus dans le cache des traductions (ceux du dossier d'implantation). Générer : colonne « 🧱 N postes · X m² ».
  Sans référentiel lisible, le tableau du modèle reste. Les prix au m² (`crm_loc_ref_prix_m2`) ne sont PAS lus.
- **Version 47 : « huurder-uitbater » partout en néerlandais** (client, 7 nov. 2026 : « garde huurder-uitbater partout ») :
  le locataire-gérant se dit **huurder-uitbater** dans tous les textes NL ; la citation de l'art. 11 du contrat dans le DIP
  disait « huurder-beheerder » (l'annexe 7 disait déjà « huurder-uitbater »). Le libellé du poste P9 du référentiel du
  Cockpit et les articles du manuel suivent.
- **Version 48 : consultation hebdomadaire de suivi en visio** (client, 14 nov. 2026 : « une consultation hebdomadaire en
  visio est obligatoire et ensuite souhaitée toutes les semaines, entre 10 et 40 min maximum, faite par un ou plusieurs des
  consultants dans une logique de suivi de vos demandes ») — DIP, chapitre III « 6 – Consultation hebdomadaire de suivi en
  visioconférence » (après « 5 – Contrôles », renvoie à l'art. 4.4.4) et contrat **article 4.4.4** « Consultation
  hebdomadaire de suivi » (après 4.4.3 : un ou plusieurs consultants, suivi des demandes du Franchisé, durée, obligatoire puis
  souhaitée, créneau fixé en concertation et reporté dans la même semaine). Deux variables du groupe « Ouverture et
  accompagnement » des Conditions du contrat (réseau, adaptables par lieu) : `visio_duree` (« de dix (10) à quarante (40)
  minutes au maximum », NL « van tien (10) tot maximaal veertig (40) minuten ») et `visio_periode_obligatoire` (« de la
  signature du Contrat jusqu'à la fin de la période de lancement visée à l'article 4.5 du Contrat » — CHOIX PAR DÉFAUT, le
  client n'a pas dit quand elle cesse d'être obligatoire). Ni à l'annexe 17 (coût) ni à l'annexe 18 (ce n'est pas un
  contrôle). FR + NL, NL à relire.
- **Version 49 : la visio dans l'article 12.1.2** (client, 14 nov. 2026 : « oui ajoute-le à l'article 12.1.2 ») — la liste
  des manquements résiliables avec mise en demeure (contrat 12.1.2 ET sa citation dans le DIP) cite « article 4.4.4 …
  pendant la période où elle est obligatoire » ; 4.4.4 dit que l'absence RÉPÉTÉE pendant cette période est un manquement au
  sens de 12.1.2 (après, la visio reste souhaitée, sans sanction). FR + NL.
- **Version 50 : réponse aux observations du candidat de Dour** (client, 24 nov. 2026 : DIP-2026-1105-CB, 28 points,
  réponse « Avant / Proposition / Après / Explication » remise au candidat) — FR + NL (NL à relire), à faire relire par
  l'avocat. **DIP** : confidentialité réciproque, 15.000 € (et « par le candidat ») · « à jour à la date du présent
  document, le {{ date }} » · franchiseur = **Asima sp. z o.o.** (spółka z o.o., 5 000,00 PLN, KRS 0000960478, REGON,
  NIP, représentant ; plus de « sprl / 250 € / BCE ») partout, en-tête des contrats compris, n° KRS et siège dans les
  conditions du réseau (pacte) · marque = `marque_description` (signe et type tels qu'au certificat, variable de
  l'annexe 2, lue par `legal_lire_marque` — (540) / (550)) · tableau des points de vente (Corbais magasin mère 2002,
  Halle pilote hors franchise 2006-2025 puis franchisé 2026, Gosselies 2022, Quaregnon 2022-2023 fermé pour raison
  familiale, Sombreffe 2025), « testé depuis 2002 », section III rédigée (plus « NÉANT ») · renonciation du savoir-faire
  retirée, redevance d'assistance = contrepartie d'un savoir-faire documenté (DIP et 8.2.2) · annexes 0 et 4 : le CA de
  la pré-étude = potentiel à maturité en 5 ans · annexe 0 = investissement global du dossier d'implantation
  (`implCand.invest`), annexe 8 terminée par un **rapprochement** (aménagement + postes hors annexe 8 + ajustements du
  dossier = annexe 0, `amenagementHtml(…, invest)`, clé `__invest_dossier`) · garanties (II.A.7). **Contrat** : 1.1
  livraisons locales · 1.3 exclusivité territoriale (tous produits et savoir-faire, toute enseigne, droit de priorité ;
  « En revanche… » retiré) · 2.1 **conditions suspensives** (crédit, bail, permis ; 4 mois depuis la dernière levée ;
  `conditions_suspensives_delai` = « six (6) mois » ; acompte remboursé sous déduction des prestations justifiées ;
  26.1.1 et 24 suivent) · 3.1 garantie d'éviction · 3.2.1 changement d'enseigne : 6 mois, enseigne et signalétique à
  charge du franchiseur ou du fonds marketing · 4.3.2 (b)(c) : aucune rénovation 5 ans, préavis 6 mois, plafond
  150 € HT/m² sur la durée, plus de nouveau contrat à signer · 4.5.5 prolongation facultative, accord écrit · 5.1.2 prix
  maximums ajustés aux hausses fournisseurs, promotions ≤ 3 semaines/an · 5.2.6 (c) page locale · 5.2.8 sans les 6 mois
  · 7.2 / 26.4.2 communication locale 1 % **indicative** · 8.3.4 et 27 « **Garanties** » : aucune garantie bancaire
  exigée · 10 cession du réseau : sortie sans indemnité ni 13.2 (concurrent de boulangerie ou enseigne abandonnée) ·
  12.1.1 sans mise en demeure seulement fraude / problème sanitaire avéré, le reste après 15 jours ouvrables ; 12.3
  astreinte 100 €/jour · 13.2 inapplicable si faute ou non-renouvellement du franchiseur · 14 seuls signataires, 5 ans ·
  15.4 « Mobilier et agencements » : propriété du franchisé, rachat à la valeur vénale (expert commun) seulement si non
  reconduit, 3 mois ; `delai_mobilier` retiré · 21 et contrat d'associé : solidarité seulement en cas de prêt de la
  marque (convention de prêt) · 23 et annexe 10 : préemption sur l'immeuble **demandée**, plus exigée (cession au
  franchiseur obligatoire) · 26.1.2 exonération familiale / salarié · 26.2.1 allègement de marque (`marque_depart`
  oui/non, `redevance_marque_depart_taux`, `_duree` : section `data-si`, aussi dans les tableaux du DIP et l'annexe 17) ·
  26.5 indexation à la hausse comme à la baisse. **Reprise UNE fois** `crm_dip_v50_2026_11()` (dans `crm_dip_maj`,
  drapeau et bilan du même nom) : marketing 2,5 → 2 % (réseau FR/NL, défauts, `impl_pnl`), KRS et siège d'Asima,
  **Dour** (emplacement de ville « Dour », `opp:<id>`) : communication de lancement 1.500 € HT et marque 0 % pendant 12
  mois, `reseau_dip` 2023 = 1 résilié par membre (Familiale), catalogue « Bureau d'études techniques (stabilité,
  techniques spéciales), hors plans de l'Architecte », sous-tâche du countdown « préemption demandée au bailleur »
  (`CDN_PREEMPTION_V50`). Conditions du contrat : `marque_description`, `marque_depart`…, `conditions_suspensives_delai`
  (« Contrat », à la place de `delai_mobilier`). Vérification : workflow « Annexe 5 du DIP — registre légal ».
- **Version 51 : exception à l'article 4.3.2** (client, 24 nov. 2026, annotation du point 13 de la réponse à Dour :
  « à l'exception d'investissements ponctuels qui apporteraient une amélioration technique avec effets immédiats sur les
  résultats du magasin : ex. évolution de la technologie ») — contrat 4.3.2 (et sa citation dans le DIP) : l'interdiction de
  rénovation pendant cinq ans ne vise pas ces investissements ponctuels, que le Franchiseur justifie par écrit dans sa
  Notification ; le préavis de six mois et le plafond de 150 € HT/m² restent. 15.4 (et sa citation) renvoie à l'exception.
  FR + NL (NL à relire).
- **Version 52 : investissement global de départ** (client, 25 nov. 2026 : « le prix de l'investissement est entre 240 000 et
  285 000 euros, suivant les fluctuations de prix, de matériaux et de vos entrepreneurs » + le décompte, « fais une
  visualisation pour une cellule de 150 m² ») — variable **`investissement_global`** (groupe Montants des Conditions du
  contrat, défaut « entre 240.000 € et 285.000 € hors TVA », NL « tussen … exclusief btw ») lue par le DIP (chapitre II, A.2,
  bloc « Investissement global de départ » après les frais d'agencement), le contrat (art. 22) et l'annexe 17 (§ 5). Le bloc du
  DIP porte le décompte en DUR (texte du modèle, à changer dans Paramètres → Documents) : gros œuvre fermé et finitions
  400–460 €/m², électricité et luminaires 20–30 k€, matériel de production ≈ 100 k€ (90–110 k€, en leasing), enseigne
  5,5–6,5 k€, droit d'entrée 15 k€, renforcement du compteur 15–20 k€ (si nécessaire), garantie locative 10 k€ et ligne de
  crédit opérationnelle 25 k€ (produits bancaires) ; pour 150 m² : 240.500 € à 285.500 € (sans compteur : 225.500 € à
  265.500 €), barres en `border-top` (une couleur de fond ne s'imprime pas partout), bloc insécable. Annexe 17 § 6 : ligne de
  crédit « opérationnelle (produit bancaire) », `ligne_credit_conseillee` 25.000 € (ancien défaut dans `DIP_ANCIENS_DEFAUTS`),
  garantie locative d'environ 10.000 €. Reprise UNE fois `crm_dip_v52_2026_11()` (dans `crm_dip_maj`, drapeau et bilan du même
  nom) : la ligne de crédit du réseau FR / NL passe à 25.000 € si elle vaut encore 30.000 €, l'ancien défaut NL des modèles
  aussi. FR + NL (NL à relire). Les annexes 0 et 8 lisent toujours le dossier d'implantation et le catalogue des postes.
- **Version 53 : nouveaux standards de l'investissement, annexe 0 comprise** (client, 25 nov. 2026 : « ceci sont les nouveaux
  et bons standards », « à mettre dans les DIP et contrat », « annexe 0 aussi », puis « Menuiserie & comptoir : 40.000 € » et
  « les produits bancaires ne nécessitent généralement pas d'apport mais doivent être calculés dans l'investissement général du
  projet ») — décompte illustré pour une cellule de **180 m²** : gros œuvre fermé et finitions 400–460 €/m² (72.000–82.800 €) ·
  électricité et luminaires 20.000–30.000 € · **menuiserie et comptoir 40.000 €** · matériel de production 100.000–115.000 €
  (leasing) · enseigne 5.500 € · droit d'entrée 15.000 € · renforcement du compteur 15.000 € (si nécessaire) · garantie locative
  10.000 € et ligne de crédit opérationnelle 25.000 € (produits bancaires) = **302.500 € – 338.300 €** (sans compteur :
  287.500 € – 323.300 €) ; `investissement_global` « entre 302.500 € et 338.300 € hors TVA » / NL « tussen … exclusief btw ».
  Le MÊME tableau (barres en `border-top`, piste 0–350.000 €) est dans le DIP (chapitre II, A.2), le contrat (art. 22) et
  **l'annexe 0** (sous l'introduction, avant la page de présentation ; elle ne cite plus l'investissement du dossier
  d'implantation). Note des produits bancaires dans chacun et à l'annexe 17 § 6. Générer : la ligne « Investissement global de
  départ » de « Le point de vente en bref » = `investissement_global` (NL « Globale startinvestering ») ; le rapprochement de
  fin d'annexe 8 avec l'investissement du dossier d'implantation n'est plus produit (`__invest_dossier` plus passé ; le code
  d'`amenagementHtml` reste). Reprise UNE fois `crm_dip_v53_2026_11()` (dans `crm_dip_maj`, drapeau et bilan du même nom) : la
  fourchette du réseau FR / NL passe à la nouvelle si elle vaut encore celle de la v52, défaut NL des modèles aussi ; anciens
  défauts FR dans `DIP_ANCIENS_DEFAUTS`. Les chiffres du décompte sont écrits en DUR dans les modèles (Paramètres → Documents).
- **Version 54 : l'annexe 8 = le même décompte** (client, 25 nov. 2026 : « ANNEXE 8 : liste des frais d'aménagement… et les autres annexes concernant les travaux doivent être identiques ; faire en sorte que ce soit le même partout et l'adapter dans le dossier de base ») —
  l'annexe 8 porte, juste sous son titre, le décompte de la v53 (cellule de 180 m², mêmes postes, même tableau, 302.500 € – 338.300 €,
  même note des produits bancaires), « le même que celui du chapitre II, A.2, du DIP, de l'annexe 0 et de l'article 22 du Contrat », puis le
  « Rappel » et la note (sans « dépôt de garantie » : la garantie locative est dans le décompte). Le tableau d'exemple « 200 m² » et la
  section `data-amenagement` (le Catalogue des postes) sont RETIRÉS : l'annexe 8 ne lit plus le catalogue (`amenagementHtml` n'a plus de
  marqueur à remplacer). Les chiffres du décompte vivent DANS les modèles, aux quatre endroits : les changer partout ensemble. FR + NL.
- **Version 55 : vignette « Bon à savoir : l'apport personnel demandé par la banque »** (client, 25 nov. 2026 : « que
  généralement la banque veut 20 % d'apport de la demande de crédit entière, évidemment en fonction des garanties de chacun
  et de ce que le comité peut décider ; en faire une vignette informative ») — DIP, chapitre II A.2, juste sous le décompte
  de l'investissement global : un cadre (filet bordeaux à gauche, « i » cerclé, fond `#FBF9F5`, tableau insécable pour
  wkhtmltopdf) — environ 20 % du montant total du crédit sollicité, exemple 250.000 € → environ 50.000 €, indicatif, selon les
  garanties de chacun et la décision du comité de crédit de la banque. FR + NL (« Goed om te weten… », à relire). Texte
  écrit en DUR dans le modèle du DIP (pas une variable).
- **Version 56** : la MÊME vignette à la fin du § 6 « Les finances : recommandations du Franchiseur » de l'annexe 17
  (client : « mets aussi la vignette dans l'annexe 17 »). FR + NL.
- **Version 57 : la liste des formations continues de l'annexe 17 vient du module Formations** (client, 25 nov. 2026 : « la
  liste des formations est à chaque fois à mettre à jour et à aller chercher dans le module formations ») — § 4 « La formation
  continue » : « Les formations continues proposées par le Réseau : » (NL « De permanente opleidingen die het Netwerk
  aanbiedt: ») puis `<section data-formation="continue">` (l'ancienne liste « Exemples de formations » = le repli). À la
  génération, `expandFormation` (`docmerge.ts`) la remplace par `fmt_formations_continues_html($lang)` (`lib/formation.php`,
  rendu par `GET /formation/referentiel` → `guide.fr|nl.continue`) : chaque formation de phase « continue » (`con`) du
  référentiel EN COURS — le module Formations du Cockpit (`fmt_blocs` → `fmt_cockpit('blocs')`), sinon la copie locale —,
  dans l'ordre des blocs, nom FR / NL. Un modèle qui porte `data-formation` fait lire ce référentiel comme `data-tfbuddy`
  (Générer, Documents, Paramètres → Documents, génération depuis la fiche).
- **Version 58 : « Qui forme quoi, et quand » du Guide des formations vient du module Formations** (client, 25 nov. 2026 :
  « fais pareil pour le guide des formations ») — § 3 = `<section data-formation="quiforme">` (l'ancien tableau = le repli),
  remplacé à la génération par `fmt_qui_forme_html($lang)` (`lib/formation.php`, `guide.fr|nl.quiforme`) : depuis les blocs
  du référentiel en cours (`fmt_blocs`, Cockpit sinon copie locale) — avant l'ouverture et à l'ouverture, une ligne par
  bloc (nom, codes FO de ses formations de cette phase, formateur du bloc, « Droit d'entrée ») ; la ligne « Équipe » (texte
  fixe) ; en continu, une ligne par formation (formateur de son bloc fusionné, « Redevance d'assistance… art. 8.2.2 ») ;
  puis « Le plan financier se fait avec votre fiscaliste : il n'est pas compris. » FR + NL (textes fixes du code).
- **Version 59 : le catalogue des formations du Guide des formations vient du module Formations** (client, 25 nov. 2026 :
  « fais pareil pour le catalogue des formations ») — § 4 = `<section data-formation="catalogue">` (l'ancien catalogue = le
  repli), remplacé par `fmt_catalogue_html($lang)` (`guide.fr|nl.catalogue`) : les `formations` du référentiel du Cockpit
  (`/formation/ref`, rendues par `mo_ref_guides` avec les `domaines`), rangées par domaine D1–D8 (celui dont le plus de
  sous-catégories la citent ; sinon « Autres formations du réseau »), triées par code ; colonnes Code · Formation ·
  Fréquence · Animée par. Nom = celui du module sans « Formation » en tête ; NL = nom NL du module, sinon celui du catalogue
  NL du modèle, sinon celui du bloc, sinon le français. Fréquence traduite (Annuel → Annuelle / Jaarlijks…), « Animée par »
  = le rôle (parenthèses retirées : jamais un nom), NL d'après une table fixe. Cockpit jamais lu = le catalogue du modèle.
- **Version 60 : les compétences du Guide des formations viennent du module Formations, en tableau serré** (client, 25 nov.
  2026 : « fais pareil pour les compétences — tableau serré, éventuellement plusieurs colonnes ») — § 5 =
  `<section data-formation="competences">` (l'ancien tableau = le repli), remplacé par `fmt_competences_html($lang)`
  (`guide.fr|nl.competences`) : les `competences` du référentiel du Cockpit (code, famille, nom, description, formation),
  une carte par famille (`FMT_FAMILLES` : C-VENTE → Vente / Verkoop…, dans l'ordre du guide ; famille inconnue = son code)
  sur DEUX colonnes (tableau extérieur, une rangée = deux familles, insécable), 8,5 pt, la description en petit sous le nom,
  la formation à droite. NL : nom / description du module, sinon ceux du point du bloc (même code), sinon la ligne la plus
  proche (≥ 40 %) de l'ancien tableau NL de la même famille, sinon le français.
- **Version 61 : les plans de formation par profil du Guide des formations viennent du module Formations** (client, 25 nov.
  2026 : « fais pareil pour les plans de formation par profil ») — § 6 = `<section data-formation="plans">` (les quatre
  plans d'avant = le repli), remplacé par `fmt_plans_html($lang)` (`guide.fr|nl.plans`). Source : `GET /formation/v25` du
  Cockpit (`/formation/ref` ne rend que le nom des plans) → `fmt_v25_plans()` (code, nom, format, blocs {nom, contenu[],
  formations[]}), cache `crm_nl_cache` 30 min, copie seule quand le Cockpit s'est tu il y a moins de 5 min
  (`MO_REF_ECHEC`). Par plan : titre (sans « Plan »), « Format : » (une parenthèse qui nomme des personnes est retirée), puis
  Bloc · Contenu · Formations. La logique et le budget du module (internes) ne sont JAMAIS écrits ; les check-lists et
  indicateurs des plans Gérant non plus. NL (le module n'en a pas) : titre, format et bloc de l'ancien tableau NL au même
  rang quand le bloc enseigne les mêmes formations, sinon le français.
- **Version 62 : les évaluations de validation du Guide des formations rangées d'après le module Formations** (client,
  25 nov. 2026 : « fais pareil pour les évaluations de validation ») — § 7 = `<h2>7. …</h2><section data-formation="evaluations">`
  (avant : `data-tfbuddy="formations"`, rendu dans le navigateur ; la phrase du modèle = le repli), remplacé par
  `fmt_evaluations_html($lang)` (`guide.fr|nl.evaluations`) : les évaluations de TF Buddy (`tfb_referentiel` : « [FO-xx] »,
  description), chacune sous le NOM de sa formation dans le module et rangée par DOMAINE du référentiel, comme le catalogue
  (`fmt_module_classement` : domaine, titres, ordre, noms FR / NL — partagé avec `fmt_catalogue_html`) ; sans code ou
  inconnue du module : son nom TF Buddy, sous « Autres ». Code · Évaluation · Description (9 pt). La description reste
  celle de TF Buddy (français : TF Buddy n'a pas de NL). TF Buddy jamais lu = la phrase du modèle.
- **Fiches de validation des blocs (§ 8) et tableau de suivi** : déjà construits depuis les blocs du module Formations
  (`fmt_guide_html` → `fmt_blocs`, `fmt_poles` : Cockpit, sinon la copie locale) depuis la fusion du Manuel du réseau. La
  première phrase du tableau de suivi (« … onze blocs : neuf avant l'ouverture, un à l'ouverture et un de formation
  continue… ») est COMPTÉE sur ces blocs (`fmt_suivi_intro`, 25 nov. 2026 : phase d'un bloc = celle de la plupart de ses
  compétences, nombres en toutes lettres FR / NL).
- **Version 63 : le rétro-planning du Guide pré-ouverture (annexe 1) détaillé d'après le module Formations** (client,
  25 nov. 2026 : « fais pareil pour le guide pré-ouverture ») — le corps du guide lisait déjà le module (`data-guide=
  "preouverture"`, `gd_html` → `gd_guide`). L'annexe 1 garde le tableau des GRANDES ÉTAPES du contrat (S, bail J-120, permis,
  plans, formation initiale, travaux… : articles et variables du contrat, que le module n'a pas) puis reçoit
  `<section data-guide="calendrier">` : « Le détail, point par point » = chaque point du guide du module (sauf les contacts),
  du plus lointain à l'ouverture (J-90… J ; NL : D-), Quand · Étape · Qui · Thème, daté quand le dossier a une date
  d'ouverture (`gd_html` → `calendrier`, remplacé dans Générer). Corrigé au passage : le tableau des points du countdown
  du dossier ÉCRASAIT le code QR du rétro-planning (`$rp =` → `$rp .=`).
- **Version 64 : l'annexe 2 du Guide pré-ouverture décrit le programme de fidélité du module Marketing** (client, 25 nov.
  2026 : « fais pareil pour l'annexe 2 » ; le module Formations n'en a pas — choix : « Lire le Marketing (Bingo) ») — le
  parcours de découverte en 4 visites (vouchers 3/3/5/7 €, 300 clients, 13 470 €, simulation 108,33 €/client, « [À
  CONFIRMER] » de financement) est RETIRÉ. Annexe 2 : 1. suivi sur place (inchangé ; la ligne « Programme de fidélité »
  cite l'article 5.1.2 (e) du Contrat — cartes de fidélité : le franchisé déploie le programme, avantages valables dans
  tout le Réseau, coût supporté par la boutique où l'avantage est utilisé) · 2. « Le programme de fidélité du Réseau » =
  `<section data-guide="fidelite">` → `gd_fidelite_html` (`gd_html` → `fidelite`) : carte à points (1 point / €, ×2 une
  fois la case de la semaine cochée, bon de 5 € tous les 100 points), cartes Bingo de saison (case dès 10 € d'achats du
  lundi au dimanche, un bon de 2 € toutes les 3 cases, super bon de 10 € à 13 / 13, validité 30 jours) et la SAISON où
  tombe l'ouverture du dossier (sinon aujourd'hui) : dates, bons, semaines en deux colonnes (thèmes en français ; en NL,
  le nom de la saison seulement), puis la phrase de l'article 5.1.2 (e) · 3. suivi et avis clients · 4. en rouge : la
  conformité droit de la consommation / RGPD. Source : `GET /fidelite/programme` du COCKPIT (`gd_fidelite_lire`, jeton de
  service, cache 30 min, copie seule si le Cockpit s'est tu il y a moins de 5 min). **Cette route n'existe pas encore dans
  le Cockpit** (patch préparé : `ep_fidelite_programme` dans `marketing/src/fidelite_bingo.php`, la route dans
  `shared/public/api/index.php`, ajoutée à `erpRouteIntegration` de `shared/src/erp_cles.php`) : tant qu'elle manque, le
  repli du modèle = les mêmes règles (valeurs du 25/11/2026), sans la saison. Générer : `guideHtml?.[k] || m` (une
  section rendue vide garde son repli).
- **Version 65 : néerlandais de Belgique** (client, 26 nov. 2026 : « bien retravailler les traductions en néerlandais
  belge, vérifier les sites de référence ») : en Belgique le document s'appelle « precontractueel informatiedocument
  (PID) » (Wetboek van economisch recht, boek X, titel 2 ; Unizo, legalnews.be) — tous les « DIP » des textes et noms NL
  deviennent « PID » (« PID · Bijlage 1 — … », « Ontvangstbevestiging van het PID ») ; un numéro « DIP-2026-… » reste
  tel quel. Annexe 10, ligne « permis » : Bruxelles n'a plus de « permis socio-économique » distinct depuis la
  régionalisation de 2014 (urban.brussels) → FR « permis d'urbanisme intégrant le volet « implantation commerciale »
  (CoBAT) », NL « stedenbouwkundige vergunning met het luik handelsvestiging (BWRO) » ; la Flandre garde
  « omgevingsvergunning voor kleinhandelsactiviteiten » (vlaanderen.be, VLAIO), la Wallonie le « permis d'implantation
  commerciale ». Annexe 13 : « persoonlijke gsm ». Textes fixes du code aussi (KINDS_NL « PID ondertekend », mention de
  la version adaptée, site franchise « conform het PID en de wet-Laruelle », countdown du bail). Reprise
  `crm_trad_be_2026_11()` (drapeau du même nom) : les traductions FOURNIES déjà en base (nom d'étape « DIP » → « PID »,
  objet et e-mail de l'étape DIP, « franchiseovereenkomst », points du bail, FAVV « toelating » / favv-afsca.be,
  « Persmoment ») ne sont remplacées que là où elles valent encore l'ancien texte fourni (origine « ia ») ; bilan
  `trad_be_2026_11_bilan`. Toujours à faire relire par un juriste néerlandophone.
- **Version 66 : annexe 19 « Créer sa société, les intervenants et leurs lettres de mission »** (client, 3 déc. 2026 :
  son document Word « Étapes création société L’Atelier By » — « rajouter dans le DIP lettre de mission des différents
  intervenants (comptable, expert-comptable…) » ; choix : annexe du DIP + countdown + cases requises, « points à exiger »
  plutôt que des lettres types, apport aligné sur le DIP) — modèle `dip-annexe-19` (FR + NL « PID · Bijlage 19 — De
  vennootschap oprichten, de betrokken dienstverleners en hun opdrachtbrieven ») : 1. calendrier (Quand · Étape ·
  Intervenant · Document obtenu, de la remise du DIP à l'ouverture, conditions suspensives art. 2.1, assurances art.
  5.2.5) · 2. les six documents à remettre AVANT la formation initiale (lettre de mission de l'expert-comptable, plan
  financier présenté à la banque, offre de crédit, projet de statuts puis acte, attestation de dépôt des capitaux propres
  de départ, extrait BCE) · 3. constitution : SRL conseillée (pas de capital minimum depuis le CSA 2019, capitaux propres
  suffisants, art. 5:16), objet social, codes NACE-BEL 2025 10.712 et 56.112 (à confirmer au guichet), plus de
  connaissances de gestion de base (Flandre 2018, Bruxelles 15/01/2024, Wallonie 01/10/2025 ; compétences du métier
  selon la Région), apport ≈ 20 % du crédit (chapitre II A.2) + liquidités ≥ 10.000 € + formation + acompte
  `{{ acompte_droit_entree }}` du droit d'entrée `{{ droit_entree }}` · 4. intervenants et CE QUE LEUR LETTRE DE MISSION
  DOIT COUVRIR (l'intervenant rédige la sienne) : expert-comptable ITAA (plan financier art. 5:4, comptabilité selon
  l'annexe 16, transmission art. 5.2.7, honoraires…), notaire (projet de statuts, état de frais, pièces), banque (offre
  de crédit, garanties — le franchiseur n'en exige aucune —, délai compatible art. 2.1), guichet d'entreprises, caisse
  d'assurances sociales, secrétariat social, assureur (art. 5.2.5), avocat facultatif (délai X.27) · 5. financements
  complémentaires (renvoi annexe 12 ; prêt « Coup de pouce » : 75.000 € par prêteur, 300.000 € par emprunteur depuis le
  1/06/2026, enregistré chez Wallonie Entreprendre ; finance&invest.brussels ; microStart, Crédal). Textes du document
  client NON repris (périmés) : « connaissances de gestion », « capital », « K bis », liste nominative des guichets, taux
  du coup de pouce 2022, « apport 20-30 % sur 50 k€ ». Le DIP la liste (IV) et l'accusé (annexe 13, toujours la
  DERNIÈRE feuille, `rangAnnexe`) a sa case. Série unique : 19 produite par le CRM (`LEGAL_SERIE`), un document du
  registre qui portait 19 passe à 20+ une fois (`legal_serie_19_2026_12`, bilan). **L'ancien code `dip-annexe-19`**
  (rétro-planning, devenu l'annexe 1 du Guide pré-ouverture en v30) n'est plus renommé / éteint que s'il porte encore
  son ancien nom (`DIP_ANCIENS_NOMS`) ; resté éteint, il prend le code `dip-annexe-19-v30`. **Countdown** : huit points
  « Création de la société » de l'Administration (`CDN_POINTS_SOCIETE_2026_12`, J-150 → J-65 : expert-comptable,
  plan financier, offre de crédit, notaire, BCE + TVA, caisse d'assurances sociales, compte et capitaux propres,
  documents remis au franchiseur), posés UNE fois au modèle et aux countdowns ouverts (`cdn_societe_2026_12`, NL / EN
  fournis « ia », pas d'e-mail « en retard » pour un point déjà passé). **Parcours** : six cases « remis » REQUISES
  (`JALONS_SOCIETE_2026_12`, clés soc1-soc6) posées UNE fois sur l'étape qui MÈNE à la première étape « Formation »
  (production : Montage financier) — on n'entre pas en formation sans elles (`crm_jalons_societe_2026_12`, bilan).
  Diagnostic PDF : l'exemple porte l'annexe 19 FR et NL. FR + NL (NL à relire), à faire relire (avocat, expert-comptable).
- **Version 67 : annexe 20 « Communication et explication du concept »** (client, 11 déc. 2026 : « rajouter DIP :
  Communication et explication du concept ») — modèle `dip-annexe-20` (FR + NL « PID · Bijlage 20 — Communicatie en uitleg
  van het concept », NL à relire), écrit UNIQUEMENT d'après le DIP et le Contrat (rien des pages publicitaires) :
  1. le concept — 1.1 l'enseigne (Corbais 2002, Halle 2006-2025, premier contrat 2022, annexe 6), 1.2 ce que propose le
  Point de Vente (Carte, Produits fabriqués / revendus en l'état, Services, approvisionnement 6.2 : tableau à renvois),
  1.3 le Savoir-Faire en pratique (chapitre I, B.3 ; Manuel Opératoire, caisse et webshop 8.2.4, CashDro 8.2.5, fidélité
  5.1.2 (e)), 1.4 le rôle de chacun (Franchiseur | Franchisé), 1.5 comment le concept est expliqué au Candidat (premier
  entretien, immersion, remise du DIP + un mois X.27, échanges avec les franchisés en place, après la signature :
  formation, guides, lancement 4.5, visio 4.4.4) · 2. la communication — 2.1 les quatre niveaux (marque · lancement ·
  numérique · locale : ce qu'elle couvre, qui la conçoit, qui la paie, articles), variables `redevance_marketing`,
  `com_lancement`, `com_numerique` (les MÊMES que le DIP et le Contrat), 2.2 règles communes (Charte Graphique 3.2.6.2,
  bon à tirer 15 jours, agrément local 8 jours 7.2, page locale 5.2.6 (c), Internet 5.2.6 (a)(b) et 1.4, image du Réseau
  5.2.9 / 12.1.1), 2.3 la communication à l'ouverture. Le DIP la liste (IV) et l'accusé (annexe 13, toujours la DERNIÈRE
  feuille) a sa case. Série unique : 20 produite par le CRM (`LEGAL_SERIE`), un document du registre qui portait 20 passe
  à 21+ une fois (`legal_serie_20_2026_12`, bilan). Une ancienne annexe 20 restée sous ce code (retouchée, détachée ou
  éteinte) prend le code `dip-annexe-20-v67`. Diagnostic PDF : l'exemple porte l'annexe 20 FR et NL (5 pages chacune,
  relues avec Chromium, puis avec wkhtmltopdf sur le serveur : rien à corriger ; NL : libellés courts dans le tableau des
  niveaux). Les deux incohérences relevées alors sont corrigées en v68 (ci-dessous).
- **Version 68 : deux incohérences corrigées** (client, 11 déc. 2026 : « corrige les deux incohérences ») — la définition
  « Services » du contrat (annexe 7, tableau des définitions) et sa citation au DIP (chapitre I, 4-2) excluaient toute
  livraison, alors que l'art. 1.1 (v50) permet au Franchisé de livrer lui-même : elles excluent désormais « tous autres
  services de livraison… sous réserve de la livraison des Produits que le Franchisé assure lui-même à ses clients,
  entreprises et particuliers, à l'intérieur du Territoire, conformément à l'article 1.1 [du Contrat] » (FR + NL).
  Le complément signé de la période 3 (relecture du DIP, pièce `dip-complement`) n'est plus appelé « annexe 19 » (c'est
  « Créer sa société ») : un document à part, « complément au DIP signé par les parties » (avant / après) — mention de
  la version adaptée (`mentionRevision`, FR / NL) et textes de l'assistant franchisé.
- **Version 69 : relecture du néerlandais du DIP et du contrat** (client, 12 déc. 2026 : « relis aussi le DIP et le contrat
  en néerlandais ») — relu en neuf morceaux face au français (`dip_nl_2026_10.php`, `dip` et `dip-annexe-7`) : contresens
  (« negeren » → zich niet kunnen beroepen op onwetendheid, « burgerlijke stand » → burgerlijke staat, « tussentijdse
  beheerssaldi » → tussenresultaten, « punctueel », « onder diens verantwoordelijkheid »), calques (« verbiedt zich »,
  « Bevoorrading in », « in de loop van inschrijving », « zich voordoen als of »), l'abréviation française « DCP » →
  persoonsgegevens, et un seul terme partout : opzeggingstermijn, erkende leveranciers (pas « gerefereerde »), referencering
  / referenceringscentrale, raambevoorradingsvoorwaarden, aangetekende brief met ontvangstbewijs, deze Overeenkomst (pas
  « onderhavige overeenkomst »), einde van de uitwerking / ophoudt uitwerking te hebben, informaticabijstand, Producten die
  in ongewijzigde staat worden doorverkocht, Franstalige ondernemingsrechtbank, ontwerper (maître d'œuvre). **Les articles du
  contrat cités par le DIP reprennent mot pour mot le néerlandais du contrat** (alignement bloc à bloc : même français → même
  néerlandais ; 100 blocs). Annexes 10, 19, 20 : mêmes termes. Français : le DIP citait encore l'ANCIEN article 12.1.1 (avant
  v50 : tout « sans mise en demeure ») — il cite la version du contrat (fraude et problème sanitaire sans mise en demeure, le
  reste après quinze jours ouvrables) ; coquilles du contrat corrigées (Charte Graphique, Services, « endéans le délai prévu
  de quinze (15) jours », durée de la formation, soient investis, reprendre, en euros, neuf (9) ans, montant de la
  redevance). Restent à trancher (avocat) : la citation des art. X.26 à X.28 WER (à reprendre du texte officiel), « qualité
  de commerçant » (notion disparue en 2018), « article 11 (Cession du Contrat) » (l'article 11 s'intitule Agrément –
  Préemption), « redevance marketing / publicitaire » (8.2.3), « Prestations » (une fois), le renvoi « point 2-2 » des
  dirigeants (2-1). Toujours à faire relire par un juriste néerlandophone.
- **Version 70 : le contrat suit l'annexe 19** (client, 12 déc. 2026 : « aligner le contrat » — l'annexe 19 du DIP v66
  disait « constitue avant sa formation initiale (article 4.1.1 du Contrat) », ce que l'article 4.1.1 ne disait pas) :
  contrat **4.1.1** (Obligations du Franchisé) — la formation initiale ne commence qu'une fois la société constituée et
  immatriculée à la BCE et les six documents de l'annexe 19 remis au Franchiseur (lettre de mission de l'expert-comptable,
  plan financier, offre de crédit, statuts puis acte, attestation de dépôt des capitaux propres, extrait BCE) ; à défaut, le
  Franchiseur peut reporter la formation, report qui ne lui est pas imputable. **Art. 20** (société en formation) — le
  Franchisé s'engage à la faire constituer et immatriculer avant le début de la formation initiale (les clauses « à défaut
  d'immatriculation » restent). Ce sont les mêmes six documents que les cases requises du parcours
  (`JALONS_SOCIETE_2026_12`). FR + NL (NL à relire), à faire relire par l'avocat. Un contrat déjà généré garde son texte.
- **Droit d'entrée à 30.000 € (v71)** : détail des postes dans le DIP (II.1) et l'annexe 17, marchandises à l'art. 8.1,
  condition `droit_entree_detail` (`non` = textes à 15.000 €). `crm_dip_v71_2027_01` garde 15.000 € pour Dour et pour
  les lieux des candidats ouverts qui ont déjà un DIP remis ou envoyé. Cession (`droit_entree_cession`) : 15.000 €, inchangée.
- **Redevances (v72)** : 2 % marque, 1,5 % assistance, 1,5 % marketing ; les lieux déjà servis gardent 2 + 2 + 2.
- **Mise à jour des textes** : `DIP_LIB_VERSION` (72) + `DIP_ANCIENS`
  (empreintes des versions précédentes par modèle) — `crm_dip_maj()` (appelée
  par `templates_all`, après la reprise) pose la version de la lib là où le
  texte est encore une version connue, crée une annexe absente, remplace la liste des variables en
  gardant une valeur par défaut posée par le client (sauf les anciens défauts
  de la lib, `DIP_ANCIENS_DEFAUTS`), relie le contrat à « Signature » ; bilan
  `dip_maj_bilan`. Changer la lib = augmenter la version ET ajouter les
  empreintes de l'ancienne. `crm_dip_maj` passe AUSSI par `read_state` (au
  premier chargement du CRM, seulement si `dip_lib_version` est en retard) et
  par `/cron/fetch` : la nouvelle version est en base sans attendre qu'on
  ouvre Documents (en oct. 2026 la production était restée en version 5
  pendant quatre mises à jour — et son cron n'avait JAMAIS tourné,
  `cron_last_run` vide).
- **Générer** = `GenererDossier.tsx` : UN formulaire pour le modèle et toutes
  ses annexes (variables fusionnées par clé, obligatoire dès qu'un document
  l'exige), aperçu par document (onglets DIP · Annexe 1…), état de chaque
  annexe en colonne fixe (✓ texte · 📎 N pièces · ⚠ fichier à déposer ·
  📎 étude jointe / ⚠ pas d'étude / ⚠ sans emplacement), « Déjà généré le … »,
  « 🖨 PDF » = le dossier entier en un PDF (sans les fichiers joints). Crée un
  document par modèle (DIP puis annexes, dans l'ordre) à l'étape : l'e-mail de
  l'étape les joint tous, avec les fichiers de chaque annexe et l'étude après
  l'annexe 4. Entrées : fiche → Documents (une annexe n'a pas de ligne à part :
  « + 9 annexes, générées avec » ; un modèle dont une variable est à saisir
  ouvre aussi cette fenêtre au lieu d'échouer) et Documents → Modèles
  (« Générer + 9 annexes »). « ✍ À signer » envoie le DIP seul à DocuSign.
- Paramètres → Documents & mise en page : chaque annexe sous son modèle
  (colonne « Annexe N » de 64 px, « ⚠ fichier à déposer »), et dans l'éditeur
  « 4 · Annexe et pièces jointes » : Annexe de · N° · Exige une pièce jointe ·
  Joint l'étude de marché, la liste des annexes d'un modèle principal, et les
  **pièces jointes du modèle** (`crm_template_files`, ＋ Joindre · 👁 Voir ·
  ✕) — plus aucun écran ne permettait d'en déposer depuis le retrait de
  l'ancien tiroir. À DÉPOSER par le client : certificats de marque (annexe
  2), état général du marché (3), bilans Asima (5).

## Générer le DIP : fiche, conditions, Cockpit, zone, deuxième personne (31 oct. 2026)

- Client, 31 oct. 2026 (captures de la fenêtre Générer) : « Téléphone portable du
  candidat — récupérer dans la fiche comme le Monsieur / Madame ; rajouter la
  possibilité d'une deuxième personne dans le DIP » ; « toutes ces données
  (acompte, communication de lancement, garantie, formations, redevances…) doivent
  venir du référentiel ; si manquant on clique et on est redirigé vers le
  référentiel, même chose pour l'éditer » ; « points de vente : compter les shops
  actifs via l'API » ; « Annexe 1 : où est le générateur de codes postaux ? il faut
  l'intégrer dans le wizard du DIP » ; « pour l'annexe, mets la carte de
  l'emplacement avec les codes postaux et la map ».
- **Une seule règle de la valeur proposée** : `propose()` (`GenererDossier.tsx`),
  lue par le formulaire ET l'étiquette d'origine — source auto (fiche : nom,
  e-mail, téléphone…) → initiales → **fiche** (`civilite` ← sexe de la fiche,
  `civiliteDe`) → conditions → valeur retenue → lieu → zone → réseau → défaut.
  Civilité = liste Madame / Monsieur. **L'Associé** (`associe` : annexe 7, contrat d'associé, pacte ;
  client, 5 nov. 2026 : « dans la fiche candidat, j'ai bien toutes les informations pour le DIP ? ») est
  proposé depuis la fiche, « Madame Claire Dupont » (NL « Mevrouw … », `associeDe`), APRÈS une valeur
  retenue (un autre associé saisi dans l'assistant reste le sien) ; l'assistant le montre en exemple.
  **Naissance et domicile sur la fiche** (client, 1er nov.
  2026 : « ces données doivent être reprises dans la fiche candidat ») : onglet Profil →
  « Adresse du domicile », « Date de naissance » (champ `FrDateInput` : « jj/mm/aaaa » quelle que soit la langue du navigateur, « / » posés à la frappe, 📅 = calendrier natif ; client, 5 nov. 2026 — aussi pour la deuxième personne), « Lieu de naissance » —
  `crm_candidates.naissance_date` (DATE), `naissance_lieu`, `adresse` (auto-migration ;
  `naissanceDate` / `naissanceLieu` / `adresse` dans `read_state`/`write_state`, **clé absente
  = conservés**). Générer en compose `naissance` (`naissanceDe` : « né / née / né(e) le 1er mars
  1990 à Namur », NL « geboren op 1 maart 1990 te Namen ») et `adresse_domicile` (source
  « fiche »). **Nationalité et situation matrimoniale sur la fiche** (client, 5 nov. 2026 : « oui,
  ajoute nationalité et situation matrimoniale à la fiche ») : onglet Profil, sous la naissance —
  `crm_candidates.nationalite` (VARCHAR 80) et `situation_matrimoniale` (VARCHAR 160), auto-migration,
  `nationalite` / `situationMatrimoniale` dans `read_state`/`write_state` (**clé absente = conservés**).
  `etatCivil.tsx` (UNE règle, lue par la fiche, Générer, l'assistant et le tableau Données du Registre
  légal) : la fiche garde un CODE — nationalités `NATIONALITES` (BE, FR, NL, LU… « Belge ») ; situations
  `SITUATIONS` (célibataire, marié(e) sous le régime légal / de la séparation de biens, cohabitant(e)
  légal(e), cohabitation de fait, séparé(e) de fait, divorcé(e), veuf / veuve) — ou, « Autre… », le texte
  tapé tel quel (`ChampEtatCivil`, liste + texte). Le document l'écrit dans SA langue et au genre de la
  fiche (`nationaliteDe` : « de nationalité belge » / NL « van Belgische nationaliteit » ; `situationDe` :
  « mariée sous le régime légal » / « gehuwd onder het wettelijk stelsel ») ; ce qui est tapé dans Générer
  redevient un code s'il est reconnu (`lireNationalite`, `lireSituation`). Assistant franchisé, étape
  Contrat : les MÊMES champs, qui écrivent SUR la fiche (`onEtatCivil` → `etatCivilFiche`, App).
  `civiliteDe`, `naissanceDe`, `associeDe` vivent aussi dans `etatCivil.tsx` (réexportés par
  `GenererDossier`). **Deuxième personne sur la fiche** (client, 5 nov. 2026 : « ajoute aussi la deuxième
  personne à la fiche ») : onglet Profil, sous la situation matrimoniale — interrupteur « Deuxième personne
  (co-candidat) » puis civilité, prénom et nom, date et lieu de naissance, adresse, e-mail, téléphone
  (`BlocPersonne2`). `crm_candidates.personne2` (TEXT JSON {actif, civilite, nom, naissanceDate,
  naissanceLieu, adresse, email, telephone}, auto-migration ; `crm_personne2_json` nettoie, NULL quand rien
  n'est saisi et l'interrupteur éteint) ; `personne2` dans `read_state`/`write_state` (**clé absente =
  conservée**). Générer en tire `deuxieme_personne` (oui / non dès que la fiche en dit quelque chose) et
  `civilite_2` … `telephone_2` (`personne2De`, `naissance_2` composée comme `naissance`) ; une deuxième
  personne tapée dans Générer remplit les champs VIDES de la fiche et y allume l'interrupteur. Ce qui est tapé quand la fiche était vide
  (téléphone, civilité, naissance — relue par `lireNaissance` —, adresse, nationalité, situation
  matrimoniale) RETOURNE sur la fiche à la génération (`onFiche` →
  `completerFiche`, App ; la sauvegarde suit) et est retenu pour le candidat (une
  variable auto vide se retient comme une manuelle).
- **Conditions du contrat en lecture seule** : `CLES_CONDITIONS` = les clés de
  `GROUPES` (`ConditionsContrat.tsx`) sauf « Le lieu » (territoire, point de vente,
  CA : propres au dossier). Une case grise cliquable avec son origine (réseau,
  📍 lieu, défaut, ce candidat, Cockpit) et « ✎ » ; vide = « À fixer dans les
  Conditions du contrat → » en rouge, et sous le formulaire la liste des
  conditions à fixer, cliquables. Un clic → `onConditions(cle, portee)` →
  `allerConditions` (App) : Générer et la fiche se ferment, Légal → Contrats →
  « Conditions du contrat » s'ouvre (`conditionsCible`) à la portée d'où vient la
  valeur (`opp:<id>` si « 📍 lieu », sinon le réseau), la ligne en évidence et
  son champ prêt. Même chose depuis l'assistant franchisé (étape 1, « Variables
  générales » : chaque ligne cliquable) et Documents → Modèles.
- **Points de vente du réseau** (`reseau_points_vente`, `reseau_franchises`) :
  `GET /reseau/boutiques` (`reseau_boutiques`, `lib/newsletters.php`) = les
  boutiques ACTIVES du Cockpit (`/stores`, statut « Ouvert » = `shops.active`) et,
  parmi elles, celles sous franchise — l'API ne rend pas ce drapeau : il est lu
  dans le champ `franchise` de `/stores` (7 nov. 2026 ; avant : la table `shops` du Cockpit).
  Origine « Cockpit » (info-bulle : les boutiques comptées) ; Cockpit muet ou
  drapeau illisible = la condition du réseau, dit en ambre. Générer ET l'assistant.
  **Conditions du contrat** (client, 31 oct. 2026 : « un petit reload à côté du
  nombre ») : ces deux lignes montrent le compte du Cockpit (case grise, badge
  « Cockpit », info-bulle = les boutiques et l'heure de lecture) et **↻** à côté
  (`lireBoutiquesReseau(true)` → `?frais=1`) ; la saisie n'apparaît que Cockpit muet
  (« ⚠ Cockpit », la valeur qui sert en attendant).
- **Territoire concédé relié à l'emplacement** (client, 31 oct. 2026 : « Le lieu —
  Territoire concédé (relié à l'emplacement) ») : dans les Conditions du contrat il
  ne se saisit plus — pour un lieu, le texte de SA zone de chalandise
  (`texteTerritoire`, `listZones`) ou « ⚠ Zone de chalandise à tracer », et
  « 🗺 Zone · N → » ouvre Emplacements → Éditer (prop `onEmplacement`,
  `allerEmplacement`) ; pour le réseau, « Relié à l'emplacement ». Une ancienne saisie
  se retire par ↺. Générer : la zone passe avant une ancienne saisie du lieu (le
  contrat garde la valeur retenue de son DIP).
- **Annexe 1 — zone de chalandise d'ici** : sous « Territoire concédé »,
  « 🗺 Zone de chalandise · codes postaux (N) » ouvre `ZoneDip` (couche
  zIndex + 10, Échap la ferme seule) = LE MÊME `ZoneChalandise` qu'« Éditer
  l'emplacement », pour l'emplacement du candidat (`ecrireZone`, un code dans une
  seule zone, conflit nommé) ; enregistrée, le texte du territoire est recomposé.
  Candidat sans emplacement : dit (« rattachez-le d'abord »). Le DIP (ou une zone
  retouchée d'ici) prend la zone d'AUJOURD'HUI avant la valeur retenue.
- **Carte de l'annexe 1** : `<div data-carte="zone"></div>` (lib v16) remplacé à
  la génération par `carteZoneHtml` (`carteZone.ts`) — SVG dessiné depuis les
  contours des codes postaux (`contoursCp.ts`, aucun serveur de tuiles : net à
  l'impression, lisible hors ligne) : la zone en bordeaux (bord plein = exclusif,
  pointillés = non exclusif), les codes voisins en gris, l'emplacement, l'échelle,
  le nord ; légende ; puis « Codes postaux du territoire » (code · commune ·
  localités · province, table bpost). **La carte est TOUJOURS là dès qu'on peut
  situer quelque chose** (client, 31 oct. 2026 : « annexe 1 ne montre pas la
  carte » — en production aucun emplacement n'avait encore de zone tracée) : la
  zone de l'emplacement ; à défaut les codes postaux CITÉS dans le texte du
  territoire (`codesDuTexte`, « 4280 (Hannut), 4287… », bord plein, exclusivité non
  dite) ; à défaut « Carte de l'emplacement » — l'emplacement (lat/lng, sinon le
  centre de son code postal, `centreDuCp`) et les codes voisins dans un rayon de
  9 km, sans tableau. Colonne de l'annexe : « 🗺 carte · N codes » / « ⚠ zone à
  tracer » (carte du lieu seul) / « ⚠ sans emplacement » / « ⚠ lieu à situer ».
- **L'emplacement du candidat** dans Générer = `opp_id`, sinon son lieu saisi
  (libellé complet, puis ville — la lecture d'`oppDe`, App) : beaucoup de fiches
  d'avant ne portent que « Hannut ». Il porte les conditions du lieu, la zone, la
  carte et le CA.
- **CA à maturité (annexe 11) = le CA de l'emplacement, jamais saisi dans
  Générer** (client, 31 oct. 2026 : « vient des données de l'emplacement ») :
  d'abord le **CA potentiel VALIDÉ sur la fiche de l'emplacement** (bloc Réseau —
  client, 1er nov. 2026 : « le DIP d'Anderlues calcule sur 600 000 alors que la
  pré-étude dit un autre montant ; se caler à la pré-étude, le champ, qui reste
  éditable à tout moment » ; `GET /reseau` → `valides` {oppId: {cp, potentiel,
  le}}, tous les emplacements, dans une section ou non ; Générer lit le réseau dès
  qu'un document porte `ca_maturite` ou la page de présentation, bouton grisé tant
  qu'il se lit) — il fait aussi le « CA cible à maturité » de l'annexe 0 ; sinon le
  « CA plan » de son dossier d'implantation (`GET /implantations` → `caPlan`, ce
  qu'« Éditer l'emplacement » montre quand le dossier existe), sinon le « CA
  prévu » saisi sur l'emplacement (« 640 k€ » lu ×1000) ; une ancienne condition
  « 📍 lieu » `ca_maturite` en dernier recours. Case grise « 615 000 € HT par
  an » + « 📍 emplacement » (info-bulle : d'où) ; vide = « À renseigner sur
  l'emplacement → » ; un clic (`onEmplacement` → `allerEmplacement`, App) ferme
  Générer et la fiche et ouvre le dossier d'implantation (`implFocus`), sinon
  Emplacements → Éditer de ce lieu (prop `editer` d'`Emplacements`). Retiré du
  groupe « Le lieu » des Conditions du contrat (un réglage, un seul endroit).
- **Deuxième personne** (lib v16) : `deuxieme_personne` (oui / non, défaut non —
  un interrupteur dans Générer) et `civilite_2`, `nom_2`, `naissance_2`,
  `adresse_domicile_2`, `email_2`, `telephone_2` (montrés et requis seulement
  quand c'est oui, `PERSONNE_2`). Le DIP : son identification sous celle du
  candidat (« Les deux personnes désignées ci-dessus présentent ensemble leur
  candidature… »), son nom à la signature ; l'annexe 13 : sa ligne, sa propre
  déclaration de réception, sa signature, « en autant d'exemplaires originaux que
  de parties ». Le pied « Paraphe des parties » de CHAQUE document du dossier lui
  donne une case (« Le second Candidat », `paraphe2`, appliqué à la génération).
- **Annexe 7 générée avec le DIP ≠ contrat** : le suivi légal (`legal_suivi`) et
  « Remettre au DIP » reconnaissent le projet de contrat du dossier à un DIP classé
  à la MÊME étape dans les dix minutes ; seule, l'annexe 7 est le contrat (avant,
  générer le DIP marquait « Contrat de franchise ✓ » dans l'assistant et le suivi).

## Données du DIP : la fiche ou le référentiel, rien d'autre (5 nov. 2026)

- Client : « toutes les données variables du DIP concernant le candidat doivent être dans la fiche du
  candidat ; pareil pour le reste concernant la marque dans le référentiel ». Relevé des 119 variables des
  modèles légaux (DIP et annexes, contrat, associé, convention, pacte, avenant, guides) : chacune a UN
  endroit — **la fiche** (le candidat et son dossier), **les Conditions du contrat** (la marque et le
  réseau), **l'emplacement** (territoire, point de vente, CA), le Cockpit (points de vente), la date du jour.
- **Fiche → Profil → « Dossier DIP et contrat »** (`DonneesDossier.tsx`, bloc repliable sous l'état civil et
  la deuxième personne) : société du franchisé (statut En formation | Constituée, dénomination, forme,
  capital, BCE si constituée, siège, représentant) · comptabilité (fiduciaire, comptable, contact) · apport
  personnel (annexe 15) · associé (interrupteur « Contrat d'associé » `associe_contrat`, associé — vide = le
  candidat, `associeDe` —, parts) · remise du DIP (n°, date, lieu, mode) · contrat (date, date d'effet,
  indexation) · prêt de la marque (interrupteur `pacte_pret`, prêteur, montant, objet, actions, garants) ·
  formateurs (lus, désignés dans Application mobile). Stockage = `crm_doc_valeurs` (les valeurs « retenues
  pour le candidat ») : le MÊME que Générer et l'assistant franchisé — un seul endroit pour la valeur, trois
  écrans qui la montrent. Enregistré en quittant le champ (date en champ date, écrite « 5 novembre 2026 »,
  la forme que lit `dateFr`) ; vide = retiré (le document reprend son défaut). `CLES_DOSSIER` : la colonne
  « Source » du tableau Données (Registre légal) dit « Fiche » pour ces clés.
- **Conditions du contrat → « La marque »** : `marque_office`, `_titulaire`, `_date`, `_numero`, `_classes`
  (les mêmes clés que « Variables de l'annexe » 2 — même stockage, lecture du certificat comprise) et
  `nom_domaine`. Dans Générer elles restent celles de l'annexe 2, jamais deux fois (`CLES_CONDITIONS` exclut
  `CLES_ANNEXE`).
- Restent saisis À LA GÉNÉRATION, et c'est voulu : les champs d'un avenant (`avenant_*`, un par avenant).

## Annexe 0 « Présentation du projet » du DIP (31 oct. 2026)

- Client : « dans Générer — DIP, rajouter une annexe 0 : Présentation projet, avec les
  photos… ». Lib DIP **v18** : la page de présentation quitte le chapitre II du DIP et
  devient le modèle **`dip-annexe-0`** « Présentation du projet » (`annexe_no` 0 — le DIP
  se reconnaît désormais à son CODE dans `dip_annexe_creer` et `crm_dip_2026_10`, plus à
  `n = 0`) : titre, une phrase d'introduction, puis `<section
  data-presentation="magasin"></section>` que la génération remplit (ci-dessous) ; sans
  rien à montrer, l'annexe garde son introduction. Le DIP la cite en tête de « IV - Liste
  des annexes », l'annexe 13 dans ses cases à cocher. Générer : onglet « Annexe 0 », son
  état dans la liste des annexes (📷 N photos · ⚠ sans photo · ⚠ sans emplacement).
  Paramètres → Documents : le n° d'annexe accepte 0. Ce qui suit décrit le contenu (il
  était une page du DIP, v17).

- Client : « dans l'impression du DIP rajouter une page de présentation du magasin —
  photo de l'emplacement, photo intérieure, ou plusieurs — à récupérer dans la fiche
  d'emplacement : visualisation extérieure, situation, visualisation intérieure », puis
  « avec aussi le CA cible à maturité… toutes les infos de la fiche importantes à
  savoir ». Lib DIP **v17** : `<section data-presentation="magasin">` en tête du
  CHAPITRE II (page à part, avant « I - Informations juridiques »), titre « Présentation
  du point de vente proposé » + une phrase (« à titre indicatif »).
- À la génération (`GenererDossier` → `presentation.ts`, `presentationHtml`) la section
  reçoit **« Le point de vente en bref »** (tableau : adresse, localité · province, statut
  de l'emplacement `KINDS`, surface, **CA cible à maturité** — la même source que
  l'annexe 11 : CA plan du dossier d'implantation, sinon CA saisi —, investissement,
  ouverture visée, zone de chalandise : N codes, exclusive ou non ; une ligne vide ne
  s'écrit pas) puis les **photos par vue** — Visualisation extérieure · Situation ·
  Visualisation intérieure, deux au plus par vue, six en tout (`PRES_MAX_PAR_VUE`,
  `PRES_MAX`) ; à défaut d'extérieur, la photo de présentation de l'emplacement. Les
  photos sont lues par la session (`urlFichierProjet`), RÉDUITES dans le navigateur
  (1000 px, JPEG 0,72) et INTÉGRÉES en data: (le PDF du serveur n'a rien à chercher ;
  la limite d'envoi PHP est basse : ~90 Ko la page). Mise en page en tableaux et en mm
  (wkhtmltopdf ne lit ni flexbox ni grid). Sans emplacement ni photo ni information :
  la page est RETIRÉE. Générer : ligne « Présentation du point de vente » en tête de la
  liste des annexes (📷 N photos · ⚠ sans photo · ⚠ sans emplacement), bouton grisé tant
  que les photos se lisent. Registre légal (aperçu, 🖨) : « — » et cadres vides.
- **Les photos se classent sur l'emplacement** : Emplacements → Éditer → bloc
  « Présentation du point de vente (DIP) » (`DocumentsEmplacement.tsx`) — par vue,
  vignettes (✕ = retirer de la présentation, la photo reste dans 📁 Fichiers → Photos),
  « ＋ Ajouter » (JPEG, PNG, WEBP ; dépôt par morceaux), « Photos du projet… » (une photo
  déjà dans le Drive). **Recadrage à l'import** (client : « faire un cropping pour avoir
  le bon format à l'import de la photo, plus un resize, pour que la photo ne soit pas
  trop grosse ») : `RecadrerPhoto.tsx` (portail dans `<body>`, z-index 270 : sinon sous
  la carte Leaflet de la fiche ; Échap = elle seule) — format Paysage 3:2 (défaut ;
  4:3 pour « Situation »), 4:3, Carré, Portrait 3:4 ; glisser pour cadrer, curseur ou
  molette pour zoomer, grille des tiers ; sortie JPEG 0,85 de 1600 px au plus sur le
  grand côté (jamais agrandie ; taille affichée) — plusieurs photos choisies d'un coup
  passent une à une (« Photo 2 sur 3 »), « Annuler » abandonne le reste. Enregistré TOUT DE SUITE (pas le bouton « Enregistrer »). La vue
  vit dans **`crm_proj_vues`** (ref `pf:`/`lf:`/`om:` → `exterieur` · `situation` ·
  `interieur` · `preplan`, table du CRM seul, `proj_vue_poser`) ; `GET /projets/{opp}`
  la rend (`vue`), le dépôt (`vue` au dernier morceau) et `PUT /projets/{opp}/fichiers`
  la posent, la suppression la retire. L'assistant de création ne l'a pas : la fiche
  doit exister (« Éditer » ensuite).
- **Plan d'implantation** (client : « et plan d'implantation aussi ») : quatrième vue
  de la page (`plan`), pleine largeur, un plan par ligne (190 mm de haut au plus, 115 à
  deux), lu à 1600 px dans le DIP (les photos : 1000). Rangé dans 📁 Fichiers → Plans
  d'implantation (« Après signature » pour l'ENVOI depuis Fichiers — dans le DIP, c'est
  le client qui l'a demandé). Un plan en PDF : sa première page devient une image
  (`premierePagePdf`, pdf.js, 2400 px) puis passe au recadrage, « Format d'origine »
  d'office (rien n'est coupé), sortie 2000 px.
- **Pré-plan d'architecte** (client : « rajouter le pré-plan d'architecte dans les
  documents liés à l'emplacement ») : même bloc — « ＋ Déposer le pré-plan » (PDF,
  image, DWG/DXF) → 📁 Fichiers → **Plans d'implantation** (vue `preplan`, visibilité
  « Après signature » : la règle des plans), « ★ Dernier », 📐 ouvrir, ✕ = ne plus le
  compter comme pré-plan. Il n'est PAS dans le DIP (rien des plans avant la signature).
- **DIP régénéré = une seule version jointe** (client, en session de test : « quand je
  regénère le DIP je regénère aussi toutes les annexes ») : Générer refait TOUT (DIP et
  chaque annexe, carte de la zone, budget, TF Buddy, page de présentation, PDF) en
  NOUVEAUX documents ; les anciens restent dans la fiche (« + N autres »), mais
  `stage_document_attachments` ne joint plus que la DERNIÈRE version de chaque document
  (même modèle et même nom ; deux avenants numérotés restent deux documents ; un fichier
  déposé part toujours) — l'e-mail d'étape emportait chaque version. Pour repartir de
  zéro : fiche → Profil → « ↩ Remettre le dossier au DIP » → « Depuis le DIP ».
- Diagnostic des données : le DIP d'exemple (`tools/fixtures/docpdf-exemple.json`, données
  et photos FICTIVES) porte la page ; `diag-docpdf.php` en sort la vignette rendue par
  wkhtmltopdf (« présentation du point de vente : page n »).

## Nom des documents et des PDF : la localisation (5 nov. 2026)

- Client : « le nom du fichier doit intégrer la localisation ». Un document généré s'appelle
  « <modèle> — <candidat> — <lieu> » (`avecLieu`, `lieuDuNomDoc` dans `data.ts` : ville de l'emplacement
  rattaché, sinon le lieu saisi sans son complément ; « En attente » ne compte pas) — c'est aussi le nom de sa
  pièce jointe PDF dans les e-mails. Téléchargements : « <dossier> — <candidat> — <lieu> »
  (`nomPdfDossier`, `DocumentsGeneres.tsx`), PDF pour DocuSign « <candidat> <n° DIP> - DIP - <lieu> »,
  pièces déposées « <candidat> <n° DIP> - DocuSign - <lieu> » (`legal_lieu_candidat`, `lib/legal.php`).
  Un document généré avant garde son nom.

## Une annexe ne part jamais deux fois (DIP et contrat, 5 nov. 2026)

- Client : « vérifier que lors de l'édition du DIP les annexes ne se doublent pas (DIP et contrats) ». Un document
  du registre peut être joint à une annexe du DIP ET au contrat (série unique : annexe 2 = certificats des deux
  côtés) ; le projet de contrat (annexe 7) part avec le DIP. Depuis la mention « DIP · Annexe n° 2 » /
  « Contrat de franchise · Annexe n° 2 » posée sur chaque page, les deux copies n'avaient plus le même contenu
  et le contrôle par empreinte les laissait partir toutes les deux. `template_annex_files` rend désormais
  **`empreinte`** = md5 du fichier d'ORIGINE (avant la mention) ; `stage_document_attachments` (e-mail d'étape)
  ET `docpdf_dossier` (PDF du dossier, qui n'avait aucun contrôle) ne gardent qu'une fois une même empreinte.
  Un DIP régénéré : seule la dernière version de chaque modèle part (clé = le modèle ; un avenant = son
  numéro, `Avenant n° N`, le nom portant aussi le candidat et la localisation). Générer : chaque modèle une
  seule fois dans la liste (`docs`, un document « avec » déjà annexe n'est pas doublé). Testé sur base locale
  (même certificat sur l'annexe 2 et le contrat : 1 fois dans l'e-mail et le PDF ; DIP régénéré : 4 pièces).

## DIP : le français est toujours l'officiel, le néerlandais s'y ajoute en traduction (16 déc. 2026)

- Client : « lors de la génération du DIP, l'option rajouter le DIP en néerlandais avec la note (ceci est la
  traduction de notre DIP original et officiel) » — une case à cocher qui ajoute tout le dossier en néerlandais à
  un dossier en français. Décisions de Sam : « FR toujours officiel », ajout possible « avant la remise » seulement.
  Plan et spécification : `recrutement/docs/superpowers/specs/2026-12-16-dip-traduction-nl-design.md`.
- **La case** « Ajouter le DIP en néerlandais (traduction) » (`GenererDossier.tsx`) : cochée d'office si la fiche est
  en NL, décochée sinon (valeur initiale = la langue de la fiche, jamais retenue d'une fois à l'autre). Deux passes : le dossier FR (l'officiel) est généré et classé
  d'abord, puis le dossier NL, chaque document marqué traduction. Si des textes NL sont restés en français, une
  **pause de relecture** s'intercale avant la 2e passe. FR enregistré mais NL en échec ou fenêtre fermée : le FR
  reste classé, la fiche le dit (« traduction NL non générée », y compris PDF du FR en échec ou fenêtre fermée en route ;
  en express / version adaptée, le PDF du FR se télécharge quand même), « Ajouter la traduction NL » relance le NL seul (`traductionSeule`).
- **La marque** : colonne `crm_documents.traduction` (TINYINT, 0 par défaut, créée par `ensure_doc_templates_v2()`).
  Les DIP NL générés AVANT ce changement (`traduction = 0`) ne sont ni renommés ni requalifiés. Logique pure côté
  écran : `web/src/dipTraduction.ts` (essais : `node --test --experimental-strip-types tests/*.test.ts`) ; côté
  serveur : `api/lib/dip_traduction.php` (essais : `php recrutement/tools/tests-dip-traduction.php`). Noms : le nom NL
  habituel + « (vertaling) » ; PDF du dossier « … - DIP (vertaling) ».
- **Qui ignore la traduction** (elle ne prend jamais la place du FR) : DocuSign (`ids[0]` = toujours le FR), l'assistant
  contrat (`dossierDip`), `dernierDip` / `dipOfficiel`, `legal_suivi` (dates du FR ; il appelle
  `ensure_doc_templates_v2()` avant sa requête), le verrou `dip_verrou`. Les annexes rejoignent le DIP de LEUR
  marque traduction (jamais l'autre, même à moins de 10 minutes) ; la langue ne compte pas, les annexes d'un DIP NL
  d'avant le 12/12/2026 étant enregistrées en `fr`.
- **E-mail de l'étape DIP** : `stage_document_attachments` envoie le dernier DIP FR ET la dernière traduction
  (clé `dipt_cle_envoi` = modèle + « |t ») ; une traduction plus ancienne que le dernier FR de sa clé ne part pas
  (`dipt_garder_traductions`) ; `ensure_doc_templates_v2()` est appelé avant la requête. Plafond de 18 Mo : les pièces sont lues par id croissant, celles de la
  traduction (générée après) sautent donc en premier.
- **La mention** (texte fixe, jamais d'IA) : un encadré NL en tête du DIP (et sur la page de garde, avant la mention
  confidentielle ; le DIP adapté porte les DEUX mentions) + un paragraphe-marqueur `<p class="doc-traduction-pied">`
  « Vertaling — alleen de Franse versie van het PID is officieel. » imprimé en pied de CHAQUE page. Serveur :
  `docpdf.php` extrait le marqueur (`DIPT_PIED_RE`, `dipt_pied`) → ligne du `--footer-html` de wkhtmltopdf
  (`docpdf_pied_html(..., $traduction)`, marge basse +4 mm) ; Chromium : style fixe (`docpdf_pied_traduction`, 19 mm
  au-dessus du bas avec paraphe). Impression du navigateur : `printTraduction` dans `docmerge.ts`. La mention vivant
  dans le HTML, l'empreinte du cache PDF change d'elle-même. Pièces déposées du Registre légal (PDF joints) : pas
  de ligne « Vertaling ».
- **« Ajouter la traduction NL »** (`DocumentsGeneres`, `AssistantContrat`, `App`) : seulement sur un DIP FR généré
  ET pas encore remis (`dip_verrou` nul) ; jamais après la remise, ni sur un ancien DIP NL officiel (langue ≠ fr).
- **Relu le 16/12/2026** : Chromium (rendu `docpdf_rendre`, 17 pages : la ligne sur chaque page, couverture comprise,
  au-dessus du paraphe, « n / N » intact) ; puis **wkhtmltopdf 0.12.6.1 (with patched qt)**, le moteur de production,
  installé dans le conteneur pour l'occasion (DIP 6 pages + annexe 2 pages : la ligne sur les 8 pages, au-dessus du
  paraphe, « n / N » intact, rien de coupé). **Reste** : un essai FR + NL de bout en bout sur le serveur (workflow
  `recrutement-relire-pdf.yml` ou `tools/diag-docpdf.php`) et le **libellé des mentions à valider avec l'avocat**.

## Lire un document généré (31 oct. 2026)

- Client : « où je peux lire ou avoir le DIP une fois généré ? » — il ne se lisait
  que dans l'écran Documents. **`DocumentsGeneres.tsx`** : la liste des documents
  générés d'un candidat avec « 👁 Lire » et « 🖨 PDF », dans la fiche (onglet
  Documents, « Générés pour ce candidat », prop `generes` de `FicheCandidat`) et
  l'assistant franchisé (étape 1 : le DIP ; étape 4 : contrat, associé,
  convention, pacte ; étape 5 : avenants — prop `codes`).
- **Un dossier = le document principal + les annexes de son modèle**
  (`dossiersDe`) : chaque annexe rejoint le principal généré JUSTE AVANT elle (même
  étape, dix minutes) — deux DIP générés coup sur coup gardent chacun les leurs ;
  une annexe générée seule (le contrat = l'annexe 7) est un document à part. Le
  plus récent d'abord, quatre affichés (« + N autres »).
- `LectureDossier` (z-index 256, Échap = elle seule) : un onglet par document
  (« DIP · Annexe 1… »), l'aperçu A4 (`FitPreview`), « 🖨 PDF du dossier (N) » =
  `fusionnerDocs` (l'en-tête du premier, le corps de chacun, un saut de page entre
  eux, un seul pied « Paraphe des parties »), « 🖨 Ce document ». Depuis le PDF
  serveur (section suivante) : « ⬇ PDF » / « ⬇ PDF du dossier (N) » = LE fichier
  plat qui part (`telechargerPdf`), « 🖨 » reste l'impression du navigateur.

## PDF plat et vérifié de chaque document généré (31 oct. 2026)

- Client : « le générateur de contrat doit sortir un PDF plat et propre avant
  envoi, sinon tu auras des échecs idiots en production ». Avant, un document
  généré partait en FICHIER HTML (pièce jointe « DIP — X.html », HTML envoyé à
  DocuSign). **`lib/docpdf.php`** : le SERVEUR rend le PDF (`docpdf_rendre`), le
  vérifie (`docpdf_verifier` : %PDF, %%EOF, pages, pas chiffré ; `docpdf_trous` :
  une variable `{{ … }}` restée vide = refus « Régénérez ») et le garde
  (`crm_doc_pdf`, clé = empreinte du HTML : un document retouché est rendu à
  nouveau ; effacé avec le document, l'effacement RGPD et la remise au DIP).
- **Moteurs** (`docpdf_moteur`) : Chromium s'il existe (`CRM_CHROMIUM` pour les
  essais locaux : celui de Playwright), sinon **wkhtmltopdf 0.12.6.1 « with
  patched qt » — le SEUL en production** (diagnostic du 31/10 : pas de Chromium,
  `pdfinfo`/`pdftotext`/`pdftoppm` présents). Ce WebKit ancien ignore variables
  CSS, flexbox, `calc()`, pied fixe répété et SVG intégré : `docpdf_papier` en
  fait une version qu'il lit — variables résolues (`docpdf_variables_css`),
  `calc`/`max` évalués, flexbox doublé en `-webkit-box`, `background-size` à part,
  la carte SVG de l'annexe 1 en IMAGE SVG (data:) à 160 mm, logo et polices
  intégrés en data: APRÈS les variables (`docpdf_integrer` : un « ;base64 »
  coupait la déclaration `--logo`), « Paraphe des parties » + « n / N » en VRAI
  pied de page (`--footer-html`, répété sur chaque feuille ; marge basse 32 mm).
  Plusieurs documents = un seul fichier (wkhtmltopdf : plusieurs `page`, n° de
  page continus ; Chromium : `docpdf_fusionner`). Contrôlé sur le serveur : DIP
  43 pages en 1,1 s, dossier 49 pages en 1,2 s, paraphe et n° sur chaque page,
  aucun mot hors de la feuille, carte dessinée.
- **Rendu À LA GÉNÉRATION** : Générer (« PDF 3/14… » sur le bouton), la
  génération d'un modèle depuis la fiche et la génération automatique à l'étape
  appellent `POST /documents/{id}/pdf` (`preparerPdf`) — un échec se dit TOUT DE
  SUITE (alerte ; les documents restent classés). `GET /documents/{id}/pdf` et
  `GET /documents/pdf?ids=…&nom=…&dl=1` (le dossier en un fichier) servent le PDF.
- **Envois** : `doc_piece_pdf` — `stage_document_attachments`,
  `single_document_attachment`, `piece_par_cle('doc:')` joignent « <nom>.pdf »
  (application/pdf), JAMAIS le HTML ; PDF impossible = une pièce SANS contenu qui
  porte `erreur` : l'aperçu de l'e-mail la dit en rouge (« ⚠ PDF impossible : … »,
  `MailAttachment.erreur`), `msg_create` REFUSE l'envoi (statut échec, « PDF
  impossible — « X » : raison ») tant qu'elle est cochée. DocuSign
  (`docusign_resolve_doc`) reçoit le PDF, sinon 422.
- **Mise en page du PDF des documents du Registre légal** (client, 5 nov. 2026 : « vérifier la mise en
  page, le design system, les sauts de page, le logo » — DIP de test relu : 206 pages, dont des dizaines
  presque vides) : `docpdf_sauts` (`lib/docpdf.php`, les deux moteurs) — pour un corps `.dip`, les
  réglages « saut avant chaque H2 / H3 » (`#doc-breaks`) ne s'appliquent plus ; seuls « CHAPITRE … » /
  « HOOFDSTUK … », les parties du contrat (« I. … ») et ses annexes (« ANNEXE n : … ») ouvrent une page
  (classe `dip-chap`, jamais le premier titre du document) ; ailleurs un titre qui suit un titre ne repart
  plus seul. `docpdf_garde` (wkhtmltopdf ignore `page-break-after: avoid`) : titres / annonces
  (`p.dip-intro`, « Le Candidat : ») + le bloc suivant (paragraphe ≤ 1100 caractères, premier point d'une
  liste, tableau ≤ 8 lignes) dans un cadre insécable. `docpdf_bords_opaques` : une bordure `rgba()`
  devient sa couleur opaque sur blanc — ce WebKit dessinait l'image suivante avec l'opacité du filet (le
  logo de l'en-tête sortait à 14 %). `withDocBreaks` (aperçu) suit la même règle. `DOCPDF_PAPIER_V`
  entre dans l'empreinte du cache `crm_doc_pdf` : l'augmenter à chaque changement du rendu papier.
  Relu avec le moteur de production (workflow « Relire un PDF généré (DIP) », version « branche ») :
  162 pages. Le journal du workflow porte le PDF en base64 coupé de « - » tous les 3 caractères
  (GitHub masquait le nom d'utilisateur SSH dans le base64) ; supprimer le journal une fois relu.
- **Double contrôle page par page** (client, 5 nov. 2026 : « il y a une page corrompue dans le téléchargement du DIP,
  mettre un double check ») : `docpdf_controle($pdf, $detail)` (`lib/docpdf.php`) DESSINE chaque page (pdftoppm, 8 ppp)
  et relit le fichier (`qpdf --check` : 0 ou 3 = sain) — une page qui ne se dessine pas ou une erreur du moteur = abîmé
  (`$detail` : quelles pages). Appliqué à : chaque fichier joint d'une annexe (`docpdf_dossier` ; abîmé → `docpdf_reparer` :
  réécrit par Ghostscript, sinon redessiné en images 150 ppp ; irréparable = retiré, « page abîmée, fichier retiré » dans
  `X-Pieces-Manquantes`), chaque morceau rendu par wkhtmltopdf (`docpdf_rendre_sain` : refait une fois), le dossier assemblé
  (sinon réassemblé par qpdf, Ghostscript, pdfunite), l'étiquette « Annexe n° N » (`docpdf_tampon` : `docpdf_pdf_sain`, cache
  `crm-tampon-v2-`) et le PDF d'un document seul (`docpdf_document` : refait une fois, jamais gardé abîmé ; `DOCPDF_PAPIER_V` = 5).
  Réponse : `X-Pieces-Reparees`, `X-Pdf-Controle` (ce qui reste abîmé, au journal aussi). Navigateur (`telechargerPdf`,
  `pdfComplet`) : le fichier reçu doit commencer par `%PDF-` et finir par `%%EOF`, sinon une seconde demande ; un
  `X-Pdf-Controle` est dit. Diagnostic : workflow « Contrôle page par page du dernier DIP » (`diag-dip-pages.yml`,
  `tools/diag-dip-pages.php` : chaque fichier joint, le dossier assemblé, réparations — lecture seule, aucun nom).
- **Les fichiers des annexes DANS le dossier** (client, 1er nov. 2026 : « dans les annexes,
  vraiment montrer les annexes en PDF, de la langue du candidat ») :
  · Générer : l'onglet d'une annexe qui porte des fichiers (certificats de marque, état du
  marché, bilans, annexes du contrat) montre LE fichier (iframe `urlPiece('tf:…')`), une
  puce par fichier, « Page de l'annexe », « ↗ Ouvrir dans un onglet » — dans la langue du
  document (`piecesDeLangue`, `api.ts` = la règle de `tr_annexes_langue` : toutes langues +
  la sienne, sinon la française, dite en ambre) ; sans fichier : « ⚠ Aucun fichier
  déposé… » en rouge avec le remède. La colonne de l'annexe compte les fichiers de SA langue.
  · Le PDF du dossier (`GET /documents/pdf?ids=…`, d'office pour plusieurs documents ;
  `&pieces=1` pour un seul — `telechargerPdf` / `urlPdf` le passent) : `docpdf_dossier`
  (`lib/docpdf.php`) met après chaque document les fichiers de son modèle dans SA langue
  (`template_annex_files($tpl, '', $lang)`) et l'étude de marché d'un modèle qui la joint ;
  une image devient une page, un PDF est inséré tel quel. Rendu par morceaux (entre deux
  fichiers PDF), 2 passages pour que « n / N » compte tout le fichier (wkhtmltopdf :
  `docpdf_pied_html($paraphe, $decalage, $total)`), assemblage par `docpdf_unir` (pdfunite,
  sinon qpdf, sinon gs ; `CRM_PDFUNITE` en essai). Un fichier illisible (`docpdf_pdf_lisible`,
  pdfinfo) ou un assemblage impossible : le dossier part SANS ce fichier, dit dans l'en-tête
  `X-Pieces-Manquantes` et au journal. Les e-mails ne changent pas (le PDF de chaque
  document + les fichiers en pièces jointes à part).
- **« Annexe n° N » sur chaque fichier joint** (client, 1er nov. 2026 : « mettre sur les PDF la
  mention annexe n° xx ») : une étiquette (cadre blanc, filet et texte bordeaux) en haut à droite de
  CHAQUE page des fichiers d'annexe — `annexe_libelle($tpl, $nom, $lang)` (`index.php`) : fichier d'une
  annexe du DIP → « DIP · Annexe n° N » (NL « DIP · Bijlage nr. N ») ; fichier du contrat
  (`dip-annexe-7`, nommé « Annexe N — … » par le registre légal) → « Contrat de franchise · Annexe n°
  N » ; étude de marché d'un modèle (`etude_libelle`) : la pré-étude = « DIP · Annexe n° 4 », la
  certifiée = « Contrat de franchise · Annexe n° 14 » (l'annexe 14, voir « Version 24 » ;
  `LEGAL_ETUDE_CERT`, `legal_etude_cert_no`, `GET /legal/etude-cert`). Registre légal : les listes
  « Annexe du contrat » disent « · territoire concédé » (1) et « · étude certifiée » (14). `annexe_marquer` pose l'étiquette
  (`docpdf_tampon`, `lib/docpdf.php`) et le préfixe du nom (« Annexe 4 — Pré-étude de marché —
  Tubize.pdf ») ; appelé par `template_annex_files`, `etude_par_opp` et `piece_par_cle` (`tf:`,
  `etude:`, `?lang=nl`) : e-mails, aperçus, Générer et le PDF du dossier portent la même mention (une
  image jointe au dossier : l'étiquette au-dessus, `docpdf_page_image`). Méthode : **qpdf** (`--overlay`
  d'une page d'étiquette écrite à la main, `docpdf_pdf_simple`, à la taille AFFICHÉE de chaque page —
  le fichier reste du texte), sinon **pdftoppm** (pages en JPEG 150 ppp + étiquette, PDF écrit à la
  main), sinon le fichier part tel quel (journal) ; résultat gardé dans le dossier temporaire
  (`crm-tampon-<empreinte>.pdf`) ; `CRM_TAMPON=qpdf|raster|aucun` pour les essais. Le diagnostic PDF
  dit la méthode du serveur.
- **Annexe 4 = la pré-étude du Scouting** (client, 1er nov. 2026 : « ANNEXE 4 : état du marché local…
  c'est la pré-étude (scouting PDF) ») : Générer, onglet « Annexe 4 » → la pré-étude de l'emplacement
  RATTACHÉ (`opp_id`, la règle du serveur ; lue dans `oppCand`) en iframe (« 📄 Pré-étude de marché
  (Scouting) — <lieu> », « Page de l'annexe », « ↗ Ouvrir dans un onglet ») ; sans pré-étude : en rouge
  « Emplacements → Éditer → « 🔎 Estimer (Scouting) » → « Créer la pré-étude (PDF) » » + « Ouvrir
  l'emplacement → ». Même chose pour toute annexe qui emporte une étude.
- Diagnostic des données → `tools/diag-pdf.php` (moteurs du serveur, pdfunite, page de
  test) et `tools/diag-docpdf.php` : la lib du DÉPÔT + un DIP d'exemple
  (`tools/fixtures/docpdf-exemple.json`, données FICTIVES « Claire Test ») rendus
  par le moteur de production — pages, paraphe et n° par page, mots hors feuille,
  vignettes PNG (lignes « PNG … » en base64). Rien n'est écrit. On valide un
  changement de `docpdf_papier` AVANT de le mettre en ligne en poussant la
  branche et en lançant ce diagnostic dessus.

## DocuSign à la main : DIP signé, scan de remise, contrat signé (31 oct. 2026)

- Client : « l'envoi par DocuSign ne se fait pas par API ; une fois signé par
  DocuSign j'upload le fichier, renommé automatiquement « xxxx numéro DIP -
  DocuSign.pdf » ; rajouter aussi le scan de la confirmation de remise du DIP ».
- `LEGAL_PIECES` (`lib/legal.php`) : `dip-docusign` « DIP signé (DocuSign) » (PDF),
  `dip-remise` « Confirmation de remise du DIP (scan) » (PDF, JPG, PNG),
  `contrat-docusign` « Contrat signé (DocuSign) » (PDF). `POST /legal/piece` —
  PAR MORCEAUX de 1,5 Mo (`deposerPieceLegale`, comme les Fichiers : la limite
  d'envoi de PHP en production est basse), type reconnu au CONTENU, rangé dans
  les documents du candidat à son étape (DIP / Signature), nommé « <candidat>
  <n° du DIP> - DocuSign » / « - Confirmation de remise » / « - Contrat -
  DocuSign » (n° = `dip_numero` retenu, sinon « DIP »), statut « signé »,
  colonne `crm_documents.piece` (`legal_schema_v` = 3). Une pièce signée n'est
  JAMAIS jointe à un e-mail d'étape (`piece IS NULL`).
- `legal_suivi` rend `pieces` (la dernière de chaque sorte : id, date, nom,
  fichier) et compte le DIP / contrat signé déposé dans `docusign` (les écrans
  qui lisaient les envois DocuSign par API le voient sans changement).
- Assistant franchisé, étape 2 « Remise et DocuSign » : « PDF du DIP pour
  DocuSign » (« ⬇ Télécharger le PDF » = le dossier DIP + annexes en un fichier,
  « <candidat> <n° DIP> - DIP.pdf ») · « DIP signé (DocuSign) » · « Confirmation
  de remise (scan) » — chaque carte : ✓ nom (ouvrable) · date, « ⬆ Déposer le
  fichier » / « ↻ Remplacer ». Étape 5 : « Contrat signé (DocuSign) » (le PDF du
  contrat se télécharge à l'étape 4). Frise : « Confirmation de remise (scan) » et
  « DIP signé (DocuSign) » (ambre « avant le … » trois jours après la remise),
  « Contrat signé (DocuSign) ». Franchisés : « Déposer le DIP signé (DocuSign) ».
- Une de ces deux pièces du DIP déposée = le DIP ne se régénère plus (voir « DIP
  remis = verrouillé »).

## Registre légal bilingue : FR et NL selon la langue du candidat (31 oct. 2026)

- Client : « tous les Registre légal documents doivent être bilingues, un en FR et un en
  NL, selon la langue du candidat ». Deux volets :
- **Les modèles** (DIP et ses 14 annexes, contrat de franchise, contrat d'associé,
  convention de prêt, pacte d'actionnaires, avenant) : chaque modèle porte sa version
  néerlandaise, `crm_doc_templates.body_nl` / `name_nl` (auto-migration
  `ensure_doc_templates_v2`), même squelette HTML, mêmes `{{ variables }}`, mêmes blocs
  `data-si` (valeurs de condition en FRANÇAIS : clés techniques). Valeurs par défaut NL :
  `crm_doc_variables.default_value_nl` (`defaultValueNl`). Textes : `lib/dip_nl_2026_10.php`
  (GÉNÉRÉ depuis `dip_2026_10.php`, contrôlé balise par balise et variable par variable),
  posés par `crm_dip_maj` (lib v19, `dip_nl_poser` / `dip_nl_defauts`) là où la NL est vide
  ou encore une version connue (`DIP_ANCIENS_NL`, `DIP_ANCIENS_NOMS_NL`) ; le français
  n'est pas touché. **Traduction juridique produite par IA : À FAIRE RELIRE par un
  juriste néerlandophone** avant la première remise (glossaire : Franchisegever ·
  Franchisenemer · Kandidaat · Uithangbord (Enseigne) · Einddatum (Terme) · Kennisgeving
  · instapvergoeding · Verkooppunt · Knowhow · bv ASIMA ; pied « Paraaf van de
  partijen: »). Aucun tiret long dans le texte NL.
  · **Générer** (`GenererDossier`) : la langue de la fiche choisit la version (nl → NL ;
  fr et en → FR), bascule FR | NL dans l'en-tête. Règles (`docmerge.ts`) : `corpsModele`
  (corps et langue RÉELLE — FR si la NL manque), `nomModele`, `rendreDoc` (conditions
  évaluées sur les valeurs brutes, texte fusionné avec `valeursAffichees` : civilité →
  Mevrouw / De heer, mode de remise), `applyLayout(…, lang)` (`<html lang="nl">`, en-tête
  et pied de la charte), `todayLang` (date du jour en NL), TF Buddy et budget (annexe 11)
  aux en-têtes NL (dictionnaire `T`, relu), postes du budget lus dans le cache des
  traductions (`poserTraductionsBudget`) ; territoire (`texteTerritoire(…, 'nl')`), carte
  (`carteZoneHtml` `lang`), page de présentation (`presentationHtml(…, lang)`),
  co-candidat (`paraphe2` : « De tweede Kandidaat »), mois NL lus par `dateFr` (délai de
  31 jours). Le document part avec `crm_documents.lang` et son nom NL (« DIP —
  Precontractueel informatiedocument — … », « Addendum nr. N — … ») ; son PDF est rendu
  depuis le HTML NL. Avertissements en ambre : documents sans version NL, valeurs restées
  en français (« réseau · FR », cliquables vers les Conditions du contrat).
  · **Conditions du contrat** : bascule FR | NL ; la valeur NL d'une condition vit sous la
  clé `<clé>.nl` (`crm_doc_termes`, réseau ET lieu) ; à la génération NL : lieu NL > lieu
  FR (dit) > réseau NL > réseau FR (dit) > défaut NL > défaut FR (dit).
  · **« ✨ Traduire les N »** (client, 12 déc. 2026 : « traduis » — le bandeau « ⚠ Écrit en français dans le document
  NL » de Générer) : traduit ces valeurs (`traduireLot`, contexte `documents` : DeepL, sinon l'IA) et range la version
  NL dans les Conditions du contrat (`<clé>.nl`) — celles du LIEU pour une condition adaptée (« lieu · FR »), sinon
  celles du réseau ; à relire là-bas. Ne sont plus signalées : une valeur sans mot (« 7,5 », « 5% ») et le choix
  d'un bloc conditionnel jamais écrit dans le texte (`marque_depart` « oui / non »).
  · Génération à l'étape (`genStageDoc`, `autoGenStageDocs`) et Documents → Générer : la
  même règle (langue de la fiche). Paramètres → Documents : onglet FR | NL de l'éditeur
  (« Partir du texte français », ⚠ variables différentes), « Nom en néerlandais », défaut
  NL par variable, aperçu FR | NL ; la liste dit « FR + NL ». Registre légal → DIP et
  contrat : « 🖨 NL » (ou « ⚠ pas de NL ») et aperçu FR | NL.
- **Les documents de la marque** (`crm_legal_docs`, `legal_schema_v` = 4) : un fichier FR
  et, s'il existe, un fichier NL (`nom_nl`, `fichier_nl_nom`, `mime_nl`, `taille_nl`,
  `data_nl`) — colonne FIXE « Version NL » de 96 px (✓ NL ouvrable · ⬆ nouvelle version
  · ✕ retirer, ou « ⬆ NL »), « Nom en néerlandais » dans la fiche du document.
  `POST|GET|DELETE /legal/docs/{id}/fichier?lang=nl`. « Joindre » (annexe du DIP / du
  contrat) pose DEUX pièces sur le modèle : `crm_template_files.lang` 'fr' et 'nl'
  (`template_file_nl_id`, `contrat_tf_nl_id`, `legal_poser_piece`, « Bijlage N : … ») ;
  sans NL, une seule pièce, toutes langues. Les envois (`template_annex_files($tpl, '',
  $lang)` dans `stage_document_attachments` et `single_document_attachment`) suivent
  `tr_annexes_langue` : la pièce de SA langue, la française à défaut (`repli`, dit dans
  l'aperçu). Une pièce de modèle peut aussi être réservée à une langue à la main
  (`PUT /template-files/{id}` `{lang}`). L'e-mail d'étape ne joint qu'une version par
  modèle (la dernière générée, FR ou NL).

## TF Buddy — référentiel de formation (Guide des formations et compétences ; annexe 9 du DIP jusqu’à la v30)

- Client, oct. 2026 : « connecte TF Buddy, toutes les données de connexion
  sont dans le BO consultant ». TF Buddy (Franchise Buddy,
  https://atelierby.tfbuddy.com/api/v1) : le CRM se connecte avec le COMPTE
  CONSULTANT de l'ERP — `tfbuddy_*` d'`erp_cles` (7 nov. 2026 ; avant : réglage `panelApi` de `ceo_app_setting`, même
  base, `{base, phone, password}`), LU, jamais écrit ni renvoyé au navigateur ;
  à défaut `PANEL_API_*`. Même connexion que le BO (`PanelApi`,
  `POST /consultant/auth/login`, jeton JWT).
- Lecture seule (`tfb_lire`, `tfb_referentiel`, `app/crm/api/index.php`) :
  `GET /competencies` (107 en production : catégorie, sous-catégorie, nom,
  description, méthode de vérification ; doublons exacts retirés, « : » final
  retiré) et `GET /operational-framework/trainings` (30 évaluations
  « [FO-01] … » → code + nom). Ce compte ne lit PAS les cours ni les parcours
  de carrière (HTTP 500). Gardé 6 h (`tfb_referentiel`) ; TF Buddy muet = la
  dernière lecture + `erreur`/`perime`. Route `GET /tfbuddy[?force=1]`.
- Documents : `<section data-tfbuddy="competences">…liste du modèle…</section>`
  est remplacé à la génération (`expandTfbuddy`, appelé par
  `expandDocCharts`) par le référentiel : une table par catégorie (une
  catégorie « 1 », « 2 » prend le nom de sa sous-catégorie) — Domaine ·
  Compétence · Description (+ vérification) ; sans lecture, la liste du modèle
  reste (C001-C060). `data-tfbuddy="formations"` = « 4. Évaluations de
  validation » (Code · Évaluation · Domaine · Description), rien sans
  lecture. Chargé par `tfbuddy.ts` (`chargerTfbuddy`, `useTfbuddy`) dans
  Générer, Documents, l'aperçu des Paramètres et la génération depuis la
  fiche. Générer dit l'état dans la colonne de l'annexe (« 🔗 TF Buddy · 107 »
  / « ⚠ liste du modèle »).
- Paramètres → Intégrations → « 🎓 TF Buddy — référentiel de formation » :
  l'état (compétences, évaluations, lu le …) et « ↻ Relire TF Buddy ». Rien à
  saisir. Diagnostic des données → `tools/diag-tfbuddy.php` (d'où viennent
  les identifiants, sans les afficher ; ce que le compte lit).

## Dossier d'implantation (bouton « Enregistrer en PDF »)

- Un bouton **« Dossier complet »** sur l'écran Implantations ouvre le document
  en A4 (`DossierImpl.tsx`, surcouche en portail) : six pages — couverture et
  « le dossier en un œil », Implantation, Investissement, Exploitation,
  Référentiel, Catalogue des postes.
- **Rien ne s'y saisit.** Les sections, les libellés d'options et les formules
  vivent dans `implref.ts`, importé par l'écran ET par le document : un champ
  ajouté à l'écran apparaît d'office dans le dossier, et le papier ne peut pas
  contredire le CRM. Les six chiffres de la couverture viennent de l'objet `c`
  calculé par l'écran.
- Une valeur absente s'écrit **« non renseigné »** en gris, jamais un zéro : un
  dossier incomplet doit se voir, surtout chez un banquier.
- Le PDF est produit par la **boîte d'impression du navigateur** (destination
  « Enregistrer au format PDF ») : le texte reste du texte — sélectionnable,
  cherchable, net — là où une conversion en image donnerait une page floue et
  lourde. Aucune librairie PDF.
- **Géométrie identique à l'écran et au papier** : page de 210 × 297 mm avec
  16 mm de padding, soit 178 × 265 mm utiles des deux côtés (`styles.css`). Sans
  cette égalité, une page qui tient à l'aperçu déborde à l'impression. Seul le
  catalogue (`.dos-page--flow`) grandit : sa longueur dépend des données.
- **`@page { margin: 0 }` le temps de l'aperçu** (style injecté par
  `DossierImpl`, retiré à la fermeture) : sans bande de marge, le navigateur
  n'imprime plus l'adresse, la date, le titre et le n° de page (demande client).
  La marge vit dans le padding de la page. `@page` ne se scope pas à une classe,
  d'où l'injection : les fiches candidat (`.crm-print`) gardent leurs 16 mm.
- `body.dos-open` éteint à l'impression `#root` (donc l'application ET les blocs
  `.crm-print` des autres écrans) — sinon un dossier candidat ouvert ailleurs
  s'imprimerait avec.
- **Langue du dossier : FR · NL · EN, au choix au moment d'imprimer**
  (sélecteur dans la barre de l'aperçu ; la barre elle-même reste en français,
  c'est l'écran du consultant). Deux sources de texte, deux traitements :
  · textes FIXES du document (titres, paragraphes, libellés et unités de
  `SECTIONS`, options `OPT`, sources) → dictionnaire relu
  `dossierLangue.ts` (clé = le texte français), jamais d'IA ; une clé absente
  est comptée dans la barre (« N textes fixes sans traduction ») ;
  · textes SAISIS dans le CRM (postes, lignes du catalogue, rubriques et
  postes du P&L, `gestion`, corps de métier, légendes de photos) →
  `traduireLot` → `POST /translate/lot` → `tr_ai_lot` (UN appel IA par lot de
  40, contexte « dossier » fixé côté serveur), même cache `crm_translations`.
  Le dictionnaire l'emporte quand il connaît le texte. « 🌐 Relire les
  traductions » ouvre `TraductionsModele` sur ces libellés ; une correction est
  « relue » et sert à tous les dossiers. Ce qui n'a pas pu être traduit est
  DIT dans la barre et le bouton PDF attend la fin de la traduction.
  Ne se traduisent pas : noms propres (projet, adresse, entreprises, modèles,
  n° de devis) et les annexes, reproduites telles quelles.
- **Choisie AVANT d'ouvrir** (client, oct. 2026 : « une version néerlandophone
  des dossiers, à générer dans Emplacements ») : « Dossiers en FR · NL · EN »
  (`ChoixLangueDossier` + `useLangueDossier`, `DossierImpl.tsx`) au-dessus de la
  liste de « Gérer les emplacements » et à côté des boutons d'Implantations ;
  les boutons 🖨 de chaque ligne ouvrent l'aperçu dans cette langue
  (`langInitiale`). Préférence du poste (`localStorage`
  `atelierby.crm.dossierLang`), changer de langue dans la barre de l'aperçu la
  met à jour (`onLang`).
- **Textes saisis traduits sans l'IA** : crédit Anthropic épuisé, le dossier
  « NL » sortait avec ses postes en français. `crm_dossier_trad_2026_10()`
  (drapeau `dossier_trad_2026_10`, liste `DOSSIER_TRAD_2026_10`) a posé une
  fois NL + EN des 82 textes relevés en production (postes, catalogue, corps de
  métier, compte de résultat, légende de photo) et du référentiel de départ —
  origine « ia » (à relire), jamais par-dessus une traduction existante. Un
  libellé ajouté ou renommé ensuite repasse par l'IA. Relevé : workflow
  « Diagnostic des données » → `tools/diag-dossier-textes.php` (lecture seule,
  une ligne `TXT` par texte avec ses traductions).
- Montants, % et dates suivent la langue (`outils()` dans `DossierImpl`) :
  « 1 234 € » · « € 1.234 » · « €1,234 ». Les renvois du texte (« voir page
  6 ») sont calculés depuis `pg`, comme le sommaire.

## Affiner un dossier d'implantation avec les vraies données du projet

- Le référentiel réseau reste **la base** ; il n'est jamais modifié par un
  projet. Mais un devis ou une facture peut le remplacer **ligne à ligne** :
  table `crm_loc_overrides` (implantation, clé, valeur, unité, source, note),
  clés `poste:<code>` (en €) et `exploit:<k>` (en € / an ou en % du CA).
- **Tout se recalcule sur l'affiné** (décision client, sept. 2026) : budget,
  provision, apport exigé, endettement, compte d'exploitation, et le scénario
  **publié** vers l'espace candidat (`crm_loc_simuler` applique les surcharges).
  Case vide = référentiel ; le référentiel reste affiché à côté, en gris.
- **Un seul calcul** : `calculerDossier()` dans `implref.ts`, lu par l'écran
  Implantations et par le dossier PDF. Deux implémentations finiraient par
  diverger, et c'est le papier qui partirait chez le banquier avec le mauvais
  chiffre. L'écran ne recalcule rien lui-même.
- Enregistrement : les surcharges partent **avec** la fiche, sur le même bouton
  « Enregistrer » (`PUT /implantations/{id}/overrides` remplace l'ensemble ;
  clé absente = retour au référentiel). Un « Enregistrer » qui ne sauverait que
  la moitié de l'écran serait un piège.
- Les clés sont filtrées côté serveur (`^(poste|exploit):[A-Za-z0-9_]+$`) :
  une clé inconnue est ignorée, jamais stockée.

## Compte de résultat réseau (structure P&L paramétrable)

- Les neuf % fixes de « Structure de coûts » sont remplacés par une **structure
  libre** réglée dans Implantations → Référentiel (`PnlEditor.tsx`) :
  rubriques → postes (libellé, description, gestion en texte libre, PCMN,
  % du CA) et **sous-totaux par formule** « a − b » (a = CA ou un sous-total
  précédent, b = une rubrique précédente ou toutes). EBITDA et résultat avant
  impôt restent fixes en bas : ils ne sont pas des items.
- Stockage : **JSON dans `crm_settings.impl_pnl`** — une structure se lit et
  s'enregistre d'un bloc (`PUT /implantations-pnl`, nettoyée par
  `crm_loc_pnl_clean` : clés `[a-z0-9_]` uniques, formules qui ne visent que ce
  qui précède). Sans réglage, `crm_loc_pnl_default()` = le budget de référence
  du client (sept. 2026). Les anciennes colonnes `crm_loc_ref_*_pct` restent
  en base mais ne sont plus lues.
- **La clé d'un poste ne change jamais** après création : c'est elle qui
  rattache les réels des dossiers (`exploit:<key>`). Renommer un poste ne perd
  aucun devis ; retirer un poste rend ses réels invisibles (dit à la
  confirmation). Les clés historiques (`food_cost_pct`, `energie_pct`…) sont
  reprises dans le défaut pour que les surcharges existantes suivent.
- Le poste `special: 'loyer'` se lit du **bail du dossier** (loyer + charges
  par mois) ; son % réseau n'est qu'une estimation tant que le bail n'est pas
  renseigné — et l'écran comme le PDF le disent.
- `calculerDossier()` produit `pnl` (rubriques avec totaux, sous-totaux) et
  garde `exploit` à plat ; l'onglet Exploitation, le PDF (pages 4 et 5) et le
  simulateur lisent la même structure. Le « CA de lecture » de l'éditeur ne
  sert qu'à lire les € en face des % ; chaque dossier applique les % à son plan.
- **Le Pilotage le lit et s'y aligne** (client, 7 nov. 2026 : « le CRM fait foi ; dans le Cockpit, c'est pour voir si
  le franchisé est dans les clous ») : route d'intégration `GET /v1/integration/recrutement/compte-resultat` (jeton de
  service `X-Service-Token`, avant l'authentification, lecture seule) → `{pnl, enregistre, lu, modifier}` (`pnl` =
  `crm_loc_pnl()`, `modifier` = l'adresse de ce référentiel). Budget › Paramètres › Répartition des charges du Cockpit
  en reprend rubriques, postes (par leur CLÉ), libellés et % réseau, verrouillés là-bas, et ne garde que son « % validé »
  réseau. Changer une clé ou retirer un poste ici se voit donc aussi au Cockpit.
- **« Disponible pour rémunartion » corrigé** (client, 7 nov. 2026 : « corrige les fautes ») : reprise UNE fois
  `crm_loc_pnl_faute_2026_11()` (dans `ensure_crm_loc_schema`, après `crm_loc_architecte_2026_11`, drapeau
  `impl_pnl_faute_2026_11`, ancienne structure dans `impl_pnl_avant_faute_2026_11`) : « rémunération » dans tout
  libellé du réglage enregistré ; clés inchangées.

## Informer tout un emplacement (e-mail et SMS groupés)

- Point d'entrée : **Parcours → badge du lieu → « ✉ Écrire à ces N »**, qui
  écrit à la liste affichée (périmètre, filtre *Lieu* par clé `lieuDe` —
  jamais le libellé —, recherche). La Carte des emplacements y mène (« Voir
  dans le Parcours »). L'ancien bouton de la tuile / du tableau a disparu avec
  eux.
- **Un seul composeur, deux canaux** (`EcrireGroupe.tsx`), utilisé par les deux
  écrans : écrire la même annonce dans deux modales différentes, c'est se
  garantir que les deux versions divergeront.
- **Destinataires à cocher** (client, oct. 2026 : « cocher ou décocher des
  candidats pour le mail groupé, cochés par défaut ») : bloc « Destinataires »
  sous les onglets E-mail / SMS — une ligne par fiche, colonnes FIXES (case ·
  nom · e-mail ou mobile selon le canal · langue · état « arrêté » /
  « sans e-mail » / « sans mobile »), « N cochés sur M », « Tout cocher /
  Tout décocher » (sur la liste affichée), recherche au-delà de 8 fiches.
  Tout est coché d'office SAUF les dossiers arrêtés (décision client
  d'avant : ils sont dans la liste, décochés — l'ancienne case « Inclure les
  N dossiers arrêtés » est absorbée). Les mêmes cases valent pour les deux
  canaux ; titre, compteurs et « Envoyer à N » ne comptent que les cochés
  (clé `cleDest` : e-mail, sinon nom).
- **Personne n'est écarté en silence** : les candidats sans e-mail (ou sans
  mobile) sont comptés ET nommés dans le bandeau. Une diffusion qui oublie
  discrètement un tiers de la liste est pire qu'une qui échoue franchement.
- **Le SMS annonce son coût avant l'envoi.** `coutSms()` détecte le hors-ASCII :
  un seul accent fait passer la limite de 160 à 70 caractères (GSM-7 → UCS-2) et
  double souvent la facture. L'euro est l'exception, il vit dans la table
  d'extension GSM.
- **Modèles** : table `crm_msg_templates`, routes `/msg-templates`
  (GET/POST/DELETE). Un modèle appartient à **un** canal — un texte d'e-mail ne
  fait pas un bon SMS. Le même nom sur le même canal **remplace** le modèle au
  lieu d'en créer un second indiscernable. Modèles communs à l'équipe.
- Diffusion SMS : `POST /sms-broadcast` reçoit des **noms** de candidats, jamais
  des numéros — le numéro se lit sur la fiche, et chaque envoi retourne dans le
  fil du candidat. Même plafond que la lettre : 300 par lot.
- `body()` (corps JSON de la requête) **n'existait pas** alors que `/newsletter`
  l'appelait : l'envoi groupé répondait 500 depuis sa mise en service. Défini
  une fois pour toutes près de `out()`.

## Pièces jointes du dossier d'implantation (devis PDF, annexes imprimées)

- Sur l'onglet Investissement, un poste au réel affiche une sous-ligne **n° de
  devis · fournisseur · PDF**. Le fournisseur est un champ libre avec
  `<datalist>` : la liste propose ceux du référentiel réseau, ceux nommés sur
  le dossier et ceux déjà tapés sur d'autres postes — elle apprend au fil des
  devis, sans table à administrer.
- N° de devis et fournisseur vivent **sur la surcharge**
  (`crm_loc_overrides.crm_loc_ovr_devis_no / _fournisseur`) : ils partent avec
  « Enregistrer ». Le PDF, lui, vit dans **`crm_loc_files`** et part au serveur
  **dès le choix du fichier** — un fichier de 8 Mo qui attendrait dans le
  navigateur se perdrait au premier rechargement. Une pièce se joint aussi sans
  poste (bail, plan) via « Joindre une autre pièce ».
- Fichiers sous `/crm/uploads/implantations/<dossier>/` (hors dépôt, comme les
  études de marché), routes `POST /implantations/{id}/files` et
  `DELETE …/files/{fid}`. **PDF seulement, vérifié sur le contenu** (`%PDF-`) et
  pas seulement sur l'extension ; 15 Mo max.
- **« Enregistrer en PDF » sort le dossier ET ses annexes en un seul fichier** :
  page 7 = sommaire des annexes (poste, fournisseur, référence, pages), puis
  chaque page de chaque PDF. Ces pages-là sont **rasterisées** par pdf.js
  (`annexes.ts`, ~150 dpi, chargé à la demande) — le navigateur ne sait pas
  imprimer un PDF embarqué et une fusion côté serveur exigerait une librairie
  PDF entière. Prix assumé : le texte des devis n'est plus sélectionnable dans
  le PDF final ; le dossier lui-même (pages 1-7) reste du vrai texte.
- **Les études de marché de l'emplacement** (`crm_cd_opportunities.market_pre_file`
  / `market_full_file`, onglet Emplacements) ouvrent les annexes du dossier
  complet — pré-étude puis étude, avant les devis. Renvoyées par GET
  `/implantations/{id}` en `oppMarket`, injectées comme pièces virtuelles
  (`id` négatif, `key = 'etude'`) : rien n'est copié dans `crm_loc_files`,
  l'emplacement reste la seule source. Absentes de la synthèse 1 page.
- Le bouton reste grisé tant que toutes les pages d'annexes ne sont pas
  rendues, et la barre affiche l'avancement : imprimer trop tôt donnerait un
  dossier sans ses pièces, sans que rien ne le dise.

## Photos de l'emplacement et dossier « 1 page »

- **Photos** : jusqu'à six, JPEG/PNG/WebP reconnus à la signature (8 Mo), même
  table et même route que les annexes (`crm_loc_files`, `key = 'photo'`),
  légende = le nom de la pièce (`PUT /implantations/{id}/files/{fid}`). Carte
  « Photos pour le dossier » en tête de l'onglet Implantation. Dans le dossier
  complet elles font une page à part après Implantation ; **les numéros de
  pages sont calculés** (`pg` dans `DossierImpl.tsx`), jamais écrits en dur,
  sinon le sommaire ment dès qu'une page s'intercale. Une photo de boutique
  est presque toujours en paysage : 1-2 photos en pleine largeur, 3-6 sur deux
  colonnes. Les photos ne sont **pas** des annexes (pas rasterisées par pdf.js).
- **Dossier 1 page** (`mode="synthese"`) : la couverture seule, avec à la place
  du sommaire les deux tableaux qu'un banquier lit en premier — plan de
  financement et compte de résultat — et jusqu'à trois photos. Mêmes chiffres
  que le complet (même objet `c`), sans annexes, sans la note « comment lire ».
  Mesuré : 1123 px, exactement une feuille — toute ligne ajoutée à la
  couverture doit être re-mesurée.
- **Couverture du dossier complet** (page 1, `nue` : ni en-tête ni pied) : logo,
  la **photo de présentation de l'emplacement** (`crm_cd_opportunities.photo`,
  renvoyée par GET `/implantations/{id}` en `oppPhoto`, sinon la première photo
  du dossier, sinon cadre vide) dans un grand cadre, nom du projet, adresse,
  date d'édition et statut. Style « éditorial » **choisi par le client** parmi
  trois propositions (plein cadre, éditorial, bandeau) — ne pas ressortir les
  deux autres. Elle décale toutes les pages du complet d'une unité (`cov`) ;
  la synthèse 1 page n'en a pas.
- **Deux entrées** : les boutons « Dossier complet » / « Dossier 1 page » /
  « Dossier type » sur l'écran Implantations, et « 🖨 Dossier complet » /
  « 🖨 1 page » / « 🖨 Type » sur chaque ligne d'Emplacements (colonne de
  largeur fixe, présente même sans dossier, pour que le badge de statut reste
  aligné). Emplacements charge le dossier complet à la demande
  (`getImplantation`) et ouvre le même composant.

## Zone ou emplacement, assistant du dossier d'implantation (5 nov. 2026)

- Client : « déplacer ce formulaire dans Emplacement, avec un wizard horizontal déclenché par un bouton dans la liste
  (si toggle Emplacement est coché), car c'est soit une zone, soit un emplacement spécifique (si emplacement, il faut
  faire le dossier complet) » ; « Implantation, c'est le wizard de remplissage d'emplacement ».
- **`crm_cd_opportunities.nature`** (`zone` · `emplacement`, défaut emplacement ; auto-migration dans
  `opp_ensure_market_columns`, qui passe UNE fois en zone les « Province … » et « Région de Bruxelles… » ; les régions
  posées par `crm_opp_regions_poser` naissent zones) ; `nature` dans `opp_row` / `opp_save` (clé absente = conservée).
  Une zone n'a pas de dossier d'implantation (`crm_loc_seed_from_opportunities` l'ignore).
- **Langue du lieu** (client, 5 nov. 2026 : « dans la liste, un petit badge avec la langue de la province ou de
  l'emplacement ») : colonne FIXE de 56 px après le nom, `langueDuLieu` (`Emplacements.tsx`) — code postal 1000-1299
  « FR · NL » (Bruxelles), 1500-3999 / 8000-9999 « NL », 4700-4791 « DE » (germanophone), sinon « FR » ; sans code postal,
  le nom d'une province ; rien si on ne sait pas. Raison au survol. Aussi dans **Localisations** (client : « mettre
  aussi le badge langue dans Localisations ») : colonne FIXE de 46 px de la liste et à côté du nom dans le détail.
  Un seul composant : `BadgeLangue` / `langueDuLieu` (`langueLieu.tsx`) ; sans code postal, le nom de la commune est
  cherché dans la table bpost (`useTableCp`, commune ou localité : « Wavre — Rue du Commerce » → 1300 → FR).
  **Fiche candidat** (client : « mettre aussi le badge langue dans la fiche candidat ») : à droite du badge « 📍 Lieu
  souhaité », la langue du LIEU visé (prop `lieuLangue` de `FicheCandidat` : l'emplacement rattaché `oppDe`, sinon le
  libellé saisi ; rien pour « En attente ») — distincte de la pastille NL / EN de la langue du CANDIDAT, avant le lieu.
  **Liste des candidats** (écran Candidats, `VueCandidats`, client : « mettre aussi le badge langue dans la liste des
  candidats ») : colonne FIXE de 46 px avant le badge d'étape, prop `lieuLangue` = `lieuLangueDe` (`App.tsx`, la même
  règle que la fiche).
- **Gérer les emplacements** : colonne FIXE de 300 px — interrupteur (46 × 27) « Emplacement » / « Zone »
  (`basculerNature`) et, pour un emplacement non archivé, **« Dossier d'implantation › »** (prop `onAssistant`). Les
  boutons 🖨 de la ligne ont rejoint l'assistant.
- **L'assistant** = `Implantations` avec la prop `assistant` ({implId} ou {oppId}), ouvert par App (`implAssistant`,
  portail plein écran, z-index 205, Échap / ✕ demandent confirmation s'il reste des modifications) : étapes en ligne
  (`ETAPES_IMPL`) — une par section de la fiche (`SECTIONS` : Identification, Adresse & zone, Surfaces, Bail, Plan de CA,
  chacune « x/y », ✓ vert quand complète), Photos, Investissement, Exploitation, **Dossier PDF** (complet · 1 page · type,
  langue) ; « ‹ Précédent » · « Suivant › » (enregistre d'abord s'il y a des modifications) · « Terminer ». Mêmes champs,
  même calcul (`calculerDossier`), même « Enregistrer ». Tous les liens vers un dossier y mènent (recherche, Générer →
  CA, Localisations, « Ouvrir l'implantation » d'Éditer l'emplacement).
- **Paramètres → « Référentiel implantation »** (client, même jour : « descendre le Référentiel réseau dans le menu
  Paramètres, divisé en plusieurs onglets » ; `#/parametres/referentiel-implantation`, l'ancien `#/implantations` y
  mène) : `Implantations` sans `assistant`, quatre sous-onglets — Compte de résultat (`PnlEditor`) · Financement
  (conditions de financement et défauts, « Enregistrer ») · Catalogue des postes (colonne « Annexe 8 ») · Prix au m² &
  fournisseurs ; `ReseauTab` prop `partie`. Plus d'entrée dans le menu Développement.
  · **Prix de référence : tout éditable** (client, 5 nov. 2026 : « mettre un champ éditable min et max », « même les noms
  doivent être éditables, avec en plus la possibilité de mettre un fournisseur », « et une liste : forfait, m² ou mètre
  courant ») — `PrixM2Carte` (pleine largeur) : nom, fournisseur (champ + liste des fournisseurs connus : listes des corps
  de métier, autres prix, lignes du catalogue), unité (`crm_loc_refm_unite` m2 · ml · forfait → « €/m² · €/ml · € »),
  min – max ; enregistré en quittant le champ (`PUT /implantations-prix-m2/{ouvrage}` {libelle, fournisseur, unite,
  prixMin, prixNet} ; min > max ou nom vide = 422, dit sur la ligne) ; « ＋ Ajouter une ligne » (`POST`), ✕ (`DELETE`).
  Colonnes `crm_loc_refm_unite`, `_fournisseur`, `_position` ajoutées par `ensure_crm_loc_schema`. Ces prix ne sont toujours PAS lus par l'annexe 8 (c'est le catalogue des postes qui l'est).
  · **Fournisseurs réseau : liste déroulante qui apprend** (client, même jour : « une drop list avec possibilité de
  rajouter des entrées ») — `FournisseursCarte` : par corps de métier « à nommer au dossier » + les entreprises déjà
  proposées (`crm_loc_ref_four_choix` : corps, nom ; rendues en `choix`) + « ＋ Ajouter… » (champ, Entrée = enregistrée et
  gardée dans la liste) ; ✕ retire l'entreprise choisie de la liste (`PUT /implantations-fournisseurs/{corps}`
  {entreprise | ajouter | retirer}). Ces listes nourrissent aussi les fournisseurs proposés d'un dossier (`fournisseursConnus`).

## Dossier type (première présentation au candidat) et projection sur 3 ans

- Annotations client sur un dossier imprimé (oct. 2026) : « dans une première
  présentation, je simplifierai le dossier ; l'étude complète du marché, ils la
  reçoivent dans le DIP et aux étapes suivantes. En revanche, pouvoir se
  projeter sur 3 ans est essentiel. » D'où `mode="type"` de `DossierImpl` —
  **même objet `c`, mêmes chiffres**, troisième forme du même document, jamais
  un second composant.
- Ce qui change : couverture **« L'Atelier By — Franchisé »** (kicker
  « Dossier franchisé »), pas de nom de lieu ni d'adresse — l'implantation qui a
  servi de base n'est dite qu'en petit, en « Hypothèses de calcul » ; **pas** de
  page Implantation, **pas** de Catalogue des postes, **pas** d'annexes (études
  de marché comprises), **pas** de bloc « Fournisseurs imposés » (neuf lignes
  « à nommer au dossier » n'apprennent rien au candidat). Pied de page
  « Dossier type · première présentation ». Les numéros de pages sont calculés
  (`pg`, pages absentes = 0), jamais écrits en dur.
- **Compte d'exploitation sur trois ans** (dans le complet ET le type) : la
  colonne « € / mois » a cédé sa place à Année 1 · 2 · 3, à côté du Plan.
  Montée en charge = la règle de l'étude de marché, `RAMPE_PCT` dans
  `implref.ts` (70 % · 80 % · 90 % du CA plan, le plan dès la 4ᵉ année).
  `calculerDossier` produit `annees[]` par la **même** fonction `structure()`
  que le référentiel et le retenu : les % suivent le CA de l'année ; le loyer
  du bail, les réels saisis en € et la charge financière restent fixes.
- Les quatre annotations sur le **référentiel** (poste « Droits de marque,
  d'entrée » ; P&L « Royalties franchise & assistance » = UNE ligne sur la
  clé `royalties_pct`, plus de `assistance_pct` — à 3,5 % alors, à **4 %**
  depuis le 5 nov. 2026 (voir ci-dessous) ; « Marketing national » ;
  sous-total « Disponible pour le gérant ») sont dans les défauts
  (`crm_loc_seed_ref`, `crm_loc_pnl_default`) ET reprises une fois sur la base
  existante par `crm_loc_ref_renames_2026_10()` (drapeau
  `impl_ref_renames_2026_10`, appelée après `crm_loc_seed_ref`). Un réel
  `exploit:assistance_pct` est reporté sur `exploit:royalties_pct` s'il n'y en
  a pas, sinon retiré et dit dans `error_log`. On ne repasse jamais derrière
  une correction faite ensuite par le client.
- **Redevances du référentiel = celles du contrat** (client, 5 nov. 2026 : « oui
  aligne le référentiel » — le contrat et le DIP v29 disent marque 2 % ·
  assistance 2 % · marketing 2,5 %, le référentiel disait 3,5 % + 1,5 %, et
  l'annexe 11 du DIP, qui le lit, montrait au candidat un autre total que son
  contrat) : défauts `royalties_pct` 4 % et `marketing_pct` 2,5 %
  (`crm_loc_pnl_default`) ; reprise UNE fois du réglage enregistré
  `crm_loc_pnl_redevances_2026_11()` (après `crm_loc_ref_renames_2026_10`,
  drapeau `impl_redevances_2026_11`) — seulement une ligne restée à l'ancien
  défaut (3,5 → 4, 1,5 → 2,5), un % changé par le client est gardé et nommé ;
  ancienne structure dans `impl_pnl_avant_2026_11`, bilan
  `impl_redevances_2026_11_bilan` (diagnostic des données), réels des dossiers
  (`exploit:royalties_pct` / `exploit:marketing_pct`) comptés, jamais touchés.
  Un DIP déjà généré garde son budget. Changer une redevance du contrat =
  changer AUSSI ces deux lignes du référentiel.
- **« Architecte & permis » retiré du référentiel** (client, 5 nov. 2026 : « doublon » — les plans de
  l'Architecte sont compris dans le droit d'entrée depuis le DIP v35, art. 4.3.2) : la ligne du poste
  « Honoraires & études » (3 500 € en production ; 9 800 € dans le catalogue de départ) quitte le
  catalogue — reprise UNE fois `crm_loc_architecte_2026_11()` (après `crm_loc_pnl_redevances_2026_11`,
  drapeau `impl_architecte_2026_11`, ligne retirée gardée dans `impl_architecte_avant_2026_11`, bilan
  `impl_architecte_2026_11_bilan` : dossiers qui portent un réel `poste:honoraires`, non touchés). Le poste
  = la somme de ses lignes (`posteBrut`) : l'investissement de chaque dossier sans réel sur ce poste baisse
  d'autant. Base neuve : la ligne n'est plus semée (brut du poste 15 000 €).
- **Catalogue des postes = le décompte du DIP v53, à la valeur haute** (client, 25 nov. 2026 : « oui, aligne le catalogue
  avec la valeur haute ») : reprise UNE fois `crm_loc_catalogue_v53_2026_11()` (après `crm_loc_pnl_faute_2026_11`, drapeau
  `impl_catalogue_v53_2026_11`, ancien catalogue — postes ET lignes — dans `impl_catalogue_avant_2026_11`, bilan
  `impl_catalogue_v53_2026_11_bilan` : investissement avant / après, postes retirés et dossiers qui y avaient un réel).
  `CRM_LOC_CATALOGUE_V53` : gros œuvre fermé et finitions (une ligne 180 m² × 460 €/m² = 82.800 €) · électricité et
  luminaires 30.000 € · menuiserie et comptoir 40.000 € (code `agencement`) · matériel de production 115.000 € (leasing) ·
  enseigne 5.500 € · droit d'entrée 15.000 € · renforcement du compteur 15.000 € (code NOUVEAU `compteur`, bâtiment) =
  **303.300 €** ; codes gardés (les réels des dossiers suivent). Retirés (`CRM_LOC_RETIRES_V53`) : honoraires, froid, petit
  matériel, formation (comprise dans le droit d'entrée). Restent : les modules (café, producteur). NL / EN des libellés
  fournis (`CRM_LOC_CATALOGUE_V53_TRAD`, « ia »). Changer un montant du décompte = le changer AUSSI ici (Paramètres →
  Référentiel implantation → Catalogue des postes).
  · **Provision pour imprévus à 0 %** (client, même jour : « mets la provision à 0 ») : reprise UNE fois
  `crm_loc_provision_2026_11()` (drapeau `impl_provision_2026_11`, ancienne valeur — 8 — dans `impl_provision_avant_2026_11`) ;
  défaut d'une base neuve 0 ; toujours réglable (Paramètres → Référentiel implantation → Financement).
  À 0 % elle ne s'écrit plus nulle part dans le dossier (client : « masque la provision quand elle est à 0 ») : ni ligne
  de poste (dossier PDF et onglet Investissement), ni « provision incluse », ni condition au Référentiel (`sansProv`,
  `DossierImpl.tsx`) ; elle revient d'elle-même dès qu'un % est posé.
  · **Produits bancaires dans le dossier : « ça doit se tenir partout »** (client, même jour) — deux clés du référentiel en €
  (`crm_loc_ref_ligne_credit_montant` 25.000, `crm_loc_ref_garantie_locative_ref` 10.000 ; colonnes par
  `crm_colonnes_garanties`, valeurs posées UNE fois par `crm_loc_produits_bancaires_2026_11`, drapeau du même nom ; Financement
  les montre à la place de l'ancien « Ligne de crédit opérationnelle % du CA » — `ligne_credit_pct` reste en base, plus lu).
  `calculerDossier` rend `garantie` (celle du bail du dossier, sinon le référentiel), `ligneCredit` et **`global`** = budget +
  garantie + ligne de crédit — SANS apport (l'apport, la charge et l'endettement restent calculés sur le budget). Dossier PDF :
  couverture « Investissement global », plan de financement (complet : garantie, ligne de crédit, investissement global ;
  1 page : produits bancaires, investissement global) ; onglet Investissement : les trois sous les montants. Un dossier de
  180 m² sans réel = 303.300 € + 35.000 € = **338.300 €, la valeur haute du DIP** (chapitre II A.2, annexe 0, annexe 8,
  contrat art. 22). Le scénario publié (`crm_loc_simuler`) garde l'investissement des postes.
  · **Imprimer le dossier depuis l'assistant** : l'assistant (portail hors de `#root`) s'imprimait par-dessus le dossier —
  à l'impression, `body.dos-open > *:not(.dos-wrap)` est masqué (`styles.css`). Relu : dossier 1 page de 180 m² = une
  feuille (Chromium, 1123 px).
- La phrase « complément consenti par le réseau si l'apport ne couvre pas
  l'exigence » sous « Prêt de la marque » est **retirée de tous les dossiers**
  (décision client, oct. 2026) : la ligne et son montant restent, sans
  sous-texte. Ne pas la remettre.

## Effacement RGPD d'un candidat (« 🗑 Effacer ce candidat »)

- Fiche → onglet **Profil**, tout en bas, « Zone sensible », **administrateur
  seulement** (`require_crm_admin`). La page de confidentialité promet
  l'effacement sous 30 jours : c'est ce geste. Modale `EffacerCandidat.tsx`
  (z-index 262, Échap = elle seule) : la **simulation** liste ce qui partira,
  puis on **tape le nom** pour confirmer ; après coup elle affiche ce qui reste
  à faire À LA MAIN (boîte de l'équipe + copie cachée, SMSAPI, DocuSign,
  Espace Prospects Meta, confirmation au demandeur).
- `GET /candidates/erase` = simulation, `POST` = écriture
  (`candidat_effacement()`, même modèle que `/candidates/link-opps`). Personne
  visée : la fiche par e-mail (à défaut par nom) + son compte portail.
  Effacé : fiche, notes, pièces, documents (+ fichiers), messages (au nom ou à
  l'adresse), rappels, rendez-vous (+ événements Google, puis réécriture des
  « ⏰ rappels » du jour), questionnaires (réponses, liens, file de score),
  conversation portail, immersion, suivi automatique, couleur d'agenda, compte
  espace candidat et ses tables, `crm_fl_leads`, et son **countdown**
  (`crm_cdn_*` : points et leurs annexes, appareils connectés, abonnements,
  notifications, journal, le projet — son code PIN ne marche plus ; il
  restait seul dans la liste avant le 31 oct. 2026).
- **Pierres tombales** — sinon un importeur recrée la donnée : `crm_fl_meta_leads`
  passe au statut terminal `efface` (nom/e-mail/téléphone vidés ; le
  rattrapage Meta ne reprend que `recu`/`erreur`) ; les e-mails relevés par
  IMAP (`ext_uid`) sont vidés et masqués mais gardés (la relève de 30 jours
  les réimporterait) ; `crm_cd_agenda_slots.booked_by` vidé, créneau gardé pris.
- **Une transaction** qui verrouille `state_rev` (`FOR UPDATE`) puis l'avance :
  un onglet resté ouvert reçoit 409 au lieu de ressusciter la fiche
  (`write_state` ré-insère une fiche absente). Le client adopte la révision
  rendue, ferme la fiche et la retire de l'état dans le même geste.
- **Blocage** : un candidat retenu pour un emplacement (`assigned_candidate_id`)
  → 409, « Libérer » d'abord. Un **nom partagé** avec une autre fiche n'efface
  rien de ce qui n'est rattaché qu'au nom : c'est dit dans la liste manuelle.
- Journal d'audit **pseudonymisé** (« candidat effacé », détail vidé) + une
  ligne `candidate_erased` sans donnée personnelle.
- **Depuis GitHub, sans écran** (client, 31 oct. 2026 : « effacer tous les tests
  avec <son adresse> ») : workflow **« Effacer un candidat (test) »**
  (`effacer-candidat.yml`, Run workflow : adresse, mode `simulation` / `effacer`)
  → `tools/effacer-candidat.php` par SSH/stdin : les fiches de l'adresse, les
  homonymes qui ne la portent pas (ce qui n'est rattaché qu'au nom reste alors),
  puis **`candidat_effacement()` lui-même** — la MÊME règle que le bouton de la
  fiche (pierre tombale `crm_erased` comprise : un import Meta silencieux ne la
  recrée pas ; une demande directe de la page franchise, si). Le script charge
  `index.php` en bibliothèque : garde `PHP_SAPI === 'cli' && CRM_CLI_LIB=1`
  juste avant le routeur (`return`). `simulation` n'écrit rien.
- Le bouton TEMPORAIRE « 🧪 Effacer le candidat test » (31 oct. 2026) a été **retiré** le 7 nov. 2026 (client :
  « retire le bouton test ») : effacer passe par la fiche → Profil → Zone sensible, ou le workflow ci-dessus.

## Remettre le dossier au DIP (31 oct. 2026)

- Client : « je vais faire des tests ; est-ce que j'ai la possibilité après
  d'effacer le parcours post DIP d'un candidat ? » — fiche → onglet Profil →
  « Zone sensible » → **« ↩ Remettre le dossier au DIP »**, administrateur
  seulement (à côté de « Effacer ce candidat »), visible quand une étape
  s'appelle « DIP ». Fenêtre `RemiseDip.tsx` (z-index 262, Échap = elle seule) :
  deux portées — **« Après le DIP »** (défaut : le DIP, ses annexes, son n° et
  sa date de remise RESTENT) · **« Depuis le DIP »** (ils repartent aussi) ;
  la simulation liste exactement ce qui part, on tape le nom pour confirmer.
  Rien n'est envoyé au candidat.
- Serveur : `candidat_remise_dip()` (`GET /candidates/remise-dip?name=&tout=`
  = simulation, `POST` = écriture, `require_crm_admin`, une transaction) retire
  · les **documents** du candidat (`crm_documents`, fichiers déposés compris) :
  contrat d'associé, convention de prêt, pacte, avenants, tout document classé
  à une étape APRÈS le DIP, et l'annexe 7 générée SEULE (= le contrat ; celle
  générée avec le DIP se reconnaît à un DIP classé dans les dix minutes) ;
  « depuis » : aussi le DIP, ses annexes et ce qui est classé à l'étape DIP ;
  · les **valeurs retenues** (`crm_doc_valeurs`) : « après » = celles qui ne
  servent pas au DIP lui-même (variables du DIP et de ses annexes hors
  annexe 7, `date_signature_dip`, `dip_numero` gardées) ; « depuis » = toutes ;
  · le **countdown** et son PIN (`cdn_projet_supprimer`, `countdown.php`, la
  même suppression que l'écran Countdown) ;
  · les **envois DocuSign notés au fil** (« Signature demandée — … ») des
  documents qui partent (« après » : sauf le DIP) — l'enveloppe chez DocuSign,
  elle, s'annule à la main (dit dans la fenêtre).
  Refus : fiche introuvable (404), deux fiches du même nom (tout se rattache au
  NOM), pas d'étape « DIP », parcours arrêté (« rouvrez-le d'abord ») — 409.
  Audit `candidate_reset_dip` (portée, nombres).
- L'écran ramène ce que porte la fiche, dans l'état (comme `ramenerEtape`) :
  étape → celle qui suit le DIP (« après ») ou le DIP (« depuis ») si le
  dossier est plus loin (`cible`), dates d'étape et **cases cochées** de ces
  étapes retirées (`debutRemise`), note « Dossier remis au DIP » au fil
  (étiquette « Retour d'étape » : d'où, vers où, ce qui est parti, qui).
  Restent : e-mails et SMS déjà partis, rendez-vous, emplacement retenu (dits
  dans la fenêtre).
- **Depuis GitHub** (client, 5 nov. 2026 : « j'y arrive pas, effacer tout ce qui concerne le DIP de … ») :
  workflow **« Effacer le DIP d'un candidat »** (`remise-dip.yml`, Run workflow : une partie du nom, mode
  `simulation` / `effacer`) → `tools/remise-dip.php` par SSH/stdin : la recherche doit désigner UNE fiche ;
  `candidat_remise_dip($nom, true, …)` (portée « Depuis le DIP »), puis ce que l'écran fait ensuite — étape
  ramenée au DIP si le dossier est plus loin, dates d'étape et cases du DIP et après retirées, note « Dossier
  remis au DIP » au fil (auteur « Serveur ») — sous le verrou de `write_state` (state_rev + 1). Les journaux
  ne montrent que le prénom et l'initiale.

## DIP remis = verrouillé · « Recommencer le parcours — tout effacer » (31 oct. 2026)

- Client : « une fois que Remise du DIP et DocuSign est téléchargé on ne peut plus
  régénérer le DIP ; il faut annuler le parcours du candidat et recommencer —
  rajouter annuler le parcours et effacer toutes les données ».
- **Verrou** : dès qu'une pièce `dip-docusign` (DIP signé) ou `dip-remise` (scan de
  la confirmation de remise) est déposée pour un candidat (`dip_verrou($nom)`,
  `index.php` : la première déposée), le DIP et ses annexes ne se régénèrent plus
  — l'annexe 7 générée SEULE (= le contrat) reste libre (`dip_modele_verrouille`).
  Les DEUX pièces verrouillent, c'est voulu (client, 6 nov. 2026, à la question « seul le DIP signé
  DocuSign doit-il bloquer ? » : « oui aussi » — le scan de remise aussi).
  Serveur : `POST /documents` → 409 `dip_verrou` + `message`. Écrans : la fenêtre
  Générer (`verrouDip` / `texteVerrouDip`, `GenererDossier.tsx`, lus dans
  `GET /legal/suivi` → `pieces`) grise le bouton et dit la raison et le remède ;
  l'assistant franchisé, étape 1, idem (« 🔒 DIP remis »). Remède : « Remettre le
  dossier au DIP » (depuis le DIP) ou « Recommencer le parcours » — les deux
  retirent ces pièces (ce sont des documents du candidat).
- **« ⟲ Recommencer le parcours »** (fiche → Profil → Zone sensible, administrateur,
  entre « Remettre au DIP » et « Effacer ») : `RecommencerParcours.tsx` (z-index 262,
  Échap = elle seule), simulation puis le nom tapé pour confirmer. Serveur
  `candidat_recommencer($nom, $appliquer)` (`GET|POST /candidates/recommencer`,
  `require_crm_admin`, candidat par NOM : deux homonymes = refus) : la fiche GARDE
  la personne (nom, e-mail, téléphone, CP, localité, langue, sexe, âge, `opp_id` /
  `zone`, origine, campagne, photo, `nl_choix` / `nl_stop`) ; TOUT le parcours part
  — `crm_notes`, `crm_candidate_docs`, `crm_documents` (+ `crm_doc_pdf`, fichiers
  déposés, pièces signées), `crm_doc_valeurs`, countdown complet (`crm_cdn_*`),
  rappels, rendez-vous (+ Google Agenda, puis `reminders_gcal_sync`), immersion,
  suivi automatique, messages au nom ou à l'adresse (ceux à `ext_uid` — IMAP, SMS
  reçus — sont MASQUÉS et détachés, `hidden = 1`, `prospect = NULL`, gardés contre la
  réimportation), réponses / liens / file de score des questionnaires, conversation,
  comptes `crm_cd_*`, `booked_by` des créneaux. La fiche repart : `stage_idx = 0`,
  ouverte (`closed = 0`, `closure_*` vidés), `waiting = 0`, `lead_status = ''`,
  `formule`, `stage_dates`, `jalons_etat`, `nouveau_retire`, `reactive_*` NULL,
  `person_status = 'contact'`, `stage_changed_at` / `last_activity_at` / `lead_at` =
  maintenant — elle redevient « Nouveau » (premier e-mail à envoyer). Une note
  « Parcours recommencé — tout effacé » (étiquette « Retour d'étape », d'où, ce qui
  est parti, qui) est la seule chose au fil. Restent : demandes reçues
  (`crm_fl_leads`, journal Meta), audit, newsletters ; PAS de pierre tombale
  `crm_erased` (ce n'est pas un effacement RGPD). Blocage 409 : retenu pour un
  emplacement (« Libérer » d'abord). Une transaction sous le verrou `state_rev`
  (FOR UPDATE puis +1) ; l'écran NE reprend PAS la révision rendue : il relit
  TOUT l'état (`getState` → `applyServerState`), relit les rappels et rouvre la
  fiche. Audit `candidate_restart`. Rien n'est envoyé au candidat.

## Période 3 : relecture et adaptation du DIP, DIP adapté (25 nov. 2026)

- Client : « je dois regénérer le DIP complet pour Coralie (Dour), à mettre dans son dossier en période 3 (période de
  relecture et d'adaptation du DIP), mettre les annexes ; standardiser la procédure ». Assistant franchisé → étape 3
  « Délai de 31 jours » → bloc **« Relecture et adaptation du DIP »** (`AssistantContrat.tsx`), en trois temps :
  1. **Complément au DIP (adaptations, signé)** : nouvelle pièce `dip-complement` (`LEGAL_PIECES`, `lib/legal.php` ;
  PDF, rangé à l'étape DIP, nommé « <candidat> <n° DIP> - Complément au DIP - <lieu> ») — le document « avant / après » (à part : pas une annexe du DIP)
  signé par les parties. Il ne verrouille rien (`dip_verrou` ne lit que `dip-docusign` / `dip-remise`) et n'est
  jamais jointe à un e-mail (`piece IS NULL`).
  2. **« ↻ Générer le DIP adapté »** → LA fenêtre Générer en mode **`revision`** (`DemandeGeneration.revision`, prop
  `revision` de `GenererDossier`, `genDossier.revision` d'App) : le DIP et TOUTES ses annexes aux textes d'aujourd'hui
  (la lib en vigueur, conditions, fiche, emplacement), le verrou ne joue pas ; la mention FIXE `mentionRevision` (FR / NL)
  sur la page de garde (avant la mention confidentielle) et sous le titre du DIP : « Version adaptée du <date>, à l'issue
  de la période de relecture : elle intègre les adaptations convenues avec le Candidat (complément au DIP signé par les parties). La
  date de remise du DIP (<date_signature_dip>) et le délai d'un mois de l'article X.27 du CDE restent inchangés. »
  Rien dans les modèles (pas de version de lib) : la mention est posée à la génération. Serveur : `POST /documents`
  `{revision: true}` → `dip_revision_ok` : seulement un DIP REMIS (pièce de remise déposée) dont le contrat signé
  (`contrat-docusign`) n'est pas déposé, sinon 409 `dip_revision` ; audit `dip_revision`. Grisé avec sa raison dans
  l'assistant dans les mêmes cas.
  3. **Le dossier** : `DocumentsGeneres` (codes `dip`) — le DIP remis reste dans la fiche, la version adaptée devient
  la dernière (lecture, « PDF du DIP pour DocuSign », e-mails : seule la dernière version d'un modèle part).
- Comme la mise à jour express, la fenêtre reste ouverte après la génération du DIP adapté et le PDF du dossier se télécharge
  (« <candidat> <n° DIP> - DIP adapté - <lieu> »), avec « ⬇ Télécharger le PDF » et « Fermer » dans le bandeau.
- Frise datée : l'étape 3 dit « relecture du DIP » et montre « Complément au DIP (signé) » et « DIP adapté + N annexes »
  (un DIP généré après la pièce de remise). La date de remise, les 31 jours et la date d'effet ne bougent pas.

## Retenir le candidat final d'un emplacement

- Un emplacement se joue entre plusieurs candidats ; le jour où l'un est
  retenu, **un seul geste** fait tout : bouton « ★ Retenir pour <lieu> » sur
  la fiche (barre du bas, à côté de « Arrêter le parcours »), modale
  `RetenirCandidat.tsx`. Rien ne part avant le clic final.
- **L'emplacement est attribué ET archivé** (`crm_cd_opportunities.assigned_candidate_id`,
  `assigned_at`, `archived = 1`) : plus proposé à personne — ni à l'espace
  candidat, ni à la page franchise. Il reste sur la Carte des emplacements et
  dans « Gérer les emplacements » avec le badge « ★ Attribué à … » ; **« Libérer »** le
  rouvre sans toucher au dossier du candidat. Routes
  `POST /opportunities/{id}/retenir` (refuse un dossier arrêté ou un
  emplacement déjà attribué à un autre) et `/liberer`.
- **Les autres candidats du lieu** sont listés : par défaut dossier arrêté avec
  le motif « Emplacement attribué à un autre candidat » (ajouté à
  `CLOSURE_REASONS`, et toujours proposé même si la liste personnalisée ne
  le contient pas) et prévenus par e-mail ; un clic les passe en « garder
  ouvert » (ils visent peut-être un autre lieu). Les dossiers déjà arrêtés
  sont écartés, les sans-e-mail sont **nommés**, pas oubliés.
- L'arrêt des dossiers passe par le même geste client que « Arrêter le
  parcours » (état + `write_state`), la lettre par `/newsletter` : tout reste
  tracé aux mêmes endroits. Le serveur pose `opp_id` sur le retenu, et le
  client le pose AUSSI dans son état — sinon la sauvegarde suivante renverrait
  `oppId: null` et effacerait le rattachement.
- **Même lieu** = `memeLieu()` dans `App.tsx` : par `opp_id` d'abord, puis
  libellé complet, puis ville seule (les fiches anciennes ne portent que la
  ville). `oppDe` / `lieuDe` (filtre Lieu du Parcours, Carte des
  emplacements) suivent le même ordre.
- Espace candidat : `opportunities($cid)` renvoie l'emplacement attribué
  **au seul candidat retenu** (`retained: true`) — il voit « Votre boutique »
  sans « Changer d'emplacement » ; les autres ne le voient plus.

## « 📁 Fichiers » — le Drive des projets (BP, plans, études, devis, photos)

- Demande client (oct. 2026) : « par projet tous les business plans à date, les
  derniers plans d'implantation, pour envoyer le BP rectifié de Dour, Tubize et
  Anderlues » — puis « pas dans le Google Drive, dans l'application : ça devrait
  ressembler à un drive » ; « pour les plans, rien aux candidats franchisés avant
  leur signature ». Maquette validée (3 écrans). Ne PAS ranger le Google Drive
  du client (fait puis annulé à sa demande, tout remis en place).
- **Un projet = un emplacement** (`crm_cd_opportunities.id` ; `0` = « Réseau » :
  modèles, dossier type — toujours « Équipe seulement »). **Six dossiers FIXES**
  (`PROJ_DOSSIERS`) : Business plans · Plans d'implantation 🔒 · Études de marché
  · Devis & factures · Photos · Autres pièces. Écran `Fichiers.tsx` (vue
  `fichiers`, menu après Localisations, barre de commande « Fichiers ») : arbre
  des projets (actifs et attribués, archivés s'ils ont des fichiers, Réseau),
  tuiles des dossiers, liste en colonnes FIXES (case · icône · nom · « ★ Dernier »
  84 · date 86 · visible 150 · 👁 ⬇), aperçu à droite (PDF en iframe, image ;
  dossier, nom, suppression). Entrées : menu, Localisations → le lieu →
  « 📁 Fichiers » (en-tête et « Le lieu lui-même »).
- **Rien à recopier** : les pièces des implantations (`crm_loc_files` : photo →
  Photos, `poste:`/`exploit:` → Devis, sans clé → Autres) et les études / la
  photo de l'emplacement (`market_pre_file`, `market_full_file`, `photo`) y
  figurent d'office — ce sont les MÊMES fichiers (supprimer ici les supprime
  là-bas, dit à la confirmation). Clés : `pf:<id>` déposé ici (`crm_proj_files`),
  `lf:<id>` pièce d'implantation, `om:<opp>:pre|full|photo` emplacement ; dossier
  et visibilité des deux dernières dans `crm_proj_meta`.
- **Visibilité** (`visible`) — depuis le retrait de l'espace candidat (voir
  « L'espace candidat n'existe plus »), elle ne commande que l'ENVOI par
  e-mail : `equipe` = « Envoi libre » (défaut) · `signature` = « 🔒 Après
  signature » (joint seulement aux candidats qui ont signé) ; `candidats`
  (ancien « Candidats du lieu ») n'est plus proposé et se lit « Envoi libre » ;
  l'envoi ne change plus la visibilité (`proj_marquer_envoye` ne pose que
  `envoye_le`). Avant : `candidats` (les candidats du
  lieu le voient dans leur espace) · `signature` (seulement une fois l'étape
  « Signature » VALIDÉE). **Un plan n'est jamais `candidats`** (défaut
  `signature`) — imposé par le serveur (`proj_visible_effectif`). « A signé » =
  `proj_a_signe` (PHP) / `aSigne` (`data.ts`), la MÊME règle : étape courante
  au-delà de la première étape dont le nom contient « signature » (`stage_idx >
  sig`), ou parcours abouti ; arrêté sans aboutir : non ; pas d'étape
  « Signature » : personne (l'écran le dit en rouge).
- **Règles : `app/crm/api/lib/projets.php`** (une seule copie depuis le lot 2 de l'audit, 7 nov. 2026 : la
  copie de l'espace candidat est partie avec lui).
- **Stockage privé** : les fichiers déposés vivent HORS du site public
  (`/var/www/crm/prive/projets/<opp>/<32 hex>.<ext>`, créé par `deploy.yml` avec
  `sudo -n install … www-data`), à défaut sous `uploads/projets` fermé par
  `.htaccess` (`proj_racine_ecriture`) ; `CRM_PROJETS_DIR` pour un autre chemin.
  **Tout s'ouvre par une route qui vérifie la session** (`GET
  /projets/{opp}/voir?ref=&dl=`, `proj_servir` en flux) — jamais d'adresse
  publique. Types acceptés (liste fermée, `proj_mime`) : PDF, Office, images,
  CSV, TXT, ZIP, DWG/DXF ; signature du contenu vérifiée (`proj_contenu_suspect`).
- **Dépôt PAR MORCEAUX** de 1,5 Mo (`deposerFichierProjet`, `POST
  /projets/{opp}/depot` : `id`, `n`, `total`, `taille`, `nom`, `dossier`,
  `morceau`) : un dossier de plans fait 40-50 Mo, au-delà des limites PHP ;
  200 Mo au plus. Glisser-déposer sur la page ou « ＋ Déposer ».
- Routes CRM : `GET /projets` (comptes par projet, étape « Signature », état du
  stockage), `GET /projets/{opp}`, `PUT /projets/{opp}/fichiers` (`ref`, `nom`,
  `dossier`, `visible`), `DELETE /projets/{opp}/fichiers?ref=`.
- **Envoyer la sélection** : cases cochées → `EcrireGroupe` (LE composeur groupé,
  prop `pieces`) avec les candidats du lieu (`lieuDe`), objet/corps préremplis
  (« Votre business plan — L'Atelier By {ville} »). Bloc « Fichiers du projet » :
  chaque pièce, 👁, et en colonne fixe « ✓ part à tous » / « 🔒 aux N signés » /
  « 🔒 personne n'a signé » ; 18 Mo au plus (au-delà : passer par l'espace
  candidat). `/newsletter` reçoit `pieceKeys` : un plan (ou un fichier
  `signature`) n'est joint QU'AUX destinataires qui ont signé, les autres sont
  nommés (`sansPlans`) ; trace dans le fil (« 📎 … », étiquette « Fichiers du
  projet ») ; après envoi le fichier prend `envoye_le` et, s'il était « Équipe
  seulement », passe à « Candidats du lieu » (un plan : « Après signature »).
- **Business plan rectifié** : dossier « Business plans » → « Business plan à
  jour du CRM » ouvre le dossier d'implantation du lieu (FR · NL · EN, « 1 page »
  ou « Dossier complet ») ; « Enregistrer en PDF », puis glisser le PDF : il
  devient « ★ Dernier » (le plus récent du dossier). Le dossier complet reprend
  TOUTES les annexes de l'implantation : l'écran conseille « 1 page » pour un
  candidat.
- **Espace candidat** : « Documents de votre projet » et `GET /mes-fichiers` sont RETIRÉS avec l'espace
  candidat (lot 2 de l'audit, 7 nov. 2026) ; les fichiers d'un projet partent par e-mail (« Envoyer la sélection »).

## Newsletters (types, calendrier déduit, éditeur glisser-déposer, Cockpit)

- Demande client (oct. 2026) : « un module avec les types de newsletter — un
  signé, merci à tous, il y en aura d'autres · un magasin ouvert, avec la vidéo
  des 6 mois du franchisé · tous les 6 mois « Quoi de neuf chez nos franchisés
  ? » (augmentations de résultat, problèmes et solutions) ». Maquette B retenue,
  puis « plus minimaliste » : trois écrans validés — **Types · Calendrier ·
  Éditeur** (`maquette-newsletter2`). « Tous les chiffres sont accessibles via
  les API du bo_consultant » : jamais un chiffre saisi dans le CRM.
- Menu « Newsletters » (après Messagerie, pastille = éditions **à préparer**),
  vue `newsletters`, barre de commande « Newsletters ». `Newsletters.tsx`
  (onglets) + `NewsletterEditeur.tsx` (éditeur, envoi) ; serveur
  `app/crm/api/lib/newsletters.php` (`nl_*`).
- **Type** (`crm_nl_types`) : nom, icône, **récurrence** (JSON :
  `une` date · `periode` tous N mois depuis un mois, le jour J — « Chaque
  année » = 12 · `event` `signature` | `ouverture` + mois après, ex. [0, 6]),
  **public** (`lieu` autres candidats du lieu de l'événement, arrêtés compris ·
  `en_cours` · `dormants` · `newsletter` statut « Newsletter » · `signes`
  franchisés · `tous` dossiers ouverts), objet et **structure** (les blocs de
  départ de chaque édition). Trois types semés une fois (drapeau
  `nl_types_seed`). Réordonnés en glissant ; un type qui a des éditions est
  ARCHIVÉ, pas supprimé.
- **Calendrier DÉDUIT, jamais saisi** (`nl_occurrences`) : dates fixes des
  récurrences ; **signature** = date de validation de l'étape « Signature »
  (`stage_dates`, `proj_etape_signature`) ; **ouverture** = clôture « parcours
  abouti » (`closed_date`, texte « 15 avril 2026 » lu par `nl_date_libre`), ou
  `opened` d'un magasin du Cockpit sans dossier. Statuts : `envoyee` ·
  `brouillon` (une édition existe) · `a_preparer` (dans les 14 jours ou passée
  depuis < 30 j) · `prevue` · `manquee`. Une occurrence antérieure à la création
  du type (− 30 j) n'est pas listée. « ＋ Ajouter une édition ponctuelle » =
  clé `libre:<horodatage>`.
- **Édition** (`crm_nl_editions`, unique par type + clé) : titre, objet, date,
  blocs, contexte (lieu, ville, `oppId`, `storeId`, candidat de l'événement —
  jamais cité dans l'e-mail), destinataires déjà servis. Créée au premier clic
  sur l'occurrence (blocs copiés du type ; le magasin de l'événement posé sur
  les blocs de chiffres). Enregistrement automatique ; figée une fois envoyée
  (409). « ⤓ En faire la structure du type ».
- **Blocs** (`NL_BLOCS`) : titre · texte (paragraphes, « 👉 Libellé : URL » =
  bouton, `text_to_email_html`) · photo · vidéo (miniature YouTube d'office,
  sinon image choisie) · **chiffres d'une boutique** · témoignage franchisé (le
  défi / ce qui a été fait) · **grosse commande B2B** (`commande`, client :
  « les gros B2B, les grosses commandes — 110 000 cougnous cette année —
  vendez les vôtres l'année prochaine » : chiffre SAISI, car le Cockpit ne
  connaît que les ventes en boutique — ~14 300 cougnous sur 12 mois dans trois
  boutiques, sans les commandes B2B —, unité, titre, texte, accroche, photo ;
  « 110 000 » s'écrit à la façon de chaque langue : 110.000 NL, 110,000 EN) ·
  emplacements libres (publiés, ni archivés ni attribués, sauf celui de
  l'événement) · bouton · séparateur. Le bloc cougnous a rejoint UNE fois
  (`nl_commande_2026_10`) la structure de « Quoi de neuf… » et ses brouillons
  qui n'en avaient pas, après les chiffres du réseau. NL/EN des textes par
  défaut des newsletters FOURNIS une fois (`NL_TRAD_2026_10`, drapeau
  `nl_trad_2026_10`, origine « ia » à relire, jamais par-dessus une
  traduction) : crédit IA épuisé, sans eux aucun néerlandophone ne recevait rien.
  Même chose pour les 7 textes de l'édition « Tubize » (formule 2) :
  `NL_TRAD_TUBIZE_2026_10` (drapeau `nl_trad_tubize_2026_10`, `nl_trad_fournie`),
  clés = le français exact relevé par le Diagnostic des données →
  `tools/diag-newsletter-textes.php` (éditions non envoyées, textes et leurs
  NL / EN, lecture seule). Variables
  `{prenom}` `{nom}` `{lieu}` `{ville}` (lieu/ville = ceux de l'événement s'il
  y en a un). Images EN BASE (`crm_nl_images`, 5 Mo, JPEG/PNG/GIF/WebP lus à
  la signature) servies par la route PUBLIQUE `GET /nl/img/<clé>`.
- **L'éditeur montre l'e-mail exact** : le serveur rend chaque bloc
  (`nl_rendre` → `parBloc`, `POST /nl/apercu` → `blocsHtml`), le canevas les
  affiche ; glisser depuis la palette (ou cliquer), glisser pour réordonner,
  ↑ ↓ ⧉ ✕. Un bloc vide s'y montre en alerte pointillée (aperçu seulement :
  il ne part pas). FR · NL · EN = l'e-mail complet dans cette langue
  (iframe) + `TraductionsModele` sur les textes (`nl_textes`, la clé de l'envoi).
- **Chiffres = le Cockpit** (consultant_BO) : `GET /stores` et
  `/stores/perf` (CA, tickets, panier, marge par mois), adresse
  `cockpit_api` (Paramètres → Intégrations → « Cockpit — chiffres des
  boutiques », défaut `NL_COCKPIT_DEFAUT`, `COCKPIT_BASE` pour les essais),
  cache `crm_nl_cache` (magasins 30 min, chiffres 24 h — `/stores/perf`
  répond en ~12 s ; « ↻ » relit ; Cockpit muet = dernière lecture, dite).
  Le CRM et le Cockpit sont sur le MÊME serveur (185.180.206.46) : l'appel par
  l'adresse publique y échouait (« injoignable ») ; `nl_http_get` retente par
  le serveur lui-même (127.0.0.1, en-tête Host d'origine ; en https par nom :
  résolution forcée, certificat vérifié) et retient la route qui marche
  (`cockpit_local`). L'erreur affichée nomme les deux essais. Le diagnostic des
  données teste les deux routes depuis le serveur.
  `nl_chiffres` : le **mois en cours est exclu** (incomplet), période = dernier
  mois / 6 / 12 derniers mois encodés, évolution face à la même période un an
  plus tôt (sinon la période précédente). **Montants = le RÉSEAU seulement ;
  une boutique = des POURCENTAGES seulement** (client, oct. 2026 : « les
  chiffres doivent être globaux, et si ce sont les magasins, laisser seulement
  les pourcentages ») : bloc « Toutes les boutiques ouvertes » = tuiles
  globales (CA du réseau, évolution, clients servis, panier moyen, marge %) puis
  « Évolution du CA, boutique par boutique » en % seul (« — » sans année de
  comparaison) ; bloc d'UNE boutique = évolution du CA, des clients, du panier,
  marge % — jamais son CA, son panier ni ses clients en valeur (`ca` grisé dans
  l'éditeur). Évolutions du réseau à **périmètre constant** (une boutique sans
  année de comparaison ne gonfle pas la croissance).
  **Part du B2B** (indicateur `b2b`, client : « rajouter le % de B2B dans
  l'augmentation ») : `GET /exploitation/pro?shop=` du Cockpit (`nl_b2b`,
  cache 6 h) = ventes aux clients pro à TVA ÷ ventes, sur les **30 DERNIERS
  JOURS** — le Cockpit ne la mesure que par tranches de 30 jours et depuis août
  2026 (`SV_DEBUT`) : pas d'année de comparaison, donc pas de « part de la
  hausse due au B2B » ; c'est dit sous la tuile et sous le tableau. Réseau =
  Σ ventes pro ÷ Σ ventes (tuile) + colonne « Part B2B » à côté de
  « Évolution » boutique par boutique ; une boutique = sa tuile (un % : permis).
  Ajoutée UNE fois aux blocs de chiffres des types et des brouillons
  (`nl_b2b_2026_10`). Chiffres absents : le bloc ne
  part pas, l'aperçu et l'envoi le disent. Textes fixes (libellés, mois,
  désinscription) : `nl_fixe`, relus, jamais d'IA.
- **Envoi** : destinataires calculés dans le navigateur selon le public
  (modifiable à l'envoi), cases cochées d'office, colonnes fixes (case · nom ·
  e-mail · langue · état). **« Lieu »** sous le public (client, oct. 2026 :
  « ici je dois pouvoir sélectionner une localisation ») : liste « 📍 Tous les
  lieux » + chaque lieu des fiches (clé `lieuDe`, la même que le Parcours ;
  « Sans lieu » en dernier) avec ce que le public y compte ; le lieu choisi
  restreint le public, et « Candidats du lieu » (tout le lieu, arrêtés compris)
  devient possible même sur une édition ponctuelle sans lieu d'événement — le
  lieu choisi l'emporte sur celui de l'événement. Rien n'est présélectionné ;
  la confirmation nomme le lieu. `POST /nl/editions/{id}/envoyer` par lots de 40
  (`NL_LOT_ENVOI`, `fin` au dernier) : chacun dans SA langue (IA tentée UNE
  fois par texte), **non traduit = rien ne part, nommé** ; désinscrit écarté et
  nommé ; une adresse déjà servie ne reçoit pas deux fois (`deja`) ; trace dans
  le fil (`crm_messages`, étiquettes « Newsletter,<type> »). « M'envoyer un
  test » : à l'adresse du compte, dans la langue affichée. Envoi manuel (pas
  d'envoi programmé : la liste se vérifie au moment d'envoyer).
- **Liste de diffusion — onglet « Destinataires »** (client, oct. 2026 : « je
  dois pouvoir choisir l'entièreté des leads reçus, avec un toggle envoyer / ne
  pas envoyer ou carrément effacer de la liste, avec aussi une vue avec les
  candidats désabonnés — sous forme de tableau ») : `NlListe.tsx`, une ligne
  par ADRESSE (fiche ouverte d'abord), tous les leads reçus, arrêtés compris,
  le plus récent d'abord ; colonnes FIXES case · nom · e-mail · lieu · étape ·
  langue · arrivé · état (Reçoit · Ne reçoit pas · Retiré · Désabonné le … ·
  Sans e-mail) · bascule « Envoyer | Ne pas envoyer » · 🗑 « Retirer de la
  liste ». Vues : Tous (sans les retirés) · Reçoivent · Ne reçoivent pas ·
  Désabonnés · Retirés de la liste (« ↺ Remettre ») ; lieu, recherche, cases +
  actions groupées (« choisir l'entièreté »). Choix de l'ÉQUIPE =
  `crm_candidates.nl_choix` (NULL reçoit · `non` · `retire`, serveur seul, hors
  `write_state`, lu en `nlChoix`), `POST /nl/liste` {emails, choix} (toutes les
  fiches de l'adresse, `state_seen` avancé). Il vaut pour TOUTES les
  newsletters : l'envoi écarte `non`/`retire` et les nomme (`exclus`) ;
  l'écran d'envoi ne montre pas un retiré, montre un « ne reçoit pas » non
  cochable avec son bandeau. Un désabonné (`nl_stop`, `nlStopAt`) a décidé
  seul : montré, jamais réinscrit par l'équipe. Public **« Tous les leads
  reçus »** (`leads`, `NL_PUBLICS`) : chaque fiche, arrêtée ou non. Les
  pilules des Newsletters sont des rectangles aux coins arrondis (8 px, 5 px
  pour les pastilles).
- **Blocs « 📄 Document » et « 🙋 Intéressé ? »** (client, oct. 2026 : « un
  call to action s'ils sont intéressés par la formule 2 pour Tubize — un CTA
  rapide qui réactive le lead en le remettant en nouveau » ; maquette validée
  « code-le ») :
  · **Document** : un PDF par langue (`fichiers` {fr, nl, en} = clés de
  `crm_nl_docs`, EN BASE comme les images ; `POST /nl/documents`, PDF reconnu
  à `%PDF-`, 8 Mo) servi par la route PUBLIQUE `GET /nl/doc/<clé>` ; chaque
  candidat reçoit SA langue, sinon le français. Carte « PDF · libellé ·
  📄 Ouvrir » (lien, pas de pièce jointe).
  · **Intéressé ?** : question, sous-titre, bouton (vides = textes FIXES déjà
  traduits, `nl_fixe` `interet_*` : rien à relire) et ce que le clic pose sur
  la fiche — emplacement (`oppId`, défaut = celui de l'édition), formule
  (1·2·3), cases « remettre en Nouveau », « rouvrir un dossier arrêté »,
  « prévenir l'équipe » (cochées d'office). Lien signé
  `/api/nl/interet?e=&ed=&b=&t=&l=` (`nl_jeton_interet`, HMAC adresse +
  édition + bloc ; aperçu = `#`). **GET = page de confirmation** (« Oui,
  rappelez-moi » en POST · « Non merci ») : un antivirus de messagerie qui ouvre
  les liens ne réactive personne. **POST** → `nl_interet_appliquer` : une
  fois par adresse et par bloc (`crm_nl_interets`, clé unique ; double clic =
  merci sans rien refaire), SOUS LE VERROU de `write_state` (state_rev FOR
  UPDATE puis +1) : `reactive_at` + `reactive_motif` (« Formule 2 · Tubize »),
  `last_activity_at`, formule, `opp_id` + `zone` (pas un emplacement archivé
  ou attribué à un autre : dit), réouverture (`stage_idx` =
  `closed_stage_idx`) ; note au fil (« 🙋 Intéressé(e) — … », étiquettes
  « Newsletter, Intéressé », ce qui a changé ET ce qu'il y avait avant) ;
  e-mail « [CRM] 🙋 X est intéressé(e) — … » aux adresses de « Prévenir à
  chaque nouveau lead ». Pages FR · NL · EN (`nl_page_interet`, logo, chips
  formule + lieu). Adresse sans fiche (test, effacée) : merci, rien d'autre.
  · CRM : **`estReactive`** (`data.ts`) — `reactiveAt` de moins de 30 jours et
  aucun mouvement depuis (+5 min) → « À appeler » (À traiter, à n'importe
  quelle étape, ancien rappel ignoré ; sous-titre « 🙋 Formule 2 · Tubize · il
  y a … »), badge abricot « Nouveau » (7 jours au plus) et groupe
  **« 🙋 Intéressés — à rappeler »** en tête de l'onglet doré Nouveaux
  (`groupeNouveau` 'interesse', carte dans `VueNouveaux`). Le premier geste
  (appel consigné, note, e-mail, étape) l'en sort. `reactive_at` /
  `reactive_motif` : serveur seul, hors `write_state`, lus en `reactiveAt` /
  `reactiveMotif`. Effacement RGPD : ses clics partent (`nl_effacer_adresse`).
- **Désinscription** : pied de chaque newsletter → route PUBLIQUE
  `GET /nl/stop?e=&t=&l=` (HMAC de l'adresse, clé `nl_cle`) →
  `crm_candidates.nl_stop` (serveur seul, hors `write_state`, lu en `nlStop`),
  note « Désinscrit des newsletters » au fil, `state_seen` avancé. Les messages
  du dossier continuent. Effacement RGPD : l'adresse quitte aussi les listes
  des éditions (`nl_effacer_adresse`).

## Countdown d'ouverture et app du franchisé (oct. 2026)

- Client : « une fois que le contrat est signé, générer un countdown — une app
  mobile PWA — avec édition dans le CRM Développement, tous les points et
  l'agenda, type frise historique verticale » (fichier « COUNTDOWN SOMBREFFE »,
  52 points) ; « PWA avec le design system de la marque, fond crème, minimaliste
  Apple, touche ruby red » ; maquette validée. Décisions : les DEUX cochent
  (franchisé dans l'app, équipe dans le CRM) · rappels J-7 / J-1 sur le
  téléphone + e-mail à l'équipe quand un point passe en retard · les 52 points
  = un MODÈLE modifiable, chaque point peut porter des annexes · première ligne
  du fichier nommée « Aménagement » · créé à la validation de « Signature »,
  date d'ouverture saisie par l'équipe · « le PWA est relié à un dossier, accès
  via PIN only » (l'espace candidat n'existe plus).
- **Serveur** : `app/crm/api/lib/countdown.php` (routes `/countdown*` du CRM,
  `/app/*` de l'app, branchées dans `index.php` — `/app/*` AVANT
  l'authentification). Tables `crm_cdn_*` (`cdn_schema`, `cdn_schema_v` = 2) :
  `modele` (points de départ, date en J- de l'ouverture `j_avant`, occurrences
  `rec_j` — la réunion de chantier chaque samedi —, responsable franchisé /
  L'Atelier By / ensemble, description, sous-tâches, liens) · `projets` (un par
  candidat signé, `prospect` = NOM unique, `ouverture`, `consultant`, `pin`,
  `archive`) · `points` (copiés du modèle à la création, `modele_id`, date
  calculée sauf `date_manuelle`, statut todo / doing / done, `fait_le`/`fait_par`)
  · `pieces` (annexes EN BASE d'un point du modèle ou d'un projet ; celles du
  modèle se voient sur les points qui en viennent) · `acces` (appareils
  connectés) · `pin_essais` · `push` · `notifs` · `events` (qui a coché quoi).
  Modèle semé UNE fois (`CDN_MODELE_SOMBREFFE`, drapeau `cdn_modele_2026_10`).
  « En retard » / « à dater » sont DÉDUITS de la date, jamais saisis.
  **Bail commercial** (client, oct. 2026 : « le mettre aussi dans le countdown,
  concernant le bail commercial avec le propriétaire des lieux ») : deux points
  d'Administration en tête, ajoutés UNE fois au modèle ET aux countdowns ouverts
  (`cdn_bail_2026_10`, `CDN_POINTS_BAIL_2026_10`, appelée par
  `cdn_modele_semer`) — « Bail commercial avec le propriétaire des lieux » (J-120,
  Ensemble ; une sous-tâche par clause du cadre, validé, signé et joint au
  contrat, enregistré, état des lieux ; le PDF du cadre v4 joint au point du
  modèle) et « Permis socio-économique, urbanisme et environnement » (J-90,
  Franchisé ; requis ou non, urbanisme, environnement, réponses de la commune,
  demandes, obtenus dans le délai du bail, copies). NL / EN fournis (« ia », à
  relire). Un point ajouté à un countdown déjà passé ne déclenche pas l'e-mail
  « en retard » (ligne `notifs` posée d'avance) ; bilan `cdn_bail_2026_10_bilan`.
- **CRM** : Suivi Candidat Franchisé → **Countdown** (`VueCountdown.tsx`, vue `countdown`,
  `#/countdown/<id>`, `#/countdown/modele`, barre de commande « Countdown »,
  pastille = points en retard de tous les dossiers). Liste des projets (J-n,
  avancement), « Signés sans countdown » (« ＋ Créer ») et le **Modèle par
  défaut** ; l'éditeur : ouverture (date), avancement, en retard, à dater,
  prochain point, puces Tous · À venir · En retard · À dater · Faits, « Ranger
  par Ligne · Date », points en colonnes FIXES (N° · point · type 112 · date 140
  · J- 52 · responsable 108 · statut 92 · annexes 40), glisser pour réordonner
  dans une ligne, « › » = le détail (description, note, sous-tâches, liens,
  annexes, journal ; plein écran sous 1100 px). Un point du modèle se règle en
  « J- » ; un countdown déjà créé ne change pas quand le modèle change. Une
  date posée à la main se remet sur le modèle (« ↺ »). Création automatique à
  la validation de l'étape dont le nom contient « signature » (`advanceStage`,
  `creerCountdown` — idempotent).
- **Accès de l'app = un code PIN par dossier** : une seule adresse
  (`crm_public_url` + `/app/`), un PIN à 6 chiffres unique
  (`crm_cdn_projets.pin`, tiré par `cdn_pin_neuf` — ni 000000 ni suite), affiché
  dans l'en-tête du dossier (« PIN 354 921 »). « ✉ Envoyer l'accès » : adresse +
  PIN par e-mail et/ou SMS (textes FIXES FR/NL/EN `cdn_textes`, fil de la fiche
  étiqueté « Countdown »), « ↻ Nouveau PIN » (l'ancien ne marche plus, tous les
  appareils sont déconnectés), liste des appareils connectés (« Déconnecter »).
  Le PIN ouvre une session sur l'appareil (`cdn_pin_connexion` : jeton haché
  dans `crm_cdn_acces`, cookie `cdn_app` + en-tête `X-App-Token`, gardée dans
  le navigateur). **Essais limités** : 5 erreurs par adresse IP en 15 min,
  puis 10 erreurs en tout par heure ou 50 par jour → plus aucun essai, l'équipe
  prévenue une fois par jour (« Prévenir à chaque nouveau lead ») ; une session
  déjà ouverte n'est pas touchée. Dossier archivé = plus d'accès.
- **L'app** (`app/crm/web/app/index.html` → `public/app/`, second point
  d'entrée de Vite ; `src/app/AppOuverture.tsx`, `app.css`, `textes.ts` ;
  `public/app/manifest.webmanifest` + `sw.js`, installable) : écran PIN (6
  cases, FR · NL · EN), puis quatre onglets — **Frise** (compte à rebours
  J-n + jours / heures / minutes / secondes, points faits, en retard, à dater,
  frise verticale par mois ou par ligne, « Aujourd'hui », les faits d'un mois
  passé repliés, jalon « Ouverture » en ruby) · **Agenda** (mois / semaine,
  points du jour) · **Documents** (annexes des points) · **Contact** (son
  consultant, rappels, langue, déconnexion). Le détail d'un point : date, J-,
  responsable, statut, description, étapes à cocher, liens, annexes (liens
  SIGNÉS 12 h, `cdn_signe`, ouverts sans cookie), « Marquer comme fait » ;
  chaque coche est signée (« Fait par … le … ») et fait avancer `state_seen`.
  Charte de la marque : fond crème `#FCFBF8`, encre `#232220`, ruby `#8D1D2C`
  en touche, abricot pour les rendez-vous, **Gotham Light / Medium** (le
  fichier « Gotham_Regular » de la marque est un gras : pas utilisé). Reste
  crème en mode sombre. Textes fixes de l'app : `textes.ts` (relus) ; textes
  saisis (points, sous-tâches…) dans la langue du franchisé (`cdn_traduire` :
  cache des traductions, un seul lot à l'IA par jour et par langue, le reste en
  français).
- **Rappels** : `cdn_passe` une fois par jour à partir de 8 h (Bruxelles) — cron
  `/cron/fetch`, premier chargement du CRM (`read_state`) ou ouverture de l'app
  (le cron n'a jamais tourné en production) : J-7, J-1 et le matin d'un
  rendez-vous → Web Push aux téléphones du dossier (clés VAPID du CRM, push sans
  contenu : le service worker lit `/app/notif`, dans la langue du franchisé) ;
  un point qui passe en retard → un e-mail à l'équipe (« [CRM] ⏰ … en
  retard », lien vers le countdown), une seule fois par point (`crm_cdn_notifs`).
- Essais locaux : le routeur du serveur PHP doit servir `public/app/index.html`
  pour `/app/` (Apache le fait avec DirectoryIndex).

## Franchisés et assistant franchisé (31 oct. 2026)

- Client : « un assistant par franchisé (DIP → contrat + associé, prêt, pacte →
  countdown et PIN) et une vue où l'on voit où en est chaque franchisé » ;
  maquette validée (vue A, « construis la vue Franchisés et l'assistant »).
- **Candidats franchisés** (vue `franchises`, `VueFranchises.tsx`, `#/franchises`, menu
  SUIVI CANDIDAT FRANCHISÉ avant Countdown, barre de commande « Candidats
  franchisés » ; client, 31 oct. 2026 : « changer le franchisé en Candidat
  franchisé » — titre, entrée du menu, colonne « Candidat franchisé · lieu »,
  sous-titre « Dossier candidat franchisé » de l'assistant ; l'adresse reste
  `#/franchises`),
  bascule **« Étapes du dossier ↔ Countdown et tâches »** (choix du poste,
  `localStorage` `atelierby.crm.franchisesVue`) :
  · **Étapes du dossier** : une ligne par candidat arrivé à l'étape « DIP » (ou
  qui a un DIP, un contrat, un envoi DocuSign ou un countdown), sept colonnes
  FIXES de 92 px (badge de 84) — DIP · Remise · 31 jours · Contrat · Signé ·
  Countdown · Ouverture — chacune **✓ date** (vert, fait), **en cours** (bordeaux
  pâle : « à faire », « J-12 », « à signer », « à créer ») ou **⚠** (ambre :
  DocuSign du DIP pas envoyé, prêt 1/2, ouverture à dater, PIN pas envoyé,
  points du countdown en retard), une petite ligne dessous ; puis la
  **prochaine action** et sa date. Une étape DÉPASSÉE (DIP → signé) est cochée
  même sans trace dans le CRM (dossier d'avant). TOUT est déduit : dates
  d'étape, `GET /legal/suivi` (documents, DocuSign, remise, prêt) et
  `GET /countdown` — rien ne se saisit. Tuiles (un clic filtre) : DIP à générer
  ou remettre · Délai légal en cours · Contrats à générer ou signer · Countdown
  à lancer · Ouvertures à venir ; puces En cours · Ouverts · Tous (arrêtés
  compris), liste « Tous les lieux » (`lieuDe`), recherche. Ordre : le moins
  avancé d'abord (la prochaine action), puis le nom. **Un parcours ARRÊTÉ sans
  signature n'y figure plus du tout** (client, 31 oct. 2026 : « quand j'efface
  un parcours, je l'efface de la liste aussi » — « Tous » = en cours et
  ouverts ; « ⛔ Arrêter » retire la ligne sous les yeux ; un arrêté reste dans
  Candidats → Arrêtés et Légal → Contrats). Les documents du suivi légal sont
  rattachés au NOM : deux fiches homonymes montrent les mêmes. Le nom ouvre la fiche, la
  ligne (« Ouvrir › ») l'assistant ; « ＋ Ouvrir un dossier » = l'assistant sans
  candidat.
  · **« ⛔ Arrêter »** (client, 31 oct. 2026 : « ici je dois pouvoir arrêter le
  process ») : colonne FIXE de 92 px avant « Ouvrir › », sur chaque dossier non
  arrêté (`onArreter`) — la fiche s'ouvre sur LA fenêtre d'arrêt
  (`ouvrirParcours` + `ouvrirArret('stop')` : motif, note, « Arrêter sans
  e-mail » ou « E-mail au candidat → ») ; pas de second chemin d'arrêt. La grille
  défile à l'horizontale jusqu'à 1400 px.
  · **Countdown et tâches** : tuiles (en cours, points en retard, à faire dans
  les 7 jours, à dater, app installée / PIN pas envoyé), puis une carte par
  countdown non archivé : J-n, avancement, en retard, à dater, app
  (« ⚠ PIN pas envoyé » / « PIN envoyé » / « App · N appareils »), « Assistant »,
  « Countdown › » (`#/countdown/<id>`) ; ses **tâches à faire** — en retard,
  puis les 14 prochains jours (8 affichées, « + N autres ») — à cocher d'ici
  (`PUT /countdown/points/{id}` statut fait : la même coche que l'écran
  Countdown et l'app).
  · Serveur : `cdn_projets()` rend en plus `appareils`, `accesEnvoye` (dernier
  envoi PARTI — événement « Accès de l'app envoyé par… » — depuis le PIN en
  cours : un nouveau PIN le rend caduc), `creeLe`, `sept`, `taches` (30 au
  plus) ; `cdn_projet_out()` rend `envoi` (adresse, téléphone, objet, texte et
  SMS de l'accès dans la langue du franchisé, `cdn_textes`) et `accesEnvoye`.
- **Assistant franchisé** (`AssistantContrat.tsx`, ouvert par Franchisés ET
  Légal → Contrats ; z-index 230, plein écran au téléphone) : en-tête (nom,
  « Dossier franchisé · L'Atelier By … », lieu, formule, « ✓ Signé le … »,
  « Ouverture J-n », liste des candidats), à gauche **la frise datée**, l'étape
  à droite :
  · **Frise datée** (client, 31 oct. 2026 : « dans l'assistant, rajouter dans la
  frise quel document arrive à quel moment, c'est plus visuel » ; quatre
  maquettes, « entre 1 et 3 » → **frise 4** retenue) : le dossier DATE PAR DATE,
  comme un agenda — mois en séparateurs (quand le mois change d'une date à la
  suivante), la date dans une colonne fixe de 40 px (pas répétée d'un document
  au suivant), chaque étape en rond numéroté (✓ faite, bordeaux = en cours, gris
  = à venir) et SES documents dessous, chacun avec son état en colonne fixe de
  74 px : ✓ vert (fait, sa date) · bordeaux « à générer / à envoyer / à signer »
  (étape en cours) · ambre (DocuSign du DIP « avant le … » trois jours, un
  document resté à faire derrière l'étape en cours, un point du countdown en
  retard) · pointillés « si prêt / si associé / si besoin » (le document ne vient
  que si l'interrupteur est mis) · gris « à venir ». Documents : DIP + N annexes
  · accusé de réception signé · DIP par DocuSign · (31 jours : barre « x / 31
  jours · signature possible le … », l'étape datée de la fin du délai) · contrat,
  déclaration d'apport, contrat d'associé, convention de prêt, pacte · contrat
  par DocuSign, contrat signé, avenants · countdown créé, accès à l'app, « Bail
  commercial signé · J-120 » et « Permis socio-économique · J-90 » (les points
  du countdown, leur date et leur état), « N autres points du countdown », puis
  **l'ouverture** (drapeau bordeaux, date en toutes lettres, J-n). Une ligne
  **« Aujourd'hui »** coupe la frise avant l'étape en cours (trait vert au-dessus,
  gris dessous). Un clic sur une étape ou un document affiche l'étape. **Tout est
  déduit** (mêmes sources que l'assistant : suivi légal, valeurs retenues,
  countdown et ses points) — rien ne se saisit dans la frise. Sous l'étape en
  cours, **« Et ensuite »** : les trois prochains documents (date, sinon
  l'étape). Au téléphone la frise laisse la place au rail compact des six étapes
  (`.crm-af-rail`, ligne qui défile). Le récapitulatif de droite a été retiré :
  la frise le porte.
  Les six étapes :
  1. DIP et annexes · 2. Remise et DocuSign · 3. Délai de 31 jours — comme
  avant (voir « Légal ») ;
  4. **Contrat** : « La société du franchisé » En formation | Constituée
  (`franchise_statut`, l'en-tête et l'art. 20) et ses champs (dénomination,
  forme, capital, BCE si constituée, siège, représentant) ; **« Contrat
  d'associé »** (interrupteur, clé `associe_contrat` oui/non, oui par défaut :
  le contrat d'associé est généré avec le contrat) et ses champs (associé,
  nationalité, situation matrimoniale, parts) ; **« Prêt de la marque »**
  (`pacte_pret`) et ses champs (prêteur, montant, objet, taux, actions du
  Franchiseur, actionnaires garants). Chaque champ est **retenu pour le
  candidat** (`crm_doc_valeurs`) dès qu'on le quitte : la fenêtre Générer le
  reprend (retenu > lieu > réseau > défaut). Liste des documents (✓ date / à
  générer / ⚠ modèle absent) et « Générer les N documents » (contrat + associé
  + convention + pacte selon les interrupteurs), grisé tant que les 31 jours
  courent ;
  5. **Signature** : envoi DocuSign du contrat, signé = étape « Signature »
  validée (`aSigne`) — **la validation reste sur la fiche** (« Valider sur la
  fiche ↗ » : le countdown s'y crée) ; puis les **avenants** (« ＋ Nouvel
  avenant ») ;
  6. **Countdown et PIN** : sans countdown, « Ouverture prévue » + « Créer le
  countdown » (grisé tant que le contrat n'est pas signé ; `POST
  /countdown/projets` puis la date) ; avec : 1 · date d'ouverture (les points se
  datent), 2 · code PIN (⧉ Copier adresse + PIN, ↻ Nouveau PIN : confirmation,
  appareils déconnectés), 3 · envoyer l'accès — cases E-mail (adresse de la
  fiche) et SMS (mobile ; grisé sans numéro ou fixe), le texte qui partira
  (`envoi`), « ✓ Déjà envoyé le … » —, les prochains points (date, J-, titre,
  responsable), « Ouvrir le countdown › » et « Envoyer l'accès par e-mail et
  SMS » (`POST /countdown/projets/{id}/acces`, le même envoi que l'écran
  Countdown).
  L'étape affichée d'office = la première à faire (une étape dépassée compte
  comme faite).
  · **Signé = l'étape « Signature » validée OU le contrat signé (DocuSign) déposé** (client, 12 déc. 2026 : « le
  contrat est signé, je n'arrive pas à créer le countdown et dans la foulée automatiquement créer l'application ») :
  `estSigne` de l'assistant (et la colonne « Signé » de Candidats franchisés) lit aussi la pièce `contrat-docusign`
  (date = celle du dépôt). Déposer le contrat signé à l'étape 5 crée dans la foulée le countdown et son PIN
  (l'application), daté si l'ouverture est saisie, puis affiche l'étape 6 ; le bouton s'appelle « Créer le countdown
  et l'application ». La validation de l'étape reste sur la fiche (« Étape … encore à valider sur la fiche »). Rien ne se génère ici : chaque document passe par LA fenêtre
  Générer (`demanderGeneration`, App).
  · **Zone sensible** en bas de la frise (au téléphone : en bas de l'étape,
  `.crm-af-zs-*`), administrateur seulement (props `onRecommencer` /
  `onEffacer` posées par `assistantPour`, App) : « ⟲ Recommencer le parcours —
  tout effacer » et « 🗑 Effacer le candidat (RGPD) » = LES fenêtres de la
  fiche (`RecommencerParcours`, `EffacerCandidat`, z-index 262 > 230) ; fait,
  l'assistant se ferme (`setAssistantDe(null)`). Client, 31 oct. 2026 : « ici
  je dois avoir annuler le parcours et effacer le candidat ».

## Deux assistants du parcours : candidat (contact → DIP) et candidat franchisé (DIP → ouverture) (12 déc. 2026)

- Client : « ça doit être vraiment un assistant, lister tout le parcours » ; « 1 assistant du contact au DIP, 2e assistant
  candidat franchisé du DIP à l'ouverture » ; « agir depuis l'assistant » ; « vérifie bien que toutes les actions — la
  génération des mails, la génération du DIP, les liens — se font bien depuis l'assistant » ; « garder les codes couleur
  pour les 2 périodes ». Maquette `docs/maquettes/assistants-parcours/` (A · B · C), conception
  `docs/superpowers/specs/2026-12-12-assistants-parcours-design.md`.
- **Aucun geste recopié** : un assistant tient SON dossier ouvert (`wizCand`, `nomAssistant` d'App) et lit les props que
  App passe à la fiche (`dossierAssistant()` = `ficheEl(false).props`, type `FicheProps`). « Valider l'étape »
  (`onEncore` → `advanceStage` → aperçu de l'e-mail d'étape, pièces, liens, questionnaire, SMS), « ↻ E-mail de
  l'étape » (`onRenvoyer`), Écrire, rendez-vous, questionnaires (renvoyer, remplir, lire), cases (`CarteACocher`),
  documents (`BlocModeles`), appel (`PanneauAppel`, sorti de la fiche), retenir, arrêter, rouvrir, étape précédente :
  ceux de la fiche, mêmes blocages (`bloque`). La fiche n'est pas dessinée sous un assistant ; « Ouvrir la fiche ↗ »
  la montre par-dessus (`ficheSurAssistant`, son ✕ ramène à l'assistant). Fermer un assistant ouvert depuis la fiche
  y ramène (`assistantDepuisFiche`). Échap : `useEchapAssistant` (`PanneauEtape.tsx`) lit `assistantCouvert` en
  CAPTURE (fenêtres d'App : aperçu, Écrire, rendez-vous, fiche par-dessus, barre de commande…) et décide en BULLE, après
  les fenêtres internes (dictée, lecture d'un document) qui marquent la touche ; il ferme puis fait `preventDefault`
  (App n'y touche plus). Un dossier refermé ailleurs (navigation, effacement) ferme l'assistant ; le passage à
  l'assistant franchisé attend que l'étape ait vraiment avancé.
- **Panneau d'étape commun** `PanneauEtape.tsx` (« Parcours · étape n sur N », qui, appel, e-mail et SMS, questionnaires,
  cases, documents, pied). Étape consultée = `onVue` de la fiche (ses cases, questionnaires, e-mail).
- **Assistant candidat** `AssistantCandidat.tsx` (z-index 230) : étapes avant la première « DIP » (`indexDip`) ; sans
  DIP, tout le parcours. Ouvert par « ✦ Assistant » de l'en-tête de la fiche (`onAssistant` → `ouvrirAssistantDossier` :
  candidat avant le DIP, franchisé ensuite — Candidats franchisés). Étape « immersion » : l'onglet Immersion de la fiche.
  Dernière étape : « Valider l'étape et ouvrir l'assistant candidat franchisé ».
- **Assistant candidat franchisé** (`AssistantContrat.tsx`, props `fiche`, `couvert`, `onFiche`, `phases`) : ses six
  sections + une entrée par étape réelle APRÈS la Signature (`postes`). Chaque section se termine par le `PanneauEtape`
  de l'étape réelle qu'elle couvre (`reelle`) : Remise → étape DIP · 31 jours → Bail (+ `PanneauBail`, le bail de
  l'emplacement, `/baux`) · Signature → Signature ; Formation → `PanneauFormation` (blocs, formateurs, « ✉ Relancer »,
  lien du candidat, rapport) ; Journée test & examen / Ouverture → `PanneauExamen` (bloc 10, « Ouvrir l'examen »
  théorique, attestation, équipe) — `PanneauxFranchise.tsx`, routes existantes seulement.
- **Couleurs des phases** dans les deux frises : liseré de 3 px et nom de la phase à son début (`phaseDe`, `data.ts`).
- **Règle « Formation »** (client : « Bloquer la validation ») : `guides_regles.formation` (vraie par défaut, interrupteur
  dans Pack et examen) — l'étape dont le nom contient le mot « formation » ne se valide pas tant que chaque bloc qui a un
  point de phase « pre » n'est pas validé et signé, ses points bloquants « pre » réussis (`gd_etat` → `formation`,
  `raisonGuides(…, 'formation')`, `quoiGuides` d'App). Elle vaut sur la fiche ET dans les assistants.
- Contrat signé (DocuSign) déposé = signé pour l'assistant, countdown et application créés au dépôt (voir « Franchisés et
  assistant franchisé »).

## Manuel du réseau lu depuis le Cockpit (06/11/2026)

- Client : le Cockpit › Formation (dépôt consultant_BO, `/formation/`) devient l'ÉDITEUR UNIQUE des standards (SOP),
  de leur classement (les 8 domaines D1–D8 du référentiel v25 → 36 sous-catégories `D<n>.<k>` ; phase et poste =
  des étiquettes) et de la correspondance des compétences (clé = le code `C-…` du v25, chacun relié à UNE compétence
  du panel TF Buddy). Le CRM LIT ce référentiel et garde seulement ce qui est propre à un dossier candidat.
- **Serveur** (`lib/manuel.php`) : `GET /manuel/referentiel[?frais=1]` → `mo_referentiel` lit `GET /formation/ref`
  de l'API du Cockpit (`nl_cockpit_get`, 12 s ; adresse `nl_cockpit_base()`, `COCKPIT_BASE` pour un faux Cockpit
  en essai), remet la réponse dans la forme du contrat (`mo_ref_normaliser` : champs typés, `lien` relatif seulement)
  et garde la dernière copie lisible en réglage `manuel_referentiel` (`{lu, ref}`, compressée « gz: » au-delà de
  60 Ko — `svalue` est un TEXT). Une copie de moins de 5 minutes sert sans appel ; Cockpit muet = la copie avec
  `perime: true`, `erreur`, `lu` ; jamais lu = `disponible: false`. `cockpitFormation` = l'adresse du module
  Formation (même calcul que `mo_guide_base`) : « Modifier dans le Cockpit ↗ » = `cockpitFormation` + le `lien` du
  standard (`lienCockpit`, `api.ts`).
- **Écran** : l'entrée du rail « Manuel opératoire » s'appelle **« Manuel du réseau »** (`#/manuel-du-reseau[/<id du
  standard>]`, `#/manuel-du-reseau/tablettes` ; l'ancien `#/manuel-operatoire` y mène, `ALIAS_PAGES` de `route.ts`).
  `VueManuel.tsx`, onglet « Classeur », EN LECTURE : bascule FR | NL des textes du référentiel (poste, `localStorage`
  `atelierby.crm.manuelLang` ; un NL absent laisse le français en gris), « ↻ » relit le Cockpit, « Modifier dans le
  Cockpit ↗ » (nouvel onglet) ; recherche, phases en puces avec compteurs, liste des postes P1–P12, puce
  « Brouillons » (masqués d'office) ; cartes des domaines (un clic isole le domaine) ; par domaine, ses
  sous-catégories (leurs formations, compétences et contrôles du v25 en une ligne, « Aucun standard » en ambre dans
  une colonne fixe) et leurs standards en colonnes FIXES : code 112 · titre · statut 88 · quatre cases de phase de
  36 · postes 84 · compétences 150 · formations 84 · « Cockpit ↗ » 76 (sous 1320 px les étiquettes passent sous le
  titre, au téléphone la ligne devient une carte : `.crm-mr-*`, `styles.css`). Un clic ouvre le détail
  (sous-catégorie, moment, l'autre langue, postes, compétences et leur compétence du panel, formations, contrôles,
  « Modifier dans le Cockpit ↗ »). Bandeau ambre quand la copie est périmée ; « À compléter dans le Cockpit » = les
  `manques` calculés par le Cockpit.
- **L'ancien éditeur du CRM a quitté l'écran** (procédures, chapitres, publier, aperçu, reprise TF Buddy) : ses
  procédures sont reprises dans le Cockpit (route d'import côté Cockpit). Depuis le lot 6, ses routes d'écriture
  répondent **410** (voir « Lot 6 » ci-dessous) ; les tables `crm_mo_*` RESTENT en base. L'onglet **« Tablettes »** est
  en LECTURE depuis le lot 5 (voir « Tablette du magasin : dans le Cockpit » ci-dessous).
- **Guides → Formations et compétences** : colonne FIXE « Standards » (120 px, avant « Réussi si… ») — pour chaque
  point de code `C-…` (`formation_blocs.php`), les standards du référentiel qui le citent (ou que la compétence cite),
  deux codes au plus en liens vers le Cockpit (titre au survol) puis « + N autres » ; « aucun standard » en ambre ;
  « — » pour un point FO-… (pas de code de compétence). Lecture seule ; la fiche de la compétence les liste tous
  (« Standards du réseau »). Lu à la première ouverture de l'onglet (`lireReferentielReseau`), copie périmée dite.
  Sous 1000 px les blocs, le tableau et la fiche s'empilent (`.crm-gd-fmt`).
- **Les deux guides lus dans le Cockpit (lot 4b, 06/11/2026)** : le Cockpit › Formation › Manuel du réseau édite
  « Pré-ouverture » (sections et points du Guide pré-ouverture) et « Formations et compétences » (les 11 blocs, leurs
  points, critères « Réussi si… », phase, bloquante, 5 pôles, renouvellement, heures, fiche, vidéo, profils, noms des
  pôles, repère). `GET /formation/ref` les rend (`preouverture`, `blocs`, `poles` ; contrat :
  `consultant_BO/docs/contrat-api.md`) ; `mo_ref_normaliser` les garde dans la copie `manuel_referentiel` (≈ 28 Ko
  compressée) ; **`mo_ref_guides()`** les rend une fois par requête (source, `lu`, `perime`, `erreur`,
  `cockpitFormation`). Lecteurs : **`gd_guide()`** (`gd_guide_cockpit`, remis dans la forme du CRM et passé par
  `gd_nettoyer`), **`fmt_blocs()`** (`fmt_cockpit('blocs')` → `fmt_blocs_cockpit`), **`fmt_poles()`**,
  **`fmt_repere()`** — donc tout ce qui en dépend suit sans autre changement : écran Guides, `gd_html` (Guide
  pré-ouverture, `data-guide`), `fmt_guide_html` (Guide des formations, `data-formation`), application des
  formateurs et du candidat, rapport, attestation, renouvellements, examen. **Repli** quand le Cockpit ne les a
  JAMAIS rendus (ni copie, ou un Cockpit d'avant le lot 4b) : les données locales d'avant (`guide_preouverture`,
  `GD_SECTIONS_DEFAUT`, `formation_blocs.php` + `formation_referentiel`, `formation_blocs_heures`, `formation_poles`,
  `formation_repere`). Le Cockpit a repris UNE fois ces réglages du CRM (même base). Un Cockpit muet n'est plus
  rappelé avant cinq minutes (`manuel_referentiel_echec` {at, erreur} ; « ↻ » force) : une requête ne l'attend pas
  12 s à chaque fois. `GET /guides` → `guideSource`, `GET /formation/referentiel` → `source`.
  · **Écran Guides** : onglets « Guide pré-ouverture » et « Formations et compétences » EN LECTURE (FR | NL, tableaux,
  fiche de la compétence, « Les 5 pôles » en lecture, « ⬇ Exporter »), « Modifier dans le Cockpit ↗ » (nouvel onglet :
  `cockpitFormation` + `#/rfpre`, `#/rfform/<n>/<id>`), bandeau ambre quand c'est une copie périmée ou le repli local,
  avec « ↻ Relire le Cockpit » (`/manuel/referentiel?frais=1` puis l'écran). Sous 1500 px « Imprimer pour un dossier »
  et la fiche de la compétence passent sous la colonne de gauche (`.crm-gd-pre`, `.crm-gd-fmt`, `styles.css`).
  · Les routes d'écriture du CRM (`PUT|DELETE /guides/preouverture`, `PUT /formation/referentiel`) répondent **410**
  depuis le lot 6 (voir « Lot 6 ») ; le repli local (réglages) reste en base, en lecture.
  · Vérifié en local (06/11/2026) : sorties du CRM identiques avant/après (`/guides`, `/formation/referentiel`,
  `/guides/html` FR/NL, application du formateur), guides générés identiques (HTML et texte des PDF), une
  modification dans le Cockpit visible dans le CRM après relecture, Cockpit coupé : copie périmée puis repli local.
- **Reste au CRM** : ce qui est propre à un dossier (dates, formateurs désignés, validations, signatures, attestation,
  countdown, pack de signature, équipe, renouvellements faits).
- **Fait aussi** : la tablette du magasin est celle du Cockpit (lot 5, voir « Tablette du magasin : dans le Cockpit »).
- **Fait aussi** : le retrait des doublons (lot 6, voir « Lot 6 : retrait des doublons » ci-dessous).

## Tablette du magasin : dans le Cockpit (lot 5 de la fusion, 06/11/2026)

- Client : UNE SEULE tablette par magasin, celle du Cockpit (`consultant_BO`, `public/formation/sop/tablette.html`,
  `src/tablettes.php`) : le **PIN du magasin** ouvre l'appareil (session gardée), puis le **PIN de l'employé** signe ;
  « Ma journée », pas à pas des standards, lu · quiz · vu faire. Tablettes, PIN et appareils se gèrent dans le Cockpit
  › Formation › Manuel du réseau › **Tablettes** (`#/tablettes`). Les magasins de `crm_mo_magasins` y sont REPRIS par
  le Cockpit (même base), avec leur boutique et le **même PIN** quand il est libre (sinon un PIN neuf, dit là-bas).
- **`/crm/manuel/`** (l'ancienne application, `src/manuel/AppManuel.tsx`) = une page « La tablette du magasin a
  déménagé » (FR + NL) et « Ouvrir la nouvelle tablette » : `GET /mo/demenage` (publique, `mo_demenage`) rend
  l'adresse (`mo_tablette_cockpit()` = `mo_guide_base()` + `sop/tablette.html`) et, si l'appareil a encore sa session
  du CRM (jeton `atelierby.manuel.jeton` ou cookie `mo_app`), son magasin → lien `?shop=<store_id>` (magasin
  pré-choisi à l'écran du PIN). Plus aucune session ici : `POST /mo/connexion` répond **410** (`demenage` + adresse) ;
  les autres routes `/mo/*` restent pour les appareils encore ouverts.
- Onglet **« Tablettes »** de `VueManuel.tsx` : en LECTURE — l'adresse de la tablette (`tablette` de `GET /manuel`),
  « Gérer dans le Cockpit ↗ » (`guide` + `#/tablettes`) et, s'il y en a, les magasins qu'avait le CRM (nom, boutique,
  état, appareils encore ouverts ici ; jamais le PIN : il a pu changer dans le Cockpit). Les routes de gestion
  `/manuel/magasins*` répondent **410** depuis le lot 6 ; les tables `crm_mo_*` restent en base.
- Mise en ligne : le Cockpit AVANT le CRM. Côté Cockpit, la gestion des tablettes exige depuis le lot 6 un **code de
  gestion** (secret `TABLETTES_CODE` du Cockpit ; `consultant_BO/docs/DEPLOIEMENT.md`) : « Gérer dans le Cockpit ↗ »
  mène à un écran qui le demande.

## Lot 6 : retrait des doublons (06/11/2026)

- Dernière passe de la fusion « Manuel du réseau » (`consultant_BO/docs/maquettes/fusion-manuel/PLAN.md`) : le Cockpit
  est l'éditeur unique ; le CRM ne garde que les lectures et ce qui est propre à un dossier candidat.
- **Routes d'écriture que l'écran n'appelle plus → 410** (`mo_retire`, `lib/manuel.php` : `{error: 'deplace', message:
  « <objet> : s’édite désormais dans le Cockpit (Manuel du réseau › <écran>). », cockpit: <adresse du module Formation
  + ancre>}`, rien n'est lu ni écrit) :
  · éditeur du Manuel opératoire — `POST /manuel/procedures`, `PUT|DELETE /manuel/procedures/{id}`,
  `POST /manuel/procedures/{id}/publier|retirer|dupliquer`, `POST /manuel/medias` (→ « Standards », `#/sop`),
  `POST|PUT|DELETE /manuel/chapitres[/{id}]` (→ « Classeur »), `POST /manuel/import-tfbuddy` (→ « Classeur » : la
  reprise des procédures du panel est désormais `POST /formation/ref/importer-panel` du Cockpit) ;
  · gestion des tablettes du lot 5 — `POST /manuel/magasins`, `PUT /manuel/magasins/{id}`,
  `POST /manuel/magasins/{id}/pin`, `DELETE /manuel/acces/{id}` (→ « Tablettes ») ;
  · réglages des guides — `PUT|DELETE /guides/preouverture` (réglage `guide_preouverture`, → « Pré-ouverture ») et
  `PUT /formation/referentiel` (`formation_referentiel`, `formation_blocs_heures`, `formation_poles`,
  `formation_repere`, → « Formations et compétences »).
- **Les lectures restent** : `GET /manuel`, `/manuel/referentiel`, `/manuel/procedures/{id}`, `…/apercu`,
  `/manuel/medias/{id}`, `/manuel/boutiques`, `GET /guides*`, `GET /formation/referentiel` (et tout ce qui les lit :
  écran Guides, guides générés, application des formateurs, attestation). Les routes `/mo/*` de l'ancienne tablette
  sont inchangées (lot 5). Les tables `crm_mo_*` et les réglages restent en base (sauvegarde, repli, reprise) ; les
  fonctions de `lib/` qui les écrivaient restent aussi (plus appelées).
- **Code d'écran retiré** : `ReglagePoles` (`VueAppMobile.tsx`) et les fonctions d'écriture d'`api.ts` (procédures,
  chapitres, photos, reprise TF Buddy, magasins, PIN, appareils, `ecrireReferentielFormation`,
  `ecrireGuidePreouverture`, `retablirGuidePreouverture`) avec leurs types (`MoEditable`, `FmtItemEdit`) — `tsc -b`
  sans erreur.
- **Côté Cockpit, même lot** : l'écran « Manuel en ligne » (`/formation/#/manuel`) est retiré (ses procédures du panel
  se reprennent en standards brouillons, ses adresses mènent au Classeur ; la fiche d'une formation
  `#/manuel/formation/FO-xx`, cible des anciens liens « Guide › », reste) et la gestion des tablettes exige un code de
  gestion.

## Manuel opératoire et tablette du magasin (Exploitation, 4 nov. 2026)

- **Depuis le 06/11/2026, l'écran est le « Manuel du réseau » en lecture** (section « Manuel du réseau lu depuis le
  Cockpit ») et la tablette a déménagé dans le Cockpit (section précédente) : ce qui suit décrit l'éditeur et la
  tablette d'avant (leurs routes et leurs tables restent).

- Client : « rajouter dans le CRM le module Manuel opératoire qui reprend les SOP opérationnelles,
  dans le rail avec édition ; l'output sera sur une application tablette ; renvoyer du manuel vers
  les formations et le guide de formation » ; trois maquettes (`docs/maquettes/manuel-operatoire/` :
  A Classeur · B Pas à pas · C Ma journée), « combine les 3, édition dans le CRM, code-le ».
- **Les procédures s'écrivent DANS LE CRM** (`lib/manuel.php`, tables `crm_mo_*`, `mo_schema`,
  drapeau `mo_schema_v`) : `crm_mo_procedures` (code unique AC-01 / SOP-12 / TFB-n, titre, partie,
  chapitre, objectif, qui, postes, moment, heure, durée, « signée par », compétence, étapes JSON
  `[{titre, t, crit, duree, fo, media, video}]`, formations JSON, `version`, `publie` = l'INSTANTANÉ
  publié, `publie_le/_par`, `source` crm · referentiel · tfbuddy:<id>) · `crm_mo_chapitres` (partie,
  nom, description, formations du chapitre) · `crm_mo_medias` (photos EN BASE, JPEG/PNG/WebP reconnus
  à la signature, 3 Mo, réduites dans le navigateur) · `crm_mo_magasins` (une tablette = un magasin,
  PIN à 6 chiffres unique) · `crm_mo_acces` (appareils, jeton haché) · `crm_mo_pin_essais` ·
  `crm_mo_execs` (procédure suivie sur la tablette : magasin, poste, jour, étape, fait, signée par).
- **Brouillon → « Publier »** : le brouillon s'enregistre tout seul (0,7 s après la dernière frappe,
  « ✓ Enregistré ») ; « Publier la vN » fige l'instantané (`mo_publier` : titre et au moins une étape
  exigés) ; la tablette ne lit QUE `publie`. « Modifié » = le brouillon diffère de la version publiée
  (`mo_proc_out` compare les deux) ; « Retirer des tablettes » vide `publie` ; « Dupliquer »,
  « Supprimer » (photos comprises).
- **Rangement** : quatre parties `MO_PARTIES` (Pré-ouverture · Ouverture · Opérationnel · Formation
  continue) → chapitres → procédures ; postes `MO_POSTES` (Vente, Production, Traiteur, Responsable)
  et moment `MO_MOMENTS` (avant l'ouverture, service, après chaque rush, fermeture, chaque semaine, au
  besoin) pour « Ma journée ». Semés UNE fois (`mo_semer`, drapeau `mo_seed_2026_11`) : 13 chapitres
  tirés du référentiel v25 (domaines D1–D8 et leurs FO, `MO_CHAPITRES_2026_11`) et les routines
  AC-01 / AC-02 / AC-03 EN BROUILLON (`MO_PROCEDURES_2026_11`, d'après les libellés du référentiel —
  à relire avant de publier).
- **Reprise TF Buddy** (« ↻ TF Buddy » en tête de l'écran, `POST /manuel/import-tfbuddy`,
  `mo_import_tfbuddy`) : les procédures opérationnelles du panel, LUES PAR LE COCKPIT
  (`/formation/referentiel`, `/formation/procedure?id=`, `nl_cockpit_get`), deviennent des
  BROUILLONS `TFB-<id>` (description → objectif, chaque section qui a un contenu → une étape ; les
  sections restées à « 1 » sont sautées ; chapitre déduit de la catégorie). Une procédure déjà reprise
  ne l'est pas deux fois (`source`). Rien n'est écrit dans TF Buddy.
- **Formations et guide** : les FO-01…FO-53 sont lues au Cockpit (`/formation/v25`, `mo_formations` :
  nom, paragraphe « MO §7.5 », fréquence, qui forme — le RÔLE, la parenthèse avec un nom est retirée).
  Une procédure porte ses formations (toute la procédure) ET chaque étape peut porter la sienne
  (« Pas sûr ? » sur la tablette) ; un chapitre propose les siennes en un clic (« Du chapitre : ＋ FO-02 »).
  **« Guide › » = la fiche de la formation dans le Cockpit** (`mo_guide_base` :
  `<base du Cockpit>/formation/?tablette=1#/manuel/formation/FO-xx`). Cockpit muet : les codes restent,
  sans leur nom (dit en ambre).
- **Écran** `VueManuel.tsx` (vue `manuel`, `#/manuel-operatoire[/postes|/tablettes][/<id>]`, rail
  EXPLOITATION → « Manuel opératoire » et « Tablettes », barre de commande « Manuel opératoire ») :
  · « Par partie » (A + B) : puces des parties, sommaire (chapitres ✎ / ＋, procédures en colonnes
  FIXES code 52 · titre · état 74 : Publié vN · Modifié · Brouillon), recherche dans tout le manuel ;
  l'éditeur : code, titre, état, « Aperçu tablette » (l'app elle-même en `?apercu=<id>`, brouillon lu
  par la session du CRM, dans un cadre de tablette), « Publier », ••• ; partie, chapitre, moment,
  heure, durée (somme des étapes en indice), qui, signée par, postes en puces ; objectif ; ÉTAPES EN
  CARTES (↑ ↓, photo — ＋ Photo / ✕ —, titre court, durée, consigne, point critique en ambre,
  formation de l'étape, vidéo https) ; à droite formations liées (+ « Du chapitre », « Lier une
  formation »), compétence évaluée, diffusion, « Faite aujourd'hui » (magasin · heure · signée par).
  · « Par poste et moment » (C) : la matrice procédure × poste rangée par moment et par heure (un clic
  sur un rond pose / retire le poste), formations, état ; tiroir : moment, heure, signée par, contenu,
  « Ouvrir l'éditeur › », formations, faite aujourd'hui.
  · « Tablettes » : adresse de l'app, « ＋ Tablette de magasin » (nom, boutique du Cockpit facultative,
  `GET /manuel/boutiques`), par magasin : PIN (⧉ Copier adresse + PIN, ↻ Nouveau PIN = appareils
  déconnectés), appareils connectés (Déconnecter), faites aujourd'hui, Archiver / ↺.
  Sous 1280 px le sommaire et le tiroir passent au-dessus / en dessous (`.crm-mo-*`, `styles.css`).
- **La tablette** = une app à part (`app/crm/web/manuel/index.html` → `public/manuel/`, troisième entrée
  de Vite ; `src/manuel/AppManuel.tsx`, `manuel.css` ; `public/manuel/manifest.webmanifest`,
  installable), charte de la marque (crème, encre chaude, ruby, Gotham), cibles de 44 px au moins.
  Accès = le **PIN du magasin** (`POST /mo/connexion` : essais limités comme l'app d'ouverture — 5 par
  adresse IP en 15 min, 10 par heure, 50 par jour —, jeton en `X-App-Token` + cookie `mo_app`).
  **Première page « Le plan » = la journée du magasin** (client, 4 nov. 2026 : « la première page est
  le choix du poste dans les tuiles », « que tout le monde ait toujours la structure en tête » ; un plan
  « métro » essayé puis REFUSÉ — « complètement illisible » : noms penchés, lignes croisées, ne pas le
  refaire ; trois maquettes, **B « tableau » retenu**, puis tuiles « plus Apple, plus minimaliste, dans
  le style du design system », **la 5 « typographique » retenue** ; `docs/maquettes/manuel-premiere-page/`) :
  `PlanJour` — postes en lignes, moments en colonnes (seulement ceux qui ont des procédures ; celui de
  l'horloge, `momentCourant`, marqué « Maintenant » en bordeaux et à peine teinté), chaque procédure une
  carte blanche à filet (heure, titre ; faite = grisée avec ✓), filets entre les postes, pas de cases
  grises. Tuile du poste (`TuilePoste`, `.mo-tm5`, colonne collante) : le nom en grand et léger, un petit
  trait à la couleur du poste (`COUL_POSTE`), « Ensuite : <heure> <procédure> », « x sur n » ; toucher le
  poste = « Ma journée » de ce poste, toucher une procédure = sa page. Tablette en portrait : le tableau
  défile à l'horizontale, la colonne des postes reste en place.
  « Ma journée » (C) : la ligne du poste en tête (`LigneMetro`, « Vous êtes ici » = la procédure en cours,
  sinon la première à faire), « Ligne <poste> · Changer de poste » ramène au plan ; les procédures du poste
  par moment et heure, faites (✓ heure · signée par) / en cours (étape n sur N) / à faire,
  « Commencer · Reprendre · Refaire » ; à droite recherche, les quatre parties, « Me former » (les
  formations des procédures du poste), « Nouveau dans le manuel » (publiées depuis 14 jours). « Le
  manuel » (A) : parties, sommaire, page (objectif, étapes, photos, vidéo, points critiques, « Se
  former »). Pas à pas (B) : barre d'avancement, photo, consigne en grand, point critique, durée,
  « Pas sûr ? » → la fiche de la formation de l'étape → « Ouvrir le guide de formation ↗ », « Fait,
  étape suivante », puis « Qui a fait la procédure ? » et « Signer » (`POST /mo/exec` : l'étape à
  chaque pas, `fin` + `signe` à la fin — l'équipe le voit dans le CRM). Vidéos YouTube (sans
  cookie) / Vimeo intégrées, sinon ouvertes à part. Hors connexion : la dernière lecture reste
  consultable (`localStorage`), la signature exige le réseau (dit). Relu toutes les 2 min.
  Routes publiques `/mo/*` (`mo_app_route`, AVANT l'authentification) : `connexion`, `deconnexion`,
  `etat`, `exec`, `medias/{id}` (seulement une photo citée par une version publiée).
- Routes du CRM (`manuel_route`) : `GET /manuel`, `POST /manuel/procedures`, `GET|PUT|DELETE
  /manuel/procedures/{id}` (PUT : clé absente = conservée ; code pris = 409),
  `POST …/{id}/publier | retirer | dupliquer`, `GET …/{id}/apercu`, `POST /manuel/medias`,
  `GET /manuel/medias/{id}`, `POST /manuel/import-tfbuddy`, `POST|PUT|DELETE /manuel/chapitres[/{id}]`
  (un chapitre qui contient des procédures ne se supprime pas, 409), `GET /manuel/boutiques`,
  `POST /manuel/magasins`, `PUT /manuel/magasins/{id}`, `POST /manuel/magasins/{id}/pin`,
  `DELETE /manuel/acces/{id}`. Audit : `manuel_publier`, `manuel_retirer`, `manuel_supprimer`,
  `manuel_import_tfbuddy`, `manuel_magasin`, `manuel_pin`.
- Le Manuel opératoire du Cockpit (consultant_BO, `/formation/#/manuel`) reste en place : il lit
  le panel TF Buddy ; celui du CRM est la version ÉDITÉE et diffusée aux magasins.

## Application mobile : formation des candidats franchisés (4 nov. 2026)

- Client : « un lien pour le PWA formateur (QR code pour valider sa section) et le PWA du candidat ; dans le
  rail Application mobile, un tableau des candidats, lien + QR, le lien de chaque formateur désigné avec son
  QR et leur avancement ; un clic = le rapport complet des formations et compétences acquises en PDF, la
  signature de chaque module et les photos ; les formateurs valident sur leur application avec photos, leur
  signature et celle du candidat » ; « ajouter l'e-mail, un lien par formateur » ; maquette validée.
- **Serveur** `lib/formation.php` : tables `crm_fmt_suivis` (prospect = NOM, jeton du candidat, `ajoute`),
  `crm_fmt_formateurs` (nom UNIQUE, e-mail, jeton), `crm_fmt_validations` (une par candidat et par bloc :
  formateur, points `{id: {etat: acquis|revoir, com}}`, du, au, heures, lieu, remarque, signatures PNG,
  `valide_le`), `crm_fmt_photos` (en base) — `fmt_schema`, drapeau `formation_schema_v`. Les 10 blocs =
  `formation_blocs.php` (ceux du guide v32). **Formateur d'un bloc = `formateur_<n>`** retenu pour le candidat
  (`crm_doc_valeurs`, la variable du guide : imprimé et application disent le même nom), sinon celle du réseau.
  **UN lien par formateur** (par son nom) pour tous ses blocs et tous ses candidats ; un lien par candidat.
  Candidats suivis : étape « Signature » atteinte (`proj_etape_signature`), ouverts ou abouti, + ceux ajoutés
  à la main. Routes CRM : `GET /formation/suivi`, `POST /formation/suivi` {prospect}, `PUT /formation/formateur`
  {prospect, bloc, nom, email?}, `POST /formation/envoyer` {role c|f}, `POST /formation/nouveau-lien`,
  `POST /formation/rouvrir` {prospect, bloc} (validation et signatures retirées, photos gardées),
  `GET /formation/rapport?prospect=&dl=`, `GET /formation/photo?id=`. Publiques (jeton, AVANT
  l'authentification) : `GET /formation-app/vue?t=`, `GET|POST|DELETE /formation-app/photo`,
  `POST /formation-app/valider` (tous les points, ≥ 1 photo, deux signatures ; un bloc validé = 409, verrouillé),
  `GET /formation-app/rapport?t=` (candidat). Un formateur n'écrit QUE sur ses blocs. Rapport PDF
  (`fmt_rapport_html` → `docpdf_rendre`) : synthèse, puis par bloc points, remarque, photos (recadrées par GD),
  signatures — dans la langue du candidat (FR / NL, textes fixes `fmt_t`). E-mails des liens : textes fixes
  FR / NL. Effacement RGPD, recommencer et renommage suivent (`crm_fmt_*`).
- **Phase, bloquante, 5 pôles** (client, 4 nov. 2026 : « pré-ouverture, à l'ouverture ou en continu » ;
  « remplacer le niveau Débutant → Expert par réussi ou pas, et si c'est bloquant ou pas » ; « finition,
  respect de la fiche technique, rapidité, propreté — les 5 pôles à noter à chaque formation, puis un petit
  graphique type spider » ; maquettes validées, « ok fais le tout »). Chaque compétence porte une **phase**
  (`pre` · `ouv` · `con`), **bloquante** oui / non (doit être réussie pour l'attestation) et **notée sur les 5
  pôles** oui / non. Défauts (`formation_blocs.php`, GÉNÉRÉ) : blocs 1-9 pré-ouverture, 10 ouverture, 11
  continu ; bloquantes = pré-ouverture et ouverture ; pôles = blocs 6, 7, 8, 9, 10 (hygiène, production,
  vente, stage, mise en route). Réglages du CRM : `formation_referentiel` (`{id: {phase, bloq, poles}}`,
  seulement les écarts), noms des 5 pôles FR / NL `formation_poles` (défaut Finition · Respect de la fiche
  technique · Rapidité · Propreté · **Organisation** — choix du client, 5 nov. 2026 ; NL Afwerking ·
  Naleving van de technische fiche · Snelheid · Netheid · Organisatie ; un réglage resté sur l'ancien
  « Autonomie » suit d'office), repère du réseau
  `formation_repere` (4 / 5 par défaut, pointillés des graphiques, 0 = aucun) — `GET|PUT
  /formation/referentiel` {items, nomsPoles, repere}. Le formateur dit **Réussi / Pas réussi** et, si la
  compétence le demande, note les 5 pôles de 1 à 5 (exigés) ; un point garde `reussi`, `poles`, `bloq`,
  `phase`, `etat` (`fmt_etat_point`, `fmt_bloq_de` — un réglage changé ensuite ne réécrit pas une
  validation ; les validations d'avant, par niveau ou Acquise / À revoir, gardent leur état). Les pôles
  n'entrent pas dans l'attestation : une appréciation. **Graphique « spider »** : `fmt_spider_svg`
  (serveur, en image data: dans le PDF ; un nom long passe sur deux lignes) et `Spider` (application, en
  direct pendant la notation, « Mon profil » du candidat) ; moyennes `fmt_moyennes`.
- **Attestation de fin de formation initiale** (client : « à la fin du cursus, imprimer la preuve que le
  candidat est passé par toutes les étapes et maîtrise toutes les compétences » ; « avec le détail de chaque
  formation et compétence, photos, note du formateur ») : `fmt_etat_formation` — achevée quand chaque bloc qui
  porte une compétence pré-ouverture / ouverture est validé et signé et que chaque compétence BLOQUANTE est
  réussie ; une non bloquante est comptée, pas exigée, comme la formation continue (« 3 / 10 »). `fmt_attestation_html` (FR / NL, langue du
  candidat) : n° `AF-<année>-<mmjj de la dernière validation>-<initiales>`, texte d'attestation (période,
  heures), 1 · parcours (phase, bloc, formateur, dates, x/y, signatures en vignettes), 2 · compétences par
  phase (bloquante, résultat, moyenne des pôles, validée le · par), « Profil du Franchisé » (spider de toutes
  les formations notées), 3 · formation continue, « Fait à … », cases de signature
  Franchiseur (`franchiseur_representant`) et Franchisé ; puis, dans le MÊME PDF, le rapport détaillé
  (par bloc : spider du bloc, puis chaque formation et compétence avec description, code, phase, bloquante,
  résultat, les 5 notes et leur moyenne — colonnes de pôles seulement si le bloc en a —, commentaire ;
  remarque du formateur, photos, signatures). `GET /formation/attestation?prospect=` (CRM) et
  `GET /formation-app/attestation?t=` (candidat) ; pas achevée = 409 avec ce qui manque.
- **CRM** : onglets « Candidats · N » / « Compétences · 45 » ; Compétences = puces par phase, recherche,
  export CSV, « ⚙ Les 5 pôles » (noms FR / NL, repère), par compétence la phase (liste à la couleur de la
  phase), deux interrupteurs « Bloquante pour l'attestation » et « Notée sur les 5 pôles », « ↺ » =
  référentiel ; enregistré au clic. Ligne candidat : « Rapport PDF » + « Attestation » (grisée avec ce qui
  manque au survol). Application : Réussi / Pas réussi (commentaire si pas réussi), 5 pôles de 1 à 5 et leur
  spider ; candidat : « Mon profil (5 pôles) », blocs rangés par phase, « Mon attestation de fin de formation ».
- **Application** (`web/formation/index.html` → `public/formation/`, `src/formation/AppFormation.tsx`,
  `formation.css` sur la charte de `app.css`, manifest + `sw.js` sans cache) : `#f=<jeton>` formateur — ses
  candidats et ses blocs (« à valider » / ✓ date), puis la fiche du bloc : dates, heures, lieu, chaque point
  Acquise / À revoir (+ commentaire), remarque, photos (réduites à 1280 px JPEG), signature du formateur et
  du candidat au doigt, « Valider le bloc » grisé avec sa raison ; `#c=<jeton>` candidat — « n/10 », blocs et
  formateurs, « Mon rapport de formation (PDF) ». Jeton gardé sur l'appareil (application installée). FR | NL.
- **Lien du candidat = son rétro-planning** (client, 6 nov. 2026 : « Candidat ne donne pas le bon lien pour le rétro-agenda
  lié à leur emplacement » ; « le code QR doit apparaître dans l'annexe rétro-agenda du contrat ») : la colonne « Rétro-planning
  & agenda » d'Application mobile donne le LIEN DIRECT de l'app du countdown du dossier (`cdn_lien_direct` = `/app/#pin=<PIN>`,
  `retro` de `fmt_suivi`), son QR, ✉ (= l'envoi d'accès du countdown, e-mail + SMS), PIN et date d'ouverture dessous, « ↻ Nouveau
  PIN » dans le QR agrandi ; sans countdown : « Créer le countdown › ». L'app (`AppOuverture.tsx`, `PIN_LIEN`) lit `#pin=`, se
  connecte d'office et retire le PIN de l'adresse (lien périmé : une session ouverte reste valable, sinon l'écran du PIN). L'e-mail
  et le SMS d'accès citent ce lien direct (`{lien}`). Le lien de l'application de FORMATION passe dans la ligne dépliée. **Annexe 1
  du Guide pré-ouverture** (« Rétro-planning de l'ouverture », `data-guide="retroplanning"`) : en tête, le QR du lien direct
  (`gd_html` : `<img data-qr="…">`, dessiné en GIF data: par `poserQr`, `api.ts`, à la lecture de `/guides/html` — wkhtmltopdf ne
  lit pas un SVG intégré), « Votre rétro-planning sur votre téléphone », adresse et PIN ; seulement quand l'adresse publique du
  CRM est connue. FR + NL.
- **L'app du franchisé = deux onglets, paramètres à part** (client, 6 nov. 2026 : « dans l'application, 2 onglets : 1. le
  rétro-agenda, 2. les compétences à signer via les formations par les formateurs ; bien séparer les paramètres et les
  agendas ») : `AppOuverture.tsx` — barre du bas **Rétro-agenda** (sous-onglets Frise · Agenda · Documents en `.seg` sous
  l'en-tête) · **Compétences** (`Competences` → `GET /app/formation` : `fmt_vue_candidat`, la MÊME vue que l'application de
  formation `#c=` — composant `VueCandidatFormation` exporté d'`AppFormation.tsx`, `formation.css` chargé par l'app — blocs
  par phase, formateurs, validations, profil, rapport et attestation par le jeton de formation du candidat, rendu avec la
  vue). La signature des blocs reste dans l'application des FORMATEURS. **Paramètres** (contact du consultant, rappels,
  langue, déconnexion ; l'ancien onglet Contact) : bouton à droite de l'en-tête, page à part avec « ‹ Retour ».
- **Assistant « Créer l'application »** (client, 6 nov. 2026 : « Pas encore de countdown — Créer le countdown › : il faut un
  assistant qui demande toutes les données nécessaires pour créer l'application, le PIN et le lien QR code » ; maquette en
  quatre étapes validée, « parfait, allons-y, code tout ») : « Créer l'application › » dans Application mobile ouvre
  `AssistantApplication.tsx` (z-index 250, Échap = confirmation, plein écran au téléphone `.crm-aa-*`), aperçu du téléphone à
  droite. 1 · Le dossier : candidat, emplacement (`oppId`, celui de la fiche d'office), nom affiché (« L'Atelier By <ville> »),
  langue de l'app FR · NL · EN, e-mail et mobile qui recevront l'accès (fixe signalé) · 2 · L'ouverture : date (les points du
  modèle datés depuis elle — `jAvant` SIGNÉ : -120 = J-120 —, « déjà passé » signalé), consultant référent (équipe active),
  e-mail et téléphone affichés dans les Paramètres de l'app · 3 · Les formateurs : un par bloc (liste des formateurs connus,
  leur e-mail repris), « Envoyer leur lien » · 4 · L'accès : PIN réservé (`GET /countdown/pin-libre`, le serveur le garde
  s'il est toujours libre, sinon un autre — dit), lien direct, QR (« ⬇ QR code (PNG) », « 🖨 Fiche d'accès A4 » : logo, QR,
  PIN, adresse, dans la langue de l'app), e-mail et SMS tels qu'ils partiront (`GET /countdown/apercu-acces`). RIEN n'est créé
  avant « Créer l'application et envoyer l'accès » / « Créer sans envoyer » : `POST /countdown/projets` {prospect, oppId,
  nom, ouverture, consultant, contactEmail, contactTel, lang, pin} (`cdn_projet_creer` + `$o`, rend `pin`, `lien`), formateurs
  changés (`PUT /formation/formateur`), accès (`POST /countdown/projets/{id}/acces` {email, tel, mail, sms}), liens des
  formateurs ; écran final = ce qui est fait ou pas, QR et PIN réels.
  **Les points de CE dossier** (client, 6 nov. 2026 : « toutes les listes avec la possibilité de mettre un ✗ ou un ✓ (déjà
  fait) avec une note — tous les dossiers sont différents, les candidats ne doivent pas perdre de temps sur des points non
  nécessaires » ; maquette A « tableau par ligne » retenue) : l'étape 2 liste TOUS les points du modèle (sauf le jalon
  d'ouverture) par ligne (Administration, Aménagement…), colonnes FIXES date · J- · point · qui · état 142 (« ✓ Fait » /
  « ✗ Non », un second clic remet à faire) · note 220 ; « tout ✓ · tout ✗ · tout à faire » par ligne ; compteurs (points du
  modèle · à faire dans l'app · ✓ · ✗), filtres et recherche ; un point à faire déjà passé est signalé. Création : `etats`
  {id du point du modèle: {e: 'v'|'x', n}} → ✓ = `statut` done (fait le, par, la note visible dans l'app), ✗ = **`statut`
  'na'** (« Pas nécessaire », `CDN_STATUTS`) : le point reste dans le countdown du CRM (grisé, remis à faire depuis la liste
  de statut) mais il est HORS de l'app (`cdn_projet_out` $app), des rappels et retards (`cdn_passe`), des chiffres et tâches
  (`cdn_projets`) et du rétro-planning du Guide pré-ouverture (`gd_html`) ; l'app ne peut pas poser 'na'.
  **Qui fait l'action, point par point** (client, 6 nov. 2026 : « même si c'est déjà décidé, pouvoir choisir avec une drop
  list qui fait l'action, et si c'est un consultant, une drop list des consultants ») : colonne « Qui » de l'étape 2 = liste
  Franchisé · L'Atelier By · Ensemble (celui du modèle d'office, en bordeaux quand il est changé) et, pour L'Atelier By /
  Ensemble, dessous la liste des consultants actifs (d'office = le consultant du dossier, en gris). `etats` porte aussi
  `r` (resp) et `c` (consultant) ; colonne **`crm_cdn_points.resp_nom`** (`cdn_schema_v` = 4 ; NULL = le consultant du
  dossier, qui suit donc un changement de consultant), `respNom` dans `cdn_point_out`, `PUT /countdown/points/{id}`
  {resp, respNom} (Franchisé efface le nom ; journal « a confié à … »). Écran Countdown : colonne Responsable de 150 px =
  une liste « Franchisé · L'Atelier By · L'Atelier By · <consultant> · Ensemble · Ensemble · <consultant> ». App du
  franchisé et e-mail « en retard » : « L'Atelier By · Pierre » (`cdn_resp_libelle`, `respDe`). `crm_cdn_projets.lang`, `contact_email`, `contact_tel`
  (`cdn_schema_v` = 3) : langue de l'app et contact affiché (sinon la langue de la fiche, l'adresse du compte du consultant).
  Message d'accès (`cdn_textes`, FR / NL / EN, `cdn_vars_acces`) : rétro-planning ET formation, lien DIRECT, PIN, signé du
  consultant ({moi}, SMS {moip}).
- **CRM** Suivi Candidat Franchisé → **Application mobile** (`VueAppMobile.tsx`, vue `appmobile`,
  `#/application-mobile`, barre de commande) : par candidat — copier / ✉ / QR de son application, avancement,
  « ▸ N/10 formateurs », « Rapport PDF » ; déplié, par bloc : formateur (liste des formateurs connus), e-mail
  (vaut pour tous ses blocs), copier / ✉ / QR de SON lien, validation (« ✓ date · acquis/total », « Rouvrir »,
  « en attente », « formateur à désigner »). QR agrandi (Échap) : copier, « ↻ Nouveau lien » (l'ancien ne
  marche plus). « Ajouter un candidat… » pour un dossier pas encore signé. QR dessinés dans le navigateur
  (`qrcode-generator`).

## Examens théoriques des candidats franchisés (26 nov. 2026)

- Client : « créer les examens théoriques concernant la marque et les autres thèmes de ce que le franchisé doit savoir avant
  d'ouvrir ; en faire une routine, car ça va évoluer » ; maquette validée (`docs/maquettes/examens-theoriques/`, candidats
  franchisés seulement) ; barème accepté : 80 % par thème, 100 % sur les questions bloquantes, deux essais ; le consultant
  ouvre l'examen final ; rapport mensuel à Sam et Pierre.
- **Les questions vivent dans le portail de formation** (Cockpit, `formation/src/examens.php`, tables `for_exam_*`, écran
  Portail de formation › Examens théoriques `#/rfexamens`) : dix thèmes (MAR marque · CON contrat · HYG hygiène · PRO
  produits · VEN vente · FID fidélité · GES gestion · PER personnel · OUV ouverture/fermeture · OUT outils ; 10 questions
  tirées, seuil 80 %), une question = type (qcm · vf · multi · situation), énoncé et explication FR / NL, réponses, SOURCE
  (contrat · standard · programme de fidélité · guide · autre) et bloquante. Rien n'entre dans un examen sans être VALIDÉ
  là-bas ; la première banque (189 questions, français seulement) y est en BROUILLON. Contrat :
  `consultant_BO/shared/docs/contrat-api.md` § Formation · Examens théoriques.
- **La routine** : chaque question validée garde l'empreinte de sa source ; la relecture mensuelle (cron du Cockpit,
  06:20, une fois par mois) passe « à revoir » toute question dont la source a changé (elle quitte l'examen jusqu'à sa
  revalidation), fait proposer par l'IA de nouvelles questions en brouillon et envoie le rapport aux adresses réglées sur
  l'écran. Sources lues ICI par le Cockpit (jeton de service, avant l'authentification) : `GET
  /v1/integration/recrutement/sources-examen` (`exm_sources_contrat` : les articles du contrat de franchise `dip-annexe-7`
  avec les conditions du réseau — clés « 8.2 », « 4.5.2 »… —, l'annexe 17 et l'annexe 18) ; statistiques `…/examens-stats`
  (`exm_stats` : par question posée / réussie, entraînements et final ; dossiers ouverts / réussis).
- **CRM** `lib/examens.php` : la banque est LUE au Cockpit (`GET /formation/examens/banque`, jeton de service, copie de 30
  min dans `crm_nl_cache` ; seuls les thèmes qui ont des questions validées y sont) ; tables `crm_exam_ouverture` (prospect
  = NOM, ouvert le / par, essais — 2 —, fermé) et `crm_exam_passage` (mode entrainement · final, essai, thème, langue,
  questions tirées avec l'ordre mélangé des réponses, réponses, résultat, réussi, début, fin). **Tirage, correction et
  résultat côté serveur** : le téléphone ne reçoit jamais une bonne réponse avant d'avoir répondu (`exm_vue_passage`).
  Thème réussi = score ≥ seuil ET aucune bloquante ratée ; examen réussi = tous les thèmes ; un thème réussi le reste ;
  l'essai 2 ne reprend que les thèmes à refaire, sans reposer une question déjà posée ; un passage commencé reprend tel
  quel. Chaque essai final pose une note au fil de la fiche (étiquette « Examen théorique »).
- **Application du candidat** (`/app/examen*` dans `app_route`, session du countdown ; `src/app/Examen.tsx`) : onglet
  Compétences → « Formations | Examen théorique » ; s'entraîner par thème (libre, non noté, corrections et explications
  avec leur source) ; l'examen final (fermé tant que le consultant ne l'a pas ouvert) : questions une par une, réponses
  gardées sur l'appareil, résultat par thème et ce qu'il faut relire (le détail des réponses reste au dossier). FR | NL
  (une question sans NL complet reste en français).
- **Consultant** : Candidats franchisés › Pack et examen › Examen et renouvellements — colonne FIXE « Examen théorique »
  (190 px, `Theorique`, `VueGuides.tsx`) : « Ouvrir l'examen », essais, « ✓ réussi le … », « ＋ 1 essai » après deux échecs
  (`POST /examens/ouvrir` {prospect, fermer}, `POST /examens/essai`, `GET /examens/dossier`). Règle d'étape `theorique`
  (`guides_regles`, allumée d'office) : valider l'étape « Journée test & examen » exige aussi l'examen théorique réussi
  (`gd_etat` → `theorique`, `raisonGuides`). L'attestation de fin de formation porte une ligne « Examen théorique : réussi
  le … (1er essai) — thèmes et scores ».
- **Version néerlandaise des 189 questions** (client, 12 déc. 2026 : « traduis les 189 questions en néerlandais belge ») :
  énoncés, réponses et explications traduits en néerlandais de Belgique (vocabulaire du contrat NL : Franchisegever,
  PID, instapvergoeding, merkvergoeding, FAVV, kasticket…) et écrits UNE fois dans `for_exam_question` par le workflow
  « Examens — néerlandais » (`examens-nl.yml`, `tools/examens-nl.php`, traductions dans
  `tools/fixtures/examens-nl-2026-12.json`, mode dans `tools/examens-nl.mode`) : seulement là où le français est encore
  celui traduit et le champ NL vide ; ni statut ni version touchés. Fait le 12/12/2026 : 189 questions, 1 080 champs.
  Les questions restent en BROUILLON : à relire et valider dans le portail de formation. Le fichier de départ du
  Cockpit (`formation/data/formation/examens/questions.json`, lu seulement par une base vide) n'a pas la NL.
  Contrôle des supports de formation : workflow « Formation — langues » (`tools/diag-formation-langues.php`).
- **Les 189 questions VALIDÉES** (client, 12 déc. 2026 : « valide les 189 questions dans le portail de formation ») :
  workflow « Examens — valider » (`examens-valider.yml`, `tools/examens-valider.php`, mode dans
  `tools/examens-valider.mode`) — la MÊME règle que « Valider » du portail (`wr_ex_statut` : contrôle `exManque`, statut
  `validee`, empreinte de la source : article du contrat rendu par `exm_sources_contrat`, contenu FR du standard ; fidélité,
  guide et autre sans empreinte, comme le portail tant que la route du programme de fidélité manque). Fait le 12/12/2026 :
  189 validées (10 bloquantes), 136 sources suivies par la relecture mensuelle (68 contrat, 68 standards) ; 5 citent les
  ANCIENS codes CHK-WKL-004 / 005 (Q-HYG-011, Q-OUV-009, Q-OUV-014, Q-OUV-016, Q-PER-011) et ne sont pas suivies : ces
  check-lists sont bien dans le portail, renumérotées par le classement des check-lists (`checklists_codes.php`, « ex ») —
  CHK-WKL-004 = 1.4.01 « Fermeture de la boutique » (id ferm-quot, v1.5), CHK-WKL-005 = 1.2.02 « Moments calmes » (id calmes,
  v2.2). Repointer ces 5 questions (source, libellé, code cité dans l'explication FR / NL, empreinte) : workflow « Formation —
  check-lists CHK-WKL » (`tools/checklists-wkl.php`, mode `repointer` dans `tools/checklists-wkl.mode`) — fait le 12/12/2026 : 5 repointées, empreinte
  posée, version inchangée ; plus aucune question aux anciens codes. `valide_par` = « Siège — validation groupée (12/12/2026) ».

## Français et néerlandais bien séparés dans les documents (26 nov. 2026)

- Client : « bien séparer le français et le néerlandais dans tous les documents ». Les modèles eux-mêmes (DIP, contrats,
  guides : `body` / `body_nl`) et leurs valeurs par défaut NL étaient déjà propres ; le français passait par ce que la
  génération insère depuis le RÉFÉRENTIEL, qui n'a souvent qu'une version française : compétences, catalogue, plans,
  évaluations TF Buddy, « qui forme quoi » (module Formations), sections et points du Guide pré-ouverture, intitulés des
  points du countdown (rétro-planning), noms des bons de fidélité, postes du budget (annexe 11), noms de province.
- **Une seule règle, `doc_nl($fr)`** (`lib/formation.php`) : dans un document NL, un texte du référentiel sans NL prend sa
  traduction connue (`crm_translations` : relue, sinon « ia » ; lecture par lot `doc_nl_charger`), jamais d'appel à l'IA
  ici. Sans traduction, le français reste (un texte n'est jamais retiré) mais il est NOTÉ (`doc_nl_manquants`) :
  `fmt_blocs` complète les champs NL des blocs (`fmt_blocs_nl`), et chaque repli « sinon le français » des
  `fmt_*_html`, de `gd_html` (`gd_dans`) et de `gd_fidelite_html` passe par `doc_nl`. `GET /formation/referentiel` rend
  `manquantsNl`, `GET /guides/html?lang=nl` rend `manquants`.
- **Générer** (document NL) : bandeau ambre « ⚠ N textes du référentiel (formations, countdown, fidélité, budget) sans
  néerlandais : en français dans le document » + `TraductionsModele` sur ces textes (contexte `documents` :
  `tr_contexte('documents')`, trois copies de `traduction.php`) — « Traduire les manquants » (IA) ou les écrire et
  « relue », puis **« ↻ Recomposer »** (relit le référentiel et le guide, `relireRef`). Les postes du budget sans NL
  (`budSansNl`) y figurent aussi.
- **Traductions fournies** `DOCS_NL_2026_11` (`doc_nl_semer`, origine « ia », à relire ; jamais par-dessus une
  traduction ; drapeau `docs_nl_2026_11` = empreinte de la liste : une liste complétée pose ses nouveaux textes) : les 52
  points du modèle du countdown et leurs notes, les bons des quatre saisons du programme de fidélité, la famille
  « Standards expérience client » du module. Province d'un document NL : `provinceDans` (`cpBelgique.ts` :
  Waals-Brabant, Henegouwen, Luik…) — carte de l'annexe 1 et « Le point de vente en bref ».
- **Évaluations TF Buddy** (Guide des formations, § 7) : la description d'une évaluation s'arrête avant ses notes
  internes (« Pourquoi : … », « Responsable : … » — jamais un nom ni une note interne dans un guide remis au franchisé,
  en FR comme en NL) ; les 30 descriptions relevées en production et « Gestion de trésorerie » ont leur NL de Belgique
  dans `DOCS_NL_2026_11` (DLC = « uiterste consumptiedatum », viennoiserie = « koffiekoek », kasticket…).
- **Conditions du réseau** : reprise `crm_conditions_be_2026_11()` (après `crm_conditions_unites_2026_11`, drapeau et
  bilan du même nom, ancien état `conditions_be_avant_2026_11`) — `formation_cessionnaire.nl` « 1 (één) maand », n° KRS et
  nom de domaine recopiés en `.nl`, et deux valeurs mal lues dans le certificat corrigées seulement si elles valent
  encore la valeur relevée : `marque_office` = l'EUIPO (FR / NL ; pas le titre de l'extrait), `marque_titulaire` =
  « ASIMA SPÓŁKA Z OGRANICZONĄ ODPOWIEDZIALNOŚCIĄ » (lettres polonaises perdues à la lecture du PDF).
- Restent en français, et c'est dit ailleurs : une Condition du contrat sans version `.nl` (bandeau « réseau · FR »),
  une pièce jointe sans fichier NL (« version française »), un modèle sans `body_nl`. Les thèmes de semaine du
  programme de fidélité ne s'écrivent pas en NL (le module n'en a pas).
- Diagnostic des données → `tools/diag-langues.php` : textes du référentiel sans NL, intitulés du countdown sans NL,
  modèles sans version NL ou dont une ligne a l'air de l'autre langue, Conditions du contrat sans `.nl`, pièces jointes
  seulement en français — sans donnée personnelle.

## Recherche globale : tout le CRM, n'importe quel morceau de phrase (6 nov. 2026)

- Client : « retravailler la barre de recherche, que je puisse retrouver n'importe quel morceau de phrase ou titre
  dans l'entièreté du CRM ». Le champ du rail = **`RechercheGlobale.tsx`** (remplace l'ancien menu de 8 sortes).
- **Règle** : la saisie est découpée en mots ; un résultat contient TOUS les mots, dans n'importe quel ordre, dans
  n'importe quel champ de la ligne ; accents et majuscules ignorés (collation `utf8mb4_unicode_ci`) ; la phrase
  exacte passe devant. 8 résultats au plus par source (« · les premiers » quand il y en a d'autres).
- **Serveur** `lib/recherche.php` (`GET /search`, `crm_search`) — sources : candidats (identité, coordonnées, lieu,
  CP, localité, adresse, statut, motif et note d'arrêt, état civil) · notes du fil · e-mails et SMS (objet, TEXTE,
  adresses, étiquettes ; rattachés à la fiche par le nom ou l'adresse) · rendez-vous · rappels · réponses aux
  questionnaires · documents générés ou déposés (nom ET texte ; la dernière version seulement) · modèles (FR + NL) ·
  étapes (nom, e-mail, SMS, relance, cases) · questionnaires (questions, aides, choix) · emplacements · dossiers
  d'implantation · agences, contacts et biens · registre légal · newsletters (types et éditions : textes des blocs) ·
  countdown (points des dossiers et du modèle) · campagnes · fichiers · leads Meta (réponses comprises, sauf effacés)
  · assistant expansion · formateurs. Une table absente est passée en silence. Chaque résultat : `title`, `sub`,
  **`extrait`** (texte sans HTML, placé là où les mots cherchés sont les plus proches — `rech_extrait`, `rech_plat`),
  **`lien`** (`#/…` de `route.ts`, `impl:<id>` = l'assistant du dossier d'implantation, `#candidat=…&form=` = la fiche
  et ses réponses) et **`cand`** (la fiche à ouvrir, par son nom).
- **Écran** : les TITRES des écrans du rail, des rubriques et sous-menus des Paramètres et des réglages
  (`INDEX` de `SettingsGuide.tsx`) sont cherchés dans le navigateur (`ecransCherchables`, App) et viennent en tête
  (« Écrans et réglages »). Panneau de 640 px rendu dans `<body>` (le rail coupait ce qui dépassait), groupé par sorte
  (titres en capitales 10 px, pas de badge), mots surlignés (`Surligne`, accents ignorés), ↑ ↓ / Entrée / Échap,
  seule la dernière réponse compte (frappe rapide). Un résultat ouvre la fiche (`cand`), sinon son lien
  (`openResult`, App : `location.hash` → `appliquerRoute`).
- **Corrigé au passage** : l'adresse se figeait dès qu'une fiche ouverte l'écrivait (`?candidat=`) quand on n'était
  pas arrivé par un lien de fiche — `deepDone` ne passait jamais à vrai ; cliquer un autre écran laissait l'ancienne
  adresse. Le drapeau est posé dès le premier passage, lien ou pas.

## Guides, Manuel du réseau et Tablettes : dans le portail de formation (6 nov. 2026)

- Client : « Guides, Exploitation (Manuel du réseau, Tablettes) doivent sortir complètement pour aller dans le
  portail de formation » — le portail **Formations** du registre des quatre portails (`consultant_BO/docs/PORTAILS.md` :
  dossier `formations/`, « module Formation sorti du cockpit », préfixe `frm_` ; il absorbera `crm_mo_` et `crm_fmt_`).
  Tant que ce dossier n'existe pas, le portail = le module Formation du Cockpit (`mo_guide_base()`, rendu par
  `GET /settings` en `portailFormation`).
- **Rail** : plus de groupe EXPLOITATION ni d'entrée « Guides » ; SUIVI CANDIDAT FRANCHISÉ finit par **« Portail de
  formation ↗ »** (nouvel onglet, `ouvrirPortailFormation`, App ; adresse inconnue = message qui renvoie à Paramètres ›
  Données du réseau › Cockpit). Barre de commande : « Portail de formation ↗ » (`goto-portail`) ; « Compétences ↗ »
  d'Application mobile ouvre `#/rfform` du portail.
- **Retirés du CRM** : l'écran du Manuel du réseau (`VueManuel.tsx` supprimé, styles `.crm-mo-*` / `.crm-mr-*`
  retirés) — un ancien lien `#/manuel-du-reseau[/tablettes]` montre une carte « Dans le portail de formation » et
  « Ouvrir le portail de formation ↗ » ; les onglets « Guide pré-ouverture » et « Formations et compétences » de
  Guides (lecture du Cockpit, `.crm-gd-pre` / `.crm-gd-fmt`). Les routes serveur de lecture restent (le Guide
  pré-ouverture et le Guide des formations générés pour un dossier, l'application des formateurs et l'attestation les
  lisent toujours).
- **Ce qui est propre au dossier reste au CRM** : les onglets « Par dossier » (qui fait quoi, pack de signature,
  formateurs, équipe) et « Examen et renouvellements » deviennent **Candidats franchisés › « Pack et examen »** (troisième
  bouton de la bascule, `VueFranchises` props `pack` / `onPack` / `packContenu` ; `VueGuides` ne rend plus que ces deux
  onglets). Adresse inchangée : `#/guides`, `#/guides/examen` ; l'entrée « Candidats franchisés » du rail est active.

## Guides : par dossier, guide pré-ouverture, formations, examen (5 nov. 2026)

- **Depuis le 6 nov. 2026** : Guide pré-ouverture et Formations et compétences ne sont plus dans le CRM (portail de
  formation) ; « Par dossier » et « Examen » sont dans Candidats franchisés › « Pack et examen » (section précédente).

- Client : « réorganiser ou rajouter un assistant : quand le candidat signe son DIP, quelles sont les étapes,
  les liens, quels seront ses formateurs ; quand il signe son contrat, qui doit faire quoi, avec les annexes en
  PDF » ; maquette des 4 écrans validée (« 1 oui 2 oui 3 propose » : règles d'étape OUI, équipe formée OUI par
  défaut, critères « Réussi si… » proposés par nous). Rail SUIVI CANDIDAT FRANCHISÉ → **Guides**
  (`VueGuides.tsx`, vue `guides`, `#/guides[/pre-ouverture|/formations-et-competences|/examen]`, barre de
  commande « Guides »). Serveur `lib/guides.php` (`guides_route`, routes `/guides*`), tables `crm_gd_equipe`,
  `crm_gd_recyclages`, `crm_gd_rappels` ; réglages `guide_preouverture`, `guides_regles`,
  `formation_blocs_heures`, `guides_passe_le`.
- **Par dossier** : liste des dossiers (DIP ou contrat), puis deux tableaux à colonnes FIXES (Quand · À faire ·
  Qui · Documents PDF · Lien · État) — ① DIP (remise, 31 jours, formateurs à désigner) ② Contrat (pack de
  signature, guides, countdown + PIN, application de formation, blocs validés, démarches, équipe, journée
  test, ouverture) ; puces Qui (Franchisé · L'Atelier By · Ensemble · Formateurs). TOUT est déduit (documents
  générés `gd_docs`, countdown, formation, équipe). À droite : **Pack de signature** (`POST /guides/pack` :
  aperçu puis e-mail dans SA langue — contrat signé, guides, accès countdown, lien de l'application —, SMS
  facultatif ; étiquettes « Pack signature, Guides »), **ses formateurs** (lien, QR, envoi ; `envoye_le` sur
  `crm_fmt_formateurs`), **son équipe** (collaborateurs, profil, plan validé).
- **Guide pré-ouverture** — **EN LECTURE depuis le 06/11/2026** (édité dans le Cockpit, voir « Manuel du réseau lu
  depuis le Cockpit ») : sections (FR | NL), points (qui, échéance J-, preuve), « ＋ ajouter » un point au modèle du
  countdown (`POST /guides/countdown`, `gd_cdn_ajouter` : modèle ET countdowns ouverts — reste au CRM), « Annexe 2 · à
  trancher » = les lignes « [À CONFIRMER] » de l'annexe 2 (`gd_a_trancher`), « Générer le guide + 2 annexes » pour un
  dossier (ses dates). Avant : sections à glisser, « ↺ » = défaut (`GD_SECTIONS_DEFAUT`), réglage `guide_preouverture`.
- **Formations et compétences** (l'onglet Compétences d'Application mobile y a DÉMÉNAGÉ — « Compétences › »
  y mène) — **EN LECTURE depuis le 06/11/2026** (édité dans le Cockpit) : blocs (heures prévues), par compétence
  « Réussi si… » FR/NL (proposé tant qu'il n'est pas accepté ou réécrit), phase, bloquante, 5 pôles, renouvellement
  (mois), fiche technique et vidéo (https), profils, noms des 5 pôles et repère. Avant : édités ici, stockés dans
  `formation_referentiel` (seulement les écarts), `formation_blocs_heures`, `formation_poles`, `formation_repere` —
  devenus le repli. L'application du formateur montre « Réussi si… », la fiche, la vidéo et le renouvellement sous
  chaque compétence ; les fiches imprimées du guide « Réussi si : ».
- **Examen et renouvellements** : règles (`guides_regles`, `PUT /guides/regles`) — étape « Journée test &
  examen » : valider exige le bloc 10 validé, ses bloquantes réussies ; étape « Ouverture » : l'attestation
  délivrée et (règle « équipe ») chaque collaborateur au plan validé. Appliquées sur la fiche
  (`raisonGuides`, lues par `bloqueFeuille` : « Valider l'étape » grisé avec sa raison ; `GET /guides/etat`).
  Tableau par candidat ; renouvellements (`gd_renouvellements` : compétence à renouveler N mois après sa
  validation), « ✓ Renouvelée » (`POST /guides/recyclage`) ; `gd_passe` (cron, une fois par jour) prévient le
  candidat et l'équipe 30 jours avant.

## Renvoyer un questionnaire au candidat (fiche → Questionnaires)

- Client, oct. 2026 (capture de l'onglet Questionnaires, questionnaires « en
  attente ») : « rajouter pour les questionnaires : renvoyer au candidat (mail +
  SMS) ». « ↻ Renvoyer » à côté de « 📞 Remplir avec le candidat » →
  `RenvoiQuestionnaire.tsx` (z-index 255, Échap = elle seule) : son lien
  nominatif (`formPublicLink`, le `#q=` de l'e-mail d'étape), cases E-mail
  (adresse) et SMS (mobile ; grisés avec leur raison : pas d'adresse — le lien
  en dépend —, pas de numéro, fixe, non connecté), textes FIXES dans sa langue
  (`quest.objet`, `quest.corps` / `quest.corps.court`, `quest.sms`,
  `langue.tsx`) modifiables, compteur `coutSms`, « ⚠ » si le lien a été effacé
  du texte. Le nom du questionnaire n'est cité que traduit (sinon « notre
  questionnaire »). E-mail par `POST /messages`, SMS par `POST /sms` (fil, copie
  de supervision, accusé), étiquettes « Questionnaire, Renvoi ».

## L'espace candidat n'existe plus (oct. 2026)

- Client : « créer un accès spécifique — l'espace candidat n'existe plus » ;
  « Oui, tout retirer ». Retiré : le compte ouvert à l'arrivée d'un lead
  (`fl_enregistrer_lead`, `fl_premier_mail` — `fl_compte_creer` n'est plus
  appelé), le bloc d'accès et le mot de passe des e-mails (`lead_fill` côté page
  franchise, `sendStageEmail` côté CRM : une ligne qui cite `{acces_portail}`
  `{portail}` `{login}` `{mdp}` `{lien_direct}` disparaît, les modèles et leurs
  traductions ne sont pas réécrits), la case « Lien vers l'espace candidat »
  (`directLink`) de l'étape, les variables de l'éditeur, les blocs Paramètres
  « Sections de l'espace candidat », « Vidéothèque » et « Documents du portail »
  (l'onglet s'appelle « Page franchise »), la visibilité « Candidats du lieu »
  des Fichiers, le bouton « Se connecter » de la page franchise et sa fenêtre
  « Votre espace candidat est créé » (`POST /lead` ne rend plus `account` ni
  `portalUrl`).
- **Modèle de l'étape 1 nettoyé en base** (client : « oui, nettoie le modèle de
  l'étape 1 ») : `crm_etape1_espace_2026_10()` (drapeau `etape1_espace_2026_10`,
  appelée par `ensure_crm_marketing_schema`) retire UNE fois les lignes qui
  citent ces variables du corps de l'e-mail et de la relance (dans un objet, la
  seule variable — `crm_sans_espace_lignes` / `_mots`) ; les traductions NL / EN
  existantes subissent la MÊME coupe et sont rangées sous le nouveau français
  avec leur origine (une traduction relue reste relue ; refusée si ses
  variables ne correspondent plus — dit dans le bilan) ; ancien texte dans
  `etape1_avant_espace_2026_10`, bilan dans `etape1_espace_2026_10_bilan`
  (`sms_a_revoir` si le SMS en cite une : il n'est pas touché), `state_rev`
  avancé. Les autres étapes ne sont pas réécrites (la composition retire déjà
  ces lignes).
- **RESTE** (le questionnaire en dépend) : la page publique `#q=` est servie par
  l'application de l'espace candidat (`app/web` `PublicForm`, `app/api`
  `/public/form`) à l'adresse `crm_portal_url()` / `portal_url()` ; les créneaux
  de rendez-vous du questionnaire, la file de score, l'e-mail au consultant.
  L'effacement RGPD continue de vider les tables `crm_cd_*` et `crm_chat_messages`
  (anciennes données, tables gardées en base).
- **Lot 2 de l'audit (7 nov. 2026) : tout le reste est RETIRÉ.** `app/web` = `App.tsx` (le questionnaire si
  l'adresse porte `#q=`, sinon une page « L'espace candidat n'existe plus » FR · NL · EN, textes fixes, lien vers
  la page franchise), `PublicForm`, `FormFields`, `LangSwitch`, `lib/api.ts` (`API_BASE` + types du formulaire),
  `lib/i18n.ts` (seulement les textes du questionnaire), `theme.ts` ; tableau de bord, parcours, vidéos,
  emplacements, investisseurs, documents, profil, connexion et mot de passe supprimés. `app/api/index.php` = la
  seule route `/public/form` (GET / POST) et ses fonctions ; toute autre adresse répond **410** `gone` ; plus de
  session PHP ; `app/api/projets.php` supprimé (et son contrôle dans `check-traduction.sh`). CRM : routes
  `/chat*`, `/chat-stats`, `/chat-questions/*`, `/candidates/direct-link`, `/candidates/portal-access`,
  `/portal-videos*`, `/portal-docs*` et réglages `portalSections` / `portalN2Stage` / `portalContactEmail` /
  `portalWhatsapp` retirés, avec leurs fonctions ; la tuile « Chatbox » de l'Analyse aussi. **Bulle de discussion** :
  les messages qu'un candidat y avait laissés sans qu'ils soient lus deviennent UNE fois une note au fil de sa fiche
  (« Message laissé dans l'ancien espace candidat », étiquette « Espace candidat ») —
  `crm_chat_vers_fil_2026_11()` (drapeau `chat_vers_fil_2026_11`, appelée par `read_state`, bilan sans nom
  `chat_vers_fil_2026_11_bilan` dans le diagnostic des données). Contrôle de santé : `espace-candidat/api/public/form`
  sans jeton → 400 `bad_token`.

## Traductions par DeepL (12 déc. 2026)

- Client : « retrouver la clé API DeepL [de l'ERP] et l'utiliser pour traduire ce qu'il faut dans le CRM ». La clé de l'ERP
  (`n_app_secret` « deepl_api_key », 29 oct. 2026) ne se déchiffre plus avec le `PRODUCTION_JWT_SECRET` actuel du serveur
  (la clé Anthropic d'à côté non plus) : chiffrée par une autre installation, elle est perdue pour l'ERP comme pour le CRM.
  Sonde en lecture seule : workflow « DeepL — sonde de la clé » (`deepl-sonde.yml`, `tools/deepl-sonde.php` : `erp_cles`,
  puis le `.env` de l'ERP, puis son réglage chiffré ; plan Free / Pro et caractères du mois, JAMAIS la clé).
- **La clé se saisit dans le CRM** : Paramètres → Connexions → Intelligence artificielle → « Clé API DeepL » (`deeplApiKey`
  de `PUT /settings` → `erp_cles.deepl_api_key`, secret, `CLES_NOMS` « Traduction (DeepL) » ; jamais renvoyée :
  `deeplConfigured`) ; sous le champ, « DeepL Free · N caractères ce mois-ci sur 500 000 » (`GET /deepl/etat`,
  `tr_deepl_etat`) ou la raison d'un refus (403 clé refusée, 456 quota épuisé). `DEEPL_API_KEY` (environnement) en repli.
- **DeepL = premier moteur, l'IA Anthropic ensuite** (`traduction.php`, trois copies) : `tr_ai` et `tr_ai_lot` passent
  d'abord par `tr_deepl_lot` (`/v2/translate`, FR → NL avec `formality: prefer_more` / EN-GB, 50 segments par appel,
  paramètre `context` = le contexte de l'appelant) ; ce que DeepL ne rend pas va à l'IA (`tr_ai_lot_anthropic`). Même
  cache `crm_translations`, même origine « ia » (à relire). Texte découpé par ligne (sauts de ligne et blancs gardés) ;
  variables, liens et e-mails protégés en balises `<x i="n"/>` (`tag_handling` xml, `tr_deepl_proteger` /
  `tr_deepl_restaurer`), un texte qui porte du HTML part en html avec `<span translate="no">` ; une traduction qui perd un
  invariant est refusée (`tr_invariants`). Clé Free (« :fx ») → api-free.deepl.com ; `DEEPL_BASE` pour les essais. DeepL
  n'a pas de variante belge du néerlandais : la relecture « néerlandais de Belgique » reste à faire (« 🌐 Traductions »).
  Les routes `/translate` et `/translate/lot` disent `aiConfigured` dès que DeepL OU Anthropic est posé.
- **Néerlandais de Belgique, relecture complète des textes de modèle** (client, 12 déc. 2026 : « fais les traductions en
  néerlandais de Belgique, complet ») : inventaire de production (workflow « Néerlandais — inventaire »,
  `nl-inventaire.yml`, `tools/nl-inventaire.php`, lecture seule : étapes, questionnaires actifs, newsletters, modèle du
  countdown, référentiel des guides, réglages — 324 textes, 304 traduits par l'IA jamais relus, 20 sans NL) ; relu et
  complété dans `lib/trad_nl_be_2026_12.php` (`TRAD_NL_BE_2026_12` : [français exact, ancien NL ou null, NL de Belgique] —
  20 posés, 28 corrigés : « Beste {prenom}, » au lieu de « Hallo », GDPR (AVG), commercieel afgevaardigde, kerstbroden
  (cougnous), kader voor de handelshuur, kleinhandelsvergunning, intredende plaatsbeschrijving, FAVV, RSZ, sociaal
  secretariaat…). `crm_trad_nl_be_2026_12()` (avec les reprises de `ensure_crm_marketing_schema`, drapeau = empreinte de
  la liste, bilan `trad_nl_be_2026_12_bilan`) : pose ce qui manque, ne remplace un NL que s'il vaut encore l'ancien
  (jamais une traduction « manuel »), origine « ia ». Restent en français dans la base (à corriger en FR) : « Prise de
  contact pour la d'une journée d'immersion » (étape 4), « les annotiona dans le bails » (étape 8), « Signature du
  contract » (étape 9).

## Déploiement

- Le déploiement en production se fait via le workflow GitHub Actions `deploy.yml`,
  à CHAQUE poussée sur `main` (et à la main, workflow_dispatch).
- **Garde-fous avant toute copie** (étape « Vérifications ») : `php -l` de chaque
  fichier PHP des quatre API et `tools/check-traduction.sh` (copies identiques des
  bibliothèques partagées) — une erreur arrête la mise en ligne, rien n'est copié.
- Puis sauvegarde (`tools/sauvegarde-avant-prefixe.php`, une seule fois, voir
  « Tables de la base ») et copie rsync des écrans et des API.
- **Audit de solidité (31 oct. 2026)** : quatre revues (API du CRM, écran du CRM,
  espace candidat + page franchise, déploiement + base) — le rapport dit ce qui a
  été corrigé et ce qui reste à faire, du plus urgent au moins urgent. Corrigé
  aussitôt : données personnelles retirées du diagnostic des données (journaux
  GitHub), jeton du cron comparé à temps constant, outils de reprise réservés à
  l'administrateur côté serveur, brouillons de la fiche liés au candidat
  (`key={w.name}`), code mort retiré (ancien moteur de relances, `tr_many`, écrans
  de l'espace candidat jamais importés), garde-fous ci-dessus.
- **Audit du 7 nov. 2026 — lot 1** (client : « go lot 1 ») :
  · Bugs : un rendez-vous pris en répondant à un questionnaire n'arrivait JAMAIS dans l'agenda du CRM
  (`rdv_record`, `app/api/index.php` : colonnes `duration_min` inexistante, `title` obligatoire oublié) — il
  s'écrit avec titre « Rendez-vous — <nom> », fin = début + durée du créneau, auteur « Questionnaire » ; les
  hypothèses du Scouting (`scoutingParams`) partaient à `/parametres/scoutingParams`, route du BO absente du CRM
  — `PUT /scouting/params` (`wr_scouting_params_put`).
  · Index posés UNE fois (`crm_index_2026_11`, drapeau `index_2026_11`, bilan `index_2026_11_bilan`) : fiches par
  nom, messagerie (fiche + sens + date, sens + canal + date, destinataire, expéditeur), notes (fiche + ordre),
  leads Meta (statut + formulaire, e-mail ; aussi à la création de la table par l'API franchise), journal
  (`entity_ref`), documents (fiche + nom), rendez-vous (fiche + début), jeton de questionnaire UNIQUE.
  · Colonnes garanties sans lecture du schéma à chaque chargement : `crm_colonnes_garanties($table, $cols)` —
  signature de la liste dans `schema_cols_<table>`, UNE lecture (SHOW COLUMNS) quand elle change (avant : une
  requête par colonne, plus de 40 par chargement du CRM).
  · Requêtes : production en **MySQL 8** (`utf8mb4_0900_ai_ci`, insensible à la casse ; aucune adresse stockée
  avec espaces ou majuscules hors 17 destinataires) → `LOWER(TRIM(email)) = ?` réécrit `email = ?` (et
  `chat_email`, `to_addr`, `IN (…)`) dans les trois API : l'index sert. Le paramètre reste mis en minuscules et
  rogné par l'appelant. Jointures `LOWER(…) = LOWER(…)` / `LIKE '%…%'` sur l'expéditeur (`from_addr` = adresse
  seule, minuscules) → égalité. Une NOUVELLE requête par adresse s'écrit ainsi.
  · Code mort retiré : moteur de relances (voir « Relances »), anciennes écritures du Manuel (`mo_*`),
  `fmt_reglages_ecrire`, `fl_compte_creer`, `gen_password`, `PortalDocsBlock` / `VideothequeBlock`, fonctions et
  types d'`api.ts` sans appelant (espace candidat, Manuel, `saveAppointment`…), 50 règles CSS qui ne visaient
  plus rien, le bouton test. Diagnostic : `tools/diag-schema.php` (moteur, collations, index, adresses mal formées
  comptées) dans « Diagnostic des données ».
- **Audit du 7 nov. 2026 — lot 2** (client : « on passe au lot 2 ») : les lectures externes C1 à C12 (voir « Clés :
  erp_cles ») puis l'ancien espace candidat et sa bulle de discussion (voir « L'espace candidat n'existe plus »).
- **Collations (7 nov. 2026, client : « on passe aux collations de la base »)** : 37 tables crm_ étaient en
  `utf8mb4_unicode_ci` (anciens fichiers SQL, CREATE TABLE qui l'imposaient), les 91 autres en `utf8mb4_0900_ai_ci`
  (défaut de la base, MySQL 8). Toutes ramenées à la collation PAR DÉFAUT DE LA BASE par **`tools/collations.php`**
  (workflow « Collations de la base », `collations.yml` : `simulation` = inventaire en lecture seule — collations par
  préfixe, tables et colonnes à convertir, clés uniques, doublons après conversion comptés, clés étrangères, vues ;
  `convertir` = structure d'avant dans `~/sauvegardes/collations-structure-*.sql` puis `ALTER TABLE … CONVERT TO`,
  table par table, relue ; bilan `collations_2026_11_bilan`). Jamais touchées : une table qui aurait des doublons,
  une colonne binaire (`_bin`) ou d'un autre jeu de caractères, une table liée par clé étrangère à une table qui ne
  change pas, et les tables des autres portails (seulement comptées). **Une nouvelle table ne précise PAS de collation**
  (`DEFAULT CHARSET=utf8mb4` seul : elle prend celle de la base) ; `recherche.php` garde son `COLLATE` explicite
  (expression, sans effet sur le stockage). À relancer en simulation si une table réapparaît autrement.
- **Audit du 7 nov. 2026 — lot 3** (client : « on passe au lot 3 de l'audit » ; ce qui restait des listes A et B) :
  · **Schéma de référence** : `app/db/schema-reference.sql` = la structure RÉELLE de la production (131 tables `crm_*` +
  `erp_cles`), GÉNÉRÉE par `tools/schema-reference.php` (workflow « Schéma de référence », lecture seule : SHOW CREATE
  TABLE, jamais une ligne de données ; sortie gzip + base64 coupé de « - » dans le journal, décodée ici) —
  `CREATE TABLE IF NOT EXISTS`, `FOREIGN_KEY_CHECKS = 0` le temps du fichier, aucun DROP ni compteur AUTO_INCREMENT ;
  rejoué deux fois sur une base vide sans erreur. Le régénérer après un changement de schéma, ne pas l'éditer. Le
  code reste maître du schéma (créations et reprises sous drapeau). Les ANCIENS fichiers SQL sont RETIRÉS (historique
  git) : `app/db/schema.sql`, `app/crm/db/crm_schema.sql` et ses 23 migrations, `app/deploy/atelierby_db.sql`
  (« DROP TABLE » en tête), `purge-demo.sql` (vidait TOUS les emplacements), `portal-clean.sql`, `landing-*.sql`,
  `integration.sql`, `messagerie-cc.sql`, `fl_schema.sql`, `verif-golive.sql` — aucun n'était lu par le code ni le
  déploiement. `docker-compose.yml` charge le schéma de référence ; premier administrateur d'une base neuve :
  `tools/premier-compte.php <e-mail> "<Nom>"` (seulement si `crm_users` est vide, mot de passe tiré au hasard).
  `docs/BASE-DE-DONNEES.md` réécrit (l'ancien décrivait `fl_*`, `cd_*` et 18 tables).
  · **Index en double retirés une fois** : `crm_index_doublons_2026_11()` (drapeau `index_doublons_2026_11`, bilan
  `…_bilan`, appelée après `crm_index_2026_11`) — `idx_crm_appts_prospect`, `idx_crm_documents_prospect`,
  `idx_fu_cand`, `idx_crm_messages_prospect`, chacun couvert par un composite qui commence par la même colonne
  (retiré seulement si ce composite est bien là).
  · **Requêtes** : les chiffres du mois de `pwa_rec_own` (`bilan_mois`) lisent un intervalle `created_at >= début AND
  < début du mois suivant` (plus `DATE_FORMAT(created_at)`, qui rendait l'index inutile).
  · **Code mort** : routes sans appelant `GET /forms/score`, `POST /doc-types`, `DELETE /countdown/projets/{id}`
  (l'effacement passe par la remise au DIP / le recommencement), `GET /formation/photo`, `POST /guides/countdown` et
  `gd_cdn_ajouter` (le Guide pré-ouverture vit dans le portail de formation) ; l'impression restée dans Emplacements
  (les 🖨 ont rejoint l'assistant du dossier d'implantation ; le choix FR · NL · EN reste, il règle la langue des
  dossiers). Gardés exprès : les règles de priorité A/B/C/D (la note des questionnaires s'en sert).

## Tables de la base : tout ce dépôt sous `crm_` (31 oct. 2026)

- Client : « grouper toutes les tables qui ne travaillent pas avec l'API
  atelierby.tfbuddy.com sous un même préfixe » ; choix : « tout sous crm_ ».
  Les tables de ce dépôt (CRM, espace candidat, page franchise, pwa_rec_own)
  s'appellent TOUTES `crm_…` : `cd_*` → **`crm_cd_*`** (espace candidat,
  emplacements : `crm_cd_opportunities`, `crm_cd_candidates`…), `fl_*` →
  **`crm_fl_*`** (page franchise : `crm_fl_meta_leads`, `crm_fl_leads`…),
  `meta_connexion` → **`crm_meta_connexion`**. Les `ceo_*` (BO consultant,
  côté TF Buddy — dont `ceo_scouting_*` et `ceo_app_setting`) NE bougent pas (le CRM a, depuis le 7 nov. 2026,
  ses propres `crm_scouting_*` et ne lit plus ces tables-là). Les vues aux anciens noms sont retirées dès
  qu'elles sont prouvées inutilisées (C11, voir « Clés : erp_cles »).
  Une nouvelle table de ce dépôt commence par `crm_`.
- **`prefixe_crm.php`** (copie IDENTIQUE dans `app/crm/api`, `app/api`,
  `app/franchise/api`, `app/pwa_rec_own/api` — `tools/check-traduction.sh`),
  appelé par `db()` (`db.php`, trois copies identiques, et pwa_rec_own) AVANT
  toute requête : `prefixe_crm_2026_10()` renomme d'un coup (RENAME TABLE,
  atomique) sous le verrou `GET_LOCK('prefixe_crm_2026_10')` les anciennes
  tables encore « vraies », puis crée une **VUE à chaque ancien nom**
  (`cd_candidates` = `SELECT * FROM crm_cd_candidates`, lecture ET écriture :
  insertion, ON DUPLICATE KEY UPDATE, REPLACE, mise à jour, suppression testés)
  — Social & Ads lit et écrit toujours `meta_connexion`, le BO consultant lit
  `crm_settings` (inchangée), un code pas encore déployé continue de marcher.
  Une ancienne table restée vraie sans sa nouvelle (droits RENAME / ALTER /
  DROP manquants) = 503 `db_migration_failed` : jamais de tables neuves vides
  à côté des anciennes. Marque `sys_get_temp_dir()/atelierby-prefixe-crm-2026-10-<base>.ok`
  (plus aucune requête ensuite) ; bilan dans le réglage `prefixe_crm_2026_10`
  (date, vues créées, erreurs). Diagnostic des données : état des tables, des
  vues et du droit CREATE VIEW. Ne pas supprimer les vues : d'autres produits
  lisent par ces noms.
- **Tables orphelines effacées** (client, 31 oct. 2026 : « tables cd_ : efface
  si pas nécessaire ») : `cd_application_questions`, `cd_checklist`,
  `cd_financing_segments`, `cd_readings` étaient restées de vraies tables (le
  regroupement ne les connaissait pas) et aucun code ne les lit (ce dépôt, BO
  consultant, Social & Ads, back-offices). `tools/effacer-tables-orphelines.php`
  (deploy.yml, après la sauvegarde) les SAUVEGARDE dans `~/sauvegardes/`
  (`tables-orphelines-cd-*.sql.gz`, relue avant d'effacer) puis les efface ;
  une table citée par une vue ou une clé étrangère est gardée ; sauvegarde
  ratée = rien effacé ; n'arrête jamais la mise en ligne ; ensuite « rien à faire ».
- La structure de référence est `app/db/schema-reference.sql` (générée depuis la production, voir « Audit du
  7 nov. 2026 — lot 3 ») ; les anciens fichiers SQL ont été retirés.

## Liens directs : #/page/section/id (oct. 2026)

- Client : « rajouter les liens hypertexte par page, section et id, pour avoir
  plus facile pour le développement ». L'adresse dit l'écran, son onglet et ce
  qui y est ouvert — `route.ts` (`PAGES`, `SECTIONS`, `lireRoute`,
  `ecrireRoute`, `ancreDe`) : `#/<page>[/<section>][/<id>][?candidat=<e-mail>]`
  (sans e-mail : `?nom=`). Pages : candidats (sections a-traiter · dormants ·
  tous · arretes ; « En cours » = rien) · nouveaux · localisations/<clé lieuDe,
  ex. o:5> · fichiers/<opp> · leads (reponses-et-tri) · rendez-vous ·
  messagerie · newsletters (types · envoyees · destinataires) · documents ·
  analyse (la tuile garde `#analyse/<tuile>`) · etude-de-faisabilite ·
  agences/<id> · biens-proposes · franchises · countdown/<id> (`modele` = le modèle) ·
  emplacements (carte) · implantations ·
  contrats (conditions) · registre-legal · parametres/<onglet>/<bloc>.
- **Blocs des Paramètres** : chaque `Section` de `SettingsHub` porte
  `id="reglage-<ancre>"` (`ancreDe(titre)`, ex. formulaires-facebook-instagram) ;
  `#/parametres/integrations/<ancre>` l'ouvre et le fait venir à l'écran ;
  ouvrir un bloc écrit son ancre dans l'adresse (`AncreCtx`, `onAncre`). Le
  survol du titre la montre (`title`).
- `App.tsx` : `ROUTE_INITIALE` (lue au chargement, elle survit à l'écran de
  connexion) donne l'état de départ (vue, périmètre, onglets, lieu, agence,
  projet, bloc) ; un effet ÉCRIT l'adresse à chaque navigation — `pushState`
  pour un autre écran ou onglet (le retour du navigateur marche), `replaceState`
  pour un élément ouvert (fiche, agence, lieu) — et `appliquerRoute` la RELIT
  sur `popstate` / `hashchange` (retour, suivant, adresse tapée). Il attend
  qu'un lien de fiche ait été consommé (`deepDone`) et laisse `#scouting=`,
  `#immersion=` et `#analyse/<tuile>` à leurs lecteurs. Onglets pilotés :
  `leadsOnglet` (prop `onglet` de `Leads`), `nlOnglet` (`Newsletters`),
  `contratsOnglet`, `settingsTab` + `reglagesAncre` ; agence affichée :
  `onSel` de `VueAgences`.
- **Contrats et Franchisés : `?candidat=` = l'assistant franchisé** (client, 31 oct.
  2026 : « #/contrats?candidat=… ouvre la fiche, pas la frise franchisé DIP ») —
  l'assistant (`AssistantContrat`, sa frise datée) s'ouvre sur ce candidat ; la fiche
  ouverte par-dessus s'écrit `&fiche=<e-mail>` (`PAGES_ASSISTANT`, `Route.fiche`,
  `route.ts`). L'assistant est tenu par App (`assistantDe` {vue, nom}, props
  `assistant` / `onAssistant` des deux écrans ; `onCandidat` de l'assistant : choisir
  un autre candidat dans sa liste réécrit l'adresse) ; le fermer retire `?candidat=`,
  le retour du navigateur le rouvre. Ailleurs, `?candidat=` reste la fiche.
- Les anciens liens marchent toujours (e-mails déjà envoyés) : `#candidat=…&form=…`
  — aussi collé dans un onglet ouvert —, `#analyse/<tuile>`, `#scouting=…`.
- Barre de commande : « 🔗 Copier le lien de cet écran » (l'application
  installée n'a pas de barre d'adresse).

## Deeplinks

- CRM : `/crm/#candidat=<email>&form=<id>` ouvre la fiche du candidat (et la modale
  des réponses au questionnaire si `form` est présent). Le hash survit à l'écran de
  connexion et est retiré de l'URL après ouverture (`App.tsx`, effet `deepDone`).
- E-mail « micro-module validé » au consultant : lien ajouté automatiquement
  (variable `{lien}` disponible dans le modèle `form_notify_body`) —
  `form_notify_consultant` dans `app/api/index.php`.
- E-mails d'étape au candidat : **aucun lien n'est ajouté d'office**. Voir la
  section « Liens dans les e-mails d'étape » ci-dessous.

## Liens dans les e-mails d'étape (règle client)

- **Rien n'est codé en dur.** La case « Lien vers le questionnaire »
  (`formButton`, Paramètres → Étapes du parcours → « Liens joints au
  message ») est le SEUL ajout automatique ; tout le reste s'écrit dans le
  modèle (`{formulaire}`…). La case « Lien vers l'espace candidat »
  (`directLink`) et les variables `{portail}` `{mdp}` `{lien_direct}`
  `{acces_portail}` `{login}` ont été RETIRÉES avec l'espace candidat (voir
  « L'espace candidat n'existe plus ») : une ligne d'un ancien modèle qui les
  cite disparaît de l'e-mail.
- Le pied « 👉 Mon espace candidat » partait avant sur CHAQUE e-mail d'étape,
  sans réglage — y compris le tout premier. Retiré aux trois endroits qui le
  produisaient : `sendStageEmail` (`app/crm/web/src/App.tsx`),
  `followup_send_reminder` (`app/crm/api/index.php`) et l'accusé de la page
  franchise, qui accrochait `{acces_portail}` au corps de l'étape 1
  (`app/franchise/api/index.php`).
- L'aperçu liste les liens réellement présents dans le corps (bloc « Liens de ce
  message ») et signale un questionnaire relié à l'étape dont le lien ne
  voyage pas.

## E-mail « Dossier reçu » (étape 1) — texte de Pierre Boseret (oct. 2026)

- **Remplacé ensuite** par le texte du client qui renvoie au questionnaire
  (voir « Questionnaire candidat à la franchise ») ; ce qui suit décrit la
  version précédente, gardée en sauvegarde.

- Corps : remerciements, **six questions** auxquelles le candidat répond PAR
  RETOUR D'E-MAIL avant le premier appel (âge, situation, indépendant, en
  famille, management, fonds propres), « Dès votre retour de mail, nous vous
  rappelons », bouton « 👉 Découvrir notre concept : https://franchise.atelierby.be/ »
  (écrit DANS le modèle, comme le veut la règle des liens), signature Pierre
  Boseret. C'est aussi l'accusé automatique de la page franchise et des leads
  Meta (`first_stage_email`).
- Posé UNE fois par `crm_etape1_accuse_2026_10()` (drapeau
  `etape1_accuse_2026_10`, appelée par `ensure_crm_marketing_schema`) : le NL
  fourni par le client = traduction **relue** (`manuel`), l'EN = `ia` (à relire
  dans « 🌐 Traductions »), ancien corps gardé dans `etape1_corps_avant_2026_10`,
  `{acces_portail}` conservé s'il y était, `state_rev` avancé (un onglet ouvert
  recharge au lieu de réécrire l'ancien texte). L'objet de l'étape n'est pas
  touché par cette reprise. On ne repasse jamais derrière une correction du client.
- **Objet** choisi par le client : « Votre projet de boulangerie L’Atelier by… »
  (`crm_etape1_objet_2026_10()`, drapeau `etape1_objet_2026_10`, ancien objet dans
  `etape1_objet_avant_2026_10`, NL/EN en `ia` à relire).
- **Annexes de l'étape 1 jointes à l'accusé automatique** :
  `first_stage_annexes()` (API franchise), même règle que l'e-mail d'étape du
  CRM (interrupteur `attach_stage_files`, fichier en base ou dans
  `/var/www/crm/public/uploads/stage-files`, `CRM_UPLOADS_DIR` pour un autre
  chemin, 18 Mo au plus). Le journal de la messagerie dit « Pièces jointes : … »
  et « Non jointe : … (fichier introuvable / trop lourd) » ; l'accusé part
  quand même. La présentation se dépose dans Paramètres → Étapes du parcours →
  Dossier reçu → Attendus → « Annexes PDF de l'étape ». La relance « Leads sans
  réponse » renvoie le texte, sans les annexes.

## Questionnaire candidat à la franchise (étape 1) et nouveaux types de question

- Document Word du client (oct. 2026, « rajouter un formulaire dans le CRM »,
  maquette validée « ok pour tout ») : `QUESTIONNAIRE_FRANCHISE_2026_10`
  (`app/crm/api/index.php`), 9 sections, 45 questions, chaque texte en
  [FR, NL, EN]. Prénom, nom, e-mail NON redemandés (lien nominatif) ; âge
  calculé depuis la date de naissance (`form_age`, `reponseLisible` côté CRM :
  « 12/03/1985 (41 ans) », e-mail à l'équipe compris) ; « Signature » = case
  « Je certifie… » (date de remplissage enregistrée d'office). Obligatoires :
  fonds propres, échéance, activité principale, « pourquoi franchisé », quand
  vous contacter, certification.
- Reprise UNIQUE `crm_questionnaire_franchise_2026_10()` (drapeau
  `questionnaire_franchise_2026_10`, appelée par
  `ensure_crm_marketing_schema`) : crée le formulaire (jamais en double : même
  nom actif = repris), pose NL/EN FOURNIS (« ia », à relire ; crédit IA
  épuisé), et le relie à l'étape 1 À LA PLACE de l'ancien « Quand pouvons-nous
  vous contacter ? » (client : un seul lien, un seul formulaire). L'ancien
  formulaire n'est ni supprimé ni archivé ; rattachement d'avant gardé dans
  `questionnaire_etape1_avant_2026_10`. Effet sur la colonne Formulaire : un
  dossier qui avait rempli l'ancien affiche « ✓ 1/2 » (l'ancien compte « hors
  parcours »), sinon « ✗ Pas rempli ».
- **Type « Titre de section »** (`section`) : découpe le questionnaire
  (« Section 2 sur 9 », `SectionTitre` / `reperes` dans `FormFields.tsx`) ;
  jamais obligatoire, jamais de réponse stockée (sauté par les QUATRE chemins
  d'enregistrement : espace candidat, page publique, page publique du CRM,
  saisie par le consultant), ne compte pas dans la numérotation.
- **Type « Disponibilités »** (`dispo`, client : « un date picker et plusieurs
  options ») : calendrier, jusqu'à 3 jours (`FORM_DISPO_MAX_JOURS` /
  `DISPO_MAX`), dimanches et jours passés éteints, et pour chaque jour un ou
  plusieurs moments = les OPTIONS de la question (défaut `DISPO_MOMENTS` :
  Matin (9 h – 12 h) · Midi · Après-midi · Soir ; l'heure entre parenthèses
  fixe celle du rappel). Valeur FRANÇAISE, une ligne par jour : « Mercredi
  21/10/2026 : Matin (9 h – 12 h) · Soir (17 h – 20 h) » — remise d'aplomb par
  le serveur (`form_dispo_normaliser` : jours à venir, triés, 3 au plus,
  moments proposés). Consultant : saisie sobre (champ date + moments, `FormFill`).
- **Rappel au premier moment choisi** (client, point ⑦) : à la relecture de
  la réponse (`form_score_drain` → `form_score_apply` → `form_rappel_dispo`),
  rappel « 📞 Appeler — joignable mer. 21/10 matin, après-midi · ven. 23/10
  soir » au premier jour/moment, même pour un questionnaire non pondéré ; il
  remplace le rappel « Questionnaire reçu » du palier et les autres rappels
  ouverts (`reminders_supersede`) ; la même réponse relue ne l'empile pas. La
  dernière activité du dossier = l'heure de SA réponse
  (`form_activite_reponse`), pas celle de la relecture (sinon « 📝 Nouveau »
  s'éteignait tout seul).
- **Brouillon** gardé sur l'appareil (`lireBrouillon`/`ecrireBrouillon`,
  `localStorage` `atelierby.brouillon.*`, 60 jours, effacé à l'envoi) : page
  publique (clé = le jeton) et fenêtre de l'espace candidat (clé = le
  formulaire) ; bandeau « 💾 Vos réponses sont gardées… » au-delà de 8 champs.
- **Règles partagées** : `lib/formulaires.php` — TROIS copies identiques
  (`app/crm/api/lib`, `app/api`, `app/franchise/api`, vérifiées par
  `tools/check-traduction.sh`) : sections, disponibilités, âge,
  `form_de_etape` (questionnaire d'une étape), `form_lien_public` (jeton
  `#q=`, la même fabrique que `form_mail_link` du CRM).
- **{formulaire} dans l'accusé automatique** de la page franchise
  (`fl_lien_questionnaire`) : lien nominatif du questionnaire de l'étape 1 ;
  sans {formulaire} dans le modèle, le bouton part en pied sauf case « Lien
  vers le questionnaire » décochée (la règle du CRM) ; sans lien possible, la
  LIGNE qui portait {formulaire} disparaît (aussi dans le CRM — renvoi
  « simple rappel » — et dans la relance « Leads sans réponse »). Adresse de
  l'espace candidat côté page franchise = `portal_url`, sinon `site_url` +
  /espace-candidat/ (la règle de `crm_portal_url`).
- **Nouveau texte de l'e-mail « Dossier reçu »** (client, oct. 2026) :
  `ETAPE1_FORM_2026_10` posé par `crm_etape1_formulaire_2026_10()` (drapeau
  `etape1_formulaire_2026_10`, ancien corps dans
  `etape1_corps_avant_formulaire_2026_10`, NL/EN « ia » à relire,
  {acces_portail} gardé s'il y était). Plus les six questions ni « Découvrir
  notre concept » ; « 👉 Compléter le formulaire : {formulaire} » après le
  paragraphe qui l'annonce ; « Bonjour {prenom} » et signature de Pierre
  Boseret gardés. L'objet ne change pas. ATTENTION : le SMS de l'étape 1
  (« Indiquez-nous quand vous appeler : {formulaire} ») mène désormais à ce
  questionnaire complet.
- Diagnostic des données : reprises, adresse des liens `#q=`, et si l'e-mail
  de l'étape 1 cite {formulaire}.

## Photo du candidat (questionnaire, ou déposée depuis la fiche)

- Client, oct. 2026 : « rajouter dans le formulaire la demande de photo du
  candidat ; s'il ne la met pas, l'opérateur recruteur doit pouvoir la mettre
  via la fiche candidat ».
- **Type de question « Photo du candidat »** (`photo`, `FORM_FIELD_TYPES` des
  deux côtés) : « 📷 Prendre ou choisir une photo » (au téléphone : appareil
  photo ou galerie), aperçu, « Changer » / « retirer » ; l'image est RÉDUITE
  dans le navigateur (`reduirePhoto` : 1280 px au plus, JPEG — une photo de
  téléphone pèse 3 à 8 Mo) et part en `data:image/…;base64,…`. Les QUATRE
  chemins d'enregistrement (espace candidat, page `#q=`, page publique du CRM,
  saisie par le consultant — `FormFill`, `PhotoSaisie`) appellent
  **`form_photo_reponse`** (`lib/formulaires.php`, trois copies) : image
  reconnue à sa SIGNATURE (JPEG/PNG/WebP, 6 Mo au plus) → rangée sur la fiche,
  la réponse vaut **« Photo jointe »** (`FORM_PHOTO_OK`, renvoyé tel quel
  quand le questionnaire est rouvert = gardé) ; sinon pas de réponse. Jamais
  obligatoire d'office. Textes FR/NL/EN : `i18n.ts` (`photo*`) et
  `ApercuQuestionnaire.tsx`.
- **Questionnaire franchise** : « Votre photo (facultatif) » + aide (« Une photo
  récente, de face… »), à la fin de « Informations générales »
  (`QUESTION_PHOTO_2026_10`, dans `QUESTIONNAIRE_FRANCHISE_2026_10` pour une
  base neuve) ; base existante : reprise UNE fois
  `crm_questionnaire_photo_2026_10()` (drapeau `questionnaire_photo_2026_10`)
  qui INSÈRE la question avant la deuxième section — `form_replace_fields`
  réécrirait toutes les questions et changerait leurs identifiants, donc
  perdrait les réponses ; NL/EN fournis (« ia », à relire).
- **Stockage** : `crm_cand_photos` (une par fiche : `cand_id` unique ; à défaut
  l'adresse, rattachée à la lecture), image EN BASE, `source`
  (`questionnaire` / `crm`), `par`. `form_photo_enregistrer` remplace la
  précédente et fait avancer `state_seen` (un onglet ouvert relit).
  `read_state` rend **`photoAt`** (date, '' = aucune) — lu, jamais écrit.
  **Donnée personnelle** : l'image ne se lit QUE par une session
  (`GET /candidates/photo?nom=&v=`, 401 sinon), jamais une adresse publique.
- **Fiche** (`FicheCandidat.tsx`, `AvatarPhoto`) : l'avatar de l'en-tête EST
  la photo ; sans photo, les initiales et un petit 📷 — un clic choisit une
  image (`POST /candidates/photo` {nom, data}, source `crm`, au journal
  d'audit). Avec : un clic l'agrandit (fenêtre 258, au-dessus de la fiche,
  Échap la ferme seule) → « 📷 Remplacer » · « Retirer » (confirmation,
  `DELETE /candidates/photo`). Réponses au questionnaire (fiche et modale) :
  la vignette au lieu de « Photo jointe ». Les listes gardent leurs avatars
  NEUTRES (règle « une seule couleur sur la ligne »).
- Effacement RGPD : la photo part avec la fiche (« Photo du candidat »).

## Annexes d'étape selon la langue du candidat

- Chaque annexe d'étape (`crm_stage_files.lang`, créée par
  `stage_files_lang_col()`) est **« Toutes les langues »** (vide, le défaut —
  les annexes d'avant ne changent pas de comportement) ou réservée à
  **Français / Néerlandais / Anglais** : sélecteur sur chaque ligne (colonne
  fixe de 150 px, `PUT /stage-files/{id}`) et à l'ajout (`lang` du POST),
  Paramètres → Étapes du parcours → étape → Attendus → « Annexes PDF de
  l'étape ». Sous la liste, en ambre, la langue qui n'a pas de version.
- **Une seule règle**, `tr_annexes_langue()` dans `traduction.php` (trois
  copies) : le candidat reçoit les annexes « toutes langues » + celles de SA
  langue ; s'il existe des annexes réservées mais aucune dans sa langue, il
  reçoit la version **française** (marquée `repli`). Lue par l'aperçu
  (`GET /messages/attachments`, `lang` de la fiche ou transmis), l'envoi
  (`msg_create`, étape ET préparation de la suivante), l'accusé automatique
  (`first_stage_annexes`, journal « Version française jointe faute de version
  en … ») et l'espace candidat (`parcours()`, `portal_lang()`).
- L'aperçu de l'e-mail dit « version NL » à côté de la pièce, ou en ambre
  « version française — pas de version en néerlandais ». Jamais de français en
  silence.
- Ne jamais `SELECT *` une liste d'annexes pour l'affichage : la colonne
  `data` (repli en base) peut porter des Mo par fichier.
