#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Les tâches du bureau (18/12/2026, maquette docs/maquettes/helpdesk-nouvelle-tache, « Coder avec les recos ») : le
 * bureau crée une demande pour un consultant ou pour le franchisé. Sur une base SQLite en mémoire, sans réseau : TF Buddy
 * et SMSAPI sont des doublures.
 *
 *   php consultant/bin/tests_helpdesk_taches.php
 *
 * Ce qui doit rester vrai : une tâche pour un consultant part SANS shop_id, est attribuée à ce consultant et passe
 * « En cours » ; le cockpit garde son magasin, et le magasin ne la voit jamais ; une tâche pour le franchisé part sous son
 * magasin et s'y lit « du bureau » ; un SMS part au consultant (son numéro de « SMS au bureau ») ou au franchisé (suTel) ;
 * sans réponse de TF Buddy, « issue incertaine », un seul envoi ; la réponse du franchisé est gardée au cockpit, pour son
 * magasin seulement.
 */

set_error_handler(static fn (int $n, string $m): bool => str_contains($m, 'http_response_code'), E_WARNING);

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

final class Db
{
    public static ?PDO $p = null;
    public static function pdo(): PDO
    {
        if (!self::$p) { self::$p = new PDO('sqlite::memory:'); self::$p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); }
        return self::$p;
    }
    public static function fx(string $q): string
    {
        $q = str_replace('INT AUTO_INCREMENT PRIMARY KEY', 'INTEGER PRIMARY KEY AUTOINCREMENT', $q);
        $q = (string) preg_replace('/,\s*(UNIQUE )?KEY \w+ \([^)]*\)/', '', $q);
        $q = (string) preg_replace('/ON DUPLICATE KEY UPDATE (\w+) = VALUES\(\w+\)/', 'ON CONFLICT DO UPDATE SET $1 = excluded.$1', $q);
        return $q;
    }
    public static function exec(string $q, array $a = []): int { if (str_starts_with(trim($q), 'ALTER')) { try { self::pdo()->exec($q); } catch (Throwable $e) {} return 0; } $s = self::pdo()->prepare(self::fx($q)); $s->execute($a); return $s->rowCount(); }
    public static function rows(string $q, array $a = []): array { $s = self::pdo()->prepare($q); $s->execute($a); return $s->fetchAll(PDO::FETCH_ASSOC); }
    public static function row(string $q, array $a = []): ?array { $r = self::rows($q, $a); return $r[0] ?? null; }
}
function body(): array { return $GLOBALS['corps'] ?? []; }
$REGLAGES = ['helpdeskSms' => ['actif' => true, 'destinataires' => [['nom' => 'Sam', 'tel' => '+48725038049'], ['nom' => 'Pierre Boseret', 'tel' => '0470 12 34 56']]]];
function setting(string $k, mixed $d = null): mixed { return $GLOBALS['REGLAGES'][$k] ?? $d; }
function settingEcrire(string $k, mixed $v): void { $GLOBALS['REGLAGES'][$k] = $v; }
$JOURNAL = [];
function journalAdd(string $actor, string $kind, ?string $project, string $message): void { $GLOBALS['JOURNAL'][] = $message; }
function accesIdentite(): array { return ['nom' => 'Sam V.']; }
function viMagasins(): array { return ['4' => ['id' => '4', 'nom' => 'Atelier by Harmonie - Sombreffe', 'court' => 'Sombreffe'], '7' => ['id' => '7', 'nom' => 'Atelier by - Halle', 'court' => 'Halle']]; }
function frVal(mixed $v): string { return is_scalar($v) ? trim((string) $v) : ''; }
function vrcDeballer(mixed $d, array $cles = []): ?array
{
    if (!is_array($d) || $d === []) { return null; }
    foreach ($cles as $k) { if (isset($d[$k]) && is_array($d[$k]) && !array_is_list($d[$k])) { $d = $d[$k]; } }
    return array_is_list($d) ? null : $d;
}
/** La liste des consultants, telle que franchises.php la lit (frCkConsultants). */
function frCkConsultants(?array $moi, mixed $liste): array
{
    $out = [];
    foreach (PanelApi::liste(is_array($liste) ? $liste : []) as $c) {
        if (isset($c['is_active']) && (string) $c['is_active'] === '0') { continue; }
        $id = (int) ($c['membership_id'] ?? 0);
        $out[$id] = ['id' => $id, 'nom' => trim($c['first_name'] . ' ' . mb_substr((string) $c['last_name'], 0, 1) . '.')];
    }
    return $out;
}

