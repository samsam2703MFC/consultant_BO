/* Maquette « En faire un post » (10/12/2026, question 3 de cette maquette ; Sam : « Maquette du bouton post »).
 * L'avant est l'écran codé et en ligne (l'affiche rendue, sans lien vers un post), joué au banc comme capturer-code.cjs.
 * L'après est dessiné DANS la vraie page (HTML et CSS injectés) : rien de ce qu'il montre n'est codé.
 * Le visuel 4:5 est un vrai rendu du moteur de Troop fait au banc (rendre_post.php) ; textes, jours et date sont fictifs.
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   php panel/docs/maquettes/cm-visuels-reseaux/rendre_affiche.php <buche.jpg> <dossier>
 *   php panel/docs/maquettes/cm-visuels-reseaux/rendre_post.php <buche.jpg> <dossier>
 *   node panel/docs/maquettes/cm-visuels-reseaux/capturer-post.cjs <banc> <dossier>
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, DOS = process.argv[2], RENDUS = process.argv[3], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099);
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
if (!DOS || !RENDUS) { console.error('usage : node capturer-post.cjs <banc> <dossier des rendus>'); process.exit(2); }

const BUDGET = { lu: true, mois: '2026-12', moisNom: 'décembre', budget: 500, depense: 94, reste: 406, pct: 19, epuise: false, revient: '1ᵉʳ janvier',
  detail: { questions: 31, textes: 12, pub: 45, voix: 0, affiches: 6 } };
const REPONSE = { titre: 'Votre affiche des bûches', resume: 'Je compose votre affiche A1 des bûches de fêtes, aux couleurs de la marque. Dites-moi si vous voulez une autre photo ou un autre texte.',
  chiffres: [], points: [], priorites: [], conclusion: '', suites: [], visuels: [], sources: [], sansReponse: false };
const AFFICHE = { question: 501, titre: 'Bûches de fêtes', phrase: 'Les bûches en grand, la commande avant le 22/12.', format: 'a1',
  formats: { a4: { nom: 'A4', taille: '210 × 297 mm', ko: 548 }, a3: { nom: 'A3', taille: '297 × 420 mm', ko: 549 }, a1: { nom: 'A1', taille: '594 × 841 mm', ko: 550 } },
  apercu: { l: 620, h: 877 } };

async function ouvrir(b) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(fs.readFileSync(path.join(DOS, 'equipe.json'), 'utf8')); E.magasin = 'Magasin démo'; E.agents.forEach(a => { a.mesureA = '15:25'; });
    return r.fulfill({ status: 200, json: E }); });
  await ctx.route('**/api/cockpit/assistant/magasin/budget*', r => r.fulfill({ status: 200, json: BUDGET }));
  await ctx.route(u => /\/api\/cockpit\/assistant\/magasin$/.test(u.pathname), r => r.request().method() !== 'POST' ? r.fallback()
    : r.fulfill({ status: 200, json: { reponse: REPONSE, question: 501, luLe: '2026-12-10 15:25:00', modele: 'banc', ton: 'community-manager',
      agent: { id: 'community-manager', nom: 'Community manager' }, budget: BUDGET, affiche: { format: 'a1', demande: 'Les bûches de fêtes, commande avant le 22/12' } } }));
  await ctx.route('**/api/cockpit/assistant/magasin/affiche', r => r.fulfill({ status: 200, json: { affiche: AFFICHE, budget: BUDGET } }));
  await ctx.route('**/api/cockpit/assistant/magasin/affiche/fichier*', r => { const f = new URL(r.request().url()).searchParams.get('f');
    return r.fulfill({ status: 200, contentType: f === 'png' ? 'image/png' : 'application/pdf', body: fs.readFileSync(path.join(RENDUS, f === 'png' ? 'affiche.png' : 'affiche.pdf')) }); });
  await ctx.route('**/banc-post.png', r => r.fulfill({ status: 200, contentType: 'image/png', body: fs.readFileSync(path.join(RENDUS, 'post.png')) }));
  const p = await ctx.newPage(); p.err = [];
  p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
  await p.addStyleTag({ content: '.tu-annonce, .db-maj { display: none !important; }' });
  return p;
}

