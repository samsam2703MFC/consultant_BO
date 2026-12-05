# Trooper, community manager des franchisés : l'audit Google de la boutique

Conception du 05/12/2026. Dépôts touchés : `marketing` (module Social, écran « Créer un post ») et `consultant_BO`
(API du cockpit, Troop).

## Intention

Le 05/12/2026, Sam a demandé que le community manager des franchisés (Trooper, dans « Créer un post ») sache aussi
rendre « ce type de réponse : Audit SEO Google boulangeries ». Il a précisé : « pour le moment on ne parle que du
community manager des franchisés ».

Après avoir lu l'audit, le franchisé doit pouvoir passer à l'action : « corriger lui-même sa fiche Google, publier
certains posts, répondre à ses avis, ou autre chose ».

Approche choisie par Sam : **A**. Trooper rédige l'audit dans son chat, et le serveur lui fournit les faits.

## Objectifs

- Dans le panneau de Trooper (onglet « Trooper » de « Créer un post »), un bouton **Audit Google** rend l'audit de la
  boutique connectée.
- L'audit a trois parties :
  - **Fiche** : ce qui est faux ou manque sur la fiche Google ;
  - **Classement** : la place de la boutique sur les recherches locales suivies ;
  - **Avis** : la note, le nombre d'avis et les avis sans réponse.
- Chaque constat qui demande un geste porte une seule action, que le franchisé peut faire tout de suite :
  - **Corriger sur Google** ouvre sa fiche ;
  - **Créer ce post** ouvre l'agent Trooper avec l'idée déjà remplie ;
  - **Répondre** ouvre « Avis Google » sur les avis sans réponse, mais seulement ceux que la boutique peut traiter
    elle-même.
- Les chiffres, rangs et écarts viennent du serveur. Trooper n'écrit que ses phrases, comme pour ses propositions
  (`api/social/src/trooper.php` : « les faits viennent du serveur ; l'IA ne fait qu'écrire »).
- Il n'y a qu'un seul relevé Google, celui de « Visibilité Google » du cockpit. L'audit et le cockpit disent donc la même chose.

## Non-objectifs

- Modifier la fiche Google depuis l'application. Il faudrait l'API Business Profile, avec l'accès du propriétaire de la fiche.
  Le bouton ouvre Google, c'est tout.
- Les requêtes tapées sur le site et sa position dans Google (Search Console).
- Une conversation libre sur l'audit, du genre « comment je corrige mes horaires ? ». L'audit est une réponse ; ses
  actions repartent dans les parcours existants.
- Troop du PDG (cockpit) et le socle Trooper multi-clients (dépôt WSB) : plus tard. Rien ici ne doit les empêcher.
- Un écran « Audit Google » séparé, sous forme de tableau (approche C) : il pourra venir après.

## Anti-objectifs : ce qui serait un échec même si ça marche

- **Un audit qui invente** : un rang, une note ou un écart qui n'a pas été relu chez Google. Si le relevé manque, l'audit
  le dit ; s'il est ancien, il donne sa date.
- **Présenter comme celle du franchisé une correction qu'il ne peut pas faire.** Les écarts du site du réseau
  (atelierby.be) et une fiche non raccordée sont à corriger par le réseau : l'audit l'écrit, sans bouton.
- **Un écran chargé** : pas de badges, de pastilles ni de bande de couleur. La couleur du texte porte l'état, les
  explications vont au survol (règle du design system, §2).

## Les approches (rappel du choix)

| | Approche | Ce qu'elle coûte | Choix |
|---|---|---|---|
| A | Trooper rédige l'audit dans son chat ; le serveur lit le relevé du cockpit (son API) et les avis | Dépend de la fraîcheur du relevé du cockpit ; la rédaction est payée par le budget de Trooper de la boutique | **retenue par Sam** |
| B | Trooper interroge Google lui-même | Doublon de Visibilité Google : deux relevés qui peuvent se contredire, un coût Google en double | écartée |
| C | Un écran « Audit Google » séparé (tableau) | Ce n'est plus « Trooper qui répond » | plus tard, éventuellement |

## Ce qui existe déjà

- **Visibilité Google** (cockpit, `consultant_BO/marketing/src/visibilite_google.php`). Son relevé est gardé dans
  `ceo_app_setting.visibiliteGoogle`. Par magasin, il contient :
  - la fiche (nom, catégorie, horaires, lien, téléphone, photos, statut) ;
  - les écarts entre la fiche et le site, triés par gravité. Chacun a un champ `ou` : `google`, `site` ou `cockpit` ;
  - le rang sur 7 recherches (boulangerie, sandwiches, cougnous, galettes ; en néerlandais à Halle), avec les rangs du
    relevé précédent.

  `GET /visibilite` le lit. `POST /visibilite/sync {magasinId?}` relit Google, à la main seulement : il n'y a pas d'horloge.
