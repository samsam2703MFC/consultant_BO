<?php
declare(strict_types=1);

/**
 * Dashboard magasin › Marketing › QR codes (03/12/2026, maquette docs/maquettes/qr-codes-marketing validée : « A, une
 * langue, le siège ne prend pas ») : les trois liens qu'un magasin met en QR code — son webshop, sa fiche Google Maps,
 * « Laisser un avis » sur cette fiche. Les QR et les PNG (avec légende, QR seul) se font dans le navigateur.
 *
 *   GET /dashboard/marketing/qr-codes?shop=3   → {magasin, webshop: {url}, google: {maps, avis, note, nbAvis} | null, raison}
 *   GET /dashboard/marketing/note-google?shop=3 → {note, avis, cible} : la « Note Google » du rail (05/12/2026)
 *
 * Le webshop : l'adresse du webshop du réseau, réglable comme celle de TF Buddy (panel_api.php) — la clé `webshop_url`
 * d'erp_cles, puis `webshopUrl` de config/config.php, puis la variable WEBSHOP_URL, à défaut celle d'aujourd'hui — et le
 * magasin en `?shop={id}` (ou à la place de `{shop}` si l'adresse réglée le contient).
 * Maps et l'avis : la fiche Google du magasin, raccordée au Marketing, telle que la réputation la rend pour CE magasin
 * (reputationFiche, shared/src/endpoints.php : placeId, url, note, avis) — aucune lecture directe des tables du Marketing.
 * Une fiche absente se dit (`raison`). Jusqu'au 05/12/2026 la route calculait la réputation de tout le réseau
 * (ep_reputation : 21 requêtes dont 5 écritures dans la table des connecteurs) pour n'en garder qu'une ligne ; la
 * réponse est restée la même à l'octet (décision 22 de l'audit complet).
 * Rien n'est gardé, rien n'est écrit. Les deux routes sont sous /dashboard (ACCES_FRANCHISE) : l'accès vérifie le
 * magasin de la requête, et chacune exige ce magasin (400 sans `shop`).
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

    $m = function_exists('reputationFiche') ? reputationFiche($shop) : ['indispo' => true, 'raison' => 'La réputation n’est pas chargée.'];

    $google = null; $raison = null;
    if (is_array($m) && !empty($m['indispo'])) { $raison = (string) ($m['raison'] ?? 'Les avis Google sont indisponibles.'); $m = null; }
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

/**
 * GET /dashboard/marketing/note-google?shop=3 — la « Note Google » du rail du dashboard, pour ce magasin seul
 * (05/12/2026, décision 22 : le rail lisait GET /marketing/avis, la réputation de tout le réseau, sur chaque page).
 * Rend ce que la carte affiche, rien d'autre : {note, avis, cible} — la note et le nombre d'avis de la fiche du magasin
 * (null et 0 sans fiche, ou si le magasin n'est pas ouvert), la note visée par le réseau. Tables de réputation absentes :
 * {indispo: true, raison, note: null, avis: 0, cible}. Trois lectures, aucune écriture, rien n'est gardé.
 */
function ep_dashboard_note_google(): array
{
    $shop = trim((string) ($_GET['shop'] ?? ''));
    if (!preg_match('/^\d{1,6}$/', $shop) || (int) $shop <= 0) { http_response_code(400); return ['error' => 'shop manquant']; }
    if (!function_exists('reputationFiche')) { http_response_code(503); return ['error' => 'la réputation n’est pas chargée']; }

    $m = reputationFiche($shop);
    $r = ['note' => isset($m['note']) ? (float) $m['note'] : null, 'avis' => (int) ($m['avis'] ?? 0), 'cible' => reputationCible()];
    if (is_array($m) && !empty($m['indispo'])) { $r = ['indispo' => true, 'raison' => (string) ($m['raison'] ?? '')] + $r; }
    return $r;
}
