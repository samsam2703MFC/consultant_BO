**Rien à coder : option B, « Ce mois » est gardé** (`public/dashboard/produits.js:646-647`, inchangé).
# 11 · Sur quelle période s'ouvre Pertes (part 5, C4)

**La question.** Pertes s'ouvre sur « Ce mois », et le 1er du mois sur le mois d'avant (`public/dashboard/produits.js:646-647`). Le panel TF Buddy s'ouvre sur « Aujourd'hui » (`WasteController::overview` : du jour au jour). Faut-il faire comme le panel (A), ou garder « Ce mois » (B) ?

**Vérifié en GET sur les vraies données (magasin 3).** `GET /shops/{s}/products/waste` ne compte pas les ventes du dernier jour de la période :
- du 02/12 au 03/12 : CA 1 929,06 € ; du 03/12 au 04/12 : 2 761,46 € ;
- du 02/12 au 04/12 : 4 690,52 €, soit exactement la somme des deux ;
- un jour seul : CA vide, 0 vendu, 0,00 € de ventes perdues, et « 100 % » jetés / vendus pour chaque produit (colonne A de la planche).

Le panel a le même défaut, puisqu'il lit la même route.

**Autre constat.** En novembre, 85 % des pièces jetées ont été déclarées après 15 h : 900 sur 1 060, d'après la répartition horaire de l'original. Avant le soir, « Aujourd'hui » est presque vide.

**Recommandation : B.** On garde « Ce mois », et le mois d'avant le 1er. « Aujourd'hui » reste à un clic, en tête des boutons.

**Si A est choisi.**
- Code : `produits.js:646`, `w: { du: j, au: j, … }`, et la ligne 647 retirée.
- Pour un jour seul, il faudrait dire que TF Buddy ne donne pas les ventes : cacher « vendus », « ventes perdues » et le pourcentage plutôt qu'afficher 0 et 100 %.
- Test : `node --check`. Au banc, la première lecture devient `pertes?du=AUJ&au=AUJ`.

**Signalé en passant, hors de ce point, à dire à TF Buddy.** Le même décalage touche toutes les périodes : « Ce mois » compte les pertes d'aujourd'hui, mais pas ses ventes ; novembre (du 01/11 au 30/11) ne compte pas les ventes du 30/11. Le PDF de TF Buddy donne le même chiffre.

**Incertain.** Si TF Buddy corrige la fin de la période, l'argument « un jour seul n'a pas de ventes » tombe. Il reste celui des pertes déclarées le soir.
