// Visio : un lien par participant, les sujets du helpdesk, le compte rendu, la preuve de fin — le CODE (18/12/2026,
// « Coder avec les recos »). Le site assemblé servi en local ; l'API simulée (rien n'est lu en ligne, rien n'est écrit) :
//   code-1-lien.png          la page du lien (/reunion/?j=) du consultant, la visio en cours : le formulaire du helpdesk en haut, les sujets ;
//                            le geste : une demande envoyée (le POST doit porter le jeton, le sujet, le titre, la demande) ;
//   code-1b-lien-franchise.png le même lien ouvert par le franchisé : les sujets, sans formulaire (18/12/2026) ;
//   code-2-compte-rendu.png  au bureau, la visite en visio (visites/, #fiche/7) : le compte rendu sujet par sujet ; les gestes :
//                            une réponse, « + Action », Franchiseur, P0 (l'échéance suit), « + Question » ; le brouillon PUT ;
//   code-3-envoye.png        « Terminer et envoyer… » : le POST envoyer, puis le plan d'action de la visio et « Terminer » ;
//   code-4-terminer.png      « Terminer l'action » : la capture déposée, puis le POST /plans/{id}/terminer avec la capture ;
//   code-5-fil.png           le Plan d'action du dashboard : l'action du franchiseur se lit (pas de photo à envoyer).
// Sont des EXEMPLES : Halle, Loic V., Franchisé A, Manager A, les sujets, les dates. Code 1 si une vérification échoue.
//   node consultant/docs/maquettes/visio-sujets/capturer-code.cjs
const { chromium } = require('playwright');
const { spawn, execFileSync } = require('child_process');
const path = require('path'), fs = require('fs'), os = require('os');
const ICI = __dirname, DEPOT = path.resolve(ICI, '../../../..');
const PORT = +(process.env.FILM_PORT || 8099);
const URL0 = 'http://127.0.0.1:' + PORT;

let ko = 0;
const verifie = (nom, cond, detail) => { console.log((cond ? '  ok  ' : '  KO  ') + nom + (!cond && detail ? ' — ' + detail : '')); if (!cond) { ko++; } };
const json = (r, x, st) => r.fulfill({ status: st || 200, contentType: 'application/json', body: JSON.stringify(x) });

async function serveur() {
  const site = fs.mkdtempSync(path.join(os.tmpdir(), 'vio-site-'));
  execFileSync('php', [path.join(DEPOT, 'shared/bin/assembler_public.php'), site], { stdio: 'ignore' });
  const php = spawn('php', ['-S', '127.0.0.1:' + PORT, '-t', site], { stdio: 'ignore' });
  for (let i = 0; i < 40; i++) { try { const r = await fetch(URL0 + '/reunion/index.html'); if (r.ok) { return php; } } catch (e) { /* pas encore */ } await new Promise(r => setTimeout(r, 250)); }
  php.kill(); throw new Error('serveur local muet sur ' + PORT);
}

/* ——— Les données d'exemple ——— */
const DOMAINES = { produits: 'Produits', commandes: 'Commandes et livraisons', materiel: 'Matériel et entretien', caisse: 'Caisse et paiements', rh: 'Équipe et planning', autre: 'Autre' };
const PARTS = [{ nom: 'Franchisé A', roleNom: 'Franchisé' }, { nom: 'Manager A', roleNom: 'Manager' }, { nom: 'Loic V.', roleNom: 'Consultant' }];
const REUNION = {
  visite: { le: '2026-12-18', jour: 'jeudi 18 décembre', heure: '14:00', fin: '15:00', duree: 60, type: 'Régulière', lien: 'https://meet.example.test/abc-defg', consultant: 'Loic V.', magasin: 'Halle',
    enCours: true, terminee: false, crEnvoyeLe: null },
  moi: { nom: 'Loic V.', role: 'consultant' },   // le formulaire n'est qu'au consultant (18/12/2026) ; le franchisé : FRANCHISE plus bas
  participants: PARTS.map((p, i) => Object.assign({ moi: i === 2 }, p)),
  sujets: [
    { id: 101, ref: 'CASE-20261212-4C1D0', domaine: 'produits', domaineNom: 'Produits', titre: 'Les bûches arrivent abîmées', description: 'Deux bûches sur six cassées à la livraison de mardi.',
      statut: 'IN_PROGRESS', statutNom: 'En cours', reponse: '', reponseLe: null, echeance: '2026-12-20', cree: '2026-12-12', ajoutPar: null, arrive: null, par: null },
    { id: 102, ref: 'CASE-20261215-2B9A4', domaine: 'materiel', domaineNom: 'Matériel et entretien', titre: 'Le frigo boissons monte à 9 °C', description: 'L’après-midi surtout.',
      statut: 'NEW', statutNom: 'Nouvelle', reponse: '', reponseLe: null, echeance: null, cree: '2026-12-15', ajoutPar: null, arrive: null, par: null },
  ],
  domaines: DOMAINES, formulaire: true, lu: '2026-12-18T14:21:00+01:00', erreur: null,
  photos: [],
};
const FRANCHISE = Object.assign({}, REUNION, { moi: { nom: 'Franchisé A', role: 'franchise' }, participants: PARTS.map((p, i) => Object.assign({ moi: i === 0 }, p)), formulaire: false,
  photos: [{ ref: 'frigo', libelle: 'Le frigo boissons, thermomètre visible', recue: true }, { ref: 'buches', libelle: 'La vitrine des bûches', recue: false }] });
