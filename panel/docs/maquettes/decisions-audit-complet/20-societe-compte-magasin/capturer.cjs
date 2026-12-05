/* Décision 20 de l'audit complet du 05/12/2026 (part 6) : à la validation d'une demande de bureau, la société (le client B2B)
 * se crée avec le compte TF Buddy du magasin seul ; le questionnaire public garde le compte du cockpit.
 * Au banc (TF Buddy simulé, la base de TEST pour les demandes), données FICTIVES ; rien ne sort de 127.0.0.1.
 *
 * Le banc (depuis la racine du dépôt), avec une base de test pour panel_bureau_dev :
 *   TMPDIR=<dossier> HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 ALL_PROXY=http://127.0.0.1:9 BANC_ACCES=panel \
 *   COCKPIT_DB_NAME=<base de test> COCKPIT_DB_USER=… COCKPIT_DB_PASSWORD=… COCKPIT_DB_HOST=127.0.0.1 \
 *   PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8770 panel/docs/maquettes/clients-panel/banc/banc.php &
 * Le prototype hors commit (prototype.diff) : la trace des appels du banc (banc-trace.jsonl : chaque appel et son compte),
 * les routes B2B du panel au banc (celles de la décision 19), et, pour la passe « apres » seulement, bdvSocieteMagasin
 * dans panel/src/bureaux_dev.php.
 *   TMPDIR=<dossier> BANC=http://127.0.0.1:8770 node …/capturer.cjs avant     (trace et banc B2B, sans le changement de bureaux_dev.php)
 *   TMPDIR=<dossier> BANC=http://127.0.0.1:8770 node …/capturer.cjs apres     (tout le prototype)
 *   node …/capturer.cjs planche
 * Le code (05/12/2026, variante B codée : bdvSocieteMagasin, la trace du banc à la demande) : `capturer.cjs code` →
 * requetes-code.json, code.png (les appels et leur compte, cadré comme apres.png), code-tiroir.png, code-ecran.png.
 * Chaque passe : une demande saisie au dashboard SANS TVA (POST /dashboard/bureaux-dev, comme une demande dont la société n'a
 * pas pu être créée), la trace vidée, puis le vrai écran : Livraison › Bureaux › la demande, la TVA tapée, « Créer le bureau
 * dans TF Buddy ». Ce que le TF Buddy simulé a reçu, et avec quel compte → requetes-<passe>.json. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), os = require('os');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8770', API = BASE + '/api/cockpit', PASSE = process.argv[2] || 'avant';
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(BASE)) { throw new Error('le banc est sur 127.0.0.1'); }
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_shop: 3, id_owner: 57 }) + '.banc-magasin';
const TRACE = path.join(process.env.TMPDIR || os.tmpdir(), 'banc-trace.jsonl');
const TVA = 'BE0999000222';
const NOM = quoi => PASSE === 'code' ? 'code-' + quoi : quoi + '-' + PASSE;
// La demande FICTIVE : une personne, sa société sans TVA (elle arrive à la validation).
const DEMANDE = { prenom: 'Zoé', nom: 'Fictive', fonction: 'Office manager', email: 'zoe.fictive@exemple.be', tel: '0470 11 22 33', societe: 'Traiteur Exemple SRL',
  bureau: 'Traiteur Exemple · Gosselies', adresse: 'rue de Namur 8', cp: '6041', ville: 'Gosselies', jours: [2, 4], de: '11:30', a: '12:30', paiement: 'company' };

async function page(b) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); localStorage.setItem('db.tutoVu', '1'); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return u.startsWith(BASE + '/') || /^(data|blob):/.test(u) ? r.fallback() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { mode: 'ouvert', connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (!/^\/dashboard\/(clients|livraison|bureaux-dev|tfb)/.test(pa)) { return r.fulfill({ status: 404, json: { error: 'banc : hors des Bureaux' } }); }
    return r.fallback();
  });
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=bureaux', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForSelector('#pcl-dev', { timeout: 60000 });
  await p.evaluate(() => document.fonts.ready);
  return p;
}

async function passe(b) {
  await fetch(BASE + '/banc/clients-raz');
  const r = await fetch(API + '/dashboard/bureaux-dev', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-TFB-Jeton': JETON }, body: JSON.stringify({ shop: 3, donnees: DEMANDE }) });
  const j = await r.json();
  if (!j.ok) { throw new Error('demande : ' + JSON.stringify(j)); }
  const id = j.demande.id;
  fs.writeFileSync(TRACE, '');   // la trace ne garde que la validation
  const p = await page(b);
  await p.click(`#pcl-dev tr[data-act="dev-sel"][data-id="${id}"] td`);
  await p.waitForSelector('#pcl-dv-tva', { timeout: 30000 });
  await p.fill('#pcl-dv-tva', TVA);
  await p.waitForTimeout(600);
  const tir = p.locator('.pcl-tir').last();
  await tir.screenshot({ path: path.join(OUT, NOM('tiroir') + '.png') }); console.log('✓', NOM('tiroir'));
  await p.click('[data-act="dev-valider"]');
  await p.waitForFunction(() => /Bureau créé depuis la demande|error/.test((document.querySelector('.pcl-tir:last-of-type') || document.body).innerHTML), null, { timeout: 60000 });
  await p.waitForTimeout(1200);
  const msg = await p.evaluate(() => { const e = document.querySelector('.pcl-tir .error, .pcl-tir .pcl-ok'); return e ? e.textContent.trim() : ''; });
  await p.locator('.pcl-tir').last().screenshot({ path: path.join(OUT, NOM('ecran') + '.png') }); console.log('✓', NOM('ecran'), '«', msg, '»');
  const trace = fs.readFileSync(TRACE, 'utf8').split('\n').filter(Boolean).map(l => JSON.parse(l));
  fs.unlinkSync(TRACE);   // le banc ne trace que tant que le fichier existe
  fs.writeFileSync(path.join(OUT, 'requetes-' + PASSE + '.json'), JSON.stringify({ demande: id, message: msg, appels: trace }, null, 1) + '\n');
  console.log(trace.map(t => t.compte + ' ' + t.m + ' ' + t.p + ' → ' + t.code).join('\n'));
  const err = p.err; await p.context().close(); await fetch(BASE + '/banc/clients-raz');
  return err;
}

const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
/** Les appels reçus par le TF Buddy simulé pendant la validation : le compte, la route, le code ; les écritures en gras. */
async function tableau(b, nom, R, titre) {
  const L = R.appels.filter(a => a.m !== 'GET');   // les lectures de l'écran (bureaux, tournées) n'y sont pas
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:14px/1.45 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    .b{padding:18px 22px;width:900px} h2{font-size:15px;margin:0 0 10px;font-weight:650} table{border-collapse:collapse;width:100%}
    th{font-weight:600;text-align:left;color:#6b645d;font-size:12.5px;padding:0 10px 6px 0;border-bottom:1px solid #e3ddd6}
    td{padding:7px 10px 7px 0;border-bottom:1px solid #efebe6;vertical-align:top} code{font:12.5px ui-monospace,Menlo,Consolas,monospace}
    .w{font-weight:650} .c{color:#8a1f2b;font-weight:600} .m{color:#2f6b3a} .g{color:#8a8178}</style>
    <div class="b"><h2>${esc(titre)}</h2><table><tr><th>Compte</th><th>Appel à TF Buddy</th><th>Corps</th><th>Réponse</th></tr>
    ${L.map(a => `<tr class="${a.m !== 'GET' ? 'w' : ''}"><td class="${a.compte === 'magasin' ? 'm' : 'c'}">${esc(a.compte)}</td><td><code>${esc(a.m + ' ' + a.p.replace(/\?.*$/, ''))}</code></td>`
      + `<td class="g"><code>${esc(a.corps ? JSON.stringify(a.corps.office ? { office: { id_company_client: a.corps.office.id_company_client, name: a.corps.office.name, tax_number: a.corps.office.tax_number } } : a.corps).slice(0, 90) : '')}</code></td><td>${a.code}</td></tr>`).join('')}</table>
    <p class="g" style="margin:10px 0 0">L’écran : « ${esc(R.message)} »</p></div>`;
  const ctx = await b.newContext({ viewport: { width: 944, height: 300 }, deviceScaleFactor: 2 });
  const p = await ctx.newPage(); await p.setContent(html);
  await p.locator('.b').screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); await ctx.close();
}
/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${2 * r.largeur}px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px;max-width:${r.largeur}px}
    img{display:block;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}" style="width:${c.l || r.largeur}px"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)) + 32, height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  if (PASSE === 'planche') {
    const A = JSON.parse(fs.readFileSync(path.join(OUT, 'requetes-avant.json'), 'utf8')), P = JSON.parse(fs.readFileSync(path.join(OUT, 'requetes-apres.json'), 'utf8'));
    await tableau(b, 'avant', A, 'Aujourd’hui : la société par le compte du cockpit, le bureau par celui du magasin');
    await tableau(b, 'apres', P, 'Proposé (B) : tout par le compte du magasin, les routes B2B du panel TF Buddy');
    await planche(b, {
      titre: '20 · Livraison › Bureaux › valider une demande : la société avec le compte du magasin',
      question: 'Banc, magasin 3, données fictives. Une demande sans TVA ; la TVA BE0999000222 est tapée à la validation, la société n’existe pas encore dans TF Buddy. Ce que reçoit le TF Buddy simulé, et avec quel compte.',
      largeur: 900,
      lignes: [
        [{ t: 'Aujourd’hui', s: 'la recherche et la création de la société partent avec le compte du cockpit (consultant)', f: 'avant.png' },
          { t: 'Proposé, variante B (recommandée)', s: 'la recherche et la création par les routes B2B du panel, au compte du magasin seul', f: 'apres.png' }],
        [{ t: 'L’écran, avant le clic (le même dans les deux cas)', s: 'la TVA tapée dans la demande', f: 'tiroir-avant.png' },
          { t: 'L’écran, après le clic (le même dans les deux cas)', s: 'le tiroir du bureau créé ; sans compte du magasin, le refus d’aujourd’hui, avant tout envoi', f: 'ecran-apres.png' }],
      ],
    }, 'planche.png');
  } else {
    const err = await passe(b);
    console.log(err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page');
    if (PASSE === 'code') {
      const R = JSON.parse(fs.readFileSync(path.join(OUT, 'requetes-code.json'), 'utf8')), W = R.appels.filter(a => a.m !== 'GET');
      await tableau(b, 'code', R, 'Codé (B) : tout par le compte du magasin, les routes B2B du panel TF Buddy');
      // Le contrôle : quatre écritures, toutes au compte du magasin ; la société par vat-lookup puis b2b/clients avec la seule TVA,
      // son numéro (créé au banc, dès 3000) donné au bureau, la personne reliée ensuite.
      const attendu = ['/panel/shops/3/b2b/clients/vat-lookup', '/panel/shops/3/b2b/clients', '/panel/shops/3/offices/onboard'];
      const bon = W.every(a => a.compte === 'magasin') && attendu.every((p, i) => W[i] && W[i].p === p) && JSON.stringify(W[0].corps) === JSON.stringify({ vat_number: TVA }) && JSON.stringify(W[1].corps) === JSON.stringify({ vat_number: TVA })
        && W[2].corps.office.id_company_client >= 3000 && W[3] && W[2].corps.office.id_company_client !== W[3].corps.client_id && /Bureau créé depuis la demande/.test(R.message);
      console.log(bon ? 'contrôle : la société et le bureau au compte du magasin seul' : 'CONTRÔLE EN ÉCHEC');
      if (!bon || err.length) { process.exitCode = 1; }
    }
  }
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
