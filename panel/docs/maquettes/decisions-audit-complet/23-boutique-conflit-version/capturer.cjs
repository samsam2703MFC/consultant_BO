/* Décision 23 de l'audit complet du 05/12/2026 (part 8, A7) : le conflit de version. La table des décisions dit « dans la
 * Boutique », mais la Boutique en ligne n'envoie aucune version (boutique_tfb.php) : le conflit de l'audit est celui de
 * l'assistant des campagnes locales (Mon marketing › Campagnes locales, campagnes.js, campagnes_tfb.php). C'est lui
 * qui est montré ici.
 * Captures au banc, TF Buddy simulé, données FICTIVES ; rien ne sort de 127.0.0.1. La campagne 14 est ouverte dans
 * l'assistant, puis enregistrée « ailleurs » (une écriture au TF Buddy simulé du banc, version 3 → 4), puis le magasin
 * tape et enregistre : 409. L'avant est l'écran réel. L'après est l'écran réel modifié dans la page par ce script : la
 * règle de fusion (`fusion`, plus bas) est appliquée à la vraie version 4 relue au banc ; le code du dashboard n'est pas
 * touché.
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 \
 *     php -S 127.0.0.1:8780 panel/docs/maquettes/clients-panel/banc/banc.php &                (depuis la racine du dépôt)
 *   BANC=http://127.0.0.1:8780 node panel/docs/maquettes/decisions-audit-complet/23-boutique-conflit-version/capturer.cjs
 * Images : avant.png (le 409 d'aujourd'hui), apres-conflit.png (proposé, 1 : le message et le bouton), apres.png
 * (proposé, 2 : après « Relire la version de TF Buddy »), planche.png.
 *
 * ETAPE=code (05/12/2026, le point est codé) : plus rien n'est modifié dans la page, c'est le vrai campagnes.js qui
 * répond. Même scénario, même cadrage : code-conflit.png (le refus), code.png (après « Relire la version de TF Buddy »),
 * puis l'enregistrement (200, version 5) et ce que le TF Buddy simulé a gardé ; code-tableaux.png : l'étape Budget &
 * leviers, deux tableaux du brief pris en entier (les canaux, touchés des deux côtés ; les dépenses, pas touchées ici) ;
 * puis un second conflit, et la relecture sans réponse. Chaque point vérifié est écrit (ok / KO), le script sort en 1 au
 * premier KO.
 *   ETAPE=code BANC=http://127.0.0.1:8750 node …/23-boutique-conflit-version/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8780';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const M = '.cpg-module';
// Ce que le magasin tape dans l'assistant (étape 1) et ce qui change « ailleurs », dans TF Buddy, entre-temps.
const SAISIE = { name: 'Petit-déjeuner des bureaux du zoning', starts_on: '2026-11-23' };
const AILLEURS = { name: 'Petit-déjeuner des bureaux (hiver)', description: 'Un plateau croissants, pains au chocolat et café livré aux bureaux du zoning, à prix d’essai pendant six semaines.' };

/** La règle, champ par champ : `base` la valeur lue à l'ouverture, `saisie` celle de l'écran, `tfb` celle relue.
 *  Rend la valeur gardée, `couleur` (TF Buddy a changé ce champ entre-temps) et `dessous` (la valeur de TF Buddy, écrite
 *  en gris sous le champ quand la saisie gardée en diffère). */
function fusion(base, saisie, tfb) {
  const eg = (a, b) => JSON.stringify(a == null ? '' : a) === JSON.stringify(b == null ? '' : b);
  if (eg(tfb, base)) { return { valeur: saisie, couleur: false, dessous: null }; }       // TF Buddy n'a rien changé : l'écran reste
  if (eg(saisie, base)) { return { valeur: tfb, couleur: true, dessous: null }; }         // pas touché : la valeur de TF Buddy
  if (eg(saisie, tfb)) { return { valeur: saisie, couleur: false, dessous: null }; }      // la même des deux côtés
  return { valeur: saisie, couleur: true, dessous: tfb };                                 // les deux : la saisie reste
}

