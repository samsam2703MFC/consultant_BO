#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests de l'essai sur l'environnement de test de TF Buddy (consultant/bin/visites_tfb_test.php, 10/12/2026, lot 2 des
 * visites) — sans base réelle, sans réseau : le panel est une doublure en mémoire (les routes lues vont dans PanelApi::$lus,
 * celles qui écrivent dans PanelApi::$ecrits ; PanelApi::$refuse nomme les routes que le panel refuse). Les tests de la
 * vraie classe (utiliser) sont dans shared/bin/tests_panel_api_utiliser.php : deux PanelApi ne tiennent pas dans un
 * même processus.
 *
 * Puis les points résolus depuis TF Buddy (Task 2, src/visites_tfb.php) : con_controle et les réglages dans une base
 * SQLite en mémoire, les tâches lues par la même doublure ; vcTypes(), viChecklist() et vtPoint() ne l'appellent jamais.
 *
 *   php consultant/bin/tests_visites_tfb.php
 */

// Une base SQLite en mémoire (comme tests_visites_types.php) : les réglages, con_controle, les tables des visites. L'essai
// de la Task 1 n'y lit ni n'y écrit rien.
final class Db
{
    public static ?PDO $p = null;
    public static function pdo(): PDO
    {
        if (!self::$p) { self::$p = new PDO('sqlite::memory:'); self::$p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); }
        return self::$p;
    }
    // Le SQL MySQL du schéma, ramené à SQLite.
    public static function fx(string $q): string
    {
        $q = str_replace('INT AUTO_INCREMENT PRIMARY KEY', 'INTEGER PRIMARY KEY AUTOINCREMENT', $q);
        $q = (string) preg_replace('/,\s*(UNIQUE )?KEY \w+ \([^)]*\)/', '', $q);
        $q = (string) preg_replace('/ AFTER \w+/', '', $q);
        if (str_contains($q, ' ON DUPLICATE KEY UPDATE value = VALUES(value)')) { $q = str_replace(['INSERT INTO', ' ON DUPLICATE KEY UPDATE value = VALUES(value)'], ['INSERT OR REPLACE INTO', ''], $q); }
        if (str_contains($q, ' ON DUPLICATE KEY UPDATE value = value')) { $q = str_replace(['INSERT INTO', ' ON DUPLICATE KEY UPDATE value = value'], ['INSERT OR IGNORE INTO', ''], $q); }
        return (string) preg_replace('/\)\s*ENGINE=.*$/s', ')', $q);
    }
    public static function exec(string $q, array $a = []): int { $s = self::pdo()->prepare(self::fx($q)); $s->execute($a); return $s->rowCount(); }
    public static function rows(string $q, array $a = []): array { $s = self::pdo()->prepare($q); $s->execute($a); return $s->fetchAll(PDO::FETCH_ASSOC); }
    public static function row(string $q, array $a = []): ?array { $r = self::rows($q, $a); return $r[0] ?? null; }
}

final class PanelApi
{
    public static ?string $lastError = null;
    /** Les compte et base donnés à utiliser(). */
    public static ?array $utilise = null;
    /** [methode, chemin, corps] de chaque requête, lecture ou écriture. */
    public static array $lus = [];
    public static array $ecrits = [];
    /** « METHODE chemin » (expression régulière sans délimiteurs) => code rendu à la place du succès. */
    public static array $refuse = [];
    /** « GET chemin » exact => corps rendu ; défaut : liste vide. */
    public static array $reponses = [];
    /** Identifiants rendus aux POST de création, dans l'ordre. */
    public static int $prochainId = 100;
    /** Chemin dont le POST réussit sans rendre d'identifiant. */
    public static ?string $muet = null;
    /**
     * Ce que les écritures laissent : « collection » => [id => élément]. Un POST y range {id, …corps}, un PATCH …/{id} le
     * complète, un DELETE …/{id} l'enlève (une ligne de checklist par son id ou son task_id), POST …/reorder range la
     * collection dans l'ordre de task_ids ; un GET rend $reponses puis la collection, un GET …/{id} d'une collection connue
     * rend l'élément ou 404. Une catégorie créée sous une section se lit dans /operational-framework/structure/categories,
     * avec son section_id.
     */
    public static array $etat = [];
    /** Vrai : POST …/tasks/reorder répond sans rien changer. */
    public static bool $ordreIgnore = false;
    /** « DELETE chemin » (expression régulière) qui répond 200 avec message "0" : rien n'a été supprimé. */
    public static array $rienSupprime = [];
    /** « DELETE chemin » qui répond 200 avec message "1" sans rien supprimer (le dépôt ne vérifie pas les lignes touchées). */
    public static array $feinte = [];
    /** « POST chemin » qui répond 201 avec inserted_id 0 (insertion ratée) ; rien n'est rangé. */
    public static array $idNul = [];
    /** « POST chemin » qui répond 201 avec un identifiant, sans rien ranger. */
    public static array $fantome = [];

    public static function utiliser(array $cfg): void { self::$utilise = $cfg; }
    public static function configured(): bool { return true; }
    public static function liste(array $d): array
    {
        if (array_is_list($d)) { return array_values(array_filter($d, 'is_array')); }
        foreach (['data', 'items', 'tasks', 'checklists'] as $k) { if (isset($d[$k]) && is_array($d[$k])) { return self::liste($d[$k]); } }
        return [];
    }
    private static function vise(array $motifs, string $m, string $p): bool
    {
        foreach ($motifs as $motif) { if (preg_match('#^' . $motif . '$#', $m . ' ' . $p)) { return true; } }
        return false;
    }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array
    {
        self::$lus[] = [$m, $p, $b];
        if ($m !== 'GET') { self::$ecrits[] = [$m, $p, $b]; }
        foreach (self::$refuse as $motif => $code) {
            if (preg_match('#^' . $motif . '$#', $m . ' ' . $p)) { return ['code' => $code, 'data' => ['message' => 'refusé'], 'erreur' => 'HTTP ' . $code]; }
        }
        if ($m === 'GET') {
            if (!isset(self::$reponses[$p]) && preg_match('#^(.+)/(\d+)$#', $p, $x) && isset(self::$etat[$x[1]])) {
                return isset(self::$etat[$x[1]][(int) $x[2]]) ? ['code' => 200, 'data' => self::$etat[$x[1]][(int) $x[2]], 'erreur' => null]
                    : ['code' => 404, 'data' => ['status' => 'error', 'description' => 'Not found'], 'erreur' => 'HTTP 404'];
            }
            // Le contrat : les listes du panel sont des tableaux nus.
            $d = self::$reponses[$p] ?? [];
            if (isset(self::$etat[$p])) { $d = array_merge(self::liste($d), array_values(self::$etat[$p])); }
            // Les lignes d'une checklist (contrat) : id du lien, checklist_id, task_id, sort_order.
            if (preg_match('#^/operational-framework/checklists/(\d+)/tasks$#', $p, $x)) {
                foreach (array_values($d) as $i => $e) { $d[$i] = $e + ['checklist_id' => (int) $x[1], 'sort_order' => $i + 1, 'note' => '']; }
            }
            return ['code' => 200, 'data' => $d, 'erreur' => null];
        }
        if ($m === 'POST' && $p === self::$muet) { return ['code' => 201, 'data' => null, 'erreur' => null]; }
        if ($m === 'POST' && self::vise(self::$idNul, $m, $p)) { return ['code' => 201, 'data' => ['status' => 'success', 'message' => 'Created', 'inserted_id' => 0], 'erreur' => null]; }
        if ($m === 'POST' && preg_match('#^(.+/tasks)/reorder$#', $p, $x)) {
            if (!self::$ordreIgnore && isset(self::$etat[$x[1]])) {
                $par = [];
                foreach (self::$etat[$x[1]] as $k => $e) { $par[(int) ($e['task_id'] ?? $e['id'])] = [$k, $e]; }
                $neuf = [];
                foreach ((array) ($b['task_ids'] ?? []) as $t) { if (isset($par[(int) $t])) { $neuf[$par[(int) $t][0]] = $par[(int) $t][1]; unset($par[(int) $t]); } }
                foreach ($par as [$k, $e]) { $neuf[$k] = $e; }
                self::$etat[$x[1]] = $neuf;
            }
            return ['code' => 200, 'data' => ['status' => 'success', 'message' => 'Tasks reordered'], 'erreur' => null];
        }
        if ($m === 'POST') {
            $id = self::$prochainId++;
            if (!self::vise(self::$fantome, $m, $p)) {
                $col = $p; $el = ['id' => $id] + ($b ?? []);
                if (preg_match('#^/operational-framework/structure/sections/(\d+)/categories$#', $p, $x)) { $col = '/operational-framework/structure/categories'; $el['section_id'] = (int) $x[1]; }
                self::$etat[$col][$id] = $el;
            }
            // Le contrat : 201 {status, message, inserted_id}.
            return ['code' => 201, 'data' => ['status' => 'success', 'message' => 'Created', 'inserted_id' => $id], 'erreur' => null];
        }
        $rien = $m === 'DELETE' && self::vise(self::$rienSupprime, $m, $p);
        // Une sous-catégorie se crée sous sa catégorie et se supprime par /structure/subcategories/{id}.
        if ($m === 'DELETE' && !$rien && !self::vise(self::$feinte, $m, $p) && preg_match('#^/operational-framework/structure/subcategories/(\d+)$#', $p, $x)) {
            foreach (self::$etat as $col => $els) { if (preg_match('#/structure/categories/\d+/subcategories$#', $col)) { unset(self::$etat[$col][(int) $x[1]]); } }
        }
        if (!$rien && !($m === 'DELETE' && self::vise(self::$feinte, $m, $p)) && preg_match('#^(.+)/(\d+)$#', $p, $x) && isset(self::$etat[$x[1]])) {
            if ($m === 'PATCH' && isset(self::$etat[$x[1]][(int) $x[2]])) { self::$etat[$x[1]][(int) $x[2]] = array_merge(self::$etat[$x[1]][(int) $x[2]], $b ?? []); }
            if ($m === 'DELETE') {
                foreach (self::$etat[$x[1]] as $k => $e) { if ($k === (int) $x[2] || (int) ($e['task_id'] ?? 0) === (int) $x[2]) { unset(self::$etat[$x[1]][$k]); } }
            }
        }
        // Le contrat : DELETE répond 200 {status, message} (« Deletion attempted », message "1" ou "0"), PATCH 204 sans corps.
        if ($m === 'DELETE') { return ['code' => 200, 'data' => ['status' => 'success', 'message' => $rien ? '0' : '1'], 'erreur' => null]; }
        return ['code' => 204, 'data' => null, 'erreur' => null];
    }
    public static function remettre(): void
    {
        self::$lus = []; self::$ecrits = []; self::$refuse = []; self::$reponses = []; self::$prochainId = 100; self::$utilise = null; self::$muet = null;
        self::$etat = []; self::$ordreIgnore = false; self::$rienSupprime = []; self::$feinte = []; self::$idNul = []; self::$fantome = [];
    }
}
function setting(string $k, mixed $d = null): mixed
{
    $r = Db::row('SELECT value FROM ceo_app_setting WHERE k = ?', [$k]);
    return $r === null ? $d : json_decode((string) $r['value'], true);
}
function body(): array { return $GLOBALS['corps'] ?? []; }
function journalAdd(string $actor, string $kind, ?string $project, string $message): void {}
function suApresChangement(array $avant, array $apres): ?array { return null; }
function ep_stores(): array { return [['id' => 's1', 'nom' => 'Atelier - Test', 'status' => 'Ouvert', 'zone' => 'Bruxelles']]; }
function ep_consultants(): array { return []; }
function rapBaseUrl(): string { return 'https://cockpit.test'; }

define('VT_TEST', true);
require __DIR__ . '/visites_tfb_test.php';
// Les visites (lot 2, Task 2) : con_controle, les tâches TF Buddy en cache, les points résolus.
require __DIR__ . '/../src/visites.php';
require __DIR__ . '/../src/visites_questions.php';
require __DIR__ . '/../src/visites_cadre.php';
Db::exec('CREATE TABLE ceo_app_setting (k TEXT PRIMARY KEY, value TEXT)');
ensureVisites();
ensureVisitesTfb();
// La porte (revue finale du lot 2) : les tests qui écrivent dans TF Buddy la trouvent ouverte, comme après un essai conclu
// « invisible » ; ceux de la porte fermée la retirent puis la remettent (porteOuvrir).
const PORTE_OUVERTE = ['le' => '2026-12-10 10:00:00', 'base' => 'test.tfbuddy.invalide', 'resume' => 'Essai conclu : invisible pour les employés (banc).'];
function porteOuvrir(): void { viSettingSet('visitesTfbOuvert', PORTE_OUVERTE); }
function porteFermer(): void { Db::exec('DELETE FROM ceo_app_setting WHERE k = ?', ['visitesTfbOuvert']); }
porteOuvrir();

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

$cfg = ['base' => 'https://test.tfbuddy.invalide/api/v1', 'phone' => 'p', 'password' => 'm'];
$jour = date('Y-m-d');
$base = static function (): void {
    PanelApi::remettre();
    PanelApi::$reponses['/consultant/shops'] = [['id' => 7], ['id' => 9]];
    PanelApi::$reponses['/shops/7/employees'] = [['id' => 31], ['id' => 32]];
};

echo "essai, rapport\n";
$base();
// 100 section, 101 catégorie, 102 sous-catégorie, 103 tâche, 104 checklist ; la tâche est dans la checklist du consultant.
PanelApi::$reponses['/consultant/shops/7/checklists?date=' . $jour] = [['id' => 104, 'name' => 'Visite · Essai', 'tasks' => [['id' => 103]]]];
PanelApi::$reponses['/shops/7/tasks/103/eligible-employees?date=' . $jour] = ['task_id' => 103, 'date' => $jour, 'employees' => [['id' => 31], ['id' => 32]]];
$r = vtEssaiTest($cfg, null);
verifie('le compte de test est celui qu\'on a donné', (PanelApi::$utilise['base'] ?? '') === $cfg['base']);
verifie('invisible pour les employés', $r['visibleEmployes'] === false, json_encode($r['etapes']));
verifie('visible pour le consultant', $r['visibleConsultant'] === true);
verifie('essai conclu et nettoyé', $r['ok'] === true && $r['nettoye'] === true);
verifie('le premier magasin du consultant', in_array(['GET', '/employees/31/tasks', null], PanelApi::$lus, true) && in_array(['GET', '/shops/7/employees', null], PanelApi::$lus, true));
verifie('lit les tâches de chaque employé et du magasin', in_array(['GET', '/employees/32/tasks', null], PanelApi::$lus, true)
    && in_array(['GET', '/consultant/shops/7/tasks', null], PanelApi::$lus, true));
verifie('les checklists du magasin et les éligibles sont lus à la date du jour (requise par le contrat)',
    in_array(['GET', '/consultant/shops/7/checklists?date=' . $jour, null], PanelApi::$lus, true)
    && in_array(['GET', '/shops/7/tasks/103/eligible-employees?date=' . $jour, null], PanelApi::$lus, true), json_encode(array_column(PanelApi::$lus, 1)));
verifie('les éligibles se comptent dans `employees`', $r['eligibles'] === 2, json_encode($r['eligibles']));
$posts = array_values(array_filter(PanelApi::$ecrits, static fn (array $e): bool => $e[0] === 'POST'));
verifie('crée section, catégorie, sous-catégorie, tâche, checklist, lien', array_column($posts, 1) === [
    '/operational-framework/structure/sections', '/operational-framework/structure/sections/100/categories',
    '/operational-framework/structure/categories/101/subcategories', '/tasks', '/operational-framework/checklists',
    '/operational-framework/checklists/104/tasks'], json_encode(array_column($posts, 1)));
verifie('section, catégorie et sous-catégorie partent avec une description (sans elle : 201 et inserted_id 0)',
    ($posts[0][2]['description'] ?? '') === VT_DESCRIPTION && ($posts[1][2]['description'] ?? '') === VT_DESCRIPTION
    && ($posts[2][2]['description'] ?? '') === VT_DESCRIPTION, json_encode(array_column(array_slice($posts, 0, 3), 2), JSON_UNESCAPED_UNICODE));
$tache = $posts[3][2];
verifie('la tâche : sans fréquence, photo demandée, dans la sous-catégorie', array_key_exists('frequency', $tache) && $tache['frequency'] === null
    && (int) $tache['requires_photo'] === 1 && (int) $tache['subcategory_id'] === 102 && $tache['name'] === 'Essai visite · sans fréquence', json_encode($tache));
verifie('la checklist : sans poste', !array_key_exists('workstation_id', $posts[4][2]) && $posts[4][2]['name'] === 'Visite · Essai', json_encode($posts[4][2]));
$dels = array_values(array_filter(PanelApi::$ecrits, static fn (array $e): bool => $e[0] === 'DELETE'));
verifie('supprime tout, dans l\'ordre inverse', array_column($dels, 1) === [
    '/operational-framework/checklists/104/tasks/103', '/operational-framework/checklists/104', '/tasks/103',
    '/operational-framework/structure/subcategories/102', '/operational-framework/structure/categories/101',
    '/operational-framework/structure/sections/100'], json_encode(array_column($dels, 1)));
$fin = array_slice($r['etapes'], -12);
verifie('les étapes finissent par les DELETE, chacun relu', count(array_filter($fin, static fn (array $e): bool => $e[1] === 'DELETE' && $e[3] === 200)) === 6
    && count(array_filter($fin, static fn (array $e): bool => $e[1] === 'GET' && str_starts_with($e[0], 'relecture'))) === 6 && $fin[11][1] === 'GET', json_encode($fin, JSON_UNESCAPED_UNICODE));
verifie('chaque création relue avant la lecture : structure, tâche, checklist, tâche dans la checklist', count(array_filter($r['etapes'],
    static fn (array $e): bool => str_starts_with($e[0], 'relecture : ') && !str_ends_with($e[0], 'supprimée ?'))) === 6
    && in_array(['relecture : checklist', 'GET', '/operational-framework/checklists/104', 200], $r['etapes'], true)
    && in_array(['relecture : tâche dans la checklist', 'GET', '/operational-framework/checklists/104/tasks', 200], $r['etapes'], true), json_encode($r['etapes'], JSON_UNESCAPED_UNICODE));
verifie('la checklist supprimée : 404 à la relecture', in_array(['relecture : checklist supprimée ?', 'GET', '/operational-framework/checklists/104', 404], $r['etapes'], true));
verifie('une étape : [quoi, méthode, chemin, code]', count($r['etapes'][0]) === 4 && is_int($r['etapes'][0][3]));
verifie('l’identifiant rendu par le contrat (201 {status, message, inserted_id}) est lu', vtId(['status' => 'success', 'message' => 'Created', 'inserted_id' => 42]) === 42
    && vtId(['data' => ['inserted_id' => 43]]) === 43 && vtId(['status' => 'success', 'message' => 'Created']) === 0);
verifie('la forme d’une réponse sans identifiant : les champs, inserted_id, status et message, aucune autre valeur',
    vtFormeReponse(['status' => 'success', 'message' => 'Created', 'inserted_id' => 0, 'data' => ['phone' => '+3247', 'token' => 'abc']])
        === 'champs : status, message, inserted_id, data{phone, token} ; inserted_id = 0 ; status = « success » ; message = « Created »'
    && !str_contains(vtFormeReponse(['data' => ['phone' => '+3247', 'token' => 'abc']]), '+3247')
    && vtFormeReponse(null) === 'corps illisible' && vtFormeReponse([]) === 'champs : aucun');
verifie('un élément déjà présent sous ce nom est retrouvé (le plus grand numéro), rien sinon',
    vtEssaiParNom([['id' => 7, 'name' => 'Visites (essai)'], ['id' => 9, 'name' => ' Visites (essai) '], ['id' => 12, 'name' => 'Autre']], 'Visites (essai)') === 9
    && vtEssaiParNom([['id' => 12, 'name' => 'Autre']], 'Visites (essai)') === 0 && vtEssaiParNom([], 'Visites (essai)') === 0);

