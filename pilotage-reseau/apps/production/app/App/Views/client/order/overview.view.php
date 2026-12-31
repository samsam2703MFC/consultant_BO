<?php $this->view("page_components/header"); ?>

<div class="page-heading">
    <div class="page-title">
        <div class="row align-items-center">
            <div class="col-12 col-md-6 order-md-1 order-last">
                <h3 class="mb-0">Zamówienia</h3>
                <p class="text-subtitle text-muted mb-0">Lista oczekujących zamówień klientów</p>
            </div>
            <div class="col-12 col-md-6 order-md-2 order-first">
                <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?= ROOT ?>">Dashboard</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Zamówienia</li>
                    </ol>
                </nav>
            </div>
        </div>
    </div>

    <section class="section">
        <div class="card">

            <!-- Card header: tytuł + akcje -->
            <div class="card-header d-flex flex-wrap align-items-center gap-2 justify-content-between">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-box-seam fs-5 text-primary"></i>
                    <h4 class="card-title mb-0">Oczekujące zamówienia</h4>
                </div>
                <div class="d-flex gap-2 flex-wrap align-items-center">
                    <?php /* [454] Audit UX A-39 : une action principale ; les trois archives dans le menu « ⋯ ». */ ?>
                    <button class="btn btn-outline-secondary btn-sm" type="button" onclick="loadOrdersFromFranchise()">
                        <i class="bi bi-cloud-download me-1"></i>Pobierz zamówienia
                    </button>
                    <a class="btn btn-primary btn-sm" href="<?= ROOT ?>/client-orders/new">
                        <i class="bi bi-plus-lg me-1"></i>Nowe zamówienie
                    </a>
                    <div class="at-more">
                        <button type="button" class="at-more-toggle" aria-haspopup="menu" aria-expanded="false" aria-label="Archiwa" title="Archiwa"><i class="bi bi-three-dots"></i></button>
                        <div class="at-more-menu" role="menu" hidden>
                            <a role="menuitem" href="<?= ROOT ?>/client-orders/archive"><i class="bi bi-archive"></i>Archiwum zamówień</a>
                            <a role="menuitem" href="<?= ROOT ?>/archive/documents/proformas"><i class="bi bi-receipt"></i>Archiwum proform</a>
                            <a role="menuitem" href="<?= ROOT ?>/archive/documents/picking-lists"><i class="bi bi-card-checklist"></i>Archiwum list kompletacyjnych</a>
                        </div>
                    </div>
                </div>
            </div>

            <?php $this->view('page_components/synchronization_status', ['sync_kind' => 'orders', 'collector' => $collector ?? null]); ?>
            <div class="card-body px-0 pb-0">
                <form method="POST">

                    <?php if (!empty($errors)): ?>
                        <div class="mx-3 mb-3">
                            <div class="alert alert-danger d-flex gap-2 align-items-start mb-0" role="alert">
                                <i class="bi bi-x-circle-fill flex-shrink-0 mt-1"></i>
                                <div><?= implode("<br>", $errors) ?></div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Alerty informacyjne -->
                    <div class="mx-3">
                        <?php if (!empty($order_notice)): ?>
                            <div class="alert alert-info d-flex gap-2 align-items-start mb-3" role="status">
                                <i class="bi bi-file-earmark-check flex-shrink-0 mt-1"></i>
                                <div><?= htmlspecialchars((string) $order_notice) ?>
                                    <?php if (!empty($order_notice_link['url'])): ?> <a class="btn btn-sm btn-primary ms-2" href="<?= ROOT . htmlspecialchars((string) $order_notice_link['url']) ?>"><i class="bi bi-envelope"></i> <?= htmlspecialchars((string) $order_notice_link['label']) ?></a><?php endif; ?></div>
                            </div>
                        <?php endif; ?>
                        <?php $hasFree = !empty(array_filter($pending ?? [], fn($o) => !empty($o['is_freebie']))); ?>
                        <?php if ($hasFree || !empty($batchCounts)): ?>
                            <?php /* [454] A-24 : les badges portent l'explication (info-bulle) ; la légende reste à un clic. */ ?>
                            <details class="small text-muted mb-3">
                                <summary>Co oznaczają oznaczenia ?</summary>
                                <?php if ($hasFree): ?>
                                <p class="mb-1 mt-2"><span class="badge bg-success"><i class="bi bi-gift-fill me-1"></i>GRATIS</span> produktów z tych zamówień <strong>nie skanuje się w kompletacji</strong> — są poza dokumentem różnic i standardową weryfikacją ilości.
                                    <span class="badge bg-warning text-dark"><i class="bi bi-plus-circle-fill me-1"></i>DOMÓWIENIE</span> zostało dołączone przez klienta po głównym zamówieniu.</p>
                                <?php endif; ?>
                                <?php if (!empty($batchCounts)): ?>
                                <p class="mb-0"><span class="badge bg-info text-dark"><i class="bi bi-diagram-2 me-1"></i>Część X / Y</span> część zamówienia podzielonego : każdą część kompletuje się i wysyła osobno.</p>
                                <?php endif; ?>
                            </details>
                        <?php endif; ?>
                    </div>

                    <!-- [454] A-39 : liste de picking au-dessus du tableau (collante), avec le nombre d'ordres cochés -->
                    <div class="at-pick-bar d-flex align-items-center justify-content-between gap-2 px-3 py-2 border-bottom">
                        <span class="text-muted small">Zaznaczone zamówienia trafią na listę kompletacyjną.</span>
                        <button class="btn btn-secondary btn-sm" type="button" onclick="getPickingList()">
                            <i class="bi bi-printer me-1"></i>Lista kompletacyjna (<span data-pick-count>0</span> zazn.) PDF
                        </button>
                    </div>

                    <!-- Tabela zamówień -->
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 at-orders" style="font-size: .875rem;">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:3%" class="ps-3">
                                        <input type="checkbox" class="form-check-input" onClick="togglePending(this)" checked aria-label="Zaznacz wszystkie zamówienia">
                                    </th>
                                    <th style="width:24%">Firma</th>
                                    <th style="width:<?= !empty($showValues) ? 22 : 31 ?>%">Opis</th>
                                    <th style="width:9%" class="text-center">Data zamówienia</th>
                                    <th style="width:9%" class="text-end">Waga</th>
                                    <?php if (!empty($showValues)): ?><th style="width:9%" class="text-end">Wartość</th><?php endif; ?>
                                    <th style="width:14%" class="text-start">Płatność</th>
                                    <th style="width:10%" class="text-end pe-3">Akcje</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php
                                // [312] Wartości (profil Finanse / CEO) : suma dnia wysyłki w nagłówku dnia.
                                // [316] Bez kolumny « Wysyłka » : data wysyłki = nagłówek dnia (bez powtarzania w każdym wierszu).
                                $cols = 7 + (!empty($showValues) ? 1 : 0);
                                $dayTotals = [];
                                // [315] Sumy na trasę w dniu wysyłki : zamówienia, kg, (Finanse / CEO) wartość według waluty.
                                $tourTotals = [];
                                foreach ($pending ?? [] as $o) {
                                    $k = $o['expected_shipping_date'] . '|' . strtoupper((string) ($o['currency'] ?? 'EUR'));
                                    $dayTotals[$k] = ($dayTotals[$k] ?? 0) + (float) ($o['order_value'] ?? 0);
                                    $t = &$tourTotals[$o['expected_shipping_date']][$o['tour'] ?? ''];
                                    $t ??= ['orders' => 0, 'kg' => 0.0, 'customers' => [], 'value' => []];
                                    $t['orders']++;
                                    $t['kg'] += (float) ($o['totalSumKg'] ?? 0);
                                    $t['customers'][(int) ($o['id_customer'] ?? 0)] = true;
                                    $cur = strtoupper((string) ($o['currency'] ?? 'EUR'));
                                    $t['value'][$cur] = ($t['value'][$cur] ?? 0) + (float) ($o['order_value'] ?? 0);
                                    unset($t);
                                }
                                $kgFmt = fn($v) => number_format((float) $v, 0, ',', ' ') . ' kg';
                                $money = fn($v, $cur) => number_format((float) $v, 2, ',', ' ') . ' ' . (strtoupper((string) $cur) === 'EUR' ? '€' : strtoupper((string) $cur));
                            ?>
                            <?php if (!empty($pending)): ?>
                                <?php for ($i = 0; $i < count($pending); $i++): ?>

                                    <?php if ($pending[$i]['expected_shipping_date'] != @$pending[$i - 1]['expected_shipping_date'] || $i == 0): ?>
                                        <tr class="table-secondary">
                                            <?php $dayKg = array_sum(array_column($tourTotals[$pending[$i]['expected_shipping_date']] ?? [], 'kg')); ?>
                                            <td colspan="<?= !empty($showValues) ? $cols - 4 : $cols - 3 ?>" class="ps-3 py-2">
                                                <i class="bi bi-calendar-event me-2 text-secondary"></i>
                                                <strong class="text-secondary">
                                                    <?= day_label_pl($pending[$i]['expected_shipping_date']) ?>
                                                </strong>
                                            </td>
                                            <!-- Waga dnia w kolumnie « Waga » -->
                                            <td class="text-end text-nowrap small py-2 at-num"><strong class="text-secondary"><?= $kgFmt($dayKg) ?></strong></td>
                                            <?php if (empty($showValues)): ?><td colspan="2"></td><?php endif; ?>
                                            <?php if (!empty($showValues)): ?>
                                                <!-- Suma dnia w kolumnie « Wartość » -->
                                                <td class="text-end text-nowrap py-2 at-num">
                                                    <span class="small text-secondary d-block">Razem</span>
                                                    <?php foreach ($dayTotals as $k => $v): [$d, $cur] = explode('|', $k); if ($d !== $pending[$i]['expected_shipping_date']) continue; ?>
                                                        <strong class="text-secondary d-block"><?= $money($v, $cur) ?></strong>
                                                    <?php endforeach; ?>
                                                </td>
                                                <td colspan="2"></td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endif; ?>

                                    <?php
                                        // [316] Trasa : podtytuł nad jej zamówieniami (zamiast etykiety w każdym wierszu), sumy w kolumnach Waga / Wartość.
                                        $dayTours = $tourTotals[$pending[$i]['expected_shipping_date']] ?? [];
                                        $tourKey = $pending[$i]['tour'] ?? '';
                                        $newTour = $i === 0 || $pending[$i]['expected_shipping_date'] != $pending[$i - 1]['expected_shipping_date'] || ($pending[$i - 1]['tour'] ?? '') !== $tourKey;
                                    ?>
                                    <?php if ($newTour && (count($dayTours) > 1 || !isset($dayTours['']))): $tt = $dayTours[$tourKey]; ?>
                                        <tr class="at-tour-sum<?= $tourKey === '' ? ' is-none' : '' ?>">
                                            <td></td>
                                            <td colspan="<?= $cols - (!empty($showValues) ? 5 : 4) ?>" class="py-1">
                                                <i class="bi bi-signpost-split me-1"></i><strong><?= htmlspecialchars($tourKey === '' ? 'Bez trasy' : $tourKey) ?></strong>
                                                <span class="at-tour-meta"><?= $tt['orders'] ?> zam. · <?= count($tt['customers']) ?> kl.</span>
                                            </td>
                                            <td class="text-end text-nowrap small py-1 at-num"><?= $kgFmt($tt['kg']) ?></td>
                                            <?php if (!empty($showValues)): ?>
                                                <td class="text-end text-nowrap py-1 at-num at-tour-val"><?php foreach ($tt['value'] as $cur => $v): ?><span class="d-block"><?= $money($v, $cur) ?></span><?php endforeach; ?></td>
                                            <?php endif; ?>
                                            <td colspan="2"></td>
                                        </tr>
                                    <?php endif; ?>

                                    <?php
                                        $rowClass  = '';
                                        $rowBorder = '';
                                        if (!empty($pending[$i]['is_freebie'])) {
                                            $rowClass  = 'table-success';
                                            $rowBorder = ($pending[$i]['order_type'] ?? 'STANDARD') === 'SUPPLEMENT'
                                                ? 'border-start border-warning border-3'
                                                : 'border-start border-success border-3';
                                        } elseif (!empty($pending[$i]['order_batch_key'])) {
                                            $rowClass  = 'table-info';
                                            $rowBorder = 'border-start border-info border-3';
                                        }
                                    ?>
                                    <tr class="<?= $rowClass ?> <?= $rowBorder ?>">

                                        <!-- Checkbox -->
                                        <td class="ps-3">
                                            <input type="checkbox" class="form-check-input" name="order[]" aria-label="Na listę kompletacyjną — <?= htmlspecialchars((string) $pending[$i]['company']) ?>"
                                                   value="<?= $pending[$i]['id'] ?>" checked>
                                        </td>

                                        <!-- Firma -->
                                        <td>
                                            <?php if (!empty($pending[$i]['is_freebie']) && ($pending[$i]['order_type'] ?? 'STANDARD') === 'SUPPLEMENT'): ?>
                                                <i class="bi bi-gift-fill text-success me-1"></i>
                                                <strong><?= htmlspecialchars($pending[$i]['company']) ?></strong>
                                                <span class="badge bg-success ms-1" title="Gratis : produktów nie skanuje się w kompletacji, poza dokumentem różnic">GRATIS</span>
                                                <span class="badge bg-warning text-dark ms-1" title="Domówienie : dołączone przez klienta po głównym zamówieniu">DOMÓWIENIE</span>
                                            <?php elseif (!empty($pending[$i]['is_freebie'])): ?>
                                                <i class="bi bi-gift-fill text-success me-1"></i>
                                                <strong><?= htmlspecialchars($pending[$i]['company']) ?></strong>
                                                <span class="badge bg-success ms-1" title="Gratis : produktów nie skanuje się w kompletacji, poza dokumentem różnic">GRATIS</span>
                                            <?php elseif (!empty($pending[$i]['order_batch_key'])): ?>
                                                <i class="bi bi-diagram-2 text-info me-1"></i>
                                                <?= htmlspecialchars($pending[$i]['company']) ?>
                                                <span class="badge bg-info text-dark ms-1"
                                                      title="Zamówienie podzielone : każdą część kompletuje się i wysyła osobno. Klucz grupy: <?= htmlspecialchars($pending[$i]['order_batch_key']) ?>">
                                                    <i class="bi bi-diagram-2 me-1"></i>Część <?= $pending[$i]['batch_index'] ?> / <?= $pending[$i]['batch_total'] ?>
                                                </span>
                                            <?php elseif(($pending[$i]['order_type'] ?? 'STANDARD') === 'SUPPLEMENT'): ?>
                                                <i class="bi bi-plus-circle-fill text-warning me-1"></i>
                                                <?= htmlspecialchars($pending[$i]['company']) ?>
                                                <span class="badge bg-warning text-dark ms-1">DOMÓWIENIE</span>
                                            <?php else: ?>
                                                <?= htmlspecialchars($pending[$i]['company']) ?>
                                            <?php endif; ?>
                                            <?php if (!empty($pending[$i]['proforma_quantity_difference'])): ?>
                                                <span class="badge bg-danger ms-1" title="Ilości produktów w zamówieniu różnią się od ilości na proformie">
                                                    Różnica ilości względem proformy
                                                </span>
                                            <?php endif; ?>
                                        </td>

                                        <!-- Opis -->
                                        <td class="text-muted">
                                            <?= htmlspecialchars($pending[$i]['order_description'] ?? '') ?>
                                            <?php /* Étape envoyée à la boutique (Bin/shipments_retry.php --statuses : liste de compléments → W przygotowaniu). */ ?>
                                            <?php /* Commande attendue par la boutique du franchisé : même règle que InTransitPusher::shopOrder. */
                                            $shopOrder = (int) ($pending[$i]['integrated_customer'] ?? 0) === 1 && trim((string) ($pending[$i]['reference'] ?? '')) !== '';
                                            $stage = (string) ($pending[$i]['shipment_stage'] ?? 'NEW');
                                            if ($stage !== 'NEW'): ?>
                                                <div class="small mt-1"><span class="at-pill"><?= $shopOrder ? 'Sklep' : 'Etap' ?> : <?= htmlspecialchars(\App\Domain\Client\Order\CustomerOrderStatus::STAGES[$stage] ?? $stage) ?></span></div>
                                            <?php endif; ?>
                                        </td>

                                        <!-- Data zamówienia -->
                                        <td class="text-nowrap text-muted small text-center">
                                            <?= $pending[$i]['create_date'] ?>
                                            <br>
                                            <?= $pending[$i]['create_order_time'] ?>
                                        </td>


                                        <!-- Waga -->
                                        <td class="text-end text-nowrap small at-num">
                                            <?= number_format((float) ($pending[$i]['totalSumKg'] ?? 0), 2, ',', ' ') ?> kg
                                        </td>

                                        <?php
                                            $idProforma    = $pending[$i]['id_proforma'];
                                            $proformaPaid  = !is_null($idProforma) && strtolower(trim((string) ($pending[$i]['proforma_status'] ?? ''))) === 'paid';
                                            $proformaStale = !is_null($idProforma) && !empty($pending[$i]['proforma_stale']);
                                            $isSupplement  = ($pending[$i]['order_type'] ?? 'STANDARD') === 'SUPPLEMENT';
                                        ?>
                                        <?php if (!empty($showValues)): ?>
                                        <!-- [312] Wartość netto (profil Finanse / CEO) -->
                                        <td class="text-end text-nowrap fw-semibold at-num">
                                            <?= !empty($pending[$i]['is_freebie']) ? '<span class="text-muted">gratis</span>' : $money($pending[$i]['order_value'] ?? 0, $pending[$i]['currency'] ?? 'EUR') ?>
                                        </td>
                                        <?php endif; ?>
                                        <?php
                                            // [462] A-18 : stan płatności słowem + link do Przypomnień płatności (jedyne miejsce « Oznacz jako opłacone »).
                                            // Dawny przełącznik zostaje tylko dla tych, którzy nie widzą Przypomnień, i dla proformy zarchiwizowanej
                                            // (poza listą Przypomnień) — zapis przez ten sam ProformaPaidService.
                                            $payState   = !is_null($idProforma) ? ($paymentStates[(int) $idProforma] ?? null) : null;
                                            $payLegacy  = empty($remindersPage) || !empty($payState['archived']);
                                        ?>
                                        <!-- [312] Płatność ; [462] stan + link (dawny przełącznik : patrz $payLegacy) -->
                                        <td class="text-start">
                                            <?php if (!empty($pending[$i]['is_freebie'])): ?>
                                                <span class="at-pill at-pill-muted">Gratis</span>
                                            <?php elseif (is_null($idProforma)): ?>
                                                <span class="at-pill at-pill-muted" title="Najpierw wystaw proformę (menu „⋯”)">Brak proformy</span>
                                            <?php elseif (!$payLegacy): ?>
                                                <?php
                                                    $payLevel = (int) ($payState['level'] ?? 0);
                                                    $payOver  = (int) ($payState['days_over'] ?? 0);
                                                    $payTitle = $payLevel ? 'Wysłane przypomnienia : ' . $payLevel . '/5' : 'Jeszcze bez przypomnień';
                                                ?>
                                                <?php if ($payState['paid'] ?? $proformaPaid): ?>
                                                    <span class="at-pill at-pill-ok" data-pay-state="paid">Opłacona</span>
                                                <?php elseif (!empty($payState['cancelled'])): ?>
                                                    <span class="at-pill at-pill-muted" data-pay-state="cancelled">Proforma anulowana</span>
                                                <?php else: ?>
                                                    <?php if ($payOver > 0): ?>
                                                        <span class="tag-stop" data-pay-state="overdue" title="<?= $payTitle ?>">Nieopłacona · po terminie <?= $payOver ?> <?= $payOver === 1 ? 'dzień' : 'dni' ?></span>
                                                    <?php elseif ($payLevel > 0): ?>
                                                        <span class="tag-warn" data-pay-state="reminded">Nieopłacona · przypomnienie <?= $payLevel ?>/5</span>
                                                    <?php else: ?>
                                                        <span class="tag-warn" data-pay-state="unpaid" title="<?= $payTitle ?>">Nieopłacona</span>
                                                    <?php endif; ?>
                                                    <?php if (($payState['part_paid'] ?? 0) > 0): ?>
                                                        <div class="small">wpłacono <?= number_format($payState['part_paid'], 2, ',', ' ') ?> · zostaje <?= number_format($payState['balance'], 2, ',', ' ') ?> €</div>
                                                    <?php endif; ?>
                                                    <div><a class="small at-pay-link" href="<?= ROOT ?>/communication/payment-reminders?proforma=<?= (int) $idProforma ?>">Przypomnienia płatności <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <div class="at-pay">
                                                    <label class="at-pay-switch" title="Opłacona / nieopłacona">
                                                        <input type="checkbox" role="switch" data-paid-toggle="<?= (int) $pending[$i]['id'] ?>" <?= $proformaPaid ? 'checked' : '' ?>
                                                               aria-label="Proforma opłacona">
                                                        <span class="at-pay-track"></span>
                                                        <span class="at-pay-text" data-paid-text><?= $proformaPaid ? 'Opłacona' : 'Nieopłacona' ?></span>
                                                    </label>
                                                    <button type="button" class="at-pay-remind" data-remind="<?= (int) $pending[$i]['id'] ?>" data-doc="<?= htmlspecialchars((string) ($pending[$i]['company'] ?? '')) ?>"
                                                            title="Wyślij ponownie przypomnienie o płatności (e-mail albo SMS)" <?= $proformaPaid ? 'hidden' : '' ?>><i class="bi bi-send"></i></button>
                                                </div>
                                                <?php $last = $lastReminders[(int) $idProforma] ?? null; ?>
                                                <?php if ($last && !$proformaPaid): ?>
                                                    <div class="small text-muted" data-last-reminder>przyp. <?= date('d.m H:i', strtotime((string) $last['at'])) ?> · <?= $last['channel'] === 'sms' ? 'SMS' : 'e-mail' ?></div>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                            <?php if ($proformaStale && empty($pending[$i]['is_freebie'])): ?>
                                                <span class="at-pill at-pill-danger mt-1" title="Zamówienie zostało zmienione po wystawieniu proformy">Proforma nieaktualna</span>
                                            <?php endif; ?>
                                        </td>

                                        <!-- Akcje: jedna główna + menu „⋯” -->
                                        <td class="text-end pe-3">
                                            <div class="at-actions">
                                                <?php if (is_null($pending[$i]['id_wdt'])): ?>
                                                    <a href="<?= ROOT ?>/client-orders/<?= $pending[$i]['id'] ?>/edit" class="btn btn-sm btn-primary">Edytuj</a>
                                                <?php elseif (!is_null($idProforma)): ?>
                                                    <button class="btn btn-sm btn-primary" type="button" onclick="generateProforma(<?= (int) $idProforma ?>)">Proforma</button>
                                                <?php endif; ?>
                                                <div class="at-more">
                                                    <button type="button" class="at-more-toggle" aria-haspopup="menu" aria-expanded="false" aria-label="Więcej akcji" title="Więcej akcji"><i class="bi bi-three-dots"></i></button>
                                                    <div class="at-more-menu" role="menu" hidden>
                                                        <div class="at-more-head">Proforma</div>
                                                        <?php if (is_null($idProforma)): ?>
                                                            <button type="button" role="menuitem" onclick="insertAndGenerateProforma(<?= $pending[$i]['id'] ?>, this)"><i class="bi bi-file-earmark-plus"></i>Wystaw proformę</button>
                                                        <?php else: ?>
                                                            <button type="button" role="menuitem" onclick="generateProforma(<?= (int) $idProforma ?>)"><i class="bi bi-file-earmark-text"></i>Pobierz proformę (PDF)</button>
                                                            <a role="menuitem" href="<?= ROOT ?>/communication/compose/proforma/<?= (int) $idProforma ?>"><i class="bi bi-envelope"></i>Przygotuj e-mail</a>
                                                            <?php if ($proformaStale): ?>
                                                                <button type="button" role="menuitem" onclick="regenerateProforma(<?= (int) $pending[$i]['id'] ?>)"><i class="bi bi-arrow-repeat"></i>Wygeneruj nową proformę</button>
                                                            <?php endif; ?>
                                                            <?php if (!$payLegacy && empty($pending[$i]['is_freebie']) && ($payState['paid'] ?? $proformaPaid)): ?>
                                                                <?php /* [462] Dawny przełącznik pozwalał cofnąć « opłacona » (pomyłka) : ten sam zapis, tu w menu, z potwierdzeniem. */ ?>
                                                                <button type="button" role="menuitem" data-unpay="<?= (int) $pending[$i]['id'] ?>"
                                                                        data-at-confirm="Cofnąć « opłacona » ? Proforma wróci do « nieopłacona » : znów w Przypomnieniach płatności (także automatycznych), a jej pozycje znów pójdą za zmianami zamówienia. Wpłata zapisana w Płatnościach dnia zostaje bez zmian." data-at-confirm-ok="Cofnij">
                                                                    <i class="bi bi-arrow-counterclockwise"></i>Cofnij « opłacona » (pomyłka)
                                                                </button>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                        <hr>
                                                        <div class="at-more-head">Zamówienie</div>
                                                        <?php if ($isSupplement): ?>
                                                            <button type="button" role="menuitem" onclick="pushSupplement(<?= $pending[$i]['id'] ?>, this)"
                                                                    data-at-confirm="Wysłać domówienie ponownie do panelu klienta?" data-at-confirm-ok="Wyślij">
                                                                <i class="bi bi-box-arrow-up-right"></i>Wyślij domówienie ponownie
                                                                <?php if (($pending[$i]['supplement_push_status'] ?? '') === 'sent'): ?>
                                                                    <span class="at-pill at-pill-ok ms-auto">wysłane</span>
                                                                <?php elseif (($pending[$i]['supplement_push_status'] ?? '') === 'failed'): ?>
                                                                    <span class="at-pill at-pill-danger ms-auto">błąd</span>
                                                                <?php endif; ?>
                                                            </button>
                                                        <?php endif; ?>
                                                        <?php foreach (\App\Domain\Client\Order\CustomerOrderStatus::STAGES as $code => $label): if ($code === $stage) continue; ?>
                                                            <button type="button" role="menuitem" onclick="setOrderStage(<?= (int) $pending[$i]['id'] ?>, '<?= $code ?>', this)"<?php if ($shopOrder): ?>
                                                                    data-at-confirm="Zmienić etap na « <?= $label ?> »? Sklep klienta zobaczy go od razu." data-at-confirm-ok="Zmień"<?php endif; ?>>
                                                                <i class="bi bi-flag"></i>Etap : <?= $label ?>
                                                            </button>
                                                        <?php endforeach; ?>
                                                        <?php /* Wyślij dzień oznacza zamówienia dnia jako wysłane i powiadamia sklep ; tu : wysyłka poza asystentem (bez WDT). Sklep franczyzy musi dostać dane dostawy, więc wybiera się fakturę. */ ?>
                                                        <?php if ($shopOrder): ?>
                                                        <button type="button" role="menuitem" onclick="shipWithInvoice(<?= (int) $pending[$i]['id'] ?>, this)"><i class="bi bi-receipt"></i>Wyślij z fakturą (bez WDT)…</button>
                                                        <?php else: ?>
                                                        <button type="button" role="menuitem" onclick="updateStatus(<?= $pending[$i]['id'] ?>, this)"
                                                                data-at-confirm="Oznaczyć zamówienie jako wysłane?" data-at-confirm-ok="Oznacz">
                                                            <i class="bi bi-check2-circle"></i>Oznacz jako wysłane
                                                        </button>
                                                        <?php endif; ?>
                                                        <button type="button" role="menuitem" data-shop-order="<?= $shopOrder ? 1 : 0 ?>" onclick="archiveOrder(<?= $pending[$i]['id'] ?>, this)"><i class="bi bi-archive"></i>Archiwizuj…</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>

                                    </tr>
                                <?php endfor; ?>

                            <?php else: ?>
                                <tr>
                                    <td colspan="<?= $cols ?>" class="text-center text-muted py-5">
                                        <i class="bi bi-inbox fs-1 d-block mb-2 opacity-25"></i>
                                        Brak oczekujących zamówień
                                    </td>
                                </tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>


                </form>
            </div>
        </div>
    </section>
