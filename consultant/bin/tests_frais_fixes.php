#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests de Vérification › Frais fixes (05/12/2026) : la structure de marque (shared/src/frais_structure.php), le cockpit
 * (consultant/src/frais_fixes.php) et le formulaire du magasin (panel/src/frais.php) — base SQLite en mémoire, TF Buddy
 * en doublure (un petit magasin de lignes de frais que les deux comptes lisent et écrivent). Sans réseau.
 *
 *   php consultant/bin/tests_frais_fixes.php
 *
 * La structure contrôlée ; un mois face à la structure (un poste = les lignes qui portent son nom, le hors TVA, la part
 * du CA hors TVA face au repère, le hors structure) ; le brouillon repris de Halle puis de Sombreffe ; la TVA de la
 * structure dans le P&L ; les postes en types de frais de TF Buddy (repris, créés, renommés, jamais en double) ; au cockpit : publier, corriger (le montant du franchisé gardé pour le barrer), rattacher,
 * effacer, vérifier ; au dashboard : les postes seuls, écrits avec le compte du magasin, les gestes libres refusés, et
 * aucune trace de la correction du siège.
 */

ob_start();   // les codes HTTP se posent tant que rien n'est sorti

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
        return str_replace([' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4', '`'], '', $q);
    }
    static function exec(string $q, array $a = []): int { $s = self::pdo()->prepare(self::fx($q)); $s->execute($a); return $s->rowCount(); }
    static function rows(string $q, array $a = []): array { $s = self::pdo()->prepare(self::fx($q)); $s->execute($a); return $s->fetchAll(PDO::FETCH_ASSOC); }
    static function row(string $q, array $a = []): ?array { $r = self::rows($q, $a); return $r[0] ?? null; }
}
function setting(string $k, $d = null) { $r = Db::row('SELECT value FROM ceo_app_setting WHERE key = ?', [$k]); return $r ? json_decode($r['value'], true) : $d; }
function nombreOuNull(array $d, array $cles): ?float { foreach ($cles as $c) { if (isset($d[$c]) && is_numeric($d[$c])) { return (float) $d[$c]; } } return null; }
function body(): array { return $GLOBALS['corps']; }
function accesIdentite(): ?array { return ['nom' => 'Sam']; }
function journalAdd(string $a, string $k, ?string $p, string $m): void { $GLOBALS['journal'][] = $m; }
function viMagasins(): array { return ['2' => ['court' => 'Corbais'], '3' => ['court' => 'Gosselies'], '4' => ['court' => 'Halle'], '5' => ['court' => 'Sombreffe']]; }

/** TF Buddy : les lignes de frais [id => ligne], que les deux comptes lisent et écrivent. `panne` : [verbe => code] pour un refus (403) ou un silence (0).
 *  Les types de frais [id => nom] se créent (POST /costs {name}) et se renomment (PATCH /costs/{id} {name}) ; `panneType` : « muet » (créé, sans
 *  réponse), « sansId » (créé, réponse sans numéro), « refus » (403, rien n'est créé). */
$GLOBALS['tfb'] = []; $GLOBALS['seq'] = 900; $GLOBALS['panne'] = []; $GLOBALS['envois'] = []; $GLOBALS['corps'] = []; $GLOBALS['journal'] = []; $GLOBALS['ca'] = [];
const TYPES = [1 => 'Loyer', 2 => 'Énergie', 3 => 'Assurances', 4 => 'Honoraires', 5 => 'Banque', 6 => 'Divers'];
$GLOBALS['types'] = TYPES; $GLOBALS['panneType'] = null; $GLOBALS['panneNom'] = null;
function typeNom(int $id): string { return $GLOBALS['types'][$id] ?? ''; }
function tfb(string $compte, string $m, string $p, ?array $b): array
{
    $GLOBALS['envois'][] = [$compte, $m, $p, $b];
    if (isset($GLOBALS['panne'][$m])) { return [$GLOBALS['panne'][$m], $GLOBALS['panne'][$m] === 0 ? null : ['status' => 'error', 'description' => 'REFUS_TEST']]; }
    if ($m === 'GET' && $p === '/costs') { return [200, array_map(static fn ($id, $n) => ['id' => $id, 'name' => $n], array_keys($GLOBALS['types']), $GLOBALS['types'])]; }
    if ($m === 'POST' && $p === '/costs') {
        $pt = $GLOBALS['panneNom'] === null || $GLOBALS['panneNom'] === $b['name'] ? $GLOBALS['panneType'] : null;
        if ($pt === 'refus') { return [403, ['status' => 'error', 'description' => 'REFUS_TEST']]; }
        $id = max(array_keys($GLOBALS['types'])) + 1;
        $GLOBALS['types'][$id] = (string) $b['name'];
        if ($pt === 'muet') { return [0, null]; }
        return [201, ['status' => 'success'] + ($pt === 'sansId' ? [] : ['inserted_id' => $id])];
    }
    if ($m === 'PATCH' && preg_match('#^/costs/(\d+)$#', $p, $x) && isset($GLOBALS['types'][(int) $x[1]])) {
        if ($GLOBALS['panneType'] === 'refus') { return [403, ['status' => 'error', 'description' => 'REFUS_TEST']]; }
        $GLOBALS['types'][(int) $x[1]] = (string) $b['name'];
        return [204, null];
    }
    if ($m === 'GET' && preg_match('#^/shops/(\d+)/costs\?period=(\d{4}-\d{2})$#', $p, $x)) {
        return [200, ['status' => 'success', 'data' => array_values(array_filter($GLOBALS['tfb'], static fn ($l) => $l['id_shop'] === (int) $x[1] && str_starts_with($l['date'], $x[2])))]];
    }
    if ($m === 'GET' && preg_match('#^/shops/(\d+)/statistics/sales/product-category-groups\?#', $p, $x)) {
        return isset($GLOBALS['ca'][(int) $x[1]]) ? [200, [['sales_net' => $GLOBALS['ca'][(int) $x[1]] - 1000.0], ['sales_net' => 1000.0]]] : [500, null];
    }
    if ($m === 'POST' && preg_match('#^/shops/(\d+)/costs$#', $p, $x)) {
        $id = ++$GLOBALS['seq'];
        $GLOBALS['tfb'][$id] = ['id' => $id, 'id_shop' => (int) $x[1], 'id_cost' => (int) $b['id_cost'], 'cost_name' => typeNom((int) $b['id_cost']), 'date' => $b['date'], 'amount' => (float) $b['amount'], 'description' => (string) $b['description']];
        return [201, ['status' => 'success', 'inserted_id' => $id]];
    }
    if (preg_match('#^/shops/costs/(\d+)$#', $p, $x) && isset($GLOBALS['tfb'][(int) $x[1]])) {
        if ($m === 'DELETE') { unset($GLOBALS['tfb'][(int) $x[1]]); return [204, null]; }
        if ($m === 'PATCH') {
            $GLOBALS['tfb'][(int) $x[1]] = ['id_cost' => (int) $b['id_cost'], 'cost_name' => typeNom((int) $b['id_cost']), 'date' => $b['date'], 'amount' => (float) $b['amount'], 'description' => (string) $b['description']] + $GLOBALS['tfb'][(int) $x[1]];
            return [204, null];
        }
    }
    return [404, ['status' => 'error', 'description' => 'NOT_FOUND_TEST']];
}
final class PanelApi {
    public static ?string $lastError = null;
    static function configured(): bool { return true; }
    static function get(string $c) { [$code, $r] = tfb('cockpit', 'GET', $c, null); return $code === 200 ? $r : null; }
    static function getParallele(array $ch, int $f = 4, int $t = 25): array { $o = []; foreach ($ch as $k => $c) { $o[$k] = self::get($c); } return $o; }
    static function requete(string $m, string $c, ?array $b = null, int $t = 20): array { [$code, $r] = tfb('cockpit', $m, $c, $b); return ['code' => $code, 'data' => $r, 'erreur' => $code >= 300 || $code === 0 ? 'HTTP ' . $code : null]; }
}
$GLOBALS['jeton'] = 'j'; $GLOBALS['shopJeton'] = 4;
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
function tfbmCharge(string $j): ?array { return ['sub' => 57, 'shop' => $GLOBALS['shopJeton']]; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    if ($GLOBALS['jeton'] === null) { return null; }
    [$code, $r] = tfb('magasin', $m, $p, $b);
    return ['code' => $code, 'corps' => $r, 'erreur' => null, 'compte' => 'magasin'];
}

Db::exec('CREATE TABLE ceo_app_setting (key TEXT PRIMARY KEY, value TEXT)');
require __DIR__ . '/../../shared/src/pnl_ht.php';
require __DIR__ . '/../../shared/src/frais_structure.php';
require __DIR__ . '/../../panel/src/clients_panel.php';
require __DIR__ . '/../../panel/src/achats.php';
require __DIR__ . '/../../panel/src/boutique_tfb.php';
require __DIR__ . '/../../panel/src/frais.php';
require __DIR__ . '/../src/frais_fixes.php';