echo "visible pour les employés\n";
$base();
PanelApi::$reponses['/employees/32/tasks'] = [['id' => 103, 'name' => 'Essai visite · sans fréquence', 'priority' => 3, 'is_done' => false]];
$r = vtEssaiTest($cfg, 7);
verifie('visibleEmployes vrai', $r['visibleEmployes'] === true && $r['ok'] === true);
verifie('visibleConsultant faux quand les listes du consultant ne l\'ont pas', $r['visibleConsultant'] === false);
verifie('nettoyé quand même', $r['nettoye'] === true);

echo "le magasin demandé\n";
$base();
PanelApi::$reponses['/shops/9/employees'] = [['id' => 51]];
$r = vtEssaiTest($cfg, 9);
verifie('--shop= est suivi', in_array(['GET', '/employees/51/tasks', null], PanelApi::$lus, true) && !in_array(['GET', '/shops/7/employees', null], PanelApi::$lus, true));
$base();
$r = vtEssaiTest($cfg, 4);
verifie('un magasin que le consultant n\'a pas : rien n\'est écrit', $r['ok'] === false && PanelApi::$ecrits === [], json_encode(PanelApi::$ecrits));

echo "un refus\n";
$base();
PanelApi::$refuse['POST /tasks'] = 403;
$r = vtEssaiTest($cfg, null);
verifie('refus de la tâche : essai non conclu', $r['ok'] === false);
$dels = array_column(array_filter(PanelApi::$ecrits, static fn (array $e): bool => $e[0] === 'DELETE'), 1);
verifie('ce qui était créé est supprimé, sous-catégorie, catégorie, section', array_values($dels) === [
    '/operational-framework/structure/subcategories/102', '/operational-framework/structure/categories/101', '/operational-framework/structure/sections/100'], json_encode($dels));
verifie('nettoyé', $r['nettoye'] === true);
$base();
PanelApi::$refuse['DELETE /operational-framework/structure/sections/\d+'] = 405;
$r = vtEssaiTest($cfg, null);
verifie('une suppression refusée : le code est noté, nettoye faux', $r['nettoye'] === false && $r['ok'] === true
    && in_array(405, array_column($r['etapes'], 3), true), json_encode(array_slice($r['etapes'], -2)));
$base();
PanelApi::$reponses['/shops/7/employees'] = [];
$r = vtEssaiTest($cfg, null);
verifie('sans employé : pas de conclusion, tout supprimé', $r['ok'] === false && $r['nettoye'] === true);

$base();
PanelApi::$rienSupprime = ['DELETE /tasks/\d+'];
$r = vtEssaiTest($cfg, null);
verifie('une suppression qui répond message "0" (rien supprimé) : nettoye faux, notée', $r['nettoye'] === false && $r['ok'] === true
    && (bool) array_filter($r['etapes'], static fn (array $e): bool => str_contains($e[0], 'rien supprimé') && $e[2] === '/tasks/103'), json_encode(array_slice($r['etapes'], -4), JSON_UNESCAPED_UNICODE));
verifie('vtSupprime : "", "0", "false", sans message ou illisible disent rien supprimé ; "1" et "true", supprimé annoncé',
    !vtSupprime(['code' => 200, 'data' => ['status' => 'success', 'message' => '']]) && !vtSupprime(['code' => 200, 'data' => ['status' => 'success', 'message' => '0']])
    && !vtSupprime(['code' => 200, 'data' => ['message' => 'false']]) && !vtSupprime(['code' => 200, 'data' => ['message' => false]])
    && vtSupprime(['code' => 200, 'data' => ['status' => 'success', 'message' => '1']]) && vtSupprime(['code' => 200, 'data' => ['message' => 'true']])
    && !vtSupprime(['code' => 204, 'data' => null]) && !vtSupprime(['code' => 200, 'data' => ['status' => 'success']])
    && !vtSupprime(['code' => 200, 'data' => ['message' => ['x']]]) && !vtSupprime(['code' => 405, 'data' => ['message' => '1']]));

$base();
PanelApi::$muet = '/tasks';
$r = vtEssaiTest($cfg, null);
verifie('une création sans identifiant lisible : nettoye faux', $r['nettoye'] === false && $r['ok'] === false);

echo "relectures (revue, fix round 3)\n";
$base();
PanelApi::$idNul = ['POST /operational-framework/checklists/\d+/tasks'];
$r = vtEssaiTest($cfg, null);
verifie('lien 201 avec inserted_id 0 : rien de conclu (sortie 2, pas 0), aucune lecture de visibilité', $r['ok'] === false && $r['visibleEmployes'] === false
    && str_contains((string) $r['raison'], 'inserted_id 0') && !in_array(['GET', '/employees/31/tasks', null], PanelApi::$lus, true) && $r['nettoye'] === true,
    json_encode([$r['raison'], $r['nettoye']], JSON_UNESCAPED_UNICODE));
$base();
PanelApi::$fantome = ['POST /operational-framework/checklists/\d+/tasks'];
$r = vtEssaiTest($cfg, null);
verifie('lien annoncé mais absent de la checklist à la relecture : rien de conclu', $r['ok'] === false && str_contains((string) $r['raison'], 'tâche dans la checklist : absent')
    && !in_array(['GET', '/employees/31/tasks', null], PanelApi::$lus, true), json_encode($r['raison'], JSON_UNESCAPED_UNICODE));
$base();
PanelApi::$fantome = ['POST /tasks'];
$r = vtEssaiTest($cfg, null);
verifie('tâche annoncée mais absente de GET /tasks : rien de conclu, ni checklist créée', $r['ok'] === false && str_contains((string) $r['raison'], 'tâche : absent')
    && !in_array('/operational-framework/checklists', array_column(PanelApi::$ecrits, 1), true), json_encode($r['raison'], JSON_UNESCAPED_UNICODE));
$base();
PanelApi::$feinte = ['DELETE /tasks/\d+'];
$r = vtEssaiTest($cfg, null);
verifie('DELETE « 1 » mais la tâche encore lisible : nettoye faux, noté', $r['ok'] === true && $r['nettoye'] === false
    && (bool) array_filter($r['etapes'], static fn (array $e): bool => str_contains($e[0], 'tâche — encore là')), json_encode(array_slice($r['etapes'], -8), JSON_UNESCAPED_UNICODE));
$base();
PanelApi::$feinte = ['DELETE /operational-framework/checklists/\d+'];
$r = vtEssaiTest($cfg, null);
verifie('DELETE « 1 » mais la checklist encore lisible (200 au lieu de 404) : nettoye faux', $r['nettoye'] === false
    && (bool) array_filter($r['etapes'], static fn (array $e): bool => str_contains($e[0], 'checklist — encore là')));
$base();
PanelApi::$reponses['/employees/32/tasks'] = [['id' => 103, 'name' => 'Essai visite - sans frequence', 'priority' => 3, 'is_done' => false]];
$r = vtEssaiTest($cfg, null);
verifie('la tâche rendue sous un autre nom (encodage, traduction) : visible, au numéro', $r['visibleEmployes'] === true && $r['ok'] === true);
$base();
PanelApi::$refuse['GET /shops/\d+/employees'] = 403;
PanelApi::$refuse['GET /shops/\d+/employees/evaluation-summary'] = 403;
$r = vtEssaiTest($cfg, null);
verifie('liste des employés refusée (403) : sortie 2, la raison dite en clair, rien d\'écrit', $r['ok'] === false
    && $r['raison'] === 'liste des employés refusée (droits du compte de test)' && PanelApi::$ecrits === [], json_encode($r['raison'], JSON_UNESCAPED_UNICODE));
$base();
PanelApi::$refuse['GET /shops/\d+/employees'] = 403;
PanelApi::$reponses['/shops/7/employees/evaluation-summary'] = ['31' => ['avg_rating' => 4.5, 'eval_count' => 2, 'last_eval_date' => '2026-12-01', 'has_notes' => false]];
$r = vtEssaiTest($cfg, null);
verifie('repli : les employés évalués (evaluation-summary, rangé par numéro) ; tâche non vue → jamais « invisible » (sortie 2, pas 0)', $r['ok'] === false
    && $r['visibleEmployes'] === false && $r['raison'] === VT_LISTE_PARTIELLE && str_contains($r['raison'], 'liste partielle des employés (évalués seulement) : rien de conclu')
    && in_array(['GET', '/employees/31/tasks', null], PanelApi::$lus, true) && !in_array(['GET', '/employees/32/tasks', null], PanelApi::$lus, true)
    && str_starts_with((string) $r['employesSource'], 'evaluation-summary') && $r['nettoye'] === true, json_encode([$r['raison'], $r['employesSource']], JSON_UNESCAPED_UNICODE));
$base();
PanelApi::$refuse['GET /shops/\d+/employees'] = 403;
PanelApi::$reponses['/shops/7/employees/evaluation-summary'] = ['31' => ['avg_rating' => 4.5, 'eval_count' => 2, 'last_eval_date' => '2026-12-01', 'has_notes' => false]];
PanelApi::$reponses['/employees/31/tasks'] = [['id' => 103, 'name' => 'Essai visite · sans fréquence', 'priority' => 3, 'is_done' => false]];
$r = vtEssaiTest($cfg, null);
verifie('repli : la tâche vue par un employé évalué → « visible » se conclut (sortie 3)', $r['ok'] === true && $r['visibleEmployes'] === true && $r['raison'] === null,
    json_encode([$r['raison'], $r['employesSource']], JSON_UNESCAPED_UNICODE));

echo "liste des employés lue avec le compte admin (lecture seule)\n";
$base();
PanelApi::$refuse['GET /shops/\d+/employees'] = 403;
PanelApi::$reponses['/consultant/shops/7/checklists?date=' . $jour] = [['id' => 104, 'name' => 'Visite · Essai', 'tasks' => [['id' => 103]]]];
PanelApi::$reponses['/shops/7/tasks/103/eligible-employees?date=' . $jour] = ['task_id' => 103, 'date' => $jour, 'employees' => [['id' => 31], ['id' => 32]]];
$adminLus = [];
$adminLire = static function (string $chemin) use (&$adminLus): array { $adminLus[] = $chemin; return ['code' => 200, 'data' => [['id' => 31], ['id' => 32]]]; };
$r = vtEssaiTest($cfg, null, $adminLire);
verifie('consultant refusé : la liste complète lue avec le compte admin → « invisible » se conclut (sortie 0)', $r['ok'] === true
    && $r['visibleEmployes'] === false && $r['employesSource'] === 'shops/employees (compte admin)' && $adminLus === ['/shops/7/employees']
    && in_array(['GET', '/employees/32/tasks', null], PanelApi::$lus, true) && vtSortie($r) === 0, json_encode([$r['raison'], $r['employesSource'], $adminLus], JSON_UNESCAPED_UNICODE));
verifie('le compte admin ne sert qu\'à cette lecture : tout le reste passe par le compte de test', in_array(['employés du magasin (compte admin, lecture)', 'GET', '/shops/7/employees', 200], $r['etapes'], true)
    && count(array_filter($r['etapes'], static fn (array $e): bool => str_contains($e[0], 'admin'))) === 1);
$base();
PanelApi::$refuse['GET /shops/\d+/employees'] = 403;
PanelApi::$reponses['/shops/7/employees/evaluation-summary'] = ['31' => ['avg_rating' => 4.5, 'eval_count' => 2, 'last_eval_date' => '2026-12-01', 'has_notes' => false]];
$r = vtEssaiTest($cfg, null, static fn (string $c): array => ['code' => 403, 'data' => null]);
verifie('compte admin refusé aussi : repli sur les évalués, rien de conclu', $r['ok'] === false && $r['raison'] === VT_LISTE_PARTIELLE
    && in_array(['employés du magasin (compte admin, lecture)', 'GET', '/shops/7/employees', 403], $r['etapes'], true));
$base();
$r = vtEssaiTest($cfg, null, static function (string $c): array { throw new RuntimeException('ne doit pas servir'); });
verifie('consultant autorisé : le compte admin ne sert pas', $r['employesSource'] === 'shops/employees');

echo "le lecteur admin\n";
$http = [];
$lect = vtAdminLecteur('https://test.example/api/v1/', 'P', 'S', static function (string $m, string $url, ?array $corps, ?string $jeton) use (&$http): array {
    $http[] = [$m, $url, $corps, $jeton];
    return str_ends_with($url, '/admin/auth/login') ? ['code' => 200, 'data' => ['access_token' => 'J']] : ['code' => 200, 'data' => [['id' => 1]]];
});
$a = $lect('/shops/4/employees'); $b = $lect('/shops/4/employees');
verifie('connexion /admin/auth/login une fois, puis GET avec le jeton', $a['data'] === [['id' => 1]] && count($http) === 3
    && $http[0] === ['POST', 'https://test.example/api/v1/admin/auth/login', ['phone' => 'P', 'password' => 'S'], null]
    && $http[1] === ['GET', 'https://test.example/api/v1/shops/4/employees', null, 'J'] && $http[2][0] === 'GET', json_encode($http));
$http = [];
$lect = vtAdminLecteur('https://test.example/api/v1', 'P', 'S', static function (string $m, string $url, ?array $corps, ?string $jeton) use (&$http): array {
    $http[] = [$m, $url]; return ['code' => 401, 'data' => ['message' => 'non']];
});
verifie('connexion admin refusée : le code rendu, aucun GET', $lect('/shops/4/employees')['code'] === 401 && count($http) === 1);
$http = [];
$lect = vtAdminLecteur('https://test.example/api/v1', 'P', 'S', static function (string $m, string $url, ?array $corps, ?string $jeton) use (&$http): array {
    $http[] = [$m, $url, $corps];
    if (str_ends_with($url, '/admin/auth/login')) { return ['code' => 404, 'data' => null]; }
    return str_ends_with($url, '/admin/authenticate') ? ['code' => 200, 'data' => ['data' => ['token' => 'K']]] : ['code' => 200, 'data' => []];
});
$lect('/shops/4/employees');
verifie('repli /admin/authenticate {login, password}', ($http[1][2] ?? null) === ['login' => 'P', 'password' => 'S'] && ($http[2][0] ?? '') === 'GET');

echo "les clés et la base\n";
verifie('préfixe par défaut', vtNomsCles(null) === ['pil_tfbuddy_test_base', 'pil_tfbuddy_test_phone', 'pil_tfbuddy_test_password']);
verifie('--cles= change le préfixe', vtNomsCles('abc_') === ['abc_base', 'abc_phone', 'abc_password']);
verifie('la production est refusée comme base de test', !vtBaseSure('https://atelierby.tfbuddy.com/api/v1', 'https://atelierby.tfbuddy.com/api/v1')
    && !vtBaseSure('https://ATELIERBY.tfbuddy.com:443/x', 'https://atelierby.tfbuddy.com/api/v1') && vtBaseSure('https://test.tfbuddy.invalide/api/v1', 'https://atelierby.tfbuddy.com/api/v1')
    && !vtBaseSure('pas une url', 'https://atelierby.tfbuddy.com/api/v1'));
verifie('les noms de clés qui ressemblent à un compte de test', vtCandidates([['cle' => 'tfbuddy_password'], ['cle' => 'mar_x'], ['cle' => 'pil_Test_a', 'valeur' => 'secret']]) === ['tfbuddy_password', 'pil_Test_a']);

echo "les points résolus depuis TF Buddy\n";
/** Aides du banc : une ligne de con_controle, l'oubli du cache des tâches. */
function controle(int $tache, array $x): void
{
    $l = $x + ['ref' => 't' . $tache, 'module' => 'hygiene', 'photo' => 'aucune', 'reponse' => 'etat', 'choix' => null, 'min' => null, 'max' => null,
        'unite' => null, 'score' => 1, 'poids' => 1, 'visite_seule' => 0, 'nom' => '', 'nom_nl' => null];
    Db::exec('DELETE FROM con_controle WHERE tfb_task_id = ?', [$tache]);
    Db::exec('INSERT INTO con_controle (tfb_task_id, ref, module, photo, reponse, choix, min, max, unite, score, poids, visite_seule, nom, nom_nl, modifie_le, par)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [$tache, $l['ref'], $l['module'], $l['photo'], $l['reponse'], $l['choix'], $l['min'], $l['max'], $l['unite'],
        $l['score'], $l['poids'], $l['visite_seule'], $l['nom'], $l['nom_nl'], '2026-12-10 09:00:00', 'banc']);
}
function oublierCache(): void { Db::exec('DELETE FROM ceo_app_setting WHERE k = ?', ['visitesTfbTaches']); vtTachesCache(true); }

PanelApi::remettre(); oublierCache();
PanelApi::$reponses['/tasks'] = ['data' => [
    ['id' => 4812, 'name' => 'Frigo vitrine ≤ 4 °C', 'requires_photo' => 0, 'is_active' => 1, 'subcategory' => ['name' => 'Hygiène'], 'frequency' => null],
    ['id' => 4813, 'name' => 'Sol zone production propre', 'requires_photo' => 1, 'is_active' => 1, 'subcategory_name' => 'Hygiène', 'frequency' => 'daily'],
    ['id' => 4814, 'name' => 'Accueil du client', 'requires_photo' => 0, 'is_active' => 1]]];
PanelApi::$reponses['/tasks/name-aliases'] = ['data' => [['fk_id' => 4812, 'lang_code' => 'nl', 'base_value' => 'Frigo vitrine ≤ 4 °C', 'alias_value' => 'Koelvitrine ≤ 4 °C', 'effective_value' => 'Koelvitrine ≤ 4 °C'],
    ['fk_id' => 4813, 'lang_code' => 'nl', 'base_value' => 'Sol zone production propre', 'alias_value' => null, 'effective_value' => 'Sol zone production propre']]];
$taches = vtTaches(true);
verifie('vtTaches : lu par GET /tasks et /tasks/name-aliases', in_array(['GET', '/tasks', null], PanelApi::$lus, true) && in_array(['GET', '/tasks/name-aliases', null], PanelApi::$lus, true) && PanelApi::$ecrits === []);
verifie('vtTaches : une tâche par numéro, son néerlandais, sa photo', ($taches[4812]['nom'] ?? '') === 'Frigo vitrine ≤ 4 °C' && $taches[4812]['nomNl'] === 'Koelvitrine ≤ 4 °C'
    && $taches[4812]['photoRequise'] === false && $taches[4813]['photoRequise'] === true && $taches[4813]['nomNl'] === null && $taches[4812]['actif'] === true
    && $taches[4812]['sousCategorie'] === 'Hygiène' && $taches[4813]['frequence'] === 'daily', json_encode($taches, JSON_UNESCAPED_UNICODE));
PanelApi::remettre();
verifie('vtTaches : gardé un jour, rien n’est relu', count(vtTaches()) === 3 && PanelApi::$lus === []);
PanelApi::$refuse['GET /tasks'] = 503;
verifie('vtTaches : une lecture refusée rend le cache tel quel', count(vtTaches(true)) === 3 && (setting('visitesTfbTaches')['taches'][4812]['nom'] ?? '') === 'Frigo vitrine ≤ 4 °C');
PanelApi::remettre();
// Revue finale du lot 2 (C2) : une liste vide quand le cache ne l'est pas est un incident, pas « plus aucune tâche » ; des alias
// refusés gardent le néerlandais du cache. Et le cache gardé pour la requête (C1) suit chaque relecture.
$brutCache = Db::row('SELECT value FROM ceo_app_setting WHERE k = ?', ['visitesTfbTaches'])['value'];
PanelApi::$reponses['/tasks'] = [];
verifie('vtTaches : une liste vide garde le cache d’avant', count(vtTaches(true)) === 3 && count(vtTachesCache()) === 3
    && Db::row('SELECT value FROM ceo_app_setting WHERE k = ?', ['visitesTfbTaches'])['value'] === $brutCache);
PanelApi::remettre();
PanelApi::$reponses['/tasks'] = [['id' => 4812, 'name' => 'Frigo vitrine ≤ 3 °C', 'requires_photo' => 0, 'is_active' => 1], ['id' => 4815, 'name' => 'Caisse', 'is_active' => 1]];
PanelApi::$refuse['GET /tasks/name-aliases'] = 503;
$t2 = vtTaches(true);
verifie('vtTaches : des alias refusés gardent le néerlandais du cache', ($t2[4812]['nomNl'] ?? null) === 'Koelvitrine ≤ 4 °C' && array_key_exists('nomNl', $t2[4815] ?? []) && $t2[4815]['nomNl'] === null
    && ($t2[4812]['nom'] ?? '') === 'Frigo vitrine ≤ 3 °C', json_encode($t2, JSON_UNESCAPED_UNICODE));
