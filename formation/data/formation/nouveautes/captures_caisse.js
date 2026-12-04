// Captures lecture seule (modèle : captures_lecture_seule.js, captures_bon.js), 1600×1200, bloc entouré.
// Dashboard › Les chiffres › Caisse (Halle, ?shop=4). Seuls les GET passent : rien n'est écrit dans TF Buddy.
// Sans le compte TF Buddy du magasin connecté : Tickets se lit (compte consultant) ; Corrections et Contrôle disent de
// connecter le compte du magasin. Les noms (clients rattachés, personne au ticket) sont floutés.
// node captures_caisse.js <sortie> [noms…]
const { chromium } = require('playwright'); const path = require('path');
const OUT = process.argv[2]; const SEULES = process.argv.slice(3);
const W = 1200, H = 900, BASE = 'http://185.180.206.46/consulant_bo/';
const clic = s => async p => { await p.locator(s).first().click(); await p.waitForTimeout(2500); };
const suite = (...f) => async p => { for (const x of f) { await x(p); } };
const veille = async p => { await p.locator('.cai-module [data-act="jour"][data-v="-1"]').first().click(); await p.waitForFunction(() => !/Lecture .* dans TF Buddy…/.test((document.querySelector('.cai-module') || {}).textContent || ''), null, { timeout: 60000 }).catch(() => { }); await p.waitForTimeout(1500); };
const PLANS = [
  // Le jour d'avant (tôt le matin, le jour même n'a pas encore de ticket).
  { nom: 'art-dash-caisse-tickets', ca: 'tickets', avant: suite(veille), cibles: ['.sidebar__item[data-vue="caisse"]', '.cai-module'] },
  { nom: 'art-dash-caisse-detail', ca: 'tickets', avant: suite(veille, clic('.cai-module [data-act="ticket"]')), cibles: ['.cai-det'], vue: ['.cai-ouv', 'start'] },
  { nom: 'art-dash-caisse-corriger', ca: 'tickets', avant: suite(veille, async p => { await p.locator('.cai-module [data-act="ticket"]').nth(1).click(); await p.waitForTimeout(2500); }, clic('.cai-module [data-act="corriger"]')), cibles: ['.cai-module'] },
  { nom: 'art-dash-caisse-corrections', ca: 'corrections', cibles: ['.cai-module'] },
  { nom: 'art-dash-caisse-controle', ca: 'controle', cibles: ['.cai-module'] },
];
const FLOU = () => {
  const s = document.createElement('style');
  s.textContent = '.tu-annonce{display:none!important}';
  document.head.appendChild(s);
  // Les noms : colonne Client des tickets, la personne au détail, « Par » des corrections et du Contrôle.
  document.querySelectorAll('.cai-module td').forEach(td => {
    const th = td.closest('table') && td.closest('table').querySelectorAll('thead th')[td.cellIndex];
    const t = th ? th.textContent.trim() : '';
    if ((t === 'Client' || t === 'Par') && !td.querySelector('button')) { td.style.filter = 'blur(6px)'; }
  });
  document.querySelectorAll('.cai-det .cai-sous > .cai-aide:first-child, .cai-rem, .cai-barre > .cai-titre2 + .cai-aide').forEach(e => { e.style.filter = 'blur(5px)'; });
};
(async () => {
  const b = await chromium.launch({ args: ['--lang=fr-BE'], env: { ...process.env, LANG: 'fr_BE.UTF-8', LANGUAGE: 'fr_BE:fr' } }); const ctx = await b.newContext({ viewport: { width: W, height: H }, deviceScaleFactor: 4 / 3, locale: 'fr-BE' });
  await ctx.route('**/assets/js/garde.js', async r => { const res = await r.fetch(); let t = await res.text(); t = t.replace("location.protocol === 'http:' && !local", 'false'); await r.fulfill({ response: res, body: t }); });
  await ctx.route('**/api/**', r => r.request().method() === 'GET' ? r.continue() : r.abort());
  for (const pl of PLANS) {
    if (SEULES.length && !SEULES.includes(pl.nom)) { continue; }
    const p = await ctx.newPage();
    await p.addInitScript(() => { try { const j = new Date(); const d = j.getFullYear() + '-' + String(j.getMonth() + 1).padStart(2, '0') + '-' + String(j.getDate()).padStart(2, '0'); localStorage.setItem('db.videos.plusTard', JSON.stringify({ caisse: d })); } catch (e) { } });
    await p.goto(BASE + 'dashboard/?shop=4&vue=caisse&ca=' + pl.ca, { waitUntil: 'networkidle', timeout: 120000 }).catch(() => { });
    await p.locator('.cai-module').first().waitFor({ state: 'visible', timeout: 60000 }).catch(() => console.log(pl.nom, 'page pas lue'));
    await p.waitForFunction(() => !/Lecture .* dans TF Buddy…/.test((document.querySelector('.cai-module') || {}).textContent || ''), null, { timeout: 60000 }).catch(() => console.log(pl.nom, 'lecture longue'));
    await p.waitForTimeout(1500);
    if (pl.avant) { await pl.avant(p); await p.waitForFunction(() => !/Lecture du ticket…/.test(document.body.textContent), null, { timeout: 30000 }).catch(() => { }); }
    await p.evaluate(FLOU);
    for (const s of pl.cibles) { try { const l = p.locator(s).first(); await l.waitFor({ state: 'visible', timeout: 15000 }); await l.evaluate(el => { el.style.outline = '4px solid #8D1D2C'; el.style.outlineOffset = '5px'; el.style.borderRadius = el.style.borderRadius || '10px'; }); } catch (e) { console.log(pl.nom, 'absent', s); } }
    if (pl.vue) { await p.locator(pl.vue[0]).first().evaluate((el, b) => { el.scrollIntoView({ block: b }); }, pl.vue[1]).catch(() => { }); await p.waitForTimeout(800); }
    await p.screenshot({ path: path.join(OUT, pl.nom + '.jpg'), type: 'jpeg', quality: 82 });
    console.log('ok', pl.nom, (await p.locator('.cai-module').first().textContent().catch(() => '')).slice(0, 300).replace(/\s+/g, ' '));
    await p.close();
  }
  await b.close();
})();
