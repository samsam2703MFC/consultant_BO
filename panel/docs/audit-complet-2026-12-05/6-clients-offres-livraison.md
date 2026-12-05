# Audit complet · part 6 · Clients, Offres, Livraison (05/12/2026)

Chaque écran a été joué dans Chromium (Playwright, 1440×940 et 390×844, fr-BE), par le site assemblé (port 8660), devant le banc : port 8560 avec ses doublures, port 8561 avec la base de test `cockpit_test_p6` (MariaDB locale, données fictives semées), port 8402 pour le Spécialiste vente (base de test, boîte IMAP Dovecot et puits SMTP locaux). Toute requête non-GET hors banc était refusée (403) avant l'ouverture des pages : aucune n'est partie. Le code et les tests complètent. Le réel : 9 GET sur le cockpit en ligne (magasin 3), dont on n'a gardé que des nombres ; rien n'a été soumis au questionnaire en ligne.

Abréviations : `cj` = `p/public/dashboard/clients.js`, `lj` = `p/public/dashboard/livraison.js`, `oj` = `p/public/dashboard/offres.js`, `bj` = `p/public/bureau/bureau.js`, `cp` = `p/src/clients_panel.php`, `oc` = `p/src/offres_client.php`, `bd` = `p/src/bureaux_dev.php`, `cn` = `p/src/clients_nettoyage.php`.

## Le compte

| Fonctions essayées | ok | bug | design | amélioration | pas testé |
|---|---|---|---|---|---|
| 282 | 247 | 12 | 4 | 4 | 15 |

Bugs : 0 bloquant, 4 majeurs (B1 à B4), 8 mineurs (B5 à B12), chacun cité sur une ligne. Design : 8 écarts (D1 à D8), dont 4 cités sur 4 lignes (D1, D2, D7, D8) ; D3 à D6 sont relevés dans le code et les feuilles de style, hors tableaux. Améliorations : 8 propositions (A1 à A8), dont 3 citées sur 4 lignes (A2, A3 deux fois, A6).

## 1. Clients › Particuliers

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Résumé | ouverture | 120 particuliers, 22 avec remise, compte en ligne 25 % (30 sur 120), 12 noms incomplets | ok | vu au banc |
| À corriger : « 40 fiches à mettre en forme » | clic | ouvre Nettoyer la base | ok | vu au banc |
| À corriger : « 12 noms incomplets » | clic | filtre la liste (12) | ok | vu au banc |
| Recherche par nom | « dup » | 6 lignes | ok | vu au banc |
| Recherche par téléphone | « 0471 » | 5 lignes | ok | vu au banc |
| Recherche sans résultat | « zzzzqq » | état vide | ok | vu au banc |
| Recherche tapée au clavier | « dupo », lettre à lettre | les 4 lettres restent, le focus aussi | ok | vu au banc |
| Filtre « Une remise » | clic | 22 | ok | vu au banc |
| Filtre « Nom incomplet » | clic | 12 | ok | vu au banc |
| Filtre « En ligne » | clic | 30 | ok | vu au banc |
| Filtre « Pas de compte » | clic | 90 | ok | vu au banc |
| Pied de liste, « relire » | 120 fiches | « 120 trouvés, les 50 premiers » ; relecture | ok | vu au banc |
| Téléphone masqué dans la liste | lecture | « +32 4•• •• •• 01 » | ok | vu au banc |
| Bouton « Offre » d'une ligne | clic | page Offres, client pré-rempli | ok | vu au banc |
| Fiche : coordonnées, compte en ligne | client 1001 | lues | ok | vu au banc ([capture](captures/6-particulier-fiche.png)) |
| Fiche : fidélité (profil, rythme, 4 chiffres) | client 1001 (fidélité fictive) | « Fidèle, 2 fois par semaine », 12,0 / 20 / 10,52 € / 5 % | ok | vu au banc |
| Fiche : frise des passages | clic sur un trait | le ticket du jour s'ouvre ; ‹ › passent au voisin ; × ferme | ok | vu au banc |
| Fiche : frise au clavier | Entrée, Espace | même geste | ok | code `cj:2063` |
| Fiche : radar | Récurrence ↔ Type d'achat | bascule | ok | vu au banc |
| Fiche : « Son historique » | clic | ouvert | ok | vu au banc |
| Ajouter un client : vide | Enregistrer | « le nom et le téléphone sont obligatoires » | ok | vu au banc |
| Ajouter un client : e-mail faux | Enregistrer | refusé avec message | ok | vu au banc |
| Ajouter un client : création | nom, téléphone | `POST` envoyé, message de réussite | ok | vu au banc |
| Fiche du client créé | ouverture | « pas un client de ce magasin » : le banc ne garde pas le client 1999 | pas testé | vu au banc |
| Modifier : remise 150 | Enregistrer | « un pourcentage de 0 à 100 » | ok | vu au banc |
| Modifier : remise 7,5 % | Enregistrer | `PATCH /clients/{id}` avec le compte du magasin | ok | vu au banc |
| Modifier sans changement | Enregistrer | la fenêtre se ferme, rien n'est écrit | ok | vu au banc |
| Modifier : délai de paiement | — | refusé (décision 07 du 04/12) | ok | code `cp:1219-1227` |
| Passer en entreprise : vide | Enregistrer | « la société et son numéro de TVA sont attendus » | ok | vu au banc |
| Passer en entreprise : Vérifier la TVA | BE0412338901 | « Trouvée (vies) », champs remplis | ok | vu au banc |
| Passer en entreprise : Peppol mal formé | `9925:BE123` | refusé avec message | ok | vu au banc |
| Passer en entreprise : remise 120, délai 30, différé | Enregistrer | `PATCH /clients/1003` avec `personal_discount_percent: 100`, `payment_terms: 30`, consultant d'abord | bug (B1) | vu au banc, code `cp:1282-1285` |
| Supprimer : fiche créée par un autre magasin | client 1007 | pas de bouton Supprimer | ok | vu au banc |
| Supprimer | client 1002 | confirmation, `DELETE`, fiche retirée | ok | vu au banc |
| Échap | fenêtre ouverte | ferme la fenêtre | ok | vu au banc |
| Téléphone 390 px : liste et fiche | ouverture | pas de débordement | ok | vu au banc |
| Chiffres en réel | GET `/dashboard/clients/particuliers?shop=3` | 1 174 particuliers, 50 par page | ok | vu en réel |