// Le dernier mois clos et celui d'avant : les tests ne dépendent pas du jour où ils tournent.
$M = date('Y-m', (int) strtotime(date('Y-m-01') . ' -1 month'));
$M1 = date('Y-m', (int) strtotime($M . '-01 -1 month'));
$ligne = static function (int $id, int $shop, string $ym, float $m, string $desc, int $type) {
    $GLOBALS['tfb'][$id] = ['id' => $id, 'id_shop' => $shop, 'id_cost' => $type, 'cost_name' => typeNom($type), 'date' => $ym . '-01', 'amount' => $m, 'description' => $desc, 'bank_account' => 'BE00 LEURRE'];
};
function cockpit(string $methode, string $chemin, array $b = [], array $q = []): array
{
    $_GET = $q; $GLOBALS['corps'] = $b; http_response_code(200); $GLOBALS['envois'] = [];
    return ffxRoute($methode, $chemin);
}
function magasin(string $quoi, array $b): array
{
    $_GET = $quoi === 'lire' ? $b : []; $GLOBALS['corps'] = $b; http_response_code(200); $GLOBALS['envois'] = [];
    return match ($quoi) { 'lire' => ep_exploitation_frais(), 'poste' => wr_exploitation_frais_poste(), 'ajout' => wr_exploitation_frais_ajout(), 'modifier' => wr_exploitation_frais_modifier(),
        'supprimer' => wr_exploitation_frais_supprimer(), 'tva' => wr_exploitation_frais_tva(), 'annuler' => wr_exploitation_frais_annuler(), 'copier' => wr_exploitation_frais_copier() };
}
function ecritures(?string $compte = null): array { return array_values(array_filter($GLOBALS['envois'], static fn ($e) => $e[1] !== 'GET' && ($compte === null || $e[0] === $compte))); }
function posteDe(array $vue, string $id): ?array { foreach ($vue['groupes'] as $g) { foreach ($g['postes'] as $p) { if ($p['id'] === $id) { return $p; } } } return null; }
function magasinDe(array $d, int $sid): array { foreach ($d['magasins'] as $m) { if ($m['id'] === $sid) { return $m; } } return []; }

echo "La structure contrôlée\n";
$S0 = ['groupes' => [['id' => 'loyer', 'nom' => ' Loyer  et charges ', 'repere' => '7'], ['id' => 'energie', 'nom' => 'Énergie', 'repere' => 5], ['id' => 'gestion', 'nom' => 'Gestion', 'repere' => '']],
    'postes' => [
        ['id' => 'p1', 'groupe' => 'loyer', 'nom' => 'Loyer', 'type' => 1, 'tva' => false, 'taux' => 21, 'retenu' => true, 'vu' => ['Halle']],
        ['id' => 'p2', 'groupe' => 'energie', 'nom' => 'Électricité et gaz', 'type' => 2, 'tva' => true, 'taux' => 21, 'retenu' => true],
        ['id' => 'p3', 'groupe' => 'energie', 'nom' => 'Eau', 'type' => 2, 'tva' => true, 'taux' => 6, 'retenu' => true],
        ['id' => 'p4', 'groupe' => 'gestion', 'nom' => '<b>Comptable</b>', 'type' => 4, 'tva' => true, 'retenu' => true],
        ['id' => 'p5', 'groupe' => null, 'nom' => 'Leasing voiture', 'type' => 6, 'tva' => true, 'taux' => 21, 'retenu' => false]]];
[$S, $e] = ffValider($S0);
verifie('une structure lisible passe, remise en forme', $S !== null && $e === null && $S['groupes'][0] === ['id' => 'loyer', 'nom' => 'Loyer et charges', 'repere' => 7.0] && $S['groupes'][2]['repere'] === null, json_encode([$S['groupes'] ?? null, $e]));
verifie('sans TVA : taux 0 ; TVA comprise sans taux : 21 %', $S['postes'][0]['taux'] === 0.0 && $S['postes'][3]['taux'] === 21.0 && $S['postes'][2]['taux'] === 6.0);
verifie('un nom en texte, balises ôtées', $S['postes'][3]['nom'] === 'Comptable');
verifie('deux postes du même nom : refus', ffValider(['groupes' => $S0['groupes'], 'postes' => [$S0['postes'][0], ['id' => 'p9', 'groupe' => 'loyer', 'nom' => ' LOYER ', 'retenu' => true]]])[0] === null);
verifie('un poste retenu sans groupe : refus', ffValider(['groupes' => $S0['groupes'], 'postes' => [['id' => 'p9', 'groupe' => 'inconnu', 'nom' => 'X', 'retenu' => true]]])[0] === null);
verifie('un poste pas retenu peut rester sans groupe', $S['postes'][4]['groupe'] === null && $S['postes'][4]['retenu'] === false);
verifie('un repère hors de 0–100 : refus', ffValider(['groupes' => [['id' => 'g', 'nom' => 'G', 'repere' => 140]], 'postes' => []])[0] === null);
$sansType = $S0; $sansType['postes'][1]['type'] = null;
verifie('un poste sans type passe, au brouillon comme à la publication : publier le lui donne', ffValider($sansType)[0] !== null && ffValider($sansType, true)[0] !== null);
$Sa = $S0; $Sa['postes'][0]['aussi'] = [['nom' => ' Bail  commercial ', 'vu' => ['Sombreffe', 'Sombreffe']], 'loyer magasin', ['nom' => 'LOYER'], ['nom' => 'bail commercial']];
$Va = ffValider($Sa)[0];
verifie('un poste cumule des libellés : remis en forme, sans doublon ni son propre nom', $Va !== null && $Va['postes'][0]['aussi'] === [['nom' => 'Bail commercial', 'vu' => ['Sombreffe']], ['nom' => 'loyer magasin', 'vu' => []]] && $Va['postes'][1]['aussi'] === [], json_encode($Va['postes'][0]['aussi'] ?? null));
$Sb = $Sa; $Sb['postes'][1]['aussi'] = [['nom' => 'bail commercial']];
verifie('un libellé cumulé dans deux postes : refus', ffValider($Sb)[0] === null && str_contains((string) ffValider($Sb)[1], 'cumulé dans'));
$Sb = $Sa; $Sb['postes'][1]['aussi'] = [['nom' => 'Leasing voiture']];
verifie('le nom d’un poste, même pas retenu, ne se cumule pas ailleurs : refus', ffValider($Sb)[0] === null && str_contains((string) ffValider($Sb)[1], 'est un poste'));
$Da = [['id' => 1, 'type' => 6, 'typeNom' => 'Divers', 'date' => $M . '-01', 'montant' => 4000.0, 'description' => 'bail commercial', 'poste' => 'bail commercial'],
    ['id' => 2, 'type' => 6, 'typeNom' => 'Divers', 'date' => $M . '-01', 'montant' => 500.0, 'description' => 'Loyer magasin', 'poste' => 'Loyer magasin'],
    ['id' => 3, 'type' => 1, 'typeNom' => 'Loyer', 'date' => $M . '-01', 'montant' => 300.0, 'description' => 'Loyer', 'poste' => 'Loyer']];
$pa = posteDe(ffVue($Va, $Da, null), 'p1');
verifie('les lignes qui portent un libellé cumulé comptent dans le poste, détail à l’appui', $pa['montant'] === 4800.0 && $pa['cumul'] === [['nom' => 'bail commercial', 'montant' => 4000.0], ['nom' => 'Loyer magasin', 'montant' => 500.0], ['nom' => 'Loyer', 'montant' => 300.0]] && ffVue($Va, $Da, null)['hors'] === [], json_encode($pa));
$Vn = $Va; $Vn['postes'][0]['retenu'] = false;
verifie('le libellé cumulé d’un poste pas retenu reste hors structure', count(ffVue($Vn, $Da, null)['hors']) === 3);
verifie('à réécrire : les lignes d’un poste qui n’en portent pas le nom et le type exacts', array_map(static fn ($x) => $x['ligne']['id'], ffAReecrire($Va, array_map(static fn ($l) => ['poste' => in_array($l['id'], [1, 2], true) ? 'Loyer' : $l['poste']] + $l, $Da))) === [1, 2]);
verifie('publier sans poste retenu : refus', ffValider(['groupes' => $S0['groupes'], 'postes' => [$S0['postes'][4]]], true)[0] === null);

echo "\nUn mois face à la structure\n";
$D = [
    ['id' => 1, 'type' => 1, 'typeNom' => 'Loyer', 'date' => $M . '-01', 'montant' => 4800.0, 'description' => 'loyer', 'poste' => 'loyer'],
    ['id' => 2, 'type' => 2, 'typeNom' => 'Énergie', 'date' => $M . '-05', 'montant' => 1000.0, 'description' => 'Électricité et gaz', 'poste' => 'Électricité et gaz'],
    ['id' => 3, 'type' => 2, 'typeNom' => 'Énergie', 'date' => $M . '-20', 'montant' => 210.0, 'description' => 'ÉLECTRICITÉ  et gaz', 'poste' => 'ÉLECTRICITÉ  et gaz'],
    ['id' => 4, 'type' => 6, 'typeNom' => 'Divers', 'date' => $M . '-09', 'montant' => 695.0, 'description' => 'Leasing voiture', 'poste' => 'Leasing voiture'],
    ['id' => 5, 'type' => 6, 'typeNom' => 'Divers', 'date' => $M . '-09', 'montant' => 240.0, 'description' => '', 'poste' => 'Divers']];
