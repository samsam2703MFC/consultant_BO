/* « Trooper dans l'assistant IA » — maquette (09/12/2026). RIEN N'EST CODÉ : l'après est dessiné dans les vraies pages
 * (HTML et CSS injectés), comme les maquettes de l'assistant d'avant.
 *
 * Demande de Sam : intégrer Trooper (/trooper/) dans l'Assistant IA du dashboard — l'agent choisi dans la frise du haut
 * dans une boîte (1/3), le résultat de son travail à côté (2/3) — puis, dans la même veine, déplacer Trooper dans le
 * consultant BO : « Assistant IA › Paramètres » (tout son back office) et « Assistant IA de la marque » (l'équivalent
 * de /trooper/ d'aujourd'hui, dans le panneau du consultant).
 *
 * Trois serveurs locaux, rien en ligne :
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> <site>/router.php &
 *   TROOPER_CONFIG=<banc>/config.php php -S 127.0.0.1:8098 -t trooper/public &      (Troop sur une base SQLite vide)
 *   php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
 *   node panel/docs/maquettes/assistant-trooper/capturer.cjs <banc> <cookie troop_s=…>
 * Le dashboard : la fausse API des vidéos (« Magasin démo », chiffres fictifs) et l'équipe que le vrai code calcule sur
 * une fausse réponse de Troop. Le cockpit : un siège simulé, sans données. Troop : sa vraie page et son vrai back office,
 * sur une base vide (une personne « PDG (banc) » posée pour l'ouvrir). Les chiffres du réseau dessinés sont fictifs. */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, BANC = process.argv[2], COOKIE = process.argv[3] || '';
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
const TROOP = 'http://127.0.0.1:8098/trooper/';
if (!BANC || !fs.existsSync(path.join(BANC, 'equipe.json')) || !COOKIE.includes('=')) { console.error('usage : node capturer.cjs <banc> <troop_s=…>'); process.exit(2); }
const EQUIPE = JSON.parse(fs.readFileSync(path.join(BANC, 'equipe.json'), 'utf8'));

