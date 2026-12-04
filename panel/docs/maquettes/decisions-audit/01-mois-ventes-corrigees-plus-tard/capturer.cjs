/* Décision 01 de l'audit du 04/12/2026 (part 1, point 4 bis) : au Mois, un lien « ventes du mois corrigées plus tard »
 * vers Caisse › Corrections, filtrées par date de vente. Captures au banc, TF Buddy simulé, données FICTIVES ; rien ne
 * s'écrit. Le « après » est l'écran réel modifié dans la page (page.evaluate) : le code du dashboard n'est pas touché.
 *   TMPDIR=… BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8761 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/decisions-audit/01-mois-ventes-corrigees-plus-tard/capturer.cjs        (depuis la racine du dépôt)
 * Images : avant.png (le Mois aujourd'hui), apres.png (le Mois avec le lien), apres-caisse-A.png (Caisse › Corrections,
 * selon la date de vente : toutes les corrections des ventes du mois, comme le panel), apres-caisse-B.png (les seules
 * corrections faites plus tard), planche.png.
 *   node …/capturer.cjs code        après le code (option B, 04/12/2026) : code.png (le Mois, le vrai lien) et
 *                                   code-caisse.png (le clic sur ce lien : la vraie Caisse filtrée), même cadrage. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8761';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const CADRE = { x: 250, y: 0, width: 1190, height: 940 };   // la page sans le rail

async function page(b) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 1, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob|file):/.test(u) ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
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
/** Le titre h3 cherché, en haut de l'écran (sous la barre). */
const vers = (p, debut, marge) => p.evaluate(([s, m]) => { const h = [...document.querySelectorAll('h3')].find(x => x.innerText.trim().startsWith(s)); if (h) { h.scrollIntoView({ block: 'start' }); window.scrollBy(0, -m); } return !!h; }, [debut, marge]);