const CRS = () => ({
  visite: { id: 7, shop: '4', court: 'Halle', le: '2026-12-18', jour: 'jeudi 18 décembre', heure: '14:00', fin: '15:00', consultant: 'Loic V.', consultantId: 'u8', type: 'Régulière',
    lien: 'https://meet.example.test/abc-defg', statut: 'en_cours', crEnvoyeLe: null },
  participants: [{ email: 'franchise-a@example.test', nom: 'Franchisé A', role: 'franchise', roleNom: 'Franchisé' }, { email: 'manager-a@example.test', nom: 'Manager A', role: 'manager', roleNom: 'Manager' },
    { email: 'loic@example.test', nom: 'Loic V.', role: 'consultant', roleNom: 'Consultant' }],
  sujets: [
    Object.assign({}, REUNION.sujets[0], { photos: [], cr: { reponse: '', statut: 'IN_PROGRESS', actions: [] }, envoye: { reponse: false, statut: false } }),
    Object.assign({}, REUNION.sujets[1], { photos: [], cr: { reponse: '', statut: 'IN_PROGRESS', actions: [] }, envoye: { reponse: false, statut: false } }),
    { id: 103, ref: 'CASE-20261218-7E3F2', domaine: 'commandes', domaineNom: 'Commandes et livraisons', titre: 'Commander les galettes pour janvier', description: '',
      statut: 'NEW', statutNom: 'Nouvelle', reponse: '', reponseLe: null, echeance: null, cree: '2026-12-18', ajoutPar: null, arrive: '14:22', par: 'Manager A',
      photos: [], cr: { reponse: '', statut: 'IN_PROGRESS', actions: [] }, envoye: { reponse: false, statut: false } },
  ],
  actions: [], consultants: [{ id: 'u8', nom: 'Loic V.' }, { id: 'u9', nom: 'Consultant B' }], delais: { P0: 2, P1: 7, P2: 14 },
  statuts: { IN_PROGRESS: 'En cours', RESOLVED: 'Résolue' }, pour: { franchise: 'Franchisé', franchiseur: 'Franchiseur' },
  expediteur: 'helpdesk@atelierby.be', courrielsActifs: false, erreur: null,
});
const auj = '2026-12-18';
const APP = { role: 'consultant', id: 'u8', shop: null, maintenant: auj + ' 14:40',
  boutiques: [{ id: '4', court: 'Halle', ville: 'Halle', nom: "L'Atelier by - Halle", feu: 'vert', motifs: [] }],
  consultants: [{ id: 'u8', nom: 'Loic V.' }],
  visites: [{ id: 7, shop: '4', type: 'reguliere', mode: 'visio', visio_lien: 'https://meet.example.test/abc-defg', statut: 'en_cours', prevu_le: auj, debut_h: '14:00', duree_min: 60,
    commence_a: auj + ' 14:00', consultant: 'u8', consultantNom: 'Loic V.', annoncee: true }],
  points: [], photos: [], plans: [], msp: [], equipe: {}, checklist: [], photosQuestions: { points: [] }, charte: null, types: [{ code: 'reguliere', nom: 'Régulière', checklist: [] }], cadre: {}, taches: [],
  delaisPoints: { P0: 2, P1: 7, P2: 14 }, causes: {}, causesDiag: {}, reperesNiveaux: [], langues: { 4: 'fr' }, typesReponse: [], frequence: {}, rayons: [], reseau: {}, delaiRapport: 48,
  seuils: { etapeAuto: false, etapesBloquantes: {} } };

