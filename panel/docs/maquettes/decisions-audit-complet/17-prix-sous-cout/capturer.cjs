/* Décision 17 de l'audit complet du 05/12/2026 (part 5, reste d'A2) : un prix écrit sous le coût de la recette. Deux écrans
 * écrivent un prix, par le même écrivain (pxpEcrire, panel/src/prix_produit.php) et le même aperçu : Vendre › Produits ›
 * Tarifs, et la fiche produit (Recette & marge, « Adapter mon prix de vente »). Aujourd'hui l'aperçu ne dit rien d'un prix
 * sous le coût. Proposé : « marge négative : −X € par pièce » en bordeaux, et « Confirmer ce prix » éteint tant qu'une
 * case « Je vends ce produit à perte » n'est pas cochée.
 * Captures au banc, TF Buddy simulé (produits_sim.php). RIEN N'EST ÉCRIT : le script s'arrête à l'aperçu.
 *  - Tarifs : le banc seul. Le produit, son prix et son coût sont ceux du jeu du banc (produits-gosselies.json).
 *  - La fiche produit : le banc ne sert pas ses lectures (Développement, ventes, recette) ; elles sont répondues par des
 *    données FICTIVES (les faux du dossier panel/tools/videos/mocks, mis au prix et au coût du produit du banc). L'aperçu
 *    du prix (POST /analyse/produits/prix) part, lui, au banc : c'est la vraie phrase du serveur.
 *  - L'après : la réponse de l'aperçu est complétée par Playwright du champ `perte` que le serveur rendrait (calculé ici
 *    avec la règle proposée, sur le coût que le banc donne), et produits.js / dashboard.js sont servis à la page avec la
 *    règle d'écran (remplacements ci-dessous). Le code du dépôt n'est pas touché.
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 \
 *     ALL_PROXY=http://127.0.0.1:9 php -S 127.0.0.1:8750 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   BANC=http://127.0.0.1:8750 node panel/docs/maquettes/decisions-audit-complet/17-prix-sous-cout/capturer.cjs
 * (depuis la racine du dépôt). Images : avant.png, apres.png (Tarifs), avant-fiche.png, apres-fiche.png, planche.png.
 * ETAPE=code (05/12/2026, la décision est codée) : le code du dépôt tel quel, au banc, sans remplacement ni champ ajouté —
 * `perte` et sa phrase viennent du serveur (pxpPlanTtc). Mêmes cadrages : code.png (Tarifs), code-fiche.png (la fiche) ; la
 * fiche y est ouverte SANS Entrée (un prix tapé puis un clic direct sur « Adapter mon prix de vente » : le « vu en passant »
 * corrigé). Les images avant / après et la planche ne sont pas refaites. Toujours aucune écriture. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, RACINE = path.resolve(__dirname, '../../../../..'), BASE = process.env.BANC || 'http://127.0.0.1:8750';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const M = '.pdt-module', r2 = v => Math.round(v * 100) / 100;
const CODE = process.env.ETAPE === 'code';
const PID = 1300003, NOM = 'Baguette Tradition', TTC_TAPE = '1,40', HT_TAPE = '1,32';   // 2,50 € en caisse, coût 1,51 € TTC

/** La règle proposée (le serveur) : la perte hors TVA par pièce écrite, si le coût de la recette est complet ; sinon null. */
function perteDe(plan, produit) {
  if (!plan || plan.erreur || plan.ecrit == null || !produit || produit.coutEtat !== 'complet' || !(produit.cout > 0) || plan.tva == null) { return null; }
  const v = r2((produit.cout - plan.ecrit / (plan.part || 1)) / (1 + plan.tva / 100));
  return v >= 0.01 ? v : null;
}

