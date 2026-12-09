/* Décision 24b de l'audit complet : la preuve du lot A (09/12/2026). Pour chaque écran, deux captures du MÊME dashboard :
 * l'avant sert à la page les treize feuilles du lot A du commit donné (AVANT), l'après celles de l'arbre ; Playwright les
 * sert à la place (`route`), rien d'autre ne change. Les deux captures sont comparées point par point (comme
 * capturer-lotC.cjs). Sous un voile passé à --veil (Gérer les concurrents, la tournée ouverte : la décision de Sam), une
 * troisième capture remet l'ancien voile : elle doit égaler l'avant, sauf ce qui change aussi en dessous.
 *   - Les écrans : Mon équipe (Responsabilités, Modifier ses postes, Options, le planning semaine / jour / mois, la fenêtre
 *     d'un service, l'assistant de la semaine, la matrice, la fiche et ses ventes, une absence, posée), la Boîte mail (un
 *     e-mail ouvert, les messages automatiques, le briefing, joindre du coffre, Mails et automatisations), le coffre-fort
 *     (l'accueil, les grandes dates, un dossier, un document, un dépôt), Paramètres (la roue, le rappel), la Trésorerie ;
 *     et, branchés sur le banc (TF Buddy simulé, magasin 3, données fictives) : les Redevances, Réglages › Modèles, une
 *     tournée ouverte (Livraison), Gérer les concurrents, Commandes › Préparation (supprimer, nouvelle commande),
 *     Production › Modèle de la semaine, Achats › Appels d'offres.
 *   - La planche (planche-lotA.png, coupée en -a, -b… au-delà de 7 000 px de haut) : chaque écran avant / après, puis les
 *     zones des b codés agrandies, puis les valeurs laissées pour Sam (aujourd'hui / proposé : la règle servie à la page).
 * Données : la fausse API du tournage (panel/tools/videos/mock.js, « Magasin démo ») et le banc (clients-panel/banc),
 * fictives. Rien ne sort de 127.0.0.1 ; les écritures ne vont qu'au banc local (il garde ses écritures, remis à zéro avant
 * chaque écran).
 *   $SCR/outils/demarrer.sh <arbre> <nom> <port banc> <port site>
 *   AVANT=<commit> SITE=http://127.0.0.1:8760 BANC=http://127.0.0.1:8750 OUT=<dossier des captures> node …/capturer-lotA.cjs
 * Écrit comparaison-lotA.json et planche-lotA*.png à côté de lui ; les captures vont dans OUT. SEUL=nom,nom : un essai. */
'use strict';
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
const D24 = path.join(__dirname, '../24-couleurs-ombres-en-dur');
const { RACINE } = require(path.join(D24, 'relever.cjs'));
const { regles } = require(path.join(D24, 'css.cjs'));
const mock = require(path.join(RACINE, 'panel/tools/videos/mock.js'));
const SITE = process.env.SITE || 'http://127.0.0.1:8760', BANC = process.env.BANC || 'http://127.0.0.1:8750', AVANT = process.env.AVANT, OUT = process.env.OUT;
if (!AVANT || !OUT) { throw new Error('usage : AVANT=<commit> OUT=<dossier> node capturer-lotA.cjs'); }
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(SITE) || !/^http:\/\/127\.0\.0\.1:\d+$/.test(BANC)) { throw new Error('le site et le banc sur 127.0.0.1'); }
fs.mkdirSync(OUT, { recursive: true });

/** Les feuilles du lot A, servies depuis l'avant ou l'arbre. */
const NOMS = ['equipe', 'boite', 'coffre', 'parametres', 'tresorerie', 'automatisations', 'reglages', 'redevances', 'achats', 'production-tfb', 'concurrents', 'livraison', 'preparation'];
const git = f => execFileSync('git', ['-C', RACINE, 'show', AVANT + ':' + f], { encoding: 'utf8', maxBuffer: 64e6 });
const fichier = n => `panel/public/dashboard/${n}.css`;
const FEUILLES = { avant: {}, apres: {} };
NOMS.forEach(n => { FEUILLES.avant[n] = git(fichier(n)); FEUILLES.apres[n] = fs.readFileSync(path.join(RACINE, fichier(n)), 'utf8'); });
/** Les feuilles de l'après, une règle ajoutée à la fin (le voile remis, ou la proposition d'une valeur laissée). */
const avec = (n, regle) => Object.assign({}, FEUILLES.apres, { [n]: FEUILLES.apres[n] + '\n' + regle + '\n' });

/* ---- Le banc : les routes des modules branchés sur TF Buddy simulé (magasin 3), le jeton du compte du magasin ---- */
const ROUTES_BANC = /^\/(dashboard\/(redevances|reglages|achats|livraison|preparation|production|concurrents|tfb|clients\/(bureaux|tournees|tva))|fournisseurs\/)/;
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
const RAZ = ['preparation', 'production', 'livraison', 'concurrents', 'redevances', 'reglages', 'achats', 'appels'];
const raz = () => Promise.all(RAZ.map(k => fetch(`${BANC}/banc/${k}-raz`).then(r => r.text())));

