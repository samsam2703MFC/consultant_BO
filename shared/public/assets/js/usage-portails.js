/*
 * L'écran « Usage des portails » (17/12/2026, docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md) :
 * ce qui range les écrans comptés d'un portail sous les entrées de son rail déclaré. Fonction pure, sans DOM.
 * Test : node shared/bin/tests_usage_ecran.cjs
 */

/** Le groupe des écrans comptés qu'aucune entrée déclarée ne porte (un écran ouvert par un lien, un signet). */
export const HORS_DU_RAIL = 'Hors du rail';

/**
 * Le rail d'un portail : tel que le rend GET /ecrans/vues (un objet par id, {label, groupe, ecrans, ordre, vu}) ou en
 * liste [{id, label, groupe, ecrans}] ; rendu en liste rangée par `ordre` (l'ordre de la liste quand il manque).
 */
function railListe(rail) {
  if (!rail || typeof rail !== 'object') { return []; }
  const l = Array.isArray(rail)
    ? rail.filter(e => e && e.id != null).map((e, i) => Object.assign({ ordre: i }, e))
    : Object.keys(rail).filter(id => rail[id] && typeof rail[id] === 'object')
      .map((id, i) => Object.assign({ ordre: i }, rail[id], { id }));
  return l.map((e, i) => ({ e, i }))
    .sort((a, b) => ((Number(a.e.ordre) || 0) - (Number(b.e.ordre) || 0)) || (a.i - b.i))
    .map(x => x.e);
}

/**
 * Une ligne par entrée du rail, groupée comme le rail, et les écrans comptés hors rail en dernier groupe.
 *
 *   rail     : le rail déclaré du portail (objet par id ou liste) ;
 *   ecrans   : [{ecran, total, personnes?, dernier?}] de GET /ecrans/vues ;
 *   portail  : la clé du portail ; pour `pilotage` la clé d'écran est l'id seul, pour les autres le préfixe
 *              `<portail>-` est retiré avant de rapprocher ;
 *   acteurs  : {ecran: {acteur: n}} (facultatif) — les personnes d'une entrée à onglets sont alors distinctes ; sans
 *              eux, c'est le plus grand nombre de personnes d'un de ses onglets (un minimum sûr).
 *
 * Une entrée peut nommer, parmi ses écrans, ses écrans alias (`alias` : Catalogue › anaprod, Visites › suiviTablette,
 * relecture finale du 17/12/2026) : ils comptent pour elle comme les autres, mais ne sont pas des onglets — ils n'ont
 * une ligne dessous que s'ils sont ouverts. Un acteur vide (une ligne comptée sans nom) n'est personne.
 *
 * Retour : [{groupe, id, label, total, personnes, dernier, onglets: [{ecran, total, label?}]}]. L'id d'une entrée compte
 * toujours parmi ses écrans (17/12/2026 : « Tous les postes » de Troop déclare les pages des postes, sa propre page ne
 * tombe pas « Hors du rail ») ; le total d'une entrée est la somme de son id et de ses écrans. `onglets` ne liste que
 * les entrées qui ont d'autres écrans que leur id : chaque écran déclaré (l'id compris s'il est déclaré, comme
 * `completude` « Jauges »), même à 0 ; l'id NON déclaré seulement s'il est compté, au libellé de l'entrée (une entrée à
 * onglets du Pilotage, dont l'id n'est jamais un écran, n'a pas de ligne de plus). Dans un
 * groupe, les entrées se rangent par ouvertures (à égalité, l'ordre du rail) ; les groupes gardent l'ordre du rail.
 */
