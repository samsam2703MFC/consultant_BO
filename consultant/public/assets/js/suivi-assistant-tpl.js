/* Cockpit CEO — gabarits de l'assistant des types de visite (10/12/2026, maquettes consultant/docs/maquettes/types-visite/assistant).
 * Mêmes conventions que suivi-tpl.js : x = { A, C, I, esc } ; les valeurs viennent de suivi-assistant.js. Pas de badge : une tâche
 * qu'on ne peut pas prendre s'écrit en gris, un refus de TF Buddy en rouge. */

/* Étape 4, porte fermée (apres-porte-fermee.png) : sous « Ce qui part dans TF Buddy », au-dessus des boutons. La 1re ligne est le
 * refus 409 VT_FERME du serveur (consultant/src/visites_tfb.php), en apostrophes typographiques comme le reste du cockpit. */
const PORTE_FERMEE = '<div class="sva-as-ferme"><p>Écritures dans TF Buddy fermées : l’essai sur l’environnement de test n’a pas encore conclu.</p>'
  + '<p>Rien n’est écrit, le type non plus : il s’écrira en une fois, avec son formulaire, quand l’essai aura conclu.</p></div>';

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

/* L'assistant d'un type (apres-assistant-1..4.png), à la place du type ouvert : l'en-tête, les 4 étapes, l'étape en cours, le refus de
 * « Suivant », les boutons. Les morceaux de l'écran des types arrivent par x.sv (suivi-tpl.js) : reglages, stepper, ed, refus,
 * recherche, module. Pas de badge : une ligne décochée s'écrit en gris, un refus en rouge. */
