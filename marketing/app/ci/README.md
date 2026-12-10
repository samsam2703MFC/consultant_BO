# CI et déploiement de l'application Marketing

Depuis le 09/12/2026, l'application vit dans `consultant_BO`, sous `marketing/app/` (elle avait son dépôt,
`samsam2703MFC/marketing`). Ses workflows sont à la racine du dépôt, préfixés `marketing-` :

| Fichier (`.github/workflows/`) | Avant, dans le dépôt marketing | Rôle |
|---|---|---|
| `marketing-ci.yml` | `ci.yml` | tests, puis livraison de l'application et de l'API Social |
| `marketing-captures.yml` | `captures.yml` | captures de l'application en ligne (branche `captures-marketing`) |
| `marketing-diag-descriptions.yml` | `diag-descriptions.yml` | diagnostic en lecture seule |
| `marketing-sonde-erp.yml` | `sonde-erp.yml` | sonde ERP en lecture seule |

Chaque commande part de `marketing/app/`. La cible, les adresses publiques et les fichiers du serveur n'ont pas changé.

## Job `test`

Tourne sur chaque pull request qui touche `marketing/app/` (hors `signage/`), sans aucun secret :

1. rejoue migrations et seeds sur un **MySQL 8** de service — c'est la validation sur le moteur cible, l'environnement de développement n'ayant permis qu'un MariaDB 10.11 ;
2. relance le runner une seconde fois pour vérifier qu'un redéploiement sur base déjà migrée ne casse rien ;
3. échoue si une table échappe au préfixe `mar_` ;
4. lint PHP, tests de l'API, typecheck et build du front.

## Job `deploy`

Suit la règle de mise en ligne du dépôt (`shared/CLAUDE.md`) : le travail entre dans la branche par défaut par une
pull request fusionnée, **avec une ligne ajoutée à `marketing/app/deploy.trigger`** (date, objet), puis la branche de
déploiement (`claude/deploiement-application-serveur-lmz1bm`) avance en avance rapide jusqu'à ce commit. C'est le
changement de `marketing/app/deploy.trigger` sur cette branche qui lance la livraison (ou un `Run workflow` manuel
lancé sur elle), après le job `test`. Un saut de la branche de déploiement qui ne touche pas ce fichier ne livre rien
du Marketing. La régie d'affichage n'est pas ici : `signage/` à la racine, livrée par `deploy-signage.yml`.

Ordre voulu : API et migrations d'abord, front en dernier. Si une migration échoue, les utilisateurs restent sur la version précédente au lieu de tomber sur une interface dont le schéma manque.

### Secrets à configurer

Dans **Settings → Secrets and variables → Actions** de `consultant_BO`. Ce sont les **mêmes noms que `back_office_ws_franchisor`**, qui se déploie déjà sur ce serveur : un dépôt de plus ne doit pas inventer sa propre convention.

À défaut de ces secrets, la livraison prend le serveur et le compte du cockpit (`185.180.206.46`, `root`, secret
`DEPLOY_SSH_PASSWORD` déjà présent dans `consultant_BO`) : les recopier n'est nécessaire que s'ils diffèrent.

| Secret | Rôle |
|---|---|
| `SSH_HOST` | Hôte du serveur, ex. `185.180.206.46` |
| `SSH_USER` | Utilisateur SSH |
| `SSH_PASSWORD` | Mot de passe de cet utilisateur |
| `SSH_KEY` | *(alternative)* clé privée de déploiement |

`SSH_KEY` et `SSH_PASSWORD` sont exclusifs : si les deux existent, la clé est utilisée. Le commentaire de `deploy.yml` dans `back_office_ws_franchisor` recommande lui-même la clé plutôt que le mot de passe root — c'est le chemin d'amélioration, sans rien casser en attendant.

