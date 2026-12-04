/* Cockpit CEO — Franchisés Master (03/12/2026) : le gabarit des deux écrans. Valeurs : masters-vals.js ; style :
 * masters.css (mz-). Maquette : consultant/docs/maquettes/franchises-master. Sobre : un tableau, la couleur du texte dit
 * l'état (vert : atteint ; ambre : un palier ; rouge : rien ; gris : ne compte pas), une jauge sous les scores. */
import { jauge } from './masters-score.js';

function entete(V, x, titre, sous){
  const { esc } = x;
  return `<div class="mz-tete"><div><h2>${esc(titre)}</h2>${sous ? `<span class="mu">${esc(sous)}</span>` : ''}</div>
    <div class="mz-outils"><label class="mu">Mois <select ${x.C(V.mois.choisir)}>${V.mois.options.map(o => `<option value="${o.val}"${o.on ? ' selected' : ''}>${esc(o.nom)}</option>`).join('')}</select></label>
    <button class="vx-lien" ${x.A(V.relire)}>${V.relecture ? 'Lecture…' : 'Relire'}</button></div></div>
    ${V.msg ? `<div class="card mz-msg ${V.msg.ok ? 'ok' : 'ko'}"><span>${esc(V.msg.txt)}${V.msg.lien ? `<input class="mz-lien" readonly value="${esc(V.msg.lien)}" onclick="this.select()">` : ''}</span><button class="vx-lien" ${x.A(V.fermerMsg)}>Fermer</button></div>` : ''}`;
}

export function tplMasters(c, x){
  const { esc } = x;
  const V = c.mst;
  if (!V) { return ''; }
  if (V.ecran === 'role' && !V.erreur) { return V.chargement ? `<div data-screen="masters" class="mz"><div class="card mz-etat">Lecture…</div></div>` : tplRole(V, x); }
  if (V.chargement) { return `<div data-screen="masters" class="mz"><div class="card mz-etat">Lecture des magasins, des ventes de TF Buddy, des tâches et des visites…</div></div>`; }
  if (V.erreur) { return `<div data-screen="masters" class="mz"><div class="card mz-etat ko">${esc(V.erreur)}</div></div>`; }
  if (!V.mois) { return ''; }
  return V.ecran === 'zones' ? tplZones(V, x) : (V.ecran === 'vue' ? tplVue(V, x) : tplRemu(V, x));
}

/* --- Zones & cheptels ------------------------------------------------------------------------------------------------ */

const ENTETE_ZONE = 'Un code postal n’appartient qu’à un Master : tous les magasins de la zone entrent dans son cheptel.';
const ENTETE_CHAL = 'La zone d’où viennent les clients du magasin : elle se voit en tirets sur la carte, et le CRM la lit.';

