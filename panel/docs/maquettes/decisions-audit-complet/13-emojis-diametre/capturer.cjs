/* Décision 13 de l'audit complet du 05/12/2026 (part 4, D2) : les émojis et « ⌀ » des libellés de TF Buddy dans les
 * documents composés (périodes de vente, pertes · détail). Gotham ne les a pas : le PDF les prend dans une police de repli.
 * Proposé : retirés à la composition, « ⌀ » écrit « diam. ».
 * Les images sont des extraits des vrais PDF (wkhtmltopdf, le moteur du cockpit), rendus au banc : TF Buddy simulé,
 * magasin 3, données FICTIVES. Rien ne sort de 127.0.0.1.
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 ALL_PROXY=http://127.0.0.1:9 \
 *     php -S 127.0.0.1:8740 panel/docs/maquettes/clients-panel/banc/banc.php &            (depuis la racine du dépôt)
 *   BANC_TMP=<dossier> node panel/docs/maquettes/decisions-audit-complet/13-emojis-diametre/capturer.cjs avant
 *   git apply <prototype-13.diff>     (le prototype de dmTexte, hors dépôt : voir NOTE.md)
 *   BANC_TMP=<dossier> node …/capturer.cjs apres
 *   git apply -R <prototype-13.diff>
 *   BANC_TMP=<dossier> node …/capturer.cjs planche
 *   BANC=http://127.0.0.1:<port> BANC_TMP=<dossier> node …/capturer.cjs code     (le code du dépôt, codé le 05/12/2026 : les
 *     cadres de l'« avant », à rendre d'abord ; « ⌀ » y est écrit « Ø », pas « diam. » — décision de Sam devant la planche)
 * Images : avant.png, apres.png, code.png (les mêmes cadres, les mêmes données), planche.png (celle que Sam a vue : « diam. »).
 * Les PDF restent dans BANC_TMP. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), os = require('os'), { execFileSync } = require('child_process');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8740', TMP = path.join(process.env.BANC_TMP || os.tmpdir(), 'dec13');
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(BASE)) { throw new Error('le banc seulement (127.0.0.1)'); }
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const jour = d => new Date(Date.now() + d * 864e5).toISOString().slice(0, 10);
const DOCS = {
  periode: ['produits', { type: 'periode', id: 15 }],                                  // document 13 : « 🥞 Chandeleur – Fête des crêpes »
  periodes: ['produits', { type: 'periodes', ids: '7,14' }],                             // document 14 : « 🥖 Gamme Standard », « ❄️ Gamme Hivernale »
  pertes: ['produits', { type: 'pertes-detail', du: jour(-29), au: jour(0) }],          // document 16 : « … - 180⌀ »
};
// Les cadres : [titre, document, mot cherché dans la page (le cadre se centre sur sa ligne), x et largeur en points, hauteur, « dernier » = la dernière occurrence]
const CADRES = [
  ['13 · Période de vente : l’en-tête', 'periode', 'VENTE', 297, 290, 46, false],
  ['13 · Période de vente : la description', 'periode', 'maison', 36, 290, 40, false],
  ['13 · Période de vente : le pied de page', 'periode', 'édité', 36, 290, 30, true],
  ['14 · Périodes de vente : le titre d’une période', 'periodes', 'Gamme', 36, 290, 46, false],
  ['16 · Pertes, détail : une catégorie et son produit', 'pertes', '180', 36, 290, 56, false],
];
const ZOOM = 2;   // un cadre de 290 pt de large montré sur 773 px

async function rendre(mode) {
  const dir = path.join(TMP, mode); fs.mkdirSync(dir, { recursive: true });
  let polices = {};
  // Le serveur PHP du banc relit un fichier modifié au bout de 2 s (opcache) : après `git apply` (ou `-R`), on relit
  // jusqu'à voir l'état attendu — « avant » : une police de repli ; « apres » et « code » : Gotham seul.
  for (let essai = 0; essai < 8; essai++) {
    polices = {};
    for (const [nom, [mod, q]] of Object.entries(DOCS)) {
      const r = await fetch(BASE + '/api/cockpit/dashboard/' + mod + '/document?' + new URLSearchParams(Object.assign({ shop: 3 }, q)), { headers: { 'X-TFB-Jeton': JETON } });
      const b = Buffer.from(await r.arrayBuffer());
      if (!r.ok || b.subarray(0, 4).toString() !== '%PDF' || r.headers.get('x-document') !== 'compose') { throw new Error(nom + ' : pas un PDF composé (' + r.status + ')'); }
      fs.writeFileSync(path.join(dir, nom + '.pdf'), b);
      polices[nom] = [...new Set(execFileSync('pdffonts', [path.join(dir, nom + '.pdf')]).toString().split('\n').slice(2).map(l => l.split(/\s+/)[0]).filter(Boolean).map(n => n.replace(/^[A-Z]{6}\+/, '')))].sort();
    }
    const repli = Object.values(polices).flat().some(n => !/^Gotham-/.test(n));
    if (repli === (mode === 'avant')) { break; }
    if (essai === 7) { throw new Error(mode === 'avant' ? 'aucune police de repli : le prototype est-il encore appliqué ? (git apply -R)' : 'une police de repli reste : le prototype est-il appliqué ? (git apply)'); }
    await new Promise(ok => setTimeout(ok, 1500));
  }
  for (const nom of Object.keys(polices)) { console.log('✓', mode, nom, polices[nom].join(', ')); }
  fs.writeFileSync(path.join(dir, 'polices.json'), JSON.stringify(polices));
  // Les cadres se cherchent dans l'« avant » et servent aux deux (même cadre) : la page et la hauteur de la ligne du mot.
  const fc = path.join(TMP, 'cadres.json');
  if (mode === 'avant') {
    const C = CADRES.map(([, doc, mot, , , h, dernier]) => {
      const f = path.join(dir, doc + '.pdf'), n = +/Pages:\s+(\d+)/.exec(execFileSync('pdfinfo', [f]).toString())[1];
      let vu = null;
      for (let p = 1; p <= n && (vu === null || dernier); p++) {
        const x = execFileSync('pdftotext', ['-bbox', '-f', String(p), '-l', String(p), f, '-']).toString();
        const W = [...x.matchAll(/<word xMin="([\d.]+)" yMin="([\d.]+)" xMax="([\d.]+)" yMax="([\d.]+)">([^<]*)<\/word>/g)].filter(m => m[5].includes(mot));
        if (W.length && (vu === null || dernier)) { const m = dernier ? W[W.length - 1] : W[0]; if (!dernier || vu === null || p === 1) { vu = { page: p, y: (+m[2] + +m[4]) / 2 - h / 2 }; } }
        if (vu && !dernier) { break; }
      }
      if (!vu) { throw new Error('« ' + mot + ' » introuvable dans ' + doc); }
      return vu;
    });
    fs.writeFileSync(fc, JSON.stringify(C));
  }
  const C = JSON.parse(fs.readFileSync(fc, 'utf8')), dpi = 96 * ZOOM * 2, k = dpi / 72;
  CADRES.forEach(([, doc, , x, w, h], i) => {
    execFileSync('pdftoppm', ['-png', '-r', String(dpi), '-f', String(C[i].page), '-l', String(C[i].page), '-x', String(Math.round(x * k)), '-y', String(Math.round(C[i].y * k)),
      '-W', String(Math.round(w * k)), '-H', String(Math.round(h * k)), '-singlefile', path.join(dir, doc + '.pdf'), path.join(dir, 'cadre-' + i)]);
  });
  // L'image : les cadres l'un sous l'autre, chacun sous son nom.
  const img = f => 'data:image/png;base64,' + fs.readFileSync(f).toString('base64');
  const L = Math.round(CADRES[0][4] * 96 / 72 * ZOOM);
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:13px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#7a736a}
    .c{padding:14px 18px 6px} p{margin:0 0 6px} img{display:block;width:${L}px;border:1px solid #e6e0d8;border-radius:6px}</style>
    ${CADRES.map(([t], i) => `<div class="c"><p>${t}</p><img src="${img(path.join(dir, 'cadre-' + i + '.png'))}"></div>`).join('')}<div style="height:12px"></div>`;
  await image(html, L + 36, mode + '.png');
}

async function image(html, largeur, sortie) {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: largeur, height: 300 }, deviceScaleFactor: 2 });
  await ctx.route('**/*', r => /^(data|about):/.test(r.request().url()) ? r.continue() : r.abort());   // rien ne sort
  const p = await ctx.newPage(); await p.setContent(html); await p.waitForTimeout(200);
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await b.close();
}

