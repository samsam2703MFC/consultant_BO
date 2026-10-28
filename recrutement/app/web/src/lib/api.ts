import type { Bootstrap, Candidate } from './types'
import { getLang, type Lang } from './i18n'

// Relative by default ('./api') so the app works whether it is served at the
// document root or under a per-project subpath (e.g. /espace-candidat/ via an
// Apache Alias). Override with VITE_API_BASE for a cross-origin API.
const BASE = (import.meta.env.VITE_API_BASE as string) || './api'
/** Même base pour les pages hors session (questionnaire public) : un chemin
 *  absolu « /api » viserait la racine du domaine, pas /espace-candidat/api. */
export const API_BASE = BASE

// Session expirée en cours de route : TOUS les appels passent par req(), donc
// un seul point d'accroche suffit pour ramener l'écran de connexion — plutôt
// que des états trompeurs (« parcours pas encore ouvert », erreurs muettes).
let onUnauthorized: (() => void) | null = null
export function setUnauthorizedHandler(fn: (() => void) | null) { onUnauthorized = fn }

async function req<T>(path: string, init?: RequestInit): Promise<T> {
  const res = await fetch(BASE + path, {
    credentials: 'include',
    headers: { 'Content-Type': 'application/json' },
    ...init,
  })
  if (!res.ok) {
    if (res.status === 401 && !path.startsWith('/login') && onUnauthorized) onUnauthorized()
    let detail: unknown = null
    try { detail = await res.json() } catch { /* ignore */ }
    throw new ApiError(res.status, detail)
  }
  return res.json() as Promise<T>
}

export class ApiError extends Error {
  constructor(public status: number, public detail: unknown) {
    super(`API ${status}`)
  }
}

/* Parcours piloté par le back office (#4) + micro-modules attachés (#5). */
export type ParcoursModule = {
  id: number; moduleKey: string; title: string; subtitle: string
  required: boolean; available: boolean; config: Record<string, unknown> | null
  /** Questionnaire déjà rempli : date du dernier envoi, sinon null. */
  answeredAt: string | null
}

/* Formulaire d'étape composé dans le CRM (Paramètres → Formulaires). */
export type FormFieldType = 'text' | 'textarea' | 'choice' | 'multi' | 'bool' | 'number' | 'date' | 'datetime' | 'periode' | 'trimestre' | 'experience' | 'rendezvous'
  /** Calendrier : jusqu'à 3 jours, et pour chacun les moments proposés (les options). */
  | 'dispo'
  /** Titre de section : découpe le questionnaire, n'attend pas de réponse. */
  | 'section'
  /** Photo du candidat : image réduite par le navigateur, rangée sur sa fiche du CRM. */
  | 'photo'
export type FormField = {
  id: number; label: string; ftype: FormFieldType
  /** Valeurs des options, TOUJOURS en français : c'est elles qu'on renvoie (score). */
  options: string[]; required: boolean; help: string
  /** Libellés traduits des options, même ordre que `options` (absent en français). */
  optionLabels?: string[]
}
/** Créneau de rendez-vous encore libre, proposé au candidat. */
export type Slot = {
  id: number; startsAt: string; dayLabel: string; timeLabel: string; durationMin: number; location: string
}
export type FormDef = {
  id: number; name: string; intro: string; fields: FormField[]; slots?: Slot[]
  answers: Record<string, string>; submittedAt: string | null
}
export type ParcoursStep = {
  position: number; name: string; blocking: boolean
  /** Rétro-agenda : durée indicative de l'étape en jours (réglée dans le CRM). */
  durationDays: number | null
  state: 'done' | 'active' | 'locked'; accessible: boolean
  documents: { name: string; required: boolean; received: boolean }[]
  missingRequired: number
  annexes: { id: number; name: string }[]
  modules: ParcoursModule[]
}
export type Parcours = { ready: boolean; closed?: boolean; activeStep?: number; steps: ParcoursStep[] }

/** Documents du projet du candidat : `verrous` = nombre de fichiers par dossier encore fermés (plans : jusqu'à la signature). */
export type FichierProjet = { ref: string; dossier: string; nom: string; mime: string; taille: number; at: string; nouveau: boolean }
export type MesFichiers = { projet: { id: number; nom: string } | null; fichiers: FichierProjet[]; verrous: Record<string, number>; signe?: boolean }
/** Ouvrir / télécharger un fichier du projet (la session du candidat est vérifiée). */
export const urlMonFichier = (ref: string, telecharger = false) => `${BASE}/mes-fichiers/voir?ref=${encodeURIComponent(ref)}${telecharger ? '&dl=1' : ''}`

/** Scénario d'investissement PUBLIÉ de l'implantation du candidat (CRM → portail). */
export type MonImplantation = {
  available: boolean
  nom?: string; ville?: string; publieLe?: string
  investissementTotal?: number; apportExige?: number; pretMarque?: number
  creditMontant?: number; leasingMontant?: number; chargeMensuelle?: number
  tauxEndettement?: number; caAnnuelPlan?: number
}

