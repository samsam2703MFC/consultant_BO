// Dessine les visuels des posts des fêtes de L'Atelier By Gosselies (1080 × 1350, Facebook).
// Usage : node generer.js            (depuis ce dossier)
// Le QR code : qr.png dans ce dossier (python3 -c "import qrcode; qrcode.make('<lien>', border=1).save('qr.png')").
// Sans qr.png, un cadre « QR code à venir » est dessiné à sa place.
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');

const ici = __dirname;
const fonts = path.resolve(ici, '../../../../shared/public/assets/ds/fonts');
const logo = path.resolve(ici, '../../../../shared/public/assets/img/logo.png');
const { posts } = JSON.parse(fs.readFileSync(path.join(ici, 'posts.json'), 'utf8'));
const qr = path.join(ici, 'qr.png');
const aQr = fs.existsSync(qr);
const url = (f) => 'file://' + f;

function page(p) {
  const corps = p.horaires
    ? `<table class="h">${p.horaires.map(([j, h]) => `<tr><td>${j}</td><td>fermeture à <b>${h}</b></td></tr>`).join('')}</table>`
    : `<div class="ferme">Nous fermons à <b>${p.fermeture}</b></div>`;
  return `<!DOCTYPE html><html><head><meta charset="utf-8"><style>
@font-face{font-family:Vank;src:url(${url(fonts + '/GC_Vank.ttf')})}
@font-face{font-family:Gotham;font-weight:500;src:url(${url(fonts + '/Gotham_Medium.otf')})}
@font-face{font-family:Gotham;font-weight:300;src:url(${url(fonts + '/Gotham_Light.otf')})}
@font-face{font-family:Gotham;font-weight:400;src:url(${url(fonts + '/Gotham_Book.otf')})}
@font-face{font-family:Playwrite;src:url(${url(fonts + '/PlaywriteDEVA-Regular.ttf')})}
*{margin:0;padding:0;box-sizing:border-box}
body{width:1080px;height:1350px;background:#F5EFE4;color:#222222;font-family:Gotham;position:relative;overflow:hidden}
.logo{position:absolute;top:64px;left:0;right:0;text-align:center}
.logo img{width:400px}
.ville{position:absolute;top:172px;left:0;right:0;text-align:center;font-weight:500;font-size:24px;letter-spacing:.32em;color:#78554B}
/* titre : deux lignes réservées, rien ne bouge en dessous */
.titre{position:absolute;top:220px;left:80px;right:80px;height:200px;display:flex;align-items:center;justify-content:center;text-align:center;font-family:Vank;font-size:84px;line-height:96px;color:#8D1D2C}
.bloc{position:absolute;top:440px;left:80px;right:80px;height:250px;display:flex;align-items:center;justify-content:center}
.h{width:100%;border-collapse:collapse;font-size:34px}
.h td{padding:13px 0;border-bottom:1px solid #E2D6C4;font-weight:300}
.h tr:last-child td{border-bottom:0}
.h td:last-child{text-align:right}
.h b,.ferme b{font-weight:500;color:#8D1D2C}
.ferme{font-size:72px;font-weight:300;text-align:center}
.photos{position:absolute;top:720px;left:60px;right:60px;display:flex;gap:16px}
.photos img{width:228px;height:228px;object-fit:cover;border-radius:18px;background:#E5E5E5}
.pied{position:absolute;top:1010px;left:80px;right:80px;height:260px;display:flex;align-items:center;gap:44px}
.qr{width:240px;height:240px;flex:none;background:#fff;border-radius:18px;padding:16px;display:flex;align-items:center;justify-content:center}
.qr img{width:208px;height:208px}
.qr.vide{border:3px dashed #B8B2A8;background:transparent;color:#7a736a;font-size:22px;text-align:center}
.txt .l1{font-weight:500;font-size:34px;line-height:42px}
.txt .l2{font-weight:300;font-size:26px;line-height:34px;margin-top:8px;color:#5c5852}
.txt .main{font-family:Playwrite;font-size:34px;line-height:60px;color:#8D1D2C;margin-top:22px}
</style></head><body>
<div class="logo"><img src="${url(logo)}"></div>
<div class="ville">GOSSELIES</div>
<div class="titre">${p.titre.replace("Demain, ", "Demain,<br>")}</div>
<div class="bloc">${corps}</div>
<div class="photos">${p.photos.map((f) => `<img src="${url(path.join(ici, 'photos', f + '.jpg'))}">`).join('')}</div>
<div class="pied">
  ${aQr ? `<div class="qr"><img src="${url(qr)}"></div>` : `<div class="qr vide">QR code<br>à venir</div>`}
  <div class="txt"><div class="l1">Bon de commande des fêtes</div><div class="l2">Scannez le QR code<br>ou demandez-le au comptoir</div><div class="main">${p.manuscrit}</div></div>
</div>
</body></html>`;
}

(async () => {
  const b = await chromium.launch();
  const pg = await b.newPage({ viewport: { width: 1080, height: 1350 }, deviceScaleFactor: 1 });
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