Les secrets et variables du dépôt marketing ne suivent pas le code : ceux qui y étaient posés (liste des noms dans
`docs/PORTAILS.md`, « À faire hors du code ») sont à recopier ici. Un secret absent ne retire rien du serveur — la
valeur déjà en place y est gardée — à une exception près : sans la variable `MAR_DEV_AUTH=1`, l'identité de
développement est retirée du `.env` à chaque livraison (c'est voulu).

### Variables (pas des secrets)

Dans **Settings → Secrets and variables → Actions → Variables**. Ces chemins n'ont rien de sensible, et les mettre en secrets les rendrait illisibles dans les logs pour rien.

| Variable | Valeur si l'application est servie sous `/marketing` |
|---|---|
| `SSH_PORT` | Port SSH, défaut `22` |
| `DEPLOY_DIR` | Répertoire serveur, défaut `/var/www/html/marketing` |
| `CONFIG_DIR` | Où vit le `.env`, **hors racine web**. Défaut `/var/www/private/marketing` |
| `VITE_BASE` | *(facultatif)* préfixe des URL d'assets. Déduit de `DEPLOY_DIR` si absent |
| `VITE_API_BASE` | *(facultatif)* préfixe des appels API. Déduit de `DEPLOY_DIR` si absent |

`VITE_BASE` et `VITE_API_BASE` se déduisent de `DEPLOY_DIR` privé de la racine web `/var/www/html` : `/var/www/html/marketing` donne `/marketing/` et `/marketing`. Une variable de moins à tenir, et une occasion de moins de désaccorder le chemin d'assets et le chemin d'API. Ne les renseignez que si votre racine web n'est pas `/var/www/html`.

Les deux sont vides par défaut, ce qui vise la racine — correct pour un déploiement qui n'est pas en sous-répertoire.

### Connexion à la base côté serveur

Les identifiants sont évidemment nécessaires — pour créer les tables comme pour écrire dedans. Ils ne passent simplement pas par GitHub : `db/migrate.php` s'exécute **sur le serveur**, appelé par SSH, et l'API y tourne en permanence.

Ils vivent dans un fichier **`.env` sous `CONFIG_DIR`** (défaut `/var/www/private/marketing`), hors de la racine web. C'est délibéré : `DEPLOY_DIR` est servi par Apache, et un `.env` posé dedans serait téléchargeable — identifiants MySQL compris.

L'application étant servie à `/marketing`, « un cran au-dessus » ne suffit pas : le parent est `/var/www/html`, c'est-à-dire la racine web elle-même. Le déploiement écrit donc le `.env` sous `CONFIG_DIR` et dépose un pointeur `api/.env-path` qui en donne le chemin — ce pointeur ne contient aucun secret.

Deux façons de l'obtenir, au choix :

**A — par GitHub (automatique).** Ajoutez ces secrets ; le déploiement (ré)écrit le fichier à chaque passage, en `chmod 600` :

| Secret | Défaut si absent |
|---|---|
| `MAR_DB_NAME` | — obligatoire pour activer ce mode |
| `MAR_DB_USER` | — |
| `MAR_DB_PASSWORD` | — |
| `MAR_DB_HOST` | `127.0.0.1` |
| `MAR_DB_PORT` | `3306` |

**B — à la main (par défaut).** Sans `MAR_DB_NAME`, l'étape est sautée et le fichier que vous avez posé sur le serveur reste intact :

```
MAR_DB_HOST=127.0.0.1
MAR_DB_NAME=marketing
MAR_DB_USER=…
MAR_DB_PASSWORD=…
```

Le mode A évite l'étape manuelle et rend une reconstruction du serveur reproductible ; en échange, les identifiants existent à deux endroits, et toute personne administratrice du dépôt peut les remplacer. Le mode B les garde sur la seule machine qui en a besoin.

En mode A, le fichier est composé dans le runner puis transféré — jamais assemblé dans une commande distante, qui ferait apparaître le mot de passe dans la liste des processus du serveur. Chaque valeur part entre guillemets et échappée : sans cela, un mot de passe bordé d'espaces ou déjà entouré de guillemets serait tronqué à la relecture, et l'authentification échouerait sans indice. Le trajet aller-retour est couvert par les tests.

Un fichier plutôt que des variables exportées dans un profil de shell, parce qu'aucun des deux consommateurs ne les verrait : `ssh user@host "php db/migrate.php"` ouvre une session **non interactive**, qui ne charge pas `~/.bashrc`, et l'API tourne sous PHP-FPM, dont l'environnement vient de la configuration du pool. Les variables réellement présentes dans l'environnement restent prioritaires sur le fichier.

L'API cherche le fichier dans cet ordre, premier lisible gagnant : `MAR_ENV_FILE`, le chemin inscrit dans `api/.env-path`, le parent de `DEPLOY_DIR`, puis `DEPLOY_DIR` lui-même. La troisième position n'est tolérée que pour ne pas casser une installation existante ; `api/.htaccess` et `db/.htaccess` y refusent les fichiers commençant par un point, ainsi que le code PHP et les migrations. Ces règles supposent `AllowOverride` actif — si ce n'est pas le cas sur ce vhost, la seule protection réelle est l'emplacement du fichier.

## Captures de l'application en ligne

`marketing-captures.yml` photographie `http://185.180.206.46/marketing` après chaque livraison réussie (et sur
`Run workflow`), et pousse les images sur la branche `captures-marketing`. Le runner est fixé à `ubuntu-24.04`, avec
Playwright 1.65.2 (Ubuntu 26.04 : polices introuvables, 10/12/2026) ; une pull request qui touche le workflow essaie
seulement l'installation (travail `installation`).

**Connexion** (10/12/2026). L'application s'ouvre sur son écran de connexion : sans compte, seule cette page est
photographiée. `ci/capture-deploiement.mjs` sait ouvrir une **session en lecture seule** (`read_only: true`, voir
`docs/API_REGISTRY.md`) si `MAR_CAPTURES_TELEPHONE` et `MAR_CAPTURES_MOT_DE_PASSE` sont dans son environnement ; un
serveur qui ne confirme pas la lecture seule voit la session refermée, et la capture continue sans connexion. Le
workflow ne lui passe **pas encore** ces variables : le dépôt est public, et la branche `captures-marketing` comme les
journaux des workflows le sont aussi. Connecté, le robot y publierait les campagnes, le grand livre du fonds et les
objectifs par magasin. Les brancher attend la décision de Sam sur l'endroit où vont les images.

## À adapter

Le déploiement est écrit en `rsync` sur SSH, la méthode la plus courante. Si votre chaîne diffère (conteneur, FTP, agent de déploiement, dépôt Git côté serveur), seules les trois dernières étapes du job `deploy` changent — le job `test` reste valable.
