import type { Stage, Candidate, Zone, Phase } from './data'

const BASE = (import.meta.env.VITE_API_BASE as string) || './api'
export type CrmState = {
  stages: Stage[]; candidates: Candidate[]; zones: Zone[]
  /** Compteur des fiches créées hors CRM (page franchise, Meta) — lu, jamais renvoyé. */
  seen?: number
}
export type CrmUser = { name: string; email: string; role: string }
export type Session = { authenticated: boolean; user: CrmUser | null; lier?: string }

export type OppKind = 'avail' | 'dip' | 'signed' | 'works' | 'prospect' | 'open'
export type Opportunity = {
  id: number; position: number; city: string; spot: string; postalCode?: string; surface: string
  revenue: string; investment: string; completion: string; status: string
  kind: OppKind; photo: string | null; archived: number
  /** Candidat retenu : l'emplacement lui est attribué (et archivé pour les autres). */
  assignedCandidateId?: number | null; assignedName?: string; assignedAt?: string
  // Études de marché (PDF) attachées à l'emplacement.
  marketPre?: string | null; marketFull?: string | null; marketCert?: string | null
  // onLanding : proposé dans la liste « Emplacement souhaité » de la page franchise.
  // ready : faux tant que la colonne on_landing manque (voir app/db/schema-reference.sql).
  onLanding?: boolean; ready?: boolean
  // coordonnées pour la carte de la page franchise (migration landing-map.sql).
  lat?: number | null; lng?: number | null; mapReady?: boolean
  /** Zone de développement ou emplacement précis (lui seul a un dossier d'implantation). */
  nature?: 'zone' | 'emplacement'
}

let onUnauthorized: (() => void) | null = null
/** Register a callback fired whenever the API answers 401 (session missing/expired). */
export function setUnauthorizedHandler(fn: (() => void) | null): void { onUnauthorized = fn }

/** fetch wrapper that surfaces a 401 to the registered handler (session expiry). */
export async function apiFetch(path: string, init?: RequestInit): Promise<Response> {
  const r = await fetch(`${BASE}${path}`, { credentials: 'include', ...init })
  if (r.status === 401) onUnauthorized?.()
  return r
}

// ---------------------------------------------------------------------------
// Compteurs du rail commun (17/12/2026)
// ---------------------------------------------------------------------------
/*
 * Ce qui sert et ce qui dort : chaque écran ouvert est compté au registre du cockpit, et le rail s'y déclare. Le
 * navigateur n'a pas la session du cockpit : l'API du CRM relaie (POST /usage/ecran et /usage/rail, lib/usage_relais.php).
 * La mesure ne bloque, ne retarde ni n'affiche rien : `fetch` seul (un refus ne déclenche pas la déconnexion d'apiFetch),
 * ses erreurs sont avalées, rien n'est attendu.
 */
let dernierEcran: string | null = null

/** Compte l'ouverture d'un écran, une fois tant qu'on n'en sort pas (même écran que l'appel précédent : rien). */
export function compterEcran(ecran: string): void {
  if (!ecran || dernierEcran === ecran) return
  dernierEcran = ecran
  try {
    void fetch(`${BASE}/usage/ecran`, { method: 'POST', credentials: 'include', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ecran }) })
      .catch(() => { /* la mesure ne se voit pas */ })
  } catch { /* fetch absent ou refusé : rien */ }
}

/** Oublie le dernier écran compté (déconnexion : la prochaine session recompte l'écran où elle arrive). */
export function oublierEcranCompte(): void { dernierEcran = null }

const CLE_DECLARE = 'rail-declare-recrutement'
let railDeclare = false

function jourLocal(): string {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

/**
 * Déclare les entrées du rail, au plus une fois par jour (localStorage, la clé de rail.js) et jamais deux fois par page.
 * Un échec du réseau ou du serveur (5xx) oublie le jour : la prochaine page redéclare ; un refus (4xx) le garde.
 */
export function declarerRail(entrees: Array<{ id: string; label: string; groupe: string; ecrans?: string[] }>): void {
  if (railDeclare || !entrees.length) return
  const jour = jourLocal()
  let s: Storage | null = null
  try { s = window.localStorage } catch { s = null }
  try {
    if (s?.getItem(CLE_DECLARE) === jour) return
    s?.setItem(CLE_DECLARE, jour)
  } catch { /* stockage plein ou fermé : on déclare quand même, une fois par page */ }
  railDeclare = true
  const oublier = () => { try { s?.removeItem(CLE_DECLARE) } catch { /* rien */ } }
  try {
    void fetch(`${BASE}/usage/rail`, { method: 'POST', credentials: 'include', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ entrees }) })
      .then((r) => { if (r.status >= 500) oublier() }, oublier)
  } catch { oublier() }
}

/** Current session state — whether a consultant is signed in, and who. */
export async function getSession(): Promise<Session> {
  try {
    const r = await fetch(`${BASE}/session`, { credentials: 'include' })
    if (!r.ok) return { authenticated: false, user: null }
    const d = await r.json()
    // Ouverte par la connexion commune de l'appareil (18/12/2026), un compte du CRM peut demander à être relié : `lier`.
    return { authenticated: !!(d && d.authenticated), user: (d && d.user) || null, ...(d && d.lier ? { lier: String(d.lier) } : {}) }
  } catch {
    return { authenticated: false, user: null }
  }
}

/**
 * La connexion commune des consultants (12/12/2026) : le ticket d'une minute que le cockpit pose sur l'adresse
 * (?erp_ticket=…) en ouvrant le Recrutement, échangé contre la session du CRM. Rend le consultant, ou null.
 */
export async function echangerTicket(ticket: string): Promise<CrmUser | { lier: string } | null> {
  try {
    const r = await fetch(`${BASE}/erp/ticket`, { method: 'POST', credentials: 'include', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ticket }) })
    // Un compte du CRM porte déjà cet e-mail : il se relie une fois, par son mot de passe (LoginGate, prop `lier`).
    if (r.status === 409) { const d = await r.json().catch(() => null); return d?.email ? { lier: String(d.email) } : null }
    if (!r.ok) return null
    oublierRevision()
    const d = await r.json()
    return (d && d.user) || null
  } catch { return null }
}

/** L'adresse de la page de connexion commune (cockpit), et si l'e-mail + mot de passe est encore accepté. */
export async function lireConnexionCommune(): Promise<{ url: string | null; telephoneSeule: boolean }> {
  try {
    const r = await fetch(`${BASE}/connexion-commune`, { credentials: 'include' })
    const d = r.ok ? await r.json() : null
    return { url: typeof d?.url === 'string' ? d.url : null, telephoneSeule: !!d?.telephoneSeule }
  } catch { return { url: null, telephoneSeule: false } }
}

/** Sign in with a consultant account. Returns the user on success, null otherwise. */
export async function login(email: string, password: string): Promise<CrmUser | null> {
  try {
    const r = await fetch(`${BASE}/login`, {
      method: 'POST',
      credentials: 'include',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email, password }),
    })
    if (!r.ok) return null
    oublierRevision()
    const d = await r.json()
    return (d && d.user) || { name: '', email, role: 'consultant' }
  } catch {
    return null
  }
}

/** Étape 1 du mot de passe oublié : demander un code par e-mail. La réponse est
 *  volontairement la même que le compte existe ou non — le serveur ne dit jamais
 *  quelles adresses correspondent à un consultant. */
export async function requestPasswordCode(email: string): Promise<{ ok: boolean; message?: string }> {
  try {
    const r = await fetch(`${BASE}/password/forgot`, {
      method: 'POST',
      credentials: 'include',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email }),
    })
    const d = await r.json().catch(() => null)
    return { ok: r.ok, message: (d && d.message) || undefined }
  } catch {
    return { ok: false }
  }
}

/** Étape 2 : code reçu par e-mail + nouveau mot de passe. Le serveur connecte
 *  le consultant dans la foulée. */
export async function resetPassword(email: string, code: string, password: string): Promise<{ ok: boolean; user?: CrmUser; error?: string }> {
  try {
    const r = await fetch(`${BASE}/password/reset`, {
      method: 'POST',
      credentials: 'include',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email, code, password }),
    })
    const d = await r.json().catch(() => null)
    if (r.ok) { oublierRevision(); return { ok: true, user: (d && d.user) || undefined } }
    return { ok: false, error: (d && d.error) || 'error' }
  } catch {
    return { ok: false, error: 'network' }
  }
}

/** Drop the consultant session. */
export async function logout(): Promise<void> {
  try {
    await fetch(`${BASE}/logout`, { method: 'POST', credentials: 'include' })
  } catch {
    /* ignore — the UI returns to the login screen regardless */
  }
}

export type SearchType = 'candidat' | 'note' | 'mail' | 'rdv' | 'rappel' | 'reponse' | 'document' | 'modele' | 'etape' | 'questionnaire'
  | 'emplacement' | 'implantation' | 'agence' | 'legal' | 'newsletter' | 'countdown' | 'campagne' | 'fichier' | 'lead' | 'expansion' | 'formateur'
/** Un résultat de la recherche globale (`lib/recherche.php`) : `lien` = `#/…` (ou `impl:<id>`), `cand` = la fiche à ouvrir. */
export type SearchResult = { type: SearchType; title: string; sub: string; extrait: string; lien: string; cand: string; ref: string }
export async function globalSearch(q: string): Promise<{ results: SearchResult[]; plus: Record<string, boolean> }> {
  try {
    const r = await apiFetch('/search?q=' + encodeURIComponent(q))
    if (!r.ok) return { results: [], plus: {} }
    const d = await r.json().catch(() => null)
    return { results: Array.isArray(d?.results) ? d.results : [], plus: d?.plus && typeof d.plus === 'object' ? d.plus : {} }
  } catch { return { results: [], plus: {} } }
}

// Révision de l'état renvoyée par le serveur à chaque lecture. On la lui
// retourne à l'enregistrement : s'il l'a fait évoluer entre-temps (un autre
// consultant a sauvegardé), il refuse l'écriture (409) au lieu d'écraser son
// travail. Gardée ici plutôt que dans l'état React : c'est une donnée de
// transport, pas d'affichage.
let stateRev: number | null = null
// Compteur des fiches NOUVELLES arrivées hors CRM (page franchise, formulaire
// Meta). Elles n'avancent plus `stateRev` — elles ne peuvent rien écraser, il
// n'y a pas lieu de faire échouer la sauvegarde d'un onglet ouvert — mais
// « rien de neuf » doit tenir compte d'elles, sinon l'onglet ne les verrait
// jamais. Lu seulement : l'enregistrement ne l'envoie pas (le serveur ne
// juge un conflit que sur la révision).
let stateSeen: number | null = null

/** Révision d'état connue par ce navigateur (monotone). */
export function currentStateRev(): number | null { return stateRev }
/**
 * Nouvelle session (connexion après déconnexion ou expiration, sans
 * rechargement de la page) : on repart sans révision ni compteur.
 *
 * Gardés, ils faisaient répondre « rien de neuf » à la PREMIÈRE lecture de
 * la session — que l'écran prend pour un échec : il ne débloque alors jamais
 * la sauvegarde automatique, et tout ce qui se saisit ensuite se perd au
 * rechargement, sans un mot. Aucune écriture ne part entre-temps : la
 * sauvegarde reste bloquée jusqu'à cette première lecture complète.
 */
function oublierRevision(): void { stateRev = null; stateSeen = null }

export type SaveStateResult = { ok: true } | { ok: false; stale: boolean }

/** `unchanged` : le serveur a la même révision que nous, il n'a rien renvoyé —
 *  l'appelant garde l'état qu'il a déjà. */
export const STATE_UNCHANGED = Symbol('state-unchanged')
/** `complet` : relire tout l'état sans annoncer la révision (le serveur ne répond pas « inchangé ») — la bascule du Suivi
 *  franchisé ajoute le n° des fiches sans faire avancer la révision. */
export async function getState(complet = false): Promise<CrmState | null | typeof STATE_UNCHANGED> {
  try {
    // On annonce la révision détenue : un rafraîchissement de focus qui ne
    // rapporte rien coûte alors quelques octets au lieu de tout l'état.
    // `seen` ne part qu'avec `rev` : seul, il ne permet pas au serveur de
    // répondre « rien de neuf ». Inconnu (serveur plus ancien) = révision seule.
    const annonceVu = !complet && stateRev != null && stateSeen != null
    const q = !complet && stateRev != null ? `?rev=${stateRev}` + (annonceVu ? `&seen=${stateSeen}` : '') : ''
    const r = await apiFetch('/state' + q)
    if (!r.ok) return null
    const d = await r.json()
    if (d && d.unchanged) {
      // « Rien de neuf » ne prouve qu'on détient les fiches que si on a
      // annoncé notre compteur : répondu sur la seule révision, il ne dit
      // rien des fiches arrivées depuis — l'adopter les cacherait pour de bon.
      if (annonceVu && typeof d.seen === 'number' && d.seen >= (stateSeen as number)) stateSeen = d.seen
      return STATE_UNCHANGED
    }
    if (!d || !Array.isArray(d.stages) || !Array.isArray(d.candidates)) return null
    // Instantané plus ancien que celui qu'on a déjà affiché : une lecture
    // partie avant une autre revient après elle. À révision égale, seul le
    // compteur les distingue — appliquée, elle retirerait de l'écran la fiche
    // arrivée entre-temps, et « rien de neuf » l'y laisserait absente.
    if (typeof d.seen === 'number' && stateSeen != null && d.seen < stateSeen) return STATE_UNCHANGED
    // Compteur MONOTONE, et adopté seulement avec un instantané que l'écran
    // appliquera : une révision plus ancienne est écartée par l'appelant
    // (applyServerState) — en retenir le compteur ferait croire vues des
    // fiches jamais affichées.
    const revPerimee = typeof d.rev === 'number' && stateRev != null && d.rev < stateRev
    if (typeof d.seen === 'number' && !revPerimee) stateSeen = d.seen
    // normalise docState: server may send {} as object
    d.candidates.forEach((c: Candidate) => { if (!c.docState || Array.isArray(c.docState)) c.docState = {} })
    // Révision MONOTONE : une lecture partie AVANT un de nos propres
    // enregistrements peut revenir APRÈS lui avec une révision plus ancienne.
    // La laisser écraser `stateRev` ferait repartir la prochaine sauvegarde
    // avec un numéro périmé → faux conflit 409. On ne recule jamais.
    if (typeof d.rev === 'number' && (stateRev == null || d.rev >= stateRev)) stateRev = d.rev
    return d as CrmState
  } catch {
    return null
  }
}

// Les opportunités vivent hors de /state : elles appartiennent au portail
// (crm_cd_opportunities) et se mettent à jour une par une.
export async function getOpportunities(): Promise<Opportunity[]> {
  try {
    const r = await fetch(`${BASE}/opportunities`, { credentials: 'include' })
    if (!r.ok) return []
    const d = await r.json()
    return Array.isArray(d?.opportunities) ? d.opportunities : []
  } catch {
    return []
  }
}


export async function saveState(state: CrmState): Promise<SaveStateResult> {
  try {
    const r = await apiFetch('/state', {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ ...state, rev: stateRev }),
    })
    // 409 : quelqu'un d'autre a enregistré depuis notre lecture. On ne met PAS
    // à jour la révision — tant que l'utilisateur n'a pas rechargé, toute
    // nouvelle tentative doit échouer plutôt que d'effacer le travail de l'autre.
    if (r.status === 409) return { ok: false, stale: true }
    if (!r.ok) return { ok: false, stale: false }
    const d = await r.json().catch(() => null)
    if (typeof d?.rev === 'number') stateRev = d.rev
    return { ok: true }
  } catch {
    return { ok: false, stale: false }
  }
}

// ---- Formulaires du parcours (crm_forms / crm_form_fields) ----
// Un formulaire = une liste de questions, rattachable à une étape via le
// micro-module « Questionnaire ». Enregistré en bloc, comme les étapes.
export type FormFieldType = 'text' | 'textarea' | 'choice' | 'multi' | 'bool' | 'number' | 'date' | 'datetime' | 'periode' | 'trimestre' | 'experience' | 'rendezvous' | 'dispo' | 'section' | 'photo'
export const FORM_FIELD_TYPES: { value: FormFieldType; label: string; hint: string }[] = [
  { value: 'text', label: 'Texte court', hint: 'une ligne' },
  { value: 'textarea', label: 'Texte long', hint: 'plusieurs lignes' },
  { value: 'choice', label: 'Choix unique', hint: 'une seule réponse parmi la liste' },
  { value: 'multi', label: 'Choix multiple', hint: 'plusieurs réponses possibles' },
  { value: 'bool', label: 'Oui / Non', hint: '' },
  { value: 'number', label: 'Nombre', hint: 'montant, durée…' },
  { value: 'date', label: 'Date', hint: '' },
  { value: 'datetime', label: 'Date et heure', hint: 'un jour ET une heure — ex. journée d\'immersion' },
  { value: 'periode', label: 'Période (de … à …)', hint: 'deux mois, début et fin' },
  { value: 'trimestre', label: 'Trimestre', hint: 'disponibilité : T1 2026, T2 2026…' },
  { value: 'experience', label: 'Parcours professionnel', hint: 'expériences : période, poste, responsabilités — 3 max' },
  { value: 'rendezvous', label: 'Rendez-vous', hint: 'le candidat choisit un de vos créneaux ouverts' },
  { value: 'dispo', label: 'Disponibilités (calendrier + moments)', hint: "jusqu'à 3 jours, et pour chacun les moments proposés — un rappel est posé au premier" },
  { value: 'section', label: 'Titre de section', hint: "découpe le questionnaire — ce n'est pas une question" },
  { value: 'photo', label: 'Photo du candidat', hint: 'prise avec son téléphone ou choisie dans ses fichiers — elle se range sur sa fiche' },
]
/** Moments proposés d'office à une question « Disponibilités » (modifiables). */
export const DISPO_MOMENTS = ['Matin (9 h – 12 h)', 'Midi (12 h – 14 h)', 'Après-midi (14 h – 17 h)', 'Soir (17 h – 20 h)']

export type FormField = {
  id?: number; label: string; ftype: FormFieldType; options: string[]; required: boolean; help: string
  /** Pondération { réponse : points } — champs à choix uniquement. */
  points?: Record<string, number>
}
export type CrmForm = { id: number; position: number; name: string; intro: string; archived: boolean; fields: FormField[]; createdBy?: string; createdAt?: string }

/* --- Rattachement des fiches à leur emplacement (socle du wizard) --- */
export type LienOpp = { id: number; nom: string; zone: string; oppId: number; emplacement: string; regle: string }
export type LienAmbigu = { id: number; nom: string; zone: string; choix: { oppId: number; emplacement: string }[] }
export type LienOrphelin = { id: number; nom: string; zone: string; raison: string }
export type RapportLiens = {
  applique: boolean; lies: LienOpp[]; ambigus: LienAmbigu[]; orphelins: LienOrphelin[]; deja: number
}

/** `apply = false` simule sans rien écrire ; `true` applique les seules certaines. */
export async function linkCandidatesToOpps(apply = false): Promise<RapportLiens | null> {
  try {
    const r = await apiFetch('/candidates/link-opps', apply ? { method: 'POST' } : undefined)
    if (!r.ok) return null
    const d = await r.json()
    return {
      applique: !!d?.applique,
      lies: Array.isArray(d?.lies) ? d.lies : [],
      ambigus: Array.isArray(d?.ambigus) ? d.ambigus : [],
      orphelins: Array.isArray(d?.orphelins) ? d.orphelins : [],
      deja: Number(d?.deja ?? 0),
    }
  } catch { return null }
}

export async function listForms(includeArchived = false): Promise<CrmForm[]> {
  try {
    const r = await apiFetch('/forms' + (includeArchived ? '?all=1' : ''))
    if (!r.ok) return []
    const d = await r.json()
    return Array.isArray(d?.forms) ? d.forms : []
  } catch { return [] }
}
export async function saveForm(id: number | null, data: Partial<CrmForm>): Promise<CrmForm | null> {
  try {
    const r = id == null
      ? await apiFetch('/forms', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
      : await apiFetch(`/forms/${id}`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return d?.form ?? null
  } catch { return null }
}
/** Renvoie null si tout va bien, sinon le message expliquant le refus. */
export async function deleteForm(id: number): Promise<string | null> {
  try {
    const r = await apiFetch(`/forms/${id}`, { method: 'DELETE' })
    if (r.ok) return null
    const d = await r.json().catch(() => null)
    return (d && d.message) || 'Suppression impossible.'
  } catch { return 'Connexion impossible.' }
}

/** Réponses d'un candidat aux formulaires du parcours, groupées par formulaire. */
export type FormAnswerSet = {
  formId: number; formName: string; submittedAt: string
  answers: { label: string; value: string; ftype: string }[]
}
export async function listFormAnswers(email: string): Promise<FormAnswerSet[]> {
  if (!email) return []
  try {
    const r = await apiFetch('/forms/answers?email=' + encodeURIComponent(email))
    if (!r.ok) return []
    const d = await r.json()
    return Array.isArray(d?.answers) ? d.answers : []
  } catch { return [] }
}

/* --- Contacts / candidats : vérifier la répartition ---------------------- */
export type PersonEcart = { id: number; name: string; email: string; stageIdx: number; from: 'contact' | 'candidat'; to: 'contact' | 'candidat' }
export type ReconcileReport = { basculeIdx: number; basculeName: string; checked: number; ecarts: PersonEcart[] }
/** `apply` false = simple constat, rien n'est modifié côté serveur. */
export async function reconcilePersons(apply = false): Promise<ReconcileReport | null> {
  try {
    const r = await apiFetch('/candidates/reconcile', apply ? { method: 'POST' } : undefined)
    if (!r.ok) return null
    return await r.json() as ReconcileReport
  } catch { return null }
}


/** Résultat d'une saisie : l'erreur éventuelle, et le score du questionnaire
 *  quand il est pondéré (`tier` vide = aucune question ne rapporte de points). */
export type FillResult = { error: string | null; score: number; tier: string; applied: boolean }

/** Saisie des réponses PAR LE CONSULTANT (entretien téléphonique) : mêmes
 *  règles que l'espace candidat, même table côté serveur — la réponse vaut
 *  « répondu » partout, et le questionnaire est pondéré comme s'il avait été
 *  rempli en ligne (le classement suit les réponses, pas le canal). */
export async function fillFormAnswers(formId: number, email: string, answers: Record<string, string | string[]>): Promise<FillResult> {
  const ko = (m: string): FillResult => ({ error: m, score: 0, tier: '', applied: false })
  try {
    const r = await apiFetch(`/forms/${formId}/fill`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ email, answers }) })
    const d = await r.json().catch(() => null)
    if (!r.ok) return ko((d && d.message) || 'Enregistrement impossible pour le moment.')
    return { error: null, score: Number(d?.score ?? 0), tier: String(d?.tier ?? ''), applied: !!d?.applied }
  } catch { return ko('Connexion impossible.') }
}

/** Couples (email, formulaire) déjà remplis — pastilles du Suivi candidats. */
/** Un formulaire rempli : quand (dernière réponse) et lequel. Clé de la table : « email|formId ». */
/** Leads → « Réponses & tri » : par adresse, les trois réponses Facebook en codes
 *  (d démarche · i investir · m motivation, `lead_reponses_norm`) et ce que le
 *  questionnaire du CRM dit de ses moyens. `brut` = [question, réponse] lisibles. */
export type LeadReponses = {
  email: string; form?: string; at?: string; cp?: string
  d: '' | 'bientot' | 'echanger' | 'reflexion' | 'rien'
  i: '' | 'pret' | 'cond' | 'tard' | 'non'
  m: '' | 'creer' | 'local' | 'concept' | 'decouvrir'
  brut: Partial<Record<'d' | 'i' | 'm', [string, string]>>
  fonds?: string; proprio?: string; echeance?: string; activite?: string; questAt?: string
}
export async function listLeadsReponses(): Promise<LeadReponses[] | null> {
  try {
    const r = await apiFetch('/leads/reponses')
    if (!r.ok) return null
    const d = await r.json()
    return Array.isArray(d?.leads) ? d.leads.map((l: LeadReponses) => ({ ...l, brut: l.brut && !Array.isArray(l.brut) ? l.brut : {} })) : null
  } catch { return null }
}
export type ReponseForm = { formId: number; at: string; nom: string }
export async function listAnsweredForms(): Promise<Map<string, ReponseForm>> {
  try {
    const r = await apiFetch('/forms/answered')
    if (!r.ok) return new Map()
    const d = await r.json()
    const out = new Map<string, ReponseForm>()
    if (Array.isArray(d?.answered)) d.answered.forEach((a: { email: string; formId: number; at?: string; nom?: string }) =>
      out.set(`${String(a.email).toLowerCase()}|${a.formId}`, { formId: Number(a.formId), at: String(a.at ?? ''), nom: String(a.nom ?? '') }))
    return out
  } catch { return new Map() }
}

// ---- Campagnes marketing (crm_campaigns) ----
// Vivent hors de /state : gérées une par une par leurs propres endpoints.
export type Campaign = {
  id: number; position?: number; name: string; ctype: string; platform: string
  startDate: string; endDate: string; spend: number
  /** Emplacements (magasins) de la campagne — une campagne peut en viser plusieurs. */
  emplacementId?: number | null
  emplacementIds?: number[]
  /** ID de la campagne dans Ads Manager ('' = aucun) : c'est par lui qu'un lead
   *  Facebook / Instagram retrouve sa campagne, donc son emplacement. */
  metaCampaignId?: string
  createdBy?: string; createdAt?: string
}

/* ---- Analyse de localisation d'une campagne ---- */
export type GeoStore = { id: number; name: string; city: string; address: string; zip: string; province: string; lat: number | null; lng: number | null }
export type GeoCandidate = {
  name: string; zone: string; zip: string; province: string
  lat: number | null; lng: number | null; distanceKm: number | null
  /** Magasin de rattachement (zone souhaitée, sinon le plus proche). */
  storeId?: number | null
  /** Étape atteinte (badge « x/y » avec stageCount). */
  stageIdx?: number
  /** Micro-modules demandés jusqu'à l'étape atteinte : remplis / total (null si aucun). */
  modules?: { done: number; total: number } | null
  status: 'actif' | 'converti' | 'arrêté'; createdAt: string; geocoded: boolean
}
export type GeoCampaign = { campaign: Campaign; store: GeoStore | null; stores: GeoStore[]; candidates: GeoCandidate[]; stageCount: number; pending: number }
export async function fetchGeoCampaign(id: number): Promise<GeoCampaign | null> {
  try {
    const r = await apiFetch(`/geo/campaign/${id}`)
    if (!r.ok) return null
    return await r.json() as GeoCampaign
  } catch { return null }
}
export async function listCampaigns(): Promise<Campaign[]> {
  try {
    const r = await apiFetch('/campaigns')
    if (!r.ok) return []
    const d = await r.json()
    return Array.isArray(d?.campaigns) ? d.campaigns : []
  } catch { return [] }
}
/** Résultat d'un enregistrement de campagne.
 *  · `rattaches` / `laisses` : leads déjà reçus, restés « En attente », qui
 *    viennent de rejoindre `rattacheA` — ou qui y restent, leur réponse (ou
 *    leur ville) désignant un autre lieu. Seulement quand CET enregistrement
 *    fait de la campagne celle d'UN emplacement, ou qu'elle en reprend une autre.
 *  · `repris` / `absorbed` : leads repris de la campagne `absorbed`, retirée.
 *  · refus : `message` lisible et, pour un ID Facebook déjà relié ailleurs,
 *    `conflict` — `absorbable` : elle peut être reprise ici (`absorbCampaignId`). */
export type CampaignConflict = { id: number; name: string; leads: number; absorbable: boolean }
export type CampaignSave = {
  campaign: Campaign | null; rattaches: string[]; laisses: string[]; rattacheA: string
  repris: number; absorbed: number | null; message?: string; conflict?: CampaignConflict
}
const noms = (v: unknown): string[] => (Array.isArray(v) ? v.filter((x): x is string => typeof x === 'string') : [])
export async function saveCampaign(id: number | null, data: Partial<Campaign> & { absorbCampaignId?: number }): Promise<CampaignSave> {
  const vide: CampaignSave = { campaign: null, rattaches: [], laisses: [], rattacheA: '', repris: 0, absorbed: null }
  try {
    const r = id == null
      ? await apiFetch('/campaigns', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
      : await apiFetch(`/campaigns/${id}`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
    const d = await r.json().catch(() => null)
    if (!r.ok) {
      const k = d?.conflict
      return {
        ...vide, message: typeof d?.message === 'string' ? d.message : undefined,
        conflict: k && Number(k.id) > 0 ? { id: Number(k.id), name: String(k.name ?? ''), leads: Number(k.leads) || 0, absorbable: !!k.absorbable } : undefined,
      }
    }
    return {
      campaign: (d && d.campaign) || null, rattaches: noms(d?.rattaches), laisses: noms(d?.laisses),
      rattacheA: typeof d?.rattacheA === 'string' ? d.rattacheA : '',
      repris: Number(d?.repris) || 0, absorbed: Number(d?.absorbed) > 0 ? Number(d.absorbed) : null,
    }
  } catch { return vide }
}
export async function deleteCampaign(id: number): Promise<boolean> {
  try { const r = await apiFetch(`/campaigns/${id}`, { method: 'DELETE' }); return r.ok } catch { return false }
}

// ---- Candidat saisi manuellement (crm_candidates) ----
// Écrit directement en base (hors cycle /state) : le serveur pose is_manual,
// created_by et created_at. Renvoie la fiche créée, prête à insérer en mémoire.
/** Renomme un candidat : la fiche ET ses rattachements (rendez-vous,
 *  messages, documents) suivent — le nom est leur clé. La révision d'état
 *  renvoyée évite un faux conflit sur l'enregistrement suivant. */
export async function renameCandidate(data: { oldName: string; newName: string; firstName: string; lastName: string }): Promise<true | string> {
  const echec = 'Renommage impossible — vérifiez la connexion.'
  try {
    const r = await apiFetch('/candidates/rename', {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data),
    })
    const d = await r.json().catch(() => null)
    // Basculé : le Suivi franchisé (cockpit) a refusé (homonyme) ou ne répond pas — son message dit pourquoi.
    if (!r.ok) return typeof d?.message === 'string' && d.message ? d.message : echec
    if (typeof d?.rev === 'number' && (stateRev == null || d.rev >= stateRev)) stateRev = d.rev
    return true
  } catch { return echec }
}

/* ---- Photo du candidat (questionnaire ou déposée depuis la fiche) ---------
 * Donnée personnelle : servie par une route qui exige la session. `v` = sa
 * date de dépôt (`photoAt`), pour que le navigateur ne garde pas l'ancienne. */
export const urlPhotoCandidat = (nom: string, v: string) => `${BASE}/candidates/photo?nom=${encodeURIComponent(nom)}&v=${encodeURIComponent(v)}`

/** Dépose (ou remplace) la photo d'une fiche ; rend sa date, ou l'erreur à dire. */
export async function deposerPhotoCandidat(nom: string, data: string): Promise<{ at: string } | { error: string }> {
  try {
    const r = await apiFetch('/candidates/photo', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ nom, data }) })
    const d = await r.json().catch(() => null)
    if (!r.ok || !d?.ok) return { error: d?.message || "La photo n'a pas pu être enregistrée." }
    return { at: String(d.at || new Date().toISOString()) }
  } catch { return { error: "La photo n'a pas pu être envoyée — vérifiez la connexion." } }
}

