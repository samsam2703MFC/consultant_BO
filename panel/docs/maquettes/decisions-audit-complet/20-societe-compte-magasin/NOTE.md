# 20 · Livraison › Bureaux : la société d'une demande, créée par le compte du magasin

**Codé le 05/12/2026 : variante B** (`panel/src/bureaux_dev.php:361` `bdvSocieteMagasin`, `:339` `bdvSocieteListe`,
`:328` `bdvSocieteDonnees`, l'appel à `:993` dans `wr_bureaux_dev_valider`, l'en-tête à `:19` ; le banc :
`panel/docs/maquettes/clients-panel/banc/banc.php:441` `bancTrace`, `clients_sim.php:175` les routes B2B du point 19).

- À la validation, après `tfaBonMagasin` : `tfaMagasin POST …/b2b/clients/vat-lookup`, puis
  `tfaEcrireMagasin POST …/b2b/clients`, le seul `vat_number` dans les deux corps. Aucun compte du cockpit.
- « Déjà là », les deux formes du panel : `already_added` (à la vue ou à la création, `data` ou la réponse elle-même,
  comme `ApiClient::post`) et le refus `CLIENT_ALREADY_EXISTS`. Le numéro se lit dans la réponse, sinon dans la liste
  des entreprises du magasin, là où le panel le lit (`GET …/b2b/clients`, `B2BClientRepository::getList` : `id`,
  `tax_number`), au compte du magasin. Introuvable : 409 (« ajoutez-la dans Clients › Entreprises »), pas de bureau.
- Les erreurs : sans réponse 504 « issue incertaine », jamais rejoué ni relu ; session expirée (`magasinExpire`, dès la
  vue si elle rend 401) ; refus 403 (« …qui la refuse ici… ») ; autre 502 avec la raison de TF Buddy.
- `bdvCreer` (questionnaire, saisie) : inchangé, `bdvSociete` et les comptes du cockpit.
- `bancTrace` ne s'écrit que si `banc-trace.jsonl` existe (le script de capture le pose, puis l'efface).
- Tests : `php panel/bin/tests_bureaux_dev.php` (20 vérifications « 20 : … », `:305`). Capture : `capturer.cjs code` →
  `code.png` (quatre écritures, toutes « magasin »), `code-tiroir.png`, `code-ecran.png`, `requetes-code.json`.
