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
