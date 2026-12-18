#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests de la visite écrite dans TF Buddy (src/visites_tfb_sync.php, lot A du 18/12/2026) : la réunion d'une visio
 * (POST, PATCH, annulation), les sujets rattachés et détachés, les revues de tâche au cron. Sans réseau : le panel est une
 * doublure qui garde chaque requête ; une base SQLite en mémoire tient con_visite, con_visite_point et con_visio_sujet.
 *
 *   php consultant/bin/tests_visites_tfb_sync.php
 */

final class Db
{
    public static ?PDO $p = null;
    public static function pdo(): PDO
    {
        if (!self::$p) { self::$p = new PDO('sqlite::memory:'); self::$p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); }
        return self::$p;
    }
    public static function exec(string $q, array $a = []): int { $s = self::pdo()->prepare($q); $s->execute($a); return $s->rowCount(); }
    public static function rows(string $q, array $a = []): array { $s = self::pdo()->prepare($q); $s->execute($a); return $s->fetchAll(PDO::FETCH_ASSOC); }
    public static function row(string $q, array $a = []): ?array { $r = self::rows($q, $a); return $r[0] ?? null; }
}

final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static ?string $lastError = null;
    /** [methode, chemin, corps, jeton] de chaque requête. */
    public static array $req = [];
    /** « METHODE chemin » (expression régulière) => code rendu à la place du succès. */
    public static array $refuse = [];
    public static int $prochainId = 500;
    public static ?array $saved = null;
    public static function configured(): bool { return true; }
    public static function requete(string $m, string $path, ?array $body = null, int $timeout = 20): array
    {
        self::$req[] = [$m, $path, $body, self::$jetonImpose];
        foreach (self::$refuse as $motif => $code) {
            if (preg_match('#^' . $motif . '$#', $m . ' ' . $path)) { return ['code' => $code, 'data' => ['message' => 'refus'], 'erreur' => 'HTTP ' . $code]; }
        }
        if ($m === 'POST' && $path === '/admin/meetings') { return ['code' => 201, 'data' => ['status' => 'success', 'message' => 'ok', 'inserted_id' => self::$prochainId++], 'erreur' => null]; }
        if (str_ends_with($path, '/task-reviews')) { return ['code' => 200, 'data' => self::$saved ?? ['saved' => true], 'erreur' => null]; }
        return ['code' => $m === 'PATCH' && preg_match('#^/admin/meetings/\d+$#', $path) ? 204 : 200, 'data' => null, 'erreur' => null];
    }
}

$REGLAGES = ['visitesTfbSynchro' => true];
$PORTE = ['le' => '2026-12-10 19:22:00'];
function setting(string $k, mixed $d = null): mixed { global $REGLAGES; return array_key_exists($k, $REGLAGES) ? $REGLAGES[$k] : $d; }
function vtEcrituresOuvertes(): ?array { global $PORTE; return $PORTE; }
function hdkAdmin(): bool { PanelApi::$jetonImpose ??= 'jeton-admin'; return true; }
function viMagasins(): array { return ['4' => ['court' => 'Halle'], '7' => ['court' => 'Sombreffe']]; }
function vcType(string $code): ?array
{
    return ['reunion_visio' => ['nom' => 'Réunion opérationnelle visio', 'tfbChecklistId' => 77],
        'reguliere' => ['nom' => 'Régulière', 'tfbChecklistId' => 55], 'sans' => ['nom' => 'Sans checklist', 'tfbChecklistId' => null]][$code] ?? null;
}
function viChecklistVisite(array $v): array
{
    return [['id' => 'rv_a', 'points' => [['ref' => 'p1', 'tfb' => 9001], ['ref' => 'p2', 'tfb' => 9002], ['ref' => 'p3', 'tfb' => 9003]]],
        ['id' => 'local', 'points' => [['ref' => 'p4']]]];
}

require __DIR__ . '/../src/visites_tfb_sync.php';

Db::exec('CREATE TABLE con_visite (id INTEGER PRIMARY KEY, shop_id TEXT, prevu_le TEXT, debut_h TEXT, duree_min INT, statut TEXT, mode TEXT,
    visio_lien TEXT, type_code TEXT)');
Db::exec('CREATE TABLE con_visite_point (id INTEGER PRIMARY KEY, visite_id INT, point_ref TEXT, etat TEXT, note INT, commentaire TEXT)');
Db::exec('CREATE TABLE con_visio_sujet (id INTEGER PRIMARY KEY, visite_id INT, case_id INT, titre TEXT, coche INT)');

