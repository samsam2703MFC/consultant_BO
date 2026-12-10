/* Demande de Sam du 10/12/2026, devant dashboard › Assistant IA › Community manager (Corbais), après « Fait moi une
 * affiche a1 pour les buches » : « pourquoi il ne crée pas les visuels comme dans /trooper ? fusionner avec
 * vue=social ». L'avant et l'après ; RIEN N'EST CODÉ : l'après est dessiné dans la vraie page (HTML et CSS injectés).
 *
 * Le vrai dashboard (site assemblé), la fausse API des vidéos (« Magasin démo »), l'équipe des agents du banc
 * (demandes-2026-12-05/assistant-boutons/fabriquer.php). L'affiche est DESSINÉE en HTML aux polices du design system
 * (trooper/visuel/polices) sur la structure du modèle annonce-a4 de Troop ; la photo vient de la maquette du Marketing
 * (assistant-community-manager/visuel-3-buche.jpg). Le texte, le prix et la date de l'affiche sont fictifs.
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
 *   node panel/docs/maquettes/cm-visuels-reseaux/capturer.cjs <banc> <photo de la bûche recadrée>
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, DOS = process.argv[2], BUCHE = process.argv[3], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099);
const RACINE = path.join(__dirname, '../../../..');
const METIERS = path.join(RACINE, 'trooper/public/trooper/metiers'), POLICES = path.join(RACINE, 'trooper/visuel/polices');
const LOGO = path.join(RACINE, 'shared/public/assets/img/logo.png');
if (!DOS || !BUCHE) { console.error('usage : node capturer.cjs <banc> <buche.jpg>'); process.exit(2); }

const CSS = `.tu-annonce, .db-maj { display: none !important; }
@font-face{font-family:'GC VANK';src:url(/maquette-polices/GC_Vank.ttf)}
@font-face{font-family:'Gotham Medium';src:url(/maquette-polices/Gotham_Medium.otf)}
@font-face{font-family:'Gotham Light';src:url(/maquette-polices/Gotham_Light.otf)}
.mq-af{display:grid;grid-template-columns:300px 1fr;gap:24px;align-items:start}
.mq-a4{position:relative;width:300px;aspect-ratio:1/1.4142;background:#F5EFE4;border:1px solid var(--color-border-tertiary);border-radius:6px;overflow:hidden;text-align:center;color:#8D1D2C}
.mq-a4 .c{position:absolute;inset:11px;border:1.2px solid #8D1D2C;border-radius:5px}
.mq-a4 .lo{display:block;width:100px;margin:26px auto 0}
.mq-a4 .ma{font-family:'Gotham Medium';font-size:6.4px;letter-spacing:2.4px;margin-top:12px}
.mq-a4 .tr{width:18px;height:1px;background:#8D1D2C;margin:7px auto 0}
.mq-a4 .ti{font-family:'GC VANK';font-size:33px;line-height:1;margin-top:14px;letter-spacing:.3px}
.mq-a4 .so{font-family:'Gotham Light';font-size:11px;margin-top:5px;color:#78554B}
.mq-a4 .ph{display:block;width:236px;height:128px;object-fit:cover;margin:12px auto 0;border-radius:4px}
.mq-a4 .av{font-family:'Gotham Medium';font-size:6.6px;letter-spacing:1.8px;margin-top:12px;color:#78554B}
.mq-a4 .da{font-family:'Gotham Medium';font-size:40px;line-height:1;letter-spacing:-1px;margin-top:3px}
.mq-a4 .pr{font-family:'Gotham Light';font-size:10.5px;margin-top:6px;color:#3a2a26}
.mq-a4 .si{position:absolute;left:0;right:0;bottom:20px;font-family:'Gotham Light';font-size:7.5px;color:#78554B}
.mq-af h4{margin:4px 0 4px;font-size:15px;font-weight:400}
.mq-af .m{font-size:12.5px;color:var(--color-text-muted);line-height:1.5;margin:0 0 4px}
.mq-af .b{display:flex;flex-wrap:wrap;gap:8px;margin-top:16px}
.mq-af .l{margin-top:14px;font-size:12.5px}.mq-af .l button{border:0;background:none;padding:0;margin-right:16px;font:inherit;color:var(--accent);text-decoration:underline;text-underline-offset:2px;cursor:pointer}
.mq-af table{border-collapse:collapse;margin-top:14px;font-size:12.5px}.mq-af td{padding:5px 18px 5px 0;border-bottom:1px solid var(--color-border-tertiary)}.mq-af td:first-child{color:var(--color-text-muted)}
.mq-rx{display:flex;column-gap:15px;border-bottom:1px solid var(--color-border-tertiary);margin:0 0 0;font-size:12.5px;overflow:hidden}
.mq-rx span{padding:7px 0 9px;color:var(--color-text-muted);white-space:nowrap}.mq-rx span.on{color:var(--accent);border-bottom:2px solid var(--accent)}
.mq-cadre{height:470px;display:flex;align-items:center;justify-content:center;text-align:center;color:var(--color-text-muted);font-size:12.5px;line-height:1.6}
`;

const AFFICHE = `<div class="mq-a4"><div class="c"></div><img class="lo" alt="" src="/maquette-img/logo.png"><div class="ma">CORBAIS</div><div class="tr"></div>
  <div class="ti">BÛCHES DE FÊTES</div><div class="so">Praliné, chocolat, framboise</div><img class="ph" alt="" src="/maquette-img/buche.jpg">
  <div class="av">COMMANDEZ LA VÔTRE AVANT LE</div><div class="da">22.12</div><div class="pr">en magasin ou sur latelierby.be · dès 19,90 €</div>
  <div class="si">Rue de l’Exemple 1 · Corbais</div></div>`;

const RAIL_RX = ['Calendrier', 'Vues', 'Suivi', 'Commentaires', 'Messages', 'Avis Google', 'Créer un post', 'Publicités', 'Instagram'];

async function ouvrir(b, vue) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  const fichier = (dos, ct) => r => { const f = path.join(dos, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: ct, body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); };
  await ctx.route('**/trooper/metiers/*.svg', fichier(METIERS, 'image/svg+xml'));
  await ctx.route('**/maquette-polices/*', fichier(POLICES, 'font/otf'));
  await ctx.route('**/maquette-img/logo.png', r => r.fulfill({ status: 200, contentType: 'image/png', body: fs.readFileSync(LOGO) }));
  await ctx.route('**/maquette-img/buche.jpg', r => r.fulfill({ status: 200, contentType: 'image/jpeg', body: fs.readFileSync(BUCHE) }));
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(fs.readFileSync(path.join(DOS, 'equipe.json'), 'utf8')); E.magasin = 'Magasin démo'; E.agents.forEach(a => { a.mesureA = '15:25'; });
    return r.fulfill({ status: 200, json: E }); });
  const p = await ctx.newPage(); p.err = [];
  p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}&vue=${vue}`, { waitUntil: 'domcontentloaded' });
  await p.addStyleTag({ content: CSS });
  if (vue === 'assistant') {
    await p.waitForSelector('#db-ia-page .ag-g', { timeout: 60000 });
    await p.locator('#db-ia-page [data-iaagent="community-manager"]').first().click();
    await p.waitForSelector('#db-ia-page .tq-r', { timeout: 15000 });
  } else { await p.waitForTimeout(2500); }
  await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 880);
  return p;
}
const photo = async (p, nom) => { await p.waitForTimeout(500); await p.evaluate(() => document.fonts.ready); await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom, p.err.length ? p.err : ''); };

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  // --- Avant (banc) : l'agent, et la page Réseaux sociaux à part ---
  let p = await ouvrir(b, 'assistant'); await photo(p, 'avant-2-agent-banc'); await p.context().close();
  p = await ouvrir(b, 'social'); await photo(p, 'avant-3-reseaux-a-part'); await p.context().close();

  // --- Après 1 : l'affiche composée par l'agent, dans « Sa réponse » ---
  p = await ouvrir(b, 'assistant');
  await p.evaluate(([AFFICHE, RX]) => {
    const fil = document.querySelector('#db-ia-page .tq-fil');
    fil.innerHTML = `<p class="tq-b toi">Fais-moi une affiche A1 pour les bûches</p>
      <p class="tq-b lui">Voilà ton affiche : les bûches en grand, la commande avant le 22/12. Je l’ai composée aux couleurs de la marque. Dis-moi si tu veux une autre photo ou un autre texte.<i>Affiche · 594 × 841 mm</i></p>`;
    document.querySelector('#db-ia-page .tq-sug').innerHTML = ['Fais-la aussi en A4', 'Mets la bûche framboise', 'Ajoute nos horaires du 24'].map(q => `<button type="button" class="tq-q">${q}</button>`).join('');
    const o = document.querySelector('#db-ia-page .tq-o');
    o.innerHTML = `<button class="on">Sa réponse</button><button>À faire · 3</button><button>Réseaux sociaux</button>`;
    document.querySelector('#db-ia-page .tq-rc').innerHTML = `<div class="mq-af">${AFFICHE}<div>
      <h4>Affiche « Bûches de fêtes »</h4>
      <p class="m">Composée au design system de la marque : ses polices, ses couleurs, son logo, une photo du webshop.</p>
      <table><tr><td>Format</td><td>A1 · 594 × 841 mm · PDF</td></tr><tr><td>Langue</td><td>français</td></tr><tr><td>Photo</td><td>Bûche praliné &amp; noisettes</td></tr></table>
      <div class="b"><button class="db-btn prim">Télécharger le PDF A1</button><button class="db-btn">PDF A4</button><button class="db-btn">PDF A3</button></div>
      <p class="l"><button>Une autre version</button><button>En faire un post ›</button></p>
      <p class="m" style="margin-top:18px">Rien n’est imprimé ni publié : vous téléchargez, vous imprimez.</p></div></div>`;
  }, [AFFICHE, RAIL_RX]);
  await photo(p, 'apres-1-affiche'); await p.context().close();

  // --- Après 2 : Réseaux sociaux = l'onglet du community manager ; le rail y mène ---
  p = await ouvrir(b, 'assistant');
  await p.evaluate(RX => {
    const o = document.querySelector('#db-ia-page .tq-o');
    o.innerHTML = `<button>Sa réponse</button><button>À faire · 3</button><button class="on">Réseaux sociaux</button>`;
    document.querySelector('#db-ia-page .tq-rc').innerHTML = `<div class="mq-rx">${RX.map((x, i) => `<span class="${i === 0 ? 'on' : ''}">${x}</span>`).join('')}</div>
      <div class="mq-cadre">L’espace boutique du Marketing, tel qu’aujourd’hui<br>(calendrier, commentaires, messages, avis, créer un post…)<br>— vide dans ce banc : il n’est pas joignable d’ici.</div>`;
  }, RAIL_RX);
  await photo(p, 'apres-2-reseaux-dans-l-agent'); await p.context().close();
  await b.close();
})();
