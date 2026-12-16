/*
 * Le portail Ouvertures (16/12/2026, Sam : « un portail à part pour ne pas mélanger la formation pré-ouverture et la
 * formation SOP, manuel opératoire »). Deux moteurs sous une adresse : la page du suivi (/ouvertures/, sf.js) et
 * l'application de Formation en mode « ouvertures » (/ouvertures/formation/). Leur menu est défini ICI, une seule fois,
 * et lu par les deux pages ; la règle qui dit à quel portail appartient un écran de Formation aussi.
 *
 * Une entrée du MENU : { libelle, sf: '<vue de sf.js>' } ou { libelle, fo: '<écran de Formation>', sous?, allume?, ico? }.
 * Test : node formation/bin/tests_portail_ouvertures.cjs
 */
(function (racine, fabrique) {
  const O = fabrique();
  if (typeof module === 'object' && module.exports) { module.exports = O; } else { racine.FormationOuvertures = O; }
})(typeof window !== 'undefined' ? window : this, function () {
  'use strict';

  const MENU = [
    { titre: 'Ouvertures', entrees: [
      { libelle: 'Dossiers en ouverture', sf: 'dossiers' },
      { libelle: 'Countdown et tâches', sf: 'taches' },
      { libelle: 'Agenda des ouvertures', sf: 'agenda' },
    ] },
    { titre: 'Formation du franchisé', entrees: [
      { libelle: 'Candidats en formation', sf: 'formation' },
      { libelle: 'Formations', fo: 'rfformations', ico: 'livre' },
      { libelle: 'Guide et démarches', fo: 'rfformations', sous: 'pre/demarches', allume: ['rfpre'], ico: 'mallette' },
      { libelle: 'Compétences', fo: 'rfcompetences', ico: 'competence' },
      { libelle: 'Guide formations et compétences', fo: 'rfform', ico: 'guide' },
      { libelle: 'Examens théoriques', sf: 'examens' },
      { libelle: 'Banque de questions', fo: 'rfexamens', ico: 'question' },
      { libelle: 'Formateurs', sf: 'formateurs' },
      { libelle: 'Renouvellements', sf: 'renouvellements' },
    ] },
    { titre: 'Après l’ouverture', entrees: [
      { libelle: 'Équipes des magasins', sf: 'equipes' },
    ] },
    // Le pied du rail, sans titre.
    { titre: '', entrees: [
      { libelle: 'Réglages de l’application', sf: 'reglages' },
    ] },
  ];

  // Les écrans de Formation qui appartiennent aux ouvertures, quelle que soit leur sous-adresse.
  const A_OUVERTURES = ['rfexamens', 'rfpre', 'rfform'];

  /**
   * Le portail d'un écran de l'application de Formation : `a` est la suite de l'adresse (#/ecran/a0/a1…), `courant` le
   * portail de la page. « Formations » sans phase reste où il est (chaque portail montre ses phases).
   */
  function portailDeRoute(ecran, a, courant) {
    const a0 = (a && a[0]) || '';
    if (A_OUVERTURES.includes(ecran)) return 'ouvertures';
    if (ecran === 'rfcompetences') return a0 === 'produit' ? 'formation' : 'ouvertures';
    if (ecran === 'rfformations') return a0 === 'pre' || a0 === 'ouv' ? 'ouvertures' : a0 === 'con' ? 'formation' : courant;
    return 'formation';
  }

  /** Les phases de l'écran « Formations » montrées dans un portail. */
  function phasesDe(portail) { return portail === 'ouvertures' ? ['pre', 'ouv'] : ['con']; }

  /** La page est-elle servie sous /ouvertures/ ? */
  function estOuvertures(chemin) { return /(^|\/)ouvertures\//.test(String(chemin || '')); }

  return { MENU, portailDeRoute, phasesDe, estOuvertures };
});
