export interface Candidate {
  id: number
  firstName: string
  lastName: string
  initials: string
  age: number | null
  zone: string
  level: number
  currentStep: number
  completion: number
  appliedOn: string | null
  interlocutor: string
  statusLabel: string
  agendaMeta: string
  profilDone: boolean
  /** Parcours clôturé dans le CRM (abouti ou arrêté). */
  closed: boolean
  /** Clôturé pour abandon : l'espace se referme, les actions sont bloquées. */
  stopped: boolean
  closureReason: string
  /** Langue du candidat (fiche CRM) : l'espace s'affiche dans celle-ci. */
  lang?: 'fr' | 'nl' | 'en'
}

export interface Step {
  position: number
  name: string
  subtitle: string
  isFinal: boolean
  state: 'done' | 'active' | 'future'
}

export interface Badge {
  code: string
  name: string
  icon: string
  position: number
  earned: boolean
  label: string
  requiresN2: boolean
}

export interface Video {
  id: number
  title: string
  duration: string
  thumb: string
  /** Lien réglé dans le CRM (YouTube, Vimeo, .mp4) — vide : rien à ouvrir. */
  url: string
  progress: number
  locked: boolean
  status: string
}

export interface Doc {
  title: string
  meta: string
  status: 'lu' | 'a_lire' | 'signe'
  icon: string
  requiresN2: boolean
  locked: boolean
  legalNote: string | null
}

export interface MapLocation {
  name: string
  type: 'shop' | 'available' | 'target'
  x: number
  y: number
  year: string | null
  note: string | null
  surf: string | null
  dispo: string | null
  loyer: string | null
  bail: string | null
  chal: string | null
}

export interface Opportunity {
  city: string
  spot: string
  /** Code postal de l'emplacement — précise l'adresse (carte, géocodage). */
  zip?: string
  surf: string
  ca: string
  inv: string
  fin: string
  status: string
  kind: 'avail' | 'signed' | 'works' | 'prospect' | 'open'
  photo?: string | null
  /** Cet emplacement est attribué à CE candidat : c'est sa boutique, plus un souhait. */
  retained?: boolean
}

export interface Investor {
  letter: string
  kind: string
  amount: string
  zones: string
}

export interface AgendaSlot { id: number; label: string }
export interface AgendaDay { day: string; times: AgendaSlot[] }
export interface Agenda { days: AgendaDay[]; booked: string | null }

/** Prochain rendez-vous du candidat, planifié par son consultant (CRM). */
export interface Rdv {
  title: string
  when: string      // « mardi 12 août · 10h00 »
  type: string      // Téléphone | Visioconférence | Sur place
  location: string
  host: string
  meetUrl: string
}

export interface Bootstrap {
  candidate: Candidate
  journey: Step[]
  badges: Badge[]
  videos: Video[]
  documents: Doc[]
  locations: MapLocation[]
  opportunities: Opportunity[]
  investors: Investor[]
  agenda: Agenda
  /** Prochain rendez-vous fixé par le consultant dans le CRM (null si aucun). */
  rdv?: Rdv | null
  /** Sections activées/désactivées depuis les paramètres du CRM. */
  sections?: {
    videos: boolean
    badges: boolean
    documents: boolean
    map: boolean
    investors: boolean
    agenda: boolean
  }
  /** Contact affiché sur le tableau de bord (paramètres du CRM). */
  contact?: { email: string; whatsapp: string }
  /** Photos de l'équipe (nom en minuscules → URL), réglées dans le CRM. */
  teamPhotos?: Record<string, string>
}