verifie('vtTachesCache : gardé pour la requête, oublié dès que vtTaches réécrit le cache', count(vtTachesCache()) === 2 && (vtTachesCache()[4812]['nom'] ?? '') === 'Frigo vitrine ≤ 3 °C');
PanelApi::remettre();
Db::exec('UPDATE ceo_app_setting SET value = ? WHERE k = ?', [$brutCache, 'visitesTfbTaches']);
vtTachesCache(true);

controle(4812, ['ref' => 'frigo', 'photo' => 'facultative', 'reponse' => 'nombre', 'unite' => '°C', 'min' => 0, 'max' => 4, 'poids' => 1, 'nom' => 'Frigo (ancien nom)']);
$p = vtPoint(['tache' => 4812, 'module' => 'hygiene', 'nom' => 'Frigo (ancien nom)']);
verifie('point : tâche du cache', $p['ref'] === 'frigo' && $p['photo'] === true && $p['photoExigee'] === false && $p['type'] === 'nombre' && $p['unite'] === '°C'
    && $p['min'] == 0 && $p['max'] == 4 && $p['tfb'] === 4812 && $p['introuvable'] === false && $p['libelle'] === 'Frigo vitrine ≤ 4 °C' && $p['libelle_nl'] === 'Koelvitrine ≤ 4 °C'
    && $p['poids'] === 1 && $p['score'] === true, json_encode($p, JSON_UNESCAPED_UNICODE));
verifie('point : aucun appel au panel', PanelApi::$lus === []);
controle(4813, ['ref' => 'sol', 'photo' => 'facultative', 'reponse' => 'etat']);
$p = vtPoint(['tache' => 4813, 'module' => 'hygiene', 'nom' => 'Sol']);
verifie('point : la tâche demande la photo', $p['photo'] === true && $p['photoExigee'] === true, json_encode($p, JSON_UNESCAPED_UNICODE));
controle(4814, ['ref' => 'accueil', 'photo' => 'aucune', 'reponse' => 'aucune', 'score' => 1, 'poids' => 2]);
$p = vtPoint(['tache' => 4814, 'module' => 'msp', 'nom' => 'Accueil']);
verifie('point : sans réponse', $p['type'] === 'aucune' && $p['score'] === false && $p['photo'] === false && $p['photoExigee'] === false, json_encode($p, JSON_UNESCAPED_UNICODE));
verifie('point : « Sans réponse » est un type de réponse', (VI_TYPES_REPONSE['aucune'] ?? null) === ['fr' => 'Sans réponse', 'nl' => 'Zonder antwoord']
    && viPointNormalise(['ref' => 'x', 'libelle' => 'X', 'type' => 'aucune'])['score'] === false);
controle(9001, ['ref' => 'vitrine16', 'reponse' => 'ouinon', 'nom' => 'Vitrine pleine à 16 h', 'nom_nl' => 'Vitrine vol om 16 u']);
$p = vtPoint(['tache' => 9001, 'module' => 'produit', 'nom' => 'Vitrine (formulaire)']);
verifie('point : tâche introuvable', $p['introuvable'] === true && $p['libelle'] === 'Vitrine pleine à 16 h' && $p['libelle_nl'] === 'Vitrine vol om 16 u'
    && $p['ref'] === 'vitrine16' && $p['type'] === 'ouinon' && $p['tfb'] === 9001, json_encode($p, JSON_UNESCAPED_UNICODE));
$p = vtPoint(['tache' => 9002, 'module' => 'produit', 'nom' => 'Pain blanc']);
verifie('point : introuvable et sans ligne, le nom du formulaire', $p['introuvable'] === true && $p['libelle'] === 'Pain blanc' && $p['ref'] === 't9002' && $p['type'] === 'aucune');
Db::exec('DELETE FROM con_controle WHERE tfb_task_id = ?', [4813]);
$p = vtPoint(['tache' => 4813, 'module' => 'hygiene', 'nom' => 'Sol']);
verifie('point : dans le cache sans ligne con_controle, sans réponse, la photo de la tâche', $p['type'] === 'aucune' && $p['ref'] === 't4813' && $p['photo'] === true
    && $p['photoExigee'] === true && $p['score'] === false && $p['introuvable'] === false, json_encode($p, JSON_UNESCAPED_UNICODE));
controle(4813, ['ref' => 'sol', 'photo' => 'facultative', 'reponse' => 'etat', 'nom' => 'Sol zone production propre']);

$formulaire = [['tache' => 9002, 'module' => 'produit', 'nom' => 'Pain blanc'], ['tache' => 4812, 'module' => 'hygiene', 'nom' => 'Frigo'],
    ['tache' => 9001, 'module' => 'produit', 'nom' => 'Vitrine']];
$cl = vtChecklist($formulaire);
verifie('vtChecklist : modules dans l\'ordre d\'apparition', array_column($cl, 'id') === ['produit', 'hygiene'] && array_column($cl[0]['points'], 'ref') === ['t9002', 'vitrine16']
    && array_column($cl[1]['points'], 'ref') === ['frigo'] && $cl[0]['nom'] === 'Produit' && $cl[1]['nom'] === 'Hygiène' && ($cl[1]['nom_nl'] ?? '') === 'Hygiëne', json_encode($cl, JSON_UNESCAPED_UNICODE));

echo "vcTypes et viChecklist suivent le formulaire\n";
oublierCache();
viSettingSet('visitesTypes', [['code' => 'hygiene', 'nom' => 'Hygiène', 'tfbChecklistId' => 77,
    'formulaire' => [['tache' => 4813, 'module' => 'hygiene', 'nom' => 'Sol (formulaire)'], ['tache' => 4815, 'module' => 'hygiene', 'nom' => 'Lave-mains']]]]);
PanelApi::remettre();
$h = vcType('hygiene');
verifie('vcTypes : aucun appel au panel', PanelApi::$lus === [], json_encode(PanelApi::$lus));
verifie('vcTypes : la checklist vient des noms gardés', array_column($h['checklist'][0]['points'] ?? [], 'libelle') === ['Sol zone production propre', 'Lave-mains']
    && $h['points'] === 2 && $h['tfbChecklistId'] === 77 && count($h['formulaire']) === 2, json_encode($h['checklist'], JSON_UNESCAPED_UNICODE));
verifie('vcTypes : un type sans formulaire garde sa checklist', vcType('msp')['points'] === 8 && vcType('msp')['formulaire'] === []);
$avantReg = viChecklist();
viSettingSet('visitesTypes', [['code' => 'reguliere', 'nom' => 'Régulière', 'formulaire' => $formulaire]]);
$reg = viChecklist();
verifie('viChecklist : la régulière suit son formulaire', array_column($reg, 'id') === ['produit', 'hygiene'] && array_column($reg[0]['points'], 'ref') === ['t9002', 'vitrine16']
    && $reg !== $avantReg && vcType('reguliere')['checklist'] === $reg && PanelApi::$lus === [], json_encode($reg, JSON_UNESCAPED_UNICODE));

echo "PUT /visites/cadre garde le formulaire\n";
viSettingSet('visitesTypes', [['code' => 'hygiene', 'nom' => 'Hygiène', 'tfbChecklistId' => 77, 'formulaire' => [['tache' => 4813, 'module' => 'hygiene', 'nom' => 'Sol']]]]);
$envoi = [];
foreach (vcTypes() as $t) { $envoi[] = array_intersect_key($t, array_flip(['code', 'nom', 'duree', 'profil', 'actif', 'dynamique', 'annoncee', 'mode', 'rapportAuto', 'taches'])); }
$GLOBALS['corps'] = ['types' => $envoi]; wr_visites_cadre_put();
$h = vcType('hygiene');
verifie('un type envoyé sans formulaire ni checklist TF Buddy les garde', $h['tfbChecklistId'] === 77 && $h['formulaire'] === [['tache' => 4813, 'module' => 'hygiene', 'nom' => 'Sol']], json_encode($h['formulaire']));
verifie('l’écriture des types n’appelle pas le panel', PanelApi::$lus === []);

echo "La liste standard de la régulière ne se perd pas (revue Task 2, Important 1)\n";
$standard = [['id' => 'visuel', 'nom' => 'Visuel', 'points' => [['ref' => 'vitrine_std', 'libelle' => 'Vitrine du lot 1', 'photo' => true]]],
    ['id' => 'hygiene', 'nom' => 'Hygiène', 'points' => [['ref' => 'sol_std', 'libelle' => 'Sol du lot 1']]]];
viSettingSet('visitesChecklist', $standard);
$brutStandard = Db::row('SELECT value FROM ceo_app_setting WHERE k = ?', ['visitesChecklist'])['value'];
viSettingSet('visitesTypes', [['code' => 'reguliere', 'nom' => 'Régulière', 'formulaire' => $formulaire]]);
PanelApi::remettre();
$g = ep_visites_reglages();
verifie('GET /visites/reglages : la liste standard, pas celle du formulaire', array_column($g['checklist'], 'id') === ['visuel', 'hygiene']
    && $g['checklist'][0]['points'][0]['ref'] === 'vitrine_std' && $g['checklist'] === viChecklistStandard() && array_column(viChecklist(), 'id') === ['produit', 'hygiene'],
    json_encode($g['checklist'], JSON_UNESCAPED_UNICODE));
$GLOBALS['corps'] = ['checklist' => viChecklist(), 'seuils' => ['p0Jours' => 5]];
$r = wr_visites_reglages_put();
verifie('PUT /visites/reglages : la checklist résolue renvoyée ne touche pas la liste standard, les seuils sont gardés',
    Db::row('SELECT value FROM ceo_app_setting WHERE k = ?', ['visitesChecklist'])['value'] === $brutStandard && viSeuils()['p0Jours'] === 5
    && $r['checklist'] === viChecklistStandard(), json_encode(setting('visitesChecklist'), JSON_UNESCAPED_UNICODE));
$envoi = [];
foreach (vcTypes() as $t) { $envoi[] = array_intersect_key($t, array_flip(['code', 'nom', 'duree', 'profil', 'actif', 'dynamique', 'annoncee', 'mode', 'rapportAuto', 'checklist', 'taches'])); }
$GLOBALS['corps'] = ['types' => $envoi]; wr_visites_cadre_put();
verifie('PUT /visites/cadre : la régulière à formulaire ne réécrit pas la liste standard',
    Db::row('SELECT value FROM ceo_app_setting WHERE k = ?', ['visitesChecklist'])['value'] === $brutStandard && count(vcType('reguliere')['formulaire']) === 3,
    json_encode(setting('visitesChecklist'), JSON_UNESCAPED_UNICODE));
viSettingSet('visitesTypes', [['code' => 'reguliere', 'nom' => 'Régulière']]);
$GLOBALS['corps'] = ['checklist' => [['id' => 'visuel', 'nom' => 'Visuel', 'points' => [['ref' => 'neuf', 'libelle' => 'Point neuf']]]]];
wr_visites_reglages_put();
verifie('sans formulaire, PUT /visites/reglages écrit la liste standard comme avant', array_column(viChecklist()[0]['points'], 'ref') === ['neuf']);
verifie('ni lecture ni écriture au panel', PanelApi::$lus === []);

echo "Le contrôle sans réponse (Task 6)\n";
// Un point « sans réponse » ne compte jamais, même lu d'une checklist gelée sans sa clé score (ou avec score vrai).
$clSans = [['id' => 'visuel', 'nom' => 'Visuel', 'points' => [['ref' => 'facade', 'libelle' => 'Façade', 'type' => 'etat'],
    ['ref' => 'bons', 'libelle' => 'Bons de commande', 'type' => 'aucune', 'photo' => true], ['ref' => 'vu', 'libelle' => 'Vu', 'type' => 'aucune', 'score' => true, 'poids' => 3]]]];
$s = viScore($clSans, [['ref' => 'facade', 'module' => 'visuel', 'etat' => 'ko'], ['ref' => 'bons', 'module' => 'visuel', 'etat' => 'ok'],
    ['ref' => 'vu', 'module' => 'visuel', 'etat' => 'ok']]);
$vid = (int) Db::pdo()->query("INSERT INTO con_visite (shop_id, prevu_le, statut, type_code, cree_le, maj_le, checklist) VALUES ('s1', '2026-12-10', 'en_cours', 'reguliere', '2026-12-10 09:00:00', '2026-12-10 09:00:00', "
    . Db::pdo()->quote(json_encode($clSans, JSON_UNESCAPED_UNICODE)) . ") RETURNING id")->fetchColumn();
foreach ([['facade', 'ok'], ['bons', 'ok'], ['vu', 'ok']] as [$ref, $etat]) {
    Db::exec('INSERT INTO con_visite_point (visite_id, point_ref, module, etat, maj_le) VALUES (?,?,?,?,?)', [$vid, $ref, 'visuel', $etat, '2026-12-10 09:00:00']);
}
$sv = viScoreVisite(Db::row('SELECT * FROM con_visite WHERE id = ?', [$vid]), false);
verifie('score : un point sans réponse ne compte pas', $s['score'] === 0 && $s['n'] === 1 && ($sv['score'] ?? null) === 100 && ($sv['n'] ?? null) === 1,
    json_encode([$s, $sv], JSON_UNESCAPED_UNICODE));

// La régulière a son formulaire : la checklist renvoyée telle quelle passe (seuils écrits), une checklist changée est refusée.
viSettingSet('visitesChecklist', $standard);
viSettingSet('visitesTypes', [['code' => 'reguliere', 'nom' => 'Régulière', 'formulaire' => $formulaire]]);
$seuilsAvant = Db::row('SELECT value FROM ceo_app_setting WHERE k = ?', ['visitesSeuils'])['value'] ?? null;
$change = viChecklistStandard(); $change[0]['points'][] = ['ref' => 'ajout', 'libelle' => 'Question ajoutée'];
$GLOBALS['corps'] = ['checklist' => $change, 'seuils' => ['p0Jours' => 9]];
$r = @wr_visites_reglages_put();
$refus = ($r['error'] ?? '') === 'Le formulaire de la Régulière se règle dans Types de visite'
    && Db::row('SELECT value FROM ceo_app_setting WHERE k = ?', ['visitesChecklist'])['value'] === $brutStandard
    && (Db::row('SELECT value FROM ceo_app_setting WHERE k = ?', ['visitesSeuils'])['value'] ?? null) === $seuilsAvant;
$GLOBALS['corps'] = ['checklist' => viChecklistStandard(), 'seuils' => ['p0Jours' => 6]];
$r2 = @wr_visites_reglages_put();
$GLOBALS['corps'] = ['seuils' => ['p0Jours' => 7]];
$r3 = @wr_visites_reglages_put();
viSettingSet('visitesTypes', [['code' => 'reguliere', 'nom' => 'Régulière']]);
$GLOBALS['corps'] = ['checklist' => $change];
$r4 = @wr_visites_reglages_put();
verifie('réglages : checklist de la régulière refusée quand elle a un formulaire', $refus
    && ($r2['ok'] ?? false) === true && ($r3['ok'] ?? false) === true && viSeuils()['p0Jours'] === 7
    && ($r4['ok'] ?? false) === true && array_column(viChecklist()[0]['points'], 'ref') === ['vitrine_std', 'ajout'],
    json_encode([$r, $r2['error'] ?? null, $r3['error'] ?? null, $r4['error'] ?? null], JSON_UNESCAPED_UNICODE));

echo "Le formulaire d'un type écrit dans TF Buddy (Task 3)\n";
/** Aides du banc : repartir d'un panel et d'un cockpit vides ; les écritures d'une méthode ; le type tel qu'il est réglé. */
function formRemettre(): void
{
    PanelApi::remettre(); oublierCache();
    Db::exec('DELETE FROM con_controle');
    Db::exec('DELETE FROM ceo_app_setting WHERE k = ?', ['visitesTypes']);
    // La tâche que le magasin fait déjà (« du magasin ») : dans GET /tasks, jamais dans con_controle.
    PanelApi::$reponses['/tasks'] = [['id' => 4813, 'name' => 'Sol zone production propre', 'subcategory_id' => 12, 'priority' => 2,
        'frequency' => 'DAILY', 'day_of_week' => null, 'execution_time' => '10:00:00', 'is_mandatory' => 1, 'requires_photo' => 1, 'product_id' => null, 'is_active' => 1]];
}
/** Des tâches que le magasin fait, actives (ou non) dans GET /tasks. */
function tachesMagasin(array $ids, int $actif = 1): void
{
    foreach ($ids as $id) { PanelApi::$reponses['/tasks'][] = ['id' => $id, 'name' => 'Tâche ' . $id, 'subcategory_id' => 12, 'priority' => 3, 'is_active' => $actif]; }
}
function ecrits(?string $methode = null): array
{
    return array_values(array_filter(PanelApi::$ecrits, static fn (array $e): bool => $methode === null || $e[0] === $methode));
}
function ecritsEn(): array { return array_map(static fn (array $e): string => $e[0] . ' ' . $e[1], PanelApi::$ecrits); }
$cl = '/operational-framework/checklists';
$st = '/operational-framework/structure';
$controles = [
    ['tache' => null, 'module' => 'hygiene', 'nouvelle' => ['nom' => 'Lave-mains approvisionné', 'nomNl' => 'Handwasbak bevoorraad', 'photo' => 'facultative', 'reponse' => 'ouinon']],
    ['tache' => 4813, 'module' => 'hygiene', 'nouvelle' => null],
    ['tache' => null, 'module' => 'produit', 'nouvelle' => ['nom' => 'Étiquettes allergènes', 'nomNl' => 'Allergenenlabels', 'photo' => 'obligatoire', 'reponse' => 'etat']],
];

formRemettre();
$r = vtEcrireFormulaire('hygiene', $controles);
// 100 section, 101 catégorie, 102 et 103 sous-catégories, 104 et 105 tâches, 106 checklist, 107 à 109 lignes de la checklist.
verifie('formulaire : premier enregistrement, les écritures dans l\'ordre', ecritsEn() === [
    'POST ' . $st . '/sections', 'POST ' . $st . '/sections/100/categories', 'POST ' . $st . '/categories/101/subcategories',
    'POST ' . $st . '/categories/101/subcategories', 'POST /tasks', 'POST /tasks', 'PATCH /tasks/104/name-aliases', 'PATCH /tasks/105/name-aliases',
    'POST ' . $cl, 'POST ' . $cl . '/106/tasks', 'POST ' . $cl . '/106/tasks', 'POST ' . $cl . '/106/tasks', 'POST ' . $cl . '/106/tasks/reorder'],
    json_encode(ecritsEn(), JSON_UNESCAPED_UNICODE));
$posts = ecrits('POST');
verifie('formulaire : la structure « Visites › Visites › <module> »', $posts[0][2] === ['name' => 'Visites', 'description' => VT_SECTION_DESCRIPTION]
    && $posts[1][2] === ['section_id' => 100, 'name' => 'Visites', 'description' => VT_SECTION_DESCRIPTION]
    && $posts[2][2] === ['category_id' => 101, 'name' => 'Hygiène', 'description' => VT_SECTION_DESCRIPTION]
    && $posts[3][2] === ['category_id' => 101, 'name' => 'Produit', 'description' => VT_SECTION_DESCRIPTION], json_encode(array_column(array_slice($posts, 0, 4), 2), JSON_UNESCAPED_UNICODE));
verifie('formulaire : le néerlandais par name-aliases', ecrits('PATCH')[0][2] === ['lang_code' => 'nl', 'alias' => 'Handwasbak bevoorraad']
    && ecrits('PATCH')[1][2] === ['lang_code' => 'nl', 'alias' => 'Allergenenlabels'], json_encode(ecrits('PATCH'), JSON_UNESCAPED_UNICODE));
verifie('formulaire : la checklist « Visite · <type> », sans poste ni heure', $posts[6][2] === ['name' => 'Visite · Hygiène et qualité'], json_encode($posts[6][2], JSON_UNESCAPED_UNICODE));
verifie('formulaire : les lignes, puis l\'ordre entier', array_column(array_column(array_slice($posts, 7, 3), 2), 'task_id') === [104, 4813, 105]
    && $posts[10][2] === ['task_ids' => [104, 4813, 105]], json_encode(array_slice($posts, 7), JSON_UNESCAPED_UNICODE));
