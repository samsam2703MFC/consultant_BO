/* La maquette de l'onglet Réseau (31/12/2026), construite sur les VRAIS chiffres de TF Buddy (donnees.json,
 * `/shops/{s}/statistics/sales/kpis`, lus le 31/12/2026). Elle écrit `maquette.html`, le contenu de `.rpt-module .cai`
 * que `capturer.cjs` pose dans la vraie page à la place de l'onglet actuel : même rail, même barre, même CSS.
 *   node panel/docs/maquettes/reseau-ca-trafic-panier/construire.cjs
 * Les calculs sont ceux que le serveur ferait (`ep_rapports_reseau` refait sur `sales/kpis`) : moyenne et meilleur des
 * magasins du réseau, rang du magasin, écart à la moyenne, et la place sur la bande min → max. Le magasin regardé est
 * Gosselies (3), comme le banc. Les autres magasins ne sont jamais nommés. */
const fs = require('fs'), path = require('path');
const D = JSON.parse(fs.readFileSync(path.join(__dirname, 'donnees.json'), 'utf8'));
const MOI = '3';

const nf = (n, d) => (Number(n) || 0).toLocaleString('fr-BE', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 }).replace(/\s/g, '\u202f').replace(/^-/, '−');
const fE = n => n == null ? '—' : nf(n, 2) + ' €';
const val = (v, u, d) => v == null ? '—' : u === 'pct' ? nf(v, 1) + ' %' : u === 'amount' ? (Math.abs(v) < 1000 ? fE(v) : nf(v, 0) + ' €') : nf(v, d || 0);
const sgn = v => v > 0 ? '+' : v < 0 ? '−' : '';

/** Les trois mesures de Sam : clé dans `sales/kpis`, nom, unité, décimales d'un nombre. */
const MESURES = [
  { cle: 'ca', nom: 'Chiffre d’affaires', unite: 'amount', dec: 0, sous: 'ventes TTC' },
  { cle: 'tickets', nom: 'Clients', unite: 'count', dec: 0, sous: 'tickets de caisse' },
  { cle: 'avg_basket', nom: 'Panier moyen', unite: 'amount', dec: 2, sous: 'clients pro compris' },
];

/** Une mesure sur une période : mon chiffre, la moyenne, le meilleur, mon rang, l'écart, la place de chacun. */
function mesure(per, perN1, m) {
  const S = D.periodes[per].shops, N = perN1 ? D.periodes[perN1].shops : null;
  const vals = Object.entries(S).map(([id, x]) => ({ id, v: x[m.cle] })).filter(x => x.v != null && x.v > 0);
  const moi = (S[MOI] || {})[m.cle];
  const n = vals.length;
  const tries = vals.slice().sort((a, b) => b.v - a.v);
  const rang = tries.findIndex(x => x.id === MOI) + 1;
  const moyenne = vals.reduce((t, x) => t + x.v, 0) / n;
  const meilleur = tries[0].v, mn = tries[n - 1].v, mx = meilleur, etendue = mx - mn;
  const ecart = moi - moyenne;
  const ecartPct = moyenne ? 100 * ecart / moyenne : null;
  const n1 = N && N[MOI] ? N[MOI][m.cle] : null;
  const pos = v => etendue > 0 ? Math.max(0, Math.min(100, 100 * (v - mn) / etendue)) : 50;
  return { ...m, moi, moyenne, meilleur, rang, n, ecart, ecartPct, n1,
    pos: pos(moi), posMoy: pos(moyenne), autres: tries.filter(x => x.id !== MOI).map(x => pos(x.v)) };
}

