<?php
declare(strict_types=1);

require_once __DIR__ . '/tfb_appel.php';   // la famille d'appel à TF Buddy (03/12/2026)

/**
 * Dashboard magasin › Marketing › Boutique en ligne (03/12/2026, module 9 du transfert de TF Buddy ; Sam : « fais tout »).
 *
 * Repris du panel TF Buddy (dépôt ThaiZu/tfb-panel) : « Boutique en ligne — horaires et disponibilité »
 * (`views/webshop-settings/index.twig`, `public/assets/js/webshop-settings.js`, `Webshop\SettingsRepository`), « Paiements
 * Stripe » (`webshop-payments`, `Webshop\PaymentsService`) et « Demandes de zone de livraison »
 * (`webshop-delivery-interests`). Tout passe par l'API de TF Buddy (`/panel/shops/{id}/webshop-*`) ; rien n'est gardé au
 * cockpit.
 *
 * Tranché (03/12/2026, « fais tout » : les réponses recommandées) :
 *   1. Une entrée « Boutique en ligne » au rail, groupe Marketing, en deux onglets : Réglages, Paiements (Demandes de
 *      livraison en était le troisième jusqu'au doublon 2, ci-dessous). Chaque bloc des réglages s'enregistre seul, comme au panel (retrait, livraison, fuseau, exceptions,
 *      réductions par jour, restrictions de retrait, boîte e-mail).
 *   2. TF Buddy n'ouvre ces routes qu'au compte du magasin (le jeton d'un autre magasin répond 404) : lectures et écritures
 *      se font avec lui seul ; sans lui, l'écran demande de le connecter. Le compte du cockpit n'est jamais essayé.
 *   3. Le mot de passe SMTP ne fait que passer : envoyé à TF Buddy, jamais gardé, jamais journalisé, jamais renvoyé. La
 *      lecture de la boîte ne rend au navigateur que les champs connus (liste blanche), jamais un mot de passe.
 *   4. Stripe : l'état du compte, « Actualiser le statut », et « Connecter Stripe » / « Poursuivre la configuration » après
 *      la confirmation du vendeur. L'adresse de retour est le dashboard lui-même (onglet Paiements) ; l'adresse rendue par
 *      TF Buddy n'est ouverte que si elle est chez Stripe (connect.stripe.com, accounts.stripe.com), en https.
 *   5. Les demandes de livraison : plus d'onglet ici (03/12/2026, audit des doublons, doublon 2, Sam : « Un seul endroit :
 *      Livraison »). Livraison › Bureaux les montre avec la copie du cockpit et en change le statut (bureaux_dev.php,
 *      `/dashboard/bureaux-dev/hors-zone`), par btqDemandesDe et wr_boutique_demande d'ici.
 *   6. Rien au téléphone ; rien au rail (pas de nombre).
 *
 * Routes (relayées par shared/public/api/index.php) : GET /dashboard/boutique/{reglages, paiements, produits},
 * POST /dashboard/boutique/{mode, fuseau, exceptions, remises, restriction, restriction/supprimer, mail, mail/test,
 * stripe, produits/vente}. L'onglet Produits (05/12/2026) est dans panel/src/boutique_produits.php.
 */

const BTQ_MODES = ['collect' => 'le retrait', 'delivery' => 'la livraison'];
const BTQ_JOURS = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];
const BTQ_CIBLES = ['product' => 'Produit', 'category' => 'Catégorie', 'category_group' => 'Groupe de catégories'];
const BTQ_STATUTS = ['new' => 'Nouvelle', 'reviewing' => 'En analyse', 'contacted' => 'Contacté', 'closed' => 'Clôturée'];
const BTQ_CHIFFREMENTS = ['smtps' => 'SSL/TLS (port 465)', 'starttls' => 'STARTTLS (port 587)'];
const BTQ_STRIPE_HOTES = ['connect.stripe.com', 'accounts.stripe.com'];
// Les raisons que TF Buddy donne pour Stripe (webshop-payments.json du panel, en français).
const BTQ_STRIPE_RAISONS = [
    'migration_required' => 'l’administrateur de TF Buddy doit préparer la base de données avant la configuration des paiements',
    'stripe_not_configured' => 'l’administrateur de TF Buddy doit configurer la connexion Stripe',
    'seller_data_missing' => 'les coordonnées et les informations légales du vendeur manquent dans la fiche du magasin',
    'seller_confirmation_required' => 'confirmez le vendeur avant de continuer vers Stripe',
    'stripe_return_url_invalid' => 'TF Buddy n’accepte pas l’adresse de retour du dashboard ; l’administrateur de TF Buddy doit l’autoriser',
    'stripe_creation_reconciliation_required' => 'la création du compte ne peut pas être relancée sans risque ; l’administrateur doit vérifier la tentative précédente chez Stripe',
    'stripe_platform_setup_required' => 'l’administrateur doit terminer la configuration de Stripe Connect',
    'stripe_provider_unavailable' => 'Stripe ne répond pas ; réessayez',
    'stripe_account_missing' => 'la connexion au compte Stripe n’est plus disponible ; contactez l’administrateur',
    'stripe_unavailable' => 'Stripe ne répond pas ; réessayez',
    'stripe_retry_confirmation_required' => 'confirmez que la cause de l’erreur a été résolue avant de réessayer',
    'stripe_attempt_in_progress' => 'une autre tentative de connexion est en cours ; patientez puis actualisez le statut',
    'stripe_creation_result_unknown' => 'Stripe n’a pas donné de résultat certain ; actualisez le statut avant de réessayer',
];
const BTQ_ERREURS = [
    'WEBSHOP_PICKUP_SLOT_IN_USE' => 'ce créneau sert à une restriction de retrait ; modifiez ou supprimez d’abord la restriction',
    'PICKUP_RESTRICTION_EXISTS' => 'une restriction existe déjà pour cet élément ; modifiez-la',
    'PICKUP_RESTRICTION_PRODUCT_INVALID' => 'ce produit, cette catégorie ou ce groupe n’est pas du magasin',
    'PICKUP_RESTRICTION_SLOT_INVALID' => 'ce créneau de retrait n’existe plus',
    'PICKUP_RESTRICTION_CUTOFF_INVALID' => 'l’heure limite n’est pas valable',
    'PICKUP_RESTRICTION_NOT_FOUND' => 'cette restriction n’existe plus',
    'DELIVERY_INTEREST_NOT_FOUND' => 'cette demande n’existe plus',
    'VALIDATION_ERROR' => 'TF Buddy juge une valeur non valable',
];

/* ── Les formes ─────────────────────────────────────────────────────────────────────────────── */

/** Une heure « HH:MM » (ou « HH:MM:SS ») → « HH:MM », ou null. */
function btqHeure($v): ?string
{
    $s = is_scalar($v) ? trim((string) $v) : '';
    if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', $s, $m)) { return null; }
    return $m[1] . ':' . $m[2];
}

/** Un entier dans [min, max], ou null (les chaînes de chiffres comptent ; pas les décimaux). */
function btqEntier($v, int $min, int $max): ?int
{
    if (is_int($v)) { $n = $v; } elseif (is_string($v) && preg_match('/^\d{1,7}$/', trim($v))) { $n = (int) trim($v); } elseif (is_float($v) && floor($v) === $v) { $n = (int) $v; } else { return null; }
    return $n >= $min && $n <= $max ? $n : null;
}