export async function retirerPhotoCandidat(nom: string): Promise<boolean> {
  try { const r = await apiFetch(`/candidates/photo?nom=${encodeURIComponent(nom)}`, { method: 'DELETE' }); return r.ok } catch { return false }
}

/** Réduit une image à `max` px sur son plus grand côté, en JPEG (une photo de téléphone pèse 3 à 8 Mo). */
export function reduirePhoto(file: File, max = 1280): Promise<string> {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file)
    const img = new Image()
    img.onload = () => {
      try {
        const k = Math.min(1, max / Math.max(img.naturalWidth || 1, img.naturalHeight || 1))
        const w = Math.max(1, Math.round(img.naturalWidth * k)), h = Math.max(1, Math.round(img.naturalHeight * k))
        const cv = document.createElement('canvas')
        cv.width = w; cv.height = h
        const ctx = cv.getContext('2d')
        if (!ctx) throw new Error('canvas')
        ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, w, h)
        ctx.drawImage(img, 0, 0, w, h)
        resolve(cv.toDataURL('image/jpeg', 0.85))
      } catch (e) { reject(e) } finally { URL.revokeObjectURL(url) }
    }
    img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('image')) }
    img.src = url
  })
}

/** Effacement RGPD d'un candidat (administrateur) : `blocages` non vide = rien
 *  ne peut partir ; `efface` = libellé → nombre d'éléments ; `manuel` = ce qui
 *  reste à faire hors du CRM. */
export type EffacementBilan = {
  ok: boolean; applique: boolean; error?: string | null; message?: string
  candidat?: { nom: string; email: string; fiches: number }
  blocages: string[]; efface: Record<string, number>; manuel: string[]; rev?: number
}
async function effacementAppel(method: 'GET' | 'POST', email: string, name: string): Promise<EffacementBilan> {
  const vide: EffacementBilan = { ok: false, applique: false, blocages: [], efface: {}, manuel: [] }
  try {
    const r = method === 'GET'
      ? await apiFetch('/candidates/erase?' + new URLSearchParams({ email, name }).toString())
      : await apiFetch('/candidates/erase', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ email, name }) })
    const d = await r.json().catch(() => null)
    if (!d) return { ...vide, error: `HTTP ${r.status}`, message: r.status === 403 ? 'Réservé à un administrateur.' : `Réponse inattendue du serveur (HTTP ${r.status}).` }
    if (d.error === 'forbidden') return { ...vide, error: 'forbidden', message: 'Réservé à un administrateur.' }
    // La révision a avancé avec l'effacement : on l'adopte, sinon la
    // sauvegarde suivante de CET onglet serait refusée (409).
    if (typeof d.rev === 'number' && (stateRev == null || d.rev >= stateRev)) stateRev = d.rev
    return { ...vide, ...d, blocages: d.blocages ?? [], efface: d.efface ?? {}, manuel: d.manuel ?? [] }
  } catch { return { ...vide, error: 'network', message: 'Connexion impossible.' } }
}
export const simulerEffacement = (email: string, name: string) => effacementAppel('GET', email, name)
export const effacerCandidat = (email: string, name: string) => effacementAppel('POST', email, name)

/** « Remettre le dossier au DIP » (administrateur) : ce qui partirait, puis le geste. */
export type RemiseDip = {
  ok: boolean; applique?: boolean; error?: string | null; message?: string
  tout?: boolean; dip?: number; etapeDip?: string; cible?: number; stageIdx?: number; closed?: boolean
  documents: { id: number; nom: string; etape: string; le: string }[]; documentsGardes?: number
  valeurs: { cle: string; libelle: string }[]
  countdown: { id: number; nom: string; ouverture: string; points: number; appareils: number } | null
  docusign: string[]; reste: string[]
  /** Basculé : la fiche est passée au Suivi franchisé, le cockpit retire son dossier (countdown, formation…). */
  suiviFranchise?: boolean
  /** Basculée et appliquée : la révision d'état avancée par le serveur (adoptée par remiseDipAppel). */
  rev?: number
}
async function remiseDipAppel(method: 'GET' | 'POST', name: string, tout: boolean): Promise<RemiseDip> {
  const vide: RemiseDip = { ok: false, documents: [], valeurs: [], countdown: null, docusign: [], reste: [] }
  try {
    const r = method === 'GET'
      ? await apiFetch('/candidates/remise-dip?' + new URLSearchParams({ name, tout: tout ? '1' : '0' }).toString())
      : await apiFetch('/candidates/remise-dip', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ name, tout }) })
    const d = await r.json().catch(() => null)
    if (!d) return { ...vide, error: `HTTP ${r.status}`, message: r.status === 403 ? 'Réservé à un administrateur.' : `Réponse inattendue du serveur (HTTP ${r.status}).` }
    if (d.error === 'forbidden') return { ...vide, error: 'forbidden', message: 'Réservé à un administrateur.' }
    // Basculée, la remise a avancé la révision (la fiche est réécrite côté serveur) : on l'adopte, sinon la sauvegarde
    // suivante de CET onglet serait refusée (409).
    if (typeof d.rev === 'number' && (stateRev == null || d.rev >= stateRev)) stateRev = d.rev
    return { ...vide, ...d, documents: d.documents ?? [], valeurs: d.valeurs ?? [], countdown: d.countdown ?? null, docusign: d.docusign ?? [], reste: d.reste ?? [] }
  } catch { return { ...vide, error: 'network', message: 'Connexion impossible.' } }
}
export const simulerRemiseDip = (name: string, tout: boolean) => remiseDipAppel('GET', name, tout)
export const remettreAuDip = (name: string, tout: boolean) => remiseDipAppel('POST', name, tout)

/** « Recommencer le parcours — tout effacer » (administrateur) : ce qui partirait, puis le geste. */
export type Recommencer = {
  ok: boolean; applique?: boolean; error?: string | null; message?: string; rev?: number
  candidat?: { nom: string; email: string }; etape?: number; nomEtape?: string; etape1?: string; closed?: boolean
  efface: Record<string, number>; restent: string[]; blocages: string[]
}
async function recommencerAppel(method: 'GET' | 'POST', name: string): Promise<Recommencer> {
  const vide: Recommencer = { ok: false, efface: {}, restent: [], blocages: [] }
  try {
    const r = method === 'GET'
      ? await apiFetch('/candidates/recommencer?' + new URLSearchParams({ name }).toString())
      : await apiFetch('/candidates/recommencer', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ name }) })
    const d = await r.json().catch(() => null)
    if (!d) return { ...vide, error: `HTTP ${r.status}`, message: r.status === 403 ? 'Réservé à un administrateur.' : `Réponse inattendue du serveur (HTTP ${r.status}).` }
    if (d.error === 'forbidden') return { ...vide, error: 'forbidden', message: 'Réservé à un administrateur.' }
    // La révision rendue n'est PAS adoptée : l'écran relit tout l'état (la fiche, ses
    // annotations ont changé côté serveur) — l'adopter ferait répondre « inchangé ».
    return { ...vide, ...d, efface: d.efface ?? {}, restent: d.restent ?? [], blocages: d.blocages ?? [] }
  } catch { return { ...vide, error: 'network', message: 'Connexion impossible.' } }
}
export const simulerRecommencer = (name: string) => recommencerAppel('GET', name)
export const recommencerParcours = (name: string) => recommencerAppel('POST', name)

export async function createCandidate(data: {
  firstName: string; lastName: string; email?: string; phone?: string; postalCode?: string; localite?: string
  leadStatus?: string; source?: string; campaignId?: number | null
  zone?: string; stageIdx?: number; notes?: string; createdAt?: string
  gender?: string; ageBracket?: string; priority?: string; lang?: 'fr' | 'nl' | 'en'
}): Promise<Candidate | null> {
  try {
    const r = await apiFetch('/candidates', {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data),
    })
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    const c = d && d.candidate
    if (!c) return null
    // La création écrit directement en base et incrémente la révision d'état ;
    // on adopte la nouvelle valeur pour que NOTRE prochain enregistrement ne se
    // fasse pas rejeter (409) par notre propre création.
    if (typeof d.rev === 'number' && (stateRev == null || d.rev >= stateRev)) stateRev = d.rev
    if (!c.docState || Array.isArray(c.docState)) c.docState = {}
    return c as Candidate
  } catch { return null }
}

/* ---- Priorités A/B/C/D + rappels internes -------------------------------- */
/** Champs d'un modèle de priorité que le métier peut ajuster. */
export type PriorityTierEdit = {
  label: string; action: string; amount: number; repeat: boolean
  documentId: number; formId: number; mailSubject: string; mailBody: string; mailTrigger: string
}
export type Reminder = {
  id: number; candidate: string; dueAt: string; reason: string; priority: string
  /** Localisation souhaitée du candidat, figée à la création du rappel. */
  zone: string
  createdBy: string; createdAt: string
  /** Un e-mail de priorité est prévu et pas encore envoyé à ce candidat. */
  mailPending: boolean
}

export async function listReminders(): Promise<Reminder[]> {
  try {
    const r = await apiFetch('/reminders')
    if (!r.ok) return []
    const d = await r.json()
    return Array.isArray(d?.reminders) ? d.reminders : []
  } catch { return [] }
}
/** Pose un rappel daté à la main (suite d'étape) et renvoie la file à jour. */
export async function createReminder(candidate: string, dueAt: string, reason: string): Promise<Reminder[] | null> {
  try {
    const r = await apiFetch('/reminders', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ candidate, dueAt, reason }),
    })
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return Array.isArray(d?.reminders) ? d.reminders : []
  } catch { return null }
}
/** Marque un rappel comme traité et renvoie la file restante. */
export async function reminderDone(id: number): Promise<Reminder[] | null> {
  try {
    const r = await apiFetch(`/reminders/${id}/done`, { method: 'POST' })
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return Array.isArray(d?.reminders) ? d.reminders : []
  } catch { return null }
}

// ---- Micro-modules attachés aux étapes (crm_stage_modules) — socle #5 ----
// Chaque micro-module fera l'objet d'un développement spécifique : ce socle gère
// l'attache à une étape, son libellé et sa configuration (JSON libre).
export type StageModuleKey = 'documents' | 'questionnaire' | 'validation' | 'taches' | 'investissement' | 'formation' | 'autre'
export const STAGE_MODULE_KINDS: { value: StageModuleKey; label: string; icon: string; hint: string }[] = [
  { value: 'documents', label: 'Documents', icon: '📄', hint: 'Pièces à fournir ou à consulter' },
  { value: 'questionnaire', label: 'Questionnaire', icon: '📝', hint: 'Formulaire à compléter par le candidat' },
  { value: 'validation', label: 'Validation', icon: '✅', hint: 'Accord/contrôle à donner avant de poursuivre' },
  { value: 'taches', label: 'Tâches', icon: '🗒', hint: 'Liste d’actions à réaliser' },
  { value: 'investissement', label: 'Investissement', icon: '💶', hint: 'Simulation et plan de financement' },
  { value: 'formation', label: 'Formation', icon: '🎓', hint: 'Parcours de formation associé' },
  { value: 'autre', label: 'Autre', icon: '🧩', hint: 'Module spécifique' },
]
export const stageModuleKind = (k: string) => STAGE_MODULE_KINDS.find((x) => x.value === k) ?? STAGE_MODULE_KINDS[STAGE_MODULE_KINDS.length - 1]

export type StageModule = {
  id: number; stageIdx: number; position: number; moduleKey: StageModuleKey
  title: string; subtitle: string; config: Record<string, unknown> | null
  required: boolean; enabled: boolean
}
export async function listStageModules(): Promise<StageModule[]> {
  try { const r = await apiFetch('/stage-modules'); if (!r.ok) return []; const d = await r.json(); return Array.isArray(d?.modules) ? d.modules : [] } catch { return [] }
}
export async function saveStageModule(id: number | null, data: Partial<StageModule>): Promise<StageModule | null> {
  try {
    const r = id == null
      ? await apiFetch('/stage-modules', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
      : await apiFetch(`/stage-modules/${id}`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return (d && d.module) || null
  } catch { return null }
}
/** Réaligne annexes et micro-modules après un déplacement/suppression d'étape. */
export async function remapStages(body: { op: 'move'; from: number; to: number } | { op: 'delete'; idx: number }): Promise<boolean> {
  try {
    const r = await apiFetch('/stages/remap', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) })
    return r.ok
  } catch { return false }
}
export async function deleteStageModule(id: number): Promise<boolean> {
  try { const r = await apiFetch(`/stage-modules/${id}`, { method: 'DELETE' }); return r.ok } catch { return false }
}

// ---- Consultants (crm_users) + Journal d'activité (crm_audit_log) — admin ----
export type AdminUser = { id: number; email: string; name: string; role: 'admin' | 'consultant'; active: boolean; createdAt: string; lastLoginAt: string }
export async function listUsers(): Promise<AdminUser[]> {
  try { const r = await apiFetch('/users'); if (!r.ok) return []; const d = await r.json(); return Array.isArray(d?.users) ? d.users : [] } catch { return [] }
}
export async function createUser(data: { email: string; name: string; role: string; password: string }): Promise<{ user?: AdminUser; error?: string }> {
  try {
    const r = await apiFetch('/users', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
    const d = await r.json().catch(() => null)
    if (r.ok && d?.user) return { user: d.user }
    return { error: (d && d.error) || `HTTP ${r.status}` }
  } catch { return { error: 'network' } }
}
export async function updateUser(id: number, data: Partial<{ name: string; role: string; active: boolean; password: string }>): Promise<{ user?: AdminUser; error?: string }> {
  try {
    const r = await apiFetch(`/users/${id}`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
    const d = await r.json().catch(() => null)
    if (r.ok && d?.user) return { user: d.user }
    return { error: (d && d.error) || `HTTP ${r.status}` }
  } catch { return { error: 'network' } }
}
export type AuditEntry = {
  id: number; userId: number | null; userName: string; userEmail: string; session: string
  action: string; entityType: string; entityRef: string; detail: string; ip: string; createdAt: string
}
/** `candidate` : le journal d'UN dossier, ouvert à toute l'équipe. Sans lui,
 *  c'est le journal complet — réservé aux administrateurs. */
export async function listAudit(opts?: { limit?: number; user?: number; candidate?: string }): Promise<AuditEntry[]> {
  try {
    const q = new URLSearchParams()
    if (opts?.limit) q.set('limit', String(opts.limit))
    if (opts?.user) q.set('user', String(opts.user))
    if (opts?.candidate) q.set('candidate', opts.candidate)
    const r = await apiFetch('/audit' + (q.toString() ? '?' + q.toString() : ''))
    if (!r.ok) return []
    const d = await r.json()
    return Array.isArray(d?.audit) ? d.audit : []
  } catch { return [] }
}

// ---- Carrousel « En images » de la page franchise (crm_fl_photos) ----
export type SitePhoto = {
  id: number; position: number; src: string; tint: string | null; imgW: string | null
  titleFr: string; subFr: string | null; titleNl: string | null; subNl: string | null
  active: boolean
}
export async function listSitePhotos(): Promise<{ ready: boolean; photos: SitePhoto[] }> {
  try {
    const r = await apiFetch('/site-photos')
    if (!r.ok) return { ready: false, photos: [] }
    const d = await r.json()
    return { ready: !!d?.ready, photos: Array.isArray(d?.photos) ? d.photos : [] }
  } catch { return { ready: false, photos: [] } }
}
export async function saveSitePhoto(id: number | null, data: Partial<SitePhoto>): Promise<number | null> {
  try {
    const r = id == null
      ? await apiFetch('/site-photos', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
      : await apiFetch(`/site-photos/${id}`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return id == null ? ((d && d.id) ?? null) : id
  } catch { return null }
}
export async function deleteSitePhoto(id: number): Promise<boolean> {
  try { const r = await apiFetch(`/site-photos/${id}`, { method: 'DELETE' }); return r.ok } catch { return false }
}
export async function uploadSitePhotoImage(id: number, file: File): Promise<string | null> {
  try {
    const blob = await shrinkImage(file)
    const fd = new FormData()
    fd.append('photo', blob, file.name)
    const r = await apiFetch(`/site-photos/${id}/image`, { method: 'POST', body: fd })
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return (d && d.src) || null
  } catch { return null }
}

// ---- Carrousel « En vidéo » de la page franchise (crm_fl_videos, 1 à 5) ----
export type SiteVideo = {
  id: number; position: number; url: string
  titleFr: string; subFr: string | null; titleNl: string | null; subNl: string | null
  portrait?: boolean
  active: boolean
}
export async function listSiteVideos(): Promise<{ ready: boolean; portraitReady: boolean; videos: SiteVideo[] }> {
  try {
    const r = await apiFetch('/site-videos')
    if (!r.ok) return { ready: false, portraitReady: false, videos: [] }
    const d = await r.json()
    return { ready: !!d?.ready, portraitReady: !!d?.portraitReady, videos: Array.isArray(d?.videos) ? d.videos : [] }
  } catch { return { ready: false, portraitReady: false, videos: [] } }
}
/** Enregistre ; renvoie l'id, ou un message d'erreur (règle « entre 1 et 5 »). */
export async function saveSiteVideo(id: number | null, data: Partial<SiteVideo>): Promise<{ id: number | null; error?: string }> {
  try {
    const r = id == null
      ? await apiFetch('/site-videos', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
      : await apiFetch(`/site-videos/${id}`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
    const d = await r.json().catch(() => null)
    if (!r.ok) return { id: null, error: (d && d.message) || (d && d.error) || 'erreur' }
    return { id: id == null ? ((d && d.id) ?? null) : id }
  } catch { return { id: null, error: 'réseau' } }
}
export async function deleteSiteVideo(id: number): Promise<{ ok: boolean; error?: string }> {
  try {
    const r = await apiFetch(`/site-videos/${id}`, { method: 'DELETE' })
    const d = await r.json().catch(() => null)
    return r.ok ? { ok: true } : { ok: false, error: (d && d.message) || 'erreur' }
  } catch { return { ok: false, error: 'réseau' } }
}

// ---- Emplacements / opportunités (crm_cd_opportunities) ----
/** Bilan de `POST /opportunities/geocode` : emplacements situés (et enregistrés), introuvables, restants. */
export type GeocodeBilan = { ok: boolean; trouves: { id: number; name: string; lat: number; lng: number }[]; introuvables: string[]; pending: number; error?: string }
/** Situe les emplacements sans coordonnées (OpenStreetMap, sans clé) et les enregistre. */
export async function geocodeOpportunities(): Promise<GeocodeBilan | null> {
  try { const r = await apiFetch('/opportunities/geocode', { method: 'POST' }); return r.ok ? await r.json() : null } catch { return null }
}
/** Coordonnées d'une adresse (ville, code postal, rue) — bouton « 📍 Localiser ». null = introuvable. */
export async function localiserLieu(p: { city: string; postalCode?: string; spot?: string }): Promise<{ lat: number; lng: number } | null> {
  try {
    const r = await apiFetch('/geo/lieu', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(p) })
    const d = r.ok ? await r.json() : null
    return d?.ok ? { lat: Number(d.lat), lng: Number(d.lng) } : null
  } catch { return null }
}
export async function listOpportunities(): Promise<Opportunity[]> {
  try {
    const r = await apiFetch('/opportunities')
    if (!r.ok) return []
    const d = await r.json()
    return (d && Array.isArray(d.opportunities)) ? d.opportunities : []
  } catch { return [] }
}

/** Comme listOpportunities, mais null quand la lecture ÉCHOUE — pour que
 *  l'écran dise « lecture impossible » au lieu de « aucun emplacement ». */
export async function lireOpportunites(): Promise<Opportunity[] | null> {
  try {
    const r = await apiFetch('/opportunities')
    if (!r.ok) return null
    const d = await r.json()
    return (d && Array.isArray(d.opportunities)) ? d.opportunities : null
  } catch { return null }
}

/** Create (id null) or update an opportunity. Returns its id, or null on error. */
export async function saveOpportunity(id: number | null, data: Partial<Opportunity>): Promise<number | null> {
  try {
    const r = id == null
      ? await apiFetch('/opportunities', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
      : await apiFetch(`/opportunities/${id}`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return id == null ? ((d && d.id) ?? null) : id
  } catch { return null }
}

/** Retenir un candidat pour un emplacement (attribution + fermeture aux autres). */
export async function retenirCandidat(oppId: number, candidate: string): Promise<{ ok: boolean; error?: string }> {
  try {
    const r = await apiFetch(`/opportunities/${oppId}/retenir`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ candidate }) })
    const d = await r.json().catch(() => null)
    return r.ok && d?.ok ? { ok: true } : { ok: false, error: d?.message || d?.error || `HTTP ${r.status}` }
  } catch { return { ok: false, error: 'connexion impossible' } }
}
/** Libérer un emplacement attribué : il redevient proposable. */
export async function libererOpportunity(oppId: number): Promise<boolean> {
  try { const r = await apiFetch(`/opportunities/${oppId}/liberer`, { method: 'POST' }); return r.ok } catch { return false }
}
export async function archiveOpportunity(id: number, archived: boolean): Promise<boolean> {
  try {
    const r = await apiFetch(`/opportunities/${id}/archive`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ archived }) })
    return r.ok
  } catch { return false }
}

export async function deleteOpportunity(id: number): Promise<boolean> {
  try { const r = await apiFetch(`/opportunities/${id}`, { method: 'DELETE' }); return r.ok } catch { return false }
}

/** Téléverse une étude de marché (PDF) pour un emplacement — « pre » (pré-étude, annexe 4 du DIP), « full » (complète), « cert » (certifiée, annexe du contrat). */
export type EtudeSlot = 'pre' | 'full' | 'cert'
export async function uploadOpportunityMarketFile(id: number, slot: EtudeSlot, file: File): Promise<{ ok: boolean; file?: string; error?: string }> {
  try {
    const fd = new FormData(); fd.append('file', file); fd.append('slot', slot)
    const r = await apiFetch(`/opportunities/${id}/market-file`, { method: 'POST', body: fd })
    const d = await r.json().catch(() => null)
    if (!r.ok) return { ok: false, error: (d && (d.detail || d.error)) || `Échec (HTTP ${r.status}).` }
    return { ok: true, file: (d && d.file) || undefined }
  } catch { return { ok: false, error: 'Réseau indisponible.' } }
}
/** Détache l'étude de marché (slot « pre » ou « full ») d'un emplacement. */
export async function clearOpportunityMarketFile(id: number, slot: EtudeSlot): Promise<boolean> {
  try { const r = await apiFetch(`/opportunities/${id}/market-file/${slot}`, { method: 'DELETE' }); return r.ok } catch { return false }
}

/**
 * Downscale + re-encode an image in the browser before upload. Phone photos are
 * often several MB, which can exceed the server's PHP upload limits and get
 * silently rejected. Capping the largest side and re-encoding to JPEG keeps
 * every upload comfortably small (typically < 500 KB) and fast to serve.
 * Falls back to the original file if anything goes wrong (e.g. SVG, decode
 * failure). GIFs are left untouched so animation is preserved.
 */
async function shrinkImage(file: File, maxSide = 1600, quality = 0.82): Promise<Blob> {
  if (!file.type.startsWith('image/') || file.type === 'image/gif') return file
  try {
    const bitmap = await createImageBitmap(file)
    const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height))
    // Already small enough and not huge on disk → keep as-is.
    if (scale === 1 && file.size <= 1_500_000) { bitmap.close?.(); return file }
    const w = Math.round(bitmap.width * scale)
    const h = Math.round(bitmap.height * scale)
    const canvas = document.createElement('canvas')
    canvas.width = w
    canvas.height = h
    const ctx = canvas.getContext('2d')
    if (!ctx) { bitmap.close?.(); return file }
    ctx.drawImage(bitmap, 0, 0, w, h)
    bitmap.close?.()
    const blob = await new Promise<Blob | null>((res) => canvas.toBlob(res, 'image/jpeg', quality))
    return blob && blob.size < file.size ? blob : file
  } catch {
    return file
  }
}

// ---- Documents : Lexique + publipostage (Modules 1 & 4) ----
export type DocType = { id: number; type_key: string; label: string; position: number }
export type VarSource = 'manual' | 'system.today' | 'system.user' | 'candidate.name' | 'candidate.zone' | 'candidate.stage'
export type TemplateVar = { key: string; label: string; source: VarSource | string; required: boolean; defaultValue?: string; /** valeur par défaut de la version néerlandaise */ defaultValueNl?: string }
export type TemplateFile = { id: number; name: string; fileUrl: string; mime: string | null; createdAt?: string; /** '' = toutes les langues, sinon fr / nl / en */ lang?: string }
/** Lien modèle↔étape : le document apparaît dans le panneau de cette étape. */
export type TplStageLink = { stageLabel: string; required: boolean; trigger: 'manuel' | 'entree_etape' }
/** Rang d'une annexe dans le dossier : son numéro, sauf l'accusé de réception (annexe 13) qui reste la
 *  DERNIÈRE feuille du DIP, après les annexes 17 à 20 (v29). */
export const rangAnnexe = (t?: { code?: string | null; annexeNo?: number | null }) =>
  t?.code === CODE_PAGE_GARDE ? -1 : t?.code === 'dip-annexe-13' ? 1000 : (t?.annexeNo ?? 99)
/** La page de garde du DIP (lib v42 ; client, 5 nov. 2026 : « la page de garde ne doit pas contenir le
 *  sommaire, la créer comme une annexe mais avant le DIP ») : un modèle rattaché au DIP comme ses
 *  annexes (généré, lu, régénéré avec lui), sans numéro, placé AVANT le DIP partout où le dossier
 *  se lit ou s'assemble (onglets de Générer, lecture, PDF du dossier). */
export const CODE_PAGE_GARDE = 'dip-page-garde'
export const estPageGarde = (t?: { code?: string | null } | null) => t?.code === CODE_PAGE_GARDE

export type DocTemplate = {
  id: number; typeId: number | null; name: string; body: string
  code?: string; description?: string; format?: 'pdf' | 'html'; active?: boolean
  stageLabel?: string; stages?: TplStageLink[]
  variables: TemplateVar[]; annexes?: TemplateFile[]; updatedAt: string
  /** Annexe n° annexeNo du modèle annexeDe (le DIP et ses huit annexes) : elle
   *  se génère avec lui. pieceExigee : l'annexe n'existe que par ses fichiers
   *  joints (certificats, bilans…). jointEtude : part avec l'étude de marché
   *  complète de l'emplacement du candidat. */
  annexeDe?: number | null; annexeNo?: number | null; pieceExigee?: boolean; jointEtude?: boolean
  /** L'étude de l'emplacement qui part avec ce modèle : pré-étude (annexe 4 du DIP), complète, certifiée (contrat). */
  etude?: '' | 'pre' | 'full' | 'cert'
  /** Version NÉERLANDAISE (registre légal bilingue) : même squelette, mêmes variables ; vide = pas de version NL. */
  bodyNl?: string; nameNl?: string
}
export type DocStatus = 'brouillon' | 'genere' | 'envoye' | 'signe'
export type DocField = { libelle: string; valeur: string }
export type DocAI = { summary: string; fields: DocField[]; alerts: string[]; model: string; at?: string }
export type DocItem = {
  id: number; typeId: number | null; typeLabel: string | null; templateId: number | null
  name: string; prospect: string | null; stageLabel: string | null; status: DocStatus
  sourceKind?: 'genere' | 'televerse'; fileUrl?: string | null; analyzed?: boolean
  /** langue du document généré (fr / nl), '' inconnue (documents d'avant) */
  lang?: string
  /** traduction du DIP officiel français (le DIP NL généré avec la case « traduction ») */
  traduction?: boolean
  createdBy: string | null; createdAt: string
}
export type DocFull = DocItem & { body: string; mime?: string | null; ai?: DocAI | null }

export async function listDocTypes(): Promise<DocType[]> {
  try {
    const r = await apiFetch('/doc-types')
    if (!r.ok) return []
    const d = await r.json()
    return (d && Array.isArray(d.types)) ? d.types : []
  } catch { return [] }
}

export async function listTemplates(): Promise<DocTemplate[]> {
  return (await lireTemplates()) ?? []
}

/** Les modèles de documents ; null = la lecture a échoué (jamais « aucun modèle »). */
export async function lireTemplates(): Promise<DocTemplate[] | null> {
  try {
    const r = await apiFetch('/doc-templates')
    if (!r.ok) return null
    const d = await r.json()
    return (d && Array.isArray(d.templates)) ? d.templates : null
  } catch { return null }
}

export async function saveTemplate(id: number | null, data: Partial<DocTemplate>): Promise<number | null> {
  try {
    const r = id == null
      ? await apiFetch('/doc-templates', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
      : await apiFetch(`/doc-templates/${id}`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return id == null ? ((d && d.id) ?? null) : id
  } catch { return null }
}

export async function deleteTemplate(id: number): Promise<boolean> {
  try { const r = await apiFetch(`/doc-templates/${id}`, { method: 'DELETE' }); return r.ok } catch { return false }
}

export async function listDocuments(filters?: { typeId?: number | null; prospect?: string; status?: string }): Promise<DocItem[]> {
  try {
    const q = new URLSearchParams()
    if (filters?.typeId) q.set('type_id', String(filters.typeId))
    if (filters?.prospect) q.set('prospect', filters.prospect)
    if (filters?.status) q.set('status', filters.status)
    const qs = q.toString()
    const r = await apiFetch('/documents' + (qs ? `?${qs}` : ''))
    if (!r.ok) return []
    const d = await r.json()
    return (d && Array.isArray(d.documents)) ? d.documents : []
  } catch { return [] }
}

export async function getDocument(id: number): Promise<DocFull | null> {
  try {
    const r = await apiFetch(`/documents/${id}`)
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return (d && d.document) || null
  } catch { return null }
}

export async function saveDocument(data: {
  templateId?: number | null; typeId?: number | null; name: string
  prospect?: string | null; stageLabel?: string | null; status?: DocStatus; body: string; lang?: string
  /** Traduction du DIP officiel français : marque le document (jamais le DIP officiel). */
  traduction?: boolean
  /** Version adaptée du DIP (période 3) : permise après la remise, tant que le contrat signé n'est pas déposé. */
  revision?: boolean
}): Promise<number | null> {
  try {
    const r = await apiFetch('/documents', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return (d && d.id) ?? null
  } catch { return null }
}

export async function setDocumentStatus(id: number, status: DocStatus): Promise<boolean> {
  try {
    const r = await apiFetch(`/documents/${id}/status`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ status }) })
    return r.ok
  } catch { return false }
}

