# 12 · L'original du PDF de plusieurs périodes (part 5, C5)

**La question.** Dans Périodes, « PDF des périodes cochées » n'ouvre que notre pièce. Faut-il ajouter « Original TF Buddy », comme pour une période seule ?

**Le panel TF Buddy** appelle `POST /shops/{s}/product-availability-periods/products/document` avec `{ids:[…]}` (`AvailabilityPeriodRepository`, `ApiClient::postToGetMultiplePDF`) et télécharge le PDF reçu.

**Ce POST n'écrit rien, d'après le panel et la spécification.** La spécification de test (`openapi.json`) le nomme « generateBulkDocumentWithProducts », avec une seule réponse : « PDF attachment ». Le swagger d'atelierby ne décrit que l'existence de la route.

**Mais ce PDF groupé ignore le magasin**, dit la même spécification. Une période seule a les prix du magasin quand le magasin est donné.
- Vérifié en GET (période 8) : sans le magasin, chaque produit est « Pas de prix » ; avec `/shops/3/…`, les prix y sont.
- L'original groupé serait donc très probablement sans aucun prix : colonne de droite de la planche.

**Doublon.** Le « PDF » de chaque ligne ouvre déjà l'original de TF Buddy d'une période, avec les prix du magasin, par un GET.

**Recommandation : ne pas l'ajouter.** On garde notre pièce pour plusieurs périodes, et l'original période par période.

**Plan de code, si on le veut quand même.**
- `src/produits_tfb.php:864-865` (`pdtDocumentOriginal`, `case 'periodes'`) : les ids contrôlés, 1 à 40 entiers, jamais `null` (`null` demande toutes les périodes). Puis `tfaBinairePost('/shops/' . $shop . '/product-availability-periods/products/document', ['ids' => $ids], 90)`, `dmPdfDe`, et la sortie comme `dmOriginal`.
- `public/dashboard/produits.js:121` : `periodes` retiré des exclusions de `original`.
- Test (`bin/tests_produits.php`) : la doublure de `PanelApi::binairePost` reçoit le chemin et `{ids:[14,19]}` ; aucun appel sans id.

**Incertain.** Le contenu réel du PDF groupé : aucun POST n'a été fait. Qu'il n'écrive rien : sans le code de TF Buddy, on ne le sait que par le panel et la spécification.

**Vu en passant.** Dans notre pièce, les quiches n'ont que leurs portions (« 1/2 13,90 € · 1/4 7,10 € »), sans le prix entier (`produits_tfb.php:973`) : la correction du prix entier n'a été faite que pour la liste des prix. Non comparé à l'original.
