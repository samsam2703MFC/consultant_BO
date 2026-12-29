# Module « Gestion de production atelier » — ProdAtelier (Wrocław)

Module de l'ERP de production (`apps/production`). Le système calcule et propose, l'humain valide.
Ce document suit les phases P1 → P7. **Phases livrées : P1 → P7** (référentiels, fiche produit, besoin et plan, ordonnancement, Gantt, optimiseur de shifts, tablettes, pointage et indicateurs), en ligne sur le serveur de test.

## Décisions (19/10/2026)

| Sujet | Décision |
|---|---|
| Où vit le module | Dans l'ERP de production : produits, recettes, commandes et stock y sont déjà. |
| Employés, postes, niveaux | Le panel TFB est maître (identité, postes, niveaux) ; le personnel de Wrocław y est. L'ERP garde `production_employee`, relié au panel par `n_prod_employee.panel_employee_id`. Le niveau (`level_order`, `level_name`) est une copie du panel, saisissable tant que la synchronisation n'existe pas. |
| Produits congelés | Les produits partent congelés : `never_frozen = 0` par défaut. Le contrôle « jamais congelé ⇒ jamais MTS » existe quand même, en base, en API et (P2) en UI. |
| Jetons | L'ERP émet ses propres JWT (HS256, accès 15 min, renouvellement 30 jours à usage unique). *Par défaut, en attente de confirmation.* |
| Groupes | Les 6 groupes du cahier, chacun relié si besoin à une section de coûts de l'ERP (`production_sections`). *Par défaut.* |
| Photos | Lien direct Cloudflare R2 ; si `R2_PUBLIC_BASE_URL` est renseigné, le lien doit être sous cette adresse. *Bucket à fournir.* |

## Ce qui est réutilisé, ce qui est créé

**Réutilisé, jamais recopié :**
- produits finis : `final_product` ;
- semi-finis : recettes `product_recipe` de type composition / semi-produit ;
- nomenclature : `product_recipe_connection` et ses tables d'explosion ;
- employés : `production_employee` ;
- sections : `production_sections` ;
- commandes : `customer_order` ;
- comptes : la table `user` de l'ERP.

**Créé (préfixe `n_`, « nouveau » : tables ajoutées à la base `erp` pendant le développement ; préfixe `tfb_` jusqu’à la migration 069)**

| Domaine | Tables |
|---|---|
| Socle | `n_prod_param` (toutes les valeurs [PARAM]), `n_prod_role`, `n_prod_role_permission`, `n_prod_user_role`, `n_prod_refresh_token`, `n_prod_login_attempt`, `n_prod_audit_log`, `n_schema_migration` |
| Référentiels | `n_prod_group`, `n_prod_workstation`, `n_prod_workstation_shift`, `n_prod_shift_template`, `n_prod_team`, `n_prod_team_member`, `n_prod_employee` |
| Produit | `n_prod_item` (article planifiable = produit ou semi-fini existant), `n_prod_product_settings`, `n_prod_bom_loss` (pertes par ligne de nomenclature), `n_prod_routing_step`, `n_prod_routing_alternative` |
| Planification | `n_prod_plan`, `n_prod_plan_line`, `n_prod_order` (OF), `n_prod_order_demand`, `n_prod_operation`, `n_prod_time_log` |

**Contrôles en base (CHECK) :**
- jamais congelé ⇒ pas de MTS ;
- stock max ≥ stock min ;
- un robot a un mode, et un autre poste n'en a pas ;
- capacités > 0 ;
- un shift ne commence et ne finit pas à la même heure.

## Migrations

```
php Bin/tfb_migrate.php status   # état de chaque fichier
php Bin/tfb_migrate.php plan     # ce qui serait appliqué
php Bin/tfb_migrate.php apply    # applique, une fois chacune, sous verrou
```

- Les fichiers sont dans `migrations/tfb/NNN_nom.sql` et ne se modifient plus une fois appliqués : un fichier modifié bloque `apply` (code de sortie 2). On écrit alors une nouvelle migration.
- Les migrations historiques de l'ERP (`migrations/001…055`) ne sont pas touchées.
- `deploy/server.sh` lance `apply` à chaque déploiement.

## API

Le préfixe est `{API_BASE_URL}/api/v1/production`. La description OpenAPI est servie à `GET /openapi.json` et copiée dans `docs/api/production-v1.openapi.json` (regénérée par `php Bin/tfb_openapi.php`).

| Domaine | Endpoints |
|---|---|
| Connexion | `POST /auth/login`, `POST /auth/refresh`, `POST /auth/logout`, `GET /auth/me` |
| Référentiels | `GET/POST /referentiels/groups`, `GET/PATCH /referentiels/groups/{id}`, idem pour `workstations`, `shift-templates` et `teams` ; `GET/PUT /referentiels/teams/{id}/members` ; `GET /referentiels/employees`, `GET/PATCH /referentiels/employees/{id}` (id ERP) ; `GET /referentiels/params`, `GET/PATCH /referentiels/params/{code}` |

**Jeton d'accès.** Il passe dans `Authorization: Bearer …`, ou dans `X-Access-Token` quand `Authorization` est déjà pris par le mot de passe navigateur (serveur de test).

**Langue.** Elle se choisit avec `Accept-Language` ou `?lang=pl|fr`. Le polonais est la langue par défaut (paramètre `api.default_language`). Les textes sont dans `public/resources/lang/api/{pl,fr}/production.json`.

