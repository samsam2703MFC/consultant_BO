import type { Bootstrap, Candidate } from './types'

const BASE = (import.meta.env.VITE_API_BASE as string) || '/api'

async function req<T>(path: string, init?: RequestInit): Promise<T> {
  const res = await fetch(BASE + path, {
    credentials: 'include',
    headers: { 'Content-Type': 'application/json' },
    ...init,
  })
  if (!res.ok) {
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

export const api = {
  bootstrap: () => req<Bootstrap>('/bootstrap'),

  submitApplication: (form: Record<string, string>) =>
    req<{ ok: boolean; candidate: Candidate; badge: { code: string; name: string } }>(
      '/application',
      { method: 'POST', body: JSON.stringify(form) },
    ),

  passQuiz: () =>
    req<{ ok: boolean; badge: { code: string; name: string } }>('/quiz', { method: 'POST' }),

  book: (slotId: number) =>
    req<{ ok: boolean; booked: string }>('/appointments', {
      method: 'POST',
      body: JSON.stringify({ slot_id: slotId }),
    }),

  interest: (kind: string, ref: string) =>
    req<{ ok: boolean }>('/interest', {
      method: 'POST',
      body: JSON.stringify({ kind, ref }),
    }),

  setLevel: (level: 1 | 2) =>
    req<{ ok: boolean; candidate: Candidate }>('/demo/level', {
      method: 'POST',
      body: JSON.stringify({ level }),
    }),
}
