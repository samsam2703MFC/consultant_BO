/* Décision 24 de l'audit complet du 05/12/2026 (part 9, D13) : les couleurs et les ombres écrites en dur dans
 * panel/public/dashboard/dashboard.css. Sam : « oui : un lot à part, page par page, captures avant / après ».
 * Ce script ne fait que LIRE le dépôt (dashboard.css, global.css, les scripts du dashboard) et écrit releve.json à côté
 * de lui : chaque couleur en dur (hex, rgb/rgba, hsl, nommée) et chaque ombre, avec sa ligne, son sélecteur, sa
 * propriété, la page du dashboard où elle se voit, et son classement :
 *   a  égale à un jeton de global.css (à la casse près)            → le jeton, rendu inchangé ;
 *   b  très proche d'un jeton (ΔE 2000 ≤ SEUIL_B)                    → le jeton, rendu un peu changé : à montrer ;
 *   c  un jeton (ou le blanc, le noir) en transparence               → un jeton de teinte, ou laissée ;
 *   d  sans jeton                                                    → laissée, ou un jeton neuf si elle revient.
 *   node panel/docs/maquettes/decisions-audit-complet/24-couleurs-ombres-en-dur/relever.cjs          (écrit releve.json)
 *   node …/relever.cjs --verifier     (n'écrit rien : sort en erreur si le relevé du dépôt ne dit plus la même chose) */
'use strict';
const fs = require('fs'), path = require('path'), crypto = require('crypto');
const { regles, couleurs, enHex, deltaE, teinte } = require('./css.cjs');
const RACINE = path.resolve(__dirname, '../../../../..');
const FEUILLE = 'panel/public/dashboard/dashboard.css', JETONS_CSS = 'shared/public/assets/ds/global.css';
const SEUIL_B = 5;      // ΔE 2000 : sous 1 l'œil ne voit rien, de 1 à 2 il faut comparer, à 5 la teinte se reconnaît encore

/* ---- 1. Les jetons de global.css ------------------------------------------------------------------------------- */
/* L'ordre dit lequel proposer quand deux jetons ont la même valeur : ceux du §3 d'abord, puis l'identification.
 * Les --pkg-* (packaging : « jamais à l'écran comme couleur d'interface ») et les anciens alias ne sont jamais proposés. */
const FAMILLES = [
  ['texte', ['--ink', '--muted-2', '--muted', '--faint']],
  ['surface', ['--paper', '--table-head', '--total-line', '--chip', '--prize-soft', '--stop-soft']],
  ['filet', ['--line', '--row-line']],
  ['marque', ['--accent']],
  ['état', ['--danger', '--green', '--prize', '--prize-ink', '--stop']],
  ['identification', ['--mc-fb', '--mc-ig', '--mc-meta', '--mc-gg', '--mc-nl', '--chart-real', '--chart-prev', '--chart-goal', '--chart-goal-soft', '--color-popup',
    '--lev-trafic', '--lev-recurrence', '--lev-xp', '--lev-food-cost', '--lev-labour-cost', '--lev-overhead-cost']],
];
function lireJetons() {
  const racine = regles(fs.readFileSync(path.join(RACINE, JETONS_CSS), 'utf8')).filter(r => r.sel === ':root');
  const brut = {}; racine.forEach(r => r.decls.forEach(d => { if (d.prop.startsWith('--')) { brut[d.prop] = d.val; } }));
  const J = [];
  FAMILLES.forEach(([famille, noms]) => noms.forEach(nom => {
    if (!brut[nom]) { throw new Error('jeton absent de global.css : ' + nom); }
    const c = couleurs(brut[nom])[0]; if (!c) { throw new Error('jeton sans couleur : ' + nom); }
    J.push({ nom, famille, valeur: brut[nom], rgba: c.rgba });
  }));
  const alias = {}; Object.keys(brut).forEach(k => { const m = brut[k].match(/^var\((--[\w-]+)\)$/); if (m) { alias[k] = m[1]; } });
  return { J, brut, alias, pkg: Object.keys(brut).filter(k => k.startsWith('--pkg-')).map(k => ({ nom: k, rgba: (couleurs(brut[k])[0] || {}).rgba })).filter(x => x.rgba) };
}
/* Les couleurs dérivées que le design system écrit lui-même (docs/DESIGN_SYSTEM.md §3, « garde-les sous cette forme »,
 * et §7 pour les deux ombres permises) : elles sont dans le système sans avoir de jeton. */
