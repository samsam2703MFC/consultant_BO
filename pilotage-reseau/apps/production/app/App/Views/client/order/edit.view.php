<?php $this->view("page_components/header"); ?>
    <div class="page-heading">
        <div class="page-title">
            <div class="row">
                <div class="col-12 col-md-6 order-md-1 order-last">
                    <h3>Edycja zamówienia</h3>
                    <p class="text-subtitle text-muted">Edytuj szczegóły zamówienia i produkty</p>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="<?=ROOT?>">Dashboard</a></li>
                            <li class="breadcrumb-item"><a href="<?=ROOT?>/client-orders">Zamówienia</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Edycja
                            </li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>
        <section class="section">
            <?php if (!empty($created)): $pf = $created['proforma']; $wizardStep = $pf ? 4 : 3; require __DIR__ . '/_wizard_steps.view.php'; ?>
                <!-- Kreator « Nowe zamówienie » : kroki 3 (proforma) i 4 (wysyłka) na utworzonym zamówieniu -->
                <div class="at-note at-note-safe mb-3" role="status">
                    <i class="bi bi-check-circle"></i>
                    <div><strong>Zamówienie #<?= (int) $created['id'] ?> utworzone<?= $pf ? ', proforma ' . esc($pf['num']) . ' wystawiona' : '' ?>.</strong>
                        <?php if (!empty($created['problems'])): ?><div class="text-danger mt-1"><?= implode('<br>', array_map('esc', $created['problems'])) ?></div><?php endif; ?>
                        <?php if ($pf): ?>
                            <div class="mt-2 d-flex flex-wrap gap-2 align-items-center">
                                <a class="btn btn-sm btn-outline-primary" href="<?= ROOT ?>/ajax/proforma-documents/<?= (int) $pf['id'] ?>/document"><i class="bi bi-file-earmark-pdf"></i> Podgląd proformy (PDF)</a>
                                <?php if ($created['auto']): ?>
                                    <span><i class="bi bi-send-check"></i> Wysyłka automatyczna : e-mail na <?= esc($created['address']) ?> <?= esc($created['moment']) ?> (Dystrybucja dokumentów) — stan w <a href="<?= ROOT ?>/communication/outbox">Stan wysyłek</a>.</span>
                                <?php else: ?>
                                    <a class="btn btn-sm btn-primary" href="<?= ROOT ?>/communication/compose/proforma/<?= (int) $pf['id'] ?>"><i class="bi bi-envelope"></i> Wyślij proformę klientowi</a>
                                    <span class="text-muted">wzór e-maila wypełniony w języku klienta ; automat : <a href="<?= ROOT ?>/communication/distribution">Dystrybucja dokumentów</a></span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
            <?php if (!empty($timeline)): ?>
                <!-- Oś statusu zamówienia (OrderTimelineService) -->
                <ol class="at-timeline" aria-label="Status zamówienia #<?= (int) ($row['id'] ?? 0) ?>">
                    <?php foreach ($timeline as $stage): ?>
                        <?php $stateLabel = ['done' => 'zakończone', 'current' => 'następny krok', 'todo' => 'jeszcze nie', 'warn' => 'uwaga', 'error' => 'błąd'][$stage['state']] ?? ''; ?>
                        <li class="is-<?= esc($stage['state']) ?>"<?= $stage['state'] === 'current' ? ' aria-current="step"' : '' ?>>
                            <span class="at-tl-dot" title="<?= esc($stateLabel) ?>">
                                <i class="bi <?= $stage['state'] === 'done' ? 'bi-check2' : ($stage['state'] === 'error' ? 'bi-x' : esc($stage['icon'])) ?>" aria-hidden="true"></i>
                            </span>
                            <span class="at-tl-label"><?= esc($stage['label']) ?><span class="visually-hidden"> — <?= esc($stateLabel) ?></span></span>
                            <span class="at-tl-meta">
                                <?php if (!empty($stage['url'])): ?>
                                    <a href="<?= ROOT . esc($stage['url']) ?>"><?= esc($stage['meta']) ?></a>
                                <?php else: ?>
                                    <?= esc($stage['meta']) ?>
                                <?php endif; ?>
                            </span>
                            <?php if (!empty($stage['action'])): /* P6 : bouton de l'étape (teczka zamówienia) */ ?>
                                <?php if (!empty($stage['action']['post'])): ?>
                                    <button type="button" class="at-link-btn at-tl-action" data-tl-post="<?= esc($stage['action']['post']) ?>" data-tl-confirm="<?= esc($stage['action']['confirm'] ?? '') ?>"><?= esc($stage['action']['label']) ?></button>
                                <?php else: ?>
                                    <a class="at-link-btn at-tl-action" href="<?= ROOT . esc($stage['action']['url']) ?>"><?= esc($stage['action']['label']) ?> ›</a>
                                <?php endif; ?>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
            <div class="card">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <h4 class="card-title mb-0">Szczegóły zamówienia</h4>
                    <?php if (!empty($row)): ?><a class="btn btn-sm btn-outline-secondary" href="<?= ROOT ?>/client-orders/<?= (int) $row['id'] ?>/changelog"><i class="bi bi-clock-history"></i> Historia zmian</a><?php endif; ?>
                </div>
                <div class="card-body">

                    <div class="row">
                        <div class="col-12">
                            <?php if(!empty($errors)):?>
                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                    <strong>Błąd!</strong> <?=implode("<br>", array_map('esc', $errors))?>
                                    <?php if (!empty($stale)): ?><a class="btn btn-sm btn-outline-primary ms-2" href="<?= ROOT ?>/client-orders/<?= (int) $row['id'] ?>/edit" target="_blank" rel="noopener">Otwórz aktualne zamówienie</a><?php endif; ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Zamknij"></button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (!empty($shop_not_told)): ?>
                        <div class="alert alert-warning" role="alert"><i class="bi bi-shop me-2"></i>To zamówienie wpisano ręcznie, więc sklep klienta nie dostanie automatycznej informacji o jego wysyłce. Przekaż mu datę i dokumenty e-mailem albo telefonicznie.</div>
                    <?php endif; ?>
                    <?php if (!empty($row) && !empty($edit_block)): ?>
                        <!-- Zamknięte zamówienie : do odczytu, z powodem i dalszą drogą. -->
                        <div class="alert alert-warning" role="alert"><i class="bi bi-lock me-2"></i><strong>Tylko do odczytu.</strong> <?= esc($edit_block) ?></div>
                        <dl class="row mb-3">
                            <dt class="col-sm-3">Klient</dt><dd class="col-sm-9"><?= esc($client['company'] ?? '') ?></dd>
                            <dt class="col-sm-3">Numer zamówienia</dt><dd class="col-sm-9"><?= (int) $row['id'] ?><?= !empty($row['reference']) ? ' · Ref: ' . esc($row['reference']) : '' ?></dd>
                            <dt class="col-sm-3">Data wysyłki</dt><dd class="col-sm-9"><?= esc($row['expected_shipping_date']) ?></dd>
                            <dt class="col-sm-3">Status</dt><dd class="col-sm-9"><?= esc(\App\Domain\Client\Order\CustomerOrderStatus::labels()[(int) $row['status']] ?? '—') ?></dd>
                            <?php if (!empty($row['order_description'])): ?><dt class="col-sm-3">Komentarz</dt><dd class="col-sm-9"><?= nl2br(esc($row['order_description'])) ?></dd><?php endif; ?>
                        </dl>
                        <div class="table-responsive"><table class="table">
                            <thead class="table-light"><tr><th scope="col">Nazwa produktu</th><th scope="col" class="text-end">Ilość (karton)</th><th scope="col" class="text-end">Cena netto</th><th scope="col" class="text-end">Wartość</th></tr></thead>
                            <tbody>
                            <?php $sum = 0.0; foreach ($row_products ?? [] as $p): $value = (float) $p['purchase_price'] * (float) $p['quantity_carton']; $sum += $value; ?>
                                <tr><td><?= esc($p['name'] ?? '') ?></td><td class="text-end"><?= esc($p['quantity_carton']) ?></td><td class="text-end"><?= number_format((float) $p['purchase_price'], 2, ',', ' ') ?> EUR</td><td class="text-end"><?= number_format($value, 2, ',', ' ') ?> EUR</td></tr>
                            <?php endforeach; ?>
                            </tbody>
                            <tfoot class="table-light"><tr><th scope="row" colspan="3" class="text-end">Suma netto</th><td class="text-end"><strong><?= number_format($sum, 2, ',', ' ') ?> EUR</strong></td></tr></tfoot>
                        </table></div>
                        <div class="d-flex flex-wrap gap-2">
                            <?php if (!empty($can_complete)): ?>
                                <button type="button" class="btn btn-primary" data-tl-post="/ajax/client-orders/<?= (int) $row['id'] ?>/delivered" data-tl-confirm="Potwierdzić, że klient dostał zamówienie #<?= (int) $row['id'] ?>? Zmieni status na « Zrealizowane »."><i class="bi bi-check-lg"></i> Dostarczone</button>
                            <?php endif; ?>
                            <?php if (!empty($can_restore)): ?>
                                <button type="button" class="btn <?= !empty($can_complete) ? 'btn-outline-primary' : 'btn-primary' ?>" data-tl-post="/ajax/client-orders/<?= (int) $row['id'] ?>/restore" data-tl-confirm="Przywrócić zamówienie #<?= (int) $row['id'] ?> do realizacji? Wróci do oczekujących, a anulowana proforma zostanie zastąpiona nową."><i class="bi bi-arrow-counterclockwise"></i> Przywróć do realizacji</button>
                            <?php endif; ?>
                            <a href="<?= ROOT ?>/client-orders" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Zamówienia</a>
                            <a href="<?= ROOT ?>/client-orders/archive" class="btn btn-outline-secondary">Archiwum zamówień</a>
                            <?php if (!empty($can_delete)): ?><a href="<?= ROOT ?>/client-orders/<?= (int) $row['id'] ?>/delete" class="btn btn-link text-danger ms-auto">Usuń zamówienie</a><?php endif; ?>
                        </div>
                    <?php elseif(!empty($row)): ?>

                        <form method="POST" id="orderForm">
                            <input type="hidden" name="form_token" value="<?= esc($form_token ?? '') ?>">
                            <input type="hidden" name="order_version" value="<?= esc($order_version ?? '') ?>">
                            <input type="hidden" name="paid_change_mode" id="paidChangeMode" value="current">
                            <?php if (!empty($proforma_context['has_proforma']) && !empty($proforma_context['is_paid'])): ?>
                                <div class="alert alert-warning" role="alert">
                                    <i class="bi bi-shield-lock me-2"></i>
                                    <strong>Zamówienie posiada opłaconą proformę.</strong> Zmiany nie wpłyną na jej zawartość.
                                    Różnice zostaną wykazane na dokumencie różnic po finalizacji. Dodatkowe produkty można dopisać do bieżącego zamówienia albo utworzyć jako domówienie.
                                </div>
                            <?php elseif (!empty($proforma_context['has_proforma'])): ?>
                                <div class="alert alert-info" role="alert">
                                    <i class="bi bi-info-circle me-2"></i>
                                    Zamówienie posiada nieopłaconą proformę. Jeśli zmienisz produkty lub ilości, po zapisie obecna proforma zostanie anulowana i powstanie nowa ze wszystkimi pozycjami (trzeba ją wysłać klientowi ponownie).
                                </div>
                            <?php endif; ?>
                            <!-- Order Header Info -->
                            <div class="row mb-4">
                                <div class="col-md-4">
                                    <div class="card bg-light">
                                        <div class="card-body">
                                            <h6 class="text-muted mb-2">Klient</h6>
                                            <h5 class="mb-0"><?=$client['company']?></h5>
                                            <small class="text-muted">ID: <?=$client['id']?></small>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="card bg-light">
                                        <div class="card-body">
                                            <h6 class="text-muted mb-2">Numer zamówienia</h6>
                                            <h5 class="mb-0"><?=$row['id']?></h5>
                                            <?php if(!empty($row['reference'])): ?>
                                                <small class="text-muted">Ref: <?=$row['reference']?></small>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <?php /* [454] A-25 : le statut est déjà dans la frise ; la carte ne sert que sans frise. */ ?>
                                <?php if (empty($timeline)): ?>
                                <div class="col-md-4">
                                    <div class="card bg-light">
                                        <div class="card-body">
                                            <h6 class="text-muted mb-2">Status</h6>
                                            <h5 class="mb-0">
                                                <span class="badge bg-<?=$row['status'] == 1 ? 'warning' : (in_array((int) $row['status'], \App\Domain\Client\Order\CustomerOrderStatus::deliveredValues(), true) ? 'success' : 'info')?>">
                                                    <?= htmlspecialchars(\App\Domain\Client\Order\CustomerOrderStatus::labels()[(int) $row['status']] ?? 'W transporcie') ?>
                                                </span>
                                            </h5>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>

                            <!-- Order Details -->
                            <div class="row mb-4">
                                <div class="col-md-6">
                                    <label class="form-label fw-bold" for="expected_shipping_date">
                                        <i class="bi bi-calendar-event"></i> Przewidywana data wysyłki *
                                    </label>
                                    <input type="date" class="form-control" name="expected_shipping_date"
                                           id="expected_shipping_date"
                                           value="<?=old_value('expected_shipping_date', $row['expected_shipping_date'])?>"
                                           required>
                                </div>
