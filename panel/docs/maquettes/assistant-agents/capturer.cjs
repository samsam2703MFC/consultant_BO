/* « Assistant : l'équipe des agents » (04/12/2026, Sam : « présenter tous les agents, leur fonction et leur humeur (pour le
 * magasin) ; on clique, il propose des to-do adaptés au franchisé ») : avant / après, MAQUETTE — rien n'est codé.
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
const AGENTS = [
  ['controle-qualite', 'MET-23', 'Contrôle qualité', 'Tâches, autocontrôles, réclamations', 5, 'Tâches obligatoires d’hier : 0 faite sur 13.', 'm'],
  ['assistant-technique', 'MET-28', 'Assistant technique', 'Vos photos : comptoirs, cuisson, étiquettes', 5, 'Photos du jour : 4 notées 1 sur 5.', 'm'],
  ['assistant-direction', 'MET-21', 'Assistant de direction', 'Ce qui reste à faire, les rappels', 5, 'Tâches d’hier : 0 %.', 'm'],
  ['recruteur', 'MET-24', 'Spécialiste R.H.', 'Horaires, heures, budget de l’équipe', 5, 'Salaires du jour : 32,5 % du CA.', 'm'],
  ['specialiste-vente', 'MET-27', 'Spécialiste vente', 'Panier, articles par ticket, rayons', 4, 'Panier de la semaine : 15,77 € (réseau : 17 €).', 'm'],
  ['responsable-production', 'MET-31', 'Responsable production', 'Plan de production, invendus, recettes', 4, 'Invendus du jour : rien de déclaré.', 'm'],
  ['directeur-financier', 'MET-25', 'Directeur financier', 'Ventes, marges, coûts', 3, '120 % de l’objectif du jour ; semaine à −9,5 % face à l’an passé.', 'm'],
  ['specialiste-marketing', 'MET-22', 'Spécialiste marketing', 'Promotions, fidélité, catalogues', 4, 'Campagnes en cours : 0.', 'r'],
  ['community-manager', 'MET-26', 'Community manager', 'Facebook, Instagram, avis Google', 4, '19 réponses en retard.', 'r'],
  ['acheteur', 'MET-30', 'Acheteur', 'Commandes, fournisseurs, stock', 4, '179 références sous le stock minimum.', 'r'],
  ['formateur', 'MET-32', 'Formateur', 'Formation de l’équipe, procédures', 4, '113 compétences sans procédure.', 'r'],
  ['animateur-reseau', 'MET-29', 'Animateur réseau', 'Visites, plan d’action, demandes au bureau', 1, 'CA des 7 derniers jours au-dessus de l’objectif.', 'r'],
];
const CSS = `
.ag{border-bottom:1px solid var(--color-border-tertiary)}
.ag-h{display:flex;align-items:baseline;gap:12px;padding:15px 22px 4px}
.ag-h b{font-weight:400;font-size:16px}.ag-h span{font-size:12px;color:var(--color-text-muted)}.ag-h .d{margin-left:auto}
.ag-g{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:10px;padding:12px 22px 18px}

.ag-c{display:flex;flex-direction:column;align-items:center;text-align:center;gap:2px;padding:6px 8px 10px;border:1px solid var(--color-border-tertiary);border-radius:11px;background:var(--color-surface);font:inherit;cursor:pointer;min-height:0}
.ag-c img{width:96px;height:84px;display:block}
.ag-c b{font-weight:400;font-size:12.5px;color:var(--color-text);white-space:nowrap}
.ag-c .f{font-size:11.5px;color:var(--color-text-muted);line-height:1.35;height:31px}
.ag-c .h{font-size:12px;margin-top:4px}.ag-c .p{font-size:11.5px;line-height:1.35;color:var(--color-text);height:47px}
.ag-c.on{border:2px solid var(--color-primary);background:rgba(141,29,44,.05);padding:5px 7px 9px}.ag-c.on b{color:var(--color-primary)}
.ag-c.r .p{color:var(--color-text-muted)}
.h1,.h2{color:#3f7a52}.h3{color:#5c5852}.h4{color:#7A5207}.h5{color:#A32014}
.ag-d{display:grid;grid-template-columns:230px 1fr;gap:22px;margin:0 22px 20px;padding:16px 20px 16px 12px;border:1px solid var(--color-border-tertiary);border-radius:11px;background:var(--color-background-secondary)}
.ag-d-q{text-align:center}.ag-d-q img{width:170px;height:149px;display:block;margin:0 auto}
.ag-d-q b{display:block;font-weight:400;font-size:15px}.ag-d-q span{display:block;font-size:12px;margin-top:2px}
.ag-d-t{font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:#5c5852;margin:2px 0 8px}
.ag-d table{width:100%;border-collapse:collapse;background:var(--color-surface);border:1px solid var(--color-border-tertiary);border-radius:8px;overflow:hidden}
.ag-d td{padding:11px 14px;font-size:13px;border-bottom:1px solid rgba(34,34,34,.06);vertical-align:middle}
.ag-d tr:last-child td{border-bottom:0}
.ag-d td.n{width:26px;color:#7a736a;padding-right:0}.ag-d td.q{color:#7a736a;font-size:12px}.ag-d td.a{text-align:right;white-space:nowrap}
.ag-d .ag-pied{display:flex;align-items:center;gap:10px;margin-top:12px;font-size:12px;color:#7a736a}
.ag-d .ag-pied .db-btn.pr{background:var(--color-primary);color:#fff;border-color:var(--color-primary)}
.ag-t{width:calc(100% - 44px);margin:10px 22px 18px;border-collapse:collapse}
.ag-t th{text-align:left;font-weight:400;font-size:11.5px;color:#7a736a;padding:7px 10px;background:#FBF9F5;border-bottom:1px solid var(--color-border-tertiary)}
.ag-t td{padding:5px 10px;font-size:13px;border-bottom:1px solid rgba(34,34,34,.06);vertical-align:middle}
.ag-t td.i{width:62px;padding:2px 6px}.ag-t td.i img{width:52px;height:45px;display:block}
.ag-t td.hm{white-space:nowrap}
.ag-t td.f,.ag-t td.r{color:#7a736a;font-size:12.5px}.ag-t td.c{width:24px;color:#7a736a;text-align:right}
.ag-t tr.on td{background:rgba(141,29,44,.05)}
`;
const img = (a, cls) => `<img${cls ? ` class="${cls}"` : ''} alt="" src="/trooper/metiers/trooper_M04-direction_${a[1]}_${a[0]}_H${a[4]}-${B[a[4]]}.svg">`;
const entete = `<header class="ag-h"><b>Votre équipe aujourd’hui</b><span>12 agents suivent Corbais. Cliquez sur un agent : il vous dit quoi faire.</span><span class="d">mesuré à 19 h 20</span></header>`;
const vignettes = sel => `<section class="ag">${entete}<div class="ag-g">${AGENTS.map(a => `<button class="ag-c${a[0] === sel ? ' on' : ''}${a[6] === 'r' ? ' r' : ''}">${img(a)}<b>${a[2]}</b><span class="f">${a[3]}</span><span class="h h${a[4]}">${H[a[4]]}</span><span class="p">${a[6] === 'r' ? 'Réseau : ' : ''}${a[5]}</span></button>`).join('')}</div>${sel ? detail(sel) : ''}</section>`;
/* Le clic : ce que l'agent propose au franchisé. Ici le Contrôle qualité, avec les vrais chiffres de Corbais du 04/12/2026. */
const TODO = [
  ['Refaire les 3 photos des comptoirs (pains, viennoiseries, pâtisseries)', 'notées 1 sur 5 ce matin : la photo ne montre pas le comptoir demandé', 'Ouvrir les contrôles'],
  ['Refaire la photo de l’étiquetage en chambre froide', 'notée 1 sur 5 : ni le lieu ni les étiquettes ne sont visibles', 'Ouvrir les contrôles'],
  ['Faire les tâches obligatoires à l’heure prévue', 'hier, 0 faite sur 13 ; 39 photos non rendues depuis le 1er décembre', 'Ouvrir les tâches'],
];
function detail(sel) {
  const a = AGENTS.find(x => x[0] === sel);
  return `<div class="ag-d"><div class="ag-d-q">${img(a)}<b>${a[2]}</b><span class="h${a[4]}">${H[a[4]]}</span></div>
    <div><p class="ag-d-t">À faire à Corbais, dans l’ordre</p>
    <table>${TODO.map((t, i) => `<tr><td class="n">${i + 1}</td><td>${t[0]}</td><td class="q">${t[1]}</td><td class="a"><button class="db-btn">${t[2]} ›</button></td></tr>`).join('')}</table>
    <div class="ag-pied"><button class="db-btn pr">Lui poser une question</button><button class="db-btn">Ajouter à mes tâches</button><span>Proposé à partir de vos tâches et de vos photos de contrôle, lues à 19 h 20.</span></div></div></div>`;
}
const tableau = sel => `<section class="ag">${entete}<table class="ag-t"><thead><tr><th></th><th>Agent</th><th>Ce qu’il suit pour vous</th><th>Humeur</th><th>Pourquoi</th><th></th></tr></thead><tbody>${AGENTS.map(a => `<tr${a[0] === sel ? ' class="on"' : ''}><td class="i">${img(a)}</td><td>${a[2]}</td><td class="f">${a[3]}</td><td class="hm h${a[4]}">${H[a[4]]}</td><td${a[6] === 'r' ? ' class="r"' : ''}>${a[6] === 'r' ? 'Réseau : ' : ''}${a[5]}</td><td class="c">›</td></tr>`).join('')}</tbody></table></section>`;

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
  const poser = async html => {
    await p.evaluate(h => { const pg = document.getElementById('db-ia-page'); pg.querySelectorAll('.ag').forEach(e => e.remove()); pg.insertAdjacentHTML('afterbegin', h);
      const t = pg.querySelector('.ia-h b'); if (t) { t.textContent = 'Poser une question'; } const s = pg.querySelector('.ia-h div span'); if (s) { s.textContent = 'À l’assistant de votre choix : il lit les chiffres de votre magasin et le manuel opératoire'; } }, html);
    await p.waitForFunction(() => [...document.querySelectorAll('.ag img')].every(i => i.complete && i.naturalWidth > 0), null, { timeout: 30000 });
    await p.evaluate(() => window.scrollTo(0, 0));
  };
  await poser(vignettes(null)); await photo('apres-a-vignettes'); await photo('apres-a-vignettes-page', true);
  await poser(vignettes('controle-qualite')); await photo('apres-a-clic'); await photo('apres-a-clic-page', true);
  await poser(tableau(null)); await photo('apres-b-tableau');
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
