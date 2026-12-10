#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * Porte du lot 2 des visites (10/12/2026) : sur l'environnement de TEST de TF Buddy, une tâche sans fréquence, rangée dans
 * une checklist « Visite · … » sans poste de travail, devient-elle visible des employés du magasin ?
 *
 * Le script se connecte avec le compte de test (clés erp_cles `{préfixe}base`, `{préfixe}phone`, `{préfixe}password`,
 * préfixe `pil_tfbuddy_test_` par défaut) par PanelApi::utiliser() : ni le compte ni le jeton de production en cache ne
 * servent. Il choisit un magasin (le premier de /consultant/shops, ou --shop=), lit ses employés, crée une section, une
 * catégorie, une sous-catégorie « Visites (essai) », une tâche « Essai visite · sans fréquence » (frequency null, photo
 * demandée), une checklist « Visite · Essai » sans poste, y range la tâche ; relit /employees/{e}/tasks de chaque
 * employé, /consultant/shops/{s}/tasks, /consultant/shops/{s}/checklists et /shops/{s}/tasks/{t}/eligible-employees (ces
 * deux-là avec `?date=` du jour, requis par le contrat) ; puis supprime tout, dans l'ordre inverse : une suppression compte
 * faite si TF Buddy répond 2xx avec un `message` qui n'est ni "", ni "0", ni "false" (vtSupprime). Rien n'est écrit en production : une base égale à celle de production est
 * refusée.
 *
 *   php consultant/bin/visites_tfb_test.php [--shop=ID] [--cles=préfixe_] [--rapport=chemin.json] [--racine=/var/www/…]
 *
 * La sortie standard ne porte qu'un résumé (le dépôt est public, ses journaux d'actions aussi) : jamais un identifiant,
 * un jeton ni un numéro de téléphone ; le détail des appels (sans les identifiants) va à --rapport.
 *
 * Sortie : 0 invisible pour les employés (la visite peut y ranger ses tâches) ; 3 visible pour les employés (arrêt du
 * lot) ; 2 rien de conclu (clés absentes, base de production, magasin ou employés introuvables, refus du panel).
 */

const VT_TACHE = 'Essai visite · sans fréquence';
const VT_CHECKLIST = 'Visite · Essai';
const VT_STRUCTURE = 'Visites (essai)';
const VT_PREFIXE = 'pil_tfbuddy_test_';

/** Les trois noms de clés du compte de test. */
function vtNomsCles(?string $prefixe): array
{
    $p = ($prefixe === null || $prefixe === '') ? VT_PREFIXE : $prefixe;
    return [$p . 'base', $p . 'phone', $p . 'password'];
}

/** Vrai si $base est une adresse web qui n'est PAS celle de production (même hôte, casse et port exclus). */
function vtBaseSure(string $base, string $production): bool
{
    $h = strtolower((string) parse_url($base, PHP_URL_HOST));
    $hp = strtolower((string) parse_url($production, PHP_URL_HOST));
    return $h !== '' && $h !== $hp && $h !== 'atelierby.tfbuddy.com';
}

/** Parmi l'inventaire des clés, les NOMS (jamais les valeurs) qui ressemblent à un compte de test de TF Buddy. */
function vtCandidates(array $inventaire): array
{
    $o = [];
    foreach ($inventaire as $l) {
        $n = (string) ($l['cle'] ?? '');
        if ($n !== '' && (stripos($n, 'test') !== false || stripos($n, 'tfbuddy') !== false)) { $o[] = $n; }
    }
    return $o;
}

/**
 * L'identifiant d'une ressource créée, quelle que soit l'enveloppe de la réponse. Le contrat de TF Buddy (POST /tasks,
 * …/checklists, …/structure/…) répond 201 {status, message, inserted_id} : `inserted_id` d'abord.
 */
function vtId(mixed $corps): int
{
    if (!is_array($corps)) { return 0; }
    foreach ([$corps['inserted_id'] ?? null, $corps['data']['inserted_id'] ?? null, $corps['data']['id'] ?? null, $corps['id'] ?? null,
              $corps['data']['data']['id'] ?? null] as $v) {
        if (is_numeric($v) && (int) $v > 0) { return (int) $v; }
    }
    return 0;
}

