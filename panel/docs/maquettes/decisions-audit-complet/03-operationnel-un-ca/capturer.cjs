/* Décision 03 de l'audit complet du 05/12/2026 (part 1, A6) : un seul chiffre d'affaires du jour sur l'Opérationnel.
 * Aujourd'hui les cartes lisent deux réponses (/ventes/stats et /exploitation/jour) : le même jour s'y écrit en deux
 * montants. Proposé : une lecture, celle du rapport de caisse (le CA de /exploitation/jour), pour toutes les cartes, et
 * son heure dite une fois, en gris.
 * Le vrai dashboard (servi par le banc), données FICTIVES : le banc ne sert pas l'Opérationnel, ses lectures viennent de
 * la fausse API des vidéos (panel/tools/videos : « Magasin démo », jeudi 19/11/2026), copiée dans le dossier temporaire
 * et réglée à 11 h 07. Dans cette fausse API les deux réponses portent le même chiffre : pour l'AVANT, /ventes/stats est
 * réécrite avec un ticket de plus (4,90 €, un client), l'écart vu en réel à l'audit (1 247 € et 83 clients d'un côté,
 * 1 242 € et 82 de l'autre). L'APRÈS est la fausse API telle quelle (un seul chiffre) ; l'heure de lecture est ajoutée
 * dans la page. Le code du dashboard n'est pas touché.
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8710 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   BANC=http://127.0.0.1:8710 node panel/docs/maquettes/decisions-audit-complet/03-operationnel-un-ca/capturer.cjs
 * Images : avant.png et apres.png (les mêmes morceaux de l'Opérationnel, empilés : le haut, le réseau, l'objectif
 * comptoir, heure par heure, le duel, le P&L), un fichier par morceau (avant-*.png, apres-*.png), planche.png.
 * ETAPE=code : le dashboard codé (05/12/2026), /ventes/stats avec son ticket de plus comme l'avant, rien d'ajouté dans la
 * page : code.png et code-*.png, les mêmes morceaux. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), os = require('os');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8710';
const VIDEOS = path.join(__dirname, '../../../../tools/videos'), JOUR = '2026-11-19', HEURE = '11:07', MAGASIN = '4';
const ECART = { ca: 4.9, tickets: 1 };   // le ticket de plus dans /ventes/stats, pour l'avant
const r2 = v => Math.round(v * 100) / 100;

/** La fausse API des vidéos, copiée et réglée à `hm`. */
function videos(hm) {
  const [h, m] = hm.split(':').map(Number), dos = path.join(os.tmpdir(), 'dec03-videos-' + hm.replace(':', ''));
  fs.rmSync(dos, { recursive: true, force: true }); fs.mkdirSync(dos, { recursive: true });
  fs.cpSync(path.join(VIDEOS, 'mock.js'), path.join(dos, 'mock.js')); fs.cpSync(path.join(VIDEOS, 'mocks'), path.join(dos, 'mocks'), { recursive: true });
  const demo = path.join(dos, 'mocks/lib/demo.js'), src = fs.readFileSync(demo, 'utf8'), neuf = src.replace('MAINTENANT = 15 * 60 + 40', `MAINTENANT = ${h} * 60 + ${m}`);
  if (neuf === src) { throw new Error('heure des vidéos introuvable'); }
  fs.writeFileSync(demo, neuf);
  return { installer: require(path.join(dos, 'mock.js')).installer, jour: require(path.join(dos, 'mocks/lib/jour.js')), enrichir: require(path.join(dos, 'mocks/10_ops_ventes.js')).enrichir };
}
async function page(b, avant, code) {
  const V = videos(HEURE);
  const ctx = await b.newContext({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.clock.setFixedTime(new Date(`${JOUR}T${HEURE}:00+01:00`));
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob|file):/.test(u) ? r.fallback() : r.abort(); });
  await V.installer(ctx);
  const lu = {};
  if (avant) {
    await ctx.route(/\/api\/cockpit\/ventes\/stats(\?|$)/, r => {
      const q = new URL(r.request().url()).searchParams;
      if (q.get('vue') !== 'jour' || (q.get('date') || JOUR) !== JOUR) { return r.fallback(); }
      const st = V.enrichir(V.jour.ventesStatsJour(JOUR)), h = st.heures[st.heures.length - 1];
      st.totaux.ca = r2(st.totaux.ca + ECART.ca); st.totaux.tickets += ECART.tickets;
      h.ca = r2(h.ca + ECART.ca); h.tickets += ECART.tickets; h.panier = r2(h.ca / h.tickets);
      lu.stats = { ca: st.totaux.ca, tickets: st.totaux.tickets };
      return r.fulfill({ json: st });
    });
  }
  // ETAPE=code : /exploitation/jour porte l'heure où le cockpit a lu TF Buddy (`cache.le`, rcServi), comme en ligne.
  if (code) {
    await ctx.route(/\/api\/cockpit\/exploitation\/jour(\?|$)/, r => {
      const d = V.jour.exploitationJour(new URL(r.request().url()).searchParams.get('date') || JOUR);
      if (d.estAujourdhui) { d.cache = { le: `${JOUR}T${HEURE}:00+01:00`, age: 0, frais: true, relu: false }; }
      return r.fulfill({ json: d });
    });
  }
  const m = V.jour.exploitationJour(JOUR).magasins.find(x => x.shopId === MAGASIN);
  lu.jour = { ca: m.ca, tickets: m.tickets, caPro: m.caPro };
  const p = await ctx.newPage();
  p.lu = lu; p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(BASE + '/dashboard/index.html?shop=' + MAGASIN + '&vue=ops', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.db-cascade', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForTimeout(3000);
  return p;
}
/** Les morceaux de l'Opérationnel où le CA du jour s'écrit : [nom, x, y, largeur, hauteur] dans la page entière. */
async function morceaux(p) {
  return p.evaluate(() => {
    const y = e => Math.round(e.getBoundingClientRect().top + scrollY), h = e => Math.round(e.getBoundingClientRect().height);
    const q = s => document.querySelector(s), carte = t => [...document.querySelectorAll('.db-card, .op-duel')].find(c => (c.innerText || '').trim().toUpperCase().indexOf(t) === 0);
    const chr = q('.db-card.chr'), x = Math.round(chr.getBoundingClientRect().left) - 12, w = Math.round(chr.getBoundingClientRect().width) + 24;
    const bench = q('.db-bench'), compt = carte('OBJECTIF COMPTOIR'), heures = carte('HEURE PAR HEURE'), duel = carte('LE DUEL'), pnl = q('.db-cascade').closest('.db-card');
    return [
      ['haut', 0, 68, x + w, y(chr) + Math.round(q('.chr-l1').getBoundingClientRect().height) + 30 - 68],
      ['reseau', x, y(bench) - 6, w, h(bench) + 12],
      ['comptoir', x, y(compt) - 6, w, 150],
      ['heures', x, y(heures) - 6, w, h(heures) + 12],
      ['duel', x, y(duel) - 6, w, 196],
      ['pnl', x, y(pnl) - 6, w, 118],
    ];
  });
}
async function photos(p, prefixe) {
  const M = await morceaux(p);
  for (const [nom, x, y, width, height] of M) { await p.screenshot({ path: path.join(OUT, `${prefixe}-${nom}.png`), fullPage: true, clip: { x, y, width, height } }); }
  console.log('✓', prefixe, M.map(m => m[0]).join(', '));
  return M;
}
/** Les morceaux empilés en une image (le haut sur toute la largeur, les cartes à leur place). */
async function empiler(b, prefixe, M, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const L = Math.max(...M.map(m => m[1] + m[3]));
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#f7f3ee;width:${L}px} img{display:block;margin:0 0 6px}</style>`
    + M.map(([nom, x, y, w, h]) => `<img src="${img(`${prefixe}-${nom}.png`)}" style="width:${w}px;height:${h}px;margin-left:${x}px">`).join('');
  const ctx = await b.newContext({ viewport: { width: L, height: 300 }, deviceScaleFactor: 2 });
  const p = await ctx.newPage(); await p.setContent(html); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie); await ctx.close();
}

