# Un seul écrivain du prix de vente — doublon 4 de l'audit (03/12/2026)

Décision : un seul écrivain. Une fonction serveur (`pxpEcrire`, `panel/src/prix_produit.php`) applique partout les mêmes
règles : l'arrondi aux 5 centimes, les bornes (positif, pas au-dessus du maximum du réseau), la trace `panel_prix_modif`,
le journal, le compte TF Buddy du magasin et le bon magasin. Produits › Tarifs et « Adapter mon prix de vente » (la fiche
produit › Recette & marge) l'appellent tous deux et disent la même chose ; les deux entrées restent.

**Avant** :
- Tarifs (`produits_tfb.php`) écrivait le prix tapé tel quel, sans arrondi, sans aperçu, sans trace ; son message
  (« Prix de Croissant : 1,93 € (avant 1,70 €) ») n'était pas celui de la fiche.
- La fiche arrondissait aux 5 centimes et gardait la trace, mais écrivait avec le compte du cockpit (`PanelApi`), sans
  vérifier le magasin du jeton, et parlait de « l'ERP ».
- Un prix que TF Buddy porte déjà au-dessus du maximum du réseau (Spaghetti Bolognaise : 12,90 €, maximum 9,90 €, lu le
  03/12/2026) ne se voyait nulle part.

**Après** :
- Tarifs : Entrée ou OK donne d'abord l'aperçu, la phrase du serveur (« En caisse : 1,70 € → 1,95 € TTC (1,93 € arrondi
  aux 5 centimes), soit 1,84 € hors TVA · maximum du réseau 2,20 € ») ; « Confirmer ce prix » écrit, puis le message du
  serveur (« Prix de Croissant enregistré dans TF Buddy : 1,95 € TTC au lieu de 1,70 €, marge 62,0 % »). Au-dessus du
  maximum : la même phrase que la fiche, en bordeaux, pas de Confirmer.
- La fiche : la même phrase, le même message ; sans le compte du magasin, l'aperçu se lit et dit qu'il faut le connecter
  (« Connecter le compte TF Buddy du magasin »), rien ne s'écrit. « Demander au réseau de relever le maximum » reste.
- Un prix déjà au-dessus du maximum : en bordeaux dans la colonne Prix TTC (la phrase au survol), compté dans le résumé
  (« 1 au-dessus du maximum du réseau »), un filtre « Au-dessus du maximum » ; l'aperçu le rappelle.
- Le serveur : `POST /dashboard/produits/{prix|portion}` et `POST /analyse/produits/prix` passent par `pxpEcrire` ; un
  jeton d'un autre magasin est refusé (`btqBonMagasin`, 403) ; une écriture au-dessus du maximum répond 422 dans les deux.

| Avant | Après |
|---|---|
| `avant-1-tarifs-hors-max.png` (12,90 € sans signal) | `apres-1-tarifs-hors-max.png` (en bordeaux, résumé, filtre) |
| `avant-2-tarifs-saisie.png` | `apres-2-tarifs-apercu.png` (l'aperçu, l'arrondi dit) |
| `avant-3-tarifs-enregistre.png` (1,93 € écrit) | `apres-3-tarifs-enregistre.png` (1,95 €, le message commun) |
| — | `apres-5-tarifs-au-dessus-du-max.png` (2,40 € refusé, le texte de la fiche) |
| `avant-4-fiche-apercu.png` | `apres-4-fiche-apercu.png` (la même phrase que les Tarifs) · `apres-6-fiche-sans-compte.png` |

Les captures montrent le vrai dashboard : le site assemblé en local, les Produits et le compte TF Buddy du magasin sur le
banc (`docs/maquettes/clients-panel/banc/`, `produits_sim.php` : prix et maximums lus en production le 03/12/2026, le reste
**fictif**), la fiche produit lue en production, en lecture seule. Dans « avant », l'aperçu de la fiche est calculé par le
code du commit précédent (`pxpPlan` de HEAD) sans rien écrire. Rien n'est écrit dans TF Buddy en ligne. Tests :
`php panel/bin/tests_prix_produit.php`, `php panel/bin/tests_produits.php`.

    php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8110 -t <site> <site>/router.php &
    BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8111 panel/docs/maquettes/clients-panel/banc/banc.php &
    node panel/docs/maquettes/prix-un-ecrivain/capturer.cjs avant|apres

Les captures « avant » ont été prises sur le commit d’avant ce changement (2b14d10) : `avant` ne se rejoue que sur un site assemblé depuis ce commit (`git worktree add`), le script à côté.
