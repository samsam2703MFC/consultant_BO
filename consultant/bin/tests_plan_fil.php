#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Le fil du Plan d'action du dashboard (18/12/2026, consultant/src/plan_fil.php) — sur une base SQLite, sans réseau.
 *
 *   php consultant/bin/tests_plan_fil.php
 *
 * Ce qui doit rester vrai : le franchisé ne lit que ce que « Mon suivi » lui montre déjà — jamais une action proposée ou
 * gardée en interne, ni un rapport en brouillon, ni un passage client mystère caché, ni le commentaire d'un pas ; « Ce que
 * voit le franchisé » (`voit`) s'applique ; le nom de qui a validé est celui du consultant, jamais celui d'un franchisé ;
 * un magasin ne corrige ni ne marque lu ce qui est à un autre ; les rapports du fil sont ceux de sa page « Mon suivi ».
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
require __DIR__ . '/../src/plan_fil.php';
require __DIR__ . '/../src/visio_reunion.php';
Db::exec('CREATE TABLE ceo_app_setting (k TEXT PRIMARY KEY, value TEXT)');
// Le client mystère (scoring.php, pas chargé ici) : la table telle que suMspFranchise la lit.
Db::exec('CREATE TABLE con_scoring_msp (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_id TEXT, le TEXT, passage_le TEXT, montrer INTEGER DEFAULT 1, obtenu REAL, maximum REAL, rubriques TEXT, fichier TEXT, suites TEXT)');
ensureVisites();
ensureSuivi();
// Le scoring n'est pas dans ce banc : la page « Mon suivi » ne le lit pas.
viSettingSet('suiviRegles', ['voit' => ['scoring' => false]]);

$jour = static fn (int $j): string => date('Y-m-d', strtotime(($j >= 0 ? '+' : '') . $j . ' days'));
$heure = static fn (int $j): string => date('Y-m-d H:i:s', strtotime(($j >= 0 ? '+' : '') . $j . ' days'));

/** Une visite terminée du magasin, son rapport dans l'état donné (null : d'avant le circuit). */
function visite(string $shop, string $le, ?string $rapport, string $mode = 'sur_place'): int
{
    Db::exec('INSERT INTO con_visite (shop_id, type_code, prevu_le, debut_h, duree_min, consultant_nom, statut, mode, rapport_statut, rapport, rapport_envoye_le, cree_le, maj_le)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', [$shop, 'reguliere', $le, '10:00', 90, 'Marie Conseil', 'terminee', $mode, $rapport, json_encode(['reco' => 'Une reco.']), $rapport === 'envoye' ? $le . ' 18:00:00' : null, $le . ' 09:00:00', $le . ' 18:00:00']);
    return (int) Db::pdo()->lastInsertId();
}
/** Une action du plan. */
function action(string $shop, ?int $visite, string $titre, string $statut, string $majLe, array $plus = []): int
{
    Db::exec('INSERT INTO con_visite_action (shop_id, visite_id, point_ref, titre, detail, priorite, echeance, statut, retour, cree_le, maj_le) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
        [$shop, $visite, $plus['ref'] ?? 'p1', $titre, $plus['detail'] ?? null, $plus['priorite'] ?? 'P1', $plus['echeance'] ?? null, $statut, $plus['retour'] ?? null, $majLe, $majLe]);
    return (int) Db::pdo()->lastInsertId();
}
function pas(int $plan, string $quand, string $qui, string $vers, ?string $com = null): void
{
    Db::exec('INSERT INTO con_visite_action_evt (plan_id, quand, qui, de_statut, vers_statut, commentaire) VALUES (?,?,?,?,?,?)', [$plan, $quand, $qui, null, $vers, $com]);
}

