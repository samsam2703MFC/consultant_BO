# Module Formation — `/formation/` (31/10/2026)

Le référentiel RH du panel TFBuddy, rangé pour être lu : **postes et sous-postes (niveaux)**,
**compétences** exigées, **formations**, **procédures opératoires**, **base de connaissances**,
**compétences produit** ; et le **Manuel du réseau**
(standards, classeur, phases, postes, guides, tablettes). L'ancien « Manuel en ligne » a été retiré au lot 6
(voir § Lot 6). Toutes les routes API qui portent ces données sont
documentées dans le module (écran *Routes API*) et dans `formation/docs/formation-routes.md`.

- Adresse : `https://185.180.206.46/formation/` (à la racine, comme `/marketing/` — alias Apache posé par
  `shared/bin/deploy.sh`), et `…/consulant_bo/formation/` — rail du cockpit › **Formation** › *Module Formation ↗*.
- Manuel du réseau : `…/consulant_bo/formation/#/rfclasseur` — rail › *Manuel du réseau ↗* (il s'appelait *Manuel
  opératoire ↗* et ouvrait `?tablette=1#/manuel` jusqu'au lot 6). La page s'ajoute à l'écran d'accueil (manifeste
  `formation/manifest.webmanifest`, « Manuel du réseau ») et s'ouvre alors sur le Classeur en mode tablette, sans barre
  latérale. La tablette du MAGASIN est une autre page : `formation/sop/tablette.html` (§ Tablettes des magasins).
- **Écritures** (voir plus bas) : compétences exigées par un niveau, formations / procédures / ressources
  d'une compétence, catalogue des compétences, compétences validées et niveau d'une personne. Toute
  écriture est relue au panel avant d'être annoncée, et journalisée dans le cockpit.

## Design

Le design system « L'Atelier By » du module Marketing (référence commune du 06/11/2026), dans une
feuille unique : `formation/public/formation/ds.css`, chargée en premier par `index.html` et `sop/tablette.html`.
Elle porte les deux `@font-face` (400 = `fonts/Gotham_Medium.otf`, le trait du
texte ; 700 = `fonts/Gotham_Regular.otf`, réservé aux accents : l'entrée active du rail, la valeur d'un
chiffre clé), les jetons de couleur, les composants (boutons `.btn`, champs, filtres, sélecteur segmenté
`.seg`, onglets `.page-tabs`, tableaux, pastilles et badges en rectangles de 6 px, KPI, interrupteur,
fenêtre de confirmation), le rail de 246 px, la barre supérieure, le mode incorporé et l'impression (A4,
couleurs exactes, en-têtes de tableau répétés, « Page n / N »). `formation.css`, `sop/sop.css` et
`sop/tablette.css` n'ajoutent que les pièces du module, sur ces jetons : texte en 400, aucune ombre,
aucune pilule.

**Incorporé dans le Marketing** (`/formation/?embed=1#/…` dans un cadre) : `formation.js` pose la classe
`is-embedded` (sans rail ni menu, la barre supérieure reste) ; la navigation se fait par l'ancre, la
chaîne `?embed=1` reste donc dans l'adresse, et les liens vers une autre page du module la reçoivent
(`garderEmbed`).

**Rail ouvert seul** : « Retour au cockpit » mène à l'adresse de la configuration — clé `cockpitUrl` de
`shared/config/config.php` (écrite par `shared/bin/deploy.sh` d'après `ALIAS_PATH`, soit `/consulant_bo/` ; `COCKPIT_URL` pour
une autre), rendue par `GET /formation/config` et lue au démarrage (pas en mode incorporé). Clé vide : le repli
d'avant (le dossier parent sous le cockpit, `/consulant_bo/` depuis `/formation/`). Pas de « Retour à l'ERP » :
la configuration n'a pas d'adresse de l'ERP (seulement la base de son API, `erpAdmin.base`, qui n'est pas une page).

