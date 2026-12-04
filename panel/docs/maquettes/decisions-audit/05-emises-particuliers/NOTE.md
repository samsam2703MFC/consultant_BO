**Fait le 04/12/2026 : option A** (`panel/src/factures.php:434`, `:698-702` ; `panel/public/dashboard/factures.js:268`, `:329-339`, `:629`)

# 05 · Factures › Émises : les factures aux particuliers

**Question.** Émises doit-elle lister les factures des particuliers, que le récapitulatif du mois compte ?

**Le panel TF Buddy.** Sa liste « par date » ne prend que les entreprises (`InvoiceRepository::getB2BInvoicesByDate`,
`?date=…&client_type=b2b`) ; sa vue « dernière année » (`/invoices?date_from&date_to`) et son récapitulatif les comptent.
En réel (magasin 2, 2026) : 25 factures de particuliers sur 720, 3 077 €, toutes payées, sans TVA.

**Options.** A : les entreprises seules, comme le panel ; une ligne grise dit où sont les autres. B : un choix
Entreprises · Particuliers · Tous.

**Recommandation : A.** Documents montre déjà « tous » (même liste, même mois) et le récapitulatif les compte : B ferait
doublon. Le filtre se fait au cockpit sur la liste entière : `client_type` n'est pas dans la spécification, et un GET pour
le vérifier rend 401 (`INVALID_TOKEN`, avec ou sans le filtre).

**Code.** `facEmisesEntreprises` (fonction pure) : le résumé des entreprises et `{n, total, aPayer}` des particuliers ;
`ep_factures_emises` les ajoute (`resumeEntreprises`, `particuliers`) et garde `factures` et `resume` entiers (Documents,
Peppol, récapitulatif). `emisesMontrees` : les entreprises, plus une facture ouverte d'ailleurs (« voir dans Émises ») ;
« tout cocher » du ZIP suit la même liste. La ligne `cai-pied` sous la table. Un serveur d'avant : tout, comme avant.
Tests (`panel/bin/tests_factures.php:120`, `:607`) : la fonction et la route. 214 ok.

**Incertain.** Une facture de particulier avec un numéro de TVA compte comme entreprise (`b2b` de `facFacture`), comme le
filtre Peppol du panel (`is_b2b_client`) — sans le garantir. `capturer.cjs` : les maquettes sur le code d'avant ;
`capturer.cjs code` : `code.png`.
