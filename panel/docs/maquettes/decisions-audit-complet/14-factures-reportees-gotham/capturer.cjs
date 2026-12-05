/* Décision 14 de l'audit complet du 05/12/2026 (part 4, D2) : le pied de la page « Factures reportées » (rtrPiedHtml,
 * panel/src/rapport_transferts.php) est en Helvetica, que le serveur remplace par Liberation Sans. Proposé : Gotham Light,
 * comme le pied des autres documents composés, dans le rapport du mois comme quand la page est servie seule.
 * Les images sont des extraits des vrais PDF, rendus par le moteur du cockpit (wkhtmltopdf patché) sur des données
 * FICTIVES : `panel/docs/maquettes/documents-graisse/extras.php` (le banc ne sert pas ces deux documents ; la page de
 * TF Buddy y est IMITÉE par un PDF fabriqué). Aucun serveur, aucune requête : tout est local.
 *   BANC_TMP=<dossier> node panel/docs/maquettes/decisions-audit-complet/14-factures-reportees-gotham/capturer.cjs avant    (depuis la racine du dépôt)
 *   git apply <prototype-14.diff>     (le prototype de rtrPiedHtml, hors dépôt : voir NOTE.md)
 *   BANC_TMP=<dossier> node …/capturer.cjs apres
 *   git apply -R <prototype-14.diff>
 *   BANC_TMP=<dossier> node …/capturer.cjs planche
 *   BANC_TMP=<dossier> node …/capturer.cjs code      (le code du dépôt, codé le 05/12/2026 : mêmes cadres que l'après)
 * Images : avant.png, apres.png, code.png (les mêmes cadres, les mêmes données), planche.png. Les PDF restent dans BANC_TMP. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), os = require('os'), { execFileSync } = require('child_process');
const OUT = __dirname, RACINE = path.resolve(__dirname, '../../../../..'), BASE_TMP = process.env.BANC_TMP || os.tmpdir(), TMP = path.join(BASE_TMP, 'dec14');
const MORT = 'http://127.0.0.1:9';
const ENV = Object.assign({}, process.env, { TMPDIR: BASE_TMP, HTTPS_PROXY: MORT, HTTP_PROXY: MORT, ALL_PROXY: MORT, https_proxy: MORT, http_proxy: MORT });
const PDF = { mois: '22-rapport-du-mois-page-refaite.pdf', seul: '23-factures-reportees.pdf' };
// Les cadres : [titre, document, page, y du haut (points), morceaux [x, largeur] en points], hauteur 24 pt. Le texte du pied
// à gauche, « Page n / N » à droite ; le milieu, vide, est sauté.
const CADRES = [
  ['Factures reportées, servies seules : le pied de la page', 'seul', 1, 805, [[36, 214], [518, 44]]],
  ['Rapport du mois : le pied de la page refaite (2 / 2)', 'mois', 2, 805, [[36, 214], [518, 44]]],
];
const H = 24, ZOOM = 2.3;
// La page de TF Buddy du rapport du mois (la 1, imitée ici par un PDF fabriqué) n'est pas montrée : elle n'est pas refaite,
// le mode « apres » vérifie que son rendu est le même qu'« avant », au pixel près.

const polices = f => [...new Set(execFileSync('pdffonts', [f]).toString().split('\n').slice(2).map(l => l.split(/\s+/)[0]).filter(Boolean).map(n => n.replace(/^[A-Z]{6}\+/, '')))].sort();
/** Les polices d'une seule page (pdffonts -f -l). */
const policesPage = (f, p) => [...new Set(execFileSync('pdffonts', ['-f', String(p), '-l', String(p), f]).toString().split('\n').slice(2).map(l => l.split(/\s+/)[0]).filter(Boolean).map(n => n.replace(/^[A-Z]{6}\+/, '')))].sort();

async function image(html, largeur, sortie, dsf) {
  const b = await pw.chromium.launch();
  const ctx = await b.newContext({ viewport: { width: largeur, height: 60 }, deviceScaleFactor: dsf });
  await ctx.route('**/*', r => /^(data|about):/.test(r.request().url()) ? r.continue() : r.abort());   // rien ne sort
  const p = await ctx.newPage(); await p.setContent(html); await p.waitForTimeout(200);
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await b.close();
}

