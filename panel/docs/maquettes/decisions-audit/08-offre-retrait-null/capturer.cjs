/* Décision 08 de l'audit du 04/12/2026 (part 4, point 8) : le corps d'une offre en retrait. À la création, l'adresse et
 * les frais partent à null, comme le panel (OfferService::insert) ; à la modification, '' et 0. Faut-il aussi null sur le
 * PATCH ? Rien ne change à l'écran : les images sont les corps envoyés à TF Buddy. La création et la modification partent
 * au TF Buddy simulé du banc par la vraie route du cockpit (POST /exploitation/offres-client, ocCorps), données FICTIVES
 * (l'offre n° 412 du banc, en livraison, passe en retrait) ; les corps sont lus dans banc-offres-ecrit.json (le TMPDIR du
 * banc). Les variantes A (null) et B (champs absents, comme le formulaire de modification du panel) sont ce corps réécrit.
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8762 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   BANC_TMP=<le même dossier> node panel/docs/maquettes/decisions-audit/08-offre-retrait-null/capturer.cjs   (depuis la racine du dépôt)
 * Images : creation.png (POST /offers, référence), avant.png (PATCH aujourd'hui : '' et 0), apres-A.png (null),
 * apres-B.png (absents), planche.png. Rien à coder : le corps d'aujourd'hui est gardé. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), os = require('os');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8762', TMP = process.env.BANC_TMP || os.tmpdir();
const JOURNAL = path.join(TMP, 'banc-offres-ecrit.json'), LARGEUR = 600;
const CHAMPS = ['delivery_street', 'delivery_zip', 'delivery_city', 'delivery_cost'];

/** Une écriture du cockpit au banc ; rend ce qui est parti au TF Buddy simulé. */
async function ecrire(corps) {
  try { fs.unlinkSync(JOURNAL); } catch (e) { /* rien à effacer */ }
  const r = await fetch(BASE + '/api/cockpit/exploitation/offres-client', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(Object.assign({ shop: 3 }, corps)) });
  const j = await r.json();
  if (!r.ok) { throw new Error('banc : ' + r.status + ' ' + JSON.stringify(j)); }
  return JSON.parse(fs.readFileSync(JOURNAL, 'utf8')).at(-1);   // [méthode, corps] : la dernière écriture du journal (une liste depuis la décision 19 de l'audit complet)
}
const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
/** Le corps, une clé par ligne ; les quatre champs du retrait en couleur, les produits résumés. */
function corpsTexte(c, cls) {
  const l = Object.entries(c).map(([k, v]) => {
    const val = k === 'products' ? '[ … ' + v.length + ' ligne' + (v.length > 1 ? 's' : '') + ' … ]' : esc(JSON.stringify(v));
    const t = `  "${k}": ${val}`;
    return CHAMPS.includes(k) ? `<b class="${cls}">${t}</b>` : t;
  });
  return '{\n' + l.join(',\n') + '\n}';
}
async function texte(b, nom, titre, lignes) {
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:14px/1.5 system-ui,sans-serif;color:#2b2b2b}
    .b{width:${LARGEUR - 48}px;padding:20px 24px} h2{font-size:15px;margin:0 0 10px;font-weight:650} pre{margin:0;font:13px/1.55 ui-monospace,Menlo,Consolas,monospace;white-space:pre-wrap}
    .ko{color:#8a1f2b} .ok{color:#2f6b3a} .g{color:#8a8178} b{font-weight:600}</style><div class="b"><h2>${esc(titre)}</h2><pre>${lignes}</pre></div>`;
  const ctx = await b.newContext({ viewport: { width: LARGEUR, height: 200 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage(); await p.setContent(html);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); await ctx.close();
}
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:1900px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px;max-width:${r.largeur}px}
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

(async () => {
  await fetch(BASE + '/banc/offres-raz');
  // La création d'un retrait (fait le 04/12/2026) : null, comme le panel.
  const cree = await ecrire({ action: 'creer', offre: { nom: 'Réception du 18/12', description: '', conditions: '', jour: '2026-12-18', heure: '',
    retrait: true, livraison: { rue: '', cp: '', ville: '', frais: 0 }, clientId: 1003, lignes: [{ idProduit: 1610006, nom: 'Croissant', qte: 20, pu: 1.7, remiseValeur: null, remiseMontant: 0, remiseType: 1 }] } });
  // La modification : l'offre 412 (en livraison, rue de la Station 14, 15 €) passe en retrait ; ce qu'envoie l'écran.
  const lu = await (await fetch(BASE + '/api/cockpit/exploitation/offres-client?shop=3')).json();
  const o = lu.offres.find(x => x.id === 412);
  const modif = await ecrire({ action: 'modifier', id: 412, offre: { nom: o.nom, description: o.description, conditions: o.conditions, jour: o.jour, heure: o.heure || '',
    retrait: true, livraison: { rue: o.livraison.rue, cp: o.livraison.cp, ville: o.livraison.ville, frais: o.livraison.frais || 0 }, clientId: o.clientId } });
  const [mc, corpsC] = cree, cc = '/offers', [mm, corpsM] = modif, cm = '/offers/412';
  console.log('création :', JSON.stringify(corpsC)); console.log('modification :', JSON.stringify(corpsM));
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });

  await texte(b, 'creation', 'Créer une offre en retrait (fait)', `<span class="g">${mc} /api/v1${cc}</span>\n` + corpsTexte(corpsC, 'g'));
  await texte(b, 'avant', 'Modifier : l’offre passe en retrait (aujourd’hui)', `<span class="g">${mm} /api/v1${cm}</span>\n` + corpsTexte(corpsM, 'ok') +
    `\n\n<span class="g">Les types de la spécification (texte, nombre) ; l’ancienne adresse et les frais s’effacent.</span>`);
  const A = Object.assign({}, corpsM); CHAMPS.forEach(k => { A[k] = null; });
  await texte(b, 'apres-A', 'A · null, comme à la création', `<span class="g">${mm} /api/v1${cm}</span>\n` + corpsTexte(A, 'ko') +
    `\n\n<span class="ko">La spécification (OfferInput, le même schéma pour POST et PATCH) : delivery_street, _zip, _city en texte, null non prévu ; le panel n’envoie null qu’à la création, jamais en modification. Ne s’essaie pas sans écriture réelle.</span>`);
  const B = Object.assign({}, corpsM); CHAMPS.forEach(k => { delete B[k]; });
  await texte(b, 'apres-B', 'B · absents, comme le formulaire du panel', `<span class="g">${mm} /api/v1${cm}</span>\n` + corpsTexte(B, 'g') +
    `\n\n<span class="ko">TF Buddy garde « ${esc(o.livraison.rue)}, ${esc(o.livraison.cp)} ${esc(o.livraison.ville)} » et ${o.livraison.frais} € de frais sur une offre en retrait.</span>\n<span class="g">Le panel les éteint (disabled) ; il éteint aussi la case retrait décochée : il ne repasse pas une offre en livraison.</span>`);

  await planche(b, {
    titre: '08 · Offres : modifier une offre en retrait, null ou non ?',
    question: 'À la création, un retrait envoie null pour l’adresse et les frais, comme le panel. À la modification, le cockpit envoie \'\' et 0 ; faut-il aussi null ?',
    largeur: LARGEUR,
    lignes: [
      [{ t: 'Aujourd’hui · \'\' et 0 (recommandé : garder)', s: 'dans les types de la spécification ; efface l’ancienne adresse', f: 'avant.png' },
        { t: 'A · null', s: 'null n’est pas prévu par la spécification ; le panel ne l’envoie qu’à la création', f: 'apres-A.png' },
        { t: 'B · absents, comme le panel', s: 'l’ancienne adresse et les frais restent dans TF Buddy', f: 'apres-B.png' }],
      [{ t: 'Pour mémoire · la création', s: 'null, comme OfferService::insert du panel (fait le 04/12/2026)', f: 'creation.png' }],
    ],
  }, 'planche.png');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
