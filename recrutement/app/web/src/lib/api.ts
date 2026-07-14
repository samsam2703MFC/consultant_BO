import type { Bootstrap, Candidate } from './types'
import { mock } from './mock'

// Relative by default ('./api') so the app works whether it is served at the
// document root or under a per-project subpath (e.g. /espace-candidat/ via an
// Apache Alias). Override with VITE_API_BASE for a cross-origin API.
const BASE = (import.meta.env.VITE_API_BASE as string) || './api'
const MOCK = import.meta.env.VITE_MOCK === '1'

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

const delay = <T>(v: T) => new Promise<T>((r) => setTimeout(() => r(v), 120))

export const api = {
  bootstrap: () =>
    MOCK ? delay(mock.bootstrap()) : req<Bootstrap>('/bootstrap'),

  login: (email: string, password: string) =>
    req<{ ok: boolean; candidate: Candidate }>('/login', {
      method: 'POST',
      body: JSON.stringify({ email, password }),
    }),

  demoLogin: () =>
    MOCK
      ? delay({ ok: true } as { ok: boolean })
      : req<{ ok: boolean; candidate: Candidate }>('/demo-login', { method: 'POST' }),

  logout: () => req<{ ok: boolean }>('/logout', { method: 'POST' }),

  submitApplication: (form: Record<string, string>) =>
    MOCK
      ? delay(mock.submitApplication())
      : req<{ ok: boolean; candidate: Candidate; badge: { code: string; name: string } }>(
          '/application',
          { method: 'POST', body: JSON.stringify(form) },
        ),

  passQuiz: () =>
    MOCK
      ? delay(mock.passQuiz())
      : req<{ ok: boolean; badge: { code: string; name: string } }>('/quiz', { method: 'POST' }),

  book: (slotId: number) =>
    MOCK
      ? delay(mock.book(slotId))
      : req<{ ok: boolean; booked: string }>('/appointments', {
          method: 'POST',
          body: JSON.stringify({ slot_id: slotId }),
        }),

  interest: (kind: string, ref: string) =>
    MOCK
      ? delay(mock.interest())
      : req<{ ok: boolean }>('/interest', {
          method: 'POST',
          body: JSON.stringify({ kind, ref }),
        }),

  setLevel: (level: 1 | 2) =>
    MOCK
      ? delay(mock.setLevel(level))
      : req<{ ok: boolean; candidate: Candidate }>('/demo/level', {
          method: 'POST',
          body: JSON.stringify({ level }),
        }),
}
