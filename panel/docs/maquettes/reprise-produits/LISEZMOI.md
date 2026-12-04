# Reprise Produits et Production — audit C du 04/12/2026

Ce dossier donne les écrans avant / après de la reprise de l'audit C (`panel/docs/audit-reprise-2026-12-04/C-produits-production.md`) :
Produits (Tarifs, En caisse, Périodes, Stock, Pertes), Production (Modèle de la semaine, Retours) et la Clôture de l'application
`/production`. Toutes les données sont fictives (banc). Tout passe par l'API de TF Buddy, sans aucune lecture SQL, et rien
n'est gardé au cockpit : aucune table n'a été ajoutée.

## Le registre de production de TF Buddy, sans doublon

Le registre (`/panel/shops/{s}/production/…`, ProductionService) couvre six choses : les réceptions, les pertes, la clôture,
les corrections, la relance des ventes et le journal. Chaque écriture est rattachée à l'écran du cockpit qui fait déjà la
même chose. Une écriture qui n'a pas d'équivalent va dans un onglet de Production qui existe déjà.

| Geste | Écran | Pourquoi là |
|---|---|---|
| Déclarer une perte (`production/waste`) | Produits › Pertes, « Déclarer une perte » | Les pertes s'y lisent déjà. Le cockpit n'a pas d'autre écran pour en déclarer une. |
| Clôturer la journée (`production/closing`, ou `closing/{id}/corrections` si elle est déjà close) | Clôture de `/production`, encadré « TF Buddy » en bas | La Clôture valide déjà le rapprochement (doublon 3). Un seul geste de clôture, un seul « Valider la clôture ». |
| Recevoir une cuisson (`receipts/cycle`) | Production › Retours, « Registre de production du jour » | La page des cuissons du cockpit a été retirée le 23/10/2026. Retours est l'onglet du jour de TF Buddy. |
| Corriger ou affecter une réception, relancer les ventes, lire le journal | idem | Aucun équivalent au cockpit. |

Règles de chaque écriture :
- Seul le compte TF Buddy du magasin écrit, et ce doit être le bon (`btqBonMagasin`). L'état est relu juste avant l'envoi (révisions, stock en direct), et l'envoi porte une clé d'opération.
- Une écriture restée sans réponse renvoie un 504. L'écran affiche « issue incertaine, relisez », se relit seul et ne propose jamais de renvoyer.

## Ce qui est fait

| Audit | Avant | Après | Capture |
|---|---|---|---|
| Bloquant · E2 : détail En caisse | Lu dans `data` : aucun contrôle, stock « jamais compté » | Lu dans `data.products[0]` : contrôles, qui les règle, stock, portions, périodes | 1 |
| Bloquant : réceptions | — | Registre du jour : cuissons (prévu, reçu, reste), « recevoir… », réceptions | 9, 11, 12 |
| Bloquant : perte | — | Pertes › « Déclarer une perte » : produits comptés seulement, raison, « autre » avec commentaire, au plus le stock lu, journée close refusée | 6 |
| Bloquant : clôture | — | Encadré TF Buddy de la Clôture : cuissons pas entièrement reçues (raison), événements à rapprocher (oui / non) ; rien n'est envoyé tant que ce n'est pas rempli, et c'est dit | 13, 14, 15 |
| Gênant : corrections, nouvelle tentative, journal | — | « corriger… » (une raison, la borne du comptage oui / non), « affecter… », « Relancer les ventes », journal par pages | 9, 10 |
| E15 : mouvements | Type pris dans `source`, une sortie sans delta affichée positive | Type pris dans `movement_type` puis dans la raison, signe donné par `direction`, « entrée historique » ; recherche, raison, produit, page suivante, détail de ligne, CSV avec tous les filtres | 3, 3b |
| Gênant : comptage | Entier seulement | Quatre décimales (une pièce entamée) | 2 |
| Gênant · erreur 4 : tarifs | Sans date, sans B2B | Date, public magasin ou B2B, it et pl, sans date, plusieurs catégories ; PDF des allergènes, fiche technique | 4 |
| Gênant : périodes | Une période à la fois | PDF composé des périodes cochées | 5 |
| E16 · erreur 3 : modèle | Une case vide partait à `null` | Une case vide prend la proposition de TF Buddy, au moins 1 pour un obligatoire ; sinon 422 avec les jours | 8 |
| Gênant : filtres du modèle | — | Groupe, catégorie, secteur, période (« sans période »), durée de vie, Optionnels, « tout effacer » | 7 |
| Confort : pertes | — | « Aujourd'hui », filtre « 0 à 2 % » | 6 |
| E20 · erreur 6 : accès | `/formation/ref/fiches` refusé (403) au franchisé | Lisible en GET seulement (`shared/src/acces.php`) | — |

Ces changements sont dans le serveur seulement, sans écran nouveau : E2, E15, E16 et E20 (voir le tableau), ainsi que le
504 « incertain » de chaque écriture.

## Ce qui n'est pas fait, et pourquoi

