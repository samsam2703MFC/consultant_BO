/* Scouting — recopié du BO consultant (consultant_BO, octobre 2026) : le CRM en
 * garde SA copie, pour toujours. Seules différences : l'API (celle du CRM),
 * Leaflet (celui du CRM), la grille de population (public/geo) et les neutres
 * froids du style A. Le BO l'a retiré le 31/10/2026 : ce fichier est désormais
 * la seule version, à modifier ici. */
/* Scouting commercial — gabarits HTML.
 * Traduction fidèle du template du prototype Design Component
 * (Scouting Belgique.dc.html) : mêmes styles inline, mêmes structures ;
 * {{ x }} → ${c.x}, sc-for → map, sc-if → ternaire.
 *
 * L'écran est rendu par fragments dans des conteneurs stables (voir
 * scouting.js) : le conteneur de la carte Leaflet n'est jamais recréé.
 * x = { A: click, C: change, I: input, esc }.
 * Les libellés marqués data-sc-live sont rafraîchis sans re-rendu pendant
 * le glissement d'un curseur.
 */

const selCss = 'width:100%;padding:8px;border:0.5px solid var(--color-border-secondary);border-radius:6px;background:var(--color-background-secondary);font-size:13px;font-family:var(--font-ui);color:var(--color-text)';
const numCss = 'padding:4px 6px;border:0.5px solid var(--color-border-secondary);border-radius:6px;background:var(--color-background-secondary);font-size:12px;font-family:var(--font-ui);color:var(--color-text);text-align:right;box-sizing:border-box';
const txtCss = 'padding:4px 6px;border:0.5px solid var(--color-border-tertiary);border-radius:6px;background:var(--color-background-secondary);font-size:11px;font-family:var(--font-ui);color:var(--color-text);box-sizing:border-box';
const rowCss = 'display:flex;align-items:baseline;justify-content:space-between;gap:10px;padding:8px 0;border-bottom:0.5px solid var(--color-border-tertiary)';

function opts(list, val){
  return list.map(o => `<option value="${String(o.value).replace(/"/g, '&quot;')}"${String(o.value) === String(val) ? ' selected' : ''}>${o.label}</option>`).join('');
}

function live(key, esc, c){ return `<span data-sc-live="${key}">${esc(c[key])}</span>`; }

/* (i) — l'explication et la formule d'un libellé, dans data-sc-tip ; la bulle
 * est posée par Scouting.showTip() (position fixe, hors des panneaux). */
function info(esc, t){ return t ? `<i class="sc-i" data-sc-tip="${esc(t)}" title="">i</i>` : ''; }

/* --- Bandeau : état du chargement, actions, onglets ------------------------- */
export function renderTop(c, x){
  const { esc } = x;
  return `
  <div style="display:flex;align-items:center;gap:18px;padding:10px 18px;background:var(--color-surface);border-bottom:0.5px solid var(--color-border-tertiary);flex:0 0 auto">
    <div style="display:flex;align-items:center;gap:8px;font-size:11px;color:var(--color-text-muted);min-width:0">
      <div style="width:8px;height:8px;border-radius:50%;flex:0 0 auto;background:${c.statusColor}"></div>
      <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(c.statusLabel)}</span>
    </div>
    <div style="flex:1"></div>
    <button ${x.A(c.ouvrirWiz)} class="btn-secondary" style="padding:7px 12px;font-size:12px;white-space:nowrap;border-color:var(--color-primary);color:var(--color-primary);font-weight:600">Où puis-je ouvrir ?</button>
    <button ${x.A(c.ouvrirPlan)} class="btn-secondary" style="padding:7px 12px;font-size:12px;white-space:nowrap;border-color:#1b5e20;color:#1b5e20;font-weight:600">Plan d'expansion</button>
    <button ${x.A(c.openReseau)} class="btn-secondary" style="padding:7px 12px;font-size:12px;white-space:nowrap">Magasins du réseau</button>
    <button ${x.A(c.toggleTrio)} class="btn-secondary" style="padding:7px 12px;font-size:12px;white-space:nowrap${c.trio ? ';border-color:var(--color-primary);color:var(--color-primary)' : ''}">${c.trio ? 'Une lecture' : 'Trois lectures'}</button>
    <button ${x.A(c.toggleCompare)} class="btn-secondary" style="padding:7px 12px;font-size:12px;white-space:nowrap">${c.compare ? 'Retour à la carte' : 'Comparer 2 arrondissements'}</button>
    <button ${x.A(c.reload)} class="btn-secondary" style="padding:7px 12px;font-size:12px;white-space:nowrap">Recharger les données</button>
    <button ${x.A(c.exportCsv)} class="btn-primary" style="padding:7px 14px;font-size:12px;white-space:nowrap">Exporter les candidats (${c.nCandidates})</button>
  </div>
  <div style="display:flex;gap:4px;padding:0 18px;background:var(--color-surface);border-bottom:0.5px solid var(--color-border-tertiary);flex:0 0 auto">
    ${c.views.map(v => `<button ${x.A(v.go)} class="hv-text" style="border:none;border-bottom:2px solid ${v.border};background:transparent;padding:9px 14px 7px;font-family:var(--font-ui);font-size:12px;font-weight:500;cursor:pointer;color:${v.color}">${esc(v.label)}</button>`).join('')}
  </div>`;
}

/* --- Panneau gauche : ce que la carte montre, puis les réglages, repliables -- */
const OEIL = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M1.6 12S5.6 5 12 5s10.4 7 10.4 7-4 7-10.4 7S1.6 12 1.6 12z"/><circle cx="12" cy="12" r="2.8"/></svg>';
const OEIL_FERME = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 3l18 18M10.6 10.7a2.8 2.8 0 0 0 3.9 3.9M6.4 6.5C3.4 8.4 1.6 12 1.6 12s4 7 10.4 7c1.7 0 3.2-.4 4.5-1M9.5 5.3C10.3 5.1 11.1 5 12 5c6.4 0 10.4 7 10.4 7s-.9 1.6-2.5 3.2"/></svg>';
// Une section repliable : le titre est un bouton, le contenu n'est rendu
// qu'ouvert — les curseurs d'une section fermée n'existent pas.
const pli = (x, esc, c, k, titre, corps) => `
  <button ${x.A(c.pli(k))} class="sc-pli${c.plis[k] ? ' open' : ''}" type="button"><span>${esc(titre)}</span><b>${c.plis[k] ? '−' : '+'}</b></button>
  ${c.plis[k] ? `<div class="sc-pli-c">${corps()}</div>` : ''}`;

export function renderLeft(c, x){
  const { esc } = x;
  const check = (on, fn, extra) => `<input type="checkbox"${on ? ' checked' : ''} ${x.C(fn)} style="accent-color:var(--color-primary);${extra || ''}">`;
  const filtres = () => `
  <div class="t-admin-label" style="margin-bottom:4px">Note Google minimale — ${live('minRatingLabel', esc, c)}${info(esc, c.tips.minRating)}</div>
  <input type="range" min="0" max="5" step="0.1" value="${c.minRating}" ${x.I(c.slideMinRating)} ${x.C(c.setMinRating)}>
  <div style="font-size:11px;color:var(--color-text-muted);margin:2px 0 16px">${live('ratingCoverage', esc, c)}</div>

  <div class="t-admin-label" style="margin-bottom:4px">Ménages minimum par commune — ${live('minHhLabel', esc, c)}${info(esc, c.tips.minHh)}</div>
  <input type="range" min="0" max="30000" step="500" value="${c.minHh}" ${x.I(c.slideMinHh)} ${x.C(c.setMinHh)}>
  <div style="font-size:11px;color:var(--color-text-muted);margin:2px 0 16px">${live('communeCoverage', esc, c)}</div>

  <div class="t-admin-label" style="margin-bottom:4px">Rayon d'exclusion — ${live('radiusLabel', esc, c)}${info(esc, c.tips.radius)}</div>
  <input type="range" min="0.5" max="5" step="0.1" value="${c.radius}" ${x.I(c.slideRadius)} ${x.C(c.setRadius)}>
  <div style="font-size:11px;color:var(--color-text-muted);margin:2px 0 16px">Le rayon des mailles, de la fiche et des zones — ou dessine la zone sur la carte.</div>

  <div class="t-admin-label" style="margin-bottom:4px">Seuil « concurrent fort » — ${live('threshLabel', esc, c)}${info(esc, c.tips.thresh)}</div>
  <input type="range" min="3.5" max="5" step="0.1" value="${c.thresh}" ${x.I(c.slideThresh)} ${x.C(c.setThresh)}>
  <div style="font-size:11px;color:var(--color-text-muted);margin:2px 0 8px">${live('threshHint', esc, c)}</div>`;

  const couches = () => `
  <div class="t-admin-label" style="margin-bottom:8px;color:#1b5e20">+ &nbsp;Potentiel</div>
  <div style="display:flex;flex-direction:column;gap:7px;margin-bottom:14px;border-left:2px solid rgba(27,94,32,.35);padding-left:10px">
    ${c.layersPlus.map(l => `
    <label style="display:flex;align-items:center;gap:8px;font-size:13px;cursor:pointer">
      ${check(l.on, l.toggle)}
      <span>${esc(l.name)}</span>
    </label>`).join('')}
  </div>
  <div class="t-admin-label" style="margin-bottom:8px;color:var(--color-primary)">− &nbsp;Contraintes</div>
  <div style="display:flex;flex-direction:column;gap:7px;margin-bottom:8px;border-left:2px solid rgba(141,29,44,.35);padding-left:10px">
    ${c.layersMinus.map(l => `
    <label style="display:flex;align-items:center;gap:8px;font-size:13px;cursor:pointer">
      ${check(l.on, l.toggle)}
      <span>${esc(l.name)}</span>
    </label>`).join('')}
  </div>`;

  const hyp = () => `
  <div style="display:flex;align-items:baseline;justify-content:flex-end;margin-bottom:8px">
    <button ${x.A(c.exportParams)} style="border:none;background:transparent;padding:0;font-family:var(--font-ui);font-size:11px;color:var(--color-primary);cursor:pointer">Exporter CSV</button>
  </div>
  <div style="font-size:11px;color:var(--color-text-muted);margin-bottom:8px">Enregistrées automatiquement et reprises dans les zones candidates.</div>
  <div style="border:0.5px solid var(--color-border-tertiary);border-radius:8px;overflow:hidden;margin-bottom:10px">
    ${c.params.map((p, i) => `
    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:7px 9px;border-bottom:0.5px solid var(--color-border-tertiary);background:var(--color-surface)">
      <span style="font-size:11px;color:var(--color-text-muted);line-height:1.35;display:inline-flex;align-items:center">${esc(p.k)}${info(esc, p.i)}</span>
      <input id="sc-p${i}" type="number" step="any" value="${esc(p.v)}" ${x.C(p.set)} style="width:68px;flex:0 0 auto;${numCss}">
    </div>`).join('')}
  </div>
  <div style="font-size:11px;color:var(--color-text-muted);line-height:1.5;margin-bottom:8px">${esc(c.empriseHint)}<br><br>Réseau : 416 € (Max&amp;Sandra), 550 € (Berlo), 650 € (Sombreffe), 586 € (Halle). Emprise mesurée 17,8 % à Sombreffe pour 965.644 € TTC sur 110 m², 15,5 % à Halle pour 1.296.881 € TTC sur 250 m².</div>`;

  const calage = () => `
  <div style="font-size:11px;color:var(--color-text-muted);line-height:1.5;margin-bottom:8px;display:inline-flex;align-items:flex-start">${esc(c.calage.intro)}${info(esc, c.calage.tip)}</div>
  <div style="border:0.5px solid var(--color-border-tertiary);border-radius:8px;overflow:hidden;margin-bottom:8px">
    ${c.calage.rows.map(r => `
    <div style="padding:7px 9px;border-bottom:0.5px solid var(--color-border-tertiary);background:var(--color-surface)">
      <div style="display:flex;justify-content:space-between;gap:8px;font-size:12px"><span style="font-weight:500">${esc(r.nom)}</span><span style="font-weight:600;color:${r.ecartColor}">${esc(r.ecart)}</span></div>
      <div style="display:flex;justify-content:space-between;gap:8px;font-size:11px;color:var(--color-text-muted);margin-top:2px"><span>réel ${esc(r.reel)}${r.annualise ? ' · ' + r.mois + ' mois' : ''}</span><span>modèle ${esc(r.modele)}</span></div>
      ${r.prevu ? `<div style="font-size:11px;color:var(--color-text-muted);margin-top:2px">${esc(r.prevu)}</div>` : ''}
      ${r.pos ? '' : `<div style="margin-top:5px"><button ${x.A(r.place)} class="btn-secondary" style="padding:3px 8px;font-size:11px">Placer sur la carte</button></div>`}
    </div>`).join('')}
    ${c.calage.rows.length ? '' : `<div style="padding:8px 9px;font-size:11px;color:var(--color-text-muted)">${esc(c.calage.vide)}</div>`}
  </div>
  ${c.calage.placing ? `<div style="font-size:11px;color:var(--color-primary);font-weight:500;margin-bottom:6px">Clique sur la carte pour placer le magasin.</div>` : ''}
  ${c.calage.med ? `<button ${x.A(c.calage.caler)} class="btn-secondary" style="width:100%;padding:8px;font-size:12px">${esc(c.calage.bouton)}</button>` : ''}
  <div style="font-size:11px;color:var(--color-text-muted);margin:6px 0 8px;line-height:1.5">${esc(c.calage.note)}</div>`;

  const sources = () => `
  <div class="t-admin-label" style="margin-bottom:6px;display:inline-flex;align-items:center">Population${info(esc, c.popTip)}</div>
  <div style="font-size:11px;color:var(--color-text-muted);line-height:1.5;margin-bottom:8px">${esc(c.popCoverage)}</div>
  <label style="display:block;font-size:12px;color:var(--color-text);border:0.5px dashed var(--color-border-secondary);border-radius:8px;padding:10px;text-align:center;cursor:pointer;margin-bottom:16px">
    Importer un CSV StatBel (code NIS ; population)
    <input type="file" accept=".csv,.txt" ${x.C(c.importPops)} style="display:none">
  </label>
  <div class="t-admin-label" style="margin-bottom:6px">Notes Google</div>
  <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;padding:8px 9px;border:0.5px solid var(--color-border-tertiary);border-radius:8px;background:var(--color-background-secondary)">
    <div style="width:8px;height:8px;border-radius:50%;flex:0 0 auto;background:${c.gOk ? '#1b5e20' : '#8D1D2C'}"></div>
    <div style="flex:1;font-size:11px;line-height:1.45;color:var(--color-text)">${esc(c.gLabel)}</div>
    ${c.gOk ? '' : `<button ${x.A(c.goParams)} class="btn-secondary" style="flex:0 0 auto;padding:4px 9px;font-size:11px">Paramètres</button>`}
  </div>
  <button ${x.A(c.enrich)} class="btn-secondary" style="width:100%;padding:8px;font-size:12px${c.gOk ? '' : ';opacity:.6'}">${esc(c.enrichLabel)}</button>
  <div style="font-size:11px;color:var(--color-text-muted);margin:6px 0 8px;line-height:1.5">${esc(c.gkeyHint)}</div>`;

  return `
  <div class="t-admin-label" style="margin-bottom:6px">Chercher une ville</div>
  <div class="sc-ville">
    <input id="sc-ville" type="text" autocomplete="off" spellcheck="false" placeholder="Nom de commune" value="${esc(c.ville)}" ${x.I(c.setVille)} ${x.K(c.villeEntree)} title="Entrée ouvre la fiche de la première commune trouvée, Maj+Entrée son dossier d'implantation">
    ${c.villes.length ? `<div class="res">${c.villes.map(v => `
      <div class="l"><button ${x.A(v.aller)}><span class="n">${esc(v.nom)}</span><span class="m">${esc(v.meta)}</span></button><button ${x.A(v.dossier)} class="d" title="Ouvrir le dossier d'implantation de ${esc(v.nom)} — à imprimer ou à télécharger">Dossier</button></div>`).join('')}</div>` : ''}
    ${c.villeVide ? `<div class="vide">${esc(c.villeVide)}</div>` : ''}
  </div>

  <div class="t-admin-label" style="margin-bottom:6px;display:inline-flex;align-items:center">Ce que la carte montre${info(esc, c.themeTip)}</div>
  <div class="sc-theme">
    ${c.themes.map(t => `<button ${x.A(t.pick)} type="button" class="${t.on ? 'on' : ''}${c.echelle !== 'maille' && (t.k === 'ca' || t.k === 'score') ? ' loin' : ''}" title="${esc(t.tip)}"><span>${esc(t.label)}${c.echelle !== 'maille' && (t.k === 'ca' || t.k === 'score') ? ' <small>maille seulement</small>' : ''}</span>${t.on ? '<i>●</i>' : ''}</button>`).join('')}
  </div>
  ${c.themeLegend.rows.length ? `
  <div class="sc-leg">
    ${c.themeLegend.rows.map(r => `
    <div class="r${r.off ? ' off' : ''}">
      <button ${x.A(r.toggle)} class="oe" type="button" title="${r.off ? 'Rallumer' : 'Éteindre'} cette classe">${r.off ? OEIL_FERME : OEIL}</button>
      <span class="sw" style="background:${r.color}"></span>
      <span class="tx">${esc(r.label)}</span>
      <span class="n">${esc(r.n)}</span>
    </div>`).join('')}
  </div>` : ''}
  <div style="font-size:11px;color:var(--color-text-muted);line-height:1.45;margin-bottom:12px">${esc(c.themeLegend.note)}</div>

  <div class="t-admin-label" style="margin-bottom:6px">Échelle de lecture</div>
  <div class="sc-ech">${c.echelles.map(e => `<button ${x.A(e.pick)} type="button"${e.on ? ' class="on"' : ''}>${esc(e.label)}</button>`).join('')}</div>
  ${c.echelleNote ? `<div style="font-size:11px;color:var(--color-text-muted);line-height:1.45;margin-bottom:18px">${esc(c.echelleNote)}</div>` : '<div style="height:18px"></div>'}

  <div class="t-admin-label" style="margin-bottom:8px">Provinces &amp; régions</div>
  <div style="display:flex;flex-direction:column;gap:6px;margin-bottom:16px">
    ${c.provinces.map(p => `
    <label style="display:flex;align-items:center;gap:8px;font-size:13px;cursor:pointer">
      ${check(p.on, p.toggle)}
      <span style="flex:1">${esc(p.name)}</span>
      <span style="font-size:11px;color:var(--color-text-muted)">${esc(p.count)}</span>
    </label>`).join('')}
  </div>

  <div class="t-admin-label" style="margin-bottom:6px">Arrondissement</div>
  <select ${x.C(c.setArr)} style="${selCss};margin-bottom:16px">${opts(c.arrOptions, c.arr)}</select>

  ${pli(x, esc, c, 'filtres', 'Filtres — note, ménages, rayon, seuil', filtres)}

  <div style="height:0.5px;background:var(--color-border-tertiary);margin:16px 0"></div>

  <div class="t-admin-label" style="margin-bottom:8px">Lecture de la carte</div>
  <label style="display:flex;align-items:center;gap:10px;padding:10px 12px;border:1px solid rgba(27,94,32,.35);border-radius:8px;background:rgba(27,94,32,.07);cursor:pointer;margin-bottom:10px">
    ${check(c.onlyPrio, c.toggleOnlyPrio, 'accent-color:#1b5e20;width:16px;height:16px')}
    <span style="flex:1">
      <span style="display:block;font-size:13px;font-weight:500;color:#1b5e20">Zones intéressantes uniquement</span>
      <span style="display:block;font-size:11px;color:var(--color-text-muted)">Masque concurrents et zones rouges · ${esc(c.prioCount)} zones retenues</span>
    </span>
  </label>
  <div class="t-admin-label" style="margin-bottom:4px">Score minimum — ${live('minScoreLabel', esc, c)} / 100${info(esc, c.tips.minScore)}</div>
  <input type="range" min="0" max="95" step="5" value="${c.minScore}" ${x.I(c.slideMinScore)} ${x.C(c.setMinScore)}>
  <div style="height:12px"></div>
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-bottom:12px">
    <button ${x.A(c.presetPrio)} class="btn-secondary" style="padding:8px 6px;font-size:12px">Opportunités</button>
    <button ${x.A(c.presetConc)} class="btn-secondary" style="padding:8px 6px;font-size:12px">Concurrence</button>
  </div>
  ${pli(x, esc, c, 'couches', 'Couches — potentiel et contraintes', couches)}

  <div style="height:0.5px;background:var(--color-border-tertiary);margin:16px 0"></div>

  ${pli(x, esc, c, 'hyp', 'Hypothèses du modèle — ' + c.params.length + ' valeurs', hyp)}
  ${pli(x, esc, c, 'calage', 'Calage sur le réseau', calage)}
  ${pli(x, esc, c, 'sources', 'Population · Notes Google', sources)}
  <div style="font-size:11px;color:var(--color-text-muted);line-height:1.45;margin-top:4px">Repliés : ce sont des réglages, pas une lecture. La carte s'ouvre sur ce qu'elle montre.</div>`;
}

