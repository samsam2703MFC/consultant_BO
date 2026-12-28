/* Le comptoir vu par le magasin (28/12/2026) — API : panel/src/comptoir_camera.php, /dashboard/comptoir/…
 * Un bac, une carte : la photo, le nombre, ce qu'il faut faire. Relu chaque minute, jamais pendant une saisie. */
(function () {
  'use strict';
  const API = '../api/cockpit/dashboard/comptoir/';
  const q = new URLSearchParams(location.search);
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  // Un refus de TF Buddy arrive en 200 : {ok: false, texte}.
  const rep = r => r.json().catch(() => ({})).then(j => r.ok && !j.error && j.ok !== false ? j : Promise.reject(new Error(j.texte || j.error || 'HTTP ' + r.status)));
  const S = { shop: q.get('shop') || '', bacs: null, saisie: null, mots: {}, attente: false };
  const lire = (r, p) => fetch(API + r + '?' + new URLSearchParams({ shop: S.shop, ...p }), { credentials: 'same-origin' }).then(rep);
  const poster = (r, b) => fetch(API + r, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ shop: +S.shop, ...b }) }).then(rep);

  // Les saisies : le bouton, la question, la valeur de départ.
  const ACTIONS = {
    fournee: ['Au four', 'Combien de pièces au four ?', b => b.enfourner || ''],
    reserve: ['Réserve', 'Combien de pièces en réserve ?', b => b.reserve],
    recompter: ['Recompter', 'Combien au comptoir, comptées à la main ?', () => ''],
    controle: ['Contrôler', 'Combien au comptoir ? (mesure la caméra, ne la corrige pas)', () => ''],
  };

  function carte(b) {
    const l = [];
    const vieux = b.quantite === null;
    if (b.attendu !== null) { l.push(['Attendu', b.recompter ? `<span class="ct-stop">${b.attendu}, à recompter</span>` : b.attendu]); }
    l.push(['En réserve', b.reserve]);
    if (b.visuel) { l.push(['Visuel', b.visuel === 'conforme' ? '<span class="ct-ok">Conforme</span>' : `<span class="ct-or">À revoir, ${esc(b.raison)}</span>`]); }
    if (b.manqueVers) { l.push(['Manque prévu', `<span class="${b.enfourner ? 'ct-or' : ''}">vers ${esc(b.manqueVers)}${b.enfourner ? ', enfourner ' + b.enfourner : b.tropTard ? ', trop tard pour recuire' : ''}</span>`]); }
    b.fournees.forEach(f => l.push(['Au four', `${f.quantite} pour ${esc(f.pour)}`]));
    const al = b.alertes.map(a => {
      if (a.sorte !== 'cuisson') { return `<div class="ct-alerte"><p>${esc(a.texte)}</p><div class="ct-act" style="margin:0">${a.sorte === 'recompte' ? `<button class="btn btn--primary" data-ouvre="recompter" data-bac="${b.id}">Recompter</button>` : ''}<button class="btn" data-non="${a.id}" data-bac="${b.id}">C’est vu</button></div></div>`; }
      return `<div class="ct-alerte"><p class="ct-stop">${esc(a.texte)}</p><div class="ct-act" style="margin:0"><input inputmode="numeric" maxlength="3" value="${a.quantite}" aria-label="Pièces au four" data-four-n="${a.id}">
        <button class="btn btn--primary" data-four="${a.id}" data-bac="${b.id}">C’est au four</button><button class="btn" data-non="${a.id}" data-bac="${b.id}">Pas maintenant</button></div></div>`;
    }).join('');
    const s = S.saisie && S.saisie.bac === b.id ? S.saisie : null;
    const act = s ? `<div class="ct-act"><span>${esc(ACTIONS[s.a][1])}</span><input id="saisie" inputmode="numeric" maxlength="3" value="${esc(s.v)}" aria-label="${esc(ACTIONS[s.a][1])}"><button class="btn btn--primary" data-valide="${b.id}">Enregistrer</button><button class="btn" data-annule>Annuler</button></div>`
      : `<div class="ct-act">${Object.keys(ACTIONS).map(a => `<button class="btn" data-ouvre="${a}" data-bac="${b.id}">${ACTIONS[a][0]}</button>`).join('')}<button class="btn" data-stock="${b.id}"${vieux ? ' disabled' : ''}>Envoyer au stock</button></div>`;
    const m = S.mots[b.id];
    const photo = b.photo ? `<img class="ct-photo" data-photo="${b.photo}" src="${API}photo?shop=${encodeURIComponent(S.shop)}&releve=${b.photo}" alt="${esc(b.nom)}, photo de ${esc(b.photoHeure)}">` : '<div class="ct-photo ct-sans">Pas encore de photo</div>';
    return `<section class="card ct-bac"><div>${photo}</div><div><h2>${esc(b.nom)}</h2>
      <p class="ct-nombre">${vieux ? '—' : b.quantite} <small>${vieux ? (b.comptageLe ? 'pas compté depuis ' + esc(b.comptageLe) : 'pas encore compté') : 'à ' + esc(b.comptageLe)}</small></p>
      ${al}<table class="ct-t"><tbody>${l.map(x => `<tr><td>${x[0]}</td><td>${x[1]}</td></tr>`).join('')}</tbody></table>${act}
      ${m ? `<p class="ct-mot ${m[0] ? 'ct-ok' : 'ct-stop'}" role="status">${esc(m[1])}</p>` : ''}
      ${b.jour.length ? `<details><summary>Les comptages du jour</summary><table class="ct-t"><tbody>${b.jour.slice(-24).reverse().map(x => `<tr><td>${esc(x[0])}</td><td>${x[1] === null ? '<span class="ct-or">pas compté</span>' : x[1]}</td></tr>`).join('')}</tbody></table></details>` : ''}</div></section>`;
  }
  function rendre(err) {
    if (S.bacs === null) { $('page').innerHTML = `<h1>Comptoir</h1><p class="${err ? 'ct-stop' : 'muted'}">${esc(err || 'Lecture…')}</p>`; return; }
    const ouverts = [...document.querySelectorAll('.ct-bac')].map(x => !!x.querySelector('details[open]'));
    $('page').innerHTML = `<h1>Comptoir</h1>${err ? `<p class="ct-stop">${esc(err)}</p>` : ''}${S.bacs.map(carte).join('') || '<p class="muted">Aucune caméra n’est réglée pour ce magasin.</p>'}`;
    document.querySelectorAll('.ct-bac').forEach((x, i) => { const d = x.querySelector('details'); if (d && ouverts[i]) { d.open = true; } });
    const i = $('saisie'); if (i) { i.focus(); i.select(); }
  }
  const charger = () => lire('etat', {}).then(j => { S.bacs = j.bacs; rendre(); }, e => rendre(e.message));
  function faire(bac, p, ok) {
    if (S.attente) { return; }
    S.attente = true;
    p.then(j => { S.saisie = null; S.mots = { [bac]: [true, typeof ok === 'function' ? ok(j) : ok] }; return charger(); }, e => { S.mots = { [bac]: [false, e.message] }; rendre(); }).finally(() => { S.attente = false; });
  }
  const fermer = () => { $('voile').hidden = true; $('voile').innerHTML = ''; };

  function stock(bac) {
    lire('stock', { bac }).then(s => {
      const n = v => v === null ? 'jamais compté' : Number(v).toLocaleString('fr-BE');
      $('voile').innerHTML = `<div class="ct-boite" role="dialog" aria-modal="true" aria-label="Envoyer au stock"><h2>${esc(s.nom)}</h2><table class="ct-t"><tbody><tr><td>Stock dans TF Buddy</td><td>${n(s.avant)}</td></tr><tr><td>Après l’envoi</td><td>${n(s.apres)}</td></tr></tbody></table>
        ${s.apres === 0 ? '<p class="ct-mot ct-stop">À zéro, le produit peut ne plus se vendre en caisse ni sur le webshop.</p>' : ''}<div class="ct-act"><button class="btn btn--primary" id="envoi">${s.apres === 0 ? 'Envoyer zéro' : 'Envoyer ' + s.apres}</button><button class="btn" data-ferme>Annuler</button></div></div>`;
      $('voile').hidden = false;
      $('envoi').onclick = () => { fermer(); faire(bac, poster('stock', { bac, quantite: s.apres, attendu: s.attendu, attenduInit: s.attenduInit, attenduMouvement: s.attenduMouvement, cle: s.cle, confirme: true }), 'Stock envoyé : ' + s.apres); };
    }, e => { S.mots = { [bac]: [false, e.message] }; rendre(); });
  }
  document.addEventListener('click', ev => {
    const t = ev.target.closest('button, img[data-photo], .ct-voile'); if (!t) { return; }
    const d = t.dataset, bac = +d.bac;
    if (d.ouvre) { S.mots = {}; S.saisie = { bac, a: d.ouvre, v: ACTIONS[d.ouvre][2](S.bacs.find(b => b.id === bac)) }; rendre(); }
    else if ('annule' in d) { S.saisie = null; rendre(); }
    else if (d.valide) { const a = S.saisie.a, v = $('saisie').value.trim(); S.saisie.v = v; faire(+d.valide, poster(a, { bac: +d.valide, quantite: v }), j => a === 'fournee' ? 'Prévu pour ' + j.pour : a === 'controle' && !j.compare ? 'Noté, mais la dernière photo est trop vieille pour comparer.' : 'Enregistré'); }
    else if (d.four) { faire(bac, poster('repondre', { alerte: +d.four, reponse: 'four', quantite: document.querySelector(`[data-four-n="${d.four}"]`).value.trim() }), j => 'Prévu pour ' + j.pour); }
    else if (d.non) { faire(bac, poster('repondre', { alerte: +d.non, reponse: 'non' }), 'Noté'); }
    else if (d.stock) { stock(+d.stock); }
    else if (d.photo) { $('voile').innerHTML = `<img src="${esc(t.src)}" alt="${esc(t.alt)}">`; $('voile').hidden = false; }
    else if ('ferme' in d || (t.id === 'voile' && (ev.target === t || ev.target.tagName === 'IMG'))) { fermer(); }
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') { fermer(); } if (e.key === 'Enter' && e.target.id === 'saisie') { document.querySelector('[data-valide]').click(); } });
  setInterval(() => { if (!document.hidden && !S.saisie && !S.attente && $('voile').hidden && !(document.activeElement && document.activeElement.tagName === 'INPUT')) { charger(); } }, 60000);
  if (!/^\d+$/.test(S.shop)) { rendre('Ouvrez cette page depuis le dashboard du magasin.'); } else { charger(); }
})();
