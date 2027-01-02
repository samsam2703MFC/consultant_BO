// La planche avant / après de « Déposer un film ». Les images sont les captures
// réelles ; les repères sont posés à CÔTÉ du texte, la légende est dessous.
import { readFileSync } from 'node:fs';
const pw = (await import(process.env.PW_DIR || 'playwright')).default;
const { chromium } = pw;
const S = process.env.SORTIE || new URL('.', import.meta.url).pathname;
const uri = (f) => 'data:image/png;base64,' + readFileSync(`${S}/${f}`).toString('base64');
const pt = (n, x, y) => `<span class="pt" style="left:${x}%; top:${y}%">${n}</span>`;
const b = await chromium.launch();
const p = await b.newPage({ viewport: { width: 1960, height: 1400 }, deviceScaleFactor: 2 });
const html = `<!doctype html><meta charset="utf-8"><style>
  body { margin:0; padding:30px 30px 34px; background:#FAF7F2; font-family:'Trebuchet MS',system-ui,sans-serif; color:#2B2320; }
  h1 { font-size:22px; margin:0 0 5px; }
  .sub { font-size:13px; color:#7A6B5F; margin:0 0 22px; }
  h2 { font-size:12.5px; letter-spacing:1.5px; text-transform:uppercase; color:#7A6B5F; margin:0 0 9px; }
  h2 em { font-style:normal; color:#7B1B2E; }
  .shot { position:relative; border:1px solid #E6DCD0; border-radius:12px; overflow:hidden; background:#fff; }
  .shot img { display:block; width:100%; }
  .shot--room { padding-right:40px; }   /* de la place à droite pour le repère, sans rien couvrir */
  .duo { display:grid; grid-template-columns:1fr 1fr; gap:26px; margin-bottom:26px; align-items:start; }
  .pt { position:absolute; width:23px; height:23px; border-radius:50%; background:#7B1B2E; color:#fff;
        font-size:13px; font-weight:700; display:flex; align-items:center; justify-content:center;
        box-shadow:0 2px 6px rgba(0,0,0,.25); transform:translate(-50%,-50%); }
  .cap { font-size:12.5px; line-height:1.45; color:#3B3028; margin:9px 0 0; }
  .cap b { color:#7B1B2E; }
  .etapes { display:grid; grid-template-columns:1fr 1fr; gap:22px 26px; }
  .pied { margin-top:24px; font-size:13px; line-height:1.55; color:#3B3028; background:#fff;
          border:1px solid #E6DCD0; border-radius:12px; padding:14px 17px; }
  .pied b { color:#7B1B2E; }
  .sep { height:1px; background:#E6DCD0; margin:26px 0 22px; }
</style>
<h1>« Déposer un film » — déposer, morceler, taguer, envoyer</h1>
<p class="sub">Marketing › Médiathèque · 02/01/2027 · captures de l'écran réel. L'avant est le dépôt au commit 9da6b85c ; l'après est le code d'aujourd'hui, conduit de bout en bout.</p>

<div class="duo">
  <div><h2>Avant · la barre de la médiathèque</h2>
    <div class="shot shot--room"><img src="${uri('9-livre-avant-barre.png')}"></div>
    <p class="cap">On pouvait déjà y glisser une vidéo, mais le bouton dit « Importer des photos » — et l'assistant refuse les vidéos. Une vidéo déposée arrivait seule, sans rien autour.</p>
  </div>
  <div><h2>Après · <em>un bouton de plus</em></h2>
    <div class="shot shot--room"><img src="${uri('11-livre-apres-barre.png')}">${pt(1, 98, 75)}</div>
    <p class="cap"><b>1</b> « Déposer un film », à côté de « Importer des photos ». Il ouvre un assistant à quatre étapes.</p>
  </div>
</div>

<div class="duo">
  <div><h2>Avant · l'assistant d'import</h2>
    <div class="shot"><img src="${uri('10-livre-avant-assistant-photos.png')}"></div>
    <p class="cap">Trois étapes, et <b>PNG, JPEG, WebP, GIF, AVIF</b> : pas de vidéo. Pour tirer quatre morceaux d'un film il fallait ouvrir sa fiche et recommencer quatre fois, un morceau et une étiquette à la fois. Et pour envoyer tout cela chez TF Buddy, <b>aucun bouton</b> : le workflow GitHub, ou <code>marketing/bin/verser_medias.php</code> avec un plan JSON écrit à la main.</p>
  </div>
  <div><h2>Après · <em>1 · Le film</em></h2>
    <div class="shot"><img src="${uri('12-livre-apres-1-le-film.png')}">${pt(2, 1.6, 66)}</div>
    <p class="cap"><b>2</b> Le film déposé, avec ce que le serveur a LU dedans : 1080 × 1350, 15 s, 4,5 Mo, portrait. Il dit tout de suite la règle — le film entier reste ici, ce sont ses morceaux qui partent chez TF Buddy (40 Mo par fichier chez lui).</p>
  </div>
</div>

<div class="sep"></div>
<h2>Après · les trois étapes suivantes</h2>
<div class="etapes">
  <div><div class="shot"><img src="${uri('13-livre-apres-2-les-morceaux.png')}">${pt(3, 97.5, 22)}${pt(4, 1.6, 91.5)}</div>
    <p class="cap"><b>3</b> La frise : une image par seconde, rendue par <b>la régie</b> — celle qui fait déjà les films des écrans. Il n'y a pas de second moteur vidéo. <b>4</b> Quatre morceaux en une fois, bornés à la seconde ; « + Un morceau de plus » en ajoute un derrière le dernier.</p></div>
  <div><div class="shot"><img src="${uri('14-livre-apres-3-les-etiquettes.png')}">${pt(5, 1.6, 21)}${pt(6, 1.0, 44)}${pt(7, 1.6, 86)}</div>
    <p class="cap"><b>5</b> En haut, ce qui vaut pour tout le lot. <b>6</b> « Mouvement : Morceau » est posé d'office et ne se discute pas : ce qui sort d'un film déposé est un morceau, et il garde le film d'où il vient. <b>7</b> En bas, chaque morceau : son nom, et « Il montre » — <b>sur ce banc le webshop n'est pas joignable</b>, donc l'écran le dit ; en ligne c'est la liste des produits du webshop, le seul vocabulaire que la médiathèque accepte.</p></div>
  <div><div class="shot"><img src="${uri('15-livre-apres-4-l-envoi.png')}">${pt(8, 1.6, 30)}${pt(9, 1.6, 95)}</div>
    <p class="cap"><b>8</b> Chaque morceau rend sa ligne : coupé, rangé ici, et son numéro chez TF Buddy. <b>9</b> Un refus ne ferait tomber que sa ligne — les autres partent quand même.</p></div>
  <div><div class="shot" style="border-style:dashed; background:#FBF8F4; display:flex; align-items:center; justify-content:center; min-height:180px">
      <p class="cap" style="margin:0; padding:22px 26px; max-width:520px"><b>Rien n'est publié.</b> Ces quatre étapes fabriquent et rangent. C'est toujours un clic dans le Social qui publie — la médiathèque, elle, ne publie pas (§9.4 de la spec).</p></div>
    <p class="cap">Et le film entier reste dans la médiathèque du Marketing : on le garde pour en retailler d'autres morceaux plus tard.</p></div>
</div>

<p class="pied"><b>Ce qui a changé, en une phrase :</b> quatre verbes qui demandaient quatre écrans et un développeur — déposer, morceler, taguer, envoyer — tiennent maintenant dans un seul assistant, et l'envoi chez TF Buddy est devenu un bouton.<br>
<b>Ce que le banc ne montre pas :</b> les morceaux sont partis vers un <b>faux</b> TF Buddy (les n° 4201 à 4204), pas vers la vraie médiathèque — on ne verse pas des essais chez TF Buddy ; et la liste des produits du webshop demande le compte admin, que le banc n'a pas.</p>`;
await p.setContent(html, { waitUntil: 'networkidle' });
await p.waitForTimeout(800);
const h = await p.evaluate(() => document.body.scrollHeight);
await p.setViewportSize({ width: 1960, height: h + 10 });
await p.waitForTimeout(400);
await p.screenshot({ path: `${S}/16-livre-avant-apres-annote.png` });
await b.close();
console.log('ok', h);
