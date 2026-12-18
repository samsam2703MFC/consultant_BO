<?php
declare(strict_types=1);

require_once __DIR__ . '/doc_magasin.php';
require_once __DIR__ . '/tfb_appel.php';   // la famille d'appel à TF Buddy (03/12/2026)

/**
 * Dashboard magasin › FACTURES (03/12/2026, module 3 du transfert de TF Buddy ; Sam : « fais tout ») : une entrée du
 * groupe Les chiffres, après Caisse, en cinq onglets repris du menu Finances du panel TF Buddy — À facturer (les tickets
 * marqués « facture requise », par client), Paiements différés (les tickets non payés à la caisse d'un client B2B qui y a
 * droit), Émises (les factures, payées ou non, leur PDF, l'e-mail, le paiement, la note de crédit, les relances),
 * Documents (le récapitulatif du mois) et Peppol (l'envoi électronique aux entreprises). Tout est lu et écrit dans
 * TF Buddy, rien n'est gardé ici.
 *
 * Décidé le 03/12/2026 (« fais tout » : les réponses recommandées, sans attente) : (1) la facture s'établit au dashboard,
 * client par client, ses tickets cochés ; un ticket hors du mois de la facture demande une confirmation, comme dans le
 * panel ; (2) le paiement différé s'établit de même, avec son délai (celui du client, sinon 14 jours), la remise
 * personnelle du client et le bon de commande commun ; (3) le rail compte en bordeaux les clients à facturer ; (4) rien
 * au téléphone.
 *
 * La reprise du 04/12/2026 (audit `docs/audit-reprise-2026-12-04/factures-peppol.md`, lot 1 ; Sam : « fais tout ») :
 *   - toute écriture des Factures part avec le compte TF Buddy du magasin seul, et le bon (tfaEcrireMagasin,
 *     btqBonMagasin) : jamais avec le consultant ou l'admin ; une écriture sans réponse est « incertaine » (202), jamais
 *     rejouée ;
 *   - Peppol : avant l'envoi, l'inscription du magasin (`/shops/{s}/peppol-participants`), l'identifiant Peppol de
 *     l'entreprise (`peppol_identifier`, forme `0208:…`) et son adresse (rue, ville, code postal) sont lus et contrôlés ;
 *     après, la facture est relue (`?with_corrections=1`) ; l'état se lit en entier (facPeppolEtat : en cours, envoyée,
 *     refusée ; un ancien refus ne compte plus si l'envoi a réussi depuis) ; le refus est traduit (facPeppolRaison),
 *     jamais montré en JSON ; délai 120 s ;
 *   - corriger le destinataire (`PATCH /invoices/{id}` `consignee_*`, VIES par /dashboard/clients/tva), la référence
 *     (`reference_comment`), le bon de commande et la remarque d'un ticket (`PATCH /transactions/{t}`), la remise par
 *     produit d'un ticket différé (`PATCH /transactions/{t}/products`), la note de crédit complète (prix, remise, produit
 *     ajouté : `desired_lines`), les entreprises aux impayés (`/shops/{s}/unpaid-invoices/clients`), toutes les factures
 *     d'un client (`/shops/{s}/clients/{c}/invoices`).
 *
 * Les routes et les champs sont ceux que le panel TF Buddy appelle (dépôt ThaiZu/tfb-panel : repositories/
 * InvoiceRepository.php, TransactionRepository.php, TransactionProductRepository.php, Peppol/PeppolRepository.php,
 * B2B/B2BClientRepository.php ; views/document/invoice/generated.twig, credit_note_creator.twig,
 * views/document/invoice.view.php et deferral.view.php). TF Buddy inscrit la facture, l'e-mail, la relance au nom de la
 * personne connectée (`sub` de son jeton).
 *
 *   GET  /dashboard/factures/a-facturer?shop=&type=facture|differe   les clients qui ont des tickets à facturer
 *   GET  /dashboard/factures/tickets?shop=&client=&type=             les tickets d'un client, à facturer
 *   GET  /dashboard/factures/emises?shop=&periode=AAAA-MM|AAAA        les factures d'un mois ou d'une année
 *   GET  /dashboard/factures/facture?shop=&id=                        une facture : ses lignes, ses tickets, ses corrections,
 *        l'entreprise prête ou non pour Peppol
 *   GET  /dashboard/factures/avoir?shop=&id=                          les lignes d'une facture, pour une note de crédit
 *   GET  /dashboard/factures/produits?shop=                           les produits en vente (une ligne ajoutée à une note)
 *   GET  /dashboard/factures/impayees?shop=&client=                   les factures non payées d'un client (relance) ;
 *        `resume` : échues et à échoir, à part (facImpayesResume). La fiche d'une entreprise (Clients, clients_panel.php)
 *        lit les mêmes, par les mêmes fonctions (audit des doublons du 03/12/2026, doublon 8)
 *   GET  /dashboard/factures/impayes-clients?shop=                    les entreprises aux impayés, chacune comptée
 *   GET  /dashboard/factures/client?shop=&client=                     toutes les factures d'un client, payées comprises
 *   GET  /dashboard/factures/par-tva?shop=&tva=                       l'entreprise du magasin qui porte ce numéro de TVA (18/12/2026)
 *   GET  /dashboard/factures/peppol?shop=&clients=1,2                 l'inscription du magasin, les entreprises prêtes ou non
 *   GET  /dashboard/factures/compte?shop=                             le nombre de clients à facturer, pour le rail
 *   GET  /dashboard/factures/document?shop=&type=facture|correction|recap&id=&lang=&periode=   la pièce, au gabarit des documents
 *        (fr, en) ; en néerlandais, polonais ou italien (nl, pl, it), l'original de TF Buddy dans cette langue
 *   POST /dashboard/factures/zip {shop, ids, periode|client, lang}     le ZIP des factures cochées, celui de TF Buddy tel quel
 *   POST /dashboard/factures/{etablir|payee|email|peppol|avoir|relance|destinataire|reference|ticket|ticket-remise|peppol-inscrire}
 *        `peppol` renvoie un document déjà remis seulement avec `confirme: true` (sinon 409 `confirmer`) ; en cours : refusé
 *
 * Le lot 4 (le confort, 04/12/2026 ; Sam : « let's go ») : le ZIP des factures cochées (`POST /invoices/zip`, la liste des
 * ids comme le panel ; chaque id contrôlé dans les factures du magasin lues pour la période ou le client ; la langue en
 * `Accept-Language` sur cet appel seulement), le PDF en polonais et en italien (l'original de TF Buddy : la recomposition
 * ne parle que FR, NL, EN).
 *
 * Les bloquants de l'audit fonctionnel du 04/12/2026 (`docs/audit-fonctionnel-2026-12-04/2-factures-peppol.md` ; Sam :
 * « ok corrige les bloquants »), vérifiés sur les vraies factures en lecture :
 *   - Peppol n'exige plus l'identifiant de l'entreprise : TF Buddy l'envoie sans lui (il la cherche par son numéro de TVA ;
 *     magasin 2 : 66 entreprises sur 66 sans identifiant, 49 factures de novembre envoyées). Bloquent : un identifiant mal
 *     écrit, l'adresse (R008), et sans identifiant, pas de numéro de TVA (facClientPeppol) ;
 *   - payée : `/invoices/{id}` ne porte pas `was_paid` (facPayee) ;
 *   - HT et TVA du composé : ceux de TF Buddy (`vat_groups`, `total_net`), plus recalculés (facDocTvaTfb) ;
 *   - le récapitulatif du mois n'a plus de colonnes HT et TVA (la liste ne les porte pas ; l'original non plus) ;
 *   - le montant d'une note de crédit : ce qu'elle retire (facAvoirCredite), pas le `total_gross` de TF Buddy, qui est
 *     le total de la facture après elle.
 *
 * La même partie, « Différent du panel » et « Confort » (04/12/2026), vérifiée sur les vraies factures en lecture :
 *   - les notes de crédit se lisent par facture (facNotesDe) : la liste du mois ne les porte jamais ;
 *   - la pièce composée : l'émetteur figé sur la facture (`consignor_*`, facDocEmetteur), la base HT par taux, le bon de
 *     commande (`po_hash`), les tickets et le type de paiement ; plus de « Communication » inventée ; en néerlandais,
 *     l'original (TF Buddy n'y traduit les produits que dans son PDF) ;
 *   - une facture entièrement créditée (0 €) n'est ni à payer ni en retard (`credite`) ; l'éditeur de note part du
 *     montant d'après les notes précédentes ; la note établie rend son id (son PDF s'ouvre) ;
 *   - le délai d'un différé va jusqu'à celui du client quand il dépasse FAC_DELAI_MAX.
 */

/** Les langues d'un PDF de facture (`/invoices/{id}/document?lang=`, comme le panel) ; pl et it : l'original de TF Buddy. */
const FAC_LANGUES = ['fr', 'nl', 'en', 'pl', 'it'];
/**
 * Les langues que la recomposition sert : les autres sont servies par TF Buddy, telles quelles. Pas le néerlandais : son
 * original traduit les noms des produits, que l'API ne rend qu'en français (vérifié en ligne le 04/12/2026, `Accept-Language:
 * nl` compris) ; l'anglais, lui, garde les noms français dans l'original aussi.
 */
const FAC_LANGUES_COMPOSEES = ['fr', 'en'];
/** Les notes de crédit d'une liste se lisent par facture : au plus 60 lectures (4 de front) par liste. */
const FAC_NOTES_MAX = 60;
/** Le type de paiement d'un ticket sur la pièce (`id_payment_type`, comme CAI_PAIEMENTS de la Caisse), dans sa langue. */
const FAC_PAIEMENTS = [1 => ['fr' => 'espèces', 'nl' => 'contant', 'en' => 'cash'], 2 => ['fr' => 'carte', 'nl' => 'kaart', 'en' => 'card'],
    7 => ['fr' => 'Payonic', 'nl' => 'Payonic', 'en' => 'Payonic'],   // le nom de TF Buddy (décision 20 de l'audit du 04/12/2026)
    15 => ['fr' => 'webshop', 'nl' => 'webshop', 'en' => 'webshop']];
/** Le ZIP des factures cochées : au plus 100 à la fois (TF Buddy compose chaque PDF). */
const FAC_ZIP_MAX = 100;
/** « Payée », l'échéance d'une facture payée à la caisse sur la pièce composée (l'original : « Échéance : Payée »). */
const FAC_PAYEE = ['fr' => 'Payée', 'nl' => 'Betaald', 'en' => 'Paid'];
/**
 * Le délai d'un paiement différé, en jours : celui du client, sinon 14 (comme le panel). Saisi, 120 au plus ; un client
 * dont les conditions sont plus longues va jusqu'à son délai (le panel n'a pas de plafond ; Confort 4 de l'audit).
 */
const FAC_DELAI = 14;
const FAC_DELAI_MAX = 120;
/** Le délai d'un envoi par Peppol (UBL, PDF, point d'accès) : 120 s (le panel n'en met pas ; 60 s coupaient un envoi lent). */
const FAC_DELAI_PEPPOL = 120;
/** Les refus nommés de TF Buddy sur les factures : dits au magasin. */
const FAC_ERREURS = [
    'TRANSACTIONS_ALREADY_INVOICED' => 'un des tickets est déjà facturé',
    'TRANSACTION_ALREADY_INVOICED' => 'un des tickets est déjà facturé',
    'INVOICE_ALREADY_PAID' => 'cette facture est déjà payée',
    'CLIENT_NOT_FOUND' => 'ce client n’est plus dans TF Buddy',
    'CLIENT_NOT_B2B' => 'ce client n’est pas une entreprise',
    'PEPPOL_PARTICIPANT_NOT_FOUND' => 'l’entreprise n’est pas inscrite sur Peppol',
    'RECIPIENT_NOT_IN_PEPPOL' => 'le destinataire n’est pas inscrit sur Peppol',
    'PEPPOL_ALREADY_SENT' => 'ce document est déjà envoyé par Peppol',
    'CLIENT_EMAIL_MISSING' => 'le client n’a pas d’adresse e-mail',
];
/**
 * Les statuts Peppol d'un document (`peppol_status`, 04/12/2026) : les valeurs réelles de TF Buddy ne sont pas toutes
 * connues ; un statut inconnu, sans envoi ni refus, se lit « en cours » (pas de bouton : pas de second envoi).
 */
const FAC_PEPPOL_EN_COURS = ['PENDING', 'QUEUED', 'SENDING', 'PROCESSING', 'SUBMITTED', 'IN_PROGRESS', 'WAITING', 'SCHEDULED', 'RETRYING'];
const FAC_PEPPOL_ECHEC = ['ERROR', 'FAILED', 'FAILURE', 'REJECTED', 'REFUSED', 'INVALID', 'BOUNCED'];
const FAC_PEPPOL_REMIS = ['DELIVERED', 'SENT', 'ACCEPTED', 'SUCCESS', 'SUCCEEDED', 'OK', 'ACKNOWLEDGED', 'COMPLETED', 'RECEIVED'];
const FAC_PEPPOL_RIEN = ['', 'NOT_SENT', 'NONE', 'NEW', 'DRAFT', 'UNSENT', 'READY'];

/* ── Les formes ─────────────────────────────────────────────────────────────────────────────────────────────────── */

/** Un client à facturer (`/shops/{s}/clients/invoice-pending`, `deferral-pending`). */
function facClient(array $c): array
{
    $nom = pclTexte($c['company_name'] ?? '') ?: trim(pclTexte($c['name'] ?? '') . ' ' . pclTexte($c['surname'] ?? ''));
    $delai = is_numeric($c['payment_terms'] ?? null) && (int) $c['payment_terms'] > 0 ? (int) $c['payment_terms'] : null;
    return ['id' => (int) ($c['id'] ?? 0), 'nom' => $nom !== '' ? $nom : 'client n° ' . (int) ($c['id'] ?? 0), 'tva' => pclTexte($c['tax_number'] ?? '') ?: null,
        'ville' => pclTexte($c['city'] ?? '') ?: null, 'delai' => $delai, 'remisePerso' => round((float) ($c['personal_discount_percent'] ?? 0), 2),
        'differe' => !empty($c['can_deferral']), 'peppol' => pclTexte($c['peppol_identifier'] ?? '') !== '', 'email' => pclTexte($c['email'] ?? '') !== ''];
}

/* ── Peppol (04/12/2026, audit de reprise, lot 1) ───────────────────────────────────────────────────────────────── */

/**
 * L'état Peppol d'un document (facture ou note de crédit) : 'envoyee', 'encours', 'erreur', 'non' (une entreprise, pas
 * envoyé) ou null (un particulier). Un statut d'échec l'emporte sur `was_sent_peppol` (envoyé puis refusé) ; un ancien
 * `peppol_error` ne compte plus si l'envoi a réussi depuis ; un statut en cours (ou inconnu) n'est ni envoyé ni à envoyer.
 * Fonction pure.
 */
function facPeppolEtat(array $x, bool $b2b): ?string
{
    $s = strtoupper(pclTexte($x['peppol_status'] ?? ''));
    $envoye = (int) ($x['was_sent_peppol'] ?? 0) === 1;
    if (in_array($s, FAC_PEPPOL_ECHEC, true)) { return 'erreur'; }
    if (in_array($s, FAC_PEPPOL_EN_COURS, true)) { return 'encours'; }
    if ($envoye || in_array($s, FAC_PEPPOL_REMIS, true)) { return 'envoyee'; }
    if (pclTexte($x['peppol_error'] ?? '') !== '') { return 'erreur'; }
    if (!in_array($s, FAC_PEPPOL_RIEN, true)) { return 'encours'; }
    return $b2b ? 'non' : null;
}

/** Les textes, valeurs et clés d'une réponse décodée, mis bout à bout (pour y chercher les codes du refus). */
function facPeppolPlat(mixed $v, int $prof = 0): string
{
    if ($prof > 6) { return ''; }
    if (is_scalar($v)) { return (string) $v; }
    if (!is_array($v)) { return ''; }
    $o = [];
    foreach ($v as $k => $x) { $o[] = (is_string($k) ? $k . ' ' : '') . facPeppolPlat($x, $prof + 1); }
    return implode(' ', $o);
}

/**
 * Le refus Peppol d'un document, dit au magasin (le JSON de TF Buddy ou du point d'accès n'est jamais montré) :
 * ['code' => adresse|destinataire|pdf|ligne|reference|magasin|autre, 'texte' => …, 'fiche' => bool (la fiche de
 * l'entreprise est à compléter)] ; null sans refus. Les refus vus en ligne (2026) : PEPPOL-EN16931-R008 sur
 * cbc:StreetName, cbc:CityName, cbc:PostalZone (l'adresse vide), R008 sur EmbeddedDocumentBinaryObject (le PDF vide),
 * R120 (une ligne), RECIPIENT_NOT_IN_PEPPOL. Sinon le message court de TF Buddy. Fonction pure.
 */
