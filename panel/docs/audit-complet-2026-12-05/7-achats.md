# Audit complet · part 7 · Achats (05/12/2026)

Matières, Commandes fournisseurs, Stock et inventaires, Réclamations (produit et hors produit), les documents et le
changement de prix, essayés dans le vrai dashboard (site assemblé, port 8670) piloté par Playwright à 1440×940 et 390×844,
avec le jeton fictif du magasin 3. Les routes d'Achats et des réclamations vont au banc (`achats_sim.php`, port 8570,
`BANC_ACCES=panel`) ; pas de base de test : ces routes n'en lisent pas, l'état du banc est un fichier du dossier de travail.
Le reste de la page rend `{}`. En ligne : une quinzaine de GET sur le cockpit (réclamations, références, inventaires et
document d'un autre magasin, trois fiches matière), toute requête non-GET bloquée en 403 avant d'ouvrir une page, TF Buddy
bloqué. Les photos fictives déposées dans `public/uploads/reclamations/` par les essais sont effacées.

## Le compte

| Fonctions essayées | ok | bug | design | amélioration | pas testé |
|---|---|---|---|---|---|
| 182 | 141 | 23 | 7 | 4 | 7 |

Bugs : bloquants 3 (B1, B2, B3) · majeurs 3 (B4, B5, B6) · mineurs 10 (B7 à B16). Ce sont 16 bugs distincts, cités sur 23
lignes. Design : 9 écarts (D1 à D9) ; D1, D3, D4, D8 et D9 sur 7 lignes, D2, D5, D6 et D7 relevés dans le code.
Améliorations : 6 propositions (A1 à A6), dont 4 lignes des tableaux.

## 1. Matières › Matières

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Liste par catégorie de stock | Ouvrir | 25 matières chez 4 fournisseurs, n°, SKU, allergènes, prix unitaire HT | ok | vu au banc |
| Catégorie repliée ou ouverte | Clic sur ▸ et ▾ | La catégorie s'ouvre et se ferme, le compte reste | ok | vu au banc |
| Filtre fournisseur | Choisir SLFood | Seules ses matières | ok | vu au banc |
| Filtre source (centrale, libre) | Choisir Libre | Seules les matières libres | ok | vu au banc |
| Recherche (correctif du 04/12) | Taper « œuf », « farine » | Le champ garde le focus, les accents et chaque lettre | ok | vu au banc |
| Recherche sans résultat | Taper « zzz » | Phrase vide, pas d'erreur | ok | vu au banc |
| Lien « N recettes » | Clic | La liste des recettes s'ouvre sous la ligne, se replie | ok | vu au banc |
| Colonne En stock | Lire | L'état ne se dit que par la couleur du chiffre (vert, or, rouge), sans mot | design | code p/public/dashboard/achats.js:211 (D1) |
| Libellé de la recherche | Lire à 1440 | « Rechercher une matière, un n° ou un SKU » coupé | design | vu au banc (D8) |

## 2. Matières › Tarifs et changement de prix

Capture : `captures/7-tarifs-lot.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Fournisseur du tarif | Changer de fournisseur | Le calendrier se relit | ok | vu au banc |
| À venir / Tout | Clic | 2 changements à venir, 11 lignes en tout | ok | vu au banc |
| Variation au prix à l'unité (correctif du 04/12) | Lire œufs et lait | Œufs 0,0 % quand le colis change ; lait + 5,3 % puis + 6,0 % le 17/12 | ok | vu au banc |
| évolution | Clic, puis replier | L'historique du prix de l'emballage s'ouvre et se ferme | ok | vu au banc |
| « dont 2 hausses » | Lire | Ne compte que les hausses de 5 % et plus ; le lot compte autrement | amélioration | code p/public/dashboard/achats.js:240-264 (A3) |
| tarif PDF | Clic | Aperçu commun, « Matière (franchise) » en colonne (décision D2) | ok | vu au banc |
| `GET /dashboard/achats/lot` depuis la notification | Notifications › lot 72 | Le lot 12 s'ouvre au-dessus du tarif | ok | vu au banc |
| Lot d'un autre magasin | GET lot 13 | Refusé | ok | vu au banc |
| J'ai pris connaissance | Clic, confirmation | `POST /price-change-batches/12/read {id_shop:3, id_employee:57}`, message | ok | vu au banc |
| Fermer le lot | Clic | Le bloc disparaît | ok | vu au banc |
| Lecture du lot | Ouvrir | TF Buddy verrouille le lot à la lecture (simulé au banc comme au panel) | ok | vu au banc |

## 3. Matières › Fournisseurs (contacts)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Liste des fournisseurs | Ouvrir | Adresse, source, jours de livraison, minimum, paliers de port, contacts | ok | vu au banc |
| tarif PDF par fournisseur | Clic | Aperçu du tarif | ok | vu au banc |
| gérer les contacts, liste vide | Ouvrir | « Aucun contact pour l'instant… » | ok | vu au banc |
| Ajouter un contact | Nom, téléphone, e-mail | Ajouté, liste relue | ok | vu au banc |
| Champs vides | Enregistrer sans nom | « Il faut le nom, le téléphone et l'e-mail du contact. » | ok | vu au banc |
| E-mail faux | « pas-un-email » | « e-mail illisible » | ok | vu au banc |
| Double clic sur Enregistrer | Deux clics rapides | Un seul POST | ok | vu au banc |
| Modifier, retirer (avec « Retirer ce contact ? ») | Clic | PATCH puis DELETE, liste relue | ok | vu au banc |
| Contact d'un autre fournisseur | Contact 75 | Refusé | ok | vu au banc |
| Touche Échap | Échap dans la fenêtre | La fenêtre reste ouverte | amélioration | code p/public/dashboard/achats.js:1003 (A1) |

## 4. Matières › fiche matière (lecture en ligne)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| `GET /analyse/matieres/fiche` | Matières 178, 430, 637, magasin 3 | 200, prix du magasin, réseau (4 magasins), fournisseurs | ok | vu en réel |
| Prix d'achat d'un magasin à l'autre | Comparer les prix du réseau (sans les reporter) | Matière 178 : 2 prix pour 4 magasins, celui du magasin 3 diffère | ok | vu en réel (sert à B1) |
| `?sondeRecette=` | Lecture du code, non appelée | Un GET du cockpit appelle `/recipes/{rid}/flatten` | bug | code p/src/matiere_fiche.php:226 et :336 (B6) |
| Écran de la fiche (Produits › fiche › Recette) | | Hors banc, part 5 | pas testé | |

## 5. Commandes fournisseurs › En cours

Capture : `captures/7-suivi.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Liste et résumé | Ouvrir | 3 commandes, 993,50 € HT, livraison, état chez le fournisseur, valeur | ok | vu au banc |
| suivi (commande 501) | Clic | État, dates, écart de lignes, totaux, transport, consignes, documents | ok | vu au banc |
| État du suivi | Lire | « finalized » en anglais ; aussi dans l'en-tête de la réception | bug | vu au banc, code p/public/dashboard/achats.js:69 (B13) |
| Noms des documents | Lire | « DELIVERY_NOTE BL-2026-1203 · INVOICE_PROFORMA PF-2026-0877 » | bug | vu au banc, code p/public/dashboard/achats.js:346 (B13) |
| Bon de livraison, CMR | Clic | Aperçu commun, fichier « Document-du-fournisseur.pdf » | ok | vu au banc (A5) |
| replier | Clic | Le suivi se ferme | ok | vu au banc |
| suivi (502, lignes modifiées) | Clic | « Quantité ajustée au palier », écart − 15,50 € | ok | vu au banc |
| Écart des totaux | Lire | « écart -25,20 € » (trait d'union) à côté de « − 1 » (signe moins) | design | vu au banc (D9) |
| PDF de la commande | Clic | Aperçu « Bon de commande » | ok | vu au banc |
| renvoyer l'e-mail (503) | Clic | Le seul contact est choisi, Envoyer actif | ok | vu au banc |
| Envoyer | Clic | `POST /orders/503/email {id_contact, id_order, id_shop, id_employee}`, « La commande est partie par e-mail. » | ok | vu au banc |
| archiver (502) | Clic | Confirmation qui dit que le fournisseur n'est pas averti | ok | vu au banc |
| Annuler, clic sur le fond | Clic | La fenêtre se ferme, rien n'est écrit | ok | vu au banc |
| Échap | Touche | La fenêtre reste | amélioration | vu au banc (A1) |
| Archiver | Confirmer | PATCH ARCHIVED, 2 commandes en cours | ok | vu au banc |
| Commande complémentaire : PDF | Clic | Aperçu « Commande complémentaire » | ok | vu au banc |
| Commande complémentaire : archiver | Confirmer | `PATCH /supplement-orders/880/archive`, la ligne sort | ok | vu au banc |
| Rail : commandes attendues | Lire | « 1 » sur Commandes fournisseurs | ok | vu au banc |

## 6. Commandes fournisseurs › En cours › Réception

Capture : `captures/7-reception.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Réceptionner (501) | Clic | Lignes commandé, en route, livré, écart, prix, total ; 630,50 € | ok | vu au banc |
| Livré − et + | Clic sur − | Beurre 4 → 3, écart − 1, total 541,50 € | ok | vu au banc |
| Livré tapé puis clic sur la ligne suivante | 1, 2, 1 | La deuxième saisie se perd | bug | vu au banc, code p/public/dashboard/achats.js:968 (B4) |
| Livrée le, date future | 15/01/2027 tapé | Champ invalide mais envoyé : `delivered_on 2027-01-15T10:00` | bug | vu au banc, code p/src/achats.php:1673 (B12) |
| Réceptionner la commande | Clic | « 2 écarts… TF Buddy n'a pas recalculé le prix de revient… Laissés de côté : Sachets de vanille » | ok | vu au banc |
| Corps envoyé | Lire | `shipment_revision`, `pack_diff_qty`, `confirm_exclude_unmapped_products`, employé 57 | ok | vu au banc |
| Prix du colis modifiable | | Aucune ligne modifiable au banc | pas testé | |
| Envoi révisé (409) et « Réceptionner sans ces produits » | | Le banc rend les exclus sans refus d'abord | pas testé | |

## 7. Commandes fournisseurs › En cours › Livraison libre et fournisseur libre

Captures : `captures/7-livraison-libre.png`, `captures/7-tva-melangee.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir « saisir une livraison libre » | Clic | Matières libres seulement, fournisseurs libres seulement | ok | vu au banc |
| Bouton qui suit la frappe (confort 1) | Matière, fournisseur, quantité, puis prix | Désactivé, puis actif au premier chiffre du prix | ok | vu au banc |
| Livrée le | Lire | `max` = aujourd'hui | ok | vu au banc |
| Confirmation (confort 4) | Enregistrer | « 1 ligne · 1 commande créée… », tableau des lignes | ok | vu au banc |
| Enregistrer la livraison | Confirmer | `manual-open-deliveries`, `creation_batch_uuid`, message | ok | vu au banc |
| Nouveau fournisseur : n° de TVA tapé | « BE0999999999 » | Le champ devient « E0999999999B » | bug | vu au banc, code p/public/dashboard/achats.js:991 et :791 (B5) |
| Nouveau fournisseur : nom tapé | « Techni » | « echniT » | bug | vu au banc (B5) |
| Chercher dans VIES | Après la TVA mélangée | « numéro de TVA illisible », sans dire pourquoi | bug | vu au banc (B5) |
| Chercher dans VIES | TVA retapée | « Société trouvée dans VIES. », nom et adresse remplis | ok | vu au banc |
| IBAN faux | « XX12 » | « IBAN illisible » ; l'IBAN n'est ni rendu ni journalisé | ok | vu au banc, code p/src/achats.php:1769-1771 |
| Site faux | « pas une adresse » | « adresse du site illisible » | ok | vu au banc |
| E-mail faux | « pas-un-email » | « e-mail illisible » | ok | vu au banc |
| Main-d'œuvre (D12) | − 1, puis 1,5 h à 30 €/h | « main-d'œuvre : un nombre positif », puis envoyée | ok | vu au banc |
| Ajouter le fournisseur | Clic | Créé, choisi par défaut dans la fenêtre | ok | vu au banc |
| Même TVA une seconde fois | Clic | « Un fournisseur avec ce numéro de TVA existe déjà… » | ok | vu au banc |
| Unité d'une ligne, prix géré par le réseau | | Pas de matière libre à prix conseillé au banc | pas testé | |

## 8. Commandes fournisseurs › Nouvelle commande

Captures : `captures/7-nouvelle.png`, `captures/7-sous-minimum.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Fournisseur par défaut | Ouvrir | SLFood, conditions et paliers de port lus | ok | vu au banc |
| Livrée le | Lire | Les jours de livraison seulement (mar. et jeu. pour SLFood, tous les jours pour Métro) | ok | vu au banc |
| Pour N jours, plafond 90 | 91, 500 | 90 | ok | vu au banc |
| Pour 0 ou − 3 jours | Taper | Le champ garde 0 ou − 3, le calcul reste à 7 jours, sans message | bug | vu au banc, code p/public/dashboard/achats.js:974 (B10) |
| Ventes 50 à 300 % | 40, 352 | 50, 300 | ok | vu au banc |
| Ventes 0 | Taper | Le champ montre 0, le calcul reste à 300 % | bug | vu au banc, code p/public/dashboard/achats.js:976 (B10) |
| Dès le, date passée | 01/11 | Calcul « dès le 01/11 » sans avertissement | amélioration | vu au banc (A4) |
| Colis − et + | Clic | Quantité, valeur et total suivent | ok | vu au banc |
| Colis tapé puis clic sur la ligne suivante | 5, 1, 7 | La deuxième saisie se perd | bug | vu au banc, code p/public/dashboard/achats.js:971 (B4) |
| Stock limité (Crème, 2 colis) | + au plafond, taper 9 | + désactivé, 9 devient 2 | ok | vu au banc |
| Matière que le fournisseur ne propose plus | Mascarpone | Commandable, « le fournisseur ne le propose plus » (décision lot 4) | ok | vu au banc |
| Minimum de remplissage | Lire | « 1 référence… écartée du calcul, à corriger dans Stock », lien | ok | vu au banc |
| Lien vers Stock › À corriger | Clic | Stock, filtre « À corriger » actif | ok | vu au banc |
| + ajouter une matière | Clic | Les autres matières du fournisseur s'ajoutent | ok | vu au banc |
| Paliers de port | 582,90 € | 18,00 € (400 à 700 €) | ok | vu au banc |
| Sous le minimum (Moulins, 150 €) | Peu de colis | « Passer la commande » désactivé, demande possible, message | ok | vu au banc |
| Enregistrer comme demande d'achat | Clic | `requisition_items` en unités de base, type standard ; onglet Demandes | ok | vu au banc |
| Passer la commande | Double clic | Une seule commande, `expected_date 2026-12-10`, 8 lignes, employé 57 | ok | vu au banc |

## 9. Commandes fournisseurs › Reçues

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Liste, la plus récente en haut | Ouvrir | 4 commandes, puis 5 après la réception | ok | vu au banc |
| Valeur reçue HT | Ouvrir puis détail (486) | 469,40 € dans la liste, 456,80 € une fois le détail ouvert | bug | vu au banc, code p/src/achats.php:322 et p/public/dashboard/achats.js:386 (B2) |
| détail | Clic | Commandé, livré, écart, total ; « 1 écart » dans la ligne | ok | vu au banc |
| Filtre matière | Farine de froment T55 | 1 commande « avec Farine de froment T55 » | ok | vu au banc |
| Recherche | « moulins », « zzz » | 1, puis 0 commande | ok | vu au banc |
| PDF | Clic | Aperçu « Bon de commande » | ok | vu au banc |
| réclamer (correctif du 04/12, bloquant 1) | Lait entier de la 486 | Réclamations › Produits, matière et livraison « livrée le 28/11 · …6-1188 » choisies | ok | vu au banc |
| « N de plus » | | 4 commandes au banc, sous le pas de 50 | pas testé | |

## 10. Commandes fournisseurs › Demandes d'achat

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Liste | Ouvrir | 6 demandes, période, ventes, lignes, valeur, « en attente » | ok | vu au banc |
| PDF | Clic | Aperçu « Demande d'achat » | ok | vu au banc |
| Tuile « Ventes prévues » du PDF | Lire | « 100 » sans « % » | bug | vu au banc, code p/src/achats.php:1442 (B14) |
| commander | Demande 366 (14 jours, 120 %) | Nouvelle commande avec ses quantités, mais réglée et annoncée « 7 jours à 100 % » | bug | vu au banc, code p/public/dashboard/achats.js:883 (B15) |
| repartir du besoin | Clic | Les quantités du calcul reviennent | ok | vu au banc |
| clôturer | Confirmer | PATCH REALISED, 5 demandes | ok | vu au banc |
| Clôturer celles de plus d'un mois | Confirmer « Clôturer 3 » | 3 PATCH, « 3 demandes clôturées. » ; bouton désactivé ensuite, avec sa raison | ok | vu au banc |

## 11. Stock et inventaires › Stock

Capture : `captures/7-stock-a-corriger.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Résumé | Lire | 23 références, 8 sous le minimum, 6 à zéro, 2 à corriger, dernier inventaire | ok | vu au banc |
| Filtres Sous le minimum, À zéro, À corriger, Tout | Clic | Les lignes suivent ; « À corriger » montre « 999 · à corriger » | ok | vu au banc |
| minimum (fenêtre) | Sucre perlé (999) | Champ vide, « 999 par jour est un chiffre de remplissage » | ok | vu au banc |
| Minimum négatif | − 2 | « matière ou minimum invalide » | ok | vu au banc |
| Minimum 2,5 | Enregistrer | PATCH `minimum_quantity_per_day 2.5`, 1 seul à corriger | ok | vu au banc |
| Minimum laissé vide | Enregistrer | 0 enregistré, « Minimum enregistré. » | bug | vu au banc, code p/public/dashboard/achats.js:902 (B11) |
| Recherche | Lecture du code | Même champ `ach-q` que Matières, essayé là | ok | code p/public/dashboard/achats.js:958 |

## 12. Stock et inventaires › Inventaire (bureau et téléphone)

Captures : `captures/7-saisie-perdue.png` (prise après avoir vidé le stockage local, donc sans le jeton : d'où « se
connecter »), `captures/7-hors-stock-raz.png`, `captures/7-inventaire-resume.png`, `captures/7-inventaire-telephone.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Saisir : compté et écart | Taper 2 | Écart + 2 | ok | vu au banc |
| Compté tapé puis clic sur la ligne suivante | 2, 3, 4 (bureau) | Bâtons boulangers reste « pas compté » | bug | vu au banc, code p/public/dashboard/achats.js:978 et :791 (B4) |
| Même geste au téléphone | Toucher la ligne suivante | La saisie se perd aussi | bug | vu au banc (B4) |
| + 1 colis | Deux clics | 20 kg | ok | vu au banc |
| Catégorie, Précédente, Suivante | Clic | Catégorie 1 à 7, comptes par catégorie | ok | vu au banc |
| Hors stock | Compter 1,2 | Ajouté au total | ok | vu au banc |
| Recommencer la catégorie sur Hors stock | Clic | Rien ne s'efface, le bouton reste actif | bug | vu au banc, code p/public/dashboard/achats.js:906 (B7) |
| Tout effacer | Confirmer | Comptes et codes effacés, rien n'est envoyé | ok | vu au banc |
| Comptes gardés | Recharger la page | Les comptes reviennent | ok | vu au banc |
| Résumé et validation (correctif C2) | Ouvrir | « 3 matières comptées · 3 écarts · 16 matières non comptées passent à 0 » | ok | vu au banc |
| Valider | Confirmer | MANUAL, tout le stock envoyé, non compté à 0 ; PDF ouvert (C3) | ok | vu au banc |
| Scanner : Entrée | Taper un code, Entrée | Code ajouté, focus gardé ; code de moins de 3 caractères ignoré | ok | vu au banc |
| Retirer un code | Clic sur × | Le code sort | ok | vu au banc |
| Photo du code (correctif du 04/12) | EAN-13 fictif | Un seul code ajouté | ok | vu au banc |
| Reconnaître les codes | Clic | `verify-codes`, 3 matières, colis et comptes | ok | vu au banc |
| Valider le scan | Confirmer | SCANNER, `total_quantity_in_base_unit`, codes relus par le serveur | ok | vu au banc |
| Sans le compte du magasin | Ouvrir | Lecture possible, validation refusée avec « se connecter » | ok | vu au banc |
| Téléphone 390×844 | Ouvrir | Inventaire d'abord, sans débord | ok | vu au banc |
| Barre d'outils à 1440 | Lire | « Suivante › » passe sur une seconde ligne | design | vu au banc (D8) |

## 13. Stock et inventaires › Historique

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Liste | Ouvrir | Date, auteur, saisi ou scanné, valeur | ok | vu au banc |
| détail | Clic | Lignes comptées, « TF Buddy ne rend pas le stock d'avant » | ok | vu au banc |
| PDF (saisi et scanné) | Clic | Valeur HT ; emballages pour le scanné | ok | vu au banc |
| modifier (D6) | « Mettre aussi le stock à jour » décoché | `override_inventory false`, « stock inchangé » | ok | vu au banc |
| Annuler cet inventaire | Confirmer | `revert-last`, « le stock d'avant est revenu » | ok | vu au banc |
| Inventaire d'un autre magasin | GET inventaire 232 avec le magasin 3 | « n'est pas celui du magasin » | ok | vu en réel |

## 14. Réclamations › Produits (bureau et téléphone)

Captures : `captures/7-reclamation-plafond.png`, `captures/7-reclamation-sku.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Venue de Reçues | Lait entier, 486 | Produit et livraison choisis, « au plus 24 l, le livré (2 colis de 12 l) » | ok | vu au banc |
| La photo obligatoire | Sans photo | « Prendre la photo d'abord » | ok | vu au banc |
| Prendre la photo | Fichier fictif | Vignette, « Une autre » | ok | vu au banc |
| Quatre photos au plus | 4 photos au téléphone | Plus de « Une autre » ; retirer une photo le rend | ok | vu au banc |
| Au plus N, à l'écran | 30 l | « Au plus 24 l : la quantité livrée… », bouton « Au plus 24 l » désactivé | ok | vu au banc |
| Au plus N, au serveur | POST 30 l sans l'écran | 422 « au plus 24 », photo effacée | ok | vu au banc |
| Matière absente de la livraison | POST livraison 484 | 422 « cette matière n'est pas dans la livraison choisie » | ok | vu au banc |
| Combien moins et plus, virgule | 2, puis « 1,5 » | Valeur suit | ok | vu au banc |
| Valeur estimée | 1 l à 1,05 € | « 1 × 1,05 € = 1 € » ; 30 l : « = 32 € » | bug | vu au banc, code p/public/dashboard/dashboard.js:77 (B16) |
| Saisir : nom | « lait » | Lait entier proposé | ok | vu au banc |
| Saisir : SKU | « s11 », « S11-213 », « 213 » | « Aucun produit ne contient… » | bug | vu au banc, code p/public/dashboard/dashboard.js:11152 (B8) |
| Produits déjà réclamés | Lire | Beurre, Crème, Lait en tête | ok | vu au banc |
| Envoyer à SLFood | Clic | « Envoyée à SLFood · n° 702 », livraison 486, une photo | ok | vu au banc |
| Envoi au téléphone | 3 photos | n° 703, 3 photos | ok | vu au banc |
| Filtres Toutes, En attente, Réglées | Clic | 4, 3, 1 cartes | ok | vu au banc |
| Montant « au prix d'achat » | Réel, matière 178 | Chiffré au prix d'un autre magasin | bug | vu en réel, code p/src/reclamations_magasin.php:57 (B1) |
| Liste sans `shop` | GET réel sans paramètre | 46 réclamations de 4 magasins | bug | vu en réel, code p/src/reclamations_magasin.php:74 (B3) |
| Glyphes coche, croix, plus pleine chasse, clavier | Téléphone | Le clavier (U+2328) s'affiche en emoji rouge | design | vu au banc (D3) |
| Pastille de problème choisie | Lire | Bordeaux plein, comme un bouton | design | code p/public/dashboard/dashboard.css:1072 (D4) |
| Filtres de l'historique | Lire | Actif en encre noire | design | code p/public/dashboard/dashboard.css:1113 (D4) |
| Scan en direct (caméra, https) | | Le banc est en http | pas testé | |

## 15. Réclamations › Hors produit

Capture : `captures/7-hors-produit-telephone.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Formulaire | Ouvrir au téléphone | Envoyer désactivé sans fournisseur ni motif | ok | vu au banc |
| Fournisseur | SLFood | Livraisons reçues de SLFood seulement | ok | vu au banc |
| Livraison concernée | 1188 | Gardée | ok | vu au banc |
| Le problème | Clic | Liseré bordeaux, Envoyer actif | ok | vu au banc |
| Ce qui s'est passé | Taper | Gardé, envoyé | ok | vu au banc |
| Deux photos au plus (correctif du 04/12) | 3 fichiers | 2 vignettes, le champ disparaît ; retirer en rend un | ok | vu au banc |
| Envoyer la réclamation | Clic | « Réclamation envoyée (n° 704). », 2 pièces jointes | ok | vu au banc |
| Renvoyer les photos | | Le banc prend toujours les photos | pas testé | |

## 16. Documents

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Bon de commande, demande, inventaire, tarif, complément, document fournisseur, CMR | Ouvrir | PDF 200, aperçu commun | ok | vu au banc |
| Original TF Buddy | `original=1` | PDF 200 | ok | vu au banc |
| Sans jeton | GET | 403 `SHOP_TOKEN_REQUIRED` | ok | vu au banc |
| Type inconnu | GET | 400 | ok | vu au banc |
| Commande qui n'existe pas | GET avec jeton | 403 « HTTP 403 : SHOP_TOKEN_REQUIRED » au lieu de 404 | bug | vu au banc, code p/src/achats.php:1353 (B9) |
| Document d'un autre magasin | GET document 232, magasin 3 | 404 | ok | vu en réel |
| « Livrer à » | Lire | La rue du magasin (décision) | ok | vu au banc |

## 17. Sans le compte du magasin, cloisonnement

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| En cours sans jeton | Ouvrir | Refus clair, « Connecter le compte TF Buddy du magasin », Relire | ok | vu au banc |
| Nouvelle commande sans jeton | Ouvrir | Besoin refusé, même carte | ok | vu au banc |
| Matières, Stock sans jeton | Ouvrir | Lecture par le compte consultant | ok | vu au banc |
| Réclamations sans jeton | Ouvrir | Formulaire et historique lisibles | ok | vu au banc |
| Jeton du magasin 3 pour le magasin 5 | Lire | Refusé | ok | vu au banc |

## Bugs

### B1 · Le montant d'une réclamation prend le prix d'achat d'un autre magasin — bloquant
- Où : `p/src/reclamations_magasin.php:57` (`/shops/{premier magasin}/materials`, commentaire « la même matière a le même
  prix d'achat d'un magasin à l'autre »).
- Reproduire : en ligne, `GET /analyse/matieres/fiche?mid=178&shop=3`, puis `GET /fournisseurs/reclamations?shop=3&mois=12`.
- Constaté : la matière 178 a 2 prix d'achat sur 4 magasins ; celui du magasin 3 diffère des trois autres. Ses 3
  réclamations sont chiffrées avec un prix unitaire qui n'est pas le sien (valeurs non reportées). Matières 430 et 637 : un
  seul prix.
- Attendu : chaque réclamation chiffrée au prix de son magasin.
- Correction proposée : lire `/shops/{s}/materials` pour chaque magasin présent dans la liste (en parallèle, avec le cache
  existant), indexer `[shop][matière]` ; garder le premier magasin en repli seulement.

### B2 · Reçues : « Valeur reçue HT » montre la valeur commandée tant que le détail est fermé — bloquant
- Où : `p/src/achats.php:322` (`approximate_value_net`), `p/public/dashboard/achats.js:386`.
- Reproduire : banc, Reçues, commande SLF-2026-1188 (3 colis de lait commandés, 2 livrés).
- Constaté : 469,40 € dans la liste ; 456,80 € dans la même ligne dès que « détail » est ouvert. À confirmer en réel :
  sans le compte du magasin, les commandes réelles ne se lisent pas, et le banc suit le nom du champ (valeur estimée à la
  commande).
- Attendu : la valeur reçue partout, ou la colonne nommée « Valeur commandée HT ».
- Correction proposée : rendre la valeur livrée dans la liste (déjà lue pour les écarts au détail) ou renommer la colonne
  et n'afficher « reçue » qu'après lecture de la livraison.

### B3 · Les réclamations et leurs références sans `shop` rendent tout le réseau à une session de magasin — bloquant
- Où : `p/src/reclamations_magasin.php:74` (`$seul = 0` : tous les magasins), `rcRefsMagasin(0)` (livraisons de tous les
  magasins), `shared/src/acces.php:363` (seuls les magasins nommés dans la requête sont contrôlés).
- Reproduire : session de magasin (mode console), `GET /fournisseurs/reclamations` sans `shop`.
- Constaté : en ligne (mode ouvert), 46 réclamations des magasins 2, 3, 4 et 5. En mode console, la garde laisse passer
  une session de magasin : `/fournisseurs` est une route de magasin et aucun magasin n'est nommé. Latent tant que le cockpit
  en ligne est ouvert.
- Attendu : une session de magasin ne lit que ses réclamations.
- Correction proposée : pour une session de magasin, imposer `shop` (refus 400 sans lui) dans `ep_fournisseurs_reclamations`
  et `ep_reclamation_refs`, ou faire refuser par `accesRefus` toute route de magasin sans magasin nommé.

### B4 · Une saisie tapée puis suivie d'un clic sur le champ suivant se perd — majeur
- Où : `p/public/dashboard/achats.js:968` (livré), `:971` (colis), `:978` (compté), avec `rendre` `:791-798`.
- Reproduire : Inventaire › Saisir, taper 2, cliquer le champ de la ligne suivante, taper 3, puis la ligne d'après, taper
  4. Même geste dans Nouvelle commande (colis) et à la réception (livré), au bureau et au téléphone.
- Constaté : la deuxième saisie disparaît, la ligne reste « pas comptée » (capture `captures/7-saisie-perdue.png`).
  Le « change » du premier champ redessine tout ; le focus revient au premier champ et le clic sur le second tombe sur un
  nœud retiré. Code d'origine, pas une régression.
- Attendu : chaque chiffre tapé reste.
- Correction proposée : comme la livraison libre (confort 1) : au « change », mettre à jour la ligne, l'écart et le total
  sans redessiner, ou redessiner au `requestAnimationFrame` après le `pointerdown` en rendant le focus au champ cliqué.

### B5 · Nouveau fournisseur libre : la première lettre du n° de TVA et du nom part à la fin — majeur
- Où : `p/public/dashboard/achats.js:991` (`rendre()` à la première lettre de la TVA et du nom) et `:791` (le curseur
  n'est rendu qu'aux champs qui ont un `id` ; ceux-ci n'en ont pas).
- Reproduire : banc, En cours › saisir une livraison libre › + nouveau fournisseur, taper « BE0999999999 » puis « Techni ».
- Constaté : « E0999999999B » et « echniT » (capture `captures/7-tva-melangee.png`). « Chercher » répond « numéro de TVA
  illisible » ; un nom mal tapé partirait tel quel à TF Buddy.
- Attendu : le texte tapé, dans l'ordre.
- Correction proposée : ne pas redessiner, activer « Chercher » et « Ajouter le fournisseur » en place (comme `libreEtat`),
  ou garder la position du curseur pour un champ repéré par `data-champ`.

### B6 · Un GET du cockpit peut lancer `/recipes/{rid}/flatten` dans TF Buddy — majeur
- Où : `p/src/matiere_fiche.php:226` (`?sondeRecette=` sur `/analyse/matieres/fiche`) et `:336` (`'aplatie' =>
  '/recipes/' . $rid . '/flatten'`).
- Reproduire : lecture du code seulement (non appelé : `flatten` est une écriture).
- Constaté : la sonde, dite « lecture seule », appelle `flatten` avec le compte consultant ; `/analyse` est ouvert aux
  sessions de magasin (`shared/src/acces.php:42`). `brut=1` y joint les corps entiers de TF Buddy.
- Attendu : aucune écriture derrière un GET, pas de sonde ouverte aux magasins.
- Correction proposée : retirer `flatten` des essais (ou retirer la sonde) et réserver `sondeRecette` au siège.

### B7 · « Recommencer la catégorie » ne fait rien sur Hors stock — mineur
- Où : `p/public/dashboard/achats.js:906` (filtre sur `st.D.stock.lignes`, pas sur les matières hors stock).
- Reproduire : Inventaire › Hors stock, compter 1,2 pour Graines de sésame, « Recommencer la catégorie ».
- Constaté : 1,2 reste, le bouton reste actif (capture `captures/7-hors-stock-raz.png`).
- Attendu : la catégorie se vide.
- Correction proposée : prendre les lignes de la catégorie affichée (stock et hors stock) comme le tableau.

### B8 · Une réclamation ne trouve pas un produit par un SKU qui a des lettres — mineur
- Où : `p/public/dashboard/dashboard.js:11152` (`String(m.sku).startsWith(q)` avec `q` en minuscules, `rcNorm` `:11055`).
- Reproduire : banc, Réclamations › Saisir, « S11-213 », « s11 » ou « 213 ».
- Constaté : « Aucun produit ne contient… » (capture `captures/7-reclamation-sku.png`). En réel, 41 SKU sur 402 du magasin 3
  ont des lettres ; un morceau de SKU n'est jamais trouvé.
- Attendu : le SKU trouvé, entier ou en partie, quelle que soit la casse.
- Correction proposée : `rcNorm(m.sku).includes(q)`.

### B9 · Document d'une commande qui n'existe pas : 403 « SHOP_TOKEN_REQUIRED » avec le jeton — mineur
- Où : `p/src/achats.php:1353` (le refus du compte consultant, lu en dernier, remplace le 404 du magasin).
- Reproduire : banc, `GET /dashboard/achats/document?shop=3&type=commande&id=999` avec le jeton.
- Constaté : 403 « HTTP 403 : SHOP_TOKEN_REQUIRED ».
- Attendu : 404 « commande introuvable ».
- Correction proposée : quand le compte du magasin a répondu 404, rendre ce 404.

### B10 · Nouvelle commande : 0 jour, − 3 jours ou 0 % restent dans le champ, le calcul garde l'ancienne valeur — mineur
- Où : `p/public/dashboard/achats.js:974` (`+val >= 1`) et `:976` (`+val > 0`) : la valeur refusée n'est ni corrigée ni
  dite.
- Reproduire : banc, Pour 0 ; Ventes 0 après 352.
- Constaté : « 0 » dans le champ, calcul à 7 jours ; « 0 » % dans le champ, calcul à 300 %.
- Attendu : le champ ramené à la valeur calculée (1 jour, 50 %) ou un message.
- Correction proposée : borner comme 91 → 90 et 40 → 50 et redessiner le champ.

### B11 · Minimum par jour laissé vide : 0 enregistré sans le dire — mineur
- Où : `p/public/dashboard/achats.js:902` (`+m.v` : `''` devient 0).
- Reproduire : Stock, « minimum » d'une matière à corriger (le champ s'ouvre vide), Enregistrer.
- Constaté : PATCH `minimum_quantity_per_day 0`, « Minimum enregistré. ».
- Attendu : Enregistrer désactivé tant que le champ est vide, ou un message.
- Correction proposée : refuser `''` côté écran ; 0 seulement tapé.

### B12 · Réception : une date future part à TF Buddy — mineur
- Où : `p/public/dashboard/achats.js:370` (`max` seulement), `p/src/achats.php:1673` (forme seulement).
- Reproduire : banc, Réceptionner, Livrée le 15/01/2027.
- Constaté : `delivered_on 2027-01-15T10:00` envoyé, réception acceptée.
- Attendu : refus d'une date après maintenant.
- Correction proposée : au serveur, ramener à maintenant ou refuser (422) une date future.

### B13 · Suivi chez le fournisseur : états et documents en anglais — mineur
- Où : `p/public/dashboard/achats.js:69` (`PREP` sans `FINALIZED`, `NEW`, `CANCELLED`), `:346` (`d.type` brut).
- Reproduire : banc, En cours › suivi de SLF-2026-1203.
- Constaté : « finalized », « DELIVERY_NOTE BL-2026-1203 · INVOICE_PROFORMA PF-2026-0877 » (capture `captures/7-suivi.png`).
- Attendu : « Finalisée », « Bon de livraison », « Facture pro forma ».
- Correction proposée : compléter `PREP`, ajouter une table des types de documents, repli « document ».

### B14 · PDF de la demande d'achat : « Ventes prévues 100 » sans % — mineur
- Où : `p/src/achats.php:1442`.
- Reproduire : banc, Demandes › PDF.
- Constaté : la tuile dit « 100 ».
- Attendu : « 100 % ».
- Correction proposée : `$dm['ventes'] . ' %'`.

### B15 · Commander une demande d'achat garde « 7 jours à 100 % » — mineur
- Où : `p/public/dashboard/achats.js:883` (seules les quantités sont reprises).
- Reproduire : banc, Demandes › commander la demande n° 366 (14 jours, 120 %).
- Constaté : les quantités de la demande, sous « Ce que TF Buddy calcule pour 7 jours dès le 05/12, à 100 % » ; la commande
  part avec `jours 7, ventes 100`.
- Attendu : la période, le début et les ventes de la demande.
- Correction proposée : reprendre `jours`, `debut` et `ventes` de la demande dans `st.nv`.

### B16 · Réclamation : la valeur arrondie à l'euro à côté d'un prix au centime — mineur
- Où : `p/public/dashboard/dashboard.js:77` (`fE` arrondit à l'euro), utilisé par `rcValeur`.
- Reproduire : banc, réclamation de 1 l de lait.
- Constaté : « 1 × 1,05 € = 1 € », « 30 × 1,05 € = 32 € ».
- Attendu : « 1,05 € », « 31,50 € ».
- Correction proposée : un format au centime pour cette ligne.

## Design system

### D1 · État du stock sans mot — (§7.13 « toujours avec un mot »)
- Où : `p/public/dashboard/achats.js:211`, Matières, colonne En stock.
- Constaté : vert, or ou rouge sur le chiffre seul ; un minimum de remplissage (« faux ») a le même rouge qu'un stock à zéro.
- Attendu : le mot (« sous le minimum », « à zéro », « à corriger ») ou le point de 8 px suivi du mot.

### D2 · Couleurs hors jetons — (§3)
- Où : `p/public/dashboard/achats.css:28` (`.ach-bleu #1f5f8b`, l'écart positif de l'inventaire) ;
  `p/public/dashboard/dashboard.css:1053, 1100, 1124, 1126, 1127, 1136` (`#7a4a12`, `#24502f`, `#f0f7f2`, `#fdf5ec`,
  `#8a3d0b`, `#eef4fa`, `#0b4a7a`).
- Constaté : bleu et verts codés en dur (captures `captures/7-saisie-perdue.png`, `captures/7-reclamation-plafond.png`).
- Attendu : `--green`, `--prize-soft` / `--prize-ink`, `--stop-soft` / `--stop`, ou l'encre.

### D3 · Glyphes coche, croix, plus et clavier — (§7.12, pas d'emoji)
- Où : `p/public/dashboard/dashboard.js:11207-11271` (réclamation), `p/public/dashboard/achats.js:171` (la coche des écarts nuls).
- Constaté : le clavier (U+2328) s'affiche en emoji rouge au téléphone (capture `captures/7-reclamation-sku.png`).
- Attendu : icônes SVG linéaires du §8.4.

### D4 · Choix et filtres des réclamations — (§2 « un bouton fait, une pastille choisit », §7.6)
- Où : `p/public/dashboard/dashboard.css:1072` (motif choisi en bordeaux plein), `:1113` (filtre actif en encre).
- Constaté : le motif choisi ressemble au bouton d'envoi ; « Toutes » actif en noir (capture
  `captures/7-reclamation-plafond.png`). Hors produit fait bien le liseré.
- Attendu : `.choice-pill.is-on` pour le motif, `.filter.is-on` (bordeaux) pour le filtre.

### D5 · Graisse 500 — (§4.1, deux graisses)
- Où : `p/public/dashboard/dashboard.css:1115` (`.rc-st{font:500 11px …}`).
- Attendu : 400 ou 700.

### D6 · Bordeaux pour un refus ou une erreur — (§2, jamais pour une erreur)
- Où : `p/public/dashboard/dashboard.css:1125` (`.rc-carte .rep.ko`), `:1139` (`.rc-scanmsg.ko`).
- Attendu : `--stop` ou `--danger`.

### D7 · Bandeaux teintés pleine largeur dans les cartes de réclamation — (règle de Sam : l'état par la couleur du texte ou un point)
- Où : `p/public/dashboard/dashboard.css:1124-1127` ; capture `captures/7-reclamation-plafond.png`.
- Constaté : « Envoyée il y a 13 jours » sur fond bleu, la réponse du fournisseur sur fond vert.
- Attendu : l'état en couleur de texte ou point de 8 px, sans aplat.

### D8 · Mise en page à 1440 — (§6, §7.5)
- Constaté : Inventaire, « Suivante › » passe seul sur une seconde ligne ; Matières, le libellé de la recherche est coupé.
- Attendu : la barre sur une ligne à 1440, un libellé plus court (« Matière, n° ou SKU »).

### D9 · Signes moins mélangés — (règle de Sam : le français ; part 3, D4)
- Où : suivi, « écart -25,20 € » (trait d'union) à côté de « − 1 » (U+2212) ; capture `captures/7-suivi.png`.
- Attendu : un seul signe, U+2212, comme les écarts.

## Améliorations

### A1 · Échap ferme les fenêtres d'Achats — effort petit
- Pourquoi : l'aperçu des documents se ferme à Échap, pas les fenêtres d'Achats (confirmer, contacts, livraison libre,
  minimum, résumé d'inventaire).
- Quoi : dans `touche` (`p/public/dashboard/achats.js:1003`), Échap = « fermer » quand rien n'est en cours.

### A2 · Un test d'écran pour la frappe — effort moyen
- Pourquoi : B4 et B5 échappent aux tests PHP (187 et 27 passent).
- Quoi : un script Playwright au banc (`p/bin`) qui tape et clique comme une personne : inventaire, colis, livré, TVA.

### A3 · Tarifs : compter les hausses comme le lot — effort petit
- Pourquoi : « dont 2 hausses » ne compte que 5 % et plus ; le lot de changement de prix compte toutes les hausses.
- Quoi : un seul seuil, dit dans la phrase (« dont 2 hausses de 5 % et plus »).

### A4 · Nouvelle commande : dire qu'un début passé calcule sur le passé — effort petit
- Pourquoi : « dès le 01/11 » est accepté sans un mot.
- Quoi : `min` à aujourd'hui sur le champ, ou une aide sous le calcul.

### A5 · Nommer les documents du fournisseur — effort petit
- Pourquoi : bon de livraison et CMR s'enregistrent tous deux « Document-du-fournisseur.pdf ».
- Quoi : `BL-2026-1203.pdf`, `CMR-SLF-2026-1203.pdf`.

### A6 · Hors produit : le libellé du motif dans la liste — effort petit
- Pourquoi : au banc, la réclamation envoyée s'affiche « delivery_issue » (le banc rend le code comme nom) ; l'écran a déjà
  les libellés.
- Quoi : `listeHors` cherche le libellé dans `D.motifs` quand le nom rendu est un code.

## Pas testé

- Prix du colis modifiable à la réception : aucune ligne modifiable dans la commande 501 du banc.
- Envoi révisé par le fournisseur (409) et « Réceptionner sans ces produits » : le banc rend les produits exclus sans refus
  préalable.
- Unité d'une ligne de livraison libre et prix géré par le réseau : pas de matière libre à prix conseillé au banc.
- « N de plus » dans Reçues : 4 à 5 commandes au banc, sous le pas de 50.
- Renvoyer les photos d'une réclamation hors produit : le banc prend toujours les photos.
- Scan en direct par la caméra : il faut le https ; la photo de l'étiquette est essayée.
- Écran de la fiche matière (Produits › fiche › Recette) : hors banc, part 5 ; la fiche est lue en GET en ligne.
- `?sondeRecette=` : jamais appelé, il lance `flatten` (B6).
- Valeur reçue en réel (B2) : les commandes réelles ne se lisent qu'avec le compte du magasin.

## Tests existants

- `php panel/bin/tests_achats.php` → 187 ok, 0 KO.
- `php panel/bin/tests_reclamation_refs.php` → tout passe (27).
- `php shared/bin/tests_noms_globaux.php` → 340 fichiers, 5430 fonctions, 1073 constantes globales, aucune en double.
- `php shared/bin/test_chargement.php` → tous les points d'entrée se chargent.
- `node --check` sur `achats.js` et `dashboard.js` → sans erreur ; `php -l` sur `achats.php`, `reclamations_magasin.php`,
  `matiere_fiche.php`, `achats_sim.php` → sans erreur.
- Aucun de ces tests ne couvre B1 à B16 : les écrans (B4, B5, B7, B8, B10, B11, B13, B15, B16), le prix par magasin (B1),
  la valeur reçue (B2), la garde sans magasin (B3).
