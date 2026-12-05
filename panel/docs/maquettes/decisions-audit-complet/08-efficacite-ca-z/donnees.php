<?php
declare(strict_types=1);
/*
 * Décision 08 de l'audit complet du 05/12/2026 : le serveur de l'Efficacité des ventes (outil de capture).
 * Le VRAI `ep_rapports_efficacite` (panel/src/rapports_tfb.php) devant un TF Buddy remplacé par une doublure : le
 * `monthly-summary` du banc (bancRptMoisVentes et bancRptResume de rapports_sim.php, montants FICTIFS), rendu cohérent
 * comme le vrai TF Buddy : `total_sales` est le CA après corrections, le Z (`sales_before_corrections`) vaut ce CA moins
 * l'effet net des corrections, et la TVA est « TTC × taux ». Au banc, les deux CA sont tirés chacun de son côté (novembre
 * 2026 : 68 043 € d'un côté, 77 481 € de l'autre), ce qui ne se voit jamais en vrai.
 *   ?du=AAAA-MM&au=AAAA-MM            la réponse d'aujourd'hui
 *   ?du=…&au=…&regle=z               la règle proposée : le même code, les lignes de REGLE_Z changées (rien n'est écrit
 *                                    dans le dépôt : la copie changée vit dans le dossier temporaire)
 *   ?brut=AAAA-MM                    le mois de la doublure, tel que TF Buddy le rendrait
 * Aucun réseau, aucune base. Lancer (depuis la racine du dépôt) :
 *   TMPDIR=<dossier> php -S 127.0.0.1:8931 panel/docs/maquettes/decisions-audit-complet/08-efficacite-ca-z/donnees.php
 */
const RACINE_P08 = __DIR__ . '/../../../../..';
require RACINE_P08 . '/panel/docs/maquettes/clients-panel/banc/rapports_sim.php';   // le générateur des mois du banc

/** Un mois de `monthly-summary`, cohérent : le CA après corrections, le Z, les corrections, la TVA « TTC × taux ». */
function p08Mois(string $mo): array
{
    $V = bancRptMoisVentes($mo); $C = bancRptResume($mo, 26.0);
    $part = $mo === date('Y-m') ? max(1, (int) date('j')) / (int) date('t') : 1.0;   // le mois en cours, au prorata comme les ventes
    $apres = (float) $V['total_sales'];
    $creees = round((float) $C['corrections_created'] * $part, 2); $annul = round((float) $C['corrections_cancelled_reversals'] * $part, 2);
    $effet = round($creees + $annul, 2); $avant = round($apres - $effet, 2);
    $tva = static fn (float $x): float => round($x * 0.06, 2);
    $f = ['gross' => [], 'tax' => [], 'net' => []];
    foreach (['sales_before_corrections' => $avant, 'corrections_created' => $creees, 'corrections_cancelled_reversals' => $annul, 'corrections_net_effect' => $effet, 'sales_after_corrections' => $apres] as $k => $v) {
        $f['gross'][$k] = $v; $f['tax'][$k] = $tva($v); $f['net'][$k] = round($v - $tva($v), 2);
    }
    return array_merge($V, ['total_tax' => $tva($apres), 'sales_before_corrections' => $avant, 'corrections_created' => $creees, 'corrections_cancelled_reversals' => $annul,
        'corrections_net_effect' => $effet, 'sales_after_corrections' => $apres, 'correction_financials' => $f]);
}