// Les colonnes de con_visite que l'INSERT ci-dessus nomme existent-elles toutes dans ce banc ?
$cols = array_column(Db::rows('PRAGMA table_info(con_visite)'), 'name');
$manque = array_diff(['shop_id', 'type_code', 'prevu_le', 'debut_h', 'duree_min', 'consultant_nom', 'statut', 'mode', 'rapport_statut', 'rapport', 'rapport_envoye_le', 'cree_le', 'maj_le'], $cols);
if ($manque) { echo 'colonnes absentes de con_visite : ' . implode(', ', $manque) . "\n"; ob_end_flush(); exit(1); }

$v1 = visite('s1', $jour(-10), 'envoye', 'visio');
$vBrouillon = visite('s1', $jour(-5), 'brouillon');
$vAncienne = visite('s1', date('Y-m-d', strtotime('-4 years')), 'envoye');
$vVoisin = visite('s2', $jour(-3), 'envoye');

$aOuvert = action('s1', $v1, 'Nettoyer la vitrine', 'ouvert', $heure(-10), ['priorite' => 'P0', 'echeance' => $jour(3)]);
$aAttente = action('s1', $v1, 'Ranger le comptoir', 'attente', $heure(-2));
Db::exec('INSERT INTO con_visite_photo (shop_id, plan_id, point_ref, genre, chemin, prise_a, par) VALUES (?,?,?,?,?,?,?)', ['s1', $aAttente, 'p1', 'correction', 'uploads/x.jpg', $heure(-2), 'franchise']);
$aValide = action('s1', $v1, 'Étiquettes des prix', 'valide', $heure(-1));
pas($aValide, $heure(-1), 'Marie Conseil', 'valide', 'Note du consultant pour le siège');
$aReprendre = action('s1', $v1, 'Grilles vides à 11 h', 'reprendre', $heure(-1), ['retour' => 'La photo est floue, reprenez-la.']);
pas($aReprendre, $heure(-1), 'Marie Conseil', 'reprendre', 'COMMENTAIRE-INTERNE-SECRET');
$aValideParFranchise = action('s1', null, 'Affiche de la gamme', 'ferme', $heure(-4));
pas($aValideParFranchise, $heure(-4), 'Franchisé Test', 'ferme');
$aPropose = action('s1', $v1, 'Proposé pas encore retenu', 'propose', $heure(-1));
$aInterne = action('s1', $v1, 'Gardé au siège', 'interne', $heure(-1));
$aVieux = action('s1', null, 'Fait il y a longtemps', 'valide', date('Y-m-d H:i:s', strtotime('-2 years')));
$aVoisin = action('s2', $vVoisin, 'Action du voisin', 'ouvert', $heure(-1));
$aMsp = action('s1', null, 'Suite du client mystère', 'ouvert', $heure(-6), ['ref' => 'msp:3']);
$aBureau = action('s1', null, 'Repeindre la vitrine', 'ouvert', $heure(-6), ['ref' => 'hdk-812']);
Db::exec('UPDATE con_visite_action SET client_id = ? WHERE id = ?', ['hdk-tache-812', $aBureau]);

Db::exec('INSERT INTO con_scoring_msp (shop_id, le, passage_le, montrer, obtenu, maximum, rubriques, fichier) VALUES (?,?,?,?,?,?,?,?)', ['s1', $heure(-20), $jour(-20), 1, 80, 100, '{"accueil": 16}', 'uploads/msp/a.pdf']);
Db::exec('INSERT INTO con_scoring_msp (shop_id, le, passage_le, montrer, obtenu, maximum, rubriques, fichier) VALUES (?,?,?,?,?,?,?,?)', ['s1', $heure(-15), $jour(-15), 0, 40, 100, '{}', 'uploads/msp/cache.pdf']);
Db::exec('INSERT INTO con_scoring_msp (shop_id, le, passage_le, montrer, obtenu, maximum, rubriques, fichier) VALUES (?,?,?,?,?,?,?,?)', ['s1', '2020-01-10 10:00:00', '2020-01-10', 1, 70, 100, '{}', 'uploads/msp/vieux.pdf']);

