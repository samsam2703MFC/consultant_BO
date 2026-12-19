/* Accès du dashboard magasin, les écrans codés (18/12/2026) : la vraie page de connexion, le vrai dashboard et le vrai
 * cockpit (site assemblé servi en local), l'API doublée ici — aucune lecture en ligne, aucune écriture. Les données sont
 * FICTIVES (magasins, numéros, minutes) ; elles ont la forme de ce que rendent les vraies routes
 * (consultant/src/acces_usage.php, shared/src/acces_magasin.php).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> <site>/router.php &
 *   node docs/maquettes/acces-dashboard-magasin/capturer-code.cjs [http://127.0.0.1:8099/]
 * Captures : code-1-connexion-telephone-pin.png, code-2-connexion-code-sms.png, code-3-consultant-dans-un-magasin.png,
 * code-4-pilotage-usage.png, code-5-pilotage-donnees.png, code-6-pilotage-detail-magasin.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
// Les applications des magasins (18/12/2026) : la liste du serveur lui-même (shared/src/acces.php, ACCES_APPLICATIONS).
const APPS = JSON.parse(require('child_process').execFileSync('php', ['-r', 'require "' + path.join(__dirname, '../../../shared/src/acces.php') + '"; echo json_encode(ACCES_APPLICATIONS);']).toString());
const OUT = __dirname, BASE = process.argv[2] || 'http://127.0.0.1:8099/';

/* --- les données fictives ------------------------------------------------------------------------------------------ */
const MAGS = [['3', 'Halle'], ['4', 'Gosselies'], ['5', 'Sombreffe'], ['7', 'Waterloo']];
const auj = new Date();
const ymd = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
const jours = n => { const l = []; for (let i = n - 1; i >= 0; i--) { const d = new Date(auj); d.setDate(d.getDate() - i); l.push(ymd(d)); } return l; };
const hier = (() => { const d = new Date(auj); d.setDate(d.getDate() - 1); return ymd(d); })();
const PROFIL = { 3: [34, 41, 28, 0, 37, 45, 22], 4: [12, 8, 0, 15, 9, 6, 11], 5: [0, 0, 4, 0, 0, 0, 0], 7: [26, 31, 19, 24, 0, 18, 27] };
const PAGES = { 3: [['accueil', 96], ['equipe', 61], ['commandes', 38], ['caisse', 21], ['tresorerie', 12]], 4: [['accueil', 34], ['production', 18], ['commandes', 9]],
  5: [['accueil', 4]], 7: [['accueil', 58], ['equipe', 42], ['achats', 25], ['factures', 20]] };
function usage(n){
  const J = jours(n);
  return { jours: J, periode: n, refusSansMagasin: 2, applications: APPS, appareils: ['/tablette', '/caisse', '/planogramme', '/production', '/pwa', '/uploads', '/formation/sop/photo'],
    reglage: { exigee: true, effectif: true, fermeture: true, mode: 'ouvert' },
    magasins: MAGS.map(([id, nom]) => {
      const p = PROFIL[id], minutes = {};
      J.forEach((j, i) => { const v = p[(i + (n - 7) * 3) % 7] * (n > 7 ? 1 : 1); if (v) { minutes[j] = v; } });
      const total = Object.values(minutes).reduce((s, x) => s + x, 0);
      return { id, nom, minutes, total, moyenne: Math.round(total / n), joursActifs: Object.keys(minutes).length,
        pages: PAGES[id].map(([page, m]) => ({ page, minutes: Math.round(m * n / 7) })),
        derniere: id === '5' ? null : (id === '4' ? hier + ' 18:42:00' : ymd(auj) + ' 08:1' + id + ':00'), ouvertes: id === '3' ? 2 : (id === '7' ? 1 : 0), refus: id === '4' ? 3 : 0 };
    }) };
}
const DONNEES = { champs: [['email', 'E-mail'], ['tel', 'Téléphone'], ['adresse', 'Adresse'], ['tva', 'TVA'], ['iban', 'IBAN']].map(([cle, libelle]) => ({ cle, libelle, groupe: 'Fiche TF Buddy' }))
  .concat([{ cle: 'smsGsm', libelle: 'GSM des alertes', groupe: 'Paramètres › Alertes SMS' }]),
  magasins: [
    { id: '3', nom: 'Halle', lu: true, champs: { email: true, tel: true, adresse: true, tva: true, iban: true, smsGsm: true }, remplis: 6, sur: 6 },
    { id: '4', nom: 'Gosselies', lu: true, champs: { email: true, tel: false, adresse: true, tva: true, iban: false, smsGsm: false }, remplis: 3, sur: 6 },
    { id: '5', nom: 'Sombreffe', lu: false, champs: { email: null, tel: null, adresse: null, tva: null, iban: null, smsGsm: true }, remplis: 1, sur: 6 },
    { id: '7', nom: 'Waterloo', lu: true, champs: { email: true, tel: true, adresse: true, tva: true, iban: true, smsGsm: false }, remplis: 5, sur: 6 }] };