/** La règle d'écran dans Tarifs (produits.js servi à la page). */
function proposerTarifs(js) {
  const R = [
    ['const A = e.apercu, pret = A.ok && A.magasin;', 'const A = e.apercu, pret = A.ok && A.magasin, perte = A.ok && A.perte > 0 ? A.perte : null;'],
    ["${A.ok && !A.magasin ? ` <span class=\"cai-att\">${esc(A.compte || '')}</span>` : ''}</span>\n      <span class=\"cai-btns\">${pret ? `<button type=\"button\" class=\"btn btn--sm btn--primary${st.busy ? ' is-busy' : ''}\" data-act=\"prix-confirmer\"${st.busy ? ' disabled' : ''}>Confirmer ce prix</button>` : ''}",
      "${A.ok && !A.magasin ? ` <span class=\"cai-att\">${esc(A.compte || '')}</span>` : ''}${perte ? `<span class=\"pdt-perte\"><span class=\"cai-ko\">marge négative : −${fE(perte).replace(/ /g, '\\u00a0')} par ${e.type === 'portion' ? 'portion' : 'pièce'}</span>${pret ? `<label class=\"cai-case\"><input type=\"checkbox\" data-champ=\"tperte\"${e.aPerte ? ' checked' : ''}> Je vends ${e.type === 'portion' ? 'cette portion' : 'ce produit'} à perte</label>` : ''}</span>` : ''}</span>\n"
      + "      <span class=\"cai-btns\">${pret ? `<button type=\"button\" class=\"btn btn--sm btn--primary${st.busy ? ' is-busy' : ''}\" data-act=\"prix-confirmer\"${st.busy || (perte && !e.aPerte) ? ' disabled' : ''}>Confirmer ce prix</button>` : ''}"],
    // la case : cochée, « Confirmer ce prix » s'allume ; l'écriture porte la confirmation (sans elle, le serveur répond 409)
    ["      case 'sconf': if (st.s.edit) { st.s.edit.conf = t.checked; rendre(); } break;",
      "      case 'tperte': if (st.t.edit) { st.t.edit.aPerte = t.checked; rendre(); } break;\n      case 'sconf': if (st.s.edit) { st.s.edit.conf = t.checked; rendre(); } break;"],
    ["ecrire(e.type === 'portion' ? 'portion' : 'prix', corpsPrix(e), d =>", "ecrire(e.type === 'portion' ? 'portion' : 'prix', Object.assign(corpsPrix(e), e.aPerte ? { aPerte: 1 } : {}), d =>"],
  ];
  for (const [a, b] of R) { if (js.split(a).length !== 2) { throw new Error('produits.js a changé, remplacement introuvable : ' + a.slice(0, 70)); } js = js.replace(a, () => b); }
  return js;
}
/** La même règle dans la fiche produit (dashboard.js servi à la page). */
function proposerFiche(js) {
  const R = [
    ["    return `<div class=\"fi-radapt conf\"><span>${esc(p.texte || '')}${p.magasin === false ? ` <span class=\"cai-att\">${esc(p.compte || '')}</span>` : ''}</span>\n"
      + "      <span class=\"b\">${p.magasin === false ? connecter : '<button type=\"button\" class=\"db-btn prim\" data-fadapt=\"confirmer\">Confirmer ce prix</button>'}<button type=\"button\" class=\"db-btn\" data-fadapt=\"annuler\">Annuler</button></span></div>`;",
      "    const perte = p.perte > 0 ? p.perte : null;\n"
      + "    return `<div class=\"fi-radapt conf\"><span>${esc(p.texte || '')}${p.magasin === false ? ` <span class=\"cai-att\">${esc(p.compte || '')}</span>` : ''}${perte ? `<span class=\"fi-perte\"><span class=\"ko\">marge négative : −${fPt(perte).replace(/ /g, '\\u00a0')} par pièce</span>${p.magasin === false ? '' : `<label class=\"cai-case\"><input type=\"checkbox\" data-fperte=\"1\"${A.aPerte ? ' checked' : ''}> Je vends ce produit à perte</label>`}</span>` : ''}</span>\n"
      + "      <span class=\"b\">${p.magasin === false ? connecter : `<button type=\"button\" class=\"db-btn prim\" data-fadapt=\"confirmer\"${perte && !A.aPerte ? ' disabled' : ''}>Confirmer ce prix</button>`}<button type=\"button\" class=\"db-btn\" data-fadapt=\"annuler\">Annuler</button></span></div>`;"],
    ["    box.querySelectorAll('[data-fadapt]').forEach(b => b.addEventListener('click', () => ficheAdapterAgir(b.dataset.fadapt)));",
      "    box.querySelectorAll('[data-fadapt]').forEach(b => b.addEventListener('click', () => ficheAdapterAgir(b.dataset.fadapt)));\n"
      + "    box.querySelectorAll('[data-fperte]').forEach(b => b.addEventListener('change', () => { if (S.fiche && S.fiche.adapt) { S.fiche.adapt.aPerte = b.checked; ficheRendre(); } }));"],
    ["    const confirmer = quoi === 'confirmer';\n", "    const confirmer = quoi === 'confirmer', aPerte = !!(F.adapt && F.adapt.aPerte);\n"],
    ["Object.assign({ shop: S.shop, pid: pid, prixHt: sim }, confirmer ? {} : { apercu: true })", "Object.assign({ shop: S.shop, pid: pid, prixHt: sim }, confirmer ? (aPerte ? { aPerte: true } : {}) : { apercu: true })"],
  ];
  for (const [a, b] of R) { if (js.split(a).length !== 2) { throw new Error('dashboard.js a changé, remplacement introuvable : ' + a.slice(0, 70)); } js = js.replace(a, () => b); }
  return js;
}
// Sous la phrase, une ligne : la marge négative en bordeaux (« à traiter » : .cai-ko dans Tarifs, --stop dans la fiche) et
// sa case ; les boutons ne bougent pas. Aucune couleur neuve.
const CSS_PROPOSE = '.pdt .pdt-apercu .pdt-perte,.fi-radapt .fi-perte{display:flex;align-items:center;gap:16px;margin-top:4px}.fi-radapt .fi-perte .ko{color:var(--stop)}'
  + '.fi-radapt .cai-case{font-size:12.5px}';