echo "L'état d'une action vu du franchisé\n";
verifie('ouvert, à reprendre, escaladé : à faire ; en attente : en cours ; validé, fermé : fait',
    array_map('pafEtat', ['ouvert', 'reprendre', 'escalade', 'attente', 'valide', 'ferme']) === ['afaire', 'afaire', 'afaire', 'encours', 'fait', 'fait']);

echo "Le fil d'un magasin\n";
$f = pafFil('s1', 12);
$ids = array_column($f['actions'], 'id');
verifie('ses actions, et seulement les siennes', in_array($aOuvert, $ids, true) && in_array($aAttente, $ids, true) && in_array($aMsp, $ids, true) && !in_array($aVoisin, $ids, true), json_encode($ids));
verifie('jamais une action proposée ou gardée en interne', !in_array($aPropose, $ids, true) && !in_array($aInterne, $ids, true));
verifie('une action faite avant les 12 mois n\'y est pas', !in_array($aVieux, $ids, true));
$par = []; foreach ($f['actions'] as $a) { $par[$a['id']] = $a; }
verifie('l\'état de chaque action', $par[$aOuvert]['etat'] === 'afaire' && $par[$aAttente]['etat'] === 'encours' && $par[$aValide]['etat'] === 'fait' && $par[$aReprendre]['etat'] === 'afaire');
verifie('qui a validé : le consultant, tel que le journal l\'écrit', $par[$aValide]['par'] === 'Marie Conseil' && $par[$aReprendre]['par'] === 'Marie Conseil', json_encode([$par[$aValide]['par'], $par[$aReprendre]['par']]));
verifie('… jamais un franchisé', $par[$aValideParFranchise]['par'] === null);
verifie('le retour du consultant, seulement sur une action à reprendre', $par[$aReprendre]['retour'] === 'La photo est floue, reprenez-la.' && $par[$aOuvert]['retour'] === null);
$json = json_encode($f, JSON_UNESCAPED_UNICODE);
verifie('le commentaire d\'un pas n\'est jamais rendu', !str_contains($json, 'COMMENTAIRE-INTERNE-SECRET') && !str_contains($json, 'Note du consultant pour le siège') && !str_contains($json, '"commentaire"'));
verifie('la date de la photo de correction', substr((string) $par[$aAttente]['photoLe'], 0, 10) === $jour(-2), (string) $par[$aAttente]['photoLe']);
verifie('la visite d\'où vient l\'action, en visio ; une suite du client mystère est dite msp', ($par[$aOuvert]['visite']['id'] ?? null) === $v1 && $par[$aOuvert]['visite']['mode'] === 'visio'
    && $par[$aOuvert]['source'] === 'visite' && $par[$aMsp]['source'] === 'msp' && $par[$aMsp]['visite'] === null);
verifie('une tâche du bureau mise au plan : « bureau », avec le numéro de sa demande ; les autres sans', $par[$aBureau]['source'] === 'bureau' && $par[$aBureau]['tache'] === 812
    && $par[$aOuvert]['tache'] === null && $par[$aMsp]['tache'] === null);

$vids = array_column($f['visites'], 'id');
verifie('les rapports envoyés du magasin, pas un brouillon ni un voisin', $vids === [$v1], json_encode($vids));
$fv = $f['visites'][0] ?? [];
verifie('la visite dit son mode et son heure', ($fv['mode'] ?? '') === 'visio' && ($fv['heure'] ?? '') === '10:00');
$va = array_column($fv['actions'] ?? [], 'id');
verifie('les actions de la visite, sans les proposées ni les internes', in_array($aOuvert, $va, true) && !in_array($aPropose, $va, true) && !in_array($aInterne, $va, true) && count($va) === 4, json_encode($va));
verifie('la plus urgente d\'abord (P0)', ($va[0] ?? null) === $aOuvert);
verifie('une visite plus ancienne existe : « Voir les mois d\'avant »', $f['plusAncien'] === true);
verifie('le client mystère : seulement les passages montrés, dans les 12 mois', array_column($f['msp'], 'fichier') === ['uploads/msp/a.pdf'], json_encode(array_column($f['msp'], 'fichier')));
verifie('rien du fil interne du siège', !array_key_exists('fil', $f) && !array_key_exists('notes', $f) && !array_key_exists('journal', $f));