export function tplAssistant(A, x){
  const { esc } = x, sv = x.sv, C = A.corps;
  let corps = '', pied = '';
  if (A.etape === 0) { corps = sv.reglages(C, 'sva-as-nom'); }
  else if (A.etape === 1) {
    const boite = (on, basculer, titre, aide, plus) => `<div class="sva-as-src${on ? ' on' : ''}"><label><input type="checkbox"${on ? ' checked' : ''} ${x.A(basculer)}>${esc(titre)}</label>
      <small class="sva-ty-aide">${esc(aide)}</small>${on && plus ? `<div class="sva-as-plus">${plus}</div>` : ''}</div>`;
    const Ty = C.type, Cl = C.checklists;
    const choix = `<select class="mko-inp" id="sva-as-type" ${x.C(Ty.setType)}>${Ty.options.map(o => `<option value="${esc(o.v)}"${o.on ? ' selected' : ''}>${esc(o.nom)}</option>`).join('')}</select>`;
    const cls = `<input class="mko-inp" id="sva-as-clq" placeholder="Chercher une checklist TF Buddy…" value="${esc(Cl.q)}" ${x.I(Cl.setQ)}>
      ${Cl.etat ? `<div class="${Cl.ko ? 'ko' : 'mko-mu'} sva-l2-et">${esc(Cl.etat)}</div>` : ''}
      ${Cl.lignes.length ? `<table class="mko-tab sv-tab sva-ptab sva-ty-tab sva-as-cls"><tbody>${Cl.lignes.map(c => `<tr>
        <td class="sva-cl-case"><input type="checkbox" aria-label="Partir de « ${esc(c.nom)} »"${c.coche ? ' checked' : ''} ${x.A(c.basculer)}></td>
        <td>${esc(c.nom)}</td><td>${esc(c.taches)}</td><td class="mu">${esc(c.quand)}</td></tr>`).join('')}</tbody></table>` : ''}
      ${Cl.etats.map(e => `<div class="${e.ko ? 'ko' : 'mko-mu'} sva-l2-et">${esc(e.txt)}</div>`).join('')}`;
    corps = boite(C.rien.on, C.rien.basculer, 'De rien', 'Les contrôles s’ajoutent un par un à l’étape suivante.')
      + boite(Ty.on, Ty.basculer, 'D’un type de visite', 'Ses contrôles sont repris : les mêmes tâches TF Buddy, rien n’est recréé.', choix)
      + boite(Cl.on, Cl.basculer, 'De checklists TF Buddy', 'Les tâches que le magasin fait déjà : la visite les contrôle telles quelles.', cls);
    pied = C.pied;
  }
  else if (A.etape === 2) {
    const rangs = [];
    C.groupes.forEach(g => {
      rangs.push(`<tr class="mod" ${x.DP(g.deposer)}><td colspan="8">${esc(g.nom)}${g.nouveau ? ' <small>nouveau module</small>' : ''} · ${g.n}</td></tr>`);
      if (g.vide) { rangs.push(`<tr ${x.DP(g.deposer)}><td colspan="8" class="mu">Glissez un contrôle ici.</td></tr>`); }
      C.lignes.filter(l => l.module === g.module).forEach(l => {
        rangs.push(`<tr class="clic${l.ouvert ? ' on' : ''}${l.garde ? '' : ' off'}" ${x.A(l.ouvrir)} ${x.DP(l.deposer)}>
          <td class="sva-cl-case"><input type="checkbox" aria-label="Garder « ${esc(l.libelle)} »"${l.garde ? ' checked' : ''} ${x.A(l.basculer)}></td>
          <td class="sva-l2-poi"><span class="sva-l2-h" draggable="true" ${x.DS(l.glisser)} ${x.A(() => {})} title="Glisser pour changer l’ordre ou le module">⋮⋮</span><button ${x.A(l.monter)} class="sva-l2-mv" title="Monter" aria-label="Monter « ${esc(l.libelle)} »">↑</button><button ${x.A(l.descendre)} class="sva-l2-mv" title="Descendre" aria-label="Descendre « ${esc(l.libelle)} »">↓</button></td>
          <td class="${l.introuvable ? 'ko' : ''}">${esc(l.libelle)}</td><td>${esc(l.de)}</td><td class="${l.introuvable ? 'ko' : ''}">${l.introuvable ? 'introuvable chez TF Buddy' : esc(l.tache)}</td>
          <td>${esc(l.photo)}</td><td>${esc(l.reponse)}</td><td>${esc(l.score)}</td></tr>`);
        if (l.ed) { rangs.push(`<tr class="sva-l2-edr"><td colspan="2"></td><td colspan="6">${sv.ed(l.ed)}</td></tr>`); }
      });
    });
    corps = `<table class="mko-tab sv-tab sva-ptab sva-ty-tab sva-as-tab"><thead><tr><th></th><th></th><th>Contrôle</th><th>Vient de</th><th>Tâche TF Buddy</th><th>Photo</th><th>Réponse</th><th>Score</th></tr></thead><tbody>${rangs.join('')}</tbody></table>
      <div class="sva-l2-aj"><b>Ajouter un contrôle</b>${sv.recherche(C.recherche, 'Chercher une tâche TF Buddy, ou taper le nom d’un contrôle à créer…')}</div>`;
    pied = C.pied;
  }
  else if (A.etape === 3) {
    // Le résumé, puis ce qui part dans TF Buddy, dans l'ordre (apres-assistant-4.png).
    corps = `<table class="mko-tab sv-tab sva-ptab sva-ty-tab sva-as-res"><tbody>${C.resume.map(([k, v]) => `<tr><td>${esc(k)}</td><td>${esc(v)}</td></tr>`).join('')}</tbody></table>
      ${C.note ? `<p class="sva-ty-pied sva-as-note">${esc(C.note)}</p>` : ''}<p class="sva-as-part-h">Ce qui part dans TF Buddy</p><ol class="sva-as-part">${C.part.map(t => `<li>${esc(t)}</li>`).join('')}</ol>`;
  }
  const S = A.suivant, W = A.ecrire, occupe = !!(W && W.busy), ferme = !!(W && W.ferme);
  const btns = (S ? `<button ${x.A(S.fn)} class="cx-btn prim">Suivant</button>` : '')
    + (W ? `<button ${x.A(W.fn)} class="cx-btn prim"${occupe || ferme ? ' disabled' : ''}>${occupe ? 'Écriture dans TF Buddy…' : 'Écrire dans TF Buddy'}</button>` : '')
    + (A.precedent ? `<button ${x.A(A.precedent)} class="mko-pied-btn"${occupe ? ' disabled' : ''}>Précédent</button>` : '')
    + (A.etape === 2 ? sv.module(A.module, A.ajouterModule) : A.etape < 2 ? `<button ${x.A(A.annuler)} class="mko-pied-btn">Annuler</button>` : '');
  return `<div class="sva-ty-d sva-as"><h3 class="sva-as-h"><span>${esc(A.titre)}</span><small>assistant · rien n’est écrit dans TF Buddy avant la dernière étape</small></h3>
    ${sv.stepper(A.etapes)}${corps}${pied ? `<p class="sva-ty-pied sva-as-pied">${esc(pied)}</p>` : ''}
    ${A.erreur ? `<div class="sva-as-err">${sv.refus(A.erreur)}</div>` : ''}${ferme ? PORTE_FERMEE : ''}
    <div class="sva-ty-btns">${btns}</div></div>`;
}
