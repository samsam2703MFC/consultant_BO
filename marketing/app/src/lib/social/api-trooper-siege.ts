import { socialApi } from './store'

/**
 * Trooper dans « Créer un post » du siège, pour tous les magasins (17/12/2026, api/social/src/assistantsiege.php) : le
 * même agent que chez le franchisé, un post par Page de magasin, dans la langue de chaque Page.
 */
export interface Humeur {
  n: number
  libelle: string
  mesure: boolean
}
export interface Budget {
  mois: string
  budget: number
  depense: number
  pct: number
  epuise: boolean
}
export interface MagasinSiege {
  id: string
  nom: string
  langues: string[]
  langue: 'fr' | 'nl'
  facebook: boolean
  /** Compte Instagram relié à sa Page (jamais en Instagram unique : le compte est alors celui du réseau). */
  instagram: boolean
}
export interface JourSiege {
  jour: string
  ouvert: boolean
  raison: string | null
  prevus: number
}
export interface EtatSiege {
  disponible: boolean
  erreur?: string
  humeur?: Humeur
  portrait?: string | null
  phrase?: string
  budget?: Budget
  voix?: boolean
  calendrier: { jours: JourSiege[] }
  magasins: MagasinSiege[]
  postsMax: number
  /** Un seul compte Instagram pour le réseau (celui de la marque) : ces posts n'y partent pas. */
  instagramUnique?: boolean
}
/** Les réseaux d'une série de posts. */
export interface Reseaux {
  fb: boolean
  ig: boolean
}
/** Un magasin pour une proposition : peut-il la publier (Page reliée, produit à son catalogue) ? */
export interface MagasinProposition {
  id: string
  nom: string
  langue: 'fr' | 'nl'
  ok: boolean
  raison: string | null
}
export interface PropositionSiege {
  jour: string
  heure: string
  modele: string
  modeleNom: string
  produit: string | null
  remise: number | null
  offre: string | null
  prixPromo: number | null
  du: string | null
  au: string | null
  phrase: string | null
  idee: string
  titre?: string
  erreurs: string[]
  magasins: MagasinProposition[]
  /** À la programmation : les images que le studio a dessinées, une par groupe de magasins aux mêmes réglages. */
  visuels?: VisuelStudio[]
  [cle: string]: unknown
}
export interface VisuelStudio {
  magasins: string[]
  image: string
}
export interface ReponseSiege {
  phrase: string
  propositions: PropositionSiege[]
  humeur: Humeur
  portrait: string | null
  budget: Budget
}
/**
 * Le post d'un magasin pour une proposition (17/12/2026, maquette docs/maquettes/trooper-siege-studio) : son texte et les
 * réglages de son visuel (ceux de socVisReglages : style, format, titre, prix…), que le studio du siège dessine. Un modèle
 * figé n'a pas de réglages : il rend son image.
 */
export interface PageSiege {
  magasin: string
  message: string
  langues: string[]
  reglages: Record<string, unknown> | null
  image: string
}
export interface ApercuSiege {
  titre: string
  pages: PageSiege[]
}
export interface PostProgramme {
  jour: string
  heure: string
  id: string | null
  titre: string
  statut: string
  magasins: string[]
  publications?: number
  erreur: string | null
}
export interface Programmation {
  posts: PostProgramme[]
  programmes: number
  publications: number
}

export const lireTrooperSiege = () => socialApi<EtatSiege>('GET', '/siege/assistant')
export const demanderSiege = (corps: object) => socialApi<ReponseSiege>('POST', '/siege/assistant/propositions', corps)
export const apercuSiege = (proposition: PropositionSiege, magasins: string[]) => socialApi<ApercuSiege>('POST', '/siege/assistant/apercu', { proposition, magasins })
export const programmerSiege = (propositions: PropositionSiege[], reseaux: Reseaux) =>
  socialApi<Programmation>('POST', '/siege/assistant/posts', { propositions, reseaux })
export const voixSiege = () => socialApi<{ audio: string }>('POST', '/siege/assistant/voix', {})
export const ecouteSiege = (audio: string, type: string) => socialApi<{ texte: string }>('POST', '/siege/assistant/ecoute', { audio, type })
