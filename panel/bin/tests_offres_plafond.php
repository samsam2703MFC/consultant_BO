#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des routes, sans en-têtes déjà partis

/**
 * Tests du plafond de remise et des accords du siège (panel/src/offres_plafond.php, 12/12/2026) : sans base, sans réseau.
 *
 *   php panel/bin/tests_offres_plafond.php
 *
 * Les règles pures (la remise d'une ligne en pour cent, la plus forte, l'état d'une offre face au plafond et à son
 * accord), puis les branchements : la création et la modification d'une offre (wr_offres_client) demandent l'accord ; la
 * liste des offres porte le plafond et l'état de chaque offre ; le PDF (lancé à part : il sort par exit), le plan de Troop
 * (oaPlanifier) et l'action « envoyer » s'arrêtent sur une offre qui attend ; le siège accorde ou refuse, règle le
 * plafond ; la pastille du portail Commercial compte les attentes ; un franchisé ne demande que pour ses offres.
 * Les vrais modules sont chargés (offres_client.php, boite_mail.php et l'agent des offres, commercial.php) ; sont doublés
 * la base (Db, une petite mémoire des tables panel_offre_accord et panel_offre_suivi), TF Buddy (ErpApi), les réglages,
 * le corps (body), les magasins (ep_stores), la session (accesIdentite) et le fournisseur SMS (MdSms).
 */

date_default_timezone_set('Europe/Brussels');
$R = dirname(__DIR__, 2);

$GLOBALS['accords'] = [];     // panel_offre_accord : id => ligne (les nombres en chaînes, comme PDO les rend)
$GLOBALS['suivi'] = [];       // panel_offre_suivi : id => ligne
$GLOBALS['panne'] = false;    // toute lecture ou écriture de panel_offre_accord échoue
$GLOBALS['ecritures'] = [];   // [sql, paramètres] des écritures hors panel_offre_accord
$GLOBALS['reglages'] = [];
$GLOBALS['corps'] = [];
$GLOBALS['identite'] = null;
$GLOBALS['erp'] = [];         // les offres brutes de TF Buddy : id => OfferRecord
$GLOBALS['erpEcrit'] = [];
$GLOBALS['erpPanne'] = false;  // TF Buddy injoignable : toute lecture rend le code 0
$GLOBALS['erpMeta'] = null;    // la liste des offres rendue par pages : {data, meta}

final class Db
{
    public static function config(): array { return []; }

    private static function accord(string $q): void
    {
        if ($GLOBALS['panne']) { throw new PDOException('SQLSTATE[42S02]: table panel_offre_accord perdue'); }
    }

    private static function tri(array $l, callable $f): array { usort($l, $f); return $l; }

    public static function rows(string $q, array $p = []): array
    {
        if (str_contains($q, 'panel_offre_accord')) {
            self::accord($q);
            $A = array_values($GLOBALS['accords']);
            if ($q === 'SELECT * FROM panel_offre_accord WHERE shop_id = ? ORDER BY id') {
                return array_values(array_filter($A, static fn ($r) => $r['shop_id'] === (string) $p[0]));
            }
            if (str_starts_with($q, 'SELECT * FROM panel_offre_accord WHERE etat = ? AND pct > ? ORDER BY demande_le, id')) {
                return self::tri(array_values(array_filter($A, static fn ($r) => $r['etat'] === $p[0] && (float) $r['pct'] > (float) $p[1])),
                    static fn ($a, $b) => [$a['demande_le'], $a['id']] <=> [$b['demande_le'], $b['id']]);
            }
            if (str_starts_with($q, 'SELECT * FROM panel_offre_accord WHERE etat IN (?, ?) AND decide_le >= ? ORDER BY decide_le DESC, id DESC')) {
                return self::tri(array_values(array_filter($A, static fn ($r) => in_array($r['etat'], [$p[0], $p[1]], true) && (string) $r['decide_le'] >= $p[2])),
                    static fn ($a, $b) => [$b['decide_le'], $b['id']] <=> [$a['decide_le'], $a['id']]);
            }
            throw new LogicException('lecture inattendue : ' . $q);
        }
        if (str_contains($q, 'FROM panel_offre_suivi WHERE shop_id = ? AND id IN')) {
            $ids = array_slice($p, 1);
            return array_values(array_filter($GLOBALS['suivi'], static fn ($r) => $r['shop_id'] === $p[0] && in_array((int) $r['id'], $ids, true)));
        }
        if (str_contains($q, 'FROM panel_offre_suivi WHERE shop_id = ? AND etat = ? AND id IN')) {
            $ids = array_slice($p, 2);
            return array_values(array_filter($GLOBALS['suivi'], static fn ($r) => $r['shop_id'] === $p[0] && $r['etat'] === $p[1] && in_array((int) $r['id'], $ids, true)));
        }
        // Les pas dus d'un passage (oaEnvoyerDus) : sans les offres bloquées, ou elles seules ; la limite (LIMIT n) appliquée.
        if (preg_match('/^SELECT \* FROM panel_offre_suivi WHERE shop_id = \? AND etat = \? AND prevu_le <= \?( AND (NOT \()?offre_id IN \(([?, ]+)\) AND etape IN \(([?, ]+)\)\)?)? ORDER BY prevu_le, id(?: LIMIT (\d+))?$/', $q, $m)) {
            $nIds = isset($m[3]) && $m[3] !== '' ? substr_count($m[3], '?') : 0;
            $ids = array_map('intval', array_slice($p, 3, $nIds)); $etapes = array_slice($p, 3 + $nIds);
            $dans = static fn ($r) => in_array((int) $r['offre_id'], $ids, true) && in_array($r['etape'], $etapes, true);
            $l = array_values(array_filter($GLOBALS['suivi'], static fn ($r) => $r['shop_id'] === $p[0] && $r['etat'] === $p[1] && (string) $r['prevu_le'] <= $p[2]
                && ($nIds === 0 || (($m[2] ?? '') !== '' ? !$dans($r) : $dans($r)))));
            usort($l, static fn ($a, $b) => [$a['prevu_le'], (int) $a['id']] <=> [$b['prevu_le'], (int) $b['id']]);
            return isset($m[5]) && $m[5] !== '' ? array_slice($l, 0, (int) $m[5]) : $l;
        }
        if (str_starts_with($q, 'SELECT * FROM panel_offre_suivi WHERE shop_id = ?')) {
            return array_values(array_filter($GLOBALS['suivi'], static fn ($r) => $r['shop_id'] === $p[0] && (!isset($p[1]) || (int) $r['offre_id'] === (int) $p[1])));
        }
        return [];
    }

    public static function row(string $q, array $p = []): ?array
    {
        if (str_contains($q, 'panel_offre_accord')) {
            self::accord($q);
            if ($q === 'SELECT * FROM panel_offre_accord WHERE shop_id = ? AND offre_id = ? ORDER BY id DESC LIMIT 1') {
                $l = array_filter($GLOBALS['accords'], static fn ($r) => $r['shop_id'] === (string) $p[0] && (int) $r['offre_id'] === (int) $p[1]);
                return $l ? $l[max(array_keys($l))] : null;
            }
            if ($q === 'SELECT * FROM panel_offre_accord WHERE id = ?') { return $GLOBALS['accords'][(int) $p[0]] ?? null; }
            if ($q === 'SELECT COUNT(*) AS n FROM panel_offre_accord WHERE etat = ? AND pct > ?') {
                return ['n' => (string) count(array_filter($GLOBALS['accords'], static fn ($r) => $r['etat'] === $p[0] && (float) $r['pct'] > (float) $p[1]))];
            }
            throw new LogicException('lecture inattendue : ' . $q);
        }
        if (str_starts_with($q, 'SELECT * FROM panel_offre_agent')) { return ['shop_id' => '98', 'mode' => 1, 'depuis' => '2026-12-12 08:00:00', 'uidvalidity' => 0, 'dernier_uid' => 0]; }
        return null;
    }

