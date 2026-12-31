<?php $this->view("page_components/header"); ?>

<div class="page-heading">
    <div class="page-title">
        <h1>Parametry</h1>
        <p class="text-subtitle text-muted mb-0">Zapasy, alerty i terminy, ceny nowych produktów i wszystkie parametry modułu produkcji ; na dole narzędzia administratora.</p>
    </div>

    <section class="section">

        <?php $sp = $stock_params ?? []; ?>
        <div class="card" id="stock-params">
            <div class="card-header">
                <h2 class="card-title h4 mb-0">Zapasy produktów na magazynie (MTS)</h2>
                <p class="text-muted small mb-0">Stany min. / maks. liczone ze średniej sprzedaży (WDT) — przycisk w karcie produktu i widok « Zapasy wg kategorii » w Kartach produktów.</p>
            </div>
            <div class="card-body">
                <form class="row g-3 align-items-end" id="stockParamsForm" data-params-form>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="spMin">Zapas minimalny (tygodnie sprzedaży)</label>
                        <input class="form-control" id="spMin" name="stock.suggest_min_weeks" inputmode="decimal" value="<?= htmlspecialchars(str_replace('.', ',', (string) ($sp['stock.suggest_min_weeks'] ?? '1'))) ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="spMax">Zapas maksymalny (tygodnie sprzedaży)</label>
                        <input class="form-control" id="spMax" name="stock.suggest_max_weeks" inputmode="decimal" value="<?= htmlspecialchars(str_replace('.', ',', (string) ($sp['stock.suggest_max_weeks'] ?? '3'))) ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="spWeeks">Średnia sprzedaży z ostatnich (tygodni)</label>
                        <input class="form-control" id="spWeeks" name="stock.suggest_weeks" inputmode="numeric" value="<?= htmlspecialchars((string) ($sp['stock.suggest_weeks'] ?? '6')) ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="spSafety">Prognoza zapasu : bezpieczeństwo ponad wyjazd (%)</label>
                        <input class="form-control" id="spSafety" name="stock.plan_safety_pct" inputmode="decimal" value="<?= htmlspecialchars(str_replace('.', ',', (string) ($sp['stock.plan_safety_pct'] ?? '25'))) ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="spFreezer">Zamrażarka : miejsca paletowe (0 = nie podano)</label>
                        <input class="form-control" id="spFreezer" name="stock.freezer_pallet_places" inputmode="numeric" value="<?= htmlspecialchars((string) ($sp['stock.freezer_pallet_places'] ?? '0')) ?>">
                    </div>
                    <div class="col-12 col-md-3 d-grid">
                        <button class="btn btn-outline-primary" type="submit"><i class="bi bi-save me-1"></i> Zapisz parametry zapasów</button>
                    </div>
                    <div class="col-12 form-text" id="stockParamsInfo">Przykład : średnio 10 kartonów sprzedaży na tydzień, minimum 1 tydzień i maksimum 3 tygodnie → stan min. 10 kartonów, maks. 30 kartonów.</div>
                </form>
            </div>
        </div>

        <?php $ap = $alert_params ?? []; ?>
        <div class="card" id="alert-params">
            <div class="card-header">
                <h2 class="card-title h4 mb-0">Alerty i terminy (dzwonek)</h2>
                <p class="text-muted small mb-0">Sprawdzane co kilka minut ; każdy alert pojawia się w dzwonku raz, te same punkty są w « Do zrobienia » na stronie Dzisiaj.
                    Także : zaległe testy nowych produktów (data minęła), minięty termin wprowadzenia i różnice wysyłki bez decyzji (Wysyłki › Różnice i problemy dostaw).</p>
            </div>
            <div class="card-body">
                <form class="row g-3 align-items-end" id="alertParamsForm" data-params-form>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="apComplaint">Reklamacja bez decyzji : alert po (dniach)</label>
                        <input class="form-control" id="apComplaint" name="alerts.complaint_days" inputmode="numeric" value="<?= htmlspecialchars((string) ($ap['alerts.complaint_days'] ?? '3')) ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="apEscalate">Alert pilny (czerwony) po (dniach)</label>
                        <input class="form-control" id="apEscalate" name="alerts.complaint_escalate_days" inputmode="numeric" value="<?= htmlspecialchars((string) ($ap['alerts.complaint_escalate_days'] ?? '7')) ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="apCost">Koszty poprzedniego miesiąca wprowadzone do (dnia miesiąca)</label>
                        <input class="form-control" id="apCost" name="alerts.cost_due_day" inputmode="numeric" value="<?= htmlspecialchars((string) ($ap['alerts.cost_due_day'] ?? '10')) ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="apIssueDays">Różnica / problem dostawy : decyzja w (dniach)</label>
                        <input class="form-control" id="apIssueDays" name="shipping_issue.decision_days" inputmode="numeric" value="<?= htmlspecialchars((string) ($ap['shipping_issue.decision_days'] ?? '3')) ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="apIssueMin">Różnica proforma ↔ WDT od (EUR)</label>
                        <input class="form-control" id="apIssueMin" name="shipping_issue.min_amount" inputmode="numeric" value="<?= htmlspecialchars((string) ($ap['shipping_issue.min_amount'] ?? '1')) ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="apIssueBack">Kolejka różnic : ostatnie (dni)</label>
                        <input class="form-control" id="apIssueBack" name="shipping_issue.lookback_days" inputmode="numeric" value="<?= htmlspecialchars((string) ($ap['shipping_issue.lookback_days'] ?? '45')) ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="apSendStuck">Stan wysyłek : « czeka » po (minutach)</label>
                        <input class="form-control" id="apSendStuck" name="send_status.stuck_minutes" inputmode="numeric" value="<?= htmlspecialchars((string) ($ap['send_status.stuck_minutes'] ?? '30')) ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="apSendBack">Stan wysyłek : błędy z ostatnich (dni)</label>
                        <input class="form-control" id="apSendBack" name="send_status.lookback_days" inputmode="numeric" value="<?= htmlspecialchars((string) ($ap['send_status.lookback_days'] ?? '30')) ?>">
                    </div>
                    <div class="col-12 col-md-3 d-grid">
                        <button class="btn btn-outline-primary" type="submit"><i class="bi bi-save me-1"></i> Zapisz alerty</button>
                    </div>
                    <div class="col-12 form-text">Brak kosztów miesiąca (personel w kalkulatorze kosztów) : rentowność, wynik grup i raport miesięczny liczą go na kosztach z ostatniego wprowadzonego miesiąca.</div>
                </form>
            </div>
        </div>

        <?php
            // Ceny nowych produktów [198] : listy z n_prod_param (« 2.5,3,4 ») pokazane po polsku (« 2,5 ; 3 ; 4 »).
            $np = $new_product_params ?? [];
            $npList = fn(string $v) => implode(' ; ', array_map(fn($x) => str_replace('.', ',', $x), array_filter(explode(',', $v), fn($x) => $x !== '')));
            $npNum = fn(string $v) => str_replace('.', ',', $v);
        ?>
        <div class="card" id="new-product-params">
            <div class="card-header">
                <h2 class="card-title h4 mb-0">Ceny nowych produktów</h2>
                <p class="text-muted small mb-0">Asystent « Nowy produkt testowy », krok « Koszt i cena » : cena fabryczna = koszt surowców na sztukę × współczynnik ;
                    cena w sklepie (netto) = cena fabryczna × mnożnik. Operator wybiera wartość z listy ; domyślna jest zaznaczona.</p>
            </div>
            <div class="card-body">
                <form class="row g-3 align-items-end" id="newProductParamsForm" data-params-form>
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="npCoefs">Współczynniki ceny fabrycznej (oddziel średnikiem)</label>
                        <input class="form-control" id="npCoefs" name="new_product.factory_coefs" value="<?= htmlspecialchars($npList((string) ($np['new_product.factory_coefs'] ?? '2.5,3,4'))) ?>">
                    </div>
                    <div class="col-12 col-md-2">
                        <label class="form-label" for="npCoef">Domyślny</label>
                        <input class="form-control" id="npCoef" name="new_product.factory_coef" inputmode="decimal" value="<?= htmlspecialchars($npNum((string) ($np['new_product.factory_coef'] ?? '3'))) ?>">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="npMults">Mnożniki ceny w sklepie (oddziel średnikiem)</label>
                        <input class="form-control" id="npMults" name="new_product.store_mults" value="<?= htmlspecialchars($npList((string) ($np['new_product.store_mults'] ?? '3,4,5'))) ?>">
                    </div>
                    <div class="col-12 col-md-2">
                        <label class="form-label" for="npMult">Domyślny</label>
                        <input class="form-control" id="npMult" name="new_product.store_mult" inputmode="decimal" value="<?= htmlspecialchars($npNum((string) ($np['new_product.store_mult'] ?? '4'))) ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="npRound">Zaokrąglenie ceny w sklepie (EUR)</label>
                        <input class="form-control" id="npRound" name="new_product.store_round_eur" inputmode="decimal" value="<?= htmlspecialchars($npNum((string) ($np['new_product.store_round_eur'] ?? '0.1'))) ?>">
                    </div>
                    <div class="col-12 col-md-3 d-grid">
                        <button class="btn btn-outline-primary" type="submit"><i class="bi bi-save me-1"></i> Zapisz ceny nowych produktów</button>
                    </div>
                    <div class="col-12 form-text">Przykład : koszt surowców 0,95 zł/szt. × 3,0 = 2,85 zł ≈ 0,68 € (cena fabryczna) ; × 4 = 2,72 € → 2,70 € w sklepie.
                        Sprzedawalność w Belgii (sklep ÷ fabryka) — progi w Marże i koszty.</div>
                </form>
            </div>
        </div>

    </section>
