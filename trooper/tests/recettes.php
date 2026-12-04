<?php
// ============================================================================
//  Trooper — la recette d'un produit, pour un nombre de pièces (04/12/2026, Sam : « est-ce que l'assistant de production
//  est capable de donner les recettes liées aux produits, et la recette pour un nombre compté de pièces ? » → « oui,
//  construis-le et adapte-le ») : outil recette_produit, src/recettes.php. Trouver le produit par son nom, lire sa recette
//  à l'ERP, multiplier les quantités sur le serveur, rendre les étapes et les allergènes.
//  Sans réseau : SQLite, faux ERP (faux_erp.php), faux cockpit (faux_cockpit.php).
//      php trooper/tests/recettes.php
// ============================================================================
declare(strict_types=1);

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$tmp = sys_get_temp_dir() . '/trooper-recettes-' . getmypid();
@mkdir("$tmp/donnees", 0770, true);
file_put_contents("$tmp/config.php", "<?php return ['dsn' => 'sqlite:$tmp/t.sqlite', 'user' => '', 'pass' => '', 'donnees' => '$tmp/donnees', 'boutiques' => '$tmp/aucune'];\n");
[$pe, $pk] = [18961, 18963];
putenv("TROOPER_CONFIG=$tmp/config.php");
putenv("TROOPER_ERP_URL=http://127.0.0.1:$pe/api/v1");
putenv("TROOPER_COCKPIT_URL=http://127.0.0.1:$pk");
putenv("FAUX_ERP_JOURNAL=$tmp/erp.jsonl");
putenv("FAUX_COCKPIT_JOURNAL=$tmp/cockpit.jsonl");
putenv('TROOPER_SANS_SYNCHRO_AUTO=1');
foreach (['ANTHROPIC_API_KEY', 'WSM_ANTHROPIC_API_KEY', 'GITHUB_TOKEN'] as $e) putenv($e);
$log = fn($n) => [1 => ['file', "$tmp/$n.log", 'a'], 2 => ['file', "$tmp/$n.log", 'a']];
$erp = proc_open([PHP_BINARY, '-S', "127.0.0.1:$pe", __DIR__ . '/faux_erp.php'], $log('erp'), $x1, null, null);
$fck = proc_open([PHP_BINARY, '-S', "127.0.0.1:$pk", __DIR__ . '/faux_cockpit.php'], $log('cockpit'), $x2, null, null);
register_shutdown_function(function () use ($erp, $fck, $tmp) { proc_terminate($erp); proc_terminate($fck); exec('rm -rf ' . escapeshellarg($tmp)); });
usleep(700000);
require dirname(__DIR__) . '/src/tout.php';

/** Les appels reçus par le faux ERP depuis le dernier relevé (leurs adresses). */
function appels_erp(): array {
    global $tmp;
    $l = is_file("$tmp/erp.jsonl") ? array_map(fn($x) => (string) (json_decode($x, true)['u'] ?? ''), file("$tmp/erp.jsonl", FILE_IGNORE_NEW_LINES)) : [];
    @unlink("$tmp/erp.jsonl");
    return $l;
}
/** Une personne connectée par l'ERP : son profil, ses magasins, son jeton (tok-<réalm>-<n>, celui du faux ERP). */
function connecter(?array $personne, ?string $realm, string $jeton = ''): void {
    tr_moi_poser($personne);
    if ($realm === null) { unset($GLOBALS['TR_SESSION']); return; }
    $GLOBALS['TR_SESSION'] = ['id' => 1, 'realm' => $realm, 'jeton' => tr_chiffrer($jeton), 'jeton_expire' => time() + 600, 'renouvellement' => ''];
}
$franchise = ['id' => 5, 'nom' => 'Franchisé Halle', 'telephone' => '+32470000003', 'profil' => 'franchise', 'realm' => 'owner',
    'magasins' => [['id' => 4, 'nom' => 'Halle'], ['id' => 7, 'nom' => 'Corbais']], 'plus' => ['recettes'], 'moins' => [], 'budget' => null, 'actif' => 1, 'derniere' => null];
