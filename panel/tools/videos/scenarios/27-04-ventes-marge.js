/* Les chiffres › Rapports › Ventes et marge (18/12/2026, maquette panel/docs/maquettes/rapport-ventes-excel) : l'onglet et ses
 * fonctions en chapitres :
 *   onglet    rapports-marge           la période, les chiffres, le tableau par groupe et catégorie
 *   fonction  rapports-marge-choisir   les trois listes à cocher : secteurs, catégories, produits ; « Tout effacer »
 *   fonction  rapports-marge-jour      « Jour par jour » (62 jours au plus), « Prix et marge »
 *   fonction  rapports-marge-a4        « A4 en grand » : un jour par page, pour l'atelier ; les jetés
 *   fonction  rapports-marge-excel     « Excel » (et CSV, PDF) : une ligne par produit et par jour, « Total par jour »
 * Données fictives : mocks/27_rapports.js (donnees/ : le banc des rapports, au nom du Magasin démo). Chaque phrase vient de
 * panel/public/dashboard/rapports.js (carteChoix, casesDd, pageMarge) ou de panel/src/rapport_ventes_fichiers.php. */
const { Film } = require('../film');

const SOURCES = ['panel/public/dashboard/rapports.js', 'panel/public/dashboard/rapports.css', 'panel/src/rapports_tfb.php', 'panel/src/rapport_ventes_fichiers.php'];
const BOULANGERIE = 'Boulangerie & Pâtisserie';

/** L'Excel « jour par jour » sans prix, tel qu'il s'ouvre : les premières lignes du vendredi 13 (données de la vidéo). */
function excel() {
  const L = [['Pains de tradition', 'Baguette tradition', 40, 7], ['Pains de tradition', 'Pain aux céréales', 12, ''], ['Pains de tradition', 'Pain gris', 15, 1],
    ['Pains spéciaux', 'Pain au levain', 9, ''], ['Pur beurre', 'Croissant', 52, 4], ['Pur beurre', 'Pain au chocolat', 39, 3], ['Pur beurre', 'Pain aux raisins', 14, 1],
    ['Garnies', 'Couque suisse', 14, 2], ['Individuelles', 'Éclair au café', 11, 3]];
  const td = 'padding:7px 12px;border-bottom:1px solid #e6e2da;font-size:19px', th = td + ';background:#f6f1e7;font-weight:700;border-bottom:2px solid #8D1D2C';
  const lignes = L.map(([c, p, v, j]) => `<tr><td style="${td}">13/11/2026</td><td style="${td}">vendredi</td><td style="${td}">${BOULANGERIE.replace('&', '&amp;')}</td><td style="${td}">${c}</td><td style="${td}">${p}</td><td style="${td};text-align:right">${v}</td><td style="${td};text-align:right">${j}</td></tr>`).join('');
  return '<div class="fd fd--papier"><div class="fd-tete"><img src="/assets/img/logo.png" alt="L’Atelier by"><div class="k">Dashboard magasin<br>Rapports › Ventes et marge</div></div>'
    + '<div class="fd-corps" style="display:block;padding-top:10px"><p class="kick">Le fichier Excel</p>'
    + '<div style="border:1px solid #d8d2c6;background:#fff;margin-top:14px;font-family:Gotham,Arial,sans-serif">'
    + '<div style="background:#1f6e43;color:#fff;padding:8px 14px;font-size:17px">Ventes-Magasin-demo-2026-11-13-2026-11-19-jour-par-jour.xlsx</div>'
    + '<table style="border-collapse:collapse;width:100%"><thead><tr>' + ['Date', 'Jour', 'Secteur', 'Catégorie', 'Produit', 'Vendus', 'Jetés'].map((h, i) => `<th style="${th}${i > 4 ? ';text-align:right' : ';text-align:left'}">${h} ▾</th>`).join('') + '</tr></thead><tbody>' + lignes
    + `<tr><td colspan="7" style="${td};text-align:center;color:#8a847a;font-style:italic">… les autres produits, puis les autres jours …</td></tr></tbody></table>`
    + '<div style="display:flex;gap:4px;padding:6px 14px;background:#f2f2f2;font-size:16px"><span style="padding:4px 12px;background:#fff;color:#1f6e43;border-bottom:2px solid #1f6e43">Jour par jour</span><span style="padding:4px 12px;color:#555">Total par jour</span></div></div></div>'
    + '<div class="fd-pied"><span>Les chiffres et les noms sont fictifs</span><span class="p">Excel</span></div></div>';
}