/** La ligne du tableau : le chiffre, l'an passé dessous, et la bande anonyme (la même que « Ta place dans le réseau »). */
function ligne(x) {
  const haut = x.cle !== 'cout';
  const mauvais = haut ? x.ecart < 0 : x.ecart > 0;
  const dN1 = x.n1 == null ? null : x.moi - x.n1;
  const pN1 = x.n1 ? 100 * dN1 / x.n1 : null;
  const bande = `<span class="mq-jg"><i class="l"></i>${x.autres.map(p => `<span class="pt" style="left:${p.toFixed(1)}%"></span>`).join('')}` +
    `<span class="md" style="left:${x.posMoy.toFixed(1)}%"></span><span class="mo${x.rang === 1 ? ' top' : ''}" style="left:${x.pos.toFixed(1)}%"></span></span>`;
  return `<tr>
    <td>${x.nom}<span class="sub">${x.sous}</span></td>
    <td class="num rpt-real">${val(x.moi, x.unite, x.dec)}<span class="sub">${x.n1 == null
      ? 'pas de ventes il y a un an'
      : `il y a un an ${val(x.n1, x.unite, x.dec)} · <span class="${dN1 >= 0 ? '' : 'cai-ko'}">${sgn(dN1)}${nf(Math.abs(pN1), 1)} %</span>`}</span></td>
    <td class="num">${val(x.moyenne, x.unite, x.dec)}</td>
    <td class="num">${val(x.meilleur, x.unite, x.dec)}</td>
    <td class="num">${x.rang}<span class="cai-faible"> sur ${x.n}</span></td>
    <td class="num"><span class="${mauvais ? 'cai-ko' : ''}">${sgn(x.ecart)}${val(Math.abs(x.ecart), x.unite, x.dec)}</span><span class="sub">${sgn(x.ecartPct)}${nf(Math.abs(x.ecartPct), 1)} %</span></td>
    <td class="mq-pos">${bande}</td></tr>`;
}

/** Les mesures que TF Buddy compare en plus, au mois, avec le compte du magasin (`insights`) : inchangées. */
const PLUS = [['Articles par ticket', '4,6', '4,7', '5,1', '3 sur 4', '−0,1'], ['Clients pro', '18', '18', '25', '2 sur 4', '0'],
  ['Marge nette', '9,4 %', '9,1 %', '10,2 %', '2 sur 4', '+0,3 pt'], ['Matière', '39,2 %', '37,1 %', '32,5 %', '4 sur 4', '+2,1 pt'],
  ['Personnel', '20,8 %', '20,5 %', '17,3 %', '3 sur 4', '+0,3 pt'], ['Frais du magasin', '27,4 %', '28,3 %', '25,8 %', '2 sur 4', '−0,9 pt'],
  ['Pertes', '2,4 %', '2,4 %', '2,0 %', '2 sur 4', '0,0 pt']];

function page(per, perN1, libPer, dates) {
  const L = MESURES.map(m => mesure(per, perN1, m));
  const tete = `<div class="cai-tete">
    <nav class="page-tabs cai-tabs" aria-label="Onglets">${['Jour', 'Mois', 'Période', 'Ventes et marge', 'Efficacité', 'Objectifs', 'Réseau']
      .map(l => `<button type="button" class="page-tabs__tab${l === 'Réseau' ? ' is-on' : ''}">${l}</button>`).join('')}</nav>
    <div class="cai-outils">
      <span class="seg mq-seg">${[['jour', 'Jour'], ['semaine', 'Semaine'], ['mois', 'Mois'], ['annee', 'Année'], ['periode', 'Période']]
        .map(([k, l]) => `<button type="button" data-per="${k}" class="${k === libPer ? 'is-on' : ''}">${l}</button>`).join('')}</span>
      <span class="cai-jour"><button type="button" class="btn btn--ghost btn--sm">‹</button>
        <span class="cai-date mq-date">${dates}</span>
        <button type="button" class="btn btn--ghost btn--sm" disabled>›</button></span>
    </div></div>`;
  const table = `<section class="card table-card cai-carte"><div class="table-scroll"><table>
    <thead><tr><th>Mesure</th><th class="num">Mon magasin</th><th class="num">Moyenne du réseau</th><th class="num">Le meilleur</th><th class="num">Rang</th><th class="num">Écart à la moyenne</th><th class="mq-pos">Ma place</th></tr></thead>
    <tbody>${L.map(ligne).join('')}</tbody></table></div></section>`;
  const note = `<p class="cai-aide rpt-note">Lu dans les ventes de TF Buddy, magasin par magasin, sur la période choisie ; le compte TF Buddy du magasin n’est pas demandé. Les autres magasins ne sont jamais nommés : la bande les montre en points gris, le trait est la moyenne. Le rang : 1, le meilleur.</p>`;
  // TF Buddy ne compare qu'au mois (`insights`, année + mois) : hors du mois, une ligne le dit et rien d'autre.
  if (libPer !== 'mois') {
    return tete + table + note
      + `<p class="cai-aide rpt-note">Matière, personnel, frais, pertes, marge nette, articles par ticket et clients pro : TF Buddy ne les compare qu’au mois. Choisissez Mois pour les voir.</p>`;
  }
  const plus = `<div class="db-sec mq-sec">Ce que TF Buddy compare en plus<small>au mois seulement · demande le compte TF Buddy du magasin</small></div>
    <section class="card table-card cai-carte"><div class="table-scroll"><table>
    <thead><tr><th>Mesure</th><th class="num">Mon magasin</th><th class="num">Moyenne du réseau</th><th class="num">Le meilleur</th><th class="num">Rang</th><th class="num">Écart à la moyenne</th></tr></thead>
    <tbody>${PLUS.map(([nom, a, b, c, r, e]) => `<tr><td>${nom}</td><td class="num rpt-real">${a}</td><td class="num">${b}</td><td class="num">${c}</td><td class="num">${r}</td><td class="num"><span class="${e.startsWith('+') && /Matière|Personnel/.test(nom) || e.startsWith('−') && !/Matière|Personnel|Frais|Pertes/.test(nom) ? 'cai-ko' : e === '0' || e === '0,0 pt' ? 'cai-faible' : ''}">${e}</span></td></tr>`).join('')}</tbody></table></div></section>`;
  return tete + table + note + plus;
}