export async function deleteDocument(id: number): Promise<boolean> {
  try { const r = await apiFetch(`/documents/${id}`, { method: 'DELETE' }); return r.ok } catch { return false }
}

/** Upload a document file (PDF/image/txt) into the Lexique. Returns its id. */
export async function uploadDocument(file: File, meta: { name?: string; typeId?: number | null; prospect?: string; stageLabel?: string }): Promise<number | null> {
  try {
    const fd = new FormData()
    fd.append('file', file)
    if (meta.name) fd.append('name', meta.name)
    if (meta.typeId) fd.append('typeId', String(meta.typeId))
    if (meta.prospect) fd.append('prospect', meta.prospect)
    if (meta.stageLabel) fd.append('stageLabel', meta.stageLabel)
    const r = await apiFetch('/documents/upload', { method: 'POST', body: fd })
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return (d && d.id) ?? null
  } catch { return null }
}

/** Importe un fichier dans la bibliothèque des documents (générique) ; l'erreur du serveur est rendue en clair. */
export async function importerDocument(file: File, nom: string): Promise<{ id: number | null; error?: string }> {
  try {
    const fd = new FormData()
    fd.append('file', file)
    fd.append('name', nom)
    const r = await apiFetch('/documents/upload', { method: 'POST', body: fd })
    const d = await r.json().catch(() => null)
    if (r.ok && d?.id) return { id: Number(d.id) }
    const e = String(d?.error ?? '')
    return { id: null, error: e === 'bad_type' ? 'Type de fichier non accepté (PDF, JPG, PNG, WEBP).' : e === 'too_large' || r.status === 413 ? 'Fichier trop volumineux (25 Mo au plus).'
      : e === 'no_file' ? "Le fichier n'est pas arrivé au serveur (trop lourd ?)." : `Échec de l'import (${e || 'HTTP ' + r.status}).` }
  } catch { return { id: null, error: 'Connexion impossible.' } }
}

/** Corrige & met en forme une annotation via l'IA. Renvoie {text} ou {error}. */
export async function followupReactivate(names: string[]): Promise<number> {
  try {
    const r = await apiFetch('/followup/reactivate', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ names }) })
    const d = r.ok ? await r.json() : null
    return d?.reactivated ?? 0
  } catch { return 0 }
}

/* ---- Implantations (crm_loc_*) : back-office par point de vente ---- */
/** oppId + chiffres croisés : la modale d'emplacement lit le dossier au lieu
 *  de ressaisir surface / CA / investissement / échéance. */
export type ImplListItem = {
  id: string; code: string; nom: string; ville: string; adresse: string; statut: string
  oppId: number | null; surface: number | null; caPlan: number | null; invest: number | null; ouverture: string
}
export type ImplRefLigne = { id: number; produit: string; modele: string; fournisseur: string | null; qty: number; prixNet: number }
export type ImplRefPoste = { code: string; libelle: string; description: string; financement: string; apportPct: number; confrontable: boolean; module: string | null; brut: number; echelle: number; lignes: ImplRefLigne[]
  /** Nature dans l'annexe 8 du DIP : batiment · materiel · enseigne · '' (hors annexe). */
  annexe8?: string }
export type ImplRefPrix = { ouvrage: string; libelle: string; prixMin: number; prixNet: number; surface: string; /** m2 · ml (mètre courant) · forfait */ unite?: 'm2' | 'ml' | 'forfait'; fournisseur?: string | null }
export type ImplRefFour = { corps: string; libelle: string; entreprise: string | null; reference: string | null; /** les entreprises proposées pour ce corps de métier */ choix?: string[] }
/* Compte de résultat réseau : la structure de l'exploitation. Un poste = un %
 * du CA (sauf `special: 'loyer'`, lu du bail du dossier) ; un sous-total = une
 * formule « a − b » où a est le CA ou un sous-total précédent, b une rubrique
 * précédente ou `all` (toutes les rubriques). L'ordre des items est l'ordre
 * d'affichage. La clé d'un poste sert aux surcharges (« exploit:<key> »). */
export type PnlPoste = { key: string; libelle: string; description: string; gestion: string; pcmn: string; pct: number; special?: 'loyer' | null }
export type PnlRubrique = { kind: 'rubrique'; key: string; libelle: string; postes: PnlPoste[] }
export type PnlSousTotal = { kind: 'soustotal'; key: string; libelle: string; a: string; b: string }
export type PnlItem = PnlRubrique | PnlSousTotal
/** `labels` : les textes des deux lignes finales (EBITDA, résultat) — modifiables. */
export type ImplPnl = { items: PnlItem[]; labels?: { ebitda: string; resultat: string } }
export type ImplReseau = { ref: Record<string, number | string>; postes: ImplRefPoste[]; prixM2: ImplRefPrix[]; fournisseurs: ImplRefFour[]; pnl: ImplPnl }
export type ImplFour = { corps: string; entreprise: string; contact: string; tel: string; email: string; devisRecu: boolean }
/** Une surcharge de projet : un devis/une facture qui remplace le référentiel
 *  sur UN poste (« poste:<code> », en €) ou UNE ligne d'exploitation
 *  (« exploit:<k> », en € par an ou en % du CA). */
export type ImplOverride = { valeur: number; unit: 'eur' | 'pct'; source: 'devis' | 'facture' | 'estimation'; note?: string; devisNo?: string; fournisseur?: string }
/** Une pièce jointe du dossier (PDF), rattachée à une clé de surcharge ou générale (key = ''). */
export type ImplFile = { id: number; key: string; name: string; url: string; size: number; createdAt: string }
export type Implantation = {
  v: Record<string, unknown> & { id: string; updatedAt: string; updatedBy: string }
  sim: Record<string, number | string | null>
  fours: ImplFour[]
  reseau: ImplReseau
  overrides: Record<string, ImplOverride>
  files: ImplFile[]
  /** Photo de présentation de l'emplacement (crm_cd_opportunities.photo), pour la couverture du dossier. */
  oppPhoto?: string | null
  /** Études de marché de l'emplacement (PDF, onglet Emplacements) : annexes du dossier complet. */
  oppMarket?: { pre: string | null; full: string | null }
}

/** Un compte de l'équipe, pour « qui s'occupe de quelle étape » (désactivés compris). */
export type Membre = { id: number; name: string; active: boolean }
export async function listEquipe(): Promise<Membre[]> {
  try { const r = await apiFetch('/consultants'); const d = r.ok ? await r.json() : null; return Array.isArray(d?.equipe) ? d.equipe : [] } catch { return [] }
}
export async function listConsultantNames(): Promise<string[]> {
  try { const r = await apiFetch('/consultants'); const d = r.ok ? await r.json() : null; return Array.isArray(d?.consultants) ? d.consultants : [] } catch { return [] }
}
export async function listImplantations(): Promise<ImplListItem[]> {
  try { const r = await apiFetch('/implantations'); const d = r.ok ? await r.json() : null; return Array.isArray(d?.implantations) ? d.implantations : [] } catch { return [] }
}
export async function getImplantation(id: string): Promise<Implantation | null> {
  try {
    const r = await apiFetch('/implantations/' + id)
    if (!r.ok) return null
    const d = await r.json()
    d.sim = d.sim && !Array.isArray(d.sim) ? d.sim : {}
    d.fours = Array.isArray(d.fours) ? d.fours : []
    d.overrides = d.overrides && !Array.isArray(d.overrides) ? d.overrides : {}
    d.files = Array.isArray(d.files) ? d.files : []
    return d as Implantation
  } catch { return null }
}
export async function saveImplantation(id: string, body: { v?: Record<string, unknown>; fours?: ImplFour[] }): Promise<boolean> {
  try { const r = await apiFetch('/implantations/' + id, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }); return r.ok } catch { return false }
}
/** Joint un PDF au dossier (devis, facture), rattaché à une clé de surcharge. */
export async function uploadImplFile(id: string, key: string, file: File): Promise<{ ok: boolean; files?: ImplFile[]; error?: string }> {
  try {
    const fd = new FormData(); fd.append('file', file); fd.append('key', key)
    const r = await apiFetch('/implantations/' + id + '/files', { method: 'POST', body: fd })
    const d = await r.json().catch(() => null)
    return r.ok && d?.ok ? { ok: true, files: d.files } : { ok: false, error: d?.message || d?.error || `HTTP ${r.status}` }
  } catch { return { ok: false, error: 'connexion impossible' } }
}
/** Renomme une pièce (sa légende affichée — pour les photos du dossier). */
export async function renameImplFile(id: string, fileId: number, name: string): Promise<ImplFile[] | null> {
  try { const r = await apiFetch('/implantations/' + id + '/files/' + fileId, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ name }) }); const d = await r.json().catch(() => null); return r.ok && d?.files ? d.files : null } catch { return null }
}
export async function deleteImplFile(id: string, fileId: number): Promise<ImplFile[] | null> {
  try { const r = await apiFetch('/implantations/' + id + '/files/' + fileId, { method: 'DELETE' }); const d = await r.json().catch(() => null); return r.ok && d?.files ? d.files : null } catch { return null }
}
/** Remplace l'ensemble des surcharges du dossier (clé absente = retour au référentiel). */
export async function saveImplOverrides(id: string, overrides: Record<string, ImplOverride>): Promise<Record<string, ImplOverride> | null> {
  try {
    const r = await apiFetch('/implantations/' + id + '/overrides', { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ overrides }) })
    const d = await r.json().catch(() => null)
    return r.ok && d?.overrides ? (d.overrides as Record<string, ImplOverride>) : null
  } catch { return null }
}
/** Remplace la structure du compte de résultat réseau (rubriques, postes, sous-totaux). */
export async function saveImplPnl(pnl: ImplPnl): Promise<ImplReseau | null> {
  try {
    const r = await apiFetch('/implantations-pnl', { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ pnl }) })
    return r.ok ? await r.json() : null
  } catch { return null }
}
/** Le référentiel réseau (postes, ratios, compte de résultat) — lu par l'annexe budget du DIP. */
export async function lireImplReseau(): Promise<ImplReseau | null> {
  try { const r = await apiFetch('/implantations-ref'); return r.ok ? await r.json() : null } catch { return null }
}
export async function saveImplReseau(ref: Record<string, number | string>): Promise<ImplReseau | null> {
  try {
    const r = await apiFetch('/implantations-ref', { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ref }) })
    return r.ok ? await r.json() : null
  } catch { return null }
}

/* Catalogue des postes (base de l'investissement) — ouvert aux consultants connectés.
   Chaque appel renvoie le référentiel réseau complet mis à jour. */
export async function saveImplPoste(code: string, body: { apportPct?: number; confrontable?: boolean; echelle?: number; financement?: 'credit' | 'leasing'; annexe8?: string }): Promise<ImplReseau | null> {
  try { const r = await apiFetch('/implantations-postes/' + code, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }); return r.ok ? await r.json() : null } catch { return null }
}
export async function saveImplPrixM2(ouvrage: string, body: { prixMin?: number; prixNet?: number; libelle?: string; unite?: string; fournisseur?: string }): Promise<ImplReseau | { error: string; message?: string } | null> {
  try { const r = await apiFetch('/implantations-prix-m2/' + ouvrage, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }); const j = await r.json().catch(() => null); return r.ok ? j : (j ?? { error: 'http' }) } catch { return null }
}
export async function addImplPrixM2(libelle: string): Promise<(ImplReseau & { nouveau?: string }) | null> {
  try { const r = await apiFetch('/implantations-prix-m2', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ libelle }) }); return r.ok ? await r.json() : null } catch { return null }
}
export async function deleteImplPrixM2(ouvrage: string): Promise<ImplReseau | null> {
  try { const r = await apiFetch('/implantations-prix-m2/' + ouvrage, { method: 'DELETE' }); return r.ok ? await r.json() : null } catch { return null }
}
export async function saveImplFournisseur(corps: string, body: { entreprise?: string; ajouter?: string; retirer?: string }): Promise<ImplReseau | null> {
  try { const r = await apiFetch('/implantations-fournisseurs/' + corps, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }); return r.ok ? await r.json() : null } catch { return null }
}
export async function addImplLigne(poste: string, body: { produit?: string; modele?: string; fournisseur?: string; qty?: number; prixNet?: number }): Promise<ImplReseau | null> {
  try { const r = await apiFetch('/implantations-lignes', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ poste, ...body }) }); return r.ok ? await r.json() : null } catch { return null }
}
export async function updateImplLigne(id: number, body: { produit?: string; modele?: string; fournisseur?: string; qty?: number; prixNet?: number }): Promise<ImplReseau | null> {
  try { const r = await apiFetch('/implantations-lignes/' + id, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }); return r.ok ? await r.json() : null } catch { return null }
}
/* Étape 3 — simulateur → CRM : publier fige le scénario calculé sur la fiche. */
export async function publishImplScenario(id: string): Promise<Record<string, number | string> | null> {
  try {
    const r = await apiFetch('/implantations/' + id + '/publier', { method: 'POST' })
    const d = r.ok ? await r.json() : null
    return d?.sim ?? null
  } catch { return null }
}
export async function deleteImplLigne(id: number): Promise<ImplReseau | null> {
  try { const r = await apiFetch('/implantations-lignes/' + id, { method: 'DELETE' }); return r.ok ? await r.json() : null } catch { return null }
}

export async function polishNote(text: string): Promise<{ text?: string; error?: string }> {
  try {
    const r = await apiFetch('/notes/polish', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ text }) })
    const d = await r.json().catch(() => null)
    if (r.ok && d && d.text) return { text: d.text as string }
    return { error: (d && (d.error + (d.detail ? ' — ' + d.detail : ''))) || 'error' }
  } catch { return { error: 'network' } }
}

/** Run the AI reading/interpretation on a document. Returns {ai} or {error}. */
export async function analyzeDocument(id: number): Promise<{ ai?: DocAI; error?: string }> {
  try {
    const r = await apiFetch(`/documents/${id}/analyze`, { method: 'POST' })
    const d = await r.json().catch(() => null)
    if (r.ok && d && d.ai) return { ai: d.ai }
    return { error: (d && (d.error + (d.detail ? ' — ' + d.detail : ''))) || 'error' }
  } catch { return { error: 'network' } }
}

export type AppLocation = { label: string; address: string; manager?: string; managerPhone?: string; managerEmail?: string }
/** Texte affiché/enregistré pour un lieu : « Nom — Adresse » (ou l'un des deux). */
export const locationText = (l: AppLocation): string => (l.label && l.address) ? `${l.label} — ${l.address}` : (l.label || l.address)

/* Contenus éditables de la page franchise (stockés en crm_settings, JSON). */
export type LandingOfferItem = { t: string; b: string; tNl?: string; bNl?: string; label?: string; labelNl?: string; accent?: boolean }
export type LandingNumberItem = { value: number; suffix: string; suffixNl?: string; label: string; labelNl?: string }
export type LandingNumbers = { items: LandingNumberItem[]; note: string; noteNl?: string }
export type LandingTeamMember = { avatar: string; name: string; role: string; roleNl?: string; photo?: string }

/** Photo d'avatar d'un membre de l'équipe (landing) — compressée puis hébergée. */
export async function uploadLandingTeamPhoto(file: File): Promise<{ url: string | null; error?: string }> {
  try {
    const blob = await shrinkImage(file, 400)
    const fd = new FormData()
    fd.append('photo', blob, file.name)
    const r = await apiFetch('/site-team-photo', { method: 'POST', body: fd })
    const d = await r.json().catch(() => null)
    if (!r.ok) return { url: null, error: (d && d.message) || 'Échec du téléversement.' }
    return { url: (d && d.url) || null }
  } catch { return { url: null, error: 'Réseau indisponible.' } }
}
export type LandingTeamGroup = { label: string; labelNl?: string; members: LandingTeamMember[] }

/* Campagne publicitaire (paramètres CRM) : montant dépensé, prestataire, emplacements ciblés. */
export type AiSettings = {
  aiConfigured: boolean; deeplConfigured?: boolean; aiModel: string; notePolishPrompt?: string
  /** Surcharges des modèles par priorité (les valeurs effectives : GET /priorities). */
  priorityTiers?: Record<string, PriorityTierEdit>
  gcalConfigured?: boolean; gcalCalendarId?: string | null; gcalCalendarId2?: string | null; gcalServiceEmail?: string; mapsApiKey?: string
  apptLocations?: AppLocation[]; apptColors?: Record<string, number>; docLayout?: string
  docBreakChapters?: boolean; docBreakSubchapters?: boolean
  mailLayout?: string; mailLayoutDefault?: string; mailHtml?: boolean; siteUrl?: string
  /** Copie cachée appliquée à tous les envois. */
  mailBcc?: string
  /** SMS (SMSAPI). Le jeton ne sort jamais du serveur : seul `smsHasToken` le dit. */
  smsConfigured?: boolean; smsFrom?: string; smsHasToken?: boolean
  /** Plateforme SMSAPI : 'com' (international) ou 'pl' (Pologne). */
  smsRegion?: string
  smsDossierBody?: string; smsDossierDefault?: string; smsBcc?: string
  /** L'accusé automatique d'un nouveau lead est suivi du SMS du premier e-mail (8 h – 21 h). */
  smsPremierAuto?: boolean
  /** {moi} de ce SMS quand aucun consultant ne l'envoie (accusé automatique). */
  smsPremierMoi?: string
  /** Réponses SMS (numéro 2-way SMSAPI) : case, numéro d'envoi, adresse à coller chez SMSAPI, dernière réponse reçue. */
  smsReponses?: boolean; smsReponseFrom?: string; smsReponseUrl?: string; smsReponseDernier?: string
  /** Accusés de réception des SMS actifs (le CRM connaît son adresse publique) ; dernier reçu. */
  smsSuivi?: boolean; smsStatutDernier?: string
  // e-mails automatiques du formulaire de la page franchise
  leadMailEnabled?: boolean; leadMailTo?: string | null
  leadAckSubject?: string; leadAckBody?: string
  leadNotifySubject?: string; leadNotifyBody?: string
  formNotifySubject?: string; formNotifyBody?: string
  landingOffer?: LandingOfferItem[] | null
  landingNumbers?: LandingNumbers | null
  landingTeam?: LandingTeamGroup[] | null
  smtpConfigured?: boolean; smtpHost?: string | null; smtpPort?: string | null
  smtpUser?: string | null; smtpFrom?: string | null; smtpFromName?: string | null
  smtpSecure?: string | null
  recruiterEmail?: string | null; brandRepEmail?: string | null; brandRepName?: string | null
  imapAvailable?: boolean; imapEnabled?: boolean; imapConfigured?: boolean
  imapHost?: string | null; imapPort?: string | null; imapUser?: string | null
  mailPollSeconds?: number
  costFixed?: number; costSignature?: number; costAds?: number; costFairs?: number
  // Motifs d'arrêt du parcours candidat — paramétrables par l'administrateur.
  closureReasons?: string[]
  // Phases du parcours : tranches d'étapes nommées et colorées (Paramètres → Étapes).
  phases?: Phase[]
  /** Leads sans réponse : une relance, puis une clôture. */
  /** L'e-mail « Dossier reçu » part-il tout seul à l'arrivée d'un lead ? (éteint d'office depuis le 11 nov. 2026) */
  leadAccuseAuto?: boolean
  // Templates d'e-mails prédéfinis à l'arrêt du parcours (facultatif ; défauts front sinon).
  closureTemplates?: { name: string; subject: string; body: string; nl?: { subject: string; body: string }; en?: { subject: string; body: string } }[]
  dsConfigured?: boolean; dsIntegrationKey?: string; dsUserId?: string; dsAccountId?: string; dsBaseUri?: string; dsAuthBase?: string
  dsConsentUrl?: string; dsRedirectUri?: string
  pushAvailable?: boolean; cronToken?: string
  /** Formulaires Facebook / Instagram (Meta Lead Ads). Secrets jamais renvoyés : *Set dit s'ils sont enregistrés. */
  metaAppId?: string; metaPageId?: string; metaAppSecretSet?: boolean; metaPageTokenSet?: boolean
  metaVerifyToken?: string; metaCallbackUrl?: string; metaCallbackAuto?: boolean; metaConfigured?: boolean; metaLastSync?: string
  /** Adresse de rappel figée : saisie à la main, ou vérifiée par Meta lors d'un
   *  « Connecter et tester » réussi. Le rattrapage n'utilise qu'elle. */
  metaCallbackFrozen?: boolean
  /** Langue et emplacement par formulaire de prospects (id du formulaire →
   *  réglage). Un formulaire absent suit la langue déclarée chez Meta, sans
   *  emplacement. Lu par l'API de la page franchise à chaque lead. */
  metaForms?: Record<string, MetaFormCfg>
  /** Réponse d'un PUT /settings : ce qui n'a pas été retenu, en clair. */
  warning?: string
  /** Réponse d'un PUT /settings : formulaires Meta NON enregistrés (emplacement
   *  devenu inactif) — ils gardent leur réglage d'avant. */
  metaFormsRefus?: string[]
  /** Rattrapage horaire démarré le (« AAAA-MM-JJ HH:MM:SS ») ; null = il attend
   *  que l'historique soit réglé (import complet d'au moins 3 jours, ou 3 jours
   *  après la première connexion) — sinon il le prendrait pour des leads en direct. */
  metaCronOuvert?: string | null
  /** Première connexion réussie (« Connecter et tester ») ; vide = jamais. */
  metaConnecteLe?: string
  /** Connexion Meta commune (table erp_cles) — jamais un secret. */
  /** Adresse du portail de formation (module Formation du Cockpit). */
  portailFormation?: string
  /** Suivi franchisé (plan 4) : la bascule vers le cockpit est-elle faite, et l'adresse de sa page. */
  suiviFranchise?: { actif: boolean; page: string }
  /** Les portails du siège (12/12/2026) : lus par la page d'accueil du cockpit (/portails/) depuis le 02/01/2027 ;
   *  la liste déroulante du rail a été retirée avec le saut d'un portail à l'autre. */
  portails?: { cle: string; nom: string; role: string; url: string | null }[]
  metaPartage?: { systemToken: boolean; systemTokenLe: string; systemTokenType: string; systemTokenExpire: string; relaisSocial: string
    relaisDernier: { at: string; ok: boolean; code: number; erreur: string } | null
    /** Application Meta de Social & Ads ('' = pas de connexion complète) et celle gardée avant de la reprendre. */
    avant?: { appId: string; at: string; par: string } | null
    /** L'application commune a changé (celle de Social publiée) depuis le dernier « Connecter et tester » réussi. */
    aReconnecter?: boolean; appSource?: string }
  /** Bilan du dernier rattrapage horaire lancé par le cron (null = jamais passé). */
  metaCronResult?: { at: string; ok: boolean; error?: string | null; crees?: number; erreurs?: number } | null
  /** Dernier passage du cron (/cron/fetch), « AAAA-MM-JJ HH:MM:SS » ; vide = jamais. */
  cronLastRun?: string
  // Confirmation d'un rendez-vous retenu dans un questionnaire.
  rdvConfirmEmail?: boolean; rdvConfirmSms?: boolean; rdvConfirmWhatsapp?: boolean
  rdvConfirmSubject?: string; rdvConfirmBody?: string; rdvConfirmSmsBody?: string
}
const DEFAULT_SETTINGS: AiSettings = { aiConfigured: false, aiModel: 'claude-opus-5', gcalConfigured: false, gcalCalendarId: null, smtpConfigured: false }
export async function getSettings(): Promise<AiSettings> {
  try {
    const r = await apiFetch('/settings')
    if (!r.ok) return DEFAULT_SETTINGS
    return await r.json()
  } catch { return DEFAULT_SETTINGS }
}
/** DeepL : plan et caractères du mois (jamais la clé) ; null = illisible. */
export type EtatDeepl = { plan?: 'free' | 'pro'; ok: boolean; code: number; utilise?: number; limite?: number; absente?: boolean }
export async function lireEtatDeepl(): Promise<EtatDeepl | null> {
  try {
    const r = await apiFetch('/deepl/etat')
    return r.ok ? await r.json() : null
  } catch { return null }
}
export async function saveSettings(data: {
  anthropicApiKey?: string; deeplApiKey?: string; aiModel?: string; notePolishPrompt?: string
  priorityTiers?: Record<string, PriorityTierEdit>
  leadMailEnabled?: boolean; leadMailTo?: string
  leadAckSubject?: string; leadAckBody?: string
  leadNotifySubject?: string; leadNotifyBody?: string
  formNotifySubject?: string; formNotifyBody?: string
  landingOffer?: LandingOfferItem[]
  landingNumbers?: LandingNumbers
  landingTeam?: LandingTeamGroup[]
  googleServiceAccount?: string; googleCalendarId?: string; googleCalendarId2?: string; mapsApiKey?: string; apptLocations?: AppLocation[]; apptColors?: Record<string, number>; docLayout?: string
  docBreakChapters?: boolean; docBreakSubchapters?: boolean
  mailLayout?: string; mailHtml?: boolean; siteUrl?: string; mailBcc?: string
  smsToken?: string; smsFrom?: string; smsDossierBody?: string; smsBcc?: string; smsRegion?: string; smsReponses?: boolean; smsReponseFrom?: string; smsPremierAuto?: boolean; smsPremierMoi?: string
  smtpHost?: string; smtpPort?: string; smtpUser?: string; smtpPass?: string
  smtpFrom?: string; smtpFromName?: string; smtpSecure?: string
  recruiterEmail?: string; brandRepEmail?: string; brandRepName?: string
  imapEnabled?: boolean; imapHost?: string; imapPort?: string; imapUser?: string; imapPass?: string
  rdvConfirmEmail?: boolean; rdvConfirmSms?: boolean; rdvConfirmWhatsapp?: boolean
  rdvConfirmSubject?: string; rdvConfirmBody?: string; rdvConfirmSmsBody?: string
  mailPollSeconds?: number
  costFixed?: number; costSignature?: number; costAds?: number; costFairs?: number
  closureReasons?: string[]
  phases?: Phase[]
  leadAccuseAuto?: boolean
  dsIntegrationKey?: string; dsUserId?: string; dsAccountId?: string; dsBaseUri?: string; dsAuthBase?: string; dsPrivateKey?: string
  metaAppId?: string; metaAppSecret?: string; metaPageId?: string; metaPageToken?: string; metaCallbackUrl?: string
  /** Seuls les formulaires envoyés changent ; « langue de Meta + aucun » est gardé
   *  comme un choix (le nom du formulaire ne repropose plus d'emplacement). */
  metaForms?: Record<string, MetaFormCfg>
}): Promise<AiSettings | null> {
  try {
    const r = await apiFetch('/settings', { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
    if (!r.ok) return null
    return await r.json()
  } catch { return null }
}

/** Send a real test e-mail through the saved SMTP config. Returns ok + precise error. */
export type MailTest = {
  ok: boolean; to?: string; error?: string
  /** Réponse finale du serveur : contient l'identifiant de file du message. */
  reply?: string
  /** Expéditeur et serveur réellement utilisés — un test « envoyé » mais jamais
   *  reçu se joue presque toujours sur ces deux valeurs. */
  from?: string; host?: string; bcc?: string[]
  /** Habillage HTML actif ? Sans lui, les liens partent en toutes lettres. */
  html?: boolean
}
export async function testEmail(to?: string): Promise<MailTest> {
  try {
    const r = await apiFetch('/settings/test-email', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ to }) })
    const d = await r.json().catch(() => null)
    if (r.ok && d && d.ok) return { ok: true, to: d.to, reply: d.reply, from: d.from, host: d.host, bcc: d.bcc, html: d.html }
    return { ok: false, error: (d && d.error) || `HTTP ${r.status}` }
  } catch { return { ok: false, error: 'network' } }
}

export type GcalCalendar = { id: string; summary: string; accessRole: string }
export type GcalTest = { ok: boolean; primary?: { ok: boolean; error?: string }; secondary?: { ok: boolean; error?: string }; accessible?: GcalCalendar[]; error?: string }
/** Teste la connexion Google Agenda (crée puis supprime un événement témoin). */
export async function testGcal(): Promise<GcalTest> {
  try {
    const r = await apiFetch('/settings/test-gcal', { method: 'POST' })
    const d = await r.json().catch(() => null)
    if (!r.ok) return { ok: false, error: (d && d.error) || `HTTP ${r.status}` }
    return (d as GcalTest) ?? { ok: false, error: 'Réponse invalide.' }
  } catch { return { ok: false, error: 'Réseau indisponible.' } }
}

// ---- Rendez-vous (Module 5) ----
export type ApptStatus = 'prevu' | 'confirme' | 'annule' | 'termine'
/** Type de rendez-vous — obligatoire (#7). */
export type ApptType = 'telephone' | 'visio' | 'physique'
export const APPT_TYPES: { value: ApptType; label: string; icon: string }[] = [
  { value: 'telephone', label: 'Téléphone', icon: '📞' },
  { value: 'visio', label: 'Visioconférence', icon: '💻' },
  { value: 'physique', label: 'Visite physique', icon: '📍' },
]
export const apptTypeLabel = (t?: string | null) => APPT_TYPES.find((x) => x.value === t)?.label ?? 'Visite physique'

export type Appointment = {
  id: number; prospect: string | null; title: string
  startsAt: string; endsAt: string | null; location: string | null; notes: string | null
  status: ApptStatus; gcalLink: string | null; synced: boolean; createdBy: string | null
  // Type + modalités d'accueil (#7/#8)
  apptType: ApptType; meetUrl: string | null
  hostName: string | null; hostEmail: string | null; hostPhone: string | null
  /** Personnes conviées EN PLUS du candidat : conjoint, franchisé, collègue. */
  guests?: { name: string; email: string; invitedAt: string }[]
}

/**
 * Invite quelqu'un à un rendez-vous. Le serveur envoie l'e-mail AVANT
 * d'enregistrer : un invité inscrit mais jamais prévenu serait pire que pas
 * d'invité du tout. Renvoie la liste à jour, ou le message d'échec.
 */
export async function inviteToAppointment(id: number, g: { name: string; email: string }): Promise<Appointment['guests'] | string> {
  try {
    const r = await apiFetch(`/appointments/${id}/invite`, {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(g),
    })
    const d = await r.json().catch(() => null)
    if (!r.ok) return (d && d.message) || "L'invitation n'a pas pu être envoyée."
    return Array.isArray(d?.guests) ? d.guests : []
  } catch { return 'Connexion impossible.' }
}

/** Retire un invité. Personne n'est prévenu : décommander se fait de vive voix. */
export async function uninviteFromAppointment(id: number, email: string): Promise<Appointment['guests'] | string> {
  try {
    const r = await apiFetch(`/appointments/${id}/invite?email=${encodeURIComponent(email)}`, { method: 'DELETE' })
    const d = await r.json().catch(() => null)
    if (!r.ok) return (d && d.message) || 'Retrait impossible.'
    return Array.isArray(d?.guests) ? d.guests : []
  } catch { return 'Connexion impossible.' }
}

