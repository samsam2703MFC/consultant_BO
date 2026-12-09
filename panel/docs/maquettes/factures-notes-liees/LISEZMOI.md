# Factures › Émises : la facture et sa note de crédit reliées (07/12/2026)

Demande de Sam : « dans les factures, si on a une facture liée à une note de crédit, il faut un liseré vertical de
quelle facture est liée à quelle note de crédit et ce que ça donne ».

Maquette seulement : rien n'est codé dans le dashboard tant qu'une variante n'est pas validée.

| Fichier | Ce que c'est |
|---|---|
| `planche.png` | l'avant et les deux variantes, côte à côte |
| `avant.png` | l'écran d'aujourd'hui : le montant d'après la note, « avant note : … » dessous ; la note ne se voit que dans « détail » |
| `apres-A.png` | **A, en lignes** : sous la facture, une ligne par note de crédit (n°, date, montant, Peppol, PDF), puis le solde et son état ; un liseré vertical gris les relie et finit en coude sur le solde |
| `apres-B.png` | **B, dans la case** : facture, note, solde empilés dans la colonne Montant, le liseré à leur droite ; pas de ligne en plus, pas de PDF de la note |

Captures au banc seulement (`clients-panel/banc`, TF Buddy simulé, données fictives) : `node capturer.cjs avant|A|B <port>`.
A et B sont dessinées par le script dans la page du banc ; `factures.js` n'est pas touché.

Ce que le code changerait (A comme B) : `public/dashboard/factures.js` (`ligneFacture`) et `factures.css` seulement. La
liste porte déjà les notes de chaque facture (`corrections` : numéro, date, montant retiré, Peppol) : pas de lecture
nouvelle de TF Buddy, rien au serveur, le contrat des routes ne change pas.

Le liseré : un trait gris de 2 px à l'intérieur du tableau, qui relie des lignes. Ce n'est pas une bande de couleur sur
le bord d'une vignette (`docs/DESIGN_SYSTEM.md` §2), et il ne dit pas un état : l'état reste la couleur du texte.