## 2. Clients › Nettoyer la base

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Aperçu | ouverture | 40 fiches proposées, avant / après | ok | vu au banc ([capture](captures/6-nettoyer-la-base.png)) |
| Tout cocher, tout décocher | clics | compte suivi | ok | vu au banc |
| Décocher une fiche | clic | exclue de l'envoi | ok | vu au banc |
| Appliquer | 40 fiches | envoi par lots de 25 (25 puis 15) | ok | vu au banc |
| Appliquer avec la base de test | 3 fiches | « Dernier nettoyage… 3 fiches » | ok | vu au banc (8561) |
| Annuler le dernier nettoyage | base de test | 3 sur 3 remises, lignes « annule » en base | ok | vu au banc (8561) |
| Annuler sans base | doublure | « Nettoyage annulé : 0 fiche remise comme avant » | amélioration (A3) | vu au banc, code `cn:206-211` |
| Annulation impossible à noter | INSERT en échec | se tait | amélioration (A3) | code `cn:193-198` |
| Échap | aperçu ouvert | ferme | ok | vu au banc |

## 3. Clients › Entreprises B2B

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Résumé | ouverture | 9 entreprises au banc, « 1 à compléter » | ok | vu au banc |
| Texte « lues avec le compte du magasin » | sans jeton, liste lue par le consultant | le texte ne change pas | bug (B5) | vu au banc, vu en réel, code `cj:543` |
| À corriger : 4 boutons | clic | chacun ouvre sa fiche | ok | vu au banc |
| Tri des 6 colonnes | deux sens chacune | ordre juste | ok | vu au banc |
| Réinitialiser | clic | filtres et tri remis | ok | vu au banc |
| Recherche société, téléphone, TVA, e-mail | « 071 », « BE0 », « compta@hainaut » | 9 et 1 lignes selon le cas | ok | vu au banc |
| Recherche tapée au clavier | « hain », lettre à lettre | les 4 lettres restent | ok | vu au banc |
| Filtre score | A, B, C, D | 3, 4, 2, 1 | ok | vu au banc |
| Filtre CA 12 mois | menu | tranches | ok | vu au banc |
| Filtre Commandes | segments | tranches | ok | vu au banc |
| « n'afficher que les incomplètes » | clic | 2 | ok | vu au banc |
| Fiche : chiffres, crédit, Peppol « vérifié », classement, bureaux | entreprise 800 | lus | ok | vu au banc |
| Fiche : commandes, détail | clic | le détail s'ouvre | ok | vu au banc |
| Fiche : impayés | entreprise 805 | lien vers Factures (`fa=emises`) | ok | vu au banc |
| Données de base : remise 150 | Enregistrer | refusée | ok | vu au banc |
| Données de base : Peppol `0208` mal formé | Enregistrer | refusé avec message | ok | vu au banc |
| VIES sans TVA | clic | message | ok | vu au banc |
| Reprendre de VIES | clic | « Repris de VIES » | ok | vu au banc |
| Écriture de la ville | Enregistrer | `PATCH /clients/800` | ok | vu au banc |
| Écriture de la remise (correctif 5 du 04/12) | Enregistrer | `PATCH /panel/shops/3/b2b/clients/800`, compte du magasin | ok | vu au banc |
| Délai de paiement | lecture | affiché, non modifiable (décision 07) | ok | vu au banc |
| Sans compte du magasin : remise ou différé | Enregistrer | refus clair (« connectez-le ») ; la ville passe | ok | vu au banc |
| Profil : crédit sans limite | Enregistrer | refusé | ok | vu au banc |
| Classement | Enregistrer | `POST …/attributes {id_b2b_client_type…}` | ok | vu au banc |
| Ajouter une entreprise : TVA vide ou fausse | Enregistrer | refusée | ok | vu au banc |
| Ajouter une entreprise : Vérifier | clic | VIES lu | ok | vu au banc |
| Supprimer | entreprise 809 | la confirmation parle de ses bureaux | ok | vu au banc |
| Relecture après une écriture (profil, remise) | — | le banc ne garde pas l'écriture | pas testé | vu au banc |
| Ordinateur 1440 px | tableau | 1 029 px dans une carte de 1 030 | ok | vu au banc |
| Téléphone 390 px | ouverture | un bouton « À corriger » dépasse la carte ; « 1-5 » coupé en deux lignes | design (D7) | vu au banc ([capture](captures/6-entreprises-telephone.png)) |
| Chiffres en réel | GET `/dashboard/clients/entreprises?shop=3` | 163 entreprises, `source: panel`, `compte: consultant` | ok | vu en réel |

## 4. Clients › Analyse B2B

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Résumé et chiffres | ouverture | lus | ok | vu au banc ([capture](captures/6-analyse-b2b.png)) |
| Mois ‹ › | clics | mois changé ; « suivant » désactivé sur le mois en cours | ok | vu au banc |
| Métriques Ventes, Tickets, Clients, Part | segments | courbe changée | ok | vu au banc |
| Années 2024 à 2026, tendance | lecture | tracées | ok | vu au banc |
| Part en anneau, seuil 25 € | lecture | tracés | ok | vu au banc |
| Sans compte du magasin, TF Buddy muet (correctifs 2 et 3 du 04/12) | `banc-b2b-muet` | « TF Buddy ne répond pas pour le tableau de bord B2B : réessayez dans un moment », repli sur le relevé, sans attente longue | ok | vu au banc |
| Chiffres d'un autre mois | ‹ | le banc rend les mêmes chiffres quel que soit le mois | pas testé | vu au banc |
| Téléphone 390 px | ouverture | pas de débordement | ok | vu au banc |

## 5. Offres › liste, détail, PDF

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Onglets et compteurs | clics | En cours, Converties, Archivées, Newsletter | ok | vu au banc |
| Recherche | « buf », lettre à lettre | filtre, le focus reste | ok | vu au banc |
| Liste vide | recherche sans réponse | « Aucune offre ne répond… » | ok | vu au banc |
| À corriger | ouverture | offre 412, événement le 12/12 | ok | vu au banc |
| Détail : marge, aperçu A4 | offre 412 | lus | ok | vu au banc |
| État « en cours » | lecture | pastille de fond teinté | design (D1) | vu au banc ([capture](captures/6-offre-specialiste-vente.png)) |
| Carte « Marge de l'offre » | lecture | bande de couleur sur le bord gauche | design (D2) | vu au banc ([capture](captures/6-offre-specialiste-vente.png)) |
| PDF FR, NL, EN, IT, PL | liens | 200 `application/pdf` | ok | vu au banc |
| PDF dans une langue inconnue | `lang=de` | retombe en français | ok | vu au banc |
| PDF d'une offre inconnue | `id=999` | 502 « L'ERP refuse la lecture… (HTTP 404) » | bug (B9) | vu au banc |
| Envoyer par e-mail | clic | passe par la boîte du magasin (refus 409 tant qu'elle n'est pas reliée) | ok | vu au banc |
| Archiver, remettre en cours | clics | `PATCH {active}` | ok | vu au banc |
| Supprimer | panneau de confirmation | `DELETE` | ok | vu au banc |
| Onglet Newsletter | clic | monté (mode test) | ok | vu au banc |
| Téléphone 390 px : liste, détail, formulaire | ouverture | pas de débordement | ok | vu au banc |
| Chiffres en réel | GET `/exploitation/offres-client?shop=3` | 141 offres : 120 en cours, 21 converties | ok | vu en réel |