async function page(b) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/127\.0\.0\.1[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.fallback() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    return r.fallback();   // le banc seul : ses écritures vont au TF Buddy simulé
  });
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  p.lu = async () => { await p.waitForSelector(M + ' .cpg', { timeout: 90000 }); await p.waitForFunction(m => !document.querySelector(m + ' .cai-fil') && !document.querySelector(m + ' .is-busy'), M, { timeout: 90000 }); await p.waitForTimeout(250); };
  p.clic = async s => { await p.click(M + ' ' + s, { timeout: 15000 }); await p.waitForTimeout(250); await p.lu(); };
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=marketing&mk=campagnes', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector(M, { timeout: 90000 }); await p.lu(); await p.waitForTimeout(1200); await p.lu();
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  return p;
}
/** Le cadre : du lien de retour au bas du panneau de l'assistant. */
async function photo(p, nom) {
  await p.evaluate(() => { if (document.activeElement) { document.activeElement.blur(); } }); await p.waitForTimeout(300);
  const c = await p.evaluate(m => {
    const a = document.querySelector(m + ' .cpg-retour').getBoundingClientRect(), z = document.querySelector(m + ' .cpg-ed').getBoundingClientRect();
    return { x: Math.round(z.left + scrollX) - 12, y: Math.round(a.top + scrollY) - 10, width: Math.round(z.width) + 24, height: Math.round(z.bottom - a.top) + 22 };
  }, M);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: c, fullPage: true }); console.log('✓', nom);
  return c;
}

/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${r.largeur * 2 + 24}px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto;width:${r.largeur}px}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:38px}
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)), height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