function tplZones(V, x){
  const { esc } = x;
  if (V.assistant) { return `<div data-screen="masters" class="mz">${entete(V, x, 'Ajouter un Master', 'Rien n’est enregistré avant la dernière étape.')}${tplAssistant(V.assistant, x)}</div>`; }
  const E = V.edition;
  if (E) {
    const cote = E.cheptel ? `<div class="mz-chep"><div><span class="mu">Cheptel</span><b>${esc(E.cheptel.noms)}</b></div><div><span class="mu">CA HT moyen / mois</span><b>${esc(E.cheptel.caMoyen)}</b></div><div><span class="mu">Chaque mois (${esc(E.cheptel.taux)} du CA HT)</span><b>${esc(E.cheptel.mois)}</b></div></div>` : '';
    return `<div data-screen="masters" class="mz">${entete(V, x, E.titre, E.master ? ENTETE_ZONE : ENTETE_CHAL)}${tplEditeur(E, x, cote,
      `${E.erreur ? `<p class="ko">${esc(E.erreur)}</p>` : ''}<div class="mz-boutons"><button class="btn btn--ghost" ${x.A(E.annuler)}>Annuler</button><button class="btn btn--primary" ${x.A(E.enregistrer)}>${E.envoi ? 'Enregistrement…' : esc(E.libelle)}</button></div>`)}</div>`;
  }
  const Z = V.zones;
  const carte = Z.carte ? Z.carte : `<div class="mz-etat mu">${V.carteErr ? 'La carte n’a pas pu être lue.' : 'Lecture de la carte…'}</div>`;
  const F = Z.form, FM = Z.formMag;
  // La boule en or du magasin pilote : pleine sur le pilote, en pointillés au survol des autres magasins d'un Master.
  const boule = l => l.piloter ? `<button class="mz-boule${l.pilote ? ' on' : ''}" title="${esc(l.piloteAide)}" aria-label="${esc(l.piloteAide)}" ${x.A(l.piloter)}></button>` : '';
  return `<div data-screen="masters" class="mz">${entete(V, x, 'Zones & cheptels', '')}
    <section class="card mz-carte">${Z.cadres.length ? `<div class="mz-cadre"><span class="mz-provs">${Z.provinces.map(o => `<label><input type="checkbox"${o.on ? ' checked' : ''} ${x.C(o.cocher)}>${esc(o.nom)}</label>`).join('')}</span><span class="mz-seg">${Z.cadres.map(o => `<button class="${o.on ? 'on' : ''}" ${x.A(o.choisir)}>${esc(o.nom)}</button>`).join('')}</span></div>` : ''}${carte}
      <div class="mz-leg">${Z.legende.map(l => `<span><i style="background:${esc(l.couleur)}"></i>${esc(l.nom)}</span>`).join('')}<span><i class="tir"></i>zone de chalandise</span>${Z.pilote ? '<span><i class="or"></i>magasin pilote</span>' : ''}${Z.aOuvrir ? '<span><i class="creux"></i>magasin à ouvrir</span>' : ''}${Z.horsZone ? '<span><i style="background:#7a736a"></i>hors zone Master</span>' : ''}</div></section>
    ${F ? `<section class="card mz-form"><h3>${esc(F.titre)}</h3>
      <div class="mz-champs">
        <label>Nom<input value="${esc(F.nom)}" ${x.I(F.poserNom)}></label>
        <label>E-mail<input type="email" value="${esc(F.email)}" ${x.I(F.poserEmail)}></label>
        <label>Région<input value="${esc(F.region)}" placeholder="Brabant wallon" ${x.I(F.poserRegion)}></label>
        <label>Taux propre <small>vide : le taux du réseau</small><input value="${esc(F.taux)}" placeholder="1" inputmode="decimal" ${x.I(F.poserTaux)}></label>
        <label>Couleur<input type="color" value="${esc(F.couleur)}" ${x.C(F.poserCouleur)}></label>
      </div>
      ${F.erreur ? `<p class="ko">${esc(F.erreur)}</p>` : ''}
      <div class="mz-boutons"><button class="btn btn--ghost" ${x.A(F.annuler)}>Annuler</button><button class="btn btn--primary" ${x.A(F.enregistrer)}>${F.envoi ? 'Enregistrement…' : 'Enregistrer'}</button></div></section>` : ''}
    ${FM ? `<section class="card mz-form"><h3>${esc(FM.titre)} <small class="mu">pas encore dans TF Buddy : sur la carte et pour le CRM, sans chiffre</small></h3>${tplChampsMagasin(FM, x)}
      ${FM.erreur ? `<p class="ko">${esc(FM.erreur)}</p>` : ''}
      <div class="mz-boutons"><button class="btn btn--ghost" ${x.A(FM.annuler)}>Annuler</button><button class="btn btn--primary" ${x.A(FM.enregistrer)}>${FM.envoi ? 'Enregistrement…' : 'Enregistrer'}</button></div></section>` : ''}
    <section class="card mz-tab"><div class="mz-tab-tete"><h3>Les Masters et leurs magasins</h3><span><button class="btn btn--ghost" ${x.A(Z.ajouterMag)}>Ajouter un magasin à ouvrir</button><button class="btn btn--primary" ${x.A(Z.ajouter)}>Ajouter un Master</button></span></div>
      <table><thead><tr><th>Master · magasin</th><th>Code postal</th><th>Zone de chalandise</th><th class="num">CA HT moyen / mois</th><th class="num">Taux</th><th class="num">Chaque mois</th><th class="num" title="12 mois du taux mensuel">Par an</th><th class="num" title="${esc(Z.bonusAide)}">Bonus trimestriel théorique</th><th></th></tr></thead>
      <tbody>${((ds, dp) => Z.lignes.map(l => l.groupe ? `<tr class="mz-g" ${dp(l.deposer)}><td colspan="3"><i class="pt" style="background:${esc(l.couleur)}"></i><b>${esc(l.nom)}</b>${l.region ? ` <span class="mu">· ${esc(l.region)}</span>` : ''}${l.hors ? ` <span class="mu" title="Ce qu’un Master toucherait au taux du réseau s’il prenait ces magasins (hors du total).">· cible</span>` : ` <span class="mu">· ${l.codes} codes postaux</span>`}</td>
          <td class="num"${l.dontPrevu ? ` title="${esc(l.dontPrevu)}"` : ''}>${esc(l.caMoyen)}${l.dontPrevu ? '<small class="mu"> *</small>' : ''}</td><td class="num${l.hors ? ' mu' : ''}">${esc(l.taux)}</td><td class="num${l.hors ? ' mu' : ''}"><b>${esc(l.mois)}</b></td><td class="num${l.hors ? ' mu' : ''}">${esc(l.an)}</td><td class="num mu">${esc(l.bonus)}</td>
          <td class="mz-act">${l.hors ? '' : `<button class="vx-lien" ${x.A(l.zone)}>Zone</button><button class="vx-lien" ${x.A(l.fiche)}>Fiche</button><button class="vx-lien" ${x.A(l.lien)}>Lien</button><button class="vx-lien ko" ${x.A(l.retirer)}>Retirer</button>`}</td></tr>`
        : l.vide ? `<tr><td colspan="9" class="mu mz-in">${esc(l.txt)}</td></tr>`
          : l.prevu ? `<tr class="mz-prevu" ${ds(l.glisser)}><td class="mz-in">${boule(l)}${esc(l.nom)} <small class="mu">${esc(l.ouverture)}</small></td><td class="mu">${esc(l.cp)}</td><td class="${l.chalVide ? 'mu' : ''}">${esc(l.chalandise)}</td>
            <td class="num"><span class="mz-prev"><label class="mz-sw" title="Compter dans la rémunération prévue du Master"><input type="checkbox"${l.compte ? ' checked' : ''} ${x.C(l.basculer)}><span></span></label>${l.compte ? `<input class="mz-n mz-ca" value="${esc(l.caPrevu)}" placeholder="${esc(l.moyenne)}" inputmode="decimal" title="CA HT prévu par mois ; vide : la moyenne du réseau" ${x.C(l.poserCa)}> €` : '<span class="mu">non compté</span>'}</span></td><td class="num mu">${l.compte ? esc(l.taux) : ''}</td><td class="num mu">${esc(l.mois)}</td><td class="num mu">${esc(l.an)}</td><td class="num mu">${esc(l.bonus)}</td>
            <td class="mz-act"><button class="vx-lien" ${x.A(l.dessiner)}>Chalandise</button><button class="vx-lien" ${x.A(l.modifier)}>Fiche</button><button class="vx-lien ko" ${x.A(l.retirer)}>Retirer</button></td></tr>`
          : `<tr ${ds(l.glisser)}><td class="mz-in">${boule(l)}${esc(l.nom)}${l.tfb ? ` <small class="mu">${esc(l.tfb)}</small>` : ''}</td><td class="mu">${esc(l.cp)}</td><td class="${l.chalVide ? 'mu' : ''}">${esc(l.chalandise)}</td>
            <td class="num">${esc(l.caMoyen)}${l.sur ? ` <small class="mu">${esc(l.sur)}</small>` : ''}</td><td class="num mu">${esc(l.taux)}</td><td class="num${l.cible ? ' mu' : ''}">${esc(l.mois)}</td><td class="num mu">${esc(l.an)}</td><td class="num mu">${esc(l.bonus)}</td>
            <td class="mz-act"><button class="vx-lien" ${x.A(l.dessiner)}>Chalandise</button></td></tr>`).join(''))(
        // Le glisser-déposer : un magasin se prend par sa ligne et se lâche sur un Master (ou Hors zone Master).
        fn => x.DS && fn ? `draggable="true" title="Glisser sur un Master : le magasin et sa zone de chalandise y passent" ${x.DS(fn)}` : '', fn => x.DP && fn ? x.DP(fn) : '')}</tbody>
      <tfoot><tr><td colspan="3">Total des Masters</td><td class="num">${esc(Z.total.caMoyen)}</td><td></td><td class="num"><b>${esc(Z.total.mois)}</b></td><td class="num">${esc(Z.total.an)}</td><td class="num">${esc(Z.total.bonus)}</td><td></td></tr></tfoot></table>
      </section>
  </div>`;
}