</div>

<script>
    // Alerty i terminy (n_prod_param) : reklamacje bez decyzji, dzień miesiąca na koszty.
    document.getElementById('alertParamsForm').addEventListener('submit', async function (e) {
        e.preventDefault();
        const form = e.target;
        const body = {};
        new FormData(form).forEach((v, k) => { body[k] = v; });
        form.querySelectorAll('.is-invalid').forEach(i => i.classList.remove('is-invalid'));
        const res = await fetch('<?= ROOT ?>/ajax/settings/alert-params', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'Accept': 'application/json'}, body: JSON.stringify(body)});
        const json = await res.json().catch(() => ({}));
        Object.keys(json.errors || {}).forEach(k => { const i = form.querySelector('[name="' + k + '"]'); if (i) i.classList.add('is-invalid'); });
        const msg = json.message || json.error || 'Błąd zapisu.';
        if (typeof Swal !== 'undefined') Swal.fire({icon: json.ok ? 'success' : 'error', text: msg}); else alert(msg);
    });

    // Ceny nowych produktów [198] (n_prod_param) : współczynniki fabryki, mnożniki sklepu, zaokrąglenie.
    document.getElementById('newProductParamsForm').addEventListener('submit', async function (e) {
        e.preventDefault();
        const form = e.target;
        const body = {};
        new FormData(form).forEach((v, k) => { body[k] = v; });
        form.querySelectorAll('.is-invalid').forEach(i => i.classList.remove('is-invalid'));
        const res = await fetch('<?= ROOT ?>/ajax/settings/new-product-params', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'Accept': 'application/json'}, body: JSON.stringify(body)});
        const json = await res.json().catch(() => ({}));
        Object.keys(json.errors || {}).forEach(k => { const i = form.querySelector('[name="' + k + '"]'); if (i) i.classList.add('is-invalid'); });
        const msg = json.message || json.error || 'Błąd zapisu.';
        if (typeof Swal !== 'undefined') Swal.fire({icon: json.ok ? 'success' : 'error', text: msg}); else alert(msg);
    });

    // Parametry zapasów MTS (n_prod_param) : tygodnie min. / maks. i okres średniej sprzedaży.
    document.getElementById('stockParamsForm').addEventListener('submit', async function (e) {
        e.preventDefault();
        const form = e.target;
        const body = {};
        new FormData(form).forEach((v, k) => { body[k] = v; });
        form.querySelectorAll('.is-invalid').forEach(i => i.classList.remove('is-invalid'));
        const res = await fetch('<?= ROOT ?>/ajax/settings/stock-params', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'Accept': 'application/json'}, body: JSON.stringify(body)});
        const json = await res.json().catch(() => ({}));
        Object.keys(json.errors || {}).forEach(k => { const i = form.querySelector('[name="' + k + '"]'); if (i) i.classList.add('is-invalid'); });
        const msg = json.message || json.error || 'Błąd zapisu.';
        if (typeof Swal !== 'undefined') Swal.fire({icon: json.ok ? 'success' : 'error', text: msg}); else alert(msg);
    });

    async function flatAllRecipes() {
        // Loader na czas długiego przeliczania
        const hasSwal = (typeof Swal !== 'undefined' && Swal && typeof Swal.fire === 'function');

        // [457] D-34 : potwierdzenie przed uruchomieniem (jak przy przeliczeniu kosztów i etykiet).
        const ask = 'Odświeżyć składniki wszystkich receptur? To może potrwać kilka minut.';
        if (hasSwal) {
            const result = await Swal.fire({title: 'Potwierdzenie', text: ask, icon: 'warning', showCancelButton: true, confirmButtonText: 'Tak, odśwież', cancelButtonText: 'Anuluj'});
            if (!result.isConfirmed) return;
        } else if (!confirm(ask)) {
            return;
        }

        if (hasSwal) {
            Swal.fire({
                title: 'Proszę czekać',
                text: 'Trwa przeliczanie i wypłaszczanie receptur... To może potrwać kilka minut.',
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });
        }

        try {
            const data = await api('/ajax/settings/flat-all-recipes', {
                method: 'POST'
            });

            if (hasSwal) Swal.close();

            if (data?.ok) {
                if (hasSwal) {
                    await Swal.fire('Sukces', data.message || 'Receptury zostały wypłaszczone.', 'success');
                } else {
                    alert(data.message || 'Receptury zostały wypłaszczone.');
                }
            } else {
                const msg = data?.message || 'Nie udało się wypłaszczyć receptur.';
                if (hasSwal) {
                    Swal.fire('Błąd', msg, 'error');
                } else {
                    alert(msg);
                }
            }
        } catch (error) {
            if (hasSwal) Swal.close();

            const msg = (error && error.message) ? ('Wystąpił błąd: ' + error.message) : 'Wystąpił błąd podczas przeliczania receptur.';
            if (hasSwal) {
                Swal.fire('Błąd', msg, 'error');
            } else {
                alert(msg);
            }

            console.error('flatAllRecipes error:', error);
        }
    }

    async function recalcAllRecipes() {
        const hasSwal = (typeof Swal !== 'undefined' && Swal && typeof Swal.fire === 'function');

        if (hasSwal) {
            const result = await Swal.fire({
                title: 'Potwierdzenie',
                text: 'Czy na pewno chcesz przeliczyć wszystkie receptury? To może potrwać kilka minut.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Tak, przelicz',
                cancelButtonText: 'Anuluj'
            });

            if (!result.isConfirmed) return;

            Swal.fire({
                title: 'Proszę czekać',
                text: 'Trwa przeliczanie kosztów receptur... To może potrwać kilka minut.',
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });
        } else {
            if (!confirm('Czy na pewno chcesz przeliczyć wszystkie receptury? To może potrwać kilka minut.')) {
                return;
            }
        }

        try {
            const data = await api('/ajax/settings/recalc-all-recipes', {
                method: 'POST'
            });

            if (hasSwal) Swal.close();

            if (data?.ok) {
                if (hasSwal) {
                    await Swal.fire('Sukces', data.message || 'Receptury zostały przeliczone.', 'success');
                } else {
                    alert(data.message || 'Receptury zostały przeliczone.');
                }
            } else {
                const msg = data?.message || 'Nie udało się przeliczyć receptur.';
                if (hasSwal) {
                    Swal.fire('Błąd', msg, 'error');
                } else {
                    alert(msg);
                }
            }
        } catch (error) {
            if (hasSwal) Swal.close();

            const msg = (error && error.message) ? ('Wystąpił błąd: ' + error.message) : 'Wystąpił błąd podczas przeliczania receptur.';
            if (hasSwal) {
                Swal.fire('Błąd', msg, 'error');
            } else {
                alert(msg);
            }

            console.error('recalcAllRecipes error:', error);
        }
    }

    async function rewriteAllLabels() {
        const hasSwal = (typeof Swal !== 'undefined' && Swal && typeof Swal.fire === 'function');

        if (hasSwal) {
            const result = await Swal.fire({
                title: 'Potwierdzenie',
                text: 'Czy na pewno chcesz przeładować treść etykiet dla wszystkich receptur? To może potrwać kilka minut.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Tak, przeładuj',
                cancelButtonText: 'Anuluj'
            });

            if (!result.isConfirmed) return;

            Swal.fire({
                title: 'Proszę czekać',
                text: 'Trwa przeładowywanie treści etykiet... To może potrwać kilka minut.',
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });
        } else {
            if (!confirm('Czy na pewno chcesz przeładować treść etykiet dla wszystkich receptur? To może potrwać kilka minut.')) {
                return;
            }
        }

        try {
            const data = await api('/ajax/settings/rewrite-all-labels', {
                method: 'POST'
            });

            if (hasSwal) Swal.close();

            if (data?.ok) {
                if (hasSwal) {
                    await Swal.fire('Etykiety przeładowane', data.message || 'Etykiety zostały przeładowane.', data.warning ? 'warning' : 'success');
                } else {
                    alert(data.message || 'Etykiety zostały przeładowane.');
                }
            } else {
                const msg = data?.message || 'Nie udało się przeładować etykiet.';
                if (hasSwal) {
                    Swal.fire('Błąd', msg, 'error');
                } else {
                    alert(msg);
                }
            }
        } catch (error) {
            if (hasSwal) Swal.close();

            const msg = (error && error.message) ? ('Wystąpił błąd: ' + error.message) : 'Wystąpił błąd podczas przeładowywania etykiet.';
            if (hasSwal) {
                Swal.fire('Błąd', msg, 'error');
            } else {
                alert(msg);
            }

            console.error('rewriteAllLabels error:', error);
        }
    }
