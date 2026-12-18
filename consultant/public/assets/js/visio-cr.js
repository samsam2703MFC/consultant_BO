/* Le compte rendu d'une visio, au bureau (18/12/2026, docs/maquettes/visio-sujets, écrans 4 et 7), sous la carte Visio de
 * visites.js : sujet par sujet, la réponse au franchisé (elle part dans le helpdesk), le statut après la visio, les actions
 * du plan (pour le franchisé ou le franchiseur, qui, priorité, échéance) ; « Aperçu du PDF » ; « Terminer et envoyer le
 * compte rendu aux N participants ». Après l'envoi : le plan d'action de la visio, et « Terminer » une action avec sa preuve
 * (une capture d'écran, ou un courriel reçu à helpdesk@).
 *
 * Script classique : window.VisioCR.monter(el, visiteId, { api, racine, qui }) — visites.js redessine tout par innerHTML, le
 * composant garde son propre nœud et s'y remet à chaque rendu (son état, son curseur). Routes : GET|PUT
 * /visites/{id}/visio/compte-rendu, POST …/envoyer, …/renvoyer, GET …/pdf, POST /visio/sujet, GET /helpdesk/courriels,
 * POST /plans/{id}/terminer. */
(function () {
  'use strict';
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fD = d => d ? String(d).slice(8, 10) + '/' + String(d).slice(5, 7) : '';
  const fDL = d => d ? fD(d) + '/' + String(d).slice(0, 4) : '';
  const fDH = d => d ? fD(d) + ' à ' + String(d).slice(11, 16) : '';
  const plusJours = (d, n) => { const t = new Date(String(d).slice(0, 10) + 'T12:00:00'); t.setDate(t.getDate() + n); return t.getFullYear() + '-' + String(t.getMonth() + 1).padStart(2, '0') + '-' + String(t.getDate()).padStart(2, '0'); };
  const cle = () => 'a' + Math.random().toString(36).slice(2, 10);
  const ST = { NEW: 'ko', IN_PROGRESS: 'att', RESOLVED: 'ok', CLOSED: 'ok', CANCELLED: '' };
  const CSS = `
  .vcr{background:var(--color-surface,#fff);border:1px solid var(--color-border-tertiary,#e5ddd5);border-radius:12px;padding:16px 18px;margin:12px 0;font-family:var(--font-ui)}
  .vcr h3{font:400 19px var(--font-display);margin:0}.vcr .mu{color:var(--color-text-muted);font-size:12.5px}.vcr .ko{color:var(--stop)}.vcr .att{color:var(--prize-ink)}.vcr .ok{color:var(--green)}
  .vcr-t{display:flex;align-items:baseline;gap:12px;flex-wrap:wrap;padding-bottom:10px;border-bottom:1px solid var(--color-border-tertiary,#e5ddd5)}
  .vcr-sj{display:grid;grid-template-columns:minmax(170px,24%) 1fr;gap:12px 22px;padding:14px 0;border-bottom:1px solid var(--color-border-tertiary,#e5ddd5)}
  .vcr-sj .ti{font-size:15px}.vcr-sj .m{font-size:12px;color:var(--color-text-muted);margin-top:3px}.vcr-sj .m b{font-weight:400;color:var(--color-primary,var(--accent))}
  .vcr-ph{display:flex;gap:6px;margin-top:8px;flex-wrap:wrap}.vcr-ph img{width:64px;height:64px;object-fit:cover;border-radius:6px;border:1px solid var(--color-border-tertiary,#e5ddd5)}
  .vcr-lab{font-size:12px;color:var(--color-text-muted);margin-bottom:4px}
  .vcr textarea,.vcr input[type=text],.vcr input[type=date],.vcr select{box-sizing:border-box;border:1px solid var(--color-border-secondary,#cfc5bb);border-radius:7px;padding:7px 9px;font:13.5px/1.4 var(--font-ui);background:var(--color-surface,#fff);color:inherit}
  .vcr textarea{width:100%;min-height:40px;resize:vertical}.vcr-ac textarea{min-height:0;resize:none}
  .vcr-ac{display:grid;grid-template-columns:60px 168px 140px minmax(180px,1fr) 112px 136px 18px;gap:8px;align-items:center;margin-top:8px}
  .vcr-ac.h{margin-top:10px;font:400 10px var(--font-ui);letter-spacing:.06em;text-transform:uppercase;color:var(--color-text-muted)}
  .vcr-ac .k{font-size:12.5px;color:var(--color-text-muted)}.vcr-ac input[type=text],.vcr-ac select,.vcr-ac input[type=date]{width:100%}
  .vcr-seg{display:inline-flex;background:var(--color-background-secondary,#F1ECE6);border-radius:8px;padding:2px}
  .vcr-seg button{border:none;background:none;border-radius:6px;padding:5px 10px;font:400 12.5px var(--font-ui);color:var(--color-text-muted);cursor:pointer}
  .vcr-seg button.on{background:var(--color-surface,#fff);color:var(--color-text,var(--ink));box-shadow:0 0 0 1px var(--color-border-secondary,#cfc5bb)}
  .vcr-x{border:none;background:none;color:#8C857E;cursor:pointer}
  .vcr-apres{display:flex;gap:12px;align-items:center;margin-top:10px;flex-wrap:wrap;font-size:13px}
  .vcr-lien{border:none;background:none;padding:0;font:400 13px var(--font-ui);color:inherit;text-decoration:underline;cursor:pointer}
  .vcr-btn{display:inline-flex;align-items:center;white-space:nowrap;border:1px solid var(--color-border-secondary,#cfc5bb);background:var(--color-surface,#fff);border-radius:7px;min-height:38px;padding:0 14px;font:400 13px var(--font-ui);color:inherit;cursor:pointer;text-decoration:none}
  .vcr-btn.p{background:var(--color-primary,var(--accent));border-color:var(--color-primary,var(--accent));color:#fff}.vcr-btn:disabled{opacity:.5;cursor:default}
  .vcr-pied{display:flex;gap:10px;align-items:center;justify-content:flex-end;flex-wrap:wrap;padding-top:12px}.vcr-pied .mu{margin-right:auto}
  .vcr-nv{display:grid;grid-template-columns:200px 1fr;gap:8px;margin-top:10px;padding:10px;border:1px solid var(--color-border-tertiary,#e5ddd5);border-radius:10px}.vcr-nv textarea,.vcr-nv .b{grid-column:1/-1}.vcr-nv .b{display:flex;gap:8px}
  .vcr-pa{display:grid;grid-template-columns:78px 1fr 170px 40px 96px 92px;gap:10px;align-items:center;padding:9px 0;border-top:1px solid var(--color-border-tertiary,#e5ddd5);font-size:13px}
  .vcr-pa .n{color:var(--color-text-muted);font-size:12px}
  .vcr-fond{position:fixed;inset:0;background:rgba(28,26,23,.35);display:flex;align-items:center;justify-content:center;z-index:1000;padding:16px}
  .vcr-mod{background:var(--color-surface,#fff);border-radius:14px;max-width:960px;width:100%;max-height:92vh;overflow:auto;padding:20px 22px;font-family:var(--font-ui)}
  .vcr-mod h2{font:400 22px var(--font-display);margin:4px 0}
  .vcr-pr{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-top:10px}
  .vcr-pr>div{border:1px solid var(--color-border-tertiary,#e5ddd5);border-radius:12px;padding:14px}.vcr-pr>div.on{border:2px solid var(--color-primary,var(--accent));padding:13px}
  .vcr-pr h4{font:400 15px var(--font-ui);margin:0 0 4px}
  .vcr-cap{margin-top:10px;border:1px dashed var(--color-border-secondary,#cfc5bb);border-radius:10px;min-height:120px;display:flex;align-items:center;justify-content:center;gap:12px;padding:10px;text-align:center;font-size:12.5px;color:var(--color-text-muted)}
  .vcr-cap img{max-width:180px;max-height:140px;border-radius:6px}
  .vcr-cr{display:grid;grid-template-columns:22px 1fr auto;gap:2px 10px;padding:9px 0;border-top:1px solid var(--color-border-tertiary,#e5ddd5);font-size:13px;cursor:pointer}
  .vcr-cr small{grid-column:2/3;color:var(--color-text-muted);font-size:12px}.vcr-cr .ex{grid-column:2/4;font-size:12px;white-space:pre-line;color:var(--color-text-muted)}
  .vcr-rad{width:16px;height:16px;border-radius:50%;border:1.5px solid var(--color-border-secondary,#cfc5bb);margin-top:2px}.vcr-rad.on{border:5px solid var(--color-primary,var(--accent))}
  .vcr-mp{display:flex;gap:12px;align-items:center;justify-content:flex-end;margin-top:14px;padding-top:12px;border-top:1px solid var(--color-border-tertiary,#e5ddd5)}.vcr-mp .mu{margin-right:auto}
  @media (max-width:900px){.vcr-sj{grid-template-columns:1fr}.vcr-ac{grid-template-columns:1fr 1fr}.vcr-ac.h{display:none}.vcr-pr{grid-template-columns:1fr}.vcr-pa{grid-template-columns:1fr 1fr}}`;

  const ETATS = {};   // visiteId → état

  function styles() {
    if (document.getElementById('vcr-css')) { return; }
    const s = document.createElement('style'); s.id = 'vcr-css'; s.textContent = CSS; document.head.appendChild(s);
  }

  function monter(el, id, o) {
    styles();
    id = String(id);
    let E = ETATS[id];
    if (!E) {
      E = ETATS[id] = { id, o, root: document.createElement('div'), d: null, erreur: null, busy: false, msg: null, ko: false, nv: null, mod: null, sale: false, minuterie: null, focus: null };
      E.root.className = 'vcr';
      E.root.addEventListener('click', e => clic(E, e));
      E.root.addEventListener('input', e => saisie(E, e));
      E.root.addEventListener('change', e => change(E, e));
      E.root.addEventListener('focusin', e => { E.focus = e.target; });
      E.root.addEventListener('paste', e => coller(E, e));
      E.root.addEventListener('dragover', e => { if (E.mod) { e.preventDefault(); } });
      E.root.addEventListener('drop', e => deposer(E, e));
      lire(E);
      setInterval(() => { if (document.body.contains(E.root) && !E.sale && !E.busy && !E.mod && !E.nv && !E.root.contains(document.activeElement)) { lire(E); } }, 45000);
    }
    E.o = o;
    const f = E.focus && E.root.contains(E.focus) && document.activeElement === document.body ? { el: E.focus, a: E.focus.selectionStart, b: E.focus.selectionEnd } : null;
    el.appendChild(E.root);
    if (f) { try { f.el.focus(); if (f.a != null && f.el.setSelectionRange) { f.el.setSelectionRange(f.a, f.b); } } catch (e) { /* champ sans curseur */ } }
    if (!E.root.innerHTML) { dessiner(E); }
  }

  const api = (E, p) => E.o.api.replace(/\/$/, '') + p;
  function appel(E, m, p, corps) {
    return fetch(api(E, p), { method: m, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: corps === undefined ? undefined : JSON.stringify(corps) })
      .then(r => r.json().then(j => Object.assign({ _status: r.status }, j), () => ({ _status: r.status, error: 'HTTP ' + r.status })), () => ({ _status: 0, error: 'pas de réponse du serveur', incertain: true }));
  }
  function lire(E) {
    appel(E, 'GET', '/visites/' + encodeURIComponent(E.id) + '/visio/compte-rendu').then(r => {
      if (r.error) { E.erreur = 'Le compte rendu ne se lit pas : ' + r.error; dessiner(E); return; }
      E.erreur = null; E.d = r;
      // Une échéance déjà différente de celle de sa priorité a été choisie à la main : elle ne suit plus la priorité.
      (E.d.sujets || []).forEach(s => (s.cr.actions || []).forEach(a => { a.manuelle = a.echeance !== echeanceDe(E, a.priorite); }));
      dessiner(E);
    });
  }
  const echeanceDe = (E, prio) => plusJours(E.d.visite.le, (E.d.delais || {})[prio] || 7);
  const sujet = (E, i) => E.d.sujets[Number(i)];
  const qui = E => (E.o.qui && E.o.qui()) || 'Cockpit';

  /** Le brouillon part 1,2 s après la dernière saisie (PUT compte-rendu), sans redessiner. */
  function garder(E) {
    E.sale = true; clearTimeout(E.minuterie);
    E.minuterie = setTimeout(() => sauver(E), 1200);
  }
  function corps(E) {
    return { sujets: E.d.sujets.map(s => ({ id: s.id, reponse: s.cr.reponse, statut: s.cr.statut, actions: s.cr.actions.map(a => ({ cle: a.cle, titre: a.titre, pour: a.pour, qui: a.qui, priorite: a.priorite, echeance: a.echeance })) })) };
  }
  function sauver(E) {
    clearTimeout(E.minuterie);
    if (!E.d || E.d.visite.crEnvoyeLe) { return Promise.resolve({ ok: true }); }
    return appel(E, 'PUT', '/visites/' + encodeURIComponent(E.id) + '/visio/compte-rendu', corps(E)).then(r => {
      if (r.error) { E.msg = 'Brouillon non gardé : ' + r.error; E.ko = true; dessiner(E); return r; }
      E.sale = false; return r;
    });
  }

  function quiOptions(E, a) {
    if (a.pour === 'franchiseur') { return (E.d.consultants || []).map(c => ({ v: c.id, nom: c.nom })); }
    return [{ v: 'franchise', nom: 'Le franchisé' }, { v: 'equipe', nom: 'L’équipe' }];
  }

  function actionHtml(E, i, j, a) {
    const o = quiOptions(E, a);
    return `<div class="vcr-ac"><span class="k">${a.question || /^Répondre\s*:/.test(a.titre) ? 'Question' : 'Action'}</span>
      <span class="vcr-seg"><button data-a="pour" data-s="${i}" data-j="${j}" data-v="franchise" class="${a.pour === 'franchise' ? 'on' : ''}">Franchisé</button><button data-a="pour" data-s="${i}" data-j="${j}" data-v="franchiseur" class="${a.pour === 'franchiseur' ? 'on' : ''}">Franchiseur</button></span>
      <select data-f="qui" data-s="${i}" data-j="${j}">${o.map(x => `<option value="${esc(x.v)}"${x.v === a.qui ? ' selected' : ''}>${esc(x.nom)}</option>`).join('')}</select>
      <textarea data-f="titre" data-s="${i}" data-j="${j}" rows="1" maxlength="190" placeholder="L’action, en une phrase">${esc(a.titre)}</textarea>
      <span class="vcr-seg">${['P0', 'P1', 'P2'].map(p => `<button data-a="prio" data-s="${i}" data-j="${j}" data-v="${p}" class="${a.priorite === p ? 'on' : ''}">${p}</button>`).join('')}</span>
      <input type="date" data-f="echeance" data-s="${i}" data-j="${j}" value="${esc(a.echeance)}">
      <button class="vcr-x" data-a="retirer" data-s="${i}" data-j="${j}" title="retirer">✕</button></div>`;
  }

  function sujetHtml(E, s, i) {
    const racine = E.o.racine || E.o.api.replace(/api\/cockpit\/?$/, '');
    const meta = s.arrive ? `${esc(s.domaineNom)}${s.ref ? ' · ' + esc(s.ref) : ''}<br><b>arrivé à ${esc(s.arrive)}${s.par ? ' · ' + esc(s.par) : ''} · pendant la visio</b>`
      : `${esc(s.domaineNom)}${s.ref ? ' · ' + esc(s.ref) : ''}<br>${s.cree ? 'demandé le ' + esc(fD(s.cree)) + ' · ' : ''}<span class="${ST[s.statut] || ''}">${esc(s.statutNom)}</span>`;
    const A = s.cr.actions || [];
    return `<div class="vcr-sj"><div><div class="ti">${esc(s.titre)}</div><div class="m">${meta}</div>
        ${(s.photos || []).length ? `<div class="vcr-ph">${s.photos.map(p => `<a href="${esc(racine + p)}" target="_blank" rel="noopener"><img src="${esc(racine + p)}" alt=""></a>`).join('')}</div>` : ''}</div>
      <div><div class="vcr-lab">Réponse au franchisé${s.envoye && s.envoye.reponse ? ' · <span class="ok">partie dans le helpdesk</span>' : ''}</div>
        <textarea data-f="reponse" data-s="${i}" rows="1" placeholder="Ce que le bureau répond : elle part dans le helpdesk">${esc(s.cr.reponse)}</textarea>
        ${A.length ? '<div class="vcr-ac h"><span></span><span>Pour</span><span>Qui</span><span>Action du plan</span><span>Priorité</span><span>Échéance</span><span></span></div>' + A.map((a, j) => actionHtml(E, i, j, a)).join('') : ''}
        <div class="vcr-apres"><span>Après la visio</span><span class="vcr-seg"><button data-a="statut" data-s="${i}" data-v="IN_PROGRESS" class="${s.cr.statut !== 'RESOLVED' ? 'on' : ''}">En cours</button><button data-a="statut" data-s="${i}" data-v="RESOLVED" class="${s.cr.statut === 'RESOLVED' ? 'on' : ''}">Résolue</button></span>
          <button class="vcr-lien" data-a="action" data-s="${i}">+ Action</button><button class="vcr-lien" data-a="question" data-s="${i}">+ Question</button></div></div></div>`;
  }

  function nvHtml(E) {
    const N = E.nv; const D = E.d.domaines || {};
    return `<div class="vcr-nv"><select data-f="nv-domaine"><option value="">Le sujet</option>${Object.keys(D).filter(k => k !== 'webshop_billing_vat_conflict').map(k => `<option value="${esc(k)}"${N.domaine === k ? ' selected' : ''}>${esc(D[k])}</option>`).join('')}</select>
      <input type="text" data-f="nv-titre" maxlength="190" value="${esc(N.titre)}" placeholder="Le titre"><textarea data-f="nv-desc" rows="2" placeholder="La demande">${esc(N.description)}</textarea>
      <div class="b"><button class="vcr-btn p" data-a="nv-envoyer" ${N.busy ? 'disabled' : ''}>${N.busy ? 'Envoi…' : 'Créer la demande et l’ajouter'}</button><button class="vcr-btn" data-a="nv-annuler">Annuler</button></div></div>`;
  }

  function planHtml(E) {
    const A = E.d.actions || [];
    if (!A.length) { return '<p class="mu">Aucune action décidée.</p>'; }
    return A.map(a => `<div class="vcr-pa"><span class="n">${esc(a.numero)}</span><span>${esc(a.titre)}</span><span class="mu">${esc(a.pourNom + ' · ' + a.qui)}</span><span class="${a.priorite === 'P0' ? 'ko' : ''}">${esc(a.priorite)}</span>
      <span class="mu">${a.echeance ? 'avant le ' + esc(fD(a.echeance)) : ''}</span>
      <span>${a.etat === 'fait' ? `<span class="ok">fait${a.preuve ? ' · preuve' : ''}</span>` : `<button class="vcr-btn" data-a="terminer" data-v="${a.id}">Terminer</button>`}</span></div>`).join('');
  }

  function modHtml(E) {
    const M = E.mod; const a = M.action; const C = M.courriels;
    const adr = (C && C.adresse) || E.d.expediteur || 'helpdesk@atelierby.be';
    const noms = (E.d.participants || []).map(p => p.nom).join(', ');
    const liste = !C ? '<p class="mu">Lecture des courriels…</p>'
      : !C.actif && !(C.courriels || []).length ? `<p class="mu">La boîte ${esc(adr)} n’est pas encore lue par le cockpit : ses accès sont à mettre dans les clés (helpdesk_imap_*). La capture d’écran marche sans elle.</p>`
      : !(C.courriels || []).length ? '<p class="mu">Aucun courriel reçu pour ce magasin ces 60 derniers jours.</p>'
      : C.courriels.map(c => `<div class="vcr-cr" data-a="courriel" data-v="${c.id}"><span class="vcr-rad${M.courriel === c.id ? ' on' : ''}"></span><span>${esc(c.sujet || '(sans objet)')}</span><button class="vcr-lien" data-a="lire" data-v="${c.id}">${M.lu === c.id ? 'Fermer' : 'Lire'}</button>
          <small>${esc([c.deNom || c.de, c.paLu === a.id ? 'objet avec ' + a.numero : '', 'reçu le ' + fDH(c.recuLe)].filter(Boolean).join(' · '))}${c.paId && c.paId !== a.id ? ' · <span class="ko">preuve de ' + esc('PA-' + c.paId) + '</span>' : ''}</small>
          ${M.lu === c.id ? `<div class="ex">${esc(c.extrait)}${(c.pieces || []).length ? '\nPièces : ' + esc(c.pieces.map(p => p.nom).join(', ')) : ''}</div>` : ''}</div>`).join('');
    const pret = !!(M.capture || M.courriel) && !M.busy;
    return `<div class="vcr-fond" data-a="fond"><div class="vcr-mod" role="dialog" aria-modal="true">
      <div class="mu">${esc(a.numero)} · plan d’action de ${esc(E.d.visite.court)} · visio du ${esc(fD(E.d.visite.le))}</div><h2>${esc(a.titre)}</h2>
      <div class="mu">${esc(a.pourNom)} · ${esc(a.qui)} · <span class="${a.priorite === 'P0' ? 'ko' : ''}">${esc(a.priorite)}</span>${a.echeance ? ' · échéance ' + esc(fDL(a.echeance)) : ''}</div>
      <p style="margin:14px 0 0;font-size:14px">La preuve de fin <span class="mu">— une capture d’écran, ou un courriel reçu à ${esc(adr)}</span></p>
      <div class="vcr-pr"><div class="${M.capture ? 'on' : ''}"><h4>Capture d’écran</h4><div class="mu">Collée (Ctrl+V), glissée ou prise au téléphone.</div>
          <div class="vcr-cap">${M.capture ? `<img src="${M.capture}" alt=""><span>${esc(M.captureNom || 'capture')}<br><button class="vcr-lien" data-a="cap-retirer">Retirer</button></span>` : '<label style="cursor:pointer">Collez ou glissez la capture ici, ou <u>choisissez un fichier</u><input type="file" accept="image/*" data-f="cap" hidden></label>'}</div></div>
        <div class="${M.courriel ? 'on' : ''}"><h4>Courriel reçu à ${esc(adr)}</h4><div class="mu">Transférez la confirmation avec ${esc(a.numero)} dans l’objet : elle arrive ici toute seule. Sinon, choisissez-la.</div>${liste}</div></div>
      ${M.msg ? `<p class="ko" style="font-size:13px">${esc(M.msg)}</p>` : ''}
      <div class="vcr-mp"><span class="mu">À la fin : un courriel de confirmation part de ${esc(adr)}${noms ? ' à ' + esc(noms) : ''}, la preuve jointe.</span>
        <button class="vcr-btn" data-a="mod-fermer">Annuler</button><button class="vcr-btn p" data-a="mod-terminer" ${pret ? '' : 'disabled'}>${M.busy ? 'Un instant…' : 'Terminer l’action'}</button></div></div></div>`;
  }

  /** Le texte d'une action se lit en entier : son champ prend la hauteur de ses lignes. */
  function hauteur(t) { t.style.height = 'auto'; t.style.height = t.scrollHeight + 2 + 'px'; }

  function dessiner(E) {
    peindre(E);
    E.root.querySelectorAll('.vcr-ac textarea').forEach(hauteur);
  }
  function peindre(E) {
    if (E.erreur && !E.d) { E.root.innerHTML = `<p class="mu ko">${esc(E.erreur)}</p>`; return; }
    if (!E.d) { E.root.innerHTML = '<p class="mu">Lecture du compte rendu…</p>'; return; }
    const D = E.d; const v = D.visite; const envoye = !!v.crEnvoyeLe;
    const msg = E.msg ? `<p class="${E.ko ? 'ko' : 'ok'}" style="font-size:13px;margin:8px 0 0">${esc(E.msg)}</p>` : '';
    const pdf = api(E, '/visites/' + encodeURIComponent(E.id) + '/visio/compte-rendu/pdf');
    if (envoye) {
      E.root.innerHTML = `<div class="vcr-t"><h3>Le compte rendu</h3><span class="mu">envoyé le ${esc(fDH(v.crEnvoyeLe))} à ${(D.participants || []).length} participant${(D.participants || []).length > 1 ? 's' : ''}</span>
          <span style="flex:1"></span><a class="vcr-btn" href="${esc(pdf)}" target="_blank" rel="noopener">Le PDF</a><button class="vcr-btn" data-a="renvoyer" ${E.busy ? 'disabled' : ''}>Renvoyer le courriel</button></div>
        <div style="margin-top:8px">${planHtml(E)}</div>${msg}${E.mod ? modHtml(E) : ''}`;
      return;
    }
    const S = D.sujets || [];
    const nA = S.reduce((n, s) => n + s.cr.actions.length, 0);
    const nFr = S.reduce((n, s) => n + s.cr.actions.filter(a => a.pour === 'franchise').length, 0);
    const nP = (D.participants || []).length;
    E.root.innerHTML = `<div class="vcr-t"><h3>Les sujets · compte rendu</h3><span class="mu">la réponse part dans le helpdesk ; chaque action entre dans le plan d’action du magasin</span></div>
      ${D.erreur ? `<p class="mu ko">${esc(D.erreur)}</p>` : ''}
      ${S.length ? S.map((s, i) => sujetHtml(E, s, i)).join('') : '<p class="mu">Aucun sujet coché pour cette visio.</p>'}
      <div style="margin-top:10px">${E.nv ? nvHtml(E) : '<button class="vcr-btn" data-a="nv">+ Sujet venu pendant la visio</button>'}</div>
      <div class="vcr-pied"><span class="mu">${S.length} sujet${S.length > 1 ? 's' : ''} · ${nA} action${nA > 1 ? 's' : ''} du plan : ${nFr} pour le franchisé, ${nA - nFr} pour le franchiseur</span>
        <button class="vcr-btn" data-a="apercu">Aperçu du PDF</button>
        <button class="vcr-btn p" data-a="envoyer" ${E.busy || !nP ? 'disabled' : ''} ${nP ? '' : 'title="Aucun participant : ajoutez-les à l’étape 2 de la visite"'}>${E.busy ? 'Envoi…' : 'Terminer et envoyer le compte rendu aux ' + nP + ' participant' + (nP > 1 ? 's' : '')}</button></div>${msg}`;
  }

  function clic(E, e) {
    const b = e.target.closest('[data-a]'); if (!b || !E.root.contains(b)) { return; }
    const a = b.dataset.a; const s = b.dataset.s != null ? sujet(E, b.dataset.s) : null; const j = Number(b.dataset.j);
    if (a === 'fond') { if (e.target === b) { E.mod = null; dessiner(E); } return; }
    e.preventDefault();
    if (a === 'pour') {
      const x = s.cr.actions[j]; x.pour = b.dataset.v;
      x.qui = x.pour === 'franchiseur' ? (E.d.visite.consultantId || ((E.d.consultants || [])[0] || {}).id || '') : 'franchise';
      garder(E); dessiner(E); return;
    }
    if (a === 'prio') { const x = s.cr.actions[j]; x.priorite = b.dataset.v; if (!x.manuelle) { x.echeance = echeanceDe(E, x.priorite); } garder(E); dessiner(E); return; }
    if (a === 'retirer') { s.cr.actions.splice(j, 1); garder(E); dessiner(E); return; }
    if (a === 'statut') { s.cr.statut = b.dataset.v; garder(E); dessiner(E); return; }
    if (a === 'action' || a === 'question') {
      const q = a === 'question';
      s.cr.actions.push({ cle: cle(), titre: q ? 'Répondre : ' : '', pour: q ? 'franchiseur' : 'franchise', qui: q ? (E.d.visite.consultantId || '') : 'franchise', priorite: 'P1', echeance: echeanceDe(E, 'P1'), question: q });
      garder(E); dessiner(E);
      const champs = E.root.querySelectorAll(`[data-f="titre"][data-s="${b.dataset.s}"]`); const c = champs[champs.length - 1];
      if (c) { c.focus(); c.setSelectionRange(c.value.length, c.value.length); }
      return;
    }
    if (a === 'nv') { E.nv = { domaine: '', titre: '', description: '' }; dessiner(E); return; }
    if (a === 'nv-annuler') { E.nv = null; dessiner(E); return; }
    if (a === 'nv-envoyer') { nouveauSujet(E); return; }
    if (a === 'apercu') { const w = window.open('', '_blank'); sauver(E).then(() => { if (w) { w.location = api(E, '/visites/' + encodeURIComponent(E.id) + '/visio/compte-rendu/pdf'); } }); return; }
    if (a === 'envoyer') { envoyer(E); return; }
    if (a === 'renvoyer') {
      E.busy = true; dessiner(E);
      appel(E, 'POST', '/visites/' + encodeURIComponent(E.id) + '/visio/compte-rendu/renvoyer', { qui: qui(E) }).then(r => {
        E.busy = false; E.ko = !!r.error; E.msg = r.error ? 'Refusé : ' + r.error : 'Courriel renvoyé à ' + ((r.courriels && r.courriels.n) || 0) + ' participant(s).'; dessiner(E);
      });
      return;
    }
    if (a === 'terminer') { ouvrir(E, Number(b.dataset.v)); return; }
    if (a === 'mod-fermer') { E.mod = null; dessiner(E); return; }
    if (a === 'cap-retirer') { E.mod.capture = null; dessiner(E); return; }
    if (a === 'lire') { e.stopPropagation(); E.mod.lu = E.mod.lu === Number(b.dataset.v) ? null : Number(b.dataset.v); dessiner(E); return; }
    if (a === 'courriel') { const id = Number(b.dataset.v); E.mod.courriel = E.mod.courriel === id ? null : id; if (E.mod.courriel) { E.mod.capture = null; } dessiner(E); return; }
    if (a === 'mod-terminer') { terminer(E); }
  }

  function saisie(E, e) {
    const t = e.target; const f = t.dataset.f; if (!f) { return; }
    if (f.startsWith('nv-')) { E.nv[{ 'nv-titre': 'titre', 'nv-desc': 'description', 'nv-domaine': 'domaine' }[f]] = t.value; return; }
    const s = t.dataset.s != null ? sujet(E, t.dataset.s) : null; if (!s) { return; }
    if (f === 'reponse') { s.cr.reponse = t.value; garder(E); return; }
    // Une action tient sur une ligne (le plan, le courriel) : un retour à la ligne devient une espace.
    if (f === 'titre') { if (/\n/.test(t.value)) { const c = t.selectionStart; t.value = t.value.replace(/\s*\n\s*/g, ' '); t.setSelectionRange(c, c); } s.cr.actions[Number(t.dataset.j)].titre = t.value; hauteur(t); garder(E); }
  }
  function change(E, e) {
    const t = e.target; const f = t.dataset.f; if (!f) { return; }
    if (f === 'nv-domaine') { E.nv.domaine = t.value; return; }
    if (f === 'cap') { const fi = (t.files || [])[0]; if (fi) { capture(E, fi); } return; }
    const s = t.dataset.s != null ? sujet(E, t.dataset.s) : null; if (!s) { return; }
    const x = s.cr.actions[Number(t.dataset.j)];
    if (f === 'qui') { x.qui = t.value; garder(E); }
    if (f === 'echeance') { x.echeance = t.value; x.manuelle = t.value !== echeanceDe(E, x.priorite); garder(E); }
  }

  function nouveauSujet(E) {
    const N = E.nv;
    if (!N.domaine || !N.titre.trim() || !N.description.trim()) { E.msg = 'Le sujet, le titre et la demande sont requis.'; E.ko = true; dessiner(E); return; }
    N.busy = true; E.msg = null; dessiner(E);
    appel(E, 'POST', '/visio/sujet', { visite: E.id, domaine: N.domaine, titre: N.titre, description: N.description, qui: qui(E) }).then(r => {
      N.busy = false;
      if (r.error || r.ok === false) { E.msg = 'Refusé : ' + (r.error || 'sans réponse'); E.ko = true; dessiner(E); return; }
      E.nv = null; E.msg = 'Sujet ajouté : ' + (r.sujet && r.sujet.ref ? r.sujet.ref : 'demande créée') + '.'; E.ko = false;
      sauver(E).then(() => lire(E));
    });
  }

  function envoyer(E) {
    const vides = E.d.sujets.reduce((n, s) => n + s.cr.actions.filter(a => !String(a.titre).replace(/^Répondre : $/, '').trim()).length, 0);
    if (vides) { E.msg = vides + ' action' + (vides > 1 ? 's' : '') + ' sans texte : écrivez-la ou retirez-la.'; E.ko = true; dessiner(E); return; }
    const n = (E.d.participants || []).length;
    if (!window.confirm('Envoyer le compte rendu aux ' + n + ' participants ? Les réponses et les statuts partent dans le helpdesk, les actions entrent dans le plan d’action du magasin. Il ne se modifie plus ensuite.')) { return; }
    E.busy = true; E.msg = null; dessiner(E);
    sauver(E).then(r0 => {
      if (r0 && r0.error) { E.busy = false; dessiner(E); return; }
      appel(E, 'POST', '/visites/' + encodeURIComponent(E.id) + '/visio/compte-rendu/envoyer', { qui: qui(E) }).then(r => {
        E.busy = false;
        if (r.error) { E.msg = r.incertain ? 'Pas de réponse du serveur : relisez le compte rendu avant de recommencer.' : r.error; E.ko = true; lire(E); return; }
        const c = r.courriels || {};
        E.ko = !!(c.refus && c.refus.length);
        E.msg = 'Compte rendu envoyé : ' + (r.nouvelles || 0) + ' action(s) au plan, ' + (c.n || 0) + ' courriel(s)' + (c.pdf === false ? ', sans PDF (pas de moteur PDF sur le serveur)' : '')
          + (c.refus && c.refus.length ? ' · non parti : ' + c.refus.map(x => (x.a || '') + ' (' + x.motif + ')').join(', ') : '') + '.';
        lire(E);
      });
    });
  }

  /* --- terminer une action : la preuve --- */
  function ouvrir(E, id) {
    const a = (E.d.actions || []).find(x => x.id === id); if (!a) { return; }
    E.mod = { action: a, capture: null, courriel: null, courriels: null, lu: null, busy: false, msg: null };
    dessiner(E);
    appel(E, 'GET', '/helpdesk/courriels?plan=' + id).then(r => {
      if (!E.mod || E.mod.action.id !== id) { return; }
      E.mod.courriels = r.error ? { actif: false, courriels: [] } : r;
      const auto = (E.mod.courriels.courriels || []).find(c => c.paLu === id && (!c.paId || c.paId === id));
      if (auto && !E.mod.capture) { E.mod.courriel = auto.id; }
      dessiner(E);
    });
  }
  function capture(E, fichier) {
    if (!E.mod || !/^image\//.test(fichier.type || '')) { return; }
    const lec = new FileReader();
    lec.onload = () => { const img = new Image(); img.onload = () => {
      const k = Math.min(1, 1800 / Math.max(img.width, img.height)); const c = document.createElement('canvas');
      c.width = Math.round(img.width * k); c.height = Math.round(img.height * k); c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
      E.mod.capture = c.toDataURL('image/jpeg', 0.86); E.mod.captureNom = fichier.name || 'capture'; E.mod.courriel = null; E.mod.msg = null; dessiner(E); };
      img.src = lec.result; };
    lec.readAsDataURL(fichier);
  }
  function coller(E, e) {
    if (!E.mod) { return; }
    const it = [...((e.clipboardData && e.clipboardData.items) || [])].find(x => x.kind === 'file' && /^image\//.test(x.type));
    if (it) { e.preventDefault(); capture(E, it.getAsFile()); }
  }
  function deposer(E, e) {
    if (!E.mod) { return; }
    e.preventDefault();
    const f = [...((e.dataTransfer && e.dataTransfer.files) || [])].find(x => /^image\//.test(x.type)); if (f) { capture(E, f); }
  }
  function terminer(E) {
    const M = E.mod; if (!M || M.busy || !(M.capture || M.courriel)) { return; }
    M.busy = true; M.msg = null; dessiner(E);
    const corps = M.capture ? { capture: M.capture, client_id: 'vcr-' + M.action.id + '-' + Date.now().toString(36), qui: qui(E) } : { courriel: M.courriel, qui: qui(E) };
    appel(E, 'POST', '/plans/' + M.action.id + '/terminer', corps).then(r => {
      M.busy = false;
      if (r.error) { M.msg = r.incertain ? 'Pas de réponse du serveur : relisez le plan avant de recommencer.' : r.error; dessiner(E); return; }
      const c = r.confirmation || {};
      E.mod = null; E.ko = !c.envoye;
      E.msg = M.action.numero + ' terminée.' + (c.envoye ? ' Confirmation envoyée à ' + c.n + ' personne(s).' : ' Confirmation non partie : ' + (c.motif || 'sans réponse') + '.');
      lire(E);
    });
  }

  window.VisioCR = { monter };
})();
