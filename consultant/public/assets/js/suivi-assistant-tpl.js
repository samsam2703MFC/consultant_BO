/* Cockpit CEO — gabarits de l'assistant des types de visite (10/12/2026, maquettes consultant/docs/maquettes/types-visite/assistant).
 * Mêmes conventions que suivi-tpl.js : x = { A, C, I, esc } ; les valeurs viennent de suivi-assistant.js. Pas de badge : une tâche
 * qu'on ne peut pas prendre s'écrit en gris, un refus de TF Buddy en rouge. */

/* Étape 4, porte fermée (apres-porte-fermee.png) : sous « Ce qui part dans TF Buddy », au-dessus des boutons. La 1re ligne est le
 * refus 409 VT_FERME du serveur (consultant/src/visites_tfb.php), en apostrophes typographiques comme le reste du cockpit. */
const PORTE_FERMEE = '<div class="sva-as-ferme"><p>Écritures dans TF Buddy fermées : l’essai sur l’environnement de test n’a pas encore conclu.</p>'
  + '<p>Rien n’est écrit, le type non plus : il s’écrira en une fois, avec son formulaire, quand l’essai aura conclu.</p></div>';

/* « + Checklist TF Buddy » (17/12/2026, maquette docs/maquettes/checklists-visuel, apres-type.png) : la recherche, les checklists trouvées
 * (la checklist ouverte en couleur), puis ses tâches — case, tâche, d'où elle vient, photo, réponse —, UN module pour toute la checklist,
 * « Ajouter N tâches » et le texte d'aide. Une tâche qu'on ne peut pas prendre s'écrit en gris, case grisée. */
export function tplChecklist(C, x){
  const { esc } = x;
  const res = C.resultats.length ? `<table class="mko-tab sv-tab sva-ptab sva-ty-tab sva-cl-res"><tbody>${C.resultats.map(r => `<tr class="clic${r.on ? ' on' : ''}" ${x.A(r.ouvrir)}>
      <td class="sva-cl-nom">${esc(r.nom)}</td><td class="mu sva-nw sva-cl-q">${esc([r.taches, r.quand].filter(Boolean).join(' · '))}</td></tr>`).join('')}</tbody></table>` : '';
  const O = C.ouverte;
  let volet = '';
  if (O && O.etat) { volet = `<div class="${O.ko ? 'ko' : 'mko-mu'} sva-l2-et sva-cl-et">${esc(O.etat)}</div>`; }
  else if (O) {
    const rangs = O.lignes.map(l => `<tr class="${l.off ? 'off' : ''}">
      <td class="sva-cl-case"><input type="checkbox" aria-label="Prendre « ${esc(l.nom)} »"${l.coche ? ' checked' : ''} ${l.off ? 'disabled' : x.C(l.basculer)}></td>
      <td>${esc(l.nom)}</td><td class="mu sva-nw">${esc(l.off ? l.dans || l.ou : l.ou)}</td><td class="sva-nw${l.photoMu ? ' mu' : ''}">${esc(l.photo)}</td><td class="mu sva-nw">${esc(l.reponse)}</td></tr>`).join('');
    const A = O.ajouter, D = O.dans;
    volet = `<table class="mko-tab sv-tab sva-ptab sva-ty-tab sva-cl-taches"><tbody>${rangs}</tbody></table>
      ${D ? `<div class="sva-cl-dans"><span class="mu">Dans le module</span><select class="mko-inp" ${x.C(D.set)}>${D.opts.map(o => `<option value="${esc(o.v)}"${o.on ? ' selected' : ''}>${esc(o.nom)}</option>`).join('')}</select></div>` : ''}
      <div class="sva-cl-acts"><button ${A.fn ? x.A(A.fn) : 'disabled'} class="btn btn--primary">${A.n ? 'Ajouter ' + A.n + ' tâche' + (A.n > 1 ? 's' : '') : 'Rien à ajouter'}</button><span class="sva-ty-aide">${esc(O.aide)}</span></div>`;
  }
  return `<div class="sva-cl"><input class="mko-inp" id="sva-l2-clq" placeholder="Chercher une checklist TF Buddy…" value="${esc(C.q)}" ${x.I(C.setQ)}>
    ${C.etat ? `<div class="${C.ko ? 'ko' : 'mko-mu'} sva-l2-et sva-cl-et">${esc(C.etat)}</div>` : ''}${res}${volet}</div>`;
}

/* « De questions écrites » (17/12/2026, étape 2) : la zone de texte, le sujet des questions proposées, trois boutons de même taille, l'état
 * (Claude au travail, sa remarque, un refus en rouge), puis la liste mise en forme, une question par bloc : garder, la question sur toute la largeur (son néerlandais en gris),
 * puis réponse, photo et module en trois champs de même largeur (le panneau de l'assistant est étroit). Pas de badge : une ligne laissée s'écrit en gris. */
