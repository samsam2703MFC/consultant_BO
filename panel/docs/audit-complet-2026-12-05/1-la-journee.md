# Audit complet · part 1 · La journée (05/12/2026)

Essai, le 05/12/2026 entre 10 h et 11 h 40, de chaque bouton, champ, filtre, fenêtre et document des pages Opérationnel, Tâches, Commandes et Production. Le code PHP et JS de la part a été relu.
Outil : le site assemblé (127.0.0.1:8610), Playwright et Chromium, en 1440 × 940 et 390 × 844, deviceScaleFactor 1, fr-BE, Europe/Brussels.
Banc sur 127.0.0.1:8510 (`BANC_ACCES=panel`, remise à zéro par `/banc/<x>-raz`, compte du magasin PIN 4321, SMS 000000). Il sert les routes `/dashboard/{commandes,preparation,production,taches,caisse,livraison,personnel}`. Les écritures sont lues dans `banc-*-ecrit.json`.
Base de test MariaDB `cockpit_test_p1`, pour la note du jour : `wr_note_jour` appelée directement, puis les lignes effacées.
Réel : cockpit en ligne, magasin 3 (Gosselies), environ 900 GET sur une trentaine de chargements. Les autres méthodes sont bloquées dans le navigateur (403 « audit : lecture seule »), et TF Buddy n'est jamais appelé.
Les correctifs du 04/12 de la part tiennent : les lignes marquées « 04/12 ».

## Le compte

| Fonctions essayées | ok | bug | design | amélioration | pas testé |
|---|---|---|---|---|---|
| 216 | 172 | 8 | 12 | 11 | 12 |

Bugs : bloquants 0 · majeurs 2 · mineurs 5 (7 bugs sur 8 lignes : B5 se voit à deux endroits). 12 lignes design pour 7 écarts (D1 à D7), 11 lignes amélioration pour 9 améliorations (A1 à A9). Une ligne est à vérifier, hors colonnes : l'état « remise » d'une commande du webshop.

## 1. Opérationnel › La journée (`vue=ops`)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir la page, bureau | réel, magasin 3, 11:18 | se charge, 0 erreur console ; seule `/dashboard/barre/notifications` répond 403 (barre du haut, hors part) | ok | vu en réel |
| Ouvrir la page, téléphone | réel, 390 × 844 | se charge, 0 erreur | ok | vu en réel |
| Semaine › ‹ | clic | `date=2026-11-28`, le même jour une semaine plus tôt | ok | vu en réel |
| Semaine › › | après un recul | actif ; grisé sur la semaine en cours | ok | vu en réel |
| Semaine › un jour | clic sur L | `date=2026-11-23`, la page se relit | ok | vu en réel |
| Carte du jour (CA en direct, attendu, reste, projection) | lecture | 1 247 € · 40,7 % de 3 066 € · attendu à 11:18 1 625 € · projection 2 414 € | ok | vu en réel |
| À corriger › produits qui vont manquer | clic | La vitrine se déplie sur ces produits, la page y descend | ok | vu en réel ; code `p/public/dashboard/dashboard.js:3945-3954` |
| À corriger › références sous le minimum | clic | Achats › Stock, filtre sous le minimum (`vue=stock&ao=stock`) | ok | vu en réel |
| À corriger › écart sur les photos | clic | descend à la carte des photos | ok | vu en réel |
| Ta place dans le réseau (5 rangs) | lecture | rangs anonymes ; « 4e / 4 » dans des étiquettes pleines teintées | design (D7) | vu en réel |
| Objectif comptoir du jour (jauge, J-7) | lecture | 1 247 € · 41 % ; samedi dernier 1 130 € à 11:16 | ok | vu en réel |
| Objectif B2B › clic | clic, puis Escape | feuille « Ventes B2B » sur le 28/11 : sans ticket pro aujourd'hui, elle ouvre J-7 (choix du 06/11) ; Escape ferme | ok | vu en réel ; code `dashboard.js:3269-3271` |
| le détail des tickets › | clic | même feuille, Escape ferme | ok | vu en réel |
| Heure par heure › Comptoir et pro séparés / Combinés | clic | courbe redessinée | ok | vu en réel |
| Heure par heure › CA / Clients / Panier | clic | le choix passe `on`, la courbe change | ok | vu en réel |
| Le duel chiffre par chiffre | lecture | CA + 10,3 % sur samedi dernier à 11:16 ; référence 2 494 € (6 derniers samedis) | ok | vu en réel |
| Le même CA en trois valeurs | lecture | 1 247 € (jour, duel), 1 246 € (heure par heure), 1 242 € (P&L, réseau) ; 82 clients au P&L, 83 au duel | amélioration (A6) | vu en réel |
| P&L court de la journée | lecture à 11:18 | 1 242 € TTC, 1 168 € HT ; frais généraux 806 € de toute la journée retirés du CA de 11:18 : résultat − 511 € | amélioration (A4) | vu en réel |
| P&L › Invendus et poubelle | clic, Escape | fenêtre « Invendus et poubelle », Escape ferme | ok | vu en réel |
| P&L › Frais ▸ | clic | Trésorerie › Frais (`vue=tresorerie`) | ok | vu en réel |
| Résumé du jour (TF Buddy) | `GET /dashboard/caisse/resume-jour` | sur place, à emporter, livraison en tickets ; vendeurs (heures fictives du banc) | ok | vu au banc ; code `p/src/caisse.php:1009-1018` |
| Résumé du jour › Coût matière incomplet | code | dit en bordeaux (`--color-primary`) | design (D6) | code `dashboard.js:2705` |
| Ventes par catégorie › Liste / Treemap / Promotions / Portions | clic | chaque vue s'affiche, 0 erreur | ok | vu en réel |
| Produits sans coût › une ligne | clic, Escape | fiche du produit (ventes sur 12 semaines), Escape ferme | ok | vu en réel |
| La vitrine | clic sur le titre | se déplie, se replie | ok | vu en réel |
| La journée › L'équipe du jour | clic | se déplie dans la carte | ok | vu en réel ; code `dashboard.js:12206` |
| Barre du haut › Valeur du magasin | clic | s'ouvre | ok | vu en réel |
| Barre du haut › API | clic | fenêtre « Les appels à l'API » | ok | vu en réel |
| Barre du haut › Dossier de formation | clic | Se former (`vue=formation`) | ok | vu en réel |
| Barre du haut › Demande au bureau | — | ouvre l'assistant IA, hors de cette part | pas testé | — |
| Barre du haut › Relire | — | pas cliqué : relit d'un coup toutes les lectures en ligne | pas testé | — |

