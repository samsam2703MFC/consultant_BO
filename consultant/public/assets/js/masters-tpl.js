/* Cockpit CEO — Franchisés Master (03/12/2026) : le gabarit des deux écrans. Valeurs : masters-vals.js ; style :
 * masters.css (mz-). Maquette : consultant/docs/maquettes/franchises-master. Sobre : un tableau, la couleur du texte dit
 * l'état (vert : toute la part ; ambre : une partie ; rouge : rien). */

function entete(V, x, titre, sous){
  const { esc } = x;
  return `<div class="mz-tete"><div><h2>${esc(titre)}</h2><span class="mu">${esc(sous)}</span></div>
    <div class="mz-outils"><label class="mu">Mois <select ${x.C(V.mois.choisir)}>${V.mois.options.map(o => `<option value="${o.val}"${o.on ? ' selected' : ''}>${esc(o.nom)}</option>`).join('')}</select></label>
    <button class="vx-lien" ${x.A(V.relire)}>${V.relecture ? 'Lecture…' : 'Relire'}</button></div></div>
    ${V.msg ? `<div class="card mz-msg ${V.msg.ok ? 'ok' : 'ko'}"><span>${esc(V.msg.txt)}${V.msg.lien ? `<input class="mz-lien" readonly value="${esc(V.msg.lien)}" onclick="this.select()">` : ''}</span><button class="vx-lien" ${x.A(V.fermerMsg)}>Fermer</button></div>` : ''}`;
}

export function tplMasters(c, x){
  const { esc } = x;
  const V = c.mst;
  if (!V) { return ''; }
  if (V.chargement) { return `<div data-screen="masters" class="mz"><div class="card mz-etat">Lecture des magasins, des ventes de TF Buddy, des tâches et des visites…</div></div>`; }
  if (V.erreur) { return `<div data-screen="masters" class="mz"><div class="card mz-etat ko">${esc(V.erreur)}</div></div>`; }
  if (!V.mois) { return ''; }
  return V.ecran === 'zones' ? tplZones(V, x) : tplRemu(V, x);
}

/* --- Zones & cheptels ------------------------------------------------------------------------------------------------ */

const ENTETE_ZONE = 'Un code postal n’appartient qu’à un Master : tous les magasins de la zone entrent dans son cheptel.';
const ENTETE_CHAL = 'La zone d’où viennent les clients du magasin : elle se voit en tirets sur la carte, et le CRM la lit.';