export async function listAppointments(prospect?: string): Promise<{ appointments: Appointment[]; gcalConfigured: boolean }> {
  try {
    const qs = prospect ? `?prospect=${encodeURIComponent(prospect)}` : ''
    const r = await apiFetch('/appointments' + qs)
    if (!r.ok) return { appointments: [], gcalConfigured: false }
    const d = await r.json()
    return { appointments: Array.isArray(d?.appointments) ? d.appointments : [], gcalConfigured: !!d?.gcalConfigured }
  } catch { return { appointments: [], gcalConfigured: false } }
}

/** Create (id null) or update a rendez-vous. Returns its id, or null on error. */
/**
 * Crée un rendez-vous ET laisse le serveur envoyer LA confirmation au candidat
 * (une seule, avec .ics et annexes) — ou aucune si `notifyCandidate` est faux.
 * `notified` : true envoyée · false échec · null pas d'envoi demandé.
 */
/**
 * Crée (id null) ou modifie un rendez-vous en disant au serveur s'il doit
 * écrire au candidat. `notified` : true = parti · false = échec · null = rien
 * demandé (ou rien qui le justifie : ni création, ni horaire, ni statut changé).
 */
export async function saveAppointmentNotify(id: number | null, data: Partial<Appointment> & { notifyCandidate: boolean; attachDocumentIds?: number[] }): Promise<{ id: number | null; notified: boolean | null }> {
  try {
    const r = id == null
      ? await apiFetch('/appointments', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
      : await apiFetch(`/appointments/${id}`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
    if (!r.ok) return { id: null, notified: null }
    const d = await r.json().catch(() => null)
    return { id: id ?? d?.id ?? null, notified: d?.notified ?? null }
  } catch { return { id: null, notified: null } }
}

export async function deleteAppointment(id: number): Promise<boolean> {
  try { const r = await apiFetch(`/appointments/${id}`, { method: 'DELETE' }); return r.ok } catch { return false }
}

// ---- Messagerie (Module 6) ----
export type MsgDirection = 'sortant' | 'entrant'
export type MsgChannel = 'email' | 'note' | 'sms'
export type MsgStatus = 'brouillon' | 'envoye' | 'echec' | 'recu'
export type Message = {
  id: number; prospect: string | null; direction: MsgDirection; channel: MsgChannel
  to: string | null; cc?: string | null; from: string | null; subject: string | null; body: string
  status: MsgStatus; error: string | null; tags?: string[]; read?: boolean; hidden?: boolean
  createdBy: string | null; createdAt: string
  /** SMS envoyé : dernier accusé de l'opérateur (DELIVERED, QUEUE, UNDELIVERED…) ; null = pas suivi. */
  smsStatut?: string | null; smsStatutAt?: string | null
}

/** Un SMS jamais remis sur le téléphone (même liste que SMS_STATUTS_ECHEC, lib/sms.php). */
export const SMS_ECHECS = ['UNDELIVERED', 'EXPIRED', 'FAILED', 'REJECTED', 'NOT_FOUND', 'STOP']
/** La raison d'un SMS non remis, en clair. */
export const libelleSmsStatut = (st: string): string => (({
  UNDELIVERED: 'numéro injoignable', EXPIRED: 'téléphone éteint ou hors réseau trop longtemps',
  FAILED: "échec chez l'opérateur", REJECTED: "refusé par l'opérateur", NOT_FOUND: "inconnu de l'opérateur", STOP: 'numéro en liste STOP',
} as Record<string, string>)[st] ?? st.toLowerCase())
/** L'accusé d'un SMS envoyé, tel qu'il s'affiche sous sa bulle (null = pas suivi). */
export function smsStatutVue(st?: string | null, at?: string | null): { label: string; ton: 'ok' | 'att' | 'ko'; titre: string } | null {
  if (!st) return null
  const quand = at ? new Date(at.replace(' ', 'T')) : null
  const hm = quand && !isNaN(quand.getTime()) ? quand.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' }) : ''
  const titre = `Réponse de l'opérateur : ${st}${quand && !isNaN(quand.getTime()) ? ` · le ${quand.toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit' })} à ${hm}` : ''}`
  if (st === 'DELIVERED') return { label: `✓ Reçu sur son téléphone${hm ? ` · ${hm}` : ''}`, ton: 'ok', titre }
  if (st === 'EXPIRED') return { label: '✗ Expiré · téléphone injoignable', ton: 'ko', titre }
  if (SMS_ECHECS.includes(st)) return { label: `✗ Non délivré · ${libelleSmsStatut(st)}`, ton: 'ko', titre }
  return { label: "⏳ Chez l'opérateur", ton: 'att', titre }
}

/** Count of unread incoming e-mails (for the Messagerie tab indicator). */
export async function unreadMessages(): Promise<number> {
  try {
    const r = await apiFetch('/messages/unread')
    if (!r.ok) return 0
    const d = await r.json().catch(() => null)
    return (d && typeof d.count === 'number') ? d.count : 0
  } catch { return 0 }
}

/** Mark all incoming e-mails as read. */
export async function markMessagesRead(): Promise<void> {
  try { await apiFetch('/messages/read', { method: 'POST' }) } catch { /* ignore */ }
}

/** Marque UN message comme lu (à son ouverture, comme une boîte mail). */
export async function markMessageRead(id: number): Promise<void> {
  try { await apiFetch(`/messages/${id}/read`, { method: 'POST' }) } catch { /* ignore */ }
}

/* ---- Web Push (notifications même app fermée) ---- */
function urlB64ToUint8(base64: string): Uint8Array {
  const pad = '='.repeat((4 - (base64.length % 4)) % 4)
  const raw = atob((base64 + pad).replace(/-/g, '+').replace(/_/g, '/'))
  const out = new Uint8Array(raw.length)
  for (let i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i)
  return out
}
/** Enregistre le service worker + abonne le navigateur au Web Push. */
export async function enableWebPush(): Promise<{ ok: boolean; error?: string }> {
  try {
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) return { ok: false, error: 'non supporté' }
    const reg = await navigator.serviceWorker.register('sw.js')
    await navigator.serviceWorker.ready
    const r = await apiFetch('/push/key'); const d = await r.json().catch(() => null)
    const key = d?.key
    if (!key) return { ok: false, error: 'clé VAPID indisponible' }
    const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlB64ToUint8(key) as unknown as BufferSource })
    const rs = await apiFetch('/push/subscribe', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(sub.toJSON()) })
    return rs.ok ? { ok: true } : { ok: false, error: 'abonnement refusé' }
  } catch (e) { return { ok: false, error: (e as Error)?.message || 'erreur' } }
}
/** Désabonne ce navigateur du Web Push (local). */
export async function disableWebPush(): Promise<void> {
  try {
    const reg = await navigator.serviceWorker?.getRegistration()
    const sub = await reg?.pushManager.getSubscription()
    if (sub) await sub.unsubscribe()
  } catch { /* ignore */ }
}
/** Envoie une notification push de test à tous les appareils abonnés. */
export async function testWebPush(): Promise<{ ok: boolean; sent?: number }> {
  try { const r = await apiFetch('/push/test', { method: 'POST' }); const d = await r.json().catch(() => null); return { ok: !!d?.ok, sent: d?.sent } } catch { return { ok: false } }
}

/** Replace the tags on a message. Returns the normalised tag list. */
export async function setMessageTags(id: number, tags: string[]): Promise<string[] | null> {
  try {
    const r = await apiFetch(`/messages/${id}/tags`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ tags }) })
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return (d && Array.isArray(d.tags)) ? d.tags : null
  } catch { return null }
}

export async function listMessages(opts?: { prospect?: string; hidden?: boolean }): Promise<{ messages: Message[]; smtpConfigured: boolean; imapConfigured: boolean }> {
  try {
    const p = new URLSearchParams()
    if (opts?.prospect) p.set('prospect', opts.prospect)
    if (opts?.hidden) p.set('hidden', '1')
    const qs = p.toString() ? `?${p.toString()}` : ''
    const r = await apiFetch('/messages' + qs)
    if (!r.ok) return { messages: [], smtpConfigured: false, imapConfigured: false }
    const d = await r.json()
    return { messages: Array.isArray(d?.messages) ? d.messages : [], smtpConfigured: !!d?.smtpConfigured, imapConfigured: !!d?.imapConfigured }
  } catch { return { messages: [], smtpConfigured: false, imapConfigured: false } }
}

/** Relève la boîte de réception (IMAP) et journalise les e-mails reçus. */
/** Les passes de fond du cron (countdown, baux, relances, leads sans réponse, Meta…) — lancées par « ↻ Rafraîchir ». */
export async function lancerPasses(): Promise<{ ok: boolean; relances?: number; clotures?: number; archives?: number }> {
  try {
    const r = await apiFetch('/passes', { method: 'POST' })
    const d = await r.json().catch(() => null)
    return r.ok && d?.ok ? { ok: true, relances: d.relances, clotures: d.clotures, archives: d.archives } : { ok: false }
  } catch { return { ok: false } }
}

export async function fetchInbox(): Promise<{ ok: boolean; added?: number; fetched?: number; error?: string }> {
  try {
    // La relève prend 150 e-mails par passage : on enchaîne tant qu'il en reste (6 passages au plus).
    let added = 0, fetched = 0
    for (let i = 0; i < 6; i++) {
      const r = await apiFetch('/messages/fetch', { method: 'POST' })
      const d = await r.json().catch(() => null)
      if (!(r.ok && d?.ok)) {
        if (i > 0) break
        return { ok: false, error: (d && (d.error + (d.detail ? ' — ' + d.detail : ''))) || `HTTP ${r.status}` }
      }
      added += d.added ?? 0; fetched += d.fetched ?? 0
      if (!d.restants) break
    }
    return { ok: true, added, fetched }
  } catch { return { ok: false, error: 'network' } }
}

/** Compose/log a message. When channel=email & direction=sortant & SMTP is set,
 *  the server sends it. Returns the stored status ('envoye' | 'brouillon' | 'echec' | 'recu'). */
/** Envoie un document à signer via DocuSign. */
export async function sendToDocuSign(data: { documentId?: number; stageFileId?: number; signerEmail: string; signerName?: string; prospect?: string; subject?: string }): Promise<{ ok: boolean; envelopeId?: string; status?: string; error?: string }> {
  try {
    const r = await apiFetch('/docusign/send', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
    const d = await r.json().catch(() => null)
    if (r.ok && d?.ok) return { ok: true, envelopeId: d.envelopeId, status: d.status }
    return { ok: false, error: (d && (d.error || d.message)) || `HTTP ${r.status}` }
  } catch { return { ok: false, error: 'network' } }
}

/** `lang` : '' = toutes les langues, sinon la seule langue de candidat qui la reçoit. */
export type StageFile = { id: number; stageIdx: number; name: string; fileUrl: string; mime: string | null; createdAt: string; lang?: '' | 'fr' | 'nl' | 'en' }
/** Modèles de message réutilisables — un modèle appartient à UN canal. */
export type MsgTemplate = { id: number; canal: 'email' | 'sms'; name: string; subject: string; body: string; createdBy: string; updatedAt: string; uses?: number; usedAt?: string }
export async function listMsgTemplates(): Promise<MsgTemplate[]> {
  try { const r = await apiFetch('/msg-templates'); const d = r.ok ? await r.json() : null; return Array.isArray(d?.templates) ? d.templates : [] } catch { return [] }
}
export async function saveMsgTemplate(p: { canal: 'email' | 'sms'; name: string; subject?: string; body: string }): Promise<MsgTemplate | null> {
  try {
    const r = await apiFetch('/msg-templates', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(p) })
    const d = await r.json().catch(() => null)
    return r.ok && d?.template ? (d.template as MsgTemplate) : null
  } catch { return null }
}
/** Ses réponses au questionnaire sont lues : il quitte « À lire » (rail Questionnaires, badge 📝 Nouveau). */
export async function marquerQuestionnaireLu(candidate: string): Promise<void> {
  try { await apiFetch('/forms/lu', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ candidate }) }) } catch { /* relu au prochain passage */ }
}
/** Les SMS reçus d'un candidat sont lus : il quitte « À traiter ». */
export async function marquerSmsLu(candidate: string): Promise<void> {
  try { await apiFetch('/sms/lu', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ candidate }) }) } catch { /* relu au prochain passage */ }
}
/** Un modèle vient de servir : il remonte en tête de la liste. */
export async function utiliserMsgTemplate(id: number): Promise<void> {
  try { await apiFetch(`/msg-templates/${id}/utilise`, { method: 'POST' }) } catch { /* l'ordre attendra */ }
}
export async function deleteMsgTemplate(id: number): Promise<boolean> {
  try { const r = await apiFetch('/msg-templates/' + id, { method: 'DELETE' }); return r.ok } catch { return false }
}

/** Diffusion SMS : on envoie des NOMS, le numéro se lit sur la fiche. */
export type SmsBroadcastResult = { ok: boolean; sent: number; failed: number; error?: string; errors?: { name: string; error: string }[]; noPhone?: string[]; untranslated?: string[] }
export async function sendSmsBroadcast(p: { text: string; to: string[] }): Promise<SmsBroadcastResult> {
  try {
    const r = await apiFetch('/sms-broadcast', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(p) })
    const d = await r.json().catch(() => null)
    if (!r.ok) return { ok: false, sent: 0, failed: 0, error: d?.message || d?.error || 'envoi refusé' }
    return { ok: true, sent: Number(d?.sent ?? 0), failed: Number(d?.failed ?? 0), errors: d?.errors ?? [], noPhone: d?.noPhone ?? [] }
  } catch { return { ok: false, sent: 0, failed: 0, error: 'connexion impossible' } }
}

/** Envoi groupé d'une lettre d'information aux candidats sélectionnés. */
export type NewsletterResult = { ok: boolean; sent: number; failed: number; error?: string; errors?: { email: string; error: string }[]; untranslated?: string[]
  /** Destinataires qui n'ont PAS reçu les plans (ou fichiers « après signature ») : pas encore signé. */
  sansPlans?: string[] }
export async function sendNewsletter(p: { subject: string; body: string; to: string[]; documentIds?: number[]; formId?: number | null
  /** Fichiers du projet (« 📁 Fichiers ») : `pf:` / `lf:` / `om:` — un plan ne part qu'aux candidats qui ont signé. */
  pieceKeys?: string[] }): Promise<NewsletterResult> {
  try {
    const r = await apiFetch('/newsletter', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(p) })
    const d = await r.json().catch(() => null)
    if (!r.ok) return { ok: false, sent: 0, failed: 0, error: d?.message || d?.error || 'envoi refusé' }
    return { ok: true, sent: Number(d?.sent ?? 0), failed: Number(d?.failed ?? 0), errors: d?.errors ?? [], untranslated: d?.untranslated ?? [], sansPlans: d?.sansPlans ?? [] }
  } catch {
    return { ok: false, sent: 0, failed: 0, error: 'connexion impossible' }
  }
}

/** Pièces jointes que porterait l'e-mail d'étape — métadonnées seulement. */
export type MailAttachment = { name: string; size: number; origine: 'candidat' | 'etape' | 'suivante'
  /** Identité stable de la pièce (`doc:<id>`, `sf:<id>`, `tf:<id>`) : c'est elle qu'on renvoie dans `attachKeys` pour la garder. */
  key: string
  /** Langue réservée de l'annexe d'étape ('' = toutes) ; `repli` = 'fr' : version française envoyée faute de version dans la langue du candidat. */
  lang?: string; repli?: string
  /** Document généré dont le PDF n'a pas pu être fait : la raison — l'e-mail ne partira pas tant qu'il est coché. */
  erreur?: string }
/** Adresse qui OUVRE une pièce jointe par sa clé (`sf:` annexe d'étape, `tf:`
 *  annexe de modèle, `doc:` document) — le contenu qui partira avec l'e-mail. */
export const urlPiece = (key: string) => `${BASE}/pieces/voir?key=${encodeURIComponent(key)}`
/**
 * Les pièces jointes d'un modèle que reçoit un document dans SA langue — la règle de
 * `tr_annexes_langue` (serveur) : « toutes langues » + celles de sa langue ; sans version dans
 * sa langue alors que d'autres sont réservées, la française (`repli`).
 */
export function piecesDeLangue(files: TemplateFile[] | undefined, lang: string): (TemplateFile & { repli?: boolean })[] {
  const f = files ?? []
  const tout = f.filter((x) => !x.lang)
  const sienne = f.filter((x) => x.lang === lang)
  if (sienne.length || lang === 'fr') return [...tout, ...sienne]
  return [...tout, ...f.filter((x) => x.lang === 'fr').map((x) => ({ ...x, repli: true }))]
}

/** L'accusé automatique d'une nouvelle demande, tel que l'API de la page
 *  franchise le compose (candidat d'exemple, rien n'est envoyé ni écrit). */
export type ApercuAccuse = {
  ok: boolean; error?: string; lang?: string; subject?: string; text?: string; html?: string | null
  annexes?: { name: string; size: number; key: string; lang?: string; repli?: string }[]
  /** Annexes qui ne partiraient pas (fichier introuvable, trop lourd). */
  manque?: string[]
  /** false : pas de traduction en cache — il partirait en français. */
  traduit?: boolean
  /** false : l'étape 1 n'a pas de modèle, l'ancien accusé générique part. */
  etape?: boolean
  smtp?: boolean
  /** Le questionnaire dont l'e-mail porte le lien (0 = aucun lien). */
  formId?: number
  /** `reel` : l'e-mail d'un candidat réel (envoi groupé), pas l'exemple. */
  exemple?: { nom: string; email: string; reel?: boolean }
  /** Le SMS « je viens de vous envoyer un e-mail » qui suivrait (candidat réel seulement). */
  sms?: SmsPremier | null
}

/**
 * Le SMS du premier e-mail composé pour un candidat (lib/sms.php) : `pret`
 * (texte dans sa langue, son mobile) ou la raison pour laquelle il ne part pas.
 */
export type SmsPremier = {
  statut: 'pret' | 'sans_sms' | 'sans_mobile' | 'fixe' | 'non_traduit' | 'trous' | 'envoye' | 'echec'
  to?: string; texte?: string; lang?: string; erreur?: string
  /** Numéro de supervision qui reçoit la copie complète ('' = aucune copie). */
  copie?: string; copieOk?: boolean | null
}
/** Le SMS du premier e-mail d'une fiche : composé (rien ne part). */
export async function smsPremierMail(nom: string): Promise<SmsPremier | null> {
  try {
    const r = await apiFetch('/sms/premier-mail?nom=' + encodeURIComponent(nom))
    const d = await r.json().catch(() => null)
    return d && typeof d === 'object' && d.statut ? d as SmsPremier : null
  } catch { return null }
}
/** Envoie le SMS du premier e-mail d'une fiche (copie complète, fil). */
export async function envoyerSmsPremierMail(nom: string): Promise<SmsPremier> {
  try {
    const r = await apiFetch('/sms/premier-mail', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ nom }) })
    const d = await r.json().catch(() => null)
    return d && typeof d === 'object' && d.statut ? d as SmsPremier : { statut: 'echec', erreur: `réponse illisible (HTTP ${r.status})` }
  } catch { return { statut: 'echec', erreur: 'le serveur ne répond pas' } }
}
/** +32470123456 → « +32 470 12 34 56 » (belge) ; les autres tels quels. */
export const telLisible = (n: string) => /^\+32\d{9}$/.test(n) ? `+32 ${n.slice(3, 6)} ${n.slice(6, 8)} ${n.slice(8, 10)} ${n.slice(10)}` : n
/** Pourquoi le SMS du premier e-mail ne part pas, en clair ('' = il part). */
export function raisonSmsPremier(s: SmsPremier | null | undefined): string {
  if (!s) return ''
  return ({
    sans_sms: 'SMS non connecté (Paramètres → Connexions → SMS)',
    sans_mobile: 'pas de numéro de mobile sur la fiche',
    fixe: `${telLisible(s.to ?? '') || 'ce numéro'} est un fixe`,
    non_traduit: `pas de traduction du SMS en ${({ nl: 'néerlandais', en: 'anglais' } as Record<string, string>)[s.lang ?? ''] ?? s.lang} (Paramètres → Connexions → SMS)`,
    trous: 'le modèle cite une variable inconnue',
    echec: s.erreur || 'refusé par SMSAPI',
  } as Record<string, string>)[s.statut] ?? ''
}
/** `email` : composé pour CE candidat (sa langue, son nom), rien n'est créé. */
export async function apercuAccuse(lang: string, email?: string): Promise<ApercuAccuse> {
  try {
    const r = await apiFetch('/accuse/apercu?lang=' + encodeURIComponent(lang) + (email ? '&email=' + encodeURIComponent(email) : ''))
    const d = await r.json().catch(() => null)
    return d && typeof d === 'object' ? d as ApercuAccuse : { ok: false, error: `Réponse illisible (HTTP ${r.status}).` }
  } catch { return { ok: false, error: 'Le serveur ne répond pas.' } }
}

/** Les e-mails d'étape partis (prospect, étiquettes, date), par fiche — l'entonnoir d'une étape. */
export async function mailsEtapes(): Promise<Map<string, { tags: string[]; at: string }[]>> {
  const m = new Map<string, { tags: string[]; at: string }[]>()
  try {
    const r = await apiFetch('/messages/etapes')
    const d = r.ok ? await r.json() : null
    for (const x of Array.isArray(d?.mails) ? d.mails : []) {
      const l = m.get(String(x.p)) ?? []
      l.push({ tags: Array.isArray(x.tags) ? x.tags.map(String) : [], at: String(x.at ?? '') })
      m.set(String(x.p), l)
    }
  } catch { /* sans e-mails : les cases « e-mail » restent à cocher */ }
  return m
}

/** Résultat de l'envoi du 1er e-mail à UN candidat (fl_premier_mail, API franchise). */
export type PremierMailEnvoi = {
  email: string; nom?: string
  /** `recent` : « Renvoyer l'étape 1 » — un e-mail lui est déjà parti il y a moins de 24 h. */
  statut: 'envoye' | 'echec' | 'deja' | 'recent' | 'non_traduit' | 'arrete' | 'introuvable' | 'sans_smtp' | 'adresse_invalide'
  erreur?: string | null; lang?: string; sujet?: string
  /** Le SMS qui a suivi l'e-mail (case « + SMS » cochée, e-mail parti). */
  sms?: { statut: SmsPremier['statut']; to?: string; erreur?: string }
}
/** Envoi groupé du 1er e-mail (« Dossier reçu ») : dix adresses au plus par appel. `sms` : la case « + SMS ».
 *  `renvoi` : « Renvoyer l'étape 1 » — aussi à qui l'a déjà reçu (le serveur n'arrête qu'un envoi de moins de 24 h). */
export async function envoyerPremierMail(emails: string[], sms = false, renvoi = false): Promise<{ ok: boolean; error?: string; resultats?: PremierMailEnvoi[] }> {
  try {
    const r = await apiFetch('/premier-mail/envoyer', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ emails, ...(sms ? { sms: true } : {}), ...(renvoi ? { renvoi: true } : {}) }) })
    const d = await r.json().catch(() => null)
    return d && typeof d === 'object' ? d : { ok: false, error: `Réponse illisible (HTTP ${r.status}).` }
  } catch { return { ok: false, error: 'Le serveur ne répond pas.' } }
}

export async function stageAttachments(q: { prospect?: string; stage?: string; stageIdx?: number; nextIdx?: number; lang?: string }): Promise<{ attachments: MailAttachment[]; total: number; limit: number }> {
  const p = new URLSearchParams()
  if (q.prospect) p.set('prospect', q.prospect)
  if (q.lang) p.set('lang', q.lang)
  if (q.stage) p.set('stage', q.stage)
  if (q.stageIdx !== undefined) p.set('stageIdx', String(q.stageIdx))
  if (q.nextIdx !== undefined) p.set('nextIdx', String(q.nextIdx))
  const vide = { attachments: [] as MailAttachment[], total: 0, limit: 18 * 1024 * 1024 }
  try {
    const r = await apiFetch(`/messages/attachments?${p.toString()}`)
    if (!r.ok) return vide
    const d = await r.json()
    return { attachments: Array.isArray(d?.attachments) ? d.attachments : [], total: Number(d?.total ?? 0), limit: Number(d?.limit ?? 18 * 1024 * 1024) }
  } catch {
    // Best-effort : un aperçu de pièces jointes ne doit jamais empêcher de
    // composer l'e-mail.
    return vide
  }
}

export async function listStageFiles(): Promise<StageFile[]> {
  try { const r = await apiFetch('/stage-files'); if (!r.ok) return []; const d = await r.json(); return Array.isArray(d?.files) ? d.files : [] } catch { return [] }
}
export type UploadResult = { id: number | null; error?: string }
export async function uploadStageFile(stageIdx: number, file: File, name?: string, lang?: string): Promise<UploadResult> {
  try {
    const fd = new FormData(); fd.append('file', file); fd.append('stageIdx', String(stageIdx)); if (name) fd.append('name', name); if (lang) fd.append('lang', lang)
    const r = await apiFetch('/stage-files', { method: 'POST', body: fd })
    const d = await r.json().catch(() => null)
    if (!r.ok) {
      if (r.status === 413) return { id: null, error: (d && d.detail) || 'Fichier trop volumineux pour le serveur.' }
      return { id: null, error: (d && (d.detail || d.error)) || `Échec (HTTP ${r.status}).` }
    }
    return { id: (d && d.id) ?? null }
  } catch (e) { return { id: null, error: 'Réseau indisponible.' } }
}
/** Réserve une annexe d'étape à une langue de candidat ('' = toutes les langues). */
export async function setStageFileLang(id: number, lang: string): Promise<boolean> {
  try { const r = await apiFetch(`/stage-files/${id}`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ lang }) }); return r.ok } catch { return false }
}
export async function deleteStageFile(id: number): Promise<boolean> {
  try { const r = await apiFetch(`/stage-files/${id}`, { method: 'DELETE' }); return r.ok } catch { return false }
}
/** Un document de la bibliothèque devient une annexe de l'étape (`lang` : '' = toutes les langues). */
export async function annexeDepuisDocument(documentId: number, stageIdx: number, lang: string): Promise<{ ok: boolean; error?: string }> {
  try {
    const r = await apiFetch('/stage-files/depuis-document', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ documentId, stageIdx, lang }) })
    const d = await r.json().catch(() => null)
    return d && typeof d.ok === 'boolean' ? d : { ok: false, error: `Réponse illisible (HTTP ${r.status}).` }
  } catch { return { ok: false, error: 'Connexion impossible.' } }
}
/** Retire une annexe de son étape ; le fichier reste (ou entre) dans la bibliothèque (`bibliotheque` : 'deja' | 'copie'). */
export async function retirerAnnexeEtape(id: number): Promise<{ ok: boolean; error?: string; bibliotheque?: 'deja' | 'copie' }> {
  try {
    const r = await apiFetch(`/stage-files/${id}/retirer`, { method: 'POST' })
    const d = await r.json().catch(() => null)
    return d && typeof d.ok === 'boolean' ? d : { ok: false, error: `Réponse illisible (HTTP ${r.status}).` }
  } catch { return { ok: false, error: 'Connexion impossible.' } }
}

/** Valeurs des variables de documents retenues pour un candidat (DIP, contrat) :
 *  ce qui a été saisi pour son DIP revient à la génération de son contrat. */
/** Les valeurs déjà retenues d'une variable pour tous les candidats (la plus utilisée d'abord) : la liste qui « retient ». */
export async function choixDocValeur(cle: string): Promise<string[]> {
  try {
    const r = await apiFetch(`/doc-valeurs/choix?cle=${encodeURIComponent(cle)}`)
    if (!r.ok) return []
    const d = await r.json().catch(() => null)
    return Array.isArray(d?.choix) ? d.choix.filter((x: unknown): x is string => typeof x === 'string') : []
  } catch { return [] }
}
export async function lireDocValeurs(prospect: string): Promise<Record<string, string>> {
  try {
    const r = await apiFetch(`/doc-valeurs?prospect=${encodeURIComponent(prospect)}`)
    if (!r.ok) return {}
    const d = await r.json().catch(() => null)
    return d && d.valeurs && typeof d.valeurs === 'object' ? d.valeurs : {}
  } catch { return {} }
}
/** Zone de chalandise d'un emplacement : ses codes postaux (un code = une seule zone). */
export type ZoneOrigine = 'cercle' | 'forme' | 'commune' | 'province' | 'manuel'
export type ZoneCp = { cp: string; origine: ZoneOrigine }
export type ZoneLieu = { oppId: number; lieu: string; exclusif: boolean; cps: ZoneCp[] }
/** null = lecture impossible (jamais confondue avec « aucune zone »). */
export async function listZones(): Promise<ZoneLieu[] | null> {
  try {
    const r = await apiFetch('/opportunities/zones')
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return d && Array.isArray(d.zones) ? d.zones : null
  } catch { return null }
}
/** Points de vente du réseau pour le DIP : boutiques actives du Cockpit, et celles sous franchise. */
export type BoutiquesReseau = {
  ok: boolean; erreur?: string | null; pointsVente: number | null; franchises: number | null; franchiseLue?: boolean
  boutiques: { nom: string; zone: string; franchise: boolean | null }[]; lu?: string
}
export async function lireBoutiquesReseau(frais = false): Promise<BoutiquesReseau | null> {
  try {
    const r = await apiFetch('/reseau/boutiques' + (frais ? '?frais=1' : ''))
    const d = await r.json().catch(() => null)
    return d && typeof d === 'object' ? { ...d, boutiques: Array.isArray(d.boutiques) ? d.boutiques : [] } : null
  } catch { return null }
}
export async function ecrireZone(oppId: number, cps: ZoneCp[], exclusif: boolean): Promise<{ ok: true } | { ok: false; conflits?: { cp: string; lieu: string }[]; error?: string }> {
  try {
    const r = await apiFetch(`/opportunities/${oppId}/zone`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ cps, exclusif }) })
    const d = await r.json().catch(() => null)
    if (r.ok && d?.ok) return { ok: true }
    return { ok: false, conflits: d?.conflits, error: d?.error ?? `HTTP ${r.status}` }
  } catch { return { ok: false, error: 'reseau' } }
}

/** Référentiel de formation de TF Buddy (Franchise Buddy), lu par le serveur avec le compte
 *  consultant du BO consultant. `erreur` + `perime` = TF Buddy muet, dernière lecture. */
export type TfbCompetence = { id: number; categorie: string; sousCategorie: string; nom: string; description: string; verification: string }
export type TfbFormation = { id: number; code: string; nom: string; categorie: string; sousCategorie: string; description: string }
export type TfbReferentiel = { ok: boolean; at?: string; erreur?: string; perime?: boolean; competences: TfbCompetence[]; formations: TfbFormation[] }
export async function lireTfbuddy(force = false): Promise<TfbReferentiel | null> {
  try {
    const r = await apiFetch('/tfbuddy' + (force ? '?force=1' : ''))
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return d && typeof d === 'object' ? { ...d, competences: d.competences ?? [], formations: d.formations ?? [] } : null
  } catch { return null }
}