/** ETAPE=code : le vrai écran, au banc. */
async function code(b, banc, fiche) {
  let ko = 0;
  const dit = (nom, ok, detail) => { if (!ok) { ko++; } console.log((ok ? '  ok  ' : '  KO  ') + nom + (ok || detail == null ? '' : ' — ' + JSON.stringify(detail))); };
  const OCRE = 'rgb(122, 82, 7)';   // --prize-ink
  const vu = p => p.evaluate(m => {
    const q = s => document.querySelector(m + ' ' + s), css = (x, k) => (x ? getComputedStyle(x)[k] : null);
    const btn = a => { const x = q('.cpg-pied [data-act="' + a + '"]'); return x ? { grise: x.disabled, principal: x.classList.contains('btn--primary') } : null; };
    const champ = s => { const x = q(s); if (!x) { return null; } const d = x.nextElementSibling; return { valeur: x.value, couleur: css(x, 'color'), fond: css(x, 'backgroundColor'), bord: css(x, 'borderTopColor'), dessous: d && d.classList.contains('cai-aide') ? d.textContent : null, dessousCouleur: d && d.classList.contains('cai-aide') ? css(d, 'color') : null }; };
    const titre = cle => { const x = Array.from(document.querySelectorAll(m + ' .cpg-rows')).find(r => r.querySelector('[data-cle="' + cle + '"]')); if (!x) { return null; } const h = x.querySelector('h4'), d = h.nextElementSibling; return { couleur: css(h, 'color'), fond: css(h, 'backgroundColor'), dessous: d && d.classList.contains('cai-aide') ? d.textContent : null, lignes: x.querySelectorAll('.cpg-ligne').length }; };
    const msg = q('.cpg-pied [role]');
    return { version: (q('.cpg-titre .cai-faible').textContent.match(/Version (\d+)/) || [])[1], message: msg ? msg.textContent.trim() : '', messageCouleur: css(msg, 'color'),
      relire: btn('relire-version'), quitter: btn('quitter'), suite: btn('suite'), nom: champ('#cpg-h-name'), description: champ('#cpg-h-description'), debut: champ('#cpg-h-starts_on'), fin: champ('#cpg-h-ends_on'),
      etapes: Array.from(document.querySelectorAll(m + ' .cpg-etapes button')).map(x => getComputedStyle(x).color), canaux: titre('channels'), depenses: titre('expenses'), leviers: titre('lever_targets'),
      budget: champ('#cpg-b-budget_amount'), badges: document.querySelectorAll(m + ' .cpg-ed [class*="badge"], ' + m + ' .cpg-ed [class*="pill"], ' + m + ' .cpg-ed .tag').length };
  }, M);
  const ecrire = async (c, plus) => {
    const r = await banc('/dashboard/campagnes/enregistrer', { method: 'POST', body: JSON.stringify(Object.assign({ shop: 3, id: 14, version: c.version, name: c.nom, description: c.description, status: c.statut, starts_on: c.debut, ends_on: c.fin, client_target: c.cible, brief: c.brief || {} }, plus)) });
    if (r.status !== 200) { throw new Error('écriture « ailleurs » : ' + r.status); }
  };
  const envoi = (p, quoi) => p.waitForResponse(r => new RegExp('/dashboard/campagnes/' + quoi).test(r.url()));

  // 1. Le scénario des maquettes : le nom et la date tapés ici ; le nom et la description changés « ailleurs ».
  console.log('Le scénario des maquettes');
  let p = await page(b);
  const posts = []; p.on('request', r => { if (r.method() === 'POST' && /campagnes\/enregistrer/.test(r.url())) { posts.push(JSON.parse(r.postData())); } });
  await p.clic('[data-act="modifier"][data-id="14"]');
  await p.clic('[data-act="etape"][data-i="0"]');
  const c0 = await fiche();
  await ecrire(c0, AILLEURS);
  await p.fill('#cpg-h-name', SAISIE.name);
  await p.fill('#cpg-h-starts_on', SAISIE.starts_on);
  let rep = envoi(p, 'enregistrer');
  await p.clic('[data-act="quitter"]');
  const st1 = (await rep).status();
  let v = await vu(p);
  await photo(p, 'code-conflit');
  dit('« Enregistrer et quitter » : 409, le message court', st1 === 409 && v.message === 'Modifiée entre-temps dans TF Buddy : rien n’est enregistré, votre saisie reste à l’écran.', [st1, v.message]);
  dit('« Relire la version de TF Buddy » en bouton principal, les deux enregistrements grisés', v.relire && v.relire.principal && !v.relire.grise && v.quitter.grise && v.suite.grise && !v.suite.principal, [v.relire, v.quitter, v.suite]);
  dit('la saisie reste à l’écran, version 3, aucune couleur', v.version === '3' && v.nom.valeur === SAISIE.name && v.debut.valeur === SAISIE.starts_on && v.nom.couleur !== OCRE, [v.version, v.nom]);
  rep = envoi(p, 'fiche');
  await p.clic('[data-act="relire-version"]');
  const lu = await rep;
  v = await vu(p);
  await photo(p, 'code');
  dit('la relecture est un GET de la fiche (200), rien d’écrit', lu.request().method() === 'GET' && lu.status() === 200 && /[?&]id=14\b/.test(lu.url()) && posts.length === 1, [lu.url(), posts.length]);
  dit('version 4, la phrase en ocre', v.version === '4' && v.message === 'Version 4 relue : 2 champs changés dans TF Buddy, en couleur. Votre saisie est gardée.' && v.messageCouleur === OCRE, [v.version, v.message, v.messageCouleur]);
  dit('nom (tapé des deux côtés) : la saisie reste, en couleur, « TF Buddy : … » dessous, en gris', v.nom.valeur === SAISIE.name && v.nom.couleur === OCRE && v.nom.dessous === 'TF Buddy : ' + AILLEURS.name && v.nom.dessousCouleur !== OCRE, v.nom);
  dit('description (pas touchée) : celle de TF Buddy, en couleur, rien dessous', v.description.valeur === AILLEURS.description && v.description.couleur === OCRE && v.description.dessous === null, v.description);
  dit('date de début (tapée ici seulement) : la saisie reste, sans couleur', v.debut.valeur === SAISIE.starts_on && v.debut.couleur !== OCRE && v.debut.couleur === v.fin.couleur, v.debut);
  dit('la couleur du texte seulement : même fond et même bord que les champs voisins, aucun badge', v.nom.fond === v.fin.fond && v.nom.bord === v.fin.bord && v.badges === 0, [v.nom, v.fin, v.badges]);
  dit('le nom de l’étape Type & cadrage en couleur, les autres non', v.etapes[0] === OCRE && v.etapes.slice(1).every(x => x !== OCRE), v.etapes);
  dit('les enregistrements reviennent', !v.relire && !v.quitter.grise && !v.suite.grise && v.suite.principal, [v.relire, v.quitter, v.suite]);
  rep = envoi(p, 'enregistrer');
  await p.clic('[data-act="quitter"]');
  const st2 = (await rep).status(), c2 = await fiche();
  dit('« Enregistrer et quitter » passe avec la version relue (200), un seul envoi de plus', st2 === 200 && posts.length === 2 && posts[0].version === 3 && posts[1].version === 4, [st2, posts.map(x => x.version)]);
  dit('TF Buddy (simulé) garde la version 5 : le nom et la date du magasin, la description de TF Buddy', c2.version === 5 && c2.nom === SAISIE.name && c2.debut === SAISIE.starts_on && c2.description === AILLEURS.description, [c2.version, c2.nom, c2.debut, c2.description]);
  let erreurs = p.err.slice(); await p.context().close();

  // 2. Deux tableaux du brief, à l'étape Budget & leviers ; puis un second conflit ; puis la relecture sans réponse.
  console.log('Les tableaux du brief, le second conflit, la relecture sans réponse');
  await fetch(BASE + '/banc/campagnes-raz');
  p = await page(b);
  const posts2 = []; p.on('request', r => { if (r.method() === 'POST' && /campagnes\/enregistrer/.test(r.url())) { posts2.push(JSON.parse(r.postData())); } });
  await p.clic('[data-act="modifier"][data-id="14"]');
  const c3 = await fiche(), iB = 5;
  await p.clic('[data-act="etape"][data-i="' + iB + '"]');
  // « Ailleurs » : un canal de plus et un budget changé ; une dépense de plus.
  const canaux = [{ code: 'flyer', budget_amount: 220, agency: '' }, { code: 'email', budget_amount: 0, agency: '' }, { code: 'sms', budget_amount: 60, agency: '' }];
  const depenses = c3.brief.expenses.concat([{ label: 'Affiches du zoning', date: '2026-11-20', amount: 85 }]);
  await ecrire(c3, { brief: Object.assign({}, c3.brief, { channels: canaux, expenses: depenses }) });
  await p.fill('#cpg-r-channels-0-budget_amount', '250');        // le magasin change le budget du flyer
  await p.fill('#cpg-b-budget_amount', '700');                   // et le budget de la campagne (TF Buddy n'y touche pas)
  rep = envoi(p, 'enregistrer'); await p.clic('[data-act="quitter"]'); const st3 = (await rep).status();
  rep = envoi(p, 'fiche'); await p.clic('[data-act="relire-version"]'); await rep;
  v = await vu(p);
  await photo(p, 'code-tableaux');
  dit('409 puis relecture : version 4, 2 champs changés', st3 === 409 && v.version === '4' && /^Version 4 relue : 2 champs changés/.test(v.message), [st3, v.version, v.message]);
  dit('canaux (touchés des deux côtés) : le tableau du magasin en entier (2 lignes, 250), son titre en couleur, « TF Buddy : 3 lignes » dessous',
    v.canaux.lignes === 2 && v.canaux.couleur === OCRE && v.canaux.dessous === 'TF Buddy : 3 lignes' && await p.inputValue('#cpg-r-channels-0-budget_amount') === '250', v.canaux);
  dit('dépenses (pas touchées ici) : le tableau de TF Buddy en entier (3 lignes), son titre en couleur, rien dessous', v.depenses.lignes === 3 && v.depenses.couleur === OCRE && v.depenses.dessous === null, v.depenses);
  dit('leviers (personne n’y a touché) et budget (tapé ici seulement) : sans couleur ; aucun fond, aucun badge', v.leviers.couleur !== OCRE && v.budget.valeur === '700' && v.budget.couleur !== OCRE && v.canaux.fond === v.leviers.fond && v.badges === 0, [v.leviers, v.budget]);
  dit('le nom de l’étape Budget & leviers en couleur, lui seul', v.etapes[iB] === OCRE && v.etapes.filter(x => x === OCRE).length === 1, v.etapes);
  // Un second conflit entre la relecture et l'enregistrement : TF Buddy change encore les canaux.
  const c4 = await fiche();
  await ecrire(c4, { brief: Object.assign({}, c4.brief, { channels: canaux.slice(0, 1) }) });
  rep = envoi(p, 'enregistrer'); await p.clic('[data-act="quitter"]'); const st4 = (await rep).status();
  v = await vu(p);
  dit('second conflit : 409 de nouveau, le bouton revient, les enregistrements attendent', st4 === 409 && v.relire && v.relire.principal && v.quitter.grise && v.version === '4' && posts2.length === 2, [st4, v.relire, posts2.length]);
  // La relecture sans réponse : la lecture coupée une fois.
  await p.route('**/dashboard/campagnes/fiche**', r => r.abort(), { times: 1 });
  await p.clic('[data-act="relire-version"]');
  v = await vu(p);
  await photo(p, 'code-sans-reponse');
  dit('relecture sans réponse : « TF Buddy ne répond pas : la version n’est pas relue. », le bouton reste, rien n’est écrit', v.message === 'TF Buddy ne répond pas : la version n’est pas relue.' && v.relire && !v.relire.grise && v.quitter.grise && v.version === '4' && posts2.length === 2, [v.message, v.relire, posts2.length]);
  rep = envoi(p, 'fiche'); await p.clic('[data-act="relire-version"]'); await rep;
  v = await vu(p);
  dit('puis la version 5 est relue : les canaux du magasin gardés, « TF Buddy : 1 ligne » dessous', v.version === '5' && v.canaux.lignes === 2 && v.canaux.couleur === OCRE && v.canaux.dessous === 'TF Buddy : 1 ligne' && v.depenses.couleur === OCRE, [v.version, v.canaux, v.depenses]);
  rep = envoi(p, 'enregistrer'); await p.clic('[data-act="quitter"]'); const st5 = (await rep).status(), c6 = await fiche();
  dit('l’enregistrement passe (200, version 6) : les canaux du magasin, les dépenses de TF Buddy, le budget du magasin', st5 === 200 && c6.version === 6 && posts2.map(x => x.version).join() === '3,4,5' && c6.brief.channels.length === 2 && c6.brief.channels[0].budget_amount === 250
    && c6.brief.expenses.length === 3 && c6.brief.budget_amount === 700, [st5, c6.version, posts2.map(x => x.version), c6.brief.channels, c6.brief.expenses.length, c6.brief.budget_amount]);
  erreurs = erreurs.concat(p.err); await p.context().close();
  dit('aucune erreur de page', erreurs.length === 0, erreurs);
  return ko;
}