    public static function exec(string $q, array $p = []): int
    {
        if (str_starts_with(ltrim($q), 'CREATE TABLE')) {
            if (str_contains($q, 'panel_offre_accord')) { self::accord($q); }
            return 0;
        }
        if (str_contains($q, 'panel_offre_accord')) {
            self::accord($q);
            if (str_starts_with($q, 'INSERT INTO panel_offre_accord (shop_id, offre_id, offre_nom, client_nom, total, pct, etat, demande_le) SELECT ?, ?, ?, ?, ?, ?, ?, ? FROM DUAL WHERE NOT EXISTS')) {
                foreach ($GLOBALS['accords'] as $r) { if ($r['shop_id'] === (string) $p[8] && (int) $r['offre_id'] === (int) $p[9] && $r['etat'] === $p[10]) { return 0; } }
                $id = $GLOBALS['accords'] ? max(array_keys($GLOBALS['accords'])) + 1 : 1;
                $GLOBALS['accords'][$id] = ['id' => (string) $id, 'shop_id' => (string) $p[0], 'offre_id' => (string) $p[1], 'offre_nom' => $p[2], 'client_nom' => $p[3],
                    'total' => sprintf('%.2f', $p[4]), 'pct' => sprintf('%.2f', $p[5]), 'etat' => $p[6], 'motif' => null, 'demande_le' => $p[7], 'decide_le' => null, 'decide_par' => null];
                return 1;
            }
            if ($q === 'UPDATE panel_offre_accord SET offre_nom = ?, client_nom = ?, total = ?, pct = ? WHERE id = ? AND etat = ?') {
                $r = &$GLOBALS['accords'][(int) $p[4]];
                if ($r === null || $r['etat'] !== $p[5]) { return 0; }
                [$r['offre_nom'], $r['client_nom'], $r['total'], $r['pct']] = [$p[0], $p[1], sprintf('%.2f', $p[2]), sprintf('%.2f', $p[3])];
                return 1;
            }
            if ($q === 'UPDATE panel_offre_accord SET etat = ?, motif = ?, decide_le = ?, decide_par = ? WHERE id = ? AND etat = ? AND pct = ?') {
                if (!isset($GLOBALS['accords'][(int) $p[4]]) || $GLOBALS['accords'][(int) $p[4]]['etat'] !== $p[5]) { return 0; }
                if (abs((float) $GLOBALS['accords'][(int) $p[4]]['pct'] - (float) $p[6]) > 0.00001) { return 0; }
                $r = &$GLOBALS['accords'][(int) $p[4]];
                [$r['etat'], $r['motif'], $r['decide_le'], $r['decide_par']] = [$p[0], $p[1], $p[2], $p[3]];
                return 1;
            }
            if ($q === 'DELETE FROM panel_offre_accord WHERE id = ? AND etat = ?') {
                if (($GLOBALS['accords'][(int) $p[0]]['etat'] ?? '') !== $p[1]) { return 0; }
                unset($GLOBALS['accords'][(int) $p[0]]);
                return 1;
            }
            if ($q === 'DELETE FROM panel_offre_accord WHERE shop_id = ? AND offre_id = ? AND etat = ?') {
                $n = 0;
                foreach ($GLOBALS['accords'] as $id => $r) {
                    if ($r['shop_id'] === (string) $p[0] && (int) $r['offre_id'] === (int) $p[1] && $r['etat'] === $p[2]) { unset($GLOBALS['accords'][$id]); $n++; }
                }
                return $n;
            }
            throw new LogicException('écriture inattendue : ' . $q);
        }
        if (str_starts_with($q, 'INSERT IGNORE INTO panel_offre_suivi')) {
            foreach ($GLOBALS['suivi'] as $r) { if ($r['shop_id'] === $p[0] && $r['cle'] === $p[2]) { return 0; } }
            $id = $GLOBALS['suivi'] ? max(array_keys($GLOBALS['suivi'])) + 1 : 1;
            $GLOBALS['suivi'][$id] = ['id' => (string) $id, 'shop_id' => $p[0], 'offre_id' => (string) $p[1], 'cle' => $p[2], 'etape' => $p[3], 'canal' => $p[4], 'etat' => $p[5],
                'a' => $p[6], 'objet' => $p[7], 'texte' => $p[8], 'info' => $p[9], 'raison' => $p[10], 'prevu_le' => $p[11], 'fait_le' => null, 'cree_le' => $p[12], 'maj_le' => $p[13]];
            return 1;
        }
        $GLOBALS['ecritures'][] = [$q, $p];
        // Les changements d'un pas que les envois relisent : passé à « envoi », envoyé ou en échec, l'heure prévue.
        if (str_starts_with($q, 'UPDATE panel_offre_suivi SET etat = ?, maj_le = ? WHERE id = ? AND shop_id = ? AND etat IN')) {
            $s = &$GLOBALS['suivi'][(int) $p[2]];
            if ($s === null || !in_array($s['etat'], array_slice($p, 4), true)) { return 0; }
            $s['etat'] = $p[0];
            return 1;
        }
        if (str_starts_with($q, 'UPDATE panel_offre_suivi SET etat = ?, objet = ?, texte = ?, raison = ?, fait_le = ?, maj_le = ? WHERE id = ?')) {
            $GLOBALS['suivi'][(int) $p[6]]['etat'] = $p[0];
            return 1;
        }
        if ($q === 'UPDATE panel_offre_suivi SET etat = ?, maj_le = ? WHERE id = ? AND etat = ?') {
            if (($GLOBALS['suivi'][(int) $p[2]]['etat'] ?? '') !== $p[3]) { return 0; }
            $GLOBALS['suivi'][(int) $p[2]]['etat'] = $p[0];
            return 1;
        }
        if ($q === 'UPDATE panel_offre_suivi SET prevu_le = ?, maj_le = ? WHERE id = ? AND etat = ?') {
            if (($GLOBALS['suivi'][(int) $p[2]]['etat'] ?? '') !== $p[3]) { return 0; }
            $GLOBALS['suivi'][(int) $p[2]]['prevu_le'] = $p[0];
            return 1;
        }
        return str_starts_with($q, 'UPDATE panel_offre_suivi') ? 1 : 0;
    }
}

// TF Buddy : les offres brutes en mémoire ; une création leur donne un numéro, une modification les fusionne.
final class ErpApi
{
    public static function disponible(): bool { return true; }
    public static function sondeGet(string $path): array
    {
        if ($GLOBALS['erpPanne']) { return ['code' => 0, 'corps' => null, 'erreur' => 'API ERP injoignable']; }
        if (preg_match('#^/shops/(\d+)/offers#', $path, $m)) {
            $l = array_values(array_filter($GLOBALS['erp'], static fn ($o) => (int) $o['id_shop'] === (int) $m[1]));
            // Une liste rendue par pages (meta de pagination), comme d'autres listes de TF Buddy.
            return ['code' => 200, 'corps' => $GLOBALS['erpMeta'] !== null ? ['data' => $l, 'meta' => $GLOBALS['erpMeta']] : $l];
        }
        if (preg_match('#^/offers/(\d+)\?#', $path, $m)) {
            return isset($GLOBALS['erp'][(int) $m[1]]) ? ['code' => 200, 'corps' => $GLOBALS['erp'][(int) $m[1]]] : ['code' => 404, 'corps' => null, 'erreur' => 'introuvable'];
        }
        return ['code' => 404, 'corps' => null, 'erreur' => 'introuvable'];
    }
    public static function ecrire(string $method, string $path, ?array $body = null): array
    {
        $GLOBALS['erpEcrit'][] = [$method, $path, $body];
        if ($method === 'POST' && $path === '/offers') {
            $id = max(array_merge([500], array_keys($GLOBALS['erp']))) + 1;
            $GLOBALS['erp'][$id] = ['id' => $id, 'create_timestamp' => '2026-12-12 10:00:00', 'client' => client((int) ($body['id_client'] ?? 0))] + $body;
            return ['code' => 201, 'corps' => ['id' => $id], 'erreur' => null];
        }
        if ($method === 'PATCH' && preg_match('#^/offers/(\d+)$#', $path, $m)) {
            $GLOBALS['erp'][(int) $m[1]] = $body + $GLOBALS['erp'][(int) $m[1]];
            return ['code' => 200, 'corps' => ['id' => (int) $m[1]], 'erreur' => null];
        }
        return ['code' => 200, 'corps' => null, 'erreur' => null];
    }
    public static function brut(string $p): array { return ['code' => 200, 'corps' => "%PDF-1.4\n% offre de test " . $p . "\n%%EOF"]; }
}

final class MdSms
{
    public static $dernier = null;
    public static array $envoyes = [];
    public static function configured(): bool { return true; }
    public static function envoyer(string $num, string $texte, string $from): array { self::$envoyes[] = [$num, $texte]; return [true, 'sms' . count(self::$envoyes)]; }
}

function setting(string $k, mixed $d = null): mixed { return $GLOBALS['reglages'][$k] ?? $d; }
function settingEcrire(string $k, mixed $v): void { $GLOBALS['reglages'][$k] = $v; }
function body(): array { return $GLOBALS['corps']; }
function ep_stores(): array { return [['id' => 98, 'nom' => 'L’Atelier By - Gosselies'], ['id' => 99, 'nom' => 'L’Atelier By - Wavre']]; }
function accesIdentite(): ?array { return $GLOBALS['identite']; }
function erpCle(string $k): string { return ''; }
$GLOBALS['journal'] = [];
function journalAdd(string $a, string $k, ?string $p, string $m, ?string $ts = null): void { $GLOBALS['journal'][] = $a . ' | ' . $m; }

/** Le client d'une offre de test. */
function client(int $id): ?array
{
    return $id > 0 ? ['id' => $id, 'is_b2b' => 1, 'company_name' => 'Cabinet ' . $id, 'name' => 'Marc', 'surname' => 'Delvaux', 'email' => 'marc' . $id . '@exemple.test', 'phone' => '0470 12 34 56'] : null;
}