/** Suivi franchisé (plan 4) : la bascule du CRM vers le cockpit et l'état du cockpit (GET integration/etat). */
export type EtatSuivi = { actif: boolean; cockpit: { joignable: boolean; actif: boolean; migration: boolean } }
/** null = lecture impossible. */
export async function lireEtatSuivi(): Promise<EtatSuivi | null> {
  try {
    const r = await apiFetch('/suivi-franchise/etat')
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return d && typeof d === 'object' && d.cockpit ? { actif: !!d.actif, cockpit: { joignable: !!d.cockpit.joignable, actif: !!d.cockpit.actif, migration: !!d.cockpit.migration } } : null
  } catch { return null }
}
/** Bascule (administrateur). Refusée (`cockpit`) tant que le cockpit n'est pas allumé et migré : `message` dit pourquoi. */
/** Le rattrapage tout de suite après l'allumage : dossiers signés passés, échecs (repris par le rattrapage horaire). */
export type RattrapageSuivi = { passes: number; echecs: number; erreur?: string }
export async function basculerSuivi(actif: boolean): Promise<{ ok: true; actif: boolean; rattrapage?: RattrapageSuivi } | { ok: false; error: string; message?: string }> {
  try {
    const r = await apiFetch('/suivi-franchise/bascule', { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ actif }) })
    const d = await r.json().catch(() => null)
    if (r.ok && d?.ok) return { ok: true, actif: !!d.actif, ...(d.rattrapage && typeof d.rattrapage.passes === 'number' ? { rattrapage: d.rattrapage as RattrapageSuivi } : {}) }
    return { ok: false, error: String(d?.error || 'http_' + r.status), message: typeof d?.message === 'string' ? d.message : undefined }
  } catch { return { ok: false, error: 'reseau' } }
}
/** Lien signé (5 minutes) vers le dossier d'une fiche au Suivi franchisé ; candId 0 = la page des dossiers.
 *  `pasPasse` : la fiche n'est pas encore passée (404 `pas_passe`) — distinct d'une lecture impossible (`pasPasse` faux). */
export async function lienSuivi(candId: number): Promise<{ ok: true; url: string } | { ok: false; pasPasse: boolean }> {
  try {
    const r = await apiFetch('/suivi-franchise/lien?cand=' + encodeURIComponent(String(candId)))
    const d = await r.json().catch(() => null)
    if (r.ok && typeof d?.url === 'string' && d.url) return { ok: true, url: d.url }
    return { ok: false, pasPasse: r.status === 404 && d?.error === 'pas_passe' }
  } catch { return { ok: false, pasPasse: false } }
}
/** Le passage de relais d'une fiche signée au Suivi franchisé (POST /suivi-franchise/passer). `valider` : la validation de
 *  l'étape « Signature » (le serveur pose lui-même sa date : relire l'état ensuite). Refus : `message` dit pourquoi. */
export async function passerSuivi(candId: number, valider: boolean): Promise<{ ok: true; id: number; cree: boolean } | { ok: false; erreur: string; message: string }> {
  try {
    const r = await apiFetch('/suivi-franchise/passer', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(valider ? { cand: candId, valider: true } : { cand: candId }) })
    const d = await r.json().catch(() => null)
    if (r.ok && d?.ok) return { ok: true, id: Number(d.id), cree: !!d.cree }
    return { ok: false, erreur: String(d?.erreur || d?.error || 'http_' + r.status), message: typeof d?.message === 'string' && d.message ? d.message : `Le Suivi franchisé n’a pas répondu (HTTP ${r.status}) : rien n’a été passé.` }
  } catch { return { ok: false, erreur: 'reseau', message: 'Le serveur ne répond pas : rien n’a été passé, réessayez.' } }
}
/** « Arrêter » / « Rouvrir » une fiche PASSÉE au Suivi franchisé : le dossier du cockpit suit, AVANT que la fiche ne change
 *  (POST /suivi-franchise/statut). Éteint ou fiche pas passée : rien n'est demandé ({ok: true}). Refus (cockpit muet,
 *  dossier abouti…) : `message` dit pourquoi, et l'écran ne change rien. */
export async function statutSuivi(candId: number, statut: 'arrete' | 'ouvert', motif: string): Promise<{ ok: true } | { ok: false; message: string }> {
  try {
    const r = await apiFetch('/suivi-franchise/statut', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ cand: candId, statut, motif }) })
    const d = await r.json().catch(() => null)
    if (r.ok && d?.ok) return { ok: true }
    const quoi = statut === 'arrete' ? 'arrêté' : 'rouvert'
    return { ok: false, message: typeof d?.message === 'string' && d.message ? d.message : `Le Suivi franchisé n’a pas répondu (HTTP ${r.status}) : le parcours n’a pas été ${quoi}.` }
  } catch { return { ok: false, message: `Le serveur ne répond pas : le parcours n’a pas été ${statut === 'arrete' ? 'arrêté' : 'rouvert'}, réessayez.` } }
}
/** La pastille d'une fiche passée : son dossier au cockpit (gardé 60 s par le serveur). Pas encore passée : `signe` = la
 *  règle du passage de relais (pièce DocuSign comprise) — la fiche propose « Envoyer ». null = lecture impossible. */
export type DossierSuivi = { passe: boolean; signe?: boolean; id?: number | null; etape?: number; etapeNom?: string; total?: number | null; ouverture?: string | null; joursRestants?: number | null; statut?: string }
export async function lireDossierSuivi(candId: number): Promise<DossierSuivi | null> {
  try {
    const r = await apiFetch('/suivi-franchise/dossier?cand=' + encodeURIComponent(String(candId)))
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return d && typeof d.passe === 'boolean' ? d as DossierSuivi : null
  } catch { return null }
}

/** Conditions du contrat : valeurs du RÉSEAU (tous les DIP) et, au besoin, adaptées pour un
 *  emplacement (clé = son id). null = lecture impossible. */
export type DocTermes = { reseau: Record<string, string>; lieux: Record<string, Record<string, string>> }
export async function lireDocTermes(): Promise<DocTermes | null> {
  try {
    const r = await apiFetch('/doc-termes')
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return d && typeof d === 'object' ? { reseau: d.reseau ?? {}, lieux: d.lieux ?? {} } : null
  } catch { return null }
}
/** Chaîne des contrats (Registre légal) : l'ordre des modèles de contrat, leur
 *  déclencheur (`etape` : l'étape où le modèle est relié · `avec` : dans le même geste
 *  qu'un autre maillon · `demande` : à la demande, après la signature), leur condition
 *  et s'ils sont obligatoires. `etape` n'est envoyé qu'à l'enregistrement (le serveur
 *  relie alors le modèle à cette étape). */
export type CondChaine = 'toujours' | 'pret' | 'associe' | 'constituee' | 'formation' | 'deux' | 'signe'
export type MaillonChaine = { code: string; dec: 'etape' | 'avec' | 'demande'; avec?: string; cond: CondChaine; oblig: boolean; etape?: string }
export type ChaineContrats = { chaine: MaillonChaine[]; enregistree: boolean; defaut: MaillonChaine[] }
export async function lireChaine(): Promise<ChaineContrats | null> {
  try {
    const r = await apiFetch('/contrats/chaine')
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return d && Array.isArray(d.chaine) ? { chaine: d.chaine, enregistree: !!d.enregistree, defaut: Array.isArray(d.defaut) ? d.defaut : [] } : null
  } catch { return null }
}
export async function ecrireChaine(chaine: MaillonChaine[]): Promise<{ ok: true; d: ChaineContrats } | { ok: false; error: string; code?: string }> {
  try {
    const r = await apiFetch('/contrats/chaine', { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ chaine }) })
    const d = await r.json().catch(() => null)
    if (r.ok && d?.ok) return { ok: true, d: { chaine: d.chaine, enregistree: true, defaut: d.defaut ?? [] } }
    return { ok: false, error: d?.error ?? `HTTP ${r.status}`, code: d?.code }
  } catch { return { ok: false, error: 'reseau' } }
}
/** portee = 'reseau' ou 'opp:<id>' ; une valeur vide revient au réseau (ou au défaut du modèle). */
/** Ce qu'on lit dans les fichiers d'une annexe à pièce (annexe 2 : certificats de marque). */
export type LectureAnnexe = {
  ok: boolean; cles: string[]; champs: Record<string, string>; outil: boolean
  fichiers: { nom: string; key: string; lang: string; lisible: boolean; champs: Record<string, string>; extrait: string }[]
}
export async function lireAnnexe(code: string): Promise<LectureAnnexe | null> {
  try {
    const r = await apiFetch(`/legal/annexe-lire/${encodeURIComponent(code)}`)
    if (!r.ok) return null
    return await r.json() as LectureAnnexe
  } catch { return null }
}
export async function ecrireDocTermes(portee: string, valeurs: Record<string, string>): Promise<DocTermes | null> {
  try {
    const r = await apiFetch('/doc-termes', { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ portee, valeurs }) })
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return d && d.ok ? { reseau: d.reseau ?? {}, lieux: d.lieux ?? {} } : null
  } catch { return null }
}

export async function retenirDocValeurs(prospect: string, valeurs: Record<string, string>): Promise<boolean> {
  try {
    const r = await apiFetch('/doc-valeurs', { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ prospect, valeurs }) })
    return r.ok
  } catch { return false }
}

// Annexes attachées à un modèle de document (ex. annexes d'un DIP).
export async function listTemplateFiles(templateId: number): Promise<TemplateFile[]> {
  try { const r = await apiFetch(`/template-files?templateId=${templateId}`); if (!r.ok) return []; const d = await r.json(); return Array.isArray(d?.files) ? d.files : [] } catch { return [] }
}
export async function uploadTemplateFile(templateId: number, file: File, name?: string): Promise<UploadResult> {
  try {
    const fd = new FormData(); fd.append('file', file); fd.append('templateId', String(templateId)); if (name) fd.append('name', name)
    const r = await apiFetch('/template-files', { method: 'POST', body: fd })
    const d = await r.json().catch(() => null)
    if (!r.ok) {
      if (r.status === 413) return { id: null, error: (d && d.detail) || 'Fichier trop volumineux pour le serveur.' }
      return { id: null, error: (d && (d.detail || d.error)) || `Échec (HTTP ${r.status}).` }
    }
    return { id: (d && d.id) ?? null }
  } catch { return { id: null, error: 'Réseau indisponible.' } }
}
export async function deleteTemplateFile(id: number): Promise<boolean> {
  try { const r = await apiFetch(`/template-files/${id}`, { method: 'DELETE' }); return r.ok } catch { return false }
}

export async function sendMessage(data: {
  prospect?: string | null; direction?: MsgDirection; channel?: MsgChannel
  to?: string; cc?: string; subject?: string; body: string; tags?: string[]
  /** Étape à joindre : ses documents sont ajoutés en pièces jointes (clôture d'étape). */
  annexesStage?: string
  /** Un document précis (crm_documents.id) à joindre — envoi ciblé depuis le panneau d'étape. */
  attachDocumentId?: number
  /** Plusieurs annexes de la bibliothèque de documents (10 au plus). */
  attachDocumentIds?: number[]
  /** Annexes PDF fixes de l'étape (par index) + de la prochaine étape (préparation). */
  stageFileIdx?: number; nextStageFileIdx?: number
  /** Les pièces AUTOMATIQUES gardées (clés de `stageAttachments`) : une pièce
   *  absente ne part pas. Clé absente = tout part (comportement d'avant). */
  attachKeys?: string[]
  /** Secret présent dans le corps (mot de passe de l'espace candidat) : envoyé
   *  au candidat, masqué dans la copie gardée par la Messagerie. */
  secret?: string
  /** Langue du destinataire : mise en page (pied, libellés des boutons) dans
   *  sa langue. Le corps, lui, est déjà traduit par l'appelant. */
  lang?: 'fr' | 'nl' | 'en'
}): Promise<{ ok: boolean; id?: number; status?: MsgStatus; error?: string | null }> {
  try {
    const r = await apiFetch('/messages', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
    const d = await r.json().catch(() => null)
    if (!r.ok) return { ok: false, error: (d && d.error) || 'error' }
    return { ok: true, id: d?.id, status: d?.status, error: d?.error ?? null }
  } catch { return { ok: false, error: 'network' } }
}

export async function resendMessage(id: number): Promise<{ ok: boolean; status?: MsgStatus; error?: string | null }> {
  try {
    const r = await apiFetch(`/messages/${id}/resend`, { method: 'POST' })
    const d = await r.json().catch(() => null)
    if (!r.ok) return { ok: false, error: (d && d.error) || 'error' }
    return { ok: !!d?.ok, status: d?.status, error: d?.error ?? null }
  } catch { return { ok: false, error: 'network' } }
}

/** Masque (ou réaffiche) un message — jamais de suppression. */
export async function hideMessage(id: number, hidden: boolean): Promise<boolean> {
  try { const r = await apiFetch(`/messages/${id}/hidden`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ hidden }) }); return r.ok } catch { return false }
}

/** Upload a photo for an opportunity; returns the stored web path or null. */
export async function uploadOpportunityPhoto(id: number, file: File): Promise<string | null> {
  try {
    const blob = await shrinkImage(file)
    // Keep a .jpg name when we re-encoded to JPEG so the server's extension check passes.
    const name = blob !== file ? file.name.replace(/\.[^.]+$/, '') + '.jpg' : file.name
    const fd = new FormData()
    fd.append('photo', blob, name)
    const r = await apiFetch(`/opportunities/${id}/photo`, { method: 'POST', body: fd })
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return (d && d.photo) || null
  } catch { return null }
}


/** SMS de test — un numéro, un bouton (Paramètres → SMS). */
export async function testSms(to: string): Promise<{ ok: boolean; to?: string; error?: string }> {
  try {
    const r = await apiFetch('/settings/test-sms', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ to }) })
    const d = await r.json().catch(() => null)
    return { ok: !!d?.ok, to: d?.to, error: d?.message || d?.error || (r.ok ? '' : 'error') }
  } catch { return { ok: false, error: 'network' } }
}

/** SMS ou WhatsApp d'accompagnement du dossier. `text` vide = modèle des Paramètres. */
export async function sendSms(candidate: string, text?: string, channel: 'sms' | 'whatsapp' = 'sms', tags?: string[]): Promise<{ ok: boolean; to?: string; bcc?: string; bccOk?: boolean; error?: string }> {
  try {
    const r = await apiFetch('/sms', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ candidate, channel, ...(text ? { text } : {}), ...(tags?.length ? { tags } : {}) }) })
    const d = await r.json().catch(() => null)
    return { ok: !!d?.ok, to: d?.to, bcc: d?.bcc, bccOk: !!d?.bccOk, error: d?.message || d?.error || (r.ok ? '' : 'error') }
  } catch { return { ok: false, error: 'network' } }
}


/** Lien nominatif vers la page publique d'un questionnaire (un candidat, un formulaire). */
export async function formPublicLink(formId: number, email: string, candidate?: string, days = 30): Promise<string> {
  try {
    const r = await apiFetch(`/forms/${formId}/link`, {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email, candidate: candidate ?? '', days }),
    })
    if (!r.ok) return ''
    const d = await r.json().catch(() => null)
    return String(d?.link ?? '')
  } catch { return '' }
}

/* ---- Créneaux de rendez-vous proposés au candidat -------------------------
 * Ils n'étaient gérables nulle part : la table n'était peuplée que par le
 * script d'installation. Ces trois appels ouvrent enfin la porte. */
export type AgendaSlot = {
  id: number; startsAt: string; dayLabel: string; timeLabel: string
  durationMin: number; location: string; booked: boolean; bookedBy: string; active: boolean
}
export async function listSlots(): Promise<AgendaSlot[]> {
  try {
    const r = await apiFetch('/agenda-slots')
    if (!r.ok) return []
    const d = await r.json().catch(() => null)
    return Array.isArray(d?.slots) ? d.slots : []
  } catch { return [] }
}
/** Génère une plage de créneaux. Renvoie le compte, ou le message de refus. */
export async function createSlots(data: {
  from: string; to: string; hours: string[]; days: number[]; durationMin: number; location: string
}): Promise<{ created: number; skipped: number } | string> {
  try {
    const r = await apiFetch('/agenda-slots', {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data),
    })
    const d = await r.json().catch(() => null)
    if (!r.ok) return (d && d.message) || 'Création impossible.'
    return { created: Number(d?.created ?? 0), skipped: Number(d?.skipped ?? 0) }
  } catch { return 'Connexion impossible.' }
}
/** Renvoie null si tout va bien, sinon le message expliquant le refus. */
export async function deleteSlot(id: number): Promise<string | null> {
  try {
    const r = await apiFetch(`/agenda-slots/${id}`, { method: 'DELETE' })
    if (r.ok) return null
    const d = await r.json().catch(() => null)
    return (d && d.message) || 'Suppression impossible.'
  } catch { return 'Connexion impossible.' }
}

/* ---- Journées d'immersion en boutique -------------------------------
 * Une journée = un candidat, une date, un point de vente. Elle porte N
 * évaluations, une par accompagnant. Le document reste INTERNE : il n'est
 * jamais exposé au candidat, ni par le portail ni par un e-mail d'étape.
 * ------------------------------------------------------------------ */
export type ImmersionEval = {
  id: number; dayId: number
  hostName: string; hostRole: string; hostEmail: string
  /** Date d'envoi du lien nominatif à l'accompagnant. */
  sentAt: string | null
  arrivee: string; depart: string
  /** Les cinq notes, dans l'ordre des questions ; null tant que non rendu. */
  notes: (number | null)[]
  score: number | null
  lecture: { cle: string; texte: string }
  decision: '' | 'GO' | 'NOGO'
  justification: string; verbatim: string; aCreuser: string
  pieceJointe: string
  submittedAt: string | null
}
export type ImmersionDay = {
  id: number; candidate: string; date: string
  oppId: number | null; spot: string
  createdBy: string; createdAt: string
  evals: ImmersionEval[]
  /** 'partiel' tant qu'un accompagnant n'a pas rendu ; sinon GO / NOGO / divergent. */
  decision: 'partiel' | 'GO' | 'NOGO' | 'divergent'
  scoreMoyen: number | null
}

export async function listImmersions(candidate?: string): Promise<ImmersionDay[]> {
  try {
    const q = candidate ? '?candidate=' + encodeURIComponent(candidate) : ''
    const r = await apiFetch('/immersions' + q)
    if (!r.ok) return []
    const d = await r.json()
    return Array.isArray(d?.days) ? d.days : []
  } catch { return [] }
}

/**
 * Organise une journée et envoie son lien à chaque accompagnant.
 * `sent` compte les envois réussis, `failed` liste les adresses injoignables :
 * une journée créée dont les liens ne sont pas partis doit se voir.
 */
export async function createImmersionDay(data: {
  candidate: string; date: string; oppId?: number | null; spot?: string
  hosts: { name: string; role?: string; email: string }[]
}): Promise<{ days: ImmersionDay[]; sent: number; failed: string[] } | string> {
  try {
    const r = await apiFetch('/immersions', {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data),
    })
    const d = await r.json().catch(() => null)
    if (!r.ok) return (d && d.message) || "La journée n'a pas pu être créée."
    return { days: Array.isArray(d?.days) ? d.days : [], sent: Number(d?.sent ?? 0), failed: Array.isArray(d?.failed) ? d.failed : [] }
  } catch { return 'Connexion impossible.' }
}

/** Régénère le jeton d'un accompagnant et lui renvoie son lien. */
export async function resendImmersionLink(evalId: number): Promise<string | null> {
  try {
    const r = await apiFetch(`/immersions/${evalId}/relance`, { method: 'POST' })
    if (r.ok) return null
    const d = await r.json().catch(() => null)
    return (d && d.message) || "Le lien n'a pas pu être renvoyé."
  } catch { return 'Connexion impossible.' }
}

/** Supprime une journée — refusé si une évaluation a déjà été rendue. */
export async function deleteImmersionDay(id: number): Promise<{ days: ImmersionDay[] } | string> {
  try {
    const r = await apiFetch(`/immersions/${id}`, { method: 'DELETE' })
    const d = await r.json().catch(() => null)
    if (!r.ok) return (d && d.message) || 'Suppression impossible.'
    return { days: Array.isArray(d?.days) ? d.days : [] }
  } catch { return 'Connexion impossible.' }
}

/* ---- Évaluation d'immersion par jeton ---------------------------------
 * Ces deux appels n'utilisent PAS apiFetch : l'accompagnant n'a pas de
 * session, et un 401 ne doit surtout pas le renvoyer vers l'écran de
 * connexion d'un CRM auquel il n'a pas accès. C'est le jeton qui autorise.
 * ------------------------------------------------------------------- */
export type ImmersionInvite = {
  candidate: string; date: string; spot: string
  hostName: string; hostRole: string
  done: boolean
}

export async function getImmersionInvite(token: string): Promise<ImmersionInvite | string> {
  try {
    const r = await fetch(`${BASE}/public/immersion?t=${encodeURIComponent(token)}`)
    const d = await r.json().catch(() => null)
    if (!r.ok || !d?.ok) return (d && d.message) || "Ce lien n'est plus valable."
    return {
      candidate: String(d.candidate ?? ''), date: String(d.date ?? ''), spot: String(d.spot ?? ''),
      hostName: String(d.hostName ?? ''), hostRole: String(d.hostRole ?? ''), done: !!d.done,
    }
  } catch { return 'Connexion impossible. Réessayez dans un instant.' }
}

/** Renvoie le score en cas de succès, sinon le message expliquant le refus. */
export async function submitImmersion(data: {
  t: string; q1: number; q2: number; q3: number; q4: number; q5: number
  decision: 'GO' | 'NOGO'; arrivee: string; depart: string
  justification: string; verbatim?: string; aCreuser?: string
}): Promise<{ score: number; lecture: { cle: string; texte: string } } | string> {
  try {
    const r = await fetch(`${BASE}/public/immersion`, {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data),
    })
    const d = await r.json().catch(() => null)
    if (!r.ok || !d?.ok) return (d && d.message) || "L'évaluation n'a pas pu être enregistrée."
    return { score: Number(d.score ?? 0), lecture: d.lecture ?? { cle: '', texte: '' } }
  } catch { return 'Connexion impossible. Réessayez dans un instant.' }
}

/* ---- Formulaires Facebook / Instagram (Meta Lead Ads) ---- */
export type MetaEtape = { titre: string; ok: boolean; detail: string }
/** Vérifie la Page et le jeton, abonne la Page et l'application (adresse de rappel).
 *  `settings` : les réglages après la connexion (adresse de rappel figée, jeton
 *  de Page échangé) — absents quand elle s'arrête avant (réglages manquants, refus). */
/** « ↩ Revenir à l'application précédente » (gardée avant l'ancienne reprise de celle de Social & Ads) : les réglages à jour, ou l'erreur. */
export async function repriseSocial(_annuler = true): Promise<{ ok: boolean; settings?: AiSettings; error?: string }> {
  try {
    const r = await apiFetch('/meta/reprendre-social/annuler', { method: 'POST' })
    const d = await r.json().catch(() => null)
    return d && typeof d.ok === 'boolean' ? d : { ok: false, error: 'Réponse inattendue du serveur.' }
  } catch { return { ok: false, error: 'Serveur injoignable.' } }
}
export async function metaConnect(): Promise<{ ok: boolean; etapes: MetaEtape[]; settings?: AiSettings }> {
  try {
    const r = await apiFetch('/meta/connect', { method: 'POST' })
    const d = await r.json().catch(() => null)
    return d && Array.isArray(d.etapes) ? d : { ok: false, etapes: [{ titre: 'Connexion', ok: false, detail: 'Réponse inattendue du serveur.' }] }
  } catch { return { ok: false, etapes: [{ titre: 'Connexion', ok: false, detail: 'Serveur injoignable.' }] } }
}
export type MetaBilan = {
  ok: boolean; error?: string | null; formulaires?: number; vus?: number; crees?: number; existants?: number; deja?: number; erreurs?: number; sansEmail?: number
  /** Leads d'un formulaire non validé : gardés au journal, sans fiche. */
  enAttente?: number
  /** Import silencieux : fiches créées sans accusé au candidat ni alerte à l'équipe. */
  silencieux?: boolean
  /** Leads vus mais pas examinés (plafond de 150 fiches par passage) : à relancer. */
  restants?: number
  /** Réglages relus après l'import (le rattrapage horaire a-t-il démarré ?). */
  settings?: AiSettings
}
/** Relit les leads des `jours` derniers jours. `silencieux` (import
 *  d'historique) : aucun e-mail ne part, ni au candidat ni à l'équipe. */
/** Un maillon vérifié par la sonde Meta (GET seulement) et ce que Meta y a répondu. */
export type SondeEtape = {
  titre: string; http: number; ok: boolean; message?: string; type?: string; code?: string; error_subcode?: string
  error_user_title?: string; error_user_msg?: string; fbtrace_id?: string; reseau?: string; nom?: string; nombre?: number
  jeton?: { valide: boolean; type: string; app: string; expire: string | null; permissions: string[]; erreur: string | null }
  entetes?: Record<string, string>
}
export type SondeEtat = 'ok' | 'bloquee' | 'secret' | 'jeton' | 'permission' | 'limite' | 'reseau' | 'erreur' | 'non_configure'
/** Dernier passage de la sonde Meta : verdict, cause, conseil, détail, historique des changements. */
export type SondeMeta = {
  at?: string; etat: SondeEtat; depuis?: string; raison?: string; meta?: string[]; conseil?: string; usage?: number | null
  app?: string; lien?: string; etapes?: SondeEtape[]
  historique?: { at: string; etat: SondeEtat; raison: string; meta?: string[] }[]
}
/** Lit la sonde (un nouveau passage si le dernier a plus de 15 min) ; `maintenant` = passage immédiat. */
export async function lireSonde(maintenant = false): Promise<SondeMeta | null> {
  try {
    const r = await apiFetch('/meta/sonde', { method: maintenant ? 'POST' : 'GET' })
    const d = r.ok ? await r.json() : null
    return d && typeof d.etat === 'string' ? d as SondeMeta : null
  } catch { return null }
}
export async function metaSync(jours: number, silencieux = false): Promise<MetaBilan> {
  try {
    const r = await apiFetch('/meta/sync', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ jours, silencieux }) })
    const d = await r.json().catch(() => null)
    return d && typeof d.ok === 'boolean' ? d : { ok: false, error: 'Réponse inattendue du serveur.' }
  } catch { return { ok: false, error: 'Serveur injoignable.' } }
}
/** « ↻ Rafraîchir » (écran Leads) : le rattrapage horaire du cron (trois
 *  jours), tout de suite. Silencieux tant que le rattrapage automatique n'a pas
 *  démarré (`silencieux` dans le bilan) ; il n'ouvre rien lui-même. */
export async function metaRefresh(): Promise<MetaBilan> {
  try {
    const r = await apiFetch('/meta/refresh', { method: 'POST' })
    const d = await r.json().catch(() => null)
    return d && typeof d.ok === 'boolean' ? d : { ok: false, error: 'Réponse inattendue du serveur.' }
  } catch { return { ok: false, error: 'Serveur injoignable.' } }
}
/** Réglage d'un formulaire : '' = la langue déclarée chez Meta ; oppId = emplacement (crm_cd_opportunities). */
export type MetaFormCfg = { lang: '' | 'fr' | 'nl' | 'en'; oppId: number | null; poste?: number | null }
/** Un formulaire de prospects de la Page, tel que Meta le décrit, avec son réglage. */
export type MetaForm = {
  id: string; name: string
  /** ACTIVE, ARCHIVED, DELETED… (tel que Meta le dit). */
  status: string
  /** Locale déclarée chez Meta (nl_BE, en_US…) et la langue CRM qu'elle donne. */
  locale: string; metaLang: 'fr' | 'nl' | 'en'
  lang: MetaFormCfg['lang']; oppId: number | null
  /** Formulaire de recrutement d'un commercial : ses leads deviennent des candidatures à ce poste (Commerciaux). */
  poste?: number | null
  /** Un réglage est enregistré pour ce formulaire. */
  saved: boolean
  /** Emplacement enregistré puis archivé, attribué ou supprimé : ignoré désormais. */
  oppPerdu?: string | null
  /** Emplacement que le nom du formulaire désigne (ville en mot entier), s'il n'y en a qu'un. */
  suggestion: { oppId: number; label: string } | null
  /** Leads arrivés pendant qu'il n'était pas validé : au journal, sans fiche. */
  attente?: number
}
/** Emplacement proposable à un formulaire (non archivé), libellé « Ville — lieu ». */
export type MetaEmplacement = { id: number; label: string; city: string; status: string; kind: string; onLanding: boolean }
/** Formulaires de la Page lus chez Meta + emplacements proposables, en un appel. */
export async function metaForms(): Promise<{ ok: true; forms: MetaForm[]; emplacements: MetaEmplacement[]; postes: { id: number; titre: string; label: string }[]; avertissement?: string | null } | { ok: false; error: string }> {
  try {
    const r = await apiFetch('/meta/forms')
    const d = await r.json().catch(() => null)
    if (d?.ok === true && Array.isArray(d.forms)) return { ok: true, forms: d.forms, emplacements: Array.isArray(d.emplacements) ? d.emplacements : [], postes: Array.isArray(d.postes) ? d.postes : [], avertissement: d.avertissement ?? null }
    return { ok: false, error: String(d?.error || 'Réponse inattendue du serveur.') }
  } catch { return { ok: false, error: 'Serveur injoignable.' } }
}
export type MetaLeadLog = {
  /** `sans_email` : terminal — pas d'adresse valide, jamais de fiche ni de nouvel essai. */
  id: string; status: 'recu' | 'encours' | 'ok' | 'existant' | 'erreur' | 'sans_email' | 'attente' | string; via: string
  form: string; campaign: string; ad: string; platform: string; name: string; email: string; error: string
  /** Téléphone lu sur le lead : le seul moyen de joindre un lead sans e-mail. */
  phone?: string
  createdTime: string; receivedAt: string
  /** Formulaire Meta (id) : relie la ligne au réglage de son formulaire. */
  formId?: string
  /** Toutes ses réponses, dans l'ordre du formulaire ; null = jamais gardées
   *  (lead arrivé avant) — « Récupérer e-mails et réponses » les relit. */
  reponses?: { label: string; valeur: string }[] | null
  /** Fiche CRM trouvée par e-mail (la première ouverte, sinon la première) ;
   *  null = aucune. `closed` : arrêtée ou auto-archivée. */
  fiche?: { name: string; zone: string; oppId: number | null; closed: boolean } | null
}
/** Le journal et le nombre de leads (tout le journal, pas seulement les 200
 *  affichés) dont les réponses n'ont jamais été gardées. */
