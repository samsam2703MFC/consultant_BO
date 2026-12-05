/* Décision 06 de l'audit complet du 05/12/2026 (part 2, A1) : un taux horaire facultatif dans « Nouvelle personne »
 * (Mon équipe › Responsabilités). Captures au banc, TF Buddy simulé, personne et chiffres FICTIFS ; rien ne sort de 127.0.0.1.
 *
 * Le banc (depuis la racine du dépôt ; TMPDIR est le dossier où le banc garde l'état du TF Buddy simulé) :
 *   TMPDIR=<dossier> HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 ALL_PROXY=http://127.0.0.1:9 BANC_ACCES=panel \
 *   PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8720 panel/docs/maquettes/clients-panel/banc/banc.php &
 * Le script (le MÊME TMPDIR : il y relit les écritures reçues par le TF Buddy simulé, banc-personnel.json) :
 *   TMPDIR=<dossier> BANC=http://127.0.0.1:8720 node panel/docs/maquettes/decisions-audit-complet/06-nouvelle-personne-taux/capturer.cjs
 *
 * Ce que fait le script :
 *   1. il remet le TF Buddy simulé à zéro, ouvre la fenêtre « Nouvelle personne » et la remplit → avant.png (le code
 *      d'aujourd'hui : pas de taux) ;
 *   2. l'après est une MAQUETTE sur le vrai écran : le champ « Taux horaire (facultatif) » est posé dans la page
 *      → apres.png ; puis l'état « créée, le taux n'a pas pu être écrit » → apres-echec.png. Le code du dashboard n'est
 *      pas touché ;
 *   3. les deux écritures de l'après partent POUR DE BON au banc, par les routes d'aujourd'hui et le compte fictif du
 *      magasin : la création (le bouton de la fenêtre), puis le PATCH du taux (la route de la fiche,
 *      PATCH /dashboard/equipe/personne). Ce que le TF Buddy simulé a reçu est relu dans son état → requetes.png, la
 *      valeur du taux remplacée par « … » dès la lecture ;
 *   4. planche.png ; les images sont ensuite allégées (palette de 256 couleurs, python3 + Pillow s'ils sont là) ; le TF
 *      Buddy simulé est remis à zéro.
 *
 * ETAPE=code (05/12/2026, le code de la décision, Sam : « 6 ok ») : le vrai champ de la fenêtre, rempli → code.png ; la
 * création pour de bon, et ce que le TF Buddy simulé a reçu (POST puis PATCH, dans cet ordre, la valeur remplacée par
 * « … ») → code-requetes.png ; le taux refusé par le TF Buddy simulé (GET /banc/personnel-refus-taux) → code-echec.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), os = require('os');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8720';
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(BASE)) { throw new Error('le banc est sur 127.0.0.1'); }
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const SHOP = 3;
// La personne FICTIVE de la maquette (le PIN et le taux aussi : ils n'existent qu'au banc).
const QUI = { prenom: 'Inès', nom: 'Martin', telephone: '0470 00 01 23', pin: '7306', taux: '15,80' };
const ETAT = path.join(process.env.TMPDIR || os.tmpdir(), 'banc-personnel.json');

async function page(b) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  // Rien ne sort de 127.0.0.1 ; hors de Mon équipe, le banc ne répond pas (404, sans appel).
  await ctx.route('**/*', r => { const u = r.request().url(); return u.startsWith(BASE + '/') || /^(data|blob):/.test(u) ? r.fallback() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { mode: 'ouvert', connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (!/^\/dashboard\/(equipe|personnel|tfb|taches\/retard)/.test(pa)) { return r.fulfill({ status: 404, json: { error: 'banc : hors de Mon équipe' } }); }
    return r.fallback();
  });
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=equipe', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForSelector('.eqp [data-eqp-nouvelle]', { timeout: 60000 });
  await p.evaluate(() => document.fonts.ready);
  return p;
}
/** La fenêtre « Nouvelle personne », remplie (le prénom, le nom, le téléphone, le PIN, un poste). */
async function fenetre(p) {
  await p.click('[data-eqp-nouvelle]');
  await p.waitForSelector('.pst-mod #pst-prenom', { timeout: 60000 });
  await p.fill('#pst-prenom', QUI.prenom); await p.fill('#pst-nom', QUI.nom);
  await p.fill('#pst-telephone', QUI.telephone); await p.fill('#pst-pin', QUI.pin);
  await p.check('.pst-postes [data-pst-poste] >> nth=0');
  await p.locator('.pst-mod h3').click();   // le focus hors des champs
  await p.waitForTimeout(300);
}
/** LA MAQUETTE, dans la page : le champ du taux sous « Contrat », avec les classes des autres champs de la fenêtre. */
async function champTaux(p) {
  await p.evaluate(v => {
    const ch = document.createElement('div'); ch.className = 'eqp-fp-ch';
    ch.innerHTML = `<label for="pst-taux">Taux horaire (facultatif)</label><div><input class="input" id="pst-taux" inputmode="decimal" autocomplete="off" placeholder="15,80" value="${v}"><div class="aide">en €/h ; sans taux, son coût ne compte pas</div></div>`;
    document.querySelector('.pst-mod #pst-contrat').closest('.eqp-fp-ch').after(ch);
  }, QUI.taux);
  await p.waitForTimeout(200);
}
/** LA MAQUETTE de l'issue « créée, le taux pas écrit » : la fenêtre reste, plus rien ne s'envoie (comme la fenêtre du
 *  PIN quand TF Buddy ne répond pas, acces() de personnel.js). */
