<?php
use App\Core\Helpers\ComplaintReasonTranslator;
$this->view("page_components/header");

$compensationLabels = [
    'REFUND'      => 'Zwrot pieniędzy',
    'REPLACEMENT' => 'Wymiana produktu',
    'CREDIT'      => 'Kredyt na konto',
];
// Réclamation de livraison (réception des palettes chez la boutique) : palette du WDT ou livraison sur facture (« loose »).
$palletLabel = static fn(?string $p): string => $p === 'loose' ? 'bez palet (faktura)' : 'paleta ' . (string) $p;
$archiveUrl = static fn(string $key): string => ROOT . '/client-orders/archive?shipment=' . rawurlencode($key) . '#shipment-' . rawurlencode($key);
$statusCounts = array_count_values(array_map(fn($c) => $c['acceptance_status'] ?: 'NEW', $complaints ?? []));
$nextShipping = $next_shipping ?? [];
$complaintDate = static function (mixed $v): ?\DateTimeImmutable {
    if (!is_string($v) || $v === '' || str_starts_with($v, '0000-00-00')) return null;
    try { return new \DateTimeImmutable($v); } catch (\Exception) { return null; }
};
$showDate = static fn(?\DateTimeImmutable $d): string => $d ? $d->format('d.m.Y H:i') : '—';
$dateKinds = ['received' => 'wpłynięcia do ERP', 'reported' => 'zgłoszenia w sklepie', 'decided' => 'decyzji'];
?>

