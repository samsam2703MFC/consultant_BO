<?php
// ============================================================================
//  Trooper — les délais des rappels de paiement des magasins (09/12/2026, src/rappels_paiement.php) : réglés au back
//  office (op `rappels_delais`), lus par le dashboard de serveur à serveur (op `rappels` d'api/boutique.php) ; la fiche du
//  Directeur financier le sait. Sans réseau : SQLite, la vraie page.
//      php trooper/tests/rappels_paiement.php
// ============================================================================
declare(strict_types=1);

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$tmp = sys_get_temp_dir() . '/trooper-rappels-' . getmypid();
@mkdir("$tmp/donnees", 0770, true);
file_put_contents("$tmp/config.php", "<?php return ['dsn' => 'sqlite:$tmp/t.sqlite', 'user' => '', 'pass' => '', 'donnees' => '$tmp/donnees', 'boutiques' => '$tmp/aucune'];\n");
$site = dirname(__DIR__) . '/public/trooper';
$ps = 18971;
putenv("TROOPER_CONFIG=$tmp/config.php");
putenv('TROOPER_COCKPIT_URL=http://127.0.0.1:1');
putenv('TROOPER_SOCIAL_JETON=jeton-rappels-test');
putenv('TROOPER_SANS_SYNCHRO_AUTO=1');
foreach (['ANTHROPIC_API_KEY', 'WSM_ANTHROPIC_API_KEY', 'GITHUB_TOKEN', 'ELEVENLABS_API_KEY'] as $e) putenv($e);
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$ps", '-t', $site], [1 => ['file', "$tmp/site.log", 'a'], 2 => ['file', "$tmp/site.log", 'a']], $x, $site, null);
register_shutdown_function(function () use ($proc, $tmp) { proc_terminate($proc); exec('rm -rf ' . escapeshellarg($tmp)); });
usleep(600000);
require dirname(__DIR__) . '/src/tout.php';

function btq(array $corps, ?string $jeton = 'jeton-rappels-test'): array {
    global $ps;
    $ch = curl_init("http://127.0.0.1:$ps/api/boutique.php");
    $h = ['Accept: application/json', 'Content-Type: application/json', 'X-Trooper: 1'];
    if ($jeton !== null) $h[] = 'X-Service-Token: ' . $jeton;
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => json_encode($corps), CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 30]);
    $r = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, json_decode($r, true) ?? $r];
}
$refus = function (array $in): string { try { tr_rappels_delais_ecrire($in); return ''; } catch (InvalidArgumentException $e) { return $e->getMessage(); } };

echo "Les délais d'origine\n";
ok('sans réglage : 7 · 14 · 7', tr_rappels_delais() === ['doux' => 7, 'rappel' => 14, 'puis' => 7]);
[$c, $j] = btq(['op' => 'rappels', 'client' => 'atelier-by']);
ok('le dashboard les lit (op rappels)', $c === 200 && ($j['delais'] ?? null) === ['doux' => 7, 'rappel' => 14, 'puis' => 7] && ($j['defaut'] ?? null) === true
    && str_contains((string) ($j['regle'] ?? ''), 'tous les 7'), json_encode($j, JSON_UNESCAPED_UNICODE));
[$c] = btq(['op' => 'rappels', 'client' => 'atelier-by'], null);
ok('sans jeton de service : 401', $c === 401);
[$c] = btq(['op' => 'rappels', 'client' => 'Atelier By!']);
ok('un client mal écrit : 422', $c === 422);

echo "Réglés au siège\n";
ok('5 · 10 · 5 accepté', tr_rappels_delais_ecrire(['doux' => 5, 'rappel' => '10', 'puis' => 5]) === ['doux' => 5, 'rappel' => 10, 'puis' => 5]);
[$c, $j] = btq(['op' => 'rappels', 'client' => 'atelier-by']);
ok('le dashboard lit le nouveau calendrier', $c === 200 && ($j['delais'] ?? null) === ['doux' => 5, 'rappel' => 10, 'puis' => 5] && ($j['defaut'] ?? null) === false, json_encode($j, JSON_UNESCAPED_UNICODE));
ok('0 jour refusé', str_contains($refus(['doux' => 0, 'rappel' => 10, 'puis' => 5]), 'doux'));
ok('61 jours refusés', str_contains($refus(['doux' => 5, 'rappel' => 10, 'puis' => 61]), 'puis'));
ok('le rappel avant le rappel doux refusé', str_contains($refus(['doux' => 14, 'rappel' => 7, 'puis' => 7]), 'après'));
ok('un délai manquant refusé', $refus(['doux' => 5, 'rappel' => 10]) !== '');
ok('un nombre à virgule refusé', $refus(['doux' => 5.5, 'rappel' => 10, 'puis' => 7]) !== '');
ok('un refus ne change rien', tr_rappels_delais() === ['doux' => 5, 'rappel' => 10, 'puis' => 5]);
tr_reglage_ecrire('rappels.delais', '{"doux": 9, "rappel": 3}');
ok('un réglage abîmé : retour à 7 · 14 · 7', tr_rappels_delais() === ['doux' => 7, 'rappel' => 14, 'puis' => 7]);
tr_rappels_delais_ecrire(['doux' => 5, 'rappel' => 10, 'puis' => 5]);
ok('« 7 · 14 · 7 » remet les délais d\'origine', tr_rappels_delais_ecrire(['defaut' => true]) === ['doux' => 7, 'rappel' => 14, 'puis' => 7] && tr_rappels_delais() === ['doux' => 7, 'rappel' => 14, 'puis' => 7]);

echo "Le Directeur financier le sait\n";
$f = tr_fiche_texte('directeur-financier', true, true);
ok('sa fiche cite /reseau/rappels-paiement (savoir-faire, contrôle, rapport)', substr_count($f, '/reseau/rappels-paiement') >= 3, (string) substr_count($f, '/reseau/rappels-paiement'));
ok('sa fiche avec son rapport tient sous la coupe de 6 000 caractères', mb_strlen($f) < 6000, (string) mb_strlen($f));
foreach (['Où en sont mes impayés ?', 'Les rappels de paiement sont-ils partis ?', 'Combien de factures échues ?'] as $q)
    ok("« $q » va au Directeur financier", tr_role_devine($q) === 'directeur-financier', (string) tr_role_devine($q));
ok('« relance des offres sans réponse » reste au Spécialiste vente', tr_role_devine('relance des offres sans réponse') === 'specialiste-vente', (string) tr_role_devine('relance des offres sans réponse'));

echo "\n$ok ok, $ko KO\n";
exit($ko ? 1 : 0);