const DERIVEES = [
  { rgba: [141, 29, 44, 0.05], role: 'fond d’une sélection', teinte: '--accent-soft' },
  { rgba: [141, 29, 44, 0.08], role: 'fond de l’entrée active du rail', teinte: '--accent-soft-2' },
  { rgba: [63, 122, 82, 0.12], role: 'fond « réussite / mesuré »', teinte: '--green-soft' },
  { rgba: [179, 38, 30, 0.07], role: 'survol d’un bouton destructeur', teinte: '--danger-soft' },
  { rgba: [34, 34, 34, 0.14], role: 'bordure de pastille au repos', teinte: '--pill-line' },
  { rgba: [24, 18, 20, 0.42], role: 'voile d’une fenêtre modale', teinte: '--veil' },
  { rgba: [111, 22, 34, 1], role: 'survol de l’action principale', teinte: '--accent-hover' },
];

/* ---- 2. La page d'une règle ------------------------------------------------------------------------------------ */
/* D'abord la première classe « de bloc » du sélecteur (son préfixe), puis les mots du commentaire de section ; sinon
 * « commun ». dashboard.css est la feuille commune : plusieurs blocs (contrôles en photo, invendus, canaux) se voient
 * sur plusieurs pages ; la page donnée est celle où le bloc se capture. Les autres pages du rail (Mon équipe, Caisse,
 * Factures, Analyse, Clients, Achats, Mon marketing…) ont leur propre feuille : rien d'elles ici. */