/** Les données d'une réponse de TF Buddy, enveloppes ôtées (`{success, data}`, parfois deux fois). */
function btqDonnees($c): ?array
{
    for ($i = 0; $i < 3 && is_array($c) && !array_is_list($c) && is_array($c['data'] ?? null) && (array_key_exists('success', $c) || count($c) <= 3); $i++) { $c = $c['data']; }
    return is_array($c) ? $c : null;
}

/** Les créneaux : liste [{debut, fin}] triée, depuis `[{mode, label « HH:MM – HH:MM »}]` ou `[{start, end}]`. */
function btqCreneauxDe(array $L, string $mode): array
{
    $o = [];
    foreach ($L as $r) {
        if (!is_array($r) || (isset($r['mode']) && $r['mode'] !== $mode)) { continue; }
        if (isset($r['label'])) { $p = preg_split('/\s*[–-]\s*/u', (string) $r['label']); $a = btqHeure($p[0] ?? ''); $b = btqHeure($p[1] ?? ''); }
        else { $a = btqHeure($r['start'] ?? $r['starts_at'] ?? ''); $b = btqHeure($r['end'] ?? $r['ends_at'] ?? ''); }
        if ($a !== null && $b !== null) { $o[] = ['debut' => $a, 'fin' => $b]; }
    }
    usort($o, static fn ($x, $y) => strcmp($x['debut'], $y['debut']));
    return $o;
}

/** Un mode de remise (retrait ou livraison) tel que l'écran le montre ; les valeurs par défaut du panel. */
function btqModeDe(array $s, array $slots, string $m): array
{
    $jours = array_values(array_filter(array_map('intval', (array) ($s[$m . '_open_days'] ?? [])), static fn ($j) => $j >= 1 && $j <= 7));
    sort($jours);
    $limite = is_numeric($s[$m . '_cutoff_hour'] ?? null) ? sprintf('%02d:%02d', (int) $s[$m . '_cutoff_hour'], (int) ($s[$m . '_cutoff_minute'] ?? 0)) : null;
    $n = static fn ($v, int $def) => is_numeric($v) ? (int) $v : $def;
    return ['actif' => (int) ($s[$m . '_enabled'] ?? 0) === 1, 'jours' => array_values(array_unique($jours)), 'debut' => btqHeure($s[$m . '_hours_start'] ?? ''),
        'fin' => btqHeure($s[$m . '_hours_end'] ?? ''), 'limite' => $limite, 'delai' => $n($s[$m . '_lead_hours'] ?? null, 0),
        'capacite' => $n($s[$m . '_capacity_per_slot'] ?? null, 10), 'duree' => $n($s[$m . '_slot_duration_min'] ?? null, 60), 'creneaux' => btqCreneauxDe($slots, $m)];
}

/**
 * Le corps d'un mode, contrôlé comme au panel (validate) : [corps pour PUT webshop-settings, erreur].
 * Un mode actif demande des jours, des horaires (début avant fin) et des créneaux ; délai 0–720 h, capacité 1–100 000
 * (0 permis s'il est coupé), durée 5–1440 min ; des créneaux sans chevauchement, 288 au plus.
 */
