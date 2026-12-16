/* Paramètres › Mails et automatisations › l'export des ventes du jour (16/12/2026, demande d'un franchisé, maquette
 * panel/docs/maquettes/export-ventes-jour) : l'onglet et ses fonctions en chapitres :
 *   onglet    param-export             chaque matin, la journée de la veille en Excel, aux adresses de « À qui » ; le
 *                                      fichier et ses huit onglets ; l'aperçu de l'e-mail ; ce qui est parti
 *   fonction  param-export-adresse     « À qui » : qui, l'adresse, « Ajouter » (enregistré tout de suite)
 *   fonction  param-export-allumer     l'interrupteur de la liste des envois (tout de suite)
 *   fonction  param-export-reglage     l'heure (05:00 à 08:00) et le fichier (Excel, ou Excel + CSV des lignes), puis
 *                                      « Enregistrer »
 *   fonction  param-export-telecharger un jour passé, « Télécharger ce jour »
 *   fonction  param-export-essai       « Envoyer un essai » : à la boîte du magasin
 * Données fictives : mocks/24_parametres.js (l'export éteint, une adresse « Moi » ; hier, mercredi 18 novembre, 304
 * tickets) ; la boîte ouverte avant de filmer (70_boite.js). Chaque phrase vient de
 * panel/public/dashboard/automatisations.js (sectionExport, exEcrire, exTelecharger, exEssai) ou de
 * panel/src/export_ventes.php (evjValider, evjEssai). */
const { Film } = require('../film');
const P = require('./parametres');

const SOURCES = P.SOURCES.concat(['panel/src/export_ventes.php']);

