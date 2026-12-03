// Captures réelles du viseur (v1) : la vraie vue checklist rendue par l'app Cuisine, caméra simulée par les photos de Gosselies.
// KITCHEN = dépôt TFB-Kitchen ; FIX = pages rendues par `php bin/photo-viseur-test.php` (CHECKLIST_FIXTURE_DIR) ;
// CAM = vidéos de preparer_cameras.py. Les PNG sortent dans CAM, les JPG de ce dossier en sont tirés.
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const dir = process.env.FIX, out = process.env.CAM, root = process.env.KITCHEN;
const angles = (tilt, roll) => { const r = Math.PI / 180, t = tilt * r, o = roll * r; const ux = Math.sin(o) * Math.cos(t), uy = Math.cos(o) * Math.cos(t), uz = Math.sin(t); return { beta: Math.asin(uy) / r, gamma: Math.atan2(-ux, uz) / r }; };
const capteur = (page, b) => page.evaluate(({ beta, gamma }) => { clearInterval(window.__c); window.__c = setInterval(() => window.dispatchEvent(new DeviceOrientationEvent('deviceorientation', { alpha: 0, beta, gamma })), 40); }, b);
async function lancer(cam, initModele, vp = { width: 768, height: 1024 }) {
    const browser = await chromium.launch({ args: ['--no-sandbox', '--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream', '--use-file-for-fake-video-capture=' + path.join(out, cam + '.y4m')] });
    const ctx = await browser.newContext({ viewport: vp, deviceScaleFactor: 2, hasTouch: true, permissions: ['camera'] });
    await ctx.route('**/*', r => {
        const u = new URL(r.request().url()), p = u.pathname;
        if (p.includes('/assets/')) { const f = path.join(root, 'public', p.slice(p.indexOf('/assets/') + 1)); return r.fulfill({ contentType: f.endsWith('.js') ? 'application/javascript' : f.endsWith('.css') ? 'text/css' : f.endsWith('.png') ? 'image/png' : f.endsWith('.svg') ? 'image/svg+xml' : 'application/octet-stream', body: fs.existsSync(f) ? fs.readFileSync(f) : '' }); }
        if (p.endsWith('/photo-guide')) return r.fulfill({ status: 501, json: { success: false, message: 'not_served' } });
        if (p.endsWith('/checklists')) return r.fulfill({ contentType: 'text/html', body: fs.readFileSync(path.join(dir, u.searchParams.get('checklist_id') === '5' ? 'qc-produit.html' : 'qc-comptoir.html')) });
        return r.fulfill({ body: '' });
    });
    if (initModele) await ctx.addInitScript(m => localStorage.setItem('kitchen.photoGuide.2.401', m), initModele);
    const page = await ctx.newPage();
    page.on('pageerror', e => console.log('ERR', e.message));
    return { browser, page };
}
const ouvrir = async (page, id = 4) => {
    await page.goto('https://kitchen.test/kitchen/checklists?checklist_id=' + id + '&wizard=1');
    await page.locator('#modalOpenCameraBtn').click();
    await page.waitForFunction(() => document.querySelector('.pv-video')?.videoWidth > 0);
    await page.waitForTimeout(300);
};
const shot = (page, n) => page.screenshot({ path: path.join(out, n + '.png') });

(async () => {
    // 1. Le modèle : prise, générateur, vue Plan, éditeur.
    let { browser, page } = await lancer('droit');
    await ouvrir(page);
    await page.locator('[data-pv="modele"]').click();
    await capteur(page, angles(14, 0));
    await page.waitForFunction(() => document.querySelector('.pv').dataset.etat === 'ok');
    await page.waitForTimeout(400);
    await shot(page, '3-modele-prise');
    await page.locator('[data-pv="photo"]').click();
    await page.waitForSelector('.pp');
    await page.waitForTimeout(300);
    await shot(page, '4-generateur');
    await page.locator('[data-pp="vue"]').click();
    await page.waitForTimeout(300);
    await shot(page, '5-vue-plan');
    await page.locator('[data-pp="vue"]').click();
    await page.locator('[data-pp="garder"]').click();
    const c = await page.locator('.pp-cadre').boundingBox();
    await page.locator('[data-outil="zone"]').click();
    const tirer = async (x1, y1, x2, y2) => { await page.mouse.move(c.x + c.width * x1, c.y + c.height * y1); await page.mouse.down(); await page.mouse.move(c.x + c.width * x2, c.y + c.height * y2, { steps: 8 }); await page.mouse.up(); };
    await tirer(0.1, 0.3, 0.9, 0.62);
    await page.waitForTimeout(200);
    await shot(page, '6-editeur');
    await page.locator('[data-pp="enregistrer"]').click();
    await page.waitForSelector('.pp', { state: 'detached' });
    const modele = await page.evaluate(() => localStorage.getItem('kitchen.photoGuide.2.401'));
    await page.locator('[data-pv="fermer"]').click();
    // Vert : le modèle est là, la tablette sous son angle, l'anneau se remplit.
    await ouvrir(page);
    await capteur(page, angles(14, 0));
    await page.waitForFunction(() => { const d = parseFloat(getComputedStyle(document.querySelector('.pv-anneau')).strokeDasharray); return d > 45 && d < 85; }, null, { timeout: 8000, polling: 16 });
    await shot(page, '2-vert');
    await browser.close();

    // Rouge : la vue décalée, la tablette trop inclinée et de travers.
    ({ browser, page } = await lancer('decale', modele));
    await ouvrir(page);
    await capteur(page, angles(23, 5));
    await page.waitForFunction(() => /Visez plus haut/.test(document.querySelector('.pv-texte').textContent));
    await page.waitForTimeout(500);
    await shot(page, '1-rouge');
    await browser.close();

    // Produit à plat : la bulle.
    ({ browser, page } = await lancer('tarte'));
    await ouvrir(page, 5);
    await capteur(page, { beta: 7, gamma: -6 });
    await page.waitForFunction(() => /à plat/.test(document.querySelector('.pv-texte').textContent));
    await page.waitForTimeout(500);
    await shot(page, '7-plat');
    await browser.close();

    // Juste après la photo : floue.
    ({ browser, page } = await lancer('floue', modele));
    await ouvrir(page);
    await capteur(page, angles(14, 0));
    await page.waitForTimeout(800);
    await page.locator('[data-pv="photo"]').click();
    const refus = await page.waitForSelector('.pv-apres:not([hidden])', { timeout: 4000 }).then(() => true, () => false);
    console.log('refus floue :', refus);
    if (refus) await shot(page, '8-refus');
    await browser.close();

    // Paysage, pour vérifier la mise en page.
    ({ browser, page } = await lancer('decale', modele, { width: 1024, height: 768 }));
    await ouvrir(page);
    await capteur(page, angles(23, 5));
    await page.waitForTimeout(800);
    await shot(page, '9-paysage');
    await browser.close();
})().catch(e => { console.error(e); process.exit(1); });