<div class="page-heading">
    <div class="page-title">
        <div class="row">
            <div class="col-12 col-md-6 order-md-1 order-last">
                <h3>Reklamacje</h3>
                <p class="text-subtitle text-muted">Panel obsługi reklamacji z sieci franczyzowej.</p>
            </div>
            <div class="col-12 col-md-6 order-md-2 order-first">
                <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?= $root ?? '#' ?>">Dashboard</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Reklamacje</li>
                    </ol>
                </nav>
            </div>
        </div>
    </div>

    <section class="section">
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div>
                    <h4 class="card-title mb-0">Przegląd reklamacji</h4>
                    <small class="text-muted">Uznaj, przekaż do weryfikacji albo odrzuć z uzasadnieniem — decyzja trafia do systemu franczyzy.</small>
                </div>

                <div class="d-flex gap-2 align-items-center">
                    <?php if (!empty($chart)): ?>
                    <!-- [243] Lista / Wykres (oś czasu wszystkich reklamacji, makieta 16) -->
                    <div class="rk-seg" role="group" aria-label="Widok reklamacji">
                        <button type="button" data-rk-view="list" class="on" aria-pressed="true"><i class="bi bi-list-ul"></i> Lista</button>
                        <button type="button" data-rk-view="chart" aria-pressed="false"><i class="bi bi-bar-chart-line"></i> Wykres</button>
                    </div>
                    <?php endif; ?>
                    <button class="btn btn-outline-secondary" onclick="getNewComplaints()">
                        <i class="bi bi-cloud-download"></i> Pobierz nowe
                    </button>
                    <?php /* Decyzja dla reklamacji spoza ERP (29.11.2026) : une réclamation du panel jamais reçue ici, décidée par sa clé. */ ?>
                    <button class="btn btn-outline-secondary" type="button" onclick="externalDecision()" title="Reklamacja widoczna w sklepie, której nie ma w ERP : decyzja po kluczu CMP-…">
                        <i class="bi bi-key"></i> Decyzja spoza ERP
                    </button>
                </div>
            </div>

            <?php $this->view('page_components/synchronization_status', ['sync_kind' => 'complaints', 'collector' => $collector ?? null]); ?>
            <div class="card-body">

                <?php if (!empty($errors)): ?>
                    <div class="row">
                        <div class="col-12 col-lg-8 mx-auto">
                            <div class="alert alert-danger text-center">
                                <?= implode("<br>", $errors) ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <div id="rk-list">
                <?php if (!empty($client_filter)): ?>
                    <div class="at-chips mb-2"><a class="at-chip is-used" href="<?= ROOT ?>/franchise-complaints"><i class="bi bi-x"></i> Klient : <?= htmlspecialchars((string) $client_filter['name']) ?></a></div>
                <?php endif; ?>
                <?php if (!empty($shipment_filter)): ?>
                    <div class="at-chips mb-2" data-shipment-filter><a class="at-chip is-used" href="<?= ROOT ?>/franchise-complaints"><i class="bi bi-x"></i> Dostawa : <?= htmlspecialchars((string) ($shipment_filter['document'] ?? $shipment_filter['key'])) ?></a>
                        <a class="at-chip" href="<?= $archiveUrl((string) $shipment_filter['key']) ?>"><i class="bi bi-archive"></i> Palety w archiwum</a></div>
                <?php endif; ?>
                <div class="at-tabs mt-2" id="status-tabs" role="tablist" aria-label="Filtruj po statusie">
                    <?php foreach (['NEW' => 'Nowe', 'IN_REVIEW' => 'W weryfikacji', 'ACCEPTED' => 'Przyjęte', 'REJECTED' => 'Odrzucone', 'ALL' => 'Wszystkie'] as $code => $label): ?>
                        <?php $n = $code === 'ALL' ? count($complaints ?? []) : ($statusCounts[$code] ?? 0); ?>
                        <button type="button" role="tab" data-status="<?= $code ?>" onclick="applyStatusFilter('<?= $code ?>')">
                            <?= $label ?>
                            <span class="at-tab-count<?= in_array($code, ['NEW', 'IN_REVIEW'], true) && $n ? ' at-tab-count-hot' : '' ?>"><?= $n ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>

                <?php if (!empty($complaints)): ?>
                <?php /* Tri et période (repris de l'ERP d'origine) : complaints-filters.js, sur la liste déjà chargée. */ ?>
                <div class="row gy-2 gx-3 align-items-end mt-1" id="complaints-filters" role="group" aria-label="Sortowanie i okres">
                    <div class="col-12 col-md-4 col-xl-3">
                        <label class="form-label small" for="complaints-sort">Sortowanie</label>
                        <select class="form-select form-select-sm" id="complaints-sort" autocomplete="off">
                            <option value="default">Ostatnio pobrane na górze</option>
                            <?php foreach ($dateKinds as $kind => $label): ?>
                                <option value="<?= $kind ?>:asc">Data <?= $label ?> — od najstarszej</option>
                                <option value="<?= $kind ?>:desc">Data <?= $label ?> — od najnowszej</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label small" for="complaints-date-kind">Okres według daty</label>
                        <select class="form-select form-select-sm" id="complaints-date-kind" autocomplete="off">
                            <?php foreach ($dateKinds as $kind => $label): ?>
                                <option value="<?= $kind ?>"><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small" for="complaints-date-from">Od</label>
                        <input type="date" class="form-control form-control-sm" id="complaints-date-from" autocomplete="off" aria-describedby="complaints-date-error">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small" for="complaints-date-to">Do</label>
                        <input type="date" class="form-control form-control-sm" id="complaints-date-to" autocomplete="off" aria-describedby="complaints-date-error">
                    </div>
                    <div class="col-12 col-md-auto">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="complaints-reset"><i class="bi bi-x"></i> Wyczyść filtry</button>
                    </div>
                </div>
                <div class="alert alert-danger mt-3 mb-0" id="complaints-date-error" role="alert" hidden>Data « Od » nie może być późniejsza niż data « Do ».</div>
                <?php endif; ?>

                <hr class="my-4">

                <?php if (empty($complaints)): ?>
                    <div class="alert alert-info mb-0">
                        Brak reklamacji do wyświetlenia.
                    </div>
                <?php else: ?>

                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="text-muted small">
                            Widoczne: <span id="complaints-visible-count" aria-live="polite">0</span> z <?= count($complaints) ?>
                            <span id="complaints-undated" hidden></span>
                        </div>
                    </div>
                    <p class="at-empty" id="complaints-empty" role="status" hidden>Brak reklamacji dla wybranego statusu i okresu.</p>
                    <div class="accordion" id="complaintsAccordion">
                        <?php foreach ($complaints as $idx => $complaint): ?>
                            <?php
                            $cid = (int)($complaint['id'] ?? 0);
                            $complaintType = $complaint['complaint_type'] ?? 'PRODUCT';
                            $isNonProduct = $complaintType === 'NON_PRODUCT';
                            $typeBadgeClass = $isNonProduct ? 'bg-dark' : 'bg-info text-dark';
                            $typeBadgeText = $isNonProduct ? 'Inna reklamacja' : 'Reklamacja produktowa';
                            // Réclamation de livraison : livraison, palette, retrait par la boutique (palette retrouvée).
                            $deliveryKey = (string) ($complaint['delivery_shipment_key'] ?? '');
                            $isDelivery = $deliveryKey !== '';
                            $deliveryPallet = $complaint['delivery_pallet_id'] ?? null;
                            $withdrawnAt = $complaint['delivery_withdrawn_at'] ?? null;
                            if ($isDelivery) $typeBadgeText = 'Reklamacja dostawy';

                            $customerName = $complaint['customer_name'] ?? '-';
                            $reason       = ComplaintReasonTranslator::translate($complaint['complaint_reason'] ?? null);
                            $productName  = $complaint['product_name'] ?? '-';
                            $qty          = $complaint['product_quantity'] ?? '-';
                            // 40.000 z bazy to 40 sztuk — bez zbędnych zer i z przecinkiem dziesiętnym.
                            $fmtQty = fn($v) => is_numeric($v) ? rtrim(rtrim(number_format((float) $v, 3, ',', ' '), '0'), ',') : (string) $v;
                            $comment      = $complaint['client_comment'] ?? '';
                            $incidentAt   = $complaint['acceptance_timestamp'] ?? '-';

                            $attachments  = $complaint['attachments'] ?? [];
                            $hasAtt       = !empty($attachments);

                            $requestedAction   = $complaint['requested_action'] ?? null;
                            $compensationMethod = $complaint['compensation_method'] ?? null;
                            $acceptedQty       = $complaint['accepted_quantity'] ?? null;

                            $invoiceNum  = $complaint['invoice_num'] ?? null;
                            $invoiceDate = $complaint['invoice_date'] ?? null;
                            $wdtId       = $complaint['wdt_id'] ?? null;

                            $requestedActionLabel   = $compensationLabels[$requestedAction]   ?? $requestedAction   ?? '—';
                            $compensationMethodLabel = $compensationLabels[$compensationMethod] ?? $compensationMethod ?? '—';

                            // Jeśli masz już w danych status typu "NEW/IN_REVIEW/REJECTED" itd. – podepnij:
                            $accStatus    = $complaint['acceptance_status'] ?? null;
                            $badgeClass   = 'bg-secondary';
                            $badgeText    = 'Nieznany';

                            if ($accStatus === 'NEW') { $badgeClass = 'bg-primary'; $badgeText = 'Nowa'; }
                            elseif ($accStatus === 'IN_REVIEW') { $badgeClass = 'bg-warning text-dark'; $badgeText = 'W weryfikacji'; }
                            elseif ($accStatus === 'REJECTED') { $badgeClass = 'bg-danger'; $badgeText = 'Odrzucona'; }
                            elseif ($accStatus === 'ACCEPTED') { $badgeClass = 'bg-success'; $badgeText = 'Przyjęta'; }

                            $shortComment = mb_strlen($comment) > 90 ? (mb_substr($comment, 0, 90) . '…') : $comment;

                            // Ile dni czeka na decyzję: > 7 dni na czerwono, od 3 dni na pomarańczowo.
                            $isOpen = in_array($accStatus ?: 'NEW', ['NEW', 'IN_REVIEW'], true);
                            $waitDays = $isOpen && strtotime((string) $incidentAt) ? (int) floor((time() - strtotime($incidentAt)) / 86400) : null;
                            $waitClass = $waitDays === null ? '' : ($waitDays > 7 ? 'at-pill-danger' : ($waitDays >= 3 ? 'at-pill-warn' : 'at-pill-muted'));

                            $nextShip = $nextShipping[$complaint['id_customer'] ?? 0] ?? null;
                            // Decyzja → sklep (29.11.2026) : ostatnie wysłanie decyzji do systemu franczyzy (n_complaint_shop_sync).
                            $shopSync = $complaint['shop_sync'] ?? null;
                            // Decyzja w kolejce (complaints.shop_queue) : czeka, wstrzymana albo wszystkie próby nieudane.
                            $shopQueue = $complaint['delivery']['state'] ?? null;
                            $shopWaiting = $shopQueue === 'pending';
                            $shopPaused = $shopQueue === 'paused';
                            $shopRefused = $shopSync && !(int) $shopSync['sent'];
                            $shopFailed = !$shopWaiting && !$shopPaused && ($shopRefused || $shopQueue === 'failed');
                            $shopWhen = $shopSync && strtotime((string) $shopSync['attempted_at']) ? date('d.m.Y H:i', strtotime($shopSync['attempted_at'])) : '';
                            $shopReason = $shopRefused ? (string) ($shopSync['message'] ?? '') : 'wysyłka przerwana, szczegóły w « Stan wysyłek »';
                            $shopWaitingText = ($delivery_waiting_text ?? '') . ($shopWaiting && $shopRefused ? ' Ostatnia próba (' . $shopWhen . ') : ' . $shopReason : '');
                            $isDecided = in_array($accStatus, ['ACCEPTED', 'REJECTED'], true);
                            // Date de la décision (migration 314) : inconnue pour une réclamation acceptée avant.
                            $dates = [
                                'received' => $complaintDate($complaint['acceptance_timestamp'] ?? null),
                                'reported' => $complaintDate($complaint['reported_at'] ?? null),
                                'decided'  => $isDecided ? $complaintDate($complaint[$accStatus === 'ACCEPTED' ? 'accepted_at' : 'closed_on'] ?? null) : null,
                            ];
                            $quick = [
                                'id' => $cid,
                                'status' => $accStatus ?: 'NEW',
                                'qty' => (int) ($qty ?: 0),
                                'nonProduct' => $isNonProduct,
                                'requested' => $requestedAction,
                                'product' => $productName,
                                'customer' => $customerName,
                                'nextShip' => $nextShip ? date('d/m/Y', strtotime($nextShip)) : null,
                                'accepted' => $acceptedQty !== null ? (float) $acceptedQty : null,
                                'shopError' => $shopFailed || ($shopWaiting && $shopRefused) ? $shopReason : null,
                            ];
                            ?>

                            <div class="accordion-item mb-2 border rounded-3 complaint-item" id="complaint-<?= $cid ?>"
                                 <?php foreach ($dates as $kind => $date): ?>data-<?= $kind ?>="<?= $date ? $date->format('Y-m-d H:i:s') : '' ?>" <?php endforeach; ?>

                                 data-status="<?= htmlspecialchars($accStatus ?: 'NEW') ?>">
                                <h2 class="accordion-header" id="heading-<?= $cid ?>">
                                    <button class="accordion-button collapsed"
                                            type="button"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#collapse-<?= $cid ?>"
                                            aria-expanded="false"
                                            aria-controls="collapse-<?= $cid ?>">

                                        <div class="w-100">

                                            <!-- Wiersz 1: klient + status + data -->
                                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                                <div class="d-flex align-items-center gap-2">
                                                    <i class="bi bi-person-fill text-muted"></i>
                                                    <span class="fw-semibold fs-6"><?= htmlspecialchars($customerName) ?></span>
                                                    <span class="badge <?= $badgeClass ?>"><?= $badgeText ?></span>
                                                    <span class="badge <?= $typeBadgeClass ?>"><?= $typeBadgeText ?></span>
                                                    <?php if ($waitDays !== null): ?>
                                                        <span class="at-pill <?= $waitClass ?>"><i class="bi bi-clock"></i> czeka <?= $waitDays ?> <?= $waitDays === 1 ? 'dzień' : 'dni' ?></span>
                                                    <?php endif; ?>
                                                    <?php /* [367] Grupa produkcji widziała reklamację (przycisk « Widziane » na tablecie grupy). */ ?>
                                                    <?php if ($accStatus === 'ACCEPTED' && !$isNonProduct): ?>
                                                        <?php if (!empty($complaint['seen_label'])): ?>
                                                            <span class="at-pill at-pill-ok" title="Grupa widziała na tablecie"><i class="bi bi-eye"></i> <?= htmlspecialchars($complaint['seen_label']) ?></span>
                                                        <?php else: ?>
                                                            <span class="at-pill at-pill-warn" title="Grupa produkcji jeszcze nie potwierdziła na tablecie"><i class="bi bi-eye-slash"></i> grupa nie widziała</span>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                    <?php if ($shopFailed): ?>
                                                        <span class="at-pill at-pill-danger" title="<?= htmlspecialchars(($shopRefused ? 'Wysłano ' . $shopWhen . ' — ' : '') . $shopReason) ?>"><i class="bi bi-exclamation-triangle"></i> sklep nie przyjął decyzji</span>
                                                    <?php elseif ($shopWaiting): ?>
                                                        <span class="at-pill at-pill-warn" data-delivery-wait="<?= $cid ?>" title="<?= htmlspecialchars($shopWaitingText) ?>"><i class="bi bi-hourglass-split"></i> czeka na wysłanie do sklepu</span>
                                                    <?php elseif ($shopPaused): ?>
                                                        <span class="at-pill at-pill-muted" title="Administrator wstrzymał wysyłkę decyzji tej reklamacji do sklepu"><i class="bi bi-pause"></i> wysyłka do sklepu wstrzymana</span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>

                                            <?php if ($isDelivery): ?>
                                                <!-- Wiersz 2 : dostawa i paleta (przyjęcie w sklepie) -->
                                                <div class="d-flex flex-wrap align-items-center gap-2 mb-2" data-delivery-claim>
                                                    <span class="text-muted small me-1">Dostawa:</span>
                                                    <span class="fw-bold"><?= htmlspecialchars((string) ($invoiceNum ?? $deliveryKey)) ?></span>
                                                    <span class="at-pill"><i class="bi bi-box-seam"></i> <?= htmlspecialchars($palletLabel($deliveryPallet)) ?></span>
                                                    <?php if ($withdrawnAt): ?>
                                                        <span class="at-pill at-pill-muted" title="Sklep odnalazł paletę i wycofał zgłoszenie"><i class="bi bi-arrow-counterclockwise"></i> wycofana przez sklep · <?= htmlspecialchars(date('d.m.Y H:i', strtotime((string) $withdrawnAt))) ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!$isNonProduct): ?>
                                                <!-- Wiersz 2: produkt -->
                                                <div class="d-flex flex-wrap align-items-center gap-1 mb-2">
                                                    <span class="text-muted small me-1">Produkt:</span>
                                                    <span class="fw-bold"><?= htmlspecialchars($productName) ?></span>
                                                </div>
                                            <?php endif; ?>

                                            <!-- Wiersz 3: temat + ilość + załączniki -->
                                            <div class="d-flex flex-wrap align-items-center gap-3">
                                                <span class="small">
                                                    <span class="text-muted">Temat:</span>
                                                    <span class="ms-1"><?= htmlspecialchars($reason) ?></span>
                                                </span>

                                                <?php if (!$isNonProduct): ?>
                                                    <span class="small">
                                                        <span class="text-muted">Ilość reklamowana:</span>
                                                        <span class="ms-1 fw-semibold badge bg-secondary"><?= htmlspecialchars($fmtQty($qty)) ?></span>
                                                        <span class="ms-1 text-muted">szt.</span>
                                                    </span>
                                                <?php endif; ?>

                                                <?php if (!$isNonProduct): ?>
                                                    <span class="small">
                                                        <span class="text-muted">Żądana komp.:</span>
                                                        <?php if ($requestedAction): ?>
                                                            <span class="ms-1 badge bg-info text-dark"><?= htmlspecialchars($requestedActionLabel) ?></span>
                                                        <?php else: ?>
                                                            <span class="ms-1 text-muted fst-italic">—</span>
                                                        <?php endif; ?>
                                                    </span>
                                                <?php endif; ?>

                                                <?php if ($accStatus === 'ACCEPTED' && $compensationMethod): ?>
                                                    <span class="small">
                                                        <span class="text-muted">Uznana komp.:</span>
                                                        <span class="ms-1 badge bg-success"><?= htmlspecialchars($compensationMethodLabel) ?></span>
                                                    </span>
                                                    <?php if ($acceptedQty !== null): ?>
                                                        <span class="small">
                                                            <span class="text-muted">Uznana ilość:</span>
                                                            <span class="ms-1 fw-semibold badge bg-secondary"><?= htmlspecialchars($fmtQty($acceptedQty)) ?></span>
                                                            <span class="ms-1 text-muted">szt.</span>
                                                        </span>
                                                    <?php endif; ?>
                                                <?php endif; ?>

                                            </div>

                                        </div>
                                    </button>
                                </h2>

                                <?php if ($isOpen): ?>
                                    <div class="at-quick" data-complaint="<?= htmlspecialchars(json_encode($quick, JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>">
                                        <button class="btn btn-sm btn-primary" type="button" data-quick="accept">
                                            <i class="bi bi-check2"></i> Uznaj
                                        </button>
                                        <?php if (($accStatus ?: 'NEW') === 'NEW'): ?>
                                            <button class="btn btn-sm btn-outline-dark" type="button" data-quick="review">
                                                <i class="bi bi-hourglass-split"></i> Do weryfikacji
                                            </button>
                                        <?php endif; ?>
                                        <button class="btn btn-sm btn-outline-danger" type="button" data-quick="reject">
                                            <i class="bi bi-x"></i> Odrzuć
                                        </button>
                                        <span class="at-quick-hint">Decyzja trafia do systemu franczyzy.</span>
                                    </div>
                                <?php elseif ($isDecided && $shopFailed): ?>
                                    <div class="at-quick" data-complaint="<?= htmlspecialchars(json_encode($quick, JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>">
                                        <button class="btn btn-sm btn-outline-danger" type="button" data-quick="resend">
                                            <i class="bi bi-send"></i> Wyślij ponownie do sklepu
                                        </button>
                                        <span class="at-quick-hint">Decyzja zapisana w ERP, sklep jej nie przyjął<?= $shopRefused ? ' (' . htmlspecialchars($shopWhen) . ')' : '' ?> : <?= htmlspecialchars($shopReason) ?></span>
                                    </div>
                                <?php endif; ?>

                                <div id="collapse-<?= $cid ?>"
                                     class="accordion-collapse collapse"
                                     aria-labelledby="heading-<?= $cid ?>"
                                     data-bs-parent="#complaintsAccordion">

                                    <div class="accordion-body">
                                        <?php /* [454] Audit UX A-21 / A-22 : l'en-tête dit déjà client, statut, produit, temat, ilości et
                                           rekompensaty ; le corps ne montre que le reste. Les décisions : la barre au-dessus (une seule). */ ?>
                                        <div class="row g-3">
                                            <div class="col-12 col-lg-5">
                                                <div class="card border mb-0">
                                                    <div class="card-header bg-light py-2">
                                                        <h6 class="mb-0"><i class="bi bi-info-circle me-2"></i><?= $isDelivery ? 'Dostawa i daty' : 'Faktura i daty' ?></h6>
                                                    </div>
                                                    <div class="card-body">
                                                        <dl class="row mb-0">
                                                            <?php if (!$isNonProduct): ?>
                                                                <dt class="col-sm-5 text-muted fw-normal">Numer faktury</dt>
                                                                <dd class="col-sm-7">
                                                                <?php if ($invoiceNum): ?>
                                                                    <span class="fw-semibold"><?= htmlspecialchars($invoiceNum) ?></span>
                                                                <?php else: ?>
                                                                    <span class="text-muted fst-italic">—</span>
                                                                <?php endif; ?>
                                                                </dd>

                                                                <dt class="col-sm-5 text-muted fw-normal">Data faktury</dt>
                                                                <dd class="col-sm-7">
                                                                <?php if ($invoiceDate): ?>
                                                                    <?= htmlspecialchars($invoiceDate) ?>
                                                                <?php else: ?>
                                                                    <span class="text-muted fst-italic">—</span>
                                                                <?php endif; ?>
                                                                </dd>

                                                                <dt class="col-sm-5 text-muted fw-normal">Dokument faktury</dt>
                                                                <dd class="col-sm-7">
                                                                <?php if ($wdtId): ?>
                                                                    <a href="<?= $root ?? '' ?>/ajax/wdt-documents/<?= (int)$wdtId ?>/document"
                                                                       class="btn btn-sm btn-outline-primary"
                                                                       target="_blank">
                                                                        <i class="bi bi-file-earmark-arrow-down me-1"></i>Pobierz fakturę
                                                                    </a>
                                                                <?php else: ?>
                                                                    <span class="text-muted fst-italic">Brak dokumentu</span>
                                                                <?php endif; ?>
                                                                </dd>
                                                            <?php endif; ?>

                                                            <dt class="col-sm-5 text-muted fw-normal">Data wpłynięcia do ERP</dt>
                                                            <dd class="col-sm-7"><?= $showDate($dates['received']) ?></dd>

                                                            <dt class="col-sm-5 text-muted fw-normal">Data zgłoszenia</dt>
                                                            <dd class="col-sm-7"><?= $showDate($dates['reported']) ?></dd>
                                                            <?php if ($isDecided): ?>
                                                                <dt class="col-sm-5 text-muted fw-normal">Data decyzji</dt>
                                                                <dd class="col-sm-7" data-decided-at><?php if ($dates['decided']): ?><?= $showDate($dates['decided']) ?><?php else: ?><span class="text-muted">nieznana — decyzja zapadła, zanim ERP zaczął zapisywać jej datę</span><?php endif; ?></dd>
                                                            <?php endif; ?>
                                                            <?php if ($isDelivery): ?>
                                                                <dt class="col-sm-5 text-muted fw-normal">Dokument dostawy</dt>
                                                                <dd class="col-sm-7"><span class="fw-semibold"><?= htmlspecialchars((string) ($invoiceNum ?? '—')) ?></span>
                                                                    <?php if ($wdtId): ?><a href="<?= $root ?? '' ?>/ajax/wdt-documents/<?= (int) $wdtId ?>/document" class="btn btn-sm btn-outline-primary ms-1" target="_blank"><i class="bi bi-file-earmark-arrow-down me-1"></i>WDT</a><?php endif; ?></dd>
                                                                <dt class="col-sm-5 text-muted fw-normal">Paleta</dt>
                                                                <dd class="col-sm-7"><?= htmlspecialchars($palletLabel($deliveryPallet)) ?></dd>
                                                                <dt class="col-sm-5 text-muted fw-normal">Przyjęcie w sklepie</dt>
                                                                <dd class="col-sm-7"><a href="<?= $archiveUrl($deliveryKey) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-archive me-1"></i>Dostawa i palety w archiwum</a></dd>
                                                                <?php if ($withdrawnAt): ?>
                                                                    <dt class="col-sm-5 text-muted fw-normal">Wycofana przez sklep</dt>
                                                                    <dd class="col-sm-7"><?= htmlspecialchars((string) $withdrawnAt) ?> — paleta odnaleziona, zgłoszenie zamknięte</dd>
                                                                <?php endif; ?>
                                                            <?php endif; ?>
                                                        </dl>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="col-12 col-lg-7">
                                                <!-- Karta: komentarz + załączniki -->
                                                <div class="card border mb-0">
                                                    <div class="card-header bg-light py-2">
                                                        <h6 class="mb-0"><i class="bi bi-chat-left-text me-2"></i>Komentarz klienta</h6>
                                                    </div>
                                                    <div class="card-body">
                                                        <?php if ($comment): ?>
                                                            <div class="text-sm"><?= nl2br(htmlspecialchars($comment)) ?></div>
                                                        <?php else: ?>
                                                            <div class="text-muted text-sm fst-italic">Brak komentarza.</div>
                                                        <?php endif; ?>

                                                        <hr>

                                                        <h6 class="mb-2 d-flex align-items-center gap-2">
                                                            <i class="bi bi-paperclip"></i> Załączniki
                                                            <span class="badge bg-light text-dark">
                                                                <?= $hasAtt ? count($attachments) : 0 ?>
                                                            </span>
                                                        </h6>

                                                        <?php if ($hasAtt): ?>
                                                            <?php /* [367] Zdjęcia od razu (wczytane po rozwinięciu reklamacji) ; dotknięcie → powiększenie, inny plik → pobranie. */ ?>
                                                            <div class="rk-photos" data-att-thumbs>
                                                                <?php foreach ($attachments as $attIdx => $attachment): ?>
                                                                    <a href="#" class="rk-photo" data-att-id="<?= (int) $attachment['id'] ?>" data-att-n="<?= $attIdx + 1 ?>"><span>Wczytywanie…</span></a>
                                                                <?php endforeach; ?>
                                                            </div>
                                                            <div class="rk-zoom" data-att-zoom hidden></div>
                                                        <?php else: ?>
                                                            <div class="text-muted text-sm fst-italic">Brak załączników.</div>
                                                        <?php endif; ?>
                                                        <?php if (!$isOpen): ?>
                                                            <p class="text-muted small mt-3 mb-0">Reklamacja zamknięta — brak dostępnych akcji.</p>
                                                            <?php /* Decyzja → sklep (29.11.2026) : czy system franczyzy ją przyjął ; [454] karta « Akcje » usunięta, ten stan zostaje. */ ?>
                                                            <?php if ($accStatus === 'REJECTED' || $accStatus === 'ACCEPTED'): ?>
                                                                <?php if ($shopWaiting): ?>
                                                                    <div class="small mt-2"><i class="bi bi-hourglass-split"></i> <?= htmlspecialchars($shopWaitingText) ?></div>
                                                                <?php elseif ($shopPaused): ?>
                                                                    <div class="small text-muted mt-2"><i class="bi bi-pause"></i> Wysyłka decyzji tej reklamacji do sklepu jest wstrzymana. Poproś administratora o jej wznowienie.</div>
                                                                <?php elseif ($shopSync && !$shopFailed): ?>
                                                                    <div class="small text-success mt-2"><i class="bi bi-check2-circle"></i> Sklep przyjął decyzję (<?= htmlspecialchars($shopWhen) ?>).</div>
                                                                <?php elseif ($shopFailed): ?>
                                                                    <div class="small text-danger mt-2"><i class="bi bi-exclamation-triangle"></i> Sklep nie przyjął decyzji<?= $shopRefused ? ' (' . htmlspecialchars($shopWhen) . ')' : '' ?>
                                                                        <div class="text-muted"><?= htmlspecialchars($shopReason) ?></div></div>
                                                                <?php else: ?>
                                                                    <div class="small text-muted mt-2">Brak zapisu wysłania do sklepu (decyzja sprzed 29.11.2026 albo klient bez sklepu).</div>
                                                                <?php endif; ?>
                                                                <?php if (!$shopFailed && !$shopPaused): /* refus du magasin : « Wyślij ponownie » est déjà dans la barre rapide */ ?>
                                                                <div class="mt-2" data-complaint="<?= htmlspecialchars(json_encode($quick, JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>">
                                                                    <button class="btn btn-sm btn-outline-secondary" type="button" data-quick="resend">
                                                                        <i class="bi bi-send"></i> Wyślij ponownie do sklepu
                                                                    </button>
                                                                </div>
                                                                <?php endif; ?>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div><!-- row -->
                                    </div><!-- accordion-body -->
                                </div><!-- collapse -->
                            </div><!-- accordion-item -->

                        <?php endforeach; ?>
                    </div><!-- accordion -->

                <?php endif; ?>
                <?php $externalDecisions = $external_decisions ?? []; ?>
                <?php if (!empty($externalDecisions)): ?>
                    <div class="card border mt-3">
                        <div class="card-header bg-light py-2">
                            <h6 class="mb-0"><i class="bi bi-key me-2"></i>Decyzje dla reklamacji spoza ERP</h6>
                            <div class="small text-muted">Reklamacje ze sklepu, których ERP nigdy nie otrzymał — decyzja wysłana po kluczu.</div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm mb-0 small align-middle">
                                <thead><tr><th>Klucz</th><th>Klient</th><th>Typ</th><th>Decyzja</th><th>Odpowiedź</th><th>Sklep</th><th>Kiedy</th></tr></thead>
                                <tbody>
                                <?php foreach ($externalDecisions as $xd): ?>
                                    <tr>
                                        <td class="font-monospace"><?= htmlspecialchars($xd['complaint_key']) ?></td>
                                        <td><?= htmlspecialchars((string) ($xd['company'] ?? ('#' . $xd['id_customer']))) ?></td>
                                        <td><?= ($xd['complaint_type'] ?? '') === 'NON_PRODUCT' ? 'inna' : 'produktowa' ?></td>
                                        <td><?= $xd['status'] === 'ACCEPTED' ? '<span class="badge bg-success">Przyjęta</span>' : '<span class="badge bg-danger">Odrzucona</span>' ?></td>
                                        <td><?= htmlspecialchars((string) ($xd['response'] ?? '')) ?></td>
                                        <td><?= (int) $xd['sent'] ? '<span class="text-success"><i class="bi bi-check2-circle"></i> przyjął</span>'
                                                : '<span class="text-danger" title="' . htmlspecialchars((string) ($xd['message'] ?? '')) . '"><i class="bi bi-exclamation-triangle"></i> ' . htmlspecialchars((string) ($xd['message'] ?? 'nie przyjął')) . '</span>' ?></td>
                                        <td class="text-nowrap"><?= htmlspecialchars(date('d.m.Y H:i', strtotime((string) $xd['decided_at']))) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
                <script type="application/json" id="rk-franchise-clients"><?= json_encode($franchise_clients ?? [], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
                </div><!-- rk-list -->

                <?php if (!empty($chart)): ?>
                <div id="rk-chart" class="rk-chart-root" data-root="<?= htmlspecialchars(ROOT) ?>" hidden>
                    <div class="rk-tabs" role="tablist" aria-label="Wykres">
                        <button type="button" role="tab" data-rk-tab="overview" class="on" aria-selected="true"><i class="bi bi-grid-1x2"></i> Przegląd</button>
                        <button type="button" role="tab" data-rk-tab="timeline" aria-selected="false"><i class="bi bi-distribute-horizontal"></i> Oś czasu</button>
                    </div>
                    <div class="rk-filters" data-rk-filters></div>
                    <div data-rk-pane="overview"></div>
                    <div class="rk-panel" data-rk-pane="timeline" hidden>
                        <h5>Wszystkie reklamacje na osi czasu</h5>
                        <div class="rk-sub">wiersz = grupa produkcji · położenie = dzień zgłoszenia · wielkość = wartość reklamacji (kartony rozpoczęte × cena kartonu z WDT) · kolor = decyzja</div>
                        <div class="rk-legend" data-rk-legend></div>
                        <div class="rk-plot" data-rk-plot></div>
                    </div>
                    <div class="rk-tip" data-rk-tip hidden></div>
                    <p class="rk-note" data-rk-note></p>
                    <script type="application/json" id="rk-chart-data"><?= json_encode($chart, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
                </div>
                <?php endif; ?>

            </div><!-- card-body -->
        </div><!-- card -->
    </section>
</div>

<script>
    // Gotowe odpowiedzi: etykieta po polsku, treść po francusku (trafia do franczyzobiorcy).
    const REJECT_REASONS = [
        ['Brak zdjęć', "Aucune photo jointe : nous ne pouvons pas constater l'anomalie."],
        ['Brak opisu', "La description ne permet pas d'identifier l'anomalie constatée."],
        ['Po terminie', "La réclamation a été déposée après le délai prévu."],
        ['Szkoda po dostawie', "Le dommage est survenu après la livraison (transport ou stockage)."],
        ['Ilość zgodna z WZ', "La quantité livrée correspond au bon de livraison."],
        ['Zgodny ze specyfikacją', "Le produit livré est conforme à sa fiche technique."],
    ];

    // Domyślna odpowiedź przy uznaniu, zależnie od formy rekompensaty.
    function acceptAnswer(method, nextShip) {
        if (method === 'REPLACEMENT') return nextShip ? `Expédition le ${nextShip}` : 'Remplacement lors de la prochaine expédition.';
        if (method === 'REFUND') return 'Remboursement accordé.';
        if (method === 'CREDIT') return 'Avoir accordé sur votre compte.';
        return '';
    }

    // Decyzja → sklep (29.11.2026) : decyzja zapisana w ERP — czy system franczyzy ją przyjął ? null = tak (albo nie dotyczy).
    function shopProblem(result) {
        const s = result && result.shop;
        return s && s.sent === false && !s.skipped && !s.queued ? (s.message || 'sklep nie podał powodu') : null;
    }
    function savedButShopRefused(problem) {
        showSnack(false, 'Zapisano w ERP, ale sklep nie przyjął decyzji : ' + problem + ' — « Wyślij ponownie do sklepu » na reklamacji.');
        setTimeout(() => location.reload(), 5000);
    }

    // Decyzja zapisana i w kolejce (complaints.shop_queue) : wyśle się sama, sklep jeszcze jej nie ma.
    function savedAndQueued(result, done) {
        const s = result && result.shop;
        if (!s || !s.queued) return false;
        const text = done + '. ' + (s.message || '');
        showSnack(true, text, text);
        setTimeout(() => location.reload(), 2500);
        return true;
    }

    // Dopóki decyzja czeka : stan z serwera co 30 s, najwyżej 20 razy, bez odświeżania strony.
    (function () {
        const STATES = {
            delivered: ['at-pill-ok', 'bi-check2-circle', 'sklep przyjął decyzję'],
            failed: ['at-pill-danger', 'bi-exclamation-triangle', 'sklep nie przyjął decyzji — odśwież stronę'],
            paused: ['at-pill-muted', 'bi-pause', 'wysyłka do sklepu wstrzymana'],
        };
        let rounds = 0;
        const waiting = () => [...document.querySelectorAll('[data-delivery-wait]')].slice(0, 100);
        const refresh = () => {
            const pills = waiting();
            if (!pills.length || ++rounds > 20) return;
            api('/ajax/franchise-complaints/delivery', { data: { ids: pills.map(p => p.dataset.deliveryWait).join(',') } })
                .then(r => {
                    if (!r.ok) return;
                    pills.forEach(p => {
                        const look = STATES[r.states?.[p.dataset.deliveryWait]?.state];
                        if (!look) return;
                        p.className = 'at-pill ' + look[0];
                        p.innerHTML = '<i class="bi ' + look[1] + '"></i> ' + look[2];
                        p.removeAttribute('title');
                        p.removeAttribute('data-delivery-wait');
                    });
                })
                .catch(() => { /* brak odpowiedzi : zostaje ostatni znany stan */ })
                .finally(() => setTimeout(refresh, 30000));
        };
        setTimeout(refresh, 30000);
    })();

    // Bez odpowiedzi serwera nie wiadomo, czy decyzja jest zapisana.
    const UNCONFIRMED = 'Nie potwierdzono wyniku. Odśwież reklamację przed ponowieniem.';

    function patchComplaint(id, payload) {
        return api(`/ajax/franchise-complaints/${id}`, { method: 'PATCH', data: payload })
            .catch(err => { console.error(err); throw new Error(UNCONFIRMED); })
            .then(result => {
                if (!result.ok) throw new Error(result.description || result.message || UNCONFIRMED);
                return result;
            });
    }

    // „Uznaj” jednym oknem: ilość i forma rekompensaty są już wypełnione.
    // Nowa reklamacja przechodzi przez „W weryfikacji”, tak jak dotąd widzi to franczyza.
    function quickAccept(c, btn) {
        const method = ['REFUND', 'REPLACEMENT', 'CREDIT'].includes(c.requested) ? c.requested : 'REPLACEMENT';
        const esc = (v) => String(v ?? '').replace(/[&<>"']/g, ch => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[ch]));
        const fields = c.nonProduct ? `
                <label class="form-label" for="production_response">Odpowiedź dla franczyzy</label>
                <textarea id="production_response" class="form-control" rows="3"></textarea>
            ` : `
                <p class="mb-3"><strong>${esc(c.product)}</strong><br><span class="text-muted">${esc(c.customer)} · zgłoszono ${c.qty} szt.</span></p>
                <div class="row g-2 mb-3">
                    <div class="col-7">
                        <label class="form-label" for="compensation_method">Rekompensata</label>
                        <select id="compensation_method" class="form-select">
                            ${Object.entries({REPLACEMENT: 'Wymiana produktu', REFUND: 'Zwrot pieniędzy', CREDIT: 'Kredyt na konto'}).map(([k, l]) => `<option value="${k}" ${k === method ? 'selected' : ''}>${l}</option>`).join('')}
                        </select>
                    </div>
                    <div class="col-5">
                        <label class="form-label" for="accepted_qty">Ilość uznana</label>
                        <input id="accepted_qty" type="number" class="form-control" min="0" max="${c.qty}" step="1" value="${c.qty}">
                    </div>
                </div>
                <label class="form-label" for="production_response">Odpowiedź dla franczyzy</label>
                <textarea id="production_response" class="form-control" rows="2">${esc(acceptAnswer(method, c.nextShip))}</textarea>
            `;
        Swal.fire({
            title: 'Uznanie reklamacji',
            html: `<div class="text-start">${fields}</div>`,
            showCancelButton: true,
            confirmButtonText: 'Uznaj',
            cancelButtonText: 'Anuluj',
            focusConfirm: true,
            didOpen: (popup) => {
                const select = popup.querySelector('#compensation_method');
                const area = popup.querySelector('#production_response');
                if (!select) return;
                let auto = area.value;
                select.addEventListener('change', () => {
                    if (area.value === auto) area.value = auto = acceptAnswer(select.value, c.nextShip);
                });
            },
            preConfirm: () => {
                const comment = (document.getElementById('production_response')?.value ?? '').trim();
                if (comment.length > 2000) { Swal.showValidationMessage('Odpowiedź jest za długa (max 2000 znaków).'); return false; }
                if (c.nonProduct) return { acceptance_status: 'ACCEPTED', production_response: comment };
                const qty = parseInt(document.getElementById('accepted_qty')?.value ?? '', 10);
                if (Number.isNaN(qty) || qty < 0) { Swal.showValidationMessage('Podaj poprawną ilość (>= 0).'); return false; }
                if (qty > c.qty) { Swal.showValidationMessage('Nie możesz uznać więcej niż zgłoszono.'); return false; }
                return {
                    acceptance_status: 'ACCEPTED',
                    accepted_quantity: qty,
                    production_response: comment,
                    compensation_method: document.getElementById('compensation_method').value,
                };
            }
        }).then(res => {
            if (!res.isConfirmed) return;
            if (btn) btn.disabled = true;
            const first = c.status === 'NEW' ? patchComplaint(c.id, { acceptance_status: 'IN_REVIEW' }) : Promise.resolve();
            first.then(() => patchComplaint(c.id, res.value))
                .then((r) => {
                    const problem = shopProblem(r);
                    if (problem) { savedButShopRefused(problem); return; }
                    if (savedAndQueued(r, 'Reklamacja uznana')) return;
                    showSnack(true, 'Reklamacja uznana'); setTimeout(() => location.reload(), 800);
                })
                .catch(err => { showSnack(false, err.message || 'Błąd komunikacji'); if (btn) btn.disabled = false; });
        });
    }

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-quick]');
        if (!btn) return;
        const c = JSON.parse(btn.closest('[data-complaint]').dataset.complaint);
        if (btn.dataset.quick === 'accept') quickAccept(c, btn);
        if (btn.dataset.quick === 'review') acceptComplaint(c.id, btn);
        if (btn.dataset.quick === 'reject') rejectComplaint(c.id, btn);
        if (btn.dataset.quick === 'resend') resendToShop(c, btn);
    });

    // Decyzja dla reklamacji spoza ERP (29.11.2026) : une réclamation « nouvelle » au panel que l'ERP n'a jamais reçue,
    // décidée par sa clé. Préremplissable par l'adresse : ?spoza=CMP-…,CMP-…&decyzja=REJECTED&typ=PRODUCT&odp=…
    function externalDecision(pre) {
        pre = pre || {};
        const esc = (v) => String(v ?? '').replace(/[&<>"']/g, ch => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[ch]));
        let clients = [];
        try { clients = JSON.parse(document.getElementById('rk-franchise-clients')?.textContent || '[]'); } catch (e) { clients = []; }
        const keys = (pre.keys || []).join('\n');
        const prefixOf = (k) => (String(k).toUpperCase().match(/^CMP-\d+/) || [''])[0];
        const guess = (k) => { const p = prefixOf(k); const m = clients.filter(c => (c.prefixes || []).includes(p)); return m.length === 1 ? m[0].id : null; };
        const chosen = pre.keys && pre.keys.length ? guess(pre.keys[0]) : null;
        const status = pre.status === 'ACCEPTED' ? 'ACCEPTED' : 'REJECTED';
        const type = pre.type === 'NON_PRODUCT' ? 'NON_PRODUCT' : 'PRODUCT';
        Swal.fire({
            title: 'Decyzja dla reklamacji spoza ERP',
            width: 640,
            html: `<div class="text-start">
                <p class="small text-muted mb-2">Reklamacja jest w sklepie (np. « nowa » w cockpicie), ale nie ma jej w ERP. Decyzja trafia do sklepu po kluczu.</p>
                <label class="form-label" for="xd_keys">Klucze reklamacji (CMP-…), jeden na linię</label>
                <textarea id="xd_keys" class="form-control font-monospace mb-2" rows="3">${esc(keys)}</textarea>
                <label class="form-label" for="xd_client">Klient (franczyza)</label>
                <select id="xd_client" class="form-select mb-2">
                    <option value="">— wybierz —</option>
                    ${clients.map(c => `<option value="${c.id}" ${c.id === chosen ? 'selected' : ''}>${esc(c.company)}${(c.prefixes || []).length ? ' · ' + esc(c.prefixes.join(', ')) : ''}</option>`).join('')}
                </select>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label" for="xd_type">Typ</label>
                        <select id="xd_type" class="form-select"><option value="PRODUCT" ${type === 'PRODUCT' ? 'selected' : ''}>Produktowa</option><option value="NON_PRODUCT" ${type === 'NON_PRODUCT' ? 'selected' : ''}>Inna (np. dostawa)</option></select></div>
                    <div class="col-6"><label class="form-label" for="xd_status">Decyzja</label>
                        <select id="xd_status" class="form-select"><option value="REJECTED" ${status === 'REJECTED' ? 'selected' : ''}>Odrzuć</option><option value="ACCEPTED" ${status === 'ACCEPTED' ? 'selected' : ''}>Uznaj</option></select></div>
                </div>
                <div class="row g-2 mb-2" id="xd_prod">
                    <div class="col-7"><label class="form-label" for="xd_comp">Rekompensata (uznana produktowa)</label>
                        <select id="xd_comp" class="form-select"><option value="REPLACEMENT">Wymiana produktu</option><option value="REFUND">Zwrot pieniędzy</option><option value="CREDIT">Kredyt na konto</option></select></div>
                    <div class="col-5"><label class="form-label" for="xd_qty">Ilość (jednostki sklepu)</label>
                        <input id="xd_qty" type="number" class="form-control" min="0" step="1" value="${esc(pre.qty ?? '')}"></div>
                </div>
                <label class="form-label" for="xd_resp">Odpowiedź dla franczyzy (po francusku)</label>
                <textarea id="xd_resp" class="form-control" rows="3">${esc(pre.response || '')}</textarea>
            </div>`,
            showCancelButton: true,
            confirmButtonText: 'Wyślij do sklepu',
            cancelButtonText: 'Anuluj',
            didOpen: (popup) => {
                const sync = () => { popup.querySelector('#xd_prod').style.display = popup.querySelector('#xd_type').value === 'PRODUCT' && popup.querySelector('#xd_status').value === 'ACCEPTED' ? '' : 'none'; };
                popup.querySelector('#xd_type').addEventListener('change', sync);
                popup.querySelector('#xd_status').addEventListener('change', sync);
                popup.querySelector('#xd_keys').addEventListener('change', (e) => {
                    const first = e.target.value.split(/[\s,;]+/).filter(Boolean)[0];
                    const g = first ? guess(first) : null;
                    if (g && !popup.querySelector('#xd_client').value) popup.querySelector('#xd_client').value = String(g);
                });
                sync();
            },
            preConfirm: () => {
                const v = (id) => document.getElementById(id)?.value ?? '';
                const keysList = v('xd_keys').split(/[\s,;]+/).map(k => k.trim().toUpperCase()).filter(Boolean);
                if (!keysList.length) { Swal.showValidationMessage('Podaj co najmniej jeden klucz CMP-….'); return false; }
                if (keysList.some(k => !/^CMP-\d+-[0-9A-F]{8,40}$/.test(k))) { Swal.showValidationMessage('Niepoprawny klucz : ' + keysList.find(k => !/^CMP-\d+-[0-9A-F]{8,40}$/.test(k))); return false; }
                if (!v('xd_client')) { Swal.showValidationMessage('Wybierz klienta.'); return false; }
                const st = v('xd_status'), ty = v('xd_type'), resp = v('xd_resp').trim();
                if (st === 'REJECTED' && resp.length < 3) { Swal.showValidationMessage('Odrzucenie wymaga uzasadnienia.'); return false; }
                const body = { keys: keysList, id_customer: parseInt(v('xd_client'), 10), status: st, type: ty, response: resp };
                if (ty === 'PRODUCT' && st === 'ACCEPTED') {
                    const q = parseFloat(v('xd_qty'));
                    if (Number.isNaN(q) || q < 0) { Swal.showValidationMessage('Podaj ilość uznaną (w jednostkach sklepu).'); return false; }
                    body.qty = q; body.compensation = v('xd_comp');
                }
                return body;
            }
        }).then(res => {
            if (!res.isConfirmed) return;
            Swal.fire({ title: 'Wysyłanie…', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
            api(`/ajax/franchise-complaints/external-decision`, { method: 'POST', data: res.value })
                .then(r => {
                    if (!r.ok) { Swal.fire('Błąd', r.message || 'Błąd wysyłania', 'error'); return; }
                    const rows = (r.results || []).map(x => `<li>${x.sent ? '✅' : '❌'} <span class="font-monospace">${esc(x.key)}</span>${x.sent ? ' — sklep przyjął' : ' — ' + esc(x.message)}</li>`).join('');
                    const all = (r.results || []).length && r.sent === r.results.length;
                    Swal.fire({ title: all ? 'Sklep przyjął decyzje' : 'Nie wszystko przeszło', html: `<ul class="text-start small mb-0">${rows}</ul>`, icon: all ? 'success' : 'warning' })
                        .then(() => { location.href = location.pathname; });
                })
                .catch(() => Swal.fire('Błąd', 'Błąd komunikacji', 'error'));
        });
    }
    // Préremplissage par l'adresse (liens donnés au bureau).
    (function () {
        const q = new URLSearchParams(location.search);
        if (!q.get('spoza')) return;
        const open = () => externalDecision({ keys: q.get('spoza').split(/[\s,;]+/).filter(Boolean), status: q.get('decyzja'), type: q.get('typ'), response: q.get('odp') || '', qty: q.get('ilosc') });
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', open); else open();
    })();

    // Decyzja → sklep (29.11.2026) : wyślij ponownie decyzję już zapisaną w ERP. Sklep może liczyć inaczej niż ERP
    // (karton « 6 x 1 l » = 1 w sklepie, 6 szt. tutaj) : ilość dla sklepu jest do poprawienia, ilość w ERP się nie zmienia.
    function resendToShop(c, btn) {
        const esc = (v) => String(v ?? '').replace(/[&<>"']/g, ch => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[ch]));
        const withQty = !c.nonProduct && c.status === 'ACCEPTED' && c.accepted !== null;
        const html = `<div class="text-start">
                ${c.shopError ? `<div class="alert alert-danger py-2 small">Ostatnia odpowiedź sklepu : ${esc(c.shopError)}</div>` : ''}
                ${c.nonProduct ? '' : `<p class="mb-2"><strong>${esc(c.product)}</strong><br><span class="text-muted">${esc(c.customer)} · zgłoszono ${c.qty} szt.${c.accepted !== null ? ' · uznano ' + c.accepted + ' szt.' : ''}</span></p>`}
                ${withQty ? `<label class="form-label" for="shop_qty">Ilość uznana — w jednostkach sklepu</label>
                <input id="shop_qty" type="number" class="form-control" min="0" step="1" max="${c.accepted}" value="${c.accepted}">
                <div class="form-text">Jeśli sklep liczy w kartonach, wpisz liczbę kartonów (np. « 6 x 1 l » : 6 szt. = 1). Ilość w ERP się nie zmienia.</div>` : ''}
            </div>`;
        Swal.fire({
            title: 'Wyślij decyzję ponownie do sklepu',
            html,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Wyślij',
            cancelButtonText: 'Anuluj',
            preConfirm: () => {
                if (!withQty) return {};
                const q = parseFloat(document.getElementById('shop_qty')?.value ?? '');
                if (Number.isNaN(q) || q < 0) { Swal.showValidationMessage('Podaj poprawną ilość (>= 0).'); return false; }
                if (q > c.accepted) { Swal.showValidationMessage('Nie więcej niż uznano w ERP (' + c.accepted + ' szt.).'); return false; }
                return { shop_qty: q };
            }
        }).then(res => {
            if (!res.isConfirmed) return;
            if (btn) btn.disabled = true;
            api(`/ajax/franchise-complaints/${c.id}/resend`, { method: 'POST', data: res.value })
                .then(result => {
                    if (!result.ok) { showSnack(false, result.message || 'Błąd wysyłania'); if (btn) btn.disabled = false; return; }
                    const s = result.shop || {};
                    if (savedAndQueued(result, 'Zapisano')) return;
                    if (s.sent) { showSnack(true, 'Sklep przyjął decyzję.'); setTimeout(() => location.reload(), 800); return; }
                    if (s.skipped) { showSnack(false, s.message || 'Klient bez połączenia ze sklepem.'); if (btn) btn.disabled = false; return; }
                    showSnack(false, 'Sklep znów nie przyjął decyzji : ' + (s.message || 'sklep nie podał powodu'));
                    setTimeout(() => location.reload(), 5000);
                })
                .catch(() => { showSnack(false, 'Błąd komunikacji'); if (btn) btn.disabled = false; });
        });
    }

    function acceptComplaint(id, btn) {
        updateComplaint(id, { acceptance_status: 'IN_REVIEW' }, btn, 'Reklamacja przyjęta do weryfikacji');
    }

    function rejectComplaint(id, btn) {
        Swal.fire({
            title: 'Odrzucenie reklamacji',
            html: `
                <div class="text-start">
                    <label class="form-label">Gotowe odpowiedzi</label>
                    <div class="at-chips mb-3">
                        ${REJECT_REASONS.map(([label], i) => `<button type="button" class="at-chip" data-reason="${i}">${label}</button>`).join('')}
                    </div>
                    <label class="form-label" for="production_response">Uzasadnienie odrzucenia</label>
                    <textarea id="production_response" class="form-control" rows="5"
                        placeholder="Wpisz powód odrzucenia albo wybierz gotową odpowiedź..."></textarea>
                    <div class="form-text">
                        Ta informacja zostanie wysłana do systemu franczyzowego (odpowiedzi po francusku, jak dotychczas).
                    </div>
                </div>
            `,
            didOpen: (popup) => {
                popup.querySelectorAll('[data-reason]').forEach(chip => chip.addEventListener('click', () => {
                    const area = popup.querySelector('#production_response');
                    const text = REJECT_REASONS[chip.dataset.reason][1];
                    area.value = area.value.trim() ? area.value.trim() + '\n' + text : text;
                    chip.classList.add('is-used');
                    area.focus();
                }));
            },
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Odrzuć',
            cancelButtonText: 'Anuluj',
            preConfirm: () => {
                const txt = document.getElementById('production_response')?.value?.trim() || '';
                if (txt.length < 3) {
                    Swal.showValidationMessage('Wpisz krótkie uzasadnienie (min. 3 znaki).');
                    return false;
                }
                if (txt.length > 2000) {
                    Swal.showValidationMessage('Uzasadnienie jest za długie (max 2000 znaków).');
                    return false;
                }
                return txt;
            }
        }).then((result) => {
            if (!result.isConfirmed) return;

            const production_response = result.value;

            // disable button while request
            btn.disabled = true;

            updateComplaint(
                id,
                {
                    acceptance_status: 'REJECTED',
                    production_response: production_response
                },
                btn,
                'Reklamacja odrzucona'
            );
        });
    }

    function updateComplaint(id, payload, btn, successMsg) {
        if (btn) btn.disabled = true;

        patchComplaint(id, payload)
            .then(result => {
                const problem = shopProblem(result);
                if (problem) { savedButShopRefused(problem); return; }
                if (savedAndQueued(result, successMsg || 'Zapisano')) return;
                showSnack(true, result.description || successMsg || 'Zapisano');
                setTimeout(() => location.reload(), 800);
            })
            .catch(err => {
                showSnack(false, err.message || UNCONFIRMED);
                if (btn) btn.disabled = false;
            });
    }

    // [367] Zdjęcia reklamacji na liście : adresy podpisane z serwera magazynu, ładowane przy pierwszym rozwinięciu.
    // Klucz pliku bez rozszerzenia → każdy załącznik próbujemy jako obraz ; nie-obraz → odnośnik « Załącznik N ».
    function loadAttachmentThumbs(scope) {
        scope.querySelectorAll('[data-att-id]:not([data-att-done])').forEach(async (a) => {
            a.dataset.attDone = '1';
            let url = null;
            try {
                const r = await fetch('<?= ROOT ?>/ajax/franchise-complaints/attachment/' + encodeURIComponent(a.dataset.attId) + '/presigned-url', {credentials: 'same-origin', headers: {'Accept': 'application/json'}});
                const j = await r.json().catch(() => null);
                url = r.ok && j ? (j.url || (j.data && j.data.url) || null) : null;
            } catch (e) { url = null; }
            if (!url) { a.innerHTML = '<span>Brak podglądu</span>'; return; }
            a.dataset.attUrl = url;
            const img = new Image();
            img.alt = 'Zdjęcie ' + a.dataset.attN;
            img.onload = () => { a.innerHTML = ''; a.appendChild(img); a.classList.add('is-img'); };
            img.onerror = () => { a.classList.add('is-file'); a.innerHTML = '<i class="bi bi-file-earmark"></i><span>Załącznik ' + a.dataset.attN + '</span>'; };
            img.src = url;
        });
    }
    document.addEventListener('shown.bs.collapse', (e) => { if (e.target.querySelector('[data-att-thumbs]')) loadAttachmentThumbs(e.target); });
    document.addEventListener('click', (e) => {
        const z = e.target.closest('[data-att-zoom]');
        if (z) { z.hidden = true; z.innerHTML = ''; return; }
        const a = e.target.closest('[data-att-id]');
        if (!a) return;
        e.preventDefault();
        const zoom = a.closest('.card-body').querySelector('[data-att-zoom]');
        if (a.classList.contains('is-img') && zoom) {
            const u = a.dataset.attUrl.replace(/"/g, '&quot;');
            zoom.innerHTML = '<img src="' + u + '" alt=""><a href="' + u + '" target="_blank" rel="noopener" class="rk-zoom-open">Otwórz oryginał ↗</a>';
            zoom.hidden = false;
            return;
        }
        if (a.dataset.attUrl) window.open(a.dataset.attUrl, '_blank', 'noopener'); else showAttachment(a.dataset.attId);
    });

    function showAttachment(id) {
        api(`/ajax/franchise-complaints/attachment/${id}/presigned-url`, {
            method: 'GET'
        })
            .then(result => {
                if (result.ok && result.data?.url) {
                    const link = document.createElement('a');
                    link.href = result.data.url;
                    link.setAttribute('target', '_blank');
                    link.setAttribute('download', '');
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);

                    showSnack(true, result.description || 'Pobieranie rozpoczęte');
                } else {
                    showSnack(false, result.description || 'Błąd pobierania pliku');
                }
            })
            .catch(err => {
                console.error(err);
                showSnack(false, 'Błąd komunikacji');
            });
    }

    function getNewComplaints() {
        Swal.fire({
            title: 'Potwierdzenie',
            text: "Czy na pewno chcesz pobrać reklamacje z systemu franczyzowego?",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Tak, pobierz',
            cancelButtonText: 'Anuluj'
        }).then((result) => {
            if (!result.isConfirmed) return;

            Swal.fire({
                title: 'Proszę czekać',
                text: 'Trwa pobieranie reklamacji...',
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading()
            });

            api(`/ajax/franchise-complaints/fetch-from-franchise`, { method: "GET" })
                .then(data => {
                    Swal.close();
                    if (data.ok) {
                        // Le rapport (29.11.2026) : reçues, entrées dans l'ERP, déjà là, échecs avec leur raison.
                        const esc = (v) => String(v ?? '').replace(/[&<>"']/g, ch => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[ch]));
                        Swal.fire({
                            title: data.problems ? 'Pobrano — są problemy' : 'Sukces',
                            html: `<div class="text-start small">${esc(data.message || 'Reklamacje zostały pobrane.').replace(/\n/g, '<br>')}</div>`,
                            icon: data.problems ? 'warning' : 'success',
                        }).then(() => location.reload());
                    } else {
                        Swal.fire(data.busy ? 'Pobieranie trwa' : 'Błąd', data.message || 'Wystąpił błąd podczas pobierania reklamacji.', data.busy ? 'info' : 'error');
                        document.dispatchEvent(new Event('synchronization:refresh'));
                    }
                })
                .catch(error => {
                    Swal.close();
                    Swal.fire('Błąd', 'Wystąpił błąd podczas pobierania reklamacji.', 'error');
                    console.error('Error:', error);
                });
        });
    }
</script>
<script src="<?=ROOT?>/assets/js/client/complaints-filters.js?v=<?= \App\Core\Twig\AppExtension::assetVersion() ?>"></script>
<?php if (!empty($chart)): ?>
<script src="<?=ROOT?>/assets/js/client/complaints-chart.js?v=<?= \App\Core\Twig\AppExtension::assetVersion() ?>"></script>
<?php endif; ?>

<?php $this->view("page_components/footer"); ?>