## 2. Tâches › Checklists du jour (`vue=taches`)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir, bureau | réel | 0 erreur | ok | vu en réel |
| Ouvrir, téléphone | réel, 390 × 844 | se charge ; débordement dû au bloc En retard (§3) | ok | vu en réel |
| Semaine (7 jours : %, faites, photos, note, NC) | lecture | lun. 92 % … sam. 63 % en cours ; dim. à venir | ok | vu en réel |
| ‹ semaine d'avant | clic | semaine du 23 au 29/11, `date=2026-11-28` | ok | vu en réel |
| semaine d'après › | semaine en cours | grisé | ok | vu en réel |
| Un jour de la semaine | clic sur le 25/11 | le jour s'ouvre ; au passé, « Pas faites » remplace « Pas commencées » | ok | vu en réel |
| Comment c'est organisé | clic deux fois | se replie, se déplie ; l'état est gardé (`db.tjGuide`) | ok | vu en réel |
| Chercher une tâche › 1 lettre | « a » | « Tapez au moins deux lettres » | ok | vu en réel |
| Chercher › mot présent | « comptoir », « COMPTOIR » | 16 tâches · 64 photos, la casse ne compte pas | ok | vu en réel |
| Chercher › accent | « bûche » | 1 tâche (Période de Fêtes) | ok | vu en réel |
| Chercher › rien | « zzzz » | « Aucune tâche de la semaine ne contient « zzzz ». » | ok | vu en réel |
| Filtres Toutes / Pas commencées / En partie / Faites | clic | 4 / 1 / 0 / 2 checklists ; « Aucune checklist dans ce filtre. » sur En partie | ok | vu en réel |
| Filtres › la checklist à venir | lecture | Toutes 4 = 1 + 0 + 2, plus 1 à venir qu'aucun filtre ne montre | amélioration (A9) | vu en réel ; code `dashboard.js:7171`, `7408-7414` |
| Tout déplier / Tout replier | clic | 4 ouvertes puis 0 ; le libellé suit | ok | vu en réel |
| Une checklist | clic | se déplie : tâches, heure, photo, contrôle | ok | vu en réel |
| À corriger (checklist pas commencée) | lecture | 1.2.03 Période de Fêtes, 0 / 3 | ok | vu en réel |
| Moment « à venir » d'une checklist | code | heure du navigateur, pas celle de Bruxelles | amélioration (A8) | code `dashboard.js:7171` |

## 3. Tâches › En retard (`GET /dashboard/taches/retard`)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Bloc En retard, bureau | route servie par le banc dans la page | 3 tâches, échéance, « en retard de 2 h 40 » | ok | vu au banc |
| Bloc En retard, téléphone | 390 × 844 | la page fait 494 à 497 px de large : défilement de côté | bug (B2) | vu au banc ; capture `captures/1-taches-retard-telephone.png` |
| Retard écrit en bordeaux | code | `.pst-ko` en `--color-primary` | design (D6) | code `p/public/dashboard/personnel.css:20` |
| Rappel illisible | code | une tâche DONE dans la réponse rend tout le rappel illisible : copie de la validation du panel (choix) | ok | code `p/src/personnel_tfb.php:169-192` |
| Route (magasin, compte, réponse) | test | `tests_personnel` 100 ok | ok | test |

## 4. Tâches › Plan d'action (`vue=actions`)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir, bureau | réel | « Mon plan d'action · 0 à faire · 0 fermée », état vide « Aucune action en cours. » | ok | vu en réel |
| Ouvrir, téléphone | réel | se charge, 0 erreur | ok | vu en réel |
| Historique des visites | clic | « Historique · 3 derniers mois · 1 visite » : photos du jour, CA de la semaine | ok | vu en réel |
| Écrire ou fermer une action | — | module `CockpitVisites` en ligne, aucune action ouverte, écriture bloquée | pas testé | — |

## 5. Tâches › Temps morts (`vue=morts`)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir, bureau et téléphone | réel | 0 erreur | ok | vu en réel |
| Seuil 5 / 15 / 10 min | clic | 54 % / 26 % / 40 % de l'ouverture (habitude 60 / 19 / 30 %) | ok | vu en réel |
| Un jour de la semaine | clic sur le 30/11 | « lundi 30 novembre 2026 » s'ouvre | ok | vu en réel |
| ‹ semaine d'avant | clic | `date=2026-11-28` | ok | vu en réel |
| semaine d'après › | semaine en cours | grisé | ok | vu en réel |
| Date future par l'adresse | `date=2026-12-20` | ramenée au 05/12 | ok | vu en réel |
| Magasin inconnu | `shop=99999` | 404 « magasin inconnu » | ok | vu en réel |
| Sans magasin, seuil hors liste | code, test | 400 ; seuil ramené à la liste | ok | code `p/src/temps_morts.php` ; `tests_temps_morts` |

