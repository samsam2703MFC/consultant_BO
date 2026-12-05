/* Cockpit CEO — Vérification › Frais fixes (05/12/2026) : le gabarit. Valeurs : frais-fixes-vals.js ; style :
 * frais-fixes.css (frf-). Maquette : consultant/docs/maquettes/frais-fixes (v3). Sobre : ni badge ni pilule, l'état par la
 * couleur du texte (vert, rouge), des tableaux compacts. */

function structure(V, x){
  const { esc } = x, T = V.structure;
  const seg = (opts) => `<span class="frf-seg">${opts.map(o => `<button type="button" class="${o.on ? 'on' : ''}${o.on && o.fort ? ' oui' : ''}" ${x.A(o.clic)}>${esc(o.nom)}</button>`).join('')}</span>`;
  const ligne = p => `<tr>
      <td><input class="frf-champ frf-nom${p.nom ? '' : ' manque'}" value="${esc(p.nom)}" maxlength="120" placeholder="nom du poste" aria-label="nom du poste" ${x.C(p.poserNom)}></td>
      <td><select class="frf-champ" aria-label="groupe" ${x.C(p.poserGroupe)}>${p.groupes.map(o => `<option value="${esc(o.id)}"${o.on ? ' selected' : ''}>${esc(o.nom)}</option>`).join('')}</select></td>
      <td>${seg([{ nom: 'Oui', on: p.retenu, fort: true, clic: p.retenir }, { nom: 'Non', on: !p.retenu, clic: p.ecarter }])}</td>
      <td>${seg([{ nom: 'Oui', on: p.tva, fort: true, clic: p.tvaOui }, { nom: 'Non', on: !p.tva, clic: p.tvaNon }])}</td>
      <td>${seg(p.taux.map(t => ({ nom: t.nom, on: t.on, clic: t.choisir })))}</td>
      <td class="mu">${esc(p.vu)}${p.cibles || p.retirer ? `<span class="frf-dr">${p.cibles ? `<select class="frf-champ frf-cum" aria-label="cumuler ${esc(p.nom)} dans un poste" ${x.C(p.cumulerDans)}><option value="">Cumuler dans…</option>${p.cibles.map(o => `<option value="${esc(o.id)}">${esc(o.nom)}</option>`).join('')}</select>` : ''}${p.retirer ? `<button type="button" class="frf-lien" ${x.A(p.retirer)}>Retirer</button>` : ''}</span>` : ''}</td></tr>${p.aussi.length ? `
    <tr class="frf-aussi"><td colspan="6">cumule aussi : ${p.aussi.map(a => `<span><b>${esc(a.nom)}</b>${a.vu ? ' · ' + esc(a.vu) : ''} <button type="button" class="frf-lien" ${x.A(a.retirer)}>retirer</button></span>`).join('')}</td></tr>` : ''}`;
  return `<div class="frf-barre2"><span class="frf-etat ${T.etatCls}">${esc(T.etat)}</span><span class="frf-sp"></span>
      <button type="button" class="btn btn--ghost" ${x.A(T.reprendre)}${T.reprendre ? '' : ' disabled'}>${T.reprise ? 'Lecture de TF Buddy…' : 'Reprendre de Halle et Sombreffe'}</button>
      ${T.annuler ? `<button type="button" class="btn btn--ghost" ${x.A(T.annuler)}>Annuler mes changements</button>` : ''}
      ${T.garder ? `<button type="button" class="btn btn--ghost" ${x.A(T.garder)}>Garder le brouillon</button>` : ''}
      ${T.reecrire !== undefined ? `<button type="button" class="btn btn--ghost" ${x.A(T.reecrire)}${T.reecrire ? '' : ' disabled'}>${T.reecriture ? esc(T.reecriture) : 'Réécrire les lignes dans TF Buddy'}</button>` : ''}
      <button type="button" class="btn btn--primary" ${x.A(T.publier)}${T.publier ? '' : ' disabled'}>${T.publication ? 'Publication…' : 'Publier aux magasins'}</button></div>
    <section class="card frf-carte"><table class="frf-t frf-st">
      <thead><tr><th>Poste</th><th>Groupe</th><th>Dans la structure</th><th>TVA comprise ?</th><th>Taux de TVA</th><th>Vu chez</th></tr></thead>
      <tbody>${T.groupes.map(g => `<tr class="frf-groupe"><td colspan="6"><input class="frf-champ frf-gnom" value="${esc(g.nom)}" maxlength="80" aria-label="nom du groupe" ${x.C(g.poserNom)}>
          <span class="frf-rp">repère, en % du CA hors TVA <input class="frf-champ frf-rep" value="${esc(g.repere)}" inputmode="decimal" aria-label="repère de ${esc(g.nom)}" ${x.C(g.poserRepere)}>
          ${g.retirer ? `<button type="button" class="frf-lien" ${x.A(g.retirer)}>Retirer le groupe</button>` : ''}</span></td></tr>
        ${g.postes.map(ligne).join('')}
        <tr class="frf-ajout"><td colspan="6"><button type="button" class="frf-lien" ${x.A(g.ajouter)}>+ Ajouter un poste</button></td></tr>`).join('')}
        <tr class="frf-ajout"><td colspan="6"><button type="button" class="frf-lien" ${x.A(T.ajouterGroupe)}>+ Ajouter un groupe</button></td></tr>
        ${T.ecartes.length ? `<tr class="frf-groupe"><td colspan="6">Pas retenus <span>· vus chez Halle ou Sombreffe ; le franchisé ne peut pas les saisir</span></td></tr>${T.ecartes.map(ligne).join('')}` : ''}
      </tbody></table>
      <p class="frf-pied">${T.cumul ? esc(T.cumul) + ' ' : ''}${esc(T.compte)}${T.tfb ? ' ' + esc(T.tfb) : ''} « Publier » donne ce formulaire à chaque magasin (Trésorerie › Frais) : il ne remplit que les postes retenus. Un montant saisi TVA comprise se lit hors TVA, face au CA hors TVA.</p></section>`;
}