async function planche() {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const pol = m => { const P = JSON.parse(fs.readFileSync(path.join(TMP, m, 'polices.json'), 'utf8')); return [...new Set(Object.values(P).flat())].join(', '); };
  const L = Math.round(CADRES[0][4] * 96 / 72 * ZOOM) + 36;
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:26px 30px 30px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 20px;font-size:15px;max-width:${2 * L}px}
    .r{display:flex;gap:24px;align-items:flex-start} .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px}
    img{display:block;width:${L}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>13 · Documents composés : les émojis et « ⌀ » des libellés de TF Buddy</h1>
    <p class="q">Gotham n’a ni émojis ni « ⌀ » : le PDF les prend dans une autre police. Proposé : les émojis sont retirés à la composition, « ⌀ » s’écrit « diam. ». L’écran du dashboard garde les libellés tels quels. Extraits des PDF du banc, agrandis deux fois, données fictives.</p>
    <div class="r"><div><p class="t">Aujourd’hui</p><p class="s">polices des trois PDF : ${pol('avant')}</p><img src="${img('avant.png')}"></div>
    <div><p class="t">Proposé</p><p class="s">polices des trois PDF : ${pol('apres')}</p><img src="${img('apres.png')}"></div></div>`;
  const b = await pw.chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 2 * L + 84, height: 300 }, deviceScaleFactor: 1 });
  await ctx.route('**/*', r => /^(data|about):/.test(r.request().url()) ? r.continue() : r.abort());
  const p = await ctx.newPage(); await p.setContent(html); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, 'planche.png'), fullPage: true }); console.log('✓ planche.png');
  await b.close();
}

(async () => {
  const mode = process.argv[2];
  if (mode === 'avant' || mode === 'apres' || mode === 'code') { await rendre(mode); }
  else if (mode === 'planche') { await planche(); }
  else { console.log('usage : capturer.cjs avant | apres | code | planche'); process.exitCode = 2; }
})().catch(e => { console.error(e); process.exit(1); });
