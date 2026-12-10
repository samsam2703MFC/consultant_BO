import { socialApi } from './store'

/**
 * Les posts publiés hors du module sur les Pages des boutiques (api/social/src/horsmodule.php) : le guet relit les
 * Pages et les comptes Instagram des boutiques toutes les heures ; une publication qui ne vient pas du module est
 * retirée après le délai de grâce (si le retrait automatique est allumé), puis le Cockpit note le fil du franchisé
 * et envoie l'e-mail de Trooper.
 */
export type EtatHorsModule = 'attente' | 'garde' | 'retire' | 'erreur' | 'en_cours'

export interface PublicationHorsModule {
  id: number
  metaId: string
  compte: string
  canal: 'facebook' | 'instagram'
  shop: string
  compteNom: string
  type: string
  texte: string
  titre: string
  image: string | null
  permalink: string | null
  publieLe: string
  detecteLe: string
  retraitLe: string
  etat: EtatHorsModule
  motif: string | null
  par: string | null
  traiteLe: string | null
  essais: number
  avis: 'ok' | 'erreur' | null
  avisLe: string | null
  avisDetail: string | null
  aCapture: boolean
  capture?: string | null
}

export interface ReglageHorsModule {
  actif: boolean
  depuis: string | null
  delaiH: number
  instagram: boolean
  exclues: string[]
}

export interface GuetHorsModule {
  le: string
  comptes: number
  lus: number
  nouveaux: number
  gardes: number
  erreurs: string[]
  saute?: boolean
}

export interface VueHorsModule {
  reglage: ReglageHorsModule
  kpi: { aRetirer: number; retiresMois: number; gardes: number; echecs: number }
  guet: GuetHorsModule | null
  lignes: PublicationHorsModule[]
  boutiques: { id: string; name: string }[]
  metaConfigure: boolean
  maintenant: string
}

export interface EmailTrooper {
  sujet: string
  html: string
  a: string[]
  copie: string[]
  ia: boolean
  langue: string
}

export type GesteHorsModule = 'garder' | 'reprendre' | 'retirer' | 'prevenir'

export const lireHorsModule = () => socialApi<VueHorsModule>('GET', '/hors-module')
export const reglerHorsModule = (r: Partial<ReglageHorsModule>) => socialApi<VueHorsModule>('POST', '/hors-module/reglage', r)
export const relireHorsModule = () =>
  socialApi<VueHorsModule & { guet: GuetHorsModule; retraits: { retires: number; erreurs: number; avis: number } }>('POST', '/hors-module/relire', {})
export const lirePublicationHorsModule = (id: number) => socialApi<{ publication: PublicationHorsModule }>('GET', `/hors-module/${id}`)
export const gesteHorsModule = (id: number, geste: GesteHorsModule, corps: Record<string, unknown> = {}) =>
  socialApi<{ publication: PublicationHorsModule }>('POST', `/hors-module/${id}/${geste}`, corps)
export const emailHorsModule = (id: number) => socialApi<EmailTrooper>('GET', `/hors-module/${id}/email`)
