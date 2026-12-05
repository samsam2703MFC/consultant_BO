/* Dashboard magasin › Trésorerie › Frais : les lignes du mois, comme au panel TF Buddy (04/12/2026, audit de reprise F,
 * bloquants 1-3, gênant 6 ; panel/src/frais.php). L'onglet (dashboard.js, rendFrais) garde ses postes, leur TVA et
 * « Ajouter un frais » ; cette carte montre les lignes que TF Buddy rend pour le mois (GET /shops/{s}/costs, comme le
 * panel : date, type, description, montant) et ses trois gestes — Modifier une ligne, la Supprimer, « Copier du mois
 * précédent » — avec le compte TF Buddy du magasin seul (DashTfb.client : en-tête X-TFB-Jeton). Une écriture restée sans
 * réponse est dite incertaine : relire, jamais renvoyer à l'aveugle. Sobre : pas de badge, la couleur du texte dit l'état.
 *   DashFrais.html(D, c)     la carte (.frl), '' si le serveur n'a pas rendu les lignes (D.detail)
 *   DashFrais.brancher(c)    ses gestes ; `c` : {shop, api, mois, moisLib, fU, fD, esc, relire(mois[]), rendre()}
 *   DashFrais.confirmer(o)   la fenêtre `.confirm` du design system (§7.11) : {titre, texte, bouton, danger} → Promise<bool> ;
 *                            elle remplace window.confirm ici et dans « Ajouter un frais » (05/12/2026, audit complet, part 3, D3)
 *   DashFrais.structure(D, c) le formulaire de la structure de marque (05/12/2026, maquette consultant/docs/maquettes/
 *                            frais-fixes, v3-b) : quand la marque a publié ses postes (D.structure), le magasin ne remplit
 *                            qu'eux, un montant par poste et par mois (POST /exploitation/frais/poste, son compte TF Buddy
 *                            seul). La TVA d'un poste est celle de la structure : elle se lit, elle ne se choisit pas. Ni
 *                            ligne libre, ni « Ajouter un frais » ; « Copier du mois précédent » reste. */
