/* mobile_width_test.php : largeur de chaque page dans un écran de 390 px. Arguments : adresse, session, chemins. Rien ne sort de 127.0.0.1. */
const { chromium } = require('playwright');
if (process.argv[2] === '--check') { console.log(require('fs').existsSync(chromium.executablePath()) ? 'ok' : 'no'); process.exit(0); }
const [, , base, sid, ...paths] = process.argv;
(async () => {
    const browser = await chromium.launch({ args: ['--no-proxy-server'] });
    const context = await browser.newContext({ viewport: { width: 390, height: 844 }, locale: 'pl-PL' });
    await context.addCookies([{ name: 'ERPSESSID', value: sid, url: base }]);
    await context.route((u) => u.hostname !== '127.0.0.1', (r) => r.abort());
    const page = await context.newPage();
    const rows = [];
    for (const path of paths) {
        const answer = await page.goto(base + path, { waitUntil: 'load' });
        await page.waitForLoadState('networkidle', { timeout: 5000 }).catch(() => {});
        rows.push({ path, status: answer.status(), ...await page.evaluate(() => {
            const w = document.documentElement.clientWidth;
            const clipped = (e) => { for (let a = e.parentElement; a && a !== document.body; a = a.parentElement) if (getComputedStyle(a).overflowX !== 'visible') return true; return false; };
            const over = document.documentElement.scrollWidth - w;
            return { over, wide: over > 2 ? [...document.querySelectorAll('body *')].filter((e) => e.getBoundingClientRect().right > w + 2 && !clipped(e)).slice(0, 3).map((e) => e.tagName + '.' + e.className) : [] };
        }) });
    }
    await browser.close();
    console.log(JSON.stringify(rows));
})().catch((e) => { console.error(e.message); process.exit(1); });
