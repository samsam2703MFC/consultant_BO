# Maquette — « Mes chiffres », la bibliothèque des chiffres du franchisé (04/12/2026)

Demandes de Sam, le 04/12/2026 : « fais lire les chiffres dans l'API TF Buddy » (le Carrousel bilan du Studio visuel)
et « mettre les chiffres dispo dans une bibliothèque où le franchisé accède (fais une maquette screenshot) ».

| Écran | Idée |
| --- | --- |
| `1-avant-apres.png` | Le menu de l'espace boutique : une entrée **Mes chiffres** sous « Créer un post ». Dans le dashboard magasin du cockpit (mode intégré), c'est un onglet de plus. |
| `2-mes-chiffres.png` | La page : la période (depuis l'ouverture, l'année, le mois, 30 jours, des dates), la langue des phrases (celle de la boutique), **L'essentiel** (passages en caisse, produits vendus, produits par passage, chacun avec sa phrase prête), **Les plus vendus** (top 10, par rayon), **Les duels** (les deux premiers d'un rayon et leur écart). « Copier » copie la phrase, « Créer un post » ouvre l'éditeur avec la phrase dans le texte. |

**Les chiffres** sont ceux de Halle, lus dans l'API TF Buddy le 04/12/2026 par des GET en lecture seule (`chiffres.json`) :
`/shops/4/statistics/sales/kpis` (tickets, produits, produits par ticket) et `/shops/4/statistics/sales/product-category-groups`
(pièces par produit, rayon, catégorie), noms néerlandais et photos par `/shops/4/products/available?lang_code=nl`. Premier ticket :
le 20/02/2026. Rien n'est inventé ; rien n'est codé.

**Ce que la page ne montre pas** : le chiffre d'affaires et le panier moyen (ils ne se publient pas ; ils restent dans le suivi de
la boutique). Le franchisé ne voit que sa boutique : le serveur la lit dans la session, pas dans l'adresse.

**À trancher dans le code** : un duel n'oppose que des noms de produits (pas « 1/4 of 1/2? », les portions des tartes) ; les
nombres suivent la langue (« 16.513 » en néerlandais, « 16 513 » en français).

`node generer.cjs` (`SEUL=2-mes-chiffres` pour un écran).