export function usageLignes(rail, ecrans, portail = 'pilotage', acteurs = null) {
  const prefixe = portail && portail !== 'pilotage' ? portail + '-' : '';
  const compte = {};
  const cleBrute = {};
  (Array.isArray(ecrans) ? ecrans : []).forEach(x => {
    if (!x || x.ecran == null) { return; }
    const brute = String(x.ecran);
    const k = prefixe && brute.indexOf(prefixe) === 0 ? brute.slice(prefixe.length) : brute;
    const c = compte[k] || (compte[k] = { total: 0, personnes: 0, dernier: null });
    c.total += Number(x.total) || 0;
    c.personnes = Math.max(c.personnes, Number(x.personnes) || 0);
    if (x.dernier && (!c.dernier || x.dernier > c.dernier)) { c.dernier = String(x.dernier); }
    (cleBrute[k] = cleBrute[k] || []).push(brute);
  });

  // Les acteurs d'une clé brute, sans l'acteur vide ni fait d'espaces.
  const nommes = b => Object.keys((acteurs || {})[b] || {}).filter(a => a.trim() !== '');

  const portes = new Set();
  const groupes = [];
  const parGroupe = {};
  railListe(rail).forEach(e => {
    const id = String(e.id);
    const alias = new Set((Array.isArray(e.alias) ? e.alias.map(String) : []).filter(Boolean));
    const liste = (Array.isArray(e.ecrans) ? e.ecrans.map(String) : []).filter(Boolean);
    const autres = [...new Set(liste.concat([...alias]))].filter(k => k !== id);
    const siens = [id, ...autres];
    siens.forEach(k => portes.add(k));
    let total = 0, personnes = 0, dernier = null;
    const qui = new Set();
    siens.forEach(k => {
      const c = compte[k];
      if (!c) { return; }
      total += c.total;
      personnes = Math.max(personnes, c.personnes);
      if (c.dernier && (!dernier || c.dernier > dernier)) { dernier = c.dernier; }
      (cleBrute[k] || []).forEach(b => nommes(b).forEach(a => qui.add(a)));
    });
    // L'union des acteurs des onglets n'est jamais sous le plus grand d'entre eux.
    personnes = Math.max(personnes, qui.size);
    const label = String(e.label || id);
    // Les onglets déclarés, toujours (à 0 en gris s'ils ne sont jamais ouverts), sous leur nom d'écran ; les alias et
    // l'id ajouté par la règle (absent de la liste déclarée), seulement s'ils sont comptés — l'id au libellé de l'entrée.
    // Pas de lignes dessous tant que l'entrée n'a ni autre onglet que son id, ni alias ouvert.
    const total0 = k => (compte[k] ? compte[k].total : 0);
    const tabs = [...new Set(liste)].filter(k => !alias.has(k));
    const aliasOuverts = [...alias].filter(k => k !== id && compte[k]);
    const onglets = !tabs.some(k => k !== id) && !aliasOuverts.length ? []
      : tabs.map(k => ({ ecran: k, total: total0(k) }))
        .concat(aliasOuverts.map(k => ({ ecran: k, total: total0(k) })))
        .concat(liste.indexOf(id) < 0 && compte[id] ? [{ ecran: id, label, total: total0(id) }] : [])
        .sort((a, b) => b.total - a.total);
    const groupe = String(e.groupe == null ? '' : e.groupe);
    if (!parGroupe[groupe]) { parGroupe[groupe] = []; groupes.push(groupe); }
    parGroupe[groupe].push({ groupe, id, label, total, personnes, dernier, onglets });
  });

  const out = [];
  groupes.forEach(g => {
    parGroupe[g].map((l, i) => ({ l, i })).sort((a, b) => (b.l.total - a.l.total) || (a.i - b.i))
      .forEach(x => out.push(x.l));
  });
  Object.keys(compte).filter(k => !portes.has(k))
    .sort((a, b) => (compte[b].total - compte[a].total) || (a < b ? -1 : 1))
    .forEach(k => {
      const c = compte[k];
      const qui = new Set();
      (cleBrute[k] || []).forEach(b => nommes(b).forEach(a => qui.add(a)));
      out.push({ groupe: HORS_DU_RAIL, id: k, label: k, total: c.total,
        personnes: Math.max(c.personnes, qui.size), dernier: c.dernier, onglets: [] });
    });
  return out;
}

/**
 * Le CSV de l'export (relecture finale du 17/12/2026) : chaque cellule entre guillemets, séparées par « ; », lignes en
 * CRLF. Une cellule qui commence par = + - @, une tabulation ou un retour chariot est préfixée d'une apostrophe : un
 * libellé de bouton ou un nom ne devient jamais une formule dans le tableur qui ouvre le fichier.
 */
export function usageCsv(table) {
  const cellule = v => {
    const t = v == null ? '' : String(v);
    return '"' + (/^[=+\-@\t\r]/.test(t) ? "'" + t : t).replace(/"/g, '""') + '"';
  };
  return (Array.isArray(table) ? table : []).map(r => (Array.isArray(r) ? r : []).map(cellule).join(';')).join('\r\n');
}
