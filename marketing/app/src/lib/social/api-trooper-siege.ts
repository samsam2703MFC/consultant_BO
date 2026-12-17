import { socialApi } from './store'

/**
 * Trooper dans « Créer un post » du siège, pour tous les magasins (17/12/2026, api/social/src/assistantsiege.php) : le
 * même agent que chez le franchisé, un post par Page de magasin, dans la langue de chaque Page ; la carte et le dessin
 * sont ceux du dashboard du magasin (maquette docs/maquettes/editeur-unique).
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
/** Une promotion du réseau, lue chez TF Buddy pour le produit, chez le magasin regardé ; `vaut` : le jour du post. */
export interface PromoSiege {
  id: number
  nom: string
  court: string
  libelle: string
  du: string | null
  au: string | null
  quand: string
  vaut: boolean
}
/** Un menu de TF Buddy que le produit déclenche. */
export interface MenuSiege {
  id: number
  nom: string
  court: string
  detail: string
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
  /** La carte du dashboard (17/12/2026, maquette docs/maquettes/editeur-unique). */
  mise?: string | null
  fond?: string | null
  sansPrix?: boolean
  promotion?: { id: number; nom?: string; court?: string } | number | null
  menu?: { id: number; nom?: string; court?: string } | number | null
  modeleAvant?: string | null
  autres?: string[]
  /** La phrase d'une sélection, en français ; une phrase du siège a aussi sa version néerlandaise pour les Pages flamandes. */
  phraseSelection?: string | null
  phraseSelectionNl?: string | null
  phraseLibre?: boolean
  /** Ce que les Pages flamandes reçoivent (lu seulement). */
  phraseNl?: string | null
  [cle: string]: unknown
}
export interface ReponseSiege {
  phrase: string
  propositions: PropositionSiege[]
  humeur: Humeur
  portrait: string | null
  budget: Budget
}
export interface PhraseReseau {
  id: string
  groupe: string
  texte: string
  accroche: string
  fr: string
}
export interface OptionsSiege {
  fonds: { id: string; nom: string; couleur: string }[]
  mises: { id: string; nom: string; detail: string }[]
  phrases: PhraseReseau[]
  phraseMax: number
  autresMax: number
  promotions: PromoSiege[]
  menus: MenuSiege[]
  promosLues: boolean
  menusLus: boolean
}
/** Le post d'un magasin : son texte, dans la langue de sa Page et à son prix ; s'il peut le publier, et pourquoi pas. */
export interface PageSiege extends MagasinProposition {
  texte: string
  titre: string
}
export interface ApercuSiege {
  proposition: PropositionSiege
  /** Le magasin dessiné (celui demandé, sinon le premier qui peut publier) ; null : aucun. */
  voir: string | null
  image: string | null
  pages: PageSiege[]
  options: OptionsSiege
}
export interface ProduitSiege {
  id: string
  nom: string
  prix: string
  categorie: string
  photo: boolean
}
export interface ProduitsSiege {
  produits: ProduitSiege[]
  categories: string[]
  autresMax: number
}
export interface PostProgramme {
  jour: string
  heure: string
  /** Le premier post ; `ids` : un post par magasin. */
  id: string | null
  ids?: string[]
  titre: string
  statut: string
  magasins: string[]
  publications?: number
  refus?: { magasin: string; nom: string; erreur: string }[]
  erreur: string | null
}
export interface Programmation {
  posts: PostProgramme[]
  programmes: number
  publications: number
}

export const lireTrooperSiege = () => socialApi<EtatSiege>('GET', '/siege/assistant')
export const demanderSiege = (corps: object) => socialApi<ReponseSiege>('POST', '/siege/assistant/propositions', corps)
export const apercuSiege = (proposition: PropositionSiege, magasins: string[], voir: string) =>
  socialApi<ApercuSiege>('POST', '/siege/assistant/apercu', { proposition, magasins, voir })
export const produitsSiege = (magasins: string[]) =>
  socialApi<ProduitsSiege>('GET', `/siege/assistant/produits?magasins=${encodeURIComponent(magasins.join(','))}`)
export const programmerSiege = (propositions: PropositionSiege[], reseaux: Reseaux) =>
  socialApi<Programmation>('POST', '/siege/assistant/posts', { propositions, reseaux })
export const voixSiege = () => socialApi<{ audio: string }>('POST', '/siege/assistant/voix', {})
export const ecouteSiege = (audio: string, type: string) => socialApi<{ texte: string }>('POST', '/siege/assistant/ecoute', { audio, type })