## 6. Offres › créer, modifier, remises, convertir

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Nouvelle offre sans nom | Enregistrer | « Donnez un nom à l'offre » | ok | vu au banc |
| Sans ligne | Enregistrer | « Chaque ligne demande un produit du catalogue, une quantité et un prix » | ok | vu au banc |
| Produit hors catalogue | Enregistrer | même message | ok | vu au banc |
| Quantité 0 | Enregistrer | même message | ok | vu au banc |
| Quantité 2,5 | Enregistrer | acceptée et envoyée | pas testé | vu au banc (TF Buddy prend-il une quantité décimale ?) |
| Heure sans jour | Enregistrer | refusée | ok | vu au banc |
| Remise 5 % (correctif 1 du 04/12) | 35 × 5,50 € | remise 9,80 €, ligne 182,70 € | ok | vu au banc |
| Remise en € par pièce | 10 × 0,40 € | 4,00 € | ok | vu au banc |
| Frais de livraison | 12,50 € | total 243,20 € | ok | vu au banc |
| Remise de ligne 150 % | Enregistrer | acceptée sans message ; la ligne tombe à 0 € | bug (B8) | vu au banc, code `oc:71-81` |
| Retrait (correctif 8 du 04/12) | création | `delivery_*` et coût à `null` | ok | vu au banc |
| Modifier une quantité | offre 412 | les lignes partent | ok | vu au banc |
| Modifier : passer en retrait | offre 412 | adresse `''`, frais `0` | ok | vu au banc |
| Modifier : retirer le client | « changer », Enregistrer | aucun `id_client` envoyé, l'écran dit « Offre enregistrée » | bug (B6) | vu au banc, code `oc:235-237` |
| Client d'une offre créée | relecture | le banc ne le garde pas (« sans client ») | pas testé | vu au banc |
| Convertir : sans date | clic | message | ok | vu au banc |
| Convertir : sans employé | clic | message | ok | vu au banc |
| Convertir : envoi | 20/12 10:00, employé 57 | `{retrait: "2026-12-20T10:00", employe: 57}` ; la doublure répond 200 à toute route | ok | vu au banc, code `oc:337-347` |
| Convertir : employé hors liste | liste des opérateurs absente | tout numéro passe | bug (B7) | code `oc:343-344` |

## 7. Offres › Spécialiste vente

Joué sur son banc (`p/docs/maquettes/offres-agent-commercial/`), base de test semée par `semer_agent.php`, boîte IMAP et SMTP locaux.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Bande sans boîte reliée | banc principal | « pas encore reliée », bouton « Relier la boîte » | ok | vu au banc |
| Suivi d'une offre, fil des échanges | offre 416 | lus | ok | vu au banc |
| Ouvrir l'e-mail reçu | clic | ouvert | ok | vu au banc |
| Modifier le message proposé | clic | éditable | ok | vu au banc |
| Envoyer et convertir | réponse du client | e-mail avec `In-Reply-To` | ok | vu au banc |
| À envoyer | offre 415 | e-mail et SMS prêts, Envoyer, Ne plus suivre | ok | vu au banc ([capture](captures/6-offre-specialiste-vente.png)) |
| À appeler | offre 411 | « 2 relances sans réponse » ; « Appelé » | ok | vu au banc |
| Réglages | trois modes, cinq moments | enregistrés ; mode 2 puis 1 | ok | vu au banc |
| Boîte fermée | IMAP coupé | message, rien ne casse | ok | vu au banc |
| Erreurs de page | 15 vérifications | aucune | ok | vu au banc |

## 8. Livraison › Tournées

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Jour ‹ › | clics | jour changé, compte des commandes relu | ok | vu au banc |
| Champ date | 10/12 | Matin fermée ce jour-là | ok | vu au banc |
| « aujourd'hui » | clic | date du jour | ok | vu au banc |
| Imprimer le plan | clic | fenêtre surgissante, tournées qui roulent | ok | vu au banc |
| Tiroir d'une tournée | tournée 1 | arrêts, horaires, zone | ok | vu au banc ([capture](captures/6-tournee-tiroir.png)) |
| Itinéraire, Recalculer | clic | distance, trajet, retour, coût | ok | vu au banc |
| Arrêt plus bas, plus haut | clics | `{tournee, avant, ordre}` | ok | vu au banc |
| Ajouter un site existant à une position | site 10, 2e | « ajouté…, 2e arrêt » | ok | vu au banc |
| Retirer un arrêt | confirmation | retiré | ok | vu au banc |
| Optimiser l'ordre, Appliquer | clics | 24,8 km au lieu de 28,0 ; appliqué | ok | vu au banc |
| Feuille de route | clic | fenêtre ; affectation périmée signalée | ok | vu au banc |
| Commandes d'un bureau | lien | aperçu de l'original TF Buddy | ok | vu au banc |
| Fermer l'aperçu avec Échap | Échap | ferme aussi le tiroir de la tournée | bug (B12) | vu au banc, code `p/public/dashboard/doc.js:44`, `lj:864` |
| Fermer l'aperçu avec × | clic | ferme l'aperçu seul | ok | vu au banc |
| Modifier : nom vide | Enregistrer | « Le nom de la tournée est attendu. » | ok | vu au banc |
| Modifier : créneau inversé | 12:30 – 12:00 | « Lundi : le début du créneau doit précéder sa fin. » | ok | vu au banc |
| Modifier : créneaux qui se chevauchent | 11:30–13:00 et 12:30–14:00 | refusé avec les heures | ok | vu au banc |
| Modifier : commandes max 0 | Enregistrer | « Un nombre entier, 1 ou plus… » | ok | vu au banc |
| Modifier : enregistrement | horaires, coût 5,50 | « Tournée … enregistrée dans TF Buddy. » | ok | vu au banc |
| Fenêtre et message de la page | erreur dans la fenêtre | le succès précédent reste affiché sous la fenêtre | amélioration (A6) | vu au banc |
| Fermeture sans raison (correctif du 04/12) | Enregistrer | « La raison de la fermeture est attendue. » | ok | vu au banc |
| Fermeture : ajout | entretien | « Fermeture du lun. 07/12/2026 enregistrée » | ok | vu au banc |
| Fermeture : retrait | fermeture 120, confirmation | retirée | ok | vu au banc |
| Livraison en réel | GET `/dashboard/livraison?shop=3`, sans jeton | refus clair : « Connectez le compte TF Buddy du magasin… » | ok | vu en réel |

