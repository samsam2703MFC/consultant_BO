<?php
declare(strict_types=1);

/**
 * Banc des captures du code (capturer-code.cjs) : la route GET /dashboard/marketing/qr-codes, par le vrai code
 * (panel/src/qr_magasin.php), sur la réputation telle que la production la rend (un fichier JSON de /marketing/avis).
 *   php banc_qr.php <reputation.json> <shop>
 */

final class Db { public static function config(): array { return []; } }
function erpCle(string $nom): string { return ''; }
function ep_reputation(): array { return json_decode((string) file_get_contents($GLOBALS['argv'][1]), true) ?: ['indispo' => true, 'raison' => 'banc : JSON illisible']; }

/** Depuis le 05/12/2026 la route lit la fiche d'un seul magasin (reputationFiche) : ici, sa ligne du même fichier. */
function reputationFiche(string $shopId): ?array
{
    $r = ep_reputation();
    if (!empty($r['indispo'])) { return ['indispo' => true, 'raison' => (string) ($r['raison'] ?? '')]; }
    foreach (($r['magasins'] ?? []) as $x) { if (is_array($x) && (string) ($x['id'] ?? '') === $shopId) { return $x; } }
    return null;
}

require __DIR__ . '/../../../src/qr_magasin.php';

$_GET = ['shop' => (string) ($argv[2] ?? '')];
echo json_encode(ep_dashboard_qr_codes(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
