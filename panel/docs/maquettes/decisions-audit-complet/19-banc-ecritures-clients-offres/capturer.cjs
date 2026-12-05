/* Décision 19 de l'audit complet du 05/12/2026 (part 6, A8) : le banc garde toutes les écritures des clients et des offres.
 * Le banc est le TF Buddy simulé (panel/docs/maquettes/clients-panel/banc/). Le script écrit par les VRAIES routes du cockpit
 * (le compte fictif du magasin), puis relit ce que l'écran relirait. Données FICTIVES ; rien ne sort de 127.0.0.1.
 *
 * Le banc (depuis la racine du dépôt) :
 *   TMPDIR=<dossier> HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 ALL_PROXY=http://127.0.0.1:9 BANC_ACCES=panel \
 *   PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8770 panel/docs/maquettes/clients-panel/banc/banc.php &
 * Trois passes (le MÊME TMPDIR : le journal des offres, banc-offres-ecrit.json, y est relu) :
 *   TMPDIR=<dossier> BANC=http://127.0.0.1:8770 node …/capturer.cjs avant     le banc d'aujourd'hui → releve-avant.json, offres-avant.png
 *   (le prototype hors commit appliqué : git apply …/prototype.diff)
 *   TMPDIR=<dossier> BANC=http://127.0.0.1:8770 node …/capturer.cjs apres     le banc proposé → releve-apres.json, offres-apres.png
 *   node …/capturer.cjs planche                                               avant.png, apres.png (les relevés), planche.png
 * Le banc codé (05/12/2026) : `capturer.cjs code` → releve-code.json, code.png (le relevé, cadré comme apres.png),
 * code-offres.png (l'écran Vendre › Offres, cadré comme offres-apres.png).
 * Chaque passe remet les clients et les offres du banc à zéro (/banc/clients-raz, /banc/offres-raz), avant et après. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), os = require('os');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8770', API = BASE + '/api/cockpit', PASSE = process.argv[2] || 'avant';
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(BASE)) { throw new Error('le banc est sur 127.0.0.1'); }
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_shop: 3, id_owner: 57 }) + '.banc-magasin';
const H = { 'Content-Type': 'application/json', Accept: 'application/json', 'X-TFB-Jeton': JETON };
const JOURNAL = path.join(process.env.TMPDIR || os.tmpdir(), 'banc-offres-ecrit.json');
const get = async p => (await fetch(API + p, { headers: H })).json();
const post = async (p, b) => { const r = await fetch(API + p, { method: 'POST', headers: H, body: JSON.stringify(Object.assign({ shop: 3 }, b)) }); return { code: r.status, j: await r.json() }; };
const raz = async () => { await fetch(BASE + '/banc/clients-raz'); await fetch(BASE + '/banc/offres-raz'); };
const eur = v => v == null ? '—' : Number(v).toLocaleString('fr-BE').replace(/[\u202f\u00a0]/g, ' ') + ' €';
const offreClient = (L, id) => { const o = (L.offres || []).find(x => x.id === id); return o ? (o.client ? o.client.nom : 'sans client') : 'offre absente'; };

/** Les écritures, puis ce qui se relit. Chaque ligne : ce qu'on écrit, la route de TF Buddy, où on relit, ce qui est relu. */
async function releve() {
  await raz();
  const L = [];
  const ligne = (quoi, route, ou, attendu, lu, w) => L.push({ quoi, route, ou, attendu, lu: String(lu), ok: String(lu) === String(attendu), ecrit: w.code === 200 && w.j.ok !== false });
  // 1. Un particulier créé.
  let w = await post('/dashboard/clients/client', { action: 'creer', champs: { name: 'Zoé', surname: 'Fictive', phone: '0470 11 22 33', email: 'zoe.fictive@exemple.be' } });
  const idZ = w.j.id;
  let l = await get('/dashboard/clients/particuliers?shop=3&q=Fictive&frais=1');
  ligne('Créer le particulier « Zoé Fictive »', 'POST /shops/3/clients', 'Particuliers, recherche « Fictive »', 'Zoé Fictive', (l.clients || []).map(c => c.nom).join(', ') || 'aucun', w);
  // 2. Une entreprise créée.
  w = await post('/dashboard/clients/client', { action: 'creer', entreprise: true, champs: { tax_number: 'BE0999000222', company_name: 'Traiteur Exemple SRL', email: 'compta@traiteur-exemple.be' } });
  const idT = w.j.id;
  l = await get('/dashboard/clients/entreprises?shop=3&frais=1');
  ligne('Créer l’entreprise « Traiteur Exemple SRL »', 'POST /shops/3/clients {vat_number}', 'Entreprises B2B, la liste', 'Traiteur Exemple SRL', (l.entreprises || []).some(e => e.id === idT) ? 'Traiteur Exemple SRL' : 'absente (' + l.total + ' entreprises)', w);
  // 3. Le profil commercial d'une entreprise.
  w = await post('/dashboard/clients/client', { action: 'profil', id: 800, champs: { score: 'C', creditActif: true, creditLimite: 900 } });
  let f = await get('/dashboard/clients/fiche?shop=3&id=800');
  ligne('Profil de Hainaut Assurances : score C, crédit 900 €', 'PATCH /shops/3/clients/800', 'Fiche de l’entreprise', 'C · 900 €', f.profil ? f.profil.score + ' · ' + eur(f.profil.creditLimite) : '—', w);
  // 4. La remise d'une entreprise (compte du magasin).
  w = await post('/dashboard/clients/client', { action: 'modifier', id: 800, champs: { remise: '7,5' } });
  f = await get('/dashboard/clients/fiche?shop=3&id=800');
  ligne('Remise de Hainaut Assurances : 7,5 %', 'PATCH /panel/shops/3/b2b/clients/800', 'Fiche de l’entreprise', '7,5 %', String(f.client.personal_discount_percent).replace('.', ',') + ' %', w);
  // 5. L'e-mail d'une entreprise.
  w = await post('/dashboard/clients/client', { action: 'modifier', id: 800, champs: { email: 'factures@hainaut-exemple.be' } });
  f = await get('/dashboard/clients/fiche?shop=3&id=800');
  ligne('E-mail de Hainaut Assurances', 'PATCH /clients/800', 'Fiche de l’entreprise', 'factures@hainaut-exemple.be', f.client.email, w);
  // 6. L'e-mail d'un particulier (déjà gardé aujourd'hui).
  w = await post('/dashboard/clients/client', { action: 'modifier', id: 1003, champs: { email: 'laura.nouvelle@exemple.be' } });
  f = await get('/dashboard/clients/fiche?shop=3&id=1003');
  ligne('E-mail d’un particulier (n° 1003)', 'PATCH /clients/1003', 'Fiche du particulier', 'laura.nouvelle@exemple.be', f.client.email, w);
  // 7. Une offre pour le particulier créé.
  w = await post('/exploitation/offres-client', { action: 'creer', offre: { nom: 'Réunion du 18/12', clientId: idZ, jour: '2026-12-18', heure: '12:00', retrait: true, lignes: [{ idProduit: 2300007, qte: 10, pu: 5.2, nom: 'Boulette Liégoise' }] } });
  const idO = w.j.id;
  let o = await get('/exploitation/offres-client?shop=3');
  ligne('Offre « Réunion du 18/12 » pour Zoé Fictive', 'POST /offers {id_client}', 'Offres, la liste', 'Zoé Fictive', offreClient(o, idO), w);
  // 8. Le client d'une offre changé.
  w = await post('/exploitation/offres-client', { action: 'modifier', id: 412, offre: { clientId: idT } });
  o = await get('/exploitation/offres-client?shop=3');
  ligne('Offre n° 412 : le client devient Traiteur Exemple SRL', 'PATCH /offers/412 {id_client}', 'Offres, la liste', 'Traiteur Exemple SRL', offreClient(o, 412), w);
  // 9. Le journal des écritures d'offres du banc (ce que les scripts de capture relisent).
  let J = []; try { J = JSON.parse(fs.readFileSync(JOURNAL, 'utf8')); } catch (e) { /* pas de journal */ }
  const n = Array.isArray(J) && J.length && Array.isArray(J[0]) ? J.length : (Array.isArray(J) && J.length ? 1 : 0);
  L.push({ quoi: 'Les deux écritures d’offres (7 et 8)', route: 'journal du banc, banc-offres-ecrit.json', ou: 'le fichier, relu par les scripts de capture', attendu: '2 écritures', lu: n + ' écriture' + (n > 1 ? 's' : '') + (n === 1 ? ' (la dernière)' : ''), ok: n === 2, ecrit: true });
  return { L, idZ, idT, idO };
}