const plus24 = s => { const d = new Date(s.replace(' ', 'T')); d.setDate(d.getDate() + 1); return ymd(d) + ' ' + s.slice(11); };
const cx = (le, nom, tel, appareil, resultat, extra) => Object.assign({ id: Math.floor(Math.random() * 1e5), le, nom, tel, appareil, resultat, motif: null, expire: plus24(le), derniere: le, fermeLe: null, fermePar: null, active: false }, extra || {});
const DETAIL = { shop: '3', nom: 'Halle', periode: 7, pages: PAGES[3].map(([page, m]) => ({ page, minutes: m })),
  connexions: [
    cx(ymd(auj) + ' 08:13:00', 'Marie D.', '+32 •• •• 12', 'iPad · Safari', 'ok', { active: true }),
    cx(ymd(auj) + ' 07:52:00', 'Thomas V.', '+32 •• •• 48', 'Windows · Chrome', 'ok', { active: true }),
    cx(hier + ' 21:04:00', '', '+32 •• •• 07', 'Android · Chrome', 'refuse', { motif: 'code SMS incorrect' }),
    cx(hier + ' 08:02:00', 'Marie D.', '+32 •• •• 12', 'iPad · Safari', 'ok', { fermeLe: hier + ' 19:30:00', fermePar: 'déconnexion' }),
    cx(hier.slice(0, 8) + String(+hier.slice(8, 10) - 1).padStart(2, '0') + ' 07:58:00', 'Marie D.', '+32 •• •• 12', 'iPad · Safari', 'ok')] };