/* ---- Les gestes ---------------------------------------------------------------------------------------------------- */
const att = ms => p => p.waitForTimeout(ms);
const planning = async p => { await p.click('[data-eqp-onglet="planning"]'); await p.waitForSelector('.eqp-mini'); await p.waitForTimeout(800); };
const options = async p => {   // l'assistant, la matrice, les temps morts : allumés (la fausse API garde le choix)
  await p.click('[data-eqp-options]'); await p.waitForTimeout(500);
  for (const k of ['assistant', 'matrice', 'taches']) { await p.click(`[data-eqp-opt="${k}"]`); await p.waitForTimeout(600); }
};
const assistant = n => async p => {
  await options(p); await p.click('[data-eqp-options-fermer]'); await p.waitForTimeout(600); await planning(p);
  await p.click('.eqp-menu summary'); await p.click('[data-eqp-assistant]'); await p.waitForSelector('[data-eqp-as-base]');
  await p.click('[data-eqp-as-base] >> nth=0'); await p.waitForTimeout(600);
  for (let i = 0; i < n; i++) { await p.click('[data-eqp-as-suite]'); await p.waitForTimeout(1200); }
};
const absence = async p => {
  await planning(p); await p.click('[data-eqp-abs-nouv]'); await p.waitForSelector('[data-eqp-ab-emp]');
  await p.selectOption('[data-eqp-ab-emp]', '205'); await p.waitForTimeout(600);
  await p.fill('[data-eqp-ab-du]', '2026-11-20'); await p.fill('[data-eqp-ab-au]', '2026-11-21'); await p.dispatchEvent('[data-eqp-ab-au]', 'change'); await p.waitForTimeout(800);
  await p.click('[data-eqp-ab-motif="cp"]'); await p.waitForTimeout(400); await p.selectOption('[data-eqp-ab-rp]', { index: 1 }); await p.waitForTimeout(800);
};
const boite = async p => { await p.fill('input[type=password]', 'mot de passe fictif'); await p.click('text=Ouvrir la boîte'); await p.waitForSelector('[data-bxmode]'); await p.waitForTimeout(900); };
const email = async p => { await boite(p); await p.click('[data-bxu="1047"]'); await p.waitForTimeout(1200); };
const roue = async p => { await boite(p); await p.click('[data-par]'); await p.waitForSelector('.par-it'); await p.waitForTimeout(600); };
const centre = sel => p => p.$eval(sel, e => e.scrollIntoView({ block: 'center' }));
const prpOuvrirSupprimable = async p => {
  await p.waitForSelector('.prp-module [data-act="filtre"]', { timeout: 30000 }); await p.click('.prp-module [data-act="filtre"][data-v="toutes"]'); await p.waitForTimeout(1200);
  const ids = await p.$$eval('.prp-module [data-act="ouvrir"]', L => L.map(e => e.getAttribute('data-id')));
  for (const id of ids) { await p.click(`.prp-module [data-act="ouvrir"][data-id="${id}"]`); await p.waitForTimeout(900); if (await p.$('.prp-module [data-act="g-suppr"]')) { break; } }
};

/** Les écrans : la vue, ce qu'on attend, les gestes. `fenetre` : l'écran visible (sinon la page entière) ; `banc` : la
 *  page parle au banc ; `extra` : la suite de l'adresse ; `remis` : la règle qui remet l'ancien voile (troisième capture). */