## 9. Livraison › Nouvelle tournée (assistant)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Étape 1 : nom ou heure manquants | Suivant | refusé | ok | vu au banc |
| Étape 2 : jours et créneaux | ouverture | lundi à vendredi cochés ; « Recopier lundi » | ok | vu au banc |
| Étape 2 : créneaux vides | Suivant | partent vides ; le serveur les ignore | ok | vu au banc, code `cp:1584` |
| Étape 3 : fermetures de l'assistant | — | bouton non trouvé par le scénario | pas testé | — |
| Étape 3 : codes postaux proposés | « Fleu » | rien au banc | pas testé | vu au banc |
| Étape 3 : commandes max 0, coût au km « abc » | Suivant | refusés | ok | vu au banc |
| Étape 4 : ajouter un point | site choisi | aperçu de l'itinéraire, 14,2 km | ok | vu au banc ([capture](captures/6-nouvelle-tournee.png)) |
| Créer | clic | `POST /dashboard/clients/tournees` | ok | vu au banc |

## 10. Livraison › Sites

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Changer la tournée d'un site | site 10 → tournée 2 | message, écrit | ok | vu au banc |
| Fiche d'un site : temps d'accès | « dix » | le champ est numérique : les lettres n'entrent pas | ok | vu au banc |
| Fiche d'un site : enregistrer | nom, 6 min | écrit | ok | vu au banc |
| Nouveau site, étape 1 vide | Suivant | refusé | ok | vu au banc |
| Adresses proposées | « rue de Fleurus 12 » | liste proposée | ok | vu au banc |
| Étape 2 : tournée, bureau | clics | tournées actives, dont celle créée juste avant | ok | vu au banc |
| Étape 3 : récapitulatif, Créer | clic | créé, dernier arrêt | ok | vu au banc ([capture](captures/6-nouveau-site.png)) |
| Retirer un site | site 9, confirmation | retiré | ok | vu au banc |
| Téléphone 390 px | ouverture | pas de débordement | ok | vu au banc |

## 11. Livraison › Bureaux

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Changer le site d'un bureau | bureau 45 → site 10 | message, écrit | ok | vu au banc |
| Tiroir d'un bureau | bureau 40 | sections ; bureau précédent, suivant | ok | vu au banc |
| Modifier : TVA vide, e-mail faux (correctif 6 du 04/12) | Enregistrer | refusés | ok | vu au banc |
| Modifier : enregistrement | Enregistrer | `PATCH /40/editor`, contact n° 21 | ok | vu au banc |
| Contacts : e-mail obligatoire (correctif 7) | — | `requis: true` | ok | code `cj:974` |
| Réglages : remise webshop 150 | Enregistrer | « hors limites » (serveur) | ok | vu au banc |
| Catalogue en mode Choisi, vide | Enregistrer | refusé | ok | vu au banc |
| Offre du bureau sans nom | Enregistrer | refusée | ok | vu au banc |
| Site sans adresse | Enregistrer | refusé | ok | vu au banc |
| Livraison du bureau | Enregistrer | `PUT` | ok | vu au banc |
| Inviter : e-mail faux, puis juste | clic | refusé, puis envoyé | ok | vu au banc |
| Affiche, brochure | Télécharger | fichiers reçus | ok | vu au banc |
| Cartes | Créer | validation des lignes | ok | vu au banc |
| Supprimer le bureau | clic | fenêtre de confirmation | ok | vu au banc |
| Ajouter un bureau : 7 étapes | Suivant vide à chaque étape | chaque étape refuse ce qui manque | ok | vu au banc ([capture](captures/6-ajouter-un-bureau.png)) |
| Ajouter un bureau : liste CSV | une ligne illisible | signalée | ok | vu au banc |
| Ajouter un bureau : résumé et invitations (correctif 9) | étape 7 | `send_summary` et `send_membership` décochés | ok | vu au banc |
| Ajouter un bureau : Créer | clic | `POST /onboard` | ok | vu au banc |
| Tiroir après la création | — | montre le bureau 40 (le banc rend toujours ce numéro) | pas testé | vu au banc |
| Téléphone 390 px | ouverture | pas de débordement de page | ok | vu au banc |

## 12. Livraison › Bureaux › Bureaux en développement

Joué sur le banc avec la base de test (8561) : quatre demandes fictives venues du questionnaire.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Lien du formulaire | ouverture | `…/bureau/?m=3`, QR | ok | vu au banc |
| Copier le lien | clic | « Lien copié », presse-papier juste | ok | vu au banc |
| Télécharger le QR | clic | `qr-formulaire-bureau-magasin-3.png` | ok | vu au banc |
| Choisir le magasin du lien | magasin 5 | `…/bureau/?m=5`, « se règlent dans le dashboard de ce magasin » | ok | vu au banc |
| Ce que voient vos clients (tournées publiées) | ouverture | banc : « TF Buddy ne donne pas les tournées (HTTP 404) » ; réel : 0 tournée publiée | pas testé | vu au banc, vu en réel |
| Liste des demandes à valider | 2 demandes | lues, avec le bon | ok | vu au banc |
| Tiroir d'une demande | demande 2 | la personne, la société, la livraison, le bon, le formulaire de validation | ok | vu au banc ([capture](captures/6-dev-valider.png)) |
| Valider : nom, TVA, tournée saisis | « Bureau renommé », tournée 2 | partent `nom` d'origine, `route_id: ""` | bug (B2) | vu au banc, code `cj:1983-1985` |
| Valider : statut « en attente » | radio | part (`statut: pending`) | ok | vu au banc |
| Valider : réussite | clic | « Bureau créé depuis la demande. », tiroir du bureau, demande « Créé » | ok | vu au banc |
| Valider : corps envoyé | demande 2 | `request_key: bdv-2`, `send_summary: false`, sans collègue pas d'invitation | ok | vu au banc |
| Valider une demande déjà traitée | API | 409 « cette demande est déjà traitée » | ok | vu au banc |
| Refuser | confirmation | « Refusé » | ok | vu au banc |
| Refuser une demande déjà créée | API | 200, la demande passe « refuse », son bureau existe | bug (B10) | vu au banc, code `bd:936-943` |
| Refuser la demande d'un autre magasin | API, magasin 5 | 404 | ok | vu au banc |
| Valider sans réponse de TF Buddy | — | message « TF Buddy refuse le bureau » | bug (B11) | code `bd:913-916` |
| Voir, masquer les demandes traitées | lien | 4 demandes | ok | vu au banc |
| Échap | tiroir ouvert | ferme | ok | vu au banc |
| Réglages et bon : fermer le questionnaire | décocher, Enregistrer | « Formulaire fermé » ; le lien public répond « ce questionnaire n'est plus ouvert » | ok | vu au banc |
| Réglages : titre, bon de bienvenue | « Votre lunch au bureau », promotion 321 | repris par le formulaire public ; la réponse suivante reçoit son code | ok | vu au banc |
| Réglages : changer le lien privé | case, Enregistrer | nouveau jeton ; l'ancien lien répond 404 | ok | vu au banc |
| Chiffres en réel | GET `/dashboard/bureaux-dev?shop=3` | 0 demande, questionnaire ouvert, 0 promotion à bon | ok | vu en réel |

