# Maquette — Le marketing par le calendrier de l'année, avec le Spécialiste marketing (01/01/2027)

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
  trafic, pose l'année, décide de chaque opération — quoi, quand, combien — et rend des comptes sur le trafic et
  l'expérience client. Il garde l'offre (promotions, bundles, bons, fidélité), la newsletter, le site public et les
  campagnes publicitaires.
- **MET‑26, le Community manager, rédige et dessine** : les textes FR et NL, les visuels, les stories et les films au
  trait, au design system ; il programme, publie et répond aux commentaires et aux avis.

La même correction a été faite le même jour sur l'assistant de campagnes publicitaires, lui déjà codé
(`../agent-marketing-campagnes-pub/`).

## La structure proposée

Une seule descente, la même pour tout ce que le marketing produit :

```
  L'ANNÉE              le calendrier marketing 2027 : les temps forts, les promos, ce qui tourne toujours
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

La boucle se referme : le retour d'une opération est ce qui pose celle de l'année suivante. Et elle se juge au
**trafic et à l'expérience client** d'abord — le chiffre d'affaires et le panier viennent après.

Ce que cela change, en une phrase : aujourd'hui le module est rangé **par canal** (Réseaux sociaux, Imprimés,
Marketing en magasin, Offres), chacun avec son calendrier et son chemin de création ; après, il est rangé **par
moment**, et les canaux deviennent des *surfaces* d'une opération.

## Les écrans

| Écran | Ce qu'il montre |
| --- | --- |
| `1-avant-calendrier-marketing.png` | **Écran réel.** Le calendrier marketing d'aujourd'hui : une frise de **deux mois**, une ligne par canal, qui montre ce qui est **déjà prévu**. On ne pose pas une année dedans, et rien ne s'y crée. |
| `2-avant-calendrier-editorial.png` | **Écran réel.** Le calendrier éditorial des posts — le deuxième endroit où l'on pose des dates. La régie des écrans et les imprimés en ont chacun un troisième et un quatrième. **Sam l'a tranché : celui-ci disparaît.** |
| `3-apres-annee.png` | **Maquette.** L'année entière sur une frise de 12 mois : temps forts, promos, ce qui tourne toujours. MET-22 l'a posée sur les ventes produit par produit, la progression de chaque magasin et le trafic ; il signale les creux. Le rail est réorganisé : L'année · Les opérations · Les surfaces · Mesure · Administration. |
| `4-apres-agent-pose-l-annee.png` | **Maquette.** MET-22 pose l'année **une question à la fois**, comme le community manager le fait déjà pour publier. À droite : **ce qu'il regarde** (produits vendus, progression des magasins, trafic, avis Google) et son KPI principal, puis l'année qui se dessine. |
| `5-apres-une-operation.png` | **Maquette.** Une opération (la galette). Le brief en haut, **les surfaces dessous** : neuf lignes, chacune avec son format, qui la fait et où elle en est. **C'est la même fiche pour les 21 opérations de l'année.** |
| `6-apres-le-lot.png` | **Maquette.** Le lot produit : 27 pièces, validées **une par une**. Le Community manager (MET-26) a écrit les textes FR et NL et rendu les films ; rien ne part sans accord. |
| `7-apres-retour-par-operation.png` | **Maquette.** Ce que l'opération a fait entrer, magasin par magasin : tickets, nouveaux visiteurs, note Google ; le panier vient après. MET-22 tire la leçon et la remonte dans l'année. |
| `8-apres-qui-fait-quoi.png` | **Maquette.** Le partage des rôles entre postes de Troop, ce sur quoi MET-22 est jugé, et ce que le calendrier de l'année remplace. |
| `planche.png` | L'avant et l'après côte à côte. |

## Ce qui est vrai, et ce qui est un exemple

- **Vrai** : la coque, le rail et le calendrier de l'« avant » sont l'**application réelle** (`npx vite` dans
  `marketing/app`) ; les entrées du rail de l'« après » sont les **vraies entrées** (mêmes icônes, simplement
  regroupées autrement) ; les quatre magasins (Halle, Corbais, Sombreffe, Gosselies) ; les douze postes de Troop et
  leurs codes (`panel/src/assistant_agents.php`) ainsi que leurs portraits ; la série galette **du 29/12/2026 au
  6/01/2027, neuf films FR et NL**, les dégustations des 2 et 3 janvier, l'ouverture des 1er et 3 janvier, le
  6 janvier comme jour des Rois ; les formats (post 1080 × 1350, story et écran 1080 × 1920, film léger
  720 × 1280) ; les règles tenues (photo détourée de la fiche TF Buddy, jamais de noir, ni prix ni nom de magasin,
  validation un post à la fois, médiathèque de TF Buddy et pas de stockage OVH).
- **Exemple, posé pour la maquette** : les 21 opérations de 2027 et leurs dates ; **tous les chiffres** (27 pièces,
  18 validées, 560 pièces sur l'année, « 18 % des tickets galette », « + 22 % de tickets à la Fête des mères », et
  tout l'écran du retour : tickets, CA, notes, − 2 % à Gosselies) ; les états de chaque surface. **Aucun n'a été lu
  en caisse, chez Google ni chez Meta** : ils sont là pour montrer la forme de l'écran, pas pour être crus.
- **Données vides** : le module n'a pas de base ici ; ses routes répondent vide par interception. C'est pour cela que
  l'« avant » ne montre aucune campagne. Ce qui est comparé, c'est la **structure**, pas le contenu.

## Tranché par Sam le 01/01/2027, devant la maquette

- **« Les batchs » = les bâches.** Réponse de Sam : « les bâches, oui ». La bâche de vitrine (100 × 150 cm, une par
  magasin) est donc une **surface de l'opération**, au même titre que Facebook ou les écrans. Elle passe par
  l'imprimeur : elle se valide avant les autres. Le même visuel sert au post (1080 × 1350), à la story et à l'écran
  (1080 × 1920) et à la bâche.
- **Le calendrier éditorial disparaît.** Réponse de Sam : « le calendrier éditorial disparaît ». Il devient
  « Réseaux sociaux », une surface parmi d'autres. **Un seul endroit où l'on pose une date : l'année.** Les posts du
  quotidien (pain, viennoiserie, traiteur), qui ne dépendent d'aucun temps fort, vivent sur la ligne
  « Toujours là » du calendrier, avec **un lot par mois**.

## Ce qu'il reste à trancher (questions pour Sam)

1. **Qui pose l'année ?** Ici : MET-22 propose, Sam valide. Variante possible : Sam pose, MET-22 ne fait que signaler
   les creux de trafic.
2. **Où s'arrête le marketing, où commence le community manager ?** La maquette suit le mot de Sam : MET-22 décide
   quoi, quand et combien (offre, newsletter, site public, campagnes Meta comprises), MET-26 rédige et dessine. La
   newsletter et le bandeau du webshop sont les deux lignes les moins évidentes : à dire s'il les veut chez MET-26.
3. **Le franchisé** voit l'année en lecture et reçoit les pièces de ses magasins. Peut-il demander une opération
   locale (une fête de quartier, une ouverture) ?
4. **Jusqu'où va l'agent sans demander ?** La maquette s'arrête à « il produit, vous validez ». Faut-il qu'il
   programme tout seul les surfaces sans risque (écrans magasin, bandeau webshop) ?
5. **Reprise de l'existant.** Les 21 opérations de 2027 doivent-elles être remontées des campagnes déjà saisies, ou
   l'année se pose-t-elle à blanc ?
6. **Le trafic, d'où le lit-on ?** La maquette compte les **tickets de caisse** (API TF Buddy) comme mesure du trafic,
   faute de compteur d'entrées. « Visiteurs nouveaux » suppose de reconnaître un client d'un ticket à l'autre : c'est
   possible par la carte de fidélité, pas pour un client de passage. À confirmer avant de promettre ce chiffre.

## Refaire les images

```bash
cd marketing/app && npm ci && npx vite --port 5173 --strictPort   # dans un terminal
cd marketing/app/docs/maquettes/marketing-par-le-calendrier
node capturer.cjs tout        # avant | apres | planche | tout
```

`mk.cjs` porte le balisage des écrans « après » et le rail réorganisé ; `capturer.cjs` les pose dans la vraie page.
