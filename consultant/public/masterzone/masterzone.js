/* La page du Franchisé Master (/masterzone/, 03/12/2026) : ce que le Master regarde lui-même. Ses magasins (ceux de sa
 * zone de codes postaux), ce que la marque leur demande et ce qui reste à faire, sa redevance critère par critère, ses
 * actions fantômes. Lecture seule, par son lien personnel : GET api/cockpit/masterzone/public?m=&jeton=&mois=
 * (consultant/src/masters.php, mstRoutePublique). La carte : assets/js/masters-carte.js, celle du cockpit. */
import { geoCharger, carteSvg, commune } from './assets/js/masters-carte.js';

const Q = new URLSearchParams(location.search);
const $ = id => document.getElementById(id);
const esc = s => String(s == null ? '' : s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
const nf = (n, d) => n == null || isNaN(n) ? '—' : Number(n).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 }).replace(/[  ]/g, ' ');
const eur = v => v == null ? '—' : nf(v, 0) + ' €';
const virg = v => String(v).replace('.', ',');
const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const moisNom = m => m ? MOIS[+m.slice(5, 7) - 1] + ' ' + m.slice(0, 4) : '';
const CRIT = { google: 'Google', taches: 'Tâches', objectif: 'Objectif', visites: 'Visites' };
const UNITE = { google: '', taches: ' %', objectif: ' %', visites: ' %' };
const MESURE = { google: 'la note de la fiche Google', taches: 'les tâches de la marque faites', objectif: 'le CA du mois sur son budget', visites: 'les visites du consultant faites' };
const paliersTxt = c => (c.paliers.length === 1 && c.paliers[0][1] === 100) ? (c.k === 'google' ? 'note ' : '') + '≥ ' + virg(c.paliers[0][0]) + UNITE[c.k]
  : c.paliers.map(([s, p]) => '≥ ' + virg(s) + UNITE[c.k] + ' → ' + p + ' %').join(' · ');

let G = null, D = null;

function lire(){
  const p = new URLSearchParams({ m: Q.get('m') || '', jeton: Q.get('jeton') || '' });
  if (Q.get('mois')) { p.set('mois', Q.get('mois')); }
  $('page').innerHTML = '<div class="card mz-etat">Lecture de votre zone…</div>';
  return fetch('api/cockpit/masterzone/public?' + p.toString(), { credentials: 'omit' })
    .then(r => r.json().catch(() => ({ error: 'Le serveur n’a pas répondu : réessayez dans un instant.' })))
    .then(d => { D = d; rendre(); })
    .catch(() => { D = { error: 'Le serveur n’a pas répondu : réessayez dans un instant.' }; rendre(); });
}

function caseCrit(m, k){
  const c = m.criteres[k];
  const txt = k === 'google' ? (m.google.note == null ? 'pas de note' : virg(m.google.note))
    : k === 'taches' ? (m.taches.taux == null ? 'pas de relevé' : m.taches.taux + ' %')
      : k === 'objectif' ? (m.objectifPct == null ? 'pas de budget' : m.objectifPct + ' %')
        : (m.visites.attendu ? m.visites.faites + ' / ' + m.visites.attendu : 'aucune attendue');
  const cls = c.obtenu === 100 ? 'ok' : (c.obtenu > 0 ? 'part' : 'ko');
  return `<td class="num mz-crit ${cls}">${esc(txt)}<small>${esc(virg(c.points))} / ${c.poids}</small></td>`;
}