/** Les lectures de la fiche que le banc ne sert pas : FICTIVES, au prix et au coût du produit du banc. */
function fictifs(P) {
  const DEV = require(path.join(RACINE, 'panel/tools/videos/mocks/11_produits.js')), FI = require(path.join(RACINE, 'panel/tools/videos/mocks/lib/fiche.js'));
  const DEMO = 108, tva = 1 + P.tva / 100, coutHt = P.cout / tva;   // 108 : la « Baguette tradition » fictive du magasin de démo
  return [
    [/^\/analyse\/developpement\/magasin$/, () => { const R = DEV('GET', '/analyse/developpement/magasin', new URLSearchParams(), null); R.shop = 3; R.magasin = 'Magasin 3';
      const p = R.produits.find(x => x.id === DEMO), k = P.prix / p.prix; p.id = P.id; p.nom = P.nom; p.v = p.v.map(x => r2(x * k)); p.prix = P.prix; p.prixHt = r2(P.prix / tva); p.cout = Math.round(coutHt * 1000) / 1000;
      p.prixEncaisse = r2(p.prixEncaisse * k); p.evo.avant = r2(p.evo.avant * k); p.evo.apres = r2(p.evo.apres * k); p.marge = Math.round(1000 * (p.prixHt - p.cout) / p.prixHt) / 10; p.margeSemaine = r2(p.evo.qApres * (p.prixHt - p.cout)); return R; }],
    [/^\/analyse\/produits\/magasin$/, () => { const F = FI.fiche(DEMO, 1), k = P.prix / 1.5; F.pid = String(P.id); F.nom = P.nom;
      const s = o => { for (const c of ['p', 'brut', 'med', 'min', 'max', 'auMed']) { if (typeof o[c] === 'number') { o[c] = r2(o[c] * k); } } }; s(F.prix.magasin); s(F.prix.reseau); F.prix.magasins.forEach(s); return F; }],
    [/^\/analyse\/produits\/recette$/, () => { const R = FI.recette(DEMO), k = coutHt / R.lignes.reduce((a, l) => a + l.cout, 0); R.lignes.forEach(l => { l.cout = r2(l.cout * k); });
      R.total = r2(R.lignes.reduce((a, l) => a + l.cout, 0)); R.recette.nom = P.nom; R.cout.net = r2(coutHt); return R; }],
  ];
}

