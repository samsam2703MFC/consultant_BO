/* Espace investisseurs : ce que les quatre pages partagent. Tout texte venu du serveur passe par es(). */
(function () {
  const I = window.INVEST = {};
  const N = '\u00a0';
  I.$ = (s, r = document) => r.querySelector(s);
  I.$$ = (s, r = document) => [...r.querySelectorAll(s)];
  I.es = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  I.nb = (v, d) => (d === undefined ? String(v) : Number(v).toFixed(d)).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d)(?:,|$))/g, '.');
  I.eu = n => n == null ? '<span class="m">Pas encore de donnée</span>' : (n < 0 ? '−' : '') + I.nb(Math.round(Math.abs(n))) + N + '€';
  I.eur = n => (n < 0 ? '−' : '') + I.nb(Math.abs(n), Number.isInteger(+n) ? 0 : 2) + N + '€';
  I.pc = v => I.nb(v) + N + '%';
  I.p1 = v => v == null ? '<span class="m">Pas encore de donnée</span>' : I.nb(v, 1) + N + '%';
  I.LI = (a, b) => `<div><dt>${a}</dt><dd>${b}</dd></div>`;
  const M = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  const maj = s => s.charAt(0).toUpperCase() + s.slice(1);
  /* Les dates arrivent en AAAA-MM-JJ : lues telles quelles, sans fuseau. */
  I.date = d => { if (!d) return ''; const [a, m, j] = d.slice(0, 10).split('-').map(Number); return `${j === 1 ? '1er' : j} ${M[m - 1]} ${a}`; };
  I.mois = m => maj(M[+m.slice(5, 7) - 1]) + ' ' + m.slice(0, 4);
  I.moisDe = d => d ? M[+d.slice(5, 7) - 1] + ' ' + d.slice(0, 4) : '';
  I.initialeMois = m => maj(M[+m.slice(5, 7) - 1])[0];
  I.heure = d => { const [h, n] = d.slice(11, 16).split(':'); return +h + ' h' + (n === '00' ? '' : ' ' + n); };
  I.jour = d => { const [a, m, j] = d.slice(0, 10).split('-').map(Number); return maj(['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'][new Date(a, m - 1, j).getDay()]) + ' ' + (j === 1 ? '1er' : j) + ' ' + M[m - 1]; };
  I.ouverture = d => d ? 'ouverture prévue en ' + I.moisDe(d) : 'date d’ouverture à fixer';
  I.de = v => (/^[aeiouyhéèêâî]/i.test(v) ? 'd’' : 'de ') + v;

  /* L'API : rend le JSON, ou lève une erreur avec le message du serveur. */
  I.racine = new URL('.', document.currentScript.src).href;
  I.api = async (methode, chemin, corps) => {
    const o = { method: methode, credentials: 'same-origin', headers: { Accept: 'application/json' } };
    if (corps instanceof FormData) o.body = corps; else if (corps !== undefined) { o.body = JSON.stringify(corps); o.headers['Content-Type'] = 'application/json'; }
    let r, j;
    try { r = await fetch(I.racine + 'api/cockpit/invest/' + chemin, o); } catch (e) { throw new Error('Pas de connexion. Réessayez.'); }
    try { j = await r.json(); } catch (e) { j = {}; }
    if (!r.ok || j.error) { const e = new Error(j.message || 'Le serveur ne répond pas. Réessayez dans un instant.'); e.code = r.status; e.recommencer = !!j.recommencer; throw e; }
    return j;
  };
  I.doc = (id, gestion) => I.racine + 'api/cockpit/invest/' + (gestion ? 'gestion/' : '') + 'documents/' + Number(id);
  I.lienDoc = (d, g) => `<a class="lien" style="padding:0" target="_blank" rel="noopener" href="${I.doc(d.id, g)}">Ouvrir</a>`;
  I.sortir = async () => { try { await I.api('POST', 'sortir', {}); } finally { location.href = I.racine; } };
  /* Un bouton qui appelle le serveur : grisé pendant l'appel, l'erreur écrite dans la zone .err la plus proche. */
  I.agir = async (b, f) => {
    const z = b.closest('form,.car,.ouvre,dialog') || document; const err = z.querySelector('.err');
    b.disabled = true; if (err) err.textContent = '';
    try { await f(); } catch (e) { if (err) err.textContent = e.message; else alert(e.message); } finally { b.disabled = false; }
  };
  /* Un choix court, en boutons côte à côte (pas de liste native). */
  I.choix = (nom, titre, L, v) => `<fieldset class="chx"><legend>${titre}</legend><div>${L.map(([k, t]) => `<label><input type="radio" name="${nom}" value="${I.es(k)}" ${String(k) === String(v) ? 'checked' : ''}><span>${I.es(t)}</span></label>`).join('')}</div></fieldset>`;

  /* Le pain : la largeur de chaque tranche est sa part de l'investissement. */
  I.pain = (z, R) => {
    const inv = R.but - R.partMarque, v = [inv, R.partMarque, R.apport, R.leasing, R.banque], T = v.reduce((a, b) => a + b, 0), u = 676.6 / T;
    const F = 'M14,60C-14,50-10,0 40,0L110,0C160,0 164,50 136,60L136,160Q136,170 126,170L24,170Q14,170 14,160Z', B = 'M14,60C32,68 46,52 37,39C28,29 13,38 14,58M136,60C118,68 104,52 113,39C122,29 137,38 136,58', p = .135;
    const noms = ['Investisseurs', 'La marque', 'Franchisé', 'Leasing du matériel', 'Banque'], S = noms.map((n, i) => [n, (i === 2 ? 'dès ' : '') + I.eu(v[i])]);
    const bloc = (x, y, L, f, c, s) => { const n = Math.ceil(L / 3); let a = ''; for (let j = n; j >= 0; j--) a += `<path d="${F}" transform="translate(${(L * j / n).toFixed(1)},${(-L * j / n * p).toFixed(1)})"/>`;
      return `<g transform="translate(${x},${y})"><g fill="#222" stroke="#222" stroke-width="5">${a}</g><g fill="${f}">${a}</g>${c.map(q => `<path d="M110,0C160,0 164,50 136,60L136,160Q136,170 126,170" transform="translate(${q},${-q * p})" fill="none" stroke="#222" stroke-width="2.5"/>`).join('')}<path d="${F}" fill="${f}" stroke="${s || '#222'}" stroke-width="2.5"/><path d="${B}" fill="none" stroke="${s || '#222'}" stroke-width="2.5"/></g>`; };
    const L = v.map(x => x * u), suite = 350, c1 = L[1] + L[2], c2 = c1 + L[3], fin = c2 + L[4];
    let o = bloc(suite, 84, fin, '#fff', [c1, c2]) + bloc(suite, 84, L[1], '#F2C9A0', []) + `<g class="tr">${bloc(24, 130, L[0], '#8D1D2C', [], '#F2C9A0')}</g>`;
    const au = d => [suite + 136 + d, 254 - d * p];
    [[60, 0], au(L[1] / 2), au(L[1] + L[2] / 2), au(Math.min(c2 - 8, Math.max((c1 + c2) / 2, L[1] + L[2] / 2 + 165))), au((c2 + fin) / 2)].forEach(([x, y], i) => {
      const X = i ? (i === 1 ? x + 8 : x) : x - 22, A = i === 1 ? 'end' : 'start';
      if (i) o += `<path d="M${x.toFixed(0)},${y.toFixed(0)}V334" stroke="#222" stroke-opacity=".45" stroke-width="1.5"/>`;
      o += `<text x="${X}" y="356" text-anchor="${A}" font-size="17" fill="${i ? '#5f5a54' : '#8D1D2C'}">${S[i][0]}</text><text x="${X}" y="384" text-anchor="${A}" font-size="23" font-weight="500" fill="${i ? '#222' : '#8D1D2C'}">${S[i][1]}</text>`;
    });
    z.innerHTML = `<svg class="pain" viewBox="0 0 1100 396" role="img" aria-label="Un magasin de ${I.eu(T)} : ${S.map(s => s.join(' ')).join(', ')}">${o}</svg><div class="painm car"><dl style="margin:0">${S.map(s => I.LI(s[0], s[1])).join('')}</dl></div>`;
  };

  const curseur = (min, max, pas, v) => `<div class="rg"><label><span>Vous investissez</span><output></output></label><input type="range" aria-label="Vous investissez" min="${min}" max="${max}" step="${pas}" value="${v}"></div>`;
  const resultat = (m, g, l1, l2, dl, note) => `<div class="duo"><div><span class="m s">Vous investissez</span><b>${I.eu(m)}</b></div><div><span class="m s">Vous pourriez gagner</span><b class="g">${I.eu(g)}</b></div></div><div class="barre"><i style="width:${m / (m + g) * 100}%"></i><i style="width:${g / (m + g) * 100}%"></i></div><div class="lg"><span>${l1}</span><span>${l2}</span></div><dl>${dl}</dl><p class="s m" style="margin-top:14px">${note}</p>`;
  /* Le prêt à un magasin. `reste` : ce qui manque encore à ce magasin. Rend une fonction qui dit le montant choisi. */
  I.calc = (z, R, reste) => {
    const max = reste ?? R.but - R.partMarque, min = Math.min(R.min, max), pas = max % 1000 || min % 1000 ? 1 : 1000;
    z.innerHTML = `<div><b class="tt">Vous prêtez au magasin</b><div style="margin-top:16px">${curseur(min, max, pas, max)}</div><dl>${I.LI('Intérêt par an', I.pc(R.taux))}${I.LI('Durée', R.duree + ' ans')}${I.LI('Remboursement', 'Après la banque')}</dl></div><div class="res" aria-live="polite"></div>`;
    const i = I.$('input', z), f = () => { const m = +i.value, an = m * R.taux / 100, g = an * R.duree; I.$('output', z).textContent = I.eu(m);
      I.$('.res', z).innerHTML = resultat(m, g, 'Votre mise', 'Vos intérêts', I.LI('Chaque année', I.eu(an) + ' d’intérêts') + I.LI('Après ' + R.duree + ' ans', 'votre mise de ' + I.eu(m)) + I.LI('Total prévu', I.eu(m + g)), 'Avant impôts, si le magasin paie comme prévu. Le prêt est subordonné : la banque est remboursée avant vous.'); };
    i.oninput = f; f(); return () => +i.value;
  };
  /* Les actions de la marque. */
  I.direct = (z, R, reste, bouton) => {
    const prix = R.prixAction, mn = Math.max(1, Math.ceil(R.min / prix)), mx = Math.min(reste, Math.max(mn, Math.floor(100000 / prix)));
    z.innerHTML = `<div><b class="tt">Vous achetez des actions</b><div style="margin-top:16px">${curseur(mn, mx, 1, Math.min(mx, Math.max(mn, Math.round(50000 / prix))))}</div><dl>${I.LI('Prix d’une action', I.eur(prix))}${R.dividende == null ? '' : I.LI('Dernier dividende par action', I.eur(R.dividende))}</dl><b class="tt" style="margin-top:26px">Ce que possède la marque</b><dl style="margin-top:10px">${I.LI('Les recettes', 'Atelier central, produits maison')}${I.LI('La formation', 'Six semaines, puis en continu')}${I.LI('Les outils', 'Caisse, webshop, manuel du magasin')}${I.LI('Ses revenus', I.pc(R.pctMarque + R.pctAssistance) + ' des ventes de chaque magasin')}</dl></div><div class="res"><div aria-live="polite"></div><div style="margin-top:20px">${bouton}</div></div>`;
    const i = I.$('input', z), f = () => { const n = +i.value, m = n * prix, an = n * (R.dividende || 0); I.$('output', z).textContent = I.eu(m);
      I.$('.res>div', z).innerHTML = R.dividende ? resultat(m, an * 5, 'Votre mise', 'Vos dividendes sur 5 ans', I.LI('Vos actions', I.nb(n)) + I.LI('Votre part de la marque', I.pc(Math.round(n / R.nbActions * 10000) / 100)) + I.LI('Chaque année', I.eu(an) + ' de dividendes') + I.LI('Pour récupérer votre argent', 'Revendre vos actions, une fois par an'), 'Avant impôts, si le dividende ne change pas. Il est décidé chaque année selon le bénéfice, et certaines années il peut ne pas y en avoir.')
        : `<span class="m s">Vous investissez</span><b class="gros">${I.eu(m)}</b><dl>${I.LI('Vos actions', I.nb(n))}${I.LI('Votre part de la marque', I.pc(Math.round(n / R.nbActions * 10000) / 100))}${I.LI('Dividende', 'Pas encore décidé')}</dl>`; };
    i.oninput = f; f(); return () => +i.value;
  };
  I.jauge = r => `<div class="jg" role="img" aria-label="La marque ${I.eu(r.marque)}, investisseurs ${I.eu(r.investisseurs)}, sur ${I.eu(r.but)}"><i style="width:${r.marque / r.but * 100}%"></i><i style="width:${Math.min(r.investisseurs, r.but - r.marque) / r.but * 100}%"></i></div>`;
  I.reste = r => r.reste <= 0 ? '<span class="ok">Complet</span>' : 'Reste ' + I.eu(r.reste);
  /* La carte : un anneau par magasin à financer, abricot pour la marque, bordeaux pour les investisseurs. */
  I.carte = (z, P) => {
    const V = P.filter(p => p.lat && p.lng), c = 2 * Math.PI * 13;
    z.innerHTML = `<svg class="carte" viewBox="0 0 800 665" role="img" aria-label="Carte de Belgique : ${V.map(p => I.es(p.ville)).join(', ')}">${Object.values(window.INVEST_CARTE || {}).map(d => `<path d="${d}"/>`).join('')}${V.map(p => { const x = (p.lng - 2.5) * 200, y = (51.55 - p.lat) * 316, g = x > 620;
      return `<g class="pt" data-p="${p.id}"><circle cx="${x}" cy="${y}" r="13" fill="#fff" stroke="#d9cfc2" stroke-width="7"/><circle cx="${x}" cy="${y}" r="13" fill="none" stroke="#8D1D2C" stroke-width="7" stroke-dasharray="${c * (p.reuni.but - p.reuni.reste) / p.reuni.but} ${c}" transform="rotate(-90 ${x} ${y})"/><circle cx="${x}" cy="${y}" r="13" fill="none" stroke="#F2C9A0" stroke-width="7" stroke-dasharray="${c * p.reuni.marque / p.reuni.but} ${c}" transform="rotate(-90 ${x} ${y})"/><text x="${g ? x - 25 : x + 25}" y="${y + 6}" ${g ? 'text-anchor="end"' : ''} fill="#8D1D2C" font-size="17">${I.es(p.ville)}</text></g>`; }).join('')}</svg><p class="s m">Anneau : abricot pour la marque, bordeaux pour les investisseurs.</p>`;
  };
})();
