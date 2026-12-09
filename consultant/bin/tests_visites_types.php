#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Les types de visite : le mode (sur place, visio, au choix), le rapport automatique, et l'écriture qui ne perd rien.
 *
 *   php consultant/bin/tests_visites_types.php
 *
 * Ce qui doit rester vrai : un type livré est sur place, sans rapport automatique ; le mode et le rapport automatique
 * se gardent ; une visio inopinée est refusée sans rien écrire ; un type envoyé sans checklist ni tâches garde les
 * siennes ; un type dupliqué reprend celles de sa source ; un type omis de l'envoi est refusé.
 */

// En ligne de commande, http_response_code() ne pose le code que si aucune sortie n'est encore partie : on retient donc
// toute la sortie du banc (elle sort à la fin) pour pouvoir relire le 422 d'un refus.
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

// --- doublures : une base SQLite, le corps de la requête, le journal, aucun envoi -------------------------
final class Db
{
    public static ?PDO $p = null;
    public static function pdo(): PDO
    {
        if (!self::$p) { self::$p = new PDO('sqlite::memory:'); self::$p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); }
        return self::$p;
    }
    // Le SQL MySQL du schéma, ramené à SQLite (comme tests_visites_remise.php).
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
function journalAdd(string $actor, string $kind, ?string $project, string $message): void {}
// Rien ne doit partir : le suivi n'est pas chargé ; vcApresChangement et vcInviter (visites_cadre.php) ne sont pas appelés par l'écriture des types.
$ENVOIS = 0;
function suApresChangement(array $avant, array $apres): ?array { $GLOBALS['ENVOIS']++; return null; }
// Les magasins et les consultants viennent de l'ERP : ici, personne.
function ep_stores(): array { return []; }
function ep_consultants(): array { return []; }

require __DIR__ . '/../src/visites.php';
require __DIR__ . '/../src/visites_questions.php';
require __DIR__ . '/../src/visites_cadre.php';
Db::exec('CREATE TABLE ceo_app_setting (k TEXT PRIMARY KEY, value TEXT)');
ensureVisites();

/** Aide du banc : tous les types tels que l'écran les renvoie, avec des changements, avec ou sans checklist ni tâches. */
function tousLesTypes(array $changes, bool $sansChecklist = false): array
{
    $out = [];
    foreach (vcTypes() as $t) {
        $x = array_merge(array_intersect_key($t, array_flip(['code', 'nom', 'duree', 'profil', 'actif', 'dynamique', 'annoncee', 'mode', 'rapportAuto', 'checklist', 'taches'])), $changes[$t['code']] ?? []);
        if ($sansChecklist) { unset($x['checklist'], $x['taches']); }
        $out[] = $x;
    }
    return $out;
}
function envoie(array $types): array { http_response_code(200); $GLOBALS['corps'] = ['types' => $types]; return wr_visites_cadre_put(); }

echo "Le mode et le rapport automatique\n";
verifie('un type livré est sur place, sans rapport automatique', vcType('reguliere')['mode'] === 'sur_place' && vcType('reguliere')['rapportAuto'] === false);
verifie('les types courts les portent aussi', array_filter(vcTypesCourts(), static fn ($t) => !isset($t['mode']) || !is_bool($t['rapportAuto'])) === []);
envoie(tousLesTypes(['bilan' => ['mode' => 'au_choix', 'rapportAuto' => true]]));
verifie('le mode et le rapport automatique sont gardés', vcType('bilan')['mode'] === 'au_choix' && vcType('bilan')['rapportAuto'] === true);
verifie('un mode inconnu devient sur place', vcModeNormalise('teams') === 'sur_place');
$r = envoie(tousLesTypes(['msp' => ['mode' => 'visio', 'annoncee' => false]]));
verifie('une visio inopinée est refusée', http_response_code() === 422 && ($r['error'] ?? '') === 'Une visio est toujours annoncée');
verifie('rien n’est écrit après un refus', vcType('msp')['mode'] === 'sur_place');

echo "L'écriture qui ne perd rien\n";
$avant = vcType('production')['checklist']; $nbAvant = vcType('production')['nbTaches'];
envoie(tousLesTypes(['production' => ['nom' => 'Production du matin']], sansChecklist: true));
verifie('un type sans checklist garde la sienne', vcType('production')['checklist'] == $avant && vcType('production')['nom'] === 'Production du matin');
verifie('un type sans tâches garde les siennes', vcType('production')['nbTaches'] === $nbAvant && $nbAvant > 0, (string) vcType('production')['nbTaches']);
envoie(array_merge(tousLesTypes([]), [['code' => 'flash_test', 'nom' => 'Flash', 'duree' => 30, 'copieDe' => 'production']]));
verifie('un type dupliqué reprend la checklist de sa source', vcType('flash_test') !== null && vcType('flash_test')['checklist'] == vcType('production')['checklist'] && vcType('flash_test')['nbTaches'] === vcType('production')['nbTaches']);
$r = envoie(array_values(array_filter(tousLesTypes([]), static fn ($t) => $t['code'] !== 'flash_test')));
verifie('un type omis est refusé', http_response_code() === 422 && str_contains($r['error'] ?? '', 'flash_test'));
verifie('rien n’est écrit après l’omission', vcType('flash_test') !== null);

echo "Un refus n'écrit rien\n";
$reglesAvant = [setting('visitesChecklist'), setting('visitesTypes'), setting('visitesProfils'), setting('visitesConsultantProfil')];
$clModifiee = [['id' => 'produit', 'nom' => 'Produit modifié', 'points' => [['id' => 'x1', 'nom' => 'Point neuf']]]];
$GLOBALS['corps'] = ['profils' => [['code' => 'nouveau', 'nom' => 'Nouveau']], 'consultantProfil' => ['c1' => 'nouveau'],
    'types' => tousLesTypes(['reguliere' => ['checklist' => $clModifiee], 'msp' => ['mode' => 'visio', 'annoncee' => false]])];
http_response_code(200); $r = wr_visites_cadre_put();
verifie('la régulière modifiée avec une visio inopinée : refus', http_response_code() === 422 && isset($r['error']));
verifie('ni la checklist, ni les types, ni les profils ne bougent', $reglesAvant === [setting('visitesChecklist'), setting('visitesTypes'), setting('visitesProfils'), setting('visitesConsultantProfil')]);
$GLOBALS['corps'] = ['profils' => [['code' => 'nouveau', 'nom' => 'Nouveau']],
    'types' => array_values(array_filter(tousLesTypes(['reguliere' => ['checklist' => $clModifiee]]), static fn ($t) => $t['code'] !== 'flash_test'))];
http_response_code(200); $r = wr_visites_cadre_put();
verifie('la régulière modifiée avec un type omis : refus, rien d’écrit', http_response_code() === 422
    && $reglesAvant === [setting('visitesChecklist'), setting('visitesTypes'), setting('visitesProfils'), setting('visitesConsultantProfil')]);

verifie('personne n’est prévenu', $ENVOIS === 0);

echo "\n$ok réussi(s), $ko en échec\n";
exit($ko === 0 ? 0 : 1);
