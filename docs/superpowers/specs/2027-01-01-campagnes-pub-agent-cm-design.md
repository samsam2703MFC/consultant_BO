# Créer et copier une campagne publicitaire avec l'agent du marketing — écarts et choix (01/01/2027)

> **Corrigé le 01/01/2027, le lot livré.** L'agent est le **Spécialiste marketing (MET‑22)**, pas le Community
> manager. Sam : « Ce que je voulais dire, l'agent IA responsable marketing, pas le community manager. Le community
> manager rédige les posts et crée les designs suivant le design system. Le marketing décide quoi, quand et
> combien. » Son « Met 26 » du matin visait donc le poste marketing. Le nom de ce fichier (`-agent-cm-`) reste celui
> d'origine, pour ne pas casser les renvois. Maquette avant/après de la correction :
> `marketing/app/docs/maquettes/agent-marketing-campagnes-pub/`.

Demande de Sam, le 01/01/2027 : « Donne-moi les options possibles dans le module marketing. Dans le module
marketing, recrée-moi ou adapte-moi les 3 options possibles avec un assistant, si possible un assistant AI qui
m'aiderait à soit copier, soit créer, faire un système complet pour que je puisse créer moi-même pour les magasins
et pour la marque les campagnes publicitaires. »

Maquette validée : `marketing/app/docs/maquettes/assistant-campagnes-pub/`.

## Choix de Sam (01/01/2027)

Répondu en trois mots — « Met 26 / créer en pause / siège » :

1. **L'agent est le Spécialiste marketing, MET-22** (corrigé le jour même ; voir l'encadré en tête). Il reprend le
   patron de l'agent du Community manager — une question à la fois (`cmpublication.php`, `PanneauCm.tsx`) — avec son
   portrait à lui. Le partage : le marketing décide quoi, quand et combien ; le community manager rédige les posts
   et fait les visuels, donc c'est à lui que l'agent passe la main à l'étape 4 quand il n'y a pas de publication à
   reprendre.
2. **Il crée la campagne en pause chez Meta.** Il ne s'arrête pas au récapitulatif : il passe les contrôles de
   l'étape 6, puis crée campagne, ensembles et publicités avec `status: PAUSED`. Le siège réveille.
3. **Le siège seul.** Pas de création depuis l'espace boutique ; le budget par magasin
   (`trooper-budget-pub`, 04/12/2026) reste fermé pour ce lot.

Non tranchés, défauts retenus et annoncés à Sam : la **copie fidèle est gardée** (c'est la deuxième de ses trois
options) ; les montants restent **en złotys, sans conversion**.

## Ce qui existe (à réutiliser)

- `api/social/src/ads.php`, `socAdCreate` : le seul chemin vers Meta. Prend un `spec` d'assistant et pose les quatre
  objets. **`'status' => $w['status'] ?? 'PAUSED'` est déjà le défaut** : créer en pause n'est pas un pouvoir neuf.
- `api/social/src/pubassistant.php` : brouillon par personne, liens et UTM, répartition du budget au prorata des
  ventes de la caisse sur 28 jours (`socVentesApi`), contrôles avant envoi, estimation `delivery_estimate`,
  publics enregistrés, traduction NL.
- `api/social/src/cmpublication.php` + `src/views/social/PanneauCm.tsx` : le patron « une question à la fois »,
  déterministe, reprenable, repris d'un onglet à l'autre. C'est là que l'agent de la pub se branche.
- `api/social/src/metacampagnes.php` : l'import des campagnes faites hors module, `meta-{campaign_id}`,
  `SOC_COMPTE_STATUTS` (3 = « impayé »), `socCampagneMetaObjets`.
- `src/views/social/NouvellePub.tsx` : l'assistant six étapes, `RepartirDe` (ligne 1074) et « Dupliquer pour
  {magasin} » (ligne 2192) — la duplication entre pubs du module.
- `account: 'boutique' | 'reseau'` : magasins et marque sont déjà deux chemins dans `socAdCreate`.

## Ce qui manque

1. **Un `spec` à partir d'une campagne importée.** Aujourd'hui `RepartirDe` filtre
   `a.origin !== 'meta' && a.spec` : une campagne de l'agence n'a pas de `spec`, donc elle est invisible. Il faut
   relire ses ad sets et ses créas chez Meta et en fabriquer un `spec` partiel, **en disant ce qui n'est pas
   lisible** plutôt qu'en le devinant (règle du dépôt : pas de données inventées).
2. **La duplication native.** `POST /{campaign_id}/copies` (`deep_copy=true`, `status_option=PAUSED`) n'est appelée
   nulle part. La copie revient comme une campagne importée : hors contrôles, hors Retour sur campagne — à écrire
   dans l'écran.
3. **L'agent de la pub.** Un jeu de questions déterministes (pour qui → quoi → quand → où l'on envoie → combien),
   qui remplit le `spec`, passe les contrôles existants, puis appelle `socAdCreate`. Sur le modèle de
   `cmpublication.php` : conversation rangée, reprise à la dernière question, 409 sur une question dépassée.
4. **L'entrée à trois chemins**, avec « pour qui » (un magasin, plusieurs, la marque) avant les trois options.

## Écarts avec la spec d'API, à garder en tête

- Les routes nouvelles suivent `docs/API_STANDARD.md` autant que la cohabitation le permet ; l'écart résiduel va au
  registre. Les routes existantes ne changent ni de chemin ni d'enveloppe (§20).
- Rien ne se lit en SQL direct hors du module : les ventes passent par l'API TF Buddy, les campagnes commerciales
  par l'API du Marketing.
- Le compte publicitaire est **impayé** (`account_status` 3) : tout ce qui sera créé existera sans diffuser. Les
  écrans le disent déjà, il faut que l'agent le dise aussi avant de créer.

## Fait le 01/01/2027

Lot 1 — `api/social/src/pubreprise.php` : `GET /pub/reprise/{id}` et `POST /pub/copier`, plus l'ouverture de
« Repartir d'une pub existante » aux campagnes de l'agence et le bouton de copie fidèle.

Lot 2 — `api/social/src/pubagent.php` et `src/views/social/PanneauMktPub.tsx` : l'agent, sept questions, création en
pause. (Codé d'abord pour le Community manager, basculé sur le Spécialiste marketing le jour même.) Trois choses que le code a apprises en chemin, et qui n'étaient pas dans la maquette :

- **Le ciblage entier est lisible** chez Meta (l'import ne demandait que la zone) : la maquette disait faux, elle est
  corrigée.
- **Le bénéficiaire DSA** est obligatoire pour diffuser dans l'UE et les contrôles du module le tenaient déjà :
  l'agent reprend le réglage `meta_dsa` plutôt que de l'inventer, et sans lui il ne crée pas.
- **Pour la marque**, c'est le compte réseau qui paie : les magasins n'ont pas besoin du leur, et les écarter aurait
  vidé la liste.

Lot 3 — `ParOuCommencer` dans `src/views/social/NouvellePub.tsx` : l'entrée aux trois chemins, avec le « pour qui »
qui les précède et se transmet à l'agent. Les trois chemins ne sont pas trois écrans : le premier amène au bloc de
reprise du lot 1, le deuxième appelle la copie du lot 1, le troisième ouvre l'agent du lot 2.

## Ce qu'on ne fait pas dans ce lot

- Pas de création depuis l'espace boutique, pas de plafond par magasin.
- Pas de conversion de devise.
- Pas de reprise automatique du ciblage détaillé que Meta ne rend pas : il est redemandé.
