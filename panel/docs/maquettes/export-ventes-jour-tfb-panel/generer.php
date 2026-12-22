<?php
// Maquette : la vraie page « Rapports › Quotidien » de TFB-Panel (avant), puis la même avec l'Export des ventes du jour. Chiffres FICTIFS.
// php generer.php <chemin de TFB-Panel> <dossier de sortie> [vendor avec Twig]
[$_, $R, $out, $vendor] = $argv + [3 => $argv[1] . '/public/vendor'];
require $vendor . '/autoload.php';
$css = '';
foreach (['bootstrap', 'app', 'custom', 'franchise-ui/tokens', 'franchise-ui/ui', 'franchise-ui/sales-reports'] as $f) { $css .= '<link rel="stylesheet" href="file://' . $R . '/public/assets/css/' . $f . '.css">'; }
$layout = '<!doctype html><html lang="fr"><head><meta charset="utf-8">' . $css . '<style>body{padding:24px;margin:0}h3{margin:0 0 16px}</style>{% block page_styles %}{% endblock %}</head>'
    . '<body class="{% block ui_class %}{% endblock %}"><div id="main" style="margin:0;padding:0"><div id="main-content" style="padding:0">{% block page_heading %}{% endblock %}{% block content %}{% endblock %}</div></div></body></html>';
$avant = file_get_contents($R . '/views/report/sale/daily.twig');
$repere = '<div class="row mt-4" id="correction_daily_summary_card">';
if (substr_count($avant, $repere) !== 1) { exit("daily.twig a changé : repère introuvable\n"); }
$twig = new Twig\Environment(new Twig\Loader\ChainLoader([
    new Twig\Loader\ArrayLoader(['layouts/base.twig' => $layout, 'apres.twig' => str_replace($repere, file_get_contents(__DIR__ . '/carte.twig') . $repere, $avant)]),
    new Twig\Loader\FilesystemLoader($R . '/views')]));
$v = ['root' => '', 'translations' => json_decode(file_get_contents($R . '/public/resources/lang/page/fr/report.json'), true) + ['loading' => 'Chargement…'], 'currency_symbol' => '€', 'shellAssetVersions' => ['salesReports' => 1]];
file_put_contents("$out/avant.html", $twig->render('report/sale/daily.twig', $v));
file_put_contents("$out/apres.html", $twig->render('apres.twig', $v));