$V = ffVue($S, $D, 50000.0);
verifie('un poste = les lignes qui portent son nom, casse et espaces à part', posteDe($V, 'p1')['montant'] === 4800.0 && posteDe($V, 'p2')['montant'] === 1210.0 && posteDe($V, 'p2')['lignes'] === [2, 3]);
verifie('hors TVA : montant ÷ (1 + taux) quand la TVA est comprise, tel quel sinon', posteDe($V, 'p2')['ht'] === 1000.0 && posteDe($V, 'p1')['ht'] === 4800.0);
verifie('les postes sans ligne sont à remplir', $V['aRemplir'] === ['Eau', 'Comptable'] && $V['remplis'] === 2 && $V['postes'] === 4 && posteDe($V, 'p3')['montant'] === null);
verifie('hors structure : un poste pas retenu, une ligne sans nom de poste', array_column($V['hors'], 'id') === [4, 5] && $V['horsTotal'] === 935.0 && $V['hors'][1]['description'] === 'Divers');
verifie('la part du CA hors TVA face au repère du groupe', $V['groupes'][0]['pct'] === 9.6 && $V['groupes'][0]['haut'] === true && $V['groupes'][1]['pct'] === 2.0 && $V['groupes'][1]['haut'] === false);
verifie('un groupe sans montant n’a pas de part', $V['groupes'][2]['pct'] === null && $V['groupes'][2]['remplis'] === 0);
verifie('les totaux : saisi, hors TVA, TVA retirée, repère = somme des groupes', $V['saisi'] === 6010.0 && $V['ht'] === 5800.0 && $V['tva'] === 210.0 && $V['pct'] === 11.6 && $V['repere'] === 12.0 && $V['haut'] === false);
verifie('sans CA : pas de part', ffVue($S, $D, null)['pct'] === null && ffVue($S, $D, 0.0)['groupes'][0]['pct'] === null);
$Sr = $S; $Sr['postes'][0]['nom'] = 'Loyer du magasin';
$Sr = ffAnciens(ffValider($Sr)[0], $S);
verifie('un poste renommé garde ses lignes d’avant (ancien nom)', $Sr['postes'][0]['anciens'] === ['loyer'] && posteDe(ffVue($Sr, $D, null), 'p1')['montant'] === 4800.0);

echo "\nLe brouillon : Halle, complété avec Sombreffe\n";
$l = static fn (string $poste, int $type, float $m = 100.0) => ['id' => 1, 'type' => $type, 'typeNom' => typeNom($type), 'date' => $M . '-01', 'montant' => $m, 'description' => $poste, 'poste' => $poste];
[$B, $n] = ffBrouillonDepuis(['groupes' => [], 'postes' => []], ['Halle' => [$l('Loyer', 1), $l('Eau', 2), $l('Comptable', 4), $l('Cadeaux clients', 6)], 'Sombreffe' => [$l('loyer', 1), $l('Assurance incendie', 3), $l('Eau', 2)]],
    ['Halle' => ['comptable' => ['tva' => false, 'taux' => 0.0]]]);
$noms = array_column($B['postes'], null, 'nom');
verifie('les postes de Halle d’abord, ceux que Sombreffe a en plus ensuite', array_keys($noms) === ['Loyer', 'Eau', 'Comptable', 'Cadeaux clients', 'Assurance incendie'] && $n === 5, json_encode(array_keys($noms)));
verifie('« vu chez » dit les deux magasins', $noms['Loyer']['vu'] === ['Halle', 'Sombreffe'] && $noms['Assurance incendie']['vu'] === ['Sombreffe'] && $noms['Comptable']['vu'] === ['Halle']);
verifie('les groupes de départ, le groupe deviné', count($B['groupes']) === 8 && $noms['Loyer']['groupe'] === 'loyer' && $noms['Eau']['groupe'] === 'energie' && $noms['Assurance incendie']['groupe'] === 'gestion');
verifie('un poste qui ne se devine pas va dans « À classer »', $noms['Cadeaux clients']['groupe'] === 'aclasser' && end($B['groupes'])['nom'] === 'À classer');
verifie('la TVA : celle que le magasin avait indiquée, sinon devinée', $noms['Comptable']['tva'] === false && $noms['Eau'] ['taux'] === 6.0 && $noms['Loyer']['tva'] === false && $noms['Cadeaux clients']['taux'] === 21.0);
verifie('le brouillon repris se contrôle et garde le type de TF Buddy', ffValider($B)[0] !== null && $noms['Loyer']['type'] === 1);
[$B2, $n2] = ffBrouillonDepuis($B, ['Halle' => [$l('Loyer', 1), $l('Nettoyage', 6)]]);
verifie('reprendre à nouveau n’ajoute que ce qui manque', $n2 === 1 && count($B2['postes']) === 6 && end($B2['postes'])['groupe'] === 'entretien');
verifie('se ressemblent : les mots de l’un sont dans l’autre, accents, pluriels et synonymes compris', ffRessemble('Loyer magasin', 'Loyer') && ffRessemble('Bail commercial', 'loyer commercial') && ffRessemble('Bail', 'Loyers')
    && ffRessemble('Gaz et électricité', 'Électricité et gaz') && ffRessemble('Compta', 'Comptable') && ffRessemble('Assurance incendie', 'Assurances') && ffRessemble('Frais bancaires', 'Frais bancaires et terminaux'));
verifie('ne se ressemblent pas : un mot de chaque côté en plus, ou rien de commun', !ffRessemble('Leasing voiture', 'Leasing four et vitrines') && !ffRessemble('Eau', 'Réseau') && !ffRessemble('Publicité locale', 'Sponsoring local')
    && !ffRessemble('Frais', 'Frais bancaires') && !ffRessemble('Charges locatives', 'Loyer'));
[$Bc, $nc, $cc] = ffBrouillonDepuis(['groupes' => [], 'postes' => []], ['Halle' => [$l('Loyer', 1), $l('Loyer magasin', 1), $l('Leasing voiture', 6), $l('Leasing four et vitrines', 6)],
    'Sombreffe' => [$l('Bail', 1), $l('Leasing', 6), $l('loyer magasin', 1)]]);
$nc2 = array_column($Bc['postes'], null, 'nom');
verifie('reprise : un libellé qui ressemble à un seul poste lui est proposé en « cumule aussi », chez qui il a été vu', array_keys($nc2) === ['Loyer', 'Leasing voiture', 'Leasing four et vitrines', 'Leasing'] && $nc === 4 && $cc === 2
    && $nc2['Loyer']['aussi'] === [['nom' => 'Loyer magasin', 'vu' => ['Halle', 'Sombreffe']], ['nom' => 'Bail', 'vu' => ['Sombreffe']]], json_encode([$nc, $cc, $nc2['Loyer']['aussi'] ?? null, array_keys($nc2)]));
verifie('reprise : il ressemble à deux postes, rien n’est proposé', $nc2['Leasing']['aussi'] === [] && $nc2['Leasing voiture']['aussi'] === [] && ffValider($Bc)[0] !== null);
[$Bc2, $nc3, $cc3] = ffBrouillonDepuis($Bc, ['Halle' => [$l('Bail', 1), $l('Loyer magasin', 1), $l('Loyer du magasin', 1)]]);
verifie('reprendre à nouveau : un libellé déjà cumulé n’est ni proposé deux fois ni fait poste', $nc3 === 0 && $cc3 === 1 && array_column(array_column($Bc2['postes'], null, 'nom')['Loyer']['aussi'], 'vu', 'nom') === ['Loyer magasin' => ['Halle', 'Sombreffe'], 'Bail' => ['Sombreffe', 'Halle'], 'Loyer du magasin' => ['Halle']], json_encode(array_column($Bc2['postes'], null, 'nom')['Loyer']['aussi']));
verifie('« réseau » ne se lit pas « eau », « prêt » se lit crédit', ffGroupeDevine('Cotisation marketing réseau', '') === 'marketing' && ffGroupeDevine('Bureau', '') === null && ffGroupeDevine('Prêt', 'Banque') === 'credit');

echo "\nAu cockpit : rien n’est publié\n";
$ligne(401, 4, $M, 4800.0, 'Loyer', 1); $ligne(402, 4, $M, 1210.0, 'Électricité et gaz', 2); $ligne(403, 4, $M, 695.0, 'Leasing voiture', 6); $ligne(404, 4, $M, 240.0, 'Carburant', 6);
$ligne(405, 4, $M, 300.0, 'Compta', 4); $ligne(406, 4, $M1, 4800.0, 'Loyer', 1);
$ligne(501, 5, $M, 4600.0, 'Loyer', 1); $ligne(502, 5, $M, 130.0, 'Eau', 2); $ligne(503, 5, $M1, 800.0, 'Secrétariat social', 4);
$ligne(301, 3, $M, 5000.0, 'loyer magasin', 1); $ligne(302, 3, $M, 60.0, 'parking', 6);
$GLOBALS['ca'] = [2 => 150000.0, 3 => 60000.0, 4 => 50000.0, 5 => 66000.0];
$d = cockpit('GET', '/frais-fixes');
verifie('le dernier mois clos par défaut', $d['mois'] === $M && $d['clos'] === true);
verifie('sans structure : les groupes de départ à l’édition, aucun frais lu', $d['structure']['publiee'] === false && count($d['structure']['edition']['groupes']) === 7 && $d['structure']['edition']['postes'] === [] && !array_filter($GLOBALS['envois'], static fn ($e) => str_contains($e[2], '/costs?')));
verifie('les magasins ouverts, les types de TF Buddy', array_column($d['magasins'], 'nom') === ['Corbais', 'Gosselies', 'Halle', 'Sombreffe'] && count($d['types']) === 6 && $d['types'][0] === ['id' => '1', 'nom' => 'Loyer']);
verifie('corriger sans structure publiée : 409', (cockpit('POST', '/frais-fixes/corriger', ['shop' => 4, 'mois' => $M, 'poste' => 'p1', 'montant' => 10])['ok'] ?? null) === false && http_response_code() === 409);
verifie('le dashboard du magasin reste comme avant', magasin('lire', ['shop' => '4', 'mois' => $M])['structure'] === null);