(function () {
  'use strict';
  const st = { shop: '', api: '' };
  const S = { mois: null, ed: null, env: null, msg: null };
  // Le formulaire de la structure : ce qui est tapé et pas encore écrit (v), la file des montants à écrire, le champ tenu, le montant en vol.
  const F = { v: {}, file: [], foc: null, vol: null };
  let cli = null;
  const client = () => { if (!cli) { cli = window.DashTfb.client(st, { expire: 'post' }); } return cli; };
  const connecte = shop => !!(window.DashTfb && window.DashTfb.etat(shop).connecte);
  /**
   * Un montant tapé, à la belge (05/12/2026, audit complet, part 3, B3 : « 2.450,00 » devenait 2,45 €) : les espaces (dont
   * l'insécable et la fine) et « € » ôtés ; avec une virgule, elle est la décimale et les points sont des milliers
   * (« 1.234,56 », « 1234,56 ») ; sans virgule, « 1.234 » ou « 1.234.567 » sont des milliers, sinon le point est la
   * décimale (« 1234.56 »). Illisible : NaN.
   */
  const montant = v => {
    let t = String(v == null ? '' : v).replace(/[\s\u00a0\u2009\u202f€]/g, '').replace(/^\u2212/, '-');
    if (t.indexOf(',') >= 0) { if (!/^-?\d{1,3}(\.\d{3})*,\d*$|^-?\d+,\d*$/.test(t)) { return NaN; } t = t.replace(/\./g, '').replace(',', '.'); }
    else if (/^-?[1-9]\d{0,2}(\.\d{3})+$/.test(t)) { t = t.replace(/\./g, ''); }
    return /^-?(\d+\.?\d*|\.\d+)$/.test(t) ? parseFloat(t) : NaN;
  };
  const prec = ym => { const t = new Date(+ym.slice(0, 4), +ym.slice(5, 7) - 2, 1); return t.getFullYear() + '-' + String(t.getMonth() + 1).padStart(2, '0'); };

  function html(D, c) {
    if (!D || !Array.isArray(D.detail)) { return ''; }
    if (S.mois !== c.mois) { S.mois = c.mois; S.ed = null; S.msg = null; }
    const esc = c.esc, L = D.detail, ok = connecte(c.shop), occ = !!S.env, types = D.types || [];
    const max = (D.moisMax || '2099-12') + '-31';
    let h = `<div class="db-card frl"><div class="ct"><span class="db-lab">Les lignes du mois</span><span class="db-mini">lues dans TF Buddy, comme au panel · ${L.length} ligne${L.length > 1 ? 's' : ''}</span></div>`;
    h += '<div class="frl-barre">' + (ok
      ? `<button type="button" class="db-btn" data-frl="copier"${occ ? ' disabled' : ''}>${S.env === 'copier' ? 'Copie…' : 'Copier du mois précédent'}</button><span class="frl-aide">les frais de ${esc(c.moisLib(prec(c.mois)))}${L.length ? (L.length > 1 ? ', à la place des ' + L.length : ', à la place de celui') + ' de ' + esc(c.moisLib(c.mois)) : ''}</span>`
      : `<span class="frl-aide">Modifier, supprimer ou copier une ligne se fait avec le compte TF Buddy du magasin.</span>${client().LIEN}`) + '</div>';
    if (S.msg) { h += `<p class="frl-msg ${S.msg.cls}">${esc(S.msg.texte)}${S.msg.lien && !ok ? client().LIEN : ''}${S.msg.relire ? ' <button type="button" class="linklike" data-frl="relire">Relire le mois</button>' : ''}</p>`; }
    if (!L.length) { return h + `<p class="frl-vide">Aucun frais dans TF Buddy pour ${esc(c.moisLib(c.mois))}.</p></div>`; }
    const rows = L.map(l => {
      if (S.ed && S.ed.id === l.id) {
        const E = S.ed;
        return `<tr class="frl-ed" data-id="${l.id}"><td><input type="date" class="pm-in" data-frlf="date" min="2020-01-01" max="${esc(max)}" value="${esc(E.date)}" aria-label="date"></td>
          <td><select class="pm-in" data-frlf="type" aria-label="type">${types.some(t => String(t.id) === String(E.type)) ? '' : '<option value="">— choisir —</option>'}${types.map(t => `<option value="${esc(t.id)}"${String(t.id) === String(E.type) ? ' selected' : ''}>${esc(t.nom)}</option>`).join('')}</select></td>
          <td><input class="pm-in" data-frlf="description" maxlength="255" autocomplete="off" value="${esc(E.description)}" aria-label="description"></td>
          <td class="n"><input class="pm-in frl-m" data-frlf="montant" inputmode="decimal" autocomplete="off" value="${esc(E.montant)}" aria-label="montant"></td>
          <td class="frl-act"><button type="button" class="db-btn frl-ok" data-frl="enregistrer" data-id="${l.id}"${occ ? ' disabled' : ''}>${S.env === l.id ? 'Envoi…' : 'Enregistrer'}</button><button type="button" class="linklike" data-frl="fermer"${occ ? ' disabled' : ''}>Annuler</button></td></tr>`;
      }
      return `<tr data-id="${l.id}"${S.env === l.id ? ' class="enc"' : ''}><td>${l.date ? esc(c.fD(l.date)) : '<span class="mu">—</span>'}</td><td>${esc(l.typeNom || '—')}</td>
        <td>${l.description ? esc(l.description) : '<span class="mu">—</span>'}${l.ajout ? '<span class="sub">ajouté d’ici</span>' : ''}</td><td class="n">${c.fU(l.montant)}</td>
        <td class="frl-act">${ok ? `<button type="button" class="linklike" data-frl="modifier" data-id="${l.id}"${occ ? ' disabled' : ''}>Modifier</button><button type="button" class="linklike" data-frl="supprimer" data-id="${l.id}"${occ ? ' disabled' : ''}>${S.env === l.id ? 'Suppression…' : 'Supprimer'}</button>` : ''}</td></tr>`;
    }).join('');
    const tot = Math.round(L.reduce((s, l) => s + (+l.montant || 0), 0) * 100) / 100;
    return h + `<div class="table-scroll"><table class="fx-t frl-t"><thead><tr><th>Date</th><th>Type</th><th>Description</th><th class="n">Montant</th><th></th></tr></thead>
      <tbody>${rows}<tr class="tot"><td colspan="3">Total des lignes</td><td class="n">${c.fU(tot)}</td><td></td></tr></tbody></table></div></div>`;
  }

  const nb = (n, d) => (+n).toLocaleString('fr-BE', { minimumFractionDigits: d, maximumFractionDigits: d });
  const pc = n => nb(n, Math.abs(n - Math.round(n)) < 0.05 ? 0 : 1) + ' %';
  const tvaLib = p => p.tva && p.taux > 0 ? pc(p.taux) + ' comprise' : 'sans TVA';
  const postesDe = T => (T.groupes || []).reduce((t, g) => t.concat(g.postes || []), []);

  /**
   * Le formulaire de la structure (05/12/2026) : les postes de la marque par groupe, un champ par poste. Un groupe dit sa
   * part du CA hors TVA face au repère (verte, rouge au-dessus ; grise tant que le mois n'est pas fini). Un poste sans
   * montant est « à remplir », en rouge. Ce qui est tapé reste dans le champ d'un dessin à l'autre, le champ tenu aussi.
   */
  function structure(D, c) {
    const T = D && D.structure;
    if (!T || !T.lu) { return ''; }
    if (S.mois !== c.mois) { S.mois = c.mois; S.ed = null; S.msg = null; F.v = {}; F.file = []; F.foc = null; }
    const esc = c.esc, ok = connecte(c.shop), occ = !!S.env, n = T.nLignes || 0;
    const part = g => g.pct == null ? '' : ` · <span class="${T.clos ? (g.haut ? 'ko' : 'ok') : 'mu'}">${pc(g.pct)}</span> du CA hors TVA`;
    let h = `<div class="db-card frl frs"><div class="ct"><span class="db-lab">Les frais du magasin</span><span class="db-mini">les postes sont donnés par la marque · un montant par mois</span></div>`;
    h += '<div class="frl-barre">' + (ok
      ? `<button type="button" class="db-btn" data-frl="copier"${occ ? ' disabled' : ''}>${S.env === 'copier' ? 'Copie…' : 'Copier du mois précédent'}</button><span class="frl-aide">les montants de ${esc(c.moisLib(prec(c.mois)))}${n ? ', à la place de ceux de ' + esc(c.moisLib(c.mois)) : ''}</span>`
      : `<span class="frl-aide">Saisir un montant se fait avec le compte TF Buddy du magasin.</span>${client().LIEN}`) + '</div>';
    if (S.msg) { h += `<p class="frl-msg ${S.msg.cls}">${esc(S.msg.texte)}${S.msg.lien && !ok ? client().LIEN : ''}${S.msg.relire ? ' <button type="button" class="linklike" data-frl="relire">Relire le mois</button>' : ''}</p>`; }
    const rows = (T.groupes || []).map(g => `<tr class="frs-g"><td colspan="3">${esc(g.nom)}<span>${part(g)}${g.repere != null ? ' · repère ' + pc(g.repere) : ''}</span></td><td class="n">${g.remplis ? c.fU(g.ht) : ''}</td></tr>`
      + (g.postes || []).map(p => {
        const vide = p.montant == null, tape = F.v[p.id], enc = S.env === 'p:' + p.id || F.file.some(x => x.id === p.id);
        return `<tr id="frs-p-${esc(p.id)}"${enc ? ' class="enc"' : ''}><td${vide ? ' class="ko"' : ''}>${esc(p.nom)}</td>
          <td class="n"><input class="pm-in frs-m${vide && tape == null ? ' vide' : ''}" data-frsm="${esc(p.id)}" inputmode="decimal" autocomplete="off" placeholder="montant" value="${esc(tape != null ? tape : (vide ? '' : nb(p.montant, 2)))}" aria-label="${esc(p.nom)}, montant de ${esc(c.moisLib(c.mois))}"${ok ? '' : ' disabled'}></td>
          <td class="mu">${tvaLib(p)}</td><td class="n">${vide ? '<span class="ko">à remplir</span>' : c.fU(p.ht)}</td></tr>`;
      }).join('')).join('');
    return h + `<div class="table-scroll"><table class="fx-t frl-t frs-t"><thead><tr><th>Poste</th><th class="n">Montant du mois</th><th>TVA</th><th class="n">Hors TVA</th></tr></thead>
      <tbody>${rows}<tr class="tot"><td colspan="3">Total hors TVA<span class="sub">${T.remplis} poste${T.remplis > 1 ? 's' : ''} rempli${T.remplis > 1 ? 's' : ''} sur ${T.postes}</span></td><td class="n">${c.fU(T.ht)}</td></tr></tbody></table></div>
      <p class="frs-pied">« 21 % comprise » : saisir le montant de la facture, TVA comprise. « sans TVA » : le montant tel quel. Un champ vidé remet le poste à remplir.</p></div>`;
  }

  /** Le montant tapé d'un poste part dans la file : rien si c'est déjà celui de TF Buddy, un message s'il ne se lit pas. */
  function poser(c, T, id) {
    const p = postesDe(T).find(x => String(x.id) === String(id));
    if (!p || F.v[id] == null || (F.vol && F.vol.id === p.id && F.vol.tape === F.v[id])) { return; }
    const t = String(F.v[id]).trim(), m = t === '' ? 0 : montant(t);
    if (isNaN(m) || m < 0) { S.msg = { cls: 'ko', texte: `« ${p.nom} » : le montant est un nombre, par exemple 1 250,00.` }; c.rendre(); return; }
    const v = m > 0 ? Math.round(m * 100) / 100 : null;
    if (v === (p.montant == null ? null : Math.round(p.montant * 100) / 100)) { delete F.v[id]; c.rendre(); return; }
    F.file = F.file.filter(x => x.id !== p.id);
    F.file.push({ id: p.id, nom: p.nom, mois: c.mois, montant: v, tape: F.v[id], avant: p.montant });
    suite(c);
  }

  /** La file, un montant à la fois : vider un poste rempli se confirme ; sans réponse, l'issue est incertaine et rien n'est renvoyé. */
  function suite(c) {
    if (S.env || !F.file.length) { return; }
    const x = F.file.shift();
    const partir = () => {
      S.env = 'p:' + x.id; F.vol = x; S.msg = null; c.rendre();
      client().post('/exploitation/frais/poste', { mois: x.mois, poste: x.id, montant: x.montant })
        .then(r => { if (F.v[x.id] === x.tape) { delete F.v[x.id]; } S.msg = { cls: 'ok', texte: r.texte || 'Enregistré dans TF Buddy.' }; c.relire(r.mois || [x.mois]); })
        .catch(e => {
          const j = e.corps || {};
          S.msg = j.incertain ? { cls: 'incertain', texte: j.error || 'TF Buddy n’a pas répondu : issue incertaine, relisez.', relire: true }
            : { cls: 'ko', texte: j.error || j.texte || e.message, lien: j.magasin === false, relire: !!j.relire };
          if (j.incertain || j.relire) { F.file = []; }
        })
        .finally(() => { S.env = null; F.vol = null; c.rendre(); suite(c); });
    };
    if (x.montant === null && x.avant != null) {
      confirmer({ titre: `Vider « ${x.nom} » pour ${c.moisLib(x.mois)} ?`, texte: `${c.fU(x.avant)} dans TF Buddy : le poste redevient à remplir.`, bouton: 'Vider', danger: true })
        .then(oui => { if (oui) { partir(); } else { delete F.v[x.id]; c.rendre(); suite(c); } });
      return;
    }
    partir();
  }

  /** Un geste envoyé : le message de la réponse, ou celui du refus (incertain : relire, rien n'est renvoyé). */
  function envoyer(c, quoi, chemin, corps) {
    S.env = quoi; S.msg = null; c.rendre();
    client().post(chemin, corps)
      .then(r => { S.ed = null; S.msg = { cls: 'ok', texte: r.texte || 'Enregistré dans TF Buddy.' }; c.relire(r.mois || [c.mois]); })
      .catch(e => {
        const j = e.corps || {};
        S.msg = j.incertain ? { cls: 'incertain', texte: j.error || 'TF Buddy n’a pas répondu : issue incertaine, relisez.', relire: true }
          : { cls: 'ko', texte: j.error || j.texte || e.message, lien: j.magasin === false, relire: !!j.relire };
      })
      .finally(() => { S.env = null; c.rendre(); });
  }

  function brancher(c) {
    const R = document.querySelector('.frl');
    if (!R) { return; }
    st.shop = c.shop; st.api = c.api;
    const D = c.D || {}, L = D.detail || [], T = R.classList.contains('frs') ? D.structure : null;
    const ligne = id => L.find(l => String(l.id) === String(id));
    if (T) {
      R.querySelectorAll('[data-frsm]').forEach(el => {
        el.addEventListener('input', () => { F.v[el.dataset.frsm] = el.value; });
        // Le champ tenu : gardé tant qu'on ne l'a pas quitté soi-même (un champ ôté par un nouveau dessin n'est pas quitté).
        el.addEventListener('focus', () => { F.foc = el.dataset.frsm; });
        // Le montant part quand on quitte le champ, ou sur Entrée — pas sur « change » : le navigateur l'émet aussi quand
        // un nouveau dessin ôte un champ en cours de frappe, et « 39 » partirait pour « 390 ». Après le geste : Tab a
        // d'abord porté la main au champ suivant, que le dessin retrouve (F.foc).
        el.addEventListener('blur', () => setTimeout(() => {
          if (!el.isConnected || document.activeElement === el) { return; }
          if (F.foc === el.dataset.frsm) { F.foc = null; }
          poser(c, T, el.dataset.frsm);
        }, 0));
        el.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); poser(c, T, el.dataset.frsm); } });
      });
      // Le champ tenu avant le dessin le reste (un montant écrit redessine l'onglet pendant qu'on tape le suivant).
      const tenu = F.foc && R.querySelector('[data-frsm="' + F.foc + '"]');
      if (tenu && !tenu.disabled && (document.activeElement === document.body || !document.activeElement)) {
        // En cours de frappe : la suite s'écrit au bout ; sinon tout est pris, comme après Tab.
        tenu.focus(); try { if (F.v[F.foc] != null) { tenu.setSelectionRange(tenu.value.length, tenu.value.length); } else { tenu.select(); } } catch (e) { /* champ sans sélection */ }
      }
    }
    R.querySelectorAll('[data-act="tfb-connecter"]').forEach(b => b.addEventListener('click', () => client().connecter(() => { S.msg = null; c.rendre(); })));
    R.querySelectorAll('[data-frlf]').forEach(el => el.addEventListener(el.tagName === 'SELECT' ? 'change' : 'input', () => { if (S.ed) { S.ed[el.dataset.frlf] = el.value; } }));
    R.querySelectorAll('[data-frl]').forEach(b => b.addEventListener('click', () => {
      const a = b.dataset.frl, l = ligne(b.dataset.id);
      if (S.env) { return; }
      if (a === 'relire') { S.msg = null; c.relire([c.mois]); return; }
      if (a === 'modifier' && l) {
        S.ed = { id: l.id, date: l.date || c.mois + '-01', type: l.type == null ? '' : String(l.type), description: l.description || '', montant: String(l.montant).replace('.', ',') };
        S.msg = null; c.rendre(); return;
      }
      if (a === 'fermer') { S.ed = null; c.rendre(); return; }
      if (a === 'enregistrer' && S.ed) {
        const E = S.ed, m = montant(E.montant);
        if (!E.type) { S.msg = { cls: 'ko', texte: 'Choisissez le type de frais.' }; c.rendre(); return; }
        if (!/^\d{4}-\d{2}-\d{2}$/.test(E.date)) { S.msg = { cls: 'ko', texte: 'Indiquez la date du frais.' }; c.rendre(); return; }
        if (!(m > 0)) { S.msg = { cls: 'ko', texte: 'Le montant : un nombre positif.' }; c.rendre(); return; }
        envoyer(c, E.id, '/exploitation/frais/modifier', { id: E.id, mois: c.mois, type: +E.type, date: E.date, montant: Math.round(m * 100) / 100, description: E.description.trim() });
        return;
      }
      if (a === 'supprimer' && l) {
        confirmer({ titre: 'Supprimer ce frais dans TF Buddy ?', texte: `${l.poste || l.typeNom} · ${c.fU(l.montant)}${l.date ? ' · ' + c.fD(l.date) : ''}`, bouton: 'Supprimer', danger: true })
          .then(oui => { if (oui && !S.env) { envoyer(c, l.id, '/exploitation/frais/supprimer', { id: l.id, mois: c.mois }); } });
        return;
      }
      if (a === 'copier') {
        const n = T ? (T.nLignes || 0) : L.length;
        // Le singulier dit (B10) : « Le frais déjà saisi … sera remplacé ».
        confirmer({ titre: `Copier les frais de ${c.moisLib(prec(c.mois))} dans ${c.moisLib(c.mois)} ?`, bouton: 'Copier', danger: n > 0,
          texte: n > 1 ? `Les ${n} frais déjà saisis pour ${c.moisLib(c.mois)} seront remplacés.` : (n === 1 ? `Le frais déjà saisi pour ${c.moisLib(c.mois)} sera remplacé.` : '') })
          .then(oui => { if (oui && !S.env) { envoyer(c, 'copier', '/exploitation/frais/copier', { mois: c.mois, remplace: n }); } });
      }
    }));
  }

  /**
   * La fenêtre de confirmation du design system (§7.11, `.confirm`) à la place de window.confirm (05/12/2026, audit complet,
   * part 3, D3) : un titre, une ligne, « Revenir » et le bouton de l'action (bordeaux plein s'il détruit). Échap ou le fond
   * referment sans rien faire. Rend une promesse : true si l'action est confirmée.
   */
  function confirmer(o) {
    const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const vieux = document.querySelector('.frl-fen'); if (vieux) { vieux.remove(); }
    const el = document.createElement('div');
    el.className = 'confirm frl-fen';
    el.innerHTML = `<div class="confirm__box card" role="dialog" aria-modal="true" aria-labelledby="frl-fen-t"><h3 id="frl-fen-t">${esc(o.titre)}</h3>${o.texte ? `<p class="frl-fen-p">${esc(o.texte)}</p>` : ''}
      <div class="confirm__actions"><button type="button" class="btn btn--ghost" data-frc="non">Revenir</button><button type="button" class="btn ${o.danger ? 'confirm__danger' : 'btn--primary'}" data-frc="oui">${esc(o.bouton || 'Confirmer')}</button></div></div>`;
    document.body.appendChild(el);
    return new Promise(fin => {
      const fermer = oui => { document.removeEventListener('keydown', clavier); el.remove(); fin(oui); };
      const clavier = e => { if (e.key === 'Escape') { fermer(false); } };
      document.addEventListener('keydown', clavier);
      el.addEventListener('click', e => { const b = e.target.closest('[data-frc]'); if (b) { fermer(b.dataset.frc === 'oui'); } else if (e.target === el) { fermer(false); } });
      el.querySelector('[data-frc="oui"]').focus();
    });
  }

  window.DashFrais = { html, brancher, confirmer, structure };
})();
