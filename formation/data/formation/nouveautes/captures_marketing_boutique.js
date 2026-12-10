// Captures lecture seule (modèle : captures_rapports.js), 1600×1200, bloc entouré.
// Thèmes 19 (Boutique en ligne), 20 (Mon marketing, Supports marketing, QR codes) et 21 (Trésorerie › Redevances),
// dashboard de Halle (?shop=4). Seuls les GET passent : rien n'est écrit dans TF Buddy.
// Sans le compte TF Buddy du magasin : la Boutique en ligne, les campagnes locales et les Redevances montrent l'invitation
// à connecter le compte ; Mon marketing (calendrier, saisons), les Supports marketing et les QR codes se lisent.
// Aucun nom de client ni d'employé à l'écran sur ces pages.
// node captures_marketing_boutique.js <sortie> [noms…]
const { chromium } = require('playwright'); const path = require('path');
const OUT = process.argv[2]; const SEULES = process.argv.slice(3);
const W = 1200, H = 900, BASE = 'http://185.180.206.46/consulant_bo/';
const PLANS = [
  { nom: 'art-dash-boutique-connecter', q: 'vue=boutique', attendre: '.btq-module', cibles: ['.sidebar__item[data-vue="boutique"]', '.btq-module'] },
  { nom: 'art-dash-boutique-icones', q: 'vue=boutique', attendre: '.btq-module', survol: '.bar-e[data-k="stripe"]', cibles: ['.bar-ets'] },
  { nom: 'art-dash-marketing-calendrier', q: 'vue=marketing', attendre: '.cal', cibles: ['.sidebar__item[data-vue="marketing"]', '.cal'] },
  { nom: 'art-dash-marketing-saison', q: 'vue=marketing', attendre: '.cal', saison: 'Noël', cibles: ['.cal-drop'] },
  { nom: 'art-dash-marketing-locales', q: 'vue=marketing', attendre: '#mm-locales', defiler: '#mm-locales', cibles: ['#mm-locales'] },
  { nom: 'art-dash-marketing-supports', q: 'vue=catalogue&ct=supports', attendre: '.cpg-module table', cibles: ['.cpg-module'] },
  { nom: 'art-dash-marketing-qr', q: 'vue=qr', attendre: '.qrm', cibles: ['.sidebar__item[data-vue="qr"]', '.qrm'] },
  { nom: 'art-dash-redevances-connecter', q: 'vue=redevances', attendre: '.red-module', cibles: ['.red-module'] },
  { nom: 'art-dash-redevances-icones', q: 'vue=qr', attendre: '.qrm', survol: '.bar-e[data-k="redevances"]', cibles: ['.bar-ets'] },
];
(async () => {
  const b = await chromium.launch({ args: ['--lang=fr-BE'], env: { ...process.env, LANG: 'fr_BE.UTF-8', LANGUAGE: 'fr_BE:fr' } });
  const ctx = await b.newContext({ viewport: { width: W, height: H }, deviceScaleFactor: 4 / 3, locale: 'fr-BE' });
  await ctx.route('**/assets/js/garde.js', async r => { const res = await r.fetch(); let t = await res.text(); t = t.replace("location.protocol === 'http:' && !local", 'false'); await r.fulfill({ response: res, body: t }); });
  await ctx.route('**/api/**', r => r.request().method() === 'GET' ? r.continue() : r.abort());
  for (const pl of PLANS) {
    if (SEULES.length && !SEULES.includes(pl.nom)) { continue; }
    const p = await ctx.newPage();
    await p.goto(BASE + 'dashboard/?shop=4&' + pl.q, { waitUntil: 'networkidle', timeout: 120000 }).catch(() => { });
    await p.locator(pl.attendre).first().waitFor({ state: 'visible', timeout: 60000 }).catch(() => console.log(pl.nom, 'page pas lue'));
    await p.waitForFunction(() => !/Lecture .* dans TF Buddy…/.test(document.body.textContent || ''), null, { timeout: 90000 }).catch(() => console.log(pl.nom, 'lecture longue'));
    await p.waitForTimeout(2500);
    await p.addStyleTag({ content: '.tu-annonce{display:none!important}' });
    if (pl.saison) {
      const bt = p.locator('.cal-lib--s', { hasText: pl.saison }).first();
      await bt.click();
      await p.locator('.cal-drop table').first().waitFor({ state: 'visible', timeout: 30000 }).catch(() => console.log(pl.nom, 'liste absente'));
      await p.waitForFunction(() => !document.querySelector('.cal-drop .cal-sk'), null, { timeout: 90000 }).catch(() => console.log(pl.nom, 'ventes longues'));
      await p.waitForTimeout(1000);
      await p.locator('.cal-drop').first().evaluate(el => el.scrollIntoView({ block: 'start' }));
      await p.evaluate(() => window.scrollBy(0, -20));
    }
    if (pl.defiler) { await p.locator(pl.defiler).first().evaluate(el => el.scrollIntoView({ block: 'center' })); }
    for (const s of pl.cibles) { try { const l = p.locator(s).first(); await l.waitFor({ state: 'visible', timeout: 15000 }); await l.evaluate(el => { el.style.outline = '4px solid #8D1D2C'; el.style.outlineOffset = '5px'; el.style.borderRadius = el.style.borderRadius || '10px'; }); } catch (e) { console.log(pl.nom, 'absent', s); } }
    if (pl.survol) { await p.locator(pl.survol).first().hover(); await p.waitForTimeout(800); }
    await p.screenshot({ path: path.join(OUT, pl.nom + '.jpg'), type: 'jpeg', quality: 82 });
    const cible = pl.cibles[pl.cibles.length - 1];
    console.log('ok', pl.nom, (await p.locator(pl.survol || cible).first().textContent().catch(() => '')).slice(0, 600).replace(/\s+/g, ' '));
    await p.close();
  }
  await b.close();
})();
