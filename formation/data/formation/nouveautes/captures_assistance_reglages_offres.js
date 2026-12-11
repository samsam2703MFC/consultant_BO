// Captures lecture seule (modèle : captures_marketing_boutique.js), 1600×1200, bloc entouré.
// Thèmes 22 (Se former et aide › Assistance), 23 (la roue › Réglages TF Buddy) et 24 (Vendre › Offres et le Spécialiste
// vente), dashboard de Halle (?shop=4). Seuls les GET passent : rien n'est écrit dans TF Buddy ni au cockpit.
// Les clics ne font qu'ouvrir un onglet, un formulaire vide ou le panneau de la roue (rien n'est envoyé).
// Noms et coordonnées de personnes (consultants, demandeurs, participants, clients des offres) : floutés.
// node captures_assistance_reglages_offres.js <sortie> [noms…]
const { chromium } = require('playwright'); const path = require('path');
const OUT = process.argv[2]; const SEULES = process.argv.slice(3);
const W = 1200, H = 900, BASE = 'http://185.180.206.46/consulant_bo/';
const FLOU_AST = ['.ast-contact', '.ast-cons .ast-h3', '.ast-reu .cai-faible', '.cai-carte td:nth-child(4)', '.ast-faits dd'];
const FLOU_OF = ['.of-t td:nth-child(2) small', '.of-d-h p', '.of-apercu', '.of-ag-a', '.of-ag-msg pre', '.of-ag-fil td:nth-child(3)'];
const PLANS = [
  { nom: 'art-dash-assistance-demandes', q: 'vue=assistance&as=demandes', attendre: '.ast-module', flou: FLOU_AST, cibles: ['.sidebar__item[data-vue="assistance"]', '.ast-module'] },
  { nom: 'art-dash-assistance-reseau', q: 'vue=assistance&as=reseau', attendre: '.ast-module', flou: FLOU_AST, cibles: ['.ast-module'] },
  { nom: 'art-dash-assistance-nouvelle', q: 'vue=assistance&as=reseau', attendre: '.ast-module', clic: '[data-act="rnouvelle"]', flou: FLOU_AST, cibles: ['.ast-form'] },
  { nom: 'art-dash-assistance-consultants', q: 'vue=assistance&as=consultants', attendre: '.ast-module', flou: FLOU_AST, cibles: ['.ast-module'] },
  { nom: 'art-dash-assistance-reunions', q: 'vue=assistance&as=reunions', attendre: '.ast-module', flou: FLOU_AST, cibles: ['.ast-module'] },
  { nom: 'art-dash-reglages-roue', q: 'vue=reglages&rg=appareils', attendre: '.rgl-module', clic: '.db-roue', apresClic: '.par', defilerTexte: ['.par-g', 'Magasin'], cibles: ['.db-roue'] },
  { nom: 'art-dash-reglages-connecter', q: 'vue=reglages&rg=appareils', attendre: '.rgl-module', cibles: ['.rgl-module'] },
  { nom: 'art-dash-offres-liste', q: 'vue=offres', attendre: '.of-res', flou: FLOU_OF, cibles: ['.sidebar__item[data-vue="offres"]', '.of-res'] },
  { nom: 'art-dash-offres-specialiste', q: 'vue=offres', attendre: '.of-res', flou: FLOU_OF, defiler: '.of-ag', cibles: ['.of-ag'] },
  { nom: 'art-dash-offres-detail', q: 'vue=offres', attendre: '.of-res', clic: ['[data-ofong="conv"]', 'tr[data-ofsel]'], apresClic: '#of-detail', flou: FLOU_OF, defiler: '.of-gestes', cibles: ['#of-detail'] },
  { nom: 'art-dash-offres-nouvelle', q: 'vue=offres', attendre: '.of-res', clic: '[data-ofnouvelle="1"]', apresClic: '.of-f', flou: FLOU_OF, cibles: ['.of-f'] },
];
(async () => {
  const b = await chromium.launch({ args: ['--lang=fr-BE'], env: { ...process.env, LANG: 'fr_BE.UTF-8', LANGUAGE: 'fr_BE:fr' } });
  const ctx = await b.newContext({ viewport: { width: W, height: H }, deviceScaleFactor: 4 / 3, locale: 'fr-BE' });
  await ctx.route('**/assets/js/garde.js', async r => { const res = await r.fetch(); let t = await res.text(); t = t.replace("location.protocol === 'http:' && !local", 'false'); await r.fulfill({ response: res, body: t }); });
  await ctx.route('**/api/**', r => r.request().method() === 'GET' ? r.continue() : r.abort());
  for (const pl of PLANS) {
    if (SEULES.length && !SEULES.includes(pl.nom)) { continue; }
    const p = await ctx.newPage();
    await p.goto(BASE + 'dashboard/?shop=4&' + pl.q, { waitUntil: 'domcontentloaded', timeout: 120000 }).catch(() => { });
    await p.locator(pl.attendre).first().waitFor({ state: 'visible', timeout: 90000 }).catch(() => console.log(pl.nom, 'page pas lue'));
    await p.waitForFunction(() => !/Lecture .* dans TF Buddy…|Lecture de la demande/.test(document.body.textContent || ''), null, { timeout: 120000 }).catch(() => console.log(pl.nom, 'lecture longue'));
    await p.waitForTimeout(4000);
    await p.addStyleTag({ content: '.tu-annonce{display:none!important}' });
    if (pl.clic) {
      for (const c of [].concat(pl.clic)) { await p.locator(c).first().click().catch(e => console.log(pl.nom, 'clic impossible', e.message.slice(0, 120))); await p.waitForTimeout(1500); }
      if (pl.apresClic) { await p.locator(pl.apresClic).first().waitFor({ state: 'visible', timeout: 30000 }).catch(() => console.log(pl.nom, 'après clic absent')); }
      await p.waitForTimeout(2500);
    }
    if (pl.flou) { await p.addStyleTag({ content: pl.flou.join(',') + '{filter:blur(6px)!important}' }); }
    if (pl.defiler) { await p.locator(pl.defiler).first().evaluate(el => el.scrollIntoView({ block: 'center' })).catch(() => console.log(pl.nom, 'rien à défiler')); }
    if (pl.defilerTexte) { await p.locator(pl.defilerTexte[0], { hasText: pl.defilerTexte[1] }).first().evaluate(el => el.scrollIntoView({ block: 'start' })).catch(() => console.log(pl.nom, 'rien à défiler')); }
    for (const s of pl.cibles) { try { const l = p.locator(s).first(); await l.waitFor({ state: 'visible', timeout: 15000 }); await l.evaluate(el => { el.style.outline = '4px solid #8D1D2C'; el.style.outlineOffset = '5px'; el.style.borderRadius = el.style.borderRadius || '10px'; }); } catch (e) { console.log(pl.nom, 'absent', s); } }
    await p.screenshot({ path: path.join(OUT, pl.nom + '.jpg'), type: 'jpeg', quality: 82 });
    const cible = pl.cibles[pl.cibles.length - 1];
    console.log('ok', pl.nom, (await p.locator(cible).first().innerText().catch(() => '')).slice(0, 1500).replace(/\s+/g, ' '));
    await p.close();
  }
  await b.close();
})();
