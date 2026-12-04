**Rien à coder : l'original n'est pas ajouté** (notre pièce pour plusieurs périodes, l'original période par période). Le prix entier des quiches, vu en passant, est corrigé (dernier paragraphe).
# 12 · L'original du PDF de plusieurs périodes (part 5, C5)

**La question.** Dans Périodes, « PDF des périodes cochées » n'ouvre que notre pièce. Faut-il ajouter « Original TF Buddy », comme pour une période seule ?

**Le panel TF Buddy** appelle `POST /shops/{s}/product-availability-periods/products/document` avec `{ids:[…]}` (`AvailabilityPeriodRepository`, `ApiClient::postToGetMultiplePDF`) et télécharge le PDF reçu.

**Ce POST n'écrit rien, d'après le panel et la spécification.** La spécification de test (`openapi.json`) le nomme « generateBulkDocumentWithProducts », avec une seule réponse : « PDF attachment ». Le swagger d'atelierby ne décrit que l'existence de la route.

**Mais ce PDF groupé ignore le magasin**, dit la même spécification. Une période seule a les prix du magasin quand le magasin est donné.
- Vérifié en GET (période 8) : sans le magasin, chaque produit est « Pas de prix » ; avec `/shops/3/…`, les prix y sont. L'original groupé serait donc très probablement sans aucun prix : colonne de droite de la planche.

**Doublon.** Le « PDF » de chaque ligne ouvre déjà l'original de TF Buddy d'une période, avec les prix du magasin, par un GET.

**Recommandation : ne pas l'ajouter.** On garde notre pièce pour plusieurs périodes, et l'original période par période.

**Plan de code, si on le veut quand même.**
- `src/produits_tfb.php:864-865` (`pdtDocumentOriginal`, `case 'periodes'`) : les ids contrôlés, 1 à 40 entiers, jamais `null` (`null` demande toutes les périodes). Puis `tfaBinairePost('/shops/' . $shop . '/product-availability-periods/products/document', ['ids' => $ids], 90)`, `dmPdfDe`, et la sortie comme `dmOriginal`.
- `public/dashboard/produits.js:122` : `periodes` retiré des exclusions de `original`.
- Test (`bin/tests_produits.php`) : la doublure de `PanelApi::binairePost` reçoit le chemin et `{ids:[14,19]}` ; aucun appel sans id.

**Incertain.** Le contenu réel du PDF groupé : aucun POST n'a été fait. Qu'il n'écrive rien : sans le code de TF Buddy, on ne le sait que par le panel et la spécification.

**Corrigé en passant (04/12/2026).** Dans notre pièce, un produit à portions n'avait que ses portions (« 1/2 13,90 € · 1/4 7,10 € »). Il a maintenant son prix entier d'abord, puis ses portions actives, comme la liste des prix (`src/produits_tfb.php:971-978`, `pdtCorpsPeriode`) ; sans prix entier, ses portions seules. L'original de la période 14 (magasin 3, vu en GET) ne donne que « Quiche Lorraine 24.90 € ». Tests : `bin/tests_produits.php:479-480`. Captures : `quiche-avant.png`, `quiche-apres.png`.
