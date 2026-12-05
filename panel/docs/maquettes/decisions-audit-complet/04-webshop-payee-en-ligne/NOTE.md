# 04 · Commandes : une commande du webshop payée en ligne, l'heure du retrait passée

**Codé le 05/12/2026 : variante A** (Sam : « 4a »). `cmdEtatPayeeEnLigne` (panel/src/commandes_etat.php:78) ; dans
`cmdEtat`, le ticket ne fait « remise » que hors de ce cas, et le jour du retrait fini elle compte « remise »
(panel/src/commandes_etat.php:53-54) ; `pcoPaiement` dit « Payée en ligne » avant « Encaissée »
(panel/src/commandes_tournees.php:65). Sans variable d'environnement ; l'heure figée du prototype est retirée (elle ne
servait nulle part ailleurs). Tests : panel/bin/tests_commandes.php:77 (9 cas). Captures : `code.png` (la Liste du jour),
`code-passe.png` (la veille), banc à l'heure réelle (samedi 05/12, 18 h 18), `ETAPE=code` dans `capturer.cjs` : 6 à
préparer au lieu de 7 sur la planche, car à 18 h 18 la commande du comptoir de 15:30, encaissée, est passée « remise ».

**Décision de Sam.** `| 04 | 1 | commande du webshop payée en ligne dite « remise » | oui : lire une vraie commande
(lecture seule), puis adapter la règle |`

**Lu en réel** (05/12/2026, GET seulement, deux magasins, 53 commandes du webshop) : TF Buddy met un `id_transaction`
dès le paiement en ligne, avant la remise (4 commandes à venir ont déjà leur ticket) ; 17 des 48 dont l'heure est
passée ne sont jamais marquées remises par le magasin.

**Aujourd'hui** (`avant.png`, `prep-avant.png`, `passe-avant.png`). `cmdEtat` (`panel/src/commandes_etat.php:49`) : un
ticket et l'heure passée font « remise », quel que soit le canal ; `pcoPaiement` (`panel/src/commandes_tournees.php`)
dit « Encaissée ». Au banc (fictif, samedi 05/12, 11 h 07), la n° 120505 (webshop, payée, retrait 11:00, ni
commencée ni remise) est « Encaissée · remise », sort de « à préparer » (6) et n'est pas dite en retard.

**Proposé** (`apres-A.png`, `prep-A.png`, `passe-A.png`, `passe-B.png`, `planche.png`).

- Le ticket d'une commande du webshop payée en ligne ne dit plus la remise. Elle s'affiche « Payée en ligne » et suit
  son état : « à préparer » (l'heure en rouge si passée), « prête »… La Liste, la Préparation et le rail comptent
  pareil (7 à préparer au banc).
- Le jour même, A et B sont identiques. Ils diffèrent pour les jours passés :
  - **A (recommandé)** : le jour du retrait fini (heure de Bruxelles), elle compte « remise ». Les jours passés
    restent propres, alors que 17 commandes sur 48 ne sont jamais marquées en réel.
  - **B** : jamais remise sans marque du magasin ; elle reste « prête » ou « à préparer » en retard.
- Les autres canaux (comptoir, bureau) gardent la règle d'aujourd'hui.

**À coder.** `cmdEtat` : une fonction `cmdEtatPayeeEnLigne($o, $d)` (`is_webshop` ou `channel` webshop, paiement
`paid`) ; le ticket ne fait « remise » que hors de ce cas ; variante A : la date du retrait passée → « remise ».
`pcoPaiement` : « Payée en ligne » avant « Encaissée » pour ce cas. Aucune lecture ni écriture TF Buddy de plus.
Les écrans de l'après sont rendus par un prototype hors dépôt (`PROTO_04`, `PROTO_MAINTENANT`), non commité.

**Tests.** `panel/bin/tests_commandes*.php` : webshop payée, heure passée, pas de marque → « à préparer » le jour
même ; le lendemain → « remise » (A) ; comptoir avec ticket → « remise » comme aujourd'hui ; `picked_up` → « remise » ;
le compte « à préparer » de la Liste, de la Préparation et du rail identique.
