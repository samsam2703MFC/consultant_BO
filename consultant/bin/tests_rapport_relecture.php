#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * La relecture du rapport au bureau (18/12/2026, consultant/src/rapport_relecture.php) — sur une base SQLite, sans réseau
 * (l'IA est remplacée : Anthropic::$transport).
 *
 *   php consultant/bin/tests_rapport_relecture.php
 *
 * Ce qui doit rester vrai : le franchisé lit toute la checklist, module par module, avec la réponse et le commentaire ; un
 * commentaire relu et validé remplace celui de la tablette partout, sans toucher la tablette ; la note d'un produit contrôlé
 * se valide, son score ne change jamais ; « Corriger via IA » ne fait que proposer ; rien ne se relit après l'envoi.
 */

ob_start();
set_error_handler(static fn (int $n, string $m): bool => str_contains($m, 'http_response_code'), E_WARNING);

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

// --- doublures : une base SQLite (celle de tests_visites_rapport_auto.php), le corps de la requête, le journal -------------
final class Db
{
    public static ?PDO $p = null;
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
function ep_stores(): array
{
    return [['id' => 's1', 'nom' => 'Atelier - Test', 'status' => 'Ouvert', 'zone' => 'Bruxelles'], ['id' => 's2', 'nom' => 'Atelier - Voisin', 'status' => 'Ouvert', 'zone' => 'Bruxelles']];
}
function ep_consultants(): array { return []; }
function rapBaseUrl(): string { return 'https://cockpit.test'; }
final class Smtp
{
    public static ?string $lastError = null;
    public static function configured(): bool { return false; }
    public static function envoyer(string $a, string $sujet, string $html, array $pieces = [], string $texte = '', array $cc = []): bool { return true; }
}
function pushDiffuser(string $cible, array $m): void {}
function notePanelDeposer($shopId, string $type, string $texte, string $contexte): array { return ['id' => 1]; }

require __DIR__ . '/../src/visites.php';
require __DIR__ . '/../src/visites_questions.php';
require __DIR__ . '/../src/visites_cadre.php';
require __DIR__ . '/../src/suivi.php';
require __DIR__ . '/../src/rapport_relecture.php';
function erpCle(string $k): string { return ''; }
Db::exec('CREATE TABLE ceo_app_setting (k TEXT PRIMARY KEY, value TEXT)');
Db::exec('CREATE TABLE con_scoring_msp (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_id TEXT, le TEXT, passage_le TEXT, montrer INTEGER DEFAULT 1, obtenu REAL, maximum REAL, rubriques TEXT, fichier TEXT, suites TEXT)');
// Les contrôles qualité (autocontrole.php, pas chargé ici) : ce que la relecture lit.
Db::exec('CREATE TABLE con_aq_controle (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_id TEXT, visite_id INTEGER)');
ensureVisites();
ensureSuivi();
viSettingSet('suiviRegles', ['voit' => ['scoring' => false]]);

$IA_APPELS = []; $IA_REPONSES = [];
Anthropic::$transport = static function (array $corps, array $entetes): array {
    $GLOBALS['IA_APPELS'][] = $corps;
    return array_shift($GLOBALS['IA_REPONSES']) ?? [500, ['error' => ['message' => 'aucune réponse prévue par le banc']]];
};
function ia(array $json): array
{
    return [200, ['model' => 'claude-essai', 'stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode($json, JSON_UNESCAPED_UNICODE)]],
        'usage' => ['input_tokens' => 100, 'output_tokens' => 50]]];
}
function appel(callable $f, array $corps): array { $GLOBALS['corps'] = $corps; http_response_code(200); $r = $f(); return [http_response_code(), $r]; }

/** Une visite terminée, sa checklist gelée (deux modules), son rapport dans l'état donné. */
function visite(?string $rapport): int
{
    $ck = [['id' => 'vitrine', 'nom' => 'Vitrine sucrée', 'nom_nl' => 'Zoete vitrine', 'points' => [
            ['ref' => 'buches', 'libelle' => 'Bûches — aspect', 'libelle_nl' => 'Kerststammen — uitzicht', 'type' => 'etat'],
            ['ref' => 'eclairs', 'libelle' => 'Éclairs — glaçage net', 'type' => 'etat'],
            ['ref' => 'gants', 'libelle' => 'État des gants', 'type' => 'choix', 'choix' => [['code' => 'neufs', 'fr' => 'Neufs', 'nl' => 'Nieuw'], ['code' => 'uses', 'fr' => 'Usés', 'nl' => 'Versleten']]]]],
        ['id' => 'hygiene', 'nom' => 'Hygiène', 'points' => [['ref' => 'plans', 'libelle' => 'Plans de travail propres', 'type' => 'etat'], ['ref' => 'vide', 'libelle' => 'Jamais répondu', 'type' => 'etat']]]];
    Db::exec('INSERT INTO con_visite (shop_id, type_code, prevu_le, debut_h, duree_min, consultant_nom, statut, mode, rapport_statut, rapport, rapport_envoye_le, checklist, cree_le, maj_le)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)', ['s1', 'reguliere', date('Y-m-d', strtotime('-1 day')), '10:00', 90, 'Marie Conseil', 'terminee', 'sur_place', $rapport, json_encode(['reco' => 'Une reco.']),
        $rapport === 'envoye' ? date('Y-m-d H:i:s') : null, json_encode($ck), date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
    $id = (int) Db::pdo()->lastInsertId();
    foreach ([['hygiene', 'plans', 'Plans de travail propres', 'ok', null, 'propre mais le frigo 2 est sale deriere'], ['vitrine', 'eclairs', 'Éclairs — glaçage net', 'ko', null, 'glacage terne'],
        ['vitrine', 'buches', 'Bûches — aspect', 'ok', null, ''], ['vitrine', 'gants', 'État des gants', '', '"uses"', 'a changer']] as [$m, $ref, $lib, $etat, $rep, $com]) {
        Db::exec('INSERT INTO con_visite_point (visite_id, module, point_ref, libelle, etat, reponse, commentaire, maj_le) VALUES (?,?,?,?,?,?,?,?)', [$id, $m, $ref, $lib, $etat, $rep, $com, date('Y-m-d H:i:s')]);
    }
    return $id;
}
$cols = array_column(Db::rows('PRAGMA table_info(con_visite_point)'), 'name');
$manque = array_diff(['visite_id', 'module', 'point_ref', 'libelle', 'etat', 'reponse', 'commentaire', 'maj_le'], $cols);
if ($manque) { echo 'colonnes absentes de con_visite_point : ' . implode(', ', $manque) . "\n"; ob_end_flush(); exit(1); }

$v = visite('brouillon');
$vEnvoye = visite('envoye');

echo "La checklist entière\n";
$pts = suChecklistPoints(Db::row('SELECT * FROM con_visite WHERE id = ?', [$v]));
verifie('tous les points répondus, dans l\'ordre des modules ; un point sans réponse n\'y est pas', array_column($pts, 'ref') === ['buches', 'eclairs', 'gants', 'plans'], json_encode(array_column($pts, 'ref')));
$ck = suChecklistBilan(Db::row('SELECT * FROM con_visite WHERE id = ?', [$v]));
verifie('le bilan : 2 conformes sur 3, l\'écart et sa réponse', $ck['ok'] === 2 && $ck['total'] === 3 && count($ck['ecarts']) === 1 && $ck['ecarts'][0]['ref'] === 'eclairs' && $ck['ecarts'][0]['commentaire'] === 'glacage terne', json_encode($ck['ecarts']));
$fr = suChecklistFranchise(Db::row('SELECT * FROM con_visite WHERE id = ?', [$v]), 'nl');
verifie('le franchisé : module par module, dans sa langue, conformes sur total', $fr[0]['nom'] === 'Zoete vitrine' && $fr[0]['ok'] === 1 && $fr[0]['total'] === 2 && $fr[0]['ecarts'] === 1
    && $fr[1]['nom'] === 'Hygiène' && $fr[1]['ok'] === 1 && $fr[1]['ecarts'] === 0, json_encode($fr, JSON_UNESCAPED_UNICODE));
verifie('… chaque point : libellé, réponse lue, commentaire', $fr[0]['points'][0]['libelle'] === 'Kerststammen — uitzicht' && $fr[0]['points'][2]['reponse'] === 'Versleten'
    && $fr[0]['points'][2]['commentaire'] === 'a changer' && $fr[0]['points'][1]['ecart'] === true);
$vu = suRapportFranchiseVue(Db::row('SELECT * FROM con_visite WHERE id = ?', [$vEnvoye]), 'fr');
verifie('le rapport du franchisé porte la checklist entière (et garde ok / total)', $vu['checklist']['ok'] === 2 && $vu['checklist']['total'] === 3 && count($vu['checklist']['modules']) === 2);

echo "Les commentaires relus\n";
[$st, $r] = appel(fn () => wr_suivi_rapport_commentaires((string) $v), ['commentaires' => ['plans' => 'Propre, mais le frigo 2 est sale derrière.', 'eclairs' => '  glacage terne ']]);
$vv = Db::row('SELECT * FROM con_visite WHERE id = ?', [$v]);
verifie('validés : gardés dans le rapport', $st === 200 && rrlCommentaires($vv) === ['plans' => 'Propre, mais le frigo 2 est sale derrière.'], json_encode(rrlCommentaires($vv), JSON_UNESCAPED_UNICODE));
verifie('… remis tel que la tablette l\'avait : pas de version relue', !array_key_exists('eclairs', rrlCommentaires($vv)));
verifie('… lus partout à la place de celui de la tablette', suChecklistPoints($vv)[3]['commentaire'] === 'Propre, mais le frigo 2 est sale derrière.' && suChecklistPoints($vv)[3]['corrige'] === true
    && $r['checklist']['points'][3]['commentaire'] === 'Propre, mais le frigo 2 est sale derrière.');
verifie('… la tablette n\'est pas touchée', Db::row('SELECT commentaire FROM con_visite_point WHERE visite_id = ? AND point_ref = ?', [$v, 'plans'])['commentaire'] === 'propre mais le frigo 2 est sale deriere');
[$st] = appel(fn () => wr_suivi_rapport_commentaires((string) $v), ['commentaires' => ['inconnu' => 'x']]);
verifie('un point qui n\'est pas de la visite : 422', $st === 422);
[$st] = appel(fn () => wr_suivi_rapport_commentaires((string) $vEnvoye), ['commentaires' => ['plans' => 'x']]);
verifie('après l\'envoi : 409', $st === 409);
// Le rapport adapté ensuite (PUT /suivi/rapport/{id}) garde les commentaires relus.
appel(fn () => wr_suivi_rapport((string) $v), ['phrase' => 'Une phrase.']);
verifie('adapter le rapport ensuite ne les efface pas', array_key_exists('plans', rrlCommentaires(Db::row('SELECT * FROM con_visite WHERE id = ?', [$v]))));

echo "La note d'un produit contrôlé\n";
Db::exec('INSERT INTO con_aq_controle (shop_id, visite_id) VALUES (?,?)', ['s1', $v]); $k1 = (int) Db::pdo()->lastInsertId();
Db::exec('INSERT INTO con_aq_controle (shop_id, visite_id) VALUES (?,?)', ['s1', $vEnvoye]); $kAutre = (int) Db::pdo()->lastInsertId();
[$st] = appel(fn () => wr_suivi_rapport_qualite((string) $v), ['controle' => $k1, 'texte' => "Éclairs faits la veille par l’apprenti.\r\n", 'qui' => 'Marie Conseil']);
$n = rrlNotesQualite(Db::row('SELECT * FROM con_visite WHERE id = ?', [$v]));
verifie('validée : le texte, qui, quand', $st === 200 && $n[(string) $k1]['texte'] === 'Éclairs faits la veille par l’apprenti.' && $n[(string) $k1]['par'] === 'Marie Conseil' && $n[(string) $k1]['le'] !== null, json_encode($n, JSON_UNESCAPED_UNICODE));
[$st] = appel(fn () => wr_suivi_rapport_qualite((string) $v), ['controle' => $kAutre, 'texte' => 'x']);
verifie('le contrôle d\'une autre visite : 422', $st === 422);
[$st] = appel(fn () => wr_suivi_rapport_qualite((string) $v), ['controle' => $k1, 'texte' => '   ']);
verifie('un texte vide la retire', $st === 200 && rrlNotesQualite(Db::row('SELECT * FROM con_visite WHERE id = ?', [$v])) === []);
[$st] = appel(fn () => wr_suivi_rapport_qualite((string) $vEnvoye), ['controle' => $kAutre, 'texte' => 'x']);
verifie('après l\'envoi : 409', $st === 409);

echo "Corriger via IA\n";
[$st, $r] = appel(fn () => wr_suivi_rapport_corriger((string) $v), ['textes' => ['plans' => 'propre mais le frigo 2 est sale deriere']]);
verifie('sans clé Anthropic : 503, aucun appel', $st === 503 && !empty($r['sansCle']) && $IA_APPELS === []);
viSettingSet('anthropic', ['cle' => 'sk-essai-du-banc']);
[$st] = appel(fn () => wr_suivi_rapport_corriger((string) $v), ['textes' => ['a' => '  ']]);
verifie('rien à corriger : 422', $st === 422 && $IA_APPELS === []);
$IA_REPONSES[] = ia(['textes' => [['cle' => 'plans', 'texte' => 'Propre, mais le frigo 2 est sale derrière.'], ['cle' => 'pas-demande', 'texte' => 'inventé']]]);
[$st, $r] = appel(fn () => wr_suivi_rapport_corriger((string) $v), ['textes' => ['plans' => 'propre mais le frigo 2 est sale deriere', 'q:' . $k1 => 'eclair fait hier soir']]);
verifie('la proposition revient, seules les clés envoyées, une clé oubliée garde son texte', $st === 200 && $r['textes'] === ['plans' => 'Propre, mais le frigo 2 est sale derrière.', 'q:' . $k1 => 'eclair fait hier soir'] && $r['changes'] === 1, json_encode($r, JSON_UNESCAPED_UNICODE));
verifie('… la consigne : orthographe et forme, le sens et la langue gardés', str_contains((string) ($IA_APPELS[0]['system'] ?? ''), 'Garde exactement le sens') && str_contains((string) ($IA_APPELS[0]['system'] ?? ''), 'ne traduis jamais'));
verifie('… rien n\'est écrit', rrlCommentaires(Db::row('SELECT * FROM con_visite WHERE id = ?', [$v])) === ['plans' => 'Propre, mais le frigo 2 est sale derrière.'] && rrlNotesQualite(Db::row('SELECT * FROM con_visite WHERE id = ?', [$v])) === []);
$IA_REPONSES[] = [529, ['error' => ['message' => 'surchargé']]];
[$st] = appel(fn () => wr_suivi_rapport_corriger((string) $v), ['textes' => ['plans' => 'x']]);
verifie('Claude ne répond pas : 502', $st === 502);
[$st] = appel(fn () => wr_suivi_rapport_corriger((string) $vEnvoye), ['textes' => ['plans' => 'x']]);
verifie('après l\'envoi : 409', $st === 409);

echo "Les routes\n";
$idx = (string) file_get_contents(__DIR__ . '/../../shared/public/api/index.php');
verifie('le routeur charge le module et ses trois routes', str_contains($idx, "consultant/src/rapport_relecture.php") && str_contains($idx, 'wr_suivi_rapport_commentaires(') && str_contains($idx, 'wr_suivi_rapport_qualite(') && str_contains($idx, 'wr_suivi_rapport_corriger('));
verifie('… sous /suivi, fermé aux magasins', !in_array('/suivi', (function () { require_once __DIR__ . '/../../shared/src/acces.php'; return ACCES_FRANCHISE; })(), true));

$sortie = (string) ob_get_clean();
echo $sortie;
echo "\n$ok réussi(s), $ko en échec\n";
exit($ko > 0 ? 1 : 0);
