/* Dashboard magasin › Marketing › Mon marketing · Campagnes locales, et Mon catalogue · Supports marketing (03/12/2026,
 * module 10 du transfert de TF Buddy ; Sam : « fais tout »). Depuis le 03/12/2026 (audit des doublons, 9 ;
 * docs/maquettes/campagnes-un-endroit), les campagnes sont dans la page Mon marketing, sous celles du réseau : l'option
 * `reseauConnu(nom)` écarte de la liste une campagne du réseau que l'application Marketing décrit déjà.
 *   - CAMPAGNES (mode `campagnes`) : la page « Campagnes marketing » du panel TF Buddy — la liste (celles du réseau, en
 *     lecture, et celles du magasin), filtrée par statut, public, périmètre et nom ; la fiche (cadrage, suivi : budget,
 *     alloué, dépenses, résultats des boutiques, leads ; le brief étape par étape) ; l'assistant qui crée ou modifie une
 *     campagne du magasin. L'assistant est construit sur la définition que TF Buddy publie (`/builder` : étapes, champs,
 *     listes de référence) et suit les règles du panel (`campaign-wizard.js`) : « Étape suivante » contrôle l'étape et
 *     enregistre le brouillon ; « Enregistrer » à la dernière étape publie avec le statut choisi, tout contrôlé ; la remise
 *     reste sous la marge ; un visuel demande un format ; un questionnaire en caisse demande ses questions ; l'analyse des
 *     ventes propose les objectifs boutique × produit ; une photo s'importe une fois la campagne enregistrée. Les objectifs
 *     par boutique et par produit se recalculent des objectifs boutique × produit, comme au panel.
 *   - SUPPORTS (mode `supports`) : « Matériel marketing » du panel — les supports que le réseau met à disposition du
 *     magasin, filtrés par type et par titre, le lien ouvert s'il est en https.
 * Tout se lit et s'écrit dans TF Buddy (panel/src/campagnes_tfb.php : GET /dashboard/campagnes/{liste, fiche},
 * /dashboard/supports ; POST /dashboard/campagnes/{enregistrer, analyse, image}), rien n'est gardé au cockpit. Les champs
 * de l'assistant écrivent dans le modèle à la frappe : un nouveau rendu ne reprend jamais une ancienne valeur de la page.
 * Les classes de mise en page sont celles de la Caisse (caisse.css, .cai-*), plus campagnes.css (.cpg-*). Sobre : pas de
 * badge, la couleur du texte dit l'état.
 * Le conflit de version (05/12/2026, audit complet, décision 23 ; docs/maquettes/decisions-audit-complet/23-…) : au 409
 * (et à une écriture restée sans réponse), les enregistrements attendent « Relire la version de TF Buddy » ; la campagne
 * est relue (GET /dashboard/campagnes/fiche), la saisie gardée, et ce que TF Buddy a changé entre-temps s'écrit dans la
 * couleur `.cpg-tfb` jusqu'au prochain enregistrement. La règle est `fusion` (un champ) et `fusionner` (l'assistant).
 *
 * `window.DashCampagnes.racine(shop, {apiBase, mode})` rend l'élément du mode, gardé d'un rendu à l'autre ;
 * `relire(mode)` le relit.
 */
