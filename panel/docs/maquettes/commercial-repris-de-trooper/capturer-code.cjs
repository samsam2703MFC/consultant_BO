/* « Vos demandes de bureaux », LE CODE (12/12/2026) : le vrai tableau de bord du dépôt (site assemblé), Livraison › Bureaux,
 * magasin 4 (Halle). Les lectures (GET) partent à la production, en lecture seule, toute écriture est refusée ; les routes
 * /dashboard/bureaux-demandes* ne sont pas encore en ligne : leur réponse est un jeu FICTIF (route interceptée), de même
 * qu'une demande du formulaire ajoutée à /dashboard/bureaux-dev (pour son tiroir existant). Aucune personne réelle.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8131 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/commercial-repris-de-trooper/capturer-code.cjs [bureaux|offres]
 *
 * Vendre › Offres, « Avant d'envoyer » et le plafond de remise (12/12/2026) : le même site, sur le port 8132
 *   php -S 127.0.0.1:8132 -t <site> <site>/router.php &
 * Les offres, leurs accords, le catalogue (coûts) et les clients sont un jeu FICTIF (routes interceptées) ; la demande d'accord
 * à la main est une route interceptée aussi, dont le corps envoyé est relevé. Captures : code-offre-formulaire.png, code-offre-attente.png.
 *
 * Portail Commercial › Accords de remise, la décision du siège et le plafond du réseau (12/12/2026) : le même site, sur le port 8133
 *   php -S 127.0.0.1:8133 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/commercial-repris-de-trooper/capturer-code.cjs accords
 * La session du siège (/acces/moi), la configuration du portail, les alertes et les accords sont un jeu FICTIF (routes interceptées,
 * le serveur jouant la décision en mémoire) ; tout le reste en GET part à la production, en lecture seule. Aucun POST ni PUT n'y
 * part jamais. Capture : code-accords-siege.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const BASE = 'http://127.0.0.1:8131', BASE_OFFRES = 'http://127.0.0.1:8132', BASE_ACC = 'http://127.0.0.1:8133', OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit';
const URL_PAGE = BASE + '/dashboard/?shop=4&vue=bureaux&date=2026-12-12';
let ko = 0;
const verifie = (nom, ok, d) => { if (!ok) { ko++; } console.log((ok ? '  ok  ' : '  KO  ') + nom + (!ok && d ? ' : ' + d : '')); };

const L = (source, id, entreprise, cp, statut, recu, etape, texte, retard, extra) => Object.assign({ source, id, shopId: '4', entreprise, cp, statut, recu, traite: null, etape, sous: { texte, retard: !!retard }, retard: !!retard }, extra || {});
const META = { magasin: 'Atelier by - Halle', etat: 'envoye', motif: '', envoye: null, vu: null, contacte: null, connecte: null, lien: 'https://erp.example.test/leads/{id}' };
const LISTE = {
  shop: '4', lu: '2026-12-12 11:30:00', comptes: { a_traiter: 2, retard: 1, en_cours: 3, en_ligne: 1 },
  phrase: 'Lumen Consulting attend depuis 26 h : un appel aujourd’hui.',
  groupes: {
    a_traiter: [
      L('meta', 101, 'Lumen Consulting', '1500', '', '2026-12-11 09:20:00', 1, 'pas vue depuis 26 h', true, Object.assign({}, META, { lien: 'https://erp.example.test/leads/101' })),
      L('questionnaire', 9001, 'Cabinet Delvaux', '1501', 'a_valider', '2026-12-12 09:40:00', 1, 'à valider', false)],
    en_cours: [
      L('questionnaire', 9002, 'Ekonom SPRL', '1650', 'cree', '2026-12-05 10:00:00', 3, 'pas encore en ligne', false),
      L('meta', 102, 'Groupe Santé Senne', '1500', 'contacte', '2026-12-09 15:00:00', 2, 'contactée le 09/12', false, Object.assign({}, META, { lien: null })),
      L('meta', 103, 'Atelier Vercauteren', '1500', 'contacte', '2026-12-10 11:15:00', 2, 'contactée le 10/12', false, Object.assign({}, META, { lien: null }))],
    en_ligne: [L('meta', 104, 'Studio Brique', '1500', 'bureau_cree', '2026-11-21 08:00:00', 4, 'depuis le 28/11', false, Object.assign({}, META, { lien: null }))] } };
const DETAIL = { lead: Object.assign({}, LISTE.groupes.a_traiter[0], { contact: 'Camille Exemple', email: 'camille@lumen.example.test', telephone: '+32 470 00 00 00', form: 'Lunch au bureau', campagne: 'Lunch au bureau', annonce: 'Annonce 1', sms: null, smsRelances: 0,
  reponses: [{ question: 'Combien de personnes au bureau ?', reponse: '12' }, { question: 'Quels jours ?', reponse: 'mardi, jeudi' }] }) };
const DEMANDE_DEV = { id: 9001, source: 'questionnaire', statut: 'a_valider', le: '2026-12-12 09:40', bureau: 'Cabinet Delvaux', societe: 'Cabinet Delvaux', tva: 'BE0123456789', personne: 'Alex Exemple', fonction: 'Office manager',
  email: 'alex@delvaux.example.test', tel: '+32 470 11 11 11', adresse: 'Rue Exemple 1', cp: '1501', ville: 'Halle', personnes: 8, jours: [2, 4], remarque: '', d: {}, logo: false, compte: '', clientId: null, societeId: null, bon: null, erreurs: [], officeId: null, traite: null };

async function contexte(b, mode) {
  const ctx = await b.newContext({ locale: 'fr-BE', timezoneId: 'Europe/Brussels', viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2 });
  ctx.demandes = 0;
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (pa === '/dashboard/bureaux-demandes') { ctx.demandes++; return mode === 'erreur' ? r.fulfill({ status: 503, json: { error: 'Les demandes ne se lisent pas pour le moment.' } }) : r.fulfill({ json: LISTE }); }
    if (pa === '/dashboard/bureaux-demandes/meta/101') { return mode === 'lent' ? new Promise(() => {}) : r.fulfill({ json: DETAIL }); }
    if (pa.startsWith('/dashboard/bureaux-demandes/meta/')) { return r.fulfill({ status: 404, json: { error: 'introuvable' } }); }
    try {
      const res = await fetch(PROD + pa + u.search, { signal: AbortSignal.timeout(30000) });
      let corps = Buffer.from(await res.arrayBuffer());
      if (pa === '/dashboard/bureaux-dev' && mode === 'devko') { return r.fulfill({ status: 503, json: { error: 'capture : le questionnaire ne se lit pas' } }); }
      if (pa === '/dashboard/bureaux-dev' && res.ok) { const d = JSON.parse(corps.toString('utf8')); d.demandes = [DEMANDE_DEV].concat(d.demandes); corps = Buffer.from(JSON.stringify(d)); }
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: corps });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  return ctx;
}
const ouvrir = async (ctx, attendre, base) => {
  const p = await ctx.newPage(), err = [];
  p.on('pageerror', e => err.push(e.message));
  await p.goto(URL_PAGE);
  await p.waitForSelector(base || 'section.pcl-dev', { timeout: 60000 });
  const tard = await p.$('text=Plus tard'); if (tard) { await tard.click().catch(() => {}); }
  if (attendre) { await p.waitForSelector(attendre, { timeout: 15000 }).catch(() => {}); }
  await p.waitForTimeout(1500);
  return { p, err };
};
const N = t => t.replace(/\s+/g, ' ');   // l'espace insécable compte comme une espace pour la comparaison
const txt = (p, sel) => p.$$eval(sel, E => E.map(e => e.textContent.replace(/\s+/g, ' ').trim()));

const QUI = process.argv[2] || 'tout';
async function bureaux(b) {
  // --- le jeu fictif
  let ctx = await contexte(b, 'ok');
  let { p, err } = await ouvrir(ctx, 'section.pcl-dem');
  const bloc = await p.$('section.pcl-dem');
  verifie('le bloc « Vos demandes de bureaux » existe', !!bloc);
  if (bloc) {
    verifie('… au-dessus de « Bureaux en développement »', await p.evaluate(() => { const a = document.querySelector('section.pcl-dem'), c = document.querySelector('section.pcl-dev'); return !!(a.compareDocumentPosition(c) & Node.DOCUMENT_POSITION_FOLLOWING); }));
    const tete = await p.$eval('section.pcl-dem', e => e.textContent.replace(/\s+/g, ' '));
    verifie('le titre et la phrase d’en-tête', tete.includes('Vos demandes de bureaux') && tete.includes('Les publicités « Lunch au bureau » et le formulaire d’inscription, au même endroit.'));
    const ch = await txt(p, '.pcl-dem-k b');
    verifie('trois chiffres : 2, 3, 1', JSON.stringify(ch) === '["2","3","1"]', JSON.stringify(ch));
    const sous = await txt(p, '.pcl-dem-k small');
    verifie('« dont 1 pas vue depuis 26 h » sous le premier chiffre', N(sous[0]) === N('dont 1 pas vue depuis 26 h'), JSON.stringify(sous));
    verifie('sous le deuxième : contactées, bureau créé, en attente de la mise en ligne', sous[1] === 'contactées, bureau créé, en attente de la mise en ligne', JSON.stringify(sous));
    const lib = await txt(p, '.pcl-dem-k span');
    verifie('les trois libellés', JSON.stringify(lib) === '["à traiter","en cours","en ligne depuis 30 jours"]', JSON.stringify(lib));
    const troop = await p.$eval('.pcl-dem-troop', e => e.textContent.replace(/\s+/g, ' ').trim()).catch(() => '');
    verifie('la ligne Troop : kicker et phrase', troop === N('Troop · Spécialiste venteLumen Consulting attend depuis 26 h : un appel aujourd’hui.'), troop);
    const grp = await txt(p, '.pcl-dem-grp');
    verifie('trois groupes dans l’ordre', JSON.stringify(grp) === '["À traiter","En cours","En ligne depuis 30 jours"]', JSON.stringify(grp));
    const lignes = await p.$$eval('[data-bxd]', E => E.map(e => ({ k: e.dataset.bxd, t: e.textContent.replace(/\s+/g, ' ').trim(), pleins: e.querySelectorAll('.pcl-dem-pas i').length + '/' + e.querySelectorAll('.pcl-dem-pas i.f').length })));
    verifie('six lignes, data-bxd meta:/questionnaire:', JSON.stringify(lignes.map(x => x.k)) === '["meta:101","questionnaire:9001","questionnaire:9002","meta:102","meta:103","meta:104"]', JSON.stringify(lignes.map(x => x.k)));
    verifie('quatre traits par ligne, pleins : 1, 1, 3, 2, 2, 4', JSON.stringify(lignes.map(x => x.pleins)) === '["4/1","4/1","4/3","4/2","4/2","4/4"]', JSON.stringify(lignes.map(x => x.pleins)));
    verifie('les libellés d’étape', lignes[0].t.includes('Reçue') && lignes[2].t.includes('Bureau créé') && lignes[3].t.includes('Contactée') && lignes[5].t.includes('En ligne'), JSON.stringify(lignes.map(x => x.t)));
    verifie('la sous-ligne du serveur', N(lignes[0].t).includes(N('pas vue depuis 26 h')) && lignes[3].t.includes('contactée le 09/12'));
    verifie('la ligne en retard : trait de l’étape courante en --prize et texte --prize-ink', await p.evaluate(() => { const l = document.querySelector('[data-bxd="meta:101"]'); return l.querySelectorAll('.pcl-dem-pas i.r').length === 1 && !!l.querySelector('.pcl-dem-sous.att'); }));
    verifie('les boutons « Ouvrir » sont secondaires (pas de bouton principal)', await p.evaluate(() => { const B = [...document.querySelectorAll('section.pcl-dem button')]; return B.length >= 6 && !B.some(x => x.classList.contains('btn--primary')); }));
    verifie('aucun tiret cadratin affiché', !(await p.$eval('section.pcl-dem', e => e.textContent)).includes('—'));
    await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(300);
    await p.locator('section.pcl-dem').screenshot({ path: path.join(OUT, 'code-bureaux.png') });
    // « Ouvrir » d'un lead
    await p.click('[data-bxd="meta:101"] [data-act="bxd-ouvrir"]');
    await p.waitForSelector('.pcl-tir', { timeout: 10000 }).catch(() => {});
    await p.waitForTimeout(800);
    const tir = await p.$eval('.pcl-tir', e => e.textContent.replace(/\s+/g, ' ')).catch(() => '');
    verifie('un lead : le tiroir montre l’entreprise, le contact, l’e-mail, le code postal et les réponses', ['Lumen Consulting', 'Camille Exemple', 'camille@lumen.example.test', '1500', 'Combien de personnes au bureau ?', 'mardi, jeudi'].every(s => tir.includes(s)), tir.slice(0, 300));
    verifie('… le téléphone est un lien tel:', !!(await p.$('.pcl-tir a[href^="tel:"]')));
    verifie('… l’e-mail est un lien mailto:', !!(await p.$('.pcl-tir a[href^="mailto:"]')));
    const erp = await p.$('.pcl-tir a[target="_blank"]');
    verifie('… « Ouvrir dans l’ERP » s’ouvre dans un nouvel onglet', !!erp && /Ouvrir dans l’ERP/.test(await erp.textContent()) && /^https:\/\/erp\.example\.test\/leads\/101$/.test(await erp.getAttribute('href')));
    await p.screenshot({ path: path.join(OUT, 'code-bureaux-tiroir.png') });
    await p.click('.pcl-tir [data-act="bxd-fermer"]');
    await p.waitForTimeout(300);
    verifie('« Fermer » ferme le tiroir', !(await p.$('.pcl-tir')));
    // « Ouvrir » d'une demande du formulaire
    await p.click('[data-bxd="questionnaire:9001"] [data-act="bxd-ouvrir"]');
    await p.waitForSelector('.pcl-tir', { timeout: 10000 }).catch(() => {});
    const tq = await p.$eval('.pcl-tir', e => e.textContent.replace(/\s+/g, ' ')).catch(() => '');
    verifie('une demande du formulaire : le tiroir existant (Valider : créer le bureau)', tq.includes('Cabinet Delvaux') && tq.includes('Valider : créer le bureau dans TF Buddy'), tq.slice(0, 200));
    await p.click('.pcl-tir [data-act="dev-fermer"]');
    // un lead qui ne se lit pas : 404
    await p.evaluate(() => { const l = document.querySelector('[data-bxd="meta:102"] [data-act="bxd-ouvrir"]'); l.click(); });
    await p.waitForTimeout(800);
    const t404 = await p.$eval('.pcl-tir', e => e.textContent.replace(/\s+/g, ' ')).catch(() => '');
    verifie('un lead introuvable : le message dans le tiroir', t404.includes('introuvable'), t404.slice(0, 200));
    verifie('… avec l’espace insécable avant « : »', await p.$eval('.pcl-tir', e => e.textContent.includes('introuvable\u00A0: elle')).catch(() => false));
    await p.click('.pcl-tir [data-act="bxd-fermer"]');
    // une seule lecture par rendu de la page ; « relire » la renouvelle
    const avant = ctx.demandes;
    await p.click('.pcl-tir-voile').catch(() => {});
    verifie('une seule lecture des demandes jusque-là', avant === 1, 'lectures : ' + avant);
    verifie('aucun bloc d’erreur sans panne', !(await p.$('.pcl-dem-err')));
  }
  verifie('sans erreur de page', err.length === 0, err.join(' | '));
  await ctx.close();

  // --- les demandes ne se lisent pas : le reste de la page reste
  ctx = await contexte(b, 'erreur');
  ({ p, err } = await ouvrir(ctx, '.pcl-dem-err'));
  const e = await p.$eval('.pcl-dem-err', x => x.textContent.replace(/\s+/g, ' ').trim()).catch(() => '');
  verifie('lecture en échec : « Les demandes ne se lisent pas : … »', N(e).includes(N('Les demandes ne se lisent pas : Les demandes ne se lisent pas pour le moment.')), e);
  verifie('… « Bureaux en développement » s’affiche toujours', !!(await p.$('section.pcl-dev')));
  verifie('… sans erreur de page', err.length === 0, err.join(' | '));
  await ctx.close();

  // --- le questionnaire ne se lit pas : « Ouvrir » d'une demande du formulaire le dit, sans rester muet
  ctx = await contexte(b, 'devko');
  ({ p, err } = await ouvrir(ctx, '[data-bxd="questionnaire:9001"]', 'section.pcl-dem'));
  await p.click('[data-bxd="questionnaire:9001"] [data-act="bxd-ouvrir"]');
  await p.waitForSelector('.pcl-tir', { timeout: 5000 }).catch(() => {});
  const tko = await p.$eval('.pcl-tir', e => e.textContent.replace(/\s+/g, ' ')).catch(() => '');
  verifie('questionnaire illisible : « Ouvrir » dit « Le questionnaire ne se lit pas pour le moment. »', tko.includes('Le questionnaire ne se lit pas pour le moment.'), tko.slice(0, 200));
  verifie('… le tiroir se ferme', await p.click('.pcl-tir [data-act="dev-fermer"]').then(() => p.waitForTimeout(300)).then(async () => !(await p.$('.pcl-tir'))).catch(() => false));
  verifie('… sans erreur de page', err.length === 0, err.join(' | '));
  await ctx.close();
}

/* --- Vendre › Offres ------------------------------------------------------------------------------------------------ */
const PRODUITS = { shop: '4', produits: [
  { id: 1, nom: 'Plateau sandwichs, 12 pièces', prixTtc: 38, tva: 6, cout: 20, source: 'magasin' },
  { id: 2, nom: 'Mini viennoiseries, 24 pièces', prixTtc: 29.5, tva: 6, cout: 14, source: 'magasin' },
  { id: 3, nom: 'Jus pressé, 1 l', prixTtc: 6.9, tva: 6, cout: 2.8, source: 'magasin' }], seuils: { ko: 1.67, att: 2.5, food: 40 } };
