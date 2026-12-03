# Commandes : un état, un calcul — point 5 de l'audit des doublons (03/12/2026)

Décision (recommandée, Sam : « fais tout ») : une même commande montre le même état et le même « à préparer » dans la
Liste et dans la Préparation ; les changements d'état ne se font que dans la Préparation, la Liste y renvoie ; le nombre
au rail compte ce que montre l'écran ouvert, et l'infobulle le dit.

Les deux lectures de TF Buddy restent : aucune ne remplace l'autre sans perte. `client-orders` (la Liste) se lit avec
tout compte et sert aussi la semaine et le mois ; `franchise/dashboard` (la Préparation) ne s'ouvre qu'au compte du
magasin et porte les lignes, la production et les tournées. Une seule règle les sert : `panel/src/commandes_etat.php`.

**Avant** :
- La Liste avait ses états, en badges (« Remise », « Prête », « En préparation », « Pas encore remise ») ; la Préparation
  les siens, en texte (« nouvelle », « en production »…). Une commande encaissée en caisse, l'heure passée, était
  « Remise » dans la Liste et « nouvelle » (à préparer) dans la Préparation, que TF Buddy laisse à l'état 1.
- « à préparer » se comptait deux fois, autrement (la Liste : ni faite, ni prête, ni en préparation ; la Préparation :
  l'état de TF Buddy) ; « À produire » était la liste de production de TF Buddy, sans la règle de la Liste.
- La Liste prenait l'heure du serveur, la Préparation celle de Bruxelles.
- Le rail montrait le nombre de la Liste, « À préparer aujourd'hui », même la Préparation ouverte.

**Après** :
- `cmdEtat` donne l'état (nouvelle, production, prête, remise, pas retirée, paiement en attente), ses mots, sa couleur
  (`.cai-ok`, `.cai-bleu`, `.cai-faible`, `.cai-ko`, `.cai-att` : le texte, pas de badge), le retard (à préparer et
  l'heure passée : l'heure en rouge) et « à préparer » (nouvelle ou en production). La Liste et la Préparation l'appellent
  toutes deux ; « livrée » pour une livraison remise.
- « À produire » se compte sur les commandes à préparer (`prpAProduireDe`) ; la liste de production de TF Buddy n'est plus
  lue pour lui.
- Le même « maintenant », heure de Bruxelles (`cmdEtatMaintenant`).
- La fenêtre d'une commande de la Liste : « Changer l'état dans la Préparation » (ou « Voir la commande dans la
  Préparation », remise) ouvre la Préparation sur la commande, son détail et ses pas d'état (`DashPrepa.ouvrirCommande`).
  La Liste n'a aucune action d'état.
- Le rail : le nombre de la vue ouverte (la Liste ou la Préparation, la même règle) ; l'infobulle : « Commandes à
  préparer aujourd'hui (pas encore prêtes : à préparer ou en production), le même nombre que « à préparer » dans la
  Liste et dans la Préparation ».

| Avant | Après |
|---|---|
| `avant-1-liste.png` | `apres-1-liste.png` |
| `avant-2-liste-etats.png` (badges, « Pas encore remise ») | `apres-2-liste-etats.png` (texte coloré, l'heure en rouge) |
| `avant-3-preparation.png` | `apres-3-preparation.png` (les mêmes états, 5 à préparer des deux côtés) |
| `avant-4-commande.png` | `apres-4-commande.png` |
| — | `apres-5-commande-a-preparer.png` (« Changer l'état dans la Préparation ») · `apres-6-dans-la-preparation.png` (la commande ouverte) |

Les commandes sont **fictives** : celles du banc (`docs/maquettes/clients-panel/banc/preparation_sim.php`), servies par
les deux routes, `franchise/dashboard` et `client-orders`. Le reste du dashboard est lu en production, en lecture seule
(GET seulement ; toute écriture hors du banc est refusée par le script). La règle est testée dans
`php panel/bin/tests_preparation.php` et `php panel/bin/tests_commandes.php`.

    php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8120 -t <site> <site>/router.php &
    BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8121 panel/docs/maquettes/clients-panel/banc/banc.php &
    node panel/docs/maquettes/commandes-un-etat/capturer.cjs avant|apres

« avant » a été pris sur le code du commit 2b14d10 ; « après », sur ce commit.
