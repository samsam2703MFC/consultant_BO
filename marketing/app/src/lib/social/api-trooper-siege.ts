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
/** Les textes du visuel (18/12/2026, maquette docs/maquettes/carte-post-textes-animation) : ceux de Trooper, ou changés. */
export interface TextesVisuel {
  accroche?: string
  titre?: string
  bandeau?: string
  pied?: string
}
/** Un post animé : le SVG animé par CSS (polices et images incluses), que la carte montre tel quel, et sa durée. */
/** Une animation composée partie par partie (19/12/2026) : elle s'écrit `c:texte.photo.prix.ambiance.duree`. */
export interface CompoAnimation {
  texte: string
  photo: string
  prix: string
  ambiance: string
  duree: number
}
export interface ComposerAnimation {
  texte: { id: string; nom: string }[]
  photo: { id: string; nom: string }[]
  prix: { id: string; nom: string }[]
  ambiance: { id: string; nom: string }[]
  durees: number[]
}
export const codeCompo = (c: CompoAnimation) => `c:${c.texte}.${c.photo}.${c.prix}.${c.ambiance}.${c.duree}`
export const compoDuCode = (v: string | null | undefined): CompoAnimation | null => {
  const m = /^c:([a-z]+)\.([a-z]+)\.([a-z]+)\.([a-z]+)\.(\d+)$/.exec(v ?? '')
  return m ? { texte: m[1], photo: m[2], prix: m[3], ambiance: m[4], duree: Number(m[5]) } : null
}
/** Mes animations : une composition enregistrée pour tout le réseau. */
export interface AnimationReseau {
  id: string
  nom: string
  compo: CompoAnimation
}
export const enregistrerAnimation = (nom: string, compo: CompoAnimation) =>
  socialApi<AnimationReseau & { code: string }>('POST', '/siege/assistant/animations', { nom, compo })
export const retirerAnimation = (id: string) => socialApi<{ id: string }>('DELETE', `/siege/assistant/animations/${encodeURIComponent(id)}`)

