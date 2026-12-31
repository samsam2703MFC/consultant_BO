<?php $this->view("page_components/header"); ?>
<?php
// Wysyłka → sklep (ProductionApp) : nouvel envoi possible pour une commande « W transporcie » d'un client intégré, avec WDT
// (ou facture) et une référence franchise, tant que la boutique n'a pas commencé la réception.
$canResend = static fn(array $row): bool => (int) $row['status'] === \App\Domain\Client\Order\CustomerOrderStatus::IN_TRANSIT
    && (int) ($row['integrated_customer'] ?? 0) === 1 && trim((string) ($row['reference'] ?? '')) !== '' && (!empty($row['id_wdt']) || !empty($row['id_invoice']))
    && empty($row['franchise_receipt_locked']) && empty($row['franchise_delivered_at'])
    && !in_array($row['franchise_status'] ?? null, ['CANCELLED', 'DELIVERED', 'ARCHIVED'], true);
// Zakończone, zanim sklep dostał pierwsze powiadomienie (np. brak klucza sklepu przy wysyłce) : można je jeszcze wysłać, status się nie zmienia.
$canNotifyLate = static fn(array $row): bool => (int) $row['status'] === \App\Domain\Client\Order\CustomerOrderStatus::COMPLETED
    && (int) ($row['integrated_customer'] ?? 0) === 1 && trim((string) ($row['reference'] ?? '')) !== '' && !empty($row['id_wdt'])
    && empty($row['shipment_key']) && empty($row['shipment_revision']) && empty($row['shipment_sync_status']) && empty($row['franchise_receipt_locked']) && empty($row['franchise_delivered_at']);
// Retour « Oczekujące » : ni WDT, ni facture de livraison, ni avis à la boutique (le serveur revérifie, OrderFulfilmentService::restore).
$canRestore = static fn(array $row): bool => in_array((int) $row['status'], [\App\Domain\Client\Order\CustomerOrderStatus::ARCHIVED, \App\Domain\Client\Order\CustomerOrderStatus::IN_TRANSIT], true)
    && empty($row['id_wdt']) && empty($row['id_invoice']) && empty($row['shipment_key']) && empty($row['shipment_sync_status']) && empty($row['franchise_delivered_at']);
$syncLabels = ['pending' => 'oczekuje', 'processing' => 'w trakcie', 'sent' => 'potwierdzona', 'failed' => 'błąd — ponów po sprawdzeniu'];
// E-mail z WZ (klient spoza sieci, ProductionApp « shipment_mail_status ») : stan wiadomości shipment_notice tego WDT.
$mailLabels = \App\Services\Client\Order\ShipmentMailService::STATUS_LABELS;
// Statut lu chez la boutique (Bin/shipments_retry.php --statuses) : réception par palette d'une livraison groupée et notes.
$shipmentLabels = $shipmentLabels ?? \App\Domain\Client\Order\CustomerOrderStatus::FRANCHISE;
$receiptLabels = ['IN_TRANSIT' => 'W transporcie', 'PARTIALLY_RECEIVED' => 'Przyjęto część dostawy',
    'RECEIVED' => 'Przyjęto dostawę', 'RECEIVED_WITH_ISSUES' => 'Przyjęto z uwagami'];
$noteLabels = ['MISSING' => 'Brak palety', 'MISSING_RESOLVED' => 'Wyjaśniono brak palety', 'EXTRA' => 'Nadwyżka',
    'DIFFERENCE' => 'Różnica', 'NOTE' => 'Uwaga'];
