import { ROOTS } from '../api/module'
import { socialApi } from './store'

/**
 * La publication Facebook et Instagram par le community manager (plan du 18/12/2026,
 * `docs/superpowers/plans/2026-12-18-publication-fb-ig-agent-cm.md`, tâches 9 et 10).
 *
 * Tous les appels et tous les types du front sont ici, et nulle part ailleurs : la conversation, la soumission, la
 * validation et le suivi par l'API Social (`/siege/publications/…`, JSON en camelCase), les films proposables et le
 * rendu des stories par la régie (`/signage/api/v1/story-films`, `/story-renders`), et les messages que la régie
 * envoie à son cadre (`regie:publier-story`, `regie:animation-prete`).
 */

// ---------------------------------------------------------------------------------------------------------
// La conversation (tâche 2)
// ---------------------------------------------------------------------------------------------------------

export type OrigineCm = 'calendrier' | 'campagne' | 'regie'
export type CleQuestion = 'type' | 'source' | 'film' | 'magasin' | 'reseaux' | 'quand' | 'boost'

export interface ChoixCm {
  valeur: string
  libelle: string
}

export interface QuestionCm {
  cle: CleQuestion | string
  texte: string
  choix: ChoixCm[]
  libre: boolean
  note?: string
}

/** Ce que la régie rend d'un film, et ce que le serveur garde en réponse à la question `film`. */
export interface FilmChoisi {
  filmId: string
  nom: string
  duree: number
}

export interface ConversationCm {
  id: string
  origine: OrigineCm
  /** La ligne « ce qui est connu » : « Depuis le calendrier : lundi 21 décembre ». */
  connu: string
  reponses: Record<string, unknown>
  question: QuestionCm | null
  statut: 'en_cours' | 'soumise' | 'abandonnee'
  /** Le contexte d'ouverture (date, campagne, film et magasin venus de la régie). Facultatif. */
  contexte?: { date?: string; campagneId?: string | number; filmId?: string; magasin?: string }
  /** Ce que le community manager dit en plus (la phrase du lot 1 quand la conversation s'arrête). Facultatif. */
  message?: string
  /** Quand la conversation a commencé (`AAAA-MM-JJ HH:MM:SS`), pour la reprise. Facultatif. */
  creeLe?: string
  /** Le post écrit à la soumission. */
  contentId?: string | null
}

export interface OuvertureCm {
  origine: OrigineCm
  date?: string
  campagneId?: string | number
  filmId?: string
  magasin?: string
  /** Le nom du magasin venu de la régie (ses numéros de magasin ne sont pas ceux du Social) : retrouvé par le panneau. */
  magasinNom?: string
}

const conv = (id: string) => `/siege/publications/conversations/${encodeURIComponent(id)}`

export const ouvrirConversation = ({ origine, date, campagneId, filmId, magasin }: OuvertureCm) =>
  socialApi<ConversationCm>('POST', '/siege/publications/conversations', { origine, date, campagneId, filmId, magasin })

/** La dernière conversation en cours de la personne connectée (reprise), ou `null`. */
export const conversationEnCours = () =>
  socialApi<ConversationCm | null | { conversation: ConversationCm | null }>('GET', '/siege/publications/conversations/en-cours').then((r) =>
    r && typeof r === 'object' && 'conversation' in r ? r.conversation : (r as ConversationCm | null),
  )

export const lireConversation = (id: string) => socialApi<ConversationCm>('GET', conv(id))

export const repondre = (id: string, cle: string, valeur: unknown) => socialApi<ConversationCm>('POST', `${conv(id)}/reponses`, { cle, valeur })

export const abandonner = (id: string) => socialApi<ConversationCm>('POST', `${conv(id)}/abandon`, {})

export const soumettre = (id: string, corps: { video: string; apercu: string }) =>
  socialApi<{ contentId: string }>('POST', `${conv(id)}/soumettre`, corps)

/** La phrase du lot 1, quand le serveur n'en donne pas. */
export const PHRASE_LOT1 = 'Pas encore : seule la story passe par moi pour l’instant. Utilisez Créer un post.'

// ---------------------------------------------------------------------------------------------------------
// La validation et le suivi (tâches 4 et 6)
// ---------------------------------------------------------------------------------------------------------

export type StatutValidation = 'en_attente' | 'approuvee' | 'refusee' | 'expiree' | 'a_corriger'
export type Decision = 'approuver' | 'refuser' | 'corriger'

