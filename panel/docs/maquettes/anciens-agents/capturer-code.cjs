// L'écran « Agents des magasins » du cockpit avec le CODE (18/12/2026) : le vrai gabarit, les vraies valeurs de départ
// (donnees.php) et « Par agent » tel que le serveur le rend (par_agent.php), sans rien retoucher. Captures code-*.png.
// node panel/docs/maquettes/anciens-agents/capturer-code.cjs
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs'), path = require('path');
const ICI = __dirname, RACINE = path.resolve(ICI, '../../../..');
const coachs = JSON.parse(execFileSync('php', [path.join(ICI, 'donnees.php')]).toString());
// Les questions posées : des nombres d'exemple, les noms tels que le serveur les rend (agtNomsGardes + amCoachs).
const questions = { total: 412, magasins: 4, echecs: 3, dureeMoyenneMs: 8200, jetonsSortie: 0,
  parCoach: JSON.parse(execFileSync('php', [path.join(ICI, 'par_agent.php')]).toString()),
  parMagasin: [['Halle', 141], ['Corbais', 119], ['Sombreffe', 97], ['Gosselies', 55]].map(([magasin, n]) => ({ magasin, n })),
  parOrigine: [['tuile', 170], ['libre', 128], ['liste', 72], ['suite', 42]].map(([origine, n]) => ({ origine, n })),
  lesPlusPosees: [], dernieres: [] };
const fichier = u => {
  const p = new URL(u).pathname;
  const essais = p.startsWith('/assets/') ? ['shared/public', 'panel/public'].map(b => path.join(RACINE, b, p))
    : p.startsWith('/dashboard/') ? [path.join(RACINE, 'panel/public', p)]
    : p.startsWith('/trooper/') ? [path.join(RACINE, 'trooper/public', p)] : [];
  return essais.find(f => fs.existsSync(f));
};
const TYPES = { '.js': 'text/javascript', '.css': 'text/css', '.png': 'image/png', '.svg': 'image/svg+xml', '.otf': 'font/otf', '.woff2': 'font/woff2' };
const page0 = onglet => `<!doctype html><html lang="fr"><head><meta charset="utf-8">
<link rel="stylesheet" href="/assets/ds/global.css"><link rel="stylesheet" href="/assets/css/fidelite.css"><link rel="stylesheet" href="/assets/css/assistant-coachs.css">
<style>body{background:#f2f2f7;padding:24px 32px;margin:0;width:1180px}</style></head><body><div id="ecran"></div>
<script type="module">
import { valsAssistantCoachs } from '/assets/js/assistant-coachs-vals.js';
import { tplAssistantCoachs } from '/assets/js/assistant-coachs-tpl.js';
const H = []; const reg = fn => (H.push(fn), H.length - 1);
const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const x = { esc, A: fn => 'data-a="' + reg(fn) + '"', C: fn => 'data-c="' + reg(fn) + '"', I: fn => 'data-i="' + reg(fn) + '"' };
const app = { state: { ascOnglet: '${onglet}' }, setState(p) { Object.assign(this.state, p); rendre(); }, api() { return Promise.resolve({}); } };
function rendre() { H.length = 0; const c = {}; valsAssistantCoachs(app, c); document.getElementById('ecran').innerHTML = tplAssistantCoachs(c, x); }
rendre(); setTimeout(() => { window.pret = true; }, 400);
</script></body></html>`;

(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1244, height: 900 }, deviceScaleFactor: 2 });
  let onglet = 'c';
  await p.route('http://banc/**', r => {
    const u = r.request().url();
    if (u.endsWith('/page.html')) { return r.fulfill({ contentType: 'text/html', body: page0(onglet) }); }
    if (u.endsWith('/assets/js/api.js')) {
      return r.fulfill({ contentType: 'text/javascript', body: `const D = ${JSON.stringify({ '/assistant/coachs': coachs, '/assistant/questions-posees': questions })};
        export async function readOne(p) { return D[p.split('?')[0]] || null; }` });
    }
    const f = fichier(u);
    return f ? r.fulfill({ path: f, contentType: TYPES[path.extname(f)] || 'application/octet-stream' }) : r.fulfill({ status: 404, body: '' });
  });
  for (const [o, nom] of [['c', 'specialiste-vente'], ['k', 'kpi'], ['q', 'questions']]) {
    onglet = o;
    await p.goto('http://banc/page.html');
    await p.waitForFunction(() => window.pret);
    await p.locator('#ecran').screenshot({ path: path.join(ICI, `code-${nom}.png`) });
  }
  await b.close();
})();
