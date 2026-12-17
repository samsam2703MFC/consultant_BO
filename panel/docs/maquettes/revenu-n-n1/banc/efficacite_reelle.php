<?php
declare(strict_types=1);
/*
 * Le VRAI `ep_rapports_efficacite` (panel/src/rapports_tfb.php) sur les VRAIES lectures de TF Buddy (outil de capture de
 * la maquette revenu-n-n1, 17/12/2026). La doublure de PanelApi ne fait que des GET, relayés à l'API de TF Buddy par le
 * proxy d'une session cloud (qui authentifie atelierby.tfbuddy.com) ; toute autre méthode est refusée. Rien n'est écrit.
 *   php -S 127.0.0.1:8932 panel/docs/maquettes/revenu-n-n1/banc/efficacite_reelle.php   (depuis la racine du dépôt)
 *   GET /?shop=3&du=2026-01&au=2026-12
 */
const RACINE_RN = __DIR__ . '/../../../../..';
const TFB_RN = 'https://atelierby.tfbuddy.com/api/v1';

final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static function configured(): bool { return true; }
    private static function lire(string $chemin, int $timeout = 40): ?array
    {
        $c = curl_init(TFB_RN . $chemin);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_CAINFO => '/root/.ccr/ca-bundle.crt']);
        $b = curl_exec($c); $code = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE); curl_close($c);
        if (!is_string($b) || $code !== 200) { return null; }
        $d = json_decode($b, true);
        return is_array($d) ? $d : null;
    }
    public static function getParallele(array $paths, int $front = 4, int $timeout = 25, bool $texte = false, bool $reessai = true): array { return array_map(fn ($p) => self::lire($p, $timeout), $paths); }
    public static function get(string $path, int $timeout = 25): ?array { return self::lire($path, $timeout); }
    public static function http(string $m, string $path, $corps = null, int $timeout = 25): array { return $m === 'GET' ? [($d = self::lire($path, $timeout)) === null ? 502 : 200, $d] : [405, null]; }
    public static function __callStatic($n, $a) { throw new RuntimeException('PanelApi::' . $n . ' : pas au banc (lecture seule)'); }
}

header('Content-Type: application/json; charset=utf-8');
require RACINE_RN . '/panel/src/clients_panel.php';
require RACINE_RN . '/panel/src/achats.php';
require RACINE_RN . '/panel/src/rapports_tfb.php';
echo json_encode(ep_rapports_efficacite((int) ($_GET['shop'] ?? 3)), JSON_UNESCAPED_UNICODE);
