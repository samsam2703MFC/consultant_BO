# Facture : la page du détail des tickets (maquette, 09/12/2026)

Demande de Sam, devant la facture 260714 de Corbais (Factures › Émises › PDF) : « je ne vois pas la page avec le détail
des tickets ».

**Constat.** La facture composée (`facDocFacture`, `panel/src/factures.php`) n'a qu'une ligne « Tickets : n° (date heure), … »
au-dessus du tableau, et ce tableau regroupe les articles de tous les tickets par produit. Aucune page ne dit ce que
contenait chaque ticket : elle n'a jamais été construite.

**Proposé.** Une page 2, « Détail des tickets » : un groupe par ticket (n°, date et heure ; son total à droite), ses
articles dessous (désignation, quantité, PU TTC, remise, total), puis « N tickets » et le total de la facture. La page 1
ne change pas. Même gabarit (§13.4), sans badge.

**Données.** Rien de plus à lire : la route lit déjà la facture avec `include=products` (une ligne par article et par
ticket, `id_transaction`, `sell_date`) et ses tickets (`/invoices/{id}/transactions` : n°, heure). Si une ligne n'a pas
son ticket, la page n'est pas ajoutée (la facture reste comme aujourd'hui).

**Maquette** : données FICTIVES, composées par le vrai code de la page 1 (`generer.php`), imprimées par Chromium
(`capturer.cjs`). `avant-1.png`, `apres-1.png`, `apres-2.png`, `planche.png`.

    php panel/docs/maquettes/facture-detail-tickets/generer.php
    node panel/docs/maquettes/facture-detail-tickets/capturer.cjs

## Code (09/12/2026, Sam : « ok code le et met en ligne »)

`facDocDetailTickets` (`panel/src/factures.php`), appelée à la fin de `facDocFacture` ; les libellés FR/NL/EN dans
`DM_TEXTES` (`detailTickets`, `ticket`, `ticketUn`, `ticketPl`). Pas de page si une ligne n'a pas son ticket, sa quantité
ou son prix, ou si les lignes ne retombent pas sur la valeur de la facture à 2 cents près. La page 1 ne change pas.
`code-1.png`, `code-2.png` : la pièce d'exemple composée par le code livré (`code-2.png` est identique à `apres-2.png`).
Tests : `php panel/bin/tests_factures.php` (section « La page « Détail des tickets » »).
