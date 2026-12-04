<?php $this->view("page_components/header"); ?>
<?php
// [458] Audit UX E-45 / E-55 / E-56 / E-57 : powody różnic — lista powodów z nazwami (wybór wpisuje powód do pola),
// zapis przez PATCH /ajax/difference-documents/{id}/products/{idProduct} (dawny adres ajax/diff/update nie istniał),
// stan różnicy słowem, nagłówek tabeli w <tr>, pola z nazwą dostępną.
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
?>
<div class="page-heading">
    <div class="page-title">
        <h3>Powody różnic</h3>
        <p class="text-subtitle text-muted">Zamówione kontra wysłane : powód każdej różnicy trafia do dokumentu różnic.</p>
    </div>
    <section class="section">
        <div class="card">
            <div class="card-body">
                <?php if(!empty($errors)):?>
                    <div class="alert alert-danger" role="alert"><?=implode("<br>", array_map($e, $errors))?></div>
                <?php endif; ?>
                <?php if(!empty($rows)): ?>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr>
                            <th>Produkt</th>
                            <th class="text-end">Zamówiona ilość</th>
                            <th class="text-end">Wysłana ilość</th>
                            <th class="text-end">Różnica</th>
                            <th>Powód różnicy</th>
                            <th><span class="visually-hidden">Akcje</span></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach($rows as $row): ?>
                            <?php $diff = $row['quantity_ordered'] - $row['invoiced_quantity']; ?>
                            <tr data-doc="<?=(int) $row['id_document_order_shipping_difference']?>" data-product="<?=(int) $row['id_product']?>">
                                <td><?=$e($row['product_name'])?></td>
                                <td class="text-end"><?=$e($row['quantity_ordered'])?></td>
                                <td class="text-end"><?=$e($row['invoiced_quantity'])?></td>
                                <td class="text-end"><?=$e($diff)?><?php if ($diff != 0): ?> <span class="tag-warn"><?=$diff > 0 ? 'brak' : 'nadmiar'?></span><?php endif; ?></td>
                                <td>
                                    <?php if(!empty($missing_reasons)): ?>
                                        <select class="form-select form-select-sm mb-1" data-reason-pick aria-label="Powód różnicy z listy : <?=$e($row['product_name'])?>">
                                            <option value="">— wybierz powód z listy —</option>
                                            <?php foreach($missing_reasons as $reason): ?>
                                                <option value="<?=$e($reason['name'])?>" <?=$reason['name'] === $row['difference_reason'] ? 'selected' : ''?>><?=$e($reason['name'])?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php endif; ?>
                                    <input type="text" class="form-control form-control-sm" name="difference_reason" maxlength="255" value="<?=$e($row['difference_reason'])?>" aria-label="Powód różnicy : <?=$e($row['product_name'])?>">
                                </td>
                                <td><button type="button" class="btn btn-sm btn-outline-primary" data-save-reason>Zapisz</button></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                    <p class="at-empty">Brak produktów w tym dokumencie różnic.</p>
                <?php endif; ?>
                <a href="<?=ROOT?>/shipments/differences" class="btn btn-outline-secondary mt-3">Różnice i problemy dostaw</a>
            </div>
        </div>
    </section>
</div>

<?php $this->view("page_components/footer"); ?>

<script type="text/javascript">
    document.querySelectorAll('[data-reason-pick]').forEach(function (select) {
        select.addEventListener('change', function () {
            if (select.value) select.closest('tr').querySelector('[name=difference_reason]').value = select.value;
        });
    });
    document.querySelectorAll('[data-save-reason]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const row = btn.closest('tr');
            btn.disabled = true;
            api(`/ajax/difference-documents/${row.dataset.doc}/products/${row.dataset.product}`, {
                method: 'PATCH',
                data: {difference_reason: row.querySelector('[name=difference_reason]').value}
            }).then(function (res) {
                showSnack(res.ok, res.message || 'Nie udało się zapisać powodu różnicy.', res.message || 'Zapisano.');
            }).catch(function () {
                showSnack(false, 'Nie udało się zapisać powodu różnicy.');
            }).finally(function () { btn.disabled = false; });
        });
    });
</script>
