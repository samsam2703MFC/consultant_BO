# Posts : un produit hors gamme et campagnes — maquette (12/12/2026)

Sam, devant « Que mettent vos posts en avant ? » (Assistant IA › Community manager › Sa réponse, Halle) : « ici je n'ai
pas de solution si le produit n'est pas dans la liste : soit faire le même process avec les produits que je mets dans le
chat de l'agent, soit mettre une checklist avec les produits, catégories ou gammes que je veux promouvoir et faire le
post ; fais une maquette avec les solutions les plus adaptées au franchisé, qui n'est pas technique et n'a pas le temps ».

Aujourd'hui (`ipvEcranProduits`, `dashboard.js`) : seulement la gamme en cours et les campagnes du réseau ; le pied dit
« Un autre produit n'a pas de post ici ».

| Écran | Capture |
|---|---|
| Avant (capture de Sam) | `avant.png` |
| Après 1 : **Un autre produit, sans rien taper** — sous la gamme, les 6 meilleures ventes du magasin sur 4 semaines (un clic), puis les catégories et « Chercher un produit… » | `apres-1-un-autre-produit.png` |
| Après 2 : **une catégorie ouverte** — ses produits les plus vendus d'abord, et « Toute la viennoiserie » = 1 post « La gamme » avec les 3 plus vendues | `apres-2-une-categorie.png` |
| Après 3 : **le dire à l'agent** — « des posts sur les croissants et les couques, sans prix » : l'agent coche à droite (bloc « Demandés dans le chat »), éteint le prix ; même suite, « Créer les posts » | `apres-3-par-le-chat.png` |
| Après 4 : **l'agent demande quand ce n'est pas clair** — « le pain » : les trois pains les plus vendus en boutons, ou « Tous les pains » | `apres-4-l-agent-demande.png` |
| Avant 5 : **le brief, « Les produits »** — la gamme en cours, les campagnes du réseau, « Choisissez pour moi » (dessiné d'après `iabQuestion`) | `avant-5-brief-produits.png` |
| Après 5 : **le brief, même ouverture** — la gamme du moment, les meilleures ventes d'un clic, une catégorie, « Choisissez pour moi » (les meilleures ventes), ou l'écrire en bas | `apres-5-brief-produits.png` |

Données réelles de Halle (4) lues par l'API de TF Buddy le 12/12/2026, en lecture seule :
`/shops/4/products/available?include=webshop` (produits au webshop, catégories, photo du webshop) et
`/shops/4/statistics/sales/product-category-groups` (ventes du 14/11 au 11/12). Photos : celles du webshop.

    node panel/docs/maquettes/posts-autres-produits/capturer.cjs

## Recommandation

Les deux ensemble, une seule liste : **après 1 et 2** (rien à taper : les meilleures ventes d'abord, une catégorie en
un clic, la recherche pour le reste) **et après 3 et 4** (le chat coche dans la même liste). Pas de grande checklist de
tout le catalogue (473 produits à Halle) : trop long pour un franchisé pressé. Ensuite, rien ne change : mises en page,
prix, variations, posts prêts, calendrier, « Programmer ».

## Ce que cela demande

- **Le relais** (`src/assistant_posts.php`, `…/posts/produits`) : une source de plus, « autres » — les produits au webshop
  du magasin (`webshop_active`, en vente ici), rangés par groupe de catégorie, et les 6 meilleures ventes (4 semaines,
  par l'API, jamais en SQL).
- **Le Marketing** (`/integration/franchise/prets`) : accepter un produit hors gamme et campagne (il le refuse
  aujourd'hui : « vérifie la source ») ; « La gamme » d'une catégorie = 2 ou 3 produits d'une même catégorie.
- **L'agent** (après 3, 4) : lire le texte libre pour les produits (aujourd'hui « le texte libre n'est pas lu ») — un
  champ de plus à la FIN d'`amSchema` (`produits` : les noms compris), que le serveur rapproche des produits du webshop du
  magasin ; rien d'autre n'entre (pas de produit inventé). Plusieurs possibles : l'agent demande.

## Réponses de Sam (12/12/2026)

- **Quels produits** : ceux du webshop du magasin.
- **Le réseau** : « si c'est en webshop, c'est dans la gamme » — un produit au webshop du magasin se met en avant comme
  un produit de la gamme en cours, sans validation de plus (les règles de « Créer un post » restent : quota, heures,
  validation du réseau quand elle s'applique).
- **Le brief** : oui, même ouverture (après 5).
- Reste : la liste et le chat ensemble, ou l'un seulement ?

## Questions (posées le 12/12/2026)

1. **Les deux** (liste et chat, recommandé), ou seulement l'un ?
2. **Quels produits** : tout ce qui est au webshop du magasin (recommandé), ou tout ce qui est en caisse ?
3. **Le réseau** : un produit hors gamme et campagne peut-il être mis en avant librement, ou faut-il la validation du
   réseau comme pour « Créer un post » ?
4. **Le brief** (« Les produits ») : même ouverture (meilleures ventes, catégories, chercher) ?

## Code (12/12/2026, Sam : « code liste, chat et brief et mets en ligne »)

| Geste | Capture |
|---|---|
| La liste : la gamme cochée, « Un autre produit » ouvert, vos 6 meilleures ventes d'un clic, les catégories, chercher | `code-1-un-autre-produit.png` |
| Une catégorie ouverte, les plus vendus d'abord ; « Toute la catégorie » = 1 post « La gamme » avec ses 3 plus vendus | `code-2-une-categorie.png` |
| Le chat : « les croissants et les couques, sans prix » → cochés à droite, prix éteint, « Créer les 7 posts » | `code-3-par-le-chat.png` |
| Le chat : « le pain » → l'agent demande (les trois plus vendus, « Toute la catégorie »), ce qui était coché reste | `code-4-l-agent-demande.png` |
| Le brief : « Les produits » avec la gamme du moment, les meilleures ventes, une catégorie, « Choisissez pour moi » | `code-5-brief-produits.png` |
| Un nom mal orthographié (12/12/2026, Sam : « canneloni ») : le produit au nom proche, dit et coché ; un clic le retire ; « Chercher un produit… » aussi | `code-6-nom-mal-orthographie.png` |

- **Marketing** (`marketing/app/api/social/src/agentboutique.php`) : sources `webshop` (`sfAbWebshop`, groupes de
  catégorie ; catalogue v5 avec `groupe`), ventes 28 jours (`sfAbVentes`, `/shops/{s}/statistics/sales/product-category-groups`,
  gardées 6 h), `meilleures` (`sfAbMeilleures`), `gammes` à `…/prets` ; le brief sans produit prend aussi les meilleures ventes.
- **Relais** (`panel/src/assistant_posts.php`) : `rang`, `nombre`, `meilleures` passent ; `gammes` part (lisibles, trois au
  plus) ; `agpMots`, `agpComprendre` (à égalité entre deux catégories : pas de « Toute la catégorie »).
- **Modèle** (`panel/src/assistant_magasin.php`, `assistant_agents.php`) : `produits {noms, prix}` à la fin d'`amSchema`,
  `amProduitsDemandes` ; la consigne au community manager dans `agtCadre`.
- **Écran** (`dashboard.js`, `dashboard.css`) : `ipvAutre`, `ipvChatBloc`, `ipvTout`, `ipvChercher`, `ipvChatAppliquer` ;
  `iaProduitsRecu`, `iaProduitsFil`, `iaProduitChoisir` ; la question « Les produits » du brief (`iabIdsSource`, `.iab-sec`).
- **Tests** : `php panel/bin/tests_assistant_posts.php`, `php panel/bin/tests_assistant_agents.php`, recette du Social
  (`marketing/app/api/social/bin/tests.php`). Gestes au banc (le vrai `agpComprendre` sur les produits du banc) :

      node panel/docs/maquettes/posts-autres-produits/capturer-code.cjs <banc>

- **Pas encore vu en ligne** : le vrai Marketing et ses lectures de TF Buddy (ventes), le vrai modèle qui remplit `produits`.
