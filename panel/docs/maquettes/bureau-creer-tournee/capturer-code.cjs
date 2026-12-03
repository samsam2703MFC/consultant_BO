/* « Créer une tournée » codé (03/12/2026) : le vrai écran au banc de Vendre › Clients (TF Buddy simulé, données
 * fictives, magasin 3), du bouton sous « Livré par » à la tournée choisie. À comparer aux captures de la maquette.
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/bureau-creer-tournee/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), os = require('os');
const OUT = __dirname;

(async () => {
  const b = await pw.chromium.launch({ args: ['--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8', LANGUAGE: 'fr_BE' }) });
  const err = [];
  const p = await b.newPage({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  p.on('pageerror', e => err.push(e.message));
  p.on('console', m => { if (m.type() === 'error') { err.push(m.text()); } });
  await p.goto('http://127.0.0.1:8099/banc/?onglet=bur', { waitUntil: 'networkidle' });
  await p.evaluate(() => document.fonts.ready);
  await p.click('[data-act="w-ouvrir"]'); await p.waitForSelector('.pcl-stepper');
  await p.selectOption('select[data-f="id_company_client"]', '801'); await p.fill('input[data-f="name"]', 'Horizon · Jumet'); await p.fill('input[data-f="tax_number"]', 'BE0789114256');
  await p.click('[data-act="w-suivant"]'); await p.fill('input[data-f="contact_name"]', 'Office manager'); await p.fill('input[data-f="contact_email"]', 'accueil@horizon.be');
  await p.click('[data-act="w-suivant"]');
  await p.fill('input[data-ou="s0"][data-f="name"]', 'Zoning, salle 2'); await p.fill('input[data-ou="s0"][data-f="address"]', 'Rue de la Station 14');
  await p.waitForSelector('[data-act="geo-place"]'); await p.click('[data-act="geo-place"] >> nth=0');
  await p.waitForTimeout(500); await p.click('.pcl-tir-nom');
  const tiroir = async nom => { await p.waitForTimeout(250); await p.locator('.pcl-tir-ass').screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); };
  const fen = async (nom, plein) => { await p.waitForTimeout(250); if (plein) { await p.screenshot({ path: path.join(OUT, nom + '.png') }); } else { await p.locator('.pcl-fen .confirm__box').screenshot({ path: path.join(OUT, nom + '.png') }); } console.log('✓', nom); };
  const erreur = () => p.evaluate(() => { const e = document.querySelector('.pcl-fen .error'); return e ? e.textContent : null; });

  // 1. Le bouton sous « Livré par ».
  await tiroir('code-1-bouton');

  // 2. Étape 1 : la tournée. Sans nom, « Suivant » le demande.
  await p.click('[data-act="t-ouvrir"]'); await p.waitForSelector('.pcl-st4');
  await p.waitForFunction(() => { const i = document.querySelector('#pcl-c-m-depot_address'); return i && i.value; });
  await p.fill('#pcl-c-m-name', 'Midi · Jumet – Gosselies'); await p.fill('#pcl-c-m-short_name', 'MJG'); await p.fill('#pcl-c-m-start_time', '11:15');
  await p.fill('#pcl-c-m-vehicle', 'Camionnette 1'); await p.click('.pcl-fen-tete h3');
  await fen('code-2-tournee-1-la-tournee', true);
  await p.fill('#pcl-c-m-name', ''); await p.click('[data-act="t-suivant"]'); console.log('  sans nom :', await erreur());
  await p.fill('#pcl-c-m-name', 'Midi · Jumet – Gosselies');

  // 3. Étape 2 : les jours du bureau, le lundi complété puis recopié ; une fermeture.
  await p.click('[data-act="t-suivant"]'); await p.waitForSelector('.pcl-thor');
  await p.fill('#pcl-t-1-de', '12:00'); await p.fill('#pcl-t-1-a', '12:30'); await p.fill('#pcl-t-1-lim', '16:00'); await p.fill('#pcl-t-1-cap', '25');
  await p.click('[data-act="t-recopier"]');
  await p.click('[data-act="t-ferm-plus"]'); await p.fill('#pcl-tf-0-date', '2026-12-25'); await p.fill('#pcl-tf-0-reason', 'Noël');
  await fen('code-2-tournee-2-jours-horaires');

  // 4. Étape 3 : les codes postaux proposés par TF Buddy, les limites et les coûts.
  await p.click('[data-act="t-suivant"]'); await p.waitForSelector('#pcl-c-m-postcodes');
  await p.click('#pcl-c-m-postcodes'); await p.keyboard.press('End'); await p.keyboard.type(', 604');
  await p.waitForSelector('[data-act="t-cp"]');
  await p.fill('#pcl-c-m-max_orders', '40'); await p.fill('#pcl-c-m-max_offices', '12'); await p.fill('#pcl-c-m-base_cost', '5,00'); await p.fill('#pcl-c-m-cost_per_km', '0,50');
  await fen('code-2-tournee-3-zone-couts');
  await p.click('[data-act="t-cp"] >> nth=0');
  console.log('  codes :', await p.inputValue('#pcl-c-m-postcodes'));

  // 5. Étape 4 : l'arrêt du bureau, un point sans tournée ajouté, l'aperçu calculé.
  await p.click('[data-act="t-suivant"]'); await p.waitForSelector('.pcl-t-ap');
  await p.selectOption('#pcl-c-m-point', '6'); await p.click('[data-act="t-point"]');
  await p.waitForFunction(() => document.querySelectorAll('.pcl-t-arrets tr').length === 2 && document.querySelector('.pcl-t-ap'));
  await fen('code-2-tournee-4-itineraire');

  // 6. Créée : choisie dans « Livré par ».
  await p.click('[data-act="t-creer"]'); await p.waitForSelector('.pcl-fen', { state: 'detached' });
  console.log('  Livré par :', await p.evaluate(() => { const s = document.querySelector('select[data-ou="s0"][data-f="route_id"]'); return s.value + ' · ' + s.selectedOptions[0].textContent; }));
  await tiroir('code-3-choisie');

  const envoi = JSON.parse(fs.readFileSync(path.join(os.tmpdir(), 'banc-tournee.json'), 'utf8'));
  console.log('  envoyé à TF Buddy :', envoi.map(([r, c]) => r + ' ' + JSON.stringify(c)).join('\n    '));
  console.log('  aperçu :', fs.readFileSync(path.join(os.tmpdir(), 'banc-tournee-apercu.json'), 'utf8').replace(/\s+/g, ' ').slice(0, 600));
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