$iReorder = array_search(['POST', $cl . '/106/tasks/reorder', ['task_ids' => [104, 4813, 105]]], PanelApi::$lus, true);
$relus = array_keys(array_filter(PanelApi::$lus, static fn (array $e): bool => $e[0] === 'GET' && $e[1] === '/operational-framework/checklists/106/tasks'));
verifie('formulaire : relu après l\'ordre', $iReorder !== false && $relus !== [] && max($relus) > $iReorder);
$h = vcType('hygiene');
verifie('formulaire : le type porte tfbChecklistId et formulaire (3 lignes, noms lus)', $r['ok'] === true && $r['checklist'] === 106 && $r['relu'] === [104, 4813, 105]
    && $h['tfbChecklistId'] === 106 && $h['formulaire'] === [['tache' => 104, 'module' => 'hygiene', 'nom' => 'Lave-mains approvisionné'],
        ['tache' => 4813, 'module' => 'hygiene', 'nom' => 'Sol zone production propre'], ['tache' => 105, 'module' => 'produit', 'nom' => 'Étiquettes allergènes']],
    json_encode([$r['erreur'], $h['formulaire'], $h['tfbChecklistId']], JSON_UNESCAPED_UNICODE));
$lignes = Db::rows('SELECT * FROM con_controle ORDER BY tfb_task_id');
verifie('formulaire : con_controle a 2 lignes visite_seule=1', count($lignes) === 2 && array_column($lignes, 'tfb_task_id') == [104, 105]
    && array_column($lignes, 'visite_seule') == [1, 1] && array_column($lignes, 'ref') === ['t104', 't105'] && $lignes[0]['photo'] === 'facultative'
    && $lignes[0]['reponse'] === 'ouinon' && $lignes[1]['photo'] === 'obligatoire' && $lignes[0]['nom_nl'] === 'Handwasbak bevoorraad' && $lignes[0]['module'] === 'hygiene',
    json_encode($lignes, JSON_UNESCAPED_UNICODE));
verifie('formulaire : la checklist du type résolue, sans « introuvable »', array_column($h['checklist'], 'id') === ['hygiene', 'produit'] && $h['points'] === 3
    && !in_array(true, array_merge(...array_map(static fn ($m) => array_column($m['points'], 'introuvable'), $h['checklist'])), true), json_encode($h['checklist'], JSON_UNESCAPED_UNICODE));

verifie('formulaire : une tâche du magasin n\'est jamais modifiée', !array_filter(PanelApi::$ecrits, static fn (array $e): bool
    => in_array($e[0], ['PATCH', 'PUT', 'DELETE'], true) && preg_match('#^/tasks/4813(/|$)#', $e[1]) === 1) && !in_array('PATCH /tasks/4813/active', ecritsEn(), true));
$n = count(PanelApi::$lus);
$p = vtPatchTache(4813, ['nom' => 'X']);
verifie('formulaire : vtPatchTache refuse une tâche du magasin, sans rien envoyer', $p['ok'] === false && $p['operations'] === [] && is_string($p['erreur'])
    && count(PanelApi::$lus) === $n, json_encode($p, JSON_UNESCAPED_UNICODE));

$tachesPost = array_values(array_filter(ecrits('POST'), static fn (array $e): bool => $e[1] === '/tasks'));
$c0 = $tachesPost[0][2]; $c1 = $tachesPost[1][2];
verifie('formulaire : tâche sans fréquence ni niveau', array_key_exists('frequency', $c0) && $c0['frequency'] === null && $c0['priority'] === 3
    && $c0['is_mandatory'] === 0 && $c0['is_active'] === 1 && $c0['requires_photo'] === 0 && $c1['requires_photo'] === 1 && $c0['subcategory_id'] === 102
    && $c1['subcategory_id'] === 103 && ($c0['day_of_week'] ?? null) === null && ($c0['execution_time'] ?? null) === null && $c0['name'] === 'Lave-mains approvisionné'
    && ($c0['description'] ?? null) === 'Lave-mains approvisionné'
    && !array_filter(PanelApi::$lus, static fn (array $e): bool => str_contains($e[1], 'position-levels') || str_contains($e[1], '/levels/')), json_encode([$c0, $c1], JSON_UNESCAPED_UNICODE));

echo "relance\n";
formRemettre();
verifie('formulaire : la doublure crée comme le contrat (201 {status, message, inserted_id}), et c’est lu',
    PanelApi::requete('POST', '/x', [])['data'] === ['status' => 'success', 'message' => 'Created', 'inserted_id' => 100]
    && vtIdRendu(['status' => 'success', 'message' => 'Created', 'inserted_id' => 7]) === 7 && vtIdRendu(['data' => ['inserted_id' => 8]]) === 8);
formRemettre();
PanelApi::$refuse['POST /operational-framework/checklists/\d+/tasks'] = 500;
$r = vtEcrireFormulaire('hygiene', $controles);
$h = vcType('hygiene');
verifie('formulaire : refus de TF Buddy → 424, formulaire inchangé, checklist gardée', $r['ok'] === false && $r['statut'] === 424 && $h['formulaire'] === []
    && $h['tfbChecklistId'] === 106 && is_string($r['erreur']) && str_contains($r['erreur'], '500') && end($r['operations'])['ok'] === false,
    json_encode([$r['statut'], $r['erreur'], $h['formulaire']], JSON_UNESCAPED_UNICODE));
verifie('formulaire : les tâches créées sont inscrites malgré le refus', count(Db::rows('SELECT * FROM con_controle WHERE visite_seule = 1')) === 2);
PanelApi::$refuse = [];
$r = vtEcrireFormulaire('hygiene', $controles);
$compte = static fn (string $chemin): int => count(array_filter(ecrits('POST'), static fn (array $e): bool => $e[1] === $chemin));
verifie('formulaire : relance après refus, aucune tâche en double', $r['ok'] === true && $compte('/tasks') === 2 && $compte($cl) === 1
    && $compte($st . '/sections') === 1 && count(vcType('hygiene')['formulaire']) === 3 && count(Db::rows('SELECT * FROM con_controle')) === 2
    && count(array_filter(ecritsEn(), static fn (string $e): bool => str_ends_with($e, '/name-aliases'))) === 2, json_encode([$r['erreur'], ecritsEn()], JSON_UNESCAPED_UNICODE));
// Une tâche nouvelle d'un module déjà là : la structure se retrouve par son nom, rien n'y est recréé.
$avant = count(PanelApi::$ecrits);
$r = vtEcrireFormulaire('hygiene', array_merge($controles, [['tache' => null, 'module' => 'hygiene', 'nouvelle' => ['nom' => 'Poubelles fermées']]]));
$apres = array_slice(ecritsEn(), $avant);
verifie('formulaire : la structure retrouvée, une seule tâche créée', $r['ok'] === true && !array_filter($apres, static fn (string $e): bool => str_contains($e, '/structure/'))
    && count(array_filter($apres, static fn (string $e): bool => $e === 'POST /tasks')) === 1
    && count(vcType('hygiene')['formulaire']) === 4, json_encode($apres, JSON_UNESCAPED_UNICODE));

echo "retrait et ordre\n";
formRemettre();
tachesMagasin([201, 202, 203]);
PanelApi::$etat[$cl] = [300 => ['id' => 300, 'name' => 'Visite · Hygiène et qualité', 'workstation_id' => null, 'workstation_name' => null, 'execution_time' => null, 'tasks' => []]];
PanelApi::$etat[$cl . '/300/tasks'] = [1 => ['id' => 1, 'task_id' => 201], 2 => ['id' => 2, 'task_id' => 202], 3 => ['id' => 3, 'task_id' => 203]];
viSettingSet('visitesTypes', [['code' => 'hygiene', 'nom' => 'Hygiène et qualité', 'tfbChecklistId' => 300, 'formulaire' => [
    ['tache' => 201, 'module' => 'hygiene', 'nom' => 'A'], ['tache' => 202, 'module' => 'hygiene', 'nom' => 'B'], ['tache' => 203, 'module' => 'hygiene', 'nom' => 'C']]]]);
$r = vtEcrireFormulaire('hygiene', [['tache' => 203, 'module' => 'hygiene', 'nouvelle' => null], ['tache' => 201, 'module' => 'hygiene', 'nouvelle' => null]]);
verifie('formulaire : retrait et ordre', ecritsEn() === ['DELETE ' . $cl . '/300/tasks/202', 'POST ' . $cl . '/300/tasks/reorder']
    && ecrits('POST')[0][2] === ['task_ids' => [203, 201]] && $r['ok'] === true && array_column(vcType('hygiene')['formulaire'], 'tache') === [203, 201]
    && array_column(vcType('hygiene')['formulaire'], 'nom') === ['Tâche 203', 'Tâche 201'], json_encode([ecritsEn(), $r['erreur']], JSON_UNESCAPED_UNICODE));
$n = count(PanelApi::$ecrits);
$r = vtEcrireFormulaire('hygiene', [['tache' => 203, 'module' => 'hygiene', 'nouvelle' => null], ['tache' => 201, 'module' => 'hygiene', 'nouvelle' => null]]);
viSettingSet('visitesTypes', [['code' => 'hygiene', 'nom' => 'Hygiène renommée', 'tfbChecklistId' => 300, 'formulaire' => vcType('hygiene')['formulaire']]]);
$m = count(PanelApi::$ecrits);
$r = vtEcrireFormulaire('hygiene', [['tache' => 203, 'module' => 'hygiene', 'nouvelle' => null], ['tache' => 201, 'module' => 'hygiene', 'nouvelle' => null]]);
$patch = array_values(array_filter(array_slice(PanelApi::$ecrits, $m), static fn (array $e): bool => $e[0] === 'PATCH'));
verifie('formulaire : la checklist renommée avec son corps complet relu, seulement quand le nom change', count(array_slice(PanelApi::$ecrits, $n, $m - $n)) === 1
    && count($patch) === 1 && $patch[0][1] === $cl . '/300' && $patch[0][2] === ['name' => 'Visite · Hygiène renommée', 'workstation_id' => null, 'execution_time' => null]
    && $r['ok'] === true, json_encode(array_slice(PanelApi::$ecrits, $n), JSON_UNESCAPED_UNICODE));

echo "ordre relu différent\n";
formRemettre();
tachesMagasin([201, 202]);
PanelApi::$etat[$cl] = [300 => ['id' => 300, 'name' => 'Visite · Hygiène et qualité']];
PanelApi::$etat[$cl . '/300/tasks'] = [1 => ['id' => 1, 'task_id' => 201], 2 => ['id' => 2, 'task_id' => 202]];
$formAvant = [['tache' => 201, 'module' => 'hygiene', 'nom' => 'A'], ['tache' => 202, 'module' => 'hygiene', 'nom' => 'B']];
viSettingSet('visitesTypes', [['code' => 'hygiene', 'nom' => 'Hygiène et qualité', 'tfbChecklistId' => 300, 'formulaire' => $formAvant]]);
$brutAvant = Db::row('SELECT value FROM ceo_app_setting WHERE k = ?', ['visitesTypes'])['value'];
PanelApi::$ordreIgnore = true;
$r = vtEcrireFormulaire('hygiene', [['tache' => 202, 'module' => 'hygiene', 'nouvelle' => null], ['tache' => 201, 'module' => 'hygiene', 'nouvelle' => null]]);
verifie('formulaire : ordre relu différent → ok false, type inchangé', $r['ok'] === false && $r['relu'] === [201, 202] && is_string($r['erreur'])
    && Db::row('SELECT value FROM ceo_app_setting WHERE k = ?', ['visitesTypes'])['value'] === $brutAvant, json_encode([$r['erreur'], $r['relu']], JSON_UNESCAPED_UNICODE));
$iOrdre = max(array_keys(array_filter(PanelApi::$lus, static fn (array $e): bool => $e[0] === 'POST' && str_ends_with($e[1], '/reorder'))));
verifie('formulaire : ordre relu différent → le cache des tâches relu une fois, toujours 424', $r['statut'] === 424
    && count(array_filter(array_slice(PanelApi::$lus, $iOrdre + 1), static fn (array $e): bool => $e[0] === 'GET' && $e[1] === '/tasks')) === 1,
    json_encode(array_slice(PanelApi::$lus, $iOrdre + 1), JSON_UNESCAPED_UNICODE));

echo "vtPatchTache\n";
formRemettre();
controle(900, ['ref' => 'vitrine16', 'visite_seule' => 1, 'nom' => 'Ancien']);
// GET /tasks (contrat) : la description sous base_description, reference_image un objet.
$lue = ['id' => 900, 'subcategory_id' => 102, 'name' => 'Ancien', 'base_description' => 'La vitrine', 'priority' => 2, 'frequency' => null, 'day_of_week' => null,
    'execution_time' => null, 'is_mandatory' => 0, 'requires_photo' => 1, 'product_id' => 55, 'is_active' => 1, 'reference_image' => ['attachment_id' => 3, 'url' => 'https://x.invalide/v.jpg']];
PanelApi::$etat['/tasks'] = [900 => $lue];
$p = vtPatchTache(900, ['nom' => 'X']);
$corps = ecrits('PATCH')[0][2] ?? [];
$champs = ['subcategory_id', 'name', 'description', 'priority', 'frequency', 'day_of_week', 'execution_time', 'is_mandatory', 'requires_photo', 'product_id', 'is_active'];
$attendu = array_intersect_key($lue, array_flip($champs)); $attendu['name'] = 'X'; $attendu['description'] = 'La vitrine';
ksort($corps); ksort($attendu);
verifie('formulaire : PATCH d\'une tâche de visite renvoie tous ses champs relus', ecritsEn() === ['PATCH /tasks/900'] && $corps === $attendu
    && $p['ok'] === true && count($p['operations']) === 1 && vtControle(900)['nom'] === 'X', json_encode([$corps, $p], JSON_UNESCAPED_UNICODE));
$lus = array_map(static fn (array $e): string => $e[0] . ' ' . $e[1], PanelApi::$lus);
$iPatch = array_search('PATCH /tasks/900', $lus, true);
verifie('vtPatchTache : relu avant et après', $iPatch !== false && in_array('GET /tasks', array_slice($lus, 0, $iPatch), true)
    && in_array('GET /tasks', array_slice($lus, $iPatch + 1), true), json_encode($lus));

echo "références\n";
formRemettre();
$deux = [['tache' => null, 'module' => 'hygiene', 'nouvelle' => ['nom' => 'Frigo ≤ 4 °C', 'ref' => 'frigo', 'reponse' => 'nombre', 'unite' => '°C', 'min' => 0, 'max' => 4]],
    ['tache' => null, 'module' => 'hygiene', 'nouvelle' => ['nom' => 'Frigo ≤ 4 °C (bis)', 'ref' => 'frigo']]];
$r = vtEcrireFormulaire('hygiene', $deux);
$lignes = Db::rows('SELECT * FROM con_controle');
verifie('formulaire : deux contrôles nouveaux de même référence, une seule tâche', $r['ok'] === true && count(array_filter(ecrits('POST'), static fn (array $e): bool => $e[1] === '/tasks')) === 1
    && count($lignes) === 1 && $lignes[0]['ref'] === 'frigo' && $lignes[0]['reponse'] === 'nombre' && $lignes[0]['unite'] === '°C'
    && array_column(vcType('hygiene')['formulaire'], 'tache') === [(int) $lignes[0]['tfb_task_id']], json_encode([$r['erreur'], $lignes], JSON_UNESCAPED_UNICODE));
formRemettre();
tachesMagasin([4812]);
controle(4812, ['ref' => 'frigo', 'module' => 'hygiene', 'reponse' => 'nombre']);
$r = vtEcrireFormulaire('hygiene', [$deux[0]]);
verifie('formulaire : une référence déjà inscrite reprend sa tâche', $r['ok'] === true && !in_array('POST /tasks', ecritsEn(), true)
    && array_column(vcType('hygiene')['formulaire'], 'tache') === [4812] && $r['relu'] === [4812], json_encode([$r['erreur'], ecritsEn()], JSON_UNESCAPED_UNICODE));

echo "tâches en pause ou inconnues\n";
formRemettre();
tachesMagasin([4820], 0);
$r = vtEcrireFormulaire('hygiene', [['tache' => 4813, 'module' => 'hygiene', 'nouvelle' => null], ['tache' => 4820, 'module' => 'hygiene', 'nouvelle' => null]]);
verifie('formulaire : une tâche en pause dans TF Buddy → 422 qui la nomme, rien d’écrit', $r['ok'] === false && $r['statut'] === 422
    && str_contains((string) $r['erreur'], '4820') && str_contains((string) $r['erreur'], 'Tâche 4820') && str_contains((string) $r['erreur'], 'pause')
    && PanelApi::$ecrits === [] && vcType('hygiene')['tfbChecklistId'] === null, json_encode($r, JSON_UNESCAPED_UNICODE));
$r = vtEcrireFormulaire('hygiene', [['tache' => 999999, 'module' => 'hygiene', 'nouvelle' => null]]);
verifie('formulaire : une tâche inconnue → 422 qui la nomme, rien d’écrit', $r['ok'] === false && $r['statut'] === 422
    && str_contains((string) $r['erreur'], '999999') && str_contains((string) $r['erreur'], 'absente') && PanelApi::$ecrits === [], json_encode($r, JSON_UNESCAPED_UNICODE));
formRemettre();
vtTaches(true);   // le cache du jour ne connaît que 4813
tachesMagasin([4821]);
PanelApi::$lus = [];
$r = vtEcrireFormulaire('hygiene', [['tache' => 4821, 'module' => 'hygiene', 'nouvelle' => null]]);
$lectures = count(array_filter(PanelApi::$lus, static fn (array $e): bool => $e[0] === 'GET' && $e[1] === '/tasks'));
verifie('formulaire : une tâche absente du cache le fait relire une fois', $r['ok'] === true && array_column(vcType('hygiene')['formulaire'], 'tache') === [4821]
    && $lectures === 2, json_encode([$r['erreur'], $lectures], JSON_UNESCAPED_UNICODE));
formRemettre();
controle(4830, ['ref' => 'pause', 'visite_seule' => 1, 'nom' => 'Contrôle en pause']);
tachesMagasin([4830], 0);
$r = vtEcrireFormulaire('hygiene', [['tache' => null, 'module' => 'hygiene', 'nouvelle' => ['nom' => 'Autre nom', 'ref' => 'pause']]]);
verifie('formulaire : une tâche reprise par sa référence et en pause → 422, rien d’écrit', $r['ok'] === false && $r['statut'] === 422
    && str_contains((string) $r['erreur'], '4830') && PanelApi::$ecrits === [], json_encode($r, JSON_UNESCAPED_UNICODE));

echo "la route\n";
formRemettre();
$GLOBALS['corps'] = ['controles' => $controles];
$x = @wr_visites_type_formulaire_put('inconnu');
verifie('route : 404 pour un code inconnu, rien d\'écrit', ($x['statut'] ?? 0) === 404 && isset($x['error']) && PanelApi::$lus === [], json_encode($x, JSON_UNESCAPED_UNICODE));
$x = @wr_visites_type_formulaire_put('suivi');
verifie('route : 422 pour un type dynamique', ($x['statut'] ?? 0) === 422 && PanelApi::$lus === [], json_encode($x, JSON_UNESCAPED_UNICODE));
$GLOBALS['corps'] = ['controles' => [['tache' => null, 'module' => 'hygiene', 'nouvelle' => ['nom' => '']]]];
$x = @wr_visites_type_formulaire_put('hygiene');
verifie('route : 422 pour un contrôle sans nom', ($x['statut'] ?? 0) === 422 && PanelApi::$lus === [], json_encode($x, JSON_UNESCAPED_UNICODE));
PanelApi::$refuse['POST /tasks'] = 500;
$GLOBALS['corps'] = ['controles' => $controles];
$x = @wr_visites_type_formulaire_put('hygiene');
verifie('route : 424 avec les opérations quand TF Buddy refuse', ($x['statut'] ?? 0) === 424 && is_array($x['operations'] ?? null) && $x['operations'] !== []
    && Db::rows('SELECT * FROM con_controle') === [], json_encode($x, JSON_UNESCAPED_UNICODE));
PanelApi::$refuse = [];
$x = @wr_visites_type_formulaire_put('hygiene');
verifie('route : le type relu dans la réponse', ($x['ok'] ?? false) === true && count($x['type']['formulaire'] ?? []) === 3, json_encode(array_keys($x)));

