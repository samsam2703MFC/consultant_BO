import { socialApi } from './store'

/**
 * La vérification des posts par le community manager de la marque (api/social/src/verifcm.php) : ses missions, ses
 * réglages (Contrôle des posts › Vérification automatique) et le rapport de la semaine.
 */
export type Gravite = 'mineure' | 'majeure' | 'bloquante'

export interface Controle {
  cle: string
  libelle: string
  /** true conforme, false à corriger, null non vérifié. */
  ok: boolean | null
  gravite: Gravite | null
  detail: string
}

export interface Correction {
  texte: string
  texteNl: string
  raisons: string[]
  avant: { texte: string; texteNl: string }
}

export interface Mission {
  id: number
  postId: string
  declencheur: 'emission' | 'hebdo' | 'manuel' | string
  source: 'trooper' | 'siege' | string
  etat: 'attente' | 'encours' | 'faite' | 'erreur' | string
  verdict: 'conforme' | 'a_corriger' | null
  gravite: Gravite | null
  points: number
  controles: Controle[]
  correction: Correction | null
  resume: string
  ia: string | null
  suite: 'appliquee' | 'gardee' | null
  suiteLe: string | null
  suitePar: string | null
  erreur: string | null
  demandeLe: string | null
  faiteLe: string | null
}

export interface VuePost {
  post: { id: string; source: string | null; enPortee: boolean; existe: boolean; aJour: boolean }
  verification: Mission | null
  enCours: boolean
  missions: Mission[]
  prochainePasse: string | null
  /** Pour information depuis le 17/12/2026 : « conseiller » seulement. */
  mode: 'conseiller'
  ia: boolean
}

export interface Reglages {
  emission: boolean
  hebdo: boolean
  jour: number
  heure: string
  portee: { trooper: boolean; siege: boolean; franchise: boolean }
  /** Pour information depuis le 17/12/2026 : « conseiller » seulement. */
  mode: 'conseiller'
  controles: Record<string, boolean>
  rapport: boolean
  adresses: string[]
}

export interface EtatReglages {
  reglages: Reglages
  controles: Record<string, string>
  prochainePasse: string | null
  dernierePasse: { le: string; posts: number; aCorriger: number; jusqua: string } | null
  ia: boolean
  mail: boolean
  qui: string
}

export interface LigneSemaine {
  postId: string
  date: string
  heure: string
  statut: string
  titre: string
  page: string
  image: string | null
  source: string
  verdict: 'conforme' | 'a_corriger' | null
  gravite: Gravite | null
  points: number
  controles: number
  motifs: string[]
  premier: string | null
  correction: boolean
  suite: 'appliquee' | 'gardee' | null
  suiteLe: string | null
  declencheur: string
}

export interface Semaine {
  du: string
  au: string
  qui: string
  message: string
  tuiles: { relus: number; conformes: number; aCorriger: number; corriges: number }
  lignes: LigneSemaine[]
}

const enc = encodeURIComponent
export const lireVerificationPost = (id: string) => socialApi<VuePost>('GET', `/verifications/posts/${enc(id)}`)
export const reverifierPost = (id: string) => socialApi<VuePost>('POST', `/verifications/posts/${enc(id)}`)
export const suiteVerification = (id: string, suite: 'appliquer' | 'garder') => socialApi<VuePost>('POST', `/verifications/posts/${enc(id)}/suite`, { suite })
export const lireReglagesVerification = () => socialApi<EtatReglages>('GET', '/verifications/reglages')
export const ecrireReglagesVerification = (r: Partial<Reglages>) => socialApi<EtatReglages>('PUT', '/verifications/reglages', r)
export const lireSemaineVerification = (du?: string) => socialApi<Semaine>('GET', `/verifications/semaine${du ? `?du=${enc(du)}` : ''}`)