/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${2 * r.largeur}px}
    .r{display:flex;gap:24px;margin-bottom:22px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px;max-width:${r.largeur}px}
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c">${c.t ? `<p class="t">${c.t}</p>` : ''}<p class="s">${c.s || ''}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)) + 32, height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const erreurs = [];

  // ETAPE=code (05/12/2026) : le dashboard codé, sans rien ajouter dans la page, avec le même écart que l'avant
  // (/ventes/stats a un ticket de plus) : toutes les cartes doivent écrire le chiffre du rapport de caisse.
  if (process.env.ETAPE === 'code') {
    const q = await page(b, true, true);
    const Mc = await photos(q, 'code'); await empiler(b, 'code', Mc, 'code.png');
    console.log(JSON.stringify(q.lu)); erreurs.push(...q.err); await q.context().close();
    console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
    await b.close(); return;
  }

  // Avant : /ventes/stats a un ticket de plus que le rapport de caisse.
  let p = await page(b, true);
  let M = await photos(p, 'avant'); const A = p.lu;
  await empiler(b, 'avant', M, 'avant.png'); erreurs.push(...p.err); await p.context().close();

  // Après : une seule lecture (les deux réponses de la fausse API portent le même chiffre), et son heure, en gris.
  p = await page(b, false);
  await p.evaluate(h => {
    const q = document.querySelector('.db-card.chr .chr-q'), t = q.firstChild;
    t.textContent = t.textContent.replace(/, en direct$/, '');
    t.after(Object.assign(document.createElement('i'), { textContent: ' · lu à ' + h, style: 'font-style:normal;color:var(--color-text-muted)' }));
  }, HEURE.replace(':', ' h '));
  M = await photos(p, 'apres'); const B = p.lu;
  await empiler(b, 'apres', M, 'apres.png'); erreurs.push(...p.err); await p.context().close();

  const eur = v => Math.round(v).toLocaleString('fr-BE').replace(/ | /g, ' ') + ' €';
  const noms = { haut: 'Le haut : le rail, la semaine, le résumé du jour', reseau: 'Ta place dans le réseau', comptoir: 'Objectif comptoir', heures: 'Heure par heure', duel: 'Le duel, chiffre par chiffre', pnl: 'Le P&L court' };
  const dit = { haut: [`rail ${eur(A.jour.ca)} · semaine et résumé ${eur(A.stats.ca)}`, `${eur(B.jour.ca)} partout · « lu à 11 h 07 », une fois`], reseau: [`${eur(A.jour.ca)}, ${A.jour.tickets} clients`, 'inchangé'],
    comptoir: [`${eur(A.stats.ca - A.jour.caPro)} (deux lectures mêlées)`, eur(B.jour.ca - B.jour.caPro)], heures: [`la courbe finit à ${eur(A.stats.ca - A.jour.caPro)}`, `la courbe finit à ${eur(B.jour.ca - B.jour.caPro)}, raccordée au total`],
    duel: [`${eur(A.stats.ca)}, ${A.stats.tickets} clients`, `${eur(B.jour.ca)}, ${B.jour.tickets} clients`], pnl: [`${eur(A.jour.ca)}, ${A.jour.tickets} clients`, 'inchangé'] };
  await planche(b, {
    titre: '03 · Un seul chiffre d’affaires du jour sur l’Opérationnel',
    question: `Magasin de démo (fictif), jeudi, 11 h 07. Aujourd’hui : ${eur(A.stats.ca)} et ${A.stats.tickets} clients sur les cartes qui lisent /ventes/stats, ${eur(A.jour.ca)} et ${A.jour.tickets} clients sur celles qui lisent /exploitation/jour (le rapport de caisse). `
      + `Proposé : le chiffre du rapport de caisse pour toutes les cartes, et l’heure de lecture dite une fois, en gris.`,
    largeur: M[1][3],
    lignes: Object.keys(noms).map((k, i) => [
      { t: i === 0 ? 'Aujourd’hui' : '', s: noms[k] + ' · ' + dit[k][0], f: `avant-${k}.png` },
      { t: i === 0 ? 'Proposé' : '', s: noms[k] + ' · ' + dit[k][1], f: `apres-${k}.png` }]),
  }, 'planche.png');
  console.log(JSON.stringify({ avant: A, apres: B }));
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