echo "Les routes des contrôles (Task 4)\n";
/** Le cache des tâches lu de /tasks tel que le banc le règle, sans compter cette lecture. */
function cacheRelu(): void { vtTaches(true); PanelApi::$lus = []; PanelApi::$ecrits = []; }
function ligneBrute(int $id): ?array { return Db::row('SELECT * FROM con_controle WHERE tfb_task_id = ?', [$id]); }
$vue900 = ['id' => 900, 'subcategory_id' => 102, 'name' => 'Vitrine pleine à 16 h', 'base_description' => 'La vitrine', 'priority' => 3, 'frequency' => null,
    'day_of_week' => null, 'execution_time' => null, 'is_mandatory' => 0, 'requires_photo' => 0, 'product_id' => null, 'is_active' => 1];

formRemettre();
controle(900, ['ref' => 'vitrine16', 'module' => 'produit', 'visite_seule' => 1, 'reponse' => 'ouinon', 'nom' => 'Vitrine pleine à 16 h', 'nom_nl' => 'Vitrine vol om 16 u']);
viSettingSet('visitesTypes', [['code' => 'hygiene', 'nom' => 'Hygiène', 'formulaire' => [['tache' => 4813, 'module' => 'hygiene', 'nom' => 'Sol'], ['tache' => 900, 'module' => 'produit', 'nom' => 'Vitrine']]],
    ['code' => 'reguliere', 'nom' => 'Régulière', 'formulaire' => [['tache' => 900, 'module' => 'produit', 'nom' => 'Vitrine']]]]);
cacheRelu();
$x = ep_visites_controles();
$par = array_column($x['controles'] ?? [], null, 'tache');
$t4813 = $par[4813] ?? []; $t900 = $par[900] ?? [];
$types900 = $t900['types'] ?? []; sort($types900);
verifie('controles : liste avec types et introuvable', count($par) === 2 && is_string($x['lu'] ?? null)
    && ($t4813['magasin'] ?? null) === true && $t4813['photoRequise'] === true && $t4813['photo'] === 'obligatoire' && $t4813['reponse'] === 'aucune'
    && $t4813['types'] === ['Hygiène'] && $t4813['introuvable'] === false && $t4813['ref'] === 't4813' && $t4813['nom'] === 'Sol zone production propre'
    && $t4813['module'] === 'hygiene' && $t4813['score'] === false
    && ($t900['magasin'] ?? null) === false && $t900['introuvable'] === true && $types900 === ['Hygiène', 'Régulière'] && $t900['ref'] === 'vitrine16'
    && $t900['nom'] === 'Vitrine pleine à 16 h' && $t900['nomNl'] === 'Vitrine vol om 16 u' && $t900['reponse'] === 'ouinon' && $t900['module'] === 'produit'
    && PanelApi::$ecrits === [], json_encode($x, JSON_UNESCAPED_UNICODE));

$GLOBALS['corps'] = ['photo' => 'facultative', 'reponse' => 'etat'];
$x = @wr_visites_controle_put(4813);
verifie('controles : photo sous la tâche refusée', ($x['statut'] ?? 0) === 422 && ($x['error'] ?? '') === 'La tâche TF Buddy demande la photo'
    && ligneBrute(4813) === null && PanelApi::$ecrits === [], json_encode($x, JSON_UNESCAPED_UNICODE));
$GLOBALS['corps'] = ['photo' => 'obligatoire', 'reponse' => 'etat', 'nom' => 'Sol propre partout'];
$x = @wr_visites_controle_put(4813);
verifie('controles : tâche du magasin, nom refusé', ($x['statut'] ?? 0) === 422 && ($x['error'] ?? '') === 'Tâche du magasin : nom et photo se changent dans TF Buddy.'
    && ligneBrute(4813) === null && PanelApi::$ecrits === [], json_encode($x, JSON_UNESCAPED_UNICODE));
$GLOBALS['corps'] = ['photo' => 'obligatoire', 'reponse' => 'etat', 'nomNl' => 'Vloer'];
$x = @wr_visites_controle_put(4813);
verifie('controles : tâche du magasin, néerlandais refusé', ($x['statut'] ?? 0) === 422 && ligneBrute(4813) === null && PanelApi::$ecrits === [], json_encode($x, JSON_UNESCAPED_UNICODE));
// Le même nom renvoyé tel quel (champ grisé de l'écran) n'est pas un changement.
PanelApi::$reponses['/tasks'][0]['subcategory'] = ['name' => 'Hygiène'];
viSettingSet('visitesTypes', [['code' => 'reguliere', 'nom' => 'Régulière', 'formulaire' => [['tache' => 900, 'module' => 'produit', 'nom' => 'Vitrine']]]]);
cacheRelu();
$GLOBALS['corps'] = ['photo' => 'obligatoire', 'reponse' => 'nombre', 'min' => 4, 'max' => 0, 'unite' => '°C', 'poids' => 2, 'choix' => [['fr' => 'X']], 'nom' => 'Sol zone production propre'];
$x = @wr_visites_controle_put(4813);
$l = ligneBrute(4813);
verifie('controles : tâche du magasin sans ligne, le PUT la crée (module de la sous-catégorie)', ($x['ok'] ?? false) === true && $l !== null && $l['ref'] === 't4813'
    && $l['module'] === 'hygiene' && (int) $l['visite_seule'] === 0 && $l['photo'] === 'obligatoire' && $l['reponse'] === 'nombre' && (float) $l['min'] === 0.0
    && (float) $l['max'] === 4.0 && $l['unite'] === '°C' && (int) $l['poids'] === 2 && (int) $l['score'] === 1 && $l['choix'] === null && PanelApi::$ecrits === []
    && ($x['controle']['magasin'] ?? null) === true && $x['controle']['reponse'] === 'nombre', json_encode([$x, $l], JSON_UNESCAPED_UNICODE));
tachesMagasin([4840]);
cacheRelu();
$GLOBALS['corps'] = ['photo' => 'facultative', 'reponse' => 'ouinon', 'module' => 'msp'];
$x = @wr_visites_controle_put(4840);
verifie('controles : tâche du magasin sans photo requise, photo facultative et module demandé', ($x['ok'] ?? false) === true && ligneBrute(4840)['module'] === 'msp'
    && ligneBrute(4840)['photo'] === 'facultative' && PanelApi::$ecrits === [], json_encode($x, JSON_UNESCAPED_UNICODE));
$GLOBALS['corps'] = ['photo' => 'obligatoire', 'reponse' => 'ouinon'];
$x = @wr_visites_controle_put(4840);
verifie('controles : tâche du magasin, photo obligatoire refusée', ($x['statut'] ?? 0) === 422 && ($x['error'] ?? '') === 'Tâche du magasin : nom et photo se changent dans TF Buddy.'
    && ligneBrute(4840)['photo'] === 'facultative' && PanelApi::$ecrits === [], json_encode($x, JSON_UNESCAPED_UNICODE));
$x = @wr_visites_controle_put(777777);
verifie('controles : tâche inconnue → 404', ($x['statut'] ?? 0) === 404 && ligneBrute(777777) === null, json_encode($x, JSON_UNESCAPED_UNICODE));
$GLOBALS['corps'] = ['photo' => 'obligatoire', 'reponse' => 'pas-un-type'];
$x = @wr_visites_controle_put(4840);
verifie('controles : réponse illisible → 422', ($x['statut'] ?? 0) === 422 && ligneBrute(4840)['reponse'] === 'ouinon', json_encode($x, JSON_UNESCAPED_UNICODE));

formRemettre();
PanelApi::$etat['/tasks'] = [900 => $vue900];
controle(900, ['ref' => 'vitrine16', 'module' => 'produit', 'visite_seule' => 1, 'reponse' => 'etat', 'score' => 1, 'poids' => 3, 'nom' => 'Vitrine pleine à 16 h']);
cacheRelu();
$GLOBALS['corps'] = ['photo' => 'aucune', 'reponse' => 'aucune', 'score' => true, 'poids' => 3];
$x = @wr_visites_controle_put(900);
$l = ligneBrute(900);
verifie('controles : sans réponse efface score et poids', ($x['ok'] ?? false) === true && $l['reponse'] === 'aucune' && (int) $l['score'] === 0 && (int) $l['poids'] === 1
    && ($x['controle']['score'] ?? null) === false && PanelApi::$ecrits === [], json_encode([$x, $l], JSON_UNESCAPED_UNICODE));

$avant = ligneBrute(900);
PanelApi::$refuse['PATCH /tasks/900'] = 500;
$GLOBALS['corps'] = ['photo' => 'obligatoire', 'reponse' => 'ouinon', 'poids' => 2, 'nom' => 'Vitrine pleine à 16 h 30'];
$x = @wr_visites_controle_put(900);
verifie('controles : refus TF Buddy, rien d\'écrit en base', ($x['statut'] ?? 0) === 424 && is_array($x['operations'] ?? null) && $x['operations'] !== []
    && ligneBrute(900) === $avant, json_encode($x, JSON_UNESCAPED_UNICODE));
PanelApi::$refuse = ['PATCH /tasks/900/name-aliases' => 500];
$GLOBALS['corps'] = ['photo' => 'aucune', 'reponse' => 'ouinon', 'nomNl' => 'Vitrine vol om 16.30 u'];
$x = @wr_visites_controle_put(900);
verifie('controles : refus du néerlandais, rien d\'écrit en base', ($x['statut'] ?? 0) === 424 && ligneBrute(900) === $avant, json_encode($x, JSON_UNESCAPED_UNICODE));
PanelApi::$refuse = []; PanelApi::$ecrits = [];
$GLOBALS['corps'] = ['photo' => 'obligatoire', 'reponse' => 'choix', 'choix' => [['fr' => 'Pleine'], ['fr' => 'Pleine'], ['fr' => '']], 'poids' => 2,
    'nom' => 'Vitrine pleine à 16 h 30', 'nomNl' => 'Vitrine vol om 16.30 u'];
$x = @wr_visites_controle_put(900);
$l = ligneBrute(900);
$patch = array_values(array_filter(ecrits('PATCH'), static fn (array $e): bool => $e[1] === '/tasks/900'))[0][2] ?? [];
verifie('controles : tâche de visite, nom, néerlandais et photo écrits dans TF Buddy puis en base', ($x['ok'] ?? false) === true
    && ecritsEn() === ['PATCH /tasks/900/name-aliases', 'PATCH /tasks/900'] && ($patch['name'] ?? '') === 'Vitrine pleine à 16 h 30' && ($patch['requires_photo'] ?? null) === 1
    && ecrits('PATCH')[0][2] === ['lang_code' => 'nl', 'alias' => 'Vitrine vol om 16.30 u']
    && $l['nom'] === 'Vitrine pleine à 16 h 30' && $l['nom_nl'] === 'Vitrine vol om 16.30 u' && $l['photo'] === 'obligatoire' && $l['reponse'] === 'choix'
    && count(json_decode((string) $l['choix'], true)) === 2 && (int) $l['poids'] === 2 && $l['ref'] === 'vitrine16'
    && ($x['controle']['nom'] ?? '') === 'Vitrine pleine à 16 h 30' && $x['controle']['photoRequise'] === true, json_encode([$x, $l, ecritsEn()], JSON_UNESCAPED_UNICODE));
PanelApi::$ecrits = [];
$GLOBALS['corps'] = ['photo' => 'facultative', 'reponse' => 'choix', 'choix' => [['fr' => 'Pleine'], ['fr' => 'Vide']], 'poids' => 2];
$x = @wr_visites_controle_put(900);
$patch = ecrits('PATCH')[0][2] ?? [];
verifie('controles : tâche de visite, photo obligatoire → facultative retire la photo requise', ($x['ok'] ?? false) === true && ecritsEn() === ['PATCH /tasks/900']
    && ($patch['requires_photo'] ?? null) === 0 && ligneBrute(900)['photo'] === 'facultative', json_encode([$x, ecritsEn()], JSON_UNESCAPED_UNICODE));

echo "contrôle absent du cache (revue Task 4, Important 1)\n";
formRemettre();
cacheRelu();
// La tâche de visite existe dans TF Buddy (photo requise) mais le cache a été lu avant sa création.
PanelApi::$etat['/tasks'] = [900 => ['requires_photo' => 1] + $vue900];
controle(900, ['ref' => 'vitrine16', 'module' => 'produit', 'visite_seule' => 1, 'photo' => 'obligatoire', 'reponse' => 'etat', 'nom' => 'Vitrine pleine à 16 h']);
$GLOBALS['corps'] = ['photo' => 'facultative', 'reponse' => 'etat'];
$x = @wr_visites_controle_put(900);
$patch = ecrits('PATCH')[0][2] ?? [];
verifie('controles : tâche de visite absente du cache, relue, la photo requise suit', ($x['ok'] ?? false) === true && ecritsEn() === ['PATCH /tasks/900']
    && ($patch['requires_photo'] ?? null) === 0 && ligneBrute(900)['photo'] === 'facultative' && ($x['controle']['introuvable'] ?? true) === false
    && ($x['controle']['photoRequise'] ?? true) === false, json_encode([$x, ecritsEn()], JSON_UNESCAPED_UNICODE));
// Le cache ne sait pas encore que la tâche demande la photo (en retard) : la ligne, elle, le gardait.
PanelApi::$etat['/tasks'][900]['requires_photo'] = 1;
controle(900, ['ref' => 'vitrine16', 'module' => 'produit', 'visite_seule' => 1, 'photo' => 'obligatoire', 'reponse' => 'etat', 'nom' => 'Vitrine pleine à 16 h']);
PanelApi::$ecrits = [];
$x = @wr_visites_controle_put(900);
verifie('controles : cache en retard, la photo décidée aussi d’après la ligne', ($x['ok'] ?? false) === true && ecritsEn() === ['PATCH /tasks/900']
    && (ecrits('PATCH')[0][2]['requires_photo'] ?? null) === 0, json_encode([$x, ecritsEn()], JSON_UNESCAPED_UNICODE));
// Absente de TF Buddy : un changement de photo ne s'écrit pas en base.
PanelApi::$etat['/tasks'] = [];
controle(900, ['ref' => 'vitrine16', 'module' => 'produit', 'visite_seule' => 1, 'photo' => 'obligatoire', 'reponse' => 'etat', 'nom' => 'Vitrine pleine à 16 h']);
cacheRelu();
$avant = ligneBrute(900);
$x = @wr_visites_controle_put(900);
verifie('controles : tâche de visite absente de TF Buddy, photo changée → 424, rien d’écrit', ($x['statut'] ?? 0) === 424 && ligneBrute(900) === $avant
    && in_array(['GET', '/tasks', null], PanelApi::$lus, true), json_encode($x, JSON_UNESCAPED_UNICODE));
$GLOBALS['corps'] = ['photo' => 'obligatoire', 'reponse' => 'ouinon'];
$x = @wr_visites_controle_put(900);
verifie('controles : tâche de visite absente de TF Buddy, réglage du cockpit seul → écrit', ($x['ok'] ?? false) === true && ligneBrute(900)['reponse'] === 'ouinon'
    && PanelApi::$ecrits === [], json_encode($x, JSON_UNESCAPED_UNICODE));
// POST : le néerlandais refusé après la création, le cache est relu (la tâche n'est pas « introuvable »).
formRemettre();
cacheRelu();
PanelApi::$refuse['PATCH /tasks/\d+/name-aliases'] = 500;
$GLOBALS['corps'] = ['nom' => 'Poubelles fermées', 'nomNl' => 'Vuilnisbakken dicht', 'module' => 'hygiene', 'photo' => 'obligatoire', 'reponse' => 'ouinon'];
$x = @wr_visites_controle_post();
$id = (int) ($x['tache'] ?? 0);
verifie('controles : POST, néerlandais refusé après la création → 424, cache relu', ($x['statut'] ?? 0) === 424 && $id === 103 && ligneBrute(103) !== null
    && !empty(vtTachesCache()[103]['photoRequise']) && vtControleRelu(103)['introuvable'] === false, json_encode([$x, vtTachesCache()], JSON_UNESCAPED_UNICODE));
// PUT : le néerlandais accepté puis le PATCH refusé, le cache est relu aussi.
PanelApi::$refuse = ['PATCH /tasks/103' => 500];
PanelApi::$lus = [];
$GLOBALS['corps'] = ['photo' => 'obligatoire', 'reponse' => 'ouinon', 'nom' => 'Poubelles bien fermées', 'nomNl' => 'Vuilnisbakken goed dicht'];
$x = @wr_visites_controle_put(103);
$lus = array_map(static fn (array $e): string => $e[0] . ' ' . $e[1], PanelApi::$lus);
$iNl = array_search('PATCH /tasks/103/name-aliases', $lus, true);
verifie('controles : PUT refusé après une écriture réussie → cache relu', ($x['statut'] ?? 0) === 424 && $iNl !== false
    && in_array('GET /tasks/name-aliases', array_slice($lus, $iNl + 1), true), json_encode([$x, $lus], JSON_UNESCAPED_UNICODE));
PanelApi::$refuse = [];

echo "module d'une tâche de visite, déplacé dans TF Buddy (17/12/2026)\n";
// La tâche de visite 900 est dans la sous-catégorie 77 ; le panel n'a pas encore la structure « Visites › Visites » :
// 100 section, 101 catégorie, 102 sous-catégorie « Hygiène ».
formRemettre();
PanelApi::$etat['/tasks'] = [900 => ['subcategory_id' => 77] + $vue900];
controle(900, ['ref' => 'vitrine16', 'module' => 'produit', 'visite_seule' => 1, 'nom' => 'Vitrine pleine à 16 h']);
cacheRelu();
$GLOBALS['corps'] = ['module' => 'hygiene'];
$x = @wr_visites_controle_put(900);
$patch = ecrits('PATCH')[0][2] ?? [];
verifie('controles : PUT, une tâche de visite changée de module passe dans sa sous-catégorie', ($x['ok'] ?? false) === true && ecritsEn() === [
    'POST ' . $st . '/sections', 'POST ' . $st . '/sections/100/categories', 'POST ' . $st . '/categories/101/subcategories', 'PATCH /tasks/900']
    && ($patch['subcategory_id'] ?? 0) === 102 && ($patch['name'] ?? '') === 'Vitrine pleine à 16 h' && ($patch['priority'] ?? 0) === 3
    && ligneBrute(900)['module'] === 'hygiene' && (PanelApi::$etat['/tasks'][900]['subcategory_id'] ?? 0) === 102, json_encode([$x, ecritsEn()], JSON_UNESCAPED_UNICODE));
PanelApi::$ecrits = [];
$GLOBALS['corps'] = ['module' => 'hygiene', 'reponse' => 'ouinon'];
$x = @wr_visites_controle_put(900);
verifie('controles : PUT, même module → rien chez TF Buddy', ($x['ok'] ?? false) === true && PanelApi::$ecrits === [] && ligneBrute(900)['reponse'] === 'ouinon',
    json_encode([$x, ecritsEn()], JSON_UNESCAPED_UNICODE));
// Un module nouveau tapé à l'écran : sa sous-catégorie prend le nom tapé, gardé une fois pris.
$GLOBALS['corps'] = ['module' => 'fetes', 'moduleNom' => 'Période de Fêtes'];
$x = @wr_visites_controle_put(900);
$posts = ecrits('POST');
verifie('controles : PUT, module nouveau → sous-catégorie à son nom, puis la tâche', ($x['ok'] ?? false) === true
    && ecritsEn() === ['POST ' . $st . '/categories/101/subcategories', 'PATCH /tasks/900'] && ($posts[0][2]['name'] ?? '') === 'Période de Fêtes'
    && (ecrits('PATCH')[0][2]['subcategory_id'] ?? 0) === 103 && ligneBrute(900)['module'] === 'fetes' && vtModuleNom('fetes') === 'Période de Fêtes',
    json_encode([$x, ecritsEn()], JSON_UNESCAPED_UNICODE));
// Porte fermée : un changement de module d'une tâche de visite est refusé en 409, rien d'écrit.
porteFermer();
PanelApi::$ecrits = [];
$avant = ligneBrute(900);
$GLOBALS['corps'] = ['module' => 'produit'];
$x = @wr_visites_controle_put(900);
verifie('controles : PUT, porte fermée → 409, la tâche ne bouge pas', ($x['statut'] ?? 0) === 409 && PanelApi::$ecrits === [] && ligneBrute(900) === $avant,
    json_encode($x, JSON_UNESCAPED_UNICODE));
