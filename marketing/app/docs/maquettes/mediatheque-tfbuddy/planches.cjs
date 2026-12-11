// Planches avant | après de l'étape 2 (médiathèque dans TF Buddy).
// Entrée : les captures avant-*.png / apres-*.png (cap2.cjs, apres.cjs). Sortie : 1-…4-*.png.
const { chromium } = require('playwright');
const path = require('path');
const dir = process.argv[2] || __dirname;
const out = process.argv[3] || dir;
const uri = n => 'data:image/png;base64,' + require('fs').readFileSync(path.join(dir, n + '.png')).toString('base64');
const css = `body{margin:0;background:#f4efe6;font:15px/1.45 system-ui,sans-serif;color:#2b2722}
.w{display:flex;gap:28px;padding:28px}.c{flex:1}.c h2{margin:0 0 10px;font-size:17px;font-weight:600}
.c img{width:100%;border-radius:12px;box-shadow:0 1px 4px rgba(0,0,0,.12);display:block}
p.n{margin:0 28px 24px;color:#6d665c}
table{border-collapse:separate;border-spacing:0;margin:28px;width:calc(100% - 56px);background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 1px 4px rgba(0,0,0,.08)}
th,td{padding:16px 20px;text-align:left;vertical-align:top;border-bottom:1px solid #ece5d8}
th{font-weight:600;background:#faf7f1}tr:last-child td{border-bottom:0}td:first-child{font-weight:600;width:22%}
code{font-size:13px;background:#f4efe6;padding:2px 6px;border-radius:6px}`;
const ecrans = [
  ['1-mediatheque', 'Médiathèque', 'Les catégories de TF Buddy s’ajoutent à la liste. Le pied dit où sont rangés les fichiers.'],
  ['2-fiche', 'Fiche d’une photo', 'Saisons, moments et usages : ceux de TF Buddy. Les fêtes sans code (Épiphanie, Saint-Valentin, Fête des mères, Saint-Nicolas) deviennent des étiquettes.'],
  ['3-selecteur', 'Choisir une image (campagnes, catalogues, cartes, posts)', 'Le même écran. Les images viennent de TF Buddy.'],
];
const invisibles = `<table>
<tr><th></th><th>Avant</th><th>Après</th></tr>
<tr><td>Adresse gardée par les campagnes, catalogues, cartes</td><td><code>/marketing/uploads/media/…</code></td><td>Lien stable du Marketing <code>/api/v1/public/marketing/media-files/{empreinte}</code>, qui renvoie vers TF Buddy</td></tr>
<tr><td>Anciennes campagnes</td><td>—</td><td>Inchangées : l’ancienne adresse reste servie</td></tr>
<tr><td>Déposer une photo</td><td>Rangée sur le serveur du Marketing</td><td>Rangée dans TF Buddy, par l’API du Marketing</td></tr>
<tr><td>Régie (écrans des magasins)</td><td>Lit la médiathèque du Marketing</td><td>Lit TF Buddy par le Marketing ; copie toujours le fichier chez elle</td></tr>
<tr><td>Trooper</td><td>Lit déjà TF Buddy</td><td>Inchangé</td></tr>
<tr><td>Photos du webshop</td><td>Lues dans TF Buddy</td><td>Inchangé</td></tr>
</table>`;
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 2400, height: 900 }, deviceScaleFactor: 1 });
  for (const [k, titre, note] of ecrans) {
    const s = k.slice(2);
    const html = `<!doctype html><meta charset=utf-8><style>${css}</style>
<div class=w><div class=c><h2>Avant · ${titre}</h2><img src="${uri('avant-' + k)}"></div>
<div class=c><h2>Après</h2><img src="${uri('apres-' + k)}"></div></div><p class=n>${note}</p>`;
    await p.setContent(html, { waitUntil: 'load' });
    await p.screenshot({ path: path.join(out, k + '.png'), fullPage: true });
  }
  await p.setViewportSize({ width: 1440, height: 480 });
  await p.setContent(`<!doctype html><meta charset=utf-8><style>${css}</style>${invisibles}`);
  await p.screenshot({ path: path.join(out, '4-invisible.png'), fullPage: true });
  await b.close();
})();