/* --- Habillage de la carte : outils de dessin, légende, ligne d'état, voile -- */
const ICONE = {
  point: '<path d="M12 21s7-5.6 7-11a7 7 0 1 0-14 0c0 5.4 7 11 7 11z"/><circle cx="12" cy="10" r="2.4"/>',
  cercle: '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="1.4" fill="currentColor"/>',
  polygone: '<path d="M5 9l7-5 7 6-3 9H8z"/>',
  rectangle: '<rect x="4.5" y="6.5" width="15" height="11" rx="1"/>',
  isochrone: '<path d="M12 3.5c4 2 6.5 4.6 6.5 8.5S16 18.5 12 20.5 5.5 15.9 5.5 12 8 5.5 12 3.5z"/><circle cx="12" cy="12" r="2"/>',
  gomme: '<path d="M8 20h11"/><path d="M15.5 4.5l4 4-9 9-4-4z"/>'
};
ICONE.concurrent = '<path d="M12 21s-7-5.6-7-11a7 7 0 0 1 14 0c0 5.4-7 11-7 11z"/><path d="M12 7v6M9 10h6"/>';
const ico = k => `<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONE[k] || ''}</svg>`;

export function renderMapUi(c, x){
  const { esc } = x;
  return `
  <div class="sc-outils" title="">
    ${c.tools.map(t => `<button ${x.A(t.pick)} type="button" class="${t.on ? 'on' : ''}" title="${esc(t.label + ' — ' + t.tip)}">${ico(t.k)}</button>`).join('')}
    <div class="sep"></div>
    <button ${x.A(c.effacerZone)} type="button" title="Effacer la zone et fermer la fiche">${ico('gomme')}</button>
  </div>
  ${c.tool !== 'point' || c.dessinHint ? `
  <div class="sc-dessin">
    ${esc(c.dessinHint)}
    ${c.tool === 'isochrone' ? `<select ${x.C(c.setIso)} style="${selCss}">${opts(c.isoChoix, c.iso)}</select>` : ''}
  </div>` : ''}
  ${c.concForm ? `
  <div class="sc-dessin" style="width:300px">
    <div style="font-size:12px;font-weight:600;margin-bottom:6px">Nouveau concurrent${c.concForm.commune ? ' · ' + esc(c.concForm.commune) : ''}</div>
    <input id="sc-cf-nom" type="text" maxlength="200" placeholder="Nom du commerce" value="${esc(c.concForm.name)}" ${x.C(c.concForm.set('name'))} style="width:100%;${txtCss}">
    <div style="display:flex;gap:6px;margin-top:6px">
      <select id="sc-cf-type" ${x.C(c.concForm.set('type'))} style="${selCss};flex:1">${c.concForm.types.map(t => `<option value="${esc(t[0])}"${t[0] === c.concForm.type ? ' selected' : ''}>${esc(t[1])}</option>`).join('')}</select>
      <input id="sc-cf-note" type="number" min="0" max="5" step="0.1" placeholder="note /5" value="${esc(c.concForm.rating)}" ${x.C(c.concForm.set('rating'))} style="width:66px;${numCss}">
    </div>
    <input id="sc-cf-com" type="text" maxlength="200" placeholder="Vu sur place : surface, parking, horaires, offre…" value="${esc(c.concForm.comment)}" ${x.C(c.concForm.set('comment'))} style="width:100%;margin-top:6px;${txtCss}">
    <div style="display:flex;gap:6px;margin-top:8px">
      <button ${x.A(c.concForm.save)} type="button" class="btn-primary" style="flex:1;padding:7px;font-size:12px">Ajouter à l'étude</button>
      <button ${x.A(c.concForm.annuler)} type="button" class="btn-secondary" style="padding:7px 10px;font-size:12px">Annuler</button>
    </div>
  </div>` : ''}
  ${c.trio ? c.trioPans.map(pn => `
  <div class="sc-cap p${pn.i}">
    ${pn.select ? `<select ${x.C(pn.select.set)} style="${selCss};padding:5px 7px;font-size:12px;font-weight:600">${opts(c.trioChoix, pn.select.value)}</select>`
      : `<div style="font-size:11.5px;font-weight:600;padding:2px 0 4px;line-height:1.3" title="Le thème choisi dans le panneau de gauche">${esc(pn.label)}</div>`}
    ${pn.rows.map(r => `<div class="r"><span class="sw" style="background:${r.color}"></span><span class="tx">${esc(r.label)}</span><span class="n">${esc(r.n)}</span></div>`).join('')}
  </div>`).join('') : ''}
  <div class="sc-legende" style="position:absolute;top:12px;right:12px;z-index:500;background:var(--color-surface);border:0.5px solid var(--color-border-tertiary);border-radius:12px;padding:12px 14px;width:208px;box-shadow:0 2px 10px rgba(0,0,0,.08)">
    <div class="t-admin-label" style="margin-bottom:8px">Légende</div>
    ${c.legend.map(i => `
    <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:11px;line-height:1.3">
      <div style="width:12px;height:12px;border-radius:50%;flex:0 0 auto;background:${i.color};border:${i.border ? '2px solid ' + i.border : '1px solid rgba(0,0,0,.15)'}"></div>
      <span>${esc(i.label)}</span>
    </div>`).join('')}
    <div style="height:0.5px;background:var(--color-border-tertiary);margin:8px 0"></div>
    <div style="font-size:11px;color:var(--color-text-muted);line-height:1.4">Un clic évalue un point dans son rayon ; les outils à gauche dessinent la zone — cercle, polygone, rectangle, isochrone.</div>
  </div>

  ${c.candEncart ? `
  <div class="sc-cand-encart" style="position:absolute;bottom:14px;right:12px;z-index:500;background:var(--color-surface);border:0.5px solid var(--color-border-tertiary);border-radius:12px;padding:10px 14px;width:268px;font-size:12px">
    <div style="display:flex;align-items:center;gap:8px;margin-bottom:${c.candEncart.n ? 6 : 0}px"><span style="flex:1">Mes zones candidates · ${c.candEncart.n}</span>${c.candEncart.n ? `<button ${x.A(c.candEncart.plan)} style="border:0;background:none;padding:0;color:var(--color-primary);font:inherit;font-size:12px;cursor:pointer">Plan d’expansion ›</button>` : ''}</div>
    ${c.candEncart.lignes.map(l => `<div ${x.A(l.aller)} style="display:flex;align-items:center;gap:8px;padding:3px 0;cursor:pointer" title="Voir sur la carte"><span style="width:20px;height:20px;border-radius:50%;background:#1b5e20;color:#fff;font-size:10px;display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto">${l.num}</span><span style="flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${esc(l.nom)}</span><span style="color:var(--color-text-muted);white-space:nowrap">${esc(l.ca)}</span></div>`).join('')}
    ${c.candEncart.autres ? `<div style="color:var(--color-text-muted);font-size:11px;margin-top:2px">+ ${c.candEncart.autres} autre${c.candEncart.autres > 1 ? 's' : ''}</div>` : ''}
    ${c.candEncart.n ? '' : `<div style="color:var(--color-text-muted);font-size:11px">Aucune zone retenue.</div>`}
  </div>` : ''}
  <div class="sc-etat" style="position:absolute;bottom:14px;left:14px;z-index:500;background:var(--color-surface);border:0.5px solid var(--color-border-tertiary);border-radius:10px;padding:8px 12px;font-size:11px;color:var(--color-text-muted)">${live('statsLine', esc, c)}</div>

  ${c.wiz.fait && !c.wiz.etape ? `
  <div class="wz-rappel">
    <span class="t">${c.wiz.nChauds ? c.wiz.nChauds + ' point' + (c.wiz.nChauds > 1 ? 's' : '') + ' chaud' + (c.wiz.nChauds > 1 ? 's' : '') : 'Aucun emplacement'}</span>
    ${c.wiz.resume.map(r => `<span class="ch">${esc(r)}</span>`).join('')}
    <span class="sp"></span>
    ${c.wiz.obstacle ? `<span class="ch" style="background:#FBEFE0;color:#B26A00">${esc(c.wiz.obstacle)}</span>` : ''}
    ${c.wiz.caRange ? `<span class="ch ok">${esc(c.wiz.caRange)}</span>` : ''}
    <button ${x.A(c.wiz.rouvrir)} class="btn-secondary" style="padding:4px 11px;font-size:11px">Modifier</button>
    <button ${x.A(c.wiz.cacher)} class="btn-secondary" style="padding:4px 9px;font-size:11px">✕</button>
  </div>` : ''}

  ${c.veil ? `
  <div style="position:absolute;inset:0;z-index:600;background:rgba(234,228,220,.86);display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px">
    <div style="width:34px;height:34px;border:3px solid rgba(141,29,44,.2);border-top-color:var(--color-primary);border-radius:50%;animation:sc-spin 800ms linear infinite"></div>
    <div style="font-size:13px;color:var(--color-text)">${esc(c.progress)}</div>
  </div>` : ''}`;
}

/* --- Panneau droit : fiche zone / distribution, candidats retenus ---------- */
export function renderRight(c, x){
  const { esc } = x;
  const sel = c.hasSel ? `
  <div>
    <div class="t-admin-label" style="margin-bottom:4px">${c.selRang ? 'Point chaud nº' + c.selRang : c.selZone ? 'Zone dessinée' : 'Zone candidate'}</div>
    <div class="t-section-title" style="font-size:18px;margin-bottom:2px">${esc(c.selCommune)}</div>
    <div style="font-size:12px;color:var(--color-text-muted);margin-bottom:${c.selZone ? 4 : 14}px">${esc(c.selGeo)}</div>
    ${c.selZone ? `<div style="font-size:12px;font-weight:500;color:#1b5e20;margin-bottom:14px">${esc(c.selZone)}</div>` : ''}

    <div style="background:${c.selVerdictBg};border-radius:10px;padding:12px 14px;margin-bottom:16px">
      <div style="font-size:12px;color:${c.selVerdictColor};font-weight:600;margin-bottom:2px">${esc(c.selVerdict)}</div>
      <div style="font-size:11px;color:var(--color-text-muted);line-height:1.5">${esc(c.selVerdictNote)}</div>
    </div>

    ${c.selRows.map(r => `
    <div style="${rowCss}">
      <span style="font-size:12px;color:var(--color-text-muted);display:inline-flex;align-items:center">${esc(r.k)}${info(esc, r.i)}</span>
      <span style="font-size:13px;font-weight:500;text-align:right">${esc(r.v)}</span>
    </div>`).join('')}

    <div style="display:flex;align-items:baseline;justify-content:space-between;gap:10px;padding:14px 0 4px">
      <span style="font-size:13px;font-weight:500;display:inline-flex;align-items:center">CA annuel estimé TTC${info(esc, c.tips.ca)}</span>
      <span style="font-family:var(--font-display);font-size:22px;color:var(--color-primary)">${esc(c.selCa)}</span>
    </div>
    <div style="font-size:11px;color:var(--color-text-muted);margin-bottom:14px">${esc(c.selCaDetail)}</div>
    ${c.selDisque ? `<div style="font-size:11px;line-height:1.5;color:var(--color-text);background:var(--color-background-secondary);border-radius:8px;padding:9px 11px;margin-bottom:14px">${esc(c.selDisque)}</div>` : ''}

    ${c.selRetenue ? `<div style="display:flex;align-items:center;gap:8px;border:0.5px solid var(--color-border-tertiary);border-radius:8px;padding:9px 12px;font-size:12px;color:#1b5e20">✓ Zone candidate nº${c.selRetenue.num}<button ${x.A(c.selRetenue.plan)} class="btn-secondary" style="margin-left:auto;padding:4px 9px;font-size:11px">Plan d’expansion ›</button></div>`
      : `<button ${x.A(c.addCandidate)} class="btn-primary" style="width:100%;padding:10px" title="L’ajouter aux zones candidates : elle entre dans le plan d’expansion « Mes zones candidates »">＋ Retenir comme zone candidate</button>`}
    <button ${x.A(c.ouvrirDossier)} class="btn-secondary" style="width:100%;padding:9px;margin-top:8px;font-size:12px">Éditer le dossier d'implantation</button>

    <div style="display:flex;align-items:baseline;justify-content:space-between;margin:20px 0 4px">
      <div class="t-admin-label">Concurrents dans le rayon</div>
      <div class="t-admin-label" style="letter-spacing:0">Note / 5</div>
    </div>
    <div style="font-size:11px;color:var(--color-text-muted);margin-bottom:8px;line-height:1.5">Saisis une note pour requalifier un concurrent : elle prime sur Google et recalcule zone rouge, emprise et CA.</div>
    ${c.googleRayon.ok ? `<button ${x.A(c.googleRayon.charger)} class="btn-secondary" ${c.googleRayon.busy ? 'disabled' : ''} style="width:100%;padding:8px;margin-bottom:8px;font-size:12px">${c.googleRayon.busy ? esc(c.googleRayon.txt) : 'Charger notes et photos Google'}</button>` : ''}
    ${c.selCompetitors.map(k => `
    <div style="display:flex;align-items:center;gap:8px;padding:7px 0;border-bottom:0.5px solid var(--color-border-tertiary)">
      ${k.photo ? `<img src="${k.photo}" alt="" style="width:44px;height:44px;object-fit:cover;border-radius:6px;flex:0 0 auto">` : `<div style="width:8px;height:8px;border-radius:50%;flex:0 0 auto;background:${k.color}"></div>`}
      <div style="flex:1;min-width:0">
        <div style="font-size:12px;font-weight:500;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${k.photo ? `<span style="display:inline-block;width:7px;height:7px;border-radius:50%;margin-right:5px;vertical-align:1px;background:${k.color}"></span>` : ''}${esc(k.name)}${k.url ? ` <a href="${esc(k.url)}" target="_blank" rel="noopener" style="font-weight:400;font-size:10px;color:var(--color-text-muted)">Google ↗</a>` : ''}</div>
        <div style="font-size:11px;color:var(--color-text-muted)">${esc(k.meta)} · ${esc(k.dist)}${k.manual ? ` · ajouté à la main · <button ${x.A(k.retirer)} type="button" title="Retirer ce commerce ajouté à la main" style="border:none;background:transparent;color:var(--color-primary);cursor:pointer;font-size:11px;padding:0;font-family:inherit">retirer</button>` : ''}</div>
        <input id="sc-sm-${esc(k.id)}" type="text" maxlength="200" placeholder="Commentaire terrain (200 car.)" value="${esc(k.comment)}" ${x.C(k.setComment)} style="width:100%;margin-top:4px;${txtCss}">
        <div style="display:flex;align-items:center;gap:6px;margin-top:4px">
          <select id="sc-st-${esc(k.id)}" ${x.C(k.setType)} title="Le type réel du commerce, vu sur place : une sandwicherie pèse 0,3 boulangerie, une friterie 0,15, un supermarché 0,35" style="${selCss};flex:1 1 0;min-width:0;padding:4px 6px;font-size:11px">${k.types.map(t => `<option value="${esc(t[0])}"${t[0] === k.type ? ' selected' : ''}>${esc(t[1])}</option>`).join('')}</select>
          <input id="sc-sf-${esc(k.id)}" type="number" min="0" max="100" step="5" placeholder="force" title="Force vue sur place, 0 à 100 % : elle prime sur la note" value="${esc(k.force)}" ${x.C(k.setForce)} style="width:60px;flex:0 0 auto;${numCss};font-size:11px">
          <label style="display:flex;align-items:center;gap:4px;font-size:10.5px;white-space:nowrap;cursor:pointer" title="Le concurrent de référence de la zone : fort, quoi qu'en dise la note"><input type="checkbox"${k.ref ? ' checked' : ''} ${x.C(k.setRef)} style="accent-color:var(--color-primary);margin:0">réf.</label>
        </div>
      </div>
      <input id="sc-sn-${esc(k.id)}" type="number" min="0" max="5" step="0.1" placeholder="–" value="${esc(k.note)}" ${x.C(k.setNote)} style="width:52px;flex:0 0 auto;${numCss}">
    </div>`).join('')}
  </div>` : `
  <div>
    <div class="t-admin-label" style="margin-bottom:8px">Distribution</div>
    <div style="font-size:12px;color:var(--color-text-muted);line-height:1.6;margin-bottom:14px">${esc(c.histTitle)}</div>
    <div style="display:flex;align-items:flex-end;gap:5px;height:130px;margin-bottom:20px">
      ${c.hist.map(h => `
      <div style="flex:1;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;gap:4px;height:100%">
        <span style="font-size:9px;color:var(--color-text-muted)">${h.n}</span>
        <div style="width:100%;border-radius:3px 3px 0 0;background:${h.color};height:${h.h}"></div>
        <span style="font-size:9px;color:var(--color-text-muted)">${esc(h.label)}</span>
      </div>`).join('')}
    </div>
    <div style="font-size:12px;color:var(--color-text-muted);line-height:1.6">Clique un point blanc de la carte pour évaluer une implantation : ménages accessibles, concurrence, emprise et CA estimé selon le modèle de l'étude Halle.</div>
  </div>`;

  const chauds = `
  <div class="t-admin-label" style="margin:22px 0 6px">Points chauds</div>
  <div style="font-size:11px;color:var(--color-text-muted);line-height:1.5;margin-bottom:8px">${esc(c.chaudsNote)}</div>
  ${c.pointsChauds.map(p => `
  <div id="sc-hot-${p.rang}" ${x.A(p.voir)} class="sc-hot${p.on ? ' on' : ''}" title="Voir sur la carte">
    <span class="r">${p.rang}</span>
    <div style="flex:1;min-width:0">
      <div class="n">${esc(p.commune)}</div>
      <div class="m">${esc(p.meta)}</div>
    </div>
    <div style="flex:0 0 auto;text-align:right">
      <div class="ca">${esc(p.ca)}</div>
      <div class="m">score ${p.score}</div>
    </div>
  </div>`).join('')}`;

  const classement = c.classement ? `
  <div class="t-admin-label" style="margin:${c.hasSel ? 22 : 0}px 0 6px">${esc(c.classement.titre)}</div>
  <div class="sc-rang">
    ${c.classement.tete.map(l => `<div ${x.A(l.aller)} class="l" title="Cadrer la carte"><span class="r">${l.rang}</span><span class="n">${esc(l.nom)}<em>${esc(l.sous)}</em></span><span class="v">${esc(l.v)}<em>${esc(l.unite)}</em></span></div>`).join('')}
  </div>
  <div class="t-admin-label" style="margin:14px 0 6px">${esc(c.classement.titreQueue)}</div>
  <div class="sc-rang">
    ${c.classement.queue.map(l => `<div ${x.A(l.aller)} class="l" title="Cadrer la carte"><span class="r">${l.rang}</span><span class="n">${esc(l.nom)}<em>${esc(l.sous)}</em></span><span class="v">${esc(l.v)}<em>${esc(l.unite)}</em></span></div>`).join('')}
  </div>
  <div style="font-size:11px;color:var(--color-text-muted);line-height:1.5;margin-top:8px">${esc(c.classement.note)}</div>` : '';

  return `${sel}${classement}${chauds}
  <div class="t-admin-label" style="margin:22px 0 8px">Zones candidates retenues</div>
  ${c.candidates.map(k => `
  <div style="display:flex;align-items:center;gap:8px;padding:8px 0;border-bottom:0.5px solid var(--color-border-tertiary)">
    <div style="flex:1;min-width:0">
      <div style="font-size:12px;font-weight:500">${esc(k.name)}</div>
      <div style="font-size:11px;color:var(--color-text-muted)">${esc(k.meta)}</div>
    </div>
    <button ${x.A(k.focus)} class="icon-circle" style="width:22px;height:22px" title="Voir sur la carte">→</button>
    <button ${x.A(k.dossier)} class="icon-circle" style="width:22px;height:22px;font-size:10px;letter-spacing:-.02em" title="Éditer le dossier d'implantation">PDF</button>
    <button ${x.A(k.remove)} class="icon-circle" style="width:22px;height:22px" title="Retirer">×</button>
  </div>`).join('')}
  ${c.noCandidates ? '<div style="font-size:12px;color:var(--color-text-muted)">Aucune zone retenue pour l\'instant.</div>' : ''}`;
}


