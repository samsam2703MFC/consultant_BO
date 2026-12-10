#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Le rapport automatique des visites (lot 3, 10/12/2026) : l'accord, la visite figée, les tranches d'audio reçues.
 *
 *   php consultant/bin/tests_visites_rapport_auto.php
 *
 * Ce qui doit rester vrai : une visite d'un type `rapportAuto` le garde, figé à sa création ; rien ne s'enregistre sans
 * accord ; l'accord rejoué garde sa première heure ; une tranche envoyée deux fois ne fait qu'un fichier ; un segment
 * illisible ou une tranche trop lourde sont refusés ; une visite sans rapport automatique se lit comme avant.
 */

// En ligne de commande, http_response_code() ne pose le code que si aucune sortie n'est encore partie : on retient donc
// toute la sortie du banc (elle sort à la fin) pour pouvoir relire les codes des refus.
ob_start();
// Le seul avertissement avalé est celui de http_response_code() ; tout autre avertissement reste visible.
set_error_handler(static fn (int $n, string $m): bool => str_contains($m, 'http_response_code'), E_WARNING);

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

// --- doublures : une base SQLite, le corps de la requête, le journal, aucun envoi (celles de tests_visites_types.php) ---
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
        $q = (string) preg_replace('/ AFTER \w+/', '', $q);
        if (str_contains($q, ' ON DUPLICATE KEY UPDATE value = VALUES(value)')) { $q = str_replace(['INSERT INTO', ' ON DUPLICATE KEY UPDATE value = VALUES(value)'], ['INSERT OR REPLACE INTO', ''], $q); }
        if (str_contains($q, ' ON DUPLICATE KEY UPDATE value = value')) { $q = str_replace(['INSERT INTO', ' ON DUPLICATE KEY UPDATE value = value'], ['INSERT OR IGNORE INTO', ''], $q); }
        return (string) preg_replace('/\)\s*ENGINE=.*$/s', ')', $q);
    }
    public static function exec(string $q, array $a = []): int { $s = self::pdo()->prepare(self::fx($q)); $s->execute($a); return $s->rowCount(); }
    public static function rows(string $q, array $a = []): array { $s = self::pdo()->prepare($q); $s->execute($a); return $s->fetchAll(PDO::FETCH_ASSOC); }
    public static function row(string $q, array $a = []): ?array { $r = self::rows($q, $a); return $r[0] ?? null; }
}
function body(): array { return $GLOBALS['corps'] ?? []; }
function setting(string $k, mixed $d = null): mixed
{
    $r = Db::row('SELECT value FROM ceo_app_setting WHERE k = ?', [$k]);
    return $r === null ? $d : json_decode((string) $r['value'], true);
}
$JOURNAL = [];
function journalAdd(string $actor, string $kind, ?string $project, string $message): void { $GLOBALS['JOURNAL'][] = $message; }
// Le suivi n'est pas chargé : un changement de type de la visite (vcApresChangement) n'envoie rien.
function suApresChangement(array $avant, array $apres): ?array { return null; }
function ep_stores(): array { return [['id' => 's1', 'nom' => 'Atelier - Test', 'status' => 'Ouvert', 'zone' => 'Bruxelles']]; }
function ep_consultants(): array { return []; }
function rapBaseUrl(): string { return 'https://cockpit.test'; }

require __DIR__ . '/../src/visites.php';
require __DIR__ . '/../src/visites_questions.php';
require __DIR__ . '/../src/visites_cadre.php';
Db::exec('CREATE TABLE ceo_app_setting (k TEXT PRIMARY KEY, value TEXT)');
ensureVisites();

// Le dossier de l'audio : un dossier temporaire, par le réglage `visitesAudioDossier`.
$DOSSIER = sys_get_temp_dir() . '/tests_visites_audio_' . bin2hex(random_bytes(4));
viSettingSet('visitesAudioDossier', $DOSSIER);
register_shutdown_function(static function () use ($DOSSIER): void {
    if (!is_dir($DOSSIER)) { return; }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($DOSSIER, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) { $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); }
    @rmdir($DOSSIER);
});

