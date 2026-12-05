/* Décision 11 de l'audit complet du 05/12/2026 (part 4, A6) : une note de crédit qui baisse un prix ou une remise (pas une
 * quantité) n'est pas recomposée au gabarit : le dashboard sert l'original de TF Buddy, pour la note et pour la facture
 * qui la porte. Proposé : une ligne par écart de total, et dessous, en gris, ce qui change (quantité, prix, remise).
 * Tout se joue au banc : TF Buddy simulé, magasin 3, données FICTIVES ; la note est créée par la route du cockpit sur la
 * facture 6008 du banc (remise à zéro d'abord), le PDF est celui que la route `factures/document` sert. Rien ne sort de
 * 127.0.0.1. Le PDF ne se voit pas dans la visionneuse sous Chromium sans écran : les images sont le rendu de sa page.
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 ALL_PROXY=http://127.0.0.1:9 \
 *     php -S 127.0.0.1:8740 panel/docs/maquettes/clients-panel/banc/banc.php &            (depuis la racine du dépôt)
 *   BANC_TMP=<dossier> node panel/docs/maquettes/decisions-audit-complet/11-note-credit-prix/capturer.cjs avant
 *   git apply <prototype-11.diff>     (le prototype, hors dépôt : factures.php, doc_magasin.php, le banc ; voir NOTE.md)
 *   BANC_TMP=<dossier> node …/capturer.cjs apres
 *   git apply -R <prototype-11.diff>
 *   BANC_TMP=<dossier> node …/capturer.cjs planche
 * Après le code (variante A, 05/12/2026) : `ETAPE=code node …/capturer.cjs` (ou `… code`), le prototype n'est plus à
 * appliquer : code.png (la note composée, le cadrage d'apres-A.png), code-facture.png (la facture qui la porte).
 * Images : avant.png (l'original servi : au banc un PDF témoin), apres-A.png et apres-B.png (la note composée, deux jeux de
 * colonnes), garde-fou.png (ce qui est vérifié, avec les chiffres lus), planche.png. Les PDF restent dans BANC_TMP. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), os = require('os'), { execFileSync } = require('child_process');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8740', TMP = path.join(process.env.BANC_TMP || os.tmpdir(), 'dec11');
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(BASE)) { throw new Error('le banc seulement (127.0.0.1)'); }
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const FACTURE = 6008;
// La note : un prix baissé, une quantité baissée, une remise accordée (les trois écarts que la règle doit dire).
const CHOIX = { Club: { pu: '5,70' }, 'Pain Doré': { q: 10 }, 'Jus d’orange pressé': { remise: '4,08' } };
const MOTIF = 'Prix du club revu, deux pains dorés non livrés, remise sur les jus.';
// Le cadre, en points de la page A4 : des références de la note à la ligne sous les totaux, d'une marge à l'autre. L'original
// du banc (un PDF témoin, sans tableau) est cadré sur son haut : même largeur, même hauteur.
const CADRE = { x: 30, y: 148, w: 535, h: 226 }, CADRE_TEMOIN = { x: 30, y: 24, w: 535, h: 226 };
const L = 860;                     // la largeur montrée (le cadre agrandi 1,6 fois)

const api = async (chemin, corps) => {
  const r = await fetch(BASE + '/api/cockpit' + chemin, { method: corps ? 'POST' : 'GET', headers: { 'X-TFB-Jeton': JETON, 'Content-Type': 'application/json' }, body: corps ? JSON.stringify(corps) : undefined });
  return { r, b: Buffer.from(await r.arrayBuffer()) };
};
const json = async (chemin, corps) => { const { r, b } = await api(chemin, corps); const j = JSON.parse(b.toString()); if (!r.ok) { throw new Error(chemin + ' : ' + r.status + ' ' + (j.error || '')); } return j; };
const eur = v => v.toFixed(2).replace('.', ',');
const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');

/** Le banc remis à zéro, la note créée par le cockpit ; ce que la facture était et ce qu'elle devient, ligne par ligne. */
async function note() {
  await fetch(BASE + '/banc/factures-raz');
  const avant = await json('/dashboard/factures/avoir?shop=3&id=' + FACTURE);
  const lignes = {};
  for (const l of avant.lignes) { if (CHOIX[l.nom]) { lignes[l.cle] = CHOIX[l.nom]; } }
  if (Object.keys(lignes).length !== Object.keys(CHOIX).length) { throw new Error('les lignes de la facture ' + FACTURE + ' du banc ont changé'); }
  const n = await json('/dashboard/factures/avoir', { shop: 3, id: FACTURE, motif: MOTIF, lignes });
  const apres = await json('/dashboard/factures/facture?shop=3&id=' + FACTURE);
  const ecarts = avant.lignes.map(l => { const a = apres.lignes.find(x => x.nom === l.nom); return { nom: l.nom, ecart: Math.round((l.total - (a ? a.total : 0)) * 100) / 100 }; });
  return { id: n.note, montant: n.montant, numero: apres.facture.corrections[0].numero, facture: apres.facture.numero, ecarts };
}
/** Un document servi par le cockpit : son fichier, s'il est composé, sa page rendue (le cadre). */
async function document_(q, nom, dir, C = CADRE) {
  const { r, b } = await api('/dashboard/factures/document?' + new URLSearchParams(Object.assign({ shop: 3 }, q)));
  if (!r.ok || b.subarray(0, 4).toString() !== '%PDF') { throw new Error(nom + ' : pas un PDF (' + r.status + ')'); }
  const f = path.join(dir, nom + '.pdf'); fs.writeFileSync(f, b);
  const dpi = Math.round(72 * L / C.w * 2), k = dpi / 72;   // deux pixels par point d'écran
  execFileSync('pdftoppm', ['-png', '-r', String(dpi), '-f', '1', '-l', '1', '-x', String(Math.round(C.x * k)), '-y', String(Math.round(C.y * k)), '-W', String(Math.round(C.w * k)), '-H', String(Math.round(C.h * k)), '-singlefile', f, path.join(dir, nom)], { stdio: ['ignore', 'pipe', 'ignore'] });
  return { fichier: (/filename="([^"]+)"/.exec(r.headers.get('content-disposition') || '') || [])[1] || '', compose: r.headers.get('x-document') === 'compose', image: path.join(dir, nom + '.png') };
}
/** Le serveur PHP du banc relit un fichier modifié au bout de 2 s (opcache) : après `git apply`, on attend qu'il l'ait vu. */
async function attendre(lire, bon) {
  let d = await lire();
  for (let i = 0; i < 8 && !bon(d); i++) { await new Promise(r => setTimeout(r, 1500)); d = await lire(); }
  return d;
}
const img = f => 'data:image/png;base64,' + fs.readFileSync(f).toString('base64');
async function image(html, largeur, sortie, dsf) {
  const b = await pw.chromium.launch();
  const ctx = await b.newContext({ viewport: { width: largeur, height: 60 }, deviceScaleFactor: dsf });
  await ctx.route('**/*', r => /^(data|about):/.test(r.request().url()) ? r.continue() : r.abort());   // rien ne sort
  const p = await ctx.newPage(); await p.setContent(html); await p.waitForTimeout(200);
  if (largeur === 0) { await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)), height: 60 }); }
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await b.close();
}
/** La page d'un document sous une ligne qui dit ce qui est servi. */
const piece = (d, dit, sous) => `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:13px/1.45 system-ui,-apple-system,"Segoe UI",sans-serif;color:#7a736a}
  p{margin:0;padding:10px 16px 0} p b{color:#2b2b2b;font-weight:650} p.s{padding-top:2px;padding-bottom:10px} code{font:12.5px ui-monospace,Menlo,Consolas,monospace;color:#2b2b2b}
  img{display:block;width:${L}px;border-top:1px solid #e6e0d8}</style><p><b>${dit}</b> · <code>${esc(d.fichier)}</code></p><p class="s">${sous}</p><img src="${img(d.image)}">`;

