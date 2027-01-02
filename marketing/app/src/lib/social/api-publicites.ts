import { socialApi } from './store'

/** Appels de l'écran Publicités Meta au module Social (mêmes routes que social/public/social-data.js). */

/** Devise et minimums de Meta par compte publicitaire : act_… → { devise, minCap, minDaily }. */
export type ComptesPub = Record<string, { devise?: string; minCap?: number; minDaily?: number }>

/** Relit chez Meta (au plus toutes les 12 h, le serveur les garde) la devise et les minimums des comptes publicitaires. */
export const lireComptesPub = () => socialApi<{ comptes?: ComptesPub }>('GET', '/meta/comptes').then((r) => r?.comptes ?? null)

export interface ImportMeta {
  le?: string
  comptes?: { id: string; name?: string; devise?: string; statut?: number; campagnes?: number; erreur?: string | null }[]
  importees?: number
  majs?: number
  disparues?: number
  total?: number
  erreurs?: string[]
}

/** « Récupérer les campagnes Meta » : relit chez Meta les campagnes de tous les comptes publicitaires. */
export const importerCampagnesMeta = () => socialApi<{ import?: ImportMeta }>('POST', '/meta/campagnes/rafraichir').then((r) => r?.import ?? null)

export interface ReglesPause {
  pauseActive: boolean
  seuils: Record<string, { cpcMax: number; depenseMin: number }>
  le?: string | null
  par?: string | null
}

export const lireRegles = () => socialApi<ReglesPause>('GET', '/pub/regles')
export const enregistrerRegles = (regles: { pauseActive: boolean; seuils: ReglesPause['seuils'] }) => socialApi<ReglesPause>('POST', '/pub/regles', { regles })

/** Un post de la semaine (ou proposé par une boutique) à booster. */
export interface PostBoost {
  metaId: string
  compte: string
  canal: string
  shop?: string | null
  shopNom?: string
  compteNom?: string
  date?: string
  datePost?: string
  type?: string
  titre?: string
  texte?: string
  img?: string | null
  permalink?: string | null
  interactions?: number | null
  mediane?: number | null
  indice?: number | null
  boostee?: { nom: string } | null
}

export interface Meilleurs {
  du?: string
  au?: string
  le?: string
  lus?: number
  erreurs?: string[]
  posts: PostBoost[]
}

export interface Demande extends PostBoost {
  id: number
  message?: string
  par?: string
  statut: 'attente' | 'boostee' | 'refusee' | string
  reponse?: string
  adId?: string | null
  le: string
  traiteLe?: string | null
  traitePar?: string
}

export interface Demandes {
  demandes: Demande[]
  attente: number
}

export const lireMeilleurs = (forcer: boolean) => socialApi<Meilleurs>('GET', `/pub/meilleurs${forcer ? '?forcer=1' : ''}`)
export const lireDemandes = () => socialApi<Demandes>('GET', '/pub/demandes')
export const refuserDemande = (id: number, reponse: string) => socialApi<Demandes>('POST', '/pub/demandes/refuser', { id, reponse })

export interface CommentaireDark {
  id: string
  channel: string
  shopName?: string
  author?: string
  message: string
  at?: string
  hidden?: boolean
}

export interface DarkPost {
  ad: string
  post: string
  shop: string
  lang: string
  variant?: string
  story?: string
  link?: string
  linkIg?: string
  comments?: number
  hidden?: number
}

export interface ReponseCommentaires {
  comments?: CommentaireDark[]
  darkPosts?: DarkPost[]
  synchro?: { lus?: number; erreurs?: string[] }
}

/** Les commentaires des dark posts d'une pub ; `relire` les relit d'abord chez Meta. */
export const lireCommentaires = (ad: string, relire: boolean) =>
  relire
    ? socialApi<ReponseCommentaires>('POST', '/darkposts/commentaires', { ad })
    : socialApi<ReponseCommentaires>('GET', `/darkposts/commentaires?ad=${encodeURIComponent(ad)}`)

export const masquerCommentaire = (id: string, masquer: boolean) =>
  socialApi('POST', `/darkposts/commentaires/${encodeURIComponent(id)}/masquer`, { masquer })

// ── Assistant « Nouvelle publicité » (src/pubassistant.php du module) ─────────────────────────

