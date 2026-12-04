#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des routes, sans en-têtes déjà partis

/**
 * Tests de Trésorerie › Frais : les lignes du mois, modifier, supprimer, copier du mois précédent (panel/src/frais.php,
 * 04/12/2026, audit de reprise F, bloquants 1-3, gênant 6, E18) — base SQLite en mémoire, TF Buddy en doublure, sans
 * réseau, données fictives.
 *
 *   php panel/bin/tests_frais.php
 *
 * La lecture : la même route que le panel (`/shops/{s}/costs?period=`), le compte du magasin s'il est le bon, les lignes
 * d'un autre magasin écartées, le détail par liste blanche, le P&L nourri des mêmes lignes ; les mois à venir. Les
 * écritures : le compte TF Buddy du magasin seul, et le bon ; la ligne relue dans le mois du magasin (TF Buddy ne le fait
 * pas) ; « incertaine » sans réponse, jamais rejouée ; la copie refusée si le mois a changé depuis la lecture.
 */

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

// --- doublures -------------------------------------------------------------------------------------------------------
final class Db {
    static ?PDO $p = null;
    static function pdo(): PDO { if (!self::$p) { self::$p = new PDO('sqlite::memory:'); self::$p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); } return self::$p; }
    static function fx(string $q): string {
        $q = str_replace('ON DUPLICATE KEY UPDATE value = VALUES(value)', 'ON CONFLICT(key) DO UPDATE SET value = excluded.value', $q);
        return str_replace(' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4', '', $q);
    }
    static function exec(string $q, array $a = []): int { $s = self::pdo()->prepare(self::fx($q)); $s->execute($a); return $s->rowCount(); }
    static function rows(string $q, array $a = []): array { $s = self::pdo()->prepare($q); $s->execute($a); return $s->fetchAll(PDO::FETCH_ASSOC); }
    static function row(string $q, array $a = []): ?array { $r = self::rows($q, $a); return $r[0] ?? null; }
}
function setting(string $k, $d = null) { $r = Db::row('SELECT value FROM ceo_app_setting WHERE key = ?', [$k]); return $r ? json_decode($r['value'], true) : $d; }
function nombreOuNull(array $d, array $cles): ?float { foreach ($cles as $c) { if (isset($d[$c]) && is_numeric($d[$c])) { return (float) $d[$c]; } } return null; }
function body(): array { return $GLOBALS['corps']; }
function accesIdentite(): ?array { return ['nom' => 'Banc']; }
function journalAdd(string $a, string $k, ?string $p, string $m): void { $GLOBALS['journal'][] = $m; }

/** Le compte du cockpit : les lectures de PanelApi. */
final class PanelApi {
    static function configured(): bool { return true; }
    static function get(string $c) { $GLOBALS['envois'][] = ['cockpit', 'GET', $c, null]; $r = $GLOBALS['rep']['COCKPIT ' . $c] ?? null; return $r; }
    static function getParallele(array $ch, int $f = 4, int $t = 25): array { $o = []; foreach ($ch as $k => $c) { $o[$k] = self::get($c); } return $o; }
    static function requete(string $m, string $c, ?array $b = null, int $t = 20): array { $GLOBALS['envois'][] = ['cockpit', $m, $c, $b]; return ['code' => 403, 'data' => null, 'erreur' => 'HTTP 403']; }
}
/** Le compte TF Buddy du magasin : son jeton dit le magasin (`shop`). */
$GLOBALS['jeton'] = 'j'; $GLOBALS['shopJeton'] = 3; $GLOBALS['rep'] = []; $GLOBALS['envois'] = []; $GLOBALS['corps'] = []; $GLOBALS['journal'] = [];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
function tfbmCharge(string $j): ?array { return $GLOBALS['shopJeton'] === null ? ['sub' => 57] : ['sub' => 57, 'shop' => $GLOBALS['shopJeton']]; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    if ($GLOBALS['jeton'] === null) { return null; }
    $GLOBALS['envois'][] = ['magasin', $m, $p, $b];
    $r = $GLOBALS['rep'][$m . ' ' . $p] ?? [404, ['status' => 'error', 'description' => 'NOT_FOUND_TEST']];
    return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null, 'compte' => 'magasin'];
}

