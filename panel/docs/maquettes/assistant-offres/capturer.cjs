/* Le Spécialiste vente et les offres dans l'Assistant (05/12/2026, Sam : « est-ce que cet agent est disponible dans la
 * bibliothèque agent IA ? » puis « oui fais-le », la maquette avant / après). RIEN N'EST CODÉ : l'« après » est la vraie
 * page où la réponse de GET /assistant/magasin/equipe est retouchée pour le seul Spécialiste vente.
 *
 * La page : le site assemblé servi en local, magasin 4 (Halle), le 05/12/2026. Les lectures (GET) partent à la
 * production, en lecture seule ; toute écriture est refusée, sauf la question de la dernière capture, dont la réponse
 * est écrite pour la maquette à partir des offres de Halle lues en production (GET /exploitation/offres-client).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8120 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/assistant-offres/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const BASE = 'http://127.0.0.1:8120', OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit';
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
const URL_PAGE = BASE + '/dashboard/?shop=4&vue=assistant&date=2026-12-05';
const SV = 'specialiste-vente';
let ko = 0;
const verifie = (nom, ok, d) => { if (!ok) { ko++; } console.log((ok ? '  ok  ' : '  KO  ') + nom + (!ok && d ? ' — ' + d : '')); };

/* Ce que l'« après » change, et seulement pour le Spécialiste vente. */
const QUESTION = 'Où en sont mes offres ?';
/* Trois questions toutes prêtes, comme les autres agents (une rangée) : « Où en sont mes offres ? » prend la place de la
 * question des prix face à la concurrence, qui reste posable en texte libre. */
const apres = a => Object.assign({}, a, { fonction: 'Panier, rayons, offres aux clients',
  questions: [QUESTION].concat((a.questions || []).filter(q => !/concurrence/.test(q))).slice(0, 3) });
/* Un EXEMPLE (données FICTIVES) : ce que le clic montrerait dans un magasin où des offres attendent. À Halle, les 14 offres
 * sont devenues des commandes : rien n'attend, donc aucun « à faire » ne vient des offres. */
const EXEMPLE = [
  { faire: 'Valider les relances préparées', raison: '2 offres sans réponse depuis 3 jours : la relance est écrite, elle attend votre accord', vue: 'offres', bouton: 'Ouvrir les offres' },
  { faire: 'Appeler un client', raison: '1 offre sans réponse depuis 10 jours', vue: 'offres', bouton: 'Ouvrir les offres' },
];
/* La réponse à « Où en sont mes offres ? » : les chiffres sont ceux de Halle (14 offres, toutes commandées, 6 109,67 €,
 * les deux dernières pour le 3/12 et le 6/12) ; la rédaction est celle de la maquette. */
const REPONSE = { titre: 'Vos offres',
  resume: 'Vos 14 offres de l’année sont toutes devenues des commandes : aucune n’attend de réponse, rien n’est à relancer.',
  chiffres: [{ valeur: '14', libelle: 'offres' }, { valeur: '14', libelle: 'devenues commandes' }, { valeur: '0', libelle: 'en attente' }, { valeur: '6 110 €', libelle: 'commandés' }],
  points: [{ titre: 'Les deux dernières :', texte: 'pour le 3 décembre (807 €) et le 6 décembre (1 288 €), déjà commandées.' }],
  conclusion: 'Rien à faire aujourd’hui. Dès qu’une offre reste sans réponse, je prépare la relance et je vous la montre ici.' };

async function contexte(b, regle) {
  const ctx = await b.newContext({ locale: 'fr-BE', timezoneId: 'Europe/Brussels', viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2 });
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, ''), m = r.request().method();
    if (m !== 'GET') {
      if (pa === '/assistant/magasin' && regle.reponse) { return r.fulfill({ status: 200, json: regle.reponse }); }
      return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } });
    }
    try {
      const res = await fetch(PROD + pa + u.search, { signal: AbortSignal.timeout(30000) });
      let corps = Buffer.from(await res.arrayBuffer());
      if (pa === '/assistant/magasin/equipe' && regle.agent && res.ok) {
        const d = JSON.parse(corps.toString('utf8'));
        d.agents = d.agents.map(a => (a.id === SV ? regle.agent(a) : a));
        corps = Buffer.from(JSON.stringify(d));
      }
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: corps });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  return ctx;
}
const pret = async p => { await p.waitForFunction(() => { const I = [...document.querySelectorAll('.ag-g img, .ag-d img')]; return I.length && I.every(i => i.complete && i.naturalWidth > 0); }, null, { timeout: 60000 });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(500); };
const panneau = p => p.$eval('.ag-d', d => ({ fonction: (d.querySelector('.ag-d-q .f') || {}).textContent || '',
  aFaire: [...d.querySelectorAll('table tr')].map(tr => tr.textContent.replace(/\s+/g, ' ').trim()),
  rien: (d.querySelector('.ag-d-r') || {}).textContent || '', questions: [...d.querySelectorAll('.ia-tq')].map(x => x.textContent.replace(/\s+/g, ' ').trim()) }));

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const prendre = async (nom, regle, suite) => {
    const ctx = await contexte(b, regle), p = await ctx.newPage(), err = [];
    p.on('pageerror', e => err.push(e.message));
    await p.goto(URL_PAGE);
    await p.waitForSelector(`[data-iaagent="${SV}"]`, { timeout: 60000 });
    // L'annonce d'une vidéo nouvelle, rangée comme le ferait « Plus tard » (localStorage, rien au serveur).
    const tard = await p.$('text=Plus tard'); if (tard) { await tard.click().catch(() => {}); }
    await p.click(`[data-iaagent="${SV}"]`);
    await p.waitForSelector('.ag-d');
    await p.mouse.move(700, 900);   // la souris quitte la vignette : sa carte de survol se ferme
    await pret(p);
    const vu = await panneau(p);
    if (suite) { await suite(p); }
    await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!suite });
    console.log('✓', nom, JSON.stringify(vu));
    verifie(nom + ' : sans erreur de page', err.length === 0, err.join(' | '));
    await ctx.close();
    return vu;
  };

  const av = await prendre('avant-1-clic', {});
  verifie('avant : la fonction ne parle pas des offres', !/offre/i.test(av.fonction), av.fonction);
  verifie('avant : aucune question sur les offres', !av.questions.some(q => /offre/i.test(q)), JSON.stringify(av.questions));

  const ap = await prendre('apres-1-clic', { agent: apres });
  verifie('après : la fonction dit « offres aux clients »', /offres aux clients/.test(ap.fonction), ap.fonction);
  verifie('après : « Où en sont mes offres ? » en premier, trois questions', ap.questions[0] === QUESTION && ap.questions.length === 3, JSON.stringify(ap.questions));

  const ex = await prendre('apres-2-exemple', { agent: a => Object.assign(apres(a), { aFaire: EXEMPLE.concat(a.aFaire || []) }) });
  verifie('exemple : les deux « à faire » des offres, avec leur bouton', ex.aFaire.length >= 2 && ex.aFaire.every(t => /Ouvrir les offres/.test(t)), JSON.stringify(ex.aFaire));

  await prendre('apres-3-reponse', { agent: apres, reponse: { reponse: REPONSE, luLe: '2026-12-05T10:00:00+01:00', question: 0 } }, async p => {
    await p.click(`.ia-tq[data-iaq="${QUESTION}"]`);
    await p.waitForSelector('.ia-rep .ia-res', { timeout: 30000 });
    await p.waitForTimeout(400);
  });

  await b.close();
  console.log(ko ? `\n${ko} KO` : '\ntout est vérifié');
  process.exit(ko ? 1 : 0);
})();
