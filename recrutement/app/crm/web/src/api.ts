import type { Stage, Candidate, Zone } from './data'

const BASE = (import.meta.env.VITE_API_BASE as string) || './api'
export type CrmState = { stages: Stage[]; candidates: Candidate[]; zones: Zone[] }

export async function getState(): Promise<CrmState | null> {
  try {
    const r = await fetch(`${BASE}/state`, { credentials: 'include' })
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
    const r = await fetch(`${BASE}/state`, {
      method: 'PUT',
      credentials: 'include',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(state),
    })
    return r.ok
  } catch {
    return false
  }
}
