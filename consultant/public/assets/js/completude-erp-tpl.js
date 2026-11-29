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
  </div>`;
}