const CLIENTS = { shop: '4', type: 'b2b', total: 1, trouves: 1, clients: [{ id: 11, nom: 'Lumen Consulting', soc: null, personne: null, tva: 'BE0712345678', ville: 'Halle', b2b: true, ailleurs: false, contact: '…@LUMEN.EXAMPLE.TEST' }] };
const LUMEN = { id: 11, nom: 'Lumen Consulting', b2b: true, contact: 'Camille Exemple', tva: 'BE0712345678', rue: 'Rue Exemple 1', cp: '1500', ville: 'Halle', email: 'camille@lumen.example.test', tel: '+32 470 00 00 00' };
const lg = (id, nom, qte, pu, type, val, rm) => { const brut = Math.round(qte * pu * 100) / 100, tot = Math.round((brut - rm) * 100) / 100; return { idProduit: id, nom, qte, pu, remiseType: type, remiseValeur: val, remiseMontant: rm, total: tot, totalNet: Math.round(tot / 1.06 * 100) / 100, tva: 6 }; };
const OF = (id, nom, client, lignes, accord, extra) => Object.assign({ id, nom, description: '', etat: 'cours', client, jour: '2027-01-15', heure: '12:00', retrait: true, livraison: { rue: '', cp: '', ville: '', frais: 0 }, conditions: '',
  cree: '2026-12-10 09:20:00', total: lignes.reduce((t, l) => t + l.total, 0), totalProduits: lignes.reduce((t, l) => t + l.total, 0), totalNet: lignes.reduce((t, l) => t + l.totalNet, 0), lignes, accord }, extra || {});
