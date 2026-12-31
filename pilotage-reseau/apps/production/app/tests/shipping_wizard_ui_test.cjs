/*
 * Asystent « Wyślij dzień » w przeglądarce : utrata połączenia, podwójne kliknięcie, ceny do potwierdzenia, zamówienia zaległe,
 * zwrot. Bez bazy i sieci (prawdziwy szablon, odpowiedzi serwera udawane).
 *
 *   NODE_PATH=<node_modules avec playwright> node tests/shipping_wizard_ui_test.cjs [plik.png]
 */
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); } catch (_) { console.log('shipping_wizard_ui_test: SKIPPED (no playwright)'); process.exit(0); }

const root = path.resolve(__dirname, '..');
const body = execFileSync('php', [path.join(__dirname, 'support/shipping_wizard_fixture.php')], { encoding: 'utf8' });
const html = `<!doctype html><html lang="pl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width">
<link rel="stylesheet" href="/assets/css/bootstrap.css"><link rel="stylesheet" href="/assets/css/app.css"><link rel="stylesheet" href="/assets/css/atelier.css"><link rel="stylesheet" href="/assets/css/ds.css">
<script>window.API_BASE_URL='';</script><script type="module">import { api } from '/assets/js/modules/api.js'; window.api = api; window.pdfs = []; window.downloadPDF = async (u) => { window.pdfs.push(u); };</script></head><body><div id="main"><nav class="at-day-steps">0 / 3 klientów</nav>${body}</div></body></html>`;
let failed = 0;
const check = (ok, label, detail) => { if (!ok) failed++; console.log((ok ? 'ok   ' : 'FAIL ') + label + (ok ? '' : ' — ' + JSON.stringify(detail))); };
const json = (route, status, data) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(data) });