porteOuvrir();
// TF Buddy refuse le déplacement : 424, le module du cockpit ne change pas.
PanelApi::$refuse = ['PATCH /tasks/900' => 500];
$x = @wr_visites_controle_put(900);
verifie('controles : PUT, déplacement refusé → 424, module du cockpit gardé', ($x['statut'] ?? 0) === 424 && ligneBrute(900)['module'] === 'fetes',
    json_encode($x, JSON_UNESCAPED_UNICODE));
PanelApi::$refuse = [];

// Le formulaire d'un type : la tâche de visite rangée sous un autre module y est déplacée ; la tâche du magasin jamais.
formRemettre();
PanelApi::$etat['/tasks'] = [900 => ['subcategory_id' => 77] + $vue900];
controle(900, ['ref' => 'vitrine16', 'module' => 'produit', 'visite_seule' => 1, 'nom' => 'Vitrine pleine à 16 h']);
controle(4813, ['module' => 'hygiene', 'visite_seule' => 0, 'nom' => 'Sol zone production propre']);
cacheRelu();
$r = vtEcrireFormulaire('hygiene', [['tache' => 900, 'module' => 'hygiene', 'nouvelle' => null], ['tache' => 4813, 'module' => 'produit', 'nouvelle' => null]]);
$patch = array_values(array_filter(ecrits('PATCH'), static fn (array $e): bool => $e[1] === '/tasks/900'))[0][2] ?? [];
verifie('formulaire : une tâche de visite changée de module est déplacée dans TF Buddy', $r['ok'] === true && ($patch['subcategory_id'] ?? 0) === 102
    && ligneBrute(900)['module'] === 'hygiene' && array_search('PATCH /tasks/900', ecritsEn(), true) < array_search('POST ' . $cl, ecritsEn(), true),
    json_encode([$r['erreur'], ecritsEn()], JSON_UNESCAPED_UNICODE));
verifie('formulaire : la tâche du magasin rangée ailleurs ne bouge pas chez TF Buddy', !array_filter(PanelApi::$ecrits, static fn (array $e): bool
    => in_array($e[0], ['PATCH', 'PUT', 'DELETE'], true) && preg_match('#^/tasks/4813(/|$)#', $e[1]) === 1) && ligneBrute(4813)['module'] === 'hygiene'
    && vcType('hygiene')['formulaire'][1]['module'] === 'produit' && !in_array('POST ' . $st . '/categories/101/subcategories', array_slice(ecritsEn(), 3), true),
    json_encode(ecritsEn(), JSON_UNESCAPED_UNICODE));
PanelApi::$ecrits = [];
$r = vtEcrireFormulaire('hygiene', [['tache' => 900, 'module' => 'hygiene', 'nouvelle' => null], ['tache' => 4813, 'module' => 'produit', 'nouvelle' => null]]);
verifie('formulaire : réenregistré sans changement de module, aucun PATCH de tâche', $r['ok'] === true
    && !array_filter(ecritsEn(), static fn (string $e): bool => str_starts_with($e, 'PATCH /tasks/')), json_encode(ecritsEn(), JSON_UNESCAPED_UNICODE));
PanelApi::$refuse = ['PATCH /tasks/900' => 500];
PanelApi::$ecrits = [];
$r = vtEcrireFormulaire('hygiene', [['tache' => 900, 'module' => 'produit', 'nouvelle' => null], ['tache' => 4813, 'module' => 'produit', 'nouvelle' => null]]);
verifie('formulaire : déplacement refusé → 424 avant la checklist, module et formulaire gardés', $r['ok'] === false && $r['statut'] === 424
    && ligneBrute(900)['module'] === 'hygiene' && vcType('hygiene')['formulaire'][0]['module'] === 'hygiene'
    && !array_filter(ecritsEn(), static fn (string $e): bool => str_starts_with($e, 'POST ' . $cl)), json_encode([$r['erreur'], ecritsEn()], JSON_UNESCAPED_UNICODE));
PanelApi::$refuse = [];

echo "TF Buddy d'abord : nom, néerlandais, module (18/12/2026, lot A)\n";
formRemettre();
PanelApi::$reponses['/tasks'] = [
    ['id' => 7101, 'name' => 'Vitrine nette (TF Buddy)', 'is_active' => 1, 'subcategory' => ['name' => vtModuleNom('visuel')]],
    ['id' => 7102, 'name' => 'Sol', 'is_active' => 1, 'subcategory' => ['name' => 'Une sous-catégorie inconnue']],
    ['id' => 7103, 'name' => 'Caisse du magasin', 'is_active' => 1, 'subcategory' => ['name' => vtModuleNom('visuel')]]];
controle(7101, ['visite_seule' => 1, 'module' => 'hygiene', 'nom' => 'Vitrine (gardé)', 'nom_nl' => 'Etalage (gardé)']);
controle(7102, ['visite_seule' => 1, 'module' => 'hygiene', 'nom' => 'Sol (gardé)']);
controle(7103, ['visite_seule' => 0, 'module' => 'hygiene']);
oublierCache();
$c0 = vtControle(7101);
verifie('TF Buddy pas encore lu : con_controle sert de repli', $c0['module'] === 'hygiene' && $c0['nom'] === 'Vitrine (gardé)' && $c0['nomNl'] === 'Etalage (gardé)', json_encode($c0, JSON_UNESCAPED_UNICODE));
cacheRelu();
$cs = vtControles([7101, 7102, 7103]);
verifie('tâche de visite : nom et module = ceux de TF Buddy (sa sous-catégorie)', $cs[7101]['nom'] === 'Vitrine nette (TF Buddy)' && $cs[7101]['module'] === 'visuel'
    && vtControle(7101)['module'] === 'visuel', json_encode($cs[7101], JSON_UNESCAPED_UNICODE));
verifie('sous-catégorie au nom inconnu : le module gardé reste', $cs[7102]['module'] === 'hygiene' && $cs[7102]['nom'] === 'Sol', json_encode($cs[7102], JSON_UNESCAPED_UNICODE));
verifie('tâche du magasin : son module reste un rangement du cockpit', $cs[7103]['module'] === 'hygiene', json_encode($cs[7103], JSON_UNESCAPED_UNICODE));
$vue = array_column(ep_visites_controles()['controles'], null, 'tache');
verifie('GET /visites/controles : le module et le nom de TF Buddy', $vue[7101]['module'] === 'visuel' && $vue[7101]['nom'] === 'Vitrine nette (TF Buddy)', json_encode($vue[7101] ?? null, JSON_UNESCAPED_UNICODE));
PanelApi::$ecrits = [];
viSettingSet('visitesTypes', [['code' => 'hygiene', 'nom' => 'Hygiène', 'formulaire' => [['tache' => 7101, 'module' => 'visuel', 'nom' => 'Vitrine']]]]);
$r = vtEcrireFormulaire('hygiene', [['tache' => 7101, 'module' => 'visuel', 'nouvelle' => null]]);
verifie('formulaire : la tâche déjà dans la bonne sous-catégorie chez TF Buddy n’est pas déplacée', !array_filter(ecritsEn(), static fn (string $e): bool => str_starts_with($e, 'PATCH /tasks/')),
    json_encode([$r['erreur'] ?? null, ecritsEn()], JSON_UNESCAPED_UNICODE));

echo "recherche des tâches\n";
formRemettre();
PanelApi::$reponses['/tasks'] = [['id' => 5001, 'name' => 'Étiquettes allergènes', 'is_active' => 1, 'frequency' => 'DAILY'],
    ['id' => 5002, 'name' => 'ETIQUETTE prix', 'is_active' => 0], ['id' => 5003, 'name' => 'Sol propre', 'is_active' => 1]];
controle(5001, ['visite_seule' => 1, 'module' => 'produit', 'nom' => 'Étiquettes allergènes']);
viSettingSet('visitesTypes', [['code' => 'hygiene', 'nom' => 'Hygiène', 'formulaire' => [['tache' => 5001, 'module' => 'produit', 'nom' => 'Étiquettes']]]]);
tachesMagasin(range(6001, 6025));
cacheRelu();
$_GET = ['q' => 'etiquet', 'type' => 'hygiene'];
$x = ep_visites_taches_tfb();
$ids = array_column($x['taches'] ?? [], 'tache');
verifie('taches-tfb : recherche sans accents', $ids === [5001, 5002] && $x['taches'][0]['dejaDans'] === 'produit' && $x['taches'][1]['dejaDans'] === null
    && $x['taches'][0]['magasin'] === false && $x['taches'][1]['magasin'] === true && $x['taches'][0]['frequence'] === 'DAILY'
    && PanelApi::$lus === [], json_encode($x, JSON_UNESCAPED_UNICODE));
$_GET = ['q' => 'ALLERGÈNES'];
$x = ep_visites_taches_tfb();
verifie('taches-tfb : casse et accents dans la demande', array_column($x['taches'] ?? [], 'tache') === [5001] && $x['taches'][0]['dejaDans'] === null, json_encode($x, JSON_UNESCAPED_UNICODE));
$_GET = ['q' => 'tache'];
$x = ep_visites_taches_tfb();
verifie('taches-tfb : au plus 20', count($x['taches'] ?? []) === 20 && PanelApi::$lus === [], (string) count($x['taches'] ?? []));
$_GET = [];

echo "checklists TF Buddy en lecture\n";
formRemettre();
$lcl = '/operational-framework/checklists?include=tasks';
PanelApi::$reponses[$lcl] = [
    ['id' => 31, 'name' => '1.2.03 · Période de Fêtes', 'execution_time' => '08:00:00', 'tasks' => [['id' => 7001], ['id' => 7002], ['id' => 7003]]],
    ['id' => 212, 'name' => 'Visite · Régulière', 'tasks' => [['id' => 7001]]],
    ['id' => 40, 'name' => '1.1.02 · Ouverture'],
];
PanelApi::$reponses['/operational-framework/checklists'] = PanelApi::$reponses[$lcl];
cacheRelu();
$_GET = ['q' => 'fetes'];
$x = ep_visites_checklists_tfb();
verifie('checklists-tfb : cherche sans accents ni casse, trie par nom', count($x['checklists'] ?? []) === 1
    && $x['checklists'][0]['checklist'] === 31 && $x['checklists'][0]['nom'] === '1.2.03 · Période de Fêtes' && $x['checklists'][0]['taches'] === 3
    && $x['checklists'][0]['quand'] === '08:00:00' && $x['q'] === 'fetes', json_encode($x, JSON_UNESCAPED_UNICODE));
$_GET = [];
$x = ep_visites_checklists_tfb();
verifie('checklists-tfb : sans q, par nom, « quand » vide et 0 tâche quand la liste n’en dit rien', array_column($x['checklists'] ?? [], 'checklist') === [40, 31, 212]
    && $x['checklists'][0]['quand'] === '' && $x['checklists'][0]['taches'] === 0, json_encode($x, JSON_UNESCAPED_UNICODE));
// Les formulaires des types se reprennent aussi (18/12/2026, Sam : « je load une checklist et les tâches qui vont avec »).
$_GET = ['q' => 'reguliere'];
$x = ep_visites_checklists_tfb();
verifie('checklists-tfb : « Visite · … » se trouve aussi', array_column($x['checklists'] ?? [], 'checklist') === [212], json_encode($x, JSON_UNESCAPED_UNICODE));
$_GET = [];
PanelApi::$refuse = ['GET /operational-framework/checklists.*' => 401];
$x = ep_visites_checklists_tfb();
verifie('checklists-tfb : refus de TF Buddy → 424 et le message', ($x['statut'] ?? 0) === 424 && ($x['error'] ?? '') === 'TF Buddy ne rend pas ses checklists.', json_encode($x, JSON_UNESCAPED_UNICODE));
PanelApi::$refuse = [];

// Les tâches d'une checklist : l'ordre de TF Buddy, la photo proposée.
formRemettre();
PanelApi::$reponses['/tasks'] = [
    ['id' => 7001, 'name' => 'Vitrine propre', 'is_active' => 1, 'requires_photo' => 1, 'frequency' => 'DAILY'],
    ['id' => 7002, 'name' => 'Sol propre', 'is_active' => 1, 'requires_photo' => 0],
    ['id' => 7003, 'name' => 'Plan de travail', 'is_active' => 1, 'requires_photo' => 0],
];
controle(7003, ['visite_seule' => 1, 'photo' => 'facultative', 'reponse' => 'ouinon']);
PanelApi::$reponses['/operational-framework/checklists'] = [['id' => 31, 'name' => '1.2.03 · Période de Fêtes']];
PanelApi::$reponses['/operational-framework/checklists/31/tasks'] = [['task_id' => 7003], ['task_id' => 7001], ['task_id' => 7002]];
viSettingSet('visitesTypes', [['code' => 'regular', 'nom' => 'Régulière', 'formulaire' => [['tache' => 7002, 'module' => 'hygiene', 'nom' => 'Sol']]]]);
cacheRelu();
$_GET = ['type' => 'regular'];
$x = ep_visites_checklist_tfb_taches(31);
$t = array_column($x['taches'] ?? [], null, 'tache');
verifie('checklists-tfb/{id}/taches : ordre de la checklist, magasin, photo proposée', array_column($x['taches'] ?? [], 'tache') === [7003, 7001, 7002]
    && $x['nom'] === '1.2.03 · Période de Fêtes' && $x['checklist'] === 31
    && $t[7001]['photo'] === 'obligatoire' && $t[7001]['magasin'] === true && $t[7001]['reponse'] === 'etat' && $t[7001]['frequence'] === 'DAILY'
    && $t[7002]['photo'] === 'aucune' && $t[7003]['photo'] === 'facultative' && $t[7003]['reponse'] === 'ouinon' && $t[7003]['magasin'] === false
    && $t[7001]['introuvable'] === false, json_encode($x, JSON_UNESCAPED_UNICODE));
verifie('checklists-tfb/{id}/taches : une tâche de visite rend son module, une du magasin non', $t[7003]['module'] === 'hygiene'
    && is_string($t[7003]['moduleNom']) && $t[7003]['moduleNom'] !== '' && $t[7001]['module'] === null && $t[7001]['moduleNom'] === null
    && $t[7002]['module'] === null, json_encode($x, JSON_UNESCAPED_UNICODE));
verifie('checklists-tfb/{id}/taches : dejaDans du type', $t[7002]['dejaDans'] === 'hygiene' && $t[7001]['dejaDans'] === null && $x['type'] === 'regular', json_encode($x, JSON_UNESCAPED_UNICODE));
// Une tâche hors du cache : le cache est relu une fois, puis elle reste introuvable. Le cache lu il y a 10 minutes (plus que
// VT_RELECTURE_MIN) : il est relu.
PanelApi::$reponses['/operational-framework/checklists/31/tasks'] = [['task_id' => 7001], ['task_id' => 9998, 'name' => 'Fantôme A'], ['task_id' => 9999, 'name' => 'Fantôme B']];
$cacheVieux = static function (int $il_y_a): void { $c = setting('visitesTfbTaches'); $c['lu'] = date('Y-m-d H:i:s', time() - $il_y_a); viSettingSet('visitesTfbTaches', $c); vtTachesCache(true); };
$cacheVieux(600);
PanelApi::$lus = [];
$x = ep_visites_checklist_tfb_taches(31);
$gets = count(array_filter(PanelApi::$lus, static fn (array $e): bool => $e[1] === '/tasks'));
$t = array_column($x['taches'] ?? [], null, 'tache');
verifie('checklists-tfb/{id}/taches : tâche absente du cache relue une fois, puis introuvable', $gets === 1 && $t[9998]['introuvable'] === true && $t[9999]['introuvable'] === true
    && $t[9998]['nom'] === 'Fantôme A' && $t[7001]['introuvable'] === false, json_encode([$gets, $x], JSON_UNESCAPED_UNICODE));
// Rouverte aussitôt (le cache vient d'être relu) : la tâche supprimée reste introuvable sans relire GET /tasks (jusqu'à 30 pages).
PanelApi::$lus = [];
$x = ep_visites_checklist_tfb_taches(31);
$gets = count(array_filter(PanelApi::$lus, static fn (array $e): bool => $e[1] === '/tasks'));
$t = array_column($x['taches'] ?? [], null, 'tache');
verifie('checklists-tfb/{id}/taches : cache relu il y a moins de 5 minutes, pas relu pour une tâche supprimée', $gets === 0 && $t[9998]['introuvable'] === true
    && $t[7001]['introuvable'] === false, json_encode([$gets, $x], JSON_UNESCAPED_UNICODE));
// Lu il y a 4 minutes : toujours pas relu ; il y a 6 minutes : relu.
$cacheVieux(240);
PanelApi::$lus = [];
ep_visites_checklist_tfb_taches(31);
$gets4 = count(array_filter(PanelApi::$lus, static fn (array $e): bool => $e[1] === '/tasks'));
$cacheVieux(360);
PanelApi::$lus = [];
ep_visites_checklist_tfb_taches(31);
$gets6 = count(array_filter(PanelApi::$lus, static fn (array $e): bool => $e[1] === '/tasks'));
verifie('checklists-tfb/{id}/taches : relu seulement quand le cache a plus de 5 minutes', $gets4 === 0 && $gets6 === 1, json_encode([$gets4, $gets6]));
$x = ep_visites_checklist_tfb_taches(77);
verifie('checklists-tfb/{id}/taches : checklist inconnue → 404', ($x['statut'] ?? 0) === 404 && isset($x['error']), json_encode($x));
PanelApi::$refuse = ['GET /operational-framework/checklists/31/tasks' => 500];
$x = ep_visites_checklist_tfb_taches(31);
verifie('checklists-tfb/{id}/taches : refus de TF Buddy → 424 et le message', ($x['statut'] ?? 0) === 424 && ($x['error'] ?? '') === 'TF Buddy ne rend pas les tâches de cette checklist.', json_encode($x, JSON_UNESCAPED_UNICODE));
PanelApi::$refuse = [];
// Porte fermée : les deux routes répondent, et rien n'est écrit.
porteFermer();
PanelApi::$ecrits = [];
$_GET = [];
$a = ep_visites_checklists_tfb();
$b = ep_visites_checklist_tfb_taches(31);
verifie('checklists-tfb : aucune écriture', ecrits() === [] && isset($a['checklists']) && isset($b['taches']), json_encode([$a, $b, ecrits()], JSON_UNESCAPED_UNICODE));
porteOuvrir();
$_GET = [];

echo "créer un contrôle\n";
formRemettre();
cacheRelu();
$GLOBALS['corps'] = ['nom' => 'Poubelles fermées', 'nomNl' => 'Vuilnisbakken dicht', 'module' => 'hygiene', 'photo' => 'obligatoire', 'reponse' => 'ouinon', 'poids' => 2];
$x = @wr_visites_controle_post();
$id = (int) ($x['controle']['tache'] ?? 0);
$l = $id > 0 ? ligneBrute($id) : null;
$post = array_values(array_filter(ecrits('POST'), static fn (array $e): bool => $e[1] === '/tasks'))[0][2] ?? [];
// 100 section, 101 catégorie, 102 sous-catégorie, 103 la tâche.
verifie('controles : POST crée la tâche de visite, son néerlandais et sa ligne', ($x['ok'] ?? false) === true && $id === 103 && ecritsEn() === [
    'POST ' . $st . '/sections', 'POST ' . $st . '/sections/100/categories', 'POST ' . $st . '/categories/101/subcategories', 'POST /tasks', 'PATCH /tasks/103/name-aliases']
    && ($post['subcategory_id'] ?? 0) === 102 && $post['requires_photo'] === 1 && $post['frequency'] === null && $post['priority'] === 3 && $post['is_mandatory'] === 0
    && $l !== null && (int) $l['visite_seule'] === 1 && $l['ref'] === 't103' && $l['nom_nl'] === 'Vuilnisbakken dicht' && $l['reponse'] === 'ouinon' && (int) $l['poids'] === 2
    && $x['controle']['magasin'] === false && $x['controle']['types'] === [] && setting('visitesTypes') === null, json_encode([$x, ecritsEn()], JSON_UNESCAPED_UNICODE));