/** Aides du banc : les types tels que l'écran les renvoie, POST et PUT d'une visite, la ligne lue, les routes de l'audio. */
function tousLesTypes(array $changes): array
{
    $out = [];
    foreach (vcTypes() as $t) {
        $out[] = array_merge(array_intersect_key($t, array_flip(['code', 'nom', 'duree', 'profil', 'actif', 'dynamique', 'annoncee', 'mode', 'rapportAuto', 'checklist', 'taches'])), $changes[$t['code']] ?? []);
    }
    return $out;
}
function envoie(array $types): array { http_response_code(200); $GLOBALS['corps'] = ['types' => $types]; return wr_visites_cadre_put(); }
function postVisite(array $b): array { http_response_code(200); $GLOBALS['corps'] = $b + ['shop' => 's1', 'prevu_le' => '2026-12-20']; return wr_visites_post(); }
function putVisite(int $id, array $b): array { http_response_code(200); $GLOBALS['corps'] = $b; return wr_visites_put((string) $id); }
function brute(int $id): array { return Db::row('SELECT * FROM con_visite WHERE id = ?', [$id]); }
function ligne(int $id): array { return viVisiteLigne(brute($id)); }
function accord(int $id, array $b): array { http_response_code(200); $GLOBALS['corps'] = $b; return wr_visites_accord((string) $id); }
function tranche(int $id, string $segment, string $index, string $corps, string $type = 'audio/webm'): array
{
    http_response_code(200); $_GET = ['segment' => $segment, 'index' => $index];
    $r = wr_visites_audio_post((string) $id, $corps, $type);
    $_GET = [];
    return $r;
}
function fichiers(int $id): array { $d = $GLOBALS['DOSSIER'] . '/' . $id; return is_dir($d) ? array_values(array_diff(scandir($d) ?: [], ['.', '..'])) : []; }

echo "Le rapport automatique est figé à la création\n";
envoie(tousLesTypes(['bilan' => ['rapportAuto' => true]]));
verifie('le type bilan a le rapport automatique', vcType('bilan')['rapportAuto'] === true);
$auto = (int) postVisite(['type' => 'bilan'])['visite']['id'];
verifie('figée à la création : rapport_auto = 1', (int) brute($auto)['rapport_auto'] === 1);
verifie('la ligne le dit', ligne($auto)['rapportAuto'] === true);
putVisite($auto, ['type' => 'reguliere']);
verifie('changer le type de la visite ne le change pas', (int) brute($auto)['rapport_auto'] === 1 && ligne($auto)['type'] === 'reguliere');
envoie(tousLesTypes(['bilan' => ['rapportAuto' => false]]));
verifie('changer le type de visite ensuite ne le change pas', (int) brute($auto)['rapport_auto'] === 1);
envoie(tousLesTypes(['bilan' => ['rapportAuto' => true]]));
$sans = (int) postVisite(['type' => 'reguliere'])['visite']['id'];
verifie('une visite d’un type sans rapport automatique : 0', (int) brute($sans)['rapport_auto'] === 0);

echo "L'accord est requis\n";
$r = tranche($auto, 's1', '0', 'son');
verifie('une tranche sans accord : 409', http_response_code() === 409, json_encode($r));
verifie('… aucun fichier', fichiers($auto) === []);
$r = accord($auto, ['par' => '']);
verifie('un accord sans nom : 422', http_response_code() === 422 && brute($auto)['enreg_accord_le'] === null);
$r = accord($auto, ['par' => '   ']);
verifie('un accord de blancs : 422', http_response_code() === 422);
$r = accord($sans, ['par' => 'Franchisé A']);
verifie('un accord sur une visite sans rapport automatique : 422', http_response_code() === 422 && brute($sans)['enreg_accord_le'] === null);
http_response_code(200); $GLOBALS['corps'] = ['par' => 'X'];
$r = wr_visites_accord('99999');
verifie('un accord sur une visite inconnue : 404', http_response_code() === 404);
http_response_code(200); $r = wr_visites_audio_fichier((string) $auto);
verifie('un fichier sans accord : 409', http_response_code() === 409);
http_response_code(200); $GLOBALS['corps'] = ['segments' => ['s1' => 3]]; $r = wr_visites_audio_fin((string) $auto);
verifie('une fin sans accord : 409', http_response_code() === 409);

echo "L'accord est gardé\n";
$r = accord($auto, ['par' => 'Franchisé A']);
$b = brute($auto);
verifie('accord : 200, par gardé', http_response_code() === 200 && $b['enreg_accord_par'] === 'Franchisé A', json_encode($r));
verifie('… l’heure posée', is_string($b['enreg_accord_le']) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $b['enreg_accord_le']) === 1);
verifie('… la réponse porte la visite et son accord', ($r['visite']['enreg']['accordPar'] ?? null) === 'Franchisé A' && ($r['visite']['enreg']['accordLe'] ?? null) === $b['enreg_accord_le']);
// Une heure plus tôt : le rejeu, une heure plus tard, ne la change pas.
$premiere = date('Y-m-d H:i:s', time() - 3600);
Db::exec('UPDATE con_visite SET enreg_accord_le = ? WHERE id = ?', [$premiere, $auto]);
$r = accord($auto, ['par' => 'Franchisé A']);
verifie('accord rejoué : 200, la première heure reste', http_response_code() === 200 && brute($auto)['enreg_accord_le'] === $premiere);
verifie('l’accord est journalisé une fois', count(array_filter($JOURNAL, static fn ($m) => str_contains($m, 'accord'))) === 1, json_encode($JOURNAL));

