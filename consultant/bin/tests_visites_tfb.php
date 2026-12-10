#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests de l'essai sur l'environnement de test de TF Buddy (consultant/bin/visites_tfb_test.php, 10/12/2026, lot 2 des
 * visites) — sans base, sans réseau : le panel est une doublure en mémoire (les routes lues vont dans PanelApi::$lus,
 * celles qui écrivent dans PanelApi::$ecrits ; PanelApi::$refuse nomme les routes que le panel refuse). Les tests de la
 * vraie classe (utiliser) sont dans shared/bin/tests_panel_api_utiliser.php : deux PanelApi ne tiennent pas dans un
 * même processus.
 *
 *   php consultant/bin/tests_visites_tfb.php
 */

final class Db
{
    public static function exec(string $sql, array $a = []): void {}
    public static function row(string $sql, array $a = []): ?array { return null; }
    public static function rows(string $sql, array $a = []): array { return []; }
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
function setting(string $k, mixed $d = null): mixed { return $d; }

define('VT_TEST', true);
require __DIR__ . '/visites_tfb_test.php';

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

echo "les clés et la base\n";
verifie('préfixe par défaut', vtNomsCles(null) === ['pil_tfbuddy_test_base', 'pil_tfbuddy_test_phone', 'pil_tfbuddy_test_password']);
verifie('--cles= change le préfixe', vtNomsCles('abc_') === ['abc_base', 'abc_phone', 'abc_password']);
verifie('la production est refusée comme base de test', !vtBaseSure('https://atelierby.tfbuddy.com/api/v1', 'https://atelierby.tfbuddy.com/api/v1')
    && !vtBaseSure('https://ATELIERBY.tfbuddy.com:443/x', 'https://atelierby.tfbuddy.com/api/v1') && vtBaseSure('https://test.tfbuddy.invalide/api/v1', 'https://atelierby.tfbuddy.com/api/v1')
    && !vtBaseSure('pas une url', 'https://atelierby.tfbuddy.com/api/v1'));
verifie('les noms de clés qui ressemblent à un compte de test', vtCandidates([['cle' => 'tfbuddy_password'], ['cle' => 'mar_x'], ['cle' => 'pil_Test_a', 'valeur' => 'secret']]) === ['tfbuddy_password', 'pil_Test_a']);

echo "\n$ok ok, $ko KO\n";
exit($ko === 0 ? 0 : 1);