export interface ValidationCmData {
  contentId: string
  statut: StatutValidation
  demandeePar?: string
  demandeeLe?: string
  /** L'heure prévue de la publication : passée, la validation expire. `AAAA-MM-JJ HH:MM:SS`. */
  echeance: string
  decideePar?: string | null
  decideeLe?: string | null
  motif?: string | null
  boostCentimes: number
}

export interface CanalSuivi {
  /** `fb_story`, `ig_story`… */
  canal: string
  libelle: string
  /** `publiee`, `attente`, `echec`… */
  statut: string
  erreur?: string | null
  le?: string | null
}

export interface Releve {
  /** Quand le relevé a été pris (`AAAA-MM-JJ HH:MM:SS`, champ `le` de l'API). */
  le?: string | null
  portee: number | null
  interactions: number | null
  clics: number | null
  depenseCentimes: number | null
  motif?: string | null
}

export interface SuiviCm {
  validation: ValidationCmData
  canaux: CanalSuivi[]
  releves: { j1: Releve | null; j7: Releve | null }
}

export const validations = (statut: StatutValidation = 'en_attente') =>
  socialApi<ValidationCmData[] | { validations: ValidationCmData[] }>('GET', `/siege/publications/validations?statut=${statut}`).then((r) =>
    Array.isArray(r) ? r : r.validations ?? [],
  )

export const decider = (contentId: string, decision: Decision, motif?: string) =>
  socialApi<ValidationCmData | { validation: ValidationCmData }>(
    'POST',
    `/siege/publications/validations/${encodeURIComponent(contentId)}/${decision}`,
    motif ? { motif } : {},
  ).then((r) => ('validation' in r ? r.validation : r))

export const suivi = (contentId: string) => socialApi<SuiviCm>('GET', `/siege/publications/${encodeURIComponent(contentId)}/suivi`)

/** Un post du calendrier préparé par le community manager : `origine` (dans le post ou dans `data`) vaut `cm`. */
export function estPostCm(p: { origin?: unknown; origine?: unknown; data?: unknown } | null | undefined): boolean {
  if (!p) return false
  const data = p.data && typeof p.data === 'object' ? (p.data as { origine?: unknown }) : null
  return p.origine === 'cm' || p.origin === 'cm' || data?.origine === 'cm'
}

// ---------------------------------------------------------------------------------------------------------
// La régie : films proposables et rendu de la story (tâche 7)
// ---------------------------------------------------------------------------------------------------------

/** La racine de la régie, telle que « Marketing en magasin » l'ouvre dans son cadre (`VITE_SIGNAGE_BASE`, `/signage/`). */
export const RACINE_REGIE = ROOTS.signage

/** L'origine de la régie : seuls ses messages sont écoutés. */
export const ORIGINE_REGIE = new URL(RACINE_REGIE, window.location.href).origin

export interface FilmStory {
  id: string
  name: string
  /** Secondes. */
  duration: number
  kind?: string
}

export interface FilmsStory {
  source: 'animation' | 'video_ecran'
  store: { id: string; name: string } | null
  films: FilmStory[]
}

export interface RenduStory {
  id: string
  filmId?: string
  storeId?: string | null
  status: 'attente' | 'rendu' | 'pret' | 'erreur'
  /** Le MP4, adresse absolue. */
  url?: string | null
  /** L'image JPG, adresse absolue. */
  apercu?: string | null
  /** Une phrase à montrer telle quelle. */
  error?: string | null
  createdAt?: string
  updatedAt?: string
  statusUrl?: string
}

/** Une erreur de la régie, avec son code HTTP (401 : pas de session ; 403 : lecture seule ; 404, 422 : phrase de la régie). */
export class ErreurRegie extends Error {
  readonly status: number
  constructor(status: number, texte: string) {
    super(texte)
    this.status = status
  }
}

