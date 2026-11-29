// Troop — le back office (29/11/2026, Sam : « un vrai back office avec qui a accès à quoi, tous les postes et fonctions,
// complet et super paramétrable, avec les humeurs, les danses… »). Une page, ses sections, l'API api/admin.php (le PDG,
// connecté pour de vrai). Chaque changement s'enregistre tout de suite. Chaque poste a sa page et ses onglets
// (#poste:<id>/<onglet>, une entrée par poste dans le rail).
(function () {
  'use strict';
  const $ = s => document.querySelector(s);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const euros = v => (v === null || v === undefined || v === '') ? '—' : new Intl.NumberFormat('fr-BE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(+v) + ' €';
  const quand = d => d ? new Date(String(d).replace(' ', 'T')).toLocaleString('fr-BE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : 'jamais';
  const PACKS = [['D01-tres-tot', 'Très tôt'], ['D02-tot', 'Tôt'], ['D03-midi', 'Midi'], ['D04-apres-midi', 'Après-midi'], ['D05-soir', 'Soir'], ['D06-nuit', 'Nuit']];
  let S = null, [section, onglet = 'resume'] = decodeURIComponent((location.hash || '#acces').slice(1)).split('/');

  function toast(t) { const e = $('#toast'); e.textContent = t; e.classList.add('on'); clearTimeout(toast.t); toast.t = setTimeout(() => e.classList.remove('on'), 2600); }

  async function api(corps) {
    const o = corps ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1' }, body: JSON.stringify(corps) } : { headers: { Accept: 'application/json' } };
    const r = await fetch('../api/admin.php', o);
    const j = await r.json().catch(() => ({}));
    if (r.status === 401) { connexion(); throw new Error('connexion'); }
    if (r.status === 403) { $('#corps').innerHTML = '<div class="alerte">Le back office est réservé au siège (profil PDG).</div>'; throw new Error('refusé'); }
    if (!r.ok) throw new Error(j.erreur || 'HTTP ' + r.status);
    return j;
  }
  async function enregistrer(corps, msg) {
    try { S = await api(corps); toast(msg || 'Enregistré.'); rendre(); return true; }
    catch (e) { if (e.message !== 'connexion') toast(e.message); return false; }
  }

  // --- la connexion : compte du siège dans l'ERP (ou le mot de passe du siège du cockpit)
  function connexion() {
    $('#menu').hidden = true;
    $('#corps').innerHTML = `<div class="carte connexion"><h1>Back office de Troop</h1><p class="aide">Connecte-toi avec ton compte du siège dans l'ERP (téléphone et mot de passe de l'ERP).</p>
      <form id="cx"><div class="ligne"><label class="champ">Téléphone<input type="tel" id="cx-tel" autocomplete="username" placeholder="+32 470 00 00 00" required></label>
      <label class="champ">Mot de passe<input type="password" id="cx-mdp" autocomplete="current-password" required></label>
      <button class="btn fonce" type="submit">Se connecter</button><span id="cx-err" style="color:var(--alerte);font-size:13px"></span></div></form></div>`;
    $('#cx').onsubmit = async e => {
      e.preventDefault();
      const r = await fetch('../api/connexion.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1' },
        body: JSON.stringify({ realm: 'admin', telephone: $('#cx-tel').value, mot_de_passe: $('#cx-mdp').value }) });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) { $('#cx-err').textContent = j.erreur || 'Connexion refusée.'; return; }
      $('#menu').hidden = false; charger();
    };
  }

  // --- les sections
  const SECTIONS = {
    acces() {
      const a = S.acces, f = a.fonctions, pr = a.profils;
      const ligne = x => `<tr><td><b>${esc(x.nom)}</b>${x.sensible ? ' <span class="etiq rouge">sensible</span>' : ''}<small>${esc(x.description)}</small></td>
        <td class="c"><input type="checkbox" checked disabled title="Le PDG a tout"></td>
        ${['consultant', 'franchise'].map(p => `<td class="c"><input type="checkbox" data-pf="${p}" data-f="${x.id}" ${pr[p].fonctions.includes(x.id) ? 'checked' : ''}></td>`).join('')}</tr>`;
      return `<h1>Accès</h1><p class="aide">Qui peut faire quoi avec Troop. Le PDG a toujours tout. Chaque personne a un profil ; au profil s'ajoutent ou se retirent des fonctions, personne par personne (section Personnes).</p>
        <div class="carte"><div class="ligne"><label class="interrupteur"><input type="checkbox" id="ouvert" ${a.ouvert ? 'checked' : ''}><b>Ouvrir Troop aux consultants et aux franchisés</b></label></div>
        <p class="aide" style="margin:8px 0 0">${a.ouvert ? 'Ouvert : chacun se connecte avec ses identifiants de l\'ERP (consultant, franchisé, siège). Sans connexion, Troop ne répond à personne.'
          : 'Fermé : Troop ne répond qu\'au siège, comme avant. Ouvrir exige la connexion de tous, toi compris (compte du siège dans l\'ERP).'}</p></div>
        <div class="carte"><h2>Les PDG (accès complet)</h2><p class="aide">Les téléphones des comptes du siège qui ont tout. Ton téléphone doit y rester.</p>
        <div class="ligne"><input type="text" id="pdg-tel" style="flex:1" value="${esc(a.pdg_telephones.join(', '))}" placeholder="+32470…, +32…"><button class="btn" id="pdg-ok">Enregistrer</button></div></div>
        <div class="carte defile"><h2>Fonctions par profil</h2><p class="aide">Cocher ouvre la fonction à tout le profil. Les fonctions « sensibles » touchent aux affaires du siège.</p>
        <table class="grille"><thead><tr><th>Fonction</th><th class="c">PDG</th><th class="c">Consultant</th><th class="c">Franchisé</th></tr></thead><tbody>${f.map(ligne).join('')}</tbody>
        <tfoot><tr><td><b>Budget par jour et par personne</b><small>0 € : Troop ne lui répond pas (pas encore ouvert)</small></td><td class="c"><small>section Budget</small></td>
        ${['consultant', 'franchise'].map(p => `<td class="c"><input type="number" min="0" max="1000" step="0.1" data-budget="${p}" value="${esc(pr[p].budget)}"> €</td>`).join('')}</tr></tfoot></table></div>`;
    },
    personnes() {
      const l = S.acces.personnes;
      const ligne = p => `<tr><td><b>${esc(p.nom)}</b><small>${esc(p.telephone)}${p.note ? ' · ' + esc(p.note) : ''}</small></td>
        <td><span class="etiq ${p.profil === 'pdg' ? 'pdg' : ''}">${esc(S.acces.noms_profils[p.profil] || p.profil)}</span></td>
        <td>${p.magasins.length ? esc(p.magasins.slice(0, 3).map(m => m.nom).join(', ')) + (p.magasins.length > 3 ? ` +${p.magasins.length - 3}` : '') : '<small>—</small>'}</td>
        <td><small>${p.fonctions.length} fonction(s)${p.plus.length ? ' · +' + p.plus.length : ''}${p.moins.length ? ' · −' + p.moins.length : ''}</small></td>
        <td>${p.profil === 'pdg' ? '<small>budget du PDG</small>' : euros(p.depense) + ' <small>sur ' + euros(p.budget_effectif) + (p.budget === null ? ' (profil)' : '') + '</small>'}</td>
        <td>${p.actif ? '<span class="etiq vert">actif</span>' : '<span class="etiq rouge">suspendu</span>'}<small>${quand(p.derniere)}</small></td>
        <td><button class="btn petit" data-edit="${p.id}">Modifier</button></td></tr>`;
      return `<h1>Personnes</h1><p class="aide">Elles apparaissent ici à leur première connexion (identifiants de l'ERP) ; tu peux aussi les ajouter d'avance. Leurs magasins viennent de l'ERP ; tu peux les restreindre.</p>
        <div class="ligne" style="margin-bottom:12px"><button class="btn fonce" data-edit="0">Ajouter une personne</button></div>
        <div class="carte defile">${l.length ? `<table class="grille"><thead><tr><th>Nom</th><th>Profil</th><th>Magasins</th><th>Fonctions</th><th>Dépensé aujourd'hui</th><th>État · dernière connexion</th><th></th></tr></thead><tbody>${l.map(ligne).join('')}</tbody></table>`
          : '<p class="vide">Personne pour le moment.</p>'}</div>`;
    },
    budget() {
      const b = S.acces.budget;
      return `<h1>Budget</h1><p class="aide">En euros par jour (comptés 1 € = 1 $ par prudence). Au plafond, Troop se tait jusqu'à minuit pour la personne concernée.</p>
        <div class="tuiles" style="margin-bottom:14px">
          <div class="tuile"><small class="aide">Le PDG aujourd'hui</small><div class="chiffre">${euros(b.depense_pdg)} <small>sur ${euros(b.pdg)}</small></div></div>
          <div class="tuile"><small class="aide">Consultants et franchisés</small><div class="chiffre">${euros(b.depense_reseau)} <small>sur ${euros(b.reseau)}</small></div></div></div>
        <div class="carte"><div class="ligne">
          <label class="champ">Plafond du PDG (€/jour, 0 = sans limite)<input type="number" min="0" step="0.5" id="b-pdg" value="${esc(b.pdg)}"></label>
          <label class="champ">Analyse complète et audit (€ par analyse)<input type="number" min="0" step="1" id="b-audit" value="${esc(b.audit)}"></label>
          <label class="champ">Tout le réseau ensemble (€/jour, 0 = fermé)<input type="number" min="0" step="0.5" id="b-reseau" value="${esc(b.reseau)}"></label>
          <button class="btn fonce" id="b-ok">Enregistrer</button></div>
          <p class="aide" style="margin:10px 0 0">Par personne : le budget de son profil (section Accès), ou le sien (section Personnes). Il faut les deux : le sien et celui du réseau.</p></div>`;
    },
    postes() {
      const attente = Object.values(S.formation || {}).reduce((n, f) => n + f.propositions.length, 0);
      return `<h1>Postes</h1><p class="aide">Les six métiers de Troop : quand une question est pour l'un d'eux, c'est lui qui répond et rend compte. Vide = le texte d'origine. Les mots-clés font deviner le poste dès la question.</p>
        <div class="carte"><div class="ligne"><b>Formation continue</b><span class="aide" style="margin:0">Chaque poste a sa fiche (mission, KPI, méthode, règles, vision…) et ce qu'il a appris. Troop propose une leçon quand tu le corriges ; « Former le poste » relit ses réponses et propose des améliorations. Rien ne change sans toi.</span></div>
          <div class="ligne"><label class="interrupteur"><input type="checkbox" id="f-auto" ${S.formation_auto ? 'checked' : ''}>Valider seules les leçons que Troop tire de tes corrections</label>
          <span class="esp"></span>${attente ? `<span class="etiq rouge">${attente} proposition(s) à valider</span>` : '<span class="etiq vert">rien à valider</span>'}</div></div>
        <div class="postes">${S.postes.map(p => { const f = (S.formation || {})[p.id] || { propositions: [], lecons: [], version: 0, questions: 0 }; return `<div class="carte poste" data-poste="${p.id}"><img src="../${esc(p.portrait)}" alt="">
          <div class="champs"><div class="cinq" title="Ses 5 humeurs">${[1, 2, 3, 4, 5].map(n => `<img src="../metiers/trooper_M04-direction_${esc(p.code)}_${esc(p.id)}_H${n}-${esc(S.humeurs.slugs[n])}.svg" alt="H${n} ${esc(S.humeurs.bilans[n])}" title="H${n} · ${esc(S.humeurs.bilans[n])} : ${esc((f.fiche || {})['humeur_' + n] || '')}" loading="lazy">`).join('')}</div>
          <div class="ligne"><input type="text" data-k="nom" value="${esc(p.nom)}" placeholder="${esc(p.defaut.nom)}" style="flex:1;font-weight:600">
            <label class="interrupteur"><input type="checkbox" data-k="actif" ${p.actif ? 'checked' : ''}></label></div>
          <label>Prend les questions sur<textarea data-k="prend" placeholder="${esc(p.defaut.prend)}">${esc(p.prend === p.defaut.prend ? '' : p.prend)}</textarea></label>
          <label>Lit<textarea data-k="lit" placeholder="${esc(p.defaut.lit)}">${esc(p.lit === p.defaut.lit ? '' : p.lit)}</textarea></label>
          <label>Rend compte de<textarea data-k="compte" placeholder="${esc(p.defaut.compte)}">${esc(p.compte === p.defaut.compte ? '' : p.compte)}</textarea></label>
          <label>Son échelle (très content → pas content du tout)<textarea data-k="echelle" placeholder="${esc(p.defaut.echelle)}">${esc(p.echelle === p.defaut.echelle ? '' : p.echelle)}</textarea></label>
          <label>Mots-clés en plus (séparés par des virgules)<input type="text" data-k="mots" value="${esc(p.mots)}" placeholder="ex. inventaire, stock"></label>
          <div class="ligne"><small class="aide" style="margin:0">v${f.version} · ${f.lecons.length} leçon(s) · ${f.questions} réponse(s)</small><span class="esp"></span>
            <button class="btn petit ${f.propositions.length ? 'fonce' : ''}" data-aller="poste:${p.id}/${f.propositions.length ? 'formation' : 'resume'}">Sa page${f.propositions.length ? ` (${f.propositions.length} à valider)` : ''} ›</button>
            <button class="btn petit" data-poste-ok="${p.id}">Enregistrer</button></div></div></div>`; }).join('')}</div>`;
    },
    humeurs() {
      const h = S.humeurs, p = S.parametres;
      const curseur = (k, nom) => `<div class="curseur"><span>${nom}</span><input type="range" min="0" max="100" data-par="${k}" value="${esc(p[k] ?? 50)}"><b data-val="${k}">${esc(p[k] ?? 50)}</b></div>`;
      return `<h1>Humeurs</h1><p class="aide">Le bilan d'un poste, de très content (H1) à pas content du tout (H5) : leurs noms à l'écran, et le caractère de Troop.</p>
        <div class="carte"><h2>Les cinq bilans</h2><div class="humeurs">${[1, 2, 3, 4, 5].map(n => `<div class="humeur"><img src="../metiers/trooper_M04-direction_MET-21_assistant-direction_H${n}-${h.slugs[n]}.svg" alt="">
          <small class="aide">H${n}</small><input type="text" data-bilan="${n}" value="${esc(h.bilans[n])}"></div>`).join('')}</div>
          <div class="ligne" style="margin-top:12px"><label class="interrupteur"><input type="checkbox" id="crier" ${h.crier ? 'checked' : ''}>Troop crie quand quelque chose ne va pas</label><span class="esp"></span><button class="btn" id="h-ok">Enregistrer</button></div></div>
        <div class="carte"><h2>Caractère</h2><p class="aide">Les curseurs de sa table (une nouvelle version à chaque changement ; les conversations en cours l'apprennent).</p>
          ${curseur('humour', 'Humour')}${curseur('franchise', 'Franchise')}${curseur('concision', 'Concision')}${curseur('autonomie', 'Autonomie')}</div>
        <div class="carte"><div class="ligne"><h2 style="margin:0">Les seuils de chaque poste</h2><span class="esp"></span><button class="btn petit fonce" id="jauges-mesurer">Mesurer tous les postes</button></div>
          <p class="aide" style="margin:4px 0 8px">Seuil bas, seuil haut, l'écart divisé par 5 : la tranche où tombe son indicateur donne son humeur. Se règle sur la page du poste (onglet Ses 5 humeurs).</p>
          <div class="defile"><table class="grille"><thead><tr><th>Poste</th><th>Indicateur</th><th>Sens</th><th class="c">Seuil bas</th><th class="c">Seuil haut</th><th class="c">Une tranche</th>${[1, 2, 3, 4, 5].map(n => `<th class="c">H${n}</th>`).join('')}<th>Maintenant</th></tr></thead><tbody>
          ${S.postes.map(p => { const g = (S.jauges || {})[p.id] || {}, j = g.jauge, tr = j ? J.tranches(j) : null, u = j && j.unite ? ' ' + j.unite : '';
            return `<tr><td><button class="btn petit" data-aller="poste:${p.id}/humeurs">${esc(p.nom)} ›</button></td>${j ? `<td>${esc(j.indicateur)}<small>${esc(S.jauge_sources[j.source] || j.source)}${j.chemin ? ' · ' + esc(j.chemin) : ''}</small></td>
              <td><small>${j.sens === 'bas' ? 'plus bas = mieux' : 'plus haut = mieux'}</small></td><td class="c">${J.nb(j.bas)}${esc(u)}</td><td class="c">${J.nb(j.haut)}${esc(u)}</td><td class="c">${J.nb((j.haut - j.bas) / 5)}${esc(u)}</td>
              ${[1, 2, 3, 4, 5].map(n => `<td class="c ${g.mesure && g.mesure.humeur === n ? 'cellule-on' : ''}"><small style="display:inline">${J.texte(tr[n], '', j.sens)}</small></td>`).join('')}`
              : `<td colspan="10"><small>pas de jauge : il juge sur sa fiche</small></td>`}<td>${J.mesure(p.id)}</td></tr>`; }).join('')}</tbody></table></div></div>`;
    },
    danses() {
      const d = S.danse, h = new Date().getHours();
      const p = (h >= 5 && h < 7 ? PACKS[0] : h < 11 && h >= 7 ? PACKS[1] : h >= 11 && h < 14 ? PACKS[2] : h >= 14 && h < 18 ? PACKS[3] : h >= 18 && h < 22 ? PACKS[4] : PACKS[5]);
      S.pack = S.pack || p[0];
      return `<h1>Danses</h1><p class="aide">Au-delà du seuil de l'objectif du jour du réseau, Troop danse en plein écran, puis revient.</p>
        <div class="carte"><div class="ligne"><label class="interrupteur"><input type="checkbox" id="d-actif" ${d.actif ? 'checked' : ''}><b>Troop danse</b></label>
          <label class="interrupteur"><input type="checkbox" id="d-ouv" ${d.ouverture ? 'checked' : ''}>à l'ouverture</label>
          <label class="interrupteur"><input type="checkbox" id="d-salut" ${d.salut ? 'checked' : ''}>quand on le salue</label></div>
          <div class="ligne"><label class="champ">Seuil (% de l'objectif)<input type="number" id="d-seuil" min="50" max="300" value="${d.seuil}"></label>
          <label class="champ">Durée (secondes)<input type="number" id="d-duree" min="2" max="30" value="${d.duree}"></label>
          <label class="champ large">Texte sous le chiffre<input type="text" id="d-texte" value="${esc(d.texte)}" maxlength="60"></label>
          <button class="btn fonce" id="d-ok">Enregistrer</button></div></div>
        <div class="carte"><div class="ligne" style="margin-bottom:10px"><h2 style="margin:0">Les danses permises</h2><span class="esp"></span>
          <select id="d-pack">${PACKS.map(([k, n]) => `<option value="${k}" ${k === S.pack ? 'selected' : ''}>${n}</option>`).join('')}</select></div>
          <p class="aide">Clique une danse pour la permettre ou non. Le moment de la journée choisit le décor ; ici, un aperçu.</p>
          <div class="danses">${S.danses.map(x => { const [n, nom] = x.split('_'); return `<div class="danse ${d.danses.includes(x) ? '' : 'off'}" data-danse="${x}">
            <img src="../danses/trooper_${S.pack}_DNS-${n}_${nom}.svg" alt="" loading="lazy"><span><input type="checkbox" ${d.danses.includes(x) ? 'checked' : ''} tabindex="-1">${esc(nom)}</span></div>`; }).join('')}</div></div>`;
    },
    rapports() {
      return `<div class="ligne" style="margin-bottom:4px"><h1 style="margin:0">Rapports</h1><span class="esp"></span><button class="btn fonce" id="rap-tous">Faire tous les rapports maintenant</button></div><p class="aide">Chaque poste rend compte à son rythme : il lit les vraies données, suit sa fiche (KPI, méthode, ses 5 humeurs) et joint un graphique si c'est utile. Le rapport arrive dans l'onglet Questions de Troop, avec le portrait du poste à son humeur. Au-delà de 70 % de ton budget du jour, le rapport attend le créneau suivant.</p>
        ${M.matrice()}
        <div class="rapports-grille">${S.postes.filter(p => p.actif).map(p => { const n = M.ctrlsDe(p.id).length; return `<div class="carte" data-rap="${p.id}"><div class="ligne" style="align-items:flex-start"><img src="../${esc(p.portrait)}" alt="" style="width:56px">
          <div style="flex:1;min-width:240px"><div class="ligne"><b>${esc(p.nom)}</b><span class="esp"></span><button class="btn petit" data-aller="poste:${p.id}/rapport">Sa page ›</button></div>${M.rythme(p)}
            <details class="zone" style="margin-top:10px" ${n ? 'open' : ''}><summary class="aide">Contrôles automatiques (${n}) : une API, un oui / non, une notification ou un SMS</summary>${M.ctrls(p)}</details>
            <details class="zone"><summary class="aide">Le rapport du cockpit qu'il reprend : ses KPI (${S.rapports[p.id].blocs.length} bloc(s))</summary>${M.blocs(p)}</details>
            <details><summary class="aide">Les appels à l'API que génère son rapport (${(S.rapports[p.id].appels || []).length})</summary>${M.appels(p)}</details>
            <details class="zone"><summary class="aide">Ses points de contrôle (oui / non, magasin par magasin)${M.modifie(p.id, 'controles') ? ' <span class="etiq vert">modifié</span>' : ''}</summary>${M.points(p)}</details>
            <details class="zone"><summary class="aide">Son rapport : ce qu'il contient${M.modifie(p.id, 'rapport') ? ' <span class="etiq vert">modifié</span>' : ''}</summary>${M.modele(p)}</details>
            ${M.derniers(p, 3)}</div></div></div>`; }).join('')}</div>`;
    },
    activite() {
      const a = S.activite || [];
      return `<h1>Activité</h1><p class="aide">Les dernières questions des consultants et des franchisés.</p>
        <div class="carte defile">${a.length ? `<table class="grille"><thead><tr><th>Quand</th><th>Qui</th><th>Question</th><th>État</th></tr></thead><tbody>${a.map(q => `<tr><td>${quand(q.cree)}</td>
          <td>${esc(q.nom)} <small>${esc(S.acces.noms_profils[q.profil] || q.profil)}</small></td><td>${esc(String(q.texte).slice(0, 160))}</td><td><small>${esc(q.statut)}</small></td></tr>`).join('')}</tbody></table>`
          : '<p class="vide">Aucune question pour le moment.</p>'}</div>`;
    },
  };


  // --- les morceaux d'un poste, partagés par sa page et les vues d'ensemble (Postes, Rapports)
  const JOURS = ['', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
  const SOURCES = { pdg: 'toi', troop: 'Troop (ta correction)', revision: 'formation du poste' };
  const T = {
    ctrlLire: t => String(t || '').split('\n').map(l => l.trim()).filter(Boolean).map(l => { l = l.replace(/^[-•*]\s*/, ''); const i = l.lastIndexOf('→'); return i < 0 ? [l, ''] : [l.slice(0, i).trim(), l.slice(i + 1).trim()]; }),
    ctrlEcrire: rows => rows.filter(([q]) => q.trim()).map(([q, src]) => '- ' + q.trim() + (src.trim() ? ' → ' + src.trim() : '')).join('\n'),
    rapLire(t) {
      const o = { tete: [], lignes: [], graphique: [], notes: [] };
      String(t || '').split('\n').map(l => l.trim()).filter(Boolean).forEach(l => {
        const m = l.match(/^\d+[.)]\s*(.*)$/);
        if (m) { const i = m[1].indexOf(' : '); o.lignes.push(i > 0 && i < 60 ? [m[1].slice(0, i), m[1].slice(i + 3)] : ['', m[1]]); }
        else if (/^(pas de )?graphique/i.test(l)) o.graphique.push(l);
        else (o.lignes.length ? o.notes : o.tete).push(l);
      });
      return o;
    },
    rapEcrire: (tete, rows, graph, notes) => [tete.trim(), ...rows.filter(([a, b]) => (a + b).trim()).map(([a, b], i) => `${i + 1}. ${a.trim() ? a.trim() + ' : ' : ''}${b.trim()}`), graph.trim(), notes.trim()].filter(Boolean).join('\n'),
    lire: z => [...z.querySelectorAll('tbody tr')].map(tr => [...tr.querySelectorAll('[data-c]')].map(e => e.value)),
    ligneCtrl: (n, q, src) => `<tr><td class="n">${n}</td><td><textarea data-c rows="${Math.max(1, Math.ceil(String(q).length / 60))}" placeholder="La question, oui / non">${esc(q)}</textarea></td><td><textarea data-c rows="${Math.max(1, Math.ceil(String(src).length / 30))}" placeholder="/route ou onglet">${esc(src)}</textarea></td><td class="n"><button class="btn petit" data-ligne-moins title="Retirer">✕</button></td></tr>`,
    ligneSection: (n, t, c) => `<tr><td class="n">${n}</td><td><input type="text" data-c value="${esc(t)}" placeholder="(sans titre)"></td><td><textarea data-c rows="${Math.max(2, Math.ceil(String(c).length / 62))}">${esc(c)}</textarea></td><td class="n"><button class="btn petit" data-ligne-moins title="Retirer">✕</button></td></tr>`,
  };
  // --- les 5 humeurs par seuils (29/11/2026, Sam : « seuil haut, bas, et on divise par 5, pour avoir les 5 shades of humor
  // of the agent ») : les mêmes calculs que src/jauges.php (tr_jauge_humeur, tr_jauge_tranches), pour l'aperçu en direct.
  const J = {
    nb: v => new Intl.NumberFormat('fr-BE', { maximumFractionDigits: 2 }).format(+v),
    tranches(j) {
      const h = +j.haut, b = +j.bas, pas = (h - b) / 5, o = {};
      for (let n = 1; n <= 5; n++) o[n] = j.sens === 'bas' ? [n === 1 ? null : b + (n - 1) * pas, n === 5 ? null : b + n * pas] : [n === 5 ? null : h - n * pas, n === 1 ? null : h - (n - 1) * pas];
      return o;
    },
    // la borne commune à deux tranches va à la meilleure (comme tr_jauge_borne) : « ≥ 100 », « < 85 » ; plus bas = mieux, « ≤ 4 », « > 16 »
    texte(t, u, sens) { const [de, a] = t, s = u ? ' ' + u : ''; return de === null ? `${sens === 'bas' ? '≤' : '<'} ${J.nb(a)}${s}` : a === null ? `${sens === 'bas' ? '>' : '≥'} ${J.nb(de)}${s}` : `${J.nb(de)} – ${J.nb(a)}${s}`; },
    lire(z) { const o = {}; z.querySelectorAll('[data-j]').forEach(e => { o[e.dataset.j] = e.value; }); return o; },
    valide: j => j.haut !== '' && j.bas !== '' && !isNaN(+j.haut) && !isNaN(+j.bas) && +j.haut > +j.bas,
    // redessine les tranches sous les 5 portraits quand on change un seuil
    apercu(z) {
      const j = J.lire(z), ok = J.valide(j), tr = ok ? J.tranches(j) : null;
      document.querySelectorAll('[data-tranche]').forEach(e => { e.textContent = ok ? J.texte(tr[e.dataset.tranche], j.unite, j.sens) : '—'; });
      const pas = z.querySelector('[data-pas]'); if (pas) pas.textContent = ok ? `${J.nb((+j.haut - +j.bas) / 5)}${j.unite ? ' ' + j.unite : ''}` : 'seuil haut ≤ seuil bas';
      z.querySelectorAll('.jauge-route').forEach(e => { e.hidden = j.source === 'objectif'; });
    },
    mesure(id) {
      const g = (S.jauges || {})[id] || {}, m = g.mesure, u = g.jauge && g.jauge.unite ? ' ' + g.jauge.unite : '';
      if (!g.jauge) return '<span class="aide" style="margin:0">pas de jauge : il juge sur sa fiche</span>';
      if (!m) return '<span class="aide" style="margin:0">pas encore mesurée</span>';
      return m.humeur ? `<b>${J.nb(m.valeur)}${esc(u)}</b> → <b>H${m.humeur}</b> · ${esc(S.humeurs.bilans[m.humeur])} <small class="aide" style="display:inline">(${quand(m.le)})</small>`
        : `<span class="etiq rouge">mesure impossible</span> <small class="aide" style="display:inline">${esc(m.erreur)}</small>`;
    },
    form(p) {
      const g = (S.jauges || {})[p.id] || {}, j = g.jauge || { indicateur: '', source: 'objectif', chemin: '', liste: '', groupe: '', filtre: '', champ: '', agregat: 'somme', sens: 'haut', haut: '', bas: '', unite: '' };
      const opt = (o, v) => Object.entries(o).map(([k, n]) => `<option value="${k}" ${k === v ? 'selected' : ''}>${esc(n)}</option>`).join('');
      const differe = JSON.stringify(g.jauge) !== JSON.stringify(g.defaut);
      const inp = (k, ph, typ) => `<input type="${typ || 'text'}" ${typ === 'number' ? 'step="any"' : ''} data-j="${k}" value="${esc(j[k] ?? '')}" placeholder="${esc(ph || '')}">`;
      return `<div class="carte" data-jauge="${p.id}"><div class="ligne"><h2 style="margin:0">Ses seuils : bas, haut, l'écart divisé par 5</h2><span class="esp"></span><span>Maintenant : ${J.mesure(p.id)}</span></div>
        <p class="aide" style="margin:6px 0 10px">L'écart entre le seuil bas et le seuil haut se divise en 5 tranches égales : H1 (très content) au bon bout, H5 (pas content du tout) au mauvais ; au-delà des seuils, H1 ou H5. Quand la jauge mesure, c'est elle qui donne son humeur (réponses et rapports). Sans jauge, il juge sur sa fiche.${g.jauge ? '' : ' <b>Ce poste n\'a pas encore de jauge.</b>'}</p>
        <table class="grille edit-tab"><thead><tr><th>Indicateur</th><th style="width:220px">Lu où</th><th style="width:180px">Sens</th><th style="width:110px">Seuil bas</th><th style="width:110px">Seuil haut</th><th style="width:90px">Unité</th><th style="width:150px">Une tranche (÷ 5)</th></tr></thead>
          <tbody><tr><td>${inp('indicateur', 'ex. % de l\'objectif du jour du réseau')}</td><td><select data-j="source">${opt(S.jauge_sources, j.source)}</select></td>
            <td><select data-j="sens"><option value="haut" ${j.sens !== 'bas' ? 'selected' : ''}>plus haut = mieux</option><option value="bas" ${j.sens === 'bas' ? 'selected' : ''}>plus bas = mieux</option></select></td>
            <td>${inp('bas', '', 'number')}</td><td>${inp('haut', '', 'number')}</td><td>${inp('unite', '%')}</td><td data-pas></td></tr></tbody></table>
        <table class="grille edit-tab jauge-route" ${j.source === 'objectif' ? 'hidden' : ''} style="margin-top:8px"><thead><tr><th>Route (GET ; {hier}, {mois}, {mois_hier})</th><th style="width:140px">Liste des magasins</th><th style="width:130px">Champ du magasin</th><th style="width:150px">Filtre</th><th>Le chiffre (a.b ; liste : champ, ou #etat=a_noter)</th><th style="width:220px">Réseau =</th></tr></thead>
          <tbody><tr><td>${inp('chemin', '/controles/qualite?m={mois_hier}')}</td><td>${inp('liste', 'lignes')}</td><td>${inp('groupe', 'shop')}</td><td>${inp('filtre', 'date={hier}')}</td><td>${inp('champ', '#etat=a_noter')}</td>
            <td><select data-j="agregat">${opt(S.jauge_agregats, j.agregat)}</select></td></tr></tbody></table>
        <div class="ligne" style="margin-top:10px"><span class="esp"></span>${g.defaut && differe ? '<button class="btn petit" data-jauge-origine>Jauge d\'origine</button>' : ''}${g.jauge ? '<button class="btn petit" data-jauge-retirer>Retirer la jauge</button><button class="btn petit" data-jauge-mesurer>Mesurer maintenant</button>' : ''}
          <button class="btn fonce" data-jauge-ok>Enregistrer</button></div></div>`;
    },
  };
  const M = {
    // tous les postes d'un coup : les blocs du cockpit (lignes, avec leurs KPI) × les postes (colonnes)
    matrice() {
      const ps = S.postes.filter(p => p.actif), K = S.blocs_kpi || {};
      return `<div class="carte"><div class="ligne"><h2 style="margin:0">Les rapports du cockpit, poste par poste</h2><span class="esp"></span><button class="btn petit fonce" id="mx-ok">Enregistrer</button></div>
        <p class="aide" style="margin:4px 0 8px">Chaque ligne, un bloc du reporting du Cockpit CEO et les KPI qu'il donne ; chaque colonne, un poste. Coché : le poste le reprend dans son rapport.</p>
        <div class="defile"><table class="grille matrice"><thead><tr><th>Bloc du cockpit</th><th>Les KPI qu'il prend</th>${ps.map(p => `<th class="c"><button class="lien-poste" data-aller="poste:${p.id}/rapport" title="${esc(p.nom)}"><img src="../${esc(p.portrait)}" alt=""><span>${esc(p.nom)}</span></button></th>`).join('')}</tr></thead><tbody>
        ${Object.entries(S.blocs_cockpit).map(([k, n]) => `<tr><td><b>${esc(n)}</b><small>${esc((K[k] || [])[0] || '')}</small></td><td><small>${esc((K[k] || [])[1] || '')}</small></td>
          ${ps.map(p => `<td class="c"><input type="checkbox" data-mx="${p.id}" data-bloc="${k}" ${S.rapports[p.id].blocs.includes(k) ? 'checked' : ''}></td>`).join('')}</tr>`).join('')}</tbody>
        <tfoot><tr><td><b>Appels à l'API</b><small>par rapport (aperçu, lecture, contrôles, routes des sections)</small></td><td></td>${ps.map(p => `<td class="c"><b>${(S.rapports[p.id].appels || []).length}</b></td>`).join('')}</tr></tfoot></table></div></div>
        <div class="carte"><h2>Les appels à l'API de tous les postes</h2><div class="defile"><table class="grille"><thead><tr><th>Poste</th><th style="width:60px">Méthode</th><th>Route</th><th>Quand</th><th>Pourquoi</th></tr></thead><tbody>
        ${ps.map(p => (S.rapports[p.id].appels || []).map((x, i) => `<tr>${i ? '<td></td>' : `<td><b>${esc(p.nom)}</b></td>`}<td><span class="etiq ${x.methode === 'POST' ? 'rouge' : ''}">${esc(x.methode)}</span></td>
          <td><code>${esc(x.route)}</code>${x.corps ? `<br><code class="corps-api">${esc(x.corps)}</code>` : ''}</td><td><small>${esc(x.quand)}</small></td><td><small>${esc(x.pourquoi)}</small></td></tr>`).join('')).join('')}</tbody></table></div></div>`;
    },
    fo: id => (S.formation || {})[id] || { propositions: [], lecons: [], version: 0, questions: 0, fiche: {}, defaut: {}, historique: [] },
    ctrlsDe: id => (S.controles || []).filter(x => x.poste === id),
    modifie: (id, k) => { const f = M.fo(id); return (f.fiche[k] || '') !== ((f.defaut || {})[k] || ''); },
    humeur: (p, n) => `../metiers/trooper_M04-direction_${esc(p.code)}_${esc(p.id)}_H${n}-${esc(S.humeurs.slugs[n])}.svg`,
    // ce qu'il prend, lit, rend ; son échelle ; ses mots-clés (data-poste + data-poste-ok)
    champs(p) {
      const t = (k, nom) => `<label>${nom}<textarea data-k="${k}" placeholder="${esc(p.defaut[k])}">${esc(p[k] === p.defaut[k] ? '' : p[k])}</textarea></label>`;
      return `<div class="ligne"><input type="text" data-k="nom" value="${esc(p.nom)}" placeholder="${esc(p.defaut.nom)}" style="flex:1;font-weight:600">
          <label class="interrupteur"><input type="checkbox" data-k="actif" ${p.actif ? 'checked' : ''}>actif</label></div>
        ${t('prend', 'Prend les questions sur')}${t('lit', 'Lit')}${t('compte', 'Rend compte de')}${t('echelle', 'Son échelle (très content → pas content du tout)')}
        <label>Mots-clés en plus (séparés par des virgules)<input type="text" data-k="mots" value="${esc(p.mots)}" placeholder="ex. inventaire, stock"></label>`;
    },
    rythme(p, sansBouton) {
      const r = S.rapports[p.id];
      const jour = r.frequence === 'semaine' ? `<select data-r="jour">${JOURS.slice(1).map((j, i) => `<option value="${i + 1}" ${r.jour === i + 1 ? 'selected' : ''}>${j}</option>`).join('')}</select>`
        : r.frequence === 'mois' ? `<select data-r="jour">${Array.from({ length: 28 }, (_, i) => `<option value="${i + 1}" ${r.jour === i + 1 ? 'selected' : ''}>le ${i + 1}</option>`).join('')}</select>` : '';
      return `<small class="aide" style="display:block;margin:2px 0 8px">${r.prochain ? 'Prochain : ' + quand(r.prochain) : 'Seulement à la demande'}${r.dernier ? ' · dernier lancé ' + quand(r.dernier) : ''}</small>
        <div class="ligne"><select data-r="frequence">${Object.entries(S.frequences).map(([k, n]) => `<option value="${k}" ${k === r.frequence ? 'selected' : ''}>${n}</option>`).join('')}</select>
          ${jour}${r.frequence !== 'jamais' ? `<span class="aide" style="margin:0">à</span><input type="text" data-r="heure" value="${esc(r.heure)}" style="width:70px" maxlength="5">` : ''}
          <button class="btn petit" data-rap-ok="${p.id}">Enregistrer</button>${sansBouton ? '' : `<span class="esp"></span><button class="btn petit fonce" data-rap-go="${p.id}">Faire le rapport maintenant</button>`}</div>`;
    },
    ctrls(p) {
      const cs = M.ctrlsDe(p.id), act = (a, d) => esc(S.ctrl.actions[a]) + (a !== 'rien' ? ' (' + esc(S.ctrl.destinataires[d]) + ')' : '');
      const der = x => { if (!x.dernier) return '<small>jamais</small>'; const l = x.dernier.lignes, n = v => l.filter(k => k.oui === v).length;
        return `<small>${quand(x.dernier.le)}</small><br>✅ ${n(true)} · ❌ ${n(false)} · ❓ ${n(null)}`; };
      return `${cs.length ? `<div class="defile"><table class="grille"><thead><tr><th>Le point (oui / non)</th><th>Lu où</th><th>Règle</th><th>Quand</th><th>Si oui</th><th>Si non</th><th>Dernière vérification</th><th>État</th><th></th></tr></thead><tbody>
        ${cs.map(x => `<tr><td><b>${esc(x.question)}</b></td><td><small>${esc(x.source)} ${esc(x.chemin)}${x.liste ? ' · liste ' + esc(x.liste) : ''}${x.filtre ? ' · ' + esc(x.filtre) : ''}</small></td>
          <td><small>${esc(x.champ || '(la réponse)')} ${esc(x.operateur)} ${esc(x.valeur)}</small></td><td><small>${x.heure ? 'chaque jour à ' + esc(x.heure) : 'avec le rapport'}</small></td>
          <td><small>${act(x.si_oui_action, x.si_oui_dest)}</small></td><td><small>${act(x.si_non_action, x.si_non_dest)}</small></td><td>${der(x)}</td>
          <td>${x.actif ? '<span class="etiq vert">actif</span>' : '<span class="etiq">inactif</span>'}</td>
          <td class="actions"><button class="btn petit" data-ctrl-test="${x.id}">Tester</button><button class="btn petit" data-ctrl-edit="${x.id}">Modifier</button></td></tr>`).join('')}</tbody></table></div>`
        : '<p class="vide" style="padding:6px 0">Aucun contrôle automatique pour ce poste.</p>'}
        <div class="ligne" style="margin-top:6px"><span class="aide" style="margin:0">Sans Claude, sans coût. Tu peux aussi demander à Troop : « vérifie chaque jour à 18 h que… sinon SMS au franchisé » (il le crée inactif).</span><span class="esp"></span><button class="btn petit fonce" data-ctrl-new="${p.id}">Ajouter un contrôle</button></div>`;
    },
    // le rapport du cockpit qu'il reprend, en tableau : chaque bloc, ses KPI, son seuil, sa source (29/11/2026, Sam : « les
    // rapports du cockpit dans un tableau, les KPI qu'il prend et les demandes à l'API qu'il génère, pour tous les postes »)
    blocs(p) {
      const r = S.rapports[p.id], K = S.blocs_kpi || {};
      const ordre = [...r.blocs, ...Object.keys(S.blocs_cockpit).filter(k => !r.blocs.includes(k))];
      return `<div class="defile"><table class="grille edit-tab"><thead><tr><th class="n">Pris</th><th>Bloc du cockpit</th><th>Levier</th><th>Les KPI qu'il prend</th><th>Seuil</th><th>Source (lue par le cockpit)</th></tr></thead><tbody>
        ${ordre.map(k => { const pris = r.blocs.includes(k), d = K[k] || []; return `<tr class="${pris ? 'pris' : 'hors'}"><td class="n"><input type="checkbox" data-bloc="${k}" ${pris ? 'checked' : ''}></td>
          <td><b>${esc(S.blocs_cockpit[k])}</b></td><td><small>${esc(d[0] || '')}</small></td><td>${esc(d[1] || '')}</td><td><small>${esc(d[2] || '')}</small></td><td><small>${esc(d[3] || '')}</small></td></tr>`; }).join('')}</tbody></table></div>
        <div class="ligne" style="margin-top:6px"><span class="aide" style="margin:0">${r.blocs.length} bloc(s) pris. Calculés par le cockpit (un aperçu, jamais envoyé par e-mail) ; le poste les reprend en tableaux. Les seuils se règlent dans le cockpit (Paramètres → Catalogue des KPI).</span><span class="esp"></span><button class="btn petit fonce" data-blocs-ok="${p.id}">Enregistrer les blocs</button></div>`;
    },
    appels(p) {
      const a = S.rapports[p.id].appels || [];
      return a.length ? `<div class="defile"><table class="grille"><thead><tr><th style="width:60px">Méthode</th><th>Route</th><th>Quand</th><th>Pourquoi</th></tr></thead><tbody>
        ${a.map(x => `<tr><td><span class="etiq ${x.methode === 'POST' ? 'rouge' : ''}">${esc(x.methode)}</span></td><td><code>${esc(x.route)}</code>${x.corps ? `<br><code class="corps-api">${esc(x.corps)}</code>` : ''}</td>
          <td><small>${esc(x.quand)}</small></td><td><small>${esc(x.pourquoi)}</small></td></tr>`).join('')}</tbody></table></div>
        <p class="aide" style="margin:6px 0 0">Lecture seule (GET), sauf l'aperçu du rapport du cockpit. Les routes des sections sont lues par le sous-agent (${p.id === 'community-manager' ? 'social_lire' : 'cockpit_lire'}).</p>` : '<p class="vide">Aucun appel.</p>';
    },
    // les points de contrôle et le modèle du rapport, en tableaux (29/11/2026, Sam : « points de contrôle et rapport doivent
    // être en tableaux ») : lus depuis le texte de la fiche, réécrits dans le même format (« - question → source » ;
    // en-tête, « 1. Section : contenu », « Graphique : … ») — le serveur et le sous-agent ne changent pas.
    points(p) {
      const lignes = T.ctrlLire(M.fo(p.id).fiche.controles);
      return `<table class="grille edit-tab" data-tab="controles"><thead><tr><th class="n">#</th><th>Le point (oui / non)</th><th style="width:34%">Où le vérifier</th><th class="n"></th></tr></thead>
        <tbody>${(lignes.length ? lignes : [['', '']]).map(([q, src], i) => T.ligneCtrl(i + 1, q, src)).join('')}</tbody></table>
        <div class="ligne" style="margin-top:6px"><button class="btn petit" data-ligne-plus="controles">+ Un point</button><span class="aide" style="margin:0">Le rapport commence par eux : ✅ / ❌ / ❓ et les magasins en défaut.</span><span class="esp"></span><button class="btn petit fonce" data-controles-ok="${p.id}">Enregistrer les contrôles</button></div>`;
    },
    modele(p) {
      const o = T.rapLire(M.fo(p.id).fiche.rapport);
      return `<label class="champ large">En-tête<input type="text" data-rap-tete value="${esc(o.tete.join(' '))}" placeholder="Rapport de la semaine :"></label>
        <table class="grille edit-tab" data-tab="sections" style="margin-top:8px"><thead><tr><th class="n">#</th><th style="width:30%">Section</th><th>Ce qu'il y met, et où il le lit</th><th class="n"></th></tr></thead>
        <tbody>${(o.lignes.length ? o.lignes : [['', '']]).map(([t, c], i) => T.ligneSection(i + 1, t, c)).join('')}</tbody></table>
        <div class="ligne" style="margin-top:6px"><button class="btn petit" data-ligne-plus="sections">+ Une section</button></div>
        <label class="champ large" style="margin-top:8px">Son graphique<input type="text" data-rap-graph value="${esc(o.graphique.join(' '))}" placeholder="Graphique : barres du CA par magasin (realise) face à l'an passé (precedent)."></label>
        ${o.notes.length ? `<label class="champ large" style="margin-top:8px">Notes<textarea data-rap-notes style="min-height:50px">${esc(o.notes.join('\n'))}</textarea></label>` : ''}
        <div class="ligne" style="margin-top:6px"><span class="aide" style="margin:0">Le sous-agent suit ces sections dans l'ordre, chaque chiffre en tableau. La formation du poste peut aussi l'améliorer.</span><span class="esp"></span><button class="btn petit fonce" data-modele-ok="${p.id}">Enregistrer le modèle</button></div>`;
    },
    derniers(p, max) {
      const d = S.rapports[p.id].derniers.slice(0, max);
      return d.length ? `<table class="grille"><thead><tr><th style="width:110px">Quand</th><th style="width:80px">État</th><th>Ce qu'il dit</th></tr></thead><tbody>${d.map(q => `<tr><td>${quand(q.cree)}</td>
          <td>${q.statut === 'repondu' ? '<span class="etiq vert">prêt</span>' : q.statut === 'erreur' ? '<span class="etiq rouge">échec</span>' : '<span class="etiq">en cours</span>'}</td><td>${esc(String(q.parole || q.texte).slice(0, 260))}</td></tr>`).join('')}</tbody></table>
        <a class="aide" href="../?vue=questions" style="font-size:12.5px">Les lire dans Troop (onglet Questions) →</a>` : '<p class="vide" style="padding:6px 0">Aucun rapport encore.</p>';
    },
  };

  // --- la page d'un poste et ses onglets (29/11/2026, Sam : « pour les postes, une page par fonction, et les onglets pour
  // chaque fonction du poste »). Adresse : #poste:<id>/<onglet>.
  const ONGLETS = [['resume', 'Résumé'], ['fiche', 'Fiche'], ['humeurs', 'Ses 5 humeurs'], ['formation', 'Formation'], ['rapport', 'Rapport'], ['controles', 'Contrôles'], ['historique', 'Historique']];
  const ONGLET = {
    resume(p, f, r, cs) {
      const tuile = (t, v, s) => `<div class="tuile"><small class="aide">${t}</small><div class="chiffre">${v}${s ? ` <small>${s}</small>` : ''}</div></div>`;
      return `<div class="tuiles">${tuile('Fiche', 'v' + f.version, f.revise_le ? 'formé le ' + quand(f.revise_le) : '')}${tuile('Leçons', f.lecons.length, f.propositions.length ? f.propositions.length + ' à valider' : '')}
          ${tuile('Réponses de ce poste', f.questions)}${tuile('Prochain rapport', r.prochain ? quand(r.prochain) : 'à la demande', esc(S.frequences[r.frequence] || ''))}
          ${tuile('Contrôles automatiques', cs.filter(x => x.actif).length, cs.length + ' en tout')}
          <div class="tuile"><small class="aide">Humeur, par ses seuils</small><div class="chiffre" style="font-size:15px">${J.mesure(p.id)}</div></div></div>
        <div class="page-deux"><div class="carte poste role" data-poste="${p.id}"><h2>Son rôle</h2><div class="champs">${M.champs(p)}
          <div class="ligne"><span class="aide" style="margin:0">Vide = le texte d'origine. Les mots-clés font deviner le poste dès la question.</span><span class="esp"></span><button class="btn fonce" data-poste-ok="${p.id}">Enregistrer</button></div></div></div>
          <div class="carte"><h2>Ses 5 humeurs</h2><div class="cinq grand">${[1, 2, 3, 4, 5].map(n => `<button class="humeur-mini" data-onglet="humeurs" title="${esc(f.fiche['humeur_' + n] || '')}"><img src="${M.humeur(p, n)}" alt=""><small>H${n} · ${esc(S.humeurs.bilans[n])}</small></button>`).join('')}</div>
            <h2 style="margin-top:16px">Ses derniers rapports</h2>${M.derniers(p, 3)}</div></div>`;
    },
    fiche(p, f) {
      const C = S.fiche_champs;
      return `<p class="aide">Elle part dans le prompt dès qu'une question est pour ce poste. Les champs marqués « siège » ne sont jamais donnés aux consultants ni aux franchisés. Le rapport et ses points de contrôle sont dans l'onglet Rapport, les humeurs dans le leur.</p>
        <div class="fiche-grille">${Object.entries(C).filter(([k]) => !k.startsWith('humeur_') && k !== 'rapport' && k !== 'controles').map(([k, nom]) => { const mod = M.modifie(p.id, k); return `<div class="carte champ-fiche" data-champ="${k}">
          <div class="ligne"><b>${esc(nom)}</b>${S.fiche_partagee.includes(k) ? '' : ' <span class="etiq">siège</span>'}${mod ? ' <span class="etiq vert">modifié</span>' : ''}<span class="esp"></span>
          ${mod ? `<button class="btn petit" data-origine="${k}">Version d'origine</button>` : ''}<button class="btn petit" data-ficheok="${k}">Enregistrer</button></div>
          <textarea style="min-height:${Math.min(260, 60 + 18 * ((f.fiche[k] || '').split('\n').length))}px;margin-top:6px">${esc(f.fiche[k] || '')}</textarea></div>`; }).join('')}</div>`;
    },
    // les 5 humeurs en tableau (29/11/2026, Sam : « faire des tableaux, c'est plus compréhensible ») : une ligne par
    // humeur — son portrait, son nom, sa tranche (les seuils divisés par 5), ce qui l'y met ; celle de maintenant marquée
    humeurs(p, f) {
      const g = (S.jauges || {})[p.id] || {}, tr = g.jauge ? J.tranches(g.jauge) : null, now = g.mesure && g.mesure.humeur;
      return `${J.form(p)}
        <div class="carte"><h2>Ses 5 humeurs</h2><p class="aide" style="margin:2px 0 8px">La tranche vient de sa jauge ; le texte dit ce qui le met dans cette humeur quand il lit les faits. C'est ce portrait de lui qui s'affiche (Questions, rapports). Les noms des cinq bilans se règlent dans Troop → Humeurs.</p>
        <table class="grille edit-tab humeurs-tab"><thead><tr><th style="width:84px"></th><th style="width:170px">Humeur</th><th style="width:150px">Sa tranche</th><th>Ce qui le met dans cette humeur</th><th style="width:120px"></th></tr></thead><tbody>
        ${[1, 2, 3, 4, 5].map(n => { const k = 'humeur_' + n, mod = M.modifie(p.id, k), txt = f.fiche[k] || ''; return `<tr class="${now === n ? 'maintenant' : ''}" data-champ="${k}">
          <td><img src="${M.humeur(p, n)}" alt="" class="portrait-h"></td>
          <td><b>H${n} · ${esc(S.humeurs.bilans[n])}</b>${now === n ? `<br><span class="etiq vert">maintenant</span>` : ''}${mod ? '<br><span class="etiq">modifié</span>' : ''}</td>
          <td class="tranche" data-tranche="${n}">${tr ? J.texte(tr[n], g.jauge.unite, g.jauge.sens) : '—'}</td>
          <td><textarea rows="${Math.max(2, Math.ceil(txt.length / 90))}">${esc(txt)}</textarea></td>
          <td class="actions">${mod ? `<button class="btn petit" data-origine="${k}" title="Version d'origine">↺ origine</button>` : ''}<button class="btn petit" data-ficheok="${k}">Enregistrer</button></td></tr>`; }).join('')}</tbody></table></div>`;
    },
    formation(p, f) {
      const C = S.fiche_champs;
      return `${f.propositions.length ? `<div class="carte" style="box-shadow:0 0 0 2px var(--rubis)"><h2>À valider (${f.propositions.length})</h2>${f.propositions.map(x => `<div class="prop" data-prop="${x.id}">
          <small class="aide">${x.genre === 'fiche' ? 'Fiche · ' + esc(C[x.champ] || x.champ) : 'Leçon'} · proposée par ${esc(SOURCES[x.source] || x.source)} · ${quand(x.cree)}${x.raison ? ' · ' + esc(x.raison) : ''}</small>
          <textarea data-t style="min-height:${x.genre === 'fiche' ? 120 : 52}px;margin-top:4px">${esc(x.texte)}</textarea>
          <div class="ligne" style="margin-top:6px"><span class="esp"></span><button class="btn petit" data-refuser="${x.id}">Refuser</button><button class="btn petit fonce" data-valider="${x.id}">Valider</button></div></div>`).join('')}</div>` : ''}
        <div class="page-deux"><div class="carte"><div class="ligne"><h2 style="margin:0">Former le poste</h2><span class="esp"></span><button class="btn fonce" data-reviser>Former maintenant</button></div>
            <p class="aide" style="margin:6px 0 0">Troop relit la fiche, les leçons et les dernières réponses de ce poste, et propose des améliorations (un appel à Claude, sur ton budget du jour). Tu valides ce qui te va.${f.revise_le ? ' Dernière formation : ' + quand(f.revise_le) + '.' : ''}</p>
            <h2 style="margin-top:18px">Nouvelle leçon</h2><textarea id="l-txt" maxlength="600" style="min-height:70px" placeholder="ex. « Le CA se compare toujours au même jour de la semaine l'an passé. »"></textarea>
            <div class="ligne" style="margin-top:6px"><label class="interrupteur"><input type="checkbox" id="l-part"><small>partagée avec consultants et franchisés</small></label><span class="esp"></span><button class="btn" id="l-ok">Ajouter</button></div></div>
          <div class="carte"><h2>Ce qu'il a appris (${f.lecons.length})</h2><p class="aide">Une idée par leçon. Elles priment sur la fiche. « Partagée » : aussi quand il répond à un consultant ou un franchisé.</p>
            ${f.lecons.length ? f.lecons.map(x => `<div class="ligne lecon"><div style="flex:1">${esc(x.texte)}<small class="aide" style="display:block;margin:2px 0 0">${esc(SOURCES[x.source] || x.source)} · ${quand(x.maj)}</small></div>
              <label class="interrupteur" title="Partagée avec consultants et franchisés"><input type="checkbox" data-partage="${x.id}" ${+x.partage ? 'checked' : ''}><small>partagée</small></label><button class="btn petit" data-retirer="${x.id}">Retirer</button></div>`).join('') : '<p class="vide" style="padding:4px 0">Rien encore.</p>'}</div></div>`;
    },
    rapport(p) {
      return `<div class="carte" data-rap="${p.id}"><h2>Son rythme</h2>${M.rythme(p, true)}</div>
        <div class="carte zone"><h2>Le rapport du cockpit qu'il reprend : ses KPI</h2>${M.blocs(p)}</div>
        <div class="carte"><h2>Les appels à l'API que génère son rapport</h2>${M.appels(p)}</div>
        <div class="page-deux"><div class="carte zone"><h2>Ses points de contrôle${M.modifie(p.id, 'controles') ? ' <span class="etiq vert">modifié</span>' : ''}</h2>${M.points(p)}</div>
          <div class="carte zone"><h2>Son rapport : ce qu'il contient${M.modifie(p.id, 'rapport') ? ' <span class="etiq vert">modifié</span>' : ''}</h2>${M.modele(p)}</div></div>
        <div class="carte"><h2>Ses derniers rapports</h2>${M.derniers(p, 5)}</div>`;
    },
    controles(p) {
      return `<p class="aide">Une question oui / non, sa route GET (cockpit ou Social, magasin par magasin ou en liste), et si oui / si non : rien, une notification ou un SMS. Vérifiés à leur heure, et donnés au poste avec son rapport. Une même alerte part une fois par jour et par magasin.</p>
        <div class="carte">${M.ctrls(p)}</div>`;
    },
    historique(p, f) {
      const C = S.fiche_champs;
      return `<div class="carte">${f.historique.map(x => `<div class="rap-dernier"><small class="aide">#${x.id} · ${x.genre === 'fiche' ? esc(C[x.champ] || x.champ) : 'leçon'} · ${esc(x.statut)} · ${esc(SOURCES[x.source] || x.source)} · ${quand(x.maj)}</small>
        <div style="white-space:pre-wrap">${esc(String(x.texte).slice(0, 600))}</div>${x.genre === 'fiche' && x.statut === 'remplace' ? `<button class="btn petit" data-revenir="${x.id}">Revenir à cette version</button>` : ''}</div>`).join('') || '<p class="vide">Rien encore.</p>'}</div>`;
    },
  };
  function pagePoste(id) {
    const p = S.postes.find(x => x.id === id); if (!p) { section = 'postes'; return SECTIONS.postes(); }
    const f = M.fo(id), r = S.rapports[id], cs = M.ctrlsDe(id);
    if (!ONGLET[onglet]) onglet = 'resume';
    const pastille = { formation: f.propositions.length, controles: cs.length };
    return `<div class="poste-tete"><img src="../${esc(p.portrait)}" alt=""><div><h1 style="margin:0">${esc(p.nom)}</h1>
        <small class="aide">${esc(p.prend)}</small></div><span class="esp"></span>${p.actif ? '<span class="etiq vert">actif</span>' : '<span class="etiq">inactif</span>'}
        <button class="btn petit fonce" data-rap-go="${p.id}">Faire le rapport maintenant</button></div>
      <nav class="onglets" role="tablist">${ONGLETS.map(([k, n]) => `<button role="tab" data-onglet="${k}" aria-selected="${k === onglet}" class="${k === onglet ? 'on' : ''}">${n}${pastille[k] ? ` <span class="pastille">${pastille[k]}</span>` : ''}</button>`).join('')}</nav>
      <div class="onglet-corps">${ONGLET[onglet](p, f, r, cs)}</div>`;
  }
  const posteId = () => section.startsWith('poste:') ? section.slice(6) : '';
  function adresse() { history.replaceState(null, '', '#' + section + (posteId() ? '/' + onglet : '')); }
  function aller(s) { [section, onglet] = String(s).split('/'); onglet = onglet || 'resume'; adresse(); rendre(); window.scrollTo(0, 0); }

  // --- un contrôle automatique (29/11/2026, Sam : « certaines questions ont une API spécifique, avec un si oui et un si
  // non ; la réponse peut être une notification ou un SMS »)
  function ctrlTiroir(poste, id) {
    const x = id ? S.controles.find(c => c.id === id) : { poste, question: '', source: 'cockpit', chemin: '', champ: '', operateur: '>=', valeur: '', heure: '', actif: 0,
      si_oui_action: 'rien', si_oui_dest: 'pdg', si_oui_numero: '', si_oui_message: '', si_non_action: 'notification', si_non_dest: 'pdg', si_non_numero: '', si_non_message: '{question} Non pour {magasin} ({valeur}).' };
    const C = S.ctrl, opt = (o, v) => Object.entries(o).map(([k, n]) => `<option value="${k}" ${k === v ? 'selected' : ''}>${esc(n)}</option>`).join('');
    const cas = c => `<div class="carte"><h2>Si ${c}</h2><div class="ligne"><label class="champ">Action<select data-c="si_${c}_action">${opt(C.actions, x['si_' + c + '_action'])}</select></label>
      <label class="champ">À qui<select data-c="si_${c}_dest">${opt(C.destinataires, x['si_' + c + '_dest'])}</select></label>
      <label class="champ">Numéro (si « un numéro »)<input type="tel" data-c="si_${c}_numero" value="${esc(x['si_' + c + '_numero'])}" placeholder="+32…"></label></div>
      <label class="champ large" style="margin-top:8px">Message<input type="text" data-c="si_${c}_message" value="${esc(x['si_' + c + '_message'])}" maxlength="300" placeholder="{magasin}, {valeur}, {question}"></label></div>`;
    const d = document.createElement('div'); d.className = 'tiroir';
    d.innerHTML = `<div><div class="ligne" style="margin-bottom:12px"><h1 style="margin:0">${id ? 'Contrôle #' + id : 'Nouveau contrôle'}</h1><span class="esp"></span><button class="btn" data-fermer>Fermer</button></div>
      <div class="carte"><label class="champ large">La question (oui / non)<input type="text" data-c="question" value="${esc(x.question)}" maxlength="200" placeholder="Les tâches du jour de chaque magasin sont-elles faites ?"></label>
        <div class="ligne" style="margin-top:8px"><label class="champ">Source<select data-c="source">${opt(C.sources, x.source)}</select></label>
        <label class="champ large">Route (GET ; {shop} = chaque magasin ; {hier}, {mois}…)<input type="text" data-c="chemin" value="${esc(x.chemin)}" placeholder="/ventes/semaines?shop={shop}&vue=semaine&n=2"></label></div>
        <div class="ligne" style="margin-top:8px"><label class="champ">Liste (tous les magasins d'un coup)<input type="text" data-c="liste" value="${esc(x.liste || '')}" placeholder="magasins"></label>
          <label class="champ">Champ du magasin<input type="text" data-c="groupe" value="${esc(x.groupe || '')}" placeholder="nom"></label>
          <label class="champ large">Filtre<input type="text" data-c="filtre" value="${esc(x.filtre || '')}" placeholder="date={hier}"></label></div>
        <div class="ligne" style="margin-top:8px"><label class="champ large">Le chiffre à lire (a.b, dernier, # = combien ; liste : taux, ou #etat=a_noter)<input type="text" data-c="champ" value="${esc(x.champ)}" placeholder="semaines.dernier.tickets"></label>
        <label class="champ">Règle<select data-c="operateur">${opt(C.operateurs, x.operateur)}</select></label><label class="champ">Valeur<input type="text" data-c="valeur" value="${esc(x.valeur)}"></label></div>
        <div class="ligne" style="margin-top:8px"><label class="champ">Chaque jour à (vide = avec le rapport du poste)<input type="text" data-c="heure" value="${esc(x.heure)}" placeholder="18:00" maxlength="5"></label>
        <label class="interrupteur" style="margin-top:16px"><input type="checkbox" data-c="actif" ${x.actif ? 'checked' : ''}>actif</label></div></div>
      ${cas('oui')}${cas('non')}
      <div id="ctrl-test"></div>
      <div class="ligne">${id ? '<button class="btn" id="ctrl-suppr">Supprimer</button>' : ''}<span class="esp"></span>${id ? '<button class="btn" id="ctrl-essai">Tester (rien n\'est envoyé)</button>' : ''}<button class="btn fonce" id="ctrl-ok">Enregistrer</button></div>
      <p class="aide" style="margin-top:10px">Une même alerte part une fois par jour et par magasin. Les SMS partent sans confirmation à l'écran : c'est toi qui les règles ici.</p></div>`;
    document.body.appendChild(d);
    const lire = () => { const o = { op: 'controle', id: id || 0, poste }; d.querySelectorAll('[data-c]').forEach(e => { o[e.dataset.c] = e.type === 'checkbox' ? e.checked : e.value; }); return o; };
    d.addEventListener('click', async e => {
      if (e.target === d || e.target.closest('[data-fermer]')) { d.remove(); return; }
      if (e.target.id === 'ctrl-ok') { if (await enregistrer(lire(), 'Contrôle enregistré.')) { d.remove(); if (!id && S.controle_id) ctrlTiroir(poste, S.controle_id); } }
      if (e.target.id === 'ctrl-suppr' && confirm('Supprimer ce contrôle ?')) { if (await enregistrer({ op: 'controle_supprimer', id }, 'Contrôle supprimé.')) d.remove(); }
      if (e.target.id === 'ctrl-essai') { if (await enregistrer({ op: 'controle_tester', id }, 'Essai fait (rien n\'est envoyé).')) ctrlEssai(d.querySelector('#ctrl-test')); }
    });
  }
  function ctrlEssai(el) {
    const t = S.controle_test; if (!t || !el) return;
    el.innerHTML = `<div class="carte"><h2>Essai</h2><table class="grille"><tr><th>Magasin</th><th>Valeur lue</th><th>Réponse</th></tr>${t.lignes.map(l => `<tr><td>${esc(l.magasin)}</td><td>${esc(l.erreur || (l.valeur === null ? '—' : String(l.valeur)))}</td>
      <td>${l.oui === null ? '❓' : l.oui ? '✅ oui' : '❌ non'}</td></tr>`).join('')}</table></div>`;
  }

  // --- le tiroir d'une personne
  function tiroir(id) {
    const p = id ? S.acces.personnes.find(x => x.id === id) : { id: 0, nom: '', telephone: '', profil: 'franchise', magasins: [], plus: [], moins: [], budget: null, actif: 1, note: '' };
    const mags = new Map((S.magasins || []).map(m => [m.id, m.nom]));
    p.magasins.forEach(m => { if (!mags.has(m.id)) mags.set(m.id, m.nom); });
    const choisi = new Set(p.magasins.map(m => m.id));
    const etat = f => p.plus.includes(f) ? 'plus' : p.moins.includes(f) ? 'moins' : 'profil';
    const d = document.createElement('div'); d.className = 'tiroir';
    d.innerHTML = `<div><div class="ligne" style="margin-bottom:12px"><h1 style="margin:0">${id ? esc(p.nom) : 'Nouvelle personne'}</h1><span class="esp"></span><button class="btn" data-fermer>Fermer</button></div>
      <div class="carte"><div class="ligne"><label class="champ large">Nom<input type="text" id="t-nom" value="${esc(p.nom)}" maxlength="120"></label>
        <label class="champ">Téléphone (connexion à l'ERP)<input type="tel" id="t-tel" value="${esc(p.telephone)}" placeholder="+32470…"></label></div>
        <div class="ligne"><label class="champ">Profil<select id="t-profil">${Object.entries(S.acces.noms_profils).map(([k, n]) => `<option value="${k}" ${k === p.profil ? 'selected' : ''}>${n}</option>`).join('')}</select></label>
        <label class="champ">Budget €/jour (vide = celui du profil)<input type="number" min="0" step="0.1" id="t-budget" value="${p.budget ?? ''}"></label>
        <label class="interrupteur" style="margin-top:16px"><input type="checkbox" id="t-actif" ${p.actif ? 'checked' : ''}>actif</label></div>
        <label class="champ large" style="margin-top:10px">Note<input type="text" id="t-note" value="${esc(p.note || '')}" maxlength="500"></label></div>
      <div class="carte"><h2>Magasins</h2><p class="aide">Ceux qu'il peut demander à Troop. L'ERP limite déjà à ses droits ; ici, tu peux restreindre.</p>
        <div class="magasins">${[...mags].sort((a, b) => String(a[1]).localeCompare(b[1])).map(([i, n]) => `<label><input type="checkbox" data-mag="${i}" data-nom="${esc(n)}" ${choisi.has(i) ? 'checked' : ''}>${esc(n || '#' + i)}</label>`).join('') || '<small class="aide">Liste des magasins indisponible.</small>'}</div></div>
      <div class="carte"><h2>Fonctions</h2><p class="aide">« Profil » suit le profil ; « Oui » l'ouvre à lui seul ; « Non » la lui ferme.</p>
        <div class="fonctions">${S.acces.fonctions.map(f => `<div>${esc(f.nom)}${f.sensible ? ' <span class="etiq rouge">sensible</span>' : ''}<small>${esc(f.description)}</small></div>
          <div class="tri" data-fn="${f.id}">${['profil', 'plus', 'moins'].map(v => `<button type="button" data-v="${v}" class="${etat(f.id) === v ? 'on' : ''}">${{ profil: 'Profil', plus: 'Oui', moins: 'Non' }[v]}</button>`).join('')}</div>`).join('')}</div></div>
      <div class="ligne"><span class="esp"></span><button class="btn fonce" id="t-ok">Enregistrer</button></div></div>`;
    document.body.appendChild(d);
    d.addEventListener('click', e => {
      if (e.target === d || e.target.closest('[data-fermer]')) { d.remove(); return; }
      const b = e.target.closest('.tri button'); if (b) { b.parentNode.querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b)); }
    });
    d.querySelector('#t-ok').onclick = async () => {
      const fn = v => [...d.querySelectorAll('.tri')].filter(t => t.querySelector('.on')?.dataset.v === v).map(t => t.dataset.fn);
      const ok = await enregistrer({ op: 'personne', id: p.id, nom: d.querySelector('#t-nom').value, telephone: d.querySelector('#t-tel').value,
        profil: d.querySelector('#t-profil').value, budget: d.querySelector('#t-budget').value, actif: d.querySelector('#t-actif').checked, note: d.querySelector('#t-note').value,
        magasins: [...d.querySelectorAll('[data-mag]:checked')].map(x => ({ id: +x.dataset.mag, nom: x.dataset.nom })), plus: fn('plus'), moins: fn('moins') });
      if (ok) d.remove();
    };
  }

  // --- les gestes de chaque section
  function brancher() {
    const c = $('#corps'), pid = posteId();
    if (section === 'acces') {
      $('#ouvert').onchange = e => enregistrer({ op: 'ouverture', ouvert: e.target.checked }, e.target.checked ? 'Troop est ouvert : chacun se connecte avec l\'ERP.' : 'Troop est fermé : le siège seulement.');
      $('#pdg-ok').onclick = () => enregistrer({ op: 'pdg', telephones: $('#pdg-tel').value });
      const profils = () => { const o = {}; ['consultant', 'franchise'].forEach(p => { o[p] = { fonctions: [...c.querySelectorAll(`[data-pf="${p}"]:checked`)].map(x => x.dataset.f), budget: c.querySelector(`[data-budget="${p}"]`).value || '0' }; }); return o; };
      c.querySelectorAll('[data-pf], [data-budget]').forEach(x => { x.onchange = () => enregistrer({ op: 'profils', profils: profils() }); });
    }
    if (section === 'personnes') c.querySelectorAll('[data-edit]').forEach(b => { b.onclick = () => tiroir(+b.dataset.edit); });
    if (section === 'budget') $('#b-ok').onclick = () => enregistrer({ op: 'budget', pdg: $('#b-pdg').value, audit: $('#b-audit').value, reseau: $('#b-reseau').value });
    if (section === 'postes') $('#f-auto').onchange = e => enregistrer({ op: 'formation_auto', auto: e.target.checked }, e.target.checked ? 'Les leçons de tes corrections s\'appliquent tout de suite.' : 'Les leçons attendent ta validation.');
    if (section === 'postes' || pid) c.querySelectorAll('[data-poste-ok]').forEach(b => { b.onclick = () => {
      const el = c.querySelector(`[data-poste="${b.dataset.posteOk}"]`), o = { op: 'poste', id: b.dataset.posteOk };
      el.querySelectorAll('[data-k]').forEach(x => { o[x.dataset.k] = x.type === 'checkbox' ? x.checked : x.value; });
      enregistrer(o, 'Poste enregistré.');
    }; });
    if (section === 'humeurs') {
      $('#jauges-mesurer').onclick = e => { e.target.disabled = true; enregistrer({ op: 'jauge_mesurer', poste: 'tous' }, 'Tous les postes mesurés.'); };
      $('#h-ok').onclick = () => { const b = {}; c.querySelectorAll('[data-bilan]').forEach(x => { b[x.dataset.bilan] = x.value; }); enregistrer({ op: 'humeurs', bilans: b, crier: $('#crier').checked }); };
      c.querySelectorAll('[data-par]').forEach(x => {
        x.oninput = () => { c.querySelector(`[data-val="${x.dataset.par}"]`).textContent = x.value; };
        x.onchange = () => enregistrer({ op: 'parametre', cle: x.dataset.par, valeur: +x.value }, 'Caractère mis à jour.');
      });
    }
    if (section === 'rapports' || pid) {
      const lire = id => { const el = c.querySelector(`[data-rap="${id}"]`), o = { op: 'rapport_cfg', poste: id }; el.querySelectorAll('[data-r]').forEach(x => { o[x.dataset.r] = x.value; }); return o; };
      c.querySelectorAll('[data-r="frequence"]').forEach(x => { x.onchange = () => { const id = x.closest('[data-rap]').dataset.rap, o = lire(id); if (o.frequence === 'semaine' || o.frequence === 'mois') o.jour = 1; if (!o.heure) o.heure = '08:00'; enregistrer(o, 'Rythme enregistré.'); }; });
      c.querySelectorAll('[data-rap-ok]').forEach(b => { b.onclick = () => enregistrer(lire(b.dataset.rapOk), 'Rythme enregistré.'); });
      c.querySelectorAll('[data-ctrl-new]').forEach(b => { b.onclick = () => ctrlTiroir(b.dataset.ctrlNew, 0); });
      c.querySelectorAll('[data-ctrl-edit]').forEach(b => { b.onclick = () => { const x = S.controles.find(k => k.id === +b.dataset.ctrlEdit); ctrlTiroir(x.poste, x.id); }; });
      c.querySelectorAll('[data-ctrl-test]').forEach(b => { b.onclick = async () => { const x = S.controles.find(k => k.id === +b.dataset.ctrlTest);
        if (await enregistrer({ op: 'controle_tester', id: x.id }, 'Essai fait (rien n\'est envoyé).')) { ctrlTiroir(x.poste, x.id); ctrlEssai(document.querySelector('#ctrl-test')); } }; });
      c.querySelectorAll('[data-blocs-ok]').forEach(b => { b.onclick = () => enregistrer({ op: 'rapport_blocs', poste: b.dataset.blocsOk, blocs: [...b.closest('.zone').querySelectorAll('[data-bloc]:checked')].map(x => x.dataset.bloc) }, 'Blocs du cockpit enregistrés.'); });
      c.querySelectorAll('[data-controles-ok]').forEach(b => { b.onclick = () => enregistrer({ op: 'fiche', poste: b.dataset.controlesOk, champ: 'controles', texte: T.ctrlEcrire(T.lire(b.closest('.zone').querySelector('[data-tab="controles"]'))) }, 'Points de contrôle enregistrés (nouvelle version de la fiche).'); });
      c.querySelectorAll('[data-modele-ok]').forEach(b => { b.onclick = () => enregistrer({ op: 'fiche', poste: b.dataset.modeleOk, champ: 'rapport', texte: (z => T.rapEcrire(z.querySelector('[data-rap-tete]').value, T.lire(z.querySelector('[data-tab="sections"]')), z.querySelector('[data-rap-graph]').value, z.querySelector('[data-rap-notes]')?.value || ''))(b.closest('.zone')) }, 'Modèle de rapport enregistré (nouvelle version de la fiche).'); });
      const mx = $('#mx-ok');
      if (mx) mx.onclick = async () => {
        const par = {}; c.querySelectorAll('[data-mx]').forEach(x => { (par[x.dataset.mx] ||= []); if (x.checked) par[x.dataset.mx].push(x.dataset.bloc); });
        const meme = (a, b) => [...a].sort().join() === [...b].sort().join(), changes = Object.entries(par).filter(([id, b]) => !meme(b, S.rapports[id].blocs));
        if (!changes.length) { toast('Rien n\'a changé.'); return; }
        mx.disabled = true;
        for (const [id, b] of changes) { try { S = await api({ op: 'rapport_blocs', poste: id, blocs: b }); } catch (e) { toast(e.message); break; } }
        toast(changes.length + ' poste(s) enregistré(s).'); rendre();
      };
      const tous = $('#rap-tous');
      if (tous) tous.onclick = async e => { if (!confirm('Lancer maintenant un rapport pour chaque poste ? (un appel à Claude par poste, sur ton budget du jour)')) return; e.target.disabled = true;
        if (await enregistrer({ op: 'rapports_tous' }, 'Rapports lancés.')) { const r = S.rapports_tous || {}, ok = Object.values(r).filter(v => typeof v === 'number').length;
          toast(ok + ' rapport(s) lancé(s)' + (ok < Object.keys(r).length ? ' ; ' + Object.entries(r).filter(([, v]) => typeof v !== 'number').map(([k, v]) => k + ' : ' + v).join(' ; ') : '') + '. Ils arrivent dans Troop, onglet Questions.'); } else e.target.disabled = false; };
      c.querySelectorAll('[data-rap-go]').forEach(b => { b.onclick = async () => { b.disabled = true; if (await enregistrer({ op: 'rapport_lancer', poste: b.dataset.rapGo }, 'Rapport lancé : il arrive dans Troop d\'ici quelques minutes.')) return; b.disabled = false; }; });
    }
    if (section === 'danses') {
      const lire = () => ({ op: 'danse', actif: $('#d-actif').checked, ouverture: $('#d-ouv').checked, salut: $('#d-salut').checked, seuil: +$('#d-seuil').value,
        duree: +$('#d-duree').value, texte: $('#d-texte').value, danses: [...c.querySelectorAll('.danse:not(.off)')].map(x => x.dataset.danse) });
      $('#d-ok').onclick = () => enregistrer(lire());
      ['#d-actif', '#d-ouv', '#d-salut'].forEach(s => { $(s).onchange = () => enregistrer(lire()); });
      $('#d-pack').onchange = e => { S.pack = e.target.value; rendre(); };
      c.querySelectorAll('.danse').forEach(x => { x.onclick = () => { x.classList.toggle('off'); x.querySelector('input').checked = !x.classList.contains('off'); enregistrer(lire()); }; });
    }
  }

  // la fiche et la formation, sur la page du poste : un seul écouteur sur #corps (la page est redessinée à chaque changement)
  $('#corps').addEventListener('click', async e => {
    const a = e.target.closest('[data-aller]'); if (a) { aller(a.dataset.aller); return; }
    const plus = e.target.closest('[data-ligne-plus]'), moins = e.target.closest('[data-ligne-moins]');
    if (plus || moins) {
      const tb = plus ? plus.closest('.zone').querySelector(`[data-tab="${plus.dataset.lignePlus}"] tbody`) : moins.closest('tbody');
      if (plus) tb.insertAdjacentHTML('beforeend', plus.dataset.lignePlus === 'controles' ? T.ligneCtrl(0, '', '') : T.ligneSection(0, '', ''));
      else if (tb.rows.length > 1) moins.closest('tr').remove(); else tb.querySelectorAll('[data-c]').forEach(x => { x.value = ''; });
      [...tb.rows].forEach((tr, i) => { tr.cells[0].textContent = i + 1; });
      if (plus) tb.rows[tb.rows.length - 1].querySelector('[data-c]').focus();
      return;
    }
    const o = e.target.closest('[data-onglet]'); if (o && posteId()) { onglet = o.dataset.onglet; adresse(); rendre(); return; }
    const id = posteId(), b = e.target.closest('button'); if (!id || !b) return;
    const jz = b.closest('[data-jauge]');
    if (jz) {
      if ('jaugeOk' in b.dataset) enregistrer({ op: 'jauge', poste: id, ...J.lire(jz) }, 'Seuils enregistrés : l\'humeur du poste suit sa jauge.');
      else if ('jaugeMesurer' in b.dataset) { b.disabled = true; enregistrer({ op: 'jauge_mesurer', poste: id }, 'Mesuré.'); }
      else if ('jaugeRetirer' in b.dataset) { if (confirm('Retirer la jauge ? Le poste jugera sur sa fiche.')) enregistrer({ op: 'jauge', poste: id, retirer: true }, 'Jauge retirée.'); }
      else if ('jaugeOrigine' in b.dataset) enregistrer({ op: 'jauge_origine', poste: id }, 'Jauge d\'origine reprise.');
      return;
    }
    if (b.dataset.valider) enregistrer({ op: 'savoir_valider', id: +b.dataset.valider, texte: b.closest('[data-prop]').querySelector('[data-t]').value }, 'Validé : le poste l\'applique dès la prochaine question.');
    else if (b.dataset.refuser) enregistrer({ op: 'savoir_refuser', id: +b.dataset.refuser }, 'Refusé.');
    else if (b.dataset.retirer) enregistrer({ op: 'savoir_retirer', id: +b.dataset.retirer }, 'Leçon retirée.');
    else if (b.dataset.revenir) enregistrer({ op: 'savoir_revenir', id: +b.dataset.revenir }, 'Version reprise.');
    else if (b.dataset.origine) enregistrer({ op: 'fiche_origine', poste: id, champ: b.dataset.origine }, 'Version d\'origine reprise.');
    else if (b.dataset.ficheok) enregistrer({ op: 'fiche', poste: id, champ: b.dataset.ficheok, texte: b.closest('[data-champ]').querySelector('textarea').value }, 'Fiche enregistrée (nouvelle version).');
    else if (b.id === 'l-ok') enregistrer({ op: 'lecon', poste: id, texte: $('#l-txt').value, partage: $('#l-part').checked }, 'Leçon apprise.');
    else if ('reviser' in b.dataset) {
      b.disabled = true; b.textContent = 'Troop relit le poste… (30 s à 1 min)';
      if (await enregistrer({ op: 'reviser', poste: id }, 'Formation faite.')) toast(S.revision ? S.revision + ' proposition(s) à valider.' : 'Rien à améliorer pour le moment.');
      else { b.disabled = false; b.textContent = 'Former maintenant'; }
    }
  });
  $('#corps').addEventListener('input', e => { const z = e.target.closest('[data-jauge]'); if (z) J.apercu(z); });
  $('#corps').addEventListener('change', e => { const z = e.target.closest('[data-jauge]'); if (z) J.apercu(z); });
  $('#corps').addEventListener('change', e => { const x = e.target.closest('[data-partage]'); if (x && posteId()) enregistrer({ op: 'savoir_partage', id: +x.dataset.partage, partage: x.checked }, x.checked ? 'Partagée.' : 'Gardée au siège.'); });

  function rendre() {
    const att = id => M.fo(id).propositions.length, tout = S.postes.reduce((n, p) => n + att(p.id), 0);
    $('#rail-postes').innerHTML = S.postes.map(p => `<button data-s="poste:${esc(p.id)}" class="rail-poste ${p.actif ? '' : 'off'}" title="${esc(p.nom)}"><img src="../${esc(p.portrait)}" alt=""><span>${esc(p.nom)}</span>${att(p.id) ? `<span class="pastille">${att(p.id)}</span>` : ''}</button>`).join('');
    $('#menu [data-s="postes"]').textContent = 'Tous les postes' + (tout ? ` (${tout})` : '');
    $('#menu').hidden = false;
    const html = posteId() ? pagePoste(posteId()) : (SECTIONS[section] || SECTIONS.acces)();
    document.querySelectorAll('#menu button').forEach(b => b.classList.toggle('on', b.dataset.s === section));
    $('#corps').innerHTML = html;
    $('#qui').innerHTML = S.moi ? `${esc(S.moi.nom)} · ${esc(S.moi.profil_nom)}${S.moi.session ? ' <button class="btn petit" id="sortir">Se déconnecter</button>' : ''}` : '';
    const s = $('#sortir'); if (s) s.onclick = async () => { await fetch('../api/connexion.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1' }, body: '{"op":"deconnexion"}' }); location.reload(); };
    const jz = document.querySelector('[data-jauge]'); if (jz) J.apercu(jz);
    brancher();
  }

  async function charger() { try { S = await api(); rendre(); } catch (e) { if (!['connexion', 'refusé'].includes(e.message)) $('#corps').innerHTML = `<div class="alerte">${esc(e.message)}</div>`; } }

  $('#menu').addEventListener('click', e => { const b = e.target.closest('[data-s]'); if (!b || !S) return; aller(b.dataset.s + (b.dataset.s.startsWith('poste:') ? '/' + onglet : '')); });
  window.addEventListener('hashchange', () => { const [s, o] = decodeURIComponent(location.hash.slice(1) || 'acces').split('/'); section = s; onglet = o || 'resume'; if (S) { rendre(); window.scrollTo(0, 0); } });
  charger();
})();
