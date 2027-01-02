// La planche avant / après de « Monter un mini-film » (Marketing › Médiathèque › la fiche d'une vidéo).
// Captures réelles ; repères posés À CÔTÉ du texte, légende dessous.
import { readFileSync } from 'node:fs';
const pw = (await import(process.env.PW_DIR || 'playwright')).default;
const { chromium } = pw;
const S = process.env.SORTIE || new URL('.', import.meta.url).pathname;
const uri = (f) => 'data:image/png;base64,' + readFileSync(`${S}/${f}`).toString('base64');
const pt = (n, x, y) => `<span class="pt" style="left:${x}%; top:${y}%">${n}</span>`;
const b = await chromium.launch();
const p = await b.newPage({ viewport: { width: 2000, height: 1400 }, deviceScaleFactor: 2 });
const html = `<!doctype html><meta charset="utf-8"><style>
  body { margin:0; padding:30px 30px 34px; background:#FAF7F2; font-family:'Trebuchet MS',system-ui,sans-serif; color:#2B2320; }
  h1 { font-size:22px; margin:0 0 5px; }
  .sub { font-size:13px; color:#7A6B5F; margin:0 0 22px; }
  h2 { font-size:12.5px; letter-spacing:1.5px; text-transform:uppercase; color:#7A6B5F; margin:0 0 9px; }
  h2 em { font-style:normal; color:#7B1B2E; }
  .shot { position:relative; border:1px solid #E6DCD0; border-radius:12px; overflow:hidden; background:#fff; }
  .shot img { display:block; width:100%; }
  .shot--room { padding-left:40px; }
  .duo { display:grid; grid-template-columns:1fr 1fr; gap:26px; margin-bottom:26px; align-items:start; }
  .trio { display:grid; grid-template-columns:1fr 1fr 1fr; gap:22px; align-items:start; margin-bottom:26px; }
  .duo .shot, .trio .shot { max-width:440px; }
  .pt { position:absolute; width:23px; height:23px; border-radius:50%; background:#7B1B2E; color:#fff;
        font-size:13px; font-weight:700; display:flex; align-items:center; justify-content:center;
        box-shadow:0 2px 6px rgba(0,0,0,.25); transform:translate(-50%,-50%); }
  .cap { font-size:12.5px; line-height:1.45; color:#3B3028; margin:9px 0 0; }
  .cap b { color:#7B1B2E; }
  .pied { margin-top:4px; font-size:13px; line-height:1.55; color:#3B3028; background:#fff;
          border:1px solid #E6DCD0; border-radius:12px; padding:14px 17px; }
  .pied b { color:#7B1B2E; }
  .sep { height:1px; background:#E6DCD0; margin:4px 0 22px; }
</style>
<h1>« Monter un mini-film » — deux à quatre morceaux, cinq secondes, aucun produit</h1>
<p class="sub">Marketing › Médiathèque › la fiche d'une vidéo · 02/01/2027 · captures de l'écran réel. L'avant est le dépôt au commit 342350fe ; l'après est le code livré (lot 3). Le mini-film de la dernière image a vraiment été monté par la régie.</p>

<div class="duo">
  <div><h2>Avant · la fiche d'une vidéo</h2>
    <div class="shot"><img src="${uri('20-livre-avant-fiche-video.png')}"></div>
    <p class="cap">Le film, son nom, ses étiquettes. On pouvait le regarder et le classer, rien de plus : pour en tirer un bout il fallait ffmpeg et un accès au serveur.</p>
  </div>
  <div><h2>Après · <em>« En faire… », sous le film</em></h2>
    <div class="shot shot--room"><img src="${uri('21-livre-apres-en-faire.png')}">${pt(1, 3.6, 52)}${pt(2, 3.6, 70)}</div>
    <p class="cap"><b>1</b> Trois gestes, là où on regarde le film : une image, un morceau, ou le mettre de côté pour un mini-film. Avec sa durée et sa taille, lues dans le fichier. <b>2</b> Et la règle, écrite sous les boutons, pas dans un manuel : <b>un mini-film est un décor</b> — et « rien ne part sur les réseaux d'ici ».</p>
  </div>
</div>

<div class="sep"></div>
<h2>Monter · <em>on met des morceaux de côté, et le panneau compte</em></h2>
<div class="trio">
  <div><div class="shot shot--room"><img src="${uri('22-livre-apres-un-morceau.png')}">${pt(3, 3.6, 48)}</div>
    <p class="cap"><b>3</b> « Un morceau » ouvre les bornes, à la demi-seconde. « Couper et ranger » en fait un morceau de la médiathèque ; « Mettre de côté » le garde pour le montage, sans rien couper encore.</p></div>
  <div><div class="shot shot--room"><img src="${uri('23-livre-apres-un-seul-morceau.png')}">${pt(4, 3.6, 78)}</div>
    <p class="cap"><b>4</b> Un seul morceau : « <b>Il en faut deux au moins.</b> » Le bouton reste fermé. Les morceaux mis de côté survivent au changement de film — on monte souvent avec des bouts de plusieurs films.</p></div>
  <div><div class="shot shot--room"><img src="${uri('24-livre-apres-deux-morceaux.png')}">${pt(5, 3.6, 76)}</div>
    <p class="cap"><b>5</b> Deux : « Bout à bout, dans cet ordre. » Le bouton s'ouvre. L'ordre de la liste est celui du montage, et chaque ligne dit d'où elle vient et entre quelles secondes.</p></div>
</div>

<div class="sep"></div>
<h2>Les deux gardes, <em>et c'est le serveur qui tranche</em></h2>
<div class="duo">
  <div><div class="shot shot--room"><img src="${uri('25-livre-apres-garde-cinq-secondes.png')}">${pt(6, 3.6, 72)}${pt(7, 3.6, 15)}</div>
    <p class="cap"><b>6</b> « Un mini-film dure 5 secondes au plus : ceux-ci en font 9 s. » Le bouton se referme — on retire une ligne et il se rouvre. <b>7</b> À quatre morceaux, « Mettre de côté » s'éteint : quatre est le maximum.</p></div>
  <div><div class="shot shot--room"><img src="${uri('26-livre-apres-garde-produit.png')}">${pt(8, 3.6, 78)}</div>
    <p class="cap"><b>8</b> <b>Le produit n'est jamais dans le film</b> (§9.4). Un morceau qui porte « Il montre : un produit » fait refuser le montage en 422, et la phrase du serveur est affichée telle quelle. Ce refus-là n'est pas une politesse d'écran : il est dans l'API.</p></div>
</div>

<div class="sep"></div>
<h2>Et ça monte pour de vrai</h2>
<div class="duo">
  <div><div class="shot shot--room"><img src="${uri('27-livre-apres-la-regie-monte.png')}">${pt(9, 3.6, 80)}</div>
    <p class="cap"><b>9</b> « La régie monte… » — c'est elle qui coupe et colle (<code>POST /api/v1/films-trait/montages</code>), comme pour les films des écrans. Il n'y a pas de second moteur vidéo dans le Marketing.</p></div>
  <div><div class="shot"><img src="${uri('28-livre-apres-dans-la-mediatheque.png')}"></div>
    <p class="cap">Le mini-film, rangé dans la médiathèque, étiqueté « Mini-film », 3 s — et le filtre « Mouvement » de la barre le retrouve. <b>Zéro crédit, zéro euro</b> : ni IA ni Higgsfield, juste deux morceaux bout à bout. Rien n'est publié.</p></div>
</div>

<p class="pied"><b>Ce qui a changé, en une phrase :</b> tirer un mini-film d'un film demandait ffmpeg et un accès au serveur ; c'est maintenant trois boutons sous le film, avec les deux règles tenues par l'API — quatre morceaux, cinq secondes, et jamais un produit.<br>
<b>Ce que le banc ne montre pas :</b> pour montrer la garde du §9.4 (image 8), j'ai posé à la main, par la vraie route, « Il montre : Bûche Chocolat » sur un morceau — en ligne c'est le community manager qui pose « Il montre » depuis la liste du webshop, que cette session ne peut pas joindre. L'étiquette a été retirée après la capture. Tout le reste est le vrai chemin : la fiche, le panneau, la régie, et le mini-film rangé.</p>`;
await p.setContent(html, { waitUntil: 'networkidle' });
await p.waitForTimeout(900);
const h = await p.evaluate(() => document.body.scrollHeight);
await p.setViewportSize({ width: 2000, height: h + 10 });
await p.waitForTimeout(400);
await p.screenshot({ path: `${S}/29-livre-avant-apres-annote.png` });
await b.close();
console.log('ok', h);
