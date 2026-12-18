# Factures › Émises : retrouver les factures d'une entreprise par son numéro de TVA (18/12/2026)

Demande de Sam : « est-ce que je peux rajouter get factures from id company », après la question des factures Peppol
d'un numéro de TVA. **Maquette, à valider : rien n'est codé.**

Aujourd'hui, les factures d'une entreprise se lisent déjà par son numéro de client TF Buddy
(`GET /dashboard/factures/client?shop=&client=` → `/shops/{s}/clients/{c}/invoices`, vue « Toutes ses factures »).
Mais la recherche d'Émises ne connaît pas le numéro de TVA, et elle ne regarde que le mois ou l'année choisis.

| Fichier | Ce que c'est |
|---|---|
| `avant.png` | aujourd'hui : un numéro de TVA tapé dans la recherche d'Émises → « Aucune facture ne correspond. » |
| `apres-1-trouvee.png` | la recherche reconnaît un numéro de TVA : les factures de l'entreprise dans la période, et une ligne au-dessus avec son nom, sa TVA, sa ville et « Toutes ses factures › » |
| `apres-2-ses-factures.png` | « Toutes ses factures › » ouvre la vue client qui existe déjà (toutes années, payées comprises) |
| `apres-3-inconnue.png` | un numéro qu'aucune entreprise du magasin ne porte : une ligne le dit |

Captures au banc seulement (`clients-panel/banc`, TF Buddy simulé, données fictives) :
`PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8098 panel/docs/maquettes/clients-panel/banc/banc.php &`, puis
`node panel/docs/maquettes/factures-par-tva/capturer.cjs 8098`. Les « après » sont redessinés par le script ;
`factures.js` n'est pas touché.

## Ce que le code changerait

- **Serveur** (`panel/src/factures.php`) : `GET /dashboard/factures/par-tva?shop=&tva=` — le numéro remis en forme
  (`BE0412.338.901`, `be 0412 338 901`, `0412338901` → `BE0412338901`), l'entreprise trouvée dans la liste des clients
  du magasin (`/shops/{s}/clients`, `tax_number`), rendue par liste blanche `{id, nom, tva, ville}` ; aucune trouvée :
  `{trouve: false}`. Une lecture de TF Buddy, aucune écriture, pas de VIES (`vat-lookup` irait chercher hors du magasin).
- **Écran** (`panel/public/dashboard/factures.js`) : quand la recherche a la forme d'un numéro de TVA, la ligne de
  l'entreprise au-dessus du tableau et `trouve` qui compare aussi la TVA de la facture ; « Toutes ses factures › »
  ouvre la vue client existante (`st.client`, `cVue: 'toutes'`).
- Pas de badge, pas de phrase de résumé : une ligne qui nomme l'entreprise et un bouton.
- Tests : `php panel/bin/tests_factures.php` (la mise en forme du numéro, la liste blanche, « aucune »).
