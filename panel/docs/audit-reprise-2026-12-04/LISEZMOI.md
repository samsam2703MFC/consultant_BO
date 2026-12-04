# Audit de reprise du panel TF Buddy — 04/12/2026

Sam : « Peppol ne fonctionne pas et la génération des factures n'est pas complète, il manque beaucoup de fonctions sur
les factures », puis « fais de même pour tout le panel, vérifie que les sous-formulaires et toutes les fonctions sont
bien repris ».

Chaque page du menu du panel TF Buddy (dépôt ThaiZu/tfb-panel, `views/page_components/navigation_items.twig`, 11 groupes,
une soixantaine de pages) a été relue élément par élément — onglets, filtres, fenêtres, sous-formulaires et leurs champs,
exports, boutons — avec l'appel exact à l'API de TF Buddy, puis comparée au code du dashboard. Lecture seule ; rien n'a
été changé. Le détail, une table par page avec fichier:ligne :

| Part | Fichier |
|---|---|
| Factures, notes de crédit, différés, Peppol | `factures-peppol.md` |
| A · Résumé du jour, commandes, tournées, tickets, corrections, contrôle, paramètres de vente, recherche, notifications | `A-ventes-commandes.md` |
| B · Particuliers, entreprises B2B, bureaux, offres, analyse B2B | `B-clients.md` |
| C · Produits, tarifs, périodes, production, pertes | `C-produits-production.md` |
| D · Matières, commandes fournisseurs, stock, inventaires, réclamations | `D-matieres-achats.md` |
| E · Équipe, planning, analyses, concurrents, rapports | `E-equipe-analyses.md` |
| F · Campagnes, webshop, appareils, frais, redevances, assistance, modèles, abonnement | `F-marketing-support-reglages.md` |

Repris tels quels, sans manque notable : paramètres de vente, tickets, historique des notifications, recherche, rappel
des tâches, campagnes, supports, appareils, imprimante d'étiquettes, réglages et paiements du webshop, redevances,
abonnement, demandes au réseau, consultants, retours physiques, prix et portions (le dashboard en fait plus : arrondi,
aperçu, maximum), création / désactivation d'une personne, planning (il écrit dans TF Buddy), objectifs, rapports.

## 1. Peppol — pourquoi il ne part pas du dashboard

Les données en ligne (lecture seule, tous les magasins, 2026) : environ 88 % des factures B2B sont envoyées par
Peppol chaque mois — par TF Buddy ou son panel ; 180 ne sont jamais parties (12 % chaque mois, pas une panne récente) ;
17 sont refusées par le réseau Peppol, dont **14 pour l'adresse de l'entreprise vide** (rue, ville, code postal :
`PEPPOL-EN16931-R008`), 1 ligne mal arrondie (R120), 1 destinataire hors Peppol, 1 PDF vide. Le dashboard montre ce
refus en JSON brut.

Au dashboard :

1. **Le compte du magasin connecté n'est pas reconnu pour signer** (vérifié). `achEmploye()` cherche l'employé dans
   `id_owner`, `id_employee`, `employee_id` du jeton (`panel/src/achats.php:469`) ; le jeton de TF Buddy le porte dans
   `sub` (le panel le recopie lui-même : `TFB-Panel/core/JwtService.php:13`). Le dashboard répond alors « connectez le
   compte TF Buddy du magasin » alors qu'il l'est. **Cela bloque toutes les écritures signées** : Peppol, établir une
   facture, payée, e-mail, note de crédit, relance ; commandes fournisseurs, inventaire, réception ; corrections de
   caisse ; prix ; production. Réglages lit déjà `sub` (`reglages_tfb.php:217`). Les tests posent un faux `id_owner`,
   les captures ont été faites au banc : rien ne l'a montré.
2. L'inscription Peppol du magasin (`GET`/`POST /shops/{s}/peppol-participants`) ne se voit ni ne se fait au dashboard.
3. L'identifiant Peppol de l'entreprise n'est ni montré ni contrôlé dans Factures ; « à compléter » d'un client ne
   regarde ni le code postal, ni le numéro, ni Peppol : une fiche paraît complète, la facture est refusée.
4. Une écriture refusée au jeton du magasin repart avec le compte du cockpit (consultant, admin) : un envoi peut partir
   au nom de l'admin. Pour Peppol, e-mail et relance : le magasin seul.