export async function metaJournalComplet(): Promise<{ leads: MetaLeadLog[]; sansReponses: number }> {
  try {
    const r = await apiFetch('/meta/journal')
    const d = await r.json().catch(() => null)
    return { leads: Array.isArray(d?.leads) ? d.leads : [], sansReponses: Number(d?.sansReponses ?? 0) || 0 }
  } catch { return { leads: [], sansReponses: 0 } }
}
/** Bilan d'un passage de « Récupérer e-mails et réponses » (40 leads au plus). */
export type MetaRelecture = {
  ok: boolean; error?: string | null
  relus?: number; reponses?: number; crees?: number; existants?: number; sansEmail?: number; enAttente?: number; illisibles?: number; restants?: number
}
export async function metaRelire(silencieux: boolean): Promise<MetaRelecture> {
  try {
    const r = await apiFetch('/meta/relire', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ silencieux }) })
    const d = await r.json().catch(() => null)
    return d && typeof d.ok === 'boolean' ? d : { ok: false, error: `Réponse illisible (HTTP ${r.status}).` }
  } catch { return { ok: false, error: 'Connexion impossible.' } }
}

/** Un lead relu chez Meta : coordonnées (même lecture que son arrivée) et
 *  toutes ses réponses — pour préremplir le formulaire « Nouveau candidat ». */
export type MetaLeadDetail = {
  ok: boolean; error?: string
  /** `emailBrut` : ce que la personne a tapé quand ce n'est pas une adresse lisible. */
  coord?: { email: string; emailBrut?: string; first: string; last: string; phone: string; ville: string; cp: string }
  reponses?: { label: string; valeur: string }[]
}
export async function metaLead(id: string): Promise<MetaLeadDetail> {
  try {
    const r = await apiFetch('/meta/lead?' + new URLSearchParams({ id }).toString())
    const d = await r.json().catch(() => null)
    if (!d) return { ok: false, error: `Réponse illisible (HTTP ${r.status}).` }
    return d as MetaLeadDetail
  } catch { return { ok: false, error: 'Connexion impossible.' } }
}
/** Le journal suit l'adresse de la fiche (lead sans e-mail devenu candidat,
 *  adresse corrigée). Sans effet sur une ligne effacée (RGPD). */
export async function metaLierLead(leadId: string, email: string): Promise<boolean> {
  try {
    const r = await apiFetch('/meta/journal/lier', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ leadId, email }) })
    const d = await r.json().catch(() => null)
    return !!d?.ok
  } catch { return false }
}

/* --- Fichier de leads exporté de Meta (plus de 90 jours) ------------------- */
export type MetaFichierBilan = {
  ok: boolean; error?: string | null
  lus?: number; crees?: number; existants?: number; sansEmail?: number; enAttente?: number; deja?: number; erreurs?: number; sansId?: number
}
/** Leads en attente des formulaires validés, transformés en fiches (40 par passage). */
export type MetaAttenteBilan = {
  ok: boolean; error?: string | null
  traites?: number; crees?: number; existants?: number; sansEmail?: number; erreurs?: number; restants?: number
  /** Accusé envoyé aux leads de moins de trois jours (rattrapage horaire démarré). */
  accuse?: boolean
}
export async function metaAttente(): Promise<MetaAttenteBilan> {
  try {
    const r = await apiFetch('/meta/attente', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' })
    const d = await r.json().catch(() => null)
    return d && typeof d.ok === 'boolean' ? d : { ok: false, error: `Réponse illisible (HTTP ${r.status}).` }
  } catch { return { ok: false, error: 'Connexion impossible.' } }
}
/** Lignes du fichier (en-tête → valeur), 500 au plus par appel. */
export async function metaFichier(lignes: Record<string, string>[], silencieux: boolean): Promise<MetaFichierBilan> {
  try {
    const r = await apiFetch('/meta/fichier', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ lignes, silencieux }) })
    const d = await r.json().catch(() => null)
    return d && typeof d.ok === 'boolean' ? d : { ok: false, error: `Réponse illisible (HTTP ${r.status}).` }
  } catch { return { ok: false, error: 'Connexion impossible.' } }
}
/**
 * Lit un fichier de leads exporté de Meta. Meta le donne en UTF-16 séparé par
 * des tabulations (Gestionnaire de publicités), parfois en UTF-8 à virgules ou
 * points-virgules (Espace Prospects, ou réenregistré par Excel) : l'encodage
 * se lit à la marque d'ordre (BOM), le séparateur à l'en-tête.
 */
export function lireFichierLeads(buf: ArrayBuffer): { colonnes: string[]; lignes: Record<string, string>[] } {
  const o = new Uint8Array(buf)
  const enc = o[0] === 0xff && o[1] === 0xfe ? 'utf-16le' : o[0] === 0xfe && o[1] === 0xff ? 'utf-16be'
    // UTF-16 sans marque : un octet nul sur deux.
    : o.length > 3 && o[1] === 0 && o[3] === 0 ? 'utf-16le' : 'utf-8'
  const texte = new TextDecoder(enc).decode(buf).replace(/^﻿/, '')
  const premiere = texte.split(/\r?\n/, 1)[0] ?? ''
  const sep = [('\t'), ';', ','].map((c) => [c, premiere.split(c).length] as const).sort((a, b) => b[1] - a[1])[0][0]
  // Découpage RFC 4180 : guillemets, guillemets doublés, retours à la ligne cités.
  const rangs: string[][] = []
  let champ = '', rang: string[] = [], cite = false
  for (let i = 0; i < texte.length; i++) {
    const ch = texte[i]
    if (cite) {
      if (ch === '"') { if (texte[i + 1] === '"') { champ += '"'; i++ } else cite = false } else champ += ch
    } else if (ch === '"' && champ === '') cite = true
    else if (ch === sep) { rang.push(champ); champ = '' }
    else if (ch === '\n' || ch === '\r') {
      if (ch === '\r' && texte[i + 1] === '\n') i++
      rang.push(champ); champ = ''; if (rang.some((x) => x.trim() !== '')) rangs.push(rang); rang = []
    } else champ += ch
  }
  rang.push(champ); if (rang.some((x) => x.trim() !== '')) rangs.push(rang)
  const colonnes = (rangs.shift() ?? []).map((c) => c.trim())
  const lignes = rangs.map((r) => Object.fromEntries(colonnes.map((c, i) => [c, (r[i] ?? '').trim()])))
  return { colonnes, lignes }
}
/* --- « Pourquoi des e-mails manquent ? » : diagnostic Meta, lecture seule -- */
export type MetaDiagnostic = {
  ok: boolean; error?: string
  constats?: { niveau: 'ok' | 'alerte' | 'erreur'; titre: string; detail: string }[]
  leads?: { id: string; nom: string; formulaire: string; champs: string[]; cause: string; niveau: 'ok' | 'alerte' | 'erreur' }[]
  formulaires?: { id: string; nom: string; statut: string; email: boolean | null }[]
}
export async function metaDiagnostic(): Promise<MetaDiagnostic> {
  try {
    const r = await apiFetch('/meta/diagnostic')
    const d = await r.json().catch(() => null)
    return d && typeof d.ok === 'boolean' ? d : { ok: false, error: `Réponse illisible (HTTP ${r.status}).` }
  } catch { return { ok: false, error: 'Connexion impossible.' } }
}

/* ---- « 📁 Fichiers » : le Drive des projets (un projet = un emplacement ; 0 = Réseau) ----
 * Les devis, photos et annexes des implantations et les études de marché de
 * l'emplacement y figurent d'office : mêmes fichiers que leurs écrans. Tout
 * s'ouvre par la session (aucune adresse publique). */
export type DossierProjet = 'bp' | 'plans' | 'etudes' | 'devis' | 'photos' | 'autres'
export type VisibleProjet = 'equipe' | 'candidats' | 'signature'
export type FichierProjet = {
  /** `pf:<id>` déposé ici · `lf:<id>` pièce d'implantation · `om:<opp>:pre|full|photo` emplacement. */
  ref: string; dossier: DossierProjet; nom: string; mime: string; taille: number
  at: string; par: string; visible: VisibleProjet
  source: 'depose' | 'implantation' | 'emplacement'; origine: string; envoyeLe: string
  /** Référencé mais introuvable sur le disque. */
  manquant: boolean
  /** Sa vue (`crm_proj_vues`) : photo de la présentation du point de vente (DIP) ou pré-plan d'architecte ; '' = aucune. */
  vue?: VueProjet | ''
}
export type VueProjet = 'exterieur' | 'situation' | 'interieur' | 'plan' | 'preplan'
export type ComptesProjets = {
  comptes: Record<string, { total: number; parDossier: Record<DossierProjet, number>; dernierBp: string }>
  /** L'étape « Signature » du parcours (index), qui ouvre les plans aux candidats ; null = aucune. */
  signature: { etape: number | null; nom: string }
  stockage: 'ok' | 'aucun'
}
export async function listProjets(): Promise<ComptesProjets | null> {
  try { const r = await apiFetch('/projets'); const d = await r.json().catch(() => null); return r.ok && d?.comptes ? d : null } catch { return null }
}
/** null = lecture ratée (jamais confondue avec un projet vide). */
export async function listFichiersProjet(opp: number): Promise<FichierProjet[] | null> {
  try { const r = await apiFetch('/projets/' + opp); const d = await r.json().catch(() => null); return r.ok && Array.isArray(d?.fichiers) ? d.fichiers : null } catch { return null }
}
export const urlFichierProjet = (opp: number, ref: string, telecharger = false) =>
  `${BASE}/projets/${opp}/voir?ref=${encodeURIComponent(ref)}${telecharger ? '&dl=1' : ''}`
/** Morceaux de 1,5 Mo : sous les limites PHP les plus serrées, un plan de 50 Mo passe. */
const MORCEAU = 1536 * 1024
export async function deposerFichierProjet(opp: number, file: File, dossier: DossierProjet, onProgres?: (pct: number) => void, vue?: VueProjet): Promise<{ ok: boolean; fichiers?: FichierProjet[]; ref?: string; error?: string }> {
  const id = Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('')
  const total = Math.max(1, Math.ceil(file.size / MORCEAU))
  for (let n = 0; n < total; n++) {
    const fd = new FormData()
    fd.append('id', id); fd.append('n', String(n)); fd.append('total', String(total)); fd.append('taille', String(file.size))
    fd.append('nom', file.name); fd.append('dossier', dossier)
    if (vue && n === total - 1) fd.append('vue', vue)
    fd.append('morceau', file.slice(n * MORCEAU, (n + 1) * MORCEAU), 'morceau')
    let d: any = null; let st = 0
    try { const r = await apiFetch(`/projets/${opp}/depot`, { method: 'POST', body: fd }); st = r.status; d = await r.json().catch(() => null) } catch { return { ok: false, error: 'connexion impossible' } }
    if (!d?.ok) return { ok: false, error: d?.message || d?.error || `HTTP ${st}` }
    onProgres?.(Math.round(((n + 1) / total) * 100))
    if (n === total - 1) return { ok: true, fichiers: d.fichiers, ref: d.ref }
  }
  return { ok: false, error: 'envoi incomplet' }
}
export async function majFichierProjet(opp: number, p: { ref: string; nom?: string; dossier?: DossierProjet; visible?: VisibleProjet; vue?: VueProjet | '' }): Promise<FichierProjet[] | null> {
  try { const r = await apiFetch(`/projets/${opp}/fichiers`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(p) }); const d = await r.json().catch(() => null); return r.ok && d?.fichiers ? d.fichiers : null } catch { return null }
}
export async function supprimerFichierProjet(opp: number, ref: string): Promise<FichierProjet[] | null> {
  try { const r = await apiFetch(`/projets/${opp}/fichiers?ref=${encodeURIComponent(ref)}`, { method: 'DELETE' }); const d = await r.json().catch(() => null); return r.ok && d?.fichiers ? d.fichiers : null } catch { return null }
}

/* ---- Newsletters (types, calendrier déduit, éditions en blocs, Cockpit) ---- */
export type NlBlocType = 'titre' | 'texte' | 'photo' | 'video' | 'chiffres' | 'commande' | 'temoignage' | 'emplacements' | 'bouton' | 'document' | 'interet' | 'separateur'
export type NlIndicateur = 'ca' | 'evol' | 'tickets' | 'panier' | 'marge' | 'b2b'
export type NlBloc = {
  id: string; type: NlBlocType
  texte?: string; url?: string; legende?: string; titre?: string; image?: string
  storeId?: string; periode?: 'mois' | '6mois' | '12mois'; indicateurs?: NlIndicateur[]
  nom?: string; lieu?: string; probleme?: string; solution?: string; photo?: string
  /** Grosse commande B2B : le chiffre SAISI, son unité, l'accroche. */
  chiffre?: string; unite?: string; accroche?: string
  /** Document : un PDF par langue (clé du serveur ; vide = la version FR part). */
  libelle?: string; sous?: string; fichiers?: Partial<Record<'fr' | 'nl' | 'en', string>>; noms?: Partial<Record<'fr' | 'nl' | 'en', string>>
  /** « Je suis intéressé(e) » : textes (vides = textes fixes traduits) et ce que le clic pose sur la fiche. */
  question?: string; bouton?: string; oppId?: number; formule?: 0 | 1 | 2 | 3; nouveau?: boolean; rouvrir?: boolean; equipe?: boolean
}
export type NlRecurrence =
  | { mode: 'une'; date: string }
  | { mode: 'periode'; tous: number; mois: number; jour: number }
  | { mode: 'event'; event: 'signature' | 'ouverture'; apres: number[] }
export type NlPublic = 'lieu' | 'en_cours' | 'dormants' | 'newsletter' | 'signes' | 'tous' | 'leads' | 'agences'
export type NlType = {
  id: number; nom: string; icone: string; recurrence: NlRecurrence; pour: NlPublic[]; objet: string; blocs: NlBloc[]
  position: number; actif: boolean; creeLe: string; editions: number; envoyees: number; derniere: string
}
export type NlContexte = { lieu?: string; ville?: string; candidat?: string; candidatId?: number; oppId?: number; storeId?: string; mois?: number; event?: string }
export type NlStatut = 'envoyee' | 'brouillon' | 'a_preparer' | 'prevue' | 'manquee'
export type NlEdition = {
  id: number; typeId: number; cle: string; titre: string; objet: string; date: string; statut: 'brouillon' | 'envoyee'
  blocs: NlBloc[]; contexte: NlContexte; envoyeeLe: string; envoyes: number; echecs: number; destinataires: number; par: string; majLe: string
}
export type NlOccurrence = { typeId: number; cle: string; date: string; titre: string; contexte: NlContexte; statut: NlStatut; editionId: number | null; envoyes: number; envoyeeLe: string }
export type NlMagasin = { id: string; nom: string; zone: string; franchise: string; statut: string; ouvert: string; dernierMois: string; ca6: number | null; evol6: number | null }
export type NlMagasins = { ok: boolean; base: string; magasins: NlMagasin[]; erreur: string | null; perf: number }
export type NlApercu = { objet: string; html: string; blocsHtml: Record<string, string>; manques: string[]; chiffresAbsents: boolean; textes: { label: string; fr: string }[] }
export type NlEnvoi = { ok: boolean; sent: number; failed: number; errors: { email: string; error: string }[]; untranslated: string[]; unsubscribed: string[]; exclus?: string[]; deja: number; edition?: NlEdition; message?: string }

const nlJson = async <T,>(path: string, method = 'GET', body?: unknown): Promise<{ ok: boolean; d: T | null; message?: string }> => {
  try {
    const r = await apiFetch(path, body === undefined ? { method } : { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) })
    const d = await r.json().catch(() => null)
    return { ok: r.ok, d: r.ok ? d : null, message: d?.message || d?.error || (r.ok ? undefined : `HTTP ${r.status}`) }
  } catch { return { ok: false, d: null, message: 'connexion impossible' } }
}
export async function listNlTypes(): Promise<{ types: NlType[]; aPreparer: number; reglages: { cockpitApi: string; cockpitDefaut: string } } | null> {
  return (await nlJson<any>('/nl/types')).d
}
export async function creerNlType(t: Partial<NlType>) { return nlJson<{ type: NlType }>('/nl/types', 'POST', t) }
export async function majNlType(id: number, p: Partial<NlType>) { return nlJson<{ type: NlType }>(`/nl/types/${id}`, 'PUT', p) }
export async function supprimerNlType(id: number) { return nlJson<{ archive: boolean }>(`/nl/types/${id}`, 'DELETE') }
export async function ordreNlTypes(ids: number[]) { return nlJson(`/nl/types/ordre`, 'POST', { ids }) }
export async function calendrierNl(annee: number): Promise<{ annee: number; occurrences: NlOccurrence[]; aPreparer: number } | null> {
  return (await nlJson<any>(`/nl/calendrier?annee=${annee}`)).d
}
export async function listNlEditions(): Promise<NlEdition[] | null> { return (await nlJson<{ editions: NlEdition[] }>('/nl/editions')).d?.editions ?? null }
export async function creerNlEdition(o: { typeId: number; cle: string; date?: string; titre?: string; contexte?: NlContexte }) { return nlJson<{ edition: NlEdition }>('/nl/editions', 'POST', o) }
export async function getNlEdition(id: number): Promise<NlEdition | null> { return (await nlJson<{ edition: NlEdition }>(`/nl/editions/${id}`)).d?.edition ?? null }
export async function majNlEdition(id: number, p: Partial<Pick<NlEdition, 'titre' | 'objet' | 'blocs' | 'date'>>) { return nlJson<{ edition: NlEdition }>(`/nl/editions/${id}`, 'PUT', p) }
export async function supprimerNlEdition(id: number) { return nlJson(`/nl/editions/${id}`, 'DELETE') }
export async function apercuNl(p: { blocs: NlBloc[]; objet: string; contexte?: NlContexte; lang: string }): Promise<NlApercu | null> {
  return (await nlJson<NlApercu>('/nl/apercu', 'POST', p)).d
}
export async function testNl(id: number, p: { lang: string; blocs: NlBloc[]; objet: string }) {
  return nlJson<{ to: string; manques: string[] }>(`/nl/editions/${id}/test`, 'POST', p)
}
export async function envoyerNl(id: number, to: string[], fin: boolean): Promise<NlEnvoi> {
  const r = await nlJson<NlEnvoi>(`/nl/editions/${id}/envoyer`, 'POST', { to, fin })
  return r.d ?? { ok: false, sent: 0, failed: 0, errors: [], untranslated: [], unsubscribed: [], deja: 0, message: r.message }
}
/** Liste de diffusion : le choix de l'équipe pour ces adresses ('' reçoit · 'non' · 'retire'). */
export async function choixListeNl(emails: string[], choix: '' | 'non' | 'retire'): Promise<{ ok: boolean; n?: number; message?: string }> {
  const r = await nlJson<{ ok: boolean; n: number }>('/nl/liste', 'POST', { emails, choix })
  return r.d?.ok ? { ok: true, n: r.d.n } : { ok: false, message: r.message }
}
export async function envoyerImageNl(file: File): Promise<{ ok: boolean; url?: string; message?: string }> {
  const fd = new FormData(); fd.append('file', file)
  try { const r = await apiFetch('/nl/images', { method: 'POST', body: fd }); const d = await r.json().catch(() => null); return d?.ok ? { ok: true, url: d.url } : { ok: false, message: d?.message || `HTTP ${r.status}` } }
  catch { return { ok: false, message: 'connexion impossible' } }
}
/** Adresse du PDF d'un bloc « Document » (route publique à clé). */
export const urlDocNl = (cle: string) => `${BASE}/nl/doc/${cle}`
/** Le PDF d'un bloc « Document » : rangé en base, servi par une adresse publique à clé. */
export async function envoyerDocNl(file: File): Promise<{ ok: boolean; cle?: string; nom?: string; url?: string; message?: string }> {
  const fd = new FormData(); fd.append('file', file)
  try { const r = await apiFetch('/nl/documents', { method: 'POST', body: fd }); const d = await r.json().catch(() => null); return d?.ok ? { ok: true, cle: d.cle, nom: d.nom, url: d.url } : { ok: false, message: d?.message || `HTTP ${r.status}` } }
  catch { return { ok: false, message: 'connexion impossible' } }
}
export async function magasinsCockpit(frais = false): Promise<NlMagasins | null> { return (await nlJson<NlMagasins>(`/cockpit/magasins${frais ? '?frais=1' : ''}`)).d }
export async function reglagesNl(p: { cockpitApi: string }) { return nlJson<NlMagasins & { cockpitApi: string }>('/nl/reglages', 'PUT', p) }

/* ---- Développement → Agences (agences immobilières, promoteurs) ---- */
export type AgenceType = 'agence' | 'promoteur' | 'autre'
export type AgenceStatut = 'actif' | 'a_contacter' | 'pause'
export type BienStatut = 'propose' | 'a_etudier' | 'visite' | 'retenu' | 'refuse'
/** Suivi d'un envoi aux agences (lib/agences_suivi.php) : accusé de lecture, ouvertures de la brochure en lien. */
export type AgenceSuivi = { envoyeLe: string; objet: string; accuse: boolean; lien: boolean; luLe: string; ouvertures: number; telechargements: number; derniereOuv: string }
export type AgenceSuiviEvt = { sorte: 'lu' | 'page' | 'pdf'; le: string; email: string; objet: string; contact: string }
export type AgenceContact = { id: number; agenceId: number; prenom: string; nom: string; fonction: string; email: string; telephone: string; lang: string; nlChoix: string; nlStop: string; notes: string; prospecteLe?: string; suivi?: AgenceSuivi | null }
export type AgenceBien = { id: number; agenceId: number; contactId: number | null; titre: string; adresse: string; cp: string; ville: string; surface: number | null; loyer: number | null; prix: number | null; lien: string; statut: BienStatut; msgId: number | null; oppId: number | null; lat: number | null; lng: number | null; notes: string; par: string; creeLe: string; majLe: string }
export type Agence = { id: number; nom: string; type: AgenceType; site: string; domaine: string; email: string; telephone: string; adresse: string; cp: string; ville: string; zone: string; statut: AgenceStatut; notes: string; creeLe: string; majLe: string }
export type AgenceLigne = Agence & { contacts: AgenceContact[]; biens: Partial<Record<BienStatut, number>>; mails: { n: number; nonLus: number; dernier: string }; suivi?: { envoyeLe: string; luLe: string; ouvertures: number; accuse: boolean; lien: boolean } | null }
export type AgenceMail = { id: number; sens: 'entrant' | 'sortant'; de: string; a: string; objet: string; texte: string; statut: string; erreur: string; lu: boolean; par: string; le: string }
export type AgenceFiche = { agence: Agence; contacts: AgenceContact[]; biens: AgenceBien[]; mails: AgenceMail[]; suivi?: AgenceSuiviEvt[] }
export type AgenceARattacher = { cle: string; domaine: string; adresses: string[]; n: number; dernier: string; objet: string }
export type AgenceContactNl = AgenceContact & { agence: string; agenceType: AgenceType; agenceStatut: AgenceStatut; agenceVille: string; agenceProvince?: string; agenceTel?: string }

async function agJson<T>(path: string, method = 'GET', body?: unknown): Promise<{ d: T | null; erreur: string }> {
  try {
    const r = await apiFetch(path, body === undefined ? { method } : { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) })
    const d = await r.json().catch(() => null)
    if (!r.ok) return { d: null, erreur: d?.message || d?.error || `HTTP ${r.status}` }
    return { d: d as T, erreur: '' }
  } catch { return { d: null, erreur: 'connexion impossible' } }
}
export const listAgences = () => agJson<{ agences: AgenceLigne[]; aRattacher: AgenceARattacher[] }>('/agences')
export const lireAgence = (id: number) => agJson<AgenceFiche>(`/agences/${id}`)
export const creerAgence = (a: Partial<Agence> & { contacts?: Partial<AgenceContact>[] }) => agJson<AgenceFiche>('/agences', 'POST', a)
export const majAgence = (id: number, a: Partial<Agence>) => agJson<AgenceFiche>(`/agences/${id}`, 'PUT', a)
export const supprimerAgence = (id: number) => agJson<{ ok: boolean }>(`/agences/${id}`, 'DELETE')
export const ajouterContactAgence = (id: number, c: Partial<AgenceContact>) => agJson<{ ok: boolean; contact: AgenceContact }>(`/agences/${id}/contacts`, 'POST', c)
export const majContactAgence = (cid: number, c: Partial<AgenceContact>) => agJson<{ ok: boolean; contact: AgenceContact }>(`/agences/contacts/${cid}`, 'PUT', c)
export const retirerContactAgence = (cid: number) => agJson<{ ok: boolean }>(`/agences/contacts/${cid}`, 'DELETE')
export const ajouterBien = (id: number, b: Partial<AgenceBien>) => agJson<{ ok: boolean; bien: AgenceBien }>(`/agences/${id}/biens`, 'POST', b)
export const majBien = (bid: number, b: Partial<AgenceBien>) => agJson<{ ok: boolean; bien: AgenceBien }>(`/agences/biens/${bid}`, 'PUT', b)
export const retirerBien = (bid: number) => agJson<{ ok: boolean }>(`/agences/biens/${bid}`, 'DELETE')
export const ecrireAgence = (id: number, p: { contacts: number[]; objet: string; texte: string }) =>
  agJson<{ ok: boolean; sent: number; failed: number; errors: { email: string; error: string }[]; sansEmail: string[]; fiche: AgenceFiche }>(`/agences/${id}/ecrire`, 'POST', p)
export const agenceLue = (id: number) => agJson<{ ok: boolean }>(`/agences/${id}/lu`, 'POST', {})
export const contactsAgencesNl = () => agJson<{ contacts: AgenceContactNl[] }>('/agences/contacts')

/* ---- Agences : prospection (Google, e-mails des sites, brochure, envoi groupé) ---- */
export type PisteAgence = { id: string; nom: string; adresse: string; cp: string; ville: string; province: string; lang: string; site: string; telephone: string
  note: number | null; avis: number | null; email: string; emailEtat: '' | 'trouve' | 'absent' | 'erreur' | 'sans_site' | 'manuel'; emailsAutres: string
  agenceId: number | null; creee: boolean; ecarte: boolean; trouveLe: string }
export type PistesAgences = { pistes: PisteAgence[]; google: boolean
  recherches: { n: number; dernier: string; erreurs: number; communes: { commune: string; cp: string; n: number; le: string; erreur: string }[] } }
export type RechercheAgences = { ok: boolean; nouvelles: number; trouvees: number; erreurs: string[]; communes: { nom: string; cp: string; n?: number; nouvelles?: number; erreur?: string | null; passee?: boolean }[] }
export const rechercherAgences = (communes: { cp: string; nom: string }[], forcer = false) => agJson<RechercheAgences>('/agences/recherche', 'POST', { communes, forcer })
export const listerPistesAgences = () => agJson<PistesAgences>('/agences/pistes')
export const chercherEmailsPistes = (ids: string[]) => agJson<{ ok: boolean; resultats: { id: string; email: string; emailsAutres: string; emailEtat: PisteAgence['emailEtat'] }[] }>('/agences/pistes/emails', 'POST', { ids })
/** Les fiches d'agence sans aucun e-mail : lit leur site (6 au plus par appel), pose l'adresse trouvée sur la fiche et son contact. */
export const chercherEmailsAgences = (ids: number[]) => agJson<{ ok: boolean; resultats: { id: number; email: string; emailEtat: string }[] }>('/agences/emails-manquants', 'POST', { ids })
export const majPisteAgence = (id: string, p: { email?: string; ecarte?: boolean }) => agJson<{ ok: boolean }>('/agences/pistes/maj', 'POST', { id, ...p })
export const creerAgencesDepuisPistes = (ids: string[]) => agJson<{ ok: boolean; creees: number; deja: number; sansEmail: number }>('/agences/pistes/creer', 'POST', { ids })
export type ModeleAgences = {
  mail: Record<'fr' | 'nl', { objet: string; texte: string }>
  /** Le SMS « je vous ai envoyé un e-mail » qui suit l'e-mail. */
  sms: Record<'fr' | 'nl', { texte: string }>
  brochure: Record<'fr' | 'nl', { titre: string; intro: string; criteres: string; candidats: string; conclusion: string; contact: string }>
  /** Liens de la brochure (vide = pas affiché). */
  liens: { site: string; franchise: string; facebook: string; instagram: string }
  /** Photos choisies (refs des Fichiers) ; vide = choisies d'office. */
  photos: string[]
  /** La brochure jointe : « fichier » = le PDF « Emplacements » de la marque (FR / NL), « crm » = composée par le CRM. */
  source?: 'fichier' | 'crm'
  /** Les PDF « Emplacements » présents sur le serveur. */
  fichiers?: { fr: boolean; nl: boolean }
  emplacements?: { ville: string; secteur: string; surface: string; cp: string; zone: string[] }[]
  /** Photos de nos boulangeries : emplacements « Ouvert » et projet « Réseau ». */
  photosDispo?: { ref: string; opp: number; ville: string; nom: string; vue: string }[]
}
export const lireModeleAgences = () => agJson<ModeleAgences>('/agences/modele')
export const ecrireModeleAgences = (m: ModeleAgences) => agJson<ModeleAgences>('/agences/modele', 'PUT', { mail: m.mail, sms: m.sms, brochure: m.brochure, liens: m.liens, photos: m.photos, source: m.source ?? 'fichier' })
export const smsPretAgences = () => agJson<{ pret: boolean }>('/agences/sms-pret')
export type EnvoiAgenceResultat = { id: number; agence: string; email: string; lang: string; statut?: 'envoye' | 'echec' | 'sans_email' | 'exclu'; erreur?: string | null; objet?: string; texte?: string
  /** SMS : après l'envoi, son sort ; à l'aperçu, son texte et l'état du numéro. */
  sms?: 'envoye' | 'echec' | 'fixe' | 'sans_numero' | null; smsNum?: string; smsTexte?: string; smsEtat?: 'pret' | 'fixe' | 'sans_numero' }
/** Suivi de l'envoi : `lien` = brochure en lien personnel (au lieu du PDF joint), `accuse` = demande d'accusé de lecture. */
export type SuiviEnvoi = { lien: boolean; accuse: boolean }
export const envoyerAgences = (contacts: number[], brochure: boolean, apercu = false, sms = false, suivi: SuiviEnvoi = { lien: true, accuse: true }) =>
  agJson<{ ok: boolean; resultats: EnvoiAgenceResultat[] }>('/agences/envoi', 'POST', { contacts, brochure, apercu, sms, ...suivi })
