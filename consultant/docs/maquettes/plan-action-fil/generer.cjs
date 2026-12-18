// Plan d'action › le fil du franchisé (18/12/2026, Sam : « dans le plan d'action on doit pouvoir avoir un fil (comme celui
// de franchisé suivi) avec les visios et contrôles, les tâches à faire ou faites, histoire que le franchisé puisse voir les
// rapports, ce qu'il a à faire, ce qui est en train d'être fait »).
// L'AVANT est le vrai dashboard (?vue=actions), servi avec la fausse API des vidéos (panel/tools/videos/mock.js : Magasin
// démo, consultant Marc, données inventées). L'APRÈS remplace le contenu du module par la maquette, avec les jetons du
// design system. Rien n'est lu ni écrit en ligne.
//   node consultant/docs/maquettes/plan-action-fil/generer.cjs
const { chromium } = require('playwright');
const { spawn, execFileSync } = require('child_process');
const path = require('path'), fs = require('fs'), os = require('os');
const ICI = __dirname, DEPOT = path.resolve(ICI, '../../../..');
const { DEMO, nouveauContexte } = require(path.join(DEPOT, 'panel/tools/videos/mock.js'));
const PORT = +(process.env.FILM_PORT || 8099);

const CSS = `
.pf{max-width:1180px}
.pf-hd h1{font:400 var(--font-size-page-title,28px)/1.2 var(--font-display);margin:0}
.pf-hd .s{color:var(--color-text-muted);font-size:13px;margin-top:4px}
.pf-f{display:flex;gap:6px;flex-wrap:wrap;margin:16px 0 18px}
.pf-f button{font:inherit;font-size:12.5px;border:1px solid var(--line);background:#fff;border-radius:999px;padding:5px 12px;color:var(--color-text);cursor:pointer}
.pf-f button b{font-weight:400;color:var(--color-text-muted);margin-left:4px}
.pf-f button.on{border-color:var(--accent);color:var(--accent);background:rgba(141,29,44,.05)}
.pf-cols{display:grid;grid-template-columns:1fr 330px;gap:22px;align-items:start}
.pf-card{background:#fff;border:1px solid var(--line);border-radius:12px;padding:14px 16px}
.pf-cap{font-size:11px;letter-spacing:.12em;text-transform:uppercase;color:var(--color-text-muted);margin:0 0 8px}
.pf-venir{margin-bottom:18px}
.pf-venir h3,.pf-cote h3{margin:0 0 2px;font:400 17px var(--font-display)}
.pf-venir .l{font-size:13px;line-height:1.6}
.pf-venir .l a,.pf-lien{color:var(--accent);text-decoration:none;cursor:pointer}
.pf-mois{font-size:11px;letter-spacing:.12em;text-transform:uppercase;color:var(--color-text-muted);margin:18px 0 8px 96px}
.pf-e{display:grid;grid-template-columns:84px 14px 1fr;gap:0 12px;position:relative}
.pf-e .d{font-size:12px;color:var(--color-text-muted);text-align:right;padding-top:15px;line-height:1.35}
.pf-e .t{position:relative}
.pf-e .t:before{content:'';position:absolute;left:6px;top:0;bottom:0;width:1px;background:var(--line)}
.pf-e .t i{position:absolute;left:2px;top:18px;width:9px;height:9px;border-radius:50%;background:#fff;border:1.5px solid var(--color-text-muted)}
.pf-e .t i.v{border-color:var(--accent);background:var(--accent)}
.pf-e .c{margin:0 0 10px}
.pf-k{font-size:11.5px;color:var(--color-text-muted)}
.pf-ti{font-size:14.5px;margin:2px 0 3px}
.pf-x{font-size:12.5px;color:var(--color-text-muted);line-height:1.5}
.pf-ok{color:var(--green)}.pf-att{color:var(--prize-ink)}.pf-ko{color:var(--stop)}
.pf-acts{margin-top:8px;border-top:1px solid var(--row-line);padding-top:6px}
.pf-a{display:grid;grid-template-columns:1fr auto;gap:10px;font-size:12.5px;padding:5px 0;border-bottom:1px solid var(--row-line)}
.pf-a:last-child{border-bottom:0}
.pf-a small{display:block;color:var(--color-text-muted);font-size:11.5px}
.pf-btns{display:flex;gap:8px;margin-top:9px;flex-wrap:wrap}
.pf-btn{font:inherit;font-size:12.5px;border:1px solid var(--line);background:#fff;border-radius:8px;padding:6px 11px;color:var(--color-text)}
.pf-btn.p{background:var(--accent);border-color:var(--accent);color:#fff}
.pf-q{font-size:12.5px;line-height:1.5;border-left:2px solid var(--line);padding-left:9px;margin-top:6px;color:var(--color-text)}
.pf-cote .pf-card{margin-bottom:14px}
.pf-cote .r{display:grid;grid-template-columns:1fr auto;gap:8px;font-size:12.5px;padding:6px 0;border-bottom:1px solid var(--row-line)}
.pf-cote .r:last-child{border-bottom:0}
.pf-cote .r small{display:block;color:var(--color-text-muted);font-size:11.5px}
.pf-rap{margin-top:10px;border-top:1px solid var(--row-line);padding-top:10px;font-size:12.5px;line-height:1.55}
.pf-rap h4{font:400 11px var(--font-ui);letter-spacing:.12em;text-transform:uppercase;color:var(--color-text-muted);margin:10px 0 4px}
.pf-ph{display:flex;gap:8px;margin-top:6px}
.pf-ph span{width:92px;height:70px;border-radius:6px;background:linear-gradient(135deg,#e9e2d6,#d8cfc0);display:flex;align-items:flex-end;padding:4px 6px;font-size:10.5px;color:var(--color-text-muted)}
.pf-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-top:6px}
.pf-grid div{border:1px solid var(--row-line);border-radius:8px;padding:7px 9px}
.pf-grid b{display:block;font-weight:400;font-size:16px}
`;

