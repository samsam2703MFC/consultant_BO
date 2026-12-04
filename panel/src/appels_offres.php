<?php
declare(strict_types=1);

require_once __DIR__ . '/stock_theorique.php';

/**
 * Achats › LES PRIX DES MATIÈRES LIBRES ET LES APPELS D'OFFRES (04/12/2026, Sam : « la centrale d'achat dit aux franchisés
 * les prix des matières (non exclusives) dans les environs : va me chercher le meilleur prix pour la salade », « tu peux lui
 * demander tout ce qui concerne les appels d'offres, avec envoi d'e-mail, sur certains produits (références non
 * exclusives) », puis « fais toutes les fonctions »).
 *
 * Une matière est LIBRE quand TF Buddy la dit `OPEN` (achMatiere : `source`) : le franchisé choisit son fournisseur. Une
 * matière de la centrale a son prix négocié par le réseau : ni comparaison, ni appel d'offres.
 *
 * 1. Les prix (apoPrix, outil `prix_matiere`) — pour un mot (« salade ») :
 *    - la matière du magasin : libre ou non, son prix d'achat, le prix conseillé du réseau, son fournisseur ;
 *    - les tarifs de ses fournisseurs libres dans TF Buddy, article par article, du moins cher au plus cher à l'unité ;
 *    - un repère public : le catalogue de Bruyerre, le grossiste belge (prix hors TVA affiché sur bruyerre.be, hors
 *      remise : pas un prix négocié), gardé un jour ;
 *    - pour un fournisseur des environs qui n'est pas dans TF Buddy, il n'y a pas de prix à lire : c'est l'appel d'offres.
 *
 * 2. Les appels d'offres (`panel_appel_offre`) — des matières libres, une quantité par semaine (les ventes prévues ×
 *    recette, stock_theorique.php), des destinataires (les fournisseurs libres du magasin qui ont une adresse, et toute
 *    adresse ajoutée à la main). L'assistant PRÉPARE un brouillon ; il n'envoie jamais. Le franchisé le relit et l'envoie
 *    (Achats › Matières › Appels d'offres) : un e-mail par fournisseur, depuis la boîte du magasin (bmEnvoyer), pour que
 *    les réponses y reviennent. Un fournisseur déjà servi n'est pas resservi.
 *
 *   GET  /dashboard/achats/prix?shop=&q=
 *   GET  /dashboard/achats/appels-offres?shop=
 *   POST /dashboard/achats/appel-offres {shop, action: preparer | enregistrer | envoyer | clore | supprimer, …}
 *
 * Tout ce qui vient de TF Buddy est lu par son API ; rien n'y est écrit. Les prix ne sont jamais gardés (le dépôt est public,
 * la base ne garde que le repère Bruyerre, public lui aussi).
 */

const APO_BRUYERRE = 'https://www.bruyerre.be/fr_BE/shop?search=';   // la recherche du catalogue public, en français
const APO_BRUYERRE_MATERIEL = '57';   // les références qui commencent ainsi sont du matériel (ustensiles, moules), pas des matières : vu le 04/12/2026
const APO_TTL_REPERE = 86400;     // le repère du catalogue public vaut un jour
const APO_FOURNISSEURS = 8;       // tarifs lus chez huit fournisseurs libres au plus
const APO_LIGNES = 30;            // matières d'un appel d'offres, au plus
const APO_DESTINATAIRES = 15;     // destinataires d'un appel d'offres, au plus
const APO_STATUTS = ['brouillon' => 'Brouillon', 'envoye' => 'Envoyé', 'clos' => 'Clos'];

/* ── Les prix ───────────────────────────────────────────────────────────────────────────────────────────────────── */

/** Un prix « par unité de base » de TF Buddy (le gramme, le millilitre, la pièce) dit comme on l'achète : [prix, « kg » | « litre » | « pièce »]. */
function apoPrixDit(?float $base, string $unite): array
{
    [$fam] = stkUnite($unite);
    $par = ['masse' => 'kg', 'volume' => 'litre', 'piece' => 'pièce'][$fam];
    return [$base === null ? null : round($base * ($fam === 'piece' ? 1 : 1000), 2), $par];
}