echo "Les mois\n";
verifie('36 mois au plus, 12 par défaut', pafFil('s1', 99)['mois'] === 36 && pafFil('s1', 0)['mois'] === 12);
$f36 = pafFil('s1', 36);
verifie('à 36 mois, la visite de 4 ans reste dehors', !in_array($vAncienne, array_column($f36['visites'], 'id'), true) && $f36['plusAncien'] === true);

echo "Ce que voit le franchisé (règles du réseau)\n";
viSettingSet('suiviRegles', ['voit' => ['scoring' => false, 'points' => false, 'rapports' => false, 'prochaine' => false, 'msp' => false]]);
$fr = pafFil('s1', 12);
verifie('rien de ce qui est fermé par le réseau', $fr['actions'] === [] && $fr['visites'] === [] && $fr['msp'] === [] && $fr['prochaine'] === null
    && $fr['voit'] === ['actions' => false, 'rapports' => false, 'prochaine' => false, 'msp' => false]);
viSettingSet('suiviRegles', ['voit' => ['scoring' => false, 'points' => false]]);
$fr = pafFil('s1', 12);
verifie('les rapports sans les points : la visite sans ses actions', $fr['actions'] === [] && count($fr['visites']) === 1 && $fr['visites'][0]['actions'] === []);
viSettingSet('suiviRegles', ['voit' => ['scoring' => false]]);

echo "Les mêmes rapports que « Mon suivi »\n";
$_GET = ['shop' => 's1', 'jeton' => suJeton('s1')]; http_response_code(200);
$ms = ep_suivi_franchise(); $_GET = [];
$surPage = array_values(array_filter((array) ($ms['rapports'] ?? []), static fn ($x) => (int) $x['id'] === $v1));
$surFil = $fv; unset($surFil['heure'], $surFil['mode'], $surFil['actions']);
verifie('le rapport du fil est celui de la page, champ pour champ', count($surPage) === 1 && $surPage[0] == $surFil, json_encode([array_keys($surPage[0] ?? []), array_keys($surFil)]));

echo "Les routes\n";
$route = static function (string $m, string $p, array $get = [], array $b = []): ?array {
    http_response_code(200); $_GET = $get; $GLOBALS['corps'] = $b;
    $r = pafRoute($m, $p); $_GET = []; $GLOBALS['corps'] = [];
    return $r;
};
verifie('hors de /dashboard/plan-action/ : pas pour ce module', $route('GET', '/dashboard/assistance/demandes') === null && $route('GET', '/visites/app') === null);
$r = $route('GET', '/dashboard/plan-action/fil', ['shop' => 's9']);
verifie('un magasin inconnu : 404', http_response_code() === 404 && ($r['error'] ?? '') === 'magasin inconnu');
$r = $route('GET', '/dashboard/plan-action/fil', ['shop' => 's1', 'mois' => '3']);
verifie('le fil par la route', http_response_code() === 200 && $r['mois'] === 3 && $r['magasin']['court'] === 'Test');
$r = $route('DELETE', '/dashboard/plan-action/fil', ['shop' => 's1']);
verifie('une méthode ou une route inconnue : 404', http_response_code() === 404);

