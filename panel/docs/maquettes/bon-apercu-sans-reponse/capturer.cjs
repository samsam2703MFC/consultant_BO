/* Maquette « Bon de commande : l'aperçu resté sans réponse » (09/12/2026).
 * La VRAIE page Bon de commande du dashboard (panel/public/dashboard/bon.js), avec des réponses simulées du cockpit :
 *  - avant.png : le fichier d'aujourd'hui, et ce que le relais répond aujourd'hui quand le Marketing met plus de 25 s à
 *    composer l'aperçu (502 ISSUE_INCERTAINE, le message d'une écriture) ;
 *  - apres.png : la même page avec bon-apres.patch (en mémoire), et ce que le relais répondrait (l'aperçu ne s'enregistre
 *    pas : « n'a pas répondu à temps », avec « Réessayer ») ;
 *  - apres-reessaye.png : après le clic sur « Réessayer », l'aperçu arrivé.
 * Les produits : produits.json (noms et prix du webshop de Gosselies lus dans TF Buddy le 09/12/2026). Le cadre de
 * droite est la page d'impression du Marketing, remplacée ici par un cadre blanc (elle n'a rien reçu) ou par une mention.
 * Lancer : node panel/docs/maquettes/bon-apercu-sans-reponse/capturer.cjs        (la maquette, sur le bon.js d'avant)
 *         node panel/docs/maquettes/bon-apercu-sans-reponse/capturer.cjs code   (le code : bon.js tel qu'il est, code-*.png) */
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const ICI = __dirname, RACINE = path.join(ICI, '../../../../'), DASH = path.join(RACINE, 'panel/public/dashboard/');
const O = 'http://dashboard.maquette';
const prod = JSON.parse(fs.readFileSync(path.join(ICI, 'produits.json'), 'utf8'));
const ok = data => ({ contentType: 'application/json', body: JSON.stringify({ success: true, data, meta: {} }) });
const refus = (code, message) => ({ status: 502, contentType: 'application/json', body: JSON.stringify({ success: false, error: { code, message, details: [] }, meta: {} }) });
const AVANT = refus('ISSUE_INCERTAINE', 'Le Marketing n’a pas répondu : l’enregistrement a pu se faire. Relisez la page avant de recommencer.');
const APRES = refus('DEPENDENCY_UNAVAILABLE', 'Le Marketing n’a pas répondu à temps.');

/** bon.js d'avant (le commit d'avant le correctif), ou celui du dépôt ; `code` : celui du dépôt pour avant ET après. */
const CODE = process.argv.includes('code');
function source(apres) {
  let js = fs.readFileSync(DASH + 'bon.js', 'utf8');
  if (CODE) { return js; }
  if (!apres) { return js; }
  const remplacer = (de, par) => { if (!js.includes(de)) { throw new Error('bon.js a changé : ' + de.slice(0, 60)); } js = js.replace(de, par); };
  remplacer("+ esc(S.apErr.message) + '</p>' : '')", "+ esc(S.apErr.message) + ' <button type=\"button\" class=\"linklike\" data-b=\"apRelire\">Réessayer</button></p>' : '')");
  remplacer("+ (S.modifie ? '<p class=\"note\">Aperçu du bon tel", "+ (S.modifie && !S.apErr ? '<p class=\"note\">Aperçu du bon tel");
  remplacer("if (a === 'relireProd') {", "if (a === 'apRelire') { apercu(S); return; }\n    if (a === 'relireProd') {");
  return js;
}