const venir = `<div class="pf-card pf-venir"><div class="pf-cap">À venir</div><h3>Visite en visio · jeudi 26 novembre, 10:00 à 11:00</h3>
  <div class="l">Marc · Visite régulière · <a>Rejoindre la visio ›</a></div>
  <div class="l pf-x">Au programme : les bûches de Noël, le frigo boissons, les horaires de décembre.</div>
  <div class="l"><span class="pf-att">2 photos à envoyer avant le 25 novembre</span> · <a>Envoyer les photos ›</a></div></div>`;

const e = (date, vis, html) => `<div class="pf-e"><div class="d">${date}</div><div class="t"><i class="${vis ? 'v' : ''}"></i></div><div class="c pf-card">${html}</div></div>`;
const action = (titre, etat, cls, sous) => `<div class="pf-a"><div>${titre}${sous ? `<small>${sous}</small>` : ''}</div><div class="${cls}">${etat}</div></div>`;

const RAPPORT = `<div class="pf-rap"><div>« Une belle équipe, une vitrine qui donne envie. Deux points à reprendre avant la visio du 26 : le frigo boissons et les étiquettes de prix. »</div>
  <h4>Ce qui va bien</h4><div>La vitrine sucrée est pleine à 16 h, l'accueil est souriant, la réserve est rangée.</div>
  <h4>Le vrai problème</h4><div>Le frigo boissons monte au-dessus de 7\u00a0°C l'après-midi : le thermostat n'est pas relevé.</div>
  <h4>Recommandation</h4><div>Relever la température à 11 h et à 16 h, et la noter sur la feuille du frigo.</div>
  <h4>Contrôles</h4><div class="pf-grid"><div>Checklist<b>42 / 48</b><span class="pf-x">points conformes</span></div><div>Contrôle qualité<b>2 / 3</b><span class="pf-x">produits conformes</span></div><div>Évaluation<b>4,1 / 5</b><span class="pf-x">six notes</span></div></div>
  <h4>Photos</h4><div class="pf-ph"><span>vitrine</span><span>frigo boissons</span><span>étiquettes</span><span>réserve</span></div>
  <div class="pf-btns"><button class="pf-btn">Télécharger le PDF</button><span class="pf-x" style="align-self:center">envoyé le 13 novembre, lu le 13 novembre</span></div></div>`;

