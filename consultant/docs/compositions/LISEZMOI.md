# Compositions — recettes et allergènes d'un produit existant

Demande de Sam (23/12/2026) : les recettes et les allergènes des « Zakouskis » (n° 6700300), d'après sa fiche
« Ingrédients & allergènes ». Un plan par produit dans ce dossier ; `consultant/bin/composer_produit.php` l'envoie à TF
Buddy avec le compte admin du cockpit.

## Ce qui s'écrit dans TF Buddy

1. **Le texte des allergènes du produit** (champ `allergene`) : ce qu'il contient, puis les traces possibles. TF Buddy
   n'a pas de champ « traces » : elles ne sont que dans ce texte.
2. **Une matière à la pièce par composant**, avec ses allergènes. Une matière du même nom, comptée à la pièce, est
   reprise : les allergènes qui manquent lui sont ajoutés, aucun n'est retiré.
3. **La recette du produit** : tant de pièces de chaque composant. TF Buddy en tire les ingrédients (les intitulés des
   composants) et les allergènes du webshop et des étiquettes.

Tout est relu après l'écriture. Ce qui ne s'écrit pas :
- **le détail des ingrédients et les traces par composant** (`ingredients_fr`, `traces_fr`) : ils restent dans le plan ;
- **les prix** : les matières sont créées sans prix d'achat, le coût de la recette reste incomplet jusqu'à ce qu'ils
  soient posés dans TF Buddy ;
- **une recette par-dessus une autre** : si le produit en a déjà une, différente du plan, elle reste et l'écart est dit.

## Le plan `zakouskis.json`

| Clé | Composant | Allergènes |
|---|---|---|
| `champignons` | Feuilleté aux champignons | gluten, lait |
| `asperges` | Feuilleté aux asperges | gluten, lait |
| `saumon` | Corolle aux deux saumons | gluten, lait, œufs, poissons |
| `risotto` | Gaufrette de risotto et crème de marrons | gluten, lait |
| `croque` | Croque-monsieur à la dinde halal | gluten, lait |
| `tartiflette` | Tartelette façon tartiflette | gluten, lait |

La fiche ne donne pas le nombre de pièces par boîte : il se dit au lancement, il n'est jamais deviné.

## Envoi

Actions › « Produits — composer un produit dans TF Buddy » (`.github/workflows/composer-produit.yml`) › Run workflow, à
la main, une fois le script et le plan en ligne sur le serveur (la mise en ligne seule n'écrit rien dans TF Buddy) :
1. `action` = `essai`, `plan` = `zakouskis`, avec les pièces : lit TF Buddy et dit ce qui serait écrit ;
2. `action` = `ECRIRE`, avec les mêmes pièces : écrit et relit.

Le champ `pieces` : un seul nombre pour tous les composants (`4`), ou `clé:nombre` pour **chacun** des composants
(`champignons:4, asperges:4, saumon:2, risotto:4, croque:4, tartiflette:4` : un exemple, pas la composition de la boîte).

Sans `pieces`, `ECRIRE` ne pose que le texte des allergènes, et complète ceux des matières qui existent déjà ; ni matière
ni recette n'est créée, et l'action finit en rouge pour le rappeler (l'essai aussi).

L'action finit en rouge dès qu'un point est à voir ; la ligne « ! » du journal dit lequel. Rien ne s'écrit si
le nom du produit dans TF Buddy n'est pas celui du plan. Relancer ne refait que ce qui manque.
Le rapport reste sur le serveur, dans `/var/lib/consulant_bo/prive/produits/`.

Tests : `php consultant/bin/tests_composer_produit.php`.
