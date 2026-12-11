# Le texte des posts en promotion du réseau (maquette, 11/12/2026)

Sam, après la vérification en ligne des posts prêts avec les vraies promotions de TF Buddy : « Corriger aussi le texte
des posts promo ».

La vérification (une sonde en lecture seule, le 11/12/2026, rien d'écrit ni dans la base ni dans TF Buddy) a relu les
posts prêts des quatre boutiques. Les textes « Aujourd'hui » de la maquette sont ceux qu'elle a lus, sauf le cas 3,
déduit du code (aucune promotion sans dates n'est dans une gamme en vente aujourd'hui).

| Fichier | Ce que c'est |
|---|---|
| `avant-apres.png` | Les trois cas, la carte du dashboard et le texte publié, aujourd'hui à gauche, proposé à droite |
| `maquette.html`, `capturer.cjs` | La page et sa capture (`node capturer.cjs`) |
| `img/` | Les visuels rendus en ligne par la sonde |

## Ce qui est proposé

1. **Une promotion déjà commencée** se dit « jusqu'au 31/01 », plus « du 18/10 au 31/01 » ; la mention ne répète plus
   les dates quand le texte du modèle les dit déjà (« Offre valable dans toutes les boutiques. »). Le libellé de TF Buddy
   finit par un point.
2. **Une promotion dont le cadeau est un autre produit** (#39 : 20 cougnous achetés, le sapin offert) ne se propose que
   sur le produit offert : « 1 offert » y est vrai. Sur les cougnous de Corbais reste la promotion 4+1 (#24).
3. **Une promotion sans dates dans TF Buddy** n'a plus de période inventée (la semaine qui suit le post), ni au texte ni
   au bandeau du visuel.
4. **Sur la carte du dashboard**, les lignes du texte restent des lignes (comme sur Facebook et Instagram), au lieu de se
   coller en une phrase sans ponctuation.

Ce qui ne change pas : les autres posts, le texte des modèles du réseau, et le bandeau du visuel d'une promotion déjà
commencée (il garde « du … au … », voir la question 2).

## Les questions

1. Les quatre points ci-dessus : oui ?
2. Le bandeau du visuel d'une promotion déjà commencée : le laisser « du dimanche 18 octobre au dimanche 31 janvier »,
   ou dire aussi « jusqu'au dimanche 31 janvier » comme le texte ?

Pas tranché ici, à part : à Halle, le visuel est en néerlandais et le texte du post en français.
