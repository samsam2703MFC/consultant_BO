<?php
declare(strict_types=1);
/* Le banc du Spécialiste vente (04/12/2026) : ce que partagent le routeur (banc_agent.php) et le semis (semer_agent.php).
 * Le vrai serveur — la boîte (src/boite_mail.php, bmRoute : le verrou, l'envoi depuis la boîte, la lecture de la réception)
 * et le poste (src/offres_agent.php) — sur une base de TEST et une boîte LOCALE (un Dovecot, un SMTP qui garde ce qu'on lui
 * envoie), devant les offres simulées du banc (../clients-panel/banc/offres_sim.php, semer.php). Le magasin 3, Gosselies.
 * Rien ne sort de la machine : l'e-mail va au SMTP local, le SMS au journal du banc (banc-agent-sms.json, sys_get_temp_dir),
 * l'IA est une doublure (elle prépare la réponse d'un client qui accepte, ou demande ce qui manque). Données FICTIVES.
 *   COCKPIT_DB_NAME=…test… COCKPIT_DB_USER=… COCKPIT_DB_PASSWORD=… [COCKPIT_DB_HOST=… COCKPIT_DB_PORT=…]
 *   BANC_IMAP=127.0.0.1:1143:aucune BANC_SMTP=127.0.0.1:2525:aucune BANC_USER=… BANC_PASS=…   */
date_default_timezone_set('Europe/Brussels');
if (!defined('RACINE')) { define('RACINE', dirname(__DIR__, 4)); }
if (!str_contains((string) getenv('COCKPIT_DB_NAME'), 'test') || !preg_match('/^(127\.0\.0\.1|localhost):/', (string) getenv('BANC_IMAP'))
    || !preg_match('/^(127\.0\.0\.1|localhost):/', (string) getenv('BANC_SMTP')) || (string) getenv('BANC_USER') === '' || (string) getenv('BANC_PASS') === '') {
    if (PHP_SAPI !== 'cli') { http_response_code(500); header('Content-Type: text/plain; charset=utf-8'); }
    exit("Le banc du Spécialiste vente demande une base de TEST (COCKPIT_DB_NAME contenant « test ») et une boîte locale (BANC_IMAP, BANC_SMTP sur 127.0.0.1, BANC_USER, BANC_PASS).\n");
}
require_once RACINE . '/shared/src/Db.php';
require_once RACINE . '/panel/docs/maquettes/clients-panel/banc/offres_sim.php';

function setting(string $k, $d = null) { $r = Db::row('SELECT value FROM ceo_app_setting WHERE `key` = ?', [$k]); return $r ? json_decode((string) $r['value'], true) : $d; }
/** Les clés du banc : la boîte du magasin 3 (locale) et une clé d'IA factice (l'IA est une doublure, ci-dessous). */
function erpCle(string $k): string
{
    return ['pil_boite_3_adresse' => (string) getenv('BANC_USER'), 'pil_boite_3_mot_de_passe' => (string) getenv('BANC_PASS'), 'pil_boite_3_imap' => (string) getenv('BANC_IMAP'),
        'pil_boite_3_smtp' => (string) getenv('BANC_SMTP'), 'pil_boite_3_nom' => 'L’Atelier By Gosselies', 'anthropic_api_key' => 'cle-du-banc'][$k] ?? '';
}
function erpCleEcrire(...$a): void {}
function journalAdd(string $a, string $k, ?string $p, string $m, ?string $ts = null): void { error_log('journal : ' . $m); }
function accesNomMagasin(string $s): string { return 'Gosselies'; }
function accesFreine(string $c): bool { return false; }
function accesEchec(string $c): void {}
function body(): array { static $b = null; if ($b === null) { $b = json_decode(file_get_contents('php://input') ?: '[]', true) ?: []; } return $b; }
/** Le magasin de la session : le 3 seul. */
function cmBoutique(): array
{
    if ((string) ($_GET['shop'] ?? '') === '3') { return [3, null]; }
    http_response_code(403);
    return [0, ['error' => 'Ce magasin n’est pas le vôtre (banc : magasin 3).']];
}
/** TF Buddy : les offres simulées (offres_sim.php) ; le PDF d'une offre, un PDF minimal. */
final class ErpApi
{
    public static ?string $lastError = null;
    public static function disponible(): bool { return true; }
    public static function sondeGet(string $p): array { $x = bancOffErp('GET', $p, null); return $x !== null ? ['code' => $x[0], 'corps' => $x[1], 'erreur' => $x[0] >= 300 ? 'HTTP ' . $x[0] : null] : ['code' => 404, 'corps' => null, 'erreur' => 'banc']; }
    public static function ecrire(string $m, string $p, ?array $b = null): array { $x = bancOffErp($m, $p, $b); return $x !== null ? ['code' => $x[0], 'corps' => $x[1], 'erreur' => $x[0] >= 300 ? 'HTTP ' . $x[0] : null] : ['code' => 200, 'corps' => ['id' => 5], 'erreur' => null]; }
    public static function brut(string $p): array { return ['code' => 200, 'corps' => "%PDF-1.4\n% offre du banc " . $p . "\n%%EOF", 'erreur' => null]; }
}
/** Le fournisseur SMS du banc : il garde ce qu'on lui envoie (shared/src/sms.php le prend pour SMSAPI). */
final class MdSms
{
    public static $dernier = null;
    public static function configured(): bool { return true; }
    public static function envoyer(string $num, string $texte, string $from): array
    {
        $f = sys_get_temp_dir() . '/banc-agent-sms.json';
        $L = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
        $L[] = ['a' => $num, 'de' => $from, 'texte' => $texte, 'le' => date('c')];
        file_put_contents($f, json_encode($L, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        return [true, 'banc' . count($L)];
    }
}
require_once RACINE . '/shared/src/sms.php';
require_once RACINE . '/panel/src/offres_client.php';
require_once RACINE . '/panel/src/boite_mail.php';
require_once RACINE . '/shared/src/anthropic.php';

/** L'IA du banc : un client qui accepte reçoit la réponse de la maquette ; sinon, une réponse à compléter. */
Anthropic::$transport = static function (array $corps): array {
    $txt = (string) ($corps['messages'][0]['content'][0]['text'] ?? '');
    $oui = str_contains($txt, 'bon pour nous');
    $j = $oui ? ['resume' => 'C’est bon pour nous. Faut-il payer un acompte ?', 'demande' => 'accepte', 'accepte' => true, 'garde' => '',
        'reponse' => "Bonjour Monsieur Delvaux,\n\nMerci pour votre accord. Oui : un acompte de 30 % (47,28 €) est demandé à la commande, le solde à la livraison.\nNous livrons le jeudi 10/12 à 12:00, chaussée de Charleroi 112.\n\nBonne journée,\nL’Atelier By Gosselies"]
        : ['resume' => 'Il demande si l’on peut livrer plus tôt', 'demande' => 'question', 'accepte' => false, 'garde' => 'incertain',
            'reponse' => "Bonjour,\n\nMerci pour votre message. [à compléter : l’heure de livraison possible]\n\nBonne journée,\nL’Atelier By Gosselies"];
    return [200, ['stop_reason' => 'end_turn', 'model' => 'banc', 'content' => [['type' => 'text', 'text' => json_encode($j, JSON_UNESCAPED_UNICODE)]]]];
};
