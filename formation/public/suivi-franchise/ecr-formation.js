/* Le Suivi franchisé (12/12/2026) — les écrans du groupe Formation et « Régler l'application » (#formation et #formateurs
 * vivent sur la page Formation des candidats, /formation-candidats/ ; #application, au Suivi franchisé : SF.lien) :
 *   #formation           Candidats en formation = l'écran « Application mobile » du CRM (VueAppMobile.tsx) réécrit sans
 *                        changer ce qu'il fait : par candidat, le lien et le QR de son rétro-planning (son countdown : PIN,
 *                        ouverture), l'avancement « n/11 », « Rapport PDF », « Attestation » (grisée, ce qui manque en
 *                        title) ; déplié, son application de formation (lien, QR) et, par bloc, le formateur (les
 *                        formateurs connus), son e-mail, son lien et son QR, la validation (« ✓ date · acquis/total »,
 *                        « Rouvrir »). Pas d'« Ajouter un candidat » : le cockpit ne reçoit que des dossiers signés ; un
 *                        dossier sans countdown dit « Countdown à créer » (le passage de relais le crée).
 *   #formateurs          un formateur par ligne : e-mail, ses blocs et ses candidats, lien et QR, « ✉ », « ↻ Nouveau lien ».
 *   #application?id=<d>  « Régler l'application » = l'assistant « Créer l'application » du CRM (AssistantApplication.tsx)
 *                        en mode MODIFIER (le countdown existe déjà) : 1 · le dossier (nom affiché, langue, e-mail et
 *                        mobile de l'accès) ; 2 · l'ouverture, les points (✓ déjà fait / ✗ pas nécessaire / qui / note),
 *                        le consultant référent (GET /equipe) et le contact affiché ; 3 · les formateurs par bloc ;
 *                        4 · l'accès (PIN, lien, QR, PNG, fiche A4, e-mail et SMS tels qu'ils partiront). RIEN n'est écrit
 *                        avant « Enregistrer… » : PUT /countdown/projets/{id}, PUT /countdown/points/{id} (statut done / na
 *                        / todo, resp, respNom, note), PUT /formation/formateur, POST …/acces, POST /formation/envoyer ;
 *                        l'écran final dit ce qui est fait. <d> = for_sf_dossiers.id (lu par GET /dossiers/{id}).
 * Routes : formation_route et countdown_route (le code du CRM porté tel quel), GET /dossiers (le lien vers le dossier,
 * les compteurs du rail), GET /equipe.
 */