/* ── Les styles des boîtes ajoutées (tokens du design system, sans badge ni bande sur un bord) ─────────────────── */
const CSS_DASH = `
.ia-modes{display:none!important}
.ag-d.tq{display:grid;grid-template-columns:1fr 2fr;gap:18px;padding:18px 22px 22px;align-items:start}
.ag-d.tq.tq-d{grid-template-columns:2fr 1fr}
.tq-a,.tq-r{background:var(--color-surface,#fff);border:1px solid var(--color-border-tertiary);border-radius:12px}
.tq-a{display:flex;flex-direction:column;min-height:560px}
.tq-a-h{display:flex;gap:12px;align-items:center;padding:14px 16px;border-bottom:1px solid var(--color-border-tertiary)}
.tq-a-h img{width:76px;height:66px;flex:none}
.tq-a-h b{display:block;font-weight:400;font-size:15px}.tq-a-h span{display:block;font-size:12px;margin-top:1px}
.tq-a-h small{display:block;font-size:11.5px;color:var(--color-text-muted);margin-top:2px}
.tq-fil{flex:1;padding:14px 16px;display:flex;flex-direction:column;gap:10px}
.tq-b{margin:0;max-width:88%;padding:9px 12px;border-radius:10px;font-size:13px;line-height:1.45}
.tq-b.lui{background:var(--color-background-secondary);align-self:flex-start}
.tq-b.toi{background:rgba(141,29,44,.07);color:var(--color-text);align-self:flex-end}
.tq-b i{display:block;font-style:normal;font-size:11px;color:var(--color-text-muted);margin-top:4px}
.tq-sug{display:flex;flex-direction:column;gap:6px;padding:0 16px 12px}
.tq-sug button{all:unset;cursor:pointer;font-size:12.5px;padding:8px 11px;border:1px solid var(--color-border-tertiary);border-radius:8px;background:#fff}
.tq-s{display:flex;gap:8px;padding:12px 16px 14px;border-top:1px solid var(--color-border-tertiary)}
.tq-s input{flex:1;min-width:0;font:inherit;font-size:13px;padding:9px 11px;border:1px solid var(--color-border-tertiary);border-radius:8px}
.tq-s button{width:40px;height:38px;border-radius:8px;border:0;background:var(--accent);color:#fff;display:grid;place-items:center}
.tq-s button.mic{background:#fff;border:1px solid var(--color-border-tertiary);color:var(--accent)}
.tq-s svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
.tq-r{padding:6px 0 16px}
.tq-o{display:flex;gap:2px;margin:10px 18px 4px;padding:3px;background:var(--color-background-secondary);border-radius:9px;width:max-content}
.tq-o button{all:unset;font-size:12.5px;padding:6px 14px;border-radius:7px;color:var(--color-text-muted);cursor:pointer}
.tq-o button.on{background:#fff;color:var(--color-text)}
.tq-r h3{font-weight:400;font-size:16px;margin:14px 18px 2px}.tq-r .s{font-size:12px;color:var(--color-text-muted);margin:0 18px 10px}
.tq-r .ag-d-k{padding:0 18px}
.tq-r table.tq-t{width:calc(100% - 36px);margin:6px 18px 0;border-collapse:collapse;font-size:13px}
.tq-t td{padding:10px 8px;border-top:1px solid var(--color-border-tertiary);vertical-align:middle}
.tq-t td.n{width:18px;color:var(--color-text-muted)}.tq-t td.q{color:var(--color-text-muted);font-size:12px}.tq-t td.a{text-align:right;white-space:nowrap}
.tq-t td.v{font-variant-numeric:tabular-nums;white-space:nowrap}
.tq-pied{font-size:11.5px;color:var(--color-text-muted);margin:12px 18px 0}
.tq-g{margin:4px 18px 0}
`;
const CSS_CK = `
.tq-ck{display:grid;grid-template-columns:1fr 2fr;gap:18px;align-items:start;margin-top:14px}
.tq-ck .bx{background:#fff;border:1px solid var(--line,#e4ddd2);border-radius:12px}
.tq-ck iframe{display:block;width:100%;height:800px;border:0;border-radius:12px}
.tq-fr{display:flex;gap:4px;justify-content:space-between;background:#fff;border:1px solid var(--line,#e4ddd2);border-radius:12px;padding:12px 10px 8px}
.tq-fr button{all:unset;cursor:pointer;width:84px;text-align:center;font-size:11.5px;line-height:1.25;padding:4px 2px 6px;border-radius:10px;border:2px solid transparent}
.tq-fr button.on{border-color:var(--accent)}
.tq-fr img{width:62px;height:54px;display:block;margin:0 auto 3px}
.tq-hd{display:flex;align-items:baseline;gap:12px;margin:2px 0 10px}.tq-hd b{font-size:15px;font-weight:400}.tq-hd span{font-size:12px;color:var(--muted,#7a736a)}
.tq-r2{padding:16px 20px 18px}
.tq-r2 h3{font-weight:400;font-size:16px;margin:0 0 2px}.tq-r2 .s{font-size:12px;color:var(--muted,#7a736a);margin:0 0 12px}
.tq-r2 table{width:100%;border-collapse:collapse;font-size:13px;margin-top:8px}
.tq-r2 th{font-weight:400;font-size:11.5px;color:var(--muted,#7a736a);text-align:right;padding:6px 8px;letter-spacing:.02em}
.tq-r2 th:first-child,.tq-r2 td:first-child{text-align:left}
.tq-r2 td{padding:9px 8px;border-top:1px solid var(--line,#e4ddd2);text-align:right;font-variant-numeric:tabular-nums}
.tq-r2 .ko{color:#A32014}.tq-r2 .or{color:#7A5207}.tq-r2 .ok{color:#2f6b45}
.tq-r2 .pied{font-size:11.5px;color:var(--muted,#7a736a);margin:12px 0 0}
.tq-o2{display:flex;gap:2px;padding:3px;background:var(--color-background-secondary,#f1ece5);border-radius:9px;width:max-content;margin-bottom:12px}
.tq-o2 button{all:unset;font-size:12.5px;padding:6px 14px;border-radius:7px;color:var(--muted,#7a736a)}.tq-o2 button.on{background:#fff;color:var(--ink,#1f1b16)}
.tq-adm{background:#fff;border:1px solid var(--line,#e4ddd2);border-radius:12px;overflow:hidden;margin-top:12px}
.tq-adm iframe{display:block;width:100%;height:780px;border:0}
.tq-onglets{display:flex;flex-wrap:wrap;gap:2px;padding:3px;background:var(--color-background-secondary,#f1ece5);border-radius:9px;width:max-content}
.tq-onglets button{all:unset;font-size:12.5px;padding:6px 13px;border-radius:7px;color:var(--muted,#7a736a)}.tq-onglets button.on{background:#fff;color:var(--ink,#1f1b16)}
`;
// Le back office de Troop dans le cockpit : sans sa barre ni son rail (les sections passent en onglets du cockpit).
const CSS_ADMIN = `.barre,.menu.rail{display:none!important}.corps{margin-left:0!important;padding:132px 28px 40px!important}.bande-postes{left:0!important;top:0!important}body{background:#fff!important}`;
// La page de Troop dans la boîte : sans son en-tête (l'état de la clé) — la boîte du cockpit dit qui parle.
const CSS_TROOP = `.top .etat{display:none!important}.app{padding-top:4px}`;

