<?php
declare(strict_types=1);

require_once __DIR__ . '/tfb_appel.php';   // la famille d'appel à TF Buddy (03/12/2026)

/**
 * Dashboard magasin › Paramètres (la roue) › Réglages TF Buddy (03/12/2026, module 13 du transfert de TF Buddy, « fais
 * tout » ; panel/docs/maquettes/reglages-tfb/).
 *
 * Six écrans du panel TF Buddy, repris en onglets d'une page ouverte depuis la roue :
 *   - Appareils (`/shops/devices` du panel) : la caisse qui imprime les commandes en ligne (`/panel/shops/{s}/order-printer`) ;
 *   - Imprimante d'étiquettes (`/shops/product-label-printer`) : la caisse qui imprime les étiquettes des produits (ZPL,
 *     file d'attente de TF Buddy, rien ne s'imprime depuis le navigateur) et l'impression à la réception de la cuisine ;
 *   - Paramètres de vente (`/sales/settings`) : les jours des menus, les prix des produits composés L, XL, XXL ;
 *   - Modèles de messages (`/email-templates/*`) : facture, offre, commande de matières, relance aimable et ferme ;
 *     le magasin n'y change que la copie (CC), la copie cachée (CCi) et son complément ; l'objet, le corps et le texte
 *     du franchiseur se lisent ;
 *   - Mon profil (`/me`) : la personne connectée, ses postes et compétences, sa langue ; le PIN se change dans
 *     `tfb_magasin.php` (POST /dashboard/tfb/pin), car il renouvelle la session ;
 *   - Abonnement (`/billing`) : la licence TF Buddy du magasin, ses factures, le portail ou le paiement chez Stripe.
 *
 * Tout avec le compte TF Buddy du magasin, et le bon (`btqBonMagasin`) : plusieurs de ces routes ne comparent pas le
 * magasin au jeton, voire rien (les modèles se lisent sans connexion, `PATCH /email-templates/{id}` n'a pas de magasin ;
 * les factures de l'abonnement reviennent pour tout le compte, filtrées ici comme le fait le panel). Chaque réponse est
 * lue en liste blanche ; un appareil, un modèle, une personne s'écrivent après relecture, jamais sur un identifiant
 * venu du navigateur. Rien n'est gardé au cockpit.
 *
 *   GET  /dashboard/reglages/appareils                 {imprimante, appareils[{id, nom, type, caisse}]}
 *   POST /dashboard/reglages/appareils  {appareil}     la caisse des commandes en ligne
 *   GET  /dashboard/reglages/etiquettes                {appareil, reception, appareils}
 *   POST /dashboard/reglages/etiquettes {appareil|null, reception}
 *   GET  /dashboard/reglages/vente                     {menus{jours, lu}, composes{peut, stockPret, prix{L, XL, XXL}}}
 *   POST /dashboard/reglages/vente/menus {jours[]}
 *   POST /dashboard/reglages/vente/composes {prix{L, XL, XXL}}
 *   GET  /dashboard/reglages/modeles?type=&langue=     le modèle et ses variables
 *   POST /dashboard/reglages/modeles {type, langue, cc, cci, complementHtml}   (ou `complement` en texte, comme avant)
 *   GET  /dashboard/reglages/profil                    la personne connectée
 *   POST /dashboard/reglages/profil/langue {langue}
 *   GET  /dashboard/reglages/abonnement                {licence, factures}
 *   POST /dashboard/reglages/abonnement/stripe         l'adresse du portail ou du paiement (Stripe, https)
 *   POST /dashboard/reglages/abonnement/verifier {session}
 */

const RGL_MODELES = [
    'invoice' => ['nom' => 'Facture', 'vars' => ['client_contact_name', 'total_ttc', 'due_date', 'invoiced_date', 'iban', 'bic', 'swift', 'franchise_email', 'franchise_phone', 'franchise_name', 'invoice_number']],
    'offer' => ['nom' => 'Offre', 'vars' => ['client_contact_name', 'total_ttc', 'franchise_email', 'franchise_phone', 'franchise_name', 'offer_number']],
    'material_order' => ['nom' => 'Commande de matières', 'vars' => ['franchise_name', 'delivery_date']],
    'soft_payment_reminder' => ['nom' => 'Relance aimable', 'vars' => ['client_name', 'franchise_name', 'dates_and_invoice_numbers']],
    'hard_payment_reminder' => ['nom' => 'Relance ferme', 'vars' => ['client_name', 'franchise_name', 'dates_and_invoice_numbers']],
];
// Les quatre langues des modèles du panel TF Buddy (le polonais : 04/12/2026, lot 4, confort 15).
const RGL_LANGUES_MODELE = ['fr' => 'Français', 'nl' => 'Néerlandais', 'en' => 'Anglais', 'pl' => 'Polonais'];
const RGL_LANGUES = ['fr' => 'Français', 'nl' => 'Nederlands', 'en' => 'English', 'pl' => 'Polski', 'it' => 'Italiano'];
const RGL_LICENCES = ['active' => 'Active', 'trialing' => 'Période d’essai', 'past_due' => 'Paiement en retard', 'expired' => 'Expirée',
    'canceled' => 'Résiliée', 'blocked' => 'Bloquée'];
const RGL_FACTURES = ['paid' => 'Payée', 'open' => 'À payer', 'draft' => 'Brouillon', 'void' => 'Annulée', 'uncollectible' => 'Irrécouvrable'];
const RGL_STRIPE_CHECKOUT = ['checkout.stripe.com'];
const RGL_STRIPE_PORTAIL = ['billing.stripe.com'];
const RGL_STRIPE_FACTURES = ['invoice.stripe.com', 'pay.stripe.com'];
const RGL_COPIES_MAX = 5;
const RGL_COMPLEMENT_MAX = 4000;