$consultant = ['id' => 6, 'nom' => 'Consultante', 'telephone' => '+32470000002', 'profil' => 'consultant', 'realm' => 'consultant',
    'magasins' => [['id' => 4, 'nom' => 'Halle']], 'plus' => ['recettes'], 'moins' => [], 'budget' => null, 'actif' => 1, 'derniere' => null];

echo "Trouver le produit\n";
$P = [['id' => 1610006, 'name' => 'Croissant', 'category_name' => 'Viennoiserie Ind.', 'id_recipe' => 151], ['id' => 1610001, 'name' => 'Croissant Amandes', 'category_name' => 'Viennoiserie Ind.', 'id_recipe' => 146],
    ['id' => 1620005, 'name' => 'Mini croissant', 'category_name' => 'Mini-Viennoiserie', 'id_recipe' => 157], ['id' => 6700172, 'name' => 'Pain au chocolat nappé & crème', 'category_name' => 'Viennoiserie', 'id_recipe' => 501],
    ['id' => 7770001, 'name' => 'Baguette tradition', 'category_name' => 'Pains', 'id_recipe' => null]];
$noms = fn(array $l) => array_column($l, 'name');
ok('le nom exact l\'emporte : « croissant » est le Croissant, pas le Croissant Amandes ni le Mini', $noms(tr_recette_chercher($P, 'croissant')) === ['Croissant']);
ok('sans accent, au pluriel, avec des petits mots : « la recette des croissants aux amandes »', $noms(tr_recette_chercher($P, 'la recette des croissants aux amandes')) === ['Croissant Amandes']);
ok('un début de mot suffit : « pain choco »', $noms(tr_recette_chercher($P, 'pain choco')) === ['Pain au chocolat nappé & crème']);
ok('plusieurs produits possibles : tous rendus, sans en choisir un', $noms(tr_recette_chercher($P, 'croiss')) === ['Croissant', 'Croissant Amandes', 'Mini croissant'], implode(', ', $noms(tr_recette_chercher($P, 'croiss'))));
ok('par son numéro', $noms(tr_recette_chercher($P, '1610001')) === ['Croissant Amandes']);
ok('aucun produit de ce nom : rien, jamais un produit voisin pris à la place', tr_recette_chercher($P, 'éclair vanille') === []);

echo "Écrire une quantité\n";
$q = fn($n, $u) => tr_recette_quantite($n, $u);
ok('les grammes passent en kilos à partir de 1 000 g', $q(1600.0, 'g') === '1,6 kg' && $q(250.0, 'g') === '250 g' && $q(1000.0, 'g') === '1 kg');
ok('les millilitres passent en litres', $q(1500.0, 'ml') === '1,5 l' && $q(200.0, 'ml') === '200 ml');
ok('les pièces, au singulier et au pluriel, sans arrondi caché', $q(40.0, 'pcs') === '40 pièces' && $q(1.0, 'pcs') === '1 pièce' && $q(2.5, 'pcs') === '2,5 pièces' && $q(0.5, 'pcs') === '0,5 pièce');
ok('trois décimales au plus, sans zéros inutiles ; une unité inconnue reste telle quelle', $q(1234.5678, 'g') === '1,235 kg' && $q(0.004, 'g') === '0,004 g' && $q(3.0, 'botte') === '3 botte');

echo "Multiplier la recette\n";
$cout = ['name' => 'Tarte aux pommes', 'yield_quantity' => '8.00', 'cost_net' => 12.0, 'cost_complete' => true, 'allergens' => ['cereals_gluten'], 'elements' => [
    ['name' => 'Pâte brisée', 'type' => 'ingredient', 'required_quantity' => 500, 'unit_name' => 'g'], ['name' => 'Pommes Jonagold', 'type' => 'ingredient', 'required_quantity' => 1200, 'unit_name' => 'g']]];
