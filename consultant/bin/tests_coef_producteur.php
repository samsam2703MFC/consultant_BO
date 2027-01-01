#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests du coefficient producteur (consultant/src/coef_producteur.php, 01/01/2027) — sans base, sans réseau : le panel
 * et la base sont des doublures.
 *
 *   php consultant/bin/tests_coef_producteur.php
 *
 * Le périmètre (boulangerie, viennoiserie, pâtisserie, tartes, quiches ; le traiteur dehors, ses quiches dedans), le
 * CA hors TVA ligne par ligne (jamais `sales_net`), les achats lus en base chez le producteur, et le coefficient, qui
 * ne porte que sur les mois couverts par les deux sources.
 */

ob_start();

final class Db
{
    /** [fragment de SQL => lignes] ; la première clé contenue dans la requête gagne. */
    public static array $tables = [];
    public static array $exec = [];
    public static ?string $erreur = null;
    public static function exec(string $sql, array $a = []): void { self::$exec[] = [$sql, $a]; }
    public static function row(string $sql, array $a = []): ?array { return self::rows($sql, $a)[0] ?? null; }
    public static function rows(string $sql, array $a = []): array
    {
        if (self::$erreur !== null) { throw new RuntimeException(self::$erreur); }
        foreach (self::$tables as $cle => $lignes) { if (str_contains($sql, (string) $cle)) { return is_callable($lignes) ? $lignes($a) : $lignes; } }
        return [];
    }
}
final class PanelApi
{
    public static array $reponses = [];
    public static array $lus = [];
    public static bool $configure = true;
    public static array $magasins = [['id' => 3, 'representative_name' => 'Corbais']];
    public static function configured(): bool { return self::$configure; }
    public static function consultantShops(): ?array { return self::$magasins; }
    public static function get(string $p): mixed { self::$lus[] = $p; return self::$reponses[$p] ?? null; }
    public static function getParallele(array $paths, int $front = 4, int $timeout = 25, bool $texte = false, bool $reessai = true): array
    {
        $o = [];
        foreach ($paths as $k => $p) { self::$lus[] = $p; $o[$k] = self::$reponses[$p] ?? null; }
        return $o;
    }
}
$REGLAGES = [];
function setting(string $k, mixed $d = null): mixed { global $REGLAGES; return $REGLAGES[$k] ?? $d; }
function analyseListe($r): array { return is_array($r) && array_is_list($r) ? $r : (is_array($r['data'] ?? null) ? $r['data'] : []); }
/** Le taux de TVA du catalogue, par produit : la doublure de shared/src/pnl_ht.php. */
$TVA = [];
function phTvaProduits(int $sid): array { global $TVA; return $TVA[$sid] ?? []; }

require __DIR__ . '/../src/coef_producteur.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$pres = static fn (?float $a, float $b): bool => $a !== null && abs($a - $b) < 0.01;

// --- le périmètre ------------------------------------------------------------------------------------------------
echo "Le périmètre\n";
verifie('les noms se comparent sans accent ni pluriel', cfpNorme('Pâtisseries') === 'patisserie' && cfpNorme('Tartes') === 'tarte' && cfpNorme('SL Food') === 'slfood');
verifie('boulangerie, viennoiserie, pâtisserie, tartes, quiches : dedans',
    array_map(static fn ($g) => cfpClasseLigne($g, ''), ['Boulangerie', 'Viennoiseries', 'Pâtisserie', 'Tartes', 'Quiches', 'Pain'])
    === ['dans', 'dans', 'dans', 'dans', 'dans', 'dans']);
verifie('traiteur, épicerie, boissons, biscuiterie : dehors',
    array_map(static fn ($g) => cfpClasseLigne($g, ''), ['Traiteur', 'Épicerie', 'Boissons', 'Biscuiterie', 'Fêtes & Occasions'])
    === ['hors', 'hors', 'hors', 'hors', 'hors']);
verifie('un libellé composé tout dedans : dedans', cfpClasseLigne('Tartes · Pâtisserie', 'Tartes') === 'dans');
verifie('« Traiteur · Quiches » : la catégorie tranche', cfpClasseLigne('Traiteur · Quiches', 'Quiches') === 'dans'
    && cfpClasseLigne('Traiteur · Quiches', 'Salades') === 'hors');
