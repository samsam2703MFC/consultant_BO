/* Décision 06 de l'audit du 04/12/2026 (part 3, D5) : la quantité d'un produit à la pièce dans Nouvelle commande et
 * Modifier (Commandes › Préparation). Aujourd'hui un nombre entier ; le panel TF Buddy accepte 3 décimales pour tout.
 * Captures au banc, TF Buddy simulé, données FICTIVES. La commande « réelle » du banc (quantités entières) part au TF Buddy
 * simulé du banc pour lire le corps que le cockpit envoie (banc-preparation-ecrit.json, dans le TMPDIR du banc) ; la
 * variante A est l'écran réel modifié dans la page, et ce corps avec 1,5 : le code du dashboard n'est pas touché.
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8762 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   BANC_TMP=<le même dossier> node panel/docs/maquettes/decisions-audit/06-quantite-piece/capturer.cjs   (depuis la racine du dépôt)
 * Images : avant.png (1,5 refusé : « un nombre entier de pièces », rien ne part ; c'est aussi l'option B), apres-A.png
 * (1,5 accepté), requete-avant.png / requete-A.png (ce qui part à TF Buddy), planche.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), os = require('os');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8762', TMP = process.env.BANC_TMP || os.tmpdir();
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const CADRE = { x: 250, y: 140, width: 1190, height: 500 };
const LIGNES = [['croissant', '12'], ['tradition', '1,5']];

async function page(b) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 1, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => {
    localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 }));
    localStorage.setItem('pco-vue:3', 'preparation');
  }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob|file):/.test(u) ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    return r.continue();   // le banc seul : ses écritures vont au TF Buddy simulé
  });
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  p.lu = async () => { await p.waitForSelector('.prp-module .cai', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('.prp-module .cai-fil') && !/Lecture /.test((document.querySelector('.prp-module .cai-vide') || {}).innerText || ''), null, { timeout: 60000 }); };
  p.clic = async s => { await p.click('.prp-module ' + s); await p.lu(); };
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=commandes', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.lu();
  return p;
}
/** Nouvelle commande : un client fictif du banc, le retrait ce soir, les lignes données. */
async function saisir(p, L) {
  await p.clic('[data-act="nouvelle"]');
  await p.fill('.prp-module #prp-cq', 'gill'); await p.waitForSelector('.prp-module .prp-res [data-act="cl-choisir"]', { timeout: 30000 });
  await p.clic('.prp-res [data-act="cl-choisir"] >> nth=0');
  await p.fill('.prp-module #prp-rh', '21:30');
  for (const [q, n] of L) {
    await p.fill('.prp-module #prp-pq', q); await p.waitForSelector('.prp-module .prp-res [data-act="l-ajouter"]', { timeout: 30000 });
    await p.click('.prp-module .prp-res [data-act="l-ajouter"] >> nth=0');
    const i = (await p.$$('.prp-module input.prp-n')).length - 1;
    await p.fill(`.prp-module input.prp-n[data-l="${i}"]`, n);
  }
  await p.waitForTimeout(400);
}
const photo = async (p, nom) => { await p.waitForTimeout(300); await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: CADRE }); console.log('✓', nom); };

