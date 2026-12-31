<?php
/**
 * Pasek « Pobieranie ze sklepów » : ostatnie pobranie zamówień albo reklamacji (przycisk lub zadanie co 5 minut), ostatnie w pełni
 * udane i sklepy z problemem. Dane : …/synchronization-status (SynchronizationStatusService), odświeżane przez synchronization-status.js.
 * Użycie : $this->view('page_components/synchronization_status', ['sync_kind' => 'orders' | 'complaints', 'collector' => $collector]).
 * collector : czy ten ERP pobiera zamówienia (App\Core\ShopCollector::status).
 */
[$syncLabel, $syncPath, $syncItem] = ($sync_kind ?? 'orders') === 'complaints'
    ? ['Pobieranie reklamacji ze sklepów', '/ajax/franchise-complaints/synchronization-status', 'reklamacja']
    : ['Pobieranie zamówień ze sklepów', '/ajax/client-orders/synchronization-status', 'zamówienie'];
$h = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<?php if (!empty($collector) && !$collector['on']): ?>
<div class="at-note at-note-warn mx-3" role="status" data-collector="off"><i class="bi bi-cloud-slash" aria-hidden="true"></i><strong><?= $h($collector['text']) ?></strong> <?= $h($collector['note']) ?></div>
<?php endif; ?>
<div class="at-note at-sync mx-3" role="status" aria-live="polite" data-synchronization-status="<?= $h(ROOT . $syncPath) ?>"
     data-clients-url="<?= $h(ROOT . '/clients') ?>" data-item="<?= $h($syncItem) ?>">
    <i class="bi bi-arrow-repeat" aria-hidden="true"></i><strong><?= $h($syncLabel) ?></strong> <span data-sync-latest>— odczytywanie historii…</span>
    <span class="text-muted" data-sync-success></span>
    <div class="text-muted" data-sync-counts></div>
    <?php if (!empty($collector['on'])): ?><div class="text-muted" data-collector="on"><?= $h($collector['text']) ?> <?= $h($collector['note']) ?></div><?php endif; ?>
    <details data-sync-details hidden>
        <summary>Co się nie udało</summary>
        <ul data-sync-errors></ul>
        <div class="text-muted" data-sync-error-note></div>
        <?php if (\App\Core\Web\PageAccess::visible('/communication/outbox')): ?>
            <a href="<?= $h(ROOT . '/communication/outbox?source=shops') ?>">Wszystkie nierozwiązane problemy sklepów (Stan wysyłek)</a>
        <?php endif; ?>
    </details>
</div>
<script src="<?= $h(ROOT) ?>/assets/js/synchronization-status.js?v=<?= \App\Core\Twig\AppExtension::assetVersion() ?>" defer></script>
