/* Cockpit CEO — Complétude ERP › les jauges (29/11/2026) : le gabarit. Valeurs : completude-erp-vals.js ; style :
 * completude-erp.css (cj-). Maquette : consultant/docs/maquettes/completude-erp. */

export function tplCompletude(c, x){
  const { esc } = x;
  const V = c.cj;
  if (!V) { return ''; }
  if (V.chargement) { return `<div data-screen="completude" class="cj-p"><div class="card cj-etat">Lecture des ventes, des catégories et des fiches produits dans TF Buddy…</div></div>`; }
  if (V.erreur) { return `<div data-screen="completude" class="cj-p"><div class="card cj-etat ko">${esc(V.erreur)}</div></div>`; }
  const E = V.entete;
  const carte = j => `<section class="card cj">
      <div class="cj-h"><span>${esc(j.titre)}</span><b class="${j.ton}">${esc(j.pct)}</b></div>
      <div class="cj-bar"><span class="${j.ton}" style="width:${j.largeur}%"></span></div>
      <p class="cj-m">${j.message.gras ? `<b>${esc(j.message.gras)}</b> ` : ''}${esc(j.message.txt)}</p>
      <ol>${j.top.map(t => `<li><span title="${esc(t.nom)}">${esc(t.nom)}</span><em>${esc(t.ca)}</em></li>`).join('')}</ol>
      <button class="btn btn--ghost btn--sm cj-go" ${x.A(j.ouvrir)}>${esc(j.page)} ›</button></section>`;
  return `<div data-screen="completude" class="cj-p">
    <p class="cj-intro"><b>${E.bons} sur ${E.n}</b> au-dessus de 95 % · ventes ${esc(E.periode)} : ${esc(E.total)} TTC${E.formules ? `, formules écartées (${esc(E.formules)})` : ''}${E.fiches ? ` · fiches produits lues : ${esc(E.fiches)} des ventes` : ''}
      <button class="vx-lien" ${x.A(E.relire)}${E.relire ? '' : ' disabled'}>${E.relecture ? 'Lecture…' : 'Relire'}</button></p>
    ${V.groupes.map(g => `<h2 class="cj-t">${esc(g.nom)}</h2><div class="cj-g">${g.jauges.map(carte).join('')}</div>`).join('')}
    ${V.marges ? tplMarges(V.marges, esc) : ''}
    ${V.produits ? tplProduits(V.produits, x) : ''}
  </div>`;
}

/** Les marges brutes par catégorie : la bande (food cost pondéré, objectif, à gagner, chaque magasin) et le tableau. */
function tplMarges(M, esc){
  const num = (v, t) => `<td class="num ${t || ''}">${esc(v)}</td>`;
  // Par pièce : le prix de vente à monter, ou le prix d'achat à baisser ; dessous, avant → après.
  const piece = P => P.aucun ? `<td class="num mu">·</td><td class="num mu">·</td>`
    : `<td class="num px"${P.titre ? ` title="${esc(P.titre)}"` : ''}><b class="g">${esc(P.vente)}</b>${P.venteSous ? `<small>${esc(P.venteSous)}</small>` : ''}</td>`
      + `<td class="num px"${P.titre ? ` title="${esc(P.titre)}"` : ''}><b>${esc(P.achat)}</b>${P.achatSous ? `<small>${esc(P.achatSous)}</small>` : ''}</td>`;
  const ligne = r => `<tr title="${esc(r.titre)}"><td><b>${esc(r.cat)}</b><small>${esc(r.sous)}</small></td>
      <td class="barre"><span class="piste"><i class="b" style="width:${r.barre};background:${r.couleur}"></i><i class="t" style="left:${r.trait}"></i></span></td>
      ${num(r.pca)}${num(r.pvol, 'mu')}${num(r.m, r.tm)}${num(r.mv, r.tmv)}${num(r.gain, r.g ? 'g' : 'mu')}${piece(r.piece)}</tr>`;
  const R = M.reste, T = M.tot;
  return `<h2 class="cj-t">Les marges brutes par catégorie</h2>
    <section class="card mg-band"><div><span>Food cost pondéré · par le CA</span><b class="${M.tfc}">${esc(M.fc)}</b></div>
      <div><span>par le volume</span><b class="${M.tfcVol}">${esc(M.fcVol)}</b></div>
      <div><span>Marge technique, partout</span><b>${esc(M.coef)}</b><em>food cost ${esc(M.cible)} · marge ${esc(M.objectif)}</em></div>
      <div><span>À gagner sur le coût</span><b>${esc(M.aGagner)}</b><em>en 8 semaines</em></div>
      <div class="mg-mag">${M.magasins.map(m => `<span title="${esc(m.titre)}">${esc(m.nom)} <b class="${m.ton}">${esc(m.fc)}</b></span>`).join('')}</div></section>
    <section class="card mg-tab"><table><thead><tr><th>Catégorie</th>
      <th>Poids · CA <span class="mg-leg">${M.legende.map(([c, t]) => `<i class="c" style="background:${c}"></i>${t ? ' ' + esc(t) + ' ' : ''}`).join('')}<i class="trait"></i> poids · volume</span></th>
      <th class="num">Poids · CA</th><th class="num">Poids · volume</th><th class="num">Marge · CA</th><th class="num">Marge · volume</th><th class="num">À gagner pour ${esc(M.coef)}</th>
      <th class="num px">Prix de vente<br>par pièce HT</th><th class="num px">ou prix d’achat<br>par pièce HT</th></tr></thead>
    <tbody>${M.lignes.map(ligne).join('')}
      ${R ? `<tr class="reste"><td><b>${esc(R.n)}</b></td><td></td>${num(R.pca)}${num(R.pvol, 'mu')}${num(R.m, R.tm)}${num(R.mv, R.tmv)}${num(R.gain, 'g')}${piece(R.piece)}</tr>` : ''}
      <tr class="tot"><td><b>Toutes</b><small>${esc(T.sous)}</small></td><td></td>${num('100 %')}${num('100 %')}${num(T.m, T.tm)}${num(T.mv, T.tmv)}${num(T.gain, 'g')}${piece(T.piece)}</tr></tbody></table></section>`;
}

