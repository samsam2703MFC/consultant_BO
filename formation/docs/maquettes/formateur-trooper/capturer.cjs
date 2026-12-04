/* Maquette (04/12/2026) : l'agent Formateur de Trooper dans la Médiathèque et dans le Manuel opératoire, qui demande
 * « Comment puis-je t'aider ? ». Sam : « il faut que l'agent Trooper formation soit dans le vidéo et manuel opératoire pour
 * demander comment il peut aider ; faire une maquette en screenshot ».
 *
 *   php shared/bin/assembler_public.php /tmp/site && php -S 127.0.0.1:8099 -t /tmp/site
 *   node formation/docs/maquettes/formateur-trooper/capturer.cjs
 *
 * « Avant » : la vraie page du catalogue des manuels (formation/public/formation/catalogue/), ses lectures servies par le
 * banc depuis le dépôt (banc.cjs). « Après » : la même page, l'agent posé par-dessus (CSS et HTML de cette maquette ; rien
 * du code n'est changé). Le portrait est celui du pack de Trooper (MET-32 formateur, humeur 2 · content). */
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');
const { brancher, DEPOT } = require('./banc.cjs');

const SORTIE = __dirname;
const BASE = 'http://127.0.0.1:' + (process.env.PORT || 8099) + '/formation/catalogue/';
const PORTRAIT = fs.readFileSync(path.join(DEPOT, 'trooper/public/trooper/metiers/trooper_M04-direction_MET-32_formateur_H2-content.svg'), 'utf8')
  .replace(/ width="\d+" height="\d+"/, '').replace(/ style="display:block"/, '');

/* Le dessin de la vraie page de Trooper (trooper/public/trooper/app.css) : la scène beige, la bulle de bande dessinée (filet
 * #1B1F4B de 2,5 px, ombre pleine 3 px), le nom du poste en Vank rubis (.qui), les puces des demandes (.puce), la saisie en
 * pilule et le micro rond rubis ; le personnage du poste à sa taille de la page (150 × 131), son halo d'humeur compris. */
