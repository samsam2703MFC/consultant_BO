/* Le lien « Comptoir » dans le dashboard du magasin (28/12/2026) : avant / après. MAQUETTE, rien du code n'est changé.
 * Le vrai dashboard (site assemblé) et la vraie page /comptoir/, l'API simulée des vidéos (panel/tools/videos/mock.js,
 * jeudi 19/11/2026 à 15:40). « Après » : dashboard.js est modifié EN MÉMOIRE, au passage (PROPOSE ci-dessous), jamais sur
 * le disque. Données et photo FICTIVES (la photo est un dessin). Aucune requête ne sort de la machine.
 *   node panel/docs/maquettes/lien-comptoir/capturer.cjs */
'use strict';
const { chromium, devices } = require('playwright');
const { spawn, execFileSync } = require('child_process');
const path = require('path'), fs = require('fs'), os = require('os');
const ICI = __dirname, DEPOT = path.resolve(ICI, '../../../..');
const { DEMO, installer, nouveauContexte } = require(path.join(DEPOT, 'panel/tools/videos/mock.js'));
const PORT = +(process.env.FILM_PORT || 8117), SITE = 'http://127.0.0.1:' + PORT;

/* --- Le changement proposé : [ce qu'on cherche, ce qu'on met, combien de fois il doit s'y trouver] --- */
const PROPOSE = [
  // La vue existe (?vue=comptoir), sans date ni flèches dans la barre.
  ["'redevances', 'reglages'].includes(q.get('vue'))", "'redevances', 'reglages', 'comptoir'].includes(q.get('vue'))", 1],
  ["'assistance', 'reglages']", "'assistance', 'reglages', 'comptoir']", null],
  ["    if (S.vue === 'commandes') { rendre(); if (force", "    if (S.vue === 'comptoir') { rendre(); return; }\n    if (S.vue === 'commandes') { rendre(); if (force", 1],
  // Le rail : l'entrée après Production, seulement si le magasin a une caméra ; son nombre : les alertes sans réponse.
  ["['production', 'Production', 'four'], ['taches'", "['production', 'Production', 'four'], ['comptoir', 'Comptoir', 'camera'], ['taches'", 1],
  ["    four: 'M3 4h18v16H3z", "    camera: 'M6.5 4L20 8.5l-2 6L4.5 10zM18.8 12l2.7.9M8.5 11.4L7 16.5H2.5M2.5 13v7',\n    four: 'M3 4h18v16H3z", 1],
  ["  function railGroupe([g, L], i, actif) {", `  function camEtat() {
    const k = 'cam|' + S.shop;
    if (!S.aux[k] && !S.err[k]) { lireAux(k, '/dashboard/comptoir/etat?shop=' + encodeURIComponent(S.shop)); }
    const d = S.aux[k]; return d && Array.isArray(d.bacs) && d.bacs.length ? d.bacs : null;
  }
  // Une caméra muette depuis 15 minutes (quantite null) n'alerte plus : la règle de la conception.
  const camAlertes = () => (camEtat() || []).filter(b => b.quantite !== null).reduce((t, b) => t.concat(b.alertes), []);
  const camVoit = e => e[0] !== 'comptoir' || !!camEtat();
  function railGroupe([g, tous], i, actif) {
    const L = tous.filter(camVoit);`, 1],
  ["    if (v === 'offres' && S.ofN)", "    if (v === 'comptoir') { const n = camAlertes().length; return n ? [n, n, 'Alertes du comptoir sans réponse'] : null; }\n    if (v === 'offres' && S.ofN)", 1],
  ["    if (S.vue === 'commandes') { h += '<div id=\"db-commandes\"></div>'", "    if (S.vue === 'comptoir') { h += '<div id=\"db-comptoir\"></div>'; $.innerHTML = h; brancher(); camMonter('db-comptoir'); return; }\n    if (S.vue === 'commandes') { h += '<div id=\"db-commandes\"></div>'", 1],
  // Dans la maquette, la page existante est posée dans un cadre ; dans le code, ce sera un module (LISEZMOI.md).
  ["  function pcoMonter(id) {", `  function camMonter(id) {
    const p = document.getElementById(id); if (!p) { return; }
    p.innerHTML = '<iframe title="Comptoir" src="../comptoir/?shop=' + encodeURIComponent(S.shop) + '" style="display:block;width:100%;height:760px;border:0;background:transparent"></iframe>';
  }
  function pcoMonter(id) {`, 1],
  // Le téléphone : une ligne du feuillet « Plus », le mot à droite quand il y a quelque chose à faire.
  ["'webshop, comptoir, bureau'], ['tournees'", "'webshop, comptoir, bureau'], ['comptoir', 'Comptoir', 'camera', 'ce que voit la caméra'], ['tournees'", 1],
  ["${L.map(ent).join('')}`).join('')\n      + '<p class=\"mbp-pied\">", "${L.filter(camVoit).map(ent).join('')}`).join('')\n      + '<p class=\"mbp-pied\">", 1],
  ["    const n = c => c ? c[0] : 0;\n    if (v === 'commandes'", "    const n = c => c ? c[0] : 0;\n    if (v === 'comptoir') { const L = camAlertes(), a = L[0], ton = L.some(x => x.sorte === 'cuisson') ? 'ko' : 'at'; return !a ? null : L.length > 1 ? [L.length + ' alertes', ton] : [a.sorte === 'cuisson' ? 'enfourner ' + a.quantite : a.sorte === 'recompte' ? 'à recompter' : 'à revoir', ton]; }\n    if (v === 'commandes'", 1],
  ["'produits', 'boutique', 'redevances'].includes(S.vue)) { S.vue = 'jour'", "'produits', 'boutique', 'redevances', 'comptoir'].includes(S.vue)) { S.vue = 'jour'", 1],
  ["['produits', 'boutique', 'redevances'].includes(S.vue)) {\n        const lec", "['produits', 'boutique', 'redevances', 'comptoir'].includes(S.vue)) {\n        const lec", 1],
  ["sous: S.vue === 'coffre' ? 'Mon coffre-fort'", "sous: S.vue === 'comptoir' ? 'Comptoir' : S.vue === 'coffre' ? 'Mon coffre-fort'", 1],
  ["        if (S.vue === 'formation') { fcMonter('db-mod-mob'); }", "        if (S.vue === 'comptoir') { camMonter('db-mod-mob'); } else if (S.vue === 'formation') { fcMonter('db-mod-mob'); }", 1],
  // Au téléphone, l'état se lit avec la page, pour que « Plus » soit juste dès qu'on l'ouvre.
  ["  function mbOnglets() {\n", "  function mbOnglets() {\n    camEtat();\n", 1],
  // Sans caméra, la page ne se trouve pas non plus par « Aller à une page… » (filtré à la recherche : l'index est gardé).
  ["    return L.map((r, k) => {\n      const m = rqMot(r.lib, n);", "    return L.filter(r => camVoit([r.vue])).map((r, k) => {\n      const m = rqMot(r.lib, n);", 1],
  // Entre 561 et 1 023 px, sans rail : l'onglet dans la rangée du haut, et pas de bouton « Aujourd'hui ».
  ["      ${S.vue !== 'promos' && S.vue !== 'assistant' && S.vue !== 'offres'", "      ${S.vue !== 'comptoir' && S.vue !== 'promos' && S.vue !== 'assistant' && S.vue !== 'offres'", 1],
  ["['production', 'Production'], ['tournees', 'Tournées'], ['sites'", "['production', 'Production'], ...(camEtat() ? [['comptoir', 'Comptoir']] : []), ['tournees', 'Tournées'], ['sites'", 1],
];
function propose(js) {
  for (const [a, b, n] of PROPOSE) {
    const vu = js.split(a).length - 1;
    if (!vu || (n !== null && vu !== n)) { throw new Error('dashboard.js a changé, à revoir : « ' + a.slice(0, 70) + ' » ×' + vu); }
    js = js.split(a).join(b);
  }
  new Function(js); // se lit encore
  return js;
}

