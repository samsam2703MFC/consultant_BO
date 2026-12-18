/* Le fil du Plan d'action (?vue=actions, 18/12/2026) : panel/public/dashboard/plan-fil.js, servi par
 * consultant/src/plan_fil.php. Mêmes données que la maquette consultant/docs/maquettes/plan-action-fil (Magasin démo,
 * consultant Marc, inventées). Les écritures répondent « ok » sans rien garder. Les tâches du bureau
 * (/dashboard/assistance/demandes) ne sont pas servies ici : le fil les lit à côté (capturer-code.cjs les sert). */
const D = require('./lib/demo');

const V11 = { id: 11, le: '2026-11-12', consultant: 'Marc', mode: 'sur_place' };
const FIL = {
  magasin: { id: D.SHOP, court: D.NOM }, lu: D.AUJ + ' 15:40', aujourdhui: D.AUJ, mois: 12, depuis: '2025-11-19', moisMax: 36,
  voit: { actions: true, rapports: true, prochaine: true, msp: true },
  prochaine: { id: 14, le: '2026-11-26', h: '10:00', duree: 60, type: 'Régulière', consultant: 'Marc', visio: 'https://meet.example.test/demo',
    photos: [{ ref: 'frigo', libelle: 'Le frigo boissons, thermomètre visible', recue: false }, { ref: 'buches', libelle: 'La vitrine des bûches', recue: false }],
    photosAvant: '2026-11-25', sujets: ['les bûches de Noël', 'le frigo boissons', 'les horaires de décembre'] },
  actions: [
    { id: 1, titre: 'Étiquettes de prix manquantes en vitrine sucrée', detail: null, priorite: 'P1', echeance: '2026-11-21', retard: 0, statut: 'attente', etat: 'encours',
      retour: null, le: '2026-11-19 14:12:00', par: null, photoLe: '2026-11-19 14:12:00', visite: V11, source: 'visite' },
    { id: 2, titre: 'Frigo boissons au-dessus de 7 °C', detail: null, priorite: 'P0', echeance: '2026-11-14', retard: 5, statut: 'reprendre', etat: 'afaire',
      retour: 'La photo ne montre pas le thermomètre.', le: '2026-11-14 17:05:00', par: 'Marc', photoLe: '2026-11-13 11:20:00', visite: V11, source: 'visite' },
    { id: 3, titre: 'Ranger la réserve sèche', detail: null, priorite: 'P2', echeance: '2026-11-10', retard: 0, statut: 'valide', etat: 'fait',
      retour: null, le: '2026-11-10 09:12:00', par: 'Marc', photoLe: '2026-11-09 16:40:00', visite: V11, source: 'visite' },
  ],
  visites: [
    { id: 11, le: '2026-11-12', heure: '09:30', mode: 'sur_place', type: 'Régulière', consultant: 'Marc', checklist: { ok: 42, total: 48 }, ancien: false,
      phrase: 'Une belle équipe, une vitrine qui donne envie. Deux points à reprendre avant la visio du 26 : le frigo boissons et les étiquettes de prix.',
      positif: 'La vitrine sucrée est pleine à 16 h, l’accueil est souriant, la réserve est rangée.', reco: 'Relever la température à 11 h et à 16 h, et la noter sur la feuille du frigo.',
      causes: ['Le thermostat n’est pas relevé'], diagnostic: 'Le frigo boissons monte au-dessus de 7 °C l’après-midi.', points: [],
      photos: [], evaluation: { moyenne: 4.1, axes: [{ nom: 'Accueil', note: 5 }, { nom: 'Vitrine', note: 4 }, { nom: 'Propreté', note: 4 }, { nom: 'Réserve', note: 5 }, { nom: 'Prix', note: 3 }, { nom: 'Froid', note: 3, com: 'Pas de relevé à 16 h.' }] },
      outils: null, qualite: { titre: 'Contrôle qualité', controles: [{ produit: 'Quiche lorraine', niveau: 'ok', niveauTxt: 'conforme' }, { produit: 'Bûche praliné', niveau: 'ok', niveauTxt: 'conforme' },
        { produit: 'Éclair café', niveau: 'mineur', niveauTxt: 'écart mineur', decision: 'à revoir', ecarts: [{ libelle: 'Glaçage', reponse: 'terne' }] }] },
      envoyeLe: '2026-11-12 18:20:00', luLe: '2026-11-13 08:05:00',
      actions: [
        { id: 2, titre: 'Frigo boissons au-dessus de 7 °C', priorite: 'P0', echeance: '2026-11-14', statut: 'reprendre', etat: 'afaire', majLe: '2026-11-14 17:05:00' },
        { id: 1, titre: 'Étiquettes de prix manquantes en vitrine sucrée', priorite: 'P1', echeance: '2026-11-21', statut: 'attente', etat: 'encours', majLe: '2026-11-19 14:12:00' },
        { id: 3, titre: 'Ranger la réserve sèche', priorite: 'P2', echeance: '2026-11-10', statut: 'valide', etat: 'fait', majLe: '2026-11-10 09:12:00' }] },
    { id: 12, le: '2026-11-05', heure: '15:00', mode: 'visio', type: 'Contrôle des prix', consultant: 'Marc', checklist: { ok: 18, total: 20 }, ancien: false,
      phrase: 'Les prix sont justes, deux étiquettes à refaire.', positif: '', reco: 'Refaire les deux étiquettes de la vitrine salée.', causes: [], diagnostic: '', points: [],
      photos: [], evaluation: null, outils: null, qualite: null, envoyeLe: '2026-11-05 16:10:00', luLe: '2026-11-06 07:50:00', actions: [] },
    { id: 10, le: '2026-10-15', heure: '10:00', mode: 'sur_place', type: 'Régulière', consultant: 'Marc', checklist: { ok: 45, total: 48 }, ancien: false,
      phrase: 'Une visite sans surprise.', positif: '', reco: 'Garder le rythme.', causes: [], diagnostic: '', points: [], photos: [], evaluation: null, outils: null, qualite: null,
      envoyeLe: '2026-10-15 17:00:00', luLe: '2026-10-16 09:00:00',
      actions: [{ id: 8, titre: 'Nettoyer le présentoir à pain', priorite: 'P1', echeance: '2026-10-22', statut: 'ferme', etat: 'fait', majLe: '2026-10-21 10:00:00' },
        { id: 9, titre: 'Afficher les horaires de la Toussaint', priorite: 'P2', echeance: '2026-10-28', statut: 'ferme', etat: 'fait', majLe: '2026-10-27 10:00:00' }] },
  ],
  msp: [{ passage: '2026-10-28', obtenu: 15.5, maximum: 20, rubriques: { Accueil: 16, Produits: 16, Propreté: 14, Caisse: 16 }, fichier: 'uploads/msp/demo.pdf' }],
  plusAncien: true,
};

module.exports = function (m, p, q) {
  if (!p.startsWith('/dashboard/plan-action/')) { return undefined; }
  if (m === 'GET' && p === '/dashboard/plan-action/fil') { return Object.assign({}, FIL, { mois: Math.min(36, +(q.get('mois') || 12)) }); }
  if (m === 'POST' && p === '/dashboard/plan-action/correction') { return { ok: true }; }
  if (m === 'POST' && p === '/dashboard/plan-action/photo-visio') { return { ok: true, photo: { id: 1 } }; }
  if (m === 'POST' && p === '/dashboard/plan-action/lu') { return { ok: true }; }
  return { __status: 404, json: { error: 'route inconnue' } };
};
