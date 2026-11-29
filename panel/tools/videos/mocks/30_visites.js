/* Le plan d'action du franchisé (?vue=actions, rebranché le 29/11/2026) : le module des visites
 * (consultant/public/assets/js/visites.js), servi par consultant/src/visites.php. Actions et consultant inventés. */
const D = require('./lib/demo');
module.exports = function (m, p) {
  if (m !== 'GET') { return undefined; }
  if (p === '/visites/campagnes') { return { campagnes: [] }; }
  if (p !== '/visites/app') { return undefined; }
  return { role: 'franchise', id: null, shop: D.SHOP, maintenant: D.AUJ + ' 15:40',
    boutiques: [{ id: D.SHOP, court: D.NOM, nom: D.NOM, feu: 'orange' }], consultants: [], visites: [], points: [], photos: [],
    plans: [
      { id: 2, shop: D.SHOP, statut: 'reprendre', priorite: 'P0', titre: 'Frigo boissons au-dessus de 7 °C', assigne: 'franchise', cree_par: 'Marc (consultant)', cree_le: '2026-11-12', echeance: '2026-11-14', retard: 5, retour: 'La photo ne montre pas le thermomètre.' },
      { id: 1, shop: D.SHOP, statut: 'ouvert', priorite: 'P1', titre: 'Étiquettes de prix manquantes en vitrine sucrée', assigne: 'franchise', cree_par: 'Marc (consultant)', cree_le: '2026-11-12', echeance: '2026-11-21', retard: 0, detail: '3 produits sans prix' },
      { id: 3, shop: D.SHOP, statut: 'ferme', priorite: 'P2', titre: 'Ranger la réserve sèche', assigne: 'equipe', cree_par: 'Marc (consultant)', cree_le: '2026-11-05', echeance: '2026-11-10', retard: 0 }],
    msp: [], equipe: [], checklist: [], photosQuestions: [], charte: [], types: [], cadre: {}, delaisPoints: { P0: 2, P1: 7, P2: 14 },
    causes: [], causesDiag: [], seuils: {}, reperesNiveaux: [], langues: {} };
};