const CSS = `
@font-face{font-family:'TrVank';src:url(/mq-trooper/fonts/GC_Vank.ttf) format('truetype');unicode-range:U+0020-007E}
@font-face{font-family:'TrGotham';src:url(/mq-trooper/fonts/Gotham_Medium.otf) format('opentype');font-weight:300 500}
@font-face{font-family:'TrGotham';src:url(/mq-trooper/fonts/Gotham_Regular_New.otf) format('opentype');font-weight:600 700}
.tr{--rubis:#8D1D2C;--abricot:#F2C9A0;--beige:#EAE4DC;--encre:#1B1F4B;--txt:#222;--muet:#666;--fil:rgba(34,34,34,.18);--ombre:0 2px 12px rgba(34,34,34,.07);
  font:500 15px/1.45 'TrGotham',system-ui,sans-serif;color:var(--txt)}
.tr .b{position:relative;background:#fff;border:2.5px solid var(--encre);border-radius:20px;padding:9px 13px;box-shadow:3px 3px 0 var(--encre);text-align:left}
.tr .qui{display:block;font:400 15px/1.2 'TrVank','TrGotham',sans-serif;color:var(--rubis);margin-bottom:2px}
.tr .por svg{width:100%;height:100%;display:block}
.tr .puces{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px}
.tr .puce{display:inline-flex;align-items:center;border:1px solid var(--fil);background:#fff;border-radius:999px;padding:7px 14px;font-weight:500;font-size:13px;color:var(--txt)}
.tr .x{border:0;background:none;color:var(--muet);font-size:16px;line-height:1;cursor:pointer;padding:4px}

/* Fermé : le Formateur en bas à droite, sa bulle au-dessus de lui, qui pointe vers sa tête (rien ne cache les boutons de la page). */
.tr-ag{position:fixed;right:14px;bottom:12px;z-index:60;display:flex;flex-direction:column;align-items:flex-end;gap:14px}
.tr-ag .por{width:150px;height:131px;flex:0 0 auto;cursor:pointer}
.tr-ag .b{max-width:198px;padding-right:28px}
.tr-ag .b:after{content:'';position:absolute;right:58px;bottom:-10px;width:16px;height:16px;background:#fff;border-right:2.5px solid var(--encre);
  border-bottom:2.5px solid var(--encre);transform:rotate(45deg)}
.tr-ag .x{position:absolute;right:7px;top:6px}

/* Ouvert : une petite scène de Trooper, le Formateur en bas à gauche, ses bulles à droite, la saisie et le micro dessous. */
.tr-sc{position:fixed;right:18px;bottom:14px;z-index:61;width:456px;background:var(--beige);border-radius:16px;box-shadow:0 6px 28px rgba(34,34,34,.18);overflow:hidden}
.tr-sc .h{display:flex;align-items:center;gap:10px;padding:12px 14px 6px 18px}
.tr-sc .h .t{flex:1;font:400 26px/1.1 'TrVank','TrGotham',sans-serif;color:var(--rubis)}
.tr-sc .h .t small{display:block;font:500 12px/1.3 'TrGotham',sans-serif;color:var(--muet);margin-top:2px}
.tr-sc .scene{position:relative;min-height:150px;padding:8px 14px 10px 152px;display:flex;flex-direction:column;justify-content:flex-end;gap:12px}
.tr-sc .scene .por{position:absolute;left:-4px;bottom:4px;width:150px;height:131px}
.tr-sc .scene .b:after{content:'';position:absolute;left:-12px;bottom:16px;width:16px;height:16px;background:inherit;border-left:2.5px solid var(--encre);
  border-bottom:2.5px solid var(--encre);transform:skewY(-30deg) rotate(15deg)}
.tr-sc .bas{display:flex;align-items:center;gap:10px;padding:8px 14px 16px}
.tr-sc .bas input{flex:1;min-width:0;border:1px solid var(--fil);border-radius:999px;padding:11px 16px;background:#fff;box-shadow:var(--ombre);font:inherit;font-size:14px}
.tr-sc .micro{flex:0 0 auto;width:54px;height:54px;border-radius:50%;border:0;background:var(--rubis);box-shadow:0 6px 18px rgba(141,29,44,.35);display:grid;place-items:center}
.tr-sc .micro svg{width:24px;height:24px;fill:none;stroke:#fff;stroke-width:2.2;stroke-linecap:round}
`;
const MICRO = '<svg viewBox="0 0 24 24"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21"/></svg>';

