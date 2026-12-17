/*
 * Module Formation — le PORTAIL DE FORMATION restructuré (06/11/2026).
 *
 * Client : « le portail est très compliqué à comprendre ; le restructurer : 1. les formations (pré-ouverture,
 * ouverture, continue) ; les métiers sont des postes ; les compétences sont liées aux formations ; les SOP sont pour
 * le manuel opérationnel » ; maquette validée (docs/maquettes/portail-formation/), puis « 21 formations sans phase :
 * mets-les dans les phases nécessaires · Ouverture = la période de lancement, avec le suivi des KPI et le
 * développement commercial · le guide pré-ouverture en bloc Démarches ».
 *
 * Une seule chaîne, lue toujours dans le même ordre : Postes › Formations › Compétences › Manuel opérationnel.
 * Écrans (ancres) :
 *   #/rfformations[/pre|ouv|con][/FO-xx]   Formations par phase ; #/rfformations/pre/demarches  les démarches
 *   #/rfmetiers[/P3]                       Postes : plan de formation en trois phases, compétences, manuel du poste
 *   #/rfcompetences[/<code C-…>]           Compétences (#/rfcompetences/produit : compétences produit du panel)
 *   #/rfdonnees                            Réglages › Données du panel (les écrans d'avant, inchangés)
 * Le Manuel opérationnel = le Classeur du Manuel du réseau (#/rfclasseur, formation-sop.js).
 *
 * Données : GET /formation/ref?detail=1 (src/referentiel.php) — formations (phases, postes O/R, famille,
 * compétences), compétences (formation, standards, panel), standards (postes, moment), guides (pré-ouverture, blocs).
 * La phase d'une formation se change ici (PUT /formation/ref/formations/{code}). Le panel (C.S.ref) donne les
 * évaluations [FO-xx] et les compétences produit, quand il est lu.
 */