/** Les champs d'un magasin à ouvrir (formulaire de l'écran et de l'assistant). */
function tplChampsMagasin(F, x){
  const { esc } = x;
  return `<div class="mz-champs">
    <label>Nom du magasin<input value="${esc(F.nom)}" placeholder="Fleurus" ${x.I(F.poserNom)}></label>
    <label>Code postal <small class="${F.horsZone ? 'ko' : ''}">${esc(F.commune || F.master || '')}${F.master && F.commune ? ' · ' + esc(F.master) : ''}</small><input value="${esc(F.cp)}" maxlength="4" inputmode="numeric" placeholder="6220" ${x.I(F.poserCp)}></label>
    <label>Adresse <small>facultatif</small><input value="${esc(F.adresse)}" ${x.I(F.poserAdresse)}></label>
    <label>Ouverture prévue <small>facultatif</small><input type="month" value="${esc(F.ouverture)}" ${x.C(F.poserOuverture)}></label>
  </div>`;
}

/** L'éditeur de zone : la carte et ses outils, et à côté le nombre de codes, `cote` (ce que l'écran y ajoute), les codes, `pied`. */
function tplEditeur(E, x, cote, pied){
  const { esc } = x;
  const carte = E.carte ? E.carte.replace('__CLIC__', x.A(E.clic)) : '<div class="mz-etat mu">Lecture de la carte…</div>';
  return `<div class="mz-ed"><section class="card mz-carte">
      <div class="mz-barre"><span class="mz-seg">${E.outils.map(o => `<button class="${o.on ? 'on' : ''}" ${x.A(o.choisir)}>${esc(o.nom)}</button>`).join('')}</span>
        ${E.kms ? `<span class="mz-seg">${E.kms.map(o => `<button class="${o.on ? 'on' : ''}" ${x.A(o.choisir)}>${esc(o.nom)}</button>`).join('')}</span>` : ''}
        <span class="mz-zoom"><button class="vx-lien" ${x.A(E.elargir)}>Élargir</button>${E.resserrer ? `<button class="vx-lien" ${x.A(E.resserrer)}>Resserrer</button>` : ''}</span></div>
      <p class="mu mz-aide">${esc(E.aide)}</p>
      ${carte}</section>
    <aside class="card mz-cote"><h3>${E.n} code${E.n > 1 ? 's' : ''} postal${E.n > 1 ? 'aux' : ''}</h3>
      ${cote || ''}
      ${E.conflits.length ? `<div class="mz-conf ko">${E.conflits.map(t => `<div>${esc(t)}</div>`).join('')}${E.nConflits > E.conflits.length ? `<div>et ${E.nConflits - E.conflits.length} autres</div>` : ''}<div class="mu">Ces codes restent à leur Master : retirez-les d’abord de sa zone.</div></div>` : ''}
      <div class="mz-codes">${E.codes.map(k => `<span title="${esc(k.origine)}">${esc(k.cp)} <small>${esc(k.commune)}</small><button ${x.A(k.retirer)} aria-label="Retirer">×</button></span>`).join('')}${E.reste ? `<span class="mu">et ${E.reste} autres</span>` : ''}</div>
      ${E.effacer ? `<button class="vx-lien ko" ${x.A(E.effacer)}>Tout effacer</button>` : ''}
      ${pied || ''}</aside></div>`;
}

