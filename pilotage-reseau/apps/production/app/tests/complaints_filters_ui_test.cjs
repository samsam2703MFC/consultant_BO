/*
 * Strona « Reklamacje » w przeglądarce : status, okres, sortowanie, adres do jednej reklamacji i komunikat o błędzie decyzji.
 * Porté de l'ERP d'origine (complaint_overview_ui_test.cjs), adapté à notre page. Sans base ni réseau (page et réponses locales).
 *
 *   NODE_PATH=<node_modules avec playwright> node tests/complaints_filters_ui_test.cjs [plik.png]
 */
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); } catch (_) { console.log('complaints_filters_ui_test: SKIPPED (no playwright)'); process.exit(0); }

const root = path.resolve(__dirname, '..');
const html = (arg) => execFileSync('php', [path.join(__dirname, 'support/complaints_overview_fixture.php'), arg], { encoding: 'utf8' });
const page0 = (body) => `<!doctype html><html lang="pl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width">
<link rel="stylesheet" href="/assets/css/bootstrap.css"><link rel="stylesheet" href="/assets/css/app.css"><link rel="stylesheet" href="/assets/css/atelier.css">
<link rel="stylesheet" href="/assets/css/ds.css"><script type="module">import { api } from '/assets/js/modules/api.js'; window.api = api;</script></head><body><div id="main">${body}</div></body></html>`;
let failed = 0, n = 0;
const check = (ok, label, detail) => { n++; if (!ok) failed++; console.log((ok ? 'ok   ' : 'FAIL ') + label + (ok ? '' : ' — ' + JSON.stringify(detail))); };

