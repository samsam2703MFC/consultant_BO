#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests des photos guides des tâches (src/ia_guides.php, 09/12/2026) — base SQLite en mémoire, l'écriture des images
 * et l'effacement des fichiers en doublure.
 *
 *   php consultant/bin/tests_ia_guides.php
 *
 * Un guide (une photo, des textes) se crée pour un sujet connu (un rayon, ou « tache:<nom> »), se modifie, se retire ;
 * un texte vide est écarté, un texte trop long refusé ; ce que reçoit l'IA : tous les textes, six photos au plus.
 */
ob_start();
$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

final class Db {
  static ?PDO $p = null;
  static function pdo(): PDO { if (!self::$p) { self::$p = new PDO('sqlite::memory:'); self::$p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); } return self::$p; }
  static function fx(string $q): string {
    $q = str_replace('INT AUTO_INCREMENT PRIMARY KEY', 'INTEGER PRIMARY KEY AUTOINCREMENT', $q);
    $q = (string) preg_replace('/,\s*(UNIQUE )?KEY \w+ \([^)]*\)/', '', $q);
    $q = str_replace(' COLLATE utf8mb4_bin', '', $q);   // la collation binaire de MySQL : SQLite compare déjà octet par octet
    return (string) preg_replace('/\)\s*ENGINE=.*$/s', ')', $q);
  }
  static function exec(string $q, array $a = []): int {
    $GLOBALS['SQL'][] = $q; $GLOBALS['SQLP'][] = [$q, $a];
    if (!empty($GLOBALS['ECHEC_UPDATE']) && str_starts_with($q, 'UPDATE con_cq_guide')) { throw new PDOException('panne d’essai'); }
    if (str_starts_with($q, 'UPDATE con_cq_guide')) { $GLOBALS['EVT'][] = 'UPDATE'; }
    $s = self::pdo()->prepare(self::fx($q)); $s->execute($a); return $s->rowCount();
  }
  static function rows(string $q, array $a = []): array { $GLOBALS['LECTURES'][] = $q; $s = self::pdo()->prepare($q); $s->execute($a); return $s->fetchAll(PDO::FETCH_ASSOC); }
  static function row(string $q, array $a = []): ?array { $r = self::rows($q, $a); return $r[0] ?? null; }
}
$GLOBALS['REGLAGES'] = [];
function setting(string $k, $d = null) { return $GLOBALS['REGLAGES'][$k] ?? $d; }
function body(): array { return $GLOBALS['BODY'] ?? []; }
function journalAdd(...$a): void { $GLOBALS['JOURNAL'][] = $a; }
/** La doublure de l'écriture d'image (src/plano_std.php) : garde le chemin demandé, écrit un petit fichier sous une racine d'essai. */
$GLOBALS['IA_GUIDE_RACINE'] = sys_get_temp_dir() . '/tests_ia_guides_' . getmypid();
register_shutdown_function(static fn () => exec('rm -rf ' . escapeshellarg($GLOBALS['IA_GUIDE_RACINE'])));
function psImage(string $data, string $rel): array
{
    $GLOBALS['IMAGES'][] = $rel;
    if (!str_starts_with($data, 'data:image/')) { return ['code' => 415, 'error' => 'format non accepté']; }
    $f = $GLOBALS['IA_GUIDE_RACINE'] . '/' . $rel . '.jpg';
    if (!is_dir(dirname($f))) { mkdir(dirname($f), 0777, true); }
    file_put_contents($f, 'jpeg');
    return ['chemin' => $rel . '.jpg'];
}
/** La doublure de la liste des tâches du panel (src/task_cadre.php) : null quand le panel ne répond pas. */
function tkLireListe(string $path): array { $GLOBALS['PANEL_APPELS'] = ($GLOBALS['PANEL_APPELS'] ?? 0) + 1; return [$GLOBALS['PANEL'] ?? null, null]; }
function tkNormTache(array $t): array { return ['id' => (int) $t['id'], 'nom' => (string) $t['name'], 'photo' => (bool) ($t['photo'] ?? false)]; }
function psAuteur(): string { return 'Sam'; }
/** La doublure de l'identité (src/acces.php) : le siège, sauf quand le test pose un magasin. */
function accesIdentite(): ?array { return array_key_exists('IDENTITE', $GLOBALS) ? $GLOBALS['IDENTITE'] : ['role' => 'siege']; }
$GLOBALS['EFFACES'] = [];
$GLOBALS['IA_GUIDE_EFFACER'] = static function (string $chemin): void { $GLOBALS['EFFACES'][] = $chemin; $GLOBALS['EVT'][] = 'efface:' . $chemin; };
require __DIR__ . '/../src/rayons_photos.php';
require __DIR__ . '/../../shared/src/anthropic.php';
require __DIR__ . '/../src/ia_assistant.php';
require __DIR__ . '/../src/ia_guides.php';

