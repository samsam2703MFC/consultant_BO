# Maquette — Le marketing par la campagne commerciale du trimestre (01/01/2027)

**Statut : maquette, rien n'est codé.** À valider ou à corriger avant toute ligne de code.

Demande de Sam, le 01/01/2027 : « j'aimerais bien que tu recodes tout le marketing dans la fonction suivante. Je dois
d'abord pouvoir faire le calendrier marketing de l'année. Du calendrier marketing de l'année, je dois pouvoir créer les
posts, les illustrations et les animations pour les réseaux sociaux, les batchs, le signage, donc le marketing en
magasin, ainsi que tout le reste. Donc en fait, la structure est toujours la même. […] Est-ce que tu sais me faire une
maquette qui intègre le spécialiste en marketing des agents IA ? »

Précision de Sam, dans la foulée : « Le MET‑26, donc l'agent AI pour le marketing, fait des analyses produits qui ont
été vendus l'année passée, analyse les montées de chiffre d'affaires ou les progressions de magasins et vérifie tout le
temps les KPI de trafic. C'est son KPI principal, c'est le trafic et l'expérience client. »

**Corrigé par Sam le 01/01/2027**, la maquette faite : « Ce que je voulais dire, l'agent IA responsable marketing, pas
le community manager. Le community manager rédige les posts et crée les designs suivant le design system. Le marketing
décide quoi, quand et combien. » Son « MET‑26 » visait donc le poste marketing — comme sa demande du départ, « le
spécialiste en marketing des agents IA ». D'où le partage que la maquette montre maintenant :

- **MET‑22, le Spécialiste marketing, est l'agent du marketing** : il analyse les ventes, les progressions et le
  trafic, pose le trimestre, décide de chaque opération — quoi, quand, combien — et rend des comptes sur le trafic et
  l'expérience client. Il garde l'offre (promotions, bundles, bons, fidélité), la newsletter, le site public et les
  campagnes publicitaires.
- **MET‑26, le Community manager, rédige et dessine** : les textes FR et NL, les visuels, les stories et les films au
  trait, au design system ; il programme, publie et répond aux commentaires et aux avis.

La même correction a été faite le même jour sur l'assistant de campagnes publicitaires, lui déjà codé
(`../agent-marketing-campagnes-pub/`).

## La structure proposée

Une seule descente, la même pour tout ce que le marketing produit :

```
  L'ANNÉE              quatre trimestres : le calendrier de 2027 en une frise
      ↓
  LA CAMPAGNE          le chef d'orchestre : un trimestre = 13 semaines = une carte de bingo
  COMMERCIALE          · les jours spécifiques : 7 jours de fête datés, 6 produits de la semaine
  DU TRIMESTRE         · le pic de la semaine : samedi et dimanche, chaque semaine
                       · la gamme du trimestre, décidée là
                       · les actions et promotions de TF Buddy, reliées là
      ↓
  UNE OPÉRATION        un brief : produits, message, dates, magasins, langues
      ↓
  LES SURFACES         Facebook, Instagram, films, écrans magasin, bâches, imprimés, newsletter, webshop, caisse
      ↓
  LES PIÈCES           ce qu'il faut produire pour chaque surface, dans son format
      ↓
  LE LOT               l'agent produit, Sam valide pièce par pièce, puis ça part
      ↓
  LE RETOUR            ce que l'opération a fait entrer : tickets, nouveaux visiteurs, avis
      ↓
  LA MÉDIATHÈQUE       chaque pièce validée y retourne étiquetée — l'année suivante repart de là
```

**La base, c'est le trimestre** (Sam, 01/01/2027 : « la base, c'est un trimestre, c'est qui est relié au bingo
aussi […] le chef d'orchestre de toute l'année, c'est la campagne commerciale par trimestre pour les magasins »).
L'année n'est que la vue des quatre campagnes ; c'est dans le trimestre qu'on décide les moments, les produits et
les promotions, et c'est de là que tout descend.

La boucle se referme : le retour d'une opération est ce qui pose celle de l'année suivante. Et elle se juge au
**trafic et à l'expérience client** d'abord — le chiffre d'affaires et le panier viennent après.

### Le trimestre existe déjà : c'est la saison du bingo