(async () => {
    const browser = await chromium.launch();
    const context = await browser.newContext({ viewport: { width: 1280, height: 1000 } });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));
    page.on('dialog', (d) => d.accept());
    const posts = [];
    const asked = [];
    const returns = [];
    let states = {};       // klient → kolejne odpowiedzi request-state
    let answers = {};      // klient → kolejne odpowiedzi POST
    await context.route('**/*', async (route) => {
        const url = new URL(route.request().url());
        const q = url.searchParams;
        if (url.host !== 'erp.test') return route.abort();
        if (url.pathname === '/' && q.get('date')) return route.fulfill({ contentType: 'text/html', body: '<nav class="at-day-steps">1 / 3 klientów</nav>' });
        if (url.pathname === '/') return route.fulfill({ contentType: 'text/html', body: html });
        if (url.pathname === '/ajax/shipments/clients') return json(route, 200, [1, 2, 3].map((id) => ({ id_customer: id, company: 'Klient ' + id })));
        if (url.pathname === '/ajax/shipments/pending-products') return json(route, 200, { products: [{ id_product: 1, product_name: 'Bułka', quantity_ordered: 2, quantity_scanned: 2, quantity_diff: 0 }],
            has_pallets: true, all_complete: true, other_dates: [], open_pallets: q.get('client_id') === '3' ? [44] : [], day_orders: q.get('client_id') === '1' ? [{ id: 70, cartons: 2, reference: '' }] : [], next_orders: q.get('client_id') === '3' ? [{ id: 80, shipping_date: '2026-12-20', cartons: 2, reference: '' }] : [], shipped_today: q.get('client_id') === '2' ? [{ id: 90, wdt: '2026512' }] : [],
            late_orders: q.get('client_id') === '1' ? [{ id: 71, shipping_date: '2026-12-10', cartons: 1, reference: '' }, { id: 72, shipping_date: '2026-12-09', cartons: 2, reference: '' }] : q.get('client_id') === '2' ? [{ id: 73, shipping_date: '2026-12-10', cartons: 1, reference: 'S', shop: true }] : [] });
        if (url.pathname === '/ajax/shipments/planned-vehicles') return json(route, 200, { data: { 1: { id_carrier: 1, id_vehicle: 5 }, 2: { id_carrier: 1, id_vehicle: 5 }, 3: { id_carrier: 1, id_vehicle: 5 } } });
        if (url.pathname === '/ajax/shipments/last-carrier') return json(route, 200, { data: null });
        if (url.pathname.endsWith('/vehicles')) return json(route, 200, [{ id: 5, regis_num: 'TEST 001' }]);
        if (url.pathname === '/ajax/shipments/dispatch-control') return json(route, 200, { data: { 3: { channel: 'none', reason: 'x', blocked: 'Na paletach są wstrzymane partie : Bułka.' } } });
        if (url.pathname === '/ajax/shipments/request-state') {
            asked.push(q.get('kind') + ':' + q.get('client_id') + ':' + q.get('request_key'));
            const a = (states[q.get('kind') === 'return' ? 'r' : q.get('client_id')] || []).shift();
            return a ? json(route, 200, { data: a }) : route.abort();
        }
        if (url.pathname === '/ajax/shipments' || url.pathname === '/ajax/complaints') {
            const p = route.request().postDataJSON();
            const back = url.pathname === '/ajax/complaints';
            (back ? returns : posts).push(p);
            const a = (answers[back ? 'r' : p.id_customer] || []).shift();
            return a ? json(route, a[0], a[1]) : route.abort();
        }
        if (url.pathname === '/ajax/complaints/clients') return json(route, 200, [{ id_customer: 1, company: 'Klient 1' }]);
        const file = path.join(root, 'public', path.normalize(url.pathname));
        if (file.startsWith(path.join(root, 'public')) && fs.existsSync(file) && fs.statSync(file).isFile()) return route.fulfill({ path: file });
        return route.fulfill({ status: 404, body: '' });
    });
    const none = { state: 'none', id: null, others: [] };
    const next = () => page.click('[data-wizard-next]');
    const row = (id) => page.$eval(`[data-run="${id}"]`, (e) => e.innerText.replace(/\s+/g, ' '));
    const done = () => page.waitForSelector('#swRunDone:not([hidden])', { timeout: 60000 });

    await page.goto('https://erp.test/');
    await page.check('input[name="ship_date"]', { force: true });
    await next();
    await page.waitForSelector('[data-late="1:71"]');
    check((await page.innerText('#swClients')).includes('ma już wysyłkę na ten dzień (#90, WDT 2026512)'), 'wcześniejsza wysyłka dnia pokazana');
    check((await page.innerText('#swClients')).includes('Paleta w przygotowaniu (#44)'), 'paleta w przygotowaniu : ostrzeżenie');
    const orphan = (id) => page.$eval(`[data-orphan="${id}"]`, (e) => !e.hidden);
    check(await orphan(3) && !(await orphan(1)) && !(await orphan(2)), 'brak zamówienia na ten dzień : ostrzeżenie, ale nie przy drugim odjeździe');
    await page.check('[data-early="3:80"]');
    check(!(await orphan(3)), 'zamówienie z późniejszą datą dołączone : ostrzeżenie znika');
    await page.uncheck('[data-early="3:80"]');
    // Jedyne zamówienie dnia może zostać tylko wtedy, gdy jedzie inne (zaległe albo późniejsze).
    const dayBox = '[data-day-order="1:70"]';
    await page.click('[data-client="1"] details:has(' + dayBox + ') summary');
    await page.click(dayBox);
    check(await page.isChecked(dayBox), 'jedyne zamówienie dnia : nie można go pominąć bez zastępstwa');
    await page.selectOption('[data-late="1:71"]', 'now');
    await page.click(dayBox);
    check(!(await page.isChecked(dayBox)) && (await page.innerText('[data-client="1"]')).includes('0 z 1 w tej dostawie'), 'zaległe jedzie teraz : zamówienie dnia może zostać');
    await page.selectOption('[data-late="1:71"]', '');
    check(await page.isChecked(dayBox) && (await page.innerText('[data-client="1"]')).includes('1 z 1 w tej dostawie'), 'zaległe odznaczone : zamówienie dnia wraca do dostawy');
    await page.selectOption('[data-late="1:71"]', 'now');
    await page.selectOption('[data-late="1:72"]', 'past');
    check((await page.innerText('[data-client="1"]')).includes('« Już wyjechało »') && !(await page.innerText('[data-client="2"]')).includes('« Już wyjechało »'), 'wyjaśnienie « już wyjechało » tylko tam, gdzie jest ten wybór');
    if (process.argv[2]) await page.screenshot({ path: process.argv[2].replace('.png', '-1.png'), fullPage: true });
    await next();
    await page.waitForSelector('[data-carrier-row="1"]');
    await next();
    await page.waitForSelector('#swSummary table');
    const summary = await page.innerText('#swSummary');
    check(summary.includes('Zaległe jadące teraz : #71') && summary.includes('tylko do zamknięcia : #72'), 'podsumowanie : oba wybory zaległych', summary);
    check(summary.includes('Dokumenty nie powstaną. Na paletach są wstrzymane partie'), 'wstrzymana partia widoczna przed tworzeniem');

    // 1 : połączenie zerwane po zapisie ; 2 : zerwane przed zapisem ; 3 : sklep nie podał cen.
    answers = { 1: [null, [200, { id: 501, shop_notices: [] }]], 2: [null], 3: [[409, { message: 'Nie udało się pobrać cennika sklepu.', code: 'SHOP_PRICES_UNCONFIRMED', reason: 'unreachable', products: [{ id_product: 7, name: 'Tarta', price: 12.5 }] }]] };
    states = { 1: [{ state: 'running', id: null, others: [] }, { state: 'created', id: 501, others: [] }], 2: [none] };
    await page.check('#swConfirm');
    await page.evaluate(() => { const b = document.querySelector('[data-wizard-next]'); b.click(); b.click(); });
    await done();
    check((await row(1)).includes('Dokumenty już istnieją · wysyłka #501'), 'zerwane po zapisie : istniejące dokumenty, nie « błąd »', await row(1));
    check((await row(2)).includes('dokumenty nie powstały') && !(await row(2)).includes('istnieją'), 'zerwane przed zapisem : serwer potwierdza, że nic nie powstało', await row(2));
    check((await row(3)).includes('Ceny do potwierdzenia') && (await row(3)).includes('Tarta') && (await row(3)).includes('12,50'), 'cennik niedostępny : produkty i ceny do potwierdzenia', await row(3));
    await page.waitForFunction(() => document.querySelector('.at-day-steps').textContent === '1 / 3 klientów', null, { timeout: 5000 }).catch(() => {});
    check((await page.innerText('.at-day-steps')) === '1 / 3 klientów', 'pasek etapów dnia odświeżony po utworzeniu dokumentów');
    check(posts.length === 4 && posts[0].request_key === posts[1].request_key && new Set(posts.map((p) => p.request_key)).size === 3, 'jeden klucz na klienta, także przy ponowieniu i podwójnym kliknięciu', posts.map((p) => p.id_customer));
    check(JSON.stringify([posts[0].late_ship_ids, posts[0].late_order_ids]) === '[[71],[72]]', 'zaległe : jadące i zamykane wysłane osobno');
    check(await page.innerText('#swRetry').then((t) => t.includes('(1)')), 'ponowienie obejmuje tylko pewną porażkę');
    if (process.argv[2]) await page.screenshot({ path: process.argv[2], fullPage: true });

    answers = { 3: [[409, { message: 'Klient nie ma otwartego zamówienia na ten dzień.', code: 'NO_ORDER' }]] };
    await page.click('[data-stored="3"]');
    await done();
    check((await row(3)).includes('Brak zamówienia') && posts[4].allow_no_order === false && (await page.innerText('#swRunDone')).includes('Bez zamówienia, czekają na decyzję : Klient 3'), 'bez zamówienia : pytanie przed utworzeniem', await row(3));
    posts.splice(4, 1);
    answers = { 3: [[200, { id: 503, orders: 0, shop_notices: [] }]] };
    await page.click('[data-no-order="3"]');
    await done();
    check(posts[4].allow_no_order === true && (await row(3)).includes('WDT bez zamówienia') && !(await row(3)).includes('W transporcie'), 'po potwierdzeniu : WDT bez zamówienia, nigdy « W transporcie »', await row(3));
    check(JSON.stringify(posts[4].confirm_stored_prices) === '[7]' && posts[4].request_key === posts[3].request_key && (await row(3)).includes('Utworzono · wysyłka #503'), 'ceny z kartoteki dopiero po potwierdzeniu', posts[4]);

    // Serwer nie odpowiada wcale : nie wiadomo, brak ponowienia, przycisk « Sprawdź ».
    answers = { 2: [null] }; states = {};
    await page.click('#swRetry');
    await done();
    check((await row(2)).includes('Nie wiadomo, czy dokumenty powstały') && await page.$('#swRetry') === null, 'brak kontaktu : « sprawdź », bez ponowienia', await row(2));
    states = { 2: [none] };
    await page.click('[data-check="2"]');
    await done();
    check(await page.$('#swRetry') !== null && posts[5].request_key === posts[2].request_key, 'po sprawdzeniu można ponowić, z tym samym kluczem');

    // Zwrot : połączenie zerwane po zapisie.
    await page.selectOption('#rtDate', '2026-12-15');
    await page.waitForSelector('#rtClient:not([disabled])');
    await page.selectOption('#rtClient', '1');
    await page.selectOption('#rtCarrier', '1');
    await page.waitForSelector('#rtVehicle:not([disabled])');
    answers = { r: [null] }; states = { r: [{ state: 'created', id: 77, others: [] }] };
    await page.click('#rtCreate');
    await page.waitForFunction(() => window.pdfs.some((u) => u.includes('/ajax/complaints/77/')), null, { timeout: 15000 });
    check(returns.length === 1 && returns[0].request_key.length >= 16, 'zwrot zapisany mimo zerwania : dokumenty odnalezione, nic drugi raz');
    check(errors.length === 0, 'brak błędów JavaScript', errors);
    await browser.close();
    console.log(failed ? `shipping_wizard_ui_test: ${failed} FAIL` : 'shipping_wizard_ui_test: OK');
    process.exit(failed ? 1 : 0);
})().catch((e) => { console.log('FAIL ' + e.message); process.exit(1); });
