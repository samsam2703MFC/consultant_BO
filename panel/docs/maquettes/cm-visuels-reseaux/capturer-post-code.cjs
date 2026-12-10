/* « En faire un post », le code au banc (10/12/2026, après « Oui code comme dessiné ») : les gestes de l'écran codé, dans
 * le vrai dashboard (site assemblé). Les routes du serveur sont jouées à leur forme (src/assistant_affiche.php,
 * src/assistant_posts.php) : rien ne part chez Troop ni chez le Marketing. L'affiche et le post servis sont de vrais rendus
 * du moteur de Troop faits au banc (rendre_affiche.php, rendre_post.php) ; textes, jours et calendrier sont fictifs.
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   node panel/docs/maquettes/cm-visuels-reseaux/capturer-post-code.cjs <banc> <dossier des rendus>
 * Le dossier des rendus porte affiche.png, affiche.pdf et post.png. Code 1 si un geste ne fait pas ce qu'il doit.
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, DOS = process.argv[2], RENDUS = process.argv[3], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099);
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
if (!DOS || !RENDUS) { console.error('usage : node capturer-post-code.cjs <banc> <dossier des rendus>'); process.exit(2); }

const BUDGET = { lu: true, mois: '2026-12', moisNom: 'décembre', budget: 500, depense: 94, reste: 406, pct: 19, epuise: false, revient: '1ᵉʳ janvier',
  detail: { questions: 31, textes: 12, pub: 45, voix: 0, affiches: 6 } };
const REPONSE = { titre: 'Votre affiche des bûches', resume: 'Je compose votre affiche A1 des bûches de fêtes, aux couleurs de la marque. Dites-moi si vous voulez une autre photo ou un autre texte.',
  chiffres: [], points: [], priorites: [], conclusion: '', suites: [], visuels: [], sources: [], sansReponse: false };
const AFFICHE = { question: 501, titre: 'Bûches de fêtes', phrase: 'Les bûches en grand, la commande avant le 22/12.', format: 'a1',
  formats: { a4: { nom: 'A4', taille: '210 × 297 mm', ko: 548 }, a3: { nom: 'A3', taille: '297 × 420 mm', ko: 549 }, a1: { nom: 'A1', taille: '594 × 841 mm', ko: 550 } },
  apercu: { l: 620, h: 877 } };
const POST = { question: 501, titre: 'Bûches de fêtes', phrase: 'Ton post est prêt : choisis un texte et un jour.', langues: ['fr'], programme: null, textes: [
  { fr: 'Nos bûches de fêtes sont arrivées. Praliné, chocolat ou framboise : commandez la vôtre avant le 22 décembre, en magasin ou sur latelierby.be.' },
  { fr: 'Pour Noël, la bûche se réserve. Trois parfums, préparés à Corbais. Commandes jusqu’au 22/12.' },
  { fr: 'Praliné, chocolat, framboise : laquelle sera sur votre table ? Réservez-la avant le 22/12 à L’Atelier by Corbais.' }] };
// Le calendrier des posts (GET /assistant/magasin/posts) : du jeudi 10 au jeudi 31 décembre ; le délai (24 h) ouvre le 11 ;
// le 25 fermé par le réseau ; des posts déjà prévus les 12, 16 et 19 ; la semaine du 14 a une place prise.
function calendrier(ouvert) {
  const jours = [];
  for (let d = 10; d <= 31; d++) {
    const j = '2026-12-' + String(d).padStart(2, '0');
    jours.push({ jour: j, ouvert: d >= 11 && d !== 25, raison: d < 11 ? 'délai de 24 h' : d === 25 ? 'fermé par le réseau (Noël)' : '', prevus: [12, 16, 19].includes(d) ? 1 : 0 });
  }
  return { lu: true, postsMax: 9, semaine: { quota: 3, programmes: 1 }, calendrier: { jours, places: { '2026-12-07': 2, '2026-12-14': 2, '2026-12-21': 3, '2026-12-28': 3 } },
    regles: { quotaSemaine: 3, heureMin: '08:00', heureMax: '20:00', delaiMinHeures: 24, horizonJours: 30, jours: [0, 1, 2, 3, 4, 5, 6], remiseMax: 30, promoDureeMax: 14, validation: 'jamais' },
    modeles: [], affiches: { ouvert, langues: ['fr'], canaux: { fb: true, ig: true }, heure: '11:00' } };
}

async function ouvrir(b, { ouvert = true, programmer = null } = {}) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  ctx.post = 0; ctx.prog = [];
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(fs.readFileSync(path.join(DOS, 'equipe.json'), 'utf8')); E.magasin = 'Magasin démo'; E.agents.forEach(a => { a.mesureA = '15:25'; });
    return r.fulfill({ status: 200, json: E }); });
  await ctx.route('**/api/cockpit/assistant/magasin/budget*', r => r.fulfill({ status: 200, json: BUDGET }));
  await ctx.route(u => /\/api\/cockpit\/assistant\/magasin$/.test(u.pathname), r => r.request().method() !== 'POST' ? r.fallback()
    : r.fulfill({ status: 200, json: { reponse: REPONSE, question: 501, luLe: '2026-12-10 15:25:00', modele: 'banc', ton: 'community-manager',
      agent: { id: 'community-manager', nom: 'Community manager' }, budget: BUDGET, affiche: { format: 'a1', demande: 'Les bûches de fêtes, commande avant le 22/12' } } }));
  await ctx.route('**/api/cockpit/assistant/magasin/affiche', r => r.fulfill({ status: 200, json: { affiche: AFFICHE, budget: BUDGET } }));
  await ctx.route('**/api/cockpit/assistant/magasin/posts?*', r => r.fulfill({ status: 200, json: calendrier(ouvert) }));
  await ctx.route('**/api/cockpit/assistant/magasin/affiche/post', async r => { ctx.post++; ctx.corpsPost = r.request().postDataJSON(); await new Promise(f => setTimeout(f, 1500));
    return r.fulfill({ status: 200, json: { post: POST, budget: Object.assign({}, BUDGET, { depense: 96, reste: 404 }) } }); });
  await ctx.route('**/api/cockpit/assistant/magasin/affiche/programmer', async r => { ctx.prog.push(r.request().postDataJSON()); await new Promise(f => setTimeout(f, 600));
    return programmer ? r.fulfill(programmer) : r.fulfill({ status: 200, json: { programme: { jour: ctx.prog[ctx.prog.length - 1].jour, heure: '11:00', statut: 'Programmé', titre: 'Bûches de fêtes',
      canaux: { fb: true, ig: true }, semaine: { lundi: '2026-12-14', utilises: 2, quota: 3 }, texte: ctx.prog[ctx.prog.length - 1].texte, deja: false } } }); });
  await ctx.route('**/api/cockpit/assistant/magasin/affiche/fichier*', r => { const f = new URL(r.request().url()).searchParams.get('f');
    return r.fulfill({ status: 200, contentType: f === 'pdf' ? 'application/pdf' : 'image/png', body: fs.readFileSync(path.join(RENDUS, f === 'post' ? 'post.png' : f === 'png' ? 'affiche.png' : 'affiche.pdf')) }); });
  await ctx.route('**/api/cockpit/dashboard/social/ouvrir*', r => r.fulfill({ status: 200, json: { url: SITE + '/banc-espace/' } }));
  await ctx.route('**/banc-espace/**', r => r.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><meta charset="utf-8"><body style="font:13px system-ui;padding:24px">Banc : l’espace boutique du Marketing, simulé.' }));
  const p = await ctx.newPage(); p.err = [];
  p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
  await p.addStyleTag({ content: '.tu-annonce, .db-maj { display: none !important; }' });
  await p.waitForSelector('#db-ia-page .ag-g', { timeout: 60000 });
  await p.locator('#db-ia-page [data-iaagent="community-manager"]').first().click();
  await p.locator('#db-ia-page [data-iaform] input').fill('Fais-moi une affiche A1 pour les bûches');
  await p.locator('#db-ia-page [data-iaform] input').press('Enter');
  await p.waitForSelector('#db-ia-page .ia-aff-v img', { timeout: 15000 });
  return p;
}
const photo = async (p, nom, sel) => {
  await p.waitForTimeout(500); await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 880);
  if (sel) { await p.evaluate(s => { const e = document.querySelector(s); window.scrollBy(0, e.getBoundingClientRect().top - 110); }, sel); await p.waitForTimeout(300); }
  await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom, p.err.length ? p.err : '');
};
const verifie = (nom, ok) => { console.log(ok ? '  ok ' : '  KO ', nom); if (!ok) { process.exitCode = 1; } };
const imgPrete = (p, sel) => p.waitForFunction(s => { const i = document.querySelector(s); return i && i.complete && i.naturalWidth > 0; }, sel);

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  // 1. L'affiche rendue : « En faire un post » à côté de « Une autre version », le réseau ouvrant « Avec Trooper ».
  let p = await ouvrir(b);
  await p.waitForSelector('#db-ia-page [data-iaafpost]', { timeout: 15000 });
  await imgPrete(p, '#db-ia-page .ia-aff-v img');
  await photo(p, 'code-5-bouton-post', '#db-ia-page .ia-aff');
  await p.locator('#db-ia-page [data-iaafpost]').click();
  await p.waitForSelector('#db-ia-page .ia-afp-v.att', { timeout: 5000 });
  verifie('le bouton se grise pendant la composition', await p.$eval('#db-ia-page [data-iaafpost]', e => e.disabled));
  await photo(p, 'code-6-post-composition', '#db-ia-page .ia-afp');
  await p.waitForSelector('#db-ia-page .ia-afp-v img', { timeout: 15000 });
  await imgPrete(p, '#db-ia-page .ia-afp-v img');
  verifie('une seule composition, par la question (rien d’autre du navigateur)', p.context().post === 1 && JSON.stringify(Object.keys(p.context().corpsPost)) === '["shop","question"]');
  verifie('le premier texte choisi, le premier jour ouvert sans post prévu proposé (le 11)', await p.$eval('#db-ia-page .ia-afp-tx label.on', e => e.textContent.startsWith('Nos bûches'))
    && await p.$eval('#db-ia-page [data-iaafpj].on', e => e.dataset.iaafpj === '2026-12-11'));
  verifie('les jours fermés ne se choisissent pas (le 25, le délai)', await p.$$eval('#db-ia-page .ia-afp .ia-cal button.x', B => B.map(x => x.textContent).join(',')) === '7,8,9,10,25');
  // une question en cours de frappe reste quand on choisit
  await p.locator('#db-ia-page [data-iaform] input').fill('et une story ?');
  await p.locator('#db-ia-page .ia-afp-tx label').nth(2).click();
  await p.locator('#db-ia-page [data-iaafpj="2026-12-14"]').click();
  verifie('le troisième texte et le lundi 14 choisis', await p.$eval('#db-ia-page .ia-afp-tx label.on', e => e.textContent.startsWith('Praliné, chocolat'))
    && await p.$eval('#db-ia-page [data-iaafpj].on', e => e.dataset.iaafpj === '2026-12-14'));
  verifie('la ligne du jour : lundi 14 décembre à 11:00, les réseaux, la semaine (1 post sur 3)', await p.$eval('#db-ia-page .ia-afp-r p.m', e => e.textContent.startsWith('Lundi 14 décembre à 11:00 · Facebook et Instagram · semaine du 14 : 1 post sur 3')));
  verifie('la question en cours de frappe reste', await p.$eval('#db-ia-page [data-iaform] input', e => e.value === 'et une story ?'));
  await photo(p, 'code-7-post-a-programmer', '#db-ia-page .ia-afp');
  // 2. « Programmer ce post » : le clic du franchisé ; seuls le rang du texte et le jour partent.
  await p.locator('#db-ia-page [data-iaafpgo]').click();
  await p.waitForSelector('#db-ia-page .ia-afp-ok', { timeout: 10000 });
  const c = p.context().prog;
  verifie('un envoi : {shop, question, texte: 2, jour: 2026-12-14} — ni visuel ni texte du navigateur', c.length === 1 && JSON.stringify(Object.keys(c[0])) === '["shop","question","texte","jour"]' && c[0].texte === 2 && c[0].jour === '2026-12-14');
  verifie('« Programmé lundi 14 décembre à 11:00 · Facebook et Instagram », le quota dessous', await p.$eval('#db-ia-page .ia-afp-ok', e => e.textContent === 'Programmé lundi 14 décembre à 11:00 · Facebook et Instagram')
    && await p.$eval('#db-ia-page .ia-afp-ok + .m', e => e.textContent === 'Compté dans le quota de la semaine : 2 posts sur 3.'));
  verifie('plus rien à cliquer : ni texte, ni jour, ni « Programmer »', await p.$$eval('#db-ia-page .ia-afp input:not(:disabled), #db-ia-page [data-iaafpj]:not(:disabled), #db-ia-page [data-iaafpgo]', E => E.length === 0));
  await photo(p, 'code-8-post-programme', '#db-ia-page .ia-afp');
  await p.locator('#db-ia-page [data-iaafprx]').click();
  await p.waitForSelector('#db-ia-page [data-iaong="rx"].on', { timeout: 5000 });
  verifie('« Voir dans Réseaux sociaux › » ouvre l’onglet du community manager', true);
  await p.context().close();

  // 3. Le Marketing sans réponse : « issue incertaine », rien n'est renvoyé.
  p = await ouvrir(b, { programmer: { status: 504, json: { error: 'Pas de réponse du Marketing : issue incertaine. Regardez le calendrier des Réseaux sociaux avant de recommencer.', incertain: true } } });
  await p.waitForSelector('#db-ia-page [data-iaafpost]', { timeout: 15000 });
  await p.locator('#db-ia-page [data-iaafpost]').click();
  await p.waitForSelector('#db-ia-page [data-iaafpgo]:not(:disabled)', { timeout: 15000 });
  await p.locator('#db-ia-page [data-iaafpgo]').click();
  await p.waitForSelector('#db-ia-page .ia-afp-b .ia-aff-ko', { timeout: 10000 });
  verifie('issue incertaine : dite, et plus de « Programmer ce post »', await p.$('#db-ia-page [data-iaafpgo]') === null && p.context().prog.length === 1
    && await p.$eval('#db-ia-page .ia-afp-b .ia-aff-ko', e => e.textContent.includes('issue incertaine')));
  await photo(p, 'code-9-issue-incertaine', '#db-ia-page .ia-afp');
  await p.context().close();

  // 4. « Avec Trooper » fermé par le réseau : pas de bouton.
  p = await ouvrir(b, { ouvert: false });
  await p.waitForTimeout(1500);
  verifie('« Avec Trooper » fermé : pas de « En faire un post »', await p.$('#db-ia-page [data-iaafpost]') === null && await p.$('#db-ia-page [data-iaaffv]') !== null);
  await p.context().close();
  await b.close();
})();
