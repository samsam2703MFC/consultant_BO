/* Cockpit CEO — Franchisés Master › Le rôle du Master (04/12/2026, Sam : « rajouter une page ce qui qualifie un master »,
 * « quelles sont ses responsabilités », « ils reçoivent 5 000 à la formation », « encoder ça dans un 4e onglet avec les
 * variables x ans, xx de scoring… et avec un export en PDF »). Le texte est ici ; ses variables (ancienneté, CA de son
 * magasin, scoring et sa durée, prime par franchisé formé) se règlent dans la page, au serveur (`GET|PUT /masters/role`, consultant/src/masters.php).
 * Ce qu'il touche se lit dans les réglages de la rémunération. La prime de formation n'entre pas encore dans le calcul.
 *
 * Une phrase est une liste de morceaux : du texte, ou { v: 'ans' } — une variable du rôle (un champ à l'écran, le chiffre
 * dans le PDF). Le même contenu sert à l'écran (masters-tpl.js) et au PDF (rolePdf). */

const nf = n => Number(n).toLocaleString('fr-BE', { maximumFractionDigits: 2 }).replace(/[  ]/g, ' ');
const pct = n => nf(n) + ' %';

/** Les trois blocs de la page : ce qui le qualifie, ses responsabilités, ce qu'il touche. */
export function roleContenu(R){
  const sc = R.criteres ? 'note Google, objectif de CA, notes des tâches, visite de marque' : '';
  return [
    { titre: 'Ce qui qualifie un Master', items: [
      ['Être franchisé de la marque depuis au moins ', { v: 'ans' }, ' ans.'],
      ['Faire au moins ', { v: 'caMin', unite: ' €' }, ' de CA HT par an dans son magasin.'],
      ['Avoir un magasin au scoring d’au moins ', { v: 'scoring' }, ' / 100 en moyenne sur les ', { v: 'mois' }, ' derniers mois : il devient son magasin pilote.'],
      ['Une zone de codes postaux libre : aucun autre Master n’y est.'],
      ['Avoir le temps de suivre les magasins de sa zone et de former les nouveaux franchisés.'],
    ] },
    { titre: 'Ses responsabilités', items: [
      ['Former les nouveaux franchisés de sa zone, dans son magasin pilote : ', { v: 'primeFormation', unite: ' €' }, ' par franchisé formé.'],
      ['Faire progresser les magasins de son cheptel sur les quatre critères du scoring (' + sc + ').'],
      ['Tenir son magasin pilote comme l’exemple de la zone.'],
      ['Accompagner les magasins à ouvrir de sa zone jusqu’à leur ouverture.'],
      ['Faire remonter au siège ce qu’il voit sur le terrain.'],
    ] },
    { titre: 'Ce qu’il touche', pied: 'Les taux se règlent dans Rémunération › Réglages.', items: [
      ['Chaque mois : ' + pct(R.tauxMensuel) + ' du CA HT de chaque magasin de sa zone' + (R.mensuelSelonScoring ? ', multiplié par le score du mois.' : '.')],
      ['Chaque trimestre : ' + pct(R.tauxAnnuel) + ' du CA HT du trimestre, versé le mois suivant, magasin par magasin, si le scoring du trimestre atteint '
        + nf(R.seuilScoring) + ' / 100' + (R.seuilObjectif > 0 ? ' et l’objectif de CA ' + pct(R.seuilObjectif) : '') + '.'],
      ['La formation : ', { v: 'primeFormation', unite: ' €' }, ' par nouveau franchisé formé.'],
      // Les actions fantômes ne sont plus écrites ici (Sam, 04/12/2026 : « on retire » ; l'écran Rémunération les garde).
      ['Un magasin de son cheptel sous ', { v: 'repriseSeuil' }, ' / 100 de scoring pendant ', { v: 'repriseMois' },
        ' mois de suite revient à la marque : son 1 % et son bonus reviennent à la marque jusqu’au mois où son scoring remonte à ', { v: 'retourSeuil' }, ' / 100.'],
    ] },
  ];
}

const esc = s => String(s == null ? '' : s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);

/** Le document à imprimer (« Enregistrer en PDF ») : une page A4, les variables en chiffres. */
export function rolePdf(role, R){
  const w = window.open('', '_blank');
  if (!w) { return false; }
  const morceau = p => typeof p === 'string' ? esc(p) : `<b>${esc(nf(role[p.v]) + (p.unite || ''))}</b>`;
  const blocs = roleContenu(R).map(b => `<section><h2>${esc(b.titre)}</h2><ol>${b.items.map(i => `<li>${i.map(morceau).join('')}</li>`).join('')}</ol></section>`).join('');
  w.document.write(`<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Le rôle du Franchisé Master</title>
    <style>@page{size:A4;margin:16mm}body{font:12.5px/1.55 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2420;margin:0}
    header{border-bottom:2px solid #8D1D2C;padding-bottom:8px;margin-bottom:14px}header small{color:#7a6f68;letter-spacing:.06em;text-transform:uppercase;font-size:10px}
    h1{font-size:22px;margin:2px 0 0;color:#8D1D2C;font-weight:600}h2{font-size:14px;margin:16px 0 6px}ol{margin:0;padding-left:20px}li{margin:3px 0}
    b{color:#8D1D2C}footer{margin-top:22px;color:#7a6f68;font-size:10.5px;border-top:1px solid #e6dfd8;padding-top:6px}</style></head>
    <body><header><small>L’Atelier By · Franchisés Master</small><h1>Le rôle du Franchisé Master</h1></header>${blocs}
    <footer>Édité le ${esc(new Date().toLocaleDateString('fr-BE'))}</footer>
    <script>window.addEventListener('load',()=>setTimeout(()=>window.print(),300));<\/script></body></html>`);
  w.document.close();
  return true;
}