Db::exec('CREATE TABLE ceo_app_setting (key TEXT PRIMARY KEY, value TEXT)');
require __DIR__ . '/../../shared/src/pnl_ht.php';
require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/achats.php';
require __DIR__ . '/../src/boutique_tfb.php';
require __DIR__ . '/../src/frais.php';

function envoyes(string $compte = 'magasin'): array { return array_values(array_filter($GLOBALS['envois'], static fn ($e) => $e[0] === $compte)); }
function ecritures(): array { return array_values(array_filter(envoyes(), static fn ($e) => $e[1] !== 'GET')); }
function lire(array $q): array { $_GET = $q; http_response_code(200); $GLOBALS['envois'] = []; return ep_exploitation_frais(); }
function ecrire(string $quoi, array $b): array
{
    $_GET = []; $GLOBALS['corps'] = $b; http_response_code(200); $GLOBALS['envois'] = [];
    return match ($quoi) { 'modifier' => wr_exploitation_frais_modifier(), 'supprimer' => wr_exploitation_frais_supprimer(), 'copier' => wr_exploitation_frais_copier(), 'ajout' => wr_exploitation_frais_ajout() };
}
$ligne = static fn (int $id, int $shop, string $date, float $m, string $desc, int $type = 2, string $nom = 'Énergie', array $plus = []) => $plus + ['id' => $id, 'id_shop' => $shop, 'id_cost' => $type,
    'date' => $date, 'amount' => $m, 'description' => $desc, 'cost_name' => $nom, 'created_at' => '2026-11-02 10:00:00'];
$mois = static fn (array $L) => [200, ['status' => 'success', 'data' => $L]];
$nov = [$ligne(401, 3, '2026-11-01', 1850.0, 'Loyer', 1, 'Loyer'), $ligne(403, 3, '2026-11-14', 412.5, 'Électricité'),
    $ligne(406, 3, '2026-11-20', 96.4, '<b>Eau</b>', 2, 'Énergie', ['bank_account' => 'BE00 LEURRE', 'password' => 'leurre']), $ligne(499, 5, '2026-11-03', 7777.0, 'LEURRE autre magasin')];
$dec = [$ligne(410, 3, '2026-12-01', 1850.0, 'Loyer', 1, 'Loyer'), $ligne(411, 3, '2026-12-05', 380.0, 'Électricité')];
$types = [['id' => 1, 'name' => 'Loyer'], ['id' => 2, 'name' => 'Énergie'], ['id' => 3, 'name' => 'Assurances']];
$GLOBALS['rep']['COCKPIT /costs'] = $types;
$GLOBALS['rep']['GET /shops/3/costs?period=2026-11'] = $mois($nov);
$GLOBALS['rep']['GET /shops/3/costs?period=2026-12'] = $mois($dec);

echo "Les mois demandés (gênant 6)\n";
$an = (int) date('Y');
verifie('le mois en cours par défaut', phMoisDemande(null) === date('Y-m') && phMoisDemande('n’importe') === date('Y-m'));
verifie('un mois à venir de l’année se lit', phMoisDemande(date('Y') . '-12') === date('Y') . '-12');
verifie('jusqu’à décembre de l’année prochaine', phMoisDemande(($an + 1) . '-12') === ($an + 1) . '-12' && phMoisMax() === ($an + 1) . '-12');
verifie('au-delà : le mois en cours', phMoisDemande(($an + 2) . '-01') === date('Y-m') && phMoisDemande('2019-12') === date('Y-m') && phMoisDemande('2026-13') === date('Y-m'));

