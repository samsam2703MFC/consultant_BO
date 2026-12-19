/* Les planches « avant / après » (18/12/2026) : le franchisé, puis le consultant. Régénérer : node maquette.cjs && node planche.cjs */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(__dirname, f)).toString('base64');
const planche = async (b, nom, cases, larg) => {
  const html = `<html><body style="margin:0;background:#EDE7DE;font-family:system-ui;padding:28px;width:${larg}px">
<div style="display:grid;grid-template-columns:repeat(${cases.length},1fr);gap:28px;align-items:start">
${cases.map(([t, f]) => `<div><div style="font-size:24px;color:#1c1a17;margin:0 0 12px">${t}</div><img src="${img(f)}" style="width:100%;border-radius:10px;border:1px solid #e6e0d8"></div>`).join('')}
</div></body></html>`;
  const p = await b.newPage({ viewport: { width: larg + 56, height: 1000 } });
  await p.setContent(html); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(__dirname, nom), fullPage: true }); await p.close(); console.log('·', nom);
};
(async () => {
  const b = await chromium.launch();
  await planche(b, 'planche-franchise.png', [['Avant · le franchisé lit un compte', 'avant-franchise.png'], ['Après · toute la checklist, la revue du contrôle qualité', 'apres-1-franchise.png']], 2000);
  await planche(b, 'planche-consultant.png', [['Avant · les écarts seulement', 'avant-consultant.png'], ['Après · tous les points, « Corriger via IA », la revue sur 5', 'apres-2-consultant.png'], ['Après le clic · les propositions de l’IA', 'apres-3-ia.png']], 2100);
  await b.close();
})();
