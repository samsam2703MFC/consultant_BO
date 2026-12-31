<?php
$this->view("page_components/header");
$h = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$belowPdf = array_filter($rows ?: [], fn($r) => $r['is_available'] && $r['price'] > 0 && $r['price'] < $pdf_min_price);
?>
<style>
    .price-warning {
        color: #f39c12; /* żółty */
        margin-left: 8px;
        cursor: help;
    }
</style>

<div class="page-heading">
    <div class="page-title">
        <div class="row">
            <div class="col-12 col-md-6 order-md-1 order-last">
                <h3>Cena produktu gotowego</h3>
            </div>
            <div class="col-12 col-md-6 order-md-2 order-first">
                <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?=ROOT?>/dashboard">Dashboard</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Cena produktu gotowego
                        </li>
                    </ol>
                </nav>
            </div>
        </div>
    </div>
    <section class="section">
        <div class="card">
            <div class="card-header">
                <h4 class="card-title">Edytuj cenę produktu</h4>
            </div>
            <div class="card-body">
                <?php if (!empty($notice)): ?>
                    <div class="alert alert-success" role="status"><?= $h($notice) ?></div>
                <?php endif; ?>
                <?php if ($rows === false): ?>
                    <div class="alert alert-danger" role="alert">Nie udało się odczytać cennika. Odśwież stronę.</div>
                <?php endif; ?>
                <?php if (!empty($shop)): ?>
                    <div class="alert alert-warning" role="note">Cena nie trafia do sklepu. Ten klient zamawia po cenach ze swojego sklepu, więc zmiana tutaj zmienia tylko cennik w ERP.
                        Cenę w sklepie zmienia <?php if ($shop['path']): ?><a href="<?= ROOT . $h($shop['path']) ?>"><?= $h($shop['screen']) ?></a><?php else: ?><?= $h($shop['screen']) ?> (brak dostępu : poproś administratora)<?php endif; ?>.</div>
                <?php endif; ?>
                <?php if ($belowPdf): ?>
                    <p class="text-muted small mb-2">Cennik PDF pomija produkty z ceną poniżej <?= (int) $pdf_min_price ?> € : u tego klienta <?= count($belowPdf) ?>.</p>
                <?php endif; ?>
                <div class="row">
                    <div class="col-2"></div>
                    <div class="col-8">
                        <div id="zero-price-alert" class="alert alert-warning d-none text-black" role="alert"></div>
                    </div>


                    <div class="col-4"></div>
                    <div class="col-4 text-center">
                        <h4 id="client_name"><?= $h($client['company'] ?? '') ?></h4>
                    </div>
                </div>
                <div class="row mt-5">

                    <div class="col-4">
                        <div class="row mx-3">
                            <input class="form-control" type="text" placeholder="Wyszukaj po nazwie/SKU..."
                                   onkeyup="searchInTable(this.value)">
                        </div>
                        <div class="row mt-4 mx-3">
                            <div class="form-switch">
                                <input class="form-check-input" type="checkbox" name="show-inactive" id="show-inactive" onchange="toggleInactive(this);" value="1">
                                <label for="show-inactive" class="form-label">Pokaż wyłączone</label>
                            </div>
                        </div>
                    </div>
                    <div class="col-5"></div>
                    <div class="col-3">
                        <div class="row">
                            <button class="btn btn-primary" onclick="getPriceListByClientCSV(<?=$id_customer?>, this)">
                                Pobierz cennik dostępnych produktów [.csv]
                            </button>
                        </div>
                        <div class="row mt-2">
                            <button class="btn btn-info" onclick="getPriceListByClientJSON(<?=$id_customer?>, this)">
                                Pobierz cennik dostępnych produktów [.json]
                            </button>
                        </div>
                        <div class="row mt-4">
                            <a href="<?= ROOT ?>/clients/<?= $id_customer ?>/price-list/global-increase" role="button"
                               class="btn btn-dark ">Podnieś wszystkie ceny</a>
                        </div>
                    </div>
                </div>
                <div class="row mt-4">
                    <div class="col-12">
                        <table class="table table-hover">
                            <thead>
                            <th style="width: 1%"></th>
                            <th style="width: 5%"></th>
                            <th style="width: 10%">SKU</th>
                            <th style="width: 65%">Produkt</th>
                            <th style="width: 19%"></th>
                            </thead>
                            <tbody id="id_final_product_table">
                            <?php if (!empty($rows)): ?>
                                <?php foreach ($rows as $row): ?>
                                <?php $rowClass = $row['is_available'] == 0 ? "hideRow prod-inactive bg-light-danger" : ""; ?>
                                    <tr class="<?=$rowClass?>">
                                        <td></td>
                                        <td>
                                            <?php if($row['is_available'] == 0): ?>
                                                <button class="btn btn-success btn-sm" onclick="enableProduct(<?=$row['id']?>, <?=$id_customer?>, this)"> <i class="icon dripicons-return"></i></button>
                                            <?php else: ?>
                                                <button class="btn btn-danger btn-sm" onclick="disableProduct(<?=$row['id']?>, <?=$id_customer?>, this)" > <i class="icon dripicons-trash"></i></button>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= $row['id'] ?></td>
                                        <td><?= $h($row['name']) ?></td>
                                        <td>
                                            <input type="number" class="form-control" min="0" step="0.01" aria-label="Cena : <?= $h($row['name']) ?>"
                                                   value="<?= $row['price'] ?>" data-saved="<?= $row['price'] ?>" disabled>
                                            <?php if ($row['price_source'] === 'standard'): ?><small class="text-muted" data-standard>standardowa, brak ceny klienta</small><?php endif; ?>
                                        </td>
                                        <td>
                                            <button class="btn btn-warning" type="button" onclick="enableUpdate(this)">
                                                Zmień
                                            </button>
                                            <button class="btn btn-success" type="button"
                                                    onclick="saveNewPrice('<?= $row['id'] ?>', '<?= $row['id_customer'] ?>', this)"
                                                    style="display: none">Zapisz
                                            </button>
                                            <button class="btn btn-outline-secondary" type="button" onclick="cancelUpdate(this)"
                                                    style="display: none">Anuluj
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>


