// Avant / après de l'écran « Assistant · coachs » du cockpit : le vrai gabarit et les vraies valeurs de départ
// (donnees.php), servis par Playwright sans serveur. L'après ne change que ce que la maquette propose.
// node panel/docs/maquettes/anciens-agents/generer.cjs
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs'), path = require('path');
const ICI = __dirname, RACINE = path.resolve(ICI, '../../../..');
const coachs = JSON.parse(execFileSync('php', [path.join(ICI, 'donnees.php')]).toString());
// Les questions posées : des nombres d'exemple, les noms tels que le serveur les rend (agtNomsGardes + amCoachs).
const questions = { total: 412, magasins: 4, echecs: 3, dureeMoyenneMs: 8200, jetonsSortie: 0,
  parCoach: [['Mr. Pierre', 118], ['Spécialiste vente', 96], ['Le Coach', 61], ['Coach Vente', 44], ['Directeur financier', 38], ['Community manager', 31], ['Formateur', 24]].map(([coach, n]) => ({ coach, n })),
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

// L'après : ce que la maquette change, et seulement cela.
function apres(onglet) {
  if (onglet === 'c' || onglet === 'k') {
    document.querySelectorAll('img[src*="avatars/vente.png"]').forEach(i => { i.src = '/trooper/metiers/trooper_M04-direction_MET-27_specialiste-vente_H2-content.svg'; });
  }
  if (onglet === 'c') {
    const p = document.querySelector('.fi-pf-intro');
    if (p) { p.textContent = 'Le métier du Spécialiste vente : son ton, ce qu’il vérifie, les objectifs 2026 qu’il suit. Son nom, son portrait, ses questions et son humeur se règlent au back office de Troop.'; }
    const d = document.querySelector('.ac-def'); if (d) { d.remove(); }
    document.querySelectorAll('.ac-non').forEach(n => { n.innerHTML = n.innerHTML.replace('tous les coachs', 'tous les agents'); });
  }
  if (onglet === 'q') {
    const L = [...document.querySelectorAll('.ac-bar')];
    const vieux = ['Mr. Pierre', 'Le Coach', 'Coach Vente'];
    let n = 0, premier = null;
    L.forEach(b => { const s = b.querySelector('span'); if (vieux.includes(s.textContent)) { n += +b.querySelector('b').textContent; if (!premier) { premier = b; } else { b.remove(); } } });
    if (premier) { premier.querySelector('span').textContent = 'Avant les agents (jusqu’au 04/12/2026)'; premier.querySelector('b').textContent = n; premier.parentNode.appendChild(premier); premier.style.color = '#8a8178'; }
  }
}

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
    for (const quand of ['avant', 'apres']) {
      await p.goto('http://banc/page.html');
      await p.waitForFunction(() => window.pret);
      if (quand === 'apres') { await p.evaluate(apres, o); await p.waitForTimeout(300); }
      await p.locator('#ecran').screenshot({ path: path.join(ICI, `${quand}-${nom}.png`) });
    }
  }
  await b.close();
})();
