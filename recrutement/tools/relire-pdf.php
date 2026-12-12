<?php
/**
 * Relire le PDF d'un DIP généré, rendu par le serveur de PRODUCTION (wkhtmltopdf), sans rien écrire
 * (client, 5 nov. 2026 : « ceci est le DIP généré, vérifier la mise en page, le design system, les
 * sauts de page, le logo »). Envoyé par le workflow « Relire un PDF généré » (stdin) :
 *   RELIRE_DIR=<dossier> php /dev/stdin <adresse du candidat>
 *
 * Le dossier = le DERNIER DIP généré pour la fiche de cette adresse + les annexes générées avec lui
 * (même étape, dix minutes : la règle de DocumentsGeneres), dans l'ordre des annexes (l'accusé,
 * annexe 13, en dernier) — puis `docpdf_dossier`, LA fonction du téléchargement
 * (GET /documents/pdf?ids=…&pieces=1). Écrits dans RELIRE_DIR : dossier.pdf (le dossier entier) et
 * dip.html (le HTML enregistré du DIP) ; le compte rendu sur stderr.
 * CRM_API_DIR = le dossier de l'API à charger (le workflow peut y mettre une copie où docpdf.php
 * est celui de la branche, pour valider une correction AVANT la mise en ligne).
 */
$email = strtolower(trim((string) ($argv[1] ?? '')));
$log = static function (string $s): void { fwrite(STDERR, $s . "\n"); };
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $log('Adresse e-mail invalide.'); exit(1); }
$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
if (!is_file("$api/index.php")) { $log("API du CRM introuvable ($api)."); exit(1); }
putenv('CRM_CLI_LIB=1');
if (!getenv('CRM_PUBLIC_DIR')) putenv('CRM_PUBLIC_DIR=/var/www/crm/public');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/cli';
ob_start();
require "$api/index.php";
ob_end_clean();
if (!function_exists('docpdf_dossier')) { $log('docpdf_dossier introuvable.'); exit(1); }
$pdo = db();

$st = $pdo->prepare('SELECT name FROM crm_candidates WHERE LOWER(TRIM(email)) = ? ORDER BY id DESC LIMIT 1');
$st->execute([$email]);
$nom = (string) ($st->fetchColumn() ?: '');
if ($nom === '') { $log('Aucune fiche pour cette adresse.'); exit(1); }

$tpl = [];
foreach ($pdo->query('SELECT id, code, annexe_de, annexe_no FROM crm_doc_templates') as $t) $tpl[(int) $t['id']] = $t;
$dipId = 0;
foreach ($tpl as $id => $t) if ((string) $t['code'] === 'dip') { $dipId = $id; break; }
$colLang = in_array('lang', array_column($pdo->query('SHOW COLUMNS FROM crm_documents')->fetchAll(), 'Field'), true) ? ', lang' : '';
$q = $pdo->prepare("SELECT id, name, body, file_path, template_id, prospect, stage_label, created_at$colLang FROM crm_documents WHERE prospect = ? AND (file_path IS NULL OR file_path = '') ORDER BY id");
$q->execute([$nom]);
$docs = $q->fetchAll(PDO::FETCH_ASSOC);
$dip = null;
foreach ($docs as $d) if ((int) $d['template_id'] === $dipId) $dip = $d;
if (!$dip) { $log('Aucun DIP généré pour ce candidat.'); exit(1); }
$t0 = strtotime((string) $dip['created_at']);
$annexes = array_values(array_filter($docs, fn ($d) => (int) $d['id'] > (int) $dip['id']
    && (int) ($tpl[(int) $d['template_id']]['annexe_de'] ?? 0) === $dipId
    && (string) $d['stage_label'] === (string) $dip['stage_label']
    && strtotime((string) $d['created_at']) - $t0 <= 600));
// Une annexe une fois (la première après le DIP), rangée par numéro ; l'accusé (13) en dernier.
$vus = []; $garde = [];
foreach ($annexes as $a) { $k = (int) $a['template_id']; if (isset($vus[$k])) continue; $vus[$k] = 1; $garde[] = $a; }
$rang = function ($d) use ($tpl) { $n = (int) ($tpl[(int) $d['template_id']]['annexe_no'] ?? 99); return $n === 13 ? 1000 : $n; };
usort($garde, fn ($a, $b) => $rang($a) <=> $rang($b));
$liste = array_merge([$dip], $garde);
$log('Candidat : ' . $nom . ' — DIP #' . $dip['id'] . ' du ' . $dip['created_at'] . ' (' . ($dip['lang'] ?? 'fr') . ') + ' . count($garde) . ' annexes');
foreach ($liste as $d) $log('  · #' . $d['id'] . ' ' . $d['name'] . ' (' . strlen((string) $d['body']) . ' o)');
$err = null; $info = [];
$t = microtime(true);
$pdf = docpdf_dossier($liste, $err, $info);
if ($pdf === null) { $log('PDF impossible : ' . $err); exit(1); }
$log(sprintf('PDF : %d Ko en %.1f s · moteur %s · pièces jointes : %d · manquées : %s', strlen($pdf) / 1024, microtime(true) - $t,
    (docpdf_moteur()['type'] ?? '?'), count($info['pieces'] ?? []), implode(' | ', $info['manquees'] ?? []) ?: 'aucune'));
$dir = rtrim((string) (getenv('RELIRE_DIR') ?: sys_get_temp_dir()), '/');
file_put_contents("$dir/dossier.pdf", $pdf);
file_put_contents("$dir/dip.html", (string) $dip['body']);
$log("Écrit : dossier.pdf, dip.html");