- **Avis Google** de l'espace boutique (module Social, `sfGoogle` et `socGoogleEcran`) : la note, le nombre d'avis, les
  avis à traiter, et la cible du réseau.
- **Le chat de Trooper** : le module Social appelle Troop de serveur à serveur
  (`consultant_BO/trooper/public/trooper/api/boutique.php`, `X-Service-Token`). Il y a une conversation par boutique,
  avec le rôle `boutique` et un seul outil, `proposer_posts`. Elle est comptée dans le budget du mois de la boutique
  (500 € montrés, 100 € réels).
- Le module Social appelle l'API du cockpit par `BoCockpit::requete`, avec le cookie du siège. Un franchisé n'a pas ce
  cookie : pour lui, il faut le jeton de service. Celui-ci n'ouvre que les routes de `erpRouteIntegration`
  (`consultant_BO/shared/src/erp_cles.php`), et `/visibilite` n'y est pas.

## La conception

### 1. Cockpit (consultant_BO)

- Ajouter `GET /visibilite` à `erpRouteIntegration`. C'est une lecture, avec le jeton de service.
  - La route rend tous les magasins. Le module Social ne garde que la boutique de la session franchisé : la boutique
    vient de la session, jamais de la requête.
  - Le champ `connecteur` (`GoogleApi::statut()`, avec `empreinte`, un morceau de la clé Google) est retiré de la
    réponse donnée au jeton de service.
- **Une horloge hebdomadaire de relecture**, le lundi matin, sur le modèle des autres horloges du cockpit
  (`…/cron?jeton=`, posées par `shared/bin/deploy.sh` dans `/etc/cron.d`). Sa route est ajoutée à `accesHorloge`.
  - Elle relit les 4 magasins : environ 8 appels Places par magasin, soit 32 par semaine, environ 130 par mois.
    C'est l'estimation de la maquette Visibilité Google.
  - Sans elle, l'audit montrerait un relevé figé à la dernière relecture faite à la main.
- Test : `marketing/tests/visibilite/run.php`, et l'ouverture de la route au jeton dans les tests de l'accès.

### 2. Troop (consultant_BO/trooper)

- Nouvelle opération de serveur à serveur `audit_google`, avec en entrée
  `{client, boutique: {id, nom}, faits: {fiche, classement, avis}}`.
  - Troop écrit dans la conversation de la boutique, avec le même rôle `boutique` et la même humeur, et le tutoiement
    du community manager.
  - Son outil de fin est `rendre_audit` : `{phrase, fiche, classement, avis}`, une à deux phrases par partie, sans
    chiffre qui ne soit pas dans les faits.
  - La phrase est gardée pour « Écouter », comme `proposer`.
- Le coût passe par le budget du mois de la boutique (plafond, 402 « budget épuisé »), comme ses conversations.
- Test : `trooper/tests/boutiques.php`, avec l'opération, son refus hors budget et son plafond.

### 3. Module Social (marketing, `api/social`)

- **`GET /franchise/assistant/audit`** (`relire=1` : recalculé). La route suit l'onglet « Trooper », où vit le bouton :
  elle est sous `/franchise/assistant`, ouverte comme lui. Fermer le modèle « Avec Trooper » (`fp-trooper`, l'écran
  « Ses propositions ») ne la ferme pas. La réponse est gardée 24 h par boutique dans un réglage
  du module (`trooper_audit_<boutique>`), sans nouvelle table.
  - `releve` : `{le, ancien}`. `ancien` est vrai au-delà de 14 jours.
  - `fiche` :
    - `{lien, ecarts: [{gravite, quoi, detail, qui}]}` ;
    - `qui` vaut `vous` pour un écart `google`, et `reseau` pour un écart `site` ou `cockpit` ;
    - `lien` est l'adresse de la fiche (`profile_url` de la réputation, sinon Maps par `placeId`).
  - `classement` :
    - `[{theme, nom, requete, rang, total, avant, devant}]` ;
    - `rang` vaut 0 quand la boutique n'est pas dans les 20 premiers ;
    - `avant` est le rang du relevé précédent ;
    - `devant` donne les noms des 3 premiers, tels que Google les rend.
  - `avis` : `{note, n, cible, aRepondre, reseau}`, comptés comme l'écran « Avis Google » : même période (un an),
    mêmes règles.
    - `aRepondre` : les avis ouverts que la boutique traite elle-même (`socComResponsable`).
    - `reseau` : ceux que le réseau prend en charge. Par défaut, ce sont les avis rouges et ceux en retard. Ils sont
      dits sans bouton : « le réseau y répond ».
    - Si le réseau cache les avis Google aux boutiques (`voirAvisGoogle`), il n'y a pas de partie Avis.
  - `actions` :
    - l'idée de post de chaque thème où la boutique n'est pas dans les 3 premiers, et seulement si la boutique vend ses
      produits en ce moment (son catalogue, ses gammes en vente). Pas d'idée galette en été, par exemple. La forme de
      l'action est à décider par Sam, voir « Question ouverte » ;
    - « Répondre » quand `aRepondre` > 0 ;
    - « Corriger sur Google » quand un écart est marqué `vous`.
  - `trooper` : ses phrases `{phrase, fiche, classement, avis}`, ou `null` quand Troop est injoignable ou que le budget
    est épuisé. Dans ce cas, des phrases simples écrites depuis les faits, avec la `raison`.
