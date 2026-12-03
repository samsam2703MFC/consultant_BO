/* Cockpit CEO — Produits › Catégories et sections (29/11/2026) : le gabarit. Valeurs : categories-sections-vals.js ;
 * style : categories-sections.css (cs-). Maquette : consultant/docs/maquettes/categories-sections. */

export function tplCatSections(c, x){
  const { esc } = x;
  const V = c.cs;
  if (!V) { return ''; }
  if (V.chargement) { return `<div data-screen="categories-sections" class="cs"><div class="card cs-etat">Lecture des catégories et des ventes des 8 dernières semaines dans TF Buddy…</div></div>`; }
  if (V.erreur) { return `<div data-screen="categories-sections" class="cs"><div class="card cs-etat ko">${esc(V.erreur)}</div></div>`; }
  const B = V.band, P = V.pied;
  return `<div data-screen="categories-sections" class="cs">
    <section class="card cs-band">
      <div><span class="k">Ventes rattachées à une section</span><b>${esc(B.cov)}</b><em>${esc(B.total)} TTC · ${esc(B.periode)}</em></div>
      <div class="cs-jauge"><span class="a" style="width:${B.covN}%"></span><span class="b" style="width:${B.plusN}%"></span></div>
      <div class="r"><b>${B.nSans}</b> catégorie${B.nSans > 1 ? 's' : ''} qui vend${B.nSans > 1 ? 'ent' : ''} sans zone · ${esc(B.caSans)}<button class="vx-lien" ${x.A(B.relire)}${B.relire ? '' : ' disabled'}>${B.relecture ? 'Lecture…' : 'Relire'}</button></div>
    </section>
    <div class="cs-filtres"><span class="cs-seg">${V.filtres.map(f => `<button class="${f.on ? 'on' : ''}" ${x.A(f.choisir)}>${esc(f.nom)} · ${f.n}</button>`).join('')}</span>
      <input class="cs-q" type="search" placeholder="Chercher une catégorie ou un groupe" value="${esc(V.q)}" ${x.I(V.poserQ)}></div>
    <section class="card cs-tab"><table>
      <thead><tr><th>Catégorie</th><th>Groupe</th><th class="num">Produits vendus</th><th class="num">CA 8 sem.</th><th class="num">Part</th><th>Zone de production</th><th></th></tr></thead>
      <tbody>${V.lignes.length ? V.lignes.map(l => `<tr class="${l.mod ? 'mod' : ''}${l.inactif ? ' inactif' : ''}">
        <td><b>${esc(l.nom)}</b>${l.ambigu ? ' <small title="Deux catégories portent ce nom : ses produits n’ont pas pu être lus, ses ventes sont comptées ici">nom en double</small>' : ''}${l.inactif ? ' <small>inactive</small>' : ''}</td>
        <td class="mu">${esc(l.groupe)}</td><td class="num">${l.produits || '—'}</td><td class="num">${esc(l.ca)}</td><td class="num">${esc(l.part)}</td>
        <td><select class="cs-z${l.mod ? ' on' : ''}" ${x.C(l.poser)}>${l.options.map(o => `<option value="${esc(o.id)}"${o.on ? ' selected' : ''}>${esc(o.nom)}</option>`).join('')}</select></td>
        <td class="cs-et ${l.etat}"${l.etatTitre ? ` title="${esc(l.etatTitre)}"` : ''}>${esc(l.etatTxt)}</td></tr>`).join('') : '<tr><td colspan="7" class="mu">Aucune catégorie : toutes celles qui vendent ont une zone.</td></tr>'}</tbody></table></section>
    ${P ? `<div class="card cs-pied"><span>${P.txt}${P.txt && P.res ? ' · ' : ''}${P.res}</span>
      ${P.admin ? `<button class="btn btn--ghost" ${x.A(P.admin)}>Réessayer avec le compte administrateur</button>` : ''}
      <button class="btn btn--ghost" ${x.A(P.annuler)}${P.annuler ? '' : ' disabled'}>Annuler</button>
      <button class="btn btn--primary" ${x.A(P.enregistrer)}${P.enregistrer ? '' : ' disabled'}>${P.envoi ? 'Écriture dans TF Buddy…' : 'Enregistrer dans TF Buddy'}</button></div>` : ''}
  </div>`;
}