module.exports = async function () {
  const f = await Film.ouvrir('24-05-export', { vue: 'mails', serie: 'Paramètres', parent: 'mails-automatisations', sources: SOURCES,
    avant: async p => { await P.marge(p); await P.depart()(p); } });
  const sec = '.au-g2.ex';
  const quand = sec + ' > .au-col:first-child > .db-card:nth-child(1)';
  const qui = '#au-export-qui';
  const fichier = sec + ' > .au-col:first-child > .db-card:nth-child(3)';
  const apercu = sec + ' > .au-col:nth-child(2) > .db-card:nth-child(1)';
  const parti = sec + ' > .au-col:nth-child(2) > .db-card:nth-child(2)';
  const actions = sec + ' .au-actions';
  const ligne = '.au-liste tr:has-text("Export des ventes du jour")';

  /* L'onglet */
  await f.onglet({
    id: 'param-export', titre: 'L’export des ventes du jour',
    resume: 'Chaque matin, la journée de la veille part de la boîte du magasin, en Excel, aux adresses que vous mettez : tickets, articles, vendeuses, heures, produits, clients, mouvements de caisse, en euros.',
    accroche: 'Vos ventes d’hier, chaque matin',
    programme: ['Ajouter une adresse', 'Allumer l’export', 'Choisir l’heure et le fichier', 'Télécharger un jour', 'Envoyer un essai'],
  });
  await f.montrer(ligne, 'Export des ventes du jour');
  await f.dire('Dans la liste des envois : l’<b>export des ventes du jour</b>, pour vous. Il est éteint.', 4600);
  await f.montrer(quand, 'Quand');
  await f.dire('Chaque matin, à l’heure choisie, la <b>journée de la veille</b> : tous ses tickets et ses corrections sont passés.', 5600);
  await f.dire('Un jour sans vente, magasin fermé : rien ne part.', 3200);
  await f.montrer(fichier, 'Le fichier');
  await f.dire('Le fichier : un <b>Excel</b>, un onglet par vue, les montants en euros, prêts à trier et à additionner.', 5400);
  await f.dire('Les clients : leur nom et leur numéro, jamais leur e-mail ni leur téléphone.', 4000);
  await f.montrer(apercu, 'Aperçu');
  await f.dire('L’<b>aperçu</b> : l’e-mail de ce matin, avec les ventes d’hier, face au même jour de la semaine d’avant.', 5400);
  await f.montrer(apercu + ' .ex-z', 'Le rapport de caisse');
  await f.dire('Il dit si les tickets tombent sur le <b>rapport de caisse</b> du jour, ou l’écart.', 4200);
  await f.montrer(parti, 'Ce qui est parti');
  await f.dire('<b>Ce qui est parti</b> : les 30 derniers envois. Un jour ne part jamais deux fois.', 4400);
  await f.cacher(300); await f.taire(200);

  /* Ajouter une adresse */
  await f.fonction({ id: 'param-export-adresse', titre: 'Ajouter une adresse à l’export',
    resume: '« À qui » : qui (Moi, Mon associé…), l’adresse e-mail, puis « Ajouter » : c’est enregistré tout de suite. Dix adresses au plus ; « Retirer » au bout d’une ligne.',
    points: ['« À qui » : qui', 'L’adresse e-mail', '« Ajouter »'] });
  await f.montrer(qui, 'À qui');
  await f.dire('L’export part depuis la boîte du magasin. Votre associé le recevra aussi.', 3800);
  await f.cacher(150); await f.taire(150);
  await f.cliquer('[data-ex-d="nom"]', { apres: 200 });
  await f.taper('Mon associé', 70);
  await f.cliquer('[data-ex-d="adresse"]', { apres: 200 });
  await f.taper('associe.demo@exemple.be', 50);
  await f.cliquer('[data-ex="ajouter"]', { apres: 1300 });
  await f.montrer('.au-flash', 'Ajoutée');
  await f.dire('<b>Adresse ajoutée</b>.', 2200);
  await f.montrer(qui, 'À qui');
  await f.dire('Deux adresses ; un seul e-mail part, à toutes les deux.', 3600);
  await f.cacher(300); await f.taire(200);

  /* Allumer */
  await f.fonction({ id: 'param-export-allumer', titre: 'Allumer l’export des ventes',
    resume: 'L’interrupteur de la ligne « Export des ventes du jour », dans la liste des envois : c’est enregistré tout de suite. Il faut au moins une adresse.',
    points: ['La liste des envois', 'L’interrupteur de « Export des ventes du jour »'] });
  await f.montrer(ligne, 'Éteint');
  await f.dire('L’interrupteur, au bout de la ligne.', 2600);
  await f.cacher(150); await f.taire(150);
  await f.cliquer(ligne + ' label.bx-bascule', { apres: 1300 });
  await f.montrer('.au-flash', 'Allumé');
  await f.dire('« <b>Export allumé</b> : il part chaque matin à 06:00, la journée de la veille ».', 4400);
  await f.montrer(ligne, 'Allumé');
  await f.dire('La ligne le dit : <b>vous (2 adresses)</b>, chaque matin à 6 h.', 3600);
  await f.cacher(300); await f.taire(200);

  /* L'heure et le fichier */
  await f.fonction({ id: 'param-export-reglage', titre: 'Choisir l’heure et le fichier',
    resume: 'L’heure, entre 05:00 et 08:00, et le fichier : Excel, ou Excel et le CSV des lignes (pour un autre logiciel). Puis « Enregistrer ».',
    points: ['« Quand » : l’heure', '« Le fichier » : Excel, ou Excel + CSV des lignes', '« Enregistrer »'] });
  await f.montrer(quand, 'Quand');
  await f.dire('L’heure : entre 5 h et 8 h. Ici, <b>7 h</b>.', 3000);
  await f.cacher(150);
  await P.choisir(f, sec + ' [data-ex-heure]', '07:00', 900);
  await f.taire(150);
  await f.montrer(fichier, 'Le fichier');
  await f.dire('Le CSV des lignes en plus : pour importer dans un autre logiciel.', 3600);
  await f.cacher(150); await f.taire(150);
  await f.cliquer('[data-ex-format="xlsx_csv"]', { apres: 900 });
  await f.montrer(actions, 'Enregistrer');
  await f.dire('« Modifié · à enregistrer » : « <b>Enregistrer</b> ».', 3200);
  await f.cacher(150); await f.taire(150);
  await f.cliquer('[data-ex="enregistrer"]', { apres: 1300 });
  await f.montrer('.au-flash', 'Enregistré');
  await f.dire('<b>Enregistré</b>.', 2000);
  await f.montrer(ligne, 'À 7 h');
  await f.dire('Chaque matin à <b>7 h</b> : l’Excel et le CSV.', 3200);
  await f.cacher(300); await f.taire(200);

  /* Télécharger un jour */
  await f.fonction({ id: 'param-export-telecharger', titre: 'Télécharger le fichier d’un jour',
    resume: 'Un jour passé (jj/mm/aaaa, dans l’année écoulée), puis « Télécharger ce jour » : le même fichier que celui du matin, lu dans TF Buddy à la demande.',
    points: ['Le jour, sous « Le fichier »', '« Télécharger ce jour »'] });
  await f.montrer(actions + ' .ex-dl', 'Un jour passé');
  await f.dire('Le même fichier, pour <b>n’importe quel jour passé</b> : ici, hier.', 3800);
  await f.cacher(150); await f.taire(150);
  await f.cliquer('[data-ex="telecharger"]', { apres: 1600 });
  await f.montrer('.au-flash', 'Téléchargé');
  await f.dire('Les tickets et leurs articles se lisent dans TF Buddy, puis le fichier se télécharge : l’Excel, et le CSV.', 5200);
  await f.cacher(300); await f.taire(200);

  /* L'essai */
  await f.fonction({ id: 'param-export-essai', titre: 'Envoyer un essai de l’export',
    resume: '« Envoyer un essai » : l’e-mail du jour choisi part à la boîte du magasin, avec son fichier, marqué « Essai ». Rien n’est noté dans « Ce qui est parti ».',
    points: ['Le jour', '« Envoyer un essai »'] });
  await f.montrer(actions, 'Envoyer un essai');
  await f.dire('Pour voir l’e-mail tel qu’il arrive : un <b>essai</b>.', 3200);
  await f.cacher(150); await f.taire(150);
  await f.cliquer('[data-ex="essai"]', { apres: 1500 });
  await f.montrer('.au-flash', 'L’essai');
  await f.dire('Il part à la <b>boîte du magasin</b>, avec le fichier.', 3400);
  await f.cacher(300); await f.taire(200);

  return f.fin();
};

if (require.main === module) { module.exports().catch(e => { console.error(e); process.exit(1); }); }