async function rendre(mode) {
  const dir = path.join(TMP, mode); fs.mkdirSync(dir, { recursive: true });
  execFileSync('php', [path.join(RACINE, 'panel/docs/maquettes/documents-graisse/extras.php'), dir], { env: ENV, cwd: RACINE });
  const P = { seul: policesPage(path.join(dir, PDF.seul), 1), refaite: policesPage(path.join(dir, PDF.mois), 2), tfb: policesPage(path.join(dir, PDF.mois), 1) };
  fs.writeFileSync(path.join(dir, 'polices.json'), JSON.stringify(P));
  execFileSync('pdftoppm', ['-png', '-r', '110', '-f', '1', '-l', '1', '-singlefile', path.join(dir, PDF.mois), path.join(dir, 'page-tfb')]);
  if ((mode === 'apres' || mode === 'code') && fs.existsSync(path.join(TMP, 'avant', 'page-tfb.png'))) {
    const meme = fs.readFileSync(path.join(TMP, 'avant', 'page-tfb.png')).equals(fs.readFileSync(path.join(dir, 'page-tfb.png')));
    console.log(meme ? '✓ la page de TF Buddy (1 / 2) : le même rendu qu’avant, son pied compris' : '✗ la page de TF Buddy a changé');
    if (!meme) { process.exitCode = 1; }
  }
  console.log('✓', mode, 'seul :', P.seul.join(', '), '| page refaite :', P.refaite.join(', '), '| page de TF Buddy (imitée) :', P.tfb.join(', '));
  const dpi = 96 * ZOOM * 2, k = dpi / 72, img = f => 'data:image/png;base64,' + fs.readFileSync(f).toString('base64');
  const px = v => Math.round(v * 96 / 72 * ZOOM);
  let html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:13px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#7a736a}
    .c{padding:14px 18px 6px} p{margin:0 0 6px} .f{display:flex;align-items:stretch;border:1px solid #e6e0d8;border-radius:6px;overflow:hidden;width:max-content}
    .f img{display:block} .f i{display:flex;align-items:center;justify-content:center;width:22px;background:#f6f3ee;color:#a39b90;font-style:normal;font-size:13px}</style>`;
  let large = 0;
  CADRES.forEach(([t, doc, page, y, morceaux], i) => {
    const im = morceaux.map(([x, w], j) => {
      const f = path.join(dir, 'cadre-' + i + '-' + j);
      execFileSync('pdftoppm', ['-png', '-r', String(dpi), '-f', String(page), '-l', String(page), '-x', String(Math.round(x * k)), '-y', String(Math.round(y * k)),
        '-W', String(Math.round(w * k)), '-H', String(Math.round(H * k)), '-singlefile', path.join(dir, PDF[doc]), f]);
      return `<img src="${img(f + '.png')}" style="width:${px(w)}px;height:${px(H)}px">`;
    });
    large = Math.max(large, morceaux.reduce((s, m) => s + px(m[1]), 0) + 22 * (morceaux.length - 1) + 2);
    html += `<div class="c"><p>${t}</p><div class="f">${im.join('<i>…</i>')}</div></div>`;
  });
  fs.writeFileSync(path.join(TMP, 'largeur.json'), JSON.stringify(large + 36));
  await image(html + '<div style="height:12px"></div>', large + 36, mode + '.png', 2);
}

async function planche() {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const L = JSON.parse(fs.readFileSync(path.join(TMP, 'largeur.json'), 'utf8'));
  const pol = m => { const P = JSON.parse(fs.readFileSync(path.join(TMP, m, 'polices.json'), 'utf8')); return P.refaite.join(', '); };
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:26px 30px 30px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 20px;font-size:15px;max-width:${2 * L}px}
    .r{display:flex;gap:24px;align-items:flex-start} .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px}
    img{display:block;width:${L}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>14 · « Factures reportées » : le pied de page en Gotham</h1>
    <p class="q">Le pied de la page refaite est en Helvetica, que le serveur remplace par Liberation Sans. Proposé : Gotham Light, comme le pied des autres documents composés. Les pages de TF Buddy qui l’entourent ne sont pas refaites : elles gardent leur propre pied. Extraits des PDF, agrandis ${String(ZOOM).replace('.', ',')} fois, le milieu vide du pied sauté (« … ») ; données fictives.</p>
    <div class="r"><div><p class="t">Aujourd’hui</p><p class="s">polices de la page refaite : ${pol('avant')}</p><img src="${img('avant.png')}"></div>
    <div><p class="t">Proposé</p><p class="s">polices de la page refaite : ${pol('apres')}</p><img src="${img('apres.png')}"></div></div>`;
  await image(html, 2 * L + 84, 'planche.png', 1);
}

(async () => {
  const mode = process.argv[2];
  if (mode === 'avant' || mode === 'apres' || mode === 'code') { await rendre(mode); }
  else if (mode === 'planche') { await planche(); }
  else { console.log('usage : capturer.cjs avant | apres | code | planche'); process.exitCode = 2; }
})().catch(e => { console.error(e); process.exit(1); });