const ECRANS = [
  { nom: 'equipe-resp', titre: 'Mon équipe › Responsabilités : la ligne choisie (.eqp-ligne.is-sel)', vue: 'equipe', attendre: '.eqp-ligne' },
  { nom: 'equipe-postes', titre: 'Modifier ses postes : le voile, les postes cochés, « Avec ces postes » (.eqp-voile, .eqp-opt.on, .eqp-apres)', vue: 'equipe', attendre: '[data-eqp-postes]', fenetre: true,
    gestes: async p => { await p.click('[data-eqp-postes]'); await p.waitForSelector('label.eqp-opt'); await p.click('label.eqp-opt:not(.on) >> nth=1'); } },
  { nom: 'equipe-options', titre: 'Les options de Mon équipe : les interrupteurs (.eqp-switch, ombre du §7.11, inchangée)', vue: 'equipe', attendre: '[data-eqp-options]', fenetre: true, gestes: options },
  { nom: 'equipe-semaine', titre: 'Le planning, la semaine : les petites barres (.eqp-mini), la légende (.eqp-leg i.o)', vue: 'equipe', attendre: '[data-eqp-onglet]', gestes: planning },
  { nom: 'equipe-jour', titre: 'Le planning, le jour : la grille (.eqp-g.f), les services (.eqp-bar)', vue: 'equipe', attendre: '[data-eqp-onglet]',
    gestes: async p => { await planning(p); await p.click('[data-eqp-vue="jour"]'); await p.waitForSelector('.eqp-bar'); } },
  { nom: 'equipe-mois', titre: 'Le planning, le mois : le week-end (.eqp-moi .we), aujourd’hui (td.auj)', vue: 'equipe', attendre: '[data-eqp-onglet]',
    gestes: async p => { await planning(p); await p.click('[data-eqp-vue="mois"]'); await p.waitForSelector('.eqp-moi'); } },
  { nom: 'equipe-service', titre: 'La fenêtre d’un service, l’horaire déplacé : l’ouverture, la trace, l’ancien horaire, les autres (.eqp-fo-*)', vue: 'equipe', attendre: '[data-eqp-onglet]', fenetre: true,
    gestes: async p => {
      await planning(p); await p.click('[data-eqp-svc="56402"]'); await p.waitForSelector('[data-eqp-lg] .eqp-fo-trait');
      const b = await (await p.$('[data-eqp-lg] .eqp-fo-trait')).boundingBox(), x = b.x + b.width / 2, y = b.y + b.height / 2;
      await p.mouse.move(x, y); await p.mouse.down(); await p.mouse.move(x + 30, y, { steps: 6 }); await p.mouse.move(x + 60, y, { steps: 6 }); await p.mouse.up();
    } },
  { nom: 'equipe-assistant-qui', titre: 'L’assistant de la semaine, « Qui adapter ? » : les cases de la semaine (.eqp-as-sem span)', vue: 'equipe', attendre: '[data-eqp-options]', fenetre: true, gestes: assistant(1) },
  { nom: 'equipe-assistant-chiffre', titre: 'L’assistant, « Le chiffre » : les barres des jours (.eqp-as-jl .barre)', vue: 'equipe', attendre: '[data-eqp-options]', fenetre: true, gestes: assistant(2) },
  { nom: 'equipe-assistant-creux', titre: 'L’assistant, « Les temps morts » : les journées (.eqp-tc-bd)', vue: 'equipe', attendre: '[data-eqp-options]', fenetre: true, gestes: assistant(3) },
  { nom: 'equipe-matrice', titre: 'La matrice A B C D : l’après-midi (.eqp-mx.P)', vue: 'equipe', attendre: '[data-eqp-options]', fenetre: true,
    gestes: async p => { await options(p); await p.click('[data-eqp-options-fermer]'); await p.waitForTimeout(600); await planning(p); await p.click('.eqp-menu summary'); await p.click('[data-eqp-matrice]'); await p.waitForSelector('.eqp-mx.P'); } },
  { nom: 'equipe-fiche-ventes', titre: 'La fiche d’une personne, Ventes : les lignes du graphique (.eqp-fp-gr line.gr)', vue: 'equipe', attendre: '[data-eqp-fiche]', fenetre: true,
    gestes: async p => { await p.click('[data-eqp-fiche="202"] >> nth=0'); await p.waitForSelector('[data-eqp-fp-onglet="ventes"]'); await p.click('[data-eqp-fp-onglet="ventes"]'); await p.waitForSelector('.eqp-fp-gr line.gr', { state: 'attached' }); await p.waitForTimeout(900); } },
  { nom: 'equipe-absence', titre: 'Une absence ou un congé : la fenêtre (le voile, les motifs, jour par jour)', vue: 'equipe', attendre: '[data-eqp-onglet]', fenetre: true, gestes: absence },
  { nom: 'equipe-absence-posee', titre: 'L’absence posée : le message vert (.eqp-flash.ok), le jour remplacé (.eqp-ab-j.ok)', vue: 'equipe', attendre: '[data-eqp-onglet]', fenetre: true,
    gestes: async p => { await absence(p); await p.click('[data-eqp-ab-ok]'); await p.waitForSelector('.eqp-flash.ok'); await p.waitForTimeout(900); } },
  { nom: 'boite-email', titre: 'La Boîte mail, un e-mail ouvert (.bx-it.on), Briefing au survol (.bx-mode:hover)', vue: 'boite', attendre: 'input[type=password]', fenetre: true,
    gestes: async p => { await email(p); await p.hover('[data-bxmode="briefing"]'); } },
  { nom: 'boite-auto', titre: 'Les messages automatiques : les bascules (.bx-bascule i::after, ombre au §7.11)', vue: 'boite', attendre: 'input[type=password]', fenetre: true,
    gestes: async p => { await boite(p); await p.click('[data-bx="auto"]'); await p.waitForSelector('.bx-bascule'); } },
  { nom: 'boite-briefing', titre: 'Le briefing : le micro au survol (.bx-micro:hover)', vue: 'boite', attendre: 'input[type=password]', fenetre: true,
    gestes: async p => { await boite(p); await p.click('[data-bxmode="briefing"]'); await p.waitForSelector('.bx-micro'); await p.hover('.bx-micro'); } },
  { nom: 'boite-joindre', titre: 'Répondre, joindre du coffre : la pièce choisie (.bx-pjp-i.on)', vue: 'boite', attendre: 'input[type=password]', fenetre: true,
    gestes: async p => { await email(p); await p.click('[data-bx="repondre"]'); await p.waitForSelector('[data-bxpj="coffre"]'); await p.click('[data-bxpj="coffre"]'); await p.waitForSelector('.bx-pjp-i'); await p.click('.bx-pjp-i >> nth=0'); } },
  { nom: 'mails-auto', titre: 'Mails et automatisations : le canal choisi (.au-seg button.on, --shadow-seg), enregistré (.au-flash.ok)', vue: 'boite', attendre: 'input[type=password]', fenetre: true,
    gestes: async p => { await boite(p); await p.goto(p.url().replace('vue=boite', 'vue=mails'), { waitUntil: 'networkidle' }); await p.waitForSelector('.au-seg'); await p.addStyleTag({ content: STYLE });
      await p.click('[data-au-canal="sms"] >> nth=0'); await p.waitForTimeout(400); await p.click('[data-au="enregistrer"]'); await p.waitForSelector('.au-flash'); } },
  { nom: 'coffre-accueil', titre: 'Mon coffre-fort : le dossier ouvert, les types de fichier, « nouveau », les états (.cf2-*)', vue: 'coffre', attendre: '.cf2-d' },
  { nom: 'coffre-dates', titre: 'Le coffre, Grandes dates (.db-btn.cf2-b.abr.on)', vue: 'coffre', attendre: '.cf2-d', gestes: async p => { await p.click('[data-cf-dos="dates"]'); await p.waitForTimeout(900); } },
  { nom: 'coffre-legal', titre: 'Le coffre, un dossier : les pièces reçues (.cf2-p.p-ok .ck)', vue: 'coffre', attendre: '.cf2-d', gestes: async p => { await p.click('[data-cf-dos="legal"]'); await p.waitForSelector('.cf2-p'); } },
  { nom: 'coffre-document', titre: 'Le coffre, un document ouvert : le voile (.cf2-ombre), la ligne choisie (.cf2-l.sel)', vue: 'coffre', attendre: '.cf2-d', fenetre: true,
    gestes: async p => { await p.click('[data-cf-sel="d130"]'); await p.waitForSelector('.cf2-ombre'); } },
  { nom: 'coffre-depot', titre: 'Le coffre, déposer : un fichier au-dessus (.cf2-drop.sur)', vue: 'coffre', attendre: '.cf2-d', fenetre: true,
    gestes: async p => { await p.click('[data-cf-depot=""]'); await p.waitForSelector('[data-cf-drop]'); await p.dispatchEvent('[data-cf-drop]', 'dragenter'); } },
  { nom: 'parametres', titre: 'Paramètres (la roue) : la roue ouverte (.db-roue.on), les états (.par-et.ok), une rangée au survol (.par-it.cl:hover)', vue: 'boite', attendre: 'input[type=password]', fenetre: true,
    gestes: async p => { await roue(p); await p.hover('.par-it.cl >> nth=2'); } },
  { nom: 'parametres-rappel', titre: 'Paramètres › le rappel : l’interrupteur (.par-sw), le canal changé (.par-flash.ok), « Ouvrir la page complète » au survol', vue: 'boite', attendre: 'input[type=password]', fenetre: true,
    gestes: async p => { await roue(p); await p.click('[data-pari="rappel"]'); await p.waitForSelector('[data-parset="canal"]'); await p.click('[data-parset="canal"][data-v="sms"]'); await p.waitForTimeout(1200); await p.hover('.par-bt.prim'); } },
  { nom: 'roue-survol', titre: 'La roue au survol (.db-roue:hover)', vue: 'ops', attendre: '[data-par]', fenetre: true, gestes: async p => { await p.hover('[data-par]'); } },
  { nom: 'tresorerie', titre: 'La Trésorerie (aucune couleur à changer ; ses têtes collées gardent leur filet)', vue: 'tresorerie', attendre: '.tr-tete, .tr-tab, .tr-pay-hd' },
  { nom: 'redevances', titre: 'Redevances (banc) : la liste des factures', vue: 'redevances', banc: true, attendre: '.red-etat' },
  { nom: 'reglages-modeles', titre: 'Réglages › Modèles (banc) : la barre de mise en forme (.rgl-mef), les variables (.rgl-var)', vue: 'reglages', banc: true, attendre: '[data-act="onglet"]',
    gestes: async p => { await p.click('[data-act="onglet"][data-v="modeles"]'); await p.waitForSelector('.rgl-mef'); } },
  { nom: 'livraison-tournee', titre: 'Livraison, une tournée ouverte (banc) : le voile (.ml-fond → --veil), l’ombre du tiroir (.ml-tir, à l’encre)', vue: 'tournees', banc: true, attendre: '.lv-module tr[data-act="t-ouvrir"]', fenetre: true,
    gestes: async p => { await p.click('.lv-module tr[data-act="t-ouvrir"][data-id="1"] td:first-child'); await p.waitForSelector('.lv-module .ml-tir'); await p.waitForTimeout(1500); },
    remis: ['livraison', '.lv-page .ml-fond { background: rgba(33, 27, 22, 0.28); }'] },
  { nom: 'concurrents', titre: 'Vendre › Concurrence, Gérer les concurrents (banc) : le voile (.cnq-fond → --veil)', vue: 'concurrence', banc: true, attendre: 'button:has-text("Gérer les concurrents")', fenetre: true,
    gestes: async p => { await p.click('button:has-text("Gérer les concurrents")'); await p.waitForSelector('.cnq-fond'); await p.waitForTimeout(1500); },
    remis: ['concurrents', '.cnq-fond{background:rgba(0,0,0,.18)}'] },
  { nom: 'preparation-supprimer', titre: 'Commandes › Préparation (banc), Supprimer : le lien et le bouton (.prp-suppr, .prp-btn-ko)', vue: 'commandes', banc: true, attendre: '.prp-module', fenetre: true,
    gestes: async p => { await prpOuvrirSupprimable(p); await p.click('.prp-module [data-act="g-suppr"]'); await p.waitForSelector('.prp-btn-ko'); await centre('.prp-module .prp-geste')(p); } },
  { nom: 'preparation-nouvelle', titre: 'Nouvelle commande (banc) : une quantité fausse (.prp-mauvais), un produit trouvé au survol (.prp-res button:hover)', vue: 'commandes', banc: true, attendre: '.prp-module', fenetre: true,
    gestes: async p => {
      await p.waitForSelector('.prp-module [data-act="nouvelle"]', { timeout: 30000 }); await p.click('.prp-module [data-act="nouvelle"]'); await p.waitForSelector('.prp-module #prp-pq');
      await p.fill('.prp-module #prp-pq', 'croissant'); await p.waitForSelector('.prp-module .prp-res [data-act="l-ajouter"]', { timeout: 30000 }); await p.click('.prp-module .prp-res [data-act="l-ajouter"] >> nth=0');
      await p.waitForTimeout(400); await p.fill('.prp-module input.prp-n[data-l="0"]', 'abc'); await p.waitForTimeout(400);
      await p.fill('.prp-module #prp-pq', 'tarte'); await p.waitForSelector('.prp-module .prp-res [data-act="l-ajouter"]', { timeout: 30000 });
      await centre('.prp-module .prp-res')(p); await p.hover('.prp-module .prp-res [data-act="l-ajouter"] >> nth=0');
    } },
  { nom: 'production-modele', titre: 'Production › Modèle de la semaine (banc) : une case vide (.ptf-q.ptf-vide, --prize)', vue: 'production', extra: '&pf=modele', banc: true, attendre: '.ptf-module [data-act="m-edit"]', fenetre: true,
    gestes: async p => { await p.click('.ptf-module [data-act="m-edit"] >> nth=0'); await p.waitForSelector('.ptf-module .ptf-stats', { timeout: 30000 });
      await p.fill('.ptf-module #ptf-j6', ''); await p.dispatchEvent('.ptf-module #ptf-j6', 'change'); await p.click('.ptf-module #ptf-j5'); await p.waitForSelector('#ptf-j6.ptf-vide'); await centre('#ptf-j6')(p); } },
  { nom: 'achats-appels', titre: 'Achats › Appels d’offres (banc) ; un message envoyé (.ach-ao-lu) posé à la main, le banc n’en ayant aucun', vue: 'matieres', banc: true, attendre: '.ach-tabs', fenetre: true,
    gestes: async p => { await p.click('.ach-tabs [data-v="appels"]'); await p.waitForTimeout(1500);
      await p.evaluate(() => { const pre = document.createElement('pre'); pre.className = 'ach-ao-lu'; pre.textContent = 'Bonjour,\n\nPourriez-vous nous faire votre meilleure offre pour 25 kg de farine T55 par semaine ?\n\nMerci,\nMagasin démo (texte fictif, posé à la main)'; const m = document.querySelector('.ach-tabs'); m.parentNode.insertBefore(pre, m.nextSibling); }); } },
];

