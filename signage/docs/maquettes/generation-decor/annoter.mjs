// Compose l'avant et l'après côte à côte. Les images sont les captures réelles ;
// les repères sont des pastilles posées À CÔTÉ du texte, jamais dessus, et la
// légende est sous l'image.
// Playwright : celui du conteneur par défaut, PW_DIR pour un autre.
const pw = (await import(process.env.PW_DIR || 'playwright')).default;
import { readFileSync } from 'node:fs';
const { chromium } = pw;
const S = process.env.SORTIE || new URL('.', import.meta.url).pathname;
const uri = (f) => 'data:image/png;base64,' + readFileSync(`${S}/${f}`).toString('base64');
const b = await chromium.launch();
const p = await b.newPage({ viewport: { width: 1900, height: 1400 }, deviceScaleFactor: 2 });
const pt = (n, x, y) => `<span class="pt" style="left:${x}%; top:${y}%">${n}</span>`;
const html = `<!doctype html><meta charset="utf-8"><style>
  body { margin:0; padding:30px 30px 34px; background:#FAF7F2; font-family:'Trebuchet MS',system-ui,sans-serif; color:#2B2320; }
  h1 { font-size:22px; margin:0 0 5px; }
  .sub { font-size:13px; color:#7A6B5F; margin:0 0 22px; }
  .cols { display:grid; grid-template-columns:1fr 1fr; gap:28px; align-items:start; }
  .col > h2 { font-size:12.5px; letter-spacing:1.5px; text-transform:uppercase; color:#7A6B5F; margin:0 0 9px; }
  .shot { position:relative; border:1px solid #E6DCD0; border-radius:14px; overflow:hidden; background:#fff; }
  .shot img { display:block; width:100%; }
  .pt { position:absolute; width:23px; height:23px; border-radius:50%; background:#7B1B2E; color:#fff;
        font-size:13px; font-weight:700; display:flex; align-items:center; justify-content:center;
        box-shadow:0 2px 6px rgba(0,0,0,.25); transform:translate(-50%,-50%); }
  .leg { margin-top:11px; display:flex; flex-direction:column; gap:7px; }
  .leg div { font-size:13px; line-height:1.45; color:#3B3028; padding-left:30px; position:relative; }
  .leg b { position:absolute; left:0; top:1px; width:21px; height:21px; border-radius:50%; background:#7B1B2E;
           color:#fff; font-size:12px; display:flex; align-items:center; justify-content:center; }
  .pied { margin-top:22px; font-size:13px; line-height:1.5; color:#3B3028; background:#fff;
          border:1px solid #E6DCD0; border-radius:12px; padding:13px 16px; }
  .pied b { color:#7B1B2E; }
</style>
<h1>« Créer un mini-film » — la génération du décor</h1>
<p class="sub">Régie (signage) · 02/01/2027 · captures de l'écran réel. À gauche le code livré au 01/01 ; à droite celui d'aujourd'hui, avec la clé posée.</p>
<div class="cols">
  <div class="col"><h2>Avant · fermée, quoi qu'il arrive</h2>
    <div class="shot"><img src="${uri('1-avant-generation-fermee.png')}">${pt(1, 15.5, 73.9)}${pt(2, 50, 96.8)}</div>
    <div class="leg">
      <div><b>1</b>« pas assez : la génération est fermée » — le solde relevé INTERDIT, alors qu'il date du jour où on l'a noté.</div>
      <div><b>2</b>Le bouton est gris et ne part jamais : aucun appel à Higgsfield n'existait dans ce code.</div>
    </div>
  </div>
  <div class="col"><h2>Après · la clé décide, Higgsfield tranche</h2>
    <div class="shot"><img src="${uri('4-apres-pret.png')}">${pt(1, 3.5, 52.9)}${pt(2, 36, 70)}${pt(3, 20, 79.4)}${pt(4, 48, 97.6)}</div>
    <div class="leg">
      <div><b>1</b>Le solde PRÉVIENT, il n'interdit plus : « Higgsfield peut refuser ». C'est lui qui tranche, et son refus s'affiche tel quel.</div>
      <div><b>2</b>« Le décor » : le film rendu, encadré et borné en hauteur, se regarde avant d'être posé.</div>
      <div><b>3</b>Il entre dans la médiathèque de la régie en le posant — un décor doit servir plusieurs fois, pas une.</div>
      <div><b>4</b>Le bouton devient « Poser le décor dans le film ». Sans clé sur le serveur, il reste gris et la ligne rouge dit laquelle manque.</div>
    </div>
  </div>
</div>
<p class="pied"><b>Inchangé, et c'est voulu :</b> le motif, le fond, la durée, les étiquettes, et surtout la consigne — toujours écrite par la régie, jamais tapée, toujours close par « Aucun objet, aucune personne, aucun texte, aucun logo. »<br>
<b>Ce que la régie garde sous clé :</b> la consigne est RÉÉCRITE côté serveur à partir des choix, donc la clause tient même si le navigateur l'a perdue · l'image de départ est un aplat de la charte, jamais le noir · <b>enhance_prompt: false</b>, le modèle ne réécrit pas la consigne · un MP4 tronqué est refusé avant d'être appelé un décor.</p>`;
await p.setContent(html, { waitUntil: 'networkidle' });
await p.waitForTimeout(700);
const h = await p.evaluate(() => document.body.scrollHeight);
await p.setViewportSize({ width: 1900, height: h + 10 });
await p.waitForTimeout(400);
await p.screenshot({ path: `${S}/6-avant-apres-annote.png` });
await b.close();
console.log('ok', h);
