/* Les caméras du comptoir, au siège (28/12/2026) — API : panel/src/comptoir_camera.php, /comptoir-camera/…
 * Une caméra : son accès, sa photo de réglage, ses bacs. Un bac : une zone dessinée sur la photo et un produit du catalogue. */
(function () {
  'use strict';
  const API = '../api/cockpit/comptoir-camera/';
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const rep = r => r.json().catch(() => ({})).then(j => r.ok && !j.error ? j : Promise.reject(new Error(j.error || 'HTTP ' + r.status)));
  const lire = r => fetch(API + r, { credentials: 'same-origin' }).then(rep);
  const envoyer = (m, r, b) => fetch(API + r, { method: m, credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(b || {}) }).then(rep);
  const S = { d: null, produits: [], cam: null, bacs: [], sel: -1, modifie: false, mot: null, attente: '' };
  const REGLES = { ecartPieces: 'Écart toléré, en pièces', ecartPct: 'Écart toléré, en %', ecartLectures: 'Photos avant « recomptez »', recompteMin: 'Attente du recomptage, min', manqueLectures: 'Photos avant l’alerte', marge: 'Marge avant le manque, min',
    grace: 'Retard admis d’une fournée, min', rappel: 'Rappel sans réponse, min', silence: 'Silence après « pas maintenant », min', perime: 'Un comptage vaut, min', sansPhoto: 'Caméra en panne après, min', lecturesJour: 'Lectures par bac et par jour, au plus' };
  const cam = () => S.d.cameras.find(c => c.id === S.cam);
  const mag = id => (S.d.magasins.find(m => m.id === id) || { nom: 'Magasin ' + id }).nom;
  const copie = c => c.bacs.filter(b => b.actif).map(b => JSON.parse(JSON.stringify(b)));

  const options = (v, vide) => `<option value="0">${vide}</option>` + S.produits.map(p => `<option value="${p.id}"${p.id === v ? ' selected' : ''}>${esc(p.nom)}</option>`).join('');
  function toile(c) {
    if (!c.reglageLe) { return `<p class="muted">${c.reglageAttendu ? 'En attente de la prochaine photo de la caméra.' : 'Pas encore de photo de réglage.'}</p>`; }
    return `<div class="cr-toile" id="toile"><img alt="Photo de réglage">${S.bacs.map((b, i) => b.zone ? `<div class="cr-zone${i === S.sel ? ' is-on' : ''}" data-sel="${i}" style="left:${b.zone.x * 100}%;top:${b.zone.y * 100}%;width:${b.zone.l * 100}%;height:${b.zone.h * 100}%"><span>${esc(b.nom || 'Bac ' + (i + 1))}</span></div>` : '').join('')}</div>`;
  }
  // La même image d'un rendu à l'autre : rechargée à chaque saisie, la photo clignoterait et perdrait sa hauteur.
  let image = null;
  function poserImage(c) {
    const t = $('toile'); if (!t) { return; }
    const u = `${API}cameras/${c.id}/photo-reglage?v=${encodeURIComponent(c.reglageLe)}`;
    if (!image || image.dataset.u !== u) { image = new Image(); image.alt = 'Photo de réglage'; image.dataset.u = u; image.src = u; }
    t.firstElementChild.replaceWith(image);
  }
  function ligne(b, i) {
    const au = b.autres.map((x, k) => `<div class="cr-autre"><select data-b="${i}" data-au="${k}" data-k="id" aria-label="Autre produit">${options(x.id, 'Choisir…')}</select><input type="number" min="1" max="100" value="${esc(x.pieces)}" data-b="${i}" data-au="${k}" data-k="pieces" aria-label="Pièces par vente"><button class="btn btn--sm btn--ghost" data-moins="${i}:${k}" aria-label="Retirer">×</button></div>`).join('');
    return `<tr class="${i === S.sel ? 'is-on' : ''}" data-sel="${i}"><td><input type="text" maxlength="80" value="${esc(b.nom)}" data-b="${i}" data-k="nom" aria-label="Nom du bac"></td><td><select data-b="${i}" data-k="produit" aria-label="Produit">${options(b.produit, b.vu ? 'À choisir (vu : ' + esc(b.vu) + ')' : 'Choisir…')}</select></td>
      <td>${au}<button class="btn btn--sm btn--ghost" data-plus="${i}">Ajouter</button></td><td><input type="time" value="${esc(b.de)}" data-b="${i}" data-k="de" aria-label="De"> <input type="time" value="${esc(b.a)}" data-b="${i}" data-k="a" aria-label="À"></td>
      <td>${b.zone ? '<span class="ct-ok">Dessinée</span>' : '<span class="ct-stop">À dessiner</span>'}</td><td><input type="checkbox" ${b.alertes ? 'checked' : ''} data-b="${i}" data-k="alertes" aria-label="Alertes envoyées"></td>
      <td>${b.produit ? `<a href="photos.html#${b.produit}">Voir</a>` : '—'}</td><td>${b.id ? `<button class="btn btn--sm" data-essai="${b.id}">Compter</button>` : ''}</td><td><button class="btn btn--sm btn--danger" data-retire="${i}">Retirer</button></td></tr>`;
  }
  function mesure(c) {
    const L = c.bacs.filter(b => b.mesure.photos || b.mesure.justesse.n);
    if (!L.length) { return ''; }
    return `<section class="card"><h2>Mesure, 14 derniers jours</h2><div class="cr-def"><table class="ds-table"><thead><tr><th>Bac</th><th>Comptages justes</th><th>Photos comptées</th><th>Alertes</th><th>Au four</th><th>Pas maintenant</th><th>Lectures par l’IA</th></tr></thead><tbody>${L.map(b => {
      const m = b.mesure, j = m.justesse, p = m.photos ? Math.round(m.comptees / m.photos * 100) : 0;
      return `<tr><td>${esc(b.nom)}</td><td>${j.n ? `<span class="${j.pct >= 90 ? 'ct-ok' : 'ct-stop'}">${j.pct} %</span> sur ${j.n}` : '—'}</td><td>${m.photos ? `<span class="${p >= 80 ? 'ct-ok' : 'ct-or'}">${p} %</span> sur ${m.photos}` : '—'}</td><td>${m.alertes}${m.muettes ? ', dont ' + m.muettes + ' en silence' : ''}</td><td>${m.four}</td><td>${m.non}</td><td>${m.lecturesIa}</td></tr>`;
    }).join('')}</tbody></table></div></section>`;
  }
  function rendre() {
    const d = S.d, c = cam();
    $('actions').innerHTML = `${d.cameras.length ? `<select id="choix" aria-label="Caméra">${d.cameras.map(x => `<option value="${x.id}"${x.id === S.cam ? ' selected' : ''}>${esc(mag(x.shop))}, ${esc(x.nom)}</option>`).join('')}</select>` : ''}<a class="btn" href="photos.html">Photos des produits</a><button class="btn" data-ajout>Ajouter une caméra</button>`;
    const mot = S.mot ? `<p class="ct-mot ${S.mot[0] ? 'ct-ok' : 'ct-stop'}" role="status">${esc(S.mot[1])}</p>` : '';
    if (!c) { $('page').innerHTML = `<div class="cr">${mot}<p class="muted">Aucune caméra.</p></div>`; return; }
    const o = S.attente ? ' disabled' : '';
    $('page').innerHTML = `<div class="cr">${d.iaPrete ? '' : '<p class="ct-stop">La clé de l’IA manque dans les Paramètres : rien ne sera compté.</p>'}
      <section class="card"><div class="cr-l"><h2 style="margin:0">${esc(mag(c.shop))}, ${esc(c.nom)}</h2><a class="btn btn--sm cr-fin" href="./?shop=${c.shop}">Voir le comptoir</a><button class="btn btn--sm" data-acces>Accès de la caméra</button><button class="btn btn--sm" data-actif>${c.actif ? 'Arrêter' : 'Remettre en service'}</button></div>
        <table class="ct-t"><tbody><tr><td>État</td><td>${!c.actif ? 'Arrêtée' : !c.photoLe ? 'Aucune photo reçue' : c.enPanne ? '<span class="ct-stop">Plus de photo</span>' : c.photoEtat === 'illisible' ? '<span class="ct-stop">Photo illisible</span>' : '<span class="ct-ok">En service</span>'}</td></tr><tr><td>Dernière photo</td><td>${c.photoLe ? esc(c.photoLe.slice(8, 10) + '/' + c.photoLe.slice(5, 7) + ' à ' + c.photoLe.slice(11, 16)) : '—'}</td></tr></tbody></table></section>
      <section class="card"><div class="cr-l"><h2 style="margin:0">Bacs et produits</h2><button class="btn btn--sm cr-fin" data-photo${o}>Demander une photo</button><label class="btn btn--sm">Envoyer une photo<input type="file" id="fichier" accept="image/jpeg,image/png,image/webp" hidden></label><button class="btn btn--sm" data-proposer${o || (c.reglageLe ? '' : ' disabled')}>Proposer les bacs</button></div>
        ${toile(c)}<div class="cr-def" style="margin-top:12px"><table class="ds-table"><thead><tr><th>Bac</th><th>Produit</th><th>Vendu aussi comme, pièces</th><th>Heures</th><th>Zone</th><th>Alertes</th><th>Photos</th><th>Essai</th><th></th></tr></thead><tbody>${S.bacs.map(ligne).join('') || '<tr><td colspan="9" class="muted">Aucun bac.</td></tr>'}</tbody></table></div>
        <div class="cr-l" style="margin:12px 0 0"><button class="btn btn--sm" data-neuf>Ajouter un bac</button><button class="btn btn--primary btn--sm cr-fin" data-enregistre${S.modifie && !S.attente ? '' : ' disabled'}>Enregistrer les bacs</button></div>${S.attente ? `<p class="ct-mot muted">${esc(S.attente)}</p>` : ''}${mot}</section>
      ${mesure(c)}
      <section class="card"><h2>Règles, pour tous les magasins</h2><div class="cr-regles">${Object.keys(REGLES).map(k => `<label>${REGLES[k]}<input type="number" min="1" data-regle="${k}" value="${esc(d.regles[k])}"></label>`).join('')}<label>Modèle d’IA<input type="text" id="modele" style="width:190px" value="${esc(d.modele)}" placeholder="${esc(d.modeleParametres)}"></label></div><div class="cr-l" style="margin:12px 0 0"><button class="btn btn--sm cr-fin" data-regles>Enregistrer les règles</button></div></section></div>`;
    poserImage(c);
    document.documentElement.dataset.pret = '1';
  }
  const charger = garde => lire('reglages').then(d => { S.d = d; if (!cam()) { S.cam = (d.cameras[0] || {}).id || null; } if (!garde) { S.bacs = cam() ? copie(cam()) : []; S.sel = S.bacs.length ? 0 : -1; S.modifie = false; } rendre(); });
  function faire(p, texte, ok, garde) {
    S.attente = texte; S.mot = null; rendre();
    return p.then(j => { S.attente = ''; S.mot = [true, typeof ok === 'function' ? ok(j) : ok]; return charger(garde); }).catch(e => { S.attente = ''; S.mot = [false, e.message]; rendre(); });
  }
  const boite = h => { $('voile').innerHTML = `<div class="ct-boite ds-form" role="dialog" aria-modal="true">${h}</div>`; $('voile').hidden = false; };
  const fermer = () => { $('voile').hidden = true; $('voile').innerHTML = ''; };
  const enData = f => new Promise((ok, ko) => { const r = new FileReader(); r.onload = () => ok(r.result); r.onerror = () => ko(new Error('photo illisible')); r.readAsDataURL(f); });
  const quitter = () => !S.modifie || confirm('Les bacs modifiés ne sont pas enregistrés. Continuer ?');

  document.addEventListener('click', ev => {
    if (ev.target.id === 'voile') { fermer(); return; }
    const t = ev.target.closest('button'), c = S.d && cam();
    if (!t) { const r = ev.target.closest('tr[data-sel]'); if (r && !ev.target.closest('input, select') && +r.dataset.sel !== S.sel) { S.sel = +r.dataset.sel; rendre(); } return; }
    const d = t.dataset;
    if ('ferme' in d) { fermer(); }
    else if ('ajout' in d && !S.d.magasins.length) { S.mot = [false, 'La liste des magasins ne se lit pas pour l’instant.']; rendre(); }
    else if ('ajout' in d && quitter()) { boite(`<h2>Ajouter une caméra</h2><div class="cr-l"><select id="n-shop" aria-label="Magasin">${S.d.magasins.map(m => `<option value="${m.id}">${esc(m.nom)}</option>`).join('')}</select><input type="text" id="n-nom" maxlength="80" placeholder="Nom, ex. Viennoiseries" aria-label="Nom"></div><div class="cr-l" style="margin:0"><button class="btn btn--primary" data-cree>Ajouter</button><button class="btn" data-ferme>Annuler</button></div>`); }
    else if ('cree' in d) { const b = { shop: +$('n-shop').value, nom: $('n-nom').value }; fermer(); faire(envoyer('POST', 'cameras', b).then(j => { S.cam = j.id; return j; }), 'Ajout…', 'Caméra ajoutée'); }
    else if ('acces' in d) { boite(`<h2>Accès de ${esc(c.nom)}</h2><p>Par SFTP, le compte de la caméra :</p><code>${esc(c.compte)}</code><p>À créer sur le serveur, en root :</p><code>bash panel/bin/comptoir_compte_sftp.sh ${c.id}</code><p>Par HTTP, la photo s’envoie en POST avec le jeton en mot de passe :</p><code>${esc(new URL(API + 'photo', location.href).href)}</code><div class="cr-l" style="margin:0"><button class="btn" data-jeton>${c.jeton ? 'Nouveau jeton (coupe l’ancien)' : 'Créer le jeton'}</button><button class="btn" data-ferme>Fermer</button></div>`); }
    else if ('jeton' in d) { envoyer('POST', `cameras/${c.id}/jeton`).then(j => { c.jeton = true; boite(`<h2>Jeton de ${esc(c.nom)}</h2><p>À copier maintenant : il ne sera plus montré.</p><code>${esc(j.jeton)}</code><button class="btn" data-ferme>Fermer</button>`); }, e => { fermer(); S.mot = [false, e.message]; rendre(); }); }
    else if ('actif' in d) { faire(envoyer('PUT', 'cameras/' + c.id, { actif: !c.actif }), 'Enregistrement…', c.actif ? 'Caméra arrêtée' : 'Caméra en service', true); }
    else if ('photo' in d) { faire(envoyer('POST', `cameras/${c.id}/photo-reglage`), 'Demande…', 'La prochaine photo de la caméra servira de réglage', true); }
    else if ('proposer' in d) {
      S.attente = 'L’IA regarde la photo…'; S.mot = null; rendre();
      envoyer('POST', `cameras/${c.id}/proposer`).then(j => {
        const pris = new Set(S.bacs.map(b => b.produit));
        const n = j.bacs.filter(b => !b.produit || !pris.has(b.produit)).map(b => ({ id: 0, nom: b.produitNom || b.vu, vu: b.vu, produit: b.produit || 0, autres: [], zone: b.zone, de: '06:00', a: '19:00', actif: true, alertes: false }));
        S.bacs.push(...n); S.modifie = S.modifie || n.length > 0; S.attente = ''; S.mot = [true, n.length ? 'Vérifiez chaque produit et chaque zone, puis enregistrez.' : 'Aucun nouveau bac trouvé.']; rendre();
      }).catch(e => { S.attente = ''; S.mot = [false, e.message]; rendre(); });
    }
    else if ('neuf' in d) { S.bacs.push({ id: 0, nom: '', produit: 0, autres: [], zone: null, de: '06:00', a: '19:00', actif: true, alertes: false }); S.sel = S.bacs.length - 1; S.modifie = true; rendre(); }
    else if (d.retire) { S.bacs.splice(+d.retire, 1); S.sel = Math.min(S.sel, S.bacs.length - 1); S.modifie = true; rendre(); }
    else if (d.plus) { S.bacs[+d.plus].autres.push({ id: 0, pieces: 4 }); S.modifie = true; rendre(); }
    else if (d.moins) { const [i, k] = d.moins.split(':'); S.bacs[+i].autres.splice(+k, 1); S.modifie = true; rendre(); }
    else if ('enregistre' in d) { faire(envoyer('PUT', `cameras/${c.id}/bacs`, { bacs: S.bacs }), 'Enregistrement…', 'Bacs enregistrés'); }
    else if (d.essai) { faire(envoyer('POST', `bacs/${d.essai}/essai`), 'L’IA compte…', j => `${j.lecture.quantite} ${j.retenu ? '' : '(ne serait pas compté) '}: ${j.lecture.note}`, true); }
    else if ('regles' in d) { const r = {}; document.querySelectorAll('[data-regle]').forEach(x => { r[x.dataset.regle] = +x.value; }); faire(envoyer('PUT', 'reglages', { regles: r, modele: $('modele').value.trim() }), 'Enregistrement…', 'Règles enregistrées', true); }
  });
  document.addEventListener('change', ev => {
    const t = ev.target, d = t.dataset;
    if (t.id === 'choix') { if (quitter()) { S.cam = +t.value; S.bacs = copie(cam()); S.sel = S.bacs.length ? 0 : -1; S.modifie = false; S.mot = null; } rendre(); return; }
    if (t.id === 'fichier' && t.files[0]) { faire(enData(t.files[0]).then(p => envoyer('POST', `cameras/${S.cam}/photo-reglage`, { photo: p })), 'Envoi de la photo…', 'Photo de réglage prête', true); return; }
    if (d.b === undefined) { return; }
    const b = S.bacs[+d.b], x = d.au !== undefined ? b.autres[+d.au] : b;
    x[d.k] = t.type === 'checkbox' ? t.checked : ['produit', 'id', 'pieces'].includes(d.k) ? +t.value : t.value;
    if (d.k === 'produit' && !b.nom) { b.nom = (S.produits.find(p => p.id === b.produit) || {}).nom || ''; }
    S.sel = +d.b; S.modifie = true; rendre();
  });
  // Dessiner : glisser sur la photo pose la zone du bac choisi ; un clic sur une zone choisit son bac.
  let trace = null;
  const pt = ev => { const r = $('toile').getBoundingClientRect(); return [Math.min(1, Math.max(0, (ev.clientX - r.left) / r.width)), Math.min(1, Math.max(0, (ev.clientY - r.top) / r.height))]; };
  document.addEventListener('pointerdown', ev => { if ($('toile') && ev.target.closest('#toile')) { trace = { d: pt(ev), z: ev.target.closest('.cr-zone'), b: false }; ev.preventDefault(); } });
  document.addEventListener('pointermove', ev => {
    if (!trace || S.sel < 0) { return; }
    const p = pt(ev), l = Math.abs(p[0] - trace.d[0]), h = Math.abs(p[1] - trace.d[1]);
    if (!trace.b && l < 0.01 && h < 0.01) { return; }
    trace.b = true; trace.zone = { x: Math.min(p[0], trace.d[0]), y: Math.min(p[1], trace.d[1]), l, h };
    let e = document.querySelector('.cr-zone.is-on');
    if (!e) { e = document.createElement('div'); e.className = 'cr-zone is-on'; $('toile').append(e); }
    e.style.cssText = `left:${trace.zone.x * 100}%;top:${trace.zone.y * 100}%;width:${l * 100}%;height:${h * 100}%`;
  });
  document.addEventListener('pointerup', () => {
    if (!trace) { return; }
    const t = trace; trace = null;
    if (!t.b) { if (t.z) { S.sel = +t.z.dataset.sel; rendre(); } else if (S.sel < 0) { S.mot = [false, 'Ajoutez ou choisissez d’abord un bac.']; rendre(); } return; }
    if (t.zone.l < 0.03 || t.zone.h < 0.03) { S.mot = [false, 'Zone trop petite.']; } else { S.bacs[S.sel].zone = t.zone; S.modifie = true; S.mot = null; }
    rendre();
  });
  window.addEventListener('beforeunload', e => { if (S.modifie) { e.preventDefault(); } });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') { fermer(); } });
  Promise.all([lire('produits').then(j => { S.produits = j.produits; }, () => { S.mot = [false, 'Le catalogue de TF Buddy ne se lit pas.']; }), Promise.resolve()]).then(() => charger()).catch(e => { $('page').innerHTML = `<p class="ct-stop">${esc(e.message)}</p>`; });
})();
