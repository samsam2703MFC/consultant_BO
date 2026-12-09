# Assistant IA : le community manager prépare et programme des posts, chaque agent à son poste — plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** dans l'Assistant IA du dashboard magasin, le community manager propose un lot de posts et le franchisé les programme d'un clic ; chaque agent reste à son poste (transfert automatique), ne suit que les règles de la marque, et ses boutons ne lancent que ses fonctions.

**Architecture:** le cockpit ne lit ni n'écrit les tables du Marketing : trois routes d'intégration neuves du module Social (jeton de service, la boutique donnée par le serveur du cockpit) rendent le calendrier, les propositions de Troop relues et dessinées par le serveur, et programment par `sfPostCreer` (toutes les règles des franchisés). Le panel les relaie pour le magasin de la session (`panel/src/assistant_posts.php`). Les fonctions par agent, le transfert et la garde des règles vivent dans `panel/src/assistant_agents.php` et `assistant_magasin.php` ; l'écran dans `dashboard.js` / `dashboard.css`.

**Tech Stack:** PHP 8.3 (sans framework), MySQL de test pour la recette du Marketing, JS sans build (`dashboard.js`), Playwright pour les captures du banc.

**Spec:** `panel/docs/maquettes/assistant-cm-posts/LISEZMOI.md` (validée par Sam le 09/12/2026 : « oui c'est bon » — B sur place, un clic du franchisé, transfert automatique, tableau des fonctions).

## Global Constraints

- Deux dépôts, branche `claude/sweet-dijkstra-89d2kq` dans chacun ; ni PR ni mise en ligne.
- Marketing : une route existante ne change pas de contrat ; route neuve inscrite à `docs/API_REGISTRY.md` et en OpenAPI ; tests 200, 401, 404, 422, isolation, rejeu ; aucune donnée inventée hors de la base de test de la recette.
- Le cockpit ne lit aucune table `mar_` : tout passe par l'API du Marketing (`mar_api_url`, `erp_jeton_service`).
- Le navigateur n'envoie ni texte libre ni visuel : seulement les champs d'une proposition, relus et redessinés au Marketing.
- L'agent ne programme jamais seul : `POST …/posts/programmer` ne part que du clic du franchisé.
- Un magasin ne règle rien : ni règle d'agent, ni règle de la marque ne s'écrit depuis le dashboard.
- Écran sobre : pas de badge ni de pastille, l'état par la couleur du texte, rectangles arrondis.
- Outils et champs du schéma ajoutés à la FIN (préfixe mis en cache) ; le schéma n'emploie que des formes déjà utilisées (chaîne, énumération de chaînes, booléen, objet).
- Un onglet du dashboard resté ouvert (ancien JS) continue de marcher : la réponse garde `priorites[].ecran`, les ajouts sont des champs en plus.
- Les tests n'écrivent rien en ligne (Troop, Meta, Marketing et TF Buddy sont des doublures).

## Review Focus

1. Un jour devenu « trop proche » entre la proposition et le clic : le post est refusé sur sa carte, les autres partent (test Marketing « refus par post »).
2. Double clic ou rejeu de « Programmer » : aucun post en double (test Marketing « rejeu »).
3. Le Marketing muet ou le jeton refusé : l'écran le dit, rien n'est dit programmé ; sans réponse après l'envoi : « issue incertaine », jamais renvoyé (test panel `agpProgrammer`).
4. Le modèle rend un écran qui n'est pas du poste de l'agent, ou un `autrePoste` inconnu ou lui-même : pas de bouton, pas de transfert (tests panel).
5. Le transfert ne rebondit pas : un seul second appel, `autrePoste` du second ignoré (test panel).

---

### Task 1 : Marketing — les trois routes d'intégration de l'agent du magasin

**Files:**
- Create: `marketing/api/social/src/agentboutique.php`
- Modify: `marketing/api/social/src/api.php` (require + `sfAbRoute` dans `socRoute`), `src/franchise.php` (auteur « Assistant IA »)
- Test: `marketing/api/social/bin/tests.php` (section « L'agent du magasin (cockpit) »)
- Docs: `marketing/docs/openapi/social-agent-boutique.yaml`, `marketing/docs/API_REGISTRY.md`

**Interfaces (produit) :** sous `{social}/api/v1/social`, en-tête `X-Service-Token` :
- `GET /integration/franchise/calendrier?shop=` → `{calendrier: sfCmCalendrier, postsMax, semaine: {quota, programmes}, regles: {quotaSemaine, heureMin, heureMax, delaiMinHeures, horizonJours, jours, remiseMax, promoDureeMax, validation}, modeles: [{id, nom, type, promo: {kind, min, max}}]}`
- `POST /integration/franchise/propositions {shop, genre: proposer|autre|message, jours, idee, propositions, jour, message}` → la réponse de `sfCmProposer`, chaque proposition avec `image` (aperçu dessiné par le serveur, `data:` ou adresse https d'un visuel fixe ; `null` si le dessin a échoué) et `canaux`.
- `POST /integration/franchise/posts {shop, propositions: [{jour, heure, modele, produit, remise, offre, prixPromo, du, au, phrase}]}` → `{resultats: [{jour, ok, deja, id, statut, heure, titre, erreur}], programmes, semaines: [{lundi, utilises, quota}]}`.
- Refus : 401 sans jeton ou jeton faux ; 404 boutique inconnue ; 403 espace franchisé fermé ; 422 demande mal faite ; 402 budget de Troop tel quel.

- [ ] Tests d'abord (échouent : 404 « route inconnue ») : 401 ×2, 404, 403 espace fermé, calendrier (22 jours, règles), propositions (image `data:image/jpeg`, `fp-trooper` et photo à déposer écartés), programmer (posts `Programmé`, origine franchise, boutique 4 seule, visuel du serveur, quota compté), refus par post (quota plein : `ok:false`, les autres partent), rejeu (`deja:true`, aucun post de plus), 422 (aucune proposition, deux le même jour, plus de 9).
- [ ] Coder `sfAbRoute`, `sfAbBoutique`, `sfAbCalendrier`, `sfAbProposer`, `sfAbVisuel`, `sfAbApercu`, `sfAbProgrammer`, `sfAbDeja`.
- [ ] Recette entière verte (924 + les nouveaux), deux fois de suite.
- [ ] OpenAPI + registre (écarts : préfixe sans `{app}`, pas d'enveloppe, boutique hors du jeton, aperçus en `data:`), commit, push.

### Task 2 : panel — le relais vers le Marketing

**Files:**
- Create: `panel/src/assistant_posts.php` (requis par `assistant_magasin.php`), `panel/bin/tests_assistant_posts.php`
- Modify: `shared/public/api/index.php` (trois routes), `panel/public/dashboard/api-index.json` (régénéré)

**Interfaces (produit) :**
- `agpAppel(string $methode, string $chemin, ?array $corps, int $delai, ?callable $http = null): array` → `[code, json|null]` ; `$http` a la signature de `cmAppel`.
- `agpCalendrier(int $sid, ?callable $http = null): array` → `['lu' => bool, 'erreur' => string] + réponse du Marketing`.
- `agpJours(array $cal, int $n): array` → les `n` premiers jours ouverts, répartis dans les places de chaque semaine.
- Routes : `GET /assistant/magasin/posts?shop=`, `POST /assistant/magasin/posts/propositions`, `POST /assistant/magasin/posts/programmer` (corps filtré par liste blanche `AGP_CHAMPS`).

- [ ] Tests (doublure `$http`) : le magasin du corps part tel quel au Marketing et rien d'autre que la liste blanche ; 0 → 502 « ne répond pas » ; 401 → 502 ; 402 et 422 passés ; programmer sans réponse → 504 `incertain` ; `agpJours` respecte les places.
- [ ] Coder, brancher les routes, régénérer l'index.

### Task 3 : panel — fonctions par agent, transfert, garde des règles, demande de posts

**Files:**
- Modify: `panel/src/assistant_agents.php` (`AGT_ECRANS`, `AGT_FONCTIONS`, `agtEcransDe`, `agtActionDe`, `agtCadre`, `agtPersona`, `AGT_ACTIONS['j:posts-quota']`, `AGT_DESTINATIONS`, `agtConso` suffixe), `panel/src/assistant_magasin.php` (`AM_ECRANS`, phrase des écrans d'`AM_SYSTEME`, `amSchema` : `autrePoste`, `posts` ; `amDemander` ; `wr_assistant_magasin`)
- Test: `panel/bin/tests_assistant_agents.php`

**Interfaces (produit) :**
- `AGT_ECRANS` : clé → `[bouton, destination, ce que c'est]` ; destination `vue[:onglet[:filtre]]` ou `fn:posts`.
- `AGT_FONCTIONS` : agent → liste de clés d'`AGT_ECRANS` (le tableau validé).
- `agtActionDe(string $agentId, string $ecran): ?array` → `['bouton', 'dest']` ou null (pas du poste).
- `agtCadre(array $a): string` : son poste et ses écrans, les autres postes (pour `autrePoste`), la garde des règles ; pour le community manager, les règles des posts lues au Marketing (`$a['_reglesPosts']`).
- Réponse de `POST /assistant/magasin` : `priorites[].action` (`{bouton, dest}` ou absent), `passe` (`{de: {id, nom, portrait, fonction}, phrase}`), `posts` (`{jours, idee}`, community manager seul).

- [ ] Tests : chaque clé d'`AGT_FONCTIONS` est dans `AGT_ECRANS` et `AM_ECRANS`, chaque destination connue du dashboard ; un écran hors poste → `aucun`, sans action ; transfert (un second appel avec l'autre agent, usage compté deux fois, `passe`), pas de rebond, `autrePoste` inconnu ou soi-même ignoré ; `posts` ignoré pour un autre agent ; le cadre dit la garde des règles et ne dit jamais « chaque magasin ».
- [ ] Coder ; `php shared/bin/tests_noms_globaux.php`, `php shared/bin/test_chargement.php`.

### Task 4 : l'écran

**Files:**
- Modify: `panel/public/dashboard/dashboard.js` (`iaPosts*`, `iaPrios`, `iaBilan`, `iaConversation`, `iaAgentQuoi`, `iaDemander`, `iaLier`, `agAller`), `panel/public/dashboard/dashboard.css` (`.ia-prep`, `.ia-cal`, `.ia-posts`, `.ia-post`, `.ia-pied-posts`, `.ia-passe`)
- Captures : `panel/docs/maquettes/assistant-cm-posts/capturer-code.cjs`, `code-*.png`, section « Code » du `LISEZMOI.md` ; `panel/CLAUDE.md`

- [ ] « Préparer mes posts › » (`fn:posts`) ouvre le calendrier dans le panneau du community manager ; « Proposer N posts » ajoute un tour au fil (cartes) ; « Une autre idée », « Retirer », « Changer les jours », « Programmer les N posts » ; après : « Programmé » en vert ou le refus en bordeaux sur la carte, « Voir le calendrier › ».
- [ ] La ligne de transfert au-dessus de la réponse ; les boutons des priorités viennent de `action` (repli sur `IA_ECRANS` pour une réponse sans `action`).
- [ ] Banc : les six écrans de la maquette rejoués sur le code, captures `code-*.png`.
- [ ] Tests du dépôt, commit, push.
