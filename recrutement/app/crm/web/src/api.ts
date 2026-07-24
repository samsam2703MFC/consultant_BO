import type { Stage, Candidate, Zone } from './data'

const BASE = (import.meta.env.VITE_API_BASE as string) || './api'
export type CrmState = { stages: Stage[]; candidates: Candidate[]; zones: Zone[] }

let onUnauthorized: (() => void) | null = null
/** Register a callback fired whenever the API answers 401 (session missing/expired). */
export function setUnauthorizedHandler(fn: (() => void) | null): void { onUnauthorized = fn }

/** fetch wrapper that surfaces a 401 to the registered handler (session expiry). */
async function apiFetch(path: string, init?: RequestInit): Promise<Response> {
  const r = await fetch(`${BASE}${path}`, { credentials: 'include', ...init })
  if (r.status === 401) onUnauthorized?.()
  return r
}

/** Whether the current browser session is authenticated for the consultant space. */
export async function checkSession(): Promise<boolean> {
  try {
    const r = await fetch(`${BASE}/session`, { credentials: 'include' })
    if (!r.ok) return false
    const d = await r.json()
    return !!(d && d.authenticated)
  } catch {
    return false
  }
}

/** Exchange the shared password for a session. Returns true on success. */
export async function login(password: string): Promise<boolean> {
  try {
    const r = await fetch(`${BASE}/login`, {
      method: 'POST',
      credentials: 'include',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ password }),
    })
    return r.ok
  } catch {
    return false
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
