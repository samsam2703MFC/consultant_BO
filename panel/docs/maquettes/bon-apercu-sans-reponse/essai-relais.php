<?php
// Essai du relais, de bout en bout (09/12/2026) : la vraie route cmRoute face à un « Marketing » qui accepte la
// connexion et ne répond jamais (une prise en écoute sur 127.0.0.1). Sans base : les clés d'erp_cles sont simulées.
// L'aperçu doit attendre 45 s et dire « n'a pas répondu à temps » ; le PUT du bon 25 s et « issue incertaine ».
// Lancer : php panel/docs/maquettes/bon-apercu-sans-reponse/essai-relais.php   (70 s)
declare(strict_types=1);
$muette = stream_socket_server('tcp://127.0.0.1:0');
$GLOBALS['marketing'] = 'http://' . stream_socket_get_name($muette, false) . '/marketing/api';
final class Db
{
    public static function rows(string $sql, array $a = []): array { return str_contains($sql, 'FROM erp_cles') ? [['cle' => 'erp_jeton_service', 'valeur' => 'jeton-de-l-essai'], ['cle' => 'mar_api_url', 'valeur' => $GLOBALS['marketing']]] : []; }
    public static function config(): array { return []; }
}
function accesMode(): string { return 'ouvert'; }
function accesIdentite(): ?array { return null; }
function body(): array { return ['title' => 'Noël 2026', 'langs' => ['fr'], 'products' => [4100015], 'descriptions' => true]; }
$racine = dirname(__DIR__, 4);
require $racine . '/shared/src/erp_cles.php';
require $racine . '/panel/src/catalogues_magasin.php';
ini_set('error_log', '/dev/null');
ob_start();
$_GET = ['shop' => '3', 'lang' => 'fr'];
$ko = 0;
foreach ([['POST', '/dashboard/catalogues/bon/apercu', 45, 'DEPENDENCY_UNAVAILABLE', 'Le Marketing n’a pas répondu à temps.'],
          ['PUT', '/dashboard/catalogues/bon', 25, 'ISSUE_INCERTAINE', 'Le Marketing n’a pas répondu : l’enregistrement a pu se faire. Relisez la page avant de recommencer.']] as [$m, $chemin, $attente, $code, $msg]) {
    $t = microtime(true);
    $r = cmRoute($m, $chemin);
    $s = microtime(true) - $t;
    $n = 0;
    while (($cx = @stream_socket_accept($muette, 0)) !== false) { $n++; $recu = (string) fread($cx, 400); fclose($cx); }
    $bon = abs($s - $attente) < 2 && http_response_code() === 502 && ($r['error']['code'] ?? '') === $code && ($r['error']['message'] ?? '') === $msg && $n === 1;
    $ko += $bon ? 0 : 1;
    fwrite(STDERR, sprintf("%s  %s %s : %.1f s, HTTP %d, %s, « %s », %d envoi(s) [%s]\n", $bon ? 'ok' : 'KO', $m, $chemin, $s, http_response_code(), $r['error']['code'] ?? '?', $r['error']['message'] ?? '?', $n, strtok($recu ?? '', "\r")));
}
exit($ko === 0 ? 0 : 1);