const STYLE = '.tu-annonce { display: none !important; } *, *::before, *::after { transition: none !important; animation: none !important; caret-color: transparent !important; }';
async function ouvrir(b, cote, ecran, extra) {
  if (ecran.banc) { await raz(); }
  const { ctx } = await mock.nouveauContexte(b, { viewport: { width: 1280, height: 900 }, dsf: 2, ctx: { serviceWorkers: 'block' } });
  await ctx.addInitScript(([j, t]) => {
    localStorage.setItem('db.tutoVu', '1'); localStorage.setItem('pco-vue:3', 'preparation'); localStorage.setItem('pco-vue:4', 'preparation');
    localStorage.setItem('tfb-magasin:4', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 }));
  }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^http:\/\/127\.0\.0\.1[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.fallback() : r.abort(); });
  // Après la fausse API (installée par nouveauContexte) : la dernière route posée répond la première.
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/.*\/api\/cockpit/, '');
    if (!ecran.banc || !ROUTES_BANC.test(pa)) { return r.fallback(); }
    const m = r.request().method(); u.searchParams.set('shop', '3');
    const res = await fetch(BANC + '/api/cockpit' + pa + u.search, { method: m, headers: { 'Content-Type': 'application/json', 'X-TFB-Jeton': JETON }, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(30000) });
    return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
  });
  const F = (extra && extra.feuilles) || FEUILLES[cote], servi = {};
  for (const n of NOMS) {
    await ctx.route(`**/dashboard/${n}.css*`, async r => { const rep = await r.fetch(); servi[n] = true; return r.fulfill({ response: rep, body: F[n] }); });
  }
  const p = await ctx.newPage(); p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`${SITE}/dashboard/?shop=${mock.DEMO.shop}&vue=${ecran.vue}${ecran.extra || ''}&date=${mock.DEMO.date}`, { waitUntil: 'networkidle' });
  if (ecran.attendre) { await p.waitForSelector(ecran.attendre, { timeout: 60000 }); }
  await p.addStyleTag({ content: STYLE });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(900);
  await p.mouse.move(700, 4);
  if (ecran.gestes) { await ecran.gestes(p); await p.waitForTimeout(700); }
  const manquent = NOMS.filter(n => !servi[n]); if (manquent.length) { throw new Error('feuilles pas servies (' + manquent.join(', ') + ') : ' + ecran.nom); }
  return p;
}
const capturer = (p, f, e) => p.screenshot({ path: path.join(OUT, f), fullPage: !e.fenetre });
/** Deux PNG comparés point par point (décodés dans une page) : les points qui diffèrent, le plus grand écart d'un canal. */
async function comparer(b, f1, f2) {
  const a = fs.readFileSync(path.join(OUT, f1)), c = fs.readFileSync(path.join(OUT, f2));
  if (a.equals(c)) { return { points: 0, octets_identiques: true }; }
  const ctx = await b.newContext(); const p = await ctx.newPage();
  const r = await p.evaluate(async ([x, y]) => {
    const lire = async u => { const i = new Image(); i.src = u; await i.decode(); const k = document.createElement('canvas'); k.width = i.width; k.height = i.height; const g = k.getContext('2d'); g.drawImage(i, 0, 0); return g.getImageData(0, 0, i.width, i.height); };
    const A = await lire(x), B = await lire(y); if (A.width !== B.width || A.height !== B.height) { return { points: -1, tailles: [A.width, A.height, B.width, B.height] }; }
    let d = 0, max = 0, x0 = 1e9, y0 = 1e9, x1 = -1, y1 = -1;
    for (let i = 0; i < A.data.length; i += 4) { const m = Math.max(Math.abs(A.data[i] - B.data[i]), Math.abs(A.data[i + 1] - B.data[i + 1]), Math.abs(A.data[i + 2] - B.data[i + 2]), Math.abs(A.data[i + 3] - B.data[i + 3]));
      if (m) { d++; if (m > max) { max = m; } const px = (i / 4) % A.width, py = Math.floor(i / 4 / A.width); x0 = Math.min(x0, px); y0 = Math.min(y0, py); x1 = Math.max(x1, px); y1 = Math.max(y1, py); } }
    return { points: d, total: A.width * A.height, ecart_max_canal: max, zone: d ? [x0, y0, x1, y1] : null };
  }, ['data:image/png;base64,' + a.toString('base64'), 'data:image/png;base64,' + c.toString('base64')]);
  await ctx.close();
  return Object.assign(r, { octets_identiques: false });
}
/** Les déclarations qui changent entre l'avant et l'après, feuille par feuille (une règle retirée compte pour chacune de
 *  ses déclarations, `apres: null`). */