- **Produits au téléphone** : le téléphone n'a pas d'entrée pour eux. Il faut une décision et une maquette ; `dashboard.js` n'a pas été touché.
- **Paramètres, ressources, plan, recalcul / régénération, PDF du plan de la semaine de TF Buddy** : ce serait un second moteur de plan à côté de celui du cockpit (doublon 3). Le Plan du cockpit part déjà du Modèle.
- **Recettes, sous-recettes** : hors du domaine. **Erreur 5** (`recette_produit.php` en SQL) : pas dans ce lot. **Erreur 7** : dans le panel TF Buddy.
- **PDF groupé original des périodes** : il demande un POST binaire que `PanelApi` ne sait pas faire. La version composée est servie.
- **Confort** : marge attendue, prix des concurrents, attributs de la fiche, aperçu de la 1re fournée, choix des jours dans le PDF, recherche et plage du rapprochement, ventes au-delà de 100, analyse de planification (§12).

## Les captures

`node capturer.cjs`, avec Playwright et deux bancs (`banc.php`) :
- l'avant sert le code de HEAD sur 8332 (`AVANT_RACINE`) ;
- l'après sert ce dossier sur 8331.

Les simulateurs (`produits_sim.php`, `production_sim.php`) ont la forme réelle des réponses, celle du dépôt du panel TF
Buddy, et c'est la même des deux côtés.

La Clôture de `/production` n'a pas sa base au banc :
- les lignes du cockpit sont fictives et posées par le script ;
- l'encadré TF Buddy vient de `pont-cloture.php`, qui fait tourner le vrai `pfClotureTfbLu` / `pfVersCloture` contre le TF Buddy simulé, avec le même état.

Rien n'est envoyé au vrai TF Buddy ni au cockpit de production.

## Lot 4 : le confort (04/12/2026)

Le confort de la fin de l'audit C (`docs/audit-reprise-2026-12-04/C-produits-production.md`), sans nouvel écran : un
filtre, une colonne ou un bouton dans la barre qui existe. Tout est lu et écrit dans TF Buddy, rien n'est gardé.

| Capture | Ce qu'elle montre |
|---|---|
| `lot4-{avant,apres}-1-tarifs` | Tarifs : la colonne Concurrents (prix relevés ces 180 jours, le détail au survol, en ocre si mon prix est au-dessus), « attendue N % » sous la marge |
| `lot4-apres-1b-tarifs-sous-attendue` | le filtre « Sous la marge attendue » |
| `lot4-apres-1c`, `1d` | « Recalculer les coûts » : une confirmation, le compte du magasin, puis les coûts relus |
| `lot4-{avant,apres}-2-fiche-produit` | la fiche (un clic sur le nom ou le coût) : photos de la recette, coût HT et TTC, attributs, compétences, allergènes, la fiche technique d'une sous-recette |
| `lot4-{avant,apres}-3-pertes`, `3b` | Pertes : le total vendu, la part du coût des recettes ; le tri par colonne, la recherche |
| `lot4-{avant,apres}-4-periodes`, `4b` | Périodes : la recherche, chaque année / une fois, « sans image » pour le webshop |
| `lot4-{avant,apres}-5-retours`, `5b` à `5e` | Retours : avec activité / tout, la recherche (nom, code, n°), le code, l'heure du comptage en cuisine, « Ventes suivantes › » au-delà de la première page |
| `lot4-{avant,apres}-6-modele-documents` | « Liste de production… » : jours, durées de vie, obligatoires ; l'analyse de planification (PDF) et le planogramme (CSV) de TF Buddy |

Pas fait, et pourquoi :
- l'aperçu de la 1re fournée et les fours de TF Buddy : ils appartiennent au plan de TF Buddy, écarté (second moteur) ;
- l'analyse de planification en écran : le Modèle montre déjà six semaines de ventes ; le PDF de TF Buddy suffit ;
- le PDF original groupé des périodes : un POST binaire demanderait de changer `PanelApi::binaire` (GET seulement), dans `shared/` ;
- la liste des recettes et celle des sous-recettes : elles doubleraient les coûts de Tarifs ; une sous-recette s'ouvre depuis la fiche.

Erreur 5 : `src/recette_produit.php` lit tout par l'API (`/products/{pid}`, `/shops/{s}/recipes/{rid}/cost`) ; la copie SQL
des tables de TF Buddy et son cache de 24 h sont retirés (l'API rend tout ce que la fiche montre).

`node capturer-lot4.cjs`, deux bancs : l'après sur 8531 (ce dépôt), l'avant sur 8532 (le commit de départ du lot 4 avec les
simulateurs du lot 4 : `banc.php`, `produits_sim.php`, `production_sim.php`, `concurrents_sim.php`). Les concurrents, la
fiche, la recette, les photos (hôte fictif `photos.banc.test`, servi par le script), la deuxième page des ventes et les
documents de planification sont FICTIFS. Rien n'est envoyé au vrai TF Buddy ni au cockpit de production.
