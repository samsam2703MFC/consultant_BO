// La page du lien en néerlandais (18/12/2026, Sam : « traduire la page du lien en néerlandais »). Le site assemblé servi en
// local, l'API simulée (rien n'est lu en ligne, rien n'est écrit) : le serveur rend la langue du magasin (nl) et ses textes
// traduits (jour, domaines, statuts, photos) ; la page traduit les siens.
//   nl-1-en-cours.png     la visio en cours : le formulaire du helpdesk en haut, les sujets (bureau, 1180 px) ;
//   nl-2-avant.png        avant la visio : « Naar de videoconferentie », les participants, les photos à envoyer (ouvertes) ;
//   nl-3-verslag.png      après : het verslag, les actions (dont une du franchiseur) ;
//   nl-4-telefoon.png     la visio en cours au téléphone (390 px) ;
//   nl-5-fr.png           « FR » choisi : la page relue en français (?l=fr), le choix gardé.
// Les gestes vérifiés : la page part de la langue donnée par le serveur ; une demande envoyée porte « l » ; « FR » relit avec
// ?l=fr et le garde (localStorage) ; les refus de la page sont traduits. Sont des EXEMPLES : Halle, Loic V., Franchisé A,
// les sujets, les dates. Code 1 si une vérification échoue.
//   node consultant/docs/maquettes/visio-sujets/capturer-nl.cjs
const { chromium } = require('playwright');
const { spawn, execFileSync } = require('child_process');
const path = require('path'), fs = require('fs'), os = require('os');
const ICI = __dirname, DEPOT = path.resolve(ICI, '../../../..');
const PORT = +(process.env.FILM_PORT || 8098);
const URL0 = 'http://127.0.0.1:' + PORT;
const LIEN = URL0 + '/reunion/?j=0123456789abcdef0123456789abcdef';

let ko = 0;
const verifie = (nom, cond, detail) => { console.log((cond ? '  ok  ' : '  KO  ') + nom + (!cond && detail ? ' — ' + detail : '')); if (!cond) { ko++; } };
const json = (r, x, st) => r.fulfill({ status: st || 200, contentType: 'application/json', body: JSON.stringify(x) });

async function serveur() {
  const site = fs.mkdtempSync(path.join(os.tmpdir(), 'vio-nl-'));
  execFileSync('php', [path.join(DEPOT, 'shared/bin/assembler_public.php'), site], { stdio: 'ignore' });
  const php = spawn('php', ['-S', '127.0.0.1:' + PORT, '-t', site], { stdio: 'ignore' });
  for (let i = 0; i < 40; i++) { try { const r = await fetch(URL0 + '/reunion/index.html'); if (r.ok) { return php; } } catch (e) { /* pas encore */ } await new Promise(r => setTimeout(r, 250)); }
  php.kill(); throw new Error('serveur local muet sur ' + PORT);
}