verifie('« Traiteur · Quiches » sans catégorie : indécis, compté à part', cfpClasseLigne('Traiteur · Quiches', '') === 'incertain');
verifie('« Traiteur · Quiches », catégorie hors périmètre : dehors', cfpClasseLigne('Traiteur · Quiches', 'Inconnue') === 'hors');
verifie('un groupe vide se tranche sur la catégorie', cfpClasseLigne('', 'Viennoiserie') === 'dans' && cfpClasseLigne('', '') === 'hors');

// --- le CA hors TVA ----------------------------------------------------------------------------------------------
echo "\nLe CA hors TVA (jamais sales_net)\n";
$L = [
    ['group_name' => 'Boulangerie', 'category_name' => 'Pain', 'product_id' => 10, 'sales_value' => '106.00', 'sales_net' => '99.64'],
    ['group_name' => 'Quiches', 'category_name' => 'Quiches', 'product_id' => 20, 'sales_value' => '212.00', 'sales_net' => '199.28'],
    ['group_name' => 'Traiteur', 'category_name' => 'Salades', 'product_id' => 30, 'sales_value' => '500.00', 'sales_net' => '470.00'],
    ['group_name' => 'Boissons', 'category_name' => 'Softs', 'product_id' => 40, 'sales_value' => '121.00', 'sales_net' => '100.00'],
];
$c = cfpCondense($L, [10 => 6.0, 20 => 6.0]);
verifie('le hors TVA est TTC ÷ (1 + taux du catalogue)', $pres($c['ht'], 300.0) && $pres($c['ttc'], 318.0), json_encode($c));
verifie('le traiteur et les boissons ne comptent pas', count($c['groupes']) === 2 && $pres($c['groupes']['Quiches'], 200.0), json_encode($c['groupes']));
$c2 = cfpCondense($L, []);   // sans catalogue : le taux se lit sur la ligne, que TF Buddy écrive « TTC × taux » ou non
verifie('sans catalogue, le taux se lit sur la ligne', $pres($c2['ht'], 300.0) && $c2['sansTaux'] == 0.0, json_encode($c2));
$c3 = cfpCondense([['group_name' => 'Tartes', 'category_name' => 'Tartes', 'product_id' => 0, 'sales_value' => '10.00', 'sales_net' => '7.00']], []);
verifie('aucun taux lisible : à part, jamais estimé', $c3['ht'] == 0.0 && $pres($c3['sansTaux'], 10.0), json_encode($c3));
$c4 = cfpCondense([['group_name' => 'Traiteur · Quiches', 'category_name' => '', 'product_id' => 1, 'sales_value' => '50.00']], [1 => 6.0]);
verifie('l’indécis est compté à part, pas dans le CA', $c4['ht'] == 0.0 && $pres($c4['incertain'], 50.0), json_encode($c4));

// --- les achats chez le producteur -------------------------------------------------------------------------------
echo "\nLes achats chez le producteur\n";
$colonnes = [['n' => 'id_order'], ['n' => 'delivered_pack_qty'], ['n' => 'pack_price'], ['n' => 'created_at']];
Db::$tables = [
    'information_schema.COLUMNS' => $colonnes,
    'information_schema.TABLES' => [['n' => 'material_supplier']],
    'FROM `material_supplier`' => [['id' => 1, 'name' => 'SLFood'], ['id' => 2, 'name' => 'Bruyerre'], ['id' => 3, 'name' => 'Atelier Vro']],
    'GROUP BY ym' => [
        ['ym' => '2026-11', 'fid' => 1, 'valeur' => '4000.00'],
        ['ym' => '2026-11', 'fid' => 3, 'valeur' => '1000.00'],
        ['ym' => '2026-11', 'fid' => 2, 'valeur' => '700.00'],
        ['ym' => '2026-12', 'fid' => 1, 'valeur' => '5000.00'],
    ],
    'MIN(d.created_at)' => [['premier' => '2026-06-02 07:10:00', 'dernier' => '2026-12-28 06:40:00', 'lignes' => 812]],
];
verifie('SLFood et Atelier Vro sont le producteur, Bruyerre non',
    cfpRetenu('SLFood', cfpFournisseurs()) && cfpRetenu('SL Food', cfpFournisseurs())
    && cfpRetenu('Atelier Vro', cfpFournisseurs()) && !cfpRetenu('Bruyerre', cfpFournisseurs()));