$r = $route('POST', '/dashboard/plan-action/correction', [], ['shop' => 's1', 'plan' => $aVoisin, 'commentaire' => 'fait']);
verifie('corriger l\'action d\'un autre magasin : 404, rien ne change', http_response_code() === 404 && Db::row('SELECT statut FROM con_visite_action WHERE id = ?', [$aVoisin])['statut'] === 'ouvert');
$r = $route('POST', '/dashboard/plan-action/correction', [], ['shop' => 's1', 'plan' => $aValide, 'commentaire' => 'fait']);
verifie('une action déjà faite n\'attend pas de correction : 409', http_response_code() === 409);
$r = $route('POST', '/dashboard/plan-action/correction', [], ['shop' => 's1', 'plan' => $aOuvert]);
verifie('ni photo ni mot : 422', http_response_code() === 422);
$JOURNAL = [];
$r = $route('POST', '/dashboard/plan-action/correction', [], ['shop' => 's1', 'plan' => $aOuvert, 'commentaire' => 'Vitrine faite ce matin.']);
verifie('la correction part : l\'action attend la validation', ($r['ok'] ?? false) === true && Db::row('SELECT statut FROM con_visite_action WHERE id = ?', [$aOuvert])['statut'] === 'attente');
verifie('… le journal dit qu\'elle vient du dashboard', str_contains(implode("\n", $JOURNAL), 'correction envoyée depuis son dashboard'), implode(' | ', $JOURNAL));
verifie('… le fil la dit en cours', (static function () use ($aOuvert): bool { foreach (pafFil('s1', 12)['actions'] as $a) { if ($a['id'] === $aOuvert) { return $a['etat'] === 'encours'; } } return false; })());

$r = $route('POST', '/dashboard/plan-action/lu', [], ['shop' => 's2', 'visite' => $v1]);
verifie('marquer lu le rapport d\'un autre magasin : rien n\'est écrit', ($r['deja'] ?? false) === true && Db::row('SELECT rapport_lu_le FROM con_visite WHERE id = ?', [$v1])['rapport_lu_le'] === null);
$r = $route('POST', '/dashboard/plan-action/lu', [], ['shop' => 's1', 'visite' => $vBrouillon]);
verifie('un brouillon ne se marque pas lu', Db::row('SELECT rapport_lu_le FROM con_visite WHERE id = ?', [$vBrouillon])['rapport_lu_le'] === null);
$r = $route('POST', '/dashboard/plan-action/lu', [], ['shop' => 's1', 'visite' => $v1]);
$lu = Db::row('SELECT rapport_lu_le FROM con_visite WHERE id = ?', [$v1])['rapport_lu_le'];
verifie('son rapport : lu', ($r['ok'] ?? false) === true && $lu !== null);
Db::exec('UPDATE con_visite SET rapport_lu_le = ? WHERE id = ?', ['2026-01-01 08:00:00', $v1]);
$route('POST', '/dashboard/plan-action/lu', [], ['shop' => 's1', 'visite' => $v1]);
verifie('… la première date reste', Db::row('SELECT rapport_lu_le FROM con_visite WHERE id = ?', [$v1])['rapport_lu_le'] === '2026-01-01 08:00:00');

$r = $route('POST', '/dashboard/plan-action/photo-visio', [], ['shop' => 's1', 'visite' => $vVoisin, 'ref' => 'x', 'data' => 'data:image/jpeg;base64,AAAA']);
verifie('une photo pour la visio d\'un autre magasin : 404', http_response_code() === 404 && ($r['error'] ?? '') === 'visite inconnue');
$r = $route('POST', '/dashboard/plan-action/photo-visio', [], ['shop' => 's1', 'visite' => $v1, 'ref' => 'x', 'data' => 'data:image/jpeg;base64,AAAA']);
verifie('une visio déjà faite n\'attend plus de photo : 409', http_response_code() === 409);

echo "La visite active (la vignette du dashboard)\n";
$auj = date('Y-m-d');
$a = static fn (string $h): int => (int) strtotime($auj . ' ' . $h);
Db::exec('DELETE FROM con_visite WHERE prevu_le = ?', [$auj]);
Db::exec('INSERT INTO con_visite (shop_id, type_code, prevu_le, debut_h, duree_min, consultant_nom, statut, mode, visio_lien, cree_le, maj_le) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
    ['s1', 'reguliere', $auj, '15:30', 60, 'Marie Conseil', 'confirmee', 'visio', 'https://meet.test/abc', $auj . ' 08:00:00', $auj . ' 08:00:00']);
