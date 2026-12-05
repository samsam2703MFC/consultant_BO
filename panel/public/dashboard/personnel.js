/*
 * Mon équipe › Nouvelle personne, désactiver, réactiver ; Tâches › en retard (03/12/2026, module 8 du transfert de TF Buddy).
 * Routes de panel/src/personnel_tfb.php ; tout passe par TF Buddy, avec le compte TF Buddy du magasin (DashTfb).
 *
 *   window.DashPersonnel.nouvelle(shop, api, apres)          → la fenêtre « Nouvelle personne »
 *   window.DashPersonnel.activer(shop, api, p, apres)        → la question, puis désactiver ou réactiver p = {id, nom, actif}
 *   window.DashPersonnel.desactives(shop, api)               → Promise<{personnes}>
 *   window.DashPersonnel.liste(shop, api)                    → Promise<{personnes, sansTelephone, roles, contrats, langues}>
 *                                                              toute l'équipe (04/12/2026, la vue Liste de Mon équipe)
 *   window.DashPersonnel.acces(shop, api, p, apres)          → la fenêtre « Réinitialiser le PIN » ou « Corriger le
 *                                                              téléphone » de p = {id, nom, pays, quoi: 'pin'|'telephone'}
 *   window.DashPersonnel.retard(shop, api)                   → Promise<{magasin, n, taches}>
 *   window.DashPersonnel.blocRetard(R, deja)                 → le bloc HTML de la page Tâches, sans les tâches de `deja`
 *                                                              (montrées sur leur ligne) ; vide s'il ne reste rien
 *   window.DashPersonnel.retardTexte(t), .echeance(t)        → les mots d'une tâche en retard, pour sa ligne
 *
 * Le PIN ne vit que dans le champ de la fenêtre : il part à TF Buddy à l'envoi et la fenêtre l'efface aussitôt ; il n'est
 * gardé ni ici, ni au serveur du cockpit. Un numéro qui commence par « + » (ou « 00 ») porte son pays : le sélecteur le
 * suit (04/12/2026, audit E). Une écriture restée sans réponse est « incertaine » : la fenêtre le dit, et ne renvoie rien.
 * Le taux horaire de Nouvelle personne (05/12/2026, décision 06 de l'audit complet) : facultatif, il part avec la
 * création et le serveur l'écrit juste après ; la réponse n'en dit que l'état (`taux` : ecrit, refuse, incertain).
 */