const ACC = (bloquee, etat, pct, accord) => ({ bloquee, etat, pct, accord });
const OFFRES = [
  OF(501, 'Séminaire Lumen 18/12', LUMEN, [lg(1, 'Plateau sandwichs, 12 pièces', 10, 38, 1, 10, 38), lg(2, 'Mini viennoiseries, 24 pièces', 5, 29.5, 1, 25, 36.88)],
    ACC(true, 'attente', 25, { etat: 'attente', pct: 25, motif: null, demande: '2026-12-11 09:20:00', decide: null })),
  OF(502, 'Petit-déjeuner Brique', LUMEN, [lg(2, 'Mini viennoiseries, 24 pièces', 8, 29.5, 1, 22, 51.92)],
    ACC(true, 'refuse', 22, { etat: 'refuse', pct: 22, motif: 'Remise trop forte pour ce volume : 20 % au plus.', demande: '2026-12-09 10:00:00', decide: '2026-12-10 08:30:00' })),
  OF(503, 'Lunch équipe Ekonom', LUMEN, [lg(3, 'Jus pressé, 1 l', 20, 6.9, 1, 20, 27.6)],
    ACC(false, 'accorde', 20, { etat: 'accorde', pct: 20, motif: null, demande: '2026-12-08 11:00:00', decide: '2026-12-08 15:10:00' })),
  OF(504, 'Café du lundi', LUMEN, [lg(3, 'Jus pressé, 1 l', 10, 6.9, 1, 5, 3.45)], ACC(false, 'dans_plafond', 5, null)),
  OF(505, 'Goûter Santé Senne', LUMEN, [lg(1, 'Plateau sandwichs, 12 pièces', 4, 38, 1, 30, 45.6)],
    ACC(true, 'a_demander', 30, { etat: 'accorde', pct: 18, motif: null, demande: '2026-12-01 11:00:00', decide: '2026-12-01 15:10:00' })),
  OF(506, 'Réception Vercauteren', LUMEN, [lg(2, 'Mini viennoiseries, 24 pièces', 6, 29.5, 1, 25, 44.28)], ACC(true, 'a_demander', 25, null))];
