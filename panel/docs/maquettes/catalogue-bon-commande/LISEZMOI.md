# Bon de commande en PDF sur la carte d'un catalogue de la marque — maquette

**Statut : validée le 29/11/2026 (« yes »), codée** (`bonRecu` dans `panel/public/dashboard/catalogue.js`), dans les langues du catalogue.

Demande du 29/11/2026 (Sam, sur le dashboard de Gosselies, la carte « Nouveau · de la marque » de « Fêtes de fin
d'année ») : « rajouter le bon de commande en pdf (aux prix du magasin) », à l'endroit surligné au-dessus de « Le prendre
tel quel ».

| | |
|---|---|
| `avant.png` | la carte telle qu'elle est en ligne : le feuilleter, le prendre tel quel, l'adapter |
| `apres.png` | la même carte, un bouton de plus en tête de la colonne des actions : **« Bon de commande à mes prix · PDF »** |
| `ensemble.png` | les deux, l'un sous l'autre |

Rendues par le vrai module (`panel/public/dashboard/catalogue.js` et ses feuilles de style), avec des réponses
simulées du cockpit ; produits et prix de Gosselies lus dans TF Buddy le 29/11 (Cougnou, Galette). Refaire :
`DESSINS=… PHOTOS=… node panel/docs/maquettes/catalogue-bon-commande/capturer.js`.

## Ce que ferait le bouton

- Il ouvre, dans un nouvel onglet, **le bon de commande A4 que le Marketing compose déjà** pour l'étape 5 (« Ce que
  j'imprime › Le bon de commande ») : les produits du catalogue, **aux prix du webshop de ma boutique**, les remises et
  offres avec leurs dates, la disponibilité par catégorie, et « Mes conditions » si la boutique les a réglées (sinon un
  cadre vide à remplir). Puis « Enregistrer au format PDF ».
- Dans les langues du catalogue (ici FR + NL : une feuille par langue).
- **Sans avoir à prendre le catalogue tel quel** ni à passer les étapes : la carte suffit.
- Côté serveur, rien de nouveau : le lien d'impression signé du catalogue reçu (`POST …/catalogues/marque/{id}/impression`)
  et la page d'impression du Marketing avec `&bon=fr,nl`, comme à l'étape 5.