function changees() {
  const L = [];
  for (const n of NOMS) {
    const A = regles(FEUILLES.avant[n]), Z = regles(FEUILLES.apres[n]), cle = r => r.sel + '|' + (r.media || '');
    const zs = new Map(); Z.forEach(r => { const k = cle(r); if (!zs.has(k)) { zs.set(k, []); } zs.get(k).push(r); });
    const vus = new Set();
    A.forEach(r => {
      const z = (zs.get(cle(r)) || []).shift();
      if (!z) { r.decls.forEach(d => L.push({ feuille: n + '.css', ligne: r.ligne, selecteur: r.sel, propriete: d.prop, avant: d.val, apres: null, regle_retiree: true })); return; }
      vus.add(z); r.decls.forEach((d, k) => { const y = z.decls[k]; if (!y || y.val !== d.val) { L.push({ feuille: n + '.css', ligne: y ? y.ligne : z.ligne, selecteur: r.sel, propriete: d.prop, avant: d.val, apres: y ? y.val : null }); } });
    });
    Z.filter(z => !vus.has(z)).forEach(z => z.decls.forEach(d => L.push({ feuille: n + '.css', ligne: z.ligne, selecteur: z.sel, propriete: d.prop, avant: null, apres: d.val, regle_neuve: true })));
  }
  return L;
}
const sansEtat = s => s.replace(/::?[a-z-]+(\([^)]*\))?/gi, m => /^:(hover|focus|focus-visible|focus-within|active|:before|:after|:placeholder|:-webkit-scrollbar[\w-]*|before|after|placeholder|not)/i.test(m) ? '' : m);
const touches = (p, sels) => p.evaluate(L => L.map(s => { try { return document.querySelectorAll(s).length; } catch (e) { return -1; } }), sels.map(sansEtat));

