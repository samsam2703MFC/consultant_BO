/* Cockpit CEO — gabarits de l'assistant des types de visite (10/12/2026, maquettes consultant/docs/maquettes/types-visite/assistant).
 * Mêmes conventions que suivi-tpl.js : x = { A, C, I, esc } ; les valeurs viennent de suivi-assistant.js. Pas de badge : une tâche
 * qu'on ne peut pas prendre s'écrit en gris, un refus de TF Buddy en rouge. */

/* « Une checklist TF Buddy » (apres-checklist.png) : la recherche, les checklists trouvées (la checklist ouverte en couleur), puis ses
 * tâches — case, tâche, Tâche TF Buddy, photo, réponse, module — le texte d'aide et « Ajouter N tâches au type ». */
export function tplChecklist(C, x){
  const { esc } = x;
  const res = C.resultats.length ? `<table class="mko-tab sv-tab sva-ptab sva-ty-tab sva-cl-res"><tbody>${C.resultats.map(r => `<tr class="clic" ${x.A(r.ouvrir)}>
      <td>${r.on ? `<b class="sva-cl-nom">${esc(r.nom)}</b>` : esc(r.nom)}</td><td>${esc(r.taches)}</td><td class="mu">${esc(r.quand)}</td><td class="mu sva-l2-dans">${r.on ? 'ouverte' : ''}</td></tr>`).join('')}</tbody></table>` : '';
  const O = C.ouverte;
  let volet = '';
  if (O && O.etat) { volet = `<div class="${O.ko ? 'ko' : 'mko-mu'} sva-l2-et sva-cl-et">${esc(O.etat)}</div>`; }
  else if (O) {
    const rangs = O.lignes.map(l => `<tr class="${l.off ? 'off' : ''}">
      <td class="sva-cl-case"><input type="checkbox" aria-label="Prendre « ${esc(l.nom)} »"${l.coche ? ' checked' : ''} ${l.off ? 'disabled' : x.C(l.basculer)}></td>
      <td>${esc(l.nom)}</td><td>${esc(l.ou)}</td><td>${esc(l.photo)}</td><td>${esc(l.reponse)}</td>
      <td>${l.off ? esc(l.dans) : `<select class="mko-inp" ${x.C(l.setModule)}>${l.modules.map(o => `<option value="${esc(o.v)}"${o.on ? ' selected' : ''}>${esc(o.nom)}</option>`).join('')}</select>`}</td></tr>`).join('');
    const A = O.ajouter;
    volet = `<table class="mko-tab sv-tab sva-ptab sva-ty-tab sva-cl-taches"><thead><tr><th></th><th>Tâche</th><th>Tâche TF Buddy</th><th>Photo</th><th>Réponse</th><th>Module</th></tr></thead><tbody>${rangs}</tbody></table>
      <small class="sva-ty-aide">${esc(O.aide)}</small>
      <div class="sva-ty-btns"><button ${A.fn ? x.A(A.fn) : 'disabled'} class="cx-btn prim">${A.n ? 'Ajouter ' + A.n + ' tâche' + (A.n > 1 ? 's' : '') + ' au type' : 'Rien à ajouter'}</button><button ${x.A(O.fermer)} class="mko-pied-btn">Fermer</button></div>`;
  }
  return `<div class="sva-cl"><input class="mko-inp" id="sva-l2-clq" placeholder="Chercher une checklist TF Buddy…" value="${esc(C.q)}" ${x.I(C.setQ)}>
    ${C.etat ? `<div class="${C.ko ? 'ko' : 'mko-mu'} sva-l2-et sva-cl-et">${esc(C.etat)}</div>` : ''}${res}${volet}</div>`;
}
