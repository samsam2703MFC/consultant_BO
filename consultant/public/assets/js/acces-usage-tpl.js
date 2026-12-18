/* Cockpit CEO — Franchisés › Accès & usage (18/12/2026) : le gabarit. Valeurs : acces-usage-vals.js ; style :
 * acces-usage.css (acu-). Maquette : docs/maquettes/acces-dashboard-magasin (apres.html, écrans 5 et 6). Sobre : ni badge
 * ni pilule, l'état par la couleur du texte, des tableaux compacts. */

function usage(V, x){
  const { esc } = x;
  const barres = L => L.length ? `<table class="acu-t acu-pages"><tbody>${L.map(p => `<tr><td>${esc(p.nom)}</td><td class="acu-bar"><span style="width:${p.pc}%"></span></td><td class="n">${esc(p.txt)}</td></tr>`).join('')}</tbody></table>`
    : '<p class="acu-vide">Aucune minute comptée sur la période.</p>';
  return `<section class="card acu-carte"><table class="acu-t acu-usage">
      <thead><tr><th>Magasin</th>${V.cols.map((c, i) => `<th class="n${i === 0 ? ' acu-sep' : ''}">${esc(c)}</th>`).join('')}
        <th class="n acu-sep">Total</th><th class="n">Moyenne / jour</th><th class="n">Jours actifs</th><th class="n acu-sep">Dernière connexion</th><th class="n">Sessions ouvertes</th></tr></thead>
      <tbody>${V.lignes.map(l => `<tr><td><button type="button" class="acu-lien" ${x.A(l.ouvrir)}>${esc(l.nom)}</button>${l.refus ? ` <small class="ko">${esc(l.refus)}</small>` : ''}</td>
          ${l.jours.map((j, i) => `<td class="n ${j.cls}${i === 0 ? ' acu-sep' : ''}">${esc(j.txt)}</td>`).join('')}
          <td class="n acu-sep">${esc(l.total)}</td><td class="n ${l.moyCls}">${esc(l.moyenne)}</td><td class="n">${esc(l.actifs)}</td>
          <td class="n acu-sep ${l.derCls}">${esc(l.derniere)}</td><td class="n ${l.ouvCls}">${esc(l.ouvertes)}</td></tr>`).join('')}
        <tr class="acu-total"><td>Réseau</td>${V.total.jours.map((j, i) => `<td class="n${i === 0 ? ' acu-sep' : ''}">${esc(j)}</td>`).join('')}
          <td class="n acu-sep">${esc(V.total.total)}</td><td class="n">${esc(V.total.moyenne)}</td><td class="n">${esc(V.total.actifs)}</td><td class="acu-sep"></td><td></td></tr>
      </tbody></table>
      <p class="acu-pied">Une minute compte quand le dashboard est à l’écran et qu’on s’en est servi dans les 2 minutes ; un onglet oublié ne compte pas. Le siège, qui entre dans tous les magasins, n’est jamais compté. Moyenne : <span class="ok">20 min et plus</span>, <span class="att">moins de 10</span>, <span class="ko">rien</span>.${V.refusSans ? ' ' + esc(V.refusSans) : ''}</p></section>
    <section class="card acu-carte"><h3>Pages les plus ouvertes <small>tout le réseau, en minutes</small></h3>${barres(V.pages)}</section>`;
}

function donnees(V, x){
  const { esc } = x, D = V.donnees;
  if (D.chargement) { return `<section class="card acu-carte acu-vide">Lecture de la fiche de chaque magasin dans TF Buddy…</section>`; }
  if (D.erreur) { return `<section class="card acu-carte acu-vide ko">${esc(D.erreur)}</section>`; }
  return `<section class="card acu-carte"><table class="acu-t acu-donnees">
      <thead><tr><th>Magasin</th>${D.cols.map(c => `<th title="${esc(c.groupe)}">${esc(c.nom)}</th>`).join('')}<th class="n acu-sep">Complet</th></tr></thead>
      <tbody>${D.lignes.map(l => `<tr><td><button type="button" class="acu-lien" ${x.A(l.ouvrir)}>${esc(l.nom)}</button></td>
          ${l.cells.map(c => `<td class="${c.cls}">${esc(c.txt)}</td>`).join('')}<td class="n acu-sep ${l.compCls}">${esc(l.complet)}</td></tr>`).join('')}
      </tbody></table>
      <p class="acu-pied">E-mail, téléphone, adresse, TVA et IBAN : la fiche du magasin dans TF Buddy (le magasin les complète dans son dashboard, Paramètres). GSM des alertes : Paramètres › Alertes SMS. On ne lit que « rempli ou non », jamais la valeur. « Pas lu » : TF Buddy n’a pas rendu la fiche.
        <button type="button" class="acu-lien" ${x.A(D.relire)}${D.relire ? '' : ' disabled'}>${D.lecture ? 'Lecture…' : 'Relire'}</button></p></section>`;
}