- La lecture du cockpit se fait par `BoCockpit::requete`. Sans cookie du siège, elle envoie le jeton de service
  (`X-Service-Token`, clé commune `erp_jeton_service` lue par `Keys::get`). C'est une lecture d'API, pas une lecture
  de table.
- La correspondance des numéros de boutique passe par `socGoogleShopIds()`, comme la réputation.
- Registre (`docs/API_REGISTRY.md` §16) et OpenAPI avant le code. Recette (`api/social/bin/tests.php`) :
  - 200 ;
  - une boutique hors session refusée ;
  - le cockpit injoignable ;
  - un relevé absent, un relevé ancien ;
  - le budget épuisé ;
  - aucun chiffre inventé : les faits sont rendus tels quels ;
  - deux passages de suite.

### 4. L'écran (marketing, `src/views/franchise/AssistantCM.tsx`)

- Un bouton **Audit Google** dans le panneau de Trooper, sous le champ « Une idée ? Dis-la-lui… ».
- L'audit s'affiche dans la colonne principale, à la place des questions (combien de posts, quels jours). Un lien
  « Revenir aux posts » ramène aux questions.
- Pendant le calcul, la bulle dit « Je relis ta fiche Google… ». Ensuite, elle porte la phrase de Trooper.
- Trois blocs, Fiche, Classement et Avis, chacun en lignes alignées : le constat, puis son action à droite. Le rouge
  veut dire « à faire », le vert « bon ».
- En pied : « Relu chez Google le 01/12 ». S'il est ancien, ce texte est en rouge avec la raison au survol.
- Les actions :
  - **Corriger sur Google** ouvre `fiche.lien` dans un nouvel onglet ;
  - **Créer ce post** repart sur l'agent Trooper avec l'idée remplie (`ideeVoulue`, déjà utilisé depuis « Créer un post ») ;
  - **Répondre** ouvre « Avis Google » sur les avis non traités.
- Maquette avant / après avant de coder : `docs/maquettes/trooper-audit-google/`.

## Les décisions de Sam

- Seulement le community manager des franchisés, pour l'instant.
- Les trois actions : corriger la fiche, publier des posts, répondre aux avis.
- L'approche A.

## « Créer ce post » : les deux (décision de Sam, 05/12/2026)

Trooper ne prépare que des posts Facebook et Instagram, et le module ne publie rien sur Google. Or le classement mesuré
est celui de Google Maps, qu'un post Facebook ou Instagram ne fait pas monter directement. Le vrai levier, d'après la
maquette Visibilité Google, c'est ce qui est sur la fiche : ses produits et ses actualités.

Sam a choisi **les deux**. Chaque ligne du Classement qui appelle une action porte deux boutons :
- **Créer ce post** : l'agent Trooper s'ouvre avec l'idée remplie, et le post Facebook / Instagram suit les règles
  habituelles. L'idée ne promet aucun gain de classement.
- **Copier pour Google** : un texte court qui reprend le mot de la recherche (« koekebrood »…) et les produits en vente.
  Trooper l'écrit pendant l'audit (champ `google` de chaque action dans `rendre_audit`, 750 caractères au plus, sans
  lien). Le bouton le copie et dit où le coller : « Ajouter une actualité » de la fiche, ouverte par `fiche.lien`.
  Son début s'affiche sous la ligne. Sans Trooper (injoignable, budget épuisé), il n'y a pas de texte pour Google, et
  pas de bouton.

## Décisions prises en relisant le code (à vérifier par Sam)

- La route suit l'onglet « Trooper » (`/franchise/assistant/audit`), pas le modèle « Avec Trooper ».
- « Répondre » ne compte que les avis que la boutique peut traiter. Ceux du réseau sont dits sans bouton.
- Une idée de post n'est proposée que si la boutique vend les produits du thème en ce moment.

## Laissé au constructeur

- Le texte exact des phrases simples sans Trooper.
- Le seuil d'un relevé « ancien » : 14 jours proposé.
- Le jour et l'heure de l'horloge : lundi, avant 7 h, proposé.
- L'ordre des recherches dans « Classement » : les rangs les plus faibles d'abord, proposé.
