# Imprimés et catalogues : Trooper (A) contre le tableau de bord L'Atelier (B)

Lecture seule. Ce qui n'a pas été ouvert est marqué « non vérifié ».

## 1. Résumé

1. Le moteur de Trooper est un portage du module Marketing de consultant_BO (en-tête de agenci_catalogues_regles.php : smallestFormat, autoPages, organise, fill, resize). Le tableau de bord de L'Atelier utilise déjà ce module, via le relais du cockpit (panel/src/catalogues_magasin.php).
2. Au lot 1, Trooper n'a donc presque rien de plus que L'Atelier pour un franchisé. Ses lots 2 à 4 (Troop, versions par magasin, affiche, bon, catalogue en ligne) sont prévus mais non faits ; L'Atelier a déjà QR, affiche, bon de commande et catalogue en ligne.
3. Ce que Trooper a en plus se réduit à : l'import CSV des produits et des promotions (utile hors L'Atelier), l'édition de la charte des catalogues avec versions et contrôles avant publication, l'aperçu au format fini, le feuilletage par double page, la copie « depuis un catalogue ».
4. L'Atelier est nettement devant : produits et prix lus du webshop, promotions TFBuddy, catalogues reçus de la marque (« tel quel » ou « adapter »), validation guidée, QR et lien public, affiche, bon de commande, médiathèque réseau.
5. Recommandation : ne pas porter Trooper vers L'Atelier. Reprendre au plus 2 ou 3 idées de confort (voir section 4).

## 2. Ce que Trooper a en plus

| Fonction | Ce que fait Trooper (fichier) | L'Atelier aujourd'hui (fichier) | Intérêt franchisé | Où dans le tableau de bord | Effort | Dépendance |
|---|---|---|---|---|---|---|
| Import CSV des produits | pages/produits.php + agenci_produits.php : colonnes ref, nom, catégorie, prix (centimes), TVA, date de dispo ; réimport met à jour par réf., le produit absent passe inactif ; erreurs ligne par ligne, 2 Mo max | Aucun import : les produits sont ceux du webshop, à ses prix (catalogue.js, étape Gammes ; relais /dashboard/catalogues/produits) | Faible : le webshop alimente déjà tout | Inutile ; au mieux un produit « hors webshop » | M | Marketing, TF Buddy |
| Promotions saisies à la main | pages/produits.php : remise en % ou lot à prix fixe, dates du/au | Promotions lues dans TFBuddy, un interrupteur chacune, vignette importable (catalogue.js, rendrePromos) | Faible : déjà couvert, en mieux | Aucun | S | TF Buddy |
| Charte des catalogues éditable avec versions | pages/catalogue-charte.php : 4 pages de la marque, 3 gabarits, brouillon puis publier, contrôles « Avant de publier » bloquants, version figée par « Imprimé » | Charte lue du Marketing, figée à l'impression (catalogue.js, note « Quatre pages sont celles de la charte ») ; l'édition se fait côté siège dans le Marketing (non vérifié : écran d'édition) | Faible : c'est un outil siège | Portail Marketing, pas le dashboard magasin | L | Marketing |
| Aperçu au format fini | catalogue-imprimer.php mode apercu (feuille = format fini) | Mode « proof » : PDF léger à partager (catalogue.js, ligne 489) | Faible : équivalent | Étape Export PDF, déjà là | S | Marketing |
| Feuilleter en doubles pages | catalogue.php étape 6 : vue double page, pagination, vignettes | « Un clic sur une page l'ouvre en grand » (catalogue.js, étape Validation). Vue en double page : non vérifié | Moyen | Étape Validation | M | Marketing |
| Contrôles avant impression, par page | agenci_catalogues.php wsm_ai_catalogue_controles : alertes (produits sans place, retirés, plus dispos, promo échue, descriptions NL manquantes, charte non publiée), questions (pages vides, sans photo, sans prix), avec numéros de page | Étape Validation : « points calculés par le Marketing », à marquer « vus » ; le Marketing a les mêmes règles à l'origine. Liste exacte des points : non vérifiée | Moyen si un contrôle manque | Étape Validation | S | Marketing |
| Copie d'un catalogue existant | catalogue.php, action « depuis » : nouveau catalogue à partir d'un autre | « L'adapter à ma boutique » (copie d'un catalogue de la marque) ; dupliquer un de MES catalogues : non vérifié | Faible | Liste des catalogues | S | Marketing |
| Troop (assistant IA) | Lot 2 : annoncé, non fait. L'écran « Questions » est un texte d'attente (catalogue.php, ligne 330) | Aucun | Moyen, mais n'existe pas encore | Étape Présentation | L | Aucune (à créer) |

