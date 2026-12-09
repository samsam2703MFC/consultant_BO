/* La planche avant / après (planche.png) depuis les détails de capturer.cjs. Lancer : node planche.cjs <ce dossier> */
const { chromium } = require('playwright'); const fs = require('fs'); const path = require('path');
const D = process.argv[2]; const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(D, f)).toString('base64');
const col = (t, s, f) => `<figure><figcaption><b>${t}</b><span>${s}</span></figcaption><img src="${img(f)}"></figure>`;
(async () => { const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1500, height: 400 }, deviceScaleFactor: 2 });
  await p.setContent(`<style>body{margin:0;padding:28px;background:#fff;font:14px system-ui;color:#241C1A}h1{font:500 18px system-ui;margin:0 0 18px}
  .r{display:grid;grid-template-columns:repeat(3,1fr);gap:22px}figure{margin:0}figcaption{margin-bottom:8px}figcaption b{display:block;font-weight:600}figcaption span{color:#7a7269;font-size:12.5px}
  img{width:100%;border:1px solid #e3dcd2;border-radius:8px;display:block}</style>
  <h1>Bon de commande · le pied de l’aperçu quand le Marketing ne répond pas à temps</h1><div class="r">
  ${col('Avant (en ligne aujourd’hui)', 'le message d’une écriture, alors que l’aperçu n’enregistre rien', 'avant-detail.png')}
  ${col('Après', 'ce qui s’est passé, et un lien pour relancer l’aperçu', 'apres-detail.png')}
  ${col('Après, « Réessayer » cliqué', 'l’aperçu est arrivé : le message part', 'apres-reessaye-detail.png')}</div>`);
  await p.screenshot({ path: path.join(D, 'planche.png'), fullPage: true }); await b.close(); })();