/* --- L'assistant « Ajouter un Master » --------------------------------------------------------------------------------- */

/** Les magasins que la zone prend : un petit tableau, le 1 % du mois en face. */
function tplCompris(C, x, court){
  const { esc } = x;
  const n = C.ouverts.length + C.aOuvrir.length;
  if (!n) { return '<p class="mu mz-vide">Aucun magasin dans la zone pour l’instant.</p>'; }
  return `<table class="mz-mini"><thead><tr><th>Magasin</th>${court ? '' : '<th>Code postal</th>'}<th class="num">CA HT moyen</th><th class="num">Par mois</th></tr></thead><tbody>
    ${C.ouverts.map(m => `<tr><td>${esc(m.nom)}</td>${court ? '' : `<td class="mu">${esc(m.cp)}</td>`}<td class="num">${esc(m.caMoyen)}</td><td class="num">${esc(m.mois)}</td></tr>`).join('')}
    ${C.aOuvrir.map(m => `<tr><td>${esc(m.nom)} <small class="mu">${esc(m.statut)}</small></td>${court ? '' : `<td class="mu">${esc(m.cp)}</td>`}<td class="num mu">—</td><td class="num mu">—</td></tr>`).join('')}
    </tbody><tfoot><tr><td${court ? '' : ' colspan="2"'}>${n} magasin${n > 1 ? 's' : ''}</td><td class="num">${esc(C.caMoyen)}</td><td class="num"><b>${esc(C.mois)}</b></td></tr></tfoot></table>
    <p class="mu mz-note">Par mois : ${esc(C.taux)} du CA HT ; ${esc(C.an)} par an avec le bonus trimestriel de ${esc(C.annuel)}, s’il est acquis.</p>`;
}

