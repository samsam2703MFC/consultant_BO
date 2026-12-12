/* Le Suivi franchisé (12/12/2026) — l'écran « Countdown et tâches » (#taches), l'écran Countdown du CRM (VueCountdown.tsx)
 * réécrit sans changer ce qu'il fait, plus la vue « Countdown et tâches » des Candidats franchisés du CRM (VueFranchises.tsx).
 *
 * À gauche, toujours : la liste des countdowns (J-n, avancement, en retard ; les archivés en dernier, grisés), les dossiers
 * sans countdown (« ＋ Créer »), le modèle par défaut. À droite, selon l'adresse :
 *   #taches             les indicateurs, puis une carte par countdown en cours : ses tâches à faire — en retard, puis les
 *                       14 prochains jours —, à cocher d'ici (PUT /countdown/points/{id} statut fait : la coche de l'app) ;
 *   #taches?id=<id>     l'éditeur d'un countdown : ouverture, avancement, en retard, à dater, prochain point ; puces ;
 *                       « Ranger par Ligne · Date » ; les points en colonnes fixes (glisser pour réordonner dans une ligne) ;
 *                       le détail d'un point (description, note, sous-tâches, liens, annexes, journal) ; PIN, nouveau PIN,
 *                       appareils, « Envoyer l'accès » ;
 *   #taches?modele=1    le modèle (« J- » au lieu des dates) : les points de départ de chaque nouveau countdown.
 * « En retard » / « à dater » sont DÉDUITS de la date, jamais saisis. Routes : /countdown* (countdown_route, le code du CRM
 * porté tel quel), GET /dossiers?filtre=tous (le lien vers le dossier, les compteurs du rail, les dossiers sans countdown),
 * GET /equipe (les consultants à qui confier un point).
 */
