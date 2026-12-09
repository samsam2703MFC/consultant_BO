<?php
declare(strict_types=1);
/* Le banc avec la VRAIE boîte du magasin (09/12/2026, pour le Directeur financier de Troop dans Factures,
 * src/rappels_agent.php) : src/boite_mail.php (bmRoute : le verrou, l'envoi depuis la boîte) sur une base de TEST et une
 * boîte LOCALE (un IMAP, un SMTP qui garde ce qu'on lui envoie), devant les factures simulées (factures_sim.php). Chargé
 * par banc.php seulement avec BANC_IMAP. Le magasin 3, Gosselies. Rien ne sort de la machine : l'e-mail va au SMTP local,
 * le SMS au journal du banc (banc-rappels-sms.json, sys_get_temp_dir). Données FICTIVES.
 *   COCKPIT_DB_NAME=…test… COCKPIT_DB_USER=… COCKPIT_DB_PASSWORD=… [COCKPIT_DB_HOST=…]
 *   BANC_IMAP=127.0.0.1:1143:aucune BANC_SMTP=127.0.0.1:2525:aucune BANC_USER=… BANC_PASS=…   */
if (!str_contains((string) getenv('COCKPIT_DB_NAME'), 'test') || !preg_match('/^(127\.0\.0\.1|localhost):/', (string) getenv('BANC_IMAP'))
    || !preg_match('/^(127\.0\.0\.1|localhost):/', (string) getenv('BANC_SMTP')) || (string) getenv('BANC_USER') === '' || (string) getenv('BANC_PASS') === '') {
    http_response_code(500); header('Content-Type: text/plain; charset=utf-8');
    exit("La vraie boîte du banc demande une base de TEST (COCKPIT_DB_NAME contenant « test ») et une boîte locale (BANC_IMAP, BANC_SMTP sur 127.0.0.1, BANC_USER, BANC_PASS).\n");
}
/** Les clés du banc : la boîte du magasin 3 (locale) ; aucune autre. */
function erpCle(string $k): string
{
    return ['pil_boite_3_adresse' => (string) getenv('BANC_USER'), 'pil_boite_3_mot_de_passe' => (string) getenv('BANC_PASS'), 'pil_boite_3_imap' => (string) getenv('BANC_IMAP'),
        'pil_boite_3_smtp' => (string) getenv('BANC_SMTP'), 'pil_boite_3_nom' => 'L’Atelier By Gosselies'][$k] ?? '';
}
if (!function_exists('erpCleEcrire')) { function erpCleEcrire(...$a): void {} }
if (!function_exists('accesFreine')) { function accesFreine(string $c): bool { return false; } }
if (!function_exists('accesEchec')) { function accesEchec(string $c): void {} }
/** Le magasin de la session : le 3 seul. */
if (!function_exists('cmBoutique')) {
    function cmBoutique(): array
    {
        if ((string) ($_GET['shop'] ?? '') === '3') { return [3, null]; }
        http_response_code(403);
        return [0, ['error' => 'Ce magasin n’est pas le vôtre (banc : magasin 3).']];
    }
}
/** Le fournisseur SMS du banc : il garde ce qu'on lui envoie (shared/src/sms.php le prend pour SMSAPI). */
if (!class_exists('MdSms')) {
    final class MdSms
    {
        public static $dernier = null;
        public static function configured(): bool { return true; }
        public static function envoyer(string $num, string $texte, string $from): array
        {
            $f = sys_get_temp_dir() . '/banc-rappels-sms.json';
            $L = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
            $L[] = ['a' => $num, 'de' => $from, 'texte' => $texte, 'le' => date('c')];
            file_put_contents($f, json_encode($L, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            return [true, 'banc' . count($L)];
        }
    }
}
require_once RACINE . '/shared/src/sms.php';
require_once RACINE . '/panel/src/boite_mail.php';
require_once RACINE . '/panel/docs/maquettes/rappels-paiement-financier/semer_rappels.php';   // GET /api/cockpit/banc/rappels-semer

/** Un passage de l'horloge de la boîte pour le magasin 3 (rpTourner), comme le cron ; la lecture de l'heure est oubliée. */
function bancRappelsHorloge(): array
{
    rpTables();
    Db::exec('UPDATE panel_rappel_agent SET lu_le = NULL WHERE shop_id = ?', ['3']);
    return rpTourner('3', (array) bmCompte('3'));
}
