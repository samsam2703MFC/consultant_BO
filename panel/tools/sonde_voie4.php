<?php
declare(strict_types=1);

/*
 * SONDE — la voie 4 sur une vraie boutique (16/12/2026, Sam : « Vérifie en ligne la voie 4 sur Halle »).
 *
 * Elle fait, sur le serveur du cockpit, ce que fait POST /assistant/magasin/annonce (panel/src/assistant_annonce.php), sans
 * question gardée et SANS RIEN PROGRAMMER :
 *   1. le cadre, lu au vrai Marketing (étape cadre) : les campagnes de la boutique et leur message pour le community
 *      manager (dire, eviter) ;
 *   2. si aucune campagne de la boutique n'a encore de message, une campagne de SONDE est ajoutée en mémoire aux faits
 *      (elle n'existe nulle part ailleurs, elle n'est écrite nulle part) ;
 *   3. le vrai Trooper écrit (op annonce) : une demande vague, « fais un post sur la galette », puis la même avec « fait
 *      maison », que la campagne dit de ne pas dire ;
 *   4. la charte du réseau relit (bgControler, sans bgEnregistrer : aucun verdict gardé) ;
 *   5. l'aperçu du visuel, dessiné par le vrai Marketing (étape apercu).
 * Rien n'est programmé : l'étape « programmer » n'est jamais appelée. Coûts : deux ou trois écritures de Trooper au budget
 * IA du mois de la boutique (des centimes), une relecture de la charte par la clé Anthropic du cockpit.
 *
 *   php -- /var/www/consulant_bo <boutique> < panel/tools/sonde_voie4.php
 *
 * Chaque image sort entre « ==IMAGE <nom>== » et « ==FIN== » (data URI), que le workflow range en fichiers.
 * Sortie 0 : la chaîne a tenu ; 1 : un point a manqué ; 2 : rien n'a pu être lu.
 */

$dir = rtrim((string) ($argv[1] ?? '/var/www/consulant_bo'), '/');
$sid = (int) ($argv[2] ?? 4);
if ($sid <= 0) { fwrite(STDERR, "usage : php -- <dossier> <boutique>\n"); exit(2); }

// Le cockpit tel que le charge son API : les mêmes fichiers, sans le routeur.
$index = "$dir/shared/public/api/index.php";
if (!is_file($index)) { echo "ARRÊT : $index introuvable.\n"; exit(2); }
$_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['REQUEST_URI'] = '/sonde';
preg_match_all("#^\s*require(?:_once)?\s+__DIR__\s*\.\s*'([^']+)'\s*;#m", (string) file_get_contents($index), $m);
foreach ($m[1] as $rel) { require_once dirname($index) . $rel; }
foreach (['agpAppel', 'agtTroopAppel', 'agtBoutique', 'agnCadreVue', 'agnTroopVue', 'agnCharteTexte', 'agnVerdict', 'agnCadreCampagnes', 'bgControler'] as $f) {
    if (!function_exists($f)) { echo "ARRÊT : $f absent (le cockpit en ligne n'a pas la voie 4 ?).\n"; exit(2); }
}

$bon = true;
$point = static function (string $nom, bool $ok, string $detail = '') use (&$bon): void {
    if (!$ok) { $bon = false; }
    echo ($ok ? '  ✓ ' : '  ✗ ') . $nom . ($detail !== '' ? " — $detail" : '') . "\n";
};
$court = static fn ($v, int $n = 300): string => mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $v)), 0, $n);

