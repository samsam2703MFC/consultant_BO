# Audit complet · part 2 · Mon équipe (05/12/2026)

Mon équipe essayée au banc dans Chromium (Playwright, fr-BE, 1440 × 940 et 390 × 844), fonction par fonction : chaque écriture lue dans le journal du simulateur (`banc-personnel.json`), chaque chiffre recalculé à la main. Mesure de chaque fonction au but premier : aider le franchisé à faire ses horaires.
Banc : `127.0.0.1:8521` (le `banc.php` de la part, enveloppé hors dépôt pour charger aussi `equipe_absences.php` et `equipe_chiffre.php`, que `banc.php` ne charge pas, et des objectifs de CA fictifs) ; site assemblé `127.0.0.1:8620`. Base de test `cockpit_test_p2` (options, matrice, roulement, statuts, absences : données fictives). Personnes fictives du banc (Camille Dubois, Lucas Lambert, Emma Lefèvre…).
GET en ligne (cockpit, lecture seule, non-GET bloqués avant l'ouverture des pages) : la coque du dashboard, l'onglet Primes, la forme de `/tablette/objectifs` et `/tablette/book` (clés seules), le temps de `/ventes/primes-equipe`. Aucun appel à TF Buddy. Avant une correction du harnais, quelques GET vers le cockpit en ligne ont porté le faux jeton du banc (GET seulement).
Chemins : `p/` = `panel/` ; `equipe.js`, `equipe.css`, `personnel.js` = `p/public/dashboard/…` ; les `.php` sans dossier sont dans `p/src/`.

## Le compte

| Fonctions essayées | ok | bug | design | amélioration | pas testé |
|---|---|---|---|---|---|
| 164 | 122 | 20 | 11 | 4 | 7 |

Bugs : 4 bloquants, 3 majeurs, 11 mineurs (B1 à B18 ; deux lignes « bug » du tableau renvoient au même bug, B6 et B16). Écarts au design system : 7 (D1 à D7). Améliorations : 6 (A1 à A6).
Les 04/12 tiennent : écritures au seul compte du magasin, refus du compte d'un autre magasin (0 écriture), DELETE avec le corps `[]`, journal du taux sans montant.

## 1. Mon équipe › Responsabilités › Carte

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Chargement, KPI | ouvrir la page | 6 employés actifs, 6 postes sur 8, 37 produits sur 45, « 8 à compléter » | ok | vu au banc |
| KPI « à compléter » | lire | rendu en `tag-warn` (badge) | design | vu au banc, D4 |
| Alerte téléphone | 2 personnes sans e164 | « 2 personnes sans téléphone valide… Les voir » | ok | vu au banc |
| Lien « Les voir » | clic | Liste, filtre « Téléphone à corriger », 3 lignes | ok | vu au banc |
| Tableau des secteurs | lire | 6 lignes, Boulangerie 8, Pâtisserie 8, Sandwicherie 8, Traiteur 13, Autres postes | ok | vu au banc |
| Filtre secteur | Pâtisserie | 3 colonnes, mais les 6 lignes restent | amélioration | vu au banc, A2 |
| Recherche | « lam », puis rien trouvé | 1 ligne ; « Aucun résultat pour ces filtres. » ; focus gardé | ok | vu au banc |
| Panneau de la personne | clic sur Camille | périmètre, 8 produits | ok | vu au banc |
| Lien vers le planning | clic | onglet Planning, vue Semaine | ok | vu au banc |
| Fenêtre des postes | ouvrir | Enregistrer grisé sans changement | ok | vu au banc, `captures/2-postes.png` |
| Postes : cocher, effet | +Boulanger | « Pâtisserie, Boulangerie · 16 produits (+8) » | ok | vu au banc |
| Postes : enregistrer | Enregistrer | `PUT /employees/61/workstations [11,12]`, fenêtre fermée | ok | vu au banc |
| Postes : conflit | écriture parallèle puis Enregistrer | « Les postes de cette personne ont changé entre-temps… » | ok | vu au banc |
| Postes : Tout décocher | clic | retire ses affectations | ok | vu au banc |
| Postes : fermer | Échap, clic sur le voile | ferme | ok | vu au banc |
| Personnes désactivées | déplier | 2 personnes, bouton Réactiver | ok | vu au banc |
| Réactiver | fenêtre, Réactiver | `PATCH /employees/66 {soft_delete:0}`, compteur 2 → 1 | ok | vu au banc |
| Boutons primaires | compter | « Fiche complète » primaire dans le panneau, à côté d'autres primaires de la page | design | vu au banc, D5 |

## 2. Mon équipe › Responsabilités › Liste

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Statut Actives | choisir | 7 lignes sur 9 | ok | vu au banc |
| Statut Téléphone à corriger | choisir | 3 lignes | ok | vu au banc |
| Statut Sans PIN | choisir | 1 ligne (Léa) | ok | vu au banc |
| Statut Désactivées | choisir | 2 lignes | ok | vu au banc |
| Statut Toutes | choisir | 9 lignes | ok | vu au banc |
| Tri Personne | deux clics | A → Z, Z → A | ok | vu au banc |
| Tri Rôle | deux clics | franchisé en tête ou en fin | ok | vu au banc |
| Tri Contrat | deux clics | ordre puis inverse | ok | vu au banc |
| Tri Langue | deux clics | tous « Français » : ordre inchangé | ok | vu au banc |
| Tri Taux | deux clics | du moins cher au plus cher, puis l'inverse | ok | vu au banc |
| Tri Note | deux clics | ordre puis inverse | ok | vu au banc |
| Recherche | « noah » | 1 ligne | ok | vu au banc |
| Ligne → fiche | clic | la fiche s'ouvre | ok | vu au banc |
| Capture | | `captures/2-liste.png` | ok | vu au banc |

## 3. Nouvelle personne, désactiver

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir | clic | fenêtre ; Créer grisé, formulaire vide | ok | vu au banc, `captures/2-nouvelle-personne.png` |
| Focus à l'ouverture | ouvrir | aucun champ n'a le focus | amélioration | vu au banc, A3 |
| Nom affiché automatique | Zoé Martin | « Zoé M. » | ok | vu au banc |
| Pays du téléphone | 0032…, 04… | BE | ok | vu au banc |
| PIN | « 12a3 », « 123 » | lettres filtrées ; « Le PIN fait 4 chiffres. » | ok | vu au banc |
| Créer | Créer | `POST /employees` au compte du magasin ; flash ; 7 lignes | ok | vu au banc |
| Même téléphone | recréer | « Rien n'est créé : … ce numéro de téléphone est déjà celui d'une autre personne. » | ok | vu au banc |
| Taux horaire | chercher le champ | absent : il faut rouvrir la fiche | amélioration | vu au banc, A1 |
| Jeton d'un autre magasin | Créer | message général « ne crée une personne qu'avec le compte du magasin » au lieu de « autre magasin » | bug | vu au banc, B11 |
| Échap | | ferme | ok | vu au banc |
| Désactiver (fiche) | fenêtre, Désactiver | `PATCH /employees/61 {soft_delete:1}`, fiche fermée | ok | vu au banc |

## 4. Fiche › Identité et contrat

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Tête, onglets | ouvrir | 6 onglets | ok | vu au banc |
| Enregistrer sans changement | lire | grisé | ok | vu au banc |
| Prénom vide | vider | refusé : « le prénom ne peut pas être vide » | ok | code `equipe_fiche.php:175`, vu au banc |
| Nom, nom affiché vides | vider, Enregistrer | accepté : `PATCH /employees/61 {display_name:""}` | bug | vu au banc, B8 |
| Taux : effet | 16,50 | « … 208 h coûte 3 432 €, soit +146 € » (recalculé) | ok | vu au banc |
| Taux : bornes | abc, −5, 250, 0, 9,999 | grisé, refusé, refusé, 0 accepté, arrondi 10 | ok | vu au banc |
| Journal du taux | code | « taux horaire modifié », sans montant (fix 04/12) | ok | code `equipe_fiche.php:206` |
| Langue, contrat, rôle | changer | un PATCH du seul champ changé | ok | vu au banc |
| Statut employé / ouvrier | Ouvrier·ère | gardé au cockpit ; la fiche affiche « Enregistré dans TF Buddy. » (message d'avant) | bug | vu au banc, B12 |
| Téléphone | +33 6… | `PATCH {phone, phone_country:"FR"}`, pays suivi | ok | vu au banc |
| PIN | 1234, 48, 4821 | « PIN trop simple… », « 4 chiffres », `PATCH {pin}` ; champ vidé | ok | vu au banc |
| Échap | sur la fiche | ne ferme pas | design | vu au banc, D6 |

## 5. Fiche › Heures et coût, Évaluations, Ventes, Compétences et postes, Primes

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Heures et coût, sans absence | lire | taux, heures du mois, coût, ETP, semaines (recalculés) | ok | vu au banc |
| Heures et coût, absence payée | Camille malade du 14 au 20/12 | fiche : 160 h, 2 528 €, semaine du 14 « — » ; vue Mois : 208 h, 3 286 € | bug | vu au banc, B3, `captures/2-fiche-heures-cout.png` |
| Évaluations : noter | sans étoile, puis 4 étoiles et un mot | grisé, puis `POST /schedule/26120461/evaluation` | ok | vu au banc |
| Évaluations : modifier | 2 étoiles | même POST, note 2 | ok | vu au banc |
| Évaluations : supprimer | Supprimer, confirmer | `DELETE /evaluations/507` | ok | vu au banc |
| Ventes | lire (aucune vente au banc) | « 0 € vendu », tableau de « — », rang « moins de 30 tickets » | ok | vu au banc |
| Compétences : niveau | Confirmé → Débutant | `PUT /employees/61/positions {position_id:2, level_id:201}` | ok | vu au banc |
| Compétences sans jeton | lire | « Les postes et niveaux ne se lisent pas », sans lien pour connecter | amélioration | vu au banc, A4 |
| Primes | lire | renvoi vers les primes de l'équipe | ok | vu au banc |

## 6. Planning › Semaine

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Navigation | ‹, ›, Aujourd'hui | semaines justes, retour à la semaine du jour | ok | vu au banc |
| Résumé du budget | semaine du 30/11 | 23,4 %, 2 501 € pour 10 700 € de CA, palier avec son mot | ok | vu au banc, recalcul |
| Couleur des paliers | lire | aplats pleins (noir, rouge, orange, texte blanc) | design | vu au banc, D1 |
| Heures et ETP | lire | « 240 h planifiées pour un budget de 174,5 h, soit 6,2 ETP » (recalculé) | ok | vu au banc |
| Levier « −65,5 h pour revenir à 17 % » | recalcul | coût moyen 10,42 €/h, heures à 0 €/h comprises (franchisé, stage) : le chiffre d'heures est surévalué | bug | vu au banc, B6, `captures/2-budget-levier.png` |
| Absences dans le résumé | absence posée | « 758 € payés sans présence · 7,1 pts », « dont 48 h d'absence » | ok | vu au banc |
| « À corriger » | lire | jours et secteurs sans personne | ok | vu au banc |
| Case vide | clic | fenêtre d'ajout sur ce jour et cette personne ; POST | ok | vu au banc |
| Imprimer le planning | clic | `Planning_2026-12-07.pdf` téléchargé, en-tête `%PDF` | ok | vu au banc |
| Boutons primaires | lire | « Ajouter un service » primaire, plus « Assistant » primaire dans la semaine vide | design | vu au banc, D5 |

## 7. Planning › Jour et Mois

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Jour : lignes et barres | ouvrir | une barre par service, absences en barre hachurée | ok | vu au banc |
| Jour : glisser une barre | glisser la barre de Hugo | « Hugo · Sam 5 · 09:15–13:15 · 4 h · +0 € » | ok | vu au banc |
| Mois : grille | ouvrir | heures par jour, « M » sur les jours d'absence, total 208 h 3 286 € | ok | vu au banc |
| Mois : résumé et ETP | lire | chiffres recalculés égaux | ok | vu au banc |
| Jour : glisser au doigt (mobile) | | non essayé | pas testé | temps |

## 8. Planning › Fenêtre d'un service

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir un service | clic | heures, effets, shift | ok | vu au banc, `captures/2-service.png` |
| Enregistrer grisé | sans changement | grisé | ok | vu au banc |
| Poignées au clavier | → ×4 (+1 h) | effets recalculés ; `PATCH /schedule/{id}` | ok | vu au banc |
| Durée hors bornes | 2 h | « hors 4–8 h », Enregistrer grisé | ok | vu au banc |
| Effet « Budget de la semaine » | semaine lue, sans CA | « la semaine n'est pas lue ici » | bug | vu au banc, B9 |
| Ajouter un service | Lucas, déjà là | « chevauche », grisé | ok | vu au banc |
| Shift : ajouter quelqu'un | choisir, Ajouter | POST, fenêtre rouverte | ok | vu au banc |
| Shift : Retirer | clic | `confirm` natif, puis DELETE | design | vu au banc, D3 |
| Supprimer le service | bouton danger | `confirm` natif, `DELETE /schedule/{id}` corps `[]` | ok | vu au banc, code `equipe.php:272` |
| Changer de service avec des heures en cours | | `confirm` natif | design | code `equipe.js:770`, D3 |
| Retirer de l'horaire de la semaine | samedi 05/12 | 6 DELETE, dont les services passés du lundi au vendredi | bug | vu au banc, B5 |
| Noter ce service | service passé | la fiche s'ouvre sur l'évaluation | ok | vu au banc |
| Absente ou en congé | clic | fenêtre d'absence sur ce jour | ok | vu au banc |
| Bulle du budget, « trop court » | lire | aplat plein vert ou rouge, texte blanc | design | code `equipe.css:376, 407`, D2 |

## 9. Planning › Absences et congés

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Fenêtre vide | ouvrir | « — choisir — », Poser grisé | ok | vu au banc |
| Qui, Du, au | Camille, 07 → 13/12 | 6 services (repos le 8 signalé) | ok | vu au banc |
| Note du contrat | contrat de travail, stage, intérim | « heures restent payées » ; « payé·e aux heures prestées… son service quitte le panel » | ok | vu au banc |
| Salaire garanti ouvrier | statut ouvrier | « 100 % la première semaine, 85,88 % la deuxième, 25,88 %… » | ok | vu au banc |
| Cartes Pourquoi | quatre motifs | 758 € reste ; −758 € sort (recalculé 48 h × 15,80) | ok | vu au banc, `captures/2-absence-maladie.png` |
| Remplaçant de l'équipe | Lucas proposé, +130 € | budget du jour 23,3 → 33,3 % (recalculé) | ok | vu au banc |
| Extérieur | sans taux, puis 24,5 | message et Poser grisé, puis +196 € | ok | vu au banc |
| Poser (payée, 2 remplacements) | Poser | `POST /schedule` du remplaçant ; extérieur au cockpit ; flash | ok | vu au banc |
| Ligne de la semaine | lire | « Maladie du lun 7 au dim 13 · 48 h payées, 758 € », « → Lucas remplace », « À remplacer » | ok | vu au banc, `captures/2-semaine-absences.png` |
| Badge « À remplacer » | lire | `tag-warn` sur chaque service | design | code `equipe.js:1876`, D4 |
| Prolongation (deuxième certificat) | 14 → 20/12 | jours comptés 1 à 7 : 126 €/jour (100 %) au lieu de 85,88 % ; au-delà de 30 jours la mutuelle n'arrive jamais | bug | vu au banc, B1 |
| Maladie de 31 jours | Emma, 07/12 → 06/01 | 31e jour « Malade · mutuelle », 0 € | ok | vu au banc |
| Plus de 31 jours | au 08/01 | « une absence se pose sur 31 jours au plus d'un coup » | ok | vu au banc |
| Non payée | Lucas le 08/12 | `DELETE /schedule/26120862` ; « 7 h non payées » | ok | vu au banc |
| Annuler une non payée | « Lucas travaille : annuler » | `confirm` natif, `POST /schedule` du service rendu | ok | vu au banc |
| Annuler avec remplaçant | « retirer aussi son remplaçant » | `confirm` natif, `DELETE /schedule/900000001` | ok | vu au banc |
| Fermer d'un clic sur le voile | motif et remplaçants saisis | la fenêtre se ferme, la saisie est perdue | bug | code `equipe.js:2107`, B13 |
| Texte « L'absence de Emma » | lire | pas d'élision | bug | vu au banc, B17 |
| Payée sans compte du magasin | cp Emma | posée, 0 écriture au panel (fix 04/12) | ok | vu au banc |
| Remplaçant sans compte du magasin | Poser | « TF Buddy n'ouvre les écritures du planning qu'au compte du magasin… Connecter » ; 0 écriture | ok | vu au banc, `captures/2-absence-sans-jeton.png` |

## 10. Planning › Options

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Fenêtre Options | ouvrir | 5 interrupteurs | ok | vu au banc, `captures/2-options.png` |
| Assistant, recopie, matrice, tâches, coupés | allumer chacun | gardé (`panel_equipe_options`), menus apparus | ok | vu au banc |
| Horaires coupés | coupure 1,5 h | gardé 1,5 | ok | vu au banc |
| Option éteinte | route du chiffre, magasin 2 | 403 `motif: option` | ok | vu au banc |
| Badge « test » du Shift maker | lire | badge | design | vu au banc, D4 |

## 11. Planning › Assistant de la semaine

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| 1 Partir de quoi | trois cartes | semaine passée (36 services, 240 h), matrice, vide | ok | vu au banc |
| 2 Qui adapter | Camille « Absent·e » | « Absents, rien n'est créé » : son coût payé sort du budget ; la semaine passe à 16,3 % « dans la cible » | bug | vu au banc, B2, `captures/2-assistant-chiffre.png` |
| 2 À revoir | une personne | sa fenêtre s'ouvre après la création | ok | vu au banc |
| 3 Le chiffre | lire | « 8,5 h encore possibles », coût moyen 9,07 €/h, heures à 0 €/h comprises | bug | vu au banc, B6 |
| 3 Le chiffre N-1 | route au banc | « pas de N-1 », coefficient 1 : repli sur le budget du mois | ok | vu au banc |
| 3 Route du chiffre : bornes | du = mardi, 2030, abc | 422 | ok | vu au banc |
| 3 Propositions | cocher, décocher | barres et total recalculés | ok | vu au banc |
| 4 Temps morts : la liste | ouvrir | tâches sans heure, durée, jours | ok | vu au banc |
| 4 Temps morts : pose dans un creux | | « aucun creux assez long » : le banc n'a pas de tickets | pas testé | banc sans tickets |
| 5 Vérifier et créer | Créer | 30 services créés au banc | ok | vu au banc |
| Fermer en cours | × | `confirm` natif | design | code `equipe.js:2200`, D3 |
| Mobile | 390 × 844 | les cartes de l'étape 1 sont coupées à droite | bug | vu au banc, B16 |

## 12. Planning › Recopie, matrice A B C D, shift maker

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Recopier la semaine passée | semaine du 21/12 | 29 services, écartés nommés | ok | vu au banc |
| Matrice : enregistrer | M 06:00–13:00 | gardée | ok | vu au banc, `captures/2-matrice.png` |
| Matrice : créneau invalide | matin de 06:00 à 05:00 | « matrice : deux créneaux (HH:MM, par 5 minutes), une semaine de référence… » : sans dire lequel | bug | vu au banc, B10 |
| Matrice : revenir à celle de départ | clic | `POST {depart:true}` aussitôt, la matrice gardée est écrasée ; la fenêtre offre encore « Annuler » | bug | vu au banc, B7 |
| Shift maker | semaine du 28/12 | 5 services | ok | vu au banc |
| Roulement : lettre | Camille → B | gardé | ok | vu au banc |
| Erreur de base (matrice, roulement) | code | le message SQL part à l'écran | bug | code `equipe.php:1529, 1559`, B14 |

## 13. Sans compte du magasin, autre magasin, adresses non bornées

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Sans jeton : postes, fiche, service | essayer | « TF Buddy n'ouvre … qu'au compte du magasin… Connecter » ; rien écrit | ok | vu au banc |
| Sans jeton : Nouvelle personne | ouvrir | refus et lien Connecter | ok | vu au banc |
| Jeton d'un autre magasin : postes | Enregistrer | « Le compte TF Buddy connecté est celui d'un autre magasin » ; 0 écriture | ok | vu au banc |
| Expiration du jeton | `magasinExpire` | le jeton est oublié, la page le dit | ok | vu au banc, code `tfb-magasin.js:197` |
| `du` des routes planning, retirer, tâches | code | aucune borne de date | bug | code `equipe.php:1025, 1095`, B15 |

## 14. Mobile 390 × 844

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Responsabilités | ouvrir | rien ne déborde | ok | vu au banc |
| Planning semaine | ouvrir | rien ne déborde, résumé lisible | ok | vu au banc |
| Fenêtre d'un service | toucher | tient dans l'écran | ok | vu au banc |
| Fenêtre d'absence | ouvrir | cartes « Pourquoi » coupées à droite (« Co… pay… ») ; bouton au-dessus de la barre du bas | bug | vu au banc, B16, `captures/2-mobile-absence.png` |
| Fiche | ouvrir | rien ne déborde | ok | vu au banc |

## 15. Primes (onglet, `primes*.php`, `grands_prix.php`, `motivation.php`)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Onglet Primes | ouvrir en ligne | « Où en sont tes vendeuses », Toutes / Celles du magasin, Mois / Année, mois en cours | ok | vu en réel |
| Lecture des fiches | attendre | « Lecture… » encore à 6 s au premier passage ; la route répond en 0,45 s ensuite | pas testé | vu en réel (temps non reproduit) |
| Filtres et mois | | non essayés au bout | pas testé | lecture lente, données réelles |
| Envoi de l'affiche | code | adresses masquées, seule l'équipe du magasin | ok | code `primes_fiches.php:104-130` |
| Grands prix, motivation | tests | 32 ok | ok | test |
| Calcul des primes | tests | 305 ok | ok | test |

## 16. App employés (`/employee`, `planning_moi.php`, `profil_employe.php`, `planning_sync.php`)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| App `/employee` | | non ouverte : elle parle par défaut au vrai TF Buddy | pas testé | règle 2 |
| Mon planning | tests | 37 ok (absences, langues, fenêtre de 62 jours) | ok | test |
| Mon profil | tests | 67 ok (chiffré, PIN au panel, 422) | ok | test |
| Profil vu du cockpit | code | `GET /ventes/equipe/profil?emp=&voir=1` et `/carte` : `emp` seul, aucun contrôle du magasin | bug | code `profil_employe.php:498-523`, B4 |
| Employés relus, pointages | tests | 15 ok, 25 ok | ok | test |
| Synchro du planning | code | DELETE de la fenêtre puis INSERT, sans transaction ; un magasin inactif perd sa fenêtre | bug | code `planning_sync.php:45, 118`, B18 |

## 17. Tablette (`/tablette`)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Objectifs | GET en ligne, magasin 3 | 200 en 0,7 s ; `ca`, `venteAdd` semaine et mois ; aucune donnée de personne | ok | vu en réel |
| Book | GET en ligne, magasin 3 | 200 en 0,6 s ; 9 catégories, 126 produits, manques comptés | ok | vu en réel |
| Remarques | code | sans `shop`, tout le réseau (connu, 29/11) | ok | code `tablette_remarques.php:116` |
| Écran de la tablette | | appli compilée (`p/public/tablette`, sources hors dépôt) ; identité des tablettes non touchée | pas testé | hors dépôt |
| Photos (POST) | | écriture | pas testé | lecture seule en ligne |

## Bugs

### B1 · Une prolongation de maladie recompte le salaire garanti depuis le premier jour — bloquant
- Où : `equipe_absences.php:192` (`$payeeLe` sur le `du` de la demande) et `:300` (`$c['du']`) ; écran `equipe.js:2008` (`jourDe(J.date, A.du)`).
- Reproduire : Camille, statut ouvrier ; maladie du 07 au 13/12, puis un deuxième certificat du 14 au 20/12.
- Constaté : la deuxième semaine coûte 126 € par jour (100 %), 758 € au lieu de 651 € (85,88 %). Une maladie posée en deux demandes de 31 jours n'arrive jamais à la mutuelle. Vu au banc.
- Attendu : le jour de maladie compte depuis le début de l'incapacité (la suite d'une absence collée à la précédente).
- Correction proposée : à la pose, chercher une maladie de la même personne qui finit la veille (ou dans les 14 jours, rechute) et garder son `periode_du` ; l'écran lit le même début.

### B2 · L'assistant : une personne « Absent·e » sort son coût payé du budget — bloquant
- Où : `equipe.js:1043` (`asRetenus` écarte les absents), `:1215` (texte de l'étape 2).
- Reproduire : assistant de la semaine du 14/12, étape 2, Camille « Absent·e ».
- Constaté : « Absents, rien n'est créé » ; la semaine passe de 240 h à 192 h et à 16,3 % « dans la cible ». Son congé payé ou sa maladie ne coûte plus rien. Et sans service, l'absence ne peut plus se poser ensuite (« Une absence se pose sur ses services »). Vu au banc.
- Attendu : la règle du 27/11 (`p/CLAUDE.md:28`) : une absence payée garde son coût.
- Correction proposée : créer ses services puis poser l'absence (motif à choisir à l'étape 2), ou compter ses heures payées dans le chiffre de l'étape 3.

### B3 · Fiche › Heures et coût : les absences payées disparaissent — bloquant
- Où : `equipe.js:1529` (`fpMois` lit `C.sv`, qui exclut les services absents, `:141`).
- Reproduire : Camille malade du 14 au 20/12, fiche › Heures et coût.
- Constaté : 160 h et 2 528 € ; semaine du 14 « — ». La vue Mois dit 208 h et 3 286 €. Vu au banc (`captures/2-fiche-heures-cout.png`).
- Attendu : les heures payées de l'absence dans les heures et le coût du mois.
- Correction proposée : ajouter `C.abs` de la personne (heures × part) à `fpMois`.

### B4 · Profil de l'employé : numéro national, IBAN et carte d'identité lus sans contrôle du magasin — bloquant (dès que l'accès est refermé)
- Où : `profil_employe.php:498-507` (`ep_profil_equipe`) et `:510-523` (`ep_profil_carte`) ; garde vide `p/src/api_module.php:55-56`.
- Reproduire : en accès « console », une session du magasin 3 appelle `/ventes/equipe/profil?emp=<employé d'un autre magasin>&voir=1`.
- Constaté : la route ne prend que `emp` ; la garde du magasin (`shared/src/acces.php`) ne voit aucun `shop`. Code. En accès ouvert, la fuite est déjà connue et décidée (29/11) ; ce manque-ci ne l'est pas.
- Attendu : la fiche d'un employé du magasin de la session seulement.
- Correction proposée : exiger `shop`, vérifier `profilShop($emp)` (`:354`) contre lui.

### B5 · « Retirer de l'horaire de la semaine » supprime aussi les services passés — majeur
- Où : `equipe.php:1025` (`range(0, 6)`, sans filtre de date).
- Reproduire : samedi 05/12, service de Camille, « Retirer de l'horaire de la semaine ».
- Constaté : 6 DELETE, du lundi 30/11 au samedi : les heures travaillées, leur coût et leurs primes s'effacent. Vu au banc.
- Attendu : seuls les services à venir (ou le choix explicite).
- Correction proposée : ne garder que `date >= aujourd'hui`, et le dire dans la confirmation.

### B6 · Le levier du budget compte les heures à 0 €/h dans le coût moyen — majeur
- Où : `equipe.js:441` (`moy = (o.cout − cA) / o.h`) et `:1060` (assistant).
- Reproduire : semaine du 30/11 ; franchisé 48 h et stage à 0 €/h.
- Constaté : « −65,5 h pour revenir à 17 % au coût moyen de 10,42 €/h » ; l'assistant « 9,07 €/h ». Retirer ces heures aux personnes payées (environ 15,40 €/h) suffit avec environ 44 h. Vu au banc, recalcul.
- Attendu : le coût moyen des heures payées, celles qu'on peut retirer.
- Correction proposée : diviser par les heures des personnes au taux > 0 (hors franchisé), et le dire.

### B7 · « Revenir à la matrice de départ » écrase la matrice sans confirmer — majeur
- Où : `equipe.js:1471-1474` (`enregistrerMatrice(true)` envoie `{depart:true}`) ; `equipe.php:1518`.
- Reproduire : matrice enregistrée, puis « Revenir à la matrice de départ ».
- Constaté : la matrice gardée devient M 07:00–14:00, P 12:30–18:30 aussitôt ; la fenêtre propose encore « Annuler », qui n'annule rien. Vu au banc.
- Attendu : remettre les valeurs de départ dans la fenêtre ; Enregistrer ou Annuler décide.
- Correction proposée : remplir `x.m` avec la matrice de départ sans appel au serveur.

### B8 · Nom et nom affiché vidés envoyés à TF Buddy — mineur
- Où : `equipe_fiche.php:175` (seul le prénom est contrôlé).
- Constaté : `PATCH /employees/61 {display_name:""}` accepté ; la caisse et le planning imprimé n'ont plus de nom. Vu au banc.
- Attendu : nom affiché obligatoire (ou recalculé « Prénom N. »).
- Correction proposée : refuser vide, comme le prénom.

### B9 · « la semaine n'est pas lue ici » quand la semaine est lue mais sans CA — mineur
- Où : `equipe.js:890`.
- Constaté : semaine chargée, objectifs absents : le texte dit que la semaine n'est pas lue. Vu au banc.
- Correction proposée : « pas de CA prévu cette semaine ».

### B10 · Matrice : un créneau invalide donne un message général — mineur
- Où : `equipe.php:1518` (contrôle de la matrice).
- Constaté : matin de 06:00 à 05:00 : « La matrice n'est pas enregistrée : matrice : deux créneaux (HH:MM, par 5 minutes)… », la règle entière, pas le créneau fautif. Vu au banc.
- Correction proposée : nommer la lettre et le moment.

### B11 · Nouvelle personne avec le compte d'un autre magasin : message général — mineur
- Où : `personnel.js:93` (`F.msg = ''` sur un refus).
- Constaté : « ne crée une personne qu'avec le compte du magasin » au lieu de « Le compte connecté est celui d'un autre magasin ». Vu au banc.
- Correction proposée : garder le texte du refus du serveur.

### B12 · Statut employé / ouvrier : message périmé dans la fiche — mineur
- Où : `equipe.js:2082` (`choisirStatut`, flash rendu derrière la fiche).
- Constaté : la fiche affiche « Enregistré dans TF Buddy. » (le message d'avant) ; le statut est gardé au cockpit, et sa confirmation s'affiche sous le voile de la fiche. Vu au banc.
- Correction proposée : le message dans `.eqp-fp-corps` : « Statut gardé au cockpit ».

### B13 · Fenêtre d'absence : un clic sur le voile ferme sans prévenir — mineur
- Où : `equipe.js:2107`.
- Constaté : motif, remplaçants et taux saisis se perdent d'un clic à côté. Code.
- Correction proposée : demander si quelque chose est saisi, ou ne fermer qu'avec Fermer.

### B14 · Le message SQL part à l'écran (matrice, roulement) — mineur
- Où : `equipe.php:1529, 1559` (`$e->getMessage()`).
- Correction proposée : un message fixe ; le détail au journal.

### B15 · Dates des routes du planning sans borne — mineur
- Où : `equipe.php:1025, 1095` et suivantes (`du` lu sans limite).
- Constaté : un `du` en 2099 lit ou retire une semaine lointaine. Code.
- Correction proposée : la borne d'un an des autres routes (`equipe_chiffre.php`).

### B16 · Mobile : les cartes de la fenêtre d'absence et de l'assistant débordent — mineur
- Où : `equipe.css:876` (deux colonnes sous 860 px) ; cartes de l'assistant.
- Constaté : à 390 px, « Congé payé » et « Absence non payée » coupés à droite ; carte de la semaine passée coupée. Vu au banc (`captures/2-mobile-absence.png`).
- Correction proposée : une colonne sous 480 px.

### B17 · « L'absence de Emma » — mineur
- Où : `equipe.js:2036`.
- Correction proposée : élider devant une voyelle (« d'Emma »).

### B18 · Synchro du planning : fenêtre effacée puis réécrite sans transaction — mineur
- Où : `planning_sync.php:118` (DELETE de tous les magasins), `:45` (lecture des seuls magasins actifs).
- Constaté : un arrêt entre les deux laisse la fenêtre vide ; un magasin inactif perd ses services de la fenêtre. Code.
- Correction proposée : transaction, et DELETE limité aux magasins relus.

## Design system

### D1 · Paliers du budget en aplat plein — §7.13 (`docs/DESIGN_SYSTEM.md:567`)
- Où : `equipe.css:94-96` (`.eqp-m-orange`, `-rouge`, `-noir`).
- Constaté : fond noir ou rouge plein, texte blanc (mesuré rgb(28,26,23)) ; `captures/2-absence-maladie.png`, colonne « Budget du jour ».
- Attendu : « une case au fond teinté de son état, jamais un aplat plein en blanc ».

### D2 · Bulle du budget et « trop court » en aplat plein — §7.13
- Où : `equipe.css:376` (`.eqp-fo-bul`), `:407` (`.eqp-fo-res .tag-r`).
- Attendu : fond teinté.

### D3 · Confirmations natives du navigateur — §7.11
- Où : `equipe.js:770, 827, 2075, 2186, 2200, 2216` (`window.confirm`).
- Attendu : la fenêtre `.confirm` du design system.

### D4 · Badges — §7.9 et règle de Sam (pas de badges)
- Où : KPI « à compléter » (`tag-warn`), « test » du Shift maker, « À remplacer » (`equipe.js:1876`) sur chaque service absent.
- Attendu : un mot dans la ligne, une puce neutre au plus.

### D5 · Plusieurs boutons primaires — §7.4
- Où : Planning (« Ajouter un service » et « Lancer l'assistant » dans la semaine vide) ; panneau de la personne (« Fiche complète »).
- Attendu : un primaire par zone.

### D6 · Échap ne ferme pas la fiche ni les fenêtres du planning — §7.11
- Où : `equipe.js` `brancher` (`:2110-2227`), alors que `personnel.js` le fait.
- Constaté : Échap sur la fiche : rien. Vu au banc.

### D7 · Graisse 700 dans l'assistant — §4.3
- Où : `equipe.css:465` (`.eqp-as-t>span.s`).
- Constaté : règle présente ; pas relevée par le contrôle des graisses au banc. Code.

## Améliorations

### A1 · Le taux horaire dans Nouvelle personne — effort petit
- Pourquoi : sans taux, la personne coûte 0 au planning jusqu'à ce qu'on rouvre sa fiche ; le budget est faux en attendant.
- Quoi : un champ facultatif, envoyé avec la création.

### A2 · Le filtre secteur qui filtre aussi les lignes — effort petit
- Pourquoi : « Pâtisserie » garde les 6 personnes, dont celles sans poste de pâtisserie.
- Quoi : ne garder que les personnes du secteur (ou le proposer).

### A3 · Le focus sur le prénom à l'ouverture de Nouvelle personne — effort petit
- Quoi : `focus()` du premier champ, comme les autres fenêtres de `personnel.js`.

### A4 · « Connecter » quand les niveaux ne se lisent pas sans compte du magasin — effort petit
- Quoi : le même lien que les autres refus (`lienConnecter`).

### A5 · Une prolongation proposée dans la fenêtre d'absence — effort moyen
- Pourquoi : B1 ; le cas courant (deuxième certificat) doit être un geste.
- Quoi : « suite de la maladie du … » quand une maladie finit la veille.

### A6 · L'assistant qui pose les absences payées — effort moyen
- Pourquoi : B2 ; c'est le moment où le franchisé sait qui est en congé.
- Quoi : à l'étape 2, « Absent·e » demande le motif ; l'étape 5 crée les services et pose l'absence.

## Pas testé

- App employés `/employee` : son API par défaut est le vrai TF Buddy (règle 2) ; seulement les tests et le code.
- Écran de la tablette : appli compilée, sources hors dépôt ; GET de ses routes seulement. Photos (POST) : écriture.
- Onglet Primes au bout (filtres, année) : données réelles, lecture lente au premier passage.
- Glisser au doigt sur la vue Jour (mobile).
- Écritures réelles de TF Buddy (`/schedule`, `/employees`, `/workstations`, `/positions`, `/evaluations`) : au banc seulement.
- Chiffre N-1 avec des ventes, et la pose des tâches dans un creux : le banc n'a ni historique ni tickets (replis vérifiés).
- À vérifier, non comptés : la recherche qui perdrait le focus au rendu d'un flash ; le coût d'une section de la vue Mois sans les absences payées alors que les lignes les comptent ; les parts ouvrier (85,88 %, 25,88 %) du planning face au Résultat, qui lit les services à 100 %.

## Tests existants

- `php p/bin/tests_equipe.php` → 300 ok, 0 KO
- `php p/bin/tests_equipe_chiffre.php` → 29 ok, 0 KO
- `php p/bin/tests_personnel.php` → 100 ok, 0 KO
- `php p/bin/tests_primes.php` → 305 ok, 0 KO
- `php p/bin/tests_planning_moi.php` → 37 ok, 0 KO
- `php p/bin/tests_grands_prix.php` → 32 ok, 0 KO
- `php p/bin/tests_employes_relus.php` → 15 ok, 0 KO
- `php p/bin/tests_pointages.php` → 25 ok, 0 KO
- `php p/bin/tests_profil.php` → 67 ok, 0 KO
- `php p/bin/tests_temps_morts.php` → 27 ok, 0 KO
- `php shared/bin/tests_noms_globaux.php` → 340 fichiers, aucune en double
- `php shared/bin/test_chargement.php` → tous les points d'entrée se chargent
- `node --check` sur `equipe.js` et `personnel.js` → ok

Base de test `cockpit_test_p2` pour les tests qui demandent `COCKPIT_DB_NAME`. Aucun de ces tests ne couvre B1, B2, B3, B5 ni B6.