const listeOffres = mode => {
  const offres = mode === 'erreur' ? OFFRES.map(o => { const c = Object.assign({}, o); delete c.accord; return c; }) : OFFRES;
  const n = { cours: 6, conv: 0, arch: 0, tout: 6 };
  return Object.assign({ shop: '4', lu: '16:34', n, plafond: 15, offres }, mode === 'erreur' ? { erreurs: ['accords'] } : {});
};
async function contexteOffres(b, mode) {
  const ctx = await b.newContext({ locale: 'fr-BE', timezoneId: 'Europe/Brussels', viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2 });
  ctx.posts = [];
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, ''), m = r.request().method();
    if (m === 'POST' && pa === '/dashboard/offres-accord') {
      const corps = JSON.parse(r.request().postData() || '{}'); ctx.posts.push(corps);
      const id = corps.id || corps.offre;
      if (id === 505) { return r.fulfill({ status: 409, json: { error: 'Une demande d’accord attend déjà la décision du siège.' } }); }
      return r.fulfill({ json: { ok: true, id, accord: ACC(true, 'attente', 22, { etat: 'attente', pct: 22, motif: null, demande: '2026-12-12 11:42:00', decide: null }) } });
    }
    if (m !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (pa === '/exploitation/offres-client') { return r.fulfill({ json: listeOffres(mode) }); }
    if (pa === '/exploitation/promos-magasin/produits') { return r.fulfill({ json: PRODUITS }); }
    if (pa === '/exploitation/promos-magasin/clients') { return r.fulfill({ json: CLIENTS }); }
    if (pa === '/dashboard/boite/offres-suivi') { return r.fulfill({ status: 409, json: { error: 'capture : boîte non reliée', etat: 'non_reliee' } }); }
    try {
      const res = await fetch(PROD + pa + u.search, { signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  return ctx;
}
const ouvrirOffres = async ctx => {
  const p = await ctx.newPage(), err = [];
  p.on('pageerror', e => err.push(e.message));
  await p.goto(BASE_OFFRES + '/dashboard/?shop=4&vue=offres&date=2026-12-12');
  await p.waitForSelector('.of-res', { timeout: 60000 });
  const tard = await p.$('text=Plus tard'); if (tard) { await tard.click().catch(() => {}); }
  await p.waitForSelector('[data-ofsel]', { timeout: 15000 }).catch(() => {});
  await p.waitForTimeout(1200);
  return { p, err };
};
const champ = async (p, sel, v) => { await p.fill(sel, v); await p.press(sel, 'Tab'); await p.waitForTimeout(150); };

async function offres(b) {
  let ctx = await contexteOffres(b, 'ok'), { p, err } = await ouvrirOffres(ctx);
  // --- le formulaire : une ligne à 25 %
  await p.click('[data-ofnouvelle="1"]'); await p.waitForSelector('.of-f .of-lignes');
  await champ(p, '[data-off="nom"]', 'Séminaire Lumen 18/12');
  await p.click('[data-oftype="b2b"]'); await p.waitForSelector('[data-ofcli="11"]', { timeout: 5000 }).catch(() => {}); await p.click('[data-ofcli="11"]');
  await p.click('[data-ofajout="1"]'); await champ(p, '[data-ofl="0"][data-ofc="nom"]', 'Plateau sandwichs, 12 pièces'); await champ(p, '[data-ofl="0"][data-ofc="qte"]', '10'); await champ(p, '[data-ofl="0"][data-ofc="remiseValeur"]', '10');
  await p.click('[data-ofajout="1"]'); await champ(p, '[data-ofl="1"][data-ofc="nom"]', 'Mini viennoiseries, 24 pièces'); await champ(p, '[data-ofl="1"][data-ofc="qte"]', '5'); await champ(p, '[data-ofl="1"][data-ofc="remiseValeur"]', '25');
  await p.click('[data-ofajout="1"]'); await champ(p, '[data-ofl="2"][data-ofc="nom"]', 'Jus pressé, 1 l'); await champ(p, '[data-ofl="2"][data-ofc="qte"]', '10');
  verifie('formulaire : le nom de chaque produit se lit en entier dans son champ', await p.$$eval('.of-lignes [data-ofc="nom"]', E => E.length === 3 && E.every(e => e.scrollWidth <= e.clientWidth)),
    JSON.stringify(await p.$$eval('.of-lignes [data-ofc="nom"]', E => E.map(e => [e.value, e.scrollWidth, e.clientWidth]))));
  verifie('… la quantité et le prix aussi, et aucun en-tête de colonne ne déborde', await p.evaluate(() => [...document.querySelectorAll('.of-lignes [data-ofc="qte"], .of-lignes [data-ofc="pu"], .of-lignes thead th')].every(e => e.scrollWidth <= e.clientWidth)),
    JSON.stringify(await p.$$eval('.of-lignes [data-ofc="qte"], .of-lignes [data-ofc="pu"], .of-lignes thead th', E => E.map(e => [e.value || e.textContent, e.scrollWidth, e.clientWidth]))));
  const plaf = await txt(p, '.of-plaf');
  verifie('formulaire : « plafond 15 % : accord du siège » sous la remise de 25 % (une seule ligne)', plaf.length === 1 && plaf[0] === N('plafond 15 % : accord du siège'), JSON.stringify(plaf));
  verifie('… l’espace insécable avant « % » et avant « : »', await p.$eval('.of-plaf', e => e.textContent.includes('15\u00A0%\u00A0:') || (e.textContent.includes('15\u00A0%') && e.textContent.includes('\u00A0: '))).catch(() => false));
  verifie('… sous la ligne de Mini viennoiseries seulement', await p.evaluate(() => { const t = document.querySelector('.of-plaf'); return !!t && t.closest('tr').querySelector('[data-ofc="nom"]').value.startsWith('Mini'); }));
  const av = await p.$eval('.of-avant', e => e.textContent.replace(/\s+/g, ' ').trim()).catch(() => '');
  verifie('formulaire : le bloc « Avant d’envoyer »', av.startsWith('Avant d’envoyer'), av.slice(0, 80));
  verifie('… client complet (TVA et adresse)', N(av).includes('Client complet') && av.includes('BE0712345678'), av);
  verifie('… chaque produit a son coût', av.includes('Chaque produit a son coût') && av.includes('3 lignes'), av);
  verifie('… remise de 25 % sur Mini viennoiseries, au-dessus du plafond de 15 %', N(av).includes(N('Remise de 25 % sur Mini viennoiseries')) && N(av).includes(N('au-dessus du plafond de 15 %')), av);
  verifie('… « la demande d’accord part avec « Créer l’offre » »', av.includes('la demande d’accord part avec « Créer l’offre »'), av);
  verifie('… pas de bouton de demande dans le formulaire', !(await p.$('.of-avant [data-ofaccord]')));
  verifie('… marge de l’offre face à 40 % du réseau', /Marge de l’offre \d+,\d\s%/.test(N(av)) && N(av).includes(N('sous l’objectif de 40 %')), av);
  verifie('… pas de chiffre de « commandes »', !/commande/i.test(av), av);
  verifie('… aucun tiret cadratin', !av.includes('\u2014'));
  verifie('… la note : « L’offre se crée dans TF Buddy ; elle part… », espace insécable avant « ; »', await p.$eval('.of-av-note', e => e.textContent.includes('TF Buddy\u00A0; elle part')).catch(() => false));
  verifie('… un seul bouton principal dans le formulaire', await p.evaluate(() => document.querySelectorAll('.of-f .prim, .of-f .btn--primary').length === 1));
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(300);
  await p.locator('.of-f').screenshot({ path: path.join(OUT, 'code-offre-formulaire.png') });
  // la limite : 15 % ne dépasse pas ; en € / pièce, c'est le pourcentage de la ligne
  verifie('formulaire : la colonne Remise ne déborde pas sur Total TTC', await p.evaluate(() => { const tr = document.querySelectorAll('.of-lignes tbody tr')[1], c = [...tr.children]; return [...c[3].querySelectorAll('*')].every(e => e.getBoundingClientRect().right <= c[4].getBoundingClientRect().left + 0.5); }));
  verifie('formulaire : chaque point de « Avant d’envoyer » est sur la ligne de son texte', await p.evaluate(() => [...document.querySelectorAll('.of-avant li')].every(li => Math.abs(li.querySelector('.of-pt').getBoundingClientRect().top - li.querySelector('.of-av-l').getBoundingClientRect().top) < 12)));
  await champ(p, '[data-ofl="1"][data-ofc="remiseValeur"]', '15');
  verifie('formulaire : 15 % pile ne dépasse pas le plafond', (await p.$$('.of-plaf')).length === 0 && N(await p.$eval('.of-avant', e => e.textContent)).includes('dans le plafond'));
  verifie('… « la plus forte : 15 % », espace insécable avant « : »', await p.$eval('.of-avant', e => e.textContent.includes('la plus forte\u00A0: 15\u00A0%')));
  await champ(p, '[data-ofl="2"][data-ofc="remiseValeur"]', '1,5'); await p.selectOption('[data-ofl="2"][data-ofc="remiseType"]', '2'); await p.waitForTimeout(200);
  const plaf2 = await txt(p, '.of-plaf'), av2 = N(await p.$eval('.of-avant', e => e.textContent));
  verifie('formulaire : 1,50 € / pièce sur 6,90 € = 21,74 % : le plafond joue', plaf2.length === 1 && av2.includes(N('Remise de 21,74 % sur Jus pressé')), av2);
  await champ(p, '[data-ofl="2"][data-ofc="qte"]', '0');
  verifie('formulaire : une quantité nulle ne bloque jamais', (await p.$$('.of-plaf')).length === 0);

  // --- la fiche : en attente, refusée, accordée, à redemander
  await p.click('[data-ofannuler="1"]'); await p.waitForTimeout(300);
  const res = N(await p.$eval('.of-res', e => e.textContent));
  verifie('« À corriger » : attend l’accord du siège', res.includes('n° 501') && res.includes('attend l’accord du siège'), res);
  verifie('« À corriger » : accord refusé, et l’accord qui ne couvre plus', res.includes('n° 502') && res.includes('n° 505') && !res.includes('n° 503') && !res.includes('n° 504'), res);
  const corr = await p.$$eval('.of-res-b', E => E.map(e => [e.dataset.ofac, e.textContent, e.title]));
  const corrDe = id => (corr.find(c => c[0] === String(id)) || ['', '', ''])[1];
  verifie('« À corriger » : le refus, avec l’espace insécable avant « : »', corrDe(502).includes('accord du siège refusé\u00A0: baissez la remise'), JSON.stringify(corr));
  verifie('« À corriger » : un accord pour moins, « l’accord du siège ne couvre plus la remise : à redemander »', corrDe(505).includes('l’accord du siège ne couvre plus la remise\u00A0: à redemander'), corrDe(505));
  verifie('« À corriger » : jamais demandé (créée dans TF Buddy), « remise au-dessus du plafond : accord du siège à demander »', corrDe(506).includes('remise au-dessus du plafond\u00A0: accord du siège à demander') && !corrDe(506).includes('ne couvre plus'), corrDe(506));
  verifie('… les titres des accords aussi ont l’espace insécable', corr.filter(c => /accord/.test(c[1])).every(c => !/ [:;?%]/.test(c[2])), JSON.stringify(corr.map(c => c[2])));
  await p.click('[data-ofsel="501"]'); await p.waitForTimeout(300);
  const fa = N(await p.$eval('.of-avant', e => e.textContent));
  verifie('fiche en attente : « accord demandé le 11/12 à 09:20, en attente »', fa.includes('Accord du siège demandé le 11/12 à 09:20, en attente'), fa);
  verifie('… client complet, coûts, marge', fa.includes('Client complet') && fa.includes('Chaque produit a son coût') && /Marge de l’offre/.test(fa), fa);
  verifie('… le PDF est désactivé, avec sa raison', await p.evaluate(() => { const g = document.querySelector('.of-gestes'); const b = g.querySelector('button[disabled][data-ofpdf]'); return !!b && !g.querySelector('.of-pdf a') && /attend l’accord du siège \(remise de 25\s%, plafond 15\s%\)/.test((b.title || '').replace(/\s+/g, ' ')); }));
  verifie('… « Envoyer par e-mail » est désactivé', await p.evaluate(() => { const b = document.querySelector('[data-ofmail]'); return !!b && b.disabled && /attend l’accord/.test(b.title); }));
  verifie('… la raison se lit à l’écran', N(await p.$eval('#of-detail', e => e.textContent)).includes('L’offre attend l’accord du siège (remise de 25 %, plafond 15 %).'));
  verifie('… pas de bouton de demande tant qu’elle attend', !(await p.$('[data-ofaccord]')));
  verifie('fiche : le point et le texte de chaque ligne d’« Avant d’envoyer » sont sur la même ligne', await p.evaluate(() => [...document.querySelectorAll('.of-avant li')].every(li => Math.abs(li.querySelector('.of-pt').getBoundingClientRect().top - li.querySelector('.of-av-l').getBoundingClientRect().top) < 12)));
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(300);
  await p.locator('#of-detail .of-d-h, #of-detail .of-gestes, #of-detail .of-note, #of-detail .of-avant').first().scrollIntoViewIfNeeded().catch(() => {});
  await p.locator('.of').screenshot({ path: path.join(OUT, 'code-offre-attente.png') });

  await p.click('[data-ofsel="502"]'); await p.waitForTimeout(300);
  const fr = N(await p.$eval('.of-avant', e => e.textContent));
  verifie('fiche refusée : le motif du siège', fr.includes(N('Remise trop forte pour ce volume : 20 % au plus.')) && fr.includes('refusé'), fr);
  verifie('… « Demander l’accord du siège »', fr.includes('Demander l’accord du siège') && !!(await p.$('[data-ofaccord="502"]')));
  verifie('… le PDF est désactivé, la raison dit le refus', await p.evaluate(() => { const b = document.querySelector('.of-gestes button[disabled][data-ofpdf]'); return !!b && /refusé/.test(b.title); }));
  await p.click('[data-ofaccord="502"]'); await p.waitForTimeout(600);
  verifie('« Demander l’accord du siège » poste la demande de cette offre', ctx.posts.length === 1 && (ctx.posts[0].id === 502 || ctx.posts[0].offre === 502), JSON.stringify(ctx.posts));
  verifie('… puis la fiche dit : en attente', N(await p.$eval('.of-avant', e => e.textContent)).includes('en attente') && !(await p.$('[data-ofaccord="502"]')));

  await p.click('[data-ofsel="503"]'); await p.waitForTimeout(300);
  const fo = N(await p.$eval('.of-avant', e => e.textContent));
  verifie('fiche accordée : « accordé pour 20 % », en vert', fo.includes('Accord du siège accordé pour 20 %') && await p.evaluate(() => { const s = document.querySelector('.of-avant .of-av-acc'); return !!s && s.classList.contains('ok'); }), fo);
  verifie('… le PDF est actif', !!(await p.$('.of-gestes .of-pdf a')) && !(await p.$('.of-gestes button[disabled][data-ofpdf]')));
  await p.click('[data-ofsel="504"]'); await p.waitForTimeout(300);
  verifie('fiche dans le plafond : rien à demander', N(await p.$eval('.of-avant', e => e.textContent)).includes('dans le plafond') && !(await p.$('[data-ofaccord]')));
  verifie('… « la plus forte : 5 % », espace insécable avant « : »', await p.$eval('.of-avant', e => e.textContent.includes('la plus forte\u00A0: 5\u00A0%')));
  await p.click('[data-ofsel="506"]'); await p.waitForTimeout(300);
  verifie('fiche jamais demandée : PDF désactivé, « La remise dépasse le plafond (remise de 25 %, plafond 15 %) : demandez l’accord du siège. »', await p.evaluate(() => { const b = document.querySelector('.of-gestes button[disabled][data-ofpdf]'); return !!b && b.title === 'La remise dépasse le plafond (remise de 25\u00A0%, plafond 15\u00A0%)\u00A0: demandez l’accord du siège.'; }));
  verifie('… « pas encore demandé » et le bouton de demande', N(await p.$eval('.of-avant', e => e.textContent)).includes('pas encore demandé') && !!(await p.$('[data-ofaccord="506"]')));
  await p.click('[data-ofsel="505"]'); await p.waitForTimeout(300);
  verifie('fiche dont l’accord ne couvre plus : à redemander', N(await p.$eval('.of-avant', e => e.textContent)).includes('Remise de 30 %') && !!(await p.$('[data-ofaccord="505"]')));
  await p.click('[data-ofaccord="505"]'); await p.waitForTimeout(600);
  verifie('… PDF désactivé : « La remise dépasse le plafond (remise de 30 %, plafond 15 %) : demandez l’accord du siège. »', await p.evaluate(() => { const b = document.querySelector('.of-gestes button[disabled][data-ofpdf]'); return !!b && (b.title || '').replace(/\s+/g, ' ') === 'La remise dépasse le plafond (remise de 30 %, plafond 15 %) : demandez l’accord du siège.'; }));
  verifie('… le point et le texte sont sur la même ligne', await p.evaluate(() => [...document.querySelectorAll('.of-avant li')].every(li => Math.abs(li.querySelector('.of-pt').getBoundingClientRect().top - li.querySelector('.of-av-l').getBoundingClientRect().top) < 12)));
  verifie('… le texte du 409 s’affiche tel quel', (await p.$eval('#of-detail', e => e.textContent)).includes('Une demande d’accord attend déjà la décision du siège.'));
  verifie('aucun tiret cadratin dans « Avant d’envoyer » ni dans la raison du blocage', !(await p.$$eval('#of-detail .of-avant, #of-detail .of-note, #of-detail .of-gestes', E => E.map(e => e.textContent).join(' '))).includes('\u2014'));
  verifie('sans erreur de page', err.length === 0, err.join(' | '));
  await ctx.close();

  // --- les accords ne se lisent pas : l'écran travaille, sans blocage ni avis
  ctx = await contexteOffres(b, 'erreur'); ({ p, err } = await ouvrirOffres(ctx));
  await p.click('[data-ofsel="501"]'); await p.waitForTimeout(300);
  const q = N(await p.$eval('#of-detail', e => e.textContent));
  verifie('accords illisibles : pas d’« attend l’accord », le PDF et l’e-mail restent actifs', !q.includes('attend l’accord') && !!(await p.$('.of-gestes .of-pdf a')) && !(await p.$('[data-ofmail][disabled]')), q.slice(0, 200));
  verifie('… « À corriger » n’en parle pas', !N(await p.$eval('.of-res', e => e.textContent)).includes('accord'));
  verifie('… une seule ligne discrète', (await p.$$('.of-av-q')).length === 1 && N(await p.$eval('.of-av-q', e => e.textContent)) === 'L’accord du siège ne se lit pas pour le moment.');
  verifie('… sans erreur de page', err.length === 0, err.join(' | '));
  await ctx.close();
}

// --- Portail Commercial : les accords de remise (la décision du siège)
const AC = (id, shop, magasin, offre_id, offre_nom, client_nom, total, pct, etat, motif, demande_le, decide_le, decide_par) =>
  ({ id, shop, magasin, offre_id, offre_nom, client_nom, total, pct, etat, motif, demande_le, decide_le: decide_le || null, decide_par: decide_par || null });
const ACC_ATTENTE = () => [
  AC(31, '4', 'Atelier by - Halle', 501, 'Séminaire Lumen 18/12', 'Lumen Consulting', 428.5, 25, 'attente', null, '2026-12-10 09:20:00'),
  AC(32, '2', 'Atelier by - Brique', 512, 'Petit-déjeuner Brique', 'Brique Exemple SRL', 212, 22, 'attente', null, '2026-12-11 14:05:00'),
  AC(33, '4', 'Atelier by - Halle', 518, 'Goûter Santé Senne', 'Cabinet Senne Exemple', 96.4, 30, 'attente', null, '2026-12-12 08:40:00'),
  AC(34, '2', 'Atelier by - Brique', 520, 'Buffet Exemple', 'Atelier Exemple SA', 150, 21, 'attente', null, '2026-12-12 09:00:00')];
const ACC_DECIDES = () => [
  AC(28, '4', 'Atelier by - Halle', 503, 'Lunch équipe Ekonom', 'Ekonom Exemple', 137.6, 20, 'accorde', null, '2026-12-08 11:00:00', '2026-12-08 15:10:00', 'Siège'),
  AC(27, '2', 'Atelier by - Brique', 502, 'Café du lundi', 'Brique Exemple SRL', 88, 22, 'refuse', 'Remise trop forte pour ce volume : 20 % au plus.', '2026-12-09 10:00:00', '2026-12-10 08:30:00', 'Siège')];
async function contexteAccords(b) {
  const ctx = await b.newContext({ locale: 'fr-BE', timezoneId: 'Europe/Brussels', viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2 });
  ctx.posts = []; ctx.puts = []; ctx.ecritures = []; ctx.attente = ACC_ATTENTE(); ctx.decides = ACC_DECIDES(); ctx.plafond = 15;
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, ''), m = r.request().method();
    if (pa === '/acces/moi') { return r.fulfill({ json: { connecte: true, siege: true, role: 'siege', compte: { portails: ['commercial'] }, portails: [], cockpit: '/' } }); }
    if (pa === '/commercial/config') {
      return r.fulfill({ json: { magasins: [{ id: '4', nom: 'Halle', cps: ['1500'], zone: ['Halle'] }, { id: '2', nom: 'Brique', cps: ['1000'], zone: ['Bruxelles'] }], secteurs: [{ id: 'bureau', nom: 'Bureaux' }],
        modeles: {}, reglages: {}, smtp: { configure: true, expediteur: 'hello@exemple.test' }, cockpit: '/', aBrancher: {} } });
    }
    // Comme le serveur (ep_opl_accords, oplEnAttente) : une demande que le plafond couvre n'est plus à décider.
    const aDecider = () => ctx.attente.filter(x => x.pct > ctx.plafond + 0.005);
    if (pa === '/commercial/alertes') { return r.fulfill({ json: { leads: 3, bureaux: 2, accords: aDecider().length } }); }
    if (pa === '/commercial/accords' && m === 'GET') { ctx.lectures = (ctx.lectures || 0) + 1; return r.fulfill({ json: { plafond: ctx.plafond, attente: aDecider(), decides: ctx.decides } }); }
    if (pa === '/commercial/accords/plafond' && m === 'PUT') {
      const c = JSON.parse(r.request().postData() || '{}'); ctx.puts.push(c);
      const v = Number(c.plafond);
      if (!(v >= 0 && v <= 100)) { return r.fulfill({ status: 422, json: { error: 'Le plafond est un pourcentage de 0 à 100.' } }); }
      ctx.plafond = v; return r.fulfill({ json: { ok: true, plafond: v } });
    }
    const dec = pa.match(/^\/commercial\/accords\/(\d+)$/);
    if (dec && m === 'POST') {
      const id = Number(dec[1]), c = JSON.parse(r.request().postData() || '{}'); ctx.posts.push(Object.assign({ id }, c));
      if (id === 34) { return r.fulfill({ status: 500, json: { error: 'Erreur du serveur, réessayez.' } }); }
      if (id === 33) { ctx.attente = ctx.attente.filter(x => x.id !== 33); return r.fulfill({ status: 409, json: { error: 'Cette demande est déjà décidée.' } }); }
      const i = ctx.attente.findIndex(x => x.id === id);
      if (i < 0) { return r.fulfill({ status: 404, json: { error: 'Demande introuvable.' } }); }
      if (typeof c.pct !== 'number') { return r.fulfill({ status: 422, json: { error: 'La remise lue manque\u00A0: relisez la liste avant de décider.' } }); }
      if (Math.abs(c.pct - ctx.attente[i].pct) >= 0.005) { return r.fulfill({ status: 409, json: { error: 'La demande a changé (remise de ' + ctx.attente[i].pct + '\u00A0%)\u00A0: relisez avant de décider.' } }); }
      if (c.decision === 'refuse' && !String(c.motif || '').trim()) { return r.fulfill({ status: 422, json: { error: 'Un refus demande un motif.' } }); }
      const x = Object.assign(ctx.attente.splice(i, 1)[0], { etat: c.decision, motif: c.decision === 'refuse' ? c.motif : null, decide_le: '2026-12-12 11:50:00', decide_par: 'Siège' });
      ctx.decides.unshift(x); return r.fulfill({ json: { ok: true, accord: x } });
    }
    if (m !== 'GET') { ctx.ecritures.push(m + ' ' + pa); return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    try {
      const res = await fetch(PROD + pa + u.search, { signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  return ctx;
}
async function accords(b) {
  const ctx = await contexteAccords(b), p = await ctx.newPage(), err = [];
  p.on('pageerror', e => err.push(e.message));
  await p.goto(BASE_ACC + '/commercial/#accords');
  await p.waitForSelector('[data-acc]', { timeout: 30000 }).catch(() => {});
  await p.waitForTimeout(800);
  const rail = N(await p.$eval('a[href="#accords"]', e => e.textContent).catch(() => ''));
  verifie('rail : l’entrée « Accords de remise »', rail.startsWith('Accords de remise'), rail);
  verifie('… sa pastille égale le nombre de demandes en attente (4)', (await txt(p, 'a[href="#accords"] .count')).join() === '4', rail);
  const l = N(await p.$eval('#page', e => e.textContent).catch(() => ''));
  verifie('liste : 4 demandes, la plus ancienne d’abord', (await p.$$('[data-acc]')).length === 4 && (await p.$$eval('[data-acc]', E => E.map(e => e.dataset.acc)).then(a => a.join())) === '31,32,33,34');
  const r1 = N(await p.$eval('[data-acc="31"]', e => e.textContent).catch(() => ''));
  verifie('… magasin, offre, client', r1.includes('Halle') && r1.includes('Séminaire Lumen 18/12') && r1.includes('Lumen Consulting'), r1);
  verifie('… total (428,50 €)', r1.includes('428,50') , r1);
  verifie('… remise demandée « 25 % » (espace insécable)', (await p.$eval('[data-acc="31"] td:nth-child(4)', e => e.textContent)) === '25\u00A0%', r1);
  verifie('… demandée le 10/12 à 09:20', r1.includes('10/12') && r1.includes('09:20'), r1);
  verifie('… « Accorder » et « Refuser » sur chaque demande', (await p.$$('[data-a="accorder"]')).length === 4 && (await p.$$('[data-a="refuser"]')).length === 4 && N(await p.$eval('[data-a="refuser"][data-v="31"]', e => e.textContent)) === 'Refuser');
  verifie('… « Refuser » désactivé sans motif', await p.$$eval('[data-a="refuser"]', E => E.every(e => e.disabled)));
  verifie('… « Accorder » actif', await p.$$eval('[data-a="accorder"]', E => E.every(e => !e.disabled)));
  verifie('… dit que le magasin lira le motif', N(l).includes('Le magasin lira ce motif'), l.slice(0, 300));
  await p.fill('[data-accmotif="31"]', '   '); 
  verifie('… un motif d’espaces ne l’active pas', await p.$eval('[data-a="refuser"][data-v="31"]', e => e.disabled));
  await p.fill('[data-accmotif="31"]', 'Trop fort pour ce volume : 20 % au plus.');
  verifie('… « Refuser » s’active avec un motif', await p.$eval('[data-a="refuser"][data-v="31"]', e => !e.disabled) && await p.$eval('[data-a="refuser"][data-v="32"]', e => e.disabled));
  await p.fill('[data-accmotif="31"]', '');
  verifie('… et se désactive quand le motif est vidé', await p.$eval('[data-a="refuser"][data-v="31"]', e => e.disabled));
  // le plafond
  verifie('plafond : la ligne discrète « Baisser le plafond bloque aussi les offres en cours au-dessus : leurs relances attendent votre accord. »',
    await p.$eval('.acc-plafond-note', e => e.textContent === 'Baisser le plafond bloque aussi les offres en cours au-dessus\u00A0: leurs relances attendent votre accord.' && e.classList.contains('muted')).catch(() => false));
  verifie('plafond : le champ affiche 15', await p.$eval('[name="plafond"]', e => e.value === '15' && e.min === '0' && e.max === '100').catch(() => false));
  await p.fill('[name="plafond"]', '120');
  verifie('plafond : 120 est hors bornes, un message le dit et rien ne part', N(await p.$eval('.acc-msg', e => e.textContent).catch(() => '')) === 'Le plafond est un pourcentage de 0 à 100.' && ctx.puts.length === 0);
  await p.click('[data-a="plafond"]'); await p.waitForTimeout(300);
  verifie('… « Enregistrer » ne poste pas une valeur hors bornes', ctx.puts.length === 0);
  await p.fill('[name="plafond"]', '-1');
  verifie('… -1 aussi', N(await p.$eval('.acc-msg', e => e.textContent).catch(() => '')).includes('de 0 à 100'));
  await p.fill('[name="plafond"]', '');
  verifie('… un champ vide aussi', N(await p.$eval('.acc-msg', e => e.textContent).catch(() => '')).includes('de 0 à 100'));
  await p.fill('[name="plafond"]', '18');
  verifie('… 18 est valide : le message disparaît', (await p.$eval('.acc-msg', e => e.textContent.trim()).catch(() => 'x')) === '');
  await p.click('[data-a="plafond"]'); await p.waitForTimeout(500);
  verifie('… le toast du plafond, avec les espaces insécables', (await p.$$eval('.toast', E => E.map(e => e.textContent))).includes('Plafond enregistré\u00A0: 18\u00A0%'));
  verifie('… « Enregistrer » envoie le plafond 18', ctx.puts.length === 1 && ctx.puts[0].plafond === 18 && ctx.plafond === 18, JSON.stringify(ctx.puts));
  // les décisions des 30 derniers jours
  const d = await txt(p, '#acc-decides tbody tr');
  verifie('décidées : 2 lignes sous la liste', d.length === 2 && (await p.evaluate(() => document.querySelector('#acc-decides').getBoundingClientRect().top > document.querySelector('[data-acc="33"]').getBoundingClientRect().bottom)), JSON.stringify(d));
  verifie('… l’accord (en vert) et le refus (en rouge) avec son motif', d[0].includes('Ekonom') && d[0].includes('Accordé') && d[1].includes('Refusé') && d[1].includes(N('Remise trop forte pour ce volume : 20 % au plus.')), JSON.stringify(d));
  verifie('… l’état se dit par la couleur du texte', await p.evaluate(() => { const a = document.querySelector('#acc-decides .acc-ok'), k = document.querySelector('#acc-decides .acc-ko'); return !!a && !!k && getComputedStyle(a).color !== getComputedStyle(k).color && getComputedStyle(a).backgroundColor === 'rgba(0, 0, 0, 0)'; }));
  verifie('… 30 derniers jours, dit à l’écran', N(l).includes('30 derniers jours'));
  verifie('un seul bouton principal', await p.evaluate(() => document.querySelectorAll('#page .btn--primary, #actions .btn--primary').length === 1));
  verifie('aucun tiret cadratin', !(await p.$eval('#page', e => e.textContent)).includes('\u2014'));
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, 'code-accords-siege.png') });
  // refuser avec un motif
  const toasts = async () => p.$$eval('.toast', E => E.map(e => e.textContent));
  await p.fill('[data-accmotif="32"]', 'Marge trop faible.'); await p.click('[data-a="refuser"][data-v="32"]'); await p.waitForTimeout(700);
  verifie('« Refuser » poste le refus et son motif', ctx.posts.length === 1 && ctx.posts[0].id === 32 && ctx.posts[0].decision === 'refuse' && ctx.posts[0].motif === 'Marge trop faible.', JSON.stringify(ctx.posts));
  verifie('… avec le pourcentage affiché (22)', ctx.posts[0].pct === 22, JSON.stringify(ctx.posts));
  verifie('… le toast du refus, avec l’espace insécable avant « : »', (await toasts()).includes('Refus enregistré\u00A0: le magasin lira le motif.'), JSON.stringify(await toasts()));
  verifie('… la liste se rafraîchit (3 demandes) et la pastille passe à 3', (await p.$$('[data-acc]')).length === 3 && (await txt(p, 'a[href="#accords"] .count')).join() === '3');
  verifie('… la décision passe en bas (3 lignes)', (await p.$$('#acc-decides tbody tr')).length === 3);
  // accorder (la demande 31 se décide, le 33 répond 409)
  await p.click('[data-a="accorder"][data-v="31"]'); await p.waitForTimeout(700);
  verifie('« Accorder » poste l’accord', ctx.posts.length === 2 && ctx.posts[1].id === 31 && ctx.posts[1].decision === 'accorde', JSON.stringify(ctx.posts));
  verifie('… avec le pourcentage affiché (25)', ctx.posts[1].pct === 25, JSON.stringify(ctx.posts));
  verifie('… pastille à 2', (await txt(p, 'a[href="#accords"] .count')).join() === '2');
  await p.click('[data-a="accorder"][data-v="33"]'); await p.waitForTimeout(700);
  verifie('un 409 s’affiche tel quel', (await p.$$eval('.toast', E => E.map(e => e.textContent))).includes('Cette demande est déjà décidée.'));
  verifie('… puis la ligne périmée disparaît et la pastille est relue (1)', !(await p.$('[data-acc="33"]')) && (await txt(p, 'a[href="#accords"] .count')).join() === '1' && ctx.attente.length === 1);
  // une erreur 500 : rien n'est relu, le motif reste, les boutons reviennent
  await p.fill('[data-accmotif="34"]', 'Motif conservé.'); const avant = ctx.attente.length;
  await p.click('[data-a="refuser"][data-v="34"]'); await p.waitForTimeout(700);
  verifie('une erreur 500 s’affiche telle quelle', (await toasts()).includes('Erreur du serveur, réessayez.'));
  verifie('… la ligne reste, le motif tapé aussi', !!(await p.$('[data-acc="34"]')) && await p.$eval('[data-accmotif="34"]', e => e.value === 'Motif conservé.') && ctx.attente.length === avant);
  verifie('… « Accorder » et « Refuser » sont de nouveau actifs', await p.$eval('[data-a="accorder"][data-v="34"]', e => !e.disabled) && await p.$eval('[data-a="refuser"][data-v="34"]', e => !e.disabled));
  await p.fill('[data-accmotif="34"]', '');
  await p.click('[data-a="accorder"][data-v="34"]'); await p.waitForTimeout(700);
  verifie('… et « Refuser » reste désactivé sans motif après une erreur', await p.$eval('[data-a="refuser"][data-v="34"]', e => e.disabled) && await p.$eval('[data-a="accorder"][data-v="34"]', e => !e.disabled));
  verifie('aucune écriture n’a atteint autre chose que les routes jouées', ctx.ecritures.length === 0, ctx.ecritures.join());
  verifie('sans erreur de page', err.length === 0, err.join(' | '));
  await ctx.close();
  // plus rien en attente
  const c2 = await contexteAccords(b); c2.attente = []; const q = await c2.newPage();
  await q.goto(BASE_ACC + '/commercial/#accords'); await q.waitForSelector('#acc-decides', { timeout: 30000 }).catch(() => {}); await q.waitForTimeout(500);
  verifie('rien en attente : une phrase, pas de pastille', N(await q.$eval('#page', e => e.textContent).catch(() => '')).includes('Aucune demande n’attend') && (await q.$$('a[href="#accords"] .count')).length === 0);
  await c2.close();
  // le plafond relevé : la liste et la pastille sont relues, les demandes qu'il couvre en sortent
  const c3 = await contexteAccords(b), q3 = await c3.newPage();
  await q3.goto(BASE_ACC + '/commercial/#accords'); await q3.waitForSelector('[data-acc]', { timeout: 30000 }).catch(() => {}); await q3.waitForTimeout(500);
  const lus = c3.lectures;
  await q3.fill('[name="plafond"]', '26'); await q3.click('[data-a="plafond"]'); await q3.waitForTimeout(900);
  verifie('plafond relevé à 26 : la liste est relue, seule la demande à 30 % reste, la pastille passe à 1', c3.lectures > lus
    && (await q3.$$eval('[data-acc]', E => E.map(e => e.dataset.acc).join())) === '33' && (await txt(q3, 'a[href="#accords"] .count')).join() === '1', String(c3.lectures));
  await c3.close();
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost'] });
  if (QUI === 'tout' || QUI === 'bureaux') { await bureaux(b); }
  if (QUI === 'tout' || QUI === 'offres') { await offres(b); }
  if (QUI === 'tout' || QUI === 'accords') { await accords(b); }
  await b.close();
  console.log(ko ? `\n${ko} KO` : '\ntout est vérifié');
  process.exit(ko ? 1 : 0);
})();