echo "Une tranche rejouée ne fait qu'un fichier\n";
$r1 = tranche($auto, 's1', '3', 'tranche trois');
$c1 = http_response_code();
$r2 = tranche($auto, 's1', '3', 'autre contenu');
$c2 = http_response_code();
verifie('deux réponses 200', $c1 === 200 && $c2 === 200, json_encode([$r1, $r2]));
verifie('un seul fichier s1-00003.webm', fichiers($auto) === ['s1-00003.webm'], json_encode(fichiers($auto)));
verifie('… pas réécrit', file_get_contents($DOSSIER . '/' . $auto . '/s1-00003.webm') === 'tranche trois');
verifie('… le second envoi se dit déjà reçu', !empty($r2['deja']));
$t = Db::row('SELECT * FROM con_visite_transcription WHERE visite_id = ?', [$auto]);
verifie('statut enregistrement, dernière tranche datée', ($t['statut'] ?? null) === 'enregistrement' && !empty($t['derniere_tranche_le']));
verifie('le dossier est fermé aux autres (0700)', (fileperms($DOSSIER . '/' . $auto) & 0777) === 0700, decoct(fileperms($DOSSIER . '/' . $auto) & 0777));
tranche($auto, 's1', '4', 'tranche quatre', 'audio/ogg;codecs=opus');
verifie('une tranche ogg (type avec paramètre) : s1-00004.ogg', in_array('s1-00004.ogg', fichiers($auto), true));
verifie('la ligne compte les tranches reçues', ligne($auto)['enreg']['tranches'] === 2 && ligne($auto)['enreg']['statut'] === 'enregistrement');

echo "Un segment illisible ou une tranche trop lourde sont refusés\n";
$r = tranche($auto, '../x', '5', 'x');
verifie('segment=../x : 422', http_response_code() === 422, json_encode($r));
$r = tranche($auto, 'S1', '5', 'x');
verifie('segment en majuscules : 422', http_response_code() === 422);
$r = tranche($auto, 's1', 'abc', 'x');
verifie('index illisible : 422', http_response_code() === 422);
$r = tranche($auto, 's1', '6', str_repeat('a', 6 * 1048576));
verifie('corps de 6 Mo : 413', http_response_code() === 413, json_encode($r));
$r = tranche($auto, 's1', '7', 'x', 'text/plain');
verifie('un type qui n’est pas du son : 415', http_response_code() === 415);
$r = tranche($auto, 's1', '8', '');
verifie('une tranche vide : 422', http_response_code() === 422);
verifie('rien d’écrit par les refus', count(fichiers($auto)) === 2, json_encode(fichiers($auto)));
verifie('vaSegmentValide', vaSegmentValide('s1') && vaSegmentValide('f1') && vaSegmentValide(str_repeat('a', 16)) && !vaSegmentValide(str_repeat('a', 17)) && !vaSegmentValide('') && !vaSegmentValide('a-b') && !vaSegmentValide("s1\n"));

echo "La fin de l'enregistrement\n";
http_response_code(200); $GLOBALS['corps'] = ['segments' => ['s1' => 63, 's2' => 6]];
$r = wr_visites_audio_fin((string) $auto);
$t = Db::row('SELECT * FROM con_visite_transcription WHERE visite_id = ?', [$auto]);
verifie('fin : les segments attendus sont gardés', http_response_code() === 200 && json_decode((string) $t['segments_attendus'], true) === ['s1' => 63, 's2' => 6], json_encode($r));
http_response_code(200); $GLOBALS['corps'] = ['segments' => ['../x' => 2]]; wr_visites_audio_fin((string) $auto);
verifie('fin : un segment illisible, 422', http_response_code() === 422);
http_response_code(200); $GLOBALS['corps'] = ['segments' => []]; wr_visites_audio_fin((string) $auto);
verifie('fin : sans segment, 422', http_response_code() === 422);

echo "Le fichier déposé\n";
$tmp = tempnam(sys_get_temp_dir(), 'va');
file_put_contents($tmp, 'enregistrement entier');
$g = vaGarderFichier($auto, $tmp, 'audio/mpeg', 'visite.mp3', false);
$t = Db::row('SELECT * FROM con_visite_transcription WHERE visite_id = ?', [$auto]);
verifie('un fichier déposé : f1-00000.mp3, statut à transcrire', $g !== null && in_array('f1-00000.mp3', fichiers($auto), true) && $t['statut'] === 'a_transcrire', json_encode([$g, fichiers($auto)]));
@unlink($tmp);

echo "Sans rapport automatique, rien ne change\n";
$l = ligne($sans);
verifie('rapportAuto : false', $l['rapportAuto'] === false);
verifie('enreg.accordLe : null', array_key_exists('enreg', $l) && $l['enreg']['accordLe'] === null && $l['enreg']['accordPar'] === null);
verifie('ni statut ni tranche', $l['enreg']['statut'] === null && $l['enreg']['tranches'] === 0);
verifie('aucun dossier créé pour elle', !is_dir($DOSSIER . '/' . $sans));
verifie('vaDossier crée le dossier', is_dir(vaDossier(4242)) && (fileperms($DOSSIER . '/4242') & 0777) === 0700);

echo "\n$ok réussi(s), $ko en échec\n";
exit($ko === 0 ? 0 : 1);