const IMG = 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQ';
const BONS = 'tache:Photo des bons de commande';
$appel = static function (callable $f, array $b, ...$args) { $GLOBALS['BODY'] = $b; http_response_code(200); $r = $f(...$args); return [$r, http_response_code()]; };
$creer = static fn (array $b) => $appel('wr_ia_guide_creer', $b);
$modifier = static fn (int $id, array $b) => $appel('wr_ia_guide_modifier', $b, $id);
$retirer = static fn (int $id) => $appel('wr_ia_guide_retirer', [], $id);

echo "Créer\n";
$GLOBALS['IMAGES'] = []; $GLOBALS['JOURNAL'] = [];
[$r, $c] = $creer(['sujet' => BONS, 'data' => IMG, 'textes' => ['A', '  ', 'B']]);
$g = iaGuidesPour(BONS);
verifie('un guide créé, rendu avec son id', ($r['ok'] ?? false) && $c === 200 && (int) ($r['id'] ?? 0) === (int) ($g[0]['id'] ?? -1), json_encode($r, JSON_UNESCAPED_UNICODE));
verifie('les textes vides écartés', ($g[0]['textes'] ?? null) === ['A', 'B'], json_encode($g, JSON_UNESCAPED_UNICODE));
verifie('la photo sous uploads/rayons/guides/', str_starts_with((string) ($GLOBALS['IMAGES'][0] ?? ''), 'uploads/rayons/guides/') && str_starts_with((string) $g[0]['photo'], 'uploads/rayons/guides/'));
verifie('la réponse rend les guides par sujet', isset(((array) $r['guides'])[BONS]) && ($r['envoyes'] ?? null) === 6 && ($r['texteMax'] ?? null) === 1000);
verifie('une entrée de journal', count($GLOBALS['JOURNAL']) === 1);
[$r, $c] = $creer(['sujet' => BONS, 'textes' => ['  ']]);
verifie('sans photo ni texte : 422', $c === 422 && isset($r['error']));
[$r, $c] = $creer(['sujet' => 'inconnu', 'textes' => ['x']]);
verifie('un sujet inconnu : 400', $c === 400);
[$r, $c] = $creer(['sujet' => '', 'textes' => ['x']]);
verifie('un sujet vide : 400', $c === 400);
$avant = count(iaGuidesPour(BONS));
[$r, $c] = $creer(['sujet' => BONS, 'textes' => [str_repeat('é', 1001)]]);
verifie('un texte de 1 001 caractères : 422, rien d’écrit', $c === 422 && count(iaGuidesPour(BONS)) === $avant);
[$r, $c] = $creer(['sujet' => BONS, 'data' => 'pas une image', 'textes' => ['x']]);
verifie('une image refusée : son code, rien d’écrit', $c === 415 && count(iaGuidesPour(BONS)) === $avant);
[$r, $c] = $creer(['sujet' => 'viennoiseries', 'textes' => ['Croissants alignés']]);
verifie('un rayon accepté comme sujet', $c === 200 && count(iaGuidesPour('viennoiseries')) === 1);

echo "Ordre\n";
$creer(['sujet' => 'tache:Ordre', 'textes' => ['1']]); $creer(['sujet' => 'tache:Ordre', 'textes' => ['2']]); $creer(['sujet' => 'tache:Ordre', 'textes' => ['3']]);
$o = iaGuidesPour('tache:Ordre');
verifie('ordre 1, 2, 3, rendus dans cet ordre', array_column($o, 'ordre') === [1, 2, 3] && array_map(fn ($x) => $x['textes'][0], $o) === ['1', '2', '3']);

