/**
 * Paramètres rangés en cinq familles (client, 5 nov. 2026 : « retravailler toute la page Paramètres pour avoir quelque
 * chose de logique et construit » — maquette A retenue : sous-menu à gauche, le réglage à droite).
 * Une rubrique = un sujet ; les anciens onglets (etapes, general, integrations…) et leurs ancres restent lisibles par
 * `rubriqueDe` (liens déjà envoyés, raccourcis des écrans, recherche de réglage).
 */
export type Rubrique =
  | 'parcours' | 'questionnaires' | 'rendezvous' | 'campagnes' | 'franchise'
  | 'modeles' | 'miseenpage' | 'conditions' | 'registre'
  | 'referentiel' | 'countdown'
  | 'email' | 'sms' | 'meta' | 'google' | 'signature' | 'ia' | 'donnees' | 'cles'
  | 'contacts' | 'consultants' | 'outils'

/** Un sous-menu d'une rubrique (client, 6 nov. 2026 : « élargir et reconstruire le menu Paramètres avec des sous-menus »). */
export type SousRubrique = { k: string; label: string; tip?: string; /** Montré aux administrateurs seulement. */ admin?: boolean }
export type ItemRubrique = { k: Rubrique; label: string; admin?: boolean; tip: string; sous?: SousRubrique[] }
export const FAMILLES: { titre: string; items: ItemRubrique[] }[] = [
  { titre: 'Recrutement', items: [
    { k: 'parcours', label: 'Parcours', tip: 'Étapes (e-mails, SMS, pièces, cases à cocher), phases, qui fait quoi, motifs d’arrêt, arrivée d’un lead',
      sous: [{ k: 'etapes', label: 'Étapes, phases & qui fait quoi' }, { k: 'motifs', label: 'Motifs d’arrêt', tip: 'La liste proposée quand on arrête un parcours' },
        { k: 'arrivee', label: 'Arrivée d’un lead', tip: 'Ce qui part (ou non) tout seul quand un lead arrive' }] },
    { k: 'questionnaires', label: 'Questionnaires', tip: 'Formulaires envoyés aux candidats, pondération, traductions' },
    { k: 'rendezvous', label: 'Rendez-vous', tip: 'Créneaux proposés, lieux et responsables de site',
      sous: [{ k: 'creneaux', label: 'Créneaux proposés' }, { k: 'lieux', label: 'Lieux & responsables de site' }] },
    { k: 'campagnes', label: 'Campagnes', tip: 'Campagnes, plateforme, coût, magasins' },
    { k: 'franchise', label: 'Page franchise', tip: 'Offre, chiffres, équipe, photos et vidéos de la page publique',
      sous: [{ k: 'contenus', label: 'Offre, chiffres & équipe' }, { k: 'photos', label: 'Carrousel photos' }, { k: 'videos', label: 'Carrousel vidéos' }] },
  ] },
  // Légal (client, 6 nov. 2026 : « les Conditions du contrat doivent être dans les Paramètres », « Registre légal est
  // aussi un paramètre ») : les réglages des documents légaux, à côté de leurs modèles.
  { titre: 'Légal & documents', items: [
    { k: 'conditions', label: 'Conditions du contrat', tip: 'Montants, redevances, formation, bail… du réseau, adaptés par lieu — repris par le DIP et le contrat' },
    { k: 'registre', label: 'Registre légal', tip: 'Documents de la marque (expiration, annexes du DIP et du contrat) et la chaîne DIP → contrat',
      sous: [{ k: 'docs', label: 'Documents de la marque' }, { k: 'modeles', label: 'DIP et contrat' }] },
    { k: 'modeles', label: 'Modèles', tip: 'DIP, contrats, annexes, guides et autres modèles' },
    { k: 'miseenpage', label: 'Mise en page', tip: 'Papier des documents et gabarit des e-mails',
      sous: [{ k: 'documents', label: 'Documents' }, { k: 'emails', label: 'E-mails' }] },
  ] },
  { titre: 'Développement', items: [
    { k: 'referentiel', label: 'Référentiel implantation', tip: 'Compte de résultat, financement, catalogue des postes, prix & fournisseurs',
      sous: [{ k: 'pnl', label: 'Compte de résultat' }, { k: 'financement', label: 'Financement' }, { k: 'catalogue', label: 'Catalogue des postes' }, { k: 'references', label: 'Prix au m² & fournisseurs' }] },
  ] },
  // Suivi franchisé (client, 6 nov. 2026 : « le Countdown est aussi un sous-menu des Paramètres »).
  { titre: 'Suivi franchisé', items: [
    { k: 'countdown', label: 'Countdown', tip: 'Le compte à rebours de chaque ouverture et le modèle des points de départ',
      sous: [{ k: 'projets', label: 'Countdowns des franchisés' }, { k: 'modele', label: 'Modèle par défaut' }] },
  ] },
  { titre: 'Connexions', items: [
    { k: 'email', label: 'E-mail', tip: 'Envoi, réception, adresse du site' },
    { k: 'sms', label: 'SMS', tip: 'SMSAPI, réponses des candidats, accusés de réception' },
    { k: 'meta', label: 'Meta', tip: 'Formulaires Facebook / Instagram et publicités',
      sous: [{ k: 'formulaires', label: 'Formulaires de prospects', tip: 'Connexion de la Page, adresse de rappel, « Prévenir à chaque nouveau lead »' }, { k: 'publicites', label: 'Publicités' }] },
    { k: 'google', label: 'Google', tip: 'Agenda et adresses' },
    { k: 'signature', label: 'Signature', tip: 'DocuSign' },
    { k: 'ia', label: 'Intelligence artificielle', tip: 'Traductions, corrections' },
    { k: 'donnees', label: 'Données du réseau', tip: 'Cockpit, TF Buddy, Étude de faisabilité',
      sous: [{ k: 'cockpit', label: 'Cockpit (chiffres des boutiques)' }, { k: 'tfbuddy', label: 'TF Buddy (formation)' }, { k: 'scouting', label: 'Étude de faisabilité' },
        { k: 'suivi', label: 'Suivi franchisé', admin: true, tip: 'La bascule des dossiers signés vers le Suivi franchisé du cockpit (administrateur)' }] },
    { k: 'cles', label: 'Clés d’intégration', admin: true, tip: 'Les clés gardées en base (administrateur)' },
  ] },
  { titre: 'Équipe', items: [
    { k: 'contacts', label: 'Contacts & notifications', tip: 'Coordonnées de la marque, consultants référents, notifications',
      sous: [{ k: 'contacts', label: 'Contacts' }, { k: 'notifications', label: 'Notifications' }] },
    { k: 'consultants', label: 'Consultants', admin: true, tip: 'Comptes, droits et journal (administrateur)' },
    { k: 'outils', label: 'Outils de reprise', admin: true, tip: 'Rattacher les fiches à leur emplacement, corriger le partage (administrateur)' },
  ] },
]
export const RUBRIQUES = FAMILLES.flatMap((f) => f.items.map((i) => ({ ...i, famille: f.titre })))

