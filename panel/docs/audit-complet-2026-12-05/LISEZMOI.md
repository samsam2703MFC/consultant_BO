# Audit complet du dashboard magasin — 05/12/2026

Demande de Sam (05/12/2026) : « faire un audit complet et profond (sous-fonction, fonction, sous-formulaire, formulaire) :
que tout est fonctionnel, au bon design system… tester toutes les fonctions, chercher les bugs, les améliorations ».

Le dashboard magasin (`/dashboard`) et ses applications (`/production`, `/tablette`, `/employee`, `/resultat-mobile`,
`/bureau`) ont été découpés en neuf parts. Pour chacune, toutes les fonctions ont été essayées, le code relu et l'écran
comparé au design system. La méthode est dans `METHODE.md`.

Moyens de vérification :
- au banc : TF Buddy simulé, données fictives, chaque écriture lue à son arrivée ;
- sur les vraies données : en lecture seule (GET), toute autre méthode bloquée avant de partir ;
- les tests de chaque part.

Aucune écriture n'est partie vers TF Buddy ni vers le cockpit en ligne. Les captures du dépôt viennent toutes du banc.

## Les neuf parts

| Part | Rapport | Fonctions | ok | Bloquants | Majeurs | Mineurs | Design | Améliorations |
|---|---|---|---|---|---|---|---|---|
| 1. La journée (Opérationnel, Tâches, Commandes, Production) | `1-la-journee.md` | 216 | 172 | 0 | 2 | 5 | 7 | 9 |
| 2. Mon équipe | `2-mon-equipe.md` | 164 | 122 | 4 | 3 | 11 | 7 | 6 |
| 3. Les chiffres (Rapports, Trésorerie, Semaine, Mois, Année) | `3-les-chiffres.md` | 130 | 102 | 4 | 1 | 5 | 4 | 5 |
| 4. Caisse et Factures | `4-caisse-factures.md` | 174 | 132 | 1 | 4 | 8 | 5 | 9 |
| 5. Vendre : Analyse, Produits, Promotions, Concurrence | `5-analyse-produits.md` | 208 | 167 | 2 | 1 | 7 | 5 | 5 |
| 6. Clients, Offres, Livraison | `6-clients-offres-livraison.md` | 282 | 247 | 0 | 4 | 8 | 8 | 8 |
| 7. Achats | `7-achats.md` | 182 | 141 | 3 | 3 | 10 | 9 | 6 |
| 8. Marketing | `8-marketing.md` | 200 | 153 | 0 | 4 | 17 | 7 | 9 |
| 9. Transversal (rail, barre du haut, accès, Réglages, téléphone) | `9-transversal.md` | 216 | 162 | 1 | 1 | 8 | 13 | 6 |
| **Total** | | **1 772** | **1 398** | **15** | **23** | **79** | **65** | **63** |

Les correctifs du 04/12/2026 tiennent dans toutes les parts : aucune régression.

## Les bloquants (15)

**Sécurité et accès**
- 2 · B4 · Les fiches de l'équipe (numéro national, IBAN, photo de la carte d'identité) se lisaient sans connexion.
  **Corrigé et en ligne le 05/12/2026** : 401 sans identité, 403 pour un autre magasin.
- 9 · B1 · Un numéro de magasin décimal ou booléen dans le corps JSON passe la garde d'accès.
- 7 · B3 · Sans `shop`, la liste des réclamations rend celles de tout le réseau à une session de magasin.

**Écritures avec le compte du cockpit**
- 3 · B5 · « Ajouter un frais » et « Annuler cet ajout ».
- 5 · B2 · « + Relevé terrain » de la page Concurrence.

**Chiffres faux**
- 2 · B1 · Une prolongation de maladie recompte le salaire garanti depuis le premier jour.
- 2 · B2 · L'assistant de la semaine sort du budget le coût payé d'une personne absente.
- 2 · B3 · Fiche › Heures et coût : les absences payées disparaissent.
- 3 · B1 · Le CA d'un jour et d'un mois n'est pas le même partout.
- 3 · B2 · Le P&L hors TVA retire une TVA trop haute.
- 3 · B3 · Un montant tapé « 1.234,56 » devient 1,23 €.
- 5 · B1 · Le food cost compte comme connus des coûts de recette incomplets : au magasin 3, du 01 au 04/12, 40,8 % à
  l'écran pour au moins 46,4 %.
- 7 · B1 · Une réclamation est chiffrée au prix d'achat d'un autre magasin.
- 7 · B2 · Reçues : « Valeur reçue HT » montre la valeur commandée tant que le détail est fermé.

**Saisie perdue**
- 4 · B1 · Revenir sur un client déjà ouvert (Factures) lui fait perdre ses tickets cochés, son délai et sa remise : la
  facture partait à 14 jours sans remise pour un client à 30 jours et 5 %.