echo "Modifier\n";
$id = (int) iaGuidesPour(BONS)[0]['id'];
$photo = (string) iaGuidesPour(BONS)[0]['photo'];
[$r, $c] = $modifier($id, ['textes' => ['C']]);
verifie('les textes remplacés', $c === 200 && iaGuidesPour(BONS)[0]['textes'] === ['C']);
[$r, $c] = $modifier($id, ['data' => IMG]);
verifie('la photo remplacée, l’ancienne effacée', $c === 200 && iaGuidesPour(BONS)[0]['photo'] !== $photo && in_array($photo, $GLOBALS['EFFACES'], true));
[$r, $c] = $modifier(99999, ['textes' => ['x']]);
verifie('un id inconnu : 404', $c === 404);
[$r, $c] = $modifier($id, ['textes' => [str_repeat('x', 1001)]]);
verifie('un texte trop long : 422, textes inchangés', $c === 422 && iaGuidesPour(BONS)[0]['textes'] === ['C']);
$sans = (int) iaGuidesPour('viennoiseries')[0]['id'];
[$r, $c] = $modifier($sans, ['textes' => ['', ' ']]);
verifie('plus de texte sur un guide sans photo : supprimé', $c === 200 && iaGuidesPour('viennoiseries') === []);
[$r, $c] = $modifier($id, ['textes' => []]);
verifie('plus de texte sur un guide avec photo : il reste', $c === 200 && iaGuidesPour(BONS)[0]['textes'] === []);

echo "Retirer\n";
$GLOBALS['JOURNAL'] = []; $photo = (string) iaGuidesPour(BONS)[0]['photo'];
[$r, $c] = $retirer($id);
verifie('le guide retiré, sa photo effacée', $c === 200 && iaGuidesPour(BONS) === [] && in_array($photo, $GLOBALS['EFFACES'], true));
verifie('une entrée de journal', count($GLOBALS['JOURNAL']) === 1);
[$r, $c] = $retirer($id);
verifie('un id inconnu : 404', $c === 404);

echo "Clé\n";
$s = 'tache:Photo d’« accueil » été';
$creer(['sujet' => $s, 'textes' => ['x']]);
verifie('un nom avec accents et guillemets se relit', count(iaGuidesPour($s)) === 1 && isset(((array) ep_ia_guides()['guides'])[$s]));

echo "Ce que reçoit l'IA\n";
verifie('sans guide : rien', iaGuidesRegles('tache:Rien') === ['textes' => '', 'refs' => []]);
for ($i = 1; $i <= 8; $i++) { $creer(['sujet' => 'tache:Huit', 'data' => IMG, 'textes' => ['vu ' . $i, 'et ' . $i]]); }
$creer(['sujet' => 'tache:Huit', 'textes' => ['sans photo']]);
$R = iaGuidesRegles('tache:Huit');
verifie('six photos au plus', count($R['refs']) === 6, (string) count($R['refs']));
verifie('chaque photo annoncée avec ses textes', str_contains($R['refs'][0]['lib'], 'GUIDE 1') && str_contains($R['refs'][0]['lib'], 'vu 1 ; et 1')
    && str_ends_with($R['refs'][0]['chemin'], (string) iaGuidesPour('tache:Huit')[0]['photo']), json_encode($R['refs'][0], JSON_UNESCAPED_UNICODE));
verifie('tous les textes, dans l’ordre, celui du guide sans photo compris', str_starts_with($R['textes'], 'Ce que la photo doit montrer (consultant) :')
    && str_contains($R['textes'], "- vu 1\n- et 1\n- vu 2") && str_contains($R['textes'], '- vu 8') && str_ends_with($R['textes'], '- sans photo'), $R['textes']);
$creer(['sujet' => 'tache:Textes', 'textes' => ['seul']]);
verifie('un guide sans photo : ses textes, aucune image', iaGuidesRegles('tache:Textes')['refs'] === [] && str_contains(iaGuidesRegles('tache:Textes')['textes'], '- seul'));

echo "Sujets\n";
verifie('le comptoir de l’après-midi a la clé de son rayon',
    iaTypeTache('Photo du comptoir après-midi - Pâtisseries')['cle'] === iaTypeTache('Photo du comptoir - Pâtisseries')['cle']);
$GLOBALS['REGLAGES']['iaTachesConnues'] = ['le' => time(), 'v' => [12 => ['nom' => 'Photo des bons', 'photo' => true],
    13 => ['nom' => 'Nettoyage', 'photo' => false], 14 => ['nom' => 'Photo du comptoir - Tartes', 'photo' => true]]];
$cles = array_column(ep_ia_analyses()['sujets'], 'n', 'cle');
verifie('une tâche à photo pas encore évaluée : proposée, 0 photo', array_key_exists('tache:Photo des bons', $cles) && $cles['tache:Photo des bons'] === 0, json_encode($cles, JSON_UNESCAPED_UNICODE));
verifie('une tâche sans photo : absente', !array_key_exists('tache:Nettoyage', $cles));
verifie('une photo de comptoir : par son rayon seul', !array_key_exists('tache:Photo du comptoir - Tartes', $cles) && array_key_exists('tartes', $cles));

