/* « Vos demandes de bureaux », LE CODE (12/12/2026) : le vrai tableau de bord du dépôt (site assemblé), Livraison › Bureaux,
 * magasin 4 (Halle). Les lectures (GET) partent à la production, en lecture seule, toute écriture est refusée ; les routes
 * /dashboard/bureaux-demandes* ne sont pas encore en ligne : leur réponse est un jeu FICTIF (route interceptée), de même
 * qu'une demande du formulaire ajoutée à /dashboard/bureaux-dev (pour son tiroir existant). Aucune personne réelle.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8131 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/commercial-repris-de-trooper/capturer-code.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const BASE = 'http://127.0.0.1:8131', OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit';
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
      if (pa === '/dashboard/bureaux-dev' && res.ok) { const d = JSON.parse(corps.toString('utf8')); d.demandes = [DEMANDE_DEV].concat(d.demandes); corps = Buffer.from(JSON.stringify(d)); }
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: corps });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  return ctx;
}
const ouvrir = async (ctx, attendre) => {
  const p = await ctx.newPage(), err = [];
  p.on('pageerror', e => err.push(e.message));
  await p.goto(URL_PAGE);
  await p.waitForSelector('section.pcl-dev', { timeout: 60000 });
  const tard = await p.$('text=Plus tard'); if (tard) { await tard.click().catch(() => {}); }
  if (attendre) { await p.waitForSelector(attendre, { timeout: 15000 }).catch(() => {}); }
  await p.waitForTimeout(1500);
  return { p, err };
};
const N = t => t.replace(/\s+/g, ' ');   // l'espace insécable compte comme une espace pour la comparaison
const txt = (p, sel) => p.$$eval(sel, E => E.map(e => e.textContent.replace(/\s+/g, ' ').trim()));

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost'] });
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

  await b.close();
  console.log(ko ? `\n${ko} KO` : '\ntout est vérifié');
  process.exit(ko ? 1 : 0);
})();