/** TF Buddy : POST /cases rend la demande créée (id 700, puis 701…) ; les envois sont notés. */
final class PanelApi
{
    public static ?string $lastError = null;
    public static ?string $jetonImpose = 'jeton-admin';
    public static array $envois = [];
    public static int $prochain = 700;
    public static ?array $echecCases = null;
    public static array $cases = [];
    public static function configured(): bool { return true; }
    public static function liste(mixed $r): array { return is_array($r) && isset($r['data']) && is_array($r['data']) ? $r['data'] : []; }
    public static function get(string $path): mixed
    {
        if ($path === '/panel/consultants') { return ['data' => [['membership_id' => 31, 'first_name' => 'Pierre', 'last_name' => 'Boseret', 'is_active' => 1], ['membership_id' => 32, 'first_name' => 'Anne', 'last_name' => 'Ancienne', 'is_active' => 0]]]; }
        return ['data' => self::$cases];
    }
    public static function envoi(string $m, string $path, array $corps): array
    {
        self::$envois[] = [$m, $path, $corps];
        if ($m === 'POST' && $path === '/cases' && self::$echecCases !== null) { self::$lastError = self::$echecCases[0]; return [false, self::$echecCases[1]]; }
        if ($m === 'POST' && $path === '/cases') {
            $id = self::$prochain++;
            self::$cases[] = ['id' => $id, 'ref' => 'CASE-20261218-' . $id, 'shop_id' => $corps['shop_id'] ?? null, 'title' => $corps['title'], 'description' => $corps['description'], 'area_key' => $corps['area_key'], 'status' => 'NEW', 'created_at' => '2026-12-18 10:00:0' . ($id % 10)];
            return [true, ['data' => end(self::$cases)]];
        }
        return [true, ['ok' => true]];
    }
}
final class MdSms
{
    public static array $partis = [];
    public static function configured(): bool { return true; }
    public static function envoyer(string $tel, string $texte, string $from = ''): array { self::$partis[] = ['a' => $tel, 'texte' => $texte]; return [true, 'id' . count(self::$partis)]; }
}
function suTel(string $shop, ?array $regle = null): array { return ['4' => ['tel' => '+32470999888'], '7' => ['tel' => '+32470777666']][$shop] ?? ['tel' => null]; }
function suLangue(string $shop, ?array $regle = null): string { return $shop === '7' ? 'nl' : 'fr'; }
require __DIR__ . '/../../shared/src/sms.php';
require __DIR__ . '/../src/helpdesk.php';

function tache(array $c): array
{
    $GLOBALS['corps'] = $c + ['domaine' => 'product', 'titre' => 'Vérifier la bûche praliné au labo', 'description' => 'À la visite de lundi : goûter la bûche praliné.', 'photos' => [], 'jours' => 5];
    return wr_helpdesk_tache();
}
$posts = static fn (): array => array_values(array_filter(PanelApi::$envois, static fn ($e) => $e[0] === 'POST' && $e[1] === '/cases'));

echo "Les refus avant tout envoi\n";
foreach ([[['pour' => 'x', 'shop' => 4, 'qui' => 31], 'pour qui'], [['pour' => 'consultant', 'shop' => 99, 'qui' => 31], 'magasin inconnu'], [['pour' => 'consultant', 'shop' => 4], 'sans consultant'],
    [['pour' => 'consultant', 'shop' => 4, 'qui' => 32], 'consultant inactif'], [['pour' => 'franchise', 'shop' => 4, 'jours' => 3], 'délai hors liste'], [['pour' => 'franchise', 'shop' => 4, 'titre' => ''], 'sans titre'],
    [['pour' => 'franchise', 'shop' => 4, 'photos' => ['a', 'b', 'c', 'd', 'e']], 'cinq photos']] as [$c, $nom]) {
    $r = tache($c);
    verifie('refusée (' . $nom . ') : rien ne part', $r['ok'] === false && $posts() === [], json_encode($r, JSON_UNESCAPED_UNICODE));
}