function tiroir(T, x){
  const { esc } = x;
  if (!T) { return ''; }
  let corps;
  if (T.chargement) { corps = '<p class="acu-vide">Lecture…</p>'; }
  else if (T.erreur) { corps = `<p class="acu-vide ko">${esc(T.erreur)}</p>`; }
  else {
    corps = `<div class="acu-actions"><a class="btn btn--ghost" href="${esc(T.dashboard)}" target="_blank" rel="noopener">Ouvrir son dashboard</a>
        <button type="button" class="btn btn--ghost" ${x.A(T.fermerSessions)}${T.fermerSessions ? '' : ' disabled'}>${T.fermeture ? 'Fermeture…' : (T.actives ? 'Fermer ses sessions (' + T.actives + ')' : 'Aucune session ouverte')}</button></div>
      <h4>Minutes par page <small>${esc(T.periode)}</small></h4>
      ${T.pages.length ? `<table class="acu-t acu-pages"><tbody>${T.pages.map(p => `<tr><td>${esc(p.nom)}</td><td class="acu-bar"><span style="width:${p.pc}%"></span></td><td class="n">${esc(p.txt)}</td></tr>`).join('')}</tbody></table>` : '<p class="acu-vide">Aucune minute comptée.</p>'}
      <h4>Connexions <small>les 30 dernières</small></h4>
      ${T.connexions.length ? `<table class="acu-t acu-cx"><thead><tr><th>Quand</th><th>Qui</th><th>Appareil</th><th>État</th></tr></thead><tbody>
        ${T.connexions.map(c => `<tr><td>${esc(c.quand)}</td><td>${esc(c.qui)}${c.tel ? `<small>${esc(c.tel)}</small>` : ''}</td><td class="faible">${esc(c.appareil)}</td><td class="${c.cls}">${esc(c.etat)}</td></tr>`).join('')}
      </tbody></table>` : '<p class="acu-vide">Aucune connexion par téléphone, PIN et code SMS.</p>'}
      <p class="acu-pied">Le numéro est masqué ; le PIN et le code SMS ne sont jamais gardés.</p>`;
  }
  return `<div class="acu-voile" ${x.A(T.fermer)}></div><aside class="acu-tiroir" role="dialog" aria-modal="true" aria-labelledby="acu-t-nom">
    <div class="acu-tiroir-haut"><span class="acu-k">Accès &amp; usage</span><button type="button" class="acu-lien" ${x.A(T.fermer)}>Fermer</button></div>
    <h3 id="acu-t-nom">${esc(T.nom)}</h3>${corps}</aside>`;
}

/* Les applications des magasins et leur accès quand la connexion est exigée (18/12/2026) ; un serveur d'avant ne les
   rend pas : la note des appareils d'avant. */
function applications(R, x){
  const { esc } = x;
  if (!R.applications.length) { return `<p class="acu-pied">Toujours ouverts sans connexion, pour les appareils du magasin : ${esc(R.appareils)}.</p>`; }
  return `<h3 class="acu-h">Les applications des magasins</h3>
    <div class="card acu-carte acu-apps"><table class="acu-t"><thead><tr><th>Application</th><th>Adresse</th><th>Quand la connexion est exigée</th></tr></thead><tbody>
    ${R.applications.map(g => `<tr class="acu-grp"><td colspan="3">${esc(g.titre)}</td></tr>`
      + g.lignes.map(a => `<tr><td>${esc(a.nom)}</td><td class="acu-adr">${esc(a.adresse)}</td><td class="${a.groupe === 'personnel' ? 'faible' : ''}">${esc(a.acces)}</td></tr>`).join('')).join('')}
    </tbody></table></div>
    <p class="acu-pied">Case décochée, tout s’ouvre comme avant. Le siège entre partout, dans tous les magasins.</p>`;
}

export function tplAccesUsage(c, x){
  const { esc } = x;
  const V = c.acu;
  if (!V) { return ''; }
  if (V.chargement) { return `<div data-screen="acces-usage" class="acu"><div class="card acu-carte acu-vide">Lecture des connexions et des minutes…</div></div>`; }
  if (V.erreur) { return `<div data-screen="acces-usage" class="acu"><div class="card acu-carte acu-vide ko">${esc(V.erreur)}</div></div>`; }
  const R = V.reglage;
  return `<div data-screen="acces-usage" class="acu">
    <div class="card acu-barre"><span class="acu-onglets">${V.onglets.map(o => `<button type="button" class="${o.on ? 'on' : ''}" ${x.A(o.choisir)}>${esc(o.nom)}</button>`).join('')}</span><span class="acu-sp"></span>
      ${V.vue === 'usage' ? `<span class="acu-seg">${V.periodes.map(p => `<button type="button" class="${p.on ? 'on' : ''}" ${x.A(p.choisir)}>${esc(p.nom)}</button>`).join('')}</span>
      <button type="button" class="acu-lien" ${x.A(V.relire)}${V.relire ? '' : ' disabled'}>${V.lecture ? 'Lecture…' : 'Relire'}</button>` : ''}</div>
    <div class="card acu-reglage"><label class="acu-bascule"><input type="checkbox" ${R.exigee ? 'checked' : ''} ${x.C(R.basculer)}${R.basculer ? '' : ' disabled'}><span>Exiger la connexion des magasins au dashboard</span></label>
      <span class="acu-etat ${R.cls}">${R.envoi ? 'Enregistrement…' : esc(R.etat)}</span></div>
    ${V.msg ? `<p class="acu-msg ${V.msg.cls}" role="status">${esc(V.msg.txt)}</p>` : ''}
    ${V.vue === 'usage' ? usage(V, x) : donnees(V, x)}
    ${applications(R, x)}
    ${tiroir(V.ouvert, x)}
  </div>`;
}
