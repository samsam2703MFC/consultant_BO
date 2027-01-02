// Capture le panneau « Créer un mini-film » de la régie, dans un état donné.
//
//   node capturer-panneau.mjs <port> <sortie.png> <etat>
//   etat : ferme | encours | pret | refus
//
// Le panneau est ouvert par sa VRAIE porte (`filmEditorCard`, tiroir ouvert) :
// la base de démonstration n'a pas de magasin, donc l'assistant de campagne ne
// passe pas son étape « Où » et on ne peut pas l'atteindre par les clics.
// Rien n'est simulé : le composant, le CSS et les réponses sont ceux du dépôt.
// Playwright : celui du conteneur par défaut, PW_DIR pour un autre.
const pw = (await import(process.env.PW_DIR || 'playwright')).default;
const { chromium } = pw;
const [port, sortie, etat] = process.argv.slice(2);

const b = await chromium.launch();
const p = await b.newPage({ viewport: { width: 1180, height: 1500 }, deviceScaleFactor: 2 });
p.on('pageerror', (e) => console.log('[pageerror]', String(e).slice(0, 200)));
await p.goto(`http://127.0.0.1:${port}/signage/`, { waitUntil: 'domcontentloaded' });
await p.waitForTimeout(1500);
if (await p.locator('input[type=password]').count()) {
  await p.locator('input').nth(0).fill('admin');
  await p.locator('input[type=password]').fill('signage');
  await p.keyboard.press('Enter');
  await p.waitForTimeout(2500);
}

const infos = await p.evaluate(async (etat) => {
  const { render } = await import('/signage/js/vendor/preact-htm.js');
  const fe = await import('/signage/js/film-editor.js');
  const { tr } = await import('/signage/js/i18n.js');
  const T = (k, v) => tr('fr', k, v);
  const cw = { scenes: [{ id: 's1', dur: 5, bg: '#F5EFE4', layers: [] }], sceneIdx: 0, layerId: '', drawer: { open: true, tab: 'minifilms' } };
  const app = { state: { mediaLib: [], cw }, setState(x) { Object.assign(this.state, typeof x === 'function' ? x(this.state) : x); rendre(); } };
  const M = { cw, T, lang: 'fr', selProds: [], d: { products: [] }, storesChosen: [], prodById: new Map(), soldIn: () => true, priceIn: () => 0 };
  const hote = document.createElement('div');
  document.body.innerHTML = ''; document.body.appendChild(hote);
  const setCw = (a, patch) => { Object.assign(cw, patch); rendre(); };
  const rendre = () => render(fe.filmEditorCard(app, M, setCw, { back() {}, next() {}, backLabel: '', nextLabel: '', canNext: false }), hote);
  rendre();
  await new Promise((r) => setTimeout(r, 600));
  const clic = (re) => { const x = [...document.querySelectorAll('button')].find((y) => re.test(y.textContent.trim())); if (x) x.click(); return !!x; };
  clic(/Cr.er un mini-film/);
  await new Promise((r) => setTimeout(r, 1800));
  // Les mêmes choix partout, pour que l'avant et l'après se comparent.
  clic(/^Vapeur chaude$/); await new Promise((r) => setTimeout(r, 900));
  clic(/^Abricot$/); await new Promise((r) => setTimeout(r, 900));
  if (etat !== 'ferme') {
    clic(/^Générer le mini-film/);
    if (etat === 'encours') { await new Promise((r) => setTimeout(r, 1800)); }
    else {
      for (let i = 0; i < 90; i++) {
        if (document.querySelector('.fe-mf__rd video') || /cw-note--err/.test(document.querySelector('.fe-mf__rd')?.innerHTML || '')) break;
        await new Promise((r) => setTimeout(r, 1000));
      }
      await new Promise((r) => setTimeout(r, 1200));
    }
  }
  // Le tiroir seul : c'est lui, la maquette.
  const dr = document.querySelector('.fe-dr');
  if (dr) { dr.style.position = 'static'; dr.style.width = '760px'; dr.style.maxHeight = 'none'; dr.style.height = 'auto'; dr.style.margin = '0'; document.body.innerHTML = ''; document.body.appendChild(dr); }
  document.body.style.cssText = 'margin:0;padding:0;background:#fff';
  const pan = document.querySelector('.fe-dr__b, .fe-dr') ;
  if (pan) { pan.style.maxHeight = 'none'; pan.style.overflow = 'visible'; }
  for (const e of document.querySelectorAll('.fe-dr *')) { if (getComputedStyle(e).overflowY === 'auto' || getComputedStyle(e).overflowY === 'scroll') { e.style.overflow = 'visible'; e.style.maxHeight = 'none'; } }
  await new Promise((r) => setTimeout(r, 400));
  return { hauteur: document.body.scrollHeight, texte: document.body.innerText.replace(/\n+/g, ' · ').slice(0, 260) };
}, etat);
console.log(etat, '→', infos.hauteur, 'px ·', infos.texte.slice(0, 150));
await p.setViewportSize({ width: 1180, height: Math.min(2400, Math.max(600, infos.hauteur + 20)) });
await p.waitForTimeout(500);
await p.locator('.fe-dr').screenshot({ path: sortie });
await b.close();
