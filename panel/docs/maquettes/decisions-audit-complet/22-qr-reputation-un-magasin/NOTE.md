# 22 · Marketing › QR codes : la réputation d'un seul magasin

**Codé le 05/12/2026 : tel que proposé, et le rail aussi (Sam : « 22 ok », puis « ok » pour la « Note Google » du rail).**
- La fiche d'un magasin : `reputationFiche()` (`shared/src/endpoints.php:8337`), deux lectures, aucune écriture ; la cible
  du réseau : `reputationCible()` (`:8323`, la même règle qu'avant, sortie d'`ep_reputation()` `:8219` qui l'appelle).
- La page des QR codes : `ep_dashboard_qr_codes()` (`panel/src/qr_magasin.php:60`) appelle `reputationFiche($shop)`
  (`:65`). Réponse identique à l'octet (magasins 2, 3, 4, 5, 99 sur la base de TEST : `mesure-code.json`), 21 → 4 requêtes
  (3 en ligne), 5 → 0 écritures ; `code.png` est identique à l'octet à `page-avant.png`.
- **Deux écarts du prototype, corrigés pour garder la réponse d'avant** : (1) la fiche se lit AVANT le magasin : avec le
  prototype, tables de réputation absentes et magasin inconnu donnaient « pas dans la liste des magasins ouverts » au lieu
  de « Les tables de réputation sont absentes » ; (2) le numéro se compare en chaîne : `?shop=03` trouvait le magasin 3
  dans `shops` (colonne d'entiers), alors qu'`ep_reputation()` ne le trouve pas. Les deux sont testés.
- Le rail : `GET /dashboard/marketing/note-google?shop=` (`ep_dashboard_note_google()`, `panel/src/qr_magasin.php:88` ;
  aiguillée par `dmRoute`, `panel/src/dashboard_marketing.php:219`) rend ce que la carte affiche, rien d'autre :
  `{note, avis, cible}` (`{indispo, raison, …}` si les tables manquent). La carte n'affiche pas de lien : la route n'en
  rend pas. Sous `/dashboard` : la garde vérifie le magasin de la session, la route exige `shop` (400 sinon).
  `dashboard.js` : `cleNoteG()` / `cheminNoteG()` (`:180`), l'appel du rail (`:192`), `railGoogle()` (`:8517`). 21 → 4
  requêtes (3 en ligne : la fiche, le magasin, la cible), 5 → 0 écritures, sur chaque page du dashboard.
- Le rendu du rail : `rail-avant.png` (commit 4b0bcbd6e, par `/marketing/avis`) et `rail-code.png` sont identiques à
  l'octet ; le HTML de la carte est le même pour les magasins 3 (une fiche), 5 (sans fiche) et 99 (pas ouvert) : `rail.json`.
- `GET /marketing/avis` (`ep_reputation`) reste telle quelle pour le Marketing, le siège et Trooper ; un onglet du
  dashboard ouvert avant la mise en ligne continue donc de lire sa note par elle.
- Tests : `php panel/bin/tests_qr_codes.php` (94 : le vrai `reputationFiche` sur une base en mémoire qui note chaque
  requête ; la route d'avant y est gardée pour la comparaison à l'octet) ; `php shared/bin/tests_acces_magasin.php`
  (40, dont 3 neufs : la note de son magasin passe, celle d'un autre 403, `/marketing/avis` 403).
- `ETAPE=code` de `capturer.cjs` refait la mesure, `code.png`, `rail-code.png` et les comparaisons ; `mesurer.php` porte
  maintenant la route d'avant (le prototype est dans le code servi). Les mocks des vidéos servent la nouvelle route
  (`panel/tools/videos/mocks/00_commun.js:24`) ; l'ancien banc de la maquette des QR aussi (`qr-codes-marketing/banc_qr.php`).
- **Incertain, à dire à Sam** : en mode d'accès « console » (connexion exigée ; en ligne c'est « ouvert » depuis le
  13/11/2026), `/marketing/avis` est refusée aux sessions de magasin (403) : leur carte « Note Google » affichait ce refus.
  Avec la route sous `/dashboard`, elle affichera leur note. En mode « ouvert », rien ne change à l'écran.
- Incertain aussi : le temps en ligne n'est toujours pas mesuré (aucun appel réel) ; au site assemblé, `Server-Timing`
  donne `calcul` 1,4 ms pour la note du rail. `shops` manque dans la base de TEST (le repli `ceo_shop` a répondu).

**Décision de Sam.** `| 22 | 8 | A3, QR : la réputation d'un seul magasin | oui |`

**Aujourd'hui.** `ep_dashboard_qr_codes()` (`panel/src/qr_magasin.php:55`) appelle `ep_reputation()`
(`shared/src/endpoints.php:8146`) et n'en garde qu'une ligne de `magasins` (`placeId`, `url`, `note`, `avis`, `nom`,
`ville`). `ep_reputation()` ne parle pas à Google : elle lit la base du cockpit. La fiche Google vient de
`mar_avis_fiche` (une ligne par magasin, remplie par la synchronisation du Marketing). Pour le magasin 3, sur la base de
TEST (4 magasins ouverts, 90 avis, tout fictif), la route fait **21 requêtes SQL** :

| | Requêtes |
|---|---|
| Les fiches de tous les magasins (`mar_avis_fiche`) | 1 |
| Les magasins ouverts (`shops` ; dans la base de TEST, `shops` manque : son repli `ceo_shop`) | 2 |
| La répartition des notes, tous les avis du réseau (`mar_avis`) | 1 |
| Les 5 derniers avis, une requête par magasin (`mar_avis`) | 4 |
| La cible et l'état de la clé Google (`ceo_app_setting`) | 6 |
| Les clés (`erp_cles`) | 1 |
| L'état des connecteurs (`ceo_connecteur`) | 1 |
| **Écritures** : `CREATE TABLE IF NOT EXISTS ceo_connecteur`, puis 4 `INSERT … ON DUPLICATE KEY UPDATE` | 5 |

Soit 16 + un par magasin ouvert en ligne (20 à quatre magasins). Les 5 écritures viennent de `connecteurEtat('google')`
→ `ep_connecteurs()` → `connecteurTable()` (`shared/src/connecteurs.php`), à chaque appel. Calcul : 3 à 4 ms.

**Proposé.** L'écran ne change pas (`page-avant.png` et `page-apres.png` sont identiques à l'octet). La route appelle
`reputationFiche($shop)` : le magasin (la même lecture de `shops`, pour une ligne), puis sa fiche
(`mar_avis_fiche WHERE shop_id = ?`). **4 requêtes** dans la base de TEST (3 en ligne : le magasin, sa fiche, l'adresse du
webshop dans `erp_cles`), **aucune écriture**, 0,4 à 0,5 ms. La réponse est la même à l'octet pour les magasins 2, 3, 4, pour le
5 (sans fiche) et pour le 99 (inconnu) ; les trois raisons affichées restent mot pour mot. Aucune lecture neuve : les deux
tables sont celles qu'`ep_reputation()` lit déjà.

Ce que le magasin y gagne : presque rien en temps (l'audit a vu 0,3 à 0,4 s en ligne pour toute la route, le calcul n'en
est que quelques millisecondes). Le gain est ailleurs : 17 requêtes de moins, plus d'écriture sur une lecture, et un coût
qui ne grandit plus avec le réseau ni avec le nombre d'avis.

**À coder.**
- `shared/src/endpoints.php` : `reputationFiche(string $shopId): ?array`, à côté d'`ep_reputation()` (le texte est dans
  `mesurer.php`). Rend `id, nom, ville, note, avis, placeId, url, synchro` ; `null` si le magasin n'est pas ouvert ;
  `['indispo' => true, 'raison' => …]` si les tables manquent.