const fil = ouvert => `<div class="pf-mois">Novembre 2026</div>
  ${e('19 nov.<br>14:12', false, `<div class="pf-k">Action du plan · photo envoyée</div><div class="pf-ti">Étiquettes de prix manquantes en vitrine sucrée</div>
    <div class="pf-x"><span class="pf-att">En cours : à valider par Marc</span> · photo envoyée par vous le 19 novembre</div>`)}
  ${e('17 nov.', false, `<div class="pf-k">Tâche du bureau · de Sam</div><div class="pf-ti">Envoyer 6 photos des quiches grand format</div>
    <div class="pf-x"><span class="pf-att">À faire avant le 28 novembre</span> · pour le post de la semaine prochaine</div>
    <div class="pf-btns"><button class="pf-btn p">Répondre au bureau</button></div>`)}
  ${e('14 nov.', false, `<div class="pf-k">Action du plan · retour de Marc</div><div class="pf-ti">Frigo boissons au-dessus de 7\u00a0°C</div>
    <div class="pf-x"><span class="pf-ko">À reprendre · en retard de 5 jours</span> (délai : 14 novembre)</div>
    <div class="pf-q">« La photo ne montre pas le thermomètre. »</div>
    <div class="pf-btns"><button class="pf-btn p">Envoyer une nouvelle photo</button></div>`)}
  ${e('12 nov.<br>9:30', true, `<div class="pf-k">Visite sur place · régulière · Marc</div><div class="pf-ti">Rapport de visite</div>
    <div class="pf-x">Checklist 42 / 48 · contrôle qualité 2 produits conformes sur 3 · <span class="pf-ok">rapport lu le 13 novembre</span></div>
    <div class="pf-acts"><div class="pf-k" style="margin-bottom:2px">3 actions décidées</div>
      ${action('Frigo boissons au-dessus de 7\u00a0°C', 'à reprendre', 'pf-ko', 'P0 · délai 14 novembre')}
      ${action('Étiquettes de prix manquantes en vitrine sucrée', 'en cours', 'pf-att', 'P1 · délai 21 novembre')}
      ${action('Ranger la réserve sèche', 'fait', 'pf-ok', 'P2 · validée le 10 novembre')}</div>
    ${ouvert ? RAPPORT : '<div class="pf-btns"><button class="pf-btn">Lire le rapport ›</button><button class="pf-btn">PDF</button></div>'}`)}
  ${e('10 nov.', false, `<div class="pf-k">Action du plan · validée par Marc</div><div class="pf-ti">Ranger la réserve sèche</div><div class="pf-x"><span class="pf-ok">Fait</span> · votre photo du 9 novembre, validée le 10 novembre</div>`)}
  ${e('5 nov.<br>15:00', true, `<div class="pf-k">Visio · contrôle des prix · Marc</div><div class="pf-ti">Rapport de visio</div>
    <div class="pf-x">Formulaire « Visite · Contrôle des prix » 18 / 20 · aucune action · <span class="pf-ok">rapport lu le 6 novembre</span></div>
    <div class="pf-btns"><button class="pf-btn">Lire le rapport ›</button><button class="pf-btn">PDF</button></div>`)}
  <div class="pf-mois">Octobre 2026</div>
  ${e('28 oct.', true, `<div class="pf-k">Client mystère</div><div class="pf-ti">Passage du 28 octobre · 15,5 / 20</div><div class="pf-x">Accueil 4 / 5 · produits 4 / 5 · propreté 3,5 / 5 · caisse 4 / 5</div>
    <div class="pf-btns"><button class="pf-btn">Le rapport PDF</button></div>`)}
  ${e('15 oct.<br>10:00', true, `<div class="pf-k">Visite sur place · régulière · Marc</div><div class="pf-ti">Rapport de visite</div>
    <div class="pf-x">Checklist 45 / 48 · 2 actions décidées, <span class="pf-ok">faites toutes les deux</span> · rapport lu le 16 octobre</div>
    <div class="pf-btns"><button class="pf-btn">Lire le rapport ›</button></div>`)}
  <div class="pf-btns" style="margin-left:110px"><button class="pf-btn">Voir les mois d’avant</button></div>`;