echo "\nLa lecture : la même que le panel (E18)\n";
$x = lire(['shop' => '3', 'mois' => '2026-11']);
$ids = array_column($x['detail'] ?? [], 'id');
verifie('les lignes du mois, lues avec le compte du magasin (la route du panel)', $ids === [401, 403, 406] && envoyes()[0][2] === '/shops/3/costs?period=2026-11', json_encode($ids));
verifie('la ligne d’un autre magasin écartée', !in_array(499, $ids, true) && !str_contains(json_encode($x), 'LEURRE'));
verifie('liste blanche : ni banque ni mot de passe', array_keys($x['detail'][0]) === ['id', 'type', 'typeNom', 'date', 'montant', 'description', 'poste', 'ajout'] && !preg_match('/leurre|BE00|password/i', json_encode($x)));
verifie('texte seulement : les balises de TF Buddy ôtées', $x['detail'][2]['description'] === 'Eau');
verifie('le poste : la description, sinon le type', $x['detail'][0]['poste'] === 'Loyer' && $x['detail'][1]['typeNom'] === 'Énergie');
verifie('le dernier mois lisible est dit', $x['moisMax'] === phMoisMax() && str_contains($x['source'], '/shops/{id}/costs'));
$garde = setting('phF:3:2026-11');
verifie('le P&L compte les mêmes lignes (phF: gardé)', is_array($garde) && (int) $garde['v'] === PH_FRAIS_V && count($garde['l']) === 3, json_encode($garde));
$GLOBALS['shopJeton'] = 5;
$GLOBALS['rep']['COCKPIT /shops/3/costs?period=2026-11'] = ['data' => $nov];
$x = lire(['shop' => '3', 'mois' => '2026-11']);
verifie('jeton d’un autre magasin : pas utilisé, lu avec le compte du cockpit', envoyes() === [] && array_column($x['detail'], 'id') === [401, 403, 406]);
$GLOBALS['shopJeton'] = 3; $GLOBALS['jeton'] = null;
$x = lire(['shop' => '3', 'mois' => '2026-11']);
verifie('sans compte du magasin : le compte du cockpit, la même route', count($x['detail']) === 3 && envoyes('cockpit')[0][2] === '/shops/3/costs?period=2026-11');
$GLOBALS['jeton'] = 'j';
$GLOBALS['rep']['GET /shops/3/costs?period=' . date('Y') . '-12'] ??= $mois([]);
$GLOBALS['rep']['GET /shops/3/costs?period=' . ($an + 1) . '-03'] = $mois([$ligne(420, 3, ($an + 1) . '-03-01', 120.0, 'Assurance', 3, 'Assurances')]);
$x = lire(['shop' => '3', 'mois' => ($an + 1) . '-03']);
verifie('un mois de l’année prochaine se lit, avec ses lignes', $x['mois'] === ($an + 1) . '-03' && array_column($x['detail'], 'id') === [420]);