<?php $this->view("page_components/footer"); ?>

<script>

    document.addEventListener("DOMContentLoaded", checkZeroPrices);


    function toggleInactive(inactive_switch){
        const table = document.getElementById("id_final_product_table");
        const rows = table.getElementsByTagName("tr");

        for (let i = 0; i < rows.length; i++) {
            if(inactive_switch.checked){
                rows[i].classList.remove("hideRow");
            } else {
                if(rows[i].classList.contains("prod-inactive")){
                    rows[i].classList.add("hideRow");
                }
            }
        }
    }

    // Cena 0 przechodzi dopiero po potwierdzeniu (serwer odpowiada 428).
    const ZERO_PRICE = 428;
    async function patchPrice(url, data) {
        let res = await api(url, {method: 'PATCH', data});
        if (!res.ok && res.status === ZERO_PRICE) {
            const answer = await Swal.fire({
                title: 'Cena 0', text: res.message, icon: 'warning', showCancelButton: true,
                confirmButtonText: 'Tak, produkt bezpłatny', cancelButtonText: 'Anuluj'
            });
            if (!answer.isConfirmed) return null;
            res = await api(url, {method: 'PATCH', data: {...data, confirm_zero: 1}});
        }
        return res;
    }

    function priceSaved(row, price) {
        const input = row.querySelector("input[type='number']");
        input.value = Number(price).toFixed(2);
        input.dataset.saved = input.value;
        row.querySelector('[data-standard]')?.remove();
    }

    async function setAvailable(id_product, id_client, btn, available) {
        const row = btn.closest('tr');
        btn.disabled = true;
        let res = null;
        try {
            res = await patchPrice(`/ajax/clients/${id_client}/products/${id_product}/status`, {available});
        } catch (err) {
            res = {ok: false};
        }
        btn.disabled = false;
        if (!res) return;
        showSnack(res.ok, res.message, res.message);
        if (!res.ok) return;
        // Pierwsze włączenie zapisuje cenę standardową jako cenę klienta.
        if (res.price !== undefined) priceSaved(row, res.price);
        row.classList.toggle('bg-light-danger', !available);
        row.classList.toggle('prod-inactive', !available);
        row.classList.toggle('hideRow', !available && !document.getElementById('show-inactive').checked);
        btn.parentNode.innerHTML = available
            ? `<button class="btn btn-danger btn-sm" onclick="disableProduct(${id_product}, ${id_client}, this)"> <i class="icon dripicons-trash"></i></button>`
            : `<button class="btn btn-success btn-sm" onclick="enableProduct(${id_product}, ${id_client}, this)"> <i class="icon dripicons-return"></i></button>`;
        checkZeroPrices();
    }

    function disableProduct(id_product, id_client, btn){
        return setAvailable(id_product, id_client, btn, 0);
    }

    function enableProduct(id_product, id_client, btn){
        return setAvailable(id_product, id_client, btn, 1);
    }

    function editMode(row, on) {
        const [edit, save, cancel] = row.cells[5].querySelectorAll('button');
        edit.style.display = on ? 'none' : 'inline-block';
        save.style.display = cancel.style.display = on ? 'inline-block' : 'none';
        const input = row.querySelector("input[type='number']");
        input.disabled = !on;
        if (on) input.focus();
    }

    function enableUpdate(btn) {
        editMode(btn.closest('tr'), true);
    }

    function cancelUpdate(btn) {
        const input = btn.closest('tr').querySelector("input[type='number']");
        input.value = input.dataset.saved;
        editMode(btn.closest('tr'), false);
    }

    async function saveNewPrice(id_product, id_customer, btn) {
        const row = btn.closest('tr');
        const input = row.querySelector("input[type='number']");
        btn.disabled = true;
        let res = null;
        try {
            res = await patchPrice(`/ajax/clients/${id_customer}/products/${id_product}/price`, {price: input.value});
        } catch (err) {
            res = {ok: false};
        }
        btn.disabled = false;
        if (!res) return;
        showSnack(res.ok, res.message, res.message);
        // Odmowa : pole zostaje otwarte z wpisaną wartością, « Anuluj » przywraca zapisaną cenę.
        if (!res.ok) return;
        priceSaved(row, input.value);
        editMode(row, false);
        checkZeroPrices();
    }

    async function getPriceListByClientCSV(idCustomer, btn){

        if(document.getElementById("zero-price-alert").innerText !== ""){
            const confirmResult = await Swal.fire({
                title: "Uwaga!",
                text: "Produkty z ceną 0 nie będą zawarte w pliku. Czy chcesz kontynuować?",
                icon: "warning",
                showCancelButton: true,
                confirmButtonText: "Tak",
                cancelButtonText: "Anuluj"
            });
            if (!confirmResult.isConfirmed) return;
        }

        const clientName = document.getElementById('client_name').innerText;

        //add spiner to btn
        btn.disabled = true;
        btn.innerHTML = 'Pobieranie...';


        try {
            await downloadCSV(
                `/ajax/clients/${idCustomer}/price-list/csv`,
                {},
                `price_list_${clientName}.csv`
            );


        } catch (err) {
            console.error(err);
            showSnack(false, err.message || 'Something went wrong.');
        } finally {
            btn.innerHTML = 'Pobierz cennik dostępnych produktów [.csv]';
            btn.disabled = false;
        }
    }

    async function getPriceListByClientJSON(idCustomer, btn){

        if(document.getElementById("zero-price-alert").innerText !== ""){
            const confirmResult = await Swal.fire({
                title: "Uwaga!",
                text: "Produkty z ceną 0 nie będą zawarte w pliku. Czy chcesz kontynuować?",
                icon: "warning",
                showCancelButton: true,
                confirmButtonText: "Tak",
                cancelButtonText: "Anuluj"
            });
            if (!confirmResult.isConfirmed) return;
        }

        const clientName = document.getElementById('client_name').innerText;

        // Spinner
        btn.disabled = true;
        const originalText = btn.innerHTML;
        btn.innerHTML = 'Pobieranie...';

        try {
            const response = await fetch(`<?= ROOT ?>/ajax/clients/${idCustomer}/price-list/json`);

            if (!response.ok) {
                throw new Error('Błąd pobierania pliku');
            }

            // Pobierz dane JSON
            const blob = await response.blob();

            // Stwórz link do pobrania
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `price_list_${clientName}_${new Date().toISOString().slice(0,10)}.json`;
            document.body.appendChild(a);
            a.click();

            // Cleanup
            window.URL.revokeObjectURL(url);
            document.body.removeChild(a);

            showSnack(true, 'Plik JSON został pobrany');
        } catch (err) {
            console.error(err);
            showSnack(false, err.message || 'Wystąpił błąd podczas pobierania pliku JSON');
        } finally {
            btn.innerHTML = originalText;
            btn.disabled = false;
        }
    }

    function searchInTable(input_value) {
        const filter = input_value.toUpperCase();
        const table = document.getElementById("id_final_product_table");
        const tr = table.getElementsByTagName("tr");

        for (let i = 0; i < tr.length; i++) {
            const tds = tr[i].getElementsByTagName("td");
            if (tds.length >= 4) {
                const skuText = tds[2].textContent.toUpperCase();
                const nameText = tds[3].textContent.toUpperCase();

                // sprawdzenie, czy którakolwiek kolumna zawiera filtr
                if (skuText.indexOf(filter) > -1 || nameText.indexOf(filter) > -1) {
                    tr[i].style.display = "";
                } else {
                    tr[i].style.display = "none";
                }
            }
        }
    }

    function checkZeroPrices() {
        const rows = document.querySelectorAll("#id_final_product_table tr");
        const alertBox = document.getElementById("zero-price-alert");
        let zeroPriceCount = 0;

        rows.forEach(row => {
            if(row.classList.contains("hideRow") || row.classList.contains("prod-inactive")) return;


            const priceInput = row.querySelector("input[type='number']");
            if (!priceInput) return;

            const price = parseFloat(priceInput.value);
            const firstCell = row.cells[0]; // kolumna z ikoną

            // usuń starą ikonę, jeśli istnieje
            const existingIcon = firstCell.querySelector(".price-warning");
            if (existingIcon) existingIcon.remove();

            row.classList.remove("bg-light-warning");

            // jeśli cena = 0 → dodaj nową ikonę
            if (price === 0) {
                zeroPriceCount++;

                const warning = document.createElement("i");
                warning.className = "bi bi-exclamation-triangle-fill price-warning";
                warning.title = "Cena produktu wynosi 0";
                warning.setAttribute("data-bs-toggle", "tooltip");
                new bootstrap.Tooltip(warning);

                firstCell.appendChild(warning);
                row.classList.add("bg-light-warning");
            }

        });

        // aktualizacja komunikatu
        if (zeroPriceCount > 0) {
            alertBox.classList.remove("d-none");
            alertBox.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-2"></i>
            ${zeroPriceCount} ${zeroPriceCount === 1 ? "produkt ma" : "produktów ma"} cenę 0.`;
        } else {
            alertBox.classList.add("d-none");
            alertBox.innerHTML = "";
        }
    }

</script>
