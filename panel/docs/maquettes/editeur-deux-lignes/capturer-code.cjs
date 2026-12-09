// Les gestes de l'écran codé, au banc : node capturer-code.cjs  (même banc que capturer.cjs : le site assemblé sur
// 127.0.0.1:8099, la fausse API des vidéos, dont les écritures changent le planning relu). Chaque geste est vérifié
// (OK / KO, code 1 s'il y a un KO) ; les captures : code-*.png.
const { chromium } = require('playwright'); const path = require('path');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const EMP = 205, JOUR = '2026-11-20', H = (h, m) => h * 60 + (m || 0);
(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 1000 }, dsf: 2 });
  const p = await ctx.newPage(); const err = [], ecrits = []; p.on('pageerror', e => err.push(e.message));
  p.on('request', r => { if (r.url().includes('/dashboard/equipe/service') && r.method() !== 'GET') { ecrits.push(r.method() + ' ' + JSON.stringify(r.postDataJSON())); } });
  let ko = 0; const verifie = (quoi, ok, vu) => { console.log((ok ? 'OK  ' : 'KO  ') + quoi + (ok ? '' : ' — vu : ' + JSON.stringify(vu))); if (!ok) { ko++; } };
  await p.goto('http://127.0.0.1:8099/dashboard/?shop=' + DEMO.shop + '&vue=equipe');
  await p.waitForSelector('[data-eqp-onglet="planning"]', { timeout: 30000 }); await p.click('[data-eqp-onglet="planning"]');
  await p.waitForSelector('[data-eqp-cell]', { timeout: 20000 }); await p.waitForTimeout(1200);
  const tard = p.getByText('Plus tard', { exact: true }); if (await tard.count()) { await tard.first().click(); await p.waitForTimeout(300); }
  const cell = `[data-eqp-cell="${JOUR}"][data-emp="${EMP}"]`;
  const ouvrir = async (svc) => { if (svc != null) { await p.locator(cell + ' [data-eqp-svc]').nth(svc).click(); } else { await p.click(cell, { position: { x: 6, y: 6 } }); } await p.waitForSelector('.eqp-fo [data-eqp-trace]'); await p.waitForTimeout(300); };
  const geo = () => p.evaluate(() => { const t = document.querySelector('[data-eqp-trace]'), r = t.getBoundingClientRect(); return { x: r.left, y: r.top, w: r.width, h: r.height, h0: +t.dataset.h0, h1: +t.dataset.h1 }; });
  const glisser = async (de, a, y) => { const g = await geo(), X = m => g.x + (m - g.h0) / (g.h1 - g.h0) * g.w; y = g.y + (y || 36);
    await p.mouse.move(X(de), y); await p.mouse.down(); await p.mouse.move(X((de + a) / 2), y, { steps: 5 }); await p.mouse.move(X(a), y, { steps: 5 }); await p.mouse.up(); await p.waitForTimeout(250); };
  const lignes = () => p.evaluate(() => { const B = [...document.querySelectorAll('[data-eqp-trace] .eqp-fo-bul')].map(n => n.textContent); const L = []; for (let i = 0; i < B.length; i += 2) { L.push(B[i] + '–' + B[i + 1]); } return L.sort().join(' + '); });
  const txt = s => p.evaluate(q => { const n = document.querySelector(q); return n ? n.textContent.replace(/ /g, ' ').replace(/\s+/g, ' ').trim() : null; }, s);
  const rouge = () => p.evaluate(() => document.querySelectorAll('[data-eqp-trace] .eqp-fo-trait.rouge').length);
  const fermer = async () => { await p.click('.eqp-fo-pied [data-eqp-annuler]'); const c = p.locator('.confirm'); await p.waitForTimeout(200); };
  const enregistre = async () => { await p.click('[data-eqp-ok]'); await p.waitForSelector('.eqp-fo', { state: 'detached' }); await p.waitForTimeout(1500); };
  const cellule = () => p.evaluate(c => [...document.querySelectorAll(c + ' [data-eqp-svc]')].map(n => n.childNodes[0].textContent).join(' + '), cell);

  // 1. Une personne au repos : le créneau proposé, remplacé par la première ligne tirée ; la deuxième s'ajoute.
  await ouvrir();
  const prop = await lignes();
  await glisser(H(7), H(11)); verifie('la première ligne tirée remplace le créneau proposé (' + prop + ')', await lignes() === '07:00–11:00', await lignes());
  await glisser(H(15), H(18, 30)); verifie('une deuxième ligne dans un espace libre s’ajoute', await lignes() === '07:00–11:00 + 15:00–18:30', await lignes());
  verifie('la carte dit l’horaire coupé et le total', /Sur mesure · horaire coupé\s*07:00–11:00 \+ 15:00–18:30 · 7,5 h/.test(await txt('.eqp-fo-carte.on .t')), await txt('.eqp-fo-carte.on .t'));
  verifie('7,5 h au total : vert (une partie de 3,5 h n’est pas « trop courte »)', await rouge() === 0, await rouge());
  verifie('le bouton : Ajouter les 2 blocs', await txt('[data-eqp-ok]') === 'Ajouter les 2 blocs', await txt('[data-eqp-ok]'));
  verifie('le pied compte les deux blocs', /07:00–11:00 \+ 15:00–18:30 · 7,5 h · \+112 €/.test(await txt('.eqp-fo-res')), await txt('.eqp-fo-res'));
  verifie('la coupure est écrite', await txt('.eqp-fo-coup-t') === 'coupure 4 h', await txt('.eqp-fo-coup-t'));
  await p.locator('.eqp-fo').screenshot({ path: path.join(__dirname, 'code-1-deux-lignes.png') });
  // Une ligne ne passe pas sur sa voisine : le bord droit de la première s'arrête au début de la seconde.
  await glisser(H(11), H(16));
  verifie('un bord s’arrête un quart d’heure avant la ligne voisine', await lignes() === '07:00–14:45 + 15:00–18:30', await lignes());
  verifie('11,25 h au total : rouge, « plus de 8 h au total »', await rouge() === 2 && /plus de 8 h au total/.test(await txt('.eqp-fo-res')), [await rouge(), await txt('.eqp-fo-res')]);
  await glisser(H(14, 45), H(11));
  verifie('et revient', await lignes() === '07:00–11:00 + 15:00–18:30', await lignes());
  // 2. Enregistrer : deux services au planning.
  ecrits.length = 0; await enregistre();
  verifie('deux écritures POST, dans l’ordre des heures', ecrits.length === 2 && ecrits.every(x => x.startsWith('POST')) && ecrits[0].includes('07:00') && ecrits[1].includes('15:00'), ecrits);
  verifie('la semaine montre les deux blocs', await cellule() === '07:00–11:00 + 15:00–18:30', await cellule());
  await p.locator(cell).locator('xpath=ancestor::tr').screenshot({ path: path.join(__dirname, 'code-2-semaine.png') });
  // 3. Rouvrir : les deux services sont des lignes ; les déplacer se fait dans un ordre que le panel accepte.
  await ouvrir(1);
  verifie('rouvert : les deux services en lignes, rien à enregistrer', await lignes() === '07:00–11:00 + 15:00–18:30' && await p.locator('[data-eqp-ok]').isDisabled() && /07:00–11:00 \+ 15:00–18:30 au planning/.test(await txt('.eqp-fo-tete .sub')), [await lignes(), await txt('.eqp-fo-tete .sub')]);
  await glisser(H(16), H(17), 36);   // déplacer la seconde d'une heure : 16:00–19:30
  await glisser(H(11), H(15, 30));
  verifie('la seconde déplacée, la première allongée sur son ancienne place', await lignes() === '07:00–15:30 + 16:00–19:30', await lignes());
  await p.locator('.eqp-fo').screenshot({ path: path.join(__dirname, 'code-3-rouvert-deplace.png') });
  ecrits.length = 0; await enregistre();
  verifie('deux PATCH : celui qui s’éloigne (16:00) avant celui qui prend sa place', ecrits.length === 2 && ecrits[0].startsWith('PATCH') && ecrits[0].includes('16:00') && ecrits[1].startsWith('PATCH') && ecrits[1].includes('15:30'), ecrits);
  const apres3 = await cellule();
  // 4. « retirer » sous une ligne : le service est supprimé à l'enregistrement.
  await ouvrir(0); await p.locator('[data-eqp-ligne-retirer]').nth(1).click(); await p.waitForTimeout(200);
  verifie('retirer : une seule ligne reste, « Enregistrer » allumé', (await lignes()).split(' + ').length === 1 && !(await p.locator('[data-eqp-ok]').isDisabled()), await lignes());
  ecrits.length = 0; await enregistre();
  verifie('un DELETE', ecrits.length === 1 && ecrits[0].startsWith('DELETE'), ecrits);
  verifie('la semaine ne montre plus qu’un bloc', (await cellule()).split(' + ').length === 1, [apres3, await cellule()]);
  // 5. Trois lignes au plus.
  await ouvrir(0); const une = await lignes(); const fin1 = H(+une.slice(6, 8), +une.slice(9, 11));
  await glisser(fin1 + 30, fin1 + 90, 20); await glisser(fin1 + 120, fin1 + 180, 20);
  verifie('trois lignes', (await lignes()).split(' + ').length === 3, await lignes());
  await glisser(H(4, 30), H(6), 20);
  verifie('une quatrième est refusée, et dite', (await lignes()).split(' + ').length === 3 && /Trois lignes au plus/.test(await txt('.eqp-fo-err') || ''), [await lignes(), await txt('.eqp-fo-err')]);
  await p.locator('.eqp-fo').screenshot({ path: path.join(__dirname, 'code-4-trois-lignes.png') });
  // 6. Un refus au milieu : ce qui est enregistré est dit, la fenêtre est rouverte sur le planning relu.
  let n = 0; await p.route('**/api/cockpit/dashboard/equipe/service', async r => { if (r.request().method() === 'POST' && ++n === 2) { return r.fulfill({ status: 422, json: { error: 'refusé par le banc' } }); } return r.fallback(); });
  await p.locator('[data-eqp-ligne-retirer]').nth(0).click().catch(() => {}); await p.waitForTimeout(200);
  ecrits.length = 0; await p.click('[data-eqp-ok]'); await p.waitForTimeout(3000);
  verifie('un refus au milieu : la fenêtre rouverte dit ce qui est passé et ce qui ne l’est pas', /écritures? sur \d enregistrée/.test(await txt('.eqp-fo-err') || ''), [ecrits, await txt('.eqp-fo-err')]);
  await p.locator('.eqp-fo').screenshot({ path: path.join(__dirname, 'code-5-refus-au-milieu.png') });
  await p.unroute('**/api/cockpit/dashboard/equipe/service');
  await p.click('.eqp-fo-x'); await p.waitForTimeout(300);
  // 7. Ce qui ne change pas : un service seul s'ouvre avec une ligne, sans « retirer » ; un bord tiré, un PATCH.
  const c2 = '[data-eqp-cell="2026-11-20"][data-emp="201"]';
  await p.locator(c2 + ' [data-eqp-svc]').first().click(); await p.waitForSelector('.eqp-fo [data-eqp-trace]'); await p.waitForTimeout(300);
  const seul = await lignes(), [d0, f0] = seul.split('–').map(x => H(+x.slice(0, 2), +x.slice(3)));
  verifie('un service seul : une ligne, pas de « retirer » sous la ligne, « Retirer du shift » au pied', seul.split(' + ').length === 1 && await p.locator('[data-eqp-ligne-retirer]').count() === 0 && await p.locator('[data-eqp-suppr]').count() === 1, seul);
  await glisser(f0, f0 - 60);
  await p.locator('[data-eqp-poignee="de"]').focus(); await p.keyboard.press('ArrowRight'); await p.waitForTimeout(200);
  const hm = m => String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0'), change = hm(d0 + 15) + '–' + hm(f0 - 60);
  verifie('un bord tiré, l’autre au clavier', await lignes() === change, await lignes());
  ecrits.length = 0; await enregistre();
  verifie('un PATCH', ecrits.length === 1 && ecrits[0].startsWith('PATCH'), ecrits);
  // 8. « Ajouter un service » : la personne choisie arrive avec ses services de ce jour.
  await p.click('[data-eqp-ajouter]'); await p.waitForSelector('.eqp-fo [data-eqp-ed-emp]');
  await p.selectOption('[data-eqp-ed-date]', '2026-11-20'); await p.selectOption('[data-eqp-ed-emp]', '201'); await p.waitForTimeout(300);
  verifie('« Ajouter un service » : son service de ce jour est une ligne de la fenêtre', (await lignes()).split(' + ').includes(change), await lignes());
  await p.click('.eqp-fo-x'); await p.waitForTimeout(300);
  // 9. La matrice : un créneau s'applique à la ligne active, l'autre ligne reste.
  await p.click('[data-eqp-options]'); await p.waitForSelector('[data-eqp-opt="matrice"]'); await p.click('[data-eqp-opt="matrice"]'); await p.waitForTimeout(1200); await p.click('[data-eqp-options-fermer]'); await p.waitForTimeout(500);
  await ouvrir(0);
  const nCartes = await p.locator('[data-eqp-cren]').count();
  if (nCartes) { const avant = await lignes(); await p.locator('[data-eqp-cren]').first().click(); await p.waitForTimeout(300);
    verifie('la matrice : un créneau choisi devient la ligne, la carte est cochée', await p.locator('[data-eqp-cren].on').count() === 1 && (await lignes()).split(' + ').length === avant.split(' + ').length, [avant, await lignes()]); }
  else { verifie('la matrice : les cartes des créneaux sont là', false, nCartes); }
  await p.click('.eqp-fo-x'); await p.waitForTimeout(300);
  // 10. Au jour : une ligne tracée sur la ligne d'une personne au repos ouvre la fenêtre sur ces heures.
  await p.click('[data-eqp-vue="jour"]'); await p.waitForSelector('[data-eqp-tl]'); await p.waitForTimeout(1200);
  const tl = await p.evaluate(() => { const L = [...document.querySelectorAll('.eqp-l.repos [data-eqp-tl]')]; const n = L[0]; if (!n) { return null; } const r = n.getBoundingClientRect(); return { x: r.left, y: r.top + r.height / 2, w: r.width }; });
  if (tl) { await p.mouse.move(tl.x + tl.w * 0.3, tl.y); await p.mouse.down(); await p.mouse.move(tl.x + tl.w * 0.4, tl.y, { steps: 5 }); await p.mouse.move(tl.x + tl.w * 0.5, tl.y, { steps: 5 }); await p.mouse.up(); await p.waitForSelector('.eqp-fo [data-eqp-trace]'); await p.waitForTimeout(300);
    const j = await lignes(); await glisser(H(18), H(19), 20);
    verifie('au jour : la ligne tracée ouvre la fenêtre ; une autre ligne s’y ajoute (elle n’est pas « proposée »)', j.split(' + ').length === 1 && (await lignes()).split(' + ').length === 2, [j, await lignes()]); }
  else { verifie('au jour : une personne au repos', false, tl); }
  console.log(err.length ? 'ERREURS DE PAGE : ' + err.join(' | ') : 'sans erreur de page');
  await b.close(); process.exit(ko || err.length ? 1 : 0);
})();
