# Trooper dans l'Assistant IA et dans le cockpit — plan de réalisation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**But.** Trooper vient là où l'on travaille :
- au dashboard du magasin, l'agent choisi est à gauche (1/3), son travail à droite (2/3), avec la voix et le micro
  comptés au budget ;
- au cockpit, un groupe « Assistant IA » montre Troop et son back office dans un cadre.

**Architecture.**
- Troop (`trooper/`) gagne trois choses : le prix de la voix et de l'écoute dans le budget des boutiques, une op de voix
  pour les agents du dashboard, et un mode `?cadre=cockpit` pour sa page et pour son back office.
- Le dashboard (`panel/`) ajoute deux routes qui relaient vers Troop de serveur à serveur, et refait la page de
  l'Assistant IA en deux boîtes.
- Le cockpit (`shared/public/assets/js/`) ajoute deux pages-cadres, sur le modèle de « Cadre des tâches ».

**Technique.** PHP 8.3, JS sans framework, tests PHP en ligne de commande (SQLite pour Troop, fausses tables pour le
panel), captures Playwright au banc.

**Spec.** `docs/superpowers/specs/2026-12-09-assistant-trooper-design.md`

## Contraintes globales

- Aucun code de Troop hors de `trooper/`. Aucune lecture de `ai_tro_*` hors de Troop.
- Le dashboard ne parle à Troop que par `boutique.php` (`agtTroopAppel`, jeton `erp_jeton_service`).
- La voix ne dit jamais un texte venu du navigateur. Le serveur du dashboard relit la question gardée
  (`panel_aia_question`, son magasin).
- Les prix réglés par Sam :
  - la voix est payée par 1 000 caractères, `boutique.prix_voix`, défaut **0.30** € réels ;
  - l'écoute est payée par minute, `boutique.prix_ecoute`, défaut **0.01** € réels ;
  - les deux sont × le coefficient du client, comme le reste ;
  - le community manager paie aussi.
- Budget épuisé : `voix`, `voix_agent` et `ecoute` répondent 402, type `budget`, sans appel à ElevenLabs.
- Écran : pas de badge, pas de pastille, pas de bande colorée sur le bord d'une carte. L'état se dit par la couleur du
  texte. Le téléphone (sous 900 px) et la fenêtre modale de l'assistant ne changent pas.
- Dans le cockpit, la connexion de Troop reste celle de Troop. Cockpit et Troop ne se parlent que par `postMessage`,
  avec une vérification de l'origine.

## Points à surveiller à la relecture

1. Un enregistrement de moins d'une seconde, ou un refus du micro par le navigateur : un message, aucun appel compté.
2. Une réponse sans `resume`, ou une question d'un autre magasin : « Écouter » refuse (404), rien n'est compté.
3. Le budget s'épuise pendant une conversation : le micro et « Écouter » disparaissent au rendu suivant, et la réponse
   reste écrite.
4. Changer d'agent dans la frise pendant qu'une question attend : la réponse arrive dans la boîte de l'agent qui l'a
   reçue, sans écraser la saisie.
5. Le cadre du cockpit avant la connexion à Troop : le formulaire de connexion de Troop est visible dans le cadre ; il
   n'y a ni page blanche ni boucle de redirection.

---

### Task 1: Troop — la voix et l'écoute au budget, l'op `voix_agent`