## 3. Ce que L'Atelier a en plus

- Produits et prix lus du webshop de la boutique (écart avec le prix comptoir signalé), sans fichier à importer.
- Promotions et bundles lus dans TFBuddy, plus la disponibilité (période, délai de commande) en pied de page.
- Catalogues reçus de la marque : « Le prendre tel quel » (étapes 2 et 3 verrouillées) ou « L'adapter à ma boutique » (copie détachée), avec adresse, horaires et QR de la boutique déjà posés.
- Catalogue en ligne : lien public permanent, « Nouveau lien » qui révoque l'ancien, QR en PNG 1000 px, partage, affiche A4 du magasin (titre libre) avec QR.
- Bon de commande (bon.js) : produits cochés du webshop, 1 ou 2 langues, jours et heures de retrait, délai, acompte, dates limites des fêtes, retrait et livraison, logo, QR obligatoire.
- Médiathèque du réseau et de la boutique pour la place libre ; import de photo de promotion.
- Impression : PDF imprimeur (fond perdu, traits de coupe), livret A4 sur sa propre imprimante, PDF léger ; FR, NL ou FR + NL (deux fichiers) ; quantité notée « Imprimé · N ex. ».
- Textes de présentation en FR et NL par gamme ; 9 mises en page (dont 1 image, 2 images, mosaïque).
- Raccordement au portail Commercial : le siège envoie le catalogue d'un magasin par e-mail avec son lien public (commercial/src/commercial.php, ep_sm_catalogues, wr_sm_catalogue_lien).
- Maquettes validées : panel/docs/maquettes/catalogue-bon-commande, bon-de-commande, catalogue-descriptions.
- Langues : fr et nl seulement des deux côtés (WSM_AI_CAT_LANGUES = fr, nl) ; pas de polonais dans le code des catalogues.

## 4. Recommandation

1. Vérifier, plutôt que porter : comparer la liste des points de la Validation de L'Atelier (Marketing) aux contrôles de Trooper, et n'ajouter que ceux qui manquent (promo échue, produit retiré, description NL manquante). Effort S, côté Marketing, haut intérêt si un cas manque.
2. Feuilleter en doubles pages dans l'étape Validation, si ce n'est pas déjà le cas (non vérifié) : le franchisé voit son livret comme imprimé. Effort M, côté Marketing.
3. Dupliquer un de ses propres catalogues (« repartir de l'an dernier ») dans la liste du dashboard, si absent (non vérifié). Effort S, via l'API du Marketing.

Fichiers lus : Trooper : generique/trooper/pages/{catalogue,catalogues,catalogue-charte,catalogue-imprimer,produits}.php, generique/backoffice/php-api/agenci_catalogues*.php, agenci_produits.php, docs/superpowers/plans/2026-12-11-trooper-imprimes-catalogues-lot-1.md. L'Atelier : panel/public/dashboard/catalogue.js, bon.js (en-têtes), panel/src/catalogues_magasin.php, commercial/src/commercial.php. Non lus en détail : le serveur Marketing lui-même, les PDF et PNG de docs/trooper-imprimes-catalogues.