echo "Revue finale\n";
$creation = implode("\n", array_filter($GLOBALS['SQL'], fn ($q) => str_contains($q, 'CREATE TABLE IF NOT EXISTS con_cq_guide')));
verifie('le sujet comparé octet par octet (ni la casse ni les accents ne fusionnent deux tâches)', str_contains($creation, 'sujet VARCHAR(200) COLLATE utf8mb4_bin NOT NULL'), $creation);
$creer(['sujet' => 'tache:Détail', 'data' => IMG, 'textes' => ['un', 'deux']]);
$GLOBALS['IDENTITE'] = ['role' => 'franchise', 'shops' => ['4']];
verifie('une session de magasin ne reçoit pas les guides', iaGuidesDetail('Détail') === []);
$GLOBALS['IDENTITE'] = null;
verifie('sans identité : rien', iaGuidesDetail('Détail') === []);
unset($GLOBALS['IDENTITE']);
$d = iaGuidesDetail('Détail');
verifie('le siège les reçoit : photo et textes', count($d) === 1 && $d[0]['textes'] === ['un', 'deux'] && str_starts_with((string) $d[0]['photo'], 'uploads/rayons/guides/') && array_keys($d[0]) === ['photo', 'textes'], json_encode($d, JSON_UNESCAPED_UNICODE));

echo "Petits défauts (10/12/2026)\n";
// 1. Un fichier de guide manquant (ou trop lourd pour l'IA) ne prend pas une des six places.
for ($i = 1; $i <= 7; $i++) { $creer(['sujet' => 'tache:Fichiers', 'data' => IMG, 'textes' => ['f' . $i]]); }
$l = iaGuidesPour('tache:Fichiers');
unlink($GLOBALS['IA_GUIDE_RACINE'] . '/' . $l[0]['photo']);
$R = iaGuidesRegles('tache:Fichiers');
$libs = implode(' | ', array_column($R['refs'], 'lib'));
verifie('un fichier manquant ne prend pas de place : six photos quand même, la 7e comprise',
    count($R['refs']) === 6 && !str_contains($libs, 'f1') && str_contains($R['refs'][5]['lib'], 'f7') && str_contains($R['refs'][0]['lib'], 'GUIDE 1 ') && str_contains($R['refs'][0]['lib'], 'f2'), $libs);
verifie('ses textes restent envoyés', str_contains($R['textes'], '- f1'));
$h = fopen($GLOBALS['IA_GUIDE_RACINE'] . '/' . $l[1]['photo'], 'r+'); ftruncate($h, 5 * 1024 * 1024 + 1); fclose($h);
$R = iaGuidesRegles('tache:Fichiers');
verifie('un fichier de plus de 5 Mo non plus', count($R['refs']) === 5 && !str_contains(implode(' ', array_column($R['refs'], 'lib')), 'f2'));

// 2. Un champ « textes » mal formé : 422, rien d'écrit ni d'effacé.
$avant = count(iaGuidesPour(BONS));
[$r, $c] = $creer(['sujet' => BONS, 'textes' => 'pas une liste']);
verifie('créer avec des textes qui ne sont pas une liste : 422', $c === 422 && count(iaGuidesPour(BONS)) === $avant, json_encode([$r, $c], JSON_UNESCAPED_UNICODE));
[$r, $c] = $creer(['sujet' => BONS, 'textes' => [['x']]]);
verifie('créer avec un texte qui n’est pas un texte : 422', $c === 422 && count(iaGuidesPour(BONS)) === $avant);
$creer(['sujet' => 'tache:Forme', 'textes' => ['garde-moi']]);
$idf = (int) iaGuidesPour('tache:Forme')[0]['id'];
foreach (['une chaîne' => 'texte', 'null' => null, 'un objet' => ['a' => 'x'], 'un nombre' => 3] as $quoi => $v) {
    [$r, $c] = $modifier($idf, ['textes' => $v]);
    verifie("modifier avec des textes en $quoi : 422, textes inchangés", $c === 422 && (iaGuidesPour('tache:Forme')[0]['textes'] ?? null) === ['garde-moi'], json_encode([$r, $c], JSON_UNESCAPED_UNICODE));
}

// 3. Un nom de tâche trop long pour la colonne : 422, pas une erreur 500.
[$r, $c] = $creer(['sujet' => 'tache:' . str_repeat('é', 194), 'textes' => ['x']]);
verifie('un sujet de 200 caractères : accepté', $c === 200, json_encode([$r, $c], JSON_UNESCAPED_UNICODE));
[$r, $c] = $creer(['sujet' => 'tache:' . str_repeat('é', 195), 'textes' => ['x']]);
verifie('un sujet de 201 caractères : 422, rien d’écrit', $c === 422 && isset($r['error']) && iaGuidesPour('tache:' . str_repeat('é', 195)) === []);