/* ——— Ce que le serveur rend, par langue (vioJour, VIO_DOMAINES_NL, VIO_STATUTS_NL, suTypeNom, libelle_nl) ——— */
const DOM = {
  fr: { strategy: 'Stratégie', product: 'Produit', operational_activities: 'Activités opérationnelles', sales: 'Ventes', app_development: 'Application', social_media: 'Réseaux sociaux' },
  nl: { strategy: 'Strategie', product: 'Product', operational_activities: 'Operationele activiteiten', sales: 'Verkoop', app_development: 'Applicatie', social_media: 'Sociale media' },
};
const STA = { fr: { NEW: 'Nouvelle', IN_PROGRESS: 'En cours', RESOLVED: 'Résolue' }, nl: { NEW: 'Nieuw', IN_PROGRESS: 'In behandeling', RESOLVED: 'Opgelost' } };
function reunion(l, etat) {
  const fr = l === 'fr';
  const sujets = [
    { id: 101, ref: 'CASE-20261212-4C1D0', domaine: 'product', titre: 'De kerststronken komen beschadigd aan', description: 'Twee van de zes stronken gebroken bij de levering van dinsdag.',
      statut: 'IN_PROGRESS', reponse: '', reponseLe: null, echeance: '2026-12-20', cree: '2026-12-12', ajoutPar: null, arrive: null, par: null },
    { id: 102, ref: 'CASE-20261215-2B9A4', domaine: 'operational_activities', titre: 'De drankenkoelkast loopt op tot 9 °C', description: 'Vooral in de namiddag.',
      statut: 'RESOLVED', reponse: 'De technicus komt maandag langs; zet de koelkast intussen op stand 4.', reponseLe: '2026-12-17', echeance: null, cree: '2026-12-15', ajoutPar: null, arrive: null, par: null },
    { id: 103, ref: 'CASE-20261218-7E3F2', domaine: 'sales', titre: 'Galettes bestellen voor januari', description: '',
      statut: 'NEW', reponse: '', reponseLe: null, echeance: null, cree: '2026-12-18', ajoutPar: null, arrive: '14:22', par: 'Manager A' },
  ].map(s => Object.assign(s, { domaineNom: DOM[l][s.domaine], statutNom: STA[l][s.statut] }));
  const enCours = etat === 'encours', apres = etat === 'apres';
  return {
    langue: l,
    visite: { le: '2026-12-18', jour: fr ? 'vendredi 18 décembre' : 'vrijdag 18 december', heure: '14:00', fin: '15:00', duree: 60, type: fr ? 'Régulière' : 'Regulier bezoek',
      lien: 'https://meet.example.test/abc-defg', consultant: 'Loic V.', magasin: 'Halle', enCours, terminee: apres, crEnvoyeLe: apres ? '2026-12-18 15:10:00' : null },
    moi: { nom: 'Franchisé A', role: 'franchise' },   // le formulaire montré pour sa traduction : en ligne, il n’est qu’au consultant (18/12/2026)
    participants: [{ nom: 'Franchisé A', moi: true }, { nom: 'Manager A' }, { nom: 'Loic V.' }],
    sujets: apres || enCours ? sujets : sujets.slice(0, 2), domaines: DOM[l], formulaire: !apres, lu: '2026-12-18T14:21:00+01:00', erreur: null,
    photos: apres ? [] : [{ ref: 'frigo', libelle: fr ? 'Le frigo boissons, thermomètre visible' : 'De drankenkoelkast, thermometer zichtbaar', recue: true },
      { ref: 'buches', libelle: fr ? 'La vitrine des bûches' : 'De vitrine met kerststronken', recue: false }],
    actions: apres ? [
      { id: 41, numero: 'PA-41', titre: 'De levering van de stronken nakijken met de leverancier', pour: 'franchiseur', qui: 'Loic V.', priorite: 'P0', echeance: '2026-12-20', etat: 'afaire' },
      { id: 42, numero: 'PA-42', titre: 'De temperatuur van de koelkast elke ochtend noteren', pour: 'franchise', qui: fr ? 'Le franchisé' : 'De franchisenemer', priorite: 'P1', echeance: '2026-12-25', etat: 'afaire' },
      { id: 43, numero: 'PA-43', titre: 'Galettes bestellen voor de eerste week van januari', pour: 'franchise', qui: 'Manager A', priorite: 'P2', echeance: null, etat: 'fait' },
    ] : undefined,
  };
}

