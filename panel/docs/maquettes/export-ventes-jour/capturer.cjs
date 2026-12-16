/* Paramètres › Mails et automatisations : avant / après (16/12/2026, l'export des ventes du jour). Le vrai dashboard
 * (site assemblé servi en local) ; la boîte et ses automatisations sont des réponses FICTIVES posées ici (rien n'est lu
 * ni écrit en ligne). L'« après » pose sur la page d'aujourd'hui ce que le code ajoutera.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/export-ventes-jour/capturer.cjs avant|apres|excel|planche|code
 * code : l'écran codé (automatisations.js), la route /dashboard/boite/export-ventes répondue ici (FICTIVE) → code-automatisations.png.
 * excel : la planche des onglets (excel.html, faite par planche_excel.py depuis le vrai fichier d'exemple). */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, QUOI = process.argv[2] || 'avant';
const BOITE = 'gosselies@atelierby.be';
const AUTOS = {
  magasin: 'L’Atelier By Gosselies', boite: BOITE, horloge: '2026-12-16T06:00:00', sms: 'twilio',
  equipe: [{ id: 1, nom: 'Lina K.', adresse: 'lina.k@exemple.be' }, { id: 2, nom: 'Tom V.', adresse: 'tom.v@exemple.be' }],
  rappel: {
    reglage: { actif: true, canal: 'les2', heure: '17:00', recent: true, objet: 'Votre commande de demain, {heure} · {magasin}',
      corps: 'Bonjour {prenom},\n\nVotre commande vous attend demain, {jour}, à partir de {heure}.\n{paiement}\n\nUn changement ? Répondez simplement à cet e-mail.\n\nÀ demain,\n{magasin}',
      sms: '{magasin} : votre commande vous attend demain, {jour}, à {heure}. {paiement}' },
    heures: ['14:00', '20:00'], smsMax: 320,
    variables: { '{prenom}': 'le prénom du client', '{jour}': 'le jour du retrait', '{heure}': 'l’heure du retrait', '{paiement}': 'réglée, ou ce qui reste à payer', '{magasin}': 'le nom du magasin' },
    demain: { lu: true, lib: 'jeudi 17 décembre', commandes: [
      { id: 2087, heure: '08:30', client: 'Camille D.', total: 46.8, paye: false, webshop: false, canaux: { email: true, sms: true }, etat: 'prevu' },
      { id: 2091, heure: '11:00', client: 'Marc L.', total: 112.5, paye: true, webshop: true, canaux: { email: true, sms: false }, etat: 'prevu' }] },
    journal: [{ le: '2026-12-15 17:00:12', canal: 'email', commande: 2079, erreur: null }, { le: '2026-12-15 17:00:13', canal: 'sms', commande: 2079, erreur: null }],
  },
};
const R = JSON.parse(require('fs').readFileSync(path.join(OUT, 'resume.json'), 'utf8'));
const EXPORT = { shop: 3, boite: BOITE, magasin: 'L’Atelier By Gosselies',
  reglage: { actif: true, heure: '06:00', format: 'xlsx', destinataires: [{ nom: 'Moi', adresse: 'franchise@exemple.be' }, { nom: 'Mon associé', adresse: 'associe@exemple.be' }] },
  heures: ['05:00', '06:00', '07:00', '08:00'], formats: { xlsx: 'Excel', xlsx_csv: 'Excel + CSV des lignes' },
  onglets: ['Résumé', 'Tickets', 'Lignes', 'Par vendeuse', 'Par heure', 'Par produit', 'Par client', 'Mouvements de caisse'], destMax: 10,
  apercu: { jour: '2026-12-15', lib: 'mardi 15 décembre', lu: true, vide: false, motif: null, objet: 'Vos ventes du mardi 15 décembre · L’Atelier By Gosselies', fichier: R.fichier,
    chiffres: { ca: R.ca, evolution: R.evolution, j7: 'mardi 8', tickets: R.tickets, panier: R.panier, heureForte: R.heureForte + ':00 – ' + (+R.heureForte + 1) + ':00', z: R.ca, ecart: 0, rapproche: true,
      zPhrase: 'Rapproché du rapport de caisse du jour.' } },
  journal: [{ le: '2026-12-16 06:00:04', jour: '2026-12-15', objet: 'Vos ventes du mardi 15 décembre', a: '2 adresses', erreur: null },
    { le: '2026-12-15 06:00:05', jour: '2026-12-14', objet: 'Vos ventes du lundi 14 décembre', a: '2 adresses', erreur: null },
    { le: '2026-12-14 06:00:03', jour: '2026-12-13', objet: 'aucune vente le dimanche 13 décembre', a: '2 adresses', erreur: null }] };
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: QUOI === 'planche' ? 1 : 2, locale: 'fr-BE' });
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (pa === '/acces/moi') { return r.fulfill({ json: { mode: 'ouvert', connecte: true, role: 'siege', nom: 'Banc', shops: null, source: 'ouvert', cockpit: '/', fermeture: false, siege: true, compte: null } }); }
    if (pa === '/dashboard/boite') { return r.fulfill({ json: { reliee: true, ouverte: true, adresse: BOITE } }); }
    if (pa === '/dashboard/boite/automatisations') { return r.fulfill({ json: AUTOS }); }
    if (pa === '/dashboard/boite/export-ventes') { return r.fulfill({ json: EXPORT }); }
    return r.fulfill({ json: {} });
  });
  const p = await ctx.newPage();
  if (QUOI === 'planche') {
    await p.setViewportSize({ width: 2300, height: 1000 });
    await p.goto('file://' + path.join(OUT, 'planche.html')); await p.waitForTimeout(500);
    await p.screenshot({ path: path.join(OUT, '0-planche-avant-apres.png'), fullPage: true });
    console.log('✓ 0-planche-avant-apres.png'); await b.close(); return;
  }
  if (QUOI === 'excel') {
    await p.setViewportSize({ width: 1700, height: 1000 });
    await p.goto('file://' + path.join(OUT, 'excel.html')); await p.waitForTimeout(300);
    await p.screenshot({ path: path.join(OUT, 'apres-excel-onglets.png'), fullPage: true });
    console.log('✓ apres-excel-onglets.png'); await b.close(); return;
  }
  await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=mails', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.au .au-liste', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(400);
  if (QUOI === 'apres') {
    await p.addStyleTag({ path: path.join(OUT, 'apres.css') });
    await p.evaluate(r => { window.EXP = r; }, JSON.parse(require('fs').readFileSync(path.join(OUT, 'resume.json'), 'utf8')));
    await p.addScriptTag({ path: path.join(OUT, 'apres.js') });
    await p.waitForTimeout(300);
  }
  if (QUOI === 'code') { await p.waitForSelector('.au .ex', { timeout: 30000 }); await p.waitForTimeout(300); }
  const zone = await p.$('.au');
  await zone.screenshot({ path: path.join(OUT, QUOI + '-automatisations.png') });
  console.log('✓', QUOI + '-automatisations.png');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
