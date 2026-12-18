/* Vidéo 27 — « Les rapports du magasin » (la page Rapports, ?vue=rapports) : où elle est, ses onglets. Environ 45 s.
 * La page s'ouvre sur Ventes et marge (rp=marge), dont la vidéo de l'onglet suit (27-04-ventes-marge).
 * Données fictives : mocks/27_rapports.js. Chaque onglet est nommé comme dans panel/public/dashboard/rapports.js (ONGLETS). */
const { Film } = require('../film');

module.exports = async function () {
  const f = await Film.ouvrir('27-rapports', { vue: 'rapports', query: { rp: 'marge' }, serie: 'Mode d’emploi', titreSerie: 'Les rapports du magasin', duree: 'env. 45 s' });
  await f.couverture({
    kicker: 'Mode d’emploi · Les chiffres', titre: 'Les rapports<br>du magasin', accroche: 'Les rapports de TF Buddy, au dashboard',
    programme: ['Où les trouver', 'Les onglets', 'Ventes et marge'],
  });
  await f.montrer('#db-rail .sidebar__item[data-vue=rapports]', 'Rapports');
  await f.dire('<b>Rapports</b>, dans Les chiffres, sous Année.', 3400);
  await f.montrer('.cai-tabs', 'Les onglets');
  await f.dire('<b>Jour</b> et <b>Mois</b> : le rapport de caisse et ses corrections, en PDF et en CSV.', 4600);
  await f.dire('<b>Période</b> : le flux de caisse entre deux dates. <b>Efficacité</b> et <b>Réseau</b> : votre magasin mois par mois, face au réseau.', 6200);
  await f.dire('<b>Objectifs</b> : chaque mesure du mois, ce que vous avez fait et les seuils.', 4400);
  await f.montrer('.cai-tabs [data-v="marge"]', 'Ventes et marge');
  await f.dire('<b>Ventes et marge</b> : ce qui s’est vendu, produit par produit, et votre marge. Une vidéo lui est consacrée.', 5400);
  await f.cacher(200);
  return f.fin({ titre: 'Les rapports', retenir: ['Les chiffres › Rapports', 'Un onglet par rapport', 'Les fichiers en haut de chaque onglet'] });
};

if (require.main === module) { module.exports().catch(e => { console.error(e); process.exit(1); }); }
