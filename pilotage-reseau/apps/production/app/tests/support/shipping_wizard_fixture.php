<?php
/** Corps de la page « Wyślij dzień » (vrai gabarit), données fictives, pour shipping_wizard_ui_test.cjs. */
declare(strict_types=1);
$root = dirname(__DIR__, 2);
require $root . '/public/vendor/autoload.php';
$twig = new Twig\Environment(new Twig\Loader\ChainLoader([
    new Twig\Loader\ArrayLoader(['layouts/base.twig' => '{% block page_heading %}{% endblock %}{% block content %}{% endblock %}{% block scripts %}{% endblock %}']),
    new Twig\Loader\FilesystemLoader($root . '/App/Views'),
]));
$twig->addFilter(new Twig\TwigFilter('day_pl', static fn($d) => (string) $d));
$twig->addFilter(new Twig\TwigFilter('plural_pl', static fn($n, $one) => $n . ' ' . $one));
echo $twig->render('shipping/wizard.twig', ['root' => '', 'dates' => [['date' => '2026-12-15', 'clients' => 3, 'pallets' => 3]], 'selected_date' => '', 'requested_date' => '',
    'carriers' => [['id' => 1, 'name' => 'Transport Test']], 'replacements' => [], 'complaint_dates' => ['2026-12-15']]);