async function avant() {
  const dir = path.join(TMP, 'avant'); fs.mkdirSync(dir, { recursive: true });
  const n = await note();
  const d = await attendre(() => document_({ type: 'correction', id: n.id, facture: FACTURE }, 'note', dir, CADRE_TEMOIN), x => !x.compose);
  const f = await document_({ type: 'facture', id: FACTURE }, 'facture', dir);
  if (d.compose) { throw new Error('la note est déjà composée : le prototype est-il appliqué ? (git apply -R)'); }
  fs.writeFileSync(path.join(dir, 'etat.json'), JSON.stringify({ n, note: d, facture: f }));
  console.log('✓ avant :', n.numero, eur(n.montant), '€ |', d.fichier, d.compose ? 'composée' : 'original', '| la facture :', f.fichier, f.compose ? 'composée' : 'original');
  await image(piece(d, 'Servi aujourd’hui : l’original de TF Buddy', 'Au banc, l’original est un PDF témoin d’une ligne ; en ligne, c’est le PDF de TF Buddy, à sa mise en page.'), L, 'avant.png', 2);
}

async function apres() {
  const dir = path.join(TMP, 'apres'); fs.mkdirSync(dir, { recursive: true });
  const n = await note();
  const A = await attendre(() => document_({ type: 'correction', id: n.id, facture: FACTURE }, 'note-A', dir), x => x.compose);
  const B = await document_({ type: 'correction', id: n.id, facture: FACTURE, variante: 'B' }, 'note-B', dir);
  const f = await document_({ type: 'facture', id: FACTURE }, 'facture', dir);
  if (!A.compose || !B.compose) { throw new Error('la note n’est pas composée : le prototype est-il appliqué ? (git apply)'); }
  const polices = [...new Set(execFileSync('pdffonts', [path.join(dir, 'note-A.pdf')]).toString().split('\n').slice(2).map(l => l.split(/\s+/)[0]).filter(Boolean).map(x => x.replace(/^[A-Z]{6}\+/, '')))].sort();
  fs.writeFileSync(path.join(dir, 'etat.json'), JSON.stringify({ n, note: A, facture: f, polices }));
  console.log('✓ apres :', n.numero, eur(n.montant), '€ |', A.fichier, 'composée |', polices.join(', '), '| la facture :', f.fichier, f.compose ? 'composée' : 'original');
  await image(piece(A, 'Servi : la note composée', 'A · les colonnes de la facture : la ligne se recompte quand elle le peut (quantité × prix), sinon « — ».'), L, 'apres-A.png', 2);
  await image(piece(B, 'Servi : la note composée', 'B · trois colonnes : la désignation et ce qui change, la TVA, le total à déduire.'), L, 'apres-B.png', 2);
  // Le garde-fou, avec les chiffres lus : les écarts des lignes de la facture, le montant de la note dans TF Buddy.
  const somme = Math.round(n.ecarts.reduce((s, e) => s + e.ecart, 0) * 100) / 100;
  const gf = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:14px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    .b{width:${L - 48}px;padding:18px 24px 20px} h2{font-size:15px;margin:0 0 8px;font-weight:650} p{margin:0 0 6px} table{border-collapse:collapse;margin:8px 0 10px}
    td{padding:3px 28px 3px 0;border-bottom:1px solid #eee9e2} td.n{text-align:right;padding-right:0;font-variant-numeric:tabular-nums} tr.t td{border-bottom:0;font-weight:650} .g{color:#7a736a}</style>
    <div class="b"><h2>Le garde-fou reste</h2>
    <p>La note n’est composée que si les écarts des lignes de la facture, avant et après, retombent à 2 centimes près sur le montant de la note dans TF Buddy.</p>
    <table>${n.ecarts.filter(e => e.ecart !== 0).map(e => `<tr><td>${esc(e.nom)}</td><td class="n">${eur(e.ecart)} €</td></tr>`).join('')}
    <tr class="t"><td>Somme des écarts</td><td class="n">${eur(somme)} €</td></tr><tr class="t"><td>Montant de ${esc(n.numero)}</td><td class="n">${eur(n.montant)} €</td></tr></table>
    <p class="g">Aussi : une seule note sur la facture, aucune ligne qui monte, les mentions de l’émetteur et du client complètes. Sinon l’original de TF Buddy est servi, comme aujourd’hui.</p></div>`;
  await image(gf, L, 'garde-fou.png', 2);
}

async function code() {
  const dir = path.join(TMP, 'code'); fs.mkdirSync(dir, { recursive: true });
  const n = await note();
  const A = await document_({ type: 'correction', id: n.id, facture: FACTURE }, 'note', dir);
  const f = await document_({ type: 'facture', id: FACTURE }, 'facture', dir);
  if (!A.compose) { throw new Error('la note n’est pas composée'); }
  const polices = [...new Set(execFileSync('pdffonts', [path.join(dir, 'note.pdf')]).toString().split('\n').slice(2).map(l => l.split(/\s+/)[0]).filter(Boolean).map(x => x.replace(/^[A-Z]{6}\+/, '')))].sort();
  console.log('✓ code :', n.numero, eur(n.montant), '€ |', A.fichier, 'composée |', polices.join(', '), '| la facture :', f.fichier, f.compose ? 'composée' : 'original');
  await image(piece(A, 'Servi : la note composée', 'Les colonnes de la facture : la ligne se recompte quand elle le peut (quantité × prix), sinon « — ».'), L, 'code.png', 2);
  await image(piece(f, f.compose ? 'Servi : la facture qui porte la note, composée' : 'Servi : l’original de la facture', 'Ses lignes telles qu’émises.'), L, 'code-facture.png', 2);
}

async function planche() {
  const E = m => JSON.parse(fs.readFileSync(path.join(TMP, m, 'etat.json'), 'utf8')), a = E('avant'), p = E('apres');
  const c = (t, s, f) => `<div class="c"><p class="t">${t}</p><p class="s">${s}</p><img src="${img(path.join(OUT, f))}"></div>`;
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:26px 30px 6px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b;width:max-content}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 20px;font-size:15px;max-width:${2 * L + 24}px}
    .r{display:flex;gap:24px;margin-bottom:24px;align-items:flex-start} .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px}
    img{display:block;width:${L}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>11 · Factures : la note de crédit composée pour un prix ou une remise</h1>
    <p class="q">La note ${esc(a.n.numero)} (${eur(a.n.montant)} €) baisse un prix, une quantité et accorde une remise sur la facture ${esc(a.n.facture)}. Aujourd’hui seules les quantités se recomposent. Proposé : une ligne par écart de total et, dessous en gris, ce qui change. Banc, données fictives.</p>
    <div class="r">${c('Aujourd’hui', 'la note n’est pas recomposée : l’original de TF Buddy' + (a.facture.compose ? '' : ' ; pour la facture qui la porte aussi'), 'avant.png')}
      ${c('Proposé · A (recommandée)', 'les colonnes de la facture' + (p.facture.compose ? ' ; la facture qui porte la note est de nouveau composée' : ''), 'apres-A.png')}</div>
    <div class="r">${c('Ce qui ne change pas', 'la note n’est composée que si ses lignes retombent sur son montant', 'garde-fou.png')}
      ${c('Proposé · B', 'trois colonnes, les mêmes lignes', 'apres-B.png')}</div>`;
  await image(html, 0, 'planche.png', 1);
}

(async () => {
  const mode = process.env.ETAPE === 'code' ? 'code' : process.argv[2];
  if (mode === 'code') { await code(); return; }
  if (mode === 'avant') { await avant(); } else if (mode === 'apres') { await apres(); } else if (mode === 'planche') { await planche(); }
  else { console.log('usage : capturer.cjs avant | apres | planche'); process.exitCode = 2; }
})().catch(e => { console.error(e); process.exit(1); });
