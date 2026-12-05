#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start();

/**
 * Tests des prix des matières libres et des appels d'offres (panel/src/appels_offres.php, 04/12/2026) — sans base, sans
 * réseau, sans boîte mail.
 *
 *   php panel/bin/tests_appels_offres.php
 *
 * Le catalogue public lu (articles, prix hors TVA, tri, garde d'un jour, site muet), les prix d'une matière (libre ou de
 * la centrale, les tarifs des seuls fournisseurs libres, le moins cher à l'unité d'abord), puis l'appel d'offres : seules
 * les matières libres y entrent, la quantité vient des ventes prévues, rien ne part à la préparation, un e-mail par
 * fournisseur à l'envoi, jamais deux fois, un échec se rejoue seul, le magasin d'un autre ne se lit pas ; les deux outils
 * de l'assistant (qui ne peut que préparer).
 */

// --- doublures -----------------------------------------------------------------------
final class Db
{
    public static array $t = [];
    public static int $n = 0;
    public static function rows(string $sql, array $a = []): array
    {
        $r = array_values(array_filter(self::$t, static fn ($x) => (int) $x['shop_id'] === (int) $a[0]));
        usort($r, static fn ($x, $y) => $y['id'] <=> $x['id']);
        return $r;
    }
    public static function row(string $sql, array $a = []): ?array
    {
        if (str_contains($sql, 'WHERE id = ? AND shop_id = ?')) { $x = self::$t[(int) $a[0]] ?? null; return $x !== null && (int) $x['shop_id'] === (int) $a[1] ? $x : null; }
        return self::rows($sql, $a)[0] ?? null;
    }
    public static function exec(string $sql, array $a = []): int
    {
        if (str_starts_with($sql, 'CREATE TABLE')) { return 0; }
        if (str_starts_with($sql, 'INSERT INTO panel_appel_offre')) {
            $id = ++self::$n;
            self::$t[$id] = ['id' => $id, 'shop_id' => $a[0], 'statut' => $a[1], 'objet' => $a[2], 'message' => $a[3], 'repondre_avant' => $a[4], 'lignes' => $a[5], 'destinataires' => $a[6], 'cree_par' => $a[7], 'cree_le' => $a[8], 'envoye_le' => null, 'clos_le' => null];
            return 1;
        }
        $n = count($a); $id = (int) $a[$n - 2]; $shop = (int) $a[$n - 1];
        if (!isset(self::$t[$id]) || (int) self::$t[$id]['shop_id'] !== $shop) { return 0; }
        if (str_starts_with($sql, 'DELETE')) { if (self::$t[$id]['statut'] === 'brouillon') { unset(self::$t[$id]); return 1; } return 0; }
        if (str_contains($sql, 'SET objet = ?')) { [self::$t[$id]['objet'], self::$t[$id]['message'], self::$t[$id]['repondre_avant'], self::$t[$id]['lignes'], self::$t[$id]['destinataires']] = $a; }
        elseif (str_contains($sql, 'SET destinataires = ?')) { self::$t[$id]['destinataires'] = $a[0]; }
        elseif (str_contains($sql, "statut = 'envoye'")) { self::$t[$id]['statut'] = 'envoye'; self::$t[$id]['envoye_le'] ??= $a[0]; }
        elseif (str_contains($sql, "statut = 'clos'")) { self::$t[$id]['statut'] = 'clos'; self::$t[$id]['clos_le'] = '2026-12-04 12:00:00'; }
        return 1;
    }
}
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static function config(): array { return ['base' => 'https://tfb.test/api/v1']; }
    public static function configured(): bool { return true; }
    public static function sondeGet(string $p, int $t = 12): array { return ['code' => 403, 'corps' => ['description' => 'SHOP_TOKEN_REQUIRED'], 'erreur' => null]; }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { return ['code' => 403, 'data' => ['description' => 'SHOP_TOKEN_REQUIRED'], 'erreur' => null]; }
    public static function getParallele(array $c, int $n = 4, int $t = 25): array { $o = []; foreach ($c as $k => $p) { $r = tfbmAppel('GET', $p); $o[$k] = $r !== null && $r['code'] === 200 ? $r['corps'] : null; } return $o; }
}
$GLOBALS['jeton'] = 'j'; $GLOBALS['rep'] = []; $GLOBALS['lus'] = []; $GLOBALS['reglages'] = []; $GLOBALS['tickets'] = []; $GLOBALS['boite'] = null;
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
function tfbmCharge(string $j): ?array { return ['sub' => 57, 'id_shop' => 3, 'panel_session_id' => 'x', 'exp' => 2000000000, 'owner_name' => 'Test', 'owner_role' => 'OWNER', 'owner_lang_code' => 'fr', 'permissions' => []]; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    $GLOBALS['lus'][] = $m . ' ' . $p;
    $r = $GLOBALS['rep'][$m . ' ' . $p] ?? [404, ['description' => 'NOT_FOUND_TEST']];
    return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null, 'compte' => 'magasin'];
}
function setting(string $k, mixed $d = null): mixed { return $GLOBALS['reglages'][$k] ?? $d; }
function svProduitsJour(int $sid, string $j, int &$cout, int $budget, bool $detail = false, int $attendu = 0): ?array { return $GLOBALS['tickets'][$j] ?? []; }
function svGrave(string $cle, array $v): void { $GLOBALS['reglages'][$cle] = $v; }
function body(): array { return $GLOBALS['corps'] ?? []; }
function journalAdd(string $a, string $k, ?string $p, string $m): void { $GLOBALS['journal'][] = $m; }
/** La boîte mail du magasin : reliée ou non. */
function bmCompte(string $shop): ?array { return $GLOBALS['boite']; }