PanelApi::$ecrits = [];
$x = @wr_visites_controle_post();
verifie('controles : POST d\'un contrôle qui existe déjà → 409, rien d\'écrit', ($x['statut'] ?? 0) === 409 && PanelApi::$ecrits === [], json_encode($x, JSON_UNESCAPED_UNICODE));
$GLOBALS['corps'] = ['nom' => '', 'module' => 'hygiene'];
$x = @wr_visites_controle_post();
verifie('controles : POST sans nom → 422', ($x['statut'] ?? 0) === 422 && PanelApi::$ecrits === [], json_encode($x, JSON_UNESCAPED_UNICODE));
PanelApi::$refuse['POST /tasks'] = 500;
$GLOBALS['corps'] = ['nom' => 'Évier propre', 'module' => 'hygiene', 'photo' => 'aucune', 'reponse' => 'etat'];
$n = count(Db::rows('SELECT * FROM con_controle'));
$x = @wr_visites_controle_post();
verifie('controles : POST refusé par TF Buddy → 424, rien en base', ($x['statut'] ?? 0) === 424 && $x['operations'] !== [] && count(Db::rows('SELECT * FROM con_controle')) === $n,
    json_encode($x, JSON_UNESCAPED_UNICODE));
PanelApi::$refuse = [];

echo "module avec accents\n";
formRemettre();
Db::exec('DELETE FROM ceo_app_setting WHERE k = ?', [VT_MODULES_REGLAGE]);
$r = vtEcrireFormulaire('hygiene', [['tache' => 4813, 'module' => 'hygiene', 'nouvelle' => null],
    ['tache' => null, 'module' => 'proprete', 'moduleNom' => 'Propreté', 'nouvelle' => ['nom' => 'Vitres sans traces', 'photo' => 'facultative', 'reponse' => 'etat']]]);
$sous = array_values(array_filter(ecrits('POST'), static fn (array $e): bool => str_ends_with($e[1], '/subcategories')));
$h = vcType('hygiene');
$vue = array_values(array_filter(ep_visites_controles()['controles'], static fn (array $c): bool => $c['module'] === 'proprete'));
verifie('module avec accents : la sous-catégorie s\'appelle « Propreté »', $r['ok'] === true && count($sous) === 1 && $sous[0][2]['name'] === 'Propreté'
    && array_column($h['checklist'], 'nom', 'id')['proprete'] === 'Propreté' && count($vue) === 1 && $vue[0]['moduleNom'] === 'Propreté' && vtModuleDeNom('Propreté') === 'proprete',
    json_encode([$r['erreur'], array_column($sous, 2), array_column($h['checklist'], 'nom', 'id'), $vue], JSON_UNESCAPED_UNICODE));
// Un module livré garde son nom ; un module déjà nommé aussi (sa sous-catégorie porte déjà ce nom chez TF Buddy).
vtModuleNomGarder('hygiene', 'Hygiene'); vtModuleNomGarder('proprete', 'Proprete');
verifie('module avec accents : un module livré ou déjà nommé garde son nom', vtModuleNom('hygiene') === 'Hygiène' && vtModuleNom('proprete') === 'Propreté');
Db::exec('DELETE FROM ceo_app_setting WHERE k = ?', [VT_MODULES_REGLAGE]);
// Le nom n'est gardé qu'une fois pris par TF Buddy (revue de la Task 5, fix 2) : une demande refusée ne laisse rien.
$gardes = static fn (): mixed => setting(VT_MODULES_REGLAGE, null);
$nouvelle = static fn (string $nomModule, string $nom): array => ['tache' => null, 'module' => 'proprete', 'moduleNom' => $nomModule, 'nouvelle' => ['nom' => $nom, 'photo' => 'facultative', 'reponse' => 'etat']];
formRemettre();
$r = vtEcrireFormulaire('hygiene', [['tache' => 999999, 'module' => 'hygiene', 'nouvelle' => null], $nouvelle('Proprete', 'Vitres sans traces')]);
$GLOBALS['corps'] = ['nom' => '', 'module' => 'proprete', 'moduleNom' => 'Proprete'];
$x = @wr_visites_controle_post();
verifie('module avec accents : une demande refusée avant la structure (422) ne garde aucun nom', $r['statut'] === 422 && ($x['statut'] ?? 0) === 422
    && $gardes() === null && PanelApi::$ecrits === [], json_encode([$r['erreur'], $x, $gardes()], JSON_UNESCAPED_UNICODE));
formRemettre();
PanelApi::$refuse['POST /operational-framework/structure/categories/\\d+/subcategories'] = 500;
$r = vtEcrireFormulaire('hygiene', [$nouvelle('Proprete', 'Vitres sans traces')]);
$refusGarde = $gardes();
PanelApi::$refuse = [];
$r2 = vtEcrireFormulaire('hygiene', [$nouvelle('Propreté', 'Vitres sans traces')]);
$sous = array_values(array_filter(ecrits('POST'), static fn (array $e): bool => str_ends_with($e[1], '/subcategories')));
verifie('module avec accents : après un refus, la relance au nom corrigé crée « Propreté »', $r['statut'] === 424 && $refusGarde === null && $r2['ok'] === true
    && array_column(array_column($sous, 2), 'name') === ['Proprete', 'Propreté'] && vtModuleNom('proprete') === 'Propreté',
    json_encode([$r['erreur'], $refusGarde, $r2['erreur'], array_column($sous, 2), $gardes()], JSON_UNESCAPED_UNICODE));
// Une sous-catégorie qui existe déjà chez TF Buddy : son nom à elle est gardé, pas celui tapé.
Db::exec('DELETE FROM ceo_app_setting WHERE k = ?', [VT_MODULES_REGLAGE]);
$n = count(PanelApi::$ecrits);
$r3 = vtEcrireFormulaire('hygiene', [$nouvelle('PROPRETÉ', 'Vitres sans traces')]);
verifie('module avec accents : une sous-catégorie trouvée garde le nom qu’elle a chez TF Buddy', $r3['ok'] === true && vtModuleNom('proprete') === 'Propreté'
    && !array_filter(array_slice(PanelApi::$ecrits, $n), static fn (array $e): bool => str_ends_with($e[1], '/subcategories')),
    json_encode([$r3['erreur'], $gardes()], JSON_UNESCAPED_UNICODE));
Db::exec('DELETE FROM ceo_app_setting WHERE k = ?', [VT_MODULES_REGLAGE]);
$n = count(PanelApi::$ecrits);
$r4 = vtEcrireFormulaire('hygiene', [$nouvelle('PROPRETÉ', 'Joints de carrelage propres')]);
verifie('module avec accents : une tâche créée sous une sous-catégorie trouvée garde le nom de celle-ci', $r4['ok'] === true && vtModuleNom('proprete') === 'Propreté'
    && !array_filter(array_slice(PanelApi::$ecrits, $n), static fn (array $e): bool => str_ends_with($e[1], '/subcategories')),
    json_encode([$r4['erreur'], $gardes()], JSON_UNESCAPED_UNICODE));
// visitesTfbModules ne reçoit qu'un nom que TF Buddy a (revue de la Task 5, fix 3) : ni le PUT d'un contrôle (il range une
// tâche existante, sans structure), ni un module nouveau dont toutes les tâches existent et qui n'a pas de sous-catégorie.
formRemettre();
Db::exec('DELETE FROM ceo_app_setting WHERE k = ?', [VT_MODULES_REGLAGE]);
$GLOBALS['corps'] = ['photo' => 'obligatoire', 'reponse' => 'etat', 'module' => 'proprete', 'moduleNom' => 'Proprete'];
$x = @wr_visites_controle_put(4813);
verifie('module avec accents : le PUT d’un contrôle range la tâche sans garder de nom', ($x['ok'] ?? false) === true && (ligneBrute(4813)['module'] ?? '') === 'proprete'
    && $gardes() === null && PanelApi::$ecrits === [], json_encode([$x, $gardes()], JSON_UNESCAPED_UNICODE));
formRemettre();
$r5 = vtEcrireFormulaire('hygiene', [['tache' => 4813, 'module' => 'proprete', 'moduleNom' => 'Proprete', 'nouvelle' => null]]);
verifie('module avec accents : un module sans tâche à créer ni sous-catégorie ne garde aucun nom', $r5['ok'] === true && $gardes() === null
    && !array_filter(PanelApi::$ecrits, static fn (array $e): bool => str_ends_with($e[1], '/subcategories')),
    json_encode([$r5['erreur'], $gardes()], JSON_UNESCAPED_UNICODE));
// Sa première création, plus tard, prend le nom corrigé.
$r6 = vtEcrireFormulaire('hygiene', [['tache' => 4813, 'module' => 'proprete', 'nouvelle' => null], $nouvelle('Propreté', 'Vitres sans traces')]);
verifie('module avec accents : puis la première création prend le nom corrigé', $r6['ok'] === true && vtModuleNom('proprete') === 'Propreté',
    json_encode([$r6['erreur'], $gardes()], JSON_UNESCAPED_UNICODE));
Db::exec('DELETE FROM ceo_app_setting WHERE k = ?', [VT_MODULES_REGLAGE]);
Db::exec('DELETE FROM ceo_app_setting WHERE k = ?', [VT_MODULES_REGLAGE]);

echo "Le passage des types dans TF Buddy (Task 8, bin/visites_types_tfb.php)\n";
define('VTT_TEST', true);
require __DIR__ . '/visites_types_tfb.php';
/** Repartir des types livrés : aucun réglage des visites, con_controle vide, un panel vide. */
function passageRemettre(): void
{
    formRemettre();
    foreach (['visitesChecklist', VT_MODULES_REGLAGE] as $k) { Db::exec('DELETE FROM ceo_app_setting WHERE k = ?', [$k]); }
}
/** Un conflit de référence dans la Régulière, pour le banc (le réglage visitesChecklist) : `double2` y porte deux points différents. */
function passageConflit(): void
{
    passageRemettre();
    viSettingSet('visitesChecklist', [['id' => 'produit', 'nom' => 'Produit', 'points' => [
        ['ref' => 'double2', 'libelle' => 'Tarte'], ['ref' => 'double2', 'libelle' => 'Tarte', 'poids' => 2]]]]);
}
/** Lance le script comme en ligne de commande ; rend [code de sortie, lignes écrites à l'écran]. */
function passageLancer(array $args): array
{
    $lignes = [];
    $code = vttMain($args, static function (string $m) use (&$lignes): void { $lignes[] = $m; });
    return [$code, $lignes];
}
/** Les références des points de chaque type non dynamique : [code => [ref…]] dans l'ordre. */
function passageRefs(): array
{
    $out = [];
    foreach (vcTypes() as $t) {
        if (!empty($t['dynamique'])) { continue; }
        $out[$t['code']] = array_merge(...array_map(static fn (array $m): array => array_column($m['points'], 'ref'), $t['checklist']));
    }
    return $out;
}
$postsTaches = static fn (): int => count(array_filter(PanelApi::$ecrits, static fn (array $e): bool => $e[0] === 'POST' && $e[1] === '/tasks'));
$conflitsDe = static fn (array $plan, string $genre): array => array_values(array_filter($plan['conflits'], static fn (array $c): bool => $c['genre'] === $genre));

passageRemettre();
$plan = vttPlan(vcTypes());
$parType = array_column($plan['types'], 'taches', 'code');
verifie('passage : 87 tâches pour les 7 types livrés (la réunion opérationnelle visio comprise, 18/12/2026)', count($plan['types']) === 7 && count($plan['aCreer']) === 87 && $plan['existantes'] === []
    && $plan['magasin'] === [] && $parType === ['reguliere' => 23, 'production' => 14, 'hygiene' => 12, 'msp' => 8, 'bilan' => 10, 'ouverture' => 19, 'reunion_visio' => 10]
    && $plan['dynamiques'] === ['Suivi plan d’action', 'Revisite'] && $plan['erreurs'] === [], json_encode([count($plan['aCreer']), $parType, $plan['dynamiques'], $plan['erreurs']], JSON_UNESCAPED_UNICODE));
$c0 = $plan['types'][0]['controles'][1];   // Régulière › Produit › viennoiserie : photo, néerlandais livré
verifie('passage : un point devient une tâche de visite nouvelle (libellé, néerlandais, module, photo, réponse, score)',
    $c0['tache'] === null && $c0['module'] === 'produit' && $c0['moduleNom'] === 'Produit' && $c0['nouvelle']['ref'] === 'viennoiserie'
    && $c0['nouvelle']['nom'] === 'Croissants — feuilletage, température' && is_string($c0['nouvelle']['nomNl']) && $c0['nouvelle']['nomNl'] !== ''
    && $c0['nouvelle']['photo'] === 'facultative' && $c0['nouvelle']['reponse'] === 'etat' && $c0['nouvelle']['score'] === true && $c0['nouvelle']['poids'] === 1
    && $plan['types'][0]['controles'][2]['nouvelle']['photo'] === 'aucune'
    && $plan['types'][0]['controles'][15]['nouvelle']['reponse'] === 'pct', json_encode($c0, JSON_UNESCAPED_UNICODE));
$refsConflit = array_column($conflitsDe($plan, 'reference'), 'ref'); sort($refsConflit);
$materiel = array_values(array_filter($conflitsDe($plan, 'reference'), static fn (array $c): bool => $c['ref'] === 'materiel'))[0] ?? [];
verifie('passage : les 4 références aux points différents sont des conflits, avec le point de chaque type', $refsConflit === ['materiel', 'obligatoires', 'prix', 'tenues']
    && array_column($materiel['points'] ?? [], 'type') === ['Hygiène et qualité', 'Ouverture / lancement']
    && array_column($materiel['points'] ?? [], 'libelle') === ['Matériel et plans de travail propres', 'Matériel livré, installé, testé']
    && array_column($materiel['points'] ?? [], 'photo') === ['facultative', 'aucune'] && array_column($materiel['points'] ?? [], 'reponse') === ['etat', 'etat']
    && in_array('libellé', $materiel['differe'] ?? [], true) && in_array('photo', $materiel['differe'] ?? [], true), json_encode($plan['conflits'], JSON_UNESCAPED_UNICODE));
verifie('passage : le module msp à deux noms est un conflit', $conflitsDe($plan, 'module') === [['genre' => 'module', 'code' => 'msp',
    'noms' => [['type' => 'Régulière', 'nom' => 'Mystery shopper'], ['type' => 'Client mystère', 'nom' => 'Client mystère']]]], json_encode($conflitsDe($plan, 'module'), JSON_UNESCAPED_UNICODE));

$resolu = vttPlan(vcTypes(), VTT_RESOLUTIONS);
$deType = static fn (array $plan, string $code): array => array_values(array_filter($plan['types'], static fn (array $t): bool => $t['code'] === $code))[0]['controles'] ?? [];
$refsDe = static fn (array $plan, string $code): array => array_map(static fn (array $c): string => (string) ($c['nouvelle']['ref'] ?? ''), $deType($plan, $code));
verifie('passage : VTT_RESOLUTIONS (décision de Sam du 10/12/2026) sur les types livrés : 0 conflit, 0 erreur, 91 tâches',
    $resolu['conflits'] === [] && $resolu['erreurs'] === [] && count($resolu['aCreer']) === 91 && count($resolu['types']) === 7, json_encode([$resolu['conflits'], $resolu['erreurs'], count($resolu['aCreer'])], JSON_UNESCAPED_UNICODE));
$refsOuv = $refsDe($resolu, 'ouverture'); $refsOuvAvant = $refsDe($plan, 'ouverture');
verifie('passage : les 4 points d’Ouverture ont leur propre référence, les autres types gardent les leurs',
    array_values(array_diff($refsOuv, $refsOuvAvant)) === ['materiel_ouverture', 'tenues_ouverture', 'prix_ouverture', 'obligatoires_ouverture']
    && array_values(array_diff($refsOuvAvant, $refsOuv)) === ['materiel', 'tenues', 'prix', 'obligatoires'] && count($refsOuv) === 19
    && !array_intersect(['tenues_ouverture', 'prix_ouverture', 'obligatoires_ouverture', 'materiel_ouverture'], $refsDe($resolu, 'reguliere'), $refsDe($resolu, 'hygiene'), $refsDe($resolu, 'production'), $refsDe($resolu, 'msp'), $refsDe($resolu, 'bilan'))
    && $refsDe($resolu, 'reguliere') === $refsDe($plan, 'reguliere') && $refsDe($resolu, 'hygiene') === $refsDe($plan, 'hygiene')
    && in_array('tenues', $refsDe($resolu, 'hygiene'), true) && in_array('materiel', $refsDe($resolu, 'hygiene'), true)
    && count(array_unique(array_merge(...array_map(static fn (string $c): array => $refsDe($resolu, $c), ['reguliere', 'production', 'hygiene', 'msp', 'bilan', 'ouverture', 'reunion_visio'])))) === 91,
    json_encode([$refsOuv, $refsOuvAvant], JSON_UNESCAPED_UNICODE));
$cMsp = $deType($resolu, 'msp'); $cOuv = $deType($resolu, 'ouverture');
verifie('passage : le type Client mystère a son module `mystere`, nommé « Client mystère » ; la Régulière garde msp « Mystery shopper »',
    count($cMsp) === 8 && array_unique(array_column($cMsp, 'module')) === ['mystere'] && array_unique(array_column($cMsp, 'moduleNom')) === ['Client mystère']
    && $resolu['modules']['mystere'] === 'Client mystère' && $resolu['modules']['msp'] === 'Mystery shopper' && count($resolu['modules']) === 21
    && array_values(array_unique(array_column($deType($resolu, 'reguliere'), 'module')))[array_search('msp', array_values(array_unique(array_column($deType($resolu, 'reguliere'), 'module'))), true)] === 'msp'
    && vtModuleNom('mystere') === 'Client mystère' && vtModuleNom('msp') === 'Mystery shopper' && vtModuleNomPour('mystere', []) === 'Client mystère'
    && viAvecNl([['id' => 'mystere', 'nom' => 'Client mystère', 'points' => []]])[0]['nom_nl'] === 'Mysterieklant'
    && viAvecNl([['id' => 'msp', 'nom' => 'Mystery shopper', 'points' => []]])[0]['nom_nl'] === 'Mystery shopper'
    && preg_match('/^[a-z0-9_]{1,12}$/', 'mystere') === 1, json_encode([$resolu['modules'], array_column($cMsp, 'module')], JSON_UNESCAPED_UNICODE));
verifie('passage : une résolution garde le point du type (libellé, photo) sous sa nouvelle référence',
    ($cOuv[1]['nouvelle']['ref'] ?? '') === 'materiel_ouverture' && ($cOuv[1]['nouvelle']['nom'] ?? '') === 'Matériel livré, installé, testé', json_encode($cOuv[1] ?? [], JSON_UNESCAPED_UNICODE));

passageRemettre();
viSettingSet('visitesChecklist', [['id' => 'produit', 'nom' => 'Produit', 'points' => [
    ['ref' => 'frigo_bis', 'libelle' => 'Frigo ≤ 4 °C', 'type' => 'nombre', 'min' => 0, 'max' => 4, 'unite' => '°C', 'poids' => 3, 'photo' => true],
    ['ref' => 'etat_vitrine', 'libelle' => 'Vitrine', 'type' => 'choix', 'choix' => [['fr' => 'Pleine'], ['fr' => 'Vide', 'ko' => true]], 'score' => false]]]]);
$plan = vttPlan(vcTypes());
$n0 = $plan['types'][0]['controles'][0]['nouvelle']; $n1 = $plan['types'][0]['controles'][1]['nouvelle'];
verifie('passage : la régulière suit le réglage visitesChecklist (bornes, unité, poids, choix, score)', $plan['types'][0]['taches'] === 2
    && $n0['reponse'] === 'nombre' && $n0['min'] === 0.0 && $n0['max'] === 4.0 && $n0['unite'] === '°C' && $n0['poids'] === 3
    && $n1['reponse'] === 'choix' && array_column($n1['choix'], 'fr') === ['Pleine', 'Vide'] && $n1['score'] === false, json_encode([$n0, $n1], JSON_UNESCAPED_UNICODE));
viSettingSet('visitesChecklist', [['id' => 'produit', 'nom' => 'Produit', 'points' => [
    ['ref' => 'double', 'libelle' => 'Pain'], ['ref' => 'double', 'libelle' => 'Pain'], ['ref' => 'double2', 'libelle' => 'Tarte'], ['ref' => 'double2', 'libelle' => 'Tarte', 'poids' => 2]]]]);