const cote = `<aside class="pf-cote"><div class="pf-card"><h3>À faire</h3>
  <div class="r"><div>Frigo boissons au-dessus de 7\u00a0°C<small>action · visite du 12 novembre</small></div><div class="pf-ko">en retard de 5 j</div></div>
  <div class="r"><div>Envoyer 6 photos des quiches<small>tâche du bureau · Sam</small></div><div class="pf-att">avant le 28/11</div></div>
  <div class="r"><div>2 photos pour la visio<small>avant la visio du 26 novembre</small></div><div class="pf-att">avant le 25/11</div></div></div>
  <div class="pf-card"><h3>En cours</h3>
  <div class="r"><div>Étiquettes de prix en vitrine sucrée<small>votre photo du 19 novembre</small></div><div class="pf-att">à valider par Marc</div></div></div>
  <div class="pf-card"><h3>Fait ce mois-ci</h3>
  <div class="r"><div>Ranger la réserve sèche<small>validée par Marc</small></div><div class="pf-ok">10/11</div></div></div></aside>`;

const apres = ouvert => `<style>${CSS}</style><div class="pf"><div class="pf-hd"><h1>Mon plan d’action</h1><div class="s">Magasin démo · 3 à faire · 1 en cours · 1 fait ce mois-ci</div></div>
  <div class="pf-f"><button class="on">Tout</button><button>À faire<b>3</b></button><button>En cours<b>1</b></button><button>Fait<b>1</b></button><button>Visites, visios et rapports<b>4</b></button></div>
  <div class="pf-cols"><div>${venir}${fil(ouvert)}</div>${cote}</div></div>`;

async function serveur() {
  const site = fs.mkdtempSync(path.join(os.tmpdir(), 'pf-site-'));
  execFileSync('php', [path.join(DEPOT, 'shared/bin/assembler_public.php'), site], { stdio: 'ignore' });
  const php = spawn('php', ['-S', '127.0.0.1:' + PORT, '-t', site], { stdio: 'ignore' });
  for (let i = 0; i < 40; i++) { try { const r = await fetch('http://127.0.0.1:' + PORT + '/dashboard/index.html'); if (r.ok) { return php; } } catch (e) { /* pas encore */ } await new Promise(r => setTimeout(r, 250)); }
  php.kill(); throw new Error('serveur local muet sur ' + PORT);
}

(async () => {
  let php = null;
  try { await fetch('http://127.0.0.1:' + PORT + '/dashboard/index.html'); } catch (e) { php = await serveur(); }
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  const p = await ctx.newPage();
  const vue = async (nom, html) => {
    await p.goto('http://127.0.0.1:' + PORT + '/dashboard/?shop=' + DEMO.shop + '&vue=actions');
    await p.waitForTimeout(2200);
    // L'annonce d'une nouvelle vidéo (tutos.js) n'a rien à voir avec la page : on la range.
    await p.evaluate(() => document.querySelectorAll('[data-tu="tard"]').forEach(b => { const a = b.closest('.tu-a') || b.parentElement.parentElement; a.remove(); }));
    if (html) { await p.evaluate(h => { const el = document.getElementById('db-actions'); el.innerHTML = h; el.style.padding = '4px 0 30px'; }, html); await p.waitForTimeout(300); }
    await p.screenshot({ path: path.join(ICI, nom + '.png'), fullPage: true });
  };
  await vue('avant', null);
  await vue('apres-1-fil', apres(false));
  await vue('apres-2-rapport', apres(true));
  await b.close();
  if (php) { php.kill(); }
})();
