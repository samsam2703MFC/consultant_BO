# Factures : module 3 du transfert de TF Buddy

**Statut : codé** (03/12/2026, « fais tout » : les réponses recommandées, sans attente ; pas de maquette à part, les
captures du code en tiennent lieu).

Le plan validé le 03/12/2026 (`../rail-transfert-tfb/LISEZMOI.md`) donne au groupe **Les chiffres** une entrée
**Factures**, après Caisse, avant Trésorerie. Ses cinq onglets reprennent le menu Finances du panel TF Buddy (dépôt
ThaiZu/tfb-panel : Factures et Paiements différés) :

| Onglet | Repris de TF Buddy | Ce qu'on y fait |
|---|---|---|
| **À facturer** | Factures › Établir (tickets « facture requise ») | les clients qui ont des tickets à facturer ; un client choisi, ses tickets cochés, la date ; « Établir la facture » |
| **Émises** | Factures › Liste | les factures d'un mois ou d'une année (À payer, En retard, Payées, Différées) ; le détail ; le PDF en français, néerlandais ou anglais ; Marquer payée ; l'e-mail ; Peppol ; la note de crédit ; la relance du client |
| **Paiements différés** | Paiements différés | de même pour les tickets non payés à la caisse : le délai de paiement, la remise personnelle, le bon de commande |
| **Documents** | Factures › Récapitulatif | le récapitulatif PDF d'un mois (le mois d'avant par défaut, celui qu'attend le comptable) et ses documents |
| **Peppol** | l'envoi Peppol des factures | les factures et notes de crédit des entreprises : à envoyer, refusées (la raison en clair), envoyées ; « Envoyer les n » |

Écrans sobres : pas de badge, la couleur du texte dit l'état (vert : payée, envoyée ; ocre : à payer, à envoyer ;
bordeaux : en retard, refusée ; bleu : crédité).

## Tranché (03/12/2026, « fais tout »)

1. **La facture s'établit au dashboard**, client par client, ses tickets cochés. Un ticket d'un autre mois que la
   facture demande une confirmation (comme le panel) ; une demande de facture du webshop se facture seule.
2. **Le paiement différé s'établit de même**, avec son délai (celui du client, sinon 14 jours ; 1 à 120), la remise
   personnelle du client (cochée par défaut) et le bon de commande commun (un bon par facture ; les tickets d'un autre bon
   sont grisés). La remise ligne par ligne reste au panel TF Buddy.
3. **La note de crédit ne fait que réduire** : une quantité, ligne par ligne, de 0 à ce qui a été facturé, la remise
   suivant la quantité ; motif obligatoire. Elle a son numéro et son PDF et s'envoie par Peppol comme la facture.
4. **Le rail compte en bordeaux** les clients à facturer (factures et paiements différés), avec le compte du magasin
   connecté.
5. **Rien au téléphone** : sur un téléphone, `?vue=factures` ouvre la journée.

## Ce que chaque écran lit et écrit dans TF Buddy

Tout passe par l'API de TF Buddy, jamais par la base. Les routes viennent du panel (`repositories/InvoiceRepository.php`,
`TransactionRepository.php`, `EmailRepository.php`), confirmées par `test.tfbuddy.com/docs/openapi.json`.

| Écran | Lectures | Écritures |
|---|---|---|
| À facturer, Paiements différés | `GET /shops/{s}/clients/invoice-pending`, `deferral-pending` ; `GET /shops/{s}/clients/{c}/transactions/invoice-pending`, `deferral-pending` | `POST /shops/{s}/clients/{c}/transactions/generate-invoice` `{id_client, transactions, invoiced_date, id_shop}` ; `generate-deferral` (+ `term_payment`, `include_personal_discount`, `po_hash`) |
| Émises | `GET /shops/{s}/invoices?date=AAAA|AAAA-MM`, `GET /invoices/{id}?include=products&with_corrections=1`, `GET /invoices/{id}/transactions`, `GET /invoices/{id}?target=credit_note`, `GET /shops/{s}/clients/{c}/unpaid-invoices` | `PATCH /invoices/{id}` `{date_of_payment}` ; `POST /invoices/{id}/email` ; `POST /invoices/{id}/send/peppol`, `/corrections/{id}/send/peppol` ; `POST /invoices/{id}/corrections` `{correction_reason, desired_lines}` ; `POST /client/{c}/invoices/reminders/soft|hard` |
| Documents | `GET /invoices/{id}/document?lang=`, `GET /corrections/{id}/document?lang=`, `GET /shops/{s}/invoices/summary?period=` (PDF) | — |

Toute écriture exige le compte TF Buddy du magasin connecté au dashboard : TF Buddy inscrit la facture, l'e-mail, la
relance au nom de la personne connectée.

## Le code (03/12/2026)

- **Serveur** : `panel/src/factures.php` (routes `/dashboard/factures/*`, relayées par `shared/public/api/index.php`).
  Lectures : `GET /dashboard/factures/{a-facturer, tickets, emises, facture, avoir, impayees, compte}` et
  `GET …/document` (facture, note de crédit, récapitulatif : le PDF de TF Buddy, tel quel). Écritures :
  `POST /dashboard/factures/{etablir, payee, email, peppol, avoir, relance}`. Le serveur relit avant d'écrire : le client
  et ses tickets toujours à facturer, la facture du magasin (sinon 404), pas déjà payée, pas déjà envoyée par Peppol,
  Peppol pour une entreprise seulement, les factures relancées toujours à payer, la note de crédit pas au-delà de la
  facture. Les refus nommés de TF Buddy sont dits en clair (« l'entreprise n'est pas inscrite sur Peppol »…).
- **Écran** : `panel/public/dashboard/factures.js` et `factures.css` (`window.DashFactures`, mise en page `.cai-*` de la
  Caisse), monté par `dashboard.js` (`?vue=factures`, onglet `&fa=afacturer|emises|differes|documents|peppol`).
- **Pas encore codé** : le téléchargement groupé (ZIP) des PDF d'un mois (`POST /invoices/zip` : le relais du cockpit ne
  sert de PDF qu'en GET) ; la remise ligne par ligne d'un paiement différé (au panel).
- **Banc** : `panel/docs/maquettes/clients-panel/banc/factures_sim.php` (TF Buddy simulé, données fictives : 7 tickets à
  facturer chez 3 clients, 7 tickets non payés chez 2 clients dont un bon de commande, 14 factures d'octobre à décembre,
  une note de crédit, un refus Peppol ; les écritures sont notées dans `banc-factures-ecrit.json` du dossier temporaire ;
  `GET /banc/factures-raz` remet à zéro).
- **Captures** : `capturer-code.cjs` → `code-1-a-facturer.png` … `code-13-peppol-refus.png` (le vrai dashboard,
  Factures branchées sur le banc avec le compte du magasin, le reste lu en production, en lecture seule) : les clients à
  facturer, un client et la confirmation du mois, la facture établie, un paiement différé (délai 30 jours, remise 5 %,
  bon BC-2026-118), les factures de l'année, le détail d'une facture corrigée, « Marquer payée », une note de crédit et
  son enregistrement, la relance d'une facture en retard, les documents du mois, Peppol et un refus.
- **Tests** : `php panel/bin/tests_factures.php`.