</div>


<?php $this->view("page_components/footer"); ?>

<script>

    function togglePending(source) {
        checkboxes = document.getElementsByName('order[]');
        for (var i = 0, n = checkboxes.length; i < n; i++) {
            checkboxes[i].checked = source.checked;
            if (i === n - 1 && typeof refreshPickCount === 'function') setTimeout(refreshPickCount, 0);
        }
    }

    function loadOrdersFromFranchise(){
        Swal.fire({
            title: 'Potwierdzenie',
            text: "Czy na pewno chcesz pobrać nowe zamówienia z systemu franczyzowego?",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Tak, pobierz',
            cancelButtonText: 'Anuluj'
        }).then((result) => {
            if (result.isConfirmed) {
                // Pokazanie loadera
                Swal.fire({
                    title: 'Proszę czekać',
                    text: 'Trwa pobieranie zamówień...',
                    allowOutsideClick: false,
                    didOpen: () => {
                        Swal.showLoading()
                    }
                });

                api(`/ajax/client-orders/fetch-from-franchise`, {
                    method: "POST"
                })
                .then(data => {
                    Swal.close(); // Zamknięcie loadera
                    // [445] Bilan ligne par ligne (commandes refusées et boutiques en erreur, avec la raison) ;
                    // avertissement s'il y a un échec, information si un passage est déjà en cours.
                    // [448] Réponse sans bilan (page HTML, proxy, session expirée, serveur en mise à jour) : une erreur avec sa
                    // cause probable, jamais « Sukces » ni un message vide.
                    if (!data.message && (!data.ok || !data.report)) {
                        const st = data.status || 0;
                        data.ok = false;
                        data.message = (st === 401 || st === 403 || (st >= 200 && st < 300))
                            ? 'Sesja wygasła albo brak uprawnień — odśwież stronę i zaloguj się ponownie (HTTP ' + st + ').'
                            : (st === 502 || st === 503 || st === 504)
                                ? 'Serwer nie odpowiedział na czas (HTTP ' + st + ') : sklepy odpowiadają zbyt wolno albo serwer jest właśnie aktualizowany. Spróbuj ponownie za kilka minut ; szczegóły : Stan wysyłek › Sklepy.'
                                : 'Błąd serwera (HTTP ' + st + ') — pobieranie nie zostało wykonane. Szczegóły : Stan wysyłek › Sklepy.';
                    }
                    const r = data.report || {};
                    const warn = data.ok && ((r.failed || 0) > 0 || (r.errors || []).length > 0);
                    const html = String(data.message || (data.ok ? 'Zamówienia zostały pobrane.' : 'Wystąpił błąd podczas pobierania zamówień.'))
                        .replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c])).replace(/\n/g, '<br>');
                    Swal.fire({
                        title: data.busy ? 'Pobieranie trwa' : (data.ok ? (warn ? 'Pobrano — z błędami' : 'Sukces') : 'Błąd'),
                        html: '<div style="text-align:left">' + html + '</div>',
                        icon: data.busy ? 'info' : (data.ok ? (warn ? 'warning' : 'success') : 'error'),
                    }).then(() => {
                        if (data.ok) location.reload(); // Odświeżenie strony
                        else document.dispatchEvent(new Event('synchronization:refresh'));
                    });
                })
                .catch(error => {
                    Swal.close(); // Zamknięcie loadera
                    // [448] Pas de réponse du tout (réseau coupé, serveur injoignable) : dit tel quel.
                    Swal.fire(
                        'Błąd',
                        'Brak połączenia z serwerem — sprawdź internet i spróbuj ponownie. (' + (error && error.message ? error.message : 'sieć') + ')',
                        'error'
                    );
                    console.error('Error:', error);
                });
            }
        });
    }

    function validateZeroValue(input) {
        if (input.value === "0") {
            input.classList.add("is-invalid")
            console.log("X");
        } else {
            if (input.classList.contains("is-invalid")) input.classList.remove("is-invalid");
        }
    }

    async function insertAndGenerateProforma(idOrder, btn) {

        const confirmResult = await Swal.fire({
            title: "Potwierdzenie",
            text: "Czy na pewno chcesz wygenerować proformę dla tego zamówienia?",
            icon: "warning",
            showCancelButton: true,
            confirmButtonText: "Tak",
            cancelButtonText: "Anuluj"
        });
        if (!confirmResult.isConfirmed) {
            return;
        }

        btn.disabled = true;

        // Zapisz wysyłkę
        const res = await api(`/ajax/client-orders/${idOrder}/proforma`, {
            method: "POST"
        });

        if (res.ok) {
            Swal.fire({
                icon: "success",
                title: "Zapisano",
                text: res.message
            });

            // Pobierz dokumenty, przekazując ID nowej wysyłki
            await downloadPDF(`/ajax/proforma-documents/${res.id}/document`);

            //reload after 1 sec
            await new Promise(resolve => setTimeout(resolve, 1000));
            // Odśwież stronę po zakończeniu
            location.reload();
        } else {
            Swal.fire({
                icon: "error",
                title: "Błąd",
                text: res.message || "Nie udało się wystawić proformy. Odśwież listę i spróbuj ponownie."
            });
            btn.disabled = false;
        }
    }

    function generateProforma(idProforma){
        downloadPDF(`/ajax/proforma-documents/${idProforma}/document`);
    }

    // Proforma zapłacona częściowo : pytanie z brakującą kwotą, zanim zostanie zamknięta jako opłacona.
    const askPartial = async (text) => (await Swal.fire({title: 'Brakuje części kwoty', text, icon: 'warning', showCancelButton: true, confirmButtonText: 'Zamknij bez reszty', cancelButtonText: 'Anuluj', focusCancel: true})).isConfirmed;

    // [312] Płatność : przełącznik (bez przeładowania) i przypomnienie e-mail / SMS.
    document.querySelectorAll('[data-paid-toggle]').forEach((box) => box.addEventListener('change', async () => {
        const paid = box.checked;
        box.disabled = true;
        let r = await api(`/ajax/client-orders/${box.dataset.paidToggle}/paid`, {method: 'POST', data: {paid}});
        if (!r.ok && r.data && r.data.partial && (await askPartial(r.data.message))) r = await api(`/ajax/client-orders/${box.dataset.paidToggle}/paid`, {method: 'POST', data: {paid, close_balance: true}});
        else if (!r.ok && r.data && r.data.partial) { box.checked = !paid; box.disabled = false; return; }
        box.disabled = false;
        const cell = box.closest('td');
        if (!r.ok) {
            box.checked = !paid;
            await Swal.fire('Błąd', (r.data && r.data.message) || 'Nie udało się zapisać płatności.', 'error');
            return;
        }
        cell.querySelector('[data-paid-text]').textContent = paid ? 'Opłacona' : 'Nieopłacona';
        const remind = cell.querySelector('[data-remind]');
        if (remind) remind.hidden = paid;
        const last = cell.querySelector('[data-last-reminder]');
        if (last) last.hidden = paid;
    }));
    // [462] Cofnięcie « opłacona » (menu « ⋯ ») : potwierdzenie przez data-at-confirm, zapis jak dawny przełącznik.
    document.querySelectorAll('[data-unpay]').forEach((btn) => btn.addEventListener('click', async () => {
        btn.disabled = true;
        const r = await api(`/ajax/client-orders/${btn.dataset.unpay}/paid`, {method: 'POST', data: {paid: false}});
        btn.disabled = false;
        if (!r.ok) { await Swal.fire('Błąd', (r.data && r.data.message) || 'Nie udało się zapisać płatności.', 'error'); return; }
        window.location.reload();
    }));
    document.querySelectorAll('[data-remind]').forEach((btn) => btn.addEventListener('click', async () => {
        const choice = await Swal.fire({
            title: 'Przypomnienie o płatności',
            html: `<p class="mb-1">${btn.dataset.doc.replace(/[&<>"']/g, '')}</p><p class="small text-muted mb-0">E-mail : kolejny poziom przypomnienia proformy (1–5) z PDF, w języku klienta. SMS : krótka wiadomość na telefon z fiche klienta.</p>`,
            showDenyButton: true, showCancelButton: true,
            confirmButtonText: '<i class="bi bi-envelope"></i> E-mail', denyButtonText: '<i class="bi bi-phone"></i> SMS', cancelButtonText: 'Anuluj',
        });
        if (choice.isDismissed) return;
        const channel = choice.isConfirmed ? 'email' : 'sms';
        btn.disabled = true;
        const r = await api(`/ajax/client-orders/${btn.dataset.remind}/remind`, {method: 'POST', data: {channel}});
        btn.disabled = false;
        const message = (r.data && r.data.message) || (r.ok ? 'Wysłano.' : 'Nie udało się wysłać przypomnienia.');
        await Swal.fire(r.ok ? 'Wysłano' : 'Błąd', message, r.ok ? 'success' : 'error');
        if (r.ok) {
            const cell = btn.closest('td');
            let last = cell.querySelector('[data-last-reminder]');
            if (!last) { last = document.createElement('div'); last.className = 'small text-muted'; last.dataset.lastReminder = ''; btn.closest('.at-pay').after(last); }
            const d = new Date();
            last.textContent = `przyp. ${String(d.getDate()).padStart(2, '0')}.${String(d.getMonth() + 1).padStart(2, '0')} ${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')} · ${channel === 'sms' ? 'SMS' : 'e-mail'}`;
        }
    }));

    async function markProformaPaid(idProforma) {
        const confirmation = await Swal.fire({
            title: 'Oznaczyć proformę jako opłaconą?',
            text: 'Po potwierdzeniu jej pozycje nie będą już synchronizowane z edytowanym zamówieniem.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Tak, płatność otrzymana',
            cancelButtonText: 'Anuluj'
        });
        if (!confirmation.isConfirmed) return;

        let response = await api(`/ajax/proforma-documents/${idProforma}/paid`, { method: 'POST' });
        if (!response.ok && response.data && response.data.partial) {
            if (!(await askPartial(response.data.message))) return;
            response = await api(`/ajax/proforma-documents/${idProforma}/paid`, { method: 'POST', data: { close_balance: true } });
        }
        if (!response.ok) {
            await Swal.fire('Błąd', response.message || 'Nie udało się oznaczyć proformy jako opłaconej.', 'error');
            return;
        }
        await Swal.fire('Zapisano', response.message || 'Proforma została oznaczona jako opłacona.', 'success');
        window.location.reload();
    }

    async function regenerateProforma(idOrder) {
        const confirmation = await Swal.fire({
            title: 'Wygenerować nową proformę?',
            text: 'Obecna nieopłacona proforma zostanie anulowana. Nowy dokument będzie zawierał aktualne pozycje zamówienia.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Tak, wygeneruj',
            cancelButtonText: 'Anuluj'
        });
        if (!confirmation.isConfirmed) return;

        const response = await api(`/ajax/client-orders/${idOrder}/proforma/regenerate`, { method: 'POST' });
        if (!response.ok) {
            await Swal.fire('Błąd', response.message || 'Nie udało się wygenerować nowej proformy.', 'error');
            return;
        }
        await Swal.fire('Zapisano', response.message || 'Nowa proforma została wygenerowana.', 'success');
        window.location.reload();
    }

    function addToTable(btn, input_name) {
        const row = btn.parentNode.parentNode;
        const product_select = row.querySelectorAll("select")[0];
        const id_product = product_select.value;
        const product_name = product_select[product_select.selectedIndex].innerText;
        const quantityInput = row.querySelectorAll("input[type='number']")[0];
        const quantity = quantityInput.value;
        const target_body = row.parentNode.parentNode.querySelectorAll("tbody")[0];

        for (let i = 0; i < target_body.rows.length; i++) {
            if (target_body.rows[i].cells[0].innerText === product_name) {
                return;
            }
        }

        let insertedRow = target_body.insertRow(target_body.rows.length);
        const cell0 = insertedRow.insertCell(0);
        const cell1 = insertedRow.insertCell(1);
        const cell2 = insertedRow.insertCell(2);
        cell0.innerHTML = `${product_name}`
        cell1.innerHTML = `<input type="number" class="form-control" value="${quantity}" name="${input_name}[${id_product}]" onkeyup="validateZeroValue(this)">`
        cell2.innerHTML = `<button class="btn btn-danger" type="button" onclick="removeRow(this)">X</button>`;

        product_select.selectedIndex = 0;
        quantityInput.value = "";
    }

    function removeRow(btn) {
        const row = btn.parentNode.parentNode;
        row.parentNode.removeChild(row);
    }

    // [454] Nombre d'ordres cochés dans la barre « Lista kompletacyjna ».
    function refreshPickCount() {
        const n = document.querySelectorAll('input[name="order[]"]:checked').length;
        document.querySelectorAll('[data-pick-count]').forEach(el => el.textContent = n);
    }
    document.addEventListener('change', (e) => { if (e.target.matches('input[name="order[]"], th input[type=checkbox]')) refreshPickCount(); });
    document.addEventListener('DOMContentLoaded', refreshPickCount);

    async function getPickingList() {
        const checkboxes = document.querySelectorAll('input[name="order[]"]:checked');
        if (checkboxes.length === 0) {
            showSnack(false, "Zaznacz przynajmniej jedno zamówienie.");
            return;
        }

        const ids = Array.from(checkboxes).map(checkbox => checkbox.value);


        downloadPDF(
            `/ajax/client-orders/picking-list`,
            ids,
            "orders.pdf",
            "POST"
        )
    }

    // Une livraison groupée (WDT) ferme plusieurs commandes : la liste est relue.
    function orderLeft(response, row) {
        showSnack(true, null, response.message);
        if ((response.order_ids || []).length > 1) setTimeout(() => location.reload(), 1200); else row?.remove();
    }

    async function updateStatus(idOrder, btn) {
        btn.disabled = true;
        try {
            const response = await api(`/ajax/client-orders/${idOrder}`, { method: 'PATCH', data: { status: <?= (int) $orderStatusCodes['in_transit'] ?> } });
            if (response.ok) return orderLeft(response, btn.closest('tr'));
            showSnack(false, response.message);
        } catch (error) {
            showSnack(false);
        } finally {
            btn.disabled = false;
        }
    }

    async function setOrderStage(idOrder, stage, btn) {
        btn.disabled = true;
        try {
            const response = await api(`/ajax/client-orders/${idOrder}/stage`, { method: 'POST', data: { stage } });
            showSnack(response.ok, response.message, response.message);
            if (response.ok) setTimeout(() => location.reload(), 900);
        } catch (error) {
            showSnack(false);
        } finally {
            btn.disabled = false;
        }
    }

    // Commande d'un franchisé sans WDT : la boutique reçoit le contenu d'une facture ordinaire (une livraison sans palettes).
    async function shipWithInvoice(idOrder, btn) {
        const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
        const url = `/ajax/client-orders/${idOrder}/shop-dispatch`;
        const refuse = (response) => Swal.fire({ icon: 'warning', title: 'Nie wysłano', html: `<p>${esc(response.message || 'Nie udało się. Spróbuj ponownie.')}</p>
            <p class="small text-muted mb-0">Zwykła droga : <a href="<?= ROOT ?>/shipping/wizard">Wyślij dzień</a> tworzy WZ, CMR i WDT oraz sam powiadamia sklep.</p>` });
        const row = btn.closest('tr');
        btn.disabled = true;
        try {
            const list = await api(url);
            if (!list.ok) return refuse(list);
            const choice = await Swal.fire({
                title: 'Wybierz fakturę tej dostawy',
                text: 'Sklep dostanie wszystkie pozycje faktury jako jedną dostawę bez palet. WZ, CMR i WDT nie powstaną.',
                input: 'select',
                inputOptions: new Map(list.preview.invoices.map((i) => [String(i.id), `${esc(i.doc_num)} · ${esc(String(i.invoiced_date || '').slice(0, 10))}`])),
                inputPlaceholder: 'Faktura…',
                inputValidator: (v) => v ? undefined : 'Wybierz fakturę.',
                showCancelButton: true, confirmButtonText: 'Dalej', cancelButtonText: 'Anuluj'
            });
            if (!choice.isConfirmed) return;
            const details = await api(`${url}?invoice_id=${encodeURIComponent(choice.value)}`);
            if (!details.ok) return refuse(details);
            const p = details.preview;
            const confirmed = await Swal.fire({
                title: 'Wysłać dane dostawy do sklepu?',
                html: `<p class="mb-1">Zamówienie <strong>${esc(p.orders[0].reference)}</strong>, faktura <strong>${esc(p.wdt_number)}</strong>, pozycji : ${esc(p.lines)}.</p>
                    <p class="small text-muted mb-0">Zamówienie przejdzie do « W transporcie ». Tej faktury nie można użyć do drugiej dostawy.</p>`,
                icon: 'question', showCancelButton: true, confirmButtonText: 'Wyślij', cancelButtonText: 'Anuluj'
            });
            if (!confirmed.isConfirmed) return;
            const response = await api(url, { method: 'POST', data: { invoice_id: p.invoice_id, confirmation: p.confirmation } });
            if (!response.ok) return refuse(response);
            orderLeft(response, row);
        } catch (error) {
            showSnack(false);
        } finally {
            btn.disabled = false;
        }
    }

    async function archiveOrder(idOrder, button) {
        const result = await Swal.fire({
            title: 'Archiwizacja zamówienia',
            text: 'Czy zamówienie zostało wysłane do klienta? « Nie » archiwizuje je jako niewysłane i anuluje jego nieopłaconą proformę. Można je potem przywrócić w Archiwum.',
            icon: 'question',
            showCancelButton: true,
            showDenyButton: true,
            confirmButtonText: 'Tak, wysłano',
            denyButtonText: 'Nie, nie wysłano',
            cancelButtonText: 'Anuluj'
        });
        if (!result.isConfirmed && !result.isDenied) return;
        // La boutique du franchisé attend la livraison : envoi avec une facture, pas un simple changement de statut.
        if (result.isConfirmed && button.dataset.shopOrder === '1') return shipWithInvoice(idOrder, button);

        const status = result.isConfirmed
            ? <?= (int) $orderStatusCodes['in_transit'] ?>
            : <?= (int) $orderStatusCodes['archived'] ?>;
        button.disabled = true;
        try {
            const response = await api(`/ajax/client-orders/${idOrder}`, {
                method: 'PATCH',
                data: { status }
            });
            if (response.ok) return orderLeft(response, button.closest('tr'));
            showSnack(false, response.error || response.message || 'Nie udało się zarchiwizować zamówienia.');
        } catch (error) {
            console.error('Archive order error:', error);
            showSnack(false, 'Nie udało się zarchiwizować zamówienia.');
        } finally {
            button.disabled = false;
        }
    }


    function pushSupplement(id_order, btn) {
        btn.disabled = true;
        api(`/ajax/client-orders/${id_order}/push-supplement`, {
            method: 'POST',
            data: {id_order}
        })
        .then(data => {
            showSnack(data.ok, data.message || 'Domówienie nie dotarło do sklepu. Spróbuj ponownie.', data.message);
            btn.disabled = false;
        })
        .catch(() => { showSnack(false, 'Brak połączenia z serwerem. Spróbuj ponownie.'); btn.disabled = false; });
    }

