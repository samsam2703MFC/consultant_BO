/* Lot 3, Task 6 : l'ordre du jour RÉEL d'une visio d'un type à rapport automatique (reel-courriel.png), à comparer à la maquette
 * apres-courriel.png (generer.js). Le HTML est celui que rend le code (reel-courriel.php : suRendre, {enregistrement}), dans le
 * même cadre que la maquette (sans le fond qui y marque le paragraphe nouveau). Aucune requête : la page est écrite en local.
 * Sortie 0 si le paragraphe y est, à la lettre, sous la ligne de visio.
 * Régénérer : node consultant/docs/maquettes/types-visite/lot3/reel-courriel.js   (php et Playwright requis) */
const { chromium } = require('playwright');
const path = require('path');
const { execFileSync } = require('child_process');
const OUT = __dirname + '/';
const CODE = JSON.parse(execFileSync('php', [path.join(__dirname, 'reel-courriel.php')]).toString());
const PARA = 'Avec votre accord, la visio sera enregistrée pour écrire le rapport : nous vous le demanderons au début de l’appel. Les personnes présentes à l’écran sont enregistrées aussi. Le son est transcrit par ElevenLabs, qui le garde selon ses conditions habituelles ; chez nous, il est effacé dès la transcription faite. Sans accord, rien n’est enregistré.';
(async () => {
  const b = await chromium.launch();
  const c = await b.newContext({ viewport: { width: 760, height: 900 }, deviceScaleFactor: 2 });
  await c.route('**/*', r => r.abort());
  const p = await c.newPage();
  await p.setContent(`<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><style>body{margin:0;padding:24px;background:#F6F1EC;font:15px/1.5 system-ui,sans-serif;color:#1d1a17}
    .m{background:#fff;border:1px solid #e5ddd5;border-radius:12px;padding:20px 24px}.s{font-weight:700;margin:0 0 14px}</style></head><body><div class="m"><p class="s">${CODE.sujet}</p>${CODE.html}</div></body></html>`);
  await p.screenshot({ path: OUT + 'reel-courriel.png', fullPage: true }); console.log('· reel-courriel.png');
  const t = await p.evaluate(() => document.body.innerText);
  const iV = t.indexOf('La visite se fait en visioconférence'), iE = t.indexOf(PARA), iP = t.indexOf('Avant la visio, envoyez');
  const ok = iV >= 0 && iE > iV && iP > iE;
  console.log((ok ? '  ✓ ' : '  ✗ ') + 'le paragraphe de l’enregistrement, à la lettre, entre la ligne de visio et les photos');
  await b.close();
  process.exit(ok ? 0 : 1);
})().catch(e => { console.error(e); process.exit(1); });