$ok = 0; $ko = 0;
function t(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; } else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function visite(int $id): array { return Db::row('SELECT * FROM con_visite WHERE id = ?', [$id]); }
function req(string $m, string $motif): array { return array_values(array_filter(PanelApi::$req, static fn ($r) => $r[0] === $m && preg_match('#^' . $motif . '$#', $r[1]))); }

echo "Le corps d'une réunion (fonction pure)\n";
$c = vsyReunionCorps(['prevu_le' => '2026-12-22', 'debut_h' => '14:30', 'shop_id' => '4', 'duree_min' => 45, 'visio_lien' => 'https://meet.example/abc'],
    'Réunion opérationnelle visio', 'Halle', [11 => 'Four en panne', 12 => 'Planning de Noël']);
t('titre « Visite · type — magasin »', $c['title'] === 'Visite · Réunion opérationnelle visio — Halle', $c['title']);
t('date, heure, durée, magasin, individuelle', $c['meeting_date'] === '2026-12-22' && $c['meeting_time'] === '14:30' && $c['duration_minutes'] === 45 && $c['id_shop'] === 4 && $c['type'] === 'individual');
t('ordre du jour : le type puis les sujets', $c['agenda'] === 'Réunion opérationnelle visio · sujets : Four en panne ; Planning de Noël', $c['agenda']);
t('le lien de la visio', $c['external_link'] === 'https://meet.example/abc');
$c = vsyReunionCorps(['prevu_le' => '2026-12-22', 'debut_h' => '', 'shop_id' => '4', 'duree_min' => 0, 'visio_lien' => 'pas un lien'], 'X', 'Halle', array_fill(1, 40, str_repeat('long sujet ', 3)));
t('ordre du jour coupé à 255', mb_strlen($c['agenda']) === 255 && str_ends_with($c['agenda'], '…'), (string) mb_strlen($c['agenda']));
t('sans heure : 09:00 ; sans durée : null ; lien invalide : null', $c['meeting_time'] === '09:00' && $c['duration_minutes'] === null && $c['external_link'] === null);

echo "La réunion d'une visio\n";
Db::exec("INSERT INTO con_visite (id, shop_id, prevu_le, debut_h, duree_min, statut, mode, visio_lien, type_code) VALUES (1, '4', '2026-12-22', '14:00', 45, 'planifiee', 'visio', 'https://meet.example/abc', 'reunion_visio')");
Db::exec("INSERT INTO con_visio_sujet VALUES (1, 1, 11, 'Four en panne', 1), (2, 1, 12, 'Planning de Noël', 1), (3, 1, 13, 'Décoché', 0)");
PanelApi::$jetonImpose = null;
$r = vsySynchroniser(1);
$posts = req('POST', '/admin/meetings');
t('créée une fois (POST /admin/meetings)', count($posts) === 1 && $r['ok'] === true);
t('par le compte administrateur du cockpit', ($posts[0][3] ?? null) === 'jeton-admin');
t('le jeton d\'avant est rendu', PanelApi::$jetonImpose === null);
t('son identifiant gardé dans con_visite', (int) visite(1)['tfb_reunion_id'] === 500);
$liens = req('PATCH', '/cases/\d+/meeting');
t('les deux sujets cochés rattachés, pas le décoché', count($liens) === 2 && $liens[0][1] === '/cases/11/meeting' && $liens[0][2] === ['id_meeting' => 500] && $liens[1][1] === '/cases/12/meeting');

PanelApi::$req = [];
vsySynchroniser(1);
t('rien de changé : rien ne repart', PanelApi::$req === [], json_encode(PanelApi::$req));

Db::exec("UPDATE con_visite SET debut_h = '15:00' WHERE id = 1");
vsySynchroniser(1);
$p = req('PATCH', '/admin/meetings/500');
t('déplacée : PATCH de la même réunion', count($p) === 1 && $p[0][2]['meeting_time'] === '15:00' && req('POST', '/admin/meetings') === []);

PanelApi::$req = [];
Db::exec('UPDATE con_visio_sujet SET coche = 0 WHERE case_id = 12');
vsySynchroniser(1);
$d = req('PATCH', '/cases/12/meeting');
t('un sujet décoché est détaché (id_meeting null)', count($d) === 1 && $d[0][2] === ['id_meeting' => null]);
t('… et l\'ordre du jour suit', str_contains((string) (req('PATCH', '/admin/meetings/500')[0][2]['agenda'] ?? ''), 'Four en panne')
    && !str_contains((string) (req('PATCH', '/admin/meetings/500')[0][2]['agenda'] ?? ''), 'Noël'));