/* --- Le dossier d'implantation : une page, quatre lectures ----------------- */
/* La même page sert à l'écran (overlay), à la fenêtre d'impression et,
   côté serveur, le PDF reprend les mêmes données. Les styles vivent ici pour
   suivre la page partout où elle va. */
export const DOSS_CSS = `
.sc-doss{font-family:var(--font-ui,Helvetica,Arial,sans-serif);color:#1C1A17;background:#fff;width:210mm;max-width:100%;margin:0 auto;padding:14mm 16mm 16mm;box-sizing:border-box;box-shadow:0 4px 24px rgba(0,0,0,.13);font-size:12px;line-height:1.4}
.sc-doss .hd{display:flex;align-items:flex-start;gap:12px;border-bottom:2px solid #8D1D2C;padding-bottom:10px}
.sc-doss .hd img{height:30px;display:block}
.sc-doss .hd .t{flex:1;min-width:0}
.sc-doss .hd .t b{display:block;font-family:var(--font-display,Georgia,"DejaVu Serif",serif);font-size:21px;line-height:1.15;font-weight:400;margin-top:4px}
.sc-doss .hd .t span{display:block;font-size:11.5px;color:#7A736A;margin-top:2px}
.sc-doss .hd .t em{display:block;font-style:normal;font-size:12px;color:#2d7a3e;font-weight:600;margin-top:3px}
.sc-doss .hd .sc{text-align:right;flex:0 0 auto;padding-top:6px}
.sc-doss .hd .sc b{display:block;font-family:var(--font-display,Georgia,"DejaVu Serif",serif);font-size:32px;line-height:1;color:#2d7a3e;font-weight:400}
.sc-doss .hd .sc span{font-size:9.5px;color:#7A736A;letter-spacing:.08em;text-transform:uppercase}
/* le dossier : la marque en haut avec la date d'édition, le titre en dessous — comme le PDF */
.sc-doss .hd.hdd{display:block;border-bottom:0;padding-bottom:0}
.sc-doss .hdd .hd1{display:flex;align-items:flex-end;justify-content:space-between;gap:12px;border-bottom:2px solid #8D1D2C;padding-bottom:10px}
.sc-doss .hdd .hd1 img{height:36px;display:block}
.sc-doss .hdd .hd1 .marque{font-family:var(--font-display,Georgia,"DejaVu Serif",serif);font-size:18px;font-weight:400}
.sc-doss .hdd .hd1 .ed{font-size:11px;color:#7A736A;text-align:right;line-height:1.55}
.sc-doss .hdd .hd2{display:flex;align-items:flex-start;gap:16px;margin-top:8px}
.sc-doss .hdd .hd2 .t b{font-size:27px;margin-top:6px;letter-spacing:-.01em}
.sc-doss .hdd .hd2 .t span{margin-top:4px}
.sc-doss .hdd .hd2 .t em{margin-top:4px}
.sc-doss .hdd .hd2 .sc{padding-top:12px}
.sc-doss .hdd .hd2 .sc b{font-size:40px}
.sc-doss h3{font-family:var(--font-display,Georgia,"DejaVu Serif",serif);font-weight:400;font-size:15px;margin:18px 0 8px;padding-bottom:4px;border-bottom:1.4px solid #8D1D2C}
.sc-doss .verdict{border-radius:8px;padding:10px 12px;margin:14px 0 0}
.sc-doss .verdict b{display:block;font-size:12.5px;margin-bottom:2px}
.sc-doss .verdict span{font-size:11px;color:#7A736A;line-height:1.5}
.sc-doss .carte{width:100%;height:auto;display:block;border:1px solid #E6E0D8;border-radius:6px}
.sc-doss .attente{height:200px;display:flex;align-items:center;justify-content:center;border:1px dashed #E6E0D8;border-radius:6px;color:#7A736A;font-size:12px}
.sc-doss .legende{font-size:10.5px;color:#7A736A;margin-top:5px;line-height:1.5}
.sc-doss .q{display:grid;grid-template-columns:repeat(4,1fr);gap:9px}
.sc-doss .q>div{border:1px solid #E6E0D8;border-radius:8px;background:#FBF9F5;padding:8px 10px}
.sc-doss .q .k{font-size:9.5px;letter-spacing:.08em;text-transform:uppercase;color:#7A736A;min-height:24px}
.sc-doss .q .v{font-family:var(--font-display,Georgia,"DejaVu Serif",serif);font-size:19px;line-height:1.1;margin-top:3px}
.sc-doss .q .s{font-size:10px;color:#7A736A;margin-top:2px}
.sc-doss table{width:100%;border-collapse:collapse;font-size:11.5px}
.sc-doss th{text-align:right;font-size:9.5px;letter-spacing:.07em;text-transform:uppercase;color:#7A736A;font-weight:400;padding:5px 6px;border-bottom:1px solid #1C1A17}
.sc-doss td{text-align:right;padding:5px 6px;border-bottom:.5px solid #E6E0D8;vertical-align:top;font-variant-numeric:tabular-nums}
.sc-doss .l{text-align:left}.sc-doss .mut{color:#7A736A}.sc-doss .acc{color:#8D1D2C}.sc-doss .ok{color:#2d7a3e}.sc-doss td.n{white-space:nowrap}
.sc-doss td.com{min-width:124px}
.sc-doss table.garde th.v5,.sc-doss table.garde td.v5{background:rgba(27,94,32,.10)}
.sc-doss table.garde th.v10,.sc-doss table.garde td.v10{background:rgba(139,195,74,.16)}
.sc-doss table.garde tr.kv td{padding-top:7px;padding-bottom:7px}
.sc-doss table.garde tr.kv td b{font-weight:600}
.sc-doss table.rampe{margin-top:12px}
.sc-doss .attente.ligne{height:auto;padding:9px 12px;justify-content:flex-start;margin-bottom:8px}
.sc-doss .ccard{border:0.5px solid #E6E0D8;border-radius:8px;margin:0 0 10px;background:#fff;overflow:hidden}
.sc-doss .note + .ccard{margin-top:14px}
.sc-doss .ccard.fort{border-color:rgba(141,29,44,.45)}
.sc-doss .chead{display:flex;flex-wrap:wrap;align-items:baseline;gap:4px 10px;padding:8px 12px;background:#FBF9F5;font-size:12px}
.sc-doss .chead .num{color:#7A736A;font-variant-numeric:tabular-nums}
.sc-doss .chead b{font-size:13px}
.sc-doss .chead .chiffres{margin-left:auto;display:flex;gap:12px;font-variant-numeric:tabular-nums;white-space:nowrap}
.sc-doss .cbody{display:flex;gap:12px;padding:10px 12px}
.sc-doss .gcard{display:flex;gap:12px;border:0.5px solid #E6E0D8;border-radius:8px;padding:10px 12px;margin-bottom:10px;background:#fff}
.sc-doss .gphoto{flex:0 0 150px}.sc-doss .gphoto img{width:150px;height:auto;display:block;border-radius:5px}
.sc-doss .gcred{font-size:9px;color:#7A736A;margin-top:3px}
.sc-doss .gtxt{flex:1;min-width:0}.sc-doss .gnom{font-size:13px;font-weight:600}.sc-doss .gnote{color:#2d7a3e}
.sc-doss .gadr{font-size:11px;color:#7A736A;margin:2px 0 6px}
.sc-doss .gavis{font-size:11.5px;line-height:1.5;margin-top:4px}
.sc-doss .motfin{border:1.5px solid #8D1D2C;border-radius:8px;padding:14px 16px;margin-top:18px;font-family:Georgia,"DejaVu Serif",serif;font-size:13.5px;line-height:1.6}
.sc-doss .motfin .k{font-family:var(--font-ui,Helvetica,Arial,sans-serif);font-size:9.5px;letter-spacing:.09em;text-transform:uppercase;color:#8D1D2C;margin-bottom:6px}
.sc-doss .hl{display:inline-block;padding:3px 8px;border-radius:6px;font-weight:600;background:#EDE7DE}
.sc-doss .hl.pos{background:rgba(27,94,32,.12);color:#1b5e20}
.sc-doss .hl.neg{background:rgba(141,29,44,.12);color:#8D1D2C}
.sc-doss .motfin table.mini{margin:10px 0 0;font-family:var(--font-ui,Helvetica,Arial,sans-serif);font-size:11.5px}
.sc-doss .motfin table.mini th,.sc-doss .motfin table.mini td{padding:4px 6px}
.sc-doss .motfin table.mini td.cur{background:rgba(141,29,44,.08);font-weight:600;border-radius:4px}
.sc-doss .motfin table.mini td.cur small{display:block;font-size:9px;font-weight:500;color:#8D1D2C;letter-spacing:.05em;text-transform:uppercase}
.sc-doss table.plan th,.sc-doss table.plan td{padding:5px 4px}
.sc-doss table.reseau td{vertical-align:middle;white-space:nowrap}
.sc-doss table.reseau tr.p td{border-bottom:0;padding-bottom:1px}
.sc-doss table.reseau tr.p td[rowspan]{border-bottom:.5px solid #E6E0D8}
.sc-doss table.reseau tr.r td{padding-top:1px}
.sc-doss table.reseau td.mut{font-size:10px;letter-spacing:.04em;text-transform:uppercase}
.sc-doss table.plan th{white-space:normal;hyphens:manual}
.sc-doss tr.tot td{font-weight:600;border-top:1px solid #1C1A17;border-bottom:0;background:#FBF9F5}
.sc-doss .ch{display:inline-block;font-size:9.5px;font-weight:600;border-radius:9px;padding:1px 7px;background:#EDE7DE;color:#1C1A17;margin-left:5px;white-space:nowrap}
.sc-doss .note{border:1px solid #E6E0D8;border-radius:8px;background:#FBF9F5;padding:9px 11px;font-size:10.5px;color:#7A736A;line-height:1.6;margin-top:10px}
.sc-doss .note b{color:#1C1A17}
.sc-doss .hyp{display:grid;grid-template-columns:1fr 1fr;gap:0 18px}
.sc-doss .hyp div{display:flex;justify-content:space-between;gap:8px;padding:4px 0;border-bottom:.5px solid #E6E0D8;font-size:11px}
.sc-doss .hyp div span{color:#7A736A}
/* le plan d'expansion : une feuille par province */
.sc-doss + .sc-doss{margin-top:18px}
.sc-doss .hd .t small{display:block;font-size:9.5px;letter-spacing:.09em;text-transform:uppercase;color:#8D1D2C;font-weight:600}
.sc-doss .duo{display:grid;grid-template-columns:1fr 1fr;gap:18px;align-items:start}
.sc-doss .k2{font-size:9.5px;letter-spacing:.08em;text-transform:uppercase;color:#7A736A;margin:2px 0 6px}
.sc-doss table.notes td{vertical-align:middle}
.sc-doss table.notes td:nth-child(n+3){white-space:nowrap}
.sc-doss table.plan{font-size:11px}
.sc-doss table.plan td.com{min-width:108px}
.sc-doss td.bar{width:30%}
.sc-doss td.bar i{display:block;height:7px;border-radius:4px;background:#d8cfc3}
.sc-doss td.bar i.s{background:#e6dfd5}.sc-doss td.bar i.c{background:#c17a2a}.sc-doss td.bar i.f{background:#8D1D2C}
.sc-doss .tag{display:inline-block;font-size:9px;font-weight:600;border-radius:8px;padding:0 6px;background:#EDE7DE;color:#5f574f;margin-left:6px;vertical-align:1px}
.sc-doss .lien{border:0;background:none;padding:0;font:inherit;font-weight:600;color:#1C1A17;cursor:pointer;text-align:left;text-decoration:underline;text-decoration-color:#d8cfc3;text-underline-offset:3px}
.sc-doss .lien:hover{color:#8D1D2C;text-decoration-color:#8D1D2C}
`;
export const DOSS_PRINT = `
@page{size:A4;margin:14mm 15mm 18mm}
body{margin:0;background:#fff}
.sc-doss{box-shadow:none;width:auto;max-width:none;padding:0}
.sc-doss h3{page-break-after:avoid}
.sc-doss tr,.sc-doss .q>div,.sc-doss .note{page-break-inside:avoid}
.sc-doss + .sc-doss{margin-top:0}
.sc-doss.saut{page-break-before:always}
`;

