# Audit complet · part 3 · Les chiffres (05/12/2026)

Rapports (sept onglets, PDF et CSV, pages de transfert), Trésorerie avec Frais et Redevances, Semaine, Mois, Année,
Opérationnel, Analyse et `/resultat-mobile`, essayés dans le vrai dashboard (site assemblé, port 8630) piloté par
Playwright à 1440×940 et 390×844. Rapports, Frais, Redevances et le compte du magasin vont au banc (port 8530, base de
test `cockpit_test_p3`, données fictives) ; tout le reste rend 404 dans les captures du dépôt. Les chiffres réels sont lus
en GET sur le cockpit en ligne (magasin 3 surtout, environ 110 GET, toute écriture bloquée en 403 avant de partir), puis
comparés au centime entre Semaine, Mois, Rapports, Efficacité, Opérationnel, Analyse et le PDF du mois. Captures du dépôt :
banc seulement, prénoms de l'enseigne masqués ; captures réelles dans le dossier de travail.

## Le compte

| Fonctions essayées | ok | bug | design | amélioration | pas testé |
|---|---|---|---|---|---|
| 130 | 102 | 18 | 6 | 0 | 4 |

Bugs : bloquants 4 (B1, B2, B3, B5) · majeurs 1 (B4) · mineurs 5 (B6 à B10). Ce sont 10 bugs distincts, cités sur 18
lignes. Design : 4 écarts (D1 à D4), cités sur 6 lignes. Améliorations : 5 propositions (A1 à A5), hors tableaux.

## 1. Rapports › Jour

