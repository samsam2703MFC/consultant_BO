# Audit — séparer les portails, retirer le multi-connexion

Demande de Sam, le 02/01/2027 : « il va falloir rediviser chaque portail dans un dossier qui a son adresse sur le
serveur, /marketing par exemple, et retirer le multi-connexion entre les portails. Fais le nettoyage, affine,
audit et push online. »

Cet audit est l'état des lieux **avant** de toucher quoi que ce soit. Il dit ce qui est déjà fait, ce qui ne
l'est pas, ce que coûte chaque moitié de la demande, et la question qui décide du reste.

---

## 1 · Chaque portail a déjà son adresse. Ce qu'il n'a pas, c'est son dossier.

`shared/bin/deploy.sh` pose ces alias Apache, et ils marchent :

| Adresse servie | Pointe vers | Domaine d'origine |
|---|---|---|
| `/consulant_bo` | `…/public` | `shared` (le cockpit) |
| `/formation/` | `…/public/formation/` | `formation` |
| `/commercial/` | `…/public/commercial/` | `commercial` |
| `/invest/` | `…/public/invest/` | `invest` |
| `/suivi-franchise/` | `…/public/suivi-franchise/` | `formation` |
| `/formation-candidats/` | `…/public/formation-candidats/` | `formation` |
| `/ouvertures/` | `…/public/ouvertures/` | `formation` |
| `/masterzone/` | `…/public/masterzone/` | `consultant` |
| `/trooper/` | `…/public/trooper/` | `trooper` |
| `/hr/` | `…/public/hr/` | `pilotage-reseau` |

**Le `…` est le même dossier pour tous** : `/var/www/consulant_bo/public`. Ce dossier n'est pas un vrai dossier de
pages — c'est un arbre de **liens symboliques** fabriqué à chaque livraison par `shared/bin/assembler_public.php`,
qui fusionne les `public/` de neuf domaines.

Trois applications sont déjà séparées, et montrent la cible :

| | Dossier serveur | Livraison |
|---|---|---|
| Application Marketing | `/var/www/html/marketing` | `marketing-ci.yml` |
| Recrutement (CRM, candidat, franchise, PWA) | `/var/www/crm`, `/var/www/espace-candidat`… | `recrutement-deploy.yml` |
| Régie signage | `/var/www/signage` | `deploy-signage.yml` |

Donc « rediviser chaque portail dans un dossier qui a son adresse » = **faire pour les dix portails du cockpit ce
qui est déjà fait pour ces trois-là**.

## 2 · Ce qui empêche de les séparer aujourd'hui

### a. Le dossier `assets/` est un mélange de quatre domaines

| Domaine | Fichiers versés dans `assets/` |
|---|---|
| `shared` | 77 |
| `consultant` | 72 |
| `marketing` | 8 |
| `panel` | 5 |
| **Total** | **162, sans un seul nom en double** |

L'assembleur refuse que deux domaines fournissent le même fichier : l'absence de collision n'est pas un hasard,
c'est une contrainte tenue depuis le 19/11/2026. **Neuf adresses aliasent ce seul dossier** (`/commercial/assets/`,
`/invest/assets/`, `/suivi-franchise/assets/`…) pour y lire le design system, la garde (`garde.js`), la carte.

Séparer les portails oblige donc à décider, portail par portail, ce que contient **son** `assets/` : le copier
(quatre copies à tenir synchrones), ou le servir d'un seul endroit commun (et alors les portails ne sont pas
vraiment séparés).

### b. Une seule API derrière neuf adresses

`shared/public/api/index.php` est servi par `AliasMatch` à `/formation/api/cockpit`, `/commercial/api/cockpit`,
`/invest/api/cockpit`, `/suivi-franchise/api/cockpit`, `/formation-candidats/api/cockpit`,
`/ouvertures/api/cockpit`, `/masterzone/api/cockpit` et `/consulant_bo/api/cockpit`. Un fichier, neuf portes.
Il s'appuie sur les monolithes `shared/src/endpoints.php` (lectures) et `writes.php` (écritures), qui servent
**tous** les domaines.

Séparer les pages est faisable ; séparer l'API est un autre chantier, bien plus lourd.

### c. Un portail n'est pas un domaine

`formation/public/` fournit **quatre** adresses (`/formation/`, `/suivi-franchise/`, `/formation-candidats/`,
`/ouvertures/`), et `/ouvertures/formation/` sert une **seconde fois** les mêmes fichiers que `/formation/`, en
mode « ouvertures ». Le découpage par dossier de dépôt ne correspond donc pas au découpage par adresse.

### d. Ce qui ne bouge jamais

`public/uploads/` et `assistant/uploads/` sont protégés par l'assembleur : les fichiers déposés ne se déplacent
pas. Toute séparation doit les laisser exactement où ils sont.

## 3 · Le multi-connexion : 35 fichiers, 7 domaines, 3 applications