echo "\nModifier une ligne (bloquant 2)\n";
$GLOBALS['rep']['PATCH /shops/costs/403'] = [200, ['status' => 'success', 'message' => 'updated']];
$bon = ['shop' => 3, 'id' => 403, 'mois' => '2026-11', 'type' => 2, 'date' => '2026-11-14', 'montant' => 428.15, 'description' => 'Électricité novembre'];
$x = ecrire('modifier', $bon);
$w = ecritures();
verifie('le PATCH du panel, avec le compte du magasin', ($x['ok'] ?? false) && count($w) === 1 && $w[0][1] === 'PATCH' && $w[0][2] === '/shops/costs/403', json_encode($x));
verifie('le corps du panel, jamais id_shop', $w[0][3] === ['id_cost' => 2, 'date' => '2026-11-14', 'amount' => 428.15, 'description' => 'Électricité novembre']);
verifie('la ligne relue avant, dans le mois du magasin', envoyes()[0][1] === 'GET' && envoyes()[0][2] === '/shops/3/costs?period=2026-11');
verifie('le journal le dit', str_contains(end($GLOBALS['journal']), 'frais n° 403 modifié'));
$x = ecrire('modifier', ['date' => '2026-12-02'] + $bon);
verifie('une date d’un autre mois : la ligne y passe, dit', ($x['ok'] ?? false) && $x['mois'] === ['2026-11', '2026-12'] && str_contains($x['texte'], 'décembre 2026'));
$x = ecrire('modifier', ['id' => 499] + $bon);
verifie('la ligne d’un autre magasin : 404, rien d’écrit', !($x['ok'] ?? true) && http_response_code() === 404 && ($x['relire'] ?? false) && ecritures() === []);
$x = ecrire('modifier', ['id' => 410] + $bon);
verifie('une ligne d’un autre mois que celui dit : 404, rien d’écrit', http_response_code() === 404 && ecritures() === []);
$GLOBALS['shopJeton'] = 5;
$x = ecrire('modifier', $bon);
verifie('jeton d’un autre magasin : refusé avant tout appel', ($x['refus'] ?? false) && $GLOBALS['envois'] === []);
$GLOBALS['shopJeton'] = 3; $GLOBALS['jeton'] = null;
$x = ecrire('modifier', $bon);
verifie('sans compte du magasin : refusé, jamais le compte du cockpit à sa place', ($x['refus'] ?? false) && $GLOBALS['envois'] === []);
$GLOBALS['jeton'] = 'j';
foreach ([['type' => 0], ['date' => '2026-02-30'], ['date' => ($an + 2) . '-01-01'], ['montant' => -4], ['montant' => 'x'], ['description' => '<script>x</script>'], ['description' => str_repeat('a', 256)], ['type' => 99]] as $mauvais) {
    $x = ecrire('modifier', $mauvais + $bon);
    verifie('refusé avant l’appel : ' . json_encode($mauvais, JSON_UNESCAPED_UNICODE), http_response_code() === 422 && $GLOBALS['envois'] === []);
}
// La borne gardée, la date limite dite (décision du 04/12/2026, audit part 7, C4).
$x = ecrire('modifier', ['date' => ($an + 2) . '-01-15'] + $bon);
verifie('après décembre de l’année prochaine : refusé, la date limite dite', http_response_code() === 422 && ($x['error'] ?? '') === 'La date : au plus tard le 31/12/' . ($an + 1) . '. Un frais se saisit jusqu’à décembre de l’année prochaine.' && $GLOBALS['envois'] === [], json_encode($x, JSON_UNESCAPED_UNICODE));
$x = ecrire('modifier', ['date' => '2019-12-31'] + $bon);
verifie('avant 2020 ou illisible : « un jour valide, du 01/01/2020 au 31/12/… »', http_response_code() === 422 && ($x['error'] ?? '') === 'La date : un jour valide, du 01/01/2020 au 31/12/' . ($an + 1) . '.', json_encode($x, JSON_UNESCAPED_UNICODE));
$x = ecrire('modifier', ['date' => ($an + 1) . '-12-31'] + $bon);
verifie('le 31/12 de l’année prochaine : accepté (la borne incluse)', !isset($x['error']) || !str_starts_with((string) $x['error'], 'La date'), json_encode($x, JSON_UNESCAPED_UNICODE));
$x = ecrire('modifier', ['mois' => '2026-13'] + $bon);
verifie('mois illisible : 400', http_response_code() === 400 && $GLOBALS['envois'] === []);
$GLOBALS['rep']['PATCH /shops/costs/403'] = [0, null];
$x = ecrire('modifier', $bon);
verifie('sans réponse : « incertain », relire, une seule tentative', http_response_code() === 504 && ($x['incertain'] ?? false) && ($x['relire'] ?? false) && str_contains($x['error'], 'issue incertaine') && count(ecritures()) === 1);
$GLOBALS['rep']['PATCH /shops/costs/403'] = [422, ['status' => 'error', 'description' => 'VALIDATION_ERROR']];
$x = ecrire('modifier', $bon);
verifie('un refus de TF Buddy remonte', !($x['ok'] ?? true) && http_response_code() >= 400 && http_response_code() !== 504);
$GLOBALS['rep']['PATCH /shops/costs/403'] = [200, ['status' => 'success']];
phEnregistrerChoix(3, 'Électricité', true, 21.0);
$x = ecrire('modifier', ['description' => 'Gaz et électricité'] + $bon);
$ch = phChoix([3])[3] ?? [];
verifie('le choix « TVA comprise » suit le poste renommé', isset($ch[phCle('Gaz et électricité')]) && $ch[phCle('Gaz et électricité')]['tva'] === true, json_encode($ch));