$r = tr_recette_calculer($cout, [], 20.0);
ok('la recette donne 8 pièces : pour 20, tout est multiplié par 2,5', $r['rendement'] === 8.0 && $r['facteur'] === 2.5
    && array_map(fn($l) => [$l['nom'], $l['q'], $l['u']], $r['lignes']) === [['Pâte brisée', 1250.0, 'g'], ['Pommes Jonagold', 3000.0, 'g']], json_encode($r['lignes'], JSON_UNESCAPED_UNICODE));
ok('le coût suit : 1,50 € la pièce, 30 € pour 20', $r['cout_piece'] === 1.5 && $r['cout_total'] === 30.0 && $r['cout_complet'] === true);
$r = tr_recette_calculer(['yield_quantity' => '1.00', 'elements' => [
    ['name' => 'Crème pâtissière', 'type' => 'sub-recipe', 'recipe_quantity' => 100, 'unit_name' => 'g', 'elements' => [['name' => 'Crème (Poche)', 'type' => 'ingredient', 'recipe_quantity' => 1000, 'required_quantity' => 100, 'unit_name' => 'g']]],
    ['name' => 'Fondant chocolat', 'type' => 'ingredient', 'required_quantity' => 40, 'unit_name' => 'g']]], [], 40.0);
ok('une sous-recette : sa quantité, puis ses matières en dessous (niveau 1), déjà ramenées à la recette', array_map(fn($l) => [$l['nom'], $l['q'], $l['niveau'], $l['sous']], $r['lignes'])
    === [['Crème pâtissière', 4000.0, 0, true], ['Crème (Poche)', 4000.0, 1, false], ['Fondant chocolat', 1600.0, 0, false]], json_encode($r['lignes'], JSON_UNESCAPED_UNICODE));
$r = tr_recette_calculer(['yield_quantity' => '0.00', 'elements' => [['name' => 'Farine', 'type' => 'ingredient', 'required_quantity' => 2, 'unit_name' => 'kg']]], [], 3.0);
ok('un rendement à zéro compte pour une pièce (comme au cockpit), et c\'est dit', $r['lignes'][0]['q'] === 6.0 && $r['rendement'] === null);
$r = tr_recette_calculer(['elements' => []], ['preparation_steps' => [['step_number' => 2, 'step_description' => "Cuire.\r\n"], ['step_number' => 1, 'step_description' => ' Pétrir ']]], 1.0);
ok('les étapes dans leur ordre, nettoyées', $r['etapes'] === ['Pétrir', 'Cuire.']);

echo "L'outil, pour un franchisé connecté par l'ERP\n";
connecter($franchise, 'owner', 'tok-owner-3'); appels_erp();
ok('Troop a l\'outil recette_produit', in_array('recette_produit', array_column(tr_outils('troop'), 'name'), true));
[$t, $e] = tr_outil_executer('recette_produit', (object) ['produit' => 'pain au chocolat nappé', 'pieces' => 40], []);
ok('la recette pour 40 pièces : les quantités calculées', !$e && str_contains($t, 'pour 40 pièces') && str_contains($t, 'Pain au Chocolat : 40 pièces') && str_contains($t, 'Fondant chocolat : 1,6 kg')
    && str_contains($t, 'Crème pâtissière (sous-recette) : 4 kg'), $t);
ok('le produit, son numéro, son magasin et ses allergènes', str_contains($t, 'Pain au chocolat nappé & crème') && str_contains($t, '6700172') && str_contains($t, 'Halle') && str_contains($t, 'Céréales contenant du gluten, Œufs, Lait'), $t);
ok('pas d\'étapes dans l\'ERP : c\'est dit, rien n\'est inventé', str_contains($t, 'aucune étape'), $t);
ok('le coût matière reste au siège', !str_contains($t, 'Coût') && !str_contains($t, '€'), $t);
$a = appels_erp();
ok('lu à l\'ERP avec SON jeton : les produits de son magasin, la recette chiffrée, la recette', count(array_filter($a, fn($u) => str_contains($u, '/shops/4/products/available'))) >= 1
    && in_array('/api/v1/shops/4/recipes/501/cost', $a, true) && in_array('/api/v1/recipes/501', $a, true), implode(' ', $a));