## 6. Tâches › Note du jour (Opérationnel, « Écrire la note »)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir | réel | « pas encore de note ce jour », cette semaine, même semaine N-1 | ok | vu en réel |
| Enregistrer, refusé | réel, POST bloqué | « audit : lecture seule » sous la note | ok | vu en réel |
| Texte de 2 001 caractères | base de test | 422 « note trop longue (…, maximum 2 000) » | ok | test |
| Jour impossible | `2026-02-30` | 400 | ok | test |
| Texte vide | base de test | la note est supprimée | ok | test |
| Magasin inconnu ou invalide | `shop` « 999 », « abc » | la note est écrite | bug (B7) | test ; code `p/src/notes_jour.php:103-125` |
| Effacer | code | demande confirmation | ok | code `dashboard.js:12232` |

## 7. Tâches › Revue du soir

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir (Revue du soir à 18 h) | réel | la fenêtre s'ouvre sur un mot d'accueil | ok | vu en réel |
| Mot d'accueil | lecture | émoji de la main qui salue (U+1F44B) | design (D5) | code `dashboard.js:7537` |
| Commencer | réel | « 3 tâches pas faites dans « Période de Fêtes » », « Pourquoi ? » | ok | vu en réel |
| Enregistrement refusé | réel, PUT `/soir/revue` bloqué | rien à l'écran avant la dernière étape | bug (B6) | vu en réel ; code `dashboard.js:7507`, `7570` |
| Revue déjà clôturée | code, test | 409 | ok | code `p/src/revue_soir.php:452-475` ; `tests_revue_soir` |
| Étape selon l'heure | code | heure du navigateur (`rvEtat`) | amélioration (A8) | code `dashboard.js:7450+` |
| Clôture de la revue | — | écriture bloquée en réel, pas servie au banc | pas testé | — |

## 8. Commandes › Liste (`vue=commandes`)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir | banc, samedi 05/12 | 12 commandes · 766,10 € ; Webshop 3 · Comptoir 7 · Bureau 2 ; 6 à préparer | ok | vu au banc ; capture `captures/1-commandes-liste.png` |
| Jour ‹ › et Aujourd'hui | clic | lundi 07/12, puis retour au 05/12 | ok | vu au banc |
| Canal Toutes / Webshop / Comptoir / Bureau | clic | 12 / 3 / 7 / 2 | ok | vu au banc |
| Tout / À livrer / À retirer | clic | 12 / 2 / 10 | ok | vu au banc |
| Chercher un client, un n°, une note | saisie | trouvés | ok | vu au banc |
| Chercher un bureau | nom d'un site du banc | 0 résultat, alors que l'invite parle de bureaux | amélioration (A2) | vu au banc |
| Chercher › rien | « zzzz » | « Aucune commande ne correspond à ces filtres. » | ok | vu au banc |
| À corriger › en retard, pas retirée | clic | la ligne visée défile au centre | ok | vu au banc |
| À corriger › livraison sans tournée | clic | la fenêtre de la commande s'ouvre | ok | vu au banc |
| Commande du webshop payée, heure passée | n° 120505, statut 1, 11:00, lue à 11:07 | « Encaissée · remise » | à vérifier | vu au banc ; code `p/src/commandes_etat.php:49` |
| Étiquettes d'état et de paiement | lecture | étiquettes teintées | design (D1) | code `p/public/dashboard/commandes.css:40-43` |
| Pied du tableau, Toutes | lecture | 12 commandes · 766,10 € ; la Préparation dit 11 · 717,40 € | bug (B5) | vu au banc |
| Téléphone | banc, 390 × 844 | 390 px, pas de débordement | ok | capture `captures/1-commandes-telephone.png` |
| Liste / Tournées / Préparation | clic | la vue change | ok | vu au banc |
| Gérer les tournées | clic | Livraison › Tournées (`vue=tournees`) | ok | vu au banc |
| Nouvelle commande | clic | Préparation, saisie d'une commande | ok | vu au banc |

## 9. Commandes › Fenêtre d'une commande

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir (une ligne, « Placer ») | banc, n° 120503 | « Commande n° … » : lignes, contact, paiement, tournée | ok | vu au banc ; capture `captures/1-commandes-placer.png` |
| Escape | clavier | ferme | ok | vu au banc |
| Clic sur le fond | souris | ferme | ok | vu au banc |
| Annuler | code | même geste que le fond (`data-act="fermer"`) | ok | code `p/public/dashboard/commandes.js:465` |
| Choisir une tournée | banc, lundi 07/12 | la liste des sites suit les arrêts de la tournée | ok | vu au banc |
| Sites proposés | banc | le site d'un autre client est proposé ; rien n'avertit qu'une tournée ne dessert pas les bureaux du client | amélioration (A1) | vu au banc ; code `commandes.js:434-466` |
| Enregistrer | banc | POST `/dashboard/commandes/affecter` {commande, date, tournee, site} ; la fenêtre se ferme, la liste se relit | ok | vu au banc |
| Enregistrer, double clic | banc | 2 POST, 2 affectations identiques | bug (B1) | vu au banc ; code `commandes.js:533-537` |
| Changer l'état dans la Préparation | clic | Préparation, détail de la commande ouvert | ok | vu au banc |
| « Livraison sans tournée » | lecture | `.tag-warn` | design (D1) | code `commandes.js:129` |