$escape = static fn($value): string => htmlspecialchars((string) ($value ?? '—'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$dateTime = static fn($value): string => $value && strtotime((string) $value) !== false ? date('d.m.Y H:i', strtotime((string) $value)) : '—';
$deliveryOf = static function (array $row): ?array {
    $d = json_decode((string) ($row['delivery_json'] ?? ''), true);
    return is_array($d) && isset($d['received'], $d['total']) ? $d : null;
};
// Réclamations de livraison de la boutique (palette manquante, différence), par clé de livraison : à côté des palettes.
$deliveryClaims = $deliveryClaims ?? [];
$claimStatus = ['NEW' => 'Nowa', 'IN_REVIEW' => 'W weryfikacji', 'ACCEPTED' => 'Przyjęta', 'REJECTED' => 'Odrzucona'];
$claimUrl = static fn(string $key, int $id): string => ROOT . '/franchise-complaints?shipment=' . rawurlencode($key) . '#complaint-' . $id;
$baseParams = array_filter($filters, static fn($value, $key) => !in_array($key, ['sort', 'direction'], true) && $value !== '', ARRAY_FILTER_USE_BOTH);
$sortUrl = static function (string $column) use ($baseParams, $filters): string {
    $direction = ($filters['sort'] ?? '') === $column && ($filters['direction'] ?? 'desc') === 'asc' ? 'desc' : 'asc';
    return ROOT . '/client-orders/archive?' . http_build_query(array_merge($baseParams, ['sort' => $column, 'direction' => $direction]));
};
$sortIcon = static function (string $column) use ($filters): string {
    if (($filters['sort'] ?? '') !== $column) return 'bi-arrow-down-up text-muted';
    return ($filters['direction'] ?? 'desc') === 'asc' ? 'bi-sort-up' : 'bi-sort-down';
};
?>
<div class="page-heading">
    <div class="page-title"><div class="row align-items-center"><div class="col-12 col-md-6 order-md-1 order-last"><h3 class="mb-0">Archiwum zamówień</h3><p class="text-subtitle text-muted mb-0">Zrealizowane, wysłane i zarchiwizowane zamówienia klientów</p></div><div class="col-12 col-md-6 order-md-2 order-first"><nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="<?= ROOT ?>">Dashboard</a></li><li class="breadcrumb-item"><a href="<?= ROOT ?>/client-orders">Zamówienia</a></li><li class="breadcrumb-item active">Archiwum</li></ol></nav></div></div></div>
    <section class="section"><div class="card">
        <div class="card-header d-flex flex-wrap align-items-center gap-2 justify-content-between"><h4 class="card-title mb-0"><i class="bi bi-archive me-2 text-primary"></i>Archiwalne zamówienia</h4><a href="<?= ROOT ?>/client-orders" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Bieżące zamówienia</a></div>
        <div class="card-body border-bottom pb-2"><p class="small text-muted mb-0"><i class="bi bi-shop me-1"></i>Statusy ze sklepów franczyzy : odczyt co godzinę, do <?= (int) ($shipmentLimit ?? 100) ?> ostatnich otwartych dostaw i dostaw z niewyjaśnionym brakiem palety. Ostatni odczyt : <strong><?= !empty($lastStatusCheck) ? $dateTime($lastStatusCheck) : 'brak' ?></strong>.</p>
            <?php foreach ($shipmentRuns ?? [] as $run): ?><p class="small mb-0 <?= $run['ok'] ? 'text-muted' : 'text-danger' ?>"><i class="bi <?= $run['ok'] ? 'bi-check2' : 'bi-exclamation-triangle' ?> me-1"></i><?= $escape($run['label']) ?> : ostatni przebieg <?= $dateTime($run['at']) ?>, <?= $escape($run['result']) ?><?= $run['counters'] !== '' ? ' (' . $escape($run['counters']) . ')' : '' ?>.<?php if (!$run['ok']): ?> Ostatni bez błędów : <?= $dateTime($run['last_success']) ?>. Szczegóły w <a href="<?= ROOT ?>/communication/outbox">Stanie wysyłek</a>.<?php endif; ?></p><?php endforeach; ?>
        </div>
        <?php if (!empty($filters['shipment'])): ?><div class="card-body border-bottom pb-2"><div class="at-chips"><a class="at-chip is-used" href="<?= ROOT ?>/client-orders/archive"><i class="bi bi-x"></i> Dostawa : <?= $escape($filters['shipment']) ?></a></div></div><?php endif; ?>
        <div class="card-body border-bottom"><form method="GET" class="row gy-2 gx-3 align-items-end">
            <input type="hidden" name="sort" value="<?= htmlspecialchars($filters['sort']) ?>"><input type="hidden" name="direction" value="<?= htmlspecialchars($filters['direction']) ?>">
            <div class="col-12 col-md-3"><label class="form-label small" for="client_id">Klient</label><select class="form-select" id="client_id" name="client_id"><option value="">Wszyscy klienci</option><?php foreach ($clients as $client): ?><option value="<?= (int) $client['id'] ?>" <?= (string) $filters['client_id'] === (string) $client['id'] ? 'selected' : '' ?>><?= htmlspecialchars($client['company']) ?></option><?php endforeach; ?></select></div>
            <div class="col-6 col-md-2"><label class="form-label small" for="date_from">Wysyłka od</label><input class="form-control" id="date_from" type="date" name="date_from" value="<?= htmlspecialchars($filters['date_from']) ?>"></div><div class="col-6 col-md-2"><label class="form-label small" for="date_to">Wysyłka do</label><input class="form-control" id="date_to" type="date" name="date_to" value="<?= htmlspecialchars($filters['date_to']) ?>"></div>
            <div class="col-12 col-md-2"><label class="form-label small" for="document">Dokument</label><select class="form-select" id="document" name="document"><option value="">Wszystkie</option><option value="proforma" <?= $filters['document'] === 'proforma' ? 'selected' : '' ?>>Z proformą</option><option value="wdt" <?= $filters['document'] === 'wdt' ? 'selected' : '' ?>>Z WDT</option><option value="invoice" <?= $filters['document'] === 'invoice' ? 'selected' : '' ?>>Ze zwykłą fakturą</option><option value="none" <?= $filters['document'] === 'none' ? 'selected' : '' ?>>Bez dokumentu</option></select></div><div class="col-12 col-md-3 d-flex flex-wrap gap-2"><button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i>Filtruj</button><a class="btn btn-light" href="<?= ROOT ?>/client-orders/archive">Wyczyść</a></div>
        </form></div>
        <div class="at-table-pad"><div class="table-responsive"><table class="table table-hover align-middle mb-0" data-at-table data-at-table-size="50"><thead class="table-light"><tr>
            <th class="ps-3"><a class="text-reset text-decoration-none" href="<?= $sortUrl('client') ?>">Klient <i class="bi <?= $sortIcon('client') ?>"></i></a></th><th><a class="text-reset text-decoration-none" href="<?= $sortUrl('description') ?>">Opis / referencja <i class="bi <?= $sortIcon('description') ?>"></i></a></th><th><a class="text-reset text-decoration-none" href="<?= $sortUrl('order_date') ?>">Data zamówienia <i class="bi <?= $sortIcon('order_date') ?>"></i></a></th><th><a class="text-reset text-decoration-none" href="<?= $sortUrl('shipping_date') ?>">Wysyłka <i class="bi <?= $sortIcon('shipping_date') ?>"></i></a></th><th class="text-end"><a class="text-reset text-decoration-none" href="<?= $sortUrl('weight') ?>">Waga <i class="bi <?= $sortIcon('weight') ?>"></i></a></th><th><a class="text-reset text-decoration-none" href="<?= $sortUrl('status') ?>">Status <i class="bi <?= $sortIcon('status') ?>"></i></a></th><th class="text-center pe-3">Powiązane dokumenty</th>
        </tr></thead><tbody>
        <?php if (!empty($groups)): foreach ($groups as $index => $group): $first = $group['orders'][0]; $collapseId = 'wdt-group-' . $index; ?>
            <?php $shipmentKey = (string) ($first['shipment_key'] ?? ''); $claims = $shipmentKey !== '' ? ($deliveryClaims[$shipmentKey] ?? []) : [];
                $claimIds = array_column($claims, 'id', 'complaint_key'); ?>
            <tr class="table-secondary"<?= $shipmentKey !== '' ? ' id="shipment-' . $escape($shipmentKey) . '"' : '' ?>><td colspan="7" class="ps-3"><div class="d-flex align-items-center justify-content-between gap-2"><button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target=".<?= $collapseId ?>"><i class="bi bi-chevron-expand me-1"></i><?= !empty($group['wdt_id']) ? 'Wysyłka WDT #' . (int) $group['wdt_id'] : (!empty($first['id_invoice']) ? 'Dostawa z fakturą ' . $escape($first['invoice_number'] ?? '#' . (int) $first['id_invoice']) : 'Zamówienie bez WDT') ?></button><span class="small text-muted"><?= count($group['orders']) ?> <?= count($group['orders']) === 1 ? 'zamówienie' : 'zamówienia' ?> · <?= number_format($group['weight'], 2, ',', ' ') ?> kg</span><?php if (!empty($group['wdt_id'])): ?><a class="btn btn-outline-danger btn-sm" target="_blank" href="<?= ROOT ?>/ajax/wdt-documents/<?= (int) $group['wdt_id'] ?>/document"><i class="bi bi-file-earmark-pdf me-1"></i>WDT</a><?php elseif (!empty($first['id_invoice'])): ?><a class="btn btn-outline-danger btn-sm" target="_blank" href="<?= ROOT ?>/ajax/invoice-documents/<?= (int) $first['id_invoice'] ?>/document"><i class="bi bi-file-earmark-pdf me-1"></i>Faktura</a><?php endif; ?><?php if (!empty($first['shipment_key']) && $canResend($first)): ?><button type="button" class="btn btn-outline-primary btn-sm" data-resend-wdt="<?= (int) $first['id'] ?>" title="Jedna dostawa dla wszystkich zamówień tego dokumentu : sklep dostaje nową wersję z aktualnymi pozycjami dokumentu"><i class="bi bi-arrow-repeat me-1"></i>Wyślij ponownie całą dostawę</button><?php endif; ?></div>
            <?php $delivery = $deliveryOf($first); if ($delivery): ?>
                <div class="d-flex flex-wrap align-items-center gap-2 mt-2"><span class="at-pill<?= in_array($delivery['status'] ?? '', ['RECEIVED', 'RECEIVED_WITH_ISSUES'], true) ? ' at-pill-ok' : '' ?>"><?= $escape($receiptLabels[$delivery['status'] ?? ''] ?? 'Status dostawy') ?> · <?= !empty($first['id_invoice']) ? 'dostawa bez palet' : 'palety' ?> <?= (int) $delivery['received'] ?> / <?= (int) $delivery['total'] ?> · <?= $dateTime($delivery['updated_at'] ?? null) ?></span><?php if (!empty($delivery['locked'])): ?><span class="small text-muted">Po rozpoczęciu przyjęcia edycja i ponowienie wysyłki są zablokowane.</span><?php endif; ?></div>
                <?php if (!empty($delivery['notes']) && is_array($delivery['notes'])): ?>
                    <details class="mt-2"><summary class="small">Różnice i uwagi sklepu (<?= count($delivery['notes']) ?>)</summary>
                        <div class="table-responsive"><table class="table table-sm mb-0" aria-label="Różnice w dostawie i uwagi sklepu"><thead><tr>
                            <th scope="col">Paleta</th><th scope="col">Produkt</th><th scope="col" class="text-end"><?= !empty($first['id_invoice']) ? 'Faktura' : 'WDT' ?> [kart.]</th><th scope="col" class="text-end">Przyjęto [kart.]</th><th scope="col" class="text-end">Uszkodzone [kart.]</th><th scope="col">Uwagi</th><th scope="col">Data i pracownik</th>
                        </tr></thead><tbody>
                        <?php foreach ($delivery['notes'] as $entry): if (!is_array($entry)) continue; ?>
                            <tr><td><?= !empty($first['id_invoice']) ? 'Bez palet' : $escape($entry['pallet_id'] ?? null) ?></td>
                                <td><?= $escape($entry['name'] ?? null) ?><?php if (!empty($entry['sku'])): ?> · <?= $escape($entry['sku']) ?><?php endif; ?></td>
                                <td class="text-end"><?= $escape($entry['expected'] ?? null) ?></td><td class="text-end"><?= $escape($entry['actual'] ?? null) ?></td><td class="text-end"><?= $escape($entry['damaged'] ?? null) ?></td>
                                <td><strong><?= $escape($noteLabels[$entry['kind'] ?? ''] ?? 'Uwaga') ?></strong> <?= $escape($entry['note'] ?? '') ?><?php if (!empty($entry['excluded_unmapped'])): ?><div>Pominięto produkt bez powiązania.</div><?php endif; ?><?php if (!empty($entry['complaint_key'])): ?><div>Reklamacja <?php if (isset($claimIds[$entry['complaint_key']])): ?><a href="<?= $claimUrl($shipmentKey, (int) $claimIds[$entry['complaint_key']]) ?>"><?= $escape($entry['complaint_key']) ?></a><?php else: ?><?= $escape($entry['complaint_key']) ?><?php endif; ?></div><?php endif; ?></td>
                                <td><?= $dateTime($entry['received_at'] ?? null) ?><br><?= $escape($entry['employee'] ?? null) ?></td></tr>
                        <?php endforeach; ?>
                        </tbody></table></div>
                    </details>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($claims): ?>
                <div class="d-flex flex-wrap align-items-center gap-2 mt-2" data-delivery-claims><span class="small text-muted"><i class="bi bi-exclamation-triangle me-1"></i>Reklamacje dostawy (<?= count($claims) ?>) :</span>
                <?php foreach ($claims as $claim): ?>
                    <a class="at-pill<?= !empty($claim['delivery_withdrawn_at']) ? ' at-pill-muted' : ($claim['acceptance_status'] === 'ACCEPTED' ? ' at-pill-ok' : (in_array($claim['acceptance_status'], ['NEW', 'IN_REVIEW'], true) ? ' at-pill-warn' : '')) ?> text-decoration-none" href="<?= $claimUrl($shipmentKey, (int) $claim['id']) ?>"><?= $claim['delivery_pallet_id'] === 'loose' ? 'Bez palet' : 'Paleta ' . $escape($claim['delivery_pallet_id']) ?> · <?= $escape(\App\Core\Helpers\ComplaintReasonTranslator::translate($claim['complaint_reason'])) ?> · <?= !empty($claim['delivery_withdrawn_at']) ? 'wycofana przez sklep' : $escape($claimStatus[$claim['acceptance_status']] ?? $claim['acceptance_status']) ?></a>
                <?php endforeach; ?></div>
            <?php endif; ?></td></tr>
            <?php foreach ($group['orders'] as $order): ?><tr class="collapse show <?= $collapseId ?>"><td class="ps-3 fw-semibold"><?= htmlspecialchars($order['company']) ?></td><td><div><?= htmlspecialchars($order['order_description'] ?? '') ?></div><?php if (!empty($order['reference'])): ?><small class="text-muted">Ref.: <?= htmlspecialchars($order['reference']) ?></small><?php endif; ?></td><td class="text-nowrap small"><?= htmlspecialchars($order['create_date']) ?><br><?= htmlspecialchars($order['create_order_time']) ?></td><td class="text-nowrap"><i class="bi bi-truck me-1 text-primary"></i><?= htmlspecialchars($order['expected_shipping_date']) ?></td><td class="text-end text-nowrap"><?= $order['total_sum_kg'] ?? 0 ?> kg</td><td><span class="badge <?= in_array((int) $order['status'], [2, 6], true) ? 'bg-success' : ((int) $order['status'] === 5 ? 'bg-secondary' : 'bg-info text-dark') ?>"><?= htmlspecialchars($order['status_name']) ?></span><?php if (!empty($order['franchisee_uid'])): $remote = $order['franchise_status'] ?? (!empty($order['franchise_delivered_at']) ? 'DELIVERED' : null); ?><div class="small text-muted"><?php if ($remote !== null): ?>Sklep : <?= $escape($shipmentLabels[$remote] ?? $remote) ?> · <?= $dateTime($remote === 'DELIVERED' ? ($order['franchise_delivered_at'] ?? $order['franchise_status_at']) : $order['franchise_status_at']) ?><?php else: ?>Sklep : brak potwierdzenia statusu<?php endif; ?><?php if (!empty($order['franchise_checked_at'])): ?> · odczyt <?= $dateTime($order['franchise_checked_at']) ?><?php endif; ?></div><?php endif; ?><?php if (!empty($order['shipment_mail_status'])): ?><div class="small text-muted">E-mail z WZ : <?= $escape($mailLabels[$order['shipment_mail_status']] ?? $order['shipment_mail_status']) ?></div><?php endif; ?><?php if ((int) ($order['integrated_customer'] ?? 0) === 1): ?><div class="small text-muted">Wysyłka danych : <?= htmlspecialchars($syncLabels[$order['shipment_sync_status'] ?? ''] ?? 'brak') ?><?php if (($order['shipment_sync_status'] ?? '') === 'failed' && !empty($order['shipment_sync_error'])): ?> (<?= htmlspecialchars($order['shipment_sync_error']) ?>)<?php endif; ?><?php if ((int) ($order['shipment_revision'] ?? 0) > 0): ?> · wersja <?= (int) $order['shipment_revision'] ?><?php endif; ?></div><?php if (!empty($order['franchise_receipt_locked']) || !empty($order['franchise_delivered_at'])): ?><div class="small text-muted">Sklep rozpoczął przyjęcie : edycja i ponowienie zablokowane.</div><?php endif; ?><?php if (empty($order['shipment_key']) && $canResend($order)): ?><button type="button" class="btn btn-sm btn-outline-primary mt-1" data-resend-wdt="<?= (int) $order['id'] ?>"><i class="bi bi-arrow-repeat me-1"></i><?= empty($order['shipment_sync_status']) ? 'Wyślij dane z WDT' : 'Wyślij ponownie dane z WDT' ?></button><?php elseif ($canNotifyLate($order)): ?><button type="button" class="btn btn-sm btn-outline-primary mt-1" data-resend-wdt="<?= (int) $order['id'] ?>" title="Sklep nie dostał jeszcze danych tej dostawy"><i class="bi bi-send me-1"></i>Wyślij dane z WDT</button><?php endif; ?><?php endif; ?></td><td class="text-center pe-3"><?php if (!empty($order['id_proforma'])): ?><a class="btn btn-outline-info btn-sm" target="_blank" href="<?= ROOT ?>/ajax/proforma-documents/<?= (int) $order['id_proforma'] ?>/document"><i class="bi bi-file-earmark-text me-1"></i>Proforma</a><?php else: ?><span class="text-muted small">Brak proformy</span><?php endif; ?><a class="btn btn-outline-secondary btn-sm ms-1" href="<?= ROOT ?>/client-orders/<?= (int) $order['id'] ?>/edit">Szczegóły</a><?php if ($canRestore($order) && (int) $order['status'] === \App\Domain\Client\Order\CustomerOrderStatus::IN_TRANSIT): ?><button type="button" class="btn btn-outline-success btn-sm ms-1" data-complete-order="<?= (int) $order['id'] ?>" data-at-confirm="Potwierdzić, że klient dostał zamówienie #<?= (int) $order['id'] ?>?" data-at-confirm-ok="Tak, dostarczone"><i class="bi bi-check-lg me-1"></i>Dostarczone</button><?php endif; ?><?php if ($canRestore($order)): ?><button type="button" class="btn btn-outline-primary btn-sm ms-1" data-restore-order="<?= (int) $order['id'] ?>" data-at-confirm="Przywrócić zamówienie #<?= (int) $order['id'] ?> do realizacji? Wróci do oczekujących, a anulowana proforma zostanie zastąpiona nową." data-at-confirm-ok="Tak, przywróć"><i class="bi bi-arrow-counterclockwise me-1"></i>Przywróć do realizacji</button><?php endif; ?><?php if ((int) $order['status'] === 1 && !empty($order['id_wdt']) && (int) ($order['integrated_customer'] ?? 0) === 1): ?><button type="button" class="btn btn-outline-primary btn-sm ms-1" data-notify-shop="<?= (int) $order['id'] ?>" title="WDT wystawiona przed automatycznym statusem : wszystkie zamówienia tego WDT jako wysłane, jedna dostawa do sklepu (kolejka)"><i class="bi bi-shop me-1"></i>Powiadom sklep</button><?php endif; ?></td></tr><?php endforeach; ?>
        <?php endforeach; else: ?><tr><td colspan="7" class="text-center text-muted py-5"><i class="bi bi-inbox fs-1 d-block mb-2 opacity-25"></i>Brak zamówień spełniających kryteria.</td></tr><?php endif; ?></tbody></table></div></div>
    </div></section>
</div>
<?php $this->view("page_components/footer"); ?>
<script>
// Zamówienia z WDT jeszcze « Oczekujące » (sprzed Wyślij dzień z automatycznym statusem) : cały WDT wysłany, jedna dostawa do sklepu w kolejce.
document.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-notify-shop]');
    if (!b || !confirm('Oznaczyć zamówienia tego WDT jako wysłane i powiadomić sklep klienta? Sklep dostaje cały WDT jako jedną dostawę (kolejka, Stan wysyłek).')) return;
    b.disabled = true;
    const id = b.dataset.notifyShop;
    const res = await api(`/ajax/client-orders/${id}/notify-integrated`, { method: 'PATCH', data: { id_order: +id, status: 3 } });
    showSnack(res.ok, res.error || res.message, 'Powiadomienie sklepu w kolejce (Stan wysyłek).');
    if (res.ok) setTimeout(() => location.reload(), 1200); else b.disabled = false;
});
// « Dostarczone » i « Przywróć do realizacji » : potwierdzenie przez data-at-confirm.
document.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-restore-order], [data-complete-order]');
    if (!b || e.defaultPrevented) return;
    b.disabled = true;
    try {
        const res = await api(b.dataset.completeOrder ? `/ajax/client-orders/${b.dataset.completeOrder}/delivered` : `/ajax/client-orders/${b.dataset.restoreOrder}/restore`, { method: 'POST' });
        showSnack(res.ok, res.message || 'Nie zmieniono zamówienia. Odśwież stronę i spróbuj ponownie.', res.message);
        if (res.ok) setTimeout(() => location.reload(), 1200); else b.disabled = false;
    } catch (err) {
        showSnack(false, 'Brak połączenia z serwerem. Spróbuj ponownie.');
        b.disabled = false;
    }
});
// « Wyślij ponownie dane z WDT » : nowa wersja całej dostawy z aktualnymi pozycjami dokumentu (bez nowej faktury, bez powiadomienia e-mail).
document.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-resend-wdt]');
    if (!b || !confirm('Wysłać ponownie dane dostawy? Sklep otrzyma nową wersję całej dostawy z aktualnymi pozycjami dokumentu.')) return;
    b.disabled = true;
    const id = b.dataset.resendWdt;
    try {
        const res = await api(`/ajax/client-orders/${id}/notify-integrated`, { method: 'PATCH', data: { id_order: +id } });
        showSnack(res.ok, res.error || res.message || 'Nie zapisano wysyłki. Sprawdź status przyjęcia dostawy i dokument.', res.message || 'Dane dostawy zapisano do kolejki.');
        if (res.ok) setTimeout(() => location.reload(), 1200); else b.disabled = false;
    } catch (err) {
        showSnack(false, 'Nie zapisano wysyłki.');
        b.disabled = false;
    }
});
</script>