/**
 * Une suppression faite : 2xx, et le `message` du contrat (« Deletion attempted » : le vrai/faux du dépôt de TF Buddy) n'est
 * ni "", ni "0", ni "false" — ces trois-là disent que rien n'a été supprimé. Une réponse sans `message` (204) compte faite.
 */
function vtSupprime(array $x): bool
{
    if ((int) $x['code'] < 200 || (int) $x['code'] >= 300) { return false; }
    $d = is_array($x['data'] ?? null) ? $x['data'] : [];
    if (!array_key_exists('message', $d)) { return true; }
    $m = $d['message'];
    if (is_bool($m)) { return $m; }
    return !in_array(strtolower(trim((string) $m)), ['', '0', 'false'], true);
}

/** Vrai si $corps contient, à n'importe quelle profondeur, un nœud dont l'id (ou task_id) est $id et dont le nom, s'il en a un, est $nom. */
function vtContient(mixed $corps, int $id, string $nom, array $cles = ['id', 'task_id']): bool
{
    if (!is_array($corps)) { return false; }
    foreach ($cles as $c) {
        if (isset($corps[$c]) && is_numeric($corps[$c]) && (int) $corps[$c] === $id) {
            $n = $corps['name'] ?? null;
            if (!is_string($n) || trim($n) === $nom) { return true; }
        }
    }
    foreach ($corps as $v) { if (is_array($v) && vtContient($v, $id, $nom, $cles)) { return true; } }
    return false;
}

/**
 * L'essai. `$cfg` = ['base', 'phone', 'password'] du compte de TEST ; `$shop` = le magasin voulu, null = le premier.
 * Rend ['ok' (l'essai a conclu), 'visibleEmployes', 'visibleConsultant', 'etapes' => [[quoi, méthode, chemin, code]…],
 * 'nettoye' (tout ce qui a été créé est supprimé), 'magasin' ?int, 'eligibles' ?int].
 */