/* ── Les formes ─────────────────────────────────────────────────────────────────────────────── */

/** Un appareil, en liste blanche : ni identifiant de connexion, ni clé, ni mot de passe, ni PIN d'administration. */
function rglAppareilDe($a): ?array
{
    if (!is_array($a) || !is_numeric($a['id'] ?? null) || (int) $a['id'] <= 0) { return null; }
    $type = strtolower(pclTexte($a['type'] ?? ''));
    return ['id' => (int) $a['id'], 'nom' => mb_substr(pclTexte($a['name'] ?? ''), 0, 80) ?: 'Appareil ' . (int) $a['id'],
        'type' => ['pos' => 'Caisse', 'kitchen_tablet' => 'Tablette de cuisine'][$type] ?? ($type !== '' ? mb_substr($type, 0, 30) : '—'), 'caisse' => $type === 'pos'];
}
function rglAppareils($L): array
{
    return array_values(array_filter(array_map('rglAppareilDe', is_array($L) ? $L : [])));
}
/** Un identifiant d'appareil choisi : un entier positif, ou null. */
function rglIdAppareil($v): ?int
{
    return (is_int($v) || (is_string($v) && ctype_digit($v))) && (int) $v > 0 ? (int) $v : null;
}

/** Les jours d'un planning de menus (1 lundi … 7 dimanche), triés, sans doublon ; null si illisible. */
function rglJours($L): ?array
{
    if (!is_array($L)) { return null; }
    $o = [];
    foreach ($L as $j) {
        if (!(is_int($j) || (is_string($j) && ctype_digit($j))) || (int) $j < 1 || (int) $j > 7) { return null; }
        $o[(int) $j] = true;
    }
    $o = array_keys($o); sort($o);
    return $o;
}

/** Un prix de produit composé : « 12,50 » ou « 12.50 » → « 12.50 » ; null s'il est illisible ou nul. */
function rglPrix($v): ?string
{
    $s = str_replace(',', '.', trim((string) (is_scalar($v) ? $v : '')));
    if (!preg_match('/^[0-9]{1,8}(\.[0-9]{1,2})?$/', $s) || (float) $s <= 0) { return null; }
    return number_format((float) $s, 2, '.', '');
}

/** Le HTML d'un modèle ramené à du texte (les paragraphes et retours gardés) : l'écran ne rend jamais le HTML de TF Buddy. */
function rglTexteDe($h): string
{
    $h = pclTexte($h);
    if ($h === '') { return ''; }
    // Ni script ni style : leur contenu n'est pas du texte à montrer.
    $h = preg_replace('#<\s*(script|style)\b[^>]*>.*?<\s*/\s*\1\s*>#is', '', $h) ?? $h;
    $h = preg_replace('#<\s*br\s*/?>#i', "\n", $h) ?? $h;
    $h = preg_replace('#</\s*(p|div|li|h[1-6])\s*>#i', "\n\n", $h) ?? $h;
    $t = html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = preg_replace("/[ \t]+\n/", "\n", $t) ?? $t;
    return trim(preg_replace("/\n{3,}/", "\n\n", $t) ?? $t);
}
/** Le complément saisi en texte → HTML simple pour TF Buddy (paragraphes, retours), tout échappé. */
function rglHtmlDe(string $t): string
{
    $t = trim(str_replace("\r", '', $t));
    if ($t === '') { return ''; }
    $P = preg_split("/\n{2,}/", $t) ?: [];
    return implode('', array_map(static fn ($p) => '<p>' . nl2br(htmlspecialchars(trim($p), ENT_QUOTES, 'UTF-8'), false) . '</p>', $P));
}
/**
 * Le complément du magasin en HTML sûr (04/12/2026, audit de reprise F, gênant 4 / E4) : le panel l'écrit avec un éditeur
 * riche (Summernote : gras, couleur, liste, lien), le dashboard le gardait en texte et le réécrivait en paragraphes — la
 * mise en forme se perdait au premier enregistrement. Il est maintenant relu et réécrit en HTML, par liste blanche,
 * nettoyé ici à chaque passage (lecture et écriture) : b, strong, i, em, u, br, p, ul, ol, li ; a avec un href https ou
 * mailto seulement ; span avec une couleur seulement (style « color: … », #rgb, rgb(), un nom). Aucun autre attribut
 * (ni on*, ni style libre, ni class) ; script, style, iframe, objet, image, formulaire et leur contenu ôtés ; les autres
 * balises dépliées (leur texte reste) ; div, titres et citations deviennent des paragraphes ; <font color> un span.
 */
const RGL_HTML_GARDE = ['b', 'strong', 'i', 'em', 'u', 'br', 'p', 'ul', 'ol', 'li'];
const RGL_HTML_PARAGRAPHE = ['div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre'];
const RGL_HTML_OTE = ['script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'svg', 'math', 'template', 'noscript',
    'textarea', 'select', 'option', 'button', 'input', 'form', 'head', 'title', 'meta', 'link', 'base', 'img', 'picture', 'video', 'audio', 'source', 'track', 'canvas', 'map', 'area'];
const RGL_HTML_MAX = 20000;

/** Une couleur de texte acceptée (#rgb, #rrggbb, rgb(r, g, b), un nom), normalisée ; null sinon. */
function rglCouleur(string $v): ?string
{
    $v = strtolower(trim($v));
    if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $v)) { return $v; }
    if (preg_match('/^rgb\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*\)$/', $v, $m) && max((int) $m[1], (int) $m[2], (int) $m[3]) <= 255) { return 'rgb(' . (int) $m[1] . ', ' . (int) $m[2] . ', ' . (int) $m[3] . ')'; }
    return preg_match('/^[a-z]{3,20}$/', $v) ? $v : null;
}