<!--                                <div class="col-md-6">-->
<!--                                    <div class="form-check mt-4 pt-3">-->
<!--                                        --><?php //if($client_type == "standard"): ?>
<!--                                        <input class="form-check-input" type="checkbox" value="1"-->
<!--                                               name="standard_price_list" id="standard_price_list"-->
<!--                                               --><?php //= old_checkbox('standard_price_list', 1, $row['standard_price_list']) ?>
<!--                                        <label class="form-check-label fw-bold" for="standard_price_list">-->
<!--                                            Użyj standardowego cennika-->
<!--                                        </label>-->
<!--                                        --><?php //endif; ?>
<!--                                    </div>-->
<!--                                </div>-->
                            </div>

                            <div class="row mb-4">
                                <div class="col-md-8">
                                    <label class="form-label fw-bold" for="order_description">
                                        <i class="bi bi-chat-left-text"></i> Komentarz do zamówienia
                                    </label>
                                    <textarea class="form-control" name="order_description" id="order_description"
                                              rows="3" placeholder="Dodaj dodatkowe informacje..."><?=old_value('order_description', $row['order_description'])?></textarea>
                                </div>
                                <div class="col-md-4 d-flex align-items-center mt-4">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" role="switch"
                                               name="is_freebie" id="is_freebie" value="1"
                                               <?= old_checkbox('is_freebie', 1, $row['is_freebie'] ?? 0) ?>>
                                        <label class="form-check-label fw-bold" for="is_freebie">
                                            <span class="badge bg-success fs-6">GRATIS</span>
                                            <div class="small text-muted mt-1">Zamówienie oznaczone jako gratis zostanie pominięte w dokumencie różnic przy generowaniu wysyłki.</div>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <!-- Products Section -->
                            <div class="row mb-4">
                                <div class="col-12">
                                    <div class="card border">
                                        <div class="card-header">
                                            <h4 class="card-title mb-0"><i class="bi bi-box-seam"></i> Produkty w zamówieniu</h4>
                                        </div>
                                        <div class="card-body">
                                            <div class="table-responsive">
                                                <table class="table table-hover" id="productsTable">
                                                    <thead class="table-light">
                                                        <tr>
                                                            <th style="width: 10%">SKU</th>
                                                            <th style="width: 40%">Nazwa produktu</th>
                                                            <th style="width: 15%">Ilość (karton)</th>
                                                            <th style="width: 15%">Cena netto</th>
                                                            <th style="width: 15%">Wartość</th>
                                                            <th style="width: 5%" class="text-center">Akcja</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody id="productsList">
                                                        <?php if(!empty($row_products)): ?>
                                                            <?php foreach($row_products as $index => $row_product): ?>
                                                                <tr data-product-row>
                                                                    <td class="align-middle">
                                                                        <code><?=$row_product['id_product']?></code>
                                                                    </td>
                                                                    <td class="align-middle">
                                                                        <strong><?=$row_product['name']?></strong>
                                                                    </td>
                                                                    <td>
                                                                        <input type="hidden" name="products[<?=$index?>][id_product]" value="<?=$row_product['id_product']?>">
                                                                        <input type="number" class="form-control quantity-input"
                                                                               name="products[<?=$index?>][quantity]"
                                                                               value="<?=$row_product['quantity_carton']?>"
                                                                               min="1" step="1" required
                                                                               data-price="<?=$row_product['purchase_price']?>">
                                                                    </td>
                                                                    <td class="align-middle">
                                                                        <span class="text-muted"><?=number_format($row_product['purchase_price'], 2, ',', ' ')?> EUR</span>
                                                                        <input type="hidden" name="products[<?=$index?>][price]"
                                                                               value="<?=$row_product['purchase_price']?>">
                                                                    </td>
                                                                    <td class="align-middle">
                                                                        <strong class="line-total"><?=number_format($row_product['purchase_price'] * $row_product['quantity_carton'], 2, ',', ' ')?> EUR</strong>
                                                                    </td>
                                                                    <td class="text-center align-middle">
                                                                        <button type="button" class="btn btn-sm btn-danger" onclick="removeRow(this)" title="Usuń produkt">
                                                                            <i class="bi bi-trash"></i>
                                                                        </button>
                                                                    </td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                        <?php endif; ?>

                                                        <?php if(!empty($old_products)): ?>
                                                            <?php
                                                            $startIndex = !empty($row_products) ? count($row_products) : 0;
                                                            foreach($old_products as $i => $old_product):
                                                            $index = $startIndex + $i;
                                                            ?>
                                                                <tr data-product-row>
                                                                    <td class="align-middle">
                                                                        <code><?= (int) $old_product['id_product'] ?></code>
                                                                    </td>
                                                                    <td class="align-middle">
                                                                        <strong><?= esc($old_product['product_name']) ?></strong>
                                                                    </td>
                                                                    <td>
                                                                        <input type="hidden" name="products[<?=$index?>][id_product]" value="<?= (int) $old_product['id_product'] ?>">
                                                                        <input type="number" class="form-control quantity-input"
                                                                               name="products[<?=$index?>][quantity]"
                                                                               value="<?= esc((string) $old_product['quantity_carton']) ?>"
                                                                               min="1" step="1" required
                                                                               data-price="<?= (float) $old_product['price_net'] ?>">
                                                                    </td>
                                                                    <td class="align-middle">
                                                                        <span class="text-muted"><?=number_format((float) $old_product['price_net'], 2, ',', ' ')?> EUR</span>
                                                                        <input type="hidden" name="products[<?=$index?>][price]"
                                                                               value="<?= (float) $old_product['price_net'] ?>">
                                                                    </td>
                                                                    <td class="align-middle">
                                                                        <strong class="line-total"><?=number_format((float) $old_product['price_net'] * (float) $old_product['quantity_carton'], 2, ',', ' ')?> EUR</strong>
                                                                    </td>
                                                                    <td class="text-center align-middle">
                                                                        <button type="button" class="btn btn-sm btn-danger" onclick="removeRow(this)" title="Usuń produkt">
                                                                            <i class="bi bi-trash"></i>
                                                                        </button>
                                                                    </td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                        <?php endif; ?>
                                                    </tbody>
                                                    <tfoot class="table-light">
                                                        <tr>
                                                            <td colspan="4" class="text-end"><strong>SUMA NETTO:</strong></td>
                                                            <td colspan="2"><h5 class="mb-0 text-primary" id="orderTotal">0,00 EUR</h5></td>
                                                        </tr>
                                                    </tfoot>
                                                </table>
                                            </div>

                                            <!-- Add Product Section -->
                                            <div class="card bg-light mt-3">
                                                <div class="card-body">
                                                    <h6 class="card-title">
                                                        <i class="bi bi-search"></i> Wyszukaj i dodaj produkt do zamówienia
                                                    </h6>
                                                    <div class="row align-items-end">
                                                        <div class="col-md-5">
                                                            <label class="form-label fw-bold" for="productSearchInput">Wyszukaj produkt</label>
                                                            <div class="product-search-wrapper position-relative">
                                                                <input type="text"
                                                                       class="form-control"
                                                                       id="productSearchInput"
                                                                       placeholder="Wpisz SKU lub nazwę produktu…"
                                                                       autocomplete="off">
                                                                <div id="searchResults" class="search-results-dropdown"></div>
                                                                <small class="text-muted">
                                                                    <i class="bi bi-info-circle"></i>
                                                                    Zacznij pisać aby zobaczyć wyniki
                                                                </small>
                                                                <!-- Hidden data for products -->
                                                                <div id="productDataContainer" style="display: none;">
                                                                    <?php if(!empty($price_list)): ?>
                                                                        <?php foreach ($price_list as $item): ?>
                                                                            <?php
                                                                                $priceNet = is_object($item) ? $item->getPriceNet() : $item['price_net'];
                                                                                $idProduct = is_object($item) ? $item->getIdProduct() : $item['id_product'];
                                                                                $sku = is_object($item) ? $item->getSku() : $item['sku'];
                                                                                $productName = is_object($item) ? $item->getProductName() : $item['product_name'];
                                                                                $packageSize = is_object($item) ? $item->getPackageSize() : $item['package_size'];
                                                                                $packageUnit = is_object($item) ? $item->getPackageUnit() : $item['package_unit'];
                                                                                $isActive = is_object($item) ? $item->getIsActive() : $item['is_active'];
                                                                            ?>
                                                                            <div class="product-data-item"
                                                                                 data-id="<?= $idProduct ?>"
                                                                                 data-sku="<?= htmlspecialchars($sku) ?>"
                                                                                 data-name="<?= htmlspecialchars($productName) ?>"
                                                                                 data-price="<?= $priceNet ?>"
                                                                                 data-package="<?= $packageSize ?> <?= $packageUnit ?>"
                                                                                 data-active="<?= $isActive ?>"
                                                                                 data-source="<?= is_object($item) ? $item->getPriceSource() : '' ?>">
                                                                            </div>
                                                                        <?php endforeach; ?>
                                                                    <?php endif; ?>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="col-md-2">
                                                            <label class="form-label fw-bold" for="quantityInput">Ilość</label>
                                                            <input type="number" placeholder="1" class="form-control"
                                                                   id="quantityInput" min="1" step="1" value="1">
                                                        </div>
                                                        <div class="col-md-3">
                                                            <label class="form-label fw-bold" for="priceDisplay">Cena jednostkowa</label>
                                                            <div class="input-group">
                                                                <input type="text" placeholder="0,00" id="priceDisplay"
                                                                       class="form-control" readonly>
                                                                <span class="input-group-text">EUR</span>
                                                            </div>
                                                        </div>
                                                        <div class="col-md-2">
                                                            <button class="btn btn-success w-100" type="button"
                                                                    onclick="addProductToOrder()" id="addProductBtn">
                                                                <i class="bi bi-plus-circle"></i> Dodaj
                                                            </button>
                                                        </div>
                                                    </div>
                                                    <!-- Selected Product Display -->
                                                    <div id="selectedProductInfo" class="mt-3" style="display: none;">
                                                        <div class="alert alert-info mb-0">
                                                            <div class="d-flex justify-content-between align-items-center">
                                                                <div>
                                                                    <strong>Wybrany produkt:</strong>
                                                                    <span id="selectedProductDisplay"></span>
                                                                </div>
                                                                <button type="button" class="btn-close btn-sm" onclick="clearProductSelection()" aria-label="Wyczyść wybrany produkt"></button>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Action Buttons -->
                            <div class="row">
                                <div class="col-12">
                                    <button type="submit" class="btn btn-primary btn-lg">
                                        <i class="bi bi-save"></i> Zapisz zmiany
                                    </button>
                                    <a href="<?=ROOT?>/client-orders" role="button" class="btn btn-secondary btn-lg">
                                        <i class="bi bi-arrow-left"></i> Anuluj
                                    </a>
                                    <?php // P10 : faktura « inna » z linii tego zamówienia (ceny z cennika klienta, do sprawdzenia przed zapisem). ?>
                                    <a href="<?=ROOT?>/clients/<?= (int) $client['id'] ?>/invoices/create?order=<?= (int) $row['id'] ?>" class="btn btn-outline-primary btn-lg float-end">
                                        <i class="bi bi-receipt-cutoff"></i> Faktura (inna) z zamówienia
                                    </a>
                                    <?php if (!empty($can_delete)): ?>
                                        <div class="mt-3"><a href="<?= ROOT ?>/client-orders/<?= (int) $row['id'] ?>/delete" class="btn btn-link btn-sm text-danger px-0">Usuń zamówienie</a></div>
                                    <?php endif; ?>
                                </div>
                            </div>

                        </form>

                    <?php else: ?>
                        <div class="row">
                            <div class="col-12">
                                <div class="alert alert-danger text-center">
                                    <i class="bi bi-exclamation-triangle"></i> Zamówienie nie istnieje!
                                </div>
                            </div>
                        </div>
                        <div class="row mt-4">
                            <div class="col-12 text-center">
                                <a href="<?=ROOT?>/client-orders" role="button" class="btn btn-secondary">
                                    <i class="bi bi-arrow-left"></i> Powrót
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    </div>

