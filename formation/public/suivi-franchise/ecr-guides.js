/* Le Suivi franchisé (12/12/2026) — les écrans « Examens théoriques », « Renouvellements » (page Formation des candidats,
 * /formation-candidats/) et « Équipes des magasins » (Suivi franchisé) :
 * les onglets « Par dossier » et « Examen et renouvellements » de l'écran Guides du CRM (VueGuides.tsx) réécrits sans
 * changer ce qu'ils font, répartis en trois écrans. Le pack de signature reste au CRM ; les règles d'étape sont dans
 * les Réglages (Task 12).
 *   #examens[?voir=<d>]  un dossier par ligne : étape, journée test (bloc 10 « mise en route · examen » validé, réussi),
 *                        blocs, examen théorique (colonne fixe de 190 px : « Ouvrir l’examen », essais, « ✓ réussi le … »,
 *                        « ＋ 1 essai » après deux échecs), attestation, équipe, ouverture, ce qui reste à faire ; « › »
 *                        déplie les passages du dossier (mode, essai, thèmes, résultat). <d> = for_sf_dossiers.id : ses
 *                        passages dépliés d'office.
 *   #renouvellements     les compétences à renouveler (candidat, bloc, dernière validation, échéance, jours restants,
 *                        formateur) ; « ✓ Renouvelée » (date, réussie ou non, commentaire).
 *   #equipes             par dossier, ses collaborateurs (profil, plan validé le / par) ; « ＋ Collaborateur »,
 *                        « ✓ Plan validé », « ✕ ».
 * Routes : GET /guides (la liste des dossiers, leur examen, leur équipe, les renouvellements), GET /guides/etat (un
 * dossier relu après un geste), GET /examens/dossier, POST /examens/ouvrir, POST /examens/essai, POST /guides/recyclage,
 * POST /guides/equipe, PUT|DELETE /guides/equipe/{id} ; GET /dossiers (l'étape, le lien vers le dossier, les compteurs
 * du rail).
 */