(function () {
  'use strict';
  const SF = window.SF;
  const esc = SF.esc;
  const $ = id => document.getElementById(id);

  const LIGNES = ['A', 'D', 'F', 'C'];
  const NOM_LIGNE = { A: 'Aménagement', D: 'Administration', F: 'Formations', C: 'Communication' };
  const TYPES = { T: 'Tâche', R: 'Rendez-vous', J: 'Jalon' };
  const RESP = { franchise: 'Franchisé', atelier: 'L’Atelier By', ensemble: 'Ensemble' };
  // L'état d'un point : son libellé et son ton (.sf-cd-stat--…).
  const ETAT = { done: ['Fait', 'ok'], doing: ['En cours', 'cours'], todo: ['À faire', 'neutre'], late: ['En retard', 'ko'], undated: ['À dater', 'or'], na: ['Pas nécessaire', 'na'] };
  const FILTRES = [['tous', 'Tous'], ['avenir', 'À venir'], ['retard', 'En retard'], ['dater', 'À dater'], ['faits', 'Faits']];
  const TACHES_VUES = 8;   // par countdown, dans la vue des tâches ; le reste : « + N autres »
  // Les phrases des refus propres à cet écran (le reste : SF.dire).
  const REFUS = { introuvable: 'Cet élément n’existe plus : rechargez l’écran.', prospect: 'Le nom du dossier manque.', cible: 'Annexe sans point.' };
  const dire = e => SF.dire(e, REFUS);

  /* --- dates ------------------------------------------------------------------------------------------------------ */
  const pad = n => String(n).padStart(2, '0');
  const aujIso = () => { const d = new Date(); return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`; };
  const utc = s => Date.UTC(+s.slice(0, 4), +s.slice(5, 7) - 1, +s.slice(8, 10));
  /** Jours de la date a à la date b (AAAA-MM-JJ). */
  const ecart = (a, b) => Math.round((utc(b) - utc(a)) / 864e5);
  /** « mar. 3 févr. » */
  const court = iso => (iso ? new Date(String(iso).slice(0, 10) + 'T12:00:00').toLocaleDateString('fr-BE', { weekday: 'short', day: 'numeric', month: 'short' }) : '');
  /** Le jour d au regard de l'ouverture : « J-12 », « J0 », « J+3 » ; « — » sans l'une des deux. */
  const jLabel = (d, ouv) => { if (!d || !ouv) return '—'; const n = ecart(String(d).slice(0, 10), String(ouv).slice(0, 10)); return n === 0 ? 'J0' : n > 0 ? 'J-' + n : 'J+' + -n; };
  const datesDe = p => (p.rec && p.rec.length ? p.rec : p.date ? [p.date] : []);
  function etatDe(p, auj) {
    if (p.statut === 'done') return 'done';
    if (p.statut === 'na') return 'na';
    const d = datesDe(p);
    if (!d.length) return 'undated';
    if (d[d.length - 1] < auj) return 'late';
    return p.statut;
  }
  const taille = n => (n > 1048576 ? (n / 1048576).toFixed(1).replace('.', ',') + ' Mo' : Math.max(1, Math.round(n / 1024)) + ' Ko');
  const pinLu = p => (p ? String(p).replace(/^(\d{3})(\d{3})$/, '$1 $2') : '—');
  const pluriel = (n, un, plus) => n + ' ' + (n > 1 ? plus : un);
  const plat = t => String(t || '').toLocaleLowerCase('fr').normalize('NFD').replace(/[̀-ͯ]/g, '');
  const initiales = n => String(n || '').split(/\s+/).filter(Boolean).slice(0, 2).map(x => x[0].toUpperCase()).join('');
  const jm = d => (d ? `${String(d).slice(8, 10)}/${String(d).slice(5, 7)}` : '');

  const POIGNEE = '<span class="sf-cd-poi" title="Glisser pour réordonner" aria-hidden="true"><svg viewBox="0 0 8 14" width="8" height="14" fill="currentColor"><circle cx="2" cy="3" r="1.1"/><circle cx="6" cy="3" r="1.1"/><circle cx="2" cy="7" r="1.1"/><circle cx="6" cy="7" r="1.1"/><circle cx="2" cy="11" r="1.1"/><circle cx="6" cy="11" r="1.1"/></svg></span>';
  const ICO_CLIP = '<svg class="sf-ico sf-cd-ico" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 7.5 8 12.5a3.2 3.2 0 0 1-4.5-4.5l5.2-5.2a2.1 2.1 0 0 1 3 3L6.6 10.9a1.1 1.1 0 0 1-1.5-1.5L9.9 4.6"/></svg>';

  /* --- l'état de l'écran ---------------------------------------------------------------------------------------- */
  // Gardés d'un affichage à l'autre (comme au CRM) : le filtre, le rangement, les lignes repliées.
  const V = { filtre: 'tous', ranger: 'ligne', ouverts: { A: true, D: true, F: true, C: true } };
  // S : {mode ('taches' · 'projet' · 'modele'), id, liste, nbModele, dossiers ({nom: dossier}), equipe, p (le projet), pErr,
  //      modele ({points, pieces}), cochant (id du point qui se coche)}
  let S = null;
  let TIRE = null;   // le point qu'on glisse

  const ouvertureDe = () => (S.p && S.p.projet.ouverture) || null;
  const pts = () => (S.mode === 'modele' ? (S.modele ? S.modele.points : []) : (S.p ? S.p.points : []));
  const piecesDe = id => ((S.mode === 'modele' ? S.modele && S.modele.pieces : S.p && S.p.pieces) || {})[String(id)] || [];
  const dossierDe = nom => (S.dossiers || {})[nom] || null;

  /* --- les lectures ---------------------------------------------------------------------------------------------- */
  // Chaque lecture écrit dans l'état `st` qui l'a lancée (un autre écran ouvert entre-temps n'est pas touché).
  function lireListe(st) {
    return Promise.all([SF.api('GET', '/countdown'), SF.api('GET', '/dossiers?filtre=tous').catch(() => null)]).then(([c, d]) => {
      st.liste = c.projets || [];
      st.nbModele = +c.modele || 0;
      if (d) {
        st.dossiers = {};
        (d.dossiers || []).forEach(x => { st.dossiers[x.nom] = x; });
        SF.compteurs(d.compteurs);
      }
    });
  }
  function lireProjet(st) {
    return SF.api('GET', '/countdown/projets/' + st.id).then(r => { st.p = r; st.pErr = null; }, e => {
      st.p = null;
      st.pErr = e.status === 404 ? 'Ce countdown n’existe pas.' : 'Countdown illisible : ' + dire(e);
    });
  }
  function lireModele(st) {
    return SF.api('GET', '/countdown/modele').then(r => { st.modele = { points: r.points || [], pieces: r.pieces || {} }; st.pErr = null; },
      e => { st.modele = null; st.pErr = 'Modèle illisible : ' + dire(e); });
  }
  /** Relit et redessine (une réponse arrivée après un changement d'écran n'écrit rien). */
  function relire(quoi) {
    const g = SF.gen();
    const st = S;
    const l = [];
    if (quoi.liste) l.push(lireListe(st).catch(e => SF.toast(dire(e), true)));
    if (quoi.point) l.push(st.mode === 'modele' ? lireModele(st) : lireProjet(st));
    return Promise.all(l).then(() => {
      if (!SF.encore(g) || st !== S) return;
      if (quoi.liste) majListe();
      if (quoi.point || quoi.liste) majMain();
      if (DET) dessinerDetail();
    });
  }

  /* --- la colonne de gauche : les countdowns, les dossiers sans countdown, le modèle -------------------------------- */
  function badgeJ(x) {
    const j = x.ouverture ? ecart(aujIso(), x.ouverture) : null;
    const ton = x.retard ? 'ko' : j === null ? 'or' : 'acc';
    const titre = x.retard ? pluriel(x.retard, 'point en retard', 'points en retard') : j === null ? 'Date d’ouverture à poser' : 'Ouverture le ' + SF.fD(x.ouverture);
    return `<span class="sf-cd-j sf-cd-j--${ton}" title="${esc(titre)}">${j === null ? '?' : j >= 0 ? 'J-' + j : 'J+' + -j}</span>`;
  }
  function liste() {
    const l = S.liste || [];
    const enCours = l.filter(x => !x.archive);
    const nT = enCours.reduce((s, x) => s + (x.taches || []).length, 0);
    const nR = enCours.reduce((s, x) => s + (+x.retard || 0), 0);
    const actifs = l.filter(x => !x.archive).length;
    const arch = l.length - actifs;
    const sel = S.mode === 'projet' ? S.id : null;
    const entree = x => {
      const pct = Math.round(100 * x.faits / Math.max(1, x.total));
      return `<a class="sf-cd-pj${x.id === sel ? ' is-sel' : ''}${x.archive ? ' is-arch' : ''}" href="#taches?id=${+x.id}"${x.id === sel ? ' aria-current="page"' : ''}>`
        + `<span class="sf-cd-pj-x"><span class="sf-nom">${esc(x.nom)}</span><small class="sf-mut">${esc(x.prospect)} · ${+x.faits} / ${+x.total}</small></span>${badgeJ(x)}`
        + `<span class="sf-cd-barre" title="${+x.faits} points faits sur ${+x.total}"><i style="width:${pct}%"></i></span></a>`;
    };
    // Les dossiers (non arrêtés) qui n'ont pas encore de countdown : un clic le crée depuis le modèle.
    const avec = new Set(l.map(x => x.prospect));
    const sans = Object.values(S.dossiers || {}).filter(d => d.statut !== 'arrete' && !d.countdown && !avec.has(d.nom));
    return `<div class="sf-cd-lh"><span>Countdowns</span><span class="sf-petit sf-mut">${actifs} en cours${arch ? ` · ${pluriel(arch, 'archivé', 'archivés')}` : ''}</span></div>`
      + `<a class="sf-cd-pj sf-cd-pj--seul${S.mode === 'taches' ? ' is-sel' : ''}" href="#taches"${S.mode === 'taches' ? ' aria-current="page"' : ''}>`
      + `<span class="sf-cd-pj-x"><span class="sf-nom">Tâches à faire</span><small class="sf-mut">${nT} à faire${nR ? ` · <span class="sf-cd-ko">${nR} en retard</span>` : ''}</small></span></a>`
      + (l.length ? l.map(entree).join('') : '<div class="vide sf-cd-vide">Aucun countdown.</div>')
      + (sans.length ? `<div class="sf-cd-sep">Sans countdown · ${sans.length}</div>` + sans.map(d =>
        `<div class="sf-cd-sans"><span class="sf-nom">${esc(d.nom)}</span><button type="button" class="btn btn--sm" data-a="creer" data-nom="${esc(d.nom)}">＋ Créer</button></div>`).join('') : '')
      + '<div class="sf-cd-sep">Modèle</div>'
      + `<a class="sf-cd-pj sf-cd-pj--seul${S.mode === 'modele' ? ' is-sel' : ''}" href="#taches?modele=1" title="Les points de départ de chaque nouveau countdown">`
      + `<span class="sf-cd-pj-x"><span class="sf-nom">Modèle par défaut</span><small class="sf-mut">${pluriel(S.nbModele, 'point', 'points')}</small></span></a>`;
  }
  function majListe() { const el = $('sf-cd-liste'); if (el) el.innerHTML = liste(); }

  /* --- #taches : les indicateurs, puis les tâches à faire de chaque countdown en cours -------------------------------- */
  /** Les countdowns en cours (non archivés), le plus proche de l'ouverture d'abord ; `q` : la recherche (nom, lieu). */
  function enCours(q) {
    const n = plat(String(q || '').trim());
    return (S.liste || []).filter(p => !p.archive && (!n || plat(p.prospect + ' ' + p.nom).includes(n)))
      .sort((a, b) => ((a.ouverture || '9999') < (b.ouverture || '9999') ? -1 : (a.ouverture || '9999') > (b.ouverture || '9999') ? 1 : 0));
  }
  /** Les indicateurs des countdowns montrés (ils suivent la recherche, comme au CRM). */
  function kpis(projets) {
    const auj = aujIso();
    const actifs = projets.filter(p => !p.ouverture || p.ouverture >= auj);
    const ret = projets.reduce((s, p) => s + p.retard, 0);
    const parLieu = projets.filter(p => p.retard > 0).sort((a, b) => b.retard - a.retard).slice(0, 2)
      .map(p => `${p.retard} à ${p.nom.replace(/^L[’']Atelier By\s*(—\s*)?/i, '')}`).join(' · ');
    const sept = projets.reduce((s, p) => s + (+p.sept || 0), 0);
    const adater = projets.reduce((s, p) => s + p.adater, 0);
    const installes = projets.filter(p => (+p.appareils || 0) > 0).length;
    const sansPin = projets.filter(p => !p.accesEnvoye).length;
    const prochaine = actifs.map(p => p.ouverture).filter(Boolean).sort()[0];
    const kpi = (label, valeur, note, ton) => `<div class="kpi"><div class="kpi__label">${esc(label)}</div>`
      + `<div class="kpi__value${ton ? ' sf-kpi--' + ton : ''}">${esc(valeur)}</div><div class="kpi__note">${esc(note)}</div></div>`;
    return '<div class="kpi-row">'
      + kpi('Countdowns en cours', actifs.length, prochaine ? 'la prochaine ouverture le ' + jm(prochaine) : '')
      + kpi('Points en retard', ret, parLieu, ret ? 'ko' : '')
      + kpi('À faire dans les 7 jours', sept, 'tous candidats franchisés')
      + kpi('Points à dater', adater, adater ? 'sans date d’ouverture ou à dater' : '')
      + kpi('App installée', `${installes} / ${projets.length}`, sansPin ? sansPin + ' PIN pas envoyé' : '')
      + '</div>';
  }
  function vueTaches() {
    const auj = aujIso();
    const projets = enCours('');
    const tete = `<section class="card sf-kpis" id="sf-cd-kpis">${kpis(projets)}</section>`;
    if (!projets.length) return tete + '<div class="card"><div class="vide">Aucun countdown en cours.</div></div>';
    return tete + `<div id="sf-cd-cartes">${projets.map(p => carteTaches(p, auj)).join('')}</div><div class="vide" id="sf-cd-rien" hidden>Aucun countdown ne correspond.</div>`;
  }
  function carteTaches(p, auj) {
    const pct = p.total ? Math.round(100 * p.faits / p.total) : 0;
    const j = p.ouverture ? ecart(auj, p.ouverture) : null;
    const d = dossierDe(p.prospect);
    const nom = d ? `<a class="sf-nom sf-cd-lien" href="#dossier?id=${+d.id}" title="Ouvrir le dossier">${esc(p.prospect)}</a>` : `<span class="sf-nom">${esc(p.prospect)}</span>`;
    const st = (txt, ton, w, titre) => `<span class="sf-c" style="width:${w}px"><span class="sf-cd-bd sf-cd-bd--${ton}"${titre ? ` title="${esc(titre)}"` : ''}>${esc(txt)}</span></span>`;
    const app = !p.accesEnvoye ? st('PIN pas envoyé', 'or', 128, 'L’adresse et le code PIN n’ont pas encore été envoyés')
      : st(p.appareils ? 'App · ' + pluriel(p.appareils, 'appareil', 'appareils') : 'PIN envoyé', 'neutre', 128, 'Accès envoyé le ' + SF.fD(p.accesEnvoye));
    const taches = p.taches || [];
    const lignes = taches.slice(0, TACHES_VUES).map(x => {
      const dans = x.date ? ecart(auj, x.date) : null;
      return `<div class="sf-cd-t"><button type="button" class="sf-chk" data-a="cocher" data-id="${+x.id}" data-t="${esc(x.titre)}" title="Marquer comme fait" aria-label="Marquer « ${esc(x.titre)} » comme fait"${S.cochant === x.id ? ' disabled' : ''}></button>`
        + `<span class="sf-c" style="width:78px"><span class="sf-cd-bd sf-cd-bd--${x.retard ? 'ko' : 'neutre'}">${x.retard ? 'en retard' : dans === 0 ? 'aujourd’hui' : 'dans ' + dans + ' j'}</span></span>`
        + `<span class="sf-c sf-mut" style="width:44px">${esc(jm(x.date))}</span>`
        + `<span class="sf-c--reste sf-cd-tt" title="${esc(x.titre)}">${esc(x.titre)}</span>`
        + `<span class="sf-c" style="width:96px"><span class="sf-cd-bd sf-cd-bd--neutre">${esc(RESP[x.resp] || '')}</span></span></div>`;
    }).join('');
    return `<section class="card sf-cd-carte" data-q="${esc(plat(p.prospect + ' ' + p.nom))}">`
      + `<div class="sf-cd-ct"><span class="sf-cd-av" aria-hidden="true">${esc(initiales(p.prospect))}</span>`
      + `<span class="sf-cd-ct-x">${nom}<small class="sf-mut">${esc(p.nom)}${p.ouverture ? ' · ouverture le ' + esc(SF.fD(p.ouverture)) : ' · date d’ouverture à poser'}</small></span>`
      + st(j === null ? 'à dater' : j < 0 ? 'ouvert' : j === 0 ? 'J0' : 'J-' + j, j === null ? 'or' : j < 0 ? 'ok' : 'neutre', 70)
      + `<span class="sf-c sf-cd-av2" style="width:170px" title="${+p.faits} points faits sur ${+p.total}"><span class="sf-petit">${+p.faits} / ${+p.total} faits · ${pct} %</span><span class="sf-cd-barre"><i style="width:${pct}%"></i></span></span>`
      + st(p.retard + ' en retard', p.retard ? 'ko' : 'neutre', 92) + st(p.adater + ' à dater', p.adater ? 'or' : 'neutre', 80) + app
      + '</div>'
      + `<div class="sf-cd-taches"><div class="sf-cd-h">Tâches à faire<a class="linklike sf-cd-ouvrir" href="#taches?id=${+p.id}">Countdown ›</a></div>`
      + (lignes || `<div class="sf-petit sf-mut sf-cd-rien">${p.ouverture ? 'Rien dans les 14 prochains jours.' : 'Les tâches se datent dès que l’ouverture est posée.'}</div>`)
      + (taches.length > TACHES_VUES ? `<a class="linklike sf-cd-plus" href="#taches?id=${+p.id}">+ ${taches.length - TACHES_VUES} ${taches.length - TACHES_VUES > 1 ? 'autres' : 'autre'} dans le countdown ›</a>` : '')
      + '</div></section>';
  }
  function cocher(b) {
    const id = +b.dataset.id;
    S.cochant = id;
    b.disabled = true;
    SF.api('PUT', '/countdown/points/' + id, { statut: 'done' }).then(() => {
      SF.toast(`« ${b.dataset.t} » marqué fait.`);
      S.cochant = null;
      return relire({ liste: true });
    }, e => { S.cochant = null; if (b.isConnected) b.disabled = false; SF.toast('Non enregistré : ' + dire(e), true); });
  }
  function chercher(q) {
    const n = plat(q.trim());
    let vus = 0;
    document.querySelectorAll('#sf-cd-cartes .sf-cd-carte').forEach(c => { const ok = !n || c.dataset.q.includes(n); c.hidden = !ok; if (ok) vus++; });
    const rien = $('sf-cd-rien');
    if (rien) rien.hidden = vus > 0;
    const k = $('sf-cd-kpis');
    if (k) k.innerHTML = kpis(enCours(q));
  }

  /* --- l'éditeur d'un countdown (et du modèle) ------------------------------------------------------------------- */
  function chiffres() {
    const auj = aujIso();
    const o = { total: 0, done: 0, late: 0, undated: 0, avenir: 0 };
    pts().forEach(x => {
      const e = etatDe(x, auj);
      if (e === 'na') return;
      o.total++;
      if (e === 'done') o.done++; else if (e === 'late') o.late++; else if (e === 'undated') o.undated++; else o.avenir++;
    });
    return o;
  }
  function garde(x, auj) {
    const e = etatDe(x, auj);
    const f = V.filtre;
    return f === 'tous' || (f === 'avenir' && (e === 'todo' || e === 'doing')) || (f === 'retard' && e === 'late') || (f === 'dater' && e === 'undated') || (f === 'faits' && e === 'done');
  }
  function selectResp(x) {
    const p = S.p.projet;
    const val = `${x.resp}|${x.resp === 'franchise' ? '' : x.respNom || ''}`;
    const opt = (v, l, t) => `<option value="${esc(v)}"${v === val ? ' selected' : ''}${t ? ` title="${esc(t)}"` : ''}>${esc(l)}</option>`;
    const eq = (S.equipe || []).filter(n => n !== p.consultant);
    const groupes = ['atelier', 'ensemble'].map(r => `<optgroup label="${esc(RESP[r])}">${opt(r + '|', RESP[r], 'Le consultant du dossier')}`
      + eq.map(n => opt(`${r}|${n}`, `${RESP[r]} · ${n}`)).join('')
      + (x.resp === r && x.respNom && !eq.includes(x.respNom) ? opt(`${r}|${x.respNom}`, `${RESP[r]} · ${x.respNom}`) : '') + '</optgroup>').join('');
    const titre = x.resp !== 'franchise' && !x.respNom && p.consultant ? ` title="${esc('Consultant du dossier : ' + p.consultant)}"` : '';
    return `<select class="sf-cd-sel" data-c="resp" data-id="${+x.id}" data-f="r:${+x.id}" aria-label="Responsable"${titre}>${opt('franchise|', RESP.franchise)}${groupes}</select>`;
  }
  function lignePoint(x, auj) {
    const ouv = ouvertureDe();
    const e = etatDe(x, auj);
    const [lib, ton] = ETAT[e];
    const nP = piecesDe(x.id).length;
    const tirable = V.ranger === 'ligne';
    let date;
    if (x.type === 'J') date = `<span class="sf-cd-txt" title="Le jalon suit la date d’ouverture">${esc(ouv ? court(ouv) : 'Ouverture')}</span>`;
    else if (x.rec && x.rec.length) date = `<span class="sf-cd-txt" title="${esc(x.rec.map(court).join(' · '))}">${x.rec.length} × · ${esc(court(x.rec[0]))}…</span>`;
    else {
      // Écrite en quittant le champ, sur Entrée, ou une fois complète (dateEcrire) — jamais à chaque frappe.
      date = `<input type="date" class="sf-cd-in sf-cd-date-in" value="${esc(x.date || '')}" data-dt="date" data-id="${+x.id}" data-f="d:${+x.id}" aria-label="Date"`
        + (x.manuelle ? ' title="Date saisie"' : x.jAvant != null ? ` title="${-x.jAvant} jours avant l’ouverture (modèle)"` : '') + '>';
    }
    if (x.manuelle && x.jAvant != null && x.type !== 'J') date += `<button type="button" class="sf-cd-mini" data-a="auto" data-id="${+x.id}" title="Revenir à la date du modèle" aria-label="Revenir à la date du modèle">↺</button>`;
    const titreSt = e === 'late' ? 'Date passée, point pas fait' : e === 'undated' ? 'Aucune date' : x.faitPar ? `Fait par ${x.faitPar} le ${SF.fD(x.faitLe)}` : '';
    const statut = `<select class="sf-cd-stat sf-cd-stat--${ton}" data-c="statut" data-id="${+x.id}" data-f="s:${+x.id}" aria-label="Statut"${titreSt ? ` title="${esc(titreSt)}"` : ''}>`
      + [['todo', e === 'late' || e === 'undated' ? lib : 'À faire'], ['doing', 'En cours'], ['done', 'Fait'], ['na', 'Pas nécessaire']]
        .map(([v, l]) => `<option value="${v}"${x.statut === v ? ' selected' : ''}>${esc(l)}</option>`).join('') + '</select>';
    return `<div class="sf-cd-l${DET && DET.id === x.id ? ' is-sel' : ''}" data-pt="${+x.id}" data-l="${esc(x.ligne)}">`
      + `<span class="sf-c sf-cd-n" style="width:40px">${tirable ? POIGNEE : ''}${+x.n}</span>`
      + `<span class="sf-c--reste sf-cd-pt"><input type="text" class="sf-cd-in" value="${esc(x.titre)}" placeholder="Nouveau point" maxlength="190" data-c="titre" data-id="${+x.id}" data-f="t:${+x.id}" aria-label="Point"></span>`
      + `<span class="sf-c" style="width:112px"><select class="sf-cd-sel" data-c="type" data-id="${+x.id}" data-f="y:${+x.id}" aria-label="Type">${Object.keys(TYPES).map(t => `<option value="${t}"${x.type === t ? ' selected' : ''}>${TYPES[t]}</option>`).join('')}</select></span>`
      + `<span class="sf-c sf-cd-date" style="width:140px">${date}</span>`
      + `<span class="sf-c sf-cd-jl" style="width:52px">${x.rec && x.rec.length ? '×' + x.rec.length : esc(jLabel(x.type === 'J' ? ouv : x.date, ouv))}</span>`
      + `<span class="sf-c" style="width:150px">${selectResp(x)}</span>`
      + `<span class="sf-c" style="width:92px">${statut}</span>`
      + `<span class="sf-c sf-cd-nb${nP ? '' : ' sf-cd-nb--0'}" style="width:40px">${nP || '—'}</span>`
      + actions(x) + '</div>';
  }
  function ligneModele(x) {
    const nP = piecesDe(x.id).length;
    let j;
    if (x.type === 'J') j = '<span class="sf-cd-txt">Ouverture</span>';
    else if (x.recJ && x.recJ.length) j = `<span class="sf-cd-txt" title="${esc(x.recJ.map(v => 'J' + v).join(' · '))}">${x.recJ.length} × · J${+x.recJ[0]}…</span>`;
    else j = `<span class="sf-cd-txt">J-</span><input type="number" class="sf-cd-in sf-cd-javant" min="0" max="730" value="${x.jAvant == null ? '' : -x.jAvant}" placeholder="à dater" data-c="javant" data-id="${+x.id}" data-f="j:${+x.id}" aria-label="Jours avant l’ouverture">`;
    const opt = (v, l, on) => `<option value="${v}"${on ? ' selected' : ''}>${esc(l)}</option>`;
    return `<div class="sf-cd-l${DET && DET.id === x.id ? ' is-sel' : ''}" data-pt="${+x.id}" data-l="${esc(x.ligne)}">`
      + `<span class="sf-c sf-cd-n" style="width:40px">${POIGNEE}${+x.n}</span>`
      + `<span class="sf-c--reste sf-cd-pt"><input type="text" class="sf-cd-in" value="${esc(x.titre)}" placeholder="Nouveau point" maxlength="190" data-c="titre" data-id="${+x.id}" data-f="t:${+x.id}" aria-label="Point"></span>`
      + `<span class="sf-c" style="width:112px"><select class="sf-cd-sel" data-c="type" data-id="${+x.id}" data-f="y:${+x.id}" aria-label="Type">${Object.keys(TYPES).map(t => opt(t, TYPES[t], x.type === t)).join('')}</select></span>`
      + `<span class="sf-c sf-cd-date" style="width:140px">${j}</span>`
      + `<span class="sf-c" style="width:150px"><select class="sf-cd-sel" data-c="resp" data-id="${+x.id}" data-f="r:${+x.id}" aria-label="Responsable">${Object.keys(RESP).map(r => opt(r, RESP[r], x.resp === r)).join('')}</select></span>`
      + `<span class="sf-c sf-cd-nb${nP ? '' : ' sf-cd-nb--0'}" style="width:40px">${nP || '—'}</span>`
      + actions(x) + '</div>';
  }
  const actions = x => `<span class="sf-c sf-cd-act" style="width:60px">`
    + `<button type="button" class="btn btn--icon" data-a="detail" data-id="${+x.id}" title="Détail : description, sous-tâches, liens, annexes" aria-label="Détail de « ${esc(x.titre || 'Nouveau point')} »">›</button>`
    + `<button type="button" class="btn btn--icon btn--ghost" data-a="retirer" data-id="${+x.id}" title="${S.mode === 'modele' ? 'Retirer du modèle' : 'Retirer le point'}" aria-label="Retirer « ${esc(x.titre || 'Nouveau point')} »">✕</button></span>`;
  const badgeLigne = l => `<span class="sf-cd-lb"><i class="sf-cd-dot sf-cd-dot--${esc(l)}"></i>${esc(NOM_LIGNE[l] || l)}</span>`;
  function teteLigne(lg, tous, ouvert) {
    const faits = tous.filter(x => x.statut === 'done').length;
    const pct = Math.round(100 * faits / Math.max(1, tous.length));
    return `<div class="sf-cd-g"><button type="button" class="sf-cd-gb" data-a="plier" data-l="${lg}" aria-expanded="${ouvert}"><span class="sf-cd-chev${ouvert ? ' is-on' : ''}">›</span>${badgeLigne(lg)}</button>`
      + (S.mode === 'modele' ? `<span class="sf-petit sf-mut">${pluriel(tous.length, 'point', 'points')}</span>`
        : `<span class="sf-c sf-petit sf-mut" style="width:92px">${faits} / ${tous.length} faits</span><span class="sf-cd-barre sf-cd-barre--g"><i style="width:${pct}%"></i></span>`)
      + `<span class="sf-d-esp"></span><button type="button" class="btn btn--sm" data-a="ajouter" data-l="${lg}">＋ Point</button></div>`;
  }
  function corps() {
    const auj = aujIso();
    const l = pts();
    if (S.mode === 'modele') {
      return LIGNES.map(lg => { const de = l.filter(x => x.ligne === lg); return teteLigne(lg, de, V.ouverts[lg]) + (V.ouverts[lg] ? de.map(ligneModele).join('') : ''); }).join('');
    }
    const ouv = ouvertureDe();
    if (V.ranger === 'date') {
      const cle = x => (x.type === 'J' ? ouv : datesDe(x)[0]) || '9999';
      const tries = l.filter(x => garde(x, auj)).sort((a, b) => (cle(a) < cle(b) ? -1 : cle(a) > cle(b) ? 1 : a.n - b.n));
      let mois = '';
      const h = tries.map(x => {
        const d = (x.type === 'J' ? ouv : datesDe(x)[0]) || '';
        const k = d ? d.slice(0, 7) : 'x';
        let sep = '';
        if (k !== mois) {
          mois = k;
          sep = `<div class="sf-cd-mois">${esc(d ? new Date(d.slice(0, 10) + 'T12:00:00').toLocaleDateString('fr-BE', { month: 'long', year: 'numeric' }) : 'À dater')}</div>`;
        }
        return sep + lignePoint(x, auj);
      }).join('');
      return h || '<div class="vide">Aucun point.</div>';
    }
    const h = LIGNES.map(lg => {
      const tous = l.filter(x => x.ligne === lg);
      const vus = tous.filter(x => garde(x, auj));
      if (V.filtre !== 'tous' && !vus.length) return '';
      const ouvert = V.filtre !== 'tous' || V.ouverts[lg];
      return teteLigne(lg, tous, ouvert) + (ouvert ? vus.map(x => lignePoint(x, auj)).join('') : '');
    }).join('');
    return h || '<div class="vide">Aucun point.</div>';
  }
  function entetesColonnes() {
    const c = (w, l, t) => `<span class="sf-c" style="width:${w}px"${t ? ` title="${esc(t)}"` : ''}>${l}</span>`;
    return '<div class="sf-cd-tete">' + c(40, 'N°') + '<span class="sf-c--reste">Point</span>' + c(112, 'Type')
      + c(140, S.mode === 'modele' ? 'Jours avant' : 'Date')
      + (S.mode === 'modele' ? '' : c(52, 'J-', 'Jours avant l’ouverture'))
      + c(150, 'Responsable') + (S.mode === 'modele' ? '' : c(92, 'Statut'))
      + c(40, ICO_CLIP, 'Annexes') + c(60, '') + '</div>';
  }
  /** Le tableau des points (rendu de nouveau après un geste, le champ en cours gardé). */
  function majCorps() {
    const el = $('sf-cd-corps');
    if (!el) return;
    if (enSaisie(el)) { ATTENTE.main = true; return; }
    const actif = document.activeElement && document.activeElement.dataset ? document.activeElement.dataset.f : null;
    el.innerHTML = corps();
    if (actif) { const x = el.querySelector(`[data-f="${CSS.escape(actif)}"]`); if (x) x.focus(); }
  }

  function vueProjet() {
    if (!S.p) return `<div class="sf-cd-sous sf-petit"><a class="linklike sf-cd-retour" href="#taches">‹ Tous les countdowns</a></div><div class="card"><p class="error">${esc(S.pErr || 'Countdown illisible.')}</p></div>`;
    const p = S.p;
    const pr = p.projet;
    const ouv = pr.ouverture;
    const c = chiffres();
    const prochain = prochainPoint();
    const d = dossierDe(pr.prospect);
    const acces = p.acces || [];
    const sous = [d ? `<a class="sf-cd-lien" href="#dossier?id=${+d.id}">${esc(pr.prospect)} ›</a>` : esc(pr.prospect)];
    if (pr.consultant) sous.push('suivi par ' + esc(pr.consultant));
    if (acces.length) sous.push('app sur ' + esc(pluriel(acces.length, 'appareil', 'appareils')) + (p.push ? ' · rappels activés' : ''));
    return `<div class="sf-cd-sous sf-petit sf-mut"><a class="linklike sf-cd-retour" href="#taches">‹ Tous les countdowns</a>${sous.join(' · ')}<button type="button" class="linklike" data-a="renommer">✎ Renommer</button></div>`
      + '<section class="card sf-cd-res">'
      + `<div class="sf-cd-r"><div class="sf-cd-rl">Ouverture</div><div class="sf-cd-rv"><input type="date" class="sf-cd-ouv${ouv ? '' : ' is-vide'}" value="${esc(ouv || '')}" data-dt="ouverture" data-f="ouv" aria-label="Date d’ouverture">`
      + `${ouvJ()}</div></div>${resume(c, prochain)}</section>`
      + `<div id="sf-cd-alw">${alerteOuv()}</div>${filtres(c)}`
      + `<section class="card sf-cd-tab"><div class="sf-cd-defile">${entetesColonnes()}<div id="sf-cd-corps">${corps()}</div></div></section>`
      + `<div id="sf-cd-actw">${activite()}</div>`;
  }
  /** Le prochain point à faire (date, point) ; undefined s'il n'y en a pas. */
  function prochainPoint() {
    const auj = aujIso();
    return pts().filter(x => { const e = etatDe(x, auj); return e !== 'done' && e !== 'na'; })
      .map(x => ({ x, d: datesDe(x).find(d => d >= auj) })).filter(y => y.d).sort((a, b) => (a.d < b.d ? -1 : 1))[0];
  }
  const ouvJ = () => { const o = ouvertureDe(); return `<span class="sf-cd-j sf-cd-j--acc" id="sf-cd-ouvj">${esc(o ? jLabel(aujIso(), o) : '?')}</span>`; };
  const alerteOuv = () => (ouvertureDe() ? '' : '<div class="tag-warn sf-cd-al">Date d’ouverture à poser : les dates des points en découlent.</div>');
  /** Les cases du résumé après l'ouverture (display: contents : elles restent des cases de la carte). */
  function resume(c, prochain) {
    const pct = Math.round(100 * c.done / Math.max(1, c.total));
    const cell = (l, html, cls) => `<div class="sf-cd-r${cls ? ' ' + cls : ''}"><div class="sf-cd-rl">${esc(l)}</div>${html}</div>`;
    return '<div class="sf-cd-res2" id="sf-cd-res2">'
      + cell('Avancement', `<div class="sf-cd-rv"><span class="sf-cd-barre sf-cd-barre--r"><i style="width:${pct}%"></i></span><span class="sf-cd-rn">${c.done} / ${c.total}</span></div>`)
      + cell('En retard', `<div class="sf-cd-rk${c.late ? ' sf-cd-rk--ko' : ''}">${c.late}</div>`)
      + cell('À dater', `<div class="sf-cd-rk${c.undated ? ' sf-cd-rk--or' : ''}">${c.undated}</div>`)
      + cell('Prochain point', `<div class="sf-cd-rp" title="${prochain ? esc(prochain.x.titre) : ''}">${prochain ? esc(court(prochain.d) + ' · ' + prochain.x.titre) : '—'}</div>`, 'sf-cd-r--reste')
      + '</div>';
  }
  function filtres(c) {
    return '<div class="sf-cd-fil" id="sf-cd-fil">'
      + FILTRES.map(([k, l]) => {
        const n = { tous: c.total, avenir: c.avenir, retard: c.late, dater: c.undated, faits: c.done }[k];
        return `<button type="button" class="filter${V.filtre === k ? ' is-on' : ''}" data-a="filtre" data-k="${k}" aria-pressed="${V.filtre === k}">${esc(l)} <span class="sf-seg-n">${n}</span></button>`;
      }).join('')
      + '<span class="sf-d-esp"></span><span class="sf-petit sf-mut">Ranger par</span>'
      + `<div class="seg">${[['ligne', 'Ligne'], ['date', 'Date']].map(([k, l]) => `<button type="button" class="${V.ranger === k ? 'is-on' : ''}" data-a="ranger" data-k="${k}" aria-pressed="${V.ranger === k}">${l}</button>`).join('')}</div></div>`;
  }
  /** L'ouverture vient de changer pendant que son champ a le focus : tout ce qui en découle, sauf le champ lui-même. */
  function majAutourOuverture() {
    const c = chiffres();
    const champ = document.querySelector('[data-f="ouv"]');
    if (champ) champ.classList.toggle('is-vide', !ouvertureDe());
    const remplacer = (id, html) => { const el = $(id); if (el) el.outerHTML = html; };
    remplacer('sf-cd-ouvj', ouvJ());
    remplacer('sf-cd-res2', resume(c, prochainPoint()));
    remplacer('sf-cd-fil', filtres(c));
    const a = $('sf-cd-alw'); if (a) a.innerHTML = alerteOuv();
    const ac = $('sf-cd-actw'); if (ac) ac.innerHTML = activite();
    majCorps();
  }
  function activite() {
    const ev = (S.p && S.p.events) || [];
    if (!ev.length) return '';
    return `<details class="sf-cd-actv"><summary>Activité · ${ev.length}</summary><div class="card sf-cd-actv-l">`
      + ev.map(e => `<div class="sf-cd-ev"><span class="sf-mut" style="width:120px">${esc(SF.fDc(e.le))} ${esc(String(e.le).slice(11, 16))}</span>`
        + `<span class="sf-cd-ev-q" style="width:150px">${esc(String(e.qui).split(' · ')[0])}</span><span class="sf-cd-ev-x">${esc(e.quoi)}</span></div>`).join('')
      + '</div></details>';
  }
  function vueModele() {
    if (!S.modele) return `<div class="card"><p class="error">${esc(S.pErr || 'Modèle illisible.')}</p></div>`;
    return `<div class="sf-cd-sous sf-petit sf-mut"><a class="linklike sf-cd-retour" href="#taches">‹ Tous les countdowns</a><span title="Les countdowns déjà créés ne changent pas : le modèle sert aux prochains contrats signés">${pluriel(S.modele.points.length, 'point', 'points')} · dates en jours avant l’ouverture</span></div>`
      + `<section class="card sf-cd-tab"><div class="sf-cd-defile sf-cd-defile--m">${entetesColonnes()}<div id="sf-cd-corps">${corps()}</div></div></section>`;
  }

  function entete() {
    if (S.mode === 'taches') {
      SF.entete('Ouvertures', 'Countdown et tâches', '<input type="search" class="sf-recherche" id="sf-cd-q" placeholder="Rechercher…" title="Un franchisé, un lieu" aria-label="Rechercher un franchisé, un lieu">');
    } else if (S.mode === 'modele') {
      SF.entete('Countdown et tâches', 'Modèle par défaut', '');
    } else if (S.p) {
      const pr = S.p.projet;
      SF.entete('Countdown et tâches', pr.nom,
        `<button type="button" class="btn" data-a="acces" title="Code PIN de l’application du franchisé : l’envoyer, le changer, voir les appareils"><span class="sf-mut">PIN</span> <span class="sf-pin">${esc(pinLu(S.p.pin))}</span></button>`
        + '<button type="button" class="btn btn--primary" data-a="acces" title="E-mail et SMS au franchisé : l’adresse de l’application et son code PIN">Envoyer l’accès</button>'
        + (pr.archive ? '<button type="button" class="btn" data-a="archiver" data-v="0">Désarchiver</button>'
          : '<button type="button" class="btn" data-a="archiver" data-v="1" title="La boutique est ouverte : le countdown quitte la liste active">Archiver</button>'));
    } else {
      SF.entete('Countdown et tâches', 'Countdown', '');
    }
  }
  function main() { return S.mode === 'taches' ? vueTaches() : S.mode === 'modele' ? vueModele() : vueProjet(); }
  function majMain() {
    const el = $('sf-cd-main');
    if (!el) return;
    if (enSaisie(el)) {
      if (S.mode === 'projet' && S.p && document.activeElement.dataset.dt === 'ouverture') { entete(); majAutourOuverture(); return; }
      ATTENTE.main = true;
      return;
    }
    ATTENTE.main = false;
    if (S.mode !== 'taches') entete();   // la vue des tâches garde sa recherche (et ce qu'on y tape)
    const actif = document.activeElement && document.activeElement.dataset ? document.activeElement.dataset.f : null;
    el.innerHTML = main();
    if (actif) { const x = el.querySelector(`[data-f="${CSS.escape(actif)}"]`); if (x) x.focus(); }
    if ($('sf-cd-q')) chercher($('sf-cd-q').value);
  }
  function brancherRecherche(q) {
    const champ = $('sf-cd-q');
    if (!champ) return;
    champ.value = q || '';
    champ.addEventListener('input', () => chercher(champ.value));
    chercher(champ.value);
  }
  function rendre() {
    entete();
    $('page').innerHTML = `<div class="sf-cd${S.mode === 'taches' ? '' : ' sf-cd--ed'}"><aside class="card sf-cd-liste" id="sf-cd-liste" aria-label="Countdowns">${liste()}</aside><section class="sf-cd-main" id="sf-cd-main">${main()}</section></div>`;
    brancherRecherche('');
  }

  /* --- les gestes de l'éditeur ------------------------------------------------------------------------------------ */
  const point = id => pts().find(x => x.id === id);
  /** Modifier un point : à l'écran d'abord, puis au serveur ; relu si le serveur recalcule (type, date du modèle) ou refuse. */
  function majPoint(id, b, relireApres) {
    const x = point(id);
    if (x) Object.assign(x, b);
    const modele = S.mode === 'modele';
    const st = S;
    return SF.api('PUT', (modele ? '/countdown/modele/' : '/countdown/points/') + id, b).then(() => {
      if (st !== S) return;
      // Le serveur recalcule (type, date, statut : qui l'a fait) : le point est relu ; la liste aussi quand ses chiffres bougent.
      if (relireApres || 'statut' in b || 'date' in b || 'type' in b) return relire({ point: true, liste: !modele && ('statut' in b || 'date' in b) });
      return null;
    }, e => {
      if (st !== S) return;
      SF.toast('Non enregistré : ' + dire(e), true);
      return relire({ point: true });
    });
  }
  function surChamp(el) {
    const id = +el.dataset.id;
    const v = el.value;
    const c = el.dataset.c;
    if (c === 'titre') { const x = point(id); if (x && v !== x.titre) majPoint(id, { titre: v }); return; }
    if (c === 'type') { majPoint(id, { type: v }); majCorps(); return; }
    if (c === 'statut') { majPoint(id, { statut: v }); majMain(); return; }
    if (c === 'resp') {
      if (S.mode === 'modele') { majPoint(id, { resp: v }); return; }
      const [r, n] = v.split('|');
      majPoint(id, { resp: r, respNom: n || '' }); return;
    }
    if (c === 'javant') {
      const t = v.trim();
      const j = t === '' ? null : -Math.abs(parseInt(t, 10) || 0);
      const x = point(id);
      if (x && j !== x.jAvant) majPoint(id, { jAvant: j });
    }
  }
  function auto(b) { majPoint(+b.dataset.id, { date: '', auto: true }, true); }
  function ouverture(v) {
    const st = S;
    st.p.projet.ouverture = v || null;
    SF.api('PUT', '/countdown/projets/' + st.id, { ouverture: v || null }).then(r => {
      if (st !== S) return;
      S.p = r;
      majMain();
      return relire({ liste: true });
    }, e => { SF.toast(dire(e), true); if (st === S) relire({ point: true }); });
  }
  /** La date d'un point, écrite : la ligne change sur place (J-, « ↺ », statut), le reste suit à la relecture. */
  function datePoint(id, v) {
    const x = point(id);
    if (!x) return;
    x.manuelle = true;
    x.rec = null;
    x.date = v || null;
    majLigneSurPlace(id);
    majPoint(id, { date: v });
  }
  function majLigneSurPlace(id) {
    const row = document.querySelector(`.sf-cd-l[data-pt="${id}"]`);
    const x = point(id);
    if (!row || !x) return;
    const t = document.createElement('div');
    t.innerHTML = lignePoint(x, aujIso());
    const n = t.firstElementChild;
    ['.sf-cd-jl', '.sf-cd-stat'].forEach(sel => { const a = row.querySelector(sel); const b = n.querySelector(sel); if (a && b && a !== document.activeElement) a.replaceWith(b); });
    const ra = row.querySelector('[data-a="auto"]');
    const rb = n.querySelector('[data-a="auto"]');
    if (ra && !rb) ra.remove();
    else if (!ra && rb) row.querySelector('.sf-cd-date').appendChild(rb);
  }

  /* --- les champs date : écrits en quittant le champ, sur Entrée, ou une fois la date complète (pas à chaque frappe) --- */
  // Chrome rend une date valide à chaque segment tapé (« 0002-01-15 » avant « 2027 ») : une année avant 1900 n'est pas
  // une date complète ; une saisie entamée (badInput) non plus. Une date complète attend 1,2 s sans frappe.
  const dateValeur = el => {
    if (el.validity && el.validity.badInput) return null;
    const v = el.value;
    return v === '' || (/^\d{4}-\d{2}-\d{2}$/.test(v) && +v.slice(0, 4) >= 1900) ? v : null;
  };
  const dateStockee = el => (el.dataset.dt === 'ouverture' ? ouvertureDe() || '' : (point(+el.dataset.id) || {}).date || '');
  function dateEcrire(el) {
    clearTimeout(el.sfMinuterie);
    el.sfMinuterie = null;
    if (!S || !el.isConnected) return;
    const v = dateValeur(el);
    if (v === null || v === dateStockee(el)) return;
    if (el.dataset.dt === 'ouverture') ouverture(v); else datePoint(+el.dataset.id, v);
  }
  const estDate = el => !!(el && el.matches && el.matches('.sf-cd [data-dt]'));
  document.addEventListener('input', e => {
    const el = e.target;
    if (!estDate(el)) return;
    clearTimeout(el.sfMinuterie);
    el.sfMinuterie = dateValeur(el) === null || dateValeur(el) === '' ? null : setTimeout(() => dateEcrire(el), 1200);
  });
  document.addEventListener('keydown', e => { if (e.key === 'Enter' && estDate(e.target)) { e.preventDefault(); dateEcrire(e.target); } });

  /* --- les saisies en cours : jamais reconstruites ---------------------------------------------------------------- */
  // Un champ de texte, de nombre ou de date qui a le focus n'est jamais redessiné sous les doigts : la vue (ou le détail)
  // attend qu'on le quitte (ATTENTE), puis se redessine avec ce que les relectures ont apporté.
  const SAISIE = 'input:not([type=checkbox]):not([type=file]):not([type=button]), textarea';
  const ATTENTE = { main: false, det: false };
  function enSaisie(zone) {
    const a = document.activeElement;
    return !!(a && zone && zone.contains(a) && a.matches(SAISIE));
  }
  document.addEventListener('focusout', e => {
    if (estDate(e.target)) dateEcrire(e.target);
    setTimeout(() => {
      if (!S) return;
      if (ATTENTE.main && !enSaisie($('sf-cd-main'))) majMain();
      // Le détail n'a que des champs de texte, gardés avec leur curseur : il se redessine dès qu'on passe d'un champ à l'autre.
      if (ATTENTE.det && DET) dessinerDetail(true);
    }, 0);
  });
  function ajouter(b) {
    const lg = b.dataset.l;
    V.filtre = 'tous'; V.ranger = 'ligne'; V.ouverts[lg] = true;
    b.disabled = true;
    const st = S;
    const focus = id => { const el = document.querySelector(`[data-f="t:${id}"]`); if (el) el.focus(); };
    if (S.mode === 'modele') {
      SF.api('POST', '/countdown/modele', { ligne: lg }).then(r => relire({ liste: true, point: true }).then(() => focus(r.id)), e => { if (b.isConnected) b.disabled = false; SF.toast(dire(e), true); });
      return;
    }
    SF.api('POST', `/countdown/projets/${S.id}/points`, { ligne: lg }).then(r => {
      if (st !== S) return;
      S.p = r;
      majMain();
      focus(r.id);
      relire({ liste: true });
    }, e => { if (b.isConnected) b.disabled = false; SF.toast(dire(e), true); });
  }
  function retirer(b) {
    const id = +b.dataset.id;
    const x = point(id);
    const modele = S.mode === 'modele';
    SF.confirmer(`Retirer « ${(x && x.titre) || 'ce point'} »${modele ? ' du modèle (les countdowns déjà créés ne changent pas)' : ''} ?`, { ok: 'Retirer', danger: true }).then(oui => {
      if (!oui) return;
      SF.api('DELETE', (modele ? '/countdown/modele/' : '/countdown/points/') + id).then(() => {
        if (DET && DET.id === id) DET.f.fermer();
        return relire({ liste: true, point: true });
      }, e => SF.toast(dire(e), true));
    });
  }
  function plier(b) { const lg = b.dataset.l; V.ouverts[lg] = !V.ouverts[lg]; majCorps(); }
  function filtre(b) { V.filtre = b.dataset.k; majMain(); }
  function ranger(b) { V.ranger = b.dataset.k; majMain(); }
  function archiver(b) {
    const st = S;
    b.disabled = true;
    SF.api('PUT', '/countdown/projets/' + S.id, { archive: b.dataset.v === '1' }).then(r => {
      if (st !== S) return;
      S.p = r;
      return relire({ liste: true });
    }, e => { if (b.isConnected) b.disabled = false; SF.toast(dire(e), true); });
  }
  function renommer() {
    const pr = S.p.projet;
    SF.modale({
      titre: 'Nom du countdown',
      corps: `<label class="sf-d-champ" for="sf-cd-nom"><span>Nom affiché (l’application du franchisé le montre)</span><input type="text" id="sf-cd-nom" maxlength="190" value="${esc(pr.nom)}"></label>`,
      actions: [{ txt: 'Annuler', a: 'fermer' }, { txt: 'Enregistrer', primaire: true, a: f => {
        const v = f.el.querySelector('#sf-cd-nom').value.trim();
        if (!v) { SF.toast('Le nom est vide.', true); return; }
        if (v === pr.nom) { f.fermer(); return; }
        const st = S;
        return SF.api('PUT', '/countdown/projets/' + S.id, { nom: v }).then(r => {
          f.fermer();
          if (st !== S) return;
          S.p = r;
          return relire({ liste: true });
        }, e => { throw new Error(dire(e)); });
      } }],
    });
  }
  function creer(b) {
    const nom = b.dataset.nom;
    b.disabled = true;
    SF.api('POST', '/countdown/projets', { prospect: nom }).then(r => {
      SF.toast(`Countdown de ${nom} créé depuis le modèle — posez la date d’ouverture.`);
      SF.aller('taches?id=' + (+r.id));
    }, e => { if (b.isConnected) b.disabled = false; SF.toast('Countdown non créé : ' + dire(e), true); });
  }

  /* --- glisser pour réordonner (dans une ligne) --------------------------------------------------------------------- */
  // Le point se saisit par sa poignée (⋮⋮) : la ligne n'est « draggable » que le temps du geste (les champs restent des champs).
  document.addEventListener('mousedown', e => {
    const poi = e.target.closest && e.target.closest('.sf-cd .sf-cd-poi');
    if (poi) poi.closest('.sf-cd-l').draggable = true;
  });
  document.addEventListener('mouseup', () => { document.querySelectorAll('.sf-cd-l[draggable="true"]').forEach(x => { x.draggable = false; }); });
  document.addEventListener('dragstart', e => {
    const l = e.target.closest && e.target.closest('.sf-cd-l');
    if (!l || !S || !l.draggable) return;   // un texte sélectionné qu'on glisse ne réordonne rien
    TIRE = +l.dataset.pt;
    l.classList.add('is-tire');
    if (e.dataTransfer) { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', String(TIRE)); }
  });
  document.addEventListener('dragend', e => {
    const l = e.target.closest && e.target.closest('.sf-cd-l');
    TIRE = null;   // un geste abandonné (lâché hors d'une ligne) n'en laisse rien
    if (l) { l.draggable = false; l.classList.remove('is-tire'); }
    document.querySelectorAll('.sf-cd-l.is-cible').forEach(x => x.classList.remove('is-cible'));
  });
  document.addEventListener('dragover', e => {
    const l = TIRE !== null && e.target.closest && e.target.closest('.sf-cd-l');
    if (!l) return;
    const de = point(TIRE);
    if (!de || de.ligne !== l.dataset.l) return;   // dans la même ligne seulement
    e.preventDefault();
    document.querySelectorAll('.sf-cd-l.is-cible').forEach(x => { if (x !== l) x.classList.remove('is-cible'); });
    l.classList.add('is-cible');
  });
  document.addEventListener('drop', e => {
    const l = TIRE !== null && e.target.closest && e.target.closest('.sf-cd-l');
    const de = TIRE;
    TIRE = null;
    if (!l || !S) return;
    e.preventDefault();
    deposer(de, +l.dataset.pt);
  });
  function deposer(de, cible) {
    if (de == null || de === cible) return;
    const l = pts().slice();
    const a = l.findIndex(x => x.id === de);
    const b = l.findIndex(x => x.id === cible);
    if (a < 0 || b < 0 || l[a].ligne !== l[b].ligne) return;
    const [it] = l.splice(a, 1);
    l.splice(b, 0, it);
    if (S.mode === 'modele') S.modele.points = l; else S.p.points = l;
    majCorps();
    const chemin = S.mode === 'modele' ? '/countdown/modele/ordre' : `/countdown/projets/${S.id}/ordre`;
    SF.api('PUT', chemin, { ids: l.map(x => x.id) }).catch(e => { SF.toast('Ordre non enregistré : ' + dire(e), true); relire({ point: true }); });
  }

  /* --- le détail d'un point : description, note, sous-tâches, liens, annexes, journal ------------------------------- */
  let DET = null;   // {id, f (la fenêtre), el}
  function detail(b) {
    const id = +b.dataset.id;
    if (DET) { const meme = DET.id === id; DET.f.fermer(); if (meme) return; }
    const el = document.createElement('div');
    el.className = 'sf-cd-det';
    const f = SF.modale({ corps: el, actions: [{ txt: 'Fermer', a: 'fermer' }], surFermer: () => { DET = null; majCorps(); } });
    DET = { id, f, el, depot: false };
    dessinerDetail();
    el.addEventListener('click', clicDetail);
    el.addEventListener('change', changeDetail);
    el.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.id === 'sf-cd-ns') { e.preventDefault(); ajouterSous(); } });
    el.addEventListener('input', e => { if (e.target.id === 'sf-cd-lu') { const ok = /^https?:\/\//i.test(e.target.value.trim()); el.querySelector('[data-d="lien-plus"]').disabled = !ok; } });
    majCorps();
    const d = el.querySelector('textarea');
    if (d) d.focus();
  }
  /** Le détail : redessiné par une relecture seulement hors saisie (ATTENTE) ; `force` : un geste du détail lui-même. */
  function dessinerDetail(force) {
    if (!DET) return;
    if (!force && enSaisie(DET.el)) { ATTENTE.det = true; return; }
    ATTENTE.det = false;
    const x = point(DET.id);
    if (!x) { DET.f.fermer(); return; }
    const modele = S.mode === 'modele';
    const pieces = piecesDe(DET.id);
    const sous = x.sous || [];
    const liens = x.liens || [];
    const ev = modele ? [] : ((S.p && S.p.events) || []).filter(e => e.point === DET.id).slice(0, 8);
    // Les saisies en cours (description, note, une sous-tâche, un lien) et le champ actif survivent au nouveau rendu.
    const garde = (id, sinon) => { const c = DET.el.querySelector('#' + id); return c ? c.value : sinon; };
    const ns = garde('sf-cd-ns', ''); const ll = garde('sf-cd-ll', ''); const lu = garde('sf-cd-lu', '');
    const desc = garde('sf-cd-desc', x.description || ''); const note = garde('sf-cd-note', x.note || '');
    const ae = document.activeElement && DET.el.contains(document.activeElement) ? document.activeElement : null;
    const actif = ae ? ae.id : '';
    let sel = null;
    try { if (ae && ae.matches(SAISIE)) sel = [ae.selectionStart, ae.selectionEnd]; } catch (e) { sel = null; }
    const h = t => `<div class="sf-cd-h">${t}</div>`;
    DET.el.innerHTML = `<div class="sf-cd-det-t">${badgeLigne(x.ligne)}<div class="sf-cd-det-nom">${esc(x.titre || 'Nouveau point')}</div>`
      + (!modele && x.faitPar ? `<div class="sf-petit sf-d-ok">✓ Fait par ${esc(String(x.faitPar).split(' · ')[0])} le ${esc(SF.fD(x.faitLe))}</div>` : '') + '</div>'
      + `<label class="sf-d-champ" for="sf-cd-desc"><span>Description</span><textarea id="sf-cd-desc" rows="4" data-k="description" placeholder="Ce qu’il faut faire, auprès de qui…" maxlength="4000">${esc(desc)}</textarea></label>`
      + `<label class="sf-d-champ" for="sf-cd-note"><span>Note de l’équipe</span><input type="text" id="sf-cd-note" data-k="note" maxlength="255" placeholder="—" value="${esc(note)}"></label>`
      + h(`Sous-tâches${!modele && sous.length ? `<i>${sous.filter(s => s.ok).length} / ${sous.length}</i>` : ''}`)
      + sous.map((s, i) => `<div class="sf-cs">`
        + (modele ? '' : `<button type="button" class="sf-chk${s.ok ? ' is-on' : ''}" data-d="sous-ok" data-i="${i}" aria-label="${s.ok ? 'Décocher' : 'Cocher'} « ${esc(s.t)} »"${s.ok && s.par ? ` title="${esc(String(s.par).split(' · ')[0] + (s.le ? ' · ' + SF.fD(s.le) : ''))}"` : ''}>${s.ok ? '✓' : ''}</button>`)
        + `<div class="sf-cs-l"><span class="${s.ok ? 'sf-cd-barre-t' : ''}">${esc(s.t)}</span>${s.info ? `<div class="sf-petit sf-mut">${esc(s.info)}</div>` : ''}</div>`
        + `<button type="button" class="sf-cs-x" data-d="sous-x" data-i="${i}" title="Retirer" aria-label="Retirer « ${esc(s.t)} »">✕</button></div>`).join('')
      + `<div class="sf-cd-ajout"><input type="text" id="sf-cd-ns" maxlength="190" placeholder="Nouvelle sous-tâche" aria-label="Nouvelle sous-tâche" value="${esc(ns)}"><button type="button" class="btn btn--sm" data-d="sous-plus" aria-label="Ajouter la sous-tâche">＋</button></div>`
      + h('Liens')
      + liens.map((l, i) => `<div class="sf-cd-lk"><a href="${esc(l.u)}" target="_blank" rel="noopener noreferrer" title="${esc(l.u)}">↗ ${esc(l.l)}</a>`
        + `<button type="button" class="sf-cs-x" data-d="lien-x" data-i="${i}" title="Retirer" aria-label="Retirer le lien « ${esc(l.l)} »">✕</button></div>`).join('')
      + `<div class="sf-cd-ajout sf-cd-ajout--lien"><input type="text" id="sf-cd-ll" maxlength="160" placeholder="Libellé" aria-label="Libellé du lien" value="${esc(ll)}">`
      + `<input type="url" id="sf-cd-lu" maxlength="500" placeholder="https://…" aria-label="Adresse du lien" value="${esc(lu)}">`
      + `<button type="button" class="btn btn--sm" data-d="lien-plus" aria-label="Ajouter le lien"${/^https?:\/\//i.test(lu.trim()) ? '' : ' disabled'}>＋</button></div>`
      + h('Annexes')
      + pieces.map(p => `<div class="sf-cd-pc"><a href="${esc(SF.url('/countdown/pieces/' + p.id))}" target="_blank" rel="noopener" title="Ouvrir">${esc(p.nom)}</a>`
        + `<span class="sf-petit sf-mut sf-cd-pc-t">${esc(taille(p.taille))}</span>`
        + (p.modele && !modele ? '<span class="sf-petit sf-mut sf-cd-pc-b" title="Annexe du modèle : elle se retire dans le modèle">modèle</span>'
          : `<button type="button" class="sf-cs-x sf-cd-pc-b" data-d="piece-x" data-pid="${+p.id}" data-nom="${esc(p.nom)}" title="Retirer l’annexe" aria-label="Retirer « ${esc(p.nom)} »">✕</button>`) + '</div>').join('')
      + '<input type="file" id="sf-cd-fichier" accept=".pdf,.jpg,.jpeg,.png,.webp,.docx,.xlsx,.pptx" hidden>'
      + `<button type="button" class="btn btn--sm sf-cd-joindre" data-d="joindre" title="PDF, photo, Word, Excel ou PowerPoint — 8 Mo au plus"${DET.depot ? ' disabled' : ''}>${DET.depot ? 'Envoi…' : '＋ Joindre une annexe'}</button>`
      + (ev.length ? h('Journal') + ev.map(e => `<div class="sf-petit sf-cd-jr">${esc(SF.fD(e.le))} · ${esc(String(e.qui).split(' · ')[0])} ${esc(e.quoi)}</div>`).join('') : '');
    if (actif) {
      const c = DET.el.querySelector('#' + CSS.escape(actif));
      if (c) { c.focus(); if (sel) { try { c.setSelectionRange(sel[0], sel[1]); } catch (e) { /* champ sans curseur */ } } }
    }
    const fichier = DET.el.querySelector('#sf-cd-fichier');
    fichier.addEventListener('change', () => { const f = fichier.files && fichier.files[0]; fichier.value = ''; if (f) joindre(f); });
  }
  function changeDetail(e) {
    const k = e.target.dataset && e.target.dataset.k;
    if (!k || !DET) return;
    const x = point(DET.id);
    const v = e.target.value;
    if (x && v !== (x[k] || '')) majPoint(DET.id, { [k]: v });
  }
  function enregistrerSous(l) { majPoint(DET.id, { sous: l }); dessinerDetail(true); }
  function ajouterSous() {
    const c = DET.el.querySelector('#sf-cd-ns');
    const t = c.value.trim();
    if (!t) return;
    c.value = '';
    const x = point(DET.id);
    enregistrerSous((x.sous || []).concat([{ t, info: '' }]));
    const n = DET && DET.el.querySelector('#sf-cd-ns');
    if (n) n.focus();
  }
  function clicDetail(e) {
    const b = e.target.closest('[data-d]');
    if (!b || !DET) return;
    const x = point(DET.id);
    const i = +b.dataset.i;
    const quoi = b.dataset.d;
    if (quoi === 'sous-ok') {
      // La coche d'une sous-tâche : le serveur note qui et quand.
      const ok = !(x.sous[i] && x.sous[i].ok);
      b.disabled = true;
      SF.api('PUT', '/countdown/points/' + DET.id, { sousI: i, ok }).then(() => relire({ point: true }), err => { SF.toast('Non enregistré : ' + dire(err), true); relire({ point: true }); });
    } else if (quoi === 'sous-x') enregistrerSous((x.sous || []).filter((s, j) => j !== i));
    else if (quoi === 'sous-plus') ajouterSous();
    else if (quoi === 'lien-x') { majPoint(DET.id, { liens: (x.liens || []).filter((l, j) => j !== i) }); dessinerDetail(true); }
    else if (quoi === 'lien-plus') {
      const l = DET.el.querySelector('#sf-cd-ll'); const u = DET.el.querySelector('#sf-cd-lu');
      const url = u.value.trim();
      if (!/^https?:\/\//i.test(url)) return;
      const lib = l.value.trim() || url;
      l.value = ''; u.value = '';
      majPoint(DET.id, { liens: (x.liens || []).concat([{ l: lib, u: url }]) });
      dessinerDetail(true);
    } else if (quoi === 'joindre') DET.el.querySelector('#sf-cd-fichier').click();
    else if (quoi === 'piece-x') {
      SF.confirmer(`Retirer « ${b.dataset.nom} » ?`, { ok: 'Retirer', danger: true }).then(oui => {
        if (oui) SF.api('DELETE', '/countdown/pieces/' + (+b.dataset.pid)).then(() => relire({ point: true }), err => SF.toast(dire(err), true));
      });
    }
  }
  function joindre(fichier) {
    if (fichier.size > 8 * 1024 * 1024) { SF.toast('Annexe non jointe : 8 Mo au plus.', true); return; }
    const fd = new FormData();
    fd.append('cible', S.mode === 'modele' ? 'modele' : 'point');
    fd.append('cibleId', String(DET.id));
    fd.append('fichier', fichier, fichier.name);
    DET.depot = true;
    dessinerDetail(true);
    const det = DET;
    SF.api('POST', '/countdown/pieces', fd).then(() => { det.depot = false; return relire({ point: true }); },
      e => { det.depot = false; if (DET === det) dessinerDetail(true); SF.toast('Annexe non jointe : ' + dire(e), true); });
  }

  /* --- l'accès de l'application : l'adresse et le PIN, l'envoi, les appareils ------------------------------------------ */
  function copier(t, msg) {
    const repli = () => {
      const z = document.createElement('textarea');
      z.value = t; z.setAttribute('readonly', ''); z.style.position = 'fixed'; z.style.opacity = '0';
      document.body.appendChild(z); z.select();
      let ok = false; try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
      z.remove();
      SF.toast(ok ? msg : 'Copie impossible : ' + t, !ok);
    };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(t).then(() => SF.toast(msg), repli); else repli();
  }
  function acces() {
    const A = { mail: true, sms: true, email: '' };   // ce qui est coché ou saisi (gardé d'un rendu à l'autre)
    let f = null;
    const el = document.createElement('div');
    el.className = 'sf-cd-acc';
    const dessiner = () => {
      const p = S.p;
      const ap = p.acces || [];
      const en = p.envoi || {};
      el.innerHTML = `<div class="sf-cd-acc-b">`
        + `<div class="sf-cd-acc-l"><span class="sf-mut">Adresse</span><span class="sf-cd-acc-u">${esc(p.appUrl || '')}</span><button type="button" class="linklike" data-d="copier-url">Copier</button></div>`
        + `<div class="sf-cd-acc-l"><span class="sf-mut">Code PIN</span><span class="sf-cd-acc-pin">${esc(pinLu(p.pin))}</span><button type="button" class="linklike" data-d="copier-pin">Copier</button>`
        + `<button type="button" class="linklike" data-d="pin"${p.pinLe ? ` title="PIN donné le ${esc(SF.fD(p.pinLe))}"` : ''}>↻ Nouveau PIN</button></div></div>`
        + '<div class="sf-cd-h">Envoyer au franchisé</div>'
        + `<label class="sf-ap-chk sf-cd-acc-c"><input type="checkbox" id="sf-ac-mail"${A.mail ? ' checked' : ''}> Par e-mail</label>`
        + (A.mail ? `<input type="email" id="sf-ac-email" class="sf-cd-acc-e" placeholder="${esc(en.email || 'L’e-mail de sa fiche')}" value="${esc(A.email)}" aria-label="Adresse e-mail">` : '')
        + `<label class="sf-ap-chk sf-cd-acc-c"><input type="checkbox" id="sf-ac-sms"${A.sms ? ' checked' : ''}> Par SMS (mobile de sa fiche${en.tel ? ' : ' + esc(en.tel) : ''})</label>`
        + `<div class="sf-cd-h">Appareils connectés · ${ap.length}</div>`
        + (ap.length ? ap.map(a => `<div class="sf-cd-ap"><span class="sf-cd-ap-n">${esc(a.appareil || 'Navigateur')}</span><span class="sf-mut">vu le ${esc(SF.fD(a.vu))}</span>`
          + `<button type="button" class="linklike sf-cd-ap-x" data-d="deco" data-id="${+a.id}">Déconnecter</button></div>`).join('') : '<div class="sf-petit sf-mut">Aucun.</div>');
      const prim = f && f.el.querySelector('.modal__actions .btn--primary');
      if (prim) prim.disabled = !A.mail && !A.sms;
    };
    el.addEventListener('change', e => {
      if (e.target.id === 'sf-ac-mail') { A.mail = e.target.checked; dessiner(); }
      if (e.target.id === 'sf-ac-sms') { A.sms = e.target.checked; dessiner(); }
    });
    el.addEventListener('input', e => { if (e.target.id === 'sf-ac-email') A.email = e.target.value; });
    el.addEventListener('click', e => {
      const b = e.target.closest('[data-d]');
      if (!b) return;
      const p = S.p;
      if (b.dataset.d === 'copier-url') copier(p.appUrl || '', 'Adresse copiée.');
      else if (b.dataset.d === 'copier-pin') copier(p.pin || '', 'PIN copié.');
      else if (b.dataset.d === 'pin') {
        const nA = (p.acces || []).length;
        const suite = nA === 0 ? '.' : nA === 1 ? ' et l’appareil connecté devra saisir le nouveau.' : ` et les ${nA} appareils connectés devront saisir le nouveau.`;
        SF.confirmer(`Donner un nouveau code PIN à « ${p.projet.nom} » ? L’ancien ne marchera plus${suite}`, { ok: 'Nouveau PIN' }).then(oui => {
          if (!oui) return;
          const st = S;
          SF.api('POST', `/countdown/projets/${p.projet.id}/pin`).then(r => {
            if (st !== S) return;
            S.p = r;
            dessiner(); entete(); majListe();
            SF.toast('Nouveau PIN : ' + pinLu(r.pin));
          }, err => SF.toast(dire(err), true));
        });
      } else if (b.dataset.d === 'deco') {
        SF.confirmer('Déconnecter cet appareil ? Il devra ressaisir le PIN.', { ok: 'Déconnecter', danger: true }).then(oui => {
          if (!oui) return;
          SF.api('DELETE', '/countdown/acces/' + (+b.dataset.id)).then(() => relire({ point: true }).then(dessiner), err => SF.toast(dire(err), true));
        });
      }
    });
    dessiner();
    f = SF.modale({
      titre: 'L’application de ' + S.p.projet.prospect,
      corps: el,
      actions: [{ txt: 'Fermer', a: 'fermer' }, { txt: 'Envoyer l’adresse et le PIN', primaire: true, a: g => {
        if (!A.mail && !A.sms) { SF.toast('Cochez l’e-mail ou le SMS.', true); return; }
        const st = S;
        const corps = { mail: A.mail, sms: A.sms };
        if (A.mail && A.email.trim()) corps.email = A.email.trim();
        return SF.api('POST', `/countdown/projets/${S.p.projet.id}/acces`, corps).then(r => {
          if (st !== S) return;
          S.p = r;
          const bits = [];
          if (r.mail) bits.push(r.mail === 'ok' ? 'e-mail parti' : `e-mail non parti (${r.mail})`);
          if (r.sms) bits.push(r.sms === 'ok' ? 'SMS parti' : `SMS non parti (${r.sms})`);
          if (r.avertissement) bits.push(r.avertissement);
          const ok = (!r.mail || r.mail === 'ok') && (!r.sms || r.sms === 'ok');
          SF.toast('Accès de l’application — ' + (bits.join(' · ') || 'rien envoyé'), !ok);
          relire({ liste: true });
          if (ok) g.fermer(); else dessiner();
        }, e => { throw new Error('Accès non envoyé : ' + dire(e)); });
      } }],
    });
    dessiner();
  }

  /* --- l'écran ------------------------------------------------------------------------------------------------------- */
  SF.vue('taches', params => {
    const id = parseInt(params.get('id') || '', 10);
    const modele = params.get('modele') === '1';
    const st = { mode: modele ? 'modele' : id > 0 ? 'projet' : 'taches', id: id > 0 ? id : null, liste: [], nbModele: 0, dossiers: {}, equipe: [], p: null, pErr: null, modele: null, cochant: null };
    S = st;
    DET = null;
    TIRE = null;
    const g = SF.gen();
    const l = [lireListe(st)];
    if (st.mode === 'projet') {
      l.push(lireProjet(st));
      l.push(SF.api('GET', '/equipe').then(r => { st.equipe = (r.equipe || []).map(m => m.nom).filter(Boolean); }, () => {}));
    }
    if (st.mode === 'modele') l.push(lireModele(st));
    return Promise.all(l).then(() => {
      if (!SF.encore(g) || st !== S) return;
      rendre();
      SF.ACT = { cocher, creer, auto, ajouter, retirer, plier, filtre, ranger, archiver, renommer, detail, acces,
        titre: surChamp, type: surChamp, statut: surChamp, resp: surChamp, javant: surChamp };
    });
  }, { large: true });
})();