/** Les articles d'une page de recherche de bruyerre.be (microdonnées schema.org : nom, prix hors TVA, lien), sans le matériel — rien d'autre. */
function apoBruyerreLire(string $html): array
{
    $out = [];
    foreach (preg_split('/<form[^>]+class="[^"]*oe_product_cart/i', $html) ?: [] as $i => $bloc) {
        if ($i === 0) { continue; }
        if (!preg_match('/itemprop="name"[^>]*content="([^"]+)"/i', $bloc, $n) || !preg_match('/itemprop="price"[^>]*>\s*([0-9]+(?:[.,][0-9]+)?)\s*</i', $bloc, $p)) { continue; }
        $lien = preg_match('/itemprop="url"[^>]*href="([^"?]+)/i', $bloc, $u) || preg_match('/href="([^"?]+)"[^>]*itemprop="url"/i', $bloc, $u) ? $u[1] : '';
        $prix = (float) str_replace(',', '.', $p[1]);
        if ($prix <= 0 || preg_match('#/shop/' . APO_BRUYERRE_MATERIEL . '\d{4,}-#', $lien)) { continue; }
        $out[] = ['article' => mb_substr(trim(html_entity_decode($n[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')), 0, 160), 'prixHt' => round($prix, 2),
            'lien' => $lien !== '' && $lien[0] === '/' ? 'https://www.bruyerre.be' . $lien : ''];
    }
    return $out;
}

/** Une page publique lue en GET (dix secondes au plus) : son texte, ou null. */
function apoPage(string $url): ?string
{
    if (!function_exists('curl_init')) { return null; }
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; catalogue)', CURLOPT_HTTPHEADER => ['Accept: text/html', 'Accept-Language: fr-BE,fr;q=0.9']]);
    $r = curl_exec($c);
    $code = (int) curl_getinfo($c, CURLINFO_HTTP_CODE);
    curl_close($c);
    return is_string($r) && $code === 200 ? $r : null;
}

/**
 * Le repère du catalogue public de Bruyerre pour des mots : les articles dont le nom porte tous les mots, dans l'ordre du
 * site (un prix d'article ne se trie pas : les conditionnements diffèrent), six au plus. Bruyerre est un grossiste de
 * boulangerie : pour « pommes » il rend aussi le cake aux pommes — l'assistant le dit (`aDire` de l'outil). Gardé un jour ;
 * le site muet : null (on le dit, on n'invente pas). `$lire` : la lecture (doublure).
 */
function apoBruyerre(string $q, ?callable $lire = null): ?array
{
    $mots = stkMots($q);
    if ($mots === []) { return []; }
    $cle = 'apoBru:' . substr(md5(implode(' ', $mots)), 0, 20);
    $c = function_exists('setting') ? setting($cle) : null;
    if (is_array($c) && (int) ($c['t'] ?? 0) > time() - APO_TTL_REPERE && is_array($c['a'] ?? null)) { return $c['a']; }
    $html = ($lire ?? 'apoPage')(APO_BRUYERRE . rawurlencode(implode(' ', $mots)));
    if (!is_string($html)) { return null; }
    $A = array_values(array_filter(apoBruyerreLire($html), static fn ($a) => stkTrouve($mots, $a['article'])));
    $A = array_slice($A, 0, 6);
    if (function_exists('svGrave')) { try { svGrave($cle, ['t' => time(), 'a' => $A]); } catch (Throwable $e) { /* le repère se relira */ } }
    return $A;
}

/**
 * Les prix d'une matière : la matière du magasin, les tarifs de ses fournisseurs libres, le repère public.
 * `ok` faux : TF Buddy ne rend pas les matières.
 */
function apoPrix(int $shop, string $q, ?callable $lire = null): array
{
    $mots = stkMots($q);
    if ($mots === []) { return ['ok' => true, 'recherche' => '', 'matieres' => [], 'tarifs' => [], 'repere' => [], 'repereLu' => true, 'tarifsLus' => true]; }
    [$d, $r] = achLire('/shops/' . $shop . '/materials');
    if ($d === null) { return achIllisible($r, 'les matières du magasin'); }
    [$F, $lien] = achFournisseursEtMatieres($shop);
    $mat = [];
    foreach (achListe($d) as $m) {
        $x = achMatiere($m, null, $lien[(int) ($m['id'] ?? 0)] ?? null);
        if ($x['id'] <= 0 || !stkTrouve($mots, $x['nom'])) { continue; }
        // Le prix brut de TF Buddy (au gramme, au millilitre) : celui d'achMatiere est arrondi pour l'écran, trop court pour un prix au kilo.
        [$prix, $par] = apoPrixDit(is_numeric($m['base_unit_price_net'] ?? null) ? (float) $m['base_unit_price_net'] : null, $x['unite']);
        [$conseil] = apoPrixDit(is_numeric($m['suggested_base_unit_price_net'] ?? null) ? (float) $m['suggested_base_unit_price_net'] : null, $x['unite']);
        $mat[] = ['id' => $x['id'], 'nom' => $x['nom'], 'libre' => $x['source'] === 'libre', 'prix' => $prix, 'prixConseille' => $conseil, 'par' => $par, 'fournisseur' => (string) ($x['fournisseur'] ?? '')];
        if (count($mat) >= 8) { break; }
    }
    // Les tarifs des fournisseurs libres : leurs articles dont le nom, ou la matière reliée, porte les mots.
    $libres = array_slice(array_values(array_filter($F, static fn ($f) => $f['source'] === 'libre')), 0, APO_FOURNISSEURS);
    $ch = [];
    foreach ($libres as $f) { $ch[$f['id']] = '/material-suppliers/' . $f['id'] . '/price-lists/global/schedule?include_history=1'; }
    $P = achParallele($ch, 15);
    $T = []; $lus = 0;
    foreach ($libres as $f) {
        if (($P[$f['id']] ?? null) === null) { continue; }
        $lus++;
        foreach (achTarifs(achListe($P[$f['id']]), date('Y-m-d')) as $p) {
            $a = $p['actuel'] ?? null;
            if (!is_array($a) || !is_numeric($a['prix'] ?? null)) { continue; }
            $vu = stkTrouve($mots, (string) $p['nom']);
            foreach ((array) ($p['matieres'] ?? []) as $n) { $vu = $vu || stkTrouve($mots, (string) $n); }
            if (!$vu) { continue; }
            $T[] = ['fournisseur' => $f['nom'], 'article' => (string) $p['nom'], 'colis' => $p['colis'], 'unite' => (string) $p['unite'],
                'prixColis' => round((float) $a['prix'], 2), 'prixUnite' => is_numeric($a['unitaire'] ?? null) ? round((float) $a['unitaire'], 4) : null, 'depuis' => (string) ($a['le'] ?? '')];
        }
    }
    usort($T, static fn ($a, $b) => [$a['prixUnite'] === null, $a['prixUnite']] <=> [$b['prixUnite'] === null, $b['prixUnite']]);
    $repere = apoBruyerre($q, $lire);
    return ['ok' => true, 'recherche' => achTxt($q, 80), 'matieres' => $mat, 'tarifs' => array_slice($T, 0, 12), 'tarifsLus' => $libres === [] || $lus > 0, 'fournisseursLibres' => count($libres),
        'repere' => $repere ?? [], 'repereLu' => $repere !== null, 'magasin' => tfaAvecMagasin()];
}

/** GET /dashboard/achats/prix?shop=&q= */
function ep_achats_prix(int $shop): array
{
    return apoPrix($shop, achTxt($_GET['q'] ?? '', 80));
}

/* ── Les appels d'offres ────────────────────────────────────────────────────────────────────────────────────────── */

/** La table, créée au premier appel. */
function apoTables(): void
{
    static $fait = false;
    if ($fait) { return; }
    Db::exec('CREATE TABLE IF NOT EXISTS panel_appel_offre (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, shop_id INT UNSIGNED NOT NULL, statut VARCHAR(16) NOT NULL DEFAULT \'brouillon\',
        objet VARCHAR(190) NOT NULL DEFAULT \'\', message TEXT NULL, repondre_avant DATE NULL, lignes MEDIUMTEXT NULL, destinataires MEDIUMTEXT NULL,
        cree_par VARCHAR(120) NOT NULL DEFAULT \'\', cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, envoye_le DATETIME NULL, clos_le DATETIME NULL,
        KEY idx_shop (shop_id, statut)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $fait = true;
}

/** Une quantité dans l'unité du stock dite comme on la commande : « 8,5 kg », « 12 pièces », « 3 litres ». */
function apoQuantite(float $q, string $unite): string
{
    [$fam, $f] = stkUnite($unite);
    return stkDit($fam === 'piece' ? (float) ceil($q * $f) : $q * $f, $fam);
}

/** Une adresse e-mail lisible, en minuscules ; '' sinon. */
function apoAdresse(mixed $v): string
{
    $a = strtolower(trim(is_scalar($v) ? (string) $v : ''));
    return strlen($a) <= 190 && filter_var($a, FILTER_VALIDATE_EMAIL) ? $a : '';
}

/** Les lignes reçues, remises au propre : [{id, nom, quantite | null, unite}] ; les matières inconnues ou non libres tombent. */
function apoLignes(mixed $recues, array $libres): array
{
    $out = [];
    foreach (is_array($recues) ? $recues : [] as $l) {
        $id = (int) (is_array($l) ? ($l['id'] ?? 0) : 0);
        if ($id <= 0 || !isset($libres[$id]) || isset($out[$id])) { continue; }
        $q = is_numeric($l['quantite'] ?? null) && (float) $l['quantite'] > 0 ? round((float) $l['quantite'], 3) : null;
        $out[$id] = ['id' => $id, 'nom' => $libres[$id]['nom'], 'quantite' => $q, 'unite' => $libres[$id]['unite']];
        if (count($out) >= APO_LIGNES) { break; }
    }
    return array_values($out);
}

/** Les destinataires reçus, remis au propre : une adresse valable, une fois ; ce qui est déjà parti reste tel quel. */
function apoDestinataires(mixed $recus, array $avant = []): array
{
    $partis = [];
    foreach ($avant as $d) { if (!empty($d['envoyeLe'])) { $partis[$d['email']] = $d; } }
    $out = $partis;
    foreach (is_array($recus) ? $recus : [] as $d) {
        $e = apoAdresse(is_array($d) ? ($d['email'] ?? '') : $d);
        if ($e === '' || isset($out[$e])) { continue; }
        if (count($out) >= APO_DESTINATAIRES) { break; }
        $out[$e] = ['email' => $e, 'nom' => achTxt(is_array($d) ? ($d['nom'] ?? '') : '', 120), 'idFournisseur' => (int) (is_array($d) ? ($d['idFournisseur'] ?? 0) : 0), 'envoyeLe' => null, 'erreur' => null];
    }
    return array_values($out);
}

/** Le message d'un appel d'offres, tel qu'il part (le franchisé peut le récrire). */
function apoMessage(string $magasin, array $lignes, ?string $avant): string
{
    $L = array_map(static fn ($l) => '- ' . $l['nom'] . ($l['quantite'] !== null ? ' : environ ' . apoQuantite((float) $l['quantite'], (string) $l['unite']) . ' par semaine' : ''), $lignes);
    return "Bonjour,\n\n" . ($magasin !== '' ? $magasin : 'Notre magasin') . ' consulte plusieurs fournisseurs pour ' . (count($lignes) > 1 ? 'les matières suivantes' : 'la matière suivante') . " :\n\n"
        . implode("\n", $L) . "\n\nPouvez-vous nous indiquer, pour " . (count($lignes) > 1 ? 'chacune' : 'elle') . ", votre prix hors TVA, le conditionnement, le minimum de commande et vos jours de livraison ?\n"
        . ($avant !== null ? 'Merci de répondre à ce message avant le ' . date('d/m/Y', strtotime($avant)) . ".\n" : "Merci de répondre à ce message.\n")
        . "\nCordialement,\n" . ($magasin !== '' ? $magasin : 'Le magasin');
}

/** Un appel d'offres tel que l'écran et l'assistant le lisent. */
function apoAppel(array $r): array
{
    $L = json_decode((string) ($r['lignes'] ?? ''), true); $D = json_decode((string) ($r['destinataires'] ?? ''), true);
    $D = is_array($D) ? $D : [];
    return ['id' => (int) $r['id'], 'statut' => isset(APO_STATUTS[$r['statut'] ?? '']) ? (string) $r['statut'] : 'brouillon', 'objet' => (string) ($r['objet'] ?? ''), 'message' => (string) ($r['message'] ?? ''),
        'repondreAvant' => $r['repondre_avant'] ?? null, 'lignes' => is_array($L) ? $L : [], 'destinataires' => $D,
        'envoyes' => count(array_filter($D, static fn ($d) => !empty($d['envoyeLe']))), 'creePar' => (string) ($r['cree_par'] ?? ''),
        'creeLe' => substr((string) ($r['cree_le'] ?? ''), 0, 16), 'envoyeLe' => $r['envoye_le'] !== null ? substr((string) $r['envoye_le'], 0, 16) : null,
        'closLe' => $r['clos_le'] !== null ? substr((string) $r['clos_le'], 0, 16) : null];
}

/** Les appels d'offres d'un magasin, le plus récent d'abord (cinquante au plus). */
function apoListe(int $shop): array
{
    apoTables();
    return array_map('apoAppel', Db::rows('SELECT * FROM panel_appel_offre WHERE shop_id = ? ORDER BY id DESC LIMIT 50', [$shop]));
}

/** Un appel d'offres du magasin, ou null (celui d'un autre magasin ne se lit pas). */
function apoUn(int $shop, int $id): ?array
{
    apoTables();
    $r = $id > 0 ? Db::row('SELECT * FROM panel_appel_offre WHERE id = ? AND shop_id = ?', [$id, $shop]) : null;
    return $r === null ? null : apoAppel($r);
}

/** Les matières libres du magasin [id => {nom, unite}] et ses fournisseurs libres qui ont une adresse ; null si TF Buddy ne rend pas les matières. */
function apoLibres(int $shop): ?array
{
    [$d] = achLire('/shops/' . $shop . '/materials');
    if ($d === null) { return null; }
    $libres = []; $centrale = [];
    foreach (achListe($d) as $m) {
        $x = achMatiere($m, null, null);
        if ($x['id'] <= 0) { continue; }
        if ($x['source'] === 'libre') { $libres[$x['id']] = ['nom' => $x['nom'], 'unite' => $x['unite']]; } else { $centrale[$x['id']] = $x['nom']; }
    }
    $F = ep_achats_fournisseurs($shop);
    $four = [];
    foreach (!empty($F['ok']) ? $F['fournisseurs'] : [] as $f) {
        if ($f['source'] !== 'libre') { continue; }
        $e = apoAdresse($f['email']); $nom = $f['nom'];
        foreach ($f['contacts'] ?? [] as $c) { if ($e === '' && apoAdresse($c['email']) !== '') { $e = apoAdresse($c['email']); } }
        if ($e !== '') { $four[] = ['email' => $e, 'nom' => $nom, 'idFournisseur' => $f['id']]; }
    }
    return ['libres' => $libres, 'centrale' => $centrale, 'fournisseurs' => $four];
}

/** Le nom du magasin tel qu'il signe ses messages. */
function apoMagasin(int $shop): string
{
    $c = function_exists('bmCompte') ? bmCompte((string) $shop) : null;
    if ($c !== null && $c['nom'] !== '') { return (string) $c['nom']; }
    return function_exists('accesNomMagasin') ? trim((string) accesNomMagasin((string) $shop)) : '';
}

/**
 * Prépare un brouillon : les matières libres dont le nom porte un des mots demandés (ou les `ids` donnés), leur quantité
 * par semaine d'après les ventes prévues, les fournisseurs libres du magasin qui ont une adresse. Rien ne part.
 * → ['ok' => true, 'appel' => …, 'ecartees' => [matières de la centrale demandées], 'introuvables' => [mots]] ou ['ok' => false, 'motif'].
 */
function apoPreparer(int $shop, array $demande, ?string $maintenant = null): array
{
    $maintenant ??= (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d H:i:s');
    $X = apoLibres($shop);
    if ($X === null) { return ['ok' => false, 'motif' => 'TF Buddy ne rend pas les matières du magasin pour le moment.']; }
    $ids = []; $ecartees = []; $introuvables = [];
    foreach ((array) ($demande['ids'] ?? []) as $id) { $id = (int) $id; if (isset($X['libres'][$id])) { $ids[$id] = true; } elseif (isset($X['centrale'][$id])) { $ecartees[$id] = $X['centrale'][$id]; } }
    foreach ((array) ($demande['mots'] ?? []) as $mot) {
        $m = stkMots((string) $mot);
        if ($m === []) { continue; }
        $vu = false;
        foreach ($X['libres'] as $id => $l) { if (stkTrouve($m, $l['nom'])) { $ids[$id] = true; $vu = true; } }
        foreach ($X['centrale'] as $id => $nom) { if (stkTrouve($m, $nom)) { $ecartees[$id] = $nom; $vu = true; } }
        if (!$vu) { $introuvables[] = achTxt($mot, 60); }
    }
    if ($ids === []) {
        return ['ok' => false, 'ecartees' => array_values($ecartees), 'introuvables' => $introuvables,
            'motif' => $ecartees !== [] ? 'Ces matières sont celles de la centrale : leur prix est négocié par le réseau, elles ne se mettent pas en concurrence.' : 'Aucune matière libre du magasin ne porte ces mots.'];
    }
    // La quantité par semaine : ce que les ventes habituelles de sept jours consomment (ventes × recette), dans l'unité du stock.
    $B = null;
    try { $B = stkBesoinSemaine($shop, $maintenant); } catch (Throwable $e) { error_log('appel d’offres, besoin : ' . $e->getMessage()); }
    $recues = [];
    foreach (array_keys($ids) as $id) {
        [$fam, $f] = stkUnite($X['libres'][$id]['unite']);
        $x = $B[$id] ?? null;
        $recues[] = ['id' => $id, 'quantite' => $x !== null && $x['fam'] === $fam && $x['q'] > 0 ? round($x['q'] / $f, 3) : null];
    }
    $lignes = apoLignes($recues, $X['libres']);
    $dest = apoDestinataires($X['fournisseurs']);
    $avant = date('Y-m-d', strtotime(substr($maintenant, 0, 10) . ' +7 days'));
    $magasin = apoMagasin($shop);
    $objet = 'Demande de prix : ' . mb_substr(implode(', ', array_column($lignes, 'nom')), 0, 150);
    apoTables();
    $qui = function_exists('accesIdentite') ? (string) ((accesIdentite() ?? [])['nom'] ?? '') : '';
    Db::exec('INSERT INTO panel_appel_offre (shop_id, statut, objet, message, repondre_avant, lignes, destinataires, cree_par, cree_le) VALUES (?,?,?,?,?,?,?,?,?)',
        [$shop, 'brouillon', $objet, apoMessage($magasin, $lignes, $avant), $avant, json_encode($lignes, JSON_UNESCAPED_UNICODE), json_encode($dest, JSON_UNESCAPED_UNICODE), mb_substr($qui, 0, 120), $maintenant]);
    $r = Db::row('SELECT * FROM panel_appel_offre WHERE shop_id = ? ORDER BY id DESC LIMIT 1', [$shop]);
    return ['ok' => true, 'appel' => $r !== null ? apoAppel($r) : null, 'ecartees' => array_values($ecartees), 'introuvables' => $introuvables];
}

/** Enregistre un brouillon relu : ses quantités, ses destinataires, son objet, son message, sa date. Un appel parti ne se récrit plus. */
function apoEnregistrer(int $shop, int $id, array $b): array
{
    $a = apoUn($shop, $id);
    if ($a === null) { http_response_code(404); return ['ok' => false, 'motif' => 'Cet appel d’offres n’est pas celui du magasin.']; }
    if ($a['statut'] !== 'brouillon') { http_response_code(409); return ['ok' => false, 'motif' => 'Cet appel d’offres est déjà parti : il ne se modifie plus.']; }
    $libres = [];
    foreach ($a['lignes'] as $l) { $libres[(int) $l['id']] = ['nom' => (string) $l['nom'], 'unite' => (string) $l['unite']]; }
    $lignes = array_key_exists('lignes', $b) ? apoLignes($b['lignes'], $libres) : $a['lignes'];
    $dest = array_key_exists('destinataires', $b) ? apoDestinataires($b['destinataires']) : $a['destinataires'];
    $avant = array_key_exists('repondreAvant', $b) ? achDate($b['repondreAvant']) : $a['repondreAvant'];
    $objet = array_key_exists('objet', $b) ? achTxt($b['objet'], 190) : $a['objet'];
    // Le message suit les lignes et la date tant que le franchisé ne l'a pas récrit lui-même.
    $magasin = apoMagasin($shop);
    $recu = array_key_exists('message', $b) ? trim((string) $b['message']) : trim($a['message']);
    $recrit = $recu !== '' && $recu !== trim(apoMessage($magasin, $a['lignes'], $a['repondreAvant']));
    $message = $recrit && empty($b['refaire']) ? mb_substr($recu, 0, 6000) : apoMessage($magasin, $lignes, $avant);
    Db::exec('UPDATE panel_appel_offre SET objet = ?, message = ?, repondre_avant = ?, lignes = ?, destinataires = ? WHERE id = ? AND shop_id = ?',
        [$objet !== '' ? $objet : $a['objet'], $message, $avant, json_encode($lignes, JSON_UNESCAPED_UNICODE), json_encode($dest, JSON_UNESCAPED_UNICODE), $id, $shop]);
    return ['ok' => true, 'appel' => apoUn($shop, $id)];
}

/**
 * Envoie un appel d'offres : un message par destinataire, depuis la boîte du magasin (les fournisseurs ne se voient pas
 * entre eux, les réponses reviennent dans Boîte mail). Qui a déjà reçu ne reçoit pas deux fois. `$envoi` : l'envoi (doublure).
 */
function apoEnvoyer(int $shop, int $id, ?callable $envoi = null, ?string $maintenant = null): array
{
    $a = apoUn($shop, $id);
    if ($a === null) { http_response_code(404); return ['ok' => false, 'motif' => 'Cet appel d’offres n’est pas celui du magasin.']; }
    if ($a['statut'] === 'clos') { http_response_code(409); return ['ok' => false, 'motif' => 'Cet appel d’offres est clos.']; }
    if ($a['lignes'] === []) { http_response_code(422); return ['ok' => false, 'motif' => 'Aucune matière dans cet appel d’offres.']; }
    $reste = array_filter($a['destinataires'], static fn ($d) => empty($d['envoyeLe']));
    if ($a['destinataires'] === []) { http_response_code(422); return ['ok' => false, 'motif' => 'Aucun destinataire : ajoutez l’adresse d’au moins un fournisseur.']; }
    if ($reste === []) { return ['ok' => true, 'appel' => $a, 'partis' => 0, 'echecs' => 0, 'dit' => 'Tous les destinataires l’ont déjà reçu.']; }
    $c = function_exists('bmCompte') ? bmCompte((string) $shop) : null;
    if ($envoi === null && $c === null) { http_response_code(409); return ['ok' => false, 'motif' => 'La boîte mail du magasin n’est pas reliée : l’appel d’offres part de cette boîte, pour que les réponses y reviennent. Reliez-la dans Boîte mail.']; }
    $envoi ??= static function (array $d, string $objet, string $texte) use ($shop, $c): void { bmEnvoyer((string) $shop, $c, [['nom' => $d['nom'], 'adresse' => $d['email']]], [], $objet, $texte); };
    $maintenant ??= (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d H:i:s');
    $partis = 0; $echecs = 0; $D = $a['destinataires'];
    foreach ($D as $i => $d) {
        if (!empty($d['envoyeLe'])) { continue; }
        try { $envoi($d, $a['objet'], $a['message']); $D[$i]['envoyeLe'] = $maintenant; $D[$i]['erreur'] = null; $partis++; }
        catch (Throwable $e) { $D[$i]['erreur'] = mb_substr($e->getMessage(), 0, 160); $echecs++; error_log('appel d’offres ' . $id . ' : ' . $e->getMessage()); }
        // Gardé après chaque envoi : une coupure au milieu ne fait pas repartir ce qui est parti.
        Db::exec('UPDATE panel_appel_offre SET destinataires = ? WHERE id = ? AND shop_id = ?', [json_encode($D, JSON_UNESCAPED_UNICODE), $id, $shop]);
        if ($partis === 1 && $D[$i]['envoyeLe'] !== null) { Db::exec('UPDATE panel_appel_offre SET statut = \'envoye\', envoye_le = COALESCE(envoye_le, ?) WHERE id = ? AND shop_id = ?', [$maintenant, $id, $shop]); }
    }
    if (function_exists('journalAdd') && $partis > 0) { journalAdd('Magasin ' . $shop, 'Achats', null, 'Appel d’offres n° ' . $id . ' envoyé à ' . $partis . ' fournisseur(s)'); }
    return ['ok' => $partis > 0, 'appel' => apoUn($shop, $id), 'partis' => $partis, 'echecs' => $echecs,
        'motif' => $partis > 0 ? null : 'Aucun message n’est parti : ' . (string) (array_values(array_filter(array_column($D, 'erreur')))[0] ?? 'envoi refusé') . '.'];
}

/** GET /dashboard/achats/appels-offres?shop= — les appels d'offres du magasin, et si sa boîte peut les envoyer. */
function ep_achats_appels_offres(int $shop): array
{
    try { $L = apoListe($shop); }
    catch (Throwable $e) { error_log('appels d’offres : ' . $e->getMessage()); http_response_code(503); return ['ok' => false, 'motif' => 'Les appels d’offres ne se lisent pas pour le moment.']; }
    return ['ok' => true, 'appels' => $L, 'boite' => function_exists('bmCompte') && bmCompte((string) $shop) !== null, 'statuts' => APO_STATUTS];
}

/** POST /dashboard/achats/appel-offres {shop, action, …} */
function wr_achats_appel_offres(): array
{
    $b = body();
    $shop = achShop($b);
    if ($shop <= 0) { return achMauvaisShop(); }
    $r = apoEcrire($shop, $b);
    // L'écran lit `error` : un refus y dit son motif.
    if (http_response_code() >= 400 && !isset($r['error']) && isset($r['motif'])) { $r['error'] = (string) $r['motif']; }
    return $r;
}

/** Une écriture sur un appel d'offres du magasin : preparer, enregistrer, envoyer, clore, supprimer. */
function apoEcrire(int $shop, array $b): array
{
    $id = (int) ($b['id'] ?? 0);
    try {
        switch ((string) ($b['action'] ?? '')) {
            case 'preparer':
                $mots = is_array($b['mots'] ?? null) ? $b['mots'] : preg_split('/[,;\n]+/', (string) ($b['mots'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
                $r = apoPreparer($shop, ['mots' => array_slice((array) $mots, 0, APO_LIGNES), 'ids' => is_array($b['ids'] ?? null) ? array_slice($b['ids'], 0, APO_LIGNES) : []]);
                if (empty($r['ok'])) { http_response_code(422); }
                return $r;
            case 'enregistrer': return apoEnregistrer($shop, $id, $b);
            case 'envoyer':
                if (array_key_exists('lignes', $b) || array_key_exists('destinataires', $b) || array_key_exists('message', $b)) {   // ce qui est à l'écran part, pas une version d'avant
                    $e = apoEnregistrer($shop, $id, $b);
                    if (empty($e['ok'])) { return $e; }
                }
                return apoEnvoyer($shop, $id);
            case 'clore':
                if (apoUn($shop, $id) === null) { http_response_code(404); return ['ok' => false, 'motif' => 'Cet appel d’offres n’est pas celui du magasin.']; }
                Db::exec('UPDATE panel_appel_offre SET statut = \'clos\', clos_le = NOW() WHERE id = ? AND shop_id = ?', [$id, $shop]);
                return ['ok' => true, 'appel' => apoUn($shop, $id)];
            case 'supprimer':
                $a = apoUn($shop, $id);
                if ($a === null) { http_response_code(404); return ['ok' => false, 'motif' => 'Cet appel d’offres n’est pas celui du magasin.']; }
                if ($a['statut'] !== 'brouillon') { http_response_code(409); return ['ok' => false, 'motif' => 'Un appel d’offres parti ne se supprime pas : il se clôt.']; }
                Db::exec('DELETE FROM panel_appel_offre WHERE id = ? AND shop_id = ? AND statut = \'brouillon\'', [$id, $shop]);
                return ['ok' => true, 'supprime' => $id];
        }
    } catch (Throwable $e) {
        error_log('appel d’offres : ' . $e->getMessage());
        http_response_code(503);
        return ['ok' => false, 'motif' => 'L’appel d’offres n’a pas pu être enregistré pour le moment.'];
    }
    http_response_code(404);
    return ['error' => 'action inconnue'];
}

/* ── L'assistant du magasin ─────────────────────────────────────────────────────────────────────────────────────── */

/** Les deux outils de l'acheteur : les prix d'une matière, les appels d'offres (amOutils les ajoute à la fin). */
function apoOutils(): array
{
    return [[
        'name' => 'prix_matiere',
        'description' => 'Les prix d’achat d’une matière première du magasin : si elle est libre (le franchisé choisit son fournisseur) ou de la centrale (prix négocié par le réseau, pas de mise en concurrence), '
            . 'son prix actuel et son fournisseur, les tarifs des fournisseurs libres du magasin pour cette matière, du moins cher au plus cher, et un repère public (le catalogue du grossiste Bruyerre, hors TVA, hors remise). '
            . 'À appeler pour « va me chercher le meilleur prix pour la salade », « combien je paie le beurre ? », « suis-je bien placé sur … ? ». Les prix d’un fournisseur des environs qui n’est pas dans TF Buddy ne se lisent pas : '
            . 'ils se demandent par un appel d’offres (outil appel_offres).',
        'input_schema' => ['type' => 'object', 'properties' => [
            'recherche' => ['type' => 'string', 'description' => 'Un ou deux mots du nom de la matière (« salade », « beurre », « farine »).'],
        ], 'required' => ['recherche']],
    ], [
        'name' => 'appel_offres',
        'description' => 'Les appels d’offres du magasin auprès de ses fournisseurs, pour ses matières libres (non exclusives). `lister` : les appels d’offres, leur état, à qui ils sont partis et quand. '
            . '`preparer` : crée un BROUILLON pour les matières nommées (quantité par semaine tirée des ventes prévues, fournisseurs libres du magasin qui ont une adresse) ; rien ne part : le franchisé le relit, '
            . 'ajoute au besoin l’adresse d’un fournisseur des environs et l’envoie lui-même par e-mail depuis Achats › Matières › Appels d’offres. Une matière de la centrale est refusée. '
            . 'Ne prépare un brouillon que si le franchisé le demande.',
        'input_schema' => ['type' => 'object', 'properties' => [
            'action' => ['type' => 'string', 'enum' => ['lister', 'preparer']],
            'matieres' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Pour `preparer` : un mot par matière (« salade », « tomate »), ' . APO_LIGNES . ' au plus.'],
        ], 'required' => ['action']],
    ]];
}

/** Un appel d'offres dit au modèle : sans le texte du message, les adresses masquées. */
function apoAppelOutil(array $a): array
{
    $masque = static function (string $e): string { $p = strpos($e, '@'); return $p === false ? '•••' : mb_substr($e, 0, 1) . '•••' . substr($e, $p); };
    return ['numero' => $a['id'], 'etat' => APO_STATUTS[$a['statut']], 'creeLe' => $a['creeLe'], 'envoyeLe' => $a['envoyeLe'], 'reponseAttendueAvant' => $a['repondreAvant'],
        'matieres' => array_map(static fn ($l) => $l['nom'] . ($l['quantite'] !== null ? ' (environ ' . apoQuantite((float) $l['quantite'], (string) $l['unite']) . ' par semaine)' : ''), $a['lignes']),
        'destinataires' => array_map(static fn ($d) => ['fournisseur' => $d['nom'] !== '' ? $d['nom'] : $masque($d['email']), 'envoyeLe' => $d['envoyeLe'] !== null ? substr((string) $d['envoyeLe'], 0, 16) : null, 'erreur' => $d['erreur']], $a['destinataires'])];
}

/** Les outils `prix_matiere` et `appel_offres` : ce que le modèle reçoit ; null pour un autre outil. */
function apoOutil(string $nom, array $in, int $sid): ?array
{
    if ($nom === 'prix_matiere') {
        $q = achTxt($in['recherche'] ?? '', 80);
        if (stkMots($q) === []) { return ['erreur' => 'Donne un mot du nom de la matière.']; }
        $R = apoPrix($sid, $q);
        if (empty($R['ok'])) { return ['erreur' => 'TF Buddy ne rend pas les matières du magasin pour le moment.']; }
        $par = $R['matieres'][0]['par'] ?? 'kg';
        $out = ['recherche' => $q,
            'matieresDuMagasin' => array_map(static fn ($m) => ['matiere' => $m['nom'], 'statut' => $m['libre'] ? 'libre : le franchisé choisit son fournisseur' : 'centrale : prix négocié par le réseau, pas de mise en concurrence',
                'prixActuelHt' => $m['prix'], 'prixConseilleParLeReseauHt' => $m['prixConseille'], 'par' => $m['par'], 'fournisseurActuel' => $m['fournisseur'] !== '' ? $m['fournisseur'] : null], $R['matieres']),
            'tarifsDesFournisseursLibresDuMagasin' => array_map(static fn ($t) => ['fournisseur' => $t['fournisseur'], 'article' => $t['article'], 'conditionnement' => $t['colis'] !== null ? rtrim(rtrim(number_format((float) $t['colis'], 3, ',', ' '), '0'), ',') . ' ' . $t['unite'] : null,
                'prixDuColisHt' => $t['prixColis'], 'prixHtParUnite' => $t['prixUnite'], 'unite' => $t['unite']], $R['tarifs']),
            'reperePublicBruyerre' => $R['repereLu'] ? array_map(static fn ($a) => ['article' => $a['article'], 'prixHt' => $a['prixHt']], $R['repere']) : 'le catalogue public ne répond pas pour le moment'];
        if ($R['matieres'] === []) { $out['matieresDuMagasin'] = 'aucune matière du magasin ne porte « ' . $q . ' »'; }
        if (!$R['tarifsLus']) { $out['tarifsDesFournisseursLibresDuMagasin'] = 'les tarifs des fournisseurs ne se lisent pas pour le moment'; }
        $out['aDire'] = 'Le repère Bruyerre est un prix public de catalogue, par article (regarde le conditionnement dans son nom), hors remise : pas un prix négocié. '
            . 'Bruyerre est un grossiste de boulangerie : sa recherche rend aussi des produits préparés qui portent le mot (« pommes » : cake aux pommes, compote). Ne cite que les articles qui sont VRAIMENT la même matière ; s’il n’y en a pas, dis qu’il n’y a pas de repère public pour elle, sans en inventer. '
            . 'Compare à l’unité (' . $par . '). Pour le prix d’un fournisseur des environs qui n’est pas dans TF Buddy, propose un appel d’offres (matières libres seulement).';
        return $out;
    }
    if ($nom === 'appel_offres') {
        if (($in['action'] ?? '') === 'preparer') {
            $mots = array_slice(array_values(array_filter(array_map(static fn ($m) => achTxt($m, 60), (array) ($in['matieres'] ?? [])))), 0, APO_LIGNES);
            if ($mots === []) { return ['erreur' => 'Nomme au moins une matière.']; }
            $r = apoPreparer($sid, ['mots' => $mots]);
            if (empty($r['ok'])) { return ['brouillon' => 'pas créé', 'pourquoi' => $r['motif'] ?? '', 'matieresDeLaCentrale' => $r['ecartees'] ?? [], 'motsSansMatiere' => $r['introuvables'] ?? []]; }
            return ['brouillon' => apoAppelOutil($r['appel']), 'matieresDeLaCentraleEcartees' => $r['ecartees'], 'motsSansMatiere' => $r['introuvables'],
                'boiteMailReliee' => function_exists('bmCompte') && bmCompte((string) $sid) !== null,
                'aDire' => 'Le brouillon est prêt, RIEN n’est parti. Le franchisé le relit (quantités, message), ajoute s’il veut l’adresse d’un fournisseur des environs, puis l’envoie lui-même : écran appels. '
                    . ($r['appel']['destinataires'] === [] ? 'Aucun fournisseur libre du magasin n’a d’adresse e-mail : il faut en ajouter une avant d’envoyer. ' : '')
                    . 'Les réponses arriveront dans la boîte mail du magasin.'];
        }
        $L = apoListe($sid);
        return ['appelsOffres' => array_map('apoAppelOutil', array_slice($L, 0, 8)), 'autres' => max(0, count($L) - 8),
            'aDire' => $L === [] ? 'Aucun appel d’offres pour ce magasin. Tu peux en préparer un si le franchisé le demande.' : 'Les réponses des fournisseurs arrivent dans la boîte mail du magasin : tu ne les lis pas ici.'];
    }
    return null;
}