echo "\nSupprimer une ligne (bloquant 3)\n";
$GLOBALS['rep']['DELETE /shops/costs/406'] = [200, ['status' => 'success']];
ensureFraisAjout();
Db::exec("INSERT INTO panel_frais_ajout (shop_id, lot, mois, poste, montant, panel_id, cree_le) VALUES ('3', 'L1', '2026-11', 'Eau', 96.4, '406', '2026-11-20 10:00:00')");
$x = ecrire('supprimer', ['shop' => 3, 'id' => 406, 'mois' => '2026-11']);
$w = ecritures();
verifie('le DELETE du panel, avec le compte du magasin', ($x['ok'] ?? false) && count($w) === 1 && $w[0][1] === 'DELETE' && $w[0][2] === '/shops/costs/406');
verifie('une ligne d’« Ajouter un frais » supprimée ne s’annule plus d’ici', Db::row("SELECT annule_le FROM panel_frais_ajout WHERE panel_id = '406'")['annule_le'] !== null);
$GLOBALS['rep']['DELETE /shops/costs/401'] = [200, ['status' => 'success']];
$x = ecrire('supprimer', ['shop' => 3, 'id' => 401, 'mois' => '2026-11']);
verifie('une ligne saisie au panel se supprime aussi (quelle qu’en soit l’origine)', ($x['ok'] ?? false) && (ecritures()[0][2] ?? '') === '/shops/costs/401');
$x = ecrire('supprimer', ['shop' => 3, 'id' => 499, 'mois' => '2026-11']);
verifie('la ligne d’un autre magasin : 404, rien d’écrit', http_response_code() === 404 && ecritures() === []);
$GLOBALS['shopJeton'] = 5;
$x = ecrire('supprimer', ['shop' => 3, 'id' => 406, 'mois' => '2026-11']);
verifie('jeton d’un autre magasin : refusé avant tout appel', ($x['refus'] ?? false) && $GLOBALS['envois'] === []);
$GLOBALS['shopJeton'] = 3;
$GLOBALS['rep']['DELETE /shops/costs/403'] = [0, null];
$x = ecrire('supprimer', ['shop' => 3, 'id' => 403, 'mois' => '2026-11']);
verifie('sans réponse : « incertain », jamais rejoué', http_response_code() === 504 && ($x['incertain'] ?? false) && count(ecritures()) === 1);
$GLOBALS['rep']['GET /shops/3/costs?period=2026-10'] = [500, null];
$x = ecrire('supprimer', ['shop' => 3, 'id' => 403, 'mois' => '2026-10']);
verifie('le mois illisible : rien n’est supprimé (502)', http_response_code() === 502 && ecritures() === []);

