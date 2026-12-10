/* Lot 2 « Formulaires dans TF Buddy » : captures AVANT (le cockpit tel qu'il est en ligne) et maquettes APRÈS (le même
 * écran, où le contenu changé est dessiné par-dessus avec les classes du cockpit). Rien n'est codé : c'est ce qu'on valide.
 * HORS LIGNE POUR L'API, comme ../generer.js : aucune requête /api/ ne part ; le HTML et le statique du cockpit se lisent en
 * http sur l'application en ligne, nos fichiers du dépôt sont servis à leur place, la garde (https, connexion) est doublée.
 * Les types, modules, contrôles, libellés et réglages viennent du code (../defauts.php : vcTypes sans base). Sont des
 * EXEMPLES : les magasins (« Magasin A »), le consultant, les numéros TF Buddy, la date d'écriture, la tâche introuvable,
 * le réglage « nombre · °C · 0 à 4 » du frigo et les photos déjà reçues. Les tâches du magasin nommées sont réelles
 * (checklist « 1.2.03 · Période de Fêtes », consultant/bin/checklist_periode_fetes.php).
 * Régénérer : node consultant/docs/maquettes/types-visite/lot2/generer.js   (php et Playwright requis) */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const { execFileSync } = require('child_process');
const OUT = __dirname + '/', R = path.join(__dirname, '../../../../../');
const BASE = process.env.COCKPIT_URL || 'http://185.180.206.46/consulant_bo/';
const DEF = JSON.parse(execFileSync('php', [path.join(__dirname, '../defauts.php')]).toString());
const TYPES = DEF.types.map(t => Object.assign({}, t, t.code === 'reguliere' ? { mode: 'au_choix' } : {}));
const CADRE = { mois: '2026-12', types: TYPES, cadre: [], attendu: [], profils: DEF.profils, consultants: [], magasins: [], modulesStandard: DEF.modulesStandard };
const COURTS = TYPES.map(t => ({ code: t.code, nom: t.nom, duree: t.duree, profil: t.profil, profilNom: t.profilNom, actif: t.actif, dynamique: t.dynamique, annoncee: t.annoncee, mode: t.mode, rapportAuto: t.rapportAuto, points: t.points, nbTaches: t.nbTaches }));
const franchise = (id, court) => ({ id: String(id), court, feu: 'vert', motifs: [], due: null, responsable: 'Consultant A', responsableId: 'c1', langue: 'fr', langueNom: 'Français',
  derniere: { id: id * 10, le: '2026-11-18', typeNom: 'Régulière', checklist: { ok: 20, total: 23 } }, rapport: null,
  points: { n: 0, p0: 0, attente: 0, retard: 0, escalade: 0 }, prochaine: null, cadre: { faites: 1, attendu: 1, planifiees: 0 }, scoring: null });
const TABLEAU = { lu: '2026-12-10 10:00', aujourdhui: '2026-12-10', semaine: { du: '2026-12-07', au: '2026-12-13', decalage: 0 }, consultant: '',
  consultants: [{ id: 'c1', nom: 'Consultant A', email: null }], types: COURTS, delais: { prepJours: 7, rapportHeures: 48, validationHeures: 48 },
  cartes: { preparer: [], tablette: [], adapter: [], envoye: [] },
  kpis: { visitesSemaine: 0, aPreparer: 0, surTablette: 0, aAdapter: 0, urgent: 0, urgentTxt: null, envoyesMois: 0, lusMois: 0, points: 0, p0: 0, retard: 0, corrections: 0 },
  franchises: [franchise(1, 'Magasin A'), franchise(2, 'Magasin B'), franchise(3, 'Magasin C')], points: [], corrections: [], nonSignees: [] };
const REG = TYPES.find(t => t.code === 'reguliere');
const PHOTOS_REG = REG.checklist.flatMap(m => m.points.filter(p => p.photo).map(p => p.libelle));
// La page du franchisé : sa prochaine visite (la régulière, en visio), rien d'autre.
const FRANCHISE = { magasin: { court: 'Magasin A' }, lu: '2026-12-10 10:00', langue: 'fr', voit: { prochaine: true },
  prochaine: { le: '2026-12-16', h: '09:30', duree: 90, type: 'Régulière', consultant: 'Consultant A', visio: 'https://meet.google.com/abc-defg-hij',
    sujets: REG.checklist.map(m => m.nom) } };
