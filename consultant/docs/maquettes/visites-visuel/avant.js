/* Franchisés › Visites, l'état ACTUEL (17/12/2026) : la capture « avant » de la maquette visuelle (LISEZMOI.md).
 * Régénérer : node consultant/docs/maquettes/visites-visuel/avant.js */
const { ouvrir, OUT } = require('./banc');
(async () => {
  const { b, p } = await ouvrir();
  await p.screenshot({ path: OUT + 'avant.png' });
  console.log('· avant.png');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
