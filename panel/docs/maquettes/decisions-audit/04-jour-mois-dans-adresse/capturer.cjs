/* Décision 04 de l'audit du 04/12/2026 (part 1, point 15) : le jour et le mois choisis dans Rapports se perdent au
 * rechargement (seul l'onglet, `rp`, est dans l'adresse). Captures au banc, TF Buddy simulé, données FICTIVES ; rien ne
 * s'écrit. AVANT : l'écran réel, un jour (un mois) choisi puis la page rechargée. APRÈS : l'écran réel du jour (du mois)
 * choisi, l'adresse proposée posée par history.replaceState (le code du dashboard n'est pas touché) : c'est ce qu'un
 * rechargement montrerait. La barre d'adresse est dessinée au-dessus de chaque capture.
 *   TMPDIR=… BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8761 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/decisions-audit/04-jour-mois-dans-adresse/capturer.cjs        (depuis la racine du dépôt)
 * Images : avant.png, apres.png (le Jour), avant-mois.png, apres-mois.png, lien-ancien.png (un lien partagé d'aujourd'hui,
 * ouvert tel quel), planche.png.
 *   node …/capturer.cjs code        après le code (04/12/2026) : le jour (le mois) choisi, l'adresse écrite par le dashboard
 *                                   lui-même, puis la page rechargée : code.png, code-mois.png (même cadrage qu'apres.png). */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), os = require('os');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8761';