(function () {
  'use strict';
  const SF = window.SF;
  const esc = SF.esc;
  const $ = id => document.getElementById(id);

  const REFUS = {
    email: 'E-mail illisible.', adresse: 'Adresse e-mail illisible.', sans_smtp: 'L’e-mail n’est pas connecté : rien n’est parti.',
    formateur: 'Formateur inconnu.', bloc: 'Bloc inconnu.', introuvable: 'Ce dossier n’existe plus : rechargez l’écran.',
  };
  const dire = e => SF.dire(e, REFUS);
  const PHASE = { pre: ['Pré-ouverture', 'neutre'], ouv: ['Ouverture', 'acc'], con: ['Continu', 'ok'] };
  const RESP = { franchise: 'Franchisé', atelier: 'L’Atelier By', ensemble: 'Ensemble' };
  const LANGUE = { fr: 'FR', nl: 'NL', en: 'EN' };
  const pluriel = (n, un, plus) => n + ' ' + (n > 1 ? plus : un);
  const plat = t => String(t || '').toLocaleLowerCase('fr').normalize('NFD').replace(/[̀-ͯ]/g, '');
  const pinLu = p => (p ? String(p).replace(/^(\d{3})(\d{3})$/, '$1 $2') : '—');
  const emailOk = e => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(e || '').trim());
  const pad = n => String(n).padStart(2, '0');
  const aujIso = () => { const d = new Date(); return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`; };
  const utc = s => Date.UTC(+s.slice(0, 4), +s.slice(5, 7) - 1, +s.slice(8, 10));
  const ecart = (a, b) => Math.round((utc(String(b).slice(0, 10)) - utc(String(a).slice(0, 10))) / 864e5);
  const plus = (iso, j) => { const d = new Date(utc(iso) + j * 864e5); return `${d.getUTCFullYear()}-${pad(d.getUTCMonth() + 1)}-${pad(d.getUTCDate())}`; };
  const jm = d => (d ? `${String(d).slice(8, 10)}/${String(d).slice(5, 7)}` : '—');
  const MAIL = SF.trait('mail');
  const ALERTE = SF.trait('alerte');
  const badge = (txt, ton, w, titre) => `<span class="sf-c" style="width:${w}px"><span class="sf-cd-bd sf-cd-bd--${ton}"${titre ? ` title="${esc(titre)}"` : ''}>${esc(txt)}</span></span>`;

  /* --- les QR codes (vendor/qrcode.js, dessinés ici : rien ne part ailleurs) -------------------------------------- */
  function qrObjet(url) { const q = window.qrcode(0, 'M'); q.addData(url); q.make(); return q; }
  function qrSvg(url, taille) {
    if (!url || typeof window.qrcode !== 'function') return `<span class="sf-fo-qr" style="width:${taille}px;height:${taille}px"></span>`;
    try { return `<span class="sf-fo-qr" style="width:${taille}px;height:${taille}px">${qrObjet(url).createSvgTag({ cellSize: 4, margin: 2, scalable: true })}</span>`; }
    catch (e) { return `<span class="sf-fo-qr" style="width:${taille}px;height:${taille}px"></span>`; }
  }
  /** Le QR en image (GIF data:) : l'aperçu de l'accès et la fiche A4. */
  function qrGif(url, cell) { try { return qrObjet(url).createDataURL(cell || 6, 2); } catch (e) { return ''; } }

  // Le QR agrandi (une fenêtre) : « Copier », « ↻ Nouveau lien » (data-a dans la fenêtre : les gestionnaires de l'écran).
  let GRAND = null;   // {f, url, nouveau}
  function grand(o) {
    if (GRAND) GRAND.f.fermer();
    const f = SF.modale({
      titre: o.titre,
      corps: `<div class="sf-fo-grand"><div class="sf-petit sf-mut">${esc(o.sous)}</div>${qrSvg(o.url, 260)}<div class="sf-petit sf-mut sf-fo-url">${esc(o.url)}</div>`
        + '<div class="sf-fo-grand-b"><button type="button" class="btn btn--sm" data-a="qrCopier">Copier</button>'
        + `<button type="button" class="btn btn--sm" data-a="qrNouveau">${SF.trait('nouveau')}${esc(o.libNouveau || 'Nouveau lien')}</button></div></div>`,
      actions: [{ txt: 'Fermer', a: 'fermer' }],
      surFermer: () => { GRAND = null; },
    });
    GRAND = { f, url: o.url, nouveau: o.nouveau };
  }
  const qrCopier = () => { if (GRAND) SF.copier(GRAND.url, 'Lien copié.'); };
  const qrNouveau = () => { if (GRAND) GRAND.nouveau(); };

  /* --- lectures communes aux deux listes ---------------------------------------------------------------------------- */
  // Chaque lecture écrit dans l'état `st` qui l'a lancée (un autre écran ouvert entre-temps n'est pas touché).
  function lireSuivi(st) {
    return Promise.all([SF.api('GET', '/formation/suivi'), SF.api('GET', '/dossiers?filtre=tous').catch(() => null)]).then(([d, l]) => {
      st.d = d;
      st.erreur = null;
      if (l) {
        st.ids = {};
        (l.dossiers || []).forEach(x => { st.ids[x.nom] = x.id; });
        SF.compteurs(l.compteurs);
      }
    }, e => { st.d = null; st.erreur = 'Le suivi de formation n’a pas pu être lu : ' + dire(e); });
  }
  const lienDossier = (st, nom, cls) => (st.ids && st.ids[nom]
    ? `<a class="${cls || 'sf-nom'} sf-cd-lien" href="${SF.lien('dossier', { id: +st.ids[nom] })}" title="Ouvrir le dossier">${esc(nom)}</a>` : `<span class="${cls || 'sf-nom'}">${esc(nom)}</span>`);

  // Les saisies en cours ne sont jamais reconstruites : la liste attend qu'on quitte le champ (ATTENTE).
  const SAISIE = 'input:not([type=checkbox]):not([type=file]):not([type=button]), textarea';
  const enSaisie = zone => { const a = document.activeElement; return !!(a && zone && zone.contains(a) && a.matches(SAISIE)); };
  /** Redessine `el` avec `html`, le contrôle actif (data-f) retrouvé ; rend false (rien fait) si l'on y tape. */
  function redessiner(el, html) {
    if (!el) return true;
    if (enSaisie(el)) return false;
    const a = document.activeElement && el.contains(document.activeElement) && document.activeElement.dataset ? document.activeElement.dataset.f : null;
    el.innerHTML = html;
    if (a) { const x = el.querySelector(`[data-f="${CSS.escape(a)}"]`); if (x) x.focus(); }
    return true;
  }
  /** Filtre les lignes (data-q) de `zone` ; `rien` dit « aucune ne correspond » (ou `vide` s'il n'y a aucune ligne). */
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

  /* ================================================================================================================ */
  /* --- Candidats en formation (#formation) ------------------------------------------------------------------------- */
  let F = null;   // {d (GET /formation/suivi), ids ({nom: id du dossier}), erreur, ouverts (Set des candidats dépliés), attente}
  const cand = i => F.d.candidats[+i];

  function ligneCandidat(c, i) {
    const ouvert = F.ouverts.has(c.nom);
    const des = c.blocs.filter(b => b.formateur).length;
    const tot = c.blocs.length;
    const r = c.retro;
    let retro;
    if (r && r.pin) {
      const sous = ['PIN ' + pinLu(r.pin), r.ouverture ? 'ouv. ' + jm(r.ouverture) : '', r.appareils ? r.appareils + ' app.' : ''].filter(Boolean).join(' · ');
      retro = `<span class="sf-c sf-fo-retro" style="width:170px"><span class="sf-fo-b"><button type="button" class="btn btn--sm" data-a="copierRetro" data-i="${i}" title="${esc(r.lien)}">Copier le lien</button>`
        + `<button type="button" class="btn btn--icon" data-a="envoyerRetro" data-i="${i}" data-f="er:${i}" title="${esc(c.email ? `Envoyer le lien et le PIN à ${c.email} (et par SMS)` : 'Pas d’e-mail dans le dossier : le SMS seul')}" aria-label="Envoyer le lien et le PIN">${MAIL}</button></span>`
        + `<small class="sf-mut" title="${esc('Countdown « ' + r.nom + ' »' + (r.ouverture ? ' · ouverture le ' + SF.fD(r.ouverture) : ''))}">${esc(sous)}</small></span>`
        + `<span class="sf-c" style="width:56px"><button type="button" class="sf-fo-qrb" data-a="grandRetro" data-i="${i}" title="Agrandir le QR code" aria-label="Agrandir le QR code du rétro-planning">${qrSvg(r.lien, 44)}</button></span>`;
    } else {
      retro = badge(r ? 'Countdown sans PIN' : 'Countdown à créer', r ? 'neutre' : 'or', 170, r ? '' : 'Le countdown se crée au passage de relais du CRM')
        + '<span class="sf-c" style="width:56px"></span>';
    }
    const pct = Math.round(100 * c.valides / Math.max(1, tot));
    const attest = c.complet
      ? `<a class="btn btn--sm" href="${esc(SF.url('/formation/attestation?prospect=' + encodeURIComponent(c.nom)))}" target="_blank" rel="noopener" title="La preuve de fin de formation initiale : tous les blocs validés et signés, toutes les compétences au niveau visé — le rapport détaillé en annexe">Attestation</a>`
      : `<span class="btn btn--sm sf-fo-off" title="${esc('Formation initiale pas encore achevée : ' + ((c.manque || []).join(' · ') || 'rien de validé'))}" aria-disabled="true">Attestation</span>`;
    return `<div class="sf-fo-cand" data-q="${esc(plat(c.nom + ' ' + (c.zone || '')))}"><div class="sf-ligne sf-fo-l">`
      + `<span class="sf-c--reste sf-fo-nom">${lienDossier(F, c.nom)}<small class="sf-mut">${esc([c.zone, c.etapeNom].filter(Boolean).join(' · '))}</small></span>`
      + retro
      + `<span class="sf-c sf-av" style="width:170px"><span class="sf-av__barre"><i style="width:${pct}%"></i></span>`
      + `<span title="${esc(`Compétences exigées au niveau visé : ${c.acquis}/${c.requis} · formation continue : ${c.continuAcquis}/${c.continu}`)}">${+c.valides}/${tot}</span></span>`
      + `<span class="sf-c" style="width:150px"><button type="button" class="btn btn--sm sf-fo-plier" data-a="plier" data-i="${i}" data-f="p:${i}" aria-expanded="${ouvert}">`
      + `<span class="sf-cd-chev${ouvert ? ' is-on' : ''}">›</span>${des}/${tot} formateurs</button></span>`
      + `<span class="sf-c sf-fo-act" style="width:210px"><a class="btn btn--sm" href="${esc(SF.url('/formation/rapport?prospect=' + encodeURIComponent(c.nom)))}" target="_blank" rel="noopener">Rapport PDF</a>${attest}</span>`
      + '</div>' + (ouvert ? detail(c, i) : '') + '</div>';
  }
  function detail(c, i) {
    const id = F.ids && F.ids[c.nom];
    const regler = id && c.retro ? `<a class="linklike sf-cd-lien" href="${SF.lien('application', { id: +id })}">Régler l’application ›</a>` : '';
    const tete = (w, l) => `<span class="sf-c" style="width:${w}px">${l}</span>`;
    return '<div class="sf-fo-det">'
      + `<div class="sf-fo-sa"><span class="sf-c--reste sf-mut" title="Avancement de sa formation et rapport PDF">Son application de formation</span>`
      + `<span class="sf-c sf-fo-b" style="width:120px"><button type="button" class="btn btn--sm" data-a="copierApp" data-i="${i}" title="${esc(c.lien)}">Copier</button>`
      + `<button type="button" class="btn btn--icon" data-a="envoyerApp" data-i="${i}" data-f="ea:${i}" title="${esc(c.email ? 'Envoyer le lien à ' + c.email : 'Pas d’e-mail dans le dossier')}" aria-label="Envoyer le lien de son application">${MAIL}</button></span>`
      + `<span class="sf-c" style="width:48px"><button type="button" class="sf-fo-qrb" data-a="grandApp" data-i="${i}" title="Agrandir le QR code" aria-label="Agrandir le QR code de son application">${qrSvg(c.lien, 36)}</button></span>`
      + `<span class="sf-c sf-fo-regler" style="width:210px">${regler}</span></div>`
      + `<div class="sf-tete sf-fo-bt"><span class="sf-c--reste">Bloc</span>${tete(190, 'Formateur')}${tete(200, 'E-mail')}${tete(120, 'Lien')}${tete(48, 'QR')}${tete(210, 'Validation')}</div>`
      + c.blocs.map(b => ligneBloc(c, i, b)).join('') + '</div>';
  }
  function ligneBloc(c, i, b) {
    const info = F.d.blocs.find(x => x.n === b.n) || {};
    const ph = PHASE[info.phase] || PHASE.pre;
    const cle = `${i}:${b.n}`;
    let val;
    if (b.valideLe) {
      val = `<span class="sf-c" style="width:132px"><span class="sf-cd-bd sf-cd-bd--ok" title="${esc(`${b.acquis} acquis sur ${b.total} · ${pluriel(b.photos, 'photo', 'photos')} · signé par le formateur et le candidat`)}">✓ ${esc(SF.fD(b.valideLe))} · ${+b.acquis}/${+b.total}</span></span>`
        + `<button type="button" class="btn btn--sm btn--ghost" data-a="rouvrir" data-i="${i}" data-n="${+b.n}" data-f="r:${cle}">Rouvrir</button>`;
    } else if (b.formateur) {
      val = `<span class="sf-c" style="width:132px"><span class="sf-cd-bd sf-cd-bd--neutre">en attente${b.photos ? ' · ' + pluriel(b.photos, 'photo', 'photos') : ''}</span></span>`;
    } else {
      val = '<span class="sf-c" style="width:132px"><span class="sf-cd-bd sf-cd-bd--acc">formateur à désigner</span></span>';
    }
    return '<div class="sf-ligne sf-fo-bl">'
      + `<span class="sf-c--reste sf-fo-bnom" title="${esc([info.role, info.fo, info.points ? info.points + ' points à valider' : ''].filter(Boolean).join(' · '))}">${+b.n}. ${esc(info.titre || '')}`
      + `<small><span class="sf-fo-ph sf-fo-ph--${ph[1]}">${esc(ph[0])}</span>${info.role ? ' · ' + esc(info.role) : ''}</small></span>`
      + `<span class="sf-c" style="width:190px"><input type="text" class="sf-fo-in${b.formateur ? '' : ' is-vide'}" list="sf-fo-noms" value="${esc(b.formateur)}" placeholder="à désigner" maxlength="190"`
      + ` data-k="nom" data-i="${i}" data-n="${+b.n}" data-f="fn:${cle}" aria-label="Formateur du bloc ${+b.n}"></span>`
      + `<span class="sf-c" style="width:200px"><input type="email" class="sf-fo-in" value="${esc(b.email)}" placeholder="${b.formateur ? 'e-mail du formateur' : ''}"${b.formateur ? '' : ' disabled'}`
      + ` data-k="email" data-i="${i}" data-n="${+b.n}" data-f="fe:${cle}" title="Une adresse par formateur : elle vaut pour tous ses blocs et tous ses candidats" aria-label="E-mail du formateur du bloc ${+b.n}"></span>`
      + `<span class="sf-c sf-fo-b" style="width:120px">${b.lien ? `<button type="button" class="btn btn--sm" data-a="copierF" data-i="${i}" data-n="${+b.n}">Copier</button>`
        + `<button type="button" class="btn btn--icon" data-a="envoyerF" data-i="${i}" data-n="${+b.n}" data-f="ef:${cle}" title="${esc(b.email ? 'Envoyer son lien à ' + b.email : 'Ajoutez son e-mail')}" aria-label="Envoyer son lien à ${esc(b.formateur)}">${MAIL}</button>` : '<span class="sf-mut">—</span>'}</span>`
      + `<span class="sf-c" style="width:48px">${b.lien ? `<button type="button" class="sf-fo-qrb" data-a="grandF" data-i="${i}" data-n="${+b.n}" title="Agrandir le QR code" aria-label="Agrandir le QR code de ${esc(b.formateur)}">${qrSvg(b.lien, 36)}</button>` : ''}</span>`
      + `<span class="sf-c sf-fo-val" style="width:210px">${val}</span></div>`;
  }
  const lignesFormation = () => F.d.candidats.map(ligneCandidat).join('');

  function vueFormation() {
    const d = F.d;
    const portail = SF.CFG && SF.CFG.portailFormation;
    SF.entete('Formation', 'Candidats en formation', '<input type="search" class="sf-recherche" id="sf-fo-q" placeholder="Rechercher…" title="Un candidat, un lieu" aria-label="Rechercher un candidat, un lieu">'
      + (portail ? `<a class="btn" href="${esc(String(portail).replace(/#.*$/, '') + '#/rfform')}" target="_blank" rel="noopener" title="Phase, bloquante, 5 pôles, critères « Réussi si… », renouvellements : dans le portail de formation">Compétences ↗</a>` : ''));
    const tete = (w, l, t) => `<span class="sf-c" style="width:${w}px"${t ? ` title="${esc(t)}"` : ''}>${l}</span>`;
    $('page').innerHTML = '<div class="sf-fo">'
      + (d.adresse ? '' : `<div class="tag-warn sf-d-alerte">${ALERTE}L’adresse publique du CRM n’est pas encore connue du cockpit : les liens et les QR codes restent incomplets tant que le CRM ne l’a pas transmise.</div>`)
      + `<div class="sf-petit sf-mut sf-fo-sous">${esc(pluriel(d.candidats.length, 'dossier', 'dossiers'))} · ${esc(pluriel(d.formateurs.length, 'formateur', 'formateurs'))}</div>`
      + '<section class="card sf-fo-carte"><div class="sf-fo-defile">'
      + `<div class="sf-tete sf-fo-l"><span class="sf-c--reste">Candidat</span>${tete(170, 'Rétro-planning', 'Le rétro-planning et l’agenda de son ouverture (son countdown) : le lien ouvre l’app déjà connectée à son dossier')}`
      + `${tete(56, 'QR')}${tete(170, 'Avancement')}${tete(150, 'Formateurs')}${tete(210, '')}</div>`
      + `<div id="sf-fo-lignes">${lignesFormation()}</div>`
      + '<div class="vide" id="sf-fo-rien" hidden></div>'
      + '</div></section>'
      + `<datalist id="sf-fo-noms">${d.formateurs.map(f => `<option value="${esc(f.nom)}"></option>`).join('')}</datalist></div>`;
    const q = $('sf-fo-q');
    q.addEventListener('input', () => chercher('sf-fo-lignes', q.value, 'sf-fo-rien', VIDE_FO));
    chercher('sf-fo-lignes', '', 'sf-fo-rien', VIDE_FO);
  }
  const VIDE_FO = 'Aucun candidat en formation.';
  function majFormation() {
    const el = $('sf-fo-lignes');
    if (!el || !F.d) return;
    if (!redessiner(el, lignesFormation())) { F.attente = true; return; }
    F.attente = false;
    const dl = $('sf-fo-noms');
    if (dl) dl.innerHTML = F.d.formateurs.map(f => `<option value="${esc(f.nom)}"></option>`).join('');
    const q = $('sf-fo-q');
    if (q) chercher('sf-fo-lignes', q.value, 'sf-fo-rien', VIDE_FO);
  }
  function relireFormation() {
    const st = F;
    const g = SF.gen();
    return lireSuivi(st).then(() => {
      if (!SF.encore(g) || st !== F) return;
      if (!st.d) { SF.toast(st.erreur, true); return; }
      majFormation();
    });
  }

  // Les gestes (communs aux deux listes : l'état courant est F ou M).
  function occupe(b, oui) { if (b && b.isConnected) { b.disabled = oui; b.classList.toggle('is-busy', oui); } }
  /** Envoie le lien de l'application de formation (role 'c' : le candidat ; 'f' : un formateur). */
  function envoyerLien(b, p, a, relire) {
    if (!a) { SF.toast(p.role === 'f' ? 'Ajoutez d’abord l’e-mail du formateur.' : 'Ce candidat n’a pas d’e-mail dans son dossier.', true); return; }
    SF.confirmer(`Envoyer le lien de l’application à ${a} ?`, { ok: 'Envoyer' }).then(oui => {
      if (!oui) return;
      occupe(b, true);
      SF.api('POST', '/formation/envoyer', p).then(() => { occupe(b, false); SF.toast(`Lien envoyé à ${a}.`); if (relire) relire(); },
        e => { occupe(b, false); SF.toast('Envoi impossible : ' + dire(e), true); });
    });
  }
  /** Un nouveau lien (candidat ou formateur) : l'ancien et son QR ne marchent plus. */
  function nouveauLien(p, qui, relire) {
    SF.confirmer(`Créer un nouveau lien pour ${qui} ? L’ancien lien et son QR code ne marcheront plus.`, { ok: 'Nouveau lien' }).then(oui => {
      if (!oui) return;
      SF.api('POST', '/formation/nouveau-lien', p).then(() => {
        if (GRAND) GRAND.f.fermer();
        SF.toast('Nouveau lien créé.');
        return relire();
      }, e => SF.toast('Nouveau lien impossible : ' + dire(e), true));
    });
  }
  function nouveauPin(c) {
    SF.confirmer(`Nouveau PIN pour ${c.nom} ? L’ancien lien, l’ancien QR code et les téléphones connectés ne marcheront plus.`, { ok: 'Nouveau PIN' }).then(oui => {
      if (!oui) return;
      SF.api('POST', `/countdown/projets/${+c.retro.id}/pin`).then(() => {
        if (GRAND) GRAND.f.fermer();
        SF.toast('Nouveau PIN créé — renvoyez le lien au candidat.');
        return relireFormation();
      }, e => SF.toast('Nouveau PIN impossible : ' + dire(e), true));
    });
  }
  function envoyerRetro(b) {
    const c = cand(b.dataset.i);
    if (!c.retro) return;
    const sms = SF.smsPret();
    if (!c.email && !sms) { SF.toast('Pas d’e-mail dans le dossier et ' + SF.SMS_NON.charAt(0).toLowerCase() + SF.SMS_NON.slice(1), true); return; }
    SF.confirmer(`Envoyer à ${c.nom} le lien de son rétro-planning et son PIN${c.email ? ` (e-mail à ${c.email}` : ' (pas d’e-mail dans le dossier'}${sms ? ', et SMS sur son mobile)' : ' ; pas de SMS : l’envoi de SMS n’est pas configuré)'} ?`, { ok: 'Envoyer' }).then(oui => {
      if (!oui) return;
      occupe(b, true);
      SF.api('POST', `/countdown/projets/${+c.retro.id}/acces`, { mail: !!c.email, sms }).then(r => {
        occupe(b, false);
        const ok = r.mail === 'ok' || r.sms === 'ok';
        const dit = [r.mail ? `E-mail : ${r.mail === 'ok' ? 'parti' : r.mail}` : '', r.sms ? `SMS : ${r.sms === 'ok' ? 'parti' : r.sms}` : ''].filter(Boolean).join(' · ');
        SF.toast((dit || 'Rien n’est parti.') + (r.avertissement ? ' · ' + r.avertissement : ''), !ok);
      }, e => { occupe(b, false); SF.toast('Envoi impossible : ' + dire(e), true); });
    });
  }
  function rouvrir(b) {
    const c = cand(b.dataset.i);
    const n = +b.dataset.n;
    SF.confirmer(`Rouvrir le bloc ${n} de ${c.nom} ? Sa validation et ses signatures sont retirées (les photos restent) : le formateur devra le valider à nouveau.`, { ok: 'Rouvrir', danger: true }).then(oui => {
      if (!oui) return;
      occupe(b, true);
      SF.api('POST', '/formation/rouvrir', { prospect: c.nom, bloc: n }).then(() => { SF.toast(`Bloc ${n} rouvert.`); return relireFormation(); },
        e => { occupe(b, false); SF.toast('Impossible : ' + dire(e), true); });
    });
  }
  const blocDe = b => cand(b.dataset.i).blocs.find(x => x.n === +b.dataset.n);
  const ACT_FORMATION = {
    plier: b => { const c = cand(b.dataset.i); if (F.ouverts.has(c.nom)) F.ouverts.delete(c.nom); else F.ouverts.add(c.nom); majFormation(); },
    copierRetro: b => SF.copier(cand(b.dataset.i).retro.lien, 'Lien copié.'),
    envoyerRetro,
    grandRetro: b => { const c = cand(b.dataset.i); grand({ url: c.retro.lien, titre: `Rétro-planning de ${c.nom}`, sous: `${c.retro.nom} · frise, agenda et documents de l’ouverture`, libNouveau: 'Nouveau PIN', nouveau: () => nouveauPin(c) }); },
    copierApp: b => SF.copier(cand(b.dataset.i).lien, 'Lien copié.'),
    envoyerApp: b => { const c = cand(b.dataset.i); envoyerLien(b, { role: 'c', prospect: c.nom }, c.email); },
    grandApp: b => { const c = cand(b.dataset.i); grand({ url: c.lien, titre: `Formation de ${c.nom}`, sous: 'Avancement de sa formation et rapport PDF', nouveau: () => nouveauLien({ role: 'c', prospect: c.nom }, c.nom, relireFormation) }); },
    copierF: b => SF.copier(blocDe(b).lien, 'Lien copié.'),
    envoyerF: b => { const x = blocDe(b); envoyerLien(b, { role: 'f', nom: x.formateur }, x.email); },
    grandF: b => { const x = blocDe(b); grand({ url: x.lien, titre: `Lien de ${x.formateur}`, sous: 'Formateur — tous ses blocs, tous ses candidats', nouveau: () => nouveauLien({ role: 'f', nom: x.formateur }, x.formateur, relireFormation) }); },
    rouvrir, qrCopier, qrNouveau,
    reessayer: () => SF.aller(location.hash),
  };

  // Le formateur d'un bloc et son e-mail : écrits en quittant le champ (ou sur Entrée), puis la liste est relue.
  function poserFormateur(el) {
    const c = cand(el.dataset.i);
    const b = c && c.blocs.find(x => x.n === +el.dataset.n);
    if (!b) return;
    const v = el.value.trim();
    let corps = null;
    if (el.dataset.k === 'nom' && v !== b.formateur) corps = { prospect: c.nom, bloc: b.n, nom: v };
    if (el.dataset.k === 'email') {
      const ligne = el.closest('.sf-fo-bl');
      const nom = ligne ? ligne.querySelector('[data-k="nom"]').value.trim() : b.formateur;
      if (nom && v !== b.email) corps = { prospect: c.nom, bloc: b.n, nom, email: v };
    }
    if (!corps) return;
    if (corps.email && !emailOk(corps.email)) { SF.toast('E-mail illisible.', true); return; }
    SF.api('PUT', '/formation/formateur', corps).then(() => relireFormation(),
      e => { SF.toast('Enregistrement impossible : ' + dire(e), true); relireFormation(); });
  }
  const dansFormation = el => !!(el && el.matches && el.matches('.sf-fo .sf-fo-in[data-k]'));
  document.addEventListener('focusout', e => {
    if (!F) return;
    if (dansFormation(e.target)) poserFormateur(e.target);
    setTimeout(() => { if (F && F.attente && !enSaisie($('sf-fo-lignes'))) majFormation(); }, 0);
  });
  document.addEventListener('keydown', e => { if (e.key === 'Enter' && dansFormation(e.target)) { e.preventDefault(); e.target.blur(); } });
  // Un nom de formateur tapé : son e-mail devient saisissable sur place (sans redessiner la ligne).
  document.addEventListener('input', e => {
    const el = e.target;
    if (!dansFormation(el) || el.dataset.k !== 'nom') return;
    const mel = el.closest('.sf-fo-bl').querySelector('[data-k="email"]');
    if (mel) { mel.disabled = !el.value.trim(); mel.placeholder = el.value.trim() ? 'e-mail du formateur' : ''; }
    el.classList.toggle('is-vide', !el.value.trim());
  });

  SF.vue('formation', () => {
    const st = { d: null, ids: {}, erreur: null, ouverts: new Set(), attente: false };
    F = st;
    M = null;
    A = null;
    GRAND = null;
    const g = SF.gen();
    return lireSuivi(st).then(() => {
      if (!SF.encore(g) || st !== F) return;
      SF.ACT = ACT_FORMATION;
      if (!st.d) {
        SF.entete('Formation', 'Candidats en formation', '');
        $('page').innerHTML = `<div class="card"><p class="error">${esc(st.erreur)}</p><button type="button" class="btn" data-a="reessayer">Réessayer</button></div>`;
        return;
      }
      vueFormation();
    });
  });

  /* ================================================================================================================ */
  /* --- Formateurs (#formateurs) ------------------------------------------------------------------------------------- */
  let M = null;   // {d, ids, erreur, liste: [{f, envoye, cands: [{c, blocs}]}]}

  /** Les formateurs, chacun avec ses candidats et ses blocs (lus dans les blocs des candidats suivis). */
  function composer(d) {
    const par = new Map();
    d.formateurs.forEach(f => par.set(plat(f.nom), { f, envoye: f.envoyeLe || '', cands: [] }));   // la date du dernier lien envoyé : celle du formateur
    d.candidats.forEach(c => {
      c.blocs.forEach(b => {
        if (!b.formateur) return;
        let x = par.get(plat(b.formateur));
        if (!x) { x = { f: { nom: b.formateur, email: b.email, lien: b.lien }, envoye: '', cands: [] }; par.set(plat(b.formateur), x); }
        if (b.envoyeLe && b.envoyeLe > x.envoye) x.envoye = b.envoyeLe;
        let k = x.cands.find(y => y.c === c);
        if (!k) { k = { c, blocs: [] }; x.cands.push(k); }
        k.blocs.push(b);
      });
    });
    return [...par.values()].sort((a, b) => a.f.nom.localeCompare(b.f.nom, 'fr'));
  }
  /** [1,2,3,5] → « 1 à 3, 5 ». */
  function suite(ns) {
    const s = ns.slice().sort((a, b) => a - b);
    const out = [];
    for (let i = 0; i < s.length;) {
      let j = i;
      while (j + 1 < s.length && s[j + 1] === s[j] + 1) j++;
      out.push(j > i + 1 ? `${s[i]} à ${s[j]}` : j === i + 1 ? `${s[i]}, ${s[j]}` : String(s[i]));
      i = j + 1;
    }
    return out.join(', ');
  }
  function ligneFormateur(x, i) {
    const f = x.f;
    const nBlocs = x.cands.reduce((s, k) => s + k.blocs.length, 0);
    const cands = x.cands.map(k => {
      const valides = k.blocs.filter(b => b.valideLe).length;
      return `<div class="sf-fm-c">${lienDossier(M, k.c.nom, 'sf-fm-cn')}<span class="sf-mut"> · ${k.blocs.length > 1 ? 'blocs' : 'bloc'} ${esc(suite(k.blocs.map(b => b.n)))} · validés ${valides}/${k.blocs.length}</span></div>`;
    }).join('');
    return `<div class="sf-ligne sf-fm-l" data-q="${esc(plat(f.nom + ' ' + (f.email || '') + ' ' + x.cands.map(k => k.c.nom).join(' ')))}">`
      + `<span class="sf-c--reste sf-fo-nom"><span class="sf-nom">${esc(f.nom)}</span><small class="sf-mut">${nBlocs ? esc(pluriel(nBlocs, 'bloc', 'blocs') + ' · ' + pluriel(x.cands.length, 'candidat', 'candidats')) : 'aucun bloc'}</small></span>`
      + `<span class="sf-c sf-fm-mail" style="width:220px">${f.email ? `<a class="sf-cd-lien" href="mailto:${esc(f.email)}">${esc(f.email)}</a>` : '<span class="sf-cd-bd sf-cd-bd--or sf-fm-sans">sans e-mail</span>'}</span>`
      + `<span class="sf-c sf-fm-cands" style="width:340px">${cands || '<span class="sf-mut">—</span>'}</span>`
      + badge(x.envoye ? 'envoyé le ' + jm(x.envoye) : 'jamais envoyé', x.envoye ? 'neutre' : 'or', 112, x.envoye ? 'Lien envoyé le ' + SF.fD(x.envoye) : '')
      + `<span class="sf-c sf-fo-b" style="width:132px">${f.lien ? `<button type="button" class="btn btn--sm" data-a="copierM" data-i="${i}" title="${esc(f.lien)}">Copier</button>`
        + `<button type="button" class="btn btn--icon" data-a="envoyerM" data-i="${i}" data-f="em:${i}" title="${esc(f.email ? 'Envoyer son lien à ' + f.email : 'Ajoutez son e-mail (Candidats en formation)')}" aria-label="Envoyer son lien à ${esc(f.nom)}">${MAIL}</button>`
        + `<button type="button" class="btn btn--icon" data-a="nouveauM" data-i="${i}" data-f="nm:${i}" title="Nouveau lien : l’ancien et son QR code ne marcheront plus" aria-label="Nouveau lien pour ${esc(f.nom)}">${SF.trait('nouveau')}</button>` : '<span class="sf-mut">—</span>'}</span>`
      + `<span class="sf-c" style="width:48px">${f.lien ? `<button type="button" class="sf-fo-qrb" data-a="grandM" data-i="${i}" title="Agrandir le QR code" aria-label="Agrandir le QR code de ${esc(f.nom)}">${qrSvg(f.lien, 36)}</button>` : ''}</span></div>`;
  }
  const lignesFormateurs = () => M.liste.map(ligneFormateur).join('');
  function vueFormateurs() {
    SF.entete('Formation', 'Formateurs', '<input type="search" class="sf-recherche" id="sf-fm-q" placeholder="Rechercher…" title="Un formateur, un candidat" aria-label="Rechercher un formateur, un candidat">');
    const tete = (w, l) => `<span class="sf-c" style="width:${w}px">${l}</span>`;
    $('page').innerHTML = '<div class="sf-fo sf-fm">'
      + (M.d.adresse ? '' : `<div class="tag-warn sf-d-alerte">${ALERTE}L’adresse publique du CRM n’est pas encore connue du cockpit : les liens et les QR codes restent incomplets tant que le CRM ne l’a pas transmise.</div>`)
      + '<section class="card sf-fo-carte"><div class="sf-fo-defile">'
      + `<div class="sf-tete sf-fm-l"><span class="sf-c--reste">Formateur</span>${tete(220, 'E-mail')}${tete(340, 'Ses candidats et ses blocs')}${tete(112, 'Lien')}${tete(132, '')}${tete(48, 'QR')}</div>`
      + `<div id="sf-fm-lignes">${lignesFormateurs()}</div>`
      + '<div class="vide" id="sf-fm-rien" hidden></div></div></section></div>';
    const q = $('sf-fm-q');
    q.addEventListener('input', () => chercher('sf-fm-lignes', q.value, 'sf-fm-rien', 'Aucun formateur.'));
    chercher('sf-fm-lignes', '', 'sf-fm-rien', 'Aucun formateur.');
  }
  function relireFormateurs() {
    const st = M;
    const g = SF.gen();
    return lireSuivi(st).then(() => {
      if (!SF.encore(g) || st !== M) return;
      if (!st.d) { SF.toast(st.erreur, true); return; }
      st.liste = composer(st.d);
      redessiner($('sf-fm-lignes'), lignesFormateurs());
      const q = $('sf-fm-q');
      if (q) chercher('sf-fm-lignes', q.value, 'sf-fm-rien', 'Aucun formateur.');
    });
  }
  const fm = b => M.liste[+b.dataset.i].f;
  const ACT_FORMATEURS = {
    copierM: b => SF.copier(fm(b).lien, 'Lien copié.'),
    envoyerM: b => { const f = fm(b); envoyerLien(b, { role: 'f', nom: f.nom }, f.email, relireFormateurs); },
    nouveauM: b => { const f = fm(b); nouveauLien({ role: 'f', nom: f.nom }, f.nom, relireFormateurs); },
    grandM: b => { const f = fm(b); grand({ url: f.lien, titre: `Lien de ${f.nom}`, sous: 'Formateur — tous ses blocs, tous ses candidats', nouveau: () => nouveauLien({ role: 'f', nom: f.nom }, f.nom, relireFormateurs) }); },
    qrCopier, qrNouveau,
    reessayer: () => SF.aller(location.hash),
  };
  SF.vue('formateurs', () => {
    const st = { d: null, ids: {}, erreur: null, liste: [] };
    M = st;
    F = null;
    A = null;
    GRAND = null;
    const g = SF.gen();
    return lireSuivi(st).then(() => {
      if (!SF.encore(g) || st !== M) return;
      SF.ACT = ACT_FORMATEURS;
      if (!st.d) {
        SF.entete('Formation', 'Formateurs', '');
        $('page').innerHTML = `<div class="card"><p class="error">${esc(st.erreur)}</p><button type="button" class="btn" data-a="reessayer">Réessayer</button></div>`;
        return;
      }
      st.liste = composer(st.d);
      vueFormateurs();
    });
  });

  /* ================================================================================================================ */
  /* --- Régler l'application (#application?id=<dossier>) ------------------------------------------------------------- */
  const ETAPES = [['Le dossier', 'nom, langue, accès'], ['L’ouverture', 'date, points, consultant'], ['Les formateurs', 'onglet Compétences'], ['L’accès', 'PIN, lien, QR code']];
  let A = null;   // l'assistant : {id, v (le dossier), p (le projet du countdown), fo ({blocs, cand, formateurs}|null), foErr, equipe,
                  // etape, champs (nom, lang, email, tel, ouverture, consultant, cEmail, cTel) et leur départ `orig`,
                  // etats / base ({id du point: {e, n, r, c}}), filtre, cherche, form / depart ({n: {nom, email}}), envoiF,
                  // mail, sms, apercu, occupe, fini ({lignes}), attente}

  /** L'état d'un point au départ : ✓ fait, ✗ pas nécessaire, '' à faire ; son responsable et son consultant ; sa note. */
  const etatPoint = p => ({ e: p.statut === 'done' ? 'v' : p.statut === 'na' ? 'x' : '', n: p.note || '', r: p.resp, c: p.resp === 'franchise' ? '' : p.respNom || '' });
  const pointsA = () => (A.p.points || []).filter(p => p.type !== 'J');
  const etatDe = id => A.etats[id];
  /** La date d'un point si l'ouverture devient A.ouverture (la règle cdn_dater : un point daté à la main ne bouge pas). */
  function dateDe(p) {
    const base = (p.rec && p.rec[0]) || p.date || '';
    if (p.manuelle) return p.date || '';
    const o0 = A.orig.ouverture;
    const o = A.ouverture;
    if (o === o0) return base;
    if (!o) return '';
    if (p.jAvant != null) return plus(o, +p.jAvant);
    return base && o0 ? plus(base, ecart(o0, o)) : '';
  }
  const jDe = (d, p) => {
    if (d && A.ouverture) { const n = ecart(d, A.ouverture); return n > 0 ? 'J-' + n : n === 0 ? 'J' : 'J+' + -n; }
    return p.jAvant == null ? '—' : +p.jAvant < 0 ? 'J' + p.jAvant : +p.jAvant === 0 ? 'J' : 'J+' + p.jAvant;
  };
  function compte() {
    const l = pointsA();
    const v = l.filter(p => etatDe(p.id).e === 'v').length;
    const x = l.filter(p => etatDe(p.id).e === 'x').length;
    const auj = aujIso();
    const passes = A.ouverture ? l.filter(p => { const d = dateDe(p); return d && d < auj && !etatDe(p.id).e; }).length : 0;
    return { tous: l.length, v, x, af: l.length - v - x, passes };
  }
  const changePoint = p => { const s = etatDe(p.id); const b = A.base[p.id]; return s.e !== b.e || s.n.trim() !== b.n.trim() || s.r !== b.r || (s.r !== 'franchise' && s.c.trim() !== b.c.trim()); };
  const changeForm = n => { const f = A.form[n]; const d = A.depart[n]; return f.nom.trim() !== d.nom || f.email.trim() !== d.email; };
  const blocsA = () => (A.fo && A.fo.cand ? A.fo.cand.blocs : []);
  function champsChanges() {
    const o = A.orig;
    const b = {};
    if (A.nom.trim() !== o.nom) b.nom = A.nom.trim();
    if (A.lang !== o.lang) b.lang = A.lang;
    if ((A.ouverture || '') !== (o.ouverture || '')) b.ouverture = A.ouverture || null;
    if (A.consultant !== o.consultant) b.consultant = A.consultant;
    if (A.cEmail.trim() !== o.cEmail) b.contactEmail = A.cEmail.trim();
    if (A.cTel.trim() !== o.cTel) b.contactTel = A.cTel.trim();
    return b;
  }
  const modifie = () => Object.keys(champsChanges()).length > 0 || pointsA().some(changePoint) || blocsA().some(b => changeForm(b.n));
  /** Les formateurs dont la désignation change ici et qui ont un e-mail : leur lien partira (« Envoyer leur lien »). */
  function formateursAEnvoyer() {
    const m = new Map();
    blocsA().forEach(b => { const f = A.form[b.n]; if (changeForm(b.n) && f.nom.trim() && emailOk(f.email)) m.set(plat(f.nom), f.nom.trim()); });
    return [...m.values()];
  }
  const numero = () => SF.e164(A.tel);
  const mobileOk = () => SF.smsPret() && !!numero() && SF.mobile(numero());   // un SMS peut partir : SMS réglé au cockpit et numéro mobile

  /* --- le rendu ---------------------------------------------------------------------------------------------------- */
  const champ = (lib, html, titre) => `<label class="sf-aa-ch"><span${titre ? ` title="${esc(titre)}"` : ''}>${esc(lib)}</span>${html}</label>`;
  function rail() {
    return ETAPES.map(([t, s], i) => {
      const k = i + 1;
      const fait = !!A.fini || k < A.etape;
      const on = !A.fini && k === A.etape;
      const off = !!A.fini || A.occupe || (k > A.etape && !peutSuivre());
      return `<button type="button" class="sf-aa-et${on ? ' is-on' : fait ? ' is-fait' : ''}" data-a="etape" data-k="${k}"${off ? ' disabled' : ''}${on ? ' aria-current="step"' : ''}>`
        + `<span class="sf-aa-rond">${fait ? '✓' : k}</span><span class="sf-aa-et-x">${esc(t)}<small>${esc(s)}</small></span></button>`;
    }).join('');
  }
  const peutSuivre = () => A.etape !== 1 || A.nom.trim() !== '';
  function g1() {
    const d = A.v.dossier;
    const et = (A.v.etapes || [])[d.etapeIdx];
    const tel = numero();
    return '<h3 class="sf-aa-h">Le dossier</h3><div class="sf-aa-gr2">'
      + champ('Candidat franchisé', `<span class="sf-aa-lu"><span>${esc(d.nom)}</span><small class="sf-d-ok">${esc(et ? et.nom : '')}</small></span>`)
      + champ('Emplacement', `<span class="sf-aa-lu"><span>${esc(d.ville || '—')}</span></span>`, 'L’emplacement du dossier')
      + champ('Nom affiché dans l’app', `<input type="text" id="aa-nom" maxlength="190" value="${esc(A.nom)}">`)
      + `<div class="sf-aa-ch"><span title="La langue de l’application, de l’e-mail et du SMS d’accès">Langue de l’app</span><span class="sf-aa-lg"><span class="seg">`
      + Object.keys(LANGUE).map(l => `<button type="button" class="${A.lang === l ? 'is-on' : ''}" data-a="lang" data-l="${l}" data-f="lg:${l}" aria-pressed="${A.lang === l}">${LANGUE[l]}</button>`).join('')
      + `</span>${d.lang === A.lang ? '<span class="sf-petit sf-mut">langue du dossier</span>' : ''}</span></div></div>`
      + '<div class="sf-aa-sep"></div><h3 class="sf-aa-h">Où lui envoyer l’accès</h3><div class="sf-aa-gr2">'
      + champ('E-mail', `<input type="email" id="aa-email" maxlength="190" class="${A.email && !emailOk(A.email) ? 'is-ko' : ''}" value="${esc(A.email)}">`)
      + champ('Mobile (SMS)', `<span class="sf-aa-tel"><input type="tel" id="aa-tel" maxlength="40" placeholder="+32 4…" value="${esc(A.tel)}"><span class="sf-c" style="width:62px" id="aa-telb">${badgeTel(tel)}</span></span>`)
      + '</div>';
  }
  const badgeTel = tel => (A.tel.trim() ? `<span class="sf-cd-bd sf-cd-bd--${tel && SF.mobile(tel) ? 'ok' : 'or'}">${tel && SF.mobile(tel) ? 'mobile' : 'fixe'}</span>` : '');
  function ouvJ() {
    if (!A.ouverture) return '<span class="sf-petit sf-mut" title="Sans date, les points restent « à dater » ; l’équipe pose la date plus tard dans le countdown">Sans date : points à dater</span>';
    const n = ecart(aujIso(), A.ouverture);
    return `<span class="sf-cd-j sf-cd-j--acc" style="width:64px">${n >= 0 ? 'J-' + n : 'J+' + -n}</span>`;
  }
  function kpis() {
    const c = compte();
    const k = (n, l, ton) => `<div class="sf-aa-k"><div class="sf-aa-kv${ton ? ' sf-kpi--' + ton : ''}">${n}</div><div class="sf-petit sf-mut">${esc(l)}</div></div>`;
    return k(c.tous, 'points du countdown') + k(c.af, 'à faire dans l’app') + k(c.v, '✓ déjà faits', 'ok') + k(c.x, '✗ pas nécessaires', 'ko');
  }
  function filtres() {
    const c = compte();
    return [['tous', 'Tous', c.tous], ['afaire', 'À faire', c.af], ['v', '✓ Déjà faits', c.v], ['x', '✗ Pas nécessaires', c.x]]
      .map(([k, l, n]) => `<button type="button" class="filter${A.filtre === k ? ' is-on' : ''}" data-a="filtreP" data-k="${k}" data-f="fp:${k}" aria-pressed="${A.filtre === k}">${esc(l)} <span class="sf-seg-n">${n}</span></button>`).join('');
  }
  const passes = () => { const n = compte().passes; return n ? `<div class="tag-warn sf-d-alerte">${ALERTE}${n} point${n > 1 ? 's' : ''} à faire tombe${n > 1 ? 'nt' : ''} avant aujourd’hui : ✓ si c’est déjà fait, ✗ s’il n’est pas nécessaire.</div>` : ''; };
  function selectQui(p) {
    const s = etatDe(p.id);
    const gris = s.e === 'x';
    const opt = (v, l, on) => `<option value="${esc(v)}"${on ? ' selected' : ''}>${esc(l)}</option>`;
    let h = `<select class="sf-aa-sel${s.r !== p.resp ? ' is-mod' : ''}" data-qr="${+p.id}" data-f="qr:${+p.id}"${gris ? ' disabled' : ''} title="${esc(s.r !== p.resp ? 'Avant : ' + RESP[p.resp] : 'Qui fait l’action')}" aria-label="Qui fait l’action">`
      + Object.keys(RESP).map(k => opt(k, RESP[k], s.r === k)).join('') + '</select>';
    if (s.r !== 'franchise') {
      const eq = (A.equipe || []).filter(n => n !== A.consultant);
      h += `<select class="sf-aa-sel sf-aa-sel2" data-qc="${+p.id}" data-f="qc:${+p.id}"${gris ? ' disabled' : ''} title="Le consultant qui s’en occupe" aria-label="Le consultant qui s’en occupe">`
        + opt('', A.consultant || 'Consultant du dossier', !s.c) + eq.map(n => opt(n, n, s.c === n)).join('')
        + (s.c && !eq.includes(s.c) ? opt(s.c, s.c, true) : '') + '</select>';
    }
    return h;
  }
  function lignePt(p) {
    const s = etatDe(p.id);
    const d = dateDe(p);
    const gris = s.e === 'x';
    const auj = aujIso();
    return `<tr data-pt="${+p.id}" class="${gris ? 'is-x' : s.e === 'v' ? 'is-v' : ''}">`
      + `<td>${esc(d ? jm(d) : '—')}</td><td class="${d && d < auj && !s.e ? 'sf-aa-ret' : ''}">${esc(jDe(d, p))}</td>`
      + `<td class="sf-aa-titre" title="${esc(p.titre)}">${esc(p.titre)}</td><td class="sf-aa-qui">${selectQui(p)}</td>`
      + `<td><span class="sf-aa-bas"><button type="button" class="${s.e === 'v' ? 'is-v' : ''}" data-a="poser" data-id="${+p.id}" data-e="v" data-f="v:${+p.id}" aria-pressed="${s.e === 'v'}" title="Déjà fait : coché d’office dans son app, avec la note">✓ Fait</button>`
      + `<button type="button" class="${s.e === 'x' ? 'is-x' : ''}" data-a="poser" data-id="${+p.id}" data-e="x" data-f="x:${+p.id}" aria-pressed="${s.e === 'x'}" title="Pas nécessaire : le point n’existe plus dans son app">✗ Non</button></span></td>`
      + `<td><input type="text" class="sf-aa-note" data-note="${+p.id}" data-f="n:${+p.id}" maxlength="255" value="${esc(s.n)}"${s.e ? '' : ' disabled'} placeholder="${s.e === 'v' ? 'Ex. signé le 12/10' : s.e === 'x' ? 'Ex. pas prévu dans ce projet' : ''}" aria-label="Note"></td></tr>`;
  }
  function corpsPts() {
    const q = plat(A.cherche.trim());
    const lignes = A.p.lignes || {};
    const h = Object.keys(lignes).map(lg => {
      const de = pointsA().filter(p => p.ligne === lg);
      const vus = de.filter(p => { const e = etatDe(p.id).e; return (A.filtre === 'tous' || (A.filtre === 'afaire' && !e) || A.filtre === e) && (!q || plat(p.titre).includes(q)); });
      if (!de.length || !vus.length) return '';
      return `<tr class="sf-aa-gl"><td colspan="4">${esc(lignes[lg])} · ${pluriel(de.length, 'point', 'points')}</td><td colspan="2" class="sf-aa-tout">`
        + [['v', 'tout ✓'], ['x', 'tout ✗'], ['', 'tout à faire']].map(([e, l]) => `<button type="button" class="linklike" data-a="tout" data-l="${esc(lg)}" data-e="${e}" data-f="t:${esc(lg)}:${e}">${l}</button>`).join('<span class="sf-mut"> · </span>')
        + '</td></tr>' + vus.map(lignePt).join('');
    }).join('');
    return h || '<tr><td colspan="6" class="sf-mut">Aucun point.</td></tr>';
  }
  function g2() {
    const eq = A.equipe || [];
    return '<h3 class="sf-aa-h">La date d’ouverture</h3>'
      + `<div class="sf-aa-ouv">${champ('Ouverture prévue', `<input type="date" id="aa-ouv" value="${esc(A.ouverture || '')}">`)}<span id="aa-ouvj">${ouvJ()}</span></div>`
      + '<div class="sf-aa-sep"></div><h3 class="sf-aa-h" title="✗ : le point n’existe plus dans son app (ni rappel ni retard). ✓ : il y est, coché d’office, avec la note.">Les points de ce dossier</h3>'
      + `<div class="sf-aa-ks" id="aa-k">${kpis()}</div>`
      + `<div class="sf-aa-fil"><span id="aa-fil">${filtres()}</span><span class="sf-d-esp"></span><input type="search" id="aa-cherche" class="sf-aa-cherche" placeholder="Chercher un point…" value="${esc(A.cherche)}" aria-label="Chercher un point"></div>`
      + `<div id="aa-passes">${passes()}</div>`
      + '<div class="sf-aa-tabw"><table class="sf-aa-tab"><colgroup><col style="width:56px"><col style="width:52px"><col><col style="width:150px"><col style="width:132px"><col style="width:170px"></colgroup>'
      + '<thead><tr><th>Date</th><th>J-</th><th>Point</th><th>Qui</th><th>État</th><th title="✓ : visible par le candidat dans son app · ✗ : pour l’équipe">Note</th></tr></thead>'
      + `<tbody id="aa-pts">${corpsPts()}</tbody></table></div>`
      + '<div class="sf-aa-sep"></div><h3 class="sf-aa-h" title="Ce contact s’affiche dans les Paramètres de son application">Son consultant</h3><div class="sf-aa-gr3">'
      + champ('Consultant référent', `<select id="aa-cons">${!eq.includes(A.consultant) ? `<option value="${esc(A.consultant)}">${esc(A.consultant || '—')}</option>` : ''}`
        + eq.map(n => `<option value="${esc(n)}"${n === A.consultant ? ' selected' : ''}>${esc(n)}</option>`).join('') + '</select>')
      + champ('E-mail affiché', `<input type="email" id="aa-cemail" maxlength="190" placeholder="celui de son compte" class="${A.cEmail.trim() && !emailOk(A.cEmail) ? 'is-ko' : ''}" value="${esc(A.cEmail)}">`)
      + champ('Téléphone affiché', `<input type="tel" id="aa-ctel" maxlength="40" placeholder="+32 …" value="${esc(A.cTel)}">`)
      + '</div>';
  }
  function etatForm(b) {
    const f = A.form[b.n];
    if (!f.nom.trim()) return ['à désigner', 'or'];
    if (changeForm(b.n)) return ['modifié', 'acc'];
    return b.source === 'reseau' ? ['du réseau', 'neutre'] : ['désigné', 'ok'];
  }
  function libEnvoiF() { const n = formateursAEnvoyer().length; return `Envoyer leur lien aux formateurs désignés ici qui ont un e-mail (${n})`; }
  function g3() {
    if (!A.fo) return `<h3 class="sf-aa-h">Qui forme et signe chaque bloc</h3><p class="error">${esc(A.foErr || 'Formation illisible.')}</p>`;
    if (!A.fo.cand) return '<h3 class="sf-aa-h">Qui forme et signe chaque bloc</h3><div class="vide">Ce dossier n’a pas de suivi de formation.</div>';
    const sans = blocsA().filter(b => !A.form[b.n].nom.trim()).length;
    return '<h3 class="sf-aa-h" title="L’onglet Compétences de son application : chaque formateur valide et signe ses blocs dans son application à lui">Qui forme et signe chaque bloc</h3>'
      + '<div class="sf-aa-tabw"><table class="sf-aa-tab"><colgroup><col><col style="width:104px"><col style="width:190px"><col style="width:200px"><col style="width:92px"></colgroup>'
      + '<thead><tr><th>Bloc</th><th>Phase</th><th>Formateur</th><th>E-mail du formateur</th><th></th></tr></thead><tbody>'
      + blocsA().map(b => {
        const i = A.fo.blocs.find(x => x.n === b.n) || {};
        const ph = PHASE[i.phase] || PHASE.pre;
        const f = A.form[b.n];
        const [lib, ton] = etatForm(b);
        return `<tr data-b="${+b.n}"><td class="sf-aa-titre" title="${esc(i.titre || '')}">${+b.n}. ${esc(i.titre || '')}<small>${esc(i.role || '')}</small></td>`
          + `<td><span class="sf-cd-bd sf-cd-bd--${ph[1]}" style="width:94px">${esc(ph[0])}</span></td>`
          + `<td><input type="text" list="aa-noms" data-fn="${+b.n}" maxlength="190" placeholder="à désigner" class="${f.nom.trim() ? '' : 'is-vide'}" value="${esc(f.nom)}" aria-label="Formateur du bloc ${+b.n}"></td>`
          + `<td><input type="email" data-fe="${+b.n}" maxlength="190" placeholder="e-mail" class="${f.email.trim() && !emailOk(f.email) ? 'is-ko' : ''}" value="${esc(f.email)}"${f.nom.trim() ? '' : ' disabled'} aria-label="E-mail du formateur du bloc ${+b.n}"></td>`
          + `<td><span class="sf-cd-bd sf-cd-bd--${ton}" style="width:84px" data-et="${+b.n}">${esc(lib)}</span></td></tr>`;
      }).join('') + '</tbody></table></div>'
      + `<datalist id="aa-noms">${[...new Set(A.fo.formateurs.map(f => f.nom).concat(blocsA().map(b => A.form[b.n].nom.trim())).filter(Boolean))].sort().map(n => `<option value="${esc(n)}"></option>`).join('')}</datalist>`
      + `<label class="sf-ap-chk sf-aa-envf"><input type="checkbox" id="aa-envf"${A.envoiF && formateursAEnvoyer().length ? ' checked' : ''}${formateursAEnvoyer().length ? '' : ' disabled'}> <span id="aa-envf-l">${esc(libEnvoiF())}</span></label>`
      + `<div class="sf-petit sf-mut" id="aa-sans">${sans ? pluriel(sans, 'bloc sans formateur', 'blocs sans formateur') + ' : « Formateur à désigner » dans son app.' : ''}</div>`;
  }
  function blocAcces(pin, lien) {
    return '<div class="sf-aa-acc">'
      + `<img class="sf-aa-qr" src="${esc(qrGif(lien, 6))}" alt="QR code" title="Le même QR code est imprimé en tête de l’annexe 1 « Rétro-planning de l’ouverture » du Guide pré-ouverture">`
      + `<div class="sf-aa-acc-x"><span class="sf-aa-lib">Code PIN du dossier</span><div class="sf-aa-pin">${esc(pinLu(pin))}</div>`
      + '<span class="sf-aa-lib">Lien direct (s’ouvre déjà connecté)</span>'
      + `<div class="sf-aa-lien"><span>${esc(lien)}</span><button type="button" class="btn btn--sm" data-a="copierLien">Copier</button></div>`
      + `<div class="sf-aa-acc-b"><button type="button" class="btn btn--sm" data-a="png">${SF.trait('telecharger')}QR code (PNG)</button>`
      + `<button type="button" class="btn btn--sm" data-a="a4">${SF.trait('imprimer')}Fiche d’accès A4</button></div></div></div>`
      + (String(lien).startsWith('/') ? `<div class="tag-warn sf-d-alerte sf-aa-al">${ALERTE}L’adresse publique du CRM n’est pas encore connue : le lien et le QR seront complets dès qu’elle sera transmise.</div>` : '');
  }
  function apercuHtml() {
    const ap = A.apercu;
    const c = ap ? SF.coutSms(ap.sms) : null;
    return `<div class="sf-aa-gr2"><div><span class="sf-aa-lib">E-mail (${LANGUE[A.lang]})</span><div class="sf-aa-msg${A.mail ? '' : ' is-off'}">${ap ? esc(`Objet : ${ap.objet}\n\n${ap.corps}`) : '…'}</div></div>`
      + `<div><span class="sf-aa-lib">SMS${c ? ' · ' + pluriel(c.parts, 'SMS', 'SMS') : ''}</span><div class="sf-aa-msg${A.sms ? '' : ' is-off'}">${ap ? esc(ap.sms) : '…'}</div></div></div>`;
  }
  function g4() {
    const prenom = A.v.dossier.nom.split(' ')[0];
    const tel = numero();
    const raisonSms = !SF.smsPret() ? 'SMS non configuré' : !A.tel.trim() ? 'aucun numéro' : !SF.mobile(tel) ? 'numéro fixe' : '';
    const titreSms = { 'SMS non configuré': SF.SMS_NON, 'aucun numéro': 'Pas de numéro (étape 1)', 'numéro fixe': 'Numéro fixe : pas de SMS' }[raisonSms];
    return '<h3 class="sf-aa-h">Son accès</h3>' + blocAcces(A.p.pin, A.p.lienDirect || '')
      + `<div class="sf-aa-sep"></div><h3 class="sf-aa-h">L’envoyer à ${esc(prenom)}</h3>`
      + `<label class="sf-ap-chk sf-aa-c"${emailOk(A.email) ? '' : ' title="Pas d’adresse e-mail lisible (étape 1)"'}><input type="checkbox" id="aa-mail"${A.mail ? ' checked' : ''}${emailOk(A.email) ? '' : ' disabled'}> E-mail à ${esc(A.email || '—')}</label>`
      + `<label class="sf-ap-chk sf-aa-c"${raisonSms ? ` title="${esc(titreSms)}"` : ''}><input type="checkbox" id="aa-sms"${A.sms ? ' checked' : ''}${raisonSms ? ' disabled' : ''}> SMS au ${esc(A.tel || '—')}`
      + (raisonSms ? `<span class="sf-petit sf-mut"> · ${raisonSms}</span>` : '') + '</label>'
      + `<div id="aa-apercu">${apercuHtml()}</div>`;
  }
  function gFini() {
    const nom = A.v.dossier.nom;
    return `<h3 class="sf-aa-h">L’application de ${esc(nom)} est réglée</h3>` + blocAcces(A.p.pin, A.p.lienDirect || '')
      + '<div class="sf-aa-sep"></div>'
      + A.fini.lignes.map(l => `<div class="sf-aa-bilan${l.ok ? '' : ' is-ko'}">${l.ok ? '<span class="sf-aa-ok">✓</span>' : ALERTE}${esc(l.t)}</div>`).join('');
  }
  /** L'aperçu de son application (étapes 1 à 3). */
  function telephone(onglet) {
    const fr = { fr: 'Mon ouverture', nl: 'Mijn opening', en: 'My opening' }[A.lang];
    let corps;
    if (onglet === 'retro') {
      const c = compte();
      const vus = pointsA().filter(p => etatDe(p.id).e !== 'x').map(p => ({ p, d: dateDe(p) }))
        .sort((a, b) => ((a.d || '9999') < (b.d || '9999') ? -1 : (a.d || '9999') > (b.d || '9999') ? 1 : 0)).slice(0, 7);
      corps = '<div class="sf-aa-tseg"><span class="is-on">Frise</span><span>Agenda</span><span>Documents</span></div>'
        + (A.ouverture ? `<div class="sf-petit sf-mut">Ouverture dans</div><div class="sf-aa-tj">J-${Math.max(0, ecart(aujIso(), A.ouverture))}</div>`
          + `<div class="sf-petit sf-mut">${esc(new Date(A.ouverture + 'T12:00:00').toLocaleDateString('fr-BE', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }))}</div>`
          : '<div class="sf-aa-tj sf-aa-tj--x">Date d’ouverture à fixer</div>')
        + (c.v || c.x ? `<div class="sf-petit sf-mut sf-aa-tn">${c.af} points à faire${c.v ? ` · ${c.v} déjà faits` : ''}</div>` : '')
        + vus.map(({ p, d }) => {
          const s = etatDe(p.id);
          return `<div class="sf-aa-tp${s.e === 'v' ? ' is-v' : ''}"><span class="sf-aa-tpd">${esc(d ? jm(d) : jDe('', p))}</span><span class="sf-aa-tpx">${s.e === 'v' ? '✓ ' : ''}${esc(p.titre)}`
            + (s.e === 'v' && s.n.trim() ? `<small>${esc(s.n)}</small>` : '') + '</span></div>';
        }).join('');
    } else {
      const cd = A.fo && A.fo.cand;
      corps = cd ? `<div class="sf-aa-tj">${+cd.valides}<span class="sf-mut">/${cd.blocs.length}</span></div><div class="sf-petit sf-mut">blocs validés</div>`
        + cd.blocs.slice(0, 7).map(b => {
          const i = A.fo.blocs.find(x => x.n === b.n) || {};
          const f = A.form[b.n].nom.trim();
          return `<div class="sf-aa-tp"><span class="sf-aa-tpx">${+b.n}. ${esc(i.titre || '')}<small class="${f ? '' : 'sf-d-acc'}">${esc(f || 'Formateur à désigner')}</small></span>`
            + `<span class="sf-cd-bd sf-cd-bd--${b.valideLe ? 'ok' : 'neutre'}" style="width:56px">${b.valideLe ? 'validé' : 'à venir'}</span></div>`;
        }).join('') : '<div class="vide">—</div>';
    }
    return '<span class="sf-aa-lib sf-aa-centre">' + (onglet === 'retro' ? 'Aperçu — Rétro-agenda' : 'Aperçu — Compétences') + '</span>'
      + `<div class="sf-aa-tel-ap"><div class="sf-aa-tt"><span class="sf-aa-logo" aria-hidden="true">A</span><span class="sf-aa-tt-x"><span>${esc(A.nom || 'L’Atelier By')}</span><small class="sf-mut">${esc(fr)}</small></span></div>`
      + `<div class="sf-aa-tc">${corps}</div><div class="sf-aa-tb"><span class="${onglet === 'retro' ? 'is-on' : ''}">Rétro-agenda</span><span class="${onglet === 'comp' ? 'is-on' : ''}">Compétences</span></div></div>`;
  }
  function recap() {
    const c = compte();
    const d = A.v.dossier;
    const designes = blocsA().filter(b => A.form[b.n].nom.trim()).length;
    const nF = formateursAEnvoyer().length;
    const lignes = [['Candidat', d.nom], ['Emplacement', d.ville || '—'], ['App', `${A.nom} · ${LANGUE[A.lang]}`],
      ['Ouverture', A.ouverture ? `${SF.fD(A.ouverture)} · J-${ecart(aujIso(), A.ouverture)}` : 'à fixer'],
      ['Points', `${c.af} à faire${c.v ? ` · ${c.v} ✓` : ''}${c.x ? ` · ${c.x} ✗` : ''}${A.ouverture ? '' : ' · à dater'}`], ['Consultant', A.consultant || '—'],
      ['Formateurs', A.fo && A.fo.cand ? `${designes} / ${blocsA().length} désignés${A.envoiF && nF ? ` · ${pluriel(nF, 'lien', 'liens')}` : ''}` : '—'],
      ['Accès', A.fini ? '—' : [A.mail ? 'e-mail' : '', A.sms ? 'SMS' : ''].filter(Boolean).join(' + ') || 'pas d’envoi']];
    return '<span class="sf-aa-lib sf-aa-centre">Récapitulatif</span><table class="sf-aa-recap"><colgroup><col style="width:104px"><col></colgroup><tbody>'
      + lignes.map(([a, b]) => `<tr><td class="sf-mut">${esc(a)}</td><td title="${esc(b)}">${esc(b)}</td></tr>`).join('') + '</tbody></table>';
  }
  function pied() {
    const dis = A.occupe ? ' disabled' : '';
    if (A.fini) return `<span class="sf-d-esp"></span><button type="button" class="btn" data-a="encore">Régler à nouveau</button><button type="button" class="btn btn--primary" data-a="retour">Retour au dossier</button>`;
    let h = A.etape === 1 ? `<button type="button" class="btn" data-a="annuler"${dis}>Annuler</button>` : `<button type="button" class="btn" data-a="precedent"${dis}>‹ Précédent</button>`;
    h += '<span class="sf-d-esp"></span>';
    if (A.etape === 3) h += `<button type="button" class="btn" data-a="plusTard"${dis} title="Garder les formateurs tels qu’ils sont ; ils se règlent plus tard dans Candidats en formation">Plus tard</button>`;
    if (A.etape < 4) h += `<button type="button" class="btn btn--primary" data-a="suivant"${peutSuivre() && !A.occupe ? '' : ' disabled'}>Suivant ›</button>`;
    else {
      h += `<button type="button" class="btn" data-a="sansEnvoi"${dis}>Enregistrer sans envoyer</button>`
        + `<button type="button" class="btn btn--primary" data-a="avecEnvoi" title="Rien n’est écrit avant ce bouton"${A.occupe || (!A.mail && !A.sms) ? ' disabled' : ''}>${A.occupe ? 'Enregistrement…' : 'Enregistrer et envoyer l’accès'}</button>`;
    }
    return h;
  }
  function rendreAssistant() {
    $('sf-aa-g').innerHTML = A.fini ? gFini() : [g1, g2, g3, g4][A.etape - 1]();
    $('sf-aa-d').innerHTML = A.fini || A.etape === 4 ? recap() : telephone(A.etape === 3 ? 'comp' : 'retro');
    majPied();
    if (A.etape === 4 && !A.fini) lireApercu();
  }
  const majDroite = () => { const el = $('sf-aa-d'); if (el) el.innerHTML = A.fini || A.etape === 4 ? recap() : telephone(A.etape === 3 ? 'comp' : 'retro'); };
  /** Le pied et le rail (boutons désactivés pendant l'enregistrement : la carte entière ne répond plus). */
  function majPied() {
    const el = $('sf-aa-pied'); if (el) el.innerHTML = pied();
    const r = $('sf-aa-rail'); if (r) r.innerHTML = rail();
    const c = document.querySelector('.sf-aa-carte'); if (c) c.classList.toggle('is-occupe', !!A.occupe);
  }
  /** Après un changement des points : le tableau (le contrôle actif retrouvé), les chiffres, l'alerte, l'aperçu. */
  function majPoints() {
    const t = $('aa-pts');
    if (t && !redessiner(t, corpsPts())) A.attente = true;
    const k = $('aa-k'); if (k) k.innerHTML = kpis();
    const f = $('aa-fil'); if (f) redessiner(f, filtres());
    const ps = $('aa-passes'); if (ps) ps.innerHTML = passes();
    majDroite();
  }
  function lireApercu() {
    const cle = [A.nom, A.consultant, A.lang, A.p.pin].join('|');
    if (A.apercu && A.apercuCle === cle) return;
    A.apercuCle = cle;
    const st = A;
    const q = new URLSearchParams({ prospect: A.v.dossier.nom, nom: A.nom, consultant: A.consultant, lang: A.lang, pin: A.p.pin || '' });
    SF.api('GET', '/countdown/apercu-acces?' + q.toString()).then(r => {
      if (st !== A || st.apercuCle !== cle) return;
      st.apercu = r;
      const el = $('aa-apercu'); if (el) el.innerHTML = apercuHtml();
    }, e => { if (st === A) SF.toast('Aperçu de l’accès illisible : ' + dire(e), true); });
  }

  /* --- les gestes ------------------------------------------------------------------------------------------------- */
  function allerEtape(k) {
    if (A.occupe || A.fini || k < 1 || k > 4 || (k > A.etape && !peutSuivre())) return;
    A.etape = k;
    rendreAssistant();
    const corps = document.querySelector('.app__body');
    if (corps) corps.scrollTop = 0;
  }
  const retourDossier = () => SF.aller('dossier?id=' + A.id);
  function poser(b) {
    const id = +b.dataset.id;
    const s = etatDe(id);
    s.e = s.e === b.dataset.e ? '' : b.dataset.e;
    majPoints();
  }
  function tout(b) {
    pointsA().filter(p => p.ligne === b.dataset.l).forEach(p => { etatDe(p.id).e = b.dataset.e; });
    majPoints();
  }
  async function enregistrer(envoyer) {
    if (A.occupe || A.fini) return;
    if (envoyer && A.mail && !emailOk(A.email)) { SF.toast('L’adresse e-mail du franchisé est illisible.', true); return; }
    if (A.cEmail.trim() && !emailOk(A.cEmail)) { SF.toast('L’e-mail affiché est illisible (étape 2).', true); return; }
    const mauvais = blocsA().find(b => A.form[b.n].email.trim() && !emailOk(A.form[b.n].email));
    if (mauvais) { SF.toast(`L’e-mail du formateur du bloc ${mauvais.n} est illisible (étape 3).`, true); return; }
    const st = A;
    const g = SF.gen();
    st.occupe = true;
    majPied();
    const lignes = [];
    const pid = st.p.projet.id;
    // 1. L'application : nom, langue, ouverture, consultant, contact affiché.
    const ch = champsChanges();
    if (Object.keys(ch).length) {
      const quoi = [];
      if ('nom' in ch) quoi.push('nom affiché');
      if ('lang' in ch) quoi.push('langue ' + LANGUE[ch.lang]);
      if ('ouverture' in ch) quoi.push(ch.ouverture ? 'ouverture le ' + SF.fD(ch.ouverture) + ' (les points se datent)' : 'date d’ouverture retirée');
      if ('consultant' in ch) quoi.push('consultant ' + (ch.consultant || '—'));
      if ('contactEmail' in ch || 'contactTel' in ch) quoi.push('contact affiché');
      try { st.p = await SF.api('PUT', '/countdown/projets/' + pid, ch); lignes.push({ ok: true, t: 'Application : ' + quoi.join(', ') + '.' }); }
      catch (e) { lignes.push({ ok: false, t: 'Application non enregistrée : ' + dire(e) }); }
    }
    // 2. Les points de CE dossier : ✓ fait, ✗ pas nécessaire, remis à faire ; qui ; la note.
    const n = { v: 0, x: 0, remis: 0, qui: 0, note: 0, ko: 0 };
    for (const p of pointsA().filter(changePoint)) {
      const s = etatDe(p.id);
      const b0 = st.base[p.id];
      const corps = {};
      if (s.e !== b0.e) corps.statut = s.e === 'v' ? 'done' : s.e === 'x' ? 'na' : 'todo';
      if (s.r !== b0.r || (s.r !== 'franchise' && s.c.trim() !== b0.c.trim())) { corps.resp = s.r; corps.respNom = s.r === 'franchise' ? '' : s.c.trim(); }
      if (s.n.trim() !== b0.n.trim()) corps.note = s.n.trim();
      try {
        await SF.api('PUT', '/countdown/points/' + p.id, corps);
        if (corps.statut === 'done') n.v++; else if (corps.statut === 'na') n.x++; else if (corps.statut) n.remis++;
        if (corps.resp) n.qui++;
        if ('note' in corps) n.note++;
      } catch (e) { n.ko++; }
    }
    if (n.v || n.x || n.remis || n.qui || n.note || n.ko) {
      const bits = [n.v ? pluriel(n.v, 'déjà fait', 'déjà faits') + ' (cochés dans son app)' : '', n.x ? pluriel(n.x, 'pas nécessaire', 'pas nécessaires') + ' (retirés de son app)' : '',
        n.remis ? pluriel(n.remis, 'remis à faire', 'remis à faire') : '', n.qui ? pluriel(n.qui, 'responsable changé', 'responsables changés') : '', n.note ? pluriel(n.note, 'note', 'notes') : ''].filter(Boolean);
      lignes.push({ ok: !n.ko, t: 'Points du dossier : ' + (bits.join(', ') || 'aucun') + (n.ko ? ` · ${n.ko} en échec` : '') + '.' });
    }
    // 3. Les formateurs : seulement ce qui a changé.
    const aEnvoyer = formateursAEnvoyer();
    let fOk = 0;
    let fKo = 0;
    for (const b of blocsA().filter(x => changeForm(x.n))) {
      const f = st.form[b.n];
      const corps = { prospect: st.v.dossier.nom, bloc: b.n, nom: f.nom.trim() };
      // L'e-mail part quand il est saisi ou quand il a été effacé ici (email '' explicite : le serveur l'efface).
      if (f.email.trim() || f.email.trim() !== st.depart[b.n].email) corps.email = f.email.trim();
      try { await SF.api('PUT', '/formation/formateur', corps); fOk++; } catch (e) { fKo++; }
    }
    if (fOk || fKo) lignes.push({ ok: !fKo, t: `Formateurs : ${pluriel(fOk, 'bloc enregistré', 'blocs enregistrés')}${fKo ? ` · ${fKo} en échec` : ''}.` });
    // 4. L'accès : e-mail et SMS au franchisé.
    if (envoyer && (st.mail || st.sms)) {
      try {
        const a = await SF.api('POST', `/countdown/projets/${pid}/acces`, { email: st.email.trim(), tel: st.tel.trim(), mail: st.mail, sms: st.sms });
        if (st.mail) lignes.push({ ok: a.mail === 'ok', t: a.mail === 'ok' ? `E-mail parti à ${st.email.trim()}.` : `E-mail non parti : ${a.mail}.` });
        if (st.sms) lignes.push({ ok: a.sms === 'ok', t: a.sms === 'ok' ? `SMS parti au ${st.tel.trim()}.` : `SMS non parti : ${a.sms}.` });
        if (a.avertissement) lignes.push({ ok: false, t: a.avertissement });
      } catch (e) { lignes.push({ ok: false, t: 'Accès non envoyé : ' + dire(e) }); }
    } else lignes.push({ ok: true, t: 'Accès pas envoyé (« Envoyer l’accès » sur le dossier ou dans Candidats en formation).' });
    // 5. Les liens des formateurs désignés ici.
    if (st.envoiF && aEnvoyer.length) {
      let ok = 0;
      for (const nom of aEnvoyer) { try { await SF.api('POST', '/formation/envoyer', { role: 'f', nom }); ok++; } catch (e) { /* compté */ } }
      lignes.push({ ok: ok === aEnvoyer.length, t: `Liens des formateurs : ${ok} / ${aEnvoyer.length} envoyé${ok > 1 ? 's' : ''}.` });
    }
    if (!lignes.length) lignes.push({ ok: true, t: 'Rien n’a changé.' });
    try { st.p = await SF.api('GET', '/countdown/projets/' + pid); } catch (e) { /* le PIN et le lien d'avant restent */ }
    st.occupe = false;
    st.fini = { lignes };
    if (st !== A || !SF.encore(g)) return;
    rendreAssistant();
  }
  function telechargerPng() {
    const lien = A.p.lienDirect || '';
    const img = new Image();
    img.onload = () => {
      const c = document.createElement('canvas');
      c.width = img.width; c.height = img.height;
      const x = c.getContext('2d');
      x.imageSmoothingEnabled = false;
      x.drawImage(img, 0, 0);
      const a = document.createElement('a');
      a.href = c.toDataURL('image/png');
      a.download = `QR - ${A.nom || A.v.dossier.nom}.png`;
      document.body.appendChild(a); a.click(); a.remove();
    };
    img.onerror = () => SF.toast('QR code illisible.', true);
    img.src = qrGif(lien, 12);
  }
  function imprimerA4() {
    const lien = A.p.lienDirect || '';
    const w = window.open('', '_blank', 'width=820,height=1000');
    if (!w) { SF.toast('La fenêtre d’impression a été bloquée par le navigateur.', true); return; }
    const logo = new URL('img/logo.png', SF.ICI).href;
    const nl = A.lang === 'nl';
    const T = nl ? { t: 'Uw openingsapp', s: 'Retroplanning, agenda en opleiding', scan: 'Scan deze QR-code met uw telefoon', pin: 'Pincode', adr: 'Of open', aj: 'Kies daarna « Zet op beginscherm » om de herinneringen te ontvangen.' }
      : { t: 'Votre application d’ouverture', s: 'Rétro-planning, agenda et formation', scan: 'Scannez ce code QR avec votre téléphone', pin: 'Code PIN', adr: 'Ou ouvrez', aj: 'Choisissez ensuite « Ajouter à l’écran d’accueil » pour recevoir les rappels.' };
    w.document.write(`<!doctype html><html lang="${nl ? 'nl' : 'fr'}"><head><meta charset="utf-8"><title>${esc(A.nom)}</title><style>
@page{size:A4;margin:18mm}body{font-family:Gotham,'Helvetica Neue',Arial,sans-serif;color:#1c1a17;text-align:center;margin:0}
img.l{height:16mm;margin:6mm 0 10mm}h1{font-weight:400;font-size:24pt;margin:0 0 2mm}p.s{color:#7a736a;margin:0 0 12mm;font-size:12pt}
img.q{width:80mm;height:80mm;image-rendering:pixelated}.k{color:#7a736a;font-size:11pt;margin-top:8mm}.pin{font-size:34pt;letter-spacing:.08em;margin:2mm 0 8mm;color:#8D1D2C}
.u{font-size:11pt;word-break:break-all}.n{margin-top:10mm;font-size:12pt}.aj{color:#5c5852;font-size:10.5pt;margin-top:4mm}</style></head><body>
<img class="l" src="${esc(logo)}" alt=""><h1>${T.t}</h1><p class="s">${esc(A.nom)} · ${T.s}</p>
<img class="q" src="${qrGif(lien, 10)}" alt="QR"><div class="k">${T.scan}</div>
<div class="k">${T.pin}</div><div class="pin">${esc(pinLu(A.p.pin))}</div><div class="u">${T.adr} : ${esc(lien)}</div>
<div class="n">${esc(A.v.dossier.nom)}</div><div class="aj">${T.aj}</div>
<script>window.onload=function(){setTimeout(function(){window.print()},300)}<\/script></body></html>`);
    w.document.close();
  }
  const ACT_ASSISTANT = {
    etape: b => allerEtape(+b.dataset.k),
    suivant: () => allerEtape(A.etape + 1),
    precedent: () => allerEtape(A.etape - 1),
    plusTard: () => { blocsA().forEach(b => { A.form[b.n] = Object.assign({}, A.depart[b.n]); }); allerEtape(4); },
    annuler: () => retourDossier(),   // des changements non enregistrés : SF.retenir demande confirmation
    retour: retourDossier,
    encore: () => SF.aller(location.hash),
    lang: b => { A.lang = b.dataset.l; A.apercu = null; redessiner($('sf-aa-g'), g1()); majDroite(); },
    poser, tout,
    filtreP: b => { A.filtre = b.dataset.k; majPoints(); },
    copierLien: () => SF.copier(A.p.lienDirect || '', 'Lien copié.'),
    png: telechargerPng,
    a4: imprimerA4,
    sansEnvoi: () => enregistrer(false),
    avecEnvoi: () => enregistrer(true),
  };

  // Les saisies : l'état d'abord, puis ce qui en dépend — jamais le champ lui-même.
  const dansAssistant = el => !!(A && el && el.closest && el.closest('.sf-aa'));
  // Chrome rend une date valide à chaque segment tapé (« 0002-01-15 ») : une année avant 1900 n'est pas une date complète.
  const dateValeur = el => { if (el.validity && el.validity.badInput) return null; const v = el.value; return v === '' || (/^\d{4}-\d{2}-\d{2}$/.test(v) && +v.slice(0, 4) >= 1900) ? v : null; };
  document.addEventListener('input', e => {
    const el = e.target;
    if (!dansAssistant(el) || A.occupe || A.fini) return;
    if (el.id === 'aa-nom') { A.nom = el.value; majDroite(); majPied(); return; }
    if (el.id === 'aa-email') { A.email = el.value; A.mail = emailOk(el.value); el.classList.toggle('is-ko', !!el.value.trim() && !emailOk(el.value)); return; }
    if (el.id === 'aa-tel') { A.tel = el.value; if (!mobileOk()) A.sms = false; const b = $('aa-telb'); if (b) b.innerHTML = badgeTel(numero()); return; }
    if (el.id === 'aa-ouv') {
      const v = dateValeur(el);
      if (v === null) return;
      A.ouverture = v;
      const j = $('aa-ouvj'); if (j) j.innerHTML = ouvJ();
      majPoints();
      return;
    }
    if (el.id === 'aa-cherche') { A.cherche = el.value; const t = $('aa-pts'); if (t) redessiner(t, corpsPts()); return; }
    if (el.dataset.note) { etatDe(+el.dataset.note).n = el.value; majDroite(); return; }
    if (el.id === 'aa-cemail') { A.cEmail = el.value; el.classList.toggle('is-ko', !!el.value.trim() && !emailOk(el.value)); return; }
    if (el.id === 'aa-ctel') { A.cTel = el.value; return; }
    if (el.dataset.fn) {
      const n = +el.dataset.fn;
      const f = A.form[n];
      f.nom = el.value;
      const tr = el.closest('tr');
      const me = tr.querySelector('[data-fe]');
      // L'e-mail d'un formateur connu se reprend (comme au CRM) tant que le champ est vide.
      if (!f.email.trim()) { const k = (A.fo.formateurs || []).find(x => plat(x.nom) === plat(el.value.trim())); if (k && k.email) { f.email = k.email; me.value = k.email; } }
      me.disabled = !f.nom.trim();
      el.classList.toggle('is-vide', !f.nom.trim());
      majForm(n);
      return;
    }
    if (el.dataset.fe) { const n = +el.dataset.fe; A.form[n].email = el.value; el.classList.toggle('is-ko', !!el.value.trim() && !emailOk(el.value)); majForm(n); }
  });
  /** Un formateur changé : son état, le compte des liens à envoyer, les blocs sans formateur, l'aperçu (sur place). */
  function majForm(n) {
    const b = blocsA().find(x => x.n === n);
    const et = document.querySelector(`[data-et="${n}"]`);
    if (b && et) { const [lib, ton] = etatForm(b); et.textContent = lib; et.className = `sf-cd-bd sf-cd-bd--${ton}`; }
    const l = $('aa-envf-l'); if (l) l.textContent = libEnvoiF();
    const cb = $('aa-envf'); if (cb) { const n = formateursAEnvoyer().length; cb.disabled = !n; cb.checked = !!n && A.envoiF; }
    const sans = blocsA().filter(x => !A.form[x.n].nom.trim()).length;
    const s = $('aa-sans'); if (s) s.textContent = sans ? pluriel(sans, 'bloc sans formateur', 'blocs sans formateur') + ' : « Formateur à désigner » dans son app.' : '';
    majDroite();
  }
  document.addEventListener('change', e => {
    const el = e.target;
    if (!dansAssistant(el) || A.occupe || A.fini) return;
    if (el.dataset.qr) {
      const s = etatDe(+el.dataset.qr);
      s.r = el.value;
      if (s.r === 'franchise') s.c = '';
      majPoints();
    } else if (el.dataset.qc) etatDe(+el.dataset.qc).c = el.value;
    else if (el.id === 'aa-cons') { A.consultant = el.value; A.apercu = null; majPoints(); }
    else if (el.id === 'aa-envf') A.envoiF = el.checked;
    else if (el.id === 'aa-mail' || el.id === 'aa-sms') {
      A[el.id === 'aa-mail' ? 'mail' : 'sms'] = el.checked;
      const ap = $('aa-apercu'); if (ap) ap.innerHTML = apercuHtml();
      majDroite(); majPied();
    }
  });
  // Échap (comme au CRM) : dans un champ, quitte le champ ; sinon ferme l'assistant (confirmation s'il reste des changements).
  // Une fenêtre ouverte passe d'abord (sf.js la ferme et marque la touche).
  document.addEventListener('keydown', e => {
    if (e.key !== 'Escape' || e.defaultPrevented || !A || !$('sf-aa-g')) return;
    const t = e.target;
    if (t && t.matches && t.matches('input, textarea, select')) { t.blur(); return; }
    if (A.occupe) return;
    e.preventDefault();
    retourDossier();
  });
  document.addEventListener('focusout', () => {
    setTimeout(() => {
      if (!A || !A.attente) return;
      const t = $('aa-pts');
      if (t && redessiner(t, corpsPts())) A.attente = false;
    }, 0);
  });

  SF.vue('application', params => {
    const id = parseInt(params.get('id') || '', 10);
    F = null; M = null; GRAND = null; A = null;
    if (!(id > 0)) { $('page').innerHTML = '<div class="vide">Aucun dossier choisi.</div>'; return; }
    const g = SF.gen();
    return SF.api('GET', '/dossiers/' + id).then(v => {
      if (!SF.encore(g)) return;
      const d = v.dossier;
      const cd = v.countdown;
      const sous = `<div class="sf-aa-sous sf-petit sf-mut"><a class="sf-cd-lien" href="${SF.lien('dossier', { id })}">‹ ${esc(d.nom)}</a>${cd && cd.nom ? ' · ' + esc(cd.nom) : d.ville ? ' · L’Atelier By ' + esc(d.ville) : ''}</div>`;
      if (!cd) {
        SF.ACT = {};
        $('page').innerHTML = sous + '<div class="card"><span class="sf-cd-bd sf-cd-bd--or sf-aa-acreer" title="Le countdown se crée au passage de relais du CRM">Countdown à créer</span></div>';
        return;
      }
      const st = { id, v };
      return Promise.all([
        SF.api('GET', '/countdown/projets/' + cd.id),
        SF.api('GET', '/formation/suivi').then(r => ({ blocs: r.blocs || [], formateurs: r.formateurs || [], cand: (r.candidats || []).find(c => c.nom === d.nom) || null }),
          e => { st.foErr = 'Formation illisible : ' + dire(e); return null; }),
        SF.api('GET', '/equipe').then(r => (r.equipe || []).map(m => m.nom).filter(Boolean), () => []),
      ]).then(([p, fo, equipe]) => {
        if (!SF.encore(g)) return;
        const pr = p.projet;
        const en = p.envoi || {};
        Object.assign(st, {
          p, fo, equipe, etape: 1, occupe: false, fini: null, attente: false, filtre: 'tous', cherche: '', apercu: null, apercuCle: '',
          nom: pr.nom, lang: pr.lang || (['fr', 'nl', 'en'].includes(d.lang) ? d.lang : 'fr'), email: en.email || d.email || '', tel: en.tel || d.telephone || '',
          ouverture: pr.ouverture || '', consultant: pr.consultant || '', cEmail: pr.contactEmail || '', cTel: pr.contactTel || '',
          etats: {}, base: {}, form: {}, depart: {}, envoiF: true,
        });
        st.orig = { nom: st.nom, lang: st.lang, ouverture: st.ouverture, consultant: st.consultant, cEmail: st.cEmail, cTel: st.cTel };
        (p.points || []).filter(x => x.type !== 'J').forEach(x => { st.etats[x.id] = etatPoint(x); st.base[x.id] = etatPoint(x); });
        (fo && fo.cand ? fo.cand.blocs : []).forEach(b => { st.form[b.n] = { nom: b.formateur || '', email: b.email || '' }; st.depart[b.n] = { nom: b.formateur || '', email: b.email || '' }; });
        st.mail = emailOk(st.email);
        A = st;
        st.sms = mobileOk();
        // Quitter l'assistant (lien « ‹ nom », rail, Échap, Annuler) avec des changements non enregistrés : confirmation.
        SF.retenir(() => A === st && !st.fini && modifie());
        SF.ACT = ACT_ASSISTANT;
        $('page').innerHTML = `<div class="sf-aa">${sous}<section class="card sf-aa-carte"><div class="sf-aa-rail" id="sf-aa-rail"></div>`
          + '<div class="sf-aa-corps"><div class="sf-aa-g" id="sf-aa-g"></div><aside class="sf-aa-d" id="sf-aa-d"></aside></div>'
          + '<div class="sf-aa-pied" id="sf-aa-pied"></div></section></div>';
        rendreAssistant();
      });
    }, e => {
      if (e.status === 404 && SF.encore(g)) { $('page').innerHTML = '<div class="vide">Ce dossier n’existe pas.</div>'; return; }
      throw e;
    });
  }, { large: true });
})();
