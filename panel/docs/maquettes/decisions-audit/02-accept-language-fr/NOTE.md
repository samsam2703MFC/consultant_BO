# 02 · Demander les textes de TF Buddy en français : `Accept-Language: fr` (audit du 04/12/2026, part 1, point 5 bis)

**Fait le 04/12/2026 : `Accept-Language: fr` sur les lectures seules** (`shared/src/panel_api.php:105-109`, dans `PanelApi::http`) ; test `panel/bin/tests_tfb_langue.php` (7 ok) ; `code.png` (`CURL_CA_BUNDLE=… node capturer.cjs code` : le vrai `PanelApi`, GET par le proxy → « 401 · Token invalide »).

**La question.** Le cockpit n'envoie aucun en-tête de langue à TF Buddy (`panel_api.php:101`). Faut-il demander `fr` ?

**Mesuré** (`planche.png` ; GET par le proxy, magasin 3, sans en-tête, `fr`, `nl`). Sans en-tête, TF Buddy rend ses messages en polonais et ses données en français. Avec `fr`, seul le message traduit change : le refus 401 « Token nieprawidłowy » devient « Token invalide ». Identiques : les codes (`NO_ORDERS_FOR_PICKUP_DATE`), le mode de remboursement (`CASH`), les raisons de perte (`damage`…), les catégories, les gammes, le PDF du jour. Les erreurs de validation (« Data początkowa nie może być późniejsza niż końcowa. ») restent en polonais même avec `fr`.

**Le gain à l'écran.** Le dashboard montre ce message en clair : « Réponse de TF Buddy : HTTP 401 : Token nieprawidłowy » d'une carte de refus (`pclMotif`, `clients.js:673`) et « (motif) » quand une lecture du Mois manque (`rapports.js:241`).

**Le panel TF Buddy.** Il envoie la langue de l'utilisateur sur chaque requête, écritures comprises (`core/ApiClient.php:45-50`).

**Ce qui est fait.** `fr` sur un GET sans corps dont l'adresse ne dit pas déjà sa langue (`lang=`, `language=`, `locale=`) : `get`, `sondeGet`, `requete` / `sonde` en GET, donc `tfaAppel`, `pclTf`, `achLire`. Les écritures et la connexion restent sans en-tête : leur effet est inconnu (la langue d'un e-mail ou d'un PDF que TF Buddy envoie), et rien ne le demande. Le binaire en POST garde sa langue (`binairePost`, Factures ZIP).

**Vérifié.** Aucun code ne compare un message polonais ; les comparaisons portent sur des codes (`ORDER_NOT_FOUND`, `NO_ORDERS`, `pclRefus`), inchangés avec `fr` là où on a pu le voir. Tests : `tests_tfb_langue.php`, `consultant/bin/tests_panel_reessai.php`, noms globaux, chargement.

**Incertain.**
- `ORDER_NOT_FOUND` (`campagnes_tfb.php:491`) avec `fr` : pas lisible par le proxy ; à relire après la mise en ligne (une campagne d'un autre magasin doit rester refusée).
- Les lectures de front (`getParallele` :179, `getParalleleDetail`), `sondeTexte`, `binaire`, `fichiers` et le compte du magasin (`tfbmPost`, `tfb_magasin.php:94`) gardent leur curl, sans en-tête : leurs messages ne sont pas montrés au dashboard.
- Le nom polonais d'une mesure de Réseau (« Śr. produktów na paragon », relevé de l'audit) : `/panel/shops/{s}/insights` rend 401 par le proxy, l'effet de `fr` n'y est pas vérifié.

Captures : `avant.png`, `apres.png`, `planche.png` (textes reçus, rien de brut gardé ; la réponse des pertes porte le mot de passe de la boîte mail du magasin : seules les raisons en sont tirées), `code.png`.