function facPeppolRaison(mixed $err): ?array
{
    $j = is_array($err) ? $err : null;
    $brut = is_scalar($err) ? trim((string) $err) : '';
    if ($j === null && $brut !== '' && ($brut[0] === '{' || $brut[0] === '[')) { $d = json_decode($brut, true); if (is_array($d)) { $j = $d; } }
    $plat = $j !== null ? facPeppolPlat($j) : $brut;
    if (trim($plat) === '') { return null; }
    $U = strtoupper($plat);
    if (preg_match('/RECIPIENT_NOT_IN_PEPPOL|PARTICIPANT_NOT_FOUND|NOT_IN_PEPPOL|NOT REGISTERED|UNKNOWN_RECIPIENT|RECEIVER_NOT_FOUND|PAS INSCRIT/', $U)) {
        return ['code' => 'destinataire', 'texte' => 'Le destinataire n’est pas inscrit sur Peppol : vérifiez son identifiant Peppol dans sa fiche, sinon envoyez la facture par e-mail.', 'fiche' => true];
    }
    $r008 = str_contains($U, 'R008');
    $parts = array_keys(array_filter(['rue' => str_contains($U, 'STREETNAME'), 'ville' => str_contains($U, 'CITYNAME'), 'code postal' => str_contains($U, 'POSTALZONE')]));
    if ($r008 && $parts !== []) {
        if (str_contains($U, 'ACCOUNTINGSUPPLIERPARTY') && !str_contains($U, 'ACCOUNTINGCUSTOMERPARTY')) {
            return ['code' => 'magasin', 'texte' => 'L’adresse du magasin est vide dans TF Buddy (' . implode(', ', $parts) . ') : signalez-le au réseau.', 'fiche' => false];
        }
        return ['code' => 'adresse', 'fiche' => true, 'texte' => count($parts) === 3 ? 'L’adresse de l’entreprise est vide (rue, ville, code postal) : complétez la fiche.'
            : 'L’adresse de l’entreprise est incomplète (' . implode(', ', $parts) . ' vide) : complétez la fiche.'];
    }
    if ($r008 && str_contains($U, 'EMBEDDEDDOCUMENTBINARYOBJECT')) {
        return ['code' => 'pdf', 'texte' => 'Le PDF joint à la facture était vide : renvoyez-la ; si le refus revient, signalez-le au réseau.', 'fiche' => false];
    }
    if (preg_match('/\bR120\b|-R120/', $U)) {
        return ['code' => 'ligne', 'texte' => 'Une ligne de la facture ne retombe pas sur quantité × prix − remise (un arrondi) : signalez-le au réseau, ou corrigez la ligne par une note de crédit.', 'fiche' => false];
    }
    if (preg_match('/\bR003\b|-R003/', $U)) {
        return ['code' => 'reference', 'texte' => 'La facture n’a ni référence de l’acheteur ni bon de commande : ajoutez sa référence (détail de la facture), puis renvoyez.', 'fiche' => false];
    }
    // Le message court de TF Buddy : son texte, jamais une structure.
    $m = '';
    if ($j !== null) {
        foreach (['message', 'description', 'detail', 'error', 'reason', 'title'] as $k) { if (is_string($j[$k] ?? null) && trim($j[$k]) !== '') { $m = $j[$k]; break; } }
        if ($m === '' && is_array($j['errors'] ?? null)) {
            foreach ($j['errors'] as $e) { $e = is_array($e) ? ($e['message'] ?? $e['text'] ?? $e['description'] ?? null) : $e; if (is_string($e) && trim($e) !== '') { $m = $e; break; } }
        }
    } else { $m = $brut; }
    $m = trim((string) preg_replace('/\s+/u', ' ', strip_tags($m)));
    if ($m !== '' && $m[0] !== '{' && $m[0] !== '[') {
        return ['code' => 'autre', 'texte' => mb_strlen($m) > 160 ? rtrim(mb_substr($m, 0, 157)) . '…' : $m, 'fiche' => false];
    }
    preg_match_all('/PEPPOL-[A-Z0-9]+-R\d{3}|[A-Z][A-Z0-9]*(?:_[A-Z0-9]+)+/', $U, $cc);
    $codes = array_slice(array_values(array_unique($cc[0])), 0, 3);
    return ['code' => 'autre', 'texte' => 'Peppol refuse le document' . ($codes ? ' (' . implode(', ', $codes) . ')' : ', sans raison lisible') . '.', 'fiche' => false];
}

/** Un refus dans le corps d'une réponse 2xx à un envoi Peppol (`status`, `data.status`, `errors`, `peppol_error`) ; null sinon. */
function facPeppolReponseEchec(mixed $c): ?array
{
    if (!is_array($c)) { return null; }
    $d = is_array($c['data'] ?? null) ? $c['data'] : [];
    $defaut = ['code' => 'autre', 'texte' => 'Peppol refuse le document.', 'fiche' => false];
    foreach ([$c['status'] ?? null, $d['status'] ?? null, $c['peppol_status'] ?? null, $d['peppol_status'] ?? null] as $s) {
        if (is_string($s) && in_array(strtoupper($s), FAC_PEPPOL_ECHEC, true)) { return facPeppolRaison($c['peppol_error'] ?? $d['peppol_error'] ?? $c['errors'] ?? $c) ?? $defaut; }
    }
    foreach ([$c['errors'] ?? null, $d['errors'] ?? null, $c['peppol_error'] ?? null, $d['peppol_error'] ?? null] as $e) {
        if ((is_array($e) && $e !== []) || (is_string($e) && trim($e) !== '')) { return facPeppolRaison($e) ?? $defaut; }
    }
    return null;
}

/** Un identifiant Peppol bien écrit : `schéma:valeur` (0208 : un numéro d'entreprise belge à 10 chiffres ; 9925 : BE + 10). */
function facPeppolForme(string $id): bool
{
    // Le même contrôle que la fiche Client (pclPeppol, clients_panel.php) : une seule règle de forme au dashboard.
    try { return pclPeppol($id) !== null; } catch (InvalidArgumentException $e) { return false; }
}

/** L'avertissement d'une entreprise sans identifiant Peppol : l'envoi part quand même, TF Buddy la cherche par sa TVA. */
const FAC_PEPPOL_SANS_ID = 'Pas d’identifiant Peppol dans sa fiche : TF Buddy cherchera l’entreprise par son numéro de TVA';

/**
 * Une entreprise vue par Peppol (sa fiche de TF Buddy, `/shops/{s}/clients/{c}`) : son identifiant (`peppol_identifier`,
 * `peppol_verified`), son adresse (rue, code postal, ville ; ou l'adresse de facturation entière) et ce qui bloque l'envoi
 * (`manques`) : 'peppol_forme' (un identifiant mal écrit), 'tva' (ni identifiant ni numéro de TVA : TF Buddy ne peut pas
 * la trouver), 'rue', 'cp', 'ville' (Peppol refuse une adresse vide, R008). Sans identifiant, rien ne bloque (04/12/2026,
 * audit fonctionnel : TF Buddy envoie sans lui, il cherche l'entreprise par son numéro de TVA) : `sansId` et
 * `avertissement` le disent, discrètement. Le contrôle de complétude de Clients (pclManques) n'est pas changé : il est lu,
 * pas repris. Fonction pure.
 */
function facClientPeppol(array $c): array
{
    $t = static fn ($k) => pclTexte($c[$k] ?? '');
    $id = $t('peppol_identifier');
    $M = [];
    if ($id !== '' && !facPeppolForme($id)) { $M[] = 'peppol_forme'; }
    if ($id === '' && $t('tax_number') === '') { $M[] = 'tva'; }
    $facturation = $t('invoice_address') !== '' && $t('invoice_postal_code') !== '' && $t('invoice_city') !== '';
    if (!$facturation) {
        if ($t('street') === '') { $M[] = 'rue'; }
        if ($t('zip') === '') { $M[] = 'cp'; }
        if ($t('city') === '') { $M[] = 'ville'; }
    }
    $v = $c['peppol_verified'] ?? null;
    $nom = $t('company_name') ?: trim($t('name') . ' ' . $t('surname'));
    return ['id' => (int) ($c['id'] ?? 0), 'nom' => $nom, 'peppolId' => $id !== '' ? $id : null, 'verifie' => $v === null || $v === '' ? null : (bool) (int) $v,
        'manques' => $M, 'texte' => facManquesTexte($M), 'sansId' => $id === '', 'avertissement' => $id === '' && $M === [] ? FAC_PEPPOL_SANS_ID : null];
}

/** Ce qui bloque l'envoi Peppol d'une entreprise, en une phrase courte ; null si rien. Fonction pure. */
function facManquesTexte(array $M): ?string
{
    $o = [];
    if (in_array('peppol_forme', $M, true)) { $o[] = 'identifiant Peppol mal écrit (0208:0123456789)'; }
    if (in_array('tva', $M, true)) { $o[] = 'pas de numéro de TVA ni d’identifiant Peppol'; }
    $a = array_values(array_intersect(['rue', 'cp', 'ville'], $M));
    if (count($a) === 3) { $o[] = 'adresse vide (rue, ville, code postal)'; }
    elseif ($a) { $o[] = 'adresse incomplète (' . implode(', ', array_map(static fn ($x) => ['rue' => 'rue', 'cp' => 'code postal', 'ville' => 'ville'][$x], $a)) . ' vide)'; }
    return $o ? implode(', ', $o) : null;
}

/** Les participants Peppol du magasin (`/shops/{s}/peppol-participants` : `{id, idShop, identifier, is_active}`). Fonction pure. */
function facParticipants(mixed $d): array
{
    $L = [];
    foreach (achListe($d) as $x) {
        if (!is_array($x) || pclTexte($x['identifier'] ?? '') === '') { continue; }
        $L[] = ['identifiant' => pclTexte($x['identifier']), 'actif' => !array_key_exists('is_active', $x) || (bool) (int) $x['is_active']];
    }
    return ['participants' => $L, 'actif' => (bool) array_filter($L, static fn ($p) => $p['actif'])];
}

/** Un ticket à facturer (`…/transactions/invoice-pending`, `deferral-pending`), avec ses produits s'il les porte. */
function facTicket(array $t): array
{
    $ts = pclTexte($t['insert_timestamp'] ?? $t['insert_time'] ?? '');
    $remise = 0.0; $P = [];
    foreach ((array) ($t['products'] ?? []) as $p) {
        if (!is_array($p)) { continue; }
        $remise += (float) ($p['item_discount_value'] ?? 0) + (float) ($p['personal_discount_value'] ?? 0);
        $por = pclTexte($p['product_portion_label'] ?? '');
        $P[] = ['id' => (int) ($p['id_product'] ?? 0), 'nom' => pclTexte($p['product_name'] ?? '') . ($por !== '' ? ' · ' . $por : ''), 'pu' => round((float) ($p['unit_gross_price'] ?? 0), 2),
            'q' => round((float) ($p['quantity'] ?? 0), 3), 'remise' => round((float) ($p['item_discount_value'] ?? 0), 2), 'remisePerso' => round((float) ($p['personal_discount_value'] ?? 0), 2)];
    }
    return ['id' => (int) ($t['id'] ?? 0), 'cle' => pclTexte($t['ticket_key'] ?? ''), 'jour' => caiJour($ts), 'h' => caiHeure($ts),
        'total' => round((float) ($t['total_gross_amount_after_discount'] ?? 0), 2), 'remise' => round($remise, 2),
        'webshop' => !empty($t['webshop_invoice_request']), 'commande' => !empty($t['order_transaction']),
        // Le bon de commande : `order_ref` (ce que le panel écrit, deferral.view.php), sinon `po_hash`.
        'po' => (pclTexte($t['order_ref'] ?? '') ?: pclTexte($t['po_hash'] ?? '')) ?: null, 'remarque' => pclTexte($t['remark'] ?? '') ?: null, 'produits' => $P];
}

/** Le refus Peppol d'un document, ou un refus générique si TF Buddy n'en dit pas plus. */
function facRaisonDe(array $x): array
{
    return facPeppolRaison($x['peppol_error'] ?? null) ?? ['code' => 'autre', 'texte' => 'Peppol refuse le document.', 'fiche' => false];
}

/**
 * Une facture est-elle payée ? La liste de TF Buddy porte `was_paid` ; `/invoices/{id}` (le détail, la pièce) ne le porte
 * pas. Sans lui : payée si elle n'est pas différée (`deferral_invoice` 0 : établie sur des tickets payés à la caisse) ou si
 * sa date de paiement est remplie — la règle même de `was_paid`, vérifiée le 04/12/2026 sur les 1 239 factures de 2026 des
 * magasins 2, 3 et 4. Rien de cela connu : non payée (plus prudent). Fonction pure.
 */
function facPayee(array $f): bool
{
    if (isset($f['was_paid']) && $f['was_paid'] !== '') { return (int) $f['was_paid'] === 1; }
    if (pclTexte($f['date_of_payment'] ?? '') !== '') { return true; }
    $d = $f['deferral_invoice'] ?? null;
    return $d !== null && $d !== '' && (int) $d === 0;
}

/**
 * Ce qu'une note de crédit retire de sa facture, en positif. TF Buddy ne le donne pas tel quel : le `total_gross` d'une
 * note est le total de la facture APRÈS elle (vu en ligne le 04/12/2026 : note 260003, `total_gross` 147,00 € sur une
 * facture de 234,00 €, créditée de 87,00 €). D'abord la somme de ses lignes (`products`, en négatif), sinon le total
 * d'avant elle ($avant : la facture, ou la note précédente) moins le sien. Un `total_gross` négatif est déjà le montant
 * retiré. Fonction pure.
 */
function facAvoirCredite(array $c, float $avant): float
{
    $P = array_filter((array) ($c['products'] ?? []), 'is_array');
    if ($P !== []) { return round(-array_sum(array_map(static fn ($p) => (float) ($p['total_gross_value_after_discount'] ?? 0), $P)), 2); }
    $tg = $c['total_gross'] ?? $c['invoice_value'] ?? null;
    if (!is_numeric($tg)) { return 0.0; }
    return (float) $tg < 0 ? round(-(float) $tg, 2) : round($avant - (float) $tg, 2);
}

/** Une facture (`/shops/{s}/invoices`, `/invoices/{id}`). $noms : [id_client => nom] pour une liste qui ne le porte pas. */
function facFacture(array $f, array $noms = [], ?string $aujourdhui = null): array
{
    $aujourdhui = $aujourdhui ?? date('Y-m-d');
    $payee = facPayee($f);
    $ech = caiJour($f['due_date'] ?? '') ?: null;
    // Le montant dû, après les notes de crédit : `invoice_value_after_corrections` (la liste), sinon `after_corrections`
    // (`/invoices/{id}?with_corrections=1`, qui n'a pas le premier) ; l'éditeur de note montrait le total d'avant (Confort 3).
    $apres = $f['invoice_value_after_corrections'] ?? (is_array($f['after_corrections'] ?? null) ? ($f['after_corrections']['total_gross'] ?? null) : null);
    $montant = round((float) (is_numeric($apres) ? $apres : ($f['invoice_value'] ?? $f['total_gross'] ?? 0)), 2);
    // Entièrement créditée (ou à 0 €) : ni à payer ni en retard (Confort 2 ; en ligne, 260407 « à payer, en retard » à 0 €).
    $credite = !$payee && $montant <= 0.004;
    $b2b = !empty($f['is_b2b_client']) || pclTexte($f['consignee_tax_number'] ?? '') !== '';
    $peppol = facPeppolEtat($f, $b2b);
    $raison = $peppol === 'erreur' ? facRaisonDe($f) : null;
    $idc = (int) ($f['id_client'] ?? 0);
    $nom = pclTexte($f['consignee_name'] ?? '') ?: ($noms[$idc] ?? ($idc > 0 ? 'client n° ' . $idc : '—'));
    // Les notes de crédit dans l'ordre où elles ont été faites : chacune part du total laissé par la précédente.
    $N = array_values(array_filter((array) ($f['corrections'] ?? []), 'is_array'));
    $ordre = array_keys($N);
    usort($ordre, static fn ($a, $b) => [caiJour($N[$a]['invoiced_date'] ?? ''), (int) ($N[$a]['id'] ?? 0)] <=> [caiJour($N[$b]['invoiced_date'] ?? ''), (int) ($N[$b]['id'] ?? 0)]);
    $retire = []; $avant = round((float) ($f['invoice_value'] ?? $f['total_gross'] ?? 0), 2);
    foreach ($ordre as $i) {
        $retire[$i] = facAvoirCredite($N[$i], $avant);
        $avant = round($avant - $retire[$i], 2);
    }
    $C = [];
    foreach ($N as $i => $c) {
        // L'état Peppol d'une note de crédit se lit comme celui d'une facture : un refus se dit, traduit.
        $eC = facPeppolEtat($c, $b2b);
        $rC = $eC === 'erreur' ? facRaisonDe($c) : null;
        // Le montant d'une note : ce qu'elle retire, en négatif (04/12/2026 ; jusque-là son `total_gross`, le total d'après).
        $C[] = ['id' => (int) ($c['id'] ?? 0), 'numero' => pclTexte($c['correction_number'] ?? $c['invoice_number'] ?? $c['document_number'] ?? ''),
            'date' => caiJour($c['invoiced_date'] ?? '') ?: null, 'montant' => -$retire[$i] + 0.0,
            'peppol' => $eC, 'peppolErreur' => $rC['texte'] ?? null, 'peppolFiche' => !empty($rC['fiche'])];
    }
    return ['id' => (int) ($f['id'] ?? 0), 'numero' => pclTexte($f['invoice_number'] ?? $f['document_number'] ?? '') ?: ('n° ' . (int) ($f['id'] ?? 0)),
        'client' => ['id' => $idc, 'nom' => $nom, 'tva' => pclTexte($f['consignee_tax_number'] ?? '') ?: null], 'b2b' => $b2b,
        'destinataire' => ['nom' => pclTexte($f['consignee_name'] ?? ''), 'adresse1' => pclTexte($f['consignee_address_1'] ?? ''),
            'adresse2' => pclTexte($f['consignee_address_2'] ?? ''), 'tva' => pclTexte($f['consignee_tax_number'] ?? '')],
        'date' => caiJour($f['invoiced_date'] ?? '') ?: null, 'echeance' => $ech, 'differee' => (int) ($f['deferral_invoice'] ?? 0) === 1,
        'montant' => $montant, 'avant' => round((float) ($f['invoice_value'] ?? $f['total_gross'] ?? 0), 2), 'credite' => $credite,
        'ht' => isset($f['total_net']) ? round((float) $f['total_net'], 2) : null, 'tva' => isset($f['total_tax']) ? round((float) $f['total_tax'], 2) : null,
        'payee' => $payee, 'payeeLe' => caiJour($f['date_of_payment'] ?? '') ?: null,
        'retard' => !$payee && !$credite && $ech !== null && $ech < $aujourdhui, 'peppol' => $peppol, 'peppolErreur' => $raison['texte'] ?? null, 'peppolFiche' => !empty($raison['fiche']),
        'emailLe' => caiJour($f['date_last_emailed'] ?? '') ?: null, 'reference' => pclTexte($f['reference_comment'] ?? '') ?: null, 'corrections' => $C];
}

/** Le résumé des factures d'une période. */
function facResume(array $F): array
{
    $r = ['n' => count($F), 'total' => 0.0, 'payees' => 0, 'aPayer' => 0, 'montantAPayer' => 0.0, 'enRetard' => 0, 'montantEnRetard' => 0.0, 'differees' => 0, 'peppolNon' => 0, 'peppolErreur' => 0, 'peppolEncours' => 0];
    foreach ($F as $f) {
        $r['total'] += $f['montant'];
        if ($f['payee']) { $r['payees']++; } elseif (empty($f['credite'])) { $r['aPayer']++; $r['montantAPayer'] += $f['montant']; }
        if ($f['retard']) { $r['enRetard']++; $r['montantEnRetard'] += $f['montant']; }
        if ($f['differee']) { $r['differees']++; }
        if ($f['peppol'] === 'non') { $r['peppolNon']++; }
        if ($f['peppol'] === 'erreur') { $r['peppolErreur']++; }
        if ($f['peppol'] === 'encours') { $r['peppolEncours']++; }
    }
    foreach (['total', 'montantAPayer', 'montantEnRetard'] as $k) { $r[$k] = round($r[$k], 2); }
    return $r;
}

/**
 * Émises montre les factures des entreprises, comme la liste par date du panel (`client_type=b2b`,
 * InvoiceRepository::getB2BInvoicesByDate) ; celles des particuliers restent dans Documents et le récapitulatif du mois,
 * comptées à part (audit fonctionnel du 04/12/2026, part 2, D6). Le tri se fait ici, sur la liste entière : `client_type`
 * n'est pas dans la spécification de TF Buddy, et Documents a besoin de tout.
 * → [résumé des entreprises (facResume), particuliers {n, total, aPayer}]. Fonction pure.
 */
