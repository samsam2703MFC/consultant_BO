/* La bibliothèque de photos par produit, au siège (28/12/2026) — API : panel/src/comptoir_photos.php.
 * Chaque photo porte le vrai nombre et le visuel. Montrée : jointe aux lectures de l'IA. Sinon témoin : l'IA la compte sans l'avoir vue. */
(function () {
  'use strict';
  const API = '../api/cockpit/comptoir-camera/';
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const rep = r => r.json().catch(() => ({})).then(j => r.ok && !j.error ? j : Promise.reject(new Error(j.error || 'HTTP ' + r.status)));
  const lire = r => fetch(API + r, { credentials: 'same-origin' }).then(rep);
  const envoyer = (m, r, b) => fetch(API + r, { method: m, credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(b || {}) }).then(rep);
  const S = { produits: [], biblio: null, pid: +location.hash.slice(1) || 0, d: null, neuves: [], mot: null, attente: '' };
  const SOURCES = { envoi: 'Fichier', camera: 'Caméra', reglage: 'Réglage', controle: 'Contrôle du magasin' };
  const ecart = (ia, n) => Math.abs(ia - n) <= (n <= 12 ? 1 : n * 0.1);
  const date = s => s.slice(8, 10) + '/' + s.slice(5, 7) + ' ' + s.slice(11, 16);

  const visuel = (v, r, k) => `<select data-k="visuel" data-c="${k}" aria-label="Visuel"><option value="">Conforme</option>${Object.entries(S.biblio.raisons).map(([c, t]) => `<option value="${c}"${v === 'a_revoir' && r === c ? ' selected' : ''}>À revoir, ${esc(t)}</option>`).join('')}</select>`;
  function carte(p) {
    const k = 'p' + p.id;
    return `<div class="ph" data-id="${p.id}"><img src="${API}exemples/${p.id}/photo" alt="Photo du ${esc(date(p.le))}" loading="lazy">
      <label>Pièces<input type="number" min="0" max="500" value="${p.nombre}" data-k="nombre" data-c="${k}"></label>${visuel(p.visuel, p.raison, k)}
      ${p.valide ? `<label>Montrée à l’IA<input type="checkbox" data-k="montree" data-c="${k}"${p.montree ? ' checked' : ''}></label>` : ''}
      ${p.ia !== null ? `<span class="${ecart(p.ia, p.nombre) ? 'ct-ok' : 'ct-stop'}">Comptée ${p.ia} par l’IA</span>` : ''}
      <div class="cr-l"><span class="muted">${SOURCES[p.source] || ''}</span><button class="btn btn--sm btn--danger cr-fin" data-retire="${p.id}">Retirer</button></div>
      ${p.valide ? '' : `<button class="btn btn--sm btn--primary" data-valide="${p.id}">Valider</button>`}</div>`;
  }
  const neuve = (n, i) => `<div class="ph"><img src="${n.src}" alt="Photo à ajouter"><label>Pièces<input type="number" min="0" max="500" value="${esc(n.nombre)}" data-k="nombre" data-c="n${i}"></label>${visuel(n.raison ? 'a_revoir' : 'conforme', n.raison, 'n' + i)}
    <label>Montrée à l’IA<input type="checkbox" data-k="montree" data-c="n${i}"${n.montree ? ' checked' : ''}></label><div class="cr-l"><button class="btn btn--sm btn--primary" data-ajoute="${i}">Ajouter</button><button class="btn btn--sm btn--ghost cr-fin" data-laisse="${i}">Laisser</button></div>${n.err ? `<span class="ct-stop">${esc(n.err)}</span>` : ''}</div>`;
  function rendre() {
    const info = Object.fromEntries(S.biblio.produits.map(p => [p.id, p]));
    const nom = p => esc(p.nom) + (info[p.id] ? ` (${info[p.id].photos}${info[p.id].aValider ? ', ' + info[p.id].aValider + ' à valider' : ''})` : '');
    const avec = S.produits.filter(p => info[p.id]), sans = S.produits.filter(p => !info[p.id]), opt = p => `<option value="${p.id}"${p.id === S.pid ? ' selected' : ''}>${nom(p)}</option>`;
    $('actions').innerHTML = `<select id="produit" aria-label="Produit"><option value="0">Choisir un produit…</option>${avec.length ? `<optgroup label="Avec des photos">${avec.map(opt).join('')}</optgroup>` : ''}<optgroup label="Sans photo">${sans.map(opt).join('')}</optgroup></select>`;
    const mot = (S.attente ? `<p class="ct-mot muted" role="status">${esc(S.attente)}</p>` : '') + (S.mot ? `<p class="ct-mot ${S.mot[0] ? 'ct-ok' : 'ct-stop'}" role="status">${esc(S.mot[1])}</p>` : '');
    if (!S.d) {
      $('page').innerHTML = `<div class="cr">${mot}<section class="card"><table class="ds-table"><thead><tr><th>Produit</th><th>Photos</th><th>Montrées à l’IA</th><th>À valider</th><th>Témoins comptés juste</th></tr></thead><tbody>${avec.map(p => { const i = info[p.id]; return `<tr><td><a href="#${p.id}">${esc(p.nom)}</a></td><td>${i.photos}</td><td>${i.montrees}</td><td>${i.aValider ? `<span class="ct-or">${i.aValider}</span>` : '—'}</td><td>${i.justesse.n ? `<span class="${i.justesse.pct >= 90 ? 'ct-ok' : 'ct-stop'}">${i.justesse.pct} %</span> sur ${i.justesse.n}` : '—'}</td></tr>`; }).join('') || '<tr><td colspan="5" class="muted">Aucune photo. Choisissez un produit pour commencer.</td></tr>'}</tbody></table></section></div>`; return;
    }
    const a = S.d.photos.filter(p => !p.valide), v = S.d.photos.filter(p => p.valide), t = v.filter(p => !p.montree), o = S.attente ? ' disabled' : '', pris = S.d.lectures;
    const bloc = (titre, L, plus) => L.length || plus ? `<section class="card"><div class="cr-l"><h2 style="margin:0">${titre}</h2>${plus || ''}</div><div class="ph-g">${L.join('')}</div></section>` : '';
    $('page').innerHTML = `<div class="cr">${mot}${bloc('À ajouter', S.neuves.map(neuve))}${bloc('À valider', a.map(carte))}
      ${bloc(v.length + ' photo' + (v.length > 1 ? 's' : ''), v.map(carte), `<label class="btn btn--sm cr-fin">Ajouter des photos<input type="file" id="fichiers" accept="image/jpeg,image/png,image/webp" multiple hidden></label><button class="btn btn--sm" data-temoins${t.length && !S.attente ? '' : ' disabled'}>Vérifier les témoins (${t.length})</button>`)}
      ${bloc('Dernières photos de la caméra', pris.map(l => `<div class="ph"><img src="${API}lectures/${l.id}/photo" alt="Photo du ${esc(date(l.le))}" loading="lazy"><span>${esc(date(l.le))}, ${l.nombre === null ? '<span class="ct-or">pas comptée</span>' : 'comptée ' + l.nombre}</span><button class="btn btn--sm" data-prend="${l.id}"${o}>Prendre</button></div>`))}</div>`;
    document.documentElement.dataset.pret = '1';
  }
  const charger = () => Promise.all([lire('bibliotheque'), S.pid ? lire('bibliotheque/' + S.pid) : null]).then(([b, d]) => { S.biblio = b; S.d = d; rendre(); });
  const faire = (p, ok) => p.then(() => { S.mot = ok ? [true, ok] : null; return charger(); }).catch(e => { S.mot = [false, e.message]; return charger(); });
  const champ = (c, k) => document.querySelector(`[data-c="${c}"][data-k="${k}"]`);
  const enData = f => new Promise((ok, ko) => { const r = new FileReader(); r.onload = () => ok(r.result); r.onerror = () => ko(new Error('photo illisible')); r.readAsDataURL(f); });
  const quitter = () => !S.neuves.length || confirm('Des photos ne sont pas encore ajoutées. Les laisser ?');
  const fermer = () => { $('voile').hidden = true; $('voile').innerHTML = ''; };

  async function temoins() {
    const t = S.d.photos.filter(p => p.valide && !p.montree); let faux = 0, vus = 0; S.mot = null;
    for (const p of t) {
      S.attente = `L’IA compte la photo ${vus + 1} sur ${t.length}…`; rendre();
      try { const r = await envoyer('POST', `exemples/${p.id}/essai`); p.ia = r.ia; vus++; if (!ecart(r.ia, r.nombre)) { faux++; } } catch (e) { S.mot = [false, e.message]; break; }
    }
    S.attente = ''; if (!S.mot) { S.mot = [!faux, `${vus - faux} sur ${vus} comptées juste`]; } charger();
  }
  document.addEventListener('click', ev => {
    if (ev.target.closest('.ct-voile')) { fermer(); return; }
    if (ev.target.matches('.ph img')) { $('voile').innerHTML = `<img src="${esc(ev.target.src)}" alt="${esc(ev.target.alt)}">`; $('voile').hidden = false; return; }
    const t = ev.target.closest('button'); if (!t) { return; } const d = t.dataset;
    if (d.retire) { if (confirm('Retirer cette photo de la bibliothèque ?')) { faire(envoyer('DELETE', 'exemples/' + d.retire)); } }
    else if (d.valide) { faire(envoyer('PUT', 'exemples/' + d.valide, valeurs('p' + d.valide)), 'Photo validée'); }
    else if (d.laisse) { S.neuves.splice(+d.laisse, 1); rendre(); }
    else if (d.prend) { const l = S.d.lectures.find(x => x.id === +d.prend); S.neuves.unshift({ lecture: l.id, src: `${API}lectures/${l.id}/photo`, nombre: l.nombre ?? '', raison: l.visuel === 'a_revoir' ? l.raison : '', montree: false }); S.mot = null; rendre(); scrollTo(0, 0); }
    else if (d.ajoute) {
      const i = +d.ajoute, n = S.neuves[i]; t.disabled = true;
      envoyer('POST', 'bibliotheque/' + S.pid, { ...valeurs('n' + i), ...(n.lecture ? { lecture: n.lecture } : { photo: n.src }) }).then(() => { S.neuves.splice(S.neuves.indexOf(n), 1); S.mot = null; return charger(); }).catch(e => { n.err = e.message; rendre(); });
    }
    else if ('temoins' in d) { temoins(); }
  });
  function valeurs(c) { const r = champ(c, 'visuel').value, m = champ(c, 'montree'); return { nombre: champ(c, 'nombre').value.trim(), visuel: r ? 'a_revoir' : 'conforme', raison: r, ...(m ? { montree: m.checked } : {}) }; }
  document.addEventListener('change', async ev => {
    const t = ev.target, c = t.dataset.c;
    if (t.id === 'produit') { if (quitter()) { location.hash = t.value; } else { rendre(); } return; }
    if (t.id === 'fichiers') { const L = [...t.files]; for (const f of L) { try { S.neuves.push({ src: await enData(f), nombre: '', raison: '', montree: false }); } catch (e) { S.mot = [false, e.message]; } } rendre(); return; }
    if (!c) { return; }
    if (c[0] === 'n') { const n = S.neuves[+c.slice(1)]; n[t.dataset.k === 'visuel' ? 'raison' : t.dataset.k] = t.type === 'checkbox' ? t.checked : t.value; return; }
    // Une photo à valider s'enregistre par son bouton ; les autres, à chaque changement.
    if (S.d.photos.find(p => p.id === +c.slice(1)).valide) { faire(envoyer('PUT', 'exemples/' + c.slice(1), valeurs(c)), 'Enregistré'); }
  });
  window.addEventListener('hashchange', () => { S.pid = +location.hash.slice(1) || 0; S.neuves = []; S.mot = null; charger(); });
  window.addEventListener('beforeunload', e => { if (S.neuves.length) { e.preventDefault(); } });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') { fermer(); } });
  lire('produits').then(j => { S.produits = j.produits; }, () => { S.mot = [false, 'Le catalogue de TF Buddy ne se lit pas.']; }).then(charger).catch(e => { $('page').innerHTML = `<p class="ct-stop">${esc(e.message)}</p>`; });
})();