// Le bloc « Le post » dessiné pour la maquette : mêmes jetons et mêmes pièces que l'écran (le calendrier des posts, .ia-cal ; le tableau, .ia-aff-k).
const CSS = `
.mq-p{margin-top:16px;padding-top:14px;border-top:1px solid var(--color-border-tertiary)}
.mq-p h4{margin:0 0 12px;font-size:15px;font-weight:400;color:var(--ink)}.mq-p h4 span{font-size:12px;color:var(--muted);margin-left:8px}
.mq-g{display:grid;grid-template-columns:210px minmax(0,1fr);gap:22px;align-items:start}.mq-d{min-width:0}
.mq-v{border:1px solid var(--line);border-radius:8px;overflow:hidden;background:var(--color-creme)}.mq-v img{display:block;width:100%;height:auto}
.mq-d h5{margin:0 0 8px;font-size:13px;font-weight:400}.mq-d h5 .m{font-size:12px;color:var(--muted);margin-left:6px}
.mq-tx{display:grid;gap:6px;margin-bottom:14px}
.mq-tx label{display:grid;grid-template-columns:18px 1fr;gap:8px;align-items:start;border:1px solid var(--color-border-tertiary);border-radius:8px;padding:7px 12px;font-size:12.5px;line-height:1.45;color:var(--ink);cursor:pointer}
.mq-tx label.on{border-color:var(--accent);background:var(--accent-soft)}
.mq-tx i{width:12px;height:12px;margin-top:3px;border:1px solid var(--muted);border-radius:3px;display:block}.mq-tx label.on i{border-color:var(--accent);background:var(--accent)}
.mq-r{display:grid;grid-template-columns:auto minmax(0,1fr);gap:22px;align-items:start}.mq-r .ia-aff-k{margin-top:0}.mq-r .ia-aff-k td:first-child{width:72px}
.mq-r .m{font-size:12px;color:var(--muted)}
.mq-b{display:flex;align-items:center;justify-content:space-between;gap:14px;margin-top:14px;padding-top:12px;border-top:1px solid var(--color-border-tertiary)}
.mq-b .m{font-size:12px;color:var(--muted);max-width:520px}.mq-b .bb{display:flex;gap:8px;flex:none}
.mq-ok{font-size:13px;color:var(--green)}.mq-ok + .m{display:block;margin-top:2px}
.mq-lien{border:0;background:none;padding:0;font:inherit;font-size:13px;color:var(--accent);text-decoration:underline;text-underline-offset:2px;cursor:pointer}
.mq-att{font-size:13px;color:var(--prize-ink)}
.mq-r .ia-cal{grid-template-columns:repeat(7,36px)}.mq-r .ia-cal button{height:30px}
.mq-v.att{aspect-ratio:4/5;animation:ia-aff-p 1.6s ease-in-out infinite}
`;
const TEXTES = [
  'Nos bûches de fêtes sont arrivées. Praliné, chocolat ou framboise : commandez la vôtre avant le 22 décembre, en magasin ou sur latelierby.be.',
  'Pour Noël, la bûche se réserve. Trois parfums, préparés à Corbais. Commandes jusqu’au 22/12.',
  'Praliné, chocolat, framboise : laquelle sera sur votre table ? Réservez-la avant le 22/12 à L’Atelier by Corbais.'];
function calendrier() {
  // Décembre 2026 : du lundi 7 au dimanche 27. Aujourd'hui jeudi 10 ; le délai du réseau (24 h) ouvre le 11. Le 25 : fermé par le réseau.
  const prevus = { 12: 1, 16: 1, 19: 1 };
  let h = ['lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.'].map(j => `<span>${j}</span>`).join('');
  for (let d = 7; d <= 27; d++) {
    if (d < 11) { h += `<button type="button" class="x" disabled>${d}</button>`; continue; }
    if (d === 25) { h += `<button type="button" class="x" disabled title="fermé par le réseau (Noël)">${d}</button>`; continue; }
    h += `<button type="button" class="${d === 14 ? 'on' : (prevus[d] ? 'p' : '')}">${d}</button>`;
  }
  return `<div class="ia-cal">${h}</div>`;
}
function blocPost(etat) {
  const vis = etat === 'compose' ? '<div class="mq-v att" aria-hidden="true"></div>' : '<div class="mq-v"><img src="/banc-post.png" alt="Le post « Bûches de fêtes », 4:5"></div>';
  const tx = TEXTES.map((t, i) => `<label class="${i === 0 ? 'on' : ''}"><i></i><span>${t}</span></label>`).join('');
  const pied = etat === 'fait'
    ? `<div><span class="mq-ok">Programmé lundi 14 décembre à 11:00 · Facebook et Instagram</span><span class="m">Compté dans le quota de la semaine : 2 posts sur 3.</span></div><span class="bb"><button type="button" class="mq-lien">Voir dans Réseaux sociaux ›</button></span>`
    : etat === 'compose'
      ? `<span class="mq-att">Je décline votre affiche au format des réseaux (4:5) et j’écris trois textes…</span><span class="bb"><button type="button" class="db-btn">Annuler</button></span>`
      : `<span class="m">Troop a décliné l’affiche au format des réseaux : une composition de plus, comptée au budget IA. Rien ne part sans votre clic.</span><span class="bb"><button type="button" class="db-btn">Annuler</button><button type="button" class="db-btn prim">Programmer ce post</button></span>`;
  const corps = etat === 'compose' ? `<div class="mq-d"><p class="mq-att" style="margin:0">Comptez une minute.</p></div>` : `<div class="mq-d">
      <h5>Le texte <span class="m">écrit par Troop, au ton de la marque</span></h5><div class="mq-tx">${tx}</div>
      <div class="mq-r"><div><h5>Quel jour ?</h5>${calendrier()}<p class="m" style="margin:8px 0 0">Lundi 14 décembre à 11:00 · Facebook et Instagram · semaine du 14 : 1 post sur 3<br>L’heure, les réseaux et la validation sont ceux des règles du réseau (aujourd’hui : sans validation).</p></div></div>
    </div>`;
  return `<div class="mq-p"><h4>Le post<span>au format des réseaux · Facebook et Instagram</span></h4><div class="mq-g">${vis}${corps}</div><div class="mq-b">${pied}</div></div>`;
}