function tplAssistant(A, x){
  const { esc } = x;
  const etapes = `<ol class="mz-etapes">${A.etapes.map(e => `<li class="${e.on ? 'on' : ''}${e.fait ? ' fait' : ''}">${e.aller ? `<button ${x.A(e.aller)}>` : '<span>'}<i>${e.n}</i>${esc(e.nom)}${e.aller ? '</button>' : '</span>'}</li>`).join('')}</ol>`;
  const pied = (suite, libelle) => `${A.erreur ? `<p class="ko">${esc(A.erreur)}</p>` : ''}<div class="mz-boutons mz-as-pied"><button class="btn btn--ghost" ${x.A(A.annuler)}>Annuler</button>
    ${A.precedent ? `<button class="btn btn--ghost" ${x.A(A.precedent)}>Précédent</button>` : ''}<button class="btn btn--primary" ${x.A(suite)}>${esc(libelle)}</button></div>`;
  let corps = '';
  if (A.etape === 0) {
    const M = A.master;
    corps = `<section class="card mz-form"><h3>Le Master</h3><div class="mz-champs">
        <label>Nom<input value="${esc(M.nom)}" placeholder="Prénom Nom" ${x.I(M.poserNom)}></label>
        <label>E-mail<input type="email" value="${esc(M.email)}" ${x.I(M.poserEmail)}></label>
        <label>Région <small>le nom de sa zone</small><input value="${esc(M.region)}" placeholder="Charleroi" ${x.I(M.poserRegion)}></label>
        <label>Taux propre <small>vide : le taux du réseau, ${esc(M.tauxReseau)} %</small><input value="${esc(M.taux)}" placeholder="${esc(M.tauxReseau)}" inputmode="decimal" ${x.I(M.poserTaux)}></label>
        <label>Couleur sur la carte<input type="color" value="${esc(M.couleur)}" ${x.C(M.poserCouleur)}></label>
      </div>${pied(A.suivant, 'Suivant : sa zone')}</section>`;
  } else if (A.etape === 1) {
    corps = tplEditeur(A.zone, x, `<div class="mz-compris"><h4>Les magasins compris</h4>${tplCompris(A.cheptel, x, true)}</div>`, pied(A.suivant, 'Suivant : les magasins'));
  } else if (A.etape === 2 && A.dessin) {
    const E = A.dessin;
    corps = `<p class="mz-sous"><b>${esc(E.titre)}</b> <span class="mu">${esc(ENTETE_CHAL)}</span></p>${tplEditeur(E, x, '', `<div class="mz-boutons"><button class="btn btn--ghost" ${x.A(E.annuler)}>Annuler</button><button class="btn btn--primary" ${x.A(E.valider)}>Valider cette zone</button></div>`)}`;
  } else if (A.etape === 2) {
    const F = A.form;
    corps = `<section class="card mz-tab"><div class="mz-tab-tete"><h3>Les magasins de la zone et leurs zones de chalandise</h3>${A.ouvrirForm ? `<button class="btn btn--ghost" ${x.A(A.ouvrirForm)}>Ajouter un magasin à ouvrir</button>` : ''}</div>
      <p class="mu mz-regles">Ajoutez les magasins à ouvrir ; dessinez la zone de chalandise de chacun.</p>
      <table><thead><tr><th>Magasin</th><th>Code postal</th><th>Statut</th><th>Zone de chalandise</th><th></th></tr></thead>
      <tbody>${A.magasins.map(m => `<tr><td>${esc(m.nom)}</td><td class="mu">${esc(m.cp)}</td><td class="${m.aOuvrir ? 'mu' : ''}">${esc(m.statut)}</td>
        <td class="${m.chalVide ? 'mu' : (m.modifie ? 'ok' : '')}">${esc(m.chalandise)}${m.modifie ? ' · redessinée' : ''}</td>
        <td class="mz-act"><button class="vx-lien" ${x.A(m.dessiner)}>${m.chalVide ? 'Dessiner' : 'Redessiner'}</button>${m.retirer ? `<button class="vx-lien ko" ${x.A(m.retirer)}>Retirer</button>` : ''}</td></tr>`).join('')
        || '<tr><td colspan="5" class="mu">Aucun magasin dans la zone : ajoutez ceux qui vont ouvrir, ou continuez.</td></tr>'}</tbody></table>
      ${F ? `<div class="mz-form mz-form-in"><h3>Un magasin à ouvrir</h3>${tplChampsMagasin(F, x)}${F.erreur ? `<p class="ko">${esc(F.erreur)}</p>` : ''}
        <div class="mz-boutons"><button class="btn btn--ghost" ${x.A(F.annuler)}>Annuler</button><button class="btn btn--primary" ${x.A(F.ajouter)}>Ajouter et dessiner sa zone de chalandise</button></div></div>` : ''}
      <div class="mz-in-pied">${pied(A.suivant, 'Suivant : récapitulatif')}</div></section>`;
  } else {
    const R = A.recap;
    corps = `<div class="mz-recap"><section class="card mz-carte">${R.carte || '<div class="mz-etat mu">Lecture de la carte…</div>'}</section>
      <section class="card mz-form"><h3><i class="pt" style="background:${esc(R.couleur)}"></i>${esc(R.nom)}</h3>
        <dl class="mz-dl"><dt>E-mail</dt><dd>${esc(R.email)}</dd><dt>Région</dt><dd>${esc(R.region)}</dd><dt>Taux</dt><dd>${esc(R.taux)}</dd>
          <dt>Zone</dt><dd>${R.codes} codes postaux<small class="mu">${esc(R.communes)}</small></dd>
          <dt>Zones de chalandise</dt><dd>${R.chalandises} dessinée${R.chalandises > 1 ? 's' : ''}${R.sansChal ? `<small class="mu">à dessiner plus tard : ${esc(R.sansChal)}</small>` : ''}</dd></dl>
        <h4>Son cheptel</h4>${tplCompris(A.cheptel, x, false)}
        ${pied(A.creer, A.envoi ? 'Création…' : 'Créer le Master')}</section></div>`;
  }
  return etapes + corps;
}

/* --- Rémunération ---------------------------------------------------------------------------------------------------- */

/* --- Vue du Master ------------------------------------------------------------------------------------------------- */

