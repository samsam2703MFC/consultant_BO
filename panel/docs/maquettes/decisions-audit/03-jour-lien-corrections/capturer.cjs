/* Décision 03 de l'audit du 04/12/2026 (part 1, point 10) : Rapports › Jour, le lien vers Caisse › Corrections, toujours
 * ou seulement s'il y a des corrections (la règle d'aujourd'hui). Captures au banc, TF Buddy simulé, données FICTIVES ;
 * rien ne s'écrit. Le simulateur met des corrections chaque jour : la réponse du cockpit pour le jour est remise à « aucune
 * correction » dans ce script (route Playwright), pour montrer un jour sans correction. Le « A » est l'écran réel où le
 * lien est ajouté dans la page (page.evaluate), avec l'action réelle (`corr-jour`) : son clic ouvre la vraie Caisse.
 *   TMPDIR=… BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8761 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/decisions-audit/03-jour-lien-corrections/capturer.cjs        (depuis la racine du dépôt)
 * Images : avant.png (= option B, la règle d'aujourd'hui : pas de lien), apres-A.png (le lien toujours), apres-A-ouvre.png
 * (ce que le lien ouvre ce jour-là : Caisse › Corrections, vide), planche.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8761';
const JOUR = process.env.JOUR || '2026-12-01';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const CADRE = { x: 250, y: 0, width: 1190, height: 700 };   // la page sans le rail

/** Un jour sans correction : la forme que rend rptCorrections quand TF Buddy n'en compte aucune (rapports_tfb.php:132-147). */
function sansCorrection(j) {
  const C = j && j.corrections; if (!C) { return j; }
  const zero = { brut: 0, tva: C.tvaDe === 'rapport' ? 0 : null, net: C.tvaDe === 'rapport' ? 0 : null };
  Object.assign(C, { creees: zero, annulees: zero, effet: zero, apres: Object.assign({}, C.avant), nCreees: 0, nAnnulees: 0, modes: [] });
  return j;
}
async function page(b) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 1, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob|file):/.test(u) ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', async r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (pa === '/dashboard/rapports/jour') { const res = await r.fetch(); return r.fulfill({ response: res, json: sansCorrection(await res.json()) }); }
    return r.continue();
  });
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  return p;
}
const lu = async (p, sel) => {
  await p.waitForSelector(sel + ' .cai', { timeout: 90000 });
  await p.waitForFunction(s => !/Lecture |lecture…/.test((document.querySelector(s) || {}).innerText || ''), sel, { timeout: 90000 });
  await p.waitForTimeout(700);
};
const photo = async (p, nom, h) => { await p.waitForTimeout(300); await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: Object.assign({}, CADRE, h ? { height: h } : {}) }); console.log('✓', nom); };

async function planche(b, P, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px}
    .r{display:flex;gap:24px;margin-bottom:26px} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px}
    img{display:block;width:${P.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${P.titre}</h1><p class="q">${P.question}</p>
    ${P.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)), height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const p = await page(b);
  await fetch(BASE + '/banc/caisse-raz').catch(() => null);
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=rapports&rp=jour', { waitUntil: 'domcontentloaded' });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await lu(p, '.rpt-module');
  // Le jour regardé : un jour passé (le champ de date du Jour, comme un clic du magasin).
  await p.$eval('.rpt-module [data-champ="date"]', (e, v) => { e.value = v; e.dispatchEvent(new Event('change', { bubbles: true })); }, JOUR);
  await lu(p, '.rpt-module');
  console.log('jour :', (await p.$eval('.rpt-module .cai-res', e => e.innerText)));
  console.log('lien du jour :', !!(await p.$('.rpt-module [data-act="corr-jour"]')));

  // AVANT = B : la règle d'aujourd'hui, pas de lien sans correction.
  await photo(p, 'avant');

  // A : le lien toujours, à sa place (sous la phrase), même texte et même action que les jours qui ont des corrections.
  await p.evaluate(() => {
    const res = document.querySelector('.rpt-module .cai-res');
    res.insertAdjacentHTML('afterend', '<p class="cai-aide rpt-lien"><button type="button" class="linklike" data-act="corr-jour">Voir les corrections faites ce jour-là</button> dans Caisse › Corrections</p>');
  });
  await photo(p, 'apres-A');

  // Ce que A ouvre ce jour-là : la vraie Caisse › Corrections, filtrée sur le jour (cJour), vide.
  await p.click('.rpt-module [data-act="corr-jour"]');
  await lu(p, '.cai-module');
  console.log('caisse :', (await p.$eval('.cai-module', e => e.innerText)).replace(/\s+/g, ' ').slice(0, 400));
  await photo(p, 'apres-A-ouvre', 350);
  console.log(p.err.length ? 'erreurs de page : ' + p.err.join(' | ') : 'aucune erreur de page');

  await planche(b, {
    titre: '03 · Jour : le lien vers les Corrections, toujours ou seulement s’il y en a',
    question: 'Un jour sans correction (au banc, le résumé du jour est mis à « aucune correction »). Aujourd’hui le lien n’apparaît que s’il y a des corrections ; le panel TF Buddy le montre toujours.',
    largeur: 1190,
    lignes: [
      [{ t: 'Avant = B · seulement s’il y en a (recommandé)', s: '« Aucune correction. » suffit ; le Mois et le point 01 suivent la même règle', f: 'avant.png' },
        { t: 'A · toujours, comme le panel', s: 'le même lien, à la même place', f: 'apres-A.png' }],
      [{ t: 'Ce que A ouvre ce jour-là', s: 'Caisse › Corrections du jour : une liste vide', f: 'apres-A-ouvre.png' }],
    ],
  }, 'planche.png');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
