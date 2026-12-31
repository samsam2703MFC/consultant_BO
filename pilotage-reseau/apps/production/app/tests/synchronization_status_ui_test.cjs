// NODE_PATH=$(npm root -g) node tests/synchronization_status_ui_test.cjs (playwright global, aucun appel réseau)
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');

(async () => {
    const root = path.resolve(__dirname, '..');
    const html = execFileSync(process.env.PHP_BINARY || 'php', [path.join(__dirname, 'support/synchronization_status_view.php')], {encoding: 'utf8'});
    const browser = await chromium.launch({headless: true, args: ['--no-sandbox']});
    try {
        const page = await browser.newPage();
        const failures = [];
        page.on('pageerror', error => failures.push(error.message));
        const success = {id: 1, status: 'success', started_at: '2026-11-05 12:00:00', finished_at: '2026-11-05 12:01:00', source: 'manual', counters: {received: 0, imported: 0, error_count: 0}};
        let orderState = {available: true, latest: success, last_success: success};
        let complaintState = {available: true, latest: {...success, status: 'failed', source: 'cron'}, last_success: null};
        await page.route('http://sync.test/**', route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/') return route.fulfill({contentType: 'text/html', body: html});
            if (url.pathname.endsWith('.js')) return route.fulfill({contentType: 'text/javascript', body: fs.readFileSync(path.join(root, 'public/assets/js', path.basename(url.pathname)), 'utf8')});
            assert.equal(route.request().method(), 'GET');
            if (url.pathname.includes('client-orders')) return route.fulfill({json: orderState});
            if (url.pathname.includes('franchise-complaints')) return route.fulfill({json: complaintState});
            return route.abort();
        });
        await page.goto('http://sync.test/');
        const orders = page.locator('[data-synchronization-status*="client-orders"]');
        const complaints = page.locator('[data-synchronization-status*="franchise-complaints"]');
        await orders.getByText(/ręcznie/).waitFor();
        await complaints.getByText(/nieudane/).waitFor();
        assert.match(await orders.textContent(), /ostatnio 05\.11\.2026 12:01 \(ręcznie\) : bez błędów/);
        assert.doesNotMatch(await orders.textContent(), /Ostatnio bez błędów/);
        assert.match(await complaints.textContent(), /Jeszcze ani razu bez błędów/);
        assert.equal(await complaints.evaluate(element => element.classList.contains('at-note-danger')), true);
        orderState = {available: true, latest: {...success, status: 'partial_success', counters: {clients_total: 5, clients_succeeded: 4, received: 1, imported: 1, ack_done: 1, error_count: 1}, diagnostics: [{client_id: 5, client_name: 'Zamknięty <sklep>', phase: 'configuration', code: 'INVALID_WEBHOOK_URL'}]}, last_success: success};
        await page.evaluate(() => document.dispatchEvent(new Event('synchronization:refresh')));
        await orders.getByText(/częściowo udane/).waitFor();
        assert.match(await orders.textContent(), /zapisano w ERP : 1/);
        assert.match(await orders.textContent(), /potwierdzono : 1/);
        assert.match(await orders.textContent(), /sklepy bez błędów : 4 z 5/);
        assert.equal(await orders.evaluate(element => element.classList.contains('at-note-warn')), true);
        await orders.locator('summary').click();
        await orders.getByText(/Zamknięty <sklep>/).waitFor();
        assert.match(await orders.locator('[data-sync-errors]').textContent(), /karta klienta : brak prawidłowego adresu sklepu/);
        assert.equal(await orders.getByRole('link', {name: 'Otwórz kartę klienta'}).getAttribute('href'), 'http://sync.test/clients/5/edit');
        assert.equal(await orders.locator('sklep').count(), 0);
        assert.match(await complaints.textContent(), /nieudane/);
        complaintState = {available: true, latest: {...success, status: 'partial_success', counters: {error_count: 2}, diagnostics: [
            {client_id: 87, phase: 'import', code: 'IMPORT_FAILED', item_key: 'CMP-1'},
            {client_id: 87, phase: 'import', code: 'PALLET_WITHDRAWAL_REQUIRES_REVIEW', item_key: 'CMP-2'}
        ]}, last_success: null};
        await page.evaluate(() => document.dispatchEvent(new Event('synchronization:refresh')));
        await complaints.getByText(/częściowo udane/).waitFor();
        await complaints.locator('summary').click();
        assert.equal(await complaints.locator('[data-sync-errors] li').count(), 2);
        assert.match(await complaints.locator('[data-sync-errors]').textContent(), /Sklep nr 87, reklamacja CMP-1 — zapis w ERP : zapis nieudany/);
        assert.match(await complaints.locator('[data-sync-errors]').textContent(), /CMP-2 — zapis w ERP : sklep odnalazł paletę, ale reklamacja jest już rozpatrzona/);
        complaintState.latest.diagnostics[0].item_key = '<img src=x onerror="window.itemKeyXss=1">';
        await page.evaluate(() => document.dispatchEvent(new Event('synchronization:refresh')));
        await complaints.locator('li').filter({hasText: '<img'}).waitFor();
        assert.equal(await complaints.locator('img').count(), 0);
        assert.equal(await page.evaluate(() => window.itemKeyXss), undefined);
        complaintState = {available: true, latest: {...success, status: 'failed', source: 'cron'}, last_success: null};
        await page.evaluate(() => document.dispatchEvent(new Event('synchronization:refresh')));
        await complaints.getByText(/nieudane/).waitFor();
        orderState = {available: true, latest: {...success, status: 'skipped', reason: 'NO_CLIENTS'}, last_success: success};
        await page.evaluate(() => document.dispatchEvent(new Event('synchronization:refresh')));
        await orders.getByText(/brak aktywnych sklepów/).waitFor();
        orderState = {available: true, latest: {...success, finished_at: '<img src=x onerror="window.historyXss=1">'}, last_success: success};
        await page.evaluate(() => document.dispatchEvent(new Event('synchronization:refresh')));
        await orders.getByText(/<img/).waitFor();
        assert.equal(await orders.locator('img').count(), 0);
        assert.equal(await page.evaluate(() => window.historyXss), undefined);
        orderState = {available: true, latest: {...success, status: 'partial_success', counters: {error_count: 1}}, last_success: success};
        await page.evaluate(() => document.dispatchEvent(new Event('synchronization:refresh')));
        await orders.getByText(/Pokazano 0 z 1 problemów/).waitFor({state: 'attached'});
        orderState = {available: false};
        await page.evaluate(() => document.dispatchEvent(new Event('synchronization:refresh')));
        await orders.getByText(/nie można teraz odczytać/).waitFor();
        assert.doesNotMatch(await orders.textContent(), /Ostatnio bez błędów/);
        assert.deepEqual(failures, []);
        console.log('PASS: synchronization UI, shop/stage diagnostics, counts, legacy/unavailable and escaping');
    } finally { await browser.close(); }
})().catch(error => {console.error(error); process.exit(1);});
