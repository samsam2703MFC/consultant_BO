// Dessine les visuels des posts des fêtes de L'Atelier By Halle, en néerlandais (1080 × 1080 : Facebook l’affiche en entier, sans recadrage).
// Usage : node generer.js            (depuis ce dossier)
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');

const ici = __dirname;
const fonts = path.resolve(ici, '../../../../shared/public/assets/ds/fonts');
const logo = path.resolve(ici, '../../../../shared/public/assets/img/logo.png');
const { posts } = JSON.parse(fs.readFileSync(path.join(ici, 'posts.json'), 'utf8'));
const url = (f) => 'file://' + f;

function page(p) {
  const corps = p.horaires
    ? `<table class="h">${p.horaires.map(([j, h]) => `<tr><td>${j}</td><td>open <b>${h}</b></td></tr>`).join('')}</table>`
    : `<div class="ferme"><div class="jour">${p.jour}</div>van <b>${p.van}</b> tot <b>${p.tot}</b></div>`;
  return `<!DOCTYPE html><html lang="nl"><head><meta charset="utf-8"><style>
@font-face{font-family:Vank;src:url(${url(fonts + '/GC_Vank.ttf')})}
@font-face{font-family:Gotham;font-weight:500;src:url(${url(fonts + '/Gotham_Medium.otf')})}
@font-face{font-family:Gotham;font-weight:300;src:url(${url(fonts + '/Gotham_Light.otf')})}
@font-face{font-family:Gotham;font-weight:400;src:url(${url(fonts + '/Gotham_Book.otf')})}
@font-face{font-family:Playwrite;src:url(${url(fonts + '/PlaywriteDEVA-Regular.ttf')})}
*{margin:0;padding:0;box-sizing:border-box}
body{width:1080px;height:1080px;background:#F5EFE4;color:#222222;font-family:Gotham;position:relative;overflow:hidden}
.logo{position:absolute;top:64px;left:0;right:0;text-align:center}
.logo img{width:380px}
.ville{margin-top:14px;font-weight:300;font-size:26px;letter-spacing:.42em;color:#5c5852;padding-left:.42em}
/* titre : deux lignes réservées, rien ne bouge en dessous */
.titre{position:absolute;top:218px;left:80px;right:80px;height:148px;display:flex;align-items:center;justify-content:center;text-align:center;font-family:Vank;font-size:66px;line-height:74px;color:#8D1D2C}
.bloc{position:absolute;top:384px;left:150px;right:150px;height:200px;display:flex;align-items:center;justify-content:center}
.h{width:100%;border-collapse:collapse;font-size:28px}
.h td{padding:9px 0;border-bottom:1px solid #E2D6C4;font-weight:300}
.h tr:last-child td{border-bottom:0}
.h td:last-child{text-align:right}
.h b,.ferme b{font-weight:500;color:#8D1D2C}
.ferme{font-size:64px;font-weight:300;text-align:center;line-height:1.15}
.jour{font-size:38px;font-weight:400;margin-bottom:8px}
.photos{position:absolute;top:612px;left:60px;right:60px;height:210px;display:flex;justify-content:center}
.photos img{width:210px;height:210px;object-fit:contain}
.pied{position:absolute;top:850px;left:80px;right:80px;height:150px;display:flex;align-items:center;justify-content:center;text-align:center}
.txt .main{font-family:Playwrite;font-size:40px;line-height:64px;color:#8D1D2C}
</style></head><body>
<div class="logo"><img src="${url(logo)}"><div class="ville">HALLE</div></div>
<div class="titre">${p.titre.replace("Morgen ", "Morgen<br>").replace(" tijdens", "<br>tijdens")}</div>
<div class="bloc">${corps}</div>
<div class="photos"><img src="${url(path.join(ici, 'illus', p.illustration + '.png'))}"></div>
<div class="pied">
  <div class="txt"><div class="main">${p.manuscrit}</div></div>
</div>
</body></html>`;
}

(async () => {
  const b = await chromium.launch();
  const pg = await b.newPage({ viewport: { width: 1080, height: 1080 }, deviceScaleFactor: 1 });
  for (const p of posts) {
    const tmp = path.join(require('os').tmpdir(), `post-${p.id}.html`);
    fs.writeFileSync(tmp, page(p));
    await pg.goto(url(tmp), { waitUntil: 'load' });
    await pg.evaluate(() => document.fonts.ready);
    const out = path.join(ici, `post-${p.id}.png`);
    await pg.screenshot({ path: out });
    console.log(out);
  }
  await b.close();
})();