## 10. Commandes › Tournées

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Samedi 05/12 | banc | « Aucune tournée ne roule le samedi » ; colonne Retrait au magasin « 7 à venir » | ok | vu au banc ; capture `captures/1-commandes-tournees.png` |
| Lundi 07/12 | banc | deux camionnettes, « Pas de commande ce jour », Voir la tournée | ok | vu au banc |
| Livraisons sans tournée | lecture | pas de colonne : les 2 commandes de bureau à placer n'y sont pas | amélioration (A3) | vu au banc |
| Voir la tournée, Ouvrir les tournées | clic | Livraison › Tournées | ok | vu au banc |
| Mêmes tournées que la Préparation | banc | la Liste lit « aucune tournée le samedi », la Préparation « Tournée Gosselies – matin, départ 09:30 » : deux sources fictives du banc | pas testé | vu au banc |

## 11. Commandes › Semaine et Mois

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Semaine | clic | 84 commandes, comparées à la semaine d'avant | ok | vu au banc |
| Mois | clic | 372 commandes, comparées au mois d'avant | ok | vu au banc |

## 12. Commandes › Préparation

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir | banc | 11 commandes · 717,40 € · 6 à préparer · 1 prête · 3 remises · 1 pas retirée · 1 paiement en attente | ok | vu au banc ; capture `captures/1-preparation.png` |
| Résumé de l'en-tête | lecture, code | « paiement en attente » sort du nombre et du montant | bug (B5) | code `p/src/preparation_tfb.php:151-162` |
| À préparer / Prêtes / Remises / Toutes / Non payées | clic | chaque filtre rend ses commandes | ok | vu au banc |
| Source Tous / Magasin / Webshop | clic | ok | ok | vu au banc |
| Chercher un client, un n°, un bon | saisie | trouvés | ok | vu au banc |
| Chercher › rien | « zzz » | « Aucune commande ne correspond. » | ok | vu au banc |
| Commencer (1 → 5) | banc | statut envoyé avec l'état lu | ok | vu au banc |
| Prête (5 → 2) | banc | ok | ok | vu au banc |
| à préparer (5 → 1) | banc | ok | ok | vu au banc |
| État changé entre-temps | banc | 409, « relisez » | ok | vu au banc |
| Écrire au magasin 2 avec le compte du magasin 3 | banc | 403 avant tout envoi (04/12) | ok | vu au banc |
| Détail d'une commande | clic | lignes, TVA, contact, paiement, date de création | ok | vu au banc |
| Modifier l'heure et le commentaire | banc | PATCH sans `products` (C5 du 04/12) | ok | vu au banc |
| Modifier › retrait passé | banc | accepté et envoyé | bug (B3) | vu au banc ; capture `captures/1-preparation-retrait-passe.png` |
| Modifier › 1,5 pièce | banc | refusé (décision 06 du 04/12) | ok | vu au banc |
| Changer de client | banc | recherche, téléphones masqués | ok | vu au banc |
| Bon de commande, caractères spéciaux | banc | gardé, échappé à l'écran | ok | vu au banc |
| Supprimer | banc | confirmation dans la ligne, puis suppression | ok | vu au banc |
| Commande payée | banc | pas de Supprimer, la raison est dite | ok | vu au banc |
| Commande du webshop | banc | Fiche seulement | ok | vu au banc |
| Reçu (PDF) | clic | s'ouvre | ok | vu au banc |
| Heure limite › changer | banc | 15:30 enregistrée avec la version lue | ok | vu au banc |
| Heure limite › inchangée | banc | Enregistrer réécrit quand même | amélioration (A7) | vu au banc ; code `preparation_tfb.php:598-611` |
| Fiche de production (PDF) | clic | s'ouvre | ok | vu au banc |
| Fiches de préparation (PDF) | clic | s'ouvre | ok | vu au banc |
| Fiche de la tournée (PDF) | clic, Escape | « Fiche-de-la-tournee.pdf », Escape ferme | ok | vu au banc |
| Liste du bureau (PDF) | clic | « Liste-du-bureau.pdf » | ok | vu au banc |
| Commandes du bureau (PDF) | clic | « Commandes-du-bureau.pdf » | ok | vu au banc |
| Sans compte du magasin | banc | « Connectez le compte TF Buddy du magasin (téléphone, PIN, code SMS) » ; la Liste lit encore | ok | vu au banc |
| Compte expiré | banc, expiration dans le navigateur | le jeton est oublié, même message (04/12) | ok | vu au banc |
| Graisse 600 | code | 4 règles | design (D4) | code `p/public/dashboard/preparation.css:19,33,38,54` |

## 13. Commandes › Nouvelle commande

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Enregistrer vide | banc | « Choisissez le client. » | ok | vu au banc |
| Sans produit | banc | « Ajoutez au moins un produit. » | ok | vu au banc |
| Chercher un produit | 2 lettres et plus | propositions | ok | vu au banc |
| Chercher › rien | « zzz » | état vide | ok | vu au banc |
| Entrée sur une proposition | clavier | ajoute ; un deuxième ajout augmente la quantité | ok | vu au banc |
| Quantité 0, -2, « abc » | saisie | refusées | ok | vu au banc |
| Quantité 12 000, 99 999 | saisie | « un nombre entier de pièces » | bug (B4) | vu au banc ; capture `captures/1-nouvelle-commande-quantite.png` |
| Prix 0 € | saisie | accepté (choix) | ok | vu au banc |
| Retrait passé | code | refusé « le retrait est déjà passé » | ok | code `preparation_tfb.php:537` |
| Enregistrer | banc | POST, la commande paraît dans la liste | ok | vu au banc |
| Heure proposée | code | heure du navigateur (`nouvelleSaisie`) | amélioration (A8) | code `p/public/dashboard/preparation.js:232-238` |