/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, rangees, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px}
    .r{display:flex;gap:24px;margin-bottom:26px} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px}
    img{display:block;width:${rangees.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}
    .reco{color:#2f6b3a} .non{color:#8a1f2b}</style>
    <h1>${rangees.titre}</h1><p class="q">${rangees.question}</p>
    ${rangees.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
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
  if (process.argv[2] === 'code') {
    // LE CODE : le même Mois, le lien est celui de rapports.js (data-act="corr-tard") ; le clic ouvre la Caisse filtrée.
    await p.goto(BASE + '/dashboard/index.html?shop=3&vue=rapports&rp=mois', { waitUntil: 'domcontentloaded' });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await lu(p, '.rpt-module');
    await vers(p, 'Par mode de remboursement', 330);
    await photo(p, 'code');
    await p.click('.rpt-module [data-act="corr-tard"]');
    await lu(p, '.cai-module');
    const L = await p.$$eval('.cai-module tbody tr', T => T.map(t => t.innerText.replace(/\s+/g, ' ').trim()));
    console.log('Caisse :', await p.$eval('.cai-module .cai-res', e => e.innerText), '\n  ' + L.join('\n  '));
    console.log('selon :', await p.$eval('.cai-module [data-champ="cselon"]', e => e.value));
    await p.evaluate(() => window.scrollTo(0, 0));
    await photo(p, 'code-caisse', 510);
    console.log(p.err.length ? 'erreurs de page : ' + p.err.join(' | ') : 'aucune erreur de page');
    await b.close(); return;
  }

  // AVANT : Rapports › Mois (le mois en cours au banc), la fin de la page : « Corrections faites plus tard », sans lien.
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=rapports&rp=mois', { waitUntil: 'domcontentloaded' });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await lu(p, '.rpt-module');
  const mois = await p.$eval('.rpt-module [data-champ="mois"]', e => e.value);
  await vers(p, 'Par mode de remboursement', 330);
  await photo(p, 'avant');

  // APRÈS : le même Mois, le lien sous le titre « Corrections faites plus tard » (le style du lien du haut, .rpt-lien).
  await p.evaluate(() => {
    const h = [...document.querySelectorAll('.rpt-module h3')].find(x => x.innerText.trim().startsWith('Corrections faites plus tard'));
    const t = h.closest('.rpt-t');
    t.insertAdjacentHTML('afterend', '<p class="cai-aide rpt-lien" id="mq-lien"><button type="button" class="linklike">Voir les ventes de ce mois corrigées plus tard</button> dans Caisse › Corrections</p>');
  });
  await vers(p, 'Par mode de remboursement', 330);
  await photo(p, 'apres');

  // Ce que le lien ouvrirait : Caisse › Corrections du mois, « Selon la date : ventes de la période » (le filtre existe
  // déjà dans Caisse, il manque seulement à l'intention). Le chemin réel : le lien du haut (corrections du mois), puis le menu.
  await p.click('.rpt-module [data-act="corr-mois"]');
  await lu(p, '.cai-module');
  await p.selectOption('.cai-module [data-champ="cselon"]', 'vente');
  await p.waitForTimeout(600); await lu(p, '.cai-module');
  const lignes = await p.$$eval('.cai-module tbody tr', T => T.map(t => t.innerText.replace(/\s+/g, ' ').trim()));
  console.log('Caisse, ventes de', mois, ':', lignes.length, 'lignes\n  ' + lignes.join('\n  '));
  await p.evaluate(() => window.scrollTo(0, 0));
  await photo(p, 'apres-caisse-A', 510);

  // B : seulement les corrections faites plus tard (un autre jour que la vente), comme le bloc du Mois ; la ligne de
  // résumé à la manière de « Les corrections faites le … » (cJour), avec le retour à toutes.
  const nb = await p.evaluate(nomMois => {
    let n = 0;
    for (const tr of document.querySelectorAll('.cai-module tbody tr')) {
      const td = tr.querySelectorAll('td'); if (td.length < 3) { continue; }
      const faite = td[1].innerText.trim().slice(0, 5), vendu = (td[2].querySelector('.sub') || {}).innerText || '';
      const m = vendu.match(/vendu le (\d\d\/\d\d)/);
      if (m && m[1] === faite) { tr.remove(); } else { n++; }
    }
    const res = document.querySelector('.cai-module .cai-res');
    res.innerHTML = `Les ventes de ${nomMois} corrigées plus tard : <b>${n}</b>. <button type="button" class="linklike">‹ toutes les corrections des ventes de ${nomMois}</button>`;
    return n;
  }, (() => { const M = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']; return M[+mois.slice(5, 7) - 1] + ' ' + mois.slice(0, 4); })());
  console.log('B :', nb, 'corrections faites plus tard');
  await photo(p, 'apres-caisse-B', 510);
  console.log(p.err.length ? 'erreurs de page : ' + p.err.join(' | ') : 'aucune erreur de page');

  await planche(b, {
    titre: '01 · Mois : un lien « ventes du mois corrigées plus tard »',
    question: 'Rapports › Mois mène déjà aux corrections faites ce mois-là. Faut-il aussi mener aux ventes de ce mois corrigées plus tard, dans Caisse › Corrections ?',
    largeur: 1190,
    lignes: [
      [{ t: 'Avant · Rapports › Mois', s: 'chaque correction faite plus tard s’ouvre d’un clic, pas de lien vers la liste', f: 'avant.png' },
        { t: 'Après · le lien sous « Corrections faites plus tard »', s: 'seulement s’il y en a, comme les autres liens vers les Corrections', f: 'apres.png' }],
      [{ t: 'Ce qu’il ouvre · A : toutes les corrections des ventes du mois', s: 'comme le panel (sale_from, sale_to) : les corrections du jour même aussi', f: 'apres-caisse-A.png' },
        { t: 'Ce qu’il ouvre · B : seulement celles faites plus tard (recommandé)', s: 'le même nombre que le bloc du Mois ; « ‹ toutes » revient à A', f: 'apres-caisse-B.png' }],
    ],
  }, 'planche.png');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