// Les sections de l'étude de marché locale : en attente tant qu'OpenStreetMap
// n'a pas répondu, puis cinq tableaux.
function etudeLocale(d, esc){
  const tr = (fr, nl) => d.lang === 'nl' ? nl : fr;
  if (!d.etude) return d.etudeAttente ? `<h3>${tr('L\'étude de marché locale', 'De lokale marktstudie')}</h3><div class="attente">${esc(d.etudeAttente)}</div>` : '';
  const table = (titre, rows, tetes, vide, note, gauche) => `
    <h3>${titre}</h3>
    ${rows.length ? `<table><tr>${tetes.map((t, i) => `<th${i < (gauche || 2) ? ' class="l"' : ''}${i === tetes.length - 1 && gauche === 1 ? ' class="l" style="padding-left:12px"' : ''}>${esc(t)}</th>`).join('')}</tr>
      ${rows.map(r => `<tr>${r.map((c, i) => `<td class="${i === 0 ? 'l' : (gauche === 1 ? (i === r.length - 1 ? 'l mut' : 'n') : (i === 1 ? 'l mut' : 'n'))}"${gauche === 1 && i === r.length - 1 ? ' style="padding-left:12px"' : ''}>${i === 0 ? '<b>' + esc(c) + '</b>' : esc(c)}</td>`).join('')}</tr>`).join('')}
    </table>${note ? `<div class="legende">${esc(note)}</div>` : ''}` : `<p class="mut" style="font-size:11.5px">${esc(vide)}</p>`}`;
  const bandes = [tr('Genre', 'Soort'), '< 1 km', '< 2 km', '< 3 km', tr('Dans le rayon', 'Binnen de straal'), tr('Le plus proche', 'Dichtstbijzijnde')];
  return table(tr('La concurrence indirecte', 'De indirecte concurrentie'), d.indirecte, bandes, tr('Ni supermarché, ni sandwicherie, ni salon de thé relevés dans le rayon.', 'Geen supermarkt, broodjeszaak of theesalon gevonden binnen de straal.'), d.indirecteNote, 1)
    + `<h3>${tr('Le tissu économique', 'Het economisch weefsel')}</h3>
    <table><tr><th class="l">${tr('Famille', 'Familie')}</th><th>${tr('Entreprises', 'Bedrijven')}</th><th class="l" style="padding-left:18px">${tr('Ce qu\'on y compte', 'Wat er meetelt')}</th></tr>
      ${d.tissu.map(r => `<tr><td class="l">${esc(r[0])}</td><td class="n"><b>${esc(r[1])}</b></td><td class="l mut" style="padding-left:18px">${esc(r[2])}</td></tr>`).join('')}
    </table>`
    + table(tr('Les zonings et parcs d\'activité', 'Bedrijventerreinen en bedrijvenparken'), d.zonings, ['Zone', tr('Genre', 'Soort'), tr('Distance', 'Afstand'), tr('Surface', 'Oppervlakte'), tr('Entreprises', 'Bedrijven')], tr('Aucun zoning ni parc d’activité cartographié dans le rayon.', 'Geen bedrijventerrein of bedrijvenpark in kaart gebracht binnen de straal.'))
    + table(tr('Les écoles', 'De scholen'), d.ecoles, ['Niveau', '< 1 km', '< 2 km', '< 3 km', tr('Dans le rayon', 'Binnen de straal'), tr('La plus proche', 'Dichtstbijzijnde')], tr('Aucune école cartographiée dans le rayon.', 'Geen school in kaart gebracht binnen de straal.'), d.ecolesNote, 1)
    + table(tr('Les générateurs de flux', 'De publiekstrekkers'), d.flux, bandes, tr('Ni gare, ni hôpital, ni administration, ni centre sportif relevés dans le rayon.', 'Geen station, ziekenhuis, administratie of sportcentrum gevonden binnen de straal.'), d.fluxNote, 1)
    + (d.etudeNote ? `<div class="note">${esc(d.etudeNote)}</div>` : '');
}

// La page de garde, sous la carte : à 5 et 10 minutes en voiture, le magasin
// en trois lignes, puis le CA prévu avec la montée en charge et, si la caisse
// du réseau a rendu un panier moyen, les clients par jour.
function enBref(d, esc){
  const tr = (fr, nl) => d.lang === 'nl' ? nl : fr;
  const rows = d.garde && d.garde.length ? d.garde : [];
  const kv = d.gardeLignes || [];
  const cols = d.gardeCols || [tr('5 min en voiture', '5 min met de auto'), tr('10 min en voiture', '10 min met de auto'), tr('Zone étudiée', 'Bestudeerde zone')];
  const t1 = rows.length || kv.length ? `<table class="garde">
    ${rows.length ? `<tr><th class="l"></th><th class="v5">${esc(cols[0])}</th><th class="v10">${esc(cols[1])}</th><th>${esc(cols[2])}</th></tr>
      ${rows.map(r => `<tr><td class="l"><b>${esc(r[0])}</b></td><td class="n v5"><b>${esc(r[1])}</b></td><td class="n v10"><b>${esc(r[2])}</b></td><td class="n">${esc(r[3])}</td></tr>`).join('')}` : ''}
    ${kv.map(r => `<tr class="kv"><td class="l"><b>${esc(r[0])}</b></td><td class="l" colspan="3"><b>${esc(r[1])}</b>${r[2] ? ` <span class="mut">· ${esc(r[2])}</span>` : ''}</td></tr>`).join('')}
  </table>` : '';
  const t2 = d.rampe && d.rampe.length ? `<table class="rampe"><tr><th class="l">${tr('CA prévu TTC · montée en charge', 'Geplande omzet incl. btw · aanloop')}</th><th>${tr('Par semaine', 'Per week')}</th><th>${tr('Par mois', 'Per maand')}</th><th>${tr('Sur l\'année', 'Op jaarbasis')}</th><th>${tr('Clients / jour', 'Klanten / dag')}</th></tr>
      ${d.rampe.map((r, i) => `<tr${i === d.rampe.length - 1 ? ' class="tot"' : ''}><td class="l">${esc(r[0])}</td><td class="n">${esc(r[1])}</td><td class="n">${esc(r[2])}</td><td class="n"><b>${esc(r[3])}</b></td><td class="n">${esc(r[4])}</td></tr>`).join('')}
    </table>${d.rampeNote ? `<div class="legende">${esc(d.rampeNote)}</div>` : ''}` : '';
  if (!t1 && !t2) return '';
  return `<h3>${tr('En bref', 'In het kort')}</h3>${!rows.length && d.gardeAttente ? `<div class="attente ligne">${esc(d.gardeAttente)}</div>` : ''}${t1}${t2}`;
}

export function dossierPage(d, esc, logo){
  const tr = (fr, nl) => d.lang === 'nl' ? nl : fr;
  const tuile = t => `<div><div class="k">${esc(t[0])}</div><div class="v">${esc(t[1])}</div>${t[2] ? `<div class="s">${esc(t[2])}</div>` : ''}</div>`;
  return `
  <div class="sc-doss">
    <div class="hd hdd">
      <div class="hd1">${logo ? `<img src="${esc(logo)}" alt="">` : '<b class="marque">L’Atelier by</b>'}<span class="ed">${tr('Étude d’implantation<br>éditée le ', 'Vestigingsstudie<br>opgemaakt op ')}${esc(d.date)}</span></div>
      <div class="hd2">
        <div class="t"><b>${esc(d.titre)}</b><span>${esc(d.geo)}</span>${d.zone ? `<em>${esc(d.zone)}</em>` : ''}</div>
        <div class="sc"><b>${esc(d.score)}</b><span>score / 100</span></div>
      </div>
    </div>
    <div class="verdict" style="background:${d.verdictOk ? '#E3EFE6' : '#F6E4E7'}"><b style="color:${d.verdictOk ? '#2d7a3e' : '#8D1D2C'}">${esc(d.verdict)}</b><span>${esc(d.verdictNote)}</span></div>

    <h3>${tr('Situation', 'Ligging')}</h3>
    ${d.carte ? `<img class="carte" src="${d.carte}" alt="">` : `<div class="attente">${d.carteAttente || tr('Carte en cours d’assemblage…', 'Kaart wordt samengesteld…')}</div>`}
    <div class="legende">${esc(d.carteNote)}</div>
    ${enBref(d, esc)}

    <h3>${tr('L\'essentiel', 'Kerncijfers')}</h3>
    <div class="q">${d.essentiel.map(tuile).join('')}</div>

    <h3>${tr('Le marché', 'De markt')}</h3>
    <table><tr><th class="l">${tr('Mesure', 'Maatstaf')}</th><th>${tr('Valeur', 'Waarde')}</th><th class="l" style="padding-left:18px">${tr('Source · calcul', 'Bron · berekening')}</th></tr>
      ${d.marche.map(r => `<tr><td class="l">${esc(r[0])}</td><td class="n"><b>${esc(r[1])}</b></td><td class="l mut" style="padding-left:18px">${esc(r[2])}</td></tr>`).join('')}
    </table>
    ${d.estimations && d.estimations.length ? `<h3>${tr('Deux estimations', 'Twee ramingen')}</h3>
    <table><tr><th class="l">${tr('Mesure', 'Maatstaf')}</th><th>${esc(d.estimationsCols[0])}</th><th class="v5">${esc(d.estimationsCols[1])}</th><th class="l" style="padding-left:18px">${esc(d.estimationsCols[2])}</th></tr>
      ${d.estimations.map(r => `<tr><td class="l">${esc(r[0])}</td><td class="n">${esc(r[1])}</td><td class="n v5"><b>${esc(r[2])}</b></td><td class="l mut" style="padding-left:18px">${esc(r[3])}</td></tr>`).join('')}
    </table>${d.estimationsNote ? `<div class="note">${esc(d.estimationsNote)}</div>` : ''}` : d.estimationsNote ? `<div class="attente ligne">${esc(d.estimationsNote)}</div>` : ''}

    <h3>${tr('La concurrence, en détail', 'De concurrentie in detail')}${d.chaines ? ` <span class="ch">${tr('chaînes : ', 'ketens: ')}${esc(d.chaines)}</span>` : ''}</h3>
    ${d.concurrenceNote ? `<div class="note" style="color:inherit">${esc(d.concurrenceNote)}</div>` : ''}
    ${d.ecartesNote ? `<div class="note">${esc(d.ecartesNote)}</div>` : ''}
    ${d.cartes.length ? d.cartes.map((c, i) => { const r = c.ligne, f = c.fiche; return `
    <div class="ccard${r[6] ? ' fort' : ''}">
      <div class="chead"><span class="num">${i + 1}</span><b>${esc(r[0])}</b>${r[7] ? `<span class="ch">${tr('chaîne', 'keten')} ${esc(r[7])}</span>` : ''}<span class="mut">${esc(r[1])}</span>
        <span class="chiffres"><span>${esc(r[2])}</span><span title="${tr('note Google / 5', 'Google-score / 5')}">${r[3] === '—' ? tr('sans note', 'zonder score') : esc(r[3]) + ' ★'}</span><span>${esc(r[4])}</span><span>${tr('force', 'sterkte')} ${esc(r[5])}</span><span class="${r[6] ? 'acc' : 'mut'}">${r[6] ? tr('concurrent fort', 'sterke concurrent') : 'concurrent'}</span></span></div>
      ${f ? `<div class="cbody">${f.photo ? `<div class="gphoto"><img src="${f.photo}" alt="">${f.photoAuteur ? `<div class="gcred">${tr('photo : ', 'foto: ')}${esc(f.photoAuteur)}</div>` : ''}</div>` : ''}
        <div class="gtxt">${f.avis.length ? f.avis.map(a => `<div class="gavis"><b>${esc(a[1])} ★</b> <span class="mut">${esc(a[0])} · ${esc(a[2])}</span>${a[3] ? ' — ' + esc(a[3]) : ''}</div>`).join('') : `<div class="mut" style="font-size:11px">${tr('Aucun avis rendu par Google.', 'Geen reviews teruggegeven door Google.')}</div>`}${f.url ? `<a href="${esc(f.url)}" target="_blank" rel="noopener" class="mut" style="font-size:10px">${tr('fiche Google', 'Google-profiel')} ↗</a>` : ''}</div>
      </div>` : ''}
    </div>`; }).join('') + (d.googleNote ? `<div class="note">${esc(d.googleNote)}</div>` : '') + (d.googleAttente ? `<div class="attente">${esc(d.googleAttente)}</div>` : '') : `<p class="ok">${tr('Aucune boulangerie ni pâtisserie relevée dans la zone.', 'Geen bakkerij of banketbakkerij gevonden in de zone.')}</p>`}
    ${(d.terrain && d.terrain.length) || (d.fluxMesures && d.fluxMesures.length) ? `<h3>${tr('Le relevé terrain', 'De terreinverkenning')}</h3>
    ${d.terrain.length ? `<table>${d.terrain.map(r => `<tr><td class="l" style="width:120px"><b>${esc(r[0])}</b></td><td class="l">${esc(r[1])}</td></tr>`).join('')}</table>` : ''}
    ${d.fluxMesures.length ? `<table><tr><th class="l">${tr('Axe', 'As')}</th><th>${tr('Véhicules / jour', 'Voertuigen / dag')}</th><th class="l" style="padding-left:12px">${tr('Sens', 'Richting')}</th><th class="l" style="padding-left:12px">${tr('Source · date', 'Bron · datum')}</th></tr>
      ${d.fluxMesures.map(r => `<tr><td class="l"><b>${esc(r[0])}</b></td><td class="n">${esc(r[1])}</td><td class="l mut" style="padding-left:12px">${esc(r[2])}</td><td class="l mut" style="padding-left:12px">${esc(r[3])}</td></tr>`).join('')}
    </table>` : ''}
    ${d.terrainNote ? `<div class="note">${esc(d.terrainNote)}</div>` : ''}` : ''}
    ${etudeLocale(d, esc)}

    <h3>${tr('Le réseau : prévu et réel', 'Het netwerk: gepland en werkelijk')}</h3>
    ${d.montee ? `<div class="motfin" style="margin:0 0 12px;font-size:12.5px"><div class="k">${tr('La montée en charge', 'De aanloop')}</div>${esc(d.montee)}
      <table class="mini"><tr><th class="l"></th>${d.monteeCols.map(c => `<th>${esc(c)}</th>`).join('')}</tr>
        ${d.monteeRows.map((r, i) => `<tr><td class="l${i ? '' : ' ok'}">${esc(r[0])}</td>${[1, 2, 3, 4].map(k => `<td class="n${+r[5] === k ? ' cur' : ''}">${esc(r[k])}${+r[5] === k ? `<small>${tr('en cours', 'lopend')}</small>` : ''}</td>`).join('')}</tr>`).join('')}
      </table></div>` : ''}
    <table class="plan reseau"><tr><th class="l">${tr('Magasin', 'Winkel')}</th><th class="l"></th><th>${tr('Par semaine', 'Per week')}</th><th>${tr('Par mois', 'Per maand')}</th><th>${tr('Sur l\'année', 'Op jaarbasis')}</th><th>${tr('Cible de l\'année', 'Jaardoel')}</th><th>${tr('Réel / cible', 'Werkelijk / doel')}</th><th>${tr('Réel / plan', 'Werkelijk / plan')}</th></tr>
      ${d.reseau.map((r, i) => { const reel = r[2] !== '—' || r[4] !== '—' || r[6] !== '—', sp = reel ? ' rowspan="2"' : ''; return `<tr class="${reel ? 'p' : 'seul'}"><td class="l"${sp}><b>${esc(r[0])}</b></td><td class="l mut">${tr('prévu', 'gepland')}</td>${[1, 3, 5].map(k => `<td class="n${i ? '' : ' ok'}">${esc(r[k])}</td>`).join('')}
        <td class="n"${sp}><b>${esc(r[7])}</b></td><td class="n"${sp}><span class="hl${r[10] ? ' ' + r[10] : ''}">${esc(r[8])}</span></td><td class="n mut"${sp}>${esc(r[9])}</td></tr>${reel ? `
        <tr class="r"><td class="l mut">${tr('réel', 'werkelijk')}</td>${[2, 4, 6].map(k => `<td class="n"><b>${esc(r[k])}</b></td>`).join('')}</tr>` : ''}`; }).join('')}
    </table>
    ${d.reseauNote ? `<div class="legende" style="color:#1C1A17">${esc(d.reseauNote)}</div>` : ''}
    <div class="legende">${tr('Tout est TTC. Le prévu (le plan) : le CA annuel prévu réaliste saisi dans « Magasins du réseau », sinon celui de l’étude de marché — divisé par 52 pour la semaine, par 12 pour le mois. Le réel : les ventes TTC du P&L mensuel du panel, complétées par les ventes caisse (montants bruts après remises) pour les mois sans P&L — moyenne des mois clos disponibles (douze au plus), ramenée à la semaine, et projetée sur douze mois pour l’année. La cible de l’année : le palier de la phase (70, 80, 90 ou 100 % du plan). Réel / cible, en évidence, est l’écart qui compte ; réel / plan dit le chemin qui reste.',
      'Alles incl. btw. Het geplande (het plan): de realistische geplande jaaromzet ingevoerd in “Magasins du réseau”, anders die van de marktstudie — gedeeld door 52 voor de week, door 12 voor de maand. Het werkelijke: de omzet incl. btw uit de maandelijkse P&L van het panel, aangevuld met de kassaverkopen (brutobedragen na kortingen) voor de maanden zonder P&L — gemiddelde van de beschikbare afgesloten maanden (maximaal twaalf), herleid naar de week en geëxtrapoleerd naar twaalf maanden voor het jaar. Het jaardoel: de trede van de fase (70, 80, 90 of 100% van het plan). Werkelijk / doel, uitgelicht, is het verschil dat telt; werkelijk / plan toont de weg die nog rest.')}</div>
    ${d.notes.map(n => `<div class="note">${esc(n)}</div>`).join('')}

    <h3>${tr('Les hypothèses au moment de l\'édition', 'De aannames op het moment van opmaak')}</h3>
    <div class="hyp">${d.hypotheses.map(r => `<div><span>${esc(r[0])}</span><b>${esc(r[1])}</b></div>`).join('')}</div>
    <div class="note"><b>${tr('Sources.', 'Bronnen.')}</b> ${esc(d.sources)}</div>
    ${d.motOutil ? `<div class="note" style="color:inherit"><b>${tr('L’outil repère, l’étude confirme.', 'De tool spoort op, de studie bevestigt.')}</b> ${esc(d.motOutil)}</div>` : ''}
    ${d.motFin ? `<div class="motfin"><div class="k">${tr('À lire avant de signer', 'Te lezen vóór ondertekening')}</div>${esc(d.motFin)}</div>` : ''}
  </div>`;
}

