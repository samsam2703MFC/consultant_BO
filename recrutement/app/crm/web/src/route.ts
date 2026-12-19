/**
 * Liens directs du CRM (client, oct. 2026 : « rajouter les liens hypertexte par
 * page, section et id, pour avoir plus facile pour le développement »).
 *
 * L'adresse dit l'écran affiché, son onglet et ce qui y est ouvert :
 *   #/<page>[/<section>][/<id>][?candidat=<e-mail>][&fiche=<e-mail>]
 * Sur Contrats et Franchisés, `candidat` = l'assistant franchisé ouvert sur ce
 * candidat (la frise datée) et `fiche` = sa fiche ouverte par-dessus ; ailleurs
 * `candidat` = la fiche.
 *   #/contrats/conditions · #/parametres/integrations/formulaires-facebook-instagram
 *   #/agences/12 · #/localisations/o:5 · #/fichiers/7 · #/countdown/3 · #/leads?candidat=jean@x.be
 * App.tsx l'écrit à chaque navigation (pushState pour un écran ou un onglet,
 * replaceState pour un élément ouvert) et la relit au chargement, au retour /
 * suivant du navigateur et quand on la tape. Les anciens liens restent :
 * #candidat=…&form=…, #analyse/<tuile>, #scouting=…, #immersion=…
 */

/** Écran ↔ nom dans l'adresse. `parcours` + périmètre « nouveaux » = #/nouveaux ; « questionnaires » = #/questionnaires[/tous]. */
export const PAGES: Record<string, string> = {
  parcours: 'candidats', lieux: 'localisations', fichiers: 'fichiers', leads: 'leads',
  rendezvous: 'rendez-vous', messagerie: 'messagerie', newsletters: 'newsletters', documents: 'documents',
  analyse: 'analyse', scouting: 'etude-de-faisabilite', agences: 'agences', biens: 'biens-proposes', reseau: 'reseau', countdown: 'countdown', appmobile: 'application-mobile', guides: 'guides', expansion: 'assistant-expansion', retours: 'retours-agences', commerciaux: 'commerciaux', franchises: 'franchises', manuel: 'manuel-du-reseau',
  emplacements: 'emplacements', locations: 'emplacements', implantations: 'implantations',
  contrats: 'contrats', marque: 'registre-legal', settings: 'parametres',
}

/** Onglets (sections) de chaque écran : valeur interne → nom dans l'adresse ('' = l'onglet par défaut). */
export const SECTIONS: Record<string, Record<string, string>> = {
  candidats: { vivants: '', atraiter: 'a-traiter', dormants: 'dormants', tous: 'tous', arretes: 'arretes' },
  questionnaires: { alire: '', tous: 'tous' },
  emplacements: { emplacements: '', locations: 'carte' },
  contrats: { suivi: '', conditions: 'conditions' },
  'registre-legal': { docs: '', modeles: 'dip-et-contrat' },
  leads: { journal: '', tri: 'reponses-et-tri' },
  'manuel-du-reseau': { classeur: '', tablettes: 'tablettes' },
  guides: { dossiers: '', examen: 'examen' },
  newsletters: { calendrier: '', types: 'types', envoyees: 'envoyees', liste: 'destinataires' },
  reseau: { tableau: '', baux: 'baux' },
  'biens-proposes': { tableau: '', annonces: 'annonces' },
  localisations: { liste: '', provinces: 'par-province' },
  // Rubriques des Paramètres (parametres.ts) ; les anciens onglets restent LISIBLES (liens déjà envoyés) — rubriqueDe.
  parametres: { parcours: 'parcours', questionnaires: 'questionnaires', rendezvous: 'rendez-vous', campagnes: 'campagnes', franchise: 'page-franchise',
    modeles: 'modeles', miseenpage: 'mise-en-page', conditions: 'conditions-du-contrat', registre: 'registre-legal', countdown: 'countdown', referentiel: 'referentiel-implantation', email: 'e-mail', sms: 'sms', meta: 'meta', google: 'google',
    signature: 'signature', ia: 'intelligence-artificielle', donnees: 'donnees-du-reseau', cles: 'cles', contacts: 'contacts', consultants: 'consultants', outils: 'outils',
    etapes: 'etapes', formulaires: 'formulaires', portail: 'espace-candidat', documents: 'documents', general: 'general', integrations: 'integrations' },
}