/** Le brouillon de l'assistant, un par personne, enregistré au fil de la saisie. */
export interface BrouillonPub {
  etape: number
  spec: Record<string, unknown>
  maj: string
}
export const lireBrouillonPub = () => socialApi<{ brouillon: BrouillonPub | null }>('GET', '/pub/brouillon').then((r) => r?.brouillon ?? null)
export const ecrireBrouillonPub = (spec: unknown, etape: number) =>
  socialApi<{ brouillon: { etape: number; maj: string } }>('PUT', '/pub/brouillon', { spec, etape }).then((r) => r.brouillon)
export const fermerBrouillonPub = () => socialApi('DELETE', '/pub/brouillon')

/** Le lien du bouton et les UTM de chaque boutique, tels que le serveur les enverra à Meta. */
export interface LienPub {
  shop: string
  nom: string
  lien: string
  urlTags: string
}
export const lireLiensPub = (spec: unknown) => socialApi<{ liens: LienPub[] }>('POST', '/pub/liens', { spec }).then((r) => r.liens ?? [])

/** Répartition du budget : à parts égales, ou selon le CA de caisse sur 28 jours (parts égales si illisible, `note`). */
export interface RepartitionPub {
  mode: 'egal' | 'ventes'
  parts: Record<string, number>
  ca: Record<string, number | null>
  note: string | null
  erreurs: string[]
}
export const repartirBudgetPub = (shops: string[], total: number, mode: 'egal' | 'ventes') =>
  socialApi<RepartitionPub>('POST', '/pub/repartition', { shops, total, mode })

/** Un contrôle avant envoi : une erreur bloque, un conseil se lit ; `etape` = où le corriger. */
export interface ControlePub {
  niveau: 'erreur' | 'conseil' | 'ok'
  etape: number
  texte: string
  action?: string | null
}
export const controlerPub = (spec: unknown) => socialApi<{ controles: ControlePub[]; erreurs: number; conseils: number }>('POST', '/pub/controles', { spec })

/** Ce que Meta prévoit (delivery_estimate) ; `source: 'module'` quand Meta n'a rien rendu (`raison`). */
export interface EstimationPub {
  source: 'meta' | 'module'
  raison?: string
  audience?: [number, number]
  portee?: number
  resultats?: number
  jours?: number
  coutParResultat?: number | null
  erreurs?: string[]
}
export const estimerPub = (spec: unknown) => socialApi<EstimationPub>('POST', '/pub/estimation', { spec })

/** La version néerlandaise proposée par l'IA, à relire (un texte qui perd une variable est écarté : `remarques`). */
export const traduirePubNl = (textes: { message: string; headline: string; description: string }) =>
  socialApi<{ nl: { message: string; headline: string; description: string }; remarques: string[] }>('POST', '/pub/traduire', textes)

/** Les publics enregistrés proposés (le CRM : indisponible tant que le consentement RGPD n'est pas confirmé). */
export interface PublicPub {
  id: string
  nom: string
  source: 'page' | 'pixel' | 'crm'
  indisponible?: string
}
export const lirePublicsPub = () => socialApi<{ publics: PublicPub[] }>('GET', '/pub/publics').then((r) => r.publics ?? [])

// -------------------------------------------------------------------------------------------------
// Reprendre ou copier une campagne faite hors du module (01/01/2027, api/social/src/pubreprise.php)
// -------------------------------------------------------------------------------------------------

/** Ce que le serveur rend d'une campagne relue chez Meta : le `spec` d'assistant, ce qu'il a pu reprendre, et ce qui manque. */
export interface ReprisePub<S = unknown> {
  /** La description d'assistant fabriquée depuis la campagne ; elle s'ouvre dans « Nouvelle publicité ». */
  spec: S
  /** Ce qui a été repris, en clair : « objectif », « budget », « âge », « textes »… */
  lu: string[]
  /** Ce qui ne se transpose pas et sera redemandé — jamais deviné. */
  manque: string[]
  campagne: { id: string; metaId: string; name: string; account: string; devise: string; spent: number; nAdsets: number; nAds: number }
}

/** Relit une campagne de Meta et en fabrique un spec d'assistant (elle repasse alors par tous les contrôles du module). */
export const reprendreCampagne = <S = unknown>(id: string) => socialApi<ReprisePub<S>>('GET', `/pub/reprise/${encodeURIComponent(id)}`)

/** Duplication native de Meta : copie profonde, en pause. La copie revient par la récupération, hors contrôles du module. */
export const copierCampagne = (id: string, nom = '') =>
  socialApi<{ metaId: string; de: string; statut: string; lien: string }>('POST', '/pub/copier', { id, nom })
