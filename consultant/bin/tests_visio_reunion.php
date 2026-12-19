#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * La visio (18/12/2026, consultant/src/visio_reunion.php et helpdesk_courriels.php) — sur une base SQLite, sans réseau.
 *
 *   php consultant/bin/tests_visio_reunion.php
 *
 * Ce qui doit rester vrai : un lien par participant, qui n'ouvre que sa visio, et plus du tout une fois retiré ; aucun lien
 * (jeton) dans ce que le cockpit lit ; à la création, les demandes ouvertes du magasin sont cochées ; une demande envoyée
 * depuis la page devient un sujet de la visio, avec son heure et qui l'a envoyée ; le compte rendu renvoie réponses et
 * statuts au helpdesk une seule fois (rejoué : rien en double), met les actions au plan avec pour qui elles sont, part à
 * chaque participant, puis se ferme ; une action du franchiseur ne se corrige pas par le magasin ; « Terminer l'action »
 * exige une preuve (capture ou courriel reçu à helpdesk@), et la confirmation part une fois, de helpdesk@.
 */

ob_start();
set_error_handler(static fn (int $n, string $m): bool => str_contains($m, 'http_response_code') || str_contains($m, 'headers already sent'), E_WARNING);

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

// --- doublures ------------------------------------------------------------------------------------------------------
final class Db
{
    public static ?PDO $p = null;
    public static function config(): array { return []; }
    public static function pdo(): PDO
    {
        if (!self::$p) {
            self::$p = new PDO('sqlite::memory:'); self::$p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            self::$p->sqliteCreateFunction('FIELD', static function (...$a): int { $x = array_shift($a); $i = array_search($x, $a, false); return $i === false ? 0 : $i + 1; });
        }
        return self::$p;
    }
    public static function fx(string $q): string
    {
        $q = str_replace('INT AUTO_INCREMENT PRIMARY KEY', 'INTEGER PRIMARY KEY AUTOINCREMENT', $q);
        $q = (string) preg_replace('/,\s*(UNIQUE )?KEY \w+ \([^)]*\)/', '', $q);
        $q = (string) preg_replace('/ AFTER \w+/', '', $q);
        if (str_contains($q, ' ON DUPLICATE KEY UPDATE value = VALUES(value)')) { $q = str_replace(['INSERT INTO', ' ON DUPLICATE KEY UPDATE value = VALUES(value)'], ['INSERT OR REPLACE INTO', ''], $q); }
        if (str_contains($q, ' ON DUPLICATE KEY UPDATE value = value')) { $q = str_replace(['INSERT INTO', ' ON DUPLICATE KEY UPDATE value = value'], ['INSERT OR IGNORE INTO', ''], $q); }
        $q = (string) preg_replace('/ON DUPLICATE KEY UPDATE (\w+) = VALUES\(\w+\)/', 'ON CONFLICT DO UPDATE SET $1 = excluded.$1', $q);
        return (string) preg_replace('/\)\s*ENGINE=.*$/s', ')', $q);
    }
    public static function exec(string $q, array $a = []): int
    {
        if (str_starts_with(trim($q), 'ALTER')) { try { self::pdo()->exec($q); } catch (Throwable $e) {} return 0; }
        $s = self::pdo()->prepare(self::fx($q)); $s->execute($a); return $s->rowCount();
    }
    public static function rows(string $q, array $a = []): array { $s = self::pdo()->prepare($q); $s->execute($a); return $s->fetchAll(PDO::FETCH_ASSOC); }
    public static function row(string $q, array $a = []): ?array { $r = self::rows($q, $a); return $r[0] ?? null; }
}
function body(): array { return $GLOBALS['corps'] ?? []; }
function setting(string $k, mixed $d = null): mixed
{
    $r = Db::row('SELECT value FROM ceo_app_setting WHERE k = ?', [$k]);
    return $r === null ? $d : json_decode((string) $r['value'], true);
}
function settingEcrire(string $k, mixed $v): void { viSettingSet($k, $v); }
$CLES = [];
function erpCle(string $nom): string { return (string) ($GLOBALS['CLES'][$nom] ?? ''); }
$JOURNAL = [];
function journalAdd(string $actor, string $kind, ?string $project, string $message): void { $GLOBALS['JOURNAL'][] = $message; }
function ep_stores(): array
{
    return [['id' => '4', 'nom' => 'Atelier by Exemple - Sombreffe', 'status' => 'Ouvert', 'zone' => 'Namur', 'fr' => 'Jeanne Exemple'],
            ['id' => '7', 'nom' => 'Atelier by Autre - Halle', 'status' => 'Ouvert', 'zone' => 'Halle']];
}
function ep_consultants(): array
{
    return [['id' => 'c1', 'nom' => 'Marie Conseil', 'email' => 'marie@exemple.be'], ['id' => 'c2', 'nom' => 'Paul Copie', 'email' => 'paul@exemple.be']];
}
function rapBaseUrl(): string { return 'https://cockpit.test'; }
final class Smtp
{
    public static ?string $lastError = null;
    public static bool $actif = true;
    public static array $partis = [];
    public static function configured(): bool { return self::$actif; }
    public static function envoyer(string $a, string $sujet, string $html, array $pieces = [], string $expediteur = '', array $cc = []): bool
    {
        self::$partis[] = ['a' => $a, 'sujet' => $sujet, 'html' => $html, 'pieces' => $pieces, 'de' => $expediteur];
        return true;
    }
}
function pushDiffuser(string $cible, array $m): void { $GLOBALS['PUSH'][] = [$cible, $m['titre']]; }
function notePanelDeposer($shopId, string $type, string $texte, string $contexte): array { return ['id' => 1]; }
function frVal(mixed $v): string { return is_scalar($v) ? trim((string) $v) : ''; }
function accesIdentite(): array { return ['nom' => 'Sam V.']; }
function vrcDeballer(mixed $d, array $cles = []): ?array
{
    if (!is_array($d) || $d === []) { return null; }
    foreach ($cles as $k) { if (isset($d[$k]) && is_array($d[$k]) && !array_is_list($d[$k])) { $d = $d[$k]; } }
    return array_is_list($d) ? null : $d;
}
/** TF Buddy : les demandes du helpdesk ; POST /cases en crée une (id 900…) ; les envois sont notés ; un refus se règle. */
final class PanelApi
{
    public static ?string $lastError = null;
    public static ?string $jetonImpose = 'jeton-admin';
    public static array $envois = [];
    public static int $prochain = 900;
    public static array $cases = [];
    public static array $refus = [];   // route => nombre de refus à rendre
    public static function configured(): bool { return true; }
    public static function liste(mixed $r): array { return is_array($r) && isset($r['data']) && is_array($r['data']) ? $r['data'] : []; }
    public static function get(string $path): mixed
    {
        if (preg_match('#^/shops/(\d+)/cases$#', $path, $m)) { return ['data' => array_values(array_filter(self::$cases, static fn ($c) => (string) $c['shop_id'] === $m[1]))]; }
        return ['data' => []];
    }
    public static function envoi(string $m, string $path, array $corps): array
    {
        if ((self::$refus[$m . ' ' . $path] ?? 0) > 0) { self::$refus[$m . ' ' . $path]--; self::$lastError = 'HTTP 500'; return [false, ['message' => 'refusé']]; }
        self::$envois[] = [$m, $path, $corps];
        if ($m === 'POST' && $path === '/cases') {
            $id = self::$prochain++;
            self::$cases[] = ['id' => $id, 'ref' => 'CASE-' . $id, 'shop_id' => $corps['shop_id'] ?? null, 'title' => $corps['title'], 'description' => $corps['description'],
                'area_key' => $corps['area_key'], 'status' => 'NEW', 'created_at' => date('Y-m-d H:i:s')];
            return [true, ['data' => end(self::$cases)]];
        }
        return [true, ['ok' => true]];
    }
}
final class MdSms
{
    public static function configured(): bool { return false; }
    public static function envoyer(string $tel, string $texte, string $from = ''): array { return [true, 'x']; }
}