/** Choix du poste pour le suivi des envois aux agences (les deux allumés d'office). */
export function lireSuiviEnvoi(): SuiviEnvoi {
  try { const v = JSON.parse(localStorage.getItem('atelierby.crm.agencesSuivi') || 'null'); if (v && typeof v === 'object') return { lien: v.lien !== false, accuse: v.accuse !== false } } catch { /* poste sans stockage */ }
  return { lien: true, accuse: true }
}
export function ecrireSuiviEnvoi(v: SuiviEnvoi) { try { localStorage.setItem('atelierby.crm.agencesSuivi', JSON.stringify(v)) } catch { /* poste sans stockage */ } }
export const urlBrochureAgences = (lang: 'fr' | 'nl', html = false, source?: 'fichier' | 'crm') => `${BASE}/agences/brochure?lang=${lang}${html ? '&html=1' : ''}${source ? `&source=${source}` : ''}`
/** Le nom de la brochure jointe (celui que verra l'agence). */
export const nomBrochureAgences = (lang: 'fr' | 'nl', source: 'fichier' | 'crm' = 'fichier') =>
  source === 'fichier' ? (lang === 'nl' ? 'L’Atelier By - Locaties.pdf' : 'L’Atelier By - Emplacements.pdf') : (lang === 'nl' ? 'L’Atelier By - Gezochte handelspanden.pdf' : 'L’Atelier By - Locaux recherchés.pdf')

/* ---- Développement → Étude de faisabilité (Scouting) : réglages ---- */
export type ScoutingReglages = { google: { configure: boolean; langue: string; empreinte: string | null }; source: '' | 'crm' | 'bo' | 'env'; secteurs: number; zones: number }
export const lireScoutingReglages = () => agJson<ScoutingReglages>('/scouting/reglages')
export const majScoutingReglages = (googleKey: string) => agJson<ScoutingReglages>('/scouting/reglages', 'PUT', { googleKey })

/* ---- Légal : suivi des contrats, documents de la marque ---- */
export type LegalCategorie = 'marque' | 'societe' | 'finances' | 'marche' | 'assurances' | 'rgpd' | 'contrats' | 'autre'
export type LegalEtat = 'a_deposer' | 'expire' | 'bientot' | 'ok'
export type LegalDoc = { id: number; categorie: LegalCategorie; nom: string; fichier: string; mime: string; taille: number; nomNl: string; fichierNl: string; mimeNl: string; tailleNl: number; dateDoc: string; expireLe: string; rappelJours: number; annexe: string; annexeNom: string; jointAuDip: boolean; contratAnnexe: number | null; jointAuContrat: boolean; notes: string; par: string; majLe: string; etat: LegalEtat }
export type LegalAnnexe = { id: number; code: string; nom: string; piece: boolean }
export type LegalDocs = { docs: LegalDoc[]; annexes: LegalAnnexe[]; contrat: { id: number; nom: string } | null; contratMax: number; etudeCert?: number; serie?: { n: number; nom: string; libre: boolean }[]; aRenouveler: number; avertissement?: string }
/** Pièces signées déposées à la main (DocuSign hors API) : DIP signé, scan de la confirmation de remise, contrat signé. */
export type PieceLegaleCle = 'dip-docusign' | 'dip-remise' | 'contrat-docusign' | 'dip-complement'
export type PieceLegale = { id: number; le: string; nom: string; url: string }
export type LegalSuivi = { docs: Record<string, { dip?: string; contrat?: string; associe?: string; avenants?: number; avenantLe?: string; pret?: string; pacte?: string }>; docusign: Record<string, { le: string; doc: string; signe?: boolean }[]>; remise?: Record<string, string>; pretMarque?: Record<string, boolean>
  pieces?: Record<string, Partial<Record<PieceLegaleCle, PieceLegale>>> }
/** Dépose une pièce signée : elle rejoint les documents du candidat, renommée « <candidat> <n° DIP> - DocuSign ». */
/** Basculé, le dépôt du contrat signé fait passer le dossier au Suivi franchisé : `suivi` dit le résultat (absent éteint). */
export type SuiviDepot = { ok: boolean; message?: string; erreur?: string }
export async function deposerPieceLegale(prospect: string, piece: PieceLegaleCle, f: File): Promise<{ ok: boolean; nom?: string; erreur?: string; suivi?: SuiviDepot }> {
  // Par morceaux de 1,5 Mo (la limite d'envoi de PHP en production est basse : un DIP signé
  // ou un scan la dépasse) — le serveur rassemble le fichier au dernier morceau.
  const id = Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('')
  const total = Math.max(1, Math.ceil(f.size / MORCEAU))
  for (let n = 0; n < total; n++) {
    const fd = new FormData()
    fd.append('prospect', prospect); fd.append('piece', piece); fd.append('id', id); fd.append('n', String(n)); fd.append('total', String(total))
    fd.append('taille', String(f.size)); fd.append('nom', f.name); fd.append('morceau', f.slice(n * MORCEAU, (n + 1) * MORCEAU), 'morceau')
    try {
      const r = await apiFetch('/legal/piece', { method: 'POST', body: fd })
      const d = await r.json().catch(() => null) as { ok?: boolean; nom?: string; message?: string; error?: string; suivi?: SuiviDepot } | null
      if (!r.ok || !d?.ok) return { ok: false, erreur: d?.message || d?.error || `HTTP ${r.status}` }
      if (n === total - 1) return { ok: true, nom: d.nom, ...(d.suivi ? { suivi: d.suivi } : {}) }
    } catch { return { ok: false, erreur: 'serveur injoignable' } }
  }
  return { ok: false, erreur: 'envoi incomplet' }
}
export const lireLegalDocs = () => agJson<LegalDocs>('/legal/docs')
export const lireLegalSuivi = () => agJson<LegalSuivi>('/legal/suivi')
export const creerLegalDoc = (d: Partial<LegalDoc>) => agJson<LegalDocs & { ok: boolean; id?: number }>('/legal/docs', 'POST', d)
/** Numéro de l'étude de marché certifiée (l'annexe 14, même série que le DIP). */
export const lireEtudeCert = () => agJson<{ ok: boolean; annexe: number }>('/legal/etude-cert')
export const majLegalDoc = (id: number, d: Partial<LegalDoc>) => agJson<LegalDocs & { ok: boolean }>(`/legal/docs/${id}`, 'PUT', d)
export const retirerLegalDoc = (id: number) => agJson<LegalDocs & { ok: boolean }>(`/legal/docs/${id}`, 'DELETE')
export const joindreLegalDoc = (id: number, annexe?: string) => agJson<LegalDocs & { ok: boolean }>(`/legal/docs/${id}/annexe`, 'POST', annexe ? { annexe } : {})
export const detacherLegalDoc = (id: number) => agJson<LegalDocs & { ok: boolean }>(`/legal/docs/${id}/detacher`, 'POST', {})
export const urlLegalDoc = (id: number, dl = false, lang: 'fr' | 'nl' = 'fr') => `${BASE}/legal/docs/${id}/fichier${[dl ? 'dl=1' : '', lang === 'nl' ? 'lang=nl' : ''].filter(Boolean).length ? '?' + [dl ? 'dl=1' : '', lang === 'nl' ? 'lang=nl' : ''].filter(Boolean).join('&') : ''}`
/** Retire la version NL d'un document du registre (la française repart à tous). */
export async function retirerLegalDocNl(id: number): Promise<{ d: (LegalDocs & { ok: boolean; avertissement?: string }) | null; erreur: string }> {
  try {
    const r = await apiFetch(`/legal/docs/${id}/fichier?lang=nl`, { method: 'DELETE' })
    const d = await r.json().catch(() => null)
    return r.ok ? { d, erreur: '' } : { d: null, erreur: d?.message || `HTTP ${r.status}` }
  } catch { return { d: null, erreur: 'connexion impossible' } }
}
export async function deposerLegalDoc(id: number, f: File, lang: 'fr' | 'nl' = 'fr'): Promise<{ d: (LegalDocs & { ok: boolean; avertissement?: string }) | null; erreur: string }> {
  const fd = new FormData(); fd.append('file', f)
  try {
    const r = await apiFetch(`/legal/docs/${id}/fichier${lang === 'nl' ? '?lang=nl' : ''}`, { method: 'POST', body: fd })
    const d = await r.json().catch(() => null)
    return r.ok ? { d, erreur: '' } : { d: null, erreur: d?.message || `HTTP ${r.status}` }
  } catch { return { d: null, erreur: 'connexion impossible' } }
}

/* ---- Développement → Biens proposés (toutes agences) ---- */
export type BienLigne = AgenceBien & { agence: string; agenceType: AgenceType; photoId?: number | null; photos?: number }
export const listBiens = () => agJson<{ biens: BienLigne[] }>('/agences/biens')
export const urlPhotoBien = (id: number) => `${BASE}/annonces/bien-photo/${id}`

/* ---- Biens proposés → Annonces trouvées (lib/annonces.php : les sites des agences) ---- */
export type AnnonceStatut = 'nouvelle' | 'ignoree' | 'creee'
export type Annonce = { id: number; agenceId: number; agence: string; url: string; titre: string; texte: string; adresse: string; cp: string; ville: string
  surface: number | null; loyer: number | null; parking: number | null; dispo: string; photos: number; statut: AnnonceStatut; bienId: number | null; vuLe: string; majLe: string }
export type AnnonceCriteres = { surfMin: number; surfMax: number; loyerMax: number; parkingMin: number; rayon: number }
export type AnnonceSite = { id: number; nom: string; luLe: string; etat: string; trouvees: number }
export type AnnonceLecture = { agenceId: number; agence?: string; etat: string; pages?: number; trouvees: number; nouvelles: number }
export const listerAnnonces = () => agJson<{ annonces: Annonce[]; criteres: AnnonceCriteres; sites: AnnonceSite[]; derniere: string }>('/annonces')
export const chercherAnnonces = (agenceId: number) => agJson<{ ok: boolean; site: AnnonceLecture }>('/annonces/chercher', 'POST', { agenceId })
export const statutAnnonce = (id: number, statut: 'nouvelle' | 'ignoree') => agJson<{ ok: boolean }>(`/annonces/${id}/statut`, 'POST', { statut })
export const ecrireCriteresAnnonces = (c: AnnonceCriteres) => agJson<{ ok: boolean; criteres: AnnonceCriteres }>('/annonces/criteres', 'PUT', c)
export const creerBienAnnonce = (id: number, b: Partial<AgenceBien> & { parking?: string; dispo?: string; expansionId?: number | null; photos: number[] }) =>
  agJson<{ ok: boolean; bien: AgenceBien; photos: number; photosRatees: number }>(`/annonces/${id}/bien`, 'POST', b)
export const urlPhotoAnnonce = (id: number, i: number, l = 900) => `${BASE}/annonces/${id}/photo/${i}?l=${l}`

/* ============ Localisations par province : score et CA du Scouting, corrections (lib/localites.php) ============ */
export type LocEstimation = {
  cle: string
  scouting: { score: number | null; caTtc: number | null; caHt: number | null; menages: number | null; concurrents: number | null; codes: number | null; le: string; par: string } | null
  manuel: { score: number | null; caHt: number | null; motif: string; le: string; par: string } | null
}
export const lireEstimationsLocalites = () => agJson<{ estimations: Record<string, LocEstimation> }>('/localites/estimations', 'GET')
export const ecrireEstimationScouting = (cle: string, e: { score: number; caTtc: number; menages: number; concurrents: number; codes: number }) =>
  agJson<{ ok: boolean; estimation: LocEstimation }>('/localites/estimations', 'PUT', { cle, scouting: e })
export const ecrireCorrectionLocalite = (cle: string, m: { score: number | null; caHt: number | null; motif: string } | null) =>
  agJson<{ ok: boolean; estimation: LocEstimation }>('/localites/estimations', 'PUT', { cle, manuel: m })

/* ============ Countdown d'ouverture (lib/countdown.php) ============ */
export type CdnLigne = 'A' | 'D' | 'F' | 'C'
export type CdnType = 'T' | 'R' | 'J'
export type CdnResp = 'franchise' | 'atelier' | 'ensemble'
/** 'na' = pas nécessaire pour ce dossier : hors de l'app du franchisé, des rappels et des retards. */
export type CdnStatut = 'todo' | 'doing' | 'done' | 'na'
export type CdnSous = { t: string; info: string; ok?: boolean; par?: string; le?: string }
export type CdnLien = { l: string; u: string }
export type CdnPiece = { id: number; nom: string; mime: string; taille: number; le: string; modele: boolean }
export type CdnPoint = {
  id: number; n: number; ligne: CdnLigne; titre: string; type: CdnType; date: string | null; manuelle: boolean
  jAvant: number | null; rec: string[] | null; resp: CdnResp; respNom: string; statut: CdnStatut; faitLe: string | null; faitPar: string | null
  note: string; description: string; sous: CdnSous[]; liens: CdnLien[]; modeleId: number | null
}
export type CdnModelePoint = { id: number; n: number; ligne: CdnLigne; titre: string; type: CdnType; jAvant: number | null; recJ: number[]; resp: CdnResp; note: string; description: string; sous: CdnSous[]; liens: CdnLien[] }
/** Un point proche d'un countdown (vue Franchisés) : en retard, ou dans les 14 jours. */
export type CdnTache = { id: number; titre: string; resp: CdnResp; type: CdnType; statut: CdnStatut; date: string; retard: boolean }
export type CdnProjetLigne = {
  id: number; prospect: string; oppId: number | null; nom: string; ouverture: string | null; archive: boolean; total: number; faits: number; retard: number; adater: number
  prochain: { date: string; titre: string } | null; acces: boolean
  /** Appareils connectés ; dernier envoi de l'accès PARTI depuis le PIN en cours ; création ; points dus dans les 7 jours ; tâches proches. */
  appareils?: number; accesEnvoye?: string | null; creeLe?: string; sept?: number; taches?: CdnTache[]
}
export type CdnAcces = { id: number; appareil: string; le: string; vu: string }
export type CdnEvent = { point: number | null; qui: string; quoi: string; le: string }
export type CdnProjet = {
  projet: { id: number; prospect: string; oppId: number | null; nom: string; ouverture: string | null; consultant: string; archive: boolean }
  points: CdnPoint[]; pieces: Record<string, CdnPiece[]>; lignes: Record<CdnLigne, string>; acces: CdnAcces[]; events: CdnEvent[]; push: number
  /** Code PIN de l'app (6 chiffres) et l'adresse de l'app, la même pour tous les dossiers. */
  pin: string; pinLe: string | null; appUrl: string
  /** Ce que « Envoyer l'accès » écrira au franchisé, dans sa langue (fixe, relu) ; le dernier envoi parti depuis le PIN en cours. */
  envoi?: { lang: string; email: string; tel: string; objet: string; corps: string; sms: string }
  accesEnvoye?: string | null
}
export const lireCountdowns = () => agJson<{ projets: CdnProjetLigne[]; modele: number; retard: number; lignes: Record<CdnLigne, string> }>('/countdown')
export const creerCountdown = (prospect: string) => agJson<{ ok: boolean; id: number; deja?: boolean }>('/countdown/projets', 'POST', { prospect })
/** Assistant « Créer l'application » : le countdown avec toutes ses données (lieu, nom, date, consultant, langue, PIN montré). */
export type NouvelleApp = { prospect: string; oppId: number | null; nom: string; ouverture: string; consultant: string; contactEmail: string; contactTel: string; lang: 'fr' | 'nl' | 'en'; pin: string
  /** Points du modèle (clé = son id) : ✓ déjà fait / ✗ pas nécessaire, avec une note. */
  etats: Record<number, { e?: 'v' | 'x'; n?: string; r?: CdnResp; c?: string }> }
export const creerApplication = (b: NouvelleApp) => agJson<{ ok: boolean; id: number; deja?: boolean; pin?: string; lien?: string; faits?: number; retires?: number }>('/countdown/projets', 'POST', b)
export const pinLibre = () => agJson<{ pin: string; lien: string; appUrl: string }>('/countdown/pin-libre')
export const apercuAcces = (p: { prospect: string; nom: string; consultant: string; lang: string; pin: string }) =>
  agJson<{ objet: string; corps: string; sms: string; lang: string }>(`/countdown/apercu-acces?${new URLSearchParams(p).toString()}`)
export const lireCountdown = (id: number) => agJson<CdnProjet>(`/countdown/projets/${id}`)
export const majCountdown = (id: number, b: { ouverture?: string | null; nom?: string; consultant?: string; archive?: boolean }) => agJson<CdnProjet>(`/countdown/projets/${id}`, 'PUT', b)
export const ajouterCdnPoint = (projet: number, b: { ligne: CdnLigne; titre?: string }) => agJson<CdnProjet & { id: number }>(`/countdown/projets/${projet}/points`, 'POST', b)
export const majCdnPoint = (id: number, b: Partial<Omit<CdnPoint, 'id'>> & { auto?: boolean }) => agJson<{ ok: boolean }>(`/countdown/points/${id}`, 'PUT', b)
export const retirerCdnPoint = (id: number) => agJson<{ ok: boolean }>(`/countdown/points/${id}`, 'DELETE')
export const ordreCdnPoints = (projet: number, ids: number[]) => agJson<{ ok: boolean }>(`/countdown/projets/${projet}/ordre`, 'PUT', { ids })
export const lireCdnModele = () => agJson<{ points: CdnModelePoint[]; pieces: Record<string, CdnPiece[]>; lignes: Record<CdnLigne, string> }>('/countdown/modele')
export const ajouterCdnModele = (b: { ligne: CdnLigne; titre?: string }) => agJson<{ ok: boolean; id: number }>('/countdown/modele', 'POST', b)
export const majCdnModele = (id: number, b: Partial<Omit<CdnModelePoint, 'id' | 'recJ'>>) => agJson<{ ok: boolean }>(`/countdown/modele/${id}`, 'PUT', b)
export const retirerCdnModele = (id: number) => agJson<{ ok: boolean }>(`/countdown/modele/${id}`, 'DELETE')
export const ordreCdnModele = (ids: number[]) => agJson<{ ok: boolean }>('/countdown/modele/ordre', 'PUT', { ids })
export const urlCdnPiece = (id: number) => `${BASE}/countdown/pieces/${id}`
export const retirerCdnPiece = (id: number) => agJson<{ ok: boolean }>(`/countdown/pieces/${id}`, 'DELETE')
export async function deposerCdnPiece(cible: 'modele' | 'point', cibleId: number, f: File): Promise<{ ok: boolean; erreur: string }> {
  const fd = new FormData(); fd.append('cible', cible); fd.append('cibleId', String(cibleId)); fd.append('fichier', f)
  try { const r = await apiFetch('/countdown/pieces', { method: 'POST', body: fd }); const d = await r.json().catch(() => null); return { ok: r.ok && !!d?.ok, erreur: d?.message || d?.error || (r.ok ? '' : `HTTP ${r.status}`) } } catch { return { ok: false, erreur: 'connexion impossible' } }
}
export const envoyerAccesApp = (projet: number, b: { email?: string; tel?: string; mail: boolean; sms: boolean }) =>
  agJson<CdnProjet & { mail: string | null; sms: string | null; avertissement?: string }>(`/countdown/projets/${projet}/acces`, 'POST', b)
export const nouveauPinApp = (projet: number) => agJson<CdnProjet>(`/countdown/projets/${projet}/pin`, 'POST', {})
export const deconnecterAppareil = (id: number) => agJson<{ ok: boolean }>(`/countdown/acces/${id}`, 'DELETE')

/* ---- PDF des documents générés (lib/docpdf.php) ----
 * Le serveur rend chaque document en PDF PLAT, le vérifie et le garde : c'est ce PDF —
 * jamais le HTML — qui part en pièce jointe et qu'on charge dans DocuSign. */
export type PdfPret = { ok: boolean; pages?: number; octets?: number; moteur?: string; err?: string; nom?: string }
/** Rendre et vérifier le PDF d'un document tout de suite (à la génération). */
export async function preparerPdf(id: number): Promise<PdfPret> {
  try {
    const r = await apiFetch(`/documents/${id}/pdf`, { method: 'POST' })
    const d = await r.json().catch(() => null)
    return d && typeof d === 'object' ? d as PdfPret : { ok: false, err: `HTTP ${r.status}` }
  } catch { return { ok: false, err: 'serveur injoignable' } }
}
/** L'adresse du PDF d'un ou plusieurs documents (un seul fichier, dans l'ordre donné). */
export const urlPdf = (ids: number[], nom?: string, dl = false) =>
  `${BASE}/documents/pdf?ids=${ids.join(',')}&pieces=1${nom ? `&nom=${encodeURIComponent(nom)}` : ''}${dl ? '&dl=1' : ''}`
/** Télécharge le PDF (un fichier, les fichiers joints aux annexes compris, dans la langue de
 *  chaque document) ; renvoie la raison d'un échec, sinon null. */
/** Un PDF reçu en entier ? (en-tête %PDF- au début, %%EOF à la fin) — un téléchargement coupé en
 *  route donnait un fichier dont les dernières pages ne s'ouvraient pas. */
async function pdfComplet(b: Blob): Promise<boolean> {
  if (b.size < 64) return false
  const debut = await b.slice(0, 5).text()
  const fin = await b.slice(Math.max(0, b.size - 2048)).text()
  return debut === '%PDF-' && fin.includes('%%EOF')
}
export async function telechargerPdf(ids: number[], nom: string): Promise<string | null> {
  try {
    // Double contrôle : le serveur dessine chaque page avant d'envoyer ; ici on vérifie que le fichier
    // est arrivé entier, sinon une seconde demande.
    let r: Response | null = null
    let b: Blob | null = null
    for (let essai = 0; essai < 2; essai++) {
      r = await apiFetch(`/documents/pdf?ids=${ids.join(',')}&pieces=1&nom=${encodeURIComponent(nom)}&dl=1`)
      if (!r.ok) { const d = await r.json().catch(() => null) as { message?: string } | null; return d?.message || `HTTP ${r.status}` }
      b = await r.blob()
      if (await pdfComplet(b)) break
      b = null
    }
    if (!r || !b) return 'le PDF est arrivé incomplet deux fois — réessayez'
    const u = URL.createObjectURL(b)
    const a = document.createElement('a')
    a.href = u; a.download = nom.replace(/[\\/:*?"<>|]+/g, ' ').trim() + '.pdf'
    document.body.appendChild(a); a.click(); a.remove()
    setTimeout(() => URL.revokeObjectURL(u), 30_000)
    const ctl = r.headers.get('X-Pdf-Controle')
    if (ctl) return `PDF téléchargé, mais le contrôle page par page signale un problème — ${decodeURIComponent(ctl)}`
    return null
  } catch { return 'serveur injoignable' }
}

/* ---- Développement → Réseau (et annexe 6 du DIP) ---- */
export type ReseauValide = { cp: string; potentiel: number | null; oppId: number | null; par: string; le: string }
export type ReseauPropose = { cp: string; cpSource: '' | 'cockpit' | 'emplacement'; potentiel: number | null; potSource: '' | 'implantation' | 'emplacement' }
type ReseauValidation = { cle: string; valide: ReseauValide | null; propose: ReseauPropose; clients?: number | null; statutForce?: string
  /** L'exploitant du magasin, saisi sur la fiche de l'emplacement (annexe 6 du DIP). */
  proprietaire?: string; contactEmail?: string; contactTel?: string }
export type ReseauOuvert = ReseauValidation & { lie?: boolean; id: string; nom: string; ville: string; cp: string; oppId: number | null; potentiel: number | null
  ans: Record<string, number | null>; ytd: number | null; ytdRef: number | null; depuis: number | null; ouvertLe: string; franchise: boolean | null; exploitant: string; sansCockpit?: boolean }
/** Un emplacement en travaux, signé ou en prospection (la section suit le Type de la fiche). */
export type ReseauLieu = ReseauValidation & { oppId: number; nom: string; ville: string; cp: string; kind: OppKind; potentiel: number | null; candidat: string; ouverture: string | null; countdownId: number | null; candidats: number; etape: number | null }
export type ReseauAnnexe = { ouverture: boolean; recherche: boolean }
export type Reseau = { ok: boolean; hors?: number[]; cockpit: boolean; erreur: string | null; annees: number[]; annee: number; moisClos: number; nbEtapes: number
  franchiseLue: boolean; ouverts: ReseauOuvert[]; travaux: ReseauLieu[]; signes: ReseauLieu[]; prospection: ReseauLieu[]; annexe: ReseauAnnexe; lu: string
  /** CA potentiel et code postal validés de chaque emplacement (clé = son id), dans une section ou non. */
  valides?: Record<string, { cp: string; potentiel: number | null; le: string }> }
/** null = lecture impossible. */
export async function lireReseau(frais = false): Promise<Reseau | null> {
  try {
    const r = await apiFetch('/reseau' + (frais ? '?frais=1' : ''))
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return d && d.ok ? d as Reseau : null
  } catch { return null }
}
/** Valide (ou corrige) le code postal et le CA potentiel d'une ligne du réseau ; rend le réseau relu. */
export async function validerReseau(v: { cle: string; cp?: string; potentiel?: number | null; oppId?: number | null; storeId?: string; lienSeul?: boolean; clients?: number | null; statut?: string; proprietaire?: string; contactEmail?: string; contactTel?: string }): Promise<{ d: Reseau | null; erreur: string }> {
  try {
    const r = await apiFetch('/reseau/valider', { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(v) })
    const d = await r.json().catch(() => null)
    return r.ok && d?.ok ? { d, erreur: '' } : { d: null, erreur: d?.message || `Échec (HTTP ${r.status}).` }
  } catch { return { d: null, erreur: 'Réseau indisponible.' } }
}
export async function retirerValidationReseau(cle: string): Promise<Reseau | null> {
  try {
    const r = await apiFetch('/reseau/valider?cle=' + encodeURIComponent(cle), { method: 'DELETE' })
    const d = await r.json().catch(() => null)
    return r.ok && d?.ok ? d : null
  } catch { return null }
}
export async function ecrireAnnexeReseau(a: Partial<ReseauAnnexe>): Promise<ReseauAnnexe | null> {
  try {
    const r = await apiFetch('/reseau/annexe', { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(a) })
    const d = await r.json().catch(() => null)
    return r.ok && d?.annexe ? d.annexe : null
  } catch { return null }
}

/* ============ Application mobile : formation des candidats franchisés (lib/formation.php) ============ */
export type FmtBlocCand = { n: number; formateur: string; source: '' | 'candidat' | 'reseau'; email: string; lien: string; valideLe: string; acquis: number; total: number; photos: number }
/** Le rétro-planning et l'agenda du dossier : l'app du countdown de son emplacement (lien direct, PIN compris). */
export type FmtRetro = { id: number; nom: string; ouverture: string; pin: string; lien: string; oppId: number | null; appareils: number }
export type FmtCandidat = { nom: string; email: string; lang: string; zone: string; etape: number; etapeNom: string; lien: string; retro: FmtRetro | null; valides: number; blocs: FmtBlocCand[]
  /** Formation initiale achevée (blocs exigés validés, compétences pré-ouverture et ouverture au niveau visé) ; sinon ce qui manque. */
  complet: boolean; manque: string[]; requis: number; acquis: number; facultatif: number; facultatifAcquis: number; continu: number; continuAcquis: number }
export type FmtSuivi = { blocs: { n: number; titre: string; role: string; fo: string; points: number; phase: FmtPhase }[]; candidats: FmtCandidat[]; formateurs: { nom: string; email: string; lien: string }[]; adresse: string }
export type FmtPhase = 'pre' | 'ouv' | 'con'
export type FmtProfil = 'gerant' | 'vendeur' | 'etudiant' | 'multi'
export type FmtItemRef = { id: string; fr: string; nl: string; fo: string; dfr?: string; phase: FmtPhase; bloq: boolean; poles: boolean; phaseDefaut: FmtPhase; bloqDefaut: boolean; polesDefaut: boolean
  /** Critère « Réussi si… » : accepté, sinon la PROPOSITION (critPropose). */
  crit: string; critNl: string; critPropose: boolean; critPropFr: string; critPropNl: string
  renouv: number; renouvDefaut: number; heures: string; fiche: string; ficheNom: string; video: string; profils: FmtProfil[] }
/** D'où vient un guide (lot 4b, 06/11/2026) : `cockpit` = le référentiel du Cockpit › Formation, leur éditeur (copie
 *  périmée quand `perime`) ; `local` = repli du CRM, le Cockpit ne l'a jamais rendu. `cockpitFormation` : l'adresse du
 *  module Formation (« Modifier dans le Cockpit ↗ »). */
export type GuidesSource = { source: 'cockpit' | 'local'; lu: string; perime: boolean; erreur: string; cockpitFormation: string }
export type FmtReferentiel = {
  source?: GuidesSource
  /** Textes du référentiel restés en français dans le guide NL (sans traduction connue). */
  manquantsNl?: string[]
  /** Les noms des 5 pôles notés de 1 à 5, et le repère du réseau tracé sur les graphiques (0 = aucun). */
  nomsPoles: { fr: string; nl: string }[]; repere: number; phases: { k: FmtPhase; fr: string; nl: string }[]
  blocs: { n: number; fr: string; nl: string; role: string; roleNl: string; fo: string; heures: number; heuresDefaut: number; items: FmtItemRef[] }[]
  guide: Record<'fr' | 'nl', { suivi: string; fiches: string }>
}
export const lireReferentielFormation = () => agJson<FmtReferentiel>('/formation/referentiel')
export const urlAttestationFormation = (prospect: string, dl = false) => `${BASE}/formation/attestation?prospect=${encodeURIComponent(prospect)}${dl ? '&dl=1' : ''}`
export const lireFormation = () => agJson<FmtSuivi>('/formation/suivi')
export const suivreFormation = (prospect: string) => agJson<{ ok: boolean }>('/formation/suivi', 'POST', { prospect })
export const poserFormateur = (prospect: string, bloc: number, nom: string, email?: string) =>
  agJson<{ ok: boolean }>('/formation/formateur', 'PUT', email === undefined ? { prospect, bloc, nom } : { prospect, bloc, nom, email })
export const envoyerLienFormation = (p: { role: 'c'; prospect: string } | { role: 'f'; nom: string }) => agJson<{ ok: boolean; error?: string }>('/formation/envoyer', 'POST', p)
export const nouveauLienFormation = (p: { role: 'c'; prospect: string } | { role: 'f'; nom: string }) => agJson<{ ok: boolean }>('/formation/nouveau-lien', 'POST', p)
export const rouvrirBlocFormation = (prospect: string, bloc: number) => agJson<{ ok: boolean }>('/formation/rouvrir', 'POST', { prospect, bloc })
/* ============ Suivi candidat franchisé → Guides (lib/guides.php) ============ */
export type GdQui = 'franchise' | 'atelier' | 'ensemble' | 'formateurs'
export type GdTxt = { fr: string; nl: string }
export type GdPoint = { k: string; titre: GdTxt; qui: GdQui; j: number | null; preuve: GdTxt }
export type GdSection = { k: string; titre: GdTxt; intro: GdTxt; type: 'points' | 'contacts'; points: GdPoint[] }
export type GdEquipier = { id: number; nom: string; profil: FmtProfil; valideLe: string; validePar: string }
export type GdFormateur = { n: number; titre: string; nom: string; email: string; lien: string; envoyeLe: string; valideLe: string }
export type GdDoc = { id: number; nom: string; le: string }
export type GdDossier = {
  nom: string; email: string; telephone: string; lang: string; zone: string; etape: number; etapeNom: string
  dip: { genere: string; remise: string; valide: string; signe: string; accuse: string }
  contrat: { genere: string; signe: string; signeId: number; valide: string; aSigne: boolean }
  countdown: { id: number; ouverture: string; pin: string; consultant: string; faits: number; total: number; adresse: string } | null
  admin: { n: number; faits: number }; guides: Record<string, GdDoc>; packLe: string; lienCandidat: string
  formateurs: GdFormateur[]; formation: { complet: boolean; manque: string[]; valides: number }
  examen: { valideLe: string; reussi: boolean; rates: number }; theorique?: GdTheorique; equipe: GdEquipier[]
}
export type GdRegles = { examen: boolean; theorique?: boolean; formation?: boolean; ouverture: boolean; equipe: boolean }
/** L'examen théorique (lib/examens.php) : ouvert par le consultant, essais, thèmes à refaire. */
export type GdTheorique = { ouvert: boolean; reussi: boolean; reussiLe: string; aRefaire: string[]; essaisFaits: number; essais: number; banque: boolean }
export type ExmPassage = { id: number; mode: 'entrainement' | 'final'; essai: number; theme: string | null; debut: string; fin: string | null; reussi: boolean | null
  resultat: { themes: { code: string; nom: Record<string, string>; n: number; bons: number; pct: number; bloqRatee: boolean; reussi: boolean }[] } | null }
export const lireExamenDossier = (prospect: string) => agJson<{ etat: GdTheorique & { entrainement: Record<string, number>; themesReussis: Record<string, number>; erreur: string | null }; passages: ExmPassage[] }>(`/examens/dossier?prospect=${encodeURIComponent(prospect)}`)
export const ouvrirExamen = (prospect: string, fermer = false) => agJson<{ ok: boolean }>('/examens/ouvrir', 'POST', { prospect, fermer })
export const essaiExamen = (prospect: string) => agJson<{ ok: boolean }>('/examens/essai', 'POST', { prospect })
export type GdRenouv = { prospect: string; email: string; item: string; titre: string; bloc: number; mois: number; derniere: string; echeance: string; jours: number; formateur: string }
export type GdVue = {
  dossiers: GdDossier[]; regles: GdRegles; etapes: { dip: number | null; signature: number | null; examen: number | null; formation?: number | null; ouverture: number | null }
  guide: GdSection[]; guideSource?: GuidesSource; aTrancher: string[]; modele: string[]; renouvellements: GdRenouv[]
  qui: Record<GdQui, [string, string]>; profils: Record<FmtProfil, [string, string]>
}
export type GdEtat = { regles: GdRegles; examen: { valideLe: string; reussi: boolean; rates: number }; theorique?: GdTheorique; formation?: { requis: number; valides: number; manque: number[] }; attestation: { complet: boolean; manque: string[] }; equipe: { n: number; valides: number } }
export const lireGuides = () => agJson<GdVue>('/guides')
export const lireEtatGuides = (prospect: string) => agJson<GdEtat>(`/guides/etat?prospect=${encodeURIComponent(prospect)}`)
export const lireGuideHtml = async (prospect: string, lang: string) => {
  const r = await agJson<{ preouverture: string; retroplanning: string; calendrier?: string; fidelite?: string; manquants?: string[] }>(`/guides/html?prospect=${encodeURIComponent(prospect)}&lang=${lang === 'nl' ? 'nl' : 'fr'}`)
  if (r.d) r.d = { preouverture: await poserQr(r.d.preouverture), retroplanning: await poserQr(r.d.retroplanning), calendrier: r.d.calendrier ?? '', fidelite: r.d.fidelite ?? '', manquants: r.d.manquants ?? [] }
  return r
}
/** `<img data-qr="URL">` → le code QR dessiné en image (GIF en data: — wkhtmltopdf ne lit pas un SVG intégré). */
export async function poserQr(html: string): Promise<string> {
  if (!html.includes('data-qr="')) return html
  const { default: qrcode } = await import('qrcode-generator')
  const dec = (u: string) => u.replace(/&amp;/g, '&').replace(/&quot;/g, '"').replace(/&#0?39;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>')
  return html.replace(/<img data-qr="([^"]+)"/g, (_m, u: string) => {
    try { const q = qrcode(0, 'M'); q.addData(dec(u)); q.make(); return `<img src="${q.createDataURL(6, 2)}"` } catch { return '<img' }
  })
}
export const ecrireReglesGuides = (r: Partial<GdRegles>) => agJson<{ ok: boolean; regles: GdRegles }>('/guides/regles', 'PUT', r)
export const packGuides = (prospect: string, docs: number[], envoyer: boolean) =>
  agJson<{ ok: boolean; objet?: string; corps?: string; sms?: string; docs?: GdDoc[]; email?: string; lang?: string; statut?: string; error?: string; message?: string }>('/guides/pack', 'POST', { prospect, docs, envoyer })