function vtEssaiTest(array $cfg, ?int $shop): array
{
    $r = ['ok' => false, 'visibleEmployes' => false, 'visibleConsultant' => false, 'etapes' => [], 'nettoye' => true, 'magasin' => null, 'eligibles' => null];
    PanelApi::utiliser($cfg);
    $appel = static function (string $quoi, string $methode, string $chemin, ?array $corps = null) use (&$r): array {
        $x = PanelApi::requete($methode, $chemin, $corps);
        $r['etapes'][] = [$quoi, $methode, $chemin, (int) $x['code']];
        return $x;
    };
    $reussi = static fn (array $x): bool => $x['code'] >= 200 && $x['code'] < 300;

    // 1. le magasin et ses employés
    $x = $appel('magasins du consultant', 'GET', '/consultant/shops');
    if (!$reussi($x)) { return $r; }
    $ids = [];
    foreach (PanelApi::liste(is_array($x['data']) ? $x['data'] : []) as $s) { if ((int) ($s['id'] ?? 0) > 0) { $ids[] = (int) $s['id']; } }
    $s = $shop === null ? ($ids[0] ?? 0) : (in_array($shop, $ids, true) ? $shop : 0);
    if ($s <= 0) { return $r; }
    $r['magasin'] = $s;
    $x = $appel('employés du magasin', 'GET', '/shops/' . $s . '/employees');
    if (!$reussi($x)) { return $r; }
    $emps = [];
    foreach (PanelApi::liste(is_array($x['data']) ? $x['data'] : []) as $e) { if ((int) ($e['id'] ?? 0) > 0) { $emps[] = (int) $e['id']; } }
    if ($emps === []) { return $r; }

    // 2. la création, dans l'ordre ; $faits garde de quoi tout défaire à l'envers
    $faits = [];
    $creer = static function (string $quoi, string $chemin, array $corps, string $defaire) use ($appel, $reussi, &$faits, &$r): int {
        $x = $appel($quoi, 'POST', $chemin, $corps);
        if (!$reussi($x)) { return 0; }
        $id = vtId($x['data']);
        if ($id === 0) {
            // créé mais introuvable : impossible de le supprimer, il reste dans l'environnement de test
            $r['etapes'][] = [$quoi . ' : créé, identifiant illisible', 'POST', $chemin, (int) $x['code']];
            $r['nettoye'] = false;
        }
        if ($id > 0) { $faits[] = [$quoi, $defaire === '' ? '' : str_replace('{id}', (string) $id, $defaire)]; }
        return $id;
    };
    $st = '/operational-framework/structure';
    try {
        $sec = $cat = $sub = $tache = $cl = $lien = 0;
        do {
            if (!($sec = $creer('section', $st . '/sections', ['name' => VT_STRUCTURE], $st . '/sections/{id}'))) { break; }
            if (!($cat = $creer('catégorie', $st . '/sections/' . $sec . '/categories', ['name' => VT_STRUCTURE], $st . '/categories/{id}'))) { break; }
            if (!($sub = $creer('sous-catégorie', $st . '/categories/' . $cat . '/subcategories', ['name' => VT_STRUCTURE], $st . '/subcategories/{id}'))) { break; }
            if (!($tache = $creer('tâche', '/tasks', [
                'subcategory_id' => $sub, 'name' => VT_TACHE, 'description' => 'Essai du lot 2 des visites : à supprimer', 'priority' => 3,
                'frequency' => null, 'is_mandatory' => 0, 'requires_photo' => 1, 'is_active' => 1,
            ], '/tasks/{id}'))) { break; }
            if (!($cl = $creer('checklist', '/operational-framework/checklists', ['name' => VT_CHECKLIST, 'description' => 'Essai du lot 2 des visites : à supprimer'], '/operational-framework/checklists/{id}'))) { break; }
            // le lien se défait avant la checklist ; son identifiant est celui de la tâche, pas celui de la réponse
            $x = $appel('tâche dans la checklist', 'POST', '/operational-framework/checklists/' . $cl . '/tasks', ['task_id' => $tache, 'note' => 'essai']);
            if (!$reussi($x)) { break; }
            $faits[] = ['tâche dans la checklist', '/operational-framework/checklists/' . $cl . '/tasks/' . $tache];
            $lien = 1;
        } while (false);

        // 3. la lecture, si tout est en place
        if ($lien === 1) {
            $conclu = true;
            $jour = date('Y-m-d');
            foreach ($emps as $e) {
                $x = $appel('tâches de l\'employé', 'GET', '/employees/' . $e . '/tasks');
                if (!$reussi($x)) { $conclu = false; continue; }
                if (vtContient($x['data'], $tache, VT_TACHE)) { $r['visibleEmployes'] = true; }
            }
            $x = $appel('tâches du magasin (consultant)', 'GET', '/consultant/shops/' . $s . '/tasks');
            if ($reussi($x) && vtContient($x['data'], $tache, VT_TACHE)) { $r['visibleConsultant'] = true; }
            $x = $appel('checklists du magasin (consultant)', 'GET', '/consultant/shops/' . $s . '/checklists?date=' . $jour);
            if ($reussi($x) && (vtContient($x['data'], $cl, VT_CHECKLIST, ['id', 'checklist_id']) || vtContient($x['data'], $tache, VT_TACHE))) { $r['visibleConsultant'] = true; }
            $x = $appel('employés éligibles', 'GET', '/shops/' . $s . '/tasks/' . $tache . '/eligible-employees?date=' . $jour);
            // Le contrat : {task_id, date, employees: [...]}.
            if ($reussi($x)) {
                $d = is_array($x['data']) ? $x['data'] : [];
                $r['eligibles'] = count(is_array($d['employees'] ?? null) ? array_filter($d['employees'], 'is_array') : PanelApi::liste($d));
            }
            $r['ok'] = $conclu;
        }

    } finally {
        // 4. le nettoyage, à l'envers ; un refus (ou un « rien supprimé ») est noté, le reste est tenté quand même
        foreach (array_reverse($faits) as [$quoi, $chemin]) {
            $x = $appel('suppression : ' . $quoi, 'DELETE', $chemin);
            if (!vtSupprime($x)) {
                $r['nettoye'] = false;
                if ($reussi($x)) { $r['etapes'][] = ['suppression : ' . $quoi . ' — rien supprimé (message « ' . mb_substr((string) ($x['data']['message'] ?? ''), 0, 10) . ' »)', 'DELETE', $chemin, (int) $x['code']]; }
            }
        }
    }
    return $r;
}