async function page(browser, apres) {
  const p = await browser.newPage({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  let reponse = apres ? APRES : AVANT;
  await p.route(O + '/consultant_bo/assets/**', r => { try { r.fulfill({ body: fs.readFileSync(path.join(RACINE, 'shared/public/assets', decodeURIComponent(new URL(r.request().url()).pathname.split('/').slice(3).join('/')))) }); } catch (e) { r.abort(); } });
  await p.route(O + '/consultant_bo/dashboard/*.css', r => r.fulfill({ contentType: 'text/css', body: fs.readFileSync(DASH + r.request().url().split('/').pop()) }));
  // La page d'impression du Marketing : blanche tant qu'elle n'a reçu aucun bon (ce qu'on voit quand l'aperçu échoue).
  await p.route(O + '/marketing/catalogue/**', r => r.fulfill({ contentType: 'text/html', body: '<body style="margin:0;background:#fff"><script>'
    + 'addEventListener("message",e=>{if(e.data&&e.data.type==="bdc-forms"){document.body.innerHTML="<div style=\\"display:grid;place-items:center;height:1160px;font:26px system-ui;color:#9a948c\\">le bon A4 composé (page d’impression du Marketing)</div>";}});'
    + 'parent.postMessage({type:"bdc-pret"},"*");</script></body>' }));
  await p.route('**/api/cockpit/dashboard/catalogues**', r => {
    const chemin = new URL(r.request().url()).pathname.replace(/^.*\/catalogues/, ''), m = r.request().method();
    if (chemin === '/bon' && m === 'GET') return r.fulfill(ok({ shopId: 3, configured: true, title: 'Noël 2026', langs: ['fr'], products: prod.products.slice(0, 5).map(x => x.id), updatedAt: '2026-12-04T15:00:00Z' }));
    if (chemin === '/conditions') return r.fulfill(ok({ shopId: 3, configured: true, minDelay: { value: 48, unit: 'hours' }, depositPct: 30, holidayDeadlines: [], pickup: true, delivery: { enabled: false, radiusKm: null, feeCents: null },
      note: { fr: '', nl: '' }, pickupSlots: [{ date: '2026-12-24', from: '07:00', to: '16:00' }], contact: { phone: '', email: '' }, webshopUrl: 'https://webshop.atelierby.be/?shop=3', updatedAt: '2026-12-04T15:00:00Z' }));
    if (chemin === '/bon/produits') return r.fulfill(ok(prod));
    if (chemin === '/bon/impression') return r.fulfill(ok({ url: O + '/marketing/catalogue/?t=maquette' }));
    if (chemin === '/bon/apercu') return r.fulfill(reponse);
    return r.fulfill({ status: 404, body: '{}' });
  });
  await p.route(O + '/consultant_bo/dashboard/', r => r.fulfill({ contentType: 'text/html', body: '<!doctype html><html lang="fr"><head><meta charset="utf-8">'
    + '<link rel="stylesheet" href="../assets/ds/global.css"><link rel="stylesheet" href="dashboard.css"><link rel="stylesheet" href="catalogue.css"><link rel="stylesheet" href="bon.css">'
    + '<style>body{margin:0}#m{padding:20px 24px;background:var(--color-background-tertiary,#F7F3EE)}</style></head><body><div id="m"></div></body></html>' }));
  await p.goto(O + '/consultant_bo/dashboard/');
  await p.addScriptTag({ content: source(apres) });
  await p.evaluate(() => document.getElementById('m').appendChild(window.DbBon.racine('3', 'Gosselies')));
  await p.waitForSelector('.bdcp-frame iframe');
  // Un geste, comme sur la capture reçue : un produit décoché (« modifications pas encore enregistrées »).
  await p.click('[data-b="prod"]');
  await p.waitForSelector('.bdcp-ap .note.warn');
  await p.waitForTimeout(600);
  return { p, arrive: () => { reponse = ok({ qr: { url: 'https://webshop.atelierby.be/?shop=3', host: 'webshop.atelierby.be' }, warnings: [] }); } };
}
const photo = async (p, nom) => {
  if (CODE) { if (nom === 'avant') { return; } nom = 'code-' + nom; }
  await (await p.$('#m')).screenshot({ path: path.join(ICI, nom + '.png') });
  // Le détail : le pied de l'aperçu, là où le message s'écrit.
  const a = await (await p.$('.bdcp-ap')).boundingBox(), n = await (await p.$('[data-ap="notes"]')).boundingBox();
  await p.screenshot({ path: path.join(ICI, nom + '-detail.png'), clip: { x: a.x - 16, y: n.y - 150, width: a.width + 32, height: n.height + 190 } });
};

(async () => {
  const b = await chromium.launch();
  const av = await page(b, false);
  await photo(av.p, 'avant');
  if (!CODE) console.log('avant  :', (await av.p.$$eval('.bdcp-ap .note', xs => xs.map(x => x.textContent))).join(' | '));
  const ap = await page(b, true);
  await photo(ap.p, 'apres');
  console.log('après  :', (await ap.p.$$eval('.bdcp-ap .note', xs => xs.map(x => x.textContent))).join(' | '));
  ap.arrive();
  await ap.p.click('[data-b="apRelire"]');
  await ap.p.waitForSelector('.bdcp-ap .note.warn', { state: 'detached' });
  await ap.p.waitForTimeout(600);
  await photo(ap.p, 'apres-reessaye');
  console.log('après « Réessayer » :', (await ap.p.$$eval('.bdcp-ap .note', xs => xs.map(x => x.textContent))).join(' | '));
  await b.close();
})();
