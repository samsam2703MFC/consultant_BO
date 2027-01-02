(async function () {
  const { $, $$, es, eu, api } = INVEST;
  $('#fregion').innerHTML = INVEST.choix('region', 'Région souhaitée', [['toute', 'Toute la Belgique'], ['wallonie', 'Wallonie'], ['bruxelles', 'Bruxelles'], ['flandre', 'Flandre']], 'toute');
  const montants = R => { $('#fmontant').innerHTML = INVEST.choix('montant', 'Montant envisagé', [['moins', 'Moins de 25.000 €'], ['un', R ? eu(R.but - R.partMarque) + ', un magasin' : 'Un magasin'], ['plusieurs', 'Plusieurs magasins'], ['marque', 'La marque']], 'un'); };
  montants(null);
  $('#fa').onsubmit = e => { e.preventDefault(); const f = e.target;
    INVEST.agir($('button', f), async () => { await api('POST', 'demandes', Object.fromEntries(new FormData(f))); $('#fzone').innerHTML = '<h3>Demande envoyée</h3><p style="margin-top:10px">Merci. Nous vous téléphonons dans les prochains jours.</p>'; }); };
  let d;
  try { d = await api('GET', 'public'); } catch (e) { $('#muet').textContent = e.message; $('#gain').hidden = $('#magasins').hidden = true; return; }
  const R = d.reglages;
  montants(R);
  $('#lead').textContent = `Ouvrir un magasin L'Atelier By coûte environ ${eu(R.but + R.apport + R.leasing + R.banque)}. Le franchisé, la banque et le leasing paient la plus grosse partie. Nous ajoutons ${eu(R.partMarque)} et nous cherchons des investisseurs pour les ${eu(R.but - R.partMarque)} qui manquent.`;
  INVEST.pain($('#pain'), R); INVEST.calc($('#calcpub'), R);
  $$('[data-act]').forEach(x => { x.hidden = !d.actionsReste; });
  if (d.actionsReste) INVEST.direct($('#direct1'), R, d.actionsReste, '<a class="btn" href="#acces">Demander un accès</a>');
  INVEST.carte($('#cartepub'), d.projets);
  $('#listepub').innerHTML = d.projets.map(p => `<a class="li" style="text-decoration:none;color:inherit" href="connexion/?vers=${p.id}"><span><span class="nm">${es(p.ville)}</span><br><span class="s m">${es([p.province, INVEST.ouverture(p.ouverture)].filter(Boolean).join(', '))}<br>${p.candidat ? 'Avec un candidat' : 'Candidat recherché'}</span></span><span class="s">${INVEST.reste(p.reuni)}${INVEST.jauge(p.reuni)}</span></a>`).join('') || '<p class="vide">Aucun magasin à financer pour le moment. Demandez un accès, nous vous prévenons du prochain.</p>';
  $$('#cartepub [data-p]').forEach(g => { g.onclick = () => { location.href = 'connexion/?vers=' + g.dataset.p; }; });
  if (location.hash) { const c = document.getElementById(location.hash.slice(1)); if (c) c.scrollIntoView(); }
})();