**PDF du serveur** (fiche d'une SOP, Manuel opératoire — `foPdfHtml` dans `formation/src/sop.php`, rendus par
`rapPdfRendu`) : §13 du design system, gabarit des documents de gestion (version A). Gotham intégrée (400 =
`fonts/Gotham_Medium.otf`, 700 = `fonts/Gotham_Regular.otf` pour le type de pièce, les titres d'étape et les
valeurs des références), palette du back-office, Ruby au filet d'en-tête et à l'encadré des points critiques,
pied « marque · document · Page n / N » (page de pied propre donnée à wkhtmltopdf, clé `piedHtml` de
`rapPdfRendu` ; marges de `@page` pour Chromium et l'impression du navigateur). Écrit pour wkhtmltopdf 0.12.6 :
tableaux et mm, ni variables CSS, ni flexbox, ni calc ; photos réduites par GD dans un cadre de 42 × 56 mm ; un
titre de section part avec sa première étape, une étape ne se coupe pas, l'en-tête du sommaire se répète.
`GET /formation/pdf` (fiche d'un poste, d'un niveau, d'une procédure) relaie le PDF que le panel produit : sa mise
en page est celle du panel.

Comme le reste du cockpit : HTML/CSS/JS sans dépendance ni compilation (`index.html`,
`formation.js`, `formation.css`, `catalogue.json`).

## Les écrans

| Groupe | Écran | Ancre | Ce qu'il montre |
|---|---|---|---|
| Pilotage | Tableau de bord | `#/tableau` | Comptes (postes, niveaux, compétences, formations, procédures, ressources), couverture par poste (compétences exigées avec formation, avec procédure, sans aucun support), et *ce que le panel a rendu* route par route (HTTP, lignes, durée). |
| Référentiel | Postes & sous-postes | `#/postes/{poste}/{niveau}` | L'arbre poste › niveaux ; pour un niveau : ses compétences exigées rangées par catégorie, leurs formations, procédures et ressources, les exigences et les tâches du niveau, les fiches PDF du panel. |
| | Compétences | `#/competences[/{id}]` | Le catalogue complet, filtrable (recherche, catégorie, exigées / hors niveau / sans formation / sans procédure) ; la fiche : description, méthode de vérification, niveaux qui l'exigent, formations, procédures, ressources. |
| | Formations | `#/formations[/{id}]` | Chaque formation, les compétences qu'elle enseigne, les niveaux concernés, ses formateurs. |
| | Procédures opératoires | `#/procedures[/{id}]` | Les procédures par catégorie ; la lecture d'une procédure (sections, pièces jointes, PDF, impression). |
| | Base de connaissances | `#/ressources` | Les ressources (type, catégorie, lien) et les compétences qui s'y appuient. |
| | Compétences produit | `#/produit` | Les compétences attachées aux produits et sous-recettes. |
| ~~Équipes~~ | ~~Compétences des équipes~~ | `#/equipes` | **Retiré le 06/11/2026** (avec le parcours) : l'adresse mène à l'accueil du module. Voir § « Parcours retiré ». |
| ~~Manuel opératoire~~ | ~~Manuel en ligne~~ | `#/manuel/…` | **Retiré au lot 6** (doublon du Manuel du réseau) : `#/manuel` mène au Classeur, `#/manuel/partie/{cle}` à `#/rfphase/{cle}`, un poste / une compétence / une procédure à sa page du référentiel ; seule `#/manuel/formation/FO-xx` (la fiche à lire d'une formation) reste. Voir § Lot 6. |
| Documentation | Routes API | `#/api[/{famille}]` | Les 237 routes du référentiel dans le swagger : verbe, état, paramètres, corps, champs de réponse, codes — et un bouton **Tester** qui appelle la route en lecture avec le compte du cockpit. |

## Parcours compétences — retiré le 06/11/2026

La page `/formation/parcours/` (assistant en trois étapes, frise de suivi de chaque personne), l'écran *Parcours des
équipes* (`#/parcours`) et l'entrée *Formation › Parcours compétences ↗* du rail du cockpit ont été retirés à la
demande du client (« je ne vois pas la nécessité de l'avoir dans les modules »). Voir § « Parcours retiré » en fin de
document. Ce qui suit (critères d'admission, création d'un poste) reste : ce sont des écrans du référentiel.

### Critères d'admission — Adjoint Manager, Manager, Franchisé multi-boutique

Ce qu'il faut pour être **nommé** au poste visé (et pas seulement formé). Les exigences du niveau dans le
panel (`/position-levels/{id}/requirements`, lignes sans nom écartées) passent en premier ; le cockpit
complète avec `shared/src/data/admission.json`, sans doublon (une formation déjà exigée par le panel n'est pas
répétée). Trois sortes :

| Sorte | Vérifié par | Exemple |
|---|---|---|
| `poste` | le panel : le poste tenu | Manager ← *Adjoint Manager en poste* ; multi-boutique ← *Franchisé en activité* |
| `fo` | le panel : formations acquises | Manager ← FO-28 Adjoint Manager + FO-24 Plannings |
| `manuel` | la manager (le consultant pour la franchise) | ancienneté, entretien, P&L conforme, accord du franchiseur |

| Poste | Critères |
|---|---|
| Adjoint Manager (P7) | Responsable d'équipe (chef de section) · bases validées (FO-01 vente, FO-02 HACCP, FO-16 allergènes) · 6 mois dans le réseau · proposé par le manager ou le franchisé |
| Manager (P8) | Adjoint Manager en poste · FO-28 + FO-24 · 12 mois d'encadrement · entretien avec le franchisé et le consultant |
| Franchisé multi-boutique (P12) | Franchisé en activité · Plan Gérant (FO-05, FO-06, FO-24) · 12 mois sur la 1re boutique · 1re boutique rentable (P&L, audit qualité) · un Manager formé pour la tenir · accord du franchiseur |

Module, *Postes & sous-postes* : la carte *Critères d'admission* de chaque niveau, et
*Pas encore dans le panel* (Franchisé multi-boutique, Locataire-gérant) : critères, formations, plan.
Le multi-boutique n'est pas créé dans le panel : dès qu'un poste dont le nom contient « multi » y existe, il
prend le relais (ses niveaux, ses compétences, ses exigences).

**Créer le poste dans le panel** : sur la fiche d'un poste « à créer » (Franchisé multi-boutique, Locataire-gérant),
le bouton *Créer ce poste dans le panel* appelle `POST /formation/postes {code: P12|P9}` : le poste (`POST /positions
{name, description, app_type: EMPLOYEE}`), puis un niveau du même nom (`POST /position-levels {position_id, id_position,
name, level_order: 1}`), chaque pas relu ; un second appel reprend où le premier s'est arrêté, sans doublon. Journalisé.

### Carte des métiers et écrans refaits (31/10/2026)

Maquettes validées : `formation/docs/maquettes/formation-donnees/` (01a, 01c, 02 à 05). Deux constats sur le panel :
**les niveaux ne sont pas cumulatifs** (chaque niveau ne liste que ses nouvelles compétences : partout, ce
qu'il faut maîtriser à un niveau = le cumul des niveaux du poste jusqu'à lui) ; **aucune compétence n'a de
procédure ni de ressource** reliée.

- **Carte des métiers** (l'accueil, `#/tableau`), sur une bascule mémorisée : *Plan des métiers* (plan de
  métro : trois lignes de métier — vente, boulangerie-pâtisserie, traiteur — qui entrent **toutes** dans
  « Pour encadrer : maîtriser les trois métiers », puis le tronc adjoint → manager, puis candidat → franchisé
  → multi-boutique, locataire-gérant en embranchement) et *Effectifs* (personnes actives, placées, sans
  poste ; le vivier de gérants : qui maîtrise 3, 2, 1, 0 métier ; chaque poste et ses niveaux avec le nombre
  de personnes). Commun : *Ce qui manque*. Données : `GET /formation/carte`
  (`pcCarte`) — des **comptes**, aucun nom ; équipes lues par magasin, en cache 5 min.
- **Règle des trois métiers** (31/10/2026) : le gérant de magasin maîtrise la vente, la
  boulangerie-pâtisserie et le traiteur. Maîtriser un métier = toutes ses compétences jusqu'au dernier
  niveau avant « Responsable d'équipe » (`pcMaitrises`). Critère d'admission `metiers` : il **remplace**
  « Responsable d'équipe » pour l'Adjoint et **s'ajoute** à « Adjoint en poste » pour le Manager ; ce qui
  manque passe par les formations qui l'enseignent ; validable par la manager.
- **Fiche du niveau** : l'escalier du poste (+N · total), *Ce qu'il faut savoir faire* (nouveau / acquis
  avant / tout, la FO de chaque compétence), *Pour les apprendre* (FO dans l'ordre), *Pour y accéder*
  (niveau précédent + critères d'admission), *Ensuite*.
- **Compétences** et **Formations** : bascule *Liste* / *Matrice* — compétences × niveaux d'un poste (carré
  plein où elle entre, clair ensuite) ; « Qui doit suivre quoi » (formations × postes par famille, O / R).
- **Équipes** : par personne, compétences tenues sur le **cumul** de son niveau, ce qui manque, prochaine
  étape ; le détail et ses gestes (valider, changer de niveau) restent.

### Lisibilité et familles de postes (31/10/2026)

- **Deux portées, trois familles** (arbre des postes, fiches, carte) : **dans la franchise** (le magasin) —
  *Opérationnel* (P1–P6), *Cadre et direction* (Adjoint, Manager), *Devenir entrepreneur* (candidat, franchisé,
  locataire-gérant, multi-boutique) ; **dans la marque** (le franchiseur, 31/10/2026) — direction opérationnelle,
  stratégie, consultants, contrôle qualité, client mystère… (famille `marque` : les postes hors matrice v25). Rangement côté serveur
  (`pcFamillePoste`, sur les noms du panel), rendu par `GET /formation/v25` (`familles`).
- **Police** (remplacé le 06/11/2026 par le design system, voir « Design ») : `fonts/Gotham_Regular.otf` est en
  réalité Gotham *Black* (nom interne « Gotham-Black ») ; la famille « Gotham Lisible » (Light / Medium / Black) a été
  retirée : le texte est en `Gotham_Medium.otf` (400), le fichier « Regular » ne sert qu'aux accents (700).
- **Pas de badges** : étiquettes en rectangles aux coins arrondis (toujours vrai : 6 px) ; les titres de carte, eux,
  reviennent en petites capitales grises (design system, 06/11/2026).
- **Tableau de bord** : six chiffres cliquables, *À compléter* (compétences sans formation, sans procédure, niveaux vides,
  postes à créer), *Les postes* par famille avec la part des compétences couvertes par une formation ;
  le détail technique des appels au panel est replié.

## Le modèle de données du panel

```
/positions                                   poste (Vendeuse, Boulanger…)
  └── /positions/{id}/levels                 niveau = sous-poste (Débutante, Confirmée…)
        ├── /position-levels/{id}/competencies   compétences exigées à ce niveau
        ├── /position-levels/{id}/requirements   exigences (hors compétences)
        └── /position-levels/{id}/tasks          tâches attachées au niveau

/competencies                                catalogue, rangé par
  section › catégorie › sous-catégorie       (/operational-framework/structure/…)
  └── /competencies/{id}?include=operational_procedures,trainings,knowledge_resources
        ├── procédures   (/operational-procedures/{id}, sections, pièces jointes, PDF)
        ├── formations   (/operational-framework/trainings/{id}, formateurs)
        └── ressources   (/knowledge-base/resources/{id})

/employees/{id}?include=competencies,positions   ce qu'une personne tient et a validé
/product-competences                             savoir-faire attachés aux produits
```

## Ce que dit le swagger (et ce que le module en fait)

Le swagger du panel (`https://atelierby.tfbuddy.com/api/swagger/openapi.json`, 933 chemins, lu le
31/10/2026) décrit 237 routes du référentiel formation : 13 avec un contrat de réponse, 42 décrites
sans schéma, 159 sans contrat (« runtime route »), **23 cassées**.

1. **Les parcours de carrière sont cassés.** Toutes les routes `/career-paths` et `/career-stages`
   — dont `GET/POST/DELETE /career-stages/{careerStageId}/competencies` citées dans la demande —
   sont déclarées en **500 « Registered handler requests a missing controller »**. Les postes et
   sous-postes passent par `/positions` et `/position-levels`, et l'équivalent des compétences
   d'une étape est `GET/POST/DELETE /position-levels/{id}/competencies`. Le module lit ces
   dernières ; la sonde de l'écran API permet de vérifier l'état des premières.
2. **`GET /competency-subcategories/{id}/competencies` est cassée** (TypeError côté panel : le
   tableau est passé à `sendUpdated()`). Le module filtre `/competencies` par `subcategory_id`.
3. `GET /competencies` : pas de pagination ; `section_id` filtre ; `lang_code` et `alias_type`
   sont acceptés **mais pas appliqués** par la requête SQL.
4. `GET /competencies/{id}` rend `[]` (HTTP 200) pour une compétence absente — le module répond 404.
   `include=` ajoute les liens ; chaque lien porte l'identifiant de la liaison (`id`) **et** celui de
   la cible (`training_id`, `id_operational_procedure`, `knowledge_resource_id`) : c'est la cible
   qui compte.
5. `PATCH /competencies/{id}` avec un corps vide produit un UPDATE invalide (500) ; les DELETE
   répondent « success » même si rien n'existait ; plusieurs routes 204 renvoient malgré tout un
   corps JSON.
6. Postes, niveaux, formations, procédures, base de connaissances, compétences produit, packages :
   routes **sans contrat**. Le module lit chaque champ parmi plusieurs noms plausibles (`name`,
   `level_name`, `title`, `base_name`…) et garde les autres champs scalaires (`brut`), affichés tels
   quels. Une liaison niveau ↔ compétence est lue par `competency_id` s'il existe, sinon `id`.
7. `/franchisee-employee/{id}/competences` et `/courses`, `/course-*` : l'ancien modèle « cours »
   du panel (sessions, groupes, participants), distinct des compétences RH. Documentés, non lus.
8. `/packages` (dont `POST /packages`, citée dans la demande) et `/product-packages` : les
   **conditionnements** de produits, rangés côté produit par le panel — rien à voir avec la
   formation, mais documentés puisqu'ils figurent dans la demande.

## L'API du cockpit — `GET /api/cockpit/formation/*`

Les lectures ci-dessous (les écritures ont leur tableau plus haut), toutes avec le compte consultant du panel (`PanelApi`, Paramètres › Panel
consultant). Sans compte : `503 {error, indispo: true, raison}` — l'écran le dit, et la
documentation des routes reste consultable.

| Route | Paramètres | Rend | Routes du panel lues |
|---|---|---|---|
| `/formation/referentiel` | `_cache=600`, `rafraichir=1` | `postes[]` (avec `niveaux[]` et leurs `competences[]` en identifiants), `competences[]`, `formations[]`, `procedures[]`, `ressources[]`, `competencesProduit[]`, `postesTravail[]`, `structure{sections, categories}`, `appels[]` | 10 listes en parallèle, puis `/positions/{id}/levels` par poste, puis `/position-levels/{id}/competencies` par niveau |
| `/formation/liens` | `_cache=900`, `en_plus=1,2` | `liens{idCompétence: {procedures[], formations[], ressources[]}}`, `appels[]` | `/competencies`, puis `/competencies/{id}?include=…` par compétence (800 au plus) |
| `/formation/competence?id=` | | `competence`, `liens` | `/competencies/{id}?include=…` |
| `/formation/niveau?id=` | | `niveau`, `competences[]`, `exigences[]`, `taches[]` | `/position-levels/{id}` et ses `competencies`, `requirements`, `tasks` |
| `/formation/procedure?id=` | | `procedure`, `sections[]` (`titre`, `contenu` brut), `pieces[]` | `/operational-procedures/{id}` et `/attachments` |
| `/formation/formation?id=` | | `formation`, `formateurs[]` | `/operational-framework/trainings/{id}` et `/trainers` |
| `/formation/ressource?id=` | | `ressource` | `/knowledge-base/resources/{id}` |
| ~~`/formation/equipe`~~ | | **route retirée le 06/11/2026** ; la carte des métiers lit toujours les équipes, côté serveur (`ep_formation_equipe`) | |
| `/formation/sonde` | `chemin=/competencies` | `code`, `ms`, `type`, `n`, `champs[]`, `exemple` | la route demandée, si elle est dans la liste blanche `FM_SONDE` |
| `/formation/pdf` | `type=poste\|niveau\|procedure`, `id=` | le PDF du panel (`application/pdf`), sinon 502 | `/positions/{id}/pdf`, `/position-levels/{id}/pdf`, `/operational-procedures/{id}/pdf` |

`appels[]` : pour chaque lecture, `{cle, chemin, code, ms, n, erreur}` — ou, pour une volée
(un appel par poste, par niveau…), `{…, ok, codes{"200": 7}}`. Le tableau de bord les affiche :
un vide et un 403 ne se confondent pas.

Les volées passent par `PanelApi::getParalleleDetail()` (même file de quatre connexions que
`getParallele()`, mais chaque réponse garde son code HTTP et sa durée ; si toute la volée revient
en 401, une reconnexion et un second passage). Le PDF passe par `PanelApi::binaire()`.

## Les écritures (31/10/2026)

| Geste (écran) | Route du cockpit | Route du panel |
|---|---|---|
| Exiger une compétence à un niveau (Postes & sous-postes) | `POST /formation/niveau/{nid}/competences {competence}` | `POST /position-levels/{nid}/competencies {competency_id, id_competency}` |
| Ne plus l'exiger | `DELETE /formation/niveau/{nid}/competences/{cid}` | `DELETE /position-levels/{nid}/competencies/{cid}`, puis l'id de liaison |
| Rattacher une formation / procédure / ressource (fiche compétence) | `POST /formation/competence/{cid}/liens {type, id}` | `POST /competencies/{cid}/trainings {training_id}` (resp. `operational-procedures {id_operational_procedure}`, `knowledge-resources {knowledge_resource_id}`) |
| La détacher | `DELETE /formation/competence/{cid}/liens/{type}/{id}` | `DELETE /competencies/{cid}/{route}/{id}`, puis l'id de liaison |
| Créer une compétence (Compétences) | `POST /formation/competences {sousCategorie, nom, description, verification}` | `POST /competencies {id_subcategory, name, description, verification_method}` |
| La modifier | `PATCH /formation/competences/{cid}` (champs changés seulement) | `PATCH /competencies/{cid}` |
| La supprimer (confirmation, impact affiché) | `DELETE /formation/competences/{cid}` | `DELETE /competencies/{cid}` |
| ~~Valider une compétence pour une personne, affecter un poste et un niveau~~ | **retirées le 06/11/2026** avec l'écran Équipes (`/formation/employe/…`) | — |

Règles : (1) **tout est relu** — le panel répond « success » à un DELETE qui n'a rien supprimé et à un
POST dont il ignore le corps ; un écart entre la demande et la relecture est rendu en erreur (502) ;
(2) un retrait essaie l'identifiant de la **cible**, puis celui de la **liaison** si la cible est encore
là (les routes sans contrat ne disent pas lequel elles attendent) ; (3) chaque écriture réussie écrit
une ligne au journal du cockpit (type « Formation ») et **corrige sur place** les lectures en cache
(référentiel, liens, équipe du magasin) — l'écran suivant montre l'état écrit sans tout relire.
`PanelApi::requete()` porte ces appels (code HTTP et corps de la réponse, reconnexion sur 401).
Les erreurs du panel (403, 500…) s'affichent dans la fenêtre, avec sa description.

**Accès** : sur le serveur, le cockpit tourne sans authentification (`auth => false`). Quiconque
atteint l'adresse peut donc écrire dans le référentiel RH du panel, avec le compte consultant du
cockpit — comme pour les autres écritures du cockpit. Activer l'authentification intégrée
(`COCKPIT_AUTH=1`) la protège.

## Sécurité

- **Rien de personnel ne sort** : `fmSecret()` retire, à toute profondeur, les clés de mots de
  passe, PIN, jetons, hachages, identifiants de connexion, téléphone, e-mail, taux horaire, IBAN,
  adresse, date de naissance, session. L'écran Équipes ne rend que nom affiché, rôle, postes et
  compétences.
- **La sonde n'ouvre pas le panel** : GET seulement, et seulement les chemins du référentiel
  formation (`FM_SONDE`) — ni authentification, ni pièces jointes, ni listes d'employés.
- **Le contenu des procédures est nettoyé** avant affichage (`riche()` dans `formation.js`) :
  balises de texte seulement, liens `http(s)`/`mailto` ouverts dans un nouvel onglet, images
  `http(s)`/`data:image` ; scripts, styles, cadres, formulaires et attributs `on…` sont retirés.
- Le module suit l'authentification du cockpit (`authEnabled()`) comme toute route `/api/cockpit`.

## Temps de réponse

Première lecture : 10 listes + 1 appel par poste + 1 appel par niveau, quatre de front ; puis les
liens, un appel par compétence. Les deux lectures sont gardées (`_cache=600` et `_cache=900`, le
cache du Résultat) : une copie périmée part tout de suite et se refait en arrière-plan. Le bouton
**Rafraîchir** relit tout sans cache. Tant que les liens ne sont pas lus, les comptes de formations
et de procédures affichent « … » et un bandeau le dit.

## Maintenance

- Régénérer le catalogue après une évolution du panel :

  ```bash
  curl -sS -o /tmp/openapi.json https://atelierby.tfbuddy.com/api/swagger/openapi.json
  python3 -I tools/formation/catalogue.py /tmp/openapi.json public/formation/catalogue.json docs/formation-routes.md
  ```

  Les familles, les notes en français, les routes citées dans la demande et celles que le module
  lit sont en tête du script.
- Tests (sans base ni réseau) : `php bin/tests_formation.php` — filtrage des données sensibles,
  liste blanche de la sonde, normalisation des liaisons.

## Suites possibles (non faites)

- Écrire aussi les formations, procédures et ressources elles-mêmes (création, contenu des sections),
  les compétences produit et leurs traductions, et `POST /packages` : routes sans contrat, corps à
  mesurer d'abord à la sonde.
- Manuel **hors ligne** sur la tablette (service worker et copie des procédures).

## Manuel opératoire en quatre parties, vidéos, tablette (1er nov. 2026)

> **Depuis le lot 6 (06/11/2026), l'écran décrit ci-dessous est retiré** : ses parties sont les phases du Manuel du
> réseau, ses procédures du panel se reprennent en standards, le mode tablette lit le Manuel du réseau. Ce qui reste et
> où : § Lot 6. Les réglages (partie et vidéos d'une procédure, partie et supports d'une formation) et leurs routes
> restent tels quels.

Le client : « séparer le Manuel opératoire en Pré-ouverture · Ouverture · Opérationnel · Formation
continue », « le tout sur tablette », « réadapter pour une optimisation sur tablette de toutes les vues
et de la lecture », « sur certaines procédures, des vidéos intégrées ».

- **Accueil du manuel** = les quatre parties, dans l'ordre de la vie du magasin (cartes 1 à 4 : nom,
  une ligne, nombre de procédures ; « · N postes » pour Opérationnel, « · N formations » pour Formation
  continue). Une partie (`#/manuel/partie/{preouverture|ouverture|operationnel|formation}`) : barre des
  quatre parties collée en haut, ses procédures rangées par thème (catégorie du panel) ; Opérationnel
  commence par « Par poste » (l'ancien manuel) ; Formation continue finit par les formations du réseau.
- **La partie d'une procédure** : le panel ne la connaît pas (ses procédures sont rangées par thème) ;
  elle vit dans le cockpit, table `for_manuel_procedure` (`procedure_id`, `partie`, `videos` JSON,
  `maj_le`). Sans réglage, elle se **déduit** de la section du panel : « Formations & Contrôle
  Continu » (ou une catégorie « Formation… ») → Formation continue, le reste → Opérationnel.
  Pré-ouverture et Ouverture ne se remplissent qu'à la main. Réglage : page de la procédure (manuel ou
  Référentiel › Procédures), « Partie du manuel », quatre boutons et « ↺ Partie déduite » ; la liste
  des procédures a une colonne « Partie du manuel » (pleine = rangée, pâle = déduite). Rien n'est
  écrit au panel ; journal « Formation ».
- **Les 53 formations du référentiel (FO-xx) dans les quatre parties** (client : « réorganiser les
  formations dans ces 4 sections ») : chaque partie liste ses formations (carte : code, nom, fréquence,
  évaluations, qui forme) après ses procédures ; la fiche d'une formation se lit dans le manuel
  (`#/manuel/formation/FO-xx`, liens vers les compétences du manuel, sans retour au référentiel).
  Répartition **par défaut**, versionnée dans `shared/src/data/manuel_formations.json` (avec la règle de chaque
  partie) : Pré-ouverture 9 (FO-29 recrutement, FO-30 intégration, FO-31 à FO-37 le parcours du
  candidat franchisé) · Ouverture 4 (FO-38 stratégie d'ouverture, et ce que tient le garant :
  FO-20 vitrine, FO-24 planning et effectif, FO-27 casse et invendus) · Opérationnel 30 (le métier au
  quotidien, vente, production, hygiène, stocks, encadrement de la boutique, click & collect, webshop) ·
  Formation continue 10 (FO-39 à FO-45, FO-48 à FO-50 : master class, veille, finance avancée,
  multi-boutique, communication locale, réglementation avancée, animation commerciale, e-commerce).
  Un consultant la change formation par formation (fiche de la formation, « Partie du manuel » ;
  « ↺ Par défaut »), table `for_manuel_formation` ; la liste des formations a une colonne « Partie du
  manuel ». Une formation du panel sans code FO se lit dans Formation continue (« Autres formations du
  panel »).
- **La fiche d'une formation dans le manuel = « une fiche à lire »** (proposition A des maquettes
  `formation/docs/maquettes/manuel-formation/`, choisie le 1er nov. 2026, « avec au clic une fenêtre avec les
  détails, vidéo, matériel didactique, PDF intégré ») : `#/manuel/formation/FO-xx` — code et rubrique
  du manuel (`S.v25.manuel`, envoyé par `/formation/v25`), titre, la phrase de la rubrique, quatre
  repères (fréquence, nombre d'étapes, qui la suit, qui la valide — le rôle, sans le nom), « Ouvrir la
  procédure » (la première procédure du panel rattachée à ses compétences ; sinon la référence MO §),
  « Imprimer », puis les sections numérotées : Ce que vous saurez faire · Au programme (bloc du plan
  de formation) · Matériel didactique · Comment on la valide · En boutique, ensuite (checklist du bloc)
  · Pour qui (obligatoire ; recommandée en pointillés). Une section vide n'est pas affichée.
  **Au toucher, une fenêtre de détail** (`S.modale.type = 'mn'`, `fenetreManuel`) : une compétence
  (description, vérification, procédures, supports), le programme (contenu, indicateurs, formations
  du même bloc), un support (son lecteur), une étape (sa description du panel, « Validée par » sur
  l'étape de validation, ses supports). Grande fenêtre (980 px), plein écran sous 760 px, ✕ et Échap.
  **Supports** : rangés dans le cockpit (`for_manuel_formation.supports`, JSON `[{url, titre, etape}]`,
  https, vingt au plus, `etape` = index de l'étape ou null pour la formation entière), plus les
  ressources du panel rattachées à ses compétences et leur lien de support. Lecteurs : vidéos (comme les
  procédures), PDF (cadre + « Ouvrir en plein écran », l'iPad n'affiche qu'une page dans un cadre),
  Google Docs / Slides / Sheets et fichiers Drive en aperçu (`/preview` : le document doit être partagé
  à « toute personne disposant du lien »), autre adresse = un bouton « Ouvrir ». Ajout et retrait par un
  consultant (hors mode tablette) : « Matériel didactique », adresse, titre, étape. La fiche du
  référentiel (`#/formations/FO-xx`) ne change pas.
- **Vidéos** : en tête de la procédure, avant son texte. Celles ajoutées dans le cockpit (adresse +
  titre, dix au plus, https seulement) puis celles que le panel cite déjà (liens du contenu et des
  sections, pièces jointes vidéo). Lues dans la page : YouTube (youtube-nocookie), Vimeo (avec le
  hachage d'une vidéo non répertoriée), Loom, fichiers .mp4/.webm/.mov ; Google Drive seulement si on
  l'ajoute comme vidéo (un lien Drive du texte peut être un PDF). Le cadre est construit depuis
  l'**identifiant** extrait par expression régulière, jamais depuis l'adresse brute. Une page ne se
  redessine pas sous une vidéo en cours (cadre touché, fichier qui joue) : ce qui arrive pendant ce
  temps se dessine quand on la quitte. Les champs d'ajout ne redessinent pas la page (`data-vinput`).
- **Mode tablette** (`?tablette=1`, l'icône du manifeste) : ni barre latérale, ni « Rafraîchir » (une
  relecture complète du panel est un geste de consultant), ni réglages (partie, vidéos) ; texte de
  lecture à 18 px, colonne de 860 px, sections aérées.
- **Toutes les vues sur écran tactile** (`@media (pointer: coarse)`) : boutons, onglets, liens du fil
  d'Ariane, entrées du menu, lignes de l'arbre des postes et des compétences à 44 px ; puces-liens à
  40 px ; champs à 16 px (sinon l'iPad zoome). Contrôlé sur 14 vues à 1180 × 820, 1024 × 768,
  820 × 1180 et 768 × 1024 en tactile : aucun chevauchement, aucune cible sous 40 px, aucun
  débordement horizontal.
- Routes : `GET /formation/manuel` → `{parties[], procedures{id: {partie, videos[{url, titre}], majLe}}, formationsDefaut{FO: partie}, formations{FO: partie}}` ;
  `PATCH /formation/manuel/formation/{FO} {partie?: cle | null, supports?: [{url, titre, etape}]}` (null = répartition par défaut ; clé absente = inchangée) ;
  `PATCH /formation/manuel/procedure/{id} {partie?: cle | null, videos?: [{url, titre}]}` (clé absente =
  inchangée ; partie inconnue ou adresse refusée = 422).
- Traductions : `lang_code` n'est pas appliqué par le panel aujourd'hui ; le module lit le français.

## Standards (SOP) — les SOP du réseau en FR et en NL (06/11/2026)

Les 25 SOP du Drive « L’Atelier Halle — SOP — dernières versions retrouvées » sont reprises **en entier** et rangées
dans **nos tables** (`formation/src/sop.php` : `for_sop`, `for_sop_version`, `for_sop_suivi`, `for_sop_personne`, créées et
remplies au premier appel depuis `formation/data/formation/sops/*.json`). Nos bases sont la source, le Drive l’archive.
Chaque SOP existe en français et en néerlandais (la langue d’origine fait foi, l’autre est traduite à la reprise,
« à relire » jusqu’à relecture). Maquettes validées : `formation/docs/maquettes/formation/` ; relevé de la reprise (corrections,
points à confirmer) : `formation/data/formation/REPRISE.md`.

| Où | Ce qu’on y trouve |
|---|---|
| Barre latérale › **Standards (SOP)** › *Les SOP du réseau* (`#/sop`) | les SOP par famille (01 Magasin et vente, 02 Cuisson et production, 03 Nettoyage et fermeture, 04 Fiches de référence), FR/NL, compétence, partie du manuel, progression du réseau |
| une SOP (`#/sop/{id}`) | les étapes FR et NL côte à côte (ou une langue), photos, PDF FR et NL, **partie du manuel** (réglable, sinon déduite : ouverture → Ouverture, le reste → Opérationnel), l’équipe d’un magasin face à elle, points critiques, quiz, versions, relevé de la reprise |
| *Compétences et SOP* (`#/sopcomp`) | réseau × compétence, magasin × personne, ce que la responsable doit voir faire, réglages de l’équipe (postes, langue, qui valide), le fil |
| *Rédaction et versions* (`#/sopred`, `#/sop/{id}/editer`) | marquer une langue relue, rattacher une **compétence du panel** (`GET /competencies`), statut, nouvelle SOP ; l’éditeur FR/NL publie une nouvelle version (précision, ou « le geste change » : les personnes validées repassent à revoir) |
| ~~**Manuel opératoire** › chaque partie~~ | jusqu’au lot 6, un bloc *Standards (SOP)* dans chaque partie du Manuel en ligne ; depuis, les SOP d’une phase se lisent dans Manuel du réseau › *Par phase* (§ Lot 6) |
| **Tablette du poste** `formation/sop/tablette.html?shop=&poste=&langue=` | l’onglet SOP de l’app Cuisine y mène. Depuis le lot 5 (voir « Tablettes des magasins ») le **PIN du magasin** ouvre d’abord l’appareil, une fois ; puis son nom, son PIN (vérifié au panel, `GET /shops/{id}/employees`, comme les checklists), le pas à pas, le quiz ; la **responsable du magasin** valide « vu faire » avec son PIN |

**Compétences** : une compétence est acquise quand chacune de ses SOP publiées (pour les postes de la personne) a été vue
faire à la version en vigueur ; elle est alors **cochée au panel** pour la personne (`PUT /employees/{id}/competencies`,
le même appel que « valider la compétence » de l’écran Équipes, relu puis journalisé). Un refus du panel est dit sur la
tablette ; la validation « vu faire » reste enregistrée.

Les écrans SOP vivent dans `formation/public/formation/formation-sop.js` (chargé avant `formation.js`, qui l’appelle par ses
accroches : `NAV`, `ICONES`, `ECRANS`, `apres()`, l’accueil et chaque partie du manuel) et `sop/sop.css` ; ils
s’affichent même quand le référentiel du panel est illisible. Routes : `shared/docs/contrat-api.md` § Formation · Standards (SOP).

## Manuel du réseau — fusion du 06/11/2026

Le Manuel opératoire, les SOP et les guides parlaient du même métier dans trois classements. Décisions du client
(`formation/docs/maquettes/fusion-manuel/PLAN.md`, validées le 06/11/2026) :

1. **Colonne vertébrale** : les 8 domaines D1–D8 du référentiel v25 (`shared/src/data/referentiel_v25.json`, clé `manuel`)
   et leurs 36 sous-catégories. La **phase** (les quatre parties du Manuel opératoire : pré-ouverture, ouverture,
   opérationnel, formation continue) et le **poste** (P1–P12 du v25) sont des étiquettes : les vues « par phase » et
   « par poste » se calculent, rien n'y est saisi.
2. **Éditeur unique** : ce module. Le CRM lit `GET /formation/ref` (`nl_cockpit_get`) et ne garde que ce qui est
   propre à un dossier candidat.
3. **Clé des compétences** : le code `C-…` du v25 (56 codes). Le panel TF Buddy garde l'état par employé ; chaque
   code est relié à UNE compétence du panel, et le « vu faire » coche celle-là.

**Code** : `formation/src/referentiel.php` (fonctions `rf*`, chargé après `formation/src/sop.php`, `ensureReferentiel()` appelé par
l'installeur après `ensureSop()`). Écrans : `formation/public/formation/formation-sop.js` (bloc « Manuel du réseau ») et
`formation/public/formation/sop/ref.css`. Tablette : `formation/public/formation/sop/tablette.js` (« Ma journée »).

**Tables** (créées au premier appel, `CREATE TABLE IF NOT EXISTS`) :

| Table | Contenu |
|---|---|
| `for_ref_domaine` | les 8 domaines : code, rang, libellés FR et NL, `nl_relu` |
| `for_ref_souscat` | les 36 sous-catégories (`cle` = « D5.3 », rang dans l'ordre du v25), description, compétences, formations et checklists du v25 (JSON) ; semées une fois (`INSERT IGNORE`), jamais réécrites par le semis |
| `for_ref_corresp` | code `C-…` → compétence du panel : `etat` `valide` (choisie par une personne), `certain` (proposée sans ambiguïté), `propose` (à trancher, jamais utilisée pour cocher), `aucun` ; score, trois meilleures propositions |
| `for_sop` (+ colonnes) | `souscat`, `phases`, `postes`, `competences`, `formations`, `checklists` (listes JSON) |

**Libellés NL** des domaines, sous-catégories, postes et phases : fournis le 06/11/2026, **à relire** (traduction de
travail). Une sous-catégorie dont le NL est enregistré dans le Classeur passe « relue ».

**Classement initial** : les 25 SOP reçoivent une fois le classement du contrat de la fusion (sous-catégorie,
phases, postes, compétences, formations, checklists ; constante `RF_CLASSEMENT_2026_11`), seulement celles qui n'ont
pas encore de sous-catégorie ; drapeau `rfClassement_2026_11` dans `ceo_app_setting`.

**Correspondance des compétences** : proposée automatiquement depuis les compétences du panel (`GET /competencies`,
même lecture que le module, gardée un jour) — noms ramenés à leurs mots (sans accents ni casse, mots vides retirés),
coefficient de Dice entre les mots du code et du nom v25 et ceux du nom du panel. `certain` seulement sans
ambiguïté : meilleur score ≥ 0,75, avec 0,25 d'avance sur le deuxième, et aucun autre code n'a un score aussi haut
sur la même compétence du panel (ni ne l'a déjà validée). Sinon `propose` avec les trois meilleures, ou `aucun`.
Une ligne tranchée par une personne (`valide`, ou `aucun` choisi) n'est jamais réécrite. La première lecture de
l'écran Compétences lance la proposition quand la table est vide.

**« Vu faire »** : quand la responsable valide une SOP, chaque code `C-…` de la SOP est évalué pour la personne —
acquis quand chacune des SOP publiées qui portent ce code et la concernent (un de ses postes v25, ou commencée) a été
vue faire à la version en vigueur. Acquis et relié au panel (`valide` ou `certain`), il est coché au panel
(`foCocherPanel` : `PUT /employees/{id}/competencies`, relu, journalisé). Repli : une SOP sans aucun code relié au
panel garde l'ancienne règle (la compétence du panel rattachée dans Rédaction, `competence_id`).

**Postes d'une personne** : la tablette connaît ses postes de tablette (vente, cuisson, production, nettoyage) ; ils
se traduisent en postes v25 (`RF_POSTES_PERSONNE` : vente → P3, cuisson et production → P1) et une personne qui
valide « vu faire » tient aussi P4, P5, P8. Une SOP sans postes v25 garde l'ancienne règle (son poste de tablette).

**Brouillons** : une SOP reprise du Manuel opératoire du CRM arrive au statut `brouillon` (FR seul, le NL à écrire) :
ni sur la tablette, ni dans le Manuel imprimé (Par phase les montre, marqués « Brouillon »). Rédaction › Statut la fait
passer « à valider » puis « publiée ».

| Où | Ce qu'on y trouve |
|---|---|
| Barre latérale › **Manuel du réseau** › *Classeur* (`#/rfclasseur/D5`) | les 8 domaines (standards, FO, compétences, checklists), le tableau du domaine (sous-catégorie, standards, formations, compétences, checklists, phases ; « aucun standard », compétence sans standard, code cité mais non décrit), la chaîne de chaque standard (standard → formation → compétence et sa compétence du panel → contrôle), les standards à classer ; « Modifier » une sous-catégorie (NL, description) ; « Reprendre le Manuel du CRM » |
| *Par phase* (`#/rfphase/preouverture`) | pour la phase : les standards à appliquer (par domaine), les formations à apprendre (celles des standards et celles que le Manuel opératoire range dans cette partie), les compétences à prouver |
| *Par poste* (`#/rfposte/P3/operationnel`) | la matrice P1–P12 × phases : standards du poste et de la phase, formations (des standards, et celles que le v25 attend pour ce poste dans cette partie), compétences ; un clic détaille la cellule |
| *Standards* (`#/sop`) | l'écran des SOP (sous-catégorie ou « à classer » sur chaque carte) ; la fiche gagne le bloc **Classement** (sous-catégorie, phases, postes, compétences, formations, checklists ; propositions de la sous-catégorie) |
| *Compétences* (`#/sopcomp`) | onglet « Correspondance avec le panel » : couverture, filtres, chaque code avec ses propositions à trancher en un clic, une autre compétence du panel, ou « Aucune » ; les compétences du panel sans code. Onglet « Acquisition en magasin » (`#/sopcomp/magasins`) : l'ancien écran (réseau, magasin, équipe, fil) |
| *Rédaction* (`#/sopred`) | inchangée (statut `brouillon` en plus) |
| **Tablette du poste** › *Ma journée* | une fois identifiée, les standards de la personne rangés par moment (ouverture, journée, après-midi, fermeture, autres), avec leur état (à lire, lu, quiz réussi, vu faire, à revoir) ; « Toutes les SOP » garde la liste d'avant |

**Reprise du Manuel opératoire du CRM** (`POST /formation/ref/importer-crm`, bouton du Classeur) : quand la table
`crm_mo_procedures` existe dans la base (même base en production), chaque procédure devient une SOP `brouillon`
(id `crm-<id>`, source `crm:<id>`, idempotent), sauf AC-01, AC-02, AC-03 (les checklists des SOP d'ouverture et de
fermeture). Chapitre → sous-catégorie par son nom (mêmes mots, sinon le meilleur recouvrement s'il est unique) ;
postes vente → P3, production → P1, traiteur → P2, responsable → P8 ; partie → phase ; moment avant → ouverture,
service et rush → journée, fermeture → fermeture ; étapes → une section « Étapes » (titre, consigne, point critique) ;
formations des étapes et de la procédure → formations ; compétence `C-…` reconnue → compétences. Les photos restent
dans le CRM (comptées dans le bilan, notées sur la SOP) ; les vidéos sont notées dans le relevé.

**Essais locaux** : `formation/tests/formation/faux_panel.php` imite les routes du panel que le module appelle (107
compétences et trois personnes FICTIVES, `formation/tests/formation/fixtures/faux_panel.json`) :
`php -S 127.0.0.1:8191 tests/formation/faux_panel.php`, puis le cockpit avec `PANEL_API_BASE=http://127.0.0.1:8191
PANEL_API_PHONE=essai PANEL_API_PASSWORD=essai` (sans réglage `panelApi` en base, qui primerait).

**Reste à décider** : six codes cités par les sous-catégories du v25 n'ont pas de ligne dans sa feuille des
compétences (`C-ID.ADN`, `C-ID.FB`, `C-ID.MO`, `C-MKT.Digital`, `C-MKT.Local`, `C-MKT.Saisons`) : affichés en
pointillés dans le Classeur, refusés sur un standard tant qu'ils ne sont pas décrits. L'onglet « Acquisition en
magasin » compte encore par l'ancienne compétence du panel de chaque SOP.

Routes : `shared/docs/contrat-api.md` § Formation · Manuel du réseau.

## Tablettes des magasins — une seule tablette par magasin (lot 5 de la fusion, 06/11/2026)

Décision du client : la tablette du **Cockpit** (`formation/public/formation/sop/tablette.html`) devient la seule. L’ancienne
tablette du CRM (`/crm/manuel/`, PIN du magasin, plan de la journée) renvoie ici (CRM : page « La tablette du magasin
a déménagé », `GET /mo/demenage`, plus aucune session ouverte là-bas).

- **Deux PIN** : le **PIN du magasin** (6 chiffres, un par tablette, ni `000000` ni une suite) ouvre l’APPAREIL, une
  fois ; la session est gardée sur l’appareil (jeton aléatoire dans `localStorage` `foTablette`, envoyé en en-tête
  `X-Tablette`, et cookie `ceo_tablette` HttpOnly, SameSite=Lax, 400 jours, chemin = le dossier de l’API). Ensuite,
  comme avant, le **PIN de l’employé** (panel) l’identifie et signe : lu, quiz, « vu faire » validé par la
  responsable, « Ma journée ».
- **Le magasin vient de la session** de l’appareil : `?shop=` ne fait plus que pré-choisir le magasin à l’écran du
  PIN (son nom s’affiche s’il a une tablette active). Le lien de l’app Cuisine (`?shop=…&poste=…&langue=…`) marche
  toujours : `poste` et `langue` gardent leur rôle ; si l’appareil est déjà ouvert pour un autre magasin, la tablette
  le dit (bandeau) et reste sur le sien. Un jeton d’employé ne vaut que sur une tablette de son magasin.
- **Essais du PIN du magasin limités** (table `for_tablette_essai`, adresse IP hachée avec le secret du cockpit) :
  5 erreurs par adresse en 15 minutes, puis 10 erreurs en tout par heure ou 50 par jour suspendent les essais
  (429 ; noté une fois par heure au journal) ; un refus attend 0,4 s. Une session déjà ouverte n’est pas touchée.
  Jamais de PIN ni de jeton dans le journal ; le jeton n’est gardé qu’haché (sha256).
- **Gestion** : barre latérale › Manuel du réseau › **Tablettes** (`#/tablettes`, `formation-sop.js`, styles
  `sop/tablettes.css`) — l’adresse de la tablette (⧉ copier), « ＋ Tablette de magasin » (nom, boutique du panel),
  puis par tablette : nom et boutique (enregistrés au départ du champ), PIN, « ⧉ Copier adresse + PIN » (l’adresse
  porte `?shop=`), « ↻ Nouveau PIN » (tous ses appareils sont déconnectés), appareils connectés (« Déconnecter »),
  gestes du jour sur la tablette, « Archiver » (appareils déconnectés, le PIN n’ouvre plus rien ; « ↺ Réactiver »
  garde le même PIN). Signalés : « Sans boutique » (la tablette s’ouvre mais ne montre rien), « Même boutique qu’une
  autre tablette ». Pas de gestion en mode tablette.
- **Code de gestion (lot 6, décision du client)** : en production l’API n’exige pas de connexion (`shared/bin/deploy.sh`
  écrit `auth => false`) et la liste porte les PIN ; les routes de gestion (`/formation/tablettes*` : liste, créer,
  renommer, nouveau PIN, déconnecter, archiver, reprise du CRM) exigent donc le **code de gestion**, envoyé dans
  l’en-tête `X-Code-Gestion` et comparé à temps constant (deux HMAC de même longueur) à la clé de configuration —
  variable d’environnement `TABLETTES_CODE`, puis `config/config.php › tablettesCode` (écrite par `shared/bin/deploy.sh`
  d’après le secret GitHub `TABLETTES_CODE` ou le fichier privé `/var/lib/consulant_bo/prive/tablettes_code` ; voir
  `shared/docs/DEPLOIEMENT.md`). Code non configuré : **gestion ouverte, sans code** (décision du client du 06/11/2026 :
  « laisse la tablette ouverte sans code » ; elle était fermée avant). Un code posé plus tard la referme derrière lui. Essais limités comme le PIN du magasin, dans une table à part (`for_tablette_gestion_essai`, adresse
  IP hachée) : 5 codes faux par adresse en 15 minutes, puis 10 en tout par heure ou 50 par jour suspendent la gestion
  (429, même avec le bon code) ; un refus attend 0,4 s ; jamais de code dans le journal. L’écran Tablettes demande le
  code (champ masqué, « Ouvrir la gestion »), le garde dans l’onglet seulement (`sessionStorage` `fm.tablettes.code`,
  « Fermer la gestion » l’oublie), dit clairement un refus (code refusé, trop d’essais, gestion fermée) et redemande.
  Les routes de la tablette elle-même (ouvrir l’appareil par le PIN du magasin, état, fermer, puis
  `/formation/sop/tablette/*`) ne changent pas.
- **Reprise des magasins du CRM** (même base) : chaque ligne de `crm_mo_magasins` devient une tablette ici, une fois
  (`crm_id` unique), avec la boutique (`store_id` = `shops.id`) et le **même PIN** quand il est lisible et libre — les
  équipes n’ont rien à changer ; sinon un PIN neuf, dit dans le bilan (réglage `tabRepriseCrm`, carte « Reprise du
  Manuel du CRM » de l’écran, journal sans PIN). Lancée par l’installeur (`ensureTablettes`), à chaque lecture de
  l’écran et par « Reprendre les magasins du CRM ». Les appareils ouverts au CRM ne sont pas repris (autre adresse) :
  la tablette retape le PIN du magasin une fois.
- **Code** : `formation/src/tablettes.php` (fonctions `tab*`, chargé après `formation/src/referentiel.php`) ; la garde des routes de la
  tablette est dans `sopRoute` (`tabGarde`), le magasin dans `foShopTablette`, le jeton dans `foJetonTablette`
  (`formation/src/sop.php`). Écran du PIN : `tablette.js` (`vuePinMagasin`, FR | NL, pavé et clavier), styles
  `sop/tablette-magasin.css`.

| Table | Contenu |
|---|---|
| `for_tablette_magasin` | une tablette : `nom`, `shop_id` (boutique du panel), `pin` (6 chiffres, unique), `pin_le`, `archive`, `crm_id` (magasin du CRM repris), `cree_le`, `cree_par`, `maj_le` |
| `for_tablette_acces` | un appareil ouvert : `magasin_id`, `appareil` (d’après le navigateur), `jeton_hash` (sha256), `cree_le`, `vu_le`, `revoque` |
| `for_tablette_essai` | un essai de PIN du magasin : `ip_hash`, `ok`, `cree_le` (purgé après 7 jours) |
| `for_tablette_gestion_essai` | un code de gestion faux (lot 6) : `ip_hash`, `cree_le` (purgé après 7 jours) |

Routes : `shared/docs/contrat-api.md` § Formation · Tablettes des magasins.


### Les deux guides édités dans le Cockpit (lot 4b, 06/11/2026)

Le Guide pré-ouverture et le Guide des formations et compétences s'éditaient dans le CRM (écran Guides). Ils
s'éditent désormais ici ; le CRM les lit dans `GET /formation/ref` (`preouverture`, `blocs`, `poles`) pour son écran
Guides (en lecture, « Modifier dans le Cockpit ↗ »), l'application des formateurs, l'attestation, le rapport et les
documents qu'il génère (Guide pré-ouverture : `data-guide` ; Guide des formations : `data-formation`). Ce qui est
propre à un dossier candidat reste au CRM : dates du countdown, formateurs désignés, validations et signatures,
attestation, pack de signature, renouvellements faits.

**Code** : `formation/src/referentiel_guides.php` (fonctions `rg*`, `ensureRefGuides()` appelée par `ensureReferentiel()`).
Écrans : `formation/public/formation/formation-sop.js` (bloc « les deux guides ») et `formation/public/formation/sop/ref.css` (`rf-g*`).

| Table / réglage | Contenu |
|---|---|
| `for_ref_po_section` | sections du Guide pré-ouverture : `cle`, `rang`, `type` (`points` / `contacts`), titre `fr` / `nl`, `intro_fr` / `intro_nl` |
| `for_ref_po_point` | leurs points (clé `section` + `cle`) : `rang`, libellé `fr` / `nl`, `qui`, `j` (jours avant l'ouverture, NULL = sans date), `preuve_fr` / `preuve_nl` |
| `for_ref_bloc` | les 11 blocs : `n`, titre, `role` / `role_nl`, `fo`, `heures` (et `heures_semis`, celles du départ) |
| `for_ref_item` | leurs points : `id` (code `C-…` ou `FO-…`, comparé à l'octet près), `bloc`, `rang`, libellés et descriptions FR/NL, `fo`, `phase` (`pre`/`ouv`/`con`), `bloq`, `poles`, critère accepté (`critere_fr`/`_nl`, `critere_accepte`) et proposé (`critere_prop_fr`/`_nl`), `renouvellement`, `heures`, `fiche`, `fiche_nom`, `video`, `profils` (JSON), `semis` (valeurs du départ, JSON) |
| `ceo_app_setting` › `rfPoles` | noms des 5 pôles FR/NL et repère du réseau (`{fr, nl, repere, le, par}`) |
| `ceo_app_setting` › `rfGuidesReprise_2026_11` | bilan de la reprise des réglages du CRM (fait une fois) |

**Semis** : `formation/data/formation/guides/preouverture.json` et `formations.json`, recopiés du CRM par
`php tools/formation/guides_depuis_crm.php <atelier-espace-candidat>/app/crm/api/lib` (les fichiers du CRM ne sont pas
lisibles d'ici en production) : `GD_SECTIONS_DEFAUT`, `formation_blocs.php`, les critères proposés de
`formation_criteres.php`, `FMT_HEURES_DEFAUT`, `FMT_POLES_DEFAUT`. Posés quand les tables sont vides (une écriture
refuse un guide vide ; un point retiré n'est jamais remis).

**Reprise UNE fois des réglages du CRM** (`crm_settings`, même base en production ; drapeau
`rfGuidesReprise_2026_11`) : `guide_preouverture` (le guide entier, s'il passe les règles du contrat), `formation_referentiel`
(par compétence : phase, bloquante, pôles, critère accepté `crit`/`critNl`, renouvellement, heures, fiche, nom de la
fiche, vidéo, profils), `formation_blocs_heures`, `formation_poles` (l'ancien 5e pôle « Autonomie » suit le défaut,
comme dans le CRM), `formation_repere`. Sans `crm_settings` dans la base, le contenu de départ sert. Essai local du
06/11/2026 : réglages fabriqués par les routes du CRM, repris à l'identique (guide, 45 points, heures, pôles, repère).

| Où | Ce qu'on y trouve |
|---|---|
| **Manuel du réseau** › *Pré-ouverture* (`#/rfpre`) | FR \| NL ; les sections (glisser par ⋮⋮ ou flèches, ajouter, supprimer) ; la section choisie : titre, type, introduction, ses points (libellé, qui, échéance J-, preuve ; glisser, flèches, retirer, ajouter) ; « Enregistrer le guide » envoie tout le guide (`PUT /formation/ref/preouverture`), « Annuler » repart du serveur ; « N sans NL » compte les libellés néerlandais manquants |
| *Formations et compétences* (`#/rfform/<n>/<id>`) | recherche dans les 45 points ; chiffres clés (heures, bloquants, critères proposés, repère) ; « Les 5 pôles » (noms FR/NL, repère) ; les 11 blocs (heures, critères proposés) ; le bloc : « Modifier le bloc » (titres, rôles, FO, heures), « Accepter les N critères proposés », ses points (glisser ou flèches pour ordonner, « Ajouter un point ») ; la fiche du point : libellés et descriptions FR/NL, « Réussi si… » (« Accepter la proposition », « Revenir à la proposition »), phase, bloquante, 5 pôles, renouvellement, heures, FO, bloc, fiche, vidéo, profils, « Valeurs de départ », « Retirer le point » |

Au-delà de 1640 px les blocs, le tableau et la fiche sont côte à côte ; en dessous, les blocs passent au-dessus, en
grille ; sous 1100 px tout s'empile.

## Lot 6 — retrait des doublons (06/11/2026)

Dernière passe de la fusion (`formation/docs/maquettes/fusion-manuel/PLAN.md`, lot 6) : rien n'est retiré sans remplaçant.

**Le « Manuel en ligne » (`#/manuel`) quitte le module.** Il relisait les procédures du panel TF Buddy en quatre parties,
ce que le Manuel du réseau fait désormais sur nos propres standards. Avant de le retirer :

- **Reprise des procédures du panel** dans le référentiel : `POST /formation/ref/importer-panel` (`wr_rf_importer_panel`,
  `formation/src/referentiel.php`), bouton « Reprendre les procédures du panel » du Classeur, à côté de « Reprendre le Manuel du
  CRM ». Chaque procédure (`GET /operational-procedures`, puis lue comme la page du manuel : `fmProcedureLue`,
  `formation/src/formation.php`, la lecture de `GET /formation/procedure`) devient une SOP **brouillon** : id `panel-<id>`, source
  `panel:<id>`, code `TFB-<id>` (le code que le CRM lui donnait). Pas reprise quand elle est déjà un standard : déjà
  reprise, reprise par le Manuel du CRM (code `TFB-<id>`), ou une SOP de même titre (mêmes mots : « Ouverture du magasin
  et des comptoirs » ne double pas SOP-WKL-001). Une étape par section du panel qui a un contenu (le HTML de l'éditeur du
  panel ramené à du texte ; une section vide ou à « 1 » est sautée), l'objectif = sa description ; phase = la partie
  réglée dans le cockpit, sinon déduite comme le faisait l'écran ; sous-catégorie déduite par le nom de la sous-catégorie
  puis de la catégorie du panel (`rfSouscatParNom`), sinon vide et **signalée** (« à classer depuis leur fiche ») ;
  famille et poste de tablette déduits de la catégorie (nettoyage / hygiène → 03, cuisson / production → 02, sinon 01) ;
  pièces jointes du panel et vidéos réglées notées dans les remarques. Bilan à l'écran (reprises, déjà là, illisibles,
  à classer) et au journal. Idempotent. Essai : faux panel (`formation/tests/formation/faux_panel.php`, cinq procédures FICTIVES).
- Puis l'entrée de menu « Manuel opératoire › Manuel en ligne » disparaît, et les anciennes adresses mènent ailleurs
  (`ancienManuel`, `formation.js` ; l'adresse est remplacée, `?tablette=1` et `?embed=1` restent).

| Ce que le Manuel en ligne offrait | Ce qu'il est devenu |
|---|---|
| Accueil `#/manuel` (les quatre parties) | → **Classeur** (`#/rfclasseur`) ; les quatre parties = les quatre phases de **Par phase** |
| Une partie `#/manuel/partie/{cle}` : procédures, SOP, formations FO de la partie | → `#/rfphase/{cle}` : les standards de la phase (« À appliquer », les SOP comprises, brouillons repris du panel compris), les formations (« À apprendre » : celles des standards et la répartition des FO par partie, inchangée), les compétences |
| « Par poste » d'Opérationnel, `#/manuel/poste/{p}/{n}` | → `#/postes/{p}/{n}` (Référentiel › Postes & sous-postes : mêmes niveaux et compétences, fiches PDF du poste et du niveau) ; les postes v25 se lisent dans **Par poste** |
| Une compétence `#/manuel/competence/{id}` | → `#/competences/{id}` (Référentiel › Compétences) |
| Une procédure `#/manuel/procedure/{id}` : lecture, PDF, partie du manuel, vidéos | → `#/procedures/{id}` (Référentiel › Procédures : la même lecture, le PDF du panel, la partie du manuel et les vidéos, réglables) ; et, reprise, un standard brouillon `panel-<id>` |
| La fiche à lire d'une formation `#/manuel/formation/FO-xx` (programme, matériel didactique, fenêtres de détail, « Imprimer ») | **gardée** et rattachée au Manuel du réseau : fil d'Ariane « Manuel du réseau › <phase> », les formations de Par phase et de Par poste y mènent d'un clic ; l'ancien lien « Guide › » du CRM (`?tablette=1#/manuel/formation/FO-xx`) marche toujours |
| Réglage « Partie du manuel » d'une procédure, d'une formation ; vidéos ; supports | **gardés** (page d'une procédure du référentiel, fiche d'une formation) ; les liens de la partie mènent à Par phase |
| Recherche plein texte (compétences, procédures du panel) | Référentiel › Compétences et Procédures (recherche), Standards (recherche des SOP) |
| Mode tablette (`?tablette=1`, sans barre latérale, cibles agrandies, sans réglages) | **gardé** et rattaché au Manuel du réseau : bouton « Mode tablette » sur le Classeur, Par phase, Par poste, Standards et la fiche d'une formation ; en tablette, un sélecteur de la barre supérieure (Classeur · Par phase · Par poste · Standards) remplace la barre latérale ; sans adresse, la tablette s'ouvre sur le Classeur (manifeste : « Manuel du réseau », `?tablette=1#/rfclasseur`). La tablette du **magasin** reste `sop/tablette.html` |
| PDF | le Manuel opératoire des SOP en PDF (`GET /formation/sop/manuel.pdf`, existait sans bouton) : « Manuel PDF FR / NL » du Classeur ; PDF d'une SOP (sa fiche), d'une procédure, d'un poste, d'un niveau (référentiel) inchangés |
| Rail du cockpit « Manuel opératoire ↗ » (`formation/?tablette=1#/manuel`) | « Manuel du réseau ↗ » (`formation/#/rfclasseur`) |

Code retiré de `formation.js` : accueil, parties, postes, compétences et procédures du manuel (et leurs styles :
`fm-parts`, `fm-part*`, `fm-parties*`, `fm-manuel-search`, cartes des postes) ; de `formation-sop.js` : les SOP d'une
partie (`sectionPartie`, `nbPartie`). **Gardé côté serveur** : `GET /formation/referentiel` et `GET /formation/procedure`
(le CRM les lit), `GET|PATCH /formation/manuel*` (réglages des parties, vidéos, supports).

**Côté CRM** (dépôt atelier-espace-candidat, même lot) : les routes d'écriture que son écran n'appelle plus (éditeur du
Manuel opératoire, réglages de la pré-ouverture et des compétences) répondent 410 « s'édite désormais dans le Cockpit
(Manuel du réseau) » ; les lectures restent. Son `CLAUDE.md` § Lot 6.

**Code de gestion des tablettes** (même lot) : § Tablettes des magasins.


## Portail de formation restructuré (06/11/2026)

Client : « le portail est très compliqué à comprendre ; le restructurer : 1. les formations (pré-ouverture, ouverture,
continue) ; les métiers sont des postes ; les compétences sont liées aux formations ; les SOP sont pour le manuel
opérationnel ». Maquette validée (`formation/docs/maquettes/portail-formation/`), puis : les 21 formations sans phase rangées
dans les phases nécessaires ; l'Ouverture = la période de lancement (six semaines avec le garant d'ouverture,
contrat article 4.5) avec le suivi des KPI et le développement commercial ; le Guide pré-ouverture en bloc « Démarches ».

- **Une seule chaîne**, en tête de chaque écran, toujours dans le même ordre : **Postes › Formations › Compétences ›
  Manuel opérationnel**. Chaque fiche renvoie aux trois autres.
- **Rail** (`window.FormationPortail.rail`, `portail.js`, lu par `formation.js`) : PORTAIL DE FORMATION — 1 Formations
  (`#/rfformations`) · 2 Postes (`#/rfmetiers`) · 3 Compétences (`#/rfcompetences`) · 4 Manuel opérationnel (le Classeur,
  `#/rfclasseur`) ; SUIVI — Suivi en magasin (`#/suivi`) ; RÉGLAGES — Tablettes,
  Rédaction des SOP, Données du panel (`#/rfdonnees` : les écrans d'avant — carte des métiers, postes et sous-postes,
  compétences, évaluations, procédures, base de connaissances, compétences produit, routes API —
  à leur adresse, inchangés). Accueil du module : `#/rfformations` (la tablette garde le Classeur). Les anciennes adresses
  marchent toutes ; une entrée reste allumée sur ses écrans voisins (Formations sur `#/rfpre`, Compétences sur `#/rfform`,
  Manuel sur `#/sop` et `#/rfphase`…).
- **La phase n'appartient qu'aux formations** : Pré-ouverture (`pre`) · Ouverture (`ouv`) · Formation continue (`con`) ;
  une formation peut être dans plusieurs phases (apprise avant, recyclée ensuite). Table `for_ref_formation` (code,
  `phases` JSON, `maj_le`, `maj_par`), posée une fois par `RF_FORMATIONS_PHASES_2026_11` (INSERT IGNORE : jamais
  réécrite) : 32 phases viennent des blocs du Guide des formations, 21 formations hors blocs rangées le 06/11/2026
  (pré-ouverture : FO-03, 04, 14, 17, 26, 34, 46, 47, 53 ; continue : FO-03, 15, 17, 21, 22, 23, 28, 39, 40, 42, 44, 48,
  49, 50) ; l'Ouverture reçoit aussi FO-05 (suivi des KPI), FO-15, FO-43, FO-45 (développement commercial). Total :
  31 pré-ouverture, 7 ouverture, 24 continue. Libellés et descriptions : `RF_PHASES_FORMATION` (NL à relire). Les
  standards gardent leurs phases d'avant dans les données (la tablette, le CRM) mais le portail ne les classe plus que
  par domaine et par moment de la journée.
- **Formations** (`#/rfformations[/pre|ouv|con][/FO-xx]`) : trois cartes de phase (nombre, sous-titre), en Pré-ouverture
  les onglets « Formations · N » / « Démarches · N » (`#/rfformations/pre/demarches` : les sections et points du Guide
  pré-ouverture, J-, qui, preuve ; « Modifier le guide » → `#/rfpre`), en Ouverture la carte « Période de lancement »
  (mise en route, suivi des KPI, développement commercial). Liste par famille (`RF_FAMILLES_FORMATION` : Franchise &
  gestion · Production · Vente & développement commercial · Traiteur & snacking · Hygiène & réglementation ·
  Encadrement), colonnes fixes : code · formation (« aussi continue ») · les 12 postes (plein = obligatoire, contour =
  recommandée, d'après `attendu` du v25) · compétences · SOP · fréquence ; filtre par groupe de postes, recherche. Fiche :
  phases en trois boutons (un clic ajoute ou retire, `PUT /formation/ref/formations/{code}`), pour qui, ce qu'on apprend
  (compétences et leur compétence du panel), dans le manuel (SOP), évaluation au panel (les évaluations `[FO-xx]`).
  Sans formation choisie : le résumé de la phase (formations, compétences, SOP, obligatoires par groupe de postes).
- **Postes** (`#/rfmetiers[/Px]`) : les 12 postes du v25 en cinq groupes (Production, Vente, Traiteur, Encadrement,
  Franchisé) ; la fiche = le plan de formation en trois colonnes de phase (obligatoires d'abord), ses compétences (celles
  des formations obligatoires, « ● panel » / « ○ hors panel ») et son manuel (SOP publiées du poste, par moment).
- **Compétences** (`#/rfcompetences[/code]`, `#/rfcompetences/produit`) : les 56 compétences par famille, colonnes
  fixes code · compétence · formation · phases (celles de sa formation) · SOP · panel ; filtres Toutes · Sans SOP · Hors
  panel. Fiche : description, « réussi si » du bloc (bloquante, 5 pôles, renouvellement ; « Modifier le critère » →
  `#/rfform/<n>/<code>`), formation, pour qui, SOP, compétence du panel (réglée dans la fiche, voir « Correspondance dans la fiche »).
  Onglet « Compétences produit » = celles du panel.
- **API** : `GET /formation/ref` rend en plus, sur chaque formation, `phases`, `postes` (O / R), `famille`,
  `competences`, et `phasesFormation`, `famillesFormation` (contrat : `shared/docs/contrat-api.md`). Rien n'est retiré : le CRM
  lit comme avant.
- Fichiers : `formation/public/formation/portail.js` (chargé entre `formation-sop.js` et `formation.js`, il étend
  `window.FormationSop` comme les tablettes), `formation/public/formation/portail.css`.

## Parcours retiré (06/11/2026)

Client : « retirer tout ce qui a affaire à `#/parcours`, je ne vois pas la nécessité de l'avoir dans les modules ; il faut
effacer ». Retiré :
- **Écrans** : la page `public/formation/parcours/` (assistant, frise), l'écran *Parcours des équipes* (`#/parcours`, qui
  mène désormais à l'accueil du module), *Parcours en cours* du tableau de bord, les liens *Ouvrir un parcours* (fiche d'un
  poste hors panel, *Compétences des équipes*), l'entrée *Formation › Parcours compétences ↗* du rail du cockpit
  (`app.js`, `templates.js`).
- **Compétences des équipes** (`#/equipes`, la rubrique SUIVI du rail et la carte de *Données du panel*), retiré ensuite
  (client : « retirer ») : l'écran, ses gestes (valider une compétence pour une personne, affecter un poste ou un niveau) et
  leurs routes (`GET /formation/equipe`, `PUT|DELETE /formation/employe/{eid}/competences/{cid}`, `PUT
  /formation/employe/{eid}/poste`) → 404. Le tableau de bord ne renvoie plus vers lui (chiffre *Personnes actives* et
  alerte *sans poste* sans lien). Restent côté serveur : `ep_formation_equipe` (la carte des métiers compte les
  personnes), `fmRelireEmploye` / `fmPatchEmploye` (le « vu faire » de la tablette coche la compétence au panel), et
  l'équipe de la tablette (`/formation/sop/equipe`), qui n'a rien à voir.
- **API** : `GET /parcours/destinations`, `GET /parcours/candidats` (la lecture du CRM candidat), `GET /parcours`,
  `GET /parcours/liste`, `POST /parcours`, `PATCH /parcours/{id}[/etape/{FO}|/admission/{cle}]`,
  `POST /parcours/{id}/acquis/{cid}` → 404 « route inconnue ».
- **Code serveur** : `src/parcours.php` supprimé. Ce que d'autres écrans lisent passe dans **`formation/src/formation_postes.php`**
  (noms de fonctions inchangés, préfixe `pc`) : `GET /formation/carte` (carte des métiers, `pcCarte`, `pcMaitrises`),
  `GET /formation/v25` (référentiel v25, critères d'admission), `POST /formation/postes` (créer un poste du référentiel
  dans le panel). Tests : les vérifications du parcours retirées de `formation/bin/tests_formation.php` (102 ok).
- **Tables** : `ceo_parcours` et `ceo_parcours_etape` effacées UNE fois par l'installation qui suit la mise en ligne
  (`formationParcoursEffacer`, appelée par `ensureInstalled`) ; une table qui avait encore des lignes est d'abord gardée en
  JSON dans le réglage `parcours_sauvegarde_2026_11` (en production, le 06/11/2026 : un seul parcours, arrêté — il y sera gardé) ; bilan dans
  `parcours_efface_2026_11` et au journal (projet « Formation »).
- **Maquettes** : `docs/maquettes/parcours-competences/` supprimé.

## Correspondance dans la fiche, Suivi en magasin, tablettes sans code (06/11/2026)

Client : « Correspondance panel, Tablettes : est-ce nécessaire ? » puis « ok let's go, laisse la tablette ouverte sans code ».
- **Correspondance panel** quitte le rail. La compétence du panel TF Buddy d'un code C-… (celle que le « vu faire » de la
  tablette coche) se règle dans la **fiche de la compétence** (`#/rfcompetences/<code>`, bloc « Au panel TF Buddy »,
  `portail.js` `blocPanel`) : état (Validée · Certaine · À trancher · Aucune), « Confirmer » une certaine, jusqu'à trois
  propositions en un clic, une liste de toutes les compétences du panel par catégorie (« déjà C-… » quand une autre en
  porte une), « Aucune » (confirmation). Même route que le tableau (`PUT /formation/ref/correspondance/{code}
  {panelId}`) ; la correspondance est relue (`GET /formation/ref/correspondance`) à l'ouverture d'une fiche. Le tableau
  `#/sopcomp` reste (proposer pour tout le réseau, relire le panel, compétences du panel sans code), lié depuis le
  résumé de l'écran Compétences ; l'entrée Compétences du rail reste allumée dessus.
- **Suivi en magasin** (`#/suivi`, rubrique SUIVI du rail) = l'ancien onglet « Acquisition en magasin » de la
  correspondance (le réseau × compétence, qui a quoi par magasin, à voir faire, l'équipe, le fil). L'onglet de `#/sopcomp`
  y mène ; le chiffre « vues faire · réseau » des Standards aussi.
- **Tablettes** : la gestion est ouverte sans code tant qu'aucun code n'est configuré (voir § Tablettes). La liste rend
  `codeExige` ; sans code exigé, l'écran ne propose pas « Fermer la gestion ». `shared/bin/deploy.sh` : sans code, il note
  « gestion ouverte sans code » et attend 200 ; avec un code, 403 comme avant. ATTENTION : l'API du cockpit n'exige pas de
  connexion en production — sans code, qui connaît l'adresse lit et change les PIN des magasins.

## Deux menus : Formation et Opérationnel ; la tablette en trois onglets (06/11/2026)

Client : « la tablette doit être orientée opérationnel, donc les SOP : trois grands onglets, Ouverture · Journée de travail
(toutes les opérations du début à la fin : réception de marchandise, inventaires…) · Fermeture ; c'est le mode d'emploi
pour la tablette ; tout ce qui est formation reste dans Formation, tout ce qui est opérationnel, et les deux menus du rail ».
- **Rail** (`portail.js`) : FORMATION — Formations, Postes, Compétences, Suivi en magasin, Données du panel ;
  OPÉRATIONNEL — Ouverture, Journée de travail, Fermeture, La tablette (`#/operationnel/<moment>`), Tablettes des
  magasins, Rédaction des SOP (allumée aussi sur `#/sop`, le Classeur et ses vues). Une entrée du rail peut porter une
  sous-adresse (4e élément, `formation.js` `groupesPortail`). La chaîne en tête des écrans finit par « Opérationnel ».
- **Écran Opérationnel** (`ecranOperationnel`) : quatre cartes (Ouverture · Journée de travail · Fermeture, avec leur
  nombre de SOP, et « La tablette »). Un moment : les SOP en colonnes fixes (code · SOP · type · poste · étapes · moment),
  filtre par poste, recherche ; la journée se lit dans l'ordre (pendant la journée, l'après-midi, au besoin), ouverture et
  fermeture par poste. Le **moment** de chaque SOP se change sur sa ligne (`PATCH /formation/sop/fiche/{id} {moment}` :
  ouverture · journee · apres-midi · fermeture · null « au besoin », contrôlé et noté au journal). À droite, « Les
  opérations » du moment (`OPS_OP`, une proposition de départ) : chacune avec ses SOP, sinon « à rédiger » — la journée
  attend notamment la réception de marchandise et l'inventaire. « La tablette » : le mode d'emploi en cinq pas (ouvrir
  avec le PIN du magasin, choisir le moment, s'identifier, suivre la SOP, être vu faire), son adresse, les liens vers
  Tablettes des magasins, Suivi en magasin et Rédaction des SOP.
- **La tablette** (`sop/tablette.js`) : trois grands onglets Ouverture · Journée de travail · Fermeture (nombre de SOP
  dessous) et « Comment ça marche » (les cinq pas, la légende des états), FR | NL. L'onglet d'office suit l'heure (avant
  11 h ouverture, à partir de 17 h fermeture). Sans identification : filtre par poste ; identifiée : « Mes postes » (d'office)
  ou « Tout le magasin », avec l'état de chaque SOP. Les anciens onglets « Ma journée » / « Toutes les SOP » sont remplacés.

## Assistant de création des SOP, tablette ouverte, suivi retiré (06/11/2026)

Client : « je dois surtout avoir dans l'édition des SOP un assistant de création des SOP », « je dois pouvoir introduire
des photos » ; « effacer le suivi, je n'ai pas besoin du suivi pour les SOP » ; « la tablette doit être ouverte, et pour
tous les magasins la même chose ».
- **Assistant** (`assistant-sop.js`, `assistant-sop.css`, `#/sopnouvelle[/<moment>[/<titre>]]`) : cinq étapes — 1 Où et
  quand (moment = l'onglet de la tablette, poste, type, famille, code facultatif) · 2 Le sujet (titre FR exigé, NL
  facultatif, objectif, pour qui, durée, compétences C-… et formations FO) · 3 Les étapes (titre, texte, **photo** —
  réduite dans le navigateur à 1600 px JPEG puis `POST /formation/sop/photo` —, **vidéo** https YouTube / Vimeo / fichier,
  point critique, ↑ ↓ ×) · 4 Points critiques et quiz (questions, réponses, la bonne cochée) · 5 Relire et créer.
  À droite, l'aperçu « Sur la tablette ». Le brouillon est gardé dans l'onglet (`sessionStorage` `fm.sop.assistant`).
  « Créer la SOP » : `POST /formation/sop/fiche` avec `contenu` et `moment` (v1.0 « à valider », NL « à relire »), puis le
  classement (`PUT /formation/ref/standards/{id}`). Ensuite « Traduire et compléter » mène à l'éditeur (le NL est exigé
  pour publier). Entrées : Rédaction des SOP « ＋ Nouvelle SOP (assistant) » (« Création rapide » = l'ancienne SOP vide),
  Opérationnel « à rédiger › » d'une opération (moment et titre préremplis), « ＋ Nouvelle SOP pour ce moment », La
  tablette. Une photo envoyée vaut « u/<nom>.jpg » sur l'étape, gardée dans `public/uploads/sop/` (exclu du `rsync
  --delete`) et servie par `GET /formation/sop/photo/<nom>` ; la tablette, la fiche, l'éditeur et le PDF la lisent. La
  vidéo : intégrée sur la tablette (YouTube sans cookie, Vimeo), sinon un lien ; un lien sur la fiche et dans le PDF ;
  un champ dans l'éditeur complet.
- **Tablette ouverte et la même pour tous les magasins** (`sop/tablette.js`) : plus de PIN du magasin, plus
  d'identification ni de panneau « Qui lit ? » ; trois onglets, filtre par poste, la SOP pas à pas ; le quiz est un
  exercice corrigé par le serveur, rien n'est enregistré. « Comment ça marche » : quatre pas (moment, poste, SOP, quiz).
  Le portail : « Tablettes des magasins » quitte le rail et `#/tablettes` mène à « La tablette » ; le mode d'emploi du
  portail dit la même chose. Les routes de gestion des tablettes et de l'ancienne identification restent sur le serveur.
- **Suivi retiré du portail** : « Suivi en magasin » (`#/suivi`), l'onglet « Acquisition en magasin » de la
  correspondance, le chiffre « vues faire » des Standards, la carte « l'équipe face à cette SOP » de la fiche et le choix
  du magasin du portail. Les tables de suivi (`for_sop_suivi`…) restent en base.

## Lire une SOP sur la tablette : un assistant de tablette, frise verticale (06/11/2026)

- Client : « ceci doit être un assistant fait pour le travail sur tablette » (la lecture pas à pas avait une petite
  liste d'étapes en colonne et un pied coupé en bas de l'écran) ; deux versions montrées (frise horizontale, frise
  verticale), **la verticale retenue**.
- `sop/tablette.js` (`vueLecture`, `pas`, `allerA`) et `sop/tablette.css` (`.tb--pas`, `.tb-pas`, `.tb-frise`,
  `.tb-etape`, `.tb-pied`) : la page tient l'écran — en-tête (titre de la SOP, code, version), trait de progression,
  la frise à gauche (380 px), l'étape à droite, le pied sur toute la largeur ; seules la frise et l'étape défilent.
- **Frise** : une section = un intertitre (bordeaux pour celle de l'étape affichée) ; une étape = une ligne de 64 px,
  case numérotée de 44 px sur un fil et titre de l'étape (deux lignes au plus) ; vert ✓ = faite, bordeaux = affichée
  (ramenée au centre), point rouge = point critique ; un toucher va à l'étape.
- **L'étape** en grand : « Étape n / N · section », titre de 40 px, texte de 24 px (ou le point critique), la photo ou la
  vidéo à côté (dessous sous 1100 px) ; elle entre en glissant du côté où l'on va (sauf « réduire les animations »).
  En portrait (sous 980 px) la frise passe au-dessus de l'étape (30 % de l'écran).
- **Pied** : « ← Précédente » et « C'est fait · suivante → » (64 px), l'étape et le compte au centre ; à la dernière,
  « J'ai tout lu ✓ » (puis le quiz). **Balayer** l'étape vers la gauche = suivante (l'étape est faite), vers la droite =
  précédente ; un geste surtout vertical fait défiler le texte. Flèches ← → du clavier.

## Étape centrée avec sa photo, photos recadrées au format 4:3 (06/11/2026)

- Client : « revoir la mise en page du texte de la SOP elle-même (écran de droite), centré avec la photo ; dans
  l'éditeur, je dois pouvoir cropper et avoir un ratio fixe pour les photos importées ».
- **Tablette** (`sop/tablette.css`, `.tb-etape__in`) : le bloc de l'étape (texte et photo) est CENTRÉ dans l'écran de
  droite, en largeur et en hauteur ; une étape plus longue que l'écran défile depuis le haut (marge automatique dans un
  flex, jamais coupée). La photo vit dans un cadre FIXE 4:3, aussi grand que l'écran le permet ; une ancienne photo d'un
  autre format y tient entière, sur fond blanc. Sous 1100 px, la photo passe sous le texte.
- **Recadrer** (`recadrer.js`, `recadrer.css`, `window.FormationRecadrer.ouvrir(fichier)` → data URL ou `null`) : une
  fenêtre au cadre fixe 4:3, la photo le couvre toujours ; glisser pour la placer (souris, doigt), zoomer au curseur, à
  la molette ou à deux doigts, « Recentrer », grille des tiers ; « Utiliser cette photo » rend un JPEG de 1600 × 1200 au
  plus, jamais agrandi (la taille du résultat est affichée, en ambre sous 800 px : « photo de faible résolution »).
  Échap = Annuler, Entrée = Utiliser, flèches = déplacer.
- Elle s'ouvre à chaque photo importée : dans l'assistant de création (étape 3) et dans l'éditeur complet (le champ
  « photo (fichier) » est remplacé par « ＋ Photo » / « ↻ Changer » et « Retirer », aperçu 4:3). La photo recadrée part
  par `POST /formation/sop/photo` (« u/… » sur l'étape), comme avant.

## Lire une SOP sur la tablette : « une étape, une carte » (maquette A, 07/11/2026)

- Client (capture de la tablette en portrait) : « l'UX ne va vraiment pas — refais 3-4 maquettes », « ça doit être
  utilisable », « prends exemple sur les meilleures SOP disponibles sur internet ». Quatre maquettes
  (`formation/docs/maquettes/tablette-sop/` : A une étape = une carte, d'après SwipeGuide ; B guide illustré, d'après Dozuki et
  iFixit ; C checklist par section ; D mode poste), **A retenue**. Elle REMPLACE la frise verticale du 06/11/2026.
- `sop/tablette.js` (`vueLecture`, `sommaire`, `panneauAide`, `pas`, `allerA`) et `sop/tablette.css` :
  · **En-tête d'une SOP** sur UNE ligne : retour, titre (coupé s'il est long, plus jamais sur trois lignes ; sans le
  logo), « Qui prévenir » (quand la SOP a une section « Qui prévenir » ou « en cas de doute » : ses lignes dans un
  panneau qui monte du bas), FR | NL.
  · **Avancement** : une barre en segments (un par étape : vert fait, bordeaux affiché ; au-delà de 40 étapes une barre
  continue), « Étape n sur N · section » et **« Toutes les étapes »**, qui ouvre le sommaire dans un TIROIR (du bas en
  portrait, à droite en paysage) : sections, étapes faites cochées, l'étape affichée en bordeaux, « critique » ; un
  toucher va à l'étape. Le sommaire ne prend jamais la place de l'étape.
  · **La carte de l'étape** : la photo en grand en haut (4:3, 40 % de la hauteur au plus en portrait ; à gauche en
  paysage), la vidéo dessous ; le numéro en pavé bordeaux et le titre (32 px ; pas de titre = le numéro seul) ; UNE
  action par ligne (22 px, puce carrée) ; une étape critique = ses lignes dans le cadre rouge « Point critique » ;
  « Ensuite · n titre › » annonce l'étape suivante (un toucher y va). Espaces insécables : jamais un « ou » seul en bout
  de ligne.
  · **Pied** : « ← Précédente » et « C'est fait · suivante → » (64 px, l'action principale prend la place) ; à la
  dernière, « J'ai tout lu ✓ » puis le quiz. Balayer l'étape, flèches du clavier ; Échap ferme le tiroir.
- L'ordre des étapes est celui de la SOP : les SOP rangent différemment leurs « Informations clés », « Contrôle
  rapide » (parfois un par produit, au milieu) — rien n'est déplacé d'office.

## Articles du manuel opératoire, création depuis une formation, vue tablette partout (07/11/2026)

- Client (capture de la fiche FO-31, « Aucune SOP ne s'y rattache encore ») : « je dois pouvoir éditer et créer, avec un
  assistant, les différentes SOP et articles du manuel opératoire ; tout doit être présenté comme les SOP, en vue
  tablette ».
- **Type « Article »** (« Article du manuel ») à côté de SOP, Checklist, Mémo, Fiche (`foType`, `formation/src/sop.php` ; libellés
  du PDF FR / NL ; « Création rapide »). Un article = le même modèle qu'une SOP (sections → parties, photo, vidéo,
  point critique, quiz facultatif), sans moment.
- **Fiche d'une formation** (`portail.js`, `ficheFormation`, `ligneManuel`) — « Dans le manuel » : les SOP et articles
  qui la citent dans leur classement (« formations ») ou qui montrent une de ses compétences ; chacun avec « Vue
  tablette » et « Modifier » ; puis **« ＋ Article du manuel »** et **« ＋ SOP »**.
- **Assistant** (`assistant-sop.js`) : `#/sopnouvelle/fo/<FO-xx>[/article]` prépare un brouillon rattaché à la formation
  (classement « formations », bandeau « Pour la formation … ») ; un article prend d'office le nom de la formation pour
  titre et n'a pas de moment (étape 1 « Le type ») ; « Les parties », « ＋ Partie », « Créer l'article ». Un brouillon
  déjà commencé n'est pas écrasé (la formation est ajoutée à son classement). L'aperçu de droite montre chaque étape
  comme une carte de la tablette (photo 4:3, numéro, une action par ligne, point critique en rouge). Créé : « Vue
  tablette », « ← Retour à FO-xx » ; le référentiel du portail est relu (`FormationPortail.relire`).
- **Vue tablette** (`apercu-tablette.js`, `apercu-tablette.css`) : la tablette ELLE-MÊME (`sop/tablette.html?sop=<id>&apercu=1`)
  dans un cadre d'appareil, portrait (800 × 1110) d'office ou paysage, FR | NL, « Ouvrir la tablette ↗ », Échap. Tout
  élément `data-tbx="<id>"` l'ouvre : fiche d'une formation, liste « Rédaction des SOP », fin de l'assistant, fiche
  d'une SOP (« Agrandir la vue tablette »). La fiche d'une SOP a aussi « Vue tablette » dans son sélecteur (FR · NL · FR
  et NL côte à côte) : la tablette dans la page.
- **Tablette** (`sop/tablette.js`) : `?sop=<id>` ouvre ce document tout de suite (« ← » ramène à son onglet) ; onglet
  **« Manuel »** (dernier onglet ; « Comment ça marche » retiré le 07/11/2026, client : « take off ») = les articles, pour tous les postes (pas de filtre de poste) ; un
  article se lit en « Partie n sur N », « Toutes les parties » (tiroir : « n sur N parties lues »), « Lu · suivante → ».
  La liste du Manuel range les articles dans l'ordre de leur formation (`classement.formations[0]`, FO-31 → FO-38) et
  dit « FO-32 · 10 parties » sous chaque titre (le poste ne dit rien pour un article).
- Restent hors de ce geste : rattacher une compétence C-… à une formation (le référentiel v25) et créer une évaluation
  au panel (TF Buddy).

### Articles FO-31 à FO-38, rédigés depuis les sources (07/11/2026)

- Client : « crée l'article FO-31 avec le contenu ADN de la marque », puis « crée les articles des autres formations FO-32
  à FO-38 ». Rien d'inventé : chaque partie est tirée du Manuel opératoire v25, du DIP et du contrat (lib du CRM), du
  countdown, des guides et du référentiel ; ce qui manque ou se contredit entre deux sources est écrit dans les
  « à confirmer » de l'article (`contenu.remarques`, carte « Relevé à la reprise » de la fiche, jamais sur la tablette).
- `art-id-01` (ART-ID-01, FO-31, D1.1) **publié** (v1.2 : « Notre façon de produire », d'après le client : tout produit
  dans nos ateliers, aucun améliorant, tout cuit en boutique, « on mange ce qu'on produit, et on mange bien ») ; NL à
  relire.
- `art-fo-32` … `art-fo-38` (ART-FO-xx) **à valider**, en français ; classés à leur formation, phase pré-ouverture,
  postes du référentiel ; sous-catégories D7.3 (FO-32, FO-34), D3.4 (FO-35, FO-36), D6.3 (FO-37), aucune pour FO-33 et
  FO-38 (pas de sous-catégorie du v25 qui leur corresponde).

## SOP du dashboard magasin (07/11/2026)

Client : « un SOP complet pour l'analyse et l'utilisation du dashboard magasin, calé dans la bonne formation
(pré-ouverture : compréhension, et en continue) ; un prompt de routine pour encoder les changements ».
- **ART-PIL-01**, Article du manuel « Comprendre le dashboard magasin » (28 parties, 28 captures, quiz de 5 questions) et
  **SOP-PIL-01** « Analyser le dashboard magasin : la routine » (28 étapes : matin, journée, soir, lundi, début de mois,
  trimestre, « Qui prévenir » ; quiz de 4 questions ; moment Ouverture), rattachés à **FO-05** Pilotage Commercial et à
  **D7.1** Pilotage de l'activité (compétences C-PILOTAGE.KPI, .Vente, .Franchise). Maquette validée :
  `formation/docs/maquettes/sop-dashboard/` (proposition, écrans, prompt de la routine `ROUTINE.md`).
- **Source** : `formation/data/formation/dashboard/` (les deux JSON FR et NL, `photos/dash-*.jpg` 1600 × 1200, `photos.json`,
  `ETAT.json` = le dernier commit du dashboard pris en compte). Ils n'entrent pas par `foImporter()` : par l'API, avec
  `formation/tools/formation/encoder_sop.py` (photos envoyées une fois, création ou nouvelle version, classement ; simulation par
  défaut). Captures : `formation/tools/formation/captures_dashboard.js`. NL de travail : `formation/tools/formation/nl_dashboard.py`.
- **Journal** : 07/11/2026 — v1.0 des deux documents encodées et publiées, NL « à relire » ; réservés au responsable ;
  v1.1 (précision) : captures du P&L, du résultat et du téléphone refaites avec le seuil matière de Budget › Paramètres.
  Article v1.2 : partie 27 (Primes), le franchisé reste dans le tableau, en gris, hors primes ; capture `dash-primes` recadrée
  sur sa ligne. SOP v1.2 : étape 5.5 « Les charges face au modèle » (Budget › Paramètres › Répartition des charges, le
  Compte de résultat du CRM fait foi ; capture `dash-charges`, prise au cockpit — plan `cockpit` + `defile` de
  `captures_dashboard.js`), « Préparer la visite du consultant » passe en 5.6.
- **Réservés au franchisé et au responsable** (07/11/2026, client : « déplacer de Ouverture à Manuel, avec accès poste
  (mot de passe) : celui du franchisé ou du responsable magasin ; pour le moment 1111 ; un petit cadenas, couleur or ») :
  colonne `for_sop.acces` (`tous` | `responsable`, posée par `ensureSop()`, réglable par `PATCH /formation/sop/fiche/{id}
  {acces}`). Sur la tablette, un document réservé se range dans l'onglet **Manuel**, en tête, sous « Réservé au
  franchisé et au responsable » (cadenas et liseré or, `--prize`), quel que soit son moment ; l'ouvrir demande le **PIN
  du responsable** : `POST /formation/sop/tablette/acces {pin}` rend un jeton signé de 4 h (gardé dans l'onglet), que
  `GET /formation/sop/tablette/sop/{id}?acces=` et le quiz exigent (403 sinon). Cinq PIN faux bloquent dix minutes. Le PIN
  est le réglage `foPinResponsable` ; tant qu'il n'est pas posé, **1111, provisoire, à changer en fin de développement**
  (`FO_PIN_RESPONSABLE_PROVISOIRE`). Le portail (fiche, éditeur, PDF) n'est pas concerné. ART-PIL-01 et SOP-PIL-01 sont
  réservés (`"acces": "responsable"` dans leur fichier ; `encoder_sop.py` pose l'accès).
- **10/11/2026 — v1.3 des deux documents** (commits du dashboard du 07/11 après `85d41cdb` au 09/11, `3fbd5c7d`) :
  article (35 parties) — « Les onglets » (dix onglets, la revue du soir), « Ouvrir le dashboard » (seuls la revue du
  soir et le relevé terrain enregistrent), Heure par heure (jusqu'à 20 h), Contrôles en photo (par checklist, carrousel,
  obligatoire / facultative), Commandes et canaux (pro en paiement différé, remise déduite), téléphone (Tâches) ; sections
  nouvelles « Tâches — les checklists du jour » (5 parties) et « Concurrence et Temps morts » (2) ; quiz de 7 questions.
  SOP (30 étapes) — 1.3, 3.3, **3.4 « La revue du soir » (nouvelle, encodée sur accord du client)**, 4.4, 4.6 ; soir 10 min ;
  quiz de 5 questions ; classement : la checklist 5.2.01 gardée (posée au serveur par la nomenclature). Captures nouvelles :
  dash-onglet-taches, -organisation, -checklists-jour, -retours, -revue, -concurrence, -temps-morts ; refaites : dash-entete,
  -frise, -heures, -controles, -mobile. NL à relire.
- **10/11/2026 — ART-CHK-01 « Les checklists du magasin : la structure »** (client : « un article dans le manuel opératoire
  avec l'explication des structures des checklists ») : source `formation/data/formation/checklists/` (9 parties, 3 questions,
  photos du Document du cockpit — `formation/tools/formation/captures_checklists.js` — et du dashboard), créé en v1.0 « à valider »,
  accès à tous, classé D5.1, FO-01, pré-ouverture, postes P1 à P12 (à confirmer).
- **22/11/2026 — ART-PIL-01 v1.9, SOP-PIL-01 v1.6** (dashboard jusqu'à `77fd5176` du 21/11) : la source reprise dans
  `formation/` depuis le serveur (v1.8 / v1.5 du matin, absentes du dépôt) ; captures refaites sur le dashboard au rail ;
  parties 1, 2 (le rail et la barre du haut), 4, 7, 29 à 31 (l'onglet Trimestre rejoint l'Année, « Les 12 mois ») ;
  SOP 6.1 et 6.2. La v1.5 de l'article (74 parties, écrasée le 16/11 par la v1.6) est gardée dans
  `formation/data/formation/dashboard/archives/`. NL à relire.
- **24/11/2026 — ART-PIL-01 v1.10, SOP-PIL-01 v1.7** (dashboard jusqu'à `8165154f` du 23/11) : les Frais deviennent un
  onglet de la Trésorerie ; le rail du 23/11 (Mon équipe, Se former, la roue des Paramètres et Mon coffre-fort en bas, le
  carré des vidéos) ; les vignettes sur l'Opérationnel seulement. Parties 1, 2, 4, 28 ; SOP 5.7 (le chemin de l'onglet
  Frais). Captures dash-entete, dash-valeur, dash-frais. NL à relire.
- **26/11/2026 — ART-PIL-01 v1.11, SOP-PIL-01 v1.8** (dashboard jusqu'à `555a9c3d` du 25/11) : les Primes quittent
  Vendre et deviennent le troisième onglet de Mon équipe (Responsabilités, Planning, Primes) ; Commandes entre dans La
  journée, Clients dans Vendre. Parties 2 et 35 ; SOP 5.4 (le chemin des Primes, même geste). Captures dash-entete,
  dash-frise, dash-primes. NL à relire. Pas de partie pour Commandes, Clients ni la fiche d'une personne : à décider.
- **27/11/2026 — rien à encoder** (dashboard jusqu'à `312efae6` du 26/11, 56 commits depuis `555a9c3d`) : vidéos
  d'instruction, Clients › Bureaux, connexion TF Buddy, Coffre-fort, corrections (Mois : le dernier jour du mois compte ;
  Concurrence : changer de sujet ferme le relevé ; Opérationnel : pluriels, étiquettes) sans effet sur le texte.
  ART-PIL-01 v1.11 et SOP-PIL-01 v1.8 inchangées.
- **28/11/2026 — ART-PIL-01 v1.12, SOP-PIL-01 v1.9** (dashboard jusqu'à `4c588047` du 27/11, 25 commits du dashboard
  depuis `312efae6`) : le nouveau style (`docs/DESIGN_SYSTEM.md` §7.13) — un résumé et « À corriger » en tête de
  l'Opérationnel, des Tâches, de Semaine, Mois, Année, des Frais, des Promotions et de la Concurrence ; une échelle de
  couleur par mesure (atteinte < 90 / 90–100 / ≥ 100 %, marge brute 40 / 60 %, marge nette perte / 0–20 / ≥ 20 %) ; les
  absences de Mon équipe hors poste et hors primes. Article : nouvelle partie 4 « Le résumé et « À corriger » » (37
  parties), parties 2, 3, 11 à 16, 18, 22, 25, 26, 28 à 36, deux questions ; SOP 1.2 à 1.5, 3.3, 5.3 (les jours en rouge,
  sous 90 %), 5.7, une question. 18 captures refaites (dont `dash-acorriger`, nouvelle). NL à relire. À décider : le seuil
  de la SOP 5.3 (75 → 90 %).
- **29/11/2026 — ART-PIL-01 v1.13, SOP-PIL-01 v1.10** (dashboard jusqu'à `f908c0cd` du 28/11, 45 commits du dashboard
  depuis `4c588047`) : la vitrine repliée par défaut, son bilan sur une ligne, dépliée par son en-tête ou par « À corriger »
  (`7f6d5e3d`) ; le résumé du jour de l'Opérationnel face à l'attendu à cette heure, jauge, reste pour l'objectif et
  fermeture au rythme actuel ; la barre J−7 de l'objectif rose pâle (plus bleue) ; l'écart du duel en mots (devant,
  derrière, à égalité) (`2b7de118`). Le reste (design system des autres onglets, Mon catalogue, Clients › Particuliers,
  Fidélité › Cartes, SMS des formulaires, Bureaux) sans effet sur le texte. Article : parties 4, 7, 9, 13 ; SOP 1.4 (geste :
  la vitrine se déplie). Captures non refaites (la capture du dashboard en ligne a été refusée en session) :
  `dash-vitrine`, `dash-objectif`, `dash-acorriger`, `dash-duel` à refaire. NL à relire.
- **03/12/2026 — ART-PIL-01 v1.14, SOP-PIL-01 v1.11** (dashboard jusqu'à `97c7b012` du 29/11, 22 commits du dashboard
  depuis `f908c0cd`) : le personnel en % du CA suit partout la règle de Mon équipe (vert dans la cible, or au-dessus,
  rouge au-dessus de 20 %, noir au-dessus de 22 %), nommé « Personnel » partout ; dans les heures, « marge après
  personnel » (ventes − matière − personnel) (`167eda24`) ; « Plan d'action » dans le rail (La journée, après Tâches) et
  la note du jour sous « La journée » de l'Opérationnel (`0fed83ae`) ; « Bon de commande » dans le rail, Marketing
  (`aa103dd6`). Hors champ : assistant de Mon équipe, bon de commande, Complétude ERP (api-index), code mort retiré.
  Article : parties 1, 2, 10, 12, 22, 26, 32 ; SOP 3.1, 4.6 (précision, même geste). Encodé sans --revalider. Captures
  non refaites : le dashboard en ligne demande une session (garde d'accès, http renvoyé en https) ; le code servi est
  identique à la branche de déploiement. À refaire : `dash-pl`, `dash-journee`, `dash-heures-semaine`, `dash-resultat`,
  `dash-entete` (et celles du 29/11). NL à relire.
- **04/12/2026 — ART-PIL-01 v1.15, SOP-PIL-01 v1.11 inchangée** (dashboard jusqu'à `e602a880` du 03/12, 44 commits du
  dashboard depuis `97c7b012`, le transfert de TF Buddy) : le rail en groupes repliables (`4b9e8332`) avec Production,
  Livraison, Rapports, Caisse, Factures, Achats, Boutique en ligne, QR codes, « Se former et aide » (Assistance) et
  Réglages TF Buddy dans la roue ; Rechercher et Notifications à droite du titre (`b2c0f831`) ; la vidéo d'explication à
  côté du titre (`d827d754`) ; « Demande au bureau » ouvre l'Assistance (`4fc89400`) ; les tâches en retard du rappel de
  TF Buddy dans Tâches (`ac0fdba7`, `d0c0e986`) ; Redevances dans la Trésorerie (`7c462c31`). Doublon 6 annulé
  (`e602a880`) : l'objectif reste le budget du cockpit. Hors champ : les modules repris de TF Buddy eux-mêmes.
  Article : parties 2, 16, 29. Captures non refaites (dashboard en ligne derrière la garde d'accès, https coupé ; code
  servi identique à la branche de déploiement) : `dash-entete` et `dash-frise` à refaire en plus des précédentes. NL à relire.
- **05/12/2026 — ART-PIL-01 v1.16, SOP-PIL-01 v1.11 inchangée** (dashboard jusqu'à `dfb7ebe7` du 04/12, 68 commits du
  dashboard depuis `e602a880`, la reprise du panel TF Buddy) : la case « Aller à une page… » du rail (`0d685983`) ;
  l'Assistant IA en équipe d'agents, « Ton de l'assistant » retiré des Paramètres, le Coach Vente devient le Spécialiste
  vente (`8a2acf5e`) ; les alertes (licence, redevances, notification urgente) devant Rechercher et la carte « Le résumé du
  jour (TF Buddy) » sous le P&L court (`0609f945`, `fd5e51fa`) ; Frais : « Les lignes du mois » (modifier, supprimer,
  copier du mois précédent), mois à venir, jour du mois (`ae98654d`) ; Concurrence : « Gérer les concurrents », « Nouveau
  relevé », « Prix comparés », qualité et note d'un relevé (`c56ec5ef`, `7944ada5`) ; au téléphone, le rond « Plus »
  (`e40eabd8`). Hors champ : les modules repris de TF Buddy, Mon équipe, le Formateur à côté des vidéos, les catalogues.
  Article : parties 2, 30, 34, 36, 38 et nouvelle partie 11 « Le résumé du jour de TF Buddy » (38 parties, sans capture).
  Captures non refaites (garde d'accès, https coupé ; fichiers servis identiques à la branche de déploiement) :
  `dash-frais`, `dash-concurrence`, `dash-mobile`, `dash-promos` et la partie 11 s'ajoutent à la liste. NL à relire.
  À décider : citer « Copier du mois précédent » dans la SOP 5.7 (geste nouveau) ; la partie 1 (« seuls… enregistrent »).
- **06/12/2026 — ART-PIL-01 v1.17, SOP-PIL-01 v1.12** (dashboard jusqu'à `1780ddef` du 05/12, 94 commits du dashboard
  depuis `dfb7ebe7`, l'audit complet du 05/12) : le résultat du jour « provisoire » avant la fermeture habituelle (frais au
  prorata de la journée, personnel des heures faites) et le CA de l'Opérationnel lu au rapport de caisse, « lu à … »
  (`9712627b`) ; « N jours sans rapport de caisse : chiffre provisoire » (`03c6eb01`) ; trois micro-icônes devant
  Rechercher (caisse, redevances, Stripe ; `e573e247`) ; Trésorerie › Frais devient le formulaire de la structure de
  marque quand elle est publiée (`e2302e56`) ; Tâches, filtre « À venir » (`a2cd6d58`) ; écart des Prix comparés
  (`4fcfbb38`) ; « Relire » relit tout, « Recharger » après une mise en ligne (`ec2ad6f2`, `44ade615`). Hors champ : les
  modules repris de TF Buddy, Mon équipe, Assistant IA, couleurs au jeton. Article : parties 1, 2, 4, 10, 19, 30, 34, une
  question ; SOP 3.1, 5.7 (geste nouveau : remplir les postes de la marque ; encodé sans --revalider). Captures non
  refaites (garde d'accès ; fichiers servis identiques à la branche de déploiement) : `dash-pl` et `dash-frais`
  s'ajoutent à la liste. NL à relire.
- **10/12/2026 — rien à encoder** (dashboard jusqu'à `c6d541c3` du 09/12, 32 commits depuis `1780ddef`) : couleurs
  ramenées aux jetons (décision 24, lots 2 à 5 ; même sens), Assistant IA en deux boîtes, posts du community manager,
  micro et voix, Mon équipe (horaire coupé), Mon marketing, Factures, Bon de commande : sans effet sur le texte.
  ART-PIL-01 v1.17 et SOP-PIL-01 v1.12 inchangées.
- **11/12/2026 — ART-PIL-01 v1.18** (dashboard jusqu'à `d9cb7c53` du 10/12, 16 commits depuis `c6d541c3`) : partie 2,
  « Cartes de visite » au bout du groupe Marketing du rail (`f9a13902`) ; l'équipe de l'Assistant IA repliée en barre
  quand un agent est ouvert, ▾ pour toute l'équipe (`d1aee48e`). Hors champ : affiches et posts prêts du community
  manager (Réseaux sociaux devient son onglet), couleurs au jeton (décision 24b). SOP-PIL-01 v1.12 inchangée. Captures
  non refaites (garde d'accès ; fichiers servis identiques à la branche de déploiement). NL à relire.
- **12/12/2026 — rien à encoder** (dashboard jusqu'à `a30cd21c` du 11/12, 8 commits depuis `d9cb7c53`) : posts du
  community manager dans l'Assistant IA (le brief, dix mises en page en 4:5 dont L'étiquette, interrupteur « Prix »,
  menu « Promo ▾ » des promotions et menus de TF Buddy, Médiathèque) : sans effet sur le texte. ART-PIL-01 v1.18 et
  SOP-PIL-01 v1.12 inchangées.
- **17/12/2026 — ART-PIL-01 v1.19 écrite, NON encodée** (dashboard jusqu'à `dd3235df` du 16/12, 62 commits depuis
  `a30cd21c`) : la page Les chiffres › Briefing du lundi (`3722c721`, `8417a333` et suivants) — nouvelle partie 22 « Le
  briefing du lundi » (parties 22 à 38 renumérotées 23 à 39, sans capture), partie 2 (le rail), une question. Hors
  champ : posts et message du magasin dans l'Assistant IA, Offres (plafond de remise), Bureaux, export des ventes du
  jour (Paramètres), Mon catalogue, Rapports › Mois. Encodage refusé par le serveur (401 « Connectez-vous avec votre
  téléphone. ») : la fiche reste en v1.18. SOP-PIL-01 v1.12 inchangée. Captures non refaites (garde d'accès ; fichiers
  servis identiques à la branche de déploiement). NL à relire. À décider : une étape de la SOP (lundi) pour présenter la
  feuille et écrire les défis.
- **18/12/2026 — ART-PIL-01 v1.20 écrite, NON encodée** (dashboard jusqu'à `57e7a57a` du 17/12, 7 commits depuis
  `dd3235df`) : onglet Année, la carte « {année} face à {année − 1} · au rapport de caisse » (`6c6eb5f5`) — nouvelle
  partie 35 « Face à l'an passé, au rapport de caisse » (parties 35 à 39 renumérotées 36 à 40, sans capture), une
  question. Hors champ : magasin sans Instagram, « Préparer mes posts » vers l'éditeur du siège, « Mon texte » et charte
  pour information dans l'Assistant IA, catalogue en pages PDF/JPG, Se former › portail Ouvertures. Encodage refusé de
  nouveau (401 « Connectez-vous avec votre téléphone. ») : la fiche reste en v1.18 au serveur. SOP-PIL-01 v1.12 inchangée.
  Captures non refaites (garde d'accès, https coupé ; `dashboard.js` servi identique à la branche de déploiement). NL à
  relire. À décider : les couleurs de la carte (le code : rouge `--stop` ; la note de l'écran dit « bordeaux »).
- **19/12/2026 — ART-PIL-01 v1.21 écrite, NON encodée** (dashboard jusqu'à `593f0b3f` du 18/12, 17 commits depuis
  `57e7a57a`) : le fil du Plan d'action (`28e730fa`, « Mon plan d'action » : la prochaine visite, le fil par mois, À faire
  / En cours / Fait ce mois-ci), la vignette de la visite active en tête de l'Opérationnel (`54611267`), « Coût matière
  incomplet » et « Pourquoi » retirés du résumé du jour de TF Buddy (`6290ffc5`) — parties 2 et 11. Hors champ : accès
  du dashboard par téléphone, PIN et SMS, agents de l'Assistant, Rapports › Ventes et marge, phrases de résumé des
  tableaux, Factures par n° de TVA, Assistance. Encodage refusé de nouveau (401 « Connectez-vous avec votre téléphone. ») :
  la fiche reste en v1.18 au serveur. SOP-PIL-01 v1.12 inchangée. Captures non refaites (garde d'accès ; fichiers servis
  identiques à la branche de déploiement). NL à relire. À décider : une partie pour le Plan d'action ; l'accès de
  l'encodeur.
- **31/12/2026 — ART-PIL-01 v1.22 écrite, NON encodée** (dashboard jusqu'à `3450f80d` du 29/12, un seul commit du
  dashboard depuis `593f0b3f`) : la page **Vendre › Concurrence resserrée** (`3450f80d`, en ligne par `13e36c57`) — une
  ligne par produit du magasin qui a au moins un prix de concurrent (photo, Nous, Milieu, Écart, Rang, Position, Min.,
  Chez), le produit ouvert à droite avec ses photos et un prix par enseigne, « PDF A4 », « + Photo », « N prix proches » ;
  le comparatif se calcule au serveur (`panel/src/concurrence_tfb.php` : un prix par enseigne, le dernier vu, promo
  comprise, hors supermarchés ; plus de 3 ans en gris et pas compté ; milieu = médiane, rang 1 = le moins cher). Partis de
  la page : le résumé et son « À corriger », les textes d'explication, la colonne des supermarchés et le bouton « Prix
  comparés », resté dans le tiroir « Concurrents ». La page se lit aussi au téléphone (rond « Plus » › Vendre ›
  Concurrence) — parties **36** et **40** (la partie 40 citait encore « Base de connaissance », retirée le 05/12).
  **SOP-PIL-01 v1.12 inchangée** : aucune étape ne portait la Concurrence, la routine du responsable ne change pas.
  Plan de capture `dash-concurrence` refait (cible `.bmc`). Captures non refaites et **encodage impossible** : le serveur
  n'est pas joignable depuis la session (503 « upstream connect error… connection timeout » sur le dashboard, `/formation/`
  et l'API) ; la fiche reste en v1.18 au serveur. NL à relire. À décider : l'accès au cockpit depuis la routine.
- **01/01/2027 — rien de neuf du dashboard ; la livraison débloquée, 13 jours de cockpit mis en ligne** (aucun commit
  de `panel/public/dashboard/` depuis `3450f80d` du 29/12 : les 15 commits de la branche de déploiement sont l'ERP
  production, les manuels et la mise en ligne). Le serveur répond de nouveau (il était en 503 le 31/12), ce qui a permis
  de vérifier en ligne pour la première fois depuis le 28/11.
  **Ce qu'on a trouvé.** La livraison « Deploy — Cockpit CEO » échouait depuis le 19/12/2026 : 30 runs de suite sur
  `ssh: connect to host 185.180.206.46 port 22: Connection timed out` (dernier vert `81cbc09e`, 19/12 04:03). Le serveur
  servait donc le dashboard du **18/12** (`54611267`) — vérifié sur les fichiers servis, `concurrents.css` à 4 603 o
  contre 9 143 o dans la branche — et **la page Concurrence resserrée du 29/12 n'était pas en ligne**. Les parties 36 et
  40, écrites le 31/12 pour cette page, décrivaient un écran absent de la production : elles sont d'abord revenues au
  texte de la page servie (`a4e19b84`).
  **Ce qui s'est passé ensuite.** La mise en ligne de la routine (run
  [#53089256669](https://github.com/samsam2703MFC/consultant_BO/actions/runs/53089256669), commit `51496c9a`) est partie
  à 04:35 : le port 22 répondait de nouveau et **la livraison du cockpit a réussi** — « Recette OK. Cockpit disponible
  sur http://185.180.206.46/consulant_bo/ » à 04:51. Les 13 jours de cockpit en attente sont donc en ligne. Le job a
  ensuite été **coupé à 04:56 par son plafond de 20 minutes** (`timeout-minutes: 20`, `.github/workflows/deploy.yml:61`)
  pendant la livraison de l'ERP (`/production`) : le cockpit est passé, la partie ERP non (run « cancelled », le job
  `routes-api` vert). La deuxième mise en ligne de la passe (run
  [#53091874031](https://github.com/samsam2703MFC/consultant_BO/actions/runs/53091874031), commit `50d58566`) est, elle,
  **verte de bout en bout, ERP compris**, en 13 minutes : le plafond n'avait mordu que sur le rattrapage des 13 jours en
  attente. **La livraison est pleinement rétablie.** Vérifié : `dashboard.js` et `concurrents.css` servis sont
  identiques à la branche de déploiement, `.bmc` est là, `.ac` n'y est plus.
  **Donc** les parties **36** et **40** sont remises dans leur version resserrée (la page est bien en ligne), et la
  capture **`dash-concurrence`** est refaite sur la page resserrée — la première capture refaite depuis le 28/11, la
  garde d'accès ayant enfin laissé passer. Réserve : au cadre 4:3 de la tablette (1200 px), la page est dense — les noms
  de produits sont tronqués (« S… », « P… ») et la colonne « Chez » est coupée au bord droit.
  **L'encodage reste refusé**, et c'est indépendant de la livraison : `PUT /formation/sop/fiche/art-pil-01` rend 401
  `{"error":"auth","connexion":"acces","message":"Connectez-vous avec votre téléphone."}`. `GET /acces/moi` dit
  `mode: ouvert`, `fermeture: true`, `siege: false` : depuis la fermeture de la connexion commune, une route du siège
  exige une session de consultant (`accesRefus`, `shared/src/acces.php:568`), que la routine n'a pas. Les lectures et
  l'envoi des photos restent ouverts — la photo de `dash-concurrence` est bien partie et `photos.json` est à jour.
  **ART-PIL-01 reste en v1.18 au serveur, SOP-PIL-01 en v1.12.** La source porte, à encoder dès que l'accès sera réglé,
  le retard du **16 au 29/12** : briefing du lundi, carte « face à l'an passé · au rapport de caisse » de l'Année, Plan
  d'action, vignette de la visite active, coût matière incomplet retiré du résumé du jour de TF Buddy, et la page
  Concurrence resserrée (parties 36 et 40). Aucune étape de la SOP n'a changé. NL à relire.
  À décider (pour Sam) : **donner à la routine de quoi écrire** (session du siège ou jeton de service — le jeton de
  Trooper ouvre déjà les écritures `/formation/…`, `shared/CLAUDE.md`). Le plafond de 20 minutes de la livraison n'a
  mordu que sur le run de rattrapage ; à garder en tête si le cockpit reprend du retard.


## Formations ajoutées par le réseau, hors de l'Excel v25 (07/11/2026)

`shared/src/data/referentiel_v25.json` reste tel que `formation/tools/formation/referentiel_excel.py` l'a généré. Une formation que le
réseau ajoute vit dans `shared/src/data/formations_reseau.json` (même forme : code, nom, fréquence, contrôleur, postes
`attendu`…) ; `pcV25()` l'ajoute à la suite des 53 (un code déjà dans le v25 est ignoré), donc le portail, les
classements (`rfValides`), les postes et les plans la voient comme les autres. Ses phases et sa famille de lecture se
posent dans `RF_FORMATIONS_PHASES_2026_11` et `RF_FAMILLES_FORMATION`, sa partie par défaut dans
`manuel_formations.json`. Première : **FO-54 « Gestion de trésorerie »** (client : « une formation de pré-ouverture »),
pré-ouverture, P9 à P12 obligatoire, contrôleur consultant finance, famille « Franchise & gestion » ; son article
`art-fo-54` est dans le Manuel.

## Codes des SOP et des articles au format des checklists (10/11/2026)

Client : « SOP et dashboard doivent être sur le même format que les checklists », puis « dans les SOP, le préfixe 0 ;
adapter partout ». Tous les documents du module (SOP, mémo, fiche, articles) ont un code **0 · quand · numéro**, sans
préfixe : la **zone 0** leur est réservée (elle n'est plus proposée aux checklists dans le Cadre des tâches). Quand :
.1 Ouverture, .2 Journée (et « au besoin »), .3 Après-midi, .4 Fermeture, **.0 sans moment** (articles, mémo, fiche).
Dans un même moment, les SOP d'abord, rangées par leur zone de métier (Vente, Boulangerie, Traiteur, Nettoyage,
Gestion), puis le mémo, la fiche et les articles. Les fiches de type Checklist gardent le code de leur checklist (1.1.01).
Seul le champ `code` change (`PATCH /formation/sop/fiche/{id} {code}`, journalisé) : identifiants, adresses, versions et
validations restent. Les légendes du Cadre des tâches et du dashboard magasin (« Comment c'est organisé ») disent « 0 :
SOP et manuel » ; les articles 0.0.14 et 0.0.15 aussi (v1.1 et v1.4). Sources : `formation/data/formation/sops/*.json`,
`formation/data/formation/dashboard/`, `formation/data/formation/checklists/` ; maquettes et `REPRISE.md` gardent les anciens codes.

**Code donné à la création** (10/11/2026, client : « la création le donne seule ») : `POST /formation/sop/fiche` sans code, ou
avec un code hors format, reçoit `foCodeAuto()` — 0 · le moment · le premier numéro libre de ce moment ; une fiche de
type Checklist garde le code tapé. L'assistant montre ce code à l'étape 1 (il suit le type et le moment) ; la réponse
rend `code`.

| Code | Ancien | Document |
|---|---|---|
| 0.0.01 | MEMO-CUI-01 | Organisation quotidienne du poste de cuisson |
| 0.0.02 | FICHE-CUI-01 | Programmes de cuisson et de pousse |
| 0.0.03 | ART-FO-04 | Merchandising & expérience client : les standards de la boutique |
| 0.0.04 | ART-FO-16 | Allergènes & règlement FIC : informer le client sans faute |
| 0.0.05 | ART-FO-18 | Gérer un client mécontent : écouter, apaiser, régler |
| 0.0.06 | ART-FO-20 | Vitrine & merchandising visuel au quotidien |
| 0.0.07 | ART-FO-43 | Communication locale & réseaux sociaux du franchisé |
| 0.0.08 | ART-FO-45 | Animation commerciale & saisons |
| 0.0.09 | ART-FO-46 | Click & Collect et livraison : préparer et remettre une commande |
| 0.0.10 | ART-FO-47 | Webshop : tenir le catalogue et le stock digital à jour |
| 0.0.11 | ART-FO-48 | E-commerce omnicanal : piloter les canaux digitaux |
| 0.0.12 | ART-FO-26 | Réception des marchandises et ProdAtelier |
| 0.0.13 | ART-FO-02 | HACCP & Hygiène : la sécurité alimentaire au quotidien |
| 0.0.14 | ART-CHK-01 | Les checklists du magasin : la structure |
| 0.0.15 | ART-PIL-01 | Comprendre le dashboard magasin |
| 0.0.16 | ART-FO-06 | Animation d’équipe et RH |
| 0.0.17 | ART-FO-25 | Inventaire et gestion des stocks |
| 0.0.18 | ART-FO-29 | Recruter son équipe |
| 0.0.19 | ART-FO-30 | Accueillir un nouveau collaborateur |
| 0.0.20 | ART-ID-01 | Identité & ADN L’Atelier By |
| 0.0.21 | ART-FO-32 | Modèle de franchise & cadre contractuel |
| 0.0.22 | ART-FO-33 | Étude de marché & emplacement |
| 0.0.23 | ART-FO-34 | Bouclage financier & business plan |
| 0.0.24 | ART-FO-35 | Manuel Opératoire : lecture intégrale |
| 0.0.25 | ART-FO-36 | Outils Franchise Buddy & écosystème IT |
| 0.0.26 | ART-FO-37 | Stage immersif en boutique pilote |
| 0.0.27 | ART-FO-38 | Stratégie d’ouverture, de J-90 à J |
| 0.0.28 | ART-FO-41 | Gestion financière avancée |
| 0.0.29 | ART-FO-49 | Gérant de plusieurs boutiques : gouvernance et pilotage |
| 0.0.30 | ART-FO-50 | Reporting consolidé et arbitrage entre boutiques |
| 0.0.31 | ART-FO-54 | Gestion de trésorerie |
| 0.1.01 | SOP-WKL-001 | Ouverture du magasin et des comptoirs |
| 0.1.02 | SOP-CUI-OUV-01 | Ouverture du poste et premières cuissons |
| 0.1.03 | SOP-CUI-FRO-01 | Tartes froides |
| 0.1.04 | SOP-CUI-ECL-01 | Éclairs et choux |
| 0.1.05 | SOP-CUI-NAP-01 | Fondants et nappage |
| 0.1.06 | SOP-CUI-VIE-01 | Viennoiseries et sandwiches |
| 0.1.07 | SOP-CUI-QUI-01 | Quiches et pommes parisiennes |
| 0.2.01 | SOP-WKL-002 | Encodage des commandes clients en caisse |
| 0.2.02 | SOP-CUI-CRE-01 | Crème fraîche et crème pâtissière |
| 0.2.03 | SOP-CUI-FLA-01 | Flans et tartes au sucre |
| 0.2.04 | SOP-CUI-TFR-01 | Tartes aux fruits |
| 0.2.05 | SOP-CUI-001 | Cuisson des baguettes et des pains |
| 0.2.06 | SOP-CUI-BIS-01 | Cookies, cakes et financiers |
| 0.2.07 | SOP-CUI-TAR-01 | Tartes classiques et Brookie |
| 0.2.08 | SOP-CUI-CRA-01 | Cramiques et craquelins |
| 0.2.09 | SOP-CUI-POU-01 | Plaquage et programmation des pousses |
| 0.2.10 | SOP-PIL-01 | Analyser le dashboard magasin : la routine |
| 0.3.01 | SOP-VEN-001 | Recuisson d'appoint – pains et baguettes (après-midi) |
| 0.3.02 | SOP-VER-TGTG | Gestion des paniers Too Good To Go |
| 0.4.01 | SOP-WKL-003 | Procédure de fermeture – de la dernière préparation au coffre à clés |
| 0.4.02 | SOP-CUI-FIN-01 | Fin de poste de cuisson — terminer son service |
| 0.4.03 | SOP-VER-002 | Nettoyage des fours |

## Accueil du portail : formation, manuel, SOP, checklist (10/11/2026)

Client : « en première page, une mise en page que tout le monde comprend pour différencier les formations, le manuel
opératoire et les SOP (noir sur blanc : pour qui, comment et pourquoi) » ; maquette A3 choisie (le tableau comparatif).
`#/accueil` (`ecranAccueil`, `portail.js`) devient la page par défaut et la première entrée du menu Formation : une phrase
(« la formation apprend le métier, le manuel explique pourquoi, la SOP montre comment faire, la checklist vérifie chaque
jour que c'est fait »), puis un tableau Formations · Manuel opératoire · SOP · Checklists × c'est quoi, pour qui, quand,
où, comment, pourquoi, comment c'est validé, le code, un exemple. Les nombres sont lus (formations du référentiel ; articles
et SOP de `GET /formation/sop/liste`) ; chaque en-tête mène à son écran (la checklist : le Cadre des tâches, onglet
Checklists) ; les exemples ouvrent leur document (vue tablette pour l'article 0.0.14 et la SOP 0.1.01).


## Manuel : la section « Pour les consultants » (12/11/2026)

- Client : « rajouter dans le manuel opératoire une section pour les consultants » ; choix : un 3e groupe dans l'onglet
  Manuel de la tablette, ouvert à tous (pas de PIN), avec la visite et les contrôles.
- Troisième valeur d'accès **`consultant`** (`FO_ACCES`, `foAcces`, `formation/src/sop.php`) : ouverte comme « tous », posée par
  `PATCH /formation/sop/fiche/{id}` {acces} (ou le champ `acces` du fichier source de l'encodeur). Sur la tablette
  (`sop/tablette.js`) un document « consultant » se range dans l'onglet Manuel, groupe **« Pour les consultants »** (NL
  « Voor de consultants »), entre « Réservé au franchisé et au responsable » et « Articles du manuel opératoire ».
- Rangés là : 0.0.32 « La visite du consultant en magasin » (`art-visite`) et 0.0.33 « Les contrôles en magasin »
  (`art-controles`), tous deux v1.0 « à valider » (11 et 9 parties, captures des écrans réels).
- **Blocage retiré** (12/11/2026, client : « retirer le blocage sur franchisé et responsable ») : `foAccesOuvert` rend
  toujours vrai ; les documents « responsable » restent groupés en tête de l'onglet Manuel (« Pour le franchisé et le
  responsable », NL « Voor de franchisenemer en de verantwoordelijke »), sans cadenas ni PIN. L'écran du PIN et la route
  `/formation/sop/tablette/acces` restent dans le code, plus appelés.

## Le Manuel de la tablette en trois boutons (maquette B, 13/11/2026)

- Client : « on click de Manuel il faut 3 boutons : Franchisé · Consultant · Manuel opératoire » (maquettes A, B, C ;
  **B retenue**). Sous les quatre cartes, trois cartes plus petites (`.tb-sousman`, `S.manSous` 'fr' · 'co' · 'ma', retenu
  sur l'appareil `foManSous`, Franchisé d'office), chacune avec son nombre et une ligne (« et responsable », « visites et
  contrôles », « le métier, pour tous ») ; seule la liste du bouton choisi s'affiche. Franchisé = accès « responsable » ;
  Consultant = accès « consultant » ; Manuel opératoire = le reste (rangé par formation).
- Nouveau dossier **05 « Le dashboard magasin, onglet par onglet »** (`FO_DOSSIERS`) : sous Franchisé, ses documents ont
  leur propre groupe, rangés par code (0.0.34 → 0.0.49).

## Dashboard magasin : cinq corrections relevées en écrivant le manuel (13/11/2026)

- Client : « oui corrige 1 à 5 » (points relevés en rédigeant la section « Le dashboard magasin, onglet par onglet »).
  1. Téléphone › Exploitation : sans aucun point jugé (chiffres du jour pas lus), le verdict ne dit plus ✓ « tout est
     au vert » mais « … pas encore jugé · N points en attente des chiffres du jour » ; avec des points jugés au vert et
     d'autres pas encore : « rien à signaler pour l'instant » (`maVerdict`).
  2. Couleurs : orange (#D98A0B) ≠ doré (#B0792A) comme le disent les légendes — heatmap de l'Année (80–95 %), colonne
     Atteinte du tableau des trimestres, rentabilité jour par jour du Mois (0–5 %) ; la légende des « 3 mois du
     trimestre » dit « bordeaux » et « or », les couleurs des barres.
  3. Fidélité › fiche client : « Ses passages » prend les couleurs de « Comment il achète » (commande bordeaux,
     comptoir or).
  4. Promotions : la fenêtre du coefficient n'a plus « Dupliquer » sur le dashboard (il reste au cockpit, `EMBED_PM`) ;
     sous × 2 : « À revoir au cockpit (Promotions › Édition) ». « Réclamer au fournisseur » et « Remarque à
     l'opérateur » (invendus) restent : les articles 0.0.37 et 0.0.39 les expliquent.
  5. Produits › « Fiche complète ↗ » : la fiche reçoit le prix HT du catalogue (`prixHt`, `analyse_produits.php` ;
     `data-fp`) — marge, coefficient et simulateur s'affichent ; la jauge dit « catalogue » au lieu de « encaissé ».

## Manuel opératoire : la routine des nouveaux thèmes (18/11/2026)

- Sam : « créer une routine pour encoder, après validation de Sam, les nouveaux thèmes dans le Manuel opératoire » ;
  choix : les thèmes viennent des **nouveautés mises en ligne**, Sam valide **en répondant dans la session**.
- Tâche planifiée « Manuel opératoire : nouveaux thèmes », lundi à vendredi 7 h 17 (Bruxelles), une nouvelle session à
  chaque passage, branche `claude/manuel-nouveautes`. Chaque passe lit les « Mise en ligne : … » de la branche en ligne
  depuis la dernière, écarte ce qui n'est pas pour le magasin ni le consultant (siège, atelier de production,
  changement interne), signale les documents existants touchés, et rédige un article par nouveau thème (trois au plus),
  FR et NL de travail, classé au référentiel, avec captures de l'écran en ligne. Elle montre l'article sur la vraie
  tablette et attend : `encoder` (v1.0 « à valider »), `publier`, `corriger n : …`, `écarter n`. Rien n'est encodé sans
  la réponse de Sam.
- Source, état et prompt : `formation/data/formation/nouveautes/` (`LISEZMOI.md`, `ETAT.json`, `ROUTINE.md`). Aperçu sans
  écriture au serveur : `tools/formation/apercu_tablette.js <module> <sortie> <fichiers.json…>` (partie 1, sommaire,
  parties critiques, dernière partie, NL, onglet Manuel au bon bouton).

### Passe du 22/11/2026 (première passe ; réponse de Sam : « Toujours encoder avec screenshot »)

- 0.0.61 « Le dashboard : la Boîte mail et ses modes IA » — à valider, v1.0 (14 parties, 1 photo).
- 0.0.62 « Le dashboard : la demande au bureau » — à valider, v1.0 (12 parties, 3 photos, noms floutés).
- 0.0.63 « Le dashboard : l'onglet Frais » — à valider, v1.0 (13 parties, 5 photos).
- Règle de Sam : chaque article encodé porte des captures de l'écran en ligne ; le dashboard se capture en lecture
  seule (`data/formation/nouveautes/captures_lecture_seule.js`, voir `LISEZMOI.md` › Captures).

### Passe du 23/11/2026 (réponse de Sam : « Encoder »)

- 0.0.64 « Le dashboard : Mon coffre-fort » — à valider, v1.0 (12 parties, 6 photos ; coffre de Halle vide, pas de
  capture du tiroir ni de l'assistant).
- 0.0.65 « Le dashboard : Formations et suivi » — à valider, v1.0 (11 parties, 4 photos ; aucune formation continue
  diffusée, pas de capture d'une formation ouverte). Recoupe les deux articles de `data/formation/continue/`, toujours
  pas encodés (leurs codes proposés 0.0.61 et 0.0.62 sont pris : ils recevront le premier code libre).
- Captures : `data/formation/nouveautes/captures_coffre_formation.js` (lecture seule).

## FO-41, pôle vente : « Les leviers du chiffre d'affaires » (16/11/2026, encodé le 18/11/2026)

- Client : « faire une mini formation pour expliquer les leviers de développement du chiffre d'affaires et l'intégrer
  dans le manuel opératoire », puis « dans la formation gestion il y a le pôle achat et le pôle vente » → FO-41 Gestion
  financière avancée, pôle vente. Rédigé sur la branche `claude/ecstatic-lamport-0365qq`.
- **Article du manuel** `art-fo41-vente`, **0.0.54** « Pôle vente : les leviers du chiffre d'affaires » (NL « Verkoop:
  de hefbomen van de omzet ») : CA = clients × panier, panier = articles × prix ; le trafic, le panier, le prix (gestes,
  où les lire au dashboard, ce que chacun rapporte au résultat), les trois ensemble (sur un magasin type), la même
  équipe qui pèse moins, un levier par semaine. 6 sections, 15 parties, 9 photos (six schémas `lev-*.jpg`, trois
  captures du dashboard déjà au serveur), 4 points critiques, quiz de 5 questions.
- Classement : FO-41, D7.4, Formation continue, P7 à P12, C-PILOTAGE.Finance et .Vente ; accès `tous` (bouton
  « Manuel opératoire » de la tablette, rangé à FO-41 après l'article 0.0.28).
- Source : `formation/data/formation/gestion/` (voir son `LISEZMOI.md`, et ses « à confirmer ») ; schémas :
  `tools/formation/schemas_leviers.js`.
- **Journal** : 18/11/2026 — v1.0 encodée « à valider » par `encoder_sop.py` (Sam : « encode l'article FO-41 pôle
  vente ») ; relue au serveur : code 0.0.54, classement, neuf photos servies. Le même jour, **publiée** (Sam : « publie 0.0.54 » ;
  `PATCH /formation/sop/fiche/art-fo41-vente {statut: publiee}`, relu) : quiz et « vu faire » ouverts.
- **0.0.28 « Gestion financière avancée » (`art-fo-41`), v1.3 du 18/11/2026** (Sam : « corrige le 35 % dans l'article
  0.0.28 ») : partie « La marge brute : 65 % en moyenne », « le budget, lui, compte 35 % de food cost » → **40 %**, la
  cible unique du réseau depuis le 18/11/2026 (`foodCostCible()`, Catalogue des KPI), en FR et en NL. Version de
  précision (personne ne repasse « à revoir ») ; rien d'autre ne change (quiz, remarques, photos identiques à la v1.2).
- **0.0.28, v1.4 du 18/11/2026** (Sam : « l'aligner », puis « passer à 60 % » et « 28,3 % → 14,7 % ») :
  - « Un levier pour chaque poste » : le modèle prend les cibles du réseau du cockpit — food cost 40 %, masse salariale
    17 % (`foodCostCible()`, `personnelCible()`, `shared/src/cibles_reseau.php`) — et garde les frais généraux de l'annexe H
    (28,3 %, le cockpit n'a pas de cible réseau pour eux) : environ **14,7 %** de bénéfice sur 500 000 € de CA ;
  - « La marge brute » : la cible passe à **60 %** en moyenne, le pendant des 40 % de food cost (comme le prix objectif
    du cockpit, coût ÷ cible food cost) ; « sous 60 %, revoir » ; prix maximum de l'exemple 0,45 € ÷ 0,40 = **1,13 €**
    (1,29 € à 65 %) ; bundles sur une base de 60 % : 5 + 1 gratuit **52 %**, 4 + 1 **50 %**, 1 + 1 **20 %** (58 ; 56,3 ;
    30 à 65 %) ; l'alerte « sous 62 % » devient « sous la cible de 60 % ». Fourchettes par famille (annexe J) inchangées.
  - FR et NL ; version de précision ; une remarque de reprise le note. Relue au serveur : contenu identique à l'envoi.
  - **Les quatre autres documents alignés le même jour** (Sam : « aligne les quatre » ; PUT de chaque fiche, version de
    précision, FR et NL, relus : contenu identique à l'envoi, une remarque de reprise chacun) :
    0.0.23 « Bouclage financier & business plan » v1.7 (FO-34 : « La cible : environ **14,7 %** de bénéfice », 73 412 € sur
    500 000 € ; food cost 40 %, masse salariale 17 %, frais généraux 28,3 % ; 14,4 % à 400 000 €, 14,9 % à 600 000 € —
    le modèle de l'article se retrouve exactement avec des frais généraux à 27 % du CA plus 6 588 € de forfaits fixes) ;
    0.0.17 « Inventaire et gestion des stocks » v1.2 (food cost 40 %, marge 60 %) ; 0.0.30 « Reporting consolidé » v1.2
    (marge 60 %, bénéfice 14,7 %) ; 0.0.43 « Le dashboard : l'onglet Produits » v1.2, « à valider » (repère « objectif »
    × 2,5 pour 40 % de matière, comme `produits_coef.php` et la fiche du dashboard). **Reste** (réglé le 19/11/2026 : photo retirée, v1.3) : la capture de 0.0.43,
    fiche « Recette & marge », montre encore « objectif × 3,13 · matière 32 % » ; le dashboard demande maintenant une
    session de la console franchisé (`garde.js`, 13/11/2026) : elle n'a pas pu être refaite sans identifiants. La source
    de ces articles dans le dépôt (`claude/loving-turing-n6j40s`, `formation/data/formation/dashboard-onglets/`) n'est pas à jour.

## Deux articles tirés de documents remis par Sam (18/11/2026)

- Sam : « rajouter les bonnes pratiques dans le manuel opératoire », puis « rajouter » la valeur de la franchise.
- **0.0.55 « Diriger, inspirer, embarquer : les bonnes pratiques du dirigeant »** : guide de travail en neuf chapitres
  (posture, inspirer, communiquer, motiver, piloter, conversations difficiles, erreurs classiques, plan 30 jours,
  auto-diagnostic). D6.4, phases opérationnel et formation continue, P4 et P7 à P12, FO-06 et FO-05, accès responsable.
- **0.0.56 « La valeur d’une franchise : ce que vaut vraiment la boutique »** : article réseau sur le système de gestion
  unique et les procédures identiques comme valeur à la revente. D7.5 Valorisation, phases préouverture et formation
  continue, P7 à P12, FO-32 et FO-41, accès responsable.
- Encodés en v1.0 « à valider » (`encoder_sop.py`), relus au serveur. Source et points « à confirmer » :
  `formation/data/formation/dirigeant/LISEZMOI.md`.
- **0.0.55 publié le 19/11/2026** (Sam : « publie 0.0.55 ») : `PATCH /formation/sop/fiche/art-bonnes-pratiques-dirigeant`
  {statut: publiee}, relu au serveur et sur la tablette ; quiz et « vu faire » ouverts.
- **0.0.56 publié le 19/11/2026** (Sam : « publie 0.0.56 ») : `PATCH /formation/sop/fiche/art-valeur-franchise`
  {statut: publiee}, relu au serveur et sur la tablette ; quiz et « vu faire » ouverts.

## Le lien Manuel ↔ checklist de gestion hebdomadaire (18/11/2026)

- Sam : « relier le manuel opératoire avec la checklist de gestion hebdomadaire et les tâches qui vont avec (au niveau
  franchisé - poste) ».
- **Article 0.0.57** « La gestion de la semaine » (D7.1, phase opérationnel, P4 et P7 à P12, FO-06 et FO-02, accès
  responsable) : réunion d’équipe du lundi (5.5.01), auto-audit HACCP du lundi (5.6.01), relecture de la semaine de la
  routine du dashboard (5.2.01). v1.0 « à valider ».
- **Liens posés** (classement, sans nouvelle version) : 0.0.16 et 0.0.55 → 5.5.01 ; 0.0.13 → 5.6.01 ; 0.0.15 → 5.2.01.
- **0.0.57 publié le 19/11/2026** (Sam : « publie 0.0.57 ») : `PATCH /formation/sop/fiche/art-gestion-semaine {statut: publiee}`,
  relu au serveur et sur la tablette. La partie « Qui fait chaque tâche » reste provisoire.
- **Blocage** : les tâches de gestion hebdomadaire n’ont aucun niveau de poste attribué au panel (`POST /task/qui` : « qui
  fait » vide), alors que les tâches quotidiennes du comptoir en ont. Le niveau franchisé et poste ne peut donc pas
  s’afficher tant que les niveaux ne sont pas réglés dans le cadre des tâches. Détail : `formation/data/formation/gestion-semaine/LISEZMOI.md`.

## 0.0.56 : la méthode de calcul de la valeur (19/11/2026)

- Sam : « 0.0.56 + rajouter la méthode de calcul ». Nouvelle section « Comment le dashboard calcule la valeur », version
  1.1 de précision (`PUT /formation/sop/fiche/art-valeur-franchise`), relue au serveur et identique à la source.
- La règle décrite est celle du code en ligne (`panel/public/dashboard/dashboard.js`, depuis le 15/11/2026) :
  `valeur = (marge brute réelle − charges normatives du réseau) × 3,5`. Le chiffre d'affaires annuel vient des 730 derniers
  jours (ou des jours d'activité si le magasin est plus jeune) ; la marge brute réelle prend le food cost mesuré, à défaut
  sa moyenne ou 40 % ; les charges normatives sont celles du modèle de Budget › Paramètres, ou les seuils du réseau
  (main-d'œuvre 17 %, frais généraux 13,5 %, redevances 3 %, charges financières 2,2 %).
- **Corrigé le 19/11/2026** : 0.0.28 en v1.5 (précision) : la partie « La valeur du fonds de commerce » et la question 5 du
  quiz donnent la règle en vigueur, (marge brute réelle − charges normatives) × 3,5 ; l'exemple passe de 83 333 € à 425 250 €.
- **Corrigés le 19/11/2026, sur demande de Sam** : 0.0.15 « Comprendre le dashboard magasin » en v1.7 (partie « La valeur
  du magasin » et question 1 du quiz) et 0.0.34 « Le dashboard : le haut de l’écran » en v1.1 (« La pastille Valeur »),
  à la règle en vigueur depuis le 15/11/2026.
- **Sources de la routine mis à jour** (`claude/loving-turing-n6j40s`, commit `cea65105`, sur demande de Sam « garder les
  nouvelles ») : `dashboard/art-pil-01.json` (0.0.15) et `dashboard-onglets/art-dash-haut.json` (0.0.34) donnent la règle en
  vigueur. La routine du lundi n’encodera plus l’ancienne formule. Le source de 0.0.15 rangé
  ici (`claude/lucid-pascal-3ps6at`) n’est qu’une copie ancienne : elle diffère de la version publiée sur 228 points (durée,
  quiz 5 et 6…). **Ne pas encoder à partir de cette copie** : elle republierait un texte plus ancien. Le source à jour est sur
  `claude/loving-turing-n6j40s` (commit `cea65105`, règle × 3,5).
- **0.0.34 publié le 19/11/2026** (Sam : « publie 0.0.34 ») : `PATCH /formation/sop/fiche/art-dash-haut {statut: publiee}`,
  v1.1 ; relu au serveur : « publiee ».
- **0.0.43 : photo de l'étape 8 retirée le 19/11/2026** (Sam : « retire la photo de 0.0.43 ») : la capture de la fiche
  « Recette & marge » (`u/20261113-551f407947e0.jpg`) montrait l'ancien repère « objectif × 3,13 · matière 32 % ». Nouvelle
  version 1.3 (`PUT /formation/sop/fiche/art-dash-produits`, `revalider: false`), étape 8 sans photo, remarque mise à jour ;
  texte inchangé. Toujours « à valider ». Les sept autres captures restent. **La source du dépôt est ancienne**
  (`claude/loving-turing-n6j40s`, `dashboard-onglets/art-dash-produits.json`) : elle garde cette capture
  (`do-produits-recette.jpg`) et l'ancien repère × 3,13 · 32 %. Ne pas ré-encoder 0.0.43 à partir d'elle.
- **0.0.43 publié le 19/11/2026** (Sam : « publie 0.0.43 ») : `PATCH /formation/sop/fiche/art-dash-produits {statut: publiee}`,
  v1.3 (sans la photo de l'étape 8) ; relu au serveur : « publiee ».
- **0.0.21 « Modèle de franchise & cadre contractuel » en v1.4, le 19/11/2026** (Sam : « rajouter aussi ces 8 questions
  dans l'article 0.0.21 ») : nouvelle partie 4 « Une franchise bien tenue » avec une étape 11, « Huit questions, une fois
  par an » (FR et NL). Ce sont les huit questions du test de vendabilité de 0.0.56, posées comme sur le dépliant (les deux
  semaines sans vous en premier), avec un renvoi à 0.0.56. L'objectif de l'article l'annonce. Enregistré par
  `PUT /formation/sop/fiche/art-fo-32` (`revalider: false`) : l'article reste « publiee », quiz et remarques inchangés.
  Dans le catalogue, cette partie tombe page 120 du manuel opératoire, et 0.0.56 y est un lien direct. Aucune source de
  l'article n'est dans le dépôt : la version du serveur fait foi.
- **0.0.55 « Bonnes pratiques du dirigeant » en v1.1, le 19/11/2026** (Sam : « rajouter aussi ces 8 questions dans
  l'article 0.0.55 ») : dans la partie « Auto-diagnostic », une étape 6, « Huit questions sur le magasin » (FR et NL),
  entre « Lire le résultat » et « Pour finir » (devenu étape 7). Elle s'ouvre sur « Les vingt questions parlent du
  dirigeant ; ces huit parlent du magasin », puis donne les huit questions de 0.0.56 et un renvoi à 0.0.56. Enregistré
  par `PUT …/fiche/art-bonnes-pratiques-dirigeant` (`revalider: false`), l'article reste « publiee ». La source
  `dirigeant/art-bonnes-pratiques-dirigeant.json` suit (v1.1).
- **Titre de l'étape « Huit questions à se poser »** (19/11/2026, Sam : « huit questions à se poser, au lieu de une fois
  par an »), FR et NL (« Acht vragen om uzelf te stellen ») : 0.0.21 passe en v1.5 (l'étape s'appelait « Huit questions,
  une fois par an ») et 0.0.55 en v1.2 (« Huit questions sur le magasin »). Les deux restent « publiee » ; la source de
  0.0.55 suit. 0.0.56 passe aussi en v1.2 avec ce titre (Sam : « oui, change aussi dans 0.0.56 »), et sa source
  `dirigeant/art-valeur-franchise.json` suit. Le texte des étapes, « à se poser une fois par an », ne change pas.
- **La checklist « 5.6.02 · Une franchise bien tenue »** (19/11/2026, Sam : « rajouter chaque mois à la checklist,
  pour le franchisé (poste), les 8 questions pour une franchise bien tenue »). Elle est créée dans le panel par
  l'assistant de l'écran /task, avec un aperçu relu avant la création.
  - Checklist #64 : zone Gestion, poste de travail « Administartif » (comme 5.6.01), 9:00. Sa description renvoie à
    0.0.56.
  - Huit tâches, #1382 à #1389, une par question. Le nom est court (« Deux semaines sans le dirigeant »…) ; la
    description donne la question et son « Pourquoi », tiré de 0.0.56.
  - Choix de Sam :
    - **En pause, comme 5.6.01** : le panel ne connaît que DAILY et WEEKLY. Les tâches sont donc le lundi 9:00,
      WEEKLY, `is_active: 0`, à activer quand on veut, ou quand le panel saura faire « chaque mois ».
    - **Niveau « Franchise » seul** (#21, poste Franchisé).
    - **Non obligatoires** : elles ne pèsent pas sur le pourcentage du dashboard.
  - Sous-catégorie « Checklist mensuelle / management » (#139), priorité 4, sans photo, sans contrôleur : les tâches
    sont copiées de la tâche #1320 de 5.6.01, sans ses niveaux ni ses contrôleurs.
  - Le panel a confirmé chaque création et chaque rattachement (`POST /levels/21/tasks` → « success »). La relecture
    des niveaux (`/task/qui`) ne montre pas les tâches en pause, comme pour 5.6.01 et 5.5.01. Le rattachement se
    vérifiera à l'activation.
  - Le code est inscrit dans `shared/src/checklists_codes.php` (panel 64, fiche `chk-bien-tenue`).
  - **La fiche Formation 5.6.02** (Sam : « oui, crée la fiche 5.6.02 ») : `chk-bien-tenue`, type Checklist, v1.0 « à
    valider ». Elle donne les huit tâches avec leur question et leur « Pourquoi », deux points critiques de 0.0.56 et un
    quiz de deux questions, en FR et NL. Accès `responsable`, poste P11, classement D7.5. Source
    `formation/data/formation/dirigeant/chk-bien-tenue.json`, encodée par `encoder_sop.py` (simulation, puis écriture). Elle
    entre dans le manuel des Checklists du catalogue, avec la pastille « à valider ».
  - **Publiée le 19/11/2026** (Sam : « publie 5.6.02 ») : v1.0, relue au serveur « publiee » ; la pastille disparaît du
    catalogue.
  - **Checklist activée le 19/11/2026** (Sam : « active la checklist 5.6.02 ») : `PATCH /task/checklists/64/actif
    {actif: true}`. Les huit tâches ont basculé, puis ont été relues actives. Le panel ne connaissant pas « chaque mois »,
    elles reviennent **chaque lundi à 9:00** (WEEKLY). Relecture `/task/qui` une fois actives : chacune est faite par le
    niveau « Franchise » (#21, poste Franchisé), sans contrôleur. Le rattachement posé à la création est donc confirmé.

## Les photos de contrôle : cadrer, montrer, expliquer (19/11/2026)

- Sam : « rajouter dans le manuel opératoire : comment faire les photos de qualité (cadrage, ce qu’on veut voir), comment
  l’expliquer à son staff ».
- Article `art-photos-qualite` (D8.2, phase opérationnel, tous les postes, FO-04, accès tous) : pourquoi une photo compte
  (comparaison au planogramme, notation de 1 à 5), cadrage (de face, tout le comptoir, ce qu’on veut voir, produits entamés
  non écartés), prise de vue et application, puis comment l’expliquer à l’équipe (pourquoi d’abord, démonstration, retour du
  jour, photo mal faite = point de formation). Liée aux checklists 1.1.02 et 1.3.02.
- **0.0.58 publié le 19/11/2026** (Sam : « publie 0.0.58 ») : `PATCH /formation/sop/fiche/art-photos-qualite {statut: publiee}`,
  relu au serveur et sur la tablette.
- Encodé en **0.0.58**, v1.0 « à valider ». Consigne générale : `rayons_photos.php` ; conseils de prise de vue et démonstration à valider
  (`formation/data/formation/photos-qualite/LISEZMOI.md`).

## Catalogue des manuels : feuilleter, PDF, QR code, dépliant (19/11/2026)

Sam : « je dois pouvoir feuilleter en PDF les différents manuels ; créer dans le rail la possibilité de feuilleter les pages
des différents manuels comme un catalogue ; un micro-catalogue ou leaflet qui explique le fonctionnement de tout, avec
chaque fois un QR code qui ramène vers le manuel en question », puis « code it all and push online ». Maquettes :
`docs/maquettes/catalogue-manuels/` (sur `claude/lucid-pascal-3ps6at`).

- **Page** : `formation/public/formation/catalogue/` (`index.html`, `catalogue.js`, `catalogue.css`), servie sous le module
  (`…/formation/catalogue/`). Garde d'accès comme le cockpit (`assets/js/garde.js`), **sans** `data-siege` : le siège et un
  franchisé peuvent l'ouvrir. Lecture seule, par l'API du module : `/formation/sop/liste`, `/formation/sop/fiche/{id}`,
  `/formation/ref`.
- **Quatre manuels** : le manuel opératoire (les articles), les standards (SOP, mémos, fiches), les checklists (les fiches de
  checklist), le manuel du réseau (les domaines D1–D8, leurs sous-catégories et les standards rangés dans chacune). Les
  brouillons n'y sont pas ; un document « à valider » porte une pastille.
- **Feuilleter** (`#/m/<manuel>`) : couverture (nombre de documents, QR code), sommaire numéroté, puis chaque document sur
  une nouvelle page ; pages A5 mises en page dans le navigateur (mesure après le chargement de Gotham), en double page sur
  un grand écran, une page à la fois sur une tablette ; flèches, clavier, glissement, curseur ; FR | NL.
- **PDF** (`#/m/<manuel>/imprimer`, ou « Imprimer · PDF ») : la fenêtre d'impression du navigateur, une page A5 par
  feuille (« Enregistrer en PDF »). Pas de PDF du serveur.
- **QR code** : le lien du feuilletage du manuel (`catalogue/#/m/<manuel>`), sur l'adresse où la page est ouverte.
- **Dépliant** (`catalogue/depliant.html`) : six pages A4, design system (logo, filet bordeaux, pied « Page n / 6 ») : titre,
  la franchise (d'après 0.0.21 et 0.0.23), puis une page par manuel avec son QR code ; les nombres lus dans le module ;
  « Imprimer · enregistrer en PDF » (`depliant.html#imprimer` lance l'impression).
- **Rail** : cockpit › Formation › « Catalogue des manuels ↗ » (`app.js`) ; module Formation › Documents › « Catalogue des
  manuels ↗ » et « Dépliant des manuels ↗ » (`portail.js` ; `formation.js` sert une entrée `ext:…` comme un lien direct).
- **Essai avant la mise en ligne** (navigateur sans tête, API du serveur en lecture) : manuel opératoire 396 pages, standards
  145 (une page à la fois), checklists 23, manuel du réseau 13 ; PDF des checklists 23 pages A5 ; dépliant 6 pages A4,
  4 QR codes ; aucune erreur.
- **À corriger sur le fil** : l'accès des équipes sans session (la tablette du magasin n'ouvre pas le catalogue) ; la
  longueur du manuel opératoire en PDF (un article par nouvelle page) ; les adresses des QR codes si une autre cible est voulue.

### Liens directs dans les manuels et le PDF (19/11/2026)

Sam : « quand on parle d'une procédure, SOP ou autre, tâche ou checklist, mettre un lien direct dans le PDF ».

- **Ce qui devient un lien** : tout code de document (`0.m.nn` : article, SOP, mémo, fiche) ou de checklist (`z.m.nn`) cité
  dans le texte d'un document (objectif, public, lignes, points critiques) **s'il existe dans le module** ; les entrées du
  sommaire ; dans le manuel du réseau, chaque standard rangé dans une sous-catégorie ; dans le dépliant, les codes cités
  (0.0.21, 0.0.56, 5.5.01). Un code sans document (une checklist du panel sans fiche) reste du texte ; une tâche citée par
  son seul libellé n'a pas de code, donc pas de lien.
- **À l'écran** : le lien ouvre `#/m/<manuel>/d/<id>`, le manuel du document à sa première page (sans tout relire si le
  manuel est déjà ouvert). Le manuel est déduit du type : Article → opératoire, Checklist → checklists, le reste → standards.
- **Dans le PDF** : Chrome change un lien « même page + #… » en lien interne au PDF et l'abandonne sans ancre ; la copie
  imprimée (`lierPourPdf`) pose donc une ancre sur la première page de chaque document. Un document du **même** manuel →
  lien interne (le clic saute à la page du PDF) ; d'un **autre** manuel → `catalogue/?m=<manuel>#/m/<manuel>/d/<id>`, un
  vrai lien web (il demande une session, comme le catalogue).
- **Essai** : manuel opératoire, 98 liens dans le texte et le sommaire (87 internes, 11 vers les standards et les checklists),
  standards 24, checklists 10 (sommaires), manuel du réseau 88 (tous vers les autres manuels), dépliant 3 ; liens internes
  vérifiés (sommaire → bonne page du PDF) ; aucune erreur.

### Le code des checklists en couleurs ; les postes dans le manuel du réseau (19/11/2026)

- **Checklists** (Sam : « mettre l'explication, avec les couleurs, de comment est structurée la numérotation des
  checklists ») : une page « Lire le code d'une checklist » entre la couverture et le sommaire du manuel des checklists.
  Elle montre le grand code d'exemple (1.1.01), puis trois colonnes : 1er chiffre · qui (zones), 2e chiffre · quand
  (moments), le numéro. Ensuite viennent un exemple par autre zone et les règles « faite » (obligatoire, photo, contrôle
  qualité). Ce sont les couleurs et la lecture du dashboard, onglet Tâches, « Comment c'est organisé » :
  1 Vente `#8D1D2C`, 2 Boulangerie `#B0792A`, 3 Traiteur `#3f7a52`, 4 Nettoyage `#1f5f8b`, 5 Gestion `#6B4FBB`, 0 SOP et
  articles `#5c5852`. Le moment reste gris, car le bleu est celui du nettoyage. Le code d'une checklist est en pastille de
  sa zone au sommaire et en tête de fiche. Le bouton « Sommaire » va au sommaire, après cette page. Le dépliant (page 5)
  prend les mêmes couleurs.
- **Manuel du réseau** (Sam : « rajouter les postes, les formations et les compétences par poste ») : après les domaines,
  une partie « Les postes : formations et compétences ». Elle ouvre sur une page qui explique comment la lire, puis donne
  une entrée par poste du référentiel v25 (P1 à P12). Chaque entrée comporte :
  - la mission (description du poste dans Franchise Buddy) et son nom dans Franchise Buddy quand il diffère ;
  - « Pour y accéder » : les critères d'admission du cockpit (P7, P8, P12) ;
  - les formations attendues, obligatoires puis recommandées (`attendu` O / R du v25), avec leur fréquence. Quand un
    article du manuel opératoire porte la formation (`art-fo-NN`, sinon le même titre), son code renvoie à l'article :
    27 formations sur 54 ;
  - les compétences clés du référentiel (champ `postes` lu en codes : « P4-P5 », « Toutes »…) ;
  - « Niveau par niveau · Franchise Buddy » : les niveaux rattachés au poste (`niveauxV25`), leur description et leurs
    compétences. Une compétence qui a sa SOP (`/formation/sop/competences`) renvoie à la SOP ; « formateur » marque
    celles que valide le formateur.

  Les données sont lues à l'ouverture (`/formation/v25`, `/formation/referentiel`, `/formation/sop/competences`). Si la
  lecture échoue, la partie dit « illisible ». Le sommaire a deux intertitres (domaines, postes) et la couverture compte
  les postes. Le dépliant (page 6) annonce les postes, compte lu dans le module.
- **Essai** : manuel des checklists, 24 pages (la page du code tient sur une page). Manuel du réseau, 52 pages au lieu de
  13 : 12 postes, 380 lignes de formation dont 173 avec lien vers l'article, 121 compétences clés, 134 compétences par
  niveau dont 19 avec lien vers leur SOP. Aucune page qui déborde, aucune erreur.
- **Dépliant, page 2 « La franchise »** (19/11/2026, Sam) : les chiffres du contrat (9 ans, 31 jours, redevances
  2 · 2 · 2,5 %) et les deux paragraphes droit d'entrée / DIP sont retirés. À leur place, un très court résumé des deux
  articles, liens gardés : « Le cadre · 0.0.21 » (le DIP, puis le contrat et les engagements) et « La valeur · 0.0.56 »
  (process écrits et délégables, chiffres fiables). Les chiffres restent dans l'article 0.0.21.
- **Dépliant, page 2 : « Une franchise bien tenue »** (19/11/2026, Sam : « rajouter les points de bonne gestion de la
  franchise, est-ce que quelqu'un peut tenir ton magasin deux semaines… »). Le titre est « Quelqu'un peut-il tenir votre
  magasin deux semaines sans vous ? », suivi des huit questions de « La boutique est-elle vendable demain ? » (article
  0.0.56), posées en questions et en deux colonnes. Les deux semaines sans le dirigeant passent en premier, puis viennent
  la relève, les postes doublés, les niveaux à jour, douze mois de chiffres, les ratios, les standards et le repreneur en
  une heure. La source (0.0.56) est en lien. La page tient sur l'A4.
- **Couvertures aux couleurs du design system, avec illustration** (19/11/2026, Sam : « utiliser les couleurs du design
  system pour les couvertures + illustration »). La palette de la marque réservée aux couvertures (DESIGN_SYSTEM.md
  §13.3) remplace le vert et le bleu :

  | Manuel | Couleur | Texte |
  |---|---|---|
  | Manuel opératoire | Ruby `#8D1D2C` | crème `#F5EFE4` |
  | Standards | Noir `#222222` | crème `#F5EFE4` |
  | Checklists | Pop-Up `#78554B` | crème `#F5EFE4` |
  | Manuel du réseau | Abricot `#F2C9A0` | Noir `#222222` |
  | Carte du dépliant | Beige `#EAE4DC` | — |

  Chaque couverture, en carte et en page A5, porte une **illustration de la marque** (Sam : « illustrations du design
  system »). Ce sont les dessins au trait continu des gammes et des familles, déjà servis par le cockpit et repris tels
  quels :
  - le croissant (manuel opératoire), `tablette/img/p/croissant.png` ;
  - la baguette (standards), `tablette/img/p/bread-1.png` ;
  - la tartelette (checklists), `tablette/img/p/sweet-tart-small.png` ;
  - le gâteau sous cloche (manuel du réseau), `assets/img/newsletter/cake.png` ;
  - les cookies (carte du dépliant), `tablette/img/p/cookies.png`.

  L'image sert de masque CSS : le trait prend la couleur du texte de la couverture (crème, ou Noir sur l'Abricot). Sur la
  carte Beige du dépliant, il garde son Ruby d'origine.

  À l'impression, les couleurs restent (`print-color-adjust: exact`, §13.1). Le sous-titre du manuel du réseau annonce
  les postes (« Le classeur : les domaines et les postes »). Mise en ligne par la branche par défaut (PR), selon la règle
  du 19/11/2026 (CLAUDE.md du dossier).
- **Boutons des cartes** (19/11/2026, Sam : « attention au clipping (bouton QR) ») : le bouton QR sortait de la carte sur
  certaines largeurs. Les trois boutons ont désormais une base et une largeur minimale nulles et des marges intérieures
  de 8 px ; « Feuilleter » prend plus de place. Vérifié à 390, 768, 937, 1100, 1280, 1440 et 1920 px : aucun bouton ne
  déborde ni n'est coupé.

## Le règlement de travail dans le Guide pré-ouverture ; le manuel de pré-ouverture dans le catalogue (19/11/2026)

- **Guide pré-ouverture** (Sam : « rajouter [le règlement de travail] dans le guide de pré-ouverture »). Le point
  `reglement` de la section « Démarches administratives et légales » (J-20, « Règlement de travail ») devient trois
  étapes, FR et NL, toutes « franchisé », calées sur les contrats (J-30), la Dimona et la formation (J-10) :
  - `reglement`, J-40 : compléter le modèle du réseau et l'afficher 15 jours avec le registre des observations ;
    preuve : modèle complété, dates d'affichage notées ;
  - `reglement_depot`, J-17 : règlement signé et enregistré au Contrôle des lois sociales dans les 8 jours de son entrée
    en vigueur ; preuve : règlement signé, accusé d'enregistrement ;
  - `reglement_remise`, J-10 : un exemplaire à chaque collaborateur, contre accusé de réception ; preuve : accusés
    signés.

  Le guide est enregistré entier (`PUT /formation/ref/preouverture`). Il a été comparé avant et après : seuls ces trois
  points ont changé. Le CRM les lit tout de suite (clé `reglement` gardée, deux clés nouvelles). Le modèle de règlement
  est dans `pilotage-reseau/docs/rh/reglement-de-travail/`.
- **Manuel de pré-ouverture** (Sam : « rajouter un manuel de pré-ouverture dans le catalogue des manuels ») : un
  cinquième manuel, `#/m/preouverture`, tiré du Guide pré-ouverture (`GET /formation/ref`, lu au départ) :
  - la couverture, Beige de la marque avec l'illustration des roulés ;
  - le compte à rebours : toutes les étapes de J-90 au jour J, par période (plus de deux mois, le deuxième mois, le
    dernier mois, les dix derniers jours), avec leur responsable en pastille (franchisé neutre, L'Atelier By Ruby,
    ensemble Abricot, formateurs Pop-Up) ;
  - une page par section du guide : introduction, puis chaque étape avec son échéance, son responsable et la preuve à
    garder ; la section des contacts ;
  - les articles à lire avant l'ouverture : les articles du manuel opératoire rangés dans la phase de pré-ouverture,
    chacun en lien direct.

  Les liens sont gardés dans le PDF. La carte du dépliant passe en bordure pointillée, le Beige étant désormais pris
  par la couverture de ce manuel. Le dépliant lui-même présente toujours quatre manuels.
- **Essai** : grille de 6 cartes (« 40 étapes · 5 sections ») ; manuel de 13 pages, sans page qui déborde ; 43 liens
  vers les articles ; le manuel du réseau reste à 52 pages ; aucune erreur.
- **Dépliant, page 7 « La pré-ouverture »** (Sam : « oui, ajoute une page pré-ouverture au dépliant »). Le dépliant passe
  à 7 pages A4 : « Manuel n sur 5 », « Page n / 7 », un cinquième manuel sur la couverture, « Sept pages » sur la carte
  du catalogue. La page donne trois chiffres, lus dans le module : les étapes, les sections, les articles à lire avant
  l'ouverture. Suivent les étapes par période (comptes lus dans le guide, exemples écrits), « qui fait quoi » et le QR
  code vers `#/m/preouverture`. Essai : 40 étapes, 5 sections, 43 articles, 4 / 12 / 13 / 11 par période, QR code
  présent, PDF de 7 pages, rien ne se chevauche.

## Le dépliant, page 3 ; les compétences par profil dans le manuel de pré-ouverture (19/11/2026)

- **Dépliant, page 3** (Sam : « oui, corrige les chiffres de la page 3 »). Les deux chiffres écrits en dur (« 2 familles »,
  « 1 article ») sont remplacés par des chiffres lus dans `/formation/sop/liste` :
  - les articles publiés (36), avec le nombre en relecture (20, pastille « à valider ») ;
  - les parties à lire (606, somme des `nbEtapes` des articles), avec un quiz à la fin de chaque article.
- **Manuel de pré-ouverture, les compétences à acquérir** (Sam : « dans pré-ouverture, rajouter la liste des
  compétences à acquérir par poste, avec le lien QR code vers son application qui est dans le CRM »). Une partie après
  les sections du guide, tirée du Guide des formations et compétences (`GET /formation/ref › blocs`) :
  - une page d'introduction : le QR code « Suivre sa formation dans le CRM » et le compte par profil ;
  - puis une entrée par profil : gérant (35), vendeur (17), étudiant / flexi-job (11), multi-boutique (4). Ce sont les
    profils des plans du référentiel, que le Guide des formations emploie à la place des postes P1–P12 ;
  - les points des phases « pré-ouverture » et « mise en route », bloc par bloc (avec le rôle du formateur), avec le
    critère « Réussi si… » et les mentions « bloquante » et « à la mise en route ».

  Le manuel passe de 13 à 23 pages.
- **L'adresse du CRM** : `GET /formation/ref` rend `crmUrl` (`rfCrmUrl`, `formation/src/referentiel.php`). C'est le
  réglage `crmFormationUrl` s'il est posé (l'adresse exacte de l'application), sinon l'origine de `rec_api_url`
  (erp_cles), sinon vide. Rien n'est écrit en dur. Sans adresse, la page dit que le consultant la donne.
- **Essai** : manuel de 23 pages, sans page qui déborde ; page 3 du dépliant à 36 / 20 / 606 ; tests du dépôt
  (`tests_noms_globaux`, `test_chargement`, `tests_formation` : 104 ok).

## Le manuel « Fiches techniques » et les nouvelles SOP « à valider » (19/11/2026)

Sam a demandé un rapport : les SOP couvrent-elles les grandes catégories de produits vendus et les gestes du quotidien ?
Puis : « traiteur froid vers les fiches techniques : créer un nouveau manuel, voir le repo kitchen pour les données à
récupérer, une feuille par produit triée par catégorie, standard, saison », et « tout ce qui n'est pas là, sur mes à
valider ».

- **Le manuel « Fiches techniques »** (catalogue, 6e manuel). Il compte une fiche par produit actif du catalogue du
  cockpit (502), rangées par groupe puis par catégorie, d'abord la gamme standard, puis la saison, puis les produits hors
  gamme.
  - **Les données** sont celles de l'application cuisine (dépôt `pwa_kitchen`, `TechnicalSheetRepository`) : la fiche
    technique du panel TF Buddy, `/products/{id}/technical-sheet/raw`. Elles sont lues par
    `formation/src/fiches_techniques.php` (`GET /formation/ref/fiches`, cache de six heures dans le dossier privé).
  - **Chaque fiche** donne la photo, la conservation, la durée de vie, la remise en température, les allergènes, la
    recette, les étapes, l'emballage et les compétences. Une case vide affiche « à compléter dans TF Buddy ».
  - **Ce qui manque au 19/11/2026**, sur 502 produits :
    - 107 sans recette ;
    - 444 sans étapes ;
    - 364 sans photo ;
    - 279 sans allergènes ;
    - 405 sans emballage.
  - **Une erreur de données** : le Poké saumon pointe vers la recette d'une tarte abricot.
- **Les 11 documents « à valider »**, en français et en néerlandais (NL à relire). Ils sont créés par l'API, classés dans
  le référentiel et reliés aux checklists. Les points inconnus sont marqués « À compléter » et seront ajustés après les
  essais en magasin.

  | Code | Document |
  |---|---|
  | 0.1.08 | Flip-Flap : le concept, la mise en place et le montage à la chaîne |
  | 0.1.09 | Entremets |
  | 0.2.11 | Fromages, raclette et fondue |
  | 0.2.12 | Produits de fête |
  | 0.2.13 | Plats chauds et soupes |
  | 0.2.14 | Réceptionner une livraison |
  | 0.2.15 | Les emballages |
  | 0.2.16 | Formation barista (FO-11) |
  | 0.2.17 | Commande traiteur en caisse : 12 captures d'écran à fournir |
  | 0.0.59 | Le plan de nettoyage, relié aux checklists |
  | 0.0.60 | Fraîcheur et qualité, avec les renvois |

## La typographie des manuels (19/11/2026)

Sam : « il faut sous-peser les grosseurs de typo dans le manuel et les SOP, tout est trop en gras : titre, sous-titre et
corps non gras ; garder les badges en rectangle aux coins arrondis », puis, après les captures d'essai : « nouvelle
typographie dans tous les manuels ».

- **La cause.** Le fichier `Gotham_Regular.otf` est en réalité Gotham Black (vérifié avec `fc-scan`). Le texte, lui,
  était en Gotham Medium.
- **Le catalogue (les six manuels).** Les pages prennent une famille à part, `GothamPage` (`catalogue.css`) : Gotham Light
  pour le titre, le sous-titre et le texte, Gotham Medium pour les badges seulement. La hiérarchie vient de la taille et
  de la couleur.
- **Le dépliant.** Le poids 400 prend Gotham Light, et les titres passent de 500 à 400.
- **Les PDF des SOP et du manuel** (`foPdfPolices`, `src/sop.php`). Le texte est en Gotham Light, les accents en Gotham
  Medium (au lieu de Black).
- **Le dépliant, page 8 « Les fiches techniques »** (Sam : « oui »).
  - Le dépliant passe à 8 pages et 6 manuels : couverture resserrée, pages « n / 8 », « Manuel n sur 6 ».
  - Les chiffres de la page sont lus dans `/formation/ref/fiches` : produits, catégories, saison et standard, fiches avec
    une recette, des étapes, une photo, des allergènes.
  - Un QR code ouvre le manuel.


## La formation continue (22/11/2026)

Sam : « dans le module Formation, la notion de formation continue : techniques, connaissances, nouveaux produits, nouvelles
techniques ; le consultant vérifie, adapte et valide celles de ses franchisés, chaque validation tracée ; un bouton
abricot vers le dossier de formation du franchisé, le Professeur relié ; les Nouveautés dans « Formations et suivi » » ;
puis « la validation passe par des tâches uniques : pendant deux semaines, une photo qualité du produit par jour ; à la
validation, on archive dans un document de formation du franchisé ». Plan, maquettes et captures du code :
`formation/docs/maquettes/formation-continue/` (`PLAN.md`, `code/`).

- **Le type** : une formation continue est un document du Manuel (`for_sop`, type `FC`, codes `FC-001`…, partie
  `formation`, `nature` « continue ») — étapes, photos, vidéo, quiz, FR | NL, éditeur (`#/sop/<id>/editer`), tablette,
  PDF. Elle porte une **catégorie** (`categorie` : technique, connaissance, nouveau_produit, nouvelle_technique), un
  **statut** réseau (`statut` : brouillon → a_valider → publiee, affiché « Validée ») et des **jours de photo**
  (`photos_jours` : 14 pour un nouveau produit, 0 sinon, réglable). La formation initiale (les FO de pré-ouverture et
  d'ouverture) ne change pas. Le Manuel, la tablette et le sommaire du Professeur ne montrent une FC que validée.
- **Le siège** (`#/rfcontinue`, `continue.js`) : créer (brouillon), envoyer à la validation, valider, diffuser aux
  boutiques (échéance ; début des photos = mise en vente).
- **Le dossier d'une boutique** (`for_fc_dossier`) : statut en_cours → a_valider (tout est fait, automatiquement) →
  validee (le consultant) ; l'équipe déclarée par le franchisé (`for_fc_equipe` : lu, quiz, vu faire) et la mise en
  place ; une **photo qualité par jour** (`for_fc_photo`, fichiers privés `public/uploads/formation-continue/{shop}/`),
  relue conforme / à refaire ; un jour manqué ou une photo refusée ajoute un jour ; le **journal** (`for_fc_trace` :
  qui, rôle, quand, chaque geste, aussi au journal du cockpit).
- **Le consultant** (cockpit, Franchisés › Formations continues, `formation-continue-vals.js` / `-tpl.js`) : ses
  boutiques (cadre de visite), vérifier, adapter pour une boutique (`contenu_adapte` : le texte des étapes ; qui la
  suit, échéance, raison), relire les photos, valider ou renvoyer. **La validation** écrit son nom et l'heure, puis
  archive le dossier (version, équipe, photos) dans le **coffre-fort** du franchisé, onglet Formation (`cofDeposer`,
  PDF si le serveur en fait, sinon la page HTML).
- **Le franchisé** (dashboard, `?vue=formation`, `panel/public/dashboard/formation.js`) : le **bouton abricot**
  « Dossier de formation » (barre du rail, en-tête sans rail, icône du téléphone), le groupe de rail « Se former » ;
  « Formations et suivi » : les **Nouveautés** (titre, catégorie, date, lien `?fc=`), le dossier, le suivi de l'équipe,
  la photo du jour, le lien vers le document de formation ; le **Professeur** à côté, présélectionné.
- **Le Professeur** : outils `dossier_formation` et `formation_lire` (panel/src/assistant_ia.php) — la version de la
  boutique (adaptations comprises), jamais celle d'une autre ; le magasin vient de la question (`$demandeur`).
- **Le Manuel** : deux articles à encoder sur demande (`formation/data/formation/continue/` : « Un nouveau produit
  arrive : la procédure », « Comment fonctionnent les formations », codes proposés 0.0.61 et 0.0.62).
- **Choix faits faute de réponse** (plan § 3, modifiables) : pas de connexion imposée (comme le coffre) ; avancement
  déclaré par le franchisé ; photos déposées au dossier — le panel n'a pas de tâche par boutique et par période
  (swagger relu le 22/11/2026), une tâche du panel pourra prendre le relais.
- **À savoir** : l'éditeur du Manuel exige le néerlandais pour publier une nouvelle version ; une FC créée par le
  formulaire du siège démarre avec une étape « À rédiger » à compléter dans l'éditeur (FR et NL).
- Tests : `php formation/bin/tests_formation_continue.php` (37 points).

### Passe du 24/11/2026 (réponse de Sam : « Push all online »)

- 0.0.66 « Le dashboard : Mon équipe (responsabilités et horaires) » — à valider, v1.0 (13 parties, 6 photos, noms
  floutés). La publication demandée n'a pas été faite : le PATCH du statut a été refusé par le contrôle des permissions
  de la session.
- 0.0.67 « Le dashboard : les vidéos d'instruction » — à valider, v1.0 (7 parties, 3 photos). Classement refusé par le
  serveur (422 : « codes inconnus du référentiel v25 », compétence `C-ID.FB`) : la fiche est encodée sans classement ;
  pas publiée.

### Passe du 26/11/2026 (publication automatique, décision de Sam du 24/11/2026)

- 0.0.61 à 0.0.65 (Boîte mail, demande au bureau, Frais, Mon coffre-fort, Formations et suivi) — publiées, v1.0.
- 0.0.66 « Le dashboard : Mon équipe (responsabilités, planning, fiches, primes) » — publiée, v1.1 (ETP et CA par ETP,
  fiche complète d'une personne, onglet Primes).
- 0.0.67 « Le dashboard : les vidéos d'instruction » — publiée, v1.1 (onglet par onglet ; classement D6.3, sans
  `C-ID.FB`).
- 0.0.68 « Le dashboard : Vendre › Clients (particuliers, entreprises B2B, bureaux) » — publiée, v1.0 (thème 10).
- 0.0.69 « L'autocontrôle qualité d'un produit, sur la tablette » — publiée, v1.0 (thème 8).
- 0.0.70 « Le dashboard : la page Commandes » — publiée, v1.0 (thème 9).

### Passe du 28/11/2026 (publication automatique, décision de Sam du 24/11/2026)

- 0.0.71 « Le dashboard : Mon équipe › absences, congés et remplacements » — publiée, v1.0 (thème 11 ; 13 parties,
  3 photos, noms floutés ; aucune absence posée à Halle : ni semaine hachurée, ni Opérationnel, ni app employés en
  photo). Captures : `data/formation/nouveautes/captures_absences.js` (lecture seule ; « Poser l'absence » jamais cliqué).

### Passe du 03/12/2026 (publication automatique, décision de Sam du 24/11/2026)

- 0.0.72 « Le dashboard : le Bon de commande de la boutique » — publiée, v1.0 (thème 12 ; bouton Franchisé ; D3.3,
  FO-43 et FO-45 ; 12 parties, 4 photos, 4 questions). Captures : `data/formation/nouveautes/captures_bon.js` (lecture
  seule : l'aperçu du Marketing, composé sur un POST, est masqué ; rien n'est enregistré).

### Passe du 04/12/2026 (publication automatique, décision de Sam du 24/11/2026)

- 0.0.73 « Le dashboard : Livraison (tournées, sites, bureaux, clients des bureaux) » — publiée, v1.0 (thème 13 ; bouton
  Franchisé ; D3.5, FO-46 et FO-05 ; 11 parties, 1 photo, 4 questions ; Halle sans compte TF Buddy : seuls le rail et
  l'invitation à connecter le compte sont capturés). Captures : `data/formation/nouveautes/captures_livraison.js`.
- 0.0.74 « Le dashboard : Achats (matières, commandes fournisseurs, stock et inventaires, réclamations) » — publiée, v1.0
  (thème 14 ; bouton Franchisé ; D5.4, FO-25 et FO-26 ; 11 parties, 5 photos, 5 questions). Captures :
  `data/formation/nouveautes/captures_achats.js` (textes des réclamations floutés).
- 0.0.75 « Le dashboard : la page Caisse (tickets, corrections, contrôle) » — publiée, v1.0 (thème 15 ; bouton
  Franchisé ; D7.2, FO-14 et FO-05 ; 14 parties, 5 photos, 4 questions). Captures : `data/formation/nouveautes/captures_caisse.js`
  (tickets de Halle du 03/12, clients floutés).
- Thèmes 16 à 23 (le reste du transfert de TF Buddy) en « à rédiger » ; dix mises à jour signalées (`ETAT.json`).

### Passe du 05/12/2026 (publication automatique, décision de Sam du 24/11/2026)

- 0.0.76 « Le dashboard : la page Factures (à facturer, émises, paiements différés, documents, Peppol) » — publiée, v1.0
  (thème 16 ; bouton Franchisé ; D7.2, FO-14 et FO-05 ; 16 parties, 5 photos, 5 questions). Captures :
  `data/formation/nouveautes/captures_factures.js` (clients, TVA et identifiants Peppol floutés ; sans le compte TF Buddy
  du magasin).
- 0.0.77 « Le dashboard : Production (modèle de la semaine, plan, clôture, retours) » — publiée, v1.0 (thème 17 ; bouton
  Franchisé ; D5.3, FO-05, FO-27 et FO-12 ; 16 parties, 5 photos, 5 questions). Captures :
  `data/formation/nouveautes/captures_production.js` (Modèle de la semaine et Retours sans le compte du magasin).
- 0.0.78 « Le dashboard : la page Rapports (jour, mois, période, marge, efficacité, objectifs, réseau) » — publiée, v1.0
  (thème 18 ; bouton Franchisé ; D7.1, FO-05 et FO-41 ; 16 parties, 4 photos, 5 questions). Captures :
  `data/formation/nouveautes/captures_rapports.js`.
- Thèmes 19 à 23 toujours « à rédiger » ; thèmes 24 à 27 ajoutés (Offres et Spécialiste vente, Analyse, le Formateur de
  Trooper, Réseaux sociaux) ; onze mises à jour signalées (`ETAT.json`).

### Passe du 10/12/2026 (publication automatique, décision de Sam du 24/11/2026)

- 0.0.79 « Le dashboard : Boutique en ligne (retrait et livraison, paiements Stripe, produits en vente) » — publiée, v1.0
  (thème 19 ; bouton Franchisé ; D3.5, FO-47 et FO-46 ; 13 parties, 2 photos, 4 questions ; Halle sans compte TF Buddy :
  seuls la page et la micro-icône « Paiements en ligne » sont capturées).
- 0.0.80 « Le dashboard : Marketing (Mon marketing, campagnes locales, Supports marketing, QR codes) » — publiée, v1.0
  (thème 20 ; bouton Franchisé ; D3.3, FO-45 et FO-43 ; 9 parties, 5 photos, 4 questions).
- 0.0.81 « Le dashboard : Trésorerie › Redevances (état du compte, factures, payer par carte) » — publiée, v1.0 (thème 21 ;
  bouton Franchisé ; D7.3, FO-32 et FO-41 ; 9 parties, 2 photos, 4 questions ; sans compte TF Buddy du magasin).
- Captures : `data/formation/nouveautes/captures_marketing_boutique.js` (lecture seule). Thèmes 22 à 27 toujours « à
  rédiger » ; seize mises à jour signalées, six sujets écartés (`ETAT.json`).

### Passe du 11/12/2026 (publication automatique, décision de Sam du 24/11/2026)

- 0.0.82 « Le dashboard : Se former et aide › Assistance (demandes aux consultants, demandes au réseau, consultants,
  réunions) » — publiée, v1.0 (thème 22 ; bouton Franchisé ; D3.4, FO-36 et FO-05 ; 10 parties, 4 photos, 4 questions ;
  lu avec le compte du cockpit, Demandes au réseau sans compte TF Buddy du magasin ; noms des consultants floutés).
- 0.0.83 « Le dashboard : la roue › Réglages TF Buddy (appareils, imprimante d’étiquettes, paramètres de vente, modèles de
  messages, profil, abonnement) » — publiée, v1.0 (thème 23 ; bouton Franchisé ; D5.5, FO-36 et FO-05 ; 8 parties,
  2 photos, 4 questions ; sans compte TF Buddy du magasin : la roue et l’invitation seulement).
- 0.0.84 « Le dashboard : Vendre › Offres et le Spécialiste vente (offre, marge, conversion, relances à J+3 et J+7,
  réponses préparées) » — publiée, v1.0 (thème 24 ; bouton Franchisé ; D7.1, FO-05 et FO-13 ; 8 parties, 4 photos,
  5 questions ; boîte mail de Halle pas reliée : ni colonne Suivi ni Réglages du Spécialiste vente en photo).
- Captures : `data/formation/nouveautes/captures_assistance_reglages_offres.js` (lecture seule). Thèmes 25 à 28 « à
  rédiger » (28 : Marketing › Cartes de visite, nouveau ; 27 enrichi des mises en ligne du community manager du 10/12) ;
  trois mises à jour signalées, quatre sujets écartés (`ETAT.json`).

### Passe du 12/12/2026 (publication automatique, décision de Sam du 24/11/2026)

- 0.0.85 « Le dashboard : Vendre › Analyse (le Jour, Tous les produits, le food cost, l’export PDF) » — publiée, v1.0
  (thème 25 ; bouton Franchisé ; D7.1, FO-05 et FO-41 ; 13 parties, 7 photos, 5 questions).
- 0.0.86 « Le Formateur de Trooper : poser une question sur ce qu’on lit ou regarde » — publiée, v1.0 (thème 26 ;
  bouton Manuel opératoire ; D6.3, FO-35 et FO-36, sans compétence ; 12 parties, 6 photos, 5 questions ; sans PIN ni
  identifiant : aucune réponse du Formateur en photo).
- 0.0.87 « Le dashboard : Réseaux sociaux et le community manager (posts prêts, brief, affiches) » — publiée, v1.0
  (thème 27 ; bouton Franchisé ; D3.2, FO-43 ; 14 parties, 7 photos, 4 questions ; l’espace Réseaux sociaux, les posts
  prêts, le calendrier et l’affiche s’ouvrent par un POST : décrits d’après le code, pas en photo).
- Captures : `data/formation/nouveautes/captures_analyse.js`, `captures_formateur.js`, `captures_reseaux.js` (lecture
  seule). Thème 28 (Cartes de visite) toujours « à rédiger » ; deux mises à jour signalées (0.0.32 rapport automatique
  des visites, 0.0.67 le Formateur dans le lecteur), trois sujets écartés (`ETAT.json`).

### Passe du 17/12/2026 (publication automatique refusée : 401)

- Thème 28, « Le dashboard : Marketing › Cartes de visite (le générateur, couleur, police, illustration, lignes) »
  (`art-dash-cartes`) — rédigé, v1.0, non encodé (bouton Franchisé ; D2.3, FO-43 et FO-45 ; 8 parties, 3 photos,
  4 questions).
- Thème 29, « Le dashboard : Paramètres › Mails et automatisations (l’export des ventes du jour, le rappel la veille du
  retrait, les fiches des promotions) » (`art-dash-mails`) — rédigé, v1.0, non encodé (bouton Franchisé ; D7.1, FO-41
  et FO-36 ; 8 parties, 1 photo : la boîte de Halle n’est pas reliée, la page ne se règle que boîte ouverte).
- Encodage refusé pour les deux : 401 « Connectez-vous avec votre téléphone. » (les écritures du module demandent une
  session de la connexion commune) ; ils restent « redige » dans `ETAT.json`, à encoder dès que la routine a un accès.
- Captures : `data/formation/nouveautes/captures_cartes_mails.js` (lecture seule). Sept mises à jour signalées, huit
  sujets écartés (`ETAT.json`).

### Passe du 18/12/2026 (publication automatique refusée : 401)

- Aucun nouveau thème dans les mises en ligne du 17/12 (jusqu'à `48d5a1eb`).
- Thèmes 28 (`art-dash-cartes`) et 29 (`art-dash-mails`) : nouvel essai d'encodage, refusé 401 « Connectez-vous avec
  votre téléphone. » ; ils restent « redige », v1.0, non encodés.
- Quatre mises à jour signalées (0.0.87, 0.0.52, 0.0.78, 0.0.33), sept sujets écartés (`ETAT.json`).

### Passe du 19/12/2026 (publication automatique impossible : 401, puis serveur injoignable)

- Thème 30, « Se connecter au dashboard du magasin : téléphone, PIN TF Buddy et code SMS » (`art-connexion-magasin`) —
  rédigé, v1.0, non encodé (bouton Franchisé ; D7.1, FO-36 ; 9 parties, sans photo, 4 questions).
- Thème 31, « La réunion opérationnelle en visio : les participants, les sujets, le compte rendu et la preuve de fin »
  (`art-visio-reunion`) — rédigé, v1.0, non encodé (bouton Consultant ; D3.4, FO-05 ; 10 parties, sans photo : cockpit
  et page du lien derrière une connexion ou un lien personnel ; 5 questions).
- Thèmes 28 et 29 : nouvel essai d'encodage, refusé 401 « Connectez-vous avec votre téléphone. ». Le serveur ne répond
  plus ensuite (dès 04:33 UTC) : ni capture, ni simulation de l'encodeur pour 30 et 31.
- Sept mises à jour signalées (0.0.78, 0.0.76, 0.0.36, 0.0.82, 0.0.32, 0.0.33, 0.0.50), dix sujets écartés (`ETAT.json`).

### Passe du 20/12/2026 (publication automatique impossible : serveur injoignable)

- Aucun nouveau thème : depuis `583fe714` du 19/12, cinq mises en ligne, toutes écartées (lot A des visites 100 % TF Buddy :
  changement interne ; deux de l'ERP production ; deux de documentation des routines).
- Thèmes 28, 29, 30 et 31 toujours « rédigés », non encodés : le module, l'API et le dashboard rendent 503 « upstream
  connect error … connection timeout » pendant toute la passe (04:27–04:35 UTC). Pour 28 et 29, le dernier refus connu
  reste le 401 « Connectez-vous avec votre téléphone. » (les écritures du module demandent la connexion commune).

### Passe du 21/12/2026 (publication automatique impossible : serveur injoignable)

- Aucun nouveau thème : depuis `3181b582` du 20/12, une seule mise en ligne, écartée (`ecd82a5c`, Manuels du 21/12 :
  documentation des routines, ERP production).
- Thèmes 28, 29, 30 et 31 toujours « rédigés », non encodés : le module, l'API et le dashboard rendent 503 « upstream
  connect error … connection timeout » pendant toute la passe (04:27–04:33 UTC), deuxième jour de suite. Pour 28 et 29,
  le dernier refus connu reste le 401 « Connectez-vous avec votre téléphone. ».

### Passe du 22/12/2026 (publication automatique impossible : serveur injoignable)

- Rien de nouveau depuis `397e7bd7` du 21/12 : aucune mise en ligne.
- Thèmes 28, 29, 30 et 31 toujours « rédigés », non encodés : 503 « upstream connect error … connection timeout » au
  module, à l'API et au dashboard (04:26–04:28 UTC), troisième jour de suite. Pour 28 et 29, le dernier refus connu reste
  le 401 « Connectez-vous avec votre téléphone. ».
- Le serveur ne répond pas non plus à GitHub (« ssh: connect to host … port 22: Connection timed out ») : les cinq
  livraisons du cockpit lancées du 19/12 06:03 au 21/12 03:58 UTC ont échoué au transfert ; celle du 19/12 04:18 a échoué
  à l'étape de l'ERP. Ce que la branche de déploiement porte depuis n'est donc pas forcément en ligne.

### Passe du 23/12/2026 (publication automatique impossible : serveur injoignable)

- Thèmes 28, 29, 30 et 31 toujours « rédigés », non encodés : 503 « upstream connect error … connection timeout » au
  module, à l'API et au dashboard (04:26–04:29 UTC), quatrième jour de suite.
- La livraison du 22/12 et celle du 23/12 ont échoué elles aussi ; celle du 23/12 : « ssh: connect to host … port 22:
  Connection timed out ». Dernière livraison réussie du cockpit : 19/12 04:03 UTC.
- Thème 32, « à rédiger » : le pain offert avec les plateaux de fromage. Les promotions ne sont pas encore créées dans
  TF Buddy et l'arrondi reste à vérifier sur des paniers d'essai.

### Passe du 24/12/2026 (publication automatique impossible : serveur injoignable)

- Thèmes 28, 29, 30 et 31 toujours « rédigés », non encodés : 503 « upstream connect error … connection timeout » au
  module, à l'API et au dashboard (04:25–04:28 UTC), cinquième passe de suite.
- La livraison du cockpit du 24/12 03:58 UTC a échoué : « ssh: connect to host … port 22: Connection timed out ».
  Dernière livraison réussie : 19/12 04:03 UTC.
- Aucun nouveau thème : « composer un produit existant » (plan Zakouskis) est une action du siège, pas encore lancée.
- Thème 32 toujours « à rédiger » : l'action qui crée les promotions n'a pas encore tourné.

### Passe du 25/12/2026 (publication automatique impossible : serveur injoignable)

- Rien de nouveau depuis 1bab2818 du 24/12 : aucune mise en ligne, aucun nouveau thème.
- Thèmes 28, 29, 30 et 31 toujours « rédigés », non encodés : 503 « upstream connect error … connection timeout » au
  module, à l'API et au dashboard (vers 04:27 UTC), sixième passe de suite. Dernière livraison réussie du cockpit :
  19/12 04:03 UTC.
- Thème 32 toujours « à rédiger ».

### Passe du 27/12/2026 (publication automatique impossible : serveur injoignable)

- Thèmes 28, 29, 30 et 31 toujours « rédigés », non encodés : 503 « upstream connect error … connection timeout » au
  module, à l'API et au dashboard (04:26–04:28 UTC), huitième passe de suite.
- Les cinq livraisons du 26/12 et celle du 27/12 ont échoué : « ssh: connect to host … port 22: Connection timed out ».
  Dernière livraison réussie du cockpit : 19/12 04:03 UTC.
- Aucun nouveau thème : les mises en ligne du 26/12 concernent l'ERP production, celle du 27/12 la documentation.
- Thème 32 toujours « à rédiger » : l'action qui crée les promotions n'a pas encore tourné.

### Passe du 28/12/2026 (publication automatique impossible : serveur injoignable)

- Thèmes 28, 29, 30 et 31 toujours « rédigés », non encodés : 503 « upstream connect error … connection timeout » au
  module, à l'API et au dashboard (vers 04:27 UTC), neuvième passe de suite.
- Les livraisons du 27/12 (09:53 UTC) et du 28/12 ont échoué ; la dernière : « ssh: connect to host … port 22:
  Connection timed out ». Dernière livraison réussie du cockpit : 19/12 04:03 UTC.
- Aucun nouveau thème : le versement des médias de la raclette est un outil du siège, le reste est de la documentation.
- Thème 32 toujours « à rédiger » : l'action qui crée les promotions n'a pas encore tourné.

### Passe du 29/12/2026 (publication automatique impossible : serveur injoignable)

- Thèmes 28, 29, 30 et 31 toujours « rédigés », non encodés : 503 « upstream connect error … connection timeout » au
  module, à l'API et au dashboard (04:26 à 04:28 UTC), dixième passe de suite.
- Les six livraisons du 28/12 après-midi et celle du 29/12 ont échoué ; la dernière : « ssh: connect to host … port 22:
  Connection timed out ». Dernière livraison réussie du cockpit : 19/12 04:03 UTC.
- Aucun nouveau thème : les mises en ligne du 28/12 concernent l'ERP production, celle du 29/12 la documentation.
- Thème 32 toujours « à rédiger » : l'action qui crée les promotions n'a pas encore tourné.

### Passe du 30/12/2026 (publication automatique impossible : serveur injoignable)

- Thèmes 28, 29, 30 et 31 toujours « rédigés », non encodés : 503 « upstream connect error … connection timeout » au
  module, à l'API et au dashboard (vers 04:27 UTC), onzième passe de suite.
- Les livraisons du 29/12 (19:34 UTC) et du 30/12 ont échoué : « ssh: connect to host … port 22: Connection timed
  out ». Dernière livraison réussie du cockpit : 19/12 04:03 UTC.
- Aucun nouveau thème. Mise à jour signalée : 0.0.46 « Le dashboard : l’onglet Concurrence » (page resserrée le 29/12,
  pas encore livrée au serveur).
- Thème 32 toujours « à rédiger » : l'action qui crée les promotions n'a pas encore tourné.

### Passe du 31/12/2026 (publication automatique impossible : serveur injoignable)

- Thèmes 28, 29, 30 et 31 toujours « rédigés », non encodés : 503 « upstream connect error or disconnect/reset before
  headers. retried and the latest reset reason: connection timeout » au module, à l'API et au dashboard (vers 04:28
  UTC), douzième passe de suite. Le port 80 accepte la connexion TCP, mais la réponse reste le 503 du relais.
- La livraison du 31/12 (run 52900646610) a échoué : « ssh: connect to host 185.180.206.46 port 22: Connection timed
  out ». Dernière livraison réussie du cockpit : 19/12 04:03 UTC.
- Une seule mise en ligne depuis la passe du 30/12 (42a20d90) : l'article v1.22 de la routine SOP du dashboard
  magasin — documentation d'une routine, écartée. Aucun nouveau thème.
- Mise à jour toujours signalée : 0.0.46 « Le dashboard : l’onglet Concurrence » (page resserrée le 29/12, code sur la
  branche de déploiement mais jamais reçu par le serveur).
- Thème 32 toujours « à rédiger » : l'action « Promotions — créer une promotion dans TF Buddy » n'a toujours jamais
  tourné au 31/12.

### Passe du 01/01/2027 (publication automatique refusée : 401, le serveur répond de nouveau)

- **Le serveur répond de nouveau en HTTP**, après onze passes de 503 : `GET /formation/sop/liste` rend 200 (156 682
  octets, 88 documents). La cause d'échec change donc de nature.
- Thèmes 28 (`art-dash-cartes`), 29 (`art-dash-mails`), 30 (`art-connexion-magasin`) et 31 (`art-visio-reunion`)
  toujours « rédigés », non encodés : `POST /formation/sop/fiche` est refusé pour les quatre, 401
  « Connectez-vous avec votre téléphone. » — le refus signalé depuis le 17/12. La garde : `shared/src/acces.php`,
  `accesRefus()` › branche `connexionFermeture()` du 12/12/2026, qui exige une session de rôle « siege » sur toute route
  du siège. Les seules dérogations du code (jeton de service d'une route d'intégration, route `…/cron` avec `?jeton=`,
  en-tête `X-Recette` de la livraison) ne couvrent pas l'écriture d'une fiche, et la routine n'utilise jamais
  d'identifiants. La simulation, elle, passe sans erreur pour les quatre (classements acceptés par le référentiel v25).
- La **livraison reste en échec** : le run 52907413382 du 31/12 s'arrête sur « ssh: connect to host 185.180.206.46
  port 22: Connection timed out ». Le port 80 répond, le port 22 non : ce qui tourne au serveur est donc toujours le
  code du **19/12 04:03 UTC**, dernière livraison réussie, et non ce que porte la branche de déploiement.
- Une seule mise en ligne depuis `42a20d90` : `db8bd576` du 31/12, « plan de stock sur une période » — atelier de
  production (`pilotage-reseau/apps/production`, écrans en polonais) et garde de livraison de l'ERP : écartée.
  Aucun nouveau thème.
- Mise à jour toujours signalée : 0.0.46 « Le dashboard : l'onglet Concurrence » (page resserrée le 29/12, code sur la
  branche de déploiement mais jamais reçu par le serveur).
- Thème 32 toujours « à rédiger » : l'action « Promotions — créer une promotion dans TF Buddy » compte toujours
  0 exécution au 01/01 ; la promotion n'existe pas en magasin et l'arrondi reste non vérifié.

### Passe du 02/01/2027 (aucun nouveau thème ; serveur de nouveau injoignable, disque plein)

- **Le serveur est reparti en 503** après une seule journée de retour : `GET /formation/sop/liste`, le module, le
  dashboard et la racine du serveur répondent tous « upstream connect error or disconnect/reset before headers.
  retried and the latest reset reason: remote connection failure » (02/01, de 04:30 à 04:40 UTC, trois essais).
- **Cause connue cette fois** : la livraison du 02/01 (run 53245652040, « Deploy — Cockpit CEO ») passe le SSH — le
  port 22 répond de nouveau — puis s'arrête à l'étape « Déployer » sur « [deploy] Déploiement interrompu : 0 Mo libres
  sur / après le ménage — il en faut 300 ». Le disque du serveur est plein : 24 G utilisés sur 25 G (100 %), et le
  ménage automatique (seuil 90 %) ne libère rien. Les plus gros postes relevés par la livraison : `/var/www`
  4,4 G (dont `/var/www/consulant_bo` 2,6 G), `/var/lib` 4,1 G (dont MySQL 2,5 G), `/opt/consulant_bo_src` 2,7 G,
  `/srv/tfb-landing` 1,6 G, `/root/backups` 960 M, `/swapfile2` 2 G et `/swapfile` 1 G. Rien n'a été touché au
  serveur (la routine ne répare pas le serveur).
- Thèmes 28 (`art-dash-cartes`), 29 (`art-dash-mails`), 30 (`art-connexion-magasin`) et 31 (`art-visio-reunion`)
  toujours « rédigés », non encodés : encodage non tenté, le module ne répond pas.
- Trois mises en ligne depuis `db8bd576` (31/12), toutes écartées : les deux du 01/01 sur la SOP du dashboard magasin
  (documentation d'une routine) et les manuels du 02/01 (documentation). Écartés aussi, hors de
  `shared/deploy.trigger` : l'assistant de campagnes publicitaires du module Social (application Marketing du siège,
  livrée le 01/01 par `marketing/app/deploy.trigger`) et l'audit des réseaux sociaux et budgets sept. → déc. 2026
  avec ses sondes. **Aucun nouveau thème.**
- Mise à jour toujours signalée : 0.0.46 « Le dashboard : l'onglet Concurrence » (page resserrée le 29/12, jamais
  reçue par le serveur).
- Thème 32 toujours « à rédiger » : l'action « Promotions — créer une promotion dans TF Buddy » compte toujours
  0 exécution au 02/01.

## L'autocontrôle qualité par produit, dans l'app Cuisine — maquettes (24/11/2026)

Sam, sur la fiche produit de l'app Cuisine en tablette : « rajouter un bouton autocontrôle qualité (1. cuisson,
2. structure, 3. organoleptique) avec des photos (oui / non) et des corrections, des boutons à variables (mou, très mou,
dur, grosseur de la croûte, retombé après cuisson) ; rapide, intuitif et complet ».

- **Maquettes** : `formation/docs/maquettes/autocontrole-qualite/` (dix captures et une planche, `LISEZMOI.md`). La
  fiche est la vraie page de l'app (`ThaiZu/TFB-Kitchen`), relevée en local ; l'autocontrôle y est greffé et se clique.
- **La grille** (`grilles.json`) : une par catégorie, surchargée par produit ; photo obligatoire / facultative / non
  par étape ; chaque réponse hors cible porte sa cause probable, ce qu'on fait du lot maintenant et le réglage de la
  prochaine fournée. Critères et corrections d'exemple, à valider par la production.
- **4e étape « Présentation »** (même jour, Sam : « est-ce que le produit est semblable à la photo de référence ou au
  planogramme ») : deux critères communs à tous les produits, la photo de la fiche à côté de celle du produit, et la
  case du produit sur le module du planogramme standard du cockpit (`GET /planogramme`), que l'app Cuisine ne lit pas
  encore.
- **Construit dans le cockpit consultant** (même jour, Sam : « construire dans cockpit consultant, avec un lien test
  tablette ») : `consultant/src/autocontrole.php`, la tablette `/consulant_bo/autocontrole/?shop=` et le siège
  `/consulant_bo/autocontrole/grilles.html` (voir `consultant/CLAUDE.md`). Le bouton de la fiche de l'app Cuisine reste
  à poser dans son dépôt : un lien vers la tablette avec `&produit=`.

## La médiathèque et les examens théoriques, dans le rail du portail (26/11/2026)

Deux entrées nouvelles du rail du portail de formation (le détail des routes : `shared/docs/contrat-api.md`, § Formation ·
Médiathèque et § Formation · Examens théoriques).

**Médiathèque** (`src/mediatheque.php`, `public/formation/mediatheque.js`, table `for_mediatheque_video`). Le rail porte
une section *Médiathèque* : **Gérer les vidéos**, puis *Toute la médiathèque ↗* et un lien par collection du catalogue
(*Utilisation du dashboard*, *Production*, *Vente et comptoir*, *Hygiène et sécurité*, *Ouverture et fermeture*).

- La collection *Utilisation du dashboard* reste les vidéos d'instruction tournées sur l'écran (registre
  `panel/public/dashboard/videos/videos.json`) : rien à faire ici quand l'une s'ajoute.
- Les quatre autres reçoivent les **vidéos filmées** : dans *Gérer les vidéos*, choisir la collection, une catégorie
  (texte libre : « Viennoiseries », « Caisse »…), le titre et le résumé en FR et en NL, puis la source — un **fichier**
  (MP4, MOV ou WebM filmé au téléphone, 2 Go au plus, envoyé en morceaux de 4 Mo, gardé sur le serveur) ou un **lien**
  (YouTube, Vimeo, Google Drive, adresse https d'un fichier vidéo) —, une affiche (JPEG) et la durée. La case
  « Publiée » la rend visible dans la médiathèque des magasins ; sans elle, la vidéo reste un brouillon du siège.
  « Voir dans la médiathèque ↗ » ouvre la collection ou la vidéo dans le catalogue.
- Le catalogue (`#/videos`) range tout par collection et catégorie (`#/videos/c/<collection>[/<catégorie>]`), une
  vidéo à `#/videos/v/<id>` (une vidéo filmée : `m<id>`), avec sa recherche. Tests : `php formation/bin/tests_mediatheque.php`.

**Examens théoriques** (`src/examens.php`, `public/formation/examens.js`, tables `for_exam_*`). Rail › Formation ›
**Examens théoriques** (`#/rfexamens`) : la banque de questions des candidats franchisés, que le CRM lit pour faire
passer l'examen dans l'application du candidat (`GET /formation/examens/banque`). Rien n'entre dans un examen sans
validation ici.

- `#/rfexamens` : les thèmes — questions validées, brouillons, à revoir, nombre de questions tirées, seuil de réussite,
  questions bloquantes, actif ou non.
- `#/rfexamens/questions[/<thème>]` : la banque, filtrée par thème et par statut (Brouillon, Validée, À revoir, Écartée) ;
  cocher des questions, puis « Valider les N questions cochées ».
- `#/rfexamens/q/<id>` : une question — énoncé FR | NL, type (QCM · 1 bonne, Vrai / faux, Plusieurs bonnes, Mise en
  situation), réponses, explication lue après correction, source (contrat de franchise, standard, programme de
  fidélité, guide, autre), bloquante ou non ; « Valider la question », « Remettre en brouillon », « Écarter »,
  « Supprimer » (impossible pour une question déjà validée : l'écarter). Une question *à revoir* montre sa source avant
  et maintenant. `#/rfexamens/nouvelle[/<thème>]` crée une question en brouillon.
- `#/rfexamens/releve` : **la relecture mensuelle** (la routine) — la dernière relecture, à qui part le rapport,
  « Relire maintenant ». Elle tourne seule une fois par mois (`bin/examens_cron.sh`, cron 06:20) : une question validée
  dont la source a changé passe *à revoir*.

## Le manuel « L'équipe IA » (05/12/2026)

Sam : « faire un nouveau document dans les documents de formation dédié aux AI agents : une page générale pour expliquer
le fonctionnement, une page par agent pour expliquer ce qu'il fait (analyse, action…) », puis : un 7e manuel du catalogue,
« pour tout le monde » (le siège avec le magasin), français et néerlandais, et « un tableau avec ce que les assistants ont
comme fonction principale et ce qu'ils doivent faire ».

- **Où.** Catalogue des manuels, `#/m/equipe-ia` (couverture Abricot, texte Ruby, quatre portraits). 32 pages A5 au
  05/12/2026 : « Comment fonctionne l'équipe » (2 pages), « Qui fait quoi » (3 pages), puis chaque agent — sa page pour le
  magasin (ce qu'il mesure, ce qu'il propose, ce qu'il fait seul, à lui demander, ce qu'il ne fait pas), puis « Au siège »
  (ce qu'il suit, ce qu'il doit faire, ses points de contrôle, son rapport au PDG).
- **D'où viennent les textes.** D'aucun fichier du manuel : `GET /formation/equipe-ia` (`src/equipe_ia.php`) lit le réglage
  des postes chez Troop (op `manuel`, `trooper/src/equipe_boutique.php`) et les règles du dashboard
  (`panel/src/assistant_agents.php` : la rangée, l'« à faire », le bouton ; `offres_agent.php` : les relances du Spécialiste
  vente ; `assistant_rapports.php` : les lignes du rapport propre au magasin de quatre agents, demandées sans source). Un point haut changé au back office de Troop est au manuel dans les dix minutes.
- **Le néerlandais.** Une traduction par texte français : `data/formation/equipe-ia/nl.json` (le semis), puis la table
  `for_equipe_ia_texte` (elle prime), écrite par `PUT /formation/equipe-ia/textes`. Ce que l'écran du dashboard montre en
  français (les questions toutes prêtes d'un agent, un bouton) reste en français, entre guillemets ; le nom d'un agent est
  traduit (Sam : « corrige le nom des agents en néerlandais »), et sa page rappelle le nom que l'écran montre.
- **La mise en page.** Les blocs `{html, neuve}` du catalogue ; `neuve: 'suite'` (nouveau) : une page neuve seulement si
  l'entrée en est encore à sa première page — « Au siège » ouvre sa page, sauf quand un bloc du magasin a déjà débordé.
  Les classes `.ia-*` de `catalogue.css` ; `ds.css` donne 820 px au moins à toute table : annulé dans les pages.
- **Le dépliant** (Sam : « oui ») passe à 9 pages et 7 manuels : page 9 « L'équipe IA », « Manuel n sur 7 », « Page n / 9 » ;
  ses trois nombres (agents, questions mesurées, humeurs) sont lus dans `/formation/equipe-ia`.
- Conception, captures et aperçu local : `docs/maquettes/manuel-agents-ia/`. Tests : `php formation/bin/tests_equipe_ia.php`.