<?php $this->view("page_components/footer"); ?>

<script>
// Teczka zamówienia (P6) : przyciski etapów osi (wystaw proformę, oznacz jako opłaconą).
document.querySelectorAll('[data-tl-post]').forEach((b) => b.addEventListener('click', async () => {
    if (b.dataset.tlConfirm && !confirm(b.dataset.tlConfirm)) return;
    b.disabled = true;
    try {
        const refused = 'Nie zapisano. Odśwież stronę i spróbuj ponownie.';
        const r = await fetch('<?= ROOT ?>' + b.dataset.tlPost, {method: 'POST', credentials: 'same-origin', headers: {'Accept': 'application/json', 'Content-Type': 'application/json'}, body: '{}'});
        const body = await r.json().catch(() => ({}));
        showSnack(r.ok, body.message || refused, body.message || 'Zapisano.');
        if (r.ok) setTimeout(() => location.reload(), 900); else b.disabled = false;
    } catch (e) { showSnack(false, 'Brak połączenia z serwerem. Sprawdź internet i spróbuj ponownie.'); b.disabled = false; }
}));

    const paidProformaEdit = <?= !empty($proforma_context['is_paid']) ? 'true' : 'false' ?>;
    const originalOrderProducts = <?= json_encode(array_map(static fn($product) => [
        'id_product' => (int) $product['id_product'],
        'quantity' => (float) $product['quantity_carton'],
        'name' => (string) ($product['name'] ?? ('Produkt #' . $product['id_product']))
    ], $row_products ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    let confirmedPaidProformaSubmit = false;
    // Price list data for quick access
    const priceListData = {};
    let selectedProduct = null;

    // Initialize price list data from hidden container
    document.addEventListener('DOMContentLoaded', function() {
        // Load product data from hidden container
        const productDataItems = document.querySelectorAll('.product-data-item');
        productDataItems.forEach(item => {
            const id = item.dataset.id;
            priceListData[id] = {
                id: id,
                sku: item.dataset.sku,
                name: item.dataset.name,
                price: parseFloat(item.dataset.price || 0),
                package: item.dataset.package,
                active: item.dataset.active === '1',
                source: item.dataset.source
            };
        });

        console.log('Loaded products:', Object.keys(priceListData).length);

        // Initialize search functionality
        initProductSearch();

        // Initialize quantity inputs for real-time calculation
        document.querySelectorAll('.quantity-input').forEach(input => {
            input.addEventListener('input', function() {
                updateLineTotal(this);
                calculateOrderTotal();
            });
        });

        // Initial calculation
        calculateOrderTotal();
    });

    /**
     * Initialize product search with autocomplete
     */
    function initProductSearch() {
        const searchInput = document.getElementById('productSearchInput');
        const searchResults = document.getElementById('searchResults');

        if (!searchInput || !searchResults) return;

        let searchTimeout;

        // Search on input
        searchInput.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            const query = this.value.trim();

            if (query.length < 2) {
                searchResults.innerHTML = '';
                searchResults.classList.remove('show');
                return;
            }

            // Debounce search
            searchTimeout = setTimeout(() => {
                performSearch(query);
            }, 300);
        });

        // Handle click outside
        document.addEventListener('click', function(e) {
            if (!searchInput.contains(e.target) && !searchResults.contains(e.target)) {
                searchResults.classList.remove('show');
            }
        });

        // Handle keyboard navigation
        searchInput.addEventListener('keydown', function(e) {
            const items = searchResults.querySelectorAll('.search-result-item');
            const activeItem = searchResults.querySelector('.search-result-item.active');
            let currentIndex = Array.from(items).indexOf(activeItem);

            switch(e.key) {
                case 'ArrowDown':
                    e.preventDefault();
                    if (currentIndex < items.length - 1) {
                        if (activeItem) activeItem.classList.remove('active');
                        items[currentIndex + 1].classList.add('active');
                        items[currentIndex + 1].scrollIntoView({ block: 'nearest' });
                    }
                    break;
                case 'ArrowUp':
                    e.preventDefault();
                    if (currentIndex > 0) {
                        if (activeItem) activeItem.classList.remove('active');
                        items[currentIndex - 1].classList.add('active');
                        items[currentIndex - 1].scrollIntoView({ block: 'nearest' });
                    }
                    break;
                case 'Enter':
                    e.preventDefault();
                    if (activeItem) {
                        activeItem.click();
                    }
                    break;
                case 'Escape':
                    searchResults.classList.remove('show');
                    break;
            }
        });

        // Focus on search on Ctrl+K
        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
                e.preventDefault();
                searchInput.focus();
                searchInput.select();
            }
        });
    }

    /**
     * Perform product search
     */
    function performSearch(query) {
        const searchResults = document.getElementById('searchResults');
        const queryLower = query.toLowerCase();

        // Filter products
        const results = Object.values(priceListData).filter(product => {
            const skuMatch = product.sku.toLowerCase().includes(queryLower);
            const nameMatch = product.name.toLowerCase().includes(queryLower);

            return skuMatch || nameMatch;
        });

        // Sort results - SKU matches first
        results.sort((a, b) => {
            const aSkuMatch = a.sku.toLowerCase().startsWith(queryLower);
            const bSkuMatch = b.sku.toLowerCase().startsWith(queryLower);

            if (aSkuMatch && !bSkuMatch) return -1;
            if (!aSkuMatch && bSkuMatch) return 1;

            return a.sku.localeCompare(b.sku);
        });

        // Display results
        if (results.length === 0) {
            searchResults.innerHTML = `
                <div class="search-result-empty">
                    <i class="bi bi-search"></i>
                    <p class="mb-0">Nie znaleziono produktów dla: <strong>${escapeHtml(query)}</strong></p>
                </div>
            `;
        } else {
            const maxResults = 10;
            const displayResults = results.slice(0, maxResults);

            searchResults.innerHTML = displayResults.map((product, index) => `
                <div class="search-result-item ${index === 0 ? 'active' : ''}"
                     onclick="selectProduct('${product.id}')"
                     data-product-id="${product.id}">
                    <div class="search-result-sku">
                        <code>${highlightMatch(product.sku, query)}</code>
                    </div>
                    <div class="search-result-name">
                        ${highlightMatch(product.name, query)}
                    </div>
                    <div class="search-result-meta">
                        <span class="search-result-price">
                            ${formatPrice(product.price)} EUR
                        </span>
                        ${priceNote(product) ? `<span class="text-muted small">${priceNote(product)}</span>` : ''}
                        ${product.package ? `
                            <span class="search-result-package">
                                <i class="bi bi-box"></i> ${product.package}
                            </span>
                        ` : ''}
                    </div>
                </div>
            `).join('');

            if (results.length > maxResults) {
                searchResults.innerHTML += `
                    <div class="search-result-more">
                        Pokazano ${maxResults} z ${results.length} wyników. Sprecyzuj wyszukiwanie.
                    </div>
                `;
            }
        }

        searchResults.classList.add('show');
    }

    /**
     * Highlight matching text
     */
    function highlightMatch(text, query) {
        const regex = new RegExp(`(${escapeRegExp(query)})`, 'gi');
        return escapeHtml(text).replace(regex, '<mark>$1</mark>');
    }

    /**
     * Escape HTML
     */
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    /**
     * Escape RegExp
     */
    function escapeRegExp(string) {
        return string.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    /**
     * Select product from search results
     */
    function selectProduct(productId) {
        const product = priceListData[productId];
        if (!product) return;

        selectedProduct = product;

        // Update display
        const searchInput = document.getElementById('productSearchInput');
        const priceDisplay = document.getElementById('priceDisplay');
        const quantityInput = document.getElementById('quantityInput');
        const searchResults = document.getElementById('searchResults');
        const selectedInfo = document.getElementById('selectedProductInfo');
        const selectedDisplay = document.getElementById('selectedProductDisplay');

        searchInput.value = `${product.sku} - ${product.name}`;
        priceDisplay.value = formatPrice(product.price);
        quantityInput.value = quantityInput.value || 1;
        quantityInput.focus();

        // Show selected product info
        selectedDisplay.innerHTML = `
            <code>${product.sku}</code> ${product.name}
            <span class="badge bg-success">${formatPrice(product.price)} EUR</span>
            ${priceNote(product) ? `<span class="text-muted small">${priceNote(product)}</span>` : ''}
            ${product.package ? `<small class="text-muted">(${product.package})</small>` : ''}
        `;
        selectedInfo.style.display = 'block';

        // Hide search results
        searchResults.classList.remove('show');
    }

    /**
     * Clear product selection
     */
    function clearProductSelection() {
        selectedProduct = null;
        document.getElementById('productSearchInput').value = '';
        document.getElementById('priceDisplay').value = '';
        document.getElementById('quantityInput').value = '1';
        document.getElementById('selectedProductInfo').style.display = 'none';
        document.getElementById('productSearchInput').focus();
    }

    /**
     * Update price display (legacy - now handled by search)
     */
    function updatePriceDisplay() {
        // Not used with search, but kept for compatibility
    }

    /**
     * Add selected product to order
     */
    function addProductToOrder() {
        const quantityInput = document.getElementById('quantityInput');
        const productsList = document.getElementById('productsList');

        if (!productsList) {
            console.error('Products list not found');
            return;
        }

        const quantity = parseInt(quantityInput.value);

        // Validation
        if (!selectedProduct) {
            showNotification('Proszę wyszukać i wybrać produkt', 'warning');
            document.getElementById('productSearchInput').focus();
            return;
        }

        if (!quantity || quantity <= 0) {
            showNotification('Proszę wprowadzić poprawną ilość', 'warning');
            quantityInput.classList.add('is-invalid');
            quantityInput.focus();
            return;
        }

        quantityInput.classList.remove('is-invalid');

        // Check if product already exists
        const existingRow = Array.from(productsList.querySelectorAll('[data-product-row]'))
            .find(row => {
                const idInput = row.querySelector('input[name$="[id_product]"]');
                return idInput && idInput.value == selectedProduct.id;
            });

        if (existingRow) {
            // Ask if user wants to update quantity
            if (confirm(`Produkt "${selectedProduct.name}" jest już w zamówieniu. Czy chcesz zaktualizować ilość?`)) {
                const existingInput = existingRow.querySelector('.quantity-input');
                const currentQty = parseInt(existingInput.value) || 0;
                existingInput.value = currentQty + quantity;
                updateLineTotal(existingInput);
                calculateOrderTotal();
                showNotification('Ilość produktu została zaktualizowana', 'success');
                clearProductSelection();
            }
            return;
        }

        const price = selectedProduct.price;
        const lineTotal = price * quantity;

        // Get current row index for proper array indexing
        const currentRowCount = productsList.querySelectorAll('[data-product-row]').length;

        // Create new row
        const newRow = document.createElement('tr');
        newRow.setAttribute('data-product-row', '');
        newRow.innerHTML = `
            <td class="align-middle">
                <code>${selectedProduct.sku}</code>
            </td>
            <td class="align-middle">
                <strong>${selectedProduct.name}</strong>
                ${selectedProduct.package ? `<br><small class="text-muted">${selectedProduct.package}</small>` : ''}
            </td>
            <td>
                <input type="hidden" name="products[${currentRowCount}][id_product]" value="${selectedProduct.id}">
                <input type="number" class="form-control quantity-input"
                       name="products[${currentRowCount}][quantity]"
                       value="${quantity}"
                       min="1" step="1" required
                       data-price="${price}">
            </td>
            <td class="align-middle">
                <span class="text-muted">${formatPrice(price)} EUR</span>
                <input type="hidden" name="products[${currentRowCount}][price]" value="${price}">
            </td>
            <td class="align-middle">
                <strong class="line-total">${formatPrice(lineTotal)} EUR</strong>
            </td>
            <td class="text-center align-middle">
                <button type="button" class="btn btn-sm btn-danger" onclick="removeRow(this)" title="Usuń produkt">
                    <i class="bi bi-trash"></i>
                </button>
            </td>
        `;

        // Add event listener to new quantity input
        const newQuantityInput = newRow.querySelector('.quantity-input');
        newQuantityInput.addEventListener('input', function() {
            updateLineTotal(this);
            calculateOrderTotal();
        });

        productsList.appendChild(newRow);

        // Recalculate total
        calculateOrderTotal();

        showNotification(`Dodano: ${selectedProduct.name} (${quantity} szt.)`, 'success');

        // Clear selection
        clearProductSelection();
    }

    // ...existing code for other functions...


    /**
     * Remove product row from order
     */
    function removeRow(btn) {
        const row = btn.closest('[data-product-row]');
        if (row) {
            const productName = row.querySelector('td:nth-child(2) strong')?.textContent || 'Produkt';

            if (confirm(`Czy na pewno chcesz usunąć "${productName}" z zamówienia?`)) {
                row.remove();

                // Reindex all products after removal
                reindexProducts();

                calculateOrderTotal();
                showNotification('Produkt usunięty z zamówienia', 'info');
            }
        }
    }

    /**
     * Reindex products array after add/remove operations
     */
    function reindexProducts() {
        const productsList = document.getElementById('productsList');
        const rows = productsList.querySelectorAll('[data-product-row]');

        rows.forEach((row, index) => {
            // Update all inputs with new index
            const idInput = row.querySelector('input[name$="[id_product]"]');
            const quantityInput = row.querySelector('input[name$="[quantity]"]');
            const priceInput = row.querySelector('input[name$="[price]"]');

            if (idInput) idInput.name = `products[${index}][id_product]`;
            if (quantityInput) quantityInput.name = `products[${index}][quantity]`;
            if (priceInput) priceInput.name = `products[${index}][price]`;
        });
    }

    /**
     * Update line total for a specific product
     */
    function updateLineTotal(quantityInput) {
        const row = quantityInput.closest('[data-product-row]');
        if (!row) return;

        const quantity = parseFloat(quantityInput.value) || 0;
        const price = parseFloat(quantityInput.dataset.price) || 0;
        const lineTotal = quantity * price;

        const lineTotalElement = row.querySelector('.line-total');
        if (lineTotalElement) {
            lineTotalElement.textContent = formatPrice(lineTotal) + ' EUR';
        }

        // Validate quantity
        if (quantity <= 0) {
            quantityInput.classList.add('is-invalid');
        } else {
            quantityInput.classList.remove('is-invalid');
        }
    }

    /**
     * Calculate and display order total
     */
    function calculateOrderTotal() {
        let total = 0;

        document.querySelectorAll('[data-product-row]').forEach(row => {
            const quantityInput = row.querySelector('.quantity-input');
            if (quantityInput) {
                const quantity = parseFloat(quantityInput.value) || 0;
                const price = parseFloat(quantityInput.dataset.price) || 0;
                total += quantity * price;
            }
        });

        const orderTotalElement = document.getElementById('orderTotal');
        if (orderTotalElement) {
            orderTotalElement.textContent = formatPrice(total) + ' EUR';

            // Add visual feedback for non-zero total
            if (total > 0) {
                orderTotalElement.classList.add('fw-bold');
            }
        }

        return total;
    }

    // Skąd cena i czy produkt jest włączony w cenniku klienta (wcześniej : 0,00 bez słowa).
    function priceNote(product) {
        return [
            product.price <= 0 ? 'brak ceny' : (product.source === 'standard' ? 'cena standardowa, brak ceny klienta' : ''),
            product.active ? '' : 'wyłączony w cenniku klienta'
        ].filter(Boolean).join(' · ');
    }

    // Cena 0 poza zamówieniem darmowym : pytanie przed zapisem, odpowiedź idzie z formularzem.
    function zeroPriceAccepted(form) {
        const free = document.getElementById('is_freebie')?.checked || document.querySelector('input[type="hidden"][name="is_freebie"][value="1"]');
        const zero = free ? [] : [...document.querySelectorAll('[data-product-row]')].filter((row) => !(parseFloat(row.querySelector('input[name$="[price]"]')?.value) > 0));
        let field = form.querySelector('input[name="confirm_zero"]');
        if (!zero.length) { field?.remove(); return true; }
        const names = zero.map((row) => row.cells[1].querySelector('strong')?.textContent.trim() || row.cells[0].textContent.trim());
        if (!confirm(`Cena 0,00 EUR : ${names.join(', ')}. WDT z ceną 0 powstanie tylko dla zamówienia darmowego. Zapisać mimo to?`)) return false;
        if (!field) {
            field = document.createElement('input');
            field.type = 'hidden';
            field.name = 'confirm_zero';
            form.appendChild(field);
        }
        field.value = '1';
        return true;
    }

    /**
     * Format price with Polish locale
     */
    function formatPrice(value) {
        return parseFloat(value).toLocaleString('pl-PL', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    /**
     * Show notification to user
     */
    function showNotification(message, type = 'info') {
        // Check if there's a notification container
        let container = document.getElementById('notificationContainer');

        if (!container) {
            container = document.createElement('div');
            container.id = 'notificationContainer';
            container.style.position = 'fixed';
            container.style.top = '20px';
            container.style.right = '20px';
            container.style.zIndex = '9999';
            document.body.appendChild(container);
        }

        const alert = document.createElement('div');
        alert.className = `alert alert-${type} alert-dismissible fade show`;
        alert.role = 'alert';
        alert.innerHTML = `
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Zamknij"></button>
        `;

        container.appendChild(alert);

        // Auto-remove after 5 seconds
        setTimeout(() => {
            alert.classList.remove('show');
            setTimeout(() => alert.remove(), 300);
        }, 5000);
    }

    // Jeden zapis na formularz : przycisk zablokowany po poprawnym wysłaniu (powrót « wstecz » go odblokowuje).
    function lockSubmit(form) {
        const button = form.querySelector('button[type="submit"]');
        if (button) button.disabled = true;
    }
    window.addEventListener('pageshow', () => document.querySelectorAll('#orderForm button[type="submit"]').forEach((b) => { b.disabled = false; }));

    /**
     * Form validation before submit
     */
    document.getElementById('orderForm')?.addEventListener('submit', async function(e) {
        const productRows = document.querySelectorAll('[data-product-row]');

        if (productRows.length === 0) {
            e.preventDefault();
            showNotification('Zamówienie musi zawierać przynajmniej jeden produkt', 'danger');
            return false;
        }

        // Validate all quantities
        let hasInvalidQuantity = false;
        document.querySelectorAll('.quantity-input').forEach(input => {
            const quantity = parseFloat(input.value);
            if (!quantity || quantity <= 0) {
                input.classList.add('is-invalid');
                hasInvalidQuantity = true;
            }
        });

        if (hasInvalidQuantity) {
            e.preventDefault();
            showNotification('Proszę wprowadzić poprawne ilości dla wszystkich produktów', 'danger');
            return false;
        }
        if (!zeroPriceAccepted(this)) {
            e.preventDefault();
            return false;
        }

        if (!paidProformaEdit || confirmedPaidProformaSubmit) {
            lockSubmit(this);
            return true;
        }

        e.preventDefault();
        const changes = getPaidProformaChanges();
        if (!changes.hasChanges) {
            confirmedPaidProformaSubmit = true;
            lockSubmit(this);
            this.submit();
            return true;
        }

        const summary = buildPaidProformaSummary(changes);
        if (changes.hasPositiveChanges && typeof Swal !== 'undefined') {
            const choice = await Swal.fire({
                title: 'Potwierdź zmiany opłaconego zamówienia',
                html: summary,
                icon: 'warning',
                showDenyButton: true,
                showCancelButton: true,
                confirmButtonText: 'Zapisz w bieżącym zamówieniu',
                denyButtonText: 'Utwórz domówienie dla zwiększeń',
                cancelButtonText: 'Anuluj'
            });
            if (!choice.isConfirmed && !choice.isDenied) return false;
            document.getElementById('paidChangeMode').value = choice.isDenied ? 'supplement' : 'current';
        } else {
            const confirmed = typeof Swal !== 'undefined'
                ? (await Swal.fire({ title: 'Potwierdź zmiany', html: summary, icon: 'warning', showCancelButton: true, confirmButtonText: 'Zapisz', cancelButtonText: 'Anuluj' })).isConfirmed
                : window.confirm('Zmiany nie wpłyną na opłaconą proformę. Różnice zostaną rozliczone po finalizacji. Kontynuować?');
            if (!confirmed) return false;
        }
        confirmedPaidProformaSubmit = true;
        lockSubmit(this);
        this.submit();
        return true;
    });

    function getPaidProformaChanges() {
        const original = new Map(originalOrderProducts.map(product => [String(product.id_product), product]));
        const current = new Map();
        document.querySelectorAll('[data-product-row]').forEach(row => {
            const id = row.querySelector('input[name$="[id_product]"]')?.value;
            const quantity = parseFloat(row.querySelector('.quantity-input')?.value || 0);
            if (id) current.set(String(id), quantity);
        });
        const reductions = [], increases = [], newProducts = [];
        original.forEach((product, id) => {
            const quantity = current.get(id) || 0;
            if (quantity < product.quantity) reductions.push(`${product.name}: ${product.quantity} → ${quantity}`);
            if (quantity > product.quantity) increases.push(`${product.name}: ${product.quantity} → ${quantity}`);
            current.delete(id);
        });
        current.forEach((quantity, id) => newProducts.push(`Produkt #${id}: ${quantity}`));
        return {
            reductions, increases, newProducts,
            hasPositiveChanges: increases.length > 0 || newProducts.length > 0,
            hasChanges: reductions.length > 0 || increases.length > 0 || newProducts.length > 0
        };
    }

    function buildPaidProformaSummary(changes) {
        const section = (title, rows, note) => rows.length ? `<p class="text-start mb-2"><strong>${title}:</strong><br>${rows.map(row => `• ${escapeHtml(row)}`).join('<br>')}<br><small>${note}</small></p>` : '';
        return [
            section('Zmniejszenia', changes.reductions, 'Niewydane sztuki zostaną wykazane po finalizacji.'),
            section('Zwiększenia', changes.increases, 'Dodatkowe sztuki mogą pozostać w zamówieniu albo trafić do domówienia.'),
            section('Nowe produkty', changes.newProducts, 'Produkty nie znajdują się na opłaconej proformie.')
        ].join('') || '<p>Zmiany nie wpływają na opłaconą proformę.</p>';
    }

    // Keyboard shortcuts
    document.addEventListener('keydown', function(e) {
        // Ctrl/Cmd + Enter to add product
        if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
            const addBtn = document.getElementById('addProductBtn');
            if (addBtn && document.activeElement.closest('.card-body')) {
                e.preventDefault();
                addProductToOrder();
            }
        }
    });

</script>

<style>
    /* Custom styles for better UX */
    .quantity-input.is-invalid {
        border-color: #dc3545;
    }

    [data-product-row]:hover {
        background-color: #f8f9fa;
    }

    .line-total {
        color: #198754;
        font-size: 1.05em;
    }

    #orderTotal {
        font-size: 1.5rem;
        color: #0d6efd;
    }

    .card-header.bg-primary {
        background-color: #0d6efd !important;
    }

    .form-label.fw-bold {
        font-weight: 600 !important;
        margin-bottom: 0.5rem;
    }

    .alert {
        box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
    }

    code {
        background-color: #e9ecef;
        padding: 0.2rem 0.4rem;
        border-radius: 0.25rem;
        font-size: 0.875em;
    }

    /* Product Search Styles */
    .product-search-wrapper {
        position: relative;
    }

    #productSearchInput {
        padding-right: 2.5rem;
        font-size: 1rem;
    }

    #productSearchInput:focus {
        border-color: #0d6efd;
        box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
    }

    .search-results-dropdown {
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        background: white;
        border: 1px solid #dee2e6;
        border-radius: 0.375rem;
        max-height: 400px;
        overflow-y: auto;
        z-index: 1000;
        margin-top: 0.25rem;
        box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
        display: none;
    }

    .search-results-dropdown.show {
        display: block;
    }

    .search-result-item {
        padding: 0.75rem 1rem;
        cursor: pointer;
        border-bottom: 1px solid #f0f0f0;
        transition: background-color 0.15s ease-in-out;
    }

    .search-result-item:last-child {
        border-bottom: none;
    }

    .search-result-item:hover,
    .search-result-item.active {
        background-color: #e7f1ff;
    }

    .search-result-sku {
        margin-bottom: 0.25rem;
    }

    .search-result-sku code {
        font-size: 0.85rem;
        background-color: #0d6efd;
        color: white;
        padding: 0.2rem 0.5rem;
    }

    .search-result-name {
        font-weight: 500;
        color: #212529;
        margin-bottom: 0.25rem;
    }

    .search-result-meta {
        display: flex;
        justify-content: space-between;
        align-items: center;
        font-size: 0.875rem;
        color: #6c757d;
    }

    .search-result-price {
        font-weight: 600;
        color: #198754;
    }

    .search-result-package {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
    }

    .search-result-empty {
        padding: 2rem 1rem;
        text-align: center;
        color: #6c757d;
    }

    .search-result-empty i {
        font-size: 2rem;
        margin-bottom: 0.5rem;
        opacity: 0.5;
    }

    .search-result-more {
        padding: 0.5rem 1rem;
        text-align: center;
        font-size: 0.875rem;
        color: #6c757d;
        background-color: #f8f9fa;
        border-top: 1px solid #dee2e6;
    }

    .search-result-item mark {
        background-color: #fff3cd;
        padding: 0.1rem 0.2rem;
        border-radius: 0.2rem;
        font-weight: 600;
    }

    #selectedProductInfo {
        animation: slideDown 0.3s ease-out;
    }

    @keyframes slideDown {
        from {
            opacity: 0;
            transform: translateY(-10px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    /* Loading state */
    .search-loading {
        padding: 1rem;
        text-align: center;
        color: #6c757d;
    }

    .search-loading::after {
        content: "⏳";
        animation: spin 1s linear infinite;
        display: inline-block;
        margin-left: 0.5rem;
    }

    @keyframes spin {
        100% { transform: rotate(360deg); }
    }

    /* Scrollbar styles */
    .search-results-dropdown::-webkit-scrollbar {
        width: 8px;
    }

    .search-results-dropdown::-webkit-scrollbar-track {
        background: #f1f1f1;
        border-radius: 0.375rem;
    }

    .search-results-dropdown::-webkit-scrollbar-thumb {
        background: #888;
        border-radius: 0.375rem;
    }

    .search-results-dropdown::-webkit-scrollbar-thumb:hover {
        background: #555;
    }

    /* Responsive adjustments */
    @media (max-width: 768px) {
        .search-results-dropdown {
            max-height: 300px;
        }

        .search-result-item {
            padding: 0.5rem 0.75rem;
        }
    }

    /* Keyboard shortcut hint */
    .product-search-wrapper small {
        display: block;
        margin-top: 0.25rem;
    }

    /* Focus ring for accessibility */
    #productSearchInput:focus-visible {
        outline: 2px solid #0d6efd;
        outline-offset: 2px;
    }
</style>
