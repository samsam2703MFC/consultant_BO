/* Le code au banc (10/12/2026, après « Oui code-le ») : les gestes de l'écran codé, dans le vrai dashboard (site assemblé).
 * Les routes du serveur sont jouées à leur forme (src/assistant_magasin.php, src/assistant_affiche.php) : rien ne part
 * chez Troop ni chez le Marketing. L'affiche servie est un vrai rendu du moteur de Troop (tr_visuel_rsvg, polices de la
 * marque), fait au banc ; l'espace boutique du Marketing est une page simulée qui envoie son menu comme le vrai.
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   node panel/docs/maquettes/cm-visuels-reseaux/capturer-code.cjs <banc> <affiche.png> <affiche.pdf>
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, DOS = process.argv[2], PNG = process.argv[3], PDF = process.argv[4], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099);
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
if (!DOS || !PNG || !PDF) { console.error('usage : node capturer-code.cjs <banc> <affiche.png> <affiche.pdf>'); process.exit(2); }

const BUDGET = { lu: true, mois: '2026-12', moisNom: 'décembre', budget: 500, depense: 94, reste: 406, pct: 19, epuise: false, revient: '1ᵉʳ janvier',
  detail: { questions: 31, textes: 12, pub: 45, voix: 0, affiches: 6 } };
const REPONSE = { titre: 'Votre affiche des bûches', resume: 'Je compose votre affiche A1 des bûches de fêtes, aux couleurs de la marque. Dites-moi si vous voulez une autre photo ou un autre texte.',
  chiffres: [], points: [], priorites: [], conclusion: '', suites: [], visuels: [], sources: [], sansReponse: false };
const AFFICHE = { question: 501, titre: 'Bûches de fêtes', phrase: 'Les bûches en grand, la commande avant le 22/12.', format: 'a1',
  formats: { a4: { nom: 'A4', taille: '210 × 297 mm', ko: 548 }, a3: { nom: 'A3', taille: '297 × 420 mm', ko: 549 }, a1: { nom: 'A1', taille: '594 × 841 mm', ko: 550 } },
  apercu: { l: 620, h: 877 } };
// L'espace boutique simulé : il envoie son menu au cockpit, comme src/franchise/EspaceFranchise.tsx du Marketing.
const ESPACE = `<!doctype html><meta charset="utf-8"><body style="margin:0;font:13px system-ui;color:#5c5852;background:#faf8f5">
<div style="padding:28px;border:1px dashed #d9d2c8;margin:12px;border-radius:8px;min-height:380px">
<b style="color:#2b2723">Banc : l’espace boutique du Marketing, simulé</b><p>Calendrier, commentaires, messages, avis, créer un post… : le vrai espace s’ouvre ici, dans le même cadre qu’avant.</p></div>
<script>parent.postMessage({ source: 'espace-boutique', type: 'menu', quota: { used: 2, max: 4 }, entrees: [
  { k: 'cal', label: 'Calendrier', n: 0, actif: true }, { k: 'analyse', label: 'Vues et abonnés', n: 0 }, { k: 'suivi', label: 'Suivi de ma boutique', n: 0 },
  { k: 'com', label: 'Commentaires', n: 3 }, { k: 'msg', label: 'Messages privés', n: 1 }, { k: 'google', label: 'Avis Google', n: 0 },
  { k: 'pub', label: 'Créer un post', n: 0 }, { k: 'camp', label: 'Publicités et opérations', n: 0 }, { k: 'ig', label: 'Grille Instagram', n: 0 }] }, location.origin);</script>`;

async function ouvrir(b, vue) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(fs.readFileSync(path.join(DOS, 'equipe.json'), 'utf8')); E.magasin = 'Magasin démo'; E.agents.forEach(a => { a.mesureA = '15:25'; });
    return r.fulfill({ status: 200, json: E }); });
  await ctx.route('**/api/cockpit/assistant/magasin/budget*', r => r.fulfill({ status: 200, json: BUDGET }));
  await ctx.route(u => /\/api\/cockpit\/assistant\/magasin$/.test(u.pathname), r => r.request().method() !== 'POST' ? r.fallback()
    : r.fulfill({ status: 200, json: { reponse: REPONSE, question: 501, luLe: '2026-12-10 15:25:00', modele: 'banc', ton: 'community-manager',
      agent: { id: 'community-manager', nom: 'Community manager' }, budget: BUDGET, affiche: { format: 'a1', demande: 'Les bûches de fêtes, commande avant le 22/12' } } }));
  ctx.compose = 0;
  await ctx.route('**/api/cockpit/assistant/magasin/affiche', async r => { ctx.compose++; await new Promise(f => setTimeout(f, ctx.lent || 300));
    return r.fulfill({ status: 200, json: { affiche: AFFICHE, budget: BUDGET } }); });
  await ctx.route('**/api/cockpit/assistant/magasin/affiche/fichier*', r => { const u = new URL(r.request().url()), f = u.searchParams.get('f');
    return r.fulfill({ status: 200, contentType: f === 'png' ? 'image/png' : 'application/pdf', body: fs.readFileSync(f === 'png' ? PNG : PDF) }); });
  await ctx.route('**/api/cockpit/dashboard/social/ouvrir*', r => r.fulfill({ status: 200, json: { url: SITE + '/banc-espace/' } }));
  await ctx.route('**/banc-espace/**', r => r.fulfill({ status: 200, contentType: 'text/html', body: ESPACE }));
  const p = await ctx.newPage(); p.err = [];
  p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}&vue=${vue}`, { waitUntil: 'domcontentloaded' });
  await p.addStyleTag({ content: '.tu-annonce, .db-maj { display: none !important; }' });
  return p;
}
const photo = async (p, nom) => { await p.waitForTimeout(600); await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 880); await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom, p.err.length ? p.err : ''); };
const verifie = (nom, ok) => { console.log(ok ? '  ok ' : '  KO ', nom); if (!ok) { process.exitCode = 1; } };

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  // 1. « Fais-moi une affiche A1 pour les bûches » : l'agent répond, l'affiche se compose, puis s'affiche avec ses PDF.
  let p = await ouvrir(b, 'assistant');
  p.context().lent = 2500;
  await p.waitForSelector('#db-ia-page .ag-g', { timeout: 60000 });
  await p.locator('#db-ia-page [data-iaagent="community-manager"]').first().click();
  await p.locator('#db-ia-page [data-iaform] input').fill('Fais-moi une affiche A1 pour les bûches');
  await p.locator('#db-ia-page [data-iaform] input').press('Enter');
  await p.waitForSelector('#db-ia-page .ia-aff-v.att', { timeout: 15000 });
  await photo(p, 'code-1-composition');
  await p.waitForSelector('#db-ia-page .ia-aff-v img', { timeout: 15000 });
  await p.waitForFunction(() => { const i = document.querySelector('#db-ia-page .ia-aff-v img'); return i && i.complete && i.naturalWidth > 0; });
  await photo(p, 'code-2-affiche');
  const liens = await p.$$eval('#db-ia-page .ia-aff-b a', A => A.map(a => [a.textContent, a.getAttribute('href')]));
  verifie('trois PDF, A1 d’abord, téléchargés par la question (jamais un numéro de Troop)', liens.length === 3 && liens[0][0] === 'Télécharger le PDF A1'
    && liens.every(([, h]) => /question=501&f=pdf&format=a[143]&dl=1$/.test(h)));
  verifie('une seule composition demandée', p.context().compose === 1);
  const jauge = await p.$eval('#db-ia-page', e => e.innerHTML.includes('Affiches'));
  verifie('la jauge du budget compte les affiches', jauge);

  // 2. L'onglet Réseaux sociaux du community manager : l'espace boutique posé sur sa place, sans se recharger.
  await p.locator('#db-ia-page [data-iaong="rx"]').click();
  await p.waitForSelector('#db-reseaux.dans-ia iframe.rx-cadre', { timeout: 15000 });
  await p.waitForTimeout(800);
  const pose = await p.evaluate(() => { const a = document.getElementById('tq-rx-place').getBoundingClientRect(), n = document.getElementById('db-reseaux').getBoundingClientRect();
    return Math.abs(a.left - n.left) < 2 && Math.abs(a.top - n.top) < 2 && Math.abs(a.width - n.width) < 2 && Math.abs(a.height - n.height) < 2; });
  verifie('l’espace boutique couvre exactement la place de l’onglet', pose);
  await photo(p, 'code-3-reseaux-onglet');
  const cadre = await p.$('#db-reseaux iframe.rx-cadre');
  await (await cadre.contentFrame()).evaluate(() => { window.saisieEnCours = 'mon post'; });
  await p.locator('#db-ia-page [data-iaong="rep"]').click();
  verifie('hors de l’onglet, l’espace se cache', await p.$eval('#db-reseaux', n => n.hidden));
  await p.locator('#db-ia-page [data-iaong="rx"]').click();
  verifie('revenu sur l’onglet, le même cadre, pas rechargé : le post en cours reste', await p.evaluate(c => c.isConnected && !document.getElementById('db-reseaux').hidden, cadre)
    && await (await cadre.contentFrame()).evaluate(() => window.saisieEnCours === 'mon post'));
  await p.context().close();

  // 3. L'adresse d'avant (?vue=social, le rail, « Créer un post » d'un à-faire) mène au même écran.
  p = await ouvrir(b, 'social');
  await p.waitForSelector('#db-reseaux.dans-ia iframe.rx-cadre', { timeout: 60000 });
  verifie('?vue=social ouvre Assistant IA › Community manager › Réseaux sociaux', await p.evaluate(() => new URL(location.href).searchParams.get('vue') === 'assistant'
    && !!document.querySelector('#db-ia-page [data-iaong="rx"].on')));
  await photo(p, 'code-4-vue-social');
  await p.context().close();
  await b.close();
})();