// Le relevé terrain d'une zone retenue, à saisir sous la barre du dossier : la visite, ce que le terrain
// montre, les flux comptés par axe. Enregistré au serveur (PUT /scouting/candidates/{id}/terrain), imprimé
// dans le dossier.
function terrainForm(f, esc, x){
  const v = f.v;
  const champ = (k, label, ph) => `<label style="display:flex;flex-direction:column;gap:3px;font-size:11px;color:var(--color-text-muted)">${label}<input id="sc-tf-${k}" type="${k === 'visiteLe' ? 'date' : 'text'}" maxlength="300" placeholder="${esc(ph || '')}" value="${esc(v[k] || '')}" ${x.C(f.set(k))} style="${txtCss}"></label>`;
  return `
  <div class="sc-doss" style="margin-bottom:14px;padding:14px 18px">
    <div style="display:flex;align-items:baseline;justify-content:space-between;gap:10px;margin-bottom:8px">
      <div class="t-section-title" style="font-size:14px">Relevé terrain de la zone retenue</div>
      <div style="font-size:11px;color:var(--color-text-muted)">${esc(f.msg || 'Ce que l’outil ne voit pas : visite, visibilité, accès, flux comptés.')}</div>
    </div>
    <div style="display:grid;grid-template-columns:140px 1fr 1fr;gap:8px 10px">
      ${champ('visiteLe', 'Visite le')}${champ('visibilite', 'Visibilité', 'en contrebas du rond-point, façade masquée par les arbres…')}${champ('acces', 'Accès et stationnement', 'entrée depuis la N552, parking 12 places…')}
      ${champ('facade', 'Façade et bâtiment', 'vitrine, enseigne, travaux à prévoir…')}${champ('parking', 'Parking', 'nombre de places, partagé…')}
      <label style="display:flex;flex-direction:column;gap:3px;font-size:11px;color:var(--color-text-muted)">Remarques<input id="sc-tf-remarques" type="text" maxlength="800" value="${esc(v.remarques || '')}" ${x.C(f.set('remarques'))} style="${txtCss}"></label>
    </div>
    <div style="display:flex;align-items:baseline;justify-content:space-between;margin:10px 0 4px">
      <div class="t-admin-label">Flux mesurés par axe</div>
      <button ${x.A(f.addFlux)} type="button" style="border:none;background:transparent;padding:0;font-family:var(--font-ui);font-size:11px;color:var(--color-primary);cursor:pointer">+ un axe</button>
    </div>
    ${v.flux.map((r, i) => `
    <div style="display:grid;grid-template-columns:1.4fr 100px 1fr 1fr 110px 24px;gap:6px;margin-bottom:5px">
      <input id="sc-tfa-${i}" type="text" maxlength="80" placeholder="Axe (N552 vers Dour)" value="${esc(r.axe || '')}" ${x.C(f.setFlux(i, 'axe'))} style="${txtCss}">
      <input id="sc-tfv-${i}" type="number" min="0" step="1" placeholder="véh./jour" value="${esc(r.vehJour || '')}" ${x.C(f.setFlux(i, 'vehJour'))} style="${numCss}">
      <input id="sc-tfs-${i}" type="text" maxlength="60" placeholder="sens" value="${esc(r.sens || '')}" ${x.C(f.setFlux(i, 'sens'))} style="${txtCss}">
      <input id="sc-tfo-${i}" type="text" maxlength="80" placeholder="source (comptage SPW, relevé…)" value="${esc(r.source || '')}" ${x.C(f.setFlux(i, 'source'))} style="${txtCss}">
      <input id="sc-tfl-${i}" type="date" value="${esc(r.le || '')}" ${x.C(f.setFlux(i, 'le'))} style="${txtCss}">
      <button ${x.A(() => f.delFlux(i))} type="button" title="Retirer cet axe" style="border:none;background:transparent;color:var(--color-text-muted);cursor:pointer">×</button>
    </div>`).join('')}
    <div style="display:flex;justify-content:flex-end;margin-top:8px">
      <button ${x.A(f.save)} type="button" class="btn-primary" style="padding:7px 14px;font-size:12px${f.busy ? ';opacity:.6' : ''}">${f.busy ? 'Enregistrement…' : 'Enregistrer le relevé'}</button>
    </div>
  </div>`;
}

function renderDossier(c, x){
  const { esc } = x;
  const d = c.dossier;
  return `
  <div style="position:absolute;inset:0;z-index:1200;background:#EDE7DE;display:flex;flex-direction:column">
    <div style="display:flex;align-items:center;gap:10px;padding:10px 16px;background:var(--color-surface);border-bottom:0.5px solid var(--color-border-tertiary);flex:0 0 auto">
      <div class="t-section-title" style="font-size:16px">Dossier d'implantation</div>
      <div style="font-size:11px;color:var(--color-text-muted);flex:1">${esc(d.commune)} · ${esc(d.zone)} · ${d.etude ? 'la fiche et l’étude de marché locale, mises en page' : d.etudeAttente && !/indisponible|niet beschikbaar/.test(d.etudeAttente) ? 'étude locale en cours…' : 'les chiffres de la fiche, mis en page'}</div>
      <div class="sc-seg" role="group" aria-label="Langue du dossier" title="La langue du dossier : la page, le PDF, l’impression et le CSV la suivent">
        ${d.langues.map(l => `<button ${x.A(l.go)} class="${l.on ? 'on' : ''}" title="${esc(l.nom)}">${esc(l.code.toUpperCase())}</button>`).join('')}
      </div>
      <button ${x.A(d.pdf)} class="btn-primary" ${d.busy ? 'disabled' : ''} style="padding:7px 12px;font-size:12px${d.busy ? ';opacity:.6;cursor:default' : ''}">${d.busy ? (d.busyTxt || 'PDF en cours…') : d.fichier ? 'Refaire le PDF' : 'Télécharger le PDF'}</button>
      ${d.fichier && !d.busy ? `<a href="${esc(d.fichier.url)}" download="${esc(d.fichier.nom)}" class="btn-secondary" style="padding:7px 12px;font-size:12px;text-decoration:none;border-color:#1A6629;color:#1A6629" title="${esc(d.fichier.nom)} · ${d.fichier.ko} Ko">⬇ Enregistrer le PDF</a><a href="${esc(d.fichier.url)}" target="_blank" rel="noopener" class="btn-secondary" style="padding:7px 12px;font-size:12px;text-decoration:none">Ouvrir</a>` : ''}
      <button ${x.A(d.csv)} class="btn-secondary" style="padding:7px 12px;font-size:12px">Exporter les tableaux (CSV)</button>
      <button ${x.A(d.imprimer)} class="btn-secondary" style="padding:7px 12px;font-size:12px">Imprimer</button>
      <button ${x.A(d.fermer)} class="btn-secondary" style="padding:7px 12px;font-size:12px">Fermer</button>
    </div>
    <div id="sc-dossier" class="sc-scroll" style="flex:1;overflow:auto;padding:18px 16px 28px">
      <style>${DOSS_CSS}</style>
      ${d.terrainForm ? terrainForm(d.terrainForm, esc, x) : ''}
      ${dossierPage(Object.assign({}, d, { carte: d.img }), esc, 'assets/img/logo.png')}
    </div>
  </div>`;
}


/* --- Le plan d'expansion : la synthèse, puis une page par province ---------
 * Une page = une feuille .sc-doss. `quoi` : « synthese », le code d'une
 * province, ou « tout » (l'impression : la synthèse, chaque province sur sa
 * feuille, puis la méthode). `fin` : la méthode, les hypothèses et les sources
 * suivent la page d'une province imprimée seule. Tout le texte vient de d.t,
 * la langue du plan (scouting-plan-i18n.js). */
export function planPage(d, esc, logo, x, quoi, fin){
  const t = d.t, f = t.f, C = t.col, H = t.h;
  quoi = quoi || 'synthese';
  const tuile = q => `<div><div class="k">${esc(q[0])}</div><div class="v">${esc(q[1])}</div>${q[2] ? `<div class="s">${esc(q[2])}</div>` : ''}</div>`;
  const tete = (titre, sous, total, totalLib, sur) => `
    <div class="hd">
      ${logo ? `<img src="${esc(logo)}" alt="">` : ''}
      <div class="t">${sur ? `<small>${esc(sur)}</small>` : ''}<b>${esc(titre)}</b><span>${esc(sous)}</span></div>
      <div class="sc"><b style="font-size:24px">${esc(total)}</b><span>${esc(totalLib)}</span></div>
    </div>`;
  const methode = () => `
    <div class="note"><b>${esc(H.methode)}</b> ${esc(d.methode)}</div>
    <h3>${esc(H.hypotheses)}</h3>
    <div class="hyp">${d.hypotheses.map(r => `<div><span>${esc(r[0])}</span><b>${esc(r[1])}</b></div>`).join('')}</div>
    <div class="note"><b>${esc(H.sources)}</b> ${esc(d.sources)}</div>`;
  const ouvertures = (p, vide) => p.lignes.length ? `
    <table class="plan"><tr><th class="l">${C.num}</th><th class="l">${C.commune}</th><th class="l">${C.arr}</th><th>${C.score}</th><th>${C.menages}</th><th>${C.concurrents}</th><th class="l">${C.chaines}</th><th>${C.emprise}</th><th>${C.caTtc}</th><th>${C.m2}</th></tr>
      ${p.lignes.map(l => `<tr><td class="l mut">${l.num}</td><td class="l com"><b>${esc(l.commune)}</b>${x && l.dossier ? `<button ${x.A(l.dossier)} class="btn-secondary" style="padding:1px 6px;font-size:9.5px;margin-left:6px;vertical-align:middle" title="Ouvrir le dossier d'implantation de cette ville — à imprimer ou à télécharger">Dossier</button>` : ''}${l.voisinTxt ? `<div class="mut" style="font-size:9.5px;font-weight:400;line-height:1.3">${esc(l.voisinTxt)}</div>` : ''}</td><td class="l mut">${esc(l.arr)}</td><td class="${l.score >= d.minScore ? 'ok' : 'acc'}"><b>${l.score}</b></td><td>${f.nf(l.hh)}</td><td>${l.n}${l.forts ? ' <span class="acc">' + esc(t.fort(l.forts)) + '</span>' : ''}</td><td class="l mut">${esc(l.chaines || '—')}</td><td>${f.pct(l.emprise * 100)}</td><td class="n"><b>${f.eur(l.ca)}</b></td><td class="mut n">${f.eur(l.m2)}</td></tr>`).join('')}
      <tr class="tot"><td colspan="4" class="l">${esc(t.nOuv(p.lignes.length))}</td><td>${f.nf(p.lignes.reduce((a, l) => a + l.hh, 0))}</td><td colspan="3"></td><td class="n">${f.eur(p.sousTotal)}</td><td></td></tr>
    </table>` : `<p class="mut" style="font-size:11.5px">${esc(vide)}</p>`;

  const synthese = avecFin => {
    const forts = d.parProvince.reduce((a, r) => a + r.forts, 0), mags = d.parProvince.reduce((a, r) => a + r.nMags, 0);
    return `
  <div class="sc-doss">
    ${tete(d.titre, t.edite(d.date) + ' · ' + d.sousTitre, f.eur(d.total), t.caAnnuel)}
    <h3>${esc(H.degager)}</h3>
    <div class="q">${d.resume.map(tuile).join('')}</div>
    <h3>${esc(H.ouOuvrir)}</h3>
    ${d.carte ? `<img class="carte" src="${d.carte}" alt="">` : `<div class="attente">${esc(H.attenteCarte)}</div>`}
    <div class="legende">${esc(d.carteNote)}</div>
    <h3>${esc(H.parProvince)}</h3>
    <table class="plan"><tr><th class="l">${C.province}</th><th>${C.ouvertures}</th><th>${C.menages}</th><th>${C.concurrents}</th><th>${C.forts}</th><th>${C.parPoint}</th><th>${C.reseau}</th><th>${C.caOuv}</th></tr>
      ${d.parProvince.map(r => `<tr><td class="l">${x && r.aller ? `<button ${x.A(r.aller)} class="lien" title="Ouvrir la page de la province">${esc(r.nom)}</button>` : `<b>${esc(r.nom)}</b>`}</td><td>${r.nOuv}</td><td>${f.nf(r.hh)}</td><td>${f.nf(r.n)}</td><td>${f.nf(r.forts)}</td><td>${r.perShop ? f.nf(r.perShop) : '—'}</td><td>${r.nMags || '—'}</td><td class="n"><b>${r.nOuv ? f.eur(r.ca) : '—'}</b></td></tr>`).join('')}
      <tr class="tot"><td class="l">${esc(t.total)}</td><td>${d.nPts}</td><td>${f.nf(d.selHh)}</td><td>${f.nf(d.selN)}</td><td>${f.nf(forts)}</td><td>${d.selDens ? f.nf(d.selDens) : '—'}</td><td>${mags || '—'}</td><td class="n">${f.eur(d.total)}</td></tr>
    </table>
    <h3>${esc(H.dixMeilleures)}</h3>
    <table><tr><th class="l">${C.num}</th><th class="l">${C.commune}</th><th class="l">${C.province}</th><th>${C.score}</th><th>${C.ca}</th></tr>
      ${d.classement.map(l => `<tr><td class="l mut">${l.num}</td><td class="l"><b>${esc(l.commune)}</b></td><td class="l mut">${esc(l.prov)}</td><td>${l.score}</td><td class="n"><b>${f.eur(l.ca)}</b></td></tr>`).join('')}
    </table>
    ${avecFin ? methode() : ''}
  </div>`;
  };

  const provPage = (p, saut, avecFin) => {
    const g = p.page, carte = d.cartes && d.cartes[p.code];
    const barre = ['n', 's', 'c', 'f'];
    return `
  <div class="sc-doss${saut ? ' saut' : ''}">
    ${tete(g.nom, t.pOuvRetenues(g.nOuv, d.date), f.eur(g.caOuv), t.pCaOuv, g.type)}
    <div class="q" style="margin-top:14px">${g.tuiles.map(tuile).join('')}</div>
    <h3>${esc(H.ouOuvrirProv(p))} <span class="ch">${esc(p.detail)}</span></h3>
    ${carte ? `<img class="carte" src="${carte}" alt="">` : `<div class="attente">${esc(H.attenteCarte)}</div>`}
    <div class="legende">${esc(g.carteNote)}</div>
    ${ouvertures(p, t.aucuneZone(d.seuil ? d.minScore : ''))}
    <h3>${esc(H.concurrence)}</h3>
    <div class="duo">
      <div>
        <div class="k2">${esc(H.notes)}</div>
        <table class="notes">${g.notes.map((r, i) => `<tr><td class="l">${esc(r[0])}</td><td class="bar"><i class="${barre[i]}" style="width:${Math.max(2, Math.round(r[3] * 100))}%"></i></td><td>${esc(r[1])}</td><td class="mut">${esc(r[2])}</td></tr>`).join('')}</table>
        ${g.noteMoy ? `<div class="legende">${esc(g.noteMoy)}</div>` : ''}
      </div>
      <div>
        <div class="k2">${esc(H.chaines)}</div>
        ${g.marques.length ? `<table><tr><th class="l">${C.enseigne}</th><th>${C.points}</th></tr>${g.marques.map(m => `<tr><td class="l"><b>${esc(m[0])}</b></td><td>${esc(m[1])}</td></tr>`).join('')}</table>` : `<p class="mut" style="font-size:11.5px;margin:4px 0">${esc(t.aucuneChaine)}</p>`}
      </div>
    </div>
    <div class="k2" style="margin-top:16px">${esc(H.plusForts)}</div>
    ${g.top.length ? `<table><tr><th class="l">${C.num}</th><th class="l">${C.nom}</th><th class="l">${C.commune}</th><th>${C.note}</th><th>${C.avis}</th><th>${C.force}</th></tr>
      ${g.top.map(r => `<tr><td class="l mut">${esc(r[0])}</td><td class="l"><b>${esc(r[1])}</b>${r[6] ? `<span class="tag">${esc(r[6])}</span>` : ''}</td><td class="l mut">${esc(r[2])}</td><td class="${r[7] ? 'acc' : ''}">${r[7] ? '<b>' + esc(r[3]) + '</b>' : esc(r[3])}</td><td>${esc(r[4])}</td><td>${esc(r[5])}</td></tr>`).join('')}
    </table>` : `<p class="mut" style="font-size:11.5px">${esc(t.aucunConc)}</p>`}
    <h3>${esc(H.parArr)}</h3>
    <table class="plan"><tr><th class="l">${C.arrPlein}</th><th>${C.communes}</th><th>${C.menages}</th><th>${C.concurrents}</th><th>${C.forts}</th><th>${C.parPoint}</th><th>${C.noteMoy}</th><th>${C.ouvertures}</th><th>${C.ca}</th></tr>
      ${g.arrs.map(r => `<tr><td class="l"><b>${esc(r[0])}</b></td>${r.slice(1, 8).map(v => `<td>${esc(v)}</td>`).join('')}<td class="n"><b>${esc(r[8])}</b></td></tr>`).join('')}
      <tr class="tot"><td class="l">${esc(g.arrTot[0])}</td>${g.arrTot.slice(1, 8).map(v => `<td>${esc(v)}</td>`).join('')}<td class="n">${esc(g.arrTot[8])}</td></tr>
    </table>
    <h3>${esc(H.reseauProv(p))}</h3>
    ${g.reseau.length ? `<table><tr><th class="l">${C.magasin}</th><th class="l">${C.ville}</th><th>${C.caReel}</th><th>${C.periode}</th></tr>
      ${g.reseau.map(r => `<tr><td class="l"><b>${esc(r[0])}</b></td><td class="l mut">${esc(r[1])}</td><td class="n"><b>${esc(r[2])}</b></td><td class="mut">${esc(r[3])}</td></tr>`).join('')}
    </table>` : `<p class="mut" style="font-size:11.5px">${esc(t.aucunReseau(p))}</p>`}
    ${avecFin ? methode() : ''}
  </div>`;
  };

  if (quoi === 'tout') return synthese(false) + d.provinces.map(p => provPage(p, true, false)).join('') + `<div class="sc-doss saut">${methode()}</div>`;
  const p = quoi !== 'synthese' ? d.provinces.find(q => q.code === quoi) : null;
  return p ? provPage(p, false, !!fin) : synthese(true);
}

