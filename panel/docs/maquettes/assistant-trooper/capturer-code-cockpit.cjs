/* « Trooper dans l'assistant IA » — le CODE du cockpit (09/12/2026), au banc : le vrai cockpit (le site assemblé, un siège
 * simulé sans données, comme capturer.cjs) et le vrai Troop (sa page et son back office, base SQLite du banc). Rien en ligne.
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> <site>/router.php &
 *   TROOPER_CONFIG=<banc>/config.php php -S 127.0.0.1:8098 -t trooper/public &
 *   node panel/docs/maquettes/assistant-trooper/capturer-code-cockpit.cjs <troop_s=…>
 *
 * En ligne, Troop est servi par le même serveur que le cockpit (/trooper/). Au banc il tourne à côté (8098) : le navigateur
 * le reçoit sous l'adresse du cockpit (8099/trooper/…), pour que les messages entre les cadres passent comme en ligne.
 *
 * code-4-cockpit-marque.png : Assistant IA › Assistant de la marque, un poste choisi dans la frise ;
 * code-5-cockpit-parametres.png : Assistant IA › Paramètres, l'onglet Budget (choisi au cockpit, ouvert dans le cadre). */
const { chromium } = require('playwright');
const path = require('path');
const OUT = __dirname, COOKIE = process.argv[2] || '';
if (!COOKIE.includes('=')) { console.error('usage : node capturer-code-cockpit.cjs <troop_s=…>'); process.exit(2); }

async function cockpit(b, adresse) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  const [n, v] = COOKIE.split('='); await ctx.addCookies([{ name: n, value: v, domain: '127.0.0.1', path: '/' }]);
  await ctx.route('**/api/cockpit/**', r => { const pa = new URL(r.request().url()).pathname.replace(/.*\/api\/cockpit/, '');
    return r.fulfill({ json: pa === '/acces/moi' ? { connecte: true, role: 'siege', nom: 'Siège', shops: [] } : pa === '/auth/status' ? { authed: true, configured: true } : {} }); });
  await ctx.route('http://127.0.0.1:8099/trooper/**', async r => {
    const u = r.request().url().replace('127.0.0.1:8099', '127.0.0.1:8098');
    const rep = await r.fetch({ url: u }); return r.fulfill({ response: rep });
  });
  const p = await ctx.newPage(); p.err = [];
  p.on('pageerror', e => p.err.push(e.message));
  p.on('console', m => { if (m.type() === 'error') p.err.push(m.text()); });
  await p.goto('http://127.0.0.1:8099/' + adresse, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.sidebar__item.is-active', { timeout: 30000 });
  await p.waitForTimeout(1500);
  await p.evaluate(() => { const x = document.getElementById('panne-rendu'); if (x) { x.remove(); } });
  return p;
}

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });

  let p = await cockpit(b, '#/assistant-marque');
  const f = p.frameLocator('iframe[data-asm]');
  await f.locator('#frise button').nth(8).click();
  await p.waitForTimeout(1500);
  await p.screenshot({ path: path.join(OUT, 'code-4-cockpit-marque.png') });
  console.log('✓ code-4-cockpit-marque', p.err.length ? p.err : '');
  await p.context().close();

  p = await cockpit(b, '#/assistant-parametres');
  const src = await p.locator('iframe[data-asp-admin]').getAttribute('src');
  await p.locator('.fi-segc button', { hasText: 'Budget' }).click();
  await p.waitForTimeout(2000);
  const etat = await p.evaluate(() => ({ adresse: location.hash, cadre: document.querySelector('iframe[data-asp-admin]').contentWindow.location.hash,
    haut: document.querySelector('iframe[data-asp-admin]').style.height, on: (document.querySelector('.fi-segc button.on') || {}).textContent }));
  // la section ouverte DANS le cadre revient au cockpit : un poste choisi dans la bande allume l'onglet Postes
  await p.frameLocator('iframe[data-asp-admin]').locator('#bande-postes .bp').nth(1).click();
  await p.waitForTimeout(1200);
  const retour = await p.evaluate(() => ({ adresse: location.hash, on: (document.querySelector('.fi-segc button.on') || {}).textContent,
    memeSrc: document.querySelector('iframe[data-asp-admin]').getAttribute('src') }));
  await p.locator('.fi-segc button', { hasText: 'Budget' }).click();
  await p.waitForTimeout(1500);
  console.log(JSON.stringify({ src, etat, retour: Object.assign(retour, { memeSrc: retour.memeSrc === src }) }));
  await p.evaluate(() => window.scrollTo(0, 0));
  await p.screenshot({ path: path.join(OUT, 'code-5-cockpit-parametres.png') });
  console.log('✓ code-5-cockpit-parametres', p.err.length ? p.err : '');
  await b.close();
})();