require $R . '/shared/src/sms.php';
require $R . '/panel/src/boite_mail.php';
require $R . '/shared/src/anthropic.php';
require $R . '/panel/src/offres_client.php';
require $R . '/panel/src/offres_plafond.php';
require $R . '/commercial/src/commercial.php';
require $R . '/commercial/src/commercial_gains.php';
require $R . '/commercial/src/commercial_semaine.php';
require $R . '/commercial/src/commercial_meta.php';
require $R . '/commercial/src/commercial_photos.php';
require $R . '/commercial/src/commercial_commande.php';

/**
 * Une offre brute de TF Buddy (OfferRecord). $lignes : [quantité, prix, type de remise (1 %, 2 € / pièce), valeur], la
 * remise calculée comme le dashboard la calcule (ocRemiseLigne).
 */
function brute(int $id, int $shop, array $lignes, array $plus = []): array
{
    $products = [];
    foreach ($lignes as [$q, $pu, $type, $val]) {
        [$rm, $tot, $v] = ocRemiseLigne((float) $q, (float) $pu, $val === null ? null : (float) $val, $type, 0.0);
        $products[] = ['id_product' => 11, 'product_name' => 'Club', 'quantity' => $q, 'unit_price' => $pu, 'id_discount_type' => $type, 'discount_value' => $v,
            'discount_amount' => $rm, 'final_total_price' => $tot];
    }
    return $plus + ['id' => $id, 'id_shop' => $shop, 'name' => 'Lunch ' . $id, 'status' => 0, 'active' => 1, 'create_timestamp' => '2026-12-12 10:00:00',
        'event_day' => '2026-12-28', 'id_client' => 7000 + $id, 'client' => client(7000 + $id), 'products' => $products];
}

/** Une ligne d'accord posée à la main (les nombres en chaînes, comme la base les rend). */
function accordPose(int $shop, int $offre, string $etat, float $pct, ?string $motif = null, string $demande = '2026-12-12 09:00:00', ?string $decide = null): int
{
    $id = $GLOBALS['accords'] ? max(array_keys($GLOBALS['accords'])) + 1 : 1;
    $GLOBALS['accords'][$id] = ['id' => (string) $id, 'shop_id' => (string) $shop, 'offre_id' => (string) $offre, 'offre_nom' => 'Lunch ' . $offre, 'client_nom' => 'Cabinet ' . (7000 + $offre),
        'total' => '285.00', 'pct' => sprintf('%.2f', $pct), 'etat' => $etat, 'motif' => $motif, 'demande_le' => $demande,
        'decide_le' => $decide ?? ($etat === 'attente' ? null : '2026-12-12 11:00:00'), 'decide_par' => $etat === 'attente' ? null : 'Claire'];
    return $id;
}

// Le PDF sort par exit : il est lancé dans un PHP à part (php tests_offres_plafond.php --pdf <cas>), qui dit son code sur STDERR.
if (($argv[1] ?? '') === '--pdf') {
    $GLOBALS['erp'][601] = brute(601, 98, [[10, 38.0, 1, 25.0]]);
    $GLOBALS['erp'][602] = brute(602, 98, [[10, 38.0, 1, 10.0]]);
    if ($argv[2] === 'attente') { accordPose(98, 601, 'attente', 25.0); }
    if ($argv[2] === 'refuse') { accordPose(98, 601, 'refuse', 25.0, 'Trop pour un premier client'); }
    if ($argv[2] === 'panne') { $GLOBALS['panne'] = true; ini_set('error_log', (string) ($argv[3] ?? '/dev/null')); }
    $_GET = ['shop' => '98', 'id' => $argv[2] === 'dans' ? '602' : '601'];
    register_shutdown_function(static function (): void { fwrite(STDERR, (string) http_response_code()); });
    ep_offres_client_pdf();
    exit(0);
}

// Un faux serveur SMTP, sur la machine (php tests_offres_plafond.php --smtp <fichier>) : il dit son port sur STDOUT, reçoit
// UN e-mail (sans chiffrement, AUTH LOGIN accepté) et l'écrit dans le fichier. Rien ne sort de la machine.
if (($argv[1] ?? '') === '--smtp') {
    $srv = stream_socket_server('tcp://127.0.0.1:0', $eno, $estr);
    $nom = (string) stream_socket_get_name($srv, false);
    fwrite(STDOUT, substr($nom, (int) strrpos($nom, ':') + 1) . "\n");
    fflush(STDOUT);
    $cx = @stream_socket_accept($srv, 20);
    if ($cx === false) { exit(1); }
    $dire = static function (string $l) use ($cx): void { fwrite($cx, $l . "\r\n"); };
    $dire('220 essai');
    $data = false; $auth = 0; $recu = '';
    while (($l = fgets($cx)) !== false) {
        if ($data) {
            if (rtrim($l, "\r\n") === '.') { $data = false; $dire('250 recu'); } else { $recu .= $l; }
            continue;
        }
        if ($auth > 0) { $dire($auth === 1 ? '334 UGFzc3dvcmQ6' : '235 ok'); $auth = $auth === 1 ? 2 : 0; continue; }
        $cmd = strtoupper(substr(trim($l), 0, 4));
        if ($cmd === 'AUTH') { $auth = 1; $dire('334 VXNlcm5hbWU6'); }
        elseif ($cmd === 'DATA') { $data = true; $dire('354 allez'); }
        elseif ($cmd === 'QUIT') { $dire('221 au revoir'); break; }
        else { $dire('250 ok'); }
    }
    file_put_contents((string) $argv[2], $recu);
    exit(0);
}

$reussis = 0; $echecs = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void
{
    global $reussis, $echecs;
    if ($vrai) { $reussis++; return; }
    $echecs++; fwrite(STDERR, "ÉCHEC : $quoi" . ($detail !== '' ? " ($detail)" : '') . "\n");
}
// Un avertissement fait échouer le test, sauf celui qu'un « @ » tait (une connexion refusée, attendue, dans boite_protocole.php).
set_error_handler(static function (int $no, string $msg, string $f, int $ligne): bool {
    if ((error_reporting() & $no) === 0) { return true; }
    ok("avertissement PHP : $msg ($f:$ligne)", false);
    return true;
});

// Les journaux d'erreur (error_log) vont dans un fichier du test, lu là où une panne est attendue.
$JOURNAL = tempnam(sys_get_temp_dir(), 'opl');
ini_set('error_log', $JOURNAL);
$journalLu = static function () use ($JOURNAL): string { $t = (string) file_get_contents($JOURNAL); file_put_contents($JOURNAL, ''); return $t; };

$NB = "\u{A0}";
$vider = static function (): void {
    $GLOBALS['accords'] = []; $GLOBALS['suivi'] = []; $GLOBALS['panne'] = false; $GLOBALS['erp'] = []; $GLOBALS['erpEcrit'] = []; $GLOBALS['corps'] = [];
    $GLOBALS['erpPanne'] = false; $GLOBALS['erpMeta'] = null;
    $GLOBALS['reglages'] = []; $_GET = []; http_response_code(200);
};
$n = static fn (array $raw): array => ocNormaliser($raw);

/* --- les règles ---------------------------------------------------------------------------------------------------- */

ok('le plafond par défaut : 15', oplPlafond() === 15.0);
$GLOBALS['reglages']['offres_plafond_remise'] = 140; ok('le plafond est borné à 100', oplPlafond() === 100.0);
$GLOBALS['reglages']['offres_plafond_remise'] = -3; ok('le plafond est borné à 0', oplPlafond() === 0.0);
$GLOBALS['reglages']['offres_plafond_remise'] = 'x'; ok('un plafond illisible : 15', oplPlafond() === 15.0);
$GLOBALS['reglages'] = [];

ok('10 × 38 € avec 38 € de remise : 10 %', oplRemisePct(['qte' => 10.0, 'pu' => 38.0, 'remiseMontant' => 38.0]) === 10.0);
ok('une remise en € / pièce (0,50 € sur 4 €), rendue en montant : 12,5 %',
    oplRemisePct(['qte' => 10.0, 'pu' => 4.0, 'remiseMontant' => 5.0, 'remiseType' => 2, 'remiseValeur' => 0.5]) === 12.5);
ok('quantité 0 : pas de pourcentage', oplRemisePct(['qte' => 0.0, 'pu' => 38.0, 'remiseMontant' => 0.0]) === null);
ok('prix 0 : pas de pourcentage', oplRemisePct(['qte' => 3.0, 'pu' => 0.0, 'remiseMontant' => 0.0]) === null);
// 15 % de 6,90 € : la remise d'une pièce arrondie au centime (1,04 €) ferait 15,07 % ; la valeur en pour cent fait foi.
$l15 = $n(brute(1, 98, [[1, 6.9, 1, 15.0]]))['lignes'][0];
ok('15 % d’un prix à 6,90 € : 15 %, pas 15,07 % (l’arrondi au centime)', oplRemisePct($l15) === 15.0, (string) oplRemisePct($l15));
ok('sans ligne, la plus forte remise : 0', oplMaxRemise(['lignes' => []]) === 0.0);
$o25 = $n(brute(601, 98, [[10, 38.0, 1, 10.0], [4, 12.0, 1, 25.0], [0, 5.0, 1, 50.0]]));
ok('la plus forte remise de l’offre : 25 (la ligne à quantité nulle ne compte pas)', oplMaxRemise($o25) === 25.0);