const TMP = fs.mkdtempSync(path.join(process.env.TMPDIR || os.tmpdir(), 'dec04-'));
const JOUR = '2026-11-28', MOIS = '2026-10';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const CADRE = { x: 250, y: 0, width: 1190, height: 640 };   // la page sans le rail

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
const lu = async p => {
  await p.waitForSelector('.rpt-module .cai', { timeout: 90000 });
  await p.waitForFunction(() => !/Lecture |lecture…/.test((document.querySelector('.rpt-module') || {}).innerText || ''), null, { timeout: 90000 });
  await p.waitForTimeout(700);
};
const ouvrir = async (p, url) => { await p.goto(url, { waitUntil: 'domcontentloaded' }); await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' }); await lu(p); };
const choisir = async (p, champ, v) => { await p.$eval(`.rpt-module [data-champ="${champ}"]`, (e, x) => { e.value = x; e.dispatchEvent(new Event('change', { bubbles: true })); }, v); await lu(p); };
const brut = async (p, nom, h) => { await p.waitForTimeout(300); const f = path.join(TMP, nom + '.png'); await p.screenshot({ path: f, clip: Object.assign({}, CADRE, h ? { height: h } : {}) }); return f; };
const adresse = u => u.replace(/^https?:\/\//, '');
const resume = p => p.$eval('.rpt-module .cai-res', e => e.innerText.split(':')[0]);

/** Une capture sous sa barre d'adresse ; `neuf` : les paramètres à mettre en vert (ce que la proposition ajoute). */
async function avecBarre(b, f, url, neuf, sortie) {
  let u = adresse(url).replace(/&/g, '&amp;');
  for (const k of neuf || []) { u = u.replace(new RegExp('(' + k + '=[^&]*)'), '<b class="n">$1</b>'); }
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:14px system-ui,sans-serif}
    .bar{display:flex;align-items:center;gap:10px;padding:8px 12px;background:#e9e6e2;border-bottom:1px solid #cfc8c0}
    .rond{width:11px;height:11px;border-radius:50%;background:#cfc8c0} .url{flex:1;background:#fff;border-radius:16px;padding:6px 14px;font:14px ui-monospace,Menlo,Consolas,monospace;color:#444;white-space:nowrap;overflow:hidden}
    .n{color:#2f6b3a} img{display:block}</style>
    <div class="bar"><span class="rond"></span><span class="rond"></span><span class="rond"></span><span class="url">${u}</span></div>
    <img src="data:image/png;base64,${fs.readFileSync(f).toString('base64')}">`;
  const ctx = await b.newContext({ viewport: { width: CADRE.width, height: 200 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage(); await p.setContent(html); await p.waitForTimeout(200);
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie, '·', adresse(url));
  await ctx.close();
}
async function planche(b, P, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px}
    .r{display:flex;gap:24px;margin-bottom:26px} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px}
    .ko{color:#8a1f2b} .ok{color:#2f6b3a}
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
  const ent = BASE + '/dashboard/index.html?shop=3&vue=rapports';
  if (process.argv[2] === 'code') {
    const recharger = async () => { await p.reload({ waitUntil: 'domcontentloaded' }); await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' }); await lu(p); };
    await ouvrir(p, ent + '&rp=jour');
    await choisir(p, 'date', JOUR);
    console.log('choisi :', await resume(p), '·', adresse(p.url()));
    await recharger();
    console.log('rechargé :', await resume(p), '·', adresse(p.url()), '· champ', await p.$eval('.rpt-module [data-champ="date"]', e => e.value));
    await avecBarre(b, await brut(p, 'code-jour'), p.url(), ['rj'], 'code.png');
    await choisir(p, 'date', await p.$eval('.rpt-module [data-champ="date"]', e => e.max));
    console.log('aujourd’hui rechoisi :', adresse(p.url()));
    await p.click('.rpt-module [data-act="onglet"][data-v="mois"]'); await lu(p);
    await choisir(p, 'mois', MOIS);
    console.log('choisi :', await resume(p), '·', adresse(p.url()));
    await recharger();
    console.log('rechargé :', await resume(p), '·', adresse(p.url()));
    await avecBarre(b, await brut(p, 'code-mois'), p.url(), ['rm'], 'code-mois.png');
    await p.click('.rpt-module [data-act="onglet"][data-v="periode"]'); await p.waitForTimeout(500);
    console.log('Période :', adresse(p.url()));
    await ouvrir(p, ent + '&rp=jour&date=2026-12-01');
    console.log('lien ancien :', await resume(p), '·', adresse(p.url()));
    await ouvrir(p, ent + '&rp=jour&rj=2099-01-01');
    console.log('rj à venir :', await resume(p), '·', adresse(p.url()));
    console.log(p.err.length ? 'erreurs de page : ' + p.err.join(' | ') : 'aucune erreur de page');
    fs.rmSync(TMP, { recursive: true, force: true }); await b.close(); return;
  }

  // ── Le Jour ──
  // AVANT : le 28/11 choisi, l'adresse ne change pas ; rechargée, la page revient à aujourd'hui.
  await ouvrir(p, ent + '&rp=jour');
  await choisir(p, 'date', JOUR);
  console.log('choisi :', await resume(p), '·', adresse(p.url()));
  await p.reload({ waitUntil: 'domcontentloaded' }); await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' }); await lu(p);
  console.log('rechargé :', await resume(p), '·', adresse(p.url()));
  await avecBarre(b, await brut(p, 'avant-jour'), p.url(), [], 'avant.png');
  // APRÈS : le 28/11 choisi, l'adresse porte rj ; un rechargement rouvrirait ce jour (l'écran réel du 28/11).
  await choisir(p, 'date', JOUR);
  await p.evaluate(j => { const u = new URL(location.href); u.searchParams.set('rj', j); history.replaceState(null, '', u.toString()); }, JOUR);
  console.log('proposé :', await resume(p), '·', adresse(p.url()));
  await avecBarre(b, await brut(p, 'apres-jour'), p.url(), ['rj'], 'apres.png');

  // ── Le Mois ──
  await ouvrir(p, ent + '&rp=mois');
  await choisir(p, 'mois', MOIS);
  console.log('choisi :', await resume(p), '·', adresse(p.url()));
  await p.reload({ waitUntil: 'domcontentloaded' }); await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' }); await lu(p);
  console.log('rechargé :', await resume(p), '·', adresse(p.url()));
  await avecBarre(b, await brut(p, 'avant-mois'), p.url(), [], 'avant-mois.png');
  await choisir(p, 'mois', MOIS);
  await p.evaluate(m => { const u = new URL(location.href); u.searchParams.set('rm', m); history.replaceState(null, '', u.toString()); }, MOIS);
  console.log('proposé :', await resume(p), '·', adresse(p.url()));
  await avecBarre(b, await brut(p, 'apres-mois'), p.url(), ['rm'], 'apres-mois.png');

  // ── Un lien partagé d'aujourd'hui (sans rj ni rm, avec le `date` que le dashboard écrit toujours) : il s'ouvre sur
  // aujourd'hui, avant comme après (ni rj ni rm : rien ne change ; `date` reste celui du dashboard, pas lu par Rapports).
  await ouvrir(p, ent + '&rp=jour&date=2026-12-01');
  console.log('lien ancien :', await resume(p), '·', adresse(p.url()));
  await avecBarre(b, await brut(p, 'lien-ancien', 370), p.url(), [], 'lien-ancien.png');
  console.log(p.err.length ? 'erreurs de page : ' + p.err.join(' | ') : 'aucune erreur de page');

  await planche(b, {
    titre: '04 · Rapports : le jour et le mois choisis gardés au rechargement',
    question: 'Choisir le 28 novembre (Jour) ou octobre (Mois), puis recharger la page (F5) ou envoyer l’adresse. Aujourd’hui seul l’onglet (rp) est dans l’adresse.',
    largeur: 1190,
    lignes: [
      [{ t: 'Avant · le 28/11 choisi, puis rechargé', s: '<span class="ko">l’adresse ne garde pas le jour : la page revient à aujourd’hui</span>', f: 'avant.png' },
        { t: 'Après · le 28/11 choisi, puis rechargé', s: '<span class="ok">rj=2026-11-28 dans l’adresse : la page rouvre le 28 novembre</span>', f: 'apres.png' }],
      [{ t: 'Avant · octobre choisi, puis rechargé', s: '<span class="ko">la page revient à décembre</span>', f: 'avant-mois.png' },
        { t: 'Après · octobre choisi, puis rechargé', s: '<span class="ok">rm=2026-10 : la page rouvre octobre (Mois, et Objectifs, Réseau sur leur mois)</span>', f: 'apres-mois.png' }],
      [{ t: 'Un lien partagé d’avant le changement', s: 'sans rj ni rm : il s’ouvre sur aujourd’hui, avant comme après (rien ne casse)', f: 'lien-ancien.png' }],
    ],
  }, 'planche.png');
  fs.rmSync(TMP, { recursive: true, force: true });
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