/** L'adresse d'un lien acceptée (https:// vers un hôte, ou mailto: une adresse) ; null sinon. */
function rglLien(string $v): ?string
{
    $v = trim(html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if (preg_match('/[\s"<>\\\\]/', $v) || strlen($v) > 500) { return null; }
    if (preg_match('#^https://[^/?\#@]+#i', $v) && filter_var($v, FILTER_VALIDATE_URL) !== false) { return $v; }
    if (preg_match('/^mailto:(.+)$/i', $v, $m) && filter_var(explode('?', $m[1])[0], FILTER_VALIDATE_EMAIL) !== false) { return 'mailto:' . $m[1]; }
    return null;
}

/** Le HTML d'un complément, nettoyé par liste blanche (voir plus haut) ; '' s'il ne reste rien. */
function rglHtmlSur($h): string
{
    $h = is_scalar($h) ? (string) $h : '';
    if (trim($h) === '') { return ''; }
    if (strlen($h) > 200000) { $h = substr($h, 0, 200000); }
    $doc = new DOMDocument();
    $prec = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"?><html><body><div id="rgl-racine">' . $h . '</div></body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors(); libxml_use_internal_errors($prec);
    $racine = $doc->getElementById('rgl-racine');
    if ($racine === null) { return ''; }
    $e = static fn (string $t) => htmlspecialchars($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $parcours = static function (DOMNode $n) use (&$parcours, $e): string {
        $o = '';
        foreach ($n->childNodes as $c) {
            if ($c instanceof DOMText) { $o .= $e($c->textContent); continue; }   // texte et CDATA
            if (!$c instanceof DOMElement) { continue; }                          // commentaires, instructions
            $t = strtolower($c->nodeName);
            if (in_array($t, RGL_HTML_OTE, true)) { continue; }
            $dedans = $parcours($c);
            if ($t === 'br') { $o .= '<br>'; }
            elseif (in_array($t, RGL_HTML_GARDE, true)) { $o .= '<' . $t . '>' . $dedans . '</' . $t . '>'; }
            elseif (in_array($t, RGL_HTML_PARAGRAPHE, true)) { $o .= '<p>' . $dedans . '</p>'; }
            elseif ($t === 'a') { $u = rglLien($c->getAttribute('href')); $o .= $u !== null && $dedans !== '' ? '<a href="' . $e($u) . '">' . $dedans . '</a>' : $dedans; }
            elseif ($t === 'span' || $t === 'font') {
                $col = null;
                if ($t === 'font' && $c->hasAttribute('color')) { $col = rglCouleur($c->getAttribute('color')); }
                if ($col === null && preg_match('/(?:^|;)\s*color\s*:\s*([^;]+)/i', $c->getAttribute('style'), $m)) { $col = rglCouleur($m[1]); }
                $o .= $col !== null && $dedans !== '' ? '<span style="color: ' . $e($col) . '">' . $dedans . '</span>' : $dedans;
            }
            else { $o .= $dedans; }
        }
        return $o;
    };
    $o = trim($parcours($racine));
    // Ce qui ne porte aucun texte (des paragraphes vides en fin de saisie) ne compte pas.
    return trim(rglTexteDe($o)) === '' ? '' : $o;
}
/** Les variables `[[ nom ]]` d'un texte. */
function rglVariables(string $t): array
{
    preg_match_all('/\[\[\s*([A-Za-z0-9_]+)\s*\]\]/', $t, $m);
    return array_values(array_unique($m[1]));
}
/** Les adresses en copie : une liste séparée par des virgules ou des points-virgules ; [liste, erreur]. */
function rglCopies($v): array
{
    $s = trim(is_scalar($v) ? (string) $v : '');
    if ($s === '') { return ['', null]; }
    $L = array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', $s) ?: []), static fn ($x) => $x !== ''));
    if (count($L) > RGL_COPIES_MAX) { return [null, 'au plus ' . RGL_COPIES_MAX . ' adresses']; }
    foreach ($L as $a) { if (filter_var($a, FILTER_VALIDATE_EMAIL) === false || strlen($a) > 120) { return [null, '« ' . mb_substr($a, 0, 60) . ' » n’est pas une adresse e-mail']; } }
    return [implode(', ', array_unique($L)), null];
}
/** Un modèle lu, en liste blanche. */
function rglModeleDe(array $m, string $type): array
{
    return ['id' => (int) ($m['id'] ?? 0), 'type' => $type, 'nom' => RGL_MODELES[$type]['nom'], 'langue' => strtolower(pclTexte($m['locale'] ?? '')),
        'objet' => rglTexteDe($m['subject'] ?? $m['subject_content'] ?? ''), 'corps' => rglTexteDe($m['body'] ?? $m['body_content'] ?? ''),
        'franchiseur' => rglTexteDe($m['franchisor_additional_body'] ?? ''), 'complement' => rglTexteDe($m['franchisee_additional_body'] ?? ''),
        // Le complément du magasin, mis en forme (04/12/2026, E4) : le seul HTML de TF Buddy qui sort, par liste blanche.
        'complementHtml' => rglHtmlSur($m['franchisee_additional_body'] ?? ''),
        'cc' => pclTexte($m['bc'] ?? $m['email_bc'] ?? ''), 'cci' => pclTexte($m['bcc'] ?? $m['email_bcc'] ?? ''), 'variables' => RGL_MODELES[$type]['vars']];
}

/**
 * La personne connectée, en liste blanche : ni PIN, ni mot de passe, ni jeton, ni taux horaire, ni identifiant de connexion
 * (`login` : il ne sort jamais au navigateur, audit fonctionnel du 04/12/2026, 7 ; le panel l'affiche, pas le dashboard).
 */
function rglProfilDe(array $e): array
{
    $t = static fn ($k) => mb_substr(pclTexte($e[$k] ?? ''), 0, 120);
    $nom = $t('display_name') !== '' ? $t('display_name') : trim($t('name') . ' ' . $t('surname'));
    $postes = [];
    foreach (is_array($e['positions'] ?? null) ? $e['positions'] : [] as $p) {
        if (!is_array($p)) { continue; }
        $postes[] = ['nom' => mb_substr(pclTexte($p['name'] ?? ''), 0, 120), 'niveau' => mb_substr(pclTexte($p['level_name'] ?? ''), 0, 60), 'description' => mb_substr(pclTexte($p['description'] ?? ''), 0, 400)];
    }
    $comp = [];
    foreach (is_array($e['competencies'] ?? null) ? $e['competencies'] : [] as $c) {
        if (!is_array($c)) { continue; }
        $comp[] = ['nom' => mb_substr(pclTexte($c['name'] ?? ''), 0, 160), 'categorie' => mb_substr(pclTexte($c['category_name'] ?? ''), 0, 80),
            'sousCategorie' => mb_substr(pclTexte($c['subcategory_name'] ?? ''), 0, 80), 'verification' => mb_substr(pclTexte($c['verification_method'] ?? ''), 0, 60),
            'le' => substr(pclTexte($c['created_at'] ?? ''), 0, 10) ?: null];
    }
    $lg = strtolower($t('lang_code'));
    return ['id' => (int) ($e['id'] ?? 0), 'nom' => $nom ?: '—', 'prenom' => $t('name'), 'famille' => $t('surname'), 'affiche' => $t('display_name'),
        'telephone' => $t('phone'), 'email' => $t('email'), 'zone' => $t('production_area_name'),
        'langue' => isset(RGL_LANGUES[$lg]) ? $lg : '', 'depuis' => substr($t('create_timestamp'), 0, 10) ?: null, 'postes' => $postes, 'competences' => $comp];
}

/** La licence TF Buddy du magasin. */
function rglLicenceDe($d): array
{
    $d = is_array($d) ? $d : [];
    $st = strtolower(pclTexte($d['license_status'] ?? ''));
    $date = static fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}/', pclTexte($v)) ? substr(pclTexte($v), 0, 10) : null;
    return ['statut' => $st !== '' ? $st : 'inconnu', 'statutNom' => RGL_LICENCES[$st] ?? 'Inactive', 'active' => in_array($st, ['active', 'trialing'], true),
        'jusquau' => $st === 'trialing' ? ($date($d['trial_end'] ?? null) ?? $date($d['valid_until'] ?? null)) : $date($d['valid_until'] ?? null),
        'grace' => $date($d['grace_period_until'] ?? null),
        // Ce que propose l'écran : le portail (gérer, régler un retard) ou le paiement (renouveler, souscrire).
        'action' => in_array($st, ['active', 'trialing', 'past_due'], true) ? 'portail' : 'souscrire'];
}
/** Les factures de l'abonnement du magasin seul (TF Buddy rend celles du compte entier, comme le panel les filtre). */
function rglFacturesDe($L, int $shop): array
{
    $o = [];
    foreach (is_array($L) ? $L : [] as $f) {
        if (!is_array($f) || strtolower(pclTexte($f['package_code'] ?? '')) !== 'sklep' || pclTexte($f['external_id'] ?? '') !== (string) $shop) { continue; }
        $st = strtolower(pclTexte($f['status'] ?? ''));
        $num = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', pclTexte($f['stripe_invoice_id'] ?? '')) ?? '', -8));
        $o[] = ['numero' => $num !== '' ? $num : '—', 'le' => preg_match('/^\d{4}-\d{2}-\d{2}/', pclTexte($f['created_at'] ?? '')) ? substr(pclTexte($f['created_at']), 0, 10) : null,
            'montant' => is_numeric($f['amount_due'] ?? null) ? round((float) $f['amount_due'], 2) : null, 'devise' => redDevise($f['currency'] ?? ''),
            'statut' => $st, 'statutNom' => RGL_FACTURES[$st] ?? ($st !== '' ? $st : '—'),
            'pdf' => btqStripeUrl($f['invoice_pdf_url'] ?? null, RGL_STRIPE_FACTURES), 'page' => btqStripeUrl($f['hosted_invoice_url'] ?? null, RGL_STRIPE_FACTURES)];
    }
    usort($o, static fn ($a, $b) => strcmp((string) $b['le'], (string) $a['le']));
    return array_slice($o, 0, 48);
}

/* ── Les appels ─────────────────────────────────────────────────────────────────────────────── */

/** Une lecture avec le compte du magasin : [données, null] ou [null, échec]. */
function rglLire(string $chemin, string $quoi): array
{
    $r = btqMagasin('GET', $chemin);
    if (!btqOk($r)) { return [null, btqEchec($r ?? ['code' => 0], $quoi, $quoi)]; }
    return [cpgDonnees($r['corps']) ?? [], null];
}
/** L'adresse de retour de Stripe : le dashboard, page Réglages, onglet Abonnement (l'hôte de la requête, contrôlé). */
function rglRetour(int $shop, string $etape): ?string
{
    $b = btqRetour($shop, $etape);
    return $b === null ? null : preg_replace('#\?.*$#', '', $b) . '?' . http_build_query(['shop' => $shop, 'vue' => 'reglages', 'rg' => 'abonnement', 'abo' => $etape]);
}
/** L'employé connecté (le `sub` du jeton du panel). */
function rglEmploye(): ?int { return tfaDuJeton(['sub', 'id_owner', 'id_employee', 'employee_id']); }
/** La personne connectée relue, si elle est de ce magasin : [données brutes, null] ou [null, échec]. */
function rglMoi(int $shop): array
{
    $id = rglEmploye();
    if ($id === null) { return [null, astErreur(409, 'Le compte TF Buddy connecté ne dit pas qui il est : reconnectez-le.')]; }
    [$e, $x] = rglLire('/employees/' . $id . '?include=positions,competencies', 'votre profil');
    if ($e === null) { return [null, $x]; }
    if (isset($e['employee']) && is_array($e['employee'])) { $e = $e['employee']; }
    if ((int) ($e['id'] ?? 0) !== $id || (isset($e['id_shop']) && (int) $e['id_shop'] !== $shop)) { return [null, astErreur(403, 'La personne connectée n’est pas de ce magasin.')]; }
    return [$e, null];
}

/* ── Appareils ──────────────────────────────────────────────────────────────────────────────── */

function ep_reglages_appareils(int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les appareils')) !== null) { return $x; }
    [$d, $e] = rglLire(btqChemin($shop, 'order-printer'), 'les appareils');
    if ($d === null) { return $e; }
    $A = rglAppareils($d['devices'] ?? []);
    $i = rglIdAppareil($d['device_id'] ?? null);
    return ['ok' => true, 'imprimante' => $i !== null && in_array($i, array_column(array_filter($A, static fn ($a) => $a['caisse']), 'id'), true) ? $i : null, 'appareils' => $A];
}
function wr_reglages_appareils(array $b, int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les appareils')) !== null) { return $x; }
    $i = rglIdAppareil($b['appareil'] ?? null);
    if ($i === null) { return astErreur(422, 'Choisissez la caisse qui imprime les commandes.'); }
    $lu = ep_reglages_appareils($shop);
    if (empty($lu['ok'])) { return $lu; }
    $c = array_values(array_filter($lu['appareils'], static fn ($a) => $a['id'] === $i));
    if ($c === [] || !$c[0]['caisse']) { return astErreur(409, 'Cet appareil n’est pas une caisse de ce magasin ; relisez la liste.'); }
    $r = btqMagasin('PUT', btqChemin($shop, 'order-printer'), ['device_id' => $i]);
    if (!btqOk($r)) { return btqEchec($r ?? ['code' => 0], 'le choix de la caisse', 'les appareils'); }
    return ep_reglages_appareils($shop) + ['texte' => 'Enregistré : les nouvelles commandes en ligne s’impriment sur « ' . $c[0]['nom'] . ' ».'];
}

/* ── Imprimante d'étiquettes ────────────────────────────────────────────────────────────────── */

function ep_reglages_etiquettes(int $shop): array
{
    if (($x = btqBonMagasin($shop, 'l’imprimante d’étiquettes')) !== null) { return $x; }
    [$d, $e] = rglLire('/shops/' . $shop . '/product-label-printing/settings', 'l’imprimante d’étiquettes');
    if ($d === null) { return $e; }
    $A = rglAppareils($d['devices'] ?? []);
    $i = rglIdAppareil($d['device_id'] ?? null);
    return ['ok' => true, 'appareil' => $i !== null && in_array($i, array_column($A, 'id'), true) ? $i : null, 'reception' => ($d['auto_receipts'] ?? false) === true, 'appareils' => $A];
}
function wr_reglages_etiquettes(array $b, int $shop): array
{
    if (($x = btqBonMagasin($shop, 'l’imprimante d’étiquettes')) !== null) { return $x; }
    if (!array_key_exists('appareil', $b) || !is_bool($b['reception'] ?? null)) { return astErreur(422, 'Réglage incomplet.'); }
    $i = $b['appareil'] === null || $b['appareil'] === '' ? null : rglIdAppareil($b['appareil']);
    if ($b['appareil'] !== null && $b['appareil'] !== '' && $i === null) { return astErreur(422, 'Appareil illisible.'); }
    $lu = ep_reglages_etiquettes($shop);
    if (empty($lu['ok'])) { return $lu; }
    if ($i !== null && !in_array($i, array_column($lu['appareils'], 'id'), true)) { return astErreur(409, 'Cet appareil n’est pas de ce magasin ; relisez la liste.'); }
    $r = btqMagasin('PUT', '/shops/' . $shop . '/product-label-printing/settings', ['device_id' => $i, 'auto_receipts' => $b['reception']]);
    if (!btqOk($r)) { return btqEchec($r ?? ['code' => 0], 'le réglage de l’imprimante', 'l’imprimante d’étiquettes'); }
    return ep_reglages_etiquettes($shop) + ['texte' => $i === null ? 'Enregistré : aucune imprimante, l’impression des étiquettes est en pause.' : 'Enregistré.'];
}

/* ── Paramètres de vente ────────────────────────────────────────────────────────────────────── */

function ep_reglages_vente(int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les paramètres de vente')) !== null) { return $x; }
    $out = ['ok' => true, 'menus' => null, 'composes' => null, 'erreurs' => []];
    [$m, $e] = rglLire('/shops/' . $shop . '/product-menu-availability', 'les paramètres de vente');
    if ($m === null) {
        if (!empty($e['refus'])) { return $e; }
        $out['erreurs']['menus'] = $e['error'] ?? 'illisible';
    } else {
        $j = rglJours($m['menu_available_days'] ?? null);
        if ($j === null) { $out['erreurs']['menus'] = 'TF Buddy a rendu des jours illisibles.'; } else { $out['menus'] = ['jours' => $j]; }
    }
    [$c, $e2] = rglLire('/shops/' . $shop . '/combined-product-settings', 'les paramètres de vente');
    if ($c === null) { $out['erreurs']['composes'] = $e2['error'] ?? 'illisible'; }
    else {
        $P = is_array($c['prices'] ?? null) ? $c['prices'] : [];
        $out['composes'] = ['peut' => ($c['can_manage'] ?? false) === true, 'stockPret' => ($c['inventory_ready'] ?? false) === true,
            'prix' => ['L' => rglPrix($P['L'] ?? null), 'XL' => rglPrix($P['XL'] ?? null), 'XXL' => rglPrix($P['XXL'] ?? null)]];
    }
    http_response_code(200);
    return $out;
}
function wr_reglages_vente_menus(array $b, int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les paramètres de vente')) !== null) { return $x; }
    $j = rglJours($b['jours'] ?? null);
    if ($j === null) { return astErreur(422, 'Jours illisibles.'); }
    $r = btqMagasin('PUT', '/shops/' . $shop . '/product-menu-availability', ['menu_available_days' => $j]);
    if (!btqOk($r)) { return btqEchec($r ?? ['code' => 0], 'les jours des menus', 'les paramètres de vente'); }
    return ep_reglages_vente($shop) + ['texte' => $j === [] ? 'Enregistré : les menus sont désactivés en caisse et sur le webshop.' : 'Enregistré.'];
}
function wr_reglages_vente_composes(array $b, int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les paramètres de vente')) !== null) { return $x; }
    $P = is_array($b['prix'] ?? null) ? $b['prix'] : [];
    $o = [];
    foreach (['L', 'XL', 'XXL'] as $t) {
        $o[$t] = rglPrix($P[$t] ?? null);
        if ($o[$t] === null) { return astErreur(422, 'Le prix ' . $t . ' doit être un montant positif (deux décimales au plus).'); }
    }
    [$c, $e] = rglLire('/shops/' . $shop . '/combined-product-settings', 'les paramètres de vente');
    if ($c === null) { return $e; }
    if (($c['can_manage'] ?? false) !== true) { return astErreur(403, 'Seul le franchisé ou un partenaire de la franchise peut changer ces prix.'); }
    $r = btqMagasin('PUT', '/shops/' . $shop . '/combined-product-settings', ['prices' => $o]);
    if (!btqOk($r)) { return btqEchec($r ?? ['code' => 0], 'les prix des produits composés', 'les paramètres de vente'); }
    return ep_reglages_vente($shop) + ['texte' => 'Enregistré.'];
}

/* ── Modèles de messages ────────────────────────────────────────────────────────────────────── */

/** Le modèle d'un type et d'une langue, lu par le magasin : [modèle brut, type, langue, null] ou [null, …, échec]. */
function rglModeleLu(int $shop, $type, $langue): array
{
    // Le type et la langue en minuscules partout (clés de RGL_MODELES et RGL_LANGUES_MODELE, demande à TF Buddy comme le
    // panel) ; TF Buddy rend le type en MAJUSCULES (`INVOICE`, `SOFT_PAYMENT_REMINDER`, vu le 04/12/2026 en GET réel) :
    // ce qu'il rend se compare sans la casse (audit fonctionnel du 04/12/2026, 7, bloquant 1 : chaque modèle donnait 502).
    $type = strtolower(trim((string) (is_scalar($type) ? $type : '')));
    $langue = strtolower(trim((string) (is_scalar($langue) ? $langue : '')));
    if (!isset(RGL_MODELES[$type])) { return [null, $type, $langue, astErreur(422, 'Modèle inconnu.')]; }
    if (!isset(RGL_LANGUES_MODELE[$langue])) { return [null, $type, $langue, astErreur(422, 'Langue inconnue.')]; }
    [$m, $e] = rglLire('/shops/' . $shop . '/email-templates?' . http_build_query(['type' => $type, 'locale' => $langue]), 'les modèles de messages');
    if ($m === null) { return [null, $type, $langue, $e]; }
    if (isset($m['template']) && is_array($m['template'])) { $m = $m['template']; }
    $typeLu = strtolower(pclTexte($m['email_type'] ?? ''));
    $langueLue = strtolower(pclTexte($m['locale'] ?? ''));
    if ((int) ($m['id'] ?? 0) <= 0 || (isset($m['email_type']) && $typeLu !== $type) || ($langueLue !== '' && $langueLue !== $langue)) {
        return [null, $type, $langue, astErreur(502, 'TF Buddy n’a pas rendu le modèle demandé.')];
    }
    return [$m, $type, $langue, null];
}
function ep_reglages_modeles(int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les modèles de messages')) !== null) { return $x; }
    [$m, $type, $langue, $e] = rglModeleLu($shop, $_GET['type'] ?? 'invoice', $_GET['langue'] ?? 'fr');
    if ($m === null) { return $e; }
    $o = rglModeleDe($m, $type);
    unset($o['id']);
    $o['langue'] = $langue;   // celle demandée, vérifiée contre ce que TF Buddy a rendu (rglModeleLu)
    return ['ok' => true, 'modele' => $o, 'types' => array_map(static fn ($x) => $x['nom'], RGL_MODELES), 'langues' => RGL_LANGUES_MODELE];
}
function wr_reglages_modeles(array $b, int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les modèles de messages')) !== null) { return $x; }
    [$m, $type, $langue, $e] = rglModeleLu($shop, $b['type'] ?? null, $b['langue'] ?? null);
    if ($m === null) { return $e; }
    [$cc, $ec] = rglCopies($b['cc'] ?? '');
    if ($ec !== null) { return astErreur(422, 'Copie (CC) : ' . $ec . '.'); }
    [$cci, $ecci] = rglCopies($b['cci'] ?? '');
    if ($ecci !== null) { return astErreur(422, 'Copie cachée (CCi) : ' . $ecci . '.'); }
    // Le complément mis en forme (04/12/2026, E4) : nettoyé ici par liste blanche, quoi que le navigateur envoie ; le texte
    // seul (l'ancienne forme) part en paragraphes, comme avant. Inchangé (le même une fois nettoyé), l'original de TF Buddy
    // repart tel quel : un enregistrement des copies ne retouche pas une mise en forme du panel hors liste blanche.
    $avecHtml = array_key_exists('complementHtml', $b);
    if ($avecHtml && !is_scalar($b['complementHtml'] ?? '')) { return astErreur(422, 'Le complément est illisible.'); }
    $html = $avecHtml ? rglHtmlSur($b['complementHtml'] ?? '') : rglHtmlDe(trim(str_replace("\r", '', is_scalar($b['complement'] ?? null) ? (string) $b['complement'] : '')));
    $t = rglTexteDe($html);
    if (mb_strlen($t) > RGL_COMPLEMENT_MAX || strlen($html) > RGL_HTML_MAX) { return astErreur(422, 'Le complément dépasse ' . RGL_COMPLEMENT_MAX . ' caractères.'); }
    $hors = array_values(array_diff(rglVariables($t), RGL_MODELES[$type]['vars']));
    if ($hors !== []) { return astErreur(422, 'Variable inconnue dans ce modèle : [[ ' . implode(' ]], [[ ', array_slice($hors, 0, 3)) . ' ]].'); }
    $original = is_string($m['franchisee_additional_body'] ?? null) ? $m['franchisee_additional_body'] : '';
    if ($avecHtml && $html === rglHtmlSur($original)) { $html = $original; }
    // Seuls les champs du magasin partent ; l'identifiant est celui du modèle relu, jamais celui du navigateur.
    $r = btqMagasin('PATCH', '/email-templates/' . (int) $m['id'], ['email_bc' => $cc, 'email_bcc' => $cci, 'franchisee_additional_body' => $html]);
    if ($r !== null && (int) $r['code'] === 0) { return astErreur(504, 'TF Buddy n’a pas répondu : issue incertaine, relisez le modèle avant de recommencer.') + ['incertain' => true]; }
    if (!btqOk($r)) { return btqEchec($r ?? ['code' => 0], 'le modèle', 'les modèles de messages'); }
    $_GET['type'] = $type; $_GET['langue'] = $langue;
    return ep_reglages_modeles($shop) + ['texte' => 'Enregistré : ' . mb_strtolower(RGL_MODELES[$type]['nom']) . ', ' . mb_strtolower(RGL_LANGUES_MODELE[$langue]) . '.'];
}

/* ── Mon profil ─────────────────────────────────────────────────────────────────────────────── */

/**
 * La fiche du magasin, en lecture (04/12/2026, lot 4, confort 11 ; « Mon magasin » du panel, `/shops/me`) : la liste blanche
 * des documents (`dmMagasinDe` : nom, raison sociale, adresse, TVA, téléphone, Peppol) SANS la banque (IBAN, BIC). Le reste
 * de la fiche (le mot de passe de la boîte mail, entre autres) n'est jamais lu. Une fiche d'un autre magasin : null.
 */
function rglFicheMagasin(array $s, int $shop): ?array
{
    if (isset($s['id']) && is_numeric($s['id']) && (int) $s['id'] !== $shop) { return null; }
    $f = dmMagasinDe($s);
    unset($f['iban'], $f['bic']);
    return $f === [] ? null : $f;
}
function ep_reglages_profil(int $shop): array
{
    if (($x = btqBonMagasin($shop, 'votre profil')) !== null) { return $x; }
    [$e, $x] = rglMoi($shop);
    if ($e === null) { return $x; }
    $magasin = null;
    $fiche = null;
    [$s] = rglLire('/shops/' . $shop . '?include=peppol_identifiers', 'votre profil');
    if (is_array($s)) { $fiche = rglFicheMagasin(isset($s['shop']) && is_array($s['shop']) ? $s['shop'] : $s, $shop); $magasin = $fiche['nom'] ?? null; }
    return ['ok' => true, 'profil' => rglProfilDe($e) + ['magasin' => $magasin], 'fiche' => $fiche, 'langues' => RGL_LANGUES];
}
function wr_reglages_profil_langue(array $b, int $shop): array
{
    if (($x = btqBonMagasin($shop, 'votre profil')) !== null) { return $x; }
    $lg = (string) (is_scalar($b['langue'] ?? null) ? $b['langue'] : '');
    if (!isset(RGL_LANGUES[$lg])) { return astErreur(422, 'Langue inconnue.'); }
    [$e, $x] = rglMoi($shop);
    if ($e === null) { return $x; }
    $r = btqMagasin('PATCH', '/employees/' . (int) $e['id'], ['lang_code' => $lg]);
    if (!btqOk($r)) { return btqEchec($r ?? ['code' => 0], 'la langue', 'votre profil'); }
    return ep_reglages_profil($shop) + ['texte' => 'Enregistré : TF Buddy vous parle en ' . RGL_LANGUES[$lg] . '.'];
}

/* ── Abonnement ─────────────────────────────────────────────────────────────────────────────── */

function ep_reglages_abonnement(int $shop): array
{
    if (($x = btqBonMagasin($shop, 'l’abonnement')) !== null) { return $x; }
    [$s, $e] = rglLire('/panel/billing/status', 'l’abonnement');
    if ($s === null) { return $e; }
    $out = ['ok' => true, 'licence' => rglLicenceDe($s), 'factures' => [], 'erreurFactures' => null];
    $r = btqMagasin('GET', '/panel/billing/invoices');
    if (!btqOk($r)) { $out['erreurFactures'] = 'Les factures de l’abonnement n’ont pas pu être lues (TF Buddy : ' . (int) ($r['code'] ?? 0) . ').'; }
    else {
        $c = cpgDonnees($r['corps']) ?? [];
        $L = isset($c['data']) && is_array($c['data']) ? $c['data'] : (array_is_list($c) ? $c : ($c['invoices'] ?? []));
        $out['factures'] = rglFacturesDe($L, $shop);
    }
    http_response_code(200);
    return $out;
}
function wr_reglages_abonnement_stripe(array $b, int $shop): array
{
    if (($x = btqBonMagasin($shop, 'l’abonnement')) !== null) { return $x; }
    [$s, $e] = rglLire('/panel/billing/status', 'l’abonnement');
    if ($s === null) { return $e; }
    $L = rglLicenceDe($s);
    $retour = rglRetour($shop, 'retour');
    if ($retour === null) { return astErreur(400, 'Adresse du dashboard illisible.'); }
    if ($L['action'] === 'portail') {
        $r = btqMagasin('POST', '/panel/billing/portal-session', ['return_url' => $retour]);
        $hotes = RGL_STRIPE_PORTAIL;
    } else {
        $r = btqMagasin('POST', '/panel/billing/checkout-session', ['success_url' => $retour . '&session_id={CHECKOUT_SESSION_ID}', 'cancel_url' => rglRetour($shop, 'annule')]);
        $hotes = RGL_STRIPE_CHECKOUT;
    }
    if (!btqOk($r)) {
        $c = (int) ($r['code'] ?? 0);
        if ($c === 422 || $c === 503) { return astErreur(503, 'TF Buddy n’a pas pu ouvrir la page de Stripe' . (($t = pclTexte(($r['corps'] ?? [])['description'] ?? ($r['corps'] ?? [])['error'] ?? '')) !== '' ? ' (' . mb_substr($t, 0, 120) . ')' : '') . '.'); }
        return btqEchec($r ?? ['code' => 0], 'l’abonnement', 'l’abonnement');
    }
    $u = btqStripeUrl((cpgDonnees($r['corps']) ?? [])['url'] ?? null, $hotes);
    if ($u === null) { return astErreur(502, 'TF Buddy n’a pas rendu une adresse chez Stripe.'); }
    return ['ok' => true, 'url' => $u, 'action' => $L['action']];
}
function wr_reglages_abonnement_verifier(array $b, int $shop): array
{
    if (($x = btqBonMagasin($shop, 'l’abonnement')) !== null) { return $x; }
    $sid = pclTexte($b['session'] ?? '');
    $sid = preg_match('/^cs_[A-Za-z0-9_]{6,200}$/', $sid) ? $sid : null;
    $r = btqMagasin('POST', '/panel/billing/reconcile', ['checkout_session_id' => $sid]);
    if (!btqOk($r) && !in_array((int) ($r['code'] ?? 0), [404, 409, 422], true)) { return btqEchec($r ?? ['code' => 0], 'l’abonnement', 'l’abonnement'); }
    $o = ep_reglages_abonnement($shop);
    if (empty($o['ok'])) { return $o; }
    return $o + ['texte' => $o['licence']['active'] ? 'L’abonnement est actif.' : 'Aucun paiement reçu pour l’instant : l’abonnement reste ' . mb_strtolower($o['licence']['statutNom']) . '.'];
}

/* ── Le routeur ─────────────────────────────────────────────────────────────────────────────── */

function rglRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/reglages/')) { return null; }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { http_response_code(503); return ['ok' => false, 'error' => 'TF Buddy n’est pas configuré au cockpit']; }
    $inconnue = static function (): array { http_response_code(404); return ['error' => 'route inconnue']; };
    if ($method === 'GET') {
        $shop = achShop();
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($path) {
            '/dashboard/reglages/appareils' => ep_reglages_appareils($shop),
            '/dashboard/reglages/etiquettes' => ep_reglages_etiquettes($shop),
            '/dashboard/reglages/vente' => ep_reglages_vente($shop),
            '/dashboard/reglages/modeles' => ep_reglages_modeles($shop),
            '/dashboard/reglages/profil' => ep_reglages_profil($shop),
            '/dashboard/reglages/abonnement' => ep_reglages_abonnement($shop),
            default => $inconnue(),
        };
    }
    if ($method === 'POST') {
        $b = body();
        $shop = achShop($b);
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($path) {
            '/dashboard/reglages/appareils' => wr_reglages_appareils($b, $shop),
            '/dashboard/reglages/etiquettes' => wr_reglages_etiquettes($b, $shop),
            '/dashboard/reglages/vente/menus' => wr_reglages_vente_menus($b, $shop),
            '/dashboard/reglages/vente/composes' => wr_reglages_vente_composes($b, $shop),
            '/dashboard/reglages/modeles' => wr_reglages_modeles($b, $shop),
            '/dashboard/reglages/profil/langue' => wr_reglages_profil_langue($b, $shop),
            '/dashboard/reglages/abonnement/stripe' => wr_reglages_abonnement_stripe($b, $shop),
            '/dashboard/reglages/abonnement/verifier' => wr_reglages_abonnement_verifier($b, $shop),
            default => $inconnue(),
        };
    }
    return $inconnue();
}
