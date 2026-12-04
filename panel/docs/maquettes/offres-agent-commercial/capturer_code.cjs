/* Le Spécialiste vente de Troop dans Vendre › Offres — les captures du code (04/12/2026), au banc de l'agent : le vrai écran,
 * le vrai serveur de la boîte et du poste, une base de TEST, une boîte locale (banc_agent_commun.php). Données FICTIVES.
 * Les gestes sont faits pour de vrai : la réponse préparée part (au SMTP local, dans le fil de l'e-mail du client), la
 * conversion s'ouvre avec le jour et l'heure de l'offre ; puis « Appelé » et le mode. Chaque résultat est contrôlé.
 *   php panel/docs/maquettes/offres-agent-commercial/semer_agent.php
 *   PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8402 panel/docs/maquettes/offres-agent-commercial/banc_agent.php &
 *   BANC_PASS=… BANC_PUITS=/dossier/des/eml/du/smtp node panel/docs/maquettes/offres-agent-commercial/capturer_code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), path = require('path'), OUT = __dirname, B = process.env.BANC || 'http://127.0.0.1:8402';
const PUITS = process.env.BANC_PUITS || '', MDP = process.env.BANC_PASS || '';
let ko = 0;
const verifie = (nom, ok, d) => { if (!ok) { ko++; } console.log((ok ? '  ok  ' : '  KO  ') + nom + (!ok && d ? ' — ' + d : '')); };
const emls = () => PUITS ? fs.readdirSync(PUITS).filter(f => f.endsWith('.eml')).map(f => path.join(PUITS, f)) : [];
/** Le texte d'un e-mail : ses en-têtes, et ses parties en base64 décodées. */
const texteEml = brut => brut.split(/\r?\n\r?\n/).map((x, i, L) => /Content-Transfer-Encoding:\s*base64/i.test(L[i - 1] || '') ? Buffer.from(x.replace(/\s+/g, ''), 'base64').toString('utf8') : x).join('\n\n');

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-server=direct://', '--proxy-bypass-list=*', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const neuf = () => b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  const ctx = await neuf();
  verifie('la boîte s’ouvre sur cet appareil', (await ctx.request.post(B + '/api/cockpit/dashboard/boite/ouvrir', { data: { shop: '3', motDePasse: MDP } })).ok());
  await ctx.request.get(B + '/banc/agent-horloge');
  const p = await ctx.newPage(), err = [];
  p.on('pageerror', e => err.push(e.message)); p.on('console', m => { if (m.type() === 'error') { err.push(m.text()); } });
  const photo = async nom => { await p.waitForTimeout(350); await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); };
  const auDetail = () => p.evaluate(() => window.scrollTo(0, document.querySelector('#of-detail').getBoundingClientRect().top + scrollY - 16));
  const ouvrir = async id => { await p.click(`tr[data-ofsel="${id}"]`); await p.waitForSelector('#of-ag-suivi'); await p.waitForTimeout(250); };

  await p.goto(B + '/banc/');
  await p.waitForSelector('.of-ag-chif');
  const suivi = async id => (await p.textContent(`tr[data-ofsel="${id}"] .c-sv`)).replace(/\s+/g, ' ').trim();
  verifie('Suivi : 416 accepte, 415 à envoyer, 414 relance lundi, 412 relance mardi, 411 à appeler',
    (await suivi(416)).startsWith('accepte · réponse prête') && (await suivi(415)).startsWith('à envoyer') && (await suivi(414)).startsWith('relance lun. 07/12')
    && (await suivi(412)).startsWith('relance mar. 08/12') && (await suivi(411)).startsWith('à appeler'), [416, 415, 414, 412, 411].join(','));
  await photo('code-1-offres');

  await ouvrir(416); await auDetail();
  verifie('le fil de 416 : l’e-mail avec le PDF, le SMS, la réponse du client à 08:12', /offre envoyée avec le PDF[\s\S]*SMS[\s\S]*04\/12 08:12\s*réponse/.test(await p.textContent('.of-ag-fil')));
  await photo('code-2-detail');
  await p.click('button:has-text("Ouvrir l’e-mail dans la boîte")');
  const aller = await p.evaluate(() => window.__aller.slice(-1)[0]);
  verifie('« Ouvrir l’e-mail dans la boîte » : la boîte, sur l’e-mail du client', aller && aller[0] === 'boite' && aller[1].repondre.dossier === 'INBOX' && aller[1].repondre.uid > 0, JSON.stringify(aller));
  await p.click('[data-ofagmod]'); await p.waitForSelector('[data-ofagtxt]');
  await p.fill('[data-ofagtxt]', (await p.inputValue('[data-ofagtxt]')).replace('Bonne journée,', 'Au plaisir de vous servir,'));
  await p.$eval('[data-ofagtxt]', t => { t.setSelectionRange(0, 0); t.scrollTop = 0; });
  await auDetail(); await photo('code-3-modifier');
  const avant = emls().length;
  await p.click('[data-ofagenvoyer][data-conv="1"]');
  await p.waitForSelector('.of-panneau #of-conv-quand');
  await p.waitForTimeout(400);
  const e = emls().sort((x, y) => fs.statSync(x).mtimeMs - fs.statSync(y).mtimeMs), eml = e.length ? fs.readFileSync(e[e.length - 1], 'utf8') : '';
  verifie('« Envoyer et convertir en commande » : la réponse modifiée part au client, dans le fil de son e-mail', !PUITS || (e.length === avant + 1 && /In-Reply-To:/i.test(eml)
    && eml.includes('secretariat@exemple.be') && texteEml(eml).includes('Au plaisir de vous servir')), PUITS ? e.length + ' / ' + avant : 'BANC_PUITS absent');
  verifie('… puis la conversion s’ouvre, le jour et l’heure de l’offre remplis (jeudi 10/12, 12:00)', (await p.inputValue('#of-conv-quand')) === '2026-12-10T12:00', await p.inputValue('#of-conv-quand'));
  verifie('… et rien n’est converti : le geste reste au magasin', (await suivi(416)).length > 0 && (await p.textContent('#of-detail .of-eyebrow')).includes('en cours'));
  await p.evaluate(() => window.scrollTo(0, document.querySelector('.of-panneau').getBoundingClientRect().top + scrollY - 260));
  await photo('code-4-convertir');

  await p.click('[data-ofannuler]');
  await ouvrir(415); await auDetail();
  verifie('415 : l’offre prête à partir, e-mail et SMS', (await p.textContent('.of-ag-rep h3')).includes('L’offre est prête à partir · e-mail et SMS'));
  await photo('code-5-a-envoyer');
  await ouvrir(411); await auDetail();
  verifie('411 : à appeler, avec le numéro', /\+32\s?470/.test(await p.textContent('.of-ag-rep')));
  await photo('code-6-appeler');

  await p.evaluate(() => window.scrollTo(0, 0));
  await p.click('[data-ofagreg]'); await p.waitForSelector('.of-ag-fen');
  verifie('Réglages : trois modes, cinq moments', (await p.$$('.of-ag-modes input')).length === 3 && (await p.$$('.of-ag-regt tbody tr')).length === 5);
  await photo('code-7-reglages');
  await p.click('[data-ofagregx]');

  // Les gestes, sans capture : « Appelé », le mode.
  await ouvrir(411);
  await p.click('[data-ofagappele]'); await p.waitForFunction(() => !document.querySelector('[data-ofagappele]'));
  await p.waitForTimeout(500);
  verifie('« Appelé » : 411 n’est plus à appeler', !(await suivi(411)).startsWith('à appeler'), await suivi(411));
  await p.selectOption('#of-ag-mode', '2'); await p.waitForTimeout(700);
  verifie('le mode passe à « Relance seul » ; les relances prévues partiront seules', (await p.inputValue('#of-ag-mode')) === '2');
  await p.selectOption('#of-ag-mode', '1'); await p.waitForTimeout(700);
  verifie('… et revient à « Prépare, vous validez »', (await p.inputValue('#of-ag-mode')) === '1');

  // Une autre session : la boîte n'est pas ouverte sur cet appareil.
  const ctx2 = await neuf(), p2 = await ctx2.newPage();
  p2.on('pageerror', e => err.push(e.message));
  await p2.goto(B + '/banc/'); await p2.waitForSelector('.of-ag--porte');
  verifie('boîte fermée : la bande le dit, sans colonne Suivi', (await p2.textContent('.of-ag--porte')).includes('ouvrez-la') && !(await p2.$('.c-sv')));
  await p2.waitForTimeout(350); await p2.screenshot({ path: path.join(OUT, 'code-8-fermee.png'), clip: { x: 0, y: 0, width: 1440, height: 520 } }); console.log('✓ code-8-fermee');

  verifie('aucune erreur de page', err.length === 0, err.join(' | '));
  console.log(ko ? ko + ' KO' : 'tout est vérifié');
  await b.close();
  process.exit(ko ? 1 : 0);
})();
