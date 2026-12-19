/* La page d'un participant d'une visio (18/12/2026, docs/maquettes/visio-sujets, écrans 3 et 3b). Une lecture :
 * GET ../api/cockpit/visio/reunion?j= ; deux écritures : POST …/visio/reunion/demande (le formulaire du helpdesk du
 * dashboard, ses cinq champs tels quels) et …/visio/reunion/photo-visio (une photo à envoyer avant la visio). Pendant la
 * visio, le formulaire passe en haut ; elle relit la page toutes les 60 secondes pour voir arriver les sujets.
 * Français et néerlandais (18/12/2026, Sam : « traduire la page du lien en néerlandais ») : la langue que le serveur donne
 * (celle du magasin, le français au consultant), « FR · NL » en haut la change ; le choix est gardé par le navigateur et
 * envoyé au serveur (?l=, « l » des envois), qui traduit ses propres textes (jour, domaines, statuts, photos, refus). */
(function () {
  'use strict';
  const API = '../api/cockpit';
  const J = new URLSearchParams(location.search).get('j') || '';
  const $ = document.getElementById('rv');
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fD = d => d ? String(d).slice(8, 10) + '/' + String(d).slice(5, 7) : '';
  const ST = { NEW: 'ko', IN_PROGRESS: 'att', RESOLVED: 'ok', CLOSED: 'ok', CANCELLED: '' };
  const T = {
    fr: { charge: 'Lecture de la visio…', lien: 'Ce lien n’est pas (ou plus) valable. Demandez-le à votre consultant.', muet: 'La visio ne se lit pas pour l’instant. Réessayez dans un moment.',
      incomplet: 'Ce lien est incomplet. Ouvrez-le depuis le courriel reçu.', incertain: 'Pas de réponse du serveur : issue incertaine. Relisez la page avant de recommencer.',
      visio: 'Visio', arrive: 'arrivé à ', ajoutePar: 'ajouté par ', demandeLe: 'demandé le ', repondu: 'répondu', prevue: 'réponse prévue d’ici le ', pasRep: 'pas encore de réponse',
      repBureau: 'Réponse du bureau', formT: 'Une demande au bureau', labSujet: 'Le sujet', labTitre: 'Le titre', labDemande: 'La demande',
      phDemande: 'La demande : ce qui se passe, ce dont vous avez besoin', labPhotos: 'Photos', facult: 'facultatif · 4 au plus', retirer: 'Retirer', ajouter: '+ Ajouter',
      labPassage: 'Un passage du consultant ?', passOui: 'Oui, à la prochaine visite', passNon: 'Non, une réponse suffit', envoi: 'Envoi…', envoyer: 'Envoyer au bureau',
      formNote: 'elle part au helpdesk et devient un sujet de cette visio ; la réponse revient ici et dans le dashboard', lienPerso: 'votre lien personnel',
      enCours: 'La visio est en cours', depuis: (h, f) => 'depuis ' + h + ', jusqu’à ' + f, revenir: 'Revenir à la visio ↗', avec: 'avec ', participants: 'Participants : ',
      terminee: 'La visio est terminée.', rejoindre: 'Rejoindre la visio ↗', lienArrive: 'Le lien de la visio arrive par courriel.',
      cr: 'Le compte rendu', crEnvoye: d => 'Envoyé le ' + d + ' à chaque participant.', pdf: 'Le PDF', fait: 'fait', avantLe: 'avant le ', parFr: 'par le franchiseur · ',
      aucuneAction: 'Aucune action décidée.', sujetsT: 'Les sujets de la réunion', nSujets: n => n + ' sujet' + (n > 1 ? 's' : ''),
      sujetsDe: m => 'les demandes de ' + m + ' au bureau, et celles ajoutées pour la visio', aucunSujet: 'Aucun sujet pour l’instant : posez le vôtre ci-dessous.', aucunSujetSeul: 'Aucun sujet pour l’instant.',
      pvT: 'Photos à envoyer avant la visio', recues: (r, n) => r + ' reçue' + (r > 1 ? 's' : '') + ' sur ' + n, ouvrir: 'Ouvrir ▾', recue: 'reçue', envPhoto: 'Envoyer la photo',
      apres: 'Après la visio : le compte rendu en PDF arrive ici et dans votre boîte ; vos actions sont dans votre plan d’action, avec leur échéance.',
      illisible: 'Cette photo ne se lit pas.', photoOk: 'Photo reçue, merci.', refusee: 'Refusée', sansRep: 'sans réponse', choisir: 'Choisissez le sujet de la demande.',
      requis: 'Le titre et la demande sont requis.', envoyee: ref => 'Envoyée au bureau' + (ref ? ' · ' + ref : '') + ' : elle est dans les sujets de la visio.' },
    nl: { charge: 'De videoconferentie wordt geladen…', lien: 'Deze link is niet (meer) geldig. Vraag hem aan uw consultant.', muet: 'De videoconferentie kan nu niet geladen worden. Probeer het straks opnieuw.',
      incomplet: 'Deze link is onvolledig. Open hem vanuit de ontvangen e-mail.', incertain: 'Geen antwoord van de server: onzeker of het gelukt is. Herlaad de pagina voor u het opnieuw probeert.',
      visio: 'Videoconferentie', arrive: 'binnengekomen om ', ajoutePar: 'toegevoegd door ', demandeLe: 'gevraagd op ', repondu: 'beantwoord', prevue: 'antwoord verwacht tegen ', pasRep: 'nog geen antwoord',
      repBureau: 'Antwoord van het kantoor', formT: 'Een vraag aan het kantoor', labSujet: 'Het onderwerp', labTitre: 'De titel', labDemande: 'De vraag',
      phDemande: 'De vraag: wat er gebeurt, wat u nodig hebt', labPhotos: 'Foto’s', facult: 'optioneel · maximaal 4', retirer: 'Verwijderen', ajouter: '+ Toevoegen',
      labPassage: 'Een bezoek van de consultant?', passOui: 'Ja, bij het volgende bezoek', passNon: 'Nee, een antwoord volstaat', envoi: 'Verzenden…', envoyer: 'Naar het kantoor sturen',
      formNote: 'ze gaat naar de helpdesk en wordt een onderwerp van deze videoconferentie; het antwoord komt hier en in het dashboard', lienPerso: 'uw persoonlijke link',
      enCours: 'De videoconferentie is bezig', depuis: (h, f) => 'sinds ' + h + ', tot ' + f, revenir: 'Terug naar de videoconferentie ↗', avec: 'met ', participants: 'Deelnemers: ',
      terminee: 'De videoconferentie is afgelopen.', rejoindre: 'Naar de videoconferentie ↗', lienArrive: 'De link van de videoconferentie komt per e-mail.',
      cr: 'Het verslag', crEnvoye: d => 'Op ' + d + ' naar elke deelnemer verstuurd.', pdf: 'De pdf', fait: 'gedaan', avantLe: 'vóór ', parFr: 'door de franchisegever · ',
      aucuneAction: 'Geen acties beslist.', sujetsT: 'De onderwerpen van de vergadering', nSujets: n => n + (n === 1 ? ' onderwerp' : ' onderwerpen'),
      sujetsDe: m => 'de vragen van ' + m + ' aan het kantoor, en die toegevoegd voor de videoconferentie', aucunSujet: 'Nog geen onderwerp: stel hieronder uw vraag.', aucunSujetSeul: 'Nog geen onderwerp.',
      pvT: 'Foto’s om te sturen vóór de videoconferentie', recues: (r, n) => r + ' ontvangen op ' + n, ouvrir: 'Openen ▾', recue: 'ontvangen', envPhoto: 'Foto sturen',
      apres: 'Na de videoconferentie: het verslag in pdf komt hier en in uw mailbox; uw acties staan in uw actieplan, met hun deadline.',
      illisible: 'Deze foto kan niet gelezen worden.', photoOk: 'Foto ontvangen, bedankt.', refusee: 'Geweigerd', sansRep: 'zonder antwoord', choisir: 'Kies het onderwerp van de vraag.',
      requis: 'De titel en de vraag zijn verplicht.', envoyee: ref => 'Naar het kantoor gestuurd' + (ref ? ' · ' + ref : '') + ': ze staat bij de onderwerpen van de videoconferentie.' },
  };
  // Le choix « FR · NL » de la personne, gardé ; sans lui, la langue que le serveur donne (avant sa réponse : celle du navigateur).
  let choix = null; try { choix = localStorage.getItem('rv-langue'); } catch (e) { /* stockage refusé */ }
  if (!T[choix]) { choix = null; }
  let LG = choix || (/^nl/i.test(navigator.language || '') ? 'nl' : 'fr'); let L = T[LG];
  const langue = l => { LG = T[l] ? l : 'fr'; L = T[LG]; document.documentElement.lang = LG; };
  langue(LG);
  let D = null;
  // Le formulaire, gardé entre deux relectures : on n'efface jamais ce que la personne écrit.
  const F = { domaine: '', titre: '', description: '', photos: [], passage: null, busy: false, msg: null, ko: false };
  const P = { busy: null, msg: null, ko: false };

  const idClient = () => {
    const c = window.crypto; let h = '';
    if (c && typeof c.getRandomValues === 'function') { c.getRandomValues(new Uint8Array(16)).forEach(o => { h += (o + 256).toString(16).slice(1); }); }
    else { while (h.length < 32) { h += Math.floor(Math.random() * 0x100000000).toString(16).padStart(8, '0'); } }
    return 'rv-' + h.slice(0, 32);
  };
  function lire() {
    return fetch(API + '/visio/reunion?j=' + encodeURIComponent(J) + (choix ? '&l=' + choix : ''), { headers: { Accept: 'application/json' } })
      .then(r => r.json().then(j => ({ ok: r.ok, status: r.status, j }), () => ({ ok: false, status: r.status, j: null })), () => ({ ok: false, status: 0, j: null }));
  }
  function poster(path, corps) {
    return fetch(API + path, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(Object.assign({ j: J, l: LG }, corps)) })
      .then(r => r.json().catch(() => ({ error: 'HTTP ' + r.status })), () => ({ error: L.incertain, incertain: true }));
  }
  /** Une photo réduite (1 600 px au plus, JPEG), comme Mon suivi. */
  function reduire(fichier) {
    return new Promise(ok => {
      const lecteur = new FileReader();
      lecteur.onload = () => { const img = new Image(); img.onload = () => {
        const k = Math.min(1, 1600 / Math.max(img.width, img.height)); const c = document.createElement('canvas');
        c.width = Math.round(img.width * k); c.height = Math.round(img.height * k); c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        ok(c.toDataURL('image/jpeg', 0.82)); }; img.onerror = () => ok(null); img.src = lecteur.result; };
      lecteur.onerror = () => ok(null); lecteur.readAsDataURL(fichier);
    });
  }

  function charger() {
    lire().then(r => {
      if (r.status === 403) { $.innerHTML = '<div class="rv-carte"><p class="rv-mu" style="margin:0">' + esc(L.lien) + '</p></div>'; return; }
      if (!r.ok || !r.j) { if (!D) { $.innerHTML = '<div class="rv-carte rv-mu">' + esc(L.muet) + '</div>'; } return; }
      D = r.j; langue(choix || D.langue || LG); document.title = L.visio + ' · ' + D.visite.magasin; dessiner();
    });
  }

  function sujetHtml(s) {
    const meta = [s.domaineNom, s.ref && s.ref !== 'nouveau' ? s.ref : '',
      s.arrive ? L.arrive + s.arrive + (s.par ? ' · ' + s.par : '') : s.ajoutPar ? L.ajoutePar + s.ajoutPar : s.cree ? L.demandeLe + fD(s.cree) : ''].filter(Boolean).join(' · ');
    const sous = s.reponse ? L.repondu : (s.echeance && s.statut !== 'RESOLVED' ? L.prevue + fD(s.echeance) : (s.statut === 'NEW' ? L.pasRep : ''));
    return `<div class="rv-sj"><div><div class="m">${esc(meta)}</div><div class="t">${esc(s.titre)}</div>${s.description ? `<div class="q">${esc(s.description)}</div>` : ''}</div>
      <div class="s"><span class="${ST[s.statut] || ''}">${esc(s.statutNom)}</span>${sous ? `<small>${esc(sous)}</small>` : ''}</div>
      ${s.reponse ? `<div class="rep"><small>${esc(L.repBureau)}${s.reponseLe ? ' · ' + esc(fD(s.reponseLe)) : ''}</small>${esc(s.reponse)}</div>` : ''}</div>`;
  }

  function formHtml(enHaut) {
    const doms = Object.keys(D.domaines || {});
    return `<div class="rv-form"${enHaut ? ' style="margin-top:0;padding-top:0;border-top:none"' : ''}><h3>${esc(L.formT)}</h3>
      <div class="rv-lab">${esc(L.labSujet)}</div><div class="rv-choix">${doms.map(k => `<button type="button" data-dom="${esc(k)}" class="${F.domaine === k ? 'on' : ''}">${esc(D.domaines[k])}</button>`).join('')}</div>
      <div class="rv-lab">${esc(L.labTitre)}</div><input type="text" id="rv-titre" maxlength="190" placeholder="${esc(L.labTitre)}" value="${esc(F.titre)}">
      <div class="rv-lab">${esc(L.labDemande)}</div><textarea id="rv-desc" placeholder="${esc(L.phDemande)}">${esc(F.description)}</textarea>
      <div class="rv-lab">${esc(L.labPhotos)} <i>${esc(L.facult)}</i></div>
      <div class="rv-photos">${F.photos.map((p, i) => `<div class="ph"><img src="${p}" alt=""><button type="button" data-retirer="${i}" aria-label="${esc(L.retirer)}">✕</button></div>`).join('')}
        ${F.photos.length < 4 ? `<label class="aj">${esc(L.ajouter)}<input type="file" accept="image/*" multiple id="rv-ph"></label>` : ''}</div>
      <div class="rv-lab">${esc(L.labPassage)}</div>
      <div class="rv-choix"><button type="button" data-passage="1" class="${F.passage === true ? 'on' : ''}">${esc(L.passOui)}</button><button type="button" data-passage="0" class="${F.passage === false ? 'on' : ''}">${esc(L.passNon)}</button></div>
      <div class="rv-env"><button type="button" class="rv-btn${enHaut ? ' prim' : ''}" id="rv-envoyer" ${F.busy ? 'disabled' : ''}>${esc(F.busy ? L.envoi : L.envoyer)}</button>
        ${F.msg ? `<span class="rv-msg ${F.ko ? 'ko' : 'ok'}">${esc(F.msg)}</span>` : `<span class="rv-mu">${esc(L.formNote)}</span>`}</div></div>`;
  }

  function dessiner() {
    const v = D.visite;
    const parts = (D.participants || []).map(p => p.nom).join(', ');
    const lg = Object.keys(T).map(k => `<button type="button" data-lg="${k}" class="${k === LG ? 'on' : ''}" aria-pressed="${k === LG}">${k.toUpperCase()}</button>`).join('<span aria-hidden="true">·</span>');
    let h = `<div class="rv-hd"><img src="../assets/img/logo.png" alt="L'Atelier by"><div><h1>${esc(L.visio)} · ${esc(v.magasin)}</h1><small>${esc(L.lienPerso)} · ${esc(D.moi.nom)}</small></div><div class="rv-lg">${lg}</div></div>`;
    if (v.enCours && !v.terminee) {
      h += `<div class="rv-carte rv-encours"><span><b>${esc(L.enCours)}</b> · ${esc(L.depuis(v.heure, v.fin))}</span>${v.lien ? `<a class="rv-btn prim" href="${esc(v.lien)}" target="_blank" rel="noopener">${esc(L.revenir)}</a>` : ''}</div>`;
      if (D.formulaire) { h += `<div class="rv-carte">${formHtml(true)}</div>`; }
    } else {
      h += `<div class="rv-carte rv-quand"><div><b class="d">${esc(v.jour.charAt(0).toUpperCase() + v.jour.slice(1))} · ${esc(v.heure)}</b>
        <div class="rv-mu">${esc([v.type, v.duree + ' min', v.consultant ? L.avec + v.consultant : ''].filter(Boolean).join(' · '))}</div>
        <div class="rv-mu">${esc(L.participants + parts)}</div></div>
        ${v.terminee ? `<span class="rv-mu">${esc(L.terminee)}</span>` : v.lien ? `<a class="rv-btn prim" href="${esc(v.lien)}" target="_blank" rel="noopener">${esc(L.rejoindre)}</a>` : `<span class="rv-mu">${esc(L.lienArrive)}</span>`}</div>`;
    }
    if (v.crEnvoyeLe) {
      const A = D.actions || [];
      h += `<div class="rv-carte"><h2>${esc(L.cr)}</h2><p class="rv-mu" style="margin:0 0 6px">${esc(L.crEnvoye(fD(v.crEnvoyeLe)))} <a href="${API}/visio/reunion/pdf?j=${encodeURIComponent(J)}" target="_blank" rel="noopener">${esc(L.pdf)}</a></p>
        ${A.length ? A.map(a => `<div class="rv-act"><span class="n">${esc(a.numero)} · ${esc(a.priorite)}</span><span>${esc(a.titre)}</span><span class="e ${a.etat === 'fait' ? 'ok' : ''}">${esc(a.etat === 'fait' ? L.fait : (a.echeance ? L.avantLe + fD(a.echeance) : ''))}</span>
          <small>${esc(a.pour === 'franchiseur' ? L.parFr + a.qui : a.qui)}</small></div>`).join('') : `<p class="rv-mu">${esc(L.aucuneAction)}</p>`}</div>`;
    }
    const S = D.sujets || [];
    h += `<div class="rv-carte"><h2>${esc(L.sujetsT)}</h2><div class="rv-mu">${esc(L.nSujets(S.length) + ' · ' + L.sujetsDe(v.magasin))}</div>
      ${D.erreur ? `<div class="rv-mu ko" style="margin-top:6px">${esc(D.erreur)}</div>` : ''}
      ${S.length ? S.map(sujetHtml).join('') : `<p class="rv-mu">${esc(D.formulaire ? L.aucunSujet : L.aucunSujetSeul)}</p>`}
      ${D.formulaire && !(v.enCours && !v.terminee) ? formHtml(false) : ''}</div>`;
    const PH = D.photos || [];
    if (PH.length) {
      const recues = PH.filter(p => p.recue).length;
      h += `<details class="rv-carte"${P.ouvert ? ' open' : ''} id="rv-pv"><summary><span>${esc(L.pvT)} · <span class="rv-mu">${esc(L.recues(recues, PH.length))}</span></span><span class="rv-mu">${esc(L.ouvrir)}</span></summary>
        ${PH.map(p => `<div class="rv-pv"><span>${esc(p.libelle)}</span>${p.recue ? `<span class="ok">${esc(L.recue)}</span>` : `<label class="rv-btn">${esc(P.busy === p.ref ? L.envoi : L.envPhoto)}<input type="file" accept="image/*" capture="environment" data-pv="${esc(p.ref)}"></label>`}</div>`).join('')}
        ${P.msg ? `<div class="rv-msg ${P.ko ? 'ko' : 'ok'}">${esc(P.msg)}</div>` : ''}</details>`;
    }
    if (!v.crEnvoyeLe) { h += `<div class="rv-carte rv-mu">${esc(L.apres)}</div>`; }
    $.innerHTML = h;
    brancher();
  }

  function brancher() {
    $.querySelectorAll('[data-lg]').forEach(b => { b.onclick = () => {
      if (b.dataset.lg === LG) { return; }
      choix = b.dataset.lg; try { localStorage.setItem('rv-langue', choix); } catch (e) { /* stockage refusé : le choix vaut pour cette page */ }
      langue(choix); F.msg = null; P.msg = null; dessiner(); charger();
    }; });
    const t = document.getElementById('rv-titre'); if (t) { t.oninput = e => { F.titre = e.target.value; }; }
    const d = document.getElementById('rv-desc'); if (d) { d.oninput = e => { F.description = e.target.value; }; }
    $.querySelectorAll('[data-dom]').forEach(b => { b.onclick = () => { F.domaine = b.dataset.dom; dessiner(); }; });
    $.querySelectorAll('[data-passage]').forEach(b => { b.onclick = () => { F.passage = b.dataset.passage === '1'; dessiner(); }; });
    $.querySelectorAll('[data-retirer]').forEach(b => { b.onclick = () => { F.photos.splice(Number(b.dataset.retirer), 1); dessiner(); }; });
    const ph = document.getElementById('rv-ph');
    if (ph) { ph.onchange = e => { const L = Array.from(e.target.files || []).slice(0, 4 - F.photos.length); Promise.all(L.map(reduire)).then(R => { R.filter(Boolean).forEach(x => F.photos.push(x)); dessiner(); }); }; }
    const env = document.getElementById('rv-envoyer');
    if (env) { env.onclick = envoyer; }
    const det = document.getElementById('rv-pv'); if (det) { det.ontoggle = () => { P.ouvert = det.open; }; }
    $.querySelectorAll('[data-pv]').forEach(inp => { inp.onchange = e => {
      const f = (e.target.files || [])[0]; if (!f) { return; }
      const ref = inp.dataset.pv; P.busy = ref; P.msg = null; dessiner();
      reduire(f).then(data => {
        if (!data) { P.busy = null; P.msg = L.illisible; P.ko = true; dessiner(); return; }
        poster('/visio/reunion/photo-visio', { ref, data, client_id: idClient() }).then(r => {
          P.busy = null; P.ko = !(r && r.ok); P.msg = r && r.ok ? L.photoOk : L.refusee + (LG === 'nl' ? ': ' : ' : ') + ((r && r.error) || L.sansRep); charger();
        });
      });
    }; });
  }

  function envoyer() {
    if (F.busy) { return; }
    if (!F.domaine) { F.msg = L.choisir; F.ko = true; dessiner(); return; }
    if (!F.titre.trim() || !F.description.trim()) { F.msg = L.requis; F.ko = true; dessiner(); return; }
    F.busy = true; F.msg = null; dessiner();
    poster('/visio/reunion/demande', { domaine: F.domaine, titre: F.titre, description: F.description, passage: F.passage === true, photos: F.photos }).then(r => {
      F.busy = false;
      if (r && r.ok) {
        Object.assign(F, { domaine: '', titre: '', description: '', photos: [], passage: null, msg: L.envoyee(r.ref), ko: false });
        charger(); return;
      }
      F.ko = true; F.msg = (r && r.error) || L.refusee + '.';
      dessiner();
    });
  }

  if (!/^[a-f0-9]{32}$/.test(J)) { $.innerHTML = '<div class="rv-carte rv-mu">' + esc(L.incomplet) + '</div>'; return; }
  $.innerHTML = '<div class="rv-carte rv-mu">' + esc(L.charge) + '</div>';
  charger();
  // Pendant la visio, les sujets arrivent : une relecture par minute, jamais pendant un envoi ni sur un champ en cours d'écriture.
  setInterval(() => { const a = document.activeElement; if (D && !F.busy && !P.busy && !(a && (a.id === 'rv-titre' || a.id === 'rv-desc'))) { charger(); } }, 60000);
})();