const SVG_MIC = '<svg viewBox="0 0 24 24"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21"/></svg>';
const SVG_ENV = '<svg viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';

/** Les barres du panier moyen (fictif, 8 semaines) et la normale du magasin, au design system : une seule échelle, 0 inclus. */
function barresPanier() {
  const V = [10.6, 10.9, 11.2, 10.8, 10.4, 10.1, 9.9, 9.8], N = 11, W = 640, H = 170, x0 = 34, y0 = 14, h = 130, max = 12;
  const bw = (W - x0 - 10) / V.length, y = v => y0 + h - v / max * h;
  let s = `<svg viewBox="0 0 ${W} ${H}" width="100%" style="display:block;font:11px var(--font-ui,sans-serif);color:var(--color-text-muted)">`;
  [0, 4, 8, 12].forEach(t => { s += `<line x1="${x0}" x2="${W - 6}" y1="${y(t)}" y2="${y(t)}" stroke="var(--color-border-tertiary)"/><text x="${x0 - 6}" y="${y(t) + 4}" text-anchor="end" fill="currentColor">${t} €</text>`; });
  V.forEach((v, i) => { const xx = x0 + i * bw + 8; s += `<rect x="${xx}" y="${y(v)}" width="${bw - 16}" height="${y0 + h - y(v)}" rx="3" fill="${i === V.length - 1 ? '#8D1D2C' : '#c9b9b0'}"/>`
    + `<text x="${xx + (bw - 16) / 2}" y="${y0 + h + 14}" text-anchor="middle" fill="currentColor">S${42 + i}</text>`
    + (i === V.length - 1 ? `<text x="${xx + (bw - 16) / 2}" y="${y(v) - 5}" text-anchor="middle" fill="#8D1D2C">9,8 €</text>` : ''); });
  s += `<line x1="${x0}" x2="${W - 6}" y1="${y(N)}" y2="${y(N)}" stroke="#1f1b16" stroke-dasharray="4 4"/><text x="${W - 8}" y="${y(N) - 5}" text-anchor="end" fill="#1f1b16">la normale : 11 €</text></svg>`;
  return s;
}