function btqCorpsMode(array $b, string $m): array
{
    if (!isset(BTQ_MODES[$m])) { return [null, 'le mode (retrait ou livraison)']; }
    $actif = filter_var($b['actif'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $jours = [];
    foreach ((array) ($b['jours'] ?? []) as $j) { if (($j = btqEntier($j, 1, 7)) === null) { return [null, 'des jours de la semaine (1 à 7)']; } $jours[$j] = $j; }
    ksort($jours);
    if ($actif && $jours === []) { return [null, 'au moins un jour pour ' . BTQ_MODES[$m]]; }
    $a = ($b['debut'] ?? '') === '' ? null : btqHeure($b['debut']); $z = ($b['fin'] ?? '') === '' ? null : btqHeure($b['fin']);
    if ((($b['debut'] ?? '') !== '' && $a === null) || (($b['fin'] ?? '') !== '' && $z === null) || ($a === null) !== ($z === null) || ($a !== null && $a >= $z) || ($actif && $a === null)) {
        return [null, 'des horaires valables (la fin après le début)'];
    }
    $lim = ($b['limite'] ?? '') === '' || ($b['limite'] ?? null) === null ? '' : btqHeure($b['limite']);
    if ($lim === null) { return [null, 'une heure limite valable, ou rien']; }
    $delai = btqEntier($b['delai'] ?? null, 0, 720);
    $cap = btqEntier($b['capacite'] ?? null, $actif ? 1 : 0, 100000);
    $duree = btqEntier($b['duree'] ?? null, 5, 1440);
    if ($delai === null) { return [null, 'un délai minimum de 0 à 720 heures']; }
    if ($cap === null) { return [null, 'une limite de commandes par créneau ' . ($actif ? 'd’au moins 1' : 'de 0 à 100 000')]; }
    if ($duree === null) { return [null, 'une durée de créneau de 5 à 1440 minutes']; }
    $cr = [];
    foreach ((array) ($b['creneaux'] ?? []) as $c) {
        $x = is_array($c) ? btqHeure($c['debut'] ?? '') : null; $y = is_array($c) ? btqHeure($c['fin'] ?? '') : null;
        if ($x === null && $y === null && !$actif && is_array($c) && trim((string) ($c['debut'] ?? '')) === '' && trim((string) ($c['fin'] ?? '')) === '') { continue; }
        if ($x === null || $y === null || $x >= $y) { return [null, 'des créneaux valables (la fin après le début)']; }
        $cr[] = ['start' => $x, 'end' => $y];
    }
    usort($cr, static fn ($p, $q) => strcmp($p['start'], $q['start']));
    for ($i = 1; $i < count($cr); $i++) { if ($cr[$i]['start'] < $cr[$i - 1]['end']) { return [null, 'des créneaux qui ne se chevauchent pas']; } }
    if ($actif && $cr === []) { return [null, 'au moins un créneau pour ' . BTQ_MODES[$m]]; }
    if (count($cr) > 288) { return [null, 'au plus 288 créneaux']; }
    return [['scope' => $m, 'settings' => [$m . '_enabled' => $actif ? 1 : 0, $m . '_open_days' => array_values($jours), $m . '_hours_start' => $a ?? '', $m . '_hours_end' => $z ?? '',
        $m . '_cutoff' => $lim, $m . '_lead_hours' => $delai, $m . '_capacity_per_slot' => $cap, $m . '_slot_duration_min' => $duree], 'slots' => [$m => $cr]], null];
}

/** Les créneaux proposés « selon les horaires » : de début à fin, par pas de la durée (le bouton du panel). */
function btqGenerer(string $debut, string $fin, int $duree): array
{
    $a = btqHeure($debut); $z = btqHeure($fin);
    if ($a === null || $z === null || $a >= $z || $duree < 5 || $duree > 1440) { return []; }
    $min = static fn (string $h) => (int) substr($h, 0, 2) * 60 + (int) substr($h, 3, 2);
    $o = [];
    // Comme le panel (04/12/2026, lot 4, confort 13) : le dernier créneau s'arrête à l'heure de fin (11:00–14:15 par heure :
    // … 13:00–14:00, 14:00–14:15), plutôt que de laisser la fin des horaires sans créneau.
    for ($t = $min($a); $t < $min($z) && count($o) < 288; $t += $duree) { $f = min($t + $duree, $min($z)); $o[] = ['debut' => sprintf('%02d:%02d', intdiv($t, 60), $t % 60), 'fin' => sprintf('%02d:%02d', intdiv($f, 60), $f % 60)]; }
    return $o;
}

/** Une exception telle que l'écran la montre. */
function btqExceptionDe(array $e): array
{
    $mode = static function ($v): ?bool { return $v === '' || $v === null ? null : ((string) $v === '1' || $v === true || $v === 1); };
    return ['date' => (string) ($e['exception_date'] ?? ''), 'type' => ($e['type'] ?? '') === 'custom' ? 'custom' : 'closed', 'motif' => pclTexte($e['reason'] ?? ''),
        'retrait' => $mode($e['collect_enabled'] ?? null), 'retraitDebut' => btqHeure($e['collect_hours_start'] ?? ''), 'retraitFin' => btqHeure($e['collect_hours_end'] ?? ''),
        'livraison' => $mode($e['delivery_enabled'] ?? null), 'livraisonDebut' => btqHeure($e['delivery_hours_start'] ?? ''), 'livraisonFin' => btqHeure($e['delivery_hours_end'] ?? '')];
}

/** Les exceptions, contrôlées comme au panel : dates valables sans doublon, plages (fin après début), motif ≤ 200, 500 au plus. */
function btqCorpsExceptions($L): array
{
    if (!is_array($L) || !array_is_list($L)) { return [null, 'la liste des exceptions']; }
    if (count($L) > 500) { return [null, 'au plus 500 exceptions']; }
    $vu = []; $o = [];
    foreach ($L as $e) {
        $d = is_array($e) && function_exists('achDate') ? achDate($e['date'] ?? '') : null;
        if ($d === null || isset($vu[$d])) { return [null, 'des dates valables, chacune une seule fois']; }
        $vu[$d] = true;
        $type = ($e['type'] ?? '') === 'custom' ? 'custom' : 'closed';
        $motif = is_scalar($e['motif'] ?? '') ? trim((string) ($e['motif'] ?? '')) : '';
        if (mb_strlen($motif) > 200) { return [null, 'un motif de 200 caractères au plus']; }
        $x = ['exception_date' => $d, 'type' => $type, 'reason' => $motif];
        foreach (['collect' => 'retrait', 'delivery' => 'livraison'] as $m => $k) {
            if ($type === 'closed') { $x += [$m . '_enabled' => '', $m . '_hours_start' => '', $m . '_hours_end' => '']; continue; }
            $on = $e[$k] ?? null;
            $a = ($e[$k . 'Debut'] ?? '') === '' || ($e[$k . 'Debut'] ?? null) === null ? null : btqHeure($e[$k . 'Debut']);
            $z = ($e[$k . 'Fin'] ?? '') === '' || ($e[$k . 'Fin'] ?? null) === null ? null : btqHeure($e[$k . 'Fin']);
            $saisi = static fn ($v) => $v !== null && $v !== '';
            if (($saisi($e[$k . 'Debut'] ?? null) && $a === null) || ($saisi($e[$k . 'Fin'] ?? null) && $z === null) || ($a === null) !== ($z === null) || ($a !== null && $a >= $z)) {
                return [null, 'des plages horaires valables le ' . $d . ' (la fin après le début)'];
            }
            $x += [$m . '_enabled' => $on === null || $on === '' ? '' : (filter_var($on, FILTER_VALIDATE_BOOLEAN) ? '1' : '0'), $m . '_hours_start' => $a ?? '', $m . '_hours_end' => $z ?? ''];
        }
        $o[] = $x;
    }
    usort($o, static fn ($p, $q) => strcmp($p['exception_date'], $q['exception_date']));
    return [['scope' => 'exceptions', 'settings' => new stdClass(), 'slots' => new stdClass(), 'exceptions' => $o], null];
}

/** Les réductions par jour : les sept jours, toujours (0 % sans seuil quand TF Buddy n'en a pas). */
function btqRemisesDe($d): array
{
    $x = btqDonnees($d) ?? [];
    $L = is_array($x['discounts'] ?? null) ? $x['discounts'] : (array_is_list($x) ? $x : []);
    $par = [];
    foreach ($L as $r) { if (is_array($r) && ($j = btqEntier($r['weekday'] ?? null, 1, 7)) !== null) { $par[$j] = $r; } }
    $o = [];
    foreach (BTQ_JOURS as $j => $nom) {
        $r = $par[$j] ?? [];
        $o[] = ['jour' => $j, 'nom' => $nom, 'pourcent' => round((float) ($r['discount_percent'] ?? 0), 2), 'minimum' => round((float) ($r['minimum_cart_gross'] ?? 0), 2)];
    }
    return $o;
}

/**
 * Le corps des réductions : sept jours, 0–100 %, un minimum brut de 0 à 9 999 999 999,99 €, la borne du panel
 * (webshop-settings.js ; audit fonctionnel du 04/12/2026, 7 : il était plafonné à 100 000).
 */
function btqCorpsRemises($L): array
{
    if (!is_array($L)) { return [null, 'les réductions des sept jours']; }
    $par = [];
    foreach ($L as $r) {
        $j = is_array($r) ? btqEntier($r['jour'] ?? null, 1, 7) : null;
        // Un pourcentage vide vaut 0 (pas de réduction ce jour), comme le minimum (05/12/2026, audit complet, part 8, B21).
        $p = is_array($r) && (($r['pourcent'] ?? '') === '' || $r['pourcent'] === null) ? 0.0 : (is_array($r) && is_numeric($r['pourcent'] ?? null) ? (float) $r['pourcent'] : null);
        $m = is_array($r) && (($r['minimum'] ?? '') === '' || $r['minimum'] === null) ? 0.0 : (is_array($r) && is_numeric($r['minimum'] ?? null) ? (float) $r['minimum'] : null);
        if ($j === null || $p === null || $p < 0 || $p > 100 || $m === null || $m < 0 || $m > 9999999999.99) { return [null, 'une réduction de 0 à 100 % et un minimum de panier positif pour chaque jour']; }
        $par[$j] = ['weekday' => $j, 'discount_percent' => round($p, 2), 'minimum_cart_gross' => round($m, 2)];
    }
    if (count($par) !== 7) { return [null, 'les sept jours de la semaine']; }
    ksort($par);
    return [['discounts' => array_values($par)], null];
}

/** Les restrictions de retrait et ce qui sert à les écrire (produits, catégories, groupes, créneaux de retrait). */
function btqRestrictionsDe($d): array
{
    $x = btqDonnees($d) ?? [];
    $l = static function ($L): array {
        $o = [];
        foreach (is_array($L) ? $L : [] as $r) { if (is_array($r) && (int) ($r['id'] ?? 0) > 0) { $o[] = ['id' => (int) $r['id'], 'nom' => pclTexte($r['name'] ?? $r['label'] ?? '') ?: '#' . (int) $r['id']]; } }
        usort($o, static fn ($a, $b) => strcoll($a['nom'], $b['nom']));
        return $o;
    };
    $R = [];
    foreach (is_array($x['restrictions'] ?? null) ? $x['restrictions'] : [] as $r) {
        if (!is_array($r) || (int) ($r['id'] ?? 0) < 1) { continue; }
        $t = (string) ($r['target_type'] ?? 'product');
        $R[] = ['id' => (int) $r['id'], 'type' => isset(BTQ_CIBLES[$t]) ? $t : 'product', 'typeNom' => BTQ_CIBLES[$t] ?? 'Produit',
            'cible' => (int) ($r['target_id'] ?? $r['product_id'] ?? 0), 'nom' => pclTexte($r['target_name'] ?? $r['product_name'] ?? ''),
            'heure' => btqHeure($r['cutoff_time'] ?? ''), 'creneau' => (int) ($r['minimum_slot_id'] ?? 0), 'creneauNom' => pclTexte($r['minimum_slot_label'] ?? '')];
    }
    usort($R, static fn ($a, $b) => strcoll($a['nom'], $b['nom']));
    $slots = [];
    foreach (is_array($x['slots'] ?? null) ? $x['slots'] : [] as $s) { if (is_array($s) && (int) ($s['id'] ?? 0) > 0) { $slots[] = ['id' => (int) $s['id'], 'nom' => pclTexte($s['label'] ?? '')]; } }
    return ['liste' => $R, 'produits' => $l($x['products'] ?? []), 'categories' => $l($x['categories'] ?? []), 'groupes' => $l($x['category_groups'] ?? []), 'creneaux' => $slots];
}

/** Le corps d'une restriction : [corps, erreur]. `$connu` : la forme de btqRestrictionsDe, pour vérifier la cible et le créneau. */
function btqCorpsRestriction(array $b, array $connu): array
{
    $t = (string) ($b['type'] ?? '');
    if (!isset(BTQ_CIBLES[$t])) { return [null, 'le type (produit, catégorie ou groupe)']; }
    $cle = ['product' => 'produits', 'category' => 'categories', 'category_group' => 'groupes'][$t];
    $id = btqEntier($b['cible'] ?? null, 1, PHP_INT_MAX >> 1);
    if ($id === null || !in_array($id, array_column($connu[$cle] ?? [], 'id'), true)) { return [null, 'un élément du magasin']; }
    $h = btqHeure($b['heure'] ?? '');
    if ($h === null) { return [null, 'une heure limite']; }
    $c = btqEntier($b['creneau'] ?? null, 1, PHP_INT_MAX >> 1);
    if ($c === null || !in_array($c, array_column($connu['creneaux'] ?? [], 'id'), true)) { return [null, 'un créneau de retrait du magasin']; }
    $k = ['product' => 'product_id', 'category' => 'category_id', 'category_group' => 'category_group_id'][$t];
    return [[$k => $id, 'cutoff_time' => $h, 'minimum_slot_id' => $c], null];
}

/** La boîte e-mail, en liste blanche : jamais de mot de passe vers le navigateur. */
function btqMailDe($d): array
{
    $x = btqDonnees($d) ?? [];
    $enreg = !empty($x['updated_at']) || !empty($x['host']) || !empty($x['username']) || !empty($x['from_email']);
    return ['configuree' => !empty($x['configured']), 'enregistree' => $enreg, 'active' => $enreg ? !empty($x['enabled']) : true,
        'serveur' => pclTexte($x['host'] ?? ''), 'port' => btqEntier($x['port'] ?? null, 1, 65535) ?? 465,
        'chiffrement' => isset(BTQ_CHIFFREMENTS[$x['encryption'] ?? '']) ? $x['encryption'] : 'smtps', 'utilisateur' => pclTexte($x['username'] ?? ''),
        'expediteur' => pclTexte($x['from_email'] ?? ''), 'nom' => pclTexte($x['from_name'] ?? ''), 'reponse' => pclTexte($x['reply_to_email'] ?? ''),
        'majLe' => is_string($x['updated_at'] ?? null) ? $x['updated_at'] : null];
}

/** Le corps de la boîte : [corps, erreur]. Le mot de passe vide garde celui de TF Buddy (s'il en a un). */
function btqCorpsMail(array $b, bool $configuree): array
{
    $actif = filter_var($b['active'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $t = static fn ($k, int $max = 190) => is_scalar($b[$k] ?? '') ? mb_substr(trim((string) ($b[$k] ?? '')), 0, $max) : '';
    $hote = $t('serveur'); $user = $t('utilisateur'); $de = $t('expediteur'); $nom = $t('nom', 120); $rep = $t('reponse');
    $mdp = is_string($b['motdepasse'] ?? null) ? $b['motdepasse'] : '';
    if (strlen($mdp) > 500) { return [null, 'un mot de passe plus court']; }
    $port = btqEntier($b['port'] ?? 465, 1, 65535);
    $ch = (string) ($b['chiffrement'] ?? 'smtps');
    if ($port === null) { return [null, 'un port de 1 à 65535']; }
    if (!isset(BTQ_CHIFFREMENTS[$ch])) { return [null, 'le chiffrement (SSL/TLS ou STARTTLS)']; }
    if ($hote !== '' && !preg_match('/^[A-Za-z0-9.-]+$/', $hote)) { return [null, 'un serveur SMTP valable (ex. smtp.exemple.be)']; }
    if ($de !== '' && filter_var($de, FILTER_VALIDATE_EMAIL) === false) { return [null, 'une adresse d’expédition valable']; }
    if ($rep !== '' && filter_var($rep, FILTER_VALIDATE_EMAIL) === false) { return [null, 'une adresse de réponse valable, ou rien']; }
    if ($actif && ($hote === '' || $user === '' || $de === '' || ($mdp === '' && !$configuree))) {
        return [null, 'le serveur, le nom d’utilisateur, ' . (!$configuree ? 'le mot de passe ' : '') . 'et l’adresse d’expédition'];
    }
    return [['enabled' => $actif ? 1 : 0, 'host' => $hote, 'port' => $port, 'encryption' => $ch, 'username' => $user, 'password' => $mdp,
        'from_email' => $de, 'from_name' => $nom, 'reply_to_email' => $rep], null];
}

/** Les fuseaux horaires proposés (04/12/2026, lot 4, confort 12) : toutes les zones IANA, comme le panel (le serveur de TF Buddy
 *  les accepte toutes), Europe d'abord ; l'écran les range par région. */
function btqFuseaux(): array
{
    $L = DateTimeZone::listIdentifiers();
    return array_values(array_merge(array_filter($L, static fn ($z) => str_starts_with($z, 'Europe/')), array_filter($L, static fn ($z) => !str_starts_with($z, 'Europe/'))));
}

/**
 * « Copier les détails pour le support » (04/12/2026, lot 4, confort 14) : le résumé que le panel TF Buddy fait copier
 * (webshop-payments.js) — magasin, environnement, référence, état, raison — et rien d'autre : jamais la réponse entière,
 * ni l'identifiant du compte, ni un lien. Une valeur qui n'a pas la forme d'un code (lettres, chiffres, _ . : -) devient « - ».
 * Seulement quand il y a quelque chose à reprendre (comme le panel, qui ne le montre que dans son bloc « reprise ») ; sinon null.
 */
function btqStripeSupport(array $x, int $shop): ?string
{
    $rec = is_array($x['recovery'] ?? null) ? $x['recovery'] : [];
    $sur = static fn ($v) => is_string($v) && preg_match('/^[a-zA-Z0-9_.:-]{1,160}$/', $v) ? $v : '-';
    $raison = (string) (is_string($x['disabled_reason'] ?? null) && $x['disabled_reason'] !== '' ? $x['disabled_reason'] : (is_string($rec['reason'] ?? null) ? $rec['reason'] : ''));
    $type = is_string($rec['kind'] ?? null) ? $rec['kind'] : '';
    // Le type déduit comme au panel quand TF Buddy ne le donne pas.
    if ($raison === 'stripe_creation_reconciliation_required') { $type = 'reconcile'; }
    elseif (in_array($raison, ['migration_required', 'stripe_not_configured', 'stripe_return_url_invalid'], true)) { $type = 'setup'; }
    if ($type === '' || $type === 'none') {
        if ($raison === 'stripe_platform_setup_required') { $type = 'setup'; }
        elseif ($raison === 'seller_data_missing') { $type = 'seller'; }
        elseif (!empty($x['account_id']) && ($raison !== '' || in_array($x['status'] ?? '', ['pending', 'restricted'], true))) { $type = 'account'; }
    }
    if (!in_array($type, ['setup', 'rejected', 'unknown', 'reconcile', 'account', 'seller'], true)) { return null; }
    return implode("\n", ['Magasin : ' . $shop, 'Environnement : ' . $sur($x['environment'] ?? null), 'Référence : ' . $sur($rec['reference'] ?? null),
        'État : ' . $type, 'Raison : ' . $sur($raison !== '' ? $raison : null)]);
}

/** L'état Stripe du magasin, tel que l'écran le montre. */
function btqStripeDe($d): array
{
    $x = btqDonnees($d) ?? [];
    $s = is_array($x['seller'] ?? null) ? $x['seller'] : [];
    $st = (string) ($x['status'] ?? '');
    $req = $x['requirements'] ?? null;
    $rec = is_array($x['recovery'] ?? null) ? $x['recovery'] : null;
    return ['vendeur' => ['nom' => pclTexte($s['name'] ?? ''), 'tva' => pclTexte($s['tax_number'] ?? ''), 'pays' => pclTexte($s['country'] ?? ''), 'email' => pclTexte($s['email'] ?? '')],
        'environnement' => ($x['environment'] ?? '') === 'live' ? 'live' : (($x['environment'] ?? '') === 'test' ? 'test' : null),
        'statut' => in_array($st, ['not_started', 'pending', 'ready', 'restricted'], true) ? $st : 'unavailable',
        'encaissement' => array_key_exists('charges_enabled', $x) ? (bool) $x['charges_enabled'] : null,
        'virements' => array_key_exists('payouts_enabled', $x) ? (bool) $x['payouts_enabled'] : null,
        'aCompleter' => is_array($req) ? $req !== [] && array_filter($req, static fn ($v) => $v !== [] && $v !== null && $v !== false) !== [] : !empty($req),
        'peutConnecter' => !empty($x['can_onboard']), 'peutActualiser' => !empty($x['can_refresh']), 'compte' => !empty($x['account_id']),
        'caisseEnLigne' => !empty($x['checkout_enabled']),
        'raison' => is_string($x['disabled_reason'] ?? null) && $x['disabled_reason'] !== '' ? (BTQ_STRIPE_RAISONS[$x['disabled_reason']] ?? pclTexte($x['disabled_reason'])) : null,
        'reprise' => $rec === null ? null : ['type' => pclTexte($rec['kind'] ?? ''), 'raison' => BTQ_STRIPE_RAISONS[(string) ($rec['reason'] ?? '')] ?? pclTexte($rec['reason'] ?? ''),
            'reference' => pclTexte($rec['reference'] ?? '')]];
}

/** L'adresse que TF Buddy rend pour aller chez Stripe : https, chez Stripe seulement (les hôtes admis) ; sinon null. */
function btqStripeUrl($u, array $hotes = BTQ_STRIPE_HOTES): ?string
{
    if (!is_string($u) || strlen($u) > 2000) { return null; }
    $p = parse_url($u);
    return is_array($p) && ($p['scheme'] ?? '') === 'https' && in_array(strtolower((string) ($p['host'] ?? '')), $hotes, true) && !isset($p['user']) && !isset($p['port']) ? $u : null;
}

/** L'adresse de retour de Stripe : le dashboard du magasin, onglet Paiements (l'hôte de la requête, contrôlé). */
function btqRetour(int $shop, string $etape): ?string
{
    $hote = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if (preg_match('/^[A-Za-z0-9.-]+(:\d+)?$/', $hote) !== 1) { return null; }
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    return ($https ? 'https' : 'http') . '://' . $hote . '/dashboard/?' . http_build_query(['shop' => $shop, 'vue' => 'boutique', 'bo' => 'paiements', 'stripe' => $etape]);
}

/** Les demandes de zone de livraison. */
function btqDemandesDe($d): array
{
    $x = btqDonnees($d) ?? [];
    $L = is_array($x['items'] ?? null) ? $x['items'] : (array_is_list($x) ? $x : []);
    $o = [];
    foreach ($L as $r) {
        if (!is_array($r) || (int) ($r['id'] ?? 0) < 1) { continue; }
        $st = (string) ($r['management_status'] ?? 'new');
        $o[] = ['id' => (int) $r['id'], 'cp' => pclTexte($r['postal_code'] ?? ''), 'ville' => pclTexte($r['city'] ?? ''), 'societe' => pclTexte($r['company'] ?? ''),
            'personnes' => is_numeric($r['headcount'] ?? null) ? (int) $r['headcount'] : null, 'email' => pclTexte($r['email'] ?? ''),
            'mail' => in_array($r['notification_status'] ?? '', ['sent', 'failed', 'pending'], true) ? $r['notification_status'] : null,
            'statut' => isset(BTQ_STATUTS[$st]) ? $st : 'new', 'recue' => is_string($r['created_at'] ?? null) ? substr($r['created_at'], 0, 16) : null];
    }
    usort($o, static fn ($a, $b) => strcmp((string) $b['recue'], (string) $a['recue']) ?: $b['id'] <=> $a['id']);
    return $o;
}

/* ── Les appels ─────────────────────────────────────────────────────────────────────────────── */

/**
 * Un appel avec le compte du magasin, lui seul : null sans lui. Une écriture restée sans réponse (code 0) est marquée
 * « incertaine » (04/12/2026, audit de reprise F) : elle a pu passer, elle n'est jamais rejouée, btqEchec dit de relire.
 */
function btqMagasin(string $m, string $chemin, ?array $corps = null, int $timeout = 30): ?array
{
    $r = tfaMagasin($m, $chemin, $corps, $timeout);
    return $r !== null && $m !== 'GET' && (int) $r['code'] === 0 ? $r + ['incertain' => true] : $r;
}
function btqChemin(int $shop, string $s): string { return '/panel/shops/' . $shop . '/' . $s; }
function btqOk(?array $r): bool { return tfaOk($r); }
function btqSansMagasin(string $quoi): array
{
    return tfaRefusMagasin('TF Buddy n’ouvre ' . $quoi . ' qu’au compte du magasin : connectez-le (téléphone, PIN, code SMS).');
}
/** Le magasin que porte le jeton du magasin (lu sans vérifier, TF Buddy le vérifie) ; null s'il n'en dit rien. */
function btqShopDuJeton(): ?int { return tfaDuJeton(['shop', 'id_shop', 'shop_id'], false); }
/** Le compte du magasin, et le bon (TF Buddy ne compare pas toujours le magasin au jeton) : null si c’est lui ; le refus sinon. */
function btqBonMagasin(int $shop, string $quoi): ?array
{
    if (!tfaAvecMagasin()) { return btqSansMagasin($quoi); }
    $s = btqShopDuJeton();
    // Un jeton de magasin dit toujours son magasin (`id_shop` ; TFB-Panel services/AuthService.php:58 refuse une session
    // dont le jeton ne porte pas le magasin) : un jeton muet est refusé, comme celui d'un autre magasin (05/12/2026, audit
    // complet, part 9, B9).
    if ($s === null) { return tfaRefusMagasin('Le compte TF Buddy connecté ne dit pas son magasin : reconnectez celui de ce magasin.'); }
    if ($s !== $shop) { return tfaRefusMagasin('Le compte TF Buddy connecté est celui d’un autre magasin : connectez celui de ce magasin.'); }
    return null;
}
/** Le refus de TF Buddy, dit en clair. Le corps envoyé (avec un mot de passe) n'y figure jamais. */
function btqEchec(array $r, string $quoi, string $lire = ''): array
{
    $c = is_array($r['corps'] ?? null) ? $r['corps'] : [];
    $code = (int) ($r['code'] ?? 0);
    if (!empty($r['incertain'])) {
        http_response_code(504);
        return ['ok' => false, 'incertain' => true, 'relire' => true, 'error' => 'TF Buddy n’a pas répondu pour ' . $quoi . ' : issue incertaine, relisez avant de recommencer.'];
    }
    if ($code === 401 || $code === 403 || ($code === 404 && strtoupper(pclTexte($c['description'] ?? '')) === 'ORDER_NOT_FOUND')) {
        $x = btqSansMagasin($lire !== '' ? $lire : $quoi);
        return $x + ['magasinExpire' => $code === 401];
    }
    $nom = pclTexte($c['description'] ?? $c['reason'] ?? $c['code'] ?? '');
    $err = is_array($c['errors'] ?? null) ? $c['errors'] : [];
    if (strtoupper($nom) === 'WEBSHOP_PICKUP_SLOT_IN_USE') {
        $p = array_values(array_filter(array_map(static fn ($v) => is_scalar($v) ? pclTexte($v) : '', (array) ($err['products'] ?? []))));
        http_response_code(409);
        return ['ok' => false, 'error' => 'TF Buddy refuse ' . $quoi . ' : le créneau ' . pclTexte($err['slot_label'] ?? '') . ' sert aux restrictions de retrait de ' . (implode(', ', $p) ?: 'produits') . '. Modifiez ou supprimez d’abord ces restrictions.'];
    }
    $champ = is_string($err['field'] ?? null) ? $err['field'] : (is_string($c['field'] ?? null) ? $c['field'] : '');
    http_response_code($code === 409 ? 409 : ($code >= 400 && $code < 500 ? 422 : 502));
    $dit = BTQ_ERREURS[strtoupper($nom)] ?? BTQ_STRIPE_RAISONS[$nom] ?? null;
    return ['ok' => false, 'error' => 'TF Buddy refuse ' . $quoi . ' : ' . ($dit ?? ($code === 0 ? 'TF Buddy ne répond pas' : ($nom !== '' && $code >= 400 && $code < 500 ? mb_substr($nom, 0, 120) : 'HTTP ' . $code)))
        . ($champ !== '' && $dit === null ? ' (champ ' . mb_substr($champ, 0, 40) . ')' : '') . '.'];
}

/* ── Les lectures ─────────────────────────────────────────────────────────────────────────────── */

/** GET /dashboard/boutique/reglages : horaires, créneaux, exceptions, restrictions, réductions par jour, boîte e-mail. */
function ep_boutique_reglages(int $shop): array
{
    $r = btqMagasin('GET', btqChemin($shop, 'webshop-settings'));
    if ($r === null) { return btqSansMagasin('les réglages de la boutique en ligne'); }
    if (!btqOk($r)) { return btqEchec($r, 'les réglages de la boutique en ligne', 'les réglages de la boutique en ligne'); }
    $x = btqDonnees($r['corps']) ?? [];
    $s = is_array($x['settings'] ?? null) ? $x['settings'] : [];
    $slots = is_array($x['slots'] ?? null) ? $x['slots'] : [];
    $exc = array_map('btqExceptionDe', array_values(array_filter(is_array($x['exceptions'] ?? null) ? $x['exceptions'] : [], 'is_array')));
    usort($exc, static fn ($a, $b) => strcmp($a['date'], $b['date']));
    $pc = $x['pickup_cutoffs'] ?? null;
    if (!is_array($pc)) { $q = btqMagasin('GET', btqChemin($shop, 'webshop-pickup-cutoffs')); $pc = btqOk($q) ? $q['corps'] : null; }
    $rem = btqMagasin('GET', btqChemin($shop, 'webshop-weekday-discounts'));
    $mail = btqMagasin('GET', btqChemin($shop, 'webshop-mail-settings'));
    $zone = is_string($s['timezone'] ?? null) && in_array($s['timezone'], DateTimeZone::listIdentifiers(), true) ? $s['timezone'] : null;
    return ['ok' => true, 'magasin' => true, 'configure' => $s !== [], 'fuseau' => $zone ?? 'Europe/Brussels', 'fuseauLu' => $zone !== null,
        // Toutes les zones que TF Buddy accepte (04/12/2026, lot 4, confort 12 : un magasin hors d'Europe), Europe d'abord.
        'fuseaux' => btqFuseaux(),
        'retrait' => btqModeDe($s, $slots, 'collect'), 'livraison' => btqModeDe($s, $slots, 'delivery'), 'exceptions' => $exc,
        'restrictions' => is_array($pc) ? btqRestrictionsDe($pc) : null,
        'remises' => btqOk($rem) ? btqRemisesDe($rem['corps']) : null,
        'mail' => btqOk($mail) ? btqMailDe($mail['corps']) : null, 'chiffrements' => array_map(static fn ($k, $v) => ['cle' => $k, 'nom' => $v], array_keys(BTQ_CHIFFREMENTS), BTQ_CHIFFREMENTS)];
}

/** GET /dashboard/boutique/paiements : l'état Stripe. */
function ep_boutique_paiements(int $shop): array
{
    $r = btqMagasin('GET', btqChemin($shop, 'webshop-stripe/status'));
    if ($r === null) { return btqSansMagasin('les paiements de la boutique en ligne'); }
    if (!btqOk($r)) { return btqEchec($r, 'l’état des paiements', 'les paiements de la boutique en ligne'); }
    return ['ok' => true, 'magasin' => true] + btqStripeDe($r['corps']) + ['support' => btqStripeSupport(btqDonnees($r['corps']) ?? [], $shop)];
}

/* ── Les écritures ─────────────────────────────────────────────────────────────────────────────── */

/** Un PUT des réglages (un bloc à la fois), puis le réglage relu par l'écran. */
function btqReglages(int $shop, array $corps, string $quoi): array
{
    $w = btqMagasin('PUT', btqChemin($shop, 'webshop-settings'), $corps);
    if ($w === null) { return btqSansMagasin('les réglages de la boutique en ligne'); }
    if (!btqOk($w)) { return btqEchec($w, $quoi); }
    // « Enregistré dans TF Buddy : la livraison. » : l'accord ne dépend plus du bloc (05/12/2026, audit complet, part 8, B9).
    return ['ok' => true, 'texte' => 'Enregistré dans TF Buddy : ' . $quoi . '.'];
}

function wr_boutique_mode(array $b, int $shop): array
{
    $m = (string) ($b['mode'] ?? '');
    [$corps, $err] = btqCorpsMode($b, $m);
    if ($corps === null) { http_response_code(400); return ['ok' => false, 'error' => 'Il manque ' . $err . '.']; }
    return btqReglages($shop, $corps, BTQ_MODES[$m]);
}

function wr_boutique_fuseau(array $b, int $shop): array
{
    $z = is_string($b['fuseau'] ?? null) ? $b['fuseau'] : '';
    if (!in_array($z, DateTimeZone::listIdentifiers(), true)) { http_response_code(400); return ['ok' => false, 'error' => 'Il manque un fuseau horaire valable.']; }
    return btqReglages($shop, ['scope' => 'timezone', 'settings' => ['timezone' => $z], 'slots' => new stdClass()], 'le fuseau horaire');
}

function wr_boutique_exceptions(array $b, int $shop): array
{
    [$corps, $err] = btqCorpsExceptions($b['exceptions'] ?? null);
    if ($corps === null) { http_response_code(400); return ['ok' => false, 'error' => 'Il faut ' . $err . '.']; }
    return btqReglages($shop, $corps, 'les exceptions par date');
}

function wr_boutique_remises(array $b, int $shop): array
{
    [$corps, $err] = btqCorpsRemises($b['remises'] ?? null);
    if ($corps === null) { http_response_code(400); return ['ok' => false, 'error' => 'Il faut ' . $err . '.']; }
    $w = btqMagasin('PUT', btqChemin($shop, 'webshop-weekday-discounts'), $corps);
    if ($w === null) { return btqSansMagasin('les réglages de la boutique en ligne'); }
    if (!btqOk($w)) { return btqEchec($w, 'les réductions par jour'); }
    return ['ok' => true, 'texte' => 'Les réductions par jour : enregistrées dans TF Buddy.', 'remises' => btqRemisesDe($w['corps'] ?? null)];
}

/** POST /dashboard/boutique/restriction {id?, type, cible, heure, creneau} : ajouter ou modifier, la liste relue avant. */
function wr_boutique_restriction(array $b, int $shop): array
{
    $l = btqMagasin('GET', btqChemin($shop, 'webshop-pickup-cutoffs'));
    if ($l === null) { return btqSansMagasin('les réglages de la boutique en ligne'); }
    if (!btqOk($l)) { return btqEchec($l, 'les restrictions de retrait'); }
    $connu = btqRestrictionsDe($l['corps']);
    [$corps, $err] = btqCorpsRestriction($b, $connu);
    if ($corps === null) { http_response_code(400); return ['ok' => false, 'error' => 'Il faut ' . $err . '.']; }
    $id = btqEntier($b['id'] ?? null, 1, PHP_INT_MAX >> 1);
    if (($b['id'] ?? null) !== null && ($b['id'] ?? '') !== '' && ($id === null || !in_array($id, array_column($connu['liste'], 'id'), true))) {
        http_response_code(404); return ['ok' => false, 'error' => 'Cette restriction n’existe plus : relisez la liste.'];
    }
    $w = btqMagasin($id ? 'PUT' : 'POST', btqChemin($shop, 'webshop-pickup-cutoffs' . ($id ? '/' . $id : '')), $corps);
    if ($w === null) { return btqSansMagasin('les réglages de la boutique en ligne'); }
    if (!btqOk($w)) { return btqEchec($w, 'la restriction de retrait'); }
    $x = btqDonnees($w['corps'] ?? null);
    return ['ok' => true, 'texte' => 'Restriction de retrait enregistrée.', 'restrictions' => is_array($x) && isset($x['restrictions']) ? btqRestrictionsDe($x) : null];
}

/** POST /dashboard/boutique/restriction/supprimer {id}. TF Buddy répond parfois `{deleted: true}` sans enveloppe. */
function wr_boutique_restriction_supprimer(array $b, int $shop): array
{
    $id = btqEntier($b['id'] ?? null, 1, PHP_INT_MAX >> 1);
    if ($id === null) { http_response_code(400); return ['ok' => false, 'error' => 'Il manque la restriction.']; }
    $w = btqMagasin('DELETE', btqChemin($shop, 'webshop-pickup-cutoffs/' . $id));
    if ($w === null) { return btqSansMagasin('les réglages de la boutique en ligne'); }
    $c = is_array($w['corps'] ?? null) ? $w['corps'] : [];
    $supprime = ($c['deleted'] ?? ($c['data']['deleted'] ?? null)) === true || (int) $w['code'] === 200 || (int) $w['code'] === 204;
    if (!$supprime) { return btqEchec($w, 'la suppression de la restriction'); }
    return ['ok' => true, 'id' => $id, 'texte' => 'Restriction de retrait supprimée.'];
}

/** POST /dashboard/boutique/mail {…, motdepasse} : le mot de passe ne fait que passer vers TF Buddy. */
function wr_boutique_mail(array $b, int $shop): array
{
    $l = btqMagasin('GET', btqChemin($shop, 'webshop-mail-settings'));
    if ($l === null) { return btqSansMagasin('les réglages de la boutique en ligne'); }
    if (!btqOk($l)) { return btqEchec($l, 'la boîte e-mail'); }
    [$corps, $err] = btqCorpsMail($b, btqMailDe($l['corps'])['configuree']);
    if ($corps === null) { http_response_code(400); return ['ok' => false, 'error' => 'Il faut ' . $err . '.']; }
    $w = btqMagasin('PUT', btqChemin($shop, 'webshop-mail-settings'), $corps);
    unset($corps['password']);
    if ($w === null) { return btqSansMagasin('les réglages de la boutique en ligne'); }
    if (!btqOk($w)) { return btqEchec($w, 'la boîte e-mail'); }
    return ['ok' => true, 'texte' => 'La boîte e-mail du magasin : enregistrée dans TF Buddy.', 'mail' => btqMailDe($w['corps'] ?? null)];
}

/** POST /dashboard/boutique/mail/test : TF Buddy envoie un e-mail de test à l'adresse d'expédition. */
function wr_boutique_mail_test(int $shop): array
{
    $w = btqMagasin('POST', btqChemin($shop, 'webshop-mail-settings'), []);   // le panel envoie un corps vide
    if ($w === null) { return btqSansMagasin('les réglages de la boutique en ligne'); }
    if (!btqOk($w)) {
        $x = btqEchec($w, 'l’e-mail de test');
        // Sans réponse, l'issue reste incertaine : le message de btqEchec est gardé (05/12/2026, audit complet, part 8, B11).
        if (empty($x['refus']) && empty($x['incertain'])) { $x['error'] = 'L’e-mail de test n’est pas parti : vérifiez le serveur, le port, le chiffrement, le nom d’utilisateur et le mot de passe SMTP.'; }
        return $x;
    }
    return ['ok' => true, 'texte' => 'Un e-mail de test a été envoyé à l’adresse d’expédition.'];
}

/** POST /dashboard/boutique/stripe {action: actualiser | connecter, confirme, relance}. */
function wr_boutique_stripe(array $b, int $shop): array
{
    $a = (string) ($b['action'] ?? '');
    if ($a === 'actualiser') {
        $w = btqMagasin('POST', btqChemin($shop, 'webshop-stripe/refresh'), []);
        if ($w === null) { return btqSansMagasin('les paiements de la boutique en ligne'); }
        if (!btqOk($w)) { return btqEchec($w, 'l’actualisation du statut Stripe'); }
        return ['ok' => true, 'texte' => 'Statut relu chez Stripe.'] + btqStripeDe($w['corps'] ?? null) + ['support' => btqStripeSupport(btqDonnees($w['corps'] ?? null) ?? [], $shop)];
    }
    if ($a !== 'connecter') { http_response_code(400); return ['ok' => false, 'error' => 'Action inconnue.']; }
    if (($b['confirme'] ?? false) !== true) { http_response_code(400); return ['ok' => false, 'error' => 'Confirmez le vendeur avant de continuer vers Stripe.']; }
    $retour = btqRetour($shop, 'retour'); $rafraichir = btqRetour($shop, 'relancer');
    if ($retour === null || $rafraichir === null) { http_response_code(400); return ['ok' => false, 'error' => 'L’adresse du dashboard est illisible : rechargez la page.']; }
    $corps = ['confirm_seller' => true, 'return_url' => $retour, 'refresh_url' => $rafraichir];
    if (($b['relance'] ?? false) === true) { $corps['retry_confirmed'] = true; }
    $w = btqMagasin('POST', btqChemin($shop, 'webshop-stripe/onboarding'), $corps, 45);
    if ($w === null) { return btqSansMagasin('les paiements de la boutique en ligne'); }
    if (!btqOk($w)) { return btqEchec($w, 'la connexion à Stripe'); }
    $x = btqDonnees($w['corps'] ?? null) ?? [];
    $u = btqStripeUrl($x['url'] ?? null);
    if ($u === null) { http_response_code(502); return ['ok' => false, 'error' => 'TF Buddy n’a pas rendu une adresse de Stripe : rien n’est ouvert. Actualisez le statut.']; }
    return ['ok' => true, 'url' => $u, 'texte' => 'Ouverture du site sécurisé de Stripe…'];
}

/** Le statut d'une demande de livraison {id, statut}, dans TF Buddy : appelé par POST /dashboard/bureaux-dev/hors-zone/statut (bureaux_dev.php). */
function wr_boutique_demande(array $b, int $shop): array
{
    $id = btqEntier($b['id'] ?? null, 1, PHP_INT_MAX >> 1);
    $st = (string) ($b['statut'] ?? '');
    if ($id === null || !isset(BTQ_STATUTS[$st])) { http_response_code(400); return ['ok' => false, 'error' => 'Il manque la demande et son statut.']; }
    if (($refus = btqBonMagasin($shop, 'les demandes de livraison')) !== null) { return $refus; }
    $w = btqMagasin('PATCH', btqChemin($shop, 'webshop-delivery-interests/' . $id), ['management_status' => $st]);
    if ($w === null) { return btqSansMagasin('les demandes de livraison'); }
    // TF Buddy répond 503 pour une demande qui n'existe pas (OpenAPI : « CURRENT BUG ») : dit comme tel.
    if ((int) $w['code'] === 503) { http_response_code(404); return ['ok' => false, 'error' => 'TF Buddy ne trouve pas cette demande (ou ne répond pas) : relisez la liste.']; }
    if (!btqOk($w)) { return btqEchec($w, 'le statut de la demande'); }
    return ['ok' => true, 'id' => $id, 'statut' => $st, 'texte' => 'Statut enregistré : ' . mb_strtolower(BTQ_STATUTS[$st]) . '.'];
}

function btqRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/boutique/')) { return null; }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { http_response_code(503); return ['ok' => false, 'error' => 'TF Buddy n’est pas configuré au cockpit']; }
    $inconnue = static function (): array { http_response_code(404); return ['error' => 'route inconnue']; };
    // Le compte du magasin, et le bon (04/12/2026, audit de reprise F, E17) : TF Buddy ne compare pas toujours le magasin
    // au jeton ; un jeton d'un autre magasin est refusé avant tout appel, en lecture comme en écriture.
    if ($method === 'GET') {
        $shop = achShop();
        if ($shop <= 0) { return achMauvaisShop(); }
        if (($refus = btqBonMagasin($shop, 'la boutique en ligne')) !== null) { return $refus; }
        return match ($path) {
            '/dashboard/boutique/reglages' => ep_boutique_reglages($shop),
            '/dashboard/boutique/paiements' => ep_boutique_paiements($shop),
            // Produits (05/12/2026, panel/src/boutique_produits.php) : le tableau du webshop, « En vente ici ».
            '/dashboard/boutique/produits' => ep_boutique_produits($shop),
            default => $inconnue(),
        };
    }
    if ($method === 'POST') {
        $b = body();
        $shop = achShop($b);
        if ($shop <= 0) { return achMauvaisShop(); }
        if (($refus = btqBonMagasin($shop, 'la boutique en ligne')) !== null) { return $refus; }
        return match ($path) {
            '/dashboard/boutique/mode' => wr_boutique_mode($b, $shop),
            '/dashboard/boutique/fuseau' => wr_boutique_fuseau($b, $shop),
            '/dashboard/boutique/exceptions' => wr_boutique_exceptions($b, $shop),
            '/dashboard/boutique/remises' => wr_boutique_remises($b, $shop),
            '/dashboard/boutique/restriction' => wr_boutique_restriction($b, $shop),
            '/dashboard/boutique/restriction/supprimer' => wr_boutique_restriction_supprimer($b, $shop),
            '/dashboard/boutique/mail' => wr_boutique_mail($b, $shop),
            '/dashboard/boutique/mail/test' => wr_boutique_mail_test($shop),
            '/dashboard/boutique/stripe' => wr_boutique_stripe($b, $shop),
            '/dashboard/boutique/produits/vente' => wr_boutique_produit_vente($b, $shop),
            default => $inconnue(),
        };
    }
    return $inconnue();
}
