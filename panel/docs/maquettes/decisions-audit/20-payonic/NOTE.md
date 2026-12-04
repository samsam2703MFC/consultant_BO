**Fait le 04/12/2026 : Payonic nommé** (`panel/src/caisse.php:45`, `:73`, `:162` ; `panel/public/dashboard/caisse.js:162` ; `panel/src/factures.php:100`)

# 20 · Caisse › Tickets : Payonic s'affiche « autre (7) »

**Question.** Le paiement n° 7 s'affiche « autre (7) » dans Tickets : quel est son nom, et où le dire ?

**TF Buddy et le panel.** Le rapport du jour de TF Buddy (`/shops/3/reports/sales/daily/csv`, GET, colonnes
`id_payment_type`, `payment_type_name`) : 7 → « Payonic » ; son flux de caisse a une ligne « Payonic » (30,20 € le 02/12,
5,40 € le 04/12, magasin 3 : 6 tickets). Ses instantanés de correction écrivent « PAYONIC » (RC/3/2026/5). Le panel ne le
connaît pas : « Type #7 » (`views/sale/transaction_details.twig:55`), remboursements 1, 2, 15 seulement.

**Option.** Le nom de TF Buddy, en minuscules comme les autres : « payonic » sur la ligne ; au résumé du jour, sa part,
après le webshop, au lieu de « non payé ou autre ». Les Corrections le nommaient déjà (par le nom de l'instantané).

**Code.** `CAI_PAIEMENTS` : 7 → « payonic » ; `CAI_CODES_PAIEMENT` : « PAYONIC » → 7 (le détail d'un ticket, une
correction) ; `caiResume` : un compte `payonic` ; `caisse.js` : sa part au résumé. `FAC_PAIEMENTS` : 7 → « Payonic » (le
type de paiement sur une pièce de Factures). `CAI_REMBOURSEMENTS` inchangé (1, 2, 15, comme TF Buddy) : corriger un ticket
Payonic propose la carte, comme avant. Tests : `panel/bin/tests_caisse.php:103`, `:267` ; `tests_factures.php:653`.

**Incertain.** Le n° 7 est-il Payonic dans tous les magasins ? Le rapport n'a été lu qu'au magasin 3. Il nomme aussi 0
« Différé » et 15 « SumUp webshop », que le dashboard dit « non payé » et « webshop » : non touché. `capturer.cjs avant` : les maquettes ; `capturer.cjs code` : `code.png`.