module.exports = async function () {
  const f = await Film.ouvrir('27-04-ventes-marge', { vue: 'rapports', query: { rp: 'marge' }, serie: 'Rapports', parent: 'rapports', sources: SOURCES });
  const carte = '.rpt-choix';
  const dd = k => `[data-act="dd"][data-v="${k}"]`;

  /* L'onglet */
  await f.onglet({
    id: 'rapports-marge', titre: 'Ventes et marge',
    resume: 'Ce qui s’est vendu entre deux dates, groupe par groupe et catégorie par catégorie : les pièces, le CA hors TVA, le coût et la marge. Des listes à cocher pour ne garder que vos secteurs, catégories ou produits, et quatre fichiers : PDF, A4 en grand, CSV, Excel.',
    accroche: 'Ce qui s’est vendu, à votre façon',
    programme: ['Choisir secteurs, catégories, produits', 'Jour par jour, avec ou sans prix', 'L’A4 en grand pour l’atelier', 'L’Excel'],
  });
  await f.cliquer('[data-act="racc"][data-du="2026-11-13"]', { apres: 1200 });
  await f.montrer('.cai-outils', 'La période');
  await f.dire('La période : un raccourci, ou deux dates. Ici, <b>les 7 derniers jours</b>.', 4200);
  await f.montrer('.rpt-kpis', 'Les chiffres');
  await f.dire('Le CA hors TVA, le coût matière, la <b>marge</b> ; et le CA des produits dont TF Buddy ne connaît pas le coût.', 5600);
  await f.montrer('.rpt-marge', 'Par groupe et catégorie');
  await f.dire('Puis chaque groupe et ses catégories : les pièces, le CA, le coût, la marge.', 4200);
  await f.cacher(300); await f.taire(200);

  /* Choisir */
  await f.fonction({ id: 'rapports-marge-choisir', titre: 'Choisir secteurs, catégories et produits',
    resume: 'Trois listes à cocher : Secteurs, Catégories, Produits. L’écran se recompte tout de suite, et les quatre fichiers suivent les mêmes choix. « Chercher… » dans une liste, « Tout cocher », « Tout effacer ».',
    points: ['« Secteurs », « Catégories » ou « Produits »', 'Cocher, ou chercher', '« Tout effacer » pour tout revoir'] });
  await f.montrer(carte + ' .rpt-l:first-child', 'Choisir');
  await f.dire('Trois listes : les <b>secteurs</b>, les <b>catégories</b>, les <b>produits</b>.', 3800);
  await f.cacher(150); await f.taire(150);
  await f.cliquer(dd('s'), { apres: 900 });
  await f.montrer('.rpt-pop', 'Secteurs');
  await f.dire('Un produit sans secteur dans TF Buddy est rangé dans « Sans secteur ».', 3800);
  await f.cacher(150); await f.taire(150);
  await f.cliquer(`[data-ch="s"][value="${BOULANGERIE}"]`, { apres: 1100 });
  await f.cliquer('.rpt-kpis', { apres: 900 });
  await f.montrer(carte, 'Boulangerie & Pâtisserie');
  await f.dire('Le secteur choisi : l’écran se <b>recompte</b> aussitôt, sans rien relire.', 4200);
  await f.montrer('.rpt-marge', 'Le tableau suit');
  await f.dire('Le tableau ne garde que la boulangerie et la pâtisserie.', 3400);
  await f.cacher(150); await f.taire(150);
  await f.cliquer(dd('p'), { apres: 800 });
  await f.taper('pain', 90);
  await f.pause(500);
  await f.montrer('.rpt-pop', 'Chercher');
  await f.dire('Dans une liste, on <b>cherche</b> : « Cocher les trouvés » les prend tous d’un coup.', 4600);
  await f.cacher(150); await f.taire(150);
  await f.p.keyboard.press('Escape'); await f.pause(700);
  await f.cacher(300); await f.taire(200);

  /* Jour par jour */
  await f.fonction({ id: 'rapports-marge-jour', titre: 'Jour par jour, avec ou sans prix',
    resume: '« Jour par jour » : dans les fichiers, chaque jour l’un sous l’autre au lieu de la somme de la période (62 jours au plus). « Prix et marge » décoché : ni CA, ni coût, ni marge, seulement les pièces.',
    points: ['« Jour par jour »', '« Prix et marge » : avec ou sans'] });
  await f.montrer(carte + ' .rpt-l:last-child', 'Le fichier');
  await f.dire('Deux cases pour les fichiers.', 2600);
  await f.cacher(150); await f.taire(150);
  await f.cliquer('[data-champ="m-jour"]', { apres: 900 });
  await f.montrer('.rpt-cb:first-of-type', 'Jour par jour');
  await f.dire('<b>Jour par jour</b> : chaque jour l’un sous l’autre, le détail des ventes. Jusqu’à <b>62 jours</b> ; au-delà, la case s’éteint et dit pourquoi.', 6400);
  await f.cacher(150); await f.taire(150);
  await f.cliquer('[data-champ="m-prix"]', { apres: 900 });
  await f.montrer(carte + ' .rpt-l:last-child', 'Sans prix');
  await f.dire('<b>Prix et marge</b> décoché : seulement les pièces. C’est la feuille de l’atelier.', 4400);
  await f.cacher(300); await f.taire(200);

  /* L'A4 */
  await f.fonction({ id: 'rapports-marge-a4', titre: 'L’A4 en grand, pour l’atelier',
    resume: '« A4 en grand » : le gabarit des documents, écrit plus grand, un jour par page en jour par jour. Les jetés du jour s’y ajoutent quand ils sont encodés ; un jour sans perte encodée montre « — ».',
    points: ['Les choix et les cases', '« A4 en grand »', 'Imprimer'] });
  await f.cliquer('[data-act="fichier"][data-type="marge-a4"]', { apres: 1800 });
  await f.montrer('.doc-modale', 'A4 en grand');
  await f.dire('Un <b>jour par page</b>, le logo en tête, écrit en grand : à afficher à l’atelier.', 4600);
  await f.dire('La colonne <b>Jetés</b> : les pertes du jour, si elles sont encodées dans TF Buddy.', 4400);
  await f.cacher(150); await f.taire(150);
  await f.p.evaluate(() => { const fr = document.querySelector('.doc-cadre'); if (fr && fr.contentWindow) { fr.contentWindow.scrollTo({ top: fr.contentDocument.body.scrollHeight, behavior: 'smooth' }); } });
  await f.pause(1600);
  await f.montrer('.doc-modale', 'Jeudi 19 novembre');
  await f.dire('Aujourd’hui, rien n’est encore encodé : « <b>—</b> », jamais 0.', 4200);
  await f.cacher(150); await f.taire(150);
  await f.cliquer('.doc-modale [data-doc="fermer"]', { apres: 900 });
  await f.cacher(300); await f.taire(200);

  /* L'Excel */
  await f.fonction({ id: 'rapports-marge-excel', titre: 'L’Excel, le CSV et le PDF',
    resume: '« Excel » : une ligne par produit (et par jour en jour par jour), la date en vraie date, les colonnes Secteur, Groupe, Catégorie, Produit, Vendus, Jetés et, avec les prix, CA HT, coût et marge ; une feuille « Total par jour ». Le CSV, la même chose ; le PDF, la somme de la période.',
    points: ['« Excel »', 'Trier et filtrer dans Excel'] });
  await f.montrer('[data-act="fichier"][data-type="marge-xlsx"]', 'Excel');
  await f.dire('<b>Excel</b> : le fichier se télécharge, avec les mêmes choix.', 3600);
  await f.cacher(150); await f.taire(150);
  await f.cliquer('[data-act="fichier"][data-type="marge-xlsx"]', { apres: 1200 });
  await f.diapo(excel(), 7200);
  await f.montrer(carte + ' .rpt-l:last-child', 'Les fichiers');
  await f.dire('Le <b>CSV</b> donne les mêmes lignes ; le <b>PDF</b>, la somme de la période.', 4400);
  await f.cacher(300); await f.taire(200);

  return f.fin();
};

if (require.main === module) { module.exports().catch(e => { console.error(e); process.exit(1); }); }