</script>

<?php // [457] Audit UX (D-34) : narzędzia administratora — każde z opisem skutku, czasem trwania i potwierdzeniem (okno ERP), przyciski zwykłe. ?>
<div class="card mt-4" id="admin-tools"><div class="card-body">
    <h2 class="card-title h4 mb-1">Narzędzia administratora</h2>
    <p class="text-muted small">Przeliczenia dla wszystkich receptur naraz. Każde trwa kilka minut i pyta o potwierdzenie ; strona musi zostać otwarta do końca.</p>
    <div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Narzędzie</th><th>Skutek</th><th class="text-end">Uruchom</th></tr></thead>
        <tbody>
            <tr><td>Odśwież składniki receptur</td><td class="small text-muted">Na nowo rozpisuje każdą recepturę na surowce (wypłaszczenie półproduktów i kompozycji) — po zmianach w półproduktach. Kilka minut.</td>
                <td class="text-end"><button type="button" class="btn btn-outline-primary" onclick="flatAllRecipes()">Odśwież składniki</button></td></tr>
            <tr><td>Przelicz koszty receptur</td><td class="small text-muted">Przelicza koszt surowców wszystkich receptur według aktualnych cen bazowych. Kilka minut.</td>
                <td class="text-end"><button type="button" class="btn btn-outline-primary" onclick="recalcAllRecipes()">Przelicz koszty</button></td></tr>
            <tr><td>Przeładuj treść etykiet</td><td class="small text-muted">Na nowo składa skład i alergeny na etykietach wszystkich produktów, we wszystkich językach. Wartości odżywcze zostają puste (ERP nie ma wartości gotowych wyrobów). Kilka minut.</td>
                <td class="text-end"><button type="button" class="btn btn-outline-primary" onclick="rewriteAllLabels()">Przeładuj etykiety</button></td></tr>
        </tbody>
    </table></div>