echo "\nReprendre de Halle et Sombreffe, publier\n";
$r = cockpit('POST', '/frais-fixes/structure/reprendre', ['structure' => $d['structure']['edition'], 'mois' => $M]);
$noms = array_column($r['structure']['postes'] ?? [], null, 'nom');
verifie('les postes des deux magasins, sur le mois et les deux d’avant', ($r['ok'] ?? false) && array_keys($noms) === ['Loyer', 'Électricité et gaz', 'Leasing voiture', 'Carburant', 'Compta', 'Eau', 'Secrétariat social'], json_encode(array_keys($noms)));
verifie('lecture seule : rien n’est écrit, ni dans TF Buddy ni au cockpit', ecritures() === [] && ffLire(true)['brouillon'] === null && $r['lus'][0] === ['nom' => 'Halle', 'lu' => true, 'lignes' => 6]);
verifie('ni compte bancaire ni champ inconnu de TF Buddy', !str_contains((string) json_encode($r), 'LEURRE'));
$E = $r['structure'];
foreach ($E['postes'] as $i => $p) {
    if (in_array($p['nom'], ['Leasing voiture', 'Carburant'], true)) { $E['postes'][$i]['retenu'] = false; }
    if ($p['nom'] === 'Compta') { $E['postes'][$i]['nom'] = 'Comptable'; $E['postes'][$i]['groupe'] = 'gestion'; }
    if ($p['nom'] === 'Électricité et gaz') { $E['postes'][$i]['tva'] = true; $E['postes'][$i]['taux'] = 21; }
}
$E['groupes'] = array_values(array_filter($E['groupes'], static fn ($g) => $g['id'] !== 'aclasser'));
$r = cockpit('PUT', '/frais-fixes/structure', ['structure' => $E]);
verifie('le brouillon se garde sans rien donner aux magasins', ($r['ok'] ?? false) && ffLire()['brouillon'] !== null && ffPubliee() === null && cockpit('GET', '/frais-fixes')['structure']['brouillon'] === true);
$r = cockpit('POST', '/frais-fixes/structure/publier', ['structure' => $E]);
$P = ffPubliee();
$id = array_column($P['postes'] ?? [], 'id', 'nom');
verifie('publier : la structure passe aux magasins, le brouillon s’efface', ($r['ok'] ?? false) && $r['postes'] === 5 && $P !== null && ffLire()['brouillon'] === null && ffLire()['publiePar'] === 'Sam', json_encode($r));
verifie('la publication est au journal', str_contains(end($GLOBALS['journal']), 'Structure de marque publiée'));
$tp = array_column($P['postes'], 'type', 'nom');
$e = ecritures();
verifie('chaque poste retenu a son type de frais dans TF Buddy : « Loyer » reprend celui qui porte son nom, les autres sont créés',
    $tp['Loyer'] === 1 && $r['crees'] === ['Électricité et gaz', 'Comptable', 'Eau', 'Secrétariat social'] && $r['renommes'] === []
    && array_map(static fn ($x) => [$x[0], $x[1], $x[2], $x[3]], $e) === array_map(static fn ($n) => ['cockpit', 'POST', '/costs', ['name' => $n]], $r['crees']), json_encode([$r, $e]));
verifie('le poste garde le numéro de son type, un par poste', $GLOBALS['types'][$tp['Eau']] === 'Eau' && $GLOBALS['types'][$tp['Comptable']] === 'Comptable' && count(array_unique(array_filter([$tp['Loyer'], $tp['Électricité et gaz'], $tp['Comptable'], $tp['Eau'], $tp['Secrétariat social']]))) === 5);
verifie('aucun type d’avant n’est renommé ni supprimé, un poste pas retenu n’en crée pas', array_slice($GLOBALS['types'], 0, 6, true) === TYPES && count($GLOBALS['types']) === 10 && !in_array('Carburant', $GLOBALS['types'], true));
verifie('les types créés sont au journal', str_contains(end($GLOBALS['journal']), 'Secrétariat social') && str_contains(end($GLOBALS['journal']), 'TF Buddy'), (string) end($GLOBALS['journal']));
$d = cockpit('GET', '/frais-fixes');
verifie('le cockpit dit le type que tient chaque poste publié, et relit les types', (array) $d['structure']['tenus'] === array_combine(array_map(static fn ($n) => $id[$n], ['Loyer', 'Électricité et gaz', 'Comptable', 'Eau', 'Secrétariat social']), [1, 7, 8, 9, 10]) && count($d['types']) === 10, json_encode($d['structure']['tenus']));
$r = cockpit('POST', '/frais-fixes/structure/publier', ['structure' => $d['structure']['edition']]);
verifie('publier à nouveau la même structure : rien n’est écrit dans TF Buddy', ($r['ok'] ?? false) && $r['crees'] === [] && $r['renommes'] === [] && ecritures() === [] && array_column(ffPubliee()['postes'], 'type', 'nom') === $tp);
$P = ffPubliee();

echo "\nLa TVA de la structure dans le P&L hors TVA\n";
ensureFraisTva();
phEnregistrerChoix(4, 'Électricité et gaz', false, 0.0); phEnregistrerChoix(4, 'Carburant', true, 21.0);
$C = phChoix([4, 5]);
verifie('le poste de la structure prend sa TVA, devant le choix du magasin', $C[4]['électricité et gaz']['tva'] === true && $C[4]['électricité et gaz']['taux'] === 21.0 && $C[5]['loyer']['tva'] === false);
verifie('une ligne hors structure garde le choix du magasin', $C[4]['carburant']['tva'] === true && !isset($C[5]['carburant']));
verifie('les choix du magasin restent lisibles à part', phChoixMagasins([4])[4]['électricité et gaz']['tva'] === false);

echo "\nAu cockpit : le mois de chaque magasin\n";
$d = cockpit('GET', '/frais-fixes', [], ['mois' => $M]);
$H = magasinDe($d, 4); $G = magasinDe($d, 3); $Co = magasinDe($d, 2);
verifie('Halle : ses postes, son CA hors TVA, sa part', $H['lu'] && $H['caHt'] === 50000.0 && posteDe($H['vue'], $id['Loyer'])['montant'] === 4800.0 && posteDe($H['vue'], $id['Électricité et gaz'])['ht'] === 1000.0 && $H['vue']['pct'] === 11.6, json_encode($H['vue']['pct'] ?? null));
verifie('Halle : la ligne « Compta » d’avant le renommage reste hors structure, avec le leasing et le carburant', array_column($H['vue']['hors'], 'id') === [403, 404, 405] && $H['vue']['aRemplir'] === ['Eau', 'Comptable', 'Secrétariat social']);
verifie('Gosselies : « loyer magasin », au type du poste « Loyer », compte dans ce poste, sous son libellé', array_column($G['vue']['hors'], 'description') === ['parking'] && $G['vue']['remplis'] === 1
    && posteDe($G['vue'], $id['Loyer'])['montant'] === 5000.0 && posteDe($G['vue'], $id['Loyer'])['cumul'] === [['nom' => 'loyer magasin', 'montant' => 5000.0]] && posteDe($H['vue'], $id['Loyer'])['cumul'] === []);
verifie('Corbais : rien de saisi, tout est à remplir', $Co['lu'] && $Co['vue']['remplis'] === 0 && count($Co['vue']['aRemplir']) === 5 && $Co['vue']['pct'] === null);
verifie('aucune écriture pour lire', ecritures() === []);

echo "\nCorriger un montant\n";
$r = cockpit('POST', '/frais-fixes/corriger', ['shop' => 4, 'mois' => $M, 'poste' => $id['Loyer'], 'montant' => 5150.5]);
$e = ecritures();
verifie('la ligne du franchisé prend le montant, avec le compte du cockpit', ($r['ok'] ?? false) && count($e) === 1 && $e[0][0] === 'cockpit' && $e[0][1] === 'PATCH' && $e[0][2] === '/shops/costs/401' && $e[0][3] === ['id_cost' => 1, 'date' => $M . '-01', 'amount' => 5150.5, 'description' => 'Loyer'], json_encode($e));
verifie('le mois est relu avant d’écrire', $GLOBALS['envois'][0][1] === 'GET' && $GLOBALS['envois'][0][2] === '/shops/4/costs?period=' . $M);
$H = magasinDe(cockpit('GET', '/frais-fixes', [], ['mois' => $M]), 4);
$p = posteDe($H['vue'], $id['Loyer']);
verifie('le cockpit garde ce que le franchisé avait saisi, pour le barrer', $p['montant'] === 5150.5 && ($p['corrige']['saisi'] ?? null) === 4800.0 && $p['corrige']['par'] === 'Sam');
verifie('la correction est au journal', str_contains(end($GLOBALS['journal']), 'Halle') && str_contains(end($GLOBALS['journal']), '4 800,00 € → 5 150,50 €'));
cockpit('POST', '/frais-fixes/corriger', ['shop' => 4, 'mois' => $M, 'poste' => $id['Loyer'], 'montant' => 5200]);
$p = posteDe(magasinDe(cockpit('GET', '/frais-fixes', [], ['mois' => $M]), 4)['vue'], $id['Loyer']);
verifie('corrigé deux fois : le montant barré reste celui du franchisé', $p['montant'] === 5200.0 && $p['corrige']['saisi'] === 4800.0);
cockpit('POST', '/frais-fixes/corriger', ['shop' => 4, 'mois' => $M, 'poste' => $id['Loyer'], 'montant' => 4800]);
verifie('remis au montant du franchisé : plus de correction', !isset(posteDe(magasinDe(cockpit('GET', '/frais-fixes', [], ['mois' => $M]), 4)['vue'], $id['Loyer'])['corrige']));
$r = cockpit('POST', '/frais-fixes/corriger', ['shop' => 4, 'mois' => $M, 'poste' => $id['Eau'], 'montant' => '120']);
$e = ecritures();
verifie('un poste pas rempli : la ligne est créée au 1er du mois, au type et au nom du poste', ($r['fait'] ?? '') === 'cree' && $e[0][1] === 'POST' && $e[0][2] === '/shops/4/costs' && $e[0][3] === ['id_cost' => $tp['Eau'], 'date' => $M . '-01', 'amount' => 120.0, 'description' => 'Eau']);
$p = posteDe(magasinDe(cockpit('GET', '/frais-fixes', [], ['mois' => $M]), 4)['vue'], $id['Eau']);
verifie('ce que le siège a rempli se lit « pas rempli » barré', $p['montant'] === 120.0 && array_key_exists('saisi', $p['corrige']) && $p['corrige']['saisi'] === null);
$r = cockpit('POST', '/frais-fixes/corriger', ['shop' => 4, 'mois' => $M, 'poste' => $id['Eau'], 'montant' => 120]);
verifie('le même montant : rien ne part', ($r['fait'] ?? '') === 'rien' && ecritures() === []);
$ligne(407, 4, $M, 80.0, 'eau', 2);
$r = cockpit('POST', '/frais-fixes/corriger', ['shop' => 4, 'mois' => $M, 'poste' => $id['Eau'], 'montant' => 200]);
$e = ecritures();
verifie('deux lignes du même poste : la plus ancienne prend le montant, l’autre est supprimée', ($r['reunies'] ?? 0) === 1 && count($e) === 2 && $e[0][1] === 'PATCH' && $e[0][2] === '/shops/costs/407' && $e[0][3]['description'] === 'Eau'
    && $e[1][1] === 'DELETE' && $e[1][2] === '/shops/costs/901' && !isset($GLOBALS['tfb'][901]) && $GLOBALS['tfb'][407]['amount'] === 200.0, json_encode($e));
