<?php
// Maquette : la vraie page « Marge » de TFB-Panel (avant), puis la même avec l'export du dashboard (après). Chiffres FICTIFS.
// php generer.php <chemin de TFB-Panel> <dossier de sortie> [vendor avec Twig]
[$_, $R, $out, $vendor] = $argv + [3 => $argv[1] . '/public/vendor'];
require $vendor . '/autoload.php';
$css = '';
foreach (['bootstrap', 'app', 'custom', 'franchise-ui/tokens', 'franchise-ui/ui', 'franchise-ui/sales-reports'] as $f) {
    $css .= '<link rel="stylesheet" href="file://' . $R . '/public/assets/css/' . $f . '.css">';
}
$layout = '<!doctype html><html lang="fr"><head><meta charset="utf-8">' . $css . '<style>body{padding:24px;margin:0}h3{margin:0 0 16px}</style>{% block page_styles %}{% endblock %}</head>'
    . '<body class="{% block ui_class %}{% endblock %}"><div id="main" style="margin:0;padding:0"><div id="main-content" style="padding:0">{% block page_heading %}{% endblock %}{% block content %}{% endblock %}</div></div></body></html>';
$apres = file_get_contents(__DIR__ . '/apres.twig');
$twig = new Twig\Environment(new Twig\Loader\ChainLoader([
    new Twig\Loader\ArrayLoader(['layouts/base.twig' => $layout, 'apres.twig' => $apres]), new Twig\Loader\FilesystemLoader($R . '/views')]), ['strict_variables' => false]);
$t = json_decode(file_get_contents($R . '/public/resources/lang/page/fr/report.json'), true);
$v = ['root' => '', 'translations' => $t, 'dateFrom' => '2026-12-14', 'dateTo' => '2026-12-17', 'reportErrorKey' => null, 'shellAssetVersions' => ['salesReports' => 1]];
file_put_contents("$out/avant.html", $twig->render('report/sale/margin.twig', $v));
foreach (['apres' => false, 'apres-liste' => true] as $n => $o) { file_put_contents("$out/$n.html", $twig->render('apres.twig', $v + ['ouvert' => $o])); }