**Réponses.**
- Succès : `{"status":"ok","data":…,"meta":{"total":…}}`.
- Erreur : `{"status":"error","description":"CODE","message":"texte traduit","errors":[{"field","code","message"}],"request_id":"…"}`.
- Les champs inconnus sont refusés. `PATCH` est partiel. Il n'y a pas de suppression : on désactive (`active: false`) pour garder l'historique.

**Droits.** Le refus est la règle par défaut ; les permissions sont relues à chaque requête.

| Rôle | Permissions |
|---|---|
| `prod_admin`, `prod_manager` (responsable production) | tout |
| `team_lead` (chef d'équipe, rôle éventuellement limité à un groupe) | lecture, déplacement Gantt, exécution |
| `direction` | lecture et indicateurs |
| `operator` | lecture des référentiels et exécution |

Attribuer un rôle :

```
php Bin/tfb_role.php grant <login ERP> prod_manager
php Bin/tfb_role.php grant <login ERP> team_lead VIENNOISERIE
php Bin/tfb_role.php list
```

**Connexion.**
- Elle se fait avec les comptes de l'ERP. Les mots de passe sont hachés (bcrypt) ; ceux encore en clair sont hachés au déploiement (`Bin/hash_passwords.php`).
- Après `auth.max_failed_logins` échecs en `auth.lockout_window_min` minutes, le compte est bloqué depuis toutes les adresses.

**Configuration (`.env`, jamais dans le dépôt).** `PRODUCTION_JWT_SECRET`, `API_BASE_URL`, `PRODUCTION_API_CORS_ORIGINS`, `R2_PUBLIC_BASE_URL` : voir `.env.example`.

## Données de démonstration

`php Bin/tfb_seed_demo.php [--grant-admin=<login>]` est rejouable et n'écrase rien. Le serveur de test l'exécute à chaque déploiement (`ERP_TFB_DEMO=1`). Il crée :

**Postes (25).**
- 4 robots :
  - ligne de laminage, autonome ;
  - enrouleur de croissants, avec opérateur ;
  - boudineuse, autonome ;
  - palettiseur, autonome.
- 3 fours.
- 2 chambres de pousse.
- 1 cellule de surgélation et 1 chambre froide.
- Pétrins, façonneuse, batteur, cuiseur, ensacheuse, tables.

**Disponibilité la nuit.** Seuls les robots autonomes et les ressources passives sont disponibles (pousse, fermenteur, froid, surgélation).

**Équipes.**
- Une équipe de jour par groupe.
- Les équipes après-midi (Q2 2027) et nuit (Q3 2027) existent mais sont inactives.

**Employés.** Les employés de l'atelier sont rattachés à leur groupe d'après leur section. L'administration n'a pas d'équipe.

**Articles (30).** Ce sont des produits et semi-finis **existants**, avec leurs réglages et leur gamme :
- baguettes, pains (dont Fermier Seigle & Levain), brioche ;
- croissant, pain au chocolat, croissant amandes, suisse, minis ;
- sablés en boudin (Damier, Leopard, Swirl, Amandes & Canelle) et cookie ;
- quiches, soupe ;
- granolas (épicerie) ;
- semi-finis :
  - pâte feuilletée (Ciasto Rogal + masło klepane) ;
  - pâte sablée ;
  - appareil à quiche ;
  - garniture bœuf ;
  - pâte tradition.

**Levain.** Il n'existe pas dans l'ERP, ni comme recette ni comme matière : il n'a pas été inventé. Le levain du pain Fermier est une étape « rafraîchi » sur le fermenteur. À créer dans l'ERP si on veut le planifier comme semi-fini.

## Tests

```
php tests/tfb_unit_test.php   # JWT, validation, shifts, découpage SQL, traductions, OpenAPI à jour
php tests/tfb_api_test.php    # bout en bout sur une base jetable erp_tfb_test
```

`tfb_api_test` lit la base dans `TFB_TEST_DSN`, `TFB_TEST_USER` et `TFB_TEST_PASS`, et copie la structure des tables ERP depuis `TFB_TEST_SOURCE_DB`. Il couvre :
- les migrations : rejeu, empreinte modifiée ;
- les contrôles en base, dont « jamais congelé ⇒ jamais MTS » ;
- la connexion, la rotation et la réutilisation des jetons, la limitation des essais ;
- les droits ;
- toute l'API référentiels, avec les messages en polonais et en français ;
- le journal des écritures.

## Tablette chauffeur et fiches de poste (26/10/2026)

- **Tablette chauffeur** (`/driver`, PWA) : une tablette appairée comme celle de l'atelier, en mode « Tablet kierowcy » avec son véhicule (Produkcja › Tablet produkcji › Zarządzanie › Tablety). Le chauffeur voit la tournée du jour de son véhicule (clients dans l'ordre de déchargement du chargement du jour, adresse, téléphone, palettes, cartons, documents WZ / CMR / WDT, itinéraire), démarre et termine la tournée, confirme chaque livraison (réceptionnaire, signature, photo, palettes livrées et rendues) ou signale un problème (fermé, refus, casse, manquant, retard) — notification dans la cloche. Sans réseau, l'enregistrement attend sur la tablette et part tout seul. ERP : Logistyka › Dostawy (tournées, arrêts, signatures, photos, PDF de preuve PL / FR) et pastille livré / problème sur le chargement du jour. API : `/driver/day`, `/driver/run`, `/driver/stops`, `/driver/documents`.
- **Fiches de poste** : Administracja › Stanowiska i zadania › « Karta stanowiska » pour chaque poste, bureau et atelier (mission, responsabilités, compétences, exigences, conditions, indicateurs, hygiène et sécurité), PL / FR, version à valider, salariés rattachés, PDF.

