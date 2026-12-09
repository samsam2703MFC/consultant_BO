# Trooper dans l'Assistant IA du dashboard et dans le cockpit — conception (09/12/2026)

Maquettes : `panel/docs/maquettes/assistant-trooper/` (captures avant / après, `LISEZMOI.md`, `capturer.cjs`).

## L'intention

Sam veut que Troop, l'assistant vocal du PDG (`/trooper/`), soit **là où l'on travaille** plutôt qu'à une adresse à
part :

- **au dashboard du magasin**, l'Assistant IA montre l'agent choisi comme Troop le montre. C'est un personnage qui
  parle, avec sa bulle et son micro, et le travail de l'agent s'affiche à côté ;
- **au cockpit du consultant**, Troop et son back office deviennent un groupe du rail, « Assistant IA ». On n'ouvre
  plus un autre site pour parler à Troop ou pour le régler.

Ses mots : « l'agent dans une box à droite (en fonction de celui qui est sélectionné dans la frise du haut) et le
résultat de ce qu'il donne dans la partie droite, 1/3 l'agent Troop, 2/3 le résultat de son travail ». Pour le
consultant BO : « assistant IA paramètres (tout l'admin) et assistant IA de la marque équivalent à celui actuel mais
dans le panel du consultant ».

## Ce qui est décidé (Sam, 09/12/2026 : « 2. à faire, 3 oui, 4 montrer, oui, oui »)

| # | Question | Réponse |
|---|---|---|
| 1 | Dashboard : l'agent à droite (A) ou à gauche (B) ? | **Pas encore répondu.** Ce document suit **B**, ma recommandation : l'agent à gauche, le résultat à droite. Si Sam choisit A, seul l'ordre des deux boîtes change. |
| 2 | À l'arrivée sur un agent, quel onglet du résultat ? | **« À faire »** |
| 3 | La voix de Troop (ElevenLabs) pour les magasins ? | **Oui.** Elle est payée à la réponse et comptée dans le budget IA de 500 € du magasin. |
| 4 | Cockpit : montrer Troop ou déplacer son code ? | **Montrer.** Le code de Troop reste dans `trooper/`, et le socle multi-clients du 04/12/2026 ne change pas. |
| 5 | Garder `/trooper/` (le téléphone du PDG) ? | **Oui** |
| 6 | Sortir « Assistant · agents » d'Outils magasin ? | **Oui.** Elle s'appelle désormais **« Agents des magasins »** et passe dans le groupe Assistant IA. |

## Buts

1. **Dashboard › Assistant IA.** Sous l'en-tête (« Votre équipe aujourd'hui », la jauge du budget) et la frise des
   douze agents, qui ne changent pas, le panneau de l'agent devient deux boîtes :
   - à gauche, sur 1/3, **la boîte de l'agent**. Elle contient :
     - son portrait à l'humeur du jour, son nom, ce qu'il suit ;
     - la conversation : l'agent ouvre par son constat ;
     - ses questions toutes prêtes ;
     - la saisie, avec le micro, et sa réponse dite à voix haute.
   - à droite, sur 2/3, **le résultat**, en trois onglets :
     - **Sa réponse** : le texte long, les graphiques, les actions avec le bouton qui mène à la page ;
     - **À faire · n** : ouvert à l'arrivée ;
     - **Son rapport** : seulement pour les quatre agents qui en ont un (`AGT_RAPPORTS`).
   - Une question posée bascule sur « Sa réponse ».
   - « Bilan · Conversation » disparaît : la conversation est toujours dans la boîte de l'agent.
2. **Cockpit, groupe « Assistant IA » en tête du rail**, avec trois entrées :
   - **Assistant de la marque** : Troop tel qu'il est à `/trooper/`, en grand, dans la page du cockpit.
     - En haut, la frise des douze postes, à l'humeur du réseau.
     - À gauche, sur 1/3, Troop : le robot, la bulle, le micro, Trooper · Questions · Mémoire.
     - À droite, sur 2/3, le détail de ce qu'il dit : les cartes et graphiques de `#sous-bulle`, le rapport du matin,
       les questions en cours, la mémoire.
   - **Agents des magasins** : la page « Assistant · agents » d'aujourd'hui (`assistantCoachs`), déplacée telle quelle.
   - **Paramètres** : tout le back office de Troop (`/trooper/admin/`). Ses sections deviennent des onglets du
     cockpit :
     - Accès · Personnes · Budget · Postes · Rapports · Humeurs · Danses · Activité ;
     - plus **Moteur et clés**, c'est-à-dire les Réglages de la page de Troop (`#reglages`).