/* ── Le dashboard ──────────────────────────────────────────────────────────────────────────────────────────── */
async function dashboard(b) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(JSON.stringify(EQUIPE)); E.magasin = 'Magasin démo'; E.agents.forEach(a => { a.mesureA = '15:25'; }); return r.fulfill({ status: 200, json: E }); });
  await ctx.route('**/api/cockpit/assistant/magasin/rapport*', r => { const a = new URL(r.request().url()).searchParams.get('agent'), f = path.join(BANC, 'rapport-' + a + '.json');
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'application/json', body: fs.readFileSync(f) }) : r.fulfill({ json: {} }); });
  const p = await ctx.newPage(); p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`http://127.0.0.1:8099/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g', { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce, .db-maj { display: none !important; }' });
  await p.waitForFunction(() => { const I = [...document.querySelectorAll('.ag-g img')]; return I.length && I.every(i => i.complete && i.naturalWidth > 0); }, null, { timeout: 30000 });
  await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 880);
  return p;
}
const ouvrirAgent = async (p, id) => { await p.click(`[data-iaagent="${id}"]`); await p.waitForSelector('.ag-d .ag-rap', { timeout: 30000 }); await p.mouse.move(5, 880); await p.waitForTimeout(600); };

/** La boîte de l'agent (1/3) et le résultat (2/3), à la place du panneau d'aujourd'hui. `cote` : 'g' agent à gauche, 'd' à droite. */
async function poserTrooper(p, { cote, etat }) {
  await p.addStyleTag({ content: CSS_DASH });
  await p.evaluate(({ cote, etat, MIC, ENV, BARRES }) => {
    const d = document.querySelector('.ag-d'), q = d.querySelector('.ag-d-q');
    const img = q.querySelector('img').src, nom = q.querySelector('b').textContent, hum = q.querySelector('span').outerHTML, fct = (q.querySelector('.f') || {}).textContent || '';
    const k = d.querySelector('.ag-d-k'), nAF = k.querySelectorAll('table:first-of-type tr').length;
    const questions = ['Où en sont mes offres ?', 'Comment faire monter mon panier ?', 'Mes prix sont-ils bien placés face à la concurrence ?', 'Quel bundle créer cette semaine ?'];
    const fil = etat === 'question'
      ? `<p class="tq-b lui">Hello. Panier à 9,8 € cette semaine, la normale est à 11 €. Pas de quoi pavoiser. On s’y met ?</p>
         <p class="tq-b toi">Comment faire monter mon panier ?</p>
         <p class="tq-b lui">Trois leviers, du plus rapide au plus lent. Les chiffres et les boutons sont ${cote === 'g' ? 'à droite' : 'à gauche'}.<i>répondu à 15 h 26</i></p>`
      : `<p class="tq-b lui">Hello. Panier à 9,8 € cette semaine, la normale est à 11 €. Pas de quoi pavoiser. ${nAF} choses à faire, dans l’ordre, ${cote === 'g' ? 'à droite' : 'à gauche'}. Une question ?</p>`;
    const sug = (etat === 'question' ? questions.filter(x => !/panier/.test(x)) : questions).map(x => `<button type="button">${x}</button>`).join('');
    const agent = `<section class="tq-a"><header class="tq-a-h"><img src="${img}" alt=""><div><b>${nom}</b>${hum}<small>${fct}</small></div></header>
      <div class="tq-fil">${fil}</div><div class="tq-sug">${sug}</div>
      <form class="tq-s" onsubmit="return false"><input placeholder="Écrivez à ${nom}…"><button type="button" class="mic" aria-label="Parler">${MIC}</button><button type="button" aria-label="Envoyer">${ENV}</button></form></section>`;
    const onglets = on => `<nav class="tq-o">${[['rep', 'Sa réponse'], ['af', 'À faire · ' + nAF], ['rap', 'Son rapport']].map(([c, t]) => `<button class="${c === on ? 'on' : ''}">${t}</button>`).join('')}</nav>`;
    const r = document.createElement('section'); r.className = 'tq-r';
    if (etat === 'question') {
      r.innerHTML = onglets('rep') + `<h3>Faire monter le panier : trois leviers</h3><p class="s">Panier moyen des 8 dernières semaines, la semaine en cours en bordeaux</p>
        <div class="tq-g">${BARRES}</div>
        <table class="tq-t"><tbody>
          <tr><td class="n">1</td><td>Proposer une vente additionnelle à chaque client</td><td class="q">un ticket sur trois avec un 2ᵉ article suffit pour revenir à 11 €</td><td class="a"><button type="button" class="db-btn">Voir mon panier moyen ›</button></td></tr>
          <tr><td class="n">2</td><td>Pousser le menu et le deuxième article</td><td class="q">articles par ticket : 1,6 · la normale : 1,9</td><td class="a"><button type="button" class="db-btn">Voir l’analyse ›</button></td></tr>
          <tr><td class="n">3</td><td>Créer un bundle petit-déjeuner</td><td class="q">café + viennoiserie, de 7 h à 10 h</td><td class="a"><button type="button" class="db-btn">Créer un bundle ›</button></td></tr>
        </tbody></table><p class="tq-pied">Rédigé par l’agent à partir des chiffres du magasin. Vérifiez avant d’agir.</p>`;
    } else {
      r.innerHTML = onglets('af'); r.appendChild(k);
    }
    d.className = 'ag-d tq' + (cote === 'd' ? ' tq-d' : ''); d.innerHTML = '';
    if (cote === 'g') { d.insertAdjacentHTML('beforeend', agent); d.appendChild(r); } else { d.appendChild(r); d.insertAdjacentHTML('beforeend', agent); }
  }, { cote, etat, MIC: SVG_MIC, ENV: SVG_ENV, BARRES: barresPanier() });
  await p.waitForTimeout(400);
}
const photoPleine = async (p, nom) => { await p.evaluate(() => window.scrollTo(0, 0)); await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom, p.err.length ? p.err : ''); };

/* ── Le cockpit ────────────────────────────────────────────────────────────────────────────────────────────── */
async function cockpit(b) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1060 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  const [n, v] = COOKIE.split('='); await ctx.addCookies([{ name: n, value: v, domain: '127.0.0.1', path: '/' }]);
  await ctx.route('**/api/cockpit/**', r => { const pa = new URL(r.request().url()).pathname.replace(/.*\/api\/cockpit/, '');
    return r.fulfill({ json: pa === '/acces/moi' ? { connecte: true, role: 'siege', nom: 'Siège', shops: [] } : pa === '/auth/status' ? { authed: true, configured: true } : {} }); });
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  const p = await ctx.newPage(); p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto('http://127.0.0.1:8099/#assistantCoachs', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.sidebar__item.is-active', { timeout: 30000 });
  await p.waitForTimeout(1200);
  await p.evaluate(() => { const x = document.getElementById('panne-rendu'); if (x) { x.remove(); } });
  await p.addStyleTag({ content: CSS_CK + '#panne-rendu{display:none!important}' });
  return p;
}
/** Le groupe « Assistant IA » en tête du rail ; `actif` : l'entrée allumée. L'entrée « Assistant · agents » y rejoint le groupe. */
async function railAssistant(p, actif, titre, intro) {
  await p.evaluate(({ actif, titre, intro }) => {
    const ico = '<span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="7" width="14" height="11" rx="3"/><path d="M12 7V4M9 12h.01M15 12h.01M9.5 15h5"/></svg></span>';
    const groupes = document.querySelector('.sidebar__groups');
    document.querySelectorAll('.sidebar__item.is-active').forEach(x => { x.classList.remove('is-active'); x.removeAttribute('aria-current'); });
    const ancien = [...document.querySelectorAll('.sidebar__item')].find(x => /Assistant · agents/.test(x.textContent)); if (ancien) { ancien.remove(); }
    const e = (t, on) => `<button class="sidebar__item${on ? ' is-active' : ''}"${on ? ' aria-current="page"' : ''}>${ico}<span class="sidebar__item-label">${t}</span></button>`;
    groupes.insertAdjacentHTML('afterbegin', `<div class="sidebar__group"><div class="sidebar__group-label">Assistant IA</div>${e('Assistant de la marque', actif === 'marque')}${e('Agents des magasins', actif === 'magasins')}${e('Paramètres', actif === 'parametres')}</div>`);
    // L'en-tête de la page : son sur-titre et son titre.
    [...document.querySelectorAll('body *')].filter(x => x.children.length === 0 && /^\s*(Vue franchisé|VUE FRANCHISÉ)\s*$/i.test(x.textContent)).forEach(x => { x.textContent = 'Assistant IA'; });
    [...document.querySelectorAll('body *')].filter(x => x.children.length === 0 && /^\s*Assistant · agents\s*$/.test(x.textContent)).forEach(x => { x.textContent = titre; });
    const pg = document.querySelector('#main-scroll .shell-page'); pg.innerHTML = `<p class="shell-sub page-intro">${intro}</p><div id="tq-ici"></div>`;
  }, { actif, titre, intro });
}

/* ── Les captures ──────────────────────────────────────────────────────────────────────────────────────────── */
(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });

  // 1. Dashboard, avant : l'agent choisi, son panneau d'aujourd'hui.
  let p = await dashboard(b);
  await ouvrirAgent(p, 'specialiste-vente');
  await photoPleine(p, 'avant-dashboard');
  // 2. A : l'agent à droite (1/3), le résultat à gauche (2/3), après une question.
  await poserTrooper(p, { cote: 'd', etat: 'question' }); await photoPleine(p, 'apres-1-dashboard-agent-a-droite');
  await p.context().close();
  // 3. B : l'agent à gauche (1/3), le résultat à droite (2/3), après une question ; puis l'arrivée sur l'agent.
  p = await dashboard(b); await ouvrirAgent(p, 'specialiste-vente');
  await poserTrooper(p, { cote: 'g', etat: 'question' }); await photoPleine(p, 'apres-2-dashboard-agent-a-gauche');
  await p.context().close();
  p = await dashboard(b); await ouvrirAgent(p, 'specialiste-vente');
  await poserTrooper(p, { cote: 'g', etat: 'arrivee' }); await photoPleine(p, 'apres-2b-dashboard-arrivee-sur-agent');
  await p.context().close();

  // 4. Cockpit, avant : « Assistant · agents » (Outils magasin) ; Troop est à part, à /trooper/ (captures avant-troop*).
  p = await cockpit(b);
  await p.screenshot({ path: path.join(OUT, 'avant-cockpit.png') }); console.log('✓ avant-cockpit');

  // 5. Cockpit › Assistant IA › Assistant de la marque : la frise des douze postes (humeur du réseau), Troop (1/3), le résultat (2/3).
  await railAssistant(p, 'marque', 'Assistant de la marque', 'Troop et ses douze agents, pour le siège : choisissez un agent dans la frise, parlez-lui à gauche, son travail s’affiche à droite.');
  const frise = EQUIPE.agents.map(a => ({ id: a.id, nom: a.nom, img: a.portrait.replace(/_H\d-[a-z-]+\.svg$/, a.id === 'directeur-financier' ? '_H4-pas-content.svg' : a.humeur >= 5 ? '_H3-neutre.svg' : '_H2-content.svg') }));
  await p.evaluate(({ frise, TROOP }) => {
    document.getElementById('tq-ici').outerHTML = `<div class="tq-fr">${frise.map(a => `<button class="${a.id === 'directeur-financier' ? 'on' : ''}"><img src="${a.img}" alt="">${a.nom}</button>`).join('')}</div>
      <div class="tq-ck"><div class="bx"><iframe id="tq-troop" src="${TROOP}"></iframe></div>
      <div class="bx tq-r2"><div class="tq-o2"><button class="on">Sa réponse</button><button>Son rapport du matin</button><button>Questions · 2</button><button>Mémoire</button></div>
        <h3>Le réseau aujourd’hui, à 15 h 25</h3><p class="s">Le Directeur financier · CA du jour face à l’objectif, magasin par magasin</p>
        <table><thead><tr><th>Magasin</th><th>CA du jour</th><th>Objectif</th><th>Atteint</th><th>Panier</th><th>Food cost, semaine</th><th>Salaires, semaine</th></tr></thead><tbody>
          <tr><td>Magasin A</td><td>2 310 €</td><td>2 150 €</td><td class="ok">107 %</td><td>11,9 €</td><td>31,2 %</td><td>18,4 %</td></tr>
          <tr><td>Magasin B</td><td>1 640 €</td><td>1 910 €</td><td class="or">86 %</td><td>10,4 €</td><td class="or">33,8 %</td><td class="ko">21,7 %</td></tr>
          <tr><td>Magasin C</td><td>1 980 €</td><td>1 870 €</td><td class="ok">106 %</td><td>12,3 €</td><td>30,9 %</td><td>17,1 %</td></tr>
          <tr><td>Magasin D</td><td>1 120 €</td><td>1 530 €</td><td class="ko">73 %</td><td>9,8 €</td><td class="ko">35,6 %</td><td class="ko">23,4 %</td></tr>
          <tr><td><b style="font-weight:500">Réseau</b></td><td>7 050 €</td><td>7 460 €</td><td class="or">94 %</td><td>11,1 €</td><td>32,6 %</td><td>19,9 %</td></tr>
        </tbody></table>
        <p class="pied">Chiffres fictifs (maquette). En vrai : lus par Troop dans le cockpit, comme aujourd’hui (outil « cockpit_lire »).</p></div></div>`;
  }, { frise, TROOP });
  const f = await (await p.waitForSelector('#tq-troop')).contentFrame();
  await f.waitForSelector('#bulle', { timeout: 30000 }); await p.waitForTimeout(2500);
  await f.addStyleTag({ content: CSS_TROOP });
  await f.evaluate(() => {
    document.getElementById('bulle').textContent = 'Hello, on est à 94 % de l’objectif aujourd’hui. Le magasin D traîne, comme d’habitude. Comment puis-je t’aider ?';
    const q = document.getElementById('qui'); if (q) { q.textContent = 'Directeur financier'; }
    const d = document.getElementById('dit-pdg'); if (d) { d.hidden = false; d.textContent = 'Où en est le réseau aujourd’hui ?'; }
    const pu = document.getElementById('puces'); if (pu) { pu.innerHTML = ['Pourquoi le magasin D ?', 'Et la semaine ?'].map(t => `<button type="button" class="puce">${t}</button>`).join(''); }
  });
  await p.waitForTimeout(800);
  await p.screenshot({ path: path.join(OUT, 'apres-3-cockpit-assistant-de-la-marque.png') }); console.log('✓ apres-3-cockpit-assistant-de-la-marque', p.err.length ? p.err : '');
  await p.context().close();

  // 6. Cockpit › Assistant IA › Paramètres : tout le back office de Troop, ses sections en onglets du cockpit.
  p = await cockpit(b);
  await railAssistant(p, 'parametres', 'Paramètres de l’assistant', 'Tout le réglage de Troop et de ses agents : qui y a accès, le budget, les postes et leurs fiches, les rapports, les humeurs, le moteur et les clés.');
  await p.evaluate(TROOP => {
    const o = ['Accès', 'Personnes', 'Budget', 'Postes', 'Rapports', 'Humeurs', 'Danses', 'Moteur et clés', 'Activité'];
    document.getElementById('tq-ici').outerHTML = `<div class="tq-onglets">${o.map(t => `<button class="${t === 'Postes' ? 'on' : ''}">${t}</button>`).join('')}</div>
      <div class="tq-adm"><iframe id="tq-admin" src="${TROOP}admin/"></iframe></div>`;
  }, TROOP);
  const fa = await (await p.waitForSelector('#tq-admin')).contentFrame();
  await fa.waitForSelector('#menu [data-s="postes"]', { timeout: 30000 }); await p.waitForTimeout(1200);
  await fa.click('#menu [data-s="postes"]'); await p.waitForTimeout(1500);
  await fa.addStyleTag({ content: CSS_ADMIN }); await p.waitForTimeout(500);
  await p.screenshot({ path: path.join(OUT, 'apres-4-cockpit-parametres.png') }); console.log('✓ apres-4-cockpit-parametres', p.err.length ? p.err : '');
  await p.context().close();

  // Avant, Troop à part : sa page et son back office (captures de la page servie en local).
  const ctx = await b.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  const [n, v] = COOKIE.split('='); await ctx.addCookies([{ name: n, value: v, domain: '127.0.0.1', path: '/' }]);
  p = await ctx.newPage();
  await p.goto(TROOP, { waitUntil: 'networkidle' }); await p.waitForTimeout(2500); await p.screenshot({ path: path.join(OUT, 'avant-troop.png') }); console.log('✓ avant-troop');
  await p.goto(TROOP + 'admin/', { waitUntil: 'networkidle' }); await p.waitForTimeout(1200);
  await p.click('#menu [data-s="postes"]'); await p.waitForTimeout(1500); await p.screenshot({ path: path.join(OUT, 'avant-troop-backoffice.png') }); console.log('✓ avant-troop-backoffice');
  await b.close();
})();
