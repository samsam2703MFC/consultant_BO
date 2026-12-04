<?php $this->view("page_components/header"); ?>
<?php
// [458] Audit UX E-45 / E-56 / E-57 : ceny na fakturze WDT — bez kolumny z identyfikatorem wewnętrznym, cena do edycji od
// razu (« Zapisz » w wierszu, ten sam zapis PATCH co dawniej), nagłówek w <tr>, pole z nazwą dostępną.
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$locked = !empty($isLocked);
?>
<div class="page-heading">
    <div class="page-title">
        <h3>Ceny na fakturze WDT</h3>
        <p class="text-subtitle text-muted">Cena za karton każdego produktu faktury (przed wysłaniem do KSeF).</p>
    </div>
    <section class="section">
        <div class="card">
            <div class="card-body">
                <?php if ($locked): ?><div class="alert alert-warning"><span class="tag-warn">Zablokowane</span> Pozycje tego WDT są zablokowane, ponieważ dokument został przekazany do KSeF. Zmiany wymagają faktury korygującej.</div><?php endif; ?>
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger" role="alert"><?= implode("<br>", array_map($e, $errors)) ?></div>
                <?php endif; ?>
                <?php if (!empty($rows)): ?>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr>
                            <th>Produkt</th>
                            <th class="text-end">Sugerowana cena</th>
                            <th>Cena / karton</th>
                            <th><span class="visually-hidden">Akcje</span></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr data-product="<?= (int) $row['id_product'] ?>">
                                <td><?= $e($row['name']) ?></td>
                                <td class="text-end"><?= $e($row['suggested_price']) ?></td>
                                <td><input type="number" class="form-control form-control-sm" min="0" step="0.01" name="price_carton"
                                           value="<?= $e($row['price_carton']) ?>" aria-label="Cena / karton : <?= $e($row['name']) ?>" <?= $locked ? 'disabled' : '' ?>></td>
                                <td><?php if (!$locked): ?><button class="btn btn-sm btn-outline-primary" type="button" data-save-price>Zapisz</button><?php endif; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                    <p class="at-empty">Brak pozycji na tej fakturze.</p>
                <?php endif; ?>
                <a href="<?= ROOT ?>/shipments" class="btn btn-outline-secondary mt-3">Wysyłki i dokumenty</a>
            </div>
        </div>
    </section>
</div>


<?php $this->view("page_components/footer"); ?>

<script type="text/javascript">
    document.querySelectorAll('[data-save-price]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const row = btn.closest('tr');
            const idProduct = row.dataset.product;
            const idDoc = <?= json_encode((string) ($id_wdt ?? '')) ?>;
            btn.disabled = true;
            api(`/ajax/wdt-documents/${idDoc}/products/${idProduct}`, {
                method: 'PATCH',
                data: {id_product: idProduct, price_carton: row.querySelector('[name=price_carton]').value, id_document_wdt: idDoc}
            }).then(function (res) {
                showSnack(res.ok, res.message || 'Wystąpił błąd podczas aktualizacji ceny produktu.', res.message || 'Zapisano.');
            }).catch(function (err) {
                showSnack(false, err?.message || 'Wystąpił błąd podczas aktualizacji ceny produktu.');
            }).finally(function () { btn.disabled = false; });
        });
    });
</script>