3. `/trooper/` et `/trooper/admin/` restent servis comme aujourd'hui : au téléphone, et pour qui y va directement.

## Non-buts

- Pas de copie du code de Troop dans `shared/`, `consultant/` ou `panel/`. Ses pages ne sont pas refaites dans
  l'application du consultant.
- Aucune lecture de `ai_tro_*` hors de `trooper/`. Le dashboard continue de passer par `boutique.php`, de serveur à
  serveur.
- On ne change pas ce que Troop sait faire : son moteur, ses mesures, ses humeurs, ses rapports.
- On ne change pas l'Assistant IA au téléphone (sous 900 px). Les deux boîtes s'empilent, l'agent au-dessus.
- Pas de nouveau réglage du budget : le magasin le lit, il ne le règle pas, comme aujourd'hui.

## Anti-buts (ce qui en ferait un échec même si « ça marche »)

- Que la voix parte sans être comptée, ou qu'elle passe le budget épuisé.
- Qu'un texte venu du navigateur soit dit par la voix de Troop. La voix ne dit que des réponses gardées, relues au
  serveur.
- Un deuxième back office de Troop qui divergerait du premier. Les onglets du cockpit doivent montrer **les mêmes
  pages**.
- Une boîte de l'agent qui perd la question en cours de frappe quand le rapport ou les « à faire » se redessinent.
  C'est la règle actuelle de `.ag-d-k`.
- Un retour des pilules ou des badges. Les suggestions de Troop deviennent des rectangles arrondis, comme le reste du
  design system. L'état se dit par la couleur du texte, jamais par une bande sur le bord d'une carte.

## Contraintes

- **Le socle WSB** (04/12/2026) : Trooper est un socle multi-clients et L'Atelier By en est le client n°1. Le cockpit
  l'**encadre**. Tout ce qui est propre à l'encadrement doit être une option de Troop qui ne sait rien du cockpit, par
  exemple un mode « cadre » de sa page. Ce ne doit pas être du code de Troop recopié.
- **L'identité au cockpit** (corrigé après la relecture ; *mon choix*) :
  - En ligne, le cockpit est ouvert (`acces = "ouvert"`, `shared/bin/deploy.sh`) : personne ne s'y connecte, donc
    personne n'a de `cockpit_s`.
  - Ouvrir le back office de Troop sans connexion le livrerait, avec ses clés, à quiconque atteint le cockpit.
  - Donc **la connexion de Troop reste**, dans le cadre : ses identifiants de l'ERP, sa session `troop_s`.
  - Une fois connecté, on n'y revient pas avant l'expiration de la session de Troop.
  - Si le cockpit repasse en `console`, `cockpit_s` ouvre Troop sans connexion de plus, comme aujourd'hui.
  - « Le siège seulement » est donc tenu par Troop (onglet Accès), pas par le rail.
- **Le dashboard parle à Troop de serveur à serveur** :
  - par `trooper/public/trooper/api/boutique.php` ;
  - avec le jeton `erp_jeton_service` (en-tête `X-Service-Token`) ;
  - à l'adresse `tro_api_url` d'`erp_cles`, sinon ce serveur ;
  - chaque demande porte le client et la boutique.
- **Le budget** : chaque question, chaque écoute et chaque voix comptent dans le budget de la boutique.
  - Aujourd'hui, seule la question compte : elle reçoit le 402 `BUDGET_IA_EPUISE` du dashboard.
  - ElevenLabs est volontairement hors du budget (`TR_BTQ_VOIX_JOUR`, `trooper/src/boutiques.php`) : seule une limite
    de 80 phrases par jour s'applique.
  - `tr_btq_conso` ne sait chiffrer que Claude (`tr_cout_conso`).
  - Il faut donc chez Troop :
    - un prix de la voix (par caractère) et un de l'écoute (par minute) ;
    - un débit de la conso à chaque `voix` et `ecoute` ;
    - un refus de ces deux ops au budget épuisé.
  - Au budget épuisé, le micro et la voix sont fermés ; la réponse reste écrite. *Mon choix* : la dictée se paie, elle
    s'arrête avec le reste.
  - Les prix et l'extension au community manager : voir « Réponses attendues ».
- **Les tables** : rien de nouveau au dashboard (`panel_aia_*` existe). Si Troop doit garder quelque chose pour la voix
  des boutiques, c'est chez lui, en `ai_tro_*`, avec une migration de `trooper/`.
- **Le design** : `docs/DESIGN_SYSTEM.md`. Pas de badge ni de pastille ; des rectangles arrondis ; l'état par la couleur
  du texte.
