# Plusieurs produits et une phrase à choisir (maquette, 12/12/2026)

Sam, devant un post prêt de Halle (« Offre spéciale », Cannelloni + stokbrood) : « Est-ce qu'il y a moyen d'avoir un
template mise en avant de plusieurs produits avec une phrase qu'on peut choisir ? (garder la typo) Mettre un texte type
dans une text box que le franchisé peut adapter. » **Rien n'est codé.**

| Fichier | Ce que c'est |
|---|---|
| `avant-capture-sam.png` | Aujourd'hui : un produit par post, le titre est le nom du produit |
| `avant-apres.png` | Avant, la carte du post proposée (la case de la phrase, les produits), le menu « Phrases du réseau » ouvert, et quatre visuels |
| `img/rendus/*.jpg` | Les visuels, dessinés par le vrai moteur du Marketing (`visuel_affiche.php`), photos de Halle |
| `banc/rendre.php`, `capturer.cjs` | Les rejouer : `php banc/rendre.php marketing/app/api/social <sortie>`, puis `node capturer.cjs` |

## Ce qui est proposé

- **La mise en page « La sélection »** (déjà en ligne : trois produits et « Notre sélection ») devient le modèle demandé :
  son titre fixe est remplacé par **la phrase**, à la même typo (l'accroche manuscrite, puis la phrase en Vank, en
  capitales, une ou deux lignes) ; **2 à 4 produits** au lieu de 2 à 3, posés sur une même ligne, leur nom dessous, le
  prix avec l'interrupteur Prix. Fond, bandeau, adresse : comme aujourd'hui.
- **Les photos ne bougent pas avec la phrase** (12/12/2026, Sam, pendant la maquette : « faire toujours en sorte que les
  photos aient la même taille que s'il y avait deux lignes (leçon pour community manager) ») : la place de la phrase est
  toujours celle de deux lignes ; une phrase d'une ligne laisse l'air dessous, les produits gardent leur taille et leur
  place. Règle du dessin, pas un choix du franchisé.
- **Sous le post, « La phrase »** : « Phrases du réseau ▾ » (des phrases types écrites par le réseau au Marketing, en
  français et en néerlandais) remplit la case de texte ; le franchisé l'adapte ou la réécrit, 45 caractères au plus.
- **« Les produits · 3 sur 4 »** : les produits du post, « changer » ouvre la liste des produits (gamme, webshop, comme
  aujourd'hui).
- **Le texte du post** reprend la phrase en première ligne, puis les produits et les heures (texte du modèle du réseau).

Ce qui ne change pas : aucun prix, remise ni date tapés (le prix et les promotions restent ceux de TF Buddy) ; aucun
modèle d'IA dans le dessin ; « Programmer » reste le clic du franchisé.

## Une règle qui change

Jusqu'ici, « rien du navigateur n'entre dans un post » : seule la phrase d'un événement du plan du mois va sur un visuel,
relue au Marketing et validée par le réseau. La phrase adaptée serait le deuxième texte du franchisé sur un visuel, avec la
même garde : **une phrase du réseau part comme aujourd'hui ; une phrase changée passe « À valider » par le réseau.**

## Questions

1. **Où** : sur « La sélection » (recommandé, une mise en page de moins à apprendre), ou une onzième mise en page à part ?
2. **La validation** : une phrase changée passe « À valider » par le réseau (recommandé), ou elle part sans validation
   (le Marketing refuse seulement un prix, un % ou une date tapés) ?
3. **Les phrases types** : je pars des six de la maquette (toute l'année et décembre), réglables ensuite au Marketing ?
4. **L'accroche manuscrite** (la petite ligne au-dessus) : elle suit la phrase type choisie, ou elle aussi dans une case ?
