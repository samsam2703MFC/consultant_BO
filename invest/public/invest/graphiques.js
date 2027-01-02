/* Les graphiques et petits diagrammes de l'espace investisseur (SVG, une seule échelle qui part de zéro). */
(function () {
  const I = window.INVEST, { $, $$, es, eu, nb, p1, LI } = I, G = I.G = {};
  const ecart = G.ecart = x => (x >= 0 ? '+' : '−') + nb(Math.abs(x), 1) + '\u00a0%';
  const nu = s => s.replace(/<[^>]+>/g, '');
  /* L = [[libellé, valeur ou null]]. Moins de deux points connus : pas de courbe. o.p petite, o.max échelle commune, o.ec texte sous le chiffre. */
  G.courbe = (titre, L, o = {}) => {
    const pts = L.map((x, i) => [i, x[1]]).filter(x => x[1] != null);
    if (pts.length < 2) return `<div class="cb ${o.p ? 'pt2' : ''}"><div class="cbt"><b class="tt" style="margin:0">${titre}</b></div>${pts.length ? `<div class="cbv">${eu(pts[0][1])}</div><p class="s m">La courbe apparaît dès la deuxième valeur.</p>` : '<p class="vide">Pas encore de donnée.</p>'}</div>`;
    const W = o.p ? 260 : 520, H = o.p ? 74 : 170, m = (o.max || Math.max(...pts.map(x => x[1]))) * 1.06 || 1, X = i => 12 + i * (W - 24) / (L.length - 1), Y = v => H - v / m * (H - 10), a = pts[0], z = pts[pts.length - 1];
    const d = pts.map(([i, v], k) => (k ? 'L' : 'M') + X(i).toFixed(1) + ',' + Y(v).toFixed(1)).join(''), pas = (W - 24) / (L.length - 1), e = a[1] > 0 ? ecart((z[1] / a[1] - 1) * 100) : '';
    return `<div class="cb ${o.p ? 'pt2' : ''}"><div class="cbt"><b class="tt" style="margin:0">${titre}</b></div><div class="cbv">${eu(z[1])}</div><div class="s m">${e} ${a[0] && o.ec === 'en un an' ? 'depuis ' + L[a[0]][0].toLowerCase() : o.ec || ''}</div>
<svg viewBox="0 0 ${W} ${H + 2}" role="img" aria-label="${titre} : ${pts.map(([i, v]) => L[i][0] + ', ' + nu(eu(v))).join(' ; ')}"><path d="M0,${H + .5}H${W}" stroke="#d9cfc2"/><path d="${d}L${X(z[0])},${H}L${X(a[0])},${H}Z" fill="#8D1D2C" opacity=".08"/><path d="${d}" fill="none" stroke="#8D1D2C" stroke-width="2" stroke-linejoin="round"/>${pts.map(([i, v]) => `<g class="pv" data-h="${L[i][0]} : ${nu(eu(v))}"><rect x="${X(i) - pas / 2}" y="0" width="${pas}" height="${H}" fill="transparent"/><circle cx="${X(i)}" cy="${Y(v)}" r="${i === z[0] ? 5 : 4}" fill="#8D1D2C" stroke="#fff" stroke-width="2"/></g>`).join('')}</svg><div class="cba m">${L.map((x, i) => o.p && i && i < L.length - 1 ? '' : `<span>${x[0]}</span>`).join('')}</div><div class="s cbl" aria-live="polite"></div></div>`;
  };
  G.survol = z => { $$('.pv', z).forEach(g => { const l = g.closest('.cb').querySelector('.cbl'); g.onpointerenter = g.onclick = () => { l.textContent = g.dataset.h; }; g.onpointerleave = () => { l.textContent = ''; }; }); $$('.ba', z).forEach(b => { b.onpointerenter = b.onclick = () => { b.closest('.gr0').querySelector('.glu').textContent = b.dataset.g; }; }); };
  /* Les ventes par mois : [{mois, ca}] */
  G.barres = V => {
    const C = V.filter(x => x.ca != null); if (!C.length) return '<p class="vide">Pas encore de ventes.</p>';
    const m = Math.max(...C.map(x => x.ca)) || 1, W = 560, H = 150, b = W / V.length, der = C[C.length - 1];
    return `<div class="gr0 gr"><div class="grt"><b class="tt" style="margin:0">Ventes par mois</b><span class="s glu" aria-live="polite">${I.mois(der.mois)} : ${eu(der.ca)}</span></div><svg viewBox="0 0 ${W} ${H + 22}" role="img" aria-label="Ventes par mois"><path d="M0,${H + .5}H${W}" stroke="#d9cfc2"/>${V.map((x, i) => { const X = i * b + b / 2 - 12, y = H - (x.ca || 0) / m * (H - 8); return `<g class="ba" data-g="${I.mois(x.mois)} : ${x.ca == null ? 'pas de donnée' : nu(eu(x.ca))}"><rect x="${i * b}" y="0" width="${b}" height="${H + 22}" fill="transparent"/>${x.ca == null ? '' : `<path class="bb" d="M${X},${H}V${y + 4}Q${X},${y} ${X + 4},${y}H${X + 20}Q${X + 24},${y} ${X + 24},${y + 4}V${H}Z"/>`}<text x="${i * b + b / 2}" y="${H + 17}" text-anchor="middle" font-size="12" fill="#6b655e">${I.initialeMois(x.mois)}</text></g>`; }).join('')}</svg><details><summary>Voir les chiffres</summary><dl>${V.map(x => LI(I.mois(x.mois), eu(x.ca))).join('')}</dl></details></div>`;
  };
  G.hbar = R => { const m = Math.max(...R.map(x => x[1])) || 1; return `<div class="hb">${R.map(x => `<div><span>${x[0]}</span><div class="hz"><i style="width:${(x[1] / m * 100).toFixed(1)}%"></i></div><b>${eu(x[1])}</b></div>`).join('')}</div>`; };
  /* On part des ventes, chaque charge retire sa part, il reste le résultat. */
  G.cascade = (d, R, f) => { let p = d[1]; const l = (n, a, w, v, k) => `<div class="${k || ''}"><span>${n}</span><div class="hz"><i style="margin-left:${(Math.max(0, a) / d[1] * 100).toFixed(2)}%;width:${(Math.max(0, w) / d[1] * 100).toFixed(2)}%"></i></div><b>${v}</b></div>`;
    return `<div class="hb cas">${l(d[0], 0, d[1], eu(d[1]), 'pl0')}${R.map(x => { p -= x[1]; return l(x[0], p, x[1], '−' + eu(x[1])); }).join('')}${l(f, 0, p, eu(p), 'pl0')}</div>`; };
  G.formule = (...B) => `<div class="fx">${B.map(b => Array.isArray(b) ? `<div class="bo"><b>${b[0]}</b><span class="s m">${b[1]}</span></div>` : `<i>${b}</i>`).join('')}</div>`;
  G.noeud = (a, b, c) => `<div class="nd ${c || ''}"><div class="bo"><b>${a}</b><span class="s m">${b}</span></div></div>`;
  G.avance = (n, t, g, d) => `<div class="avp"><div class="avb" role="img" aria-label="${g}"><i style="width:${Math.min(100, n / t * 100)}%"></i></div><div class="avl s"><span>${g}</span><span class="m">${d}</span></div></div>`;

  /* L'argent placé, les gains payés, et la hausse des actions à part. Depuis le début, ou jusqu'à la fin des prêts (en pointillés). */
  G.evolution = (pl, histo, prix, auj, avenir) => {
    const E = pl.filter(p => (p.statut === 'en_cours' || p.statut === 'termine') && p.debut), act = E.filter(p => p.nature === 'actions' && p.statut === 'en_cours');
    const J = d => Date.UTC(+d.slice(0, 4), +d.slice(5, 7) - 1, +d.slice(8, 10)) / 864e5;
    const ev = [];
    E.forEach(p => { ev.push([p.debut, `${I.date(p.debut)} : ${p.nature === 'actions' ? nb(p.nbActions) + ' actions de la marque' : 'prêt à ' + p.libelle}, ${nu(eu(p.montant))}`, p.montant, 0]); p.paiements.forEach(x => { if (x.genre !== 'capital') ev.push([x.le, `${I.date(x.le)} : ${x.genre === 'dividende' ? 'dividende' : 'intérêts'} payés, ${nu(I.eur(x.montant))}`, 0, x.montant]); }); });
    if (act.length) histo.forEach(h => ev.push([h.le, `${I.date(h.le)} : l'action vaut ${nu(I.eur(h.prix))}`, 0, 0]));
    ev.sort((a, b) => a[0] < b[0] ? -1 : 1);
    if (!ev.length) return '';
    const hausse = d => { const h = histo.filter(x => x.le <= d).pop(), v = h ? h.prix : (d >= auj ? prix : null); return v == null ? 0 : act.reduce((a, p) => a + (p.debut <= d ? p.nbActions * v - p.montant : 0), 0); };
    let a = 0, b = 0; const P = ev.map(([d, t, m, g]) => { a += m; b += g; return { d, t, a, b, h: hausse(d) }; }), der = { d: auj, t: '', a, b, h: hausse(auj) }, F = [];
    let c = b; if (avenir) { const Q = []; pl.forEach(p => { if (p.nature === 'pret' && p.statut === 'en_cours') p.echeancier.forEach(e => { if (e.le > auj) Q.push([e.le, p.libelle, e.interets, e.capital]); }); }); Q.sort((x, y) => x[0] < y[0] ? -1 : 1).forEach(([d, l, i, k]) => { c += i; F.push({ d, t: `${I.date(d)} : intérêts prévus à ${l}, ${nu(eu(i))}${k ? ', et votre prêt est rendu' : ''}`, a, b: c, h: der.h }); }); }
    const T = [...P, ...F], t0 = J(P[0].d), t1 = Math.max(J(F.length ? F[F.length - 1].d : auj), t0 + 30), tel = innerWidth < 640, W = tel ? 400 : 1000, H = tel ? 190 : 230;
    const P1 = x => x.a + x.b, P2 = x => P1(x) + x.h, mx = Math.max(...T.map(x => Math.max(P1(x), P2(x))), P2(der)) * 1.08 || 1, X = d => +((J(d) - t0) / (t1 - t0) * (W - 24) + 12).toFixed(1), Y = v => +(H - v / mx * H).toFixed(1), fin = W - 12;
    const pas = (k, A, z) => A.map((x, q) => (q ? `V${Y(k(x))}` : `M${X(x.d)},${Y(k(x))}`) + `H${q < A.length - 1 ? X(A[q + 1].d) : z}`).join(''), xa = F.length ? X(auj) : fin;
    const tr = (d, col, o) => `<path d="${d}" fill="none" stroke="${col}" stroke-width="2.5" ${o ? 'stroke-dasharray="7 6"' : ''}/>`, hp = act.length && T.concat(der).some(x => x.h);
    const as = []; for (let y = +P[0].d.slice(0, 4); y <= new Date(t1 * 864e5).getUTCFullYear(); y++) { const d = `${y}-01-01`; if (J(d) >= t0) as.push([X(d), y]); } if (!as.length) as.push([12, I.moisDe(P[0].d)]);
    return `<svg class="evo" viewBox="0 0 ${W} ${H + 4}" role="img" aria-label="${es(T.map(x => x.t).join(' ; '))}"><path d="M0,${H + .5}H${W}" stroke="#d9cfc2"/><path d="${pas(P1, P, xa)}V${H}H${X(P[0].d)}Z" fill="#8D1D2C" opacity=".08"/>${tr(pas(x => x.a, P, fin), '#8a8178')}${hp ? tr(pas(P2, P.filter(x => x.d >= act.map(p => p.debut).sort()[0]), xa), '#C27A3E') : ''}${tr(pas(P1, P, xa), '#8D1D2C')}${F.length ? (hp ? tr(pas(P2, [der, ...F], fin), '#C27A3E', 1) : '') + tr(pas(P1, [der, ...F], fin), '#8D1D2C', 1) : ''}${T.map(x => `<g class="pe" data-h="${es(x.t)}.${x.b ? ` Gain payé au total : ${nu(eu(x.b))}.` : ''}"><circle cx="${X(x.d)}" cy="${Y(P1(x))}" r="${tel ? 16 : 20}" fill="transparent"/><circle class="v" cx="${X(x.d)}" cy="${Y(P1(x))}" r="6" fill="#8D1D2C" stroke="#fff" stroke-width="2.5"/></g>`).join('')}</svg><div class="evx m">${as.filter((x, i) => !tel || i % 2 === 0).map(([x, y]) => `<span style="left:${Math.min(96, Math.max(4, x / W * 100)).toFixed(1)}%">${y}</span>`).join('')}</div><p class="s" id="evl" aria-live="polite">${es(P[P.length - 1].t)}.</p>`;
  };
})();