## Les majeurs (23)

| Part | Point |
|---|---|
| 1 | B1 Double clic sur Enregistrer : deux affectations · B2 Tâches au téléphone : la page s'élargit |
| 2 | B5 « Retirer de l'horaire » supprime aussi les services passés · B6 Le budget compte les heures à 0 €/h · B7 La matrice de départ écrase sans confirmer |
| 3 | B4 Les documents de transfert ne sont jamais refaits dès 1 000 € (« 5 824.73 », espace des milliers) |
| 4 | B2 Recherche par n° de ticket : presque tout sort · B3 Un clic qui suit une saisie est perdu · B4 Facture composée sans prix unitaire HT ni remise · B5 Le Contrôle accepte le compte d'un autre magasin |
| 5 | B3 Fiche ouverte depuis Développement : « + » et « − » mettent le prix à 0,05 €, et il s'écrit |
| 6 | B1 « Passer en entreprise » écrit les conditions avec le compte du consultant · B2 Valider un bureau perd les champs saisis · B3 La recherche de Livraison perd la frappe · B4 Le premier clic sur « Vérifier la TVA » est perdu |
| 7 | B4 Une saisie suivie d'un clic est perdue · B5 La première lettre de la TVA et du nom passe à la fin · B6 Une lecture de la fiche matière appelle `/recipes/{id}/flatten`, une écriture de TF Buddy |
| 8 | B1 Le retour de Stripe mène à une page absente · B2 Une date tapée au clavier devient l'an 0002 · B3 L'échec du PDF du Bon de commande est caché · B4 Le Bon de commande tombe : `/bon/produits` met 22 à 25 s pour un délai de 25 s |
| 9 | B2 `POST /helpdesk/magasin` renvoie la demande après un échec, même sans réponse |

## Ce qui revient d'une part à l'autre

| Défaut | Où |
|---|---|
| Un re-rendu pendant l'événement perd la frappe ou le clic | 4 B3 · 6 B2, B3, B4 · 7 B4, B5 · 8 B2, B5, B7 |
| Une écriture avec le compte du cockpit | 3 B5 · 5 B2 · 6 B1 |
| Le jeton d'un autre magasin pas refusé en lecture | 4 B5 · 9 B9 |
| Un montant mal lu (milliers, virgule) | 3 B3, B4 · 5 B7 · 8 B17 |
| « Aujourd'hui » en UTC | 3 B6 · 8 B14 · 9 B10 |
| Pluriels et élisions (« 1 promotions », « de octobre ») | 2 B17 · 3 B8, B10 · 5 B8, B9 · 8 B9, B15 |
| Échap ne ferme pas | 5 B4 · 9 B5 |

## Les correctifs

Sam (05/12/2026) : « Pour le moment effectue tout sauf Stripe ». Tout ce que l'audit a trouvé est corrigé, part par part,
sauf ce qui touche Stripe (part 8 : B1, B10). Les améliorations qui demandent un choix sont « à décider ». Chaque part a
son rapport de correctifs et ses captures avant / après, prises au banc : `correctifs/`.

| Part | Rapport | Faits | Pas faits | À décider |
|---|---|---|---|---|
| 1. La journée | `correctifs/1-la-journee.md` | 20 | 0 | 4 |
| 2. Mon équipe | `correctifs/2-mon-equipe.md` | 30 | 0 | 2 |
| 3. Les chiffres | `correctifs/3-les-chiffres.md` | 15, et B1 en partie | 0 | 5 |
| 4. Caisse et Factures | `correctifs/4-caisse-factures.md` | 24 | 0 | 6 |
| 5. Vendre | `correctifs/5-analyse-produits.md` | 18 | 0 | 4 |
| 6. Clients, Offres, Livraison | `correctifs/6-clients-offres-livraison.md` | 26 | 0 | 3 |
| 7. Achats | `correctifs/7-achats.md` | 30 | 1 (A3, sans objet) | 1 |
| 8. Marketing | `correctifs/8-marketing.md` | 31 | 2 (Stripe : B1, B10) | 4 |
| 9. Transversal | `correctifs/9-transversal.md` | 27 | 0 | 5 |
| **Total** | | **221** | **3** | **34** |

Les quinze bloquants sont corrigés, B1 de la part 3 en partie (voir « À décider »). À la réunion des neuf branches,
quatre points de plus ont été corrigés :
- la marge de la page Marketing ne compte plus un coût de recette incomplet (suite de B1, part 5) ;
- les résumés du jour se gravent par lots de 60 (suite de B1, part 3) ;
- la zone du graphe des Promotions n'a plus de hauteur négative (erreur de console, vue à l'essai d'ensemble) ;
- une écriture au Marketing restée sans réponse n'est plus renvoyée (`cmAppel`).