## Tablette chauffeur : photos, palettes, consignes (26/10/2026)

- **Arrivée chez le client** : bouton « 📷 Przyjazd : zdjęcie przed » sur chaque arrêt — photo avant déchargement (date, heure et client incrustés sur l'image), l'arrêt passe « sur place » avec l'heure d'arrivée. Dans « Dostarczono » : liste de contrôle photos avant / après (ajout de photos après déchargement), réceptionnaire, signature ; sans photo, confirmation demandée. Chaque photo part seule (petit envoi) ; hors réseau elle attend dans la file et part toute seule.
- **Rapport PDF** : « Raport PDF » (tournée) et « PDF » (un client) sur la tablette ; Logistyka › Dostawy : « Raport trasy » par camion (PL / FR) et PDF par livraison — arrivée, livraison, durée du déchargement, palettes et numéros, photos avant / après avec l'heure, signature.
- **Palettes** : nombre et numéros des palettes scannées au dépôt pour chaque client (sinon estimation d'après les cartons, signalée).
- **Consignes de livraison par client** (fiche client › « Dostawa : instrukcje dla kierowcy ») : procédure de déchargement, alarme, clé, congélateur, contact sur place. Chiffrées en base, affichées sur la tablette à l'arrêt du client (alarme et clé seulement après un toucher, 60 s), jamais dans les PDF destinés au client.

## Produkty : une seule entrée (26/10/2026)

- Rail « Produkt › Produkty » : une page à onglets (PageTabs « products ») — Karty produktów, Receptury, Półprodukty, Kompozycje, Nowe produkty : etapy, Produkty w rozwoju (lista ; produits test) ; remplace « Karty produktów » et le sous-menu « Produkty ». Droits inchangés (product_cards, products).

## Rapport mensuel (26/10/2026)

- **Analiza › Raport miesięczny** (`/dashboard/monthly`) : pour un mois (par défaut le dernier mois clos, ou le mois en cours au prorata), comparé à M-1 et N-1 — ventes, cartons, clients actifs, marge brute après matières, personnel / ventes, résultat de production et marge nette (mêmes calculs que Rentowność), réclamations (déclarées, acceptées, refusées, en cours, valeur acceptée = quantité acceptée × prix d'achat, % des ventes, délai de décision, motifs, produits et clients les plus réclamés, réclamations pour 1000 cartons), non-conformités, livraisons de la tablette chauffeur. Groupes (marge vs objectif), 10 meilleures ventes et marges les plus faibles, catégories, 10 premiers clients vs N-1. « L'essentiel » en quelques phrases.
- **Nouveaux produits** : produits lancés dans les 12 derniers mois (date de lancement du module Kierownik produkcji, sinon date de création) — CA depuis le lancement, par mois, dans le mois du rapport (et part du CA), cartons, clients, marge après matières ; produits en développement (produits test de type « Produkt », statut, dernière étape). **Tableau de l'année** : janvier → mois du rapport, CA et N-1 (mois en cours : N-1 au même jour), cartons, marge brute, personnel, résultat, marge nette, réclamations, cumul depuis le début de l'année.
- **PDF PL / FR** (`/dashboard/monthly/pdf?month=AAAA-MM&lang=fr`), **envoi par e-mail** (PDF joint, modèle « management_report » modifiable dans Komunikacja) et **envoi automatique** chaque mois pour le mois précédent (adresses, jour et langue réglés sur la page ; lancé par `Bin/mail_dispatch.php`, une seule fois par mois). Accès : même droit que Rentowność.

## Nouveaux produits : suivi de l'idée au lancement, sur la tablette du groupe (26/10/2026)

- **Bureau** — Produkt › Produkty › « Nowe produkty : etapy » (`/test-products/pipeline`) : tableau par étape (idée, test 1 recette et photos, test 2, recette à valider, lancement, lancé, arrêté), filtre par groupe, « Nowy produkt » (nom, groupe dont la tablette fera les essais, date visée, notes). Fiche du produit (`/test-products/{id}/tablet`) : frise des étapes et prochaine action, essais (planifier : date, groupe, consignes ; résultats venus de la tablette avec photos horodatées, personne, quantité, ce qu'il faut changer), recette ERP et sa validation sur la tablette, **lancement** (relier le produit ERP créé : étape « lancé », date de lancement pour le module Kierownik produkcji et le rapport mensuel, produit retiré de la tablette), changement d'étape à la main (arrêt, reprise), film, notes, photos de référence.
- **Tablette du groupe désigné** — onglet « Nowe produkty » : seuls les produits de son groupe (sans groupe : règle par section d'avant). Fiche : étape, consignes du bureau, bouton de la prochaine action. **Essai** : photos à l'appareil (1 à 6, date, heure et produit incrustés), quantité, résultat OK / à corriger / non, ce qu'il faut changer (obligatoire si pas OK) → un seul enregistrement, visible tout de suite au bureau (aucune ressaisie), notification dans la cloche. OK au test 1 → test 2 ; OK au test 2 (ou suivant) → recette à valider ; à corriger → nouvel essai. **Valider la recette** (après le second test réussi, recette ERP choisie) → lancement, avec le nom de la personne.
- **Accueil de la tablette, UX inspirée d'Apple, design system L'Atelier** (mêmes jetons que l'ERP : rouge rubis, beige, abricot, Gotham, titres en Vank, cartes blanches bordées, libellés en petites capitales ; aussi pour tous les écrans de la tablette et la tablette chauffeur) : l'heure en grand sur fond beige, widgets — équipe (initiales dans les tons de la maison, anneau vert pour les présents), « Dziś produkujemy » (produits, heures, livraisons du jour), « Nowe produkty » (anneau de progression par produit et prochaine action ; toucher un produit puis son nom et son PIN ouvre directement la fiche), QR du téléphone, livraisons — et un dock en bas (badge, NFC, semaine, téléphone). Tablette de bureau : QR en grand et noms.
- API : `GET /kiosk/development/summary` (accueil, jeton de la tablette), `POST /kiosk/development/{id}/trials`, `POST /kiosk/development/{id}/recipe` (personne identifiée). Rapport mensuel : étape et essais de chaque produit en développement.

## Alertes et échéances (26/10/2026)

- Toutes les 5 minutes (`Bin/mail_dispatch.php`), la cloche de l'ERP reçoit une alerte — une seule fois par cas — pour : une réclamation sans décision depuis plus de 3 jours (rouge après 7), un essai de nouveau produit planifié dont la date est passée, un nouveau produit dont la date visée est passée sans lancement, et chaque mois sans coûts saisis (personnel dans le calculateur de coûts) à partir du 10 du mois suivant (rentabilité et rapport calculés sur une estimation).
- Page Dzisiaj, « Do zrobienia » : essais en retard et nouveaux produits à lancer (Kierownik produkcji), mois sans coûts (Administracja), en plus des réclamations.
- Délais réglables : Ustawienia › Pozostałe › « Alerty i terminy » (et feuille Parametry du tableau à remplir).
- Un mois ouvert dans le calculateur mais encore vide n'est plus pris pour 0 € de coûts : la rentabilité reprend le dernier mois saisi et le signale.

## Versions de recette « en vigueur depuis » (26/10/2026)

- Chaque modification de composition (recette, ou półprodukt / kompozycja qu'elle contient) crée une version datée de la recette : composition, liste aplatie des matières, coût du jour. Toutes les recettes existantes ont une version de départ (« depuis toujours »), créée par la tâche périodique.
- La rentabilité (Rentowność, rapport mensuel, production des groupes) valorise un mois passé avec la composition en vigueur à la fin de ce mois et les prix matières de l'époque — et non plus avec la composition actuelle. Le mois courant utilise la composition actuelle.
- Page « Historia » (bouton dans la kalkulacja d'une recette, `/recipes/{id}/history`) : versions et ce qui a changé (matières, półprodukty, rendement, étapes ; liste aplatie), coût matières sur 12 mois avec la version en vigueur, et l'écart de chaque mois séparé en effet prix et effet composition.

## Écarts d'expédition, chauffeur avec PIN, QR de la tournée (26/10/2026)

- Wysyłki › « Różnice i problemy dostaw » (`/shipments/differences`) : chaque différence entre une proforma payée et le WDT (remboursement au client ou dopłata) et chaque problème signalé par le chauffeur devient une ligne avec un responsable, une décision (remboursement, déduction sur la prochaine commande, dopłata, renvoi des produits, nouvelle livraison, réclamation, correction, sans suite — note obligatoire pour les deux derniers), une échéance et un statut (à décider → en cours → clos). Tuiles : montants à rembourser / à encaisser. Alerte dans la cloche et « Do zrobienia » (Dzisiaj) quand la décision dépasse l'échéance. Les différences sans proforma payée (paiement sur facture) ne sont pas dans la file.
- Tablette chauffeur : le chauffeur choisit son nom dans une liste (personnes au poste « Kierowca-dostawca » ; toutes les personnes actives tant qu'aucun poste n'est saisi) et tape son PIN, comme sur la tablette de groupe. La session dure la tournée (12 h) ; le nom enregistré sur la tournée, les arrêts et les photos est celui de la personne identifiée. Le PIN se donne dans Tablet produkcji › Osoby.
- QR code de la tournée : Logistyka › Dostawy (un par véhicule et par jour) et en haut du rapport PDF de la tournée. Sur la tablette, « Skanuj QR trasy » ouvre ce véhicule et ce jour (caméra : https nécessaire).

## Ruchy magazynowe — registre des mouvements des produits finis (26/10/2026)

- Produkcja › « Ruchy magazynowe » (`/workshop/stock-movements`) : par produit, stock au début de la période, entrées (cartons étiquetés, `carton_stock.date_add`), sorties (cartons expédiés, date de la palette), stock à la fin et valeur (cartons × coût matières du carton de la fiche produit, zł). Reconstruit depuis les cartons scannés, sans double saisie ; même règle que le stock d'un jour du module Kierownik produkcji. Filtres : période (ce mois, mois précédent, 7 jours, cette année ; 400 jours au plus), catégorie, nom ; export CSV (Excel).
- Écarts signalés : cartons périmés encore en stock (date limite passée), palettes qui devaient partir (date de livraison passée) et cartons encore dessus, dates incohérentes (palette datée avant l'étiquette) — colonne « Różnica » quand le solde ne suit pas les mouvements.
- Fiche produit (`/workshop/stock-movements/{id}`) : jour par jour, entrées avec numéros de lot, sorties par client (client de la dernière palette du carton), solde ; lots en stock maintenant, date limite la plus proche d'abord (FEFO), périmés en rouge.
- Hors périmètre pour l'instant : inventaire physique (comptage et ajustement).

## Stan wysyłek — console des envois (26/10/2026)

- Komunikacja › « Stan wysyłek » (`/communication/outbox`, onglet à côté de Dystrybucja dokumentów et Historia wiadomości) : une tuile par file — e-mails aux clients, envois aux boutiques franchisées (proformas PDF + avis, décisions de réclamation), avis d'expédition aux boutiques, e-mails automatiques des règles, notifications de surveillance (Discord) — avec le nombre d'erreurs, ce qui attend et la date du dernier envoi réussi (une file qui ne réussit plus rien = tâche planifiée arrêtée ou accès refusé).
- Liste « Do obsłużenia » : « Błąd » = toutes les tentatives faites ; « Czeka » = en file plus de 30 min après son heure. Pour chaque position : document (proforma, WDT, facture, commande, réclamation), client, destinataire, erreur lisible (les erreurs AWS sont résumées, sans compte ni utilisateur IAM ; jetons et signatures masqués), tentatives, lien vers la source.
- « Ponów » : une seule position, une seule tentative de plus, envoyée par la tâche planifiée habituelle (pas de « tout renvoyer », rien n'est envoyé depuis la page). « Rozwiązane… » : classe une erreur avec un motif obligatoire (journal : qui, quand, pourquoi) ; elle reste visible dans le filtre « Rozwiązane » et peut encore être renvoyée.
- Dzisiaj › « Do zrobienia » (Administracja) : nombre d'envois à vérifier.

## Do obsłużenia — file des cas à traiter (26/10/2026)

- Zamówienia › « Do obsłużenia » (`/client-orders/queue`) : une ligne par cas, avec échéance (en retard en rouge, aujourd'hui en orange), client, postes responsables et action directe. Règles :
  - commande ouverte dont la date d'expédition est passée → Załadunek dnia du jour ;
  - commande ouverte sans proforma → « Wystaw proformę » (même action que la liste des commandes, avec confirmation) ;
  - proforma non payée dont le contenu ne correspond plus à la commande → « Nowa proforma » (même règle que la liste des commandes) ;
  - proforma non envoyée (ni au client ni au franchisé) → « Przygotuj e-mail » ;
  - rappel de paiement dû (niveaux 1–5 à 3, 7, 14, 21 et 30 jours, comme Przypomnienia płatności) → « Przypomnienie n/5 » ou « Oznacz jako opłaconą » ;
  - palettes prêtes pour les documents (14 derniers jours) → Wyślij dzień du jour ;
  - écart d'expédition à décider → Różnice i problemy dostaw ;
  - e-mail client en erreur → Stan wysyłek.
- Filtres : échéance (tout, en retard, jusqu'à aujourd'hui, 7 jours), règle, « Moje » (poste de l'utilisateur dans Stanowiska). La lecture ne modifie rien : un cas disparaît quand il est réglé.
- Dzisiaj › « Do zrobienia » compte les commandes, proformas, rappels et documents avec cette file (mêmes chiffres) et ouvre la file filtrée sur la règle.

## Tablettes : production générique, bascule entre présents, chauffeur, bureau (27/10/2026)

- **Tablette de production générique** : une tablette en mode atelier **sans groupe** (Tablet produkcji › Zarządzanie › Tablety) propose d'abord les groupes de production actifs (nom PL / FR, couleur, présents sur le total) ; on touche son groupe, puis son nom, puis on tape son PIN, et l'on entre dans la production **de ce groupe** (plan, recettes, stock, qualité, TRS, nouveaux produits). Le groupe touché reste sur la tablette (rangée de groupes au-dessus de l'équipe pour en changer) ; il part dans l'en-tête `X-Kiosk-Group` avant l'identification, puis dans le jeton de la personne (claim `grp`) — tous les services du groupe fonctionnent sans changement. Une tablette rattachée à un groupe garde ce groupe (l'en-tête est ignoré) ; badge passé avant de choisir un groupe : groupe principal de la personne. Membres d'un groupe : groupe principal ou équipe active du groupe. API : `GET /kiosk/groups`.
- **Changer de personne** (en-tête, toute tablette de production) : les personnes du groupe **en poste** (hors celle connectée ; sans PIN grisées), un toucher puis le PIN → on reprend au même onglet avec la nouvelle personne ; « Annuler » revient à la personne connectée.
- **Tablette chauffeur** : avant le PIN, liste déroulante des **tournées** du jour (véhicule, transporteur, heure de départ, clients, palettes ; proposée : la dernière choisie ou le QR, sinon le véhicule de la tablette), puis **chauffeur** dans la liste de tout le personnel, les chauffeurs (poste Kierowca) en tête, puis PIN. La tournée choisie devient le véhicule de la journée. API : `GET /driver/tours`.
- **Tablette de bureau (pointage)** : tout le personnel actif de l'entreprise, y compris les personnes sans service (section « Sans service » en fin de liste).

## Tablet hali « Mój dzień » : asystenci stanowisk produkcji (23/11/2026)

- **Après le PIN**, la tablette du groupe ouvre « Mój dzień » (`assets/js/workshop/hala.js`, `assets/css/hala.css`, API `/kiosk/hala/*`) : kafelki dans l'ordre fixe, seul « Teraz » actif — Co robię dziś (plan du jour de l'équipe, photo de la fiche, grande liczba, compteur « zrobione » = une partie par produit et jour, « Zepsute » : spalone / zły kształt / upadło → `/kiosk/waste`), Skanuj worki (code du sac cherché dans « Partie surowców » : bon → lot de la partie ; autre surowiec ou date dépassée → STOP rouge, rien d'enregistré ; inconnu → surowiec choisi), Schładzanie (thermomètre + minutnik, limites `hala.chill_target_c` / `hala.chill_max_minutes`), Sprzątanie (strefy du groupe), Pakuję (groupe d'emballage : zamówienie po zamówieniu, GRATIS « pakuj, nie skanuj »), Koniec dnia (« Zatwierdź dzień » = validation du jour du groupe, tâche « Dzień grupy »). Les autres écrans restent dans le menu (« Wszystkie ekrany tabletu », onglet « Mój dzień »).
- **Pomoc** sur chaque écran : wezwanie au brygadzista (un par groupe, motif zły worek / za ciepło). **Zmiana** (postes `hala.shift_lead_positions`) : état des groupes vert / or / rouge, wezwania (« Idę » → « Załatwione »), « Zatwierdź zmianę ».
- **ERP** : Tablety › « Tablet hali : kroki i strefy » (`/production/hala`, droit `hala` : Jakość, Kierownik produkcji) — étapes de chaque groupe et strefy sprzątania. Schładzanie hors limites et jours sans sprzątanie complet : éléments du « HACCP miesiąca ».
- Tables `n_hala_*` (migrations 247–249). Test : `php tests/hala_tablet_test.php`.

## Asystent produkcji : produire ou non, cette semaine (19/12/2026)

- Produkcja › « Asystent produkcji » (`/production/assistant`, droit `production` : Kierownik produkcji ; le CEO lit) : pour la semaine en cours, produit par produit, faut-il produire, combien et pourquoi. Mêmes règles que le plan de la semaine (`PlanningService::compute`), quantités en cartons ; la page ne modifie rien.
- Quatre compteurs : **Produkować** (nombre de produits, cartons, semi-finis), **Nie produkować** (stock suffisant ou pas de commande), **Poniżej stanu min.** (réassort du stock cette semaine), **Do sprawdzenia** (fiche MTS sans stock maximum, et produits avec une commande en retard).
- Tableau : produit (groupe, MTO / MTS), décision, à produire, pour les commandes, pour le stock, stock libre, en cours, min / max (MTS), « Dlaczego » (par exemple : commandes − stock, complément jusqu'à la partie entière, premier départ, commandes en retard ; semi-fini tiré des recettes ; sous le minimum, ou sous le minimum sans place en chambre froide). Une ligne « Do sprawdzenia » affiche « ? » et le lien « Uzupełnij kartę » (`/workshop/stock/mts`).
- Filtres Wszystkie / Produkować / Nie produkować / Do sprawdzenia et recherche par produit ou groupe. Notes au-dessus du tableau : plan déjà enregistré pour la semaine (le plan de la semaine compte alors ses quantités), produits commandés sans fiche de planification (absents du tableau), chambre froide qui limite le réassort.
- « Przelicz teraz » recharge la page (stock, commandes et production en cours relus) ; « Plan tygodnia » ouvre `/workshop/gantt`. Entrée aussi dans la recherche de pages. Test : `php tests/production_assistant_test.php`.

## Wyślij dzień : e-mail d'excuses pour les produits manquants (19/12/2026)

- Wyślij dzień, étape 2 : un client dont au moins un produit a été chargé en moins que commandé a le lien « E-mail z przeprosinami » (nouvel onglet, `/shipping/shortage-email/{client}?date=…`, droit `shipping`).
- Le lien ouvre le formulaire d'e-mail habituel, avec le modèle dans la langue du client (fr, nl, pl, en) : la liste des produits manquants, une ligne par produit (cartons manquants, commandés, chargés ; les surplus n'y sont pas), destinataire pris dans la fiche du client. Pas de pièce jointe : le formulaire n'a pas de bouton PDF et indique « Bez załącznika ». Envoi depuis le compte Logistyka, seulement après le clic d'envoi ; le retour mène à Wyślij dzień du même jour.
- Modèles par défaut créés par la migration 278 (type `shipment_shortage`), modifiables dans Komunikacja › Szablony. Test : `php tests/shipment_shortage_email_test.php`.

## Stany i palety : dates et impression des palettes (26/12/2026)

- **Onglet « Daty palet »** (`/logistics/stock?tab=dates`) : les palettes prêtes, avec le client, la commande du jour et le jour d'expédition modifiable dans la ligne (« Zapisz »). Plusieurs palettes cochées se déplacent ensemble (« Przenieś », motif facultatif). Nouveau jour : d'aujourd'hui à +90 jours. Une date passée est signalée « dzień minął — przenieś ». Un clic sur la ligne montre la composition de la palette à droite.
- Les palettes en préparation (« W budowie ») y figurent sans champ de date : elle se change une fois la palette fermée. Une palette partie ne change plus. Chaque changement est noté dans `n_pallet_date_change` (migration 279).
- Tri « wg dnia, potem klient » ou « wg klienta, potem dzień » (aussi par les en-têtes Klient et Dzień wysyłki ; un second clic inverse l'ordre). « Drukuj w tej kolejności » imprime dans le même ordre.
- **Impression** (`/logistics/stock/ready/print`) : « Drukuj » dans la colonne « Gotowe do wysyłki », ou « Drukuj wszystkie palety » en haut de la page (en préparation comprises, marquées « w budowie »). Par palette : une case à cocher, les produits, cartons, partie et date limite ; par client : la commande et le véhicule ; en bas, les signatures du magasin (dépôt) et du chauffeur. Sur la page : choix des palettes, de l'ordre (jour ou client) et d'un seul jour. L'impression ne modifie rien.
- Tests : `php tests/stock_pallet_dates_test.php`, `php tests/stock_ready_print_test.php`.

## Wyślij dzień : contrôle des avis et e-mail avec le WZ (26/12/2026)

- Le résumé de Wyślij dzień a une colonne « Powiadomienie po wysyłce » : ce que chaque client recevra après la création des documents. Elle ne bloque rien.
  - « Sklep (dane z WDT) » : boutique franchisée intégrée, avec au moins une commande du jour portant sa référence ;
  - « E-mail z WZ » : client hors réseau, avec la langue et l'adresse ;
  - « Dystrybucja dokumentów » : le WZ part déjà par cette règle, pas de second e-mail ;
  - « Brak powiadomienia » : rien ne partira, avec la raison (boutique sans accès, commandes sans référence…).
- **E-mail avec le WZ** : la case est **décochée par défaut** ; l'e-mail n'est préparé que pour les clients cochés à la main. Il part dans la langue du client (pl, en, fr, nl ; sinon fr), WZ joint, une seule fois par WDT. Si l'envoi automatique est coupé (`system.auto_send`), il reste en brouillon (« szkic »).
- Wysyłki i dokumenty : statut de l'e-mail par expédition et « Wyślij e-mail WZ » dans le menu, quand l'e-mail est en brouillon ou n'existe pas encore. L'archive des commandes montre le même statut.
- Modèles : Komunikacja › Szablony, « Wysyłka zamówienia » (type `shipment_notice`, migration 281). Un envoi interrompu passe en erreur au lieu de repartir seul, pour éviter un doublon chez le client. Test : `php tests/shipment_mail_test.php`.

## Livraisons aux boutiques : une livraison par WDT, statut lu chez la boutique (26/12/2026)

- **Envoi** : Wyślij dzień envoie à la boutique **une seule livraison par WDT**, avec toutes ses commandes. « Powiadom sklep » (archive) fait de même pour un WDT dont les commandes sont encore « Oczekujące ».
- **Renvoi** (Archiwum, `/client-orders/archive`) : « Wyślij ponownie całą dostawę » envoie une nouvelle version avec les lignes actuelles du document. Pour une commande sans livraison groupée : « Wyślij dane z WDT » ou « Wyślij ponownie dane z WDT ». Possible tant que la commande est « W transporcie » et que la boutique n'a pas commencé la réception. À côté : état de l'envoi (oczekuje, w trakcie, potwierdzona, błąd) et numéro de version.
- **Verrous** : une commande déjà dans une livraison envoyée ne change plus de WDT, de client, de référence ni de statut à la main. Dès que la boutique commence la réception, l'édition et le renvoi sont bloqués (« Sklep rozpoczął przyjęcie »).
- **Statut de la boutique** : lu toutes les heures (`Bin/shipments_retry.php --statuses`), pour les 100 dernières livraisons ouvertes et celles dont une palette manquante n'est pas expliquée. L'archive montre le statut de la boutique et l'heure de lecture, les palettes reçues sur le total, et « Różnice i uwagi sklepu ». Une livraison reçue passe la commande au statut « Przyjęte przez sklep » (6), compté comme livré ; « Zrealizowane » (confirmé par le chauffeur) n'est pas remplacé.
- Une commande de la liste de compléments s'affiche « W przygotowaniu » chez la boutique et « Sklep : W przygotowaniu » dans la liste des commandes.
- La lecture horaire ne tourne que si les boutiques sont rebranchées (`deploy/boutiques.reconnect`), hors cohabitation avec l'ERP d'origine, et si `system.auto_send` n'est pas à 0.
- Outils : `php Bin/shipments_retry.php --inspect` et `--recover-reviewed-id=N`. Schéma : migration 280. Tests : `php tests/shipment_version_flow_test.php`, `php tests/shipment_retry_test.php`, `php tests/shipment_status_pull_test.php`.

## Przelicz różnice (26/12/2026)

- Wysyłki i dokumenty, menu d'une expédition qui a un document de différences : « Przelicz różnice » recalcule ce document depuis les proformas payées et le WDT. Les motifs saisis à la main restent. Test : `php tests/rebuild_shipping_difference_test.php`.

## Réclamations de livraison par palette (26/12/2026)

- Une palette manquante (« Brak palety ») ou une différence à la réception (« Rozbieżność przy przyjęciu dostawy »), signalée par la boutique, arrive dans les réclamations comme « Reklamacja dostawy », avec le document de livraison et la palette (« bez palet (faktura) » pour une livraison sur facture).
- La réclamation mène à la livraison dans l'archive (« Dostawa i palety w archiwum »), et l'archive liste les réclamations de chaque livraison à côté des palettes.
- **Palette retrouvée** par la boutique : la réclamation encore ouverte est fermée toute seule (statut Odrzucona, « wycofana przez sklep » avec la date) et ne peut plus être décidée. Si une décision était déjà prise, elle n'est pas modifiée : le cas est à revoir à la main.
- Schéma : migration 282. Test : `php tests/delivery_claim_import_test.php`.

## Plan dnia (Dzień wysyłki) : commandes d'une palette, vraies palettes de la hala (28/12/2026)

- **D'où viennent les kartony d'une palette** (`/logistics`, clic sur une palette de la carte client) : sous le contenu de la palette, un tableau par produit avec une ligne par commande du jour (numéro, « (gratis) », référence, statut, kartony), puis « Razem » s'il y en a plusieurs. Les kartony sont ceux de toute la journée du client pour ce produit, pas seulement ceux de cette palette. Le numéro ouvre la commande dans un nouvel onglet.
- Une commande déjà partie compte dans le chargement de son jour, mais « Zamówienia » ne la montre plus : son statut est écrit en rouge avec « · archiwum » (par exemple « W transporcie · archiwum »).
- **Jour d'une commande** (Plan dnia, tablette logistique, liste des jours d'envoi) : une commande avec WDT compte au jour d'expédition de sa WDT, même si sa date d'envoi est changée ensuite dans le formulaire (WDT sans date : la date d'envoi). Une commande fermée sans WDT dont la date d'envoi a été repoussée après sa fermeture ne compte plus dans aucun jour.
- **Vraies palettes de la hala** : une palette ouverte sur la tablette porte un client et un jour ; elle est rapprochée des palettes calculées depuis les commandes.
  - Tuile « Palety rzeczywiste (hala) » : vraies palettes / palettes calculées, « gotowe », « w budowie », kartony, et « ponad projekcję » (en trop).
  - Sous chaque palette calculée : le numéro de la vraie palette (`P-…`), en vert si elle est prête ou partie, en orange avec kartony / prévus si elle est en construction ; « brak » s'il n'y en a pas.
  - Palette en trop, sans place dans le calcul : dessinée à part, en pointillés rouges, avec un lien vers Stany i palety.
  - Par client, « Palety z hali » (état, dernier scan d'une palette en construction, contenu, poids, palette calculée correspondante, « bez zamówienia na ten dzień » pour un produit non commandé) et « Produkty : zamówione / na paletach » (commandé, sur palettes, « Do spaletyzowania », « za dużo »).
  - Une palette d'un client sans commande ce jour-là donne une alerte : vérifier le client et le jour de la palette sur la hala.
- Règle de rapprochement (`RealPalletMatcher`) : une palette d'un seul produit va à une palette pleine calculée du même produit ; sinon à la palette libre qui partage le plus de kartony. Une palette ouverte encore vide prend la première place libre. Un carton déplacé ne compte que sur sa dernière palette. Ce rapprochement ne modifie rien.
- Tests : `php tests/logistics_pallet_orders_test.php`, `php tests/logistics_loading_day_test.php`, `php tests/logistics_real_pallets_test.php`.

## Historia zmian d'une commande : nom de l'utilisateur (28/12/2026)

- `/client-orders/{id}/changelog` : un compte sans nom affiché ni nom apparaît avec son identifiant de connexion, ou « Użytkownik #id » si le compte n'existe plus. « System / API » ne désigne plus que les écritures sans utilisateur. Test : `php tests/order_changelog_user_test.php`.

## Points ouverts (données réelles à fournir)

Les écrans existent ; ce qui manque, ce sont les données réelles de l'atelier (la copie de test tourne sur une démo réaliste).
Les points 1 à 4 se remplissent en une fois avec le **tableau à remplir** : Produkcja › Tabela do wypełnienia
(`/workshop/data-sheet`). On télécharge un Excel pré-rempli (feuilles Stanowiska, Zmiany, Zespoły, Trasy, Parametry, avec
listes de choix et mode d'emploi PL / FR), on le complète hors ERP, puis on le renvoie : aperçu ligne par ligne (nouveau,
modifié, inchangé, erreur), puis « Zastosuj » enregistre tout ou rien par les services habituels (mêmes contrôles, journal).
Une ligne retirée du fichier n'est jamais supprimée. API : `GET /referentiels/data-sheet`, `POST /referentiels/data-sheet/preview`
et `/apply` (`DataSheetService`).

1. Liste réelle des machines, robots, fours, chambres de pousse et froid, avec leurs capacités : Produkcja › Stanowiska i coboty (25 postes de démonstration aujourd'hui).
2. Heures de départ des camions par tournée : Logistyka › Trasy (champ heure de départ).
3. Shifts réellement ouverts et effectifs par groupe : Produkcja › Zespół.
4. Capacité du surgélateur : paramètre `cold.freezer_capacity_cartons` (0 = non renseignée aujourd'hui, donc non limitée).
5. Bucket Cloudflare R2 pour les photos (`R2_PUBLIC_BASE_URL`).

Réglés depuis : le pointage (tablette fixe, QR au téléphone, questions de validation) et la frontière MTO / MTS (choisie produit par produit dans Karty produktów).