function reseau(V, x){
  const { esc } = x, R = V.reseau;
  if (R.vide) { return `<section class="card frf-carte frf-vide">${esc(R.vide)}</section>`; }
  const cel = c => c.vide ? `<td class="${c.cls}">${esc(c.vide)}</td>` : `<td>${esc(c.montant)}<small class="${c.cls}">${esc(c.pct)}</small></td>`;
  const sous = (nom, L) => `<tr class="frf-sous"><td>${nom}</td><td></td>${L.map(c => `<td class="${c.cls}">${esc(c.vide || c.txt)}</td>`).join('')}</tr>`;
  return `<section class="card frf-carte"><table class="frf-t frf-rs">
      <thead><tr><th>Structure de marque</th><th>Repère</th>${R.cols.map(c => `<th><button type="button" class="frf-col" ${x.A(c.ouvrir)}>${esc(c.nom)}</button><small>${esc(c.ca)}</small></th>`).join('')}</tr></thead>
      <tbody>${R.lignes.map(l => `<tr><td>${esc(l.nom)}</td><td class="mu">${esc(l.repere)}</td>${l.cells.map(cel).join('')}</tr>`).join('')}
        <tr class="frf-total"><td>Structure de marque</td><td>${esc(R.total.repere)}</td>${R.total.cells.map(cel).join('')}</tr>
        ${sous('Lignes hors structure, à effacer', R.hors)}${sous('Postes à remplir', R.aRemplir)}${sous('Vérification', R.verif)}
      </tbody></table>
      <p class="frf-pied">${esc(R.note)} Seule la structure de marque entre dans le résultat d’exploitation type.</p></section>`;
}

