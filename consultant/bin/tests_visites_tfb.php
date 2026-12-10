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

    public static function utiliser(array $cfg): void { self::$utilise = $cfg; }
    public static function configured(): bool { return true; }
    public static function liste(array $d): array
    {
        if (array_is_list($d)) { return array_values(array_filter($d, 'is_array')); }
        foreach (['data', 'items', 'tasks', 'checklists'] as $k) { if (isset($d[$k]) && is_array($d[$k])) { return self::liste($d[$k]); } }
        return [];
    }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array
    {
        self::$lus[] = [$m, $p, $b];
        if ($m !== 'GET') { self::$ecrits[] = [$m, $p, $b]; }
        foreach (self::$refuse as $motif => $code) {
            if (preg_match('#^' . $motif . '$#', $m . ' ' . $p)) { return ['code' => $code, 'data' => ['message' => 'refusé'], 'erreur' => 'HTTP ' . $code]; }
        }
        if ($m === 'GET') { return ['code' => 200, 'data' => self::$reponses[$p] ?? ['data' => []], 'erreur' => null]; }
        if ($m === 'POST' && $p === self::$muet) { return ['code' => 201, 'data' => null, 'erreur' => null]; }
        if ($m === 'POST') { return ['code' => 201, 'data' => ['data' => ['id' => self::$prochainId++]], 'erreur' => null]; }
        return ['code' => 204, 'data' => null, 'erreur' => null];
    }
    public static function remettre(): void { self::$lus = []; self::$ecrits = []; self::$refuse = []; self::$reponses = []; self::$prochainId = 100; self::$utilise = null; self::$muet = null; }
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

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

$cfg = ['base' => 'https://test.tfbuddy.invalide/api/v1', 'phone' => 'p', 'password' => 'm'];
$base = static function (): void {
    PanelApi::remettre();
    PanelApi::$reponses['/consultant/shops'] = ['data' => [['id' => 7], ['id' => 9]]];
    PanelApi::$reponses['/shops/7/employees'] = ['data' => [['id' => 31], ['id' => 32]]];
};

echo "essai, rapport\n";
$base();
// 100 section, 101 catégorie, 102 sous-catégorie, 103 tâche, 104 checklist ; la tâche est dans la checklist du consultant.
PanelApi::$reponses['/consultant/shops/7/checklists'] = ['data' => [['id' => 104, 'name' => 'Visite · Essai', 'tasks' => [['id' => 103]]]]];
$r = vtEssaiTest($cfg, null);
verifie('le compte de test est celui qu\'on a donné', (PanelApi::$utilise['base'] ?? '') === $cfg['base']);
verifie('invisible pour les employés', $r['visibleEmployes'] === false, json_encode($r['etapes']));
verifie('visible pour le consultant', $r['visibleConsultant'] === true);
verifie('essai conclu et nettoyé', $r['ok'] === true && $r['nettoye'] === true);
verifie('le premier magasin du consultant', in_array(['GET', '/employees/31/tasks', null], PanelApi::$lus, true) && in_array(['GET', '/shops/7/employees', null], PanelApi::$lus, true));
verifie('lit les tâches de chaque employé et du magasin', in_array(['GET', '/employees/32/tasks', null], PanelApi::$lus, true)
    && in_array(['GET', '/consultant/shops/7/tasks', null], PanelApi::$lus, true) && in_array(['GET', '/shops/7/tasks/103/eligible-employees', null], PanelApi::$lus, true));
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
$fin = array_slice($r['etapes'], -6);
verifie('les étapes finissent par les DELETE', count(array_filter($fin, static fn (array $e): bool => $e[1] === 'DELETE')) === 6 && $fin[5][3] === 204, json_encode($fin));
verifie('une étape : [quoi, méthode, chemin, code]', count($r['etapes'][0]) === 4 && is_int($r['etapes'][0][3]));

echo "visible pour les employés\n";
$base();
PanelApi::$reponses['/employees/32/tasks'] = ['data' => [['id' => 103, 'name' => 'Essai visite · sans fréquence']]];
$r = vtEssaiTest($cfg, 7);
verifie('visibleEmployes vrai', $r['visibleEmployes'] === true && $r['ok'] === true);
verifie('visibleConsultant faux quand les listes du consultant ne l\'ont pas', $r['visibleConsultant'] === false);
verifie('nettoyé quand même', $r['nettoye'] === true);

echo "le magasin demandé\n";
$base();
PanelApi::$reponses['/shops/9/employees'] = ['data' => [['id' => 51]]];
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
PanelApi::$reponses['/shops/7/employees'] = ['data' => []];
$r = vtEssaiTest($cfg, null);
verifie('sans employé : pas de conclusion, tout supprimé', $r['ok'] === false && $r['nettoye'] === true);

$base();
PanelApi::$muet = '/tasks';
$r = vtEssaiTest($cfg, null);
verifie('une création sans identifiant lisible : nettoye faux', $r['nettoye'] === false && $r['ok'] === false);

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
function oublierCache(): void { Db::exec('DELETE FROM ceo_app_setting WHERE k = ?', ['visitesTfbTaches']); }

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

echo "\n$ok ok, $ko KO\n";
exit($ko === 0 ? 0 : 1);