echo "Pour un consultant\n";
$r = tache(['pour' => 'consultant', 'shop' => 4, 'qui' => 31]);
verifie('créée', $r['ok'] === true && $r['id'] === 700, json_encode($r, JSON_UNESCAPED_UNICODE));
$p = $posts()[0][2] ?? [];
verifie('envoyée sans shop_id', !array_key_exists('shop_id', $p), json_encode($p));
verifie('le texte dit qui l’a créée, pour qui, et le magasin', str_contains($p['description'] ?? '', 'Tâche du bureau, de Sam V., pour Pierre B. (magasin Sombreffe)'), $p['description'] ?? '');
verifie('attribuée au consultant (membership_id) et passée « En cours »', in_array(['PATCH', '/cases/700/consultant', ['consultant_id' => 31]], PanelApi::$envois, true) && in_array(['PATCH', '/cases/700/status', ['status' => 'IN_PROGRESS']], PanelApi::$envois, true));
$t = Db::row('SELECT * FROM con_hdk_tache WHERE case_id = 700');
verifie('le cockpit garde le magasin, pour qui, par qui', $t !== null && $t['pour'] === 'consultant' && $t['shop_id'] === '4' && $t['qui_nom'] === 'Pierre B.' && (int) $t['qui_id'] === 31 && $t['par'] === 'Sam V.', json_encode($t));
$d = Db::row('SELECT * FROM con_hdk_demande WHERE case_id = 700');
verifie('la date limite : 5 jours, par Sam V.', $d !== null && (int) $d['delai_jours'] === 5 && $d['echeance'] === date('Y-m-d', strtotime('+5 days')) && $d['echeance_par'] === 'Sam V.', json_encode($d));
verifie('un SMS à Pierre seul (son numéro de SMS au bureau)', array_column(MdSms::$partis, 'a') === ['0470 12 34 56'] || array_column(MdSms::$partis, 'a') === ['+32470123456'], json_encode(MdSms::$partis));
$sms = MdSms::$partis[0]['texte'] ?? '';
verifie('le SMS : tâche du bureau, magasin, sujet, de qui, titre, date limite, sans lien', str_starts_with($sms, "Tache du bureau - Sombreffe (Produit), de Sam V.\nVérifier la buche praliné au labo\n") && str_contains($sms, 'Avant le ' . date('d/m', strtotime('+5 days'))) && !preg_match('~https?://~', $sms), $sms);
verifie('le journal le dit', str_contains(end($JOURNAL), 'Tâche du bureau CASE-20261218-700 pour Pierre B. (Sombreffe)'), end($JOURNAL));

echo "Pour le franchisé\n";
MdSms::$partis = [];
$r = tache(['pour' => 'franchise', 'shop' => '7', 'domaine' => 'social_media', 'titre' => 'Envoyer 6 photos des quiches', 'description' => 'Pour le post de la semaine prochaine.', 'jours' => 10]);
verifie('créée', $r['ok'] === true && $r['id'] === 701, json_encode($r, JSON_UNESCAPED_UNICODE));
$p = $posts()[1][2] ?? [];
verifie('rangée sous son magasin', ($p['shop_id'] ?? null) === 7, json_encode($p));
verifie('pas d’attribution à un consultant', !in_array('/cases/701/consultant', array_column(PanelApi::$envois, 1), true));
verifie('le SMS au GSM du franchisé, en néerlandais (Halle)', (MdSms::$partis[0]['a'] ?? '') === '+32470777666' && str_starts_with(MdSms::$partis[0]['texte'], "L'Atelier By - Het kantoor vraagt u") && str_contains(MdSms::$partis[0]['texte'], 'Aanvraag aan het kantoor'), json_encode(MdSms::$partis));
verifie('le SMS en français', str_starts_with(hdkSmsTacheFranchiseTexte('Titre', 'Texte', '2026-12-23'), "L'Atelier By - Le bureau vous confie une tache \"Titre\" : Texte Avant le 23/12."), hdkSmsTacheFranchiseTexte('Titre', 'Texte', '2026-12-23'));

