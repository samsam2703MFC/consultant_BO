/* « Assistant : l'équipe des agents » (04/12/2026, Sam : « présenter tous les agents, leur fonction et leur humeur (pour le
 * magasin) ; on clique, il propose des to-do adaptés au franchisé ») : avant / après, MAQUETTE — rien n'est codé.
 * Tour 2 (04/12/2026, Sam : « c'est le remplacement des agents déjà sur place (coach, pierre…) », « je préfère [les
 * vignettes et le clic dessous] mais il faut retravailler les vignettes ») : les 12 agents remplacent les quatre
 * assistants ; trois dessins de vignettes (V1 une rangée, V2 six par rangée, V3 couchées), chacun à l'arrivée et au clic.
 * Le vrai dashboard (site assemblé, 127.0.0.1:8120), magasin 2 (Corbais), la production lue en lecture seule (GET). L'APRÈS
 * est dessiné dans la vraie page par ce script (HTML et CSS injectés) : les portraits sont ceux de Trooper
 * (trooper/public/trooper/metiers/, 12 postes × 5 humeurs). Les chiffres : voir LISEZMOI.md (ce qui est lu, ce qui est estimé).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8120 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/assistant-agents/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const BASE = 'http://127.0.0.1:8120', OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit';
const URL_PAGE = BASE + '/dashboard/?shop=2&vue=assistant&date=2026-12-04';
const H = { 1: 'très content', 2: 'content', 3: 'neutre', 4: 'pas content', 5: 'pas content du tout' };
const B = { 1: 'tres-content', 2: 'content', 3: 'neutre', 4: 'pas-content', 5: 'pas-content-du-tout' };
/* id, code du portrait, nom, ce qu'il suit pour le magasin, humeur, pourquoi, portée (m = mesuré pour le magasin, r = le
 * réseau seulement : pas encore de mesure par magasin). */
/* id, code du portrait, nom, ce qu'il suit pour le magasin, humeur, pourquoi (long), pourquoi (court), portée (m = mesuré
 * pour le magasin, r = le réseau seulement : pas encore de mesure par magasin). */