/** Les produits, marge technique 2,85 : le filtre par catégorie, le tableau, les recettes à vérifier. */
function tplProduits(P, x){
  const { esc } = x;
  const num = (v, t) => `<td class="num ${t || ''}">${esc(v)}</td>`;
  const ligne = r => `<tr><td><b>${esc(r.nom)}</b><small>${esc(r.sous)}</small></td>${num(r.pv)}${num(r.coef, r.tc)}${num(r.th)}${num(r.pa)}${num(r.diff, r.td)}${num(r.ecart, r.te)}</tr>`;
  const R = P.reste, T = P.tot, W = P.verifier;
  return `<div class="mp-h"><h2 class="cj-t">Les produits · marge technique ${esc(P.coef)}</h2>
      <span class="mp-f">Catégorie <select ${x.C(P.choisir)}>${P.options.map(o => `<option value="${esc(o.v)}"${o.on ? ' selected' : ''}>${esc(o.t)}</option>`).join('')}</select> · triés par l’écart sur 8 semaines</span></div>
    <section class="card mg-tab mp-tab"><table><thead><tr><th>Produit</th><th class="num">Prix de vente<br>HT</th><th class="num">Marge technique<br>actuelle (cible ${esc(P.coef)})</th>
      <th class="num">Prix d’achat théorique<br>HT (vente ÷ ${esc(P.coef)})</th><th class="num">Prix d’achat<br>actuel HT</th><th class="num">Différence<br>par pièce</th><th class="num">Sur 8 semaines</th></tr></thead>
    <tbody>${P.lignes.map(ligne).join('')}
      ${R ? `<tr class="reste"><td><b>${esc(R.n)}</b><small><button class="mp-lien" ${x.A(R.voir)}>Voir tout</button></small></td><td></td><td></td><td></td><td></td><td></td>${num(R.ecart, 'g')}</tr>` : ''}
      ${P.reduire ? `<tr class="reste"><td colspan="7"><button class="mp-lien" ${x.A(P.reduire)}>Les ${esc(P.top)} premiers seulement</button></td></tr>` : ''}
      <tr class="tot"><td><b>${esc(T.nom)}</b><small>${esc(T.sous)}</small></td><td></td><td></td><td></td><td></td><td></td>${num(T.ecart, 'g')}</tr></tbody></table></section>
    ${W ? `<section class="card mp-v"><p><b>${esc(W.n)}</b> : le prix d’achat dépasse le prix de vente, la recette est presque sûrement fausse (hors du classement).</p>
      <ul>${W.liste.map(r => `<li><span>${esc(r.nom)}</span><em>${esc(r.txt)}</em></li>`).join('')}</ul>
      <button class="btn btn--ghost btn--sm" ${x.A(W.ouvrir)}>Recettes à corriger ›</button></section>` : ''}`;
}
