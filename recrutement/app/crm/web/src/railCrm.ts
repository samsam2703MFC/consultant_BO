/**
 * Le rail du Recrutement (17/12/2026, rail commun des portails — consultant_BO : spec
 * docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md, annexe « Recrutement » ; dessin et contenu :
 * docs/maquettes/rail-unifie/apres.html). Données seules, sans React : le rail est rendu par Rail.tsx (copie identique de
 * celui du Marketing), ce fichier dit ce qu'il porte et quel écran allume quelle entrée. Testé par
 * tests/railCrm.test.ts (node --test --experimental-strip-types tests/*.test.ts).
 *
 * Une entrée = un écran du CRM (la vue d'App.tsx), son id est la clé comptée au registre du cockpit
 * (`recrutement-<id>`). « Agences » porte trois onglets (agences, retours, biens) : l'un d'eux ouvert l'allume, et
 * l'écran « Usage des portails » les range sous elle. Les compteurs sont ceux d'aujourd'hui, en chiffres.
 */
import type { RailGroupe } from './Rail'

/** Les onglets de l'entrée « Agences » : les anciens écrans Agences, Retours agences et Biens proposés. */
export const ECRANS_AGENCES = ['agences', 'retours', 'biens']

/** Leur libellé dans la barre d'onglets. */
export const ONGLETS_AGENCES: { id: string; label: string }[] = [
  { id: 'agences', label: 'Agences' },
  { id: 'retours', label: 'Retours' },
  { id: 'biens', label: 'Biens proposés' },
]

/**
 * L'écran affiché, tel qu'on le compte et tel qu'il allume le rail : la vue, sauf « Nouveaux » et « Questionnaires »,
 * deux périmètres du Parcours qui ont chacun leur entrée.
 */
export function ecranDe(vue: string, portee: string): string {
  if (vue === 'parcours' && (portee === 'nouveaux' || portee === 'questionnaires')) return portee
  return vue
}

/** Ce que la recherche du rail trouve d'une entrée, en plus de son nom (les anciennes info-bulles du rail). */
export const MOTS_RAIL: Record<string, string> = {
  parcours: 'Les candidats, le plus avancé en haut — le compteur compte ceux qui attendent un geste',
  nouveaux: 'Les nouveaux dossiers à qui le premier e-mail n’est pas encore parti (ou est revenu)',
  questionnaires: 'Les questionnaires que les candidats viennent de remplir — à lire',
  commerciaux: 'Le recrutement des commerciaux : un poste par secteur relié à son formulaire Meta, les candidatures, les entrevues, la feuille de mission',
  newsletters: 'Les newsletters : leurs types, le calendrier de l’année, l’éditeur',
  scouting: 'Scouting : où ouvrir, pour combien — ménages, concurrence, CA estimé, dossier d’implantation PDF',
  expansion: 'Un point du plan d’expansion → les agences immobilières du rayon (e-mail + brochure) → une publicité Meta avec formulaire → le suivi',
  agences: 'Agences immobilières et promoteurs : contacts, biens proposés, e-mails, retours des agences, newsletter des nouvelles localisations',
  emplacements: 'Gérer les emplacements et leur carte',
  lieux: 'Chaque lieu : ses candidats et ce qu’il faut faire pour le développer',
  reseau: 'La carte et le tableau des magasins ouverts, en ouverture, en recherche (CA par année) — l’annexe 6 du DIP',
  franchises: 'Où en est chaque candidat franchisé — DIP, remise, 31 jours, contrat, signé, countdown, ouverture — et son assistant',
  contrats: 'DIP remis, délai légal, contrat généré, envoyé, signé — et les conditions du contrat',
  fichiers: 'Le Drive des projets : business plans, plans d’implantation, études, devis, photos de chaque lieu',
  appmobile: 'La formation des candidats franchisés : l’application du candidat et le lien de chaque formateur (QR code)',
  settings: 'Les réglages — dont les Conditions du contrat, le Registre légal et le Countdown',
}

/**
 * Les groupes du rail (l'annexe de la spec, dans l'ordre), avec les compteurs `n` (id de l'entrée → nombre ; absent ou
 * 0 = rien). Une icône par entrée, du jeu ICO de Rail.tsx.
 */
export function railRecrutement(n: Partial<Record<string, number>>): RailGroupe[] {
  const it = (id: string, label: string, ico: string, ecrans?: string[]) => {
    const e: RailGroupe['items'][number] = { id, label, ico }
    if (n[id] !== undefined) e.n = n[id]
    if (ecrans) e.ecrans = ecrans
    return e
  }
  return [
    { titre: 'Candidats', items: [
      it('parcours', 'Candidats', 'crm'),
      it('nouveaux', 'Nouveaux', 'etoile'),
      it('questionnaires', 'Questionnaires', 'coche'),
      it('rendezvous', 'Rendez-vous', 'cal'),
      it('messagerie', 'Messagerie', 'mail'),
    ] },
    { titre: 'Acquisition', items: [
      it('leads', 'Leads', 'filtre'),
      it('commerciaux', 'Commerciaux', 'agences'),
      it('newsletters', 'Newsletters', 'form'),
      it('analyse', 'Analyse', 'analyse'),
    ] },
    { titre: 'Développement', items: [
      it('scouting', 'Étude de faisabilité', 'recherche'),
      it('expansion', 'Assistant expansion', 'etincelle'),
      it('agences', 'Agences', 'agences', ECRANS_AGENCES),
      // La carte des emplacements (vue `locations`, #/emplacements/carte) est un onglet des Emplacements.
      it('emplacements', 'Emplacements', 'adresse', ['emplacements', 'locations']),
      it('lieux', 'Localisations', 'carte'),
      it('reseau', 'Réseau', 'globe'),
    ] },
    { titre: 'Dossiers', items: [
      // Les guides d'un dossier (vue `guides`) s'ouvrent depuis les Candidats franchisés.
      it('franchises', 'Candidats franchisés', 'groupe', ['franchises', 'guides']),
      it('contrats', 'Contrats', 'signe'),
      it('fichiers', 'Fichiers', 'dossier'),
      it('documents', 'Documents', 'modeles'),
      it('appmobile', 'Application mobile', 'tablette'),
    ] },
    { titre: 'Administration', items: [
      it('settings', 'Paramètres', 'reglages'),
      it('aide', 'Aide', 'question'),
    ] },
  ]
}

/** L'entrée que l'écran `ecran` allume (la règle de Rail.tsx : son id, ou l'un de ses écrans) ; null = aucune. */
export function entreeAllumee(groupes: RailGroupe[], ecran: string): string | null {
  if (!ecran) return null
  for (const g of groupes) {
    for (const it of g.items) {
      if (it.id === ecran || (Array.isArray(it.ecrans) && it.ecrans.includes(ecran))) return it.id
    }
  }
  return null
}
