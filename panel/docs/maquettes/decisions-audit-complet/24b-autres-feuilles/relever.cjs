/* Décision 24b de l'audit complet (09/12/2026, Sam : « oui fais les autres feuilles aussi ») : les couleurs et les ombres
 * écrites en dur dans les AUTRES feuilles du dashboard (panel/public/dashboard/*.css, sauf dashboard.css, close en 24).
 * La méthode et le classement sont ceux de la décision 24 : ce script réutilise ../24-couleurs-ombres-en-dur/css.cjs (la
 * lecture d'une feuille, le ΔE 2000) et relever.cjs (le classement a / b / c / d, les ombres, le rôle). Il ne fait que LIRE
 * le dépôt et écrit releve.json à côté de lui : chaque couleur en dur, feuille par feuille, avec sa ligne, son sélecteur,
 * sa propriété, sa classe, son jeton (ou le plus proche), son ΔE, son rôle et ce qui est proposé ; puis les ombres.
 *   a  égale à un jeton de global.css (ou le repli d'une variable que global.css définit)  → le jeton, rendu inchangé ;
 *   b  très proche d'un jeton (ΔE ≤ 5)  → le jeton si ΔE ≤ 2 et qu'il a le rôle ; sinon la planche, pour Sam ;
 *   c  un jeton (le blanc, le noir) en transparence  → son jeton de teinte s'il en a un, sinon laissée en rgba() ;
 *   d  sans jeton  → gardée (identification, dans les PERMISES de la feuille), ou ramenée au gris du système comme un b.
 *   node …/24b-autres-feuilles/relever.cjs                 (lit l'arbre, écrit releve.json)
 *   AVANT=7d9b3ab68 node …/24b-autres-feuilles/relever.cjs  (lit les feuilles au commit donné : l'état de l'étude)
 *   AVANT=7d9b3ab68 node …/relever.cjs --verifier           (n'écrit rien ; sort en erreur si releve.json ne dit plus la même chose) */
'use strict';
const fs = require('fs'), path = require('path'), crypto = require('crypto'), { execFileSync } = require('child_process');
const D24 = path.join(__dirname, '../24-couleurs-ombres-en-dur');
const { regles, couleurs, deltaE } = require(path.join(D24, 'css.cjs'));
const { lireJetons, classer, ombre, genre, role, RACINE, cleValeur, SEUIL_B } = require(path.join(D24, 'relever.cjs'));
const DOSSIER = 'panel/public/dashboard', AVANT = process.env.AVANT || null;

/** Les trois lots, sur des feuilles disjointes (la consigne du 09/12/2026). Une feuille non nommée est au lot C. */
const LOTS = {
  A: ['equipe', 'boite', 'coffre', 'parametres', 'tresorerie', 'automatisations', 'reglages', 'redevances', 'achats', 'production-tfb', 'concurrents', 'livraison', 'preparation'],
  B: ['catalogue', 'commandes', 'offres', 'clients', 'bundles', 'marketing', 'bon', 'qrcodes', 'boutique', 'analyse', 'rapports'],
  C: ['formation', 'seformer', 'tutos', 'barre', 'doc', 'api-index'],
};
const lotDe = f => Object.keys(LOTS).find(l => LOTS[l].includes(f)) || 'C';

const git = (args) => execFileSync('git', ['-C', RACINE].concat(args), { encoding: 'utf8', maxBuffer: 64e6 });
function feuilles() {
  const L = AVANT ? git(['ls-tree', '--name-only', AVANT, DOSSIER + '/']).split('\n').map(x => path.posix.basename(x)) : fs.readdirSync(path.join(RACINE, DOSSIER));
  return L.filter(f => f.endsWith('.css') && f !== 'dashboard.css').map(f => f.slice(0, -4)).sort();
}
const lire = f => AVANT ? git(['show', `${AVANT}:${DOSSIER}/${f}.css`]) : fs.readFileSync(path.join(RACINE, DOSSIER, f + '.css'), 'utf8');