/** Un bloc de texte sobre (une requête), rendu en image de la largeur donnée. */
async function texte(b, nom, titre, lignes, largeur) {
  const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:14px/1.5 system-ui,sans-serif;color:#2b2b2b}
    .b{width:${largeur - 48}px;padding:20px 24px} h2{font-size:15px;margin:0 0 10px;font-weight:650} pre{margin:0;font:13.5px/1.55 ui-monospace,Menlo,Consolas,monospace;white-space:pre-wrap}
    .ko{color:#8a1f2b} .ok{color:#2f6b3a} .g{color:#8a8178}</style><div class="b"><h2>${esc(titre)}</h2><pre>${lignes}</pre></div>`;
  const ctx = await b.newContext({ viewport: { width: largeur, height: 200 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage(); await p.setContent(html);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); await ctx.close();
}

/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px}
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
  await fetch(BASE + '/banc/preparation-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const erreurs = [];

  // Avant (et B) : « 1,5 » en rouge ; « Créer » : le cockpit refuse (400), rien ne part à TF Buddy.
  let p = await page(b);
  await saisir(p, LIGNES);
  const envoi = p.waitForResponse(r => /\/dashboard\/preparation\/creer/.test(r.url()));
  await p.click('.prp-module [data-act="s-ok"]');
  const rep = await envoi; const refus = await rep.json(); await p.waitForTimeout(800);
  await photo(p, 'avant');
  const nomPain = await p.evaluate(() => { const i = document.querySelector('.prp-module input.prp-n[data-l="1"]'); return i ? i.closest('tr').querySelector('td').innerText.split('\n')[0].trim() : ''; });
  erreurs.push(...p.err); await p.context().close();

  // A : la même saisie acceptée (3 décimales) : ni rouge ni refus.
  p = await page(b);
  await saisir(p, LIGNES);
  await p.evaluate(() => { if (document.activeElement) { document.activeElement.blur(); } }); await p.waitForTimeout(400);
  await p.evaluate(() => { document.querySelectorAll('.prp-module .prp-mauvais').forEach(x => x.classList.remove('prp-mauvais')); });
  await photo(p, 'apres-A');
  // Le corps réel que le cockpit envoie (quantités entières, le seul qui passe aujourd'hui), lu au TF Buddy simulé.
  const f = path.join(TMP, 'banc-preparation-ecrit.json');
  try { fs.unlinkSync(f); } catch (e) { /* rien à effacer */ }
  await p.fill('.prp-module input.prp-n[data-l="1"]', '2');
  await p.click('.prp-module [data-act="s-ok"]'); await p.waitForTimeout(2500);
  erreurs.push(...p.err); await p.context().close();
  const J = JSON.parse(fs.readFileSync(f, 'utf8')), [m, chemin, corps] = J.filter(x => x[1] === '/client-orders').pop();
  const ligne = (l, q) => {
    const tot = Math.round(q * l.unit_gross_price * 100) / 100;
    return `    { "id_product": ${l.id_product}, "name": "${l.name}", <b class="${q % 1 ? 'ok' : ''}">"quantity": ${q}</b>, "unit_gross_price": ${l.unit_gross_price},\n      "item_tax_perc": ${l.item_tax_perc}, "item_discount_value": ${l.item_discount_value}, "total_gross_value_after_discount": ${tot}, … }`;
  };
  const tete = `<span class="g">${m} /api/v1${chemin}   (le compte TF Buddy du magasin)</span>\n{ "id_shop": ${corps.id_shop}, "id_client": ${corps.id_client}, "pick_up_datetime": "${corps.pick_up_datetime}", …,\n  "products": [\n`;
  await texte(b, 'requete-avant', 'Ce qui part à TF Buddy : rien',
    `<span class="g">POST /dashboard/preparation/creer   (le cockpit)</span>\n… "lignes": [{ "quantite": "12" }, { "quantite": "1.5" }] …\n\n<span class="ko">400 « ${refus.error} »</span>\n\nLa commande n’est pas créée ; « 1 » ou « 2 » passent.`, 1190);
  await texte(b, 'requete-A', 'Ce qui part à TF Buddy : la quantité telle quelle (comme le panel)',
    tete + ligne(corps.products[0], corps.products[0].quantity) + ',\n' + ligne(corps.products[1], 1.5) + '\n  ] }\n\n<span class="g">À la Préparation (fiche, détail, « à produire »), 1,5 s’écrit aujourd’hui « 2 » ou « 1 » : à changer aussi.</span>', 1190);

  await planche(b, {
    titre: '06 · Commandes › Nouvelle commande : la quantité d’un produit à la pièce',
    question: 'Le dashboard veut un nombre entier pour un produit à la pièce (TF Buddy : is_piece_based, pas is_divisible) ; au poids ou divisible, 3 décimales. Le panel TF Buddy accepte 3 décimales partout (min et pas 0,001).',
    largeur: 1190,
    lignes: [
      [{ t: 'Avant = B · un entier, noté comme voulu (recommandé)', s: '« ' + nomPain + ' 1,5 » en rouge ; « Créer » est refusé, rien ne part', f: 'avant.png' },
        { t: 'A · 3 décimales, comme le panel', s: '« 1,5 » accepté ; le montant suit (1,5 × le prix)', f: 'apres-A.png' }],
      [{ t: 'Ce qui part · avant et B', s: 'le refus vient du cockpit (prpSaisie), TF Buddy ne reçoit rien', f: 'requete-avant.png' },
        { t: 'Ce qui part · A', s: 'POST /client-orders, le corps lu au TF Buddy simulé, la quantité 1,5', f: 'requete-A.png' }],
    ],
  }, 'planche.png');
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