// L'habillage de l'écran du plan (pas du document) : la liste des provinces,
// les onglets, la modale des paramètres (le choix de la langue, .sc-seg, est
// dans app.css : le dossier d'implantation s'en sert aussi).
const PLAN_UI_CSS = `
.sc-provliste{position:absolute;top:calc(100% + 6px);left:0;z-index:20;width:430px;max-height:70vh;overflow:auto;background:var(--color-surface);border:0.5px solid var(--color-border-secondary);border-radius:12px;box-shadow:0 16px 44px rgba(0,0,0,.2);padding:12px 12px 10px}
.sc-provliste .rac{display:flex;flex-wrap:wrap;gap:5px;padding-bottom:10px;border-bottom:0.5px solid var(--color-border-tertiary);margin-bottom:4px}
.sc-provliste .rac button{border:0.5px solid var(--color-border-secondary);background:var(--color-background-secondary);border-radius:999px;padding:3px 10px;font-family:var(--font-ui);font-size:11px;cursor:pointer;color:var(--color-text)}
.sc-provliste .rac button.on{border-color:var(--color-primary);color:var(--color-primary);background:rgba(141,29,44,.06);font-weight:600}
.sc-provliste .reg{font-size:9.5px;letter-spacing:.09em;text-transform:uppercase;color:var(--color-text-muted);margin:10px 2px 2px}
.sc-provliste .it{display:flex;align-items:center;gap:9px;padding:6px 6px;border-radius:7px;cursor:pointer}
.sc-provliste .it:hover{background:var(--color-background-secondary)}
.sc-provliste .it input{accent-color:var(--color-primary);margin:0}
.sc-provliste .nm{flex:1;min-width:0;line-height:1.25}
.sc-provliste .nm b{display:block;font-size:12.5px;font-weight:600}
.sc-provliste .nm em{display:block;font-style:normal;color:var(--color-text-muted);font-size:10.5px}
.sc-provliste .dt{font-size:10.5px;color:var(--color-text-muted);white-space:nowrap}
.sc-provliste .pied{display:flex;align-items:center;justify-content:space-between;gap:8px;border-top:0.5px solid var(--color-border-tertiary);margin-top:8px;padding-top:9px;font-size:11px;color:var(--color-text-muted)}
.sc-plan-res{display:flex;align-items:center;flex-wrap:wrap;gap:6px;padding:7px 16px;background:var(--color-surface);border-bottom:0.5px solid var(--color-border-tertiary);font-size:11px}
.sc-plan-res .chip{display:inline-flex;align-items:center;gap:5px;border-radius:999px;background:var(--color-background-secondary);border:0.5px solid var(--color-border-tertiary);padding:2px 9px;color:var(--color-text)}
.sc-plan-res .chip.arr{border-color:rgba(141,29,44,.4);color:var(--color-primary)}
.sc-plan-res .chip button{border:0;background:none;padding:0;cursor:pointer;color:inherit;font-size:13px;line-height:1}
.sc-plan-res .mod{border:0;background:none;padding:0 4px;font-family:var(--font-ui);font-size:11px;color:var(--color-primary);cursor:pointer;text-decoration:underline;text-underline-offset:2px}
.sc-plan-tabs{display:flex;gap:2px;padding:0 12px;background:var(--color-surface);border-bottom:0.5px solid var(--color-border-tertiary);overflow-x:auto;flex:0 0 auto}
.sc-plan-tabs button{border:0;border-bottom:2px solid transparent;background:transparent;padding:9px 11px 7px;font-family:var(--font-ui);font-size:12px;font-weight:500;cursor:pointer;color:var(--color-text-muted);white-space:nowrap}
.sc-plan-tabs button span{display:inline-block;min-width:16px;font-size:10px;font-weight:600;border-radius:9px;padding:0 5px;margin-left:4px;background:var(--color-background-secondary);color:var(--color-text-muted)}
.sc-plan-tabs button.on{color:var(--color-primary);border-bottom-color:var(--color-primary)}
.sc-plan-tabs button.on span{background:rgba(141,29,44,.1);color:var(--color-primary)}
.sc-plan-tabs button.vide{opacity:.6}
.sc-pr-fond{position:absolute;inset:0;z-index:30;background:rgba(34,34,34,.38);display:flex;align-items:flex-start;justify-content:center;padding:48px 16px;overflow:auto;animation:fadeIn 140ms ease}
.sc-pr{background:var(--color-surface);border-radius:14px;width:100%;max-width:680px;box-shadow:0 18px 50px rgba(0,0,0,.28);overflow:hidden}
.sc-pr .hd{display:flex;align-items:flex-start;gap:14px;padding:16px 20px 12px;border-bottom:0.5px solid var(--color-border-tertiary)}
.sc-pr .hd > div{flex:1}
.sc-pr .sous{font-size:11px;color:var(--color-text-muted);margin-top:3px;line-height:1.45}
.sc-pr .x{border:0;background:none;font-size:22px;line-height:1;cursor:pointer;color:var(--color-text-muted);padding:0 2px}
.sc-pr .corps{display:grid;grid-template-columns:1fr 1fr;gap:4px 22px;padding:12px 20px 4px}
.sc-pr section{padding:8px 0 10px}
.sc-pr section.large{grid-column:1 / -1;border-top:0.5px solid var(--color-border-tertiary)}
.sc-pr h4{margin:0 0 8px;font-size:10px;letter-spacing:.09em;text-transform:uppercase;color:var(--color-text-muted);font-weight:600}
.sc-pr .chp{display:flex;align-items:center;justify-content:space-between;gap:10px;font-size:12px;margin-bottom:8px}
.sc-pr .chp > span:first-child{display:inline-flex;align-items:center;color:var(--color-text);line-height:1.3}
.sc-pr .chp select{width:auto;padding:6px 8px;border:0.5px solid var(--color-border-secondary);border-radius:6px;background:var(--color-background-secondary);font-family:var(--font-ui);font-size:12px;color:var(--color-text)}
.sc-pr .in{display:inline-flex;align-items:center;gap:5px;flex:0 0 auto}
.sc-pr .in input{width:96px;padding:5px 7px;border:0.5px solid var(--color-border-secondary);border-radius:6px;background:var(--color-background-secondary);font-family:var(--font-ui);font-size:12px;color:var(--color-text);text-align:right;box-sizing:border-box}
.sc-pr .in em{font-style:normal;font-size:11px;color:var(--color-text-muted);min-width:34px}
.sc-pr .cb{display:flex;align-items:center;gap:8px;font-size:12px;margin-bottom:8px;cursor:pointer}
.sc-pr .cb input{accent-color:var(--color-primary);margin:0}
.sc-pr .eteint{opacity:.45}
.sc-pr .grille{display:grid;grid-template-columns:1fr 1fr;gap:0 22px}
.sc-pr .note{font-size:10.5px;color:var(--color-text-muted);line-height:1.5;margin:4px 0 0}
.sc-pr .seg2{display:inline-flex;border:0.5px solid var(--color-border-secondary);border-radius:8px;overflow:hidden}
.sc-pr .seg2 button{border:0;background:var(--color-surface);font-family:var(--font-ui);font-size:12px;padding:7px 16px;cursor:pointer;color:var(--color-text)}
.sc-pr .seg2 button + button{border-left:0.5px solid var(--color-border-secondary)}
.sc-pr .seg2 button.on{background:var(--color-primary);color:#fff;font-weight:600}
.sc-pr .pied{display:flex;justify-content:flex-end;gap:8px;padding:12px 20px 16px;border-top:0.5px solid var(--color-border-tertiary)}
`;

const ROUE = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h10M18 7h2M4 17h4M12 17h8"/><circle cx="16" cy="7" r="2.2"/><circle cx="10" cy="17" r="2.2"/></svg>';

function provListe(ps, x, esc){
  return `
  <div ${x.A(ps.fermer)} style="position:fixed;inset:0;z-index:15"></div>
  <div class="sc-provliste" role="dialog" aria-label="Provinces du plan">
    <div class="rac">${ps.raccourcis.map(r => `<button ${x.A(r.go)} class="${r.on ? 'on' : ''}">${esc(r.nom)}</button>`).join('')}</div>
    ${ps.groupes.map(g => `
    <div class="reg">${esc(g.reg)}</div>
    ${g.items.map(i => `
    <label class="it">
      <input type="checkbox"${i.on ? ' checked' : ''} ${x.C(i.toggle)}>
      <span class="nm"><b>${esc(i.nom)}</b><em>${esc(i.nl)}</em></span>
      <span class="dt">${esc(i.detail)}</span>
    </label>`).join('')}`).join('')}
    <div class="pied"><span>${ps.n} province${ps.n > 1 ? 's' : ''} sur ${ps.total} · ${esc(ps.communes)} communes · les mêmes que la carte</span><button ${x.A(ps.fermer)} class="btn-primary" style="padding:5px 14px;font-size:12px">OK</button></div>
  </div>`;
}

function reglagesModale(r, x, esc){
  const num = (ch, eteint) => `
    <label class="chp${eteint ? ' eteint' : ''}"><span>${esc(ch.label)}${info(esc, ch.tip)}</span>
      <span class="in"><input id="${ch.id}" type="text" inputmode="decimal" value="${esc(ch.v)}" placeholder="${esc(ch.placeholder)}" ${x.I(ch.set)} ${x.C(ch.set)}>${ch.unite ? `<em>${esc(ch.unite)}</em>` : '<em></em>'}</span></label>`;
  return `
  <div class="sc-pr-fond">
    <div class="sc-pr" role="dialog" aria-modal="true" aria-label="Paramètres du plan d'expansion">
      <div class="hd">
        <div><div class="t-section-title" style="font-size:17px">Paramètres du plan d'expansion</div>
          <div class="sous">Rien ne bouge avant « Appliquer » : le plan, ses cartes et les temps de route ne se recalculent qu’une fois.</div></div>
        <button ${x.A(r.annuler)} class="x" aria-label="Fermer">×</button>
      </div>
      <div class="corps">
        <section>
          <h4>Les ouvertures</h4>
          <label class="chp"><span>Ouvertures par province, au plus</span><select ${x.C(r.setN)}>${opts(r.nChoix, r.nVal)}</select></label>
          <label class="cb"><input type="checkbox"${r.seuil ? ' checked' : ''} ${x.C(r.toggleSeuil)}>Seulement les zones au-dessus d’un score</label>
          ${num(r.minScore, !r.seuil)}
          ${num(r.caMin)}
        </section>
        <section>
          <h4>L’espacement</h4>
          <label class="chp"><span>Écart minimum entre deux ouvertures</span><select ${x.C(r.setEcart)}>${opts(r.ecartChoix, r.ecartVal)}</select></label>
          <label class="cb${r.ecartVal === '0' ? ' eteint' : ''}"><input type="checkbox"${r.reseau ? ' checked' : ''} ${x.C(r.toggleReseau)}>Le même écart avec les magasins ouverts</label>
          <label class="cb${r.ecartVal === '0' ? ' eteint' : ''}" title="Décoché : l’écart est estimé à vol d’oiseau, à 45 km/h de moyenne"><input type="checkbox"${r.route ? ' checked' : ''} ${x.C(r.toggleRoute)}>Temps de route réels (Valhalla, OpenStreetMap)</label>
        </section>
        <section class="large">
          <h4>La concurrence et le modèle de CA</h4>
          <div class="grille">${r.modele.map(ch => num(ch)).join('')}</div>
          <p class="note">Ce sont les hypothèses de toute la carte du scouting : les changer ici les change aussi pour les zones candidates, la fiche et le dossier d’implantation.</p>
        </section>
        <section class="large">
          <h4>La langue du document</h4>
          <div class="seg2">${r.langues.map(l => `<button ${x.A(l.go)} class="${l.on ? 'on' : ''}">${esc(l.nom)}</button>`).join('')}</div>
          <p class="note">L’écran du plan, l’impression, le PDF et le CSV sortent dans cette langue. Les noms des communes restent ceux d’OpenStreetMap — néerlandais en Flandre, français en Wallonie, bilingues à Bruxelles.</p>
        </section>
      </div>
      <div class="pied">
        <button ${x.A(r.annuler)} class="btn-secondary" style="padding:8px 14px;font-size:12px">Annuler</button>
        <button ${x.A(r.appliquer)} class="btn-primary" style="padding:8px 18px;font-size:12px">Appliquer</button>
      </div>
    </div>
  </div>`;
}

function renderPlan(c, x){
  const { esc } = x;
  const d = c.plan, ps = d.provSel, btn = 'padding:7px 12px;font-size:12px;white-space:nowrap';
  const att = d.enCours ? ';opacity:.6' : '';
  return `
  <div style="position:absolute;inset:0;z-index:1200;background:#EDE7DE;display:flex;flex-direction:column">
    <style>${PLAN_UI_CSS}</style>
    <div style="position:relative;z-index:3;display:flex;align-items:center;gap:10px;padding:10px 16px;background:var(--color-surface);border-bottom:0.5px solid var(--color-border-tertiary);flex:0 0 auto;flex-wrap:wrap">
      <div class="t-section-title" style="font-size:16px">Plan d'expansion</div>
      <div style="font-size:11px;color:var(--color-text-muted);white-space:nowrap">${d.enCours ? 'temps de route en cours…' : `${d.nPts} ouverture${d.nPts > 1 ? 's' : ''} · ${esc(Math.round(d.total).toLocaleString('fr-BE'))} €`}</div>
      <div class="sc-seg sc-plan-source" role="group" aria-label="D’où viennent les ouvertures du plan">
        ${d.sources.map(o => `<button ${x.A(o.go)} class="${o.on ? 'on' : ''}" title="${esc(o.tip)}" aria-pressed="${o.on ? 'true' : 'false'}">${esc(o.nom)}</button>`).join('')}
      </div>
      <div style="position:relative">
        <button ${x.A(ps.toggle)} class="btn-secondary" style="${btn};display:inline-flex;align-items:center;gap:6px${ps.ouvert ? ';border-color:var(--color-primary);color:var(--color-primary)' : ''}" aria-expanded="${ps.ouvert ? 'true' : 'false'}">Provinces : <b style="font-weight:600">${esc(ps.label)}</b><span style="font-size:9px">▾</span></button>
        ${ps.ouvert ? provListe(ps, x, esc) : ''}
      </div>
      <button ${x.A(d.ouvrirReglages)} class="btn-secondary" style="${btn};display:inline-flex;align-items:center;gap:6px">${ROUE}Paramètres</button>
      <div class="sc-seg" role="group" aria-label="Langue du document" title="La langue du document : l’écran du plan, l’impression, le PDF et le CSV">
        ${d.langues.map(l => `<button ${x.A(l.go)} class="${l.on ? 'on' : ''}" title="${esc(l.nom)}">${esc(l.code.toUpperCase())}</button>`).join('')}
      </div>
      <div style="flex:1"></div>
      <button ${x.A(d.pdf)} class="btn-primary" ${d.busy ? 'disabled' : ''} style="${btn}${d.busy || d.enCours ? ';opacity:.6' : ''}" title="Tout le plan : la synthèse, puis une page par province">${d.busy ? (d.cartesBusy ? 'Cartes ' + esc(d.cartesBusy) + '…' : 'PDF en cours…') : 'PDF du plan'}</button>
      ${d.fichier && !d.busy ? `<a href="${esc(d.fichier.url)}" download="${esc(d.fichier.nom)}" class="btn-secondary" style="${btn};text-decoration:none;border-color:#1A6629;color:#1A6629" title="${esc(d.fichier.nom)} · ${d.fichier.ko} Ko">⬇ Enregistrer le PDF</a>` : ''}
      ${d.provCourante ? `<button ${x.A(d.provCourante.pdf)} class="btn-secondary" style="${btn};border-color:#1b5e20;color:#1b5e20${att}" title="La page de cette province seule, avec la méthode et les hypothèses">PDF ${esc(d.provCourante.nom)}</button>` : ''}
      <button ${x.A(d.csv)} class="btn-secondary" style="${btn}${att}">CSV</button>
      <button ${x.A(d.imprimer)} class="btn-secondary" style="${btn}${att}">Imprimer</button>
      ${d.expansion ? `<button ${x.A(d.expansion)} class="btn-secondary" style="${btn}${att}" title="Envoyer les points du plan dans l’Assistant expansion : agences immobilières du rayon, brochure, publicité Meta">✦ Assistant expansion</button>` : ''}
      <button ${x.A(d.fermer)} class="btn-secondary" style="${btn}">Fermer</button>
    </div>
    <div class="sc-plan-res">
      ${d.arrFiltre ? `<span class="chip arr">arrondissement de ${esc(d.arrFiltre.nom)} seul<button ${x.A(d.arrFiltre.retirer)} title="Revenir à tous les arrondissements" aria-label="Retirer">×</button></span>` : ''}
      ${d.resumeReglages.map(r => `<span class="chip">${esc(r)}</span>`).join('')}
      <button ${x.A(d.ouvrirReglages)} class="mod">modifier</button>
    </div>
    <div class="sc-plan-tabs" role="tablist">
      ${d.onglets.map(o => `<button ${x.A(o.go)} role="tab" aria-selected="${o.on ? 'true' : 'false'}" class="${o.on ? 'on' : ''}${o.k !== 'synthese' && !o.n ? ' vide' : ''}">${esc(o.nom)}<span>${o.n}</span></button>`).join('')}
    </div>
    <div id="sc-plan" class="sc-scroll" style="flex:1;overflow:auto;padding:18px 16px 28px">
      <style>${DOSS_CSS}</style>
      ${d.sansCandidates ? `<div class="sc-doss" style="text-align:center;padding:48px 24px"><div class="t-section-title" style="font-size:16px">Aucune zone candidate dans le plan</div><div class="mut" style="font-size:12.5px;margin-top:10px">${esc(d.sansCandidates)}</div></div>`
        : d.aucuneProv ? `<div class="sc-doss" style="text-align:center;padding:48px 24px"><div class="t-section-title" style="font-size:16px">Aucune province cochée</div><div class="mut" style="font-size:12.5px;margin-top:10px">Ouvrez la liste « Provinces » et cochez celles du plan — une seule suffit pour un plan de province.</div></div>`
        : d.enCours ? `<div class="sc-doss sc-attente" style="text-align:center;padding:48px 24px">
        <div class="t-section-title" style="font-size:16px">Temps de route en cours…</div>
        <div style="font-size:12.5px;margin-top:10px">${d.calc ? `${d.calc.examinees} zone${d.calc.examinees > 1 ? 's' : ''} examinée${d.calc.examinees > 1 ? 's' : ''} · ${d.calc.retenues} retenue${d.calc.retenues > 1 ? 's' : ''} · ${d.calc.appels} appel${d.calc.appels > 1 ? 's' : ''} au service de routage` : 'préparation'}</div>
        <div class="mut" style="font-size:11px;margin:16px auto 0;max-width:540px;line-height:1.5">Chaque zone candidate est comparée, en minutes de voiture, aux zones déjà retenues et aux magasins ouverts à moins de ${Math.round(d.cut)} km — service de routage Valhalla sur OpenStreetMap. Les trajets calculés restent sur ce poste : le prochain plan ira plus vite.</div>
      </div>` : planPage(Object.assign({}, d, { carte: d.img }), esc, 'assets/img/logo.png', x, d.onglet)}
    </div>
    ${d.reglages ? reglagesModale(d.reglages, x, esc) : ''}
  </div>`;
}