Tests : 126 fichiers de tests, tous verts sauf `consultant/bin/tests_ia_assistant.php`, qui échouait déjà avant ce lot
(ses dates sont écrites en dur, novembre 2026, contre une fenêtre de 30 jours ; hors audit). Essai d'ensemble au banc :
les 39 pages du rail et leurs onglets, sans erreur de script.

### Ce qui change pour le magasin

- **Le chiffre d'affaires est celui du rapport de caisse (Z)** au Jour, à la Semaine, au Mois, à l'Opérationnel et au
  téléphone. Exemple, Gosselies le 03/12 : 2 938,16 € au lieu de 3 137,30 €.
- **La prolongation d'une maladie** se compte depuis le début de l'incapacité (exemple du banc : 651 € au lieu de 758 €
  pour la deuxième semaine d'un·e ouvrier·ère).
- **Un prix sous la moitié du prix en caisse est refusé** (à confirmer par Sam).
- **« Retirer de l'horaire »** ne supprime plus que les services à venir.
- **Les frais** s'ajoutent avec le compte du magasin, plus avec celui du cockpit.
- **Un compte TF Buddy d'un autre magasin est refusé** dès la connexion.

### Les décisions de Sam (05/12/2026)

Sam : « prends point par point et je dis oui ou non ». Chaque point accepté a son avant / après avant d'être codé :
`../maquettes/decisions-audit-complet/<NN>-<sujet>/` (`NOTE.md`, `avant.png`, `apres.png`, `planche.png`).

| N° | Part | Point | Décision de Sam |
|---|---|---|---|
| 01 | 1 | A4, P&L du jour avant la fermeture | oui : « provisoire » jusqu'à la fermeture, frais au prorata des heures d'ouverture écoulées |
| 02 | 1 | A5, `/production` sans magasin (siège) | oui : le dernier magasin choisi sur le poste, sinon la liste |
| 03 | 1 | A6, un seul CA sur l'Opérationnel | oui : une lecture pour toutes les cartes, avec son heure |
| 04 | 1 | commande du webshop payée en ligne dite « remise » | oui : lire une vraie commande (lecture seule), puis adapter la règle |
| 05 | 2 | rechute d'une maladie dans les 14 jours | oui : demander « même maladie ? » ; le compte des jours reste à confirmer par le secrétariat social |
| 06 | 2 | A1, taux horaire dans Nouvelle personne | oui : un champ facultatif, écrit juste après la création, compte du magasin |
| 07 | 3 | reste de B1 : Année, série des semaines | oui : l'Année au Z de chaque mois, la série des semaines aussi (la moisson de nuit regrave les jours sans Z) ; l'Analyse reste à part |
| 08 | 3 | Efficacité | oui : au CA du rapport de caisse, comme ailleurs |
| 09 | 3 | A2, dire la source du CA | oui : une ligne grise, seulement quand un jour reste sans Z |
| — | 3 | A4, un lecteur de montants commun | non : les trois lecteurs restent |
| 10 | 3 | A5, « pages de TF Buddy telles quelles » | oui |
| 11 | 4 | A6, note de crédit composée pour un prix | oui (ne s'essaie qu'au banc) |
| — | 4 | A7, entier pour une pièce non divisible | attendre TF Buddy (question ajoutée ci-dessous) |
| — | 4 | A9, langue de la facture selon le client | demander à TF Buddy une langue sur la fiche du client |
| 12 | 4 | reste d'A2 : noms de fichier des Produits et de la Production | oui : la même règle, `_TF-Buddy` |
| 13 | 4 | D2, émojis et « ⌀ » des libellés de TF Buddy | oui : retirés à la composition, « diam. » |
| 14 | 4 | D2, pied des « Factures reportées » | Gotham partout |
| 15 | 5 | A1, le CA HT de TF Buddy (`sales_net`) dans l'Analyse | oui |
| 16 | 5 | A5, écart invraisemblable des Prix comparés | oui : au-delà de ±50 %, « unité à vérifier », et deux moyennes |
| 17 | 5 | reste d'A2, prix sous le coût de recette | oui : « marge négative : −X € par pièce » et une case à cocher avant « Adapter » |
| 18 | 5 | reste d'A3, comptage dix fois le stock attendu | oui : la case dit le nombre et l'écart |
| — | 5 | le plancher d'un prix (la moitié du prix en caisse) | gardé |
| — | 6 | A5, aucune tournée publiée pour Gosselies | Sam les publie dans TF Buddy |
| 19 | 6 | A8, le banc garde toutes les écritures des clients et des offres | oui |
| 20 | 6 | la société d'une demande de bureau créée par le compte du cockpit | oui : le compte du magasin seul, à la validation, une fois vérifié dans le code du panel TF Buddy que ce compte en a le droit ; le questionnaire public garde le compte du cockpit |
| 21 | 7 | A2, un test d'écran de la frappe | oui : un script lancé à la main au banc, hors des tests du déploiement |
| — | 8 | D6, « Á EMPORTER » dans le logo | Sam envoie le bon fichier (PNG 708 × 121, fond transparent) |
| — | 8 | A1, le cockpit en https | Sam donne un nom de domaine ; certificat et redirection préparés, activés à son accord |
| 22 | 8 | A3, QR : la réputation d'un seul magasin | oui |
| 23 | 8 | A7, conflit de version dans la Boutique | oui : « Relire la version de TF Buddy », la saisie gardée, les champs changés en couleur |
| 24 | 9 | D13, 422 couleurs et 44 ombres en dur de `dashboard.css` | oui : un lot à part, page par page, captures avant / après |
| 25 | 9 | A3, plafond du prix d'un produit composé | avertir au-delà de 100 €, sans refuser |
| — | 9 | A5, « Déposer » au coffre sur le téléphone | gardé : exception voulue (la photo d'un document), écrite dans `panel/CLAUDE.md` |
| — | 9 | D6, carré des vidéos sans compteur | validé |
| 26 | 9 | D10, encre crème des couvertures | oui : un jeton |
| 27 | DS | le filtre choisi (`.filter.is-on`) | le liseré partout (bordure bordeaux, fond à peine teinté), plus d'aplat ; avant / après sur une page d'abord ; les filtres des Tâches suivent |

Reste à demander : les comptes de plusieurs magasins (`/panel/auth/switch-shop` du panel, pas utilisé ; depuis ce lot,
le compte d'un autre magasin est refusé à la connexion). À surveiller en ligne : un jeton qui ne dit pas son magasin est
refusé (part 9).

### À dire à TF Buddy et au Marketing

- La TVA écrite « TTC × taux » (tickets, daily-summary, monthly-summary) : 6,00 € au lieu de 5,66 € pour 100 € à 6 %.
- Trois chiffres d'affaires pour le même jour : `income` (3 137,30 €) et `sales_before_corrections` (2 938,16 €), mêmes
  tickets. La somme de `product-category-groups` ne tombe sur aucun des deux.
- `PATCH /employees/{id}` accepte un nom vide.
- `GET /panel/sales-anomalies` prend le magasin du jeton, sans paramètre.
- Les lignes d'une facture ne séparent pas la remise du produit de celle du client.
- Garder `margin_status` et `cost_unknown` sur chaque ligne des ventes par produit.
- L'écart moyen du benchmark compte des relevés à une autre unité (au kilo contre la pièce).
- Une valeur livrée dans la liste des commandes livrées ; `document_type` / `document_number` à confirmer.
- Une commande du webshop payée en ligne porte un `id_transaction` dès le paiement, avant d'être remise (lu le
  05/12/2026, GET seulement, deux magasins, 53 commandes du webshop : 4 à venir ont déjà leur ticket ; 17 des 48 dont
  l'heure est passée ne sont jamais marquées remises). La question n'est plus à poser ; la règle du cockpit s'adapte
  (décision 04).
- Une correction de vente accepte-t-elle une quantité décimale pour une pièce non divisible ? (décision de Sam du
  05/12/2026 : la règle de l'entier attend la réponse.)
- Une langue sur la fiche du client, pour choisir celle de sa facture (FR / NL / EN).
- Au Marketing : les produits du bon de commande (`catalogue-products?direct=1`) mettent 22 à 25 s.

### Hors de l'audit, vu en passant

- `consultant/bin/tests_ia_assistant.php` : dates en dur, à rendre relatives.
- Le CA net du consultant (`ca_net_mois`) et la vérification du CA (`con_verif_ca.caisse_tva`) gardent la TVA
  « TTC × taux ». La tablette Objectifs compte encore le CA de margin-heatmap.
- Des gestionnaires lisent encore le magasin largement (`achShop`, `frais.php`, `production_flux.php`,
  `prix_produit.php`, `revue_soir.php`, `benchmark.php`) : la garde les couvre. Trois lectures acceptent encore un jeton
  qui ne dit pas son magasin (`campagnes_tfb.php`, `frais.php`, `production_flux.php`).
- Mon équipe : l'éditeur de service a deux boutons primaires ; le nom et le taux d'un extérieur redessinent la fenêtre
  d'absence ; les rubans des paliers gardent leur forme.
- Le « NOUVEAU » des nouveautés (Formations) et le liseré de la ligne choisie au coffre.
