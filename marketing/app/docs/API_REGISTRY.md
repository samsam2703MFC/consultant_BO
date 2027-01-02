# Registre des endpoints — module marketing

Source unique des routes exposées par ce dépôt. Toute route nouvelle s'y ajoute
**avant** d'être écrite (`API_STANDARD.md` §16) ; c'est ce registre qui empêche
qu'un deuxième endpoint naisse pour la même donnée.

Établi le 17 août 2026 au titre du §20.1 du standard (inventaire préalable).

---

## 1. État de conformité, en une ligne

Ce module est **antérieur au standard v1.0** et n'y est pas conforme. Les écarts
sont réels et listés au §3 ; aucun n'est masqué. Deux choses méritent d'être
dites tout de suite, parce qu'elles décident de l'ordre des travaux :

- **Il n'y a pas d'écart de sécurité au sens du §20.2.** Le module ne fabrique
  aucune authentification : il lit l'identité posée par le middleware de l'ERP
  hôte, et refuse tout appel sans identité (`401`, fermeture par défaut, testé).
  Le périmètre boutique est appliqué dans les dépôts, jamais lu depuis le corps
  de la requête. Ce sont précisément les deux règles critiques du standard
  (§10.3), et elles sont tenues — par un autre mécanisme que le JWT.
- **Les écarts restants sont de forme** : préfixe d'URL sans segment `{app}`,
  enveloppe de réponse, casse des champs, absence de pagination. Le §20 est
  explicite : « ne jamais casser un endpoint en production pour une question de
  style ». Ils se traitent en `v2`, avec fenêtre de dépréciation.

---

## 2. Inventaire

Toutes les routes sont **authentifiées** sauf mention `@public`. Le préfixe
commun est `/api/v1/marketing/`, abrégé ci-dessous en `…`.

Colonne **Périmètre** : `tenant` = filtré sur les boutiques de l'appelant dans le
dépôt ; `marque` = réservé au rôle `BRAND_ADMIN` ; `—` = référentiel commun.

### 2.0 Vitrine — conforme au standard

Seule route écrite au format `API_STANDARD.md` : chemin `{app}/{domaine}/{ressource}`,
enveloppe `{success, data, meta}`, pagination, `camelCase`, dates ISO, montants en
centimes, code d'erreur machine. Elle n'a pas d'antériorité à ménager ; elle sert
de cible aux autres.

| Méthode | Chemin | Périmètre | Réponse |
|---|---|---|---|
| GET | `/api/v1/public/marketing/campaigns` **@public** | — | enveloppe + `data[]` paginé |