if (defined('VT_TEST')) { return; }

/* ───────────── exécution ───────────── */

$racine = dirname(__DIR__, 2);
$rapportFichier = null; $prefixe = null; $shop = null;
foreach (array_slice($argv, 1) as $a) {
    if (str_starts_with($a, '--racine=')) { $racine = rtrim(substr($a, 9), '/'); }
    if (str_starts_with($a, '--rapport=')) { $rapportFichier = substr($a, 10); }
    if (str_starts_with($a, '--cles=')) { $prefixe = substr($a, 7); }
    if (str_starts_with($a, '--shop=') && ctype_digit(substr($a, 7)) && (int) substr($a, 7) > 0) { $shop = (int) substr($a, 7); }
}

if (!class_exists('Db', false)) { require $racine . '/shared/src/Db.php'; }
require_once $racine . '/shared/src/erp_cles.php';
if (!function_exists('setting')) { require $racine . '/shared/src/endpoints.php'; }
if (!class_exists('PanelApi', false)) { require $racine . '/shared/src/panel_api.php'; }
set_time_limit(0);

$dire = static function (string $m): void { fwrite(STDOUT, $m . "\n"); };
$rapport = ['debut' => date('c')];
$finir = static function (int $code) use (&$rapport, $rapportFichier, $dire): never {
    $rapport['fin'] = date('c');
    $rapport['sortie'] = $code;
    if ($rapportFichier !== null) {
        @file_put_contents($rapportFichier, json_encode($rapport, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $dire('rapport : ' . $rapportFichier);
    }
    exit($code);
};

[$cBase, $cPhone, $cPass] = vtNomsCles($prefixe);
$compte = ['base' => erpCle($cBase), 'phone' => erpCle($cPhone), 'password' => erpCle($cPass)];
if (in_array('', $compte, true)) {
    $dire('Compte de test de TF Buddy incomplet : clés attendues ' . $cBase . ', ' . $cPhone . ', ' . $cPass . ' (au moins une est vide ou absente).');
    $cand = vtCandidates(erpClesInventaire());
    $dire($cand ? 'Clés dont le nom évoque un compte de test (noms seuls) : ' . implode(', ', $cand) . ' — relancer avec « cles » = le préfixe voulu.' : 'Aucune clé dont le nom contienne « test » ou « tfbuddy ».');
    $finir(2);
}
$production = PanelApi::config()['base'];
if (!vtBaseSure($compte['base'], $production)) {
    $dire('La base de test est invalide ou est celle de production : rien n\'est lu ni écrit.');
    $finir(2);
}
$dire('Base de test : ' . $compte['base']);

$r = vtEssaiTest($compte, $shop);
$rapport['base'] = $compte['base'];
$rapport['resultat'] = $r;
$dire('magasin : ' . ($r['magasin'] ?? 'aucun') . ' · appels : ' . count($r['etapes']));
foreach ($r['etapes'] as [$quoi, $m, $ch, $code]) { if ($code < 200 || $code >= 300) { $dire('  refus ' . $code . ' : ' . $quoi); } }
$dire('conclu : ' . ($r['ok'] ? 'oui' : 'non') . ' · visible des employés : ' . ($r['visibleEmployes'] ? 'OUI' : 'non')
    . ' · visible du consultant : ' . ($r['visibleConsultant'] ? 'oui' : 'non') . ' · tout supprimé : ' . ($r['nettoye'] ? 'oui' : 'NON'));
if (!$r['nettoye']) { $dire('Attention : des éléments d\'essai restent dans l\'environnement de test (détail dans le rapport).'); }
$finir(!$r['ok'] ? 2 : ($r['visibleEmployes'] ? 3 : 0));