`shared/src/data/fidelite_bingo.json` découpe déjà l'année en **quatre saisons de treize semaines**, une carte de
bingo chacune : Hiver 2026‑2027 (23/11 → tirage le 22/02), Printemps 2027 (22/02 → 24/05), Été 2027 (24/05 → 23/08),
Automne 2027 (23/08 → 22/11). Chaque semaine y porte déjà **son titre, son produit et, quand il y en a un, son jour
de fête daté** : cougnou 29/11, Saint‑Nicolas 06/12, Noël 25/12, Nouvel An 01/01, Épiphanie 06/01, Chandeleur 02/02,
Saint‑Valentin 14/02. La campagne commerciale du trimestre **est** cette saison : même découpage, mêmes treize
semaines, même carte. Rien à inventer — il reste à y accrocher les opérations, les surfaces et les promotions.

### La périodicité et les pics

Dans un trimestre il y a un rythme, et les posts se posent dessus, pas sur une date choisie au hasard (Sam,
01/01/2027 : « dans un trimestre, il y a une périodicité avec des pics […] des jours spécifiques, à introduire »).
Trois niveaux, visibles sur l'écran 4 :

- **le pic de la semaine** — samedi et dimanche, toutes les semaines, sans décision à prendre ;
- **les jours de fête** — datés, sept sur les treize semaines de l'hiver ;
- **le produit de la semaine** — pour les six semaines sans fête, pour qu'aucune semaine ne soit vide.

Le creux se voit alors tout seul : S8 à S10 (11 → 31 janvier), trois semaines sans fête. C'est ce que MET‑22
surveille, puisque son KPI est le trafic.

Ce que cela change, en une phrase : aujourd'hui le module est rangé **par canal** (Réseaux sociaux, Imprimés,
Marketing en magasin, Offres), chacun avec son calendrier et son chemin de création ; après, il est rangé **par
moment**, et les canaux deviennent des *surfaces* d'une opération.

## Les écrans

| Écran | Ce qu'il montre |
| --- | --- |
| `1-avant-calendrier-marketing.png` | **Écran réel.** Le calendrier marketing d'aujourd'hui : une frise de **deux mois**, une ligne par canal, qui montre ce qui est **déjà prévu**. On ne pose pas une année dedans, et rien ne s'y crée. |
| `2-avant-calendrier-editorial.png` | **Écran réel.** Le calendrier éditorial des posts — le deuxième endroit où l'on pose des dates. La régie des écrans et les imprimés en ont chacun un troisième et un quatrième. **Sam l'a tranché : celui-ci disparaît.** |
| `3-apres-annee.png` | **Maquette.** L'année sur une frise de 12 mois, **quatre campagnes commerciales** en première ligne, puis les temps forts, les actions et ce qui tourne toujours. MET-22 l'a posée sur les ventes produit par produit, la progression de chaque magasin et le trafic ; il signale les mois vides (avril, août). Le rail est réorganisé : Le trimestre · Les opérations · Les surfaces · Mesure · Administration. |
| `4-apres-campagne-du-trimestre.png` | **Maquette — l'écran central.** Le trimestre y arrive **proposé par MET-22, à valider**. La campagne commerciale de l'hiver 2026‑2027 : **les treize semaines**, chacune avec son jour spécifique (une fête datée, ou le samedi‑dimanche et son produit) ; le bingo de la saison ; la gamme du trimestre ; ce qui en descend ; et **les actions et promotions reprises de TF Buddy**, reliées à une opération ou encore libres. |
| `5-apres-agent-pose-le-trimestre.png` | **Maquette.** MET-22 pose le trimestre **une question à la fois**, comme le community manager le fait déjà pour publier. À droite : **ce qu'il regarde** (produits vendus, progression des magasins, trafic, avis Google) et son KPI principal, puis le trimestre qui se dessine. |
| `6-apres-une-operation.png` | **Maquette.** Une opération (la galette, semaine 7 de l'hiver). Le brief en haut, **les surfaces dessous** : neuf lignes, chacune avec son format, qui la fait et où elle en est. **C'est la même fiche pour toutes les opérations.** |
| `7-apres-le-lot.png` | **Maquette.** Le lot produit : 27 pièces, validées **une par une**. Le Community manager (MET-26) a écrit les textes FR et NL et rendu les films ; rien ne part sans accord. |
| `8-apres-retour-par-operation.png` | **Maquette.** Ce que l'opération a fait entrer, magasin par magasin : tickets, nouveaux visiteurs, note Google ; le panier vient après. MET-22 tire la leçon et la remonte dans le trimestre. |
| `9-apres-qui-fait-quoi.png` | **Maquette.** Le partage des rôles entre postes de Troop, ce sur quoi MET-22 est jugé, et ce que la campagne du trimestre remplace. |
| `planche.png` | L'avant et l'après côte à côte. |

## Ce qui est vrai, et ce qui est un exemple

- **Vrai** : la coque, le rail et le calendrier de l'« avant » sont l'**application réelle** (`npx vite` dans
  `marketing/app`) ; les entrées du rail de l'« après » sont les **vraies entrées** (mêmes icônes, simplement
  regroupées autrement) ; les quatre magasins (Halle, Corbais, Sombreffe, Gosselies) ; les douze postes de Troop et
  leurs codes (`panel/src/assistant_agents.php`) ainsi que leurs portraits ; la série galette **du 29/12/2026 au
  6/01/2027, neuf films FR et NL**, les dégustations des 2 et 3 janvier, l'ouverture des 1er et 3 janvier, le
  6 janvier comme jour des Rois ; les formats (post 1080 × 1350, story et écran 1080 × 1920, film léger
  720 × 1280) ; les règles tenues (photo détourée de la fiche TF Buddy, jamais de noir, ni prix ni nom de magasin,
  validation un post à la fois, médiathèque de TF Buddy et pas de stockage OVH) ; **les quatre saisons du bingo, leurs
  dates, les treize semaines de l'hiver avec leurs titres, leurs produits et leurs jours de fête, et les règles du
  bingo** (une case par semaine dès 10 €, un bon toutes les 3 cases, le super bon à 13/13, × 2 points la semaine
  cochée, les quatre bons nommés) — tout cela est lu dans `shared/src/data/fidelite_bingo.json`, où les valeurs en
  euros sont marquées « valeurs de départ, à valider ».