export type Route = {
  page: string        // nom dans l'adresse (« contrats »)
  section: string     // valeur INTERNE de l'onglet (« conditions », « portail »…), '' = défaut
  id: string          // élément ouvert (agence, lieu, projet) ou, dans Paramètres, le bloc
  candidat: string    // e-mail (ou nom, sans e-mail) de la fiche ouverte — sur Contrats / Franchisés : de l'assistant
  form: string
  fiche?: string      // Contrats / Franchisés : la fiche ouverte par-dessus (e-mail, sinon nom)
}

/** Écrans où `?candidat=` ouvre l'assistant franchisé (et `?fiche=` la fiche). */
export const PAGES_ASSISTANT = new Set(['contrats', 'franchises'])

/** Anciens noms de page encore lus (liens déjà envoyés) : « Manuel opératoire » est devenu le Manuel du réseau (6 nov. 2026) ;
 *  `#/retours` et `#/biens` (17/12/2026, rail commun) : les onglets Retours et Biens proposés de l'entrée « Agences ». */
const ALIAS_PAGES: Record<string, string> = { 'manuel-operatoire': 'manuel-du-reseau', retours: 'retours-agences', biens: 'biens-proposes' }

const dec = (s: string) => { try { return decodeURIComponent(s) } catch { return s } }
const enc = (s: string) => encodeURIComponent(s).replace(/%3A/gi, ':').replace(/%40/g, '@')

/** Lit `#/…` ; null pour tout autre lien (les anciens formats ont leurs propres lecteurs). */
export function lireRoute(hash: string): Route | null {
  if (!hash.startsWith('#/')) return null
  const [chemin, query = ''] = hash.slice(2).split('?')
  const segs = chemin.split('/').filter(Boolean).map(dec)
  const page = ALIAS_PAGES[segs[0] ?? ''] ?? segs[0] ?? ''
  const q = new URLSearchParams(query)
  const r: Route = { page, section: '', id: '', candidat: q.get('candidat') ?? q.get('nom') ?? '', form: q.get('form') ?? '', fiche: q.get('fiche') ?? '' }
  const sec = SECTIONS[page]
  let i = 1
  if (sec && segs[i] !== undefined) {
    // le nom de l'adresse, sinon la clé interne tapée telle quelle (#/parametres/referentiel/financement)
    const interne = Object.keys(sec).find((k) => sec[k] === segs[i] && sec[k] !== '') ?? Object.keys(sec).find((k) => k === segs[i] && sec[k] !== '')
    if (interne) { r.section = interne; i++ }
  }
  if (segs[i] !== undefined) r.id = segs.slice(i).join('/')
  return r
}

/** L'écran (la vue d'App.tsx) que désigne un lien `#/…` ; null = inconnu. */
export function vueDeRoute(r: Route): string | null {
  if (r.page === 'nouveaux' || r.page === 'questionnaires') return 'parcours'
  if (r.page === 'emplacements') return r.section === 'locations' ? 'locations' : 'emplacements'
  return Object.keys(PAGES).find((k) => PAGES[k] === r.page && k !== 'locations') ?? null
}

/** Écrit l'adresse d'un écran. */
export function ecrireRoute(r: Route): string {
  const segs = [r.page]
  const nomSection = SECTIONS[r.page]?.[r.section] ?? ''
  if (nomSection) segs.push(nomSection)
  if (r.id) segs.push(enc(r.id))
  const q = new URLSearchParams()
  if (r.candidat) q.set(r.candidat.includes('@') ? 'candidat' : 'nom', r.candidat)
  if (r.fiche) q.set('fiche', r.fiche)
  const qs = q.toString().replace(/%40/g, '@')
  return '#/' + segs.join('/') + (qs ? '?' + qs : '')
}

/** Le nom d'ancre d'un bloc (« Formulaires Facebook / Instagram » → formulaires-facebook-instagram). */
export const ancreDe = (titre: string) => titre.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
  .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '')