PanelApi::$req = [];
$r = vsySynchroniser(1, ['statut' => 'annulee'] + visite(1));
t('annulée (visite effacée) : PATCH …/cancel', count(req('PATCH', '/admin/meetings/500/cancel')) === 1);
t('… et ses sujets détachés', count(req('PATCH', '/cases/11/meeting')) === 1 && (int) visite(1)['tfb_reunion_id'] === 0);

echo "Repassée sur place, refus, réunion effacée\n";
Db::exec("INSERT INTO con_visite (id, shop_id, prevu_le, debut_h, duree_min, statut, mode, visio_lien, type_code) VALUES (2, '7', '2026-12-23', '10:00', 60, 'planifiee', 'visio', '', 'reguliere')");
vsySynchroniser(2);
$id2 = (int) visite(2)['tfb_reunion_id'];
PanelApi::$req = [];
Db::exec("UPDATE con_visite SET mode = 'sur_place' WHERE id = 2");
vsySynchroniser(2);
t('repassée sur place : la réunion s\'annule', count(req('PATCH', '/admin/meetings/' . $id2 . '/cancel')) === 1 && (int) visite(2)['tfb_reunion_id'] === 0);

Db::exec("UPDATE con_visite SET mode = 'visio', debut_h = '11:00' WHERE id = 2");
PanelApi::$refuse = ['POST /admin/meetings' => 422];
$r = vsySynchroniser(2);
t('refus de TF Buddy : gardé, jamais levé', $r['ok'] === true && str_contains((string) ($r['reunion']['erreur'] ?? ''), 'HTTP 422'));
PanelApi::$refuse = [];
vsySynchroniser(2);
$id2 = (int) visite(2)['tfb_reunion_id'];
t('… repart au changement suivant', $id2 > 0);
PanelApi::$refuse = ['PATCH /admin/meetings/' . $id2 => 404];
Db::exec("UPDATE con_visite SET debut_h = '12:00' WHERE id = 2");
PanelApi::$req = [];
vsySynchroniser(2);
PanelApi::$refuse = [];
t('effacée dans TF Buddy (404) : recréée', count(req('POST', '/admin/meetings')) === 1 && (int) visite(2)['tfb_reunion_id'] !== $id2);

echo "Sur place, porte fermée, réglage coupé\n";
Db::exec("INSERT INTO con_visite (id, shop_id, prevu_le, debut_h, duree_min, statut, mode, visio_lien, type_code) VALUES (3, '4', '2026-12-24', '09:00', 90, 'planifiee', 'sur_place', '', 'reguliere')");
PanelApi::$req = [];
vsySynchroniser(3);
t('une visite sur place n\'a pas de réunion', PanelApi::$req === []);
$PORTE = null;
Db::exec("UPDATE con_visite SET debut_h = '16:00' WHERE id = 2");
$r = vsySynchroniser(2);
t('porte fermée : rien ne part', PanelApi::$req === [] && $r['ok'] === false && str_contains($r['raison'], 'porte'));
$PORTE = ['le' => '2026-12-10 19:22:00'];
$REGLAGES['visitesTfbSynchro'] = false;
$r = vsySynchroniser(2);
t('visitesTfbSynchro à false : rien ne part', PanelApi::$req === [] && str_contains($r['raison'], 'coupée'));
$REGLAGES['visitesTfbSynchro'] = true;

echo "Les revues de tâche\n";
$corps = vsyRevuesCorps(['prevu_le' => '2026-12-20'], 77, viChecklistVisite([]), [
    ['point_ref' => 'p1', 'etat' => 'ok', 'note' => 4, 'commentaire' => ' Propre '],
    ['point_ref' => 'p2', 'etat' => 'ko', 'note' => null, 'commentaire' => ''],
    ['point_ref' => 'p3', 'etat' => 'na', 'note' => null, 'commentaire' => ''],
    ['point_ref' => 'p4', 'etat' => 'ok', 'note' => null, 'commentaire' => ''],
    ['point_ref' => 'p9', 'etat' => 'ko', 'note' => null, 'commentaire' => '']]);
t('OK et écart des contrôles TF Buddy seulement', array_keys($corps) === ['p1', 'p2']);
t('OK : accepté, note, commentaire', $corps['p1'] === ['checklist_id' => 77, 'task_id' => 9001, 'review_date' => '2026-12-20', 'is_accepted' => 1, 'rating' => 4, 'comment' => 'Propre']);
t('écart : refusé, sans note ni commentaire', $corps['p2']['is_accepted'] === 0 && $corps['p2']['rating'] === null && $corps['p2']['comment'] === null);