$plan = vttPlan(vcTypes());
verifie('passage : une référence répétée dans un même type — égale, une ligne ; différente, un conflit', $plan['types'][0]['taches'] === 2
    && in_array('double2', array_column($conflitsDe($plan, 'reference'), 'ref'), true) && !in_array('double', array_column($conflitsDe($plan, 'reference'), 'ref'), true),
    json_encode([$plan['types'][0]['taches'], array_column($plan['conflits'], 'ref')], JSON_UNESCAPED_UNICODE));

passageConflit();
[$code, $lignes] = passageLancer(['--appliquer']);
verifie('passage : un conflit (hors décision de Sam), --appliquer refuse (sortie 2) sans rien écrire', $code === 2 && PanelApi::$lus === [] && Db::rows('SELECT * FROM con_controle') === []
    && setting('visitesTypes', null) === null && count($lignes) === 1 && str_starts_with($lignes[0], 'Rien n\'est écrit : conflits à trancher : ')
    && str_contains($lignes[0], 'double2'), json_encode([$code, $lignes, PanelApi::$lus], JSON_UNESCAPED_UNICODE));

passageConflit();
[$code, $lignes] = passageLancer([]);
$texte = implode("\n", $lignes);
verifie('passage : essai n\'écrit rien', PanelApi::$ecrits === [] && $code === 0 && Db::rows('SELECT * FROM con_controle') === []
    && setting('visitesTypes', null) === null, json_encode([$code, PanelApi::$ecrits], JSON_UNESCAPED_UNICODE));
verifie('passage : l’essai détaille chaque conflit qui reste', in_array('Conflits à trancher avant d\'écrire : 1 (rien n\'est fusionné)', $lignes, true)
    && count(array_filter($lignes, static fn (string $l): bool => str_starts_with($l, '  Référence « double2 » (diffère : poids)'))) === 1
    && end($lignes) === 'ECRIRE refusera tant que ces conflits ne sont pas tranchés.', $texte);
passageRemettre();
[$code, $lignes] = passageLancer([]);
verifie('passage : l’essai sur les types livrés ne relève plus aucun conflit (décision de Sam, 10/12/2026)', $code === 0 && PanelApi::$ecrits === []
    && !str_contains(implode("\n", $lignes), 'Conflits') && !str_contains(implode("\n", $lignes), 'ECRIRE refusera'), implode("\n", $lignes));

passageRemettre();
$avant = passageRefs();
[$code, $lignes] = passageLancer(['--appliquer']);
$apres = passageRefs();
$refsBase = array_column(Db::rows('SELECT ref FROM con_controle ORDER BY ref'), 'ref');
$avant['ouverture'] = array_map(static fn (string $r): string => VTT_RESOLUTIONS['refs']['ouverture'][$r] ?? $r, $avant['ouverture']);
$attendues = array_values(array_unique(array_merge(...array_values($avant)))); sort($attendues);
$apres['ouverture'] = array_map(static fn (string $r): string => VTT_RESOLUTIONS['refs']['ouverture'][$r] ?? $r, $apres['ouverture']);
verifie('passage : les références d\'avant sont gardées (celles d\'Ouverture : les leurs)', $code === 0 && $apres === $avant && $refsBase === $attendues
    && count(Db::rows('SELECT * FROM con_controle WHERE visite_seule = 1')) === 91, json_encode([$code, array_slice($lignes, -4)], JSON_UNESCAPED_UNICODE));
$tenues = static fn (string $type): array => array_values(array_filter(vcType($type)['formulaire'], static fn (array $l): bool => $l['tache'] === (int) Db::row('SELECT tfb_task_id FROM con_controle WHERE ref = ?', ['tenues'])['tfb_task_id']));
verifie('passage : un ref partagé crée une seule tâche', $postsTaches() === 91
    && count(array_filter(PanelApi::$ecrits, static fn (array $e): bool => $e[0] === 'POST' && $e[1] === '/operational-framework/checklists')) === 7
    && count($tenues('reguliere')) === 1 && count($tenues('hygiene')) === 1 && $tenues('ouverture') === [] && $tenues('hygiene')[0]['module'] === 'hygiene'
    && !array_filter(PanelApi::$ecrits, static fn (array $e): bool => str_contains($e[1], 'position-levels') || str_contains($e[1], '/levels/')),
    json_encode([$postsTaches(), $tenues('hygiene')], JSON_UNESCAPED_UNICODE));
verifie('passage : les 7 types ont leur checklist et leur formulaire, les dynamiques rien', array_map(static fn (array $t): int => count($t['formulaire']),
    array_values(array_filter(vcTypes(), static fn (array $t): bool => empty($t['dynamique'])))) === [23, 14, 12, 8, 10, 19, 10]
    && vcType('suivi')['formulaire'] === [] && vcType('suivi')['tfbChecklistId'] === null && vcType('msp')['checklist'][0]['nom'] === 'Client mystère');

passageRemettre();
// Un refus en route : la checklist de la régulière refusée, ses 23 tâches créées et inscrites.
PanelApi::$refuse['POST /operational-framework/checklists'] = 500;
[$code1, $lignes1] = passageLancer(['--appliquer']);
$creees1 = $postsTaches();
PanelApi::$refuse = [];
[$code2, $lignes2] = passageLancer(['--appliquer']);
$n = count(PanelApi::$ecrits);
[$code3, $lignes3] = passageLancer(['--appliquer']);
verifie('passage : relance, rien en double', $code1 === 1 && $creees1 === 23 && $code2 === 0 && $postsTaches() === 91
    && count(Db::rows('SELECT * FROM con_controle')) === 91 && count(array_filter(PanelApi::$ecrits, static fn (array $e): bool => $e[0] === 'POST' && $e[1] === '/operational-framework/checklists')) === 8
    && count(vcType('ouverture')['formulaire']) === 19 && $code3 === 0 && count(PanelApi::$ecrits) === $n,
    json_encode([$code1, $creees1, $code2, $postsTaches(), $code3, $lignes1, array_slice(PanelApi::$ecrits, $n)], JSON_UNESCAPED_UNICODE));
verifie('passage : la relance ne repart pas des points d’un type déjà passé', vttPlan(vcTypes())['types'] === [] && count(vttPlan(vcTypes())['passes']) === 7);

passageRemettre();
[$code, $lignes] = passageLancer([]);
$texte = implode("\n", $lignes);
verifie('passage : l’essai a la forme de apres-essai.png', PanelApi::$ecrits === [] && $code === 0 && $lignes[0] === 'Essai — rien n\'est écrit dans TF Buddy ni dans le cockpit.'
    && in_array('Section « Visites » : à créer', $lignes, true)
    && str_contains($texte, 'Sous-catégories (une par module) : 21 à créer — Produit, Hygiène, Visuel, Planogramme, Assortiment, Mystery shopper, Mise en place,')
    && str_contains($texte, ', Client mystère,')
    && in_array('Checklist « Visite · Régulière » : à créer · 23 tâches', $lignes, true)
    && in_array('Checklist « Visite · Ouverture / lancement » : à créer · 19 tâches', $lignes, true)
    && in_array('Suivi plan d’action, Revisite : pas de checklist (contrôles calculés)', $lignes, true)
    && in_array('Tâches de visite à créer : 91 (sans fréquence, sans niveau de poste)', $lignes, true)
    && in_array('Tâches du magasin reprises : 0', $lignes, true) && in_array('Réglages du cockpit (con_controle) : 91 lignes', $lignes, true)
    && !str_contains($texte, 'Conflits') && end($lignes) === 'Pour écrire : relancer l\'action avec action = ECRIRE.',
    $texte);

echo "La porte : rien dans TF Buddy avant que l'essai conclue « invisible » (revue finale du lot 2)\n";
/** Les lignes de con_controle, toutes, pour voir qu'un refus n'en écrit aucune. */
$lignesCtrl = static fn (): array => Db::rows('SELECT * FROM con_controle ORDER BY tfb_task_id');
formRemettre();
porteFermer();
verifie('porte : fermée sans le réglage', vtEcrituresOuvertes() === null);
viSettingSet('visitesTfbOuvert', ['base' => 'test.tfbuddy.invalide']);
verifie('porte : fermée quand le réglage n’a pas de date lisible', vtEcrituresOuvertes() === null);
porteFermer();

$r = vtEcrireFormulaire('hygiene', $controles);
verifie('porte fermée : vtEcrireFormulaire → 409, ni appel au panel ni ligne', $r['ok'] === false && $r['statut'] === 409 && $r['erreur'] === VT_FERME
    && $r['operations'] === [] && PanelApi::$lus === [] && $lignesCtrl() === [] && setting('visitesTypes') === null, json_encode($r, JSON_UNESCAPED_UNICODE));
$GLOBALS['corps'] = ['controles' => $controles];
$x = @wr_visites_type_formulaire_put('hygiene');
verifie('porte fermée : PUT /visites/types/{code}/formulaire → 409, rien d’écrit', ($x['statut'] ?? 0) === 409 && ($x['error'] ?? '') === VT_FERME
    && PanelApi::$lus === [] && $lignesCtrl() === [] && setting('visitesTypes') === null, json_encode($x, JSON_UNESCAPED_UNICODE));
$GLOBALS['corps'] = ['nom' => 'Poubelles fermées', 'nomNl' => 'Vuilnisbakken dicht', 'module' => 'hygiene', 'photo' => 'obligatoire', 'reponse' => 'ouinon'];
$x = @wr_visites_controle_post();
verifie('porte fermée : POST /visites/controles → 409, rien d’écrit', ($x['statut'] ?? 0) === 409 && ($x['error'] ?? '') === VT_FERME
    && PanelApi::$lus === [] && $lignesCtrl() === [] && Db::row('SELECT value FROM ceo_app_setting WHERE k = ?', [VT_MODULES_REGLAGE]) === null, json_encode($x, JSON_UNESCAPED_UNICODE));

// Une tâche de visite (900) et une tâche du magasin (4813), lues dans le cache : les lectures restent ouvertes.
controle(900, ['ref' => 'vitrine16', 'module' => 'produit', 'visite_seule' => 1, 'reponse' => 'ouinon', 'nom' => 'Vitrine pleine à 16 h', 'nom_nl' => 'Vitrine vol om 16 u']);
PanelApi::$reponses['/tasks'][] = $vue900;
cacheRelu();
$avant900 = ligneBrute(900);
foreach ([['nom' => 'Vitrine pleine à 17 h'], ['nomNl' => 'Vitrine vol om 17 u'], ['photo' => 'obligatoire']] as $champ) {
    $GLOBALS['corps'] = $champ;
    $x = @wr_visites_controle_put(900);
    verifie('porte fermée : PUT /visites/controles/{tache} qui écrirait dans TF Buddy (' . array_key_first($champ) . ') → 409, rien d’écrit',
        ($x['statut'] ?? 0) === 409 && ($x['error'] ?? '') === VT_FERME && PanelApi::$ecrits === [] && ligneBrute(900) == $avant900, json_encode($x, JSON_UNESCAPED_UNICODE));
}
$GLOBALS['corps'] = ['reponse' => 'etat', 'poids' => 2];
$x = @wr_visites_controle_put(900);
verifie('porte fermée : un réglage du cockpit seul d’une tâche de visite passe', ($x['ok'] ?? false) === true && PanelApi::$ecrits === []
    && ligneBrute(900)['reponse'] === 'etat' && (int) ligneBrute(900)['poids'] === 2, json_encode($x, JSON_UNESCAPED_UNICODE));
$GLOBALS['corps'] = ['photo' => 'obligatoire', 'reponse' => 'ouinon', 'module' => 'hygiene'];
$x = @wr_visites_controle_put(4813);
verifie('porte fermée : les réglages d’une tâche du magasin passent', ($x['ok'] ?? false) === true && PanelApi::$ecrits === [] && ligneBrute(4813)['reponse'] === 'ouinon',
    json_encode($x, JSON_UNESCAPED_UNICODE));
$n = count(PanelApi::$lus);
$p = vtPatchTache(900, ['nom' => 'Y']);
verifie('porte fermée : vtPatchTache refuse sans appel au panel', $p['ok'] === false && $p['erreur'] === VT_FERME && count(PanelApi::$lus) === $n, json_encode($p, JSON_UNESCAPED_UNICODE));
$ops = [];
$w = vtEcrire('Essai', 'POST', '/tasks', ['name' => 'x'], $ops);
$e = vtNlEcrire(900, 'Vitrine', 'Etalage', $ops);
$id = vtTacheCreer('hygiene', ['nom' => 'Évier', 'ref' => null, 'photo' => 'aucune', 'reponse' => 'etat', 'choix' => [], 'min' => null, 'max' => null, 'unite' => null,
    'score' => true, 'poids' => 1, 'description' => ''], 12, $ops);
$opsS = []; $eS = null;
$subs = vtStructure(['hygiene'], true, $opsS, $eS);
verifie('porte fermée : vtEcrire, vtNlEcrire, vtTacheCreer et vtStructure(…, true) n’écrivent rien', $w['ok'] === false && $w['code'] === 409 && $e === VT_FERME
    && $id === VT_FERME && $subs === [] && PanelApi::$ecrits === [] && count($lignesCtrl()) === 2, json_encode([$w, $e, $id, $opsS], JSON_UNESCAPED_UNICODE));
$x = ep_visites_controles();
verifie('porte fermée : les lectures restent ouvertes', count($x['controles']) === 2 && in_array(['GET', '/operational-framework/structure/sections', null], PanelApi::$lus, true));
verifie('porte fermée : GET /visites/controles dit ecrituresOuvertes faux', ($x['ecrituresOuvertes'] ?? null) === false, json_encode(array_diff_key($x, ['controles' => 1]), JSON_UNESCAPED_UNICODE));

echo "porte ouverte : les mêmes écritures partent\n";
porteOuvrir();
$x = ep_visites_controles();
verifie('porte ouverte : GET /visites/controles dit ecrituresOuvertes vrai, rien d’autre ne change', ($x['ecrituresOuvertes'] ?? null) === true
    && array_keys($x) === ['controles', 'lu', 'ecrituresOuvertes'] && count($x['controles']) === 2, json_encode(array_diff_key($x, ['controles' => 1]), JSON_UNESCAPED_UNICODE));
formRemettre();
$GLOBALS['corps'] = ['nom' => 'Poubelles fermées', 'module' => 'hygiene', 'photo' => 'aucune', 'reponse' => 'ouinon'];
$x = @wr_visites_controle_post();
verifie('porte ouverte : POST /visites/controles crée la tâche (201)', ($x['ok'] ?? false) === true && in_array('POST /tasks', ecritsEn(), true) && count($lignesCtrl()) === 1,
    json_encode($x, JSON_UNESCAPED_UNICODE));
formRemettre();
$r = vtEcrireFormulaire('hygiene', $controles);
verifie('porte ouverte : vtEcrireFormulaire écrit', $r['ok'] === true && $r['statut'] === 200, json_encode($r['erreur'], JSON_UNESCAPED_UNICODE));

echo "le passage et la porte\n";
passageRemettre();
porteFermer();
[$code, $lignes] = passageLancer(['--appliquer']);
verifie('passage : --appliquer refusé porte fermée (sortie 2, le message), rien d’écrit', $code === 2 && $lignes === [VT_FERME] && PanelApi::$lus === [] && $lignesCtrl() === [],
    json_encode($lignes, JSON_UNESCAPED_UNICODE));
[$code, $lignes] = passageLancer([]);
verifie('passage : l’essai dit sur une ligne que les écritures sont fermées', $code === 0 && PanelApi::$ecrits === []
    && count(array_filter($lignes, static fn (string $l): bool => str_starts_with($l, 'Écritures dans TF Buddy : fermées'))) === 1, implode("\n", $lignes));
porteOuvrir();
[$code, $lignes] = passageLancer([]);
verifie('passage : l’essai dit sur une ligne que les écritures sont ouvertes', $code === 0
    && in_array('Écritures dans TF Buddy : ouvertes (la porte a conclu le ' . PORTE_OUVERTE['le'] . ').', $lignes, true), implode("\n", $lignes));

echo "la porte pose le réglage sur la sortie 0 seulement\n";
$invisible = ['ok' => true, 'visibleEmployes' => false, 'visibleConsultant' => true, 'nettoye' => true, 'magasin' => 7, 'etapes' => []];
$visible = ['visibleEmployes' => true] + $invisible;
$rienConclu = ['ok' => false] + $invisible;
$baseTest = 'https://test.tfbuddy.invalide/api/v1';
verifie('porte : le code de sortie de l’essai', vtSortie($invisible) === 0 && vtSortie($visible) === 3 && vtSortie($rienConclu) === 2);
$o = vtPorteOuverture(0, $baseTest, $invisible);
verifie('porte : sortie 0 → {le, base (hôte seul), resume}', is_array($o) && $o['base'] === 'test.tfbuddy.invalide' && strtotime($o['le']) !== false
    && str_contains($o['resume'], 'invisible') && !str_contains($o['resume'], '7') && !str_contains(json_encode($o), '/api/v1'), json_encode($o, JSON_UNESCAPED_UNICODE));
verifie('porte : sorties 2 et 3 → rien', vtPorteOuverture(3, $baseTest, $visible) === null && vtPorteOuverture(2, $baseTest, $rienConclu) === null
    && vtPorteOuverture(0, $baseTest, $visible) === null);
$poses = [];
$double = static function (string $k, array $v) use (&$poses): void { $poses[] = [$k, $v]; };
$l3 = vtPorteEnregistrer(3, $baseTest, $visible, $double);
$l2 = vtPorteEnregistrer(2, $baseTest, $rienConclu, $double);
verifie('porte : visible ou rien de conclu → le réglage n’est ni posé ni effacé', $poses === [] && $l3 === null && $l2 === null);
$l0 = vtPorteEnregistrer(0, $baseTest, $invisible, $double);
verifie('porte : invisible → visitesTfbOuvert posé une fois, une ligne sans l’adresse', count($poses) === 1 && $poses[0][0] === 'visitesTfbOuvert'
    && $poses[0][1]['base'] === 'test.tfbuddy.invalide' && is_string($l0) && str_contains($l0, 'ouvertes') && !str_contains($l0, 'tfbuddy.invalide'), json_encode([$poses, $l0], JSON_UNESCAPED_UNICODE));
$lPanne = vtPorteEnregistrer(0, $baseTest, $invisible, static function (): void { throw new PDOException('connexion refusée'); });
verifie('porte : base du cockpit injoignable → une ligne, pas d’exception', is_string($lPanne) && str_contains($lPanne, 'injoignable') && !str_contains($lPanne, 'connexion refusée'));
// De bout en bout, avec l'écrivain des réglages du banc : un réglage déjà posé n'est pas effacé par un essai qui ne conclut pas.
porteFermer();
$ecrire = static function (string $k, array $v): void { viSettingSet($k, $v); };
vtPorteEnregistrer(0, $baseTest, $invisible, $ecrire);
$posee = vtEcrituresOuvertes();
vtPorteEnregistrer(2, $baseTest, $rienConclu, $ecrire);
vtPorteEnregistrer(3, $baseTest, $visible, $ecrire);
verifie('porte : posée par l’essai conclu, gardée après un essai qui ne conclut pas', $posee !== null && $posee['base'] === 'test.tfbuddy.invalide' && vtEcrituresOuvertes() == $posee);
porteOuvrir();

verifie('porte : le script n’imprime que l’hôte de la base de test', vtBaseAffichee('https://test.tfbuddy.invalide/api/v1?x=1') === 'test.tfbuddy.invalide'
    && vtBaseAffichee('pas une adresse') === 'adresse illisible' && !str_contains(vtBaseAffichee('https://u:p@test.tfbuddy.invalide:8443/api/v1'), '/')
    && str_contains((string) file_get_contents(__DIR__ . '/visites_tfb_test.php'), "\$dire('Base de test : ' . vtBaseAffichee(")
    && !str_contains((string) file_get_contents(__DIR__ . '/visites_tfb_test.php'), "'Base de test : ' . \$compte['base']"));

echo "les photos de la visio\n";
verifie('VI_GENRES_PHOTO accepte avant_visio', in_array('avant_visio', VI_GENRES_PHOTO, true));

echo "\n$ok ok, $ko KO\n";
exit($ko === 0 ? 0 : 1);