/* --- Vues tabulaires et comparaison d'arrondissements ---------------------- */
const overlayCss = 'position:absolute;inset:0;z-index:1200;background:var(--color-bg);overflow:auto;padding:16px';
const boxCss = 'background:var(--color-surface);border:0.5px solid var(--color-border-tertiary);border-radius:10px;overflow-x:auto;overflow-y:visible';
const headCss = 'background:var(--color-background-secondary);border-bottom:0.5px solid var(--color-border-secondary);min-width:max-content';
const lineCss = 'align-items:center;border-bottom:0.5px solid var(--color-border-tertiary);font-size:12px;min-width:max-content';
const ZONES_GRID = '48px 180px 160px 62px 90px 112px 64px 220px 80px 130px 90px';
const CONC_GRID = '44px 230px 150px 170px 76px 64px 74px 64px 280px 64px';
const ARR_GRID = '190px 84px 104px 104px 150px 92px 76px 96px 84px 110px';

export function renderOverlays(c, x){
  const { esc } = x;
  if (c.dossier) return renderDossier(c, x);
  if (c.plan) return renderPlan(c, x);
  if (c.isZones) return `
  <div id="sc-table" class="sc-scroll" style="${overlayCss}">
    <div style="display:flex;align-items:baseline;gap:12px;margin-bottom:12px">
      <div class="t-section-title" style="font-size:16px">Zones candidates</div>
      <div style="font-size:11px;color:var(--color-text-muted);flex:1">${c.wiz.fait ? 'Balayage des arrondissements retenus par l’assistant — indépendant du cadrage de la carte' : 'Balayage de la vue carte courante'} · score minimum ${c.minScore} · clic sur une ligne pour ouvrir la fiche</div>
      ${c.googleListe.ok ? `<button ${x.A(c.googleListe.chargerZones)} class="btn-secondary" title="Les concurrents du rayon de chaque zone, dans l’ordre du tableau (100 commerces au plus) : note, nombre d’avis, avis et photo relus chez Google ; les zones se recalculent" style="padding:7px 12px;font-size:12px">${esc(c.googleListe.label)}</button>` : ''}
      <button ${x.A(c.exportZones)} class="btn-primary" style="padding:7px 12px;font-size:12px">Exporter CSV</button>
    </div>
    <div class="sc-scroll" style="${boxCss}">
      <div style="display:grid;grid-template-columns:${ZONES_GRID};${headCss}">
        ${c.zonesCols.map(k => `<button ${x.A(k.sort)} class="t-admin-label" style="border:none;background:transparent;text-align:left;padding:9px 8px;cursor:pointer">${esc(k.label)}${info(esc, k.tip)}</button>`).join('')}
      </div>
      ${c.zonesRows.map(r => `
      <div ${x.A(r.open)} class="hv-bg" style="display:grid;grid-template-columns:${ZONES_GRID};${lineCss};cursor:pointer">
        <span style="padding:8px;color:var(--color-text-muted)">${r.rang}</span>
        <span style="padding:8px;font-weight:500;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${esc(r.commune)}<button ${x.A(r.dossier)} class="btn-secondary" style="padding:2px 7px;font-size:10px;margin-left:8px;vertical-align:middle" title="Ouvrir le dossier d'implantation de cette ville — à imprimer ou à télécharger">Dossier</button></span>
        <span style="padding:8px;color:var(--color-text-muted)">${esc(r.arr)}</span>
        <span style="padding:8px;font-weight:600;color:#1b5e20">${r.score}</span>
        <span style="padding:8px">${esc(r.hh)}</span>
        <span style="padding:5px 8px;display:flex;align-items:center;gap:4px"${r.noms ? ` data-sc-tip="${esc(r.noms)}"` : ''}>${r.n}${r.photos.map(f => `<img src="${f.photo}" alt="" title="${esc(f.nom)}" style="width:24px;height:24px;object-fit:cover;border-radius:4px">`).join('')}</span>
        <span style="padding:8px;color:${r.forts ? 'var(--color-primary)' : 'var(--color-text-muted)'}">${r.forts}</span>
        <span style="padding:8px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;${r.chainesN ? 'font-weight:500' : 'color:var(--color-text-muted)'}" title="${esc(r.chaines)}">${esc(r.chaines)}</span>
        <span style="padding:8px">${esc(r.emprise)}</span>
        <span style="padding:8px;font-weight:500">${esc(r.ca)}</span>
        <span style="padding:8px;color:var(--color-text-muted)">${esc(r.m2)}</span>
      </div>`).join('')}
      ${c.zonesRows.length ? '' : `<div style="padding:14px 12px;font-size:12px;color:var(--color-text-muted)">${esc(c.zonesEmpty)}</div>`}
    </div>
  </div>`;

  if (c.isTop5) return `
  <div id="sc-table" class="sc-scroll" style="${overlayCss}">
    <div style="display:flex;align-items:baseline;gap:12px;margin-bottom:12px">
      <div class="t-section-title" style="font-size:16px">Top 5 par province</div>
      <div style="font-size:11px;color:var(--color-text-muted);flex:1">Balayage de chaque province cochée sur toute son emprise · une zone par commune · sans score minimum (score sous ${c.minScore} en orange) · clic sur une ligne pour ouvrir la fiche</div>
      <button ${x.A(c.ouvrirPlan)} class="btn-secondary" style="padding:7px 12px;font-size:12px;border-color:#1b5e20;color:#1b5e20;font-weight:600">Plan d'expansion</button>
      <button ${x.A(c.exportTop5)} class="btn-primary" style="padding:7px 12px;font-size:12px">Exporter CSV</button>
    </div>
    <div class="sc-scroll" style="${boxCss}">
      <div style="display:grid;grid-template-columns:${ZONES_GRID};${headCss}">
        ${c.top5Cols.map(k => `<span class="t-admin-label" style="padding:9px 8px;display:inline-flex;align-items:center">${esc(k.label)}${info(esc, k.tip)}</span>`).join('')}
      </div>
      ${c.top5.map(g => `
      <div style="display:flex;align-items:baseline;gap:10px;padding:10px 8px 6px;border-bottom:0.5px solid var(--color-border-tertiary);background:var(--color-background-secondary)">
        <span style="font-size:12.5px;font-weight:600">${esc(g.prov)}</span>
        <span style="font-size:11px;color:var(--color-text-muted)">${esc(g.detail)}</span>
      </div>
      ${g.rows.map(r => `
      <div ${x.A(r.open)} class="hv-bg" style="display:grid;grid-template-columns:${ZONES_GRID};${lineCss};cursor:pointer">
        <span style="padding:8px;color:var(--color-text-muted)">${r.rang}</span>
        <span style="padding:8px;font-weight:500;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${esc(r.commune)}<button ${x.A(r.dossier)} class="btn-secondary" style="padding:2px 7px;font-size:10px;margin-left:8px;vertical-align:middle" title="Ouvrir le dossier d'implantation de cette ville — à imprimer ou à télécharger">Dossier</button></span>
        <span style="padding:8px;color:var(--color-text-muted)">${esc(r.arr)}</span>
        <span style="padding:8px;font-weight:600;color:${r.score >= c.minScore ? '#1b5e20' : '#c17a2a'}">${r.score}</span>
        <span style="padding:8px">${esc(r.hh)}</span>
        <span style="padding:8px"${r.noms ? ` data-sc-tip="${esc(r.noms)}"` : ''}>${r.n}</span>
        <span style="padding:8px;color:${r.forts ? 'var(--color-primary)' : 'var(--color-text-muted)'}">${r.forts}</span>
        <span style="padding:8px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;${r.chaines !== '—' ? 'font-weight:500' : 'color:var(--color-text-muted)'}" title="${esc(r.chaines)}">${esc(r.chaines)}</span>
        <span style="padding:8px">${esc(r.emprise)}</span>
        <span style="padding:8px;font-weight:500">${esc(r.ca)}</span>
        <span style="padding:8px;color:var(--color-text-muted)">${esc(r.m2)}</span>
      </div>`).join('')}
      ${g.rows.length ? '' : `<div style="padding:10px 12px;font-size:12px;color:var(--color-text-muted)">Aucune zone hors des rayons d'exclusion dans cette province.</div>`}`).join('')}
      ${c.top5.length ? '' : `<div style="padding:14px 12px;font-size:12px;color:var(--color-text-muted)">${esc(c.top5Empty)}</div>`}
    </div>
  </div>`;

  if (c.isConc) return `
  <div id="sc-table" class="sc-scroll" style="${overlayCss}">
    <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px">
      <div class="t-section-title" style="font-size:16px">Concurrents</div>
      <input id="sc-q" type="text" placeholder="Filtrer par nom, commune, arrondissement" value="${esc(c.q)}" ${x.I(c.setQ)} style="flex:1;max-width:300px;padding:7px 9px;border:0.5px solid var(--color-border-secondary);border-radius:6px;background:var(--color-surface);font-size:12px;font-family:var(--font-ui);color:var(--color-text)">
      <div style="font-size:11px;color:var(--color-text-muted);flex:1">${esc(c.concCount)} · 400 lignes max</div>
      <button ${x.A(c.enrichAll)} class="btn-secondary" style="padding:7px 12px;font-size:12px">${esc(c.enrichAllLabel)}</button>
      ${c.googleListe.ok ? `<button ${x.A(c.googleListe.charger)} class="btn-secondary" title="La liste filtrée (100 commerces au plus) : note, nombre d’avis, avis et photo relus chez Google" style="padding:7px 12px;font-size:12px">${esc(c.googleListe.label)}</button>` : ''}
      <button ${x.A(c.exportConc)} class="btn-primary" style="padding:7px 12px;font-size:12px">Exporter CSV</button>
    </div>
    <div class="sc-scroll" style="${boxCss}">
      <div style="display:grid;grid-template-columns:${CONC_GRID};${headCss}">
        <span></span>
        ${['Enseigne', 'Commune', 'Arrondissement', 'Note / 5', 'Avis', 'Source', 'Force', 'Commentaire', 'Carte'].map(l => `<span class="t-admin-label" style="padding:9px 8px">${l}${info(esc, c.concTips[l])}</span>`).join('')}
      </div>
      ${c.concRows.map(r => `
      <div style="display:grid;grid-template-columns:${CONC_GRID};${lineCss}">
        ${r.photo ? `<img src="${r.photo}" alt="" style="width:36px;height:36px;object-fit:cover;border-radius:6px;margin:3px 0;box-shadow:0 0 0 2px ${r.color}">` : `<span style="width:8px;height:8px;border-radius:50%;background:${r.color};margin-left:4px"></span>`}
        <span style="padding:6px 8px;font-weight:500;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(r.name)}${r.url ? ` <a href="${esc(r.url)}" target="_blank" rel="noopener" style="font-weight:400;font-size:10px;color:var(--color-text-muted)">Google ↗</a>` : ''}</span>
        <span style="padding:6px 8px;color:var(--color-text-muted)">${esc(r.commune)}</span>
        <span style="padding:6px 8px;color:var(--color-text-muted)">${esc(r.arr)}</span>
        <input id="sc-cn-${esc(r.id)}" type="number" min="0" max="5" step="0.1" placeholder="–" value="${esc(r.note)}" ${x.C(r.setNote)} style="width:58px;margin:4px 8px;${numCss}">
        <span style="padding:6px 8px;color:var(--color-text-muted)">${esc(r.avis)}</span>
        <span style="padding:6px 8px;color:var(--color-text-muted)">${esc(r.src)}</span>
        <span style="padding:6px 8px">${r.force} %</span>
        <input id="sc-cc-${esc(r.id)}" type="text" maxlength="200" placeholder="Commentaire terrain" value="${esc(r.comment)}" ${x.C(r.setComment)} style="margin:4px 8px;min-width:0;${txtCss}">
        <button ${x.A(r.locate)} class="icon-circle" style="width:22px;height:22px;margin:0 8px" title="Voir sur la carte">→</button>
      </div>`).join('')}
    </div>
  </div>`;

  if (c.isArr) return `
  <div id="sc-table" class="sc-scroll" style="${overlayCss}">
    <div style="display:flex;align-items:baseline;gap:12px;margin-bottom:12px">
      <div class="t-section-title" style="font-size:16px">Arrondissements</div>
      <div style="font-size:11px;color:var(--color-text-muted);flex:1">Clic sur une ligne pour filtrer la carte</div>
      <button ${x.A(c.exportArr)} class="btn-primary" style="padding:7px 12px;font-size:12px">Exporter CSV</button>
    </div>
    <div class="sc-scroll" style="${boxCss}">
      <div style="display:grid;grid-template-columns:${ARR_GRID};${headCss}">
        ${c.arrCols.map(k => `<button ${x.A(k.sort)} class="t-admin-label" style="border:none;background:transparent;text-align:left;padding:9px 8px;cursor:pointer">${esc(k.label)}${info(esc, k.tip)}</button>`).join('')}
      </div>
      ${c.arrRows.map(r => `
      <div ${x.A(r.pick)} class="hv-bg" style="display:grid;grid-template-columns:${ARR_GRID};${lineCss};cursor:pointer">
        <span style="padding:8px;font-weight:500">${esc(r.arr)}</span>
        <span style="padding:8px;color:var(--color-text-muted)">${r.communes}</span>
        <span style="padding:8px">${esc(r.pop)}</span>
        <span style="padding:8px">${esc(r.hh)}</span>
        <span style="padding:8px;font-weight:500">${esc(r.market)}</span>
        <span style="padding:8px">${r.shops}</span>
        <span style="padding:8px;color:var(--color-primary)">${r.strong}</span>
        <span style="padding:8px">${esc(r.dens)}</span>
        <span style="padding:8px">${esc(r.avg)}</span>
        <span style="padding:8px;color:var(--color-text-muted)">${esc(r.perShop)}</span>
      </div>`).join('')}
    </div>
  </div>`;

  if (c.compare) return `
  <div style="position:absolute;inset:0;z-index:700;background:var(--color-bg);display:flex;flex-direction:column">
    <div style="display:flex;align-items:center;gap:12px;padding:12px 16px;background:var(--color-surface);border-bottom:0.5px solid var(--color-border-tertiary)">
      <div class="t-section-title" style="font-size:16px">Comparaison d'arrondissements</div>
      <div style="flex:1"></div>
      <button ${x.A(c.toggleCompare)} class="btn-secondary" style="padding:6px 12px;font-size:12px">Retour à la carte</button>
    </div>
    <div id="sc-compare" class="sc-scroll" style="flex:1;display:grid;grid-template-columns:1fr 1fr;gap:16px;padding:16px;overflow-y:auto;align-content:start">
      ${c.compareCols.map(k => `
      <div style="background:var(--color-surface);border:0.5px solid var(--color-border-tertiary);border-radius:12px;padding:16px">
        <select ${x.C(k.setArr)} style="${selCss};margin-bottom:14px">${opts(k.options, k.arr)}</select>
        ${k.rows.map(r => `
        <div style="display:flex;align-items:baseline;justify-content:space-between;gap:10px;padding:7px 0;border-bottom:0.5px solid var(--color-border-tertiary)">
          <span style="font-size:12px;color:var(--color-text-muted)">${esc(r.k)}</span>
          <span style="font-size:13px;font-weight:500">${esc(r.v)}</span>
        </div>`).join('')}
        <div class="t-admin-label" style="margin:16px 0 8px">${esc(k.histTitle)}</div>
        <div style="display:flex;align-items:flex-end;gap:4px;height:96px">
          ${k.hist.map(h => `
          <div style="flex:1;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;gap:4px;height:100%">
            <span style="font-size:9px;color:var(--color-text-muted)">${h.n}</span>
            <div style="width:100%;border-radius:3px 3px 0 0;background:${h.color};height:${h.h}"></div>
            <span style="font-size:9px;color:var(--color-text-muted)">${esc(h.label)}</span>
          </div>`).join('')}
        </div>
      </div>`).join('')}
    </div>
  </div>`;

  return '';
}

