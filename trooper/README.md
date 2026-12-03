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
- **La Formation, en lecture et en écriture** ; une suppression attend la
  confirmation du PDG dans Questions.
- **Le module Marketing et le site public Landing**, en lecture.
- **Les SMS** : Troop prépare le SMS, il ne part qu'après « Confirmer et
  envoyer » dans Questions.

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
- **Toujours le plus puissant** : `GET /v1/models` une fois par jour, le plus
  haut de gamme (Fable > Mythos > Opus > Sonnet > Haiku, puis la version) ;
  aujourd'hui `claude-fable-5-2`, `claude-opus-5-5` en relais.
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
                                             voix, ecoute, credit, salut, connexion
src/*.php                          base, schéma, caractère, Claude, dépôts, outils, boucle, missions, voix, SMS, crédit
bin/worker.php                     un sous-agent (ligne de commande)
tests/e2e_trooper.php              le test de bout en bout (faux serveur Claude, SQLite, vrais processus)
tests/e2e_cockpit.php              le mode cockpit (base MySQL de test)
```

## Vérifier

```bash
php trooper/tests/e2e_trooper.php
php trooper/tests/reparation_historique.php
```