</script>

<style>
/* [312] Płatność zamówienia : przełącznik + przypomnienie. */
.at-pay{display:inline-flex;align-items:center;gap:6px}
.at-pay-switch{display:inline-flex;align-items:center;gap:6px;cursor:pointer;margin:0;font-size:.8rem;white-space:nowrap}
.at-pay-switch input{position:absolute;opacity:0;width:1px;height:1px}
.at-pick-bar{position:sticky;top:0;z-index:3;background:#fff}
/* [454] A-49 : cibles tactiles de 44 px sur les lignes (interrupteur de paiement, relance). */
.at-pay-switch{min-height:44px}
.at-pay-track{position:relative;width:34px;height:20px;border-radius:999px;background:#d9d3cd;transition:background .15s}
.at-pay-track::after{content:'';position:absolute;top:2px;left:2px;width:16px;height:16px;border-radius:50%;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.25);transition:transform .15s}
.at-pay-switch input:checked + .at-pay-track{background:#2E7D4F}
.at-pay-switch input:checked + .at-pay-track::after{transform:translateX(14px)}
.at-pay-switch input:focus-visible + .at-pay-track{outline:2px solid #8D1D2C;outline-offset:2px}
.at-pay-switch input:checked ~ .at-pay-text{color:#2E7D4F;font-weight:600}
.at-tour-sum td{background:#FBF7F5;border-bottom:1px solid #EFE8DF;font-size:.82rem;color:#44403C}
.at-tour-sum.is-none td{color:#78716C}
.at-tour-sum .at-tour-meta{color:#78716C;margin-left:8px}
.at-tour-sum .at-tour-val{font-weight:700;color:#8D1D2C}
.at-orders td,.at-orders th{vertical-align:middle}
.at-orders .at-num{font-variant-numeric:tabular-nums}
.at-orders thead th{white-space:nowrap}
.at-pay-switch input:not(:checked) ~ .at-pay-text{color:#B45309;font-weight:600}
.at-pay-remind{border:1px solid #e3ddd8;background:#fff;border-radius:8px;width:44px;height:44px;display:inline-grid;place-items:center;color:#8D1D2C}
.at-pay-remind:hover{background:#fbf3f3}
.at-pay-remind[hidden]{display:none}
</style>