$e = oplEtat($o25, 15.0, null);
ok('25 % au plafond 15 sans accord : à demander, bloquée', $e['etat'] === 'a_demander' && $e['bloquee'] === true && $e['pct'] === 25.0 && $e['accord'] === null);
$e = oplEtat($o25, 15.0, ['id' => '3', 'etat' => 'attente', 'pct' => '25.00', 'motif' => null, 'demande_le' => '2026-12-12 09:00:00', 'decide_le' => null]);
ok('une demande en attente : attente, bloquée', $e['etat'] === 'attente' && $e['bloquee'] === true && ($e['accord']['etat'] ?? '') === 'attente' && ($e['accord']['pct'] ?? 0) === 25.0);
$e = oplEtat($o25, 15.0, ['id' => '3', 'etat' => 'accorde', 'pct' => '25.00', 'motif' => null, 'demande_le' => '2026-12-12 09:00:00', 'decide_le' => '2026-12-12 10:00:00']);
ok('accordé à 25 : accordée, non bloquée', $e['etat'] === 'accorde' && $e['bloquee'] === false);
$o30 = $n(brute(601, 98, [[4, 12.0, 1, 30.0]]));
$e = oplEtat($o30, 15.0, ['id' => '3', 'etat' => 'accorde', 'pct' => '20.00', 'motif' => null, 'demande_le' => '2026-12-12 09:00:00', 'decide_le' => '2026-12-12 10:00:00']);
ok('accordé à 20 puis remise à 30 : bloquée de nouveau', $e['bloquee'] === true && $e['etat'] === 'a_demander');
$e = oplEtat($o25, 15.0, ['id' => '3', 'etat' => 'refuse', 'pct' => '25.00', 'motif' => 'Trop', 'demande_le' => '2026-12-12 09:00:00', 'decide_le' => '2026-12-12 10:00:00']);
ok('refusé : refusée, bloquée, avec le motif', $e['etat'] === 'refuse' && $e['bloquee'] === true && ($e['accord']['motif'] ?? '') === 'Trop');
$o15 = $n(brute(601, 98, [[4, 12.0, 1, 15.0]]));
ok('15 % pile au plafond 15 : dans le plafond', oplEtat($o15, 15.0, null)['etat'] === 'dans_plafond' && !oplEtat($o15, 15.0, null)['bloquee']);
$oConv = $n(brute(601, 98, [[4, 12.0, 1, 25.0]], ['status' => 1]));
ok('une offre convertie : jamais bloquée', $oConv['etat'] === 'conv' && oplEtat($oConv, 15.0, null)['bloquee'] === false && oplEtat($oConv, 15.0, null)['etat'] === 'dans_plafond');
$oArch = $n(brute(601, 98, [[4, 12.0, 1, 25.0]], ['active' => 0]));
ok('une offre archivée : jamais bloquée', oplEtat($oArch, 15.0, ['id' => '3', 'etat' => 'attente', 'pct' => '25.00', 'motif' => null, 'demande_le' => 'x', 'decide_le' => null])['bloquee'] === false);
$o2 = $n(brute(601, 98, [[10, 4.0, 2, 1.0]]));
ok('une remise en € / pièce (1 € sur 4 €) se compare au plafond : 25 %, bloquée', oplEtat($o2, 15.0, null)['pct'] === 25.0 && oplEtat($o2, 15.0, null)['bloquee']);

/* --- la création et la modification d'une offre -------------------------------------------------------------------- */

$vider();
$ligne = static fn (float $v): array => ['idProduit' => 11, 'nom' => 'Club', 'qte' => 10, 'pu' => 38, 'remiseType' => 1, 'remiseValeur' => $v];
$GLOBALS['corps'] = ['shop' => 98, 'action' => 'creer', 'offre' => ['nom' => 'Lunch du lundi', 'clientId' => 7001, 'lignes' => [$ligne(25)]]];
$r = wr_offres_client();
$id = (int) ($r['id'] ?? 0);
$att = array_values(array_filter($GLOBALS['accords'], static fn ($a) => $a['etat'] === 'attente'));
ok('création d’une offre à 25 % : une demande en attente', $id > 0 && count($att) === 1 && (int) $att[0]['offre_id'] === $id && $att[0]['shop_id'] === '98' && (float) $att[0]['pct'] === 25.0, json_encode($GLOBALS['accords']));
ok('la demande garde le nom de l’offre, le client et le total', ($att[0]['offre_nom'] ?? '') === 'Lunch du lundi' && ($att[0]['client_nom'] ?? '') === 'Cabinet 7001' && (float) ($att[0]['total'] ?? 0) === 285.0);
ok('la réponse de la création dit l’état : attente, bloquée', ($r['accord']['etat'] ?? '') === 'attente' && ($r['accord']['bloquee'] ?? false) === true, json_encode($r['accord'] ?? null));
$GLOBALS['corps'] = ['shop' => 98, 'action' => 'modifier', 'id' => $id, 'offre' => ['nom' => 'Lunch du mardi', 'lignes' => [$ligne(25)]]];
wr_offres_client();
ok('une seconde modification à 25 % : aucune nouvelle ligne, la demande suit le nom', count($GLOBALS['accords']) === 1 && reset($GLOBALS['accords'])['offre_nom'] === 'Lunch du mardi');
$GLOBALS['corps'] = ['shop' => 98, 'action' => 'modifier', 'id' => $id, 'offre' => ['lignes' => [$ligne(28)]]];
wr_offres_client();
ok('modifiée à 28 % en attente : la même demande, au nouveau pourcentage', count($GLOBALS['accords']) === 1 && (float) reset($GLOBALS['accords'])['pct'] === 28.0);
$GLOBALS['corps'] = ['shop' => 98, 'action' => 'modifier', 'id' => $id, 'offre' => ['lignes' => [$ligne(10)]]];
$r = wr_offres_client();
ok('modification à 10 % : aucune demande (celle qui attendait est retirée)', $GLOBALS['accords'] === [] && ($r['accord']['etat'] ?? '') === 'dans_plafond');

// Accordé à 20, puis la remise monte à 30 : une nouvelle demande part à la modification.
$vider();
$GLOBALS['erp'][601] = brute(601, 98, [[10, 38.0, 1, 20.0]]);
accordPose(98, 601, 'accorde', 20.0);
$GLOBALS['corps'] = ['shop' => 98, 'action' => 'modifier', 'id' => 601, 'offre' => ['lignes' => [$ligne(20)]]];
wr_offres_client();
ok('accordé à 20, modifiée à 20 : rien de neuf', count($GLOBALS['accords']) === 1);
$GLOBALS['corps'] = ['shop' => 98, 'action' => 'modifier', 'id' => 601, 'offre' => ['lignes' => [$ligne(30)]]];
$r = wr_offres_client();
$der = $GLOBALS['accords'][max(array_keys($GLOBALS['accords']))];
ok('accordé à 20, modifiée à 30 : une nouvelle demande en attente', count($GLOBALS['accords']) === 2 && $der['etat'] === 'attente' && (float) $der['pct'] === 30.0 && ($r['accord']['bloquee'] ?? false) === true);
// Refusé, puis modifiée toujours au-dessus : une nouvelle demande.
$vider();
$GLOBALS['erp'][601] = brute(601, 98, [[10, 38.0, 1, 25.0]]);
accordPose(98, 601, 'refuse', 25.0, 'Trop');
$GLOBALS['corps'] = ['shop' => 98, 'action' => 'modifier', 'id' => 601, 'offre' => ['lignes' => [$ligne(22)]]];
wr_offres_client();
ok('refusée, modifiée à 22 % : une nouvelle demande en attente', count($GLOBALS['accords']) === 2 && $GLOBALS['accords'][2]['etat'] === 'attente');
// Après un refus, une modification qui garde la remise refusée ne redemande pas (revue finale) : seule une remise différente
// de celle refusée repart toute seule ; la demande à la main reste possible (« le franchisé » plus bas).
$vider();
$GLOBALS['erp'][601] = brute(601, 98, [[10, 38.0, 1, 25.0]]);
accordPose(98, 601, 'refuse', 25.0, 'Trop');
$GLOBALS['corps'] = ['shop' => 98, 'action' => 'modifier', 'id' => 601, 'offre' => ['jour' => '2026-12-29']];
$r = wr_offres_client();
ok('refusée à 25 %, seule la date change : pas de nouvelle demande, l’offre reste refusée', count($GLOBALS['accords']) === 1 && ($r['accord']['etat'] ?? '') === 'refuse',
    json_encode($GLOBALS['accords']));