async function page(b, propose, P) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob|file):/.test(u) ? r.fallback() : r.abort(); });
  if (propose) {
    await ctx.route('**/dashboard/produits.js*', r => r.fulfill({ status: 200, contentType: 'application/javascript; charset=utf-8', body: proposerTarifs(fs.readFileSync(path.join(RACINE, 'panel/public/dashboard/produits.js'), 'utf8')) }));
    await ctx.route('**/dashboard/dashboard.js*', r => r.fulfill({ status: 200, contentType: 'application/javascript; charset=utf-8', body: proposerFiche(fs.readFileSync(path.join(RACINE, 'panel/public/dashboard/dashboard.js'), 'utf8')) }));
  }
  const F = P ? fictifs(P) : [], vu = { apercus: [], ecrits: [] };
  await ctx.route('**/api/cockpit/**', async r => {
    const q = r.request(), pa = new URL(q.url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    for (const [re, rep] of F) { if (q.method() === 'GET' && re.test(pa)) { return r.fulfill({ status: 200, json: rep() }); } }
    if (q.method() === 'POST' && /^\/(dashboard\/produits\/(prix|portion)|analyse\/produits\/prix)$/.test(pa)) {
      let c = {}; try { c = q.postDataJSON() || {}; } catch (e) { /* corps illisible */ }
      if (!c.apercu) { vu.ecrits.push(pa); return r.abort(); }           // garde-fou : le script n'écrit aucun prix
      const rep = await r.fetch(), plan = await rep.json();
      vu.apercus.push([pa, plan.texte || plan.error]);
      if (propose && P && (c.id === P.id || c.pid === P.id || +c.pid === P.id) && c.produit == null) { const v = perteDe(plan, P); if (v != null) { plan.perte = v; } }
      else if (propose && vu.produits && c.produit == null) { const v = perteDe(plan, vu.produits.find(x => x.id === +(c.id || c.pid))); if (v != null) { plan.perte = v; } }
      return r.fulfill({ status: rep.status(), json: plan });
    }
    if (q.method() !== 'GET') { vu.ecrits.push(pa); }
    return r.fallback();
  });
  const p = await ctx.newPage();
  p.vu = vu; p.err = []; p.on('pageerror', e => p.err.push(e.message));
  p.ouvrir = async q => { await p.goto(BASE + '/dashboard/index.html?' + q, { waitUntil: 'domcontentloaded' }); await p.waitForSelector('#db-rail', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' + (propose ? CSS_PROPOSE : '') }); await p.evaluate(() => document.fonts.ready); };
  p.lu = async () => { await p.waitForFunction(() => { const m = document.querySelector('.pdt-module'); return m && !/Lecture [^|]*dans TF Buddy…/.test(m.innerText) && !m.querySelector('.is-busy'); }, null, { timeout: 60000 }); await p.waitForTimeout(250); };
  return p;
}
/** Tarifs : un produit cherché, un prix tapé, « OK » : l'aperçu (rien n'est écrit). */
async function tarifs(p, nom, id, prix) {
  await p.fill(M + ' #pdt-tq', nom); await p.waitForTimeout(300);
  await p.click(`${M} [data-act="prix"][data-id="${id}"]`);
  await p.fill(M + ' #pdt-prix', prix);
  await p.click(M + ' [data-act="prix-ok"]'); await p.waitForSelector(M + ' .pdt-apercu', { timeout: 30000 }); await p.lu();
  return p.evaluate(() => { const a = document.querySelector('.pdt-module .pdt-apercu'), b = a.querySelector('[data-act="prix-confirmer"]'); return { texte: a.children[0].innerText.replace(/\s*\n\s*/g, ' | '), case: (a.querySelector('.cai-case') || {}).innerText || null, bouton: !b ? 'absent' : b.disabled ? 'éteint' : 'allumé' }; });
}
async function photoTarifs(p, nom) {
  const c = await p.evaluate(() => { const t = document.querySelector('.pdt-module table').closest('.cai-carte, .card, section, div').getBoundingClientRect(); return { x: t.x, y: t.y, w: t.width, h: t.height }; });
  await p.mouse.move(5, 5); await p.waitForTimeout(150);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: c.x - 10, y: c.y - 10, width: c.w + 20, height: c.h + 20 } }); console.log('✓', nom);
}
/** La fiche produit depuis Développement : sa catégorie, le produit, « Fiche complète », Recette & marge, le prix testé, l'aperçu. */
async function fiche(p, id, ht, sansEntree) {
  await p.click('.pd-ti[data-pdg="Pains"]', { timeout: 60000 }); await p.click(`#db-pd [data-pdp="${id}"]`); await p.click(`#db-pd [data-fprod="${id}"]`);
  await p.waitForSelector('.fi-modale [data-fong="3"]'); await p.waitForTimeout(900);
  await p.click('.fi-modale [data-fong="3"]'); await p.waitForSelector('.fi-modale [data-fsiminput]', { timeout: 30000 }); await p.waitForTimeout(500);
  await p.fill('.fi-modale [data-fsiminput]', ht);
  if (!sansEntree) { await p.press('.fi-modale [data-fsiminput]', 'Enter'); await p.waitForTimeout(500); }   // Entrée : le champ rend la main (voir NOTE.md, « vu en passant ») ; le code corrigé s'en passe
  await p.click('.fi-modale [data-fadapt="lire"]'); await p.waitForSelector('.fi-modale .fi-radapt.conf', { timeout: 30000 }); await p.waitForTimeout(400);
  return p.evaluate(() => { const a = document.querySelector('.fi-modale .fi-radapt'), b = a.querySelector('[data-fadapt="confirmer"]'); return { texte: a.children[0].innerText.replace(/\s*\n\s*/g, ' | '), case: (a.querySelector('.cai-case') || {}).innerText || null, bouton: !b ? 'absent' : b.disabled ? 'éteint' : 'allumé' }; });
}
/** La carte « Le coefficient » de la fiche : le prix testé, le verdict, l'aperçu (l'image s'arrête au bas de la carte). */
async function photoFiche(p, nom) {
  const c = await p.evaluate(() => { const s = document.querySelector('.fi-modale .fi-radapt').closest('section').getBoundingClientRect(); return { x: s.x, y: s.y, w: s.width, h: s.height }; });
  await p.mouse.move(5, 5); await p.waitForTimeout(150);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: c.x - 8, y: c.y - 8, width: c.w + 16, height: c.h + 16 } }); console.log('✓', nom);
}