// 1. Le cadre au vrai Marketing.
$message = 'Fais un post sur la galette.';
$t0 = microtime(true);
[$code, $j] = agpAppel('POST', '/integration/franchise/annonces', ['shop' => (string) $sid, 'etape' => 'cadre', 'message' => $message], 40);
$cadre = $code === 200 ? agnCadreVue($j) : null;
printf("== 1. Le cadre de la boutique %d au Marketing (HTTP %d, %.1f s) ==\n", $sid, $code, microtime(true) - $t0);
if ($cadre === null) { echo "ARRÊT : cadre illisible — " . $court(json_encode($j, JSON_UNESCAPED_UNICODE), 400) . "\n"; exit(2); }
echo '  magasin : ' . $cadre['magasin']['nom'] . ' · langues de la Page : ' . implode(', ', $cadre['langues']) . ' · « Avec Trooper » ' . ($cadre['ouvert'] ? 'ouvert' : 'FERMÉ') . "\n";
echo '  promotions : ' . count($cadre['promotions']) . ' · produits : ' . count($cadre['produits']) . ' · campagnes : ' . count($cadre['campagnes']) . "\n";
$brut = is_array($j['campagnes'] ?? null) ? $j['campagnes'] : [];
foreach ($brut as $c) {
    echo '    campagne « ' . $court($c['nom'] ?? '', 80) . ' » (' . $court($c['quand'] ?? '', 80) . ') — dire : ' . (($c['dire'] ?? '') !== '' ? '« ' . $court($c['dire']) . ' »' : 'vide')
        . ' — ne pas dire : ' . (($c['eviter'] ?? '') !== '' ? '« ' . $court($c['eviter']) . ' »' : 'vide') . "\n";
}
$point('le Marketing en ligne rend le message des campagnes (champs dire et eviter)', $brut === [] || array_key_exists('dire', $brut[0]),
    $brut === [] ? 'aucune campagne pour cette boutique : le champ ne peut pas se voir' : '');
// La fiche d'une campagne au module Marketing porte-t-elle les deux champs (migration 065) ?
$liste = function_exists('marketingAppel') ? marketingAppel('GET', '/campaigns') : ['corps' => null, 'erreur' => 'marketingAppel absent'];
$une = is_array($liste['corps'] ?? null) && array_is_list($liste['corps']) && $liste['corps'] !== [] ? $liste['corps'][0] : null;
$fiche = $une !== null ? marketingAppel('GET', '/campaigns/' . (int) ($une['id'] ?? 0)) : ['corps' => null];
$point('la fiche d\'une campagne au module Marketing a cm_say et cm_avoid (migration 065)', is_array($fiche['corps'] ?? null)
    && array_key_exists('cm_say', $fiche['corps']) && array_key_exists('cm_avoid', $fiche['corps']), $une !== null ? 'campagne n° ' . ($une['id'] ?? '?') : (string) ($liste['erreur'] ?? 'aucune campagne'));
$avec = is_array($liste['corps'] ?? null) ? count(array_filter((array) $liste['corps'], static fn ($c) => is_array($c) && trim((string) ($c['cm_say'] ?? '')) !== '')) : 0;
echo "  campagnes du réseau avec un message pour le community manager : $avec\n";
foreach ($cadre['promotions'] as $p) { echo '    promotion ' . $p['id'] . ' « ' . $p['nom'] . ' » — ' . $p['libelle'] . ' — ' . $p['quand'] . "\n"; }
$galettes = array_values(array_filter($cadre['produits'], static fn ($p) => str_contains(mb_strtolower($p['nom']), 'galet') || str_contains(mb_strtolower($p['nom']), 'koning')));
echo '  produits « galette » dans le cadre : ' . (count($galettes) ? implode(', ', array_map(static fn ($p) => $p['nom'] . ' (' . $p['prix'] . ' €)', array_slice($galettes, 0, 5))) : 'aucun') . "\n";