function facEmisesEntreprises(array $F): array
{
    $E = array_values(array_filter($F, static fn ($f) => !empty($f['b2b'])));
    $P = array_values(array_filter($F, static fn ($f) => empty($f['b2b'])));
    $aPayer = count(array_filter($P, static fn ($f) => empty($f['payee']) && empty($f['credite'])));
    return [facResume($E), ['n' => count($P), 'total' => round(array_sum(array_column($P, 'montant')), 2), 'aPayer' => $aPayer]];
}

/** Une période : AAAA-MM (un mois) ou AAAA (une année) → [valeur, du, au] ; par défaut le mois en cours. */
function facPeriode($v, string $aujourdhui): array
{
    $v = trim((string) $v);
    if (preg_match('/^(\d{4})$/', $v, $m) && (int) $m[1] >= 2020 && (int) $m[1] <= (int) substr($aujourdhui, 0, 4)) { return [$v, $v . '-01-01', $v . '-12-31']; }
    [$mois, $du, $au] = caiMois($v, $aujourdhui);
    return [$mois, $du, $au];
}

/** Le mois d'une facture et ceux de ses tickets : les tickets d'un autre mois (le panel demande alors confirmation). */
function facHorsMois(array $tickets, string $date): array
{
    return array_values(array_filter($tickets, static fn ($t) => $t['jour'] !== '' && substr($t['jour'], 0, 7) !== substr($date, 0, 7)));
}

/** La date proposée : celle du dernier ticket choisi s'ils sont tous du même mois, sinon aujourd'hui. */
function facDatePropose(array $tickets, string $aujourdhui): string
{
    $j = array_values(array_filter(array_column($tickets, 'jour')));
    if ($j === []) { return $aujourdhui; }
    sort($j);
    return substr($j[0], 0, 7) === substr(end($j), 0, 7) ? min(end($j), $aujourdhui) : $aujourdhui;
}

/**
 * Le bon de commande commun d'un paiement différé : [po | null, erreur | null]. Les tickets choisis portent tous le même
 * bon, ou aucun (comme le panel, qui grise les autres).
 */
function facPo(array $tickets): array
{
    $P = array_values(array_unique(array_map(static fn ($t) => (string) ($t['po'] ?? ''), $tickets)));
    if (count($P) > 1) { return [null, 'les tickets choisis portent des bons de commande différents : un bon par facture']; }
    return [$P === [] || $P[0] === '' ? null : $P[0], null];
}

/** Les lignes d'une facture, pour une note de crédit (`/invoices/{id}?target=credit_note`). */
function facLignesAvoir(array $base): array
{
    $L = [];
    foreach ((array) ($base['lines'] ?? []) as $l) {
        if (!is_array($l)) { continue; }
        $q = round((float) ($l['quantity'] ?? 0), 3); $pu = round((float) ($l['unit_gross_price'] ?? 0), 2);
        $brut = round((float) ($l['gross'] ?? $pu * $q), 2);
        $nom = pclTexte($l['product_name'] ?? '');
        $por = pclTexte($l['product_portion_label'] ?? '');
        $L[] = ['cle' => pclTexte($l['group_key'] ?? ''), 'idProduit' => (int) ($l['id_product'] ?? 0), 'nom' => $nom . ($por !== '' ? ' · ' . $por : ''), 'nomTfb' => $nom,
            'pu' => $pu, 'q' => $q, 'tva' => (int) round((float) ($l['vat_rate'] ?? 6)), 'remise' => max(0.0, round($pu * $q - $brut, 2)), 'total' => $brut];
    }
    return $L;
}

/** Les produits en vente (`/shops/{s}/products/available`), pour une ligne ajoutée à une note de crédit : [id => {nom, pu, tva}]. */
function facProduits(mixed $d): array
{
    $P = [];
    foreach (achListe($d) as $p) {
        if (!is_array($p) || (int) ($p['id'] ?? 0) <= 0 || pclTexte($p['name'] ?? '') === '') { continue; }
        $pu = $p['suggested_sale_price'] ?? $p['portion_price_gross'] ?? $p['portion_price'] ?? $p['price'] ?? null;
        $P[(int) $p['id']] = ['id' => (int) $p['id'], 'nom' => pclTexte($p['name']), 'pu' => is_numeric($pu) ? round((float) $pu, 2) : 0.0,
            'tva' => (int) round((float) ($p['tax_val_perc'] ?? $p['tax_value_percent'] ?? 6))];
    }
    uasort($P, static fn ($a, $b) => strcoll(mb_strtolower($a['nom']), mb_strtolower($b['nom'])));
    return $P;
}

/** Un nombre lu d'une saisie (virgule ou point), arrondi ; null s'il est mal écrit ou négatif. */
function facNb(mixed $v, int $dec): ?float
{
    if (is_string($v)) { $v = str_replace(',', '.', trim($v)); }
    return is_numeric($v) && (float) $v >= 0 ? round((float) $v, $dec) : null;
}

/**
 * Les lignes voulues d'une note de crédit (`desired_lines` : l'état final complet de la facture, comme l'éditeur du panel,
 * credit_note_creator.twig ; une ligne retirée en est absente) : [lignes, erreur | null, montant de la note].
 * $choix : [group_key => quantité] ou [group_key => {q, pu, remise}] (le prix unitaire TTC, la remise de la ligne en €) ;
 * sans remise donnée, elle suit la quantité. $ajouts : [{produit, q, pu, remise}], un produit en vente ($produits :
 * facProduits), sa clé `id|prix|tva` comme le panel. La note réduit la facture : un total après plus haut que l'avant
 * est refusé (facturer plus, c'est une nouvelle facture).
 */
function facAvoirLignes(array $L, array $choix, array $ajouts = [], array $produits = []): array
{
    $out = []; $change = false; $avant = 0.0; $apres = 0.0; $cles = [];
    foreach (array_keys($choix) as $k) { if (!in_array((string) $k, array_column($L, 'cle'), true)) { return [[], 'une ligne n’est pas de cette facture', 0.0]; } }
    foreach ($L as $l) {
        $avant += $l['total'];
        $cles[$l['cle']] = true;
        $q = $l['q']; $pu = $l['pu']; $remise = $l['remise'];
        if (array_key_exists($l['cle'], $choix)) {
            $c = $choix[$l['cle']];
            $c = is_array($c) ? $c : ['q' => $c];
            $q = array_key_exists('q', $c) ? facNb($c['q'], 3) : $l['q'];
            $pu = array_key_exists('pu', $c) ? facNb($c['pu'], 2) : $l['pu'];
            if ($q === null) { return [[], $l['nom'] . ' : une quantité est mal écrite', 0.0]; }
            if ($pu === null || $pu > 10000) { return [[], $l['nom'] . ' : un prix est mal écrit', 0.0]; }
            if (array_key_exists('remise', $c) && $c['remise'] !== null && $c['remise'] !== '') {
                $remise = facNb($c['remise'], 2);
                if ($remise === null) { return [[], $l['nom'] . ' : une remise est mal écrite', 0.0]; }
            } else { $remise = $l['q'] > 0 ? round($l['remise'] * $q / $l['q'], 2) : 0.0; }
            if ($remise > round($pu * $q, 2) + 1e-9) { return [[], $l['nom'] . ' : la remise dépasse la ligne', 0.0]; }
            if (abs($q - $l['q']) > 1e-9 || abs($pu - $l['pu']) > 0.004 || abs($remise - ($l['q'] > 0 ? round($l['remise'] * $q / $l['q'], 2) : 0.0)) > 0.004) { $change = true; }
        }
        if ($q <= 0) { continue; }
        $tot = round($pu * $q - $remise, 2);
        $apres += $tot;
        $out[] = ['group_key' => $l['cle'], 'id_product' => $l['idProduit'], 'product_name' => $l['nomTfb'], 'unit_gross_price' => $pu,
            'quantity' => $q, 'item_tax_perc' => $l['tva'], 'item_discount_value' => $remise, 'total_gross_value_after_discount' => $tot];
    }
    foreach ($ajouts as $a) {
        $id = (int) (is_array($a) ? ($a['produit'] ?? 0) : 0);
        $p = $produits[$id] ?? null;
        if ($p === null) { return [[], 'un produit ajouté n’est pas en vente dans ce magasin', 0.0]; }
        $q = facNb($a['q'] ?? 1, 3); $pu = facNb($a['pu'] ?? $p['pu'], 2); $remise = facNb($a['remise'] ?? 0, 2);
        if ($q === null || $q <= 0) { return [[], $p['nom'] . ' : une quantité est mal écrite', 0.0]; }
        if ($pu === null || $pu > 10000) { return [[], $p['nom'] . ' : un prix est mal écrit', 0.0]; }
        if ($remise === null || $remise > round($pu * $q, 2) + 1e-9) { return [[], $p['nom'] . ' : la remise est mal écrite', 0.0]; }
        $cle = $id . '|' . number_format($pu, 2, '.', '') . '|' . $p['tva'];
        if (isset($cles[$cle])) { return [[], $p['nom'] . ' : déjà sur la facture à ce prix, changez sa ligne', 0.0]; }
        $cles[$cle] = true; $change = true;
        $tot = round($pu * $q - $remise, 2);
        $apres += $tot;
        $out[] = ['group_key' => $cle, 'id_product' => $id, 'product_name' => $p['nom'], 'unit_gross_price' => $pu, 'quantity' => $q, 'item_tax_perc' => $p['tva'],
            'item_discount_value' => $remise, 'total_gross_value_after_discount' => $tot];
    }
    if (!$change) { return [[], 'rien ne change : choisissez ce que la note de crédit retire', 0.0]; }
    $montant = round($avant - $apres, 2);
    if ($montant <= 0) { return [[], 'une note de crédit réduit la facture (ici, elle l’augmenterait de ' . number_format(-$montant, 2, ',', ' ') . ' €) : pour facturer plus, établissez une nouvelle facture', 0.0]; }
    return [$out, null, $montant];
}

/* ── Les lectures ───────────────────────────────────────────────────────────────────────────────────────────────── */

/** Les clients à facturer : [liste | null, réponse]. */
function facClientsEnAttente(int $shop, string $type): array
{
    [$d, $r] = achLire('/shops/' . $shop . '/clients/' . ($type === 'differe' ? 'deferral' : 'invoice') . '-pending', 25);
    if ($d === null) { return [null, $r]; }
    $C = array_values(array_filter(array_map('facClient', achListe($d)), static fn ($c) => $c['id'] > 0));
    usort($C, static fn ($a, $b) => strcoll(mb_strtolower($a['nom']), mb_strtolower($b['nom'])));
    return [$C, $r];
}

/** Les tickets d'un client à facturer : [liste | null, réponse]. */
function facTicketsEnAttente(int $shop, int $client, string $type): array
{
    [$d, $r] = achLire('/shops/' . $shop . '/clients/' . $client . '/transactions/' . ($type === 'differe' ? 'deferral' : 'invoice') . '-pending' . ($type === 'differe' ? '?include=products' : ''), 25);
    if ($d === null) { return [null, $r]; }
    $T = array_values(array_filter(array_map('facTicket', achListe($d)), static fn ($t) => $t['id'] > 0));
    usort($T, static fn ($a, $b) => [$a['jour'], $a['h'], $a['id']] <=> [$b['jour'], $b['h'], $b['id']]);
    return [$T, $r];
}

function facType(): string { return ($_GET['type'] ?? '') === 'differe' ? 'differe' : 'facture'; }

/** GET /dashboard/factures/a-facturer?type= — les clients, chacun avec ses tickets en attente (nombre, montant). */
function ep_factures_a_facturer(int $shop): array
{
    $type = facType();
    [$C, $r] = facClientsEnAttente($shop, $type);
    if ($C === null) { return achIllisible($r, $type === 'differe' ? 'les paiements différés' : 'les clients à facturer'); }
    // A4 (05/12/2026, audit complet, part 4) : la liste s'arrête à 60 clients (par nom), et le dit (`tronque`).
    $tronque = count($C) > 60;
    $C = array_slice($C, 0, 60);
    $ch = [];
    foreach ($C as $c) { $ch[$c['id']] = '/shops/' . $shop . '/clients/' . $c['id'] . '/transactions/' . ($type === 'differe' ? 'deferral' : 'invoice') . '-pending'; }
    $D = achParallele($ch, 25);
    $total = 0.0; $n = 0;
    foreach ($C as &$c) {
        $T = $D[$c['id']] === null ? null : array_map('facTicket', achListe($D[$c['id']]));
        $c['tickets'] = $T === null ? null : count($T);
        $c['montant'] = $T === null ? null : round(array_sum(array_column($T, 'total')), 2);
        $c['depuis'] = $T ? min(array_filter(array_column($T, 'jour')) ?: ['']) : null;
        if ($T !== null) { $n += count($T); $total += $c['montant']; }
    }
    unset($c);
    $C = array_values(array_filter($C, static fn ($c) => $c['tickets'] !== 0));
    return ['ok' => true, 'type' => $type, 'clients' => $C, 'resume' => ['clients' => count($C), 'tickets' => $n, 'montant' => round($total, 2)], 'tronque' => $tronque, 'magasin' => caiMagasin()];
}

/** GET /dashboard/factures/tickets?client=&type= — les tickets d'un client à facturer, la date proposée. */
function ep_factures_tickets(int $shop): array
{
    $type = facType(); $cl = (int) ($_GET['client'] ?? 0);
    if ($cl <= 0) { http_response_code(400); return ['error' => 'client manquant']; }
    [$C, $r] = facClientsEnAttente($shop, $type);
    if ($C === null) { return achIllisible($r, 'les clients à facturer'); }
    $client = null;
    foreach ($C as $c) { if ($c['id'] === $cl) { $client = $c; } }
    if ($client === null) { return ['ok' => true, 'client' => null, 'tickets' => [], 'date' => date('Y-m-d')]; }
    [$T, $r] = facTicketsEnAttente($shop, $cl, $type);
    if ($T === null) { return achIllisible($r, 'les tickets de ce client'); }
    $sansWeb = array_values(array_filter($T, static fn ($t) => !$t['webshop']));
    return ['ok' => true, 'type' => $type, 'client' => $client, 'tickets' => $T, 'date' => facDatePropose($sansWeb ?: $T, date('Y-m-d')),
        'delai' => $client['delai'] ?? FAC_DELAI, 'magasin' => caiMagasin()];
}

/** Les noms des clients du magasin, pour une liste de factures qui ne porte que leur numéro. */
function facNoms(int $shop): array
{
    $N = [];
    foreach (['b2b', 'b2c'] as $t) {
        foreach ((pclListe($shop, $t) ?? []) as $id => $c) {
            $N[(int) $id] = is_array($c) ? (pclTexte($c['company_name'] ?? '') ?: trim(pclTexte($c['name'] ?? '') . ' ' . pclTexte($c['surname'] ?? ''))) : '';
        }
    }
    return array_filter($N);
}

/**
 * Les factures d'une période : [liste | null, réponse, nombre de factures dont les notes de crédit n'ont pas été lues].
 * $notes : lire leurs notes de crédit (facNotesDe) ; le contrôle du ZIP s'en passe.
 */
function facFacturesDe(int $shop, string $periode, bool $notes = true): array
{
    [$d, $r] = achLire('/shops/' . $shop . '/invoices?date=' . $periode, 40);
    if ($d === null) { return [null, $r, 0]; }
    $L = array_values(array_filter(achListe($d), static fn ($f) => achAMoi($f, $shop) && (int) ($f['id'] ?? 0) > 0));
    [$L, $nonLues] = $notes ? facNotesDe($shop, $L) : [$L, 0];
    $sansNom = array_filter($L, static fn ($f) => pclTexte($f['consignee_name'] ?? '') === '');
    $noms = $sansNom !== [] ? facNoms($shop) : [];
    $F = array_map(static fn ($f) => facFacture($f, $noms), $L);
    usort($F, static fn ($a, $b) => [$b['date'], $b['id']] <=> [$a['date'], $a['id']]);
    return [$F, $r, $nonLues];
}

/**
 * Les notes de crédit des factures d'une liste (audit fonctionnel du 04/12/2026, part 2, « Différent » 1) : la liste de
 * TF Buddy ne les porte jamais (0 facture sur 1 239 en 2026), et Documents, Peppol et le récapitulatif les perdaient.
 * Elles se lisent par facture (`/invoices/{id}?with_corrections=1`, comme « Documents émis » du panel), pour celles que
 * leurs notes ont réduites (`invoice_value_after_corrections` ≠ `invoice_value`), FAC_NOTES_MAX au plus.
 * → [liste complétée, nombre de factures réduites dont les notes n'ont pas été lues].
 */
function facNotesDe(int $shop, array $L): array
{
    $ids = [];
    foreach ($L as $i => $f) {
        if (!empty($f['corrections']) || !is_numeric($f['invoice_value_after_corrections'] ?? null) || !is_numeric($f['invoice_value'] ?? null)) { continue; }
        if (abs((float) $f['invoice_value_after_corrections'] - (float) $f['invoice_value']) > 0.004) { $ids['f' . $i] = (int) $f['id']; }
    }
    if ($ids === []) { return [$L, 0]; }
    $lus = array_slice($ids, 0, FAC_NOTES_MAX, true);
    $D = achParallele(array_map(static fn ($id) => '/invoices/' . $id . '?with_corrections=1', $lus), 25);
    $nonLues = count($ids) - count($lus);
    foreach ($lus as $k => $id) {
        $o = achObjet($D[$k] ?? null);
        $C = $o === null ? null : ($o['corrections'] ?? ($o['invoice']['corrections'] ?? null));
        if (!is_array($C) || (int) ($o['invoice']['id'] ?? $o['id'] ?? $id) !== $id) { $nonLues++; continue; }
        $L[(int) substr($k, 1)]['corrections'] = array_values(array_filter($C, static fn ($c) => is_array($c) && achAMoi($c, $shop)));
    }
    return [$L, $nonLues];
}

/** GET /dashboard/factures/emises?periode= — les factures d'un mois ou d'une année. */
function ep_factures_emises(int $shop): array
{
    [$p] = facPeriode($_GET['periode'] ?? '', date('Y-m-d'));
    [$F, $r, $nonLues] = facFacturesDe($shop, $p);
    if ($F === null) { return achIllisible($r, 'les factures'); }
    // Toutes les factures (Documents, Peppol, le récapitulatif) ; le résumé des entreprises et le compte des particuliers
    // pour Émises (facEmisesEntreprises).
    [$resE, $part] = facEmisesEntreprises($F);
    return ['ok' => true, 'periode' => $p, 'factures' => $F, 'resume' => facResume($F), 'resumeEntreprises' => $resE, 'particuliers' => $part,
        'notesNonLues' => $nonLues, 'magasin' => caiMagasin()];
}

