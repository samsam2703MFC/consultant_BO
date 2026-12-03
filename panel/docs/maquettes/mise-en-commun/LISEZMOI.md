# La mise en commun du code (03/12/2026, audit des doublons, partie B)

Sam : « fais tout » ; la règle : **aucun effet visible, aucun changement de comportement** (mêmes routes, mêmes réponses,
mêmes textes, mêmes contrôles de sécurité). Le tableau de la partie B de `panel/docs/audit-doublons-2026-12-03.md` sert
de cahier des charges.

## Ce qui est mis en commun

- **Le client JS des écrans repris de TF Buddy** : `DashTfb.client(st, options)` dans `tfb-magasin.js` (`esc`, `maj`,
  `json`, `entetes`, `vuExpire`, `get`, `post`, `attente`, `refus`, le bouton et le lien « Connecter le compte TF Buddy du
  magasin », `connecte`, `connecter`). Achats, Caisse, Factures, Produits, Production, Préparation, Rapports, Boutique,
  Campagnes, Assistance, Redevances, Réglages, la barre et Livraison s'en servent ; leurs différences sont des options
  (`prefixeGet`, `prefixePost`, `okFaux`, `shopNombre`, `expire`). `DashDoc.telecharger` est exposé (le CSV des Rapports).
- **La famille d'appel PHP** : `panel/src/tfb_appel.php` (`tfaAppel` — le magasin d'abord, puis le cockpit, une écriture
  sans réponse jamais rejouée, « incertain » —, `tfaLire`, `tfaParallele`, `tfaBinaire`, `tfaEcrire`, `tfaMagasin`,
  `tfaOk`, `tfaJeton`, `tfaAvecMagasin`, `tfaDuJeton`, `tfaRefusMagasin`, `tfaNomErreur`, `tfaEchec`, `tfaErreur`,
  `tfaJournal`). Les anciens noms appelés partout (`achTf`, `achLire`, `achEcrire`, `btqMagasin`, `pstMagasin`,
  `btqShopDuJeton`, `pdtEchec`, `ptfJournal`…) restent en fines enveloppes ; `caiEchec`, `facEchec`, `prpEchec` et
  six `*Journal` sont retirés.
- **Les sept documents du routeur** (`shared/public/api/index.php`) : une table (`match`), le même refus d'accès.
- **Une sortie CSV** : `dmCsvSortie` (`doc_magasin.php`) pour `dmCsv`, les CSV des Rapports et les mouvements de stock.
- **Les règles `.hd-*` mortes** de `dashboard.css` (le formulaire du helpdesk parti dans Assistance) : retirées.

## Ce qui ne l'est pas, et pourquoi (le comportement changerait)

- `cpgHttps` / `astHttps` : pas la même règle (motif, longueur, `FILTER_VALIDATE_URL`).
- `cpgDonnees` / `btqDonnees` / `achObjet` : pas la même façon de déballer une réponse (listes, boucle).
- `cpgDate` / `achDate` / `livDate` : `cpgDate` coupe à 10 caractères, les autres refusent.
- Les décodeurs de data-URL : motifs et réponses d'erreur différents.
- `btqEchec`, `pstEchec` : une autre forme de réponse que `tfaEchec`.
- `personnel.js` (son `json` dit « HTTP n » et garde la réponse), `clients.js` (son `vuExpire` lit `d.panel`),
  `commandes.js` (chargé avant `tfb-magasin.js`) : gardent leur ossature ; `personnel.js` prend seulement `esc`.
- Le CSV des objectifs (`rptObjectifsCsv`, sans arrondi des nombres) garde son format ; seule la sortie est commune.
- `caisse.css` et `achats.css` sous un préfixe neutre : renommer les classes de huit modules, risque non nul pour aucun
  gain visible. Laissé.

## La vérification

`verifier.cjs` ouvre 53 écrans des modules (avec et sans le compte du magasin : 106) dans le vrai dashboard, site
assemblé sur le port 8140, banc (TF Buddy simulé, données fictives) sur le port 8141 ; le reste est lu en production
en GET seulement, toute autre écriture est refusée sur place. `--empreintes avant.json` avant la mise en commun, puis
`--comparer avant.json` : le même HTML, au caractère près, sur les 106 écrans, aucune erreur de page ni de console.
Les tests (`shared/bin/tests_noms_globaux.php`, `test_chargement.php`, `*/bin/tests_*.php`, les tests RH) passent, et
l'index de l'API du dashboard garde ses 198 chemins et ses routes.