**Fichiers**
- Modifier :
  - `trooper/src/boutiques.php` (voix, écoute, détail) ;
  - `trooper/src/voix.php` (durée de l'écoute) ;
  - `trooper/public/trooper/api/boutique.php` (route) ;
  - `trooper/public/trooper/api/admin.php` et `trooper/public/trooper/admin/admin.js` (deux prix) ;
  - `trooper/src/acces.php` (les prix dans l'état du budget).
- Tests : `trooper/tests/boutiques.php`.

**Interfaces produites**
- `tr_btq_prix(string $client): array{voix: float, ecoute: float}` : euros réels.
- `tr_btq_payer(string $client, string $boutique, string $nom, string $libelle, float $reel): void` :
  - insère une ligne `ai_tro_btq_depenses`, `genre = 'voix'`, `ref = 'voix:' . bin2hex(random_bytes(8))` ;
  - la dépense compte dans `tr_btq_depense`.
- `tr_btq_ouvert_ou_refus(string $client, string $boutique): void` : lève `TrRefusApi(…, 402, 'budget')` si
  `tr_btq_budget(...)['epuise']`.
- `tr_el_transcrire(...)` rend `['texte' => …, 'secondes' => float]` :
  - `secondes` = le `end` du dernier mot de Scribe ;
  - sinon, une estimation à partir de la taille : octets ÷ 4 000.
- L'op `voix_agent {client, boutique {id, nom}, texte, humeur}` → `{audio, alignement, budget}` :
  - `texte` est coupé à 400 caractères ;
  - mode `crie` si `humeur >= 5`.
- `tr_btq_budget_detail` rend en plus `voix` (montré). `textes` ne la compte plus.

**Étapes**
- [ ] Écrire les tests dans `trooper/tests/boutiques.php`, après « la dictée du gérant ».
  - `voix` compte : la dépense montrée monte de `round(strlen(texte)/1000 × 0.30 × 5, 2)`, à 0,01 près.
  - `ecoute` compte : faux Scribe avec `words[-1].end = 6` → 0,1 min × 0,01 × 5.
  - `voix_agent` dit le texte reçu, et le mode `crie` à l'humeur 5 :
    `end($el)['corps']['text'] === 'Votre panier baisse.'`.
  - Budget épuisé (réglage `boutique.budget_mois.atelier-by` à 0,01) :
    - `voix`, `voix_agent` et `ecoute` rendent 402 ;
    - le faux ElevenLabs n'a reçu aucun appel de plus.
  - Le détail rend `voix` > 0, et `questions + textes + pub + voix ≈ depense`.
- [ ] Lancer `php trooper/tests/boutiques.php`. Attendu : les nouveaux tests en échec.
- [ ] Coder.
  - Le faux ElevenLabs (`trooper/tests/faux_elevenlabs.php`) renvoie `words` dans sa réponse de Scribe s'ils
    manquent.
  - `admin.php` accepte `boutique_prix_voix` et `boutique_prix_ecoute`, au format `^\d{1,2}(\.\d{1,4})?$`.
  - `admin.js › budget()` : deux champs sous « Community manager des boutiques », enregistrés par `#b-ok2`.
- [ ] Relancer. Attendu : tout passe, y compris les 56 anciens tests.
- [ ] Commit « Troop : la voix et l'écoute des boutiques comptées au budget, op voix_agent ».

### Task 2: Dashboard serveur — les routes de la voix et de l'écoute

**Fichiers**
- Créer :
  - `panel/src/assistant_voix.php` ;
  - `panel/bin/tests_assistant_voix.php`.
- Modifier :
  - `panel/src/assistant_agents.php` : `agtBudgetDe` garde `detail.voix` ;
  - `shared/public/api/index.php` : deux POST, à côté de `/assistant/magasin/transmettre` ;
  - `panel/public/dashboard/api-index.json` : régénéré.

**Interfaces**
- Consomme : `agtTroopAppel`, `agtBoutique`, `agtBudgetDe`, `AGT_CLIENT`, `body()`, `Db::row`.
- Produit :
  - `POST /assistant/magasin/ecoute {shop, audio (base64, ≤ 4 Mo décodé), type}` → `{texte, budget}`.
    Refus :
    - 422 : audio illisible ou trop long ;
    - 402 : `{error, budget}` ;
    - 503 : Troop muet.
  - `POST /assistant/magasin/voix {shop, question}` → `{audio, alignement, budget}`.
    - Le texte est `reponse.resume` de la question gardée de ce magasin, sans le marqueur `[[…]]`.
    - L'humeur de l'agent qui a répondu n'est pas connue ici ; elle vaut 3.
    - Refus : 404 pour une question inconnue, d'un autre magasin ou sans `resume` ; 402 ; 503.
  - `wr_assistant_ecoute(?callable $appel = null): array` et `wr_assistant_voix(?callable $appel = null): array`.

**Étapes**
- [ ] Écrire les tests, sur le modèle de `tests_assistant_bureau.php` (fausse `Db`, faux appel).
  - La voix part avec `op = voix_agent`, `texte` = le `resume` gardé, et `boutique.id` du magasin.
  - Un `texte` dans le corps est ignoré.
  - Une question d'un autre magasin donne 404, et aucun appel ne part.
  - Un 402 de Troop donne 402, avec le budget.
  - L'écoute passe l'audio et le type tels quels ; sans audio, 422 et aucun appel.
  - Troop muet (code 0) donne 503.
- [ ] Lancer. Attendu : échec (le fichier manque).
- [ ] Coder `assistant_voix.php`.
  - Il commence par les mêmes en-têtes et la même garde que `assistant_bureau.php`.
  - Brancher les routes dans `index.php`.
  - Lancer `python3 panel/tools/dashboard-api-index.py`.
- [ ] Lancer les tests, puis `php shared/bin/tests_noms_globaux.php` et `php shared/bin/test_chargement.php`.
- [ ] Commit « Dashboard : la voix et l'écoute de l'agent, relayées à Troop ».

### Task 3: Dashboard écran — l'agent à gauche, son travail à droite

**Fichiers**
- Modifier :
  - `panel/public/dashboard/dashboard.js` (bloc Assistant IA, autour des lignes 6140 à 6740) ;
  - `panel/public/dashboard/dashboard.css` (classes `.tq-*`).
- Captures :
  - `panel/docs/maquettes/assistant-trooper/capturer-code.cjs` ;
  - `code-*.png`.

**Interfaces**
- Consomme les routes de la tâche 2, `iaAgentQuoi`, `iaBilan`, `iaBureau`, `iaSaisie`, `iaJauge`.
- Produit, dans l'état de l'assistant :
  - `IA.onglet` ∈ `'rep' | 'af' | 'rap'` : `'af'` au clic sur un agent, `'rep'` à l'envoi d'une question ;
  - `IA.micro` ∈ `null | 'ecoute' | 'envoi'`.
- Produit, dans le code :
  - `iaTroop(a)` : la page en deux boîtes ;
  - `iaAgentQuoi(a, part)`, avec `part` ∈ `'faire' | 'rapport' | undefined` (undefined : les deux, comme avant).

**Comportement**
- Seule la page change (`iaPageRendre`, quand `iaSurPage()` est vrai). Sous l'en-tête sans « Bilan ·
  Conversation », et sous la frise : `<div class="tq">`, avec `.tq-a` (1fr) à gauche et `.tq-r` (2fr) à droite.
- Boîte de l'agent `.tq-a` :
  - portrait à l'humeur, nom, humeur (`agHumeur`), fonction ;
  - la conversation : son constat d'ouverture, puis chaque question et son `resume` ;
    - le constat d'ouverture : le premier « à faire » (`faire`), sinon `agPhrase(a)`, sinon le texte `rien` de
      `iaAgentQuoi` ;
    - sous chaque réponse de l'agent : « Écouter », si le budget est ouvert et que la question a un numéro ;
  - les questions toutes prêtes, puis la saisie avec le micro.
- Sans agent choisi, la même boîte en « Votre équipe » : l'icône de l'assistant, les tuiles de `iaQ()`.
- Boîte du résultat `.tq-r` :
  - onglets en `.fi-segc` du dashboard : « Sa réponse » · « À faire · n » · « Son rapport » (ce dernier seulement si
    `a.rapport`) ;
  - « Sa réponse » : le corps de `iaBilan()` sans la saisie ni les tuiles, et sans « Continuer en conversation » ;
  - l'onglet garde la classe `.ag-d-k` pour que la relecture du rapport le redessine (`k.dataset.part`).
- Micro (`MediaRecorder`) :
  - un clic démarre, un second arrête ; 60 s au plus ;
  - le texte reçu va dans `IA.saisie`, sans envoi ;
  - caché sans `navigator.mediaDevices`, si le budget est épuisé ou si Troop est muet.
- « Écouter » : `new Audio('data:audio/mpeg;base64,…')` ; un second clic coupe.
- La bulle de la jauge ajoute la ligne « Voix et écoute ».

**Étapes**
- [ ] Coder.
- [ ] Au banc, avec le serveur assemblé et la fausse API (même harnais que `capturer.cjs`), écrire `capturer-code.cjs`
  qui prend :
  - `code-1-arrivee.png` : l'agent choisi, onglet « À faire » ;
  - `code-2-reponse.png` : après une question ;
  - `code-3-budget-epuise.png`.
- [ ] Lancer `php panel/bin/tests_assistant_agents.php`, `php panel/bin/tests_assistant_rapports.php` et
  `php panel/bin/tests_assistant_bureau.php`. Attendu : tout passe.
- [ ] Commit « Dashboard : l'Assistant IA en deux boîtes, l'agent à gauche (B) ».

### Task 4: Troop — le mode cadre du back office et de la page

**Fichiers**
- Modifier :
  - `trooper/public/trooper/admin/admin.js` et `admin.css` ;
  - `trooper/public/trooper/app.js` et `app.css`.

**Interfaces produites**
- `?cadre=cockpit` pose `document.documentElement.classList.add('cadre')`.
- Messages vers le parent, toujours avec `targetOrigin = location.origin` :
  - `{troop: 'section', section}` : le back office, à chaque `hashchange` ;
  - `{troop: 'hauteur', h}` : les deux pages.
- Messages reçus : `{troop: 'aller', section}`, accepté seulement si `ev.origin === location.origin` ; le back office
  pose alors `location.hash`.

**Comportement**
- Back office : `.barre` et `.menu.rail` sont cachés, `.corps` sans marge, la bande des postes en haut.
- Page de Troop, sur un écran de 900 px ou plus :
  - grille `1fr 2fr` ;
  - à gauche, la scène, la saisie (`.bas`) et les onglets ;
  - à droite, `#sous-bulle` et `#puces`, déplacés dans `#cadre-droite` au démarrage ;
  - au-dessus, `#frise` : les agents de `accueil.php` (`S.agents`), portrait et nom, l'humeur par la couleur du nom ;
  - un clic appelle `montrerAgent(i)` et remplit l'onglet de droite « Le poste choisi » : portrait, humeur, phrase,
    heure de la mesure, et ses trois derniers rapports lus dans `questions.php` (`genre === 'rapport' && role === id`) ;
  - onglets de droite : « Sa réponse » · « Le poste choisi ».

**Étapes**
- [ ] Coder.
- [ ] Vérifier au banc (port 8098) que `/trooper/?cadre=cockpit` et `/trooper/admin/?cadre=cockpit#postes` se
  dessinent sans console d'erreur, et que la page sans `cadre` est inchangée (capture avant / après).
- [ ] Lancer `php trooper/tests/acces.php`. Attendu : tout passe.
- [ ] Commit « Troop : le mode cadre de sa page et de son back office ».

### Task 5: Cockpit — le groupe Assistant IA

**Fichiers**
- Modifier :
  - `shared/public/assets/js/app.js` : titres vers la ligne 1207, adresses vers la ligne 412, rail vers la ligne 1505,
    drapeaux vers les lignes 1571 et 1576, `vals*` ;
  - `shared/public/assets/js/templates.js` ;
  - `docs/PORTAILS.md`.

**Interfaces**
- Écrans `assistantMarque` (adresse `assistant-marque`) et `assistantParametres` (adresse `assistant-parametres`,
  `?s=<section>`).
- Drapeaux `isAsm`, `isAsp`.
- Gabarits `tplAssistantMarque` et `tplAssistantParametres`.

**Comportement**
- Le groupe `['Assistant IA', …]` est le premier du rail. Il contient :
  - `assistantMarque` « Assistant de la marque » ;
  - `assistantCoachs` « Agents des magasins » ;
  - `assistantParametres` « Paramètres ».
- « Outils magasin » perd son entrée.
- Assistant de la marque : un cadre `/trooper/?cadre=cockpit`, haut de `calc(100vh - 110px)`.
- Paramètres :
  - onglets `.fi-segc` : Accès · Personnes · Budget · Postes · Rapports · Humeurs · Danses · Activité · Moteur et
    clés ;
  - les huit premiers chargent une seule fois `/trooper/admin/?cadre=cockpit#<section>`, puis envoient
    `{troop:'aller'}` ;
  - « Moteur et clés » charge `/trooper/?cadre=cockpit#reglages` ;
  - le cadre dit sa section en retour, et l'onglet suit.
- L'adresse de Troop vient de `tro_url` dans la config, sinon `/trooper/`. Les messages ne sont acceptés que de cette
  origine.

**Étapes**
- [ ] Coder.
- [ ] Au banc (port 8099, siège simulé de `capturer.cjs`), capturer `code-4-cockpit-marque.png` et
  `code-5-cockpit-parametres.png`.
- [ ] Lancer `php shared/bin/tests_noms_globaux.php` et `php shared/bin/test_chargement.php`.
- [ ] Commit « Cockpit : le groupe Assistant IA (Troop dans le cockpit) ».

### Task 6: la documentation et la vérification d'ensemble

- [ ] Mettre à jour :
  - `panel/CLAUDE.md` › Assistant IA (les deux boîtes, la voix, le micro) ;
  - `trooper/CLAUDE.md` (prix de la voix, `voix_agent`, mode cadre) ;
  - la section « Code » du `LISEZMOI.md` de la maquette, avec les captures `code-*`.
- [ ] Relancer tous les tests touchés :
  - `trooper/tests/boutiques.php`, `acces.php`, `equipe_boutique.php` ;
  - `panel/bin/tests_assistant_*.php` ;
  - `shared/bin/tests_noms_globaux.php`, `test_chargement.php`.
- [ ] Une relecture fraîche de toute la branche.
- [ ] Commit et push sur `claude/modest-edison-fffcvz`.
