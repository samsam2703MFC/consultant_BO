/*
 * « Reklamacje » : decyzje w kolejce do sklepu (complaints.shop_queue) — oczekiwanie, wstrzymanie, błąd, odświeżanie stanu bez
 * przeładowania strony, komunikat po zapisie. Porté de l'ERP d'origine (complaint_queue_ui_test.cjs), adapté à notre page.
 * Sans base ni réseau (page et réponses locales).
 *
 *   NODE_PATH=<node_modules avec playwright> node tests/complaint_queue_ui_test.cjs [plik.png]
 */
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); } catch (_) { console.log('complaint_queue_ui_test: SKIPPED (no playwright)'); process.exit(0); }

const root = path.resolve(__dirname, '..');
const body = execFileSync('php', [path.join(__dirname, 'support/complaints_overview_fixture.php'), 'queue'], { encoding: 'utf8' });
const html = `<!doctype html><html lang="pl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width">
<link rel="stylesheet" href="/assets/css/bootstrap.css"><link rel="stylesheet" href="/assets/css/app.css"><link rel="stylesheet" href="/assets/css/atelier.css">
<link rel="stylesheet" href="/assets/css/ds.css"><script type="module">import { api } from '/assets/js/modules/api.js'; window.api = api;</script></head><body><div id="main">${body}</div>
<script>window.snacks = []; window.showSnack = (ok, err, done) => snacks.push([ok, ok ? done : err]);</script></body></html>`;
let failed = 0, n = 0;
const check = (ok, label, detail) => { n++; if (!ok) failed++; console.log((ok ? 'ok   ' : 'FAIL ') + label + (ok ? '' : ' — ' + JSON.stringify(detail))); };

(async () => {
    const browser = await chromium.launch();
    const context = await browser.newContext({ viewport: { width: 1280, height: 1100 } });
    const page = await context.newPage();
    await page.clock.install();
    const errors = [], asked = [];
    page.on('pageerror', e => errors.push(e.message));
    let state = 'pending', offline = false;
    await context.route('**/*', async route => {
        const url = new URL(route.request().url());
        if (url.host !== 'erp.test') return route.abort();
        if (url.pathname === '/list') return route.fulfill({ contentType: 'text/html', body: html });
        if (url.pathname === '/ajax/franchise-complaints/delivery') {
            asked.push(url.searchParams.get('ids'));
            return offline ? route.abort() : route.fulfill({ contentType: 'application/json', body: JSON.stringify({ states: { 205: { state, attempts: 1 } } }) });
        }
        if (url.pathname.startsWith('/ajax/')) return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ saved: true, shop: { sent: false, skipped: false, queued: true, message: 'Decyzja czeka na wysłanie do sklepu.' } }) });
        const file = path.join(root, 'public', path.normalize(url.pathname));
        if (file.startsWith(path.join(root, 'public')) && fs.existsSync(file) && fs.statSync(file).isFile()) return route.fulfill({ path: file });
        return route.fulfill({ status: 404, body: '' });
    });
    const head = id => page.$eval(`#heading-${id}`, e => e.textContent.replace(/\s+/g, ' '));
    const quick = id => page.$eval(`#complaint-${id}`, e => [...e.querySelectorAll('[data-quick]')].map(b => b.dataset.quick).join(','));

    await page.goto('https://erp.test/list');
    await page.click('#status-tabs [data-status="ALL"]');
    const txt = Object.fromEntries(await Promise.all([201, 202, 203, 204, 205].map(async id => [id, await head(id)])));
    check(txt[205].includes('czeka na wysłanie do sklepu') && !txt[205].includes('nie przyjął'), 'w kolejce : czeka, nie « sklep nie przyjął »', txt[205]);
    check((await page.$eval('[data-delivery-wait="205"]', e => e.title)).includes('Ostatnia próba (21.11.2026 08:00) : HTTP 503: <b>przerwa</b>'), 'powód ostatniej próby w podpowiedzi, bez HTML');
    check(txt[204].includes('wstrzymana') && await quick(204) === '', 'wstrzymana : powiedziane, bez « Wyślij ponownie »', await quick(204));
    check(txt[203].includes('sklep nie przyjął decyzji') && await quick(203) === 'resend', 'wszystkie próby nieudane : błąd i « Wyślij ponownie »', txt[203]);
    check(!/czeka na wysłanie|nie przyjął|wstrzymana/.test(txt[202]) && (await page.$eval('#collapse-202', e => e.textContent)).includes('Sklep przyjął decyzję'), 'dostarczona : jak dotąd', txt[202]);
    check(txt[201].includes('sklep nie przyjął decyzji') && await quick(201) === 'resend', 'poza kolejką : jak dotąd', txt[201]);
    if (process.argv[2]) await page.screenshot({ path: process.argv[2] });

    check(asked.length === 0, 'stan nie jest czytany od razu');
    await page.clock.runFor(31000); await page.waitForTimeout(150);
    check(asked.join('|') === '205', 'po 30 s : tylko czekające', asked);
    offline = true; await page.clock.runFor(31000); await page.waitForTimeout(150);
    check((await head(205)).includes('czeka na wysłanie'), 'brak odpowiedzi : ostatni znany stan zostaje');
    offline = false; state = 'delivered'; await page.clock.runFor(31000); await page.waitForTimeout(150);
    check((await head(205)).includes('sklep przyjął decyzję') && !(await head(205)).includes('czeka na wysłanie'), 'dostarczona : widać bez przeładowania', await head(205));
    const before = asked.length; await page.clock.runFor(120000); await page.waitForTimeout(150);
    check(asked.length === before, 'nic nie czeka : koniec pytań');

    await page.reload(); state = 'pending'; asked.length = 0;
    for (let i = 0; i < 25; i++) { await page.clock.runFor(31000); await page.waitForTimeout(40); }
    check(asked.length === 20, 'najwyżej 20 odczytów', asked.length);

    await page.click('#complaint-206 [data-quick="review"]'); await page.waitForTimeout(150);
    const snack = await page.evaluate(() => snacks.pop());
    check(snack && snack[0] === true && snack[1] === 'Reklamacja przyjęta do weryfikacji. Decyzja czeka na wysłanie do sklepu.', 'po zapisie : zapisano i czeka, nie « wysłano »', snack);
    check(errors.length === 0, 'bez błędów JavaScript', errors);
    await browser.close();
    console.log(failed ? `${failed} FAIL` : `all ok (${n})`);
    process.exit(failed ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