## 14. Production › Onglets du dashboard (`vue=production`)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Six onglets (Paramètres, Modèle, Plan, Clôture, Retours, Fours) | réel | Plan par défaut ; cadre `../production/?shop=3&page=plan&embed=1` | ok | vu en réel |
| Au téléphone | code | Modèle et Retours n'y paraissent pas, la page retombe sur le Plan (choix) | ok | code `dashboard.js:8819-8822` |

## 15. Production › Modèle de la semaine

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir | banc | 40 produits · 7 à compléter · 4 obligatoires · Saint-Nicolas le 06/12 | ok | vu au banc ; capture `captures/1-production-modele.png` |
| Tous / À compléter / Obligatoires / Optionnels / Saisonniers | clic | 40 / 7 / 4 / 36 / 2 | ok | vu au banc |
| Groupe | Boulangerie | la liste et les catégories proposées se réduisent | ok | vu au banc |
| Secteur | Fournil | ok | ok | vu au banc |
| Période | Sans période | ok | ok | vu au banc |
| Durée de vie | courte | ok | ok | vu au banc |
| tout effacer | clic | retour aux 40 produits | ok | vu au banc |
| Chercher | « coca », « Entremets » | trouvés | ok | vu au banc |
| Chercher › rien | « zzzz » | « Aucun produit ne correspond. » | ok | vu au banc |
| Semaine ‹ › et « cette semaine » | clic | ± 7 jours, retour | ok | vu au banc |
| modifier › 2,5 | saisie | « lundi : un nombre entier de pièces, 0 ou plus. » | ok | vu au banc |
| modifier › un jour vide | banc | `null` envoyé, le serveur met la proposition : « 1 case vide remplie par sa proposition » | ok | vu au banc |
| modifier › corps envoyé | banc | {shop, date, id, revision, jours, exceptions} | ok | vu au banc |
| modifier › obligatoire à 0 | — | aucun obligatoire modifiable dans la vue du banc | pas testé | — |
| Liste de production… (fenêtre) | clic | jours, durées, Ouvrir la liste, planogramme CSV | ok | vu au banc |
| Liste de production (PDF) | clic | s'ouvre | ok | vu au banc |
| Sans compte du magasin | banc | « Connectez le compte TF Buddy du magasin » | ok | vu au banc |
| Graisse 600 | code | 5 règles | design (D4) | code `p/public/dashboard/production-tfb.css:7,11,12,24,39` |

## 16. Production › Retours (rapprochement du jour)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir | banc | 05/12 : 15 produits · 2 écarts · 1 sans donnée complète · 1 à recompter | ok | vu au banc ; capture `captures/1-production-retours.png` |
| Avec activité / Tout | clic | 12 / 15 | ok | vu au banc |
| Tous / Écarts / Données manquantes / À recompter | clic | 12 / 2 / 1 / 1 | ok | vu au banc |
| Chercher un nom, un code | « brioche », « 1300003 » | 2 et 1 lignes | ok | vu au banc |
| Chercher › rien | « zzzz » | « Aucun produit ne correspond. » | ok | vu au banc |
| Jour ‹ | clic | 04/12 | ok | vu au banc |
| Jour › | aujourd'hui | grisé | ok | vu au banc |
| Relire | clic | relu | ok | vu au banc |
| Revoir avec une ligne à recompter | clic | « à recompter maintenant : cochez « recompté maintenant ». » | ok | vu au banc |
| Recompté sans raison | code | refusé ; l'invite devient « raison (obligatoire) » | ok | code `p/src/production_tfb.php:717` ; `production-tfb.js:274` |
| Valider le rapprochement | — | pas mené au bout au banc | pas testé | `tests_production` |
| Retour d'une vente (fenêtre) | clic | Quantité, Revendable ou Jeté, « au plus 2 » | ok | vu au banc |
| Retour de 1 jeté | banc | POST {vente, quantite, sort, raison, cle} ; « Retour de 1 × … enregistré : jeté. » | ok | vu au banc |
| Retour sans raison | code | refusé « dites pourquoi la vente revient » | ok | code `production_tfb.php:740` |
| Retour au-dessus du reste | — | lu dans le code seulement | pas testé | code |
| Registre (réception, correction, affectation, ventes) | — | écritures pas essayées | pas testé | — |
| Écritures au compte du magasin | code | `btqBonMagasin` puis `tfaMagasin` ; sans réponse : 504 « issue incertaine », jamais rejouée (04/12) | ok | code `production_tfb.php:898-914` |

## 17. Production (`/production`) › Paramètres

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir seule (`?shop=3&page=params`) | réel | 0 erreur | ok | vu en réel |
| Ouvrir sans `?shop` | réel | s'ouvre sur Halle | amélioration (A5) | vu en réel ; code `p/public/production/production.js:37` |
| Choisir le magasin | lecture | 4 magasins | ok | vu en réel |
| Enregistrer les réglages | réel, bloqué | « Pas enregistré : audit : lecture seule » | ok | vu en réel |
| Contrôle des réglages | code, test | jours, obligatoires, veille, garde, heure max | ok | code `p/src/production_flux.php:122-162` ; `tests_production` |
| Onglets 1 à 4 | lecture | sélection en bordeaux plein | design (D3) | code `p/public/production/production.css:34` |