export interface AnimationSiege {
  modele: string
  svg: string
  duree: number
}
export type PositionTexte = 'haut' | 'gauche' | 'bas'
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
  promotion?: { id: number; nom?: string; court?: string; cadeau?: { nom?: string } | null } | number | null
  menu?: { id: number; nom?: string; court?: string } | number | null
  modeleAvant?: string | null
  autres?: string[]
  /** La phrase d'une sélection, en français ; une phrase du siège a aussi sa version néerlandaise pour les Pages flamandes. */
  phraseSelection?: string | null
  phraseSelectionNl?: string | null
  phraseLibre?: boolean
  /** Ce que les Pages flamandes reçoivent (lu seulement). */
  phraseNl?: string | null
  /** Le cadeau d'une promotion (maquette editeur-unique-magasin) : sans sa photo, sans la pastille. */
  sansCadeau?: boolean
  sansPastille?: boolean
  /** L'illustration choisie du produit (la clé rendue par `illustrations`) ; null : celle d'office. */
  illus?: string | null
  /** Au magasin : un post ou un dark post (son budget pub, `pub.n` une option de `pub()`). */
  type?: 'post' | 'dark'
  pub?: { n: number; montant?: number } | null
  /** Le post Instagram du siège (17/12/2026, maquette docs/maquettes/siege-instagram-modeles) : le modèle choisi (null :
   * le conseil de Trooper) et le texte retouché de chaque magasin (sinon, celui de Trooper). */
  ig?: { modele?: string | null; textes?: Record<string, string> } | null
  /** La carte du post (18/12/2026) : les textes du visuel changés, magasin par magasin (l'adresse et les heures sont les
   * siennes) ; la place du texte (La vitrine) ; le modèle d'animation (null : une photo). */
  textes?: Record<string, TextesVisuel>
  position?: PositionTexte
  anime?: string | null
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
  /** La carte du post (18/12/2026) : les modèles d'animation, les places du texte, la longueur de chaque texte. */
  /** Les modèles, puis « Mes animations » du réseau (`reseau`, avec leur composition). */
  animations?: { id: string; nom: string; compo?: CompoAnimation | null; reseau?: boolean }[]
  /** Ce que « Composer » propose (19/12/2026, api/social/src/anime.php). */
  composer?: ComposerAnimation
  positions?: PositionTexte[]
  textesMax?: Partial<Record<keyof TextesVisuel, number>>
}
/** Le post d'un magasin : son texte, dans la langue de sa Page et à son prix ; s'il peut le publier, et pourquoi pas. */
export interface PageSiege extends MagasinProposition {
  texte: string
  titre: string
}
/** Un modèle Instagram (edito, carrousel, annonce). */
export interface ModeleInstagram {
  id: string
  nom: string
  detail: string
}
/** Une règle du texte Instagram (accroche, hashtags, lien, longueur) : jamais bloquante à l'aperçu. */
export interface RegleInstagram {
  cle: string
  ok: boolean
  texte: string
}
/** Le post Instagram du magasin regardé : son modèle, ses images (réduites), son texte et ses règles. */
export interface InstagramSiege {
  ok: boolean
  raison?: string
  magasin?: string
  modeles: ModeleInstagram[]
  modele?: string
  conseil?: string
  langue?: 'fr' | 'nl'
  texte?: string
  /** true : le texte de Trooper ; false : celui que le siège a retouché. */
  texteRegles?: boolean
  alt?: string
  lieu?: string
  images?: string[]
  regles?: RegleInstagram[]
}
export interface ApercuSiege {
  proposition: PropositionSiege
  /** Le magasin dessiné (celui demandé, sinon le premier qui peut publier) ; null : aucun. */
  voir: string | null
  image: string | null
  pages: PageSiege[]
  options: OptionsSiege
  /** Demandé avec `instagram` : le post Instagram du magasin regardé ; null sinon. */
  instagram?: InstagramSiege | null
  /** Les textes de Trooper sur le visuel du magasin regardé (avant ceux de la carte). */
  textes?: TextesVisuel | null
  /** Le post animé du magasin regardé ; null : une photo. */
  anime?: AnimationSiege | null
  /** Un visuel par langue, FR puis NL (18/12/2026, maquette docs/maquettes/posts-en-lignes-fr-nl). */
  langues?: LangueSiege[]
}
/** Le post d'une langue : le premier de ses magasins dessiné, pour tous les magasins de la langue. */
export interface LangueSiege {
  langue: 'fr' | 'nl'
  /** Le magasin dessiné. */
  magasin: string
  /** Les magasins de la langue qui reçoivent ce post. */
  noms: string[]
  image: string | null
  texte: string
  /** Pas de visuel : pourquoi. */
  raison: string | null
  /** Les textes de Trooper sur ce visuel. */
  textes?: TextesVisuel | null
  anime?: AnimationSiege | null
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
export const apercuSiege = (proposition: PropositionSiege, magasins: string[], voir: string, instagram = false) =>
  socialApi<ApercuSiege>('POST', '/siege/assistant/apercu', { proposition, magasins, voir, instagram })
export const produitsSiege = (magasins: string[]) =>
  socialApi<ProduitsSiege>('GET', `/siege/assistant/produits?magasins=${encodeURIComponent(magasins.join(','))}`)
export const programmerSiege = (propositions: PropositionSiege[], reseaux: Reseaux) =>
  socialApi<Programmation>('POST', '/siege/assistant/posts', { propositions, reseaux })
export const voixSiege = () => socialApi<{ audio: string }>('POST', '/siege/assistant/voix', {})
export const ecouteSiege = (audio: string, type: string) => socialApi<{ texte: string }>('POST', '/siege/assistant/ecoute', { audio, type })

/* --- L'éditeur unique (17/12/2026, maquette docs/maquettes/editeur-unique-magasin) ---------------------------------
 * Le même écran pour le siège et pour le magasin : il parle à son API par cet adaptateur. Le magasin a le sien
 * (src/lib/franchise/editeur.ts), bloqué sur le magasin de sa session.
 */

/** Une illustration d'un produit : la photo du webshop, une image de la médiathèque, le dessin du catalogue. */
export interface Illustration {
  cle: string
  genre: string
  nom: string
  url: string
  detoure: boolean
}
export interface Illustrations {
  produit: string
  illustrations: Illustration[]
  /** Celle que le post prend sans choix. */
  auto: string | null
  mediathequeLue: boolean
}
/** Un budget de dark post (ceux de Troop, au magasin). */
export interface PubOption {
  n: number
  nom: string
  montant: number
  jours: number
  rayon?: number
  parJour?: number
  portee?: string | null
}
export interface PubEditeur {
  ouvert: boolean
  raison?: string | null
  options: PubOption[]
  conseil?: number
}
/** Le magasin d'un éditeur bloqué sur lui (sa session). */
export interface MagasinEditeur {
  id: string
  nom: string
  langue: 'fr' | 'nl'
  facebook: boolean
}
export interface EtatEditeur extends Omit<EtatSiege, 'calendrier'> {
  calendrier: { jours: JourSiege[]; places?: Record<string, number>; quota?: number; heureMin?: string; heureMax?: string }
  magasin?: MagasinEditeur
}
export interface ApiEditeur {
  mode: 'siege' | 'magasin'
  /** Mes animations (le siège seulement : un réglage du réseau). */
  animations?: { enregistrer: (nom: string, compo: CompoAnimation) => Promise<AnimationReseau & { code: string }>; retirer: (id: string) => Promise<{ id: string }> }
  lire: () => Promise<EtatEditeur>
  demander: (corps: object) => Promise<ReponseSiege>
  /** `instagram` : le siège seulement (le magasin n'a pas Instagram). */
  apercu: (proposition: PropositionSiege, magasins: string[], voir: string, instagram?: boolean) => Promise<ApercuSiege>
  produits: (magasins: string[]) => Promise<ProduitsSiege>
  illustrations: (produit: string, magasin: string) => Promise<Illustrations>
  programmer: (propositions: PropositionSiege[], reseaux: Reseaux) => Promise<Programmation>
  /** Les budgets d'un dark post : au magasin seulement. */
  pub?: () => Promise<PubEditeur>
  voix: () => Promise<{ audio: string }>
  ecoute: (audio: string, type: string) => Promise<{ texte: string }>
}

export const apiSiege: ApiEditeur = {
  mode: 'siege',
  animations: { enregistrer: enregistrerAnimation, retirer: retirerAnimation },
  lire: lireTrooperSiege,
  demander: demanderSiege,
  apercu: apercuSiege,
  produits: produitsSiege,
  illustrations: (produit, magasin) =>
    socialApi<Illustrations>('GET', `/siege/assistant/illustrations?produit=${encodeURIComponent(produit)}&magasin=${encodeURIComponent(magasin)}`),
  programmer: programmerSiege,
  voix: voixSiege,
  ecoute: ecouteSiege,
}
