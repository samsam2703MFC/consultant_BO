/* Captures du code (18/12/2026) : le vrai cockpit (site assemblé servi en local), Recettes à corriger › Coût incomplet ·
 * TF Buddy, sur une analyse rendue par consultant/src/cout_incomplet.php (cinAnalyse) — passée en argument, jamais commise
 * (le dépôt est public : pas de ventes par produit ici).
 *   php shared/bin/assembler_public.php <site> ; php -S 127.0.0.1:8099 -t <site> <site>/router.php
 *   node consultant/docs/maquettes/cout-incomplet/capturer-code.cjs <analyse.json> <fixtures de capturer-avant>
 * Le tiroir de l'emballage est FICTIF (contenu de tiroir.html) : /shops/{s}/packages/{id}/cost répond 401 depuis la session
 * de travail ; en ligne, le compte du cockpit le lit. */
const fs = require('fs'), path = require('path');
const pw = require('playwright');
const A = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
const FX = process.argv[3]; const D = __dirname; const BASE = process.env.MQ_BASE || 'http://127.0.0.1:8099/';
const J = n => JSON.parse(fs.readFileSync(path.join(FX, n + '.json'), 'utf8'));
const META = { reseau: { nom: 'L’Atelier by', sousTitre: '' }, utilisateur: { initiales: 'SV', nom: '', role: 'CEO' }, aujourdhui: '2026-12-18', dateLabel: 'vendredi 18 décembre 2026', periodeLabel: 'Décembre 2026',
  exercice: 2026, moisLabels: ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'], seuils: { food: 32, labour: 33, overhead: 13.5, royalties: 3, financieres: 2.2, caEtp: 13000 },
  contribOuverture: 0, notes: {}, familles: [], reportTypes: [] };
const DEPLIER = 'html,body,#app,.shell,.workspace,.workspace__main,.app__body{height:auto!important;max-height:none!important;overflow:visible!important}';
// Le tiroir : FICTIF (voir l'en-tête), les produits et le CA de l'emballage repris de l'analyse.
const tiroir = id => { const e = (A.emballages || []).find(x => x.id === id) || { produits: [] };
  const mags = A.magasins.map(m => m.id), sans = ['3', '4'];
  return { id, nom: 'Emballage n° ' + id, ca: e.ca, produits: e.produits, usages: [],
    materiaux: [{ mid: 9001, nom: 'Sachet kraft (fictif)', q: 1, magasins: Object.fromEntries(mags.map(s => [s, { prix: sans.includes(s) ? null : 0.09, cout: null, source: sans.includes(s) ? 'MISSING' : 'LOCAL' }])) },
      { mid: 9002, nom: 'Étiquette ronde (fictif)', q: 1, magasins: Object.fromEntries(mags.map(s => [s, { prix: 0.02, cout: 0.02, source: 'LOCAL' }])) }],
    magasins: A.magasins.map(m => ({ id: m.id, nom: m.nom, lu: true, complet: !sans.includes(m.id), cout: sans.includes(m.id) ? null : 0.11, erreurs: [], manquantes: sans.includes(m.id) ? ['Sachet kraft (fictif)'] : [] })),
    source: '/shops/{id}/packages/' + id + '/cost · contenu FICTIF pour la capture' }; };
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const p = await b.newPage({ viewport: { width: 1440, height: 950 }, deviceScaleFactor: 2 });
  const err = []; p.on('pageerror', e => err.push(e.message));
  await p.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()); const ch = u.pathname.replace(/^.*\/api\/cockpit/, ''); const m = r.request().method();
    const rep = v => r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(v) });
    if (ch === '/acces/moi') { return rep({ mode: 'console', connecte: true, role: 'siege', nom: 'Sam', shops: null, source: 'console' }); }
    if (ch === '/auth/status') { return rep({ setup: true, authed: true, disabled: true }); }
    if (ch === '/meta') { return rep(META); }
    if (ch === '/verification/recettes') { return rep(J('recettes')); }
    if (ch === '/verification/recettes/registre') { return rep(J('registre')); }
    if (ch === '/verification/cout-incomplet') { return rep(Object.assign({}, A, { cache: { le: '2026-12-18T15:55:00+01:00', age: 60 } })); }
    if (ch === '/verification/cout-incomplet/emballage') { return rep(tiroir(+u.searchParams.get('id'))); }
    if (m === 'GET') { return rep({}); }
    return rep({ ok: true });
  });
  await p.goto(BASE + 'index.html#/verification/recettes', { waitUntil: 'networkidle' });
  await p.waitForSelector('[data-screen="verification-recettes"] .vm-bascule', { timeout: 20000 });
  await p.locator('.vm-bascule button', { hasText: 'Coût incomplet' }).click();
  await p.waitForSelector('.cim-h', { timeout: 20000 });
  await p.evaluate(() => document.fonts.ready);
  await p.addStyleTag({ content: DEPLIER }); await p.waitForTimeout(400);
  const h = await p.evaluate(() => Math.ceil(document.querySelector('[data-screen="verification-recettes"]').getBoundingClientRect().bottom) + 24);
  await p.screenshot({ path: path.join(D, 'code-1-cockpit-cout-incomplet.png'), clip: { x: 0, y: 0, width: 1440, height: Math.min(h, 3200) } });
  // Le tiroir du premier emballage.
  await p.locator('.cim-act', { hasText: 'Ouvrir l’emballage' }).first().click();
  await p.waitForSelector('.cim-tir', { timeout: 10000 });
  await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(D, 'code-2-cockpit-emballage.png'), clip: { x: 0, y: 0, width: 1440, height: 950 } });
  // Les gestes : la pastille Recette filtre ; un magasin choisi recompte.
  await p.locator('.cim-fiche .vr-x').click();
  await p.locator('.vr-chips button', { hasText: 'Recette' }).first().click();
  const sections = await p.locator('.cim-h h3').allTextContents();
  await p.locator('.cim-shops tr.cim-clic', { hasText: 'Halle' }).click();
  const halle = await p.locator('.vr-sel').last().inputValue();
  console.log(JSON.stringify({ sections, halle, erreurs: err }));
  await b.close();
})();