[$t, $e] = tr_outil_executer('recette_produit', (object) ['produit' => 'tarte aux pommes', 'pieces' => 20, 'magasin' => 'Halle'], []);
ok('une recette de 8 pièces, demandée pour 20', !$e && str_contains($t, 'donne 8 pièces') && str_contains($t, 'Pâte brisée : 1,25 kg') && str_contains($t, 'Pommes Jonagold : 3 kg'), $t);
[$t, $e] = tr_outil_executer('recette_produit', (object) ['produit' => 'plateau brunch'], []);
ok('sans nombre de pièces : pour une pièce, avec ses étapes', !$e && str_contains($t, 'pour 1 pièce') && str_contains($t, '1. Préparation des bases boulangères') && str_contains($t, '2. Laver soigneusement tous les fruits.')
    && str_contains($t, 'Granola - Noisette & Chocolat : 0,05 pièce') && str_contains($t, 'Lait entier : 200 ml'), $t);
[$t, $e] = tr_outil_executer('recette_produit', (object) ['produit' => 'cougnou', 'pieces' => 12], []);
ok('sans magasin nommé : cherché dans ses magasins, trouvé à Corbais (qui ignore la pagination)', !$e && str_contains($t, 'Corbais') && str_contains($t, 'Cougnou cru : 12 pièces'), $t);
appels_erp();
[$t, $e] = tr_outil_executer('recette_produit', (object) ['produit' => 'croiss', 'pieces' => 10], []);
ok('plusieurs produits : la liste avec leurs numéros, aucune recette lue', !$e && str_contains($t, 'Croissant Amandes') && str_contains($t, '1620005') && str_contains($t, 'Lequel')
    && !array_filter(appels_erp(), fn($u) => str_contains($u, '/recipes/')), $t);
[$t, $e] = tr_outil_executer('recette_produit', (object) ['produit' => '1610006', 'pieces' => 10], []);
ok('puis par son numéro', !$e && str_contains($t, 'Croissant : 10 pièces'), $t);
[$t, $e] = tr_outil_executer('recette_produit', (object) ['produit' => 'baguette tradition'], []);
ok('un produit sans recette liée : c\'est dit', $e && str_contains($t, 'pas de recette'), $t);
[$t, $e] = tr_outil_executer('recette_produit', (object) ['produit' => 'éclair vanille'], []);
ok('un produit inconnu : c\'est dit', $e && str_contains($t, 'Aucun produit'), $t);
[$t, $e] = tr_outil_executer('recette_produit', (object) ['produit' => 'croissant', 'magasin' => '9'], []);
ok('un magasin qui n\'est pas un des siens : refusé', $e && str_contains($t, 'pas un de tes magasins'), $t);
foreach ([0, -3, 'beaucoup', 200000] as $n) {
    [$t, $e] = tr_outil_executer('recette_produit', (object) ['produit' => 'croissant', 'pieces' => $n], []);
    ok('un nombre de pièces impossible (' . $n . ') : refusé', $e && str_contains($t, 'nombre de pièces'), $t);
}
[$t, $e] = tr_outil_executer('recette_produit', (object) ['produit' => ''], []);
ok('sans produit : refusé', $e && str_contains($t, 'produit'), $t);

echo "Qui y a droit\n";
ok('une fonction à part, « Recettes des produits », que le PDG ouvre au back office', isset(TR_FONCTIONS['recettes']) && TR_FONCTIONS['recettes'][2] === ['recette_produit']
    && !in_array('recettes', TR_PROFILS_DEFAUT['franchise']['fonctions'], true) && !in_array('recettes', TR_PROFILS_DEFAUT['consultant']['fonctions'], true));