/* --- Modale « Magasins du réseau » et notification ------------------------- */
export function renderModal(c, x){
  const { esc } = x;
  const col = (k, green) => `
  <div style="flex:1 1 0;min-width:200px;border:${green ? '1px solid rgba(27,94,32,.4)' : '0.5px solid var(--color-border-tertiary)'};border-radius:10px;overflow:hidden">
    <div style="padding:12px 14px;background:${green ? 'rgba(27,94,32,.08)' : 'var(--color-background-secondary)'};border-bottom:0.5px solid var(--color-border-tertiary)">
      <div style="font-size:13px;font-weight:600;${green ? 'color:#1b5e20' : ''}">${esc(k.nom)}</div>
      <div style="font-size:11px;color:var(--color-text-muted)">${esc(k.statut)}</div>
    </div>
    ${k.rows.map(r => `
    <div style="display:flex;align-items:baseline;justify-content:space-between;gap:8px;padding:6px 12px;border-bottom:0.5px solid var(--color-border-tertiary)${r.fort ? ';background:rgba(141,29,44,.05)' : ''}">
      <span style="font-size:11px;color:${r.fort ? 'var(--color-primary)' : 'var(--color-text-muted)'}">${esc(r.k)}</span>
      <span style="font-size:12px;font-weight:${r.fort ? '600' : '500'};text-align:right">${esc(r.v)}</span>
    </div>`).join('')}
    ${green ? `
    <div style="display:flex;gap:6px;padding:10px 12px">
      <button ${x.A(c.refDepuisZone)} class="btn-secondary" style="flex:1;padding:7px 6px;font-size:11px;border-color:#1b5e20;color:#1b5e20">Retenir comme point de comparaison</button>
    </div>` : `
    <div style="display:flex;gap:6px;padding:10px 12px;flex-wrap:wrap">
      ${k.magasin ? `<button ${x.A(k.modifier)} class="btn-primary" style="flex:1;padding:7px 6px;font-size:11px">Modifier</button>` : ''}
      ${k.magasin && k.supprimer ? `<button ${x.A(k.supprimer)} class="btn-secondary" style="flex:0 0 auto;padding:7px 8px;font-size:11px" title="Effacer la saisie et revenir aux chiffres de l’étude">Effacer</button>` : ''}
      ${k.locate ? `<button ${x.A(k.locate)} class="btn-secondary" style="flex:1;padding:7px 6px;font-size:11px">Voir sur la carte</button>` : ''}
      ${k.applyDepense ? `<button ${x.A(k.applyDepense)} class="btn-secondary" style="flex:1;padding:7px 6px;font-size:11px">Reprendre sa dépense</button>` : ''}
      ${k.perso ? `<button ${x.A(k.modifier)} class="btn-secondary" style="flex:1;padding:7px 6px;font-size:11px">Modifier</button>
      <button ${x.A(k.supprimer)} class="btn-secondary" style="flex:0 0 auto;padding:7px 9px;font-size:11px" title="Retirer ce point">×</button>` : ''}
    </div>`}
  </div>`;

  // Le formulaire d'un point de comparaison : les mêmes lignes qu'une colonne,
  // à remplir. Vide = la ligne affichera « — ».
  const formulaire = f => `
  <div style="flex:1 1 0;min-width:240px;max-width:300px;border:1px solid var(--color-primary);border-radius:10px;overflow:hidden">
    <div style="padding:12px 14px;background:rgba(141,29,44,.06);border-bottom:0.5px solid var(--color-border-tertiary)">
      <div style="font-size:13px;font-weight:600">${f.magasin ? esc(f.magasin) + ' — données du magasin' : f.neuf ? 'Nouveau point de comparaison' : 'Modifier le point'}</div>
      <div style="font-size:11px;color:var(--color-text-muted)">${f.magasin ? 'Le CA prévu réaliste est celui auquel le réel se compare ; les autres champs partent de l’étude de marché — corrige ce que tu sais.' : f.depuisZone ? 'Pré-rempli avec la zone évaluée — corrige ce que tu sais.' : 'Un magasin à ouvrir, une zone mesurée, un concurrent connu.'}</div>
    </div>
    <div style="padding:8px 12px 4px;display:flex;flex-direction:column;gap:6px">
      ${f.champs.map(ch => `
      <label style="display:flex;flex-direction:column;gap:2px;font-size:10.5px;color:var(--color-text-muted)">${esc(ch.label)}
        <input id="sc-ref-${ch.k}" type="${ch.type}" step="any" value="${esc(ch.v)}" ${x.C(ch.set)} ${x.I(ch.set)} style="${txtCss};font-size:12px;padding:5px 7px;text-align:${ch.type === 'number' ? 'right' : 'left'}">
      </label>`).join('')}
    </div>
    <div style="display:flex;gap:6px;padding:10px 12px">
      <button ${x.A(f.enregistrer)} class="btn-primary" style="flex:1;padding:8px 6px;font-size:12px">Enregistrer</button>
      <button ${x.A(f.annuler)} class="btn-secondary" style="flex:0 0 auto;padding:8px 10px;font-size:12px">Annuler</button>
    </div>
  </div>`;
  const ajouter = `
  <button ${x.A(c.refOuvrir)} style="flex:0 0 200px;min-height:160px;border:1px dashed var(--color-border-secondary);border-radius:10px;background:transparent;font-family:var(--font-ui);font-size:12px;color:var(--color-text-muted);cursor:pointer;padding:16px">
    <span style="display:block;font-size:22px;line-height:1;margin-bottom:6px">＋</span>Ajouter un point de comparaison
    <span style="display:block;font-size:10.5px;margin-top:6px;line-height:1.4">un magasin à ouvrir, une zone mesurée, un concurrent connu</span>
  </button>`;

  const modal = c.reseau ? `
  <div style="position:fixed;inset:0;z-index:900;background:rgba(34,34,34,.45);display:flex;align-items:center;justify-content:center;padding:32px;animation:fadeIn 140ms ease">
    <div style="background:var(--color-surface);border-radius:14px;width:100%;max-width:1100px;max-height:88vh;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 18px 50px rgba(0,0,0,.28)">
      <div style="display:flex;align-items:baseline;gap:14px;padding:16px 20px;border-bottom:0.5px solid var(--color-border-tertiary)">
        <div class="t-section-title" style="font-size:18px">Magasins du réseau — points de comparaison</div>
        <div style="font-size:11px;color:var(--color-text-muted);flex:1">Chiffres des études GeoConsulting — Sombreffe, 17-04-2024 ; Halle, 28-08-2024 —, puis les points ajoutés à la main · la colonne verte reprend la zone évaluée en cours</div>
        <button ${x.A(c.closeReseau)} class="btn-secondary" style="padding:6px 12px;font-size:12px">Fermer</button>
      </div>
      <div id="sc-modal" class="sc-scroll" style="flex:1;overflow:auto;padding:18px 20px 22px">
        <div style="display:flex;gap:14px;align-items:flex-start;flex-wrap:wrap">
          ${c.reseauCols.map(k => col(k, false)).join('')}
          ${c.hasZoneCol ? col(c.zoneCol, true) : ''}
          ${c.refForm ? formulaire(c.refForm) : ajouter}
        </div>
      </div>
    </div>
  </div>` : '';

  const wizard = renderWizard(c, x);

  const toast = c.toast ? `<div style="position:fixed;bottom:24px;right:24px;z-index:1300;background:#1C1A17;color:#fff;border-radius:10px;padding:12px 18px;font-size:13px;box-shadow:0 10px 30px rgba(34,34,34,0.3);animation:toastIn 200ms ease;max-width:420px">${esc(c.toast)}</div>` : '';
  return modal + wizard + toast;
}

/* --- L'assistant : quatre questions, puis les points chauds ----------------
 * Il n'invente aucun calcul : il écrit dans les réglages que l'écran utilise
 * déjà, et montre en même temps ce que chaque réponse change. */
export function renderWizard(c, x){
  const { esc } = x;
  const w = c.wiz;
  if (!w || !w.etape) return '';
  const e = w.etape;

  const pas = `<div class="wz-pas">${w.pas.map((p, i) => `
    <button ${x.A(w.aller(i + 1))} class="${i + 1 === e ? 'on' : (i + 1 < e ? 'fait' : '')}"><b>${i + 1 < e ? '✓' : i + 1}</b>${esc(p[0])}<small>${esc(p[1])}</small></button>`).join('')}</div>`;

  const corps1 = `
    <div class="wz-q">Dans quelles provinces cherchez-vous ?</div>
    <p class="wz-a">Le chiffre est le nombre de boulangeries et pâtisseries relevées. Vous resserrerez sur un arrondissement à l’étape suivante.</p>
    ${['Bruxelles', 'Flandre', 'Wallonie'].map(reg => {
      const L = w.provinces.filter(p => p.reg === reg);
      return L.length ? `<div class="wz-reg">${esc(reg)}</div><div class="wz-prov">${L.map(p => `
        <button ${x.A(p.toggle)} class="wz-p${p.on ? ' on' : ''}"><span class="ck"></span>
          <div class="n">${esc(p.nom)}</div>
          <div class="s">${p.shops ? p.shops.toLocaleString('fr-BE') + ' commerces' : '—'}<br>${p.hh ? Math.round(p.hh).toLocaleString('fr-BE') + ' ménages' : ''}</div></button>`).join('')}</div>` : '';
    }).join('')}`;

  const corps2 = `
    <div class="wz-q">Quel arrondissement ?</div>
    <p class="wz-a">« Ménages par point de vente » dit où l’offre est la moins dense : plus le chiffre est haut, plus il reste de la place. C’est la colonne qui trie. « Dont chaînes » compte les enseignes déjà implantées — elles ne s’installent pas au hasard, leur présence valide la zone de chalandise autant qu’elle la dispute.</p>
    <div class="sc-ville wz-ville">
      <input id="wz-ville" type="text" autocomplete="off" spellcheck="false" placeholder="Vous connaissez la ville ? Tapez son nom" value="${esc(w.wville)}" ${x.I(w.setWville)} ${x.K(w.wvilleEntree)}>
      ${w.wvilles.length ? `<div class="res">${w.wvilles.map(v => `
        <button ${x.A(v.aller)}><span class="n">${esc(v.nom)}</span><span class="m">${esc(v.meta)}</span></button>`).join('')}</div>` : ''}
      ${w.wvilleVide ? `<div class="vide">${esc(w.wvilleVide)}</div>` : ''}
    </div>
    <table class="wz-t">
      <tr><th style="width:26px"></th><th>Arrondissement</th><th>Communes</th><th>Ménages</th><th>Commerces</th><th>dont forts</th><th>dont chaînes</th><th>Ménages / point de vente</th><th>Note moy.</th></tr>
      <tr ${x.A(w.choisirTous)} class="${w.arrTous ? 'on' : ''}"><td><span class="rad"></span></td><td>Tous les arrondissements</td>
        <td colspan="7" style="text-align:left;color:var(--color-text-muted)">toute la sélection de provinces</td></tr>
      ${w.arrs.map(a => `<tr ${x.A(a.choisir)} class="${a.on ? 'on' : ''}">
        <td><span class="rad"></span></td><td>${esc(a.nom)}</td><td>${a.communes}</td><td>${esc(a.hhTxt)}</td>
        <td>${a.shops}</td><td>${a.strong}</td>
        <td${a.marquesTxt ? ` title="${esc(a.marquesTxt)}"` : ''}>${a.chains}${a.marquesTxt ? `<em class="mq">${esc(a.marquesTxt)}</em>` : ''}</td>
        <td><span class="bar" style="width:${a.barre}px"></span>${esc(a.perTxt)}</td><td>${esc(a.avgTxt)}</td></tr>`).join('')}
    </table>
    ${w.arrs.length ? '' : '<p class="wz-a" style="margin-top:10px">Aucun arrondissement dans les provinces cochées — revenez à l’étape 1.</p>'}`;

  const n = w.notes;
  const corps3 = `
    <div class="wz-q">Qu’est-ce qu’un vrai concurrent, pour vous ?</div>
    <p class="wz-a">Deux notes suffisent à le dire. En dessous de la première, le commerce est ignoré ; au-dessus de la seconde, il interdit une implantation autour de lui. Entre les deux, il pèse à proportion de sa note.</p>
    <div class="wz-seuil">
      <div class="wz-s"><div class="k">En dessous, ce n’est pas un concurrent</div>
        <div class="v"><input id="wz-weak" value="${w.weak.toFixed(1).replace('.', ',')}" ${x.C(w.setWeak)}><em>★ sur 5</em></div>
        <div class="s">Un commerce noté sous cette barre ne pèse rien dans la pression concurrentielle. <b>${n.ignores}</b> commerce${n.ignores > 1 ? 's sortent' : ' sort'} ainsi du calcul.</div></div>
      <div class="wz-s fort"><div class="k">Au-dessus, c’est un concurrent fort</div>
        <div class="v"><input id="wz-thresh" value="${w.thresh.toFixed(1).replace('.', ',')}" ${x.C(w.setThresh)}><em>★ sur 5</em></div>
        <div class="s">Zone rouge de <input id="wz-radius" value="${w.radius.toFixed(1).replace('.', ',')}" ${x.C(w.setRadius)} style="width:44px;border:1px solid var(--color-border-secondary);border-radius:5px;padding:1px 4px;font: 600 11px var(--font-ui);text-align:center"> km autour de lui, et poids majoré de moitié. <b>${n.forts}</b> commerce${n.forts > 1 ? 's sont' : ' est'} dans ce cas.</div></div>
    </div>
    <div class="wz-q" style="margin-top:4px">Où ces deux barres coupent</div>
    <p class="wz-a">${n.notes ? 'Les ' + n.notes + ' commerces notés de la sélection, par tranche de note.' : 'Aucun commerce noté dans cette sélection : les deux barres ne coupent rien pour l’instant. La force vient alors des signaux OpenStreetMap (enseigne, site, horaires), et les notes Google se chargent depuis l’écran.'}</p>
    ${n.notes ? `<div class="wz-dist">
      ${n.bars.map(b => `<div><em>${b.n}</em><i class="${b.cls}" style="height:${Math.round(58 * b.h / 100)}px"></i><span>${esc(b.label)}</span></div>`).join('')}
      <div class="wz-coupe" style="left:${n.xWeak.toFixed(1)}%"><span>${w.weak.toFixed(1).replace('.', ',')} ★</span></div>
      <div class="wz-coupe f" style="left:${n.xFort.toFixed(1)}%"><span>${w.thresh.toFixed(1).replace('.', ',')} ★ — fort</span></div>
    </div>` : ''}
    <div class="wz-cnt"><span class="ign">${n.ignores} ignoré${n.ignores > 1 ? 's' : ''}</span><span>${n.comptes} compté${n.comptes > 1 ? 's' : ''} à proportion</span><span class="fort">${n.forts} fort${n.forts > 1 ? 's' : ''} → autant de zones rouges</span><span class="ign">${n.sans} sans note</span></div>

    <div class="wz-q" style="margin-top:14px">Le terrain que vous cherchez</div>
    <p class="wz-a">Deux conditions de plus, facultatives. La première cherche le vide : un emplacement où personne n’est installé dans le rayon. La seconde écarte les campagnes : il faut du monde autour.</p>
    <div class="wz-seuil">
      <div class="wz-s"><div class="k">Concurrents dans le rayon</div>
        <div class="v"><input id="wz-nmax" value="${esc(w.nMaxTxt)}" placeholder="sans limite" ${x.C(w.setNMax)} style="width:104px;font-size:15px"><em>au plus</em></div>
        <div class="s"><button ${x.A(w.toggleSansBoul)} class="btn-secondary" style="padding:3px 9px;font-size:10.5px;${w.sansBoul ? 'border-color:var(--color-primary);color:var(--color-primary);font-weight:600' : ''}">${w.sansBoul ? '✓ aucune boulangerie' : 'aucune boulangerie'}</button> — laissez vide pour ne pas filtrer.</div></div>
      <div class="wz-s"><div class="k">Ménages minimum dans le rayon</div>
        <div class="v"><input id="wz-hhmin" value="${esc(w.hhMinTxt)}" placeholder="0" ${x.C(w.setHhMin)} style="width:104px;font-size:15px"><em>ménages</em></div>
        <div class="s">La densité, là où elle compte : les ménages du rayon de ${w.radius.toFixed(1).replace('.', ',')} km, pas ceux de la commune. À 0, aucun minimum.</div></div>
    </div>
    <div class="wz-seuil" style="grid-template-columns:1fr">
      <div class="wz-s"><div class="k">Près d’un zoning d’activité</div>
        <div class="v"><input id="wz-zone" value="${esc(w.zoneMaxTxt)}" placeholder="sans condition" ${x.C(w.setZoneMax)} style="width:134px;font-size:15px"${w.zoningPret ? '' : ' disabled'}><em>km au plus</em>
          ${w.zoningPret ? `<button ${x.A(w.toggleZoning)} class="btn-secondary" style="padding:4px 10px;font-size:10.5px;margin-left:6px;${w.zoneMax != null ? 'border-color:var(--color-primary);color:var(--color-primary);font-weight:600' : ''}">${w.zoneMax != null ? '✓ à 2 km d’un zoning' : 'à 2 km d’un zoning'}</button>` : ''}</div>
        <div class="s">${w.zoningPret
          ? 'Zones d’activité, de commerce et de vente relevées sur OpenStreetMap — <b>' + w.zoning.toLocaleString('fr-BE') + '</b> en Belgique. La distance se mesure au <b>bord</b> de la zone, pas à son centre. Les travailleurs d’un parc déjeunent à côté ; le passage y est en semaine, pas le dimanche.'
          : 'Le relevé du zoning n’est pas encore en cache. Il se fait le dimanche, séparément des commerces — le filtre s’allumera tout seul quand les zones seront là.'}</div></div>
    </div>`;

  const corps4 = `
    <div class="wz-q">Quel chiffre d’affaires visez-vous ?</div>
    <p class="wz-a">L’assistant ne retiendra que les emplacements dont le CA théorique atteint ce montant, au modèle de l’étude Halle. Laissez à 0 pour ne pas filtrer.</p>
    <div class="wz-ca">
      <div class="big"><div class="k">CA annuel TTC visé</div><input id="wz-ca" value="${esc(w.caViseTxt)}" placeholder="0" ${x.C(w.setCaVise)}></div>
      <div class="eq">CA = ménages du rayon × dépense par ménage × emprise ÷ (1 − passage)<br>
        À ce montant et à une emprise de <b>${esc(w.empriseVise)}</b>, il faut environ <b>${esc(w.hhVises)} ménages</b> dans le rayon de ${w.radius.toFixed(1).replace('.', ',')} km.</div>
    </div>
    <div class="wz-q" style="margin-top:6px">Les hypothèses du modèle</div>
    <p class="wz-a">Elles viennent de l’étude GeoConsulting (Halle, août 2024) et sont les mêmes que dans le panneau de gauche.</p>
    <div class="wz-hyp">
      ${w.hyp.map((h, i) => `<label><span class="k">${esc(h.k)} (${esc(h.u)})</span><input id="wz-hyp-${i}" value="${esc(h.v)}" ${x.C(h.set)}></label>`).join('')}
    </div>`;

  const corps = e === 1 ? corps1 : e === 2 ? corps2 : e === 3 ? corps3 : corps4;
  const resume = e === 4 && w.obstacle ? w.obstacle
    : e === 1 ? w.provResume : e === 2 ? w.arrResume
    : e === 3 ? 'Les deux barres sont enregistrées dans les hypothèses : elles servent aussi à l’écran hors assistant.'
    : (w.caVise ? 'Le balayage ne gardera que les emplacements à ' + w.resume[4].replace('CA ≥ ', '') + ' ou plus.' : 'Sans plancher, tous les emplacements au-dessus du score minimum sont gardés.');

  return `
  <div class="wz-ov">
    <div class="wz">
      <button ${x.A(w.fermer)} class="wz-x">✕</button>
      <div class="wz-hd"><h2>Où puis-je ouvrir, et pour combien ?</h2>
        <p>Quatre questions. À la fin, la carte ne montre plus que les emplacements qui tiennent vos conditions.</p></div>
      ${pas}
      <div id="sc-wiz" class="wz-corps sc-scroll">${corps}</div>
      <div class="wz-pd"><span class="t">${esc(resume)}</span><span class="sp"></span>
        ${e > 1 ? `<button ${x.A(w.aller(e - 1))} class="btn-secondary" style="padding:7px 14px;font-size:12px">← Retour</button>` : `<button ${x.A(w.fermer)} class="btn-secondary" style="padding:7px 14px;font-size:12px">Annuler</button>`}
        ${e < 4 ? `<button ${x.A(w.aller(e + 1))} class="btn-primary" style="padding:8px 18px;font-size:12px"${e === 1 && w.provVide ? ' disabled' : ''}>Continuer →</button>`
                : `<button ${x.A(w.terminer)} class="btn-primary" style="padding:8px 18px;font-size:12px">Voir les points chauds →</button>`}
      </div>
    </div>
  </div>`;
}
