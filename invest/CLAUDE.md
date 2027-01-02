# CLAUDE.md — invest/ (les investisseurs · tables `inv_`)

Lire d'abord le `CLAUDE.md` de la racine (domaines, clés, mise en ligne). Demandé par Sam le 02/01/2027, d'après la
maquette `recrutement/docs/maquettes/investisseurs/` (`source.html`) validée par étapes en décembre 2026.

## Les pages (`public/invest/`, servies à `/invest/`)

| Page | Pour qui | Entrée |
|---|---|---|
| `/invest/` | tout le monde : la page d'appel, la demande d'accès | libre |
| `/invest/connexion/` | e-mail et mot de passe ; `#invitation=<jeton>` pour choisir le sien | libre |
| `/invest/espace/` | l'investisseur : placements, magasins, la marque, à financer, documents | compte `investisseur` |
| `/invest/candidat/` | le candidat : étape, rendez-vous, ce qui manque, sa présentation, ses investisseurs | compte `candidat` |
| `/invest/gestion/` | l'équipe : publier un magasin, comptes, prêts, paiements, accords, rapports, documents, conditions | session du siège |

**L'adresse donnée aux investisseurs : https://invest.atelierby.be** (02/01/2027 ; `shared/bin/invest_adresse.sh`, à chaque
livraison : hôte Apache et certificat). Cet hôte n'ouvre que `/invest/` ; la gestion y renvoie à l'adresse de l'équipe, et
l'API du cockpit n'y répond que sous `invest/`. Les liens d'invitation portent cette adresse.

JavaScript et CSS à la main, sans construction : `invest.js` (`window.INVEST` : API, formats, calculateur, pain),
`graphiques.js` (`INVEST.G`), `carte.js`. Tout texte venu de la base passe par `INVEST.es()`.

## Le serveur (`src/`)

- `invest_regles.php` : les règles, sans base. `invest.php` : tables, comptes, routes publiques. `invest_gestion.php` : le
  siège. Préfixe des fonctions : `invest…` (`inv…` est pris par les invendus).
- Même routeur et même déploiement que le cockpit : `/invest/api/cockpit/invest/…`. Les routes `/invest/public`,
  `/invest/demandes`, `/invest/connexion`, `/invest/espace…`, `/invest/candidat…`, `/invest/documents/N` passent AVANT la
  garde du cockpit (`investRoutePublique`) et portent la leur ; `/invest/gestion…` passe après et exige le siège. Aucune
  n'entre dans le cache commun des réponses (`routeGardee`).
- **Le CRM** : `GET /v1/integration/recrutement/investissements` (jeton de service, 401 sans lui ;
  `recrutement/app/crm/api/lib/investissements.php`), lu par `investCrm` et gardé cinq minutes (« Relire le CRM » dans la
  gestion). Il donne les emplacements non archivés ou déjà attribués, le candidat lié, son étape, ses rendez-vous, le
  plan du dossier d'implantation et le score du Scouting. Jamais ses tables. CRM muet : la dernière lecture.
- **Les magasins ouverts** : `investMagasinsCalcul` (gardé douze heures) — ventes de la caisse, charges du panel, note
  Google, tâches, visites, budgets, par les fonctions du cockpit. Les frais généraux sont ceux du panel, TVA peut-être
  comprise : le résultat affiché est prudent, et la page dit qu'il n'est pas vérifié par un comptable.
- **Un chiffre inconnu vaut `null`** et s'affiche « Pas encore de donnée », jamais zéro ni un exemple.
- Comptes : invitation par lien personnel que l'équipe copie (jeton haché, 14 jours, une fois) ; cookie `inv_s` (HttpOnly,
  chemin `/invest/`, 12 h) signé avec `pil_invest_session` d'`erp_cles` et le mot de passe ; huit essais, puis un quart
  d'heure. Aucun e-mail ne part tout seul.
- Fichiers (CV, contrats, comptes) : en base, 8 Mo au plus, servis après vérification des droits
  (`investDocumentPermis`). Vidéo : un lien https.

## Les décisions de Sam, à ne pas défaire

- 75.000 € par magasin, dont 25.000 € TOUJOURS par la marque (abricot dans la jauge). Magasin = simple prêt subordonné,
  10 % sur 5 ans, sans garantie en actions. Marque = actions. Tout se règle dans Gestion › Conditions.
- Pas de pourcentage d'intérêt dans les titres. Le gain déjà payé et la hausse des actions ne s'additionnent jamais.
- **Sans accord écrit du franchisé, ses chiffres n'entrent que dans le total du réseau.** Un seul magasin caché se
  déduirait du total : les autres se cachent alors avec lui, ou le total disparaît (`investVisibles`). Le rapport complet
  est réservé aux prêteurs de ce magasin.
- Le candidat se présente lui-même ; rien n'est visible avant la relecture. Les investisseurs voient son prénom, un point
  fort, un point à suivre. Incognito : les autres investisseurs voient le montant, le candidat et l'équipe voient le nom.
- Asima sp. z o.o. garde 51 % de la société de la marque (à créer en Belgique) ; les investisseurs 49 % au plus : la
  gestion refuse une vente au-delà.
- Menu à gauche, pas de liste déroulante native, peu de texte.

## Avant d'ouvrir à de vrais investisseurs

Le contrat de prêt (`espace/contrat.js`), la revente annuelle des actions et l'appel public à l'épargne (FSMA,
prospectus) n'ont PAS été vérifiés par un avocat. Le prix et le nombre d'actions sont vides tant que Sam ne les fixe pas.

## Tests

`php invest/bin/tests_invest.php` (les règles) ; avec `INVEST_TEST_DSN` / `_USER` / `_PASS` sur une base `*test*`, le
parcours complet et les droits.