Db::exec("INSERT INTO con_visite (id, shop_id, prevu_le, debut_h, duree_min, statut, mode, visio_lien, type_code) VALUES (4, '4', '2026-12-20', '09:00', 90, 'terminee', 'sur_place', '', 'reguliere')");
Db::exec("INSERT INTO con_visite_point (visite_id, point_ref, etat, note, commentaire) VALUES (4, 'p1', 'ok', NULL, NULL), (4, 'p2', 'ko', NULL, 'Sale'), (4, 'p3', '', NULL, NULL)");
PanelApi::$req = [];
vsySynchroniser(4);
t('terminée : rien pendant le geste, marquée pour le cron', PanelApi::$req === [] && (int) visite(4)['tfb_revues_dues'] === 1);
PanelApi::$jetonImpose = null;
$cr = vsyCron();
$rv = req('POST', '/consultant/shops/4/task-reviews');
t('le cron envoie une revue par point', count($rv) === 2 && $rv[0][2]['task_id'] === 9001 && $rv[1][2]['is_accepted'] === 0 && $rv[1][2]['checklist_id'] === 55);
t('par le compte de PanelApi (pas l\'admin)', $rv[0][3] === null);
t('… la visite n\'est plus marquée', (int) visite(4)['tfb_revues_dues'] === 0 && ($cr['visites'][4]['envoyees'] ?? 0) === 2);
PanelApi::$req = [];
vsyCron();
t('le cron suivant ne renvoie rien', PanelApi::$req === []);

Db::exec("UPDATE con_visite_point SET etat = 'ok' WHERE visite_id = 4 AND point_ref = 'p2'");
vsySynchroniser(4);
vsyCron();
$rv = req('POST', '/consultant/shops/4/task-reviews');
t('un point corrigé après la fin repart seul', count($rv) === 1 && $rv[0][2]['task_id'] === 9002 && $rv[0][2]['is_accepted'] === 1);

echo "Revues refusées\n";
Db::exec("INSERT INTO con_visite (id, shop_id, prevu_le, debut_h, duree_min, statut, mode, visio_lien, type_code) VALUES (5, '7', '2026-12-21', '09:00', 90, 'terminee', 'sur_place', '', 'reguliere')");
Db::exec("INSERT INTO con_visite_point (visite_id, point_ref, etat) VALUES (5, 'p1', 'ok')");
vsySynchroniser(5);
PanelApi::$refuse = ['POST /consultant/shops/7/task-reviews' => 403];
$r1 = vsyCron(); vsyCron();
t('refusées : retentées au passage suivant', (int) visite(5)['tfb_revues_dues'] === 1 && ($r1['visites'][5]['refusees'] ?? 0) === 1);
vsyCron();
t('… jusqu\'à 3 passages, puis l\'erreur reste lisible', (int) visite(5)['tfb_revues_dues'] === 0 && str_contains((string) json_decode(visite(5)['tfb_sync'], true)['revues']['p1']['erreur'], 'HTTP 403'));
PanelApi::$refuse = [];
PanelApi::$saved = ['saved' => false];
Db::exec("INSERT INTO con_visite (id, shop_id, prevu_le, debut_h, duree_min, statut, mode, visio_lien, type_code) VALUES (6, '4', '2026-12-21', '09:00', 90, 'terminee', 'sur_place', '', 'reguliere')");
Db::exec("INSERT INTO con_visite_point (visite_id, point_ref, etat) VALUES (6, 'p1', 'ko')");
vsySynchroniser(6);
vsyCron();
t('saved false : une erreur, pas un succès', str_contains((string) (json_decode(visite(6)['tfb_sync'], true)['revues']['p1']['erreur'] ?? ''), 'saved false'));
PanelApi::$saved = null;

Db::exec("INSERT INTO con_visite (id, shop_id, prevu_le, debut_h, duree_min, statut, mode, visio_lien, type_code) VALUES (7, '9', '2026-12-21', '09:00', 90, 'terminee', 'sur_place', '', 'sans')");
Db::exec("INSERT INTO con_visite_point (visite_id, point_ref, etat) VALUES (7, 'p1', 'ok')");
vsySynchroniser(7);
PanelApi::$req = [];
vsyCron(); vsyCron(); vsyCron();
t('type sans checklist TF Buddy : aucune revue', req('POST', '/consultant/shops/9/task-reviews') === [] && (int) visite(7)['tfb_revues_dues'] === 0);

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
