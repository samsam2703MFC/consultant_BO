# 21 · Achats › un test d'écran de la frappe, lancé à la main au banc

**Codé le 05/12/2026 : variante A** (`panel/bin/frappe_banc.cjs:1`, les cinq gestes à `:62` ; l'en-tête de
`panel/bin/tests_achats.php:11` ; `panel/docs/maquettes/clients-panel/banc/banc.php:12` ; `panel/CLAUDE.md`, Achats).

- Le prototype tel quel, sauf le début : l'adresse est contrôlée avant de charger Playwright, et Playwright absent se
  dit en clair (code 2, comme une adresse hors de 127.0.0.1).
- Se lance à la main : le banc démarré avec `BANC_ACCES=panel`, puis `node panel/bin/frappe_banc.cjs http://127.0.0.1:<port>`.
  Le déploiement ne le voit pas (ni `tests_*.php`, ni sous `public/`).
- Tests : `php panel/bin/tests_achats.php`, trois vérifications « 21 : … » sans navigateur (hors du déploiement ; ses
  champs, gestes et classes existent encore dans `achats.js` ; refus hors de 127.0.0.1).
- Capture : `ETAPE=code … capturer.cjs` → `code.png`, `sorties-code.json` : 5 ✓ et code 0 sur le code d'aujourd'hui,
  3 ✗ et code 1 avec l'`achats.js` d'avant les correctifs.

**Décision de Sam.** `| 21 | 7 | A2, un test d'écran de la frappe | oui : un script lancé à la main au banc, hors des tests
du déploiement |`

**Aujourd'hui** (`avant.png`). Rien ne tape dans les écrans d'Achats.

- `php panel/bin/tests_achats.php` : 215 ok, 0 KO. B4 et B5 (`audit-complet-2026-12-05/7-achats.md:341-358`, corrigés
  par 5ac16f454) y sont gardés par un motif cherché dans le texte d'`achats.js` (`tests_achats.php:708` :
  `rendreEnPlace()` après `livre`, `colis`, `compte` ; `:710` : plus de `rendre()` à la première lettre). Les lignes
  `:171-210` rejouent des écouteurs dans node, sur des champs simulés, sans navigateur.
- Le déploiement (`.github/workflows/deploy.yml:88-90`, `:108`) lance `node --check` sur `*/public/**/*.js` et les
  `*/bin/tests_*.php`. À l'audit, 187 tests passaient pendant que la saisie se perdait (`7-achats.md:498`).
- Une autre façon d'écrire la même faute (un `rendre()` ailleurs, un focus perdu) passerait.

**Proposé** (`apres.png`, `planche.png`). `panel/bin/frappe_banc.cjs` (`prototype.diff`, hors commit), lancé à la main :
`node panel/bin/frappe_banc.cjs http://127.0.0.1:8770`, le banc démarré avec `BANC_ACCES=panel`. Le nom ne commence pas
par `tests_` et le fichier n'est pas sous `public/` : le déploiement ne le voit pas.

- Cinq gestes, au clavier et à la souris (ou au doigt à 390 px), le banc des achats remis à zéro avant chacun :
  Inventaire « compté » 2, 3, 4 (bureau, puis téléphone) ; Réception de la 501 « livré » 1, 2, 3 ; Nouvelle commande
  « colis » 5, 1, 7 ; Livraison libre › + nouveau fournisseur, TVA `BE0999999999` puis nom `Techni`, lettre à lettre.
- Une ligne par geste (✓ ou ✗, attendu, lu), une phrase de fin, code de sortie 1 si une saisie se perd ou si la page lève
  une erreur. Environ 15 s. Toute requête hors de 127.0.0.1 est coupée.
- `ACHATS_JS=<fichier>` sert un autre `achats.js` : avec celui d'avant les correctifs (`git show
  5ac16f454^:panel/public/dashboard/achats.js`), il retrouve les fautes de l'audit : compté `2, —, 4` (bureau et
  téléphone), TVA `E0999999999B`, nom `echniT` ; « 3 geste(s) sur 5 perdent une saisie. », code 1. Sur le code
  d'aujourd'hui : « Les 5 gestes gardent ce qui est tapé. », code 0.
- Où le mettre :
  - **A, recommandée** : `panel/bin/`, à côté de `tests_achats.php`, comme le dit A2 (`p/bin`).
  - B : dans le banc (`panel/docs/maquettes/clients-panel/banc/`), avec le TF Buddy simulé qu'il demande.

**À coder.** Le fichier `panel/bin/frappe_banc.cjs` (le contenu de `prototype.diff`). Une ligne dans l'en-tête de
`tests_achats.php` (« la frappe : `panel/bin/frappe_banc.cjs`, au banc »), et une autre dans la page qui décrit le banc,
pour qu'on pense à le lancer quand `achats.js` change. Rien dans le produit. Pas d'appel à TF Buddy : seulement le banc
(`/banc/achats-raz`, les routes `/api/cockpit/dashboard/achats*` du banc).

**Tests.** C'est le test. Vérifié ici deux fois : sur le code d'aujourd'hui (5 ✓) et sur l'`achats.js` d'avant les
correctifs (3 ✗). `capturer.cjs` refait les deux passages et écrit `sorties.json`. Pour le rejouer :
`git apply prototype.diff` (ou `FRAPPE=<le fichier>`), puis
`BANC=http://127.0.0.1:8770 node panel/docs/maquettes/decisions-audit-complet/21-test-frappe-banc/capturer.cjs`.

**Incertain.**

- Le script dépend des sélecteurs d'Achats (`data-champ`, `data-act`, `.ach-fin .ach-aide`) : si l'écran change, il dit
  « geste impossible » plutôt que ✓. À tenir à jour avec l'écran.
- Il faut Playwright et Chromium sur la machine. Ils sont là au banc, pas forcément sur un poste.
- Livré et colis ne perdaient rien au banc même avant les correctifs (`correctifs/7-achats.md:13`) : ces deux gestes
  gardent ce qui tient aujourd'hui, ils n'ont jamais attrapé de faute.
- D'autres écrans tapent beaucoup (Livraison, Caisse). Le script est fait pour en recevoir, mais ils ne sont pas dans la
  décision.