async function echecTaux(p) {
  await p.evaluate(nom => {
    const m = document.querySelector('.pst-mod');
    m.querySelectorAll('input, select').forEach(e => { e.disabled = true; });
    m.querySelector('#pst-pin').value = '';   // le PIN ne reste pas dans la fenêtre après l'envoi (comme aujourd'hui)
    const a = m.querySelector('.confirm__actions'), msg = document.createElement('div');
    msg.innerHTML = `<p class="pst-fait">${nom} est dans l’équipe (TF Buddy).</p><p class="error" role="alert">Son taux horaire n’a pas pu être enregistré : mettez-le dans sa fiche.</p>`;
    a.before(msg);
    a.innerHTML = '<button type="button" class="btn btn--primary">Fermer</button>';
  }, QUI.prenom + ' ' + QUI.nom);
  await p.addStyleTag({ content: '.pst .pst-fait{margin:12px 0 0;font-size:12.5px;color:var(--ink)}.pst .pst-fait + .error{margin-top:4px}' });
  await p.waitForTimeout(200);
}
const photo = async (p, nom) => { await p.waitForTimeout(300); await p.locator('.pst-mod').screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); };

/** Les images allégées (une palette de 256 couleurs, sans tramage : le rendu ne change pas à l'œil). Demande python3 et
 *  Pillow ; sans eux, les images restent telles quelles. */
function alleger(noms) {
  const py = 'import sys\nfrom PIL import Image\nfor f in sys.argv[1:]:\n    Image.open(f).convert("RGB").quantize(colors=256, method=Image.Quantize.MEDIANCUT, dither=Image.Dither.NONE).save(f, optimize=True)\n';
  try { require('child_process').execFileSync('python3', ['-c', py, ...noms.map(n => path.join(OUT, n))], { stdio: 'pipe' }); console.log('✓ images allégées'); }
  catch (e) { console.log('images non allégées (python3 et Pillow absents)'); }
}

/** Un bloc de texte sobre, rendu en image de la largeur donnée. */
async function texte(b, nom, titre, lignes, largeur) {
  const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:14px/1.5 system-ui,sans-serif;color:#2b2b2b}
    .b{width:${largeur - 48}px;padding:20px 24px} h2{font-size:15px;margin:0 0 10px;font-weight:650} pre{margin:0;font:13px/1.6 ui-monospace,Menlo,Consolas,monospace;white-space:pre-wrap}
    .ko{color:#8a1f2b} .ok{color:#2f6b3a} .g{color:#8a8178}</style><div class="b"><h2>${esc(titre)}</h2><pre>${lignes}</pre></div>`;
  const ctx = await b.newContext({ viewport: { width: largeur, height: 200 }, deviceScaleFactor: 2 });
  const p = await ctx.newPage(); await p.setContent(html);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); await ctx.close();
}

