/* Captures du lot 4 des Factures (le confort, 04/12/2026), au banc seulement (TF Buddy simulé, données fictives).
 *   node capturer-lot4.cjs avant <port> <dossier>   — le code de départ (0195dc5f), le même banc des Factures
 *   node capturer-lot4.cjs apres <port> <dossier>   — ce code
 * Rien n'est lu ni écrit hors du banc local ; le ZIP téléchargé est ouvert pour vérifier qu'il en est un, puis oublié. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const fs = require('fs');
const [, , MODE, PORT, OUT] = process.argv;
const BASE = 'http://127.0.0.1:' + PORT;
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000);
// Le jeton du magasin dans la forme du panel TF Buddy (`sub`, `id_shop`, `panel_session_id`), valeurs fictives.
const JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, panel_session_id: 'banc' }) + '.banc-magasin';
(async () => {
  await fetch(BASE + '/banc/factures-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', acceptDownloads: true });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  // Garde-fou : aucune requête hors du banc local.
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || u.startsWith('data:') || u.startsWith('blob:') ? r.continue() : r.abort(); });
  // La session du cockpit, simulée (un franchisé du magasin 3 fictif) ; les écritures hors des Factures sont refusées.
  await ctx.route('**/api/cockpit/**', r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET' && !/^\/dashboard\/(factures|tfb)/.test(pa)) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    return r.continue();
  });
  const p = await ctx.newPage();
  const err = [];
  p.on('pageerror', e => err.push(e.message));
  p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource|ERR_FAILED/.test(m.text())) { err.push('console : ' + m.text()); } });
  const photo = async nom => { await p.waitForTimeout(400); await p.screenshot({ path: path.join(OUT, 'lot4-' + MODE + '-' + nom + '.png') }); console.log('✓', 'lot4-' + MODE + '-' + nom); };
  const lu = async () => { await p.waitForSelector('.fac-module .cai', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('.fac-module .cai-fil') && !/Lecture /.test((document.querySelector('.fac-module .cai-vide') || {}).innerText || ''), null, { timeout: 60000 }); await p.waitForTimeout(250); };
  const clic = async s => { await p.click('.fac-module ' + s); await lu(); };
  const onglet = o => clic(`[data-act="onglet"][data-v="${o}"]`);

  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=factures', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await lu(); await p.evaluate(() => document.fonts.ready);

  // 1. Émises, l'année : la liste, les langues du PDF.
  await onglet('emises'); await clic('[data-act="ptype"][data-v="annee"]');
  await photo('1-emises');
  if (MODE === 'apres') {
    // 2. Trois factures cochées : « Télécharger les 3 (ZIP) » ; le ZIP de TF Buddy, tel quel.
    for (let i = 0; i < 3; i++) { await p.click(`.fac-module [data-champ="zcoche"] >> nth=${i}`); await p.waitForTimeout(120); }
    await photo('2-zip-coches');
    const [dl] = await Promise.all([p.waitForEvent('download', { timeout: 60000 }), p.click('.fac-module [data-act="zip"]')]);
    const f = path.join(require('os').tmpdir(), 'lot4-factures-' + PORT + '.zip');
    await dl.saveAs(f);
    const tete = fs.readFileSync(f).subarray(0, 4).toString('latin1');
    console.log('ZIP téléchargé :', dl.suggestedFilename(), tete === 'PK\u0003\u0004' ? '(un ZIP)' : '(PAS un ZIP : ' + JSON.stringify(tete) + ')');
    fs.unlinkSync(f);
    await lu(); await photo('3-zip-fait');
    // 4. Le PDF en polonais : l'original de TF Buddy (la recomposition ne parle que FR, NL, EN). Chromium sans écran ne
    // dessine pas un PDF dans l'aperçu : la langue choisie se voit dans la barre, l'en-tête de la réponse est relevé.
    await clic('[data-act="lang"][data-v="pl"]');
    const [rep] = await Promise.all([p.waitForResponse(r => /\/dashboard\/factures\/document\?/.test(r.url()), { timeout: 60000 }), p.click('.fac-module [data-act="fpdf"] >> nth=0')]);
    console.log('PDF en polonais :', new URL(rep.url()).searchParams.get('lang'), rep.headers()['content-type'], rep.headers()['x-document'] ? '(recomposé)' : '(original TF Buddy)');
    await p.waitForTimeout(800);
    await p.click('[data-doc="fermer"]').catch(() => p.keyboard.press('Escape'));
    await p.waitForTimeout(300);
    // 4. Une date dans la recherche : les factures du jour.
    const jour = await p.evaluate(() => { const r = document.querySelector('.fac-module tbody tr td:nth-child(4)'); return r ? r.innerText.trim() : ''; });
    await p.fill('#fac-q', jour); await p.waitForTimeout(300);
    await photo('4-recherche-date');
  }
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'sans erreur JS');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