/* Les classes que les scripts et les pages du dépôt écrivent (comme relever.cjs de 24) : une règle dont la classe de bloc
 * n'y est nulle part est sans doute morte. Un indice : la preuve est un git grep sur tout le dépôt (NOTE.md). */
function ecritures() {
  const lister = (d, acc = []) => {
    const abs = path.join(RACINE, d); if (!fs.existsSync(abs)) { return acc; }
    for (const e of fs.readdirSync(abs, { withFileTypes: true })) {
      const rel = path.posix.join(d, e.name);
      if (e.isDirectory()) { if (!/^(node_modules|vendor|uploads|fonts|img|avatars)$/.test(e.name)) { lister(rel, acc); } }
      else if (/\.(js|html|php|mjs)$/.test(e.name)) { acc.push(rel); }
    }
    return acc;
  };
  const t = ['panel/public', 'panel/src', 'shared/public', 'shared/src', 'consultant/public', 'marketing/public', 'formation/public'].flatMap(d => lister(d)).map(f => fs.readFileSync(path.join(RACINE, f), 'utf8')).join('\n');
  const cousue = c => { for (let i = c.length - 1; i >= 3; i--) { const d = c.slice(0, i); if (t.includes(d + "' +") || t.includes(d + "'+") || t.includes(d + '${') || t.includes(d + '" +')) { return true; } } return false; };
  const vue = {}; return c => { if (!(c in vue)) { vue[c] = t.includes(c) || cousue(c); } return vue[c]; };
}
const CONTEXTE = /^(on|off|ok|ko|wa|sel|ouv|nv|mob|is-on|open|actif|vide|p|n|x|b|c|d|t|v|l|r|k|h|e|a|s|g|o|w)$/;

const arr = (x, n = 1) => Math.round(x * Math.pow(10, n)) / Math.pow(10, n);
const surBlanc = (c, a) => c.slice(0, 3).map(v => Math.round(a * v + (1 - a) * 255)).concat(1);
const ENCRE = [28, 26, 23];
/** Les fonds réels connus d'une transparence posée ailleurs que sur blanc : le ΔE est alors le plus grand sur ces fonds.
 *  Les couvertures des manuels (formation.js, MANUELS : le fond de chaque couverture, écrit dans le style de l'élément). */
const COUVERTURES = ['#8D1D2C', '#222222', '#78554B', '#F2C9A0', '#EAE4DC', '#F5EFE4'];
const FONDS = { 'formation.css|.fs-man-c': COUVERTURES, 'formation.css|.fs-man-c:hover': COUVERTURES };
const hexRgb = h => [1, 3, 5].map(i => parseInt(h.slice(i, i + 2), 16));
const sur = (c, a, f) => c.slice(0, 3).map((v, i) => Math.round(a * v + (1 - a) * f[i])).concat(1);

