# Audit E — « Zespół » et « Analizy i raporty » (panel TF Buddy → dashboard du franchisé)

Lecture seule, code seulement. Panel = `/home/user/TFB-Panel` ; cockpit = `/home/user/consultant_BO`. Les appels API sont
ceux de `repositories/**` du panel (préfixe `/api/v1` omis) ; vérifiés contre la spec OpenAPI trouvée en local
(`/tmp/claude-0/oa/openapi.json`, « TFBuddy API », 1337 chemins).

Raccourcis cockpit : `EQ` = `panel/src/equipe.php`, `EQF` = `panel/src/equipe_fiche.php`, `PST` = `panel/src/personnel_tfb.php`,
`EQJ` = `panel/public/dashboard/equipe.js`, `PSJ` = `panel/public/dashboard/personnel.js`, `RPT` = `panel/src/rapports_tfb.php`,
`RPJ` = `panel/public/dashboard/rapports.js`, `DB` = `panel/public/dashboard/dashboard.js`, `BM` = `consultant/src/benchmark.php`.

## Le planning du cockpit écrit-il dans TF Buddy ?

**Oui.** Mon équipe › Planning écrit directement dans TF Buddy, sans copie locale intermédiaire :
- un service créé : `POST /schedule {id_employee, work_date, start_hour, end_hour}` (EQ:922, et EQ:1155 pour la recopie de
  semaine, le shift maker et l'assistant) ; modifié : `PATCH /schedule/{id} {start_hour, end_hour}` (EQ:938) ; supprimé :
  `DELETE /schedule/{id}` (EQ:953, et EQ:988 « retirer de l'horaire de la semaine ») ;
- les postes : `PUT /employees/{id}/workstations {workstation_ids}` (EQ:435) ; la fiche : `PATCH /employees/{id}` (EQF:181) ;
  une note : `POST /schedule/{id}/evaluation {rating, note}` (EQF:268).
- Le compte utilisé : celui du cockpit (`PanelApi`, royaume consultant), puis le compte admin de l'ERP (`ErpApi`) si TF Buddy
  refuse en 401/403 (`eqpEcrire`, EQ:253-262). Ce n'est **pas** le compte TF Buddy du magasin. À l'inverse, Nouvelle personne,
  Désactiver et Réactiver (PST) n'utilisent **que** le compte du magasin.
- Les absences, la matrice A B C D, les roulements, les options et les tâches des creux sont gardés au cockpit (`panel_equipe_*`).
- `panel/src/planning_sync.php` fait le chemin inverse : il **lit** `GET /shops/{id}/schedule` chaque heure et recopie la
  fenêtre J-7…J+35 dans la table locale `franchisee_employee_schedule` (lue par les autres écrans). Il n'écrit rien dans TF Buddy.

---

## 1. Zespół › Pracownicy (`/team/manage?tab=employees`, et `/employees/*`)

La page étend `views/employee/overview.twig` ; les pages `new`, `edit`, `show`, `positions`, `competencies` en partent.
Au cockpit il n'y a pas de page « liste des employés » : l'équipe active est la carte de Responsabilités (EQJ:187), chaque
personne a sa fiche à six onglets (EQJ:1441, EQF), les désactivées sont listées sous la carte (EQJ:238).

| Élément du panel | Appel API | Au dashboard (fichier:ligne) | État | Ce qui manque |
|---|---|---|---|---|
| Liste : nom (+ login, postes/niveaux en pastilles), poste de travail, langue, type (franchisé / partenaire / employé), statut, taux €/h, note moyenne | `GET /shops/{s}/employees?include=positions`, `GET /operational-framework/workstations`, `GET /shops/{s}/employees/evaluation-summary` | Carte Responsabilités EQJ:187-213 (nom, fonctions, postes par secteur) ; fiche EQJ:1511 | partielle | Pas de liste avec langue, rôle, statut, taux et note moyenne côte à côte ; `evaluation-summary` n'est lu nulle part (la moyenne n'existe que dans la fiche, par personne) ; pas de compteur « Affichés : n / N ». |
| Filtres : recherche (nom, login), poste, statut (actifs par défaut / inactifs / tous), langue, note minimale ; bouton « effacer » | client | Recherche + secteur EQJ:211 | partielle | Filtres statut, langue, note minimale absents (les inactifs sont une liste à part, EQJ:238). |
| Tri par colonne (nom, poste, langue, type, statut, taux, note) | client | — | absente | — |
| Badge « Popraw telefon » (pas de `phone_e164`) et bandeau global « n employés sans téléphone valide » sur toutes les pages + lien `?phone_issues=1` | `GET /shops/{s}/employees` (compte `!soft_delete && !phone_e164`) | Fiche : téléphone masqué EQF:102, EQJ:1526 | absente | Ni compteur ni liste des personnes sans téléphone valide (elles ne peuvent pas se connecter à l'app Employee). |
| Badge « Ustaw PIN » (pas de PIN) | champ `pin_set` | Fiche « PIN de caisse : défini / pas défini · app employés prête / pas prête » EQJ:1527 | partielle | Pas visible dans une liste ; seulement en ouvrant chaque fiche. |
| Désactiver / Activer (ligne et page `show`), confirmation | `PATCH /employees/{id} {soft_delete: 1/0}` | « Désactiver cette personne » dans la fiche EQJ:1529/1974 → PSJ:92-104 → PST:224 ; « Réactiver » dans la liste des désactivées EQJ:238 | présente | Autrement : le cockpit refuse de désactiver la personne connectée et un franchisé / associé (PST:244-246) ; il exige le compte TF Buddy du magasin. |
| « Dodaj pracownika » (`/employees/new`) : prénom*, nom*, nom affiché (proposé « Prénom N. »), magasin (lecture), téléphone* (maxlength 80) + pays (International, BE, PL, FR, NL, DE, LU, IT, GB), langue* (FR, EN, NL, PL), forme de contrat (7 valeurs), PIN* 4 chiffres, postes (multi) | `POST /employees {id_shop, name, surname, display_name, phone, phone_country, lang_code, employment_type, pin, workstations[]}` | « Nouvelle personne » EQJ:248/1971 → PSJ:40-90 → PST:206 (corps PST:106-107) | présente | Mêmes champs envoyés. Écarts : pays limités à BE, FR, NL, LU, DE, PL (pas IT, GB ni « International » ; `phone_country` vaut toujours un pays, BE par défaut) ; téléphone contrôlé 8-15 chiffres (PST:65-72). |
| « Edytuj » (`/employees/{id}/edit`) : prénom*, nom*, nom affiché, téléphone + pays, langue*, contrat, **nouveau PIN** (vide = inchangé), postes | `PATCH /employees/{id} {name, surname, display_name, phone?, phone_country, lang_code, employment_type, workstations[], pin?}` | Fiche › Identité et contrat EQJ:1511-1530 → EQF:166 (`PATCH /employees/{id}` EQF:181) ; postes : « Modifier ses postes » EQJ:1631 → `PUT /employees/{id}/workstations` | partielle | **Téléphone et PIN non modifiables** (« se changent au panel TF Buddy », EQJ:1528 ; choix assumé EQF:21-22) : un gérant ne peut ni réinitialiser le PIN d'une vendeuse, ni corriger son numéro. Le reste est là (prénom, nom, nom affiché, langue, contrat) ; les postes passent par `PUT …/workstations` au lieu du champ `workstations` du PATCH. |
| Taux horaire (fenêtre « Stawka », pas pour le franchisé) : nombre ≥ 0, pas 0,01 | `PATCH /employees/{id} {money_per_hour}` | Fiche, champ « Taux horaire » EQJ:1522 → EQF:136-139 | présente | Autrement : borne 0 < taux ≤ 100 (0 refusé, donc un taux ne peut pas être remis à zéro) ; contrôle de conflit (`avant`, 409) ; effet du taux sur le mois affiché avant d'enregistrer (EQJ:1477). |
| Historique des notes (fenêtre « Oceny ») : moyenne, nombre, meilleure, pire ; liste date, horaire, étoiles, mot, « modifiée », date d'ajout ; lien vers le grafik | `GET /employees/{id}/evaluations` | Fiche › Évaluations EQJ:1546-1563 ; EQF:223 | présente | La liste affiche les 12 dernières (« Et n de plus ») ; pas de marque « modifiée ». |
| Postes et niveaux (fenêtre « Stanowiska pracownika ») : un interrupteur par niveau, un niveau par poste | `GET /positions?app_type=EMPLOYEE&include=levels` ; `PUT /employees/{id}/positions {position_id, level_id}` ; `DELETE /employees/{id}/positions/{positionId}` | Fiche › Compétences et postes, lecture seule EQJ:1627-1632 | absente (écriture) | Attribuer / retirer un poste et son niveau : aucun appel au cockpit (« se règlent au panel »). |
| Page `show` : identité, magasin, zone de production, postes, langue, type ; boutons Modifier, Compétences, Gérer les postes ; sélecteur de rôle (`id_role`) | `GET /employees/{id}?include=positions,workstations`, `GET /franchisee-employee-roles` ; `PATCH {id_role}` | Fiche EQJ:1634-1660 | présente | La fiche n'a pas `id_role` mais modifie `franchise_role` (employé / franchisé / associé), ce que le panel ne propose pas. (Au panel, le `<select id="employee_role">` n'existe pas dans `show.twig` : le JS `show.twig:249` lit un élément absent.) |
| `/employees/{id}/competencies` : compétences par section, recherche, filtre Toutes / Possédées / Manquantes | `GET /employees/{id}?include=competencies,positions`, `/positions`, `/position-levels` | Fiche › Compétences (puces des compétences possédées) EQJ:1629 | partielle | Les compétences manquantes, les sections, la recherche et le filtre ne sont pas repris. |
| `/employees/{id}/positions` : postes, niveaux, compétences et exigences par niveau | `GET /positions?include=levels`, `/position-levels?include=competencies,requirements` | Fiche : nom du poste et du niveau EQJ:1628 | partielle | Exigences et compétences attendues par niveau absentes. |

## 2. Zespół › Mapa odpowiedzialności (`/team/manage?tab=responsibility`)

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| 4 chiffres : employés actifs, postes, produits couverts, produits non couverts | `GET /shops/{s}/employees?include=positions`, `GET /operational-framework/workstations`, `GET /shops/{s}/products/available` | EQ:280-381 ; EQJ:192-197 (+ « dont n sans poste », « postes occupés ») | présente | — |
| Recherche (nom, poste, poste de travail, produit), filtre par secteur (masque les colonnes) | client | EQJ:198-211 | présente | — |
| Matrice employé × secteur (postes, n produits) ; détail de la personne (poste → secteur → n produits ; liste de produits) ; lien « Profil » | idem | EQJ:200-230 (rendFiche), « Fiche complète » | présente | — |
| « Modifier les affectations » : cases des postes, verrou `expected_workstation_ids` (409 si changé), CSRF | `PUT /employees/{id}/workstations {workstation_ids}` | EQJ:255-290 → EQ:416-445 (même verrou, `attendus`) | présente | En plus : l'effet du changement est montré avant d'enregistrer. |
| Bloc « À surveiller » : secteurs sans personne (avec leurs produits), produits sans secteur, postes sans secteur | idem | Retiré le 23/11/2026 à la demande (EQJ:206-207) ; reste le chiffre « produits sans responsable · n secteurs vides » EQJ:196 | partielle | Le détail (quels produits, quels postes) n'est plus listé. |
| Lien « Ajouter un employé » si équipe vide | — | « Nouvelle personne » | présente | — |

## 3. Zespół › Grafik (`/team/manage?tab=schedule`, `views/franchise/schedule.twig`)

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Calendrier semaine (FullCalendar), clic sur un jour → fenêtre DayPilot (une ligne par employé actif, pas de 30 min) | `GET /shops/{s}/employees`, `GET /shops/{s}/schedule?start_date=&end_date=` | Planning : vues Jour / Semaine / Mois EQJ:297-304 ; EQ:566-660 (`/shops/{s}/schedule?date=` jour par jour) | présente | Autrement : pas de 5 min, linéaires, temps morts, budget d'heures. |
| Créer un service en tirant une plage | `POST /schedule {id_employee, start_hour, end_hour, work_date}` | Tirer sur la ligne d'une personne → EQJ:912 → EQ:911-925 | présente | Contrôles en plus : chevauchement, pas de 5 min, date J-31…J+120, personne active du magasin. |
| Étirer un service | `PATCH /schedule/{id} {start_hour, end_hour}` | EQJ:912 → EQ:927-942 | présente | En plus : déplacer une barre (le panel ne le permet pas). |
| Supprimer un service | `DELETE /schedule/{id}` | EQJ:539, EQJ:2026 → EQ:944-962 | présente | En plus : retirer quelqu'un de toute la semaine (EQ:965), recopier la semaine d'avant, shift maker, absences. |
| Tableau du mois : employé, zone, heures, coût (heures × taux) ; 4 chiffres (employés, heures, moyenne, coût) | calcul client | Vue Mois, budget d'heures, ETP (EQJ, rendPlanning) ; fiche › Heures et coût | présente | La zone de production (`id_production_area`) n'est pas affichée. |
| Noter un service depuis le grafik : choisir un service de la personne dans la période, 1-5 étoiles (obligatoire), mot ; **modifier** une note existante ; **supprimer** une note | `GET /schedule/{id}/evaluation`, `POST /schedule/{id}/evaluation {rating, note|null}` (upsert), `DELETE /evaluations/{id}` | Fiche › Évaluations › « À noter » EQJ:1553-1562, EQJ:1500 → EQF:250-276 | partielle | Seuls les services **pas encore notés** des **14 derniers jours** (EQF:36, EQF:208-221) se notent ; une note existante ne se modifie pas ; **aucune suppression** (`DELETE /evaluations/{id}` jamais appelé) ; pas de notation depuis le planning lui-même. Le serveur accepterait 60 jours (EQF:257). |
| Imprimer : à partir du (date), 7 ou 14 jours, présentation magasin / départements | `GET /shops/{s}/schedule/document?start_date&days&layout` (PDF de TF Buddy) | « Imprimer le planning » EQJ:304/345-356 → EQ:732-760 | présente (autrement) | Le cockpit compose son propre PDF (A4 paysage) au lieu de celui de TF Buddy. La route `/shops/{shop}/schedule/document` est pourtant dans la spec (params `start_date`, `days` 7/14, `layout` shop/departments). Voir erreurs (libellé). |

## 4. Mój profil (`/me`, `core/Routes/Me/meRoutes.php`)

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Profil : identité, magasin et ses contacts, postes, compétences (recherche, sections repliables) | `GET /employees/{me}?include=positions,competencies`, `GET /shops/{s}` | La roue › Réglages TF Buddy › Profil : `reglages_tfb.php:379` (`GET /employees/{id}?include=positions,competencies`, `/shops/{s}`) | présente | Recherche dans les compétences non vérifiée/absente (confort). |
| Langue (pl, en, fr, nl, it), CSRF | `PATCH /employees/{me} {lang_code}` | `reglages_tfb.php:389-398`, `reglages.js:267` | présente | — |
| Changer mon PIN : actuel, nouveau, confirmation (4 chiffres), erreurs PANEL_PIN_CURRENT_INVALID / PANEL_PIN_INVALID / PANEL_AUTH_LIMIT | `POST /panel/auth/change-pin {refresh_token, current_pin, new_pin, pin_confirm}` | `reglages.js:185-191` → `tfb_magasin.php:212-232` | présente | En plus : refuse localement un PIN identique ou trop simple. |

---

## 5. Analizy › Efektywność sprzedaży (`/analysis/revenue`)

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Filtres rapides : mois en cours, trimestre, année (défaut), 12 derniers mois, plage libre (mois du… au…) | `POST /ajax/analysis/revenue/monthly-data` → `GET /shops/{s}/statistics/monthly-summary?date_from&date_to` (période et N-1) | Les chiffres › Semaine / Mois / Année (DB:11610 `rendAnnee`, données cockpit `/stores/perf`) | partielle (autrement) | Le cockpit ne lit pas `monthly-summary` ici ; pas de trimestre, 12 mois glissants, plage libre. |
| 4 chiffres : CA brut, résultat net (marge nette), ticket moyen, transactions/jour (avec badges vs objectifs) | idem + `GET /panel/shops/{s}/targets?year&month` | Année : CA, budget, atteinte, clients, panier, matière, personnel, frais généraux, marge nette (DB:11602) | partielle | Objectifs TF Buddy (`targets`, `targets?year`) non lus ici (le cockpit compare à son budget). |
| Wycena sklepu (valorisation : actuelle et « à 15 % ») | calcul client | — | absente | — |
| Position face aux objectifs (barre à zones) | `GET /panel/shops/{s}/targets?year` | — | absente | — |
| Graphique CA mensuel N vs N-1 | monthly-summary ×2 | Année : la rampe et le détail des mois | partielle | Pas de comparaison N-1 mois par mois. |
| Tableau par mois : Txn, Tx/jour, Retail, B2B (seuil `b2b_min_transaction_value`), CA, Δ m/m, ticket, produits/ticket, Food %, Labor %, Shop %, Waste %, marge, statut, B2B txn, webshop retrait / livraison ; légende des colonnes | monthly-summary ; `GET /admin/global-params/b2b_min_transaction_value` | DB:11602 | partielle | Manquent : split retail / B2B avec seuil, Δ m/m, produits/ticket, Waste %, statut coûts, webshop retrait / livraison. |

## 6. Analizy › Cele sprzedażowe (`/analysis/targets`)

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Mois + année + « Appliquer » | `GET /panel/shops/{s}/targets/evaluation?year&month` | Rapports › Objectifs : RPJ:266, sélecteur de mois RPJ:125-127 → RPT:193-215 | présente | Autrement : mois futurs refusés (RPT:58-63). |
| Cartes par mesure : réalisé, 3 seuils, niveau, mois d'avant, tendance | idem | RPT:105-118, RPJ:266 | présente | En plus : groupes « dépend du magasin / du réseau », « fixé par ». |
| Export CSV | client | `document?type=objectifs-csv` RPT:285-291 | présente | En plus : PDF composé (RPT:340). |

## 7. Analizy › Porównanie sklepów (`/analysis/insights`)

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Mois + année + Appliquer ; par mesure : mon magasin, moyenne du réseau, leader, rang, écart vs moyenne ; « données pour », nombre de magasins ; 422 = données insuffisantes | `GET /panel/shops/{s}/insights?year&month` | Tuile « Réseau » (rang CA, clients, panier, médiane, min-max) DB:1044-1060, DB:1339 (données du cockpit) | partielle (autrement) | `insights` n'est appelé nulle part ; pas de choix du mois ; les mesures de TF Buddy autres que CA / clients / panier ne sont pas comparées. |

## 8. Analizy › Konkurencja (`/benchmarks/competitors`, observations, éléments)

Au dashboard : Vendre › Concurrence (DB:5473-5740, `rendConcurrence` DB:5588), servi par `GET /benchmarks/magasin` (BM:1024)
et `POST /benchmarks/releve` (BM:1085), ouverts au franchisé (`shared/src/acces.php:43`). Le module complet (BM:95-170) est au siège.

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Liste des concurrents : nom, type, ville, distance, notes, nb d'observations, dernière observation, jours depuis ; recherche ; filtre Tous / Actifs / Inactifs / À mettre à jour | `GET /shops/{s}/benchmarks/competitors?include=observations` | Liste dans le sélecteur du relevé DB:5685 ; relevés affichés par produit | partielle | Pas de liste des concurrents, ni filtres, ni « à mettre à jour ». |
| Créer un concurrent : nom*, type (bakery / confectionery / market / other), ville, distance (≥ 0, pas 0,1), actif / inactif, notes | `POST /shops/{s}/benchmarks/competitors {name, type, city, distance_km, is_active, notes}` | Implicite au relevé : « Nouveau : nom, code postal, type » DB:5689-5692 → BM:1094-1105 | partielle | Ville, distance, notes libres et inactif non saisissables (le code postal va dans `notes`) ; type pris dans Artisan / GMS / Chaîne, pas dans la liste du panel. |
| Modifier un concurrent | `PATCH /shops/{s}/benchmarks/competitors/{id}` | — | absente | — |
| Supprimer un concurrent (confirmation) | `DELETE /shops/{s}/benchmarks/competitors/{id}` | — | absente | — |
| Observations d'un concurrent : liste (date, nb éléments, promos, prix manquants, « clonée »), recherche, filtres (promos, remise forte, prix manquants) | `GET /shops/{s}/benchmarks/competitors/{c}/observations?include=items` | — | absente | — |
| Nouvelle observation : date, mode « cloner la dernière » / « vide », note | `POST …/competitors/{c}/observations {observed_at, notes}` (le mode clone appelle `…/observations/clone-last`, route inexistante au panel) | Automatique : une observation « Relevé terrain » par concurrent et par jour, datée d'aujourd'hui BM:1107-1113 | partielle | Date et note non choisies ; pas de clonage. |
| Supprimer une observation | `DELETE /shops/{s}/benchmarks/observations/{id}` | — | absente | — |
| Éléments d'une observation : produit concurrent, unité, prix (promo), correspondance avec mon produit, qualité ; recherche, filtre promo | `GET /shops/{s}/benchmarks/observations/{id}?include=items` | Relevés par produit dans Concurrence | partielle | Pas de vue par observation. |
| Ajouter / modifier un élément : nom*, ma catégorie*, unité* (pièce, portion, kg, l, autre), taille*, prix (≥ 0), promo (case + prix promo obligatoire, ≤ prix), qualité 0-10, notes, mon produit* (filtré par catégorie) | `POST …/competitors/{c}/observations/{o}/items` / `PATCH …/observations/{o}/items/{i}` `{name_raw, my_category_id, unit_type, unit_size, price, is_promo, promo_price, quality_score, notes, my_product_id}` | « Relevé terrain » DB:5683-5735 → BM:1114-1122 (création seulement) | partielle | Pas de `quality_score`, ni `my_category_id` (seulement par réglage `itemRequis`), ni notes libres (« terrain ») ; mon produit facultatif ; pas de contrôle promo ≤ prix ; **pas de modification**. |
| Supprimer un élément | `DELETE …/observations/{o}/items/{i}` | — | absente | — |

## 9. Analizy › Porównanie cen (`/benchmarks/analysis/my-products`)

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Période (30 jours par défaut, `dateFrom`/`dateTo` dans l'adresse) ; KPI : dernière observation, concurrents couverts, fraîcheur, comparaisons | `GET /shops/{s}/benchmarks/analysis/my-products?date_from&date_to` | BM:1069 (90 jours) ; seul `comparisons_count` est montré en pied DB (bloc Concurrence, l. ~5658) | partielle | KPI non affichés (sauf le nombre de comparaisons) ; période fixe. |
| Tableau par produit : mon prix, min / moy. / max concurrents, nb concurrents, comparaisons, promos, vu le, écart vs min ; détail dépliable par concurrent | + `GET …/my-products/competitors?date_from&date_to` | Top 10 du réseau face aux médianes boulangeries / supermarchés (DB:5550-5560), calculé par le cockpit | partielle (autrement) | Les agrégats de TF Buddy (min/moy/max, écart vs min, promos) et le détail par concurrent ne sont pas affichés. |
| Filtres : recherche, signe de l'écart (plus cher / moins cher / égal), comparaisons minimum ; réinitialiser | client | Recherche d'un produit du catalogue DB:5703 | partielle | Filtre d'écart et minimum de comparaisons absents. |

## 10. Analizy › Raporty sprzedaży (`/reports/sales/daily|monthly|range|margin`)

Au dashboard : Les chiffres › Rapports (RPJ, RPT). Les fichiers viennent de TF Buddy tels quels (`dmOriginal`, `achBinaire`).

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Jour : date (max aujourd'hui) | — | RPJ:122-124 | présente | En plus : ‹ › jour d'avant / d'après. |
| Jour : PDF (ancien), PDF nouveau format, CSV ventes, CSV flux de caisse | `GET /shops/{s}/reports/sales/daily?date`, `…/daily/new?date`, `…/daily/csv?date`, `…/daily/cash-flow/csv?date` | RPJ:166-168 → RPT:222-229 | présente | — |
| Jour : résumé des corrections (avant, créées, annulées, effet net, après ; brut / TVA / net ; nb) et par mode de remboursement | `GET /shops/{s}/statistics/daily-summary?date` | RPT:132-144, RPJ:137-172 | présente | — |
| Jour : lien « Ouvrir les corrections filtrées » (`/sales-corrections?created_from=&created_to=`) | — | — | absente | Pas de lien vers Caisse › Corrections filtrées sur le jour. |
| Mois : mois (max ce mois) ; PDF, PDF nouveau, CSV | `…/monthly?month_year`, `…/monthly/new?month_year`, `…/monthly/csv?month_year` | RPJ:178-180 → RPT:232-242 | présente | En plus : CSV flux de caisse du mois `…/monthly/cash-flow/csv?year_month` (dans la spec). |
| Mois : résumé des corrections | `GET /shops/{s}/statistics/monthly-summary?date_from=YYYY-MM&date_to=YYYY-MM` | RPT:146-160 | présente | — |
| Mois : corrections faites plus tard (n°, ticket, vente, correction, annulation, créée, annulée, effet ; lien vers la correction) | `GET /shops/{s}/reports/sales/original-period-later-corrections?date_from&date_to` | RPT:161-174, RPJ:188-197 | partielle | Les lignes ne mènent pas à la correction ; pas de lien « corrections filtrées ». |
| Mois : factures reportées (résumé ; PDF sortantes / entrantes) | `…/monthly/invoice-period-transfers?month_year`, `…/document?month_year&direction=out|in` | RPT:175-190, RPJ:199-210 | présente | Voir l'audit Factures pour le fond. |
| Période : du, au (max aujourd'hui) ; CSV flux de caisse ; CSV flux de caisse éclaté | `…/cash-flow/csv?date_from&date_to`, `…/cash-flow/splitted/csv?date_from&date_to` | RPJ:227-237 → RPT:245-253 | présente | En plus : du ≤ au, 366 jours au plus, raccourcis (le panel ne contrôle rien ici). |
| Ventes et marge : du*, au* (du ≤ au) ; PDF ; CSV | `…/marge?date_from&date_to`, `…/marge/csv?date_from&date_to` | RPJ:238-265 → RPT:251-252 | présente | — |

## 11. Hors de ma part, pour mémoire : `Sale/SalesStatisticsRoutes.php` (« Podsumowanie dnia », menu Podsumowanie)

`/statistics/sales` lit `…/statistics/sales/product-category-groups`, `…/compare-to-last-week/{date}`,
`…/statistics/sales/employees/{date}`, `…/hourly-distribution/{date}`, `…/daily-summary`. Le cockpit lit
`hourly-distribution`, `product-category-groups`, `daily-summary` (`panel/src/stats_ventes.php:42-77`) ; `compare-to-last-week`
n'est appelé nulle part ; `statistics/sales/employees` n'apparaît que dans l'index d'API (`panel/src/api_module.php:74`). À
auditer avec le menu Podsumowanie.

---

## Absentes et partielles, par importance pour le franchisé au quotidien

**Bloquant**
1. Réinitialiser le PIN d'une vendeuse (oublié, bloqué) — absent (fiche en lecture) → `PATCH /employees/{id} {pin}` avec le compte du magasin.

**Gênant**
2. Corriger le téléphone d'une personne (+ pays) — absent → `PATCH /employees/{id} {phone, phone_country}`.
3. Alerte « n personnes sans téléphone valide » + liste — absente → `GET /shops/{s}/employees` (`!soft_delete && !phone_e164`).
4. Modifier ou supprimer une note de service ; noter au-delà de 14 jours ou depuis le planning — partielle → `POST /schedule/{id}/evaluation` (upsert), `GET /schedule/{id}/evaluation`, `DELETE /evaluations/{id}`.
5. Corriger un relevé de prix concurrent erroné (modifier / supprimer l'élément, l'observation) — absent → `PATCH|DELETE /shops/{s}/benchmarks/observations/{o}/items/{i}`, `DELETE /shops/{s}/benchmarks/observations/{o}`.
6. Modifier / supprimer / désactiver un concurrent (nom, type, ville, distance, notes, actif) — absent → `PATCH|DELETE /shops/{s}/benchmarks/competitors/{id}`.
7. Vue liste de l'équipe (statut, langue, rôle, taux, note moyenne, PIN manquant ; filtres et tri) — partielle → `GET /shops/{s}/employees?include=positions` + `GET /shops/{s}/employees/evaluation-summary`.

**Confort**
8. Postes et niveaux (fonction + niveau) — absent → `GET /positions?app_type=EMPLOYEE&include=levels`, `PUT /employees/{id}/positions {position_id, level_id}`, `DELETE /employees/{id}/positions/{positionId}`.
9. Compétences manquantes, sections, exigences par niveau — partielle → `GET /position-levels?include=competencies,requirements`, `GET /employees/{id}?include=competencies,positions`.
10. Liste des concurrents (filtres actif / à mettre à jour) et des observations (date, note, clonage) — absente / partielle → `GET …/competitors?include=observations`, `GET|POST …/competitors/{c}/observations`.
11. Champs d'un relevé : qualité 0-10, catégorie, notes ; contrôle promo ≤ prix — partielle → corps `quality_score`, `my_category_id`, `notes` de `POST …/items`.
12. Comparaison des prix de TF Buddy (min/moy/max, écart vs min, promos, détail par concurrent, période, filtres) — partielle → `GET /shops/{s}/benchmarks/analysis/my-products` et `…/my-products/competitors?date_from&date_to`.
13. Comparaison des magasins de TF Buddy (moyenne, leader, rang par mesure, au mois choisi) — partielle → `GET /panel/shops/{s}/insights?year&month`.
14. Efficacité des ventes : valorisation, position face aux objectifs, N-1 mois par mois, split retail / B2B (seuil), webshop retrait / livraison, Waste %, Δ m/m, trimestre / 12 mois / plage libre — partielle → `GET /shops/{s}/statistics/monthly-summary?date_from&date_to` (×2 pour N-1), `GET /panel/shops/{s}/targets?year`.
15. Rapports : lien vers les corrections filtrées (jour) et vers chaque correction faite plus tard (mois) — absent → lien interne vers Caisse › Corrections.
16. Détail « À surveiller » de la carte (secteurs vides, produits et postes sans secteur) — retiré volontairement → déjà dans `ep_equipe_carte`.
17. Nouvelle personne : pays IT, GB et « International » ; taux à 0 — partielle → `POST /employees {phone_country}` vide / `IT` / `GB` ; `money_per_hour: 0`.

## Erreurs ou écarts vus dans le code du cockpit

- **Libellé faux sur le PDF du planning** : `EQJ:352` affiche « A4 paysage · le PDF du panel » et `EQ:20` annonce `/shops/{id}/schedule/document`, alors que `EQ:732-760` compose le PDF au cockpit (`rapPdfRendu`). La route TF Buddy existe dans la spec actuelle (`start_date`, `days` 7|14, `layout` shop|departments) : le commentaire `EQ:728` (« pas dans son swagger ») est dépassé.
- **Compte d'écriture différent selon l'écran** : fiche (dont `franchise_role`, qui peut passer quelqu'un en « franchisé »), postes, planning, notes : compte du cockpit puis compte admin de l'ERP en repli (`EQ:253-262`) ; Nouvelle personne / Désactiver / Réactiver : compte du magasin seul (`PST:169`). Une écriture refusée au magasin peut donc passer par l'admin.
- **Service jusqu'à minuit** : le cockpit accepte une fin à 24:00 (`EQ:880`, `a <= 24*60`) et envoie `end_hour: "24:00:00"` (`EQ:921`) ; le panel envoie 23:59:59. À vérifier côté TF Buddy (le schéma des opérations `PUT /shops/{id}/schedule` n'admet que 00-23).
- **Type de concurrent hors liste** : le relevé crée des concurrents de type « Artisan / GMS / Chaîne » (`DB:5692`, `BM:1100`) ; le panel ne connaît que bakery / confectionery / market / other : à l'ouverture dans le panel, le type apparaît vide et serait effacé par un enregistrement.
- **Nouvelle personne** : `phone_country` vaut BE par défaut même pour un numéro saisi en « +33… » (`PSJ:42`, `PST:93-94`) ; le panel a une option « International » (vide). À vérifier : si TF Buddy applique le pays avant le « + », le numéro sera mal lu.

## Pour information (panel TF Buddy, pas le dashboard)

- `views/employee/show.twig:249` lit `#employee_role`, absent de la page : le changement de rôle n'y marche pas.
- `views/benchmark/observation/overview_by_competitor.twig:416` appelle `/ajax/benchmarks/competitors/{c}/observations/clone-last`, route absente du panel (et de la spec) : le mode « cloner », choisi par défaut dans la fenêtre, échoue.
- `views/franchise/schedule.twig` (`newWorkDay`, `deleteScheduleWork`) ne renvoie ni l'id créé ni le résultat de la suppression (retour dans un `.then` non retourné) : un service créé puis supprimé sans recharger part avec l'id `undefined`.
- `CompetitorController::ajaxInsert` porte l'attribut `POST /benchmarks/competitors` alors que la route est `/ajax/benchmarks/competitors` (sans effet : FastRoute suit les fichiers de routes).
