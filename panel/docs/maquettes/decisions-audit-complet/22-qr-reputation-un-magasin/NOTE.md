# 22 · Marketing › QR codes : la réputation d'un seul magasin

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