$r = cockpit('POST', '/frais-fixes/corriger', ['shop' => 4, 'mois' => $M, 'poste' => $id['Eau'], 'montant' => null]);
verifie('un montant vide supprime la ligne : le poste est à remplir', ($r['fait'] ?? '') === 'efface' && in_array('Eau', magasinDe(cockpit('GET', '/frais-fixes', [], ['mois' => $M]), 4)['vue']['aRemplir'], true));
verifie('un montant illisible ou négatif : 422, rien ne part', (cockpit('POST', '/frais-fixes/corriger', ['shop' => 4, 'mois' => $M, 'poste' => $id['Loyer'], 'montant' => '-5'])['ok'] ?? null) === false && http_response_code() === 422 && ecritures() === []);
verifie('un poste pas retenu ne se corrige pas', (cockpit('POST', '/frais-fixes/corriger', ['shop' => 4, 'mois' => $M, 'poste' => $id['Carburant'], 'montant' => 10])['ok'] ?? null) === false && http_response_code() === 404 && ecritures() === []);
verifie('un magasin inconnu : 404', (cockpit('POST', '/frais-fixes/corriger', ['shop' => 77, 'mois' => $M, 'poste' => $id['Loyer'], 'montant' => 10])['ok'] ?? null) === false && http_response_code() === 404);
$GLOBALS['panne'] = ['PATCH' => 0];
$r = cockpit('POST', '/frais-fixes/corriger', ['shop' => 4, 'mois' => $M, 'poste' => $id['Loyer'], 'montant' => 9999]);
verifie('TF Buddy muet : issue incertaine, rien n’est rejoué ni gardé', ($r['incertain'] ?? false) === true && http_response_code() === 504 && count(ecritures()) === 1 && Db::row('SELECT 1 AS x FROM con_frais_fixes_corr WHERE shop_id = ? AND poste = ?', ['4', $id['Loyer']]) === null);
$GLOBALS['panne'] = ['PATCH' => 403];
$r = cockpit('POST', '/frais-fixes/corriger', ['shop' => 4, 'mois' => $M, 'poste' => $id['Loyer'], 'montant' => 9999]);
verifie('TF Buddy refuse : 502, avec sa raison', ($r['ok'] ?? null) === false && http_response_code() === 502 && str_contains($r['error'], 'REFUS_TEST'));
$GLOBALS['panne'] = [];

echo "\nRattacher une ligne hors structure\n";
$r = cockpit('POST', '/frais-fixes/rattacher', ['shop' => 4, 'mois' => $M, 'ligne' => 405, 'poste' => $id['Comptable']]);
$e = ecritures();
verifie('la ligne prend le nom et le type du poste, son montant et sa date restent', ($r['ok'] ?? false) && count($e) === 1 && $e[0][2] === '/shops/costs/405' && $e[0][3] === ['id_cost' => $tp['Comptable'], 'date' => $M . '-01', 'amount' => 300.0, 'description' => 'Comptable'], json_encode($e));
$H = magasinDe(cockpit('GET', '/frais-fixes', [], ['mois' => $M]), 4);
verifie('elle compte dans le poste et sort du hors structure', posteDe($H['vue'], $id['Comptable'])['montant'] === 300.0 && array_column($H['vue']['hors'], 'id') === [403, 404]);
verifie('une ligne déjà dans la structure ne se rattache pas', (cockpit('POST', '/frais-fixes/rattacher', ['shop' => 4, 'mois' => $M, 'ligne' => 401, 'poste' => $id['Comptable']])['ok'] ?? null) === false && http_response_code() === 404 && ecritures() === []);
verifie('la ligne d’un autre magasin non plus', (cockpit('POST', '/frais-fixes/rattacher', ['shop' => 4, 'mois' => $M, 'ligne' => 301, 'poste' => $id['Loyer']])['ok'] ?? null) === false && ecritures() === []);

echo "\nVérifier, effacer le hors structure\n";
$r = cockpit('POST', '/frais-fixes/verifier', ['shop' => 4, 'mois' => $M, 'verifie' => true]);
$H = magasinDe(cockpit('GET', '/frais-fixes', [], ['mois' => $M]), 4);
verifie('le mois du magasin est vérifié, par qui', ($r['verifie'] ?? false) && $H['verif']['aJour'] === true && $H['verif']['par'] === 'Sam' && magasinDe(cockpit('GET', '/frais-fixes', [], ['mois' => $M]), 5)['verif'] === null);
verifie('effacer une ligne de la structure : refus, rien ne part', (cockpit('POST', '/frais-fixes/effacer', ['shop' => 4, 'mois' => $M, 'lignes' => [403, 401]])['ok'] ?? null) === false && http_response_code() === 409 && ecritures() === [] && isset($GLOBALS['tfb'][403]));
verifie('effacer la ligne d’un autre mois ou d’un autre magasin : refus', (cockpit('POST', '/frais-fixes/effacer', ['shop' => 4, 'mois' => $M, 'lignes' => [301]])['ok'] ?? null) === false && (cockpit('POST', '/frais-fixes/effacer', ['shop' => 4, 'mois' => $M, 'lignes' => [406]])['ok'] ?? null) === false && isset($GLOBALS['tfb'][301], $GLOBALS['tfb'][406]));
$r = cockpit('POST', '/frais-fixes/effacer', ['shop' => 4, 'mois' => $M, 'lignes' => [403]]);
$e = ecritures();
verifie('une ligne hors structure est supprimée dans TF Buddy, avec le compte du cockpit', ($r['ok'] ?? false) && $r['effaces'] === [403] && count($e) === 1 && $e[0][0] === 'cockpit' && $e[0][1] === 'DELETE' && !isset($GLOBALS['tfb'][403]));
verifie('l’effacement est au journal, avec le nom de la ligne', str_contains(end($GLOBALS['journal']), 'Leasing voiture') && str_contains(end($GLOBALS['journal']), '695,00 €'));
$H = magasinDe(cockpit('GET', '/frais-fixes', [], ['mois' => $M]), 4);
verifie('ce qui change après la vérification se voit', $H['verif'] !== null && $H['verif']['aJour'] === false);
$GLOBALS['panne'] = ['DELETE' => 0];
$r = cockpit('POST', '/frais-fixes/effacer', ['shop' => 4, 'mois' => $M, 'lignes' => [404]]);
verifie('TF Buddy muet pendant l’effacement : incertain, relire', ($r['incertain'] ?? false) === true && $r['effaces'] === [] && http_response_code() === 504);
$GLOBALS['panne'] = [];
cockpit('POST', '/frais-fixes/verifier', ['shop' => 4, 'mois' => $M, 'verifie' => false]);
verifie('la vérification se retire', magasinDe(cockpit('GET', '/frais-fixes', [], ['mois' => $M]), 4)['verif'] === null);

