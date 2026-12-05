/* Décision 01 de l'audit complet du 05/12/2026 (part 1, A4) : le P&L court de la journée avant la fermeture.
 * Aujourd'hui, à 11 h 07, le personnel et les frais de la journée ENTIÈRE sont retirés du chiffre d'affaires de la matinée.
 * Proposé : « provisoire » jusqu'à la fermeture, les frais au prorata des heures d'ouverture écoulées.
 * Le vrai dashboard (servi par le banc), données FICTIVES : le banc ne sert pas l'Opérationnel, ses lectures viennent de
 * la fausse API des vidéos (panel/tools/videos : « Magasin démo », jeudi 19/11/2026), copiée dans le dossier temporaire
 * et réglée à l'heure voulue. Cette fausse API compte le personnel et les frais en % du CA : la ligne du magasin dans
 * /exploitation/jour est donc réécrite comme le fait le serveur (le coût du planning de la journée, les frais d'un jour
 * entier), et chaque variante est calculée par calcul.php avec le vrai phPnl. Le mot « provisoire » et les deux notes
 * sont ajoutés dans la page ; le code du dashboard n'est pas touché.
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8710 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   BANC=http://127.0.0.1:8710 node panel/docs/maquettes/decisions-audit-complet/01-pnl-jour-provisoire/capturer.cjs
 * Images : avant.png (11 h 07, aujourd'hui), apres-A.png (les frais au prorata), apres-B.png (les frais au prorata et le
 * personnel des heures faites), apres-fermeture.png (19 h 05 : le même écran qu'aujourd'hui), planche.png.
 * ETAPE=code : le dashboard codé (variante B, 05/12/2026), rien d'ajouté dans la page : code.png, code-fermeture.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), os = require('os'), cp = require('child_process');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8710';
const VIDEOS = path.join(__dirname, '../../../../tools/videos'), JOUR = '2026-11-19', MAGASIN = '4';
// Les frais du magasin de démo : 8 400 € saisis au mois, 30 jours ouverts, soit 280 € par jour dont 30 € de TVA.
const FRAIS = { mois: 8400, jours: 30, partHt: 250 / 280 };
const HORAIRE = { ouverture: 7, fermeture: 19 };   // les heures où ce jour de semaine vend d'habitude (07 h → 18 h pleines)

/** La fausse API des vidéos, copiée et réglée à `hm` (« 11:07 »). */
function videos(hm) {
  const [h, m] = hm.split(':').map(Number), dos = path.join(os.tmpdir(), 'dec01-videos-' + hm.replace(':', ''));
  fs.rmSync(dos, { recursive: true, force: true }); fs.mkdirSync(dos, { recursive: true });
  fs.cpSync(path.join(VIDEOS, 'mock.js'), path.join(dos, 'mock.js')); fs.cpSync(path.join(VIDEOS, 'mocks'), path.join(dos, 'mocks'), { recursive: true });
  const demo = path.join(dos, 'mocks/lib/demo.js'), src = fs.readFileSync(demo, 'utf8'), neuf = src.replace('MAINTENANT = 15 * 60 + 40', `MAINTENANT = ${h} * 60 + ${m}`);
  if (neuf === src) { throw new Error('heure des vidéos introuvable'); }
  fs.writeFileSync(demo, neuf);
  return { installer: require(path.join(dos, 'mock.js')).installer, jour: require(path.join(dos, 'mocks/lib/jour.js')) };
}
/** La ligne du magasin telle que le serveur la rend (variante « avant »), ou avec la règle proposée (« A », « B »). */
function ligne(l, hm, variante) {
  const entree = { ca: l.ca, partTva: l.tva / l.ca, fc: l.coutMatiere, inv: l.invendus, ohSaisi: FRAIS.mois / FRAIS.jours, partFrais: FRAIS.partHt,
    planning: l.planning, maintenant: hm, ouverture: HORAIRE.ouverture, fermeture: HORAIRE.fermeture };
  const c = JSON.parse(cp.execFileSync('php', [path.join(__dirname, 'calcul.php')], { input: JSON.stringify(entree) }).toString());
  Object.assign(l, c[variante], { labourSource: 'mesure', overheadSource: 'reparti', overheadMois: FRAIS.mois * FRAIS.partHt, joursOuverts: FRAIS.jours,
    ouvertureHabituelle: HORAIRE.ouverture, fermetureHabituelle: HORAIRE.fermeture, motifNet: null });
  return c;
}
async function page(b, hm, variante) {
  const V = videos(hm);
  const ctx = await b.newContext({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.clock.setFixedTime(new Date(`${JOUR}T${hm}:00+01:00`));
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob|file):/.test(u) ? r.fallback() : r.abort(); });
  await V.installer(ctx);
  let calcul = null;
  await ctx.route(/\/api\/cockpit\/exploitation\/jour(\?|$)/, r => {
    const d = V.jour.exploitationJour(new URL(r.request().url()).searchParams.get('date') || JOUR);
    if (d.estAujourdhui) { calcul = ligne(d.magasins.find(m => m.shopId === MAGASIN), hm, variante); }
    return r.fulfill({ json: d });
  });
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(BASE + '/dashboard/index.html?shop=' + MAGASIN + '&vue=ops', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.db-cascade', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForTimeout(2500);
  p.calcul = () => calcul;
  return p;
}
/** La carte « Le P&L court de la journée », seule. */
async function photo(p, nom) {
  const c = p.locator('.db-card', { has: p.locator('.db-cascade') }).first();
  await c.scrollIntoViewIfNeeded(); await p.waitForTimeout(400);
  await c.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom);
}
const eur = v => Math.round(v).toLocaleString('fr-BE').replace(/ | /g, ' ') + ' €';
const duree = min => Math.floor(min / 60) + ' h' + (min % 60 ? ' ' + String(min % 60).padStart(2, '0') : '');
/** Ce que la règle proposée ajoute à l'écran : un mot en gris, et d'où vient chaque montant. */
async function provisoire(p, c, personnel) {
  await p.evaluate(([c, personnel, frais, pers]) => {
    const L = [...document.querySelectorAll('.db-cascade .db-cl')], de = t => L.find(l => l.querySelector('b') && l.querySelector('b').textContent.indexOf(t) >= 0);
    const res = de('Résultat');
    res.querySelector('b').insertAdjacentHTML('afterend', ' <span class="mu" style="font-weight:400">provisoire</span>');
    const f = de('Frais généraux'), lien = f.querySelector('.db-cl-lien');
    f.querySelector('.mu').textContent += ' · ' + frais.sous;
    f.querySelector('.n').innerHTML = frais.note + ' '; f.querySelector('.n').appendChild(lien);
    if (personnel) { const q = de('Personnel'); q.querySelector('.mu').textContent += ' · heures faites'; q.querySelector('.n').textContent = pers + ' · ' + q.querySelector('.n').textContent; }
  }, [c, personnel, { sous: String(Math.round(c.part)).replace('.', ',') + ' % de la journée', note: eur(c.overheadJour) + ' à la fermeture' }, eur(c.labourJour) + ' à la fermeture']);
}