async function regie<T>(chemin: string, init?: { method?: string; body?: unknown }): Promise<T> {
  const r = await fetch(`${RACINE_REGIE}api/v1/${chemin}`, {
    method: init?.method ?? 'GET',
    credentials: 'include',
    headers: init?.body !== undefined ? { 'content-type': 'application/json', accept: 'application/json' } : { accept: 'application/json' },
    body: init?.body !== undefined ? JSON.stringify(init.body) : undefined,
  })
  const texte = await r.text()
  let corps: unknown = null
  try {
    corps = texte ? JSON.parse(texte) : null
  } catch {
    corps = null
  }
  if (!r.ok) {
    const e = corps && typeof corps === 'object' && 'error' in corps ? String((corps as { error: unknown }).error) : ''
    const repli =
      r.status === 401
        ? 'la régie ne vous reconnaît pas : ouvrez « Marketing en magasin » une fois, puis réessayez'
        : r.status === 403
          ? 'votre compte de la régie est en lecture seule'
          : `la régie répond ${r.status}`
    throw new ErreurRegie(r.status, e || repli)
  }
  return corps as T
}

/**
 * Le magasin tel que la régie le reconnaît : le Social désigne un magasin par son numéro de caisse de l'ERP (l'`id` de
 * ses boutiques), que la régie lit en `erpShopId`.
 */
const magasinRegie = (magasin: string) => ({ erpShopId: magasin })

/**
 * Les films à scènes proposables : ceux qui passent sur les écrans du magasin (`video_ecran`, magasin requis), ou mes
 * animations (`animation`, magasin facultatif).
 */
export function filmsStory(magasin: string, source: 'video_ecran' | 'animation'): Promise<FilmsStory> {
  const q = new URLSearchParams({ source })
  if (magasin) q.set('erpShopId', magasin)
  return regie<FilmsStory>(`story-films?${q.toString()}`).then((r) => ({ source, store: r?.store ?? null, films: r?.films ?? [] }))
}

export const lancerRendu = (filmId: string, magasin: string) =>
  regie<RenduStory>('story-renders', { method: 'POST', body: { filmId, ...(magasin ? magasinRegie(magasin) : {}) } })

export const lireRendu = (id: string) => regie<RenduStory>(`story-renders/${encodeURIComponent(id)}`)

/** L'éditeur de film de la régie au format Story, ouvert par « Créer une animation » ; il répond `regie:animation-prete`. */
export const adresseEditeurStory = (conversation: string) =>
  `${RACINE_REGIE}?cw=libre&orient=story&retour=cm&conv=${encodeURIComponent(conversation)}`

/**
 * Les messages que la régie envoie à son cadre. « Publier en story » depuis l'accueil de la régie n'a pas de magasin
 * (`storeId` null) : le community manager le demande.
 */
export type MessageRegie =
  | { type: 'regie:publier-story'; filmId: string | null; storeId: string | null; storeName: string | null }
  | { type: 'regie:animation-prete'; filmId: string; conv: string }

/** Un message reçu de la régie, vérifié (origine, forme) ; sinon `null`. */
export function messageRegie(ev: MessageEvent): MessageRegie | null {
  if (ev.origin !== ORIGINE_REGIE) return null
  const d = ev.data as Record<string, unknown> | null
  if (!d || typeof d !== 'object') return null
  const id = (v: unknown) => ((typeof v === 'string' || typeof v === 'number') && /^[\w-]{1,80}$/.test(String(v)) ? String(v) : null)
  if (d.type === 'regie:publier-story') return {
      type: 'regie:publier-story', filmId: id(d.filmId), storeId: id(d.storeId),
      // Le nom du magasin de la régie (ses numéros ne sont pas ceux du Social) : retrouvé par le panneau, ou la question est posée.
      storeName: typeof d.storeName === 'string' && d.storeName.trim() ? d.storeName.trim().slice(0, 120) : null,
    }
  if (d.type === 'regie:animation-prete') {
    const filmId = id(d.filmId)
    const c = typeof d.conv === 'string' && /^[\w-]{1,64}$/.test(d.conv) ? d.conv : null
    return filmId && c ? { type: 'regie:animation-prete', filmId, conv: c } : null
  }
  return null
}

// ---------------------------------------------------------------------------------------------------------
// Les réglages : qui valide (Paramètres & connexions › Droits)
// ---------------------------------------------------------------------------------------------------------

/** `cm_valideurs` : les identifiants du Marketing qui valident (vide : tout administrateur du réseau). */
export const enregistrerValideurs = (ids: string[]) => socialApi('POST', '/parametres', { cm_valideurs: ids })
/** `regie_s3_base` : l'adresse https du stockage où la régie dépose les vidéos des stories (vide : retiré). */
export const enregistrerStockageRegie = (base: string) => socialApi('POST', '/parametres', { regie_s3_base: base })
