/* Le questionnaire (maquette : invest/docs/maquettes/questionnaire/). Fermé tant que Gestion › Conditions ne l'ouvre pas ;
   d'ici là, l'équipe connectée au siège le voit en essai (?essai=1), et rien n'est envoyé. Le serveur choisit la réponse. */
(async function () {
  const { $, es, eu, api } = INVEST, q = $('#q'), V = '<span class="c"><svg viewBox="0 0 14 12"><path d="M1 6l4 4 8-9" fill="none" stroke="currentColor" stroke-width="2.2"/></svg></span>';
  const arret = t => { $('#ph').src = '../photos/pains.webp'; $('#acc').innerHTML = 'À <span class="scr">bientôt.</span>'; q.innerHTML = `<h1>${t}</h1><div class="pied"><a class="btn" href="../">Retour à la page</a></div>`; };
  let R, actions, essai = new URLSearchParams(location.search).has('essai');
  try { const d = await api('GET', 'public'); R = d.reglages; actions = !!d.actionsReste; if (essai) await api('GET', 'gestion/essai'); } catch (e) { arret(es(e.message)); return; }
  if (!R.questionnaire && !essai) { arret('Cette page n’est pas encore ouverte'); return; }
  let suite = essai ? null : sessionStorage.getItem('inv_suite'), prenom = suite ? sessionStorage.getItem('inv_prenom') || '' : '';
  const A = {}; let mot = '';
  const O = (nom, L, multi, un) => `<div class="op${un ? ' un' : ''}">${L.map(([k, b, t]) => `<label class="o"><input type="${multi ? 'checkbox' : 'radio'}" name="${nom}" value="${k}" ${(A[nom] || []).includes(k) ? 'checked' : ''}>${V}<span><b>${b}</b>${t || ''}</span></label>`).join('')}</div>`;
  const E = [
    { ph: 'pains.webp', a: 'Faisons <span class="scr">connaissance.</span>', h: () => `<h1>Qui êtes-vous ?</h1><p>Deux minutes, et vous saurez ce qui vous va.</p><form id="qui"><label class="ch">Prénom et nom<input name="nom" required maxlength="120" autocomplete="name"></label><label class="ch">Téléphone<input name="telephone" required type="tel" maxlength="40" autocomplete="tel"></label><label class="ch pl">E-mail<input name="email" required type="email" maxlength="160" autocomplete="email"></label><label class="hp" aria-hidden="true">Site<input name="site" tabindex="-1" autocomplete="off"></label><label class="cs pl"><input type="checkbox" name="risque" required><span>Je sais que je peux perdre l'argent que j'investis.</span></label></form>` },
    { ph: 'viennoiseries.webp', a: 'Parlez-nous <span class="scr">de vous.</span>', h: () => `<h1>Votre vie, en deux mots</h1><p class="ss">Aujourd'hui, vous êtes</p>${O('vie', [['salarie', 'Salarié'], ['indep', 'Indépendant ou patron'], ['retraite', 'Retraité'], ['autre', 'Autre chose']], 1)}<p class="ss">Avez-vous déjà investi ?</p>${O('exp', [['non', 'Jamais', 'Un compte épargne, c’est tout.'], ['bourse', 'En bourse ou en fonds'], ['immo', 'Dans l’immobilier'], ['ent', 'Dans une entreprise']], 1)}` },
    { ph: 'tartes.webp', a: 'Il n’y a pas de <span class="scr">mauvaise réponse.</span>', h: () => `<h1>Quel investisseur êtes-vous ?</h1><p>Prenez la phrase qui vous ressemble le plus.</p>${O('type', [['regulier', 'Le régulier', 'J’aime savoir d’avance ce que je dois recevoir, et quand.'], ['batisseur', 'Le bâtisseur', 'Je veux une part de l’entreprise. Si elle grandit, j’y gagne. Sinon, j’y perds.'], ['deux', 'Un peu des deux', 'Une partie en prêt, une partie en actions.'], ['sais', 'Je ne sais pas encore', 'On en parle au téléphone.']], 0, 1)}` },
    { ph: 'buffet.webp', a: 'Parlons <span class="scr">sécurité.</span>', h: () => `<h1>Et si ça se passait mal ?</h1><p class="ss">Si vous perdiez cet argent</p>${O('perte', [['ok', 'Ma vie ne changerait pas'], ['dur', 'Ce serait un coup dur', 'Je devrais renoncer à des projets.'], ['non', 'Je ne peux pas me le permettre']], 0, 1)}<p class="ss">Vous pourriez avoir besoin de cet argent</p>${O('temps', [['avant', `Avant ${R.duree} ans`], ['apres', `Pas avant ${R.duree} ans`]])}` },
    { ph: 'sandwiches.webp', a: 'Dites-nous <span class="scr">ce que vous aimez.</span>', h: () => `<h1>Qu'est-ce qui vous plaît ?</h1><p>Cochez tout ce qui vous parle.</p>${O('gout', [['pres', 'Un magasin près de chez moi'], ['cand', 'Aider quelqu’un à se lancer'], ['chif', 'Suivre les chiffres'], ['marque', 'Faire grandir la marque'], ['pain', 'J’aime le bon pain'], ['disc', 'Rester discret']], 1)}<p class="ss">Vous pensez à</p>${O('montant', [['m25', 'Moins de 25.000 €'], ['m50', 'De 25.000 à 50.000 €'], ['plus', 'Plus de 50.000 €'], ['nsp', 'Je ne sais pas encore']])}` },
    { ph: 'tartes-riz.webp', a: 'Le mot <span class="scr">de la fin.</span>', h: () => `<h1>Autre chose à nous dire ?</h1><p>Un projet, une question, une ville que vous aimez. Ce n'est pas obligatoire.</p><textarea id="mot" maxlength="600" aria-label="Autre chose à nous dire" placeholder="Par exemple : j'habite Namur et j'aimerais un magasin dans le coin.">${es(mot)}</textarea><p class="ss">Quand pouvons-nous vous appeler ?</p>${O('appel', [['matin', 'Le matin'], ['midi', 'À midi'], ['aprem', 'L’après-midi'], ['soir', 'Après 17 h']], 1)}<p class="s m" style="margin-top:22px">Seule l'équipe de L'Atelier By lit vos réponses, pour préparer l'appel.</p>` }];
  const un = k => (A[k] || [])[0], dit = (k, v) => (A[k] || []).includes(v), montrer = (ph, acc) => { $('#ph').src = '../photos/' + ph; $('#acc').innerHTML = acc; scrollTo(0, 0); };

  function fiche(p) {
    const m = Math.min(25000, R.but - R.partMarque);
    return { pret: ['Prêter à un magasin', `Un prêt de ${R.duree} ans à une boulangerie que vous choisissez.`, `Pour ${eu(m)} prêtés : ${eu(m * R.taux / 100)} d’intérêts prévus chaque année, puis vos ${eu(m)} à la fin.`, 'Si le magasin ne peut plus payer, la banque passe avant vous. Vous pouvez tout perdre.'],
      actions: ['Des actions de la marque', 'Une petite part de L’Atelier By, avec tous ses magasins.', 'Si la marque grandit, vos actions peuvent valoir plus. Elles peuvent aussi valoir moins.', 'Le dividende n’est pas garanti et les actions sont difficiles à revendre. Vous pouvez tout perdre.'],
      deux: ['Un magasin et la marque', 'Une partie prêtée à un magasin, une partie en actions.', 'Des intérêts prévus chaque année d’un côté, une part de la marque de l’autre.', 'Aucun des deux n’est garanti. Vous pouvez tout perdre.'] }[p];
  }
  const rappeler = b => INVEST.agir(b, async () => {
    if (!essai) await api('POST', 'questionnaire', { suite, reponses: { ...A, mot }, rappel: true });
    sessionStorage.removeItem('inv_suite'); sessionStorage.removeItem('inv_prenom');
    $('.pied').innerHTML = `<b style="font-weight:500">C'est noté. Nous vous téléphonons dans les prochains jours.</b>`;
  });
  function resultat(p, autre) {
    $('#n').textContent = essai ? 'Essai, rien n’est envoyé' : ''; $('#av').style.width = '100%';
    if (p === 'attendre') {
      montrer('tarte-fruits.jpg', 'Merci pour <span class="scr">votre honnêteté.</span>');
      q.innerHTML = `<h1>Pour vous, ce n'est pas le bon moment</h1><div class="rs"><div class="b"><p>${un('perte') === 'non' ? 'Vous nous dites que vous ne pouvez pas perdre cet argent.' : `Vous nous dites que vous pourriez avoir besoin de cet argent avant ${R.duree} ans.`} Chez nous, il serait bloqué plusieurs années, et vous pourriez le perdre. Mieux vaut le garder.</p></div></div><div class="pied"><button class="btn" type="button">Me rappeler quand même</button><button class="lien" type="button">Revoir mes réponses</button></div><p class="err" role="alert"></p>`;
      $('.pied .lien').onclick = () => aller(3);
    } else {
      const v = autre || p, C = fiche(v), pret = v !== 'actions', T = un('type');
      const P = autre ? [] : [dit('perte', 'dur') ? 'Perdre cet argent serait un coup dur : ne mettez qu’une petite somme' : '',
        !actions && (T === 'batisseur' || T === 'deux') ? 'Vous voulez une part de la marque. Ce n’est pas possible pour le moment, voici l’autre possibilité' : '',
        T === 'regulier' && pret ? 'Vous aimez savoir d’avance ce que vous devez recevoir' : T === 'batisseur' && !pret ? 'Vous voulez une part de l’entreprise' : '',
        `Vous n’avez pas besoin de cet argent avant ${R.duree} ans`, pret && dit('gout', 'cand') ? 'Vous avez envie d’aider quelqu’un à se lancer' : '', pret && dit('gout', 'pres') ? 'Vous cherchez un magasin près de chez vous' : ''].filter(Boolean);
      montrer('tarte-fruits.jpg', 'Voilà ce qui <span class="scr">vous va.</span>');
      q.innerHTML = `<h1>${autre ? 'L’autre possibilité' : (prenom ? es(prenom) + ', voici' : 'Voici') + ' ce qui colle à vos réponses'}</h1><div class="rs"><div class="h"><h3>${C[0]}</h3><p>${C[1]}</p></div><div class="b"><b class="tt" style="margin:0">${autre ? 'Comment ça marche' : 'Pourquoi'}</b><ul>${[...P, C[2]].map(x => `<li>${x}</li>`).join('')}</ul><div class="at"><b>À savoir.</b> ${C[3]}</div></div></div><div class="pied"><button class="btn" type="button">Appelez-moi</button>${actions ? `<button class="lien" type="button">${autre ? 'Revenir à ma proposition' : 'Comparer avec ' + (p === 'actions' ? 'le prêt' : 'les actions')}</button>` : ''}</div><p class="err" role="alert"></p><p class="s" style="margin-top:14px">C'est une piste pour notre appel, pas un conseil financier.</p>`;
      if ($('.pied .lien')) $('.pied .lien').onclick = () => resultat(p, autre ? null : p === 'actions' ? 'pret' : 'actions');
    }
    $('.pied .btn').onclick = e => rappeler(e.target);
  }

  const debut = () => suite ? 1 : 0;
  function aller(i) {
    const e = E[i], dernier = i === E.length - 1; montrer(e.ph, e.a);
    $('#barre').hidden = false; $('#n').textContent = (essai ? 'Essai, ' : '') + `${i + 1} sur ${E.length}`; $('#av').style.width = (i + 1) / E.length * 100 - 8 + '%';
    q.innerHTML = e.h() + `<div class="pied"><button class="btn" ${i ? 'type="button"' : 'form="qui"'}>${dernier ? 'Voir ce qui me va' : 'Continuer'}</button>${i > debut() ? '<button class="lien" type="button">Retour</button>' : ''}</div><p class="err" role="alert"></p>`;
    const b = $('.pied .btn'), lire = () => q.querySelectorAll('.o input').forEach((x, n, L) => { A[x.name] = [...L].filter(y => y.name === x.name && y.checked).map(y => y.value); });
    const voir = () => { b.disabled = [...q.querySelectorAll('.o input')].some(x => !q.querySelector(`[name=${x.name}]:checked`)); };
    if ($('.pied .lien')) $('.pied .lien').onclick = () => aller(i - 1);
    q.onchange = ev => { if (ev.target.name === 'exp' && ev.target.checked) q.querySelectorAll('[name=exp]').forEach(x => { if ((x.value === 'non') !== (ev.target.value === 'non')) x.checked = false; }); lire(); voir(); };
    if (!i) { q.onchange = null; $('#qui').onsubmit = ev => { ev.preventDefault(); const f = ev.target, er = $('.pied + .err'); b.disabled = true; er.textContent = '';
      (essai ? Promise.resolve({ suite: null }) : api('POST', 'demandes', Object.fromEntries(new FormData(f)))).then(r => { suite = r.suite; prenom = f.nom.value.trim().split(/\s+/)[0]; if (suite) { sessionStorage.setItem('inv_suite', suite); sessionStorage.setItem('inv_prenom', prenom); } aller(1); }).catch(x => { er.textContent = x.message; b.disabled = false; }); }; return; }
    voir();
    if (dernier) $('#mot').oninput = ev => { mot = ev.target.value; };
    b.onclick = () => { if (!dernier) { aller(i + 1); return; } const er = $('.pied + .err'); b.disabled = true; er.textContent = '';
      api('POST', essai ? 'gestion/essai' : 'questionnaire', { suite, reponses: { ...A, mot } }).then(r => resultat(r.proposition)).catch(x => { er.textContent = x.message; b.disabled = false; }); };
  }
  aller(debut());
})();