/** La planche : des images titrées (titre, sous-titre), l'une sous l'autre (elles sont larges). */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${r.largeur}px}
    .r{display:flex;flex-direction:column;gap:14px;margin-bottom:30px} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px;max-width:${r.largeur}px}
    img{display:block;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}" style="width:${c.l || r.largeur}px"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)), height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

/** ETAPE=code : le code du dépôt, sans remplacement. Tarifs puis la fiche ; la case, les cas sans message ; aucune écriture. */
async function etapeCode(b, L, P, o) {
  const { erreurs, ecrits, dit, clos } = o;
  let p = await page(b, false, P); await p.ouvrir('shop=3&vue=produits&pr=tarifs'); await p.waitForSelector(M + ' [data-act="prix"]', { timeout: 60000 }); await p.lu();
  dit.code = await tarifs(p, NOM, PID, TTC_TAPE); await photoTarifs(p, 'code');
  dit.codeCouleur = await p.evaluate(() => { const k = document.querySelector('.pdt-module .pdt-perte .cai-ko'); return k ? getComputedStyle(k).color : null; });
  await p.check(M + ' [data-champ="tperte"]'); await p.waitForTimeout(200);
  dit.codeCochee = await p.evaluate(() => document.querySelector('.pdt-module [data-act="prix-confirmer"]').disabled ? 'éteint' : 'allumé');
  // Le prix retapé : l'aperçu tombe, et la case avec lui (elle confirme le prix écrit).
  await p.fill(M + ' #pdt-prix', '1,45'); await p.click(M + ' [data-act="prix-ok"]'); await p.waitForSelector(M + ' .pdt-apercu', { timeout: 30000 }); await p.lu();
  dit.codeRetape = await p.evaluate(() => { const a = document.querySelector('.pdt-module .pdt-apercu'), c = a.querySelector('[data-champ="tperte"]'), b2 = a.querySelector('[data-act="prix-confirmer"]');
    return { texte: a.children[0].innerText.replace(/\s*\n\s*/g, ' | '), case: c ? (c.checked ? 'cochée' : 'décochée') : 'aucune', bouton: b2.disabled ? 'éteint' : 'allumé' }; });
  await p.click(M + ' [data-act="prix-annuler"]');
  const cas = [];
  for (const [nom, id, prix] of [[NOM, PID, '1,60'], ['Lunch (', 5100003, '3,50'], [NOM, PID, '1,20']]) {
    const x = L.produits.find(y => y.id === id), r = await tarifs(p, nom, id, prix);
    cas.push(`${x.nom} (${x.prix} €, coût ${x.cout == null ? 'inconnu' : x.cout + ' € ' + x.coutEtat}) à ${prix} € → ${r.texte} · case : ${r.case || 'aucune'} · bouton ${r.bouton}`);
    await p.click(M + ' [data-act="prix-annuler"]');
  }
  // Une portion sous son coût : « par portion », « cette portion ».
  const tarte = L.produits.find(y => y.portions.some(q => q.cout > 0 && q.coutEtat === 'complet' && q.prix > 0 && q.cout > q.prix * 0.55));
  if (tarte) { const q = tarte.portions.find(q2 => q2.cout > 0 && q2.coutEtat === 'complet' && q2.cout > q2.prix * 0.55), prix = (Math.floor(q.cout * 20) / 20 - 0.1).toFixed(2).replace('.', ',');
    await p.fill(M + ' #pdt-tq', tarte.nom); await p.waitForTimeout(300); await p.click(`${M} [data-act="prix"][data-type="portion"][data-id="${q.id}"]`); await p.fill(M + ' #pdt-prix', prix);
    await p.click(M + ' [data-act="prix-ok"]'); await p.waitForSelector(M + ' .pdt-apercu', { timeout: 30000 }); await p.lu();
    cas.push(`portion ${tarte.nom} · ${q.nom} (${q.prix} €, coût ${q.cout} €) à ${prix} € → ` + await p.evaluate(() => document.querySelector('.pdt-module .pdt-apercu').children[0].innerText.replace(/\s*\n\s*/g, ' | ')));
    await p.click(M + ' [data-act="prix-annuler"]'); }
  else { cas.push('portion : aucune portion du banc n’a un coût au-dessus de 55 % de son prix (cas couvert par tests_prix_produit.php)'); }
  await clos(p);
  // La fiche produit : le prix tapé, puis un clic direct sur « Adapter mon prix de vente », sans Entrée.
  p = await page(b, false, P); await p.ouvrir('shop=3&vue=produits'); dit.codeFiche = await fiche(p, PID, HT_TAPE, true); await photoFiche(p, 'code-fiche');
  dit.codeFicheCouleur = await p.evaluate(() => { const k = document.querySelector('.fi-modale .fi-perte .ko'); return k ? getComputedStyle(k).color : null; });
  await p.check('.fi-modale [data-fperte]'); await p.waitForTimeout(300);
  dit.codeFicheCochee = await p.evaluate(() => document.querySelector('.fi-modale [data-fadapt="confirmer"]').disabled ? 'éteint' : 'allumé');
  await clos(p);
  console.log(JSON.stringify(dit, null, 1)); console.log(cas.join('\n'));
  console.log(ecrits.length ? 'ÉCRITURES : ' + ecrits.join(' ') : 'aucune écriture');
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
}