$vAuj = (int) Db::pdo()->lastInsertId();
$va = pafVisiteActive('s1', $a('09:00'));
verifie('une visio annoncée d\'aujourd\'hui se montre dès le matin, pas encore en cours', ($va['id'] ?? null) === $vAuj && $va['enCours'] === false && $va['mode'] === 'visio' && $va['h'] === '15:30' && $va['fin'] === '16:30', json_encode($va));
verifie('… son lien de visio, son consultant, son type', $va['lien'] === 'https://meet.test/abc' && $va['consultant'] === 'Marie Conseil' && $va['type'] !== '');
verifie('… à faire reprendre : les actions ouvertes du magasin', $va['aReprendre'] === (int) Db::row('SELECT COUNT(*) n FROM con_visite_action WHERE shop_id = ? AND statut IN (\'ouvert\', \'reprendre\', \'escalade\')', ['s1'])['n']);
verifie('… pas de page des sujets tant que personne n\'est invité', $va['page'] === false && $va['sujets'] === 0, json_encode([$va['page'], $va['sujets']]));
verifie('en cours 15 minutes avant le début', pafVisiteActive('s1', $a('15:16'))['enCours'] === true && pafVisiteActive('s1', $a('15:14'))['enCours'] === false);
verifie('… encore 30 minutes après la fin, puis plus de vignette', pafVisiteActive('s1', $a('16:59'))['enCours'] === true && pafVisiteActive('s1', $a('17:01')) === null);
Db::exec('UPDATE con_visite SET statut = ? WHERE id = ?', ['en_cours', $vAuj]);
verifie('ouverte par le consultant : en cours même au-delà', (pafVisiteActive('s1', $a('17:30'))['enCours'] ?? false) === true);
Db::exec('UPDATE con_visite SET statut = ? WHERE id = ?', ['terminee', $vAuj]);
verifie('terminée : plus de vignette', pafVisiteActive('s1', $a('15:40')) === null);
Db::exec('UPDATE con_visite SET statut = ?, annoncee = 0 WHERE id = ?', ['confirmee', $vAuj]);
verifie('une visite non annoncée : rien le matin', pafVisiteActive('s1', $a('09:00')) === null);
verifie('… seulement une fois commencée', (pafVisiteActive('s1', $a('15:35'))['enCours'] ?? false) === true);
Db::exec('UPDATE con_visite SET annoncee = NULL WHERE id = ?', [$vAuj]);
viSettingSet('suiviRegles', ['voit' => ['scoring' => false, 'prochaine' => false]]);
verifie('le réseau cache la prochaine visite : rien avant, la vignette pendant', pafVisiteActive('s1', $a('09:00')) === null && (pafVisiteActive('s1', $a('15:35'))['enCours'] ?? false) === true);
viSettingSet('suiviRegles', ['voit' => ['scoring' => false, 'points' => false]]);
verifie('le réseau cache les points : rien à reprendre', (pafVisiteActive('s1', $a('09:00'))['aReprendre'] ?? -1) === 0);
viSettingSet('suiviRegles', ['voit' => ['scoring' => false]]);
verifie('pas pour un autre magasin', pafVisiteActive('s2', $a('15:35')) === null);