$GLOBALS['corps'] = ['shop' => 98, 'action' => 'modifier', 'id' => 601, 'offre' => ['nom' => 'Lunch renommé', 'lignes' => [$ligne(25)]]];
wr_offres_client();
ok('refusée à 25 %, les lignes renvoyées à 25 % : toujours pas de nouvelle demande', count($GLOBALS['accords']) === 1, json_encode($GLOBALS['accords']));
$GLOBALS['corps'] = ['shop' => 98, 'action' => 'modifier', 'id' => 601, 'offre' => ['lignes' => [$ligne(30)]]];
$r = wr_offres_client();
ok('refusée à 25 %, modifiée à 30 % : une nouvelle demande en attente, à 30 %', count($GLOBALS['accords']) === 2 && ($GLOBALS['accords'][2]['etat'] ?? '') === 'attente'
    && (float) ($GLOBALS['accords'][2]['pct'] ?? 0) === 30.0 && ($r['accord']['etat'] ?? '') === 'attente', json_encode($GLOBALS['accords']));
$vider();
$GLOBALS['erp'][601] = brute(601, 98, [[10, 38.0, 1, 22.0]]);
accordPose(98, 601, 'refuse', 25.0, 'Trop');
accordPose(98, 601, 'attente', 22.0);
// Archivée : la demande qui attend est retirée ; remise en cours : elle repart.
$GLOBALS['corps'] = ['shop' => 98, 'action' => 'archiver', 'id' => 601];
wr_offres_client();
ok('archivée : la demande en attente est retirée, l’ancien refus reste', count($GLOBALS['accords']) === 1 && $GLOBALS['accords'][1]['etat'] === 'refuse');
$GLOBALS['corps'] = ['shop' => 98, 'action' => 'reactiver', 'id' => 601];
wr_offres_client();
ok('remise en cours, toujours à 22 % : une nouvelle demande en attente', count(array_filter($GLOBALS['accords'], static fn ($a) => $a['etat'] === 'attente')) === 1);
// La base des accords en panne : l'offre se crée quand même.
$vider();
$GLOBALS['panne'] = true;
$GLOBALS['corps'] = ['shop' => 98, 'action' => 'creer', 'offre' => ['nom' => 'Lunch', 'clientId' => 7001, 'lignes' => [$ligne(25)]]];
$r = wr_offres_client();
ok('accords illisibles : l’offre est créée, l’erreur est dite et notée au journal', ($r['ok'] ?? false) === true && ($r['erreurs'] ?? []) === ['accords'] && str_contains($journalLu(), '[offres plafond]'));

/* --- la liste des offres --------------------------------------------------------------------------------------------- */

$vider();
$GLOBALS['erp'][601] = brute(601, 98, [[10, 38.0, 1, 25.0]]);
$GLOBALS['erp'][602] = brute(602, 98, [[10, 38.0, 1, 10.0]]);
$GLOBALS['erp'][603] = brute(603, 98, [[10, 38.0, 1, 25.0]], ['status' => 1]);
accordPose(98, 601, 'attente', 25.0);
accordPose(98, 603, 'attente', 25.0);
$_GET = ['shop' => '98'];
$r = ep_offres_client();
$parId = [];
foreach ($r['offres'] ?? [] as $o) { $parId[$o['id']] = $o; }
ok('la liste porte le plafond', ($r['plafond'] ?? null) === 15.0);
ok('chaque offre porte son état : 601 attend, 602 est dans le plafond', ($parId[601]['accord']['etat'] ?? '') === 'attente' && ($parId[601]['accord']['bloquee'] ?? false) === true
    && ($parId[602]['accord']['etat'] ?? '') === 'dans_plafond' && !isset($r['erreurs']));
ok('une offre convertie n’attend pas, et sa demande quitte les accords à traiter', ($parId[603]['accord']['bloquee'] ?? true) === false
    && !array_filter($GLOBALS['accords'], static fn ($a) => (int) $a['offre_id'] === 603));
$GLOBALS['panne'] = true;
$r = ep_offres_client();
ok('accords illisibles : les offres reviennent sans état, erreurs: [accords], journal', count($r['offres'] ?? []) === 3 && !isset($r['offres'][0]['accord'])
    && ($r['erreurs'] ?? []) === ['accords'] && str_contains($journalLu(), '[offres plafond]') && http_response_code() === 200);

// Les demandes périmées quittent les accords à traiter (revue finale, Review Focus 5) : celle d'une offre absente d'une liste
// lue en entier (supprimée dans TF Buddy), celle d'une offre revenue dans le plafond. Jamais sur une liste rendue par pages,
// gardée (on ne sait pas si elle est entière) ou illisible, ni une demande posée après la lecture de la liste.
$vider();
$GLOBALS['erp'][601] = brute(601, 98, [[10, 38.0, 1, 25.0]]);
$GLOBALS['erp'][602] = brute(602, 98, [[10, 38.0, 1, 10.0]]);
$a601 = accordPose(98, 601, 'attente', 25.0);
$a602 = accordPose(98, 602, 'attente', 25.0);                                         // revenue à 10 % dans TF Buddy
$a604 = accordPose(98, 604, 'attente', 25.0);                                         // supprimée dans TF Buddy
$a605 = accordPose(98, 605, 'attente', 25.0, null, date('Y-m-d H:i:s', time() + 60)); // posée après la lecture de la liste
$a606 = accordPose(98, 606, 'refuse', 25.0, 'Trop');                                  // une décision reste toujours
$a701 = accordPose(99, 701, 'attente', 25.0);                                         // un autre magasin
$_GET = ['shop' => '98'];
$GLOBALS['erpPanne'] = true;
ep_offres_client();
ok('TF Buddy injoignable : aucune demande n’est retirée', count($GLOBALS['accords']) === 6 && http_response_code() === 502);
http_response_code(200); $GLOBALS['erpPanne'] = false;
$GLOBALS['reglages']['ocListe:98'] = ['ts' => time(), 'l' => [$n($GLOBALS['erp'][601])]];
ep_offres_client();
ok('une liste gardée (sans la marque d’une lecture entière) : la demande d’une offre absente reste', isset($GLOBALS['accords'][$a604]), json_encode(array_keys($GLOBALS['accords'])));
unset($GLOBALS['reglages']['ocListe:98']);
$GLOBALS['erpMeta'] = ['current_page' => 1, 'last_page' => 2, 'per_page' => 2, 'total' => 3];
ep_offres_client();
ok('une liste rendue par pages : la demande d’une offre absente reste', isset($GLOBALS['accords'][$a604]), json_encode(array_keys($GLOBALS['accords'])));
$GLOBALS['erpMeta'] = ['current_page' => 1, 'last_page' => 1, 'per_page' => 50, 'total' => 2];
ep_offres_client();
ok('une liste entière : la demande d’une offre supprimée dans TF Buddy est retirée', !isset($GLOBALS['accords'][$a604]), json_encode(array_keys($GLOBALS['accords'])));
ok('… celle d’une offre revenue dans le plafond aussi', !isset($GLOBALS['accords'][$a602]), json_encode(array_keys($GLOBALS['accords'])));
ok('… mais pas celle posée après la lecture, ni les décisions, ni l’autre magasin, ni celle qui attend vraiment',
    isset($GLOBALS['accords'][$a605], $GLOBALS['accords'][$a606], $GLOBALS['accords'][$a701], $GLOBALS['accords'][$a601]), json_encode(array_keys($GLOBALS['accords'])));
// Le passage de l'agent (oplBloquees) : une offre convertie ou archivée n'attend plus, même sans offre au-dessus du plafond.
$vider();
$aConv = accordPose(98, 603, 'attente', 25.0);
$aArch = accordPose(98, 604, 'attente', 25.0);
$b = oplBloquees(98, [$n(brute(603, 98, [[10, 38.0, 1, 25.0]], ['status' => 1])), $n(brute(604, 98, [[10, 38.0, 1, 25.0]], ['active' => 0])), $n(brute(602, 98, [[10, 38.0, 1, 10.0]]))]);
ok('oplBloquees retire la demande d’une offre convertie et d’une archivée', $b === [] && !isset($GLOBALS['accords'][$aConv]) && !isset($GLOBALS['accords'][$aArch]), json_encode($GLOBALS['accords']));

// Une offre au-dessus du plafond sans demande (créée à 25 % dans TF Buddy) : le refus dit de demander, pas d'attendre.
$vider();
$GLOBALS['erp'][601] = brute(601, 98, [[10, 38.0, 1, 25.0]]);
$g = oplGarde(98, $n($GLOBALS['erp'][601]));
ok('sans demande : 409, « La remise dépasse le plafond (…) : demandez l’accord du siège. »',
    $g === [409, "La remise dépasse le plafond (remise de 25{$NB}%, plafond 15{$NB}%){$NB}: demandez l’accord du siège."], json_encode($g, JSON_UNESCAPED_UNICODE));
accordPose(98, 601, 'accorde', 20.0);
$g = oplGarde(98, $n($GLOBALS['erp'][601]));
ok('accordée à 20, remise à 25 : le même texte', ($g[1] ?? '') === "La remise dépasse le plafond (remise de 25{$NB}%, plafond 15{$NB}%){$NB}: demandez l’accord du siège.", json_encode($g, JSON_UNESCAPED_UNICODE));

/* --- le PDF, le plan de Troop, « envoyer » -------------------------------------------------------------------------- */