/* --- Le comptoir, fictif --- */
const CROISSANT = (x, y, r) => `<g transform="translate(${x} ${y}) rotate(${r})"><path d="M-58 20C-56-22-24-40 0-40S56-22 58 20C44 8 26 4 0 4S-44 8-58 20Z" fill="#c98742" stroke="#8e5523" stroke-width="3"/><path d="M-34-8C-28-20-22-27-14-32M-10 3C-10-14-8-28-3-39M14 3C14-14 12-28 8-39M36-6C32-18 26-26 18-32" fill="none" stroke="#8e5523" stroke-width="3" stroke-linecap="round"/></g>`;
const PHOTO = `<svg xmlns="http://www.w3.org/2000/svg" width="800" height="600"><rect width="800" height="600" fill="#e9e1d6"/><rect x="60" y="50" width="680" height="500" rx="14" fill="#cfc6ba"/><rect x="82" y="72" width="636" height="456" rx="8" fill="#f6f1ea"/>${[[190, 170, -6], [345, 165, 4], [505, 172, -3], [200, 300, 5], [360, 305, -8], [610, 300, 6]].map(c => CROISSANT(...c)).join('')}</svg>`;
const bac = alerte => ({ id: 1, nom: 'Croissants', produit: 1610006, quantite: alerte ? 6 : 18, comptageLe: '15:35', photoLe: '15:35', reserve: 0, attendu: alerte ? 7 : 18, visuel: 'conforme', raison: null, photo: 41, photoHeure: '15:35',
  manqueVers: alerte ? '16:30' : null, enfourner: alerte ? 20 : 0, tropTard: false, recompter: false, alertesActives: true, fournees: [],
  alertes: alerte ? [{ id: 7, sorte: 'cuisson', heure: '15:35', texte: 'Croissants : il en reste 6, enfourner 20.', quantite: 20 }] : [], jour: [['15:25', 9], ['15:30', 7], ['15:35', 6]] });

