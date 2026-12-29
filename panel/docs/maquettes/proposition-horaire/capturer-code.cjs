/* « Proposer un horaire », le VRAI écran codé : l'épreuve au navigateur, et les captures code-*.png (CAPTURES=1).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> <site>/router.php &
 *   CAPTURES=1 node panel/docs/maquettes/proposition-horaire/capturer-code.cjs
 * Fausse API des vidéos (« Magasin démo »), mais le vrai calcul (panel/tools/videos/horaire_demo.php). */
const { chromium } = require('playwright'); const path = require('path');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const MOCK = path.join(__dirname, '../../../tools/videos/mocks/20_equipe.js'), PHOTOS = !!process.env.CAPTURES;
let ok = 0, ko = 0; const verif = (t, v, vu) => { if (v) { ok++; } else { ko++; console.log('KO ', t, vu === undefined ? '' : '— vu : ' + JSON.stringify(vu)); } };
(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  /** Une page neuve sur Mon équipe › Planning, semaine du 30 novembre ; `regler(etat)` prépare la fausse API. */
  async function page(regler, vp) {
    const { ctx } = await nouveauContexte(b, { viewport: vp || { width: 1440, height: 1000 }, dsf: PHOTOS ? 2 : 1 }); ctx.setDefaultTimeout(8000);
    const S = require(MOCK).etat; S.options.proposition = true; if (regler) { regler(S); }
    const p = await ctx.newPage(); const err = []; p.on('pageerror', e => err.push(e.message)); p.erreurs = err; p.S = S; p.recus = []; p.on('request', r => { if (/\/dashboard\/equipe\//.test(r.url())) { p.recus.push(r.method() + ' ' + r.url().replace(/.*\/cockpit/, '')); } });
    await p.goto(`http://127.0.0.1:8099/dashboard/?shop=${DEMO.shop}&vue=equipe`); await p.addStyleTag({ content: '.tu-annonce,.db-maj{display:none!important}' });
    await p.waitForSelector('[data-eqp-onglet="planning"]'); await p.waitForTimeout(400); return p;
  }
  const photo = async (p, n, s) => { if (PHOTOS) { await p.waitForTimeout(300); await p.locator(s).first().screenshot({ path: path.join(__dirname, n + '.png') }); console.log('✓', n); } };
  const assistant = async p => { await p.evaluate(() => window.DashEquipe.proposer('2026-11-30')); await p.waitForSelector('.eqp-as-ho'); await p.waitForTimeout(200); };
  const txt = (p, s) => p.locator(s).first().innerText();
  const sans = async (p, t) => verif(t + ' : aucune erreur de script', !p.erreurs.length, p.erreurs);

  // 1. La fiche d'Emma : ses cases, un clic, enregistrer ; ce que l'app dit autrement.
  let p = await page(S => { S.souhaits = {}; });
  await p.getByText('Emma Garnier').first().click(); await p.waitForTimeout(300); await p.locator('[data-eqp-fiche]').first().click(); await p.click('[data-eqp-fp-onglet="horaire"]'); await p.waitForSelector('.eqp-ho-g');
  await photo(p, 'code-1-fiche-horaire', '.eqp-fp');
  verif('la fiche : 14 cases', await p.locator('[data-eqp-ho-case]').count() === 14);
  verif('rien à enregistrer au départ', await p.isDisabled('[data-eqp-ho-enr]'));
  await p.click('[data-eqp-ho-case="mat0"]'); verif('un clic : à éviter', await txt(p, '[data-eqp-ho-case="mat0"]') === 'à éviter' && !(await p.isDisabled('[data-eqp-ho-enr]')));
  await p.click('[data-eqp-ho-case="mat0"]'); await p.click('[data-eqp-ho-case="mat0"]'); verif('le tour des trois valeurs : plus rien à enregistrer', await txt(p, '[data-eqp-ho-case="mat0"]') === 'oui' && await p.isDisabled('[data-eqp-ho-enr]'));
  await p.fill('[data-eqp-ho="hMax"]', 'abc'); await p.click('[data-eqp-ho-enr]'); verif('un texte à la place des heures : refusé', /nombres/.test(await txt(p, '.eqp-fp .eqp-flash')));
  await p.fill('[data-eqp-ho="hMax"]', '22,5'); await p.selectOption('[data-eqp-ho="jamaisAvec"]', '208'); await p.click('[data-eqp-ho-enr]'); await p.waitForSelector('.eqp-fp .eqp-flash.ok');
  verif('gardé : 22,5 h, jamais avec Inès', p.S.souhaits[205] && p.S.souhaits[205].hMax === 22.5 && p.S.souhaits[205].jamaisAvec === 208, p.S.souhaits[205]);
  verif('relu tel quel', await p.inputValue('[data-eqp-ho="hMax"]') === '22,5'); await sans(p, 'la fiche'); await p.context().close();
  p = await page(S => { S.appVu = { 205: { mat: 'JOOOOOO', am: 'JJJJJOO' } }; });
  await p.getByText('Emma Garnier').first().click(); await p.waitForTimeout(300); await p.locator('[data-eqp-fiche]').first().click(); await p.click('[data-eqp-fp-onglet="horaire"]'); await p.waitForSelector('.eqp-ho-app');
  verif('l’app a changé : c’est dit', /lundi matin : libre/.test(await txt(p, '.eqp-ho-app')), await txt(p, '.eqp-ho-app')); await sans(p, 'l’app a changé'); await p.context().close();
  p = await page(S => { S.options.proposition = false; });
  await p.locator('[data-eqp-fiche]').first().click(); await p.waitForSelector('.eqp-fp-tabs'); verif('option éteinte : pas d’onglet Horaire', await p.locator('[data-eqp-fp-onglet="horaire"]').count() === 0); await p.context().close();

  // 2. L'assistant : la carte, l'horaire, un absent, un créneau donné à quelqu'un, jusqu'à la création.
  p = await page(); await p.click('[data-eqp-onglet="planning"]'); for (let i = 0; i < 2; i++) { await p.click('[data-eqp-pas="7"]'); await p.waitForTimeout(400); }
  await p.evaluate(() => document.querySelector('[data-eqp-assistant]').click()); await p.waitForSelector('.eqp-as-choix'); await photo(p, 'code-2-partir-de-quoi', '.eqp-as');
  verif('la carte est la première, choisie', /Proposer un horaire/.test(await txt(p, '.eqp-as-c.on')) && await p.locator('.eqp-as-c').first().getAttribute('data-eqp-as-base') === 'proposition');
  await p.click('[data-eqp-as-suite]'); await p.waitForSelector('.eqp-as-ho'); await photo(p, 'code-3-horaire-propose', '.eqp-as');
  verif('dix personnes, la ligne « Personne », trois totaux', await p.locator('.eqp-as-ho .eqp-as-p').count() === 14, await p.locator('.eqp-as-ho .eqp-as-p').count());
  verif('le créneau vide dit pourquoi', /Mercredi 12:45–19:15, comptoir : personne\..*Inès ne peut pas être seul·e/s.test(await txt(p, '.eqp-as-tr')), await txt(p, '.eqp-as-tr'));
  const avant = await txt(p, '.eqp-as-pied .res');
  await p.click('[data-eqp-as-choisir]'); const choix = await p.locator('[data-eqp-as-choisi] option').allInnerTexts(); await photo(p, 'code-3b-choisir', '.eqp-as'); verif('les choix disent ce qui coince', choix.length > 4 && choix.some(x => /Inès.*pas être seul/.test(x)) && !choix.some(x => /David/.test(x)), choix);
  await p.selectOption('[data-eqp-as-choisi]', '208'); verif('Inès choisie : un service de plus', /choisi·e par vous/.test(await txt(p, '.eqp-as-tr')) && await txt(p, '.eqp-as-pied .res') !== avant && await p.locator('.eqp-as-ho .nm b.ko').count() === 0);
  await p.click('[data-eqp-as-dechoisir]'); verif('retirée : comme avant', await txt(p, '.eqp-as-pied .res') === avant); await p.click('[data-eqp-as-choisir]'); await p.selectOption('[data-eqp-as-choisi]', '208');
  await p.route('**/semaine/proposer*absents*', async r => { await new Promise(f => setTimeout(f, 500)); await r.fallback(); });
  const n0 = p.recus.length; await p.click('[data-eqp-as-etat="a"][data-emp="205"]'); verif('l’horaire se refait : on attend', await p.isDisabled('[data-eqp-as-suite]')); await p.waitForFunction(() => !document.querySelector('.eqp-as-ho[aria-busy]'));
  verif('l’horaire se refait sans Emma', p.recus.slice(n0).some(x => /semaine\/proposer.*absents=205/.test(x)), p.recus.slice(n0)); await photo(p, 'code-3c-absente', '.eqp-as');
  verif('Emma absente payée : ses services restent, barrés', await p.locator('.eqp-as-p.abs .eqp-as-sem span i').count() > 0 && /d’absence payée/.test(await txt(p, '.eqp-as-pied .res')), await txt(p, '.eqp-as-pied .res'));
  await p.selectOption('[data-eqp-as-motif="205"]', { index: 0 });
  await p.click('[data-eqp-as-etat="c"][data-emp="205"]'); await p.waitForTimeout(150); verif('de retour : l’horaire d’avant', await p.locator('.eqp-as-p.abs').count() === 0);
  await p.click('[data-eqp-as-suite]'); await p.waitForSelector('.eqp-as-msg'); await p.click('[data-eqp-as-suite]'); await p.waitForSelector('.eqp-as-verif'); await photo(p, 'code-4-verifier', '.eqp-as');
  verif('rien au panel avant la fin', !p.recus.some(x => /^POST/.test(x))); await p.click('[data-eqp-as-creer]'); await p.waitForSelector('.eqp-as', { state: 'detached' });
  verif('créé', p.recus.some(x => /^POST .*semaine\/creer/.test(x))); await sans(p, 'l’assistant');
  // La semaine maintenant remplie : rien de plus à proposer, l'assistant le dit et part d'autre chose.
  await p.evaluate(() => window.DashEquipe.proposer('2026-11-30')); await p.waitForSelector('.eqp-as-choix, .eqp-as-ho'); await p.waitForTimeout(400); await photo(p, 'code-5-deja-remplie', '.eqp-as'); await sans(p, 'la semaine remplie');
  const t5 = await txt(p, '.eqp-as-main'); verif('la semaine remplie ne se repropose pas en entier', !/2\d services · 1\d\d/.test(t5), t5.slice(0, 600)); await p.context().close();

  // 3. Aucune fiche remplie : personne n'est mis seul au comptoir, et c'est dit.
  p = await page(S => { S.sansSouhaits = true; }); await assistant(p).catch(() => {}); await photo(p, 'code-6-fiches-vides', '.eqp-as');
  verif('aucune fiche : dit', /ne disent rien/.test(await txt(p, '.eqp-as-main')), (await txt(p, '.eqp-as-main')).slice(0, 400)); await sans(p, 'aucune fiche'); await p.context().close();
  // 4. Le téléphone : rien ne dépasse.
  p = await page(null, { width: 390, height: 844 }); await assistant(p); const l = await p.evaluate(() => { const m = document.querySelector('.eqp-as-main'); return [m.scrollWidth, m.clientWidth]; }); verif('au téléphone, rien ne dépasse', l[0] <= l[1] + 1, l); await photo(p, 'code-7-telephone', '.eqp-as'); await sans(p, 'le téléphone');
  await b.close(); console.log(ok + ' ok, ' + ko + ' KO'); process.exit(ko ? 1 : 0);
})().catch(e => { console.log('ARRÊT', e.message.slice(0, 700)); process.exit(1); });
