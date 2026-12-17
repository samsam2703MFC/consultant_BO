/* Franchisés › Visites, le CODE RÉEL après la maquette (17/12/2026) : captures reel-*.png et vérifications.
 * Banc de banc.js (local, API simulée). La lecture d'une visite (/suivi/preparation) répond « indisponible » sur ce banc :
 * reel-visite.png ne montre que la barre, avec la visite ouverte et son ×.
 * Régénérer : node consultant/docs/maquettes/visites-visuel/reel.js */
const { ouvrir, OUT } = require('./banc');
const verif = (ok, txt) => { console.log((ok ? '✓ ' : '✗ ') + txt); if (!ok) { process.exitCode = 1; } };
(async () => {
  const { b, p } = await ouvrir({ attendre: '.sva-barre', api: u => /\/suivi\/preparation/.test(u.pathname) ? { error: 'lecture non simulée sur ce banc' } : undefined });
  const seg = () => p.$$eval('.sva-barre-seg button', l => l.map(e => e.textContent.replace(/\s+/g, ' ').trim() + (e.classList.contains('is-on') ? ' [on]' : '')));
  verif((await p.textContent('.sva-h1')).trim() === 'À traiter', 'l’écran s’ouvre sur « À traiter »');
  verif(JSON.stringify(await seg()) === JSON.stringify(['À traiter6 [on]', 'Points décidés0', 'Non signées0', 'Types de visite', 'Contrôles']), 'la barre : ' + (await seg()).join(' | '));
  const lignes = await p.$$eval('.sva-tr-tab tbody tr', l => l.map(e => e.textContent.replace(/\s+/g, ' ').trim()));
  console.log(lignes.map(x => '   ' + x).join('\n'));
  verif(lignes[0].startsWith('Rapports à adapter · 2') && /^Magasin B/.test(lignes[1]), 'rapports d’abord, le plus pressé (Magasin B) en haut');
  const h = await p.evaluate(() => document.querySelector('.sva-barre').getBoundingClientRect().height);
  verif(h < 50, 'la barre tient sur une ligne (' + Math.round(h) + ' px)');
  await p.screenshot({ path: OUT + 'reel-a-traiter.png' }); console.log('· reel-a-traiter.png');
  await p.click('.sva-creer'); await p.waitForTimeout(500);
  verif((await p.textContent('.sva-h1')).trim() === 'Créer une visite', '« + Créer une visite » ouvre l’assistant');
  await p.screenshot({ path: OUT + 'reel-creer.png' }); console.log('· reel-creer.png');
  await p.click('.sva-barre-seg button >> nth=0'); await p.waitForTimeout(400);
  await p.click('.sva-tr-tab tr.clic >> nth=0'); await p.waitForTimeout(800);
  const s2 = await seg();
  verif(s2[1] === 'Magasin B · rapport à adapter× [on]', 'la visite ouverte prend sa place dans la barre : ' + s2[1]);
  const h2 = await p.evaluate(() => document.querySelector('.sva-barre').getBoundingClientRect().height);
  verif(h2 < 50, 'visite ouverte : la barre tient encore sur une ligne (' + Math.round(h2) + ' px)');
  verif((await p.textContent('.sva-h1')).trim() === 'Magasin B', 'le titre est celui de la visite ouverte');
  await p.screenshot({ path: OUT + 'reel-visite.png', clip: { x: 0, y: 0, width: 1440, height: 480 } }); console.log('· reel-visite.png');
  await p.click('.sva-barre-x'); await p.waitForTimeout(400);
  verif((await p.textContent('.sva-h1')).trim() === 'À traiter' && (await seg()).length === 5, '× ferme la visite et revient à « À traiter »');
  await p.click('.sva-barre-seg button:has-text("Points décidés")'); await p.waitForTimeout(400);
  verif((await p.textContent('.sva-h1')).trim() === 'Les points décidés', '« Points décidés » s’ouvre');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