- `panel/src/qr_magasin.php`, `ep_dashboard_qr_codes()` : `reputationFiche($shop)` à la place d'`ep_reputation()` et de la
  boucle ; l'en-tête du fichier.
- Aucune route de TF Buddy, aucun compte : tout est dans la base du cockpit. Rien de nouveau n'est gardé.
- Le prototype complet (les deux fichiers) : `$SCR/dec-tmp/p89/prototype-22.diff` (hors commit, arbre remis propre).

**Tests.**
- `php panel/bin/tests_qr_codes.php` : la doublure devient `reputationFiche()` ; les cas existants (fiche, sans fiche,
  magasin inconnu, tables absentes) doivent rester verts.
- Un test neuf : pour chaque magasin, `reputationFiche($id)` égale la ligne d'`ep_reputation()['magasins']` sur les huit
  clés (c'est ce que fait `mesurer.php` sur la réponse entière).
- `php shared/bin/tests_noms_globaux.php` et `php shared/bin/test_chargement.php` (un nom global de plus).
- `php mesurer.php <racine> 3 200` sur une base de TEST semée par `semer.php` : 21 → 4 requêtes, réponses identiques
  (`mesure.json`).

**Incertain.**
- La table `shops` manque dans la base de TEST : c'est le repli `ceo_shop` qui a répondu. En ligne : 20 → 3 requêtes.
- Le temps en ligne n'est pas mesuré (aucun appel réel d'ici). Avec le prototype posé dans l'arbre puis retiré,
  l'en-tête `Server-Timing` de la route au site assemblé donnait `calcul` 3,6 à 4,2 ms → 0,9 ms (médianes de 60 appels).
  La session principale peut lire ce même en-tête en ligne, où la table des avis est plus grosse.
- Hors décision : le rail du dashboard lit `GET /marketing/avis` (encore `ep_reputation()`, tout le réseau et ses
  derniers avis) sur chaque page, pour la seule « Note Google » du magasin ; la page des QR calcule donc le réseau deux
  fois. `reputationFiche()` pourrait servir le rail aussi, par une route sous `/dashboard` : à décider à part.