(async () => {
  let php = null;
  try { await fetch(URL0 + '/reunion/index.html'); } catch (e) { php = await serveur(); }
  // Un navigateur réglé en français : la page doit pourtant parler la langue que le serveur donne (celle du magasin).
  const b = await chromium.launch({ args: ['--no-proxy-server', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const cap = (p, nom, plein) => p.screenshot({ path: path.join(ICI, nom + '.png'), fullPage: plein !== false });

  async function page(etat, vue) {
    const ctx = await b.newContext(Object.assign({ viewport: { width: 1180, height: 900 }, deviceScaleFactor: 2, serviceWorkers: 'block', locale: 'fr-BE' }, vue || {}));
    const lus = [], ecrits = [];
    await ctx.route('**/api/cockpit/**', r => {
      const u = new URL(r.request().url()); const p = u.pathname.replace(/^.*\/api\/cockpit/, '');
      if (r.request().method() === 'GET' && p === '/visio/reunion') { const l = u.searchParams.get('l') || 'nl'; lus.push(u.searchParams.get('l')); return json(r, reunion(l, etat)); }
      if (r.request().method() === 'POST' && p === '/visio/reunion/demande') { ecrits.push(r.request().postDataJSON()); return json(r, { ok: true, id: 104, ref: 'CASE-20261218-9A0B1' }); }
      return json(r, { error: 'simulé' }, 404);
    });
    const p = await ctx.newPage(); const err = []; p.on('pageerror', e => err.push(e.message));
    await p.goto(LIEN);
    await p.waitForSelector('.rv-hd h1', { timeout: 15000 });
    return { ctx, p, lus, ecrits, err };
  }

  /* ——— 1. En cours, au bureau ——— */
  {
    const { ctx, p, lus, ecrits, err } = await page('encours');
    const t = await p.textContent('body');
    verifie('nl : la langue du serveur, sans choix (pas de ?l=)', lus[0] === null && await p.getAttribute('html', 'lang') === 'nl');
    verifie('nl : titre, bande « bezig », formulaire', t.includes('Videoconferentie · Halle') && t.includes('De videoconferentie is bezig') && t.includes('Een vraag aan het kantoor') && t.includes('Naar het kantoor sturen'));
    verifie('nl : les sujets (domaine, statut, réponse du bureau)', t.includes('Operationele activiteiten') && t.includes('In behandeling') && t.includes('Antwoord van het kantoor') && t.includes('binnengekomen om 14:22'));
    verifie('nl : aucun reste du français à l’écran', !/\b(visio|demande|sujet|réponse|envoyer|participants?)\b/i.test(t.replace(/CASE-[\w-]+/g, '')), t.match(/\b(visio|demande|sujet|réponse|envoyer|participants?)\b/i));
    await cap(p, 'nl-1-en-cours');
    await p.click('#rv-envoyer');
    verifie('nl : un refus de la page traduit', (await p.textContent('.rv-msg')).includes('Kies het onderwerp van de vraag.'));
    await p.click('[data-dom="sales"]');
    await p.fill('#rv-titre', 'Hoeveel galettes voor januari?');
    await p.fill('#rv-desc', 'Hoeveel voorzien we de eerste week?');
    await p.click('[data-passage="0"]');
    await p.click('#rv-envoyer');
    await p.waitForTimeout(600);
    verifie('nl : la demande porte « l » et ses champs', ecrits.length === 1 && ecrits[0].l === 'nl' && ecrits[0].domaine === 'sales', JSON.stringify(ecrits[0] || null));
    verifie('nl : la demande envoyée, dite en néerlandais', (await p.textContent('body')).includes('Naar het kantoor gestuurd · CASE-20261218-9A0B1'));
    verifie('nl : aucune erreur de script', err.length === 0, err.join(' | '));
    await ctx.close();
  }
  /* ——— 2. Avant la visio, les photos ouvertes ——— */
  {
    const { ctx, p, err } = await page('avant');
    await p.click('#rv-pv summary');
    const t = await p.textContent('body');
    verifie('nl : avant, le jour et le bouton', t.includes('Vrijdag 18 december · 14:00') && t.includes('Naar de videoconferentie ↗') && t.includes('Deelnemers: Franchisé A, Manager A, Loic V.'));
    verifie('nl : les photos à envoyer', t.includes('1 ontvangen op 2') && t.includes('De vitrine met kerststronken') && t.includes('Foto sturen'));
    await cap(p, 'nl-2-avant');
    verifie('nl : aucune erreur de script (avant)', err.length === 0, err.join(' | '));
    await ctx.close();
  }
  /* ——— 3. Après : het verslag ——— */
  {
    const { ctx, p, err } = await page('apres');
    const t = await p.textContent('body');
    verifie('nl : het verslag et ses actions', t.includes('Het verslag') && t.includes('Op 18/12 naar elke deelnemer verstuurd.') && t.includes('door de franchisegever · Loic V.') && t.includes('vóór 20/12') && t.includes('gedaan'));
    verifie('nl : plus de formulaire après la visio', await p.locator('#rv-envoyer').count() === 0);
    await cap(p, 'nl-3-verslag');
    verifie('nl : aucune erreur de script (après)', err.length === 0, err.join(' | '));
    await ctx.close();
  }
  /* ——— 4. Au téléphone ——— */
  {
    const { ctx, p } = await page('encours', { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true });
    const large = await p.evaluate(() => document.documentElement.scrollWidth);
    verifie('nl : au téléphone, rien ne déborde', large <= 390, large + ' px');
    await cap(p, 'nl-4-telefoon');
    await ctx.close();
  }
  /* ——— 5. « FR » : relu en français, gardé ——— */
  {
    const { ctx, p, lus } = await page('encours');
    await p.click('[data-lg="fr"]');
    await p.waitForFunction(() => document.querySelector('.rv-hd h1') && document.querySelector('.rv-hd h1').textContent.startsWith('Visio ·'));
    const t = await p.textContent('body');
    verifie('fr : relu avec ?l=fr', lus.includes('fr'));
    verifie('fr : la page et les textes du serveur en français', t.includes('La visio est en cours') && t.includes('Activités opérationnelles') && t.includes('Une demande au bureau') && await p.getAttribute('html', 'lang') === 'fr');
    await cap(p, 'nl-5-fr');
    await p.reload(); await p.waitForSelector('.rv-hd h1');
    verifie('fr : le choix gardé au rechargement', lus[lus.length - 1] === 'fr' && (await p.textContent('.rv-hd h1')).startsWith('Visio ·'));
    await ctx.close();
  }

  await b.close();
  if (php) { php.kill(); }
  console.log(ko ? ko + ' vérification(s) KO' : 'tout est ok');
  process.exit(ko ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