## 18. Production › Plan de production

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir | réel | 0 erreur | ok | vu en réel |
| Choix du jour | lecture | sélection en bordeaux plein | design (D3) | code `production.css:43` |
| Tuiles | lecture | bande de couleur de 4 px à gauche | design (D2) | code `production.css:97` |
| Étiquettes `.pf-tag` | lecture | étiquettes teintées | design (D1) | code `production.css:89-90` |

## 19. Production › Clôture

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir | réel | 0 erreur | ok | vu en réel |
| Date future par l'adresse | réel | ramenée au 05/12 | ok | vu en réel |
| Valider la clôture | réel, bloqué | « Pas enregistrée : audit : lecture seule » | ok | vu en réel |
| Encadré TF Buddy sans compte du magasin | réel | « La clôture de TF Buddy n'est pas envoyée : elle demande le compte du magasin. » | ok | vu en réel |
| Totaux reporté et jeté | réel | 167 et 167 ; coïncidence (garde 166,8 arrondie) | ok | vu en réel |
| Envoi du rapprochement | code | `tfaBonMagasin` puis `tfaEcrireMagasin` (04/12) | ok | code `production_flux.php:442-480` |
| Lecture de la clôture de TF Buddy | code | le jeton d'un autre magasin est refusé (`btqShopDuJeton`) | ok | code `production_flux.php:490-540` |
| Envoi réel avec le compte du magasin | — | interdit en réel, pas servi au banc | pas testé | `tests_production` |

## 20. Production › Fours

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir | réel | 0 erreur | ok | vu en réel |
| Rafraîchir (simuler) | réel, bloqué | « Pas recalculé : audit : lecture seule » | ok | vu en réel |
| Enregistrer les fours | — | écriture bloquée en réel, pas servie au banc | pas testé | code `production_flux.php:1510` ; `tests_production` |

## 21. Banc › Simulateurs de la part

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| `preparation_sim.php` | banc | commandes du jour, écritures gardées, remise à zéro | ok | vu au banc |
| `production_sim.php` | banc | modèle, rapprochement, retours ; écritures gardées | ok | vu au banc |
| `personnel_sim.php` | banc | rappel des tâches en retard | ok | vu au banc |
| Lecture avec le jeton d'un autre magasin | banc | le banc rend les données : il ne vérifie pas le magasin du jeton en lecture | pas testé | vu au banc |

## Bugs

### B1 · Double clic sur Enregistrer : deux affectations — majeur
- Où : `p/public/dashboard/commandes.js:533-537` (le geste `aff-ok`), bouton rendu à `commandes.js:465`.
- Reproduire : Commandes, une livraison sans tournée, Placer, choisir une tournée et un site, double clic sur Enregistrer.
- Constaté : deux `POST /dashboard/commandes/affecter` identiques. Le banc garde deux affectations (commande 120703, tournée 2, 07/12) dans `banc-livraison-ecrit.json`.
- Attendu : un seul envoi.
- Correction proposée : en tête du geste, `if (st.mo.busy) { return; }`, et `disabled` sur le bouton quand `busy`, comme la Préparation (`preparation.js:73-78`).

### B2 · Tâches au téléphone : le bloc En retard élargit la page — majeur
- Où : `p/public/dashboard/personnel.css:17-19` (`.pst-rt td` à 8 px 16 px, `td.num` en `white-space:nowrap`) ; `p/public/dashboard/personnel.js:198` (trois colonnes).
- Reproduire : Tâches au téléphone (390 × 844), un jour avec des tâches en retard.
- Constaté : la page fait 494 à 497 px de large et défile de côté (capture `captures/1-taches-retard-telephone.png`).
- Attendu : 390 px, sans défilement de côté.
- Correction proposée : sous 700 px, l'échéance et le retard passent sous le nom (deux lignes), ou `white-space:normal` et un padding de 8 px.

### B3 · Modifier accepte un retrait dans le passé — mineur
- Où : `p/src/preparation_tfb.php:581-583`. La création le refuse à `preparation_tfb.php:537`.
- Reproduire : Préparation, détail d'une commande, Modifier, retrait la veille, Enregistrer.
- Constaté : accepté, le PATCH part avec la date passée (capture `captures/1-preparation-retrait-passe.png`).
- Attendu : le refus de la création, « le retrait est déjà passé : choisissez un moment à venir ».
- Correction proposée : le même contrôle dans `modifier`, seulement si la date change, pour qu'une commande d'hier se corrige encore.

### B4 · Quantité de 5 chiffres : message trompeur — mineur
- Où : `p/src/preparation_tfb.php:507` (`/^\d{1,4}$/`).
- Reproduire : Nouvelle commande, un produit, quantité 12000 (ou 99999), Enregistrer.
- Constaté : « un nombre entier de pièces » pour un nombre entier (capture `captures/1-nouvelle-commande-quantite.png`).
- Attendu : « 9 999 pièces au plus ».
- Correction proposée : séparer les deux cas dans `prpSaisie` : pas un entier, ou trop grand.