export const ajouterEquipier = (prospect: string, nom: string, profil: FmtProfil) => agJson<{ ok: boolean; equipe: GdEquipier[] }>('/guides/equipe', 'POST', { prospect, nom, profil })
export const majEquipier = (id: number, b: { nom?: string; profil?: FmtProfil; valide?: boolean }) => agJson<{ ok: boolean; equipe: GdEquipier[] }>(`/guides/equipe/${id}`, 'PUT', b)
export const retirerEquipier = (id: number) => agJson<{ ok: boolean; equipe: GdEquipier[] }>(`/guides/equipe/${id}`, 'DELETE')
export const noterRecyclage = (prospect: string, item: string, le?: string) => agJson<{ ok: boolean; renouvellements: GdRenouv[] }>('/guides/recyclage', 'POST', { prospect, item, ...(le ? { le } : {}) })
export const urlRapportFormation = (prospect: string, dl = false) => `${BASE}/formation/rapport?prospect=${encodeURIComponent(prospect)}${dl ? '&dl=1' : ''}`

/* ---- Développement → Assistant expansion (agences du rayon, brochure, publicité Meta) ---- */
export type ExpMedia = { type: '' | 'image' | 'video' | 'post'; ref?: string; opp?: number; lien?: string; postId?: string; videoId?: string; image?: string; nom?: string }
export type ExpPub = { budgetJour: number; jours: number; debut: string; rayon: number; ageMin: number; ageMax: number; apport: boolean
  titre: string; message: string; description: string; merci: string; media: ExpMedia }
export type ExpMail = { objet: string; texte: string; sms?: string; brochure?: boolean; avecSms?: boolean }
export type ExpMeta = { formId?: string; campaignId?: string; adsetId?: string; creativeId?: string; adId?: string; videoId?: string; fin?: string; creeLe?: string }
export type Expansion = { id: number; nom: string; commune: string; communeLocale?: string; cp: string; lat: number | null; lng: number | null; lang: 'fr' | 'nl'; rayon: number
  oppId: number | null; score: number | null; ca: number | null; source: string; mail: ExpMail | null; pub: ExpPub; meta: ExpMeta
  metaStatut: string; metaErreur: string; metaLuLe: string; campaignId: number | null; archive: boolean; creePar: string; creeLe: string
  envoyes: number; depense: number; prospects: number; candId?: number | null }
/** Une zone candidate retenue du Scouting (« Zones candidates retenues ») : le point de départ d'un lieu de l'assistant. */
export type ZoneRetenue = { id: number; nom: string; commune: string; arr: string; prov: string; lat: number; lng: number; menages: number; ca: number; score: number; le: string; expansionId: number | null }
export type ExpQuestion = { key: string; label: string; options: string[] }
export type MetaAdsEtat = { appId: string; appSource?: string; appSecretSet: boolean; tokenSet: boolean; pageId: string; act: string; version: string
  dsaBeneficiaire: string; dsaPayeur: string; confidentialite: string; pret: boolean; erreur?: string; source?: string
  jeton?: { valide: boolean; type: string; expire: number; permissions: string[]; appOk: boolean; manque: string[] }
  comptes?: { id: string; nom: string; statut: number; devise: string }[]; pages?: { id: string; nom: string }[] }
export type ExpListe = { expansions: Expansion[]; zones?: ZoneRetenue[]; meta: MetaAdsEtat; questions: Record<'fr' | 'nl', ExpQuestion[]>; apport: Record<'fr' | 'nl', ExpQuestion>
  defaut: { rayon: number; budgetJour: number; jours: number; inactifJours: number } }
export type ExpContact = { id: number; nom: string; email: string; telephone: string; lang: string; contacteLe: string; ici: boolean; inactif: boolean; raison: string }
export type ExpAgence = { agenceId: number | null; placeId: string; nom: string; ville: string; cp: string; km: number | null; note: number | null; type?: string
  site?: string; email?: string; emailEtat?: string; telephone?: string; contacts: ExpContact[] }
export type ExpSuivi = { expansion: Expansion; agences: { agence: string; agenceId: number; contact: string; email: string; statut: string; sms: string; le: string }[]
  reponses: number; candidats: { nom: string; email: string; etape: number; arrete: boolean; le: string }[]
  jours: { jour: string; depense: number; impressions: number; clics: number; prospects: number }[] }
export type ExpPublication = { id: string; texte: string; le: string; lien: string; image: string; type: 'photo' | 'video' | 'texte'; videoId: string }
export const listerExpansions = () => agJson<ExpListe>('/expansions')
export const creerExpansions = (points: { nom?: string; commune: string; cp: string; lat?: number | null; lng?: number | null; score?: number | null; ca?: number | null; oppId?: number | null; candId?: number | null }[], source: 'scouting' | 'manuel' | 'emplacement') =>
  agJson<{ ok: boolean; ids: number[]; deja: number[]; expansions: Expansion[] }>('/expansions', 'POST', { points, source })
export const majExpansion = (id: number, p: Partial<Pick<Expansion, 'nom' | 'rayon' | 'lang' | 'oppId' | 'lat' | 'lng' | 'archive' | 'mail' | 'pub'>>) =>
  agJson<{ ok: boolean; expansion: Expansion }>(`/expansions/${id}`, 'PUT', p)
export const supprimerExpansion = (id: number) => agJson<{ ok: boolean }>(`/expansions/${id}`, 'DELETE')
export const agencesExpansion = (id: number, cps: string[]) => agJson<{ agences: ExpAgence[]; rayon: number }>(`/expansions/${id}/agences`, 'POST', { cps })
export const envoyerAgencesExpansion = (p: { expansionId: number; contacts: number[]; lang: 'fr' | 'nl'; mail: { objet: string; texte: string }; vars: Record<string, string>; brochure: boolean; sms: boolean; smsTexte?: string; apercu?: boolean; relance?: boolean; lien?: boolean; accuse?: boolean }) =>
  agJson<{ ok: boolean; resultats: EnvoiAgenceResultat[] }>('/agences/envoi', 'POST', p)
export const creerPubExpansion = (id: number) => agJson<{ ok: boolean; expansion: Expansion }>(`/expansions/${id}/meta`, 'POST', {})
export const statutPubExpansion = (id: number, actif: boolean) => agJson<{ ok: boolean; expansion: Expansion }>(`/expansions/${id}/meta/statut`, 'POST', { actif })
export const lirePubExpansion = (id: number) => agJson<{ ok: boolean; expansion: Expansion }>(`/expansions/${id}/meta/lire`, 'POST', {})
export const suiviExpansion = (id: number) => agJson<ExpSuivi>(`/expansions/${id}/suivi`)
/* 5. Retours (lib/expansion_retours.php) : les réponses des agences écrites, rangées par lieu */
export type ExpRetoursStats = { ecrites: number; envoyeLe: string; repondu: number; reponses: number; nonTraitees: number; delai: number | null; biens: number; aValider: number
  visites: number; emplacements: number; refuses: number; sansReponse: number; relancables: number; relancees: number
  /** Suivi des envois : agences qui ont lu (accusé), ouvert la brochure ; aucun signe (ni réponse, ni accusé, ni brochure) ≥ 7 j. */
  lues?: number; brochure?: number; accuseDemande?: number; lienEnvoye?: number; sansSigne?: number }
export type ExpRetourMail = { id: number; agenceId: number; agence: string; villeAgence: string; de: string; objet: string; texte: string; lu: boolean; le: string
  etat: '' | 'rien' | 'repondu' | 'bien'; bienId: number | null }
export type ExpBien = AgenceBien & { agence: string; villeAgence: string; parking: string; dispo: string; motif: string }
export type ExpRelance = { contactId: number; agenceId: number; agence: string; email: string; envoyeLe: string; relanceLe: string; mobile: boolean; pret: boolean }
export type ExpRetours = { stats: ExpRetoursStats | null; mails: ExpRetourMail[]; biens: ExpBien[]; relance: ExpRelance[]; lieux: { id: number; nom: string }[]; relanceJours: number }
export type ExpRetoursPub = {
  pub: boolean; metaStatut: string; metaErreur: string; metaLuLe: string; pubDebut: string; pubJours: number; budgetJour: number
  leads: number; depense: number; clics: number; impressions: number; candidats: number; candidatsOuverts: number
}
export type ExpRetoursLieu = ExpRetoursStats & ExpRetoursPub & { id: number; nom: string; cp: string; lang: string }
export const retoursExpansion = (id: number) => agJson<ExpRetours>(`/expansions/${id}/retours`)
export type ExpRetourTout = ExpRetourMail & { expansionId: number; lieu: string; lang: string }
export type ExpBienTout = ExpBien & { expansionId: number; lieu: string }
export type ExpRetoursTout = { mails: ExpRetourTout[]; biens: ExpBienTout[]; lieux: ExpRetoursLieu[]; relanceJours: number; tousLieux: { id: number; nom: string }[] }
export const retoursTout = () => agJson<ExpRetoursTout>('/expansions/retours/tout')
export const retoursLieux = () => agJson<{ lieux: ExpRetoursLieu[]; relanceJours: number }>('/expansions/retours')
export const classerRetour = (id: number, p: { msgId: number; etat?: '' | 'rien' | 'repondu'; expansionId?: number; lu?: boolean }) =>
  agJson<{ ok: boolean }>(`/expansions/${id}/retours/classer`, 'POST', p)
export const bienDepuisRetour = (id: number, p: Partial<AgenceBien> & { msgId: number; parking?: string; dispo?: string }) =>
  agJson<{ ok: boolean; bienId: number }>(`/expansions/${id}/retours/bien`, 'POST', p)
export const repondreRetour = (id: number, p: { msgId: number; texte: string }) => agJson<{ ok: boolean }>(`/expansions/${id}/retours/repondre`, 'POST', p)
export const deciderBien = (id: number, bid: number, p: { statut: BienStatut; motif?: string; visite?: string; prevenir?: boolean; objet?: string; texte?: string }) =>
  agJson<{ ok: boolean; prevenue: boolean }>(`/expansions/${id}/biens/${bid}`, 'POST', p)
/** L'étude de potentiel du point (zone retenue du Scouting, comparée aux autres) et les boulangeries du rayon avec ce que Google en a dit. */
export type ExpCmp = { rang: number; part: number }
export type ExpZonePotentiel = { id: number; nom: string; commune: string; le: string; caTtc: number; caHt: number; score: number; menages: number; marche: number
  emprise: number; boulangeries: number; fortes: number; caM2: number; zones: number; rangScore: number
  cmp: { menages: ExpCmp; marche: ExpCmp; fortes: ExpCmp; emprise: ExpCmp; caM2: ExpCmp; ca: ExpCmp } }
export type ExpConcurrent = { id: string; nom: string; lat: number; lng: number; km: number; adresse: string; patisserie: boolean; note?: number | null; avis?: number | null
  statut?: string; dernierAvis?: string; googleLe?: string; url?: string; extraits?: { note: number; le: string; texte: string }[]; photo?: string | null; photoAuteur?: string }
export type ExpPotentiel = { zone: ExpZonePotentiel | null; concurrents: ExpConcurrent[]; rayon: number; google: boolean }
export const potentielExpansion = (id: number) => agJson<ExpPotentiel>(`/expansions/${id}/potentiel`)
/** Google lit les concurrents (10 par appel) — la route du Scouting, qui garde la fiche 30 jours. */
export const lireGoogleConcurrents = (rows: { id: string; name: string; lat: number; lng: number }[]) =>
  agJson<{ erreur?: string | null }>('/scouting/concurrents/google', 'POST', { rows })
export const lireMetaAds = (verifier = false) => agJson<MetaAdsEtat>('/meta-ads' + (verifier ? '?verifier=1' : ''))
export const reglerMetaAds = (p: Partial<{ pageId: string; act: string; dsaBeneficiaire: string; dsaPayeur: string; confidentialite: string; verifier: boolean }>) =>
  agJson<MetaAdsEtat & { ok: boolean }>('/meta-ads/reglages', 'PUT', p)
export const publicationsPage = () => agJson<{ publications: ExpPublication[] }>('/meta-ads/publications')
export type CleIntegration = { nom: string; portail: string; integration: string; indice: string; le: string; par: string; lisible: boolean }
export const lireCles = () => agJson<{ cles: CleIntegration[]; reprise: { le?: string; passees?: string[]; echecs?: string[]; illisibles?: string[]; erreur?: string } | null }>('/cles')

/* ---- Réseau → Échéances des baux (un bail commercial par emplacement) ---- */
export type BailEcheance = { cle: string; type: 'triennat' | 'indexation' | 'renouvellement' | 'fin'; date: string; echeance: string; debut?: string; libelle: string; faire: string; jours?: number }
export type Bail = { oppId: number; lieu: string; debut: string; dureeAns: number; loyer: number | null; preavisMois: number; indexation: boolean; prevenir: boolean; note: string; par: string; le: string
  fin: string; commence: boolean; ecoule: number; echeances: BailEcheance[]; prochaine: BailEcheance | null; demarche: BailEcheance | null; niveau: 'rouge' | 'ambre' | 'neutre'
  alertes: { cle: string; palier: string; echeance: string; le: string }[] }
export type Baux = { ok: boolean; baux: Bail[]; passe: { le: string; alertes: number; mails: number } | null }
/** null = lecture impossible. */
export async function lireBaux(): Promise<Baux | null> {
  try {
    const r = await apiFetch('/baux')
    const d = await r.json().catch(() => null)
    return r.ok && d?.ok ? d as Baux : null
  } catch { return null }
}
export type BailSaisie = { debut: string; dureeAns: number; loyer: number | null; preavisMois: number; indexation: boolean; prevenir: boolean; note: string }
/** `debut` vide = bail retiré. */
export async function ecrireBail(oppId: number, b: BailSaisie): Promise<{ d: Baux | null; erreur: string }> {
  try {
    const r = await apiFetch(`/baux/${oppId}`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(b) })
    const d = await r.json().catch(() => null)
    return r.ok && d?.ok ? { d, erreur: '' } : { d: null, erreur: d?.message || `Échec (HTTP ${r.status}).` }
  } catch { return { d: null, erreur: 'Serveur injoignable.' } }
}

/* ---- Fiche → résumé d'appel par l'IA (rien n'est écrit par le serveur) ---- */
export type PropositionAppel = { note: string; cases: string[]; rappel: { quand: string; motif: string } | null
  fiche: Record<string, string>; dossier: Record<string, string>; libelles: { fiche: Record<string, string>; dossier: Record<string, string> } }
export async function resumerAppel(b: { nom: string; texte: string; issue: string; etape: string; cases: { k: string; label: string }[] }): Promise<{ p?: PropositionAppel; erreur?: string }> {
  try {
    const r = await apiFetch('/appel/resume', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(b) })
    const d = await r.json().catch(() => null)
    if (r.ok && d?.ok) return { p: d.proposition as PropositionAppel }
    return { erreur: d?.message || `Échec (HTTP ${r.status}).` }
  } catch { return { erreur: 'Serveur injoignable.' } }
}

/* ---- Fiche → case « Appels aux franchisés » ---- */
export type FvAvis = 'bon' | 'creuser' | 'reserve'
export type FvAppel = { id: number; oppId: number | null; nom: string; tel: string; email: string; lieu: string; lang: string
  envoyeLe: string; franchiseLe: string; franchiseCanal: string; relanceLe: string; appel: '' | 'oui' | 'non'; avis: '' | FvAvis; mot: string; reponduLe: string }
export type FvFranchise = { oppId: number; nom: string; lieu: string; email: string; tel: string; mobile: boolean; lang: string }
export type FvEtat = { ok: boolean; requis: number; appels: FvAppel[]; franchises: FvFranchise[]; smsPret: boolean
  bilan?: { candidatMail?: string; candidatSms?: string; franchises?: Record<string, string> } }
async function fvAppel(path: string, init?: RequestInit): Promise<{ d: FvEtat | null; erreur: string }> {
  try {
    const r = await apiFetch(path, init)
    const d = await r.json().catch(() => null)
    return r.ok && d?.ok ? { d, erreur: '' } : { d: null, erreur: d?.message || `Échec (HTTP ${r.status}).` }
  } catch { return { d: null, erreur: 'Serveur injoignable.' } }
}
const fvJson = (method: string, b: unknown): RequestInit => ({ method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(b) })
export const lireAppelsFranchises = (prospect: string) => fvAppel('/validation?prospect=' + encodeURIComponent(prospect))
export const ajouterAppelsFranchises = (prospect: string, oppIds: number[], manuel?: { nom: string; tel: string; email: string; lieu: string; lang: string }) =>
  fvAppel('/validation', fvJson('POST', { prospect, oppIds, manuel }))
export const envoyerAppelsFranchises = (b: { prospect: string; ids: number[]; mailCandidat: boolean; smsCandidat: boolean; franchises: boolean }) =>
  fvAppel('/validation/envoyer', fvJson('POST', b))
export const relancerAppelFranchise = (id: number) => fvAppel(`/validation/${id}/relancer`, { method: 'POST' })
export const retirerAppelFranchise = (id: number) => fvAppel(`/validation/${id}`, { method: 'DELETE' })

/* ---------------- Recrutement → Commerciaux (postes reliés à un formulaire Meta, lib/commerciaux.php) ---------------- */
export type RcEtape = 'recu' | 'mail' | 'tel' | 'entrevue' | 'contrat' | 'engage' | 'ecarte'
export type RcRemu = { mode: 'fixe' | 'commission' | 'mixte'; fixe: number | null; fixeUnite: 'mois' | 'heure' | 'jour'; pct: number | null; base: 'apporte' | 'secteur'; pendantMois: number; primeClient: number | null; frais: string; plafond: number | null }
export type RcMission = { contrat: string; secteur: string; langues: string; debut: string; dureeMois: number; heures: string; missions: string[]; remu: RcRemu; objectifs: string; conditions: string }
export type RcPoste = { id: number; titre: string; secteur: string; langues: string; annonce: string; statut: 'ouvert' | 'pourvu' | 'ferme'; missionType: RcMission; creeLe: string; formulaires: { id: string; nom: string; lang: string }[]; formId: number | null }
export type RcCandidat = { id: number; posteId: number | null; nom: string; email: string; telephone: string; lang: string; etape: RcEtape; motif: string; source: string; formName: string; reponses: string[]; mission: RcMission | null; missionEnvoyeLe: string; signeLe: string; creeLe: string; majLe: string; derniere: string; entrevue: string; quest: RcQuest }
/** Le questionnaire d'une candidature : envoyé (lien posé à l'envoi), lien ouvert, rempli, `nouveau` = rempli pas encore lu. */
export type RcQuest = { formId: number; envoyeLe: string; ouvertLe: string; rempliLe: string; nouveau: boolean }
export type RcFil = { id: number; type: string; texte: string; par: string; le: string }
export type RcEntrevue = { id: number; quand: string; lieu: string; avec: string; statut: 'prevue' | 'faite' | 'annulee'; avis: '' | 'favorable' | 'reserve' | 'defavorable'; notes: string }
export type RcListe = { postes: RcPoste[]; candidats: RcCandidat[]; etapes: Record<RcEtape, string>; contrats: Record<string, string>; smsPret: boolean; questionnaires: { id: number; nom: string }[]; questDefaut: number }
export type RcDetail = { candidat: RcCandidat; fil: RcFil[]; entrevues: RcEntrevue[]; questionnaire: { formId: number; nom: string; le: string; lignes: { q: string; r: string; type: string }[] } | null }
async function rcAppel<T>(path: string, method = 'GET', body?: unknown): Promise<{ d: T | null; erreur: string }> {
  try {
    const r = await apiFetch(path, body === undefined ? { method } : { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) })
    const d = await r.json().catch(() => null)
    if (r.ok && d?.ok) return { d: d as T, erreur: '' }
    return { d: null, erreur: String(d?.message || d?.error || `Erreur ${r.status}`) }
  } catch { return { d: null, erreur: 'Serveur injoignable.' } }
}
export const rcLire = () => rcAppel<RcListe>('/commerciaux')
export const rcCompte = async () => (await rcAppel<{ n: number }>('/commerciaux/compte')).d?.n ?? 0
export const rcPosteEcrire = (p: Partial<RcPoste>, id?: number) => rcAppel<RcListe & { id: number }>(id ? `/commerciaux/postes/${id}` : '/commerciaux/postes', id ? 'PUT' : 'POST', p)
export const rcPosteSupprimer = (id: number) => rcAppel<RcListe>(`/commerciaux/postes/${id}`, 'DELETE')
export const rcCandidatAjouter = (c: { nom: string; email: string; telephone: string; lang: string; posteId: number | null; source: string }) => rcAppel<RcListe & { id: number; statut: string }>('/commerciaux/candidats', 'POST', c)
export const rcDetail = (id: number) => rcAppel<RcDetail>(`/commerciaux/candidats/${id}`)
export const rcModifier = (id: number, p: Record<string, unknown>) => rcAppel<RcDetail>(`/commerciaux/candidats/${id}`, 'PUT', p)
export const rcQuestLu = (id: number) => rcAppel<RcDetail>(`/commerciaux/candidats/${id}/quest-lu`, 'POST')
export const rcEffacer = (id: number) => rcAppel<RcListe>(`/commerciaux/candidats/${id}`, 'DELETE')
export const rcNote = (id: number, texte: string) => rcAppel<RcDetail>(`/commerciaux/candidats/${id}/note`, 'POST', { texte })
export const rcAppelConsigne = (id: number, issue: string, note: string) => rcAppel<RcDetail>(`/commerciaux/candidats/${id}/appel`, 'POST', { issue, note })
export const rcEntrevue = (id: number, e: { quand: string; lieu: string; avec: string }) => rcAppel<RcDetail>(`/commerciaux/candidats/${id}/entrevues`, 'POST', e)
export const rcEntrevueMaj = (eid: number, e: Partial<RcEntrevue>) => rcAppel<RcDetail>(`/commerciaux/entrevues/${eid}`, 'PUT', e)
export const rcEntrevueRetirer = (eid: number) => rcAppel<RcDetail>(`/commerciaux/entrevues/${eid}`, 'DELETE')
/** Un modèle composé pour une candidature (sa langue ; `repli` = version française faute de NL). */
export type RcModeleCompose = { id: number; k: string; nom: string; suite: string; mission: boolean; canal: 'mail' | 'sms'; objet: string; texte: string; lang: string; repli: boolean }
/** Un modèle d'e-mail de l'équipe, tel qu'il s'édite (variables entre accolades). */
export type RcModele = { id: number; nom: string; objetFr: string; texteFr: string; objetNl: string; texteNl: string; suite: string; mission: boolean; base: string; uses: number; usedAt: string; par: string; majLe: string; canal: 'mail' | 'sms' }
export const rcModeles = (id: number) => rcAppel<{ lang: string; modeles: RcModeleCompose[]; smsApres?: string }>(`/commerciaux/candidats/${id}/modeles`)
/** `modele` = l'id du modèle servi, ou 'libre'. */
export const rcMail = (id: number, m: { objet: string; texte: string; mission: boolean; modele: number | 'libre'; sms?: string }) =>
  rcAppel<RcDetail & { sms?: { ok: boolean; error?: string; to?: string } }>(`/commerciaux/candidats/${id}/mail`, 'POST', m)
/** L'e-mail rendu en HTML tel qu'il partira ({questionnaire} = un lien d'exemple) et le questionnaire relié. */
export const rcMailApercu = (id: number, m: { objet: string; texte: string }) =>
  rcAppel<{ lang: string; formId: number; html: string }>(`/commerciaux/candidats/${id}/apercu`, 'POST', m)
export const rcModelesTous = () => rcAppel<{ modeles: RcModele[]; variables: string[] }>('/commerciaux/modeles')
/** Création (sans id) ou modification ; `candId` : le texte est rendu générique (son nom, son prénom… redeviennent des variables). */
export const rcModeleEcrire = (m: Partial<RcModele> & { candId?: number }, id?: number) =>
  rcAppel<{ id: number; modeles: RcModele[]; variables: string[] }>(id ? `/commerciaux/modeles/${id}` : '/commerciaux/modeles', id ? 'PUT' : 'POST', m)
export const rcModeleSupprimer = (id: number) => rcAppel<{ modeles: RcModele[]; variables: string[] }>(`/commerciaux/modeles/${id}`, 'DELETE')
export type RcGroupeTexte = { objetFr: string; texteFr: string; objetNl: string; texteNl: string }
/** Un SMS à une candidature ; `modele` = l'id du modèle servi, ou 'libre'. */
export const rcSms = (id: number, m: { texte: string; modele: number | 'libre' }) => rcAppel<RcDetail>(`/commerciaux/candidats/${id}/sms`, 'POST', m)
export const rcSmsGroupe = (ids: number[], modeleId: number | null, t: RcGroupeTexte, apercu = false) =>
  rcAppel<{ envoyes: number; echecs: { id: number; nom: string; raison: string }[]; apercu?: { objet: string; texte: string; lang: string; repli: boolean; nom: string } }>(
    '/commerciaux/sms-groupe', 'POST', { ids, modeleId, texteFr: t.texteFr, texteNl: t.texteNl, apercu })
export const rcMailGroupe = (ids: number[], modeleId: number | null, t: RcGroupeTexte, apercu = false, sms = false) =>
  rcAppel<{ envoyes: number; echecs: { id: number; nom: string; raison: string }[]; smsEnvoyes?: number; smsSans?: { id: number; nom: string; raison: string }[];
    apercu?: { objet: string; texte: string; lang: string; repli: boolean; nom: string } }>(
    '/commerciaux/mail-groupe', 'POST', { ids, modeleId, ...t, apercu, sms })
/** Adresse de la feuille de mission en PDF (session exigée : ouverte dans le même navigateur). */
export const rcMissionUrl = (id: number, lang: string, dl = false) => `${BASE}/commerciaux/candidats/${id}/mission?lang=${lang}${dl ? '&dl=1' : ''}&t=${Date.now()}`