/** L'écran Vendre › Offres après les écritures 7 et 8 (le vrai offres.js servi par le banc). */
async function ecranOffres(b, nom) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); localStorage.setItem('db.tutoVu', '1'); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return u.startsWith(BASE + '/') || /^(data|blob):/.test(u) ? r.fallback() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { mode: 'ouvert', connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (!/^\/(exploitation\/(offres-client|promos-magasin)|dashboard\/(clients|tfb))/.test(pa)) { return r.fulfill({ status: 404, json: { error: 'banc : hors des Offres' } }); }
    return r.fallback();
  });
  const p = await ctx.newPage();
  const err = []; p.on('pageerror', e => err.push(e.message));
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=offres', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForFunction(() => /Réunion du 18\/12/.test(document.body.innerText), null, { timeout: 60000 });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(800);
  // La liste des offres seule (la table qui porte les deux offres écrites).
  const t = p.locator('table', { hasText: 'Réunion du 18/12' }).first();
  await t.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom);
  await ctx.close();
  return err;
}

const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
/** Un relevé en tableau : l'écriture, la route, ce qui se relit (en rouge quand ce n'est pas ce qui a été écrit). */
async function tableau(b, nom, L, titre) {
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:14px/1.45 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    .b{padding:18px 22px;width:1000px} h2{font-size:15px;margin:0 0 10px;font-weight:650} table{border-collapse:collapse;width:100%}
    th{font-weight:600;text-align:left;color:#6b645d;font-size:12.5px;padding:0 10px 6px 0;border-bottom:1px solid #e3ddd6}
    td{padding:7px 10px 7px 0;border-bottom:1px solid #efebe6;vertical-align:top} code{font:12px ui-monospace,Menlo,Consolas,monospace;color:#6b645d}
    .ko{color:#8a1f2b;font-weight:600} .ok{color:#2f6b3a} .n{color:#8a8178;width:22px}</style>
    <div class="b"><h2>${esc(titre)}</h2><table><tr><th></th><th>Écriture</th><th>Relue dans</th><th>Relu</th></tr>
    ${L.map((r, i) => `<tr><td class="n">${i + 1}</td><td>${esc(r.quoi)}<br><code>${esc(r.route)}</code></td><td>${esc(r.ou)}</td><td class="${r.ok ? 'ok' : 'ko'}">${esc(r.lu)}</td></tr>`).join('')}</table></div>`;
  const ctx = await b.newContext({ viewport: { width: 1044, height: 300 }, deviceScaleFactor: 2 });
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
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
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
    const A = JSON.parse(fs.readFileSync(path.join(OUT, 'releve-avant.json'), 'utf8')), P = JSON.parse(fs.readFileSync(path.join(OUT, 'releve-apres.json'), 'utf8'));
    const ko = R => R.L.filter(r => !r.ok).length;
    await tableau(b, 'avant', A.L, `Aujourd’hui : ${A.L.length - ko(A)} relue${A.L.length - ko(A) > 1 ? "s" : ""} sur ${A.L.length}`);
    await tableau(b, 'apres', P.L, `Le banc proposé : ${P.L.length - ko(P)} relue${P.L.length - ko(P) > 1 ? 's' : ''} sur ${P.L.length}`);
    await planche(b, {
      titre: '19 · Le banc garde toutes les écritures des clients et des offres',
      question: 'Le TF Buddy simulé du banc, magasin 3 (fictif). Huit écritures par les vraies routes du cockpit, avec le compte du magasin, puis la relecture que fait l’écran. En rouge : ce qui ne se relit pas comme écrit.',
      largeur: 1000,
      lignes: [
        [{ t: 'Aujourd’hui', s: 'TF Buddy répond « fait » à chaque écriture ; la relecture montre l’état de départ', f: 'avant.png' },
          { t: 'Proposé', s: 'les créations, le profil, la fiche d’une entreprise et le client d’une offre se relisent ; le journal garde tout', f: 'apres.png' }],
        [{ t: 'Aujourd’hui · Vendre › Offres', s: 'l’offre de Zoé Fictive sans client ; la 412 garde son ancien client', f: 'offres-avant.png' },
          { t: 'Proposé · Vendre › Offres', s: 'les deux clients écrits', f: 'offres-apres.png' }],
      ],
    }, 'planche.png');
  } else {
    const R = await releve();
    fs.writeFileSync(path.join(OUT, 'releve-' + PASSE + '.json'), JSON.stringify(R, null, 1) + '\n');
    console.log(R.L.map((r, i) => (i + 1) + '. ' + (r.ok ? 'relu ' : 'PAS RELU ') + r.quoi + ' → ' + r.lu).join('\n'));
    const ko = R.L.filter(r => !r.ok).length;
    if (PASSE === 'code') { await tableau(b, 'code', R.L, `Le banc codé : ${R.L.length - ko} relue${R.L.length - ko > 1 ? 's' : ''} sur ${R.L.length}`); }
    const err = await ecranOffres(b, PASSE === 'code' ? 'code-offres' : 'offres-' + PASSE);
    await raz();
    console.log(err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page');
    if (PASSE === 'code' && (ko || err.length)) { process.exitCode = 1; }
  }
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