function tplVue(V, x){
  const { esc } = x;
  const W = V.vue;
  const tete = entete(V, x, 'Vue du Master', '');
  if (W.vide) { return `<div data-screen="masters" class="mz">${tete}<div class="card mz-etat">Aucun Master : ajoutez-en un dans Zones &amp; cheptels.</div></div>`; }
  return `<div data-screen="masters" class="mz">${tete}
    <div class="card mz-choix"><label class="mu">Master <i class="pt" style="background:${esc(W.couleur)}"></i><select ${x.C(W.choisir)}>${W.options.map(o => `<option value="${esc(o.val)}"${o.on ? ' selected' : ''}>${esc(o.nom)}</option>`).join('')}</select></label>
      <span><button class="vx-lien" ${x.A(W.copier)}>Copier son lien</button><a class="vx-lien" href="${esc(W.url)}" target="_blank" rel="noopener">Ouvrir sa page</a></span></div>
    <div class="mz-vue">${W.html}</div></div>`;
}

function tplRemu(V, x){
  const { esc } = x;
  const R = V.remu, F = R.fantomes;
  const reg = R.reglages;
  const S = R.seuil;
  const point = c => `<i class="pt" style="background:${esc(c)}"></i>`;
  const groupe = (l, n, taux) => `<td colspan="${n}">${point(l.couleur)}<b>${esc(l.nom)}</b>${taux ? ` <span class="mu">· ${esc(l.taux)}</span>` : ''}</td>`;
  const sc = R.vide ? '<p class="mu mz-regles">Aucun Master.</p>' : `<table><thead><tr><th>Master · magasin</th>${R.criteres.map(c => `<th class="num">${esc(c)}</th>`).join('')}<th class="num">Score du mois</th><th class="num">Score du trimestre</th></tr></thead>
      <tbody>${R.score.map(l => l.groupe ? `<tr class="mz-g">${groupe(l, 5)}<td class="num ${l.cls}"><b>${esc(l.score)}</b>${jauge(l.pct, l.cls, S)}</td><td></td></tr>`
        : `<tr><td class="mz-in">${esc(l.nom)}</td>${l.crit.map(k => `<td class="num ${k.cls}" title="${esc(k.sous)}">${esc(k.txt)}${jauge(k.pct, k.cls)}</td>`).join('')}
          <td class="num ${l.cls}"><b>${esc(l.score)}</b>${jauge(l.pct, l.cls, S)}</td><td class="num ${l.clsAn}">${esc(l.scoreAn)}${jauge(l.pctAn, l.clsAn, S)}</td></tr>`).join('')}</tbody></table>`;
  const re = R.vide ? '' : `<table><thead><tr><th>Master · magasin</th><th class="num">CA HT du mois</th><th class="num">Score du mois</th><th class="num">${esc(R.selonScoring ? 'Le mois (× score)' : 'Le mois')}</th></tr></thead>
      <tbody>${R.remu.map(l => l.groupe ? `<tr class="mz-g">${groupe(l, 3, true)}<td class="num"><b>${esc(l.mensuel)}</b>${l.max ? `<small class="mu"> ${esc(l.max)}</small>` : ''}</td></tr>`
        : `<tr><td class="mz-in">${esc(l.nom)}</td><td class="num">${esc(l.ca)}</td><td class="num ${l.scoreCls}">${esc(l.score)}${jauge(l.scorePct, l.scoreCls, S)}</td><td class="num ${l.mensCls}" title="${esc(l.mensAide)}">${esc(l.mensuel)}${l.max ? `<small class="mu"> ${esc(l.max)}</small>` : ''}</td></tr>`).join('')}</tbody>
      <tfoot><tr><td>Total</td><td class="num">${esc(R.total.ca)}</td><td></td><td class="num"><b>${esc(R.total.mensuel)}</b>${R.total.max ? `<small> ${esc(R.total.max)}</small>` : ''}</td></tr></tfoot></table>`;
  const bo = R.vide ? '' : `<table><thead><tr><th>Master · magasin</th><th class="num">CA HT du trimestre</th><th class="num">Scoring du trimestre</th><th class="num">Objectif du trimestre</th><th class="num">Bonus</th></tr></thead>
      <tbody>${R.remu.map(l => l.groupe ? `<tr class="mz-g">${groupe(l, 4)}<td class="num"><b class="${l.acquisCls}">${esc(l.acquis)}</b> <small class="mu">/ ${esc(l.enJeu)}</small></td></tr>`
        : `<tr><td class="mz-in">${esc(l.nom)}</td><td class="num">${esc(l.caAn)}</td><td class="num ${l.scoringCls}">${esc(l.scoring)}${jauge(l.scoringPct, l.scoringCls, S)}</td>
          <td class="num ${l.objectifCls}">${esc(l.objectif)}${jauge(l.objectifN, l.objectifCls, R.seuilObjectif)}</td><td class="num ${l.annuelCls}" title="${esc(l.etat)}"><b>${esc(l.annuel)}</b></td></tr>`).join('')}</tbody>
      <tfoot><tr><td>Total</td><td class="num">${esc(R.total.caAn)}</td><td colspan="2"></td><td class="num"><b>${esc(R.total.acquis)}</b> <small>/ ${esc(R.total.enJeu)}</small></td></tr></tfoot></table>`;
  return `<div data-screen="masters" class="mz">${entete(V, x, 'Rémunération des Franchisés Master', '')}
    <section class="card mz-tab"><div class="mz-tab-tete"><h3 title="${esc(R.aide.score)}">Scoring · ${esc(R.mois)}</h3>${R.ouvrirReglages ? `<button class="btn btn--ghost" ${x.A(R.ouvrirReglages)}>Réglages</button>` : ''}</div>
      ${sc}</section>
    ${reg ? tplReglages(reg, x) : ''}
    <section class="card mz-tab"><h3>Rémunération · ${esc(R.mois)} <small class="mu">${esc(R.taux)} par mois</small></h3>
      ${re}</section>
    <section class="card mz-tab"><h3 title="${esc(R.aide.bonus)}">Bonus trimestriel ${R.bonus.tri} <small class="mu"><input class="mz-n mz-pct" value="${esc(R.annuelValeur)}" inputmode="decimal" title="% du CA HT du trimestre : se change ici" ${x.C(R.poserAnnuel)}> % · versé en ${esc(R.bonus.verse)}${R.bonus.definitif ? '' : ' · à ce jour'}</small></h3>
      ${bo}</section>
    <section class="card mz-tab"><h3>Ce que la marque demande <small class="mu">${esc(R.mois)}</small></h3>
      <table><thead><tr><th>Magasin</th><th>Master</th><th class="num">Demandées</th><th class="num">Faites</th><th class="num">Pas faites</th><th class="num">Note</th><th>Les plus manquées</th></tr></thead>
      <tbody>${R.demandes.map(d => `<tr><td>${esc(d.nom)}</td><td>${point(d.couleur)}${esc(d.master)}</td><td class="num">${esc(String(d.attendues))}</td><td class="num">${esc(String(d.faites))}</td>
        <td class="num ${d.pasFaites ? 'ko' : 'mu'}">${d.pasFaites || '—'}</td><td class="num ${d.cls}"><b>${esc(d.note)}</b>${jauge(d.notePct, d.cls)}</td><td class="mu">${esc(d.manquees)}</td></tr>`).join('')}</tbody></table></section>
    <section class="card mz-tab"><h3>Actions fantômes</h3>
      <div class="mz-kpis"><div><span class="mu">Valeur du réseau</span><b>${esc(F.reseau)}</b><small class="mu">${F.multiple} × CA HT annuel</small></div>
        <div><span class="mu">Prime par Master</span><b>${esc(F.prime)}</b><small class="mu">${F.pourMille} ‰ · ${esc(F.versee)}</small></div>
        <div><span class="mu">Tous les Masters</span><b>${esc(F.total)}</b></div></div>
      <div class="mz-deux"><table><thead><tr><th>Master</th><th>Cheptel</th><th class="num">Valeur</th><th class="num">Part</th><th class="num">Prime</th></tr></thead>
        <tbody>${F.masters.map(m => `<tr><td>${point(m.couleur)}${esc(m.nom)}</td><td class="mu">${esc(m.mags)}</td><td class="num">${esc(m.valeur)}</td><td class="num">${esc(m.part)}</td><td class="num"><b>${esc(m.prime)}</b></td></tr>`).join('') || '<tr><td colspan="5" class="mu">Aucun Master.</td></tr>'}</tbody></table>
      <table><thead><tr><th>Magasin</th><th>Master</th><th class="num">CA HT annuel</th><th class="num">Valeur</th><th class="num">Part</th></tr></thead>
        <tbody>${F.magasins.map(m => `<tr><td>${esc(m.nom)}</td><td class="mu">${point(m.couleur)}${esc(m.master)}</td><td class="num" title="${esc(m.sur)}">${esc(m.ca12)}</td><td class="num">${esc(m.valeur)}</td><td class="num mu">${esc(m.part)}</td></tr>`).join('')}</tbody></table></div></section>
  </div>`;
}