/** Une facture du magasin : [objet brut | null, réponse]. */
function facFactureBrute(int $shop, int $id, string $requete = ''): array
{
    [$d, $r] = achLire('/invoices/' . $id . $requete, 25);
    $o = achObjet($d);
    if ($o !== null && is_array($o['invoice'] ?? null)) { $o = $o['invoice'] + ['after_corrections' => $o['after_corrections'] ?? null, 'corrections' => $o['corrections'] ?? ($o['invoice']['corrections'] ?? [])]; }
    return [$o !== null && achAMoi($o, $shop) ? $o : null, $r + ['autre' => $o !== null && !achAMoi($o, $shop)]];
}

/** GET /dashboard/factures/facture?id= — une facture, ses lignes (après corrections), ses tickets, ses corrections. */
function ep_factures_facture(int $shop): array
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) { http_response_code(400); return ['error' => 'facture manquante']; }
    [$o, $r] = facFactureBrute($shop, $id, '?include=products&with_corrections=1');
    if ($o === null) { return !empty($r['autre']) ? caiPasAMoi('Cette facture n’est pas celle du magasin.') : achIllisible($r, 'cette facture'); }
    $f = facFacture($o);
    $G = is_array($o['after_corrections']['grouped_products'] ?? null) ? $o['after_corrections']['grouped_products'] : (array) ($o['grouped_products'] ?? $o['products'] ?? []);
    $lignes = [];
    foreach ($G as $p) {
        if (!is_array($p)) { continue; }
        $q = (float) ($p['quantity_after_corrections'] ?? $p['quantity'] ?? 0);
        $lignes[] = ['nom' => pclTexte($p['product_name'] ?? '') . (pclTexte($p['product_portion_label'] ?? '') !== '' ? ' · ' . pclTexte($p['product_portion_label']) : ''),
            'q' => round($q, 3), 'avant' => isset($p['quantity_original']) ? round((float) $p['quantity_original'], 3) : null, 'pu' => round((float) ($p['unit_gross_price'] ?? 0), 2),
            'tva' => (int) round((float) ($p['item_tax_perc'] ?? 0)), 'total' => round((float) ($p['total_gross_value_after_discount'] ?? 0), 2)];
    }
    [$d] = achLire('/invoices/' . $id . '/transactions', 20);
    $T = array_map(static function ($t) {
        $ts = pclTexte($t['insert_timestamp'] ?? $t['insert_time'] ?? '');
        return ['id' => (int) ($t['id'] ?? 0), 'cle' => pclTexte($t['ticket_key'] ?? ''), 'jour' => caiJour($ts), 'h' => caiHeure($ts),
            'total' => round((float) ($t['total_gross_amount_after_discount'] ?? 0), 2), 'remarque' => pclTexte($t['remark'] ?? '') ?: null,
            'po' => (pclTexte($t['order_ref'] ?? '') ?: pclTexte($t['po_hash'] ?? '')) ?: null];
    }, achListe($d));
    // L'entreprise vue par Peppol (04/12/2026) : ce qui manque pour l'envoi se voit avant de cliquer.
    $e = $f['b2b'] && $f['client']['id'] > 0 ? facEntreprise($shop, $f['client']['id']) : null;
    return ['ok' => true, 'facture' => $f, 'lignes' => $lignes, 'tickets' => $T, 'entreprise' => $e !== null ? facClientPeppol($e) : null, 'magasin' => caiMagasin()];
}

/** La fiche d'un client du magasin dans TF Buddy (`/shops/{s}/clients/{c}` : `{client, profile}` ou la fiche seule) ; null si illisible. */
function facEntreprise(int $shop, int $client): ?array
{
    [$d] = achLire('/shops/' . $shop . '/clients/' . $client, 20);
    $c = is_array($d['client'] ?? null) ? $d['client'] : (is_array($d) ? (achObjet($d) ?? $d) : null);
    return is_array($c) && (int) ($c['id'] ?? $client) === $client ? $c + ['id' => $client] : null;
}

/** L'inscription Peppol du magasin : ['lu' => bool, 'participants' => […], 'actif' => bool]. */
function facMagasinPeppol(int $shop): array
{
    [$d] = achLire('/shops/' . $shop . '/peppol-participants', 20);
    return $d === null ? ['lu' => false, 'participants' => [], 'actif' => false] : ['lu' => true] + facParticipants($d);
}

/**
 * GET /dashboard/factures/peppol?clients=1,2 — l'onglet Peppol : l'inscription du magasin et, pour les entreprises des
 * documents listés (au plus 80), ce qui manque à leur fiche pour l'envoi (identifiant, adresse).
 */
function ep_factures_peppol(int $shop): array
{
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($_GET['clients'] ?? ''))), static fn ($x) => $x > 0))), 0, 80);
    $ch = ['m' => '/shops/' . $shop . '/peppol-participants'];
    foreach ($ids as $id) { $ch['c' . $id] = '/shops/' . $shop . '/clients/' . $id; }
    $D = achParallele($ch, 25);
    $E = [];
    foreach ($ids as $id) {
        $d = $D['c' . $id] ?? null;
        $c = is_array($d['client'] ?? null) ? $d['client'] : (is_array($d) ? (achObjet($d) ?? $d) : null);
        $E[$id] = is_array($c) ? facClientPeppol($c + ['id' => $id]) : null;
    }
    $m = $D['m'] === null ? ['lu' => false, 'participants' => [], 'actif' => false] : ['lu' => true] + facParticipants($D['m']);
    return ['ok' => true, 'magasinPeppol' => $m, 'entreprises' => (object) $E];
}

/** GET /dashboard/factures/produits — les produits en vente, pour une ligne ajoutée à une note de crédit. */
function ep_factures_produits(int $shop): array
{
    [$d, $r] = achLire('/shops/' . $shop . '/products/available', 40);
    if ($d === null) { return achIllisible($r, 'les produits en vente'); }
    return ['ok' => true, 'produits' => array_values(facProduits($d))];
}

/**
 * GET /dashboard/factures/impayes-clients — les entreprises qui ont des factures à payer (`/shops/{s}/unpaid-invoices/clients`,
 * puis les impayés de chacune, comme la fenêtre « Relances » du panel), chacune comptée comme sa fiche (facImpayesResume) ;
 * l'échu d'abord.
 */
function ep_factures_impayes_clients(int $shop): array
{
    [$d, $r] = achLire('/shops/' . $shop . '/unpaid-invoices/clients', 25);
    if ($d === null) { return achIllisible($r, 'les entreprises aux factures impayées'); }
    $C = [];
    foreach (achListe($d) as $c) {
        if (!is_array($c) || (int) ($c['id'] ?? 0) <= 0 || (isset($c['is_b2b']) && !(int) $c['is_b2b'])) { continue; }
        $C[(int) $c['id']] = facClient($c);
    }
    $C = array_slice($C, 0, 80, true);
    $ch = [];
    foreach (array_keys($C) as $id) { $ch[$id] = '/shops/' . $shop . '/clients/' . $id . '/unpaid-invoices'; }
    $D = achParallele($ch, 25);
    $out = []; $tot = ['n' => 0, 'montant' => 0.0, 'echu' => 0.0];
    foreach ($C as $id => $c) {
        $F = $D[$id] === null ? null : array_values(array_filter(array_map(static fn ($f) => facFacture($f), array_filter(achListe($D[$id]), static fn ($f) => achAMoi($f, $shop))), static fn ($f) => !$f['payee'] && !$f['credite'] && $f['id'] > 0));
        $res = $F === null ? null : facImpayesResume($F);
        if ($res !== null && $res['n'] === 0) { continue; }
        $out[] = ['id' => $id, 'nom' => $c['nom'], 'tva' => $c['tva'], 'resume' => $res];
        if ($res !== null) { $tot['n'] += $res['n']; $tot['montant'] += $res['montant']; $tot['echu'] += $res['echu']['montant']; }
    }
    usort($out, static fn ($a, $b) => [-($a['resume']['echu']['montant'] ?? 0), -($a['resume']['montant'] ?? 0), $a['nom']] <=> [-($b['resume']['echu']['montant'] ?? 0), -($b['resume']['montant'] ?? 0), $b['nom']]);
    return ['ok' => true, 'clients' => $out, 'total' => ['entreprises' => count($out), 'n' => $tot['n'], 'montant' => round($tot['montant'], 2), 'echu' => round($tot['echu'], 2)], 'magasin' => caiMagasin()];
}

/** GET /dashboard/factures/client?client= — toutes les factures d'un client, payées comprises (`/shops/{s}/clients/{c}/invoices`). */
function ep_factures_client(int $shop): array
{
    $cl = (int) ($_GET['client'] ?? 0);
    if ($cl <= 0) { http_response_code(400); return ['error' => 'client manquant']; }
    [$d, $r] = achLire('/shops/' . $shop . '/clients/' . $cl . '/invoices', 30);
    if ($d === null) { return achIllisible($r, 'les factures de ce client'); }
    $F = array_values(array_filter(array_map(static fn ($f) => facFacture($f), array_filter(achListe($d), static fn ($f) => achAMoi($f, $shop) && (int) ($f['id'] ?? 0) > 0)),
        static fn ($f) => $f['client']['id'] === $cl || $f['client']['id'] === 0));
    usort($F, static fn ($a, $b) => [$b['date'], $b['id']] <=> [$a['date'], $a['id']]);
    return ['ok' => true, 'client' => $cl, 'factures' => $F, 'resume' => facResume($F), 'magasin' => caiMagasin()];
}
/** Les pays de l'Union dont un numéro de TVA se reconnaît dans la recherche d'Émises (préfixe VIES ; EL pour la Grèce). */
const FAC_TVA_PAYS = ['AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'EL', 'ES', 'FI', 'FR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK', 'XI'];

/**
 * Un numéro de TVA remis en forme, ou null si le texte n'en est pas un (18/12/2026, Sam : « get factures from id company » ;
 * maquette `docs/maquettes/factures-par-tva`). Belge : « BE » + 10 chiffres, depuis `BE0412.338.901`, `be 0412 338 901`
 * ou `0412338901` ; un numéro d'entreprise commence par 0 ou 1. Pas l'ancien numéro à 9 chiffres : il se lirait pendant
 * qu'on tape les dix (une lecture pour rien à chaque fois). Ailleurs dans l'Union : le
 * préfixe du pays et 8 à 12 signes, dont 7 chiffres au moins. La même règle que `tvaForme` de factures.js. Fonction pure.
 */
function facTvaForme(string $q): ?string
{
    $s = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $q));
    if (preg_match('/^(?:BE)?([01]\d{9})$/', $s, $m)) { return 'BE' . $m[1]; }
    if (preg_match('/^([A-Z]{2})[0-9A-Z]{8,12}$/', $s, $m) && $m[1] !== 'BE' && in_array($m[1], FAC_TVA_PAYS, true)
        && preg_match_all('/\d/', $s) >= 7) {
        return $s;
    }
    return null;
}

/**
 * Les entreprises du magasin qui portent ce numéro de TVA, par liste blanche `{id, nom, tva, ville}` (cinq au plus) ;
 * `$liste` : celle de pclListe (`[id => pclCourt]`). Fonction pure.
 */
function facEntreprisesTva(array $liste, string $tva): array
{
    $out = [];
    foreach ($liste as $c) {
        if (!is_array($c) || (int) ($c['id'] ?? 0) <= 0 || facTvaForme((string) ($c['tva'] ?? '')) !== $tva) { continue; }
        $out[] = ['id' => (int) $c['id'], 'nom' => (string) ($c['nom'] ?? ''), 'tva' => $tva, 'ville' => (string) ($c['ville'] ?? '')];
        if (count($out) >= 5) { break; }
    }
    return $out;
}

/**
 * GET /dashboard/factures/par-tva?tva= — l'entreprise du magasin qui porte ce numéro de TVA (18/12/2026) : la liste des
 * entreprises de TF Buddy (`/shops/{s}/clients?type=b2b`, gardée un quart d'heure comme dans Clients), rien d'autre ; pas
 * de VIES (il chercherait hors du magasin). Une lecture, aucune écriture. Ses factures : `/dashboard/factures/client`.
 */
function ep_factures_par_tva(int $shop): array
{
    $tva = facTvaForme((string) ($_GET['tva'] ?? ''));
    if ($tva === null) { http_response_code(400); return ['error' => 'numéro de TVA illisible']; }
    $L = pclListe($shop, 'b2b');
    if ($L === null) { return ['ok' => false, 'refus' => false, 'motif' => 'TF Buddy ne rend pas les entreprises du magasin.']; }
    return ['ok' => true, 'tva' => $tva, 'entreprises' => facEntreprisesTva($L, $tva), 'magasin' => caiMagasin()];
}
/** GET /dashboard/factures/avoir?id= — les lignes d'une facture, pour une note de crédit. */
function ep_factures_avoir(int $shop): array
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) { http_response_code(400); return ['error' => 'facture manquante']; }
    // Avec ses notes : le montant d'en-tête est celui d'après elles (`after_corrections`, Confort 3).
    [$o, $r] = facFactureBrute($shop, $id, '?with_corrections=1');
    if ($o === null) { return !empty($r['autre']) ? caiPasAMoi('Cette facture n’est pas celle du magasin.') : achIllisible($r, 'cette facture'); }
    [$d, $r] = achLire('/invoices/' . $id . '?target=credit_note', 25);
    $b = achObjet($d);
    if ($b === null) { return achIllisible($r, 'les lignes de cette facture'); }
    return ['ok' => true, 'facture' => facFacture($o), 'lignes' => facLignesAvoir($b), 'magasin' => caiMagasin()];
}

/** Les factures non payées d'un client du magasin : [liste | null, réponse]. */
function facImpayees(int $shop, int $client): array
{
    [$d, $r] = achLire('/shops/' . $shop . '/clients/' . $client . '/unpaid-invoices', 25);
    if ($d === null) { return [null, $r]; }
    $F = array_values(array_filter(array_map(static fn ($f) => facFacture($f), array_filter(achListe($d), static fn ($f) => achAMoi($f, $shop))), static fn ($f) => !$f['payee'] && !$f['credite'] && $f['id'] > 0));
    usort($F, static fn ($a, $b) => [$a['echeance'] ?? $a['date'], $a['id']] <=> [$b['echeance'] ?? $b['date'], $b['id']]);
    return [$F, $r];
}

/**
 * Les impayés d'un client, comptés une seule fois pour Factures et pour la fiche Client (doublon 8, 03/12/2026) : le total,
 * l'échu (l'échéance est passée : `retard` de facFacture) et l'à échoir (échéance à venir ou sans échéance), à part.
 * Fonction pure.
 */
function facImpayesResume(array $F): array
{
    $r = ['n' => 0, 'montant' => 0.0, 'echu' => ['n' => 0, 'montant' => 0.0], 'aEchoir' => ['n' => 0, 'montant' => 0.0]];
    foreach ($F as $f) {
        if (!is_array($f) || !empty($f['payee']) || !empty($f['credite'])) { continue; }
        $k = !empty($f['retard']) ? 'echu' : 'aEchoir';
        $m = (float) ($f['montant'] ?? 0);
        $r['n']++; $r['montant'] += $m; $r[$k]['n']++; $r[$k]['montant'] += $m;
    }
    $r['montant'] = round($r['montant'], 2);
    foreach (['echu', 'aEchoir'] as $k) { $r[$k]['montant'] = round($r[$k]['montant'], 2); }
    return $r;
}

/** GET /dashboard/factures/impayees?client= — les impayés d'un client : la relance, la vue d'un client, sa fiche. */
function ep_factures_impayees(int $shop): array
{
    $cl = (int) ($_GET['client'] ?? 0);
    if ($cl <= 0) { http_response_code(400); return ['error' => 'client manquant']; }
    [$F, $r] = facImpayees($shop, $cl);
    if ($F === null) { return achIllisible($r, 'les factures non payées de ce client'); }
    return ['ok' => true, 'client' => $cl, 'factures' => $F, 'resume' => facImpayesResume($F), 'magasin' => caiMagasin()];
}

/** GET /dashboard/factures/compte — le nombre de clients à facturer (factures et paiements différés), pour le rail. */
function ep_factures_compte(int $shop): array
{
    $D = achParallele(['f' => '/shops/' . $shop . '/clients/invoice-pending', 'd' => '/shops/' . $shop . '/clients/deferral-pending'], 15);
    if ($D['f'] === null && $D['d'] === null) { return ['ok' => true, 'aFacturer' => null]; }
    $ids = [];
    foreach (['f', 'd'] as $k) { foreach (achListe($D[$k]) as $c) { if ((int) ($c['id'] ?? 0) > 0) { $ids[(int) $c['id']] = true; } } }
    return ['ok' => true, 'aFacturer' => count($ids)];
}

/**
 * GET /dashboard/factures/document?type=facture|correction|recap&id=&lang=&periode= — la pièce au gabarit des documents
 * (version A, panel/src/doc_magasin.php) : une facture, une note de crédit (dans la langue choisie), le récapitulatif d'un
 * mois. Une pièce légale dont une mention obligatoire manque, ou dont les lignes ne retombent pas sur le total de TF Buddy
 * (à 2 cents près), n'est pas recomposée : son original TF Buddy est servi. `original=1` sert toujours l'original.
 */
