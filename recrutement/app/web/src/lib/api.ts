// Relative by default ('./api') so the app works whether it is served at the
// document root or under a per-project subpath (e.g. /espace-candidat/ via an
// Apache Alias). Override with VITE_API_BASE for a cross-origin API.
// Seule la page du questionnaire (#q=) l'appelle : l'espace candidat n'existe plus.
export const API_BASE = (import.meta.env.VITE_API_BASE as string) || './api'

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