function rendre(){
  if (!D || D.error) {
    $('page').innerHTML = `<div class="card mz-etat ko">${esc((D && D.error) || 'Lien incomplet.')}</div>`;
    return;
  }
  const X = D.master, R = D.reglages, V = D.reseau, mags = D.magasins, prevus = D.prevus || [];
  document.title = 'Ma zone — ' + X.nom;
  $('titre').textContent = X.nom + (X.region ? ' · ' + X.region : '');
  // Le mois : les 12 derniers mois clos et le mois en cours.
  const auj = new Date(), opts = [];
  for (let i = 0; i < 13; i++) { const d = new Date(auj.getFullYear(), auj.getMonth() - i, 1); opts.push(d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0')); }
  $('outils').innerHTML = `<label>Mois <select id="mois">${opts.map((m, i) => `<option value="${m}"${m === D.mois ? ' selected' : ''}>${moisNom(m)}${i ? '' : ' (en cours)'}</option>`).join('')}</select></label>`;
  $('mois').onchange = e => { Q.set('mois', e.target.value); history.replaceState(null, '', '?' + Q.toString()); lire(); };

  const caHt = mags.reduce((a, m) => a + (m.caHt || 0), 0);
  const kpis = `<div class="mz-kpis">
    <div><span class="mu">Ma redevance de ${esc(moisNom(D.mois))}</span><b>${eur(X.redevance)}</b><small class="mu">sur ${eur(X.redevanceMax)} au taux plein (${virg(X.taux)} % du CA HT)</small></div>
    <div><span class="mu">CA HT de mes magasins</span><b>${eur(caHt)}</b><small class="mu">${mags.length} magasin${mags.length > 1 ? 's' : ''} · moyenne ${eur(X.caMoyen)} / mois</small></div>
    <div><span class="mu">Mes actions fantômes</span><b>${eur(V.prime)}</b><small class="mu">${virg(R.primePourMille)} ‰ de la valeur du réseau (${eur(V.valeur)}), versée ${R.primeVersee === 'sortie' ? 'à ma sortie' : 'chaque année'}</small></div>
    <div><span class="mu">Valeur de mon cheptel</span><b>${eur(X.valeurCheptel)}</b><small class="mu">${X.partReseau} % du réseau · ${virg(R.multiple)} × CA HT annuel</small></div></div>`;

  const carte = G ? carteSvg(G, { zones: [{ id: X.id, nom: X.nom, couleur: X.couleur, cps: X.cps.map(y => y.cp) }], chalandises: mags.concat(prevus).map(m => ({ cps: m.chalandise.map(y => y.cp) })),
    points: mags.filter(m => m.cp).map(m => ({ cp: m.cp, nom: m.court, couleur: X.couleur })).concat(prevus.map(m => ({ cp: m.cp, nom: m.nom, couleur: X.couleur, creux: true }))), marge: 0.06 }) : '<div class="mz-etat mu">Lecture de la carte…</div>';
  const zone = `<section class="card mz-carte">${carte}<div class="mz-leg"><span><i style="background:${esc(X.couleur)}"></i>ma zone · ${X.cps.length} codes postaux</span><span><i class="tir"></i>zone de chalandise d’un magasin</span>${prevus.length ? '<span><i class="creux"></i>magasin à ouvrir</span>' : ''}</div></section>`;
  const aOuvrir = prevus.length ? `<section class="card mz-tab"><h3>Mes magasins à ouvrir</h3>
    <table><thead><tr><th>Magasin</th><th>Code postal</th><th>Adresse</th><th>Ouverture prévue</th><th>Zone de chalandise</th></tr></thead>
    <tbody>${prevus.map(m => `<tr><td>${esc(m.nom)}</td><td class="mu">${esc(m.cp)}${G ? ' ' + esc(commune(G, m.cp)) : ''}</td><td class="mu">${esc(m.adresse || '—')}</td>
      <td>${m.ouverture ? esc(moisNom(m.ouverture.slice(0, 7))) : '—'}</td><td class="${m.chalandise.length ? '' : 'mu'}">${m.chalandise.length ? m.chalandise.length + ' codes postaux' : 'pas encore dessinée'}</td></tr>`).join('')}</tbody></table></section>` : '';

  const crit = R.criteres.map(c => `<b>${CRIT[c.k]} ${c.poids} %</b> ${esc(MESURE[c.k])} (${esc(paliersTxt(c))})`).join(' · ');
  const red = `<section class="card mz-tab"><h3>Ma redevance, magasin par magasin</h3>
    <p class="mu mz-regles">${virg(X.taux)} % du CA HT de chaque magasin, dont la part dépend de quatre critères : ${crit}. Le premier palier atteint donne sa part ; sous le dernier, rien.</p>
    <table><thead><tr><th>Magasin</th><th class="num">CA HT du mois</th><th class="num">Google</th><th class="num">Tâches</th><th class="num">Objectif</th><th class="num">Visites</th><th class="num">Part</th><th class="num">Redevance</th><th class="num">Au taux plein</th></tr></thead>
    <tbody>${mags.map(m => `<tr><td>${esc(m.court)}<small class="mu"> ${esc(m.cp)}${G && m.cp ? ' ' + esc(commune(G, m.cp)) : ''}</small></td><td class="num">${eur(m.caHt)}</td>
      ${['google', 'taches', 'objectif', 'visites'].map(k => caseCrit(m, k)).join('')}<td class="num ${m.part >= 100 ? 'ok' : 'part'}"><b>${virg(m.part)} %</b></td><td class="num">${eur(m.redevance)}</td><td class="num mu">${eur(m.redevanceMax)}</td></tr>`).join('') || '<tr><td colspan="9" class="mu">Aucun magasin dans votre zone pour l’instant.</td></tr>'}</tbody>
    <tfoot><tr><td>Total</td><td class="num">${eur(caHt)}</td><td colspan="5"></td><td class="num"><b>${eur(X.redevance)}</b></td><td class="num">${eur(X.redevanceMax)}</td></tr></tfoot></table>
    <p class="mz-pied mu">Sous chaque mesure : les points gagnés sur le poids du critère. Vert : toute la part ; ambre : une partie ; rouge : rien.</p></section>`;

  const faite = R.tacheFaite === 'controlee' ? 'rendue et notée 3/5 ou plus au contrôle' : 'rendue dans le panel (photo, note ou statut fait)';
  const J = D.tachesJours || {};
  const dem = `<section class="card mz-tab"><h3>Ce que la marque demande <small class="mu">les tâches de ${esc(moisNom(D.mois))}</small></h3>
    <p class="mu mz-regles">Votre rôle : que chaque magasin de votre zone fasse ce que la marque demande. Une tâche est faite quand elle est ${esc(faite)}.${J.total && J.releves < J.total ? ' Tâches relevées sur ' + J.releves + ' jours du mois sur ' + J.total + '.' : ''}</p>
    <table><thead><tr><th>Magasin</th><th class="num">Demandées</th><th class="num">Faites</th><th class="num">Pas faites</th><th class="num">Taux</th><th>Les plus manquées</th></tr></thead>
    <tbody>${mags.map(m => { const t = m.taches, c = m.criteres.taches; const cls = t.taux == null ? 'mu' : (c.obtenu === 100 ? 'ok' : (c.obtenu > 0 ? 'part' : 'ko'));
      return `<tr><td>${esc(m.court)}</td><td class="num">${t.attendues || '—'}</td><td class="num">${t.attendues ? t.faites : '—'}</td><td class="num ${t.pasFaites ? 'ko' : 'mu'}">${t.pasFaites || '—'}</td>
        <td class="num ${cls}"><b>${t.taux == null ? 'pas de relevé' : t.taux + ' %'}</b></td><td class="mu">${esc(t.manquees.slice(0, 4).map(([n, k]) => n + ' × ' + k).join(' · ') || (t.attendues ? 'tout est fait' : ''))}</td></tr>`; }).join('')}</tbody></table></section>`;

  const fan = `<section class="card mz-tab"><h3>Mes actions fantômes</h3>
    <p class="mu mz-regles">Chaque magasin vaut ${virg(R.multiple)} × son CA HT annuel ; le réseau vaut ${eur(V.valeur)} (${V.magasins} magasins, ${eur(V.ca12)} de CA HT annuel). Votre prime : ${virg(R.primePourMille)} ‰ de la valeur de tout le réseau, soit ${eur(V.prime)}. Elle grandit avec chaque magasin du réseau, pas seulement les vôtres.</p>
    <table><thead><tr><th>Mes magasins</th><th class="num">CA HT annuel</th><th class="num">Valeur</th></tr></thead>
    <tbody>${mags.map(m => `<tr><td>${esc(m.court)}</td><td class="num">${eur(m.ca12)} <small class="mu">${m.moisMoyenne < 12 ? 'annualisé (' + m.moisMoyenne + ' mois)' : '12 mois'}</small></td><td class="num">${eur(m.valeur)}</td></tr>`).join('')}</tbody>
    <tfoot><tr><td>Mon cheptel</td><td></td><td class="num">${eur(X.valeurCheptel)}</td></tr></tfoot></table></section>`;

  $('page').innerHTML = kpis + zone + red + aOuvrir + dem + fan;
}

if (!Q.get('m') || !Q.get('jeton')) { D = { error: 'Ouvrez cette page par le lien personnel que le siège vous a envoyé.' }; rendre(); }
else {
  lire();
  geoCharger('assets/geo/').then(g => { G = g; if (D && !D.error) { rendre(); } }).catch(() => {});
}