require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/appels_offres.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$j = static fn ($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$M = '2026-12-04 10:30:00';

echo "Le catalogue public\n";
// Une page de test, à la forme de la boutique (microdonnées schema.org) ; les montants sont inventés.
$article = static fn (string $nom, string $prix, string $lien) => '<form class="card oe_product_cart" itemscope itemtype="http://schema.org/Product"><a itemprop="url" href="' . $lien . '"><span>x</span></a>'
    . '<a itemprop="name" href="' . $lien . '" content="' . $nom . '">' . $nom . '</a><span itemprop="price" style="display:none;">' . $prix . '</span><span itemprop="priceCurrency">EUR</span></form>';
$page = '<html><body><div>entête</div>' . $article('Moule &quot;petit beurre&quot; 12 pcs', '31.0', '/shop/57659185-moule-1') . $article('Beurre doux 82 % 10 kg', '99.5', '/shop/06100227-beurre-2?x=1')
    . $article('Beurre de cacao 1 kg', '18,25', '/shop/05100871-cacao-3') . $article('Article sans prix', '0.0', '/shop/05100000-rien') . '</body></html>';
$A = apoBruyerreLire($page);
verifie('les articles, leur prix hors TVA et leur lien ; un article sans prix et le matériel (référence 57…) sont écartés', count($A) === 2
    && $A[0] === ['article' => 'Beurre doux 82 % 10 kg', 'prixHt' => 99.5, 'lien' => 'https://www.bruyerre.be/shop/06100227-beurre-2'] && $A[1]['prixHt'] === 18.25, $j($A));
verifie('une page sans article : rien', apoBruyerreLire('<html><body>rien</body></html>') === []);
$lues = [];
$lire = static function (string $url) use (&$lues, $page): ?string { $lues[] = $url; return $page; };
$R = apoBruyerre('beurre', $lire);
verifie('les articles qui portent le mot, dans l’ordre du site (un prix d’article ne se trie pas), lus en français', array_column($R, 'prixHt') === [99.5, 18.25] && $lues === ['https://www.bruyerre.be/fr_BE/shop?search=beurre'], $j([$R, $lues]));
verifie('deux mots : il les faut tous', array_column(apoBruyerre('Beurre doux', $lire), 'article') === ['Beurre doux 82 % 10 kg']);
apoBruyerre('beurre', $lire);
verifie('gardé un jour : la même recherche ne relit pas le site', count($lues) === 2, $j($lues));
verifie('le site muet : null, rien d’inventé', apoBruyerre('farine', static fn () => null) === null);
verifie('sans mot : rien n’est lu', apoBruyerre('  ', static function () { throw new RuntimeException('lu'); }) === []);

echo "Les prix d'une matière\n";
verifie('un prix au gramme dit au kilo, au millilitre dit au litre, à la pièce tel quel', apoPrixDit(0.00234, 'g') === [2.34, 'kg'] && apoPrixDit(0.0052, 'kg') === [5.2, 'kg'] && apoPrixDit(0.0011, 'l') === [1.1, 'litre']
    && apoPrixDit(0.35, 'pcs') === [0.35, 'pièce'] && apoPrixDit(null, 'g') === [null, 'kg'], $j([apoPrixDit(0.00234, 'g'), apoPrixDit(0.0011, 'l')]));
$GLOBALS['rep'] = [
    'GET /shops/3/materials' => [200, [
        ['id' => 280, 'name' => 'Salade iceberg', 'unit_name' => 'g', 'source_type' => 'OPEN', 'base_unit_price_net' => 0.00234, 'suggested_base_unit_price_net' => 0.0021],
        ['id' => 281, 'name' => 'Tomates', 'unit_name' => 'kg', 'source_type' => 'OPEN', 'base_unit_price_net' => 0.0031],
        ['id' => 63, 'name' => 'Baguette crue', 'unit_name' => 'pcs', 'source_type' => 'NETWORK', 'base_unit_price_net' => 0.42],
        ['id' => 290, 'name' => 'Salade de fruits', 'unit_name' => 'kg', 'source_type' => 'NETWORK', 'base_unit_price_net' => 0.006],
    ]],
    'GET /shops/3/material-suppliers' => [200, [
        ['id' => 1, 'name' => 'Primeur Dupont', 'type' => 'OPEN', 'email' => 'Commandes@Dupont.test'],
        ['id' => 2, 'name' => 'Maraîcher Martin', 'type' => 'OPEN', 'email' => ''],
        ['id' => 3, 'name' => 'Centrale', 'type' => 'NETWORK', 'email' => 'centrale@reseau.test'],
        ['id' => 4, 'name' => 'Ferme sans adresse', 'type' => 'OPEN', 'email' => ''],
    ]],
    'GET /material-suppliers/1/connected-materials' => [200, [['id' => 280]]],
    'GET /shops/3/material-suppliers/2/contacts' => [200, [['id' => 7, 'name' => 'Léa Martin', 'email' => 'lea@martin.test', 'phone' => '0470000000']]],
    'GET /material-suppliers/1/price-lists/global/schedule?include_history=1' => [200, [
        ['product_id' => 'p1', 'name' => 'Salade iceberg caisse', 'sku' => 'S1', 'package_size' => 5, 'package_unit' => 'kg', 'price_net' => 12.5, 'valid_from' => '2026-10-01'],
        ['product_id' => 'p2', 'name' => 'Carottes', 'sku' => 'C1', 'package_size' => 10, 'package_unit' => 'kg', 'price_net' => 9.0, 'valid_from' => '2026-10-01'],
    ]],
    'GET /material-suppliers/2/price-lists/global/schedule?include_history=1' => [200, [
        ['product_id' => 'q1', 'name' => 'Laitue 8 pièces', 'sku' => 'L8', 'package_size' => 4, 'package_unit' => 'kg', 'price_net' => 8.8, 'valid_from' => '2026-11-01', 'franchisee_material_name' => 'Salade iceberg'],
        ['product_id' => 'q1', 'name' => 'Laitue 8 pièces', 'sku' => 'L8', 'package_size' => 4, 'package_unit' => 'kg', 'price_net' => 9.9, 'valid_from' => '2027-01-01', 'franchisee_material_name' => 'Salade iceberg'],
    ]],
    'GET /material-suppliers/3/price-lists/global/schedule?include_history=1' => [200, [['product_id' => 'z', 'name' => 'Salade de la centrale', 'package_size' => 1, 'package_unit' => 'kg', 'price_net' => 1.0, 'valid_from' => '2026-01-01']]],
];
$GLOBALS['lus'] = [];
$P = apoPrix(3, 'salade', $lire);
verifie('les matières du magasin qui portent le mot : libre ou de la centrale, leur prix au kilo, le prix conseillé, le fournisseur', $P['ok'] === true && count($P['matieres']) === 2
    && $P['matieres'][0] === ['id' => 280, 'nom' => 'Salade iceberg', 'libre' => true, 'prix' => 2.34, 'prixConseille' => 2.1, 'par' => 'kg', 'fournisseur' => 'Primeur Dupont'] && $P['matieres'][1]['libre'] === false, $j($P['matieres']));
verifie('les tarifs des fournisseurs libres, par l’article ou par la matière reliée, le moins cher à l’unité d’abord (le prix en vigueur, pas celui à venir)', array_column($P['tarifs'], 'fournisseur') === ['Maraîcher Martin', 'Primeur Dupont']
    && $P['tarifs'][0]['prixUnite'] === 2.2 && $P['tarifs'][1]['prixUnite'] === 2.5 && $P['tarifs'][1]['prixColis'] === 12.5, $j($P['tarifs']));
verifie('le tarif de la centrale n’est pas lu : pas de mise en concurrence', !in_array('GET /material-suppliers/3/price-lists/global/schedule?include_history=1', $GLOBALS['lus'], true));
verifie('rien n’est écrit dans TF Buddy', !array_filter($GLOBALS['lus'], static fn ($l) => !str_starts_with($l, 'GET ')));
unset($GLOBALS['rep']['GET /shops/3/materials']);
verifie('TF Buddy muet : dit, rien d’inventé', (apoPrix(3, 'salade', $lire)['ok'] ?? null) === false);
$sauve = $GLOBALS['rep'];
$sauve['GET /shops/3/materials'] = [200, [
    ['id' => 280, 'name' => 'Salade iceberg', 'unit_name' => 'g', 'source_type' => 'OPEN', 'base_unit_price_net' => 0.00234, 'suggested_base_unit_price_net' => 0.0021],
    ['id' => 281, 'name' => 'Tomates', 'unit_name' => 'kg', 'source_type' => 'OPEN', 'base_unit_price_net' => 0.0031],
    ['id' => 63, 'name' => 'Baguette crue', 'unit_name' => 'pcs', 'source_type' => 'NETWORK', 'base_unit_price_net' => 0.42],
    ['id' => 290, 'name' => 'Salade de fruits', 'unit_name' => 'kg', 'source_type' => 'NETWORK', 'base_unit_price_net' => 0.006],
]];
$GLOBALS['rep'] = $sauve;

echo "Préparer un appel d'offres\n";
// Les ventes passées : 10 sandwichs chaque samedi (30 g de salade chacun) ; les tomates n'ont pas de recette.
$GLOBALS['rep']['GET /shops/3/products/available'] = [200, [['id' => 500, 'name' => 'Sandwich club', 'id_recipe' => 300]]];
$GLOBALS['rep']['GET /shops/3/recipes/300/cost'] = [200, ['yield_quantity' => 1, 'elements' => [['type' => 'ingredient', 'material_id' => 280, 'required_quantity' => 30, 'quantity_cost' => 30, 'unit_name' => 'g']]]];
foreach (['2026-11-28', '2026-11-21', '2026-11-14', '2026-11-07'] as $jr) { $GLOBALS['tickets'][$jr] = [12 => ['500' => ['Sandwich club', 10, 50.0, 0]]]; }
$sauve = $GLOBALS['rep'];
$GLOBALS['boite'] = ['adresse' => 'magasin@atelier.test', 'nom' => 'L’Atelier By Test', 'motDePasse' => 'SECRET-BOITE', 'utilisateur' => 'u', 'imap' => [], 'smtp' => []];
$r = apoPreparer(3, ['mots' => ['salade', 'tomate', 'baguette', 'chocolat']], $M);
$a = $r['appel'] ?? [];
verifie('un brouillon est créé, pour le magasin', ($r['ok'] ?? false) === true && $a['statut'] === 'brouillon' && $a['id'] === 1 && Db::$t[1]['shop_id'] === 3, $j($r));
verifie('les matières libres y entrent ; celles de la centrale sont écartées, les mots sans matière dits', array_column($a['lignes'], 'nom') === ['Salade iceberg', 'Tomates'] && $r['ecartees'] === ['Salade de fruits', 'Baguette crue'] && $r['introuvables'] === ['chocolat'], $j([$a['lignes'], $r['ecartees'], $r['introuvables']]));
verifie('la quantité par semaine vient des ventes prévues × recette, dans l’unité du stock ; sans recette : pas de quantité', (float) $a['lignes'][0]['quantite'] === 300.0 && $a['lignes'][0]['unite'] === 'g' && $a['lignes'][1]['quantite'] === null, $j($a['lignes']));
verifie('les destinataires : les fournisseurs libres qui ont une adresse (la leur, sinon celle d’un contact), jamais la centrale', array_column($a['destinataires'], 'email') === ['commandes@dupont.test', 'lea@martin.test']
    && array_column($a['destinataires'], 'nom') === ['Primeur Dupont', 'Maraîcher Martin'], $j($a['destinataires']));
verifie('le message dit les matières, les quantités, la date de réponse, et signe du magasin', str_contains($a['message'], '- Salade iceberg : environ 300 g par semaine') && str_contains($a['message'], '- Tomates') && str_contains($a['message'], 'avant le 11/12/2026')
    && str_contains($a['message'], 'L’Atelier By Test') && $a['repondreAvant'] === '2026-12-11' && str_starts_with($a['objet'], 'Demande de prix : Salade iceberg, Tomates'), $a['message']);
verifie('rien n’est parti, et le mot de passe de la boîte n’est nulle part', $a['envoyes'] === 0 && $a['envoyeLe'] === null && !str_contains($j([$r, Db::$t]), 'SECRET'));
$r2 = apoPreparer(3, ['mots' => ['baguette']], $M);
verifie('rien que des matières de la centrale : refusé, et pourquoi', ($r2['ok'] ?? null) === false && str_contains($r2['motif'], 'centrale') && count(Db::$t) === 1, $j($r2));
verifie('aucune matière : refusé', (apoPreparer(3, ['mots' => ['chocolat']], $M)['ok'] ?? null) === false);
unset($GLOBALS['rep']['GET /shops/3/materials']);
verifie('TF Buddy muet : refusé, rien de créé', (apoPreparer(3, ['mots' => ['salade']], $M)['ok'] ?? null) === false && count(Db::$t) === 1);
$GLOBALS['rep'] = $sauve;

echo "Relire et corriger le brouillon\n";
$e = apoEnregistrer(3, 1, ['lignes' => [['id' => 280, 'quantite' => 2500], ['id' => 63, 'quantite' => 5]], 'destinataires' => [['email' => 'commandes@dupont.test', 'nom' => 'Primeur Dupont'], ['email' => 'NOUVEAU@ferme.test', 'nom' => 'Ferme du coin'],
    ['email' => 'pas une adresse'], ['email' => 'nouveau@ferme.test']], 'repondreAvant' => '2026-12-15']);
$a = $e['appel'];
verifie('les quantités corrigées ; une matière hors du brouillon (ou de la centrale) n’y entre pas', count($a['lignes']) === 1 && $a['lignes'][0]['id'] === 280 && (float) $a['lignes'][0]['quantite'] === 2500.0, $j($a['lignes']));
verifie('les destinataires : adresses valables, une fois chacune, en minuscules', array_column($a['destinataires'], 'email') === ['commandes@dupont.test', 'nouveau@ferme.test'], $j($a['destinataires']));
verifie('le message suit les lignes et la date tant qu’il n’est pas récrit', str_contains($a['message'], 'environ 2,5 kg par semaine') && !str_contains($a['message'], 'Tomates') && str_contains($a['message'], 'avant le 15/12/2026'), $a['message']);
$e = apoEnregistrer(3, 1, ['message' => "Bonjour,\nvotre meilleur prix pour la salade ?", 'lignes' => [['id' => 280, 'quantite' => 3000]]]);
verifie('un message récrit par le franchisé est gardé tel quel', $e['appel']['message'] === "Bonjour,\nvotre meilleur prix pour la salade ?" && (float) $e['appel']['lignes'][0]['quantite'] === 3000.0);
verifie('le brouillon d’un autre magasin ne se lit ni ne se change', apoUn(4, 1) === null && (apoEnregistrer(4, 1, ['objet' => 'x'])['ok'] ?? null) === false && Db::$t[1]['objet'] !== 'x' && apoListe(4) === []);

echo "Envoyer\n";
$GLOBALS['boite'] = null;
$x = apoEnvoyer(3, 1);
verifie('sans boîte mail reliée : refusé, rien ne part', ($x['ok'] ?? null) === false && str_contains($x['motif'], 'boîte mail') && Db::$t[1]['statut'] === 'brouillon', $j($x));
$partis = []; $panne = 'nouveau@ferme.test';
$envoi = static function (array $d, string $objet, string $texte) use (&$partis, &$panne): void {
    if ($d['email'] === $panne) { throw new RuntimeException('boîte pleine chez le destinataire'); }
    $partis[] = [$d['email'], $objet, $texte];
};
$x = apoEnvoyer(3, 1, $envoi, $M);
verifie('un e-mail par fournisseur, avec l’objet et le message du brouillon', count($partis) === 1 && $partis[0][0] === 'commandes@dupont.test' && str_starts_with($partis[0][1], 'Demande de prix') && str_contains($partis[0][2], 'meilleur prix'), $j($partis));
verifie('un échec est dit sur sa ligne, l’appel passe « envoyé »', $x['ok'] === true && $x['partis'] === 1 && $x['echecs'] === 1 && $x['appel']['statut'] === 'envoye' && $x['appel']['envoyeLe'] === '2026-12-04 10:30'
    && $x['appel']['destinataires'][1]['erreur'] === 'boîte pleine chez le destinataire' && $x['appel']['destinataires'][0]['envoyeLe'] === $M, $j($x['appel']));
$panne = '';
$x = apoEnvoyer(3, 1, $envoi, '2026-12-04 11:00:00');
verifie('renvoyé : seul celui qui avait échoué repart, jamais deux fois au même', array_column($partis, 0) === ['commandes@dupont.test', 'nouveau@ferme.test'] && $x['partis'] === 1 && $x['appel']['envoyeLe'] === '2026-12-04 10:30', $j([$partis, $x['appel']['envoyeLe']]));
$x = apoEnvoyer(3, 1, $envoi, '2026-12-04 11:05:00');
verifie('une troisième fois : plus rien à envoyer', count($partis) === 2 && $x['partis'] === 0 && $x['ok'] === true);
verifie('un appel parti ne se récrit plus', (apoEnregistrer(3, 1, ['objet' => 'autre'])['ok'] ?? null) === false);
verifie('l’envoi d’un autre magasin est refusé', (apoEnvoyer(4, 1, $envoi, $M)['ok'] ?? null) === false && count($partis) === 2);

echo "La route\n";
$GLOBALS['boite'] = ['adresse' => 'magasin@atelier.test', 'nom' => 'L’Atelier By Test', 'motDePasse' => 'SECRET-BOITE'];
$L = ep_achats_appels_offres(3);
verifie('la liste du magasin, la boîte reliée ou non, sans son mot de passe', $L['ok'] === true && count($L['appels']) === 1 && $L['boite'] === true && !str_contains($j($L), 'SECRET'));
$GLOBALS['corps'] = ['shop' => 3, 'action' => 'supprimer', 'id' => 1];
verifie('un appel parti ne se supprime pas : il se clôt', (wr_achats_appel_offres()['ok'] ?? null) === false && isset(Db::$t[1]));
$GLOBALS['corps'] = ['shop' => 3, 'action' => 'clore', 'id' => 1];
verifie('clore', wr_achats_appel_offres()['appel']['statut'] === 'clos');
verifie('clos : plus d’envoi', (apoEnvoyer(3, 1, $envoi, $M)['ok'] ?? null) === false && count($partis) === 2);
$GLOBALS['corps'] = ['shop' => 3, 'action' => 'preparer', 'mots' => 'tomates ; salade'];
$n = wr_achats_appel_offres();
verifie('préparer depuis l’écran : les mots séparés par une virgule ou un point-virgule', ($n['ok'] ?? false) === true && array_column($n['appel']['lignes'], 'nom') === ['Tomates', 'Salade iceberg'] || array_column($n['appel']['lignes'] ?? [], 'nom') === ['Salade iceberg', 'Tomates'], $j($n));
$GLOBALS['corps'] = ['shop' => 3, 'action' => 'supprimer', 'id' => $n['appel']['id']];
verifie('un brouillon se supprime', (wr_achats_appel_offres()['supprime'] ?? 0) === $n['appel']['id'] && !isset(Db::$t[$n['appel']['id']]));
$GLOBALS['corps'] = ['shop' => 0, 'action' => 'preparer'];
verifie('sans magasin : refusé', isset(wr_achats_appel_offres()['error']));
$GLOBALS['corps'] = ['shop' => 3, 'action' => 'autre'];
verifie('une action inconnue : refusée', isset(wr_achats_appel_offres()['error']));

echo "Les outils de l'assistant\n";
verifie('deux outils : les prix, les appels d’offres (préparer ou lister, jamais envoyer)', array_column(apoOutils(), 'name') === ['prix_matiere', 'appel_offres'] && apoOutils()[1]['input_schema']['properties']['action']['enum'] === ['lister', 'preparer']);
$GLOBALS['reglages']['apoBru:' . substr(md5('salade'), 0, 20)] = ['t' => time(), 'a' => [['article' => 'Salade test 1 kg', 'prixHt' => 3.0, 'lien' => '']]];
$O = apoOutil('prix_matiere', ['recherche' => 'salade'], 3);
verifie('prix_matiere : le statut de la matière, son prix, les tarifs, le repère public et ce qu’il faut en dire', str_starts_with($O['matieresDuMagasin'][0]['statut'], 'libre') && str_starts_with($O['matieresDuMagasin'][1]['statut'], 'centrale')
    && $O['matieresDuMagasin'][0]['prixActuelHt'] === 2.34 && count($O['tarifsDesFournisseursLibresDuMagasin']) === 2 && $O['reperePublicBruyerre'] === [['article' => 'Salade test 1 kg', 'prixHt' => 3.0]]
    && str_contains($O['aDire'], 'pas un prix négocié') && str_contains($O['aDire'], 'appel d’offres'), $j($O));
verifie('sans mot : une erreur dite', isset(apoOutil('prix_matiere', ['recherche' => ''], 3)['erreur']));
$avant = count(Db::$t);
$O = apoOutil('appel_offres', ['action' => 'preparer', 'matieres' => ['salade']], 3);
verifie('appel_offres › préparer : un brouillon de plus, rien d’envoyé, et c’est dit', count(Db::$t) === $avant + 1 && $O['brouillon']['etat'] === 'Brouillon' && str_contains($O['aDire'], 'RIEN n’est parti') && $O['boiteMailReliee'] === true, $j($O));
verifie('les adresses des fournisseurs ne sont pas dites au modèle : leur nom', array_column($O['brouillon']['destinataires'], 'fournisseur') === ['Primeur Dupont', 'Maraîcher Martin'] && !str_contains($j($O), '@'), $j($O['brouillon']['destinataires']));
$O = apoOutil('appel_offres', ['action' => 'preparer', 'matieres' => ['baguette']], 3);
verifie('une matière de la centrale : pas de brouillon, et pourquoi', $O['brouillon'] === 'pas créé' && str_contains($O['pourquoi'], 'centrale') && count(Db::$t) === $avant + 1, $j($O));
$O = apoOutil('appel_offres', ['action' => 'lister'], 3);
verifie('appel_offres › lister : l’état de chacun, sans le texte du message', count($O['appelsOffres']) === 2 && $O['appelsOffres'][1]['etat'] === 'Clos' && !str_contains($j($O), 'meilleur prix'), $j($O));
verifie('l’outil ne sait pas envoyer : une autre action liste', isset(apoOutil('appel_offres', ['action' => 'envoyer'], 3)['appelsOffres']) && count($partis) === 2);
verifie('un autre outil : null', apoOutil('autre', [], 3) === null);
verifie('rien n’a été écrit dans TF Buddy de tout le test', !array_filter($GLOBALS['lus'], static fn ($l) => !str_starts_with($l, 'GET ')));

ob_end_flush();
echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