/** Ce qui est proposé pour une couleur, selon sa classe (la méthode de 24, NOTE.md › Proposé). */
function proposer(o, JT) {
  const existe = n => JT.brut[n] !== undefined;
  if (o.repli_de) { return { faire: 'coder', propose: `var(${o.repli_de})`, pourquoi: 'le repli d’une variable que global.css définit toujours : retiré, rendu inchangé' }; }
  if (o.classe === 'a') { return { faire: 'coder', propose: `var(${o.jeton})`, pourquoi: 'égale au jeton : rendu inchangé' + (o.role ? ' ; ' + o.role : '') }; }
  if (o.teinte) {
    if (existe(o.teinte)) { return { faire: 'coder', propose: `var(${o.teinte})`, pourquoi: 'couleur dérivée du design system (§3), son jeton de teinte : rendu inchangé' }; }
    return { faire: 'garder', pourquoi: 'couleur dérivée du design system (§3, « ' + o.derivee + ' ») sans jeton : une opacité d’un jeton, laissée en rgba()' };
  }
  if (o.classe === 'b') {
    if (o.deltaE <= 2 && !o.role) { return { faire: 'coder', propose: `var(${o.jeton})`, pourquoi: `presque le jeton (ΔE ${o.deltaE} ≤ 2), du même rôle` }; }
    if (o.deltaE <= 2) { return { faire: 'garder', pourquoi: `presque ${o.jeton} (ΔE ${o.deltaE}), mais ${o.role} : non codé` }; }
    return { faire: 'planche', propose: `var(${o.jeton})`, pourquoi: `presque ${o.jeton}, mais l’écart se verrait (ΔE ${o.deltaE} > 2) : montré à Sam` };
  }
  if (o.classe === 'c') {
    if (o.base === 'blanc') { return { faire: 'garder', pourquoi: 'le blanc en transparence' }; }
    if (o.base === 'noir' && o.propriete === 'text-shadow') { return { faire: 'garder', pourquoi: 'l’ombre d’un texte blanc posé sur une photo : gardée (Sam, décision 24 : « les textes sur photo gardent leur ombre »), dans les PERMISES' }; }
    if (o.base === 'noir' && o.deltaE_encre_sur_fond !== undefined) {
      const r = `rgba(${ENCRE.join(', ')}, ${o.alpha})`;
      return o.deltaE_encre_sur_fond <= 2 ? { faire: 'coder', propose: r, pourquoi: `le noir pur en transparence → l’encre à la même opacité, ΔE ${o.deltaE_encre_sur_fond} au plus sur ses fonds réels` }
        : { faire: 'planche', propose: r, pourquoi: `le noir en transparence → l’encre à la même opacité : ΔE ${o.deltaE_encre_sur_fond} au plus sur ses fonds réels (${o.fonds.join(', ')}), se verrait : montré à Sam` };
    }
    if (o.base === 'noir') {
      const r = `rgba(${ENCRE.join(', ')}, ${o.alpha})`;
      return o.deltaE_encre_sur_blanc <= 2 ? { faire: 'coder', propose: r, pourquoi: `le noir pur en transparence (§2 : jamais de noir pur) → l’encre à la même opacité, ΔE ${o.deltaE_encre_sur_blanc} posé sur blanc (à revoir sur le fond réel)` }
        : { faire: 'planche', propose: r, pourquoi: `le noir en transparence → l’encre à la même opacité : ΔE ${o.deltaE_encre_sur_blanc} posé sur blanc, se verrait (ou une ombre sur photo : gardée, Sam)` };
    }
    if (o.baseProche) {
      const j = JT.J.find(x => x.nom === o.base), r = `rgba(${j.rgba.slice(0, 3).join(', ')}, ${o.alpha})`;
      return o.deltaE_sur_blanc <= 2 ? { faire: 'coder', propose: r, pourquoi: `la transparence d’un presque ${o.base} → les trois nombres du jeton, ΔE ${o.deltaE_sur_blanc} posé sur blanc` }
        : { faire: 'planche', propose: r, pourquoi: `la transparence d’un presque ${o.base} : ΔE ${o.deltaE_sur_blanc} posé sur blanc, se verrait` };
    }
    return { faire: 'garder', pourquoi: `une autre opacité de ${o.base}, écrite avec les trois nombres du jeton (pas de color-mix)` };
  }
  return { faire: 'garder', pourquoi: 'sans jeton : identification gardée (PERMISES de la feuille), ou un gris ramené au système comme un b, dans le lot de la feuille' + (o.note ? ' ; ' + o.note : '') };
}