- Incertain : la forme réelle des réponses de TF Buddy (où est l'id, quel code porte `CLIENT_ALREADY_EXISTS`) n'est lue
  que dans le code du panel ; rien n'est essayé contre le vrai TF Buddy.

**Décision de Sam.** `| 20 | 6 | la société d'une demande de bureau créée par le compte du cockpit | oui : le compte du
magasin seul, à la validation, une fois vérifié dans le code du panel TF Buddy que ce compte en a le droit ; le
questionnaire public garde le compte du cockpit |`

**Aujourd'hui** (`avant.png`, `tiroir-avant.png`, `ecran-avant.png`, `requetes-avant.json`).

- `panel/src/bureaux_dev.php:9-18` : la société d'une demande se crée avec les comptes du cockpit (`pclTf`). Le bureau,
  lui, se crée au compte du magasin.
- À la validation (`wr_bureaux_dev_valider`, `:906`) : le compte du magasin est contrôlé (`tfaBonMagasin`, `:915`).
  Sans société (`:921-925`), `bdvSociete` (`:310-322`) envoie `POST /shops/3/clients/vat-lookup` puis
  `POST /shops/3/clients` par `pclTf`. `clients_panel.php:600-604` essaie sur ces routes le consultant d'abord, le
  magasin en dernier. Ensuite `onboard` et `members` partent au compte du magasin (`tfaEcrireMagasin`, `:929`, `:941`).
- Au banc, la trace du TF Buddy simulé (une demande fictive sans TVA, TVA `BE0999000222` donnée au tiroir) :

| Compte | Écriture | Code |
|---|---|---|
| cockpit (consultant) | `POST /shops/3/clients/vat-lookup` | 200 |
| cockpit (consultant) | `POST /shops/3/clients` (TVA, nom, adresse, e-mail, téléphone) | 201 |
| magasin | `POST /panel/shops/3/offices/onboard` | 200 |
| magasin | `POST /panel/shops/3/offices/40/members` | 200 |

**Le panel TF Buddy** (`/home/user/TFB-Panel`, `858a51c`, lu sans rien modifier) : le compte du magasin y crée bien la
société.

- Le compte : `core/ApiClient.php:36-44`, `Authorization: Bearer` et le jeton de la session connectée, donc le magasin.
  `core/middleware/AuthMiddleware.php` ne contrôle que la session, la licence et la redevance.
- L'écran « Firmy B2B » (`views/page_components/navigation_items.twig:16`) a l'ajout par TVA
  (`views/b2b/clients/index.twig:2555-2597`, `already_added` à `:2572`, `CLIENT_ALREADY_EXISTS` à `:2599`).
- Les routes : `core/Routes/B2B/ClientRoutes.php:57-66` (`/ajax/b2b/clients/vat-lookup`, `/ajax/b2b/clients`) →
  `controllers/B2B/ClientController.php:310-330` (`vatLookup`) et `:335-355` (`createFromVat`). Le magasin vient de la
  session (`getShopId`, `:277-281`), sans autre contrôle de droit.
- Les appels à TF Buddy : `repositories/B2B/B2BClientRepository.php:155-161`
  (`POST /panel/shops/{s}/b2b/clients/vat-lookup`) et `:166-172` (`POST /panel/shops/{s}/b2b/clients {vat_number}` ;
  « s'il existe déjà, rend ses données avec `already_added` »).
- La route du cockpit (`POST /shops/{s}/clients`) n'est prouvée au jeton du magasin que pour un particulier :
  `repositories/B2C/B2CClientRepository.php:13-16`, `services/B2C/B2CClientService.php:9-40` (sans `vat_number`).
- L'accueil des bureaux du panel réutilise la société existante (`public/assets/js/offices-onboarding.js:1`).

**Proposé** (`apres.png`, `tiroir-apres.png`, `ecran-apres.png`, `requetes-apres.json`, `planche.png`). Prototype hors
commit : `prototype.diff`, 72 lignes, avec les routes B2B du banc du point 19.

- **B, recommandée** : à la validation, les routes B2B du panel, celles vérifiées ci-dessus, au compte du magasin seul.
  Nouvelle fonction `bdvSocieteMagasin(int $shop, string $tva)` :
  - `tfaMagasin('POST', '/panel/shops/{s}/b2b/clients/vat-lookup', {vat_number})` ; si `already_added`, son id ;
  - sinon `tfaEcrireMagasin('POST', '/panel/shops/{s}/b2b/clients', {vat_number})` : VIES remplit la société.
  - Trace au banc : `magasin POST …/b2b/clients/vat-lookup 200`, `magasin POST …/b2b/clients 201`, puis `onboard` et
    `members`, toujours au compte du magasin. Le message ne change pas : « Bureau créé depuis la demande. »
- A : les routes d'aujourd'hui (`/shops/{s}/clients`), forcées au compte du magasin. Le corps est gardé (e-mail,
  téléphone). Mais le panel ne prouve ce compte sur cette route que pour un particulier.
- Les erreurs, comme les autres écritures au magasin :
  - sans réponse : 504, « issue incertaine » ;
  - session expirée : `magasinExpire` ;
  - refus : `tfaRefusMagasin`, « La société se crée avec le compte TF Buddy du magasin, qui la refuse ici… » ;
  - autre : 502.
- Le questionnaire public (`bdvCreer`, `:328`, `:345`, `:351`) ne change pas : il garde `bdvSociete` et le compte du
  cockpit, car une page publique n'a pas de session du magasin.

**À coder.**

- `panel/src/bureaux_dev.php` : `bdvSocieteMagasin` ; `wr_bureaux_dev_valider` l'appelle à la place de `bdvSociete`
  (`:923`). L'en-tête (`:9-18`) dit les deux comptes.
- TF Buddy : `POST /panel/shops/{s}/b2b/clients/vat-lookup` (une lecture), puis `POST /panel/shops/{s}/b2b/clients`,
  le compte du magasin seul. Rien de nouveau gardé au cockpit : `panel_bureau_dev.societe_id` existe déjà.
- Au banc : les routes B2B du point 19 (`clients_sim.php`). La trace `bancTrace` du prototype (`banc.php`,
  `banc-trace.jsonl`) peut rester, pour voir le compte de chaque appel.

**Tests.**

- `panel/bin/tests_bureaux_dev.php` :
  - une validation sans société : deux appels au jeton du magasin, aucun au consultant ;
  - `already_added` : aucune création ;
  - refus : rien n'est créé, pas de bureau ;
  - sans réponse : 504, pas de bureau ;
  - le questionnaire : toujours `pclTf`.
- Au banc : `capturer.cjs avant|apres` (la trace par compte).

**Incertain.**

- La forme de la réponse de `vat-lookup` avec `already_added` (l'id dans `data.id` ?) : le panel n'en lit que les
  champs affichés. Et `createFromVat` peut-il répondre `CLIENT_ALREADY_EXISTS` au lieu de `already_added` ? Le panel
  gère les deux.
- Les routes `/panel/shops/{s}/b2b/clients` n'ont pas de contrat dans la spécification (`swagger`) ; seul le code du
  panel les décrit.
- Avec B, la société n'a ni e-mail ni téléphone (seule la TVA est envoyée ; ils restent sur le contact du bureau). On peut
  les ajouter ensuite par `updateBasicData` (`B2BClientRepository.php:177-183`), une écriture de plus.
- Rien n'est essayé contre le vrai TF Buddy (une création est une écriture) ; le banc reproduit le panel.
- Au banc, l'`onboard` rend toujours le bureau 40, « Lunchroom Hainaut Assurances », quelle que soit la société.
