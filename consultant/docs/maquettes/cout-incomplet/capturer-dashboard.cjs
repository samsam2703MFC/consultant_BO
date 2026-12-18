/* Capture « avant » (18/12/2026) : la carte « Le résumé du jour (TF Buddy) » de l'Opérationnel du dashboard franchisé, au
 * banc (TF Buddy simulé, données FICTIVES) ; la réponse de /dashboard/caisse/resume-jour porte un coût incomplet
 * (les raisons et les champs de daily-summary › cost_details, lus par caiCoutDe).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel php -S 127.0.0.1:8097 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node consultant/docs/maquettes/cout-incomplet/capturer-dashboard.cjs [apres]
 * « apres » : la variante A, sans la partie coût (le coût incomplet passe au cockpit).
 * « code » (18/12/2026) : le dashboard codé, sur la réponse d'avant (avec `cout`, comme un serveur pas encore livré) :
 * la carte ne la montre plus ; capture code-3-dashboard.png. */
const MODE = process.argv[2] || '', APRES = MODE === 'apres', CODE = MODE === 'code';
const pw = require('playwright'), path = require('path');
const BANC = 'http://127.0.0.1:8097/api/cockpit';
const RSJ = { ok: true, date: '2026-12-17', service: { surPlace: 46, emporter: 163, livraison: 16 },
  vendeurs: [{ nom: 'Julie', de: '07:02', a: '11:48' }, { nom: 'Nadia', de: '10:55', a: '15:21' }, { nom: 'Sarah', de: '14:40', a: '18:56' }],
  cout: { complet: false, lignes: 412, connues: 371, manquantes: 41, plus: 3, produits: [
    { produit: 'Cougnou - Sucre', portion: null, lignes: 12, raisons: ['un emballage est invalide'] },
    { produit: 'Spéculoos Saint-Nicolas - 100g.', portion: null, lignes: 9, raisons: ['la recette n’est pas configurée'] },
    { produit: 'Plateau Raclette - Classique', portion: null, lignes: 2, raisons: ['la recette n’est pas configurée'] },
    { produit: 'Quiches', portion: '1/4', lignes: 7, raisons: ['la portion n’est pas bien configurée'] },
    { produit: 'Poulet Curry Jaune & Riz', portion: null, lignes: 3, raisons: ['la valeur de « Curry jaune (pâte) » manque'] },
    { produit: 'Fromage à la pièce / à la coupe', portion: 'au poids', lignes: 4, raisons: ['le coût du produit pesé manque'] },
    { produit: 'Couque au Beurre', portion: null, lignes: 4, raisons: ['le coût enregistré à la vente est incomplet'] }] } };
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.route('**/*', r => /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(r.request().url()) || /^(data|blob):/.test(r.request().url()) ? r.continue() : r.abort());
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search;
    if (pa.startsWith('/acces/moi')) { return r.fulfill({ json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (pa.startsWith('/dashboard/caisse/resume-jour')) { return r.fulfill({ json: APRES ? Object.assign({}, RSJ, { cout: { complet: true } }) : RSJ }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    try { const res = await fetch(BANC + pa, { signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: e.message } }); }
  });
  const p = await ctx.newPage(); p.on('pageerror', e => console.log('erreur :', e.message));
  await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=ops&date=2026-12-17', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 30000 });
  const carte = p.locator('.db-card', { hasText: 'Le résumé du jour (TF Buddy)' });
  await carte.waitFor({ timeout: 40000 });
  await p.addStyleTag({ content: '.tu-annonce{display:none!important}' });
  if (!APRES && !CODE) { await carte.locator('details').evaluate(e => { e.open = true; }); }
  await carte.scrollIntoViewIfNeeded(); await p.waitForTimeout(800);
  const bb = await carte.boundingBox();
  await p.screenshot({ path: path.join(__dirname, CODE ? 'code-3-dashboard.png' : (APRES ? 'apres-3-dashboard-A.png' : 'avant-dashboard-resume-jour.png')), clip: { x: bb.x - 16, y: bb.y - 16, width: bb.width + 32, height: bb.height + 32 } });
  await b.close();
})();