(async () => {
    const browser = await chromium.launch();
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    let answer = { status: 200, body: { saved: true, shop: { sent: true } } };
    const pages = { full: page0(html('full')), empty: page0(html('empty')) };
    await context.route('**/*', async route => {
        const url = new URL(route.request().url());
        if (url.host !== 'erp.test') return route.abort();
        if (url.pathname === '/full' || url.pathname === '/empty') return route.fulfill({ contentType: 'text/html', body: pages[url.pathname.slice(1)] });
        if (url.pathname.startsWith('/ajax/')) return answer === null ? route.abort() : route.fulfill({ status: answer.status, contentType: 'application/json', body: JSON.stringify(answer.body) });
        const file = path.join(root, 'public', path.normalize(url.pathname));
        if (file.startsWith(path.join(root, 'public')) && fs.existsSync(file) && fs.statSync(file).isFile()) return route.fulfill({ path: file });
        return route.fulfill({ status: 404, body: '' });
    });
    const shown = () => page.$$eval('.complaint-item', els => els.filter(e => e.offsetParent !== null).map(e => +e.id.slice(10)));
    const is = async (want, label) => { const got = await shown(); check(JSON.stringify(got) === JSON.stringify(want), label, got); };
    const tab = s => page.click(`#status-tabs [data-status="${s}"]`);
    const set = (id, v) => page.$eval('#' + id, (e, v) => { e.value = v; e.dispatchEvent(new Event('change', { bubbles: true })); }, v);

    await page.goto('https://erp.test/full');
    await is([106], 'na wejściu : « Nowe »');
    await tab('ALL');
    await is([106, 105, 104, 103, 102, 101], 'wszystkie, w kolejności ERP');
    check(await page.$eval('#status-tabs [data-status="ALL"]', e => e.getAttribute('aria-selected')) === 'true', 'zakładka zaznaczona także dla czytników');

    await page.selectOption('#complaints-sort', 'decided:asc');
    await is([102, 103, 105, 106, 104, 101], 'data decyzji rosnąco, bez daty na końcu');
    await page.selectOption('#complaints-sort', 'decided:desc');
    await is([105, 103, 102, 106, 104, 101], 'malejąco : bez daty nadal na końcu');
    await page.selectOption('#complaints-sort', 'reported:asc');
    await is([105, 101, 106, 102, 104, 103], 'data zgłoszenia rosnąco');
    await page.selectOption('#complaints-sort', 'default');
    await is([106, 105, 104, 103, 102, 101], 'z powrotem kolejność ERP');

    await page.selectOption('#complaints-date-kind', 'reported');
    await set('complaints-date-from', '2026-11-01'); await set('complaints-date-to', '2026-11-02');
    await is([105, 101], 'okres : oba dni włącznie (23:59:59 też)');
    await tab('ACCEPTED');
    await is([105], 'okres i status razem');
    await page.selectOption('#complaints-date-kind', 'decided');
    await set('complaints-date-from', '2026-11-12'); await set('complaints-date-to', '');
    await is([105, 102], 'okres według daty decyzji');
    check((await page.textContent('#complaints-undated')).includes('1 z decyzją o nieznanej dacie'), 'decyzja bez znanej daty : powiedziana, nie zgubiona');
    await set('complaints-date-to', '2026-11-01');
    check(await page.isVisible('#complaints-date-error') && !(await page.isVisible('#complaints-empty')), 'od > do : błąd, nie « brak reklamacji »');
    await set('complaints-date-to', '2026-11-12'); await tab('NEW');
    check(await page.isVisible('#complaints-empty') && (await page.textContent('#complaints-visible-count')) === '0', 'nic w okresie : powiedziane');
    await page.click('#complaints-reset');
    await is([106, 105, 104, 103, 102, 101], 'wyczyść filtry');

    // Jedna reklamacja z linku : wszystkie widoczne, zapamiętany status bez zmian.
    await tab('REJECTED');
    await page.goto('about:blank'); await page.goto('https://erp.test/full#complaint-104');
    await is([106, 105, 104, 103, 102, 101], 'link do reklamacji : lista bez filtra');
    check(await page.evaluate(() => localStorage.getItem('complaints_status_filter')) === 'REJECTED', 'zapamiętany status bez zmian');
    await page.evaluate(() => document.querySelectorAll('.accordion-collapse').forEach(e => e.classList.add('show')));
    check((await page.textContent('#complaint-104 [data-decided-at]')).startsWith('nieznana') && (await page.textContent('#complaint-105 [data-decided-at]')) === '20.11.2026 16:45', 'data decyzji : prawdziwa albo « nieznana »');
    check(await page.$('#complaint-106 [data-decided-at]') === null, 'nowa : bez daty decyzji');
    if (process.argv[2]) await page.screenshot({ path: process.argv[2] });

    // Błędy decyzji : opis z serwera, a bez odpowiedzi — « nie potwierdzono ».
    await page.evaluate(() => { window.__snack = []; const f = window.showSnack; window.showSnack = (ok, t) => { window.__snack.push([ok, t]); if (f) f(ok, t); }; });
    answer = { status: 409, body: { saved: false, description: 'Opis z serwera' } };
    await page.evaluate(() => patchComplaint(106, { acceptance_status: 'IN_REVIEW' }).catch(e => window.__snack.push([false, e.message])));
    answer = null;
    await page.evaluate(() => patchComplaint(106, { acceptance_status: 'IN_REVIEW' }).catch(e => window.__snack.push([false, e.message])));
    const snack = await page.evaluate(() => window.__snack.map(s => s[1]));
    check(snack[0] === 'Opis z serwera' && (snack[1] || '').startsWith('Nie potwierdzono wyniku'), 'błąd decyzji : powód albo « nie potwierdzono »', snack);

    await page.setViewportSize({ width: 390, height: 800 });
    check(await page.evaluate(() => document.querySelector('#complaints-filters').scrollWidth <= document.documentElement.clientWidth), 'telefon : filtry mieszczą się');
    if (process.argv[2]) await page.screenshot({ path: process.argv[2].replace('.png', '-phone.png') });
    await page.goto('https://erp.test/empty');
    check(await page.$('#complaints-filters') === null, 'bez reklamacji : bez filtrów');
    check(errors.length === 0, 'bez błędów JavaScript', errors);
    await browser.close();
    console.log(failed ? `${failed} FAIL` : `all ok (${n})`);
    process.exit(failed ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
