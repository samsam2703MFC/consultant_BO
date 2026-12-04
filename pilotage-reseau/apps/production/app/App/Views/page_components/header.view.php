<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? $pageTitle : "Production · L'Atelier"?></title>

    <link rel="stylesheet" href="<?=ROOT?>/assets/css/bootstrap.css">
    <link rel="stylesheet" href="<?=ROOT?>/assets/vendors/perfect-scrollbar/perfect-scrollbar.css">
    <link rel="stylesheet" href="<?=ROOT?>/assets/vendors/bootstrap-icons/bootstrap-icons.css?v=1.11.3">
    <link rel="stylesheet" href="<?=ROOT?>/assets/css/app.css">
    <link rel="icon" href="<?=ROOT?>/assets/images/atelier-logo.png" type="image/png">
    <link rel="stylesheet" href="<?=ROOT?>/assets/css/snackbarStyle.css">
    <link rel="stylesheet" href="<?=ROOT?>/assets/vendors/dripicons/webfont.css">
    <link rel="stylesheet" href="<?=ROOT?>/assets/css/pages/dripicons.css">
    <link rel="stylesheet" href="<?=ROOT?>/assets/vendors/choices.js/choices.min.css" />
    <link rel="stylesheet" href="<?=ROOT?>/assets/css/custom.css">

    <link rel="stylesheet" type="text/css" href="<?=ROOT?>/assets/css/tree_graph/ECOTree.css">
    <link rel="stylesheet" href="<?=ROOT?>/assets/css/atelier.css?v=<?= \App\Core\Twig\AppExtension::assetVersion() ?>">
    <link rel="stylesheet" href="<?=ROOT?>/assets/css/ds.css?v=<?= \App\Core\Twig\AppExtension::assetVersion() ?>">
    <link rel="stylesheet" href="<?=ROOT?>/assets/css/webshop-ds.css?v=<?= \App\Core\Twig\AppExtension::assetVersion() ?>">
    <script src="<?=ROOT?>/assets/js/atelier.js" defer></script>
    <script src="<?=ROOT?>/assets/js/atelier-table.js" defer></script>
    <script src="<?=ROOT?>/assets/js/activity.js?v=<?= \App\Core\Twig\AppExtension::assetVersion() ?>" data-root="<?=ROOT?>" defer></script>

    <script src="<?=ROOT?>/assets/js/functions.js" type="text/javascript"></script>
    <script src="<?=ROOT?>/assets/js/tree_graph/ECOTree.js" type="text/javascript" ></script>

    <style>v\:*{ behavior:url(#default#VML);}</style>

    <script>
        window.API_BASE_URL = `<?=ROOT?>`; // baza = /minierp/
    </script>
    <script src="<?=ROOT?>/assets/js/net.js"></script>
    <?php /* [457] Touche Entrée (plus de blocage global, D-38) et message bref (showSnack, D-40) : même script que base.twig. */ ?>
    <script src="<?=ROOT?>/assets/js/at-layout.js?v=<?= \App\Core\Twig\AppExtension::assetVersion() ?>"></script>

    <?php
    if (function_exists('customPageHeader')){
        customPageHeader();
    }?>
</head>
<body>
<div id="app">

    <?php $this->view("page_components/sidebar"); ?>



    <div id="main" class='layout-navbar'>
        <header class='mb-3'>
            <?php $this->view("page_components/navbar"); ?>
        </header>
        <?php /* [337] Pilne : tylko na stronie Dzisiaj i zadania. */ ?>
        <div id="main-content">
            <?= \App\Core\Web\PageTabs::html(ROOT) ?>
            <?php /* [457] D-29 : titre de page en h1 (footer.view.php convertit le premier h3 du bloc page-title). */ ob_start(); ?>