## 13. Livraison › Bureaux › Demandes hors zone

Joué sur le banc sans base (8560) : copies fictives 501 à 504, originaux de `boutique_sim.php`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Liste : originaux et copies réunis | ouverture | 5 ouvertes sur 7 ; page d'origine, distance, notification | ok | vu au banc ([capture](captures/6-hors-zone.png)) |
| Filtres Ouvertes, Nouvelle, En analyse, Contacté, Clôturée, Toutes | clics | 5, 3, 1, 1, 1, 7 | ok | vu au banc |
| Recherche | « fleurus », lettre à lettre | 1 ligne, le focus reste | ok | vu au banc |
| Recherche sans résultat | « zzz » | « Aucune demande ne correspond. » | ok | vu au banc |
| Statut d'un original | Nouvelle → En analyse | « Statut enregistré : en analyse. » | ok | vu au banc |
| Renvoyer une copie pas reçue | copie 503 | banc : « TF Buddy n'a pas pris la demande (HTTP 404). » ; la réussite n'est pas jouable | pas testé | vu au banc |
| Effacer une copie sans original | confirmation | « Copie effacée du cockpit. », la ligne part | ok | vu au banc |
| Ouvrir le bureau d'une demande reprise | copie 504 | bureau n° 41 | ok | vu au banc |
| Créer le bureau | clic | assistant « Ajouter un bureau » pré-rempli (nom, segment, e-mail, code postal, ville) | ok | vu au banc |
| Abandonner l'assistant | Annuler | confirmation, fermé | ok | vu au banc |
| Sans compte du magasin | ouverture | copies seules, « le connecter » | ok | vu au banc |
| Sans compte du magasin : « Créer le bureau » | lecture | reste actif | amélioration (A2) | vu au banc, code `cj:858` |
| Téléphone 390 px : filtres | mesure | le segment s'étend jusqu'à 534 px | design (D8) | vu au banc |
| Chiffres en réel | GET `/dashboard/bureaux-dev/hors-zone?shop=3`, sans jeton | 0 ligne, `tfbuddy: sans` | ok | vu en réel |

## 14. Questionnaire public `/bureau`

Joué au banc avec la base (8561), par `/bureau/?m=3`. Rien n'a été soumis en ligne.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Lien incomplet | sans paramètre, `?m=abc`, `?j=0123` | « Ce lien n'est pas complet… » | ok | vu au banc |
| Magasin inconnu | `?m=99` | « Questionnaire introuvable. » | ok | vu au banc |
| Étape Vous : vide | Continuer | « Il manque une information » ; 3 champs en rouge, focus sur le premier | ok | vu au banc |
| Téléphone trop court | « 0470 » | refusé | ok | vu au banc |
| Langue | Nederlands, Français | choisie | ok | vu au banc |
| Saisie gardée | rechargement | le prénom reste | ok | vu au banc |
| Entrée | dans un champ | passe à l'étape suivante | ok | vu au banc |
| Étape Votre compte : e-mail faux | Continuer | « Un e-mail valide, s'il vous plaît. » | ok | vu au banc |
| Étape Votre société : vide | Continuer | 5 champs en rouge | ok | vu au banc |
| TVA mal formée | « XX12 », Vérifier | « La forme : BE0123456789. » | ok | vu au banc |
| TVA valide | « BE 0412.338.901 » | VIES : nom et siège repris dans les champs vides | ok | vu au banc ([capture](captures/6-questionnaire-societe.png)) |
| E-mail de facturation faux | « compta@ » | refusé | ok | vu au banc |
| Secteur, qui paie | choix | gardés | ok | vu au banc |
| Étape Livraison : vide | Continuer | 5 champs en rouge | ok | vu au banc |
| Même adresse que la facturation | clic | rue, code postal, localité copiés | ok | vu au banc |
| Jours, créneau inversé | 12:00 – 11:30 | refusé | ok | vu au banc |
| Remise à la livraison | QR | choisie | ok | vu au banc |
| Étape Équipe : services | RH, Accueil | choisis | ok | vu au banc |
| Collègue : e-mail faux | Ajouter | « L'e-mail du collègue n'est pas valide. » | ok | vu au banc |
| Collègue : ajout à Entrée, Retirer | clavier, clic | ajouté, retiré | ok | vu au banc |
| Récapitulatif, liens « modifier », étapes cliquables | clics | navigation juste | ok | vu au banc |
| Envoyer sans accord | clic | « Cochez votre accord pour envoyer. » | ok | vu au banc |
| Envoyer | clic | « C'est envoyé », compte webshop créé, bureau rejoint ; saisie effacée de l'appareil | ok | vu au banc |
| Serveur : envoi incomplet | API | 422 avec la liste de ce qui manque | ok | vu au banc |
| Serveur : sans accord | API | 422 | ok | vu au banc |
| Serveur : piège à robots rempli | API | 200, rien gardé en base | ok | vu au banc |
| Logo | — | non joué | pas testé | — |
| Plafonds par heure et par jour | — | lus dans le code, non joués | pas testé | code `bd:395-398` |
| Téléphone 390 px | ouverture | pas de débordement | ok | vu au banc ([capture](captures/6-questionnaire-telephone.png)) |
| Questionnaire en ligne | GET `/bureau-questionnaire/m/3` | 200, « Du frais au bureau » | ok | vu en réel |