5. L'état après l'envoi : pas d'état « en cours » (un second clic peut renvoyer), un ancien refus reste « refusée », le
   refus est illisible. Délai de 60 s : un envoi lent est dit refusé alors qu'il a pu partir.
6. Propriétaire de plusieurs magasins : le jeton n'est valable que pour un magasin, le dashboard ne change pas de
   magasin (`POST /panel/auth/switch-shop`).

## 2. Erreurs : le dashboard fait mal ce qu'il croit faire

Vérifiées dans le code (✓) ou relevées par l'audit, à confirmer sur une réponse réelle (?).

| # | Où | L'erreur | Effet |
|---|---|---|---|
| E1 ✓ | `achats.php:469` | l'employé lu hors de `sub` | toutes les écritures signées refusées (§1) |
| E2 ✓ | `produits_tfb.php:325-338` | contrôles, portions, périodes, stock lus à la racine et non dans `products[0]` | le détail « En caisse » est vide, stock « jamais compté » ; le banc simule la même erreur |
| E3 ✓ | `preparation_tfb.php:448` | une ligne existante repart sans sa portion, sa remise à 0, son total recalculé | modifier une commande efface les remises |
| E4 | `reglages_tfb.php:146, 371` | le complément des modèles d'e-mail lu en texte puis réécrit | gras, couleurs, liens perdus à l'enregistrement |
| E5 | `achats.php:166-177` | les paliers des frais de port lus sous de mauvaises clés | frais de port toujours 0 € |
| E6 | `achats.php:374-388, 1105-1116` | l'inventaire scanner envoyé au format manuel ; un article non compté garde son stock (le panel : 0) | inventaire faux |
| E7 | `reclamations_magasin.php:227-313`, `dashboard.js:10870` | `\|\| L[0]` : la réclamation prend une autre livraison | réclamation sur la mauvaise commande, sans avertissement |
| E8 | `clients_panel.php:699-703` | les commandes d'une entreprise lues hors de `recent` | « dernières commandes » toujours vide |
| E9 | `clients.js:874-875`, `:1316` | `restricted` au lieu de `custom` ; `discount_percent` absent ; cartes de bienvenue sans corps | catalogue « Complet » à tort ; cartes refusées |
| E10 | `clients_panel.php:1068`, `livraison.php:325` | une seule fenêtre horaire par jour | « Modifier » une tournée efface la seconde |
| E11 | `livraison.php:340-345` | `cost_per_km` arrondi à 2 décimales, codes postaux à 4 chiffres seulement | coût et zones changés en enregistrant |
| E12 | `clients_panel.php:1162-1177` | « optimiser » coché, l'ordre optimisé jamais appliqué | km et coût montrés ≠ ordre enregistré |
| E13 | `caisse.php:197` | quantité rendue entière | produit au poids impossible à corriger |
| E14 | `barre_tfb.php:177` | « marquer lue » sans `id_notification` ni `date_read` | à confirmer |
| E15 | `produits_tfb.php:200` | type et signe d'un mouvement de stock (`movement_type`, `direction`) | une sortie peut s'afficher en entrée |
| E16 | production, modèle de la semaine | un jour vide part à `null` | refus 422 possible |
| E17 | `boutique_tfb.php`, `campagnes_tfb.php` | pas de `btqBonMagasin` | le jeton d'un autre magasin n'est pas refusé |
| E18 | `frais.php:30, 438` | lecture `/owner/costs`, écriture `/costs`, avec le compte du cockpit | à vérifier |
| E19 | `doc_magasin.php:103` | lit `peppol_id`, inconnu du panel | identifiant Peppol absent du PDF |
| E20 | `shared/src/acces.php:42` | `/formation/ref/fiches` hors d'`ACCES_FRANCHISE` | aucune fiche technique pour le franchisé |

## 3. Fonctions manquantes ou partielles — bloquantes