echo "Ce que voit le magasin\n";
$L = [['id' => 700, 'shop' => ''], ['id' => 701, 'shop' => '7'], ['id' => 650, 'shop' => '7']];
$V = hdkFiltrerMagasin($L);
verifie('la tâche du consultant n’y est jamais ; celle du franchisé dit « du bureau »', array_column($V, 'id') === [701, 650] && ($V[0]['tache']['du'] ?? '') === 'bureau' && ($V[0]['tache']['par'] ?? '') === 'Sam V.' && !isset($V[1]['tache']), json_encode($V));
$V2 = hdkFiltrerMagasin([['id' => 700, 'titre' => 'sans clé shop'], ['id' => 650]]);
verifie('même sans clé « shop » (les demandes de l’Assistance)', array_column($V2, 'id') === [650], json_encode($V2));
$_GET['shop'] = '4';
$M = ep_helpdesk_magasin();
verifie('GET /helpdesk/magasin : la tâche du consultant, rendue sans magasin par TF Buddy, n’y est pas', !in_array(700, array_column($M['demandes'], 'id'), true), json_encode(array_column($M['demandes'], 'id')));

echo "Au cockpit\n";
$D = ep_helpdesk_demandes();
$x = array_values(array_filter($D['demandes'], static fn ($d) => $d['id'] === 700))[0] ?? null;
verifie('la tâche du consultant porte son magasin et « tache »', $x !== null && $x['shop'] === '4' && $x['magasin'] === 'Atelier by Harmonie - Sombreffe' && ($x['tache']['pour'] ?? '') === 'consultant' && ($x['tache']['qui'] ?? '') === 'Pierre B.', json_encode($x, JSON_UNESCAPED_UNICODE));
$E = ep_helpdesk_equipe();
verifie('GET /helpdesk/consultants : l’équipe active seulement', $E['consultants'] === [['id' => 31, 'nom' => 'Pierre B.']], json_encode($E));

echo "La réponse du franchisé\n";
MdSms::$partis = [];
$r = hdkRepondreTache(4, 701, 'Les photos arrivent');
verifie('un autre magasin ne répond pas (404)', $r['ok'] === false, json_encode($r));
$r = hdkRepondreTache(7, 700, 'x');
verifie('une tâche de consultant ne se répond pas', $r['ok'] === false, json_encode($r));
$r = hdkRepondreTache(7, 701, '  ');
verifie('une réponse vide est refusée', $r['ok'] === false);
$r = hdkRepondreTache(7, 701, 'Les six photos sont dans les pièces jointes.');
$t = Db::row('SELECT reponse, reponse_le FROM con_hdk_tache WHERE case_id = 701');
verifie('gardée au cockpit, avec son heure', $r['ok'] === true && $t['reponse'] === 'Les six photos sont dans les pièces jointes.' && $t['reponse_le'] !== null, json_encode($t));
verifie('un SMS à qui l’a créée (Sam)', array_column(MdSms::$partis, 'a') === ['+48725038049'] && str_starts_with(MdSms::$partis[0]['texte'], 'Réponse du franchisé - Halle'), json_encode(MdSms::$partis));
$V = hdkFiltrerMagasin([['id' => 701, 'shop' => '7']]);
verifie('le magasin la relit', ($V[0]['tache']['reponse'] ?? '') === 'Les six photos sont dans les pièces jointes.');