- **Exemple, posé pour la maquette** : les 21 opérations de 2027 et leurs dates ; **tous les chiffres** (27 pièces,
  18 validées, 560 pièces sur l'année, « 18 % des tickets galette », « + 22 % de tickets à la Fête des mères », et
  tout l'écran du retour : tickets, CA, notes, − 2 % à Gosselies) ; les états de chaque surface ; les cinq actions et promotions « reprises de TF Buddy » de l'écran 4, et leur
  état relié ou non. **Aucun n'a été lu
  en caisse, chez Google ni chez Meta** : ils sont là pour montrer la forme de l'écran, pas pour être crus.
- **Données vides** : le module n'a pas de base ici ; ses routes répondent vide par interception. C'est pour cela que
  l'« avant » ne montre aucune campagne. Ce qui est comparé, c'est la **structure**, pas le contenu.

## Tranché par Sam le 01/01/2027, devant la maquette

- **La base est le trimestre, et c'est le chef d'orchestre.** « 4 trimestres. […] La base, c'est le trimestre. On
  choisit les moments importants pour les produits. S'il y a des événements type fête des mères, Pâques, on les met.
  Là, on décide des produits, donc la gamme spécifique pour le trimestre. […] Il faut aussi pouvoir relier les
  actions et promotions de TF Buddy Happy Promotion sur la campagne commerciale. […] Le chef d'orchestre de toute
  l'année, c'est la campagne commerciale par trimestre pour les magasins. » La maquette en fait l'écran central
  (écran 4), au-dessus de l'opération, et le cale sur les quatre saisons du bingo.
- **MET-22 propose, Sam valide.** Réponse de Sam le 02/01/2027 : « MET-22 propose, je valide. » L'agent pose le
  trimestre et le soumet ; **rien n'est produit avant l'accord de Sam**. L'écran 4 le montre : le trimestre arrive
  « Proposé par MET-22 · à valider », avec *Valider le trimestre*, *Modifier* et *Faire reposer par MET-22*.
- **« Happy Promotion » = le module promotions de TF Buddy** (Sam, 02/01/2027). Le dépôt le documente déjà :
  `marketing/src/promos_doc.php`, sonde du 23/10/2026, champ par champ — la documentation publique de TF Buddy étant
  muette sur le seuil de ticket et le canal. **Cinq sortes**, sous `/api/v1/admin/promotions/{sorte}` et
  `/api/v1/admin/voucher-campaigns` : `bundles`, `buy-x-get-y`, `quantity`, `scheduled-product-discount`,
  `voucher-campaigns`. Trois conséquences pour l'écran :
  1. **Seules deux sortes portent des dates** (`valid_from` / `valid_to`) : « X achetés = Y » et « remise
     programmée ». Un bundle se règle par jour et par heure (`day_of_week`, `time_from`, `time_to`), et une remise
     quantité n'a aucune date. Une action ne se pose donc pas sur une semaine de la même façon selon sa sorte.
  2. **TF Buddy n'a aucun champ qui rattache une promotion à une opération marketing.** Le lien se garde donc côté
     marketing (une table `mar_`), et la promotion reste écrite une seule fois, chez TF Buddy — jamais recopiée.
  3. **Ces routes demandent un compte admin** : elles rendent 401 depuis une session cloud
     (`reference_api_tfbuddy_session_cloud`). Elles s'appellent depuis le serveur du cockpit, comme le fait déjà
     `consultant/bin/creer_promotion.php`.
- **La périodicité et les jours spécifiques.** « Dans un trimestre, il y a une périodicité avec des pics, donc […]
  des jours spécifiques, à introduire. » Trois niveaux : le pic du week-end, les jours de fête datés, le produit de
  la semaine pour les semaines sans fête.

- **« Les batchs » = les bâches.** Réponse de Sam : « les bâches, oui ». La bâche de vitrine (100 × 150 cm, une par
  magasin) est donc une **surface de l'opération**, au même titre que Facebook ou les écrans. Elle passe par
  l'imprimeur : elle se valide avant les autres. Le même visuel sert au post (1080 × 1350), à la story et à l'écran
  (1080 × 1920) et à la bâche.
- **Le calendrier éditorial disparaît.** Réponse de Sam : « le calendrier éditorial disparaît ». Il devient
  « Réseaux sociaux », une surface parmi d'autres. **Un seul endroit où l'on pose une date : l'année.** Les posts du
  quotidien (pain, viennoiserie, traiteur), qui ne dépendent d'aucun temps fort, vivent sur la ligne
  « Toujours là » du calendrier, avec **un lot par mois**.

## Ce qu'il reste à trancher (questions pour Sam)

1. **Où s'arrête le marketing, où commence le community manager ?** La maquette suit le mot de Sam : MET-22 décide
   quoi, quand et combien (offre, newsletter, site public, campagnes Meta comprises), MET-26 rédige et dessine. La
   newsletter et le bandeau du webshop sont les deux lignes les moins évidentes : à dire s'il les veut chez MET-26.
2. **Le franchisé** voit l'année en lecture et reçoit les pièces de ses magasins. Peut-il demander une opération
   locale (une fête de quartier, une ouverture) ?
3. **Jusqu'où va l'agent sans demander ?** La maquette s'arrête à « il produit, vous validez ». Faut-il qu'il
   programme tout seul les surfaces sans risque (écrans magasin, bandeau webshop) ?
4. **Reprise de l'existant.** Les opérations de 2027 doivent-elles être remontées des campagnes déjà saisies, ou
   chaque trimestre se pose-t-il à blanc ?
5. **Le trafic, d'où le lit-on ?** La maquette compte les **tickets de caisse** (API TF Buddy) comme mesure du trafic,
   faute de compteur d'entrées. « Visiteurs nouveaux » suppose de reconnaître un client d'un ticket à l'autre : c'est
   possible par la carte de fidélité, pas pour un client de passage. À confirmer avant de promettre ce chiffre.

## Refaire les images

```bash
cd marketing/app && npm ci && npx vite --port 5173 --strictPort   # dans un terminal
cd marketing/app/docs/maquettes/marketing-par-le-calendrier
node capturer.cjs tout        # avant | apres | planche | tout
```

`mk.cjs` porte le balisage des écrans « après » et le rail réorganisé ; `capturer.cjs` les pose dans la vraie page.