(async () => {
  await fetch(BASE + '/banc/campagnes-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const banc = (u, o) => fetch(BASE + '/api/cockpit' + u, Object.assign({ headers: { 'Content-Type': 'application/json', 'X-TFB-Jeton': JETON } }, o || {}));
  const fiche = () => banc('/dashboard/campagnes/fiche?shop=3&id=14').then(r => r.json()).then(d => d.campagne);
  const tete = c => ({ name: c.nom, description: c.description, client_target: c.cible, starts_on: c.debut || '', ends_on: c.fin || '' });
  if (process.env.ETAPE === 'code') {
    const ko = await code(b, banc, fiche);
    await fetch(BASE + '/banc/campagnes-raz');
    await b.close();
    if (ko) { process.exit(1); }
    return;
  }

  const p = await page(b);
  await p.clic('[data-act="modifier"][data-id="14"]');
  await p.clic('[data-act="etape"][data-i="0"]');
  const c0 = await fiche(), base = tete(c0);                                   // la version que l'assistant a lue
  // « Ailleurs » : la campagne est enregistrée dans TF Buddy (simulé) pendant que le magasin la modifie.
  const r1 = await banc('/dashboard/campagnes/enregistrer', { method: 'POST', body: JSON.stringify({ shop: 3, id: 14, version: c0.version, name: AILLEURS.name, description: AILLEURS.description,
    status: c0.statut, starts_on: c0.debut, ends_on: c0.fin, client_target: c0.cible, brief: c0.brief || {} }) });
  if (r1.status !== 200) { throw new Error('écriture « ailleurs » : ' + r1.status); }
  // Le magasin tape, puis « Enregistrer et quitter » : 409.
  await p.fill('#cpg-h-name', SAISIE.name);
  await p.fill('#cpg-h-starts_on', SAISIE.starts_on);
  const rep = p.waitForResponse(r => /\/dashboard\/campagnes\/enregistrer/.test(r.url()));
  await p.clic('[data-act="quitter"]');
  const st1 = (await rep).status();
  const msg1 = (await p.innerText(M + ' .cpg-pied [role]')).trim();
  await photo(p, 'avant');
  // Un deuxième essai : le même refus (la version envoyée reste la 3).
  const rep2 = p.waitForResponse(r => /\/dashboard\/campagnes\/enregistrer/.test(r.url()));
  await p.clic('[data-act="quitter"]');
  const st2 = (await rep2).status();
  console.log('aujourd’hui :', st1, '«', msg1, '» ; deuxième essai :', st2);

  // Proposé, 1 : le message court et le bouton ; les deux enregistrements attendent la relecture.
  await p.evaluate(m => {
    const pied = document.querySelector(m + ' .cpg-pied'), msg = pied.querySelector('[role]'), btns = pied.querySelector('.cai-btns');
    msg.textContent = 'Modifiée entre-temps dans TF Buddy : rien n’est enregistré, votre saisie reste à l’écran.';
    btns.querySelectorAll('button').forEach(x => { x.disabled = true; x.classList.remove('btn--primary'); });
    btns.insertAdjacentHTML('afterbegin', '<button type="button" class="btn btn--primary btn--sm" data-act="relire-version">Relire la version de TF Buddy</button>');
  }, M);
  await photo(p, 'apres-conflit');

  // Proposé, 2 : « Relire la version de TF Buddy ». La version 4 est relue pour de bon au banc ; la règle `fusion`
  // dit, champ par champ, ce que l'écran garde, ce qui se colore et ce qui s'écrit dessous.
  const c1 = await fiche(), tfb = tete(c1);
  const saisie = await p.evaluate(() => { const o = {}; document.querySelectorAll('[data-f^="h."]').forEach(x => { o[x.dataset.f.slice(2)] = x.value; }); return o; });
  const F = {}; Object.keys(saisie).forEach(k => { F[k] = fusion(base[k], saisie[k], tfb[k]); });
  const changes = Object.values(F).filter(x => x.couleur).length;
  console.log('fusion :', JSON.stringify(F));
  await p.evaluate(([m, F, version, changes]) => {
    const dt = s => /^\d{4}-\d{2}-\d{2}/.test(s || '') ? s.slice(8, 10) + '/' + s.slice(5, 7) + '/' + s.slice(0, 4) : (s || 'vide');
    Object.entries(F).forEach(([k, f]) => {
      const x = document.querySelector('[data-f="h.' + k + '"]'); if (!x) { return; }
      x.value = f.valeur;
      if (f.couleur) { x.style.color = 'var(--prize-ink)'; }
      if (f.dessous != null) {
        const s = document.createElement('span'); s.className = 'cai-aide';
        s.textContent = 'TF Buddy : ' + (x.type === 'date' ? dt(f.dessous) : x.tagName === 'SELECT' ? ((Array.from(x.options).find(o => o.value === f.dessous) || {}).textContent || f.dessous) : (f.dessous || 'vide'));
        x.insertAdjacentElement('afterend', s);
      }
    });
    const t = document.querySelector(m + ' .cpg-titre .cai-faible'); t.innerHTML = t.innerHTML.replace(/Version \d+/, 'Version ' + version);
    const pied = document.querySelector(m + ' .cpg-pied'), msg = pied.querySelector('[role]'), btns = pied.querySelector('.cai-btns');
    msg.className = 'cai-aide cai-att'; msg.setAttribute('role', 'status');
    msg.textContent = 'Version ' + version + ' relue : ' + changes + ' champ' + (changes > 1 ? 's' : '') + ' changé' + (changes > 1 ? 's' : '') + ' dans TF Buddy, en couleur. Votre saisie est gardée.';
    btns.querySelector('[data-act="relire-version"]').remove();
    btns.querySelectorAll('button').forEach(x => { x.disabled = false; });
    btns.querySelector('[data-act="suite"]').classList.add('btn--primary');
    // L'étape qui porte un champ changé : son nom dans la même couleur.
    const e = document.querySelector(m + ' .cpg-etapes button.is-on'); e.style.color = 'var(--prize-ink)';
  }, [M, F, c1.version, changes]);
  await photo(p, 'apres');
  const erreurs = p.err.slice(); await p.context().close();

  const L = 1000;
  await planche(b, {
    titre: '23 · Campagnes locales › l’assistant : une campagne modifiée entre-temps dans TF Buddy (409)',
    question: 'Le magasin modifie la campagne 14 (version 3) : il change le nom et la date de début. Entre-temps, TF Buddy passe à la version 4 : le nom et la description y ont changé. Données fictives du banc.',
    largeur: L,
    lignes: [
      [{ t: 'Aujourd’hui', s: '« Enregistrer et quitter » : refusé. Tout nouvel essai l’est aussi (la version envoyée reste la 3) ; il faut relire « dans un autre onglet », ou quitter et perdre la saisie.', f: 'avant.png' },
        { t: 'Proposé · 1, le refus', s: 'Un message court et « Relire la version de TF Buddy ». Les deux enregistrements attendent la relecture.', f: 'apres-conflit.png' }],
      [{ t: 'Proposé · 2, après « Relire la version de TF Buddy »', s: 'Version 4. La saisie est gardée. En couleur : ce que TF Buddy a changé. Nom : tapé des deux côtés, la saisie reste, « TF Buddy : … » dessous. Description : pas touchée, elle prend la valeur de TF Buddy. Date de début : tapée ici seulement, rien à signaler.', f: 'apres.png' }],
    ],
  }, 'planche.png');
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await fetch(BASE + '/banc/campagnes-raz');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