$pdf = static function (string $cas, string $journal = '/dev/null'): array {
    $p = proc_open([PHP_BINARY, __FILE__, '--pdf', $cas, $journal], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $t);
    $out = stream_get_contents($t[1]); $err = stream_get_contents($t[2]);
    fclose($t[1]); fclose($t[2]); proc_close($p);
    return [(int) trim($err), $out];
};
[$code, $out] = $pdf('attente');
ok('le PDF d’une offre qui attend : 409 et la raison', $code === 409 && (json_decode($out, true)['error'] ?? '') === "L’offre attend l’accord du siège (remise de 25{$NB}%, plafond 15{$NB}%).", $code . ' ' . $out);
[$code, $out] = $pdf('refuse');
ok('le PDF d’une offre refusée : 409 et le refus', $code === 409
    && (json_decode($out, true)['error'] ?? '') === "L’accord du siège a été refusé (remise de 25{$NB}%, plafond 15{$NB}%){$NB}: baissez la remise ou demandez de nouveau.", $code . ' ' . $out);
[$code, $out] = $pdf('dans');
ok('le PDF d’une offre dans le plafond : le PDF', str_starts_with($out, '%PDF'), $code . ' ' . substr($out, 0, 80));
$jp = tempnam(sys_get_temp_dir(), 'oplpdf');
[$code, $out] = $pdf('panne', $jp);
ok('accords illisibles : le PDF part quand même (une panne ne bloque pas le magasin), noté au journal', str_starts_with($out, '%PDF') && str_contains((string) file_get_contents($jp), '[offres plafond]'), $code . ' ' . substr($out, 0, 80));
@unlink($jp);
ok('le texte d’un pourcentage décimal : 12,5 %', oplPctTexte(12.5) === "12,5{$NB}%" && oplPctTexte(15.0) === "15{$NB}%" && oplPctTexte(7.25) === "7,25{$NB}%");

$vider();
$now = strtotime('2026-12-12 14:00:00');
$c = ['nom' => 'L’Atelier By Gosselies', 'adresse' => 'gosselies@exemple.test'];
$reg = ['mode' => 1, 'depuis' => '2026-12-12 08:00:00', 'uidvalidity' => 0, 'dernier_uid' => 0];
$GLOBALS['erp'][601] = brute(601, 98, [[10, 38.0, 1, 25.0]]);
$GLOBALS['erp'][602] = brute(602, 98, [[10, 38.0, 1, 10.0]]);
accordPose(98, 601, 'attente', 25.0);
$offres = [$n($GLOBALS['erp'][601]), $n($GLOBALS['erp'][602])];
$p = oaPlanifier('98', $c, $reg, $offres, $now);
$envois = static fn (int $id): array => array_values(array_filter($GLOBALS['suivi'], static fn ($s) => (int) $s['offre_id'] === $id && $s['etape'] === 'envoi'));
ok('oaPlanifier : aucun envoi préparé pour l’offre qui attend', $envois(601) === []);
ok('oaPlanifier : l’offre dans le plafond a son envoi (e-mail et SMS) à valider', count($envois(602)) === 2 && $p['envois'] === 2, json_encode($p));
$GLOBALS['accords'][1]['etat'] = 'accorde';
oaPlanifier('98', $c, $reg, $offres, $now);
ok('accordée : l’envoi est préparé au passage suivant', count($envois(601)) === 2);
$GLOBALS['accords'][1]['etat'] = 'attente';
$GLOBALS['suivi'][10] = ['id' => '10', 'shop_id' => '98', 'offre_id' => '601', 'cle' => '601:relance1', 'etape' => 'relance1', 'canal' => 'sms', 'etat' => 'a_valider', 'a' => '+32470123456',
    'objet' => 'SMS', 'texte' => 'Avez-vous pu consulter notre offre ?', 'info' => null, 'raison' => null, 'prevu_le' => null, 'fait_le' => null, 'cree_le' => '2026-12-12 13:00:00', 'maj_le' => '2026-12-12 13:00:00'];
$GLOBALS['ecritures'] = []; MdSms::$envoyes = [];
http_response_code(200);
$r = oaEcrire('98', $c, ['action' => 'envoyer', 'ids' => [10]], $now);
ok('« envoyer » sur une offre qui attend : 409, la raison, rien ne part', http_response_code() === 409 && ($r['error'] ?? '') === "L’offre attend l’accord du siège (remise de 25{$NB}%, plafond 15{$NB}%)."
    && MdSms::$envoyes === [] && $GLOBALS['suivi'][10]['etat'] === 'a_valider' && !array_filter($GLOBALS['ecritures'], static fn ($w) => str_starts_with($w[0], 'UPDATE panel_offre_suivi')), json_encode($r));
$GLOBALS['suivi'][11] = ['cle' => '602:relance1', 'offre_id' => '602', 'id' => '11'] + $GLOBALS['suivi'][10];
http_response_code(200);
$r = oaEcrire('98', $c, ['action' => 'envoyer', 'ids' => [11]], $now);
ok('« envoyer » sur une offre dans le plafond : le SMS part', count(MdSms::$envoyes) === 1 && http_response_code() === 200, json_encode($r));
// La réponse préparée au client reste libre, même quand l'offre attend.
$GLOBALS['suivi'][12] = ['id' => '12', 'cle' => '601:reponse:1', 'etape' => 'reponse', 'texte' => 'Bonjour, oui, le lundi convient.'] + $GLOBALS['suivi'][10];
MdSms::$envoyes = [];
http_response_code(200);
$r = oaEcrire('98', $c, ['action' => 'envoyer', 'ids' => [12]], $now);
ok('« envoyer » la réponse au client d’une offre qui attend : elle part', count(MdSms::$envoyes) === 1 && http_response_code() === 200 && $GLOBALS['suivi'][12]['etat'] === 'envoye', json_encode($r));
http_response_code(200);
$r = oaEcrire('98', $c, ['action' => 'envoyer', 'ids' => [10]], $now);
ok('la relance de cette offre, elle, attend toujours : 409', http_response_code() === 409 && count(MdSms::$envoyes) === 1);
http_response_code(200);

// « Relance seul » : la relance due d'une offre qui attend reste prévue, celle d'une offre dans le plafond part.
$GLOBALS['suivi'] = []; MdSms::$envoyes = [];
$reg2 = ['mode' => 2] + $reg;
$prevu = date('Y-m-d H:i:s', $now - 3600);
$pasRelance = static fn (int $id, int $offre): array => ['id' => (string) $id, 'shop_id' => '98', 'offre_id' => (string) $offre, 'cle' => $offre . ':relance1', 'etape' => 'relance1', 'canal' => 'sms',
    'etat' => 'prevu', 'a' => '+32470123456', 'objet' => 'SMS', 'texte' => 'Avez-vous pu consulter notre offre n° ' . $offre . ' ?', 'info' => null, 'raison' => null, 'prevu_le' => $prevu,
    'fait_le' => null, 'cree_le' => $prevu, 'maj_le' => $prevu];
$GLOBALS['suivi'][20] = $pasRelance(20, 601);
$GLOBALS['suivi'][21] = $pasRelance(21, 602);
$r = oaEnvoyerDus('98', $c, $reg2, $offres, $now);
ok('relance seule due d’une offre qui attend : rien ne part, le pas reste prévu (pas annulé)', count(MdSms::$envoyes) === 1 && str_contains(MdSms::$envoyes[0][1], '602')
    && $GLOBALS['suivi'][20]['etat'] === 'prevu' && ($r['601:relance1'] ?? '') === 'attend l’accord du siège', json_encode($r));
ok('la relance due d’une offre dans le plafond part', $GLOBALS['suivi'][21]['etat'] === 'envoye' && ($r['602:relance1'] ?? '') === 'envoyé');
ok('pendant l’attente, son heure suit le passage : elle ne devient pas « trop tard »', $GLOBALS['suivi'][20]['prevu_le'] === date('Y-m-d H:i:s', $now));
$GLOBALS['suivi'][20]['prevu_le'] = date('Y-m-d H:i:s', $now - 5 * 86400);
oaEnvoyerDus('98', $c, $reg2, $offres, $now);
ok('bloquée depuis 5 jours : toujours prévue, pas annulée « trop tard »', $GLOBALS['suivi'][20]['etat'] === 'prevu' && count(MdSms::$envoyes) === 1);
$GLOBALS['accords'][1]['etat'] = 'accorde';
$r = oaEnvoyerDus('98', $c, $reg2, $offres, $now + 600);
ok('accordée : la relance part au passage suivant', count(MdSms::$envoyes) === 2 && str_contains(MdSms::$envoyes[1][1], '601') && $GLOBALS['suivi'][20]['etat'] === 'envoye', json_encode($r));
$GLOBALS['accords'][1]['etat'] = 'attente';
// Douze relances bloquées ne retiennent pas les autres envois dus (revue finale) : sous « ORDER BY prevu_le LIMIT 12 »,
// elles prenaient toute la place et la relance libre vieillissait jusqu'à « trop tard ».
$GLOBALS['suivi'] = []; MdSms::$envoyes = [];
for ($i = 0; $i < 12; $i++) { $GLOBALS['suivi'][40 + $i] = ['cle' => '601:relance1:' . $i, 'prevu_le' => date('Y-m-d H:i:s', $now - 7200 + $i)] + $pasRelance(40 + $i, 601); }
$GLOBALS['suivi'][60] = ['prevu_le' => date('Y-m-d H:i:s', $now - 60)] + $pasRelance(60, 602);
$r = oaEnvoyerDus('98', $c, $reg2, $offres, $now);
ok('douze relances bloquées et une libre : la libre part', ($GLOBALS['suivi'][60]['etat'] ?? '') === 'envoye' && count(MdSms::$envoyes) === 1, json_encode($r, JSON_UNESCAPED_UNICODE));
ok('… les douze restent prévues (ni annulées, ni parties), à l’heure du passage',
    count(array_filter($GLOBALS['suivi'], static fn ($s) => (int) $s['offre_id'] === 601 && $s['etat'] === 'prevu' && $s['prevu_le'] === date('Y-m-d H:i:s', $now))) === 12
    && count(array_filter($r, static fn ($v) => $v === 'attend l’accord du siège')) === 12, json_encode($r, JSON_UNESCAPED_UNICODE));

