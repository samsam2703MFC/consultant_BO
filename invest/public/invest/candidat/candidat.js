/* L'espace du candidat : où il en est, ce qu'il manque, ses rendez-vous, sa présentation, ses investisseurs. */
(async function () {
  const { $, $$, es, eu, LI, api, agir, jour, heure, lienDoc } = INVEST, z = $('#nvue');
  let D;
  const charger = async () => { D = await api('GET', 'candidat'); };
  $('#sortir').onclick = INVEST.sortir;
  try { await charger(); } catch (e) { if (e.code === 401 || e.code === 403) { location.replace('../connexion/'); return; } z.innerHTML = `<div class="avert">${es(e.message)}</div>`; return; }
  const sujet = () => D.projet ? D.projet.ville : 'mon magasin', prenom = D.moi.nom.split(' ')[0], vide = t => `<p class="vide">${t}</p>`;
  const ETAT = { interet: 'Intérêt signalé', contrat: 'Contrat à signer', en_cours: 'Versé' };

  function manque() {
    const p = D.presentation, c = p.contenu, L = [], b = '<button class="btn b pt" data-c="presentation">Ouvrir</button>';
    if (p.statut === 'corriger') L.push(['Corriger votre présentation', es(p.motif), b]);
    else if (p.statut !== 'envoye' && !p.enLigne) L.push(['Votre présentation', c.mot && c.presentation && c.projet ? 'À nous envoyer pour relecture' : 'À écrire, puis à nous envoyer', b]);
    if (!D.cv) L.push(['CV', 'En PDF', b]);
    if (!c.video) L.push(['Vidéo', '1 min 30, avec votre téléphone : qui vous êtes et pourquoi ce magasin', b]);
    return L;
  }
  function parcours() {
    const P = D.projet, E = D.etapes, M = manque(), n = M.length, e = P ? P.etape : 0;
    const R = [...D.rendezVous.map(r => ({ d: r.debut, t: r.titre, l: r.visio ? 'En visio' : r.lieu, a: r.avec, v: r.lien })), ...D.rencontres.map(r => ({ d: r.debut, t: 'Rencontre avec un investisseur', l: r.lieu, a: r.nom }))].sort((a, b) => a.d < b.d ? -1 : 1);
    z.innerHTML = `<h2>Bonjour ${es(prenom)}</h2><p class="lead" style="margin-top:6px">${P ? `Votre magasin : ${es(P.ville)}. ${INVEST.ouverture(P.ouverture).replace(/^./, c => c.toUpperCase())}.` : 'Votre emplacement n’est pas encore choisi.'}</p>${D.crmMuet ? '<p class="s m">Ces informations datent de la dernière mise à jour.</p>' : ''}
<div class="det"><div class="pile"><div class="car"><h3>${n ? `Il manque encore ${n} ${n > 1 ? 'choses' : 'chose'}` : 'Votre dossier est complet'}</h3>${n ? M.map(m => `<div class="lg3" style="grid-template-columns:minmax(0,1fr) auto"><div><b>${m[0]}</b><div class="s m">${m[1]}</div></div>${m[2]}</div>`).join('') : '<p style="margin-top:10px;font-weight:300">Rien à faire pour le moment. Nous vous prévenons dès que ça avance.</p>'}${D.presentation.statut === 'envoye' ? '<p class="s m" style="margin-top:16px">De notre côté : nous relisons votre présentation.</p>' : ''}</div>
<div class="car"><h3>Vos rendez-vous</h3>${R.map(x => `<div class="rvc"><div><b>${jour(x.d)}</b><div class="s">${heure(x.d)}</div></div><div><b>${es(x.t)}</b><div class="s">${es(x.l)}</div>${x.a ? `<div class="s m">Avec ${es(x.a)}</div>` : ''}</div><div class="rva">${x.v ? `<a class="btn b pt" target="_blank" rel="noopener noreferrer" href="${es(x.v)}">Rejoindre la visio</a>` : ''}</div></div>`).join('') || vide('Aucun rendez-vous prévu.')}</div></div>
<aside class="col car">${P && E.length ? `<h3>Étape ${e} sur ${E.length}</h3><div class="fil" style="margin-top:14px;grid-template-columns:repeat(${E.length},1fr)" role="img" aria-label="Étape ${e} sur ${E.length}">${E.map((_, i) => `<i class="${i < e ? 'f' : ''}"></i>`).join('')}</div><b class="tt" style="margin-top:18px">Maintenant</b><p style="font-weight:300">${es(E[e - 1])}</p>${E[e] ? `<b class="tt" style="margin-top:18px">Ensuite</b><p style="font-weight:300">${es(E[e])}</p>` : ''}<details><summary>Voir les ${E.length} étapes</summary><ol>${E.map((t, i) => `<li class="${i === e - 1 ? 'ici' : ''}"><b>${es(t)}</b>${i < e - 1 ? '<span class="s m">Fait</span>' : ''}</li>`).join('')}</ol></details>` : '<h3>Votre parcours</h3>' + vide('Il commence dès que votre emplacement est choisi.')}</aside></div>`;
  }
  function investisseurs() {
    z.innerHTML = `<h2>Mes investisseurs</h2><p class="lead" style="margin-top:6px">Ils prêtent de l'argent à votre magasin, ou envisagent de le faire.</p><div class="car" style="margin-top:22px">${D.projet && D.projet.reuni ? `<p>${D.projet.reuni.reste > 0 ? 'Il manque ' + eu(D.projet.reuni.reste) + ' sur ' + eu(D.projet.reuni.but) + '.' : 'Le montant est réuni.'}</p><div style="margin-top:10px">${INVEST.jauge(D.projet.reuni)}</div>` : ''}${D.investisseurs.length ? `<div class="tb"><table class="qui" style="margin-top:18px"><tbody>${D.investisseurs.map(x => `<tr><td>${es(x.nom)}${x.description ? `<div class="s m">${es(x.description)}</div>` : ''}${x.incognito ? '<div class="s m">Reste incognito. Ne donnez pas son nom.</div>' : ''}</td><td data-l="État">${ETAT[x.statut] || ''}</td><td class="r" data-l="Montant">${eu(x.montant)}</td></tr>`).join('')}</tbody></table></div>` : vide('Pas encore d’investisseur.')}</div>`;
  }
  function presentation() {
    const p = D.presentation, c = p.contenu, X = c.experience && c.experience.length ? c.experience : [['', ''], ['', '']], T = (k, l, n, r) => `<label class="ch">${l}${r ? `<textarea name="${k}" rows="${r}" maxlength="${n}">${es(c[k])}</textarea>` : `<input name="${k}" maxlength="${n}" value="${es(c[k])}">`}</label>`, xp = x => `<div class="xp"><label class="ch">Période<input data-x="0" maxlength="60" value="${es(x[0])}"></label><label class="ch">Métier<input data-x="1" maxlength="200" value="${es(x[1])}"></label></div>`, rel = p.statut === 'envoye';
    z.innerHTML = `<h2>Ma présentation</h2><p class="lead" style="margin-top:6px">Les investisseurs liront ce que vous écrivez ici.</p><form id="fp" class="det" style="display:grid"><div class="pile">
<div class="car"><h3>Moi</h3><div class="dl2">${T('age', 'Âge', 20)}${T('metier', 'Mon métier aujourd’hui', 120)}</div>${T('mot', 'Ma phrase', 300)}${T('presentation', 'Qui je suis', 1500, 5)}</div>
<div class="car"><h3>Mon expérience</h3><div id="xps">${X.map(xp).join('')}</div><button type="button" class="lien" id="plus" style="margin-top:14px">Ajouter une expérience</button></div>
<div class="car"><h3>Ma formation</h3><div class="dl2">${T('formation', 'Formation', 200)}${T('langues', 'Langues', 120)}</div></div>
<div class="car"><h3>Mon projet pour ${es(sujet())}</h3>${T('projet', 'Ce que je veux y faire', 1500, 5)}</div></div>
<aside class="col car"><h3>Mes fichiers</h3><dl style="margin:12px 0 6px">${LI('CV', D.cv ? lienDoc(D.cv) : 'À ajouter')}</dl><label class="btn b pt" style="position:relative">${D.cv ? 'Remplacer le CV' : 'Ajouter le CV'}<input type="file" id="cv" accept="application/pdf" aria-label="CV en PDF" style="position:absolute;inset:0;opacity:0;cursor:pointer"></label>${T('video', 'Lien de ma vidéo (YouTube, Vimeo…)', 300)}
<label class="acc" style="margin-top:20px"><input type="checkbox" name="accord" ${p.accord ? 'checked' : ''}><span>Les investisseurs peuvent voir ma présentation et mon CV. Je peux les retirer quand je veux.</span></label>
<button class="btn" value="envoyer" style="width:100%;margin-top:18px" ${rel ? 'disabled' : ''}>${rel ? 'En relecture' : 'Envoyer pour relecture'}</button><button class="lien" value="garder" style="margin-top:8px">Enregistrer sans envoyer</button>
<p class="err" role="alert"></p><p class="s" id="dit" style="margin-top:8px">${p.statut === 'corriger' ? `<b style="font-weight:500">À corriger :</b> ${es(p.motif)}` : rel ? 'Nous relisons votre présentation.' + (p.enLigne ? ' En attendant, l’ancienne reste en ligne.' : '') : p.enLigne ? '<span class="ok">Votre présentation est en ligne.</span>' : 'Nous la relisons avant de la mettre en ligne.'}</p>${p.enLigne || p.accord ? '<button type="button" class="lien" id="ret">Retirer ma présentation</button>' : ''}</aside></form>`;
    const f = $('#fp'), lire = () => ({ ...Object.fromEntries(['age', 'metier', 'mot', 'presentation', 'formation', 'langues', 'projet', 'video'].map(k => [k, f.elements[k].value])), experience: $$('.xp', f).map(x => $$('input', x).map(i => i.value)), accord: f.elements.accord.checked });
    const garder = async envoyer => { await api('PUT', 'candidat/presentation', { ...lire(), envoyer }); await charger(); };
    $('#plus').onclick = () => { if ($$('.xp', f).length < 8) $('#xps').insertAdjacentHTML('beforeend', xp(['', ''])); };
    f.onsubmit = e => { e.preventDefault(); const b = e.submitter, en = !b || b.value === 'envoyer'; agir(b || $('button', f), async () => { if (en && !f.elements.accord.checked) throw new Error('Cochez d’abord l’accord.'); await garder(en); presentation(); if (!en) $('#dit').innerHTML = '<span class="ok">Enregistré.</span>'; }); };
    /* Le texte en cours est gardé avant de recharger la page avec le CV, sauf s'il est déjà en relecture. */
    $('#cv').onchange = e => { const q = e.target, d = new FormData(); if (!q.files[0]) return; d.append('fichier', q.files[0]); agir(q, async () => { await api('POST', 'candidat/cv', d); if (rel) await charger(); else await garder(false); presentation(); }); };
    if ($('#ret')) $('#ret').onclick = e => { if (confirm('Retirer votre présentation ? Les investisseurs ne la verront plus.')) agir(e.target, async () => { await api('DELETE', 'candidat/presentation'); await charger(); presentation(); }); };
  }
  const V = { parcours, presentation, investisseurs };
  const rendre = () => { const v = V[location.hash.slice(1)] ? location.hash.slice(1) : 'parcours'; $$('header [data-c]').forEach(b => b.dataset.c === v ? b.setAttribute('aria-current', 'page') : b.removeAttribute('aria-current')); V[v](); };
  document.addEventListener('click', e => { const b = e.target.closest('[data-c]'); if (b) location.hash = b.dataset.c; });
  addEventListener('hashchange', () => { rendre(); scrollTo({ top: 0, behavior: 'instant' }); });
  rendre();
})();