Le « multi-connexion » est la connexion commune des consultants (12/12/2026, puis 18/12/2026 : « sauter d'un
portail à l'autre sans jamais me reloguer »). Il tient en quatre pièces :

1. **Le compte commun** — `shared/src/connexion.php`, tables `erp_comptes…`, page `/connexion/`, matrice
   `/connexion/comptes/`. Un téléphone, un code SMS, un compte.
2. **Le cookie `erp_s`**, posé pour le domaine parent (atelierby.be, www, crm ; propre à l'hôte sur une IP).
   C'est lui qui fait qu'on est déjà connecté en arrivant sur un autre portail.
3. **Le ticket** — `POST /acces/ticket` et l'« aller » `/acces/aller?vers=<portail>`, absolu depuis le
   18/12/2026. C'est par là que l'application Marketing et le CRM ouvrent une session sans second mot de passe
   (`erp_ticket`), et que le signage lit qui est connecté (`server/marketing-sso.js`).
4. **Le sélecteur de portails** — `portails.js` (cockpit, Formation, Trooper) et `Portails.tsx` (Marketing, CRM),
   en tête du rail, qui n'apparaît que pour une session ouverte par le ticket.

Fichiers touchés, par famille :

| | Fichiers |
|---|---|
| Cockpit (`shared/`) | `src/connexion.php`, `src/erp_connexion.php`, `src/acces.php`, `src/usage_portails.php`, `public/assets/js/{app,portails,rail}.js`, `public/connexion/{connexion.js,comptes/comptes.js}` |
| Formation | `public/formation/{portails,rail}.js` |
| Trooper | `public/trooper/admin/{portails,rail}.js` |
| Application Marketing | `api/src/{Controller/SessionController,Service/LoginService,Support/CockpitClient,Support/Session}.php`, `src/{App.tsx,components/{Portails,Rail,Sidebar}.tsx,lib/api/module.ts}` |
| Recrutement (CRM) | `app/crm/api/index.php`, `app/crm/api/lib/erp_connexion.php`, `app/crm/web/src/{App,Portails,Rail}.tsx`, `app/crm/web/src/api.ts` |
| Signage | `server/{api,campaign-video,film-media}.js` |
| Tests | `shared/bin/tests_connexion.php`, `tests_connexion_routes.php`, `tests_portails.php`, `marketing/app/api/tests/smoke.php`, `signage/test/live-test.js` |

**Deux copies identiques sont imposées par des tests** :
`recrutement/app/crm/api/lib/erp_connexion.php` ≡ `shared/src/erp_connexion.php` (`tests_connexion.php`), et
`formation/public/formation/garde.js` ≡ `shared/public/assets/js/garde.js` (`tests_portails.php`). Toute coupe
doit être faite des deux côtés dans le même mouvement, sinon la CI bloque.

## 4 · Ce que retirer le multi-connexion change pour de vrai

- **Vous vous reconnectez à chaque portail.** C'est l'effet recherché, mais c'est aussi l'inverse exact de ce qui
  a été demandé le 18/12/2026 (« sauter d'un portail à l'autre sans jamais me reloguer »). Il faut le vouloir.
- **L'application Marketing et le CRM perdent leur porte d'entrée sans mot de passe.** Ils ouvrent aujourd'hui
  par le ticket. Sans lui, ils ont besoin de leur propre connexion — le CRM en a une, l'application Marketing
  retombe sur le compte de l'ERP.
- **Le signage perd la session du Marketing** (`marketing-sso.js`), qui lui évite un second mot de passe sur les
  écrans.
- **« Se connecter avec mon téléphone »** (18/12/2026), l'action principale de l'écran de connexion du Marketing,
  disparaît ou change de sens.

## 5 · Ce que je recommande, et dans quel ordre

La demande tient en deux chantiers indépendants. Les faire ensemble, et les mettre en ligne d'un coup, ferait
porter à une seule livraison le risque de **couper l'accès à tous les portails à la fois** — c'est la connexion
et ce sont toutes les URL.

| | Chantier | Risque | Réversible ? |
|---|---|---|---|
| 1 | Retirer le multi-connexion | moyen — on peut se retrouver dehors | oui, par une livraison |
| 2 | Séparer les dossiers des portails | élevé — toutes les adresses | oui, mais Apache doit suivre |

Mon avis : **le 1 d'abord, seul, en ligne, vérifié** ; le 2 ensuite, portail par portail, en commençant par le
plus isolé (`/trooper/` ou `/invest/`, un seul domaine, peu d'`assets/` partagés), jamais les dix d'un coup.

## 6 · La question qui décide du reste

« Retirer le multi-connexion » a deux lectures, et elles ne donnent pas le même travail :

**(a) On garde un seul compte, on supprime le saut.** Même téléphone, même code SMS, mêmes droits — mais le
cookie ne vaut plus que pour le portail où l'on est, le ticket et le sélecteur disparaissent. On se reconnecte
en changeant de portail. ~15 fichiers, les tables ne bougent pas.

**(b) Chaque portail a ses propres comptes.** Connexion, comptes et droits par portail, `erp_comptes` éclaté ou
dupliqué. ~35 fichiers, une migration, et il faut décider qui a accès à quoi, portail par portail.

Tant que ce n'est pas tranché, je ne touche à rien : les deux chemins divergent dès le premier fichier.
