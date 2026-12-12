<?php
/**
 * Examens théoriques : valider les 189 questions de la première banque (client, 12 déc. 2026 : « valide les 189 questions
 * dans le portail de formation »). Envoyé par SSH sur stdin par le workflow « Examens — valider » ; $CODES (les codes de
 * tools/fixtures/examens-nl-2026-12.json) et $MODE sont posés devant.
 *
 * La MÊME règle que « Valider » du portail de formation (consultant_BO, formation/src/examens.php, wr_ex_statut) :
 *  · refus si exManque (aucune bonne réponse ; une seule pour qcm / vf / situation ; vrai-faux = 2 réponses ; multi : au
 *    moins une fausse) ;
 *  · statut validee, valide_le, valide_par, revoir_* vidés, version + 1 seulement pour une question « à revoir » ;
 *  · empreinte de la source (exPoserEmpreinte) : contrat = l'article que le CRM rend au portail (exm_sources_contrat, la
 *    route sources-examen), standard = le contenu FR de la version en vigueur de la SOP, fidélité = rien (la route du
 *    programme n'existe pas encore dans le Cockpit : le portail poserait NULL lui aussi), autre / guide = rien.
 * Seules les questions de ces codes encore en brouillon ou à revoir sont touchées ; une écartée ou déjà validée reste.
 * Mode « simulation » : rien n'est écrit.
 */
if (!isset($CODES) || !is_array($CODES)) { echo "Liste des codes absente.\n"; exit(1); }
$MODE = ($MODE ?? 'simulation') === 'valider' ? 'valider' : 'simulation';
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
if (!is_file("$api/index.php")) { echo "API du CRM introuvable ($api).\n"; exit(1); }
putenv('CRM_CLI_LIB=1');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/cli';
require "$api/index.php";
require_once "$api/lib/examens.php";
$pdo = db();
$QUI = 'Siège — validation groupée (12/12/2026)';

$manque = function (string $type, array $choix): string {
    $bons = count(array_filter($choix, static fn ($c) => !empty($c['bon'])));
    if ($bons === 0) return 'aucune bonne réponse cochée';
    if (in_array($type, ['qcm', 'vf', 'situation'], true) && $bons !== 1) return 'une seule bonne réponse pour ce type de question';
    if ($type === 'vf' && count($choix) !== 2) return 'un vrai / faux a exactement deux réponses';
    if ($type === 'multi' && $bons === count($choix)) return 'au moins une réponse doit être fausse';
    return '';
};
$empreinte = function (?string $t): ?string {
    if ($t === null) return null;
    $n = preg_replace('/\s+/u', ' ', mb_strtolower(trim($t)));
    return $n === '' ? null : sha1($n);
};
$aplatir = function ($v, string $cle = '') use (&$aplatir): string {
    if (is_string($v)) return in_array($cle, ['nl', 'photo', 'image', 'img', 'src', 'id', 'url'], true) ? '' : $v;
    if (!is_array($v)) return is_scalar($v) ? (string) $v : '';
    $out = [];
    foreach ($v as $k => $x) { if ((string) $k !== 'nl' && (string) $k !== 'quiz') { $t = $aplatir($x, (string) $k); if (trim($t) !== '') $out[] = $t; } }
    return implode("\n", $out);
};
$contrat = [];
try {
    foreach ((array) (exm_sources_contrat()['articles'] ?? []) as $ref => $a) {
        $a = (array) $a;
        $contrat[(string) $ref] = trim((string) ($a['titre'] ?? '') . "\n" . (string) ($a['texte'] ?? ''));
    }
} catch (Throwable $e) { echo '  articles du contrat illisibles : ' . $e->getMessage() . "\n"; }
$sop = $pdo->prepare('SELECT s.titre_fr, v.contenu FROM for_sop s JOIN for_sop_version v ON v.sop_id = s.id AND v.version = s.version WHERE s.code = ? OR s.id = ? LIMIT 1');
$source = function (string $type, string $ref) use ($contrat, $sop, $aplatir): ?string {
    $ref = trim($ref);
    if ($type === 'contrat' && $ref !== '') {
        $k = preg_replace('/^(art\.?|article)\s*/i', '', $ref);
        return $contrat[$k] ?? null;
    }
    if ($type === 'sop' && $ref !== '') {
        $sop->execute([$ref, $ref]);
        $r = $sop->fetch(PDO::FETCH_ASSOC);
        if (!$r) return null;
        $c = json_decode((string) $r['contenu'], true);
        return trim((string) $r['titre_fr'] . "\n" . (is_array($c) ? $aplatir($c) : (string) $r['contenu']));
    }
    return null;
};

