// La planche avant / après du panneau « Créer un post » (Marketing › Social › Trooper).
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
  /* À leur taille : une capture prise en 2× reste nette, et la planche reste lisible d'un coup d'œil. */
  .duo .shot, .trio .shot { max-width:440px; }
  .duo { display:grid; grid-template-columns:1fr 1fr; gap:26px; margin-bottom:26px; align-items:start; }
  .trio { display:grid; grid-template-columns:1fr 1fr 1fr; gap:22px; align-items:start; }
  .pt { position:absolute; width:23px; height:23px; border-radius:50%; background:#7B1B2E; color:#fff;
        font-size:13px; font-weight:700; display:flex; align-items:center; justify-content:center;
        box-shadow:0 2px 6px rgba(0,0,0,.25); transform:translate(-50%,-50%); }
  .cap { font-size:12.5px; line-height:1.45; color:#3B3028; margin:9px 0 0; }
  .cap b { color:#7B1B2E; }
  .pied { margin-top:24px; font-size:13px; line-height:1.55; color:#3B3028; background:#fff;
          border:1px solid #E6DCD0; border-radius:12px; padding:14px 17px; }
  .pied b { color:#7B1B2E; }
  .sep { height:1px; background:#E6DCD0; margin:26px 0 22px; }
</style>
<h1>« Créer un post » — le fond du visuel vient de la médiathèque</h1>
<p class="sub">Marketing › Social › Créer un post › Trooper · 02/01/2027 · captures de l'écran réel. L'avant est le dépôt au commit 342350fe ; l'après est le code livré (lot 3, a3c4ccde).</p>

<div class="duo">
  <div><h2>Avant · la carte du post</h2>
    <div class="shot"><img src="${uri('12-livre-avant-carte-post.png')}"></div>
    <p class="cap">« Le post » donne le choix entre Photo et Animation, puis on passe directement à « Mise en page ». Le fond du visuel est l'aplat de la charte, et il n'y a rien d'autre : un film de la médiathèque ne pouvait pas y entrer.</p>
  </div>
  <div><h2>Après · <em>une ligne de plus</em></h2>
    <div class="shot shot--room"><img src="${uri('13-livre-apres-carte-post.png')}">${pt(1, 3.6, 75)}${pt(2, 3.6, 84)}</div>
    <p class="cap"><b>1</b> « Le fond » : une liste, entre « Le post » et « Mise en page ». Par défaut, « Aplat de la charte » — rien ne change tant qu'on n'y touche pas. <b>2</b> Sous la liste, ce que ça fait, en clair, avec le rappel qui compte : <b>la photo du produit reste par-dessus</b>.</p>
  </div>
</div>

<div class="sep"></div>
<h2>Ce que la liste propose — <em>et ce n'est pas la même chose pour une photo et pour une animation</em></h2>
<div class="duo">
  <div><div class="shot shot--room"><img src="${uri('14-livre-apres-le-fond-photo.png')}">${pt(3, 3.2, 52)}</div>
    <p class="cap"><b>3</b> <b>Photo</b> : des IMAGES de film déjà versées dans la médiathèque (« Vitrine de midi — instant »). Le numéro est gardé, pas l'image : l'instant est versé une fois, on ne le refabrique pas à chaque aperçu.</p></div>
  <div><div class="shot shot--room"><img src="${uri('16-livre-apres-le-fond-animation.png')}">${pt(4, 3.2, 52)}</div>
    <p class="cap"><b>4</b> <b>Animation</b> : des FILMS — mini-films, illustrations animées, morceaux (19 sur ce banc). Passer de Photo à Animation remet le fond à zéro : une image de film n'est pas un film.</p></div>
</div>

<div class="sep"></div>
<h2>Ce que ça donne</h2>
<div class="trio">
  <div><div class="shot shot--room"><img src="${uri('15-livre-apres-fond-pose.png')}">${pt(5, 3.6, 30)}</div>
    <p class="cap"><b>5</b> Photo · l'instant du film est devenu le fond, voilé de crème ; le titre, le prix et le produit restent dessus. <b>Rien n'est publié</b> : le post reste à valider.</p></div>
  <div><div class="shot shot--room"><img src="${uri('17-livre-apres-carte-animation.png')}">${pt(6, 3.6, 30)}</div>
    <p class="cap"><b>6</b> Animation · l'aperçu montre le dessin seul, et c'est normal : le film est glissé DESSOUS par la régie, au rendu. « En vidéo sur la Page Facebook ; Instagram garde la photo. »</p></div>
  <div><div class="shot"><img src="${uri('18-livre-apres-en-faire.png')}"></div>
    <p class="cap">D'où vient ce qu'on choisit : « En faire… », sur la fiche d'une vidéo de la médiathèque. Une image du film, un morceau, ou de quoi monter un mini-film — et la règle, écrite là : <b>un mini-film est un décor, il ne montre jamais un produit</b>.</p></div>
</div>

<p class="pied"><b>Ce qui a changé, en une phrase :</b> le fond d'un post n'est plus seulement l'aplat de la charte — c'est un mouvement de la médiathèque, choisi dans une liste, sans que le produit entre jamais dans le film.<br>
<b>Ce que le banc ne montre pas :</b> Troop ne répond pas depuis une session cloud, donc les propositions viennent du banc de capture du dépôt (<code>docs/maquettes/trooper-siege-tous-magasins/banc/router.php</code>, qui refuse toute base hors test) ; le reste — l'API Social, la médiathèque, les films, le dessin du visuel — est le vrai code. Et la photo détourée du produit arrive d'un hôte que cette session ne peut pas joindre : le visuel retombe sur l'illustration au trait, comme il le fait quand la photo manque.</p>`;
await p.setContent(html, { waitUntil: 'networkidle' });
await p.waitForTimeout(900);
const h = await p.evaluate(() => document.body.scrollHeight);
await p.setViewportSize({ width: 2000, height: h + 10 });
await p.waitForTimeout(400);
await p.screenshot({ path: `${S}/19-livre-avant-apres-annote.png` });
await b.close();
console.log('ok', h);
