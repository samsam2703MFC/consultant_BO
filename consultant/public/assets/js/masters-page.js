/* Franchisés Master — la page d'un Master (03/12/2026), partagée par /masterzone/ (ce que le Master voit, par son lien
 * personnel) et le cockpit (Franchisés Master › Vue du Master, le siège choisit le Master dans une liste). Ce qu'elle
 * montre : sa rémunération (1 % du CA HT du mois ; 0,5 % du CA HT du trimestre si le scoring et l'objectif de CA du
 * trimestre sont atteints), le scoring de ses magasins (le mois, puis mois par mois), sa zone, ses magasins à ouvrir, ce
 * que la marque demande, ses actions fantômes.
 *
 *   pageMaster(D, G) → le HTML (tout est échappé ici)
 *     D : la vue d'un Master (mstVueMaster de consultant/src/masters.php, ou vueMaster(D, id) ci-dessous côté cockpit)
 *     G : la carte (masters-carte.js), ou null tant qu'elle n'est pas lue */
import { carteSvg, commune } from './masters-carte.js';
import { CRIT, CLES, MESURE, paliersTxt, caseCrit, scoreTxt, scoreCls, annuelTxt, moisCourt, bonusInfo, conditionsBonus, jauge, reprisTxt } from './masters-score.js';

const esc = s => String(s == null ? '' : s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
const nf = (n, d) => n == null || isNaN(n) ? '—' : Number(n).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 }).replace(/[  ]/g, ' ');
const eur = v => v == null ? '—' : nf(v, 0) + ' €';
const virg = v => String(v).replace('.', ',');
const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const moisNom = m => m ? MOIS[+m.slice(5, 7) - 1] + ' ' + m.slice(0, 4) : '';

/** La vue d'un Master tirée des données du cockpit (GET /masters), comme mstVueMaster la fait côté serveur. */
export function vueMaster(D, id){
  const ms = D.masters.find(x => x.id === id);
  if (!ms) { return null; }
  return { mois: D.mois, fenetre: D.fenetre, moisAn: D.moisAn, reglages: D.reglages, master: ms,
    magasins: D.magasins.filter(m => m.master === id), prevus: (D.prevus || []).filter(m => m.master === id),
    reseau: D.reseau, tachesJours: D.tachesJours };
}