## 15. Livraison › Clients des bureaux

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Résumé, liste | ouverture | personnes, bureaux, « sans livraison au bureau » ; 50 lignes | ok | vu au banc ([capture](captures/6-clients-des-bureaux.png)) |
| Voir plus | clic | ligne de pied juste | ok | vu au banc |
| Recherche collée | « exemple » | 40 lignes | ok | vu au banc |
| Recherche tapée au clavier | « mar », lettre à lettre | il reste « m », le focus est perdu, erreur de page | bug (B3) | vu au banc, code `lj:834` |
| Recherche sans résultat | « zzzz » | « Personne ne correspond. » | ok | vu au banc |
| Filtre bureau | bureau 44 | 1 ligne | ok | vu au banc |
| Filtre département | — | aucun bureau du banc n'en a | pas testé | vu au banc |
| Filtre tournée | tournée 2 | 6 lignes | ok | vu au banc |
| Filtre « ce qui manque » | 6 choix | 42, 8, 2, 1, 45, 5, nombres dans le menu | ok | vu au banc |
| Fiche : enregistrer sans changement | clic | se ferme, rien n'est écrit | ok | vu au banc |
| Fiche : prénom vide | Enregistrer | « Le prénom est attendu. » | ok | vu au banc |
| Fiche : e-mail faux | Enregistrer | refus du serveur : « Cet e-mail ne semble pas valide. » | ok | vu au banc |
| Fiche : Vérifier la TVA après l'avoir tapée | clic | le premier clic ne fait rien ; le second : « TVA valide… les champs vides de la société sont remplis » | bug (B4) | vu au banc, code `lj:856` |
| Fiche : ajouter à un bureau | bureau 44 | `membership add` | ok | vu au banc |
| Fiche : retirer d'un bureau | confirmation | `membership remove` | ok | vu au banc |
| Fiche : livrée au bureau, site | case | site proposé | ok | vu au banc |
| Fiche : compte B2B sans TVA | — | refusé avant envoi | ok | code `lj:648` |
| Ajouter une personne : vide | Ajouter | « Choisissez le client. » | ok | vu au banc |
| Ajouter une personne : recherche | « a », « zzzz », « ex » | rien sous 2 lettres ; « aucun client ne correspond » ; 8 | ok | vu au banc |
| Ajouter une personne : sans bureau | Ajouter | « Choisissez le bureau. » | ok | vu au banc |
| Ajouter une personne : ajout | client, bureau 44 | « … ajouté·e au bureau dans TF Buddy. » | ok | vu au banc |
| Téléphone 390 px | ouverture | pas de débordement | ok | vu au banc |

## 16. SMS des formulaires (`p/src/sms_formulaires.php`)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Texte (160 caractères, sans e-mail ni numéro), destinataires, plafond, sans fournisseur | tests | 22 vérifications | ok | test |
| Envoi après une inscription ou une demande hors zone | banc | le module n'est pas chargé au banc : aucun SMS ne part | pas testé | code `banc.php` |
| Réglage Paramètres › Alertes SMS, SMS d'essai | — | écran hors de ce banc | pas testé | — |

## Bugs

### B1 · Passer en entreprise : les conditions partent par la route qui les rejette — majeur
- Où : `cp:1282-1285`
- Reproduire : Clients › Particuliers › fiche 1003 › Passer en entreprise ; société, TVA, remise 120, délai 30, différé ; Enregistrer.
- Constaté : un seul `PATCH /clients/1003` porte `can_deferral`, `payment_terms: 30` et `personal_discount_percent: 100` (120 ramené à 100 sans message), avec l'ordre des comptes du consultant d'abord (vu au banc, `banc-clients-ecrit.json`). Le commentaire de `cp:1219-1220` et le correctif 5 du 04/12 disent pourtant que cette route « rejette les champs commerciaux du magasin ». Selon TF Buddy, le passage échoue en entier ou les conditions saisies se perdent alors que l'écran dit que c'est fait.
- Attendu : le passage en entreprise par `PATCH /clients/{id}` (sans champ commercial), puis le différé et la remise par `PATCH /panel/shops/{s}/b2b/clients/{id}` avec le compte du magasin seul, comme la branche « modifier » ; pas de délai (décision 07) ; une remise au-delà de 100 refusée avec le message de « modifier ».
- Correction proposée : dans la branche `entreprise`, retirer les trois champs du corps, puis réutiliser le chemin `$panel` de la branche `modifier` (`tfaBonMagasin`, `tfaEcrireMagasin`) ; appeler `pclConditions` pour valider la remise.

### B2 · Valider une demande de bureau : le nom, la TVA et la tournée saisis ne partent pas — majeur
- Où : `cj:1983-1985`
- Reproduire : Livraison › Bureaux › Bureaux en développement › une demande ; changer le nom du bureau, choisir « Livré par : Matin · Jumet » ; Créer le bureau dans TF Buddy.
- Constaté : le corps envoyé est `{"nom":"Troisième Exemple","tva":"BE0999000111","route_id":""}` alors que l'écran montrait « Bureau renommé » et la tournée 2 (vu au banc, base de test). `rendre()` est appelé avant la lecture des champs : les champs sont refaits avec leurs valeurs d'origine, puis lus. Le statut passe, parce que le bouton radio est lu avant le rendu. Même perte pour une TVA tapée sur une demande sans société : le serveur répond alors « donnez son numéro de TVA » (`bd:901`).
- Attendu : le bureau est créé avec le nom, la TVA et la tournée saisis.
- Correction proposée : lire les trois valeurs avant `B.devBusy = true; rendre();` (`const nom = v2('#pcl-dv-nom'), tva = …, route = …`), puis les passer à `envoyer`.

### B3 · Clients des bureaux : la recherche ne garde que la première lettre — majeur
- Où : `lj:834`
- Reproduire : Livraison › Clients des bureaux ; cliquer dans la recherche, taper « mar ».
- Constaté : le champ garde « m », le focus est perdu, et la page note l'erreur « Failed to set the 'innerHTML' property… Perhaps it was moved in a 'blur' event handler? » (vu au banc, clavier réel de Playwright). Le gestionnaire refait la page à l'`input` et aussi au `change`, qui part pendant le rendu quand le champ disparaît ; le second rendu casse le premier, qui ne rend plus le focus. Les autres recherches de la part tiennent (Particuliers, Entreprises, hors zone, Offres) : `cj:2028` protège déjà la sienne.
- Attendu : on tape un nom en entier.
- Correction proposée : `if (t.id === 'lv-q') { if (ev.type === 'input') { st.q = t.value; st.lim = PAS; rendre(); } return; }`, comme `cj:2028`.

### B4 · Fiche d'une personne d'un bureau : le premier clic sur « Vérifier la TVA » est perdu — majeur
- Où : `lj:856`
- Reproduire : Livraison › Clients des bureaux › une personne ; taper une TVA ; cliquer « Vérifier la TVA (VIES) ».
- Constaté : rien ne se passe ; un second clic donne « TVA valide… » (vu au banc). Au clic, le champ perd le focus, son `change` remet `m.vies` à zéro et réécrit `#lv-vies`, ce qui remplace le lien sous la souris avant la fin du clic.
- Attendu : un clic vérifie.
- Correction proposée : ne réécrire `#lv-vies` qu'à l'`input` (`if (… && ev.type === 'input')`), ou garder le lien en place et ne changer que son texte.

