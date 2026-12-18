/* Cockpit CEO — gabarit de Recettes à corriger › « Coût incomplet · TF Buddy » (18/12/2026).
 * Valeurs : verification-cout-vals.js ; style : verification.css (cim-). Maquette retenue : docs/maquettes/cout-incomplet
 * (apres-1-cockpit-cout-incomplet.png, apres-2-cockpit-emballage.png). Pas de pastille d'état : la couleur du texte dit l'état. */

/** L'onglet entier, sous la bascule `bascule` (le HTML de la bascule, rendu par la page des recettes). */
export function tplCoutIncomplet(v, bascule, x){
  const { esc } = x;
  if (!v) { return ''; }
  const relire = `<button class="vr-btn" ${x.A(v.rafraichir)}${v.relecture || v.chargement ? ' disabled' : ''}>${v.relecture || v.chargement ? 'Lecture…' : 'Relire'}</button>`;
  const ecran = corps => `<div data-screen="verification-recettes" class="vr">${corps}${tplTiroir(v.tiroir, x)}</div>`;
  if (v.chargement) {
    return ecran(`<div class="vr-haut">${bascule}<span class="vr-sp"></span></div><div class="vr-card vr-etat"><span class="vr-roue"></span>Lecture dans TF Buddy des ventes des trente derniers jours, du résumé de chaque jour, des recettes et des emballages… La première fois, jusqu’à deux minutes.</div>`);
  }
  if (v.indispo || v.erreur) {
    return ecran(`<div class="vr-haut">${bascule}<span class="vr-sp"></span></div><div class="vr-card vr-etat ko">${esc(v.indispo || v.erreur)}<span class="vr-sp"></span>${relire}</div>`);
  }
  const haut = `<div class="vr-haut">${bascule}<span class="vr-lu">${esc(v.periode)}${v.lu ? ' · ' + esc(v.lu) : ''}</span><span class="vr-sp"></span>${relire}<button class="vr-btn" ${x.A(v.exporter)}>Exporter la liste</button></div>`;
  const c = v.cov;
  const couverture = `<div class="vr-cov">
      <div class="big ${c.ton}">${esc(c.pct)}<small>du CA a un coût connu de TF Buddy</small></div>
      <div><div class="jg"><i class="${c.ton}" style="width:${c.largeur}%"></i><u></u></div>
        <table class="cim-shops"><thead><tr><th class="g">Magasin</th><th>CA 30 jours</th><th>sans coût connu</th><th>part</th></tr></thead><tbody>
        ${c.magasins.map(m => `<tr class="cim-clic${m.on ? ' on' : ''}" ${x.A(m.choisir)} title="${m.on ? 'Tout le réseau' : 'Ce magasin seul'}"><td class="g">${esc(m.nom)}</td>${m.lu ? `<td>${esc(m.ca)}</td><td>${esc(m.sans)}</td><td class="${m.ton}">${esc(m.part)}</td>` : '<td colspan="3" class="cim-mu">ventes pas lues</td>'}</tr>`).join('')}
        <tr class="t"><td class="g">Réseau</td><td>${esc(c.reseau.ca)}</td><td>${esc(c.reseau.sans)}</td><td class="${c.reseau.ton}">${esc(c.reseau.part)}</td></tr></tbody></table>
        ${v.raisons || v.aLire ? `<div class="cim-note0">${esc([v.raisons, v.aLire].filter(Boolean).join(' '))}</div>` : ''}</div></div>`;
  const chips = `<div class="vr-chips">${v.pastilles.map(p => `<button class="${p.on ? 'on' : ''}" ${x.A(p.choisir)}>${p.coul ? `<i class="vr-pt" style="background:${p.coul}"></i>` : ''}${esc(p.nom)} <b>${esc(p.ca)}</b></button>`).join('')}
      <span class="vr-sp"></span><select class="vr-sel" ${x.C(e => v.choisirShop(e.target.value))}>${v.magasinsSel.map(m => `<option value="${esc(m.id)}"${m.on ? ' selected' : ''}>${esc(m.nom)}</option>`).join('')}</select></div>`;
  const action = a => !a ? '<span class="cim-mu">rien à faire</span>' : `<button class="cim-act${a.p ? ' p' : ''}" ${x.A(a.faire)}>${esc(a.txt)}</button>`;
  const deduite = l => l.deduit ? ' <span class="cim-mu" title="Le résumé du jour de TF Buddy n’a pas été lu pour ce produit : la cause vient de la recette et de l’emballage d’aujourd’hui">· déduite</span>' : '';
  const plus = (s, cols, quoi) => s.reste || s.ouvert ? `<tr class="cim-plus"><td class="g" colspan="${cols}"><button ${x.A(s.basculer)}>${s.ouvert ? 'Replier ‹' : `et ${s.reste} autre${s.reste > 1 ? 's' : ''} ${quoi} ›`}</button></td><td>${s.ouvert ? '' : esc(s.caReste)}</td><td></td><td></td></tr>` : '';
  let corps = '';
  if (v.emballages) {
    const s = v.emballages;
    corps += `<div class="cim-h"><h3>Emballages</h3><span>un emballage corrigé corrige tous ses produits</span><span class="cim-sp"></span><span><b>${esc(s.ca)}</b></span></div>
      <div class="vr-tw"><table class="vr-t"><thead><tr><th class="g">Emballage</th><th class="g">Ce qui cloche</th><th class="g">Produits touchés</th><th>CA<small>30 jours</small></th><th class="g">Magasins</th><th>Corriger</th></tr></thead><tbody>
      ${s.lignes.map(l => `<tr><td class="g nom"><b>${esc(l.titre)}</b><small>${esc(l.sous)}</small></td><td class="cim-det ${l.ton}">${esc(l.detail)}${deduite(l)}</td>
        <td class="cim-pr">${l.seul ? 'ce produit seul' : l.produits.map(p => `<b>${esc(p.nom)}</b> ${esc(p.ca)}`).join(', ') + (l.autres ? ` et ${l.autres} autre${l.autres > 1 ? 's' : ''}` : '')}</td>
        <td>${esc(l.ca)}</td><td class="g">${esc(l.magasins)}</td><td>${action(l.action)}</td></tr>`).join('')}
      ${plus(s, 3, 'emballages ou produits')}</tbody></table></div>`;
  }
  const tableProduits = (s, quoi) => `<div class="vr-tw"><table class="vr-t"><thead><tr><th class="g">Produit</th><th class="g">Ce qui cloche</th><th>CA<small>30 jours</small></th><th class="g">Magasins</th><th>Corriger</th></tr></thead><tbody>
      ${s.lignes.map(l => `<tr><td class="g nom"><b>${esc(l.titre)}</b>${l.sous ? `<small>${esc(l.sous)}</small>` : ''}</td><td class="cim-det ${l.ton}">${esc(l.detail)}${deduite(l)}</td><td>${esc(l.ca)}</td><td class="g">${esc(l.magasins)}</td><td>${action(l.action)}</td></tr>`).join('')}
      ${s.reste || s.ouvert ? `<tr class="cim-plus"><td class="g" colspan="2"><button ${x.A(s.basculer)}>${s.ouvert ? 'Replier ‹' : `et ${s.reste} autre${s.reste > 1 ? 's' : ''} ${quoi} ›`}</button></td><td>${s.ouvert ? '' : esc(s.caReste)}</td><td></td><td></td></tr>` : ''}</tbody></table></div>`;
  if (v.recettes) {
    corps += `<div class="cim-h"><h3>Recettes</h3><span>chaque geste montre d’abord ce qui sera écrit dans TF Buddy</span><span class="cim-sp"></span><span><b>${esc(v.recettes.ca)}</b></span></div>${tableProduits(v.recettes, 'produits')}`;
  }
  if (v.vente) {
    corps += `<div class="cim-h"><h3>Coût gardé à la vente</h3><span>la recette et l’emballage sont complets aujourd’hui ; ces ventes ont été faites avant</span><span class="cim-sp"></span><span><b>${esc(v.vente.ca)}</b></span></div>${tableProduits(v.vente, 'produits')}`;
  }
  if (v.rien) { corps = `<div class="vr-vide ok">Rien pour ce filtre : TF Buddy connaît le coût de chaque vente.</div>`; }
  const pied = `<div class="vr-pied">Le CA sans coût connu est celui que TF Buddy marque « coût incomplet » dans ses statistiques de vente (<b>product-category-groups</b>, TTC). Les raisons sont celles de son résumé du jour (<b>daily-summary › cost_details</b>), jour par jour sur 30 jours ; la recette (<b>/recipes/{id}/cost</b>) et l’emballage dans chaque magasin (<b>/packages/{id}/cost</b>) disent ce qui manque aujourd’hui. Chaque correction part dans TF Buddy avec le compte du cockpit, se relit et se note au registre de Recettes à corriger. Le dashboard du magasin ne montre plus ce pourquoi : le magasin n’y peut rien. <span class="vr-mu">${esc(v.source)}</span></div>`;
  return ecran(`${haut}<div class="vr-card">${couverture}${chips}${corps}${pied}</div>`);
}

