// Captures lecture seule (modèle : captures_caisse.js), 1600×1200, bloc entouré.
// Dashboard › Les chiffres › Factures (Halle, ?shop=4). Seuls les GET passent : rien n'est écrit dans TF Buddy.
// Sans le compte TF Buddy du magasin connecté : « À facturer » dit de connecter le compte du magasin ; « Paiements
// différés », « Émises », le détail d'une facture et « Peppol » se lisent (comptes du cockpit). Les noms des clients et
// des entreprises, leur TVA, le destinataire et les remarques des tickets sont floutés.
// node captures_factures.js <sortie> [noms…]
const { chromium } = require('playwright'); const path = require('path');
const OUT = process.argv[2]; const SEULES = process.argv.slice(3);
const W = 1200, H = 900, BASE = 'http://185.180.206.46/consulant_bo/';
const lu = async p => { await p.waitForFunction(() => !/Lecture .* dans TF Buddy…|Lecture de l’inscription/.test((document.querySelector('.fac-module') || {}).textContent || ''), null, { timeout: 90000 }).catch(() => { }); await p.waitForTimeout(1500); };
const clic = s => async p => { await p.locator(s).first().click(); await lu(p); };
const suite = (...f) => async p => { for (const x of f) { await x(p); } };
const annee = clic('.fac-module [data-act="ptype"][data-v="annee"]');
const PLANS = [
  { nom: 'art-dash-factures-afacturer', fa: 'afacturer', cibles: ['.sidebar__item[data-vue="factures"]', '.fac-module'] },
  { nom: 'art-dash-factures-differes', fa: 'differes', avant: clic('.fac-module tr.fac-cl'), cibles: ['.fac-module'] },
  { nom: 'art-dash-factures-emises', fa: 'emises', avant: annee, cibles: ['.fac-module'] },
  { nom: 'art-dash-factures-detail', fa: 'emises', avant: suite(annee, clic('.fac-module [data-act="fdet"]')), cibles: ['.cai-det'], vue: ['.cai-ouv', 'start'] },
  { nom: 'art-dash-factures-peppol', fa: 'peppol', avant: clic('.fac-module [data-act="pfiltre"][data-v="tout"]'), cibles: ['.fac-module'] },
];
const FLOU = () => {
  const s = document.createElement('style');
  s.textContent = '.tu-annonce{display:none!important}';
  document.head.appendChild(s);
  const flou = (e, n) => { e.style.filter = 'blur(' + (n || 6) + 'px)'; };
  // Les colonnes Client et Entreprise de chaque tableau.
  document.querySelectorAll('.fac-module td').forEach(td => {
    const tr = td.parentElement, table = td.closest('table'); if (!table || tr.classList.contains('cai-det')) { return; }
    const th = table.querySelectorAll('thead th')[td.cellIndex]; const t = th ? th.textContent.trim() : '';
    if (t === 'Client' || t === 'Entreprise') { flou(td); }
  });
  // Le client choisi (nom, TVA, ville), le destinataire, les tickets et leurs remarques, les messages qui nomment une entreprise.
  document.querySelectorAll('.fac-tete .cai-titre2, .fac-tete .cai-aide, .fac-dest > .cai-aide:first-child, .cai-det .cai-fin p.cai-aide, .fac-module td .sub.cai-ko').forEach(e => flou(e, 5));
  // Les identifiants Peppol du magasin (son numéro d'entreprise).
  document.querySelectorAll('.fac-module > .cai > p.cai-aide > .cai-faible').forEach(e => flou(e, 5));
  document.querySelectorAll('.fac-module tr:not(.cai-det) > td:nth-child(5) .sub:not(.cai-bleu)').forEach(e => { if (!/avant note/.test(e.textContent)) { flou(e, 5); } });
};
(async () => {
  const b = await chromium.launch({ args: ['--lang=fr-BE'], env: { ...process.env, LANG: 'fr_BE.UTF-8', LANGUAGE: 'fr_BE:fr' } }); const ctx = await b.newContext({ viewport: { width: W, height: H }, deviceScaleFactor: 4 / 3, locale: 'fr-BE' });
  await ctx.route('**/assets/js/garde.js', async r => { const res = await r.fetch(); let t = await res.text(); t = t.replace("location.protocol === 'http:' && !local", 'false'); await r.fulfill({ response: res, body: t }); });
  await ctx.route('**/api/**', r => r.request().method() === 'GET' ? r.continue() : r.abort());
  for (const pl of PLANS) {
    if (SEULES.length && !SEULES.includes(pl.nom)) { continue; }
    const p = await ctx.newPage();
    await p.addInitScript(() => { try { const j = new Date(); const d = j.getFullYear() + '-' + String(j.getMonth() + 1).padStart(2, '0') + '-' + String(j.getDate()).padStart(2, '0'); localStorage.setItem('db.videos.plusTard', JSON.stringify({ factures: d })); } catch (e) { } });
    await p.goto(BASE + 'dashboard/?shop=4&vue=factures&fa=' + pl.fa, { waitUntil: 'networkidle', timeout: 120000 }).catch(() => { });
    await p.locator('.fac-module').first().waitFor({ state: 'visible', timeout: 60000 }).catch(() => console.log(pl.nom, 'page pas lue'));
    await lu(p);
    if (pl.avant) { await pl.avant(p).catch(e => console.log(pl.nom, 'geste manqué', e.message.split('\n')[0])); }
    await p.evaluate(FLOU);
    for (const s of pl.cibles) { try { const l = p.locator(s).first(); await l.waitFor({ state: 'visible', timeout: 15000 }); await l.evaluate(el => { el.style.outline = '4px solid #8D1D2C'; el.style.outlineOffset = '5px'; el.style.borderRadius = el.style.borderRadius || '10px'; }); } catch (e) { console.log(pl.nom, 'absent', s); } }
    if (pl.vue) { await p.locator(pl.vue[0]).first().evaluate((el, b) => { el.scrollIntoView({ block: b }); }, pl.vue[1]).catch(() => { }); await p.waitForTimeout(800); }
    await p.screenshot({ path: path.join(OUT, pl.nom + '.jpg'), type: 'jpeg', quality: 82 });
    console.log('ok', pl.nom, (await p.locator('.fac-module').first().textContent().catch(() => '')).slice(0, 260).replace(/\s+/g, ' '));
    await p.close();
  }
  await b.close();
})();