// Une capture d'écran d'exemple (PNG 1×1 agrandi par le navigateur ne suffit pas : un vrai petit PNG rouge 40×24).
function pngExemple() {
  const zlib = require('zlib');
  const w = 40, h = 24, raw = Buffer.alloc((w * 3 + 1) * h);
  for (let y = 0; y < h; y++) { raw[y * (w * 3 + 1)] = 0; for (let x = 0; x < w; x++) { const o = y * (w * 3 + 1) + 1 + x * 3; raw[o] = 200; raw[o + 1] = 90; raw[o + 2] = 60; } }
  const crc = b => { let c, t = []; for (let n = 0; n < 256; n++) { c = n; for (let k = 0; k < 8; k++) { c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; } t[n] = c >>> 0; } let r = 0xffffffff; for (const x of b) { r = t[(r ^ x) & 255] ^ (r >>> 8); } return (r ^ 0xffffffff) >>> 0; };
  const bloc = (type, d) => { const l = Buffer.alloc(4); l.writeUInt32BE(d.length); const td = Buffer.concat([Buffer.from(type), d]); const c = Buffer.alloc(4); c.writeUInt32BE(crc(td)); return Buffer.concat([l, td, c]); };
  const ihdr = Buffer.alloc(13); ihdr.writeUInt32BE(w, 0); ihdr.writeUInt32BE(h, 4); ihdr[8] = 8; ihdr[9] = 2;
  return Buffer.concat([Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]), bloc('IHDR', ihdr), bloc('IDAT', zlib.deflateSync(raw)), bloc('IEND', Buffer.alloc(0))]);
}

