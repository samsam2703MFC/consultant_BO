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
        <p class="text-subtitle text-muted">Cena za karton każdego produktu faktury. Zmiana przelicza wartość faktury i dokument różnic.</p>
    </div>
    <section class="section">
        <div class="card">
            <div class="card-body">
                <?php if ($locked): ?><div class="alert alert-warning"><span class="tag-warn">Zablokowane</span> <?= $e($lockReason ?? 'Pozycje tej faktury są zablokowane.') ?></div><?php endif; ?>
                <?php if (!empty($shopOrder)): ?><div class="alert alert-warning d-flex flex-wrap align-items-center gap-2" role="status"><span>Sklep ma jeszcze stare ceny tej dostawy. Po wszystkich poprawkach wyślij mu dane z WDT ponownie.</span>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-send-shop="<?= (int) $shopOrder ?>"><i class="bi bi-arrow-repeat me-1"></i>Wyślij ponownie dane z WDT</button></div><?php endif; ?>
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger" role="alert"><?= implode("<br>", array_map($e, $errors)) ?></div>
                <?php endif; ?>
                <?php if (!empty($rows)): ?>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr>
                            <th>Produkt</th>
                            <th class="text-end">Kartony</th>
                            <th class="text-end">Wartość</th>
                            <th class="text-end">Sugerowana cena</th>
                            <th>Cena / karton</th>
                            <th><span class="visually-hidden">Akcje</span></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr data-product="<?= (int) $row['id_product'] ?>">
                                <td><?= $e($row['name']) ?></td>
                                <td class="text-end"><?= (int) $row['quantity'] ?></td>
                                <td class="text-end"><?= $e(number_format((float) $row['total_net'], 2, ',', ' ')) ?></td>
                                <td class="text-end"><?= $e($row['suggested_price']) ?></td>
                                <td><input type="number" class="form-control form-control-sm" min="0" step="0.01" name="price_carton" data-old="<?= $e($row['price_carton']) ?>"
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
    document.querySelectorAll('[data-send-shop]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            btn.disabled = true;
            api(`/ajax/client-orders/${btn.dataset.sendShop}/notify-integrated`, {method: 'PATCH', data: {id_order: +btn.dataset.sendShop}}).then(function (res) {
                showSnack(res.ok, res.error || res.message || 'Nie zapisano wysyłki do sklepu.', res.message);
                if (res.ok) setTimeout(function () { location.reload(); }, 1500); else btn.disabled = false;
            }).catch(function () {
                showSnack(false, 'Brak połączenia z serwerem. Spróbuj ponownie.');
                btn.disabled = false;
            });
        });
    });
    document.querySelectorAll('[data-save-price]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const row = btn.closest('tr');
            const idProduct = row.dataset.product;
            const idDoc = <?= json_encode((string) ($id_wdt ?? '')) ?>;
            const input = row.querySelector('[name=price_carton]');
            btn.disabled = true;
            api(`/ajax/wdt-documents/${idDoc}/products/${idProduct}`, {
                method: 'PATCH',
                data: {price_carton: input.value, old_price: input.dataset.old}
            }).then(function (res) {
                showSnack(res.ok, res.message || 'Cena nie została zapisana.', res.message || 'Zapisano.');
                if (res.ok) setTimeout(function () { location.reload(); }, res.warning ? 4000 : 1200);   // wartości i sumy z serwera
                else btn.disabled = false;
            }).catch(function () {
                showSnack(false, 'Brak połączenia z serwerem. Odśwież stronę i sprawdź, czy cena jest zapisana.');
                btn.disabled = false;
            });
        });
    });
</script>