### B5 · Entreprises B2B : « lues avec le compte du magasin » quand c'est le consultant — mineur
- Où : `cj:543`
- Reproduire : Clients › Entreprises B2B sans le compte du magasin.
- Constaté : l'API rend `source: panel, compte: consultant` (au banc ; en réel aussi, magasin 3, 163 entreprises) ; l'écran dit « lues avec le compte du magasin » dès que la source est `panel`.
- Attendu : le texte suit `d.compte`.
- Correction proposée : « lues avec le compte du consultant » quand `d.compte === 'consultant'`.

### B6 · Offre : retirer le client ne s'écrit pas — mineur
- Où : `oc:235-237`
- Reproduire : Offres › offre 412 › Modifier › client « changer » ; Enregistrer sans client.
- Constaté : aucun `id_client` ne part ; l'écran dit « Offre enregistrée » ; TF Buddy garde le client (vu au banc).
- Attendu : le client retiré, ou un refus clair si TF Buddy exige un client.
- Correction proposée : envoyer `id_client: null` quand le client est vidé et que l'offre en avait un, ou refuser avant l'envoi.

### B7 · Convertir : l'employé n'est pas contrôlé quand la liste manque — mineur
- Où : `oc:343-344`
- Reproduire : convertir une offre quand `invOperateurs` n'est pas chargé.
- Constaté : tout numéro d'employé passe à TF Buddy (code).
- Attendu : un employé du magasin seulement.
- Correction proposée : refuser la conversion (503, « la liste des employés ne se lit pas ») quand la liste manque.

### B8 · Remise d'une ligne d'offre au-delà de 100 % — mineur
- Où : `oc:71-81`
- Reproduire : Offres › Nouvelle offre ; ligne « Club », remise 150 % ; Enregistrer.
- Constaté : acceptée sans message ; la ligne tombe à 0 € (vu au banc).
- Attendu : « une remise de 0 à 100 % », comme dans Clients.
- Correction proposée : refuser une remise en % hors de 0 à 100, et une remise en € supérieure au prix unitaire, côté écran et côté serveur.

### B9 · PDF d'une offre inconnue : « l'ERP refuse » — mineur
- Où : `oc:200-216`
- Reproduire : `GET /exploitation/offres-client/pdf?shop=3&id=999&lang=fr`.
- Constaté : 502 « L'ERP refuse la lecture… (HTTP 404) » (vu au banc).
- Attendu : 404 « cette offre n'existe plus dans TF Buddy ».
- Correction proposée : traiter le 404 de TF Buddy à part.

### B10 · Refuser une demande déjà créée — mineur
- Où : `bd:936-943`
- Reproduire : `POST /dashboard/bureaux-dev/refuser {shop: 3, id: 2}` sur une demande « cree ».
- Constaté : 200 ; la demande passe « refuse » alors que son bureau n° 40 existe (vu au banc, base de test). L'écran ne montre « Refuser » que sur une demande ouverte : le cas vient d'un double clic ou d'un second onglet.
- Attendu : 409 « cette demande est déjà traitée », comme Valider.
- Correction proposée : `if ($r['statut'] !== 'a_valider') { http_response_code(409); … }`.

### B11 · Valider sans réponse de TF Buddy : « TF Buddy refuse le bureau » — mineur
- Où : `bd:913-916`
- Reproduire : TF Buddy sans réponse pendant `POST …/offices/onboard`.
- Constaté : `pclTf` rend `incertain` ; l'écran dit « TF Buddy refuse le bureau » (code). Le bureau a pu être créé ; `request_key: bdv-{id}` évite un doublon si l'on revalide.
- Attendu : « TF Buddy n'a pas répondu : relisez les bureaux avant de recommencer ».
- Correction proposée : tester `!empty($w['incertain'])` et répondre 504 avec `PCL_INCERTAIN`, comme `wr_clients_tournees` (`cp:1724`).

### B12 · Échap ferme l'aperçu et le tiroir de la tournée — mineur
- Où : `p/public/dashboard/doc.js:44`, `lj:864`
- Reproduire : Livraison › Tournées › tournée 1 › « commandes » d'un arrêt ; Échap.
- Constaté : l'aperçu et le tiroir se ferment ensemble (vu au banc).
- Attendu : Échap ferme l'aperçu seul.
- Correction proposée : dans `lj:864`, ne rien faire quand `.doc-modale` est ouvert.

## Design system

### D1 · Pastilles d'état des offres — règle de Sam (pas de badge), §7.9
- Où : `p/public/dashboard/offres.css:35-38` (`.of-etat`), `oj:363`.
- Constaté : « en cours », « convertie », « archivée » sur fond teinté, dans la liste et le détail ([capture](captures/6-offre-specialiste-vente.png)).
- Attendu : l'état par la couleur du texte, ou un point de 8 px.

### D2 · Bande de couleur sur le bord de la carte « Marge de l'offre » — règle de Sam
- Où : `p/public/dashboard/offres.css:137-140` (`border-left: 3px`, verte, ambre ou rouge).
- Constaté : la bande dit l'état de la marge ([capture](captures/6-offre-specialiste-vente.png)).
- Attendu : pas de bande ; l'état dans le texte de la ligne « marge brute à surveiller », avec un point de 8 px.

