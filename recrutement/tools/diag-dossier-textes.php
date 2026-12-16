<?php
/**
 * Textes SAISIS du dossier d'implantation — LECTURE SEULE.
 *
 * Liste ce que le dossier traduit à l'impression (DossierImpl.tsx, `aTraduire`) :
 * postes du référentiel et lignes du catalogue, rubriques / postes / gestion /
 * sous-totaux du compte de résultat, libellés EBITDA et résultat, corps de
 * métier, légendes de photos — et, pour chacun, s'il a déjà une traduction NL /
 * EN dans le cache (crm_translations). Une ligne « TXT » JSON par texte.
 */
$cfg = @include '/var/www/crm/public/api/config.local.php';
if (!is_array($cfg) || empty($cfg['db'])) { echo "  config.local.php illisible.\n"; exit; }
$d = $cfg['db'];
try {
    $pdo = new PDO("mysql:host={$d['host']};port={$d['port']};dbname={$d['name']};charset=utf8mb4", $d['user'], $d['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (Throwable $e) { echo '  connexion MySQL KO : ' . $e->getMessage() . "\n"; exit; }

$textes = [];
$add = function ($s, string $ou) use (&$textes) {
    $s = trim((string) $s);
    if ($s === '' || !preg_match('/\p{L}/u', $s)) return;
    $textes[$s] = $textes[$s] ?? $ou;
};
$q = fn (string $sql) => (function () use ($pdo, $sql) { try { return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) { echo "  ERREUR $sql : {$e->getMessage()}\n"; return []; } })();

foreach ($q('SELECT crm_loc_refp_libelle l FROM crm_loc_ref_postes ORDER BY crm_loc_refp_position') as $r) $add($r['l'], 'poste');
foreach ($q('SELECT DISTINCT crm_loc_refl_produit l FROM crm_loc_ref_lignes ORDER BY crm_loc_refl_poste, crm_loc_refl_id') as $r) $add($r['l'], 'catalogue');
foreach ($q('SELECT crm_loc_reff_libelle l FROM crm_loc_ref_fournisseurs') as $r) $add($r['l'], 'corps de métier');
foreach ($q("SELECT crm_loc_file_name l FROM crm_loc_files WHERE crm_loc_file_key = 'photo'") as $r) $add($r['l'], 'photo');
$st = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ?');
$st->execute(['impl_pnl']);
$pnl = json_decode((string) ($st->fetchColumn() ?: ''), true);
if (!is_array($pnl)) echo "  impl_pnl : pas de réglage (structure par défaut du code)\n";
else {
    foreach ((array) ($pnl['items'] ?? []) as $it) {
        $add($it['libelle'] ?? '', 'P&L');
        foreach ((array) ($it['postes'] ?? []) as $p) { $add($p['libelle'] ?? '', 'P&L poste'); $add($p['gestion'] ?? '', 'P&L gestion'); }
    }
    foreach ((array) ($pnl['labels'] ?? []) as $l) $add($l, 'P&L');
}
$tr = $pdo->prepare('SELECT lang, origin, txt FROM crm_translations WHERE src_hash = ?');
$n = ['nl' => 0, 'en' => 0];
foreach ($textes as $fr => $ou) {
    $tr->execute([sha1(str_replace("\r\n", "\n", $fr))]);
    $t = [];
    foreach ($tr->fetchAll(PDO::FETCH_ASSOC) as $x) { $t[$x['lang']] = $x['origin'] . ':' . $x['txt']; if (isset($n[$x['lang']])) $n[$x['lang']]++; }
    echo 'TXT ' . json_encode(['fr' => $fr, 'ou' => $ou, 'nl' => $t['nl'] ?? null, 'en' => $t['en'] ?? null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
}
printf("  %d textes saisis · traduits : NL %d · EN %d\n", count($textes), $n['nl'], $n['en']);