echo "\nAu dashboard du magasin : les postes de la marque, rien d’autre\n";
cockpit('POST', '/frais-fixes/corriger', ['shop' => 4, 'mois' => $M, 'poste' => $id['Loyer'], 'montant' => 5150.5]);
$x = magasin('lire', ['shop' => '4', 'mois' => $M]);
$T = $x['structure'];
verifie('l’onglet rend les postes par groupe, leur montant et leur hors TVA', $T['lu'] === true && posteDe($T, $id['Loyer'])['montant'] === 5150.5 && posteDe($T, $id['Électricité et gaz'])['ht'] === 1000.0 && $T['caHt'] === 50000.0 && $T['clos'] === true);
verifie('les postes à remplir sont dits', $T['aRemplir'] === ['Eau', 'Secrétariat social'] && $T['postes'] === 5);
verifie('aucune trace de la correction du siège, ni des lignes hors structure', !str_contains((string) json_encode($T), 'corrige') && !str_contains((string) json_encode($T), '4800') && !isset($T['hors']) && !str_contains((string) json_encode($T), 'Carburant'));
verifie('le nombre de lignes du mois, pour « Copier du mois précédent »', $T['nLignes'] === 4);
$r = magasin('poste', ['shop' => 4, 'mois' => $M, 'poste' => $id['Eau'], 'montant' => 113.4]);
$e = ecritures();
verifie('le magasin remplit un poste : créé avec SON compte, jamais celui du cockpit', ($r['ok'] ?? false) && count($e) === 1 && $e[0][0] === 'magasin' && $e[0][1] === 'POST' && $e[0][3] === ['id_cost' => $tp['Eau'], 'date' => $M . '-01', 'amount' => 113.4, 'description' => 'Eau'] && ecritures('cockpit') === [], json_encode([$r, $e]));
$r = magasin('poste', ['shop' => 4, 'mois' => $M, 'poste' => $id['Eau'], 'montant' => 118]);
verifie('il le change : la ligne prend le montant', ($r['fait'] ?? '') === 'modifie' && ecritures()[0][1] === 'PATCH' && posteDe(magasin('lire', ['shop' => '4', 'mois' => $M])['structure'], $id['Eau'])['montant'] === 118.0);
$r = magasin('poste', ['shop' => 4, 'mois' => $M, 'poste' => $id['Eau'], 'montant' => '']);
verifie('il le vide : le poste redevient à remplir', ($r['fait'] ?? '') === 'efface' && in_array('Eau', magasin('lire', ['shop' => '4', 'mois' => $M])['structure']['aRemplir'], true));
verifie('un poste pas retenu ne se saisit pas', (magasin('poste', ['shop' => 4, 'mois' => $M, 'poste' => $id['Carburant'], 'montant' => 50])['ok'] ?? null) === false && http_response_code() === 404 && ecritures() === []);
verifie('un montant négatif : 422', (magasin('poste', ['shop' => 4, 'mois' => $M, 'poste' => $id['Eau'], 'montant' => -3])['ok'] ?? null) === false && http_response_code() === 422 && ecritures() === []);
$GLOBALS['shopJeton'] = 5;
$r = magasin('poste', ['shop' => 4, 'mois' => $M, 'poste' => $id['Eau'], 'montant' => 50]);
verifie('le compte d’un autre magasin : refus, rien ne part', ($r['ok'] ?? null) === false && http_response_code() === 403 && ecritures() === []);
$GLOBALS['shopJeton'] = 4; $GLOBALS['jeton'] = null;
$r = magasin('poste', ['shop' => 4, 'mois' => $M, 'poste' => $id['Eau'], 'montant' => 50]);
verifie('sans compte du magasin : refus, le cockpit n’écrit pas à sa place', ($r['ok'] ?? null) === false && http_response_code() === 403 && ecritures() === []);
$GLOBALS['jeton'] = 'j'; $GLOBALS['panne'] = ['POST' => 0];
$r = magasin('poste', ['shop' => 4, 'mois' => $M, 'poste' => $id['Eau'], 'montant' => 50]);
verifie('TF Buddy muet : incertain, relire', ($r['incertain'] ?? false) === true && http_response_code() === 504);
$GLOBALS['panne'] = [];
foreach ([['ajout', ['shop' => 4, 'nom' => 'Voiture', 'montant' => 100, 'mois' => $M, 'repeter' => 'mois']], ['modifier', ['shop' => 4, 'id' => 401, 'mois' => $M, 'type' => 1, 'date' => $M . '-01', 'montant' => 1, 'description' => 'Voiture']],
    ['supprimer', ['shop' => 4, 'id' => 401, 'mois' => $M]], ['tva', ['shop' => 4, 'poste' => 'Loyer', 'tva' => true, 'taux' => 21]], ['annuler', ['shop' => 4, 'lot' => str_repeat('a', 16)]]] as [$quoi, $b]) {
    $r = magasin($quoi, $b);
    verifie('« ' . $quoi . ' » libre est refusé une fois la structure publiée (409), rien ne part', ($r['ok'] ?? null) === false && ($r['structure'] ?? false) === true && http_response_code() === 409 && $GLOBALS['envois'] === []);
}
verifie('la ligne 401 n’a pas bougé', $GLOBALS['tfb'][401]['amount'] === 5150.5 && $GLOBALS['tfb'][401]['description'] === 'Loyer');

echo "\nLes postes sont les types de frais de TF Buddy\n";
$editer = static fn (): array => cockpit('GET', '/frais-fixes')['structure']['edition'];
$avec = static function (array $E, string ...$noms): array {
    foreach ($noms as $n) { $E['postes'][] = ['id' => 't' . substr(md5($n), 0, 8), 'groupe' => 'gestion', 'nom' => $n, 'tva' => true, 'taux' => 21, 'retenu' => true]; }
    return $E;
};
$publier = static fn (array $E): array => cockpit('POST', '/frais-fixes/structure/publier', ['structure' => $E]);
$combien = static fn (string $n): int => count(array_keys($GLOBALS['types'], $n, true));
$P = ffPubliee(); $nT = count($GLOBALS['types']); $nJ = count($GLOBALS['journal']);
$GLOBALS['panneType'] = 'refus';
$r = $publier($avec($editer(), 'Internet'));
verifie('TF Buddy refuse de créer un type : 502, rien n’est publié, l’ancienne structure reste', ($r['ok'] ?? null) === false && http_response_code() === 502 && str_contains($r['error'], 'REFUS_TEST') && str_contains($r['error'], 'rien n’est publié')
    && ffPubliee() === $P && ffLire(true)['publie'] === $P && count($GLOBALS['types']) === $nT && count($GLOBALS['journal']) === $nJ, json_encode($r));
$GLOBALS['panneNom'] = 'Téléphone';
$r = $publier($avec($editer(), 'Internet', 'Téléphone'));
verifie('un refus en cours de route : rien n’est publié, ce qui est déjà créé est dit et mis au journal', ($r['ok'] ?? null) === false && http_response_code() === 502 && str_contains($r['error'], 'créés : Internet') && ffPubliee() === $P
    && $combien('Internet') === 1 && $combien('Téléphone') === 0 && str_contains(end($GLOBALS['journal']), 'publication interrompue'), json_encode($r));
$GLOBALS['panneType'] = null; $GLOBALS['panneNom'] = null;
$r = $publier($avec($editer(), 'Internet', 'Téléphone'));
verifie('à la publication suivante le type déjà créé est repris par son nom, jamais créé deux fois', ($r['ok'] ?? false) && $r['crees'] === ['Téléphone'] && $combien('Internet') === 1 && $combien('Téléphone') === 1
    && count(array_filter(ecritures(), static fn ($x) => $x[2] === '/costs')) === 1 && $r['postes'] === 7, json_encode($r));
$GLOBALS['panneType'] = 'muet';
$r = $publier($avec($editer(), 'Nettoyage'));
$e = array_values(array_filter($GLOBALS['envois'], static fn ($x) => $x[2] === '/costs'));
verifie('TF Buddy crée le type sans répondre : la liste relue le retrouve, une seule création', ($r['ok'] ?? false) && $r['crees'] === ['Nettoyage'] && $combien('Nettoyage') === 1
    && array_column($e, 1) === ['GET', 'POST', 'GET', 'GET'] && array_column(ffPubliee()['postes'], 'type', 'nom')['Nettoyage'] === array_search('Nettoyage', $GLOBALS['types'], true), json_encode([$r, array_column($e, 1)]));
$GLOBALS['panneType'] = 'sansId';
$r = $publier($avec($editer(), 'Alarme'));
verifie('une réponse sans numéro : le type est retrouvé par son nom', ($r['ok'] ?? false) && $combien('Alarme') === 1 && array_column(ffPubliee()['postes'], 'type', 'nom')['Alarme'] === array_search('Alarme', $GLOBALS['types'], true));
$GLOBALS['panneType'] = null; $GLOBALS['panne'] = ['POST' => 0];
$P = ffPubliee();
$r = $publier($avec($editer(), 'Gardiennage'));
verifie('TF Buddy muet, et rien de créé : incertain (504), rien n’est publié', ($r['incertain'] ?? false) === true && http_response_code() === 504 && ffPubliee() === $P && $combien('Gardiennage') === 0, json_encode($r));
$GLOBALS['panne'] = ['GET' => 0];
verifie('TF Buddy ne rend pas ses types : rien n’est publié, rien n’est écrit', ($publier($editer())['ok'] ?? null) === false && http_response_code() === 502 && ecritures() === [] && ffPubliee() === $P);
$GLOBALS['panne'] = [];

$E = $editer(); $tEau = $tp['Eau'];
foreach ($E['postes'] as $i => $p) { if ($p['nom'] === 'Eau') { $E['postes'][$i]['nom'] = 'Eau de ville'; } }
$r = $publier($E);
$e = ecritures();
$P = ffPubliee(); $pEau = array_column($P['postes'], null, 'id')[$id['Eau']];
verifie('un poste renommé renomme son type dans TF Buddy, sans en créer', ($r['ok'] ?? false) && $r['renommes'] === ['Eau → Eau de ville'] && $r['crees'] === [] && count($e) === 1 && $e[0] === ['cockpit', 'PATCH', '/costs/' . $tEau, ['name' => 'Eau de ville']]
    && $GLOBALS['types'][$tEau] === 'Eau de ville' && $pEau['type'] === $tEau && $pEau['anciens'] === ['eau'] && str_contains(end($GLOBALS['journal']), 'Eau → Eau de ville'), json_encode([$r, $e]));
$GLOBALS['panneType'] = 'refus';
$E = $editer();
foreach ($E['postes'] as $i => $p) { if ($p['nom'] === 'Eau de ville') { $E['postes'][$i]['nom'] = 'Eau courante'; } }
verifie('TF Buddy refuse le renommage : rien n’est publié', ($publier($E)['ok'] ?? null) === false && http_response_code() === 502 && ffPubliee() === $P && $GLOBALS['types'][$tEau] === 'Eau de ville');
$GLOBALS['panneType'] = null;
$E = $editer();
foreach ($E['postes'] as $i => $p) { if ($p['nom'] === 'Comptable') { $E['postes'][$i]['nom'] = 'Honoraires'; } }
$r = $publier($E);
verifie('renommé au nom d’un type qui existe : le poste prend ce type, rien n’est écrit', ($r['ok'] ?? false) && ecritures() === [] && array_column(ffPubliee()['postes'], 'type', 'nom')['Honoraires'] === 4 && $GLOBALS['types'][$tp['Comptable']] === 'Comptable');
$E = $editer(); $E['postes'][0]['type'] = 3;
foreach ($E['postes'] as $i => $p) { if ($p['nom'] === 'Carburant') { $E['postes'][$i]['retenu'] = true; $E['postes'][$i]['groupe'] = 'gestion'; $E['postes'][$i]['type'] = 2; } }
$r = $publier($E);
$tp2 = array_column(ffPubliee()['postes'], 'type', 'nom');
verifie('le type envoyé par l’écran ne compte pas : celui du poste est celui de TF Buddy', ($r['ok'] ?? false) && $tp2['Loyer'] === 1 && $r['crees'] === ['Carburant'] && $tp2['Carburant'] === array_search('Carburant', $GLOBALS['types'], true) && $tp2['Carburant'] !== 2, json_encode([$r, $tp2]));

