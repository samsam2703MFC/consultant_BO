/*
 * Le portail Ouvertures (16/12/2026, Sam : « un portail à part pour ne pas mélanger la formation pré-ouverture et la
 * formation SOP, manuel opératoire »). Deux moteurs sous une adresse : la page du suivi (/ouvertures/, sf.js) et
 * l'application de Formation en mode « ouvertures » (/ouvertures/formation/). Leur menu est défini ICI, une seule fois,
 * et lu par les deux pages ; la règle qui dit à quel portail appartient un écran de Formation aussi.
 *
 * Une entrée du MENU : { libelle, ico, sf: '<vue de sf.js>', allume? } ou { libelle, ico, fo: '<écran de Formation>', sous?,
 * allume? } (allume : les autres écrans où l'entrée reste allumée, comptés sous elle). rail(vers) en tire le rail commun.
 * Test : node formation/bin/tests_portail_ouvertures.cjs
 */
(function (racine, fabrique) {
  const O = fabrique();
  if (typeof module === 'object' && module.exports) { module.exports = O; } else { racine.FormationOuvertures = O; }
})(typeof window !== 'undefined' ? window : this, function () {
  'use strict';

  // Le rail commun (17/12/2026, annexe « Ouvertures » de docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md ;
  // maquette docs/maquettes/rail-unifie/apres.html?p=ouvertures) : les Examens sortent de la Formation du franchisé, les
  // réglages vont dans « Administration ». `ico` = un tracé de rail.js (Rail.ICO), celui de la maquette.
  const MENU = [
    { titre: 'Ouvertures', entrees: [
      // L'écran d'un dossier et le réglage de son application relèvent de « Dossiers en ouverture » (ECRANS de sf.js).
      { libelle: 'Dossiers en ouverture', sf: 'dossiers', ico: 'dossier', allume: ['dossier', 'application'] },
      { libelle: 'Countdown et tâches', sf: 'taches', ico: 'horloge' },
      { libelle: 'Agenda des ouvertures', sf: 'agenda', ico: 'cal' },
    ] },
    { titre: 'Formation du franchisé', entrees: [
      { libelle: 'Candidats en formation', sf: 'formation', ico: 'cap' },
      { libelle: 'Formations', fo: 'rfformations', ico: 'livre' },
      { libelle: 'Guide et démarches', fo: 'rfformations', sous: 'pre/demarches', allume: ['rfpre'], ico: 'form' },
      { libelle: 'Compétences', fo: 'rfcompetences', ico: 'coche' },
      { libelle: 'Guide formations et compétences', fo: 'rfform', ico: 'livre' },
    ] },
    { titre: 'Examens', entrees: [
      { libelle: 'Examens théoriques', sf: 'examens', ico: 'controle' },
      { libelle: 'Banque de questions', fo: 'rfexamens', ico: 'question' },
      { libelle: 'Formateurs', sf: 'formateurs', ico: 'crm' },
      { libelle: 'Renouvellements', sf: 'renouvellements', ico: 'boucle' },
    ] },
    { titre: 'Après l’ouverture', entrees: [
      { libelle: 'Équipes des magasins', sf: 'equipes', ico: 'groupe' },
    ] },
    { titre: 'Administration', entrees: [
      { libelle: 'Réglages de l’application', sf: 'reglages', ico: 'reglages' },
    ] },
  ];

  /**
   * La clé d'une entrée (l'écran compté, « Usage des portails », et l'id de l'entrée du rail) : la vue du suivi ; sinon
   * l'écran de Formation, suivi de « _ » et de la première partie de sa sous-adresse (rfformations_pre).
   */
  function cle(e) { return e.sf || e.fo + (e.sous ? '_' + e.sous.split('/')[0] : ''); }

  /**
   * Les groupes du rail commun (rail.js, Rail.html et Rail.declarer), pour l'une ou l'autre face : `vers.sf` précède une
   * vue du suivi (« # » sur /ouvertures/, « ../# » depuis l'application), `vers.fo` un écran de Formation
   * (« formation/#/ », « #/ »). Les deux faces déclarent ainsi le même rail. Une entrée : {id, label, ico, href,
   * ecrans?} ; en plus, `vue` (une vue du suivi) ou `ecran` et `sous` (un écran de Formation : FormationPortail.cle).
   */
  function rail(vers) {
    return MENU.map(g => ({ titre: g.titre, items: g.entrees.map(e => {
      const it = { id: cle(e), label: e.libelle, ico: e.ico };
      if (e.sf) { it.vue = e.sf; it.href = vers.sf + e.sf; } else {
        it.ecran = e.fo;
        if (e.sous) { it.sous = e.sous; }
        it.href = vers.fo + e.fo + (e.sous ? '/' + e.sous : '');
      }
      if (e.allume && e.allume.length) { it.ecrans = e.allume.slice(); }
      return it;
    }) }));
  }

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

  return { MENU, cle, rail, portailDeRoute, phasesDe, estOuvertures };
});