(function () {
  'use strict';
  const esc = window.DashTfb.esc;
  const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
  const tfb = (shop, api) => window.DashTfb ? window.DashTfb.entetes(shop, api) : Promise.resolve({});
  const json = r => r.json().catch(() => ({})).then(j => (r.ok ? j : Promise.reject(Object.assign(new Error((j && j.error) || ('HTTP ' + r.status)), { j, code: r.status }))));
  const lire = (shop, api, p) => tfb(shop, api).then(h => fetch(api + p + (p.includes('?') ? '&' : '?') + 'shop=' + encodeURIComponent(shop), { credentials: 'same-origin', headers: Object.assign({ Accept: 'application/json' }, h) })).then(json);
  const poster = (shop, api, p, corps) => tfb(shop, api).then(h => fetch(api + p, { method: 'POST', credentials: 'same-origin',
    headers: Object.assign({ Accept: 'application/json', 'Content-Type': 'application/json' }, h), body: JSON.stringify(Object.assign({ shop: +shop }, corps)) })).then(json);
  const connecte = shop => !!(window.DashTfb && window.DashTfb.etat && window.DashTfb.etat(shop).connecte);
  // « Le PIN de Emma » → « d’Emma » (05/12/2026, audit complet, part 2, B17).
  const deNom = n => (/^[aeiouhàâäéèêëîïôöùûüœæ]/i.test(String(n || '')) ? 'd’' : 'de ') + n;
  const affiche = (p, n) => p ? p + (n ? ' ' + n.trim().charAt(0).toLocaleUpperCase('fr') + '.' : '') : '';
  // Les pays du sélecteur du panel, dans son ordre (PST_PAYS) ; l'indicatif d'un numéro complet dit son pays (PST_INDICATIFS).
  const PAYS = [['BE', 'Belgique'], ['FR', 'France'], ['NL', 'Pays-Bas'], ['LU', 'Luxembourg'], ['DE', 'Allemagne'], ['PL', 'Pologne'], ['IT', 'Italie'], ['GB', 'Royaume-Uni'], ['', 'International']];
  const INDICATIFS = [['352', 'LU'], ['32', 'BE'], ['33', 'FR'], ['31', 'NL'], ['49', 'DE'], ['48', 'PL'], ['39', 'IT'], ['44', 'GB']];
  /** Le pays d'un numéro complet (« +33… », « 0033… ») : 'FR', '' (International) ; null pour un numéro local. */
  const paysDuNumero = t => { const s = String(t || '').trim().replace(/^00/, '+'); if (!s.startsWith('+')) { return null; } const c = s.replace(/\D/g, ''); const x = INDICATIFS.find(([i]) => c.startsWith(i)); return x ? x[1] : ''; };
  // Le taux horaire saisi comme dans la fiche (equipe.js, tauxLu) : « 15,80 », « 15.80 », « 15,80 € » ; null s'il n'est pas un nombre.
  const tauxLu = v => { const x = parseFloat(String(v == null ? '' : v).replace(/\s|€|\/h/g, '').replace(',', '.')); return Number.isFinite(x) ? x : null; };
  const optPays = cur => PAYS.map(([k, n]) => `<option value="${k}" title="${esc(n)}"${cur === k ? ' selected' : ''}>${k || 'Intl'}</option>`).join('');

  /* ── La fenêtre ─────────────────────────────────────────────────────────────────────────────────────────────── */
  let F = null;   // { type, shop, api, apres, … }
  let hote = null;
  function monter() {
    if (!hote) { hote = document.createElement('div'); hote.className = 'eqp pst'; document.body.appendChild(hote); }
    hote.innerHTML = F ? (F.type === 'nouvelle' ? rendNouvelle() : F.type === 'acces' ? rendAcces() : rendActiver()) : '';
    if (F) { brancher(); }
  }
  function fermer() { if (F && F.envoi) { return; } F = null; monter(); }
  // Fermer une fenêtre dont l'écriture a eu lieu ou peut-être eu lieu : l'écran relit (la personne créée, une issue
  // incertaine) ; sinon fermer() (05/12/2026, décision 06).
  function clore() {
    if (!F || F.envoi) { return; }
    const a = F.apres, fait = F.fait, incertain = F.incertain;
    if (!fait && !incertain) { fermer(); return; }
    F = null; monter();
    if (a) { if (fait) { a('ok', fait.nom + ' est dans l’équipe (TF Buddy).'); } else { a('relire', ''); } }
  }
  document.addEventListener('keydown', e => { if (F && e.key === 'Escape') { clore(); } });

  /* Nouvelle personne */
  function nouvelle(shop, api, apres) {
    F = { type: 'nouvelle', shop: String(shop), api, apres, L: null, err: null, envoi: false, magasin: connecte(shop),
      v: { prenom: '', nom: '', affiche: '', afficheTouche: false, telephone: '', pays: 'BE', langue: 'fr', contrat: 'employment_contract', taux: '', postes: new Set() } };
    monter();
    lire(shop, api, '/dashboard/personnel/postes').then(L => { if (F && F.type === 'nouvelle') { F.L = L; F.magasin = F.magasin || !!L.magasin; monter(); } })
      .catch(e => { if (F && F.type === 'nouvelle') { F.err = 'Les postes de travail ne se lisent pas : ' + e.message; monter(); } });
  }
  function rendNouvelle() {
    const L = F.L, v = F.v, o = (k, cur, l) => `<option value="${esc(k)}"${cur === k ? ' selected' : ''}>${esc(l)}</option>`;
    // Créée (F.fait) ou peut-être créée (F.incertain) : les champs sont figés, rien ne se renvoie.
    const fige = !!(F.fait || F.incertain), dis = fige ? ' disabled' : '';
    const ch = (k, l, attrs, aide) => `<div class="eqp-fp-ch"><label for="pst-${k}">${l}</label><div><input class="input" id="pst-${k}" data-pst="${k}" value="${esc(v[k])}"${attrs || ''}${dis}>${aide ? `<div class="aide">${aide}</div>` : ''}</div></div>`;
    const sel = (k, l, liste) => `<div class="eqp-fp-ch"><label for="pst-${k}">${l}</label><select class="input" id="pst-${k}" data-pst="${k}"${dis}>${(liste || []).map(x => o(x.cle, v[k], x.nom)).join('')}</select></div>`;
    const sans = !F.magasin && !fige;
    const corps = !L ? `<p class="eqp-note">${F.err ? esc(F.err) : 'Lecture des postes de travail…'}</p>` : `
      <div class="pst-g">
        <div><div class="eqp-opt-g">Identité</div>${ch('prenom', 'Prénom', ' autocomplete="off" maxlength="60"')}${ch('nom', 'Nom', ' autocomplete="off" maxlength="60"')}
          ${ch('affiche', 'Nom affiché', ' maxlength="40"', 'sur la caisse, Kitchen et le planning imprimé')}
          ${sel('langue', 'Langue', L.langues)}${sel('contrat', 'Contrat', L.contrats)}
          ${ch('taux', 'Taux horaire (facultatif)', ' inputmode="decimal" autocomplete="off" placeholder="15,80"', 'en €/h ; sans taux, son coût ne compte pas')}</div>
        <div><div class="eqp-opt-g">Accès</div>
          <div class="eqp-fp-ch"><label for="pst-telephone">Téléphone</label><div class="pst-tel"><select class="input" data-pst="pays" aria-label="Pays du téléphone"${dis}>${optPays(v.pays)}</select><input class="input" id="pst-telephone" data-pst="telephone" value="${esc(v.telephone)}" inputmode="tel" autocomplete="off" placeholder="0470 12 34 56"${dis}></div></div>
          <div class="eqp-fp-ch"><label for="pst-pin">PIN</label><div><input class="input pst-pin" id="pst-pin" data-pst-pin="1" type="password" inputmode="numeric" maxlength="4" autocomplete="new-password" placeholder="4 chiffres"${dis}><div class="aide">son code de la caisse et de Kitchen ; envoyé à TF Buddy, il n’est gardé nulle part ici</div></div></div>
          <div class="eqp-opt-g">Postes de travail</div>
          ${L.postes.length ? `<div class="pst-postes">${L.postes.map(p => `<label class="eqp-opt${v.postes.has(p.id) ? ' on' : ''}"><input type="checkbox" data-pst-poste="${p.id}"${v.postes.has(p.id) ? ' checked' : ''}${dis}><span>${esc(p.nom)}</span></label>`).join('')}</div>` : '<p class="eqp-note">Aucun poste de travail au réseau.</p>'}
        </div>
      </div>`;
    const ok = L && !sans && v.prenom.trim() && v.nom.trim() && v.telephone.trim();
    return `<div class="eqp-voile" data-pst-fermer="1"><div class="eqp-mod pst-mod card" role="dialog" aria-modal="true" aria-labelledby="pst-t">
      <h3 id="pst-t">Nouvelle personne</h3><p class="qui">Elle est créée dans TF Buddy, dans l’équipe de ce magasin. Elle se connecte à la caisse et à Kitchen avec son téléphone et son PIN.</p>
      ${sans ? `<div class="pst-refus">${esc(F.refus || 'TF Buddy ne crée une personne qu’avec le compte du magasin.')} <button type="button" class="linklike" data-pst-connecter="1">Connecter le compte TF Buddy du magasin</button></div>` : ''}
      ${corps}
      ${F.fait ? `<p class="pst-fait">${esc(F.fait.nom)} est dans l’équipe (TF Buddy).</p>` : ''}
      ${F.msg ? `<p class="error" role="alert">${esc(F.msg)}</p>` : ''}
      <div class="confirm__actions">${F.fait ? `<button type="button" class="btn btn--primary" data-pst-fermer="1">${F.fait.taux === 'incertain' ? 'Fermer et relire' : 'Fermer'}</button>`
        : F.incertain ? '<button type="button" class="btn btn--ghost" data-pst-fermer="1">Fermer et relire</button>'
        : `<button type="button" class="btn btn--ghost" data-pst-fermer="1"${F.envoi ? ' disabled' : ''}>Annuler</button><button type="button" class="btn btn--primary${F.envoi ? ' is-busy' : ''}" data-pst-creer="1"${ok && !F.envoi ? '' : ' disabled'}>${F.envoi ? 'Création…' : 'Créer dans TF Buddy'}</button>`}</div>
    </div></div>`;
  }
  // Un refus du compte du magasin garde le texte du serveur, `F.refus` (« le compte connecté est celui d’un autre
  // magasin… ») : il remplace la phrase générale de la fenêtre (05/12/2026, audit complet, part 2, B11).
  // Le taux horaire (05/12/2026, décision 06) : contrôlé ici avant tout envoi ; la réponse n'en dit que l'état. Écrit,
  // la fenêtre se ferme comme avant ; refusé ou sans réponse, elle reste et le dit, figée (rien n'est renvoyé).
  function creer() {
    if (!F || F.envoi || F.fait || F.incertain) { return; }
    const champ = hote.querySelector('[data-pst-pin]'), pin = champ ? champ.value : '';
    if (!/^\d{4}$/.test(pin)) { F.msg = 'Le PIN fait 4 chiffres.'; monter(); return; }
    const v = F.v, tx = v.taux.trim() === '' ? null : tauxLu(v.taux);
    if (v.taux.trim() !== '' && tx == null) { F.msg = 'Le taux horaire doit être un nombre (par exemple 15,80).'; monter(); return; }
    if (tx != null && (tx < 0 || tx > 100)) { F.msg = 'Le taux horaire va de 0 à 100 €/h.'; monter(); return; }
    const corps = { prenom: v.prenom, nom: v.nom, affiche: v.affiche || affiche(v.prenom, v.nom), telephone: v.telephone, pays: v.pays,
      langue: v.langue, contrat: v.contrat, pin, postes: [...v.postes] };
    if (tx != null) { corps.taux = tx; }
    F.envoi = true; F.msg = null; monter();
    poster(F.shop, F.api, '/dashboard/personnel/creer', corps)
      .then(r => {
        if (!F) { return; }
        F.envoi = false;
        if (r.taux === 'refuse' || r.taux === 'incertain') {
          F.fait = { nom: r.nom, taux: r.taux };
          F.msg = r.taux === 'refuse' ? 'Son taux horaire n’a pas pu être enregistré : mettez-le dans sa fiche.' : 'Son taux horaire : issue incertaine, relisez sa fiche.';
          monter(); return;
        }
        const a = F.apres; F = null; monter(); if (a) { a('ok', r.nom + ' est dans l’équipe (TF Buddy).'); }
      })
      .catch(e => {
        if (!F) { return; } F.envoi = false;
        if (e.j && e.j.refus) { F.magasin = false; F.refus = e.message; F.msg = ''; }
        else if (e.j && e.j.incertain) { F.incertain = true; F.msg = 'Issue incertaine : TF Buddy n’a pas répondu. Relisez l’équipe avant de recommencer.'; }
        else { F.msg = 'Rien n’est créé : ' + e.message; }
        monter();
      });
  }

  /* Désactiver, réactiver */
  function activer(shop, api, p, apres) {
    F = { type: 'activer', shop: String(shop), api, apres, p, envoi: false, msg: null, magasin: connecte(shop) };
    monter();
  }
  function rendActiver() {
    const p = F.p, des = p.actif;
    return `<div class="eqp-voile" data-pst-fermer="1"><div class="eqp-mod card" role="dialog" aria-modal="true" aria-labelledby="pst-t">
      <h3 id="pst-t">${des ? 'Désactiver ' : 'Réactiver '}${esc(p.nom)}</h3>
      <p class="qui">${des ? 'Elle ne pourra plus se connecter à la caisse ni à Kitchen : TF Buddy ferme ses sessions ouvertes. Son historique (ventes, services, évaluations) reste. Elle se réactive à tout moment.'
        : 'Elle pourra de nouveau se connecter à la caisse et à Kitchen, avec son téléphone et son PIN d’avant.'}</p>
      ${F.magasin ? '' : `<div class="pst-refus">${esc(F.refus || 'Cela se fait avec le compte TF Buddy du magasin.')} <button type="button" class="linklike" data-pst-connecter="1">Connecter le compte TF Buddy du magasin</button></div>`}
      ${F.msg ? `<p class="error" role="alert">${esc(F.msg)}</p>` : ''}
      <div class="confirm__actions"><button type="button" class="btn btn--ghost" data-pst-fermer="1"${F.envoi ? ' disabled' : ''}>Annuler</button><button type="button" class="btn ${des ? 'btn--danger' : 'btn--primary'}${F.envoi ? ' is-busy' : ''}" data-pst-activer="1"${F.magasin && !F.envoi ? '' : ' disabled'}>${F.envoi ? 'Envoi…' : (des ? 'Désactiver' : 'Réactiver')}</button></div>
    </div></div>`;
  }
  function envoyerActiver() {
    if (!F || F.envoi) { return; }
    const p = F.p; F.envoi = true; F.msg = null; monter();
    poster(F.shop, F.api, '/dashboard/personnel/activer', { id: p.id, actif: !p.actif })
      .then(r => { const a = F.apres; F = null; monter(); if (a) { a('ok', r.nom + (r.actif ? ' est réactivé·e' : ' est désactivé·e') + (r.deja ? ' (c’était déjà le cas)' : '') + '.'); } })
      .catch(e => { if (!F) { return; } F.envoi = false; if (e.j && e.j.refus) { F.magasin = false; F.refus = e.message; } F.msg = e.j && e.j.refus ? '' : e.message; monter(); });
  }

  /* Réinitialiser le PIN, corriger le téléphone (04/12/2026, reprise de l'audit E, bloquant 1 et gênant 2) */
  function acces(shop, api, p, apres) {
    F = { type: 'acces', shop: String(shop), api, apres, p, quoi: p.quoi === 'pin' ? 'pin' : 'telephone', envoi: false, msg: null, incertain: false, magasin: connecte(shop),
      v: { telephone: '', pays: p.pays != null && PAYS.some(([k]) => k === p.pays) ? p.pays : 'BE' } };
    monter();
  }
  function rendAcces() {
    const p = F.p, pin = F.quoi === 'pin', v = F.v;
    const champ = pin
      ? `<div class="eqp-fp-ch"><label for="pst-pin">Nouveau PIN</label><div><input class="input pst-pin" id="pst-pin" data-pst-pin="1" type="password" inputmode="numeric" maxlength="4" autocomplete="new-password" placeholder="4 chiffres"${F.incertain ? ' disabled' : ''}><div class="aide">ni quatre chiffres identiques, ni une suite (1234) ; dites-le-lui de vive voix : il n’est gardé nulle part ici</div></div></div>`
      : `<div class="eqp-fp-ch"><label for="pst-telephone">Téléphone</label><div><div class="pst-tel"><select class="input" data-pst="pays" aria-label="Pays du téléphone"${F.incertain ? ' disabled' : ''}>${optPays(v.pays)}</select><input class="input" id="pst-telephone" data-pst="telephone" value="${esc(v.telephone)}" inputmode="tel" autocomplete="off" placeholder="0470 12 34 56"${F.incertain ? ' disabled' : ''}></div><div class="aide">un numéro avec « + » porte son pays ; Intl : un numéro complet d’un autre pays</div></div></div>`;
    const pret = F.magasin && !F.envoi && !F.incertain && (pin || v.telephone.trim());
    return `<div class="eqp-voile" data-pst-fermer="1"><div class="eqp-mod pst-mod pst-acces card" role="dialog" aria-modal="true" aria-labelledby="pst-t">
      <h3 id="pst-t">${pin ? 'Réinitialiser le PIN ' : 'Corriger le téléphone '}${esc(deNom(p.nom))}</h3>
      <p class="qui">${pin ? 'Son code de la caisse et de Kitchen. TF Buddy le remplace ; l’ancien ne sert plus.' : 'Son identifiant de l’app employés, de la caisse et de Kitchen. TF Buddy le vérifie.'}</p>
      ${F.magasin ? '' : `<div class="pst-refus">${esc(F.refus || 'Cela se fait avec le compte TF Buddy du magasin.')} <button type="button" class="linklike" data-pst-connecter="1">Connecter le compte TF Buddy du magasin</button></div>`}
      ${champ}
      ${F.msg ? `<p class="error" role="alert">${esc(F.msg)}</p>` : ''}
      <div class="confirm__actions"><button type="button" class="btn btn--ghost" data-pst-fermer="1"${F.envoi ? ' disabled' : ''}>${F.incertain ? 'Fermer et relire' : 'Annuler'}</button>${F.incertain ? '' : `<button type="button" class="btn btn--primary${F.envoi ? ' is-busy' : ''}" data-pst-acces="1"${pret ? '' : ' disabled'}>${F.envoi ? 'Envoi…' : 'Enregistrer dans TF Buddy'}</button>`}</div>
    </div></div>`;
  }
  function envoyerAcces() {
    if (!F || F.envoi || F.incertain) { return; }
    const corps = { id: F.p.id };
    if (F.quoi === 'pin') {
      const champ = hote.querySelector('[data-pst-pin]'), pin = champ ? champ.value : '';
      if (champ) { champ.value = ''; }
      if (!/^\d{4}$/.test(pin)) { F.msg = 'Le PIN fait 4 chiffres.'; monter(); return; }
      corps.pin = pin;
    } else { corps.telephone = F.v.telephone; corps.pays = F.v.pays; }
    F.envoi = true; F.msg = null; monter();
    poster(F.shop, F.api, '/dashboard/personnel/acces', corps)
      .then(r => { const a = F.apres; F = null; monter(); if (a) { a('ok', r.pin ? 'Le PIN ' + deNom(r.nom) + ' est réinitialisé dans TF Buddy.' : 'Le téléphone ' + deNom(r.nom) + ' est corrigé dans TF Buddy.'); } })
      .catch(e => {
        if (!F) { return; } F.envoi = false;
        if (e.j && e.j.refus) { F.magasin = false; F.refus = e.message; F.msg = ''; }
        else if (e.j && e.j.incertain) { F.incertain = true; F.msg = 'Issue incertaine : TF Buddy n’a pas répondu. Relisez la fiche avant de recommencer.'; }
        else { F.msg = 'Rien n’est changé : ' + e.message; }
        monter();
      });
  }

  function brancher() {
    const on = (sel, ev, f) => hote.querySelectorAll(sel).forEach(n => n.addEventListener(ev, f));
    on('[data-pst-fermer]', 'click', e => { if (e.target === e.currentTarget) { clore(); } });
    on('[data-pst]', 'input', e => {
      const k = e.target.dataset.pst, v = F.v; v[k] = e.target.value;
      if (k === 'telephone') { const p = paysDuNumero(v.telephone), s = hote.querySelector('select[data-pst="pays"]'); if (p !== null && s) { v.pays = p; s.value = p; } }
      if (F.type === 'acces') { const b = hote.querySelector('[data-pst-acces]'); if (b) { b.disabled = !(F.magasin && !F.envoi && (F.quoi === 'pin' || v.telephone.trim())); } return; }
      if (k === 'affiche') { v.afficheTouche = e.target.value.trim() !== ''; }
      if ((k === 'prenom' || k === 'nom') && !v.afficheTouche) { v.affiche = affiche(v.prenom.trim(), v.nom); const a = hote.querySelector('[data-pst="affiche"]'); if (a) { a.value = v.affiche; } }
      const b = hote.querySelector('[data-pst-creer]'); if (b) { b.disabled = !(F.L && F.magasin && v.prenom.trim() && v.nom.trim() && v.telephone.trim()) || F.envoi; }
    });
    on('select[data-pst]', 'change', e => { F.v[e.target.dataset.pst] = e.target.value; });
    on('[data-pst-pin]', 'input', e => { e.target.value = e.target.value.replace(/\D/g, '').slice(0, 4); });
    on('[data-pst-poste]', 'change', e => { const id = +e.target.dataset.pstPoste; if (e.target.checked) { F.v.postes.add(id); } else { F.v.postes.delete(id); } e.target.closest('.eqp-opt').classList.toggle('on', e.target.checked); });
    on('[data-pst-creer]', 'click', creer);
    on('[data-pst-activer]', 'click', envoyerActiver);
    on('[data-pst-acces]', 'click', envoyerAcces);
    on('[data-pst-connecter]', 'click', () => { if (!window.DashTfb) { return; } const f = F; window.DashTfb.ouvrir(f.shop, f.api, () => { if (F === f) { F.magasin = true; F.msg = null; F.refus = null; monter(); } }); });
    // Le prénom prend le focus la première fois qu'il paraît, même si le bouton qui a ouvert la fenêtre le gardait
    // (05/12/2026, audit complet, part 2, A3).
    const p = hote.querySelector('[data-pst="prenom"]'); if (p && !p.value && !F.focusPrenom) { F.focusPrenom = true; p.focus(); }
  }

  /* ── Les tâches en retard ───────────────────────────────────────────────────────────────────────────────────── */
  const quand = s => { const m = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})/.exec(s || ''); return m ? (+m[3]) + ' ' + MOIS[+m[2] - 1] + ' à ' + m[4] + ':' + m[5] : s; };
  const depuis = n => n < 60 ? n + ' min' : (n < 1440 ? Math.floor(n / 60) + ' h' + (n % 60 ? ' ' + String(n % 60).padStart(2, '0') : '') : Math.floor(n / 1440) + ' j');
  const retardTexte = t => t.retard ? 'en retard de ' + depuis(t.retard) : 'en retard depuis l’instant';
  /** Le bloc des tâches en retard. `deja` (Set des n° de tâche) : celles que la page montre déjà sur leur ligne, dans les
   * checklists du jour (03/12/2026, audit des doublons, point 7 : une tâche n'est jamais montrée deux fois) ; le bloc ne
   * garde que les autres, et disparaît s'il n'en reste pas. */
  function blocRetard(R, deja) {
    if (!R || !R.magasin || !R.n) { return ''; }
    const L = R.taches.filter(t => !(deja && deja.has(String(t.id))));
    if (!L.length) { return ''; }
    const hors = deja && deja.size;
    const lab = hors ? 'En retard, hors des checklists du jour' : 'En retard';
    const mini = hors ? `${L.length} ${L.length > 1 ? 'tâches' : 'tâche'} du rappel de TF Buddy dans aucune checklist de ce jour (${R.n - L.length} autre${R.n - L.length > 1 ? 's' : ''} sur ${R.n - L.length > 1 ? 'leur ligne' : 'sa ligne'}, plus bas) · elles se font dans Kitchen, sur la tablette`
      : `${L.length} tâche${L.length > 1 ? 's' : ''} du magasin dont l’échéance est passée (le rappel de TF Buddy) · elles se font dans Kitchen, sur la tablette`;
    return `<div class="db-card pst-retard" role="status"><div class="ct"><span class="db-lab">${lab}</span><span class="db-mini">${mini}</span></div>
      <table class="pst-rt"><tbody>${L.map(t => `<tr><td>${esc(t.nom)}</td><td class="num">échéance ${esc(quand(t.echeance))}</td><td class="num pst-ko">${retardTexte(t)}</td></tr>`).join('')}</tbody></table></div>`;
  }

  window.DashPersonnel = {
    nouvelle,
    activer,
    desactives: (shop, api) => lire(String(shop), api, '/dashboard/personnel/desactives'),
    acces,
    liste: (shop, api) => lire(String(shop), api, '/dashboard/personnel/liste'),
    retard: (shop, api) => lire(String(shop), api, '/dashboard/taches/retard'),
    blocRetard,
    /** « en retard de 2 h 40 » : les mots du bloc, pour la ligne d'une tâche dans sa checklist. */
    retardTexte,
    /** L'échéance en mots : « 3 déc. à 17:21 ». */
    echeance: t => quand(t.echeance),
  };
})();
