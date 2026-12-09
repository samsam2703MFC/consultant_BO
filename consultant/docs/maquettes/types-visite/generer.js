/* Captures « après réel » de Types de visite : l'onglet « Types de visite » de #/franchises (reel-types.png) et l'étape 2
 * de « Créer une visite » (reel-etape2-visio.png). Photographiées sur l'application en ligne, en lecture seule : toute
 * requête autre que GET reçoit {"ok":true} sans partir ; nos suivi-vals.js, suivi-tpl.js (et app.css) sont servis à la
 * place des fichiers en ligne ; la réponse de /visites/cadre et du tableau reçoit `mode` et `rapportAuto` là où le
 * serveur en ligne ne les rend pas encore (un type « au choix », un type « visio »).
 * LECTURE SEULE, vérifiée le 09/12/2026 : seuls ces GET de l'API partent en ligne (liste blanche ci-dessous) ; leurs
 * gestionnaires (ep_visites_cadre, ep_suivi_tableau) n'écrivent que dans la base du cockpit (migration de schéma idempotente,
 * cache `rcServi`), rien en aval. Tout autre GET de l'API reçoit {} en local. Jamais GET /recipes/flatten.
 * Session : la garde du cockpit exige une connexion (https) : COCKPIT_COOKIE="nom=valeur; …" la donne.
 * Régénérer : COCKPIT_COOKIE='…' node consultant/docs/maquettes/types-visite/generer.js */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const OUT = __dirname + '/', A = path.join(__dirname, '../../../public/assets/');
const BASE = process.env.COCKPIT_URL || 'http://185.180.206.46/consulant_bo/';
const LISTE = [/\/api\/cockpit\/visites\/cadre(\?|$)/, /\/api\/cockpit\/suivi\/tableau(\?|$)/, /\/api\/cockpit\/acces\/moi(\?|$)/];
const complete = (types) => (types || []).map((t, i) => Object.assign({ mode: 'sur_place', rapportAuto: false }, t, i === 1 ? { mode: 'au_choix' } : {}, t.code === 'msp' ? { mode: 'visio', annoncee: true, rapportAuto: true } : {}));
(async () => {
  const b = await chromium.launch();
  const c = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2 });
  if (process.env.COCKPIT_COOKIE) {
    const h = new URL(BASE).hostname;
    await c.addCookies(process.env.COCKPIT_COOKIE.split(';').map(x => x.trim().split('=')).filter(x => x[0]).map(x => ({ name: x[0], value: x.slice(1).join('='), domain: h, path: '/' })));
  }
  await c.route('**/*', async r => {
    const u = r.request().url();
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 200, contentType: 'application/json', body: '{"ok":true}' }); }
    const m = /\/assets\/(js\/suivi-tpl\.js|js\/suivi-vals\.js|css\/app\.css)(\?|$)/.exec(u);
    if (m) { return r.fulfill({ status: 200, contentType: m[1].endsWith('.css') ? 'text/css' : 'application/javascript', body: fs.readFileSync(A + m[1]) }); }
    if (/\/api\//.test(u)) {
      if (!LISTE.some(x => x.test(u))) { return r.fulfill({ status: 200, contentType: 'application/json', body: '{}' }); }
      const rep = await r.fetch(); const d = await rep.json();
      if (d.types) { d.types = complete(d.types); }
      return r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(d) });
    }
    return r.continue();
  });
  const p = await c.newPage();
  p.on('pageerror', e => console.log('pageerror:', e.message));
  await p.goto(BASE + '#/franchises', { waitUntil: 'load' });
  // 1. L'onglet « Types de visite ».
  await p.waitForFunction(() => [...document.querySelectorAll('button,a')].some(e => /^Types de visite$/i.test(e.textContent.trim())), null, { timeout: 120000 });
  await p.evaluate(() => [...document.querySelectorAll('button,a')].find(e => /^Types de visite$/i.test(e.textContent.trim())).click());
  await p.waitForSelector('.sva-ty', { timeout: 30000 }); await p.waitForTimeout(800);
  await p.screenshot({ path: OUT + 'reel-types.png' });
  // 2. Créer une visite, étape 2, une visio.
  await p.evaluate(() => [...document.querySelectorAll('button,a')].find(e => /Cr[ée]er une visite/i.test(e.textContent)).click());
  await p.waitForTimeout(800);
  await p.screenshot({ path: OUT + 'reel-etape2-visio.png' });
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
