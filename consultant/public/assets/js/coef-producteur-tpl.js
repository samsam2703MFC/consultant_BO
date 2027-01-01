/* Cockpit CEO — gabarit du coefficient producteur, Résultat › Mois (valeurs : coef-producteur-vals.js).
 * Une carte sobre : le CA net de la boulangerie-pâtisserie, les achats au producteur, le coefficient, magasin par
 * magasin puis le réseau. Pas de couleur de verdict — aucune cible n'est posée pour ce rapport. */

export function tplCoefProducteur(g, x){
  const { esc } = x;
  const cap = 'font-size:10px;font-weight:400;text-transform:uppercase;letter-spacing:.07em;color:var(--color-text-muted)';
  const num = 'font-variant-numeric:tabular-nums';
  const tete = `<div style="display:flex;justify-content:space-between;align-items:baseline;gap:12px;flex-wrap:wrap;margin-bottom:8px">
      <div style="${cap}">${esc(g.titre)}</div>
      ${g.periode ? `<div style="font-size:10.5px;color:var(--color-text-muted)">${esc(g.periode)}</div>` : ''}
    </div>`;
  if (g.attente && !g.lignes.length) {
    return `<div class="rg-carte">${tete}<div style="display:flex;align-items:center;font-size:12px;color:var(--color-text-muted);padding:18px 2px">${g.enCours ? '<i class="rj-ring"></i>' : ''}${esc(g.attente)}</div></div>`;
  }
  const rang = (l, fort) => `<tr>
      <td style="padding:5px 7px;${fort ? 'border-top:1px solid var(--color-border-tertiary)' : ''}">${esc(l.nom)}</td>
      <td style="padding:5px 7px;text-align:right;${num}${fort ? ';border-top:1px solid var(--color-border-tertiary)' : ''}">${esc(l.ca)}</td>
      <td style="padding:5px 7px;text-align:right;${num}${fort ? ';border-top:1px solid var(--color-border-tertiary)' : ''}">${esc(l.achats)}</td>
      <td style="padding:5px 7px;text-align:right;${num}${fort ? ';border-top:1px solid var(--color-border-tertiary)' : ''}">${esc(l.coef)}</td>
      <td style="padding:5px 7px;font-size:10.5px;color:var(--color-text-muted)${fort ? ';border-top:1px solid var(--color-border-tertiary)' : ''}">${esc(l.sur || '')}</td>
    </tr>`;
  return `<div class="rg-carte">
      ${tete}
      <table style="width:100%;border-collapse:collapse;font-size:12px">
        <tr>
          <th style="text-align:left;padding:0 7px 6px;${cap}">Magasin</th>
          <th style="text-align:right;padding:0 7px 6px;${cap}">CA net boulangerie-pâtisserie</th>
          <th style="text-align:right;padding:0 7px 6px;${cap}">Achats au producteur</th>
          <th style="text-align:right;padding:0 7px 6px;${cap}">Coefficient</th>
          <th style="padding:0 7px 6px"></th>
        </tr>
        ${g.lignes.map(l => rang(l, false)).join('')}
        ${g.reseau ? rang(g.reseau, true) : ''}
      </table>
      ${g.attente ? `<div style="display:flex;align-items:center;font-size:10.5px;color:var(--color-text-muted);margin-top:6px">${g.enCours ? '<i class="rj-ring"></i>' : ''}${esc(g.attente)}</div>` : ''}
      ${g.note ? `<div style="font-size:10.5px;color:var(--color-text-muted);margin-top:6px;line-height:1.5;text-wrap:pretty">${esc(g.note)}</div>` : ''}
    </div>`;
}