// 4. Remplacer la photo : l'ancienne n'est effacée qu'une fois la ligne enregistrée.
$creer(['sujet' => 'tache:Remplacer', 'data' => IMG, 'textes' => ['r']]);
$gr = iaGuidesPour('tache:Remplacer')[0];
$GLOBALS['EVT'] = []; $GLOBALS['ECHEC_UPDATE'] = true; $GLOBALS['IMAGES'] = [];
try { $modifier((int) $gr['id'], ['data' => IMG]); } catch (Throwable $e) { /* la panne remonte au routeur (500) */ }
$GLOBALS['ECHEC_UPDATE'] = false;
$neuve = (string) ($GLOBALS['IMAGES'][0] ?? '') . '.jpg';
verifie('une panne à l’enregistrement : l’ancienne photo reste, la nouvelle est effacée',
    !in_array('efface:' . $gr['photo'], $GLOBALS['EVT'], true) && in_array('efface:' . $neuve, $GLOBALS['EVT'], true) && iaGuidesPour('tache:Remplacer')[0]['photo'] === $gr['photo'], json_encode($GLOBALS['EVT'], JSON_UNESCAPED_UNICODE));
$GLOBALS['EVT'] = [];
$modifier((int) $gr['id'], ['data' => IMG]);
verifie('sans panne : l’ancienne effacée après l’UPDATE', $GLOBALS['EVT'] === ['UPDATE', 'efface:' . $gr['photo']], json_encode($GLOBALS['EVT'], JSON_UNESCAPED_UNICODE));

// 5. Une seule lecture des guides par appel (le détail de la tâche puis ce que reçoit l'IA).
$GLOBALS['LECTURES'] = [];
iaGuidesDetail('Détail');
iaGuidesRegles(iaTypeTache('Détail')['cle']);
$n = count(array_filter($GLOBALS['LECTURES'], fn ($q) => str_contains($q, 'FROM con_cq_guide WHERE sujet')));
verifie('les guides d’un sujet lus une fois pour le détail et l’IA', $n === 1, (string) $n);
$creer(['sujet' => 'tache:Détail', 'textes' => ['trois']]);
verifie('relus après une écriture', count(iaGuidesPour('tache:Détail')) === 2 && count(iaGuidesDetail('Détail')) === 2);

// 6. Le panel injoignable : la dernière liste connue reste, et il n'est redemandé qu'au bout de dix minutes.
$GLOBALS['REGLAGES']['iaTachesConnues'] = ['le' => time() - 7200, 'v' => [5 => ['nom' => 'Ancienne', 'photo' => true]]];
$GLOBALS['PANEL'] = null; $GLOBALS['PANEL_APPELS'] = 0; $GLOBALS['SQLP'] = [];
$v = iaTachesConnues();
verifie('panel injoignable : la dernière liste connue', isset($v[5]) && $v[5]['nom'] === 'Ancienne', json_encode($v, JSON_UNESCAPED_UNICODE));
$ecrit = null;
foreach ($GLOBALS['SQLP'] as [$q, $a]) { if (str_contains($q, 'ceo_app_setting') && ($a[0] ?? '') === 'iaTachesConnues') { $ecrit = json_decode((string) $a[1], true); } }
verifie('l’échec est gardé, avec la liste', is_array($ecrit) && isset($ecrit['v'][5]), json_encode($ecrit, JSON_UNESCAPED_UNICODE));
$GLOBALS['REGLAGES']['iaTachesConnues'] = $ecrit;
iaTachesConnues();
verifie('ouvert de nouveau : le panel pas redemandé', $GLOBALS['PANEL_APPELS'] === 1, (string) $GLOBALS['PANEL_APPELS']);
$GLOBALS['REGLAGES']['iaTachesConnues']['le'] = (int) ($ecrit['le'] ?? 0) - 601;
$GLOBALS['PANEL'] = [['id' => 7, 'name' => 'Nouvelle', 'photo' => true]];
$v = iaTachesConnues();
verifie('dix minutes après : redemandé, la nouvelle liste', $GLOBALS['PANEL_APPELS'] === 2 && isset($v[7]) && !isset($v[5]), json_encode($v, JSON_UNESCAPED_UNICODE));

ob_end_flush();
echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