(async () => {
  let php = null;
  try { await fetch(URL0 + '/reunion/index.html'); } catch (e) { php = await serveur(); }
  // En français : les dates des champs (jj/mm/aaaa) suivent la langue du navigateur.
  const b = await chromium.launch({ args: ['--no-proxy-server', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const ecrits = [];
  const cap = (p, nom) => p.screenshot({ path: path.join(ICI, nom + '.png'), fullPage: true });

  /* ——— 1. La page du lien ——— */
  {
    const ctx = await b.newContext({ viewport: { width: 1180, height: 900 }, deviceScaleFactor: 2, serviceWorkers: 'block', locale: 'fr-BE' });
    await ctx.route('**/api/cockpit/**', r => {
      const u = new URL(r.request().url()); const p = u.pathname.replace(/^.*\/api\/cockpit/, '');
      if (r.request().method() === 'GET' && p === '/visio/reunion') { return json(r, REUNION); }
      if (r.request().method() === 'POST' && p === '/visio/reunion/demande') { ecrits.push(['demande', r.request().postDataJSON()]); return json(r, { ok: true, id: 104, ref: 'CASE-20261218-9A0B1' }); }
      return json(r, { error: 'simulé' }, 404);
    });
    const p = await ctx.newPage(); const err = []; p.on('pageerror', e => err.push(e.message));
    await p.goto(URL0 + '/reunion/?j=0123456789abcdef0123456789abcdef');
    await p.waitForSelector('#rv-envoyer', { timeout: 15000 });
    const t = await p.textContent('body');
    verifie('lien : la visio en cours', /en cours/i.test(t));
    verifie('lien : les deux sujets au format du helpdesk', t.includes('Les bûches arrivent abîmées') && t.includes('CASE-20261215-2B9A4'));
    verifie('lien : le formulaire en haut (5 champs)', await p.locator('[data-dom]').count() === Object.keys(DOMAINES).length && await p.locator('#rv-titre').count() === 1 && await p.locator('#rv-desc').count() === 1 && await p.locator('[data-passage]').count() === 2);
    await cap(p, 'code-1-lien');
    await p.click('[data-dom="commandes"]');
    await p.fill('#rv-titre', 'Commander les galettes pour janvier');
    await p.fill('#rv-desc', 'Combien en prévoir la première semaine ?');
    await p.click('[data-passage="0"]');
    await p.click('#rv-envoyer');
    await p.waitForTimeout(600);
    const d = (ecrits.find(e => e[0] === 'demande') || [])[1] || {};
    verifie('lien : la demande part avec le jeton, le sujet, le titre, la demande', d.j === '0123456789abcdef0123456789abcdef' && d.domaine === 'commandes' && d.titre === 'Commander les galettes pour janvier' && /première semaine/.test(d.description || ''), JSON.stringify(d));
    verifie('lien : aucune erreur de script', !err.length, err.join(' | '));
    await ctx.close();
  }

  /* ——— 1 b. Le même lien, ouvert par le franchisé : les sujets, sans formulaire (18/12/2026) ——— */
  {
    const ctx = await b.newContext({ viewport: { width: 1180, height: 900 }, deviceScaleFactor: 2, serviceWorkers: 'block', locale: 'fr-BE' });
    await ctx.route('**/api/cockpit/**', r => {
      const u = new URL(r.request().url()); const p = u.pathname.replace(/^.*\/api\/cockpit/, '');
      if (r.request().method() === 'GET' && p === '/visio/reunion') { return json(r, FRANCHISE); }
      return json(r, { error: 'simulé' }, 404);
    });
    const p = await ctx.newPage(); const err = []; p.on('pageerror', e => err.push(e.message));
    await p.goto(URL0 + '/reunion/?j=0123456789abcdef0123456789abcdef');
    await p.waitForSelector('.rv-carte', { timeout: 15000 });
    await p.waitForTimeout(300);
    const t = await p.textContent('body');
    verifie('lien du franchisé : les sujets, sans formulaire', t.includes('Les bûches arrivent abîmées') && await p.locator('#rv-envoyer').count() === 0 && await p.locator('[data-dom]').count() === 0);
    await cap(p, 'code-1b-lien-franchise');
    verifie('lien du franchisé : aucune erreur de script', !err.length, err.join(' | '));
    await ctx.close();
  }

  /* ——— 2 à 4. Le compte rendu au bureau ——— */
  {
    let CR = CRS(); const puts = []; let envoye = null; let termine = null;
    const ctx = await b.newContext({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2, serviceWorkers: 'block', locale: 'fr-BE' });
    await ctx.addInitScript(() => { try { localStorage.setItem('vi.moi', 'u8'); } catch (e) {} });
    await ctx.route('**/api/cockpit/**', r => {
      const u = new URL(r.request().url()); const p = u.pathname.replace(/^.*\/api\/cockpit/, ''); const m = r.request().method();
      if (p === '/acces/moi') { return json(r, { connecte: true, role: 'siege' }); }
      if (p === '/visites/app') { return json(r, APP); }
      if (p === '/visites/7/visio/compte-rendu' && m === 'GET') { return json(r, CR); }
      if (p === '/visites/7/visio/compte-rendu' && m === 'PUT') {
        const corps = r.request().postDataJSON(); puts.push(corps);
        // Comme le serveur : le brouillon gardé, renormé (la clé, le nom de qui).
        corps.sujets.forEach(s => { const x = CR.sujets.find(y => y.id === s.id); x.cr = { reponse: s.reponse, statut: s.statut, actions: s.actions.map(a => Object.assign({}, a, { quiNom: a.pour === 'franchiseur' ? 'Loic V.' : 'Le franchisé' })) }; });
        return json(r, Object.assign({ ok: true }, CR));
      }
      if (p === '/visites/7/visio/compte-rendu/envoyer' && m === 'POST') {
        envoye = r.request().postDataJSON();
        let id = 40; const acts = [];
        CR.sujets.forEach(s => s.cr.actions.forEach(a => acts.push({ id: ++id, numero: 'PA-' + id, titre: a.titre, pour: a.pour, pourNom: a.pour === 'franchiseur' ? 'Franchiseur' : 'Franchisé',
          qui: a.quiNom, priorite: a.priorite, echeance: a.echeance, statut: 'ouvert', etat: 'afaire', sujet: s.id, preuve: null, confirmeLe: null })));
        CR.actions = acts; CR.visite.crEnvoyeLe = '2026-12-18 15:02:00';
        return json(r, Object.assign({ ok: true, courriels: { n: 3, envoyes: [], refus: [], pdf: true }, nouvelles: acts.length }, CR));
      }
      if (p === '/helpdesk/courriels') { return json(r, { actif: false, adresse: 'helpdesk@atelierby.be', releve: null, courriels: [] }); }
      if (/^\/plans\/\d+\/terminer$/.test(p) && m === 'POST') {
        termine = { id: +p.split('/')[2], corps: r.request().postDataJSON() };
        const a = CR.actions.find(x => x.id === termine.id); a.statut = 'ferme'; a.etat = 'fait'; a.preuve = { le: '2026-12-18 15:10:00', par: 'Loic V.', courriel: false };
        return json(r, { ok: true, action: a, confirmation: { envoye: true, n: 3 } });
      }
      if (m !== 'GET') { return json(r, { ok: true }); }
      return json(r, { error: 'simulé' }, 404);
    });
    const p = await ctx.newPage(); const err = []; p.on('pageerror', e => err.push(e.message));
    p.on('dialog', d => d.accept());
    await p.goto(URL0 + '/visites/index.html?id=u8#fiche/7');
    await p.waitForSelector('.vcr-sj', { timeout: 15000 });
    verifie('bureau : trois sujets, dont celui venu pendant la visio', await p.locator('.vcr-sj').count() === 3 && (await p.textContent('.vcr')).includes('arrivé à 14:22 · Manager A · pendant la visio'));
    // Sujet 1 : une réponse, une action pour le franchisé ; Sujet 2 : une action du franchiseur en P0, une question.
    await p.fill('textarea[data-f="reponse"][data-s="0"]', 'Le transporteur est prévenu : les bûches voyagent désormais en caisse rigide.');
    await p.click('[data-a="action"][data-s="0"]');
    await p.keyboard.type('Photographier chaque livraison de bûches à l’arrivée');
    await p.click('[data-a="statut"][data-s="0"][data-v="RESOLVED"]');
    await p.click('[data-a="action"][data-s="1"]');
    await p.keyboard.type('Faire passer le frigoriste');
    await p.click('[data-a="pour"][data-s="1"][data-j="0"][data-v="franchiseur"]');
    await p.click('[data-a="prio"][data-s="1"][data-j="0"][data-v="P0"]');
    const ech = await p.inputValue('input[data-f="echeance"][data-s="1"][data-j="0"]');
    verifie('bureau : P0, l’échéance suit (visite + 2 jours)', ech === '2026-12-20', ech);
    verifie('bureau : le franchiseur, le consultant de la visite par défaut', await p.inputValue('select[data-f="qui"][data-s="1"][data-j="0"]') === 'u8');
    await p.click('[data-a="question"][data-s="2"]');
    await p.keyboard.type('le nombre de galettes de la première semaine');
    await p.waitForTimeout(1600);
    const dernier = puts[puts.length - 1] || { sujets: [] };
    const s1 = dernier.sujets.find(s => s.id === 102) || { actions: [] }; const s3 = dernier.sujets.find(s => s.id === 103) || { actions: [] };
    verifie('bureau : le brouillon gardé (PUT) avec les actions', puts.length >= 1 && (dernier.sujets.find(s => s.id === 101) || {}).statut === 'RESOLVED'
      && s1.actions[0] && s1.actions[0].pour === 'franchiseur' && s1.actions[0].priorite === 'P0' && s1.actions[0].qui === 'u8'
      && s3.actions[0] && /^Répondre : le nombre/.test(s3.actions[0].titre) && s3.actions[0].pour === 'franchiseur', JSON.stringify(dernier));
    verifie('bureau : le bouton dit les 3 participants', /aux 3 participants/.test(await p.textContent('[data-a="envoyer"]')));
    await p.click('body', { position: { x: 5, y: 5 } });
    // La barre d'onglets du bas (fixe, écran de téléphone) couvrirait le milieu d'une capture pleine page.
    await p.addStyleTag({ content: '.vi .bas{display:none!important}' });
    await cap(p, 'code-2-compte-rendu');
    await p.click('[data-a="envoyer"]');
    await p.waitForSelector('.vcr-pa', { timeout: 10000 });
    verifie('bureau : envoyé, le plan d’action de la visio (3 actions)', !!envoye && await p.locator('.vcr-pa').count() === 3 && /envoyé le 18\/12 à 15:02/.test(await p.textContent('.vcr')));
    await cap(p, 'code-3-envoye');
    // Terminer l'action du franchiseur : la capture d'écran.
    const n = await p.evaluate(() => { const x = [...document.querySelectorAll('.vcr-pa')].find(e => e.textContent.includes('frigoriste')); return x ? x.querySelector('[data-a="terminer"]').dataset.v : null; });
    await p.click(`[data-a="terminer"][data-v="${n}"]`);
    await p.waitForSelector('.vcr-mod');
    verifie('terminer : sans preuve, le bouton est grisé', await p.locator('[data-a="mod-terminer"]').isDisabled());
    verifie('terminer : la boîte helpdesk@ pas encore lue, dit', /pas encore lue par le cockpit/.test(await p.textContent('.vcr-mod')));
    await p.setInputFiles('input[data-f="cap"]', { name: 'capture-frigoriste.png', mimeType: 'image/png', buffer: pngExemple() });
    await p.waitForSelector('.vcr-cap img');
    verifie('terminer : la capture posée, le bouton s’ouvre', !(await p.locator('[data-a="mod-terminer"]').isDisabled()));
    await p.screenshot({ path: path.join(ICI, 'code-4-terminer.png') });
    await p.click('[data-a="mod-terminer"]');
    await p.waitForTimeout(800);
    verifie('terminer : le POST porte la capture', termine && termine.id === +n && /^data:image\/jpeg;base64,/.test(termine.corps.capture || '') && /^vcr-/.test(termine.corps.client_id || ''), JSON.stringify(termine && { id: termine.id, cle: Object.keys(termine.corps) }));
    verifie('terminer : la confirmation dite', /terminée\. Confirmation envoyée à 3/.test(await p.textContent('.vcr')));
    verifie('bureau : aucune erreur de script', !err.length, err.join(' | '));
    await ctx.close();
  }

  /* ——— 5. Le Plan d'action du dashboard : l'action du franchiseur se lit ——— */
  {
    const { DEMO, nouveauContexte } = require(path.join(DEPOT, 'panel/tools/videos/mock.js'));
    const fil = require(path.join(DEPOT, 'panel/tools/videos/mocks/31_plan_fil.js'))('GET', '/dashboard/plan-action/fil', new URLSearchParams('mois=12'));
    const V = { id: 14, le: '2026-11-26', consultant: 'Marc', mode: 'visio' };
    fil.actions = [{ id: 44, numero: 'PA-44', pour: 'franchiseur', qui: 'Marc', titre: 'Faire passer le frigoriste', detail: 'Sujet CASE-20261115-2B9A4 : Le frigo boissons monte à 9 °C', priorite: 'P0',
      echeance: '2026-11-28', retard: 0, statut: 'ouvert', etat: 'afaire', retour: null, le: '2026-11-26 11:02:00', par: null, photoLe: null, visite: V, source: 'visite' },
    { id: 45, numero: 'PA-45', pour: 'franchise', qui: 'Le franchisé', titre: 'Photographier chaque livraison de bûches à l’arrivée', detail: null, priorite: 'P1',
      echeance: '2026-12-03', retard: 0, statut: 'ouvert', etat: 'afaire', retour: null, le: '2026-11-26 11:02:00', par: null, photoLe: null, visite: V, source: 'visite' }].concat(fil.actions);
    const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
    await ctx.route('**/api/cockpit/dashboard/plan-action/fil**', r => json(r, fil));
    await ctx.route('**/api/cockpit/dashboard/assistance/demandes**', r => json(r, { demandes: [] }));
    const p = await ctx.newPage(); const err = []; p.on('pageerror', e => err.push(e.message));
    await p.goto(URL0 + '/dashboard/?shop=' + DEMO.shop + '&vue=actions');
    await p.waitForSelector('.paf-module .paf-e', { timeout: 15000 });
    await p.waitForTimeout(800);
    const carte = t => p.evaluate(t => { const x = [...document.querySelectorAll('.paf-c')].find(e => e.textContent.includes(t)); return x ? { txt: x.textContent, photo: !!x.querySelector('[data-pafphoto]') } : null; }, t);
    const a44 = await carte('frigoriste'), a45 = await carte('livraison de bûches');
    verifie('fil : l’action du franchiseur se lit (numéro, qui), sans photo à envoyer', a44 && /PA-44 · Action du franchiseur · Marc/.test(a44.txt) && !a44.photo, JSON.stringify(a44));
    verifie('fil : l’action du franchisé garde sa photo à envoyer', a45 && a45.photo, JSON.stringify(a45));
    await p.evaluate(() => document.querySelectorAll('[data-tu="tard"]').forEach(b => { const a = b.closest('.tu-a') || b.parentElement.parentElement; a.remove(); }));
    await p.evaluate(() => { const x = [...document.querySelectorAll('.paf-c')].find(e => e.textContent.includes('frigoriste')); if (x) { x.scrollIntoView({ block: 'start' }); } });
    await p.screenshot({ path: path.join(ICI, 'code-5-fil.png') });
    verifie('fil : aucune erreur de script', !err.length, err.join(' | '));
    await ctx.close();
  }

  await b.close();
  if (php) { php.kill(); }
  console.log(ko ? ko + ' vérification(s) en échec' : 'toutes les vérifications passent');
  process.exit(ko ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