connecter(['plus' => []] + $franchise, 'owner', 'tok-owner-3');
[$t, $e] = tr_outil_executer('recette_produit', (object) ['produit' => 'croissant'], []);
ok('un franchisé sans la fonction : l\'outil ne lui est pas ouvert', $e && str_contains($t, 'pas ouvert'), $t);
connecter($consultant, 'consultant', 'tok-consultant-2');
[$t, $e] = tr_outil_executer('recette_produit', (object) ['produit' => 'croissant'], []);
ok('l\'ERP refuse les recettes à son compte : le refus est dit, sans rien inventer', $e && str_contains($t, '403') && str_contains($t, 'recette'), $t);

echo "Le PDG\n";
connecter(null, 'admin', 'tok-admin-1');
[$t, $e] = tr_outil_executer('recette_produit', (object) ['produit' => 'tarte aux pommes', 'pieces' => 20, 'magasin' => 'halle'], []);
ok('connecté par l\'ERP : les magasins de l\'ERP par leur ville, et le coût matière', !$e && str_contains($t, 'Halle') && str_contains($t, 'Pâte brisée : 1,25 kg') && str_contains($t, '1,50 € la pièce') && str_contains($t, '30,00 € pour 20'), $t);
[$t, $e] = tr_outil_executer('recette_produit', (object) ['produit' => 'plateau brunch'], []);
ok('un coût incomplet ou nul n\'est pas donné comme un coût', !$e && !str_contains($t, '0,00 €') && str_contains($t, 'incomplet'), $t);
connecter(null, null);
[$t, $e] = tr_outil_executer('recette_produit', (object) ['produit' => 'croissant'], []);
ok('sans connexion à l\'ERP et hors du cockpit : pas d\'accès, et c\'est dit', $e && str_contains($t, 'ERP'), $t);

echo "Par le relais du cockpit (au siège, sans jeton de l'ERP)\n";
[$c, $b] = tr_recette_cockpit('/shops');
ok('les magasins du cockpit', $c === 200 && array_column($b, 'id') === [12, 14] && $b[0]['city'] === 'Halle', json_encode($b));
[$t, $e] = tr_recette_produit(['produit' => 'tarte pommes', 'pieces' => 20], 'tr_recette_cockpit');
ok('la même recette, lue par le cockpit : quantités, étapes, allergènes, coût', !$e && str_contains($t, 'Halle') && str_contains($t, 'Pâte brisée : 1,25 kg') && str_contains($t, '1. Foncer le moule.')
    && str_contains($t, 'Céréales contenant du gluten') && str_contains($t, '30,00 € pour 20'), $t);
$j = array_map(fn($x) => (string) (json_decode($x, true)['uri'] ?? ''), file("$tmp/cockpit.jsonl", FILE_IGNORE_NEW_LINES));
ok('trois lectures au relais, rien d\'autre du cockpit que ses magasins', count(array_filter($j, fn($u) => str_contains($u, '/verification/recettes/source?chemin='))) === 3
    && !array_filter($j, fn($u) => !str_contains($u, '/verification/recettes/source') && !str_ends_with($u, '/stores')), implode(' ', $j));
[$c, $b] = tr_recette_cockpit('/recipes/flatten');
ok('le relais ne lit que les trois chemins des recettes', $c === 400, "HTTP $c");

echo "La fiche du responsable production\n";
$f = tr_fiche_texte('responsable-production', true);
ok('son savoir-faire cite l\'outil', str_contains(TR_FICHE_COMPETENCES['responsable-production'], 'recette_produit'));
ok('sa fiche tient dans une question (6 000 caractères)', mb_strlen($f) <= 6000 && str_contains($f, 'recette_produit'), (string) mb_strlen($f));

echo "\n$ok réussie(s), $ko en échec\n";
exit($ko > 0 ? 1 : 0);