/** La planche : des rangées de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${r.largeur * 2}px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px;max-width:${r.largeur}px}
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: r.largeur * r.colonnes + 24 * (r.colonnes - 1) + 64, height: 600 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage(); await p.setContent(html); await p.waitForTimeout(400);
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie); await ctx.close();
}

/** Le code (ETAPE=code) : le champ réel, les deux écritures reçues, l'échec du taux. */
async function code(b) {
  const erreurs = [];
  const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
  const creer = async p => {
    const [rep] = await Promise.all([p.waitForResponse(r => r.url().includes('/dashboard/personnel/creer') && r.request().method() === 'POST'), p.click('[data-pst-creer]')]);
    const brut = await rep.text();
    if (brut.includes('15.8') || brut.includes('15,8')) { throw new Error('la valeur du taux revient au navigateur'); }
    return [rep, JSON.parse(brut)];
  };
  await fetch(BASE + '/banc/personnel-raz');
  let p = await page(b);
  await fenetre(p);
  await p.fill('#pst-taux', QUI.taux);
  await p.locator('.pst-mod h3').click();
  await photo(p, 'code');
  const [rep, cree] = await creer(p);
  if (!rep.ok() || !cree.id || cree.taux !== 'ecrit') { throw new Error('la création au banc : HTTP ' + rep.status() + ' ' + JSON.stringify(cree).slice(0, 200)); }
  await p.waitForSelector('.eqp-flash', { timeout: 30000 });
  const dit = (await p.locator('.eqp-flash').innerText()).trim();
  erreurs.push(...p.err); await p.context().close();
  const ecrit = (JSON.parse(fs.readFileSync(ETAT, 'utf8')).ecrit || [])
    .map(([m, chemin, corps]) => [m, chemin, corps && 'money_per_hour' in corps ? Object.assign({}, corps, { money_per_hour: '…' }) : corps]);
  if (ecrit.length !== 2 || ecrit[0][0] !== 'POST' || ecrit[0][1] !== '/employees' || ecrit[1][0] !== 'PATCH' || ecrit[1][1] !== '/employees/' + cree.id
    || Object.keys(ecrit[1][2] || {}).join() !== 'money_per_hour' || 'money_per_hour' in ecrit[0][2]) {
    throw new Error('le TF Buddy simulé n’a pas reçu les deux écritures attendues : ' + JSON.stringify(ecrit).slice(0, 300));
  }
  console.log('la fenêtre dit :', dit, '· la réponse :', JSON.stringify(cree));
  const corps = o => esc(JSON.stringify(o, null, 2).replace('"…"', '…'));
  await texte(b, 'code-requetes', 'Le code au banc : les deux écritures reçues par le TF Buddy simulé, la fenêtre remplie avec un taux',
    `<b>1. ${ecrit[0][0]} ${ecrit[0][1]}</b>   <span class="g">la création, le compte du magasin, sans taux</span>\n${corps(ecrit[0][2])}\n<span class="ok">→ créée : la personne n° ${cree.id}</span>\n\n`
    + `<b>2. ${ecrit[1][0]} ${ecrit[1][1]}</b>   <span class="g">juste après, le même compte : le taux seul</span>\n${corps(ecrit[1][2])}\n<span class="ok">→ écrit</span>\n\n`
    + `<span class="g">La réponse du cockpit à la fenêtre : ${esc(JSON.stringify(cree))}\n(l’état du taux, jamais sa valeur ; ici remplacée par « … »). La fenêtre dit : « ${esc(dit)} »</span>`, 860);

  // L'échec : le TF Buddy simulé refuse le taux ; la personne est créée, la fenêtre reste et le dit.
  await fetch(BASE + '/banc/personnel-raz');
  await fetch(BASE + '/banc/personnel-refus-taux');
  p = await page(b);
  await fenetre(p);
  await p.fill('#pst-taux', QUI.taux);
  const [rep2, r2] = await creer(p);
  if (!rep2.ok() || r2.taux !== 'refuse') { throw new Error('l’échec du taux au banc : ' + JSON.stringify(r2).slice(0, 200)); }
  await p.waitForSelector('.pst-mod .pst-fait', { timeout: 30000 });
  await photo(p, 'code-echec');
  const e2 = (JSON.parse(fs.readFileSync(ETAT, 'utf8')).ecrit || []).map(e => e[0] + ' ' + e[1]);
  if (e2.join() !== 'POST /employees') { throw new Error('l’échec : le TF Buddy simulé a reçu ' + e2.join(', ')); }
  erreurs.push(...p.err); await p.context().close();
  alleger(['code.png', 'code-requetes.png', 'code-echec.png']);
  await fetch(BASE + '/banc/personnel-raz');
  return erreurs;
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  if (process.env.ETAPE === 'code') {
    const e = await code(b);
    console.log(e.length ? 'erreurs de page : ' + e.join(' | ') : 'aucune erreur de page');
    await b.close(); return;
  }
  const erreurs = [];
  await fetch(BASE + '/banc/personnel-raz');

  // AVANT, APRÈS, et l'issue « le taux pas écrit » : la fenêtre, jamais envoyée.
  let p = await page(b);
  await fenetre(p);
  await photo(p, 'avant');
  await champTaux(p);
  await photo(p, 'apres');
  await echecTaux(p);
  await photo(p, 'apres-echec');
  erreurs.push(...p.err); await p.context().close();

  // LES DEUX ÉCRITURES de l'après, pour de bon, au banc : la création par le bouton de la fenêtre…
  p = await page(b);
  await fenetre(p);
  const [rep] = await Promise.all([p.waitForResponse(r => r.url().includes('/dashboard/personnel/creer') && r.request().method() === 'POST'), p.click('[data-pst-creer]')]);
  const cree = await rep.json();
  if (!rep.ok() || !cree.id) { throw new Error('la création au banc : HTTP ' + rep.status() + ' ' + JSON.stringify(cree).slice(0, 200)); }
  await p.waitForSelector('.eqp-flash', { timeout: 30000 });
  const dit = await p.locator('.eqp-flash').innerText();
  erreurs.push(...p.err); await p.context().close();
  // … puis le PATCH du taux, par la route de la fiche d'aujourd'hui (le compte fictif du magasin).
  const r2 = await fetch(BASE + '/api/cockpit/dashboard/equipe/personne', { method: 'PATCH', headers: { 'Content-Type': 'application/json', 'X-TFB-Jeton': JETON },
    body: JSON.stringify({ shop: SHOP, id: cree.id, champs: { taux: +QUI.taux.replace(',', '.') }, avant: {} }) });
  const fiche = await r2.json().catch(() => ({}));
  if (!r2.ok) { throw new Error('le PATCH du taux au banc : HTTP ' + r2.status); }
  // Ce que la route de la fiche rend au navigateur après l'écriture (les NOMS des champs seulement, jamais une valeur).
  const rendLeTaux = !!(fiche.personne && fiche.personne.taux != null);
  console.log('la création dit :', dit.trim(), '· sa réponse :', Object.keys(cree).join(', '), '· la fiche rend le taux après le PATCH :', rendLeTaux ? 'oui' : 'non');

  // Ce que le TF Buddy simulé a reçu : ses deux dernières écritures ; la valeur du taux est remplacée dès la lecture.
  const ecrit = (JSON.parse(fs.readFileSync(ETAT, 'utf8')).ecrit || []).slice(-2)
    .map(([m, chemin, corps]) => [m, chemin, corps && 'money_per_hour' in corps ? Object.assign({}, corps, { money_per_hour: '…' }) : corps]);
  if (ecrit.length !== 2 || ecrit[0][0] !== 'POST' || ecrit[0][1] !== '/employees' || ecrit[1][0] !== 'PATCH' || ecrit[1][1] !== '/employees/' + cree.id) {
    throw new Error('le TF Buddy simulé n’a pas reçu les deux écritures attendues : ' + ecrit.map(e => e[0] + ' ' + e[1]).join(', '));
  }
  const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
  const corps = o => esc(JSON.stringify(o, null, 2).replace('"…"', '…'));
  await texte(b, 'requetes', 'Ce qui part à TF Buddy quand le taux est rempli (reçu par le TF Buddy simulé du banc)',
    `<b>1. ${ecrit[0][0]} ${ecrit[0][1]}</b>   <span class="g">la création, comme aujourd’hui : le compte du magasin, sans taux</span>\n${corps(ecrit[0][2])}\n<span class="ok">→ créée : la personne n° ${cree.id}</span>\n\n`
    + `<b>2. ${ecrit[1][0]} ${ecrit[1][1]}</b>   <span class="g">juste après, le même compte : le PATCH de la fiche, le taux seul</span>\n${corps(ecrit[1][2])}\n<span class="ok">→ écrit</span>\n\n`
    + `<span class="g">Sans taux rempli, la 2 ne part pas. La valeur du taux est remplacée ici par « … ».\nAprès l’écriture, la fenêtre ne reçoit qu’un état (écrit, refusé, sans réponse), jamais la valeur ;\nle journal dit « taux horaire modifié », sans la valeur.</span>`, 860);

  await planche(b, {
    titre: '06 · Mon équipe › Nouvelle personne : le taux horaire, facultatif',
    question: 'Aujourd’hui, la fenêtre crée la personne sans taux : il se met ensuite dans sa fiche, et d’ici là son coût ne compte pas. Proposé : un champ « Taux horaire (facultatif) ». S’il est rempli, le taux est écrit juste après la création, avec le compte du magasin. Inès Martin est fictive.',
    largeur: 860, colonnes: 2,
    lignes: [
      [{ t: 'Aujourd’hui', s: 'pas de taux dans la fenêtre', f: 'avant.png' },
        { t: 'Proposé', s: 'un champ de plus, sous « Contrat » ; vide, rien ne change', f: 'apres.png' }],
      [{ t: 'Proposé · ce qui part à TF Buddy', s: 'la création, puis le taux : deux écritures, le compte du magasin', f: 'requetes.png' },
        { t: 'Proposé · créée, mais le taux ne s’écrit pas', s: 'la fenêtre reste et le dit ; rien n’est renvoyé. Sans réponse de TF Buddy : « Son taux horaire : issue incertaine, relisez sa fiche. »', f: 'apres-echec.png' }],
    ],
  }, 'planche.png');
  alleger(['avant.png', 'apres.png', 'apres-echec.png', 'requetes.png', 'planche.png']);
  await fetch(BASE + '/banc/personnel-raz');
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