### B5 · Deux totaux pour la même journée — mineur
- Où : `p/src/preparation_tfb.php:151-162` (`prpResume`). La Liste et son pied comptent toutes les commandes.
- Reproduire : Commandes du 05/12 au banc, Liste puis Préparation.
- Constaté : Liste et pied du tableau sous Toutes : 12 commandes · 766,10 €. En-tête de la Préparation : 11 commandes · 717,40 €. L'écart est la commande du webshop « paiement en attente », dite plus loin dans la même ligne.
- Attendu : le même nombre aux deux endroits, ou l'exclusion dite à côté du total.
- Correction proposée : compter la commande en attente dans le total de la Préparation, ou écrire « 11 commandes payées ou à payer · 717,40 € (sans 1 paiement en attente) ».

### B6 · Revue du soir : l'échec d'un enregistrement n'est dit qu'à la fin — mineur
- Où : `p/public/dashboard/dashboard.js:7507` (`errEnr` rempli), `dashboard.js:7570` (affiché à l'étape « demain » seulement).
- Reproduire : en réel, PUT `/soir/revue` bloqué. Ouvrir la revue, Commencer, répondre.
- Constaté : aucune erreur pendant les étapes ; les réponses ne sont pas gardées.
- Attendu : « Pas enregistrée : … » sous l'étape en cours, dès le refus.
- Correction proposée : afficher `R.errEnr` dans le pied commun à toutes les étapes.

### B7 · Note du jour écrite pour un magasin inconnu — mineur
- Où : `p/src/notes_jour.php:103-125` (`wr_note_jour` : `shop` non vide suffit).
- Reproduire : `POST /exploitation/note {shop:"999", jour:"2026-12-05", texte:"x"}`, puis avec `shop:"abc"` (base `cockpit_test_p1`).
- Constaté : les deux notes sont écrites (lignes effacées après l'essai).
- Attendu : 404 « magasin inconnu », comme `/exploitation/temps-morts` (`tmMagasinExiste`).
- Correction proposée : le même contrôle que `temps_morts.php` avant l'écriture.

### À vérifier · Une commande du webshop payée en ligne devient « remise » à son heure
- Où : `p/src/commandes_etat.php:49` (un ticket et l'heure passée font « remise », quel que soit le canal).
- Constaté au banc : n° 120505, webshop, statut 1 (nouvelle), payée, retrait 11:00, lue à 11:07 : « Encaissée · remise ». Elle sort de « à préparer » et n'est pas dite en retard.
- À vérifier : si TF Buddy met un `id_transaction` sur une commande du webshop dès le paiement en ligne, une commande pas préparée disparaît de la liste à son heure. À lire sur une commande réelle du webshop (GET).

## Design system

### D1 · L'état porté par des étiquettes teintées — règle de Sam (METHODE §4, note de mémoire `feedback_ecrans_sobres_sans_badges.md`)
- Où : `p/public/dashboard/commandes.css:40-43` (`.pco-st-*` : Encaissée, À encaisser, Payée en ligne…), `p/public/dashboard/commandes.js:129` (`.tag-warn` « Livraison sans tournée »), la fenêtre d'une commande, `p/public/production/production.css:89-90` (`.pf-tag`).
- Constaté : chaque ligne de la Liste porte deux étiquettes, et la colonne Retrait au magasin des Tournées une étiquette « 7 à venir » (captures `captures/1-commandes-liste.png`, `captures/1-commandes-placer.png`, `captures/1-commandes-tournees.png`).
- Attendu : l'état dit par la couleur du texte, ou un point de 8 px. Le §7.9 du design system décrit encore `.chip` et `.tag-warn` : la règle de Sam du 29/11 est plus stricte, c'est à trancher.

### D2 · Bande de couleur sur le bord des tuiles — règle de Sam du 04/12 (note de mémoire)
- Où : `p/public/production/production.css:97` (`.pf-tuiles>div{border-left:4px solid var(--accent)}`) et `:98` (`.veille`).
- Constaté : les tuiles du Plan de production ont une bande de 4 px à gauche.
- Attendu : jamais de bande sur le bord d'une carte ; l'état par la couleur du texte.

### D3 · Sélection en bordeaux plein — §2 (« une sélection = liseré bordeaux sur fond teinté »)
- Où : `p/public/production/production.css:34` (onglets), `production.css:43` (jours).
- Constaté : l'onglet et le jour choisis sont en aplat bordeaux et texte blanc, comme l'action principale.
- Attendu : liseré bordeaux sur fond teinté (§7.6).

### D4 · Graisse 600 — §4.1 (500 et 600 interdits) et §4.3
- Où : `p/public/dashboard/preparation.css:19,33,38,54`, `p/public/dashboard/production-tfb.css:7,11,12,24,39`.
- Constaté : titres de carte, totaux et en-têtes de catégorie en 600.
- Attendu : 400, ou 700 pour un accent de la liste du §4.3.

### D5 · Émoji dans la revue du soir — §1 règle 6 (« pas d'emoji dans l'interface »)
- Où : `p/public/dashboard/dashboard.js:7537` (mot d'accueil, la main qui salue).
- Attendu : le texte seul.

### D6 · Le bordeaux pour un retard ou un manque — §2 (« jamais pour une erreur »)
- Où : `p/public/dashboard/personnel.css:20` (retard des tâches), `p/public/dashboard/dashboard.js:2705` (« Coût matière incomplet »).
- Constaté : le retard et l'avertissement sont dans la couleur de la marque.
- Attendu : `--stop` pour le retard ; `--prize-ink` (or) pour « incomplet » (§7.9).

### D7 · Rangs du réseau en étiquettes pleines — règle de Sam (note de mémoire)
- Où : `p/public/dashboard/dashboard.css:176-178`, `dashboard.css:3985-3989`, `p/public/dashboard/dashboard.js:10493`.
- Constaté : « 4e / 4 » dans un rectangle plein, teinté rouge pour un rang bas, à chacune des cinq mesures (vu en réel).
- Attendu : le rang en chiffres, la couleur du texte pour le bas ou le haut.

## Améliorations

### A1 · Placer : avertir quand la tournée ne dessert pas les bureaux du client — effort petit
- Pourquoi : la fenêtre propose tous les sites des arrêts de la tournée choisie, y compris celui d'un autre client. « Ses bureaux possibles » n'arrête pas un mauvais choix.
- Quoi : en tête de liste, les sites du client ; une ligne grise si la tournée n'en dessert aucun.

### A2 · La recherche de la Liste ne trouve pas un bureau — effort petit
- Pourquoi : l'invite parle de bureaux, mais le nom d'un site (d'une tournée) ne rend rien.
- Quoi : chercher aussi dans le nom du site et du bureau de livraison.

### A3 · Tournées : une colonne « Sans tournée » — effort petit
- Pourquoi : les 2 commandes de bureau à placer n'apparaissent pas dans la vue Tournées, qui sert pourtant à les placer.
- Quoi : une colonne à côté de Retrait au magasin, avec le bouton Placer.

### A4 · P&L du jour : les frais au prorata de l'heure — effort moyen
- Pourquoi : à 11:18, 806 € de frais de la journée entière contre 1 168 € HT encaissés donnent − 511 €, ce qui inquiète à tort.
- Quoi : les frais (et le personnel) au prorata des heures écoulées, ou le résultat marqué « provisoire » jusqu'à la fermeture.

### A5 · `/production` sans magasin s'ouvre sur Halle — effort petit
- Pourquoi : `S.shop` vaut '4' par défaut (`production.js:37`) ; ouverte d'un favori, la page montre un autre magasin.
- Quoi : le magasin du compte connecté, sinon la liste à choisir.

### A6 · Un seul CA et un seul nombre de clients sur l'Opérationnel — effort moyen
- Pourquoi : 1 247 €, 1 246 € et 1 242 € sur la même page ; 82 clients au P&L, 83 au duel. Les sources (ventes en direct, heure par heure, tickets du P&L) n'ont pas la même fraîcheur.
- Quoi : une seule lecture du CA du jour pour toutes les cartes, ou l'heure de lecture sous chaque chiffre.

### A7 · Heure limite : ne pas réécrire une valeur inchangée — effort petit
- Pourquoi : Enregistrer sans changement envoie quand même une écriture à TF Buddy et une ligne au journal.
- Quoi : fermer sans envoi si l'heure et le fuseau n'ont pas changé.

### A8 · L'heure de Bruxelles plutôt que celle du navigateur — effort moyen
- Pourquoi : `AUJ`, `nouvelleSaisie` (`preparation.js:232-238`), `rvEtat` (revue du soir) et le moment « à venir » des checklists (`dashboard.js:7171`) suivent l'horloge du poste. Une tablette mal réglée change le jour ou l'étape.
- Quoi : une fonction commune « maintenant à Bruxelles » (`Intl.DateTimeFormat` avec `timeZone: 'Europe/Brussels'`).

### A9 · Tâches : un filtre « À venir » — effort petit
- Pourquoi : Toutes 4, mais Pas commencées 1 + En partie 0 + Faites 2 = 3. La checklist à venir n'a pas de filtre.
- Quoi : « À venir 1 » à la suite des filtres, ou la ligne grise « 1 à venir ».

## Pas testé

- Les écritures de l'application `/production` sur les vraies données (réglages, clôture, fours, simuler). Elles sont bloquées en réel et pas servies au banc ; seul le message d'échec est vu. Couvertes par `tests_production`.
- L'envoi de la clôture et du rapprochement à TF Buddy avec le compte du magasin : jamais en réel. Validation du rapprochement pas menée au bout au banc.
- Les écritures du registre (réception, correction, affectation, ventes) et le retour au-dessus du reste : lus dans le code seulement.
- Le Plan d'action (`CockpitVisites`) : aucune action ouverte au magasin 3, écriture bloquée.
- Les écritures de la revue du soir et du calcul des temps morts sur la base : couvertes par `tests_revue_soir` et `tests_temps_morts`.
- Le même jeu de tournées dans la Liste et la Préparation : le banc a deux sources fictives différentes.
- Les lectures avec le jeton d'un autre magasin : le banc ne vérifie pas le magasin en lecture (les écritures, oui : 403).
- Un obligatoire mis à 0 dans le Modèle : aucun obligatoire modifiable dans la vue du banc.
- Une vraie commande du webshop payée en ligne (le point « à vérifier »).
- Barre du haut : Demande au bureau (assistant IA, hors part) et Relire.
- Le comparatif avec le panel TF Buddy : fait le 04/12, pas refait.

## Tests existants

| Commande | Résultat |
|---|---|
| `php panel/bin/tests_commandes.php` | 90 ok, 0 KO |
| `php panel/bin/tests_preparation.php` | 112 ok, 0 KO |
| `php panel/bin/tests_production.php` | 159 ok, 0 KO |
| `php panel/bin/tests_temps_morts.php` | 27 ok, 0 KO |
| `php panel/bin/tests_revue_soir.php` | 19 ok, 0 KO |
| `php panel/bin/tests_personnel.php` | 100 ok, 0 KO |
| `php shared/bin/tests_noms_globaux.php` | « aucune en double » |
| `php shared/bin/test_chargement.php` | « tous les points d'entrée se chargent » |