async function serveur() {
  const site = fs.mkdtempSync(path.join(os.tmpdir(), 'lc-site-'));
  execFileSync('php', [path.join(DEPOT, 'shared/bin/assembler_public.php'), site], { stdio: 'ignore' });
  const php = spawn('php', ['-S', '127.0.0.1:' + PORT, '-t', site], { stdio: 'ignore' });
  for (let i = 0; i < 60; i++) { try { if ((await fetch(SITE + '/dashboard/index.html')).ok) { return { php, site }; } } catch (e) { /* pas encore */ } await new Promise(r => setTimeout(r, 250)); }
  php.kill(); throw new Error('serveur local muet sur ' + PORT);
}
let KO = 0;
const verifie = (nom, c, d) => { console.log((c ? '  ok  ' : '  KO  ') + nom + (c ? '' : ' — ' + d)); if (!c) { KO++; } };

(async () => {
  const js = propose(fs.readFileSync(path.join(DEPOT, 'panel/public/dashboard/dashboard.js'), 'utf8'));
  const { php, site } = await serveur();
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const erreurs = [];
  try {
    const TEL = { ...devices['iPhone 13'] }; delete TEL.defaultBrowserType;
    /** cas : apres (le code proposé) ; bacs (null : magasin sans caméra) */
    const page = async (tel, apres, bacs, largeur) => {
      const { ctx } = await nouveauContexte(b, tel ? { ctx: TEL, viewport: TEL.viewport, dsf: TEL.deviceScaleFactor } : { viewport: { width: largeur || 1440, height: 900 }, dsf: 2 });
      if (apres) { await ctx.route('**/dashboard/dashboard.js*', r => r.fulfill({ contentType: 'application/javascript; charset=utf-8', body: js })); }
      await ctx.route('**/dashboard/comptoir/etat**', r => r.fulfill({ json: { shop: +DEMO.shop, maintenant: '15:40', bacs: bacs || [] } }));
      await ctx.route('**/dashboard/comptoir/photo**', r => r.fulfill({ contentType: 'image/svg+xml', body: PHOTO }));
      const p = await ctx.newPage(); p.on('pageerror', e => erreurs.push(e.message)); return p;
    };
    const ouvrir = async (p, vue) => {
      await p.goto(SITE + '/dashboard/?shop=' + DEMO.shop + (vue ? '&vue=' + vue : ''), { waitUntil: 'networkidle' });
      await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(1500);
      await p.evaluate(() => document.querySelectorAll('[data-tu="tard"]').forEach(x => { const a = x.closest('.tu-a') || x.parentElement.parentElement; a.remove(); }));
      // La page est déjà nommée par la barre : ni second titre, ni marge du haut.
      for (const f of p.frames().slice(1)) { await f.addStyleTag({ content: '.ct{max-width:none;padding:0 0 24px}.ct h1{display:none}html,body{background:transparent}' }).catch(() => null); }
      await p.waitForTimeout(300);
    };
    const cap = (p, nom) => p.screenshot({ path: path.join(ICI, nom + '.png') });
    const rail = p => p.$eval('#db-rail .sidebar__item[data-vue="ops"]', o => [...o.closest('.sidebar__group').querySelectorAll('.sidebar__item')].map(e => e.innerText.replace(/\s+/g, ' ').trim()));

    const plus = async p => { await p.click('[data-mbplus]'); await p.waitForTimeout(900); };
    const EN = [bac(true)]; let r0, r1, r2;
    await Promise.all([
      (async () => { const p = await page(false, false, EN); await ouvrir(p); await cap(p, 'ordi-avant'); r0 = await rail(p); })(),
      (async () => {
        const p = await page(false, true, EN); await ouvrir(p); await cap(p, 'ordi-apres'); r1 = await rail(p);
        await p.click('#db-rail [data-vue="comptoir"]'); await p.waitForTimeout(800);
        verifie('un clic ouvre la page dans le dashboard', /vue=comptoir/.test(p.url()) && !!(await p.$('#db-comptoir iframe')) && !!(await p.$('#db-rail [data-vue="comptoir"].is-active')), p.url());
        await ouvrir(p, 'comptoir'); await cap(p, 'ordi-page');
      })(),
      (async () => {
        const p = await page(false, true, null); await ouvrir(p); r2 = await rail(p);
        await p.fill('#db-rq', 'comptoir'); await p.waitForTimeout(300); verifie('sans caméra, la recherche ne la trouve pas', !/^Comptoir/m.test(await p.innerText('.db-rq-res')), 'trouvée');
      })(),
      (async () => {
        const p = await page(false, true, EN); await ouvrir(p); await p.fill('#db-rq', 'comptoir'); await p.waitForTimeout(300);
        verifie('avec caméra, la recherche la trouve', /^Comptoir/m.test(await p.innerText('.db-rq-res')), 'absente');
      })(),
      (async () => { const p = await page(false, true, [{ ...bac(true), quantite: null }]); await ouvrir(p); const r = await rail(p); verifie('caméra muette, pas de nombre', r[3] === 'Comptoir', JSON.stringify(r)); })(),
      (async () => {
        const p = await page(true, true, [bac(true), { ...bac(true), id: 2, nom: 'Pains au chocolat' }]); await ouvrir(p); await plus(p);
        const t = await p.innerText('[data-mbpv="comptoir"]'); verifie('au téléphone, plusieurs alertes : leur nombre', /2 alertes/.test(t), t);
      })(),
      (async () => { const p = await page(false, true, [bac(false)]); await ouvrir(p); const r = await rail(p); verifie('sans alerte, pas de nombre', r[3] === 'Comptoir', JSON.stringify(r)); })(),
      (async () => {
        const p = await page(false, true, EN, 768); await ouvrir(p, 'comptoir'); await cap(p, 'tablette-page');
        verifie('sur tablette, un onglet, pas de date', /Comptoir/.test(await p.innerText('.db-ong')) && !(await p.$('.db-nav [data-auj]')), 'absent, ou « Aujourd’hui »');
      })(),
      (async () => { const p = await page(true, false, EN); await ouvrir(p); await plus(p); await cap(p, 'tel-avant'); })(),
      (async () => {
        const p = await page(true, true, EN); await ouvrir(p); await plus(p); await cap(p, 'tel-apres');
        const mot = await p.innerText('[data-mbpv="comptoir"]', { timeout: 3000 }).catch(() => 'absent'); verifie('au téléphone, « enfourner 20 » dans « Plus »', /enfourner 20/.test(mot), mot);
        await p.click('[data-mbpv="comptoir"]', { timeout: 3000 }); await p.waitForTimeout(500); await ouvrir(p, 'comptoir'); await cap(p, 'tel-page');
        verifie('la page tient dans l’écran', await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'elle déborde');
      })(),
      (async () => { const p = await page(true, true, null); await ouvrir(p); await plus(p); verifie('au téléphone sans caméra, pas de ligne', !(await p.$('[data-mbpv="comptoir"]')), 'elle y est'); })(),
    ]);
    verifie('le rail gagne une entrée, avec son nombre', r1.length === r0.length + 1 && /^Comptoir ?1$/.test(r1[3]), JSON.stringify(r1));
    verifie('sans caméra, le rail ne change pas', JSON.stringify(r2) === JSON.stringify(r0), JSON.stringify(r2));
    verifie('aucune erreur de page', !erreurs.length, erreurs.join(' | '));

    // Les planches
    const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(ICI, f + '.png')).toString('base64');
    const planche = async (nom, larg, cases) => {
      const q = await (await b.newContext({ viewport: { width: larg, height: 900 } })).newPage();
      await q.setContent(`<body style="margin:0;background:#EDE7DE;font-family:system-ui;padding:28px;box-sizing:border-box"><div style="display:grid;grid-template-columns:repeat(${cases.length},1fr);gap:28px;align-items:start">${cases.map(([t, f]) => `<div><div style="font-size:26px;color:#1c1a17;margin:0 0 12px">${t}</div><img src="${img(f)}" style="display:block;width:100%;border-radius:10px;border:1px solid #e6e0d8"></div>`).join('')}</div></body>`);
      await q.waitForTimeout(400); await q.screenshot({ path: path.join(ICI, nom + '.png'), fullPage: true });
    };
    await planche('1-ordinateur-avant-apres', 2600, [['Avant', 'ordi-avant'], ['Après', 'ordi-apres']]);
    await planche('2-ordinateur-page', 1500, [['Après · un clic sur Comptoir', 'ordi-page']]);
    await planche('3-telephone-avant-apres', 1500, [['Avant', 'tel-avant'], ['Après', 'tel-apres'], ['Après · un clic sur Comptoir', 'tel-page']]);
  } finally { await b.close(); php.kill(); fs.rmSync(site, { recursive: true, force: true }); }
  console.log(KO ? KO + ' KO' : 'tout est bon'); process.exit(KO ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