### D3 · Étiquettes en badges dans Clients et Bureaux — règle de Sam, §7.9
- Où : `cj:283` (« Pas de compte », « En ligne »), `cj:679-680` (statut d'un bureau), `cj:765` (« Créé », « Refusé », « À valider »), `cj:907` (« client TF Buddy n° … »), « nom incomplet » dans la liste.
- Constaté : fonds teintés `chip` et `tag-warn` ([capture](captures/6-particulier-fiche.png)).
- Attendu : couleur du texte ou point de 8 px.

### D4 · Graisses 500 et 600 — §4
- Où : `p/public/dashboard/clients.css:454`, `:463`, `:466` (500) et `:485` (600).
- Constaté : en-têtes des horaires de l'assistant de tournée, arrêts, aperçu.
- Attendu : 400 ou 700.

### D5 · `<b>` pour faire ressortir — §4
- Où : `cj:478-479` (« remise … », « paiement différé » dans la fiche), `cj:815` (« Aucune tournée publiée. »), `lj:135`, `lj:404`, `lj:543`, `lj:574` (les résumés `.ml-res`).
- Attendu : le texte courant ; le poids ne marque pas une valeur.

### D6 · Pilules dans le questionnaire public — §3 (999 px pour les cercles et la barre fine seulement)
- Où : `p/public/bureau/bureau.css:56` (`.puces button`, services de l'équipe).
- Attendu : rayon de 6 à 10 px, comme les autres choix du formulaire.

### D7 · Entreprises B2B au téléphone — §12
- Où : résumé et filtres de l'onglet (`cj:530-560`).
- Constaté : à 390 px, un bouton « À corriger » de 413 px sort de la carte ; les segments « Commandes » se coupent (« 1- / 5 ») ([capture](captures/6-entreprises-telephone.png)).
- Attendu : le bouton passe à la ligne (`white-space: normal`, `max-width: 100%`) ; les segments défilent ou se resserrent.

### D8 · Filtres des demandes hors zone au téléphone — §12
- Où : `cj:854` (`.pcl-hz-filtres .seg`).
- Constaté : à 390 px, le segment s'étend jusqu'à 534 px ; « Contacté », « Clôturée », « Toutes » sortent de l'écran (vu au banc, mesure).
- Attendu : un menu sous 600 px, ou un segment qui défile.

## Améliorations

### A1 · Valider une demande de bureau avec le compte du magasin seul — effort petit
- Pourquoi : `bd:912` écrit par `pclTf` (magasin, puis consultant, puis admin). La règle du 04/12 veut le compte du magasin seul pour les nouvelles écritures. TF Buddy refuse déjà les deux autres comptes sur `/panel/…`.
- Quoi : `tfaBonMagasin` avant l'envoi, puis `tfaEcrireMagasin`, comme `wr_clients_tournees`.

### A2 · « Créer le bureau » sans le compte du magasin — effort petit
- Pourquoi : le commentaire de `cj:857` dit « grisé sans lui », mais le test est `B.d && B.d.ok` (la liste des bureaux se lit) ; sans le compte du magasin, le bouton reste actif au banc.
- Quoi : tester `tfbEtat().connecte`, comme `cj:910`.

### A3 · Nettoyer la base : annulation sans trace — effort petit
- Pourquoi : un INSERT d'annulation en échec se tait (`cn:193-198`) ; sans ligne, l'annulation dit « 0 fiche remise comme avant » (`cn:206-211`).
- Quoi : dire « ce nettoyage ne peut pas être annulé » quand rien n'a été noté.

### A4 · Questionnaire public : l'état des choix pour les lecteurs d'écran — effort petit
- Pourquoi : langue, qui paie, jours, services et remise se disent par la classe seule (`aria-pressed` absent).
- Quoi : `aria-pressed="true|false"` sur ces boutons (`bj:47-165`).

### A5 · Tournées publiées en réel : aucune pour Gosselies — effort petit
- Pourquoi : `GET /dashboard/bureaux-dev/tournees?shop=3` rend 0 tournée (vu en réel). Un bureau de la région ne peut donc que laisser une demande hors zone.
- Quoi : le dire à Sam ; publier les tournées du magasin dans TF Buddy.

### A6 · Livraison : le message de la page sous une fenêtre — effort petit
- Pourquoi : après une écriture, son message reste en haut de page ; une fenêtre ouverte ensuite montre son erreur, et les deux se voient (vu au banc).
- Quoi : effacer `st.msg` à l'ouverture d'une fenêtre.

### A7 · Banc : une route inconnue répond 200 — effort petit
- Pourquoi : la doublure `ErpApi::ecrire` rend 200 `{id:5}` pour toute route (`banc.php:218`). La conversion d'une offre « réussit » donc au banc sans preuve.
- Quoi : 404 pour une route que le banc ne connaît pas.

### A8 · Banc : garder les écritures des clients et des offres — effort moyen
- Pourquoi : un client créé, un profil, une remise, le client d'une offre ne se relisent pas ; `offres_sim` ne garde que la dernière écriture.
- Quoi : garder l'état comme `livraison_sim` et `hors-zone`.

## Pas testé

- **Les conditions acceptées par TF Buddy** (B1, Entreprises) : il faudrait une écriture réelle, qui est interdite.
- **Relectures que le banc ne permet pas** :
  - client créé ;
  - profil et remise d'une entreprise ;
  - client d'une offre créée ;
  - bureau créé par « Ajouter un bureau » ;
  - chiffres de l'Analyse B2B selon le mois.
- **La conversion d'une offre dans TF Buddy** : la doublure répond 200 à toute route.
- **Une quantité décimale dans une offre** (2,5) : TF Buddy la prend-il ? À vérifier.
- **Tournées publiées et « Renvoyer » une demande hors zone réussi** : le banc n'a pas ces routes (404). En réel, 0 tournée publiée.
- **Nouvelle tournée** :
  - les codes postaux proposés (rien au banc) ;
  - les fermetures de l'assistant (bouton non atteint).
- **Clients des bureaux : filtre département** : aucun bureau du banc n'a de département.
- **Questionnaire** :
  - le logo ;
  - les plafonds par heure et par jour (code lu seulement).
- **SMS des formulaires** :
  - l'envoi : le module n'est pas chargé au banc, et aucun SMS réel n'est permis ;
  - l'écran Paramètres › Alertes SMS.
- **L'écran avec les données réelles** : seules des lectures d'API (9 GET), sans le jeton du magasin, ont été faites en ligne.
- **Le code de `p/src/offres_agent.php` et `p/src/offres_newsletter.php`** : lu en surface. Ils sont couverts par le banc de l'agent (15 vérifications) et par les tests.

## Tests existants

| Commande | Résultat |
|---|---|
| `php shared/bin/tests_noms_globaux.php` | 340 fichiers, 5 430 fonctions, aucune en double |
| `php shared/bin/test_chargement.php` | tous les points d'entrée se chargent |
| `php panel/bin/tests_clients.php` | 133 ok, 0 KO |
| `php panel/bin/tests_clients_lot4.php` | 23 vérifications ok |
| `php panel/bin/tests_clients_reprise.php` | 82 vérifications ok |
| `php panel/bin/tests_offres_agent.php` (sans base) | 15 ok, 0 KO |
| même test, base de test `cockpit_test_p6` | 55 ok, 0 KO |
| même test, base et boîte locale (`BM_TEST_IMAP`, `BM_TEST_SMTP`) | 66 ok, 0 KO |
| `php panel/bin/tests_livraison.php` | 226 ok, 0 KO |
| `php panel/bin/tests_bureaux_dev.php` | 62 ok, 0 KO |
| `php panel/bin/tests_sms_formulaires.php` | 22 ok, 0 KO |

Aucun de ces tests ne couvre B2, B3 ou B4 : ce sont des gestes d'écran.