const STORES = MAGS.map(([id, nom]) => ({ id: +id, nom, status: 'ouvert' }));

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1600, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  const p = await ctx.newPage(); const err = [];
  p.on('pageerror', e => err.push(e.message));
  let moi = { mode: 'console', connecte: false, magasinExige: true };
  await p.route('**/api/cockpit/**', r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, ''), m = r.request().method();
    if (pa === '/acces/magasin/telephone' && m === 'POST') { return r.fulfill({ json: { etape: 'sms', challenge: 'banc' } }); }
    if (m !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (pa === '/acces/moi') { return r.fulfill({ json: moi }); }
    if (pa === '/acces/config') { return r.fulfill({ json: { motDePasse: true, magasins: [], console: '' } }); }
    if (pa === '/auth/status') { return r.fulfill({ json: { setup: true, authed: true } }); }
    if (pa === '/stores') { return r.fulfill({ json: STORES }); }
    if (pa === '/franchises/acces-usage') { return r.fulfill({ json: usage(+(u.searchParams.get('jours') || 7)) }); }
    if (pa === '/franchises/acces-usage/donnees') { return r.fulfill({ json: DONNEES }); }
    if (pa === '/franchises/acces-usage/magasin') { return r.fulfill({ json: DETAIL }); }
    // Les pages à lien (suivi, audit) au banc : un lien fictif, refusé comme le serait un vrai lien inconnu.
    if (pa.startsWith('/suivi/franchise') || pa.startsWith('/audits/')) { return r.fulfill({ status: 403, json: { error: 'lien' } }); }
    return r.fulfill({ json: {} });
  });
  const shot = async (nom, plein) => {
    await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(500);
    await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom);
  };

  // 1 et 2. La page de connexion, volet Magasin (on y arrive depuis le dashboard : ?retour=).
  await p.setViewportSize({ width: 1200, height: 900 });
  await p.goto(BASE + 'connexion/?retour=' + encodeURIComponent(BASE + 'dashboard/?shop=3'), { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('form[data-form="magasin"]', { timeout: 30000 });
  await p.fill('#cx-mtel', '470 12 34 12'); await p.fill('#cx-pin', '1234');
  await shot('code-1-connexion-telephone-pin');
  await p.click('form[data-form="magasin"] button[type="submit"], form[data-form="magasin"] .cx-btn');
  await p.waitForSelector('form[data-form="mcode"]', { timeout: 10000 });
  await shot('code-2-connexion-code-sms');

  // 3. Le dashboard d'un magasin, vu par le siège connecté : la barre du consultant.
  moi = { mode: 'console', connecte: true, role: 'siege', siege: true, nom: 'Sam', source: 'connexion', shops: null, magasinExige: true };
  await p.setViewportSize({ width: 1600, height: 1000 });
  await p.goto(BASE + 'dashboard/?shop=3', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.amc-barre', { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForTimeout(2500);
  await shot('code-3-consultant-dans-un-magasin');

  // 4, 5, 6. Le Pilotage › Franchisés › Accès & usage.
  await p.goto(BASE + '#/franchises/acces-usage', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('[data-screen="acces-usage"] .acu-usage', { timeout: 60000 });
  await shot('code-4-pilotage-usage');
  await p.evaluate(() => { const o = [...document.querySelectorAll('.acu-onglets button')].find(e => /Données/.test(e.textContent)); o.click(); });
  await p.waitForSelector('.acu-donnees', { timeout: 10000 });
  await shot('code-5-pilotage-donnees');
  await p.evaluate(() => { const o = [...document.querySelectorAll('.acu-onglets button')].find(e => /Usage/.test(e.textContent)); o.click(); });
  await p.waitForSelector('.acu-usage');
  await p.evaluate(() => { const o = [...document.querySelectorAll('.acu-usage .acu-lien')].find(e => e.textContent.trim() === 'Halle'); o.click(); });
  await p.waitForSelector('.acu-tiroir .acu-cx', { timeout: 10000 });
  await shot('code-6-pilotage-detail-magasin');
  // 30 jours : le tableau sans colonne par jour.
  await p.evaluate(() => { document.querySelector('.acu-tiroir-haut .acu-lien').click(); });
  await p.evaluate(() => { const o = [...document.querySelectorAll('.acu-seg button')].find(e => /30/.test(e.textContent)); o.click(); });
  await p.waitForTimeout(800);
  await shot('code-7-pilotage-usage-30-jours');
  // 8. Les applications des magasins (18/12/2026), sous les tableaux.
  await p.evaluate(() => { const o = [...document.querySelectorAll('.acu-seg button')].find(e => /7/.test(e.textContent)); o.click(); });
  await p.waitForSelector('.acu-apps', { timeout: 10000 });
  await p.evaluate(() => document.querySelector('.acu-h').scrollIntoView());
  await shot('code-8-pilotage-applications');

  // 9. La garde des pages à lien et du catalogue (18/12/2026) : où va chaque page, sans session, quand c'est exigé.
  const va = async (adresse, m) => {
    moi = Object.assign({ mode: 'ouvert', connecte: true, role: 'siege', siege: true, nom: 'Banc', source: 'ouvert', shops: null, magasinExige: true, tablette: false }, m);
    await p.goto(BASE + adresse, { waitUntil: 'domcontentloaded' });
    await p.waitForTimeout(1500);
    return /\/connexion\/\?retour=/.test(p.url());
  };
  const garde = [
    ['suivi exigé → connexion', await va('suivi/?shop=3&jeton=fictif', {}) === true],
    ['audit exigé → connexion', await va('audit/?d=1&jeton=fictif', {}) === true],
    ['catalogue exigé → connexion', await va('formation/catalogue/', {}) === true],
    ['catalogue exigé, tablette du poste → reste', await va('formation/catalogue/', { tablette: true }) === false],
    ['suivi pas exigé → reste', await va('suivi/?shop=3&jeton=fictif', { magasinExige: false }) === false],
    ['suivi, session d’un autre magasin → reste, ?shop inchangé', await va('suivi/?shop=4&jeton=fictif', { role: 'franchise', siege: false, source: 'magasin', shops: ['3'] }) === false && /shop=4/.test(p.url())]];
  garde.forEach(([q, v]) => console.log(v ? '✓' : '✗', q));
  if (garde.some(([, v]) => !v)) { err.push('garde'); }
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