function tplReglages(G, x){
  const { esc } = x;
  const opt = (v, cur, t) => `<option value="${v}"${cur === v ? ' selected' : ''}>${esc(t)}</option>`;
  return `<section class="card mz-reg"><h3>Réglages de la rémunération <small class="mu">pour tous les Masters</small></h3>
    <div class="mz-reg-g"><div>
      <table><thead><tr><th>Critère du scoring</th><th>Poids</th><th>Paliers : mesure atteinte → part du poids</th></tr></thead>
      <tbody>${G.criteres.map(c => `<tr><td><b>${esc(c.nom)}</b></td><td><input class="mz-n" value="${esc(String(c.poids))}" inputmode="decimal" ${x.I(c.poserPoids)}> %</td>
        <td><div class="mz-pls">${c.paliers.map(p => `<span class="mz-pl">≥ <input class="mz-n" value="${esc(p.seuil)}" inputmode="decimal" ${x.I(p.poserSeuil)}>${esc(c.unite)} → <input class="mz-n" value="${esc(String(p.part))}" inputmode="decimal" ${x.I(p.poserPart)}> %${p.retirer ? `<button class="vx-lien ko" ${x.A(p.retirer)} aria-label="Retirer le palier">×</button>` : ''}</span>`).join('')}
          <span class="mu">sous ${esc(c.dernier)}${esc(c.unite)} → 0 %</span>${c.ajouter ? `<button class="vx-lien" ${x.A(c.ajouter)}>+ palier</button>` : ''}</div></td></tr>`).join('')}
      <tr class="mz-somme"><td>Total des poids</td><td class="${G.sommeOk ? 'ok' : 'ko'}"><b>${G.somme} %</b></td><td class="mu">${G.sommeOk ? '' : 'Les poids doivent faire 100 %.'}</td></tr></tbody></table>
      <div class="mz-champs mz-champs-l">
        <label>Sans mesure<select ${x.C(G.poserSansMesure)}>${opt('neutre', G.sansMesure, 'le critère ne compte pas')}${opt('zero', G.sansMesure, 'le critère vaut 0 point')}</select></label>
      </div>
    </div><div class="mz-champs">
      <label>Chaque mois <small>% du CA HT du mois</small><input class="mz-n" value="${esc(G.tauxMensuel)}" inputmode="decimal" ${x.I(G.poserTauxMensuel)}></label>
      <label>Le montant du mois<select ${x.C(G.poserSelon)}>${opt('0', G.selonScoring, 'versé en entier')}${opt('1', G.selonScoring, 'multiplié par le score du mois')}</select></label>
      <label>Bonus trimestriel <small>% du CA HT du trimestre, versé le mois suivant</small><input class="mz-n" value="${esc(G.tauxAnnuel)}" inputmode="decimal" ${x.I(G.poserTauxAnnuel)}></label>
      <label>si le scoring du trimestre atteint <small>sur 100</small><input class="mz-n" value="${esc(G.seuilScoring)}" inputmode="decimal" ${x.I(G.poserSeuilScoring)}></label>
      <label>et l’objectif de CA du trimestre <small>% du budget ; 0 : pas de condition</small><input class="mz-n" value="${esc(G.seuilObjectif)}" inputmode="decimal" ${x.I(G.poserSeuilObjectif)}></label>
      <label>Valeur d’un magasin <small>× CA HT annuel</small><input class="mz-n" value="${esc(G.multiple)}" inputmode="decimal" ${x.I(G.poserMultiple)}></label>
      <label>Prime de chaque Master <small>‰ de la valeur du réseau</small><input class="mz-n" value="${esc(G.prime)}" inputmode="decimal" ${x.I(G.poserPrime)}></label>
      <label>Prime versée<select ${x.C(G.poserVersee)}>${opt('annee', G.versee, 'chaque année')}${opt('sortie', G.versee, 'à la sortie du Master')}</select></label>
    </div></div>
    ${G.erreur ? `<p class="ko">${esc(G.erreur)}</p>` : ''}
    <div class="mz-boutons"><button class="vx-lien" ${x.A(G.defaut)}>Valeurs par défaut</button><button class="btn btn--ghost" ${x.A(G.annuler)}>Annuler</button><button class="btn btn--primary" ${x.A(G.enregistrer)}>${G.envoi ? 'Enregistrement…' : 'Enregistrer'}</button></div></section>`;
}