function magasin(V, x){
  const { esc } = x, G = V.magasin;
  if (G.vide) { return `<section class="card frf-carte frf-vide">${esc(G.vide)}</section>`; }
  return `<div class="frf-barre2"><span class="frf-etat"><b>${esc(G.nom)}</b> · ${esc(G.sous)}</span><span class="frf-sp"></span>
      ${G.verif.txt ? `<span class="frf-etat ${G.verif.cls}">${esc(G.verif.txt)}</span>` : ''}
      <button type="button" class="btn ${G.verif.plein ? 'btn--primary' : 'btn--ghost'}" ${x.A(G.verif.basculer)}${G.verif.basculer ? '' : ' disabled'}>${esc(G.verif.bouton)}</button></div>
    <div class="frf-tuiles">${G.tuiles.map(t => `<div class="card"><span class="k">${esc(t.k)}</span><span class="v ${t.vCls || ''}">${esc(t.v)}</span><span class="s ${t.sCls || ''}">${esc(t.s)}</span></div>`).join('')}</div>
    <section class="card frf-carte"><h3>La structure de marque <small>ce que le franchisé a rempli · le montant se corrige ici</small></h3>
      <table class="frf-t frf-mg"><thead><tr><th>Poste</th><th class="n">Saisi par le franchisé</th><th class="n">Retenu</th><th>TVA</th><th class="n">Hors TVA</th></tr></thead>
      <tbody>${G.groupes.map(g => `<tr class="frf-groupe"><td colspan="4">${esc(g.nom)}${g.pct ? ` <span>· <span class="${g.pctCls}">${esc(g.pct)}</span> du CA hors TVA${g.repere ? ' · repère ' + esc(g.repere) : ''}</span>` : (g.repere ? ` <span>· repère ${esc(g.repere)}</span>` : '')}</td><td class="n">${esc(g.ht)}</td></tr>
        ${g.postes.map(p => `<tr${p.enCours ? ' class="enc"' : ''}><td${p.vide && !p.barre ? ' class="ko"' : ''}>${esc(p.nom)}${p.note ? `<small>${esc(p.note)}</small>` : ''}</td>
          <td class="n${p.saisiKo ? ' ko' : ' mu'}">${p.barre ? `<s>${esc(p.saisi)}</s>` : esc(p.saisi)}</td>
          <td class="n"><input class="frf-champ frf-m${p.corr ? ' corr' : ''}" value="${esc(p.val)}" placeholder="montant" inputmode="decimal" autocomplete="off" aria-label="montant retenu pour ${esc(p.nom)}" ${x.C(p.poser)}${G.occupe ? ' disabled' : ''}></td>
          <td class="mu">${esc(p.tva)}</td><td class="n">${esc(p.ht)}</td></tr>`).join('')}`).join('')}
        <tr class="frf-total"><td colspan="4">Structure de marque${G.total.pct ? ` · <span class="${G.total.pctCls}">${esc(G.total.pct)} du CA hors TVA${G.total.repere ? ' · repère ' + esc(G.total.repere) : ''}</span>` : ''}<small>${esc(G.total.remplis)} postes remplis</small></td><td class="n">${esc(G.total.ht)}</td></tr>
      </tbody></table>
      <p class="frf-pied">Un montant corrigé remplace celui du franchisé dans TF Buddy ; le sien reste ici, barré. Un montant vidé remet le poste « à remplir ».${G.reecrire ? ` ${esc(G.reecrire.txt)} <button type="button" class="frf-lien" ${x.A(G.reecrire.go)}${G.reecrire.go ? '' : ' disabled'}>${G.reecrire.enCours ? 'Réécriture…' : 'Réécrire dans TF Buddy'}</button>` : ''}</p></section>
    ${G.hors.length ? `<section class="card frf-carte"><h3>Hors structure <small>des lignes de TF Buddy que la structure ne retient pas</small></h3>
      <table class="frf-t frf-hs"><thead><tr><th>Ligne</th><th>Type TF Buddy</th><th class="n">Montant</th><th></th><th></th></tr></thead>
      <tbody>${G.hors.map(l => `<tr${l.enCours ? ' class="enc"' : ''}><td>${esc(l.nom)}</td><td class="mu">${esc(l.type)}</td><td class="n">${esc(l.montant)}</td>
          <td><select class="frf-champ frf-ratt" aria-label="rattacher ${esc(l.nom)} à un poste" ${x.C(l.rattacher)}${G.occupe ? ' disabled' : ''}><option value="">Rattacher à un poste</option>${l.postes.map(o => `<option value="${esc(o.id)}"${o.on ? ' selected' : ''}>${esc(o.nom)}</option>`).join('')}</select>${l.choisi ? `<button type="button" class="frf-lien frf-fois" ${x.A(l.cetteLigne)}${l.cetteLigne ? '' : ' disabled'}>Cette ligne</button><button type="button" class="frf-lien frf-fois" ${x.A(l.toujours)}${l.toujours ? '' : ' disabled'}>Toujours</button>` : ''}</td>
          <td class="n"><button type="button" class="frf-lien ko" ${x.A(l.effacer)}${l.effacer ? '' : ' disabled'}>Effacer</button></td></tr>`).join('')}
        <tr class="frf-total"><td colspan="2">${esc(G.horsN)}</td><td class="n">${esc(G.horsTotal)}</td><td></td><td class="n">${G.toutEffacer ? `<button type="button" class="frf-lien ko" ${x.A(G.toutEffacer)}>Tout effacer</button>` : (G.effacement ? 'Suppression…' : '')}</td></tr>
      </tbody></table>
      <p class="frf-pied">« Cette ligne » : elle seule prend le nom et le type du poste dans TF Buddy. « Toujours » : ce libellé s’ajoute à ce que le poste cumule, dans tous les magasins. « Effacer » la supprime dans TF Buddy, après confirmation : elle sort de tous les P&amp;L.</p></section>` : ''}`;
}