const Q_EXEMPLE = 'Une question par ligne, par exemple :\nHygiène :\n- le plan de nettoyage est il affiché?\n- température chambre froide\nVitrine :\n- étiquettes prix et allergènes présentes';
function tplQuestions(Q, x){
  const { esc } = x, occupe = !!Q.busy;
  const opts = l => l.map(o => `<option value="${esc(o.v)}"${o.on ? ' selected' : ''}>${esc(o.nom)}</option>`).join('');
  const rangs = Q.lignes.map(l => `<div class="sva-q-l${l.garde ? '' : ' off'}">
      <input type="checkbox" aria-label="Garder « ${esc(l.nom)} »"${l.garde ? ' checked' : ''} ${x.A(l.basculer)}>
      <div class="sva-q-c"><input class="mko-inp sva-q-nom" aria-label="Question" value="${esc(l.nom)}" ${x.C(l.setNom)}>${l.nomNl ? `<small class="mu">${esc(l.nomNl)}</small>` : ''}
        <div class="sva-q-g"><select class="mko-inp" aria-label="Réponse" ${x.C(l.setReponse)}>${opts(l.reponses)}</select>
          <select class="mko-inp" aria-label="Photo" ${x.C(l.setPhoto)}>${opts(l.photos)}</select>
          <input class="mko-inp sva-q-mod" aria-label="Module" placeholder="Module" value="${esc(l.module)}" ${x.C(l.setModule)}></div></div></div>`).join('');
  return `<div class="sva-q">
    <textarea class="mko-inp sva-q-tx" id="sva-q-tx" rows="7" placeholder="${esc(Q_EXEMPLE)}" ${x.I(Q.setTexte)}>${esc(Q.texte)}</textarea>
    <label class="sva-q-sujet"><span class="mu">Sujet des questions proposées</span><input class="mko-inp" id="sva-q-sujet" placeholder="${esc(Q.sujetAide)}" value="${esc(Q.sujet)}" ${x.I(Q.setSujet)}></label>
    <div class="sva-q-acts">
      <button class="cx-btn prim" ${x.A(Q.forme)}${occupe ? ' disabled' : ''}>${Q.busy === 'forme' ? 'Claude met en forme…' : 'Mettre en forme avec Claude'}</button>
      <button class="mko-pied-btn" ${x.A(Q.simple)}${occupe ? ' disabled' : ''}>Mise en forme simple, sans IA</button>
      <button class="mko-pied-btn" ${x.A(Q.proposer)}${occupe ? ' disabled' : ''}>${Q.busy === 'proposer' ? 'Claude propose…' : 'Proposer des questions avec Claude'}</button>
    </div>
    ${Q.etat ? `<div class="${Q.etat.ko ? 'ko' : 'mko-mu'} sva-l2-et sva-q-et">${esc(Q.etat.txt)}</div>` : ''}
    ${Q.lignes.length ? `<div class="sva-q-res" id="sva-q-res" tabindex="-1"><p class="sva-q-titre">${esc(Q.titre)}</p>
      <div class="sva-q-g sva-q-h"><span>Réponse</span><span>Photo</span><span>Module</span></div><div class="sva-q-liste">${rangs}</div></div>` : ''}
  </div>`;
}

/* L'assistant d'un type (apres-assistant-1..4.png), à la place du type ouvert : l'en-tête, les 4 étapes, l'étape en cours, le refus de
 * « Suivant », les boutons. Les morceaux de l'écran des types arrivent par x.sv (suivi-tpl.js) : reglages, stepper, ed, refus,
 * barre, panneau, liste. Pas de badge : une ligne décochée s'écrit en gris, un refus en rouge. */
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
      + boite(Cl.on, Cl.basculer, 'De checklists TF Buddy', 'Les tâches que le magasin fait déjà : la visite les contrôle telles quelles.', cls)
      + boite(C.questions.on, C.questions.basculer, 'De questions écrites', 'Une question par ligne, tapée ou collée : Claude la met au propre (réponse, photo, module, néerlandais) ou en propose. Elles deviennent des tâches de visite, créées à la dernière étape.', C.questions.on ? tplQuestions(C.questions, x) : '');
    pied = C.pied;
  }
  else if (A.etape === 2) {
    // Les contrôles (17/12/2026, maquette checklists-visuel, apres-assistant-3.png) : la même barre et la même liste que le type, une case
    // par ligne ; d'où vient un module s'écrit dans son en-tête.
    corps = sv.barre(C.barre) + sv.panneau(C.panneau) + sv.liste(C.groupes, C.lignes, { cases: true });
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
    + (A.etape < 3 ? `<button ${x.A(A.annuler)} class="mko-pied-btn">Annuler</button>` : '');
  return `<div class="sva-ty-d sva-as"><h3 class="sva-as-h"><span>${esc(A.titre)}</span><small>assistant · rien n’est écrit dans TF Buddy avant la dernière étape</small></h3>
    ${sv.stepper(A.etapes)}${corps}${pied ? `<p class="sva-ty-pied sva-as-pied">${esc(pied)}</p>` : ''}
    ${A.erreur ? `<div class="sva-as-err">${sv.refus(A.erreur)}</div>` : ''}${ferme ? PORTE_FERMEE : ''}
    <div class="sva-ty-btns">${btns}</div></div>`;
}