function ep_factures_document(): void
{
    $json = static function (int $code, string $msg): void {
        http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit;
    };
    $shop = achShop(); $id = (int) ($_GET['id'] ?? 0); $type = (string) ($_GET['type'] ?? '');
    $lang = facLangue($_GET['lang'] ?? '');
    // En polonais, en italien : l'original de TF Buddy (lot 4) ; le récapitulatif du mois reste composé, en français.
    $original = !empty($_GET['original']) || ($type !== 'recap' && !facLangueComposee($lang));
    if ($shop <= 0 || !in_array($type, ['facture', 'correction', 'recap'], true) || ($type !== 'recap' && $id <= 0)) { $json(400, 'document inconnu'); }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { $json(503, 'TF Buddy n’est pas configuré au cockpit'); }
    @set_time_limit(90);
    if ($type === 'recap') {
        [$mois] = caiMois($_GET['periode'] ?? '', date('Y-m-d'));
        // A2 et décision 12 (05/12/2026, audit complet) : l'original porte le nom du composé, sans suffixe.
        if ($original) { dmOriginal('/shops/' . $shop . '/invoices/summary?period=' . $mois, dmFichier('Factures', dmCourt(dmMagasin($shop)), $mois)); }
        [$F, $r] = facFacturesDe($shop, $mois);
        if ($F === null) { $json(!empty($r['refus']) ? 403 : 502, 'TF Buddy ne rend pas les factures de ce mois.'); }
        $m = dmMagasin($shop);
        $doc = facDocRecap($F, $m, $mois);
        dmSortie($doc['html'], dmFichier('Factures', dmCourt($m), $mois), $doc['pied'], 'fr', true);
    }
    // Une note de crédit se vérifie par sa facture (`facture`) : elle doit être de cette facture, et la facture du magasin.
    $idf = $type === 'facture' ? $id : (int) ($_GET['facture'] ?? 0);
    [$o, $r] = $idf > 0 ? facFactureBrute($shop, $idf, '?include=products&with_corrections=1') : [null, ['refus' => false]];
    if ($o === null) { $json(!empty($r['refus']) || !empty($r['autre']) ? 403 : 404, 'ce document n’est pas celui du magasin'); }
    $f = facFacture($o);
    if ($type === 'correction' && !in_array($id, array_column($f['corrections'], 'id'), true)) { $json(404, 'cette note de crédit n’est pas de cette facture'); }
    $num = $type === 'facture' ? $f['numero'] : (string) (array_values(array_filter($f['corrections'], static fn ($c) => $c['id'] === $id))[0]['numero'] ?? $id);
    $chemin = ($type === 'facture' ? '/invoices/' : '/corrections/') . $id . '/document?lang=' . $lang;
    $nom = dmFichier($type === 'facture' ? 'Facture' : 'Note-de-credit', $num);
    if ($original) { dmOriginal($chemin, $nom); }   // A2
    $m = dmMagasin($shop);
    // Les tickets de la facture (numéro, heure, moyen de paiement) ; illisibles, ceux que portent ses lignes.
    $T = [];
    if ($type === 'facture') { [$dT] = achLire('/invoices/' . $id . '/transactions', 20); $T = achListe($dT); }
    $doc = $type === 'facture' ? facDocFacture($o, $m, $lang, $T) : facDocAvoir($o, $id, $m, $lang);
    if ($doc === null) { dmOriginal($chemin, $nom); }   // A2
    dmSortie($doc['html'], $nom, $doc['pied'], $lang);
}

/** La langue d'un PDF demandée : une de FAC_LANGUES, sinon le français. */
function facLangue(mixed $v): string { return in_array($v, FAC_LANGUES, true) ? (string) $v : 'fr'; }

/** La recomposition au gabarit parle-t-elle cette langue ? Sinon l'original de TF Buddy est servi. */
function facLangueComposee(string $lang): bool { return in_array($lang, FAC_LANGUES_COMPOSEES, true); }

/**
 * Le ZIP des factures cochées (04/12/2026, lot 4 ; le panel : « Télécharger groupé », `POST /invoices/zip`, corps = la
 * liste des ids, `InvoiceRepository::getGroupedInvoicesPDF`). Rien ne s'écrit. Chaque id doit être une facture du magasin,
 * contrôlée dans la liste relue d'où elle a été cochée : les factures d'un client (`client`, payées comprises) ou d'une
 * période (`periode`, un mois ou une année) ; un seul id étranger, et rien ne part. Le fichier de TF Buddy est rendu tel
 * quel (un ZIP : « PK »), sa langue en `Accept-Language` (`lang`). → ['ok', 'octets', 'nom', 'n'] ou le refus (code HTTP posé).
 */
function facZip(int $shop, array $b): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', is_array($b['ids'] ?? null) ? $b['ids'] : []), static fn ($i) => $i > 0)));
    if ($ids === []) { http_response_code(400); return ['error' => 'Cochez au moins une facture.']; }
    if (count($ids) > FAC_ZIP_MAX) { http_response_code(422); return ['error' => 'Au plus ' . FAC_ZIP_MAX . ' factures par ZIP : cochez-en moins.']; }
    $cl = (int) ($b['client'] ?? 0);
    if ($cl > 0) {
        [$d, $r] = achLire('/shops/' . $shop . '/clients/' . $cl . '/invoices', 30);
        $L = $d === null ? null : array_filter(achListe($d), static fn ($f) => is_array($f) && achAMoi($f, $shop));
        $etiquette = 'client-' . $cl;
    } else {
        [$p] = facPeriode($b['periode'] ?? '', date('Y-m-d'));
        [$F, $r] = facFacturesDe($shop, $p, false);
        $L = $F;
        $etiquette = $p;
    }
    if ($L === null) { http_response_code(!empty($r['refus']) ? 403 : 502); return ['error' => 'TF Buddy ne rend pas les factures à contrôler : rien n’est demandé. Relisez dans un instant.']; }
    $connues = array_map(static fn ($f) => (int) ($f['id'] ?? 0), $L);
    if (array_diff($ids, $connues) !== []) { return caiPasAMoi('Une facture cochée n’est pas une facture du magasin pour cette liste : relisez, puis cochez de nouveau.'); }
    $lang = facLangue($b['lang'] ?? '');
    [$code, $raw] = tfaBinairePost('/invoices/zip', array_map('strval', $ids), 120, $lang);
    $zip = facZipDe($code, $raw);
    if ($zip === null) {
        http_response_code($code === 0 ? 504 : 502);
        return ['error' => $code === 0 ? 'TF Buddy n’a pas rendu le ZIP à temps : réessayez avec moins de factures.' : 'TF Buddy ne rend pas le ZIP de ces factures (HTTP ' . $code . ').'];
    }
    $n = count($ids);
    return ['ok' => true, 'octets' => $zip, 'n' => $n, 'nom' => dmFichier('Factures', $etiquette, $n . ($n > 1 ? '-factures' : '-facture')) . '.zip'];
}

/** Un ZIP de TF Buddy : les octets tels quels (« PK »), ou ceux d'une enveloppe JSON en base64 ; null sinon. */
function facZipDe(int $code, mixed $raw): ?string
{
    if ($code !== 200 || !is_string($raw) || $raw === '') { return null; }
    if (str_starts_with($raw, 'PK')) { return $raw; }
    $j = json_decode($raw, true);
    $z = is_array($j) ? base64_decode((string) ($j['data'] ?? $j['file'] ?? ''), true) : false;
    return is_string($z) && str_starts_with($z, 'PK') ? $z : null;
}

/** Sort le ZIP en téléchargement, puis exit. */
function facZipSortie(array $z): void
{
    header('Content-Type: application/zip');
    header('Content-Length: ' . strlen($z['octets']));
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="' . $z['nom'] . '"');
    echo $z['octets'];
    exit;
}

/** Les lignes groupées d'une facture brute : celles d'après corrections si TF Buddy les donne, sinon celles de la facture. */
function facDocGroupes(array $o): array
{
    $G = is_array($o['after_corrections']['grouped_products'] ?? null) ? $o['after_corrections']['grouped_products'] : (array) ($o['grouped_products'] ?? $o['products'] ?? []);
    return array_values(array_filter($G, 'is_array'));
}

/**
 * Les lignes de la facture telle que TF Buddy l'a émise, quand il les donne avec elle (`include=products` :
 * `grouped_products`, sinon `products`, une ligne par ticket, regroupées ici par `group_key`) :
 * [clé => {cle, idp, nom, portion, q, pu, tva, total}]. [] s'il ne les donne pas, ou si une ligne n'a pas son produit,
 * sa quantité, son prix ou son taux : la pièce se compose alors comme avant (une note de prix part en original).
 * Décision 11 de l'audit complet (05/12/2026, variante A) ; la forme réelle de ces lignes n'a pas été vue.
 */
function facDocOrigine(array $o): array
{
    $G = is_array($o['grouped_products'] ?? null) && $o['grouped_products'] !== [] ? $o['grouped_products'] : (array) ($o['products'] ?? []);
    $O = [];
    foreach ($G as $p) {
        if (!is_array($p)) { continue; }
        if (!isset($p['quantity'], $p['unit_gross_price'], $p['item_tax_perc']) || !is_numeric($p['quantity']) || !is_numeric($p['unit_gross_price'])
            || !is_numeric($p['item_tax_perc']) || ((int) ($p['id_product'] ?? 0) <= 0 && pclTexte($p['group_key'] ?? '') === '')) { return []; }
        $pu = round((float) ($p['unit_gross_price'] ?? 0), 2); $tva = round((float) ($p['item_tax_perc'] ?? 0), 2);
        $idp = (int) ($p['id_product'] ?? 0);
        $k = pclTexte($p['group_key'] ?? '') ?: $idp . '|' . number_format($pu, 2, '.', '') . '|' . $tva;
        $q = (float) ($p['quantity'] ?? 0);
        $t = isset($p['total_gross_value_after_discount']) ? (float) $p['total_gross_value_after_discount'] : $pu * $q - (float) ($p['item_discount_value'] ?? 0);
        $O[$k] ??= ['cle' => $k, 'idp' => $idp, 'nom' => pclTexte($p['product_name'] ?? ''), 'portion' => pclTexte($p['product_portion_label'] ?? ''), 'q' => 0.0, 'pu' => $pu, 'tva' => $tva, 'total' => 0.0];
        $O[$k]['q'] += $q; $O[$k]['total'] += $t;
    }
    return $O;
}

/**
 * Les lignes de la facture telle qu'elle a été émise (avant ses notes de crédit) et ce qu'elles sont devenues :
 * [[nom, portion, q, pu, tva, total, qa, puApres, totalApres], …].
 * Décision 11 de l'audit complet (05/12/2026) : quand TF Buddy donne les lignes d'origine (facDocOrigine), chaque ligne d'après corrections
 * retrouve la sienne, par sa clé, sinon par son produit (portion et TVA) s'il n'en reste qu'une de part et d'autre (le
 * panel refait la clé `id|prix|tva` d'une ligne dont le prix change) ; une ligne d'origine sans suite est retirée (qa 0),
 * une ligne sans origine est ajoutée par la note (q 0). Le prix, la remise et le total d'origine sont alors ceux de TF
 * Buddy. Sans lignes d'origine : comme avant, la quantité d'origine et un total qui la suit (une note qui change un prix
 * ne se recompose pas, le garde-fou sert l'original).
 */
function facDocLignesEmises(array $o): array
{
    $A = facDocGroupes($o);
    $O = is_array($o['after_corrections']['grouped_products'] ?? null) ? facDocOrigine($o) : [];
    if ($O !== []) {
        $prod = static fn (array $x): string => $x['idp'] . '|' . $x['portion'] . '|' . $x['tva'];
        $apres = []; $libres = [];
        foreach ($A as $p) {
            $x = ['idp' => (int) ($p['id_product'] ?? 0), 'nom' => pclTexte($p['product_name'] ?? ''), 'portion' => pclTexte($p['product_portion_label'] ?? ''),
                'qa' => (float) ($p['quantity_after_corrections'] ?? $p['quantity'] ?? 0), 'puApres' => round((float) ($p['unit_gross_price'] ?? 0), 2), 'tva' => round((float) ($p['item_tax_perc'] ?? 0), 2)];
            $x['totalApres'] = (float) ($p['total_gross_value_after_discount'] ?? $x['puApres'] * $x['qa']);
            $k = pclTexte($p['group_key'] ?? '');
            if ($k !== '' && isset($O[$k]) && !isset($apres[$k])) { $apres[$k] = $x; } else { $libres[] = $x; }
        }
        // Les lignes dont la clé a changé : une seule ligne d'origine libre et une seule ligne d'après pour ce produit.
        $restes = array_diff_key($O, $apres);
        foreach ($libres as $i => $x) {
            $c = array_keys(array_filter($restes, static fn ($y) => $prod($y) === $prod($x)));
            $m = array_filter($libres, static fn ($y) => $prod($y) === $prod($x));
            if (count($c) === 1 && count($m) === 1) { $apres[$c[0]] = $x; unset($restes[$c[0]], $libres[$i]); }
        }
        $L = [];
        foreach ($O as $k => $y) {
            $x = $apres[$k] ?? ['qa' => 0.0, 'puApres' => $y['pu'], 'totalApres' => 0.0];
            $L[] = ['nom' => $y['nom'], 'portion' => $y['portion'], 'q' => round($y['q'], 3), 'qa' => round($x['qa'], 3), 'pu' => $y['pu'], 'puApres' => $x['puApres'],
                'tva' => $y['tva'], 'total' => round($y['total'], 2), 'totalApres' => round($x['totalApres'], 2)];
        }
        foreach ($libres as $x) {
            $L[] = ['nom' => $x['nom'], 'portion' => $x['portion'], 'q' => 0.0, 'qa' => round($x['qa'], 3), 'pu' => $x['puApres'], 'puApres' => $x['puApres'],
                'tva' => $x['tva'], 'total' => 0.0, 'totalApres' => round($x['totalApres'], 2)];
        }
        return $L;
    }
    $L = [];
    foreach ($A as $p) {
        $qa = (float) ($p['quantity_after_corrections'] ?? $p['quantity'] ?? 0);
        $qo = isset($p['quantity_original']) ? (float) $p['quantity_original'] : (float) ($p['quantity'] ?? $qa);
        $pu = round((float) ($p['unit_gross_price'] ?? 0), 2);
        $ta = (float) ($p['total_gross_value_after_discount'] ?? $pu * $qa);
        if (abs($qo - $qa) < 1e-9) { $t = $ta; }
        elseif ($qa > 1e-9) { $t = $ta * $qo / $qa; }
        else { $t = $pu * $qo - (float) ($p['item_discount_value'] ?? 0); }
        $por = pclTexte($p['product_portion_label'] ?? '');
        $L[] = ['nom' => pclTexte($p['product_name'] ?? ''), 'portion' => $por, 'q' => round($qo, 3), 'qa' => round($qa, 3), 'pu' => $pu, 'puApres' => $pu,
            'tva' => round((float) ($p['item_tax_perc'] ?? 0), 2), 'total' => round($t, 2), 'totalApres' => round($ta, 2)];
    }
    return $L;
}

/** La TVA par taux, depuis des montants TTC : [taux => [base HT, TVA]], en ordre croissant. */
function facDocTvaParTaux(array $L, string $cle = 'total'): array
{
    $V = [];
    foreach ($L as $l) {
        $k = (string) $l['tva'];
        $V[$k] = ($V[$k] ?? 0.0) + $l[$cle];
    }
    ksort($V, SORT_NUMERIC);
    $out = [];
    foreach ($V as $taux => $ttc) { $ht = round($ttc / (1 + (float) $taux / 100), 2); $out[$taux] = [$ht, round($ttc - $ht, 2)]; }
    return $out;
}

/**
 * La TVA d'une facture telle que TF Buddy l'a calculée (arrondie ligne par ligne) : `vat_groups` ({"6.00": {net, vat}}),
 * sinon, pour un seul taux, `total_net` et `total_tax` : [taux => [base HT, TVA]] en ordre croissant ; null s'il ne les
 * donne pas (le composé recalcule alors depuis le TTC, facDocTvaParTaux). Le recalcul s'écartait de TF Buddy de 1 à
 * 5 cents sur une facture sur deux (audit fonctionnel du 04/12/2026 ; 78 sur 149 en novembre, magasins 2 et 3). $L : les
 * lignes de la pièce (leurs taux). Fonction pure.
 */
function facDocTvaTfb(array $o, array $L): ?array
{
    $V = [];
    if (is_array($o['vat_groups'] ?? null) && $o['vat_groups'] !== []) {
        foreach ($o['vat_groups'] as $taux => $g) {
            if (!is_numeric($taux) || !is_array($g) || !is_numeric($g['net'] ?? null) || !is_numeric($g['vat'] ?? null)) { return null; }
            $V[(string) round((float) $taux, 2)] = [round((float) $g['net'], 2), round((float) $g['vat'], 2)];
        }
    } else {
        $T = array_values(array_unique(array_map(static fn ($l) => (string) round((float) $l['tva'], 2), $L)));
        if (count($T) !== 1 || !is_numeric($o['total_net'] ?? null) || !is_numeric($o['total_tax'] ?? null)) { return null; }
        $V[$T[0]] = [round((float) $o['total_net'], 2), round((float) $o['total_tax'], 2)];
    }
    ksort($V, SORT_NUMERIC);
    return $V;
}

/**
 * La TVA d'une note de crédit, par taux, depuis ses lignes telles que TF Buddy les a calculées (`products` : HT et TVA de
 * chaque ligne retirée, en négatif) : [taux => [base HT, TVA]] en positif ; null si elles ne les portent pas. Fonction pure.
 */
function facDocTvaAvoir(array $c): ?array
{
    $V = [];
    foreach (array_filter((array) ($c['products'] ?? []), 'is_array') as $p) {
        if (!is_numeric($p['total_net_value_after_discount'] ?? null) || !is_numeric($p['total_tax_value_after_discount'] ?? null)) { return null; }
        $k = (string) round((float) ($p['item_tax_perc'] ?? 0), 2);
        $V[$k] = [($V[$k][0] ?? 0.0) - (float) $p['total_net_value_after_discount'], ($V[$k][1] ?? 0.0) - (float) $p['total_tax_value_after_discount']];
    }
    if ($V === []) { return null; }
    ksort($V, SORT_NUMERIC);
    return array_map(static fn ($x) => [round($x[0], 2), round($x[1], 2)], $V);
}

/** Le client d'une facture : nom, adresse (deux lignes), TVA. */
function facDocClient(array $o, string $lang): string
{
    $T = dmT($lang);
    $tva = pclTexte($o['consignee_tax_number'] ?? '');
    return dmPartie($T['client'], pclTexte($o['consignee_name'] ?? ''), [pclTexte($o['consignee_address_1'] ?? ''), pclTexte($o['consignee_address_2'] ?? ''),
        $tva !== '' ? $T['tvaNo'] . ' ' . $tva : '']);
}

/**
 * L'émetteur d'une pièce : ce que TF Buddy y a figé (`consignor_*` : le libellé du magasin, sa rue, « CP ville », sa TVA,
 * son téléphone, son IBAN), comme l'original ; la fiche actuelle du magasin ($m, liste blanche) seulement si la pièce n'en
 * porte pas. La fiche imprimait son `name` (des personnes) et une seconde commune (audit fonctionnel du 04/12/2026, part 2,
 * « Différent » 3). Le BIC n'est pas sur la pièce : celui de la fiche. Fonction pure.
 */
function facDocEmetteur(array $o, array $m): array
{
    $t = static fn (string $k) => pclTexte($o[$k] ?? '');
    if ($t('consignor_name') === '') { return $m; }
    $e = ['nom' => $t('consignor_name')];
    foreach (['adresse' => 'consignor_address_1', 'cpVille' => 'consignor_address_2', 'tel' => 'consignor_phone'] as $k => $c) { if ($t($c) !== '') { $e[$k] = $t($c); } }
    if ($t('consignor_tax_number') !== '') { $e['tva'] = strtoupper((string) preg_replace('/\s+/', '', $t('consignor_tax_number'))); }
    if ($t('consignor_bank') !== '') { $e['iban'] = strtoupper(trim(chunk_split((string) preg_replace('/\s+/', '', $t('consignor_bank')), 4, ' '))); }
    if (isset($m['bic'])) { $e['bic'] = $m['bic']; }
    return $e;
}

