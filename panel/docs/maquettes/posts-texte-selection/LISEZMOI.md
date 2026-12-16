# Le texte d'un post « La sélection » (maquette, 16/12/2026)

Vu en ligne à Halle le 16/12/2026 (sonde en lecture seule, `.github/workflows/sonde-phrase-selection.yml`) : le visuel
d'une sélection montre 2 à 4 produits, mais le texte publié sous l'image (Facebook, Instagram) ne cite que le premier,
celui du modèle « Produit du jour ». Sam : « oui fais la maquette avant / après du texte ». **Rien n'est codé.**

| Fichier | Ce que c'est |
|---|---|
| `avant-apres.png` | Trois cas (4 produits avec prix, sans prix, phrase du franchisé et 2 produits) : aujourd'hui, A, B |
| `maquette.html`, `capturer.cjs` | La page et sa capture (`node capturer.cjs`) |
| `img/*.jpg` | Les visuels rendus en ligne à Halle par la sonde (le vrai moteur, les vrais produits) |

Les textes « aujourd'hui » sont ceux relus en ligne (le cas sans prix est déduit du code, `sfSansPrix`). Les noms et
les prix sont ceux de TF Buddy à Halle (gamme « Noël & Nouvel An ») ; en français, ceux de TF Buddy aussi, avec
`{ville}` et `{horaires}` laissés en variables.

## Ce qui est proposé

- **A, une ligne par produit (recommandé)** : la phrase, puis « Vandaag in de etalage bij L'Atelier By Halle: »
  (l'accroche du modèle « Produit du jour »), une ligne par produit du visuel avec son prix au bout (l'interrupteur
  « Prix » les retire tous), puis les heures. On lit le texte comme le visuel.
- **B, les produits dans une phrase** : la phrase, puis « X, Y, Z en W bij L'Atelier By Halle. Open … », sans prix.
  Avec les noms entiers de TF Buddy, elle devient longue.

Le visuel ne change pas. La phrase garde sa place en tête du texte et sa règle « À valider ».

## Questions

1. A ou B ?
2. La ligne d'avant la liste, l'accroche du modèle, la même pour toutes les phrases ?
3. Les noms tels que TF Buddy les donne (« - 4/6 personen » compris), ou coupés avant le tiret ?
4. Le réseau peut réécrire ce texte au Marketing (deux champs de plus sur « Produit du jour ») ?