$S = ffPubliee(); $tLoyer = $tp2['Loyer'];
$GLOBALS['tfb'] = array_filter($GLOBALS['tfb'], static fn ($l) => $l['id_shop'] !== 2);
$ligne(201, 2, $M, 3000.0, 'bail commercial', $tLoyer); $ligne(202, 2, $M, 150.0, 'Leasing voiture', $tLoyer); $ligne(203, 2, $M, 90.0, 'Secrétariat social', $tLoyer);
$ligne(204, 2, $M, 40.0, 'eau', $tEau); $ligne(205, 2, $M, 25.0, 'compteur', $tEau); $ligne(206, 2, $M, 12.0, 'divers', 6); $ligne(207, 2, $M, 70.0, '', $tLoyer);
$Co = magasinDe(cockpit('GET', '/frais-fixes', [], ['mois' => $M]), 2)['vue'];
verifie('une ligne au type d’un poste compte dans ce poste, quel que soit son libellé', posteDe($Co, $id['Loyer'])['montant'] === 3070.0 && posteDe($Co, $id['Loyer'])['lignes'] === [201, 207] && posteDe($Co, $id['Loyer'])['cumul'] === [['nom' => 'bail commercial', 'montant' => 3000.0], ['nom' => 'Loyer', 'montant' => 70.0]], json_encode(posteDe($Co, $id['Loyer'])));
verifie('le nom d’abord : une ligne au nom d’un autre poste le suit, celle au nom d’un poste pas retenu reste hors structure', posteDe($Co, $id['Secrétariat social'])['montant'] === 90.0 && array_column($Co['hors'], 'id') === [202, 206], json_encode(array_column($Co['hors'], 'id')));
verifie('l’ancien nom et le type mènent au même poste renommé', posteDe($Co, $id['Eau'])['montant'] === 65.0 && posteDe($Co, $id['Eau'])['nom'] === 'Eau de ville' && posteDe($Co, $id['Eau'])['cumul'] === [['nom' => 'eau', 'montant' => 40.0], ['nom' => 'compteur', 'montant' => 25.0]]);
$PL = array_column(phLignesPanel(PanelApi::get('/shops/2/costs?period=' . $M)), 'montant', 'cle');
verifie('le P&L range les lignes comme le cockpit', ($PL['loyer'] ?? null) === 3070.0 && ($PL['eau de ville'] ?? null) === 65.0 && !isset($PL['eau']) && ($PL['secrétariat social'] ?? null) === 90.0 && ($PL['leasing voiture'] ?? null) === 150.0 && ($PL['divers'] ?? null) === 12.0, json_encode($PL));
$dl = array_column(phDetailLignes(phListeDuMagasin(PanelApi::get('/shops/2/costs?period=' . $M), 2), 2), null, 'id');
verifie('le dashboard aussi, et le libellé du magasin reste lisible', $dl[201]['poste'] === 'Loyer' && $dl[201]['description'] === 'bail commercial' && $dl[202]['poste'] === 'Leasing voiture' && $dl[207]['poste'] === 'Loyer' && $dl[206]['poste'] === 'divers');
$r = cockpit('POST', '/frais-fixes/corriger', ['shop' => 2, 'mois' => $M, 'poste' => $id['Loyer'], 'montant' => 3100]);
$e = ecritures();
verifie('corriger ce poste : la plus ancienne ligne prend le montant et le nom du poste, l’autre est réunie', ($r['ok'] ?? false) && ($r['reunies'] ?? 0) === 1 && $e[0][2] === '/shops/costs/201' && $e[0][3] === ['id_cost' => $tLoyer, 'date' => $M . '-01', 'amount' => 3100.0, 'description' => 'Loyer']
    && $e[1][1] === 'DELETE' && $e[1][2] === '/shops/costs/207' && isset($GLOBALS['tfb'][202], $GLOBALS['tfb'][203]), json_encode($e));
verifie('sans structure publiée, une ligne garde son libellé', (static function () use ($tLoyer) { $g = Db::row('SELECT value FROM ceo_app_setting WHERE key = ?', [FF_CLE])['value']; Db::exec('UPDATE ceo_app_setting SET value = ? WHERE key = ?', ['{}', FF_CLE]); ffLire(true); $n = ffNomDeLigne('bail commercial', $tLoyer, 'Loyer'); Db::exec('UPDATE ceo_app_setting SET value = ? WHERE key = ?', [$g, FF_CLE]); ffLire(true); return $n === 'bail commercial' && ffNomDeLigne('bail commercial', $tLoyer, 'Loyer') === 'Loyer'; })());

echo "\nStandardiser : cumuler un libellé pour toujours, réécrire les lignes\n";
$GLOBALS['tfb'] = array_filter($GLOBALS['tfb'], static fn ($l) => $l['id_shop'] !== 2);
$ligne(211, 2, $M, 3000.0, 'bail commercial', 6); $ligne(212, 2, $M, 150.0, 'Leasing voiture', 6); $ligne(213, 2, $M, 70.0, 'LOYER', $tLoyer); $ligne(214, 2, $M, 12.0, 'timbres', 6);
$ligne(215, 2, $M, 40.0, 'Eau de ville', $tEau); $ligne(216, 2, $M1, 2900.0, 'bail commercial', 6);
$P = ffPubliee(); $nJ = count($GLOBALS['journal']);
$Co = magasinDe(cockpit('GET', '/frais-fixes', [], ['mois' => $M]), 2);
verifie('avant : « bail commercial » est hors structure', array_column($Co['vue']['hors'], 'id') === [211, 212, 214] && posteDe($Co['vue'], $id['Loyer'])['montant'] === 70.0 && $Co['aReecrire'] === 1);
$r = cockpit('POST', '/frais-fixes/cumuler', ['libelle' => 'bail commercial', 'poste' => $id['Loyer'], 'shop' => 2]);
$pL = array_column(ffPubliee()['postes'], null, 'id')[$id['Loyer']];
verifie('« toujours » : le libellé s’ajoute à ce que le poste cumule, rien n’est écrit dans TF Buddy', ($r['ok'] ?? false) && $pL['aussi'] === [['nom' => 'bail commercial', 'vu' => ['Corbais']]] && ecritures() === [] && $GLOBALS['envois'] === []
    && str_contains(end($GLOBALS['journal']), 'bail commercial') && ffLire(true)['publieLe'] === ffLire()['publieLe'] && $pL['type'] === $tLoyer, json_encode([$r, $pL['aussi']]));
$Co = magasinDe(cockpit('GET', '/frais-fixes', [], ['mois' => $M]), 2);
verifie('la ligne compte dans le poste, ce mois-ci comme les autres', array_column($Co['vue']['hors'], 'id') === [212, 214] && posteDe($Co['vue'], $id['Loyer'])['montant'] === 3070.0 && $Co['aReecrire'] === 2
    && posteDe(magasinDe(cockpit('GET', '/frais-fixes', [], ['mois' => $M1]), 2)['vue'], $id['Loyer'])['montant'] === 2900.0);
verifie('le P&L et le dashboard la rangent dans le poste', (array_column(phLignesPanel(PanelApi::get('/shops/2/costs?period=' . $M)), 'montant', 'cle')['loyer'] ?? null) === 3070.0
    && array_column(phDetailLignes(phListeDuMagasin(PanelApi::get('/shops/2/costs?period=' . $M), 2), 2), 'poste', 'id')[211] === 'Loyer');
$nJ = count($GLOBALS['journal']);
verifie('le même libellé dans le même poste : rien ne change', (cockpit('POST', '/frais-fixes/cumuler', ['libelle' => 'Bail  Commercial', 'poste' => $id['Loyer']])['ok'] ?? false) && count($GLOBALS['journal']) === $nJ && count(array_column(ffPubliee()['postes'], null, 'id')[$id['Loyer']]['aussi']) === 1);
verifie('déjà cumulé dans un autre poste : 409', (cockpit('POST', '/frais-fixes/cumuler', ['libelle' => 'bail commercial', 'poste' => $id['Secrétariat social']])['ok'] ?? null) === false && http_response_code() === 409);
verifie('le nom d’un poste retenu ne se cumule pas : 422', (cockpit('POST', '/frais-fixes/cumuler', ['libelle' => 'Secrétariat social', 'poste' => $id['Loyer']])['ok'] ?? null) === false && http_response_code() === 422);
verifie('un poste inconnu ou pas retenu : 404', (cockpit('POST', '/frais-fixes/cumuler', ['libelle' => 'timbres', 'poste' => $id['Leasing voiture']])['ok'] ?? null) === false && http_response_code() === 404);
cockpit('PUT', '/frais-fixes/structure', ['structure' => $editer()]);
$r = cockpit('POST', '/frais-fixes/cumuler', ['libelle' => 'Leasing voiture', 'poste' => $id['Secrétariat social'], 'shop' => 2]);
$Pn = ffPubliee(); $pS = array_column($Pn['postes'], null, 'id')[$id['Secrétariat social']];
verifie('le libellé d’un poste pas retenu : ce poste disparaît, son libellé et ses magasins passent au poste', ($r['ok'] ?? false) && !in_array('Leasing voiture', array_column($Pn['postes'], 'nom'), true) && $pS['aussi'] === [['nom' => 'Leasing voiture', 'vu' => ['Halle', 'Corbais']]], json_encode($pS['aussi']));
verifie('le brouillon en cours le reçoit aussi', array_column(ffLire(true)['brouillon']['postes'], null, 'id')[$id['Secrétariat social']]['aussi'] === $pS['aussi']);
$r = $publier($editer());
verifie('publier garde ce que les postes cumulent, sans type de plus dans TF Buddy', ($r['ok'] ?? false) && $r['crees'] === [] && array_column(ffPubliee()['postes'], null, 'id')[$id['Loyer']]['aussi'] === [['nom' => 'bail commercial', 'vu' => ['Corbais']]] && ffLire()['brouillon'] === null);