const CONTEXTE = /^(mob|db-mob|db-rail-on|db-vue-[\w-]+|pp-emb|pm-emb|on|off|ok|ko|wa)$/;
const PAGES = [
  // [la page, les préfixes de classe]
  ['Téléphone (cadre, mur, journée)', /^(mb|mbp|ma|jm)(-|$)/],
  ['Opérationnel', /^(op|vt|sk|eq|im|fr|co|fi)(-|$)|^db-(st(bar|t|l|d)?|pro|split|inv|j7|fz|per|cmdt|c12|or|badge|rec|promo|frise|al|tm|ent|jm|jours|casc|chart|pl|heat|hb)(-|$)|^bdl(-|$)/],
  ['Tâches et contrôles', /^(tj|cqf|cqk|cq|cqbd)(-|$)|^db-(taches|tdrop|nc\w*|cq\w*)(-|$)/],
  ['Revue du soir', /^rv(-|$)/],
  ['Temps morts', /^tm(-|$)/],
  ['Production', /^pp(-|$)/],
  ['Primes (Mon équipe)', /^pr(-|$)/],
  ['Semaine, Mois, Année', /^(qb|chr|cal|lv|ac|acp)(-|$)|^db-(an|nv|act|rit|s6\w*|dl|tui|bt|ndrop|tf|bench|rech)(-|$)/],
  ['Frais (Trésorerie)', /^fx(-|$)/],
  ['Produits', /^(pd|db-pd)(-|$)/],
  ['Promotions', /^(pm|pmc|cn|db-pmc)(-|$)/],
  ['Concurrence', /^bm(-|$)/],
  ['Fidélité', /^(fd|fdc|fdp|moi)(-|$)/],
  ['Réclamations (Achats)', /^rc(-|$)/],
  ['Assistant IA', /^(ia|ag|jb)(-|$)|^db-btn-ia(-|$)/],
  ['Réseaux sociaux', /^rx(-|$)/],
  ['commun', /^db-(rail|rq|av|nav|vpop|valo\w*|vtr|ong|btn|err|card|t|hd|titre|lab|mini|note|sk|tu)(-|$)|^(sidebar|dash)(-|$)/],
];
const MOTS = [
  [/t[ée]l[ée]phone|mobile/i, 'Téléphone (cadre, mur, journée)'], [/op[ée]rationnel|vitrine|short life|long life|duel|invendus|canaux|comptoir|clients pro/i, 'Opérationnel'],
  [/t[âa]ches|checklist|contr[ôo]les? en photo|non-conformit/i, 'Tâches et contrôles'], [/revue du soir/i, 'Revue du soir'], [/temps morts/i, 'Temps morts'],
  [/primes/i, 'Primes (Mon équipe)'], [/trimestre|ann[ée]e|semaine|mois|leviers|calendrier/i, 'Semaine, Mois, Année'], [/frais/i, 'Frais (Trésorerie)'],
  [/promotion|coefficient/i, 'Promotions'], [/produit/i, 'Produits'], [/concurren/i, 'Concurrence'], [/fid[ée]lit/i, 'Fidélité'], [/r[ée]clamation/i, 'Réclamations (Achats)'],
  [/assistant|agent/i, 'Assistant IA'], [/rail|barre du haut|valeur du magasin/i, 'commun'],
];
function pageDe(r) {
  const premier = r.sel.split(',')[0];
  if (r.sel === ':root') {      // des variables locales : leur préfixe est celui des classes du bloc (--pd-avant → .pd-…)
    const v = r.decls.map(d => d.prop).find(x => x.startsWith('--'));
    for (const [page, re] of PAGES) { if (v && re.test(v.slice(2))) { return [page, 'variable ' + v]; } }
  }
  if (/\.op-ds(?![\w-])/.test(premier)) { return ['Opérationnel', 'classe .op-ds']; }
  const classes = (premier.match(/[.#][a-zA-Z][\w-]*/g) || []).map(x => x.slice(1)).filter(x => !CONTEXTE.test(x));   // un identifiant (#db-pd) vaut une classe
  for (const c of classes) { for (const [page, re] of PAGES) { if (re.test(c)) { return [page, 'classe .' + c]; } } }
  const s = r.section ? r.section.texte : '';
  for (const [re, page] of MOTS) { if (re.test(s.slice(0, 160))) { return [page, 'commentaire de section']; } }
  return ['commun', 'défaut'];
}

/* ---- 3. Le classement d'une couleur ---------------------------------------------------------------------------- */
const memes = (x, y) => x[0] === y[0] && x[1] === y[1] && x[2] === y[2] && Math.abs(x[3] - y[3]) < 0.0005;
const ecartCanaux = (x, y) => [0, 1, 2].map(i => (x[i] - y[i] > 0 ? '+' : '') + (x[i] - y[i])).join(' / ');
const arr = (x, n) => Math.round(x * Math.pow(10, n)) / Math.pow(10, n);
function classer(c, JT) {
  const [r, g, b, a] = c.rgba, blanc = r === 255 && g === 255 && b === 255, noir = r === 0 && g === 0 && b === 0;
  if (blanc && a === 1) { return { classe: 'blanc', note: 'le blanc reste écrit #fff (design system §7 ; --color-surface existe)' }; }
  const exact = JT.J.find(j => memes(j.rgba, c.rgba));
  if (exact) { return { classe: 'a', jeton: exact.nom, famille: exact.famille }; }
  const der = DERIVEES.find(d => memes(d.rgba, c.rgba));
  if (a < 1) {
    const base = JT.J.find(j => j.rgba[3] === 1 && j.rgba[0] === r && j.rgba[1] === g && j.rgba[2] === b);
    const o = { classe: 'c', alpha: a };
    if (der) { return Object.assign(o, { base: base ? base.nom : null, derivee: der.role, teinte: der.teinte, note: 'couleur dérivée du design system (§3) : dans le système, sans jeton' }); }
    if (base) { return Object.assign(o, { base: base.nom, famille: base.famille, mix: `color-mix(in srgb, var(${base.nom}) ${arr(a * 100, 1)}%, transparent)` }); }
    if (blanc) { return Object.assign(o, { base: 'blanc', note: 'blanc en transparence : laissé' }); }
    if (noir) { return Object.assign(o, { base: 'noir', note: 'noir pur en transparence (hors système, §2 : « jamais de noir pur ») : l’encre --ink à la même opacité' }); }
    const pres = plusProche([r, g, b, 1], JT);
    if (pres.dE <= SEUIL_B) { return Object.assign(o, { base: pres.j.nom, baseProche: true, deltaE: arr(pres.dE, 1), ecart: ecartCanaux([r, g, b], pres.j.rgba), famille: pres.j.famille }); }
    return { classe: 'd', alpha: a, note: 'transparence d’une couleur sans jeton', plusProche: pres.j.nom, deltaE: arr(pres.dE, 1) };
  }
  if (der) { return { classe: 'd', derivee: der.role, teinte: der.teinte, note: 'couleur dérivée du design system (§3) : dans le système, sans jeton' }; }
  const pres = plusProche(c.rgba, JT);
  if (pres.dE <= SEUIL_B && !autreTeinte(c.rgba, pres.j.rgba)) { return { classe: 'b', jeton: pres.j.nom, famille: pres.j.famille, deltaE: arr(pres.dE, 1), ecart: ecartCanaux(c.rgba, pres.j.rgba) }; }
  const o = { classe: 'd', plusProche: pres.j.nom, deltaE: arr(pres.dE, 1) };
  if (pres.dE <= SEUIL_B) { o.note = 'proche de ' + pres.j.nom + ' par la clarté, mais d’une autre teinte (un fond teinté vert, rose ou bleu) : pas le même rôle'; }
  const pk = JT.pkg.find(p => memes(p.rgba, c.rgba)); if (pk) { o.note = 'égale à ' + pk.nom + ', un jeton de packaging (jamais une couleur d’interface)'; }
  return o;
}
/** Une autre teinte : la couleur est teintée (chroma ≥ 2) et son angle de teinte s'écarte de plus de 40° de celui du jeton. */
function autreTeinte(x, y) {
  const [c1, h1] = teinte(x), [c2, h2] = teinte(y); let dh = Math.abs(h1 - h2); if (dh > 180) { dh = 360 - dh; }
  return c1 >= 2 && Math.max(c1, c2) >= 2.5 && dh > 40;
}
function plusProche(rgba, JT) {
  let best = null;
  for (const j of JT.J) { if (j.rgba[3] !== 1) { continue; } const dE = deltaE(rgba, j.rgba); if (!best || dE < best.dE) { best = { j, dE }; } }
  return best;
}
/* Le rôle : une couleur de texte prend un jeton de texte, de marque ou d'état ; un fond, une surface… Un jeton
 * d'identification (canal, graphique, levier) ne sert qu'à identifier : à vérifier à la main avant de le poser. */
function genre(prop) {
  if (/^(color|fill|stroke|-webkit-text-fill-color|caret-color|text-decoration(-color)?)$/.test(prop)) { return 'texte'; }
  if (/^background/.test(prop)) { return 'fond'; }
  if (/^(border|outline|column-rule)/.test(prop)) { return 'filet'; }
  if (/shadow/.test(prop)) { return 'ombre'; }
  if (prop.startsWith('--')) { return 'variable'; }
  return 'autre';
}
function role(k, g) {
  if (!k.famille || g === 'variable' || g === 'autre' || g === 'ombre') { return null; }
  if (k.famille === 'identification') { return 'jeton d’identification : à poser seulement si la règle identifie la même chose'; }
  if (g === 'texte' && (k.famille === 'surface' || k.famille === 'filet')) { return 'un jeton de ' + k.famille + ' pour un texte : rôle à vérifier'; }
  if (g === 'fond' && k.famille === 'filet') { return 'le jeton des filets pour un fond : rôle à vérifier'; }
  if (g === 'filet' && k.famille === 'surface') { return 'un jeton de surface pour un filet : rôle à vérifier'; }
  return null;
}

/* ---- 4. Les ombres --------------------------------------------------------------------------------------------- */
/* box-shadow, text-shadow, filter: drop-shadow(). Tout box-shadow n'est pas une ombre : le design system (§7.13) pose
 * un filet de tête collée en box-shadow, et un liseré (« inset 0 0 0 1px ») est une bordure qui ne décale rien. */
function ombre(prop, val) {
  if (/^none$/i.test(val)) { return { type: 'annulation', proposition: 'laisser (ce n’est pas une ombre : elle en retire une)' }; }
  const sans = val.replace(/rgba?\([^)]*\)|hsla?\([^)]*\)|var\([^)]*\)|#[0-9a-f]{3,8}/gi, ' ').replace(/\binset\b/gi, ' ');
  const n = (sans.match(/-?\d*\.?\d+(px|em|rem)?/g) || []).map(parseFloat), inset = /\binset\b/i.test(val);
  const [x, y, flou, etal] = [n[0] || 0, n[1] || 0, n[2] || 0, n[3] || 0];
  if (prop === 'text-shadow') { return { type: 'ombre de texte', flou, proposition: 'laisser : un texte blanc posé sur une photo ou sur l’image de l’appareil (lisibilité)' }; }
  if (/^0 1px 0 var\(--line\)$/.test(val.trim())) { return { type: 'filet de tête collée', proposition: 'laisser : la forme du design system (§7.13), déjà au jeton' }; }
  if (!flou && !x && !y && etal) { return { type: inset ? 'liseré (inset)' : 'liseré (contour)', proposition: 'laisser la forme (une bordure qui ne décale rien) ; sa couleur suit le classement a / b / c / d' }; }
  if (!flou && inset) { return { type: 'filet (inset)', proposition: 'laisser la forme ; sa couleur suit le classement' }; }
  if (/^0 1px 2px rgba\(0,\s*0,\s*0,\s*\.08\)$/.test(val.trim())) { return { type: 'ombre du design system', proposition: 'le jeton --shadow-seg (l’onglet choisi d’un sélecteur segmenté, §7.6), rendu inchangé' }; }
  return { type: 'ombre portée', flou, proposition: flou >= 18 ? 'le jeton --shadow-float, ou la retirer (§2 : « pas d’ombre »)' : 'la retirer au profit d’un filet --line (§2), ou le jeton --shadow-float' };
}

/* ---- 5. Le relevé ---------------------------------------------------------------------------------------------- */
function relever(texte) {
  const css = texte === undefined ? fs.readFileSync(path.join(RACINE, FEUILLE), 'utf8') : texte, JT = lireJetons(), R = regles(css);
  // Les classes que les scripts et les pages du dépôt écrivent : une règle dont la classe de bloc n'y est nulle part est sans doute morte.
  const scripts = ['panel/public', 'shared/public', 'consultant/public', 'marketing/public', 'formation/public'].flatMap(d => lister(d)).map(f => fs.readFileSync(path.join(RACINE, f), 'utf8')).join('\n');
  // Une classe composée dans le script ('ag-h' + n, `op-v3 ${k}`) n'y est pas en entier : on cherche alors son début suivi d'une couture.
  const cousue = c => { for (let i = c.length - 1; i >= 3; i--) { const d = c.slice(0, i); if (scripts.includes(d + "' +") || scripts.includes(d + "'+") || scripts.includes(d + '${') || scripts.includes(d + '" +')) { return true; } } return false; };
  const vue = {}; const ecrite = c => { if (!(c in vue)) { vue[c] = scripts.includes(c) || cousue(c); } return vue[c]; };
  const C = [], O = [];
  for (const r of R) {
    const [page, par] = pageDe(r);
    const bloc = r.section ? r.section.texte.replace(/\s+/g, ' ').replace(/^[-─=\s*]+/, '').slice(0, 110) : null;
    const tel = /(^|[\s,>+~])\.?(mob|db-mob)\b|\.mob\b/.test(r.sel) || /max-width:\s*(7\d\d|[1-6]\d\d)px/.test(r.media || '') || page.startsWith('Téléphone');
    const blocs = (r.sel.split(',')[0].match(/\.[a-zA-Z][\w-]*/g) || []).map(x => x.slice(1)).filter(x => !CONTEXTE.test(x) && x !== 'op-ds');
    const morte = blocs.length ? !ecrite(blocs[0]) : false;
    for (const d of r.decls) {
      const estOmbre = /^(box-shadow|text-shadow)$/.test(d.prop) || (d.prop === 'filter' && /drop-shadow/.test(d.val));
      const commun = { ligne: d.ligne, selecteur: r.sel, media: r.media || undefined, propriete: d.prop, page, page_par: par, bloc, telephone: tel || undefined, classe_introuvable: morte || undefined };
      if (estOmbre) { const om = ombre(d.prop, d.val); O.push(Object.assign({}, commun, { valeur: d.val }, om, om.type === 'ombre du design system' ? { propose: 'var(--shadow-seg)', _remp: { debut: d.debut, fin: d.fin, texte: 'var(--shadow-seg)' } } : {})); }
      for (const c of couleurs(d.val)) {
        const k = classer(c, JT), g = genre(d.prop);
        const repli = /var\(\s*--[\w-]+\s*,\s*$/.test(d.val.slice(0, c.i));          // « var(--green, #3f7a52) » : la couleur est le repli
        const o = Object.assign({}, commun, { valeur: c.texte, forme: c.forme, rgba: c.rgba, genre: g, classe: k.classe }, k);
        const pos = d.debut + c.i; o._pos = { debut: pos, fin: pos + c.texte.length };
        if (repli) {
          // Le repli d'une variable que global.css définit toujours ne sert jamais : le retirer ne change rien, quelle que soit sa valeur.
          const avant = d.val.slice(0, c.i), m = avant.match(/var\(\s*(--[\w-]+)(\s*,\s*)$/), nom = m[1], cible = JT.alias[nom] || nom, j = JT.J.find(x => x.nom === cible);
          o.repli_de = nom;
          if (JT.brut[nom] !== undefined) {
            const egal = !!(j && memes(j.rgba, c.rgba));
            Object.keys(o).forEach(x => { if (['jeton', 'deltaE', 'ecart', 'plusProche', 'base', 'alpha', 'derivee', 'teinte', 'mix', 'note', 'baseProche', 'famille'].includes(x)) { delete o[x]; } });
            Object.assign(o, { classe: 'a', jeton: nom, repli_egal: egal, propose: `var(${nom})`,
              note: egal ? 'le repli répète la valeur du jeton : à retirer' : 'le repli ne sert jamais (global.css définit ' + nom + ') : à retirer, même s’il ne vaut pas le jeton' });
            o._remp = { debut: pos - m[2].length, fin: pos + c.texte.length, texte: '' };
          }
        }
        if (!o._remp) {
          if (o.classe === 'a' || o.classe === 'b') { o.propose = `var(${o.jeton})`; }
          else if (o.teinte) { o.propose = `var(${o.teinte})`; o.jeton_neuf = true; }
          if (o.propose) { o._remp = { debut: pos, fin: pos + c.texte.length, texte: o.propose }; }
          if (o.mix) { o._mix = { debut: pos, fin: pos + c.texte.length, texte: o.mix }; }
        }
        const ro = role(o, g); if (ro && !o.repli_de) { o.role = ro; }
        if (estOmbre) { o.dans_ombre = true; }
        C.push(o);
      }
    }
  }
  return { css, JT, R, C, O };
}
function lister(d, acc = []) {
  const abs = path.join(RACINE, d); if (!fs.existsSync(abs)) { return acc; }
  for (const e of fs.readdirSync(abs, { withFileTypes: true })) {
    const rel = path.posix.join(d, e.name);
    if (e.isDirectory()) { if (!/^(node_modules|vendor|uploads|fonts|img|avatars)$/.test(e.name)) { lister(rel, acc); } }
    else if (/\.(js|html|php|mjs)$/.test(e.name)) { acc.push(rel); }
  }
  return acc;
}
/* ---- 6. Le garde-fou des pages faites ----------------------------------------------------------------------------- */
/* Une page faite ne garde en dur que : le blanc (et ses transparences), la transparence d'un jeton écrite avec les trois
 * nombres du jeton (classe c, hors valeurs dérivées qui ont leur jeton de teinte), et les valeurs de PERMISES : les
 * couleurs d'identification gardées exprès, notées ici quand la page est faite. Tout le reste est une couleur en dur de
 * trop : `node relever.cjs --faites "Produits,Concurrence"` sort en erreur et les liste. */
const PERMISES = {
  // Le voile de la fenêtre d'une catégorie (#db-pd .fi-voile) : presque celui du design system (rgba(24, 18, 20, 0.42)), mais le
  // rendu changerait. Il attend la décision sur les six voiles .fi-voile du dashboard, prise avec le bloc commun.
  Produits: ['rgba(34, 30, 26, 0.48)'],
};
function interdites(R, pages) {
  return R.C.filter(c => pages.includes(c.page) && c.classe !== 'blanc' && !(c.classe === 'c' && !c.derivee && !c.baseProche && c.base !== 'noir')
    && !(PERMISES[c.page] || []).includes(cleValeur(c)));
}
const cleValeur = c => c.rgba[3] === 1 ? enHex(c.rgba) : `rgba(${c.rgba[0]}, ${c.rgba[1]}, ${c.rgba[2]}, ${c.rgba[3]})`;

function resume() {
  const { css, JT, R, C, O } = relever();
  const horsBlanc = C.filter(c => c.classe !== 'blanc');
  const compter = (L, f) => L.reduce((o, x) => { const k = f(x); o[k] = (o[k] || 0) + 1; return o; }, {});
  // Le compte de l'audit se retrouve avec une recherche de texte : les hex hors #fff, commentaires compris.
  const hexTexte = (css.match(/#[0-9a-fA-F]{3,8}\b/g) || []);
  const pagesOrdre = PAGES.map(p => p[0]).filter(p => p !== 'commun').concat('commun');
  const pages = pagesOrdre.map(p => {
    const L = horsBlanc.filter(c => c.page === p), n = compter(L, c => c.classe), om = O.filter(o => o.page === p);
    return { page: p, couleurs: L.length, a: n.a || 0, b: n.b || 0, c: n.c || 0, d: n.d || 0, blanc: C.filter(c => c.page === p && c.classe === 'blanc').length,
      ombres: om.filter(o => o.type !== 'annulation').length, ombres_portees: om.filter(o => /ombre portée|ombre de texte/.test(o.type)).length,
      au_telephone: L.filter(c => c.telephone).length, classe_introuvable: L.filter(c => c.classe_introuvable).length };
  }).filter(p => p.couleurs || p.ombres);
  // Par valeur : combien de fois, où, et ce qui est proposé.
  const parV = {};
  for (const c of horsBlanc) { const k = cleValeur(c); const v = parV[k] = parV[k] || { valeur: k, fois: 0, classe: c.classe, jeton: c.jeton, base: c.base, alpha: c.alpha, deltaE: c.deltaE, ecart: c.ecart, derivee: c.derivee, teinte: c.teinte, plusProche: c.plusProche, note: c.note, ecrite: {}, pages: {}, genres: {} };
    v.fois++; v.ecrite[c.valeur] = (v.ecrite[c.valeur] || 0) + 1; v.pages[c.page] = (v.pages[c.page] || 0) + 1; v.genres[c.genre] = (v.genres[c.genre] || 0) + 1; }
  const valeurs = Object.values(parV).sort((x, y) => x.classe.localeCompare(y.classe) || y.fois - x.fois || x.valeur.localeCompare(y.valeur));
  const cl = compter(horsBlanc, c => c.classe), om = compter(O, o => o.type);
  return {
    feuille: FEUILLE, sha1: crypto.createHash('sha1').update(css).digest('hex'), lignes: css.split('\n').length - 1, regles: R.length, seuil_b_deltaE2000: SEUIL_B,
    comptes: {
      audit_05_12: { couleurs_hors_blanc: 422, ombres: 44 },
      recherche_de_texte: { hex_hors_blanc: hexTexte.filter(h => !/^#(fff|ffffff)$/i.test(h)).length, box_shadow: (css.match(/box-shadow/g) || []).length, text_shadow: (css.match(/text-shadow/g) || []).length,
        note: 'comme l’audit : une recherche de texte, commentaires compris, sans les rgb() / rgba()' },
      couleurs: { toutes: C.length, blanc: C.length - horsBlanc.length, hors_blanc: horsBlanc.length, par_forme: compter(horsBlanc, c => c.forme), valeurs_distinctes: valeurs.length,
        dans_une_ombre: horsBlanc.filter(c => c.dans_ombre).length, replis_de_var: horsBlanc.filter(c => c.repli_de).length, au_telephone: horsBlanc.filter(c => c.telephone).length,
        classe_introuvable: horsBlanc.filter(c => c.classe_introuvable).length },
      classement: { a: cl.a || 0, b: cl.b || 0, c: cl.c || 0, d: cl.d || 0,
        a_dont_repli_de_var: horsBlanc.filter(c => c.classe === 'a' && c.repli_de).length, a_dont_role_a_verifier: horsBlanc.filter(c => c.classe === 'a' && c.role).length,
        b_deltaE_jusqu_a_1: horsBlanc.filter(c => c.classe === 'b' && c.deltaE <= 1).length, b_deltaE_1_a_2: horsBlanc.filter(c => c.classe === 'b' && c.deltaE > 1 && c.deltaE <= 2).length,
        b_deltaE_2_a_5: horsBlanc.filter(c => c.classe === 'b' && c.deltaE > 2).length, b_dont_role_a_verifier: horsBlanc.filter(c => c.classe === 'b' && c.role).length,
        c_derivees_du_design_system: horsBlanc.filter(c => c.classe === 'c' && c.derivee).length, c_jeton_autre_opacite: horsBlanc.filter(c => c.classe === 'c' && !c.derivee && c.base && !c.baseProche && !/^(blanc|noir)$/.test(c.base)).length,
        c_base_proche_d_un_jeton: horsBlanc.filter(c => c.classe === 'c' && c.baseProche).length,
        c_blanc: horsBlanc.filter(c => c.classe === 'c' && c.base === 'blanc').length, c_noir: horsBlanc.filter(c => c.classe === 'c' && c.base === 'noir').length,
        d_a_moins_de_10_d_un_gris_du_systeme: horsBlanc.filter(c => c.classe === 'd' && !c.derivee && c.deltaE <= 10 && /^--(ink|muted-2|muted|faint|paper|table-head|total-line|chip|line)$/.test(c.plusProche || '')).length,
        d_derivees_du_design_system: horsBlanc.filter(c => c.classe === 'd' && c.derivee).length, d_valeurs_distinctes: valeurs.filter(v => v.classe === 'd').length, d_valeurs_5_fois_et_plus: valeurs.filter(v => v.classe === 'd' && v.fois >= 5).length },
      ombres: { declarations: O.length, par_type: om, hors_annulations: O.filter(o => o.type !== 'annulation').length },
    },
    pages, valeurs,
    jetons: JT.J.map(j => ({ nom: j.nom, famille: j.famille, valeur: j.valeur })),
    derivees_du_design_system: DERIVEES.map(d => ({ valeur: d.rgba[3] === 1 ? enHex(d.rgba) : `rgba(${d.rgba.join(', ')})`, role: d.role, jeton_de_teinte_propose: d.teinte })),
    couleurs: C.map(nettoyer), ombres: O.map(nettoyer),
    autres_feuilles: autresFeuilles(JT),
  };
}
const nettoyer = o => { const x = {}; for (const k of Object.keys(o)) { if (o[k] !== undefined && o[k] !== null && k !== 'famille' && k[0] !== '_') { x[k] = o[k]; } } return x; };
/** Les autres feuilles du dashboard, pour mesure : la décision 24 ne porte que sur dashboard.css. */
function autresFeuilles(JT) {
  const d = 'panel/public/dashboard';
  return fs.readdirSync(path.join(RACINE, d)).filter(f => f.endsWith('.css') && f !== 'dashboard.css').sort().map(f => {
    const R = regles(fs.readFileSync(path.join(RACINE, d, f), 'utf8')); const n = { a: 0, b: 0, c: 0, d: 0 }; let om = 0;
    R.forEach(r => r.decls.forEach(x => { if (/^(box-shadow|text-shadow)$/.test(x.prop) && ombre(x.prop, x.val).type !== 'annulation') { om++; } couleurs(x.val).forEach(c => { const k = classer(c, JT).classe; if (k !== 'blanc') { n[k]++; } }); }));
    return { feuille: f, couleurs_hors_blanc: n.a + n.b + n.c + n.d, a: n.a, b: n.b, c: n.c, d: n.d, ombres: om };
  });
}

module.exports = { relever, resume, lireJetons, classer, pageDe, ombre, interdites, DERIVEES, PERMISES, RACINE, FEUILLE, JETONS_CSS, cleValeur, genre, role, SEUIL_B };
if (require.main === module && process.argv.includes('--faites')) {
  const pages = (process.argv[process.argv.indexOf('--faites') + 1] || '').split(',').map(x => x.trim()).filter(Boolean), L = interdites(relever(), pages);
  L.forEach(c => console.log(`${FEUILLE}:${c.ligne}  ${c.selecteur} { ${c.propriete}: ${c.valeur} }  [${c.page}, classe ${c.classe}${c.propose ? ' → ' + c.propose : ''}]`));
  console.log(L.length ? `${L.length} couleur(s) en dur dans une page faite (${pages.join(', ')})` : `aucune couleur en dur de trop dans : ${pages.join(', ')}`);
  process.exit(L.length ? 1 : 0);
} else if (require.main === module) {
  // Les longues listes : un objet par ligne (le fichier se lit et se compare ligne à ligne).
  const r = resume(), sortie = path.join(__dirname, 'releve.json'), LISTES = ['pages', 'valeurs', 'jetons', 'derivees_du_design_system', 'couleurs', 'ombres', 'autres_feuilles'];
  const texte = '{\n' + Object.keys(r).map(k => ' ' + JSON.stringify(k) + ': ' + (LISTES.includes(k) ? '[\n' + r[k].map(x => '  ' + JSON.stringify(x)).join(',\n') + '\n ]' : JSON.stringify(r[k], null, 1).replace(/\n/g, '\n '))).join(',\n') + '\n}\n';
  JSON.parse(texte);
  if (process.argv.includes('--verifier')) {
    const ok = fs.existsSync(sortie) && fs.readFileSync(sortie, 'utf8') === texte;
    console.log(ok ? 'releve.json est à jour' : 'releve.json ne correspond plus à dashboard.css : relancer relever.cjs'); process.exit(ok ? 0 : 1);
  }
  fs.writeFileSync(sortie, texte);
  const c = r.comptes;
  console.log(`${r.feuille} : ${r.lignes} lignes, ${r.regles} règles`);
  console.log(`recherche de texte (comme l'audit) : ${c.recherche_de_texte.hex_hors_blanc} hex hors blanc, ${c.recherche_de_texte.box_shadow} box-shadow (audit : 422 et 44)`);
  console.log(`couleurs en dur : ${c.couleurs.toutes}, dont ${c.couleurs.blanc} blancs ; hors blanc ${c.couleurs.hors_blanc} en ${c.couleurs.valeurs_distinctes} valeurs`, JSON.stringify(c.couleurs.par_forme));
  console.log('classement :', JSON.stringify(c.classement));
  console.log('ombres :', JSON.stringify(c.ombres));
  console.table(r.pages.map(p => ({ page: p.page, couleurs: p.couleurs, a: p.a, b: p.b, c: p.c, d: p.d, ombres: p.ombres, portées: p.ombres_portees, tél: p.au_telephone, introuvable: p.classe_introuvable })));
}
