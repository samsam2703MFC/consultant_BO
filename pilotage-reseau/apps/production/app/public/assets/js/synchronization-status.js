// Pasek « Pobieranie ze sklepów » (page_components/synchronization_status) : stan ostatniego pobrania, odświeżany co minutę
// i po zdarzeniu « synchronization:refresh ». Wszystko wstawiane jako tekst, nigdy jako HTML.
(() => {
    'use strict';
    const labels = {running: 'w toku', success: 'bez błędów', partial_success: 'częściowo udane', failed: 'nieudane',
        skipped: 'pominięte', interrupted: 'przerwane'};
    const reasons = {NO_CLIENTS: 'brak aktywnych sklepów', ANOTHER_RUN_ACTIVE: 'inne pobieranie jeszcze trwało',
        POLLER_BUSY: 'poprzednie pobieranie jeszcze trwało', PROCESS_INTERRUPTED: 'pobieranie nie zostało dokończone',
        SYNC_EXECUTION_FAILED: 'błąd serwera', SYNC_TRANSACTION_LEFT_OPEN: 'błąd serwera'};
    const phases = {clients: 'lista sklepów', configuration: 'karta klienta', collect: 'pobieranie', pull: 'pobieranie',
        item: 'dane ze sklepu', import: 'zapis w ERP', ack_done: 'potwierdzenie przyjęcia', ack_fail: 'zgłoszenie odrzucenia'};
    const codes = {
        CLIENTS_UNAVAILABLE: 'nie można odczytać listy sklepów', INVALID_CREDENTIALS_JSON: 'brak danych połączenia ze sklepem',
        INVALID_WEBHOOK_URL: 'brak prawidłowego adresu sklepu', INVALID_SECRET: 'brak prawidłowego klucza sklepu',
        MISSING_SHOP_UID: 'brak identyfikatora sklepu', TRANSPORT_ERROR: 'brak połączenia ze sklepem',
        HTTP_ERROR: 'sklep odrzucił żądanie albo zgłosił błąd', INVALID_JSON: 'odpowiedź sklepu jest nieczytelna',
        INVALID_RESPONSE: 'odpowiedź sklepu ma zły format', INVALID_RETRY_RESPONSE: 'nieprawidłowe dane ponowień ze sklepu',
        RETRY_PROTOCOL_MISMATCH: 'sklep nie potwierdził przyjęcia ponowienia', INVALID_ITEM: 'niepełne dane ze sklepu',
        COLLECT_FAILED: 'pobieranie nie zostało dokończone', COLLECT_EXCEPTION: 'pobieranie z tego sklepu zostało przerwane',
        IMPORT_FAILED: 'zapis nieudany', CLIENT_NOT_FOUND: 'nieznany sklep',
        INVALID_ORDER_DATA: 'niepełne dane zamówienia', INVALID_ORDER_DATE: 'zła data', BAD_DATE: 'zła data',
        INVALID_ORDER_PRODUCTS: 'nieprawidłowa lista produktów', INVALID_ORDER_PRODUCT_QUANTITY: 'nieprawidłowa ilość kartonów',
        INVALID_ORDER_PRODUCT_PRICE: 'nieprawidłowa cena', INSERT_ORDER_ERROR: 'zapis zamówienia nieudany',
        INSERT_ORDER_PRODUCT_ERROR: 'zapis pozycji nieudany', INSERT_PROFORMA_ERROR: 'proforma nie została utworzona',
        ORDER_NOT_FOUND: 'zamówienia sklepu nie ma w ERP', ORDER_NOT_LINKED_WITH_WDT: 'zamówienie bez dokumentu WDT',
        WDT_NOT_FOUND: 'brak dokumentu WDT', WDT_PRODUCTS_NOT_FOUND: 'dokument WDT bez produktów',
        PRODUCT_NOT_FOUND_IN_WDT: 'produktu nie ma na WDT', INVALID_COMPLAINT_TYPE: 'nieznany typ reklamacji',
        INVALID_COMPLAINT_ATTACHMENT: 'nieprawidłowy załącznik', COMPLAINT_ATTACHMENT_MISMATCH: 'załącznik należy do innej reklamacji',
        INSERT_COMPLAINT_ATTACHMENT_ERROR: 'zapis załącznika nieudany', INSERT_COMPLAINT_ERROR: 'zapis reklamacji nieudany',
        UPDATE_COMPLAINT_ERROR: 'zapis zmiany reklamacji nieudany',
        COMPLAINT_SCOPE_MISMATCH: 'reklamacja istnieje już dla innego sklepu, dostawy lub palety',
        INVALID_DELIVERY_CLAIM: 'niepełne dane dostawy lub palety', DELIVERY_SHIPMENT_UNKNOWN: 'dostawy nie ma w ERP',
        DELIVERY_SHOP_MISMATCH: 'dostawa należy do innego sklepu', DELIVERY_DOCUMENT_MISMATCH: 'numer dokumentu nie pasuje do dostawy',
        DELIVERY_PALLET_UNKNOWN: 'tej palety nie ma w dostawie', DELIVERY_ORDER_MISMATCH: 'zamówienie nie należy do tej dostawy',
        INVALID_PALLET_WITHDRAWAL: 'nieprawidłowe wycofanie zgłoszenia palety',
        PALLET_WITHDRAWAL_REQUIRES_REVIEW: 'sklep odnalazł paletę, ale reklamacja jest już rozpatrzona — sprawdź ręcznie',
        DELIVERY_CLAIM_SCHEMA_NOT_READY: 'brak aktualizacji bazy dla reklamacji dostaw',
    };
    const counters = {received: 'odebrano', imported: 'zapisano w ERP', ack_done: 'potwierdzono', import_failed: 'odrzucono',
        retry_waiting: 'czeka na ponowienie', retry_failed: 'nieudane ponowienia'};
    const when = value => {
        const m = /^(\d{4})-(\d\d)-(\d\d) (\d\d:\d\d)/.exec(String(value || ''));
        return m ? `${m[3]}.${m[2]}.${m[1]} ${m[4]}` : String(value || '?');
    };
    const link = (href, text) => Object.assign(document.createElement('a'), {href, textContent: text});

    for (const element of document.querySelectorAll('[data-synchronization-status]')) {
        if (element.dataset.initialized) continue;
        element.dataset.initialized = '1';
        const part = name => element.querySelector(`[data-sync-${name}]`);
        let pending = false;

        const problem = error => {
            const item = document.createElement('li');
            const client = Number.isInteger(error.client_id) && error.client_id > 0;
            item.append(error.client_name || (client ? `Sklep nr ${error.client_id}` : 'Wszystkie sklepy'),
                error.item_key ? `, ${element.dataset.item} ${error.item_key}` : '',
                ` — ${phases[error.phase] || 'pobieranie'} : ${codes[error.code] || 'wymaga sprawdzenia'}`,
                error.http_code ? ` (HTTP ${error.http_code})` : '');
            if (client && error.phase === 'configuration') item.append(' ', link(`${element.dataset.clientsUrl}/${error.client_id}/edit`, 'Otwórz kartę klienta'));
            return item;
        };

        const refresh = async () => {
            if (pending) return;
            pending = true;
            try {
                const response = await fetch(element.dataset.synchronizationStatus, {credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json'}});
                const state = response.ok ? await response.json() : {};
                if (!state.available) throw new Error('unavailable');
                const run = state.latest;
                const c = run?.counters || {};
                part('latest').textContent = !run ? '— jeszcze nie zapisano żadnego pobrania.'
                    : `— ostatnio ${when(run.finished_at || run.started_at)} (${run.source === 'manual' ? 'ręcznie' : 'automatycznie'}) : ${labels[run.status] || 'stan nieznany'}`
                        + (reasons[run.reason] ? `, ${reasons[run.reason]}` : '') + '.';
                part('success').textContent = !run || run.status === 'success' ? ''
                    : (state.last_success ? `Ostatnio bez błędów : ${when(state.last_success.finished_at)}.` : 'Jeszcze ani razu bez błędów.');
                const parts = Object.keys(counters).filter(key => c[key] > 0).map(key => `${counters[key]} : ${c[key]}`);
                if (c.clients_total > 0) parts.unshift(`sklepy bez błędów : ${c.clients_succeeded || 0} z ${c.clients_total}`);
                part('counts').textContent = parts.join(' · ');
                element.classList.toggle('at-note-warn', ['partial_success', 'interrupted'].includes(run?.status));
                element.classList.toggle('at-note-danger', run?.status === 'failed');
                const errors = Array.isArray(run?.diagnostics) ? run.diagnostics : [];
                part('details').hidden = !errors.length && !(c.error_count > 0);
                part('errors').replaceChildren(...errors.map(problem));
                part('error-note').textContent = c.error_count > errors.length ? `Pokazano ${errors.length} z ${c.error_count} problemów.` : '';
            } catch (error) {
                part('latest').textContent = '— nie można teraz odczytać historii.';
                part('success').textContent = part('counts').textContent = '';
                part('details').hidden = true;
                element.classList.remove('at-note-warn', 'at-note-danger');
            } finally { pending = false; }
        };
        refresh();
        setInterval(() => { if (!document.hidden) refresh(); }, 60000);
        document.addEventListener('synchronization:refresh', refresh);
    }
})();