$S = ffPubliee(); $tSec = array_column($S['postes'], 'type', 'id')[$id['Secrétariat social']];
$Co = magasinDe(cockpit('GET', '/frais-fixes', [], ['mois' => $M]), 2);
verifie('à réécrire : les lignes sous un autre libellé ou un autre type que leur poste', $Co['aReecrire'] === 3 && array_column($Co['vue']['hors'], 'id') === [214]);
$avant = $GLOBALS['tfb'];
$r = cockpit('POST', '/frais-fixes/reecrire', ['shop' => 2, 'mois' => $M]);
$e = ecritures();
verifie('réécrire : chaque ligne prend le nom et le type de son poste, avec le compte du cockpit', ($r['ok'] ?? false) && $r['reecrites'] === 3 && $r['reste'] === 0 && count($e) === 3 && array_unique(array_column($e, 0)) === ['cockpit'] && array_unique(array_column($e, 1)) === ['PATCH']
    && $e[0][2] === '/shops/costs/211' && $e[0][3] === ['id_cost' => $tLoyer, 'date' => $M . '-01', 'amount' => 3000.0, 'description' => 'Loyer']
    && $e[1][2] === '/shops/costs/212' && $e[1][3] === ['id_cost' => $tSec, 'date' => $M . '-01', 'amount' => 150.0, 'description' => 'Secrétariat social'] && $e[2][2] === '/shops/costs/213' && $e[2][3]['description'] === 'Loyer', json_encode([$r, $e]));
verifie('ni montant ni date ne changent, le hors structure et les autres mois ne sont pas touchés', $GLOBALS['tfb'][211]['amount'] === 3000.0 && $GLOBALS['tfb'][214] === $avant[214] && $GLOBALS['tfb'][215] === $avant[215] && $GLOBALS['tfb'][216] === $avant[216]
    && array_sum(array_column(array_filter($GLOBALS['tfb'], static fn ($l) => $l['id_shop'] === 2), 'amount')) === array_sum(array_column(array_filter($avant, static fn ($l) => $l['id_shop'] === 2), 'amount')));
verifie('le mois est relu avant d’écrire, la réécriture est au journal', $GLOBALS['envois'][0][1] === 'GET' && $GLOBALS['envois'][0][2] === '/shops/2/costs?period=' . $M && str_contains(end($GLOBALS['journal']), '3 lignes réécrites'));
$Co = magasinDe(cockpit('GET', '/frais-fixes', [], ['mois' => $M]), 2);
verifie('après : le même total par poste, plus rien à réécrire', $Co['aReecrire'] === 0 && posteDe($Co['vue'], $id['Loyer'])['montant'] === 3070.0 && posteDe($Co['vue'], $id['Loyer'])['cumul'] === [] && posteDe($Co['vue'], $id['Secrétariat social'])['montant'] === 150.0);
$r = cockpit('POST', '/frais-fixes/reecrire', ['shop' => 2, 'mois' => $M]);
verifie('relancé : rien ne part', ($r['ok'] ?? false) && $r['reecrites'] === 0 && ecritures() === []);
$GLOBALS['panne'] = ['PATCH' => 403];
$r = cockpit('POST', '/frais-fixes/reecrire', ['shop' => 2, 'mois' => $M1]);
verifie('TF Buddy refuse : 502, arrêt à la première ligne', ($r['ok'] ?? null) === false && http_response_code() === 502 && $r['reecrites'] === 0 && count(ecritures()) === 1 && str_contains($r['error'], 'REFUS_TEST'));
$GLOBALS['panne'] = ['PATCH' => 0];
$r = cockpit('POST', '/frais-fixes/reecrire', ['shop' => 2, 'mois' => $M1]);
verifie('TF Buddy muet : incertain (504), rien n’est rejoué', ($r['incertain'] ?? false) === true && http_response_code() === 504 && count(ecritures()) === 1 && $GLOBALS['tfb'][216]['description'] === 'bail commercial');
$GLOBALS['panne'] = [];
for ($i = 0; $i < FFX_REECRIRE_MAX + 5; $i++) { $ligne(3000 + $i, 3, $M1, 1.0, 'bail commercial', 6); }
$r = cockpit('POST', '/frais-fixes/reecrire', ['shop' => 3, 'mois' => $M1]);
$r2 = cockpit('POST', '/frais-fixes/reecrire', ['shop' => 3, 'mois' => $M1]);
verifie('beaucoup de lignes : un lot par appel, le reste au suivant', $r['reecrites'] === FFX_REECRIRE_MAX && $r['reste'] === 5 && $r2['reecrites'] === 5 && $r2['reste'] === 0);
verifie('un magasin inconnu, un mois illisible : rien ne part', (cockpit('POST', '/frais-fixes/reecrire', ['shop' => 77, 'mois' => $M])['ok'] ?? null) === false && (cockpit('POST', '/frais-fixes/reecrire', ['shop' => 2, 'mois' => 'x'])['ok'] ?? null) === false && ecritures() === []);

echo "\nLes fichiers de l’écran\n";
$racine = dirname(__DIR__, 2);
$app = (string) file_get_contents($racine . '/shared/public/assets/js/app.js');
$tpl = (string) file_get_contents($racine . '/shared/public/assets/js/templates.js');
$idx = (string) file_get_contents($racine . '/shared/public/api/index.php');
verifie('l’écran est au rail, sous Vérification', str_contains($app, "['fraisFixes', 'Frais fixes', 0]") && str_contains($app, "fraisFixes: 'verification/frais-fixes'") && str_contains($app, "fraisFixes: 'isFrF'"));
verifie('le gabarit et la feuille de style sont branchés', str_contains($tpl, 'tplFraisFixes(c, x)') && str_contains((string) file_get_contents($racine . '/shared/public/index.html'), 'assets/css/frais-fixes.css'));
verifie('le routeur sert le cockpit et le poste du magasin', str_contains($idx, 'ffxRoute($method, $path)') && str_contains($idx, "'/exploitation/frais/poste'"));
verifie('/frais-fixes n’est pas un écran de magasin', !preg_match("#'/frais-fixes'#", (string) file_get_contents($racine . '/shared/src/acces.php')));
$fr = (string) file_get_contents($racine . '/panel/public/dashboard/frais.js');
verifie('le dashboard écrit un poste avec le compte du magasin', str_contains($fr, "'/exploitation/frais/poste'") && !str_contains($fr, 'corrigé par la marque'));
$db = (string) file_get_contents(__DIR__ . '/../../panel/public/dashboard/dashboard.js');
verifie('le dashboard montre le formulaire dès qu’une structure est publiée', str_contains($db, 'if (D.structure && window.DashFrais && window.DashFrais.structure) { return frStructure(D, nav, relire); }') && str_contains($fr, 'window.DashFrais = { html, brancher, confirmer, structure };'));
// Le navigateur émet « change » quand un nouveau dessin ôte un champ en cours de frappe : « 39 » partirait pour « 390 ».
verifie('un montant part en quittant le champ ou sur Entrée, jamais sur « change »', !preg_match("/data-frsm.{0,400}addEventListener\('change'/s", $fr) && str_contains($fr, "if (!el.isConnected || document.activeElement === el) { return; }") && str_contains($fr, "if (e.key === 'Enter')"));
$vals = (string) file_get_contents(__DIR__ . '/../public/assets/js/frais-fixes-vals.js'); $gab = (string) file_get_contents(__DIR__ . '/../public/assets/js/frais-fixes-tpl.js');
verifie('la structure n’a plus de type à choisir : publier dit ce qui sera créé ou renommé dans TF Buddy', !str_contains($gab, 'type de frais dans TF Buddy') && !str_contains($gab, 'poserType') && !str_contains($vals, 'poserType') && !str_contains($gab, 'colspan="7"')
    && str_contains($vals, 'St.tenus') && str_contains($vals, 'r.crees') && str_contains($vals, 'r.renommes'));
verifie('l’écran range les libellés (« cumule aussi », « Cumuler dans… », « Toujours ») et réécrit magasin par magasin, mois par mois', str_contains($gab, 'cumule aussi') && str_contains($gab, 'Cumuler dans…') && str_contains($gab, 'Toujours')
    && str_contains($vals, "'/frais-fixes/cumuler'") && str_contains($vals, "'/frais-fixes/reecrire'") && str_contains($gab, 'Réécrire les lignes dans TF Buddy'));
$css = (string) file_get_contents(__DIR__ . '/../public/assets/css/frais-fixes.css');
verifie('la feuille du cockpit a son préfixe (frf-), pas celui de la fiche franchisé (ff-)', !preg_match('/(^|[\s,}])\.ff[-{ .]/m', $css) && str_contains($css, '.frf-t{'));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
