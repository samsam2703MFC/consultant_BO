# Les posts prêts : plus de promotion inventée, les menus de TF Buddy (maquette, 11/12/2026)

Sam, devant les posts prêts d'une galette frangipane de Halle (`avant-posts-prets.png` : « −10 % » et « 4+1 » sur le
visuel) : « ne pas inventer de promotions », « seulement celles dispo dans TFB », « par contre tu peux rajouter les menus
si un des déclencheurs est dans le produit sélectionné ».

## D'où viennent les promotions inventées

Les posts prêts (`sfAbPrets`, `agentboutique.php`) tournent sur tous les modèles du réseau à produit. Deux portent leur
propre promotion : « Promotion en % » (`fp-remise`, 5 à 30 %) et « Offre spéciale » (`fp-offre`, « 4+1 », « 2+1 »…) ;
`sfCmNormaliser` (`assistant.php`) leur donne la remise la plus basse ou la première offre. Rien n'est lu dans TF Buddy.
Le même chemin sert au brief du community manager (« Oui, −15 % », « Oui, une offre »), au modèle de brief « La promo
de la semaine », au tiroir d'un post (« Votre promotion : − … % ») et aux posts que l'IA propose.

## Ce que montre la maquette

| Fichier | Ce que c'est |
|---|---|
| `avant.png` | La capture de Sam et l'origine des promotions inventées |
| `apres-1-galette-sans-promo-inventee.png` | La même galette : trois posts au modèle « Produit du jour », « Sans promo » grisé (ni promotion ni menu dans TF Buddy), « La promotion » éteinte ; L'étiquette corrigée (le nom passait sous le prix) |
| `apres-2-menu-tfb.png` | Un sandwich déclencheur du « Menu Lunch » : le menu ouvert sur la carte (promotions TF Buddy, puis menus TF Buddy), deux posts avec le menu (La promotion, L'étiquette) |
| `apres-3-brief-et-tiroir.png` | Le brief : la question de la promotion liste ce que TF Buddy a pour les produits choisis ; le tiroir : plus de remise tapée |

Les visuels sont dessinés par le vrai moteur (`banc/rendre.php`, une copie du moteur avec le menu et l'étiquette
corrigée, écrite dans la sortie seulement) :

    php panel/docs/maquettes/posts-promos-tfb/banc/rendre.php marketing/app/api/social panel/docs/maquettes/posts-promos-tfb/img/rendus
    node panel/docs/maquettes/posts-promos-tfb/capturer.cjs

## Les menus de TF Buddy

Un menu (`/admin/product-menus`) a des **déclencheurs** (`triggers` : un produit, une catégorie ou un groupe) et des
formules (prix fixe, ou prix du produit + un supplément ; des étapes de choix). `GET /webshop/shops/{s}/products/{p}/menus`
(public) rend les formules ouvertes pour ce produit, c'est-à-dire celles dont il est un déclencheur, les jours où la
boutique les vend. Lu le 11/12/2026 : Halle, « Brie, Pommes & Miel » (2300013) et « Tomates & Mozzarella » (2300011) →
« Menu Lunch · & Boisson », 5,80 € + 2 € = 7,80 €, une boisson (Coca-Cola, Coca-Cola Zero, IceTea), un dessert au choix
(Brownies, Pommes & Amandes). La galette n'en a pas. Le Marketing lit déjà cette route (`socNavOffres`, les « formules »
de « Créer un post »).

Les promotions de TF Buddy (`/admin/promotions/*`) ne se lisent pas d'ici (401, compte admin) : celles de la vue 3 sont
des exemples. Le serveur du Marketing, lui, les lit (`socPromotions`).

## Ce qui change (proposé)

1. **Aucun modèle à promotion propre dans les variations** : « Promotion en % », « Offre spéciale » (et un modèle à prix
   promotionnel) ne sont plus tirés par les posts prêts ; ils ne servent qu'à porter une promotion de TF Buddy. « La
   promotion » ne se dessine qu'avec une promotion ou un menu de TF Buddy.
2. **Les menus** comme les promotions : dans « Promo ▾ » (section « Menus TF Buddy »), et un post de plus « avec le
   menu » par produit déclencheur (comme « avec la promotion »). Le serveur relit le menu (prix, jours) ; seul son numéro
   passe le relais. Sur le visuel : le nom du menu en accroche, son prix en pastille ou en grand, ce qu'il comprend dessous.
3. **Le brief** : « Une promotion ? » liste les promotions et les menus de TF Buddy pour les produits choisis (une qui
   commence après les posts : grisée) ; plus de « −15 % » ni d'offre à choisir. « La promo de la semaine » devient « Les
   promos du réseau ». Une remise ou une offre proposée par l'IA qui n'est pas dans TF Buddy est retirée par le serveur.
4. **Le tiroir** d'un post : « Promotion » choisit parmi TF Buddy, plus de remise tapée.
5. **L'étiquette** : le nom s'arrête avant le prix.

## Les questions

1. D'accord pour ne plus jamais tirer « Promotion en % » et « Offre spéciale » dans les variations (1) ?
2. Les menus : un post de plus par produit déclencheur, allumé par défaut comme la promotion (2) ?
3. Le brief et le tiroir sans remise tapée (3, 4) ?
4. L'étiquette corrigée dans le même lot (5) ?
