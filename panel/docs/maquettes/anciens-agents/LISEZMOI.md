# Retirer les anciens assistants : Mr. Pierre, le Coach, le Coach Vente

Demande de Sam (18/12/2026) : « n'utiliser que les agents AI connus, effacer tous les agents Pierre, coach et spécialiste
en vente (c'est du passé) ». Précision : le « spécialiste en vente » visé est l'**ancien Coach Vente**. Le Spécialiste
vente des douze agents de Troop (MET-27) reste, avec le métier qu'il a repris du Coach Vente (ton, objectifs 2026, ce
qu'il vérifie). Le Professeur n'est pas dans la demande : il ne change pas.

Captures : `node panel/docs/maquettes/anciens-agents/generer.cjs`. Le vrai gabarit du cockpit et les vraies valeurs de
départ (`donnees.php`, sans base). Les nombres des questions posées sont des exemples. L'après ne change que ce que la
maquette propose.

## Ce qui se voit encore aujourd'hui

| Où | Ce qu'on voit | Après |
|---|---|---|
| Cockpit › Assistant IA › Agents des magasins, onglet Spécialiste vente | le portrait du Coach Vente (`avatars/vente.png`) ; la phrase « …remplacent Mr. Pierre, le Coach, le Coach Vente et le Professeur… » ; « tous les coachs » | le portrait de Troop (MET-27) ; une phrase sans les anciens noms ; « tous les agents » (`avant-` / `apres-specialiste-vente.png`) |
| Même écran, onglet KPI | le portrait du Coach Vente en tête de colonne | le portrait de Troop (`avant-` / `apres-kpi.png`) |
| Même écran, onglet Questions posées › Par agent | « Mr. Pierre », « Le Coach », « Coach Vente » sur les questions d'avant le 04/12/2026 | une seule ligne grise « Avant les agents (jusqu'au 04/12/2026) », en dernier (`avant-` / `apres-questions.png`) |
| Dashboard › vidéos d'instruction | « Les deux coachs » (Mr. Basile et Le Coach), « Le Coach Vente », « Comparer un prix à la concurrence » | retirées du catalogue (`videos.json`) |
| Dashboard › vidéos d'instruction | la série Promotions (6 vidéos) et « L'Assistant IA » montrent les anciens assistants | à retourner (voir « À trancher ») |
| Dashboard › Promotions, en-tête des bundles | `avatars/vente.png` quand Troop ne rend pas de portrait | le portrait de Troop du Spécialiste vente, fichier du dépôt |

Au dashboard lui-même, les anciens assistants ne se montrent plus depuis le 04/12/2026 : rien d'autre ne change à l'écran.

## Ce qui part du code (rien de visible)

- `AM_COACHS` (`panel/src/assistant_magasin.php`) perd `pierre` et `coach`. `vente` garde sa clé, pour que le réglage
  `assistantCoachs.vente` publié au cockpit reste lu tel quel. Son nom de départ devient « Spécialiste vente ».
- `AM_TON_DEFAUT = 'pierre'` : c'est le moteur des dix autres agents (la fiche du magasin). Il prend un nom neutre
  (`commun`), sans personnage : chaque agent parle déjà par `agtPersona`.
- `amDemander` sans agent (le chemin `amPersona($ton)` et son repli sur Mr. Pierre) est retiré : toute question a un agent.
  Les tests qui l'appelaient avec `pierre` ou `coach` (`tests_coach_objectifs`, `tests_assistant_agents`,
  `consultant/bin/tests_historique`) et la sonde `tools/sonde_assistant_halle.php` passent par un agent.
- Les portraits `pierre.svg`, `coach.svg`, `vente.png` sont effacés ; les scénarios de tournage `21-03-coachs`,
  `21-04-coach-vente` et leurs données (`mocks/71_assistant.js`) aussi.
- Les commentaires « le Coach Vente » deviennent « le Spécialiste vente » (bundles, assistant_vente, coach_objectifs,
  cibles_reseau, l'index de l'API, dashboard.js, bundles.js).
- La base ne perd rien : les questions d'avant gardent leur clé (`pierre`, `coach`, `vente`) dans `panel_aia_question.coach`.

## À trancher

1. **Les vidéos qui montrent les anciens assistants** : retirer tout de suite « Les deux coachs », « Le Coach Vente » et
   « Comparer un prix à la concurrence » du catalogue (recommandé), et retourner ensuite la série Promotions et
   « L'Assistant IA » avec les agents ? Ou tout garder jusqu'au retournage ?
2. **Les questions d'avant le 04/12/2026** : une ligne grise « Avant les agents » (recommandé), ou les sortir des
   statistiques ?
3. **Le ton de départ** commence par « Coach business de pointe… ». Le récrire en « Spécialiste de la vente au
   comptoir… » ? Seule la valeur de départ change : un ton publié au cockpit reste tel quel.

## Code (18/12/2026, Sam : « Coder avec les recos »)

Les trois recommandations sont codées.

- **Vidéos** : « Les deux coachs », « Le Coach Vente » et « Comparer un prix à la concurrence » sont retirées du registre
  (`videos.json`, 349 vidéos) avec leurs fichiers et leurs scénarios. Les données de tournage (`mocks/71_assistant.js`)
  n'ont plus que le Professeur.
- **Les questions d'avant** : `amNomGarde` (le nom d'une question gardée) et `amParAgent` (« Par agent » du cockpit)
  réunissent `pierre`, `coach` et `vente` en une ligne « Avant les agents (jusqu'au 04/12/2026) », en gris
  (`.ac-bar.ancien`), en dernier. Le PDF d'une ancienne réponse dit le même nom.
- **Le ton** du métier commence par « Spécialiste de la vente au comptoir en boulangerie-pâtisserie. » ; le réglage déjà
  publié au cockpit garde le sien tant qu'on ne le republie pas. Une publication ne garde plus de clé `pierre` ou `coach`.
- **Ailleurs** : le portrait de Troop (MET-27) dans l'écran du cockpit et dans les deux écrans des Promotions (bundles) ;
  le manuel « Chiffres clés » (Formation) dit « Spécialiste vente » et, en néerlandais, « Verkoopspecialist ».

Captures du code : `code-specialiste-vente.png`, `code-kpi.png`, `code-questions.png` (`node panel/docs/maquettes/anciens-agents/capturer-code.cjs`, le vrai gabarit, « Par agent » rendu par `amParAgent`).

Tests verts : `tests_coach_objectifs` (66), `tests_assistant_agents` (125), `tests_assistant_ia`, `tests_bundles`,
`consultant/bin/tests_historique`, `tests_controles_photos`, `tests_cibles_reseau`, `formation/bin/tests_manuel_chiffres`,
`tests_equipe_ia`, et les deux tests bloquants de `shared/`.

**Reste à retourner** (les vidéos en ligne montrent encore les anciens assistants) : la série Promotions
(`scenarios/12-*.js`, `mocks/12_promotions.js`), « L'Assistant IA » (`21-assistant-ia.js`) et « Paramètres »
(`24-parametres.js`, une phrase sur le Coach Vente).
