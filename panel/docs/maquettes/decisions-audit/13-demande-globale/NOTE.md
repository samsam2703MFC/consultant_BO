# 13 · La demande d'achat globale du panel (part 6, D11)

**Fait le 04/12/2026 : option B** (`panel/src/achats.php:379, 435` ; `panel/public/dashboard/achats.js:446`). La demande
globale (A) n'est **pas** codée : ce serait un parcours entier, il reste en maquette (`apres-A.png`). Capture : `code.png`.

**Question** : reprendre la demande globale du panel (`material-requisitions/list`, tous fournisseurs, avec `markup_qty` et
`order_by_client`), ou garder le parcours par fournisseur (`stock-minimum-items`) ?

**Panel TF Buddy** : « Nouvelle commande » passe par fournisseur (`order/new_by_supplier.twig`). La page globale
(`material/requisiton/new.view.php`) existe, sans lien dans le menu ; elle renvoie le `order_by_client` de sa liste (`:436`).
**Vraies données** (GET) : `markup_qty` vaut 0 partout (magasins 2, 3, 4). `order_by_client` est rempli (magasin 2 : 84
lignes sur 207) ; `stock-minimum-items` le rend aussi, déjà compté dans `qty_to_order`.

**Options** : A, une demande globale avec les colonnes du panel ; B, le parcours par fournisseur avec les commandes clients
sous le besoin ; C, rien.
**Recommandation : B.** Le panel commande lui aussi par fournisseur. La seule colonne qui manque et porte des valeurs, ce
sont les commandes clients. A doublerait « Nouvelle commande » pour un `markup_qty` toujours à 0.

**Code** :
- `achBesoin` lit `order_by_client` (`clients` ; 0 s'il est absent ou négatif).
- L'écran affiche « dont N kg pour des clients » sous le besoin, et le texte d'aide les cite.
- `achDemandeItems` envoie ce `order_by_client` au lieu de 0 ; `markup_qty` reste à 0.
- Le banc (`achats_sim.php`) rend `order_by_client` pour le beurre et les œufs.
- Tests : `tests_achats.php:241-251` (187 ok).

**Incertain** : le POST d'une demande avec `order_by_client` ≠ 0 n'est vérifié qu'au banc et dans les tests (une écriture).
La lecture GET du cockpit en ligne a été refusée par les permissions de la session ; les vraies données viennent du proxy de TF Buddy.