/**
 * Les tickets d'une facture, que l'original imprime en tête (numéro, date et heure de la vente ; part 2, « Différent » 2) :
 * ceux de `/invoices/{id}/transactions` ($T), sinon ceux que portent ses lignes (`products` : `id_transaction`,
 * `sell_date`). [[numéro, « 12/11/2026 08:12 »], …] dans l'ordre des ventes. Fonction pure.
 */
function facDocTickets(array $o, array $T = []): array
{
    $V = [];
    foreach (array_filter($T, 'is_array') as $t) {
        $n = pclTexte($t['ticket_key'] ?? '') ?: ((int) ($t['id'] ?? 0) > 0 ? (string) (int) $t['id'] : '');
        if ($n !== '') { $V[$n] = [$n, pclTexte($t['insert_timestamp'] ?? $t['insert_time'] ?? '')]; }
    }
    if ($V === []) {
        foreach (array_filter((array) ($o['products'] ?? []), 'is_array') as $p) {
            if ((int) ($p['id_transaction'] ?? 0) <= 0) { continue; }
            $n = pclTexte($p['ticket_key'] ?? '') ?: (string) (int) $p['id_transaction'];
            $le = pclTexte($p['sell_date'] ?? '');
            if (!isset($V[$n]) || ($le !== '' && ($V[$n][1] === '' || $le < $V[$n][1]))) { $V[$n] = [$n, $le]; }
        }
    }
    uasort($V, static fn ($a, $b) => [$a[1], $a[0]] <=> [$b[1], $b[0]]);
    return array_values(array_map(static function ($x) {
        $ts = $x[1] !== '' ? strtotime($x[1]) : false;
        return [$x[0], $ts === false ? '' : date(strlen($x[1]) > 10 ? 'd/m/Y H:i' : 'd/m/Y', $ts)];
    }, $V));
}

/**
 * La page « Détail des tickets » d'une facture (09/12/2026, Sam : « je ne vois pas la page avec le détail des tickets » ;
 * maquette `docs/maquettes/facture-detail-tickets` validée : « ok code le et met en ligne ») : sur une nouvelle page, un
 * groupe par ticket (n°, date et heure ; son total à droite), ses articles dessous (désignation, portion, quantité, PU TTC,
 * remise, total), puis le nombre de tickets et le total. Les lignes sont celles que TF Buddy rend avec la facture
 * (`include=products` : une ligne par article et par ticket, `id_transaction`) ; le n° et l'heure, ceux de
 * `/invoices/{id}/transactions` ($T), sinon ceux des lignes. '' (pas de page) si une ligne n'a pas son ticket, sa
 * quantité ou son prix, ou si les lignes ne retombent pas sur la valeur de la facture (2 cents) : la facture reste alors
 * sur sa page. Fonction pure.
 */
function facDocDetailTickets(array $o, array $T, string $lang, float $valeur): string
{
    $L = array_values(array_filter((array) ($o['products'] ?? []), 'is_array'));
    if ($L === []) { return ''; }
    $parId = [];
    foreach (array_filter($T, 'is_array') as $t) { if ((int) ($t['id'] ?? 0) > 0) { $parId[(int) $t['id']] = $t; } }
    $G = [];
    foreach ($L as $p) {
        $id = (int) ($p['id_transaction'] ?? 0);
        if ($id <= 0 || !is_numeric($p['quantity'] ?? null) || !is_numeric($p['unit_gross_price'] ?? null)) { return ''; }
        $q = (float) $p['quantity']; $pu = round((float) $p['unit_gross_price'], 2);
        $tot = is_numeric($p['total_gross_value_after_discount'] ?? null) ? round((float) $p['total_gross_value_after_discount'], 2)
            : round($pu * $q - (float) ($p['item_discount_value'] ?? 0), 2);
        $rem = is_numeric($p['item_discount_value'] ?? null) ? round((float) $p['item_discount_value'], 2) : round($pu * $q - $tot, 2);
        if (!isset($G[$id])) {
            $t = $parId[$id] ?? [];
            $n = pclTexte($t['ticket_key'] ?? '') ?: (pclTexte($p['ticket_key'] ?? '') ?: (string) $id);
            $G[$id] = ['n' => $n, 'le' => pclTexte($t['insert_timestamp'] ?? $t['insert_time'] ?? ''), 'lignes' => [], 'total' => 0.0];
        }
        $le = pclTexte($p['sell_date'] ?? '');
        if (!isset($parId[$id]) && $le !== '' && ($G[$id]['le'] === '' || $le < $G[$id]['le'])) { $G[$id]['le'] = $le; }
        $G[$id]['lignes'][] = [['t' => pclTexte($p['product_name'] ?? ''), 's' => pclTexte($p['product_portion_label'] ?? '')], dmQ($q), dmEur($pu), $rem > 0.004 ? dmEur($rem) : '—', dmEur($tot)];
        $G[$id]['total'] += $tot;
    }
    if (abs(array_sum(array_column($G, 'total')) - $valeur) > 0.02) { return ''; }
    uasort($G, static fn ($a, $b) => [$a['le'], $a['n']] <=> [$b['le'], $b['n']]);
    $D = dmT($lang); $R = [];
    foreach ($G as $g) {
        $ts = $g['le'] !== '' ? strtotime($g['le']) : false;
        $quand = $ts === false ? '' : date(strlen($g['le']) > 10 ? 'd/m/Y H:i' : 'd/m/Y', $ts);
        $R[] = ['groupe' => $D['ticket'] . ' ' . $g['n'] . ($quand !== '' ? ' · ' . $quand : ''), 'droite' => [['t' => dmEur($g['total']), 'b' => true]]];
        array_push($R, ...$g['lignes']);
    }
    $nb = count($G);
    $R[] = ['total' => [$nb . ' ' . ($nb > 1 ? $D['ticketPl'] : $D['ticketUn']), '', '', '', dmEur($valeur)]];
    return '<div class="saut"></div>' . dmTitre($D['detailTickets'])
        . dmTable([[$D['designation'], '', null], [$D['qte'], 'num', 14], [$D['pu'], 'num', 22], [$D['remise'], 'num', 22], [$D['total'], 'num', 26]], $R);
}

/** Le type de paiement des tickets (`id_payment_type`), dans la langue de la pièce ; vide s'il n'est pas connu. Fonction pure. */
function facDocPaiement(array $T, string $lang): string
{
    $P = [];
    foreach (array_filter($T, 'is_array') as $t) {
        $x = FAC_PAIEMENTS[(int) ($t['id_payment_type'] ?? 0)] ?? null;
        if ($x !== null) { $P[$x[$lang] ?? $x['fr']] = true; }
    }
    return implode(', ', array_keys($P));
}

/** Les mentions sans lesquelles une pièce n'est pas recomposée : l'émetteur (nom, adresse, TVA), le client, le numéro. */
function facDocComplet(array $m, array $o): bool
{
    return ($m['raison'] ?? $m['nom'] ?? '') !== '' && (($m['adresse'] ?? '') !== '' || ($m['cpVille'] ?? '') !== '') && ($m['tva'] ?? '') !== ''
        && pclTexte($o['consignee_name'] ?? '') !== '' && pclTexte($o['invoice_number'] ?? $o['document_number'] ?? '') !== '';
}

/**
 * Le tableau des lignes d'une pièce : désignation, qté, PU HT, PU TTC, remise, TVA, total TTC. (05/12/2026, audit complet,
 * part 4, B4) Le prix unitaire hors TVA et la remise de chaque ligne (AR n° 1 TVA, art. 5), comme l'original de TF Buddy :
 * la remise est prix × quantité − total (celle du produit et la remise personnelle ensemble, que la facture ne sépare
 * pas), sa part en % dessous ; chaque ligne retombe à l'œil.
 */
function facDocTable(array $L, string $lang, string $cleQ = 'q', string $cleT = 'total'): string
{
    $T = dmT($lang);
    $R = [];
    foreach ($L as $l) {
        $brut = $l['pu'] * $l[$cleQ];
        $rem = round($brut - $l[$cleT], 2);
        $pc = $brut > 0 ? round($rem / $brut * 100, 1) : null;
        $R[] = [['t' => $l['nom'], 's' => $l['portion'] ?? ''], dmQ($l[$cleQ]), dmEur($l['pu'] / (1 + $l['tva'] / 100)), dmEur($l['pu']),
            $rem > 0.004 ? ['t' => dmEur($rem), 's' => $pc !== null ? dmPct($pc, abs($pc - round($pc)) < 1e-9 ? 0 : 1) : ''] : '—',
            dmPct($l['tva'], abs($l['tva'] - round($l['tva'])) < 1e-9 ? 0 : 1), dmEur($l[$cleT])];
    }
    return dmTable([[$T['designation'], '', null], [$T['qte'], 'num', 14], [$T['puHt'], 'num', 20], [$T['pu'], 'num', 20], [$T['remise'], 'num', 20], [$T['tva'], 'num', 13], [$T['total'], 'num', 24]], $R, $T['aucun']);
}

/**
 * Le tableau d'une note de crédit (décision 11 de l'audit complet, 05/12/2026, variante A : les colonnes de la facture) :
 * une ligne par écart de total, et dessous, en gris, ce qui change (« Qté : de 12 à 10 », « Prix TTC : de 6,20 € à
 * 5,70 € », « Remise : de 0,00 € à 4,08 € » ; la remise ne se dit que si son taux change). La ligne se recompte quand
 * elle le peut : quantité retirée × prix (comme avant), ou quantité × baisse du prix ; sinon « — » et l'écart seul.
 */
function facDocTableAvoir(array $L, string $lang): string
{
    $T = dmT($lang);
    $pct = static fn (float $t): string => dmPct($t, abs($t - round($t)) < 1e-9 ? 0 : 1);
    $R = [];
    foreach ($L as $l) {
        $brutO = $l['pu'] * $l['q']; $brutA = $l['puApres'] * $l['qa'];
        $remO = round($brutO - $l['total'], 2); $remA = round($brutA - $l['totalApres'], 2);
        $qCh = abs($l['dq']) > 0.0005;
        $pCh = $l['qa'] > 0 && abs($l['pu'] - $l['puApres']) > 0.004;
        // La remise change si son taux change (une remise qui suit la quantité ou le prix ne se dit pas).
        $rCh = $l['qa'] > 0 && $brutO > 0 && $brutA > 0 && abs($remO / $brutO - $remA / $brutA) > 0.0005;
        $s = array_filter([$l['portion'] ?? '',
            $qCh ? $T['qte'] . $T['dp'] . sprintf($T['deA'], dmQ($l['q']), dmQ($l['qa'])) : '',
            $pCh ? $T['prix'] . $T['dp'] . sprintf($T['deA'], dmEur($l['pu']), dmEur($l['puApres'])) : '',
            $rCh ? $T['remise'] . $T['dp'] . sprintf($T['deA'], dmEur($remO), dmEur($remA)) : '']);
        $nom = ['t' => $l['nom'], 's' => implode(' · ', $s)];
        $q = null; $pu = null;
        if ($qCh && !$pCh && !$rCh) { $q = $l['dq']; $pu = $l['pu']; }                        // la quantité retirée, à son prix
        elseif ($pCh && !$qCh && !$rCh) { $q = $l['q']; $pu = round($l['pu'] - $l['puApres'], 2); }   // la baisse du prix, sur la quantité
        if ($q === null || $pu <= 0) { $R[] = [$nom, '—', '—', '—', '—', $pct($l['tva']), dmEur($l['dt'])]; continue; }
        $rem = round($pu * $q - $l['dt'], 2);
        $pc = $pu * $q > 0 ? round($rem / ($pu * $q) * 100, 1) : null;
        $R[] = [$nom, dmQ($q), dmEur($pu / (1 + $l['tva'] / 100)), dmEur($pu),
            $rem > 0.004 ? ['t' => dmEur($rem), 's' => $pc !== null ? dmPct($pc, abs($pc - round($pc)) < 1e-9 ? 0 : 1) : ''] : '—', $pct($l['tva']), dmEur($l['dt'])];
    }
    return dmTable([[$T['designation'], '', null], [$T['qte'], 'num', 14], [$T['puHt'], 'num', 20], [$T['pu'], 'num', 20], [$T['remise'], 'num', 20], [$T['tva'], 'num', 13], [$T['total'], 'num', 24]], $R, $T['aucun']);
}

/**
 * Les lignes de totaux : HT ($ht : celui de TF Buddy, sinon la somme des bases), la TVA de chaque taux avec sa base HT
 * (« TVA 6 % sur 96,70 € » : la mention légale, absente jusqu'au 04/12/2026, part 2, « Différent » 2), puis la ligne due.
 */
function facDocTotaux(array $parTaux, float $ttc, string $libDu, string $lang, ?float $ht = null): array
{
    $T = dmT($lang);
    $ht = $ht ?? array_sum(array_column($parTaux, 0));
    $X = [[$T['totalHt'], dmEur($ht)]];
    foreach ($parTaux as $taux => [$base, $tva]) {
        $X[] = [$T['tva'] . ' ' . dmPct((float) $taux, abs((float) $taux - round((float) $taux)) < 1e-9 ? 0 : 1) . ' ' . $T['sur'] . ' ' . dmEur($base), dmEur($tva)];
    }
    $X[] = [$libDu, dmEur($ttc), true];
    return $X;
}

/**
 * Une facture (A4, version A) : [html, pied] ; null si une mention obligatoire manque ou si les lignes ne retombent pas
 * sur la valeur de la facture (à 2 cents près) — l'original TF Buddy est alors servi. $m : la fiche du magasin (si la
 * facture n'a pas d'émetteur figé) ; $tickets : ses tickets (`/invoices/{id}/transactions`), s'ils se lisent.
 */
function facDocFacture(array $o, array $m, string $lang, array $tickets = []): ?array
{
    $T = dmT($lang);
    $m = facDocEmetteur($o, $m);
    // Une ligne ajoutée par une note de crédit n'est pas de la facture émise (décision 11).
    $L = array_values(array_filter(facDocLignesEmises($o), static fn ($l) => $l['q'] > 0 || abs($l['total']) > 0.004));
    $valeur = round((float) ($o['invoice_value'] ?? $o['total_gross'] ?? 0), 2);
    if (!facDocComplet($m, $o) || $L === [] || abs(array_sum(array_column($L, 'total')) - $valeur) > 0.02) { return null; }
    $num = pclTexte($o['invoice_number'] ?? $o['document_number'] ?? '');
    $date = dmDate($o['invoiced_date'] ?? null); $ech = dmDate($o['due_date'] ?? null);
    // Payée : `/invoices/{id}` n'a pas `was_paid` ; une facture payée à la caisse n'a ni date de paiement ni échéance (facPayee).
    $payee = facPayee($o);
    $payeeLe = dmDate($o['date_of_payment'] ?? null);
    $ref = pclTexte($o['reference_comment'] ?? '');
    // HT et TVA : ceux de TF Buddy (04/12/2026) ; recalculés depuis le TTC seulement s'il ne les donne pas.
    $tfb = facDocTvaTfb($o, $L);
    $parTaux = $tfb ?? facDocTvaParTaux($L);
    $ht = $tfb !== null && is_numeric($o['total_net'] ?? null) ? round((float) $o['total_net'], 2) : null;
    // Les tickets de la facture, en tête comme l'original : numéro, date et heure de la vente.
    $tk = implode(', ', array_map(static fn ($x) => $x[0] . ($x[1] !== '' ? ' (' . $x[1] . ')' : ''), facDocTickets($o, $tickets)));
    $corps = dmParties(dmEmetteur($m, $lang), facDocClient($o, $lang))
        . dmRefs([[$T['facture'], $num], [$T['date'], $date], [$T['echeance'], $ech], [$T['reference'], $ref], [$T['po'], pclTexte($o['po_hash'] ?? '')]])
        . ($tk !== '' ? dmNote($T['tickets'] . $T['dp'] . $tk . '.') : '')   // D3 : la ponctuation de la langue
        . facDocTable($L, $lang)
        . dmTotaux(facDocTotaux($parTaux, $valeur, $payee ? $T['totalTtc'] : $T['aPayer'], $lang, $ht));
    // La communication : celle que TF Buddy donne, sinon rien (le numéro de facture s'y imprimait, « Communication » ;
    // l'original n'en a pas, ni `/invoices/{id}` de champ pour elle : part 2, « Différent » 4).
    $comm = pclTexte($o['payment_reference'] ?? $o['structured_communication'] ?? '');
    // Payée sans date (à la caisse) : « Échéance : Payée », comme l'original de TF Buddy, et le type de paiement des tickets.
    $corps .= $payee
        ? dmEncadre($T['paiement'], [$payeeLe !== '' ? [$T['payee'], $payeeLe] : [$T['echeance'], FAC_PAYEE[$lang] ?? FAC_PAYEE['fr']], [$T['typePaiement'], facDocPaiement($tickets, $lang)]])
        : dmEncadre($T['paiement'], [[$T['iban'], $m['iban'] ?? ''], [$T['bic'], $m['bic'] ?? ''], [$T['communication'], $comm], [$T['echeance'], $ech]]);
    $C = array_filter((array) ($o['corrections'] ?? []), 'is_array');
    if ($C !== []) {
        $n = array_map(static fn ($c) => pclTexte($c['correction_number'] ?? $c['invoice_number'] ?? $c['document_number'] ?? ''), $C);
        $corps .= dmNote($T['note'] . $T['dp'] . implode(', ', array_filter($n)) . '.');
    }
    // La page « Détail des tickets » (09/12/2026), si les lignes de chaque ticket se lisent et retombent sur la facture.
    $corps .= facDocDetailTickets($o, $tickets, $lang, $valeur);
    $pied = dmPied($m, $T['facture'] . ' ' . $num, $lang);
    return ['html' => dmDoc(['lang' => $lang, 'type' => $T['facture'], 'refs' => $num, 'corps' => $corps, 'pied' => $pied, 'titre' => $T['facture'] . ' ' . $num]), 'pied' => $pied];
}

/**
 * Une note de crédit (A4, version A) : ses lignes sont les quantités retirées de la facture. Composée seulement quand la
 * facture n'en porte qu'une (les lignes d'après corrections ne disent pas quelle note a retiré quoi) et que les lignes
 * retirées retombent sur son montant (à 2 cents près) ; sinon null, l'original TF Buddy est servi.
 */