/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${2 * r.largeur}px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px;max-width:${r.largeur}px}
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}"${c.l ? ` style="width:${c.l}px"` : ''}></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)) + 32, height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const erreurs = [], C = {};

  // ETAPE=code (05/12/2026) : le dashboard codé, sans rien ajouter dans la page ; la ligne du magasin telle que la rend le
  // serveur codé (calcul.php, « code »). code.png à 11 h 07, code-fermeture.png à 19 h 05.
  if (process.env.ETAPE === 'code') {
    let q = await page(b, '11:07', 'code');
    await photo(q, 'code'); erreurs.push(...q.err); console.log(JSON.stringify(q.calcul().code)); await q.context().close();
    q = await page(b, '19:05', 'code');
    await photo(q, 'code-fermeture'); erreurs.push(...q.err); await q.context().close();
    console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
    await b.close(); return;
  }

  // Aujourd'hui, à 11 h 07 : le personnel et les frais de la journée entière.
  let p = await page(b, '11:07', 'avant');
  await photo(p, 'avant'); C.avant = p.calcul(); erreurs.push(...p.err); await p.context().close();

  // A : les frais au prorata des heures d'ouverture écoulées (la décision à la lettre).
  p = await page(b, '11:07', 'A');
  await provisoire(p, p.calcul(), false); await photo(p, 'apres-A'); erreurs.push(...p.err); await p.context().close();

  // B : les frais au prorata, et le personnel des heures déjà faites au planning.
  p = await page(b, '11:07', 'B');
  await provisoire(p, p.calcul(), true); await photo(p, 'apres-B'); erreurs.push(...p.err); await p.context().close();

  // Après la fermeture (19 h 05) : le chiffre d'aujourd'hui, sans le mot.
  p = await page(b, '19:05', 'A');
  await photo(p, 'apres-fermeture'); C.ferme = p.calcul(); erreurs.push(...p.err); await p.context().close();

  const c = C.avant;
  fs.writeFileSync(path.join(OUT, 'calcul.json'), JSON.stringify({ '11:07': c, '19:05': C.ferme }, null, 1) + '\n');
  const res = v => (v < 0 ? '− ' : '+ ') + eur(Math.abs(v));
  await planche(b, {
    titre: '01 · Le P&L court de la journée, avant la fermeture',
    question: `Magasin de démo (fictif), jeudi, 11 h 07, ouvert de 7 h à 19 h : ${duree(c.minutesOuvertes)} d’ouverture sur ${duree(c.minutesJour)}, soit ${String(c.part).replace('.', ',')} % de la journée. `
      + `Frais d’un jour : ${eur(c.overheadJour)} hors TVA. Personnel du jour au planning : ${eur(c.labourJour)}, dont ${eur(c.labourFait)} d’heures déjà faites.`,
    largeur: 880,
    lignes: [
      [{ t: 'Aujourd’hui · 11 h 07', s: `le personnel et les frais de la journée entière : ${res(c.avant.net)}`, f: 'avant.png' },
        { t: 'Proposé A · les frais au prorata', s: `« provisoire », ${eur(c.A.overhead)} de frais au lieu de ${eur(c.overheadJour)} ; le personnel reste celui de la journée : ${res(c.A.net)}`, f: 'apres-A.png' }],
      [{ t: 'Proposé B · les frais au prorata, le personnel des heures faites (recommandé)', s: `« provisoire », ${eur(c.B.labour)} de personnel au lieu de ${eur(c.labourJour)} : ${res(c.B.net)}`, f: 'apres-B.png' },
        { t: 'Après la fermeture · 19 h 05', s: `aujourd’hui et proposé : le même écran, sans le mot (${res(C.ferme.avant.net)})`, f: 'apres-fermeture.png', l: 620 }],
    ],
  }, 'planche.png');
  console.log(JSON.stringify({ part: c.part, avant: c.avant.net, A: c.A.net, B: c.B.net, ferme: C.ferme.avant.net, labourJour: c.labourJour, labourFait: c.labourFait }));
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