Paramètres : `page`, `perPage` (max 100, ramené), `activeOn=AAAA-MM-JJ` (défaut :
aujourd'hui). Ne rend que les campagnes qui ont demandé à paraître
(`show_web_shop`), hors brouillon, dont la période couvre le jour consulté. La
projection est explicite : ni budget, ni marge, ni objectif, ni prospect, ni
identifiant de boutique — et un test le vérifie sur la campagne sérialisée
entière, pour attraper une colonne ajoutée plus tard.

### 2.1 Session et référentiels

| Méthode | Chemin | Périmètre | Réponse |
|---|---|---|---|
| GET | `…/session` **@public** | — | objet — dit seulement si l'appelant est authentifié, et par quelle voie (`via`) |
| POST | `…/session` **@public** | — | `{ phone, password, read_only? }` → connexion par les identifiants de l'ERP ; pose le cookie de session signé (`read_only: true` : session en lecture seule, 10/12/2026) |
| DELETE | `…/session` **@public** | — | ferme la session (efface le cookie) ; sans session, ne fait rien |
| POST | `…/session/ticket` **@public** | — | `{ ticket }` → le passage depuis le cockpit (12/12/2026) : le ticket d'une minute de la connexion commune (`?erp_ticket=`) est présenté au Cockpit (`POST /acces/ticket`, jeton de service), qui vérifie le portail Marketing ; pose le même cookie signé, qui ne dure pas plus que la session d'origine. 401 ticket échu ou servi, 403 portail non permis, 422 illisible |
| POST | `…/usage/ecran` | session | `{ ecran }` → `{ ok: true }` : compte l'ouverture d'un écran du rail (17/12/2026), relayée au Cockpit (`POST /ecrans/vue`, jeton des portails) sous la clé `marketing-<écran>`, avec le nom du consultant. Un Cockpit muet, en panne ou qui refuse rend quand même 200. 422 écran illisible (`[A-Za-z0-9_-]`, 30 caractères au plus). Écart : verbe d'action, réponse hors enveloppe |
| POST | `…/usage/rail` | session | `{ entrees: [{ id, label, groupe, ecrans? }] }` → `{ ok: true }` : déclare les entrées du rail au Cockpit (`POST /ecrans/rail`, portail `marketing`), qui les fusionne ; au plus une fois par jour depuis le navigateur. 422 entrées absentes. Même écart |
| GET | `…/references` | — | objet de listes (référentiels du module) |
| GET | `…/shops` | tenant | tableau — chaque boutique porte `erp_shop_id` (identifiant TFBuddy, `null` si non relié) |
| GET | `…/brands` | — | tableau |
| GET | `…/campaign-types` | — | objet `{types, icons}` |
| POST | `…/campaign-types` | marque | `{status, message, inserted_id}` |
| PATCH | `…/campaign-types/{id}` | marque | `{status, message}` |
| DELETE | `…/campaign-types/{id}` | marque | `{status, message}` |
| PUT | `…/campaign-types/order` | marque | objet |

### 2.2 Campagnes

| Méthode | Chemin | Périmètre | Réponse |
|---|---|---|---|
| GET | `…/campaigns` | tenant | tableau |
| POST | `…/campaigns` | tenant | `{status, message, inserted_id}` |
| GET | `…/campaigns/calendar` | tenant | tableau |
| GET | `…/campaigns/{id}` | tenant | objet — `shops[]` porte `erp_shop_id` ; `erp_promotions[]` (§8.1) |
| PATCH | `…/campaigns/{id}` | tenant | `{status, message}` |
| DELETE | `…/campaigns/{id}` | tenant | `{status, message}` |
| GET | `…/campaigns/{id}/draft` | tenant | objet (brouillon complet de l'assistant ; `erp_promotions[]`, §8.1) |
| PUT | `…/campaigns/{id}/draft` | tenant | `{status, message}` — `erp_promotions` facultatif (§8.1 ; absent : rien ne change) |
| PUT | `…/campaigns/{id}/lever-targets` | tenant (écriture : marque, ou boutique sur sa campagne locale) | `{status, message}` — objectifs par levier seuls, tout statut ; idempotent |
| POST | `…/campaigns/{id}/offer-items` | tenant (même règle d'écriture) | `{status, message}` — produits du catalogue ajoutés à l'offre, tout statut ; ajout seul, idempotent |
| GET | `…/campaigns/{id}/monitor` | tenant | objet |
| GET | `…/campaigns/{id}/print` | tenant | objet (dossier d'impression) |
| GET | `…/campaigns/{id}/brochures` | tenant | tableau `[{format, settings, updated_at}]` — réglages du générateur de brochures, un par format |
| PUT | `…/campaigns/{id}/brochures/{format}` | tenant (écriture : marque, ou boutique sur sa campagne locale) | `{status, message}` — `format` ∈ `leaflet-a5`, `depliant-a4` ; remplace les réglages du format, idempotent |
| GET | `…/campaigns/{id}/roi-costs` | marque | tableau |
| GET | `…/campaigns/{id}/vouchers` | tenant (résultats limités aux boutiques de l'appelant) | objet `{configured, message, can_edit, vouchers, totals, campaign_promotions}` — anciens bons du webshop, **lecture seule** depuis le 05/11/2026 (§7) ; `can_edit` toujours faux |
| GET | `…/campaigns/{id}/erp-vouchers` | tenant | enveloppe — `data {campaignId, configured, message, canEdit, vouchers[], lines[]}` — bons de TFBuddy (§13) |
| POST | `…/campaigns/{id}/erp-vouchers` | tenant (écriture : marque, ou boutique sur sa campagne locale) | enveloppe, `201` — le bon créé dans TFBuddy, relu |
| PATCH | `…/campaigns/{id}/erp-vouchers/{voucherId}` | même règle d'écriture | enveloppe — `{status: ACTIVE \| INACTIVE}`, idempotent |
| GET | `…/campaigns/{id}/leads` | tenant | tableau |
| POST | `…/campaigns/{id}/leads/generate` | tenant | objet |
| GET | `…/campaign-offers` | tenant | tableau |
| GET | `…/offer-items` | — | tableau |

### 2.3 Fonds et ROI

| Méthode | Chemin | Périmètre | Réponse |
|---|---|---|---|
| GET | `…/funds/ledger` | tenant + visibilité | objet `{periods, closing_balance}` |
| POST | `…/funds/movements` | tenant | `{status, message, inserted_id}` |
| PATCH | `…/funds/movements/{id}` | tenant | `{status, message}` |
| DELETE | `…/funds/movements/{id}` | tenant | `{status, message}` |
| GET | `…/funds/recurrences` | tenant | tableau |
| POST | `…/funds/recurrences` | tenant | objet |
| DELETE | `…/funds/recurrences/{id}` | tenant | `{status, message}` |
| GET | `…/funds/levers` | marque | tableau |
| GET | `…/roi` | marque | objet |
| GET | `…/roi/quarterly` | marque | tableau |

**21/11/2026 — la liste des campagnes porte son type.** `GET …/campaigns` rend aussi `type_id` (entier ou `null`) et
`type_color_hex` (la couleur du type) : le cockpit range et colore les bandes de son calendrier et de son budget par type,
et ne lit plus `mar_campaign` ni `mar_campaign_type`.

**21/11/2026 — la fiche d'une campagne pour la mesure.** `GET …/campaigns/{id}` rend aussi `type_lever_code` (le code du
levier lié au type) et, dans `offer.items[]`, `sku_ref` et `catalog_name` (la référence et le nom du produit au
catalogue ; `null` pour un produit saisi à la main). Le brouillon (`…/draft`) les porte aussi. La mesure des campagnes du
cockpit lit cette fiche au lieu de `mar_campaign_offer*`, `mar_offer_item` et `mar_lever`.

**21/11/2026 — la fiche d'une campagne pour la note.** `GET …/campaigns/{id}` rend aussi le type et son levier
(`type_icon_path`, `type_color_hex`, `type_default_kpi_label`, `type_lever_id`, `type_lever_badge_label`, `type_lever_label`,
`type_lever_color_hex`), `render_formats` (les formats de déclinaison des visuels, une fois chacun : `id`, `name`, `width_px`,
`height_px`, `note`, `sort_order`) et, dans `channels[]`, `agency_id`. La note de campagne du cockpit lit cette fiche.

**21/11/2026 — boutiques des campagnes et tous les leviers.** `GET …/campaigns` rend aussi `shop_ids` (les boutiques de
chaque campagne, entiers, liste vide pour une campagne réseau sans liaison) ; `GET …/references` rend aussi `allLevers` (tous
les leviers, inactifs compris : `id`, `code`, `label`, `color_hex`, `sort_order`, `is_active`, dans l'ordre du réseau). Le
hub, les visites, les objectifs produits et les KPI par levier du cockpit lisent ces deux réponses.

**21/11/2026 — visibilité et investissement.** `POST` et `PATCH …/funds/movements` acceptent `is_public` (booléen,
`true` par défaut à la création) et `is_investment` (booléen, retenu sur une sortie seulement, `false` par défaut) ; le
grand livre les rend sur chaque ligne. Une correction qui ne les porte pas garde les valeurs en place (jusqu'ici, le
contrôleur écartait `is_public` et toute correction rendait la ligne publique). La colonne `is_investment` vient de la
migration 053. Le cockpit (dépôt `consultant_BO`) écrit désormais le fonds, ses frais récurrents et les types de
campagne par ces routes, avec le jeton de service (`X-Marketing-Service`), et plus jamais dans les tables.

### 2.4 Outils de campagne et diffusion

| Méthode | Chemin | Périmètre | Réponse |
|---|---|---|---|
| GET | `…/promotions` | tenant | tableau |
| GET | `…/bundles` | tenant | tableau |
| GET | `…/vouchers` | tenant | tableau |
| GET | `…/erp-promotions?family=&page=&perPage=` | tenant (franchisé : réseau + ses boutiques) | enveloppe + `data[]` paginé — §8 |
| GET | `…/diffusion` | tenant | objet |
| GET | `…/agencies` | — | tableau — porte aussi `email`, `site`, `logo_uri`, `is_default`, `channel_campaigns` (21/11/2026) |
| GET | `…/agencies/{id}/campaigns` | tenant | tableau |
| POST | `…/agencies` | réseau | enveloppe — `201`, l'agence (camelCase) — §15 |
| PATCH | `…/agencies/{id}` | réseau | enveloppe — les champs envoyés seuls — §15 |
| DELETE | `…/agencies/{id}` | réseau | `204` ; `409 RESOURCE_STATE_INVALID` si un canal ou une intervention la désigne — §15 |
| GET | `…/kits` | tenant | tableau |
| GET | `…/presence` | tenant | objet |
| POST | `…/uploads` | tenant | objet (visuel de campagne) |
| GET | `…/shop-supports?page=&perPage=&filter[shop][eq]=&filter[kind][eq]=` | réseau ; boutique : les siennes | enveloppe + `data[]` paginé — §11 |
| PUT | `…/shop-supports/{shopId}` | réseau | enveloppe — `{ supports: [...] }` remplace la liste de la boutique, idempotent — §11 |
| GET | `…/media-library` | marque (Social : jeton de service) | enveloppe — catégories, saisons, limites de dépôt — §9 |
| GET | `…/media-assets?page=&perPage=&sort=&filter[…]` | marque | enveloppe + `data[]` paginé — §9 |
| POST | `…/media-assets` | marque | enveloppe — `201` créé, `200` + `meta.duplicate` si le fichier y était déjà |
| GET | `…/media-assets/{id}` | marque | enveloppe |
| PATCH | `…/media-assets/{id}` | marque | enveloppe — nom, classements, `archived` |
| PUT | `…/media-assets/{id}/thumbnail` | marque | enveloppe — couverture d'une vidéo |
| DELETE | `…/media-assets/{id}` | marque | enveloppe — retrait idempotent, le fichier reste servi |
| GET | `…/media-tag-proposals?page=&perPage=&filter[media][eq]=` | marque | enveloppe + `data[]` paginé (fichier + ses propositions), `meta.proposals` — §9 |
| POST | `…/media-tag-proposals` | marque | enveloppe — `{created, skipped, proposals}`, `201` / `200` (idempotent) |
| PATCH | `…/media-tag-proposals` | marque | enveloppe — `{ids, status}` : « Tout accepter », ✓ / ✕ d'une ligne |
| PATCH | `…/media-tag-proposals/{id}` | marque | enveloppe — ✓ / ✕ ; décision contraire sur une proposition tranchée : `409 RESOURCE_STATE_INVALID` |

### 2.5 CRM, prospection, analyse

| Méthode | Chemin | Périmètre | Réponse |
|---|---|---|---|
| GET | `…/crm` | tenant | objet |
| GET | `…/leads/{id}/history` | tenant | tableau |
| PATCH | `…/leads/{id}/status` | tenant | `{status, message}` |
| GET | `…/b2b/prospects` | tenant | tableau |
| GET | `…/b2b/prospects/count` | tenant | objet |
| POST | `…/b2b/prospects/import` | tenant | objet |
| GET | `…/b2b/sectors` | — | tableau |
| GET | `…/analysis` | marque | objet |
| GET | `…/sales/quantities` | tenant | tableau |
| GET | `…/price-list` | tenant | objet |

### 2.6 Reprise ERP

| Méthode | Chemin | Périmètre | Réponse |
|---|---|---|---|
| POST | `…/erp/sync` | marque | objet (bilan de reprise) |

---

## 3. Écarts au standard, par ordre de gravité

### 3.1 Sécurité — aucun écart bloquant identifié

| Règle | État |
|---|---|
| §1.7 / §10.2 deny-by-default | **Tenu.** Sans identité, le routeur répond `401` avant d'atteindre le contrôleur. Une route ne devient pas publique par oubli. |
| §10.3 tenant lu côté serveur | **Tenu.** Le périmètre vient du contexte d'identité, jamais du corps ni de la query. Un `shop_id` envoyé par le client est vérifié contre le périmètre avant écriture. |
| §10.3 filtrage dans le dépôt | **Tenu.** `Scope::shopFilter()` compose la condition SQL dans les dépôts, pas dans les contrôleurs. |
| §18.4 test d'isolation | **Tenu.** La suite couvre « un franchisé ne voit pas / ne modifie pas ce qui n'est pas à lui » sur les campagnes et le fonds. |
| §11.4 secrets | **Tenu.** Aucun secret en dur, `.env` non versionné, identifiants écrits hors racine web. |
| §1.1 zéro accès direct à la base | **Tenu pour le front.** Le front ne parle qu'à cette API. Côté ERP, six tables restent lues en SQL, listées dans `API_A_CONSTRUIRE.md`. `db/migrate.php` et `db/sync-erp.php` touchent la base directement, mais ce sont des tâches serveur (migration, reprise), pas des consommateurs applicatifs. |

### 3.2 Écarts de forme — à traiter en `v2` (§20.4)

| § | Écart | Portée |
|---|---|---|
| 2.3 | Pas de segment `{app}`. Le préfixe est `/api/v1/marketing/…`, où `marketing` est un **module**, pas un contexte d'appel. Les deux consommateurs (réseau, franchisé) partagent le même préfixe et se distinguent par le rôle. | 55 routes (dont `…/erp-promotions`, au format du standard pour le reste, §8) |
| 6 | Enveloppe absente. Les lectures renvoient la donnée brute (souvent un tableau nu à la racine, interdit par §6.3), les écritures `{status, message, inserted_id}`. Pas de `meta`, pas de `requestId`. | 54 routes |
| 7 | Format d'erreur différent : `{status: "error", description, errors?}`. Pas de `code` machine-readable — le front lit le message. | toutes les erreurs |
| 3 | Champs JSON en `snake_case`, alignés sur les colonnes. Le standard impose `camelCase` avec traduction dans le mapper. | 54 routes |
| 3.1 | Montants en décimal flottant (`amount: 1600.0`), pas en unité mineure + devise. | fonds, ROI, budgets |
| 3.1 | Identifiants numériques (`id: 42`), pas des chaînes. | toutes |
| 8.1 | **Aucune collection paginée.** Les listes rendent tout. Les volumes actuels (dizaines de campagnes, quelques centaines de prospects) le supportent, mais la règle est absolue. | ~25 collections |
| 8.2/8.3 | Pas de `sort` ni de `filter[champ][op]` normalisés ; quelques filtres ad hoc (`?status=`, `?month=`). | ~25 collections |
| 9 | Pas de JWT propre : l'identité vient d'une connexion par les identifiants de l'ERP (cookie `HttpOnly` signé HMAC, 12 h, sans refresh), d'un jeton de service pour les autres modules du serveur (`X-Marketing-Service`), d'un jeton réservé à Trooper en lecture seule (`X-Trooper-Jeton`), ou — en développement seulement — d'en-têtes derrière `MAR_DEV_AUTH`. Pas de `/auth/*`, pas de rotation de refresh, pas de vérification d'`aud`. | module entier |
| 10.1 | Autorisation par **rôle** (`BRAND_ADMIN`, `FRANCHISEE`), pas par scope `{ressource}:{action}`. | module entier |
| 15 | Pas de couche `services/` : la règle métier vit dans les dépôts, avec le SQL. Les contrôleurs restent minces et sans SQL, mais la séparation métier/persistance n'existe pas. | module entier |
| 15 | Validation à la main dans les dépôts (exceptions métier), pas par schéma déclaratif strict. Un champ inconnu est ignoré, pas rejeté. | module entier |
| 12 | Ni `Idempotency-Key` ni `ETag`/`If-Match`. La reprise ERP est idempotente **par construction** (relecture de l’existant). | écritures |
| 13 | Les visuels sont stockés et servis par l'application, pas sur R2 par URL présignée. | `…/uploads` |
| 16 | Pas d'OpenAPI, sauf pour les catalogues (`docs/openapi/catalogues.yaml`, §14, novembre 2026). Ailleurs, ce registre est le seul contrat écrit. | module entier sauf catalogues |
| 17 | Pas de `requestId` ni de log structuré JSON. Les erreurs SQL partent dans `error_log`. | module entier |
| 11.3 | Pas de rate limiting côté module. | module entier |

### 3.3 Ce qui n'est pas un écart mais mérite d'être noté

- `PUT …/campaign-types/order` est une
  actions non-CRUD au sens du §4.3. `generate` est bien en `POST` avec le verbe
  en dernier segment ; `order` devrait être `POST …/campaign-types/reordonner`
  pour respecter la lettre du §4.3.
- `GET`, `POST` et `DELETE …/session`, et `POST …/session/ticket` (12/12/2026), sont les seules routes publiques, et
  c'est explicite dans la déclaration (dernier argument `true`). Aucune ne rend
  de donnée métier. `GET` dit si l'appelant est authentifié, sous quel rôle, et
  par quelle voie : `via` = `erp` (connexion), `service` (autre module), `trooper` (le socle Trooper, lecture seule) ou `dev`
  (`MAR_DEV_AUTH`), plus `dev_auth` et `login_ready` (adresse de l'ERP et
  secret de session présents) — des états, aucune valeur ; champs ajoutés,
  rien de retiré ni renommé. `read_only` (10/12/2026, ajouté en dernier) : la
  session a été ouverte en lecture seule.

**Connexion** (`POST …/session`, octobre 2026). Le module sert au pilotage de
la marque : il s'ouvre avec un **compte réseau** de l'ERP, et avec lui
seulement. Il ne garde aucun mot de passe : il présente téléphone et mot de
passe au réalm `admin` de l'ERP (`MAR_ERP_AUTH_BASE`). Accepté → `BRAND_ADMIN`.
Refusé faute d'appartenance réseau (403, ou 409) → 403 : un compte de boutique
n'a pas accès au module, le réalm `owner` n'est pas essayé. Mot de passe faux :
401. Le cookie `mar_session` (`HttpOnly`, `SameSite=Lax`, `Secure` en HTTPS)
porte l'identité, signé par `MAR_SESSION_SECRET` : réécrit, il ne vaut rien, et
un cookie qui ne serait pas réseau n'ouvre rien, même signé. Le jeton de l'ERP
n'est pas gardé. Écarts au §5 : pas de JWT RS256 propre ni de refresh à
rotation — une session de 12 heures, puis une nouvelle connexion.

**Session en lecture seule** (10/12/2026). `read_only: true` à la connexion
(booléen, tout autre type → 422 sans appeler l'ERP) ouvre la même session réseau,
mais en lecture : le cookie signé porte `o: 1`, et le routeur refuse toute
méthode autre que `GET` et `HEAD` sur une route non publique (403
`PERM_ROLE_REQUIRED`) ; fermer la session reste permis. L'API Social applique la
même règle au même cookie (GET seulement, sans repli sur une autre source), et la
régie ne s'ouvre pas sur une telle session (403). C'est l'appelant qui la demande :
elle ne fait que retirer des droits. Son usage : le robot des captures
(`ci/capture-deploiement.mjs`). Limite : comme pour Trooper, une route `GET` qui
écrirait par effet de bord n'est pas arrêtée par cette garde.

**Accès de service.** Le module Social et le cockpit appellent cette API de
serveur à serveur. Ils présentent `X-Marketing-Service`, comparé en temps
constant à `MAR_SERVICE_TOKEN` ; ils agissent au niveau du réseau. Un jeton
faux ne retombe sur aucune autre identité. Le jeton est tiré sur le serveur au
premier déploiement et posé dans `service-token`, à côté du `.env`, lisible par
`www-data` ; il ne passe pas par GitHub.

**Accès de Trooper** (04/12/2026). Le socle Trooper, l'assistant du PDG, vit sur son propre serveur : le jeton de
service ne lui est pas confié. Il présente `X-Trooper-Jeton`, comparé en temps constant à la clé commune
`trooper_jeton_service` d'`erp_cles` (32 caractères au moins), la même pour le cockpit, le Social et ce module, tirée et
renouvelée par le cockpit (`shared/bin/trooper_jeton.php` de consultant_BO) : aucune ligne de `.env`. Il lit au niveau
du réseau, **en GET seulement** (source `trooper`), et jamais `…/keys` ni `…/variables` (403 `PERM_ROLE_REQUIRED`).
Présenté, il décide seul, avant `X-Marketing-Service` : avec une autre méthode, ou faux, 401, sans retomber sur le
jeton de service, la session ni une autre identité.

---

## 4. Trajectoire proposée

Dans l'ordre du §20, en ne cassant rien en production :

1. **Fait** — inventaire (ce document).
2. **Sans objet** — pas d'écart de sécurité à corriger en urgence (§3.1).
3. **Sans objet** — pas d'accès direct à la base depuis un consommateur applicatif.
4. **À décider** — uniformisation en `v2` : préfixe `{app}`, enveloppe, format
   d'erreur avec catalogue de codes, `camelCase`, pagination. C'est un chantier
   qui touche les 54 routes **et** le client du front. Il ne se fait pas à
   l'économie : la bascule doit être testée route par route, et `v1` reste servi
   pendant la fenêtre de dépréciation de trois mois (§14).
5. **Lié à l'écosystème** — l'authentification JWT (§9) ne peut pas être décidée
   par ce dépôt seul : l'identité vient aujourd'hui de l'ERP hôte. Soit l'ERP
   émet des tokens conformes et le module les vérifie, soit le module reste
   monté dans l'ERP et hérite de son middleware. C'est une décision d'écosystème,
   pas un choix d'implémentation local.

---

## 5. Le retrait des redevances

La gestion des redevances a été retirée le 17 août 2026 — écran, routes, dépôts
et tests —, la base étant alors laissée en l'état : un `DROP` est irréversible et
n'avait pas à être pris dans le même mouvement qu'un retrait de fonctionnalité.
Le retrait ayant été redemandé, la **migration 034** s'en charge.

Elle ne détruit aucune donnée saisie. Chaque suppression est conditionnée à
l'absence de contenu ; là où quelque chose a réellement été enregistré, l'objet
reste, inerte et invisible, et son sort se décide en le regardant.

| Objet | Sort en 034 |
|---|---|
| `mar_royalty_rate` (+ sa colonne `kind`) | supprimée **si vide** |
| `mar_fund_movement.base_amount`, `.rate_pct` | supprimées **si aucune écriture n'en porte** |
| `mar_fund_source` : `ROYALTY_MARKETING`, `ROYALTY_ASSISTANCE`, `ROYALTY_MARQUE` | supprimées **si aucune écriture ne les référence** |
| index `ix_mar_fm_redevance` | **renommé** `ix_mar_fm_source` — MySQL s'en sert pour porter la clé étrangère vers `mar_fund_source`, et le supprimer laisserait cette clé sans index |

Sur une base où les redevances n'ont jamais tourné, les trois premières lignes
partent entièrement. Sur une base qui en porte, tout reste : une écriture de
redevance est une ligne comptable, et « 1 240,50 € » sans sa base ni son taux ne
se recalcule pas.

Ce qui n'est **pas** concerné, et pourquoi :

- **`mar_fund_source.ROYALTY`** (« Royalties ») date de la migration 005, bien
  avant la fonctionnalité retirée. C'est la ligne de recette du fonds marketing —
  ce que le réseau verse —, pas un reste de l'outil. Elle reste donc proposée à
  la saisie d'un mouvement.
- **`mar_shop_revenue`** porte le CA déclaré par boutique et par mois. Son
  commentaire d'origine la disait « assiette des royalties », mais elle est lue
  aujourd'hui par la synthèse par levier, pour la pénétration sur le CA réseau.
  Elle est en service.
- **`mar_fund_movement.is_public`** règle la visibilité d'une écriture. C'est une
  décision propre au fonds, prise dans le formulaire de saisie, et sans rapport
  avec les redevances.

Côté écran, l'entrée de menu « Fonds & Royalties » devient **« Fonds marketing »** :
le fonds est ce que l'écran gère, les royalties n'en sont qu'une origine de
recette parmi cinq.

---

## 6. L'assistant de campagne regroupé ici (octobre 2026)

L'assistant avait deux copies : celle-ci et celle du BO (`consultant_BO`,
`tools/assistant-src` et `public/api/marketing`), qui avait évolué de son côté.
Tout est désormais ici ; la page de l'assistant du BO renvoie vers le Marketing
(`/marketing/?campagne={id}&assistant=1`). **Aucune route nouvelle** : les routes
existantes acceptent quelques champs de plus, ce qui ne casse aucun client (§20).

| Route | Ce qui s'ajoute | D'où |
|---|---|---|
| `POST …/campaigns`, `PUT …/campaigns/{id}/draft`, `PATCH …/campaigns/{id}` | `b2b_offices_only` (booléen) ; `channels[].is_enabled` (canal retenu ≠ validé ; absent = validé) | assistant du BO, migration 035 |
| idem | `tracking_action_id`, `tracking_scope` (`SHOP` \| `NETWORK`), `tracking_target` (≥ 0), `tracking_baseline` (`N1` \| `AVANT`) — le **suivi** de la campagne ; valeurs inconnues → `422` | migration 036 |
| `GET …/campaigns/{id}` | `tracking_action_code`, `tracking_action_label`, `tracking_unit_label`, `tracking_source_label`, `tracking_cockpit_measure` | migration 036 |
| `GET …/campaigns/{id}/draft` | `b2b_offices_only`, `channels[].is_enabled`, les quatre champs du suivi | — |
| `GET …/references` | `trackingActions` : `{id, code, label, unit_label, source_label, cockpit_measure}` | migration 036 |
| `GET …/b2b/prospects`, `…/b2b/prospects/count` | `?offices_only=1` ; le compte rend `offices` (`null` tant que le vivier ne le sait pas) | assistant du BO |
| `POST …/campaigns` | un brouillon identique (même marque, nom et dates) n'est pas recréé : son identifiant est rendu | assistant du BO |
| `PATCH …/campaigns/{id}` | `color_primary_hex`, `color_secondary_hex`, `color_accent_hex`, `color_ink_hex` : l'assistant enregistre une campagne **lancée** en `PATCH`, colonnes seules (il ne réécrit plus ses rattachements) | assistant « hub » |

Écart résiduel, inchangé : `snake_case`, pas d'enveloppe `{success, data, meta}`
(module antérieur au standard, bascule en `v2` à décider).

**Routes du cockpit appelées par l'assistant.** Le KPI du levier et la référence
du suivi (`GET /api/cockpit/marketing/kpi-periode`) ainsi que les documents
joints (`/api/cockpit/marketing/campagne/{id}/annexes`, `…/annexe/{id}`) sont
servis par le cockpit du BO, pas par ce module : ils lisent la caisse et le
disque du BO. Leur racine vient de la configuration (`VITE_COCKPIT_BASE`,
`/consulant_bo` sur le serveur ; variable `COCKPIT_PATH` du déploiement).

**Module Social appelé par l'assistant.** La colonne « Rattaché » et les étapes
« Canaux » et « Récap » lisent `GET {VITE_SOCIAL_BASE}api/v1/social/operations/bo-{id}/rattache`
(module Social & Ads, `/marketing/social/` sur le serveur) : posts, publications et
publicités Meta rattachés, et l'adresse du webshop des liens suivis. Lecture seule.

**Module Social : les posts Facebook de Troop** (l'assistant vocal du PDG, consultant_BO `trooper/` ; 29/11/2026).
Entre portails, jeton de service `erp_jeton_service` (en-tête `X-Service-Token`), ou, pour le socle Trooper sur son
propre serveur (04/12/2026), son jeton à lui, la clé commune `trooper_jeton_service` tirée par le cockpit (en-tête
`X-Trooper-Jeton` ; faux : 401, sans repli sur le jeton de service), sous `{social}/api/v1/social` :

| Route | Rôle |
|---|---|
| `GET /integration/pages` | les Pages : la marque, puis les boutiques du réseau (`id`, `nom`, `facebook`, `langues` — 03/12/2026) |
| `POST /integration/posts` | un brouillon (rien ne part) : `texte`, `texteNl`, `image` (https), `lien`, `pages` ; rend `post` et `apercu` (chaque Page : `message`, `image`) |
| `POST /integration/posts` avec `modele` | un brouillon fait d'un modèle de « Créer un post » (04/12/2026) : `modele` (id ou nom), `pages` (boutiques), et les champs que le modèle ouvre — `produit` (id `p…` ou nom), `remise`, `offre`, `prixPromo`, `du`, `au`, `phrase`, `photo` (https public, `data:`, `webshop` ou `illustration`) — plus `format` (`carre`, `portrait`) et `lien` (`modele`, `webshop`, `produit`, `categorie`, `aucun`). Texte et titre du modèle ; visuel dessiné par le serveur au style du modèle (`src/visuel.php`, rsvg-convert), un par prix et par langue (`parBoutique`, `prixParBoutique`). Règles du modèle appliquées (422, toutes dites ensemble) ; pas celles du calendrier franchisé. `essai: true` : l'aperçu seul (images `data:`), rien n'est créé |
| `GET /integration/modeles` | les modèles ouverts et ce que chacun demande (`champs`, bornes de `remise`, `offres`, `periode`, longueur de `phrase`, `photo`) (04/12/2026) |
| `GET /integration/catalogue?page=&q=` | les produits d'une boutique (`id`, `nom`, `nomNl`, `prix`, `gamme`, `photoWebshop`), filtrés par un bout de nom (04/12/2026) |
| `GET /integration/posts/{id}` | l'état : statut, Pages publiées, échecs |
| `POST /integration/posts/{id}/publier` | publier maintenant un brouillon `troop-…` (Facebook seul), après la confirmation du PDG |
| `POST /integration/posts/{id}/programmer` | programmer un brouillon `troop-…` (ou en changer l'heure) : `date` AAAA-MM-JJ, `heure` HH:MM, de 5 min à 90 jours ; la file le publie à l'heure dite (03/12/2026), après la confirmation du PDG ; un post de promotion ne se programme pas après la fin de sa promotion (04/12/2026) |

Écarts au standard, comme le reste du module Social : chemin sans segment `{app}`, pas d'enveloppe `{success, data, meta}`,
erreurs sans code machine ; l'autorisation est le jeton de service, pas un JWT.
Écarts propres aux routes du 04/12/2026 : `GET /integration/catalogue` n'est pas paginé (le catalogue d'une boutique, filtré
par `q`), et l'essai rend ses visuels en `data:` au lieu d'une URL R2 présignée (rien n'est stocké tant que rien n'est créé).

**Module Social : la vérification des posts par le community manager de la marque** (Trooper, poste MET-26 ; 10/12/2026,
`api/social/src/verifcm.php`, OpenAPI `docs/openapi/social-verifications.yaml`). Chaque vérification est une MISSION
(table `mar_sa_verification`) : à chaque post émis (Trooper ou siège, jamais un franchisé), et une passe chaque semaine
(lundi 08:00 d'office, posts programmés des 14 jours) faite par la tâche `verif` du cron. Session du Marketing ; Trooper lit
en GET avec son jeton (`X-Trooper-Jeton`), comme les autres lectures du module. Sous `{social}/api/v1/social` :

| Route | Rôle |
|---|---|
| `GET /verifications?depuis=` | les missions récentes (100 au plus, depuis une date, 14 jours d'office), sans la correction |
| `GET /verifications/reglages` | réglages, libellés des 8 contrôles, prochaine et dernière passe, IA et boîte d'envoi configurées |
| `PUT /verifications/reglages` | `emission`, `hebdo`, `jour` (0-6), `heure`, `portee` (trooper, siege ; franchise toujours faux), `mode` (conseiller, bloquer), `controles`, `rapport`, `adresses` ; 422 si illisible |
| `GET /verifications/semaine?du=` | le rapport d'une semaine (lundi → dimanche) : message, tuiles, une ligne par post relu |
| `GET /verifications/posts/{id}` | la vérification d'un post (la dernière faite), ses missions, `aJour`, `enCours`, prochaine passe |
| `POST /verifications/posts/{id}` | revérifier maintenant (404 si le post est inconnu, 422 s'il n'est pas relisible) |
| `POST /verifications/posts/{id}/suite` | `suite` : `appliquer` (la correction remplace le texte, le post repart en vérification ; 409 si rien à appliquer ou si le texte a changé) ou `garder` |

Écarts au standard, comme le reste du module Social : chemin sans segment `{app}`, pas d'enveloppe `{success, data, meta}`,
erreurs `{error}` sans code machine, `GET /verifications` borné à 100 lignes au lieu d'une pagination, ressource
`posts/{id}/suite` qui nomme un geste. L'image qu'examine l'IA est lue par le serveur et n'est ni stockée ni renvoyée.

**Module Social : le community manager de Troop dans « Créer un post »** (espace franchisé, 04/12/2026). Routes de la
boutique (session de l'espace franchisé, la boutique est celle de la session), sous `{social}/api/v1/social` ; le module
appelle Troop de serveur à serveur (`/trooper/api/boutique.php` de consultant_BO, réglage `troop_boutiques_api`, jeton
`erp_jeton_service` en `X-Service-Token`) et relit chaque proposition contre les règles du réseau et du modèle :

| Route | Rôle |
|---|---|
| `GET /franchise/assistant` | `disponible`, `humeur` (`n` 1 à 5, `libelle`, `mesure`), `portrait` (image SVG en `data:`), `phrase`, `budget` du mois montré (`budget`, `depense`, `pct`, `epuise`), `voix`, `calendrier` (22 jours : `ouvert`, `raison`, `prevus` ; `places` par semaine), `postsMax` (9). Troop injoignable : `disponible: false` et `erreur`, le calendrier reste |
| `POST /franchise/assistant/propositions` | `{genre: proposer, jours, idee}`, `{genre: message, message, propositions}` ou `{genre: autre, jour, propositions}` → `phrase`, `propositions` (`jour`, `heure`, `modele`, `produit`, `remise`, `offre`, `prixPromo`, `du`, `au`, `phrase`, `idee`, `titre`, `texte`, `erreurs`), `humeur`, `portrait`, `budget`. Jours fermés ou au-delà des places de la semaine : 422 avant Troop ; budget épuisé : 402 |
| `POST /franchise/assistant/apercu` | l'**éditeur unique** (17/12/2026, `src/assistantmagasin.php`, maquette `docs/maquettes/editeur-unique-magasin`) : `{proposition}` → la réponse de `POST /siege/assistant/apercu` pour le seul magasin de la session : `proposition` relue (avec `magasins`, `type`, `pub`), `voir`, `image`, `pages` (un), `options` (les phrases du réseau dans la langue de sa Page). Produit hors gamme, campagnes et webshop, jour invalide : 422 |
| `POST /siege/assistant/apercu` (ajout du 17/12/2026, maquette `docs/maquettes/siege-instagram-modeles`) | `{…, instagram: true}` : la réponse gagne `instagram`, le **post Instagram à part** du magasin regardé : `ok`, `raison` (pas de compte relié, dessin raté), `modeles` (`id` edito\|carrousel\|annonce, `nom`, `detail`), `modele`, `conseil`, `langue`, `texte`, `texteRegles` (false : texte retouché), `alt`, `lieu`, `images` (1080 × 1350, réduites ; 3 à 7 pour un carrousel), `regles` (`cle` accroche\|hashtags\|lien\|longueur, `ok`, `texte`). Sans `instagram` : `null`. La proposition rendue porte `ig` (`modele`, `textes` par magasin) |
| `POST /siege/assistant/posts` (ajout du 17/12/2026) | chaque proposition peut porter `ig: {modele, textes: {magasin: texte}}` ; Instagram allumé, chaque magasin qui a son compte reçoit son post Instagram (le modèle choisi, sinon le conseil, et son texte, sinon celui de Trooper), publié avec `alt_text`. Un texte avec un lien ou plus de 5 hashtags : refusé pour ce magasin (« Texte Instagram : … ») |
| `GET\|POST /franchise/instagram*`, `/franchise/messages*` (retirées le 17/12/2026) | le magasin n'a plus Instagram ni ses messages privés : 403 `SF_SANS_INSTAGRAM` « … Rechargez la page. » (un onglet resté ouvert) ; Instagram et ses messages restent au siège |
| `GET /franchise/assistant/produits` | les produits qu'il peut poster (`id`, `nom`, `prix`, `categorie`, `photo`), `categories`, `autresMax` |
| `GET /franchise/assistant/illustrations?produit=` | `produit`, `illustrations` (`cle`, `genre`, `nom`, `url`, `detoure`), `auto`, `mediathequeLue` (comme le dashboard) |
| `GET /franchise/assistant/pub` | les budgets d'un dark post (ceux de Troop) : `ouvert`, `raison`, `options` (`n` > 1, `nom`, `montant`, `jours`, `rayon`, `parJour`, `portee`), `conseil`, `grille`, `budget` |
| `POST /franchise/assistant/posts` | `{propositions: [{…, type: post\|dark, pub: {n, montant}}]}` → 201, `posts` (`jour`, `heure`, `id`, `ids`, `titre`, `statut`, `magasins`, `publications`, `erreur`, `dark`, `pub`), `programmes`, `publications`, `semaines`. Sa Page Facebook seulement : Instagram demandé, 422. Le chemin du dashboard (quota, délai, heures, phrase changée « À valider ») ; un post déjà programmé est reconnu. Le magasin est celui de la session : un autre, 403 |
| `POST /franchise/assistant/voix` | sa dernière phrase dite : `audio` (mp3 en base64) ; 429 au-delà de 80 par jour et par boutique |
| `POST /franchise/assistant/ecoute` | `{audio (base64, 4 Mo au plus), type}` → `texte` : la dictée |
| `GET /franchise/assistant/audit[?relire=1]` | l'**audit Google** de la boutique (05/12/2026), gardé 24 h par boutique (réglage `trooper_audit_<boutique>` ; `relire=1` : refait) → `le` ; `releve` (`le`, `ancien` au-delà de 14 jours) ou null, `raisonReleve` (relevé absent, illisible ou ancien) ; `fiche` (`lien` de la fiche Google, `ecarts` : `gravite`, `quoi`, `detail`, `qui` `vous` ou `reseau`) ; `classement` (`theme`, `nom`, `requete`, `rang` — 0 : pas dans les 20 premiers résultats —, `total`, `avant` — 0 aussi : pas dans les 20 premiers au relevé d'avant —, `devant` : les concurrents classés devant elle, 3 au plus — absente des résultats, les 3 premiers ; les recherches illisibles écartées ; les rangs les plus faibles d'abord) ; `avis` (`note`, `n`, `cible`, `aRepondre` : ceux que la boutique traite, `reseau` : ceux que le réseau garde ; null si le réseau cache les avis Google) ; `actions` (`{genre: corriger, lien}`, `{genre: repondre, n}`, `{genre: post, theme, nom, requete, idee, produits, google}` : une idée par thème hors des 3 premiers dont les produits sont en vente) ; `phrases` (`phrase`, `fiche`, `classement`, `avis`) ; `trooper` (ses phrases, relues) ou null avec `raison` ; une fiche que Google n'a pas rendue (« Fiche illisible ») : écarts `reseau` au détail neutre, jamais « Corriger » ; `humeur`, `portrait`, `budget` quand Troop a répondu. Le relevé est celui de Visibilité Google du cockpit (`GET /visibilite`, lu au jeton de service sans session du siège — jamais en HTTP clair hors de la machine ; jamais son `connecteur`) ; Troop écrit les phrases (op `audit_google`), chaque chiffre est relu contre les faits (sinon la phrase simple, comme pour une partie vide ou sans fait). Troop absent ou budget épuisé : phrases simples, `raison`, aucun texte pour Google, audit non gardé (non gardé non plus sans relevé lisible) |
| `GET /franchise/media/webshop/detouree?u=` | la photo d'un produit du webshop **détourée** (PNG transparent ; 04/12/2026), par défaut sur le visuel, dans les deux sorties (community manager et pas-à-pas). Détourée par remove.bg (clé du réseau `removebg_api_key`), gardée sur le disque (`uploads/detourees/`) : une photo, un crédit, une fois pour toutes les boutiques. 409 sans clé remove.bg (l'écran garde la photo avec son fond) ; 422 hors des images du webshop |

Programmer passe par `POST /franchise/posts`, comme un post fait pas à pas. Écarts au standard : ceux de l'espace franchisé
(chemin sans segment `{app}`, pas d'enveloppe, erreurs sans code machine, session et non JWT) ; le portrait est une image
`data:` (quelques Ko, dessinée par Troop) et la voix du mp3 en base64, au lieu d'une URL R2 ; la photo détourée est
servie par le module (même origine, pour que le visuel s'exporte) et non par une URL R2 présignée.
`GET /franchise/assistant/audit` (05/12/2026) a les mêmes écarts ; comme les autres routes `/franchise/assistant/*`, il
n'a pas de fichier OpenAPI (le module Social n'en a pas, `docs/openapi/` ne couvre que media, catalogues et agences) : ce
registre en tient lieu.

**Routes lues par le Calendrier marketing** (vue Réseau seule, lecture seule) :

| Route | Ce que la frise en tire |
|---|---|
| `GET /api/v1/marketing/campaigns` | les campagnes et leurs dates (ce module) |
| `GET {VITE_SOCIAL_BASE}api/v1/social/state` | les posts du module Social (hors brouillons) et les publicités Meta qu'il suit |
| `GET {VITE_SOCIAL_BASE}api/v1/social/meta/calendriers?du=&au=` | les publications des Pages et comptes Instagram hors module (100 jours au plus ; relues chez Meta, une dizaine de secondes) |
| `GET {VITE_SOCIAL_BASE}api/v1/social/google` | les avis Google et la note du réseau face à la cible |
| `GET {VITE_COCKPIT_BASE}/api/cockpit/marketing/hub` | les newsletters et SMS du cockpit (`emailing.liste`, sans les modèles `exemple` ni les brouillons) |

`GET /api/v1/marketing/campaigns/calendar` n'est plus lu par le front : la frise
place les campagnes elle-même, au jour près.

**Compléter une campagne** (`PUT …/lever-targets`, `POST …/offer-items`, octobre 2026).
Une campagne lancée ne se réécrit plus en bloc (`PUT …/draft` est réservé aux
brouillons, `PATCH` ne porte que ses colonnes) : ses objectifs par levier — ce
que le Retour sur opération du module Social lit comme objectif — ne se
complétaient donc plus. Cette route ne touche qu'eux. Corps
`{ "lever_targets": [{ "lever_id", "target_value" }] }` ; un montant vide ou nul
détache le levier (ou vide seulement sa cible s'il porte déjà un réalisé), les
leviers non envoyés ne bougent pas. Levier inconnu, montant négatif ou corps
illisible : 422, rien d'écrit.

`POST …/campaigns/{id}/offer-items` (`{ "offer_item_ids": [462] }`) ajoute des
produits du catalogue à l'offre : le Retour sur opération compte les ventes de
ces produits, et sans eux ne mesure rien. **Ajout seul** — réécrire l'offre
d'une campagne lancée effacerait en cascade ses objectifs par boutique et par
produit et ses bundles. Un produit déjà présent n'est pas rajouté ; une
campagne sans offre en reçoit une, à son nom. Produit inconnu ou liste vide :
422, rien d'écrit. Écart résiduel des deux routes, comme le reste du module :
pas d'enveloppe `{success, data, meta}`, `snake_case`.

**Brochures d'une campagne** (`GET …/brochures`, `PUT …/brochures/{format}`, octobre 2026).
Le générateur de brochures (Imprimés › Leaflets & dépliants depuis le 21/11/2026) compose un leaflet
A5 recto-verso ou un dépliant A4 trois volets à partir du dossier d'impression
(`GET …/print`) : offre, produits, prix, conditions et palette ne sont pas
recopiés. Ces deux routes ne portent que ce qui appartient à la brochure : le
modèle, les textes en français et en néerlandais, le choix et l'ordre des
produits, un prix saisi quand le catalogue n'en a pas de fiable, la destination
du QR code et les boutiques écartées. Corps du `PUT` :
`{ "settings": { template, texts: {fr, nl}, products: [{key, on, price}], qr: {mode, category, group}, excludedShops: [n], cropMarks } }`.
Validation stricte : clé inconnue, modèle hors liste, texte de plus de 240
caractères, prix négatif ou QR « catégorie » sans catégorie refusent l'envoi
entier (422, rien d'écrit). Table `mar_campaign_brochure` (migration 038), une
ligne par campagne et par format. Écart résiduel, comme le reste du module :
pas d'enveloppe `{success, data, meta}`, erreurs sans code machine ; les clés
des réglages sont en `camelCase` parce que le document est rendu tel quel au
front.
Modèles (`template`) : `papier` (21/11/2026 : le style des catalogues de la refonte — cadre et filets abricot, produits
sur cartes blanches, pied rubis ; le modèle par défaut), `fetes`, `epure`, `ruby`, `abricot`, `noir`, `duo`, `carte`.

Le générateur lit aussi, sans rien y écrire :

| Route | Ce que le générateur en tire |
|---|---|
| `GET {VITE_SOCIAL_BASE}api/v1/social/state` | les boutiques (adresse, horaires, téléphone, langues) et l'adresse du webshop |
| `GET {VITE_SOCIAL_BASE}api/v1/social/catalogue/nav?shop=N` | les catégories du webshop de la boutique, pour diriger le QR code |

Le QR code de chaque version mène au webshop **de la boutique** :
`{webshopUrl}?shop=N`, suivi de la catégorie choisie le cas échéant — le même
lien que les posts du module Social.

**Routes lues par le Tableau de bord, bloc « Trafic clients et panier moyen »**
(vue Réseau seule, lecture seule) :

| Route | Ce que le bloc en tire |
|---|---|
| `GET /api/v1/marketing/shops` | les boutiques du périmètre (ce module) ; `erp-N` donne le numéro `N` au panel |
| `GET {VITE_COCKPIT_BASE}/api/cockpit/stores/perf?annees=` | CA, tickets et panier moyen par magasin et par mois (P&L mensuel du panel, la lecture du levier Trafic du cockpit ; 10 à 30 secondes) |
| `GET /api/v1/marketing/funds/ledger?granularity=month` | les sorties du fonds marketing, en repère pour le coût par client (ce module) |

La route du cockpit rend **tous** les magasins du panel : le bloc n'est donc pas
servi en vue franchisé, où il faudrait filtrer dans le navigateur. L'ouvrir aux
franchisés demande une route de ce module, filtrée par périmètre côté serveur.

## 7. Les bons de campagne (octobre 2026)

> **Remplacé le 05/11/2026 par le §13** : les bons se créent dans TFBuddy et
> valent en caisse comme au webshop. Les routes d'écriture décrites ici
> (`POST`, `PATCH`, `PUT`, `DELETE …/campaigns/{id}/vouchers`,
> `GET …/webshop-vouchers`, `GET …/webshop-offices`) sont **retirées** ; seule la
> lecture `GET …/campaigns/{id}/vouchers` reste, pour voir les anciens bons et
> ce qu'ils ont rapporté. Le texte ci-dessous décrit le moteur tel qu'il a
> fonctionné. Retrait sans fenêtre de dépréciation : le seul client de ces
> routes est l'écran du module, livré dans le même déploiement.

Un bon — code que le client tape au webshop — se crée dans l'assistant comme une
promotion (sous-étape « Bons » de « Offre & promotions »), mais il vit dans le
**moteur de bons du webshop**, qui l'applique au panier. Le module **n'a aucune
table pour les bons**, pas même le lien : le bon porte la campagne qui le suit
(`voucher_campaign.mar_campaign_id`, migration webshop 0135). Tout passe par
l'API du webshop (`/franchisor/voucher*`, `API.md` du dépôt WebShop, « Vouchers
for the marketing module »), par un seul client, `Support/WebshopClient`.

Règles : un bon ne suit qu'**une** campagne ; **webshop seulement** (la caisse
n'applique pas ces bons) ; les bons d'une campagne réseau se gèrent au niveau du
réseau, une campagne locale émet des bons de **sa** boutique (une seule — sinon
422) ; un bon réservé à un bureau se crée au niveau du réseau. Retirer un bon
créé pour la campagne le **suspend** dans le webshop ; retirer un bon rattaché
le laisse tel quel.

Configuration du serveur : `MAR_WEBSHOP_API_BASE` (adresse de l'API du webshop)
et `MAR_WEBSHOP_API_TOKEN` (le jeton du back-office du webshop, `admin_token`
de sa `config.php`). La CI les écrit dans le `.env` depuis la variable et le
secret GitHub du même nom. Sans eux, la lecture le dit (`configured: false`) et
toute écriture répond `503` — jamais une liste vide qui ferait croire à
l'absence de bon.

**Mécanique « promotions » — un bon qui déclenche les promotions de l'étape
Prix** (validée en octobre 2026). Le bon n'a pas de remise propre : il porte les
promotions cochées parmi celles de l'étape « Prix » (`mar_campaign_offer_item`
avec une mécanique), et au webshop elles ne valent **qu'avec le code**.
- Entrée : `{ mechanic: "promotions", promotions: [offer_item_id, …] }`. Les
  valeurs ne viennent pas de l'écran : le service relit l'étape Prix **en base**
  au moment d'écrire, et envoie au webshop le type `promos` (migration webshop
  0136) : produit ERP, mécanique, valeur, plafond par ticket, cumul.
- Le panier du webshop applique `PERCENT`, `CROSSED_PRICE` et `BUY_X_GET_Y`.
  Une ligne « Prix de formule », « Livraison offerte », sans produit ERP ou sans
  valeur saisie est refusée en 422, nommée, avec la raison.
- La lecture ajoute `campaign_promotions` (chaque promotion de l'étape Prix,
  en clair, avec `webshop` et `reason`) et, par bon, `promotions` (celles qu'il
  déclenche, rapprochées de leur ligne d'offre) et `promotions_changed` : l'étape
  Prix a changé depuis l'envoi. Un `PATCH` sans champ renvoie les valeurs du
  moment ; `promotions` change les cases cochées.
- Le webshop chiffre ces promotions par la même fonction pour l'aperçu du
  panier et pour la commande ; rien n'est écrit dans les tables de promotions
  de l'ERP (la caisse ne les voit pas).

Couches : contrôleur `CampaignVoucherController` (HTTP seul) → service
`CampaignVoucherService` (règles) → dépôt `CampaignVoucherRepository` (seul SQL :
boutique ERP, produit ERP, nom de campagne, promotions de l'étape Prix — en
lecture) et client du webshop. Écarts
résiduels, comme le reste du module : pas d'enveloppe `{success, data, meta}`,
`snake_case`, montants en euros décimaux, collections non paginées (la liste
des bons rattachables est bornée à 200 par le webshop).

## 8. Les promotions de l'ERP (octobre 2026)

`GET …/erp-promotions` montre, dans les onglets de l'offre (Promotions, Bundles &
menus, Bons — rangés sous **Campagnes** dans le menu), les promotions que l'ERP
applique en caisse : **bundles**, **« X achetés = Y »**, **promotions de quantité**,
**remises programmées** et **campagnes de bons**. Elles se créent et se modifient
dans l'ERP ; le module les **lit sur son API** (`ErpClient`), jamais dans ses tables.

Lectures faites à l'ERP, toutes en `GET` du réalm admin, toutes soumises au droit
`MENU.BUNDLE.MANAGE` : `/api/v1/admin/promotions/{bundles | buy-x-get-y | quantity |
scheduled-product-discount}` (liste paginée `{items, pagination}`, puis le détail de
chaque promotion) et `/api/v1/admin/voucher-campaigns` (complètes dans la liste).

**Contrat.** Écrit au format du standard autant que le permet la cohabitation :

- Paramètres (liste blanche, un paramètre inconnu → `422 VALIDATION_FAILED`) :
  `family` ∈ `bundle | buyXGetY | quantity | scheduledDiscount | voucher`,
  `page` (≥ 1), `perPage` (≥ 1, ramené à 100).
- Réponse : `{ success, data[], meta: { requestId, pagination, sources, configured } }`.
  `sources.{famille}` = `{ ok, count, error }` : une famille refusée par l'ERP
  (droit manquant, ERP injoignable) est dite, sans empêcher les autres.
  `configured` dit qu'un compte est là pour lire : celui du module (`MAR_ERP_API_*`) ou, à
  défaut, le compte admin TFBuddy de Social (`ErpClient::network()`, comme les médias et les
  catalogues ; 16/12/2026 : en production seul celui de Social existe, et la liste rendait
  vide). Sans l'un ni l'autre, il est faux et rien n'est tenté.
- Une promotion : `id` (« famille-idERP »), `family`, `erpId`, `name`,
  `description`, `status` (`DRAFT | ACTIVE | INACTIVE`), `activationMode`,
  `priority`, `shopScope` (`all | selected`), `shops[] {erpShopId, name}`,
  `schedule[] {dayOfWeek (ISO), from, to}`, `validFrom`, `validTo` (dates ISO),
  `mechanic` (propre à la famille, montants en **centimes** : `priceCents`,
  `reward {type: free | percentage | amountOff | fixedPrice, percent, amountCents}`,
  `buyQuantity`, `getQuantity`, `quantity`, `freeQuantity`, `codeType`,
  `sharedCode`…), `products[] {erpProductId, name, quantity, role}`,
  `categories[] {erpCategoryId}`. Noms lus dans le module : `mar_shop.erp_shop_id`,
  `mar_offer_item.sku_ref` (« erp-<id> ») ; à défaut, celui que donne l'ERP.
- Périmètre, appliqué dans le dépôt (`ErpPromotionRepository::visibleTo`) : la
  marque voit tout ; un franchisé, les promotions de tout le réseau et celles qui
  visent une de ses boutiques. `403` sans objet : la lecture est ouverte aux deux
  rôles, filtrée.
- Accès à l'ERP : `MAR_ERP_API_TOKEN` s'il est posé ; sinon une connexion au réalm
  admin (`POST /api/v1/admin/auth/login`) avec `MAR_ERP_API_PHONE` et
  `MAR_ERP_API_PASSWORD` — le jeton de l'ERP expire en 30 minutes
  (`expires_in: 1800`) : un jeton collé en configuration finit refusé.

Tests (`api/tests/smoke.php`, « Promotions de l'ERP ») : 200 et enveloppe, 401,
422 (famille inconnue, paramètre inconnu, page 0), pagination, `perPage` ramené,
filtre par famille, isolation franchisé, idempotence, famille refusée par l'ERP,
ERP non configuré, connexion et reconnexion sur 401. Les réponses de l'ERP y sont
les **exemples que son swagger documente** (`BundlePromotionWrite`,
`QuantityPromotionWrite`, enveloppe de liste, `AuthUserLoginSuccess`) : rien n'est
inventé sur leur forme.

**Les détails, lus en parallèle** (16/12/2026) : la liste de chaque famille, puis le détail
de ses promotions par paquets de 20 (`ErpClient::getMany`) ; un détail illisible garde la
ligne de la liste. En ligne, la lecture des 176 promotions prenait 28 s une par une. Rien
n'est gardé : la lecture est directe à chaque appel (préférence de Sam : « pas de cache,
seulement du direct API »).

Couches : contrôleur `ErpPromotionController` (HTTP, validation, enveloppe) →
service `ErpPromotionService` (mise en forme des cinq familles) → dépôt
`ErpPromotionRepository` (lectures de l'ERP par `ErpClient`, noms et périmètre en
SQL sur les tables `mar_`). Écart résiduel : le préfixe reste `/api/v1/marketing/`,
sans segment `{app}`, comme toutes les routes du module (§3.2).

### 8.1 Les promotions reliées à une campagne (16 décembre 2026)

Sam : « relier les promotions dans les commandes marketing », « Relier les existantes », puis
« Coder la maquette » (`docs/maquettes/campagne-promotions-tfbuddy/`). On relie à une campagne
des promotions qui existent dans TF Buddy ; rien n'est créé, changé ni supprimé dans TF Buddy.

- **Gardé** : `mar_campaign_erp_promotion` (migration 066, rejouable) — la campagne, la
  famille, le numéro TF Buddy, l'ordre, et une **copie** du nom et du résumé prise au lien
  (`ON DELETE CASCADE` avec la campagne).
- **Écrit** par `POST …/campaigns`, `PUT …/campaigns/{id}/draft` et `PATCH …/campaigns/{id}`
  (une campagne lancée), champ `erp_promotions` : `[{family, erpId[, name]}]`, 20 au plus,
  doublons fondus, dans l'ordre envoyé. Absent : rien ne change ; `[]` : tout est délié.
  Chaque promotion est relue chez TF Buddy (`ErpPromotionService::one`, avec le périmètre de
  l'appelant) : son nom et son résumé en français (`CampaignErpPromotionService::summary` :
  mécanique, « avec un bon » / « automatique en caisse », jours et heures, dates, boutiques)
  sont copiés. Inconnue (retirée, ou hors des boutiques de l'appelant) : `422`, rien ne
  change. TF Buddy muet : la copie d'avant est gardée, sinon le nom envoyé (sans résumé) ; une
  promotion nouvelle sans nom est refusée.
- **Lu** par `GET …/campaigns/{id}` et `…/draft` : `erp_promotions [{family, erpId, name,
  summary}]`. L'écran : étape Offre, « 4 · Promotions de TF Buddy » ; une promotion qui ne vaut
  pas dans toutes les boutiques de la campagne se relie, l'écran dit où elle manque.
- **Plus loin** : le Social les porte (`socOperation` → `promotions [{id, famille, nom,
  detail}]`, `socTrOperations`, cadre du message d'un magasin `campagnes[].promotions`) ;
  leurs nombres sont permis au post (`sfAnCampagnesDire`). Trooper les cite avec leurs
  conditions, sans en inventer (`trooper/src/annonces_boutique.php`).

Tests (`api/tests/smoke.php`, « Les promotions de TF Buddy reliées à une campagne ») : copies
dans l'ordre, détails seuls lus, brouillon, 422 (inconnue, trois formes fausses), clé absente,
TF Buddy muet (copies gardées ; nouvelle sans nom refusée), liste vide, aucune écriture chez
TF Buddy. Recette du Social, `panel/bin/tests_assistant_annonce.php`, `trooper/tests/boutiques.php`.

## 9. La médiathèque commune (novembre 2026)

Une seule réserve de photos et de vidéos pour tout le marketing : les posts et
les publicités du module Social, les visuels de campagne, les brochures, les
bâches et les affiches. La médiathèque de « Créer un post » vivait dans le
navigateur (IndexedDB) : chaque poste avait la sienne, et un navigateur vidé la
perdait. Tables `mar_media`, `mar_media_category`, `mar_media_season` (migration
039) ; catégories et saisons reprises à l'identique de Social.

**Contrat.** Écrit au standard autant que le permet la cohabitation, comme §8 :

- Réponse `{ success, data, meta: { requestId, … } }` ; erreur
  `{ success: false, error: { code, message, details[] } }`, codes du catalogue
  §7.2 (`VALIDATION_FAILED`, `RESOURCE_NOT_FOUND`, `PERM_ROLE_REQUIRED`).
- Liste : `page` (≥ 1), `perPage` (défaut 25, ramené à 100), `sort` ∈
  `createdAt | updatedAt | name | bytes` (préfixe `-` : décroissant, défaut
  `-createdAt`), filtres en liste blanche `filter[kind][eq]` (`image | video`),
  `filter[category][eq|isNull]`, `filter[subcategory][eq]`, `filter[season][eq]`,
  `filter[offerItem][eq]`, `filter[shop][eq]`, `filter[source][eq]`
  (`marketing | social`), `filter[archived][eq]`, `filter[name][contains]` (cherche
  aussi dans les libellés de catégorie et le nom du produit). Paramètre, filtre,
  opérateur ou valeur hors liste → `422`.
- Une fiche : `id`, `kind`, `name`, `url` (l'original), `thumbnailUrl` (480 px)
  et `webUrl` (2 048 px : ce qu'un post envoie — l'original s'il est déjà léger),
  toutes **absolues**,
  `path` (relatif à la racine du module), `mimeType`, `bytes`, `width`, `height`,
  `category`/`subcategory`/`season` `{code, label}`, `offerItem {id, name}`,
  `shop {id, name}`, `cutout`, `source`, `archived`, `createdAt`, `updatedAt`
  (ISO 8601 UTC).
- Dépôt : le fichier **en corps brut** (`Content-Type` image/…, video/… ;
  classements en query) — une vidéo de 40 Mo ne passe pas par du base64 — ou du
  JSON `{content, poster?, name?, category?, subcategory?, season?, offerItemId?,
  shopId?, cutout?, source?}`. Format reconnu aux octets : PNG, JPEG, GIF, WebP,
  AVIF (20 Mio), MP4, MOV, WebM (45 Mio) ; SVG refusé (il peut porter du script).
  L'original est gardé tel quel (une bâche a besoin de l'original) ; vignette
  480 px et version web 2 048 px, PNG si l'image a de la transparence, JPEG
  sinon. Une image qui demanderait plus de mémoire que le serveur n'en accorde
  (au-delà de 1,5 Go pour la décoder) est déposée sans versions réduites. **Idempotent** : un
  même fichier (empreinte SHA-256) rend la fiche existante (`200`,
  `meta.duplicate: true`), remise dans la médiathèque si elle en avait été retirée.
- Retrait (`DELETE`, ou `PATCH {archived: true}`) : la fiche sort de la liste,
  le fichier reste servi — un post publié ou une brochure peut encore pointer dessus.
- **Étiquettes (17/11/2026, OpenAPI `docs/openapi/media.yaml` v1.1).** Demande : « taguer
  les images », retenues les idées 1 (sur la fiche) et 2 (proposées, à valider) de la maquette
  `docs/maquettes/mediatheque/`, « en rectangles au coin arrondi », puis « un assistant d'import
  en lot avec la proposition des tags ». Pourquoi : la régie d'affichage (`signage`) tire au
  sort une image du moment courant et d'une saison active, a besoin du produit montré et du sens
  de l'image. Migration 052 : `mar_media_tag` (moment `matin | midi | apres-midi` — aucun = toute
  la journée —, usage `ecrans | reseaux | catalogue | webshop | affiche`, produit = id du produit
  du webshop/ERP et son nom, libre), `mar_media_tag_proposal`, `mar_media.valid_until`. La fiche
  rend `tags {moments, usages, products, free}`, `validUntil`, `format` (`carre | portrait |
  paysage`, lu dans la taille à 5 % près, jamais stocké) et `pendingProposals`. `PATCH` accepte
  `moments`, `usages`, `products` (8 au plus), `freeTags` (12 au plus), `validUntil` : chaque
  famille envoyée remplace la précédente et tranche ses propositions en attente (acceptées pour
  les valeurs retenues, refusées pour les autres) ; une saison ou le détourage choisis à la main
  font de même. Ces champs ne passent pas au dépôt (`POST`, corps brut) : l'assistant d'import
  dépose, puis pose les étiquettes. Filtres `filter[moment|usage|product|tag|format|valid][eq]`.
- **Propositions.** Faites par l'écran (règles dans `src/views/media/tagRules.ts`) : le produit
  d'après le nom du webshop (ou la photo du webshop versée), le moment d'après le rayon ou la
  catégorie (viennoiserie → matin, traiteur, sandwich, salade, quiche → midi, pâtisserie, tarte,
  biscuiterie, cookie → après-midi), la saison d'après un nom de fête, le détourage d'après la
  transparence du fichier. Chacune dit d'après quoi (`reason`). Le serveur valide (fichier, famille,
  valeur, saison existante, nom du produit), passe ce qui est déjà appliqué ou déjà proposé — un
  ✕ ne revient pas — et applique un ✓ à la fiche. `media-library` rend `counts.proposals`.
  Écart : les règles vivent dans l'écran, pas encore dans les réglages de la médiathèque
  (maquette 6) ; elles y passeront quand l'écran des réglages sera codé.
- Réservée au réseau : une identité de boutique reçoit `403`. Le module Social y
  accède par son jeton de service (identité réseau), avec `source: social`.

**Écarts résiduels, signalés plutôt que contournés :**

- **Stockage local, pas Cloudflare R2 (§13).** Les fichiers sont écrits dans le
  dossier des envois du module (`MAR_UPLOAD_DIR`, servi sous `/uploads/media/`) ;
  aucun bucket R2 n'est raccordé à ce module. Le contrat est déjà celui que R2
  donnera (`url` et `thumbnailUrl` absolues, nom d'objet tiré côté serveur, type
  en liste blanche, taille par type) : passer à R2 changera `MediaStore`, pas les
  écrans. Il faut pour cela un bucket et ses clés — à fournir.
- **Taille des envois.** PHP refuse un corps plus gros que `post_max_size`
  (souvent 8 Mo par défaut) : le fichier n'arrive pas du tout. `media-library`
  rend cette valeur (`limits.serverMaxBytes`) et l'écran prévient avant
  d'envoyer. Pour accepter les vidéos jusqu'à 45 Mio, relever `post_max_size`
  (64M) et `memory_limit` (256M) dans la configuration PHP du serveur.
- L'adresse absolue vient de `MAR_PUBLIC_BASE_URL` (l'adresse publique du module)
  si elle est posée, sinon de l'hôte par lequel la requête est arrivée.
- Le `401` sans identité garde la forme du routeur (`{status, description}`),
  commune à tout le module ; préfixe sans segment `{app}` (§3.2).

Tests (`api/tests/smoke.php`, « Médiathèque commune ») : 200 et enveloppe, 401,
403 (lecture, dépôt, modification, retrait), 422 (SVG, PHP, champ inconnu,
sous-catégorie d'une autre catégorie, saison ou produit inconnus, couverture qui
n'est pas une image, vide, trop lourd ; paramètres de liste), 404, pagination et
`perPage` ramené, filtres, idempotence du dépôt et du retrait, vignettes, vidéo
et sa couverture.

Couches : contrôleur `MediaController` (HTTP, validation des paramètres,
enveloppe) → service `MediaService` (dédoublonnage, classements, sérialisation)
→ dépôt `MediaRepository` (seul SQL) ; fichiers par `MediaStore`.

**Versement dans la médiathèque de TF Buddy (10/12/2026, OpenAPI `docs/openapi/media.yaml` v1.2).**
Demande de Sam : « fais un export de la médiathèque de consultant vers celle-ci [celle de TF Buddy] et ensuite
n'utilise que celle-ci ». Étape 1 (celle-ci) : l'export et un lien stable ; aucun écran ne change. Étape 2 (à venir,
maquettes d'abord) : les écrans, la régie et Trooper lisent TF Buddy.

- Script `api/bin/export-mediatheque-tfbuddy.php` (`--essai` par défaut, `--ecrire`, `--limite`, `--id`), lancé par
  le workflow « Marketing — verser la médiathèque dans TF Buddy » (`.github/workflows/marketing-export-mediatheque.yml`).
  Il envoie chaque fichier non retiré à `POST /api/v1/admin/media-library` de TF Buddy (multipart, compte du module,
  portée réseau requise ; contrat écrit dans la spécification de test `test.tfbuddy.com/docs/openapi.json` seulement)
  et garde la réponse dans `mar_media_tfb` (migration 062) : relancé, il ne renvoie que ce qui n'est pas passé.
  Correspondance et limites : `api/src/Service/MediaTfbService.php` (catégorie par son libellé ; saison, moments,
  usages et source traduits en codes de TF Buddy — ceux des références de son studio : `christmas`, `morning`,
  `print`, `upload`… —, une valeur sans code chez lui (Épiphanie, Saint-Valentin, Fête des mères, Saint-Nicolas)
  partant en étiquette libre ; boutique et produit par leur identifiant de l'ERP, un seul produit par média
  chez TF Buddy, étiquettes libres créées si elles manquent, 40 Mio au plus par fichier).
- `GET /api/v1/public/marketing/media-files/{hash}?variant=original|web|thumbnail` : public, `hash` = empreinte
  SHA-256. `302` vers un lien signé de TF Buddy (15 min, gardé 14 dans `mar_media_tfb_link`) une fois le fichier versé,
  vers le fichier du serveur sinon ou si TF Buddy ne répond pas. La fiche porte `stableUrls`. Contrôleur
  `MediaFileController` → service `MediaTfbService` → dépôt `MediaTfbRepository` ; envoi multipart par `ErpClient::upload`.
- Écarts : la route est publique comme les fichiers qu'elle remplace (servis sans session sous `/uploads/media/`) ;
  l'empreinte n'est pas devinable. Un `302` n'a pas d'enveloppe. Le vocabulaire des saisons, moments et usages de
  TF Buddy n'est pas écrit dans son contrat : les codes retenus sont ceux des références de son studio, lues à
  l'essai du 10/12/2026 ; l'essai relit ce qu'il porte et les références de son studio (`GET …/studio/references`), et signale
  un code qu'il ne porte pas encore.

**Lecture de la médiathèque de TF Buddy (11/12/2026, étape 2 lot 1, OpenAPI `docs/openapi/media.yaml` v1.3).**
Maquettes validées par Sam (`docs/maquettes/mediatheque-tfbuddy/`). `GET …/media-library` relit la médiathèque de
TF Buddy (`GET /api/v1/admin/media-library`, toutes ses pages, au plus toutes les dix minutes, `mar_media_tfb_sync`,
migration 064) : un média déposé chez lui devient une fiche `source: tfbuddy` (sans fichier ici ; ses adresses sont
les liens stables, qui servent son fichier lu chez TF Buddy, `200`, ou `503`), ses catégories manquantes s'ajoutent
(`tfb-…`), ses codes sont ramenés à ceux du Marketing ; un média versé d'ici n'est pas doublé ; une copie que TF Buddy
n'a plus est retirée. Une copie se modifie chez TF Buddy : `PATCH`, `DELETE`, `PUT …/thumbnail` → `409
RESOURCE_CONFLICT`, aucune étiquette n'y est proposée. `counts.tfbuddy` et le champ `tfbuddy` de la fiche disent ce qui
est rangé chez TF Buddy. Saisons : celles de TF Buddy ; les quatre fêtes sans code y sont des étiquettes libres
(migration 064). Le dépôt d'un fichier reste sur le serveur du Marketing (lot 2, après le refus `MEDIA_INVALID` du
versement). Écart : un `200` binaire n'a pas d'enveloppe (comme le `302`).

Versement corrigé (12/12/2026, Sam : « corrige le versement du Marketing comme cet envoi ») : du 10 au 11/12/2026, tout
envoi du Marketing a été refusé en 422 `MEDIA_INVALID`, alors qu'un envoi du cockpit (`consultant/bin/photo_webshop.php`,
média n° 10 chez TF Buddy) est passé du premier coup. Le versement part désormais comme lui : le fichier seul (plus de rendus
`thumbnail` / `web` / `poster`), `title`, `description`, `category` et un profil réduit à `category`, `product_id`,
`usages` (`MediaTfbService::CREATE_PROFILE`), dans un multipart construit par cURL (`CURLStringFile`, `ErpClient::upload`
sans transport injecté) ; plus de `source`. Le reste du classement (sous-catégorie, saison, boutique, échéance, moments,
détourage, étiquettes) part ensuite par `POST …/media-library` avec `id`, sans fichier ; refusé, il est repris champ par
champ, ce qui passe est gardé, ce qui est refusé est dit dans le compte rendu, et le média reste versé.

Tests (`api/tests/smoke.php`, même section) : `stableUrls`, 302 vers le fichier du serveur (original, web, vignette)
sans identité, 404 (empreinte inconnue ou mal formée), 422 (variante), correspondance des champs, envoi multipart et
étiquettes (transport aux formes du contrat de TF Buddy), le fichier versé ne repart pas, lien signé relu de la mémoire,
repli sur le fichier du serveur quand TF Buddy ne répond pas ; recopie (deux pages, une fiche versée d'ici passée,
catégories et codes, liens stables, fichier servi d'ici, 503, 409, pas de proposition, pas avant dix minutes, relecture
qui réécrit et retire, refus de TF Buddy gardé).

## 10. Variables et clés du module (novembre 2026)

Le module doit pouvoir être déplacé dans un autre projet : tout ce qui lui
appartient vit sous `mar_`, ses réglages compris (migration 040).

- **`mar_variable`** `(module, name)` — les réglages, en clair (valeur JSON) :
  adresses de l'ERP et du webshop, délais, dossier des envois, adresse publique.
  La valeur est un `LONGTEXT` (migration 042) : Social y range aussi ses caches
  (pages et comptes Meta, relevé des fiches Google), qui dépassent 64 Ko.
- **`erp_cles`** (depuis le 7 nov. 2026, migration 046 ; c'était `mar_keys`) — la table des
  clés **commune à tout l'ERP** : une ligne par clé (`cle`, `valeur`, `secret`, `indice`,
  `portail`, `integration`, `maj_le`, `maj_par`). Les lignes du Marketing portent
  `portail = mar` et le nom `mar.{module}.{nom}` (`mar.marketing.MAR_SESSION_SECRET`,
  `mar.social.meta_system_token`) ; leur valeur reste **chiffrée** : jetons de l'ERP et
  du webshop, mot de passe du compte de service, secret de session, jeton de
  service. Les clés `commun` des intégrations partagées (Meta : `meta_app_id`,
  `meta_app_secret`, `meta_system_token`…, jeton de service entre portails
  `erp_jeton_service`) sont en clair, tenues par le portail qui les saisit et lues par leur
  nom. `mar_keys` reste lue en repli jusqu'à sa suppression. Format `x1:` XChaCha20-Poly1305 (libsodium) ou `g1:` AES-256-GCM
  (OpenSSL), données associées `mar_keys:{module}:{nom}` (une valeur recopiée sous
  un autre nom ne se déchiffre pas). Clé maîtresse de 32 octets **hors de la
  base** : `MAR_KEYS_FILE`, à défaut `master.key` à côté du `.env` — tirée une
  fois par le déploiement, jamais réécrite. La perdre rend les clés illisibles :
  elle se sauvegarde avec le `.env`.
- `module` sépare Marketing (`marketing`) et Social & Ads (`social`), qui fait
  partie du même ensemble et suit le même format.

Lecture (`Config::get`, `Keys::get`) : la base, puis l'environnement (le `.env`
d'avant, en repli le temps de la transition), puis le défaut. Une valeur posée
depuis l'écran l'emporte donc sur le fichier. Restent dans l'environnement, par
construction : l'accès à la base (`MAR_DB_*`), la clé maîtresse
(`MAR_KEYS_FILE`), le chemin d'installation (`MAR_BASE_PATH`) et l'identité de
développement (`MAR_DEV_*` — une base modifiable ne doit pas pouvoir ouvrir le
module à n'importe qui).

Au déploiement, `php db/variables.php import` verse en base ce que le `.env`
porte encore, sans rien écraser ; `list` donne les noms et leur source, jamais une
clé.

| Méthode | Chemin | Périmètre | Réponse |
|---|---|---|---|
| GET | `…/variables` | marque | enveloppe — chaque réglage avec sa valeur effective et sa source (`base`, `fichier`, `absente`) |
| PUT | `…/variables/{name}` | marque | `{ value }` — enregistre en base ; accès à la base, identité de développement et secrets refusés (`422`) |
| DELETE | `…/variables/{name}` | marque | retire de la base ; le fichier reprend |
| GET | `…/keys` | marque | enveloppe — nom, 4 derniers caractères, source, lisibilité, date ; **jamais la valeur** ; `meta.masterKey.present` |
| PUT | `…/keys/{name}` | marque | `{ value }` — chiffrée ; la réponse ne la contient pas. `MAR_SESSION_SECRET` et `MAR_SERVICE_TOKEN` refusés : entretenus par le déploiement |
| DELETE | `…/keys/{name}` | marque | retire de la base |

Écran : Paramètres › Variables et clés. Tests (« Variables et clés ») :
chiffrement (rien du clair en base), clé maîtresse créée en 0640, valeur
recopiée sous un autre nom indéchiffrable, autre clé maîtresse → illisible et
repli sur le fichier, priorité base > fichier, amorçage refusé, 401, 403, 422,
réponse sans la valeur, import idempotent sans écrasement, secret de session lu
en base.

## 11. L'assistant réunit tous les supports (novembre 2026)

Maquette validée le 04/11/2026 : huit étapes — Cadrage, **Cible**, Produits &
offre, **Supports**, **Contenus**, Budget & validation, Planning, Récap.
Migration 041. Les routes existantes ne changent ni de chemin ni de forme ; elles
gagnent des champs (ajouts compatibles, §14 du standard) :

- `GET …/references` : chaque `channels[]` porte `grp` (`boutique | exterieur |
  social | google | direct`), `description`, `is_paid`, `lead_days` (délai type
  avant le lancement) et `editor` (l'écran qui produit le support) ; `crmSegments[]`
  liste les segments du CRM. Onze supports rejoignent les huit canaux ; les codes
  existants, leur famille `PHYSIQUE | DIGITAL` et « Pub physique / Pub digitale »
  ne changent pas (trois libellés suivent la maquette : Publicité Meta, Google Ads,
  Newsletter, Bâches extérieures, PLV, Distribution toutes-boîtes).
- Création et reprise d'un brouillon (`POST …/campaigns`, `PUT …/campaigns/{id}/draft`,
  `GET …/campaigns/{id}/draft`) : `channels[]` porte `quantity` et `details` ;
  `segment_ids[]` (segments du CRM visés, un identifiant inconnu est ignoré) ;
  `messages[]` `{lang: fr | nl, title, hook, offer_line, cta}` — le message que
  chaque support décline (une langue entièrement vide n'est pas gardée). Plusieurs
  cibles se cumulent : particuliers (avec leurs segments) et professionnels (avec
  leurs secteurs) — `client_target = mixte`.
- `…/shop-supports` (nouvelle, au standard) : les bâches (emplacement, largeur et
  hauteur en cm, matière `pvc | mesh`, fixation `oeillets | fourreaux | sangles`,
  quantité) et les cadres d'affiche (`A1 | A2 | A3`, quantité) de chaque boutique,
  déclarés dans Marketing en magasin › Bâches & affiches, repris par la carte
  « Bâches extérieures » / « Affiches » de l'assistant. Validation stricte (un champ
  inconnu ou une valeur hors liste refuse l'envoi entier), écriture réseau seul,
  lecture filtrée dans le dépôt pour une boutique.
- « Proposer avec Claude » (étape Contenus) appelle la rédaction du module Social
  (`…/social/redaction/proposer`), selon sa charte éditoriale : pas de second
  moteur de rédaction ici.

Tests (« Assistant : supports, cible, message », « Bâches et affiches des
boutiques ») : référentiel, aller-retour du brouillon, reprise sans doublon,
suppression en cascade ; 401, 403, 404, 422, pagination, filtres, isolation d'une
boutique, idempotence, liste vide.


## 12. Après la validation : fil de production, kit des franchisés, prime (novembre 2026)

Maquette validée le 05/11/2026. Migration 043, seed 007. Routes nouvelles au
standard (enveloppe `{success, data, meta}`, camelCase, codes d'erreur du §7.2,
montants du kit en centimes) ; écart résiduel : préfixe sans segment `{app}`
pour les routes réseau, comme le reste du module.

- `GET …/campaigns/{id}/production-sections` — le fil de production : une
  section par élément de la campagne (le message, chaque support coché, les
  consignes si des questions en caisse, les tenues, la vitrine, la prime), dans
  l'ordre des familles, avec son état `todo | doing | ready | validated`, son
  échéance (`dueOn` = début − délai du support) et, pour les bâches (`affichage`)
  et les affiches, le BAT de chaque boutique avec ses emplacements déclarés.
  Liste bornée par la campagne (une trentaine de sections au plus) : pas de
  pagination. 409 `RESOURCE_STATE_INVALID` tant que la campagne est en brouillon.
- `PUT …/production-sections/{section}` `{status, note}` — réseau seul (403
  sinon). Une section par boutique ne se valide qu'une fois toutes les boutiques
  d'accord (409). Idempotent.
- `PUT …/production-sections/{section}/shops/{shopId}` `{status, note}` — le
  réseau : `todo | sent | validated | redo` ; le franchisé, pour ses boutiques
  seulement (404 sinon) : `validated | redo` avec son retour. Un BAT qui repart
  rouvre la section.
- `GET …/campaigns/{id}/kit-versions` — versions envoyées, lien et lecture de
  chaque boutique (un franchisé ne voit que les siennes).
- `POST …/campaigns/{id}/kit-versions` `{posts: [...]}` — réseau seul ; 409 tant
  qu'une section reste à valider. Fige une version : un kit par boutique (message,
  offre, dates de la boutique, calendrier des posts, bâches et affiches,
  supports, tenues, questions en caisse, prime). Les posts viennent de Social
  (Créer un post, posts rattachés à `bo-{id}`, hors dark posts), lus par l'écran
  et validés ici (dates, heures, adresses d'image http(s), 300 au plus). 201.
- `GET …/campaigns/{id}/kit-previews/{shopId}` — le kit tel qu'il partirait
  (sans les posts, que l'écran ajoute).
- `GET /api/v1/public/marketing/campaign-kits/{token}` — **publique** : le kit
  d'une boutique par son lien personnel, en lecture seule, sur la tablette.
  Lien de 43 caractères, HMAC du secret de session et d'un sel ; la base n'en
  garde que l'empreinte (sha256). Stable d'une version à l'autre ; valable
  jusqu'à 30 jours après la fin de la campagne (60 jours au moins). 404 si
  inconnu ou expiré.
- `PUT /api/v1/public/marketing/campaign-kits/{token}/read-receipt` —
  **publique**, idempotente : la première lecture de la version reste.

Le PDF est l'impression du kit (A4, une page par partie, couverture) : la page
du lien propose « Télécharger le PDF ». Il n'y a pas de moteur PDF sur le serveur.

Prime de la marque pour le personnel — création et reprise d'un brouillon
gagnent (ajouts compatibles) : `staff_bonus_enabled`, `staff_bonus_who`
(`team | named`), `staff_bonus_rule` (`attainment | per_piece | ranking`),
`staff_bonus_threshold_pct`, `staff_bonus_amount`, `staff_bonus_extra_pct`,
`staff_bonus_extra_amount`, `staff_bonus_cap_amount` (en euros, comme le budget
de la campagne), `staff_bonus_form` (`voucher | gift_cheque | franchisee`),
`staff_bonus_paid_on` ; `shop_targets[].staff_headcount` (l'équipe de vente,
saisie à la main). Une prime attachée sans montant est refusée (422).

Supports ajoutés (seed 007) : `bons_imprimes` (cartes remises en caisse avec le
code d'un bon ; depuis le §13, ce bon vit dans TFBuddy et vaut en caisse comme
au webshop) et `goodies` (sacs, stickers, badges).

Tests (« Fil de production et kit des franchisés ») : 200, 401, 403, 404, 409,
422, isolation d'une boutique, idempotence, lien sans session, empreinte seule
en base, nouvelle version au même lien, prime enregistrée et refusée.

## 13. Les bons dans TFBuddy (novembre 2026)

Décision du 05/11/2026 : « le webshop doit venir de TFBuddy ». Le webshop
applique les bons de TFBuddy (même moteur que la caisse) : un bon créé ici vaut
**en caisse et au webshop**. La remise vient de l'étape « Prix » ; les anciens
bons du webshop restent visibles en lecture (§7).

**Ce qu'est un bon.** Une campagne de bons de l'ERP
(`/api/v1/admin/voucher-campaigns` : un code pour tous `SHARED`, ou des codes
uniques `UNIQUE`) rattachée à **une** promotion de l'ERP en mode
`VOUCHER_ONLY` — elle ne vaut qu'avec le code. La promotion est faite d'une ligne
de l'étape Prix (`mar_campaign_offer_item`) :

| Mécanique de la ligne | Promotion de l'ERP |
|---|---|
| `PERCENT` | `scheduled-product-discount`, `PERCENTAGE_DISCOUNT` |
| `CROSSED_PRICE` | `scheduled-product-discount`, `FIXED_PRICE` |
| `BUY_X_GET_Y` | `buy-x-get-y`, récompense `FREE`, la moins chère |
| `BUNDLE_FIXED`, `FREE_DELIVERY`, produit sans référence ERP, valeur non saisie | refusée (`422`, raison nommée) |

Périmètre de la promotion : les boutiques de la campagne (`SELECTED_SHOPS`,
`mar_shop.erp_shop_id`), ou tout le réseau (`ALL_SHOPS`). Plafond par ticket de
l'offre repris. Fin : celle saisie, sinon celle de l'offre, sinon celle de la
campagne.

**Séquence d'écriture** (celle du cockpit, essayée sur l'ERP le 24/10/2026) :
1. `POST /admin/promotions/{famille}` — `status: INACTIVE`, `activation_mode: VOUCHER_ONLY` ;
2. `POST /admin/voucher-campaigns` — `status: DRAFT`, code commun ou limite d'une utilisation par code ;
3. codes uniques : `POST …/{id}/codes/generate` par lots de 100 (`length: 8`, préfixe saisi, ou trois lettres de chaque boutique) ;
4. `PUT …/{id}/promotion` `{id_promotion, confirm_activation_mode_change: true}` (`409` = déjà rattachée) ;
5. activation, seulement si elle est demandée : `PATCH` de la promotion puis de la campagne de bons
   (`PATCH …/{id}/status` ; l'ERP le refuse pour un bon `UNIQUE` : repli sur `PATCH …/{id}`).
   Suspension : le même chemin avec `INACTIVE`.

L'ERP n'a pas de transaction : si une étape échoue, le message dit ce qui reste
dans l'ERP (« la promotion n° … reste inactive », « le bon n° … reste en
brouillon ») et le module ne garde rien. Rien ne passe en caisse avant
l'activation, qui reste un geste explicite (confirmation à l'écran).

**Stockage.** Migration 044 : `mar_campaign_erp_voucher` — le lien entre la
campagne et le bon de l'ERP (l'ERP n'a pas de champ pour la campagne), et de quoi
le retrouver (`erp_voucher_campaign_id` unique, `erp_promotion_id`, famille, type
de code, code commun, codes demandés). L'état, les codes et les utilisations sont
**relus dans l'ERP** à chaque lecture (`GET …/{id}` et `…/{id}/codes`, 200 par
page) ; un bon illisible est dit (`readError`), jamais tu.

**Contrat** (au standard, comme les routes nouvelles) :
- `GET …/campaigns/{id}/erp-vouchers` → `data {campaignId, configured, message,
  canEdit, vouchers[], lines[]}`. Un bon : `id, name, offerItemId,
  erpVoucherCampaignId, erpPromotionId, promotionFamily, codeType, sharedCode,
  codesRequested, createdAt, status (DRAFT | ACTIVE | INACTIVE), validTo,
  redemptions, complete, missing[], codes[] {code, status, usages, limit},
  codesTotal, readError`. Une ligne : `offerItemId, label, mechanic,
  mechanicLabel, summary, eligible, reason`. Collections bornées par la
  campagne (quelques bons, lignes de l'offre) : pas de pagination.
- `POST …/campaigns/{id}/erp-vouchers` — champs en liste blanche :
  `offerItemId` (requis), `codeType` (`SHARED | UNIQUE`), `sharedCode` (4 à 20
  `A-Z 0-9 -`, tiré au hasard si vide), `usageLimitTotal`, `count` (1 à 2000,
  `UNIQUE`), `perShop`, `prefix` (8 au plus), `validFrom`, `validTo`
  (AAAA-MM-JJ), `usageLimitPerCustomer`, `activate`. `201` avec le bon relu ;
  une activation refusée après création répond `201` avec `warning`.
- `PATCH …/campaigns/{id}/erp-vouchers/{voucherId}` `{status}` — idempotent.
- Erreurs : `401` ; `403 PERM_ROLE_REQUIRED` (franchisé sur une campagne
  réseau) ; `404 RESOURCE_NOT_FOUND` (campagne invisible pour l'appelant, bon
  d'une autre campagne) ; `422 VALIDATION_FAILED` (champ nommé, ou refus de
  l'ERP avec sa raison) ; `502/503 DEPENDENCY_UNAVAILABLE` (ERP qui refuse le
  compte, ou `MAR_ERP_API_BASE` vide).
- Accès à l'ERP : celui du §8 (`MAR_ERP_API_TOKEN`, ou le compte de service) ; il
  doit pouvoir **écrire** les promotions et les campagnes de bons.

**Écarts résiduels.** Préfixe sans segment `{app}` (§3.2). `POST` sans clé
d'idempotence : deux envois créent deux bons dans l'ERP — l'écran bloque le
bouton pendant l'écriture. Pas d'OpenAPI du module (l'écart du §3 vaut ici).

Tests (« Bons dans TFBuddy », ERP simulé aux formes de son swagger et de la fiche
relue par le cockpit — aucun compte de test TFBuddy) : 401, 200, lignes
éligibles et raisons, 422 (champ inconnu, codes sans nombre, code illisible, fin
avant début, prix de formule, produit hors ERP), 404, ordre et corps des appels,
codes par lots (100 + 100 + 50), activation et repli `UNIQUE`, suspension
idempotente, refus de l'ERP sans trace, 403 franchisé, isolation d'une boutique,
ERP non configuré (503). Le premier vrai bon se crée en production, par un geste
de la personne qui pilote la campagne.

## 14. Les catalogues produits (novembre 2026)

Des catalogues imprimés tirés du **webshop** (prix web, gammes : Noël, Saint-Nicolas…), de
**8 à 16 pages, toujours par 2** (`pageCount` : 8, 10, 12, 14 ou 16 — client, 14 novembre 2026 :
« rajouter une page, c'est toujours par 2 » ; choisi à la création, modifiable par 2) : quatre pages fixées par
la **Charte des catalogues** de la marque et verrouillées — couverture (page 1), page 2,
avant-dernière et dernière (« commandez en ligne ») —, et 4 à 12 pages intérieures (nombre
fixé par le format) remplies par catégorie du webshop dans l'une de trois
mises en page (`vedette` 1 + 4, `grille` 2 × 3, `liste` 12 avec prix), A5 ou A4, FR / NL, une
version générale et une version par boutique (prix de SA boutique, son QR, son adresse).
Contrat écrit **avant le code** : `docs/openapi/catalogues.yaml` (premier OpenAPI du module).

**Sources (lecture seule).** Rien du webshop n'est recopié. Les produits, photos, catégories,
gammes et prix sont relus dans TFBuddy par le client unique de l'ERP (`ErpClient`,
`WebshopCatalogueRepository`), avec les mêmes lectures que « Créer un post » du module Social :
`GET /api/v1/shops/{id}/products/available?webshop_active=1&alias_type=webshop&include=webshop,portions,availability_periods,webshop_availability`
(FR, puis NL pour les noms ; `webshop.price_gross` = prix du webshop de la boutique,
`portion_price` = prix au comptoir, `availability_periods` = gammes ; cartons B2B écartés),
`GET /api/v1/product-availability-periods` (gammes actives) et `GET /api/v1/public/shops`
(adresse, horaires, téléphone ; `GET /api/v1/shops` en complément). **Lu en direct** depuis le 02/12/2026
(client : « dans les catalogues, je ne veux pas de cache, seulement du direct API ») : plus de lecture gardée
(avant : 30 min les produits, 15 min les gammes, les boutiques et les promotions, dans `mar_catalogue_cache`) ; une
même lecture n'est pas refaite dans une requête (mémo vidé à chaque requête, `RequestScope`) et les lectures
indépendantes partent ensemble (`ErpClient::getMany`, cURL multi). TFBuddy muet : des listes vides et l'erreur dite
(`WEBSHOP_UNREADABLE`, `PROMOTIONS_UNREADABLE`, `GAMMES_UNREADABLE`), jamais une ancienne copie. Campagne : les produits ERP de
son offre (`mar_offer_item.sku_ref` = `erp-{id}`) et ses boutiques. Adresse du webshop (QR) :
réglage `webshop_url` du module Social, à défaut `MAR_WEBSHOP_URL` ; sinon pas de QR, dit.

**Stockage.** Migration 047 : `mar_catalogue` (titre, propriétaire `marque | boutique`,
`shop_id`, source `gamme | campagne | choix` et sa référence, format, état
`brouillon | pret | imprime`, exemplaires, réglages JSON validés : langues, boutiques des
versions, nombre de pages `pageCount`, produits `{id, on}`, pages intérieures `{layout, category}`),
`mar_catalogue_cache` (**plus ni lue ni écrite depuis le 02/12/2026** : gardée en base par prudence — aucune table
n'est supprimée par une migration ; elle peut l'être plus tard, à part). Migration 049 : `pageCount` posé une fois sur les catalogues d'avant (le plus
petit de 8 / 12 / 16 qui contient leurs pages intérieures + 4 ; aucune page retirée, une liste plus
courte est complétée de pages vides à la lecture). La charte vit dans `mar_variable`
(`catalogues.charte` : logo de la médiathèque, couleurs, couvertures par gamme avec une générique,
page 2 et avant-dernière page — titre, texte, image, FR / NL —, dernière page FR / NL).

**Nombre de pages (novembre 2026).** `pages` = exactement `pageCount − 4` pages intérieures : plus
courte, complétée de pages vides (« Notre sélection », qui prend les produits restés sans place) ;
plus longue, `422 VALIDATION_FAILED` (`pages`) ; `[]` = répartition automatique sur ce nombre exact
(grilles, puis listes si ça ne tient pas ; `PAGES_EMPTY` / `PRODUCTS_OVERFLOW` au document). Changer
`pageCount` sans `pages` : des pages vides s'ajoutent à la fin ; en réduisant, seules des pages de la
fin SANS produit partent — sinon `422 CATALOGUE_PAGES_NOT_EMPTY` (une ligne par page) et rien n'est
écrit. Le document rend `pageCount` pages : `cover`, `brand` (`slot: page2`), les pages intérieures,
`brand` (`slot: penultimate`), `back` — les quatre de la marque `locked: true`.

**Description sous les photos (04/12/2026, v1.31 — remplace la forme de la v1.30 ci-dessous).** Client : « dans le Marketing, affiche les ingrédients en
attendant » (maquettes D1-D6). Les champs de description de TFBuddy (`information_1`, `information_2`) sont vides
partout ; seuls les ingrédients du webshop (`webshop.ingredients`, lus avec `include=webshop` en `lang_code` fr et nl)
sont remplis. Une seule fonction choisit la source (`Support/ProductDescription::pick`) : la fiche produit du Cockpit
d'abord — `information_1` = FR, `information_2` = NL (décision du 04/12/2026) —, sinon les ingrédients de la langue ;
jamais le français en NL, aucune concaténation. Courte = le texte coupé au nombre de lignes de la mise en page, longue =
le même texte en entier. Nettoyage : préfixe « Ingrédients: » / « Ingrediënten: »
retiré, espaces doubles et point final en double ramenés à un, texte vide quand il ne redit que le nom et le poids
(sans accents ni casse), coupé au mot à 1000 caractères. `catalogue-products` rend `description {fr, nl}` ; le
document rend `products[].description` dans la langue de la version (null : rien — jamais de français en NL) et
`desc` (le réglage résolu) sur chaque page de produits. Réglage `pages[].desc` `{on, lines, linesBig, size, color,
font}` en listes fermées (422 hors liste) ; absent = celui de la mise en page, activé : un catalogue d'avant les
imprime d'office. Rendu (aperçu, PDF, dashboard franchisé) coupé au mot avec « … », même hauteur sur une rangée ;
l'aperçu seul signale « pas de description ». Le bon de commande imprime sous le nom la description longue de sa
langue (`products[].descriptionLong` du document, même quand la page l'éteint) ; l'alerte `PRODUCT_NO_DESCRIPTION` de la
v1.30 est calculée sur la même description. Écart résiduel : aucun nouveau
(routes existantes, champs ajoutés).

**Nombre de pages calculé (02/12/2026, v1.28).** Client : « le catalogue doit s'adapter au nombre de pages des
catégories cochées (par paire, car c'est comme ça que ça s'imprime) ». Par défaut (`pageCountFixed` faux), le nombre
se calcule à chaque `PUT` qui change `products`, `pages`, `shopIds` ou `gammeBlocks`, et à la création
(`CatalogueService::autoSize`) : 4 pages de la marque + les pages qui portent des produits (selon leur mise en page) +
les présentations de gamme + les pages libres de parité d'une présentation (gamme par gamme), arrondi au pair
supérieur, 8 à 16. Une catégorie qui manque de place prend sa page (`placeCategories` ; gamme par gamme `autoBlocks`),
une page qui ne porte plus rien part ; une seule page libre peut rester (parité, ou 8 pages au moins), celle qui a sa
photo d'abord, à sa place. Au-delà de 16 : `422 CATALOGUE_PAGES_OVERFLOW` (les catégories sans place nommées), rien
n'est écrit ; un catalogue qui débordait déjà (créé d'une grande gamme, à 16 pages) n'est pas bloqué pendant qu'on
décoche. `pageCountFixed: true` (« Fixer le nombre de pages ») garde la règle ci-dessus (`pageCount` choisi) ; un
`pageCount` envoyé seul (dashboard d'avant, dont le relais ne transmet pas `pageCountFixed`) est vérifié puis ignoré :
le dashboard franchisé suit le calcul et lit le même document. Ni les leaflets et dépliants, ni un catalogue imprimé
ne bougent. Écrans : « 12 pages (calculé) » et la case « Fixer le nombre de pages » (`PageCountAuto.tsx`).

**Pages de présentation, gabarits, place libre (14 novembre 2026).** Demandes du client : « une
page de présentation (seule ou avec liste de produits), templates et layout ; chaque gamme doit avoir
son illustration », « choisir à chaque fois 2-3 possibilités », puis « chaque page a sa catégorie,
avec possibilité, s'il y a de la place, de mettre soit une photo (de la médiathèque) soit une
illustration ». Une page intérieure est désormais `{layout, category, template?, gamme?, text?,
textNl?, filler?, fillerMediaId?}` (`OpenAPI v1.2`, ajouts compatibles : `{layout, category}` reste
valable, sans `template` = A). `layout` gagne `presentation` (illustration, nom de la gamme, texte)
et `presentation_liste` (la même avec les 8 premiers produits de la gamme et leurs prix) — `gamme`
y est obligatoire (une gamme active du webshop), `text` / `textNl` 400 caractères au plus.
`template` ∈ `A · B · C` sur toute page (produits : classique · bandeau · épuré ; présentation :
illustration · pleine couleur · photo pleine). Sur une page de produits, `gamme` ne prend que les
produits de cette gamme ; `filler` = `photo` (+ `fillerMediaId` : image de `mar_media`, pas
archivée ; pour une boutique, du réseau ou d'elle-même) ou `illustration` (le dessin de la gamme de la
page — ou de la première gamme du catalogue —, sinon le dessin de la famille de la catégorie,
`img/print/…` et `img/…` livrés avec le module : jamais une image inventée). Tout autre valeur :
`422 VALIDATION_FAILED`, champ nommé (`pages[i].template`…), rien n'est écrit. Rangement au plus
court (seuls les champs qui ne valent pas leur défaut). Le document : pages `presentation`
(`imageUrl` = visuel de la couverture de la gamme dans la charte, sinon photo du webshop ;
`drawing` / `drawingUrl` = dessin de saison ; ni l'un ni l'autre : un cadre sobre et
`GAMME_NO_ILLUSTRATION`) ; pages `products` avec `template`, `gamme`, `drawing` (rappel dans
l'en-tête), `room`, `fillable` (une rangée entière libre) et `filler`. **Répartition automatique** d'un
catalogue de plusieurs gammes : chaque gamme commence par sa page de présentation, puis ses
produits par catégorie ; sans la place, la présentation porte la liste (`presentation_liste`), puis
les pages passent en listes. Réduire `pageCount` ne retire jamais une présentation en silence
(`CATALOGUE_PAGES_NOT_EMPTY`). Nouvelle route du dashboard : `GET …/shops/{shopId}/catalogue-media`
(ci-dessous).

**Promotions, bundles et disponibilité (14 novembre 2026, `OpenAPI v1.3`).** Demandes du client :
« rajouter les bundles et promotions (via API) et les appliquer dans une vignette dans la catégorie », puis
« rajouter aussi les données de disponibilité ». **Lues** (même chemin que les autres lectures : compte du
Marketing, sinon celui de Social ; jamais d'écriture) : `GET /api/v1/admin/promotions/bundles`,
`/buy-x-get-y`, `/quantity`, `/scheduled-product-discount` (`status=ACTIVE&limit=100`, liste `{items,
pagination}` puis la fiche `/{id}` de chacune — la liste ne porte que des compteurs), mises à la forme du
module par `ErpPromotionService::normalize` (celle de la route `erp-promotions`) : `bundle_promotion.bundle_price`
et `items[].id_product/quantity` ; `trigger`/`reward` (`quantity`, `product_ids` ou `products`, `category_ids`
ou `categories`, `type`, `value`) ; `quantity_promotion` (`mechanism_type`, `bundle_quantity`, `free_quantity`)
et `eligible_product_ids` ; `reward_product_ids`, `reward_category_ids`, `discount_type`, `discount_value` ;
`valid_from`/`valid_to`, `schedule[]`, `shop_scope_type`/`shop_ids` (texte « 4,5 » accepté),
`activation_mode`. Version d'une boutique : `GET /api/v1/shops/{id}/scheduled-product-discounts/active` (non
décrite par le swagger : identifiants `id_promotion`, `promotion_id` ou `id` ; illisible = la liste du
réseau fait foi). Lu en direct (02/12/2026 ; gardé 15 min avant) : les listes des quatre familles ensemble, puis
toutes les fiches ensemble.
**Appliquées** : actives, pas « avec un bon seulement » (`VOUCHER_ONLY`), du réseau (version générale) ou de la
boutique de la version, valables pendant que le catalogue circule (la période de sa première gamme datée,
sinon dès aujourd'hui ; une promotion finie ne s'imprime jamais), touchant au moins un produit ou une
catégorie lus ; un bundle dont un produit n'est pas vendu par la boutique est écarté. Un bundle, un « X achetés
= Y », une promotion de quantité = une **vignette** (`kind: offer` au document : badge « Bundle » · « 2+1 » ·
« 3 pour 2 », phrase « le 3e offert », produits et photos, prix et ancien prix quand on les connaît — bundle :
`bundle_price` et la somme de ses produits aux prix de la version ; X+Y sur un seul produit : prix des X et des
X + Y —, période « du 1/12 au 6/12 · le week-end · 8h–12h ») qui **occupe une case** de la page de la
catégorie de son premier produit (devant ses produits ; jamais dans la liste d'une présentation) ; une remise
programmée **barre le prix** des produits visés (`oldPriceCents`, `promo.label` « −10 % »). **Choix** :
`offers: [{type, id, on}]` (`type` ∈ `bundle · buyXGetY · quantity · scheduledDiscount`) dans les réglages ;
une offre absente est cochée d'office si elle touche un produit coché ; type inconnu, forme, ou identifiant
que TFBuddy ne rend pas pour ce catalogue → `422 VALIDATION_FAILED` (`offers[i].type|id|on`) ; TFBuddy muet :
les choix sont gardés tels quels. TFBuddy muet au document : alerte `PROMOTIONS_UNREADABLE`, aucune vignette,
aucun prix barré. **Disponibilité** : `availability` de chaque produit de `catalogue-products`
(`periods[{id, from, to}]` en JJ/MM — `from_md`/`to_md`, sinon `start_date`/`end_date` de la période sur la
ligne du produit, sinon ceux de la gamme — et `leadHours` = `preparation_lead_time_hours` de l'ERP, 0 = rien) ;
au document, sous le prix, « du 1/12 au 6/12 · sur commande 48 h » (NL « van 1/12 tot 6/12 · op bestelling
48 u ») — la période d'une gamme du catalogue, sinon la seule du produit ; rien de connu : `null`.
`showAvailability` (booléen, vrai par défaut ; autre valeur `422`) l'éteint. Le swagger ne décrit pas de
jours de la semaine ni de précommande pour un produit : rien de tel n'est lu.

**Une catégorie = sa page, en-têtes, grandes vignettes (14 novembre 2026, `OpenAPI v1.4`).** Demande du client
(capture d'une page « COUGNOU · NOËL · FROMAGES & SALAISONS » qui mélangeait trois catégories après l'ajout
d'une catégorie) : « quand je rajoute une catégorie, la catégorie est sur une page avec son illustration (2 ou 3
possibilités de montrer le titre et l'illustration) et 3-4 possibilités de montrer les produits ». **Répartition
automatique** : une page (ou plus) par catégorie ; sans la place même en listes, la dernière page devient
« Notre sélection » en liste. **Ajout** : un `PUT` qui change `products` sans `pages` (`placeCategories`) donne sa
page à chaque catégorie qui a gagné des produits cochés et ne tient plus dans ses pages — une page vide reprise
(sans produit, ni présentation ; placée juste après les pages de la catégorie quand elle continue), sinon
`pageCount` + 2 (16 au plus, les deux pages avec le gabarit et l'en-tête de la première page de produits), sinon
rien ne bouge ; au document, `CATEGORY_NO_PAGE` nomme la catégorie (« ses produits vont en « Notre sélection » »
ou « n'ont pas de place » ; « plus de place : 16 pages »). Retirer une catégorie laisse sa page vide (jamais
retirée en silence ; elle est la première reprise). Les vignettes de promotions ne sont pas comptées par ce
calcul (le document dit le débordement). **`header`** d'une page de produits : `titre` (défaut, absent) ·
`bandeau` · `grande` ; autre valeur `422 VALIDATION_FAILED` (`pages[i].header`), ignoré sur une présentation ;
rangé dans l'ordre fixe des clés d'une page (`PAGE_KEYS`, MySQL 8 réordonne les clés JSON). Distinct du gabarit
A · B · C (fond, cartes, alignement) : B a déjà un bandeau avec un petit pictogramme, mais ni A ni C ne font la
« grande illustration », d'où un réglage à part. **Illustration** (`drawing`, `drawingUrl` absolue) : le dessin
de la famille de la catégorie (la règle des vignettes sans photo, `familyImage`), sinon la gamme de la page, sinon
la première gamme du catalogue, sinon `null` — jamais inventée. **`mosaique`** : grandes vignettes 2 × 2,
4 produits (place libre à 2 produits au plus). **`une_image`** · **`deux_images`** (v1.25, 28/11/2026, « 1 image - 2 images »,
« produits en grandes images ») : un ou deux produits en grand par page ; la place libre d'une page `deux_images` à
un produit prend la seconde moitié (la photo d'ambiance), celle d'une page `une_image` vide toute la page. **`pleine`** (17/11/2026, client : « une possibilité de produit
pleine page, 1 seul produit et sa promotion ») : un produit sur toute la page, le champ de page `product` (seulement
avec `pleine`, sinon `422 pages[i].product`) le choisit et le réserve à sa page avec sa promotion (la première
vignette qui le contient) ; sans `product`, le premier de sa catégorie ; absent de la version : `PAGE_PRODUCT_MISSING`.
Une page vide reprise pour une catégorie ajoutée repasse en `grille`. `catalogue-products` de la boutique rend `headers`. **Disponibilité en pied de page** (même jour, client : « la disponibilité en dessous de page en
footer (par catégorie) ») : `availabilityFooter` sur chaque page de produits (et présentation avec liste), composé
par le serveur pour que Marketing et dashboard impriment la même ligne (`availabilityFooter()`) — tous la même :
« Disponible du 1/12 au 31/12 · sur commande 48 h » (NL « Beschikbaar … ») ; sinon la plus courante puis les
produits qui diffèrent (« Bûchette individuelle : du 1/12 au 24/12 », un produit sans donnée : « voir en
boutique ») ; au-delà de 80 caractères (une ligne en A5), la plus courante + « certains produits : voir en boutique » ; aucune donnée
ou `showAvailability` faux : `null`. `availability` reste sur chaque produit (API), plus imprimé sous le prix ; les
vignettes de promotions gardent leur période. **Image d'une vignette d'offre** (même jour, capture d'une vignette « Cougnou 4+1 » au cercle vide : « insert
picture from médiathèque ») : `offers[i].mediaId` — une image de la médiathèque, même règle que la place libre
(pas archivée, pas une vidéo ; pour un catalogue de boutique, du réseau ou d'elle-même), sinon `422`
`offers[i].mediaId` ; `null` la retire. Rendu toujours `{type, id, on, mediaId}` dans cet ordre (MySQL 8). Au document,
la vignette porte `imageUrl` (elle remplace les photos des produits) ; image disparue : `OFFER_MEDIA_MISSING` et les
photos. Sans photo ni image : le dessin de la famille de la page (sinon l'illustration de l'en-tête), plus de cercle vide. **En-tête gamme puis catégorie** (même jour, capture d'une page « NOËL » au petit pictogramme : « commencer avec
le nom de la gamme et son illustration, ensuite catégorie produit (possibilité ou pas en lettres manuscrites), ensuite les
produits ») : la gamme de la page, sinon celle des gammes du catalogue que portent le plus de ses produits
(`gammeTitle`, illustration `drawing` / `gammeImageUrl` : charte, photo du webshop, dessin de saison), puis la catégorie
(`title`) en sous-titre ; les trois en-têtes (`titre` · `bandeau` · `grande`) s'appliquent à ce bloc. Sans gamme
(catalogue « au choix », « Notre sélection ») : la catégorie seule, avec le dessin de sa famille. `script` (booléen par
page, rangé seulement vrai, `422` sinon) : la catégorie en lettres manuscrites — Playwrite DE VA, la police manuscrite
déjà livrée avec le module (`public/fonts`, la même que le Studio visuel) et avec le design system du cockpit ; aucune
police ajoutée. `familyDrawingUrl` : le dessin de la famille du titre (vignettes sans photo, dashboard).

**Routes de la marque** (session, rôle réseau ; un compte de boutique → `403 PERM_ROLE_REQUIRED`) :

| Méthode | Chemin | Rôle |
|---|---|---|
| GET | `/api/v1/marketing/catalogues` | liste paginée (`page`, `perPage` ≤ 100, `sort` ∈ `updatedAt, createdAt, title`, `filter[owner|status|shop][eq]`) |
| POST | `/api/v1/marketing/catalogues` | création `{title, source{kind, ref}, format?, pageCount? (8 · 10 · 12 · 14 · 16, pris seulement avec `pageCountFixed: true` depuis la v1.28 — sinon calculé), pageCountFixed?, langs?, shopIds?, products?, pages?}` — `201`. v1.18 (21/11/2026, fusion des imprimés, étape 2) : `support?` (`catalogue` · `leaflet` · `depliant`, marque seule, format fixe A5 / A4) et `brochureTemplate?` (un modèle des brochures, `papier` par défaut) ; 422 `support`, `format`, `brochureTemplate` |
| GET / PUT / DELETE | `/api/v1/marketing/catalogues/{id}` | lecture, remplacement des champs présents (`pages: []` = répartition automatique), suppression `204` puis `404`. v1.18 : chaque catalogue porte `support`, `brochureTemplate`, `brochureTexts` (null pour un catalogue) ; en `PUT` d'un leaflet ou d'un dépliant, `brochureTemplate` et `brochureTexts` (`{fr|nl: {clé: texte}}`, 400 caractères, une langue envoyée remplace la sienne) ; le document d'un leaflet n'a qu'UNE page de produits (tous les produits cochés) ; le dashboard franchisé ne reçoit pas les leaflets ni les dépliants |
| GET | `/api/v1/marketing/catalogue-brochures` | v1.19 (21/11/2026, fusion des imprimés, étape 3) — les brochures enregistrées des campagnes (`mar_campaign_brochure`, l'ancien générateur), paginées : campagne, format, support, modèle, produits cochés, date, `catalogueId` (le leaflet repris, null sinon). Marque seule. Création `POST …/catalogues` avec `fromBrochure: {campaignId, format}` (support du format, source = la campagne, réglages présents ; sinon 422 `fromBrochure`) : rejouée, rend le catalogue déjà repris en `200`. Les routes `…/campaigns/{id}/brochures` ne changent pas |
| GET | `/api/v1/marketing/catalogues/{id}/document?shopId=&lang=` | la version mise en pages (couverture, pages, dernière page, alertes) |
| GET / PUT | `/api/v1/marketing/catalogues/{id}/brand-pages` | v1.10 (21/11/2026) — les 4 pages de la marque PROPRES à un catalogue de la marque (couverture, page 2, avant-dernière, dernière) : `common` (celles de la charte publiée qu'il lit) et `own` (les siennes, null = suit la charte). PUT : chaque page entière ou null ; rangées dans `settings.brandPages` (sans migration) ; le document les prend sans publication, les autres catalogues ne bougent pas ; la copie adaptée par une boutique les garde. Catalogue de boutique `422` (`owner`), 404 inconnu, 422 nommé. v1.11 : une couverture (charte ou propre) porte `showShop` (vrai par défaut ; faux = pas de nom de boutique sous le titre). v1.12 : chaque page de la marque porte `look` {élément: {show, font, color}} (logo, titres, textes, QR, coordonnées…) et la couverture `kickerFr` / `kickerNl` ; au document, `look` sur chaque page, les éléments de données masqués n'y partent pas. v1.15 : élément `name` de la dernière page (le nom de la boutique, masquable seul) ; vérification `fit` : 850 à l'avant-dernière en gabarit A. v1.16 : police et couleur sur chaque champ de texte (QR, coordonnées, nom, légende), couleur du logo. v1.17 : dernière page `qrTarget` (webshop / business) et `qrLabelFr` / `qrLabelNl`, élément `delivery` ; charte `colors.rule` (filets, abricot) ; dessin `bureau` |
| GET | `/api/v1/marketing/catalogue-products?shopIds=&relire=1` | le webshop des boutiques : par produit, le prix de chacune, le prix le plus répandu et les boutiques qui en ont un autre. v1.22 (27/11/2026) : `relire=1` relisait l'ERP au lieu de la lecture gardée 30 min ; v1.28 (02/12/2026) : tout est lu en direct, `relire=1` reste accepté sans effet (« ↻ Recharger » de l'étape 2), `gammesError` rendu. v1.21 (26/11/2026) : `offWebshopCategories` — familles du catalogue du Marketing dont aucun produit n'est sur ce webshop (nommées à l'étape 2, pas ajoutables) ; aussi dans `catalogue-products` de la boutique |
| GET / PUT | `/api/v1/marketing/catalogue-charter` | la Charte des catalogues (v1.9 : police et couleur du titre et du sous-titre de chaque couverture) |
| PUT | `/api/v1/marketing/catalogue-shops/{id}` | v1.9 (17/11/2026) — ce qu'une boutique imprime en plus à la dernière page et que l'ERP ne porte pas : second téléphone, webshop direct (le QR), logo (médiathèque), et (v1.13, 21/11/2026, migration 054) ses horaires des fêtes FR / NL `holidayHoursFr`, `holidayHoursNl` (600 caractères, plusieurs lignes ; `DocShop.holidayHours` au document), et (v1.14, migration 055) la page « Le magasin » (gabarit C de la dernière page) : `photoMediaId`, `mapsUrl` (vide : fait de l'adresse de l'ERP), `openingHoursFr` / `openingHoursNl` (vides : ceux de l'ERP) ; `DocShop.photoUrl`, `DocShop.mapsUrl` au document ; (v1.17, migration 056) catalogue « Bureaux » : `businessUrl` (le QR de commande entreprise), `deliveryHoursFr` / `deliveryHoursNl` (`DocShop.deliveryHours`) ; `mar_catalogue_shop_contact`. L'e-mail est lu dans l'ERP. Marque seule ; 404 boutique inconnue, 422 nommé |

**Routes du dashboard magasin** (cockpit, portail Pilotage réseau — à brancher dans un second
temps, dépôt consultant_BO) : `/api/v1/integration/marketing/shops/{shopId}/…`, `shopId` =
identifiant de caisse ERP de la boutique. Jeton de service entre portails : `X-Service-Token` =
`erp_jeton_service` d'`erp_cles` (portail `commun`), comparé en temps constant — absent
`401 AUTH_TOKEN_MISSING`, faux `401 AUTH_TOKEN_INVALID` ; boutique inconnue du Marketing `404`.

| Méthode | Chemin (après `…/shops/{shopId}`) | Rôle |
|---|---|---|
| GET | `/catalogue-products[?direct=1]` | ce que la boutique vend au webshop, à SES prix (`priceCents`, `shopPriceCents`), catégories, gammes, mises en page et nombres de pages permis (`pageCounts`). v1.28 (03/12/2026) : `direct=1` lit TF Buddy à l'instant, sans la lecture gardée ni repli — les produits à cocher du bon de commande ; une autre valeur : 422 |
| GET | `/catalogue-media` | les images de la médiathèque qu'elle peut mettre à la place libre d'une page : du réseau et les siennes, ni archivées ni vidéos (paginé, `perPage` ≤ 100, `filter[name][like]`) |
| POST | `/catalogue-media` | importer une photo `{name, contentBase64}` (15/11/2026) : dans la médiathèque, rangée à SA boutique (source `cockpit`) ; une image seulement, 5 Mo au plus ; `201` créée, `200` si le même fichier y est déjà (pas de copie), `409` s'il est à une autre boutique ; `422` sinon. Pour la place libre d'une page ou la vignette d'une promotion (`offers[].mediaId`) |
| GET | `/catalogues` | ses catalogues seulement (paginé, `filter[status][eq]`) |
| POST | `/catalogues` | création `{title, source{kind: gamme | choix, ref?}, format?, pageCount?, langs?, products?, pages?}` |
| GET / PUT / DELETE | `/catalogues/{id}` | le sien seulement : celui d'une autre boutique ou de la marque → `404` |
| GET | `/catalogues/{id}/document?lang=` | sa version (ses produits, ses prix, son QR, ses coordonnées) |
| POST | `/catalogues/{id}/print-links` `{lang}` | lien signé 48 h vers la page d'impression du Marketing (`{MAR_PUBLIC_BASE_URL}/catalogue/?t=…`) — `201 {url, token, expiresAt}` ; `503` sans `MAR_SESSION_SECRET` |

Contraintes **appliquées par le serveur** pour un catalogue de boutique : produits vendus par la
boutique seulement (`422 CATALOGUE_PRODUCT_NOT_SOLD`, produit par produit) ; prix de la boutique
toujours (aucun champ de prix accepté) ; 8 à 16 pages, par 2 (9, 11, 18… : 422), dont les quatre de la charte
(couverture, page 2, avant-dernière, dernière : aucun champ pour elles, une page intérieure n'a que
`{layout, category, template, gamme, text, textNl, filler, fillerMediaId}`) ; cinq mises en page ; photos de la place libre du réseau ou d'elle seule ; source `gamme` ou `choix` ; aucune autre boutique.
Le filtrage est dans `CatalogueRepository` (`owner = 'boutique' AND shop_id = :boutique`).

**Impression** : `GET /api/v1/public/marketing/catalogue-prints/{token}` (lien signé HMAC avec
`MAR_SESSION_SECRET`, sans point, 48 h ; falsifié, expiré ou mal formé → `404`). La page
`catalogue/index.html` compose les pages et ouvre la boîte d'impression : « Enregistrer au format
PDF ». **Un seul moteur d'impression** pour les brochures et les catalogues (`src/lib/print.ts`,
polices `fontFaces` des brochures) : le PDF est celui du navigateur, comme pour les brochures.

**Écarts résiduels, signalés plutôt que contournés :**
- La **gamme** est une période de disponibilité de TFBuddy (`product-availability-periods`) :
  sans gamme active au webshop, on part d'une campagne ou de produits choisis.
- Le PDF n'est pas produit par le serveur (aucun moteur PDF côté module, comme pour les
  brochures) : le dashboard ouvre la page d'impression par son lien signé.
- `POST` sans clé d'idempotence ; pas d'`ETag` (l'écran enregistre chaque geste dans l'ordre).
- Préfixe des routes de la marque sans segment `{app}` (§3.2) ; le `401` sans identité de ces
  routes garde la forme du routeur.

Tests (`api/tests/smoke.php`, « Catalogues produits » ; TFBuddy simulé aux formes que Social lit
déjà en production) : 200 et enveloppe, 401 (sans identité ; sans jeton de service ; faux jeton),
403 (compte de boutique sur les routes de la marque), 404 (catalogue, boutique, lien), 422
(champs inconnus, source, gamme ou campagne inconnues, format, boutique inconnue, mise en page,
état, quantité, charte, gabarit, présentation sans gamme ou d'une gamme inconnue, texte trop long,
place libre inconnue, photo absente, inconnue, archivée, vidéo ou d'une autre boutique), présentations
de chaque gamme en répartition automatique (et leur liste quand la place manque), isolation d'une boutique (lecture, modification, suppression, document,
lien, liste), contraintes de la boutique, pagination et `perPage` ramené à 100, suppression
idempotente (`204` puis `404`), cache des lectures du webshop.

Couches : contrôleurs `CatalogueController` (marque) et `CatalogueIntegrationController`
(boutique, impression) → service `CatalogueService` (règles, contraintes, composition, charte,
liens signés) → dépôts `CatalogueRepository` et `WebshopCatalogueRepository` (seuls à faire du SQL).

**Les deux assistants (15 novembre 2026, `OpenAPI v1.5`).** Client : « les deux, garde les 3 gabarits, code-le »
(maquettes A1-A4 et B1-B4), puis « côté franchisé c'est un assistant : choix du catalogue, ensuite les gammes, la
présentation, validation et exportation PDF ».

- *Charte : brouillon et versions publiées* (choix appliqué, le client n'avait pas tranché). L'assistant des pages de la
  marque édite un BROUILLON (`PUT …/catalogue-charter`, enregistré tout seul) ; « Publier pour tous les catalogues »
  (`POST …/catalogue-charter/publications` → `201 {version, publishedAt, note, catalogues: {affected, printed}}`) en
  fait une version, rangée dans `mar_catalogue_charter_version` (contenu en texte, relu dans un ordre de clés fixe).
  Le document d'un catalogue lit la dernière version publiée (`charter.version`) ; « Marquer imprimé » fige la version
  du moment (`mar_catalogue.charter_version`, ou `mar_catalogue_shop.charter_version` quand une boutique imprime un
  catalogue de la marque) : un catalogue imprimé garde ses pages de la marque ; repassé « prêt », il reprend la
  dernière. `fromVersion` : revenir à une version (republiée comme nouvelle version, et reprise dans le brouillon) ;
  inconnue → 404. `GET …/publications` (paginé, `current`), `GET …/catalogue-charter/checks` (« Avant de publier » :
  `fr`, `nl`, `qr`, `fit`, `shops` ; les boutiques et ce qui manque à leur dernière page ; les catalogues concernés).
  Migration 050 : la charte d'avant devient la version 1, les catalogues déjà imprimés lui sont rattachés.
  **Changement de comportement** : un `PUT …/catalogue-charter` seul ne touche plus les catalogues (l'écran l'a
  remplacé par l'assistant ; le dashboard ne l'appelle pas).
- *Gabarits* : couverture `template` A · B · C, `visual` (`illustration | media | none` ; null = comme avant),
  `illustration` (dessin de saison, liste fermée) ; page 2 / avant-dernière `template` A · B · C (null = B avec image,
  A sinon) ; dernière page `template` A · B. Autre valeur → 422, champ nommé.
- *Boutique* (jeton de service, boutique du chemin ; les dépôts appliquent le périmètre) : `GET …/catalogues/{id}/checks`
  (points calculés à partir du document : pages vides, produits sans photo, disponibilité en pied de page, dates de
  promotion, prix — manquants ou différents au comptoir —, pages de la marque, QR, adresse, NL ; chacun `{code, level
  alerte|question|ok, title, text, page, actions, seen}`, et les pages marquées), `PUT …/checks/{code}` `{seen}`
  (idempotent, retenu dans `mar_catalogue_shop.checks_seen`), `POST …/prints` `{quantity}`, `GET|POST …/public-links`
  (jeton `{id}-{aléa}-{HMAC}` signé par `MAR_SESSION_SECRET`, rangé dans `mar_catalogue_link`, révoqué par le POST
  suivant ; page publique `GET /api/v1/public/marketing/catalogue-links/{token}?lang=` → la dernière version).
  Catalogues de la marque préparés pour la boutique (elle est dans ses boutiques des versions ; prêts ou imprimés) :
  `GET …/brand-catalogues[/{id}[/document]]`, `PUT …/{id}/reception {status: pris}` (409 s'il est adapté),
  `POST …/{id}/adaptations` (copie propriétaire boutique, ses produits seulement, `meta.removedProducts` ; 201 puis 200
  la même), `POST …/{id}/print-links` (jeton à 4 champs : la boutique de la version) et les routes checks / prints /
  public-links. Une autre boutique : 404.
- *Page publique* (`catalogue/index.html`) : `?t=` + `&mode=printer` (PDF imprimeur) · `&mode=livret` (livret A4, 2 pages
  A5 par face, ordre de pliage) · `&mode=proof` ; `&affiche=A4|A3&l=…` (affiche du magasin, QR du catalogue en ligne) ;
  `?l=` : le catalogue en ligne à feuilleter (FR | NL).
- Écart résiduel noté : réponses `Generic` dans l'OpenAPI (forme de `data` décrite ici) ; le « PDF léger » est le PDF
  sans traits de coupe du navigateur (les images ne sont pas recompressées).

Couches ajoutées : `CatalogueShopService` (vérifications, réception, adaptation, impression, liens) → dépôt
`CatalogueShopRepository` (versions de la charte, `mar_catalogue_shop`, `mar_catalogue_link`).

### 14.x Le bon de commande des catalogues imprimés (25 novembre 2026, OpenAPI v1.20)

Client : « A – E1 – conditions par magasin – contenu exact de ce qu'il y a dans le catalogue (bien reprendre les dates
« du … au … » s'il y a des conditions dans les promotions) », puis « cadre vide à remplir, délai boutique sous chaque
catégorie ». Une feuille A4 (une seconde si le contenu dépasse, en-tête répété, jamais une ligne coupée), FR, NL ou FR + NL.

| Méthode | Chemin | Rôle |
|---|---|---|
| GET | `/api/v1/marketing/catalogues/{id}/order-form?lang=&shopId=` | le bon d'une version (marque ; conditions de la boutique en lecture) |
| GET | `/api/v1/marketing/catalogue-order-conditions?page=&perPage=` | conditions réglées par les boutiques (lecture seule, paginée) |
| GET / PUT | `…/shops/{shopId}/order-conditions` | ses conditions (jeton de service) : `minDelay {value, unit}`, `depositPct`, `holidayDeadlines [{for, until}]`, `pickup`, `delivery {enabled, radiusKm, feeCents}`, `note {fr, nl}`, v1.26 `pickupSlots [{date, from, to}]`, `contact {phone, email}`, `webshopUrl` (le QR) ; 422 champ nommé, rien n'est écrit |
| GET / PUT | `…/shops/{shopId}/order-form` | v1.26 — le bon de la boutique, hors de tout catalogue : `{title, langs, products, descriptions}` (v1.32 : `descriptions`, avec ou sans la description ; produits de SON webshop, 300 au plus ; un autre : 422 `products[i]`) |
| GET | `…/shops/{shopId}/order-form/document?lang=` | v1.26 — le bon composé (aperçu ; v1.28 : lu dans TF Buddy à l'instant, sans cache) : ses prix, ses promotions, son logo, son QR, ses conditions ; sans numéros de pages ; `ORDER_FORM_NO_QR`, `ORDER_FORM_NO_PRODUCT` |
| POST | `…/shops/{shopId}/order-form/print-links` `{lang}` | v1.26 — lien signé 48 h vers `catalogue/?t=…&bon=` ; la page publique relit TF Buddy |
| POST | `…/shops/{shopId}/order-form/previews?lang=` `{title, langs, products, descriptions?, conditions?}` | v1.27 — l'aperçu du brouillon, rien n'est écrit (v1.28 : lu dans TF Buddy à chaque appel, sans cache — il était composé sur les lectures gardées) ; la page d'impression `&ecoute=1` le reçoit par `postMessage` |
| GET | `…/shops/{shopId}/catalogues/{id}/order-form?lang=` · `…/brand-catalogues/{id}/order-form?lang=` | le bon de sa version ; une autre boutique : 404 |
| GET | `/api/v1/public/marketing/catalogue-prints/{token}/order-form?lang=` | le bon d'un lien d'impression (page `catalogue/?t=…&bon=fr,nl[&mode=printer][&desc=0]`) |
| GET | `/api/v1/public/marketing/catalogue-prints/{token}/images?u=` | v1.36 (17/12/2026, « Toutes les pages, une par une », maquette consultant_BO `panel/docs/maquettes/catalogue-export-pages`) : une photo du catalogue d'un lien d'impression valable, relayée pour que le navigateur puisse la dessiner dans les images JPG des pages (TF Buddy n'envoie pas d'en-têtes CORS). Seules les adresses https de TF Buddy et de son stockage (`tfbuddy.com`, `r2.dev`, `r2.cloudflarestorage.com`) et celles de ce serveur (l'hôte de la demande ou celui de `MAR_PUBLIC_BASE_URL`) ; trois renvois au plus, chacun contrôlé ; une image (pas de SVG), 15 Mo au plus ; `Cache-Control: private, max-age=3600`. Lien inconnu ou expiré `404`, adresse refusée `422`, pas une image `502`. Écart résiduel : un corps binaire, pas d'enveloppe (comme les PDF) |
| POST | `/api/v1/marketing/catalogues/{id}/print-links` `{lang, shopId?}` | v1.36 (17/12/2026) — le lien signé 48 h d'une version, depuis l'assistant Imprimés (administrateur de la marque) : `shopId` (identifiant ERP) seulement pour un catalogue de la marque, la version d'une boutique ; `201 {url, token, expiresAt}`, `422` champ nommé, `404`, `503` sans `MAR_SESSION_SECRET`. La page s'ouvre en `&mode=pages` (PDF, une page par feuille, numérotées) ou `&mode=jpg` (un ZIP, `page-01.jpg` …, 300 dpi) |

**Avec ou sans la description** (v1.32, 04/12/2026, Sam : « dans la génération du bon de commande (ils ont l'option toggle) avec ou sans informations » ; maquette consultant_BO `panel/docs/maquettes/bon-description-option`, validée) : le bon de la boutique garde `descriptions` (booléen, par défaut true ; migration 060) — `GET`/`PUT …/order-form` et `POST …/order-form/previews` le prennent, false compose le bon avec `items[].description` à null (aperçu, document, page d'impression). Le bon d'un catalogue : un choix d'impression, pas gardé — l'interrupteur du menu « Bon de commande » et `&desc=0` de la page `catalogue/?t=…&bon=…`, côté écran. Écart résiduel : aucun nouveau (champ ajouté, rien ne change de forme).

**La description des fiches du webshop** (v1.30, 04/12/2026, Sam : « réadapter le fichier catalogue avec les nouvelles infos, et les bons de commande, sur les champs information_1 et information_2 ») : lue dans TF Buddy avec le produit (`information_1` = français, `information_2` = néerlandais, en texte simple ; vide : null), rendue par `catalogue-products` (`description`, `descriptionNl` — remplacés en v1.31 par `description {fr, nl}`, et les ingrédients de la langue à défaut), au document (`description` dans la langue de la version, imprimée sous le nom dans les vignettes et en pleine page, pas dans la liste ; alerte `PRODUCT_NO_DESCRIPTION` quand une partie seulement des produits en a une) et au bon (`items[].description`, en petit sous le nom). Jamais le français dans un imprimé néerlandais.

**Le bon de commande en lecture directe** (v1.28, 03/12/2026, Sam : « bon de commande : lecture directe dans les API, sans cache ») : toutes les routes du bon ci-dessus (le bon d'une version, de la marque ou de la boutique, le bon de la boutique, son aperçu, son enregistrement, la page publique) lisent TF Buddy à chaque appel (`CatalogueService::direct`). La lecture gardée (`mar_catalogue_cache`) n'y sert plus ni de réponse ni de repli, pas plus que le catalogue du Marketing repris de l'ERP : TF Buddy muet, le bon le dit (`WEBSHOP_UNREADABLE`, `PROMOTIONS_UNREADABLE`). La lecture faite est rangée quand même : Mon catalogue et les écrans du Marketing gardent leur lecture de 15 / 30 min.

Composition (`CatalogueOrderFormService`) : À PARTIR du document du catalogue (`CatalogueService::document`), rien de
ressaisi. Catégories = pages produits au même titre, dans l'ordre (« gamme — catégorie », n° de pages) ; produits une
fois chacun, prix de la version, remise programmée barrée et sa période ; offres (vignettes) avec leur contenu et leur
période ; pied = disponibilité du catalogue et délai le plus long (catalogue : délai de préparation TFBuddy des
produits ; boutique : son délai minimum). Conditions : table `mar_catalogue_order_conditions` (migration 057, une ligne
par boutique ; pas de ligne / version générale = cadre vide à remplir). Le bon n'est jamais bloqué.

Écarts résiduels : le PDF est celui du navigateur (comme le catalogue) ; `PUT` sans `ETag`.

### 14.y La construction « gamme par gamme » (27 novembre 2026, OpenAPI v1.23)

Client (maquettes M1 · M2 · M3 validées) : le catalogue se range en BLOCS de gamme — pages 1-2 de la marque, les produits
hors gamme (sans présentation), puis pour chaque gamme sa page de présentation sur une page de GAUCHE (paire) et ses
catégories en face ; une page libre s'intercale quand le compte ne tombe pas juste ; total pair, 8 à 16.

| Méthode | Chemin | Rôle |
|---|---|---|
| GET | `/api/v1/marketing/catalogue-gammes` | les gammes du webshop : `color` (réglée, sinon celle de la palette des gammes, `colorSet` faux), `presentation` (le modèle, null sinon). Toutes en une page, pagination rendue pour la forme |
| PUT | `/api/v1/marketing/catalogue-gammes/{id}` | `{color?, presentation?}` : couleur de la palette (`GammeColor`) ou null ; modèle de présentation (images du réseau) ou null. 404 gamme inconnue, 422 nommé (rien n'est écrit) |
| PUT | `/api/v1/marketing/catalogues/{id}` | en plus : `gammeBlocks` (liste ordonnée de gammes, null = pages libres), `gammesOk` (gammes validées dans l'assistant), `presentations` (`{gamme: Presentation | null}`), `gammesSansPresentation` (16/12/2026 : les gammes dont la présentation est retirée, parmi les blocs ; elles gardent leurs pages). Trop de pages : 422 `CATALOGUE_PAGES_OVERFLOW`, un détail par bloc |
| POST | `/api/v1/marketing/catalogues/{id}/previews` · `/api/v1/integration/marketing/shops/{shopId}/catalogues/{id}/previews` | v1.35 (16/12/2026, maquette consultant_BO `panel/docs/maquettes/catalogue-pages-libres`) : le corps d'un PUT, le catalogue tel qu'il serait (pages libres de parité comprises, nombre de pages calculé), rien n'est écrit ; mêmes refus (422, 404). Écart résiduel : un verbe implicite (`previews`, comme `…/order-form/previews`) |

Règles (`CatalogueService`) : `organise` (rangement par blocs, pages libres intercalées, croissance par 2, refus
au-delà de 16), `autoBlocks` (pages refaites depuis les produits, en gardant la mise en page de chaque (gamme,
catégorie) ; « Répartir automatiquement » = grilles, puis listes), `fillBlocks` (une page (gamme, catégorie) ne prend que
les produits de la gamme ; un produit de deux gammes paraît dans chacune ; « Notre sélection » en dernier). Un catalogue
sans `gammeBlocks` (tous ceux d'avant) garde exactement ses pages et la règle `fill` d'avant.

Couleur et modèle : table `mar_catalogue_gamme` (migration 058 ; `gamme_id` = la gamme du webshop, sans clé étrangère ;
`presentation` en texte JSON relu dans un ordre de clés fixe). Le modèle est COPIÉ dans le catalogue quand la gamme y
arrive (`settings.presentations`) : un catalogue imprimé ne change pas quand le modèle change. Au document, une page de
présentation porte `design` (null : celle d'avant, gabarits A · B · C — le dashboard franchisé, qui compose lui-même
l'aperçu, imprime donc l'ancienne présentation tant qu'il ne lit pas `design`).

Écarts résiduels : `GET …/catalogue-gammes` non paginée réellement (une dizaine de lignes) ; `PUT` sans `ETag`.

**Place des images et illustration de la gamme (28 novembre 2026, OpenAPI v1.24).** Client : « une full page
illustration avec haut et bas, gauche, droite, en utilisant l'illustration ou des pictures de la médiathèque ».
`Presentation` (catalogue et modèle de gamme) gagne, après ses clés d'avant : `position` (`haut` · `bas` · `gauche` ·
`droite` · `pleine`, défaut `haut`), `textPlace` (`haut` · `centre` · `bas`, défaut `bas`), `ink` (`gamme` · `encre`) ;
chaque photo `source` (`media` · `illustration`, `mediaId` null pour l'illustration) ; `background.kind` gagne
`illustration`. Liste blanche, 422 nommé ; relus dans l'ordre fixe (`presNormalize`). Au document, `design` gagne
`position`, `textPlace`, `ink` (#RRGGBB), `drawing`/`drawingUrl`, `photos[i].kind`, `background.kind` ; avertissement
`PRESENTATION_NO_DRAWING`. Un design d'avant garde son rendu (`layout: pleine` d'avant compris). Le dashboard franchisé
(`consultant_BO`, `panel/public/dashboard/catalogue.js`) dessine les mêmes places et l'illustration.

### 14.z La carte de visite d'une boutique (10 décembre 2026, OpenAPI v1.33, choix v1.34)

Sam : « rajouter le générateur de cartes de visite dans le dashboard franchisé » (maquette consultant_BO
`panel/docs/maquettes/cartes-de-visite`, validée : « Oui code A », le logo choisi par le magasin). Le dashboard dessine
et imprime la carte lui-même ; il lit ici ce que les cartes du réseau (Imprimés › Cartes de visite) lisent pour la boutique.

| Méthode | Chemin | Rôle |
|---|---|---|
| GET | `…/shops/{shopId}/business-card` | `{shop, colors}` : ses coordonnées (`CatalogueService::BUSINESS_CARD_FIELDS`, ni photo, ni lien entreprise, ni numéro interne), son logo, son QR (webshop) et son lien Maps ; les couleurs de la charte PUBLIÉE. Un paramètre : 422 |
| PUT | `…/shops/{shopId}/business-card` `{logoMediaId}` | son logo, seul champ écrit d'ici (une image de `…/catalogue-media`, ou null) — le même que la Dernière page, ses catalogues le prennent ; idempotent ; un autre champ, l'image d'une autre boutique ou archivée : 422, rien n'est écrit |

Jeton de service (`X-Service-Token`), boutique du chemin (identifiant de caisse ERP) : inconnue, 404. Tests :
`api/tests/smoke.php` (« carte de visite (boutique) »). Écart résiduel : ceux des routes d'intégration voisines (préfixe,
enveloppe déjà conforme) ; aucun nouveau.

**v1.34, les choix de la carte** (10/12/2026, Sam : « choix des couleurs et type de typo, une illustration de la
médiathèque », « un toggle sur les lignes non obligatoires », puis « Coder la maquette 2 ») : gardés pour la boutique
(migration 063, `mar_catalogue_shop_contact.card_options`, un JSON). Le GET rend aussi `options` (couleur de la charte
`primary|accent|ink`, police `vank|gotham|playwrite`, illustration et sa place `recto|verso`, lignes `name, phone, phone2,
email, hours, web` ; jamais réglée : `BUSINESS_CARD_OPTIONS`) et `illustration` (`{id, name, url}`, null si l'image a été
archivée depuis). Le PUT prend `{logoMediaId?, options?}` ; un choix absent garde sa valeur ; une valeur hors liste, une
ligne inconnue (le nom et l'adresse s'impriment toujours), une illustration d'une autre boutique ou pas une image : 422,
champ nommé (`options.color`…), rien n'est écrit, logo compris. Écart résiduel : aucun nouveau.

## 15. Le référentiel des agences en écriture (21 novembre 2026)

Le cockpit (dépôt `consultant_BO`, `marketing/src/mkt_agences.php`) écrivait `mar_agency` en SQL : son écran
« Agences » (créer, modifier, retirer), la reprise de l'agence de son ancien réglage unique, et les quatre colonnes
qu'il ajoutait lui-même (`email`, `site`, `logo_uri`, `is_default`, reprises par la migration 045). Il passe par ces
routes, avec son jeton de service. Contrat : `docs/openapi/agencies.yaml`.

- `POST …/agencies` `{name, email?, site?, logoUri?, isDefault?}` → `201` et l'agence ;
  `PATCH …/agencies/{id}` → les champs envoyés, et eux seuls ; `DELETE …/agencies/{id}` → `204`, puis `404`.
- Une seule agence par défaut (celle qui signe la note d'une campagne dont aucun canal ne désigne d'agence) : en
  désigner une retire ce rôle aux autres, dans la même transaction.
- Refus en `422 VALIDATION_FAILED`, champ nommé : nom absent, vide ou de plus de 160 caractères ; adresse qui n'en est
  pas une ; logo qui n'est pas une image embarquée (`data:image/…;base64,`) ou dépasse 700 000 caractères ;
  `isDefault` qui n'est pas un booléen ; champ inconnu. Réseau seul (`403 PERM_ROLE_REQUIRED`).
- Retrait refusé (`409 RESOURCE_STATE_INVALID`, `details` : `channels`, `interventions`) tant qu'un canal de
  campagne ou une intervention enregistrée la désigne. Le cockpit refusait déjà pour les canaux ; les interventions
  (`mar_agency_campaign`, en cascade) seraient parties avec elle sans rien dire.
- La lecture reste `GET …/agencies` (forme d'avant), qui porte aussi `email`, `site`, `logo_uri`, `is_default` et
  `channel_campaigns` : le nombre de campagnes dont un canal désigne l'agence, ce que le cockpit comptait.

Écarts au standard, notés ici : préfixe sans segment `{app}` (comme tout le module, §3.2) ; retrait physique (la
table n'a pas d'état « retirée », et le cockpit retirait de même) ; ni `ETag` / `If-Match` (un seul écran écrit ce
référentiel) ni en-tête `Location` au `201`.

## 16. Trooper, le community manager, dans « Créer un post » de l'espace boutique (4 décembre 2026)

Module Social (`api/social/src/trooper.php`), sous `{social}/api/v1/social`. « Créer un post » s'ouvre sur Trooper :
ses propositions de la semaine, tous les visuels (ses modèles, le visuel des posts du réseau, les 7 gabarits du
carrousel bilan, les collages, les styles et les montages du Studio), le carrousel (2 à 10 diapositives dans un post),
l'affiche A4 en PDF (dessinée dans le navigateur), un texte différent par date d'une série, et les liens Instagram ou
Facebook que la boutique lui partage. Le post part par la route existante `POST /franchise/posts`, avec le modèle du
réseau `fp-trooper` (posé une fois, réglage `franchise_trooper` ; le franchiseur ferme Trooper en fermant ce modèle) :
toutes les règles de l'espace s'appliquent, la promotion est relue dans TF Buddy, aucun lien libre. L'écran a trois
entrées (décision du 04/12/2026, « les deux ») : « Trooper » (l'agent, le community manager de Troop, `AssistantCM` :
combien de posts, quels jours, un post par jour choisi), « Ses propositions » (cet écran) et « Moi-même » (le
pas-à-pas). « Créer un post » commence toujours par l'agent Trooper (Sam, 04/12/2026 : « créer un post doit toujours
commencer par un agent Trooper » ; maquette `docs/maquettes/trooper-agent-d-abord/`) : le « + » d'un jour du calendrier
coche ce jour chez l'agent, un modèle ou une promotion lui écrit l'idée, et « Moi-même » garde la saisie demandée. Le modèle
`fp-trooper` n'est ni proposé par la planification ni listé à Troop (`GET /integration/modeles`) : il n'a pas de
visuel que le serveur dessine.

| Route | Rôle |
|---|---|
| `GET /franchise/trooper` | les propositions de la semaine (8 au plus, dont 3 promotions au plus, celles qui finissent le plus tôt ; une place qu'aucune autre idée ne prend revient aux promotions suivantes ; une promotion qui finit dans 10 jours monte comme une gamme qui finit : 05/12/2026) et ce qu'il a lu : gammes de saison de la boutique (périodes de TF Buddy en vente ou dans 14 jours, la gamme de toute l'année écartée), promotions du réseau valables chez elle (une seule des promotions identiques — même nom, offre, dates, boutiques et produits ; une promotion sans offre lisible, rien que son nom, écartée et comptée : 05/12/2026), opérations du réseau, caisse du dernier mois complet (sans les portions), calendrier ; gardées 6 h par boutique (`relire=1` : recalculées) |
| `POST /franchise/trooper/textes` | `{id, produits?, phrase?, n?, dates?, gabarit?}` → trois textes par langue de la Page, les textes posés sur le visuel, et pour une série un post différent par date : `serie` (son texte), `serieVisuel` (les textes de son visuel), `serieProduits` (ses produits, celui qu'il met en avant d'abord, à tour de rôle) ; `gabarit` : `annonce-4x5`, `produit-4x5`, `reseau`, `studio`, `collage`, `carrousel` ou `bilan:{couverture, photo-titre, duo-produit, question-chiffre, classement, grand-chiffre, merci}` (un autre nom n'est pas transmis) ; l'IA ne fait qu'écrire (les faits viennent du serveur) ; sans IA, des textes simples (`ia: false`, `motif`) |
| `POST /franchise/trooper/lien` | `{url, note?}` : un lien Facebook lu (un lien Instagram : 422 depuis le 17/12/2026, le magasin n'a plus Instagram) (oEmbed de Meta au jeton de l'application, sinon balises og: de la page, trois redirections au plus, sur ces hôtes seuls), analysé, et une proposition « à sa manière » gardée 7 jours ; jamais son texte ni sa photo. Hors Instagram et Facebook : 422 ; illisible sans `note` : 502 |
| `GET /franchise/trooper/pub?jours=` | les budgets pub que Trooper propose pour un post (04/12/2026) : `{options: [{n, nom, montant, jours, rayon, portee}], conseil, ouvert, raison, budget: {mois, montant, depense, pct, epuise}}` ; `n` 1 = « Sans pub » ; montants **montrés** en euros (le réel n'est jamais rendu) ; `portee` : l'estimation de Meta (`delivery_estimate`, objectif REACH, gardée 6 h par boutique et rayon), `null` sans pub ou espace fermé ; `jours` : 1 à 14, 7 par défaut ; `ouvert: false` avec sa `raison` dans un espace ouvert sans l'ERP (lien libre), sans Meta, sans compte publicitaire du réseau, sans taux de la BCE |
| `GET /integration/liens?url=` | le même lien lu et analysé, pour Troop (`lire_lien_social` du community manager) : jeton de service `X-Service-Token`, ou jeton de Trooper `X-Trooper-Jeton` ; sans : 401 |

`POST /franchise/posts` (route existante) accepte, avec le modèle `fp-trooper` seulement : `texte`, `texteNl` (chaque
langue de la Page exigée, 700 caractères au plus, sans lien, compte ni hashtag), `textes` (un couple par date d'une
série, autant que de dates, chacun avec son `titre` facultatif au calendrier), `visuels` et `visuelsStory` (un
visuel, et sa story en post et story, par date de la série : autant que de dates), `produitsSerie` (le produit mis en
avant à chaque date, `''` pour aucun ; produits du catalogue de la boutique ; une promotion garde le sien, le lien du
produit suit), `carrousel` (de 2 à 10 images, data: JPEG, PNG ou WebP de 6 Mo au plus : un seul post, en `format`
`post`, qui part en carrousel Instagram et en album Facebook ; le même à chaque date d'une série, donc sans `visuels`),
`titre`, `postType` (`Produit` | `Événement local`), `trooper` `{proposition, type,
gabarit}` (gardé au post), et un `product` facultatif. Champs en plus : aucun client ne casse (§20).

**Le budget pub de Trooper** (04/12/2026, décision de Sam : « A, montants calculés par Trooper », plafond affiché
500 € par mois et par boutique, réel 100 €, pub et jetons de Trooper compris). `POST /franchise/posts` accepte aussi
`pub` `{n, montant, jours}` (avec `fp-trooper` seulement ; `n` ≤ 1 ou absent : sans pub). Refus : 422 (pas avec
Trooper, une série, sans Facebook, une story seule), 403 (espace fermé à la pub, sa raison), 409 (le montant a changé
depuis l'écran, ou l'option n'est plus proposée : l'écran relit les budgets), 402 (budget du mois épuisé, rendu par
Troop). Le montant est engagé chez Troop (`pub_engager`, de serveur à serveur) avant l'enregistrement du post, et
gardé dans `mar_sa_pub_post` (statut `engagee`). Le cron (`bin/cron.php`, `socPubPostsSuivre`) lance la pub quand le
post est publié : une campagne Notoriété (REACH) sur le compte publicitaire du réseau, sur la publication Facebook
(`object_story_id`), budget total = réel × taux de la BCE dans la devise du compte, rayon autour de la boutique,
Facebook seul, sans ciblage de langue ; elle rend le budget (`pub_liberer`) si le post est annulé, refusé, en échec,
pas parti deux jours après son heure, ou si Meta refuse la pub. Les posts de la boutique (`GET /franchise/etat`, la
réponse de `POST /franchise/posts`) portent `pub` `{nom, montant, jours, rayon, statut, libelle, motif}`. Les textes de Trooper déclarent leurs jetons à
Troop (`conso`) ; budget épuisé : textes simples jusqu'au 1er. Recette : section « la pub des posts de Trooper » de
`api/social/bin/tests.php` (Troop, Meta et la BCE simulés).

Écarts au standard, comme le reste du module Social : chemin sans segment `{app}`, pas d'enveloppe `{success, data,
meta}`, erreurs sans code machine, `camelCase` et `snake_case` mêlés comme dans `/franchise/*` ; l'autorisation est la
session de l'espace (cookie signé) ou le jeton de service, pas un JWT. Recette : section « Trooper » de
`api/social/bin/tests.php` (31 contrôles).

## 17. Le community manager du dashboard magasin : des posts en nombre, programmés sur place (9 décembre 2026)

Module Social (`api/social/src/agentboutique.php`), sous `{social}/api/v1/social`. OpenAPI :
`docs/openapi/social-agent-boutique.yaml`. Dans l'Assistant IA du dashboard magasin (dépôt `consultant_BO`,
`panel/src/assistant_posts.php`), le community manager propose un post par jour choisi et, au clic du franchisé, les
programme tous (Sam, 09/12/2026 : « l'agent doit être capable de créer des posts en nombre, de les poster », « bloqué
sur le shop en question et les directives de la marque »). Le cockpit ne lit ni n'écrit `mar_` : il appelle ces trois
routes, de serveur à serveur, avec le jeton de service (`X-Service-Token` = `erp_jeton_service`) ; sans lui : 401.

| Route | Rôle |
|---|---|
| `GET /integration/franchise/calendrier?shop=` | le calendrier des trois semaines de la boutique (`calendrier` de « Créer un post » : jours ouverts ou la raison, posts prévus, places par semaine), `postsMax` (9), `semaine` `{quota, programmes}`, `regles` (les règles de l'espace, lues : quota, heures, délai, horizon, jours, bornes de remise et de promotion, validation) et `modeles` (ceux que le réseau ouvre, sans `fp-trooper` ni les modèles à photo déposée). Rien n'est écrit |
| `POST /integration/franchise/propositions` | `{shop, genre: proposer, jours, idee?}` ou `{shop, genre: autre, propositions, jour}` → `{propositions, phrase, semaines}` : celles du community manager de Troop (`sfCmProposer`), relues (`sfCmNormaliser`), chacune avec `canaux` `{fb, ig}`, le `texte` du modèle rempli et `image`, l'aperçu dessiné par le serveur (4:5 au dessin de Trooper depuis le 10/12/2026, JPEG `data:` de 540 × 675 px ; `null` si elle porte une erreur). Rien n'est créé. Budget IA de la boutique épuisé chez Troop : 402 |
| `POST /integration/franchise/posts` | `{shop, propositions}` (1 à 9, un jour chacune) → `{resultats: [{jour, ok, deja, id, statut, heure, titre, erreur}], programmes, semaines}`. Chaque proposition est relue, le texte est celui du modèle, le visuel est dessiné par le serveur (1080 × 1350, `src/visuel_affiche.php`), et le post part par `sfPostCreer` : toutes les règles de l'espace (délai, heures, jours, quota de la semaine, validation). Auteur au journal : « Franchisé (Assistant IA) · {boutique} » |
| `POST /integration/franchise/affiches` | (10/12/2026, « En faire un post ») `{shop, cle: affiche:<n°>, jour, visuel, texte {fr, nl}, titre}` → `{ok, deja, id, statut, jour, heure, titre, canaux, semaine}`. Le post d'une affiche de Troop, déclinée en 1080 × 1350 chez Troop (le visuel est contrôlé ici : PNG ou JPEG, 1080 × 1350) ; le texte est celui que le franchisé a choisi parmi ceux de Troop. Il part par « Avec Trooper » (`fp-trooper`) et `sfPostCreer` : toutes les règles de l'espace, le lien du webshop. « Avec Trooper » fermé : 403 ; le calendrier le dit (`affiches` `{ouvert, langues, canaux, heure}`). Rejouée, même clé : `deja: true` |
| `POST /integration/franchise/annonces` | (16/12/2026, le message du magasin écrit par Trooper dans le cadre) `{shop, etape: cadre|apercu|programmer, …}`. `cadre` : promotions du réseau valables (TF Buddy), produits au prix de la boutique, campagnes, fiche, langues — ce que Trooper peut dire. `apercu` : le visuel 4:5 d'un produit et de sa promotion, dessiné ici. `programmer` `{cle: annonce:<n°>, jour, produit, promotion, titre, texte {fr, nl}, charte {statut, version}}` : 409 sans charte `conforme` (Brand Guard, au cockpit) ; textes relus (ni lien, ni @, ni # ; un montant € ou % hors de la promotion et du prix : 422) ; visuel redessiné ici ; `fp-trooper` par `sfPostCreer`. Rejouée, même clé : `deja: true` |
| `GET /integration/franchise/produits?shop=` | (10/12/2026, « Code A as drawn », les posts prêts) les produits que les posts prêts peuvent mettre en avant : la gamme en cours (`socTrGammes`) et les campagnes du réseau (`socTrOperations`), six par source, `lus` (chaque source lue ou pas), les quatre `fonds`, les `mises` en page (six ; « La gamme » si le réseau ouvre `fp-gamme`), `variationsMax` (3), `pretsMax` (12) ; chaque produit porte ses `promotions` du réseau (11/12/2026 : celles du produit ou de sa catégorie, valables dans la boutique, pas finies ; lues dans TF Buddy par le cache des promotions, sans doublon ni promotion muette ; `lus` dit « Promotions du réseau »). Rien n'est écrit |
| `POST /integration/franchise/prets` | `{shop, produits, variations 1..3, mises, exclure}` → `{prets, reste, jourApercu}` : sans IA, les modèles à produit du réseau × les fonds × les mises en page cochées (toutes par défaut), en diagonale, sans les clés exclues (`modele|produit|fond|mise`), 12 au plus, plus un post « La gamme » (`fp-gamme`, deux ou trois produits d'une même source, clé `fp-gamme|p1+p2|fond|gamme`) ; sans jour (relus au jour posé). Un produit hors de la gamme en cours et des campagnes : 422. **Avec ou sans prix, les promotions** (11/12/2026, maquette `panel/docs/maquettes/posts-prix-promos`) : `sansPrix` écarte la mise « Le prix » et retire le prix du visuel et du texte ; `promos` ajoute un post par produit qui a une promotion, au modèle à promotion (`fp-offre`), au premier jour ouvert où elle vaut (`jourApercu` du post, clé `…|p{id}`) ; `promotionsLues` |
| `POST /integration/franchise/apercus` | `{shop, proposition}` → `{proposition}` : relue et redessinée (un fond, un jour, un réglage du tiroir) ; même contrôle du produit (422). Une proposition peut porter `sansPrix` et `promotion` (le numéro seul : le serveur relit la promotion, ses dates, sa mention ; finie, pas commencée au jour du post ou d'un autre produit : l'erreur est sur la proposition ; un modèle à remise ou à prix passe au modèle à promotion). La programmation (`posts`) fait la même relecture et pose l'offre de la promotion sur le post (`sfOffres`) |
| `GET /integration/franchise/pub-options?shop=` | les options d'un dark post (`socPpOptions` de « Avec Trooper », sans « sans pub ») et le budget du mois de la boutique ; fermé : `ouvert: false` et la raison |
| `GET /integration/franchise/illustrations?shop=&produit=` | (12/12/2026, maquette `panel/docs/maquettes/posts-tout-du-produit`) les illustrations d'un produit permis aux posts : `{produit, illustrations: [{cle, genre, nom, url, detoure}], auto, mediathequeLue}` — la photo du webshop (https), six images au plus de la Médiathèque de TF Buddy que la boutique peut prendre (la sienne d'abord ; lien signé 15 min), le dessin du catalogue (vignette PNG) ; `auto` : celle que les posts prennent sans choix. Hors du catalogue : 404 ; hors de la gamme, des campagnes et du webshop : 422. Une proposition (`prets` par produit, `apercus`, `posts`) peut porter `illus` (`webshop`, `dessin`, `mtk:<n°>`) : relue au dessin (`sfAbIllusPhoto`), sinon le choix d'office ; jamais une adresse |

**Plus de promotion inventée, les menus de TF Buddy** (11/12/2026, maquette consultant_BO `panel/docs/maquettes/posts-promos-tfb`,
Sam : « ne pas inventer de promotions », « seulement celles dispo dans TFB », « tu peux rajouter les menus si un des
déclencheurs est dans le produit sélectionné », puis « Coder et mettre en ligne ») : sans changer de chemin, et un appel
d'avant est accepté.

- `…/prets` ne tire plus que les modèles sans promotion propre (`promo.kind` « aucune », à produit, hors « La gamme ») :
  ni « Promotion en % » ni « Offre spéciale » ; ils ne servent qu'à porter une promotion de TF Buddy. `menus` (par défaut
  comme `promos`) ajoute un post par produit qui déclenche un menu de TF Buddy (le premier, clé `…|m{id}`) ; `menusLus`.
- `…/produits` : chaque produit porte ses `menus` `[{id, nom, court, detail}]` (`sfAbMenus`, par `socNavOffres` : la route
  publique `/webshop/shops/{ref}/products/{pid}/menus`, seulement si le produit a `has_menu_options`) ; `lus` dit « Menus TF Buddy ».
- `…/apercus`, `…/posts`, `…/propositions` : une proposition peut porter `menu` (le numéro seul). Le serveur relit le
  menu (prix, formule) ; plus ouvert : l'erreur est sur la proposition. Un modèle à promotion propre passe au modèle sans
  promotion ; remise, offre et prix promotionnel sont retirés. Sans promotion ni menu, une remise ou une offre (Troop, un
  ancien onglet) est retirée et le modèle repasse au modèle sans promotion (`sfCmModeleSansDe`). Programmé, le menu est
  l'offre du post (`genre: formule`, son `id`), son libellé est ajouté au texte (sans prix : `libelleSansPrix`).
- Le brief : `promo` ∈ `non | reseau | promotion | menu` et `promoId` (obligatoire pour `promotion` et `menu`, relu dans
  TF Buddy pour les produits du brief : 503 illisible, 422 « pas (ou plus) dans TF Buddy ») ; `remise` et `offre` d'un
  ancien appel deviennent `reseau` (la promotion ou le menu de TF Buddy qui vaut le jour de chaque post). Le modèle de brief
  « La promo de la semaine » devient « Les promos du réseau » (`promo: reseau`).
- Les jours d'un menu (`product-menu-availability`) ne se lisent pas publiquement : ils ne sont pas vérifiés ; le prix est
  relu à chaque aperçu et à la programmation.
- Le visuel (`socVaDonnees`) : le nom du menu en accroche, son prix en pastille et en grand, ses étapes dessous ;
  L'étiquette arrête le nom avant le prix.

**Le brief des posts et quatre mises en page de plus** (10/12/2026, maquettes consultant_BO `panel/docs/maquettes/assistant-cm-brief`
et `posts-modeles`, Sam : « Code avec les recos », « Six modèles en 4:5 » ; fusionné le 11/12/2026 avec les six mises en
page déjà en ligne, Sam : « fusionne avec ce qui est en place », « comme maquette supplémentaire ») : sans changer de chemin,
et compatible avec un appel d'avant (tout est facultatif).

- `SOC_VA_MISES` passe de six à dix : La sélection, La promotion, Le mot du boulanger et Le rendez-vous s'ajoutent à
  Vitrine, Plein cadre, Le prix, Deux tons, La gamme et L'arche (« En vitrine » et « Plein cadre » de la maquette sont
  celles d'en ligne). Chacune a son fond conseillé (`socVaMiseFond` : Crème, sauf la promotion Ruby, le mot Abricot,
  le rendez-vous Noir). `…/produits` les rend toutes (`mises`) ; `…/prets` les accepte.
- `GET …/calendrier` rend aussi `styles` (les mises en page qu'un brief peut demander : toutes sauf « La gamme », avec
  leur fond), `buts` (les six buts, `SF_CM_BUTS`, chacun `ouvert` ou non) et `briefs` (les modèles de brief du réseau,
  réglage `cm_briefs`, sinon six par défaut).
- `POST …/propositions` accepte `brief` `{but, produits[], prix, promo: non|remise|offre, remise, offre, styles[]}` :
  les produits de la gamme en cours ou d'une campagne du réseau (aucun nommé : tous ceux-là ; un autre : 422), les modèles
  de post bornés au brief (Troop ne voit que ceux-là et ces produits), un produit par post tant qu'il en reste, la remise
  ou l'offre du brief. Chaque proposition porte `mise` (une proposition d'avant disant `style` est lue pareil), `autres`
  (la sélection : deux autres produits de la même gamme au plus), `fond` (celui de la mise s'il n'est pas choisi) et `sansPrix`.
- `POST …/posts` et `…/apercus` relisent `mise`, `autres` et `sansPrix` ; sans prix, le texte du modèle perd
  « {prix} € » (`sfSansPrix`) et le post le garde (`fields.sansPrix`) ; « Le prix » n'est pas choisi pour un brief sans prix ;
  un modèle à prix promotionnel ne part pas sans prix.
- `buts` porte `ouvert` (`sfCmButOuvert`) : un but n'est ouvert que si un modèle de post de l'agent le sert (aujourd'hui,
  « un événement » est fermé tant que le seul modèle d'événement demande une photo déposée) ; `briefs` ne garde que les
  modèles de brief qui ont un modèle de post.
- **Les photos de la Médiathèque d'abord** (10/12/2026, Sam : « prendre aussi et surtout les fichiers de la Médiathèque
  (swagger) » ; `src/mediateka.php`) : le visuel d'un post (et les deux autres produits d'une sélection) prend d'abord une
  photo de la Médiathèque de TF Buddy (`GET /media-library?product_id=&kind=image`, admin, lecture seule ; puis
  `/media-library/{id}/preview?variant=web`, l'original si la variante manque), sinon la photo du webshop comme avant.
  Retenue : une image du produit, ni archivée ni périmée (`valid_until`), du magasin ou du réseau ; d'abord celle du
  magasin, puis l'usage réseaux sociaux, puis détourée (`cutout`) pour les mises en page qui posent le produit seul (toutes sauf
  « Plein cadre »), puis la plus récente. Une photo détourée n'est pas détourée une seconde fois. Une lecture par produit et par
  requête. Codé sur le contrat du swagger de test de TF Buddy, simulé à la recette : pas encore vu sur le vrai TF Buddy.

Ce que ces routes tiennent, et que la recette vérifie :

- **Une boutique, la sienne.** `shop` doit être une boutique du réseau (404 sinon) ; l'espace franchisé fermé par le
  franchiseur : 403. Les posts créés sont d'origine `franchise`, pour cette boutique seule, sur ses canaux : une autre
  boutique glissée dans une proposition est ignorée.
- **Rien n'est pris de l'appelant** hors des champs d'une proposition (`jour`, `heure`, `modele`, `produit`, `remise`,
  `offre`, `prixPromo`, `du`, `au`, `phrase`, et depuis le 11/12/2026 `sansPrix` et le numéro d'une `promotion`) : ni texte, ni visuel, ni statut. Une remise hors bornes est ramenée
  dedans ; le modèle à texte libre `fp-trooper` n'est pas ouvert à l'agent.
- **Un refus par post.** Le lot n'est refusé en entier (422) que s'il est mal fait (vide, plus de 9, jour illisible,
  deux posts le même jour). Sinon un post refusé par une règle (quota atteint, jour trop proche, produit hors
  catalogue) est dit pour lui seul, les autres partent.
- **Post ou dark post** (10/12/2026). Une proposition porte aussi `fond`, `fb`, `ig`, `type` (`post` | `dark`) et, pour un
  dark post, `pub {n, montant}` (une option de `pub-options`). Un dark post est un post `darkBoutique` : il compte dans
  le quota et suit la validation, ne va jamais sur le mur, part sur Facebook seul, et le cron le lance à son heure
  comme une publicité du compte du réseau (`socPpLancer`, créa `new`, statut « Dark post ») ; sans budget : refusé.
- **Idempotence par clé naturelle.** Un post de franchisé de la boutique, au même jour, du même modèle, du même
  produit et du même type (post ou dark post) n'est pas créé deux fois (l'heure n'entre pas dans la clé : la relecture peut la décaler entre deux envois) : rejoué (double clic, relance du cockpit après un silence), l'appel rend
  `deja: true` et le même `id`, `programmes: 0`.

Écarts au standard : chemin sans segment `{app}` devant le domaine (routes du module Social), pas d'enveloppe
`{success, data, meta}`, erreurs `{error}` sans code machine ; la boutique est dans la requête et non dans un jeton (le
jeton de service n'a pas de tenant : le cockpit a vérifié la session du magasin avant d'appeler) ; les aperçus sont
rendus en `data:` (un aperçu n'est pas gardé), pas en URL R2 ; pas de pagination (9 propositions au plus, 22 jours).
Recette : section « Le community manager du dashboard magasin (cockpit) » de `api/social/bin/tests.php` (19 contrôles :
401, 404, 405, 403, 402, 422, isolation, idempotence, refus par post, journal ; Troop simulé).

## Types de clients de la fidélité — cible d'une campagne (10/12/2026)

Sam : « régulariser les types de client avec la fidélité ». L'étape « Cible » ne propose plus les segments du CRM
(`mar_crm_segment`, jamais calculés, éteints par la migration 061) mais les types de clients du programme de fidélité,
tenus au Cockpit (Fidélité › Profils clients + « À risque » et « Endormis »).

| Route | Ce qu'elle fait |
|---|---|
| `GET /api/v1/marketing/client-types[?fresh=1]` | les types : `{types:[{key, label, color_hex, family: profil\|recence, condition, clients}], source: cockpit\|copie\|aucune, read_at, error, clients, window_days, memory_days}` — lus au Cockpit (`GET {pil_api_url}/fidelite/types-clients`, en-tête `X-Service-Token` = `erp_jeton_service`, `Support/CockpitClient.php`), copie gardée 30 minutes dans `mar_variable` (`CLIENT_TYPES_COPY`) ; Cockpit muet = la copie, datée, avec `error` |
| `POST /campaigns`, `PUT /campaigns/{id}/draft` | champ `client_types` (liste de clés) à la place de `segment_ids` ; écrit dans `mar_campaign_client_type` avec le nom et la couleur du moment |
| `GET /campaigns/{id}/draft` | `client_types` : `[{key, label, color_hex}]` à la place de `segment_ids` |

Écarts au standard : ceux du module (préfixe sans `{app}`, enveloppe `data`, `snake_case`) ; la liste n'est pas paginée
(une dizaine de types au plus).
## Posts publiés hors module sur les Pages des boutiques (10/12/2026)

Demande de Sam (08/12/2026), maquettes `/maquettes/posts-hors-module`, six points validés le 10/12. Module
`api/social/src/horsmodule.php`, écran « Contrôle des publications » (`social-hors`). Session du Marketing, sous
`{social}/api/v1/social` :

| Route | Rôle |
|---|---|
| `GET /hors-module` | réglage, chiffres, publications des 60 derniers jours (sans capture) |
| `GET /hors-module/{id}` | une publication, avec sa capture (`data:`) |
| `POST /hors-module/reglage` | `{actif?, depuis?, delaiH?, instagram?, exclues?}` — `actif` éteint d'office |
| `POST /hors-module/relire` | relire les Pages maintenant (puis les retraits échus, si allumé) |
| `POST /hors-module/{id}/garder` \| `reprendre` \| `retirer` \| `prevenir` | les gestes du réseau |
| `GET /hors-module/{id}/email` | l'e-mail de Trooper tel que le Cockpit l'écrirait (aperçu, rien n'est envoyé) |

Cron `bin/cron.php hors` (toutes les heures, 12) : guet, retraits échus si le réglage est allumé, avis au Cockpit restés
sans réponse. Un retrait fait appelle le Cockpit, au jeton de service (`X-Service-Token`) :
`POST {cockpit_api}/integration/social/publications-retirees` (`marketing/src/social_hors_module.php` du cockpit,
déclarée dans `erpRouteIntegration`) — entrée au fil du franchisé (Mauvaise communication + Problème de communication,
la capture en pièce) et e-mail de Trooper au franchisé, consultant en copie ; idempotente par la référence Meta.

Écarts au standard : chemin sans segment `{app}`, pas d'enveloppe `{success, data, meta}`, erreurs `{error}` sans code
machine, capture en `data:` (gardée en base : les adresses des CDN de Meta expirent), collection non paginée (60 jours,
500 au plus). Recette : section « Posts publiés hors module » de `api/social/bin/tests.php` (26 contrôles) et
`marketing/bin/tests_social_hors_module.php` côté cockpit (26 contrôles).

## Publication Facebook et Instagram par le community manager (18/12/2026)

Spec `docs/superpowers/specs/2026-12-18-publication-fb-ig-agent-cm-design.md` (racine), maquette validée
`marketing/app/docs/maquettes/publication-agent-cm/`, plan `docs/superpowers/plans/2026-12-18-publication-fb-ig-agent-cm.md`.
Module `api/social/src/cmpublication.php` ; tables `mar_sa_cm_conversation`, `mar_sa_validation`, `mar_sa_releve`.
Session du Marketing (réseau), sous `{social}/api/v1/social`, réponses en camelCase :

| Route | Rôle |
|---|---|
| `POST /siege/publications/conversations` | `{origine: calendrier\|campagne\|regie, date?, campagneId?, filmId?, nom?, duree?, video?, source?, magasin?}` → 201 la conversation `{id, origine, statut, etape, connu, reponses, question, contentId, contexte, creeLe, majLe, message?}` ; ce que le contexte donne n'est pas redemandé ; 404 campagne inconnue, 422 (origine, date passée, magasin sans Page reliée, régie sans magasin) |
| `GET /siege/publications/conversations/en-cours` | `{conversation}` : la dernière en cours de la personne (question préfixée « On reprend où on s'était arrêtés. »), ou `null` |
| `GET /siege/publications/conversations/{id}` | la conversation (404 : une autre personne, ou inconnue) |
| `POST /siege/publications/conversations/{id}/reponses` | `{cle, valeur}` ; ordre type, source, magasin, film, reseaux, quand, boost ; 409 : pas la question en cours, ou close ; 422 : valeur non permise ; `film: 'creer'` rend `ouvrir: 'editeur'` sans rien enregistrer ; un type autre que `story` : `abandonnee` et `message` |
| `POST /siege/publications/conversations/{id}/abandon` | la conversation, abandonnée (409 si close) |
| `POST /siege/publications/conversations/{id}/soumettre` | `{video, apercu?, duree?}` (`video` : une story de la régie, `…/stories/<rendu 24 hexa>.mp4` ; story de 3 à 60 s) → 201 `{contentId, statut, echeance, conversation}` ; le MP4 et son image sont relus chez la régie de ce serveur (réglage `regie_interne`, défaut `http://127.0.0.1:8080/signage`) et versés dans la médiathèque de TF Buddy (`POST /admin/media-library`, compte admin ; 40 Mo au plus) avant le post « À valider » et sa validation en attente, rien dans la file ; 409 question restante, 422 média ou durée, 502 refus de TF Buddy (sa raison) |
| `GET /siege/publications/medias/{contentId}/video` \| `apercu` | 302 vers un lien frais de la médiathèque de TF Buddy (signé 15 min ; vidéo : l'original, aperçu : le poster, sinon la vignette) ; 404 post sans story versée, 502 TF Buddy sans lien |
| `GET /siege/publications/validations?statut=` | tableau (en_attente par défaut ; approuvee, refusee, expiree, a_corriger, toutes ; 200 au plus) |
| `POST /siege/publications/validations/{contentId}/approuver` \| `refuser` \| `corriger` | `{motif}` (obligatoire pour refuser et corriger, 422) → la validation ; 403 hors `cm_valideurs` ; 409 déjà décidée, ou l'heure prévue passée (« L'heure prévue est passée : rien n'est publié. », expirée) ; approuver met la story dans la file et engage son boost chez Troop (`pub_engager`, 402 / 422 de Troop rendus tels quels) |
| `GET /siege/publications/{contentId}/suivi` | `{validation, canaux: [{canal, libelle, magasin, statut, erreur, code, le, essais, releves}], pub, releves: {j1, j7}}` ; relevé `{portee, interactions, clics, depenseCentimes, motif, le}` ou `null` ; « Relancer » reste `POST /posts/{id}/relancer` (`socRetry`) |

Réglages (`POST /parametres`, relus dans `/state` › `params`) : `regie_interne` (la régie vue de ce serveur),
`cm_valideurs` (identifiants du Marketing ; vide : toute session réseau). Cron `bin/cron.php cm` (chaque minute) :
expiration des validations échues, relevés J+1 / J+7 (`INSERT IGNORE`). La file (`socRunQueue`) retire sans l'envoyer
toute ligne d'un post `origine: cm` dont la validation n'est pas approuvée.

Écarts au standard : chemin sans segment `{app}` (préfixe `/siege/…` du Social, antérieur au standard), pas d'enveloppe
`{success, data, meta}`, erreurs `{error}` sans code machine, collections non paginées (200 au plus). Recette : section
« Publication par le community manager » de `api/social/bin/tests.php`.

## La carte du post : textes, place du texte, photo ou animation (18/12/2026)

Maquette `marketing/app/docs/maquettes/carte-post-textes-animation/`, spec
`docs/superpowers/specs/2026-12-18-carte-post-textes-positions-animation-design.md` (racine). Aucune route nouvelle
côté Social : les routes de l'éditeur unique gagnent des champs.

| Route | Ajout |
|---|---|
| `POST /siege/assistant/apercu`, `POST /franchise/assistant/apercu` | la proposition peut porter `textes` (`{magasin: {accroche?, titre?, bandeau?, pied?}}`, nettoyés et bornés), `position` (`haut`\|`gauche`\|`bas`, La vitrine ; autre valeur : `haut`) et `anime` (`entree`\|`zoom`\|`prix`\|`defile`, sinon null). La réponse gagne `textes` (ceux de Trooper sur le visuel du magasin regardé) et `anime` (`{modele, svg, duree}` : le SVG animé par CSS, ou null) ; `options` gagne `animations` (`[{id, nom}]`), `positions`, `textesMax`. Au magasin, seuls ses textes sont gardés |
| `POST /siege/assistant/posts`, `POST /franchise/assistant/posts` | un post animé garde `anime` (`{modele, fichier: uploads/anime/<32 hexa>.svg, duree, essais}`, puis `rendu`, `tfbId`, `erreur`) ; au magasin, un texte changé passe le post « À valider » |

Régie (`signage/`) : `POST /api/v1/rendus-svg {svg, duree, largeur, hauteur}` → 202 `{id, status}`,
`GET /api/v1/rendus-svg/{id}` ; route interne (demande de ce serveur, sans en-tête de mandataire ; sinon 403).
Cron `bin/cron.php cm` : `animations: {touches, pretes}`. Publication : `/{page}/videos` avec le lien signé de la
médiathèque de TF Buddy ; sans vidéo, la photo. Écarts au standard : ceux des routes qu'elles complètent.
Recette : « La carte du post » et « Posts animés » dans `api/social/bin/tests.php` ; « Post animé » dans le
`npm test` de la régie.

## Les mouvements de la médiathèque, et ce que le Social en fait (01/01/2027)

Demandes de Sam du 01/01/2027 (« récupérer des morceaux de film dans la médiathèque et des illustrations dynamiques
dans la médiathèque » ; « générer dans le social des posts et des animations et des mini-films en fonction des films
de la médiathèque »), spec `docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md` (racine) §9,
lot 3. Modules `api/social/src/films.php`, `api/src/Service/MediaService.php` ; migration `067_mediatheque_mouvements.sql`.

**La médiathèque** (`{api}/api/v1/marketing`, session du Marketing ou jeton de service) :

| Route | Ajout |
|---|---|
| `GET /media-assets` | `filter[movement][eq]=<mouvement>` et `filter[movement][in]=a,b,c` — `mini-film`, `illustration-animee`, `morceau`, `image-de-film` (famille d'étiquettes `mouvement`) |
| `GET /media-assets`, `GET /media-assets/{id}` | chaque média rend `durationMs` (lue DANS le fichier au dépôt : `MediaStore::videoInfo`, sans ffmpeg) et `clip` (`{of: {id, nom}, from, to}` : d'où sort un morceau ou l'image d'un instant, en millisecondes), et `tags.movements` |
| `POST /media-assets`, `PATCH /media-assets/{id}` | acceptent `movements` (un seul), `originMediaId`, `clipFromMs`, `clipToMs` |
| `POST /media-assets/{id}/tfbuddy` | **nouveau (01/01/2027)** — envoie CE média dans la médiathèque de TF Buddy depuis un écran, au lieu du workflow GitHub ou d'un plan JSON écrit à la main. `{success, data: {ok, tfbId, message, duplicate?}}` ; 404 média inconnu, 409 `TFBUDDY_UNAVAILABLE` (pas de compte sur ce serveur). La forme du dépôt ne change pas : multipart par cURL, **jamais le champ `cutout`**, classement par un second POST portant l'`id` |
| la taille d'un dépôt vidéo | suit le serveur : `MediaStore::videoMaxBytes()` = max(45 Mio, `post_max_size` − 4 Mio). PHP refuse un corps trop gros AVANT que le code le voie ; pour des films plus lourds, relever `post_max_size` et `memory_limit` dans la configuration PHP |

Rattrapage des vidéos déposées avant : `php api/bin/mesurer-videos.php [--essai] [--limite=N]` (taille et durée lues
dans le fichier ; rien d'autre n'est touché).

**Le Social** (`{social}/api/v1/social`, session du Marketing) — ces routes FABRIQUENT et RANGENT, elles ne publient
rien (« rien ne part sans le clic », §9.4) :

| Route | Rôle |
|---|---|
| `GET /siege/films?mouvement=&page=&perPage=` | `{films: [{id, nom, apercu, duree, largeur, hauteur, format, mouvement, origine, saison}], meta, mouvements, montage: {min, max, dureeMax}}` ; le genre suit le mouvement (`image-de-film` rend des PHOTOS, les trois autres des vidéos) ; 422 mouvement inconnu |
| `GET /siege/films/{media}/instants?n=` | une frise de 8 instants au plus, en JPEG base64 (`[{t, image}]`), prise à la demande et jamais gardée ; 404 média inconnu, 422 ce n'est pas une vidéo |
| `POST /siege/films/{media}/instants` | `{t, nom?}` → l'image de cet instant, versée dans la médiathèque en PHOTO étiquetée `image-de-film`, avec son origine et son instant |
| `POST /siege/films/morceaux` | `{media, de, a, nom?}` → le morceau, coupé par la régie et versé étiqueté `morceau` (20 s au plus) ; 422 bornes |
| `POST /siege/films/montages` | `{morceaux: [{media, de, a}] (2 à 4), nom?}` → le mini-film, monté bout à bout et versé étiqueté `mini-film` (5 s au plus) ; **422 si un morceau montre un produit** — « le produit n'est jamais dans le film » (§9.4) |
| `POST /siege/films/depots?type=&nom=` | le film lui-même, en CORPS BRUT (MP4, MOV, WebM) → `{media, source, duplicate, frisePas, lotMax, morceauMaxS, regie}` ; rangé dans la médiathèque SANS mouvement (un film entier n'est ni mini-film ni morceau) et remis à la régie comme source. Si la régie refuse, le film reste rangé et `regie` dit pourquoi ; 422 type ou corps |
| `GET /siege/films/{media}/frise` | `{film, pas, duree, images: [{t, largeur, image}]}` — une image par seconde (40 au plus), prise au MILIEU de sa tranche ; 422 si la durée du film n'est pas connue |
| `POST /siege/films/lots` | `{media, morceaux: [{de, a, nom, produits?}] (1 à 12), commun: {usages?, moments?, seasons?, freeTags?, category?, subcategory?, shopId?}, envoyer?}` → `{film, morceaux: [{rang, ok, nom, media, erreur, tfbuddy}], faits, rates, envoye}`. Coupe, tague, range et envoie en une fois ; **chaque morceau rend sa ligne et un refus n'arrête pas les autres** — on ne fait pas recommencer un découpage entier pour un morceau qui coince. Sans `envoyer`, `tfbuddy` reste `null` : la médiathèque range, elle ne publie pas |
| `POST /siege/assistant/apercu`, `POST /siege/assistant/posts` | la proposition peut porter `fondFilm` (le numéro d'un média de la médiathèque) : une PHOTO prend l'image d'un instant déjà versée en fond du visuel (sous un voile de crème, `SOC_VA_VOILE`), une ANIMATION fait glisser le FILM sous le SVG, à la régie. Le produit reste par-dessus, en vraie photo |

Régie (`signage/`), routes **internes** (demande de ce serveur, sans en-tête de mandataire ; sinon 403) :
`POST /api/v1/films-trait/sources` (dépôt d'une vidéo à couper, **200 Mo**, gardée 24 h), `POST …/morceaux`
(qui garde le SON du film dont le morceau sort, `-map 0:a?` ; un montage reste muet), `POST …/montages`,
`POST …/instants`, `POST …/frises` (`{source, duree, pas?, largeur?}` → `{images, pas, duree}` ; une durée déclarée
trop longue arrête la frise à la fin du film au lieu de tout refuser), `GET …/reglages` (qui rend aussi `friseMax`) ; `POST /api/v1/rendus-svg` accepte `fond` (la source d'une
vidéo, glissée sous le dessin). Dans la session de la régie : `GET /api/v1/minifilms/reglages` (le modèle, le coût, le
solde RELEVÉ et son jour, `ouvert`, `cle` et ce qui manque) et `POST /api/v1/minifilms/consigne`
(`{motif, autre?, fond, duree}` → la consigne que la RÉGIE écrit, toujours close par « Aucun objet, aucune personne,
aucun texte, aucun logo. » ; 422 motif, fond ou durée). **La génération du décor** (01/01/2027, lot 4) :
`POST /api/v1/minifilms` (`{motif, autre?, fond, duree, largeur?, hauteur?}`) → 202 avec la consigne réellement
envoyée, puis `GET /api/v1/minifilms/<id>` ; routes de la session, réservées à l'admin de la régie (un compte magasin
ou agence est refusé avant). Sans clé sur le serveur : **503**, en disant ce qui manque. La clé vit dans
l'environnement du service de la régie (`/etc/signage/signage.env`, `SIG_HIGGSFIELD_KEY`, format
`<api_key_id>:<secret>`), **pas dans `erp_cles`** — la régie est du Node et n'a pas d'accesseur PHP. Le contrat
Higgsfield suit son SDK officiel `@higgsfield/client`. La reprise vidéo → vidéo (`video_extend`, Genjutsu) n'est pas
branchée : le SDK public n'en publie pas le point d'entrée.

Écarts au standard : ceux du Social (chemin sans segment `{app}`, pas d'enveloppe `{success, data, meta}`, erreurs
`{error}` sans code machine) ; la médiathèque garde les siens. Recette : « Le fond de film » et « Déposer un film, le morceler,
le taguer, l'envoyer » dans `api/social/bin/tests.php`, « Couper, monter, extraire » et « Créer un mini-film » dans le `npm test` de la régie,
`api/tests/smoke.php` pour la médiathèque.
## Reprendre ou copier une campagne faite hors du module (01/01/2027)

Demande de Sam : monter soi-même les campagnes publicitaires, pour les magasins et pour la marque, par trois
chemins — reprendre, copier, ou partir d'une idée avec un agent. Maquette validée
(`docs/maquettes/assistant-campagnes-pub/`, choix du 01/01/2027 : il **crée en pause** chez Meta, **siège seul** ;
l'agent, dit « MET‑26 » ce jour-là, est le **Spécialiste marketing MET‑22** depuis la correction de Sam le même
jour — voir la section suivante) ; spec `docs/superpowers/specs/2027-01-01-campagnes-pub-agent-cm-design.md` de la racine. Ce lot
couvre les deux premiers chemins ; l'agent vient ensuite.

Jusqu'ici, « Repartir d'une pub existante » écartait d'un trait les campagnes récupérées de Meta
(`a.origin !== 'meta' && a.spec`) : elles n'ont pas de `spec` d'assistant, donc rien à reprendre. Le serveur le
fabrique désormais en relisant la campagne chez Meta. Point important : l'import
(`src/metacampagnes.php`) ne demande que `targeting{geo_locations}` — il ne lui faut que la zone. La reprise demande
le **ciblage entier**, donc l'âge, le genre, les centres d'intérêt, les langues et les plateformes se reprennent
vraiment ; ce qui ne se transpose pas est **nommé** et redemandé, jamais deviné.

Sous `{social}/api/v1/social`, session du siège (`src/pubreprise.php`) :

| Route | Rôle |
|---|---|
| `GET /pub/reprise/{id}` | relit la campagne `meta-{campaign_id}` chez Meta (campagne, ensembles avec leur `targeting` entier, publicités avec leur `object_story_spec`) et rend `{spec, lu, manque, campagne}` : `spec` est une description d'assistant prête pour l'étape 1, toujours en `PAUSED` ; `lu` dit ce qui a été repris (« objectif », « budget », « âge », « centres d’intérêt », « textes »…) ; `manque` dit ce qui est à refaire, en clair — publics enregistrés du compte de l'agence, dark post à choisir, réglages de ciblage que le module ne gère pas. 404 si la pub est inconnue, 422 si elle a été créée ici ou si le token Meta manque |
| `POST /pub/copier` `{id, nom?}` | duplication native de Meta (`POST /{campaign_id}/copies`, `deep_copy`, `status_option=PAUSED`) : copie fidèle et **en pause**. Rend `{metaId, de, statut, lien}`. La copie revient par la récupération comme une campagne importée, donc **hors des contrôles du module et du Retour sur campagne** — c'est écrit sous le bouton, pas caché. 422 sur une pub créée ici (elle se reprend dans l'assistant), 502 si Meta ne rend pas l'identifiant |

Écrans : `NouvellePub.tsx` (`RepartirDe` — deux groupes, « Créées ici » et « Faites hors du module », puis ce qui a
été repris et ce qui est à refaire, ce dernier en rouge) et `PublicitesView.tsx` (`CopierCampagne`, sur la fiche
d'une campagne récupérée). Client : `lib/social/api-publicites.ts` (`reprendreCampagne`, `copierCampagne`).

Écarts au standard : ceux du module (préfixe sans segment `{app}`, pas d'enveloppe `{success, data, meta}`,
`camelCase` déjà tenu ici). Collections non concernées (une campagne à la fois).

Recette : « Reprendre ou copier une campagne faite hors du module » dans `api/social/bin/tests.php` — ciblage entier
relu, langue/plateformes/rayon, textes et bouton, objectif et budget, création en pause, ce qui manque nommé, dark
post signalé, duplication profonde en pause, 404 sur une pub inconnue.

## Le spécialiste marketing monte une campagne publicitaire (01/01/2027)

Deuxième lot de la demande de Sam, après « reprendre » et « copier ». Ses trois choix devant la maquette, en trois
mots — « Met 26 / créer en pause / siège » : il **crée la campagne en pause** chez Meta, et c'est le **siège seul**.
L'agent est le **Spécialiste marketing (MET‑22)** : le lot avait d'abord été codé pour le Community manager, et Sam
a corrigé le jour même — « l'agent IA responsable marketing, pas le community manager. Le community manager rédige
les posts et crée les designs suivant le design system. Le marketing décide quoi, quand et combien. » Le community
manager garde le visuel (étape 4) quand il n'y a pas de publication à reprendre. Spec
`docs/superpowers/specs/2027-01-01-campagnes-pub-agent-cm-design.md` de la racine (nom de fichier d'origine) et
maquette `docs/maquettes/agent-marketing-campagnes-pub/`.

Le mécanisme est celui de la publication FB/IG validée le 18/12/2026 (`src/cmpublication.php`, `PanneauCm.tsx`) :
une question à la fois, déterministe côté serveur, conversation gardée (`mar_sa_pub_conversation`) et reprise à la
dernière question, sur ce poste ou un autre. Ce que l'écran sait déjà n'est pas redemandé.

L'agent n'a **aucun chemin à lui vers Meta** : il remplit le même `spec` que l'assistant, le fait passer par les
mêmes contrôles (`socPubControles`) et le pose dans la même table ; c'est `socAdCreate` qui crée, et `PAUSED` y est
déjà le défaut. Rien n'est inventé : les magasins viennent du réseau, le minimum quotidien du compte publicitaire
chez Meta, les visuels des publications que le module a réellement publiées, le bénéficiaire DSA du réglage
`meta_dsa`.

Sous `{social}/api/v1/social`, session du siège (`src/pubagent.php`) :

| Route | Rôle |
|---|---|
| `POST /pub/agent/conversations` `{origine: publicites\|campagne, campagneId?, pour?, magasins?}` | ouvre la conversation ; ce que l'écran sait déjà est posé en réponse et n'est plus demandé |
| `GET /pub/agent/conversations/en-cours` | la dernière conversation en cours de la personne, ou null (reprise) |
| `GET /pub/agent/conversations/{id}` | la conversation : `question` (texte, choix, libre, multiple, note), `connu` (ce qui est déjà répondu, en clair), `compte` (devise et minimum quotidien chez Meta) |
| `POST /pub/agent/conversations/{id}/reponses` `{cle, valeur}` | 409 si ce n'est pas la question en cours (un autre onglet, un autre poste) ; 422 si la valeur n'est pas permise |
| `POST /pub/agent/conversations/{id}/abandon` | la conversation, abandonnée |
| `POST /pub/agent/conversations/{id}/creer` | passe les contrôles, puis crée la campagne **en pause** (`spec.parAgent = MET-22`). Trois sorties : `{adId, statut: PAUSED, pub}` ; `{aSuivre: 'etape4', spec}` quand le visuel revient au community manager — le marketing ne décide pas à sa place de ce qui est montré ; `{aSuivre: 'controles', controles}` quand un contrôle bloque, et **rien n'est créé** |

Les sept questions, dans l'ordre : **pour qui** (un magasin, plusieurs, la marque), **lesquels** (sautée pour la
marque : c'est le compte réseau qui paie, donc tous les magasins, même ceux sans compte à eux), **elle doit faire
quoi** (les cinq buts de `BUTS` de l'écran, copiés à l'identique pour que les deux chemins donnent la même
campagne), **le visuel** (vos publications parues sur **toutes** les Pages visées — Meta fait la pub Page par Page,
une publication qui manque à l'une ferait échouer la création), **le nom**, **la durée**, **le budget** (refusé sous
le minimum que Meta impose au compte, dit en clair avec le plancher).

Table : `mar_sa_pub_conversation` (`src/schema.php`). Écran : `PanneauMktPub.tsx`, qui reprend le CSS du panneau de
la publication (`panneau-cm.css`) avec son propre portrait (`PORTRAIT_MKT`, MET‑22). Client :
`lib/social/api-pub-agent.ts`.

**Par où l'on entre** : l'étape 1 de « Nouvelle publicité » s'ouvre sur « Par quoi commencez-vous ? »
(`ParOuCommencer`, `NouvellePub.tsx`) — d'abord **pour qui** (un magasin, plusieurs, la marque sur le compte
réseau ; le choix remplit `account` et l'agent ne le redemande pas), puis les trois chemins : **reprendre** (amène
au bloc déjà là), **copier telle quelle** (`POST /pub/copier`, un choix et un bouton) et **le spécialiste
marketing** (ouvre le panneau). Les nombres affichés sont comptés sur la liste réelle, et l'avertissement du bas n'apparaît que
si Meta a signalé quelque chose sur le compte — c'est la note que la récupération a posée (`metacampagnes.php`),
pas une phrase écrite d'avance. Le raccourci « Avec le spécialiste marketing » reste dans la barre de l'écran
`PublicitesView.tsx`.

Écarts au standard : ceux du module (préfixe sans segment `{app}`, pas d'enveloppe `{success, data, meta}`).

Recette : « Le spécialiste marketing monte une campagne publicitaire » dans `api/social/bin/tests.php` — l'ordre des
questions, le refus hors des choix, le 409 sur une question dépassée, « Un magasin » qui en refuse deux, « La
marque » qui vise tous les magasins et paie sur le compte réseau, le minimum de Meta dit et appliqué, la reprise,
la création en pause vérifiée sur l'appel à Meta, et le refus de créer sans visuel.