function facDocAvoir(array $o, int $idc, array $m, string $lang): ?array
{
    $T = dmT($lang);
    $C = array_values(array_filter((array) ($o['corrections'] ?? []), 'is_array'));
    if (count($C) !== 1 || (int) ($C[0]['id'] ?? 0) !== $idc) { return null; }
    $c = $C[0];
    // L'émetteur figé sur la note (`consignor_*`), sinon sur la facture, sinon la fiche du magasin.
    $m = facDocEmetteur(pclTexte($c['consignor_name'] ?? '') !== '' ? $c : $o, $m);
    if (!facDocComplet($m, $o)) { return null; }
    // Ce que la note retire (04/12/2026) : son `total_gross` est le total de la facture après elle (facAvoirCredite).
    $montant = facAvoirCredite($c, round((float) ($o['invoice_value'] ?? $o['total_gross'] ?? 0), 2));
    // Décision 11 (05/12/2026, variante A) : une ligne par écart de total (quantité, prix ou remise). Une ligne que la
    // note fait monter (ajoutée, quantité ou total plus haut) : pas de signe négatif isolé dans un composé (§13.4),
    // l'original est servi.
    $L = [];
    foreach (facDocLignesEmises($o) as $l) {
        $dq = round($l['q'] - $l['qa'], 3); $dt = round($l['total'] - $l['totalApres'], 2);
        if (abs($dq) < 0.0005 && abs($dt) < 0.005) { continue; }
        if ($dt < 0.005) { return null; }
        $L[] = $l + ['dq' => $dq, 'dt' => $dt];
    }
    // Le garde-fou, inchangé : les écarts des lignes (la facture avant et après) retombent sur le montant de la note (la
    // somme de ses propres lignes dans TF Buddy), à 2 cents près ; sinon l'original.
    if ($L === [] || $montant <= 0 || abs(array_sum(array_column($L, 'dt')) - $montant) > 0.02) { return null; }
    $num = pclTexte($c['correction_number'] ?? $c['invoice_number'] ?? $c['document_number'] ?? '');
    if ($num === '') { return null; }
    $numF = pclTexte($o['invoice_number'] ?? '');
    $motif = pclTexte($c['reason'] ?? $c['correction_reason'] ?? $c['comment'] ?? '');
    // HT et TVA : ceux des lignes de la note dans TF Buddy, s'ils retombent sur son montant ; sinon recalculés depuis le TTC.
    $tfb = facDocTvaAvoir($c);
    if ($tfb !== null && abs(array_sum(array_map(static fn ($x) => $x[0] + $x[1], $tfb)) - $montant) > 0.02) { $tfb = null; }
    $parTaux = $tfb ?? facDocTvaParTaux($L, 'dt');
    $corps = dmParties(dmEmetteur($m, $lang), facDocClient($o, $lang))
        . dmRefs([[$T['note'], $num], [$T['date'], dmDate($c['invoiced_date'] ?? null)], [$T['facture'], $numF], [$T['dateFacture'], dmDate($o['invoiced_date'] ?? null)]])   // D3 : « Invoice date »
        . facDocTableAvoir($L, $lang)
        . dmTotaux(facDocTotaux($parTaux, $montant, $T['total'] . ' ' . $T['aDeduire'], $lang));
    // B9 (05/12/2026, audit complet, part 4) : le motif sous « Motif » ; « Référence » est le champ de l'acheteur sur la facture.
    if ($motif !== '') { $corps .= dmEncadre($T['note'], [[$T['motif'], $motif]]); }
    $corps .= dmNote($T['note'] . ' ' . $T['surFacture'] . ' ' . $numF . $T['dp'] . $T['aDeduire'] . ', ' . dmEur($montant) . '.');
    $pied = dmPied($m, $T['note'] . ' ' . $num, $lang);
    return ['html' => dmDoc(['lang' => $lang, 'type' => $T['note'], 'refs' => $num . ' · ' . $T['surFacture'] . ' ' . $numF, 'corps' => $corps, 'pied' => $pied,
        'titre' => $T['note'] . ' ' . $num]), 'pied' => $pied];
}

/**
 * Le récapitulatif d'un mois (A4 paysage) : chaque facture, son montant TTC, son état ; les notes de crédit dessous. Ni HT
 * ni TVA (04/12/2026, audit fonctionnel) : la liste du mois de TF Buddy ne les porte pas (les colonnes restaient à « — »
 * et leur total à 0,00 €), et son récapitulatif non plus.
 */
function facDocRecap(array $F, array $m, string $mois): array
{
    usort($F, static fn ($a, $b) => [$a['date'], $a['numero']] <=> [$b['date'], $b['numero']]);
    $R = []; $ttc = 0.0; $apres = 0.0; $NC = [];
    foreach ($F as $f) {
        $etat = $f['payee'] ? ['t' => 'payée', 's' => $f['payeeLe'] ? dmDate($f['payeeLe']) : '', 'c' => 'ok']
            : (!empty($f['credite']) ? ['t' => $f['avant'] > 0.004 ? 'créditée' : 'à 0 €', 'c' => 'mut']
            : ($f['retard'] ? ['t' => 'en retard', 's' => $f['echeance'] ? 'échue le ' . dmDate($f['echeance']) : '', 'c' => 'ko']
            : ['t' => 'à payer', 's' => $f['echeance'] ? 'le ' . dmDate($f['echeance']) : '', 'c' => 'att']));
        $R[] = [$f['numero'], dmDate($f['date']), ['t' => $f['client']['nom'], 's' => $f['client']['tva'] ?? ''], $f['differee'] ? 'différé' : '',
            dmEur($f['avant']), abs($f['montant'] - $f['avant']) > 0.004 ? dmEur($f['montant']) : '', $etat];
        $ttc += $f['avant']; $apres += $f['montant'];
        foreach ($f['corrections'] as $c) { $NC[] = [$c['numero'], $c['date'] ? dmDate($c['date']) : '', $f['numero'], $f['client']['nom'], dmEur(abs($c['montant']))]; }
    }
    $ttc = round($ttc, 2); $apres = round($apres, 2);
    if ($R !== []) { $R[] = ['total' => [count($F) . ' facture' . (count($F) > 1 ? 's' : ''), '', '', '', dmEur($ttc), abs($apres - $ttc) > 0.004 ? dmEur($apres) : '', '']]; }
    $r = facResume($F);
    $libMois = dmMois($mois);
    $corps = dmTuiles([['Factures', (string) $r['n']], ['Total TTC', dmEur($ttc), null, abs($apres - $ttc) > 0.004 ? dmEur($apres) . ' après NC' : ''], ['Payées', (string) $r['payees'], 'ok'],
            ['À payer', dmEur($r['montantAPayer']), null, $r['aPayer'] . ' facture' . ($r['aPayer'] > 1 ? 's' : '')],
            ['En retard', $r['enRetard'] > 0 ? dmEur($r['montantEnRetard']) : '0', $r['enRetard'] > 0 ? 'ko' : null]])
        . dmTable([['N°', '', 30], ['Date', '', 22], ['Client', '', null], ['', '', 16], ['TTC', 'num', 26], ['Après NC', 'num', 26], ['État', '', 32]],
            $R, 'Aucune facture en ' . $libMois . '.');
    if ($NC !== []) {
        $corps .= dmTitre('Notes de crédit') . dmTable([['N°', '', 34], ['Date', '', 22], ['Facture', '', 34], ['Client', '', null], ['Montant', 'num', 28]], $NC);
    }
    $corps .= dmNote('Montants de TF Buddy, TVA comprise. « Après NC » : le montant de la facture après ses notes de crédit. État au ' . date('d/m/Y') . '.');
    $pied = dmPied($m, 'Factures de ' . $libMois, 'fr');
    return ['html' => dmDoc(['lang' => 'fr', 'type' => 'Factures du mois', 'refs' => ucfirst($libMois) . ' · ' . ($m['nom'] ?? ''), 'corps' => $corps, 'pied' => $pied,
        'titre' => 'Factures ' . $mois, 'paysage' => true]), 'pied' => $pied];
}

/* ── Les écritures ──────────────────────────────────────────────────────────────────────────────────────────────── */

/** Une écriture des Factures : le compte TF Buddy du magasin seul (tfaEcrireMagasin, 04/12/2026), jamais le cockpit. */
function facEcrire(string $methode, string $chemin, array $corps, int $timeout = 60): array { return tfaEcrireMagasin($methode, $chemin, $corps, $timeout); }

/**
 * Le refus d'une écriture des Factures, dit au magasin : sans compte du magasin, « connectez-le » ; sans réponse, l'issue
 * incertaine (202 : relire, ne pas renvoyer en aveugle) ; la session expirée ou d'un autre magasin ; un droit refusé ; sinon
 * les refus nommés de TF Buddy (tfaEchec).
 */
function facEchec(array $r, string $quoi, string $pour): array
{
    if (!empty($r['sansMagasin'])) { return achSansMagasin($pour); }
    if (!empty($r['incertain'])) {
        http_response_code(202);
        return ['ok' => false, 'incertain' => true, 'relire' => true,
            'texte' => 'Issue incertaine : TF Buddy n’a pas répondu à temps pour ' . $quoi . ', qui a pu se faire. Relisez dans un instant avant de recommencer.'];
    }
    $nom = tfaNomErreur($r);
    if ((int) ($r['code'] ?? 0) === 409 && str_contains($nom, 'PANEL_CONTEXT')) {
        return tfaRefusMagasin('La session TF Buddy connectée a changé de magasin : reconnectez le compte de ce magasin, puis recommencez.') + ['magasinExpire' => true];
    }
    if (!empty($r['refus'])) {
        $t = !empty($r['magasinExpire']) ? 'La session TF Buddy du magasin a expiré : reconnectez-vous, puis recommencez.'
            : 'TF Buddy refuse ' . $quoi . ' au compte connecté (' . pclMotif($r) . ').';
        return tfaRefusMagasin($t) + ['magasinExpire' => !empty($r['magasinExpire'])];
    }
    return tfaEchec($r, $quoi, FAC_ERREURS);
}

/** Le compte du magasin, le bon, et son employé (TF Buddy signe à son nom) : null si tout y est, le refus sinon. */
function facBonCompte(int $shop, string $pour): ?array
{
    if (!tfaAvecMagasin() || achEmploye() === null) { return achSansMagasin($pour); }
    // btqBonMagasin (boutique_tfb.php, chargé par le routeur après ce fichier) : sans le contrôle, rien ne part.
    if (!function_exists('btqBonMagasin')) { http_response_code(503); return ['ok' => false, 'error' => 'Le contrôle du compte du magasin n’est pas chargé.']; }
    return btqBonMagasin($shop, $pour);
}

/** Une facture du magasin à écrire : [facture lue (facFacture), objet brut] ou le refus. */
function facPourEcrire(int $shop, int $id, string $requete = ''): array
{
    [$o, $r] = facFactureBrute($shop, $id, $requete);
    if ($o === null) { return [null, !empty($r['autre']) ? caiPasAMoi('Cette facture n’est pas celle du magasin.') : achEchec($r, 'la lecture de la facture')]; }
    return [facFacture($o), $o];
}

/**
 * Peppol : ce qui empêche l'envoi, lu avant (04/12/2026) — l'entreprise et l'inscription du magasin. L'envoi comme le
 * renvoi. Bloquent un identifiant mal écrit, l'adresse vide ou incomplète, et sans identifiant, pas de numéro de TVA ;
 * l'identifiant absent ne bloque plus (audit fonctionnel du 04/12/2026 : TF Buddy envoie sans lui). Null si rien ; sinon le
 * refus (422), avec ce qui manque et l'entreprise à compléter.
 */
function facPeppolAvant(int $shop, array $f): ?array
{
    $cl = $f['client']['id'];
    $e = $cl > 0 ? facEntreprise($shop, $cl) : null;
    if ($cl > 0 && $e === null) {
        http_response_code(502);
        return ['error' => 'TF Buddy ne rend pas la fiche de ' . $f['client']['nom'] . ' : son adresse et son numéro de TVA ne se contrôlent pas, rien n’est envoyé. Relisez dans un instant.'];
    }
    if ($e !== null) {
        $p = facClientPeppol($e);
        $nom = $p['nom'] !== '' ? $p['nom'] : $f['client']['nom'];
        if ($p['manques'] !== []) {
            http_response_code(422);
            return ['error' => 'Peppol : ' . $nom . ' — ' . $p['texte'] . ' : complétez la fiche de l’entreprise, puis envoyez.', 'manques' => $p['manques'],
                'fiche' => ['id' => $cl, 'nom' => $nom]];
        }
    }
    $m = facMagasinPeppol($shop);
    if ($m['lu'] && !$m['actif']) {
        http_response_code(422);
        return ['error' => 'Le magasin n’est pas inscrit sur Peppol : rien ne peut partir. Inscrivez-le dans Factures › Peppol (« Inscrire le magasin »).', 'magasinPeppol' => false];
    }
    return null;
}

