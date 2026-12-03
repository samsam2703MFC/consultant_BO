<?php
declare(strict_types=1);

/**
 * Dashboard magasin › Marketing › QR codes (03/12/2026, maquette docs/maquettes/qr-codes-marketing validée : « A, une
 * langue, le siège ne prend pas ») : les trois liens qu'un magasin met en QR code — son webshop, sa fiche Google Maps,
 * « Laisser un avis » sur cette fiche. Les QR et les PNG (avec légende, QR seul) se font dans le navigateur.
 *
 *   GET /dashboard/marketing/qr-codes?shop=3   → {magasin, webshop: {url}, google: {maps, avis, note, nbAvis} | null, raison}
 *
 * Le webshop : l'adresse du webshop du réseau, réglable comme celle de TF Buddy (panel_api.php) — la clé `webshop_url`
 * d'erp_cles, puis `webshopUrl` de config/config.php, puis la variable WEBSHOP_URL, à défaut celle d'aujourd'hui — et le
 * magasin en `?shop={id}` (ou à la place de `{shop}` si l'adresse réglée le contient).
 * Maps et l'avis : la fiche Google du magasin, raccordée au Marketing, telle que la réputation la rend (ep_reputation :
 * placeId, url, note, avis) — aucune lecture directe des tables du Marketing. Une fiche absente se dit (`raison`).
 * Rien n'est gardé. La route est sous /dashboard (ACCES_FRANCHISE) : l'accès vérifie le magasin de la requête.
 */

/** L'adresse du webshop d'aujourd'hui, quand rien n'est réglé (même règle que l'adresse de TF Buddy, panel_api.php). */
const QRM_WEBSHOP_DEFAUT = 'https://webshop.atelierby.be';

/** L'adresse du webshop du réseau, sans le magasin. */
function qrmWebshopBase(): string
{
    $v = function_exists('erpCle') ? erpCle('webshop_url') : '';
    if ($v === '') { $v = trim((string) (Db::config()['webshopUrl'] ?? '')); }
    if ($v === '') { $v = trim((string) (getenv('WEBSHOP_URL') ?: '')); }
    if ($v === '' || !preg_match('#^https?://[^/\s?]+#i', $v)) { $v = QRM_WEBSHOP_DEFAUT; }
    return $v;
}

/** Le webshop d'un magasin : `{shop}` remplacé, sinon `shop={id}` ajouté à l'adresse (« ?» ou « & »). */
function qrmLienWebshop(string $base, string $shop): string
{
    if (str_contains($base, '{shop}')) { return str_replace('{shop}', rawurlencode($shop), $base); }
    if (!str_contains($base, '?') && !preg_match('#^https?://[^/]+/#i', $base)) { $base .= '/'; }
    return $base . (str_contains($base, '?') ? '&' : '?') . 'shop=' . rawurlencode($shop);
}

/**
 * Les liens Google d'une fiche (une ligne `magasins` de la réputation) : ['maps' => …, 'avis' => …], null sans placeId.
 * Maps : l'adresse de la fiche que Google rend (`?cid=`), sans ses paramètres de suivi ; à défaut, la recherche par
 * placeId. L'avis : la page « Laisser un avis » de la fiche.
 */
function qrmLiensGoogle(array $m): ?array
{
    $place = trim((string) ($m['placeId'] ?? ''));
    if ($place === '' || !preg_match('/^[A-Za-z0-9_-]{10,200}$/', $place)) { return null; }
    $cid = preg_match('/[?&]cid=(\d{1,25})(?:&|$)/', (string) ($m['url'] ?? ''), $x) ? $x[1] : '';
    $maps = $cid !== '' ? 'https://maps.google.com/?cid=' . $cid
        : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode((string) ($m['nom'] ?? 'Atelier by')) . '&query_place_id=' . $place;
    return ['maps' => $maps, 'avis' => 'https://search.google.com/local/writereview?placeid=' . $place];
}

function ep_dashboard_qr_codes(): array
{
    $shop = trim((string) ($_GET['shop'] ?? ''));
    if (!preg_match('/^\d{1,6}$/', $shop) || (int) $shop <= 0) { http_response_code(400); return ['error' => 'shop manquant']; }

    $r = function_exists('ep_reputation') ? ep_reputation() : ['indispo' => true, 'raison' => 'La réputation n’est pas chargée.'];
    $m = null;
    foreach (($r['magasins'] ?? []) as $x) { if (is_array($x) && (string) ($x['id'] ?? '') === $shop) { $m = $x; break; } }

    $google = null; $raison = null;
    if (!empty($r['indispo'])) { $raison = (string) ($r['raison'] ?? 'Les avis Google sont indisponibles.'); }
    elseif ($m === null) { $raison = 'Ce magasin n’est pas dans la liste des magasins ouverts.'; }
    elseif (($g = qrmLiensGoogle($m)) === null) { $raison = 'La fiche Google du magasin n’est pas raccordée (Marketing › Avis Google).'; }
    else { $google = $g + ['note' => isset($m['note']) ? (float) $m['note'] : null, 'nbAvis' => (int) ($m['avis'] ?? 0)]; }

    return [
        'magasin' => ['id' => $shop, 'nom' => $m !== null ? (string) ($m['nom'] ?? '') : '', 'ville' => $m !== null ? (string) ($m['ville'] ?? '') : ''],
        'webshop' => ['url' => qrmLienWebshop(qrmWebshopBase(), $shop)],
        'google' => $google,
        'raison' => $raison,
    ];
}
