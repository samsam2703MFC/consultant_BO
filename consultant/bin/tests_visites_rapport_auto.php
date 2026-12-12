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
        if (!self::$p) {
            self::$p = new PDO('sqlite::memory:'); self::$p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            // FIELD(x, a, b…) de MySQL (l'ordre des plans du rapport, suRapportPlans) : la place de x, 0 sinon.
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
$JOURNAL = []; $ACTEURS = [];
function journalAdd(string $actor, string $kind, ?string $project, string $message): void { $GLOBALS['JOURNAL'][] = $message; $GLOBALS['ACTEURS'][] = $actor; }
function ep_stores(): array { return [['id' => 's1', 'nom' => 'Atelier - Test', 'status' => 'Ouvert', 'zone' => 'Bruxelles']]; }
function ep_consultants(): array { return []; }
function rapBaseUrl(): string { return 'https://cockpit.test'; }
// L'envoi du rapport (Task 4) : coupé, sauf quand un test l'ouvre ($SMTP_ON) ; il garde alors ce qui serait parti, rien
// ne part. Les notifications du cockpit (viNotifier → pushDiffuser) sont gardées pour relire leur texte.
$SMTP_ON = false; $PARTIS = []; $PUSH = [];
final class Smtp
{
    public static ?string $lastError = null;
    public static function configured(): bool { return $GLOBALS['SMTP_ON']; }
    public static function envoyer(string $a, string $sujet, string $html, array $pieces = [], string $texte = '', array $cc = []): bool { $GLOBALS['PARTIS'][] = ['a' => $a, 'sujet' => $sujet]; return true; }
}
function pushDiffuser(string $cible, array $m): void { $GLOBALS['PUSH'][] = ['cible' => $cible] + $m; }
// La note de visite au panel (vcNotePanel, réglage notePanel) : gardée, rien ne part.
$NOTES = [];
function notePanelDeposer($shopId, string $type, string $texte, string $contexte): array { $GLOBALS['NOTES'][] = $texte; return ['id' => count($GLOBALS['NOTES'])]; }

require __DIR__ . '/../src/visites.php';
require __DIR__ . '/../src/visites_questions.php';
require __DIR__ . '/../src/visites_cadre.php';
// Le suivi (Task 3) : le contenu du rapport, le bilan de la checklist, la langue du magasin. Une visite du banc n'a
// jamais reçu d'ordre du jour : un changement de visite (suApresChangement) n'envoie rien.
require __DIR__ . '/../src/suivi.php';
Db::exec('CREATE TABLE ceo_app_setting (k TEXT PRIMARY KEY, value TEXT)');
ensureVisites();
ensureSuivi();

// L'IA remplacée (Anthropic::$transport) dès le début : aucun appel ne sort du banc. Chaque demande est gardée ; les
// réponses sont prises dans l'ordre, sinon une erreur 500.
viSettingSet('anthropic', ['cle' => 'sk-essai-du-banc']);
$IA_APPELS = []; $IA_REPONSES = [];
Anthropic::$transport = static function (array $corps, array $entetes): array {
    $GLOBALS['IA_APPELS'][] = $corps;
    return array_shift($GLOBALS['IA_REPONSES']) ?? [500, ['error' => ['message' => 'aucune réponse prévue par le banc']]];
};
/** Une réponse de l'IA : le JSON rendu en texte. */
function ia(array $json): array
{
    return [200, ['model' => 'claude-essai', 'stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode($json, JSON_UNESCAPED_UNICODE)]],
        'usage' => ['input_tokens' => 100, 'output_tokens' => 50]]];
}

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
/** Un morceau d'un fichier déposé (lot 3, revue finale) : POST /visites/{id}/audio/fichier?depot=&index=&total=, corps brut. */
function morceau(int $id, string $depot, int $index, int $total, string $corps, string $type = 'audio/mp4'): array
{
    http_response_code(200); $_GET = ['depot' => $depot, 'index' => (string) $index, 'total' => (string) $total];
    $r = wr_visites_audio_fichier((string) $id, $corps, $type);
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
$r = morceau($auto, 'd1', 0, 1, 'son');
verifie('un fichier sans accord : 409', http_response_code() === 409, json_encode($r));
verifie('… aucun morceau gardé', fichiers($auto) === []);
http_response_code(200); $GLOBALS['corps'] = ['segments' => ['s1' => 3]]; $r = wr_visites_audio_fin((string) $auto);
verifie('une fin sans accord : 409', http_response_code() === 409);

echo "L'accord est gardé\n";
$r = accord($auto, ['par' => 'Franchisé A', 'qui' => 'Claire Bureau']);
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
$k = array_key_last(array_filter($JOURNAL, static fn ($m) => str_contains($m, 'accord')));
verifie('… au nom de l’utilisateur du cockpit, le franchisé dans le texte', ($ACTEURS[$k] ?? null) === 'Claire Bureau' && str_contains($JOURNAL[$k], 'Franchisé A'), json_encode([$ACTEURS, $JOURNAL]));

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
$r = tranche($auto, 'f1', '5', 'x');
verifie('segment f1 (réservé au fichier déposé) : 422', http_response_code() === 422, json_encode($r));
$r = tranche($auto, 'f27', '5', 'x');
verifie('segment f27 : 422', http_response_code() === 422);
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
$g = morceau($auto, 'd1', 0, 1, 'enregistrement entier', 'audio/mpeg');
$t = Db::row('SELECT * FROM con_visite_transcription WHERE visite_id = ?', [$auto]);
verifie('un fichier déposé : f1-00000.mp3, statut à transcrire', http_response_code() === 200 && in_array('f1-00000.mp3', fichiers($auto), true) && $t['statut'] === 'a_transcrire', json_encode([$g, fichiers($auto)]));
tranche($auto, 's1', '9', 'tranche en retard');
verifie('une tranche en retard ne remet pas « à transcrire » en enregistrement', http_response_code() === 200 && vaTranscription($auto)['statut'] === 'a_transcrire');

echo "Sans rapport automatique, rien ne change\n";
$l = ligne($sans);
verifie('rapportAuto : false', $l['rapportAuto'] === false);
verifie('enreg.accordLe : null', array_key_exists('enreg', $l) && $l['enreg']['accordLe'] === null && $l['enreg']['accordPar'] === null);
verifie('ni statut ni tranche', $l['enreg']['statut'] === null && $l['enreg']['tranches'] === 0);
verifie('aucun dossier créé pour elle', !is_dir($DOSSIER . '/' . $sans));
verifie('vaDossier crée le dossier', is_dir(vaDossier(4242)) && (fileperms($DOSSIER . '/4242') & 0777) === 0700);

/* --- Task 2 : la transcription (ElevenLabs Scribe, remplacé par ElevenLabs::$transport) et l'effacement de l'audio --- */

// Scribe remplacé : chaque appel est gardé (url, champs, contenu du fichier, sorte) ; les réponses sont prises dans l'ordre.
$APPELS = []; $REPONSES = [];
ElevenLabs::$transport = static function (string $url, array $champs, string $fichier, string $mime): array {
    $GLOBALS['APPELS'][] = ['url' => $url, 'champs' => $champs, 'contenu' => (string) file_get_contents($fichier), 'mime' => $mime, 'ext' => pathinfo($fichier, PATHINFO_EXTENSION)];
    return array_shift($GLOBALS['REPONSES']) ?? [500, ['detail' => 'aucune réponse prévue par le banc']];
};
/** Une réponse de Scribe : des mots [texte, début, fin, locuteur], des espaces entre eux. */
function scribe(array $mots, string $langue = 'fra'): array
{
    $w = [];
    foreach ($mots as $i => [$t, $d, $f, $l]) {
        if ($i > 0) { $w[] = ['text' => ' ', 'start' => $d, 'end' => $d, 'type' => 'spacing', 'speaker_id' => $l]; }
        $w[] = ['text' => $t, 'start' => $d, 'end' => $f, 'type' => 'word', 'speaker_id' => $l];
    }
    return ['language_code' => $langue, 'language_probability' => 0.98, 'text' => implode(' ', array_column($mots, 0)), 'words' => $w];
}
/** Une visite du type bilan (rapport automatique), avec l'accord, son consultant, éventuellement terminée. */
function visiteEnregistree(string $consultant = 'Marie Conseil', bool $terminee = true): int
{
    $id = (int) postVisite(['type' => 'bilan'])['visite']['id'];
    accord($id, ['par' => 'Franchisé B', 'qui' => 'Claire Bureau']);
    Db::exec('UPDATE con_visite SET consultant_nom = ?, statut = ? WHERE id = ?', [$consultant, $terminee ? 'terminee' : 'en_cours', $id]);
    return $id;
}
function finSegments(int $id, array $s): void { http_response_code(200); $GLOBALS['corps'] = ['segments' => $s]; wr_visites_audio_fin((string) $id); }
/** Date un dossier d'audio (ses fichiers puis lui-même) de `$jours` jours. */
function vieillir(int $id, float $jours): void
{
    $d = vaChemin($id); $t = (int) (time() - $jours * 86400);
    foreach (glob($d . '/*') ?: [] as $f) { touch($f, $t); }
    touch($d, $t);
}

echo "Les segments par locuteur\n";
$segs = vaSegmentsParLocuteur([
    ['texte' => 'a', 'debut' => 0.0, 'fin' => 1.0, 'locuteur' => 'speaker_0'],
    ['texte' => 'b', 'debut' => 1.0, 'fin' => 2.0, 'locuteur' => 'speaker_0'],
    ['texte' => 'c', 'debut' => 2.5, 'fin' => 3.0, 'locuteur' => 'speaker_1']], 5.0);
verifie('segments par locuteur : deux segments, « a b » et « c »', count($segs) === 2 && $segs[0]['texte'] === 'a b' && $segs[1]['texte'] === 'c', json_encode($segs));
verifie('… décalés', $segs[0]['debut'] === 5.0 && $segs[0]['fin'] === 7.0 && $segs[1]['debut'] === 7.5 && $segs[0]['locuteur'] === 'speaker_0');

echo "Les mots-clés\n";
$m = ElevenLabs::mots(['Atelier', 'x', str_repeat('y', 51), 'Atelier', '  Halle  ', '']);
verifie('2 à 50 caractères, sans doublon', $m === ['Atelier', 'Halle'], json_encode($m));
verifie('10 000 caractères au plus', array_sum(array_map('mb_strlen', ElevenLabs::mots(array_map(static fn ($i) => str_pad((string) $i, 40, 'k'), range(1, 400))))) <= 10000);

echo "Quand la transcription est prête\n";
$il = static fn (float $h): string => date('Y-m-d H:i:s', (int) (time() - $h * 3600));
$base = ['statut' => 'enregistrement', 'derniere_tranche_le' => $il(0.1), 'segments_attendus' => null, 'visite_statut' => 'terminee'];
verifie('fin jamais reçue : visite terminée, dernière tranche il y a 3 h → prête', vaPrete(['derniere_tranche_le' => $il(3)] + $base, ['s1-00000.webm'], time()));
verifie('… il y a 1 h, sans fin → pas encore', !vaPrete(['derniere_tranche_le' => $il(1)] + $base, ['s1-00000.webm'], time()));
verifie('en cours, dernière tranche il y a 3 h (une pause) → pas encore', !vaPrete(['derniere_tranche_le' => $il(3), 'visite_statut' => 'en_cours'] + $base, ['s1-00000.webm'], time()));
verifie('en cours, dernière tranche il y a 13 h (visite jamais close) → prête', vaPrete(['derniere_tranche_le' => $il(13), 'visite_statut' => 'en_cours'] + $base, ['s1-00000.webm'], time()));
verifie('annulée, dernière tranche il y a 3 h → prête', vaPrete(['derniere_tranche_le' => $il(3), 'visite_statut' => 'annulee'] + $base, ['s1-00000.webm'], time()));
verifie('terminée, tous les segments attendus là → prête', vaPrete(['segments_attendus' => '{"s1":2,"s2":1}'] + $base, ['s1-00000.webm', 's1-00001.webm', 's2-00000.webm'], time()));
verifie('terminée, un segment incomplet → pas encore', !vaPrete(['segments_attendus' => '{"s1":2,"s2":1}'] + $base, ['s1-00000.webm', 's2-00000.webm'], time()));
verifie('en cours, tous les segments là → pas encore', !vaPrete(['segments_attendus' => '{"s1":1}', 'visite_statut' => 'en_cours'] + $base, ['s1-00000.webm'], time()));
verifie('terminée, un segment reçu sans fin (une autre tablette pas encore arrêtée) → pas encore', !vaPrete(['segments_attendus' => '{"s1aaaa":1}'] + $base, ['s1aaaa-00000.webm', 's1bbbb-00000.webm'], time()));
verifie('à transcrire (fichier déposé), visite terminée → prête', vaPrete(['statut' => 'a_transcrire'] + $base, ['f1-00000.mp3'], time()));
// Revue finale, Important 1 : un fichier déposé en pleine visite attend sa fin (ou les 12 h d'une visite jamais close).
verifie('à transcrire, visite en cours, déposé il y a 1 h → pas encore', !vaPrete(['statut' => 'a_transcrire', 'visite_statut' => 'en_cours', 'derniere_tranche_le' => $il(1)] + $base, ['f1-00000.mp3'], time()));
verifie('à transcrire, visite en cours, déposé il y a 13 h → prête', vaPrete(['statut' => 'a_transcrire', 'visite_statut' => 'en_cours', 'derniere_tranche_le' => $il(13)] + $base, ['f1-00000.mp3'], time()));
verifie('rien reçu → pas prête', !vaPrete(['statut' => 'a_transcrire'] + $base, [], time()));
verifie('déjà transcrite ou en échec → pas prête', !vaPrete(['statut' => 'transcrite'] + $base, ['s1-00000.webm'], time()) && !vaPrete(['statut' => 'echec', 'derniere_tranche_le' => $il(3)] + $base, ['s1-00000.webm'], time()));

echo "La transcription\n";
$v2 = visiteEnregistree();
// Le bilan n'a pas de module produit : la visite reçoit la checklist standard (Pain blanc, Croissants…) gelée.
Db::exec('UPDATE con_visite SET checklist = ? WHERE id = ?', [json_encode(viChecklistStandard(), JSON_UNESCAPED_UNICODE), $v2]);
tranche($v2, 's1', '0', 'AAA'); tranche($v2, 's1', '1', 'BBB'); tranche($v2, 's2', '0', 'CCC');
finSegments($v2, ['s1' => 2, 's2' => 1]);
$APPELS = [];
$REPONSES = [[200, scribe([['bonjour', 0.0, 1.0, 'speaker_0'], ['madame', 1.2, 2.0, 'speaker_0'], ['oui', 2.5, 10.0, 'speaker_1']])],
    [200, scribe([['merci', 0.5, 1.5, 'speaker_0']])]];
$r = vaTranscrire($v2);
verifie('vaTranscrire : ok', $r['ok'] === true && $r['erreur'] === null, json_encode($r));
$c = $APPELS[0]['champs'] ?? [];
verifie('champs de Scribe : scribe_v2, diarize, sans événements sonores', ($c['model_id'] ?? null) === 'scribe_v2' && ($c['diarize'] ?? null) === 'true' && ($c['tag_audio_events'] ?? null) === 'false', json_encode($c));
verifie('… pas de language_code (langue détectée)', !array_key_exists('language_code', $c));
verifie('… l’adresse de Scribe', ($APPELS[0]['url'] ?? '') === 'https://api.elevenlabs.io/v1/speech-to-text', (string) ($APPELS[0]['url'] ?? ''));
$kt = (array) ($c['keyterms'] ?? []);
verifie('… les mots-clés du magasin, du franchisé et du consultant', in_array('Atelier - Test', $kt, true) && in_array('Franchisé B', $kt, true) && in_array('Marie Conseil', $kt, true), json_encode($kt));
verifie('… et les produits de la checklist', in_array('Pain blanc', $kt, true), json_encode($kt));
verifie('deux segments : deux appels, tranches mises bout à bout', count($APPELS) === 2 && $APPELS[0]['contenu'] === 'AAABBB' && $APPELS[1]['contenu'] === 'CCC' && $APPELS[0]['mime'] === 'audio/webm', json_encode(array_map(static fn ($a) => $a['contenu'], $APPELS)));
$t = vaTranscription($v2);
$sg = json_decode((string) $t['segments'], true);
verifie('… trois segments de locuteur', is_array($sg) && count($sg) === 3, (string) $t['segments']);
verifie('… le second décalé de la durée du premier', abs(($sg[2]['debut'] ?? 0) - 10.5) < 1e-9 && abs(($sg[2]['fin'] ?? 0) - 11.5) < 1e-9, json_encode($sg[2] ?? null));
verifie('… locuteurs s1:speaker_0 et s2:speaker_0 distincts', ($sg[0]['locuteur'] ?? '') === 's1:speaker_0' && ($sg[2]['locuteur'] ?? '') === 's2:speaker_0' && ($sg[1]['locuteur'] ?? '') === 's1:speaker_1');
verifie('… les locuteurs gardés', json_decode((string) $t['locuteurs'], true) === ['s1:speaker_0', 's1:speaker_1', 's2:speaker_0'], (string) $t['locuteurs']);
verifie('texte, langue, durée, modèle, coût', str_contains((string) $t['texte'], 'bonjour madame oui') && str_contains((string) $t['texte'], 'merci') && $t['langue'] === 'fra'
    && (int) $t['duree_s'] === 12 && $t['modele'] === 'scribe_v2' && abs((float) $t['cout_usd'] - round(11.5 / 3600 * 0.40, 3)) < 1e-9, json_encode($t));
verifie('audio effacé : le dossier n’existe plus', !is_dir(vaChemin($v2)));
verifie('… audio_efface_le posé, statut transcrite', !empty($t['audio_efface_le']) && $t['statut'] === 'transcrite' && (int) $t['essais'] === 0);

echo "Après la transcription, une tranche n'écrit plus rien\n";
$r = tranche($v2, 's1', '7', 'tard');
verifie('tranche après transcription : 200, rien d’écrit', http_response_code() === 200 && !empty($r['ok']) && !is_dir(vaChemin($v2)), json_encode($r));
verifie('… statut toujours transcrite', vaTranscription($v2)['statut'] === 'transcrite');

echo "Un mot-clé refusé\n";
$tmp = tempnam(sys_get_temp_dir(), 'va'); file_put_contents($tmp, 'son');
$APPELS = [];
$REPONSES = [[400, ['detail' => ['status' => 'invalid', 'message' => 'Too many keywords']]], [200, scribe([['ok', 0.0, 1.0, 'speaker_0']])]];
$res = ElevenLabs::transcrire($tmp, 'audio/webm', array_map(static fn ($i) => 'mot' . $i, range(1, 10)));
verifie('un 400 sur les keywords : second essai avec la moitié', count($APPELS) === 2 && count($APPELS[0]['champs']['keyterms']) === 10 && count($APPELS[1]['champs']['keyterms']) === 5 && $res['texte'] === 'ok', json_encode(array_map(static fn ($a) => count($a['champs']['keyterms'] ?? []), $APPELS)));
verifie('… le résultat : mots, langue, durée', $res['langue'] === 'fra' && abs($res['duree'] - 1.0) < 1e-9 && $res['mots'] === [['texte' => 'ok', 'debut' => 0.0, 'fin' => 1.0, 'locuteur' => 'speaker_0']], json_encode($res));
$REPONSES = [[500, ['detail' => 'panne']]];
try { ElevenLabs::transcrire($tmp, 'audio/webm', []); $leve = false; } catch (ElevenLabsErreur $e) { $leve = str_contains($e->getMessage(), '500'); }
verifie('un 500 lève ElevenLabsErreur', $leve);
@unlink($tmp);

echo "Deux échecs débloquent\n";
$v3 = visiteEnregistree();
tranche($v3, 's1', '0', 'DDD'); finSegments($v3, ['s1' => 1]);
$avant = count($JOURNAL);
$REPONSES = [[500, ['detail' => 'panne']], [500, ['detail' => 'panne']]];
$r1 = vaTranscrire($v3);
$t = vaTranscription($v3);
verifie('premier échec : essais 1, pas encore en échec', $r1['ok'] === false && (int) $t['essais'] === 1 && $t['statut'] !== 'echec' && str_contains((string) $t['erreur'], '500'), json_encode($t));
$r2 = vaTranscrire($v3);
$t = vaTranscription($v3);
verifie('deux échecs : statut echec', $r2['ok'] === false && (int) $t['essais'] === 2 && $t['statut'] === 'echec', json_encode($t));
verifie('… un journalAdd', count($JOURNAL) === $avant + 1 && str_contains((string) end($JOURNAL), 'transcription'), json_encode(array_slice($JOURNAL, $avant)));
verifie('… le dossier gardé jusqu’à la purge', is_dir(vaChemin($v3)) && $t['audio_efface_le'] === null);
tranche($v3, 's1', '1', 'tranche en retard');
verifie('une tranche en retard ne remet pas « echec » en enregistrement', http_response_code() === 200 && vaTranscription($v3)['statut'] === 'echec');

echo "La base tombée pendant l'appel à Scribe\n";
// Le transport lit l'essai déjà compté, puis la connexion tombe (une base vide, sans tables) et l'appel échoue.
$vd = visiteEnregistree(); tranche($vd, 's1', '0', 'III'); finSegments($vd, ['s1' => 1]);
$sauve = Db::$p; $VUS = [];
$coupe = static function (string $url, array $champs, string $fichier, string $mime) use (&$VUS): array {
    $VUS[] = (int) (Db::row('SELECT essais FROM con_visite_transcription WHERE visite_id = ?', [$GLOBALS['vd']])['essais'] ?? -1);
    Db::$p = new PDO('sqlite::memory:'); Db::$p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    throw new RuntimeException('MySQL server has gone away');
};
ElevenLabs::$transport = $coupe;
$avant = count($JOURNAL);
try { $r = vaTranscrire($vd); $sorti = false; } catch (Throwable $e) { $r = ['ok' => null]; $sorti = true; }
Db::$p = $sauve;
verifie('essai compté avant l’appel : 1 pendant l’appel', $VUS === [1], json_encode($VUS));
verifie('… rien ne s’écrit après, sans exception, essais = 1', !$sorti && $r['ok'] === false && (int) vaTranscription($vd)['essais'] === 1, json_encode($r));
try { $r = vaTranscrire($vd); $sorti = false; } catch (Throwable $e) { $sorti = true; }
Db::$p = $sauve;
verifie('second passage coupé : essais = 2', !$sorti && $VUS === [1, 2] && (int) vaTranscription($vd)['essais'] === 2, json_encode($VUS));
$r = vaTranscrire($vd);
verifie('… le passage suivant conclut : echec, sans rappeler Scribe', $VUS === [1, 2] && vaTranscription($vd)['statut'] === 'echec' && $r['ok'] === false, json_encode([$VUS, vaTranscription($vd)]));
verifie('… journalisé une fois', count($JOURNAL) === $avant + 1 && str_contains((string) end($JOURNAL), 'transcription'), json_encode(array_slice($JOURNAL, $avant)));
ElevenLabs::$transport = static function (string $url, array $champs, string $fichier, string $mime): array {
    $GLOBALS['APPELS'][] = ['url' => $url, 'champs' => $champs, 'contenu' => (string) file_get_contents($fichier), 'mime' => $mime, 'ext' => pathinfo($fichier, PATHINFO_EXTENSION)];
    return array_shift($GLOBALS['REPONSES']) ?? [500, ['detail' => 'aucune réponse prévue par le banc']];
};

echo "Le corps envoyé à Scribe, en flux\n";
$tmp = tempnam(sys_get_temp_dir(), 'va'); file_put_contents($tmp, str_repeat('son-', 1000));
[$av, $ap] = ElevenLabs::enveloppe(['model_id' => 'scribe_v2', 'keyterms' => ['Atelier', 'Halle']], $tmp . '.webm', 'audio/webm', 'BORNE');
$src = fopen($tmp, 'rb'); $lire = ElevenLabs::lecteur($av, $src, $ap); $tout = '';
while (($m = $lire(7)) !== '') { $tout .= $m; }
fclose($src);
verifie('le lecteur rend l’enveloppe, le son à sa place, la fin', $tout === $av . str_repeat('son-', 1000) . $ap && $lire(7) === '');
verifie('… les mots-clés répétés, le fichier en dernier', substr_count($av, 'name="keyterms"') === 2 && str_ends_with($av, "Content-Type: audio/webm\r\n\r\n") && $ap === "\r\n--BORNE--\r\n");
@unlink($tmp);

echo "L'horloge\n";
// La première visite du banc (un fichier déposé, à transcrire) sort de la file : l'horloge ne voit que celles d'ici.
Db::exec('UPDATE con_visite_transcription SET statut = ? WHERE visite_id = ?', ['echec', $auto]);
http_response_code(200); $_GET = ['jeton' => 'faux'];
$r = ep_visites_audio_cron(); $_GET = [];
verifie('cron : jeton faux, 403', http_response_code() === 403, json_encode($r));
$va = visiteEnregistree(); tranche($va, 's1', '0', 'EEE'); finSegments($va, ['s1' => 1]);
$vb = visiteEnregistree(); tranche($vb, 's1', '0', 'FFF'); finSegments($vb, ['s1' => 1]);
Db::exec('UPDATE con_visite_transcription SET derniere_tranche_le = ? WHERE visite_id = ?', [$il(0.5), $va]);
$vc = visiteEnregistree('Marie Conseil', false); tranche($vc, 's1', '0', 'GGG');
$APPELS = []; $REPONSES = [[200, scribe([['un', 0.0, 1.0, 'speaker_0']])], [200, scribe([['deux', 0.0, 1.0, 'speaker_0']])]];
// Le brouillon suit la transcription dans le même passage (vaHorloge → vaBrouillon) : trois brouillons d'IA prévus.
$IA_APPELS = [];
$IA_REPONSES = [ia(['champs' => ['reco' => ['valeur' => 'Recommandation de l’horloge', 'passages' => [0]]], 'plans' => [], 'locuteurs' => ['s1:speaker_0' => 'consultant']]),
    ia(['champs' => [], 'plans' => [], 'locuteurs' => []]), ia(['champs' => [], 'plans' => [], 'locuteurs' => []])];
viSettingSet('visitesJeton', 'jeton-du-banc');
http_response_code(200); $_GET = ['jeton' => 'jeton-du-banc'];
$h = ep_visites_audio_cron(); $_GET = [];
verifie('une visite par passage, la plus ancienne prête', count($APPELS) === 1 && ($h['transcrite'] ?? null) === $va && vaTranscription($vb)['statut'] === 'enregistrement', json_encode($h));
verifie('… transcrite puis brouillon dans le même passage (vaHorloge → vaBrouillon)', ($h['brouillonDe'] ?? null) === $va && ($h['brouillon']['ok'] ?? null) === true
    && vaTranscription($va)['statut'] === 'brouillon' && count($IA_APPELS) === 1, json_encode($h));
verifie('… le brouillon écrit dans le rapport', (brute($va)['reco'] ?? null) === 'Recommandation de l’horloge'
    && (suJson(brute($va)['rapport'])['brouillon']['reco']['statut'] ?? null) === 'propose', (string) brute($va)['rapport']);
verifie('le brouillon suivant : la plus ancienne visite transcrite', vaABrouillonner() === $v2, var_export(vaABrouillonner(), true));
$h = vaHorloge();
verifie('le passage suivant prend la suivante', ($h['transcrite'] ?? null) === $vb && ($h['brouillonDe'] ?? null) === $v2 && vaTranscription($v2)['statut'] === 'brouillon', json_encode($h));
$h = vaHorloge();
verifie('une visite en cours n’est pas prise', ($h['transcrite'] ?? null) === null && vaTranscription($vc)['statut'] === 'enregistrement', json_encode($h));
verifie('… le brouillon de la dernière transcrite', ($h['brouillonDe'] ?? null) === $vb && vaTranscription($vb)['statut'] === 'brouillon', json_encode($h));
verifie('… aucune transcrite : rien', vaABrouillonner() === null, var_export(vaABrouillonner(), true));
$h = vaHorloge();
verifie('… et l’horloge n’appelle pas l’IA', !array_key_exists('brouillonDe', $h) && count($IA_APPELS) === 3, json_encode($h));

echo "La purge\n";
$v5 = visiteEnregistree(); tranche($v5, 's1', '0', 'HHH');
vieillir($v3, 8); vieillir($v5, 6);
// Une tranche arrivée pendant la transcription de $v2 (déjà transcrite, puis au brouillon) : son dossier part à la purge, même récent.
vaDossier($v2); file_put_contents(vaChemin($v2) . '/s1-00008.webm', 'pendant');
vaDossier(4243); file_put_contents(vaChemin(4243) . '/s1-00000.webm', 'orphelin');
verifie('un dossier orphelin (4243, aucune visite) existe avant la purge', is_dir(vaChemin(4243)));
$n = vaPurger(time());
verifie('purge à 7 jours : le dossier de 8 jours effacé', !is_dir(vaChemin($v3)) && !empty(vaTranscription($v3)['audio_efface_le']), (string) $n);
verifie('… celui de 6 jours gardé', is_dir(vaChemin($v5)) && vaTranscription($v5)['audio_efface_le'] === null);
verifie('… le dossier d’une visite qui n’existe plus effacé, même récent', !is_dir(vaChemin(4243)) && !is_dir(vaChemin(4242)));
verifie('… celui d’une visite déjà transcrite effacé, même récent', !is_dir(vaChemin($v2)) && vaTranscription($v2)['statut'] === 'brouillon');
verifie('… le compte', $n === 3, (string) $n);
$r = tranche($v3, 's1', '2', 'après la purge');
verifie('tranche après la purge : 200, rien d’écrit', http_response_code() === 200 && !is_dir(vaChemin($v3)), json_encode($r));

/* --- Task 3 : le brouillon du rapport par l'IA (Anthropic, remplacé par Anthropic::$transport) --- */

/** Une visite transcrite : ses segments par locuteur, ses colonnes de rapport ; `$il` heures depuis sa dernière tranche. */
function visiteTranscrite(array $colonnes = [], float $il = 1.0): int
{
    $id = visiteEnregistree();
    $segs = [['locuteur' => 's1:speaker_0', 'debut' => 0.0, 'fin' => 4.0, 'texte' => 'Bonjour, on commence par la vitrine.'],
        ['locuteur' => 's1:speaker_1', 'debut' => 4.5, 'fin' => 70.0, 'texte' => 'La vitrine viennoiserie est vide à dix heures.'],
        ['locuteur' => 's1:speaker_0', 'debut' => 71.0, 'fin' => 3725.0, 'texte' => 'Il faut une deuxième cuisson avant onze heures.']];
    vaMaj($id, ['statut' => 'transcrite', 'segments' => json_encode($segs, JSON_UNESCAPED_UNICODE), 'locuteurs' => json_encode(['s1:speaker_0', 's1:speaker_1']),
        'texte' => implode(' ', array_column($segs, 'texte')), 'langue' => 'fra', 'derniere_tranche_le' => date('Y-m-d H:i:s', (int) (time() - $il * 3600)), 'essais' => 0]);
    if ($colonnes !== []) {
        Db::exec('UPDATE con_visite SET ' . implode(', ', array_map(static fn ($k) => $k . ' = ?', array_keys($colonnes))) . ' WHERE id = ?', [...array_values($colonnes), $id]);
    }
    return $id;
}
/** Le brouillon que l'IA rend au banc. */
function brouillonIa(array $champs = [], ?array $plans = null): array
{
    return ['champs' => $champs + [
            'phrase' => ['valeur' => 'Une visite centrée sur la vitrine du matin.', 'passages' => [0, 1]],
            'positif' => ['valeur' => 'L’équipe accueille bien.', 'passages' => [0]],
            'sentiment' => ['valeur' => 4, 'passages' => [1]],
            'execution' => ['valeur' => 'parfait', 'passages' => [1]],
            'clients' => ['valeur' => 'satisfaits', 'passages' => [1]],
            'causes' => ['valeur' => ['production', 'meteo', 'prix'], 'passages' => [1, 2]],
            'diagnostic' => ['valeur' => 'La production du matin ne suit pas la vente.', 'passages' => [1, 2, 9]],
            'reco' => ['valeur' => 'Lancer une deuxième cuisson à 10 h.', 'passages' => [2]]],
        'plans' => $plans ?? [
            ['titre' => 'Deuxième cuisson avant 11 h', 'detail' => 'Viennoiserie : une fournée à 10 h.', 'priorite' => 'P1', 'echeanceJours' => 7, 'passages' => [2]],
            ['titre' => 'Remplir la vitrine à l’ouverture', 'detail' => '', 'priorite' => 'P9', 'echeanceJours' => 14, 'passages' => [1]]],
        'locuteurs' => ['s1:speaker_0' => 'consultant', 's1:speaker_1' => 'franchise', 's9:speaker_4' => 'consultant']];
}
function iaPlans(int $id): array { return Db::rows('SELECT * FROM con_visite_action WHERE visite_id = ? AND cree_par = ? ORDER BY id', [$id, 'IA (enregistrement)']); }
function rapportDe(int $id): array { return suJson(brute($id)['rapport'] ?? null); }

echo "La demande à l'IA\n";
$vt = visiteTranscrite();
Db::exec('INSERT INTO con_visite_point (visite_id, module, point_ref, libelle, etat, commentaire, maj_le) VALUES (?, ?, ?, ?, ?, ?, ?)',
    [$vt, 'produit', 'p1', 'Vitrine viennoiserie', 'ko', 'vide à 10 h', date('Y-m-d H:i:s')]);
Db::exec('INSERT INTO con_visite_action (shop_id, visite_id, titre, priorite, assigne, statut, cree_par, cree_le, maj_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
    ['s1', null, 'Étiquettes du planogramme', 'P2', 'franchise', 'ouvert', 'Bureau', date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
Db::exec('UPDATE con_visite SET prep = ? WHERE id = ?', [json_encode(['dossier' => [['cle' => 'sante', 'titre' => 'Santé du magasin', 'lignes' => ['invendus 9 % du CA sur 7 jours']]],
    'note' => 'Regarder la vitrine du matin']), $vt]);
$d = vaBrouillonDemande(brute($vt), vaTranscription($vt));
verifie('la transcription numérotée : [n] locuteur mm:ss texte', str_contains($d['texte'], '[0] s1:speaker_0 00:00 Bonjour, on commence par la vitrine.')
    && str_contains($d['texte'], '[1] s1:speaker_1 00:04 La vitrine') && str_contains($d['texte'], '[2] s1:speaker_0 01:11 Il faut'), $d['texte']);
verifie('… le bilan de la checklist et ses écarts', str_contains($d['texte'], 'Vitrine viennoiserie') && str_contains($d['texte'], 'vide à 10 h'), $d['texte']);
verifie('… le dossier de la visite', str_contains($d['texte'], 'invendus 9 % du CA') && str_contains($d['texte'], 'Regarder la vitrine du matin') && str_contains($d['texte'], 'Atelier - Test'), $d['texte']);
verifie('… les plans ouverts du magasin', str_contains($d['texte'], 'Étiquettes du planogramme'), $d['texte']);
verifie('langue : le français par défaut', str_contains($d['system'], 'français'), $d['system']);
$sc = $d['schema'];
verifie('le schéma : champs, plans, locuteurs', ($sc['required'] ?? null) === ['champs', 'plans', 'locuteurs'] && ($sc['additionalProperties'] ?? null) === false
    && array_keys($sc['properties']['champs']['properties']) === ['phrase', 'positif', 'sentiment', 'execution', 'clients', 'causes', 'diagnostic', 'reco'], json_encode($sc));
verifie('… les valeurs fermées', $sc['properties']['champs']['properties']['execution']['properties']['valeur']['enum'] === ['standards', 'raccourcis', 'ecarts']
    && $sc['properties']['champs']['properties']['clients']['properties']['valeur']['enum'] === ['satisfaits', 'mitiges', 'insatisfaits']
    && $sc['properties']['champs']['properties']['causes']['properties']['valeur']['items']['enum'] === array_keys(viCausesDiag())
    && $sc['properties']['champs']['properties']['sentiment']['properties']['valeur']['enum'] === [1, 2, 3, 4, 5], json_encode($sc['properties']['champs']));
verifie('… les plans : priorité P0 | P1 | P2', $sc['properties']['plans']['items']['properties']['priorite']['enum'] === ['P0', 'P1', 'P2']
    && $sc['properties']['plans']['items']['required'] === ['titre', 'detail', 'priorite', 'echeanceJours', 'passages'], json_encode($sc['properties']['plans']));
verifie('… les locuteurs de la transcription', array_keys($sc['properties']['locuteurs']['properties']) === ['s1:speaker_0', 's1:speaker_1']
    && $sc['properties']['locuteurs']['properties']['s1:speaker_0']['enum'] === ['consultant', 'franchise', 'equipe', 'inconnu'], json_encode($sc['properties']['locuteurs']));
$sch = json_encode($sc);
verifie('… sans contrainte que les sorties structurées refusent', !str_contains($sch, 'minimum') && !str_contains($sch, 'maximum') && !str_contains($sch, 'minLength') && !str_contains($sch, '"additionalProperties":true'), $sch);
viSettingSet('suiviRegles', ['magasins' => ['s1' => ['langue' => 'nl']]]);
$d = vaBrouillonDemande(brute($vt), vaTranscription($vt));
verifie('langue du magasin : un magasin nl, le system demande le néerlandais', str_contains($d['system'], 'néerlandais') && !str_contains($d['system'], 'en français'), $d['system']);
viSettingSet('suiviRegles', []);

echo "Le brouillon : jamais écrasé, proposé écrit, valeurs fermées, plans décochés\n";
$vb3 = visiteTranscrite(['positif' => 'Écrit par le consultant', 'sentiment' => 0, 'causes' => '[]', 'diagnostic' => '']);
$IA_APPELS = []; $IA_REPONSES = [ia(brouillonIa())]; $VUS_IA = [];
Anthropic::$transport = static function (array $corps, array $entetes): array {
    $GLOBALS['IA_APPELS'][] = $corps;
    $GLOBALS['VUS_IA'][] = (int) (vaTranscription($GLOBALS['vb3'])['essais'] ?? -1);
    return array_shift($GLOBALS['IA_REPONSES']) ?? [500, ['error' => ['message' => 'aucune réponse prévue par le banc']]];
};
$r = vaBrouillon($vb3);
verifie('vaBrouillon : ok', $r === ['ok' => true, 'erreur' => null], json_encode($r));
verifie('… un appel à l’IA, 8000 jetons au plus', count($IA_APPELS) === 1 && ($IA_APPELS[0]['max_tokens'] ?? null) === 8000 && isset($IA_APPELS[0]['output_config']['format']['schema']), json_encode(array_keys($IA_APPELS[0] ?? [])));
verifie('… l’essai compté avant l’appel', $VUS_IA === [1], json_encode($VUS_IA));
$v = brute($vb3); $rb = rapportDe($vb3)['brouillon'] ?? [];
verifie('jamais écrasé : « Ce qui va bien » du consultant reste', $v['positif'] === 'Écrit par le consultant', (string) $v['positif']);
verifie('… la proposition à côté', ($rb['positif'] ?? null) === ['valeur' => 'L’équipe accueille bien.', 'passages' => [0], 'statut' => 'a_cote', 'par' => null, 'le' => null], json_encode($rb['positif'] ?? null));
verifie('proposé écrit : reco vide → la proposition dans le champ', $v['reco'] === 'Lancer une deuxième cuisson à 10 h.'
    && ($rb['reco'] ?? null) === ['valeur' => 'Lancer une deuxième cuisson à 10 h.', 'passages' => [2], 'statut' => 'propose', 'par' => null, 'le' => null], json_encode($rb['reco'] ?? null));
verifie('… la phrase dans le rapport', (rapportDe($vb3)['phrase'] ?? null) === 'Une visite centrée sur la vitrine du matin.' && ($rb['phrase']['statut'] ?? null) === 'propose');
verifie('… sentiment 0 compte vide : 4 écrit', (int) $v['sentiment'] === 4 && ($rb['sentiment']['statut'] ?? null) === 'propose' && ($rb['sentiment']['valeur'] ?? null) === 4);
verifie('… diagnostic vide (\'\') : écrit ; un passage hors de la transcription retiré', $v['diagnostic'] === 'La production du matin ne suit pas la vente.' && ($rb['diagnostic']['passages'] ?? null) === [1, 2], json_encode($rb['diagnostic'] ?? null));
verifie('valeurs fermées : execution « parfait » ignoré, ni écrit ni proposé', $v['execution'] === null && !array_key_exists('execution', $rb), json_encode([$v['execution'], array_keys($rb)]));
verifie('… clients « satisfaits » écrit', $v['clients'] === 'satisfaits' && ($rb['clients']['statut'] ?? null) === 'propose');
verifie('… causes : les clés inconnues retirées ([] compte vide)', json_decode((string) $v['causes'], true) === ['production', 'prix'] && ($rb['causes']['valeur'] ?? null) === ['production', 'prix'], (string) $v['causes']);
$pl = iaPlans($vb3);
verifie('plans décochés : deux lignes propose, créées par l’IA', count($pl) === 2 && $pl[0]['statut'] === 'propose' && $pl[1]['statut'] === 'propose' && $pl[0]['shop_id'] === 's1', json_encode($pl));
verifie('… rapport.plans[id] === false', (rapportDe($vb3)['plans'][(string) $pl[0]['id']] ?? null) === false && (rapportDe($vb3)['plans'][(string) $pl[1]['id']] ?? null) === false, json_encode(rapportDe($vb3)['plans'] ?? null));
verifie('… priorité inconnue → P1, échéance à J+7', $pl[1]['priorite'] === 'P1' && $pl[0]['echeance'] === date('Y-m-d', strtotime('+7 days')) && $pl[1]['detail'] === null, json_encode($pl));
$ev = Db::rows('SELECT * FROM con_visite_action_evt WHERE plan_id IN (?, ?) ORDER BY plan_id', [(int) $pl[0]['id'], (int) $pl[1]['id']]);
verifie('… un événement « proposé d’après l’enregistrement » chacun', count($ev) === 2 && $ev[0]['vers_statut'] === 'propose' && $ev[0]['commentaire'] === 'proposé d’après l’enregistrement' && $ev[0]['qui'] === 'IA (enregistrement)', json_encode($ev));
$t = vaTranscription($vb3); $tb = json_decode((string) $t['brouillon'], true);
verifie('statut brouillon, essais remis à zéro', $t['statut'] === 'brouillon' && (int) $t['essais'] === 0 && $t['erreur'] === null, json_encode($t));
verifie('… les locuteurs gardés (ceux de la transcription seulement)', ($tb['locuteurs'] ?? null) === ['s1:speaker_0' => 'consultant', 's1:speaker_1' => 'franchise'], (string) $t['brouillon']);
verifie('… les passages des plans gardés', ($tb['plans'][(string) $pl[0]['id']] ?? null) === [2], (string) $t['brouillon']);
verifie('le rapport est au brouillon', brute($vb3)['rapport_statut'] === 'brouillon');

echo "Un second brouillon (fichier redéposé) : une proposition non validée est remplacée, sans plan en double\n";
vaMaj($vb3, ['statut' => 'transcrite']);
// Le bureau a coché le premier plan et validé le diagnostic ; la reco proposée n'a pas été relue.
$rp = rapportDe($vb3);
$rp['plans'][(string) $pl[0]['id']] = true;
$rp['brouillon']['diagnostic'] = ['statut' => 'valide', 'par' => 'Claire Bureau', 'le' => date('Y-m-d H:i:s')] + $rp['brouillon']['diagnostic'];
Db::exec('UPDATE con_visite SET rapport = ? WHERE id = ?', [json_encode($rp, JSON_UNESCAPED_UNICODE), $vb3]);
$IA_REPONSES = [ia(['champs' => ['reco' => ['valeur' => 'Une autre recommandation.', 'passages' => [1]], 'diagnostic' => ['valeur' => 'Un autre diagnostic.', 'passages' => [2]],
    'positif' => ['valeur' => 'Un autre positif.', 'passages' => [0]]], 'plans' => brouillonIa()['plans'], 'locuteurs' => []])];
$r = vaBrouillon($vb3);
$v = brute($vb3); $rb = rapportDe($vb3)['brouillon'] ?? [];
verifie('second brouillon sur une proposition non validée : la nouvelle valeur dans le champ, toujours proposée', $r['ok'] === true && $v['reco'] === 'Une autre recommandation.'
    && ($rb['reco'] ?? null) === ['valeur' => 'Une autre recommandation.', 'passages' => [1], 'statut' => 'propose', 'par' => null, 'le' => null], json_encode([$v['reco'], $rb['reco'] ?? null]));
verifie('… sur une proposition validée : à côté, la valeur validée reste', $v['diagnostic'] === 'La production du matin ne suit pas la vente.'
    && ($rb['diagnostic']['statut'] ?? null) === 'a_cote' && ($rb['diagnostic']['valeur'] ?? null) === 'Un autre diagnostic.', json_encode($rb['diagnostic'] ?? null));
verifie('… sur un champ écrit par le consultant : à côté', $v['positif'] === 'Écrit par le consultant' && ($rb['positif']['statut'] ?? null) === 'a_cote' && ($rb['positif']['valeur'] ?? null) === 'Un autre positif.');
verifie('… pas de plan proposé en double', count(iaPlans($vb3)) === 2, json_encode(iaPlans($vb3)));
verifie('… un plan déjà coché le reste', (rapportDe($vb3)['plans'][(string) $pl[0]['id']] ?? null) === true, json_encode(rapportDe($vb3)['plans'] ?? null));
verifie('… un champ que le second ne propose pas garde l’entrée du premier', ($rb['clients'] ?? null) === ['valeur' => 'satisfaits', 'passages' => [1], 'statut' => 'propose', 'par' => null, 'le' => null], json_encode($rb));
$vk = visiteTranscrite();
$IA_REPONSES = [ia(brouillonIa(['causes' => ['valeur' => ['meteo', 'lune'], 'passages' => [1]]], []))];
vaBrouillon($vk);
verifie('causes sans aucune clé valable : le champ est retiré', brute($vk)['causes'] === null && !array_key_exists('causes', rapportDe($vk)['brouillon'] ?? [])
    && (rapportDe($vk)['brouillon']['reco']['statut'] ?? null) === 'propose' && iaPlans($vk) === [], json_encode(rapportDe($vk)['brouillon'] ?? null));

echo "Pas de brouillon sur un rapport déjà envoyé\n";
$ve = visiteTranscrite(['rapport_statut' => 'envoye']);
$IA_REPONSES = [ia(brouillonIa())];
$r = vaBrouillon($ve);
verifie('rapport envoyé : tout à côté, aucun champ écrit, aucun plan', $r['ok'] === true && brute($ve)['reco'] === null && iaPlans($ve) === []
    && (rapportDe($ve)['brouillon']['reco']['statut'] ?? null) === 'a_cote' && vaTranscription($ve)['statut'] === 'brouillon', json_encode(rapportDe($ve)));

echo "Le bureau écrit pendant que l'IA répond\n";
// La doublure de l'IA écrit dans la visite avant de répondre, comme le bureau pendant les 3 minutes de l'appel.
$PENDANT = null;
$transportBanc = Anthropic::$transport;
Anthropic::$transport = static function (array $corps, array $entetes) use ($transportBanc): array {
    if ($GLOBALS['PENDANT'] !== null) { ($GLOBALS['PENDANT'])(); }
    return $transportBanc($corps, $entetes);
};
$vp = visiteTranscrite();
$PENDANT = static function () use ($vp): void {
    $r = suJson(brute($vp)['rapport'] ?? null);
    $r['phrase'] = 'La phrase du consultant.';
    Db::exec('UPDATE con_visite SET positif = ?, rapport = ? WHERE id = ?', ['Le positif du consultant.', json_encode($r, JSON_UNESCAPED_UNICODE), $vp]);
};
$IA_REPONSES = [ia(brouillonIa())];
$r = vaBrouillon($vp);
$rb = rapportDe($vp)['brouillon'] ?? [];
verifie('écrit pendant l’appel : le positif et la phrase du consultant restent', $r['ok'] === true && brute($vp)['positif'] === 'Le positif du consultant.'
    && (rapportDe($vp)['phrase'] ?? null) === 'La phrase du consultant.', json_encode([brute($vp)['positif'], rapportDe($vp)['phrase'] ?? null]));
verifie('… leurs propositions à côté', ($rb['positif']['statut'] ?? null) === 'a_cote' && ($rb['phrase']['statut'] ?? null) === 'a_cote'
    && ($rb['positif']['valeur'] ?? null) === 'L’équipe accueille bien.', json_encode($rb));
verifie('… un champ resté vide reçoit la proposition', brute($vp)['reco'] === 'Lancer une deuxième cuisson à 10 h.' && ($rb['reco']['statut'] ?? null) === 'propose');
$vq = visiteTranscrite(['rapport_statut' => 'brouillon']);
$PENDANT = static function () use ($vq): void {
    Db::exec('UPDATE con_visite SET rapport_statut = ?, rapport_envoye_le = ? WHERE id = ?', ['envoye', date('Y-m-d H:i:s'), $vq]);
};
$IA_REPONSES = [ia(brouillonIa())];
$r = vaBrouillon($vq);
verifie('envoyé pendant l’appel : le rapport reste envoyé, aucun plan, aucun champ écrit', $r['ok'] === true && brute($vq)['rapport_statut'] === 'envoye'
    && iaPlans($vq) === [] && brute($vq)['reco'] === null && (rapportDe($vq)['brouillon']['reco']['statut'] ?? null) === 'a_cote', json_encode([brute($vq)['rapport_statut'], iaPlans($vq), rapportDe($vq)]));
$PENDANT = null;
Anthropic::$transport = $transportBanc;

echo "Échec de l'IA\n";
$vx = visiteTranscrite([], 30.0);
$vy = visiteTranscrite([], 20.0);
verifie('la plus ancienne transcrite d’abord', vaABrouillonner() === $vx, var_export(vaABrouillonner(), true));
$avant = count($JOURNAL);
$IA_APPELS = []; $IA_REPONSES = [[500, ['error' => ['message' => 'panne']]], [500, ['error' => ['message' => 'panne']]]];
$r1 = vaBrouillon($vx); $t = vaTranscription($vx);
verifie('premier échec : essais 1, toujours transcrite, l’erreur gardée', $r1['ok'] === false && (int) $t['essais'] === 1 && $t['statut'] === 'transcrite' && str_contains((string) $t['erreur'], '500'), json_encode($t));
$r2 = vaBrouillon($vx); $t = vaTranscription($vx);
verifie('échec IA : deux échecs → echec', $r2['ok'] === false && (int) $t['essais'] === 2 && $t['statut'] === 'echec' && count($IA_APPELS) === 2, json_encode($t));
verifie('… un journalAdd', count($JOURNAL) === $avant + 1 && str_contains((string) end($JOURNAL), 'brouillon') && str_contains((string) end($JOURNAL), 'IA'), json_encode(array_slice($JOURNAL, $avant)));
verifie('… rien d’écrit dans le rapport', brute($vx)['reco'] === null && iaPlans($vx) === [] && !isset(rapportDe($vx)['brouillon']));
verifie('… pas de famine : la suivante passe', vaABrouillonner() === $vy, var_export(vaABrouillonner(), true));
$IA_REPONSES = [ia(['champs' => [], 'plans' => [], 'locuteurs' => []])];
verifie('… et reçoit son brouillon', vaBrouillon($vy)['ok'] === true && vaTranscription($vy)['statut'] === 'brouillon');
$vz = visiteTranscrite();
vaMaj($vz, ['essais' => 2, 'erreur' => 'coupure']);
$IA_APPELS = []; $avant = count($JOURNAL);
$r = vaBrouillon($vz);
verifie('deux essais déjà comptés (la base tombée) : echec sans rappeler l’IA', $r['ok'] === false && $IA_APPELS === [] && vaTranscription($vz)['statut'] === 'echec' && count($JOURNAL) === $avant + 1, json_encode($r));
$IA_REPONSES = [ia(['champs' => [], 'plans' => [], 'locuteurs' => []])];
verifie('une visite pas transcrite : rien, l’IA pas appelée', vaBrouillon($vz)['ok'] === false && $IA_APPELS === [] && count($IA_REPONSES) === 1);
$IA_REPONSES = [[200, ['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => 'pas du json']]]]];
$vw = visiteTranscrite();
verifie('une réponse illisible compte un essai', vaBrouillon($vw)['ok'] === false && (int) vaTranscription($vw)['essais'] === 1 && vaTranscription($vw)['statut'] === 'transcrite');
vaMaj($vw, ['statut' => 'echec']);

echo "La transcription réussie remet les essais à zéro (le brouillon a ses deux essais)\n";
$vr = visiteEnregistree(); tranche($vr, 's1', '0', 'JJJ'); finSegments($vr, ['s1' => 1]);
$REPONSES = [[500, ['detail' => 'panne']], [200, scribe([['oui', 0.0, 1.0, 'speaker_0']])]];
vaTranscrire($vr);
verifie('un échec : essais 1', (int) vaTranscription($vr)['essais'] === 1);
vaTranscrire($vr);
verifie('puis réussie : essais 0, transcrite', (int) vaTranscription($vr)['essais'] === 0 && vaTranscription($vr)['statut'] === 'transcrite', json_encode(vaTranscription($vr)));
vaMaj($vr, ['statut' => 'brouillon']);

/* --- Task 4 : la relecture du brouillon et le garde-fou de l'envoi --- */

function putRapport(int $id, array $b): array { http_response_code(200); $GLOBALS['corps'] = $b; return wr_suivi_rapport((string) $id); }
function envoyerRapport(int $id): array { http_response_code(200); $GLOBALS['corps'] = ['qui' => 'Claire Bureau']; return wr_suivi_rapport_envoyer((string) $id); }
function vueRapport(int $id): array { return suRapportVue(brute($id)); }
/** Une visite transcrite dont l'IA a rendu le brouillon `$champs` (aucun plan) ; `$colonnes` : ce que le consultant a déjà écrit. */
function visiteAuBrouillon(array $champs, array $colonnes = []): int
{
    $id = visiteTranscrite($colonnes);
    $GLOBALS['IA_REPONSES'] = [ia(['champs' => $champs, 'plans' => [], 'locuteurs' => ['s1:speaker_0' => 'consultant', 's1:speaker_1' => 'franchise']])];
    vaBrouillon($id);
    return $id;
}
$SMTP_ON = true;
viSettingSet('suiviRegles', ['magasins' => ['s1' => ['email' => 'franchise@atelier.test']]]);

echo "Envoi bloqué tant qu'un champ proposé n'est pas validé\n";
$g1 = visiteAuBrouillon(['reco' => ['valeur' => 'Lancer une deuxième cuisson à 10 h.', 'passages' => [2]],
    'phrase' => ['valeur' => 'Une visite centrée sur la vitrine.', 'passages' => [0]]]);
verifie('deux champs proposés', (rapportDe($g1)['brouillon']['reco']['statut'] ?? null) === 'propose' && (rapportDe($g1)['brouillon']['phrase']['statut'] ?? null) === 'propose'
    && brute($g1)['rapport_statut'] === 'brouillon', json_encode(rapportDe($g1)));
verifie('vaEnvoiBloque : « 2 champs proposés à valider »', vaEnvoiBloque(brute($g1), time()) === '2 champs proposés à valider', var_export(vaEnvoiBloque(brute($g1), time()), true));
$PARTIS = [];
$r = envoyerRapport($g1);
verifie('envoi bloqué : POST …/envoyer 409 « 2 champs proposés à valider »', http_response_code() === 409 && ($r['error'] ?? null) === '2 champs proposés à valider', json_encode($r));
verifie('… statut du rapport inchangé, aucun courriel', brute($g1)['rapport_statut'] === 'brouillon' && brute($g1)['rapport_envoye_le'] === null && $PARTIS === [], json_encode($PARTIS));
$vue = vueRapport($g1);
verifie('la vue : envoiBloque, brouillon, transcription', ($vue['envoiBloque'] ?? null) === '2 champs proposés à valider' && ($vue['sansBrouillon'] ?? null) === false
    && ($vue['brouillon']['reco']['statut'] ?? null) === 'propose' && ($vue['transcription']['statut'] ?? null) === 'brouillon', json_encode(array_intersect_key($vue, array_flip(['envoiBloque', 'sansBrouillon', 'brouillon', 'transcription']))));
$tv = $vue['transcription'] ?? [];
verifie('… la transcription : segments, locuteurs (rôles du brouillon), durée, langue, audio', count($tv['segments'] ?? []) === 3 && ($tv['segments'][1]['texte'] ?? null) === 'La vitrine viennoiserie est vide à dix heures.'
    && ($tv['locuteurs'] ?? null) === ['s1:speaker_0' => 'consultant', 's1:speaker_1' => 'franchise'] && ($tv['langue'] ?? null) === 'fra'
    && array_key_exists('duree', $tv) && array_key_exists('audioEffaceLe', $tv) && array_key_exists('derniereTrancheLe', $tv) && count($tv) === 7, json_encode($tv));

echo "Validé puis envoyé\n";
$r = putRapport($g1, ['valides' => ['reco'], 'qui' => 'Claire Bureau']);
verifie('un champ validé : 1 champ proposé à valider', http_response_code() === 200 && ($r['envoiBloque'] ?? null) === '1 champ proposé à valider', json_encode($r['envoiBloque'] ?? $r));
$r = putRapport($g1, ['valides' => ['reco', 'phrase'], 'qui' => 'Claire Bureau']);
$rb = rapportDe($g1)['brouillon'];
verifie('validé : statut valide, par et le posés', ($rb['reco']['statut'] ?? null) === 'valide' && ($rb['reco']['par'] ?? null) === 'Claire Bureau' && !empty($rb['reco']['le'])
    && ($rb['phrase']['statut'] ?? null) === 'valide' && ($rb['phrase']['par'] ?? null) === 'Claire Bureau', json_encode($rb));
verifie('… les valeurs restent celles proposées', brute($g1)['reco'] === 'Lancer une deuxième cuisson à 10 h.' && (rapportDe($g1)['phrase'] ?? null) === 'Une visite centrée sur la vitrine.');
verifie('… envoiBloque null', array_key_exists('envoiBloque', $r) && $r['envoiBloque'] === null, json_encode($r['envoiBloque'] ?? 'absent'));
$PARTIS = [];
$r = envoyerRapport($g1);
verifie('… l’envoi passe', http_response_code() === 200 && ($r['ok'] ?? null) === true && brute($g1)['rapport_statut'] === 'envoye' && count($PARTIS) === 1, json_encode([$r['error'] ?? null, $PARTIS]));
verifie('… le brouillon reste dans le rapport envoyé', (rapportDe($g1)['brouillon']['reco']['statut'] ?? null) === 'valide' && isset(rapportDe($g1)['envoi']), json_encode(rapportDe($g1)));

echo "Une proposition à côté ne bloque pas ; reprise, elle entre dans le champ\n";
$g2 = visiteAuBrouillon(['positif' => ['valeur' => 'L’équipe accueille bien.', 'passages' => [0]]], ['positif' => 'Écrit par le consultant']);
verifie('a côté ne bloque pas : envoi libre', (rapportDe($g2)['brouillon']['positif']['statut'] ?? null) === 'a_cote' && vaEnvoiBloque(brute($g2), time()) === null, json_encode(rapportDe($g2)['brouillon'] ?? null));
$r = putRapport($g2, ['repris' => ['positif'], 'qui' => 'Claire Bureau']);
$rb = rapportDe($g2)['brouillon'];
verifie('repris : la proposition dans le champ, statut valide', brute($g2)['positif'] === 'L’équipe accueille bien.' && ($rb['positif']['statut'] ?? null) === 'valide'
    && ($rb['positif']['par'] ?? null) === 'Claire Bureau' && ($r['contenu']['positif'] ?? null) === 'L’équipe accueille bien.', json_encode([brute($g2)['positif'], $rb]));
$g2b = visiteAuBrouillon(['causes' => ['valeur' => ['production'], 'passages' => [1]]], ['causes' => json_encode(['equipe'])]);
putRapport($g2b, ['repris' => ['causes', 'inconnu'], 'qui' => 'Claire Bureau']);
verifie('… repris sur les causes : la liste proposée remplace', json_decode((string) brute($g2b)['causes'], true) === ['production'] && (rapportDe($g2b)['brouillon']['causes']['statut'] ?? null) === 'valide', (string) brute($g2b)['causes']);
$PARTIS = [];
$r = envoyerRapport($g2);
verifie('… l’envoi passe', ($r['ok'] ?? null) === true && count($PARTIS) === 1, json_encode($r['error'] ?? null));

echo "Corriger un champ proposé le valide (Ruling L)\n";
$g3 = visiteAuBrouillon(['reco' => ['valeur' => 'Recommandation de l’IA.', 'passages' => [2]], 'diagnostic' => ['valeur' => 'Diagnostic de l’IA.', 'passages' => [1]],
    'sentiment' => ['valeur' => 4, 'passages' => [1]], 'causes' => ['valeur' => ['production', 'prix'], 'passages' => [1]], 'positif' => ['valeur' => 'Positif de l’IA.', 'passages' => [0]]]);
$r = putRapport($g3, ['reco' => 'Recommandation de l’IA.', 'sentiment' => 4, 'causes' => ['prix', 'production'], 'positif' => 'Positif de l’IA.', 'qui' => 'Claire Bureau']);
$rb = rapportDe($g3)['brouillon'];
verifie('la même valeur renvoyée (le formulaire entier) : toujours proposé', ($rb['reco']['statut'] ?? null) === 'propose' && ($rb['sentiment']['statut'] ?? null) === 'propose'
    && ($rb['causes']['statut'] ?? null) === 'propose' && ($rb['positif']['statut'] ?? null) === 'propose' && ($r['envoiBloque'] ?? null) === '5 champs proposés à valider', json_encode($rb));
$r = putRapport($g3, ['reco' => 'Recommandation corrigée par le bureau.', 'qui' => 'Paul Bureau']);
$rb = rapportDe($g3)['brouillon'];
verifie('PUT /suivi/rapport : un champ proposé corrigé passe valide, par qui', brute($g3)['reco'] === 'Recommandation corrigée par le bureau.' && ($rb['reco']['statut'] ?? null) === 'valide'
    && ($rb['reco']['par'] ?? null) === 'Paul Bureau' && !empty($rb['reco']['le']) && ($rb['reco']['valeur'] ?? null) === 'Recommandation de l’IA.', json_encode($rb['reco'] ?? null));
verifie('… les autres restent proposés', ($rb['diagnostic']['statut'] ?? null) === 'propose' && ($r['envoiBloque'] ?? null) === '4 champs proposés à valider', json_encode($r['envoiBloque'] ?? null));
putVisite($g3, ['diagnostic' => 'Diagnostic corrigé à la tablette.', 'sentiment' => 4, 'qui' => 'Marie Conseil']);
$rb = rapportDe($g3)['brouillon'];
verifie('PUT /visites/{id} (la tablette) : un champ proposé corrigé passe valide', brute($g3)['diagnostic'] === 'Diagnostic corrigé à la tablette.'
    && ($rb['diagnostic']['statut'] ?? null) === 'valide' && ($rb['diagnostic']['par'] ?? null) === 'Marie Conseil' && !empty($rb['diagnostic']['le']), json_encode($rb['diagnostic'] ?? null));
verifie('… le sentiment renvoyé tel quel reste proposé', ($rb['sentiment']['statut'] ?? null) === 'propose', json_encode($rb['sentiment'] ?? null));
putVisite($g3, ['positif' => '', 'causes' => ['equipe']]);
$rb = rapportDe($g3)['brouillon'];
// Revue finale, Important 1 : un champ vidé n'est pas une correction — la proposition reste dans la colonne, à valider.
verifie('… changé à la tablette : valide ; vidé : toujours proposé, la proposition gardée', ($rb['positif']['statut'] ?? null) === 'propose' && brute($g3)['positif'] === 'Positif de l’IA.'
    && ($rb['causes']['statut'] ?? null) === 'valide' && ($rb['causes']['par'] ?? null) === 'consultant', json_encode([brute($g3)['positif'], $rb]));

echo "Le brouillon du serveur ne se perd pas (Ruling M)\n";
$avant = rapportDe($g3)['brouillon'];
putRapport($g3, ['phrase' => 'Phrase du bureau.', 'brouillon' => ['sentiment' => ['statut' => 'valide', 'par' => 'pirate', 'valeur' => 1]], 'qui' => 'Claire Bureau']);
verifie('un corps qui porte sa clé brouillon : les entrées du serveur restent', rapportDe($g3)['brouillon'] === $avant && (rapportDe($g3)['phrase'] ?? null) === 'Phrase du bureau.', json_encode(rapportDe($g3)['brouillon']));
putRapport($g3, ['positif' => 'Autre chose', 'qui' => 'Claire Bureau']);
verifie('… un corps sans elle : les entrées restent', (rapportDe($g3)['brouillon']['sentiment'] ?? null) === $avant['sentiment'] && (rapportDe($g3)['brouillon']['reco'] ?? null) === $avant['reco'], json_encode(rapportDe($g3)['brouillon']));
putRapport($g3, ['brouillon' => null, 'qui' => 'Claire Bureau']);
verifie('… un corps qui l’efface (null) : elle reste', (rapportDe($g3)['brouillon']['sentiment']['statut'] ?? null) === 'propose', json_encode(rapportDe($g3)['brouillon'] ?? null));

echo "La transcription en cours bloque, 24 h sans brouillon débloquent\n";
$g4 = visiteEnregistree(); tranche($g4, 's1', '0', 'KKK');
Db::exec('UPDATE con_visite_transcription SET derniere_tranche_le = ? WHERE visite_id = ?', [$il(1), $g4]);
$PARTIS = [];
$r = envoyerRapport($g4);
verifie('transcription en cours : 409 « transcription en cours »', http_response_code() === 409 && ($r['error'] ?? null) === 'transcription en cours' && $PARTIS === [] && brute($g4)['rapport_statut'] === null, json_encode($r));
verifie('… la vue dit la dernière tranche (l’écran en tire l’heure du déblocage)', abs(strtotime((string) (vueRapport($g4)['transcription']['derniereTrancheLe'] ?? '')) - strtotime($il(1))) <= 5, json_encode(vueRapport($g4)['transcription'] ?? null));
vaMaj($g4, ['statut' => 'transcrite']);
verifie('… transcrite, brouillon pas encore écrit : toujours en cours', vaEnvoiBloque(brute($g4), time()) === 'transcription en cours' && vaSansBrouillon(brute($g4), time()) === false);
Db::exec('UPDATE con_visite_transcription SET derniere_tranche_le = ? WHERE visite_id = ?', [$il(25), $g4]);
verifie('24 h sans brouillon débloquent : envoi libre, sansBrouillon vrai', vaEnvoiBloque(brute($g4), time()) === null && vaSansBrouillon(brute($g4), time()) === true
    && (vueRapport($g4)['sansBrouillon'] ?? null) === true && array_key_exists('envoiBloque', vueRapport($g4)) && vueRapport($g4)['envoiBloque'] === null);
$r = envoyerRapport($g4);
verifie('… l’envoi passe', ($r['ok'] ?? null) === true && brute($g4)['rapport_statut'] === 'envoye', json_encode($r['error'] ?? null));
$g5 = visiteEnregistree(); tranche($g5, 's1', '0', 'LLL');
vaMaj($g5, ['statut' => 'echec', 'derniere_tranche_le' => $il(1)]);
verifie('deux échecs (echec) : envoi libre tout de suite, sansBrouillon vrai', vaEnvoiBloque(brute($g5), time()) === null && vaSansBrouillon(brute($g5), time()) === true);
$g6 = visiteEnregistree();
verifie('accord donné, aucune tranche reçue (Ruling C) : envoi libre', vaEnvoiBloque(brute($g6), time()) === null && vueRapport($g6)['transcription'] === null, json_encode(vueRapport($g6)['transcription']));
vaMaj($g6, ['statut' => 'a_transcrire', 'derniere_tranche_le' => $il(2)]);
verifie('… un fichier déposé il y a 2 h, à transcrire : en cours', vaEnvoiBloque(brute($g6), time()) === 'transcription en cours');
verifie('un rapport déjà envoyé n’est jamais bloqué', vaEnvoiBloque(['rapport_statut' => 'envoye'] + brute($g6), time()) === null);

echo "Sans accord rien ne change\n";
$g7 = (int) postVisite(['type' => 'reguliere'])['visite']['id'];
Db::exec('UPDATE con_visite SET statut = ? WHERE id = ?', ['terminee', $g7]);
$vue = vueRapport($g7);
verifie('sans accord rien ne change : envoiBloque null, transcription null, sansBrouillon faux, brouillon null', array_key_exists('envoiBloque', $vue) && $vue['envoiBloque'] === null
    && array_key_exists('transcription', $vue) && $vue['transcription'] === null && $vue['sansBrouillon'] === false && array_key_exists('brouillon', $vue) && $vue['brouillon'] === null,
    json_encode(array_intersect_key($vue, array_flip(['envoiBloque', 'sansBrouillon', 'brouillon', 'transcription']))));
$g8 = (int) postVisite(['type' => 'bilan'])['visite']['id'];
Db::exec('UPDATE con_visite SET statut = ? WHERE id = ?', ['terminee', $g8]);
verifie('… un type à rapport automatique sans accord : pareil', vaEnvoiBloque(brute($g8), time()) === null && vueRapport($g8)['transcription'] === null && vaSansBrouillon(brute($g8), time()) === false);
$PARTIS = [];
$r = envoyerRapport($g7);
verifie('… l’envoi passe comme avant', ($r['ok'] ?? null) === true && count($PARTIS) === 1, json_encode($r['error'] ?? null));

echo "L'horloge : un rapport au brouillon non relu n'est pas envoyé tel quel\n";
viSettingSet('suiviRegles', ['magasins' => ['s1' => ['email' => 'franchise@atelier.test']], 'delais' => ['rapportTard' => 'tel_quel', 'rapportHeures' => 48, 'odjAuto' => false, 'relanceLuJours' => 0]]);
$h1 = visiteAuBrouillon(['reco' => ['valeur' => 'Recommandation de l’IA.', 'passages' => [2]]]);
$h2 = (int) postVisite(['type' => 'reguliere'])['visite']['id'];
Db::exec('UPDATE con_visite SET statut = ?, rapport_statut = ?, termine_a = ? WHERE id IN (?, ?)', ['terminee', 'brouillon', $il(49), $h1, $h2]);
// Les autres visites du banc ne passent pas par l'horloge (aucune n'a de termine_a dépassé, celles d'ici exceptées).
Db::exec('UPDATE con_visite SET termine_a = NULL WHERE id NOT IN (?, ?)', [$h1, $h2]);
$PARTIS = []; $PUSH = []; $fait = [];
suHorloge($fait);
verifie('horloge ne part pas : 1 champ proposé, 49 h passées → pas d’envoi', brute($h1)['rapport_statut'] === 'brouillon' && brute($h1)['rapport_envoye_le'] === null, json_encode($fait));
verifie('… rappel1 posé', !empty(rapportDe($h1)['rappel1']) && empty(rapportDe($h1)['rappel2']), json_encode(rapportDe($h1)));
$txt = implode(' | ', array_map(static fn ($p) => $p['titre'] . ' : ' . $p['corps'], array_filter($PUSH, static fn ($p) => ($p['tag'] ?? '') === 'rapport-' . $h1)));
verifie('… son texte dit « brouillon non relu »', str_contains($txt, 'brouillon non relu'), $txt);
verifie('… le brouillon reste dans le rapport', (rapportDe($h1)['brouillon']['reco']['statut'] ?? null) === 'propose', json_encode(rapportDe($h1)));
verifie('une visite sans enregistrement part tel quel, comme avant', brute($h2)['rapport_statut'] === 'envoye' && ($fait['rapportsAuto'] ?? null) === 1 && ($fait['rapportsRappel'] ?? null) === 1, json_encode($fait));
Db::exec('UPDATE con_visite SET termine_a = ? WHERE id = ?', [$il(73), $h1]);
$PUSH = []; $fait = [];
suHorloge($fait);
$txt = implode(' | ', array_map(static fn ($p) => $p['titre'] . ' : ' . $p['corps'], array_filter($PUSH, static fn ($p) => ($p['tag'] ?? '') === 'rapport2-' . $h1)));
verifie('… 24 h plus tard, rappel2, toujours pas d’envoi', !empty(rapportDe($h1)['rappel2']) && brute($h1)['rapport_statut'] === 'brouillon' && str_contains($txt, 'brouillon non relu'), $txt . ' ' . json_encode($fait));
viSettingSet('suiviRegles', []);
$SMTP_ON = false;

echo "La note de visite au panel ne porte pas un texte de l'IA non relu\n";
viSettingSet('visitesSeuils', ['notePanel' => true]);
$n1 = visiteAuBrouillon(['reco' => ['valeur' => 'Recommandation de l’IA pour la note.', 'passages' => [2]], 'diagnostic' => ['valeur' => 'Diagnostic de l’IA pour la note.', 'passages' => [1]]]);
// Transcrite avant d'être close (vaPrete : en cours depuis 12 h) : le brouillon est écrit, puis la visite se termine.
Db::exec('UPDATE con_visite SET statut = ? WHERE id = ?', ['en_cours', $n1]);
$NOTES = [];
putVisite($n1, ['statut' => 'terminee']);
verifie('note au panel : reco et diagnostic proposés laissés de côté', count($NOTES) === 1 && !str_contains($NOTES[0], 'de l’IA pour la note') && !str_contains($NOTES[0], 'Recommandation :')
    && str_contains($NOTES[0], 'Visite '), json_encode($NOTES));
putRapport($n1, ['valides' => ['reco'], 'qui' => 'Claire Bureau']);
$NOTES = [];
vcNotePanel(brute($n1));
verifie('… validée, la recommandation y entre ; le diagnostic encore proposé, non', count($NOTES) === 1 && str_contains($NOTES[0], 'Recommandation : Recommandation de l’IA pour la note.')
    && !str_contains($NOTES[0], 'Diagnostic'), json_encode($NOTES));
$n2 = (int) postVisite(['type' => 'reguliere'])['visite']['id'];
Db::exec('UPDATE con_visite SET statut = ?, consultant_nom = ? WHERE id = ?', ['en_cours', 'Marie Conseil', $n2]);
$NOTES = [];
putVisite($n2, ['statut' => 'terminee', 'reco' => 'Reco du consultant.', 'diagnostic' => 'Diag du consultant.']);
$t2 = vcType('reguliere');
verifie('… une visite sans accord : la note comme avant', $NOTES === ['Visite ' . ($t2['nom'] ?? 'régulière') . ' du ' . date('d/m/Y', strtotime('2026-12-20')) . ' à ' . (viMagasins()['s1']['court'] ?? 's1')
    . " par Marie Conseil\nRecommandation : Reco du consultant.\nDiagnostic : Diag du consultant."], json_encode($NOTES));
viSettingSet('visitesSeuils', []);

echo "L'ordre du jour d'une visio à rapport automatique annonce l'enregistrement\n";
// Le paragraphe de la maquette apres-courriel.png (lot 3) : seulement en visio, et seulement pour un type à rapport automatique.
$PARA = 'Avec votre accord, la visio sera enregistrée pour écrire le rapport : nous vous le demanderons au début de l’appel. Les personnes présentes à l’écran sont enregistrées aussi. Le son est transcrit par ElevenLabs, qui le garde selon ses conditions habituelles ; chez nous, il est effacé dès la transcription faite. Sans accord, rien n’est enregistré.';
/** L'ordre du jour d'une visite, rendu par le code (sujets vides : la préparation n'est pas lue). */
function odj(int $id, string $l = 'fr'): array
{
    return suRendre(suModele('annonce', $l), suVarsVisite(brute($id), $l, ['points' => []]) + ['magasin' => 'Magasin A', 'lien' => 'https://cockpit.test/suivi/'], $l);
}
// Le Bilan au choix (sur place ou visio) pour ces trois visites.
envoie(tousLesTypes(['bilan' => ['rapportAuto' => true, 'mode' => 'au_choix']]));
$cv = (int) postVisite(['type' => 'bilan', 'mode' => 'visio', 'visio_lien' => 'https://meet.google.com/abc-defg-hij'])['visite']['id'];
$r = odj($cv);
verifie('courriel visio : le paragraphe de l’enregistrement, à la lettre', str_contains($r['texte'], $PARA) && str_contains($r['html'], htmlspecialchars($PARA, ENT_QUOTES, 'UTF-8')), $r['texte']);
$iV = strpos($r['texte'], 'visioconférence'); $iE = strpos($r['texte'], 'Avec votre accord'); $iS = strpos($r['texte'], 'Ce que nous regarderons');
verifie('… juste sous la ligne de visio, avant les sujets', $iV !== false && $iE !== false && $iS !== false && $iV < $iE && $iE < $iS, $r['texte']);
verifie('… dans la langue du franchisé (nl)', str_contains(odj($cv, 'nl')['texte'], 'Met uw toestemming') && !str_contains(odj($cv, 'nl')['texte'], 'Avec votre accord'), odj($cv, 'nl')['texte']);
$cs = (int) postVisite(['type' => 'bilan', 'mode' => 'sur_place'])['visite']['id'];
verifie('courriel visio : sur place, pas de paragraphe (ni de ligne vide)', !str_contains(odj($cs)['texte'], 'Avec votre accord') && !str_contains(odj($cs)['texte'], "\n\n\n"), odj($cs)['texte']);
envoie(tousLesTypes(['bilan' => ['rapportAuto' => false, 'mode' => 'au_choix']]));
$cn = (int) postVisite(['type' => 'bilan', 'mode' => 'visio', 'visio_lien' => 'https://meet.google.com/abc-defg-hij'])['visite']['id'];
verifie('courriel visio : un type sans rapport automatique, pas de paragraphe', !str_contains(odj($cn)['texte'], 'Avec votre accord') && str_contains(odj($cn)['texte'], 'visioconférence'), odj($cn)['texte']);
envoie(tousLesTypes(['bilan' => ['rapportAuto' => true, 'mode' => 'au_choix']]));
verifie('… la visio créée avant garde son rapport automatique figé', str_contains(odj($cv)['texte'], 'Avec votre accord'));
// Un texte réécrit dans Qui fait quoi avant le lot 3 n'a pas {enregistrement} : il s'y ajoute sous {visio}.
$t = suAvecEnregistrement(['sujet' => 'S', 'corps' => "Bonjour\n\nType : {type}.\n\n{visio}\n\n{photos}\n\nFin"]);
verifie('suAvecEnregistrement : inséré juste après {visio}', $t['corps'] === "Bonjour\n\nType : {type}.\n\n{visio}\n\n{enregistrement}\n\n{photos}\n\nFin", $t['corps']);
verifie('… laissé tel quel s’il y est déjà', suAvecEnregistrement(['corps' => "A\n\n{enregistrement}"])['corps'] === "A\n\n{enregistrement}");
verifie('la variable est déclarée au modèle annonce', in_array('enregistrement', suModelesDefaut()['annonce']['vars'], true));

echo "La phrase par défaut : la même partout (le cockpit n'envoie plus la phrase restée telle quelle)\n";
/** Une visite régulière terminée, sans rapport automatique. */
function visiteTerminee(): int
{
    $id = (int) postVisite(['type' => 'reguliere'])['visite']['id'];
    Db::exec('UPDATE con_visite SET consultant_nom = ?, statut = ? WHERE id = ?', ['Marie Conseil', 'terminee', $id]);
    return $id;
}
$vp = visiteTerminee();
putRapport($vp, ['reco' => 'Reco écrite au bureau.', 'qui' => 'Claire Bureau']);
$def = vueRapport($vp)['contenu']['phrase'];
verifie('enregistré sans sa phrase : rien de gardé, la vue donne la phrase par défaut', (rapportDe($vp)['phrase'] ?? '') === '' && str_starts_with($def, 'Régulière : '), json_encode([rapportDe($vp)['phrase'] ?? null, $def], JSON_UNESCAPED_UNICODE));
$gras = static fn (string $p): string => '<p style="font-size:14px;margin:0 0 14px"><b>' . htmlspecialchars($p, ENT_QUOTES, 'UTF-8') . '</b></p>';
$html = suRapportHtml(brute($vp), 'fr');
verifie('… le PDF et son aperçu (suRapportHtml) portent exactement la phrase de la vue', str_contains($html, $gras($def)), mb_substr($html, 0, 900));
verifie('… dans la langue du franchisé aussi (nl), la même phrase', str_contains(suRapportHtml(brute($vp), 'nl'), $gras($def)));
verifie('… le courriel (aperçu de la vue) aussi', str_contains((string) vueRapport($vp)['apercu']['texte'], $def));
$r = envoyerRapport($vp);
verifie('… envoyé tel quel (la phrase toujours pas gardée)', http_response_code() === 200 && brute($vp)['rapport_statut'] === 'envoye' && (rapportDe($vp)['phrase'] ?? '') === '', json_encode($r['error'] ?? null));
// La page du franchisé, sans le client mystère ni le scoring (leurs tables ne sont pas dans ce banc).
$regles0 = setting('suiviRegles', []);
viSettingSet('suiviRegles', $regles0 + ['voit' => ['msp' => false, 'scoring' => false]]);
$_GET = ['shop' => 's1', 'jeton' => suJeton('s1')]; http_response_code(200);
$pf = ep_suivi_franchise(); $_GET = [];
viSettingSet('suiviRegles', $regles0);
$sur = array_values(array_filter((array) ($pf['rapports'] ?? []), static fn ($x) => (int) $x['id'] === $vp));
verifie('… la page du franchisé aussi', count($sur) === 1 && $sur[0]['phrase'] === $def, json_encode($sur[0]['phrase'] ?? ($pf['error'] ?? null), JSON_UNESCAPED_UNICODE));
$vq = visiteTerminee();
putRapport($vq, ['phrase' => 'Une phrase gardée avant le 10/12.', 'qui' => 'Claire Bureau']);
$hq = suRapportHtml(brute($vq), 'fr');
verifie('une phrase enregistrée avant (l’ancien cockpit l’envoyait toujours) : rendue telle quelle', str_contains($hq, $gras('Une phrase gardée avant le 10/12.')) && vueRapport($vq)['contenu']['phrase'] === 'Une phrase gardée avant le 10/12.');

/* --- Revue finale du lot 3 : les correctifs --- */

/** La ligne d'une visite telle que l'horloge la lit (vaHorloge : la transcription et le statut de la visite). */
function ligneHorloge(int $id): array
{
    return Db::row('SELECT t.*, v.statut AS visite_statut FROM con_visite_transcription t JOIN con_visite v ON v.id = t.visite_id WHERE t.visite_id = ?', [$id]) ?? [];
}

echo "Revue finale 1 : un fichier déposé en pleine visite attend sa fin\n";
$f1 = visiteEnregistree('Marie Conseil', false);
morceau($f1, 'dep1', 0, 1, 'son de la visio');
verifie('déposé pendant la visite : à transcrire, mais l’horloge ne le prend pas', vaTranscription($f1)['statut'] === 'a_transcrire' && !vaPrete(ligneHorloge($f1), vaFichiers($f1), time()), json_encode(ligneHorloge($f1)));
Db::exec('UPDATE con_visite_transcription SET derniere_tranche_le = ? WHERE visite_id = ?', [$il(13), $f1]);
verifie('… 12 h plus tard, visite jamais close : l’horloge le prend', vaPrete(ligneHorloge($f1), vaFichiers($f1), time()));
Db::exec('UPDATE con_visite_transcription SET derniere_tranche_le = ? WHERE visite_id = ?', [$il(1), $f1]);
Db::exec('UPDATE con_visite SET statut = ? WHERE id = ?', ['terminee', $f1]);
verifie('… la visite terminée : l’horloge le prend', vaPrete(ligneHorloge($f1), vaFichiers($f1), time()));

echo "Revue finale 1 : « terminer » aux champs vides n’efface pas le brouillon\n";
$tv1 = visiteAuBrouillon(['positif' => ['valeur' => 'Positif proposé.', 'passages' => [0]], 'diagnostic' => ['valeur' => 'Diagnostic proposé.', 'passages' => [1]],
    'reco' => ['valeur' => 'Reco proposée.', 'passages' => [2]], 'causes' => ['valeur' => ['production'], 'passages' => [1]], 'sentiment' => ['valeur' => 3, 'passages' => [1]],
    'execution' => ['valeur' => 'raccourcis', 'passages' => [1]], 'clients' => ['valeur' => 'mitiges', 'passages' => [1]]]);
Db::exec('UPDATE con_visite SET statut = ? WHERE id = ?', ['en_cours', $tv1]);
// La tablette termine la visite avec son état local, rempli avant le brouillon : tous les champs vides.
putVisite($tv1, ['statut' => 'terminee', 'sentiment' => null, 'positif' => '', 'execution' => '', 'clients' => '', 'causes' => [], 'diagnostic' => '', 'reco' => '', 'qui' => 'Marie Conseil']);
$bv = brute($tv1); $rb = rapportDe($tv1)['brouillon'] ?? [];
verifie('PUT /visites « terminer » aux champs vides : les propositions restent dans les colonnes', $bv['statut'] === 'terminee' && $bv['positif'] === 'Positif proposé.' && $bv['diagnostic'] === 'Diagnostic proposé.'
    && $bv['reco'] === 'Reco proposée.' && json_decode((string) $bv['causes'], true) === ['production'] && (int) $bv['sentiment'] === 3 && $bv['execution'] === 'raccourcis' && $bv['clients'] === 'mitiges',
    json_encode(array_intersect_key($bv, array_flip(['positif', 'diagnostic', 'reco', 'causes', 'sentiment', 'execution', 'clients']))));
verifie('… toujours proposées, personne ne les a validées', count(array_filter($rb, static fn ($e) => ($e['statut'] ?? null) === 'propose' && ($e['par'] ?? null) === null)) === 7, json_encode($rb));
verifie('… l’envoi reste bloqué', vaEnvoiBloque(brute($tv1), time()) === '7 champs proposés à valider', var_export(vaEnvoiBloque(brute($tv1), time()), true));
$r = putRapport($tv1, ['positif' => '', 'phrase' => '', 'reco' => '', 'causes' => [], 'sentiment' => 0, 'qui' => 'Claire Bureau']);
$bv = brute($tv1); $rb = rapportDe($tv1)['brouillon'] ?? [];
verifie('PUT /suivi/rapport aux champs vides : rien d’effacé, rien de validé', $bv['positif'] === 'Positif proposé.' && $bv['reco'] === 'Reco proposée.' && (int) $bv['sentiment'] === 3
    && json_decode((string) $bv['causes'], true) === ['production'] && ($rb['positif']['statut'] ?? null) === 'propose' && ($rb['reco']['statut'] ?? null) === 'propose'
    && ($r['envoiBloque'] ?? null) === '7 champs proposés à valider', json_encode([$bv['positif'], $bv['reco'], $rb['positif'] ?? null, $r['envoiBloque'] ?? null]));
$tv2 = visiteAuBrouillon(['phrase' => ['valeur' => 'Phrase proposée.', 'passages' => [0]]]);
putRapport($tv2, ['phrase' => '', 'qui' => 'Claire Bureau']);
verifie('… la phrase vidée garde la proposition, toujours proposée', (rapportDe($tv2)['phrase'] ?? null) === 'Phrase proposée.' && (rapportDe($tv2)['brouillon']['phrase']['statut'] ?? null) === 'propose', json_encode(rapportDe($tv2)));
putRapport($tv2, ['phrase' => 'Phrase du bureau.', 'qui' => 'Claire Bureau']);
verifie('… corrigée par un texte : validée (Ruling L)', (rapportDe($tv2)['phrase'] ?? null) === 'Phrase du bureau.' && (rapportDe($tv2)['brouillon']['phrase']['statut'] ?? null) === 'valide');
// Le piège du champ vidé puis « Valider » (Sam, 11/12/2026) : vider ET valider, c'est vouloir le champ vide.
$tv3 = visiteAuBrouillon(['reco' => ['valeur' => 'Reco proposée.', 'passages' => [2]], 'positif' => ['valeur' => 'Positif proposé.', 'passages' => [0]],
    'phrase' => ['valeur' => 'Phrase proposée.', 'passages' => [0]], 'causes' => ['valeur' => ['production'], 'passages' => [1]]]);
$r = putRapport($tv3, ['reco' => '', 'valides' => ['reco'], 'qui' => 'Claire Bureau']);
$rb = rapportDe($tv3)['brouillon'] ?? [];
verifie('reco vidée puis « Valider » : le champ reste vide, validé au nom du bureau', in_array(brute($tv3)['reco'], [null, ''], true)
    && ($rb['reco']['statut'] ?? null) === 'valide' && ($rb['reco']['par'] ?? null) === 'Claire Bureau', json_encode([brute($tv3)['reco'], $rb['reco'] ?? null]));
verifie('… les autres champs proposés ne bougent pas, l’envoi attend encore 3 champs', brute($tv3)['positif'] === 'Positif proposé.' && ($rb['positif']['statut'] ?? null) === 'propose'
    && ($r['envoiBloque'] ?? null) === '3 champs proposés à valider', json_encode([$rb['positif'] ?? null, $r['envoiBloque'] ?? null]));
putRapport($tv3, ['phrase' => '', 'causes' => [], 'valides' => ['phrase', 'causes'], 'qui' => 'Claire Bureau']);
$rb = rapportDe($tv3)['brouillon'] ?? [];
verifie('… la phrase et les causes vidées puis validées : vides, validées', (rapportDe($tv3)['phrase'] ?? '') === '' && brute($tv3)['causes'] === null
    && ($rb['phrase']['statut'] ?? null) === 'valide' && ($rb['causes']['statut'] ?? null) === 'valide', json_encode([rapportDe($tv3)['phrase'] ?? null, brute($tv3)['causes'], $rb['phrase'] ?? null, $rb['causes'] ?? null]));
putRapport($tv3, ['positif' => '', 'qui' => 'Claire Bureau']);
verifie('… vidé sans « Valider » (Enregistrer) : la proposition revient, toujours proposée', brute($tv3)['positif'] === 'Positif proposé.' && ((rapportDe($tv3)['brouillon']['positif']['statut'] ?? null) === 'propose'));
$r = putRapport($tv3, ['valides' => ['positif'], 'qui' => 'Claire Bureau']);
verifie('… « Valider » sans rien changer : le texte proposé validé, l’envoi libre', brute($tv3)['positif'] === 'Positif proposé.' && (rapportDe($tv3)['brouillon']['positif']['statut'] ?? null) === 'valide'
    && ($r['envoiBloque'] ?? null) === null, json_encode($r['envoiBloque'] ?? null));

echo "Revue finale 2 : le fichier déposé arrive en morceaux de 5 Mo\n";
$m1 = visiteEnregistree('Marie Conseil', false);
$r = morceau($m1, 'dep2', 2, 3, 'CCC');
verifie('morceau 2 / 3 reçu en premier : 200, f1-00002, pas encore à transcrire', http_response_code() === 200 && vaFichiers($m1) === ['f1-00002.mp4'] && vaTranscription($m1)['statut'] === 'enregistrement'
    && ($r['recus'] ?? null) === 1 && ($r['total'] ?? null) === 3, json_encode([$r, fichiers($m1), vaTranscription($m1)['statut'] ?? null]));
verifie('… segments attendus : f1 = 3', (json_decode((string) vaTranscription($m1)['segments_attendus'], true)['f1'] ?? null) === 3, (string) vaTranscription($m1)['segments_attendus']);
morceau($m1, 'dep2', 0, 3, 'AAA');
$r = morceau($m1, 'dep2', 0, 3, 'autre chose');
verifie('le morceau 0 rejoué : 200, déjà reçu, pas réécrit', http_response_code() === 200 && !empty($r['deja']) && file_get_contents(vaChemin($m1) . '/f1-00000.mp4') === 'AAA', json_encode($r));
verifie('… toujours pas à transcrire (2 / 3)', vaTranscription($m1)['statut'] === 'enregistrement');
$r = morceau($m1, 'dep2', 1, 3, 'BBB');
verifie('le dernier morceau : à transcrire', http_response_code() === 200 && vaTranscription($m1)['statut'] === 'a_transcrire' && ($r['complet'] ?? null) === true, json_encode($r));
verifie('… trois morceaux du segment f1, dans l’ordre', array_keys(vaSegments($m1)) === ['f1'] && array_values(vaSegments($m1)['f1']) === ['f1-00000.mp4', 'f1-00001.mp4', 'f1-00002.mp4'], json_encode(vaSegments($m1)));
$r = morceau($m1, 'dep2', 1, 3, 'BBB');
verifie('un morceau rejoué après le dernier : 200, rien ne change', http_response_code() === 200 && !empty($r['deja']) && vaTranscription($m1)['statut'] === 'a_transcrire');
$r = morceau($m1, 'dep2', 3, 3, 'x');
verifie('index hors du total : 422', http_response_code() === 422, json_encode($r));
$r = morceau($m1, 'dep2', 0, 0, 'x');
verifie('total nul : 422', http_response_code() === 422, json_encode($r));
$r = morceau($m1, '../x', 0, 1, 'x');
verifie('dépôt illisible : 422', http_response_code() === 422, json_encode($r));
$r = morceau($m1, 'dep9', 0, 2, str_repeat('a', 5 * 1048576 + 1));
verifie('un morceau de plus de 5 Mo : 413, son message', http_response_code() === 413 && str_contains((string) ($r['error'] ?? ''), '5 Mo'), json_encode($r));
$r = morceau($m1, 'dep9', 0, 2, 'x', 'text/plain');
verifie('un morceau qui n’est pas du son : 415', http_response_code() === 415, json_encode($r));
$r = morceau($m1, 'dep9', 0, 2, 'x', 'video/mp4');
verifie('video/mp4 accepté', http_response_code() === 200, json_encode($r));
verifie('les refus n’écrivent rien ; un nouveau dépôt remplace l’ancien f1 et n’est plus à transcrire', fichiers($m1) === ['.depot', 'f1-00000.mp4'] && vaTranscription($m1)['statut'] === 'enregistrement',
    json_encode([fichiers($m1), vaTranscription($m1)['statut']]));
morceau($m1, 'dep9', 1, 2, 'DDD', 'video/mp4');
verifie('… complet : à transcrire', vaTranscription($m1)['statut'] === 'a_transcrire');
Db::exec('UPDATE con_visite SET statut = ? WHERE id = ?', ['terminee', $m1]);
$m2 = visiteEnregistree();
morceau($m2, 'dep3', 1, 3, 'deux-'); morceau($m2, 'dep3', 2, 3, 'trois'); morceau($m2, 'dep3', 0, 3, 'un-');
$APPELS = []; $REPONSES = [[200, scribe([['bonjour', 0.0, 1.0, 'speaker_0']])]];
$r = vaTranscrire($m2);
verifie('transcrit : un seul fichier f1, ses morceaux recollés dans l’ordre', $r['ok'] === true && count($APPELS) === 1 && ($APPELS[0]['contenu'] ?? null) === 'un-deux-trois' && ($APPELS[0]['mime'] ?? null) === 'audio/mp4',
    json_encode([$r, array_map(static fn ($a) => [$a['contenu'], $a['mime']], $APPELS)]));
verifie('… l’audio effacé', !is_dir(vaChemin($m2)) && !empty(vaTranscription($m2)['audio_efface_le']));
$r = morceau($m2, 'dep3', 2, 3, 'trois');
verifie('… un morceau en retard après la transcription : 200, rien d’écrit', http_response_code() === 200 && !empty($r['ignoree']) && !is_dir(vaChemin($m2)) && vaTranscription($m2)['statut'] === 'transcrite', json_encode($r));
$r = morceau($m2, 'dep4', 0, 1, 'nouveau');
verifie('… un nouveau dépôt après la transcription : gardé, à transcrire de nouveau', http_response_code() === 200 && vaTranscription($m2)['statut'] === 'a_transcrire' && vaTranscription($m2)['audio_efface_le'] === null, json_encode($r));
finSegments($m2, ['s1abcd' => 1]);
verifie('la fin de la tablette garde le f1 attendu', (json_decode((string) vaTranscription($m2)['segments_attendus'], true) ?? null) === ['f1' => 1, 's1abcd' => 1], (string) vaTranscription($m2)['segments_attendus']);

echo "Deux dépôts de fichier en même temps (Sam, 11/12/2026)\n";
function morceauxDe(int $m): array { return array_values(preg_grep('/^f1-/', fichiers($m))); }
$m4 = visiteEnregistree('Marie Conseil', false);
morceau($m4, 'depa', 0, 3, 'A0'); morceau($m4, 'depa', 1, 3, 'A1');
$r = morceau($m4, 'depb', 0, 2, 'B0');
verifie('un second dépôt commence (morceau 0) : il remplace le premier', http_response_code() === 200 && morceauxDe($m4) === ['f1-00000.mp4'] && file_get_contents(vaChemin($m4) . '/f1-00000.mp4') === 'B0'
    && (vaDepot(vaChemin($m4))['depot'] ?? null) === 'depb', json_encode([$r, fichiers($m4)]));
$r = morceau($m4, 'depa', 2, 3, 'A2');
verifie('… le morceau suivant du premier : 409 « remplacé », rien d’écrit, le second intact', http_response_code() === 409 && !empty($r['remplace']) && str_contains((string) ($r['error'] ?? ''), 'Un autre fichier')
    && morceauxDe($m4) === ['f1-00000.mp4'] && file_get_contents(vaChemin($m4) . '/f1-00000.mp4') === 'B0' && (vaDepot(vaChemin($m4))['depot'] ?? null) === 'depb', json_encode([$r, fichiers($m4)]));
$r = morceau($m4, 'depb', 1, 2, 'B1');
verifie('… le second se termine : complet, à transcrire', http_response_code() === 200 && ($r['complet'] ?? null) === true && vaTranscription($m4)['statut'] === 'a_transcrire', json_encode($r));
$r = morceau($m4, 'depa', 1, 3, 'A1');
verifie('… un rejeu tardif du premier : toujours 409, le second gardé', http_response_code() === 409 && morceauxDe($m4) === ['f1-00000.mp4', 'f1-00001.mp4'] && vaTranscription($m4)['statut'] === 'a_transcrire', json_encode([$r, fichiers($m4)]));
$m5 = visiteEnregistree('Marie Conseil', false);
morceau($m5, 'depc', 0, 3, 'C0');
$r = morceau($m5, 'depc', 1, 2, 'C1');
verifie('un morceau du même dépôt avec un autre total : 422, rien d’écrit, pas complet', http_response_code() === 422 && morceauxDe($m5) === ['f1-00000.mp4'] && vaTranscription($m5)['statut'] === 'enregistrement', json_encode([$r, fichiers($m5)]));

echo "La taille maximale d'un dépôt (Sam, 11/12/2026)\n";
$m6 = visiteEnregistree('Marie Conseil', false);
$r = morceau($m6, 'depd', 0, 205, 'D0');
verifie('205 morceaux annoncés (plus de 1 Go par défaut) : 413 dès le premier, rien d’écrit', http_response_code() === 413 && ($r['error'] ?? null) === 'fichier trop lourd : 1 Go au plus'
    && morceauxDe($m6) === [] && vaDepot(vaChemin($m6)) === null, json_encode([$r, fichiers($m6)]));
$r = morceau($m6, 'depd', 0, 204, 'D0');
verifie('… 204 morceaux (1 020 Mo) : acceptés', http_response_code() === 200 && morceauxDe($m6) === ['f1-00000.mp4'], json_encode($r));
Db::exec('INSERT INTO ceo_app_setting (k, value) VALUES (?, ?)', ['visitesAudioFichierMo', '10']);
$r = morceau($m6, 'depe', 0, 3, 'E0');
verifie('… le plafond se règle (visitesAudioFichierMo = 10 : 3 morceaux refusés, « 10 Mo au plus »)', http_response_code() === 413 && ($r['error'] ?? null) === 'fichier trop lourd : 10 Mo au plus'
    && morceauxDe($m6) === ['f1-00000.mp4'] && (vaDepot(vaChemin($m6))['depot'] ?? null) === 'depd', json_encode([$r, fichiers($m6)]));
$r = morceau($m6, 'depe', 0, 2, 'E0');
verifie('… 2 morceaux sous 10 Mo : acceptés', http_response_code() === 200, json_encode($r));
Db::exec('DELETE FROM ceo_app_setting WHERE k = ?', ['visitesAudioFichierMo']);

echo "Les formats rares d'un fichier déposé (Sam, 11/12/2026)\n";
foreach ([['audio/x-aac', 'aac', 'audio/aac'], ['audio/vnd.dlna.adts', 'aac', 'audio/aac'], ['audio/aiff', 'aiff', 'audio/aiff'], ['audio/x-aiff', 'aiff', 'audio/aiff'],
    ['audio/x-ms-wma', 'wma', 'audio/x-ms-wma'], ['audio/x-caf', 'caf', 'audio/x-caf'], ['audio/x-matroska', 'mka', 'audio/x-matroska']] as [$mime, $ext, $envoye]) {
    $mr = visiteEnregistree('Marie Conseil', false);
    morceau($mr, 'rare', 0, 1, 'son ' . $mime, $mime);
    Db::exec('UPDATE con_visite SET statut = ? WHERE id = ?', ['terminee', $mr]);
    $APPELS = []; $REPONSES = [[200, scribe([['bonjour', 0.0, 1.0, 'speaker_0']])]];
    $r = vaTranscrire($mr);
    verifie("$mime : gardé en .$ext, envoyé à Scribe en $envoye (visite.$ext)", $r['ok'] === true && ($APPELS[0]['ext'] ?? null) === $ext && ($APPELS[0]['mime'] ?? null) === $envoye,
        json_encode([$r, $APPELS[0]['ext'] ?? null, $APPELS[0]['mime'] ?? null]));
}
$mr = visiteEnregistree('Marie Conseil', false);
morceau($mr, 'inco', 0, 1, 'son inconnu', 'audio/x-nouveau-son');
Db::exec('UPDATE con_visite SET statut = ? WHERE id = ?', ['terminee', $mr]);
$APPELS = []; $REPONSES = [[200, scribe([['bonjour', 0.0, 1.0, 'speaker_0']])]];
$r = vaTranscrire($mr);
verifie('une sorte audio/* inconnue : l’extension tirée de son nom (nouve), jamais .audio ni « audio/webm » ; Scribe reconnaît le contenu', $r['ok'] === true && ($APPELS[0]['ext'] ?? null) === 'nouve'
    && ($APPELS[0]['mime'] ?? null) === 'application/octet-stream', json_encode([$r, $APPELS[0]['ext'] ?? null, $APPELS[0]['mime'] ?? null]));

echo "Deux tablettes sur la même visite (Sam, 12/12/2026)\n";
$dt = visiteEnregistree();
tranche($dt, 's1aaaa', '0', 'A0'); tranche($dt, 's1aaaa', '1', 'A1');
tranche($dt, 's1bbbb', '0', 'B0');
Db::exec('UPDATE con_visite SET statut = ? WHERE id = ?', ['terminee', $dt]);
finSegments($dt, ['s1bbbb' => 1]);
verifie('la tablette B s’arrête la première : son segment attendu, celui de A (reçu, sans fin) fait attendre', (json_decode((string) vaTranscription($dt)['segments_attendus'], true) ?? null) === ['s1bbbb' => 1]
    && !vaPrete(ligneHorloge($dt), vaFichiers($dt), time()), (string) vaTranscription($dt)['segments_attendus']);
finSegments($dt, ['s1aaaa' => 3]);
verifie('… A s’arrête ensuite (3 tranches) : les deux segments attendus, B n’est pas oublié', (json_decode((string) vaTranscription($dt)['segments_attendus'], true) ?? null) == ['s1bbbb' => 1, 's1aaaa' => 3],
    (string) vaTranscription($dt)['segments_attendus']);
verifie('… la 3e tranche de A pas encore là : pas prête', !vaPrete(ligneHorloge($dt), vaFichiers($dt), time()));
finSegments($dt, ['s1bbbb' => 1]);
verifie('… B renvoie sa fin (réseau revenu) : A reste attendu', (json_decode((string) vaTranscription($dt)['segments_attendus'], true)['s1aaaa'] ?? null) === 3, (string) vaTranscription($dt)['segments_attendus']);
tranche($dt, 's1aaaa', '2', 'A2');
verifie('… la dernière tranche de A arrive : prête, les deux tablettes transcrites', vaPrete(ligneHorloge($dt), vaFichiers($dt), time()) && array_keys(vaSegments($dt)) === ['s1aaaa', 's1bbbb'], json_encode(array_keys(vaSegments($dt))));
$dt2 = visiteEnregistree();
tranche($dt2, 's1cccc', '0', 'C0'); tranche($dt2, 's1dddd', '0', 'D0');
Db::exec('UPDATE con_visite SET statut = ? WHERE id = ?', ['terminee', $dt2]);
finSegments($dt2, ['s1cccc' => 1]);
Db::exec('UPDATE con_visite_transcription SET derniere_tranche_le = ? WHERE visite_id = ?', [$il(3), $dt2]);
verifie('une tablette qui n’envoie jamais sa fin : prête 2 h après la dernière tranche (comme avant)', vaPrete(ligneHorloge($dt2), vaFichiers($dt2), time()));

echo "Revue finale 3 : deux segments du même numéro ne se confondent pas\n";
$n3 = visiteEnregistree();
tranche($n3, 's1k2x9', '0', 'tablette A'); tranche($n3, 's1b7q3', '0', 'tablette B'); tranche($n3, 's10a000', '0', 'dix'); tranche($n3, 's2zzzz', '0', 'deux');
verifie('deux segments s1 de parts différentes : deux fichiers', in_array('s1k2x9-00000.webm', fichiers($n3), true) && in_array('s1b7q3-00000.webm', fichiers($n3), true)
    && file_get_contents(vaChemin($n3) . '/s1k2x9-00000.webm') === 'tablette A' && file_get_contents(vaChemin($n3) . '/s1b7q3-00000.webm') === 'tablette B', json_encode(fichiers($n3)));
morceau($n3, 'dep5', 0, 1, 'fichier');
verifie('… l’ordre : f1, puis par numéro (s1…, s2…, s10…), puis par la part tirée au sort', array_keys(vaSegments($n3)) === ['f1', 's1b7q3', 's1k2x9', 's2zzzz', 's10a000'], json_encode(array_keys(vaSegments($n3))));
verifie('… un ancien nom sans part tirée au sort se range avec son numéro', (static function (): bool {
    $d = vaDossier(4250); foreach (['s2-00000.webm', 's1-00000.webm', 's1abcd-00000.webm', 's12-00000.webm'] as $x) { file_put_contents($d . '/' . $x, 'x'); }
    $k = array_keys(vaSegments(4250)); vaEffacer(4250);
    return $k === ['s1', 's1abcd', 's2', 's12'];
})());

echo "Revue finale 6 : audio_efface_le seulement quand l'audio est vraiment effacé\n";
$e6 = visiteEnregistree();
tranche($e6, 's1abcd', '0', 'son'); finSegments($e6, ['s1abcd' => 1]);
// Un sous-dossier non vide : rmdir échoue, le dossier de la visite reste.
@mkdir(vaChemin($e6) . '/coince', 0700); file_put_contents(vaChemin($e6) . '/coince/x', 'x');
$REPONSES = [[200, scribe([['bonjour', 0.0, 1.0, 'speaker_0']])]];
$r = vaTranscrire($e6);
verifie('transcrite, l’effacement raté : audio_efface_le pas posé', $r['ok'] === true && vaTranscription($e6)['statut'] === 'transcrite' && is_dir(vaChemin($e6)) && vaTranscription($e6)['audio_efface_le'] === null,
    json_encode([$r, vaTranscription($e6)['audio_efface_le']]));
@unlink(vaChemin($e6) . '/coince/x'); @rmdir(vaChemin($e6) . '/coince');
vaPurger(time());
verifie('… la purge l’efface ensuite et le pose', !is_dir(vaChemin($e6)) && !empty(vaTranscription($e6)['audio_efface_le']));

echo "Effacer une visite efface son audio\n";
http_response_code(200); $GLOBALS['corps'] = ['qui' => 'Claire Bureau'];
$r = wr_visites_delete((string) $v5);
verifie('DELETE /visites/{id} : la ligne de transcription et le dossier partent', http_response_code() === 200 && vaTranscription($v5) === null && !is_dir(vaChemin($v5)), json_encode($r));
$c = viRemiseCompte();
http_response_code(200); $GLOBALS['corps'] = ['confirmer' => 'EFFACER', 'attendu' => $c['visites'], 'qui' => 'Claire Bureau'];
$r = wr_visites_remise();
verifie('remise à zéro : plus aucune transcription ni dossier', http_response_code() === 200 && Db::row('SELECT COUNT(*) n FROM con_visite_transcription')['n'] == 0
    && !is_dir(vaChemin($vc)) && !is_dir(vaChemin($auto)), json_encode($r));

echo "\n$ok réussi(s), $ko en échec\n";
exit($ko === 0 ? 0 : 1);