/** Le tiroir d'un emballage. */
function tplTiroir(T, x){
  if (!T) { return ''; }
  const { esc } = x;
  const tete = `<div class="vr-fi-t"><div><b>${esc(T.titre)}</b>${T.sous ? `<small>${esc(T.sous)}</small>` : ''}</div><button class="vr-x" ${x.A(T.fermer)} aria-label="Fermer">×</button></div>`;
  let corps;
  if (T.chargement) { corps = `<div class="vr-etat"><span class="vr-roue"></span>L’emballage dans chaque magasin : ses matières, leur prix.</div>`; }
  else if (T.erreur) { corps = `<div class="vr-etat ko">${esc(T.erreur)}</div>`; }
  else {
    corps = `<div class="cim-tir">
      <h4>Ce qu’il contient, et son prix dans chaque magasin</h4>
      <div class="vr-tw"><table class="vr-t"><thead><tr><th class="g">Matière</th><th>Qté</th>${T.entetes.map(n => `<th>${esc(n)}</th>`).join('')}<th></th></tr></thead><tbody>
      ${T.materiaux.map(m => `<tr><td class="g nom"><b>${esc(m.nom)}</b></td><td>${esc(m.q)}</td>${m.prix.map(p => `<td class="${p.ton}">${esc(p.txt)}</td>`).join('')}<td>${m.poser ? `<button class="cim-act p" ${x.A(m.poser)} title="La fiche de la matière : son prix de référence et son prix dans chaque magasin">Poser le prix</button>` : ''}</td></tr>`).join('')}
      <tr><td class="g cim-mu">Coût de l’emballage</td><td></td>${T.couts.map(p => `<td class="${p.ton}">${esc(p.txt)}</td>`).join('')}<td></td></tr></tbody></table></div>
      ${T.erreurs.length ? `<div class="cim-note cim-ko">TF Buddy refuse l’emballage — ${esc(T.erreurs.join(' · '))}</div>` : ''}
      <div class="cim-note">« Poser le prix » ouvre la fiche de la matière : son prix de référence (pour tous les magasins) ou son prix dans un magasin. TF Buddy refait alors le coût de l’emballage et de ses produits.</div>
      <h4>Les produits qui le portent</h4>
      <div class="vr-tw"><table class="vr-t"><thead><tr><th class="g">Produit</th><th>CA sans coût<small>30 jours</small></th></tr></thead><tbody>
      ${T.produits.map(p => `<tr><td class="g nom${p.ouvrir ? ' vr-ouvre' : ''}"${p.ouvrir ? ` ${x.A(p.ouvrir)} title="Ouvrir la recette"` : ''}><b>${esc(p.nom)}</b></td><td>${esc(p.ca)}</td></tr>`).join('')}</tbody></table></div>
      ${T.changer ? `<div class="cim-bar"><button class="cim-act" ${x.A(T.changer)}>Changer l’emballage d’un produit ›</button></div><div class="cim-note">Ouvre Paramétrage produits, champ « Emballage » : un autre emballage, déjà chiffré.</div>` : ''}
      <div class="cim-note">${esc(T.source)}</div></div>`;
  }
  return `<div class="vr-voile" ${x.A(T.fermer)}></div><div class="vr-fiche cim-fiche">${tete}${corps}</div>`;
}