- **Les tests** existants passent : `tests_assistant_agents.php`, `tests_assistant_rapports.php`,
  `tests_assistant_bureau.php`, `trooper/tests/equipe_boutique.php`.

## Les approches

### Dashboard : A ou B

- **A, l'agent à droite.** C'est la phrase de Sam (« dans une box à droite »). Mais on pose la question à droite et on
  lit la réponse à gauche, à rebours du sens de lecture.
- **B, l'agent à gauche.** On parle à gauche et on lit à droite, sur la plus grande part de l'écran. L'agent reste aussi
  sous le début de la frise. **Recommandé, en attente de Sam.**

### Cockpit : montrer ou déplacer

- **Montrer (choisi).** Le cockpit charge les pages de Troop dans un cadre, sous son rail et ses onglets.
  - Troop garde son code, son adresse et ses tests.
  - Le passage au socle WSB ne change que l'adresse du cadre (voir « Même origine maintenant »).
  - Le prix : deux options d'affichage à ajouter à Troop (voir plus bas), et une page de cockpit par entrée.
- **Déplacer (écarté).** On refait les pages de Troop dans l'application du consultant. C'est plus intégré, mais cela
  double le code et se défait au passage sur le socle.

### Comment le cockpit montre Troop (ma proposition, à confirmer par le constructeur)

- **Un cadre (`iframe`) même origine**, chargé de `/trooper/?cadre=cockpit` et de `/trooper/admin/?cadre=cockpit#<section>`.
  - Les onglets du cockpit changent le `hash` du cadre. Le back office route déjà par `location.hash` =
    `section/onglet`, et l'écoute de `hashchange` est en place.
  - En retour, le cadre dit sa section au cockpit par `postMessage`, pour que l'onglet suive. C'est le même procédé que
    Production au dashboard (`pfDate`).
- **`?cadre=cockpit` dans le back office** : sans `.barre` ni rail `.menu`, `.corps` sans marge à gauche, la bande des
  postes en haut du cadre. C'est ce que montre la maquette 4.
- **`?cadre=cockpit` dans la page de Troop**, sur un écran large :
  - la frise des postes en haut ;
  - Troop sur 1/3 ;
  - le détail sur 2/3. `afficherSuite` rend déjà `#puces` et `#sous-bulle` : ils passent dans la colonne de droite au
    lieu d'être sous la bulle.
  - Les onglets Trooper · Questions · Mémoire restent ceux de Troop.
- « Moteur et clés » charge les Réglages de la page de Troop (`#reglages`, ouverts par l'adresse :
  `reglagesParAdresse`).
- **La frise de l'Assistant de la marque** (*mon choix*) : choisir un poste montre à droite **sa fiche** (son humeur,
  ce qui la cause, son rapport du matin), lue comme le back office la lit déjà. Ce que Troop répond ne change pas : on
  lui parle comme à `/trooper/`. Trooper · Questions · Mémoire restent à gauche, une seule fois ; la colonne de droite a
  « Sa réponse » (le `#sous-bulle` de la dernière réponse) et « Le poste choisi ».
