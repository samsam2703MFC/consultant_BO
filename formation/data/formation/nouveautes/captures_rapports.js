// Captures lecture seule (modèle : captures_caisse.js), 1600×1200, bloc entouré.
// Dashboard › Les chiffres › Rapports (Halle, ?shop=4). Seuls les GET passent : rien n'est écrit dans TF Buddy.
// Sans le compte TF Buddy du magasin connecté : les rapports de ventes se lisent ; Objectifs n'est pas capturé (aucun
// objectif à Halle : « TF Buddy n’a pas d’objectif pour … »).
// Le client des factures reportées (onglet Mois) est flouté. Jour : la veille ; Mois et Réseau : le mois d'avant (clos).
// node captures_rapports.js <sortie> [noms…]
const { chromium } = require('playwright'); const path = require('path');
const OUT = process.argv[2]; const SEULES = process.argv.slice(3);
const W = 1200, H = 900, BASE = 'http://185.180.206.46/consulant_bo/';
const bxl = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Brussels', year: 'numeric', month: '2-digit', day: '2-digit' });
const auj = bxl.format(new Date());
const hier = (() => { const x = new Date(auj + 'T12:00:00Z'); x.setUTCDate(x.getUTCDate() - 1); return x.toISOString().slice(0, 10); })();
const moisAvant = (() => { const x = new Date(auj.slice(0, 7) + '-15T12:00:00Z'); x.setUTCMonth(x.getUTCMonth() - 1); return x.toISOString().slice(0, 7); })();
const PLANS = [
  { nom: 'art-dash-rapports-jour', q: 'rp=jour&rj=' + hier, cibles: ['.sidebar__item[data-vue="rapports"]', '.rpt-module'] },
  { nom: 'art-dash-rapports-mois', q: 'rp=mois&rm=' + moisAvant, cibles: ['.rpt-module'] },
  { nom: 'art-dash-rapports-efficacite', q: 'rp=efficacite', cibles: ['.rpt-module'] },
  { nom: 'art-dash-rapports-reseau', q: 'rp=reseau&rm=' + moisAvant, cibles: ['.rpt-module'] },
];
const FLOU = () => {
  const s = document.createElement('style');
  s.textContent = '.tu-annonce{display:none!important}';
  document.head.appendChild(s);
  // Les noms : la colonne Client des factures reportées.
  document.querySelectorAll('.rpt-module table').forEach(t => {
    const ths = [...t.querySelectorAll('thead th')].map(x => x.textContent.trim());
    const i = ths.indexOf('Client');
    if (i >= 0) { t.querySelectorAll('tbody tr').forEach(tr => { const td = tr.children[i]; if (td) { td.style.filter = 'blur(6px)'; } }); }
  });
};
(async () => {
  const b = await chromium.launch({ args: ['--lang=fr-BE'], env: { ...process.env, LANG: 'fr_BE.UTF-8', LANGUAGE: 'fr_BE:fr' } }); const ctx = await b.newContext({ viewport: { width: W, height: H }, deviceScaleFactor: 4 / 3, locale: 'fr-BE' });
  await ctx.route('**/assets/js/garde.js', async r => { const res = await r.fetch(); let t = await res.text(); t = t.replace("location.protocol === 'http:' && !local", 'false'); await r.fulfill({ response: res, body: t }); });
  await ctx.route('**/api/**', r => r.request().method() === 'GET' ? r.continue() : r.abort());
  for (const pl of PLANS) {
    if (SEULES.length && !SEULES.includes(pl.nom)) { continue; }
    const p = await ctx.newPage();
    await p.addInitScript(() => { try { const j = new Date(); const d = j.getFullYear() + '-' + String(j.getMonth() + 1).padStart(2, '0') + '-' + String(j.getDate()).padStart(2, '0'); localStorage.setItem('db.videos.plusTard', JSON.stringify({ rapports: d })); } catch (e) { } });
    await p.goto(BASE + 'dashboard/?shop=4&vue=rapports&' + pl.q, { waitUntil: 'networkidle', timeout: 120000 }).catch(() => { });
    await p.locator('.rpt-module').first().waitFor({ state: 'visible', timeout: 60000 }).catch(() => console.log(pl.nom, 'page pas lue'));
    await p.waitForFunction(() => !/Lecture .* dans TF Buddy…/.test((document.querySelector('.rpt-module') || {}).textContent || ''), null, { timeout: 90000 }).catch(() => console.log(pl.nom, 'lecture longue'));
    await p.waitForTimeout(1500);
    await p.evaluate(FLOU);
    for (const s of pl.cibles) { try { const l = p.locator(s).first(); await l.waitFor({ state: 'visible', timeout: 15000 }); await l.evaluate(el => { el.style.outline = '4px solid #8D1D2C'; el.style.outlineOffset = '5px'; el.style.borderRadius = el.style.borderRadius || '10px'; }); } catch (e) { console.log(pl.nom, 'absent', s); } }
    await p.screenshot({ path: path.join(OUT, pl.nom + '.jpg'), type: 'jpeg', quality: 82 });
    console.log('ok', pl.nom, (await p.locator('.rpt-module').first().textContent().catch(() => '')).slice(0, 400).replace(/\s+/g, ' '));
    await p.close();
  }
  await b.close();
})();