function tplZones(V, x){
  const { esc } = x;
  if (V.assistant) { return `<div data-screen="masters" class="mz">${entete(V, x, 'Ajouter un Master', 'Le Master, sa zone et les magasins qu’elle prend, leurs zones de chalandise : rien n’est enregistré avant la dernière étape.')}${tplAssistant(V.assistant, x)}</div>`; }
  const E = V.edition;
  if (E) {
    const cote = E.cheptel ? `<div class="mz-chep"><div><span class="mu">Cheptel</span><b>${esc(E.cheptel.noms)}</b></div><div><span class="mu">CA HT moyen / mois</span><b>${esc(E.cheptel.caMoyen)}</b></div><div><span class="mu">Redevance au taux plein (${esc(E.cheptel.taux)})</span><b>${esc(E.cheptel.mois)} / mois</b></div></div>` : '';
    return `<div data-screen="masters" class="mz">${entete(V, x, E.titre, E.master ? ENTETE_ZONE : ENTETE_CHAL)}${tplEditeur(E, x, cote,
      `${E.erreur ? `<p class="ko">${esc(E.erreur)}</p>` : ''}<div class="mz-boutons"><button class="btn btn--ghost" ${x.A(E.annuler)}>Annuler</button><button class="btn btn--primary" ${x.A(E.enregistrer)}>${E.envoi ? 'Enregistrement…' : esc(E.libelle)}</button></div>`)}</div>`;
  }
  const Z = V.zones;
  const carte = Z.carte ? Z.carte : `<div class="mz-etat mu">${V.carteErr ? 'La carte n’a pas pu être lue.' : 'Lecture de la carte…'}</div>`;
  const F = Z.form, FM = Z.formMag;
  return `<div data-screen="masters" class="mz">${entete(V, x, 'Zones & cheptels', 'Chaque Master a sa zone de codes postaux : les magasins qui s’y trouvent forment son cheptel.')}
    <section class="card mz-carte">${carte}
      <div class="mz-leg">${Z.legende.map(l => `<span><i style="background:${esc(l.couleur)}"></i>${esc(l.nom)}</span>`).join('')}<span><i class="tir"></i>zone de chalandise</span>${Z.aOuvrir ? '<span><i class="creux"></i>magasin à ouvrir</span>' : ''}${Z.horsZone ? '<span><i style="background:#7a736a"></i>hors zone Master</span>' : ''}</div></section>
    ${F ? `<section class="card mz-form"><h3>${esc(F.titre)}</h3>
      <div class="mz-champs">
        <label>Nom<input value="${esc(F.nom)}" ${x.I(F.poserNom)}></label>
        <label>E-mail<input type="email" value="${esc(F.email)}" ${x.I(F.poserEmail)}></label>
        <label>Région<input value="${esc(F.region)}" placeholder="Brabant wallon" ${x.I(F.poserRegion)}></label>
        <label>Taux propre <small>vide : le taux du réseau</small><input value="${esc(F.taux)}" placeholder="1,5" inputmode="decimal" ${x.I(F.poserTaux)}></label>
        <label>Couleur<input type="color" value="${esc(F.couleur)}" ${x.C(F.poserCouleur)}></label>
      </div>
      ${F.erreur ? `<p class="ko">${esc(F.erreur)}</p>` : ''}
      <div class="mz-boutons"><button class="btn btn--ghost" ${x.A(F.annuler)}>Annuler</button><button class="btn btn--primary" ${x.A(F.enregistrer)}>${F.envoi ? 'Enregistrement…' : 'Enregistrer'}</button></div></section>` : ''}
    ${FM ? `<section class="card mz-form"><h3>${esc(FM.titre)} <small class="mu">pas encore dans TF Buddy : sur la carte et pour le CRM, sans chiffre</small></h3>${tplChampsMagasin(FM, x)}
      ${FM.erreur ? `<p class="ko">${esc(FM.erreur)}</p>` : ''}
      <div class="mz-boutons"><button class="btn btn--ghost" ${x.A(FM.annuler)}>Annuler</button><button class="btn btn--primary" ${x.A(FM.enregistrer)}>${FM.envoi ? 'Enregistrement…' : 'Enregistrer'}</button></div></section>` : ''}
    <section class="card mz-tab"><div class="mz-tab-tete"><h3>Les Masters et leurs magasins</h3><span><button class="btn btn--ghost" ${x.A(Z.ajouterMag)}>Ajouter un magasin à ouvrir</button><button class="btn btn--primary" ${x.A(Z.ajouter)}>Ajouter un Master</button></span></div>
      <table><thead><tr><th>Master · magasin</th><th>Code postal</th><th>Zone de chalandise</th><th class="num">CA HT moyen / mois</th><th class="num">Taux</th><th class="num">Redevance / mois</th><th class="num">Par an</th><th></th></tr></thead>
      <tbody>${Z.lignes.map(l => l.groupe ? `<tr class="mz-g"><td colspan="3"><i class="pt" style="background:${esc(l.couleur)}"></i><b>${esc(l.nom)}</b>${l.region ? ` <span class="mu">· ${esc(l.region)}</span>` : ''}${l.hors ? '' : ` <span class="mu">· ${l.codes} codes postaux</span>`}</td>
          <td class="num">${l.hors ? '' : esc(l.caMoyen)}</td><td class="num">${l.hors ? '' : esc(l.taux)}</td><td class="num"><b>${l.hors ? '' : esc(l.mois)}</b></td><td class="num">${l.hors ? '' : esc(l.an)}</td>
          <td class="mz-act">${l.hors ? '' : `<button class="vx-lien" ${x.A(l.zone)}>Zone</button><button class="vx-lien" ${x.A(l.fiche)}>Fiche</button><button class="vx-lien" ${x.A(l.lien)}>Lien</button><button class="vx-lien ko" ${x.A(l.retirer)}>Retirer</button>`}</td></tr>`
        : l.vide ? `<tr><td colspan="8" class="mu mz-in">${esc(l.txt)}</td></tr>`
          : l.prevu ? `<tr class="mz-prevu"><td class="mz-in">${esc(l.nom)} <small class="mu">${esc(l.ouverture)}</small></td><td class="mu">${esc(l.cp)}</td><td class="${l.chalVide ? 'mu' : ''}">${esc(l.chalandise)}</td>
            <td colspan="4" class="mu">pas encore dans TF Buddy</td>
            <td class="mz-act"><button class="vx-lien" ${x.A(l.dessiner)}>Chalandise</button><button class="vx-lien" ${x.A(l.modifier)}>Fiche</button><button class="vx-lien ko" ${x.A(l.retirer)}>Retirer</button></td></tr>`
          : `<tr><td class="mz-in">${esc(l.nom)}${l.tfb ? ` <small class="mu">${esc(l.tfb)}</small>` : ''}</td><td class="mu">${esc(l.cp)}</td><td class="${l.chalVide ? 'mu' : ''}">${esc(l.chalandise)}</td>
            <td class="num">${esc(l.caMoyen)}${l.sur ? ` <small class="mu">${esc(l.sur)}</small>` : ''}</td><td class="num mu">${esc(l.taux)}</td><td class="num">${esc(l.mois)}</td><td class="num mu">${esc(l.an)}</td>
            <td class="mz-act"><button class="vx-lien" ${x.A(l.dessiner)}>Chalandise</button></td></tr>`).join('')}</tbody>
      <tfoot><tr><td colspan="3">Total des Masters</td><td class="num">${esc(Z.total.caMoyen)}</td><td></td><td class="num"><b>${esc(Z.total.mois)}</b></td><td class="num">${esc(Z.total.an)}</td><td></td></tr></tfoot></table>
      <p class="mz-pied mu">CA HT moyen : la moyenne des 12 derniers mois clos (TF Buddy), sans les mois incomplets. Redevance au taux plein : ce que le Master toucherait avec tous ses critères atteints ; le montant réel est dans Rémunération.</p></section>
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

/** Les magasins que la zone prend : un petit tableau, la redevance au taux plein en face. */
function tplCompris(C, x, court){
  const { esc } = x;
  const n = C.ouverts.length + C.aOuvrir.length;
  if (!n) { return '<p class="mu mz-vide">Aucun magasin dans la zone pour l’instant.</p>'; }
  return `<table class="mz-mini"><thead><tr><th>Magasin</th>${court ? '' : '<th>Code postal</th>'}<th class="num">CA HT moyen</th><th class="num">Redevance</th></tr></thead><tbody>
    ${C.ouverts.map(m => `<tr><td>${esc(m.nom)}</td>${court ? '' : `<td class="mu">${esc(m.cp)}</td>`}<td class="num">${esc(m.caMoyen)}</td><td class="num">${esc(m.mois)}</td></tr>`).join('')}
    ${C.aOuvrir.map(m => `<tr><td>${esc(m.nom)} <small class="mu">${esc(m.statut)}</small></td>${court ? '' : `<td class="mu">${esc(m.cp)}</td>`}<td class="num mu">—</td><td class="num mu">—</td></tr>`).join('')}
    </tbody><tfoot><tr><td${court ? '' : ' colspan="2"'}>${n} magasin${n > 1 ? 's' : ''}</td><td class="num">${esc(C.caMoyen)}</td><td class="num"><b>${esc(C.mois)}</b></td></tr></tfoot></table>
    <p class="mu mz-note">Par mois, au taux plein (${esc(C.taux)}) ; ${esc(C.an)} par an.</p>`;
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
      <p class="mu mz-regles">Les magasins de TF Buddy dont le code postal est dans la zone entrent d’eux-mêmes. Ajoutez ceux qui vont ouvrir ; dessinez la zone de chalandise de chacun (le CRM la lit), ou plus tard.</p>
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

function tplRemu(V, x){
  const { esc } = x;
  const R = V.remu, F = R.fantomes;
  const reg = R.reglages;
  return `<div data-screen="masters" class="mz">${entete(V, x, 'Rémunération des Franchisés Master', R.taux + ' du CA HT de chaque magasin du cheptel, pondéré par les critères · ' + R.mois)}
    <section class="card mz-tab"><div class="mz-tab-tete"><h3>La redevance de ${esc(R.mois)}</h3>${R.ouvrirReglages ? `<button class="btn btn--ghost" ${x.A(R.ouvrirReglages)}>Réglages</button>` : ''}</div>
      <p class="mu mz-regles">${esc(R.regles)}</p>
      ${R.vide ? '<p class="mu">Aucun Master : ajoutez-en un dans Zones &amp; cheptels.</p>' : `<table><thead><tr><th>Master · magasin</th><th class="num">CA HT du mois</th><th class="num">Google</th><th class="num">Tâches</th><th class="num">Objectif</th><th class="num">Visites</th><th class="num">Part</th><th class="num">Redevance</th><th class="num">Au taux plein</th></tr></thead>
      <tbody>${R.lignes.map(l => l.groupe ? `<tr class="mz-g"><td colspan="7"><i class="pt" style="background:${esc(l.couleur)}"></i><b>${esc(l.nom)}</b> <span class="mu">· ${esc(l.taux)}${l.region ? ' · ' + esc(l.region) : ''}</span></td><td class="num"><b>${esc(l.redevance)}</b></td><td class="num mu">${esc(l.max)}</td></tr>`
        : `<tr><td class="mz-in">${esc(l.nom)}</td><td class="num">${esc(l.ca)}</td>${l.crit.map(k => `<td class="num mz-crit ${k.cls}">${esc(k.txt)}<small>${esc(k.sous)}</small></td>`).join('')}
          <td class="num ${l.partCls}"><b>${esc(l.part)}</b></td><td class="num">${esc(l.redevance)}</td><td class="num mu">${esc(l.max)}</td></tr>`).join('')}</tbody>
      <tfoot><tr><td>Total</td><td class="num">${esc(R.total.ca)}</td><td colspan="5"></td><td class="num"><b>${esc(R.total.redevance)}</b></td><td class="num">${esc(R.total.max)}</td></tr></tfoot></table>`}
      <p class="mz-pied mu">Sous chaque mesure : les points gagnés sur le poids du critère. Vert : toute la part ; ambre : une partie (palier) ; rouge : rien.${R.horsZone ? ' Hors zone Master, sans redevance : ' + esc(R.horsZone) + '.' : ''}</p></section>
    ${reg ? tplReglages(reg, x) : ''}
    <section class="card mz-tab"><h3>Ce que la marque demande <small class="mu">les tâches de ${esc(R.mois)}, magasin par magasin</small></h3>
      <p class="mu mz-regles">Une tâche est faite quand elle est ${esc(R.tacheFaite)}. ${esc(R.couverture)}</p>
      <table><thead><tr><th>Magasin</th><th>Master</th><th class="num">Demandées</th><th class="num">Faites</th><th class="num">Pas faites</th><th class="num">Taux</th><th>Les plus manquées</th></tr></thead>
      <tbody>${R.demandes.map(d => `<tr><td>${esc(d.nom)}</td><td><i class="pt" style="background:${esc(d.couleur)}"></i>${esc(d.master)}</td><td class="num">${esc(String(d.attendues))}</td><td class="num">${esc(String(d.faites))}</td>
        <td class="num ${d.pasFaites ? 'ko' : 'mu'}">${d.pasFaites || '—'}</td><td class="num ${d.cls}"><b>${esc(d.taux)}</b></td><td class="mu">${esc(d.manquees)}</td></tr>`).join('')}</tbody></table></section>
    <section class="card mz-tab"><h3>Les actions fantômes</h3>
      <div class="mz-kpis"><div><span class="mu">Valeur du réseau</span><b>${esc(F.reseau)}</b><small class="mu">${F.multiple} × CA HT annuel de ${F.n} magasins (${esc(F.ca12)})</small></div>
        <div><span class="mu">Prime de chaque Master</span><b>${esc(F.prime)}</b><small class="mu">${F.pourMille} ‰ de la valeur du réseau, versée ${esc(F.versee)}</small></div>
        <div><span class="mu">Pour tous les Masters</span><b>${esc(F.total)}</b><small class="mu">${F.masters.length} Master${F.masters.length > 1 ? 's' : ''}</small></div></div>
      <div class="mz-deux"><table><thead><tr><th>Master</th><th>Cheptel</th><th class="num">Valeur</th><th class="num">Part du réseau</th><th class="num">Prime</th></tr></thead>
        <tbody>${F.masters.map(m => `<tr><td><i class="pt" style="background:${esc(m.couleur)}"></i>${esc(m.nom)}</td><td class="mu">${esc(m.mags)}</td><td class="num">${esc(m.valeur)}</td><td class="num">${esc(m.part)}</td><td class="num"><b>${esc(m.prime)}</b></td></tr>`).join('') || '<tr><td colspan="5" class="mu">Aucun Master.</td></tr>'}</tbody></table>
      <table><thead><tr><th>Magasin</th><th>Master</th><th class="num">CA HT annuel</th><th class="num">Valeur</th><th class="num">Part</th></tr></thead>
        <tbody>${F.magasins.map(m => `<tr><td>${esc(m.nom)}</td><td class="mu"><i class="pt" style="background:${esc(m.couleur)}"></i>${esc(m.master)}</td><td class="num">${esc(m.ca12)} <small class="mu">${esc(m.sur)}</small></td><td class="num">${esc(m.valeur)}</td><td class="num mu">${esc(m.part)}</td></tr>`).join('')}</tbody></table></div>
      <p class="mz-pied mu">La prime ne dépend pas du cheptel : chaque Master touche la même part de la valeur de tout le réseau, pour qu’il pousse le réseau entier.</p></section>
  </div>`;
}

function tplReglages(G, x){
  const { esc } = x;
  return `<section class="card mz-reg"><h3>Réglages de la rémunération <small class="mu">pour tous les Masters</small></h3>
    <div class="mz-reg-g"><div>
      <table><thead><tr><th>Critère</th><th>Poids</th><th>Paliers : mesure atteinte → part du poids</th></tr></thead>
      <tbody>${G.criteres.map(c => `<tr><td><b>${esc(c.nom)}</b></td><td><input class="mz-n" value="${esc(String(c.poids))}" inputmode="decimal" ${x.I(c.poserPoids)}> %</td>
        <td><div class="mz-pls">${c.paliers.map(p => `<span class="mz-pl">≥ <input class="mz-n" value="${esc(p.seuil)}" inputmode="decimal" ${x.I(p.poserSeuil)}>${esc(c.unite)} → <input class="mz-n" value="${esc(String(p.part))}" inputmode="decimal" ${x.I(p.poserPart)}> %${p.retirer ? `<button class="vx-lien ko" ${x.A(p.retirer)} aria-label="Retirer le palier">×</button>` : ''}</span>`).join('')}
          <span class="mu">sous ${esc(c.dernier)}${esc(c.unite)} → 0 %</span>${c.ajouter ? `<button class="vx-lien" ${x.A(c.ajouter)}>+ palier</button>` : ''}</div></td></tr>`).join('')}
      <tr class="mz-somme"><td>Total des poids</td><td class="${G.sommeOk ? 'ok' : 'ko'}"><b>${G.somme} %</b></td><td class="mu">${G.sommeOk ? '' : 'Les poids doivent faire 100 %.'}</td></tr></tbody></table>
      <p class="mu mz-pied">Le premier palier atteint donne sa part ; sous le dernier, rien. Un critère à un seul palier est en tout ou rien. Google : la note de la fiche (sur 5) ; les autres en %.</p>
    </div><div class="mz-champs">
      <label>Taux de la redevance <small>% du CA HT du mois</small><input class="mz-n" value="${esc(G.taux)}" inputmode="decimal" ${x.I(G.poserTaux)}></label>
      <label>Une tâche est faite quand elle est<select ${x.C(G.poserFaite)}><option value="rendue"${G.tacheFaite === 'rendue' ? ' selected' : ''}>rendue (photo, note ou statut fait)</option><option value="controlee"${G.tacheFaite === 'controlee' ? ' selected' : ''}>rendue et notée 3/5 ou plus au contrôle</option></select></label>
      <label>Valeur d’un magasin <small>× CA HT annuel</small><input class="mz-n" value="${esc(G.multiple)}" inputmode="decimal" ${x.I(G.poserMultiple)}></label>
      <label>Prime de chaque Master <small>‰ de la valeur du réseau</small><input class="mz-n" value="${esc(G.prime)}" inputmode="decimal" ${x.I(G.poserPrime)}></label>
      <label>Prime versée<select ${x.C(G.poserVersee)}><option value="annee"${G.versee === 'annee' ? ' selected' : ''}>chaque année</option><option value="sortie"${G.versee === 'sortie' ? ' selected' : ''}>à la sortie du Master</option></select></label>
    </div></div>
    ${G.erreur ? `<p class="ko">${esc(G.erreur)}</p>` : ''}
    <div class="mz-boutons"><button class="vx-lien" ${x.A(G.defaut)}>Valeurs par défaut</button><button class="btn btn--ghost" ${x.A(G.annuler)}>Annuler</button><button class="btn btn--primary" ${x.A(G.enregistrer)}>${G.envoi ? 'Enregistrement…' : 'Enregistrer'}</button></div></section>`;
}