/** La doublure de TF Buddy : `GET /shops/3/statistics/monthly-summary?date_from&date_to`, rien d'autre. */
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static function configured(): bool { return true; }
    public static function lire(string $chemin): ?array
    {
        $u = parse_url($chemin); parse_str($u['query'] ?? '', $Q);
        if (($u['path'] ?? '') !== '/shops/3/statistics/monthly-summary') { return null; }
        $mo = (string) ($Q['date_from'] ?? date('Y-m')); $fin = min((string) ($Q['date_to'] ?? $mo), date('Y-m'));
        $L = [];
        for ($x = $mo, $i = 0; $x <= $fin && $i < 60; $x = (new DateTimeImmutable($x . '-01'))->modify('+1 month')->format('Y-m'), $i++) { $L[] = p08Mois($x); }
        return ['success' => true, 'data' => $L];
    }
    public static function getParallele(array $paths, int $front = 4, int $timeout = 25, bool $texte = false, bool $reessai = true): array { return array_map([self::class, 'lire'], $paths); }
    public static function get(string $path, int $timeout = 25): ?array { return self::lire($path); }
}

/**
 * La règle proposée, dans rptMoisVentes : le CA du mois est le Z (`sales_before_corrections`, le lecteur resZ des autres
 * écrans) ; sans lui, le CA après corrections. La TVA de TF Buddy (« TTC × taux », sur le CA après corrections) est
 * ramenée au vrai taux, puis au CA retenu. Le panier du mois est ce CA ÷ les tickets, comme celui du total.
 */
const REGLE_Z = [
    ["    \$ca = rptM(\$r['total_sales'] ?? null) ?? 0.0; \$b2b = rptM(\$r['b2b_total_sales'] ?? null) ?? 0.0;\n",
     "    \$apres = rptM(\$r['total_sales'] ?? null) ?? 0.0; \$b2b = rptM(\$r['b2b_total_sales'] ?? null) ?? 0.0;\n"
     . "    \$f = is_array(\$r['correction_financials'] ?? null) ? \$r['correction_financials'] : [];\n"
     . "    \$z = rptM(\$f['gross']['sales_before_corrections'] ?? \$r['sales_before_corrections'] ?? null);\n"
     . "    \$ca = \$z !== null && \$z > 0 ? \$z : \$apres; \$tk = (int) (\$r['transactions_count'] ?? 0);\n"],
    ["'tva' => \$ca > 0 && \$tvaTfb > 0 ? round(\$tvaTfb * \$ca / (\$ca + \$tvaTfb), 2) : \$tvaTfb,",
     "'tva' => \$apres > 0 && \$tvaTfb > 0 ? round(\$tvaTfb * \$ca / (\$apres + \$tvaTfb), 2) : \$tvaTfb,"],
    ["'panier' => rptM(\$r['avg_ticket_value'] ?? null),",
     "'panier' => \$tk > 0 ? round(\$ca / \$tk, 2) : rptM(\$r['avg_ticket_value'] ?? null),"],
];

header('Content-Type: application/json; charset=utf-8');
if (isset($_GET['brut'])) { echo json_encode(p08Mois((string) $_GET['brut']), JSON_UNESCAPED_UNICODE); return; }
require RACINE_P08 . '/panel/src/clients_panel.php';
require RACINE_P08 . '/panel/src/achats.php';
if (($_GET['regle'] ?? '') === 'z') {
    $src = (string) file_get_contents(RACINE_P08 . '/panel/src/rapports_tfb.php');
    foreach (REGLE_Z as [$a, $b]) {
        if (substr_count($src, $a) !== 1) { http_response_code(500); echo json_encode(['error' => 'rapports_tfb.php a changé : la ligne « ' . trim($a) . ' » ne s’y trouve plus une seule fois']); return; }
        $src = str_replace($a, $b, $src);
    }
    $src = str_replace('__DIR__', var_export(realpath(RACINE_P08 . '/panel/src'), true), $src);
    $copie = sys_get_temp_dir() . '/p08-rapports_tfb-' . getmypid() . '.php';
    file_put_contents($copie, $src);
    try { require $copie; } finally { @unlink($copie); }
} else {
    require RACINE_P08 . '/panel/src/rapports_tfb.php';
}
echo json_encode(ep_rapports_efficacite(3), JSON_UNESCAPED_UNICODE);