const STYLE = `
.mq-seg button { font: 400 12.5px var(--font-ui); color: var(--muted-2); cursor: pointer; }
.mq-date { display: inline-block; min-width: 128px; text-align: center; font-size: 13px; }
.cai th.mq-pos, .cai td.mq-pos { width: 136px; min-width: 136px; }
.cai th.mq-pos { text-align: center; }
.mq-jg { position: relative; display: block; height: 18px; margin: 0 8px; }
.mq-jg .l { position: absolute; left: 0; right: 0; top: 8px; height: 3px; border-radius: 2px; background: linear-gradient(90deg, #e5b6bc, var(--chip) 50%, #bfdcc6); }
.mq-jg .pt { position: absolute; top: 5px; width: 9px; height: 9px; border-radius: 50%; background: var(--faint); border: 2px solid #fff; transform: translateX(-50%); }
.mq-jg .md { position: absolute; top: 2px; width: 2px; height: 15px; background: var(--color-text); transform: translateX(-50%); }
.mq-jg .mo { position: absolute; top: 1px; width: 17px; height: 17px; border-radius: 50%; background: var(--color-primary); transform: translateX(-50%); z-index: 1; }
.mq-jg .mo.top { background: var(--green); }
.mq-sec { margin-top: 4px; }
.mq-sec small { color: var(--color-text-muted); font-size: 11.5px; margin-left: 8px; }
@media (max-width: 760px) { .cai th.mq-pos, .cai td.mq-pos { display: none; } }
`;

const sortie = {
  style: STYLE,
  mois: page('mois', 'moisN1', 'mois', 'décembre 2026'),
  annee: page('annee', 'anneeN1', 'annee', '2026'),
};
fs.writeFileSync(path.join(__dirname, 'maquette.json'), JSON.stringify(sortie, null, 1), 'utf8');
console.log('maquette.json écrit');
// Un aperçu des chiffres, pour le LISEZMOI.
for (const [per, n1] of [['mois', 'moisN1'], ['annee', 'anneeN1']]) {
  console.log('\n' + per + ' ' + D.periodes[per].du + ' → ' + D.periodes[per].au);
  MESURES.map(m => mesure(per, n1, m)).forEach(x => console.log(
    '  ' + x.nom.padEnd(20) + ' moi ' + val(x.moi, x.unite, x.dec).padStart(12) + ' · moyenne ' + val(x.moyenne, x.unite, x.dec).padStart(12)
    + ' · meilleur ' + val(x.meilleur, x.unite, x.dec).padStart(12) + ' · rang ' + x.rang + '/' + x.n
    + ' · écart ' + sgn(x.ecart) + val(Math.abs(x.ecart), x.unite, x.dec) + ' (' + sgn(x.ecartPct) + nf(Math.abs(x.ecartPct), 1) + ' %)'
    + ' · N−1 ' + (x.n1 == null ? '—' : val(x.n1, x.unite, x.dec))));
}