require __DIR__ . '/../../shared/src/sms.php';
require __DIR__ . '/../src/visites.php';
require __DIR__ . '/../src/visites_questions.php';
require __DIR__ . '/../src/visites_cadre.php';
require __DIR__ . '/../src/suivi.php';
require __DIR__ . '/../src/plan_fil.php';
require __DIR__ . '/../src/helpdesk.php';
require __DIR__ . '/../src/visio_reunion.php';
require __DIR__ . '/../src/helpdesk_courriels.php';
Db::exec('CREATE TABLE ceo_app_setting (k TEXT PRIMARY KEY, value TEXT)');
// Le client mystère (scoring.php, pas chargé ici) : la table telle que suMspFranchise la lit (le fil du dashboard).
Db::exec('CREATE TABLE con_scoring_msp (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_id TEXT, le TEXT, passage_le TEXT, montrer INTEGER DEFAULT 1, obtenu REAL, maximum REAL, rubriques TEXT, fichier TEXT, suites TEXT)');
ensureVisites();
ensureSuivi();
vioTables();
hdcTables();
viSettingSet('suiviRegles', ['magasins' => ['4' => ['email' => 'jeanne@exemple.be', 'copie' => ['c2']]], 'voit' => ['scoring' => false]]);

$jour = static fn (int $j): string => date('Y-m-d', strtotime(($j >= 0 ? '+' : '') . $j . ' days'));
$lePrevu = $jour(3);
Db::exec('INSERT INTO con_visite (shop_id, consultant_id, consultant_nom, type_code, prevu_le, debut_h, duree_min, statut, mode, visio_lien, cree_le, maj_le) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
    ['4', 'c1', 'Marie Conseil', 'reguliere', $lePrevu, '14:00', 60, 'planifiee', 'visio', 'https://meet.exemple/abc', date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
$vid = (int) Db::pdo()->lastInsertId();
Db::exec('INSERT INTO con_visite (shop_id, consultant_id, consultant_nom, type_code, prevu_le, debut_h, duree_min, statut, mode, cree_le, maj_le) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
    ['4', 'c1', 'Marie Conseil', 'reguliere', $lePrevu, '09:00', 60, 'planifiee', 'sur_place', date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
$vSurPlace = (int) Db::pdo()->lastInsertId();
PanelApi::$cases = [
    ['id' => 101, 'ref' => 'CASE-101', 'shop_id' => 4, 'title' => 'Vitrine froide en panne', 'description' => 'Elle ne descend plus sous 8 °C.', 'area_key' => 'operational_activities', 'status' => 'NEW', 'created_at' => date('Y-m-d H:i:s', strtotime('-5 days'))],
    ['id' => 102, 'ref' => 'CASE-102', 'shop_id' => 4, 'title' => 'Prix des bûches', 'description' => 'Quel prix pour la bûche praliné ?', 'area_key' => 'product', 'status' => 'IN_PROGRESS', 'created_at' => date('Y-m-d H:i:s', strtotime('-2 days')), 'admin_reply' => 'On regarde.'],
    ['id' => 103, 'ref' => 'CASE-103', 'shop_id' => 4, 'title' => 'Ancienne question', 'description' => 'Réglée.', 'area_key' => 'product', 'status' => 'RESOLVED', 'created_at' => date('Y-m-d H:i:s', strtotime('-40 days'))],
    ['id' => 104, 'ref' => 'CASE-104', 'shop_id' => 7, 'title' => 'Demande de Halle', 'description' => 'Autre magasin.', 'area_key' => 'product', 'status' => 'NEW', 'created_at' => date('Y-m-d H:i:s')],
];
$jetons = static fn (): array => array_column(Db::rows('SELECT jeton FROM con_visio_participant'), 'jeton');
$aucunJeton = static function (array $x) use ($jetons): bool { $j = json_encode($x); foreach ($jetons() as $t) { if (str_contains((string) $j, $t)) { return false; } } return true; };

echo "Les règles\n";
verifie('P0 : 2 jours, P1 : 7, P2 : 14 (Qui fait quoi)', vioEcheance('P0', '2026-12-18') === '2026-12-20' && vioEcheance('P1', '2026-12-18') === '2026-12-25' && vioEcheance('P2', '2026-12-18') === '2027-01-01');
verifie('le numéro d’une action se lit dans un objet', vioNumeroDans('TR: preuve PA-1042 faite') === 1042 && vioNumeroDans('pa 7') === 7 && vioNumeroDans('Rien ici') === null && vioNumeroDans('SPA-12') === null);
$a = vioActionNorme(['titre' => 'Répondre : le prix', 'pour' => 'franchiseur', 'qui' => 'inconnu', 'priorite' => 'P0'], [['id' => 'c1', 'nom' => 'Marie Conseil']], '2026-12-18');
verifie('franchiseur sans consultant connu : « Un consultant », échéance d’après la priorité', $a['quiNom'] === 'Un consultant' && $a['qui'] === '' && $a['echeance'] === '2026-12-20' && vioAssigne($a) === 'consultant');
$b = vioActionNorme(['titre' => 'Nettoyer', 'pour' => 'franchise', 'qui' => 'equipe', 'echeance' => '2026-12-31'], [], '2026-12-18');
verifie('franchisé : lui ou l’équipe, l’échéance saisie gardée', $b['quiNom'] === 'L’équipe' && $b['echeance'] === '2026-12-31' && vioAssigne($b) === 'equipe');
verifie('une action sans texte n’existe pas', vioActionNorme(['titre' => '  '], [], '2026-12-18') === null);
$debut = strtotime('2026-12-18 14:00');
verifie('en cours : de 15 min avant à 30 min après la fin prévue', vioEnCours(['prevu_le' => '2026-12-18', 'debut_h' => '14:00', 'duree_min' => 60, 'statut' => 'planifiee'], $debut - 600)
    && !vioEnCours(['prevu_le' => '2026-12-18', 'debut_h' => '14:00', 'duree_min' => 60, 'statut' => 'planifiee'], $debut - 3600)
    && !vioEnCours(['prevu_le' => '2026-12-18', 'debut_h' => '14:00', 'duree_min' => 60, 'statut' => 'terminee'], $debut + 60));

echo "Préparer la visio (étape 2)\n";
$_GET = ['visite' => (string) $vid];
$prep = ep_visio_preparer();
$roles = array_column($prep['participants'], 'role');
verifie('proposés : le franchisé (Qui fait quoi), la copie, le consultant de la visite', $roles === ['franchise', 'copie', 'consultant'],
    json_encode($prep['participants'], JSON_UNESCAPED_UNICODE));
verifie('le franchisé a l’adresse de Qui fait quoi et son nom', $prep['participants'][0]['email'] === 'jeanne@exemple.be' && $prep['participants'][0]['nom'] === 'Jeanne Exemple');
$ids = array_column($prep['sujets'], 'id');
verifie('les sujets : les demandes ouvertes du magasin, toutes cochées ; ni la résolue ni celle d’un autre magasin', $ids === [101, 102] && array_unique(array_column($prep['sujets'], 'coche')) === [true]);
$_GET = ['visite' => (string) $vSurPlace];
$GLOBALS['corps'] = ['participants' => []];
verifie('une visite sur place n’a pas de visio', (wr_visio_put((string) $vSurPlace)['error'] ?? '') === 'visio inconnue');

echo "Garder participants et sujets\n";
$GLOBALS['corps'] = ['participants' => array_merge($prep['participants'], [['nom' => 'Sans adresse', 'email' => 'pas-une-adresse', 'role' => 'invite']]),
    'sujets' => array_map(static fn ($s) => $s + ['coche' => $s['id'] === 101 || $s['id'] === 102], $prep['sujets'])];
$r = wr_visio_put((string) $vid);
verifie('trois participants gardés, l’adresse illisible écartée', count($r['participants']) === 3 && count($jetons()) === 3);
verifie('un jeton de 32 caractères chacun, tous différents', count(array_unique($jetons())) === 3 && preg_match('/^[a-f0-9]{32}$/', $jetons()[0]) === 1);
verifie('l’ordre du jour pas encore parti : personne ne reçoit encore son lien', !isset($r['invitations']) && Smtp::$partis === []);
verifie('aucun lien dans ce que le cockpit lit (R31)', $aucunJeton($r) && $aucunJeton(ep_visio_preparer()));
verifie('deux sujets cochés', count(vioSujets($vid, true)) === 2);

echo "L'ordre du jour : un courriel par participant, avec son lien\n";
$v = viVisiteParId((string) $vid);
$o = suOdjEnvoyer($v);
verifie('trois courriels', $o['envoye'] && count(Smtp::$partis) === 3, json_encode($o, JSON_UNESCAPED_UNICODE));
$parA = []; foreach (Smtp::$partis as $m) { $parA[$m['a']] = $m; }
$pj = Db::row('SELECT jeton FROM con_visio_participant WHERE email = ?', ['jeanne@exemple.be'])['jeton'];
$pm = Db::row('SELECT jeton FROM con_visio_participant WHERE email = ?', ['marie@exemple.be'])['jeton'];
verifie('chacun reçoit SON lien, et pas celui d’un autre', str_contains($parA['jeanne@exemple.be']['html'], '/reunion/?j=' . $pj) && !str_contains($parA['jeanne@exemple.be']['html'], $pm));
verifie('le courriel liste les sujets et porte « Voir les sujets et rejoindre la visio »', str_contains($parA['jeanne@exemple.be']['html'], 'Vitrine froide en panne') && str_contains($parA['jeanne@exemple.be']['html'], 'Voir les sujets et rejoindre la visio'));
verifie('l’ordre du jour est marqué parti', viVisiteParId((string) $vid)['odj_envoye_le'] !== null);
Smtp::$partis = [];
$GLOBALS['corps'] = ['participants' => array_merge(array_map('vioParticipantVue', vioParticipants($vid)), [['nom' => 'Luc Invité', 'email' => 'luc@exemple.be', 'role' => 'invite', 'vient' => 'ajouté']])];
$r = wr_visio_put((string) $vid);
verifie('ajouté après l’ordre du jour : seul le nouveau reçoit son lien', count(Smtp::$partis) === 1 && Smtp::$partis[0]['a'] === 'luc@exemple.be');
$pl = Db::row('SELECT jeton FROM con_visio_participant WHERE email = ?', ['luc@exemple.be'])['jeton'];
Smtp::$partis = [];
$GLOBALS['corps'] = ['participants' => array_values(array_filter(array_map('vioParticipantVue', vioParticipants($vid)), static fn ($p) => $p['email'] !== 'luc@exemple.be'))];
wr_visio_put((string) $vid);
$_GET = ['j' => $pl];
verifie('retiré : son lien ne s’ouvre plus', (ep_visio_reunion()['error'] ?? '') === 'lien');
$_GET = ['j' => str_repeat('0', 32)];
verifie('un jeton inconnu n’ouvre rien', (ep_visio_reunion()['error'] ?? '') === 'lien');

echo "La page du lien\n";
$_GET = ['j' => $pj];
$page = ep_visio_reunion();
verifie('la visio, ses participants, ses sujets au format du helpdesk', $page['visite']['heure'] === '14:00' && $page['visite']['fin'] === '15:00' && count($page['participants']) === 3
    && $page['sujets'][1]['reponse'] === 'On regarde.' && $page['sujets'][0]['domaineNom'] !== '' && $page['formulaire'] === false, json_encode($page, JSON_UNESCAPED_UNICODE));
$pc = Db::row('SELECT jeton FROM con_visio_participant WHERE role = ? AND retire_le IS NULL', ['consultant'])['jeton'];
$_GET = ['j' => $pc];
verifie('le franchisé voit les sujets sans formulaire, le consultant a le formulaire (18/12/2026)', ep_visio_reunion()['formulaire'] === true);
$_GET = ['j' => $pj];
verifie('elle se reconnaît dans la liste, sans le lien de personne', ($page['participants'][0]['moi'] ?? false) === true && $aucunJeton($page));
verifie('ni rapports ni chiffres : seulement cette visio', !isset($page['rapports']) && !isset($page['actions']) && !isset($page['scoring']));
verifie('le jour en néerlandais', vioJour('2026-12-18', 'nl') === 'vrijdag 18 december' && vioJour('2026-12-18') === 'vendredi 18 décembre');
$_GET = ['j' => $pj, 'l' => 'nl'];
$nl = ep_visio_reunion();
verifie('?l=nl : la page en néerlandais (jour, domaines, statuts)', $nl['langue'] === 'nl' && $nl['visite']['jour'] === vioJour((string) $nl['visite']['le'], 'nl') && !str_contains($nl['visite']['jour'], 'décembre')
    && $nl['domaines']['product'] === 'Product' && $nl['domaines']['sales'] === 'Verkoop' && !isset($nl['domaines']['webshop_billing_vat_conflict'])
    && in_array($nl['sujets'][0]['statutNom'], ['Nieuw', 'In behandeling', 'Opgelost', 'Gesloten', 'Geannuleerd', ''], true), json_encode($nl, JSON_UNESCAPED_UNICODE));
$_GET = ['j' => $pj, 'l' => 'xx'];
verifie('une langue inconnue : celle du magasin', in_array(ep_visio_reunion()['langue'], VIO_LANGUES, true));
verifie('le consultant : en français sans choix, le choix l’emporte', vioLangue(['role' => 'consultant'], ['shop_id' => '4']) === 'fr' && vioLangue(['role' => 'consultant'], ['shop_id' => '4'], 'nl') === 'nl');
$_GET = ['j' => str_repeat('0', 32), 'l' => 'nl'];
verifie('un lien refusé, dit en néerlandais', str_starts_with(ep_visio_reunion()['message'] ?? '', 'Deze link'));
$_GET = ['j' => $pj];

echo "Une demande au bureau depuis la page\n";
$nEnv = count(PanelApi::$envois);
$GLOBALS['corps'] = ['j' => $pj, 'domaine' => 'product', 'titre' => 'Bûches en rupture', 'description' => 'Plus de bûche praliné samedi.', 'passage' => false, 'photos' => []];
$r = wr_visio_reunion_demande();
verifie('le franchisé n’inscrit pas de demande (409), rien ne part', ($r['ok'] ?? true) === false && http_response_code() === 409 && count(PanelApi::$envois) === $nEnv
    && str_starts_with($r['error'] ?? '', 'Les demandes de cette visio sont inscrites par votre consultant'), json_encode($r, JSON_UNESCAPED_UNICODE));
http_response_code(200);
$vRow = viVisiteParId((string) $vid);
verifie('le courriel du franchisé ne parle pas du formulaire, celui du consultant oui',
    !str_contains(vioCourrielInvitation($vRow, Db::row('SELECT * FROM con_visio_participant WHERE jeton = ?', [$pj]), [])['html'], 'Une question de plus')
    && str_contains(vioCourrielInvitation($vRow, Db::row('SELECT * FROM con_visio_participant WHERE jeton = ?', [$pc]), [])['html'], 'Une question de plus'));
$nomC = (string) Db::row('SELECT nom FROM con_visio_participant WHERE jeton = ?', [$pc])['nom'];
$GLOBALS['corps']['j'] = $pc;
$d = wr_visio_reunion_demande();
$post = end(PanelApi::$envois);
verifie('la demande part au helpdesk du magasin', $d['ok'] && $post[1] === '/cases' && $post[2]['shop_id'] === 4 && str_contains($post[2]['description'], 'Envoyée depuis la visio'), json_encode($d, JSON_UNESCAPED_UNICODE));
$s = Db::row('SELECT * FROM con_visio_sujet WHERE visite_id = ? AND case_id = ?', [$vid, $d['id']]);
verifie('elle devient un sujet de la visio, avec l’heure et qui', $s !== null && $s['source'] === 'reunion' && $s['arrive_le'] !== null && $s['par'] === $nomC && (int) $s['coche'] === 1);
verifie('son origine : « Réunion visio »', (Db::row('SELECT origine FROM con_hdk_demande WHERE case_id = ?', [$d['id']])['origine'] ?? '') === 'reunion_visio');
verifie('le consultant est prévenu', in_array('c:c1', array_column($GLOBALS['PUSH'] ?? [], 0), true));
$GLOBALS['corps'] = ['j' => $pc, 'domaine' => 'inconnu', 'titre' => 'x', 'description' => 'y'];
verifie('le formulaire du helpdesk, tel quel : un sujet inconnu est refusé', (wr_visio_reunion_demande()['ok'] ?? true) === false);

echo "Le formulaire du helpdesk, réglé par le type (18/12/2026)\n";
$typesAvant = setting('visitesTypes', null);
$sansForm = array_map(static fn ($t) => ['code' => $t['code'], 'formulaireHelpdesk' => $t['code'] !== 'reguliere'], vcTypes());
settingEcrire('visitesTypes', $sansForm);
verifie('le type porte le réglage, oui par défaut', vcType('reguliere')['formulaireHelpdesk'] === false && vcType('production')['formulaireHelpdesk'] === true);
$_GET = ['j' => $pc];
$pageSans = ep_visio_reunion();
verifie('Non : la page n’a plus le formulaire, les sujets restent', $pageSans['formulaire'] === false && count($pageSans['sujets']) === count($page['sujets']) + 1);
$nEnv = count(PanelApi::$envois);
$GLOBALS['corps'] = ['j' => $pc, 'domaine' => 'product', 'titre' => 'Encore une', 'description' => 'z', 'passage' => false, 'photos' => []];
$r = wr_visio_reunion_demande();
verifie('Non : une demande envoyée quand même est refusée (409), rien ne part', ($r['ok'] ?? true) === false && http_response_code() === 409 && count(PanelApi::$envois) === $nEnv
    && str_starts_with($r['error'] ?? '', 'Le formulaire du helpdesk n’est pas ouvert'), json_encode($r, JSON_UNESCAPED_UNICODE));
http_response_code(200);
$vRow = viVisiteParId((string) $vid);
$pRow = Db::row('SELECT * FROM con_visio_participant WHERE jeton = ?', [$pc]);
$mailSans = vioCourrielInvitation($vRow, $pRow, vioSujets($vid, true));
verifie('Non : le courriel ne parle plus du formulaire', !str_contains($mailSans['html'], 'Une question de plus'));
settingEcrire('visitesTypes', $typesAvant);
verifie('Oui : le formulaire revient, le courriel en parle', ep_visio_reunion()['formulaire'] === true && str_contains(vioCourrielInvitation($vRow, $pRow, vioSujets($vid, true))['html'], 'Une question de plus'));

echo "« + Ajouter un sujet » au bureau\n";
$GLOBALS['corps'] = ['visite' => (string) $vid, 'domaine' => 'strategy', 'titre' => 'Horaires des fêtes', 'description' => 'Ouvrir le 24 au matin ?', 'qui' => 'Marie Conseil'];
$aj = wr_visio_sujet();
verifie('une demande du magasin créée, cochée dans la visio', $aj['ok'] && $aj['sujet']['coche'] && Db::row('SELECT source FROM con_visio_sujet WHERE case_id = ?', [$aj['sujet']['id']])['source'] === 'ajout');

echo "Le compte rendu\n";
$cr = ep_visio_compte_rendu((string) $vid);
verifie('quatre sujets cochés, sans lien de personne', count($cr['sujets']) === 4 && $aucunJeton($cr), (string) count($cr['sujets']));
$arrive = array_values(array_filter($cr['sujets'], static fn ($s) => $s['arrive'] !== null));
verifie('le sujet arrivé pendant la visio dit son heure et qui', count($arrive) === 1 && $arrive[0]['par'] === $nomC);
$GLOBALS['corps'] = ['sujets' => [
    ['id' => 101, 'reponse' => 'Le frigoriste passe lundi.', 'statut' => 'RESOLVED', 'actions' => [
        ['cle' => 'a1', 'titre' => 'Vider la vitrine avant lundi', 'pour' => 'franchise', 'qui' => 'franchise', 'priorite' => 'P0'],
        ['cle' => 'a2', 'titre' => 'Répondre : garantie de la vitrine', 'pour' => 'franchiseur', 'qui' => 'c1', 'priorite' => 'P1']]],
    ['id' => 102, 'reponse' => '', 'statut' => 'IN_PROGRESS', 'actions' => []],
]];
$put = wr_visio_compte_rendu_put((string) $vid);
$s101 = array_values(array_filter($put['sujets'], static fn ($s) => $s['id'] === 101))[0];
verifie('le brouillon gardé, l’échéance P0 tirée de la date de la visio', $s101['cr']['statut'] === 'RESOLVED' && count($s101['cr']['actions']) === 2 && $s101['cr']['actions'][0]['echeance'] === vioEcheance('P0', $lePrevu));
$html = vioPdfHtml(viVisiteParId((string) $vid));
verifie('l’aperçu du PDF : participants, sujets, plan d’action avec ses cases', str_contains($html, 'Jeanne Exemple') && str_contains($html, 'Le frigoriste passe lundi.') && str_contains($html, 'c-case') && str_contains($html, 'Répondre : garantie de la vitrine'));

echo "Terminer et envoyer\n";
Smtp::$partis = []; PanelApi::$envois = [];
PanelApi::$refus = ['PATCH /cases/101/status' => 1];
$e1 = wr_visio_compte_rendu_envoyer((string) $vid);
verifie('un refus du helpdesk arrête l’envoi et le dit', isset($e1['error']) && str_contains($e1['error'], 'Arrêté') && viVisiteParId((string) $vid)['cr_envoye_le'] === null, json_encode($e1, JSON_UNESCAPED_UNICODE));
verifie('rien au plan, rien aux participants', Db::row('SELECT COUNT(*) n FROM con_visite_action WHERE visite_id = ?', [$vid])['n'] == 0 && Smtp::$partis === []);
$e2 = wr_visio_compte_rendu_envoyer((string) $vid);
$replies = array_values(array_filter(PanelApi::$envois, static fn ($x) => $x[1] === '/cases/101/reply'));
verifie('relancé : la réponse déjà partie ne repart pas', ($e2['ok'] ?? false) && count($replies) === 1 && $replies[0][2]['admin_reply'] === 'Le frigoriste passe lundi.', json_encode($e2, JSON_UNESCAPED_UNICODE));
$st = array_values(array_filter(PanelApi::$envois, static fn ($x) => str_ends_with($x[1], '/status')));
$parCase = []; foreach ($st as $x) { $parCase[$x[1]] = ($parCase[$x[1]] ?? 0) + 1; }
verifie('chaque sujet reçoit son statut après la visio, une fois (Résolue, sinon En cours)', count($st) === 4 && max($parCase) === 1 && $st[0][1] === '/cases/101/status' && $st[0][2]['status'] === 'RESOLVED'
    && $st[1][2]['status'] === 'IN_PROGRESS', json_encode($st));
$A = Db::rows('SELECT * FROM con_visite_action WHERE visite_id = ? ORDER BY id', [$vid]);
verifie('deux actions au plan, pour qui elles sont, le sujet en référence', count($A) === 2 && $A[0]['pour'] === 'franchise' && $A[0]['assigne'] === 'franchise' && $A[0]['point_ref'] === 'hdk-101'
    && $A[1]['pour'] === 'franchiseur' && $A[1]['assigne'] === 'consultant' && $A[1]['consultant_id'] === 'c1' && $A[1]['qui_nom'] === 'Marie Conseil');
verifie('le compte rendu part à chaque participant, de helpdesk@', count(Smtp::$partis) === 3 && str_contains(Smtp::$partis[0]['de'], 'helpdesk@atelierby.be') && str_contains(Smtp::$partis[0]['html'], 'PA-' . $A[0]['id']));
verifie('fermé : il ne repart pas (409)', isset(wr_visio_compte_rendu_envoyer((string) $vid)['error']) && http_response_code() === 409 && Db::row('SELECT COUNT(*) n FROM con_visite_action WHERE visite_id = ?', [$vid])['n'] == 2);
$GLOBALS['corps'] = ['j' => $pc, 'domaine' => 'product', 'titre' => 'Encore', 'description' => 'Une autre.'];
verifie('plus de formulaire sur la page une fois clos (409)', (wr_visio_reunion_demande()['ok'] ?? true) === false && http_response_code() === 409);
$_GET = ['j' => $pj];
$page = ep_visio_reunion();
verifie('la page montre alors le plan d’action, en lecture', $page['formulaire'] === false && count($page['actions'] ?? []) === 2 && $page['actions'][1]['pourNom'] === 'Franchiseur');

echo "Une action du franchiseur, côté magasin\n";
[$aFr, $aFc] = [(int) $A[0]['id'], (int) $A[1]['id']];
verifie('le magasin ne la corrige pas (Mon suivi, le fil)', (suCorrectionDuMagasin('4', ['plan' => $aFc, 'commentaire' => 'Fait'], 'test')['error'] ?? '') !== '' && http_response_code() === 409);
$GLOBALS['corps'] = ['role' => 'franchise', 'statut' => 'attente'];
verifie('ni par la route du plan', isset(wr_plans_put((string) $aFc)['error']) && http_response_code() === 409);
$fil = array_values(array_filter(pafFil('4', 12)['actions'] ?? [], static fn ($x) => $x['id'] === $aFc));
verifie('le fil la dit « franchiseur », avec qui et son numéro', ($fil[0]['pour'] ?? '') === 'franchiseur' && $fil[0]['qui'] === 'Marie Conseil' && $fil[0]['numero'] === 'PA-' . $aFc, json_encode($fil, JSON_UNESCAPED_UNICODE));
verifie('celle du franchisé se corrige comme avant', (suCorrectionDuMagasin('4', ['plan' => $aFr, 'commentaire' => 'Vitrine vidée'], 'test')['ok'] ?? false) === true);

echo "La boîte helpdesk@\n";
verifie('sans ses accès dans les clés, rien n’est lu', !hdcActif() && str_contains(hdcReleve()['motif'] ?? '', 'non configurée'));
$brut = "From: Jeanne Exemple <Jeanne@Exemple.be>\r\nTo: helpdesk@atelierby.be\r\nSubject: =?UTF-8?Q?TR=C2=A0:_Garantie_PA-" . $aFc . "?=\r\nMessage-ID: <abc@exemple.be>\r\nDate: Thu, 17 Dec 2026 10:00:00 +0100\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nLa garantie couvre la vitrine.\r\n";
$m = hdcLire($brut, '17-Dec-2026 10:00:00 +0100');
verifie('un courriel lu : expéditeur, objet, numéro d’action, jamais le courriel entier', $m['de'] === 'jeanne@exemple.be' && $m['pa_lu'] === $aFc && $m['extrait'] === 'La garantie couvre la vitrine.' && $m['cle'] === 'mid:abc@exemple.be');
$cid = hdcRanger($m, hdcCarnet());
verifie('rangé une fois, au magasin de l’expéditeur', $cid !== null && hdcRanger($m, hdcCarnet()) === null && Db::row('SELECT shop_id FROM con_hdk_courriel WHERE id = ?', [$cid])['shop_id'] === '4');
$autre = hdcRanger(hdcLire(str_replace(['PA-' . $aFc, 'abc@'], ['merci', 'def@'], $brut)), hdcCarnet());
$_GET = ['plan' => (string) $aFc];
$L = ep_helpdesk_courriels();
verifie('proposés pour l’action : celui qui porte son numéro d’abord', ($L['courriels'][0]['id'] ?? 0) === $cid && count($L['courriels']) === 2, json_encode($L, JSON_UNESCAPED_UNICODE));

echo "Terminer l'action : une preuve, puis la confirmation\n";
Smtp::$partis = [];
$GLOBALS['corps'] = ['qui' => 'Marie Conseil'];
verifie('sans preuve : refusé (422)', isset(wr_plans_terminer((string) $aFc)['error']) && http_response_code() === 422 && Db::row('SELECT statut FROM con_visite_action WHERE id = ?', [$aFc])['statut'] === 'ouvert');
$GLOBALS['corps'] = ['qui' => 'Marie Conseil', 'courriel' => $cid];
$t = wr_plans_terminer((string) $aFc);
$x = Db::row('SELECT * FROM con_visite_action WHERE id = ?', [$aFc]);
verifie('avec le courriel : fermée, la preuve gardée', ($t['ok'] ?? false) && $x['statut'] === 'ferme' && (int) $x['preuve_courriel_id'] === $cid && $x['preuve_par'] === 'Marie Conseil', json_encode($t, JSON_UNESCAPED_UNICODE));
verifie('la confirmation part aux participants, de helpdesk@, avec la preuve dite', $t['confirmation']['n'] === 3 && str_contains(Smtp::$partis[0]['de'], 'helpdesk@') && str_contains(Smtp::$partis[0]['html'], 'Garantie') && str_contains(Smtp::$partis[0]['sujet'], 'PA-' . $aFc . ' terminée'));
verifie('une seule fois', vioConfirmer($x)['envoye'] === false && count(Smtp::$partis) === 3);
verifie('fermée, elle ne se termine plus (409)', isset(wr_plans_terminer((string) $aFc)['error']) && http_response_code() === 409);
$GLOBALS['corps'] = ['qui' => 'Marie Conseil', 'courriel' => $cid];
verifie('un courriel qui prouve déjà une action n’en prouve pas une autre', isset(wr_plans_terminer((string) $aFr)['error']) && http_response_code() === 409);
$png = 'data:image/png;base64,' . base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==') . str_repeat("\0", 0));
Smtp::$partis = [];
$GLOBALS['corps'] = ['qui' => 'Marie Conseil', 'capture' => $png, 'client_id' => 'test-preuve-1'];
$t2 = wr_plans_terminer((string) $aFr);
$ph = Db::row('SELECT * FROM con_visite_photo WHERE client_id = ?', ['test-preuve-1']);
verifie('avec une capture d’écran : gardée comme preuve, jointe à la confirmation', ($t2['ok'] ?? false) && $ph !== null && $ph['genre'] === 'preuve' && count(Smtp::$partis[0]['pieces'] ?? []) === 1, json_encode($t2, JSON_UNESCAPED_UNICODE));
if ($ph !== null) { @unlink(__DIR__ . '/../../public/' . $ph['chemin']); }

echo "Une action de visio validée par le circuit du plan\n";
Db::exec('INSERT INTO con_visite_action (client_id, shop_id, visite_id, point_ref, titre, priorite, assigne, statut, cree_par, cree_le, maj_le, pour) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
    ['vio-' . $vid . '-zz', '4', $vid, 'hdk-102', 'Afficher les prix', 'P1', 'franchise', 'attente', 'x', date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), 'franchise']);
$a3 = (int) Db::pdo()->lastInsertId();
Smtp::$partis = [];
$GLOBALS['corps'] = ['role' => 'consultant', 'statut' => 'valide', 'qui' => 'Marie Conseil'];
wr_plans_put((string) $a3);
verifie('validée : la confirmation part, une fois', count(Smtp::$partis) === 3 && Db::row('SELECT confirme_le FROM con_visite_action WHERE id = ?', [$a3])['confirme_le'] !== null);
Db::exec('INSERT INTO con_visite_action (shop_id, point_ref, titre, priorite, assigne, statut, cree_par, cree_le, maj_le) VALUES (?,?,?,?,?,?,?,?,?)', ['4', 'p1', 'Hors visio', 'P1', 'franchise', 'attente', 'x', date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
$a4 = (int) Db::pdo()->lastInsertId();
Smtp::$partis = [];
wr_plans_put((string) $a4);
verifie('une action hors visio : pas de confirmation (rien ne change)', Smtp::$partis === []);

ob_end_flush();
echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