Capture : `captures/3-rapports-jour.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouverture sur aujourd'hui (Bruxelles) | Ouvrir l'onglet | Samedi 5 décembre ; `AUJ()` en Europe/Brussels | ok | vu au banc, code p/public/dashboard/rapports.js:51 |
| Phrase de synthèse | Lire | « 3 083,52 € de ventes après corrections… 2 corrections, 1 annulée : -11,10 € » | ok | vu au banc |
| Tableau des corrections (brut, TVA, net) | Lire | 3 094,62 − 11,90 + 0,80 = 3 083,52 ; TVA et net du rapport seuls | ok | vu au banc |
| TVA du jour lue dans le CSV (correctif du 04/12, bloquant 3) | GET réel 03/12, magasin 3 | 2 938,16 € TTC, TVA 169,76 €, net 2 768,40 € (5,78 %), `tvaDe: rapport` | ok | vu en réel |
| Par mode de remboursement | Lire | Espèces −6,34, Carte −4,76, total −11,10 | ok | vu au banc |
| Jour d'avant ‹ | Clic | 4 décembre, `rj=2026-12-04` dans l'adresse (décision 04) | ok | vu au banc |
| Jour d'après › | Clic, puis à aujourd'hui | Revient au 5 ; › inactif aujourd'hui | ok | vu au banc |
| Champ date, jour passé | 2026-12-01 | Rapport du 1er décembre | ok | vu au banc |
| Champ date, jour futur tapé | 2026-12-09 | Le champ garde le 09/12, la page reste au 5, aucun message | bug | vu au banc (B7) |
| Rapport du jour (PDF) | Clic | Aperçu commun, nom `Rapport-du-jour_2026-12-01.pdf` | ok | vu au banc |
| Ventes (CSV) | Clic | `Ventes-2026-12-01.csv` téléchargé | ok | vu au banc |
| Flux de caisse (CSV) | Clic | `Flux-de-caisse-2026-12-01.csv` téléchargé | ok | vu au banc |
| ancien format | Lecture du code | Type `jour-pdf-ancien`, même aperçu | ok | code p/src/rapports_tfb.php (rptFichierDe) |
| Lien « Voir les corrections faites ce jour-là » (décision 03) | Clic | Seulement s'il y en a ; mène à Caisse › Corrections | ok | vu au banc |
| Gras dans la phrase de synthèse | Lire | Montant en `<b>` dans une phrase | design | code p/public/dashboard/rapports.js:197 (D1) |
| Signes des montants | Lire | « -11,10 € » (trait d'union) et « + 0,80 € » (espace) | design | vu au banc (D4) |

## 2. Rapports › Mois (avec le PDF et les pages de transfert)

Captures : `captures/3-rapports-mois.png`, `captures/3-rapports-mois-csv-refus.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Mois en cours et mois d'avant ‹ › | Clics | Décembre puis novembre, `rm=2026-11` ; › inactif au mois courant | ok | vu au banc |
| Brut avant / après corrections (réel, magasin 3, 11/2026) | GET | 65 824,46 € → −61,10 € (3, Espèces) → 65 763,36 € ; égal au PDF et au 04/12 | ok | vu en réel |
| TVA du mois masquée (`tvaSans: mois`, correctif du 04/12) | GET | TVA et net absents, renvoi au PDF | ok | vu en réel |
| Corrections faites plus tard (lecture au compte du magasin) | Clic « voir » | 3 corrections, KOR/2026/880 à 882, effet −10,40 € ; lien Caisse (décision 01) | ok | vu au banc |
| Refus sans compte du magasin | GET réel | `pourquoi.tard.refus: true`, l'écran le dit | ok | vu en réel |
| Factures reportées entrantes / sortantes | Lire | Réel : 47 tickets, 6 189,57 € entrants ; banc : une ligne par mois de ventes | ok | vu en réel, vu au banc |
| Ventes (CSV) d'un mois que TF Buddy ne rend pas | Septembre 2026, clic | « TF Buddy met trop de temps à rendre ce fichier, réessayez. » (504) | ok | vu au banc |
| Champ mois futur tapé | 2027-01 | Le champ garde 2027-01, la page reste en septembre, l'ancien message reste | bug | vu au banc (B7) |
| Rapport du mois (PDF) réel | GET 11/2026 | 16 pages, 232 Ko, `Rapport-du-mois_2026-11.pdf` | ok | vu en réel |
| Pages « Document de transfert » refaites | Même PDF | Pas refaites (pas d'en-tête `X-Document: refait`) : le total « 5 824.73 » a une espace de milliers | bug | vu en réel, test local (B4) |
| Contrôle des pages de transfert, au centime | Texte réel relu avec virgules | 259 lignes = 5 824,73 HT, 364,84 TVA, 6 189,57 TTC ; 26 factures, 47 tickets = JSON | ok | test local sur le PDF réel |
| Regroupement facture × vente × taux | Même texte | 259 lignes → 60 | ok | test local |
| Polices du PDF réel | `pdffonts` | Helvetica et FreeSerif de TCPDF : pages de TF Buddy telles quelles | pas testé | vu en réel (gabarit refait non atteint, B4) |

## 3. Rapports › Période

Capture : `captures/3-rapports-periode.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Raccourci « Ce mois-ci » | Clic | 1er au 5 décembre | ok | vu au banc |
| Raccourci « Le mois d'avant » | Clic | 1er au 30 novembre | ok | vu au banc |
| Raccourci « Les 7 derniers jours » | Clic | 29 novembre au 5 décembre | ok | vu au banc |
| Raccourci « Cette année » | Clic | 1er janvier au 5 décembre | ok | vu au banc |
| Du après au | 20/11 → 10/11 | « La date de début vient après celle de fin. », boutons retirés | ok | vu au banc |
| Plus de 366 jours | 01/01/2025 → 30/11/2026 | « Une période d'au plus 366 jours. » | ok | vu au banc |
| Fin dans le futur | 01/12 → 31/12/2026 | « La période ne peut pas finir dans le futur. » | ok | vu au banc |
| Février bissextile | 01/02/2024 → 29/02/2024 | Accepté, 29 jours | ok | vu au banc |
| Flux de caisse (CSV) | Clic | `Flux-de-caisse-2024-02-01-2024-02-29.csv` | ok | vu au banc |
| Répartition des flux (CSV) | Clic | `Flux-de-caisse-eclate-2024-02-01-2024-02-29.csv` | ok | vu au banc |

## 4. Rapports › Ventes et marge

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Quatre raccourcis et deux dates | Mêmes essais que Période | Mêmes bornes et messages | ok | vu au banc |
| CSV | Clic | `Ventes-et-marge-2026-12-01-2026-12-05.csv` | ok | vu au banc |
| PDF | Clic | Aperçu commun ouvert | ok | vu au banc |

## 5. Rapports › Efficacité

Capture : `captures/3-rapports-efficacite.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Tableau mois par mois (11 colonnes, total) | Ouvrir | Janvier → décembre, décembre « en cours » sans écart N-1 | ok | vu au banc |
| CA du mois réel, magasin 3, 11/2026 | GET | 65 763,36 € = Rapports après corrections ; 4 429 tickets | ok | vu en réel |
| N-1 mois par mois | Lire | Même mois un an plus tôt (`monthly-summary` décalé de 12 mois) | ok | code p/src/rapports_tfb.php:462 |
| Raccourcis « Cette année », « Ce trimestre » ; « 12 mois » retiré en décembre | Clics | Bornes justes, pas de doublon | ok | vu au banc |
| Plus de 24 mois | 2024-11 → 2026-12 | « Une période d'au plus 24 mois. » | ok | vu au banc |
| Fin dans le futur | → 2027-02 | « La période ne peut pas finir dans le futur. » | ok | vu au banc |
| Valorisation | Lire | 210 834 € = CA annuel TTC × marge nette sur HT × 4,5 ; HT tiré de la TVA fausse du résumé | bug | vu au banc, code p/src/rapports_tfb.php:416, :443 (B9) |
| Valorisation sans trois mois connus | GET réel | « trois mois complets au moins… » | ok | vu en réel |
| Gras dans la phrase de synthèse | Lire | `<b>` sur le CA | design | code p/public/dashboard/rapports.js:380 (D1) |

## 6. Rapports › Objectifs

Capture : `captures/3-rapports-objectifs.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Mesures du magasin et du réseau, niveaux | Lire | Niveaux justes face aux seuils (12,40 € « moyen » pour ≥ 12,00 ; 39,6 % « atteint » pour ≤ 40) | ok | vu au banc |
| Mois d'avant ‹, › inactif au mois courant | Clic | Novembre ; › inactif en décembre | ok | vu au banc |
| CSV | Clic | `Objectifs-Gosselies-2026-12.csv` | ok | vu au banc |
| PDF | Lecture du code | Composé par doc_magasin, « Lus le … » à l'heure du serveur | ok | code p/src/rapports_tfb.php (rptDocObjectifs) |
| Refus sans compte du magasin | Lecture | Texte propre aux objectifs, lien de connexion | ok | code p/public/dashboard/rapports.js:131 |

## 7. Rapports › Réseau

Capture : `captures/3-rapports-reseau.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Mesures du réseau, sans nom ni chiffre des autres magasins | Ouvrir | Rangs seuls, aucune autre enseigne | ok | vu au banc |
| Mois d'avant ‹ | Clic | Novembre relu | ok | vu au banc |
| Données insuffisantes (422) | Lecture | « insuffisant » dit | ok | code p/src/rapports_tfb.php (rptReseauMesure) |

## 8. Les chiffres croisés : Semaine, Mois, Année, Opérationnel, Analyse, Rapports

Réel, magasin 3 sauf mention. Z = rapport du jour de TF Buddy.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| CA du 03/12 : Opérationnel, Semaine, résultat mobile | GET | 3 137,30 € (147 tickets) | bug | vu en réel (B1) |
| CA du 03/12 : Rapport du jour, Analyse | GET | 2 938,16 € ; l'Analyse est corrigée depuis le 04/12 | ok | vu en réel |
| CA de novembre : Mois, Année, résultat mobile | GET et écran | 66 005,85 € (« 66 006 € ») | bug | vu en réel (B1) |
| CA de novembre : Rapports avant corrections, `/ventes/stats` | GET | 65 824,46 € (= PDF du mois) | ok | vu en réel |
| CA de novembre : Rapports après corrections, Efficacité | GET | 65 763,36 € | ok | vu en réel |
| CA de novembre : Analyse (somme des 30 jours) | GET | 66 216,86 € (23 jours diffèrent de la Semaine, de −44,70 à +34,84 €) | bug | vu en réel (B1) |
| Corbais et Halle, novembre | GET | Corbais 163 396,53 € contre 163 291,22 € au PDF ; Halle 60 018,17 € = PDF | bug | vu en réel (B1) |
| Tickets de novembre | GET | 4 429 partout | ok | vu en réel |
| Semaine 23-29/11 : vue Semaine = série S12 | GET | 15 021,25 €, 1 061 tickets des deux côtés | ok | vu en réel |
| Somme des jours = total du mois | Calcul | Σ 30 jours = 66 005,85 € ; Σ tickets = 4 429 | ok | vu en réel |
| N-1 d'une semaine à 364 jours | S48 2026 | Face à la semaine du 24/11/2025 | ok | vu en réel |
| N-1 d'un mois (mois civil) | Novembre | Face au 1er-30/11/2025 | ok | vu en réel |
| Profils du budget à 364 et 728 jours | Lecture | `trBudgetJours` | ok | code p/src/tresorerie.php, test |
| Part de TVA du P&L hors TVA | GET 03/12 et novembre | 6,07 % et 6,01 % du TTC, contre 5,78 % (Z) et 5,70 % (PDF) | bug | vu en réel (B2) |
| HT du mois = CA × (1 − part de TVA du jour) | Calcul | 62 038,82 € = Σ des `caHt` du mois | ok | vu en réel |
| Fuseau : « aujourd'hui » du dashboard | Lecture | `new Date().toISOString()` : date UTC | bug | code p/public/dashboard/dashboard.js:71 (B6) |
| Fuseau : Rapports, résultat mobile, serveur | Lecture | Bruxelles (Intl, décalage local) ; serveur en +01:00 (`cache.le`) | ok | code p/public/dashboard/rapports.js:51, vu en réel |
| Année : mois, N-1 pointillé, meilleur mois | Écran réel | Novembre 4 429 clients, N-1 4 435, « meilleur mois » | ok | vu en réel |
| Année : comparaison « 2026 vs 2025 » des clients | Écran réel | 45 091 contre 41 306, bornes de 2025 non vérifiées | pas testé | vu en réel |
| Année : clic sur un trimestre | — | Non essayé | pas testé | — |

## 9. Trésorerie › Plan, Fournisseurs, Paiements, Budget, Mode d'emploi

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Lecture du plan (56 semaines, montants TTC) | Écran réel | Du lundi 7/12/2026 au 2/01/2028, point bas, coussin, repères 2027 | ok | vu en réel |
| Saisie d'un montant, enregistrement après 700 ms | « 1 234,56 », écriture bloquée | « Ta dernière saisie n'est pas enregistrée : … Réessayer » | ok | vu en réel |
| Saisie « 1.234,56 » | Écran réel | Le champ affiche « 1 » | bug | vu en réel, code p/public/dashboard/tresorerie.js:52 (B3) |
| Conflit de version (409) et « reprendre » | — | Non atteint à l'écran (écriture réelle interdite) | pas testé | test (tests_tresorerie 73 ok) |
| Limites du plan (15 fournisseurs, 50 paiements, 600 000 octets) | Lecture | Refus 400 au serveur | ok | test |
| Accès : magasin du corps contrôlé | Lecture | `acces.php` lit `shop` du corps | ok | code shared/src/acces.php |

## 10. Trésorerie › Frais

Captures : `captures/3-frais.png`, `captures/3-frais-ajout.png`, `captures/3-frais-montant-belge.png` (B3 et A1),
`captures/3-frais-lignes.png` (la ligne modifiée à 2,45 €, B3).

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Lecture du mois (postes, lignes, total) | Ouvrir | 2 postes, 2 750,00 € ; jamais la ligne du magasin 5 (leurre) | ok | vu au banc |
| TVA comprise ? Oui, taux 21 % puis 6 % | Clics | 2 400 → 1 983,47 puis 2 264,15 € HT ; corps `{poste, tva, taux}` | ok | vu au banc |
| Total hors TVA et « À corriger » | Lire | 2 614,15 € ; « Comptable : TVA à indiquer » | ok | vu au banc |
| Mois d'avant et d'après | Clics | Novembre ; janvier 2027 (décision 17) | ok | vu au banc |
| Ajouter : libellé, type, montant manquants | Champs vides | « À indiquer : le libellé, le montant, le type. », bouton inactif | ok | vu au banc |
| Ajouter : montant « 1.234,56 » | Saisie | Aperçu « 1,23 € par mois » | bug | vu au banc (B3) |
| Ajouter : montant « 1 234,56 », « 1234.56 » | Saisie | 1 234,56 € | ok | vu au banc |
| Ajouter : montant « -5 », « 0 » | Saisie | « À indiquer : le montant. » | ok | vu au banc |
| Ajouter : un total réparti sur 12 mois | 1 000 € | 83,33 € par mois, le dernier 83,37 € | ok | vu au banc |
| Ajouter : jour 31, jour 32 | Saisie | 31 accepté ; 32 « le jour (1 à 31) » | ok | vu au banc |
| Ajouter : années proposées | Lire | 2026 et 2027 | ok | vu au banc |
| Ajouter : envoi après confirmation | Novembre → décembre, TTC 21 % | « créé au panel pour 2 mois » ; corps juste | ok | vu au banc |
| Ajouter et Annuler : compte utilisé | Lecture | Compte du cockpit (`PanelApi::requete`), pas celui du magasin | bug | code p/src/frais.php:421, :480 (B5) |
| Annuler cet ajout | Clic, confirmation | Lignes supprimées, résultat affiché | ok | vu au banc |
| Modifier une ligne : « 2.450,00 » | Saisie, Enregistrer | « Frais modifié dans TF Buddy. », ligne à 2,45 € | bug | vu au banc (B3) |
| Modifier : type, date, montant vides | Lecture | Messages « Choisissez le type… », « Indiquez la date… » | ok | code p/public/dashboard/frais.js:80-81 |
| Supprimer une ligne | Clic, confirmation | « Frais supprimé dans TF Buddy. » | ok | vu au banc |
| Copier du mois précédent | Clic, confirmation | 6 copiés, 1 remplacé ; `remplace` envoyé (409 s'il a changé) | ok | vu au banc |
| Texte de la copie | Lire | « Les 1 frais déjà saisis », « à la place des 1 » | bug | vu au banc (B10) |
| Sans compte du magasin | Ouvrir sans jeton | Modifier, Supprimer, Copier cachés ; lien de connexion | ok | vu au banc |
| Fenêtres de confirmation | Lire | `window.confirm` du navigateur | design | code p/public/dashboard/frais.js:87, :93 (D3) |

## 11. Trésorerie › Redevances (ordinateur et téléphone)

Captures : `captures/3-redevances.png`, `captures/3-redevances-fiche-due.png`, `captures/3-redevances-tel.png`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Bandeau de retard et total de l'année | Lire | 2 007,57 € en retard ; 9 560,28 € TTC sur 5 factures (l'annulée exclue, somme juste) | ok | vu au banc |
| Filtres par statut (Toutes, Émise, En retard, Payée, Annulée) | Clics | Listes justes | ok | vu au banc |
| Filtre par paiement | Choix | « Non payée » filtre | ok | vu au banc |
| Échéance « dans 10 jours », « depuis 19 jours » | Lire | Justes le 5/12 | ok | vu au banc |
| Calcul des jours | Lecture | Date UTC | bug | code p/public/dashboard/redevances.js:63 (B6) |
| Fiche : montants, détail, vendeur, destinataire | Ouvrir | Net 1 659,15 + TVA 348,42 = 2 007,57 € ; ligne par ligne juste | ok | vu au banc |
| Titre de la fiche | Lire | « Redevances de octobre 2026 » | bug | vu au banc, code p/public/dashboard/redevances.js:151 (B8) |
| PDF | Clic | Aperçu ; nom `Redevances_RB-202606-0003.pdf` (décision 16) | ok | vu au banc |
| Payer par carte | Clic | Nouvel onglet vers Stripe (bloqué ici), message de retour | ok | vu au banc |
| Vérifier le paiement | Clic | « Paiement reçu : la facture est payée. », Payer retiré, liste à jour | ok | vu au banc |
| Facture annulée | Ouvrir | « rien à payer » | ok | vu au banc |
| Aucun champ secret au navigateur (leurres) | Lecture des réponses | Clé, note interne, identifiants Stripe absents | ok | test (tests_redevances 47 ok) |
| Téléphone 390×844 | Ouvrir | Liste en lecture, un seul « Payer 2 007,57 € par carte », pas de débordement | ok | vu au banc |
| Deux « Payer » primaires sur la liste | Lire | Un `.btn--primary` par facture due | design | vu au banc (D2) |
| Gras dans le bandeau | Lire | `<b>` sur le montant | design | code p/public/dashboard/redevances.js:80 (D1) |

## 12. Résultat mobile (`/resultat-mobile`)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Jour : réseau et magasins | 03/12, réel | 13 571 € réseau ; Gosselies 3 137 € (voir B1) | bug | vu en réel (B1) |
| Tri CA et net | Clics | Ordre juste | ok | vu en réel |
| Ouvrir un magasin | Clic | Détail du magasin | ok | vu en réel |
| Semaine, semaine d'avant | Clics | 30/11-06/12 en cours, puis 23-29/11 | ok | vu en réel |
| Mois de novembre | Ouvrir | 360 242 € réseau, Gosselies 66 006 € ; net 4,2 % du HT | ok | vu en réel |
| Mois suivant au mois courant | Clic | Borné à aujourd'hui | ok | vu en réel |
| Date de l'adresse et date future | Lecture | Bornée à aujourd'hui, date locale | ok | code p/public/resultat-mobile/mobile.js:16-20 |
| Largeur 390 px | Mesure | Aucun débordement ; tri « CA / net » à 26 px de haut | ok | vu en réel |
| Rapports, Mois, Année, Trésorerie, Frais au téléphone | Ouvrir | Retombent sur le jour (choix écrit) | ok | code p/public/dashboard/dashboard.js:8883 |

## Bugs

### B1 · Le chiffre d'affaires d'un jour et d'un mois n'est pas le même partout — bloquant
- Où : Semaine, Mois, Année, Opérationnel et résultat mobile lisent `margin-heatmap` (shared/src/resultat.php:428,
  shared/src/endpoints.php:1352) ; Rapports et Efficacité lisent le rapport et `monthly-summary` ; l'Analyse lit
  `product-category-groups`.
- Reproduire : GET `/exploitation/jour?date=2026-12-03&shop=3` et `/dashboard/rapports/jour?shop=3&date=2026-12-03` ; GET
  `/exploitation/periode?vue=mois&date=2026-11-30`, `/dashboard/rapports/mois?shop=3&mois=2026-11` et
  `/dashboard/analyse/periode?shop=3&du=2026-11-01&au=2026-11-30`.
- Constaté : le 03/12, Gosselies fait 3 137,30 € à l'Opérationnel, à la Semaine et au téléphone, contre 2 938,16 € au
  rapport du jour (Z) et à l'Analyse (+199,14 €, +6,8 %). C'est le chiffre faux que le 04/12 avait trouvé dans l'Analyse.
  Novembre, Gosselies : 66 005,85 € au Mois, contre 65 824,46 € au PDF, 65 763,36 € après corrections et 66 216,86 € à
  l'Analyse. Corbais : 163 396,53 € contre 163 291,22 € au PDF. Les tickets sont égaux partout (4 429).
- Attendu : un même jour et un même mois donnent le même CA TTC sur tous les écrans, celui du rapport de caisse.
- Correction proposée : pour un jour clos, prendre le CA TTC du rapport du jour (`daily-summary`, brut avant
  corrections) et garder `margin-heatmap` pour la marge seule. Le mois est alors la somme des jours, égale au PDF. Écrire
  la source sous le chiffre tant que l'écart reste.

### B2 · Le P&L hors TVA retire une TVA trop haute — bloquant
- Où : la part de TVA du jour vient de `tax_amount_after_discount` des tickets (consultant/src/ventes_pro.php:179,
  shared/src/pnl_ht.php:49-52).
- Reproduire : GET `/exploitation/periode?vue=semaine&date=2026-12-03` (magasin 3, 03/12) et
  `/exploitation/periode?vue=mois&date=2026-11-30`.
- Constaté : TVA du 03/12 = 6,07 % du TTC (190,34 € sur 3 137,30 €), contre 5,78 % au Z (169,76 € sur 2 938,16 €).
  Novembre : 3 967,03 € (6,01 %), contre 3 751,27 € au PDF (5,70 %). C'est le calcul « TTC × taux » de TF Buddy, que le
  04/12 avait retiré des Rapports (bloquant 3). Le HT et le résultat net sont sous-estimés d'environ 0,3 % du CA, soit
  à peu près 210 € en novembre à Gosselies.
- Attendu : TVA = brut × taux ÷ (100 + taux), taux par taux, comme le rapport du jour.
- Correction proposée : recalculer la TVA du ticket depuis le brut et le taux de chaque ligne, ou prendre celle du CSV du
  jour (`rptTvaDuCsv`) pour un jour clos.

### B3 · Un montant écrit « 1.234,56 » devient 1,23 € — bloquant
- Où : p/public/dashboard/frais.js:16 (modifier), p/public/dashboard/dashboard.js:7783 (ajouter un frais),
  p/public/dashboard/tresorerie.js:52-55 (plan). Les trois codes retirent les espaces, puis remplacent la première virgule par
  un point.
- Reproduire : Trésorerie › Frais, Modifier la ligne « Loyer », montant « 2.450,00 », Enregistrer.
- Constaté : « Frais modifié dans TF Buddy. » et la ligne vaut 2,45 € (corps envoyé `montant: 2.45`). L'ajout montre
  « 1,23 € par mois ». Au plan, le champ affiche « 1 ».
- Attendu : « 1.234,56 », l'écriture belge, vaut 1 234,56 € ; un nombre ambigu est refusé avec un message.
- Correction proposée : un seul lecteur de montant, partagé. Quand il y a une virgule, les points sont des milliers ;
  sans virgule, « 1.234 » est refusé (« écrivez 1 234 ou 1,234 »).

### B4 · Les pages « Document de transfert » ne sont jamais refaites dès 1 000 € — majeur
- Où : p/src/rapport_transferts.php:32 (`RTR_NB` n'admet que la virgule comme séparateur de milliers) et :75.
- Reproduire : GET `/dashboard/rapports/document?shop=3&type=mois-pdf&mois=2026-11`.
- Constaté : TF Buddy écrit « Total HT : 5 824.73 » avec une espace. `rtrLire` rend null et le PDF de TF Buddy part tel
  quel, sans l'en-tête `X-Document: refait`. Les mêmes pages, l'espace remplacée par une virgule, se relisent au centime
  (259 lignes, 6 189,57 € TTC, 26 factures, 47 tickets, comme le JSON). Les tests n'ont que des totaux sous 1 000 €.
- Attendu : les pages refaites (tuiles, une ligne par facture, vente et taux).
- Correction proposée : admettre `\d{1,3}(?:[ \x{00A0},]\d{3})*(?:\.\d+)?` dans `RTR_NB`, retirer ces séparateurs dans
  `rtrCentimes`, et ajouter au test un fixture au format réel, au-dessus de 1 000 €.

### B5 · « Ajouter un frais » et « Annuler cet ajout » écrivent avec le compte du cockpit — bloquant
- Où : p/src/frais.php:421 (POST `/shops/{s}/costs`) et :480 (DELETE `/shops/costs/{id}`), avec `PanelApi::requete`.
  Modifier, supprimer et copier utilisent le compte du magasin seul (`phRefusCompte`, `tfaMagasin`).
- Reproduire : ouvrir les Frais sans le compte du magasin. Le formulaire d'ajout reste ouvert et l'envoi passe.
- Constaté : la ligne est créée et supprimée au panel sous le compte du cockpit. Le docstring le dit (« comme avant »,
  p/src/frais.php:18-20), mais ce point n'est pas dans les points à décider du 04/12.
- Attendu : la règle du panel : une écriture exige le compte du magasin, et le bon.
- Correction proposée : passer ces deux écritures par `phRefusCompte` puis `tfaMagasin`, comme modifier ; ou faire
  inscrire ce choix aux points à décider.

### B6 · « Aujourd'hui » en heure UTC dans le dashboard et les Redevances — mineur
- Où : p/public/dashboard/dashboard.js:71 (`const AUJ = new Date().toISOString().slice(0, 10)`),
  p/public/dashboard/redevances.js:63.
- Reproduire : ouvrir le dashboard entre 0 h et 1 h (2 h en été) à Bruxelles.
- Constaté : la date du jour est celle de la veille (Opérationnel, Semaine, bornes) ; « dans N jours » est décalé d'un jour.
- Attendu : la date de Bruxelles, comme `AUJ()` de p/public/dashboard/rapports.js:51.
- Correction proposée : le même `AUJ()` (Intl, Europe/Brussels) partout.

### B7 · Une date ou un mois futur tapé reste dans le champ, la page ne suit pas — mineur
- Où : p/public/dashboard/rapports.js:487-490 (`saisie`).
- Reproduire : Rapports › Jour, taper 09/12/2026 ; Mois, taper 2027-01.
- Constaté : le champ garde la date future, la page montre l'ancien jour ou mois, sans message. Le message précédent
  (« TF Buddy met trop de temps… ») reste affiché.
- Attendu : le champ revient à la date montrée, ou un message dit « pas de rapport futur ».
- Correction proposée : `rendre()` dans la branche refusée, avec un message.

### B8 · « Redevances de octobre 2026 » — mineur
- Où : p/public/dashboard/redevances.js:151.
- Reproduire : ouvrir la fiche d'octobre ou d'août.
- Constaté : « de octobre », « de août ».
- Attendu : « d'octobre », « d'août ».
- Correction proposée : élider devant une voyelle.

### B9 · Efficacité : la valorisation mêle TTC et HT faux — mineur
- Où : p/src/rapports_tfb.php:416 (`total_tax` du résumé) et :443-446.
- Reproduire : Rapports › Efficacité, au banc.
- Constaté : valeur = CA annuel TTC × (résultat net ÷ HT) × 4,5. Le HT vient de la TVA « TTC × taux » du résumé, que les
  Rapports n'utilisent plus. La valeur est gonflée d'environ 6 %. C'est la formule du panel TF Buddy, écrite
  « une estimation ». En réel, elle n'est pas calculée au magasin 3 (net inconnu).
- Attendu : un CA annuel et une marge sur la même base, hors TVA.
- Correction proposée : CA annuel hors TVA, avec la TVA du CSV du mois.

### B10 · « Les 1 frais déjà saisis » — mineur
- Où : p/public/dashboard/frais.js:26 et :93.
- Reproduire : Frais, « Copier du mois précédent » avec une seule ligne dans le mois.
- Constaté : « à la place des 1 de décembre 2026 », « Les 1 frais déjà saisis… seront remplacés ».
- Attendu : « à la place de celui de décembre », « Le frais déjà saisi… sera remplacé ».
- Correction proposée : accorder au singulier.

## Design system

### D1 · Du gras dans des phrases d'interface — (§4.3)
- Où : p/public/dashboard/rapports.js:197 et :380, p/public/dashboard/redevances.js:80 et :84.
- Constaté : le montant de la phrase de synthèse ou du bandeau est en `<b>`.
- Attendu : texte en 400 ; le gras est réservé à la valeur d'un KPI de 22-24 px. Captures `3-rapports-jour.png`,
  `3-redevances.png`.

### D2 · Plusieurs boutons primaires sur la liste des redevances — (§7, un `.btn--primary` par écran)
- Où : p/public/dashboard/redevances.js:119.
- Constaté : un « Payer » Ruby par facture due (deux au banc).
- Attendu : un seul bouton primaire (la plus ancienne due, comme au téléphone), les autres en bouton secondaire. Capture
  `3-redevances.png`.

### D3 · Confirmations du navigateur dans les Frais — (§7.11)
- Où : p/public/dashboard/frais.js:87, :93 ; p/public/dashboard/dashboard.js:7863, :7871.
- Constaté : supprimer, copier, ajouter sur plusieurs mois et annuler un ajout passent par `window.confirm`.
- Attendu : la fenêtre `.confirm` du design system pour ces actions irréversibles. Capture `3-frais-lignes.png`.

### D4 · Signes des montants mélangés — (format des montants, §13.1, règle de Sam : le français)
- Où : Rapports (« -11,10 € », « + 0,80 € »), résultat mobile (« net -5 125 € » à côté de « −745 »).
- Constaté : trait d'union pour le moins, espace après le plus, signe moins typographique ailleurs.
- Attendu : « −11,10 € » et « +0,80 € » partout. Captures `3-rapports-jour.png`, `3-rapports-mois.png`.

## Améliorations

### A1 · Ajouter un frais : « toute l'année » par défaut — effort petit
- Pourquoi : le formulaire part sur 12 lignes, de janvier à décembre (p/public/dashboard/dashboard.js:7773). Les onze
  mois passés de 2026 changent après coup, et la confirmation est la seule alerte.
- Quoi : « ce mois seulement » par défaut.

### A2 · Dire d'où vient le chiffre d'affaires — effort moyen
- Pourquoi : tant que B1 reste, trois sources coexistent sans que l'écran le dise.
- Quoi : sous le CA du Mois et de l'Opérationnel, « rapport de caisse » ou « mesure du panel », avec l'écart au Z s'il dépasse 1 €.

### A3 · Tests des pages de transfert au format réel — effort petit
- Pourquoi : les tests n'ont que des totaux sous 1 000 € avec un point décimal ; B4 est passé.
- Quoi : un fixture tiré d'un PDF de TF Buddy (montants fictifs), espaces de milliers, plusieurs pages.

### A4 · Un lecteur de montants partagé — effort petit
- Pourquoi : trois copies du même code fautif (B3) dans Frais et Trésorerie.
- Quoi : un `lireMontant` commun dans `assets/js`, avec ses tests.

### A5 · Montrer le PDF refait ou l'original — effort petit
- Pourquoi : quand la relecture échoue (B4), rien ne le dit à l'écran.
- Quoi : lire `X-Document` dans l'aperçu et écrire « pages de TF Buddy telles quelles » s'il manque.

## Pas testé

- Le gabarit des pages de transfert refaites sur un vrai PDF (polices, « Page n / N », Ruby) : bloqué par B4 ; couvert
  seulement par tests_rapport_transferts.
- Le contenu des PDF dans l'aperçu : Chromium sans écran ne les affiche pas.
- Les écritures du plan de trésorerie à l'écran (enregistrement, conflit 409, « reprendre ») : le banc ne sert pas
  `/tresorerie`, l'écriture réelle est interdite ; couvert par tests_tresorerie.
- Objectifs et Réseau en réel : TF Buddy les réserve au compte du magasin.
- La carte « Ce que ça change dans le P&L court » des Frais : elle lit `/exploitation/jour`, que le banc ne sert pas
  (vide dans les captures).
- Année : le clic sur un trimestre et les bornes de la comparaison « 2026 vs 2025 » des clients.
- Le fuseau du serveur en ligne : `date('Y-m-d')` (p/src/tresorerie.php:467, p/src/redevances_tfb.php:49) suppose Bruxelles ;
  seul indice, `cache.le` en +01:00.

## Tests existants

| Commande | Résultat |
|---|---|
| `php shared/bin/tests_noms_globaux.php` | 340 fichiers, 5 430 fonctions, aucun doublon |
| `php shared/bin/test_chargement.php` | tous les points d'entrée se chargent |
| `php panel/bin/tests_rapports.php` | 133 ok, 0 KO |
| `php panel/bin/tests_rapport_transferts.php` | 33 ok, 0 KO (totaux sous 1 000 € seulement, voir B4) |
| `php panel/bin/tests_tresorerie.php` | 73 ok, 0 KO |
| `php panel/bin/tests_frais.php` | 61 ok, 0 KO |
| `php panel/bin/tests_redevances.php` | 47 ok, 0 KO |
| `php panel/bin/tests_pnl_ht.php` | 90 ok, 0 KO |
| `php panel/bin/tests_stats_ventes.php` | 16 ok, 0 KO |
| `php panel/bin/tests_jauges.php` | 5 ok, 0 KO |
