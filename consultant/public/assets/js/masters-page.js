/* Franchisés Master — la page d'un Master (03/12/2026), partagée par /masterzone/ (ce que le Master voit, par son lien
 * personnel) et le cockpit (Franchisés Master › Vue du Master, le siège choisit le Master dans une liste). Ce qu'elle
 * montre : sa rémunération (1 % du CA HT du mois ; 0,5 % du CA HT cumulé de l'année si le scoring et l'objectif de CA de
 * l'année sont atteints), le scoring de ses magasins (le mois, puis mois par mois), sa zone, ses magasins à ouvrir, ce
 * que la marque demande, ses actions fantômes.
 *
 *   pageMaster(D, G) → le HTML (tout est échappé ici)
 *     D : la vue d'un Master (mstVueMaster de consultant/src/masters.php, ou vueMaster(D, id) ci-dessous côté cockpit)
 *     G : la carte (masters-carte.js), ou null tant qu'elle n'est pas lue */
import { carteSvg, commune } from './masters-carte.js';
import { CRIT, CLES, MESURE, paliersTxt, caseCrit, scoreTxt, scoreCls, annuelTxt, regleRemu, moisCourt, bonusInfo, conditionsBonus } from './masters-score.js';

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
  const an = moisNom(moisAn[0]).split(' ')[0] + ' – ' + moisNom(D.mois);
  const B = bonusInfo(R, D.mois);
  const kpis = `<div class="mz-kpis">
    <div><span class="mu">Ma rémunération de ${esc(moisNom(D.mois))}</span><b>${eur(X.mensuel)}</b><small class="mu">${virg(X.taux)} % du CA HT de mes magasins (${eur(caHt)})${R.mensuelSelonScoring ? ', × leur score, sur ' + eur(X.mensuelMax) : ''}</small></div>
    <div><span class="mu">Mon bonus annuel ${B.an}${B.definitif ? '' : ', à ce jour'}</span><b class="${X.annuelAcquis > 0 ? 'ok' : ''}">${eur(X.annuelAcquis)}</b><small class="mu">acquis sur ${eur(X.annuelEnJeu)} en jeu · versé en une fois en ${esc(B.verse)}</small></div>
    <div><span class="mu">Le scoring de mes magasins</span><b class="${scoreCls(X.score, R)}">${scoreTxt(X.score)}</b><small class="mu">sur 100 en ${esc(moisNom(D.mois))} · ${R.seuilScoring} sur l’année pour le bonus annuel</small></div>
    <div><span class="mu">Mes actions fantômes</span><b>${eur(V.prime)}</b><small class="mu">${virg(R.primePourMille)} ‰ de la valeur du réseau (${eur(V.valeur)}), versée ${R.primeVersee === 'sortie' ? 'à ma sortie' : 'chaque année'}</small></div></div>`;

  // Le scoring : le mois critère par critère, puis le score de chaque mois de l'année.
  const crit = R.criteres.map(c => `<b>${esc(CRIT[c.k])} ${c.poids} %</b> ${esc(MESURE[c.k])} (${esc(paliersTxt(c))})`).join(' · ');
  const vide = n => `<tr><td colspan="${n}" class="mu">Aucun magasin dans votre zone pour l’instant.</td></tr>`;
  const lieu = m => `<small class="mu"> ${esc(m.cp)}${G && m.cp ? ' ' + esc(commune(G, m.cp)) : ''}</small>`;
  const scoring = `<section class="card mz-tab"><h3>Le scoring de mes magasins <small class="mu">${esc(moisNom(D.mois))}</small></h3>
    <p class="mu mz-regles">Quatre critères, chacun par paliers : ${crit}. ${R.sansMesure === 'zero' ? 'Sans mesure, un critère vaut 0 point.' : 'Sans mesure (pas de budget, pas de visite depuis 3 mois…), le critère ne compte pas : le score se calcule sur les autres.'}</p>
    <table><thead><tr><th>Magasin</th>${CLES.map(k => `<th class="num">${esc(CRIT[k])}</th>`).join('')}<th class="num">Score du mois</th></tr></thead>
    <tbody>${mags.map(m => `<tr><td>${esc(m.court)}${lieu(m)}</td>${CLES.map(k => { const c = caseCrit(m, k); return `<td class="num mz-crit ${c.cls}">${esc(c.txt)}<small>${esc(c.sous)}</small></td>`; }).join('')}
      <td class="num ${scoreCls(m.score, R)}"><b>${scoreTxt(m.score)}</b></td></tr>`).join('') || vide(6)}</tbody></table>
    <p class="mz-pied mu">Sous chaque mesure : les points gagnés sur le poids du critère. Vert : le palier haut ; ambre : un palier plus bas ; rouge : rien ; gris : ne compte pas. Le score est vert à partir de ${R.seuilScoring}.</p>
    <table><thead><tr><th>Score, mois par mois</th>${moisAn.map(f => `<th class="num">${esc(moisCourt(f))}</th>`).join('')}<th class="num">L’année</th></tr></thead>
    <tbody>${mags.map(m => `<tr><td>${esc(m.court)}</td>${moisAn.map(f => { const v = (m.scoresMois || {})[f]; return `<td class="num ${scoreCls(v == null ? null : v, R)}">${scoreTxt(v == null ? null : v)}</td>`; }).join('')}
      <td class="num ${scoreCls(m.annuel.scoring, R)}"><b>${scoreTxt(m.annuel.scoring)}</b></td></tr>`).join('') || vide(moisAn.length + 2)}</tbody></table>
    <p class="mz-pied mu">Le score de l’année : la moyenne des scores des mois de ${esc(an)}. La note Google est celle d’aujourd’hui.</p></section>`;

  // La rémunération, magasin par magasin.
  const remu = `<section class="card mz-tab"><h3>Ma rémunération de ${esc(moisNom(D.mois))} <small class="mu">${virg(X.taux)} % du CA HT de chaque magasin, versé chaque mois</small></h3>
    <p class="mu mz-regles">${esc(regleRemu(R, X.taux))}</p>
    <table><thead><tr><th>Magasin</th><th class="num">CA HT du mois</th><th class="num">Score du mois</th><th class="num">${R.mensuelSelonScoring ? 'Le mois (× score)' : 'Le mois'}</th></tr></thead>
    <tbody>${mags.map(m => `<tr><td>${esc(m.court)}</td><td class="num">${eur(m.caHt)}</td><td class="num ${scoreCls(m.score, R)}">${scoreTxt(m.score)}</td><td class="num">${eur(m.mensuel)}${R.mensuelSelonScoring ? `<small class="mu"> sur ${eur(m.mensuelMax)}</small>` : ''}</td></tr>`).join('') || vide(4)}</tbody>
    <tfoot><tr><td>Total</td><td class="num">${eur(caHt)}</td><td></td><td class="num"><b>${eur(X.mensuel)}</b></td></tr></tfoot></table></section>
  <section class="card mz-tab"><h3>Mon bonus annuel ${B.an} <small class="mu">${virg(R.tauxAnnuel)} % du CA HT de l’année, versé en une fois en ${esc(B.verse)}</small></h3>
    <p class="mu mz-regles">Magasin par magasin, le bonus est acquis si ${esc(conditionsBonus(R))}. ${B.definitif ? 'L’année est close : le montant acquis est celui versé en ' + esc(B.verse) + '.' : 'À ce jour (' + esc(an) + ') : il se décide sur l’année entière, le montant versé est celui de décembre.'}</p>
    <table><thead><tr><th>Magasin</th><th class="num">CA HT de l’année</th><th class="num">Scoring de l’année</th><th class="num">Objectif de l’année</th><th class="num">Bonus annuel</th></tr></thead>
    <tbody>${mags.map(m => { const A = m.annuel, a = annuelTxt(m, R);
      return `<tr><td>${esc(m.court)}</td><td class="num">${eur(A.caHt)}</td>
        <td class="num ${A.scoring == null ? 'mu' : (A.scoringOk ? 'ok' : 'ko')}">${scoreTxt(A.scoring)}</td><td class="num ${A.objectifPct == null ? 'mu' : (A.objectifOk ? 'ok' : 'ko')}">${A.objectifPct == null ? 'pas de budget' : A.objectifPct + ' %'}</td>
        <td class="num mz-crit ${a.cls}">${eur(a.montant)}<small>${esc(a.etat)}</small></td></tr>`; }).join('') || vide(5)}</tbody>
    <tfoot><tr><td>Total</td><td class="num">${eur(mags.reduce((a, m) => a + (m.annuel.caHt || 0), 0))}</td><td colspan="2"></td><td class="num"><b>${eur(X.annuelAcquis)}</b> <small>acquis sur ${eur(X.annuelEnJeu)}</small></td></tr></tfoot></table>
    <p class="mz-pied mu">Vert : acquis ; rouge : en jeu, avec ce qui manque. Scoring de l’année : la moyenne des scores des mois ; objectif de l’année : le CA TTC sur le budget (${esc(an)}).</p></section>`;

  const carte = G ? carteSvg(G, { zones: [{ id: X.id, nom: X.nom, couleur: X.couleur, cps: X.cps.map(y => y.cp) }], chalandises: mags.concat(prevus).map(m => ({ cps: m.chalandise.map(y => y.cp) })),
    points: mags.filter(m => m.cp).map(m => ({ cp: m.cp, nom: m.court, couleur: X.couleur })).concat(prevus.map(m => ({ cp: m.cp, nom: m.nom, couleur: X.couleur, creux: true }))), marge: 0.06 }) : '<div class="mz-etat mu">Lecture de la carte…</div>';
  const zone = `<section class="card mz-carte">${carte}<div class="mz-leg"><span><i style="background:${esc(X.couleur)}"></i>ma zone · ${X.cps.length} codes postaux</span><span><i class="tir"></i>zone de chalandise d’un magasin</span>${prevus.length ? '<span><i class="creux"></i>magasin à ouvrir</span>' : ''}</div></section>`;
  const aOuvrir = prevus.length ? `<section class="card mz-tab"><h3>Mes magasins à ouvrir</h3>
    <table><thead><tr><th>Magasin</th><th>Code postal</th><th>Adresse</th><th>Ouverture prévue</th><th>Zone de chalandise</th></tr></thead>
    <tbody>${prevus.map(m => `<tr><td>${esc(m.nom)}</td><td class="mu">${esc(m.cp)}${G ? ' ' + esc(commune(G, m.cp)) : ''}</td><td class="mu">${esc(m.adresse || '—')}</td>
      <td>${m.ouverture ? esc(moisNom(m.ouverture.slice(0, 7))) : '—'}</td><td class="${m.chalandise.length ? '' : 'mu'}">${m.chalandise.length ? m.chalandise.length + ' codes postaux' : 'pas encore dessinée'}</td></tr>`).join('')}</tbody></table></section>` : '';

  const J = D.tachesJours || {};
  const dem = `<section class="card mz-tab"><h3>Ce que la marque demande <small class="mu">les tâches de ${esc(moisNom(D.mois))}</small></h3>
    <p class="mu mz-regles">Votre rôle : que chaque magasin de votre zone fasse ce que la marque demande, et bien. La note des tâches : la moyenne des notes du contrôle (sur 5) ; une tâche pas faite vaut 0.${J.total && J.releves < J.total ? ' Tâches relevées sur ' + J.releves + ' jours du mois sur ' + J.total + '.' : ''}</p>
    <table><thead><tr><th>Magasin</th><th class="num">Demandées</th><th class="num">Faites</th><th class="num">Pas faites</th><th class="num">Note</th><th>Les plus manquées</th></tr></thead>
    <tbody>${mags.map(m => { const t = m.taches, c = caseCrit(m, 'taches');
      return `<tr><td>${esc(m.court)}</td><td class="num">${t.attendues || '—'}</td><td class="num">${t.attendues ? t.faites : '—'}</td><td class="num ${t.pasFaites ? 'ko' : 'mu'}">${t.pasFaites || '—'}</td>
        <td class="num ${t.note == null ? 'mu' : c.cls}"><b>${t.note == null ? 'pas de note' : esc(c.txt) + ' / 5'}</b></td><td class="mu">${esc(t.manquees.slice(0, 4).map(([n, k]) => n + ' × ' + k).join(' · ') || (t.attendues && !t.pasFaites ? 'tout est fait' : ''))}</td></tr>`; }).join('')}</tbody></table></section>`;

  const fan = `<section class="card mz-tab"><h3>Mes actions fantômes</h3>
    <p class="mu mz-regles">Chaque magasin vaut ${virg(R.multiple)} × son CA HT annuel ; le réseau vaut ${eur(V.valeur)} (${V.magasins} magasins, ${eur(V.ca12)} de CA HT annuel). Votre prime : ${virg(R.primePourMille)} ‰ de la valeur de tout le réseau, soit ${eur(V.prime)}. Elle grandit avec chaque magasin du réseau, pas seulement les vôtres.</p>
    <table><thead><tr><th>Mes magasins</th><th class="num">CA HT annuel</th><th class="num">Valeur</th></tr></thead>
    <tbody>${mags.map(m => `<tr><td>${esc(m.court)}</td><td class="num">${eur(m.ca12)} <small class="mu">${m.moisMoyenne < 12 ? 'annualisé (' + m.moisMoyenne + ' mois)' : '12 mois'}</small></td><td class="num">${eur(m.valeur)}</td></tr>`).join('')}</tbody>
    <tfoot><tr><td>Mon cheptel <small>${X.partReseau} % du réseau</small></td><td></td><td class="num">${eur(X.valeurCheptel)}</td></tr></tfoot></table></section>`;

  return kpis + scoring + remu + zone + aOuvrir + dem + fan;
}