export function pageMaster(D, G){
  const X = D.master, R = D.reglages, V = D.reseau, mags = D.magasins, prevus = D.prevus || [];
  const caHt = mags.reduce((a, m) => a + (m.caHt || 0), 0);
  const moisAn = D.moisAn || [D.mois];
  const B = bonusInfo(R, D.mois);
  const S = R.seuilScoring;
  const kpis = `<div class="mz-kpis">
    <div><span class="mu">Ma rémunération · ${esc(moisNom(D.mois))}</span><b>${eur(X.mensuel)}</b><small class="mu">${virg(X.taux)} % de ${eur(caHt)}</small></div>
    <div><span class="mu">Bonus ${B.tri}${B.definitif ? '' : ' · à ce jour'}</span><b class="${X.annuelAcquis > 0 ? 'ok' : ''}">${eur(X.annuelAcquis)}</b>${jauge(X.annuelEnJeu > 0 ? X.annuelAcquis / X.annuelEnJeu * 100 : null, X.annuelAcquis > 0 ? 'ok' : 'ko')}<small class="mu">sur ${eur(X.annuelEnJeu)} · versé en ${esc(B.verse)}</small></div>
    <div><span class="mu">Scoring · ${esc(moisNom(D.mois))}</span><b class="${scoreCls(X.score, R)}">${scoreTxt(X.score)}</b>${jauge(X.score, scoreCls(X.score, R), S)}<small class="mu">seuil ${S}</small></div>
    <div><span class="mu">Actions fantômes</span><b>${eur(V.prime)}</b><small class="mu">${virg(R.primePourMille)} ‰ du réseau</small></div></div>`;

  // Le scoring : le mois critère par critère, puis le score de chaque mois de l'année.
  const aide = R.criteres.map(c => CRIT[c.k] + ' ' + c.poids + ' % : ' + MESURE[c.k] + ' (' + paliersTxt(c) + ')').join('\n');
  const vide = n => `<tr><td colspan="${n}" class="mu">Aucun magasin dans votre zone.</td></tr>`;
  const okKo = (v, ok) => v == null ? 'mu' : (ok ? 'ok' : 'ko');
  const scoring = `<section class="card mz-tab"><h3 title="${esc(aide)}">Scoring · ${esc(moisNom(D.mois))}</h3>
    <table><thead><tr><th>Magasin</th>${CLES.map(k => `<th class="num">${esc(CRIT[k])}</th>`).join('')}<th class="num">Score</th></tr></thead>
    <tbody>${mags.map(m => `<tr><td>${esc(m.court)}</td>${CLES.map(k => { const c = caseCrit(m, k); return `<td class="num ${c.cls}" title="${esc(c.sous)}">${esc(c.txt)}${jauge(c.pct, c.cls)}</td>`; }).join('')}
      <td class="num ${scoreCls(m.score, R)}"><b>${scoreTxt(m.score)}</b>${jauge(m.score, scoreCls(m.score, R), S)}</td></tr>`).join('') || vide(6)}</tbody></table>
    <table><thead><tr><th>Mois par mois</th>${moisAn.map(f => `<th class="num">${esc(moisCourt(f))}</th>`).join('')}<th class="num">Le trimestre</th></tr></thead>
    <tbody>${mags.map(m => `<tr><td>${esc(m.court)}</td>${moisAn.map(f => { const v = (m.scoresMois || {})[f]; const w = v == null ? null : v; return `<td class="num ${scoreCls(w, R)}">${scoreTxt(w)}${jauge(w, scoreCls(w, R))}</td>`; }).join('')}
      <td class="num ${scoreCls(m.annuel.scoring, R)}"><b>${scoreTxt(m.annuel.scoring)}</b>${jauge(m.annuel.scoring, scoreCls(m.annuel.scoring, R), S)}</td></tr>`).join('') || vide(moisAn.length + 2)}</tbody></table></section>`;

  // La rémunération du mois, puis le bonus trimestriel.
  const remu = `<section class="card mz-tab"><h3>Rémunération · ${esc(moisNom(D.mois))} <small class="mu">${virg(X.taux)} % par mois</small></h3>
    <table><thead><tr><th>Magasin</th><th class="num">CA HT</th><th class="num">Score</th><th class="num">${R.mensuelSelonScoring ? 'Le mois (× score)' : 'Le mois'}</th></tr></thead>
    <tbody>${mags.map(m => `<tr><td>${esc(m.court)}</td><td class="num">${eur(m.caHt)}</td><td class="num ${scoreCls(m.score, R)}">${scoreTxt(m.score)}${jauge(m.score, scoreCls(m.score, R), S)}</td>${m.repris ? `<td class="num ko" title="${esc(reprisTxt(m, D.role) + ' : la redevance du mois revient au siège.')}">0 € <small>(repris par le siège)</small></td>` : `<td class="num">${eur(m.mensuel)}${R.mensuelSelonScoring ? `<small class="mu"> sur ${eur(m.mensuelMax)}</small>` : ''}</td>`}</tr>`).join('') || vide(4)}</tbody>
    <tfoot><tr><td>Total</td><td class="num">${eur(caHt)}</td><td></td><td class="num"><b>${eur(X.mensuel)}</b></td></tr></tfoot></table></section>
  <section class="card mz-tab"><h3 title="${esc('Acquis si ' + conditionsBonus(R) + (B.definitif ? '.' : ' ; le montant versé est celui du dernier mois du trimestre.'))}">Bonus trimestriel ${B.tri} <small class="mu">${virg(R.tauxAnnuel)} % · versé en ${esc(B.verse)}${B.definitif ? '' : ' · à ce jour'}</small></h3>
    <table><thead><tr><th>Magasin</th><th class="num">CA HT du trimestre</th><th class="num">Scoring</th><th class="num">Objectif</th><th class="num">Bonus</th></tr></thead>
    <tbody>${mags.map(m => { const A = m.annuel, a = annuelTxt(m, R), cs = okKo(A.scoring, A.scoringOk), co = okKo(A.objectifPct, A.objectifOk);
      return `<tr><td>${esc(m.court)}</td><td class="num">${eur(A.caHt)}</td>
        <td class="num ${cs}">${scoreTxt(A.scoring)}${jauge(A.scoring, cs, S)}</td><td class="num ${co}">${A.objectifPct == null ? 'pas de budget' : A.objectifPct + ' %'}${jauge(A.objectifPct, co, R.seuilObjectif)}</td>
        <td class="num ${a.cls}" title="${esc(a.etat)}"><b>${eur(a.montant)}</b></td></tr>`; }).join('') || vide(5)}</tbody>
    <tfoot><tr><td>Total</td><td class="num">${eur(mags.reduce((a, m) => a + (m.annuel.caHt || 0), 0))}</td><td colspan="2"></td><td class="num"><b>${eur(X.annuelAcquis)}</b> <small>/ ${eur(X.annuelEnJeu)}</small></td></tr></tfoot></table></section>`;

  const carte = G ? carteSvg(G, { zones: [{ id: X.id, nom: X.nom, couleur: X.couleur, cps: X.cps.map(y => y.cp) }], chalandises: mags.concat(prevus).map(m => ({ cps: m.chalandise.map(y => y.cp) })),
    points: mags.filter(m => m.cp).map(m => ({ cp: m.cp, nom: m.court, couleur: X.couleur, pilote: X.pilote === m.id })).concat(prevus.map(m => ({ cp: m.cp, nom: m.nom, couleur: X.couleur, creux: true, pilote: X.pilote === m.id }))), marge: 0.06 }) : '<div class="mz-etat mu">Lecture de la carte…</div>';
  const zone = `<section class="card mz-carte">${carte}<div class="mz-leg"><span><i style="background:${esc(X.couleur)}"></i>ma zone · ${X.cps.length} codes postaux</span><span><i class="tir"></i>chalandise</span>${prevus.length ? '<span><i class="creux"></i>magasin à ouvrir</span>' : ''}</div></section>`;
  const aOuvrir = prevus.length ? `<section class="card mz-tab"><h3>Mes magasins à ouvrir</h3>
    <table><thead><tr><th>Magasin</th><th>Code postal</th><th>Adresse</th><th>Ouverture prévue</th><th>Zone de chalandise</th></tr></thead>
    <tbody>${prevus.map(m => `<tr><td>${esc(m.nom)}</td><td class="mu">${esc(m.cp)}${G ? ' ' + esc(commune(G, m.cp)) : ''}</td><td class="mu">${esc(m.adresse || '—')}</td>
      <td>${m.ouverture ? esc(moisNom(m.ouverture.slice(0, 7))) : '—'}</td><td class="${m.chalandise.length ? '' : 'mu'}">${m.chalandise.length ? m.chalandise.length + ' codes postaux' : 'pas encore dessinée'}</td></tr>`).join('')}</tbody></table></section>` : '';

  const dem = `<section class="card mz-tab"><h3 title="Note des tâches : la moyenne des notes du contrôle, sur 5 ; une tâche pas faite vaut 0.">Ce que la marque demande <small class="mu">${esc(moisNom(D.mois))}</small></h3>
    <table><thead><tr><th>Magasin</th><th class="num">Demandées</th><th class="num">Faites</th><th class="num">Pas faites</th><th class="num">Note</th><th>Les plus manquées</th></tr></thead>
    <tbody>${mags.map(m => { const t = m.taches, c = caseCrit(m, 'taches'), cl = t.note == null ? 'mu' : c.cls;
      return `<tr><td>${esc(m.court)}</td><td class="num">${t.attendues || '—'}</td><td class="num">${t.attendues ? t.faites : '—'}</td><td class="num ${t.pasFaites ? 'ko' : 'mu'}">${t.pasFaites || '—'}</td>
        <td class="num ${cl}"><b>${t.note == null ? 'pas de note' : esc(c.txt) + ' / 5'}</b>${jauge(t.note == null ? null : t.note * 20, cl)}</td><td class="mu">${esc(t.manquees.slice(0, 4).map(([n, k]) => n + ' × ' + k).join(' · ') || (t.attendues && !t.pasFaites ? 'tout est fait' : ''))}</td></tr>`; }).join('')}</tbody></table></section>`;

  const fan = `<section class="card mz-tab"><h3 title="${esc('Un magasin vaut ' + virg(R.multiple) + ' × son CA HT annuel ; votre prime : ' + virg(R.primePourMille) + ' ‰ de la valeur de tout le réseau (' + eur(V.valeur) + ').')}">Actions fantômes</h3>
    <table><thead><tr><th>Mes magasins</th><th class="num">CA HT annuel</th><th class="num">Valeur</th></tr></thead>
    <tbody>${mags.map(m => `<tr><td>${esc(m.court)}</td><td class="num" title="${m.moisMoyenne < 12 ? 'annualisé (' + m.moisMoyenne + ' mois)' : '12 mois'}">${eur(m.ca12)}</td><td class="num">${eur(m.valeur)}</td></tr>`).join('')}</tbody>
    <tfoot><tr><td>Mon cheptel <small>${X.partReseau} % du réseau</small></td><td></td><td class="num">${eur(X.valeurCheptel)}</td></tr></tfoot></table></section>`;

  return kpis + scoring + remu + zone + aOuvrir + dem + fan;
}