$lire = $pdo->prepare('SELECT * FROM for_exam_question WHERE code = ?');
$maj = $pdo->prepare("UPDATE for_exam_question SET statut = 'validee', valide_le = NOW(), valide_par = ?, revoir_raison = NULL, revoir_avant = NULL,
        revoir_apres = NULL, version = version + ?, maj_le = NOW(), maj_par = ?, source_empreinte = ?, source_extrait = ? WHERE id = ? AND statut IN ('brouillon', 'a_revoir')");
$b = ['codes' => count($CODES), 'valides' => 0, 'deja' => 0, 'ecartees' => 0, 'absentes' => [], 'refus' => [], 'suivies' => [], 'sansSource' => [], 'introuvables' => [], 'bloquantes' => 0, 'nlIncompletes' => 0];
echo "Mode : $MODE\n";
if ($MODE === 'valider') $pdo->beginTransaction();
try {
    foreach ($CODES as $code) {
        $lire->execute([$code]);
        $r = $lire->fetch(PDO::FETCH_ASSOC);
        if (!$r) { $b['absentes'][] = $code; continue; }
        if ($r['statut'] === 'validee') { $b['deja']++; continue; }
        if ($r['statut'] === 'ecartee') { $b['ecartees']++; continue; }
        $choix = json_decode((string) $r['choix'], true);
        $choix = is_array($choix) ? $choix : [];
        if (($m = $manque((string) $r['type'], $choix)) !== '') { $b['refus'][] = "$code : $m"; continue; }
        $type = (string) $r['source_type'];
        $t = $source($type, (string) $r['source_ref']);
        if ($t !== null) $b['suivies'][$type] = ($b['suivies'][$type] ?? 0) + 1;
        elseif (in_array($type, ['contrat', 'sop'], true)) $b['introuvables'][] = "$code ($type " . $r['source_ref'] . ')';
        else $b['sansSource'][$type] = ($b['sansSource'][$type] ?? 0) + 1;
        if ((int) $r['bloquante'] === 1) $b['bloquantes']++;
        $nlOk = trim((string) $r['enonce_nl']) !== '' && !array_filter($choix, static fn ($c) => trim((string) ($c['nl'] ?? '')) === '');
        if (!$nlOk) $b['nlIncompletes']++;
        $b['valides']++;
        if ($MODE === 'valider') {
            $maj->execute([$QUI, $r['statut'] === 'a_revoir' ? 1 : 0, $QUI, $empreinte($t), $t === null ? null : mb_substr($t, 0, 4000), $r['id']]);
            if ($maj->rowCount() !== 1) throw new RuntimeException("écriture refusée pour $code");
        }
    }
    if ($MODE === 'valider') $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo 'ÉCHEC, rien n’est écrit : ' . $e->getMessage() . "\n";
    exit(1);
}
echo "Questions de la liste : {$b['codes']}\n";
echo ($MODE === 'valider' ? 'Validées' : 'Seraient validées') . " : {$b['valides']} (dont bloquantes : {$b['bloquantes']} ; NL incomplète : {$b['nlIncompletes']})\n";
echo "Déjà validées : {$b['deja']} · écartées (non touchées) : {$b['ecartees']}\n";
echo 'Absentes : ' . count($b['absentes']) . ($b['absentes'] ? ' — ' . implode(', ', $b['absentes']) : '') . "\n";
echo 'Refusées par la règle de validation : ' . count($b['refus']) . "\n";
foreach ($b['refus'] as $x) echo "   · $x\n";
echo 'Source suivie par la relecture mensuelle : ' . json_encode($b['suivies'], JSON_UNESCAPED_UNICODE) . "\n";
echo 'Source non suivie (fidélité, guide, autre) : ' . json_encode($b['sansSource'], JSON_UNESCAPED_UNICODE) . "\n";
echo 'Source introuvable (article ou standard inconnu) : ' . count($b['introuvables']) . "\n";
foreach ($b['introuvables'] as $x) echo "   · $x\n";
if ($MODE === 'valider') {
    foreach ($pdo->query('SELECT theme, statut, COUNT(*) n FROM for_exam_question GROUP BY theme, statut ORDER BY theme, statut') as $x) echo "   {$x['theme']} · {$x['statut']} : {$x['n']}\n";
}