export function tplFraisFixes(c, x){
  const { esc } = x;
  const V = c.ff;
  if (!V) { return ''; }
  if (V.chargement) { return `<div data-screen="frais-fixes" class="frf"><div class="card frf-carte frf-vide">Lecture de la structure et des frais du mois dans TF Buddy…</div></div>`; }
  if (V.erreur) { return `<div data-screen="frais-fixes" class="frf"><div class="card frf-carte frf-vide ko">${esc(V.erreur)}</div></div>`; }
  const K = V.conf;
  return `<div data-screen="frais-fixes" class="frf">
    <div class="card frf-barre"><span class="frf-onglets">${V.onglets.map(o => `<button type="button" class="${o.on ? 'on' : ''}" ${x.A(o.choisir)}>${esc(o.nom)}</button>`).join('')}</span><span class="frf-sp"></span>
      ${V.vue === 'structure' ? '' : `<select class="frf-champ" aria-label="mois" ${x.C(V.mois.choisir)}>${V.mois.options.map(o => `<option value="${o.val}"${o.on ? ' selected' : ''}>${esc(o.nom)}</option>`).join('')}</select>
      <button type="button" class="frf-lien" ${x.A(V.mois.relire)}${V.mois.relire ? '' : ' disabled'}>${V.mois.lecture ? 'Lecture…' : 'Relire'}</button>`}</div>
    ${V.indispo ? `<p class="frf-msg ko">${esc(V.indispo)}</p>` : ''}
    ${V.msg ? `<p class="frf-msg ${V.msg.cls}" role="status">${esc(V.msg.txt)}</p>` : ''}
    ${V.vue === 'structure' ? structure(V, x) : ''}
    ${V.vue === 'attente' ? `<section class="card frf-carte frf-vide">La structure n’est pas encore publiée : rien à vérifier. <button type="button" class="frf-lien" ${x.A(V.attente.aller)}>Préparer la structure</button></section>` : ''}
    ${V.vue === 'reseau' ? reseau(V, x) : ''}
    ${V.vue === 'magasin' ? magasin(V, x) : ''}
    ${K ? `<div class="confirm"><div class="confirm__box card" role="dialog" aria-modal="true" aria-labelledby="frf-conf-t"><h3 id="frf-conf-t">${esc(K.titre)}</h3><p class="frf-conf-p">${esc(K.texte)}</p>
      <div class="confirm__actions"><button type="button" class="btn btn--ghost" ${x.A(K.non)}>Revenir</button><button type="button" class="btn ${K.danger ? 'confirm__danger' : 'btn--primary'}" ${x.A(K.oui)}>${esc(K.bouton)}</button></div></div></div>` : ''}
  </div>`;
}
