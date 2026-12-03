# Les impayés d'un client : une lecture, une action — doublon 8 de l'audit (03/12/2026)

Décision : la fiche d'une entreprise (Vendre › Clients) montre ses impayés avec la même fonction de lecture et le même
calcul que Factures (`facImpayees`, `facImpayesResume` de `panel/src/factures.php`) : l'échu et l'à échoir à part. La
relance passe par `POST /dashboard/factures/relance`, la fenêtre de relance de Factures. « Ouvrir dans Factures » ouvre
les impayés de ce client dans Factures.

**Avant** :
- La fiche lisait `/shops/{s}/clients/{id}/invoices` (toutes les factures, les 12 dernières), comptait ses impayés à sa
  façon (`was_paid`, sans échéance passée ni à venir), en pastilles « payée » / « due le … », et en tirait le crédit utilisé.
- Factures lisait `/shops/{s}/clients/{id}/unpaid-invoices` (`facImpayees`) pour la relance : deux lectures, deux
  calculs, et pas de chemin de l'une à l'autre. Sur le banc, les deux ne disaient pas la même chose (« 2 impayées »,
  « 380 € impayés » d'un côté ; 3 factures, 409,20 € de l'autre).

**Après** :
- La fiche : un bloc Impayés (« 3 factures · 409,20 € » ; « 1 échue · 94,40 € » en bordeaux · « 2 à échoir · 314,80 € » ;
  chaque facture, « échue le … » en bordeaux ou « à payer le … »), sans pastille ; le crédit utilisé est le même total.
  « Relancer… » ouvre Factures › Émises sur ce client avec la fenêtre de relance (l'échu coché, ton ferme s'il y en a) ;
  « Ouvrir dans Factures » y ouvre ses impayés.
- Factures › Émises sur un client (`intention.client` de `DashFactures.racine`) : la même lecture
  (`GET /dashboard/factures/impayees`, qui rend aussi `resume`), la même phrase, ses factures (détail, PDF, Marquer payée,
  relance), « Relancer le client… », « ‹ Toutes les factures ».
- Le serveur : `facImpayesResume` (fonction pure) ; `ep_clients_fiche` lit `facImpayees` et rend `impayes`
  `{resume, factures}` (ou `impayesMotif`) au lieu de `factures` ; `/clients/{id}/invoices` n'est plus lu ; la clé
  `montant` de `/dashboard/factures/impayees` (inutilisée) est remplacée par `resume`.

| Avant | Après |
|---|---|
| `avant-1-fiche-client.png` (« 8 · 2 impayées », pastilles) | `apres-1-fiche-client.png` (Impayés : échu, à échoir ; Relancer…, Ouvrir dans Factures) |
| `avant-2-factures-emises.png` (chercher le client dans Émises) | `apres-4-factures-du-client.png` (ses impayés, la même phrase) |
| `avant-3-factures-relance.png` (depuis le détail d'une facture) | `apres-2-relance-depuis-la-fiche.png` · `apres-3-relance-envoyee.png` |

Les captures montrent le vrai dashboard : le site assemblé en local, Clients, Factures et le compte TF Buddy du magasin
sur le banc (`docs/maquettes/clients-panel/banc/`, `banc.php`, `factures_sim.php` : entreprises, factures et montants
**fictifs** ; Hainaut Assurances, client 800, une facture échue ajoutée pour l'occasion), le reste lu en production, en
lecture seule. La relance va au banc. Rien n'est écrit dans TF Buddy en ligne. Tests : `php panel/bin/tests_factures.php`
(`facImpayesResume`, la route, la fiche), `php panel/bin/tests_clients.php`.

    php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8110 -t <site> <site>/router.php &
    BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8111 panel/docs/maquettes/clients-panel/banc/banc.php &
    node panel/docs/maquettes/impayes-une-lecture/capturer.cjs avant|apres

Les captures « avant » ont été prises sur le commit d’avant ce changement (2b14d10) : `avant` ne se rejoue que sur un site
assemblé depuis ce commit (`git worktree add`), le script à côté.
