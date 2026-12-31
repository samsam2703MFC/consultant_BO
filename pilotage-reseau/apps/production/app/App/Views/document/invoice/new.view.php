<?php
$this->view("page_components/header");
$h = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
// Jedna lista dla wyboru produktu i dla skryptu : id => produkt.
$productMap = [];
foreach (($price_list ?? []) as $item) {
    $productMap[(int) $item->getIdProduct()] = [
        'id' => (int) $item->getIdProduct(), 'name' => (string) $item->getProductName(), 'single_price' => round((float) $item->getPriceNet(), 2),
        'tax_perc' => (float) $item->getVatRate(), 'ppc' => (int) $item->getPackageSize(), 'source' => $item->getPriceSource(),
    ];
}
?>

<div class="page-heading">
    <div class="page-title">
        <h3>Nowa faktura</h3>
        <p class="text-subtitle text-muted">Faktura sprzedaży dla klienta : produkty, ilości, ceny.</p>
    </div>
    <div class="mb-3"><a class="btn btn-outline-secondary btn-sm" href="<?= ROOT ?>/invoice-documents"><i class="bi bi-list-ul me-1"></i>Wszystkie faktury</a></div>
    <?php /* ERP wysyła do KSeF tylko faktury WDT (KsefWdtInvoiceXmlMapper) : tej faktury nie ma w KSeF. */ ?>
    <div class="alert alert-warning">Faktury z tej strony <strong>nie trafiają do KSeF</strong> : ERP wysyła tam tylko faktury WDT. Fakturę dla klienta w Polsce wystaw także w programie księgowym.</div>
    <section class="section">

        <?php if (!empty($client)): ?>
        <div class="card mb-3">
            <div class="card-body py-3">
                <div class="d-flex align-items-start gap-4 flex-wrap">

                    <div class="flex-shrink-0">
                        <div class="avatar avatar-xl bg-light-primary rounded-circle d-flex align-items-center justify-content-center" style="width:56px;height:56px;">
                            <span class="fw-bold text-primary fs-4">
                                <?= htmlspecialchars(mb_strtoupper(mb_substr($client['name'] ?? '?', 0, 1) . mb_substr($client['surname'] ?? '', 0, 1))) ?>
                            </span>
                        </div>
                    </div>

                    <div class="flex-grow-1">
                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
                            <div>
                                <h5 class="mb-0 fw-semibold">
                                    <?= htmlspecialchars($client['company'] ?? '') ?>
                                </h5>
                                <span class="text-muted small">
                                    <?= htmlspecialchars(($client['name'] ?? '') . ' ' . ($client['surname'] ?? '')) ?>
                                </span>
                            </div>
                            <div class="d-flex gap-2 flex-wrap">
                                <?php if (!empty($client['active'])): ?>
                                    <span class="badge bg-light-success text-success">Aktywny</span>
                                <?php endif; ?>
                                <?php if (!empty($client['default_currency'])): ?>
                                    <span class="badge bg-light-info text-info">
                                        <i class="bi bi-currency-exchange me-1"></i><?= htmlspecialchars($client['default_currency']) ?>
                                    </span>
                                <?php endif; ?>
                                <?php if (isset($client['payment_termin'])): ?>
                                    <span class="badge bg-light-secondary text-secondary">
                                        Termin: <?= (int)$client['payment_termin'] ?> dni
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="row g-3 mt-1">
                            <div class="col-12 col-md-4">
                                <div class="d-flex align-items-start gap-2">
                                    <i class="bi bi-geo-alt text-muted mt-1"></i>
                                    <div>
                                        <div class="small fw-semibold text-muted text-uppercase" style="font-size:.7rem;letter-spacing:.05em;">Adres</div>
                                        <div><?= htmlspecialchars(($client['fac_street'] ?? '') . ' ' . ($client['fac_street_num'] ?? '')) ?></div>
                                        <div><?= htmlspecialchars(($client['fac_zip'] ?? '') . ' ' . ($client['fac_town'] ?? '')) ?></div>
                                        <?php if (!empty($client['fac_country'])): ?>
                                            <div class="text-muted small"><?= htmlspecialchars($client['fac_country']) ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12 col-md-4">
                                <div class="d-flex align-items-start gap-2">
                                    <i class="bi bi-envelope text-muted mt-1"></i>
                                    <div>
                                        <div class="small fw-semibold text-muted text-uppercase" style="font-size:.7rem;letter-spacing:.05em;">Kontakt</div>
                                        <?php if (!empty($client['email_head'])): ?>
                                            <div><a href="mailto:<?= htmlspecialchars($client['email_head']) ?>" class="text-reset"><?= htmlspecialchars($client['email_head']) ?></a></div>
                                        <?php endif; ?>
                                        <?php if (!empty($client['phone_head'])): ?>
                                            <div class="text-muted small"><?= htmlspecialchars($client['phone_head']) ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12 col-md-4">
                                <div class="d-flex align-items-start gap-2">
                                    <i class="bi bi-receipt text-muted mt-1"></i>
                                    <div>
                                        <div class="small fw-semibold text-muted text-uppercase" style="font-size:.7rem;letter-spacing:.05em;">NIP</div>
                                        <div class="fw-semibold"><?= htmlspecialchars($client['tax_number'] ?? '—') ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($client['franchisee_id']) || !empty($client['franchise_network_id'])): ?>
        <div class="alert alert-info d-flex align-items-center gap-2 py-2 mb-3">
            <i class="bi bi-info-circle-fill fs-5 flex-shrink-0"></i>
            <span>
                Klient posiada przypisany cennik zewnętrzny. Produkty nieobecne w cenniku zewnętrznym
                lub oznaczone jako nieaktywne otrzymają cenę klienta z ERP albo <strong>cenę standardową</strong>.
            </span>
        </div>
        <?php endif; ?>

        <?php // P10 : wypełnij fakturę z zamówienia albo z WZ klienta (linie, kartony, ceny z cennika klienta). ?>
        <div class="card mb-3"><div class="card-body py-3">
            <form method="GET" class="d-flex flex-wrap align-items-end gap-2">
                <div><label class="form-label small mb-1" for="prefillOrder">Wypełnij z zamówienia</label>
                    <select class="form-select form-select-sm" id="prefillOrder" name="order"><option value="">—</option>
                        <?php foreach (($recent_orders ?? []) as $o): ?><option value="<?= (int) $o['id'] ?>" <?= (int) ($_GET['order'] ?? 0) === (int) $o['id'] ? 'selected' : '' ?>>#<?= (int) $o['id'] ?><?= $o['reference'] ? ' · ' . htmlspecialchars($o['reference'], ENT_QUOTES, 'UTF-8') : '' ?><?= $o['expected_shipping_date'] ? ' · ' . htmlspecialchars(date('d.m.Y', strtotime($o['expected_shipping_date'])), ENT_QUOTES, 'UTF-8') : '' ?></option><?php endforeach; ?>
                    </select></div>
                <div><label class="form-label small mb-1" for="prefillWz">albo z WZ</label>
                    <select class="form-select form-select-sm" id="prefillWz" name="wz"><option value="">—</option>
                        <?php foreach (($recent_wz ?? []) as $w): ?><option value="<?= (int) $w['id'] ?>" <?= (int) ($_GET['wz'] ?? 0) === (int) $w['id'] ? 'selected' : '' ?>><?= htmlspecialchars($w['doc_num'], ENT_QUOTES, 'UTF-8') ?><?= $w['established_date'] ? ' · ' . htmlspecialchars(date('d.m.Y', strtotime($w['established_date'])), ENT_QUOTES, 'UTF-8') : '' ?></option><?php endforeach; ?>
                    </select></div>
                <button class="btn btn-sm btn-outline-primary" type="submit"><i class="bi bi-magic"></i> Wypełnij linie</button>
            </form>
            <?php if (!empty($prefill_label)): ?>
                <div class="alert alert-light-primary small mt-2 mb-0"><i class="bi bi-info-circle"></i> Linie z <?= htmlspecialchars($prefill_label, ENT_QUOTES, 'UTF-8') ?> : sprawdź ilości i ceny przed zapisem<?= !empty($prefill_missing_price) ? ' — ' . (int) $prefill_missing_price . ' produkt(y) bez ceny uzgodnionej z klientem (cena z zamówienia albo standardowa)' : '' ?>.</div>
            <?php endif; ?>
        </div></div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger" role="alert"><?= implode('<br>', array_map($h, $errors)) ?></div>
        <?php endif; ?>

        <div class="card">

            <div class="card-body">
                <form method="POST" id="invoiceForm">
                    <div class="row">
                        <div class="col-12">
                            <table class="table table-hover">
                                <thead><tr>
                                <th style="width: 10%">Numer</th>
                                <th style="width: 40%">Produkt</th>
                                <th style="width: 10%">Ilość kartonów</th>
                                <th style="width: 10%">Cena/karton</th>
                                <th style="width: 10%">Stawka VAT</th>
                                <th style="width: 10%">Sztuk/karton</th>
                                <th style="width: 10%"><span class="visually-hidden">Akcje</span></th>
                                </tr></thead>
                                <tbody id="product_table">
                                <?php if (!empty($old_values['invoice_product'])): ?>
                                    <?php foreach ($old_values['invoice_product'] as $old_product): ?>
                                        <tr>
                                            <td>
                                                <?= (int) $old_product['id'] ?>
                                                <input type="hidden"
                                                       name="invoice_product[<?= (int) $old_product['id'] ?>][id]"
                                                       value="<?= (int) $old_product['id'] ?>">
                                            </td>
                                            <td>
                                                <?= htmlspecialchars((string) $old_product['product_name'], ENT_QUOTES, 'UTF-8') ?>
                                                <input type="hidden"
                                                       name="invoice_product[<?= (int) $old_product['id'] ?>][product_name]"
                                                       value="<?= htmlspecialchars((string) $old_product['product_name'], ENT_QUOTES, 'UTF-8') ?>">
                                            </td>
                                            <td>
                                                <input type="number" class="form-control" min="1" step="1"
                                                       name="invoice_product[<?= (int) $old_product['id'] ?>][quantity]"
                                                       value="<?= $h($old_product['quantity']) ?>" required>
                                            </td>
                                            <td>
                                                <input type="number" class="form-control" min="0" step="0.01" data-price
                                                       name="invoice_product[<?= (int) $old_product['id'] ?>][single_price]"
                                                       value="<?= $h($old_product['single_price']) ?>" required>
                                            </td>
                                            <td>
                                                <input type="number" class="form-control" min="0" max="100" step="1"
                                                       name="invoice_product[<?= (int) $old_product['id'] ?>][tax_perc]"
                                                       value="<?= $h($old_product['tax_perc']) ?>" required>
                                            </td>
                                            <td>
                                                <input type="number" class="form-control" min="0" step="1"
                                                       name="invoice_product[<?= (int) $old_product['id'] ?>][ppc]"
                                                       value="<?= $h($old_product['ppc']) ?>" required>
                                            </td>
                                            <td>
                                                <button class="btn btn-danger" type="button"
                                                        onclick="removeProduct(this)">X
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                </tbody>
                                <tbody>
                                <tr>
                                    <td colspan="2">
                                        <select class="form-select choices" name="product">
                                            <option value=""><?= $productMap ? 'Wybierz produkt' : 'Brak aktywnych produktów' ?></option>
                                            <?php foreach ($productMap as $product): ?>
                                                <option value="<?= $product['id'] ?>"><?= $h($product['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td><input type="number" min="1" step="1" class="form-control" aria-label="Ilość kartonów nowego produktu"></td>
                                    <td>
                                        <button class="btn btn-outline-primary" type="button" onclick="add(this)">Dodaj</button>
                                    </td>
                                    <td colspan="3" class="text-danger small" id="addMessage" role="alert"></td>
                                </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <?php if (!empty($ask_zero)): ?>
                        <div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="confirmZero" name="confirm_zero" value="1">
                            <label class="form-check-label" for="confirmZero">Produkty z ceną 0 są bezpłatne</label></div>
                    <?php endif; ?>
                    <?php if (!empty($ask_duplicate)): ?>
                        <div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="confirmDuplicate" name="confirm_duplicate" value="1">
                            <label class="form-check-label" for="confirmDuplicate">Wystaw drugą taką samą fakturę</label></div>
                    <?php endif; ?>
                    <div class="row">
                        <div class="col-4">
                            <button class="btn btn-primary" id="invoiceSubmit">Utwórz fakturę</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </section>
</div>

<?php $this->view("page_components/footer") ?>

<script>

    // Mapa id_product => dane produktu : ta sama lista co w polu wyboru.
    const PRODUCT_MAP = <?= json_encode((object) $productMap, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;

    // Uzupełnij pola w wierszu dodawania po wyborze produktu z selecta
    document.addEventListener('DOMContentLoaded', function () {
        const select = document.querySelector('tbody:last-child select[name="product"]');
        if (select) {
            select.addEventListener('change', function () {
                fillAddRowFromPriceList(this);
            });
            // Uzupełnij od razu przy załadowaniu jeśli coś jest wybranie
            fillAddRowFromPriceList(select);
        }
    });

    function fillAddRowFromPriceList(select) {
        const productId = parseInt(select.value, 10);
        const row       = select.closest('tr');
        if (!row) return;

        const inputs = row.querySelectorAll('input.form-control');
        // inputs[0] = ilość (jedyne pole które wypełnia użytkownik – nie ruszamy)

        // Wyczyść poprzednie podpowiedzi
        const hint = row.querySelector('.price-hint');
        if (hint) hint.remove();

        if (!PRODUCT_MAP[productId]) return;

        const p = PRODUCT_MAP[productId];

        // Wstaw informację o cenie i ppc jako podpowiedź pod selectem
        const info = document.createElement('small');
        info.className = 'text-muted price-hint d-block mt-1';
        const source = {client: 'cena klienta', shop: 'cena ze sklepu', standard: 'cena standardowa, brak ceny klienta'}[p.source] || '';
        info.textContent = `Cena: ${p.single_price.toFixed(2)}${source ? ` (${source})` : ''} | VAT: ${p.tax_perc}% | Sztuk/karton: ${p.ppc}`;
        select.closest('td').appendChild(info);
    }

    function isExistInTable(table_name, id) {
        const rows = document.getElementById(table_name).rows;
        for (let i = 0; i < rows.length; i++) {
            if (rows[i].cells[0].innerText == id) {
                return true;
            }
        }
        return false;
    }

    function add(button) {
        const row       = button.closest('tr');
        const select    = row.querySelector('select[name="product"]');
        const productId = parseInt(select.value, 10);
        const message   = document.getElementById('addMessage');
        message.textContent = '';

        if (!PRODUCT_MAP[productId]) {
            message.textContent = Object.keys(PRODUCT_MAP).length ? 'Wybierz produkt z listy.' : 'Brak aktywnych produktów do wyboru.';
            return;
        }
        if (isExistInTable("product_table", productId)) {
            message.textContent = 'Ten produkt jest już na fakturze : zmień ilość w jego linii.';
            return;
        }

        const quantityInput = row.querySelector('input.form-control');
        const quantity      = quantityInput ? quantityInput.value : '';

        if (!/^[1-9]\d*$/.test(quantity)) {
            message.textContent = 'Podaj całkowitą liczbę kartonów większą od 0.';
            return;
        }

        const p = PRODUCT_MAP[productId];
        insertIntoTable({
            id:           p.id,
            name:         p.name,
            single_price: p.single_price,
            tax_perc:     p.tax_perc,
            ppc:          p.ppc,
        }, row, quantity);

        select.selectedIndex = 0;
        if (quantityInput) quantityInput.value = '';
        const hint = row.querySelector('.price-hint');
        if (hint) hint.remove();
        // Odśwież podpowiedź dla nowo wybranej (pierwszej) opcji
        fillAddRowFromPriceList(select);
    }

    function insertIntoTable(product_data, row, quantityOverride) {
        const input    = row.querySelector('input.form-control');
        const quantity = quantityOverride ?? (input ? input.value : '');
        const table    = document.getElementById("product_table");

        const new_row = table.insertRow(table.rows.length);
        new_row.insertCell(0).innerHTML = `${product_data.id} <input type="hidden" name="invoice_product[${product_data.id}][id]" value="${product_data.id}">`;
        const name_cell = new_row.insertCell(1);
        name_cell.innerHTML = `<input type="hidden" name="invoice_product[${product_data.id}][product_name]">`;
        name_cell.firstChild.value = product_data.name;
        name_cell.prepend(product_data.name + ' ');
        new_row.insertCell(2).innerHTML = `<input type="number" min="1" step="1" class="form-control" name="invoice_product[${product_data.id}][quantity]" value="${quantity}" required>`;
        new_row.insertCell(3).innerHTML = `<input type="number" min="0" step="0.01" data-price class="form-control" name="invoice_product[${product_data.id}][single_price]" value="${product_data.single_price}" required>`;
        new_row.insertCell(4).innerHTML = `<input type="number" min="0" max="100" step="1" class="form-control" name="invoice_product[${product_data.id}][tax_perc]" value="${product_data.tax_perc ?? 0}" required>`;
        new_row.insertCell(5).innerHTML = `<input type="number" min="0" step="1" class="form-control" name="invoice_product[${product_data.id}][ppc]" value="${product_data.ppc}" required>`;
        new_row.insertCell(6).innerHTML = `<button class="btn btn-danger btn-sm" type="button" onclick="removeProduct(this)" aria-label="Usuń produkt ${String(product_data.name).replace(/[&<>"']/g, '')}"><i class="bi bi-trash" aria-hidden="true"></i></button>`;

        if (!quantityOverride && input) input.value = '';
    }

    function removeProduct(button) {
        button.parentNode.parentNode.remove();
    }

    // Jeden zapis na formularz : przycisk zablokowany po wysłaniu (powrót « wstecz » go odblokowuje).
    document.getElementById('invoiceForm').addEventListener('submit', function (event) {
        const submit = document.getElementById('invoiceSubmit');
        const message = document.getElementById('addMessage');
        if (!document.getElementById('product_table').rows.length) {
            event.preventDefault();
            message.textContent = 'Dodaj co najmniej jeden produkt do faktury.';
            return;
        }
        submit.disabled = true;
    });
    window.addEventListener('pageshow', () => { document.getElementById('invoiceSubmit').disabled = false; });

</script>
