/* Maquette (03/12/2026) : le lien direct vers la vidéo d'explication, à côté du titre de la page. Sam, sur une capture
 * de Réseaux sociaux où il a posé un carré jaune juste après le titre : « à côté de la marque jaune, mettre le lien de
 * la vidéo directe d'explication ».
 * Servir le site assemblé sur 127.0.0.1:8099 (voir panel/tools/videos/LISEZMOI.md), puis :
 *   node panel/docs/maquettes/video-titre/capturer.js
 * Le vrai dashboard avec la fausse API des vidéos (Magasin démo, données fictives ; l'espace boutique du Marketing
 * n'est pas dans ce dépôt : son cadre reste vide). « Avant » : tel que codé. « Après » : le lien posé dans la page. */
const path = require('path');
const fs = require('fs');
const { chromium } = require('playwright');
const { nouveauContexte } = require('../../../tools/videos/mock');

const SORTIE = __dirname;
const ICO = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m10 9 5 3-5 3z"/></svg>';

const CSS = `
.tu-annonce{display:none!important}
.db-vt h1{display:flex;align-items:center;gap:14px}
/* A — un lien en toutes lettres, Ruby, l'icône et la durée */
.mq-a{display:inline-flex;align-items:center;gap:6px;font:400 12.5px/1 'Gotham',system-ui,sans-serif;color:var(--accent);text-decoration:none;letter-spacing:0;cursor:pointer;white-space:nowrap}
.mq-a:hover{text-decoration:underline;text-underline-offset:3px}
.mq-a small{font:inherit;color:var(--muted)}
/* B — le petit carré du rail, l'icône seule (le titre de la vidéo en infobulle) */
.mq-b{display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:7px;background:var(--table-head);border:1px solid var(--line);color:var(--muted-2);cursor:pointer}
.mq-b:hover{color:var(--ink);border-color:var(--muted-2)}
.mq-tip{position:absolute;z-index:50;background:var(--ink);color:#fff;font:400 11.5px/1.3 'Gotham',system-ui,sans-serif;padding:5px 8px;border-radius:5px;white-space:nowrap}
`;

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  const p = await ctx.newPage();
  p.on('pageerror', e => console.log('ERREUR JS', e.message));

  const ouvrir = async vue => {
    await p.goto('http://127.0.0.1:' + (process.env.FILM_PORT || 8099) + '/dashboard/?shop=4&vue=' + vue);
    await p.waitForSelector('.db-vt h1', { timeout: 30000 });
    await p.addStyleTag({ content: CSS });
    await p.waitForTimeout(1500);
    await p.evaluate(() => { const r = document.querySelector('#db-rail .sidebar__nav, #db-rail'); if (r) { r.scrollTop = 0; } document.querySelectorAll('#db-rail *').forEach(x => { if (x.scrollTop) { x.scrollTop = 0; } }); });
    await p.evaluate(() => document.fonts.ready);
  };
  const lien = (variante, titre, duree) => p.evaluate(([variante, titre, duree, ICO]) => {
    const h = document.querySelector('.db-vt h1');
    h.insertAdjacentHTML('beforeend', variante === 'a'
      ? `<a class="mq-a" title="Voir la vidéo : ${titre}">${ICO}Vidéo d’explication <small>· ${duree}</small></a>`
      : `<button type="button" class="mq-b" aria-label="Voir la vidéo : ${titre}">${ICO}</button>`);
    if (variante === 'b') {
      const c = h.querySelector('.mq-b').getBoundingClientRect();
      document.body.insertAdjacentHTML('beforeend', `<div class="mq-tip" style="left:${c.left}px;top:${c.bottom + 6}px">Vidéo d’explication · ${duree}</div>`);
    }
  }, [variante, titre, duree, ICO]);
  const photo = async nom => { await p.waitForTimeout(400); await p.screenshot({ path: path.join(SORTIE, nom + '.png') }); console.log('✓', nom); };

  await ouvrir('social'); await photo('1-avant-reseaux');
  await lien('a', 'Réseaux sociaux', '1 min'); await photo('2-apres-a-reseaux');
  await ouvrir('social'); await lien('b', 'Réseaux sociaux', '1 min'); await photo('3-apres-b-reseaux');
  await ouvrir('semaine'); await lien('a', 'Semaine', '2 min 42'); await photo('4-apres-a-semaine');
  // Le clic : le lecteur s'ouvre directement sur la vidéo de la page (DashTutos.ouvrir), elle démarre.
  await ouvrir('social'); await lien('a', 'Réseaux sociaux', '1 min');
  await p.evaluate(() => window.DashTutos && window.DashTutos.ouvrir('reseaux'));
  await p.waitForTimeout(1200);
  await p.evaluate(() => { const v = document.querySelector('.tu-video'); if (v) { v.pause(); } });
  await photo('5-apres-clic-lecteur');

  // La planche : le haut de la page, avant puis A puis B (la vraie capture de Sam reste la référence de l'« avant »).
  const img = n => 'data:image/png;base64,' + fs.readFileSync(path.join(SORTIE, n + '.png')).toString('base64');
  const bande = (n, t) => `<figure><figcaption>${t}</figcaption><div class="c" style="background-image:url(${img(n)})"></div></figure>`;
  const q = await ctx.newPage();
  await q.setViewportSize({ width: 1200, height: 600 });
  await q.setContent(`<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:24px 28px;background:#fff;font:400 14px 'Gotham',system-ui,sans-serif;color:#1c1a17}
    h1{font-size:18px;font-weight:400;margin:0 0 18px} figure{margin:0 0 18px} figcaption{font-size:11px;letter-spacing:.12em;text-transform:uppercase;color:#8D1D2C;margin-bottom:6px}
    .c{width:1144px;height:165px;border:1px solid #e6e0d8;border-radius:8px;background-size:1900px auto;background-position:-335px -8px;background-repeat:no-repeat}
  </style><h1>Le lien de la vidéo d’explication, à côté du titre</h1>
  ${bande('1-avant-reseaux', 'Avant · aujourd’hui')}${bande('2-apres-a-reseaux', 'Après A · le lien en toutes lettres (proposé)')}${bande('3-apres-b-reseaux', 'Après B · l’icône seule, le texte au survol')}`);
  await q.evaluate(() => document.fonts.ready);
  await q.screenshot({ path: path.join(SORTIE, '0-avant-apres.png'), fullPage: true });
  console.log('✓ 0-avant-apres');
  await b.close();
})();