const GARDE = 'window.ACCES = { role: "siege", nom: "Siège", magasins: [] }; window.ACCES_PRET = Promise.resolve(window.ACCES);';
const json = (r, o) => r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(o) });
const DEPOT = { 'assets/js/suivi-tpl.js': 'consultant/public/assets/js/suivi-tpl.js', 'assets/js/suivi-vals.js': 'consultant/public/assets/js/suivi-vals.js',
  'assets/css/app.css': 'shared/public/assets/css/app.css', 'suivi/suivi.js': 'consultant/public/suivi/suivi.js', 'suivi/index.html': 'consultant/public/suivi/index.html',
  'suivi/chaque-jour.js': 'consultant/public/suivi/chaque-jour.js' };

(async () => {
  const b = await chromium.launch();
  const c = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2 });
  let appels = 0;
  await c.route('**/*', async r => {
    const u = r.request().url(), m = r.request().method();
    if (/\/api\//.test(u)) {
      appels++;
      if (m !== 'GET') { return json(r, { ok: true }); }
      if (/\/visites\/cadre(\?|$)/.test(u)) { return json(r, CADRE); }
      if (/\/suivi\/tableau(\?|$)/.test(u)) { return json(r, TABLEAU); }
      if (/\/suivi\/franchise(\?|$)/.test(u)) { return json(r, FRANCHISE); }
      if (/\/auth\/status(\?|$)/.test(u)) { return json(r, { authed: true, setup: true }); }
      if (/\/acces\/moi(\?|$)/.test(u)) { return json(r, { role: 'siege', nom: 'Siège', magasins: [] }); }
      return json(r, {});
    }
    if (/\/assets\/js\/garde\.js(\?|$)/.test(u)) { return r.fulfill({ status: 200, contentType: 'application/javascript', body: GARDE }); }
    const cle = Object.keys(DEPOT).find(k => new RegExp('/' + k.replace(/[./]/g, '\\$&') + '(\\?|$)').test(u));
    if (cle) { const t = cle.endsWith('.css') ? 'text/css' : cle.endsWith('.html') ? 'text/html' : 'application/javascript'; return r.fulfill({ status: 200, contentType: t + '; charset=utf-8', body: fs.readFileSync(R + DEPOT[cle]) }); }
    if (m !== 'GET') { return r.abort(); }
    return r.continue();
  });
  const p = await c.newPage();
  p.on('pageerror', e => console.log('pageerror:', e.message));
  const clic = (re) => p.evaluate(s => { const e = [...document.querySelectorAll('button,a')].find(x => new RegExp(s, 'i').test(x.textContent.replace(/\s+/g, ' ').trim())); if (!e) { throw new Error('introuvable : ' + s); } e.click(); }, re);
  // Le cockpit défile dans son propre cadre : la fenêtre prend la hauteur du contenu avant la capture.
  const plein = async (f) => { await p.waitForTimeout(400);
    const h = await p.evaluate(() => Math.max(document.documentElement.scrollHeight, ...[...document.querySelectorAll('*')].filter(e => /(auto|scroll)/.test(getComputedStyle(e).overflowY)).map(e => e.scrollHeight + e.getBoundingClientRect().top)));
    const v = p.viewportSize(); if (h > v.height) { await p.setViewportSize({ width: v.width, height: Math.min(Math.ceil(h) + 20, 6000) }); await p.waitForTimeout(300); }
    await p.screenshot({ path: OUT + f, fullPage: true }); await p.setViewportSize(v); console.log('·', f); };

  // ——— 1. Types de visite, la Régulière : AVANT (le lot 1 en ligne), puis APRÈS (les contrôles tenus dans TF Buddy).
  await p.goto(BASE + '#/franchises', { waitUntil: 'load' });
  await p.waitForFunction(() => [...document.querySelectorAll('button')].some(e => /Types de visite/i.test(e.textContent)), null, { timeout: 30000 });
  await clic('^Types de visite$');
  await p.waitForSelector('.sva-ty', { timeout: 30000 });
  await p.evaluate(() => [...document.querySelectorAll('.sva-ty-liste tbody tr')].find(e => /Régulière/.test(e.textContent)).click());
  await plein('avant-types.png');

  await p.evaluate(({ REG }) => {
    const esc = s => String(s).replace(/[&<>"]/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[ch]);
    const REP = { etat: 'OK / écart / N/A', pct: '% conforme', ouinon: 'oui / non', note: 'note 1 à 5', texte: 'texte' };
    const photo = p => p.photo ? (p.photoExigee ? 'obligatoire' : 'facultative') : 'aucune';
    let h = '';
    REG.checklist.forEach(m => {
      h += `<tr class="mod"><td></td><td colspan="5">${esc(m.nom)} · ${m.points.length + (m.id === 'visuel' ? 1 : 0)}</td></tr>`;
      m.points.forEach(pt => {
        const frigo = pt.ref === 'frigo';
        h += `<tr${frigo ? ' class="on"' : ''}><td class="mu">⋮⋮</td><td>${esc(pt.libelle)}</td><td class="mu">visite seulement</td><td class="${pt.photo ? '' : 'mu'}">${photo(pt)}</td>`
          + `<td>${frigo ? 'nombre · °C · 0 à 4' : esc(REP[pt.type] || pt.type)}</td><td>×${pt.poids || 1}</td></tr>`;
        if (frigo) {
          h += `<tr><td></td><td colspan="5"><div class="sva-l2-ed">
            <div class="f"><label>Néerlandais</label><input class="mko-inp" value="${esc(pt.libelle_nl || '')}"></div>
            <div class="f"><label>Photo</label><div class="sv-duo"><button>Aucune</button><button class="on">Facultative</button><button>Obligatoire</button></div></div>
            <div class="f"><label>Réponse</label><select class="mko-inp"><option>Nombre</option></select></div>
            <div class="f sva-l2-n"><label>Unité, de, à</label><span><input class="mko-inp" value="°C"><input class="mko-inp" value="0"><input class="mko-inp" value="4"></span></div>
            <div class="f"><label>Score</label><select class="mko-inp"><option>×1</option></select></div>
            <small class="sva-ty-aide">Le nom, la photo et le néerlandais sont ceux de la tâche TF Buddy n° 4812 : les changer ici les change chez TF Buddy.</small></div></td></tr>`;
        }
        if (m.id === 'visuel' && pt.ref === 'plv') {
          h += `<tr><td class="mu">⋮⋮</td><td>Photo des bons de commande imprimés sur le comptoir</td><td>aussi au magasin</td><td>obligatoire</td><td class="mu">sans réponse</td><td class="mu">—</td></tr>`;
        }
      });
    });
    const d = document.querySelector('.sva-ty-d');
    d.querySelector('table.sva-ty-tab').outerHTML = `<table class="mko-tab sv-tab sva-ptab sva-ty-tab"><thead><tr><th></th><th>Contrôle</th><th>Tâche TF Buddy</th><th>Photo</th><th>Réponse</th><th>Score</th></tr></thead><tbody>${h}</tbody></table>
      <div class="sva-l2-aj"><b>Ajouter un contrôle</b><input class="mko-inp" value="comptoir">
        <table class="mko-tab sv-tab sva-ptab sva-ty-tab"><tbody>
          <tr><td>Photo des bons de commande imprimés sur le comptoir</td><td class="mu">aussi au magasin · 1.2.03 Période de Fêtes · chaque jour 11:00</td><td class="mu">dans « Visuel »</td></tr>
          <tr><td>Comptoir pains</td><td class="mu">visite seulement</td><td class="mu">dans « Planogramme »</td></tr>
          <tr><td>Comptoir viennoiserie</td><td class="mu">visite seulement</td><td><button class="mko-pied-btn">Ajouter</button></td></tr>
        </tbody></table>
        <div class="sva-ty-btns"><button class="mko-pied-btn">+ Créer « comptoir » comme tâche de visite</button></div></div>`;
    const btns = d.querySelectorAll('.sva-ty-btns'); const bas = btns[btns.length - 1];
    bas.insertAdjacentHTML('beforeend', '<button class="mko-pied-btn">+ Module</button>');
    d.querySelector('.sva-ty-pied').innerHTML = 'Checklist TF Buddy « Visite · Régulière » n° 212 · écrite et relue le 10/12 à 10:42 · 24 tâches dans l’ordre.';
    const st = document.createElement('style');
    st.textContent = `.sva-l2-ed{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(270px,1fr) minmax(0,.8fr);gap:10px;padding:10px;background:#FBF8F4;border-radius:8px;white-space:normal}
      .sva-l2-ed .f label{display:block;font:700 10.5px var(--font-ui);letter-spacing:.08em;text-transform:uppercase;color:var(--color-text-muted);margin-bottom:5px}
      .sva-l2-ed .sva-ty-aide{grid-column:1/-1}.sva-l2-n span{display:flex;gap:6px}.sva-l2-n input{min-width:0}
      .sva-l2-aj{margin-top:14px;border:1px dashed var(--color-border-secondary,#cfc5bb);border-radius:10px;padding:12px}
      .sva-l2-aj>input{display:block;width:100%;box-sizing:border-box;margin:8px 0}.sva-l2-aj td{white-space:normal}
      .sva-ty-d .sva-ty-tab td:nth-child(3),.sva-ty-d .sva-ty-tab td:nth-child(4),.sva-ty-d .sva-ty-tab td:nth-child(5){white-space:nowrap}.sva-l2-ed select{width:100%}`;
    document.head.appendChild(st);
  }, { REG });
  await plein('apres-types.png');

  // ——— 2. L'onglet « Contrôles » : il n'existe pas (AVANT = les onglets de la capture 1) ; APRÈS : toutes les tâches de visite.
  await p.evaluate(({ TYPES }) => {
    const esc = s => String(s).replace(/[&<>"]/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[ch]);
    const REP = { etat: 'OK / écart / N/A', pct: '% conforme', ouinon: 'oui / non', note: 'note 1 à 5', texte: 'texte' };
    const par = new Map();
    TYPES.forEach(t => (t.checklist || []).forEach(m => m.points.forEach(pt => {
      const e = par.get(pt.ref) || { pt, module: m.nom, types: [] }; e.types.push(t.nom); par.set(pt.ref, e); })));
    const tous = [...par.values()];
    const lignes = tous.slice(0, 14).map(e => `<tr><td>${esc(e.pt.libelle)}</td><td class="mu">visite seulement</td><td>${esc(e.module)}</td><td class="${e.pt.photo ? '' : 'mu'}">${e.pt.photo ? (e.pt.photoExigee ? 'obligatoire' : 'facultative') : 'aucune'}</td><td>${esc(REP[e.pt.type] || e.pt.type)}</td><td>×${e.pt.poids || 1}</td><td>${esc(e.types.join(', '))}</td></tr>`);
    lignes.unshift('<tr><td>Photo des bons de commande imprimés sur le comptoir</td><td>aussi au magasin</td><td>Visuel</td><td>obligatoire</td><td class="mu">sans réponse</td><td class="mu">—</td><td>Régulière</td></tr>',
      '<tr><td class="ko">Dégustation de galettes</td><td>aussi au magasin</td><td>Visuel</td><td colspan="4" class="ko">tâche introuvable chez TF Buddy · les visites déjà créées gardent leur copie</td></tr>');
    const onglets = document.querySelector('[data-screen="suivi-assistant"]');
    const ty = [...onglets.querySelectorAll('button')].find(x => /^\s*Types de visite\s*$/.test(x.textContent));
    const ct = ty.cloneNode(true); ct.textContent = 'Contrôles'; ty.after(ct);
    ct.className = ty.className; ty.className = ty.className.replace(/\b(on|actif|sel)\b/g, '');
    [...ty.attributes].forEach(a => { if (/^aria-selected$/.test(a.name)) { ty.setAttribute(a.name, 'false'); ct.setAttribute(a.name, 'true'); } });
    document.querySelector('.sva-panneau').innerHTML = `<div class="sva-ty-d"><h3>Contrôles <small>${tous.length + 1} tâches utilisées en visite · siège seulement</small></h3>
      <div class="sva-l2-fi"><input class="mko-inp" placeholder="Chercher un contrôle"><select class="mko-inp"><option>Tous les modules</option></select><select class="mko-inp"><option>Tous les types</option></select></div>
      <table class="mko-tab sv-tab sva-ptab sva-ty-tab"><thead><tr><th>Contrôle</th><th>Tâche TF Buddy</th><th>Module</th><th>Photo</th><th>Réponse</th><th>Score</th><th>Utilisé dans</th></tr></thead><tbody>${lignes.join('')}
      <tr><td colspan="7" class="mu">… ${tous.length - 14} autres</td></tr></tbody></table>
      <div class="sva-ty-btns"><button class="cx-btn prim">+ Nouvelle tâche de visite</button><button class="mko-pied-btn">+ Tâche du magasin</button></div>
      <p class="sva-ty-pied">Une tâche se règle une fois ici et vaut dans tous les types qui l’utilisent.</p></div>`;
    const st = document.createElement('style');
    st.textContent = '.sva-l2-fi{display:grid;grid-template-columns:2fr 1fr 1fr;gap:8px;margin-bottom:10px}.sva-panneau .sva-ty-d td{white-space:normal}.sva-panneau .sva-ty-d td:nth-child(2){white-space:nowrap}';
    document.head.appendChild(st);
  }, { TYPES });
  await plein('apres-controles.png');

  // ——— 3. La page du franchisé, sa prochaine visite en visio : AVANT, puis APRÈS (les photos à envoyer avant la visio).
  await p.setViewportSize({ width: 820, height: 900 });
  await p.goto(BASE + 'suivi/index.html?shop=1&jeton=exemple', { waitUntil: 'load' });
  await p.waitForSelector('.fr-pro', { timeout: 30000 });
  await plein('avant-page-franchise.png');
  await p.evaluate(({ PHOTOS }) => {
    const esc = s => String(s).replace(/[&<>"]/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[ch]);
    const recues = 2;
    document.querySelector('.fr-pro').insertAdjacentHTML('afterend', `<div class="fr-carte"><h2>Photos à envoyer avant la visio</h2>
      <div class="fr-mu" style="margin-bottom:8px">${recues} reçues sur ${PHOTOS.length} · avant le mardi 15 décembre</div>
      ${PHOTOS.map((t, i) => `<div class="fr-pt" style="flex-direction:row;align-items:center;gap:12px;padding:8px 0"><b style="flex:1;font-size:14px;font-weight:400">${esc(t)}</b>${i < recues ? '<span class="fr-st" style="color:var(--green)">reçue</span>'
        : '<label class="fr-btn" style="display:inline-flex;align-items:center;min-height:34px">Photo</label>'}</div>`).join('')}</div>`);
  }, { PHOTOS: PHOTOS_REG });
  await plein('apres-page-franchise.png');

  // ——— 4. Le courriel d'annonce (texte du modèle « annonce », fr) : AVANT, puis APRÈS (la liste des photos et le lien de la page).
  const courriel = (photos) => `<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><style>
    body{margin:0;background:#F6F1EC;font:14px/1.55 -apple-system,'Segoe UI',sans-serif;color:#222}.m{max-width:640px;margin:24px auto;background:#fff;border:1px solid #e5ddd5;border-radius:12px;padding:18px 22px}
    .s{font-weight:700;margin-bottom:12px}.c{white-space:pre-wrap}.n{background:#FBF4E6;border-radius:8px;padding:2px 0}</style></head><body><div class="m">
    <div class="s">Visite du mercredi 16 décembre à 09:30 — Magasin A</div><div class="c">Bonjour,

Consultant A passera à Magasin A le mercredi 16 décembre à 09:30 (environ 1 h 30).
Type de visite : Régulière.

En visio : https://meet.google.com/abc-defg-hij
${photos ? `<span class="n">Avant la visio, envoyez ces ${PHOTOS_REG.length} photos sur votre page (${'{lien}'.replace('{lien}', 'le lien en bas de ce courriel')}) :
${PHOTOS_REG.map(t => '· ' + t).join('\n')}</span>
` : ''}
Ce que nous regarderons ensemble :

${REG.checklist.map(m => '· ' + m.nom).join('\n')}

Si ce créneau ne vous convient pas, répondez à ce courriel.

Vos rapports de visite et vos points à travailler sont sur votre page : https://…/suivi/?shop=…

À bientôt,
L’équipe L’Atelier by</div></div></body></html>`;
  await p.setViewportSize({ width: 760, height: 900 });
  await p.setContent(courriel(false)); await plein('avant-courriel.png');
  await p.setContent(courriel(true)); await plein('apres-courriel.png');

  // ——— 5. La tablette : un contrôle « sans réponse » (seulement la photo). AVANT : tout point a sa réponse (OK / écart / N/A).
  const tab = (sans) => `<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><style>
    body{margin:0;background:#F6F1EC;font:15px/1.45 -apple-system,'Segoe UI',sans-serif;color:#222}.w{max-width:700px;margin:24px auto}
    .pt{background:#fff;border:1px solid #e5ddd5;border-radius:12px;padding:14px 16px;margin-bottom:10px}.r{display:flex;gap:10px;align-items:center}.r b{flex:1}
    .tri{display:inline-flex;border:1px solid #cfc5bb;border-radius:8px;overflow:hidden}.tri span{padding:8px 14px;border-left:1px solid #cfc5bb}.tri span:first-child{border:0}
    .tri .ok{background:#3f7a52;color:#fff}.ph{margin-top:10px;display:flex;gap:8px;align-items:center}.btn{border:1px solid #cfc5bb;border-radius:8px;padding:8px 14px;background:#fff}
    .img{width:96px;height:72px;border-radius:8px;background:#d8cfc6}.mu{color:#777;font-size:12.5px}.vu{color:#3f7a52}</style></head><body><div class="w">
    <div class="mu" style="margin:0 2px 8px">Tablette · module Visuel</div>
    <div class="pt"><div class="r"><b>Façade, enseigne, vitrine</b><span class="tri"><span class="ok">OK</span><span>Écart</span><span>N/A</span></span></div>
      <div class="ph"><span class="img"></span><span class="btn">Photo</span></div></div>
    ${sans ? `<div class="pt"><div class="r"><b>Photo des bons de commande imprimés sur le comptoir</b><span class="mu vu">vu : la photo suffit</span></div>
      <div class="ph"><span class="img"></span><span class="btn">Photo</span><span class="mu">photo obligatoire · ne compte pas dans le score</span></div></div>` : ''}
    </div></body></html>`;
  await p.setViewportSize({ width: 760, height: 400 });
  await p.setContent(tab(false)); await plein('avant-tablette.png');
  await p.setContent(tab(true)); await plein('apres-tablette.png');

  // ——— 6. Le passage des 8 types : ce que liste l'essai (chiffres tirés du code) ; il n'existe pas aujourd'hui.
  const refs = new Map(); TYPES.forEach(t => (t.checklist || []).forEach(m => m.points.forEach(pt => refs.set(pt.ref, m.nom))));
  const mods = new Set(refs.values());
  const essai = `Essai — rien n'est écrit dans TF Buddy ni dans le cockpit.

Section « Visites » : à créer
Sous-catégories (une par module) : ${mods.size} à créer — ${[...mods].join(', ')}

${TYPES.filter(t => !t.dynamique).map(t => `Checklist « Visite · ${t.nom} » : à créer · ${t.checklist.reduce((a, m) => a + m.points.length, 0)} tâches`).join('\n')}
Suivi plan d’action, Revisite : pas de checklist (contrôles calculés)

Tâches de visite à créer : ${refs.size} (sans fréquence, sans niveau de poste)
Tâches du magasin reprises : 0
Réglages du cockpit (con_controle) : ${refs.size} lignes

Pour écrire : relancer l'action avec ECRIRE = oui.`;
  await p.setViewportSize({ width: 900, height: 400 });
  await p.setContent(`<!DOCTYPE html><html><head><meta charset="utf-8"></head><body style="margin:0;background:#1f2328;color:#e6edf3;font:13px/1.6 ui-monospace,Menlo,monospace"><pre style="margin:0;padding:20px 24px;white-space:pre-wrap">${essai.replace(/</g, '&lt;')}</pre></body></html>`);
  await plein('apres-essai.png');

  // ——— Côte à côte : chaque avant à gauche, son après à droite (cote-*.png).
  const paires = [['types', 'avant-types.png', 'apres-types.png', 'Types de visite › Régulière'], ['controles', 'avant-types.png', 'apres-controles.png', 'Onglet Contrôles (il n’existe pas : les onglets d’aujourd’hui)'],
    ['page-franchise', 'avant-page-franchise.png', 'apres-page-franchise.png', 'Page du franchisé, visite en visio'], ['courriel', 'avant-courriel.png', 'apres-courriel.png', 'Ordre du jour (courriel « annonce »)'],
    ['tablette', 'avant-tablette.png', 'apres-tablette.png', 'Tablette : un contrôle sans réponse']];
  await p.setViewportSize({ width: 1800, height: 900 });
  for (const [n, a, z, titre] of paires) {
    const img = f => 'data:image/png;base64,' + fs.readFileSync(OUT + f).toString('base64');
    await p.setContent(`<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{margin:0;background:#EAE4DC;font:600 15px -apple-system,'Segoe UI',sans-serif;color:#222;padding:18px}
      h1{font-size:18px;margin:0 0 12px}.g{display:grid;grid-template-columns:1fr 1fr;gap:18px;align-items:start}.g div b{display:block;margin-bottom:6px;letter-spacing:.1em;text-transform:uppercase;font-size:12px;color:#777}
      img{width:100%;border-radius:8px;border:1px solid #d8cfc6;background:#fff}</style></head><body><h1>${titre}</h1><div class="g"><div><b>Avant</b><img src="${img(a)}"></div><div><b>Après</b><img src="${img(z)}"></div></div></body></html>`);
    await p.waitForTimeout(300); await p.screenshot({ path: OUT + 'cote-' + n + '.png', fullPage: true }); console.log('·', 'cote-' + n + '.png');
  }
  console.log('appels /api/ (tous servis en local) :', appels);
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
