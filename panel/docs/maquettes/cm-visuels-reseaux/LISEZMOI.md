# Assistant IA : le community manager compose des affiches ; les Réseaux sociaux deviennent son onglet — maquette (10/12/2026)

Demande de Sam du 10/12/2026, devant dashboard › Assistant IA › Community manager (Corbais), après « Fait moi une affiche
a1 pour les buches » : « pourquoi il ne crée pas les visuels comme dans /trooper ? fusionner avec
…/dashboard/?shop=2&vue=social ».

**Rien n'est codé.** L'« après » est dessiné dans la vraie page par `capturer.cjs` (HTML et CSS injectés), au banc des
vidéos (« Magasin démo »). L'affiche est dessinée en HTML aux polices de la marque (`trooper/visuel/polices`) sur la
structure du modèle `annonce-a4` de Troop ; la photo vient de la maquette du Marketing
(`marketing/app/docs/maquettes/assistant-community-manager/visuel-3-buche.jpg`). Son texte, son prix et sa date sont
fictifs : c'est la place et la forme d'une affiche, pas une affiche rendue par Troop.

| Avant | Après |
|---|---|
| `avant-1-assistant-en-ligne.png` : la capture de Sam (Corbais) — l'agent « lit les chiffres du magasin… » et ne dessine rien | `apres-1-affiche.png` : l'agent compose l'affiche ; « Sa réponse » la montre, PDF A1 / A4 / A3 |
| `avant-2-agent-banc.png` : le même panneau au banc (À faire · 3) | |
| `avant-3-reseaux-a-part.png` : Marketing › Réseaux sociaux, une page à part (l'espace boutique du Marketing dans un cadre) | `apres-2-reseaux-dans-l-agent.png` : « Réseaux sociaux » devient le troisième onglet du travail du community manager |

## Pourquoi il ne fait pas de visuel aujourd'hui

- **Dans le dashboard, le community manager répond avec le moteur du cockpit** (`panel/src/assistant_magasin.php`,
  `amRepondre`, moteur `coach` d'`AGT_AGENTS`) : la fiche de faits du magasin et ses outils de lecture. Il n'a aucun outil
  de dessin. Il sait préparer des posts (09/12/2026), mais seulement aux modèles de « Créer un post », par le Marketing.
- **Les visuels de /trooper sont des outils de Troop** (`trooper/src/outils.php`, `trooper/src/visuel.php`) :
  `design_system_visuels`, `modele_visuel`, `essayer_visuel` (Troop voit son rendu et corrige), `preparer_affiche` (A4,
  PDF et aperçu), `preparer_post_facebook`. Ils ne sont ouverts que dans les conversations de Troop lui-même (le PDG, les
  personnes à qui le siège les ouvre). L'entrée des boutiques (`trooper/public/trooper/api/boutique.php`, rôle `boutique`)
  n'a que `proposer_posts` et `rendre_audit` : pas de dessin.
- Donc la question part au moteur du cockpit, qui ne peut que répondre en texte.

## Ce que propose la maquette

1. **L'affiche, par Troop, pour le magasin.** Le community manager reconnaît une demande d'affiche (un champ ajouté à la
   FIN d'`amSchema`, comme `posts`) ; le cockpit la passe à Troop de serveur à serveur (une op nouvelle `affiche` de
   `boutique.php`, avec le client et la boutique, jeton `erp_jeton_service`) ; Troop la compose comme pour le PDG :
   il part du modèle `annonce-a4`, l'essaie et la corrige (trois essais au plus), puis la rend. **Le serveur de Troop la
   vérifie** (polices, couleurs, logo et images du design system seulement, rien d'actif) : le magasin ne peut pas sortir
   de la charte, même en le demandant. Elle est comptée au budget IA du mois de la boutique (la jauge l'ajoute : « Affiches »).
   Le cockpit ne recopie aucun code de Troop (règle du 09/12/2026 : Troop garde son code, le cockpit le montre).
2. **Les formats A.** A4, A3 et A1 ont la même proportion (1 : √2) : un seul dessin, rendu en PDF à la taille demandée
   (le texte et le logo restent nets à toute taille). **Limite à dire** : une photo du webshop (environ 1 600 px de large)
   imprimée en A1 donne environ 70 ppp — nette de loin, douce de près. Propre en A4 et A3.
3. **Où elle se montre** : « Sa réponse » — l'aperçu, le format, la photo, « Télécharger le PDF A1 », A4, A3 ; « Une autre
   version » (Troop recompose) ; les questions toutes prêtes deviennent des retouches (« Fais-la aussi en A4 », « Mets la
   bûche framboise »). Rien n'est imprimé ni publié : le magasin télécharge. Le fichier ne s'ouvre qu'au magasin qui l'a
   demandé (relu au serveur, comme `affiche.php` de Troop pour le PDG).
4. **La fusion avec Réseaux sociaux.** L'espace boutique du Marketing (Calendrier, Vues, Suivi, Commentaires, Messages, Avis
   Google, Créer un post, Publicités, Instagram — inchangé, même cadre, `reseaux.js`) devient le troisième onglet du travail
   du community manager : l'agent à gauche, ses réseaux à droite. L'entrée « Réseaux sociaux » du rail mène à cet écran ;
   `?vue=social` reste une adresse valable (les liens, les QR, « Aller à une page… », un onglet pas rechargé) et ouvre le
   même écran sur l'onglet demandé. Les à-faire du community manager (« Répondre aux messages ›») ouvrent l'onglet sur
   place au lieu de changer de page. Libellés courts pour tenir sur une ligne (« Vues » ; le libellé entier en infobulle).
   Au téléphone : comme aujourd'hui.

## À dire avant de coder

- La colonne de droite fait les deux tiers de la page : l'espace boutique s'y affiche moins large qu'en page entière
  (environ 800 px sur un écran de 1 440). Il est conçu pour s'adapter, mais le calendrier montrera moins de colonnes.
- Deux dossiers touchés : `trooper/` (l'op `affiche`, le rôle boutique qui reçoit les outils de dessin, le budget) et
  `panel/` (le relais, l'écran). Le Marketing ne change pas.
- Pas encore vu en ligne : le rendu de Troop pour une boutique (le PDG seul l'a utilisé).

## Questions

1. **L'affiche** : on la fait comme dessiné (A4, A3, A1, par Troop, au budget IA du magasin) ?
2. **La fusion** : « Réseaux sociaux » devient l'onglet du community manager (dessiné), ou l'inverse — la page Réseaux
   sociaux garde sa pleine largeur et l'agent s'y ouvre en panneau à gauche, repliable ?
3. **« En faire un post »** : le post d'un magasin passe aujourd'hui par les modèles de « Créer un post » (texte du modèle,
   visuel dessiné par le serveur ; règle du 09/12/2026). Une affiche de Troop comme visuel d'un post (vérifiée au design
   system, avec le quota, les heures et la validation du réseau) : oui, ou on garde les modèles seuls (et le lien disparaît) ?

## Refaire les captures

    php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
    php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
    python3 -c "from PIL import Image; Image.open('marketing/app/docs/maquettes/assistant-community-manager/visuel-3-buche.jpg').crop((170,300,912,830)).save('<buche.jpg>')"
    node panel/docs/maquettes/cm-visuels-reseaux/capturer.cjs <banc> <buche.jpg>

## Code (10/12/2026, Sam : « Oui code-le »)

Questions 1 et 2 : oui, comme dessiné. La question 3 (« En faire un post ») a sa maquette plus bas, puis son code
(section « Question 3 : le code »).

- **Troop** (`trooper/src/affiches_boutique.php`, ops `affiche` et `affiche_fichier` de `api/boutique.php`) : une
  conversation `btq_affiche` par boutique et par séance (les retouches s'y suivent), cinq outils seulement
  (`design_system_visuels`, `modele_visuel`, `essayer_visuel`, `landing_lire`, `rendre_affiche`, liste stricte
  `permis` de `tr_boucle`), le serveur vérifie l'affiche (`tr_visuel_verifier`) et la rend en PDF A4, A3 et A1 et en aperçu ;
  refusée, la raison repart à Troop (trois essais). Comptée au budget du mois de la boutique (« affiches » du détail),
  402 sans appel à Claude quand il est épuisé. Le fichier ne sort qu'à la boutique qui l'a demandé.
- **Le dashboard** (`panel/src/assistant_affiche.php`) : le champ `affiche {format, demande}` ajouté à la FIN d'`amSchema`
  (community manager seul, `agtCadre`) ; `POST /assistant/magasin/affiche {shop, question}` relit la question GARDÉE et
  garde l'affiche avec elle (colonnes `affiche`, `affiche_le` de `panel_aia_question`) : jamais payée deux fois, deux
  clics → 409 ; `GET /assistant/magasin/affiche/fichier?shop&question&f=pdf|png&format=` relaie le fichier, contrôlé
  dans ses octets.
- **L'écran** (`iaAffiche*` de `dashboard.js`) : « Je compose votre affiche A1… », puis l'aperçu, le format, « Télécharger
  le PDF A1 », A4, A3, « Une autre version » ; la jauge ajoute « Affiches ». Au téléphone : « à l'ordinateur ».
- **Réseaux sociaux, onglet du community manager** (`iaRxPlacer`) : l'espace boutique reste hors de la page
  (`#db-reseaux`, un cadre déplacé se recharge) et se pose en absolu sur la place de l'onglet ; hors de l'onglet il se
  cache sans se recharger (le post en cours reste). Au bureau, `?vue=social`, le rail et les boutons « Créer un post »
  mènent à Assistant IA › Community manager › Réseaux sociaux, l'onglet demandé gardé ; assistant pas ouvert pour le
  magasin, ou au téléphone : la page d'avant.

| Capture | |
|---|---|
| `code-1-composition.png` | la question posée, l'affiche en composition |
| `code-2-affiche.png` | l'affiche rendue (un vrai rendu du moteur de Troop, `rendre_affiche.php` ; texte et date fictifs) |
| `code-3-reseaux-onglet.png` | l'onglet Réseaux sociaux (l'espace boutique simulé au banc) |
| `code-4-vue-social.png` | `?vue=social` ouvre le même écran |

Gestes vérifiés au banc (`capturer-code.cjs`, sept vérifications) : trois PDF demandés par la question, une seule
composition, la jauge, l'espace posé exactement sur l'onglet, caché hors de lui, **pas rechargé** au retour, `?vue=social`.

    php panel/docs/maquettes/cm-visuels-reseaux/rendre_affiche.php <buche.jpg> <dossier>
    node panel/docs/maquettes/cm-visuels-reseaux/capturer-code.cjs <banc> <dossier>/affiche.png <dossier>/affiche.pdf

Pas encore vu en ligne : Troop qui compose pour une boutique avec le vrai Claude, le vrai espace boutique du Marketing
dans l'onglet.

## Question 3 : « En faire un post » — maquette (10/12/2026, Sam : « Maquette du bouton post »)

Codé depuis (section suivante). L'avant est l'écran en ligne depuis ce jour, joué au banc ; l'après est dessiné dans la vraie page par
`capturer-post.cjs` (HTML et CSS injectés). Le visuel 4:5 est un vrai rendu du moteur de Troop fait au banc
(`rendre_post.php`, la structure du modèle `annonce-4x5`) ; textes, jours, quota et date sont fictifs.

| Avant | Après |
|---|---|
| `avant-4-affiche-sans-post.png` : l'affiche, ses PDF, « Une autre version » ; aucun chemin vers un post | `apres-3-bouton-post.png` : « En faire un post » à côté de « Une autre version » |
| | `apres-4-post-composition.png` : Troop décline l'affiche au format des réseaux et écrit trois textes |
| | `apres-5-post-a-programmer.png` : le post 4:5, trois textes au choix, le jour (le calendrier des posts), « Programmer ce post » |
| | `apres-6-post-programme.png` : « Programmé lundi 14 décembre à 11:00 · Facebook et Instagram », « Voir dans Réseaux sociaux › » |

### Ce que propose la maquette

1. **Pas l'affiche telle quelle** : une affiche A est en 1 : √2, un post en 4:5 (Instagram coupe au-delà). Troop **décline**
   la même affiche au format des réseaux (1080 × 1350, modèle `annonce-4x5`, vérifiée au design system comme l'affiche) et
   écrit **trois textes** au ton de la marque (français ; néerlandais d'abord pour un magasin flamand). Une composition de
   plus, comptée au budget IA du mois (« Affiches » de la jauge).
2. **Le franchisé choisit, il n'écrit pas** : un des trois textes, un jour dans le calendrier des posts déjà à l'écran
   (trois semaines, jours fermés par le réseau, délai de 24 h, quota de la semaine). Rien ne vient du navigateur que le
   choix (n° du texte, jour), comme pour les posts de l'agent.
3. **« Programmer ce post » est son clic** : l'agent ne programme jamais seul. Le post part chez le Marketing par
   « Avec Trooper » (`fp-trooper`) : l'heure, les réseaux, le quota et la validation sont ceux des règles du réseau
   (aujourd'hui sans validation, règle du 04/12/2026). **Le réseau ferme « Avec Trooper » : le bouton disparaît.**
   Sans réponse du Marketing : « issue incertaine », rien n'est renvoyé ; le même post (même affiche, même jour) n'est
   jamais créé deux fois.
4. **Après** : la ligne verte et « Voir dans Réseaux sociaux › », qui ouvre l'onglet du community manager sur son calendrier.
   Au téléphone : « à l'ordinateur », comme l'affiche.

### À dire avant de coder

- **Trois dossiers touchés** : `trooper/` (une op de déclinaison 4:5 et des textes), `panel/` (le relais, l'écran) et
  **l'application Marketing** (`marketing/app/`) : une route d'intégration qui accepte un visuel de Troop pour le modèle
  `fp-trooper` — aujourd'hui les posts de l'agent n'y prennent que les modèles et leur visuel dessiné par le serveur. Le
  Marketing a sa propre livraison (`marketing-ci.yml`) : deux mises en ligne.
- Le visuel ne passe jamais par le navigateur : le cockpit le prend chez Troop (le numéro gardé avec la question) et le
  remet au Marketing, de serveur à serveur ; le Marketing contrôle les octets (PNG, 1080 × 1350).

### Questions

1. **Le visuel** : Troop décline l'affiche en 4:5 (dessiné, une composition de plus au budget), ou l'affiche A posée
   telle quelle sur un fond crème (sans coût, le texte plus petit) ?
2. **Le texte** : trois textes de Troop au choix, sans saisie (dessiné), ou le franchisé peut retoucher le texte choisi ?
3. **Le chemin** : par « Avec Trooper » et ses règles (dessiné : le réseau peut le fermer), ou un modèle à part
   « Affiche du magasin » que le réseau ouvre et ferme séparément ?

    php panel/docs/maquettes/cm-visuels-reseaux/rendre_affiche.php <buche.jpg> <dossier>
    php panel/docs/maquettes/cm-visuels-reseaux/rendre_post.php <buche.jpg> <dossier>
    node panel/docs/maquettes/cm-visuels-reseaux/capturer-post.cjs <banc> <dossier>

## Question 3 : le code (10/12/2026, Sam : « Oui code comme dessiné »)

Les trois questions : comme dessiné (Troop décline en 4:5 ; trois textes sans saisie ; par « Avec Trooper »).

- **Troop** (`trooper/src/affiches_boutique.php`, op `affiche_post {client, boutique, id, langues}` de `api/boutique.php`) :
  une conversation à part (`btq_affiche`, close : les retouches de l'affiche ne la reprennent pas), rôle `btq_post`, cinq
  outils (`design_system_visuels`, `modele_visuel`, `essayer_visuel`, `landing_lire`, `rendre_post`). Le serveur vérifie
  le dessin (1080 × 1350) et les trois textes (chaque langue demandée, 700 caractères, ni lien, ni @, ni #) ; refusé, la
  raison repart, trois essais. La même affiche et les mêmes langues : rendu sans repayer (`deja`). Budget « Affiches ».
  Le PNG : `affiche_fichier` avec `f=post`.
- **Le Marketing** (`marketing/app/api/social/src/agentboutique.php`) : `POST /integration/franchise/affiches {shop, cle,
  jour, visuel, texte, titre}` — le modèle `fp-trooper` et ses règles (jour ouvert, quota, heure `sfCmHeure`, réseaux,
  validation) ; le visuel contrôlé dans ses octets (PNG ou JPEG, 1080 × 1350) ; la clé `affiche:<n°>` gardée dans la
  proposition : un second appel rend le post existant (`deja`). « Avec Trooper » fermé : 403. Le calendrier rend
  `affiches {ouvert, langues, canaux, heure}`. Recette `api/social/bin/tests.php`, OpenAPI `social-agent-boutique.yaml`.
- **Le dashboard** (`panel/src/assistant_affiche.php`) : `POST /assistant/magasin/affiche/post` (la composition, gardée
  dans `affiche_post`) et `POST /assistant/magasin/affiche/programmer {shop, question, texte, jour}` (le PNG pris chez
  Troop, le texte gardé, rien du navigateur ; gardé dans `post_prog` ; 504 « issue incertaine » sans réponse, réservé
  6 min, jamais renvoyé). L'écran : `iaAfp*` de `dashboard.js`, `.ia-afp*` de `dashboard.css`.

| Capture | |
|---|---|
| `code-5-bouton-post.png` | « En faire un post » à côté de « Une autre version » |
| `code-6-post-composition.png` | Troop décline l'affiche et écrit trois textes |
| `code-7-post-a-programmer.png` | le post, trois textes au choix, le jour, « Programmer ce post » |
| `code-8-post-programme.png` | « Programmé lundi 14 décembre à 11:00 · Facebook et Instagram », le quota, « Voir dans Réseaux sociaux › » |
| `code-9-issue-incertaine.png` | le Marketing n'a pas répondu : issue incertaine, rien n'est renvoyé |

Gestes vérifiés au banc (`capturer-post-code.cjs`) : une seule composition, par la question ; l'envoi ne porte que
`{shop, question, texte, jour}` (ni visuel ni texte du navigateur) ; la ligne verte et le quota ; l'issue incertaine ;
« Avec Trooper » fermé : pas de bouton.

    php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
    node panel/docs/maquettes/cm-visuels-reseaux/capturer-post-code.cjs <banc> <dossier>

Pas encore vu en ligne : Troop qui décline avec le vrai Claude, la route du Marketing sur le vrai serveur, Meta.