function releverFeuille(f, JT, ecrite) {
  const css = lire(f), R = regles(css), C = [], O = [];
  for (const r of R) {
    const bloc = r.section ? r.section.texte.replace(/\s+/g, ' ').replace(/^[-─=\s*]+/, '').slice(0, 110) : null;
    const classes = (r.sel.split(',')[0].match(/\.[a-zA-Z][\w-]*/g) || []).map(x => x.slice(1)).filter(x => !CONTEXTE.test(x));
    const morte = classes.length ? !ecrite(classes[0]) : false;
    for (const d of r.decls) {
      const estOmbre = /^(box-shadow|text-shadow)$/.test(d.prop) || (d.prop === 'filter' && /drop-shadow/.test(d.val));
      const commun = { feuille: f + '.css', lot: lotDe(f), ligne: d.ligne, selecteur: r.sel, media: r.media || undefined, propriete: d.prop, bloc, classe_introuvable: morte || undefined };
      if (estOmbre) { O.push(Object.assign({}, commun, { valeur: d.val }, ombre(d.prop, d.val))); }
      for (const c of couleurs(d.val)) {
        const k = classer(c, JT), g = genre(d.prop);
        const o = Object.assign({}, commun, { valeur: c.texte, forme: c.forme, rgba: c.rgba, genre: g }, k);
        const m = d.val.slice(0, c.i).match(/var\(\s*(--[\w-]+)\s*,\s*$/);
        if (m && JT.brut[m[1]] !== undefined) {       // le repli d'une variable que global.css définit : il ne sert jamais
          ['jeton', 'deltaE', 'ecart', 'plusProche', 'base', 'alpha', 'derivee', 'teinte', 'mix', 'note', 'baseProche', 'famille'].forEach(x => delete o[x]);
          Object.assign(o, { classe: 'a', repli_de: m[1], jeton: m[1] });
        }
        if (o.classe === 'c' && o.base === 'noir') {
          o.deltaE_encre_sur_blanc = arr(deltaE(surBlanc([0, 0, 0], o.alpha), surBlanc(ENCRE, o.alpha)));
          const fonds = FONDS[f + '.css|' + r.sel];
          if (fonds) { o.fonds = fonds; o.deltaE_encre_sur_fond = arr(Math.max(...fonds.map(h => deltaE(sur([0, 0, 0], o.alpha, hexRgb(h)), sur(ENCRE, o.alpha, hexRgb(h)))))); }
        }
        if (o.classe === 'c' && o.baseProche) { const j = JT.J.find(x => x.nom === o.base); o.deltaE_sur_blanc = arr(deltaE(surBlanc(c.rgba, o.alpha), surBlanc(j.rgba, o.alpha))); }
        const ro = role(o, g); if (ro && !o.repli_de) { o.role = ro; }
        if (estOmbre) { o.dans_ombre = true; }
        if (o.classe !== 'blanc') { Object.assign(o, proposer(o, JT)); }
        delete o.famille; delete o.mix;
        C.push(o);
      }
    }
  }
  const sans = css.replace(/\/\*[\s\S]*?\*\//g, '');
  return { css, R, C, O, color_mix: (sans.match(/color-mix\(/g) || []).length, imprime: /@media\s+print|@page|\d(\.\d+)?mm\b/.test(sans) };
}

function resume() {
  const JT = lireJetons(), ecrite = ecritures(), F = [], C = [], O = [];
  for (const f of feuilles()) {
    const x = releverFeuille(f, JT, ecrite), hb = x.C.filter(c => c.classe !== 'blanc'), n = k => hb.filter(c => c.classe === k).length;
    F.push({ feuille: f + '.css', lot: lotDe(f), sha1: crypto.createHash('sha1').update(x.css).digest('hex'), regles: x.R.length,
      couleurs: hb.length, a: n('a'), b: n('b'), c: n('c'), d: n('d'), blanc: x.C.length - hb.length,
      a_replis: hb.filter(c => c.repli_de).length, b_jusqu_a_2: hb.filter(c => c.classe === 'b' && c.deltaE <= 2).length, b_plus_de_2: hb.filter(c => c.classe === 'b' && c.deltaE > 2).length,
      c_derivees: hb.filter(c => c.derivee).length, c_noir: hb.filter(c => c.base === 'noir').length,
      a_coder: hb.filter(c => c.faire === 'coder').length, planche: hb.filter(c => c.faire === 'planche').length, garder: hb.filter(c => c.faire === 'garder').length,
      ombres: x.O.filter(o => o.type !== 'annulation').length, ombres_portees: x.O.filter(o => /ombre portée|ombre de texte/.test(o.type)).length,
      classe_introuvable: hb.filter(c => c.classe_introuvable).length, color_mix: x.color_mix, imprime: x.imprime || undefined });
    C.push(...x.C.filter(c => c.classe !== 'blanc')); O.push(...x.O);
  }
  const somme = (L, k) => L.reduce((s, x) => s + (x[k] || 0), 0), CH = ['couleurs', 'a', 'b', 'c', 'd', 'blanc', 'a_replis', 'b_jusqu_a_2', 'b_plus_de_2', 'c_derivees', 'c_noir', 'a_coder', 'planche', 'garder', 'ombres', 'ombres_portees', 'color_mix'];
  const tot = L => CH.reduce((o, k) => { o[k] = somme(L, k); return o; }, {});
  const lots = ['A', 'B', 'C'].map(l => Object.assign({ lot: l, feuilles: F.filter(x => x.lot === l).length }, tot(F.filter(x => x.lot === l))));
  return {
    decision: '24b, 09/12/2026 : Sam, « oui fais les autres feuilles aussi »', avant: AVANT || 'l’arbre', dossier: DOSSIER, seuil_b_deltaE2000: SEUIL_B,
    comptes: Object.assign({ feuilles: F.length }, tot(F), { recherche_de_texte_hex_hors_blanc: feuilles().reduce((s, f) => s + (lire(f).match(/#[0-9a-fA-F]{3,8}\b/g) || []).filter(h => !/^#(fff|ffffff)$/i.test(h)).length, 0) }),
    lots, feuilles: F, couleurs: C, ombres: O,
  };
}

module.exports = { resume, releverFeuille, LOTS, lotDe, feuilles };
if (require.main === module) {
  const r = resume(), sortie = path.join(__dirname, 'releve.json'), LISTES = ['lots', 'feuilles', 'couleurs', 'ombres'];
  const net = x => JSON.parse(JSON.stringify(x));
  const texte = '{\n' + Object.keys(r).map(k => ' ' + JSON.stringify(k) + ': ' + (LISTES.includes(k) ? '[\n' + r[k].map(x => '  ' + JSON.stringify(net(x))).join(',\n') + '\n ]' : JSON.stringify(r[k], null, 1).replace(/\n/g, '\n '))).join(',\n') + '\n}\n';
  JSON.parse(texte);
  if (process.argv.includes('--verifier')) {
    const ok = fs.existsSync(sortie) && fs.readFileSync(sortie, 'utf8') === texte;
    console.log(ok ? 'releve.json est à jour' : 'releve.json ne correspond plus aux feuilles : relancer relever.cjs (avec le même AVANT)'); process.exit(ok ? 0 : 1);
  }
  fs.writeFileSync(sortie, texte);
  console.log(`${r.comptes.feuilles} feuilles (${r.avant}) : ${r.comptes.couleurs} couleurs en dur hors blanc (+ ${r.comptes.blanc} blancs) ; recherche de texte : ${r.comptes.recherche_de_texte_hex_hors_blanc} hex hors blanc`);
  console.table(r.lots);
  console.table(r.feuilles.map(f => ({ feuille: f.feuille, lot: f.lot, couleurs: f.couleurs, a: f.a, b: f.b, c: f.c, d: f.d, coder: f.a_coder, planche: f.planche, garder: f.garder, ombres: f.ombres, mix: f.color_mix, imprime: f.imprime ? 'oui' : '' })));
}