/* ---- La planche ---------------------------------------------------------------------------------------------------- */
const esc = x => String(x).replace(/&/g, '&amp;').replace(/</g, '&lt;');
const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
/** Les zones agrandies (les b codés, et ce qui se voit) : un écran, une zone, avant à gauche, après à droite. */
const ZONES = [
  { ecran: 'production-modele', zone: '#ptf-j6', marge: 30, titre: 'La case vide du Modèle de la semaine (.ptf-q.ptf-vide, production-tfb.css:15) : var(--warn, #b7791f) → --prize #B0792A — ΔE 2,0 (--warn n’existe pas : le repli servait) ; or, « attention », même rôle' },
  { ecran: 'boite-auto', zone: '.bx-bascule >> nth=0', marge: 12, titre: 'La bascule des messages automatiques (.bx-bascule i::after, boite.css:186) : 0 1px 2px rgba(0,0,0,.2) → 0 1px 2px rgba(28, 26, 23, 0.25), l’ombre du curseur de l’interrupteur du §7.11 (Mon équipe et Paramètres l’ont déjà) — ΔE 1,6 posé sur blanc' },
  { ecran: 'equipe-jour', zone: '.eqp-bar >> nth=0', marge: 14, titre: 'Un service du planning du jour (.eqp-bar, equipe.css:154) : bordure rgba(34,34,34,.08) → l’encre à 8 %, rgba(28, 26, 23, 0.08) — ΔE 0,5 ; même pas pour les autres gris de Mon équipe (0 à 0,5)' },
  { ecran: 'equipe-service', zone: '.eqp-fo-trace', marge: 10, titre: 'La fenêtre d’un service (.eqp-fo-trace .h / .hh, .eqp-fo-fant) : les filets à l’encre, l’ancien horaire rgba(92,85,75,.08) → --muted-2 à 8 % — ΔE 0,5 à 0,9' },
  { ecran: 'concurrents', zone: 'body', plein: true, titre: 'Le voile de Gérer les concurrents (.cnq-fond) : rgba(0,0,0,.18) → --veil, rgba(24, 18, 20, 0.42) — il se voit : la décision de Sam (décision 24, « le voile du design system »)' },
  { ecran: 'livraison-tournee', zone: 'body', plein: true, titre: 'Le voile d’une tournée ouverte (.lv-page .ml-fond) : rgba(33,27,22,.28) → --veil — il se voit : la décision de Sam ; l’ombre du tiroir passe à l’encre (ΔE 1,0)' },
];
/** Les valeurs laissées pour Sam : aujourd'hui / proposé (la règle proposée servie à la page, rien d'écrit). */
const LAISSES = [
  { nom: 'redevances-en-cours', ecran: { nom: 'redevances-fiche', vue: 'redevances', banc: true, attendre: '.red-etat', fenetre: true,
      gestes: async p => { await p.click('[data-act="fiche"] >> nth=0'); await p.waitForSelector('.ast-fiche'); await p.waitForTimeout(800);
        // Le banc n'a aucun paiement en cours : la ligne de la fiche (redevances.js:153) est posée à la main, comme l'écrit le module.
        await p.evaluate(() => { const a = document.querySelector('.ast-fiche .cai-acts'); const q = document.createElement('p'); q.className = 'ast-txt cai-bleu'; q.textContent = 'Un paiement est en cours de traitement chez Stripe.'; a.parentNode.insertBefore(q, a); q.scrollIntoView({ block: 'center' }); }); } },
    zone: '.red .ast-txt.cai-bleu', marge: 40, feuille: 'redevances', regle: '.red .ast-txt.cai-bleu { color: var(--ink); }',
    titre: 'Le paiement en cours, dans la fiche d’une facture de redevances (.red .ast-txt.cai-bleu, redevances.css:16) : #1f5f8b → l’encre --ink',
    detail: 'Le bleu n’est pas du système (le plus proche, --chart-goal / --canal-web #1B6FA8, est à ΔE 6,1 ; l’encre à 29,8). Ailleurs, .cai-bleu est déjà à l’encre (caisse.css, reglages.css : audit complet, part 4, D5) — dont le même « en cours » dans la colonne Paiement de la liste des redevances. Ligne posée à la main (le banc n’a aucun paiement en cours) ; magasin 3 du banc, fictif.',
    reco: 'Recommandé : l’encre, comme .cai-bleu partout ailleurs (« un état en cours n’a pas de couleur à lui »). L’autre choix, --chart-goal (comme la commande « en cours » de la décision 24), garderait un bleu. Gardé en dur en attendant (PERMISES de redevances.php).' },
  { nom: 'tiroir-tournee', ecran: ECRANS.find(e => e.nom === 'livraison-tournee'),
    zone: '.lv-page .ml-tir', bord: true, feuille: 'livraison', regle: '.lv-page .ml-tir { box-shadow: none; border-left: 1px solid var(--line); }',
    titre: 'L’ombre portée du tiroir d’une tournée (.lv-page .ml-tir, livraison.css:49) : -12px 0 40px, à l’encre à 12 % → pas d’ombre, un filet --line à gauche',
    detail: 'Une ombre portée sans équivalent au design system (§2 : « pas d’ombre » ; --shadow-float est l’ombre de ce qui flotte, 0 6px 18px) : gardée, sa couleur passée du noir pur à l’encre (ΔE 1,0). Son jumeau, le tiroir de Gérer les concurrents (.cnq-tir), a déjà perdu la sienne pour ce filet (audit complet, part 5, D5) ; concurrents.css dit « comme ceux de Livraison ».',
    reco: 'Recommandé : le filet --line à gauche, comme .cnq-tir. Le tiroir garde son voile (--veil) qui le détache de la page.' },
];
async function cadre(p, sel, marge) {
  const l = p.locator(sel).first(); await l.evaluate(el => el.scrollIntoView({ block: 'center' }));
  const a = await l.boundingBox(); const sx = await p.evaluate(() => [scrollX, scrollY]);
  return { x: Math.max(0, Math.round(a.x + sx[0]) - marge), y: Math.max(0, Math.round(a.y + sx[1]) - marge), width: Math.round(a.width) + 2 * marge, height: Math.round(a.height) + 2 * marge };
}
async function planche(b, res) {
  for (const z of ZONES.filter(x => !x.plein)) {
    const e = ECRANS.find(x => x.nom === z.ecran);
    for (const cote of ['avant', 'apres']) { const p = await ouvrir(b, cote, e); const r = await cadre(p, z.zone, z.marge); await p.screenshot({ path: path.join(OUT, `zone-${z.ecran}-${cote}.png`), clip: r, fullPage: true }); await p.context().close(); }
  }
  for (const l of LAISSES) {
    for (const [cote, F] of [['aujourdhui', FEUILLES.apres], ['propose', avec(l.feuille, l.regle)]]) {
      const p = await ouvrir(b, 'apres', l.ecran, { feuilles: F });
      if (l.bord) { await p.screenshot({ path: path.join(OUT, `laisse-${l.nom}-${cote}.png`) }); }
      else { const r = await cadre(p, l.zone, l.marge); await p.screenshot({ path: path.join(OUT, `laisse-${l.nom}-${cote}.png`), clip: r, fullPage: true }); }
      await p.context().close();
    }
  }
  const resultat = r => r.octets_identiques ? 'identiques à l’octet' : `${r.points} points diffèrent, ${r.ecart_max_canal} / 255 au plus`;
  const blocs = [];
  blocs.push(`<div class="bloc"><h1>24b · lot A — les autres feuilles du dashboard au jeton</h1><p>Avant (${esc(AVANT)}) à gauche, après (l’arbre) à droite. Mon équipe, la Boîte mail, le coffre-fort, Paramètres, la Trésorerie, et sur le banc (TF Buddy simulé) les Redevances, les Réglages, Livraison, la Concurrence, la Préparation, la Production, les Achats. Données fictives (le Magasin démo, le magasin 3 du banc).</p></div>`);
  for (const r of res) {
    const e = ECRANS.find(x => x.nom === r.ecran);
    const remis = r.voile_remis ? ` · l’ancien voile remis : ${esc(resultat(r.voile_remis))}` : '';
    blocs.push(`<div class="bloc"><h2>${esc(e.titre)} <small>${esc(resultat(r))}${remis}</small></h2><div class="dd"><figure><img src="${img(r.ecran + '-avant.png')}"><figcaption>avant</figcaption></figure><figure><img src="${img(r.ecran + '-apres.png')}"><figcaption>après</figcaption></figure></div></div>`);
  }
  for (const z of ZONES) {
    const [fa, fz] = z.plein ? [`${z.ecran}-avant.png`, `${z.ecran}-apres.png`] : [`zone-${z.ecran}-avant.png`, `zone-${z.ecran}-apres.png`];
    blocs.push(`<div class="bloc"><h2>${z.plein ? '' : 'Agrandi : '}${esc(z.titre)}</h2><div class="dd ${z.plein ? '' : 'z'}"><figure><img src="${img(fa)}"><figcaption>avant</figcaption></figure><figure><img src="${img(fz)}"><figcaption>après</figcaption></figure></div></div>`);
  }
  for (const l of LAISSES) {
    blocs.push(`<div class="bloc"><h2>Pour Sam, laissé : ${esc(l.titre)}</h2><p>${esc(l.detail)}</p><div class="dd ${l.bord ? '' : 'z'}"><figure><img src="${img(`laisse-${l.nom}-aujourdhui.png`)}"><figcaption>aujourd’hui</figcaption></figure><figure><img src="${img(`laisse-${l.nom}-propose.png`)}"><figcaption>proposé</figcaption></figure></div><p class="reco">${esc(l.reco)}</p></div>`);
  }
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;padding:24px 28px;font:14px/1.45 system-ui,sans-serif;color:#1c1a17;background:#fff;width:1344px}
    h1{font-size:22px;font-weight:400;margin:0 0 6px}h2{font-size:15px;font-weight:400;margin:0 0 8px}h2 small{color:#7a736a;font-size:12.5px;margin-left:8px}p{margin:0 0 8px;color:#5c5852}
    .bloc{padding:14px 0 18px;border-bottom:1px solid #e6e0d8}.dd{display:grid;grid-template-columns:1fr 1fr;gap:16px}
    figure{margin:0}figure img{display:block;width:100%;border:1px solid #e6e0d8}.dd.z img{width:auto;max-width:100%}figcaption{font-size:12px;color:#7a736a;margin-top:4px}.reco{color:#1c1a17}</style>${blocs.join('')}`;
  const ctx = await b.newContext({ viewport: { width: 1400, height: 900 } }); const p = await ctx.newPage(); await p.setContent(html); await p.waitForTimeout(500);
  const B = await p.$$eval('.bloc', L => L.map(e => { const r = e.getBoundingClientRect(); return [Math.round(r.top + scrollY), Math.round(r.bottom + scrollY)]; }));
  const haut = await p.evaluate(() => document.documentElement.scrollHeight), MAX = 7000, pages = [];
  let debut = 0, fin = 0;
  for (const [t, bas] of B) { if (bas - debut > MAX && fin > debut) { pages.push([debut, fin]); debut = t; } fin = bas; }
  pages.push([debut, Math.max(fin, haut)]);
  const noms = pages.length === 1 ? ['planche-lotA.png'] : pages.map((x, i) => `planche-lotA-${String.fromCharCode(97 + i)}.png`);
  for (let i = 0; i < pages.length; i++) { const [a, z] = pages[i]; await p.screenshot({ path: path.join(__dirname, noms[i]), clip: { x: 0, y: a, width: 1400, height: Math.min(z - a, MAX) }, fullPage: true }); }
  await ctx.close();
  return noms.map((n, i) => ({ fichier: n, hauteur: Math.min(pages[i][1] - pages[i][0], MAX) }));
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const C = changees(), sels = [...new Set(C.map(c => c.selecteur))], vus = {}, res = [], err = [];
  const SEUL = process.env.SEUL ? process.env.SEUL.split(',') : null;
  for (const e of ECRANS.filter(x => !SEUL || SEUL.includes(x.nom))) {
    for (const cote of ['avant', 'apres']) {
      const p = await ouvrir(b, cote, e); await capturer(p, `${e.nom}-${cote}.png`, e);
      if (cote === 'apres') { (await touches(p, sels)).forEach((n, i) => { vus[sels[i]] = Math.max(vus[sels[i]] || 0, n); }); }
      err.push(...p.err.map(x => e.nom + ' : ' + x)); await p.context().close();
    }
    const d = await comparer(b, `${e.nom}-avant.png`, `${e.nom}-apres.png`);
    const r = Object.assign({ ecran: e.nom, vue: e.vue, banc: !!e.banc }, d);
    if (e.remis) {
      const p = await ouvrir(b, 'apres', e, { feuilles: avec(e.remis[0], e.remis[1]) }); await capturer(p, `${e.nom}-remis.png`, e); await p.context().close();
      r.voile_remis = Object.assign({ regle: e.remis[1] }, await comparer(b, `${e.nom}-avant.png`, `${e.nom}-remis.png`));
    }
    res.push(r);
    console.log(e.nom.padEnd(26), d.octets_identiques ? 'identiques à l’octet' : `${d.points} points diffèrent sur ${d.total} (écart d’un canal : ${d.ecart_max_canal} / 255 au plus ; zone ${JSON.stringify(d.zone)})`,
      r.voile_remis ? '| voile remis : ' + (r.voile_remis.octets_identiques ? 'identiques à l’octet' : `${r.voile_remis.points} points, ${r.voile_remis.ecart_max_canal} / 255`) : '');
  }
  if (SEUL) { console.log('essai (SEUL) : rien d’écrit ;', err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page'); await b.close(); return; }
  const sortie = { lot: 'A', decision: '24b', avant: AVANT, site: 'site assemblé, fausse API du tournage (Magasin démo, ' + mock.DEMO.date + ') ; banc (TF Buddy simulé, magasin 3) pour les écrans marqués banc',
    captures: '1280 × 900, échelle 2', feuilles: NOMS.map(n => n + '.css'),
    declarations_changees: C.length, changements: C, ecrans: res,
    regles_touchees: sels.map(s => ({ selecteur: s, elements_a_l_ecran: vus[s] || 0 })), erreurs_de_page: err };
  sortie.planche = await planche(b, res);
  fs.writeFileSync(path.join(__dirname, 'comparaison-lotA.json'), JSON.stringify(sortie, null, 1) + '\n');
  console.log(`règles changées à l’écran : ${sels.filter(s => vus[s] > 0).length} sur ${sels.length}`);
  console.log('planche :', JSON.stringify(sortie.planche));
  console.log(err.length ? 'erreurs de page : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