/** Ce que dit l'agent, page par page : l'accueil, puis trois demandes qu'on lui fait souvent ici. */
const TEXTES = {
  videos: {
    bulle: 'Bonjour ! Comment puis-je t’aider ?',
    accueil: 'Bonjour ! Dis-moi ce que tu veux apprendre, je te trouve la bonne vidéo. Comment puis-je t’aider ?',
    sug: ['Corriger un ticket', 'Par où commencer ?', 'Demander une vidéo'],
  },
  manuel: {
    bulle: 'Bonjour ! Une question sur cet article ?',
    accueil: 'Bonjour ! Tu lis la page Caisse. Comment puis-je t’aider ?',
    sug: ['Résume-le en 3 points', 'Pose-moi 3 questions', 'La vidéo du geste'],
  },
};

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 });
  await brancher(ctx);
  await ctx.route('**/mq-trooper/**', r => {
    const f = path.join(DEPOT, 'trooper/public/trooper', new URL(r.request().url()).pathname.replace(/^.*\/mq-trooper\//, ''));
    return fs.existsSync(f) ? r.fulfill({ status: 200, body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' });
  });
  const p = await ctx.newPage();
  p.on('pageerror', e => console.log('ERREUR JS', e.message));

  const ouvrir = async (hash, attente) => {
    await p.goto('about:blank');
    await p.goto(BASE + hash);
    await p.waitForSelector(attente, { timeout: 30000 });
    await p.waitForTimeout(1200);
    await p.evaluate(() => document.fonts.ready);
  };
  const agent = (cle, ouvert) => p.evaluate(([T, ouvert, CSS, POR, MICRO]) => {
    if (!document.getElementById('tr-css')) { const s = document.createElement('style'); s.id = 'tr-css'; s.textContent = CSS; document.head.appendChild(s); }
    document.querySelectorAll('.tr-ag,.tr-sc').forEach(x => x.remove());
    const d = document.createElement('div');
    d.innerHTML = ouvert
      ? `<section class="tr tr-sc" aria-label="Le Formateur"><div class="h"><span class="t">Formateur<small>Trooper · la formation</small></span><button class="x" aria-label="Fermer">✕</button></div>
         <div class="scene"><span class="por">${POR}</span><div class="b"><span class="qui">Formateur</span>${T.accueil}<div class="puces">${T.sug.map(x => `<span class="puce">${x}</span>`).join('')}</div></div></div>
         <div class="bas"><input placeholder="Écris au Formateur…"><button class="micro" aria-label="Maintiens pour parler au Formateur">${MICRO}</button></div></section>`
      : `<div class="tr tr-ag"><div class="b"><span class="qui">Formateur</span>${T.bulle}<button class="x" aria-label="Fermer">✕</button></div><span class="por">${POR}</span></div>`;
    document.body.appendChild(d.firstElementChild);
  }, [TEXTES[cle], ouvert, CSS, PORTRAIT, MICRO]);
  const photo = async nom => { await p.waitForTimeout(300); await p.screenshot({ path: path.join(SORTIE, nom + '.png') }); console.log('✓', nom); };

  // La Médiathèque.
  await ouvrir('#/videos', '.ct-mt-cat');
  await photo('1-avant-mediatheque');
  await agent('videos', false); await photo('3-apres-mediatheque');
  await agent('videos', true); await photo('4-apres-mediatheque-ouvert');

  // Le Manuel opératoire, ouvert sur un article (le lien direct d'un document : #/m/operatoire/d/<id>).
  await ouvrir('#/m/operatoire/d/art-dash-caisse', '#ct-livre');
  await p.waitForTimeout(1500);
  await photo('2-avant-manuel');
  await agent('manuel', false); await photo('5-apres-manuel');
  await agent('manuel', true); await photo('6-apres-manuel-ouvert');

  // La planche : avant · après · après ouvert, une ligne par page.
  const img = n => 'data:image/png;base64,' + fs.readFileSync(path.join(SORTIE, n + '.png')).toString('base64');
  const case_ = (n, t) => `<figure><figcaption>${t}</figcaption><img src="${img(n)}"></figure>`;
  const q = await ctx.newPage();
  await q.setViewportSize({ width: 1640, height: 900 });
  await q.setContent(`<!doctype html><meta charset="utf-8"><style>
    @font-face{font-family:'Gotham';src:url('${BASE}../fonts/Gotham_Medium.otf')}
    body{margin:0;padding:26px 30px;background:#faf7f2;font:400 14px 'Gotham',system-ui,sans-serif;color:#1c1a17}
    h1{font-size:20px;font-weight:400;margin:0 0 4px} p.s{margin:0 0 20px;color:#7a736a;font-size:13px}
    h2{font-size:12px;letter-spacing:.14em;text-transform:uppercase;color:#8D1D2C;font-weight:400;margin:6px 0 8px}
    .l{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:24px}
    figure{margin:0} figcaption{font-size:11.5px;color:#7a736a;margin-bottom:6px}
    img{width:100%;display:block;border:1px solid #e6e0d8;border-radius:8px}
  </style><h1>Le Formateur de Trooper dans la Médiathèque et le Manuel opératoire</h1>
  <p class="s">Il demande « Comment puis-je t’aider ? » ; un clic sur lui ouvre la conversation, avec trois demandes propres à la page.</p>
  <h2>Médiathèque</h2><div class="l">${case_('1-avant-mediatheque', 'Avant · aujourd’hui')}${case_('3-apres-mediatheque', 'Après · il se présente')}${case_('4-apres-mediatheque-ouvert', 'Après · un clic, la conversation')}</div>
  <h2>Manuel opératoire</h2><div class="l">${case_('2-avant-manuel', 'Avant · aujourd’hui')}${case_('5-apres-manuel', 'Après · il se présente')}${case_('6-apres-manuel-ouvert', 'Après · un clic, la conversation')}</div>`);
  await q.waitForTimeout(500);
  await q.evaluate(() => document.fonts.ready);
  await q.screenshot({ path: path.join(SORTIE, '0-avant-apres.png'), fullPage: true });
  console.log('✓ 0-avant-apres');
  await b.close();
})();