vioTables();
Db::exec('INSERT INTO con_visio_participant (visite_id, email, nom, role, jeton, cree_le) VALUES (?,?,?,?,?,?)', [$vAuj, 'conseil@test.be', 'Marie Conseil', 'consultant', str_repeat('c', 32), $auj . ' 08:00:00']);
Db::exec('INSERT INTO con_visio_participant (visite_id, email, nom, role, jeton, cree_le) VALUES (?,?,?,?,?,?)', [$vAuj, 'franchise@test.be', 'Franchisé Test', 'franchise', str_repeat('f', 32), $auj . ' 08:00:00']);
Db::exec('INSERT INTO con_visio_sujet (visite_id, case_id, titre, coche, cree_le) VALUES (?,?,?,?,?)', [$vAuj, 901, 'Sujet coché', 1, $auj . ' 08:00:00']);
Db::exec('INSERT INTO con_visio_sujet (visite_id, case_id, titre, coche, cree_le) VALUES (?,?,?,?,?)', [$vAuj, 902, 'Sujet décoché', 0, $auj . ' 08:00:00']);
$va = pafVisiteActive('s1', $a('09:00'));
verifie('la page des sujets existe, les sujets cochés seuls comptent', $va['page'] === true && $va['sujets'] === 1, json_encode([$va['page'], $va['sujets']]));
Db::exec('UPDATE con_visite SET statut = ? WHERE id = ?', ['en_cours', $vAuj]); // à toute heure du banc
$r = $route('GET', '/dashboard/plan-action/visite-active', ['shop' => 's1']);
Db::exec('UPDATE con_visite SET statut = ? WHERE id = ?', ['confirmee', $vAuj]);
$json = json_encode($r);
verifie('la lecture de la route ne rend aucun jeton (R31)', ($r['visite']['id'] ?? null) === $vAuj && !str_contains($json, str_repeat('f', 32)) && !str_contains($json, str_repeat('c', 32)) && !str_contains($json, 'reunion'));
$r = $route('GET', '/dashboard/plan-action/visite-active', ['shop' => 'zz']);
verifie('un magasin inconnu : 404', http_response_code() === 404);

$r = $route('POST', '/dashboard/plan-action/sujets', [], ['shop' => 's1', 'visite' => $vAuj]);
verifie('« Les sujets » : le lien du franchisé, jamais celui du consultant', ($r['ok'] ?? false) === true && $r['url'] === 'https://cockpit.test/reunion/?j=' . str_repeat('f', 32), json_encode($r));
$r = $route('POST', '/dashboard/plan-action/sujets', [], ['shop' => 's2', 'visite' => $vAuj]);
verifie('la visio d\'un autre magasin : 404', http_response_code() === 404 && ($r['ok'] ?? true) === false);
Db::exec('UPDATE con_visite SET prevu_le = ? WHERE id = ?', [$jour(1), $vAuj]);
$r = $route('POST', '/dashboard/plan-action/sujets', [], ['shop' => 's1', 'visite' => $vAuj]);
verifie('pas aujourd\'hui : 404', http_response_code() === 404);
Db::exec('UPDATE con_visite SET prevu_le = ? WHERE id = ?', [$auj, $vAuj]);
Db::exec('UPDATE con_visio_participant SET retire_le = ? WHERE role = ?', [$auj . ' 09:00:00', 'franchise']);
$r = $route('POST', '/dashboard/plan-action/sujets', [], ['shop' => 's1', 'visite' => $vAuj]);
verifie('le franchisé retiré : la page n\'est pas prête', http_response_code() === 404 && str_contains((string) ($r['error'] ?? ''), 'pas encore prête'));
Db::exec('UPDATE con_visite SET mode = ? WHERE id = ?', ['sur_place', $vAuj]);
$va = pafVisiteActive('s1', $a('09:00'));
verifie('sur place : ni lien, ni sujets, ni photos', $va['mode'] === 'sur_place' && $va['lien'] === null && $va['sujets'] === null && $va['photos'] === null);
$r = $route('POST', '/dashboard/plan-action/sujets', [], ['shop' => 's1', 'visite' => $vAuj]);
verifie('… et pas de lien des sujets', http_response_code() === 404);

$sortie = (string) ob_get_clean();
echo $sortie;
echo "\n$ok réussi(s), $ko en échec\n";
exit($ko > 0 ? 1 : 0);
