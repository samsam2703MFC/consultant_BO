# Fiches produits du webshop : gamme Noël (04/12/2026)

Décision de Sam du 04/12/2026 : `information_1` est une description commerciale en français (deux phrases au plus),
`information_2` la même en néerlandais. TF Buddy n'a pas d'alias de traduction pour ces deux champs (seul le nom du
produit en a), et ils étaient vides sur les 502 produits. Tout est cuit ou fini en boutique : l'atelier central livre
des produits crus ou semi-finis.

- `plan_fiches.json` : les 20 produits envoyés (Étoiles attend sa description : pas de recette dans TF Buddy).
- `gamme_noel_fiches_fr_nl.xlsx` : les 21 produits, avec en plus les intitulés d'ingrédients proposés (FR / NL),
  leur source et ce qui reste à confirmer.

Les ingrédients ne sont **pas** envoyés : l'API n'a pas de champ ingrédients modifiable sur le produit
(`webshop.ingredients` est fabriqué par TF Buddy à partir des noms des éléments de la recette), et la plupart des
intitulés sont des suppositions, à confirmer avec les fiches de l'atelier.

## Envoyer

Actions › « Envoi — fiches produits à TF Buddy » › Run workflow : `confirmer` = `essai` (essai à blanc) ou `ECRIRE`.
Sur le serveur :

```bash
cd /var/www/consulant_bo
php consultant/bin/envoi_fiches_produits.php                 # essai à blanc
php consultant/bin/envoi_fiches_produits.php --appliquer     # écrit, puis relit
```

Un texte déjà rempli autrement n'est jamais écrasé (sauf `--remplacer`) ; un produit dont le nom ne correspond plus
au plan est sauté ; chaque écriture est relue. Tests du plan : `php consultant/bin/tests_fiches_produits.php`.

11/12/2026 (Sam, « rajouter Passion avec Fruits de Bois ») : la Bûche Cheesecake individuelle (6700151) dit maintenant
« à la passion et aux fruits des bois » (NL : « met passievrucht en bosvruchten »), comme la grande. Le texte étant
déjà rempli, l'envoi se fait avec `remplacer` = `REMPLACER`.

Le même jour : plus de « cuit », « fini » ni « réchauffé » en boutique dans les textes (Sam, « éviter les cuit en boutique et fini en boutique »).
Toujours le 16/12/2026 : pas de texte pompeux, une description simple et gourmande sans exagérer (Sam).
