/* Maquette « Facture : la page du détail des tickets » : les deux pièces de generer.php imprimées en PDF A4 par Chromium,
 * chaque page en PNG (pdftoppm), puis la planche : avant (page 1) | après (pages 1 et 2). Depuis la racine du dépôt :
 *   php panel/docs/maquettes/facture-detail-tickets/generer.php && node panel/docs/maquettes/facture-detail-tickets/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process'), OUT = __dirname;
(async () => {
  const b = await pw.chromium.launch();
  const p = await (await b.newContext()).newPage();
  for (const n of ['avant', 'apres', 'code']) {
    await p.goto('file://' + path.join(OUT, n + '.html')); await p.evaluate(() => document.fonts.ready);
    const pdf = path.join(OUT, n + '.pdf');
    await p.pdf({ path: pdf, preferCSSPageSize: true, printBackground: true });
    execFileSync('pdftoppm', ['-png', '-r', '110', pdf, path.join(OUT, n)]);
    fs.unlinkSync(pdf);
  }
  const pages = fs.readdirSync(OUT).filter(f => /^(avant|apres|code)-\d+\.png$/.test(f)).sort();
  console.log(pages.join(', '));
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const col = (t, f) => `<div><div style="margin:0 0 10px">${t}</div><img src="${img(f)}" style="display:block;width:640px;border:1px solid #d9d4cc;background:#fff"></div>`;
  const q = await (await b.newContext({ deviceScaleFactor: 1 })).newPage(); await q.setViewportSize({ width: 3 * 640 + 4 * 24, height: 1000 });
  const a = pages.filter(f => f.startsWith('avant')), z = pages.filter(f => f.startsWith('apres'));
  await q.setContent(`<html><body style="margin:0;background:#f4f1ec;font:600 18px/1.3 system-ui,sans-serif;color:#2b2b2b"><div style="display:flex;gap:24px;padding:20px 24px">
    ${col('Avant · une page, les tickets en une ligne', a[0])}${col('Après · page 1 inchangée', z[0])}${col('Après · page 2 : le détail des tickets', z[1] || z[0])}</div></body></html>`);
  await q.screenshot({ path: path.join(OUT, 'planche.png'), fullPage: true });
  await b.close();
})();