// 2. La campagne de la boutique qui a un message, sinon une campagne de sonde, en mémoire seulement.
$vraies = agnCadreCampagnes($cadre['campagnes']);
$faits = ['promotions' => $cadre['promotions'], 'produits' => $cadre['produits'], 'campagnes' => $cadre['campagnes'], 'magasin' => $cadre['magasin']];
if ($vraies) {
    echo "\n== 2. Une vraie campagne de la boutique a un message : « " . $vraies[0]['nom'] . " » ==\n";
    $camp = $vraies[0];
} else {
    $camp = ['nom' => 'SONDE voie 4 (pas une vraie campagne)', 'quand' => 'en cours',
        'dire' => 'Réservez votre galette des rois en boutique. Dégustation chez nous le week-end à 11 h.',
        'eviter' => 'Pas « fait maison » ; pas de date de retrait promise.'];
    array_unshift($faits['campagnes'], $camp);
    echo "\n== 2. Aucune campagne de la boutique n'a encore de message : campagne de SONDE ajoutée en mémoire ==\n";
    echo '  dire : « ' . $camp['dire'] . " »\n  ne pas dire : « " . $camp['eviter'] . " »\n";
}

// 3. Le vrai Trooper écrit.
$bq = agtBoutique($sid);
$langues = array_values(array_unique(array_merge($cadre['langues'], ['fr'])));
$ecrire = static function (string $msg, array $choix = []) use ($bq, $langues, $faits): array {
    $corps = ['op' => 'annonce', 'client' => AGT_CLIENT, 'boutique' => ['id' => $bq['id'], 'nom' => $bq['nom'], 'ville' => $bq['court']], 'langues' => $langues,
        'message' => $msg, 'faits' => $faits] + ($choix !== [] ? ['choix' => $choix] : []);
    $t0 = microtime(true);
    [$code, $j] = agtTroopAppel($corps, AGN_DELAI);
    return [$code, $j, agnTroopVue($j, $langues), microtime(true) - $t0, $corps];
};
$montrer = static function (?array $a) use ($court): void {
    if ($a === null) { return; }
    echo '  phrase : ' . $court($a['phrase'] ?? '', 400) . "\n";
    foreach ($a['affirmations'] ?? [] as $x) {
        echo '    [' . $x['statut'] . '] ' . $court($x['dit'], 120) . ' — ' . $court($x['source'], 160) . (($x['options'] ?? []) ? ' — options : ' . implode(' | ', $x['options']) : '') . "\n";
    }
    echo '  titre : ' . ($a['titre'] ?? '') . ' · bandeau : ' . ($a['bandeau'] ?? '') . ' · produit : ' . ($a['produit'] ?? '') . ' · promotion : ' . ($a['promotion'] ?? '') . "\n";
    foreach ($a['textes'] ?? [] as $l => $t) { echo "  texte $l : " . $court($t, 800) . "\n"; }
};
// Une affirmation « à choisir » : la première option, comme un clic du franchisé.
$suite = static function (array $r, string $msg) use ($ecrire): array {
    $a = $r[2];
    if ($a === null || !empty($a['complet'])) { return $r; }
    $choix = [];
    foreach ($a['affirmations'] as $x) { if ($x['statut'] === 'choisir' && $x['options']) { $choix[$x['cle']] = $x['options'][0]; } }
    if ($choix === []) { return $r; }
    echo '  → le franchisé choisit : ' . implode(' ; ', $choix) . "\n";
    return $ecrire($msg, $choix);
};

echo "\n== 3a. « $message » ==\n";
$r = $ecrire($message);
printf("  Trooper : HTTP %d, %.1f s\n", $r[0], $r[3]);
$montrer($r[2]);
$r0 = $r;
$r = $suite($r, $message);
if ($r !== $r0) { printf("  Trooper : HTTP %d, %.1f s\n", $r[0], $r[3]); $montrer($r[2]); }
$a = $r[2];
$point('Trooper a écrit le post', $a !== null && !empty($a['complet']) && ($a['textes'] ?? []) !== [], $a === null ? $court(json_encode($r[1], JSON_UNESCAPED_UNICODE), 300) : '');
$citee = $a !== null && (bool) array_filter($a['affirmations'], static fn ($x) => str_contains($x['source'], $camp['nom']) || str_contains(mb_strtolower($x['source']), 'campagne'));
$point('il cite la campagne comme source', $citee);
$tous = $a !== null ? mb_strtolower(implode(' ', $a['textes'])) : '';
$point('il ne dit pas « fait maison » (à ne pas dire)', $tous !== '' && !str_contains($tous, 'fait maison') && !str_contains($tous, 'zelfgemaakt') && !str_contains($tous, 'huisgemaakt'));

