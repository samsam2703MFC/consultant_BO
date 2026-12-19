// La page du lien : le franchisé voit, le consultant remplit (maquette du 18/12/2026, Sam : « c'est le consultant qui remplit
// le helpdesk, donc le franchisé a seulement la vue »). Le banc de capturer-code.cjs, la page réelle ; seule la réponse simulée change.
// node consultant/docs/maquettes/visio-sujets/maquette-vue-franchise.cjs
// Visio : un lien par participant, les sujets du helpdesk, le compte rendu, la preuve de fin — le CODE (18/12/2026,
// « Coder avec les recos »). Le site assemblé servi en local ; l'API simulée (rien n'est lu en ligne, rien n'est écrit) :
//   code-1-lien.png          la page du lien (/reunion/?j=), la visio en cours : le formulaire du helpdesk en haut, les sujets ;
//                            le geste : une demande envoyée (le POST doit porter le jeton, le sujet, le titre, la demande) ;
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
  moi: { nom: 'Franchisé A', role: 'franchise' },
  participants: PARTS.map((p, i) => Object.assign({ moi: i === 0 }, p)),
  sujets: [
    { id: 101, ref: 'CASE-20261212-4C1D0', domaine: 'produits', domaineNom: 'Produits', titre: 'Les bûches arrivent abîmées', description: 'Deux bûches sur six cassées à la livraison de mardi.',
      statut: 'IN_PROGRESS', statutNom: 'En cours', reponse: '', reponseLe: null, echeance: '2026-12-20', cree: '2026-12-12', ajoutPar: null, arrive: null, par: null },
    { id: 102, ref: 'CASE-20261215-2B9A4', domaine: 'materiel', domaineNom: 'Matériel et entretien', titre: 'Le frigo boissons monte à 9 °C', description: 'L’après-midi surtout.',
      statut: 'NEW', statutNom: 'Nouvelle', reponse: '', reponseLe: null, echeance: null, cree: '2026-12-15', ajoutPar: null, arrive: null, par: null },
  ],
  domaines: DOMAINES, formulaire: true, lu: '2026-12-18T14:21:00+01:00', erreur: null,
  photos: [{ ref: 'frigo', libelle: 'Le frigo boissons, thermomètre visible', recue: true }, { ref: 'buches', libelle: 'La vitrine des bûches', recue: false }],
};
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
  const b = await chromium.launch({ args: ['--no-proxy-server', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  for (const [nom, page] of [['vue-1-franchise', Object.assign({}, REUNION, { formulaire: false })],
    ['vue-2-consultant', Object.assign({}, REUNION, { moi: { nom: 'Consultant A', role: 'consultant' }, photos: [] })]]) {
    const ctx = await b.newContext({ viewport: { width: 1180, height: 900 }, deviceScaleFactor: 2, serviceWorkers: 'block', locale: 'fr-BE' });
    await ctx.route('**/api/cockpit/**', r => { const u = new URL(r.request().url()); const p = u.pathname.replace(/^.*\/api\/cockpit/, '');
      return p === '/visio/reunion' ? json(r, page) : json(r, { error: 'simulé' }, 404); });
    const p = await ctx.newPage();
    await p.goto(URL0 + '/reunion/?j=0123456789abcdef0123456789abcdef');
    await p.waitForSelector('.rv-carte', { timeout: 15000 }); await p.waitForTimeout(400);
    await p.screenshot({ path: path.join(ICI, nom + '.png'), fullPage: true }); console.log('· ' + nom);
    await ctx.close();
  }
  await b.close(); if (php) { php.kill(); }
})();