const AGENTS = [
  ['controle-qualite', 'MET-23', 'Contrôle qualité', 'Tâches, autocontrôles, réclamations', 5, 'Tâches obligatoires d’hier : 0 faite sur 13.', '0 tâche sur 13', 'm'],
  ['assistant-technique', 'MET-28', 'Assistant technique', 'Vos photos : comptoirs, cuisson, étiquettes', 5, 'Photos du jour : 4 notées 1 sur 5.', '4 photos à 1 sur 5', 'm'],
  ['assistant-direction', 'MET-21', 'Assistant de direction', 'Ce qui reste à faire, les rappels', 5, 'Tâches d’hier : 0 %.', 'tâches d’hier : 0 %', 'm'],
  ['recruteur', 'MET-24', 'Spécialiste R.H.', 'Horaires, heures, budget de l’équipe', 5, 'Salaires du jour : 32,5 % du CA.', 'salaires : 32,5 %', 'm'],
  ['specialiste-vente', 'MET-27', 'Spécialiste vente', 'Panier, articles par ticket, rayons', 4, 'Panier de la semaine : 15,77 € (réseau : 17 €).', 'panier : 15,77 €', 'm'],
  ['responsable-production', 'MET-31', 'Responsable production', 'Plan de production, invendus, recettes', 4, 'Invendus du jour : rien de déclaré.', 'invendus non déclarés', 'm'],
  ['directeur-financier', 'MET-25', 'Directeur financier', 'Ventes, marges, coûts', 3, '120 % de l’objectif du jour ; semaine à −9,5 %.', '120 % de l’objectif', 'm'],
  ['specialiste-marketing', 'MET-22', 'Spécialiste marketing', 'Promotions, fidélité, catalogues', 4, 'Campagnes en cours : 0.', '0 campagne', 'r'],
  ['community-manager', 'MET-26', 'Community manager', 'Facebook, Instagram, avis Google', 4, '19 réponses en retard.', '19 en retard', 'r'],
  ['acheteur', 'MET-30', 'Acheteur', 'Commandes, fournisseurs, stock', 4, '179 références sous le stock minimum.', '179 réf. basses', 'r'],
  ['formateur', 'MET-32', 'Formateur', 'Formation de l’équipe, procédures', 4, '113 compétences sans procédure.', '113 sans procédure', 'r'],
  ['animateur-reseau', 'MET-29', 'Animateur réseau', 'Visites, plan d’action, demandes au bureau', 1, 'CA au-dessus de l’objectif.', 'CA au-dessus', 'r'],
];
const CSS = `
.ag-masque{display:none !important}
.ag-h{display:flex;align-items:center;gap:12px;padding:14px 22px 2px}
.ag-h b{font-weight:400;font-size:16px}.ag-h span.t{font-size:12px;color:var(--color-text-muted)}.ag-h .ia-modes{margin-left:auto}
.ag-c{font:inherit;cursor:pointer;background:var(--color-surface);border:1px solid transparent;border-radius:10px;color:var(--color-text)}
.ag-c.on{border-color:var(--color-primary);box-shadow:inset 0 0 0 1px var(--color-primary);background:rgba(141,29,44,.05)}
.ag-c img{display:block}.ag-c b{font-weight:400;display:block}.ag-c .p{display:block}.ag-c .f{display:block;color:var(--color-text-muted)}
.h1,.h2{color:#3f7a52}.h3{color:#5c5852}.h4{color:#7A5207}.h5{color:#A32014}.hr{color:#7a736a}
/* V1 : une rangée de douze */
.ag-g.v1{display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:4px;padding:8px 18px 14px}
.v1 .ag-c{display:flex;flex-direction:column;align-items:center;text-align:center;padding:6px 2px 8px}
.v1 .ag-c img{width:78px;height:68px}.v1 .ag-c b{font-size:12px;line-height:1.3;height:31px;margin-top:2px}
.v1 .ag-c .p{font-size:11.5px;line-height:1.3;height:45px;margin-top:3px}
/* V2 : six par rangée, allégées */
.ag-g.v2{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:8px;padding:10px 22px 16px}
.v2 .ag-c{display:flex;flex-direction:column;align-items:center;text-align:center;padding:8px 8px 10px;border-color:var(--color-border-tertiary)}
.v2 .ag-c.on{border-color:var(--color-primary)}
.v2 .ag-c img{width:124px;height:108px}.v2 .ag-c b{font-size:13px;white-space:nowrap;margin-top:2px}
.v2 .ag-c .p{font-size:12px;line-height:1.35;height:33px;margin-top:3px}
/* V3 : couchées, quatre par rangée */
.ag-g.v3{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;padding:10px 22px 16px}
.v3 .ag-c{display:flex;align-items:center;gap:10px;text-align:left;padding:7px 12px 7px 6px;border-color:var(--color-border-tertiary)}
.v3 .ag-c.on{border-color:var(--color-primary)}
.v3 .ag-c img{width:80px;height:70px;flex:none}.v3 .ag-c b{font-size:13.5px;white-space:nowrap}
.v3 .ag-c .p{font-size:12px;line-height:1.35;margin-top:3px;height:33px}
.v3 .ag-c>span{min-width:0;display:block}
/* le clic : ce que l'agent propose, puis la question, à lui */
.ag-d{display:grid;grid-template-columns:200px 1fr;gap:20px;padding:16px 22px 20px;border-top:1px solid var(--color-border-tertiary);background:var(--color-background-secondary)}
.ag-d-q{text-align:center}.ag-d-q img{width:176px;height:154px;display:block;margin:0 auto}
.ag-d-q b{display:block;font-weight:400;font-size:15px}.ag-d-q span{display:block;font-size:12px;margin-top:2px}
.ag-d-q .f{color:#7a736a;margin-top:6px;line-height:1.4}
.ag-d-t{font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:#5c5852;margin:2px 0 8px}
.ag-d table{width:100%;border-collapse:collapse;background:var(--color-surface);border:1px solid var(--color-border-tertiary);border-radius:8px;overflow:hidden}
.ag-d td{padding:10px 14px;font-size:13px;border-bottom:1px solid rgba(34,34,34,.06);vertical-align:middle}
.ag-d tr:last-child td{border-bottom:0}
.ag-d td.n{width:26px;color:#7a736a;padding-right:0}.ag-d td.q{color:#7a736a;font-size:12px}.ag-d td.a{text-align:right;white-space:nowrap}
.ag-d .ia-saisie{margin-top:16px}.ag-d .ia-tqs{grid-template-columns:repeat(3,minmax(0,1fr));margin-top:10px}
.ag-q{padding:4px 22px 20px}.ag-q .ia-tqs{margin-top:12px}
.ag-pl{padding:6px 0 10px}.ag-pl-t{font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:#8D1D2C;padding:14px 22px 0}
.ag-pl section+section{border-top:1px solid var(--color-border-tertiary)}
`;
const img = a => `<img alt="" src="/trooper/metiers/trooper_M04-direction_${a[1]}_${a[0]}_H${a[4]}-${B[a[4]]}.svg">`;
const coul = a => (a[7] === 'r' ? 'hr' : 'h' + a[4]);
const insec = t => t.replace(/ ([:;%€?!])/g, '\u00a0$1');
const dit = (a, court) => insec((a[7] === 'r' ? (court ? 'réseau : ' : 'Réseau : ') : '') + (court ? a[6] : a[5]));
const CARTE = {
  v1: (a, on) => `<button class="ag-c${on ? ' on' : ''}">${img(a)}<b>${a[2]}</b><span class="p ${coul(a)}">${dit(a, true)}</span></button>`,
  v2: (a, on) => `<button class="ag-c${on ? ' on' : ''}">${img(a)}<b>${a[2]}</b><span class="p ${coul(a)}">${dit(a)}</span></button>`,
  v3: (a, on) => `<button class="ag-c${on ? ' on' : ''}">${img(a)}<span><b>${a[2]}</b><span class="p ${coul(a)}">${dit(a)}</span></span></button>`,
};
const MODES = `<span class="ia-modes"><button class="on">Bilan</button><button>Conversation</button></span>`;
const entete = `<header class="ag-h"><b>Votre équipe aujourd’hui</b><span class="t">Corbais, à 19 h 20 · un clic : l’agent vous dit quoi faire</span>${MODES}</header>`;
const grille = (v, sel) => `<div class="ag-g ${v}">${AGENTS.map(a => CARTE[v](a, a[0] === sel)).join('')}</div>`;
const saisie = ph => `<form class="ia-saisie haut"><input type="text" placeholder="${ph}"><button class="db-btn ia-envoi" type="button">Demander</button></form>`;
const tuiles = L => `<div class="ia-tqs">${L.map(([t, s]) => `<button class="ia-tq"><b>${insec(t)}</b><span>${s}</span></button>`).join('')}</div>`;
/* À l'arrivée, aucun agent choisi : la question va à l'agent concerné (les quatre questions sont celles d'aujourd'hui). */
const arrivee = `<div class="ag-q">${saisie('Posez votre question : l’agent concerné vous répond')}${tuiles([['Comment s’est passée ma semaine ?', 'ventes, équipe, contrôles, clients'], ['Que puis-je améliorer ?', 'les trois priorités, chiffrées'], ['Qu’est-ce qui marche le mieux ?', 'jours, produits, moments'], ['Comment va ma journée ?', 'à cette heure, face à hier et à la semaine']]).replace('class="ia-tqs"', 'class="ia-tqs" style="grid-template-columns:repeat(4,minmax(0,1fr))"')}</div>`;
/* Le clic : ce que l'agent propose au franchisé. Ici le Contrôle qualité, avec les vrais chiffres de Corbais du 04/12/2026. */
const TODO = [
  ['Refaire les 3 photos des comptoirs (pains, viennoiseries, pâtisseries)', 'notées 1 sur 5 ce matin : la photo ne montre pas le comptoir demandé', 'Ouvrir les contrôles'],
  ['Refaire la photo de l’étiquetage en chambre froide', 'notée 1 sur 5 : ni le lieu ni les étiquettes ne sont visibles', 'Ouvrir les contrôles'],
  ['Faire les tâches obligatoires à l’heure prévue', 'hier, 0 faite sur 13 ; 39 photos non rendues depuis le 1er décembre', 'Ouvrir les tâches'],
];
function detail(sel) {
  const a = AGENTS.find(x => x[0] === sel);
  return `<div class="ag-d"><div class="ag-d-q">${img(a)}<b>${a[2]}</b><span class="h${a[4]}">${H[a[4]]}</span><span class="f">${a[3]}</span></div>
    <div><p class="ag-d-t">À faire à Corbais, dans l’ordre</p>
    <table>${TODO.map((t, i) => `<tr><td class="n">${i + 1}</td><td>${t[0]}</td><td class="q">${t[1]}</td><td class="a"><button class="db-btn">${t[2]} ›</button></td></tr>`).join('')}</table>
    ${saisie('Posez votre question à ' + a[2] + '…')}
    ${tuiles([['Où en sont mes contrôles ?', 'faits, en retard, à corriger'], ['Mes photos de contrôle sont-elles conformes ?', 'les notes du mois'], ['Que dois-je corriger en premier ?', 'une action, aujourd’hui']])}</div></div>`;
}
const page = (v, sel) => `<section class="ag">${entete}${grille(v, sel)}${sel ? detail(sel) : arrivee}</section>`;
const NOMS = { v1: 'V1 · une rangée de douze', v2: 'V2 · six par rangée, allégées', v3: 'V3 · couchées, quatre par rangée' };
const planche = `<section class="ag ag-pl">${['v1', 'v2', 'v3'].map(v => `<section><p class="ag-pl-t">${NOMS[v]}</p>${grille(v, 'controle-qualite')}</section>`).join('')}</section>`;

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const err = [];
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    if (m !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    try {
      const res = await fetch(PROD + pa, { headers: { 'Content-Type': 'application/json' }, signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  const p = await ctx.newPage();
  p.on('pageerror', e => err.push(e.message));
  await p.goto(URL_PAGE, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ia-tons', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.evaluate(() => document.fonts.ready);
  await p.waitForLoadState('networkidle', { timeout: 60000 }).catch(() => {});
  await p.waitForTimeout(2500);
  const photo = async (nom, pleine) => { await p.waitForTimeout(600); if (nom !== 'avant' && !(await p.$('#db-ia-page .ag'))) { throw new Error('maquette effacée par un rendu : ' + nom); } await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!pleine }); console.log('✓', nom); };
  await photo('avant');
  await p.addStyleTag({ content: CSS });
  /* Les douze agents REMPLACENT les quatre assistants : l'en-tête, la bande « Votre assistant » et le corps d'aujourd'hui sont masqués. */
  const poser = async html => {
    await p.evaluate(h => { const pg = document.getElementById('db-ia-page'); pg.querySelectorAll('.ag').forEach(e => e.remove());
      [...pg.children].forEach(e => e.classList.add('ag-masque')); pg.style.height = ''; pg.insertAdjacentHTML('afterbegin', h); }, html);
    await p.waitForFunction(() => [...document.querySelectorAll('.ag img')].every(i => i.complete && i.naturalWidth > 0), null, { timeout: 30000 });
    await p.evaluate(() => window.scrollTo(0, 0));
  };
  await poser(planche); await p.waitForTimeout(500);
  await (await p.$('#db-ia-page')).screenshot({ path: path.join(OUT, 'vignettes-planche.png') }); console.log('✓ vignettes-planche');
  for (const v of ['v1', 'v2', 'v3']) {
    await poser(page(v, null)); await photo('apres-' + v + '-arrivee');
    await poser(page(v, 'controle-qualite')); await photo('apres-' + v + '-clic', v !== 'v1');
  }
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