| Domaine | Ce qui manque | Appel TF Buddy |
|---|---|---|
| Factures | corriger le destinataire d'une facture (nom, adresse, TVA, avec VIES) | `PATCH /invoices/{id}` `{consignee_*}`, `…/b2b/clients/vies-fetch` |
| Factures | la référence de la facture, le bon de commande d'un ticket (Peppol l'exige) | `PATCH /invoices/{id}` `{reference_comment}`, `PATCH /transactions/{t}` `{order_ref}` |
| Factures | une note de crédit complète (prix, remise, produit ajouté ; aujourd'hui : baisser une quantité) | `POST /invoices/{id}/corrections` `{desired_lines[…]}` |
| Clients | changer après création le paiement différé, le délai, la remise d'une entreprise (et d'un particulier) | `PATCH /clients/{id}` `{can_deferral, payment_terms, personal_discount_percent}` |
| Caisse | corriger un produit vendu au poids | `POST /transactions/{id}/corrections`, quantité décimale |
| Commandes | garder les remises en modifiant (E3) | `PATCH /client-orders/{id}` |
| Livraison | deux fenêtres horaires un même jour (E10) | `delivery-hub/schedule-save` / `-delete` |
| Achats | les frais de port (E5), l'inventaire scanner (E6), la réclamation sur la bonne livraison (E7) | `delivery-terms`, `materials/stocktakings`, `orders?status=DELIVERED` |
| Frais | modifier un frais, « copier du mois précédent », supprimer un frais venu d'ailleurs | `PATCH`/`DELETE /shops/costs/{id}`, `POST /shops/{s}/costs/copy` |
| Équipe | réinitialiser le PIN d'une vendeuse | `PATCH /employees/{id}` `{pin}` |
| Production | (si le magasin tient le registre de production de TF Buddy) réceptions, rebut, clôture | `…/production/receipts`, `/waste`, `/closing` |

## 4. Gênantes (une ligne chacune ; détail dans les fichiers)

- **Factures** : toutes les entreprises aux impayés en une liste (relance groupée) ; toutes les factures d'un client,
  payées comprises ; remise par produit d'un ticket différé ; le PDF à l'établissement ; ZIP des factures cochées.
- **Ventes** : arrêts d'une tournée (réordonner, insérer, retirer d'une seule) ; affecter une commande à un site
  choisi ; les commandes d'un bureau (fiche de production par bureau) ; filtres « non payées » / « inconnues » en
  Préparation ; produits à 0 € dans l'éditeur ; raison obligatoire d'une fermeture ; alertes licence et redevances
  partout ; raisons des coûts incomplets et répartition emporter / sur place / livraison du résumé du jour.
- **Clients** : offres — remise par ligne, heure de l'événement ; bureaux — modifier, catalogue, offres du bureau,
  réglages, contacts, départements, personnel, bons, sites, supprimer ; supprimer une entreprise ; limite du crédit.
- **Produits** : date des tarifs ; liste des prix B2B, IT, PL, sans date, plusieurs catégories ; PDF des allergènes et
  fiche technique ; mouvements de stock (pages, filtres, CSV complet) ; comptage décimal ; PDF groupé des périodes ;
  filtres du modèle de la semaine ; paramètres, ressources, plan de production de TF Buddy.
- **Achats** : commandes complémentaires ; exécution du fournisseur et ses documents (CMR) ; prix d'un pack à la
  réception et son résultat ; livraison libre complète et fournisseur OPEN ; filtre par matière des reçues (coupées à
  120) ; modifier le dernier inventaire ; minimum de commande bloquant ; détail et pièces des réclamations ; lots de
  changement de prix ; contacts fournisseur ; demandes d'achat globales et par stock minimum.
- **Équipe et analyses** : corriger un téléphone (et l'alerte des personnes sans téléphone) ; modifier ou supprimer une
  note ; corriger ou supprimer un relevé concurrent, un concurrent ; la liste d'équipe complète (rôle, taux, note, PIN
  manquant).
- **Marketing, support** : base de connaissance ; frais des mois futurs et date d'un frais ; pièces .doc, .xls, .zip
  dans l'Assistance.

## 5. Confort

Une soixantaine de points (filtres, tris, colonnes, langues PL / IT, cartes, graphiques, comparaisons de TF Buddy) :
la fin de chaque fichier. Au téléphone, la PWA de TF Buddy ouvre plus de pages que le dashboard (Produits, Boutique,
Réglages, Redevances, Base de connaissance).

## 6. Défauts du panel TF Buddy lui-même, vus en passant

`can_deferal` (faute de frappe : le différé d'une entreprise n'est jamais enregistré par le panel), une route d'offre
inexistante, `/materials/requisitions/history` vers une méthode absente, `assignPack` qui ne s'exécute jamais, le
clonage des observations vers une route absente, `AvailabilityPeriodRepository::getById` sur une variable non définie,
erreurs Peppol rendues en HTTP 200.

## 7. L'ordre proposé

Un lot, une maquette avant / après, une validation, puis le code (comme pour les modules 1 à 14).