(function () {
  'use strict';
  const esc = window.DashTfb.esc;
  const maj = window.DashTfb.maj;
  const nf = (v, d) => (v == null || v === '' || isNaN(v)) ? '—' : new Intl.NumberFormat('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d == null ? 2 : d }).format(+v).replace(/[  ]/g, ' ');
  const eur = v => (v == null || v === '' || isNaN(v)) ? '—' : nf(v, 2) + ' €';
  const dt = s => /^\d{4}-\d{2}-\d{2}/.test(s || '') ? s.slice(8, 10) + '/' + s.slice(5, 7) + '/' + s.slice(0, 4) : '—';
  const STATUT_CL = { draft: 'cai-att', planned: '', live: 'cai-ok', done: 'cai-faible' };
  const FILTRES = { draft: 'Brouillons', planned: 'Planifiées', live: 'Actives', done: 'Terminées' };
  const vide = v => v === '' || v == null || (Array.isArray(v) && !v.length);

  const S = {};
  function etat(mode) {
    if (!S[mode]) {
      S[mode] = { mode, shop: null, api: '../api/cockpit', el: null, D: null, err: null, lit: false, msg: null,
        f: { statut: 'tous', q: '', cible: '', portee: '', type: '' }, vue: 'liste', fiche: null, ficheErr: null, ficheLit: false, ed: null };
    }
    return S[mode];
  }

  /* ── Les appels ─────────────────────────────────────────────────────────────────────────────── */
  // Le client commun du compte TF Buddy du magasin (tfb-magasin.js, DashTfb.client ; 03/12/2026), un par
  // état (campagnes, supports) ; une erreur qui dit la session périmée l'oublie aussi.
  const CL = {};
  const cl = st => CL[st.mode] || (CL[st.mode] = window.DashTfb.client(st, { shopNombre: true, expire: 'tout' }));
  const get = (st, p, q) => cl(st).get(p, q);
  const post = (st, p, b) => cl(st).post(p, b);
  const K = window.DashTfb.client({});   // les cartes communes, qui ne lisent pas l'état

  function charger(st, force) {
    if (st.lit || (st.D && !force)) { return; }
    st.lit = true; st.err = null;
    get(st, st.mode === 'supports' ? '/dashboard/supports' : '/dashboard/campagnes/liste')
      .then(d => { st.D = d; }).catch(e => { st.err = e.message; st.D = e.corps && e.corps.refus ? e.corps : null; })
      .finally(() => { st.lit = false; rendre(st); });
  }
  /** La fiche (et la définition de l'assistant) : id 0 pour une nouvelle campagne. */
  function chargerFiche(st, id, puis) {
    st.ficheLit = true; st.ficheErr = null; st.fiche = null; rendre(st);
    get(st, '/dashboard/campagnes/fiche', { id: String(id) }).then(d => { st.fiche = d; if (puis) { puis(d); } })
      .catch(e => { st.ficheErr = e.message; st.fiche = e.corps && e.corps.refus ? e.corps : null; })
      .finally(() => { st.ficheLit = false; rendre(st); });
  }

  /* ── Les morceaux communs ───────────────────────────────────────────────────────────────────── */
  const attente = t => K.attente(t);
  function message(st) {
    const m = st.msg;
    return m ? `<div class="cai-msg ${m.err ? 'cai-ko' : 'cai-ok'}" role="status">${esc(maj(m.err || m.texte))}</div>` : '';
  }
  function refus(D, err, quoi) {
    // Le compte d'un autre magasin (04/12/2026, E17) : le serveur le dit, son texte est montré tel quel.
    const texte = D && D.refus && /autre magasin/.test(D.texte || '') ? D.texte : D && D.refus ? `TF Buddy n’ouvre ${quoi} qu’au compte du magasin : connectez-le (téléphone, PIN, code SMS) pour les lire et les modifier ici.`
      : (D && (D.texte || D.error)) || err || ('TF Buddy ne donne pas ' + quoi + '.');
    return K.refus(maj(texte), D && D.refus);
  }
  const statut = c => `<span class="${STATUT_CL[c.statut] || ''}">${esc(c.statutNom)}</span>`;
  const portee = c => c.local ? 'Locale' : (c.reseau ? 'Réseau' : 'Autre boutique');
  const periode = c => c.debut || c.fin ? `<span class="cpg-nw">${dt(c.debut)} → ${dt(c.fin)}</span>` : '<span class="cai-faible">sans dates</span>';

  /* ── Campagnes : la liste ───────────────────────────────────────────────────────────────────── */
  function pageListe(st) {
    const D = st.D;
    if (!D && !st.err) { return attente('Lecture des campagnes dans TF Buddy…'); }
    if (!D || !D.ok) { return refus(D, st.err, 'les campagnes'); }
    // Une campagne du réseau déjà décrite plus haut dans Mon marketing (même nom) n'est pas répétée ; les nombres suivent.
    const L0 = D.campagnes.filter(c => !(c.reseau && st.reseauConnu && st.reseauConnu(c.nom)));
    const parStatut = {}; L0.forEach(c => { parStatut[c.statut] = (parStatut[c.statut] || 0) + 1; });
    const seg = `<div class="seg cai-seg" role="group" aria-label="Statut">${[['tous', 'Toutes', L0.length]].concat(D.statuts.map(s => [s.cle, FILTRES[s.cle] || s.nom, parStatut[s.cle] || 0])).map(([k, l, n]) => `<button type="button" class="${st.f.statut === k ? 'is-on' : ''}" data-act="filtre" data-v="${k}">${l} <span class="cai-faible">${n}</span></button>`).join('')}</div>`;
    const sel = (champ, tous, opts) => `<select class="cai-date cpg-sel" data-champ="${champ}" aria-label="${esc(tous)}"><option value="">${esc(tous)}</option>${opts.map(([k, l]) => `<option value="${k}"${st.f[champ] === k ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select>`;
    const outils = `${seg}<input type="search" class="field cai-q" data-champ="q" value="${esc(st.f.q)}" placeholder="Nom de campagne" aria-label="Rechercher une campagne par son nom">
      ${sel('cible', 'Tous les publics', D.cibles.map(c => [c.cle, c.nom]))}${sel('portee', 'Tous les périmètres', [['local', 'Locales'], ['reseau', 'Réseau']])}
      <button type="button" class="btn btn--primary btn--sm" data-act="nouvelle">Nouvelle campagne locale</button>`;
    const q = st.f.q.trim().toLowerCase();
    const L = L0.filter(c => (st.f.statut === 'tous' || c.statut === st.f.statut) && (!st.f.cible || c.cible === st.f.cible)
      && (!st.f.portee || (st.f.portee === 'local' ? c.local : c.reseau)) && (!q || c.nom.toLowerCase().includes(q)));
    const lignes = L.map(c => {
      const reprise = c.modifiable && c.statut === 'draft';
      const act = c.modifiable ? `<button type="button" class="linklike" data-act="modifier" data-id="${c.id}">${reprise ? 'Reprendre' : 'Modifier'}</button>` : '';
      return `<tr><td><button type="button" class="linklike cpg-nom" data-act="fiche" data-id="${c.id}">${esc(c.nom)}</button>${c.description ? `<span class="sub cpg-ext">${esc(c.description)}</span>` : ''}</td>
        <td>${portee(c)}</td><td>${esc(c.cibleNom)}</td><td class="num">${periode(c)}</td><td class="num">${c.budget == null ? '<span class="cai-faible">—</span>' : eur(c.budget)}</td><td>${statut(c)}</td><td class="cpg-acts">${act}</td></tr>`;
    }).join('');
    return `<div class="cai-tete cpg-tete"><div class="cai-outils cpg-outils">${outils}</div></div>
      <p class="cai-res">Les campagnes du réseau se lisent ; celles du magasin se créent et se modifient ici. L’enregistrement n’envoie aucun message.</p>
      ${L0.length ? `<section class="card table-card cai-carte"><div class="table-scroll"><table><thead><tr><th>Campagne</th><th>Périmètre</th><th>Public</th><th class="num">Période</th><th class="num">Budget</th><th>Statut</th><th></th></tr></thead>
      <tbody>${lignes || '<tr><td colspan="7" class="cai-faible">Aucune campagne ne correspond aux filtres.</td></tr>'}</tbody></table></div></section>` : attente('Aucune campagne pour le magasin.')}`;
  }

  /* ── Campagnes : la fiche ───────────────────────────────────────────────────────────────────── */
  const champsDe = def => Object.values(def.champs || {});
  /** Une valeur du brief, dite en clair. */
  function dire(f, v, refs) {
    if (f.type === 'boolean') { return v ? 'Oui' : 'Non'; }
    const choix = x => { const o = choixDe(f, refs).find(c => c.id === String(x)); return o ? o.libelle : (x == null || x === '' ? '—' : String(x)); };
    if (f.type === 'multi') { return (v || []).map(choix).join(', ') || '—'; }
    if (['select', 'reference', 'choice'].includes(f.type)) { return vide(v) ? '—' : choix(v); }
    if (f.type === 'date') { return dt(v); }
    if (f.type === 'number' || f.type === 'integer') { return vide(v) ? '—' : nf(v); }
    return vide(v) ? '—' : String(v);
  }
  function choixDe(f, refs) {
    if (f.reference) { return ((refs || {})[f.reference] || []).map(r => ({ id: String(r.id), libelle: r.label, r })); }
    return (f.options || []).map(o => ({ id: String(o.id), libelle: o.libelle }));
  }
  /** Le brief en lecture, étape par étape (sans la dernière, le récapitulatif). */
  function briefLu(def, refs, brief, debut) {
    const out = [];
    def.etapes.filter(e => e !== 'review').forEach(e => {
      const items = [];
      champsDe(def).forEach(f => {
        if (f.cache || f.etape !== e) { return; }
        const v = brief[f.cle];
        if (f.type === 'rows') {
          if (!Array.isArray(v) || !v.length) { return; }
          // Les colonnes vides sur toutes les lignes ne s'affichent pas (la composition de l'offre en a treize).
          const cols = (f.champs || []).filter(c => !c.cache && v.some(r => !vide(r[c.cle]) && r[c.cle] !== false));
          const lignes = v.map(r => {
            let echeance = '';
            if (f.cle === 'retroplanning' && debut && r.days_before_launch != null && r.days_before_launch !== '') {
              const d = new Date(debut + 'T12:00:00Z'); d.setUTCDate(d.getUTCDate() - Number(r.days_before_launch));
              if (!isNaN(d)) { echeance = `<td class="num">${dt(d.toISOString().slice(0, 10))}</td>`; }
            }
            return `<tr>${cols.map(c => `<td${['number', 'integer'].includes(c.type) ? ' class="num"' : ''}>${esc(dire(c, r[c.cle], refs))}</td>`).join('')}${echeance}</tr>`;
          }).join('');
          items.push(`<div class="cpg-lu-rows"><span class="cai-lab">${esc(f.libelle)}</span><div class="cpg-defile"><table class="cai-mini"><thead><tr>${cols.map(c => `<th${['number', 'integer'].includes(c.type) ? ' class="num"' : ''}>${esc(c.libelle)}</th>`).join('')}${f.cle === 'retroplanning' && debut ? '<th class="num">Échéance</th>' : ''}</tr></thead><tbody>${lignes}</tbody></table></div></div>`);
        } else if (!vide(v) && v !== false) {
          items.push(`<div class="cpg-fait"><dt>${esc(f.libelle)}</dt><dd>${esc(dire(f, v, refs))}</dd></div>`);
        }
      });
      if (items.length) {
        const faits = items.filter(x => x.startsWith('<div class="cpg-fait"')).join(''), rows = items.filter(x => !x.startsWith('<div class="cpg-fait"')).join('');
        out.push(`<section class="cpg-lu"><h4 class="cpg-h4">${esc(def.etapesNoms[e] || e)}</h4>${faits ? `<dl class="cpg-faits">${faits}</dl>` : ''}${rows}</section>`);
      }
    });
    return out.join('') || '<p class="cai-faible">Le brief est vide.</p>';
  }
  function pageFiche(st) {
    const D = st.fiche;
    const retour = '<button type="button" class="linklike cpg-retour" data-act="liste">‹ Campagnes</button>';
    if (st.ficheLit || (!D && !st.ficheErr)) { return retour + attente('Lecture de la campagne dans TF Buddy…'); }
    if (!D || !D.ok) { return retour + refus(D, st.ficheErr, 'les campagnes'); }
    const c = D.campagne, s = D.suivi;
    const bouton = c.modifiable ? `<button type="button" class="btn btn--primary btn--sm" data-act="modifier" data-id="${c.id}">${c.statut === 'draft' ? 'Reprendre le brouillon' : 'Modifier la campagne'}</button>` : '<span class="cai-faible">Campagne du réseau : en lecture seule.</span>';
    const cadrage = `<section class="card cpg-carte"><h3 class="cai-titre2">Cadrage de la campagne</h3><dl class="cpg-faits">
      <div class="cpg-fait"><dt>Statut</dt><dd>${statut(c)}</dd></div><div class="cpg-fait"><dt>Périmètre</dt><dd>${c.local ? 'Campagne locale' : 'Campagne du réseau'}</dd></div>
      <div class="cpg-fait"><dt>Public</dt><dd>${esc(c.cibleNom)}</dd></div><div class="cpg-fait"><dt>Période</dt><dd>${periode(c)}</dd></div></dl>
      <p class="cpg-desc">${c.description ? esc(c.description).replace(/\n/g, '<br>') : '<span class="cai-faible">Aucune description.</span>'}</p></section>`;
    let suivi = '';
    if (s) {
      const kpi = [['Budget', s.budget], ['Alloué', s.alloue], ['Dépenses', s.depense]].map(([l, v]) => `<div class="cpg-kpi"><span class="cai-lab">${l}</span><strong>${eur(v)}</strong></div>`).join('');
      const cl = s.classement.length ? `<h4 class="cpg-h4">Résultats des boutiques</h4><p class="cai-aide">Ventes des produits de l’offre pendant la campagne, en équivalents produits entiers, après corrections de tickets validées.</p>
        <table class="cai-mini"><thead><tr><th>Boutique</th><th class="num">Pièces vendues</th><th class="num">Objectif</th><th class="num">Atteinte</th><th class="num">Progression</th><th>Seuil du challenge</th></tr></thead><tbody>
        ${s.classement.map(r => `<tr><td>${esc(r.boutique)}</td><td class="num">${nf(r.pieces, 0)}</td><td class="num">${nf(r.objectif, 0)}</td><td class="num">${r.atteinte == null ? '—' : nf(r.atteinte, 1) + ' %'}</td>
          <td class="num ${r.progression == null ? '' : r.progression < 0 ? 'cai-ko' : 'cai-ok'}">${r.progression == null ? '—' : (r.progression > 0 ? '+' : '') + nf(r.progression, 1) + ' %'}</td><td class="${r.eligible ? 'cai-ok' : 'cai-faible'}">${r.eligible ? 'Atteint' : 'Pas atteint'}</td></tr>`).join('')}</tbody></table>` : '';
      const ent = s.entonnoir.length ? `<p class="cpg-ent">${s.entonnoir.map(x => `${esc(x.nom)} <strong>${x.n}</strong>`).join(' · ')}</p>` : '';
      const leads = `<h4 class="cpg-h4">Leads CRM</h4>${ent}${s.leads.length ? `<table class="cai-mini"><thead><tr><th>Nom</th><th>Boutique</th><th>Étape</th></tr></thead><tbody>${s.leads.map(l => `<tr><td>${esc(l.nom)}</td><td>${esc(l.boutique)}</td><td>${esc(l.etape)}</td></tr>`).join('')}</tbody></table>` : '<p class="cai-faible">Aucun lead CRM pour cette campagne.</p>'}`;
      suivi = `<section class="card cpg-carte"><h3 class="cai-titre2">Suivi</h3><div class="cpg-kpis">${kpi}</div>${cl}${leads}</section>`;
    }
    const brief = `<section class="card cpg-carte"><h3 class="cai-titre2">Le brief</h3>${briefLu(D.definition, D.references, c.brief || {}, c.debut)}</section>`;
    return `${retour}<div class="cpg-titre"><h2 class="cpg-h2">${esc(c.nom)}</h2>${bouton}</div><div class="cpg-fiche">${cadrage}${suivi}</div>${brief}`;
  }

  /* ── Campagnes : l'assistant ────────────────────────────────────────────────────────────────── */
  const NUM = ['number', 'integer'];
  function defaut(f) {
    if (f.defaut !== undefined && f.defaut !== null) { return f.defaut; }
    if (f.type === 'rows' || f.type === 'multi') { return []; }
    if (f.type === 'boolean') { return false; }
    if (NUM.includes(f.type) || f.type === 'reference') { return null; }
    return '';
  }
  /** L'assistant ouvert sur une fiche : le cadrage, le brief complet (les valeurs par défaut de la définition). */
  function ouvrirEd(st, D) {
    const c = D.campagne, def = D.definition;
    const m = modeleDe(st, def, c), brief = m.brief;
    const etape = Math.max(0, def.etapes.indexOf(brief.draft_step));
    // `base` : la copie de ce qui est lu (puis de ce qui est écrit, puis de ce qui est relu), pour la règle du conflit de
    // version ; `tfb` : les chemins en couleur ; `conflit` : le refus en attente de la relecture ; `relu` : sa phrase.
    st.ed = { def, refs: D.references || {}, statuts: D.statuts, cibles: D.cibles, initial: c.statut,
      h: Object.assign({ id: c.id, version: c.version }, m.h),
      brief, etape: c.id ? etape : 0, occ: false, err: null, texte: null, analyse: null, inv: null, recherche: {}, quitter: false,
      base: copie(m), tfb: {}, conflit: null, relu: null };
    st.ed.ref = signature(st.ed);
    st.vue = 'edition';
  }
  /** Le cadrage et le brief d'une campagne lue, comme l'assistant les tient (les valeurs par défaut de la définition). */
  function modeleDe(st, def, c) {
    const brief = {};
    champsDe(def).forEach(f => { const v = (c.brief || {})[f.cle]; brief[f.cle] = v === undefined ? defaut(f) : JSON.parse(JSON.stringify(v)); });
    if ((c.brief || {}).draft_step) { brief.draft_step = c.brief.draft_step; }
    brief.shop_ids = [Number(st.shop)];
    return { h: { name: c.nom, description: c.description, client_target: c.cible, status: c.statut, starts_on: c.debut || '', ends_on: c.fin || '' }, brief };
  }
  const copie = v => (v === undefined ? undefined : JSON.parse(JSON.stringify(v)));

  /* ── Le conflit de version (05/12/2026, audit complet, décision 23) ─────────────────────────── */
  /** Une valeur sous sa forme comparable : vide, null, absent, « non » et liste vide se valent ; un nombre et son texte
   *  aussi ; une liste de choix ne dépend pas de son ordre ; les lignes d'un tableau gardent le leur, sans cases vides. */
  function canon(v) {
    if (v == null || v === '' || v === false) { return ''; }
    if (Array.isArray(v)) {
      if (!v.length) { return ''; }
      const L = v.map(canon);
      return L.every(x => typeof x !== 'object') ? L.map(String).sort() : L;
    }
    if (typeof v === 'object') { const o = {}; Object.keys(v).sort().forEach(k => { const x = canon(v[k]); if (x !== '') { o[k] = x; } }); return o; }
    return v === true ? true : String(v);
  }
  const egal = (a, b) => JSON.stringify(canon(a)) === JSON.stringify(canon(b));
  /** La règle, pour un champ (un tableau du brief — offre, objectifs, canaux… — compte pour un champ : ses lignes n'ont
   *  pas d'identifiant, il se garde ou se reprend en entier). `base` : la valeur lue à l'ouverture ; `saisie` : celle de
   *  l'écran ; `tfb` : celle relue. Rend la valeur gardée, `couleur` (TF Buddy a changé ce champ entre-temps) et
   *  `dessous` (la valeur de TF Buddy, écrite en gris sous le champ quand la saisie gardée en diffère ; sinon null). */
  function fusion(base, saisie, tfb) {
    if (egal(tfb, base)) { return { valeur: saisie, couleur: false, dessous: null }; }     // TF Buddy n'a rien changé : l'écran reste
    if (egal(saisie, base)) { return { valeur: tfb, couleur: true, dessous: null }; }       // pas touché : la valeur de TF Buddy
    if (egal(saisie, tfb)) { return { valeur: saisie, couleur: false, dessous: null }; }    // la même des deux côtés
    return { valeur: saisie, couleur: true, dessous: tfb == null ? '' : tfb };               // les deux : la saisie reste
  }
  /** Les chemins que la règle parcourt : le cadrage, puis chaque champ du brief. Le magasin (`shop_ids`) et l'étape du
   *  brouillon n'en sont pas : l'assistant les écrit lui-même. */
  const H_CHAMPS = ['name', 'description', 'client_target', 'status', 'starts_on', 'ends_on'];
  const cheminsDe = def => H_CHAMPS.map(k => 'h.' + k).concat(champsDe(def).filter(f => f.cle !== 'shop_ids').map(f => 'b.' + f.cle));
  /** La règle sur tout l'assistant. `base`, `saisie`, `tfb` : `{ h, brief }` ; `deja` : les chemins déjà en couleur (une
   *  relecture d'avant). Rend `{ h, brief, tfb }` : ce que l'écran garde et, par chemin en couleur, `{ dessous }`. Un
   *  champ que TF Buddy n'a pas changé depuis `base` garde sa valeur et sa couleur. Rien n'est modifié en place. */
  function fusionner(chemins, base, saisie, tfb, deja) {
    const lire = (m, ch) => ((ch[0] === 'h' ? m.h : m.brief) || {})[ch.slice(2)];
    const out = { h: Object.assign({}, saisie.h), brief: Object.assign({}, saisie.brief), tfb: Object.assign({}, deja || {}) };
    chemins.forEach(ch => {
      const b = lire(base, ch), t = lire(tfb, ch);
      if (egal(t, b)) { return; }
      const f = fusion(b, lire(saisie, ch), t);
      (ch[0] === 'h' ? out.h : out.brief)[ch.slice(2)] = copie(f.valeur);
      if (f.couleur) { out.tfb[ch] = { dessous: copie(f.dessous) }; } else { delete out.tfb[ch]; }
    });
    return out;
  }
  /** Les étapes qui montrent un champ : le cadrage à la première, le statut à la dernière, l'offre à quatre. */
  function etapesDe(def, ch) {
    const k = ch.slice(2);
    if (ch[0] === 'h') { return [k === 'status' ? 'review' : 'framing']; }
    const f = (def.champs || {})[k];
    if (!f || f.cache) { return []; }
    return [f.etape].concat(k === 'offer_items' ? ['objectives', 'pricing', 'photos'] : []);
  }
  /** La classe d'un champ que TF Buddy a changé entre-temps (la couleur du texte), et la ligne grise dessous. */
  const teinte = (st, ch) => (st.ed.tfb[ch] ? ' cpg-tfb' : '');
  function sous(st, ch) {
    const ed = st.ed, x = ed.tfb[ch], k = ch.slice(2);
    if (!x || x.dessous == null) { return ''; }
    const v = x.dessous;
    let t;
    if (ch[0] === 'h') {
      t = k === 'client_target' ? ((ed.cibles || []).find(c => c.cle === v) || {}).nom || v : k === 'status' ? ((ed.statuts || []).find(s => s.cle === v) || {}).nom || v : /_on$/.test(k) && v ? dt(v) : v;
    } else {
      const f = ed.def.champs[k] || {};
      if (f.type === 'rows') { const n = Array.isArray(v) ? v.length : 0; t = n ? n + ' ligne' + (n > 1 ? 's' : '') : 'aucune ligne'; }
      else { t = dire(f, v, ed.refs); }
    }
    return `<span class="cai-aide">TF Buddy : ${esc(vide(t) || t === '—' ? 'vide' : t)}</span>`;
  }
  /** « Relire la version de TF Buddy » : une lecture de la campagne (le compte du magasin, comme la fiche), rien d'écrit ;
   *  la règle `fusionner` dit ce que l'écran garde. L'enregistrement qui suit est un geste du magasin, jamais rejoué d'ici. */
  function relireVersion(st) {
    const ed = st.ed;
    if (!ed || ed.occ || !ed.conflit || !ed.h.id) { return; }
    ed.occ = 'relire'; ed.err = null; ed.texte = null; rendre(st);
    get(st, '/dashboard/campagnes/fiche', { id: String(ed.h.id) }).then(D => {
      if (st.ed !== ed) { return; }
      const c = D && D.campagne;
      if (!c || Number(c.id) !== Number(ed.h.id) || !(c.version > 0)) { ed.err = 'TF Buddy ne rend pas la campagne : la version n’est pas relue.'; return; }
      if (!c.modifiable) { ed.err = 'Cette campagne est devenue celle du réseau : elle se lit, elle ne se modifie plus d’ici.'; return; }
      // Les objectifs recalculés (`deriver`, joué avant chaque écriture) ne comptent pas pour une saisie : la base, l'écran
      // et la version relue sont comparés une fois recalculés tous les trois.
      const lu = modeleDe(st, ed.def, c), base = copie(ed.base);
      deriver(base.brief); deriver(ed.brief); deriver(lu.brief);
      const r = fusionner(cheminsDe(ed.def), base, { h: ed.h, brief: ed.brief }, lu, ed.tfb);
      H_CHAMPS.forEach(k => { ed.h[k] = r.h[k]; });
      ed.brief = r.brief; ed.tfb = r.tfb; ed.base = copie(lu);
      ed.h.version = c.version; ed.initial = c.statut; ed.refs = D.references || ed.refs; ed.ref = signature(lu);
      ed.conflit = null; ed.inv = null;
      const n = Object.keys(ed.tfb).filter(ch => etapesDe(ed.def, ch).length).length;
      ed.relu = 'Version ' + c.version + ' relue : ' + (n ? n + ' champ' + (n > 1 ? 's' : '') + ' changé' + (n > 1 ? 's' : '') + ' dans TF Buddy, en couleur.' : 'aucun champ changé dans TF Buddy.') + ' Votre saisie est gardée.';
    }).catch(e => {
      if (st.ed !== ed) { return; }
      ed.err = !e.code || e.code >= 500 ? 'TF Buddy ne répond pas : la version n’est pas relue.' : e.message;
    }).finally(() => { if (st.ed === ed) { ed.occ = false; } rendre(st); });
  }
  /** Ce qui s'enregistre de l'assistant (cadrage et brief, sans l'étape), pour savoir si la saisie diffère de la dernière
   *  écriture (05/12/2026, audit complet, part 8, B6 et A5). */
  function signature(ed) {
    const b = Object.assign({}, ed.brief); delete b.draft_step;
    const h = ed.h;
    return JSON.stringify([h.name, h.description, h.client_target, h.status, h.starts_on, h.ends_on, b]);
  }
  const lib = (st, cle) => (st.ed.def.champs[cle] || {}).libelle || cle;
  /** Les objectifs par boutique et par produit recalculés des objectifs boutique × produit (comme au panel). */
  function deriver(b) {
    if (!Array.isArray(b.shop_item_targets)) { return; }
    const shops = {}, prods = {};
    b.shop_item_targets.forEach(r => {
      if (!r.shop_id || !r.product_id || r.target_pieces === '' || r.target_pieces == null) { return; }
      shops[r.shop_id] = (shops[r.shop_id] || 0) + Number(r.target_pieces);
      prods[r.product_id] = (prods[r.product_id] || 0) + Number(r.target_pieces);
    });
    if (Array.isArray(b.shop_targets)) {
      Object.entries(shops).forEach(([s, t]) => {
        let r = b.shop_targets.find(x => Number(x.shop_id) === Number(s));
        if (!r) { r = { shop_id: Number(s), target_pieces: null, challenge_trigger_pct: null }; b.shop_targets.push(r); }
        r.target_pieces = t;
      });
    }
    (b.offer_items || []).forEach(r => { if (Object.prototype.hasOwnProperty.call(prods, r.product_id)) { r.target_pieces = prods[r.product_id]; } });
  }
  /** Un champ de saisie. `chemin` : où la valeur s'écrit (h.…, b.…, r.cle.i.enfant). */
  function controle(st, f, v, chemin) {
    const ed = st.ed, id = 'cpg-' + chemin.replace(/\./g, '-');
    const inv = (ed.inv === chemin ? ' cpg-inv' : '') + teinte(st, chemin), dessous = sous(st, chemin);
    const req = f.requis ? ' <em>obligatoire</em>' : '';
    const large = ['rows', 'multi', 'textarea'].includes(f.type) ? ' cpg-large' : '';
    const aide = f.aide ? `<span class="cai-aide">${esc(f.aide)}</span>` : '';
    if (f.type === 'boolean') {
      return `<label class="cai-case cpg-bool${large}${teinte(st, chemin)}"><input type="checkbox" id="${id}" data-f="${chemin}" data-t="boolean"${v ? ' checked' : ''}> ${esc(f.libelle)}</label>`;
    }
    let c;
    if (f.type === 'multi') {
      const q = (ed.recherche[chemin] || '').toLowerCase();
      const sel = (v || []).map(String);
      let opts = choixDe(f, ed.refs);
      if (f.reference === 'clients') {
        const sh = (ed.brief.shop_ids || []).map(Number), se = (ed.brief.sector_ids || []).map(Number);
        opts = opts.filter(o => (!sh.length || sh.includes(Number(o.r.shop_id))) && (!se.length || se.includes(Number(o.r.sector_id))));
      }
      sel.forEach(x => { if (!opts.some(o => o.id === x)) { opts.push({ id: x, libelle: 'Sélection indisponible — retirer ou remplacer · ' + x, manque: true }); } });
      const vis = opts.filter(o => (!o.manque || sel.includes(o.id)) && o.libelle.toLowerCase().includes(q));
      const recherche = opts.length > 8 ? `<input type="search" class="field cai-q cpg-mq" data-recherche="${chemin}" value="${esc(ed.recherche[chemin] || '')}" placeholder="Rechercher" aria-label="Rechercher dans ${esc(f.libelle)}">` : '';
      c = `${recherche}<div class="cpg-cases${teinte(st, chemin)}" id="${id}">${vis.map(o => `<label class="cai-case cpg-case${sel.includes(o.id) ? ' is-on' : ''}"><input type="checkbox" data-f="${chemin}" data-t="multi" data-ref="${esc(f.reference || '')}" value="${esc(o.id)}"${sel.includes(o.id) ? ' checked' : ''}> ${esc(o.libelle)}</label>`).join('') || '<span class="cai-faible">Aucun choix.</span>'}</div>`;
    } else if (['select', 'reference', 'choice'].includes(f.type)) {
      const opts = choixDe(f, ed.refs);
      const s = vide(v) ? '' : String(v);
      const manque = s !== '' && !opts.some(o => o.id === s) ? `<option value="${esc(s)}" selected>${esc(s)}</option>` : '';
      c = `<select class="cai-date cpg-in${inv}" id="${id}" data-f="${chemin}" data-t="${f.type}" data-ref="${esc(f.reference || '')}"><option value="">—</option>${opts.map(o => `<option value="${esc(o.id)}"${o.id === s ? ' selected' : ''}>${esc(o.libelle)}</option>`).join('')}${manque}</select>`;
    } else if (f.type === 'textarea') {
      c = `<textarea class="field cpg-in cpg-ta${inv}" id="${id}" data-f="${chemin}" data-t="textarea" rows="3"${f.max ? ` maxlength="${f.max}"` : ''}>${esc(v || '')}</textarea>`;
    } else {
      const type = { integer: 'number', number: 'number', date: 'date', url: 'url' }[f.type] || 'text';
      const extra = (NUM.includes(f.type) ? `${f.min != null ? ` min="${f.min}"` : ''}${f.max != null ? ` max="${f.max}"` : ''} step="${f.type === 'integer' ? 1 : 'any'}"` : (f.max ? ` maxlength="${f.max}"` : ''))
        + (f.type === 'url' ? ' placeholder="https://…"' : '') + (f.type === 'color' ? ` placeholder="${esc((ed.def.couleurs || {})[f.cle] || '#8D1D2C')}"` : '');
      c = `<input type="${type}" class="cai-date cpg-in${NUM.includes(f.type) ? ' cpg-n' : ''}${inv}" id="${id}" data-f="${chemin}" data-t="${f.type}" value="${esc(v == null ? '' : v)}"${extra}>`;
      if (f.type === 'url') {
        c += `${dessous}<span class="cpg-photo"><label class="btn btn--sm cpg-fic">Importer une photo<input type="file" accept="image/jpeg,image/png,image/webp" data-image="${chemin}" hidden></label><span class="cai-aide">JPEG, PNG ou WebP, 5 Mo maximum ; les images importées sont publiques.</span></span>`;
      }
    }
    return `<div class="btq-f cpg-champ${large}"><label class="cai-lab" for="${id}">${esc(f.libelle)}${req}</label>${c}${f.type === 'url' ? '' : dessous}${aide}</div>`;
  }
  /** Un tableau de lignes (offre, objectifs, canaux…) : les colonnes de l'étape, « Ajouter une ligne » à l'étape du champ. */
  function lignes(st, f, etape) {
    const ed = st.ed, L = ed.brief[f.cle] || [];
    const cols = (f.champs || []).filter(c => !c.cache && (!c.etape || c.etape === etape));
    const propre = f.etape === etape;
    const corps = L.map((r, i) => `<div class="cpg-ligne"><div class="cpg-ligne-t"><span class="cpg-ligne-n">${esc(r.label || (f.libelle + ' ' + (i + 1)))}</span>${propre ? `<button type="button" class="linklike btq-x" data-act="ligne-ote" data-cle="${f.cle}" data-i="${i}">Retirer</button>` : ''}</div>
      <div class="btq-grille cpg-grille">${cols.map(c => controle(st, c, r[c.cle] === undefined ? defaut(c) : r[c.cle], 'r.' + f.cle + '.' + i + '.' + c.cle)).join('')}</div></div>`).join('');
    const videT = L.length ? '' : `<p class="cai-faible">${f.cle === 'offer_items' && !propre ? 'Ajoutez des produits ou une ligne libre à l’étape Offre.' : 'Facultatif — aucune ligne.'}</p>`;
    const ajout = propre ? `<button type="button" class="btn btn--sm" data-act="ligne-ajout" data-cle="${f.cle}"${L.length >= (f.max || 200) ? ' disabled' : ''}>+ Ajouter une ligne</button>` : '';
    return `<div class="cpg-rows cpg-large"><h4 class="cpg-h4${teinte(st, 'b.' + f.cle)}">${esc(f.libelle)}</h4>${sous(st, 'b.' + f.cle)}${corps}${videT}${ajout}</div>`;
  }
  function analyse(st) {
    const ed = st.ed, a = ed.analyse;
    let t = '';
    if (a) {
      const nom = (ref, id) => { const r = (ed.refs[ref] || []).find(x => String(x.id) === String(id)); return r ? r.label : String(id == null ? '—' : id); };
      t = a.lignes.length ? `<table class="cai-mini"><thead><tr><th>Boutique</th><th>Produit</th><th class="num">Pièces vendues</th><th class="num">N-1</th><th class="num">Objectif proposé</th></tr></thead><tbody>${a.lignes.map(r => {
        const p = a.avant.find(x => String(x.shop_id) === String(r.shop_id) && String(x.product_id) === String(r.product_id));
        return `<tr><td>${esc(nom('shops', r.shop_id))}</td><td>${esc(nom('products', r.product_id))}</td><td class="num">${nf(r.pieces, 0)}</td><td class="num">${p ? nf(p.pieces, 0) : '—'}</td><td class="num">${nf(r.suggested_target, 0)}</td></tr>`;
      }).join('')}</tbody></table>
        <button type="button" class="btn btn--sm" data-act="appliquer"${a.suggestions.length ? '' : ' disabled'}>Appliquer ces objectifs</button>` : '<p class="cai-faible">Aucune vente pour ces produits sur la période.</p>';
    }
    return `<div class="cpg-analyse cpg-large"><p class="cai-aide">Choisissez la période et les produits. Les suggestions suivent la progression produit, puis famille, puis générale. La comparaison utilise la même période un an plus tôt (N-1). Appliquer remplace les objectifs boutique × produit.</p>
      <button type="button" class="btn btn--sm${ed.occ === 'analyse' ? ' is-busy' : ''}" data-act="analyser"${ed.occ ? ' disabled' : ''}>Analyser les ventes</button>${t}</div>`;
  }
  /** L'aperçu des visuels : la photo dans chaque format choisi, aux couleurs de la campagne. */
  function apercu(st) {
    const ed = st.ed, b = ed.brief;
    if (!/^https:\/\//.test(b.image_url || '')) { return ''; }
    const coul = k => /^#[0-9a-f]{6}$/i.test(b[k] || '') ? b[k] : ((ed.def.couleurs || {})[k] || '#cccccc');
    const fmt = (b.formats || []).length ? b.formats : ['landing'];
    const f = ed.def.champs.formats;
    return `<div class="cpg-large"><h4 class="cpg-h4">Aperçu des visuels</h4><div class="cpg-visuels">${fmt.map(k => {
      const t = (ed.def.formats || {})[k]; if (!t) { return ''; }
      const nom = f ? dire(f, k, ed.refs) : k;
      return `<figure class="cpg-visuel" style="border-color:${coul('color_primary_hex')}"><img src="${esc(b.image_url)}" alt="" referrerpolicy="no-referrer" loading="lazy" onerror="this.style.visibility='hidden'"
        style="aspect-ratio:${t[0]}/${t[1]};object-fit:${b.image_fit === 'contain' ? 'contain' : 'cover'};object-position:50% ${Math.max(0, Math.min(100, Number(b.focal_point_y) || 50))}%;background:${coul('color_secondary_hex')}">
        <figcaption style="color:${coul('color_ink_hex')}">${esc(nom)} · ${t[0]} × ${t[1]}</figcaption></figure>`;
    }).join('')}</div></div>`;
  }
  function etapeCorps(st, e) {
    const ed = st.ed, h = ed.h, parts = [];
    if (e === 'framing') {
      parts.push(`<div class="btq-f cpg-champ cpg-large"><label class="cai-lab" for="cpg-h-name">Nom <em>obligatoire</em></label><input type="text" class="cai-date cpg-in${ed.inv === 'h.name' ? ' cpg-inv' : ''}${teinte(st, 'h.name')}" id="cpg-h-name" data-f="h.name" data-t="text" maxlength="200" value="${esc(h.name)}">${sous(st, 'h.name')}</div>
        <div class="btq-f cpg-champ cpg-large"><label class="cai-lab" for="cpg-h-description">Description</label><textarea class="field cpg-in cpg-ta${teinte(st, 'h.description')}" id="cpg-h-description" data-f="h.description" data-t="textarea" rows="3" maxlength="10000">${esc(h.description)}</textarea>${sous(st, 'h.description')}</div>
        <div class="btq-f cpg-champ"><label class="cai-lab" for="cpg-h-client_target">Public</label><select class="cai-date cpg-in${teinte(st, 'h.client_target')}" id="cpg-h-client_target" data-f="h.client_target" data-t="select">${ed.cibles.map(c => `<option value="${c.cle}"${c.cle === h.client_target ? ' selected' : ''}>${esc(c.nom)}</option>`).join('')}</select>${sous(st, 'h.client_target')}</div>
        <div class="btq-f cpg-champ"><span class="cai-lab">Périmètre</span><span class="cpg-val">Campagne locale</span></div>
        <div class="btq-f cpg-champ"><label class="cai-lab" for="cpg-h-starts_on">Date de début</label><input type="date" class="cai-date cpg-in${ed.inv === 'h.starts_on' ? ' cpg-inv' : ''}${teinte(st, 'h.starts_on')}" id="cpg-h-starts_on" data-f="h.starts_on" data-t="date" value="${esc(h.starts_on)}">${sous(st, 'h.starts_on')}</div>
        <div class="btq-f cpg-champ"><label class="cai-lab" for="cpg-h-ends_on">Date de fin</label><input type="date" class="cai-date cpg-in${ed.inv === 'h.ends_on' ? ' cpg-inv' : ''}${teinte(st, 'h.ends_on')}" id="cpg-h-ends_on" data-f="h.ends_on" data-t="date" value="${esc(h.ends_on)}" min="${esc(h.starts_on)}">${sous(st, 'h.ends_on')}</div>`);
    }
    if (e === 'review') {
      parts.push(`<div class="btq-f cpg-champ"><label class="cai-lab" for="cpg-h-status">Statut</label><select class="cai-date cpg-in${teinte(st, 'h.status')}" id="cpg-h-status" data-f="h.status" data-t="select">${ed.statuts.map(s => `<option value="${s.cle}"${s.cle === h.status ? ' selected' : ''}>${esc(s.nom)}</option>`).join('')}</select>${sous(st, 'h.status')}
        <span class="cai-aide">Brouillon : rien n’est exigé. Un autre statut demande les dates et tous les champs obligatoires.</span></div>`);
      const cible = (ed.cibles.find(c => c.cle === h.client_target) || {}).nom || h.client_target;
      parts.push(`<div class="cpg-large"><dl class="cpg-faits"><div class="cpg-fait"><dt>Nom</dt><dd>${esc(h.name || '—')}</dd></div><div class="cpg-fait"><dt>Public</dt><dd>${esc(cible)}</dd></div>
        <div class="cpg-fait"><dt>Période</dt><dd>${h.starts_on || h.ends_on ? dt(h.starts_on) + ' → ' + dt(h.ends_on) : '—'}</dd></div><div class="cpg-fait cpg-fait-l"><dt>Description</dt><dd>${esc(h.description || '—')}</dd></div></dl>
        ${briefLu(ed.def, ed.refs, ed.brief, h.starts_on)}</div>`);
      return parts.join('');
    }
    if (e === 'leads' && h.client_target === 'b2c') { parts.push('<p class="cai-faible cpg-large">Les campagnes B2C ne génèrent pas de leads CRM B2B.</p>'); return parts.join(''); }
    if (e === 'leads') { parts.push('<p class="cai-aide cpg-large">Contacts B2B actifs rattachés aux boutiques, filtrés par boutique et secteur. Aucun message n’est envoyé.</p>'); }
    if (e === 'pricing') { parts.push('<p class="cai-aide cpg-large">Les règles promotionnelles font partie du brief. La remise en pourcentage doit rester inférieure à la marge produit.</p>'); }
    if (e === 'objectives') { parts.push(analyse(st)); }
    champsDe(ed.def).forEach(f => {
      if (f.cache || f.cle === 'shop_ids') { return; }
      if (f.etape !== e && !(f.cle === 'offer_items' && ['objectives', 'pricing', 'photos'].includes(e))) { return; }
      parts.push(f.type === 'rows' ? lignes(st, f, e) : controle(st, f, ed.brief[f.cle], 'b.' + f.cle));
    });
    if (e === 'communication') { parts.push(`<div class="cpg-large" data-zone="apercu">${apercu(st)}</div>`); }
    return parts.join('');
  }
  function pageEdition(st) {
    const ed = st.ed, def = ed.def, e = def.etapes[ed.etape], dern = ed.etape === def.etapes.length - 1;
    // Le conflit de version (décision 23) : le nom d'une étape qui porte un champ changé dans TF Buddy prend sa couleur ;
    // tant que la version n'est pas relue, les enregistrements attendent (une étape plus loin en est un).
    const teintes = new Set(); Object.keys(ed.tfb).forEach(ch => etapesDe(def, ch).forEach(x => teintes.add(x)));
    const attend = !!ed.conflit, bloque = ed.occ || attend ? ' disabled' : '', prim = attend ? '' : ' btn--primary';
    const nav = `<ol class="cpg-etapes" aria-label="Étapes de l’assistant">${def.etapes.map((x, i) => `<li><button type="button" class="${(i === ed.etape ? 'is-on' : '') + (teintes.has(x) ? ' cpg-tfb' : '')}" data-act="etape" data-i="${i}"${i === ed.etape ? ' aria-current="step"' : ''}${ed.occ || (attend && i > ed.etape) ? ' disabled' : ''}><span>${i + 1}</span>${esc(def.etapesNoms[x] || x)}</button></li>`).join('')}</ol>`;
    const m = ed.err || ed.conflit ? `<p class="cai-aide cai-ko" role="alert">${esc(maj(ed.err || ed.conflit))}</p>` : ed.texte ? `<p class="cai-aide cai-ok" role="status">${esc(maj(ed.texte))}</p>`
      : ed.relu ? `<p class="cai-aide cai-att" role="status">${esc(ed.relu)}</p>` : '<span></span>';
    const pied = `<div class="btq-pied cpg-pied">${m}<span class="cai-btns">${attend ? `<button type="button" class="btn btn--primary btn--sm${ed.occ === 'relire' ? ' is-busy' : ''}" data-act="relire-version"${ed.occ ? ' disabled' : ''}>Relire la version de TF Buddy</button>` : ''}
      ${ed.etape > 0 ? `<button type="button" class="btn btn--sm" data-act="prec"${ed.occ ? ' disabled' : ''}>Précédent</button>` : ''}
      <button type="button" class="btn btn--sm" data-act="quitter"${bloque}>Enregistrer et quitter</button>
      ${dern ? `<button type="button" class="btn${prim} btn--sm${ed.occ === 'final' ? ' is-busy' : ''}" data-act="final"${bloque}>Enregistrer</button>` : `<button type="button" class="btn${prim} btn--sm${ed.occ === 'suite' ? ' is-busy' : ''}" data-act="suite"${bloque}>Étape suivante</button>`}</span></div>`;
    const titre = ed.h.id ? (ed.h.name || 'Campagne') : 'Nouvelle campagne locale';
    // Une campagne publiée change dans TF Buddy à chaque « Étape suivante » : on le dit (05/12/2026, audit complet, part 8, A6).
    const publiee = ed.h.id && ed.initial !== 'draft' ? ((ed.statuts || []).find(x => x.cle === ed.initial) || {}).nom : null;
    // Quitter avec une saisie pas enregistrée : la question dans la page (05/12/2026, audit complet, part 8, B6).
    const question = ed.quitter ? `<div class="cai-msg cai-att cpg-quitter" role="alertdialog" aria-label="Quitter sans enregistrer ?"><span>Quitter sans enregistrer ? Les changements depuis le dernier enregistrement seront perdus.</span>
      <span class="cai-btns"><button type="button" class="btn btn--sm" data-act="quitter-non">Rester</button><button type="button" class="btn btn--ghost btn--sm" data-act="quitter-oui">Quitter sans enregistrer</button></span></div>` : '';
    return `<button type="button" class="linklike cpg-retour" data-act="${ed.h.id ? 'fiche-ed' : 'liste'}">‹ ${ed.h.id ? 'La fiche de la campagne' : 'Campagnes'}</button>${question}
      <div class="cpg-titre"><h2 class="cpg-h2">${esc(titre)}</h2><span class="cai-faible">${ed.h.id ? 'Version ' + ed.h.version + ' · ' : ''}${publiee ? `<span class="cai-att">campagne ${esc(publiee.toLowerCase())} : chaque étape s’enregistre aussitôt dans TF Buddy</span> · ` : ''}l’enregistrement n’envoie aucun message</span></div>
      <div class="cpg-ed">${nav}<section class="card cpg-pan"><h3 class="cai-titre2">${esc(def.etapesNoms[e] || e)}</h3><div class="btq-grille cpg-grille">${etapeCorps(st, e)}</div>${pied}</section></div>`;
  }

  /* ── L'assistant : les contrôles et l'enregistrement ────────────────────────────────────────── */
  function lireChemin(ed, ch) {
    const p = ch.split('.');
    if (p[0] === 'h') { return ed.h[p[1]]; }
    if (p[0] === 'b') { return ed.brief[p[1]]; }
    return ((ed.brief[p[1]] || [])[+p[2]] || {})[p[3]];
  }
  function ecrireChemin(ed, ch, v) {
    const p = ch.split('.');
    if (p[0] === 'h') { ed.h[p[1]] = v; return; }
    if (p[0] === 'b') { ed.brief[p[1]] = v; return; }
    const r = (ed.brief[p[1]] || [])[+p[2]]; if (r) { r[p[3]] = v; }
  }
  /** Ce qui manque ou déborde dans un champ ; null s'il va. */
  function fauteChamp(f, v, requis) {
    if (requis && f.requis && f.type !== 'boolean' && vide(v)) { return 'est obligatoire'; }
    if (vide(v)) { return null; }
    if (NUM.includes(f.type)) {
      if (isNaN(v) || (f.type === 'integer' && !Number.isInteger(Number(v)))) { return 'n’est pas un nombre valable'; }
      if (f.min != null && Number(v) < f.min) { return 'doit valoir au moins ' + nf(f.min); }
      if (f.max != null && Number(v) > f.max) { return 'doit valoir au plus ' + nf(f.max); }
    }
    if (f.type === 'url' && !/^https:\/\/\S+$/.test(String(v))) { return 'doit commencer par https://'; }
    if (f.type === 'color' && !/^#[0-9a-f]{6}$/i.test(String(v))) { return 'doit être une couleur #RRGGBB'; }
    if (!NUM.includes(f.type) && f.max && typeof v === 'string' && v.length > f.max) { return 'dépasse ' + f.max + ' caractères'; }
    return null;
  }
  /** Une étape contrôlée (comme au panel : les champs obligatoires quand `requis`, les règles des prix et de la communication). */
  function valider(st, i, requis) {
    const ed = st.ed, e = ed.def.etapes[i], b = ed.brief;
    ed.inv = null;
    const faute = (ch, t) => { ed.etape = i; ed.inv = ch; ed.err = t; return false; };
    for (const f of champsDe(ed.def)) {
      if (f.cache || f.cle === 'shop_ids') { continue; }
      if (f.type === 'rows') {
        if (!(f.etape === e || (f.cle === 'offer_items' && ['objectives', 'pricing', 'photos'].includes(e)))) { continue; }
        const cols = (f.champs || []).filter(c => !c.cache && (!c.etape || c.etape === e));
        for (let k = 0; k < (b[f.cle] || []).length; k++) {
          for (const c of cols) { const t = fauteChamp(c, b[f.cle][k][c.cle], requis); if (t) { return faute('r.' + f.cle + '.' + k + '.' + c.cle, f.libelle + ', ligne ' + (k + 1) + ' : « ' + c.libelle + ' » ' + t + '.'); } }
        }
      } else if (f.etape === e) {
        const t = fauteChamp(f, b[f.cle], requis); if (t) { return faute('b.' + f.cle, '« ' + f.libelle + ' » ' + t + '.'); }
      }
    }
    if (e === 'pricing') {
      for (let k = 0; k < (b.offer_items || []).length; k++) {
        const it = b.offer_items[k], marge = vide(it.margin_pct) ? b.margin_pct_default : it.margin_pct;
        if (it.mechanic_type === 'PERCENT' && !vide(it.discount_pct) && !vide(marge) && Number(it.discount_pct) >= Number(marge)) { return faute('r.offer_items.' + k + '.discount_pct', (it.label || 'Produit') + ' : la remise doit être inférieure à la marge du produit (' + nf(marge) + ' %).'); }
        if (requis) {
          const besoin = { PERCENT: ['discount_pct'], CROSSED_PRICE: ['fixed_price'], BUNDLE_FIXED: ['fixed_price'], BUY_X_GET_Y: ['buy_qty', 'get_qty'] }[it.mechanic_type] || [];
          const manque = besoin.find(x => vide(it[x]));
          if (manque) { return faute('r.offer_items.' + k + '.' + manque, (it.label || 'Produit') + ' : renseignez les valeurs nécessaires à la promotion choisie.'); }
        }
      }
    }
    if (e === 'communication' && requis) {
      if (b.image_url && !(b.formats || []).length && ed.def.champs.formats) { return faute('b.formats', 'Choisissez au moins un format pour le visuel de campagne.'); }
      if (b.pos_survey_enabled && (!(b.pos_questions || []).length || b.pos_questions.some(q => q.answer_type === 'choice' && String(q.options || '').split('\n').filter(x => x.trim()).length < 2))) {
        return faute(null, 'Ajoutez une question. Les questions à choix demandent au moins deux propositions, une par ligne.');
      }
    }
    return true;
  }
  function validerTete(st, publier) {
    const h = st.ed.h;
    const faute = (ch, t) => { st.ed.etape = Math.max(0, st.ed.def.etapes.indexOf('framing')); st.ed.inv = ch; st.ed.err = t; return false; };
    if (!h.name.trim()) { return faute('h.name', 'Le nom de la campagne est obligatoire.'); }
    if (publier && (!h.starts_on || !h.ends_on)) { return faute(h.starts_on ? 'h.ends_on' : 'h.starts_on', 'Les dates de début et de fin sont obligatoires pour une campagne qui n’est pas un brouillon.'); }
    if (h.starts_on && h.ends_on && h.ends_on < h.starts_on) { return faute('h.ends_on', 'La date de fin précède la date de début.'); }
    // Une année tapée à moitié (0002) ne part pas (05/12/2026, audit complet, part 8, B2) : de 2020 à cinq ans d'ici.
    const anMax = new Date().getFullYear() + 5;
    for (const k of ['starts_on', 'ends_on']) {
      const a = h[k] ? +String(h[k]).slice(0, 4) : null;
      if (a !== null && !(a >= 2020 && a <= anMax)) { return faute('h.' + k, 'La date de ' + (k === 'starts_on' ? 'début' : 'fin') + ' n’est pas valable : une année de 2020 à ' + anMax + '.'); }
    }
    return true;
  }
  /** Enregistre : le statut lu pour une étape (le brouillon reste brouillon), le statut choisi pour la fin. */
  function persister(st, dest, final, sortir) {
    const ed = st.ed;
    // Un conflit de version attend sa relecture : rien ne part avant (décision 23).
    if (ed.occ || ed.conflit) { return Promise.resolve(false); }
    deriver(ed.brief);
    const statutE = final ? ed.h.status : ed.initial;
    ed.err = null; ed.texte = null;
    if (!validerTete(st, statutE !== 'draft')) { rendre(st); return Promise.resolve(false); }
    if (final && statutE !== 'draft') { for (let i = 0; i < ed.def.etapes.length; i++) { if (!valider(st, i, true)) { rendre(st); return Promise.resolve(false); } } }
    ed.brief.draft_step = ed.def.etapes[dest];
    ed.occ = final ? 'final' : (sortir ? 'quitter' : 'suite'); rendre(st);
    const h = ed.h;
    return post(st, '/dashboard/campagnes/enregistrer', { id: h.id, version: h.version, name: h.name, description: h.description, client_target: h.client_target, status: statutE,
      starts_on: h.starts_on || null, ends_on: h.ends_on || null, brief: ed.brief })
      .then(d => {
        h.id = d.id; h.version = d.version; ed.texte = d.texte; st.D = null; ed.ref = signature(ed); ed.quitter = false;
        // Ce qui vient d'être écrit est la nouvelle base ; la couleur des champs changés dans TF Buddy s'efface.
        ed.base = copie({ h: Object.assign({}, h, { status: statutE }), brief: ed.brief }); ed.tfb = {}; ed.relu = null;
        if (final || sortir) { st.ed = null; st.vue = 'fiche'; st.msg = { texte: d.texte }; chargerFiche(st, d.id); }
        return true;
      })
      .catch(e => {
        ed.err = e.message;
        // 409 : TF Buddy tient une autre version. Sans réponse (« issue incertaine, relisez ») : l'écriture a pu passer.
        // Dans les deux cas rien n'est renvoyé d'ici : les enregistrements attendent « Relire la version de TF Buddy ».
        if (h.id && (e.code === 409 || (e.corps && e.corps.incertain))) { ed.conflit = e.message; }
        return false;
      })
      .finally(() => { if (st.ed) { st.ed.occ = false; } rendre(st); });
  }
  function aller(st, i) {
    const ed = st.ed;
    if (i <= ed.etape) { ed.etape = i; ed.err = null; ed.inv = null; rendre(st); return; }
    for (let k = ed.etape; k < i; k++) { if (!valider(st, k, true)) { rendre(st); return; } }
    const cible = i;
    persister(st, cible, false, false).then(ok => { if (ok && st.ed) { st.ed.etape = cible; rendre(st); } });
  }
  function analyser(st) {
    const ed = st.ed;
    deriver(ed.brief); ed.occ = 'analyse'; ed.err = null; rendre(st);
    post(st, '/dashboard/campagnes/analyse', { brief: ed.brief }).then(d => { ed.analyse = d; })
      .catch(e => { ed.err = e.message; }).finally(() => { ed.occ = false; rendre(st); });
  }
  function importer(st, chemin, fic) {
    const ed = st.ed;
    if (!fic) { return; }
    if (fic.size > 5242880 || !['image/jpeg', 'image/png', 'image/webp'].includes(fic.type)) { ed.err = 'Échec de l’import : JPEG, PNG ou WebP, 5 Mo maximum.'; rendre(st); return; }
    if (!(ed.h.id > 0)) { ed.err = 'Enregistrez la campagne avant d’importer une photo.'; rendre(st); return; }
    ed.occ = 'image'; ed.err = null; rendre(st);
    new Promise((ok, ko) => { const r = new FileReader(); r.onload = () => ok(r.result); r.onerror = ko; r.readAsDataURL(fic); })
      .then(img => post(st, '/dashboard/campagnes/image', { id: ed.h.id, image: img }))
      .then(d => { ecrireChemin(ed, chemin, d.url); const p = chemin.split('.'); if (p[0] === 'r' && p[3] === 'image_url') { ed.brief[p[1]][+p[2]].show_photo = true; } ed.texte = d.texte; })
      .catch(e => { ed.err = e.message; }).finally(() => { ed.occ = false; rendre(st); });
  }

  /* ── Supports marketing ─────────────────────────────────────────────────────────────────────── */
  function pageSupports(st) {
    const D = st.D;
    if (!D && !st.err) { return attente('Lecture des supports marketing dans TF Buddy…'); }
    if (!D || !D.ok) { return refus(D, st.err, 'les supports marketing'); }
    const outils = `<select class="cai-date cpg-sel" data-champ="type" aria-label="Type"><option value="">Tous les types</option>${D.types.map(t => `<option value="${esc(t.cle)}"${st.f.type === t.cle ? ' selected' : ''}>${esc(t.nom)}</option>`).join('')}</select>
      <input type="search" class="field cai-q" data-champ="q" value="${esc(st.f.q)}" placeholder="Rechercher" aria-label="Rechercher un support par son titre">`;
    const q = st.f.q.trim().toLowerCase();
    const L = D.supports.filter(s => (!st.f.type || s.type === st.f.type) && (!q || (s.titre + ' ' + s.resume).toLowerCase().includes(q)));
    // Le jour à Bruxelles, pas en UTC (05/12/2026, audit complet, part 8, B14).
    const auj = new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Brussels' });
    const lignes = L.map(s => {
      const fini = s.au && s.au < auj, avenir = s.du && s.du > auj;
      const lien = s.lien ? `<a href="${esc(s.lien)}" target="_blank" rel="noopener noreferrer">Ouvrir</a>` : '<span class="cai-faible">pas de lien sûr</span>';
      return `<tr${fini ? ' class="btq-close"' : ''}><td><span class="cpg-nom">${esc(s.titre || 'Sans titre')}</span>${s.resume ? `<span class="sub cpg-ext">${esc(s.resume)}</span>` : ''}</td><td>${esc(s.typeNom)}</td>
        <td class="num ${avenir ? 'cai-att' : ''}">${s.du ? dt(s.du) : '—'}</td><td class="num">${s.au ? dt(s.au) : '<span class="cai-faible">sans fin</span>'}</td><td>${fini ? '<span class="cai-faible">Expiré</span>' : avenir ? '<span class="cai-att">À venir</span>' : '<span class="cai-ok">Visible</span>'}</td><td>${lien}</td></tr>`;
    }).join('');
    return `<div class="cai-tete cpg-tete"><div class="cai-outils cpg-outils">${outils}</div></div>
      <p class="cai-res">Les supports que le réseau met à disposition du magasin (affiches, flyers, kits pour les réseaux sociaux, guides). Ils se lisent dans TF Buddy ; ils ne se modifient pas d’ici.</p>
      ${D.supports.length ? `<section class="card table-card cai-carte"><div class="table-scroll"><table><thead><tr><th>Support</th><th>Type</th><th class="num">Visible du</th><th class="num">au</th><th>État</th><th></th></tr></thead>
      <tbody>${lignes || '<tr><td colspan="6" class="cai-faible">Aucun support ne correspond aux filtres.</td></tr>'}</tbody></table></div></section>` : attente('Aucun support marketing pour le magasin.')}`;
  }

  /* ── Le rendu et les gestes ─────────────────────────────────────────────────────────────────── */
  function rendre(st) {
    if (!st.el) { return; }
    const actif = document.activeElement;
    const garde = actif && st.el.contains(actif) ? (actif.dataset.champ ? '[data-champ="' + actif.dataset.champ + '"]' : actif.dataset.recherche ? '[data-recherche="' + actif.dataset.recherche + '"]' : null) : null;
    const corps = st.mode === 'supports' ? pageSupports(st) : st.vue === 'edition' && st.ed ? pageEdition(st) : st.vue === 'fiche' ? pageFiche(st) : pageListe(st);
    const fil = st.lit || st.ficheLit ? '<div class="cai-fil" aria-hidden="true"></div>' : '';
    st.el.innerHTML = `<div class="cai cpg">${fil}${st.vue === 'edition' ? '' : message(st)}${corps}</div>`;
    const re = garde ? st.el.querySelector(garde) : null;
    if (re) { re.focus(); if (re.setSelectionRange && re.type === 'search') { const n = re.value.length; re.setSelectionRange(n, n); } }
    if (st.ed && st.ed.inv) { const x = st.el.querySelector('[data-f="' + st.ed.inv + '"]'); if (x && !garde) { x.focus(); } }
  }
  function geste(st, ev) {
    const a = ev.target.closest('[data-act]');
    if (!a || !st.el.contains(a) || a.disabled) { return; }
    if (a.tagName === 'LABEL' || a.tagName === 'INPUT' || a.tagName === 'SELECT') { return; }
    ev.preventDefault();
    const ed = st.ed;
    switch (a.dataset.act) {
      case 'relire': st.D = null; st.err = null; if (st.vue === 'fiche' && st.fiche && st.fiche.campagne) { chargerFiche(st, st.fiche.campagne.id); } rendre(st); charger(st, true); break;
      case 'tfb-connecter': cl(st).connecter(() => { st.D = null; st.msg = null; st.vue = 'liste'; st.ed = null; rendre(st); charger(st, true); }); break;
      case 'filtre': st.f.statut = a.dataset.v; rendre(st); break;
      case 'liste': if (ed && st.vue === 'edition' && demanderQuitter(st)) { break; } st.vue = 'liste'; st.ed = null; st.msg = null; rendre(st); charger(st, false); break;
      case 'fiche': st.vue = 'fiche'; st.msg = null; chargerFiche(st, +a.dataset.id); break;
      case 'fiche-ed': { if (demanderQuitter(st)) { break; } const id = ed.h.id; st.ed = null; st.vue = 'fiche'; chargerFiche(st, id); break; }
      case 'quitter-non': ed.quitter = false; rendre(st); break;
      case 'quitter-oui': { const id = ed.h.id; st.ed = null; st.msg = null; if (id) { st.vue = 'fiche'; chargerFiche(st, id); } else { st.vue = 'liste'; rendre(st); charger(st, false); } break; }
      case 'modifier': case 'nouvelle': st.vue = 'fiche'; st.msg = null; chargerFiche(st, a.dataset.act === 'nouvelle' ? 0 : +a.dataset.id, d => { if (d.ok && d.campagne.modifiable) { ouvrirEd(st, d); } }); break;
      case 'etape': aller(st, +a.dataset.i); break;
      case 'prec': ed.etape = Math.max(0, ed.etape - 1); ed.err = null; ed.inv = null; rendre(st); break;
      case 'suite': if (valider(st, ed.etape, true)) { aller(st, ed.etape + 1); } else { rendre(st); } break;
      case 'relire-version': relireVersion(st); break;
      case 'quitter': persister(st, ed.etape, false, true); break;
      case 'final': persister(st, ed.etape, true, true); break;
      case 'analyser': analyser(st); break;
      case 'appliquer': if (ed.analyse) { ed.brief.shop_item_targets = JSON.parse(JSON.stringify(ed.analyse.suggestions)); deriver(ed.brief); ed.texte = 'Objectifs appliqués : enregistrez pour les garder.'; rendre(st); } break;
      case 'ligne-ajout': { const f = ed.def.champs[a.dataset.cle]; const r = {}; (f.champs || []).forEach(c => { r[c.cle] = defaut(c); }); ed.brief[f.cle] = (ed.brief[f.cle] || []).concat([r]); ed.texte = null; rendre(st); break; }
      case 'ligne-ote': {
        const k = a.dataset.cle, i = +a.dataset.i, r = (ed.brief[k] || [])[i];
        if (k === 'offer_items' && r && r.product_id && Array.isArray(ed.brief.shop_item_targets)) { ed.brief.shop_item_targets = ed.brief.shop_item_targets.filter(t => Number(t.product_id) !== Number(r.product_id)); }
        ed.brief[k].splice(i, 1); rendre(st); break;
      }
    }
  }
  /** Les parties qui dépendent d'un champ tapé, mises à jour sans rien remplacer d'autre (05/12/2026, audit complet, part 8, B2, B5). */
  function majDependances(st, ch) {
    const ed = st.ed, el = st.el;
    if (!ed || !el) { return; }
    if (ch === 'h.starts_on') { const f = el.querySelector('#cpg-h-ends_on'); if (f) { f.min = ed.h.starts_on || ''; } return; }
    const p = ch.split('.');
    if (p[0] === 'r' && p[3] === 'image_url') {
      const r = (ed.brief[p[1]] || [])[+p[2]], c = el.querySelector('[data-f="r.' + p[1] + '.' + p[2] + '.show_photo"]');
      if (r && c) { c.checked = !!r.show_photo; }
    }
    const z = el.querySelector('[data-zone="apercu"]');
    if (z) { z.innerHTML = apercu(st); }
  }
  /** La question avant de quitter l'assistant, si la saisie diffère de la dernière écriture ; true si elle est posée. */
  function demanderQuitter(st) {
    const ed = st.ed;
    if (!ed || ed.quitter || signature(ed) === ed.ref) { return false; }
    ed.quitter = true; rendre(st);
    const q = st.el.querySelector('.cpg-quitter'); if (q && q.scrollIntoView) { q.scrollIntoView({ block: 'nearest' }); }
    return true;
  }
  /** Une saisie de l'assistant : écrite tout de suite dans le modèle ; un rendu seulement quand l'allure change. */
  function saisie(st, ev) {
    const t = ev.target;
    if (t.dataset.recherche && ev.type === 'input') { st.ed.recherche[t.dataset.recherche] = t.value; rendre(st); return; }
    if (t.dataset.image !== undefined && ev.type === 'change') { importer(st, t.dataset.image, t.files && t.files[0]); return; }
    if (t.dataset.f && st.ed) {
      const ed = st.ed, ch = t.dataset.f, ty = t.dataset.t;
      let v;
      if (ty === 'boolean') { v = t.checked; }
      else if (ty === 'multi') {
        const s = new Set((lireChemin(ed, ch) || []).map(String));
        if (t.checked) { s.add(t.value); } else { s.delete(t.value); }
        v = [...s].map(x => t.dataset.ref && t.dataset.ref !== 'clients' ? Number(x) : x);
      } else if (NUM.includes(ty)) { v = t.value === '' ? null : Number(t.value); }
      else if (ty === 'reference') { v = t.value === '' ? null : (t.dataset.ref === 'clients' ? t.value : Number(t.value)); }
      else { v = t.value; }
      ecrireChemin(ed, ch, v);
      if (ed.inv === ch) { ed.inv = null; t.classList.remove('cpg-inv'); }
      ed.texte = null;
      const p = ch.split('.');
      // Un produit choisi dans l'offre : son nom, sa famille, son prix et sa marge, comme au panel.
      if (p[0] === 'r' && p[1] === 'offer_items' && p[3] === 'product_id' && v != null) {
        const pr = (ed.refs.products || []).find(x => Number(x.id) === Number(v)), r = ed.brief.offer_items[+p[2]];
        if (pr && r) { r.label = pr.label; r.baseline_price = pr.baseline_price == null ? null : pr.baseline_price; r.margin_pct = pr.margin_pct == null ? null : pr.margin_pct; r.category = ((ed.refs.categories || []).find(c => Number(c.id) === Number(pr.category_id)) || {}).label || ''; rendre(st); return; }
      }
      if (p[0] === 'r' && p[3] === 'image_url' && v) { const r = ed.brief[p[1]][+p[2]]; if (r && 'show_photo' in r) { r.show_photo = true; } }
      if (ch === 'h.client_target' && v === 'b2c') { if ('lead_keys' in ed.brief) { ed.brief.lead_keys = []; } if ('create_crm_leads' in ed.brief) { ed.brief.create_crm_leads = false; } }
      if (ev.type === 'change' && (ty === 'multi' || ty === 'boolean' || ch === 'h.client_target' || ch === 'h.starts_on' || /image_url|formats|focal_point_y|image_fit|color_/.test(ch))) {
        // Un champ tapé (date, adresse, nombre, couleur) ne redessine pas tout le module (05/12/2026, audit complet, part 8,
        // B2 et B5) : son `change` arrive pendant la frappe (la date, dès le premier chiffre de l'année) ou au mousedown du
        // bouton suivant (le clic était perdu). Seules les parties qui en dépendent changent ; les cases et les listes,
        // dont le `change` est le geste lui-même, redessinent comme avant.
        if (t.type === 'checkbox' || t.tagName === 'SELECT') { rendre(st); } else { majDependances(st, ch); }
      }
      return;
    }
    const c = t.dataset.champ;
    if (!c) { return; }
    if (c === 'q' && ev.type === 'input') { st.f.q = t.value; rendre(st); return; }
    if (ev.type === 'change' && ['cible', 'portee', 'type'].includes(c)) { st.f[c] = t.value; rendre(st); }
  }

  window.DashCampagnes = {
    /** La règle du conflit de version, pour un champ et pour l'assistant entier : sans état, lues par les tests. */
    fusion, fusionner,
    racine(shop, o) {
      o = o || {};
      const mode = o.mode === 'supports' ? 'supports' : 'campagnes';
      const st = etat(mode);
      st.api = o.apiBase || st.api;
      st.reseauConnu = typeof o.reseauConnu === 'function' ? o.reseauConnu : null;
      if (!st.el || st.shop !== String(shop)) {
        Object.assign(st, { shop: String(shop), D: null, err: null, lit: false, msg: null, vue: 'liste', fiche: null, ficheErr: null, ed: null, f: { statut: 'tous', q: '', cible: '', portee: '', type: '' } });
        st.el = document.createElement('div'); st.el.className = 'cpg-module';
        st.el.addEventListener('click', ev => geste(st, ev));
        st.el.addEventListener('change', ev => saisie(st, ev));
        st.el.addEventListener('input', ev => saisie(st, ev));
      }
      rendre(st); charger(st, false);
      return st.el;
    },
    /** Redessine la liste (les campagnes du réseau connues ont pu changer), sans rien relire ; pas pendant une saisie. */
    rafraichir(mode) {
      const st = S[mode === 'supports' ? 'supports' : 'campagnes'];
      if (st && st.el && st.vue === 'liste' && !st.el.contains(document.activeElement)) { rendre(st); }
    },
    relire(mode) {
      const st = S[mode === 'supports' ? 'supports' : 'campagnes'];
      if (st && st.el && !(st.vue === 'edition' && st.ed)) { st.D = null; st.err = null; if (st.vue === 'fiche' && st.fiche && st.fiche.campagne) { chargerFiche(st, st.fiche.campagne.id); } rendre(st); charger(st, true); }
    },
  };
})();
