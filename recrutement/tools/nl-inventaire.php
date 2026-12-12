<?php
/**
 * Inventaire du néerlandais (client, 12 déc. 2026 : « fais les traductions en néerlandais de Belgique, complet »)
 * — LECTURE SEULE, envoyé par SSH sur stdin par le workflow « Néerlandais — inventaire ».
 *
 * Rassemble chaque texte FRANÇAIS que le CRM traduit pour un candidat ou un franchisé — étapes (nom, objet, e-mail, SMS,
 * relance), questionnaires actifs (nom, introduction, questions, aides, choix), newsletters (types et éditions non
 * envoyées), modèle du countdown (intitulé, note, description, sous-tâches), textes du référentiel sans NL (guides),
 * réglages de messages (SMS du premier e-mail…) — avec sa traduction NL du cache crm_translations et son origine
 * (manuel = relue · ia · automatique). Seuls ces textes de MODÈLE sont lus : jamais un message libre, une note ni une
 * réponse de candidat (le cache peut en contenir : ils ne sont que comptés).
 *
 * Sortie : le JSON [{ou, fr, nl, origine}] compressé en base64, coupé de « - » (GitHub masque des morceaux de base64),
 * entre NL-DEBUT et NL-FIN.
 *   php /dev/stdin
 */
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
if (!is_file("$api/index.php")) { echo "API du CRM introuvable ($api).\n"; exit(1); }
putenv('CRM_CLI_LIB=1');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/cli';
require "$api/index.php";
foreach (['formation', 'guides', 'newsletters', 'countdown'] as $f) if (is_file("$api/lib/$f.php")) require_once "$api/lib/$f.php";
$pdo = db();

$vus = [];
$items = [];
$tr = $pdo->prepare("SELECT txt, origin FROM crm_translations WHERE src_hash = ? AND lang = 'nl'");
$voir = function ($fr, string $ou) use (&$vus, &$items, $tr) {
    $fr = trim(str_replace("\r\n", "\n", (string) $fr));
    if ($fr === '' || isset($vus[$fr])) return;
    $vus[$fr] = true;
    $tr->execute([sha1($fr)]);
    $r = $tr->fetch(PDO::FETCH_ASSOC) ?: null;
    $items[] = ['ou' => $ou, 'fr' => $fr, 'nl' => $r['txt'] ?? null, 'origine' => $r['origin'] ?? null];
};
$essai = function (string $nom, callable $f) { try { $f(); } catch (Throwable $e) { echo "  $nom : " . get_class($e) . ' ' . mb_substr($e->getMessage(), 0, 160) . "\n"; } };

$essai('étapes', function () use ($pdo, $voir) {
    $l = $pdo->query('SELECT * FROM crm_stages ORDER BY position')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($l as $i => $e) {
        $k = 'étape ' . ($i + 1);
        $voir($e['name'] ?? '', "$k · nom");
        foreach (['email_subject' => 'objet', 'email_body' => 'e-mail', 'sms_body' => 'SMS', 'remind_subject' => 'objet relance', 'remind_body' => 'relance'] as $c => $lib)
            $voir($e[$c] ?? '', "$k · $lib");
    }
});
$essai('questionnaires', function () use ($pdo, $voir) {
    foreach ($pdo->query('SELECT id, name, intro FROM crm_forms WHERE archived = 0 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $k = 'questionnaire ' . $f['id'];
        $voir($f['name'], "$k · nom"); $voir($f['intro'], "$k · introduction");
        $st = $pdo->prepare('SELECT label, help, options FROM crm_form_fields WHERE form_id = ? ORDER BY position, id');
        $st->execute([$f['id']]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $q) {
            $voir($q['label'], "$k · question"); $voir($q['help'], "$k · aide");
            $o = json_decode((string) $q['options'], true);
            if (is_array($o)) foreach ($o as $x) if (is_string($x)) $voir($x, "$k · choix");
        }
    }
});
$essai('newsletters', function () use ($pdo, $voir) {
    $lire = function (string $objet, $blocs, string $k) use ($voir) {
        $b = json_decode((string) $blocs, true);
        if (!is_array($b)) $b = [];
        if (function_exists('nl_textes')) { foreach (nl_textes($b, $objet) as $t) $voir($t['fr'], "$k · " . $t['label']); }
        else $voir($objet, "$k · objet");
    };
    foreach ($pdo->query('SELECT id, nom, objet, blocs FROM crm_nl_types WHERE actif = 1')->fetchAll(PDO::FETCH_ASSOC) as $t) $lire((string) $t['objet'], $t['blocs'], 'newsletter « ' . $t['nom'] . ' »');
    foreach ($pdo->query("SELECT id, titre, objet, blocs FROM crm_nl_editions WHERE statut <> 'envoyee'")->fetchAll(PDO::FETCH_ASSOC) as $t) $lire((string) $t['objet'], $t['blocs'], 'édition « ' . $t['titre'] . ' »');
});
$essai('countdown', function () use ($pdo, $voir) {
    foreach ($pdo->query('SELECT titre, note, description, sous FROM crm_cdn_modele ORDER BY position')->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $voir($p['titre'], 'countdown · point'); $voir($p['note'], 'countdown · note'); $voir($p['description'], 'countdown · description');
        $s = json_decode((string) $p['sous'], true);
        if (is_array($s)) foreach ($s as $x) $voir(is_array($x) ? ($x['t'] ?? $x['titre'] ?? '') : $x, 'countdown · sous-tâche');
    }
});
$essai('référentiel', function () use ($voir) {
    $m = [];
    if (function_exists('fmt_referentiel')) $m = array_merge($m, (array) (fmt_referentiel()['manquantsNl'] ?? []));
    if (function_exists('gd_html')) $m = array_merge($m, (array) (gd_html('', 'nl')['manquants'] ?? []));
    foreach ($m as $t) $voir($t, 'référentiel (guides)');
});
$essai('réglages', function () use ($voir) {
    foreach (['sms_dossier_body' => 'SMS du premier e-mail', 'lead_ack_subject' => 'accusé (objet)', 'lead_ack_body' => 'accusé (texte)'] as $k => $lib) $voir((string) setting($k), "réglage · $lib");
});

$n = count($items); $sans = count(array_filter($items, fn($x) => $x['nl'] === null));
$par = [];
foreach ($items as $x) $par[$x['origine'] ?? 'aucune'] = ($par[$x['origine'] ?? 'aucune'] ?? 0) + 1;
$total = (int) $pdo->query("SELECT COUNT(*) FROM crm_translations WHERE lang = 'nl'")->fetchColumn();
echo "Textes de modèle : $n · sans NL : $sans · origines : " . json_encode($par) . " · lignes NL du cache en tout : $total\n";
$b64 = base64_encode(gzencode(json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 9));
echo "NL-DEBUT\n";
foreach (str_split($b64, 900) as $l) echo implode('-', str_split($l, 3)) . "\n";
echo "NL-FIN\n";