- **Même origine maintenant, origine propre plus tard** (*mon choix*) : le cadre est servi sous `/trooper/` du même
  serveur.
  - Le socle WSB aura son domaine. Pour que ce jour-là seul le réglage change, sans réécriture :
    - le cockpit et Troop ne se parlent que par `postMessage`, avec une liste d'origines permises lue des deux côtés
      (`tro_url` d'`erp_cles` côté cockpit) ;
    - jamais par le `hash` du cadre écrit depuis le cockpit, ni par le DOM du cadre.
  - La connexion reste celle de Troop (ci-dessus) : elle ne dépend pas de l'origine.
  - Le cookie de siège, lui, ne vaudra plus après le déménagement. C'est accepté.

## Le dashboard en détail

- **Le code** : `panel/public/dashboard/dashboard.js` et `dashboard.css`. Les classes actuelles :
  - `.ag-h` : l'en-tête ;
  - `.ag-g` : la frise ;
  - `.ag-d` : le panneau, qui devient la grille des deux boîtes ;
  - `.ag-d-q` : la question, qui passe dans la boîte de l'agent ;
  - `.ag-d-k` : les « à faire » et le rapport, qui passent dans les onglets du résultat.
- **Le portrait** : celui de Troop à l'humeur, déjà lu par l'op `equipe`.
- **L'ouverture de l'agent** : sa phrase du jour, tirée de ce qui le fait le plus souffrir (la première ligne de
  `agtAFaire`). S'il n'a rien à faire, la phrase de son humeur. Sans modèle et sans coût : par règles, comme les
  « à faire ».
- **Le micro** :
  - le navigateur enregistre et l'envoie au serveur du dashboard ;
  - celui-ci l'envoie à l'écoute de Troop (op `ecoute` de `boutique.php`, Scribe), compte la conso, et rend le texte
    dans la saisie ;
  - le franchisé relit avant d'envoyer, l'envoi n'est jamais automatique.
- **La voix** : après une réponse, un bouton « Écouter » (pas de lecture automatique la première fois ; voir « laissé au
  constructeur »).
  - Le serveur du dashboard relit la réponse **gardée** (`panel_aia_question`, par son numéro) et demande sa voix à
    Troop.
  - Aujourd'hui l'op `voix` de `boutique.php` ne dit que la dernière phrase du community manager
    (`btq.phrase.<client>.<boutique>`). Il faut une op de plus, par exemple `voix_agent`. Elle :
    - reçoit de serveur à serveur la partie parlée d'une réponse et l'agent ;
    - choisit la voix et le ton (crie à l'humeur 5, comme `tr_btq_voix`) ;
    - compte par la limite du jour (`TR_BTQ_VOIX_JOUR` ou sa sœur) ;
    - rend le mp3 et ses temps, pour que la bulle suive les mots comme à `/trooper/`.
- **La partie parlée et le détail** (*mon choix*) : les réponses du dashboard sont en JSON (`amSchema`), pas en
  `[[ecran]]`. Leur champ `resume` (une phrase, 25 mots au plus, « comme on le dirait ») va dans la bulle et dans la
  voix ; le reste va dans « Sa réponse ». Le schéma ne change pas.
- **Le micro et HTTPS** : le site est servi en https (`https://185.180.206.46/…`), le micro de `/trooper/` y marche
  déjà. Le commentaire « servi en http » de `dashboard.js` (le scan de l'étiquette) est daté.
- **Le budget** : la jauge reste dans l'en-tête et le détail au survol gagne « voix » et « écoute ». Épuisé : la saisie
  et le micro sont fermés, « Écouter » disparaît. Les « à faire », les rapports et Mes modèles restent.
- **« Transmettre au bureau »** (sans réponse) reste sous la réponse, dans l'onglet « Sa réponse ».
- **Le Spécialiste vente des Offres** (`offres.js`) ne change pas.

## Le cockpit en détail

- **Le rail** (`shared/public/assets/js/app.js`, groupes vers les lignes 1470–1530) :
  - un groupe « Assistant IA » en tête ;
  - `assistantCoachs` sort d'« Outils magasin » sous le nom « Agents des magasins » ; son identifiant de page et son
    adresse ne changent pas ;
  - deux pages nouvelles, par exemple `assistantMarque` et `assistantParametres`, qui posent chacune un cadre.
- **Les accès** : le siège seulement, comme le back office de Troop aujourd'hui. Les personnes et les accès de Troop
  restent réglés dans Troop (onglet Accès).
- **Hauteur** : le cadre prend la hauteur de la page du cockpit, sans double barre de défilement. Le cadre dit sa
  hauteur par `postMessage`, ou la page lui donne `100vh` moins l'en-tête.

## Ce qui est laissé au constructeur

Ses choix, à dire dans le plan :

- le nom exact du paramètre de cadre et de l'op de voix ;
- le découpage de `dashboard.js` (un module `assistant-troop.js` si la part du dashboard dépasse quelques centaines de
  lignes) ;
- le format du message `postMessage` entre le cockpit et Troop (section, hauteur) ;
- la lecture automatique ou non de la voix après la première réponse d'une séance. Ma proposition : bouton
  « Écouter » seulement, la voix se paie ;
- la limite du jour de la voix d'une boutique (celle du community manager, ou une à part) ;
- les captures du banc après le code (`code-*.png` dans le dossier de la maquette), comme pour chaque module.

## À faire en même temps

- `panel/CLAUDE.md` (Assistant IA), `trooper/CLAUDE.md` (le mode cadre, l'op de voix) et `docs/PORTAILS.md` (le groupe
  du rail).
- Les vidéos d'instruction de l'Assistant IA (21-*, 22-06, 24-01, 12-01) montrent l'écran d'avant : à retourner.

## Réponses attendues de Sam

1. **A ou B** (point 1 de la maquette) : ce document suit B.
2. **Le prix de la voix.**
   - *Ma proposition* : les prix d'ElevenLabs de la facture (par 1 000 caractères dits, par minute écoutée), réglés
     dans Troop › Budget et multipliés par le coefficient du client, comme Claude.
   - Le community manager (Réseaux sociaux › Créer un post) parle déjà avec la même voix, aujourd'hui hors budget.
     Il passe au budget lui aussi, pour une seule règle.