$a = cfpAchats(3, '2026-01-01', '2027-01-01');
verifie('les livraisons réceptionnées, mois par mois', $a['parMois'] === ['2026-11' => 5000.0, '2026-12' => 5000.0], json_encode($a['parMois']));
verifie('les autres fournisseurs sont dits, avec leur montant', $a['autres'] === ['Bruyerre' => 700.0], json_encode($a['autres']));
verifie('ce que la copie couvre est toujours dit', $a['dernier'] === '2026-12-28 06:40:00' && $a['lignes'] === 812, json_encode([$a['premier'], $a['dernier']]));
$REGLAGES['cfpFournisseurs'] = ['Bruyerre'];
$a2 = cfpAchats(3, '2026-01-01', '2027-01-01');
verifie('le réglage cfpFournisseurs change qui est le producteur', $a2['total'] == 700.0 && isset($a2['autres']['SLFood']), json_encode($a2));
unset($REGLAGES['cfpFournisseurs']);
Db::$tables['information_schema.COLUMNS'] = [['n' => 'id_order']];
$a3 = cfpAchats(3, '2026-01-01', '2027-01-01');
verifie('une colonne qui manque : indispo, avec le motif, jamais un zéro', !empty($a3['indispo']) && str_contains((string) $a3['motif'], 'delivered_pack_qty'), json_encode($a3));
Db::$tables['information_schema.COLUMNS'] = $colonnes;

// --- le calcul ----------------------------------------------------------------------------------------------------
echo "\nLe coefficient\n";
verifie('ramené à l’année', $pres(cfpAnnuel(10000.0, 2), 60000.0) && cfpAnnuel(10000.0, 0) === null);
verifie('CA net ÷ achats', $pres(cfpCoef(30000.0, 10000.0), 3.0) && cfpCoef(30000.0, 0.0) === null && cfpCoef(null, 10.0) === null);

$GLOBALS['TVA'] = [3 => [10 => 6.0]];
$mois = cfpMoisFenetre(12);
verifie('la fenêtre finit au dernier mois clos', count($mois) === 12 && end($mois) === date('Y-m', strtotime('first day of last month')));
// Deux mois de CA seulement là où il y a des achats : novembre et décembre 2026.
PanelApi::$reponses = [];
foreach (['2026-11', '2026-12'] as $ym) {
    $fin = date('Y-m-t', strtotime($ym . '-01'));
    PanelApi::$reponses['/shops/3/statistics/sales/product-category-groups?date_from=' . $ym . '-01&date_to=' . $fin] =
        [['group_name' => 'Boulangerie', 'category_name' => 'Pain', 'product_id' => 10, 'sales_value' => '15900.00', 'sales_net' => '14946.00']];
}
Db::$tables['GROUP BY ym'] = [['ym' => '2026-11', 'fid' => 1, 'valeur' => '5000.00'], ['ym' => '2026-12', 'fid' => 1, 'valeur' => '5000.00']];
$_GET = ['shop' => '3', 'mois' => '12'];
$r = ep_coef_producteur();
$m = $r['magasins'][0] ?? [];
verifie('un magasin, son nom, sa fenêtre', count($r['magasins']) === 1 && $m['nom'] === 'Corbais' && $r['au'] === end($mois), json_encode($r['au'] ?? null));
verifie('le coefficient porte sur les mois couverts des deux côtés',
    ($m['moisCommuns'] ?? 0) === 2 && $pres($m['caHtCommun'] ?? null, 30000.0) && $pres($m['achatsCommun'] ?? null, 10000.0) && $pres($m['coef'] ?? null, 3.0),
    json_encode([$m['moisCommuns'] ?? null, $m['caHtCommun'] ?? null, $m['achatsCommun'] ?? null, $m['coef'] ?? null]));
verifie('le CA et les achats ramenés à l’année', $pres($m['caHtAn'] ?? null, 180000.0) && $pres($m['achatsAn'] ?? null, 60000.0), json_encode([$m['caHtAn'] ?? null, $m['achatsAn'] ?? null]));
verifie('un mois clos est gravé, pas relu', (bool) array_filter(Db::$exec, static fn ($e) => str_contains($e[1][0] ?? '', 'cfpM3:2026-11')), json_encode(array_column(Db::$exec, 1)));
Db::$tables['GROUP BY ym'] = [];
$r2 = ep_coef_producteur();
$m2 = $r2['magasins'][0] ?? [];
verifie('sans achats : pas de coefficient, et on le dit', array_key_exists('coef', $m2) && $m2['coef'] === null && $m2['moisCommuns'] === 0 && $m2['achats'] == 0.0, json_encode($m2));
PanelApi::$configure = false;
verifie('panel non configuré : indispo', !empty(ep_coef_producteur()['indispo']));

echo "\n" . $ok . ' ok, ' . $ko . " KO\n";
exit($ko > 0 ? 1 : 0);