(async () => {
  await fetch(BASE + '/banc/produits-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const erreurs = [], ecrits = [], dit = {};
  const clos = async p => { erreurs.push(...p.err); ecrits.push(...p.vu.ecrits); await p.context().close(); };

  // Tarifs, aujourd'hui ; et le produit tel que le banc le donne (prix, TVA, coût TTC, état du coût).
  let p = await page(b, false); await p.ouvrir('shop=3&vue=produits&pr=tarifs'); await p.waitForSelector(M + ' [data-act="prix"]', { timeout: 60000 }); await p.lu();
  const L = await p.evaluate(async () => (await fetch('/api/cockpit/dashboard/produits/tarifs?shop=3', { headers: { 'X-TFB-Jeton': JSON.parse(localStorage.getItem('tfb-magasin:3')).acces } })).json());
  const P = L.produits.find(x => x.id === PID);
  if (!P || P.nom !== NOM) { throw new Error('le produit du banc a changé'); }
  if (CODE) { await clos(p); return etapeCode(b, L, P, { erreurs, ecrits, dit, clos }); }
  dit.avant = await tarifs(p, NOM, PID, TTC_TAPE); await photoTarifs(p, 'avant'); await clos(p);

  // Tarifs, proposé.
  p = await page(b, true, P); await p.ouvrir('shop=3&vue=produits&pr=tarifs'); await p.waitForSelector(M + ' [data-act="prix"]', { timeout: 60000 }); await p.lu();
  dit.apres = await tarifs(p, NOM, PID, TTC_TAPE); await photoTarifs(p, 'apres');
  // La case cochée allume « Confirmer ce prix » (on ne clique pas : rien n'est écrit).
  await p.check(M + ' [data-champ="tperte"]'); await p.waitForTimeout(200);
  dit.apresCochee = await p.evaluate(() => document.querySelector('.pdt-module [data-act="prix-confirmer"]').disabled ? 'éteint' : 'allumé');
  await p.click(M + ' [data-act="prix-annuler"]');
  // Les cas sans message : un prix au-dessus du coût ; un coût incomplet ; sous le plancher (refusé, comme aujourd'hui).
  p.vu.produits = L.produits; const cas = [];
  for (const [nom, id, prix] of [[NOM, PID, '1,60'], ['Lunch (', 5100003, '3,50'], [NOM, PID, '1,20']]) {
    const x = L.produits.find(y => y.id === id), r = await tarifs(p, nom, id, prix);
    cas.push(`${x.nom} (${x.prix} €, coût ${x.cout == null ? 'inconnu' : x.cout + ' € ' + x.coutEtat}) à ${prix} € → ${r.texte} · case : ${r.case || 'aucune'} · bouton ${r.bouton}`);
    await p.click(M + ' [data-act="prix-annuler"]');
  }
  await clos(p);

  // La fiche produit, aujourd'hui puis proposé.
  p = await page(b, false, P); await p.ouvrir('shop=3&vue=produits'); dit.avantFiche = await fiche(p, PID, HT_TAPE); await photoFiche(p, 'avant-fiche'); await clos(p);
  p = await page(b, true, P); await p.ouvrir('shop=3&vue=produits'); dit.apresFiche = await fiche(p, PID, HT_TAPE); await photoFiche(p, 'apres-fiche');
  await p.check('.fi-modale [data-fperte]'); await p.waitForTimeout(300);
  dit.apresFicheCochee = await p.evaluate(() => document.querySelector('.fi-modale [data-fadapt="confirmer"]').disabled ? 'éteint' : 'allumé');
  await clos(p);

  console.log(JSON.stringify(dit, null, 1)); console.log(cas.join('\n'));
  console.log('le produit du banc :', JSON.stringify({ id: P.id, nom: P.nom, prix: P.prix, max: P.max, cout: P.cout, coutEtat: P.coutEtat, tva: P.tva }),
    '· perte à 1,40 € :', perteDe({ ecrit: 1.4, part: 1, tva: P.tva, erreur: null }, P));

  await planche(b, {
    titre: '17 · Un prix écrit sous le coût de la recette (Tarifs, fiche produit)',
    question: 'Le plancher (moins de la moitié du prix en caisse : refusé) est gardé. Au-dessus du plancher mais sous le coût de la recette, l’aperçu ne dit rien aujourd’hui. Le même produit du banc des deux côtés : 2,50 € en caisse, coût 1,51 € TTC (1,42 € hors TVA), prix demandé 1,40 € TTC (1,32 € hors TVA). Rien n’est écrit.',
    largeur: 1166,
    lignes: [
      [{ t: 'Tarifs · aujourd’hui', s: '« OK » ouvre l’aperçu ; « Confirmer ce prix » écrit', f: 'avant.png' },
        { t: 'Tarifs · proposé', s: 'sous la phrase : « marge négative : −0,10 € par pièce » en bordeaux et sa case ; « Confirmer ce prix » reste éteint tant qu’elle n’est pas cochée', f: 'apres.png' }],
      [{ t: 'Fiche produit, Recette & marge · aujourd’hui', s: '« Adapter mon prix de vente » ouvre le même aperçu', f: 'avant-fiche.png', l: 952 },
        { t: 'Fiche produit · proposé', s: 'la même ligne et la même case', f: 'apres-fiche.png', l: 952 }],
    ],
  }, 'planche.png');
  console.log(ecrits.length ? 'ÉCRITURES : ' + ecrits.join(' ') : 'aucune écriture');
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
