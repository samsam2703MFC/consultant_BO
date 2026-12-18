/* La page d'un participant d'une visio (18/12/2026, docs/maquettes/visio-sujets, écrans 3 et 3b). Une lecture :
 * GET ../api/cockpit/visio/reunion?j= ; deux écritures : POST …/visio/reunion/demande (le formulaire du helpdesk du
 * dashboard, ses cinq champs tels quels) et …/visio/reunion/photo-visio (une photo à envoyer avant la visio). Pendant la
 * visio, le formulaire passe en haut ; elle relit la page toutes les 60 secondes pour voir arriver les sujets. */
(function () {
  'use strict';
  const API = '../api/cockpit';
  const J = new URLSearchParams(location.search).get('j') || '';
  const $ = document.getElementById('rv');
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fD = d => d ? String(d).slice(8, 10) + '/' + String(d).slice(5, 7) : '';
  const ST = { NEW: 'ko', IN_PROGRESS: 'att', RESOLVED: 'ok', CLOSED: 'ok', CANCELLED: '' };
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
    return fetch(API + '/visio/reunion?j=' + encodeURIComponent(J), { headers: { Accept: 'application/json' } })
      .then(r => r.json().then(j => ({ ok: r.ok, status: r.status, j }), () => ({ ok: false, status: r.status, j: null })), () => ({ ok: false, status: 0, j: null }));
  }
  function poster(path, corps) {
    return fetch(API + path, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(Object.assign({ j: J }, corps)) })
      .then(r => r.json().catch(() => ({ error: 'HTTP ' + r.status })), () => ({ error: 'Pas de réponse du serveur : issue incertaine. Relisez la page avant de recommencer.', incertain: true }));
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
      if (r.status === 403) { $.innerHTML = '<div class="rv-carte"><p class="rv-mu" style="margin:0">' + esc((r.j && r.j.message) || 'Ce lien n’est pas (ou plus) valable. Demandez-le à votre consultant.') + '</p></div>'; return; }
      if (!r.ok || !r.j) { if (!D) { $.innerHTML = '<div class="rv-carte rv-mu">La visio ne se lit pas pour l’instant. Réessayez dans un moment.</div>'; } return; }
      D = r.j; document.title = 'Visio · ' + D.visite.magasin; dessiner();
    });
  }

  function sujetHtml(s) {
    const meta = [s.domaineNom, s.ref && s.ref !== 'nouveau' ? s.ref : '',
      s.arrive ? 'arrivé à ' + s.arrive + (s.par ? ' · ' + s.par : '') : s.ajoutPar ? 'ajouté par ' + s.ajoutPar : s.cree ? 'demandé le ' + fD(s.cree) : ''].filter(Boolean).join(' · ');
    const sous = s.reponse ? 'répondu' : (s.echeance && s.statut !== 'RESOLVED' ? 'réponse prévue d’ici le ' + fD(s.echeance) : (s.statut === 'NEW' ? 'pas encore de réponse' : ''));
    return `<div class="rv-sj"><div><div class="m">${esc(meta)}</div><div class="t">${esc(s.titre)}</div>${s.description ? `<div class="q">${esc(s.description)}</div>` : ''}</div>
      <div class="s"><span class="${ST[s.statut] || ''}">${esc(s.statutNom)}</span>${sous ? `<small>${esc(sous)}</small>` : ''}</div>
      ${s.reponse ? `<div class="rep"><small>Réponse du bureau${s.reponseLe ? ' · ' + esc(fD(s.reponseLe)) : ''}</small>${esc(s.reponse)}</div>` : ''}</div>`;
  }

  function formHtml(enHaut) {
    const doms = Object.keys(D.domaines || {});
    return `<div class="rv-form"${enHaut ? ' style="margin-top:0;padding-top:0;border-top:none"' : ''}><h3>Une demande au bureau</h3>
      <div class="rv-lab">Le sujet</div><div class="rv-choix">${doms.map(k => `<button type="button" data-dom="${esc(k)}" class="${F.domaine === k ? 'on' : ''}">${esc(D.domaines[k])}</button>`).join('')}</div>
      <div class="rv-lab">Le titre</div><input type="text" id="rv-titre" maxlength="190" placeholder="Le titre" value="${esc(F.titre)}">
      <div class="rv-lab">La demande</div><textarea id="rv-desc" placeholder="La demande : ce qui se passe, ce dont vous avez besoin">${esc(F.description)}</textarea>
      <div class="rv-lab">Photos <i>facultatif · 4 au plus</i></div>
      <div class="rv-photos">${F.photos.map((p, i) => `<div class="ph"><img src="${p}" alt=""><button type="button" data-retirer="${i}" aria-label="Retirer">✕</button></div>`).join('')}
        ${F.photos.length < 4 ? '<label class="aj">+ Ajouter<input type="file" accept="image/*" multiple id="rv-ph"></label>' : ''}</div>
      <div class="rv-lab">Un passage du consultant ?</div>
      <div class="rv-choix"><button type="button" data-passage="1" class="${F.passage === true ? 'on' : ''}">Oui, à la prochaine visite</button><button type="button" data-passage="0" class="${F.passage === false ? 'on' : ''}">Non, une réponse suffit</button></div>
      <div class="rv-env"><button type="button" class="rv-btn${enHaut ? ' prim' : ''}" id="rv-envoyer" ${F.busy ? 'disabled' : ''}>${F.busy ? 'Envoi…' : 'Envoyer au bureau'}</button>
        ${F.msg ? `<span class="rv-msg ${F.ko ? 'ko' : 'ok'}">${esc(F.msg)}</span>` : '<span class="rv-mu">elle part au helpdesk et devient un sujet de cette visio ; la réponse revient ici et dans le dashboard</span>'}</div></div>`;
  }

  function dessiner() {
    const v = D.visite;
    const parts = (D.participants || []).map(p => p.nom).join(', ');
    let h = `<div class="rv-hd"><img src="../assets/img/logo.png" alt="L'Atelier by"><div><h1>Visio · ${esc(v.magasin)}</h1><small>votre lien personnel · ${esc(D.moi.nom)}</small></div></div>`;
    if (v.enCours && !v.terminee) {
      h += `<div class="rv-carte rv-encours"><span><b>La visio est en cours</b> · depuis ${esc(v.heure)}, jusqu’à ${esc(v.fin)}</span>${v.lien ? `<a class="rv-btn prim" href="${esc(v.lien)}" target="_blank" rel="noopener">Revenir à la visio ↗</a>` : ''}</div>`;
      if (D.formulaire) { h += `<div class="rv-carte">${formHtml(true)}</div>`; }
    } else {
      h += `<div class="rv-carte rv-quand"><div><b class="d">${esc(v.jour.charAt(0).toUpperCase() + v.jour.slice(1))} · ${esc(v.heure)}</b>
        <div class="rv-mu">${esc([v.type, v.duree + ' min', v.consultant ? 'avec ' + v.consultant : ''].filter(Boolean).join(' · '))}</div>
        <div class="rv-mu">Participants : ${esc(parts)}</div></div>
        ${v.terminee ? '<span class="rv-mu">La visio est terminée.</span>' : v.lien ? `<a class="rv-btn prim" href="${esc(v.lien)}" target="_blank" rel="noopener">Rejoindre la visio ↗</a>` : '<span class="rv-mu">Le lien de la visio arrive par courriel.</span>'}</div>`;
    }
    if (v.crEnvoyeLe) {
      const A = D.actions || [];
      h += `<div class="rv-carte"><h2>Le compte rendu</h2><p class="rv-mu" style="margin:0 0 6px">Envoyé le ${esc(fD(v.crEnvoyeLe))} à chaque participant. <a href="${API}/visio/reunion/pdf?j=${encodeURIComponent(J)}" target="_blank" rel="noopener">Le PDF</a></p>
        ${A.length ? A.map(a => `<div class="rv-act"><span class="n">${esc(a.numero)} · ${esc(a.priorite)}</span><span>${esc(a.titre)}</span><span class="e ${a.etat === 'fait' ? 'ok' : ''}">${esc(a.etat === 'fait' ? 'fait' : (a.echeance ? 'avant le ' + fD(a.echeance) : ''))}</span>
          <small>${esc(a.pour === 'franchiseur' ? 'par le franchiseur · ' + a.qui : a.qui)}</small></div>`).join('') : '<p class="rv-mu">Aucune action décidée.</p>'}</div>`;
    }
    const S = D.sujets || [];
    h += `<div class="rv-carte"><h2>Les sujets de la réunion</h2><div class="rv-mu">${S.length} sujet${S.length > 1 ? 's' : ''} · les demandes de ${esc(v.magasin)} au bureau, et celles ajoutées pour la visio</div>
      ${D.erreur ? `<div class="rv-mu ko" style="margin-top:6px">${esc(D.erreur)}</div>` : ''}
      ${S.length ? S.map(sujetHtml).join('') : '<p class="rv-mu">Aucun sujet pour l’instant : posez le vôtre ci-dessous.</p>'}
      ${D.formulaire && !(v.enCours && !v.terminee) ? formHtml(false) : ''}</div>`;
    const PH = D.photos || [];
    if (PH.length) {
      const recues = PH.filter(p => p.recue).length;
      h += `<details class="rv-carte"${P.ouvert ? ' open' : ''} id="rv-pv"><summary><span>Photos à envoyer avant la visio · <span class="rv-mu">${recues} reçue${recues > 1 ? 's' : ''} sur ${PH.length}</span></span><span class="rv-mu">Ouvrir ▾</span></summary>
        ${PH.map(p => `<div class="rv-pv"><span>${esc(p.libelle)}</span>${p.recue ? '<span class="ok">reçue</span>' : `<label class="rv-btn">${P.busy === p.ref ? 'Envoi…' : 'Envoyer la photo'}<input type="file" accept="image/*" capture="environment" data-pv="${esc(p.ref)}"></label>`}</div>`).join('')}
        ${P.msg ? `<div class="rv-msg ${P.ko ? 'ko' : 'ok'}">${esc(P.msg)}</div>` : ''}</details>`;
    }
    if (!v.crEnvoyeLe) { h += '<div class="rv-carte rv-mu">Après la visio : le compte rendu en PDF arrive ici et dans votre boîte ; vos actions sont dans votre plan d’action, avec leur échéance.</div>'; }
    $.innerHTML = h;
    brancher();
  }

  function brancher() {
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
        if (!data) { P.busy = null; P.msg = 'Cette photo ne se lit pas.'; P.ko = true; dessiner(); return; }
        poster('/visio/reunion/photo-visio', { ref, data, client_id: idClient() }).then(r => {
          P.busy = null; P.ko = !(r && r.ok); P.msg = r && r.ok ? 'Photo reçue, merci.' : 'Refusée : ' + ((r && r.error) || 'sans réponse'); charger();
        });
      });
    }; });
  }

  function envoyer() {
    if (F.busy) { return; }
    if (!F.domaine) { F.msg = 'Choisissez le sujet de la demande.'; F.ko = true; dessiner(); return; }
    if (!F.titre.trim() || !F.description.trim()) { F.msg = 'Le titre et la demande sont requis.'; F.ko = true; dessiner(); return; }
    F.busy = true; F.msg = null; dessiner();
    poster('/visio/reunion/demande', { domaine: F.domaine, titre: F.titre, description: F.description, passage: F.passage === true, photos: F.photos }).then(r => {
      F.busy = false;
      if (r && r.ok) {
        Object.assign(F, { domaine: '', titre: '', description: '', photos: [], passage: null, msg: 'Envoyée au bureau' + (r.ref ? ' · ' + r.ref : '') + ' : elle est dans les sujets de la visio.', ko: false });
        charger(); return;
      }
      F.ko = true; F.msg = (r && r.error) || 'Refusée.';
      dessiner();
    });
  }

  if (!/^[a-f0-9]{32}$/.test(J)) { $.innerHTML = '<div class="rv-carte rv-mu">Ce lien est incomplet. Ouvrez-le depuis le courriel reçu.</div>'; return; }
  charger();
  // Pendant la visio, les sujets arrivent : une relecture par minute, jamais pendant un envoi ni sur un champ en cours d'écriture.
  setInterval(() => { const a = document.activeElement; if (D && !F.busy && !P.busy && !(a && (a.id === 'rv-titre' || a.id === 'rv-desc'))) { charger(); } }, 60000);
})();