</div></div>

<?php // Wszystkie parametry (audyt 2, N6) : ekran dla parametrów bez własnej strony — API modułu (te same reguły co import Excel). ?>
<div class="card mt-4" id="params"><div class="card-body">
    <h2 class="card-title h4 mb-1">Wszystkie parametry</h2>
    <p class="text-muted small">Każdy parametr modułu produkcji : wartość, jednostka, opis, wartość domyślna. Zmiana zapisuje się od razu (te same zakresy co API i import tabeli Excel) ; parametry JSON tylko do odczytu.
        Parametry z formularzy powyżej (zapasy, alerty, ceny nowych produktów) zmienia się tylko tam.</p>
    <input type="search" class="form-control form-control-sm mb-2" id="paramFilter" placeholder="Szukaj parametru (kod lub opis)" aria-label="Szukaj parametru" style="max-width:360px">
    <div id="allParams" data-root="<?= ROOT ?>" data-api-base="<?= htmlspecialchars((string) ($api_base ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-user="<?= (int) user('id') ?>" data-labels="workshop"><p class="text-muted mb-0">Wczytywanie…</p></div>
</div></div>
<script src="<?= ROOT ?>/assets/js/workshop/api.js?v=<?= \App\Core\Twig\AppExtension::assetVersion() ?>"></script>
<script src="<?= ROOT ?>/assets/js/pages/all-params.js?v=<?= \App\Core\Twig\AppExtension::assetVersion() ?>"></script>

<?php $this->view("page_components/footer"); ?>