const photo = async (p, nom, sel) => {
  await p.waitForTimeout(500); await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 880);
  if (sel) { await p.locator(sel).first().scrollIntoViewIfNeeded(); await p.evaluate(s => { const e = document.querySelector(s); window.scrollBy(0, e.getBoundingClientRect().top - 110); }, sel); await p.waitForTimeout(300); }
  await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom, p.err.length ? p.err : '');
};

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const p = await ouvrir(b);
  await p.waitForSelector('#db-ia-page .ag-g', { timeout: 60000 });
  await p.locator('#db-ia-page [data-iaagent="community-manager"]').first().click();
  await p.locator('#db-ia-page [data-iaform] input').fill('Fais-moi une affiche A1 pour les bûches');
  await p.locator('#db-ia-page [data-iaform] input').press('Enter');
  await p.waitForSelector('#db-ia-page .ia-aff-v img', { timeout: 15000 });
  await p.waitForFunction(() => { const i = document.querySelector('#db-ia-page .ia-aff-v img'); return i && i.complete && i.naturalWidth > 0; });
  // Avant : l'écran en ligne — l'affiche, ses PDF, « Une autre version » ; aucun chemin vers un post.
  await photo(p, 'avant-4-affiche-sans-post', '#db-ia-page .ia-aff');

  await p.addStyleTag({ content: CSS });
  // Après 1 : « En faire un post » à côté de « Une autre version ».
  await p.evaluate(() => {
    const l = document.querySelector('#db-ia-page [data-iaaffv]');
    l.insertAdjacentHTML('beforebegin', '<button type="button" class="db-btn" id="mq-bouton">En faire un post</button>');
    l.parentNode.style.alignItems = 'center'; l.style.marginLeft = '6px';
  });
  await photo(p, 'apres-3-bouton-post', '#db-ia-page .ia-aff');
  // Après 2 : Troop décline l'affiche (une composition de plus).
  await p.evaluate(h => { document.getElementById('mq-bouton').disabled = true; document.querySelector('#db-ia-page .ia-aff').insertAdjacentHTML('afterend', `<div id="mq-post">${h}</div>`); }, blocPost('compose'));
  await photo(p, 'apres-4-post-composition', '#mq-post');
  // Après 3 : le post, son texte, son jour ; « Programmer ce post » est le clic du franchisé.
  await p.evaluate(h => { document.getElementById('mq-post').innerHTML = h; }, blocPost('pret'));
  await p.waitForFunction(() => { const i = document.querySelector('#mq-post img'); return i && i.complete && i.naturalWidth > 0; });
  await photo(p, 'apres-5-post-a-programmer', '#mq-post');
  // Après 4 : programmé.
  await p.evaluate(h => { document.getElementById('mq-post').innerHTML = h; document.querySelectorAll('#mq-post .ia-cal button, #mq-post .mq-tx label').forEach(e => { e.style.pointerEvents = 'none'; }); }, blocPost('fait'));
  await photo(p, 'apres-6-post-programme', '#mq-post');
  await b.close();
})();