/** Les familles telles qu'on les montre : rubriques et sous-menus d'administrateur retirés pour les autres comptes ;
 *  Suivi franchisé basculé (plan 4), la rubrique Countdown disparaît (elle vit au cockpit). */
export function famillesVisibles(admin: boolean, sfActif: boolean): { titre: string; items: ItemRubrique[] }[] {
  return FAMILLES.map((f) => ({ titre: f.titre, items: f.items
    .filter((it) => (!it.admin || admin) && !(sfActif && it.k === 'countdown'))
    .map((it) => (it.sous ? { ...it, sous: it.sous.filter((x) => !x.admin || admin) } : it)) }))
    .filter((f) => f.items.length > 0)
}
const CLES = new Set<string>(RUBRIQUES.map((r) => r.k))

/** Une rubrique depuis une clé d'aujourd'hui OU un ancien onglet et son ancre (bloc). */
export function rubriqueDe(t: string, ancre = ''): Rubrique {
  if (CLES.has(t)) return t as Rubrique
  const a = ancre.toLowerCase()
  switch (t) {
    case 'etapes': return 'parcours'
    case 'formulaires': return 'questionnaires'
    case 'portail': return 'franchise'
    case 'documents': return /mise-en-page/.test(a) ? 'miseenpage' : 'modeles'
    case 'implantation': return 'referentiel'
    case 'registre-legal': return 'registre'
    case 'general':
      if (/campagne/.test(a)) return 'campagnes'
      if (/lieux|creneau|rendez/.test(a)) return 'rendezvous'
      if (/motif|silence|sans-reponse|arrivee/.test(a)) return 'parcours'
      return 'contacts'
    case 'integrations':
      if (/sms/.test(a)) return 'sms'
      if (/meta|facebook|instagram|publicite/.test(a)) return 'meta'
      if (/google/.test(a)) return 'google'
      if (/docusign|signature/.test(a)) return 'signature'
      if (/intelligence|^ia$/.test(a)) return 'ia'
      if (/cockpit|tf-buddy|faisabilite|scouting/.test(a)) return 'donnees'
      if (/cle/.test(a)) return 'cles'
      return 'email'
    default: return 'parcours'
  }
}

/** Rubriques dont le sous-menu se lit dans l'adresse (#/parametres/<rubrique>/<sous>) — les autres
 *  (Parcours, Registre légal, Référentiel, Countdown) ont leur propre état dans App. */
export const SOUS_PAR_ANCRE = new Set<Rubrique>(['rendezvous', 'franchise', 'miseenpage', 'meta', 'donnees', 'contacts'])

/** Le sous-menu d'une rubrique depuis l'adresse : sa clé, ou l'ancre d'un ancien bloc (ancreDe du titre :
 *  « publicites-meta », « carrousel-photos-page-franchise »…). Défaut = le premier. */
export function sousDe(r: Rubrique, ancre = ''): string {
  const it = RUBRIQUES.find((x) => x.k === r)
  if (!it?.sous?.length) return ''
  const a = ancre.toLowerCase()
  if (it.sous.some((x) => x.k === a)) return a
  const t: [RegExp, string][] = r === 'rendezvous' ? [[/lieu/, 'lieux']]
    : r === 'franchise' ? [[/photo/, 'photos'], [/video/, 'videos']]
    : r === 'miseenpage' ? [[/e-?mail/, 'emails']]
    : r === 'meta' ? [[/publicite/, 'publicites']]
    : r === 'donnees' ? [[/tf-?buddy/, 'tfbuddy'], [/scouting|faisabilite/, 'scouting']]
    : r === 'contacts' ? [[/notif/, 'notifications']]
    : r === 'parcours' ? [[/motif/, 'motifs'], [/silence|sans-reponse|arrivee/, 'arrivee']]
    : []
  for (const [re, k] of t) if (re.test(a)) return k
  return it.sous[0].k
}
