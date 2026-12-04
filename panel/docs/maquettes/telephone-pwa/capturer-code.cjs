/* Le dashboard au téléphone, variante A CODÉE (04/12/2026) : captures au banc, iPhone 13 (390 × 844), données FICTIVES.
 * Rien ne sort de la machine (toute requête hors de 127.0.0.1 est refusée) et rien ne s'écrit (tout appel au cockpit
 * autre que GET est refusé ici). Plus une capture à l'ordinateur (1440 px) : rien n'y change.
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8611 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/telephone-pwa/capturer-code.cjs  */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, BANC = process.env.BANC || 'http://127.0.0.1:8611';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000);
const JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';

/* [fichier, adresse, légende, geste après chargement] */
const TEL = [
  // Le menu : Commandes lue d'abord (son nombre « à préparer », celui du rail), puis Opérationnel, puis « Plus ».
  ['0-menu', 'vue=commandes', 'le rond « Plus » (☰) de l’en-tête ouvre le feuillet', 'plus'],
  ['1-produits-tarifs', 'vue=produits', 'Produits › Tarifs, en lecture'],
  ['2-produits-en-caisse', 'vue=produits&pr=caisse', 'Produits › En caisse, en lecture'],
  ['3-boutique', 'vue=boutique', 'Boutique en ligne : réglages et paiements, en lecture'],
  ['4-redevances', 'vue=redevances', 'Redevances : lire, PDF, payer par carte'],
  ['4b-redevances-fiche', 'vue=redevances', 'Redevances › une facture : le PDF, « Payer par carte »', 'fiche'],
  ['5-base-connaissance', 'vue=assistance&as=savoir', 'Base de connaissance, ouverte depuis « Plus »'],
  ['6-commandes', 'vue=commandes', 'Commandes : la page tient dans l’écran (517 px avant)'],
  ['7-bureaux', 'vue=bureaux', 'Bureaux : la page tient dans l’écran (672 px avant), le tableau défile dans sa carte'],
];
const ORDI = [['ordinateur-produits', 'vue=produits&pr=tarifs', 'À l’ordinateur, rien ne change : Produits › Tarifs, ses neuf colonnes et le prix à cliquer']];

async function contexte(b, opts) {
  const ctx = await b.newContext(opts);
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || u.startsWith('data:') ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : rien ne s’écrit' } }); }
    return r.continue();
  });
  return ctx;
}
async function legende(p, texte) {
  await p.evaluate(t => {
    const d = document.createElement('div');
    d.style.cssText = 'position:fixed;left:0;right:0;top:0;z-index:999;background:#1c1a17;color:#faf7f2;font:400 11px/1.4 Gotham,system-ui,sans-serif;padding:7px 12px';
    d.textContent = t; document.body.appendChild(d); document.body.style.paddingTop = d.offsetHeight + 'px';
    const hd = document.querySelector('.mb-hd'); if (hd) { hd.style.top = d.offsetHeight + 'px'; }
  }, texte);
}

(async () => {
  for (const r of ['boutique', 'assistance', 'redevances', 'livraison', 'produits', 'hors-zone']) { await fetch(BANC + '/banc/' + r + '-raz').catch(() => null); }
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const err = [];
  const prise = async (p, nom) => { await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(400); await p.screenshot({ path: path.join(OUT, 'code-A-' + nom + '.png') }); console.log('✓', nom); };

  const tel = await contexte(b, { ...pw.devices['iPhone 13'], locale: 'fr-BE' });
  const p = await tel.newPage();
  p.on('pageerror', e => err.push(e.message));
  for (const [nom, q, lib, geste] of TEL) {
    await p.goto(BANC + '/dashboard/index.html?shop=3&' + q, { waitUntil: 'networkidle' });
    await p.waitForTimeout(2500);
    if (geste === 'plus') { await p.click('[data-mo="ops"]'); await p.waitForTimeout(2500); }
    if (geste === 'fiche') { await p.click('.red-mob [data-act="fiche"] >> nth=1'); await p.waitForSelector('.ast-fiche'); await p.waitForTimeout(800); }
    const larg = await p.evaluate(() => document.documentElement.scrollWidth);
    console.log(nom, '·', new URL(p.url()).search, '· largeur de la page', larg, 'px (écran 390)');
    await legende(p, 'CODE A · ' + lib + ' · données fictives (banc)');
    if (geste === 'plus') {
      await p.click('[data-mbplus]'); await p.waitForSelector('.mbp-feuil'); await p.waitForTimeout(1200);
      await prise(p, nom);
      const defile = await p.evaluate(() => { const f = document.querySelector('.mbp-feuil'); const d = f.scrollHeight > f.clientHeight; f.scrollTop = f.scrollHeight; return d; });
      if (defile) { await prise(p, '0b-menu-fin'); }
      continue;
    }
    await prise(p, nom);
  }

  const ordi = await contexte(b, { viewport: { width: 1440, height: 940 }, locale: 'fr-BE' });
  const o = await ordi.newPage();
  o.on('pageerror', e => err.push(e.message));
  for (const [nom, q, lib] of ORDI) {
    await o.goto(BANC + '/dashboard/index.html?shop=3&' + q, { waitUntil: 'networkidle' });
    await o.waitForTimeout(2500);
    await legende(o, 'CODE A · ' + lib + ' · données fictives (banc)');
    await prise(o, nom);
  }
  console.log('erreurs de page', err.length ? err : 'aucune');
  await b.close();
})();