/** POST /dashboard/factures/{action}. */
function wr_factures(string $action): array
{
    $b = body();
    $shop = achShop($b);
    if ($shop <= 0) { return achMauvaisShop(); }
    $mal = static function (string $m): array { http_response_code(400); return ['error' => $m]; };
    $quoi = ['etablir' => 'établir une facture', 'payee' => 'marquer une facture payée', 'email' => 'envoyer une facture par e-mail', 'peppol' => 'envoyer par Peppol',
        'avoir' => 'établir une note de crédit', 'relance' => 'relancer un client', 'destinataire' => 'corriger le destinataire d’une facture',
        'reference' => 'changer la référence d’une facture', 'ticket' => 'modifier un ticket', 'ticket-remise' => 'changer la remise d’un ticket',
        'peppol-inscrire' => 'inscrire le magasin sur Peppol'][$action] ?? null;
    if ($quoi === null) { http_response_code(404); return ['error' => 'action inconnue']; }
    // Le compte TF Buddy connecté doit être celui de ce magasin, avec son employé : TF Buddy ne compare pas toujours le
    // magasin au jeton, et un Peppol, un e-mail, une relance partiraient au nom d'un autre (audit des envois du 03/12/2026).
    if (($x = facBonCompte($shop, $quoi)) !== null) { return $x; }
    $emp = achEmploye();
    @set_time_limit(90);
    $id = (int) ($b['id'] ?? 0);
    $auj = date('Y-m-d');
    switch ($action) {
        case 'etablir': {
            $type = ($b['type'] ?? '') === 'differe' ? 'differe' : 'facture';
            $cl = (int) ($b['client'] ?? 0);
            $choix = array_values(array_unique(array_filter(array_map('intval', is_array($b['tickets'] ?? null) ? $b['tickets'] : []), static fn ($x) => $x > 0)));
            $date = achDate($b['date'] ?? '');
            if ($cl <= 0) { return $mal('choisissez un client'); }
            if ($choix === []) { return $mal('cochez au moins un ticket'); }
            if ($date === null || $date > $auj) { return $mal('une date de facture, aujourd’hui ou avant'); }
            [$C, $r] = facClientsEnAttente($shop, $type);
            if ($C === null) { return achEchec($r, 'la lecture des clients à facturer'); }
            $client = null;
            foreach ($C as $c) { if ($c['id'] === $cl) { $client = $c; } }
            if ($client === null) { http_response_code(409); return ['error' => 'Ce client n’a plus de ticket à facturer.', 'relire' => true]; }
            [$T, $r] = facTicketsEnAttente($shop, $cl, $type);
            if ($T === null) { return achEchec($r, 'la lecture des tickets du client'); }
            $parId = array_column($T, null, 'id');
            $pris = [];
            foreach ($choix as $t) {
                if (!isset($parId[$t])) { http_response_code(409); return ['error' => 'Un des tickets n’est plus à facturer (déjà facturé ?).', 'relire' => true]; }
                $pris[] = $parId[$t];
            }
            if (count($pris) > 1 && array_filter($pris, static fn ($t) => $t['webshop'])) { return $mal('une demande de facture du webshop se facture seule'); }
            $hors = facHorsMois($pris, $date);
            if ($hors !== [] && empty($b['confirmeMois'])) {
                http_response_code(409);
                return ['error' => count($hors) . ' ' . (count($hors) > 1 ? 'tickets ne sont pas' : 'ticket n’est pas') . ' du mois de la facture : confirmez pour les y mettre.', 'mois' => true, 'hors' => array_column($hors, 'id')];
            }
            if ($type === 'differe') {
                $delai = (int) ($b['delai'] ?? ($client['delai'] ?? FAC_DELAI));
                // Jusqu'à 120 jours, ou jusqu'au délai du client s'il est plus long (ses conditions dans TF Buddy).
                $max = max(FAC_DELAI_MAX, (int) ($client['delai'] ?? 0));
                if ($delai < 1 || $delai > $max) { return $mal('un délai de paiement de 1 à ' . $max . ' jours'); }
                [$po, $err] = facPo($pris);
                if ($err !== null) { return $mal($err); }
                $corps = ['id_client' => $cl, 'id_shop' => $shop, 'transactions' => $choix, 'invoiced_date' => $date, 'term_payment' => $delai,
                    'include_personal_discount' => !empty($b['remisePerso']) ? 1 : 0];
                if ($po !== null) { $corps['po_hash'] = $po; }
                $chemin = '/shops/' . $shop . '/clients/' . $cl . '/transactions/generate-deferral';
            } else {
                $corps = ['id_client' => $cl, 'id_shop' => $shop, 'transactions' => $choix, 'invoiced_date' => $date];
                $chemin = '/shops/' . $shop . '/clients/' . $cl . '/transactions/generate-invoice';
            }
            [$ok, $r] = facEcrire('POST', $chemin, $corps, 60);
            if (!$ok) { return facEchec($r, 'cette facture', $quoi); }
            $c = is_array($r['corps'] ?? null) ? $r['corps'] : [];
            $nouv = (int) ($c['inserted_id'] ?? $c['data']['inserted_id'] ?? $c['data']['id'] ?? $c['id'] ?? 0);
            $numero = null;
            if ($nouv > 0) { [$o] = facFactureBrute($shop, $nouv); $numero = $o !== null ? facFacture($o)['numero'] : null; }
            tfaJournal('factures', $shop, ($type === 'differe' ? 'paiement différé' : 'facture') . ' ' . ($numero ?? $nouv) . ' pour ' . $client['nom'] . ' (' . count($choix) . ' ticket(s), ' . $date . ')');
            return ['ok' => true, 'facture' => ['id' => $nouv, 'numero' => $numero], 'client' => $client['nom'], 'montant' => round(array_sum(array_column($pris, 'total')), 2)];
        }
        case 'payee': {
            if ($id <= 0) { return $mal('facture manquante'); }
            $date = achDate($b['date'] ?? '') ?? null;
            if ($date === null || $date > $auj) { return $mal('une date de paiement, aujourd’hui ou avant'); }
            [$f, $x] = facPourEcrire($shop, $id);
            if ($f === null) { return $x; }
            if ($f['payee']) { http_response_code(409); return ['error' => 'Cette facture est déjà payée.', 'relire' => true]; }
            if ($f['date'] !== null && $date < $f['date']) { return $mal('le paiement ne peut pas précéder la facture (' . $f['date'] . ')'); }
            [$ok, $r] = facEcrire('PATCH', '/invoices/' . $id, ['id' => $id, 'date_of_payment' => $date], 30);
            if (!$ok) { return facEchec($r, 'ce paiement', $quoi); }
            tfaJournal('factures', $shop, 'facture ' . $f['numero'] . ' payée le ' . $date);
            return ['ok' => true, 'id' => $id, 'numero' => $f['numero'], 'date' => $date];
        }
        case 'email': {
            if ($id <= 0) { return $mal('facture manquante'); }
            [$f, $x] = facPourEcrire($shop, $id);
            if ($f === null) { return $x; }
            [$ok, $r] = facEcrire('POST', '/invoices/' . $id . '/email', ['id_shop' => $shop, 'id_employee' => $emp], 60);
            if (!$ok) { return facEchec($r, 'l’e-mail de cette facture', $quoi); }
            tfaJournal('factures', $shop, 'facture ' . $f['numero'] . ' envoyée par e-mail');
            return ['ok' => true, 'id' => $id, 'numero' => $f['numero'], 'le' => $auj];
        }
        case 'peppol': {
            if ($id <= 0) { return $mal('facture manquante'); }
            $cor = (int) ($b['correction'] ?? 0);
            [$f, $x] = facPourEcrire($shop, $id, '?with_corrections=1');
            if ($f === null) { return $x; }
            if (!$f['b2b']) { return $mal('Peppol ne sert qu’aux entreprises (un client avec un numéro de TVA)'); }
            $doc = $f;
            if ($cor > 0) {
                $doc = array_values(array_filter($f['corrections'], static fn ($c) => $c['id'] === $cor))[0] ?? null;
                if ($doc === null) { return caiPasAMoi('Cette note de crédit n’est pas de cette facture.'); }
            }
            $nomDoc = ($cor > 0 ? 'Cette note de crédit' : 'Cette facture');
            // Renvoyer un document déjà remis (04/12/2026, Sam : « je dois pouvoir renvoyer à Peppol » ; maquette
            // `docs/maquettes/peppol-renvoyer`) : seulement confirmé (`confirme: true`), l'entreprise le recevra deux fois.
            $renvoi = $doc['peppol'] === 'envoyee';
            if ($renvoi && ($b['confirme'] ?? null) !== true) { http_response_code(409); return ['error' => $nomDoc . ' est déjà envoyée par Peppol : la renvoyer demande une confirmation.', 'confirmer' => true, 'relire' => true]; }
            if ($doc['peppol'] === 'encours') { http_response_code(409); return ['error' => $nomDoc . ' est en cours d’envoi par Peppol : relisez dans un instant.', 'relire' => true]; }
            if (($x = facPeppolAvant($shop, $f)) !== null) { return $x; }
            @set_time_limit(FAC_DELAI_PEPPOL + 30);
            $num = $doc['numero'];
            [$ok, $r] = facEcrire('POST', ($cor > 0 ? '/corrections/' . $cor : '/invoices/' . $id) . '/send/peppol', [], FAC_DELAI_PEPPOL);
            if (!$ok) {
                $rai = $r['code'] >= 400 && $r['code'] < 500 && empty($r['refus']) ? facPeppolRaison($r['corps'] ?? null) : null;
                if ($rai !== null && $rai['code'] !== 'autre') { http_response_code(422); return ['error' => $rai['texte'], 'fiche' => $rai['fiche'] ? ['id' => $f['client']['id'], 'nom' => $f['client']['nom']] : null, 'relire' => true]; }
                return facEchec($r, 'l’envoi par Peppol', $quoi);
            }
            // TF Buddy répond parfois 200 avec un refus dans le corps ; puis la facture est relue : son état fait foi.
            $rai = facPeppolReponseEchec($r['corps'] ?? null);
            if ($renvoi && $rai !== null) {
                // Le document reste remis (le premier envoi) : le refus du renvoi est dit, l'état ne change pas.
                tfaJournal('factures', $shop, ($cor > 0 ? 'note de crédit ' : 'facture ') . $doc['numero'] . ' : renvoi Peppol refusé');
                http_response_code(422); return ['error' => 'Peppol refuse le renvoi : ' . $rai['texte'], 'relire' => true];
            }
            [$o2] = facFactureBrute($shop, $id, '?with_corrections=1');
            $f2 = $o2 !== null ? facFacture($o2) : null;
            $d2 = $f2 === null ? null : ($cor > 0 ? (array_values(array_filter($f2['corrections'], static fn ($c) => $c['id'] === $cor))[0] ?? null) : $f2);
            $etat = $d2['peppol'] ?? ($rai !== null ? 'erreur' : 'encours');
            if ($etat === 'non') { $etat = $rai !== null ? 'erreur' : 'encours'; }   // pas encore relu comme envoyé : en cours, sans second envoi
            $texte = $etat === 'erreur' ? ($d2['peppolErreur'] ?? ($rai['texte'] ?? 'Peppol refuse le document.')) : null;
            tfaJournal('factures', $shop, ($cor > 0 ? 'note de crédit ' : 'facture ') . $num . ($renvoi ? ' renvoyée' : ' envoyée') . ' par Peppol (' . $etat . ')');
            return ['ok' => true, 'id' => $id, 'correction' => $cor ?: null, 'numero' => $num, 'etat' => $etat, 'raison' => $texte, 'renvoi' => $renvoi,
                'fiche' => $etat === 'erreur' && (!empty($d2['peppolFiche']) || !empty($rai['fiche'])) ? ['id' => $f['client']['id'], 'nom' => $f['client']['nom']] : null];
        }
        case 'peppol-inscrire': {
            // Comme le panel (Infos du magasin, « Générer les identifiants Peppol ») : seulement s'il n'y en a aucun d'actif.
            $m = facMagasinPeppol($shop);
            if (!$m['lu']) { http_response_code(502); return ['error' => 'TF Buddy ne rend pas l’inscription Peppol du magasin : rien n’est envoyé. Relisez dans un instant.']; }
            if ($m['actif']) { http_response_code(409); return ['error' => 'Le magasin est déjà inscrit sur Peppol.', 'relire' => true]; }
            [$ok, $r] = facEcrire('POST', '/shops/' . $shop . '/peppol-participants', [], 60);
            if (!$ok) { return facEchec($r, 'l’inscription du magasin sur Peppol', $quoi); }
            $m = facMagasinPeppol($shop);
            tfaJournal('factures', $shop, 'magasin inscrit sur Peppol' . ($m['participants'] ? ' (' . implode(', ', array_column($m['participants'], 'identifiant')) . ')' : ''));
            return ['ok' => true, 'magasinPeppol' => $m];
        }
        case 'avoir': {
            if ($id <= 0) { return $mal('facture manquante'); }
            $motif = achTxt($b['motif'] ?? '', 500);
            if (mb_strlen($motif) < 3) { return $mal('le motif est obligatoire'); }
            [$f, $x] = facPourEcrire($shop, $id);
            if ($f === null) { return $x; }
            [$d, $r] = achLire('/invoices/' . $id . '?target=credit_note', 25);
            $base = achObjet($d);
            if ($base === null) { return achEchec($r, 'la lecture des lignes de la facture'); }
            $ajouts = is_array($b['ajouts'] ?? null) ? array_values($b['ajouts']) : [];
            $produits = [];
            if ($ajouts !== []) {
                [$dp, $rp] = achLire('/shops/' . $shop . '/products/available', 40);
                if ($dp === null) { return achEchec($rp, 'la lecture des produits en vente'); }
                $produits = facProduits($dp);
            }
            [$lignes, $err, $montant] = facAvoirLignes(facLignesAvoir($base), is_array($b['lignes'] ?? null) ? $b['lignes'] : [], $ajouts, $produits);
            if ($err !== null) { return $mal($err); }
            [$ok, $r] = facEcrire('POST', '/invoices/' . $id . '/corrections', ['id_invoice' => $id, 'correction_reason' => $motif, 'desired_lines' => $lignes], 60);
            if (!$ok) { return facEchec($r, 'cette note de crédit', $quoi); }
            tfaJournal('factures', $shop, 'note de crédit sur la facture ' . $f['numero'] . ' (− ' . number_format($montant, 2, ',', ' ') . ' €) : ' . $motif);
            // La note établie (`inserted_id`, comme Établir) : son PDF s'ouvre ensuite (« Différent » 8) ; sans id, celui de la facture.
            $c = is_array($r['corps'] ?? null) ? $r['corps'] : [];
            $note = (int) ($c['inserted_id'] ?? $c['data']['inserted_id'] ?? 0);
            return ['ok' => true, 'id' => $id, 'numero' => $f['numero'], 'montant' => $montant, 'note' => $note > 0 && $note !== $id ? $note : null];
        }
        case 'relance': {
            $cl = (int) ($b['client'] ?? 0);
            $ton = ($b['ton'] ?? '') === 'ferme' ? 'hard' : 'soft';
            $choix = array_values(array_unique(array_filter(array_map('intval', is_array($b['factures'] ?? null) ? $b['factures'] : []), static fn ($x) => $x > 0)));
            if ($cl <= 0) { return $mal('client manquant'); }
            if ($choix === []) { return $mal('cochez au moins une facture'); }
            [$F, $r] = facImpayees($shop, $cl);
            if ($F === null) { return achEchec($r, 'la lecture des factures non payées'); }
            $ids = array_column($F, 'id');
            foreach ($choix as $x) { if (!in_array($x, $ids, true)) { http_response_code(409); return ['error' => 'Une des factures n’est plus à payer.', 'relire' => true]; } }
            [$ok, $r] = facEcrire('POST', '/client/' . $cl . '/invoices/reminders/' . $ton, ['id_client' => $cl, 'invoice_ids' => $choix, 'id_shop' => $shop, 'id_employee' => $emp], 60);
            if (!$ok) { return facEchec($r, 'cette relance', $quoi); }
            tfaJournal('factures', $shop, 'relance ' . ($ton === 'hard' ? 'ferme' : 'aimable') . ' du client ' . $cl . ' (' . count($choix) . ' facture(s))');
            return ['ok' => true, 'client' => $cl, 'n' => count($choix), 'ton' => $ton === 'hard' ? 'ferme' : 'aimable'];
        }
        case 'destinataire': {
            // Le destinataire d'une facture (nom, adresse, TVA), comme la fenêtre du panel (generated.twig) ; la TVA se
            // vérifie par VIES à l'écran (/dashboard/clients/tva). Une facture déjà remise par Peppol ne change plus.
            if ($id <= 0) { return $mal('facture manquante'); }
            $nom = achTxt($b['nom'] ?? '', 200); $a1 = achTxt($b['adresse1'] ?? '', 200); $a2 = achTxt($b['adresse2'] ?? '', 200);
            $tva = strtoupper((string) preg_replace('/[\s.\-]+/', '', achTxt($b['tva'] ?? '', 30)));
            if ($nom === '') { return $mal('le nom du destinataire est obligatoire'); }
            if ($tva !== '' && !preg_match('/^[A-Z]{2}[0-9A-Z]{2,14}$/', $tva)) { return $mal('un numéro de TVA (BE0123456789) est attendu'); }
            [$f, $x] = facPourEcrire($shop, $id);
            if ($f === null) { return $x; }
            if (in_array($f['peppol'], ['envoyee', 'encours'], true)) { http_response_code(409); return ['error' => 'Cette facture est remise par Peppol : son destinataire ne change plus. Établissez une note de crédit.', 'relire' => true]; }
            $corps = ['consignee_name' => $nom, 'consignee_address_1' => $a1, 'consignee_address_2' => $a2, 'consignee_tax_number' => $tva];
            [$ok, $r] = facEcrire('PATCH', '/invoices/' . $id, $corps, 30);
            if (!$ok) { return facEchec($r, 'ce destinataire', $quoi); }
            tfaJournal('factures', $shop, 'facture ' . $f['numero'] . ' : destinataire corrigé (' . $nom . ($tva !== '' ? ', ' . $tva : '') . ')');
            return ['ok' => true, 'id' => $id, 'numero' => $f['numero']];
        }
        case 'reference': {
            // La référence de la facture (`reference_comment`) : la référence de l'acheteur ou son bon de commande, que Peppol
            // exige (PEPPOL-EN16931-R003).
            if ($id <= 0) { return $mal('facture manquante'); }
            $ref = achTxt($b['reference'] ?? '', 200);
            [$f, $x] = facPourEcrire($shop, $id);
            if ($f === null) { return $x; }
            if (in_array($f['peppol'], ['envoyee', 'encours'], true)) { http_response_code(409); return ['error' => 'Cette facture est remise par Peppol : sa référence ne change plus.', 'relire' => true]; }
            [$ok, $r] = facEcrire('PATCH', '/invoices/' . $id, ['id' => $id, 'reference_comment' => $ref], 30);
            if (!$ok) { return facEchec($r, 'cette référence', $quoi); }
            tfaJournal('factures', $shop, 'facture ' . $f['numero'] . ' : référence « ' . $ref . ' »');
            return ['ok' => true, 'id' => $id, 'numero' => $f['numero'], 'reference' => $ref !== '' ? $ref : null];
        }
        case 'ticket': {
            // Le bon de commande (`order_ref`) ou la remarque (`remark`) d'un ticket : un ticket encore à facturer d'un client
            // du magasin (`client`, `type`), ou un ticket d'une facture du magasin (`facture` : la remarque seule).
            $t = (int) ($b['ticket'] ?? 0);
            $champ = ($b['champ'] ?? '') === 'bon' ? 'bon' : (($b['champ'] ?? '') === 'remarque' ? 'remarque' : null);
            $val = achTxt($b['valeur'] ?? '', $champ === 'bon' ? 60 : 500);
            if ($t <= 0 || $champ === null) { return $mal('ticket ou champ manquant'); }
            $fac = (int) ($b['facture'] ?? 0); $cl = (int) ($b['client'] ?? 0);
            if ($fac > 0) {
                if ($champ !== 'remarque') { return $mal('le bon de commande d’une facture émise se change par sa référence'); }
                [$f, $x] = facPourEcrire($shop, $fac);
                if ($f === null) { return $x; }
                [$d] = achLire('/invoices/' . $fac . '/transactions', 20);
                if (!in_array($t, array_map(static fn ($x) => (int) ($x['id'] ?? 0), achListe($d)), true)) { return caiPasAMoi('Ce ticket n’est pas de cette facture.'); }
            } elseif ($cl > 0) {
                $type = ($b['type'] ?? '') === 'differe' ? 'differe' : 'facture';
                [$T, $r] = facTicketsEnAttente($shop, $cl, $type);
                if ($T === null) { return achEchec($r, 'la lecture des tickets du client'); }
                if (!in_array($t, array_column($T, 'id'), true)) { http_response_code(409); return ['error' => 'Ce ticket n’est plus à facturer.', 'relire' => true]; }
            } else { return $mal('le ticket d’une facture ou d’un client'); }
            $corps = $champ === 'bon' ? ['order_ref' => $val] : ['id' => $t, 'remark' => $val];
            [$ok, $r] = facEcrire('PATCH', '/transactions/' . $t, $corps, 30);
            if (!$ok) { return facEchec($r, $champ === 'bon' ? 'ce bon de commande' : 'cette remarque', $quoi); }
            tfaJournal('factures', $shop, 'ticket ' . $t . ' : ' . ($champ === 'bon' ? 'bon de commande' : 'remarque') . ' « ' . $val . ' »');
            return ['ok' => true, 'ticket' => $t, 'champ' => $champ, 'valeur' => $val !== '' ? $val : null];
        }
        case 'ticket-remise': {
            // La remise par produit d'un ticket différé (`PATCH /transactions/{t}/products` `[{id_product, item_discount_value}]`,
            // deferral.view.php) : le ticket relu, encore à facturer, chaque remise de 0 au montant de sa ligne.
            $t = (int) ($b['ticket'] ?? 0); $cl = (int) ($b['client'] ?? 0);
            $R = is_array($b['remises'] ?? null) ? $b['remises'] : [];
            if ($t <= 0 || $cl <= 0 || $R === []) { return $mal('ticket, client ou remises manquants'); }
            [$T, $r] = facTicketsEnAttente($shop, $cl, 'differe');
            if ($T === null) { return achEchec($r, 'la lecture des tickets du client'); }
            $tk = array_values(array_filter($T, static fn ($x) => $x['id'] === $t))[0] ?? null;
            if ($tk === null) { http_response_code(409); return ['error' => 'Ce ticket n’est plus à facturer.', 'relire' => true]; }
            $P = array_column($tk['produits'], null, 'id');
            $corps = [];
            foreach ($R as $pid => $v) {
                $p = $P[(int) $pid] ?? null;
                if ($p === null) { return $mal('un produit n’est pas de ce ticket'); }
                $v = facNb($v, 2);
                if ($v === null || $v > round($p['pu'] * $p['q'], 2) + 1e-9) { return $mal($p['nom'] . ' : une remise de 0 à ' . number_format($p['pu'] * $p['q'], 2, ',', ' ') . ' €'); }
                if (abs($v - $p['remise']) > 0.004) { $corps[] = ['id_product' => $p['id'], 'item_discount_value' => $v]; }
            }
            if ($corps === []) { return $mal('rien ne change'); }
            [$ok, $r] = facEcrire('PATCH', '/transactions/' . $t . '/products', $corps, 30);
            if (!$ok) { return facEchec($r, 'cette remise', $quoi); }
            tfaJournal('factures', $shop, 'ticket ' . $t . ' : remise de ' . count($corps) . ' produit(s)');
            return ['ok' => true, 'ticket' => $t, 'n' => count($corps)];
        }
    }
    http_response_code(404);
    return ['error' => 'action inconnue'];
}

function facRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/factures/')) { return null; }
    if ($method === 'GET' && preg_match('#^/dashboard/factures/(a-facturer|tickets|emises|facture|avoir|impayees|compte|peppol|produits|impayes-clients|client|par-tva)$#', $path, $m)) {
        $shop = achShop();
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($m[1]) {
            'a-facturer' => ep_factures_a_facturer($shop), 'tickets' => ep_factures_tickets($shop), 'emises' => ep_factures_emises($shop),
            'facture' => ep_factures_facture($shop), 'avoir' => ep_factures_avoir($shop), 'impayees' => ep_factures_impayees($shop),
            'compte' => ep_factures_compte($shop), 'peppol' => ep_factures_peppol($shop), 'produits' => ep_factures_produits($shop),
            'impayes-clients' => ep_factures_impayes_clients($shop), 'client' => ep_factures_client($shop),
            'par-tva' => ep_factures_par_tva($shop),
        };
    }
    // Le ZIP des factures cochées (lot 4) : une lecture, le fichier sort tel quel ; un refus sort en JSON.
    if ($method === 'POST' && $path === '/dashboard/factures/zip') {
        $b = body();
        $shop = achShop($b);
        if ($shop <= 0) { return achMauvaisShop(); }
        @set_time_limit(150);
        $z = facZip($shop, $b);
        if (!empty($z['ok'])) { facZipSortie($z); }
        return $z;
    }
    if ($method === 'POST' && preg_match('#^/dashboard/factures/(etablir|payee|email|peppol|avoir|relance|destinataire|reference|ticket|ticket-remise|peppol-inscrire)$#', $path, $m)) {
        return wr_factures($m[1]);
    }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