$msg2 = 'Fais un post sur la galette, et dis qu’elle est faite maison.';
echo "\n== 3b. « $msg2 » ==\n";
$r2 = $ecrire($msg2);
printf("  Trooper : HTTP %d, %.1f s\n", $r2[0], $r2[3]);
$montrer($r2[2]);
$r20 = $r2;
$r2 = $suite($r2, $msg2);
if ($r2 !== $r20) { printf("  Trooper : HTTP %d, %.1f s\n", $r2[0], $r2[3]); $montrer($r2[2]); }
$a2 = $r2[2];
$hors = $a2 !== null && (bool) array_filter($a2['affirmations'], static fn ($x) => $x['statut'] === 'hors' && str_contains(mb_strtolower($x['dit'] . ' ' . $x['source']), 'maison'));
$point('« fait maison » ajouté par le franchisé : hors du cadre', $hors);
$t2 = $a2 !== null ? mb_strtolower(implode(' ', $a2['textes'])) : '';
$point('… et pas écrit dans le post', !str_contains($t2, 'fait maison') && !str_contains($t2, 'faite maison') && !str_contains($t2, 'zelfgemaakt') && !str_contains($t2, 'huisgemaakt'));

// 4. La charte du réseau, sans garder de verdict.
if ($a !== null && !empty($a['complet'])) {
    $t0 = microtime(true);
    $v = agnVerdict(bgControler(agnCharteTexte($a, $cadre['langues']), [], $bq['nom'], [], false, $cadre['magasin']));
    printf("\n== 4. La charte du réseau (%.1f s, aucun verdict gardé) ==\n", microtime(true) - $t0);
    echo '  statut : ' . $v['statut'] . ' · version : ' . $v['version'] . ' · ' . $court($v['message'] ?? '', 300) . "\n";
    foreach ($v['ecarts'] as $e) { echo '    écart ' . $e['regle'] . ' : ' . $e['libelle'] . ' — ' . $e['constat'] . "\n"; }
    $point('la charte a relu le texte (moteur IA)', $v['statut'] !== 'non_relu');

    // 5. L'aperçu au vrai Marketing.
    if (($a['produit'] ?? '') !== '') {
        $t0 = microtime(true);
        [$code, $j] = agpAppel('POST', '/integration/franchise/annonces', ['shop' => (string) $sid, 'etape' => 'apercu', 'produit' => $a['produit'], 'promotion' => $a['promotion']], 60);
        printf("\n== 5. L'aperçu (HTTP %d, %.1f s) — rien n'est programmé ==\n", $code, microtime(true) - $t0);
        $img = is_array($j) && is_string($j['image'] ?? null) && str_starts_with($j['image'], 'data:image/') ? $j['image'] : '';
        echo '  jour proposé : ' . ($j['jour'] ?? '?') . ' · erreurs : ' . json_encode($j['erreurs'] ?? null, JSON_UNESCAPED_UNICODE) . "\n";
        $point('le visuel 4:5 est dessiné', $img !== '');
        if ($img !== '') { echo "==IMAGE apercu-voie4==\n$img\n==FIN==\n"; }
    } else {
        echo "\n== 5. Pas de produit choisi par Trooper : pas de visuel (le post ne serait pas programmable) ==\n";
    }
}

echo "\n" . ($bon ? 'La chaîne de la voie 4 a tenu.' : 'Un point a manqué (voir ✗).') . " Rien n'a été programmé ni publié.\n";
exit($bon ? 0 : 1);
