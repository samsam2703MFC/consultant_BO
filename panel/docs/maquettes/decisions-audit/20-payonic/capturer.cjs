/* Décision 20 de l'audit du 04/12/2026 (part 3, notes) : Payonic, le moyen de paiement n° 7 de TF Buddy, s'affiche
 * « autre (7) » dans Caisse › Tickets (6 tickets les 02 et 04/12 au magasin 3 ; le rapport du jour de TF Buddy, colonne
 * payment_type_name, le nomme « Payonic »). Captures au banc, TF Buddy simulé, données FICTIVES. Le banc n'a pas de
 * ticket Payonic : deux tickets du jour (n° 3 et n° 7, carte) y passent au n° 7 dans la réponse du cockpit, et leur
 * libellé et le résumé du jour sont recalculés par le vrai code du serveur (caiPaiement, caiResume de caisse.php, par
 * `php`) : avant le code, « autre (7) » ; après, celui du dépôt tel qu'il est. Le « après » est l'écran d'avant modifié
 * dans la page (page.evaluate) ; « code » est l'écran réel, une fois le code fait.
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8762 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/decisions-audit/20-payonic/capturer.cjs [avant|code]   (depuis la racine du dépôt)
 * Images : avant.png, apres.png et planche.png (avec « avant », sur le code d'avant), code.png (avec « code »). */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8762', MODE = process.argv[2] || 'avant';
const RACINE = path.resolve(__dirname, '../../../../..');
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const CADRE = { x: 250, y: 110, width: 1190, height: 470 };
const PAYONIC = [3, 7];   // les numéros du jour qui passent au paiement n° 7

/** Le libellé et le résumé, refaits par le code du serveur (caisse.php) sur les tickets donnés. */
function serveur(tickets) {
  const php = 'require $argv[1]; $T = json_decode(stream_get_contents(STDIN), true);'
    + ' foreach ($T as &$t) { $t["paiement"] = caiPaiement($t["idPaiement"], $t["differe"]); } unset($t);'
    + ' echo json_encode(["tickets" => $T, "resume" => caiResume($T)], JSON_UNESCAPED_UNICODE);';
  return JSON.parse(execFileSync('php', ['-r', php, path.join(RACINE, 'panel/src/caisse.php')], { input: JSON.stringify(tickets) }).toString());
}

async function page(b) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 1, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob|file):/.test(u) ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', async r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'maquette : rien ne s’écrit' } }); }
    if (pa === '/dashboard/caisse/tickets') {
      const d = await (await r.fetch()).json();
      d.tickets.forEach(t => { if (PAYONIC.includes(t.n)) { t.idPaiement = 7; } });
      const s = serveur(d.tickets); d.tickets = s.tickets; d.resume = s.resume;
      return r.fulfill({ status: 200, json: d });
    }
    return r.continue();
  });
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=caisse', { waitUntil: 'domcontentloaded' });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForSelector('.cai-module tbody tr', { timeout: 90000 }); await p.waitForTimeout(800);
  return p;
}
const photo = async (p, nom) => { await p.waitForTimeout(300); await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: CADRE }); console.log('✓', nom); };

async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px}
    .r{display:flex;gap:24px;margin-bottom:26px} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px}
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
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
  if (MODE === 'code') {
    await photo(p, 'code');
  } else {
    await photo(p, 'avant');
    // Après : le nom de TF Buddy (son rapport du jour : « Payonic »), en minuscules comme les autres ; dans le résumé, sa
    // part à lui, après le webshop, au lieu de « non payé ou autre ».
    await p.evaluate(() => {
      document.querySelectorAll('.cai-module tbody td').forEach(td => { if (td.textContent.trim() === 'autre (7)') { td.textContent = 'payonic'; } });
      const w = document.createTreeWalker(document.querySelector('.cai-module'), NodeFilter.SHOW_TEXT);
      for (let n = w.nextNode(); n; n = w.nextNode()) {
        const m = n.nodeValue.match(/, non payé ou autre ([\d\s\u00a0\u202f,.]+€)/);
        if (m) { n.nodeValue = n.nodeValue.replace(m[0], '').replace(/(, différé )/, ', payonic ' + m[1] + '$1'); }
      }
    });
    await photo(p, 'apres');
  }
  console.log(p.err.length ? 'erreurs de page : ' + p.err.join(' | ') : 'aucune erreur de page');
  await p.context().close();
  if (MODE !== 'code') await planche(b, {
    titre: '20 · Caisse › Tickets : Payonic s’affiche « autre (7) »',
    question: 'TF Buddy nomme Payonic le paiement n° 7 (son rapport du jour) ; le dashboard ne connaît que espèces, carte et webshop. Le panel ne le connaît pas non plus (« Type #7 »).',
    largeur: 1190,
    lignes: [[
      { t: 'Avant · « autre (7) »', s: 'deux tickets fictifs du banc passés au n° 7 ; le résumé les range dans « non payé ou autre »', f: 'avant.png' },
      { t: 'Après · « payonic »', s: 'son nom sur la ligne, sa part au résumé, après le webshop', f: 'apres.png' },
    ]],
  }, 'planche.png');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