1. **Lot 0 — les erreurs** (§2), sans nouvel écran : E1 d'abord (débloque Peppol et toutes les écritures), puis E2 à
   E20 ; les doublures de test avec les vrais champs du jeton (`sub`, `id_shop`, `panel_session_id`).
2. **Lot 1 — Factures et Peppol** : inscription Peppol du magasin, identifiant et adresse de l'entreprise contrôlés
   avant l'envoi (lien vers la fiche), refus lisible (« l'adresse de l'entreprise est vide »), état « en cours »,
   magasin seul ; corriger le destinataire, la référence, la note de crédit complète, les impayés de toutes les
   entreprises.
3. **Lot 2 — les autres bloquantes** (§3) : clients (différé, délai, remise), caisse au poids, frais, PIN.
4. **Lot 3 — les gênantes**, domaine par domaine (§4).
5. **Lot 4 — le confort**, à la demande.

## 8. Fait le 04/12/2026 (lots 0 à 3)

Sam : « do it all », puis « 0 - 1 - 2 - 3 ». E1 mis en ligne d'abord (PR samsam2703MFC/consultant_BO#487). Le reste en sept
domaines, chacun avec ses tests et ses captures avant / après au banc, dans `panel/docs/maquettes/reprise-<domaine>/` :
`reprise-factures`, `reprise-ventes`, `reprise-clients`, `reprise-produits`, `reprise-achats`, `reprise-equipe`,
`reprise-reglages` (le `LISEZMOI.md` de chacun dit ce qui est fait, par point de l'audit, et ce qui ne l'est pas).
Résumé dans `panel/CLAUDE.md` (« La reprise complète du panel TF Buddy »).

Pas fait, volontairement : le plan de production de TF Buddy (second moteur), Produits au téléphone (décision à prendre),
le changement de magasin d'un propriétaire de plusieurs magasins (`switch-shop`), `Accept-Language`, le ZIP des factures,
la réconciliation Stripe des redevances (une adresse de retour vers le dashboard est à décider), les pièces PDF/DOC d'une
réclamation produit (flux photo partagé avec le téléphone), et le confort (lot 4). À confirmer par Sam : une réclamation
dont rien n'a été livré sur la ligne est plafonnée à la quantité commandée (tfb-panel : au livré).

## 9. Fait le 04/12/2026 (lot 4, le confort)

Sam : « let's go ». Les sept domaines, chacun avec ses captures `lot4-avant-*` / `lot4-apres-*` et une section « Lot 4 »
dans le `LISEZMOI.md` de son dossier `docs/maquettes/reprise-*/` (ce qui est fait, ce qui est écarté et pourquoi) ; le
résumé, domaine par domaine, est dans `panel/CLAUDE.md` (« La reprise complète du panel TF Buddy », « Lot 4 »). Le ZIP des
factures et `Accept-Language` (sur ce seul appel) sont faits ; l'erreur 5 aussi (la recette d'un produit lue par l'API,
la copie SQL retirée).

Écarté pour ne pas alourdir ou ne pas doubler, entre autres : la pagination de la liste B2B, la plage de dates de la
Préparation (Commandes › Liste), la carte des tournées (clé Google de TF Buddy ou tuiles externes), la demande d'achat tous
fournisseurs (Nouvelle commande), le prix d'un emballage (absent de l'API), la proforma (adresse de TF Buddy valable une
minute), « À surveiller » (retiré le 23/11), la position face aux objectifs dans Efficacité (onglet Objectifs), les listes
de recettes (Tarifs).

**Le téléphone** : maquette `docs/maquettes/telephone-pwa/`, variantes A (lecture) et B (comme la PWA) ; A choisie. Deux corrections au §5 : Produits ne s'ouvre pas du tout au téléphone (il retombe sur
Exploitation, comme Campagnes, Appareils, Étiquettes, Boutique, Redevances et Abonnement), et la Base de connaissance
existe (`?as=savoir`), mais n'y est atteinte que par « Demande au bureau ».

Décidé le 04/12/2026 (maquettes `docs/maquettes/trois-decisions/`, Sam : « fait comme tu recommandes ») : **le téléphone
en variante A** (lecture, sauf « Payer par carte ») ; **une réclamation sur une ligne pas livrée reste plafonnée au
commandé** (un produit manquant se réclame en entier ; écart voulu avec tfb-panel, qui borne au livré) ; **pas de date
libre** dans Nouvelle commande (les jours de livraison du fournisseur, comme le panel).
