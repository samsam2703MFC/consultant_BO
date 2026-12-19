/* Cockpit — le bloc « Les participants » et « Les sujets de la visio » de l'étape 2 (18/12/2026, maquette
 * docs/maquettes/visio-sujets, écran 1). Valeurs : suivi-visio.js (visioVals). x = { A, C, I, esc }. */

const sel = (x, esc, fn, opts) => `<select ${x.C(fn)} class="mko-sel">${opts.map(o => `<option value="${esc(o.v)}"${o.on ? ' selected' : ''}>${esc(o.nom)}</option>`).join('')}</select>`;

export function tplVisioPrep(V, x){
  const { esc } = x;
  if (!V) { return ''; }
  if (V.chargement) { return '<div class="sva-sect"><h3>Les participants</h3></div><div class="mko-mu" style="font-size:12px">Lecture des participants et des demandes du helpdesk…</div>'; }
  const parts = V.participants.map(p => `<tr><td>${esc(p.nom)}</td><td>${esc(p.roleNom)}</td>
      <td class="${p.sansAdresse ? 'ko' : ''}">${esc(p.sansAdresse ? 'adresse inconnue' : p.email)}</td><td class="mu">${esc(p.vient)}${p.envoye ? ' · lien envoyé' : ''}</td>
      <td class="n"><button ${x.A(p.retirer)} class="sva-x" title="retirer">✕</button></td></tr>`).join('');
  const A = V.ajout;
  const ajout = `<tr class="svv-ajout"><td><input class="mko-inp" placeholder="Nom" value="${esc(A.nom)}" ${x.I(A.setNom)}></td><td>${sel(x, esc, A.setRole, A.roles)}</td>
      <td><input class="mko-inp" type="email" placeholder="adresse@…" value="${esc(A.email)}" ${x.I(A.setEmail)}></td><td><button ${x.A(A.ajouter)} class="cx-btn">Ajouter</button></td><td></td></tr>`;
  // Les consultants du cockpit : en choisir un l'ajoute (rôle Consultant, son adresse).
  const K = V.ajoutCons;
  const ajoutCons = K && K.n ? `<tr class="svv-ajout svv-cons"><td>${sel(x, esc, K.choisir, K.options)}</td><td class="mu">Consultant</td><td class="mu">son adresse du cockpit</td><td></td><td></td></tr>` : '';
  const sujets = V.sujets.length ? V.sujets.map(s => `<tr class="clic${s.coche ? '' : ' svv-off'}" ${x.A(s.basculer)}><td><span class="sva-cb${s.coche ? ' on' : ''}"></span></td>
      <td class="mu">${esc(s.ref)}</td><td>${esc(s.domaine)}</td><td>${esc(s.titre)}${s.ajout ? '<small>ajouté pour la visio · une demande du helpdesk</small>' : ''}</td>
      <td class="${esc(s.statutCls)}">${esc(s.statut)}</td><td class="n">${esc(s.age)}</td></tr>`).join('')
    : '<tr><td colspan="6" class="mu">Aucune demande ouverte au helpdesk de ce magasin.</td></tr>';
  const F = V.sujetForm;
  const form = F ? `<div class="gc-form svv-sujet"><div class="f"><label>Le sujet</label>${sel(x, esc, F.setDomaine, F.domaines)}</div>
      <div class="f"><label>Le titre</label><input class="mko-inp" value="${esc(F.titre)}" ${x.I(F.setTitre)}></div>
      <div class="f svv-large"><label>La demande</label><textarea class="mko-inp" rows="2" ${x.I(F.setDescription)}>${esc(F.description)}</textarea></div>
      <div class="svv-act"><button ${x.A(F.envoyer)} class="cx-btn prim" ${F.busy ? 'disabled' : ''}>${F.busy ? 'Envoi…' : 'Créer la demande'}</button><button ${x.A(F.annuler)} class="cx-btn">Annuler</button></div></div>`
    : `<div class="svv-pied"><button ${x.A(V.ouvrirSujet)} class="mko-pied-btn">+ Ajouter un sujet</button><span class="mko-mu">comme une demande du franchisé, au nom du magasin</span></div>`;
  return `<div class="sva-sect"><h3>Les participants</h3><span class="mini">chacun reçoit le lien de la réunion à son adresse${V.odjParti ? ' · un nouveau le reçoit en enregistrant' : ''}</span></div>
    <div class="svv-tabw"><table class="mko-tab svv-tab"><thead><tr><th>Nom</th><th>Rôle</th><th>Courriel</th><th>Vient de</th><th></th></tr></thead><tbody>${parts}${ajout}${ajoutCons}</tbody></table></div>
    <div class="sva-sect"><h3>Les sujets de la visio</h3><span class="mini">les demandes du helpdesk${V.court ? ' de ' + esc(V.court) : ''} ; cochées, elles sont sur la page de la réunion</span></div>
    ${V.erreur ? `<div class="ko" style="font-size:12px;margin:4px 0">${esc(V.erreur)}</div>` : ''}
    <div class="svv-tabw"><table class="mko-tab svv-tab"><thead><tr><th></th><th>Réf.</th><th>Domaine</th><th>Demande</th><th>Statut</th><th class="n">Âge</th></tr></thead><tbody>${sujets}</tbody></table></div>
    ${form}${V.note ? `<div class="ko" style="font-size:12px;margin-top:6px">${esc(V.note)}</div>` : ''}`;
}