/* --- l'e-mail de la boîte avec le PDF de l'offre -------------------------------------------------------------------- */

// La boîte du magasin : un serveur d'envoi sur un port fermé (une tentative d'envoi lèverait une erreur), pas d'IMAP.
$cFerme = $c + ['utilisateur' => 'gosselies@exemple.test', 'motDePasse' => 'x', 'imap' => bmServeur('127.0.0.1:1:aucune', ''), 'smtp' => bmServeur('127.0.0.1:1:aucune', '')];
$mailOffre = ['a' => 'marc7601@exemple.test', 'objet' => 'Notre offre n° 601', 'texte' => 'Bonjour, voici notre offre.', 'offre' => 601];
http_response_code(200);
try { $r = bmEnvoyerRoute('98', $cFerme, $mailOffre); } catch (Throwable $e) { $r = ['exception' => $e->getMessage()]; }
ok('un e-mail de la boîte avec le PDF d’une offre qui attend : 409, la même raison, aucun envoi tenté',
    http_response_code() === 409 && ($r['error'] ?? '') === "L’offre attend l’accord du siège (remise de 25{$NB}%, plafond 15{$NB}%).", http_response_code() . ' ' . json_encode($r));
http_response_code(200);
$GLOBALS['accords'][1]['etat'] = 'accorde';
$recuFichier = tempnam(sys_get_temp_dir(), 'oplsmtp');
$proc = proc_open([PHP_BINARY, __FILE__, '--smtp', $recuFichier], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubes);
$port = (int) trim((string) fgets($tubes[1]));
$cOuvert = ['smtp' => bmServeur('127.0.0.1:' . $port . ':aucune', '')] + $cFerme;
try { $r = bmEnvoyerRoute('98', $cOuvert, $mailOffre); } catch (Throwable $e) { $r = ['exception' => $e->getMessage()]; }
fclose($tubes[1]); fclose($tubes[2]); proc_close($proc);
$recu = (string) file_get_contents($recuFichier);
@unlink($recuFichier);
ok('la même offre, accordée : l’e-mail part avec son PDF', ($r['ok'] ?? false) === true && http_response_code() === 200 && str_contains($recu, 'application/pdf')
    && str_contains($recu, "filename*=UTF-8''Offre%20n%C2%B0%20601.pdf"), json_encode($r) . ' ' . strlen($recu));
$GLOBALS['accords'][1]['etat'] = 'attente';

// L'agent et la boîte disent la même chose : une relance par e-mail que la liste croyait libre (l'offre vient de passer au-
// dessus du plafond) est arrêtée par bmEnvoyer, et reste prévue : ni annulée, ni en échec.
$GLOBALS['suivi'] = []; MdSms::$envoyes = [];
$GLOBALS['suivi'][30] = ['canal' => 'email', 'a' => 'marc7601@exemple.test', 'objet' => 'Notre offre n° 601'] + $pasRelance(30, 601);
$listeAncienne = [$n(brute(601, 98, [[10, 38.0, 1, 10.0]])), $offres[1]];
$r = oaEnvoyerDus('98', $cFerme, $reg2, $listeAncienne, $now);
ok('relance par e-mail d’une offre qui attend, vue libre dans la liste : arrêtée par la boîte, toujours prévue', ($r['601:relance1'] ?? '') === 'attend l’accord du siège'
    && $GLOBALS['suivi'][30]['etat'] === 'prevu', json_encode($r) . ' ' . $GLOBALS['suivi'][30]['etat']);

/* --- le siège ------------------------------------------------------------------------------------------------------ */

$vider();
$GLOBALS['erp'][601] = brute(601, 98, [[10, 38.0, 1, 25.0]]);
$GLOBALS['erp'][701] = brute(701, 99, [[10, 38.0, 1, 18.5]]);
$GLOBALS['identite'] = ['role' => 'siege', 'source' => 'telephone', 'nom' => 'Claire Dubois'];
$a1 = accordPose(98, 601, 'attente', 25.0, null, '2026-12-12 09:00:00');
$a2 = accordPose(99, 701, 'attente', 18.5, null, '2026-12-11 09:00:00');
$a3 = accordPose(98, 602, 'refuse', 30.0, 'Trop', '2026-12-01 09:00:00', date('Y-m-d H:i:s', time() - 2 * 86400));
$a4 = accordPose(98, 603, 'accorde', 20.0, null, '2026-10-01 09:00:00', date('Y-m-d H:i:s', time() - 40 * 86400));
$r = smRoute('GET', '/commercial/accords');
ok('GET /commercial/accords : le plafond, les attentes (la plus ancienne d’abord), les décisions de 30 jours', ($r['plafond'] ?? null) === 15.0
    && array_column($r['attente'] ?? [], 'id') === [$a2, $a1] && array_column($r['decides'] ?? [], 'id') === [$a3], json_encode($r));
$l = $r['attente'][1] ?? [];
ok('une ligne : magasin par son nom, offre, client, total, pourcentage, dates', ($l['magasin'] ?? '') === 'Gosselies' && $l['shop'] === '98' && $l['offre_id'] === 601
    && $l['offre_nom'] === 'Lunch 601' && $l['client_nom'] === 'Cabinet 7601' && $l['total'] === 285.0 && $l['pct'] === 25.0 && $l['etat'] === 'attente'
    && $l['motif'] === null && $l['demande_le'] === '2026-12-12 09:00:00' && $l['decide_le'] === null && $l['decide_par'] === null, json_encode($l));
$GLOBALS['corps'] = ['decision' => 'refuse', 'motif' => '  '];
$r = smRoute('POST', '/commercial/accords/' . $a1);
ok('refuser sans motif : 422 (U+00A0 avant « : »)', http_response_code() === 422 && $GLOBALS['accords'][$a1]['etat'] === 'attente'
    && ($r['error'] ?? '') === "Dites pourquoi l’accord est refusé{$NB}: le magasin lira ce motif.");
http_response_code(200);
$GLOBALS['corps'] = ['decision' => 'peut-etre'];
smRoute('POST', '/commercial/accords/' . $a1);
ok('une décision inconnue : 422', http_response_code() === 422);
http_response_code(200);
$GLOBALS['corps'] = ['decision' => 'accorde'];
$r = smRoute('POST', '/commercial/accords/' . $a1);
ok('accorder sans le pourcentage lu : 422, la demande attend toujours', http_response_code() === 422 && $GLOBALS['accords'][$a1]['etat'] === 'attente', json_encode($r, JSON_UNESCAPED_UNICODE));
http_response_code(200);
$GLOBALS['corps'] = ['decision' => 'accorde', 'pct' => 25];
$r = smRoute('POST', '/commercial/accords/' . $a1);
ok('accorder : decide_par est l’utilisateur de la session', ($r['ok'] ?? false) === true && $GLOBALS['accords'][$a1]['etat'] === 'accorde'
    && $GLOBALS['accords'][$a1]['decide_par'] === 'Claire Dubois' && $GLOBALS['accords'][$a1]['decide_le'] !== null && ($r['accord']['decide_par'] ?? '') === 'Claire Dubois', json_encode($r));
$GLOBALS['corps'] = ['decision' => 'refuse', 'motif' => 'Non', 'pct' => 25];
smRoute('POST', '/commercial/accords/' . $a1);
ok('décider deux fois : 409', http_response_code() === 409 && $GLOBALS['accords'][$a1]['etat'] === 'accorde');
http_response_code(200);
smRoute('POST', '/commercial/accords/999');
ok('une demande inconnue : 404', http_response_code() === 404);
http_response_code(200);
// La décision porte sur le pourcentage que le siège a lu (revue finale, Important 1) : le magasin a monté sa remise entre-temps.
$b1 = accordPose(98, 601, 'attente', 25.0);
$GLOBALS['erp'][601] = brute(601, 98, [[10, 38.0, 1, 40.0]]);
$GLOBALS['accords'][$b1]['pct'] = '40.00';
$GLOBALS['corps'] = ['decision' => 'accorde', 'pct' => 25];
$r = smRoute('POST', '/commercial/accords/' . $b1);
ok('accorder 25 % quand la demande dit 40 % : 409, « La demande a changé (remise de 40 %) : relisez avant de décider. »', http_response_code() === 409
    && ($r['error'] ?? '') === "La demande a changé (remise de 40{$NB}%){$NB}: relisez avant de décider.", json_encode($r, JSON_UNESCAPED_UNICODE));