(function () {
  'use strict';
  const SF = window.SF;
  const esc = SF.esc;
  const $ = id => document.getElementById(id);

  const REFUS = {
    prospect: 'Le dossier n’est pas désigné.', nom: 'Le nom du collaborateur manque.', item: 'La compétence n’est pas désignée.',
    introuvable: 'Ce collaborateur n’existe plus : rechargez l’écran.',
  };
  const dire = e => SF.dire(e, REFUS);
  const pluriel = (n, un, plus) => n + ' ' + (n > 1 ? plus : un);
  const plat = t => String(t || '').toLocaleLowerCase('fr').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const jm = d => SF.fDc(d);
  const heure = d => { const m = /\d{2}:\d{2}/.exec(String(d || '')); return m ? m[0] : ''; };
  const pad = n => String(n).padStart(2, '0');
  const aujIso = () => { const d = new Date(); return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`; };
  const maj1 = t => (t ? t.charAt(0).toUpperCase() + t.slice(1) : t);
  /** Un badge dans sa colonne de largeur fixe (rectangle 6 px, toute la largeur). */
  const bd = (txt, ton, titre) => `<span class="sf-cd-bd sf-cd-bd--${ton}"${titre ? ` title="${esc(titre)}"` : ''}>${esc(txt)}</span>`;
  const col = (w, html, cls) => `<span class="sf-c${cls ? ' ' + cls : ''}" style="width:${w}px">${html}</span>`;
  const champ = (id, l, html) => `<label class="sf-d-champ" for="${id}"><span>${esc(l)}</span>${html}</label>`;

  /* --- la lecture commune aux trois écrans -------------------------------------------------------------------------- */
  // GET /guides (dossiers, examen, équipe, renouvellements) et GET /dossiers?filtre=tous (l'étape et son nombre, l'id du
  // dossier pour le lien, les compteurs du rail). Chaque lecture écrit dans l'état `st` qui l'a lancée.
  function lire(st) {
    return Promise.all([SF.api('GET', '/guides'), SF.api('GET', '/dossiers?filtre=tous').catch(() => null)]).then(([g, l]) => {
      st.g = g;
      st.erreur = null;
      if (l) {
        st.lignes = {};
        (l.dossiers || []).forEach(x => { st.lignes[x.nom] = x; });
        SF.compteurs(l.compteurs);
      }
    }, e => { st.g = null; st.erreur = 'Le suivi des dossiers n’a pas pu être lu : ' + dire(e); });
  }
  /** Les compteurs du rail, relus après un geste (examens à ouvrir, renouvellements dans les 30 jours) : la lecture regroupée du noyau. */
  const relireCompteurs = SF.relireCompteurs;
  const lienDossier = (st, nom) => (st.lignes && st.lignes[nom]
    ? `<a class="sf-nom sf-cd-lien" href="${SF.lien('dossier', { id: +st.lignes[nom].id })}" title="Ouvrir le dossier">${esc(nom)}</a>` : `<span class="sf-nom">${esc(nom)}</span>`);

  /** L'écran : la lecture, puis `rendre` (ou l'erreur et « Réessayer »). `etat` = l'état neuf de l'écran. */
  function ecran(titre, kicker, etat, poser, rendre) {
    const st = etat;
    poser(st);
    const g = SF.gen();
    return lire(st).then(() => {
      if (!SF.encore(g) || !st.actuel()) return null;
      if (!st.g) {
        SF.entete(kicker, titre, '');
        SF.ACT = { reessayer: () => SF.aller(location.hash) };
        $('page').innerHTML = `<div class="card"><p class="error">${esc(st.erreur)}</p><button type="button" class="btn" data-a="reessayer">Réessayer</button></div>`;
        return null;
      }
      return rendre(st, g);
    });
  }

  /** La recherche de l'en-tête : filtre les lignes [data-q] de `zone` ; `rien` dit « aucune ne correspond » ou `vide`. */
  function chercher(zone, q, rien, vide) {
    const n = plat(String(q || '').trim());
    const lignes = document.querySelectorAll(`#${zone} > [data-q]`);
    let vus = 0;
    lignes.forEach(x => { const ok = !n || x.dataset.q.includes(n); x.hidden = !ok; if (ok) vus++; });
    const r = $(rien);
    if (!r) return;
    r.hidden = vus > 0;
    r.textContent = lignes.length ? 'Aucune ligne ne correspond.' : vide;
  }
  const recherche = (id, titre) => `<input type="search" class="sf-recherche" id="${id}" placeholder="Rechercher…" title="${esc(titre)}" aria-label="${esc(titre)}">`;
  /** Remplace un bloc (data-k) par son nouveau HTML, le bouton actif (data-f) retrouvé. */
  function remplacer(el, html) {
    if (!el) return;
    const a = document.activeElement && el.contains(document.activeElement) && document.activeElement.dataset ? document.activeElement.dataset.f : null;
    const t = document.createElement('div');
    t.innerHTML = html;
    const neuf = t.firstElementChild;
    neuf.hidden = el.hidden;
    el.replaceWith(neuf);
    if (a) { const x = neuf.querySelector(`[data-f="${CSS.escape(a)}"]`); if (x) x.focus(); }
  }
  function occupe(b, oui) { if (b && b.isConnected) { b.disabled = oui; b.classList.toggle('is-busy', oui); } }

  /* ================================================================================================================ */
  /* --- Examens théoriques (#examens) ------------------------------------------------------------------------------ */
  let X = null;   // {g, lignes, erreur, ouverts (Set des noms dépliés), passages: {nom: {etat, passages} | {lecture} | {erreur}}}
  const COLS_EX = [['nom', 'Candidat · lieu', 210], ['etape', 'Étape', 150], ['j10', 'Journée test', 136], ['blocs', 'Blocs', 88],
    ['th', 'Examen théorique', 190], ['att', 'Attestation', 104], ['eq', 'Équipe', 64], ['ouv', 'Ouverture', 80]];
  const TITRES_EX = {
    j10: 'Bloc 10 « mise en route · examen » : validé et signé par le formateur, ses compétences bloquantes réussies',
    blocs: 'Blocs de formation validés et signés', th: 'Questions du portail de formation, passé dans l’application du candidat',
    att: 'Attestation de fin de formation initiale', eq: 'Plans de formation de l’équipe validés',
  };
  const lx = k => COLS_EX.find(c => c[0] === k)[2];
  const dos = i => X.g.dossiers[+i];

  /** L'examen théorique d'un dossier (questions du portail de formation, passé dans l'application) : état et geste. */
  function theorique(d, i) {
    const th = d.theorique;
    // Chaque état dans la même case de 112 px d'une ligne à l'autre (badge, ou « Ouvrir l’examen »), le bouton à côté.
    const cas = html => `<span class="sf-ex-th">${html}</span>`;
    if (!th) return cas(bd('—', 'neutre'));
    if (!th.banque) return cas(bd('questions illisibles', 'neutre', 'Le portail de formation ne rend pas les questions pour le moment.'));
    if (th.reussi) return cas(bd('✓ réussi le ' + jm(th.reussiLe), 'ok', 'Réussi le ' + SF.fD(th.reussiLe)));
    if (!th.ouvert) {
      return cas(`<button type="button" class="btn btn--sm sf-ex-ouvrir" data-a="ouvrirEx" data-i="${i}" data-f="ox:${i}" title="L’examen final s’ouvre dans l’application du candidat (onglet Compétences › Examen théorique). L’entraînement, lui, est libre.">Ouvrir l’examen</button>`);
    }
    const epuise = th.essaisFaits >= th.essais;
    // Court, pour tenir dans la case de 112 px (« 2/2 · 1 à refaire ») ; en entier dans le title.
    const txt = th.essaisFaits ? `${th.essaisFaits}/${th.essais} · ${(th.aRefaire || []).length} à refaire` : 'ouvert · à passer';
    const tip = [th.essaisFaits ? `Essai ${th.essaisFaits}/${th.essais} · ${(th.aRefaire || []).length} à refaire` : txt,
      (th.aRefaire || []).length ? 'À refaire : ' + th.aRefaire.join(', ') : ''].filter(Boolean).join(' — ');
    return cas(bd(txt, epuise ? 'ko' : 'or', tip)
      + (epuise ? `<button type="button" class="btn btn--sm" data-a="essaiEx" data-i="${i}" data-f="ex:${i}" title="Après l’entretien avec le formateur : un essai de plus, sur les thèmes à refaire.">＋ 1 essai</button>` : ''));
  }
  /** Ce qui reste à faire (les raisons que le CRM disait au survol). */
  function reste(d) {
    const out = [];
    if (d.examen.valideLe && !d.examen.reussi) out.push(`bloc 10 : ${pluriel(+d.examen.rates || 0, 'compétence bloquante', 'compétences bloquantes')} à refaire`);
    const th = d.theorique;
    if (th && th.banque && !th.reussi) {
      out.push(!th.ouvert ? 'examen théorique à ouvrir' : (th.aRefaire || []).length ? `examen théorique : ${th.aRefaire.join(', ')} à refaire` : 'examen théorique à passer');
    }
    if (!d.formation.complet && (d.formation.manque || []).length) out.push(d.formation.manque.join(' · '));
    const n = d.equipe.length;
    const v = d.equipe.filter(x => x.valideLe).length;
    if (!n) out.push('aucun collaborateur dans l’équipe');
    else if (v < n) out.push(`plans de l’équipe : ${v}/${n} validés`);
    return maj1(out.join(' · '));
  }
  function ligneEx(d, i) {
    const l = (X.lignes || {})[d.nom];
    const e = l ? l.etape : { i: d.etape, n: 0, nom: d.etapeNom, couleur: '' };
    const t = SF.teinte(e.couleur);
    const etape = `<span class="sf-etape" style="background:${t.fond};color:${t.texte}" title="${esc(e.nom || '')}">`
      + (e.n ? `<span class="sf-etape__n">${(+e.i || 0) + 1}/${+e.n}</span>` : '') + `<span class="sf-etape__nom">${esc(e.nom || '—')}</span></span>`;
    const ex = d.examen;
    const j10 = ex.valideLe ? (ex.reussi ? bd('✓ réussi le ' + jm(ex.valideLe), 'ok', 'Bloc 10 « mise en route · examen » validé et signé le ' + SF.fD(ex.valideLe))
      : bd('✗ à refaire · bloc 10', 'ko', pluriel(+ex.rates || 0, 'compétence bloquante ratée', 'compétences bloquantes ratées')))
      : bd('à planifier', 'neutre', 'Le bloc 10 « mise en route · examen » n’est pas encore validé et signé par le formateur.');
    const fo = d.formation;
    const manque = (fo.manque || []).join(' · ');
    const blocs = bd(`${+fo.valides}/${d.formateurs.length} blocs`, fo.complet ? 'ok' : fo.valides ? 'or' : 'neutre', manque);
    const att = fo.complet
      ? `<a class="sf-cd-bd sf-cd-bd--ok sf-ex-att" href="${esc(SF.url('/formation/attestation?prospect=' + encodeURIComponent(d.nom)))}" target="_blank" rel="noopener" title="L’attestation de fin de formation (PDF)">✓ Attestation</a>`
      : bd('à délivrer', 'neutre', manque);
    const eqV = d.equipe.filter(x => x.valideLe).length;
    const eq = d.equipe.length ? bd(`${eqV}/${d.equipe.length}`, eqV === d.equipe.length ? 'ok' : 'or', 'Plans de formation de l’équipe validés') : bd('—', 'neutre', 'Aucun collaborateur dans l’équipe');
    const ouv = d.countdown && d.countdown.ouverture ? esc(SF.fD(d.countdown.ouverture)) : '<span class="sf-mut">—</span>';
    const ouvert = X.ouverts.has(d.nom);
    const r = reste(d);
    return `<div class="sf-ex-d" data-k="ex:${i}" data-q="${esc(plat(d.nom + ' ' + (d.zone || '')))}"><div class="sf-ligne sf-ex-l">`
      + col(lx('nom'), `<button type="button" class="sf-ex-plier" data-a="plier" data-i="${i}" data-f="pl:${i}" aria-expanded="${ouvert}" title="Les passages de l’examen théorique"><span class="sf-cd-chev${ouvert ? ' is-on' : ''}">›</span></button>`
        + `<span class="sf-ex-nom">${lienDossier(X, d.nom)}<small class="sf-mut">${esc(d.zone || '—')}</small></span>`, 'sf-ex-c1')
      + col(lx('etape'), etape) + col(lx('j10'), j10) + col(lx('blocs'), blocs) + col(lx('th'), theorique(d, i)) + col(lx('att'), att)
      + col(lx('eq'), eq) + col(lx('ouv'), ouv, 'sf-petit')
      + `<span class="sf-c--reste sf-petit sf-ex-reste${r ? '' : ' is-vide'}"${r ? ` title="${esc(r)}"` : ''}>${r ? esc(r) : '<span class="sf-mut">—</span>'}</span></div>`
      + (ouvert ? passages(d, i) : '') + '</div>';
  }

  /** Les passages d'un dossier (GET /examens/dossier) : l'ouverture, les essais, chaque passage et ses thèmes. */
  function passages(d, i) {
    const p = X.passages[d.nom];
    if (!p || p.lecture) return '<div class="sf-ex-det"><div class="sf-mut sf-petit sf-ex-lect">Lecture des passages…</div></div>';
    if (p.erreur) return `<div class="sf-ex-det"><p class="error sf-petit">${esc(p.erreur)}</p><button type="button" class="btn btn--sm" data-a="passagesRelire" data-i="${i}" data-f="pr:${i}">Réessayer</button></div>`;
    const e = p.etat;
    const tete = e.ouvert ? `Examen final ouvert le ${SF.fD(e.ouvertLe)}${e.ouvertPar ? ' par ' + e.ouvertPar : ''} · ${pluriel(+e.essaisFaits, 'essai fait', 'essais faits')} sur ${+e.essais}`
      : e.ouvertLe ? `Examen final fermé (ouvert le ${SF.fD(e.ouvertLe)})` : 'Examen final pas encore ouvert';
    const nomTheme = t => (t.nom && (t.nom.fr || t.nom.nl)) || t.code;
    const themes = x => {
      const ts = (x.resultat && x.resultat.themes) || [];
      if (!ts.length) return x.theme ? `<span>${esc(x.theme)}</span>` : '<span class="sf-mut">—</span>';
      return ts.map(t => `<span class="sf-ex-tr sf-ex-tr--${t.reussi ? 'ok' : 'ko'}" title="${esc(`${+t.bons}/${+t.n} bonnes réponses${t.bloqRatee ? ' · une question bloquante ratée' : ''}`)}">${esc(nomTheme(t))} ${+t.pct} %${t.bloqRatee ? ' · bloquante ratée' : ''}</span>`).join('<span class="sf-mut"> · </span>');
    };
    const quand = v => (v ? `${esc(SF.fD(v))} <span class="sf-mut">${esc(heure(v))}</span>` : '');
    const lignes = p.passages.map(x => '<div class="sf-ligne sf-ex-pl">'
      + col(150, x.mode === 'final' ? `Final · essai ${+x.essai}` : 'Entraînement')
      + `<span class="sf-c--reste sf-ex-trs">${themes(x)}</span>`
      + col(124, quand(x.debut), 'sf-petit') + col(124, x.fin ? quand(x.fin) : '<span class="sf-mut">en cours</span>', 'sf-petit')
      + col(96, x.reussi === null ? bd('en cours', 'neutre') : x.reussi ? bd('réussi', 'ok') : bd('à refaire', 'ko')) + '</div>').join('');
    return `<div class="sf-ex-det"><div class="sf-petit sf-ex-dt">${esc(tete)}${e.banque ? '' : ` · <span class="sf-cd-ko">${esc(e.erreur || 'questions illisibles')}</span>`}</div>`
      + (p.passages.length
        ? `<div class="sf-tete sf-ex-pt">${col(150, 'Passage')}<span class="sf-c--reste">Thèmes</span>${col(124, 'Commencé')}${col(124, 'Terminé')}${col(96, 'Résultat')}</div>${lignes}`
        : '<div class="sf-mut sf-petit sf-ex-lect">Aucun passage.</div>') + '</div>';
  }
  function lirePassages(st, nom) {
    st.passages[nom] = { lecture: true };
    return SF.api('GET', '/examens/dossier?prospect=' + encodeURIComponent(nom)).then(r => { st.passages[nom] = { etat: r.etat, passages: r.passages || [] }; },
      e => { st.passages[nom] = { erreur: 'Les passages n’ont pas pu être lus : ' + dire(e) }; });
  }
  /** Redessine la ligne (et ses passages) du dossier i. */
  function majEx(i) {
    const el = document.querySelector(`#sf-ex-lignes > [data-k="ex:${+i}"]`);
    if (el) remplacer(el, ligneEx(dos(i), +i));
    sousTitreEx();
  }
  function sousTitreEx() {
    const s = $('sf-ex-sous');
    if (!s) return;
    const ds = X.g.dossiers;
    const reussis = ds.filter(d => d.theorique && d.theorique.reussi).length;
    const enCours = ds.filter(d => d.theorique && d.theorique.ouvert && !d.theorique.reussi).length;
    s.textContent = [pluriel(ds.length, 'dossier', 'dossiers'), pluriel(enCours, 'examen ouvert', 'examens ouverts'), pluriel(reussis, 'réussi', 'réussis')].join(' · ');
  }
  /** Après un geste : le dossier relu (GET /guides/etat), ses passages s'ils sont dépliés, les compteurs du rail. */
  /** Après un geste : le dossier relu (GET /guides/etat), ses passages s'ils sont dépliés, les compteurs du rail ; rien
   *  n'est écrit ni redessiné si l'écran a changé (st ≠ X). `focus` : le data-f à qui rendre le focus. */
  function relireDossier(st, i, focus) {
    const d = st.g.dossiers[+i];
    const g = SF.gen();
    return Promise.all([SF.api('GET', '/guides/etat?prospect=' + encodeURIComponent(d.nom)).then(r => {
      if (r.theorique) d.theorique = r.theorique;
      if (r.examen) d.examen = r.examen;
    }, e => { if (st === X) SF.toast('La ligne n’a pas pu être relue : ' + dire(e), true); }),
    st.ouverts.has(d.nom) ? lirePassages(st, d.nom) : null]).then(() => {
      relireCompteurs();
      if (!SF.encore(g) || st !== X) return;
      majEx(i);
      if (focus) { const x = document.querySelector(`#sf-ex-lignes [data-f="${CSS.escape(focus)}"]`); if (x) x.focus(); }
    });
  }
  function examenGeste(b, chemin, ok, focus) {
    const st = X;
    const i = +b.dataset.i;
    const d = dos(i);
    occupe(b, true);
    SF.api('POST', chemin, { prospect: d.nom }).then(r => {
      if (r.etat && d.theorique) Object.assign(d.theorique, { ouvert: r.etat.ouvert, reussi: r.etat.reussi, reussiLe: r.etat.reussiLe, aRefaire: r.etat.aRefaire,
        essaisFaits: r.etat.essaisFaits, essais: r.etat.essais, banque: r.etat.banque });
      SF.toast(ok(d));
      return relireDossier(st, i, focus && focus(i));
    }, e => { occupe(b, false); SF.toast('Impossible : ' + dire(e), true); });
  }
  const ACT_EX = {
    plier: b => {
      const i = +b.dataset.i;
      const d = dos(i);
      if (X.ouverts.has(d.nom)) { X.ouverts.delete(d.nom); majEx(i); return; }
      X.ouverts.add(d.nom);
      const st = X;
      lirePassages(st, d.nom).then(() => { if (st === X && st.ouverts.has(d.nom)) majEx(i); });
      majEx(i);
    },
    passagesRelire: b => { const i = +b.dataset.i; const st = X; lirePassages(st, dos(i).nom).then(() => { if (st === X) majEx(i); }); majEx(i); },
    ouvrirEx: b => examenGeste(b, '/examens/ouvrir', d => `Examen théorique ouvert pour ${d.nom}.`, i => 'pl:' + i),   // le bouton disparaît : le focus va au « › » de la ligne
    essaiEx: b => examenGeste(b, '/examens/essai', () => 'Un essai de plus est ouvert.'),
  };

  SF.vue('examens', params => ecran('Examens théoriques', 'Formation', { g: null, lignes: {}, erreur: null, ouverts: new Set(), passages: {}, actuel() { return this === X; } },
    st => { X = st; R = null; E = null; }, st => {
      // ?voir=<id du dossier> : ses passages dépliés d'office (lus avant d'afficher).
      const voir = +params.get('voir') || 0;
      const nomVoir = Object.keys(st.lignes || {}).find(n => +st.lignes[n].id === voir);
      const g = SF.gen();
      const avant = nomVoir && st.g.dossiers.some(d => d.nom === nomVoir) ? (st.ouverts.add(nomVoir), lirePassages(st, nomVoir)) : Promise.resolve();
      return avant.then(() => {
        if (!SF.encore(g) || st !== X) return;
        SF.ACT = ACT_EX;
        SF.entete('Formation', 'Examens théoriques', recherche('sf-ex-q', 'Un candidat, un lieu'));
        const portail = SF.CFG && SF.CFG.portailFormation;
        $('page').innerHTML = '<div class="sf-ex">'
          + `<div class="sf-petit sf-mut sf-fo-sous"><span id="sf-ex-sous"></span>${portail ? ` · <a class="sf-cd-lien" href="${esc(String(portail).replace(/#.*$/, '') + '#/rfexamens')}" target="_blank" rel="noopener" title="Les thèmes, les questions et leur validation : dans le portail de formation">Questions ↗</a>` : ''}</div>`
          + '<section class="card sf-liste"><div class="sf-defile">'
          + `<div class="sf-tete sf-ex-l">${COLS_EX.map(([k, l, w]) => `<span class="sf-c" style="width:${w}px"${TITRES_EX[k] ? ` title="${esc(TITRES_EX[k])}"` : ''}>${esc(l)}</span>`).join('')}`
          + '<span class="sf-c--reste">Reste à faire</span></div>'
          + `<div id="sf-ex-lignes">${st.g.dossiers.map(ligneEx).join('')}</div><div class="vide" id="sf-ex-rien" hidden></div></div></section></div>`;
        sousTitreEx();
        const q = $('sf-ex-q');
        q.addEventListener('input', () => chercher('sf-ex-lignes', q.value, 'sf-ex-rien', 'Aucun dossier en ouverture.'));
        chercher('sf-ex-lignes', '', 'sf-ex-rien', 'Aucun dossier en ouverture.');
      });
    }), { large: true });

  /* ================================================================================================================ */
  /* --- Renouvellements (#renouvellements) ---------------------------------------------------------------------------- */
  let R = null;   // {g, lignes, erreur}
  const COLS_RN = [['cand', 'Candidat', 180], ['der', 'Dernière', 96], ['ech', 'Échéance', 96], ['j', 'Reste', 110], ['form', 'Formateur', 150], ['act', '', 128]];
  const TITRES_RN = { der: 'Dernière validation (ou dernier renouvellement réussi)', j: 'Jours restants avant l’échéance' };
  const lr = k => COLS_RN.find(c => c[0] === k)[2];
  const ren = i => R.g.renouvellements[+i];

  function jours(x) {
    if (x.jours < 0) return bd(`dépassé ${-x.jours} j`, 'ko', 'Échéance dépassée');
    const txt = 'dans ' + (x.jours > 60 ? `${Math.round(x.jours / 30)} mois` : `${x.jours} j`);
    return bd(txt, x.jours <= 30 ? 'or' : 'neutre', 'Le franchisé et l’équipe sont prévenus par e-mail 30 jours avant l’échéance');
  }
  function ligneRn(x, i) {
    return `<div class="sf-ligne sf-rn-l" data-q="${esc(plat(x.titre + ' ' + x.prospect + ' ' + (x.formateur || '')))}">`
      + `<span class="sf-c--reste sf-rn-comp"><span class="sf-nom" title="${esc(x.titre)}">${esc(x.titre)}</span><small class="sf-mut">Bloc ${+x.bloc} · tous les ${+x.mois} mois</small></span>`
      + col(lr('cand'), lienDossier(R, x.prospect), 'sf-rn-cand')
      + col(lr('der'), esc(SF.fD(x.derniere)), 'sf-petit') + col(lr('ech'), esc(SF.fD(x.echeance)), 'sf-petit')
      + col(lr('j'), jours(x))
      + col(lr('form'), x.formateur ? `<span class="sf-rn-f" title="${esc(x.formateur)}">${esc(x.formateur)}</span>` : '<span class="sf-mut">—</span>', 'sf-petit')
      + col(lr('act'), `<button type="button" class="btn btn--sm" data-a="renouvelee" data-i="${i}" data-f="rn:${i}">✓ Renouvelée</button>`, 'sf-rn-act') + '</div>';
  }
  function dessinerRn() {
    const el = $('sf-rn-lignes');
    if (!el) return;
    el.innerHTML = R.g.renouvellements.map(ligneRn).join('');
    const l = R.g.renouvellements;
    $('sf-rn-sous').textContent = [pluriel(l.length, 'compétence à renouveler', 'compétences à renouveler'),
      pluriel(l.filter(x => x.jours < 0).length, 'dépassée', 'dépassées'), `${l.filter(x => x.jours >= 0 && x.jours <= 30).length} dans les 30 jours`].join(' · ');
    const q = $('sf-rn-q');
    chercher('sf-rn-lignes', q ? q.value : '', 'sf-rn-rien', 'Aucune formation à renouveler.');
  }
  function renouvelee(b) {
    const x = ren(b.dataset.i);
    const st = R;
    const f = SF.modale({
      titre: 'Formation renouvelée',
      corps: `<p class="sf-question sf-rn-q">${esc(x.titre)} <span class="sf-mut">· ${esc(x.prospect)} · bloc ${+x.bloc}${x.formateur ? ' · ' + esc(x.formateur) : ''}</span></p>`
        + champ('sf-rn-le', 'Renouvelée le', `<input type="date" id="sf-rn-le" value="${aujIso()}" max="${aujIso()}">`)
        + '<div class="sf-d-champ"><span>Résultat</span><div class="seg sf-rn-seg" role="radiogroup">'
        + '<button type="button" class="is-on" data-a="rnReussi" data-v="1" aria-pressed="true">Réussie</button><button type="button" data-a="rnReussi" data-v="0" aria-pressed="false">Pas réussie</button></div></div>'
        + champ('sf-rn-com', 'Commentaire (facultatif)', '<textarea id="sf-rn-com" rows="3" maxlength="500"></textarea>'),
      actions: [{ txt: 'Annuler', a: 'fermer' }, { txt: 'Enregistrer', primaire: true, a: m => {
        const le = m.el.querySelector('#sf-rn-le').value;
        if (!/^\d{4}-\d{2}-\d{2}$/.test(le) || le > aujIso()) { SF.toast('Date illisible ou à venir.', true); return; }
        const reussi = m.el.querySelector('.sf-rn-seg .is-on').dataset.v === '1';
        const boutons = m.el.querySelectorAll('.modal__actions .btn');
        boutons.forEach(y => { y.disabled = true; });
        return SF.api('POST', '/guides/recyclage', { prospect: x.prospect, item: x.item, le, reussi, com: m.el.querySelector('#sf-rn-com').value.trim() }).then(r => {
          m.fermer();
          SF.toast(reussi ? 'Renouvellement noté.' : 'Noté comme pas réussi : la formation reste à renouveler.');
          relireCompteurs();
          if (st !== R) return;
          st.g.renouvellements = r.renouvellements || [];
          dessinerRn();
        }, e => { boutons.forEach(y => { y.disabled = false; }); SF.toast('Impossible : ' + dire(e), true); });
      } }],
    });
    return f;
  }
  const ACT_RN = {
    renouvelee,
    rnReussi: b => { b.parentNode.querySelectorAll('button').forEach(y => { const on = y === b; y.classList.toggle('is-on', on); y.setAttribute('aria-pressed', String(on)); }); },
  };

  SF.vue('renouvellements', () => ecran('Renouvellements', 'Formation', { g: null, lignes: {}, erreur: null, actuel() { return this === R; } },
    st => { R = st; X = null; E = null; }, st => {
      SF.ACT = ACT_RN;
      SF.entete('Formation', 'Renouvellements', recherche('sf-rn-q', 'Une compétence, un candidat, un formateur'));
      $('page').innerHTML = '<div class="sf-rn"><div class="sf-petit sf-mut sf-fo-sous" id="sf-rn-sous"></div>'
        + '<section class="card sf-rn-carte"><div class="sf-defile">'
        + `<div class="sf-tete sf-rn-l"><span class="sf-c--reste">Compétence</span>${COLS_RN.map(([k, l, w]) =>
          `<span class="sf-c" style="width:${w}px"${TITRES_RN[k] ? ` title="${esc(TITRES_RN[k])}"` : ''}>${esc(l)}</span>`).join('')}</div>`
        + '<div id="sf-rn-lignes"></div><div class="vide" id="sf-rn-rien" hidden></div></div></section></div>';
      const q = $('sf-rn-q');
      q.addEventListener('input', () => chercher('sf-rn-lignes', q.value, 'sf-rn-rien', 'Aucune formation à renouveler.'));
      dessinerRn();
    }), { large: true });

  /* ================================================================================================================ */
  /* --- Équipes des magasins (#equipes) -------------------------------------------------------------------------------- */
  let E = null;   // {g, lignes, erreur}
  const deq = i => E.g.dossiers[+i];
  const profilLib = p => ((E.g.profils || {})[p] || [p])[0];

  function compteEq(d) {
    const n = d.equipe.length;
    const v = d.equipe.filter(x => x.valideLe).length;
    return n ? bd(`${v}/${n} ${n > 1 ? 'plans validés' : 'plan validé'}`, v === n ? 'ok' : 'or', 'L’ouverture attend que chaque collaborateur ait validé son plan de formation') : bd('aucun collaborateur', 'neutre');
  }
  function lignesEq(d, i) {
    if (!d.equipe.length) return '<div class="sf-mut sf-petit sf-eq-vide">Aucun collaborateur.</div>';
    return d.equipe.map(x => '<div class="sf-ligne sf-eq-l">'
      + `<span class="sf-c--reste sf-nom" title="${esc(x.nom)}">${esc(x.nom)}</span>`
      + col(170, `<span class="sf-eq-p" title="${esc(profilLib(x.profil))}">${esc(profilLib(x.profil))}</span>`, 'sf-petit')
      + col(150, x.valideLe ? bd('✓ validé le ' + SF.fD(x.valideLe), 'ok') : bd('plan à valider', 'or'))
      + col(220, x.validePar ? `<span class="sf-eq-par" title="${esc(x.validePar)}">par ${esc(x.validePar)}</span>` : '', 'sf-petit sf-mut')
      + col(150, x.valideLe
        ? `<button type="button" class="btn btn--sm btn--ghost" data-a="plan" data-i="${i}" data-id="${+x.id}" data-v="0" data-f="pv:${+x.id}">Retirer la validation</button>`
        : `<button type="button" class="btn btn--sm" data-a="plan" data-i="${i}" data-id="${+x.id}" data-v="1" data-f="pv:${+x.id}">✓ Plan validé</button>`, 'sf-eq-act')
      + col(28, `<button type="button" class="btn btn--icon btn--ghost" data-a="retirer" data-i="${i}" data-id="${+x.id}" data-f="rx:${+x.id}" title="Retirer de l’équipe" aria-label="Retirer ${esc(x.nom)} de l’équipe">✕</button>`)
      + '</div>').join('');
  }
  function carteEq(d, i) {
    const ouv = d.countdown && d.countdown.ouverture;
    const opts = Object.keys(E.g.profils || {}).filter(k => k !== 'gerant').map(k => `<option value="${esc(k)}"${k === 'vendeur' ? ' selected' : ''}>${esc(profilLib(k))}</option>`).join('');
    return `<section class="card sf-eq-carte" data-q="${esc(plat(d.nom + ' ' + (d.zone || '') + ' ' + d.equipe.map(x => x.nom).join(' ')))}">`
      + `<div class="sf-eq-tete"><span class="sf-eq-titre">${lienDossier(E, d.nom)}<small class="sf-mut">${esc([d.zone, ouv ? 'ouverture le ' + SF.fD(ouv) + ' · ' + SF.fJ(ouv) : 'ouverture à dater'].filter(Boolean).join(' · '))}</small></span>`
      + col(160, compteEq(d), 'sf-eq-n') + '</div>'
      + `<div class="sf-eq-lignes" id="sf-eq-${i}">${lignesEq(d, i)}</div>`
      + `<div class="sf-eq-ajout"><input type="text" class="sf-eq-in" id="sf-eq-nom-${i}" maxlength="190" placeholder="Nom du collaborateur" aria-label="Nom du nouveau collaborateur de ${esc(d.nom)}" data-i="${i}">`
      + `<select class="sf-eq-sel" id="sf-eq-prof-${i}" aria-label="Son profil">${opts}</select>`
      + `<button type="button" class="btn btn--sm" data-a="ajouter" data-i="${i}">＋ Collaborateur</button></div></section>`;
  }
  /** Après un geste : la liste du dossier i (seulement elle : un nom en cours de saisie ailleurs n'est pas touché). */
  function majEq(i, equipe) {
    deq(i).equipe = equipe;
    const el = $('sf-eq-' + i);
    if (el) {
      const a = document.activeElement && el.contains(document.activeElement) ? document.activeElement.dataset.f : null;
      el.innerHTML = lignesEq(deq(i), i);
      if (a) { const x = el.querySelector(`[data-f="${CSS.escape(a)}"]`); if (x) x.focus(); }
    }
    const carte = el && el.closest('.sf-eq-carte');
    const n = carte && carte.querySelector('.sf-eq-n');
    if (n) n.innerHTML = compteEq(deq(i));
    if (carte) carte.dataset.q = plat(deq(i).nom + ' ' + (deq(i).zone || '') + ' ' + equipe.map(x => x.nom).join(' '));
    sousTitreEq();
  }
  function sousTitreEq() {
    const s = $('sf-eq-sous');
    if (!s) return;
    const ds = E.g.dossiers;
    const n = ds.reduce((t, d) => t + d.equipe.length, 0);
    const v = ds.reduce((t, d) => t + d.equipe.filter(x => x.valideLe).length, 0);
    s.textContent = [pluriel(ds.length, 'dossier', 'dossiers'), pluriel(n, 'collaborateur', 'collaborateurs'), pluriel(v, 'plan validé', 'plans validés')].join(' · ');
  }
  function ajouter(b) {
    const i = +b.dataset.i;
    const d = deq(i);
    const st = E;
    const champNom = $('sf-eq-nom-' + i);
    const sel = $('sf-eq-prof-' + i);
    const nom = champNom.value.trim();
    if (!nom) { SF.toast('Le nom du collaborateur manque.', true); champNom.focus(); return; }
    const tout = [champNom, sel, b];
    tout.forEach(x => { x.disabled = true; });
    b.classList.add('is-busy');
    SF.api('POST', '/guides/equipe', { prospect: d.nom, nom, profil: sel.value }).then(r => {
      if (st !== E) return;
      tout.forEach(x => { x.disabled = false; });
      b.classList.remove('is-busy');
      champNom.value = '';
      champNom.focus();
      majEq(i, r.equipe || []);
      SF.toast(`${nom} ajouté à l’équipe.`);
    }, e => {
      tout.forEach(x => { x.disabled = false; });
      b.classList.remove('is-busy');
      SF.toast('Ajout impossible : ' + dire(e), true);
    });
  }
  function plan(b) {
    const i = +b.dataset.i;
    const valide = b.dataset.v === '1';
    const st = E;
    occupe(b, true);
    SF.api('PUT', '/guides/equipe/' + +b.dataset.id, { valide }).then(r => { if (st === E) majEq(i, r.equipe || []); },
      e => { occupe(b, false); SF.toast('Impossible : ' + dire(e), true); });
  }
  function retirer(b) {
    const i = +b.dataset.i;
    const d = deq(i);
    const x = d.equipe.find(y => y.id === +b.dataset.id);
    if (!x) return;
    const st = E;
    SF.confirmer(`Retirer ${x.nom} de l’équipe de ${d.nom} ?`, { ok: 'Retirer', danger: true }).then(oui => {
      if (!oui || st !== E) return;
      occupe(b, true);
      SF.api('DELETE', '/guides/equipe/' + +x.id).then(r => { if (st === E) majEq(i, r.equipe || []); SF.toast(`${x.nom} retiré de l’équipe.`); },
        e => { occupe(b, false); SF.toast('Impossible : ' + dire(e), true); });
    });
  }
  const ACT_EQ = { ajouter, plan, retirer };
  // Entrée dans le nom d'un nouveau collaborateur = « ＋ Collaborateur ».
  document.addEventListener('keydown', e => {
    if (e.key !== 'Enter' || !E || !e.target.matches || !e.target.matches('.sf-eq-in')) return;
    e.preventDefault();
    const b = e.target.closest('.sf-eq-ajout').querySelector('[data-a="ajouter"]');
    if (b && !b.disabled) ajouter(b);
  });

  SF.vue('equipes', () => ecran('Équipes des magasins', 'Après l’ouverture', { g: null, lignes: {}, erreur: null, actuel() { return this === E; } },
    st => { E = st; X = null; R = null; }, st => {
      SF.ACT = ACT_EQ;
      SF.entete('Après l’ouverture', 'Équipes des magasins', recherche('sf-eq-q', 'Un candidat, un lieu, un collaborateur'));
      $('page').innerHTML = '<div class="sf-eq"><div class="sf-petit sf-mut sf-fo-sous" id="sf-eq-sous"></div>'
        + `<div id="sf-eq-cartes">${st.g.dossiers.map(carteEq).join('')}</div><div class="card vide" id="sf-eq-rien" hidden></div></div>`;
      sousTitreEq();
      const q = $('sf-eq-q');
      q.addEventListener('input', () => chercher('sf-eq-cartes', q.value, 'sf-eq-rien', 'Aucun dossier en ouverture.'));
      chercher('sf-eq-cartes', '', 'sf-eq-rien', 'Aucun dossier en ouverture.');
    }), { large: true });
})();
