import type { Stage, Candidate, Zone } from './data'

const BASE = (import.meta.env.VITE_API_BASE as string) || './api'
export type CrmState = { stages: Stage[]; candidates: Candidate[]; zones: Zone[] }
export type CrmUser = { name: string; email: string; role: string }
export type Session = { authenticated: boolean; user: CrmUser | null }

export type OppKind = 'avail' | 'signed' | 'works' | 'prospect'
export type Opportunity = {
  id: number; position: number; city: string; spot: string; surface: string
  revenue: string; investment: string; completion: string; status: string
  kind: OppKind; photo: string | null; archived: number
}

let onUnauthorized: (() => void) | null = null
/** Register a callback fired whenever the API answers 401 (session missing/expired). */
export function setUnauthorizedHandler(fn: (() => void) | null): void { onUnauthorized = fn }

/** fetch wrapper that surfaces a 401 to the registered handler (session expiry). */
async function apiFetch(path: string, init?: RequestInit): Promise<Response> {
  const r = await fetch(`${BASE}${path}`, { credentials: 'include', ...init })
  if (r.status === 401) onUnauthorized?.()
  return r
}

/** Current session state — whether a consultant is signed in, and who. */
export async function getSession(): Promise<Session> {
  try {
    const r = await fetch(`${BASE}/session`, { credentials: 'include' })
    if (!r.ok) return { authenticated: false, user: null }
    const d = await r.json()
    return { authenticated: !!(d && d.authenticated), user: (d && d.user) || null }
  } catch {
    return { authenticated: false, user: null }
  }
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
    const d = await r.json()
    return (d && d.user) || { name: '', email, role: 'consultant' }
  } catch {
    return null
  }
}

/** Set/reset a consultant password from the login form; on success the server
 *  signs the consultant in and returns the user. */
export async function resetPassword(email: string, password: string): Promise<{ ok: boolean; user?: CrmUser; error?: string }> {
  try {
    const r = await fetch(`${BASE}/reset-password`, {
      method: 'POST',
      credentials: 'include',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email, password }),
    })
    const d = await r.json().catch(() => null)
    if (r.ok) return { ok: true, user: (d && d.user) || undefined }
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

export async function getState(): Promise<CrmState | null> {
  try {
    const r = await apiFetch('/state')
    if (!r.ok) return null
    const d = await r.json()
    if (!d || !Array.isArray(d.stages) || !Array.isArray(d.candidates)) return null
    // normalise docState: server may send {} as object
    d.candidates.forEach((c: Candidate) => { if (!c.docState || Array.isArray(c.docState)) c.docState = {} })
    return d as CrmState
  } catch {
    return null
  }
}

export async function saveState(state: CrmState): Promise<boolean> {
  try {
    const r = await apiFetch('/state', {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(state),
    })
    return r.ok
  } catch {
    return false
  }
}

// ---- Emplacements / opportunités (cd_opportunities) ----
export async function listOpportunities(): Promise<Opportunity[]> {
  try {
    const r = await apiFetch('/opportunities')
    if (!r.ok) return []
    const d = await r.json()
    return (d && Array.isArray(d.opportunities)) ? d.opportunities : []
  } catch { return [] }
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

export async function archiveOpportunity(id: number, archived: boolean): Promise<boolean> {
  try {
    const r = await apiFetch(`/opportunities/${id}/archive`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ archived }) })
    return r.ok
  } catch { return false }
}

export async function deleteOpportunity(id: number): Promise<boolean> {
  try { const r = await apiFetch(`/opportunities/${id}`, { method: 'DELETE' }); return r.ok } catch { return false }
}

/** Upload a photo for an opportunity; returns the stored web path or null. */
export async function uploadOpportunityPhoto(id: number, file: File): Promise<string | null> {
  try {
    const fd = new FormData()
    fd.append('photo', file)
    const r = await apiFetch(`/opportunities/${id}/photo`, { method: 'POST', body: fd })
    if (!r.ok) return null
    const d = await r.json().catch(() => null)
    return (d && d.photo) || null
  } catch { return null }
}