echo "Dans le plan d'action (18/12/2026)\n";
Db::exec('CREATE TABLE con_visite_action (id INTEGER PRIMARY KEY AUTOINCREMENT, client_id TEXT, shop_id TEXT, visite_id INTEGER, point_ref TEXT, titre TEXT, detail TEXT, priorite TEXT, assigne TEXT, echeance TEXT, statut TEXT, cree_par TEXT, cree_le TEXT, maj_le TEXT)');
Db::exec('CREATE TABLE con_visite_action_evt (id INTEGER PRIMARY KEY AUTOINCREMENT, plan_id INTEGER, quand TEXT, qui TEXT, de_statut TEXT, vers_statut TEXT, commentaire TEXT)');
$n0 = count($posts());
$r = tache(['pour' => 'consultant', 'shop' => 4, 'qui' => 31, 'plan' => true, 'jours' => 14]);
verifie('pour un consultant : refusée, rien ne part', $r['ok'] === false && count($posts()) === $n0 && str_contains($r['error'], 'seule une tâche pour le franchisé'), json_encode($r, JSON_UNESCAPED_UNICODE));
$r = tache(['pour' => 'franchise', 'shop' => 4, 'plan' => true, 'jours' => 5]);
verifie('une date limite hors des échéances du plan (5 j) : refusée', $r['ok'] === false && count($posts()) === $n0 && str_contains($r['error'], '7, 14, 30, 60, 90'), json_encode($r, JSON_UNESCAPED_UNICODE));
$r = tache(['pour' => 'franchise', 'shop' => 4, 'plan' => true, 'jours' => 60, 'titre' => 'Repeindre la vitrine', 'description' => 'Le blanc s’écaille à gauche.']);
$cid = (int) ($r['id'] ?? 0);
$A = Db::rows('SELECT * FROM con_visite_action');
verifie('créée, avec une action du plan', $r['ok'] === true && count($A) === 1 && $r['action'] === (int) $A[0]['id'] && str_contains($r['avertissement'], 'au plan d’action (PA-' . $A[0]['id'] . ')'), json_encode($r, JSON_UNESCAPED_UNICODE));
$a = $A[0] ?? [];
verifie('l’action : sans visite, pour le franchisé, P1, la même échéance (60 j), son numéro de demande', ($a['client_id'] ?? '') === 'hdk-tache-' . $cid && ($a['point_ref'] ?? '') === 'hdk-' . $cid && $a['visite_id'] === null
    && $a['shop_id'] === '4' && $a['assigne'] === 'franchise' && $a['priorite'] === 'P1' && $a['statut'] === 'ouvert' && $a['echeance'] === date('Y-m-d', strtotime('+60 days'))
    && $a['titre'] === 'Repeindre la vitrine' && str_starts_with((string) $a['detail'], 'Tâche du bureau CASE-') && $a['cree_par'] === 'Sam V.', json_encode($a, JSON_UNESCAPED_UNICODE));
verifie('la date limite de la demande est cette échéance', (int) Db::row('SELECT delai_jours FROM con_hdk_demande WHERE case_id = ?', [$cid])['delai_jours'] === 60);
verifie('son premier pas : « tâche du bureau »', Db::row('SELECT commentaire FROM con_visite_action_evt WHERE plan_id = ?', [(int) $a['id']])['commentaire'] === 'tâche du bureau');
verifie('jamais deux fois', hdkTacheAuPlan($cid, 'x', '4', 'Repeindre', '', '2027-01-01', 'Sam V.') === (int) $a['id'] && count(Db::rows('SELECT id FROM con_visite_action')) === 1);
$r = tache(['pour' => 'franchise', 'shop' => 4, 'jours' => 10]);
verifie('sans la case : aucune action', $r['ok'] === true && count(Db::rows('SELECT id FROM con_visite_action')) === 1 && $r['action'] === null);
verifie('les échéances du plan sont données à l’écran', ep_helpdesk_equipe()['delaisPlan'] === [7, 14, 30, 60, 90]);

echo "Sans réponse de TF Buddy\n";
PanelApi::$envois = []; PanelApi::$echecCases = ['pas de réponse (HTTP 0)', null];
$r = tache(['pour' => 'franchise', 'shop' => 4]);
verifie('504 « issue incertaine », un seul envoi, rien de gardé', $r['ok'] === false && !empty($r['incertain']) && count($posts()) === 1 && Db::row('SELECT COUNT(*) n FROM con_hdk_tache')['n'] == 4, json_encode($r, JSON_UNESCAPED_UNICODE));
PanelApi::$envois = []; PanelApi::$echecCases = ['HTTP 422', ['message' => 'title too long']];
$r = tache(['pour' => 'franchise', 'shop' => 4]);
verifie('un refus dit en clair', $r['ok'] === false && str_contains($r['error'], 'title too long') && empty($r['incertain']), json_encode($r, JSON_UNESCAPED_UNICODE));
PanelApi::$echecCases = null;

echo "\n" . $ok . ' ok, ' . $ko . " KO\n";
exit($ko > 0 ? 1 : 0);