(function (FS) {
  'use strict';
  if (!FS) { return; }

  let C = null;   // les outils de formation.js (esc, lire, appel, rendre, S, bandeau…)
  // cor : la correspondance codes C-… ↔ compétences du panel (GET /formation/ref/correspondance), lue pour la fiche d'une compétence.
  // sops : la liste des SOP (GET /formation/sop/liste), pour le menu Opérationnel.
  const P = { ref: null, err: null, charge: false, occupe: null, msg: null, cor: null, corErr: null, corCharge: false, sops: null, sopsErr: null, sopsCharge: false };
  const esc = s => C.esc(s);
  // Deux portails, les mêmes fichiers (16/12/2026) : /formation/ (le manuel, la formation continue) et
  // /ouvertures/formation/ (la pré-ouverture et la période de lancement), menu commun d'Ouvertures dans ouvertures.js.
  const OUV = window.FormationOuvertures || null;
  const MODE = OUV && OUV.estOuvertures(location.pathname) ? 'ouvertures' : 'formation';
  const K = MODE === 'ouvertures' ? 'Portail des ouvertures' : 'Portail de formation';
  const PH = ['pre', 'ouv', 'con'];
  // Les phases montrées dans l'écran Formations de CE portail (les postes gardent leurs trois colonnes).
  const PH_ICI = OUV ? OUV.phasesDe(MODE) : PH;
  const GROUPES_POSTES = [['Production', ['P1', 'P5']], ['Vente', ['P3', 'P4']], ['Traiteur', ['P2', 'P6']], ['Encadrement', ['P7', 'P8']],
    ['Franchisé', ['P9', 'P10', 'P11', 'P12']]];
  const FAMILLES_COMP = [['C-VENTE', 'Vente'], ['C-PROD', 'Production'], ['C-TRAITEUR', 'Traiteur'], ['C-SANDWICH', 'Sandwicherie'],
    ['C-SALADE', 'Salades & bowls'], ['C-FROMAGE', 'Fromages'], ['C-BARISTA', 'Barista'], ['C-TRANS', 'Hygiène, sécurité & conformité'],
    ['C-STOCK', 'Stock'], ['C-PLAN', 'Planning & procédures'], ['C-CC', 'Click & Collect'], ['C-WEB', 'Web'], ['C-RH', 'Équipe & RH'],
    ['C-PILOTAGE', 'Pilotage'], ['C-MULTI', 'Multi-boutique']];
  const MOMENTS = [['ouverture', 'Ouverture du magasin'], ['journee', 'Pendant la journée'], ['apres-midi', 'Après-midi'], ['fermeture', 'Fermeture']];
  const QUI_PO = { franchise: 'Franchisé', atelier: 'L’Atelier By', ensemble: 'Ensemble', franchiseur: 'L’Atelier By', formateurs: 'Formateurs', consultant: 'Consultant' };

  /* ── Index ────────────────────────────────────────────────────────────── */

  let X = null, XDe = null;
  function ix() {
    const R = P.ref;
    if (!R) { return null; }
    if (XDe === R) { return X; }
    const par = (l, k) => Object.fromEntries((l || []).map(x => [x[k], x]));
    const items = {};
    (R.blocs || []).forEach(b => (b.items || []).forEach(i => { items[i.id] = Object.assign({ bloc: b.n }, i); }));
    X = { R, fo: par(R.formations, 'code'), comp: par(R.competences, 'code'), std: par(R.standards, 'id'), poste: par(R.postes, 'code'),
      phase: par(R.phasesFormation, 'cle'), famille: par(R.famillesFormation, 'cle'), items };
    XDe = R;
    return X;
  }
  const nomPh = k => ((X && X.phase[k]) || { fr: k }).fr;
  const courtPh = k => ((X && X.phase[k]) || { court: k }).court;
  // Les SOP et articles du manuel d'une formation : ceux qui la citent dans leur classement, et ceux de ses compétences.
  const stdsDeFo = f => [...new Set(X.R.standards.filter(s => (s.formations || []).includes(f.code)).map(s => s.id)
    .concat(f.competences.flatMap(c => ((X.comp[c] || {}).standards || []))))].map(id => X.std[id]).filter(Boolean);
  /** Une ligne du manuel : code, titre et type ; « Vue tablette » (la tablette elle-même) et « Modifier ». */
  const ligneManuel = s => `<div class="pt-man"><a class="pt-man__l" href="#/sop/${enc(s.id)}">${esc(s.fr)}<small>${esc([s.code, s.type === 'Article' ? 'Article du manuel' : (s.type || 'SOP'), s.statut === 'a_valider' ? 'à valider' : s.statut === 'brouillon' ? 'brouillon' : ''].filter(Boolean).join(' · '))}</small></a>
    <span class="pt-man__ac"><button type="button" class="btn btn--sm" data-tbx="${esc(s.id)}" data-tbx-titre="${esc(s.fr)}">Vue tablette</button><a class="btn btn--sm" href="#/sop/${enc(s.id)}/editer">Modifier</a></span></div>`;
  const evaluations = code => ((C.S.ref && C.S.ref.formations) || []).filter(e => String(e.nom || '').indexOf('[' + code + ']') === 0);
  const postesTries = att => Object.keys(att || {}).sort((a, b) => (+a.slice(1)) - (+b.slice(1)));
  const enc = s => encodeURIComponent(s);

  /* ── Pièces ───────────────────────────────────────────────────────────── */

  function chaine(on) {
    const R = X.R;
    const t = [['rfmetiers', 'Postes', 'qui', R.postes.length], ['rfformations', 'Formations', 'quand on apprend', R.formations.length],
      ['rfcompetences', 'Compétences', 'ce qu’on sait faire', R.competences.length], ['operationnel', 'Opérationnel', 'comment on le fait (SOP)', R.standards.length]];
    return `<nav class="pt-chaine" aria-label="La chaîne du portail">${t.map(([k, l, s, n]) => `<a href="#/${k}" class="${k === on ? 'is-on' : ''}"${k === on ? ' aria-current="page"' : ''}><span class="pt-chaine__n">${n}</span><span class="pt-chaine__l">${l}</span><span class="pt-chaine__s">${s}</span></a>`).join('')}</nav>`;
  }
  function attente(titre) {
    const corps = P.err ? `<p class="error">Référentiel illisible : ${esc(P.err)}</p><p><button type="button" class="btn" data-pa="relire">Réessayer</button></p>`
      : '<p class="muted">Lecture du référentiel…</p>';
    return { titre, kicker: K, corps, large: true };
  }
  const bd = (txt, cls, titre) => `<span class="pt-bd${cls ? ' pt-bd--' + cls : ''}"${titre ? ` title="${esc(titre)}"` : ''}>${esc(txt)}</span>`;
  const bdPh = k => bd(courtPh(k), k);
  function carres(att) {
    return `<span class="pt-qui" aria-hidden="true">${X.R.postes.map(p => `<span class="${att[p.code] === 'O' ? 'o' : att[p.code] === 'R' ? 'r' : ''}" title="${esc(p.code + ' · ' + p.fr + (att[p.code] === 'O' ? ' · obligatoire' : att[p.code] === 'R' ? ' · recommandée' : ''))}"></span>`).join('')}</span>`;
  }
  const legende = () => '<span class="pt-leg"><span class="pt-pt"></span>obligatoire<span class="pt-pt r"></span>recommandée</span>';
  const message = () => P.msg ? `<div class="fm-banner${P.msg.genre ? ' fm-banner--' + P.msg.genre : ''}"><span>${esc(P.msg.txt)}</span></div>` : '';

  /* ── 1. Formations ────────────────────────────────────────────────────── */

  function ecranFormations() {
    if (!ix()) { return attente('Formations'); }
    const a = C.S.route.a, R = X.R;
    const ph = PH_ICI.includes(a[0]) ? a[0] : PH_ICI[0];
    const demarches = ph === 'pre' && a[1] === 'demarches';
    const sel = !demarches && a[1] && X.fo[a[1]] ? X.fo[a[1]] : null;
    const cnt = k => R.formations.filter(f => f.phases.includes(k)).length;
    const nPts = (R.preouverture && R.preouverture.sections || []).reduce((s, x) => s + (x.points || []).length, 0);
    const sous = { pre: `${nPts} démarches`, ouv: 'période de lancement · 6 semaines', con: 'recyclages et progression' };
    let h = chaine('rfformations') + message();
    h += `<div class="pt-phases">${PH_ICI.map(k => `<a class="pt-phase${k === ph ? ' is-on' : ''}" href="#/rfformations/${k}" title="${esc((X.phase[k].description || {}).fr || '')}">
      <span class="pt-phase__n">${cnt(k)}</span><span><span class="pt-phase__t">${esc(nomPh(k))}</span><span class="pt-phase__s">${esc(sous[k])}</span></span></a>`).join('')}</div>`;
    if (ph === 'pre') {
      h += `<div class="page-tabs" role="tablist"><a class="page-tabs__tab${demarches ? '' : ' is-on'}" href="#/rfformations/pre">Formations · ${cnt('pre')}</a>
        <a class="page-tabs__tab${demarches ? ' is-on' : ''}" href="#/rfformations/pre/demarches">Démarches · ${nPts}</a></div>`;
    }
    if (demarches) { return { titre: 'Formations', kicker: K, corps: h + vueDemarches(), large: true }; }
    if (ph === 'ouv') {
      h += `<section class="card pt-lancement"><div class="pt-lancement__t">Période de lancement</div><p>${esc((X.phase.ouv.description || {}).fr || '')}</p>
        <div class="pt-axes"><span>Mise en route de la boutique</span><span>Suivi des KPI</span><span>Développement commercial</span></div></section>`;
    }
    h += `<div class="pt-lay"><div>${listeFormations(ph, sel)}</div><div>${sel ? ficheFormation(sel, ph) : resumePhase(ph)}</div></div>`;
    return { titre: 'Formations', kicker: K, corps: h, large: true };
  }

  function filtrePoste(f) {
    const g = C.S.f.ptPoste || '';
    if (!g) { return true; }
    const ps = (GROUPES_POSTES.find(x => x[0] === g) || [null, []])[1];
    return ps.some(p => f.postes[p]);
  }

  function listeFormations(ph, sel) {
    const q = String(C.S.f.ptq || '').trim().toLowerCase();
    const g = C.S.f.ptPoste || '';
    const liste = X.R.formations.filter(f => f.phases.includes(ph) && filtrePoste(f)
      && (!q || (f.code + ' ' + f.fr + ' ' + (f.controleur || '')).toLowerCase().includes(q)));
    const puce = (v, l) => `<button type="button" class="filter${g === v ? ' is-on' : ''}" data-pa="poste" data-v="${esc(v)}">${esc(l)}</button>`;
    let h = `<section class="card table-card pt-table"><div class="pt-filtres"><span class="muted fm-small">Pour le poste</span>${puce('', 'Tous')}
      ${GROUPES_POSTES.map(x => puce(x[0], x[0])).join('')}<input type="search" placeholder="Rechercher une formation…" data-input="ptq" value="${esc(C.S.f.ptq || '')}">${legende()}</div>
      <div class="pt-tete"><span class="pt-c-code">Code</span><span class="pt-c-nom">Formation</span><span class="pt-qui pt-qui--tete">${X.R.postes.map(p => `<span>${esc(p.code.slice(1))}</span>`).join('')}</span>
      <span class="pt-c-nb">Compét.</span><span class="pt-c-nb">Manuel</span><span class="pt-c-freq">Fréquence</span></div>`;
    const fams = X.R.famillesFormation.map(x => x.cle).concat([null]);
    let vu = 0;
    fams.forEach(fam => {
      const fs = liste.filter(f => (f.famille || null) === fam);
      if (!fs.length) { return; }
      vu += fs.length;
      h += `<div class="pt-grp">${esc(fam ? X.famille[fam].fr : 'Sans famille')} <i>${fs.length}</i></div>` + fs.map(f => {
        const ns = stdsDeFo(f).length;
        const autres = f.phases.filter(k => k !== ph);
        return `<a class="pt-ligne${sel && sel.code === f.code ? ' is-sel' : ''}" href="#/rfformations/${ph}/${enc(f.code)}"><span class="pt-c-code">${esc(f.code)}</span>
          <span class="pt-c-nom">${esc(f.fr.replace(/^Formation /, ''))}${autres.length ? `<span class="pt-aussi">aussi ${autres.map(k => esc(courtPh(k).toLowerCase())).join(', ')}</span>` : ''}</span>
          ${carres(f.postes)}<span class="pt-c-nb${f.competences.length ? '' : ' is-vide'}">${f.competences.length || '—'}</span>
          <span class="pt-c-nb${ns ? '' : ' is-vide'}">${ns ? ns + ' SOP' : '—'}</span><span class="pt-c-freq">${esc(f.frequence || '')}</span></a>`;
      }).join('');
    });
    if (!vu) { h += '<p class="muted pt-vide">Aucune formation dans ce filtre.</p>'; }
    return h + '</section>';
  }

  function resumePhase(ph) {
    const fs = X.R.formations.filter(f => f.phases.includes(ph));
    const comp = new Set(fs.flatMap(f => f.competences));
    const std = new Set(fs.flatMap(f => stdsDeFo(f).map(s => s.id)));
    const parGroupe = GROUPES_POSTES.map(([g, ps]) => [g, fs.filter(f => ps.some(p => f.postes[p] === 'O')).length]);
    return `<section class="card pt-fiche"><div class="pt-kicker">Phase</div><div class="pt-titre">${esc(nomPh(ph))}</div>
      ${ph === 'ouv' ? '' : `<p class="pt-desc">${esc((X.phase[ph].description || {}).fr || '')}</p>`}
      <div class="pt-mini"><span><b>${fs.length}</b>formations</span><span><b>${comp.size}</b>compétences</span><span><b>${std.size}</b>SOP</span></div>
      <div class="pt-bloc"><h3>Formations obligatoires par poste</h3>${parGroupe.map(([g, n]) => `<div class="pt-it"><span class="pt-it__cd">${esc(g)}</span><span class="pt-it__tx">${n} formation${n > 1 ? 's' : ''}</span></div>`).join('')}</div></section>`;
  }

  function ficheFormation(f, ph) {
    const comps = f.competences.map(c => X.comp[c]).filter(Boolean);
    const stds = stdsDeFo(f);
    const evs = evaluations(f.code);
    const oc = P.occupe === 'fo:' + f.code;
    const togg = PH.map(k => `<button type="button" class="pt-tog pt-tog--${k}${f.phases.includes(k) ? ' is-on' : ''}" data-pa="phase" data-code="${esc(f.code)}" data-ph="${k}" ${oc ? 'disabled' : ''} aria-pressed="${f.phases.includes(k)}">${esc(courtPh(k))}</button>`).join('');
    return `<section class="card pt-fiche"><div class="pt-kicker">${esc(f.code)} · formation</div><div class="pt-titre">${esc(f.fr)}</div>
      <div class="pt-meta">${f.controleur ? bd(f.controleur) : ''}${f.frequence ? bd('↻ ' + f.frequence.toLowerCase(), 'r', 'Fréquence de recyclage') : ''}</div>
      <div class="pt-bloc"><h3>Phases <i>un clic ajoute ou retire</i></h3><div class="pt-togs">${togg}</div></div>
      <div class="pt-bloc"><h3>Pour qui <i>${postesTries(f.postes).length} postes</i></h3><div class="pt-postes">${postesTries(f.postes).map(p => `<a href="#/rfmetiers/${esc(p)}" class="pt-bd ${f.postes[p] === 'O' ? 'pt-bd--pre' : 'pt-bd--r'}" title="${f.postes[p] === 'O' ? 'obligatoire' : 'recommandée'}">${esc(p)} · ${esc((X.poste[p] || {}).fr || '')}</a>`).join('') || '<span class="muted">—</span>'}</div></div>
      <div class="pt-bloc"><h3>Ce qu’on apprend <i>${comps.length} compétence${comps.length > 1 ? 's' : ''}</i></h3>${comps.map(c => `<a class="pt-it" href="#/rfcompetences/${enc(c.code)}"><span class="pt-it__cd">${esc(c.code)}</span><span class="pt-it__tx">${esc(c.fr)}<small>${c.panel && c.panel.nom && ['valide', 'certain'].includes(c.panel.etat) ? 'Panel : ' + esc(c.panel.nom) : '<span class="pt-ambre">pas de compétence au panel</span>'}</small></span></a>`).join('') || '<p class="muted">Aucune compétence du v25 n’est rattachée à cette formation.</p>'}</div>
      <div class="pt-bloc"><h3>Dans le manuel <i>SOP et articles · en vue tablette</i></h3>${stds.map(ligneManuel).join('') || '<p class="muted">Aucune SOP ni aucun article ne s’y rattache encore.</p>'}
        <div class="pt-man__new"><a class="btn btn--sm btn--primary" href="#/sopnouvelle/fo/${enc(f.code)}/article" title="Un article du manuel opératoire, rattaché à ${esc(f.code)}, avec l’assistant">＋ Article du manuel</a><a class="btn btn--sm" href="#/sopnouvelle/fo/${enc(f.code)}" title="Une procédure pas à pas, rattachée à ${esc(f.code)}, avec l’assistant">＋ SOP</a></div></div>
      <div class="pt-bloc"><h3>Évaluation au panel</h3>${evs.map(e => `<div class="pt-it"><span class="pt-it__cd">#${esc(e.id)}</span><span class="pt-it__tx">${esc(e.nom)}</span></div>`).join('') || `<p class="muted">${C.S.ref ? 'Aucune évaluation [' + esc(f.code) + '] au panel.' : 'Panel en cours de lecture…'}</p>`}</div>
    </section>`;
  }

  function vueDemarches() {
    const secs = (X.R.preouverture && X.R.preouverture.sections) || [];
    if (!secs.length) { return '<section class="card"><p class="muted">Le guide pré-ouverture n’est pas encore lu.</p></section>'; }
    return `<div class="pt-dem-bar"><span class="muted fm-small">Le Guide pré-ouverture : ce qu’il faut faire avant l’ouverture, qui le fait et quand.</span><a class="btn btn--sm" href="#/rfpre">Modifier le guide</a></div>
      <div class="pt-dem">${secs.map(s => `<section class="card pt-fiche"><div class="pt-titre pt-titre--s">${esc(s.fr)}</div>
        ${(s.points || []).length ? `<div class="pt-tete pt-tete--dem"><span class="pt-c-j">J-</span><span class="pt-c-nom">Point</span><span class="pt-c-qui">Qui</span></div>` + s.points.map(p => `<div class="pt-ligne pt-ligne--dem"><span class="pt-c-j">${p.j != null && p.j !== '' ? 'J-' + esc(p.j) : '—'}</span>
          <span class="pt-c-nom">${esc(p.fr)}${p.preuve_fr ? `<small>Preuve : ${esc(p.preuve_fr)}</small>` : ''}</span><span class="pt-c-qui">${esc(QUI_PO[p.qui] || p.qui || '')}</span></div>`).join('')
          : `<p class="muted fm-small">${esc(s.intro_fr || '')}</p>`}</section>`).join('')}</div>`;
  }

  /* ── 2. Postes ────────────────────────────────────────────────────────── */

  function ecranPostes() {
    if (!ix()) { return attente('Postes'); }
    const R = X.R, code = X.poste[C.S.route.a[0]] ? C.S.route.a[0] : 'P1';
    const p = X.poste[code];
    const fos = R.formations.filter(f => f.postes[code]);
    const col = k => {
      const fs = fos.filter(f => f.phases.includes(k)).sort((a, b) => (a.postes[code] === 'O' ? 0 : 1) - (b.postes[code] === 'O' ? 0 : 1) || a.code.localeCompare(b.code));
      const o = fs.filter(f => f.postes[code] === 'O').length;
      return `<section class="card pt-col"><h3>${bdPh(k)}<i>${o} obligatoire${o > 1 ? 's' : ''} · ${fs.length - o} recomm.</i></h3>
        ${fs.map(f => `<a class="pt-fo" href="#/rfformations/${k}/${enc(f.code)}"><span class="pt-pt${f.postes[code] === 'R' ? ' r' : ''}"></span><span class="pt-it__cd">${esc(f.code)}</span><span>${esc(f.fr.replace(/^Formation /, ''))}</span></a>`).join('') || '<p class="muted">—</p>'}</section>`;
    };
    const comps = [...new Set(fos.filter(f => f.postes[code] === 'O').flatMap(f => f.competences))].map(c => X.comp[c]).filter(Boolean);
    const stds = R.standards.filter(s => (s.postes || []).includes(code) && s.statut !== 'brouillon');
    const moms = MOMENTS.map(([m, l]) => [l, stds.filter(s => s.moment === m)]).concat([['Au besoin', stds.filter(s => !MOMENTS.some(x => x[0] === s.moment))]]).filter(x => x[1].length);
    const liste = GROUPES_POSTES.map(([g, ps]) => `<div class="pt-grp">${esc(g)}</div>` + ps.filter(x => X.poste[x]).map(x => `<a class="pt-lp${x === code ? ' is-sel' : ''}" href="#/rfmetiers/${x}"><span class="pt-it__cd">${x}</span>${esc(X.poste[x].fr)}<span class="pt-lp__n" title="formations obligatoires">${R.formations.filter(f => f.postes[x] === 'O').length}</span></a>`).join('')).join('');
    const h = chaine('rfmetiers') + `<div class="pt-pl"><section class="card pt-liste">${liste}</section><div>
      <div class="pt-hdp"><div><div class="pt-kicker">${esc(code)} · poste</div><div class="pt-titre pt-titre--l">${esc(p.fr)}</div>${p.nl ? `<span class="sub">${esc(p.nl)}</span>` : ''}</div>${legende()}</div>
      <div class="pt-cols">${PH.map(col).join('')}</div>
      <div class="pt-deux"><section class="card pt-fiche"><div class="pt-bloc pt-bloc--1"><h3>Ses compétences <i>${comps.length} · des formations obligatoires</i></h3>
        ${comps.map(c => `<a class="pt-it" href="#/rfcompetences/${enc(c.code)}"><span class="pt-it__cd">${esc(c.code)}</span><span class="pt-it__tx">${esc(c.fr)}</span>${c.panel && ['valide', 'certain'].includes(c.panel.etat) ? '<span class="pt-ok">● panel</span>' : '<span class="pt-non">○ hors panel</span>'}</a>`).join('') || '<p class="muted">—</p>'}</div></section>
        <section class="card pt-fiche"><div class="pt-bloc pt-bloc--1"><h3>Son manuel <i>${stds.length} SOP · « Ma journée » sur la tablette</i></h3>
        ${moms.map(([l, ss]) => `<div class="pt-mom">${esc(l)}</div>` + ss.map(s => `<a class="pt-it" href="#/sop/${enc(s.id)}"><span class="pt-it__cd">${esc(s.code)}</span><span class="pt-it__tx">${esc(s.fr)}</span></a>`).join('')).join('') || '<p class="muted">Aucune SOP pour ce poste.</p>'}</div></section></div>
    </div></div>`;
    return { titre: 'Postes', kicker: K, corps: h, large: true };
  }

  /* ── 3. Compétences ───────────────────────────────────────────────────── */

  function ecranCompetences() {
    if (!ix()) { return attente('Compétences'); }
    const a = C.S.route.a, R = X.R;
    const produit = a[0] === 'produit';
    const sel = !produit && a[0] ? X.comp[a[0]] : null;
    const nProd = ((C.S.ref && C.S.ref.competencesProduit) || []).length;
    // « Compétences produit » vit dans Formation (Opérationnel) : l'onglet n'est pas montré dans Ouvertures.
    let h = chaine('rfcompetences') + message() + (MODE === 'ouvertures' ? '' : `<div class="page-tabs" role="tablist"><a class="page-tabs__tab${produit ? '' : ' is-on'}" href="#/rfcompetences">Compétences du réseau · ${R.competences.length}</a>
      <a class="page-tabs__tab${produit ? ' is-on' : ''}" href="#/rfcompetences/produit">Compétences produit${nProd ? ' · ' + nProd : ''}</a></div>`);
    if (produit) { return { titre: 'Compétences', kicker: K, corps: h + vueProduit(), large: true }; }
    h += `<div class="pt-lay"><div>${listeCompetences(sel)}</div><div>${sel ? ficheCompetence(sel) : resumeCompetences()}</div></div>`;
    return { titre: 'Compétences', kicker: K, corps: h, large: true };
  }

  const relieePanel = c => c.panel && ['valide', 'certain'].includes(c.panel.etat);
  function listeCompetences(sel) {
    const q = String(C.S.f.pcq || '').trim().toLowerCase(), f = C.S.f.pcF || '';
    const R = X.R;
    const ok = c => (!q || (c.code + ' ' + c.fr + ' ' + (c.description || '')).toLowerCase().includes(q))
      && (!f || (f === 'sansSop' && !c.standards.length) || (f === 'horsPanel' && !relieePanel(c)));
    const puce = (v, l, n) => `<button type="button" class="filter${f === v ? ' is-on' : ''}" data-pa="compF" data-v="${v}">${l} · ${n}</button>`;
    let h = `<section class="card table-card pt-table"><div class="pt-filtres">${puce('', 'Toutes', R.competences.length)}${puce('sansSop', 'Sans SOP', R.competences.filter(c => !c.standards.length).length)}
      ${puce('horsPanel', 'Hors panel', R.competences.filter(c => !relieePanel(c)).length)}<input type="search" placeholder="Rechercher une compétence…" data-input="pcq" value="${esc(C.S.f.pcq || '')}"></div>
      <div class="pt-tete"><span class="pt-c-cc">Code</span><span class="pt-c-nom">Compétence</span><span class="pt-c-code">FO</span><span class="pt-c-phs">Phases</span><span class="pt-c-nb">Manuel</span><span class="pt-c-pan">Panel</span></div>`;
    const connues = FAMILLES_COMP.map(x => x[0]);
    const groupes = FAMILLES_COMP.concat([[null, 'Autres']]);
    let vu = 0;
    groupes.forEach(([fam, lib]) => {
      const cs = R.competences.filter(c => (fam ? c.famille === fam : !connues.includes(c.famille)) && ok(c));
      if (!cs.length) { return; }
      vu += cs.length;
      h += `<div class="pt-grp">${esc(lib)} <i>${cs.length}</i></div>` + cs.map(c => {
        const fo = X.fo[c.formation];
        return `<a class="pt-ligne${sel && sel.code === c.code ? ' is-sel' : ''}" href="#/rfcompetences/${enc(c.code)}"><span class="pt-c-cc">${esc(c.code)}</span><span class="pt-c-nom">${esc(c.fr)}</span>
          <span class="pt-c-code">${esc(c.formation || '—')}</span><span class="pt-c-phs">${fo ? fo.phases.map(bdPh).join('') : ''}</span>
          <span class="pt-c-nb${c.standards.length ? '' : ' is-vide'}">${c.standards.length ? c.standards.length + ' SOP' : '—'}</span>
          <span class="pt-c-pan">${relieePanel(c) ? '<span class="pt-ok">● relié</span>' : '<span class="pt-non">○ hors panel</span>'}</span></a>`;
      }).join('');
    });
    if (!vu) { h += '<p class="muted pt-vide">Aucune compétence dans ce filtre.</p>'; }
    return h + '</section>';
  }

  function resumeCompetences() {
    const R = X.R, n = R.competences.length;
    const rel = R.competences.filter(relieePanel).length, sop = R.competences.filter(c => c.standards.length).length;
    const crit = R.competences.filter(c => X.items[c.code] && X.items[c.code].critere_fr).length;
    return `<section class="card pt-fiche"><div class="pt-kicker">Les compétences du réseau</div><div class="pt-titre">${n} compétences</div>
      <p class="pt-desc">Chaque compétence est enseignée par une formation, montrée par des SOP du manuel, validée sur un critère « réussi si », et cochée au panel TF Buddy par le « vu faire » de la tablette.</p>
      <div class="pt-mini"><span><b>${rel}</b>reliées au panel</span><span><b>${sop}</b>avec une SOP</span><span><b>${crit}</b>avec un critère</span></div>
      <div class="pt-bloc"><h3>Réglages</h3><a class="pt-it" href="#/sopcomp"><span class="pt-it__tx">Correspondance avec le panel, en tableau<small>proposer, relire le panel, les compétences du panel sans code — chaque fiche se règle aussi ici, à droite</small></span></a><a class="pt-it" href="#/rfform"><span class="pt-it__tx">Critères « réussi si » et blocs du guide</span></a></div></section>`;
  }

  function ficheCompetence(c) {
    const fo = X.fo[c.formation], it = X.items[c.code];
    const stds = c.standards.map(id => X.std[id]).filter(Boolean);
    const postes = fo ? postesTries(fo.postes) : [];
    const poles = X.R.poles && X.R.poles.fr ? X.R.poles.fr : [];
    return `<section class="card pt-fiche"><div class="pt-kicker">${esc(c.code)} · compétence</div><div class="pt-titre">${esc(c.fr)}</div>
      ${c.description ? `<p class="pt-desc">${esc(c.description)}</p>` : ''}
      <div class="pt-bloc"><h3>Réussi si${it ? ` <i>bloc ${esc(it.bloc)} du guide</i>` : ''}</h3>${it && it.critere_fr ? `<p class="pt-crit">${esc(it.critere_fr)}</p>
        <div class="pt-meta">${it.bloq ? bd('Bloquante', 'pre') : bd('Non bloquante', 'r')}${it.poles ? bd('Notée sur les 5 pôles', 'r', poles.join(' · ')) : ''}${it.renouvellement ? bd('↻ tous les ' + it.renouvellement + ' mois', 'r') : ''}</div>`
        : '<p class="muted">Pas encore de critère.</p>'}${it ? `<a class="linklike" href="#/rfform/${esc(it.bloc)}/${enc(c.code)}">Modifier le critère</a>` : ''}</div>
      <div class="pt-bloc"><h3>Formation qui l’enseigne</h3>${fo ? `<a class="pt-it" href="#/rfformations/${fo.phases[0] || 'pre'}/${enc(fo.code)}"><span class="pt-it__cd">${esc(fo.code)}</span><span class="pt-it__tx">${esc(fo.fr)}<small>${fo.phases.map(k => esc(nomPh(k))).join(' · ')}</small></span></a>` : '<p class="muted">Aucune formation.</p>'}</div>
      <div class="pt-bloc"><h3>Pour qui <i>d’après la formation</i></h3><div class="pt-postes">${postes.map(p => `<a href="#/rfmetiers/${esc(p)}" class="pt-bd ${fo.postes[p] === 'O' ? 'pt-bd--pre' : 'pt-bd--r'}">${esc(p)} · ${esc((X.poste[p] || {}).fr || '')}</a>`).join('') || '<span class="muted">—</span>'}</div></div>
      <div class="pt-bloc"><h3>Dans le manuel <i>${stds.length} SOP</i></h3>${stds.map(ligneManuel).join('') || '<p class="muted">Aucune SOP ne montre encore cette compétence.</p>'}</div>
      ${blocPanel(c)}
    </section>`;
  }

  /**
   * La compétence du panel TF Buddy reliée au code C-… (celle que coche le « vu faire » de la tablette) : réglée ici, dans la
   * fiche — confirmer, choisir une proposition, une autre compétence du panel, ou aucune. Même route que le tableau de
   * correspondance (PUT /formation/ref/correspondance/{code}) ; une correspondance réglée ici est « validée ».
   */
  const ETAT_COR = { valide: ['Validée', 'pre'], certain: ['Certaine', 'r'], propose: ['À trancher', 'ouv'], aucun: ['Aucune', 'r'] };
  function blocPanel(c) {
    let h = '<div class="pt-bloc"><h3>Au panel TF Buddy <i>cochée par le « vu faire » de la tablette</i></h3>';
    const L = P.cor ? (P.cor.lignes || []).find(x => x.code === c.code) : null;
    if (!L) {
      return h + (P.corErr ? `<p class="error">Correspondance illisible : ${esc(P.corErr)}</p><button type="button" class="btn btn--sm" data-pa="corRelire">Réessayer</button>`
        : P.cor ? '<p class="muted">Ce code n’est pas dans la correspondance.</p>' : '<p class="muted">Lecture de la correspondance…</p>') + '</div>';
    }
    const oc = P.occupe === 'cor:' + c.code ? ' disabled' : '';
    const e = ETAT_COR[L.etat] || ['—', 'r'];
    h += `<div class="pt-panel">${bd(e[0], e[1])}${L.panel ? `<span class="pt-panel__nom">${esc(L.panel.nom)} <span class="muted">#${esc(L.panel.id)}</span></span>`
      : '<span class="muted">Aucune compétence du panel : le « vu faire » ne coche rien.</span>'}</div>`;
    const props = [];
    if (L.etat === 'certain' && L.panel) { props.push(`<button type="button" class="btn btn--sm btn--primary" data-pa="cor" data-code="${esc(c.code)}" data-v="${esc(L.panel.id)}"${oc}>Confirmer</button>`); }
    if (L.etat !== 'valide' && L.etat !== 'certain') {
      (L.propositions || []).slice(0, 3).forEach(p => props.push(`<button type="button" class="btn btn--sm" data-pa="cor" data-code="${esc(c.code)}" data-v="${esc(p.id)}" title="ressemblance ${Math.round((p.score || 0) * 100)} %"${oc}>${esc(p.nom)}</button>`));
    }
    if (props.length) { h += `<div class="pt-props">${L.etat === 'certain' ? '' : '<span class="muted fm-small">Proposées</span>'}${props.join('')}</div>`; }
    const parCat = {};
    (P.cor.liste || []).forEach(p => { const k = p.categorie && !/^\d+$/.test(p.categorie) ? p.categorie : 'Autres'; (parCat[k] = parCat[k] || []).push(p); });
    const opts = Object.keys(parCat).sort((a, b) => a === 'Autres' ? 1 : b === 'Autres' ? -1 : a.localeCompare(b, 'fr')).map(k => `<optgroup label="${esc(k)}">${parCat[k]
      .slice().sort((a, b) => a.nom.localeCompare(b.nom, 'fr')).map(p => `<option value="${esc(p.id)}"${L.panel && L.panel.id === p.id ? ' selected' : ''}>${esc(p.nom)}${p.codes && p.codes.length && !(L.panel && L.panel.id === p.id) ? ' · déjà ' + esc(p.codes.join(', ')) : ''}</option>`).join('')}</optgroup>`).join('');
    h += `<div class="pt-props"><select class="fm-select pt-sel" data-pach="cor" data-code="${esc(c.code)}"${oc} aria-label="Compétence du panel"><option value="">${L.panel ? 'Changer pour…' : 'Choisir une compétence du panel…'}</option>${opts}</select>
      ${L.panel ? `<button type="button" class="btn btn--sm btn--ghost" data-pa="cor" data-code="${esc(c.code)}" data-v=""${oc}>Aucune</button>` : ''}</div>`;
    if (L.majPar) { h += `<p class="muted fm-small">Réglée par ${esc(L.majPar)}${L.majLe ? ' le ' + esc(String(L.majLe).slice(0, 10).split('-').reverse().join('/')) : ''}</p>`; }
    return h + '</div>';
  }

  function vueProduit() {
    const L = (C.S.ref && C.S.ref.competencesProduit) || null;
    if (!L) { return `<section class="card"><p class="muted">${C.S.refErreur ? 'Panel illisible : les compétences produit ne se lisent pas.' : 'Lecture du panel…'}</p></section>`; }
    return `<section class="card table-card pt-table"><div class="pt-tete"><span class="pt-c-code">#</span><span class="pt-c-nom">Compétence produit (panel)</span></div>
      ${L.map(x => `<div class="pt-ligne"><span class="pt-c-code">${esc(x.id)}</span><span class="pt-c-nom">${esc(x.nom)}${x.description ? `<small>${esc(x.description)}</small>` : ''}</span></div>`).join('')}</section>`;
  }

  /* ── Opérationnel : le mode d'emploi de la tablette (06/11/2026) ─────────────
     Client : « la tablette doit être orientée opérationnel, donc les SOP ; trois grands onglets : Ouverture · Journée de
     travail · Fermeture ; la journée a toutes les opérations du début à la fin ; c'est un mode d'emploi pour la tablette ».
     Une SOP est rangée par son moment (réglable ici) : ouverture ; journée (journée, après-midi, et « au besoin » quand
     elle n'a pas de moment) ; fermeture. « La tablette » explique comment elle marche. */

  const MOMENTS_OP = [['ouverture', 'Ouverture', 'avant l’arrivée des clients'], ['journee', 'Journée de travail', 'du début à la fin de la journée'],
    ['fermeture', 'Fermeture', 'de la dernière vente au coffre'], ['tablette', 'La tablette', 'comment elle marche']];
  const MOMENT_SOP = [['ouverture', 'Ouverture'], ['journee', 'Journée'], ['apres-midi', 'Après-midi'], ['fermeture', 'Fermeture'], ['', 'Au besoin']];
  const POSTES_SOP = [['vente', 'Vente'], ['production', 'Production'], ['cuisson', 'Cuisson'], ['nettoyage', 'Nettoyage']];
  const ongletDe = m => m === 'ouverture' ? 'ouverture' : m === 'fermeture' ? 'fermeture' : 'journee';
  /* Les opérations qu'un magasin fait à chaque moment : une SOP dont le titre en parle les documente, sinon « à rédiger ».
     Une proposition de départ, à compléter au fil des SOP. */
  const OPS_OP = {
    ouverture: [['Ouverture du magasin et des comptoirs', /ouverture du magasin/i], ['Ouverture du poste de cuisson', /ouverture du poste/i],
      ['Contrôles du matin (températures, HACCP)', /haccp|temp[ée]rature/i], ['Production du matin', /viennoiser|quiche|tartes? froides|[ée]clair|fondant/i]],
    journee: [['Réception de marchandise', /r[ée]ception/i], ['Commandes clients en caisse', /commande/i], ['Production de la journée', /cookie|tartes?|cr[èe]me|flan|cramique/i],
      ['Recuisson d’appoint', /recuisson/i], ['Inventaire', /inventaire/i], ['Invendus et Too Good To Go', /too good|invendu|casse/i], ['Moments calmes', /calme/i]],
    fermeture: [['Fermeture du magasin et coffre', /fermeture/i], ['Fin de poste de cuisson', /fin de poste/i], ['Nettoyage', /nettoyage/i]],
  };

  function ecranOperationnel() {
    const m = MOMENTS_OP.some(x => x[0] === C.S.route.a[0]) ? C.S.route.a[0] : 'journee';
    const L = P.sops;
    if (!L) {
      return { titre: 'Opérationnel', kicker: 'Mode d’emploi de la tablette', large: true,
        corps: P.sopsErr ? `<p class="error">SOP illisibles : ${esc(P.sopsErr)}</p><p><button type="button" class="btn" data-pa="sopsRelire">Réessayer</button></p>` : '<p class="muted">Lecture des SOP…</p>' };
    }
    const n = k => L.filter(s => ongletDe(s.moment) === k).length;
    let h = message() + `<div class="pt-phases pt-phases--4">${MOMENTS_OP.map(([k, l, s]) => `<a class="pt-phase${k === m ? ' is-on' : ''}" href="#/operationnel/${k}">
      <span class="pt-phase__n">${k === 'tablette' ? '?' : n(k)}</span><span><span class="pt-phase__t">${esc(l)}</span><span class="pt-phase__s">${esc(s)}</span></span></a>`).join('')}</div>`;
    if (m === 'tablette') { return { titre: 'La tablette', kicker: 'Opérationnel', corps: h + vueTablette(L), large: true }; }
    const titre = MOMENTS_OP.find(x => x[0] === m)[1];
    h += `<div class="pt-lay"><div>${listeOp(m, L)}</div><div>${carteOps(m, L)}</div></div>`;
    return { titre, kicker: 'Opérationnel · mode d’emploi de la tablette', corps: h, large: true };
  }

  function listeOp(m, L) {
    const q = String(C.S.f.opq || '').trim().toLowerCase(), po = C.S.f.opPoste || '';
    const ok = s => (!po || s.poste === po) && (!q || [s.code, (s.titre || {}).fr, (s.titre || {}).nl].join(' ').toLowerCase().includes(q));
    const sops = L.filter(s => ongletDe(s.moment) === m && ok(s));
    const puce = (v, l) => `<button type="button" class="filter${po === v ? ' is-on' : ''}" data-pa="opPoste" data-v="${v}">${esc(l)}</button>`;
    let h = `<section class="card table-card pt-table"><div class="pt-filtres"><span class="muted fm-small">Poste</span>${puce('', 'Tous')}${POSTES_SOP.map(([k, l]) => puce(k, l)).join('')}
      <input type="search" placeholder="Rechercher une SOP…" data-input="opq" value="${esc(C.S.f.opq || '')}"></div>
      <div class="pt-tete"><span class="pt-c-cc">Code</span><span class="pt-c-nom">SOP</span><span class="pt-c-nb">Type</span><span class="pt-c-freq">Poste</span><span class="pt-c-nb">Étapes</span><span class="pt-c-mom">Moment</span></div>`;
    // La journée se lit dans l'ordre : la journée, l'après-midi, puis ce qui se fait au besoin ; ouverture et fermeture par poste.
    const groupes = m === 'journee'
      ? [['Pendant la journée', s => s.moment === 'journee'], ['L’après-midi', s => s.moment === 'apres-midi'], ['Au besoin', s => !s.moment]]
      : POSTES_SOP.map(([k, l]) => [l, s => s.poste === k]).concat([['Autres', s => !POSTES_SOP.some(x => x[0] === s.poste)]]);
    const oc = id => P.occupe === 'mom:' + id ? ' disabled' : '';
    let vu = 0;
    groupes.forEach(([lib, f]) => {
      const l = sops.filter(f).sort((a, b) => String(a.poste).localeCompare(String(b.poste)) || String(a.code).localeCompare(String(b.code)));
      if (!l.length) { return; }
      vu += l.length;
      h += `<div class="pt-grp">${esc(lib)} <i>${l.length}</i></div>` + l.map(s => `<div class="pt-ligne"><span class="pt-c-cc">${esc(s.code || '—')}</span>
        <a class="pt-c-nom" href="#/sop/${enc(s.id)}">${esc((s.titre || {}).fr || s.id)}${s.statut === 'a_valider' ? ' <span class="pt-bd pt-bd--ouv">à valider</span>' : ''}</a>
        <span class="pt-c-nb">${esc(s.type || 'SOP')}</span><span class="pt-c-freq">${esc((POSTES_SOP.find(x => x[0] === s.poste) || [0, s.poste || '—'])[1])}</span>
        <span class="pt-c-nb">${s.nbEtapes || 0}</span>
        <span class="pt-c-mom"><select class="fm-select pt-sel" data-pach="moment" data-id="${esc(s.id)}" aria-label="Moment de la SOP"${oc(s.id)}>${MOMENT_SOP.map(([k, l]) => `<option value="${k}"${(s.moment || '') === k ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select></span></div>`).join('');
    });
    if (!vu) { h += '<p class="muted pt-vide">Aucune SOP dans ce filtre.</p>'; }
    return h + '</section>';
  }

  function carteOps(m, L) {
    const sops = L.filter(s => ongletDe(s.moment) === m);
    const ops = (OPS_OP[m] || []).map(([lib, re]) => [lib, sops.filter(s => re.test((s.titre || {}).fr || ''))]);
    const faits = ops.filter(o => o[1].length).length;
    const lien = new URL('sop/tablette.html', location.href).href;
    return `<section class="card pt-fiche"><div class="pt-kicker">${esc(MOMENTS_OP.find(x => x[0] === m)[1])}</div><div class="pt-titre">Les opérations</div>
      <div class="pt-mini"><span><b>${sops.length}</b>SOP</span><span><b>${faits} / ${ops.length}</b>opérations documentées</span></div>
      <div class="pt-bloc"><h3>Opérations <i>une SOP chacune</i></h3>${ops.map(([lib, l]) => `<div class="pt-it"><span class="pt-it__cd">${l.length ? '<span class="pt-ok">● ' + l.length + ' SOP</span>' : `<a class="pt-ambre" href="#/sopnouvelle/${m}/${enc(lib)}" title="Rédiger cette SOP avec l’assistant">à rédiger ›</a>`}</span>
        <span class="pt-it__tx">${esc(lib)}${l.length ? `<small>${l.slice(0, 3).map(s => `<a href="#/sop/${enc(s.id)}">${esc(s.code || s.id)}</a>`).join(' · ')}${l.length > 3 ? ' …' : ''}</small>` : ''}</span></div>`).join('')}
        <a class="linklike" href="#/sopnouvelle/${m}">＋ Nouvelle SOP pour ce moment (assistant)</a></div>
      <div class="pt-bloc"><h3>Sur la tablette</h3><p class="pt-desc">La tablette du magasin montre ces SOP sous l’onglet « ${esc(MOMENTS_OP.find(x => x[0] === m)[1])} ».</p>
        <a class="linklike" href="${esc(lien)}" target="_blank" rel="noopener">Ouvrir la tablette ↗</a> · <a class="linklike" href="#/operationnel/tablette">Comment elle marche</a></div></section>`;
  }

  function vueTablette(L) {
    const lien = new URL('sop/tablette.html', location.href).href;
    const pub = L.filter(s => s.statut === 'publiee').length;
    // La tablette est ouverte et la même pour tous les magasins (06/11/2026) : ni PIN, ni identification, ni suivi.
    const pas = [
      ['Ouvrir la tablette', 'Son adresse, dans le navigateur de la tablette (ou l’onglet SOP de l’app Cuisine). Elle est ouverte : ni PIN, ni identification, la même pour tous les magasins.'],
      ['Choisir le moment', 'Trois grands onglets : Ouverture · Journée de travail · Fermeture. Chacun montre les SOP du moment ; l’onglet d’office suit l’heure.'],
      ['Choisir son poste', 'Vente, Production, Cuisson, Nettoyage — ou toutes.'],
      ['Suivre la SOP pas à pas', 'Les étapes une par une, avec leurs photos, leurs vidéos et les points critiques.'],
      ['Faire le quiz', 'À la fin, quelques questions pour vérifier : un exercice, corrigé sur place, rien n’est enregistré.'],
    ];
    return `<div class="pt-lay"><div><section class="card pt-fiche"><div class="pt-kicker">Mode d’emploi</div><div class="pt-titre">La tablette du magasin</div>
      <p class="pt-desc">La même tablette pour tous les magasins : toutes les SOP, rangées par moment de la journée. C’est le mode d’emploi du travail en magasin.</p>
      <ol class="pt-pas">${pas.map(([t2, d]) => `<li><b>${esc(t2)}</b><span>${esc(d)}</span></li>`).join('')}</ol></section></div>
      <div><section class="card pt-fiche"><div class="pt-kicker">La tablette</div><div class="pt-titre">${pub} SOP publiées</div>
        <div class="pt-mini">${MOMENTS_OP.slice(0, 3).map(([k, l]) => `<span><b>${L.filter(s => ongletDe(s.moment) === k).length}</b>${esc(l)}</span>`).join('')}</div>
        <div class="pt-bloc"><h3>Adresse</h3><p class="pt-desc"><a class="linklike" href="${esc(lien)}" target="_blank" rel="noopener">${esc(lien)}</a></p></div>
        <div class="pt-bloc"><h3>Aller plus loin</h3>          <a class="pt-it" href="#/sopnouvelle"><span class="pt-it__tx">Nouvelle SOP<small>l’assistant de création, avec les photos et les vidéos</small></span></a>
          <a class="pt-it" href="#/sopred"><span class="pt-it__tx">Rédaction des SOP<small>traduire, valider, publier</small></span></a></div></section></div></div>`;
  }

  async function changerMoment(id, v) {
    const s = P.sops && P.sops.find(x => x.id === id);
    if (!s || P.occupe) { return; }
    P.occupe = 'mom:' + id; P.msg = null; C.rendre(true);
    try {
      await C.appel('PATCH', '/formation/sop/fiche/' + enc(id), { moment: v || null });
      s.moment = v || null;
      const lib = (MOMENT_SOP.find(x => x[0] === (v || '')) || [0, v])[1];
      P.msg = { txt: `${s.code || id} : ${lib} — onglet « ${MOMENTS_OP.find(x => x[0] === ongletDe(s.moment))[1]} » de la tablette.`, genre: '' };
    } catch (e) {
      P.msg = { txt: 'Moment non enregistré : ' + e.message, genre: 'warn' };
    }
    P.occupe = null; C.rendre(true);
  }
  function chargerSops(forcer) {
    if ((P.sops && !forcer) || P.sopsCharge || (P.sopsErr && !forcer)) { return; }
    P.sopsCharge = true; P.sopsErr = null;
    C.lire('/formation/sop/liste', 30000).then(d => { P.sops = d.sops || []; P.sopsCharge = false; C.rendre(true); },
      e => { P.sopsErr = e.message; P.sopsCharge = false; C.rendre(true); });
  }


  /* ── Accueil (10/11/2026, maquette A3) ────────────────────────────────────
   * Client : « en première page, une mise en page que tout le monde comprend pour différencier les formations, le
   * manuel opératoire et les SOP (noir sur blanc : pour qui, comment et pourquoi) ». Une phrase, puis un tableau :
   * Formations · Manuel opératoire · SOP · Checklists × c'est quoi, pour qui, quand, où, comment, pourquoi, validé,
   * code, exemple. Les nombres sont lus (référentiel, liste des SOP) ; les exemples ouvrent leur document. */
  const AC_ICO = {
    fo: 'M22 10L12 5 2 10l10 5 10-5zM6 12v5c3 2 9 2 12 0v-5',
    man: 'M2 4h7a3 3 0 0 1 3 3v14a2 2 0 0 0-2-2H2zM22 4h-7a3 3 0 0 0-3 3v14a2 2 0 0 1 2-2h8z',
    sop: 'M7 2.5h10a2 2 0 0 1 2 2v15a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-15a2 2 0 0 1 2-2zM9 8h6M9 12h6M9 16h3',
    chk: 'M4 6l2 2 3-3M4 13l2 2 3-3M4 20l2 2 3-3M12 7h8M12 14h8M12 21h8',
  };
  const AC_LIGNES = [['quoi', 'C’est quoi ?'], ['qui', 'Pour qui ?'], ['quand', 'Quand ?'], ['ou', 'Où ?'], ['comment', 'Comment ?'],
    ['pourquoi', 'Pourquoi ?'], ['valide', 'Comment c’est validé ?'], ['code', 'Le code'], ['ex', 'Exemple']];
  function ecranAccueil() {
    const R = P.ref, L = P.sops;
    const nb = (n, un, plus) => n == null ? '' : n + ' ' + (n > 1 ? plus : un);
    const nT = t => L ? L.filter(x => x.type === t).length : null;
    const COLS = [
      { k: 'fo', nom: 'Formations', mot: 'Apprendre', coul: '#8D1D2C', fd: '#FFFFFF', en: '#8D1D2C', ct: true, n: nb(R ? (R.formations || []).length : null, 'formation', 'formations'), lien: '#/rfformations',
        quoi: 'Un parcours pour acquérir les compétences d’un poste.',
        qui: 'Chaque poste, de l’opérateur au franchisé : chaque formation dit pour quel poste elle est obligatoire ou recommandée.',
        quand: 'En formation continue (recyclages) ; avant l’ouverture et pendant les 6 semaines de lancement : portail Ouvertures.',
        ou: 'Ce portail, menu Formation : Formation continue, Postes ; le portail Ouvertures pour la formation du franchisé.',
        comment: 'Un formateur ou le business coach la donne ; elle renvoie aux articles du manuel et aux SOP à lire et à faire.',
        pourquoi: 'Pour que chacun sache faire son métier selon les standards du réseau.',
        valide: 'Quand ses compétences sont acquises, elles sont cochées au panel pour la personne.',
        code: 'FO-01, FO-02…', ex: ['FO-01 · Vendeur (initiale + recyclage)', 'href="#/rfformations/pre/FO-01"'] },
      { k: 'man', nom: 'Manuel opératoire', mot: 'Comprendre', coul: '#8D1D2C', fd: '#8D1D2C', en: '#F5EFE4', n: nb(nT('Article'), 'article', 'articles'), lien: '#/rfclasseur',
        quoi: 'Les articles qui expliquent le pourquoi : la marque, les règles du réseau, les outils, les chiffres.',
        qui: 'Toute l’équipe ; certains articles sont réservés au franchisé et au responsable (cadenas or, PIN).',
        quand: 'Avant la première journée, puis à relire quand une règle change (nouvelle version).',
        ou: 'La tablette du magasin, onglet Manuel ; le portail, fiche de chaque formation.',
        comment: 'Il se lit partie par partie (« Partie 3 sur 9 »), avec une photo par partie et parfois un petit quiz.',
        pourquoi: 'Pour comprendre avant d’agir : on applique mieux une règle dont on connaît la raison.',
        valide: '« n sur N parties lues » ; le quiz, s’il y en a un.',
        code: '0.0.01, 0.0.02… (0 : le manuel, .0 : sans moment)', ex: ['0.0.14 · Les checklists du magasin : la structure', 'data-tbx="art-chk-01" data-tbx-titre="Les checklists du magasin : la structure"'] },
      { k: 'sop', nom: 'SOP', mot: 'Faire', coul: '#222222', fd: '#222222', en: '#F5EFE4', n: nb(nT('SOP'), 'SOP', 'SOP'), lien: '#/operationnel/ouverture',
        quoi: 'Le geste exact, étape par étape : comment on fait, ici, chez L’Atelier By.',
        qui: 'La personne du poste concerné (vente, cuisson, production, nettoyage).',
        quand: 'Au moment du geste : à l’ouverture (0.1), en journée (0.2), l’après-midi (0.3), à la fermeture (0.4).',
        ou: 'La tablette du poste, onglets Ouverture, Journée de travail, Fermeture ; en FR et en NL.',
        comment: 'Une étape à la fois, avec sa photo ; les points critiques en rouge ; un quiz à la fin.',
        pourquoi: 'Pour que le geste soit le même dans chaque magasin, quel que soit celui qui le fait.',
        valide: 'Le responsable l’a « vu faire » et valide avec son PIN ; toutes les SOP d’une compétence vues → compétence cochée au panel.',
        code: '0.1.01 (0 : SOP · 1 : ouverture · 01 : numéro)', ex: ['0.1.01 · Ouverture du magasin et des comptoirs', 'data-tbx="ouv-mag" data-tbx-titre="Ouverture du magasin et des comptoirs"'] },
      { k: 'chk', nom: 'Checklists', mot: 'Vérifier', coul: '#78554B', fd: '#78554B', en: '#F5EFE4', n: '', lien: '../task/?vue=checklists',
        quoi: 'La liste des tâches à cocher chaque jour, à heure fixe.',
        qui: 'L’équipe du magasin, selon son poste (« Fait par ») ; le contrôleur note les photos.',
        quand: 'Chaque jour, ou chaque semaine, ou chaque mois, à l’heure de la checklist.',
        ou: 'L’application du magasin ; le suivi dans le dashboard magasin, onglet Tâches.',
        comment: 'On coche chaque tâche ; une tâche à photo n’est faite que si la photo est rendue.',
        pourquoi: 'Pour vérifier chaque jour que la SOP a bien été appliquée.',
        valide: 'Les photos sont notées de 1 à 5 ; sous 4, c’est une non-conformité à corriger.',
        code: '1.1.01 (1 : qui, de 1 Vente à 5 Gestion · 1 : quand · 01 : numéro)', ex: ['1.1.01 · Ouverture de la boutique', 'href="#/sop/chk-ac-01"'] },
    ];
    // Les couleurs des couvertures du catalogue des manuels (22/11/2026, Sam : « gardons les codes couleur des catalogues ») :
    // le manuel opératoire en Ruby, les standards en Noir, les checklists en brun ; les formations, hors catalogue, en contour Ruby.
    const ic = x => `<span class="ac-ic${x.ct ? ' ct' : ''}" style="--c:${x.coul};--fd:${x.fd};--en:${x.en}"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${AC_ICO[x.k]}"/></svg></span>`;
    const tete = COLS.map(x => `<th${x.ct ? ' class="ct"' : ''} style="--c:${x.coul}">${ic(x)}<span class="ac-mot">${esc(x.mot)}</span><a class="ac-nom" href="${x.lien}"${x.k === 'chk' ? ' target="_blank" rel="noopener"' : ''}>${esc(x.nom)}</a><small>${esc(x.n)}</small></th>`).join('');
    const lignes = AC_LIGNES.map(([k, l]) => `<tr class="ac-${k}"><th scope="row">${esc(l)}</th>${COLS.map(x => k === 'ex'
      ? `<td><a class="ac-ex" ${x.ex[1]}>${esc(x.ex[0])}</a></td>` : `<td>${esc(x[k])}</td>`).join('')}</tr>`).join('');
    const tg = (x, t) => `<span class="ac-tg${x.ct ? ' ct' : ''}" style="--fd:${x.fd};--en:${x.en}">${t}</span>`;
    const h = `<div class="ac-phrase">En une phrase : la ${tg(COLS[0], 'formation')} apprend le métier, le ${tg(COLS[1], 'manuel')} explique pourquoi,
      la ${tg(COLS[2], 'SOP')} montre comment faire, la ${tg(COLS[3], 'checklist')} vérifie chaque jour que c’est fait.</div>
      <div class="card ac-tab"><table><colgroup><col class="ac-c0"><col><col><col><col></colgroup><thead><tr><th></th>${tete}</tr></thead><tbody>${lignes}</tbody></table></div>`;
    return { titre: 'Bienvenue', kicker: 'Formation, manuel, SOP, checklist : la différence, noir sur blanc', corps: h, large: true };
  }

  /* ── Réglages › Données du panel ──────────────────────────────────────── */

  function ecranDonnees() {
    const R = C.S.ref;
    const n = k => R && Array.isArray(R[k]) ? R[k].length : null;
    const cartes = [['tableau', 'Carte des métiers', 'Les postes du panel et leurs effectifs', null], ['postes', 'Postes & sous-postes', 'Les postes du panel et leurs niveaux', n('postes')],
      ['competences', 'Compétences du panel', 'Les compétences de TF Buddy', n('competences')], ['formations', 'Évaluations du panel', 'Les évaluations [FO-xx]', n('formations')],
      ['procedures', 'Procédures du panel', 'Les procédures opératoires de TF Buddy', n('procedures')], ['ressources', 'Base de connaissances', 'Les documents de référence', n('ressources')],
      ['produit', 'Compétences produit', 'Les compétences produit du panel', n('competencesProduit')],
      ['api', 'Routes API', 'La documentation des routes du panel', null]];
    const h = `<div class="pt-donnees">${cartes.map(([k, t, s, nb]) => `<a class="card pt-carte" href="#/${k}"><span class="pt-carte__t">${esc(t)}</span><span class="pt-carte__s">${esc(s)}</span>${nb != null ? `<span class="pt-carte__n">${nb}</span>` : ''}</a>`).join('')}</div>`;
    return { titre: 'Données du panel', kicker: 'Réglages', corps: h, large: true };
  }

  /* ── Gestes ───────────────────────────────────────────────────────────── */

  async function basculerPhase(code, ph) {
    const f = X && X.fo[code];
    if (!f || P.occupe) { return; }
    const nouv = f.phases.includes(ph) ? f.phases.filter(k => k !== ph) : PH.filter(k => k === ph || f.phases.includes(k));
    if (!nouv.length && !confirm(`Retirer ${code} de toutes les phases ? Elle n’apparaîtra plus dans les formations.`)) { return; }
    P.occupe = 'fo:' + code; P.msg = null; C.rendre(true);
    try {
      const r = await C.appel('PUT', '/formation/ref/formations/' + enc(code), { phases: nouv });
      f.phases = r.phases;
      P.msg = { txt: `${code} : ${r.phases.length ? r.phases.map(nomPh).join(', ') : 'aucune phase'}.`, genre: '' };
      // La formation quitte la phase affichée : on y reste, la fiche se ferme.
      const a = C.S.route.a;
      if (a[1] === code && !r.phases.includes(a[0])) { location.hash = '#/rfformations/' + (r.phases[0] || a[0]) + (r.phases[0] ? '/' + enc(code) : ''); }
    } catch (e) {
      P.msg = { txt: 'Phases non enregistrées : ' + e.message, genre: 'warn' };
    }
    P.occupe = null; C.rendre(true);
  }

  async function relier(code, v) {
    if (P.occupe) { return; }
    if (!v && !confirm(`${code} : ne plus relier aucune compétence du panel ? Le « vu faire » ne cochera plus rien pour elle.`)) { C.rendre(true); return; }
    P.occupe = 'cor:' + code; P.msg = null; C.rendre(true);
    try {
      await C.appel('PUT', '/formation/ref/correspondance/' + enc(code), { panelId: v ? +v : null });
      const nom = v && P.cor ? ((P.cor.liste || []).find(p => String(p.id) === String(v)) || {}).nom : '';
      P.msg = { txt: v ? `${code} relié au panel : ${nom || '#' + v}.` : `${code} : aucune compétence du panel.`, genre: '' };
      chargerCor(true); charger(true);
    } catch (e) {
      P.msg = { txt: 'Correspondance non enregistrée : ' + e.message, genre: 'warn' };
    }
    P.occupe = null; C.rendre(true);
  }
  function chargerCor(forcer) {
    if ((P.cor && !forcer) || P.corCharge) { return; }
    P.corCharge = true; P.corErr = null;
    C.lire('/formation/ref/correspondance', 120000).then(d => { P.cor = d; P.corCharge = false; C.rendre(true); },
      e => { P.corErr = e.message; P.corCharge = false; C.rendre(true); });
  }

  function charger(forcer) {
    if ((P.ref && !forcer) || P.charge) { return; }
    P.charge = true; P.err = null;
    C.lire('/formation/ref?detail=1', 30000).then(d => { P.ref = d; P.charge = false; C.rendre(true); },
      e => { P.err = e.message; P.charge = false; C.rendre(true); });
  }

  function brancher(root) {
    root.addEventListener('click', ev => {
      const t = ev.target.closest && ev.target.closest('[data-pa]');
      if (!t) { return; }
      const k = t.getAttribute('data-pa');
      if (k === 'phase') { ev.preventDefault(); basculerPhase(t.getAttribute('data-code'), t.getAttribute('data-ph')); }
      if (k === 'poste') { C.S.f.ptPoste = t.getAttribute('data-v') || ''; C.rendre(true); }
      if (k === 'compF') { C.S.f.pcF = t.getAttribute('data-v') || ''; C.rendre(true); }
      if (k === 'relire') { charger(true); }
      if (k === 'cor') { relier(t.getAttribute('data-code'), t.getAttribute('data-v')); }
      if (k === 'corRelire') { chargerCor(true); }
      if (k === 'opPoste') { C.S.f.opPoste = t.getAttribute('data-v') || ''; C.rendre(true); }
      if (k === 'sopsRelire') { chargerSops(true); }
    });
    root.addEventListener('change', ev => {
      const t = ev.target.closest && ev.target.closest('[data-pach]');
      if (t && t.getAttribute('data-pach') === 'cor' && t.value) { relier(t.getAttribute('data-code'), t.value); }
      if (t && t.getAttribute('data-pach') === 'moment') { changerMoment(t.getAttribute('data-id'), t.value); }
    });
  }

  /* ── Branchement sur formation-sop.js et formation.js ─────────────────── */

  // #/tablettes (la gestion des PIN par magasin) mène à « La tablette » : elle est ouverte et la même pour tous (06/11/2026).
  const versTablette = () => { setTimeout(() => { if (C.S.route.ecran === 'tablettes') { location.replace('#/operationnel/tablette'); } }, 0); return { titre: 'La tablette', kicker: 'Opérationnel', corps: '<p class="muted">…</p>' }; };
  const ECRANS = { accueil: ecranAccueil, rfformations: ecranFormations, rfmetiers: ecranPostes, rfcompetences: ecranCompetences, rfdonnees: ecranDonnees, operationnel: ecranOperationnel, tablettes: versTablette };
  Object.keys(ECRANS).forEach(k => { FS.ecrans[k] = ECRANS[k]; });
  const initAvant = FS.init, apresAvant = FS.apres;
  FS.init = function (ctx, root) { initAvant.call(FS, ctx, root); C = ctx; brancher(root); };
  FS.apres = function (e, a) {
    apresAvant.call(FS, e, a);
    if (e === 'rfformations' || e === 'rfmetiers' || e === 'rfcompetences') { charger(false); }
    if (e === 'rfcompetences' && a[0] && a[0] !== 'produit') { chargerCor(false); }   // la fiche d'une compétence règle sa correspondance
    if (e === 'operationnel' || e === 'accueil') { chargerSops(false); }
    if (e === 'accueil') { charger(false); }
  };

  /*
   * Le rail du portail (lu par formation.js, rendu par le rail commun rail.js, 17/12/2026 : spec
   * docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md, annexe « Formation » ; maquette
   * docs/maquettes/rail-unifie/apres.html?p=formation). Un groupe = { titre, items } ; une entrée =
   * { id, label, ico, href, ext?, ecrans?, ecran, sous?, parDefaut? } :
   *   - id : la clé de l'écran compté (« Usage des portails ») = l'écran, suivi de « _ » et de la première partie de sa
   *     sous-adresse quand l'entrée en a une (operationnel_ouverture, rfformations_pre) ; une entrée « ext » (une page à
   *     part, ↗, nouvel onglet) n'en a pas : elle ne se compte ni ne se déclare ;
   *   - ecrans : les autres écrans où l'entrée reste allumée (comptés sous elle) ;
   *   - ecran, sous, parDefaut : de quoi calculer la clé d'une adresse (cle(), plus bas) ; parDefaut = l'entrée de
   *     l'écran ouvert sans sous-adresse (#/operationnel : la journée).
   * Les écrans d'avant restent à leur adresse, rangés sous Données du panel. Les cinq collections de vidéos ont quitté le
   * rail (la médiathèque y mène).
   */
  const ecranDe = (ecran, label, ico, o) => Object.assign({ id: ecran + (o && o.sous ? '_' + o.sous.split('/')[0] : ''),
    label, ico, href: '#/' + ecran + (o && o.sous ? '/' + o.sous : ''), ecran }, o || {});
  const pageDe = (href, label, ico) => ({ label, ico, href, ext: true });

  // Les icônes d'Ouvertures (celles de la maquette), par entrée : la vue du suivi, sinon la clé de l'écran de Formation.
  const ICO_OUV = { dossiers: 'dossier', taches: 'horloge', agenda: 'cal', formation: 'cap', rfformations: 'livre',
    rfformations_pre: 'form', rfcompetences: 'coche', rfform: 'livre', examens: 'controle', rfexamens: 'question',
    formateurs: 'crm', renouvellements: 'boucle', equipes: 'groupe', reglages: 'reglages' };
  /** Le rail d'Ouvertures, depuis son menu (ouvertures.js) : un écran d'ici, ou une vue de la page du suivi, à côté
   *  (« ../#vue », même portail : même onglet, id = la vue, celle que la page du suivi compte). */
  function railOuvertures() {
    return OUV.MENU.map(g => ({ titre: g.titre, items: g.entrees.map(e => {
      if (!e.fo) { return { id: e.sf, label: e.libelle, ico: ICO_OUV[e.sf] || 'dossier', href: '../#' + e.sf }; }
      const it = ecranDe(e.fo, e.libelle, '', e.sous ? { sous: e.sous } : null);
      it.ico = ICO_OUV[it.id] || 'livre';
      if (e.allume && e.allume.length) { it.ecrans = e.allume.slice(); }
      return it;
    }) }));
  }

  const RAIL = MODE === 'ouvertures' ? railOuvertures() : [
    // « Formation continue » s'allume aussi sur les formations continues (#/rfformations/con).
    { titre: 'Formation', items: [ecranDe('accueil', 'Accueil', 'home'), ecranDe('rfcontinue', 'Formation continue', 'cap', { ecrans: ['rfformations'] }),
      ecranDe('rfmetiers', 'Postes', 'groupe'),
      ecranDe('rfdonnees', 'Données du panel', 'rapport', { ecrans: ['tableau', 'postes', 'competences', 'formations', 'procedures', 'ressources', 'produit', 'api'] })] },
    { titre: 'SOP du magasin', items: [ecranDe('operationnel', 'Ouverture', 'aube', { sous: 'ouverture' }),
      ecranDe('operationnel', 'Journée de travail', 'soleil', { sous: 'journee', parDefaut: true }),
      ecranDe('operationnel', 'Fermeture', 'lune', { sous: 'fermeture' }), ecranDe('operationnel', 'La tablette', 'tablette', { sous: 'tablette' })] },
    { titre: 'Rédaction', items: [ecranDe('sopred', 'Rédaction des SOP', 'creer', { ecrans: ['sop', 'sopnouvelle', 'rfclasseur', 'rfphase', 'rfposte', 'manuel'] }),
      ecranDe('sopcomp', 'Compétences ↔ SOP', 'etoile'), ecranDe('rfcompetences', 'Compétences produit', 'coche', { sous: 'produit' })] },
    // La médiathèque (26/11/2026) : gérer les vidéos filmées (mediatheque.js), puis toute la médiathèque du catalogue.
    { titre: 'Médiathèque', items: [ecranDe('mediatheque', 'Gérer les vidéos', 'video'), pageDe('catalogue/#/videos', 'Toute la médiathèque', 'photo')] },
    // Les documents (19/11/2026, Sam) : des pages à part du module.
    { titre: 'Documents', items: [pageDe('catalogue/', 'Catalogue des manuels', 'livre'), pageDe('catalogue/depliant.html', 'Dépliant des manuels', 'livre')] },
  ];

  /** La clé de l'écran ouvert à #/ecran/a… : celle de l'entrée du rail à sous-adresse qui le porte, sinon l'écran. */
  function cle(ecran, a) {
    a = a || [];
    for (const g of RAIL) {
      for (const it of g.items) {
        if (it.ext || it.ecran !== ecran || !it.sous) { continue; }
        const n = it.sous.split('/').length;
        if (a.slice(0, n).join('/') === it.sous || (it.parDefaut && !a[0])) { return it.id; }
      }
    }
    return ecran;
  }

  /** Le compte du pied du rail, depuis /acces/moi (window.ACCES de garde.js) : nom ; « Administrateur · siège » ou « Siège ». */
  function compte(acces) {
    if (!acces) { return null; }
    const c = acces.compte || null;
    return { nom: String(acces.nom || (c && c.nom) || ''), role: c && c.admin ? 'Administrateur · siège' : 'Siège' };
  }

  window.FormationPortail = {
    defaut: MODE === 'ouvertures' ? 'rfformations' : 'accueil',
    mode: MODE,
    relire: () => charger(true),
    titres: { accueil: 'Accueil', rfformations: 'Formations', rfcontinue: 'Formation continue', rfexamens: 'Examens théoriques', rfmetiers: 'Postes', rfcompetences: 'Compétences', rfdonnees: 'Données du panel', operationnel: 'Opérationnel', sopnouvelle: 'Nouvelle SOP', mediatheque: 'Médiathèque' },
    // Le portail Ouvertures (16/12/2026) : son rail vient de son menu (ouvertures.js) ; Formations (pré-ouverture et
    // lancement), Examens théoriques et Compétences du franchisé y sont partis.
    rail: RAIL,
    cle,
    compte,
  };
  // Pour les tests (node formation/bin/tests_rail_formation.cjs).
  if (typeof module === 'object' && module && module.exports) { module.exports = window.FormationPortail; }
})(window.FormationSop);