/* --- Le rôle du Master ----------------------------------------------------------------------------------------------- */

function tplRole(V, x){
  const { esc } = x;
  const W = V.role;
  const champ = p => p.txt != null ? esc(p.txt)
    : `<input class="mz-n mz-var${p.v === 'caMin' ? ' mz-var-xl' : (p.v === 'primeFormation' ? ' mz-var-l' : '')}" value="${esc(p.val)}" inputmode="numeric" title="Se change ici" ${x.C(p.poser)}>${esc(p.unite)}`;
  const bloc = b => `<section class="card mz-tab mz-role"><h3>${esc(b.titre)}</h3><ol>${b.items.map(i => `<li>${i.map(champ).join('')}</li>`).join('')}</ol>${b.pied ? `<p class="mu mz-regles">${esc(b.pied)}</p>` : ''}</section>`;
  return `<div data-screen="masters" class="mz"><div class="mz-tete"><div><h2>Le rôle du Master</h2><span class="mu">Les chiffres encadrés se changent ici.</span></div>
    <div class="mz-outils"><button class="btn btn--primary" ${x.A(W.pdf)}>Exporter en PDF</button></div></div>
    ${V.msg ? `<div class="card mz-msg ${V.msg.ok ? 'ok' : 'ko'}"><span>${esc(V.msg.txt)}</span><button class="vx-lien" ${x.A(V.fermerMsg)}>Fermer</button></div>` : ''}
    <div class="mz-role-g">${bloc(W.blocs[0])}${bloc(W.blocs[1])}</div>${bloc(W.blocs[2])}</div>`;
}
