(async function () {
  const { $, $$, es, eu, api } = INVEST;
  const choixMontant = R => INVEST.choix('montant', 'Montant envisagé', [['moins', 'Moins de 25.000 €'], ['un', R ? eu(R.but - R.partMarque) + ', un magasin' : 'Un magasin'], ['plusieurs', 'Plusieurs magasins'], ['marque', 'La marque']], 'un');
  $('#fregion').innerHTML = INVEST.choix('region', 'Région souhaitée', [['toute', 'Toute la Belgique'], ['wallonie', 'Wallonie'], ['bruxelles', 'Bruxelles'], ['flandre', 'Flandre']], 'toute');
  $('#fmontant').innerHTML = choixMontant(null);
  $('#fa').onsubmit = e => { e.preventDefault(); const f = e.target;
    INVEST.agir($('button', f), async () => {
      const r = await api('POST', 'demandes', Object.fromEntries(new FormData(f)));
      /* Le questionnaire, quand il est ouvert : il reprend cette demande, dans cet onglet seulement. */
      if (r.suite) { sessionStorage.setItem('inv_suite', r.suite); sessionStorage.setItem('inv_prenom', f.nom.value.trim().split(/\s+/)[0]); location.href = 'questionnaire/'; return; }
      $('#fzone').innerHTML = '<h3>Demande envoyée</h3><p style="margin-top:10px">Merci. Nous vous téléphonons dans les prochains jours.</p>';
    }); };

  /* Les textes et les photos du CMS de la landing (Investisseurs). Un texte vidé disparaît ; absent, celui de la page reste. */
  const apercu = new URLSearchParams(location.search).has('cms_preview');
  const cms = c => {
    $$('[data-t]').forEach(x => { const k = x.dataset.t, v = c.textes[k]; if (v !== undefined) { x.textContent = v; x.hidden = !v.trim(); } });
    const t = c.textes['marque.tableau'];
    if (t && t.trim()) $('#tmag').innerHTML = t.trim().split(/\n/).map(l => l.split('|').map(x => x.trim())).map(l => `<tr${/^ferm/i.test(l[2] || '') ? ' class="m"' : ''}>${[0, 1, 2].map(i => `<td>${es(l[i])}</td>`).join('')}</tr>`).join('');
    const rang = {};
    $$('[data-photo]').forEach(x => {
      const s = x.dataset.photo, p = c.photos.filter(q => q.slot === s)[rang[s] = (rang[s] ?? -1) + 1]; if (!p) return;
      const f = (p.chemin.match(/^img\/invest\/(.+)$/) || [])[1], src = f ? 'photos/' + f : INVEST.racine + 'api/cockpit/invest/photos/' + p.id + '?f=' + encodeURIComponent(p.chemin.split('/').pop());
      if (x.getAttribute('src') !== src) { x.style.objectPosition = ''; x.src = src; }
      x.alt = p.alt; x.dataset.cms = 'invest_photos:' + p.id;
    });
  };
  if (apercu) $$('[data-t]').forEach(x => { x.dataset.cms = 'invest_i18n:' + x.dataset.t; x.dataset.cmsF = 'value_fr'; });

  let d;
  try { d = await api('GET', 'public' + (apercu ? '?frais=1' : '')); } catch (e) { $('#muet').textContent = e.message; $('#cout').hidden = $('#gain').hidden = $('#magasins').hidden = true; return; }
  const R = d.reglages;
  if (d.cms) cms(d.cms);
  if (R.questionnaire) $('#fmontant').innerHTML = $('#fregion').innerHTML = ''; else $('#fmontant').innerHTML = choixMontant(R);
  $('#cherche').textContent = eu(R.but - R.partMarque) + ' par magasin';
  $('#lead').textContent = `Un magasin coûte environ ${eu(R.but + R.apport + R.leasing + R.banque)}. Le franchisé, la banque et le leasing paient la plus grosse partie. Nous ajoutons ${eu(R.partMarque)}.`;
  INVEST.pain($('#pain'), R); INVEST.calc($('#calcpub'), R);
  $$('[data-act]').forEach(x => { x.hidden = !d.actionsReste; });
  if (d.actionsReste) INVEST.direct($('#direct1'), R, d.actionsReste, '<a class="btn" href="#acces">Demander un accès</a>');
  $('#banmag').hidden = d.projets.length > 0; $('#lismag').hidden = !d.projets.length;
  if (d.projets.length) {
    INVEST.carte($('#cartepub'), d.projets);
    $('#listepub').innerHTML = d.projets.map(p => `<a class="li" style="text-decoration:none;color:inherit" href="connexion/?vers=${p.id}"><span><span class="nm">${es(p.ville)}</span><br><span class="s m">${es([p.province, INVEST.ouverture(p.ouverture)].filter(Boolean).join(', '))}<br>${p.candidat ? 'Avec un candidat' : 'Candidat recherché'}</span></span><span class="s">${INVEST.reste(p.reuni)}${INVEST.jauge(p.reuni)}</span></a>`).join('');
    $$('#cartepub [data-p]').forEach(g => { g.onclick = () => { location.href = 'connexion/?vers=' + g.dataset.p; }; });
  }
  if (location.hash) { const c = document.getElementById(location.hash.slice(1)); if (c) c.scrollIntoView(); }
})();