/** Chatbox candidat ↔ consultant : un message du fil. Les kinds spéciaux
 *  portent le flux de l'agent : dispo_request (chips jours / moments côté
 *  candidat), dispo_reply (sa réponse — le bandeau « À joindre » du CRM),
 *  question (question d'étape posée par l'agent). */
export type ChatMessage = {
  id: number
  sender: 'consultant' | 'candidat'
  senderName: string
  body: string
  kind: 'text' | 'dispo_request' | 'dispo_reply' | 'question'
  createdAt: string
}

export const api = {
  bootstrap: () => req<Bootstrap>('/bootstrap'),

  /** Étape 3 — implantation du candidat : scénario publié par le CRM. */
  maImplantation: () => req<MonImplantation>('/ma-implantation'),
  /** Documents de SON projet (« 📁 Fichiers » du CRM) : visibles, et ce qui reste verrouillé jusqu'à la signature. */
  mesFichiers: () => req<MesFichiers>('/mes-fichiers'),

  /** Chatbox : le fil (l'ouvrir acquitte les messages du consultant). */
  chatList: () => req<{ available: boolean; messages: ChatMessage[] }>('/chat'),
  chatSend: (body: string, kind?: 'dispo_reply') =>
    req<{ available: boolean; messages: ChatMessage[] }>('/chat', { method: 'POST', body: JSON.stringify({ body, ...(kind ? { kind } : {}) }) }),
  /** Badge de la bulle : compteur seul, ne marque rien comme lu. */
  chatUnread: () => req<{ unread: number; available: boolean }>('/chat-unread'),

  parcours: () => req<Parcours>('/parcours'),

  login: (email: string, password: string) =>
    req<{ ok: boolean; candidate: Candidate }>('/login', {
      method: 'POST',
      body: JSON.stringify({ email, password }),
    }),

  logout: () => req<{ ok: boolean }>('/logout', { method: 'POST' }),

  /** Langue choisie par le candidat : enregistrée sur sa fiche CRM (e-mails, SMS). */
  setLang: (lang: Lang) =>
    req<{ ok: boolean; lang: Lang }>('/me/lang', { method: 'POST', body: JSON.stringify({ lang }) }),

  /** Demande de mot de passe : un code à usage unique part par e-mail. */
  forgotPassword: (email: string) =>
    req<{ ok: boolean; message: string }>('/password/forgot', {
      method: 'POST',
      // Avant connexion, le serveur répond dans la langue de l'écran.
      body: JSON.stringify({ email, lang: getLang() }),
    }),

  /**
   * Lien direct reçu par e-mail : le jeton vaut preuve de possession de la
   * boîte, il ouvre la session sans mot de passe. `needsPassword` dit si le
   * compte n'en a pas encore — on proposera alors d'en choisir un.
   */
  linkLogin: (token: string) =>
    req<{ ok: boolean; candidate: Candidate; needsPassword: boolean }>('/password/link', {
      method: 'POST',
      body: JSON.stringify({ token, lang: getLang() }),
    }),

  /** Choix du mot de passe après une connexion par lien (comptes sans mot de passe). */
  choosePassword: (password: string) =>
    req<{ ok: boolean }>('/password/choose', {
      method: 'POST',
      body: JSON.stringify({ password }),
    }),

  /** Code reçu + nouveau mot de passe → connecté dans la foulée. */
  resetPassword: (email: string, code: string, password: string) =>
    req<{ ok: boolean; candidate: Candidate }>('/password/reset', {
      method: 'POST',
      body: JSON.stringify({ email, code, password, lang: getLang() }),
    }),

  submitApplication: (form: Record<string, string>) =>
    req<{ ok: boolean; candidate: Candidate; badge: { code: string; name: string } }>(
      '/application',
      { method: 'POST', body: JSON.stringify(form) },
    ),

  passQuiz: (score: number) =>
    req<{ ok: boolean; earned: boolean; score: number; badge: { code: string; name: string } | null }>(
      '/quiz',
      { method: 'POST', body: JSON.stringify({ score }) },
    ),

  videoProgress: (id: number, progress: number) =>
    req<{ ok: boolean; seen: number }>('/videos/progress', {
      method: 'POST',
      body: JSON.stringify({ id, progress }),
    }),

  book: (slotId: number) =>
    req<{ ok: boolean; booked: string }>('/appointments', {
      method: 'POST',
      body: JSON.stringify({ slot_id: slotId }),
    }),

  form: (id: number) => req<FormDef>(`/forms/${id}`),

  /** `slot` : le créneau retenu, verrouillé par le serveur au moment de l'envoi. */
  submitForm: (id: number, answers: Record<string, string | string[]>, slot?: number) =>
    req<{ ok: boolean; submittedAt: string | null; rendezvous?: string | null }>(`/forms/${id}`, {
      method: 'POST',
      body: JSON.stringify({ answers, ...(slot ? { slot } : {}) }),
    }),

  chooseLocation: (zone: string) =>
    req<{ ok: boolean; zone: string }>('/location-choice', {
      method: 'POST',
      body: JSON.stringify({ zone }),
    }),

  interest: (kind: string, ref: string) =>
    req<{ ok: boolean }>('/interest', {
      method: 'POST',
      body: JSON.stringify({ kind, ref }),
    }),
}