echo "\nCopier du mois précédent (bloquant 1)\n";
$GLOBALS['rep']['POST /shops/3/costs/copy'] = [200, ['status' => 'success', 'message' => 'copied']];
Db::exec("INSERT INTO panel_frais_ajout (shop_id, lot, mois, poste, montant, panel_id, cree_le) VALUES ('3', 'L2', '2026-12', 'Loyer', 1850, '410', '2026-12-01 10:00:00')");
$x = ecrire('copier', ['shop' => 3, 'mois' => '2026-12', 'remplace' => 2]);
$w = ecritures();
verifie('le POST du panel, {target_period}, avec le compte du magasin', ($x['ok'] ?? false) && count($w) === 1 && $w[0][2] === '/shops/3/costs/copy' && $w[0][3] === ['target_period' => '2026-12'], json_encode($x));
verifie('le texte dit combien de copiés et de remplacés', $x['copies'] === 3 && $x['remplaces'] === 2 && str_contains($x['texte'], '3 frais copiés de novembre 2026') && str_contains($x['texte'], '2 frais de décembre 2026 remplacés'));
verifie('les ajouts du mois remplacé ne s’annulent plus d’ici', Db::row("SELECT annule_le FROM panel_frais_ajout WHERE lot = 'L2'")['annule_le'] !== null);
$x = ecrire('copier', ['shop' => 3, 'mois' => '2026-12', 'remplace' => 0]);
verifie('le mois a changé depuis la lecture : 409, relire, rien d’écrit', http_response_code() === 409 && ($x['relire'] ?? false) && ecritures() === []);
$GLOBALS['rep']['GET /shops/3/costs?period=2026-09'] = $mois([]);
$GLOBALS['rep']['GET /shops/3/costs?period=2026-10'] = $mois([]);
$x = ecrire('copier', ['shop' => 3, 'mois' => '2026-10', 'remplace' => 0]);
verifie('rien le mois d’avant : 422 dit, rien d’écrit', http_response_code() === 422 && str_contains($x['error'], 'septembre 2026') && ecritures() === []);
$GLOBALS['rep']['GET /shops/3/costs?period=2026-09'] = $mois([$ligne(380, 3, '2026-09-01', 10.0, 'X')]);
$GLOBALS['rep']['POST /shops/3/costs/copy'] = [400, ['status' => 'error', 'description' => 'NO_COSTS_IN_PREVIOUS_MONTH']];
$x = ecrire('copier', ['shop' => 3, 'mois' => '2026-10', 'remplace' => 0]);
verifie('NO_COSTS_IN_PREVIOUS_MONTH de TF Buddy : 422 en clair', http_response_code() === 422 && str_contains($x['error'], 'Rien à copier'));
$GLOBALS['rep']['POST /shops/3/costs/copy'] = [0, null];
$x = ecrire('copier', ['shop' => 3, 'mois' => '2026-10', 'remplace' => 0]);
verifie('sans réponse : « incertain », jamais rejoué', http_response_code() === 504 && ($x['incertain'] ?? false) && count(ecritures()) === 1);
$x = ecrire('copier', ['shop' => 3, 'mois' => '2026-12', 'remplace' => '2']);
verifie('le nombre lu doit être un entier (400)', http_response_code() === 400 && $GLOBALS['envois'] === []);
$GLOBALS['shopJeton'] = 5;
$x = ecrire('copier', ['shop' => 3, 'mois' => '2026-12', 'remplace' => 2]);
verifie('jeton d’un autre magasin : refusé avant tout appel', ($x['refus'] ?? false) && $GLOBALS['envois'] === []);
$GLOBALS['shopJeton'] = 3; $GLOBALS['jeton'] = null;
$x = ecrire('copier', ['shop' => 3, 'mois' => '2026-12', 'remplace' => 2]);
verifie('sans compte du magasin : refusé', ($x['refus'] ?? false) && $GLOBALS['envois'] === []);
$GLOBALS['jeton'] = 'j';

echo "\nAjouter un frais : le jour choisi (gênant 6), l’identifiant rendu\n";
$c = phCorpsFrais(null, ['shop' => 3, 'type' => '2', 'nom' => 'Eau', 'montant' => 50.0, 'mois' => '2026-11', 'jour' => 15]);
verifie('le jour choisi', $c['date'] === '2026-11-15' && $c['id_cost'] === 2);
verifie('borné à la fin du mois', phCorpsFrais(null, ['shop' => 3, 'type' => null, 'nom' => 'E', 'montant' => 1.0, 'mois' => '2027-02', 'jour' => 31])['date'] === '2027-02-28');
verifie('le 1er sans jour', phCorpsFrais(null, ['shop' => 3, 'type' => null, 'nom' => 'E', 'montant' => 1.0, 'mois' => '2026-11'])['date'] === '2026-11-01');
verifie('le gabarit garde sa forme, avec le jour', phCorpsFrais(['id' => 1, 'id_shop' => 3, 'id_cost' => 2, 'date' => '2026-10-01', 'amount' => 3, 'description' => 'x'], ['shop' => 3, 'type' => '2', 'nom' => 'Eau', 'montant' => 5.0, 'mois' => '2026-11', 'jour' => 9])['date'] === '2026-11-09');
verifie('inserted_id de TF Buddy lu d’abord', phIdCree(['status' => 'success', 'inserted_id' => 512, 'data' => ['id' => 9]]) === '512' && phIdCree(['data' => ['inserted_id' => '77']]) === '77' && phIdCree(['data' => ['id' => 9]]) === '9');
$x = ecrire('ajout', ['shop' => 3, 'nom' => 'Eau', 'type' => '2', 'montant' => 10, 'base' => 'mois', 'mois' => '2026-11', 'repeter' => 'mois', 'jour' => 32]);
verifie('ajout : un jour hors de 1 à 31 refusé', http_response_code() === 422 && str_contains($x['error'] ?? '', 'jour') && envoyes('cockpit') === []);

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