ok('… la demande attend toujours, à 40 %', $GLOBALS['accords'][$b1]['etat'] === 'attente' && $GLOBALS['accords'][$b1]['pct'] === '40.00' && $GLOBALS['accords'][$b1]['decide_le'] === null);
http_response_code(200);
$GLOBALS['corps'] = ['decision' => 'accorde', 'pct' => 40.004];
smRoute('POST', '/commercial/accords/' . $b1);
ok('le pourcentage lu, à 0,005 près : accordé', http_response_code() === 200 && $GLOBALS['accords'][$b1]['etat'] === 'accorde');
// L'offre relue dans TF Buddy au moment de décider : convertie, supprimée ou revenue dans le plafond, la demande n'a plus lieu d'être.
$plusLieu = "Cette demande n’a plus lieu d’être{$NB}: l’offre a changé.";
foreach ([['convertie', 602, brute(602, 98, [[10, 38.0, 1, 25.0]], ['status' => 1])], ['archivée', 603, brute(603, 98, [[10, 38.0, 1, 25.0]], ['active' => 0])],
    ['supprimée dans TF Buddy', 604, null], ['revenue dans le plafond', 605, brute(605, 98, [[10, 38.0, 1, 10.0]])], ['d’un autre magasin', 606, brute(606, 99, [[10, 38.0, 1, 25.0]])]] as [$quoi, $oid, $brute]) {
    if ($brute !== null) { $GLOBALS['erp'][$oid] = $brute; }
    $d = accordPose(98, $oid, 'attente', 25.0);
    $GLOBALS['corps'] = ['decision' => 'accorde', 'pct' => 25];
    http_response_code(200);
    $r = smRoute('POST', '/commercial/accords/' . $d);
    ok("décider sur une offre $quoi : 409, la demande est retirée", http_response_code() === 409 && ($r['error'] ?? '') === $plusLieu && !isset($GLOBALS['accords'][$d]), json_encode($r, JSON_UNESCAPED_UNICODE));
}
http_response_code(200);
$GLOBALS['erp'][607] = brute(607, 98, [[10, 38.0, 1, 25.0]]);
$d = accordPose(98, 607, 'attente', 25.0);
$GLOBALS['erpPanne'] = true;
$GLOBALS['corps'] = ['decision' => 'accorde', 'pct' => 25];
smRoute('POST', '/commercial/accords/' . $d);
ok('TF Buddy injoignable au moment de décider : la décision passe (une panne ne bloque pas)', http_response_code() === 200 && $GLOBALS['accords'][$d]['etat'] === 'accorde');
$GLOBALS['erpPanne'] = false;
$GLOBALS['identite'] = null;
$GLOBALS['corps'] = ['decision' => 'refuse', 'motif' => 'Remise trop forte pour un lunch', 'pct' => 18.5];
smRoute('POST', '/commercial/accords/' . $a2);
ok('refuser avec un motif, sans session (accès ouvert) : decide_par « siège »', $GLOBALS['accords'][$a2]['etat'] === 'refuse' && $GLOBALS['accords'][$a2]['motif'] === 'Remise trop forte pour un lunch'
    && $GLOBALS['accords'][$a2]['decide_par'] === 'siège');
$GLOBALS['corps'] = ['plafond' => 120];
smRoute('PUT', '/commercial/accords/plafond');
ok('plafond 120 : 422', http_response_code() === 422 && !isset($GLOBALS['reglages']['offres_plafond_remise']));
http_response_code(200);
$GLOBALS['corps'] = ['plafond' => 'beaucoup'];
smRoute('PUT', '/commercial/accords/plafond');
ok('plafond illisible : 422', http_response_code() === 422);
http_response_code(200);
$GLOBALS['corps'] = ['plafond' => 12.5];
$r = smRoute('PUT', '/commercial/accords/plafond');
ok('plafond 12,5 : écrit, relu', ($r['plafond'] ?? null) === 12.5 && smRoute('GET', '/commercial/accords/plafond') === ['plafond' => 12.5]);
$GLOBALS['accords'] = [];
accordPose(98, 601, 'attente', 25.0); accordPose(98, 602, 'attente', 25.0); accordPose(98, 603, 'refuse', 25.0);
ok('ep_sm_alertes compte les accords en attente', (ep_sm_alertes()['accords'] ?? null) === 2);
// Un plafond relevé au-dessus d'une demande : elle n'est plus à décider, ni dans la liste ni dans la pastille.
$aBas = accordPose(98, 604, 'attente', 18.0);
$GLOBALS['reglages']['offres_plafond_remise'] = 20;
$r = smRoute('GET', '/commercial/accords');
ok('plafond relevé à 20 : la demande à 18 % quitte « À décider »', !in_array($aBas, array_column($r['attente'] ?? [], 'id'), true) && count($r['attente'] ?? []) === 2, json_encode($r['attente'] ?? null));
ok('… et la pastille', (ep_sm_alertes()['accords'] ?? null) === 2);
$GLOBALS['reglages']['offres_plafond_remise'] = 18;
ok('plafond à 18 : 18 % pile n’est plus à décider non plus', (ep_sm_alertes()['accords'] ?? null) === 2);
$GLOBALS['reglages']['offres_plafond_remise'] = 17.99;
ok('plafond à 17,99 : elle revient', (ep_sm_alertes()['accords'] ?? null) === 3 && count(smRoute('GET', '/commercial/accords')['attente'] ?? []) === 3);
unset($GLOBALS['accords'][$aBas]);
$GLOBALS['panne'] = true;
ok('accords illisibles : la pastille dit 0, les alertes répondent', (ep_sm_alertes()['accords'] ?? null) === 0);
$journalLu();

/* --- le franchisé -------------------------------------------------------------------------------------------------- */

$vider();
$GLOBALS['erp'][601] = brute(601, 98, [[10, 38.0, 1, 25.0]]);
$GLOBALS['erp'][602] = brute(602, 98, [[10, 38.0, 1, 10.0]]);
$GLOBALS['erp'][701] = brute(701, 99, [[10, 38.0, 1, 25.0]]);
$GLOBALS['corps'] = ['shop' => 98, 'id' => 701];
$r = oplRoute('POST', '/dashboard/offres-accord');
ok('POST /dashboard/offres-accord d’une offre d’un autre magasin : 404', http_response_code() === 404 && $GLOBALS['accords'] === []);
http_response_code(200);
$GLOBALS['corps'] = ['shop' => 98, 'id' => 602];
oplRoute('POST', '/dashboard/offres-accord');
ok('une offre dans le plafond : 422', http_response_code() === 422 && $GLOBALS['accords'] === []);
http_response_code(200);
$GLOBALS['corps'] = ['shop' => 98, 'id' => 601];
$r = oplRoute('POST', '/dashboard/offres-accord');
ok('une offre à demander : la demande part', http_response_code() === 200 && count($GLOBALS['accords']) === 1 && ($r['accord']['etat'] ?? '') === 'attente', json_encode($r));
oplRoute('POST', '/dashboard/offres-accord');
ok('une demande attend déjà : 409', http_response_code() === 409 && count($GLOBALS['accords']) === 1);
http_response_code(200);
$GLOBALS['accords'][1]['etat'] = 'accorde';
oplRoute('POST', '/dashboard/offres-accord');
ok('déjà couverte par un accord : 409', http_response_code() === 409 && count($GLOBALS['accords']) === 1);
http_response_code(200);
$GLOBALS['accords'][1]['etat'] = 'refuse'; $GLOBALS['accords'][1]['motif'] = 'Trop';
$r = oplRoute('POST', '/dashboard/offres-accord');
ok('après un refus : une nouvelle demande part', http_response_code() === 200 && count($GLOBALS['accords']) === 2);
$_GET = ['shop' => '98'];
$r = oplRoute('GET', '/dashboard/offres-accord');
$a = (array) ($r['accords'] ?? []);
ok('GET /dashboard/offres-accord : le plafond et la dernière demande de chaque offre', ($r['plafond'] ?? null) === 15.0 && array_keys($a) === [601]
    && $a[601] === ['etat' => 'attente', 'pct' => 25.0, 'motif' => null, 'demande' => $GLOBALS['accords'][2]['demande_le'], 'decide' => null], json_encode($r));
$_GET = [];
oplRoute('GET', '/dashboard/offres-accord');
ok('GET sans magasin : 400', http_response_code() === 400);
http_response_code(200);
ok('une autre adresse n’est pas la sienne', oplRoute('GET', '/dashboard/offres-client') === null);

@unlink($JOURNAL);
ob_end_clean();
echo "$reussis réussis, $echecs échecs\n";
exit($echecs > 0 ? 1 : 0);
