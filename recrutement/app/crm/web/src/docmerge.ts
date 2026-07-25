import type { PortalProfile } from './data'

/** Placeholders {{ key }} (documenté) ou { key } (e-mails d'étape). */
export const PLACEHOLDER_RE = /\{\{\s*([\w.-]+)\s*\}\}|\{\s*([\w.-]+)\s*\}/g
export const escapeHtml = (s: string) => s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c] as string))

/** Remplace les {{clé}} / {clé} par leur valeur (échappée). */
export const mergeDoc = (body: string, values: Record<string, string>): string =>
  body.replace(PLACEHOLDER_RE, (m, k1: string, k2: string) => {
    const k = k1 ?? k2
    return k in values ? escapeHtml(values[k]) : m
  })

export const keysInBody = (body: string): string[] => {
  const set = new Set<string>()
  let m: RegExpExecArray | null
  const re = new RegExp(PLACEHOLDER_RE.source, 'g')
  while ((m = re.exec(body))) set.add(m[1] ?? m[2])
  return [...set]
}

export const todayFR = () => new Date().toLocaleDateString('fr-BE', { day: '2-digit', month: 'long', year: 'numeric' })
const eur = (n?: number | null) => (n === null || n === undefined) ? '' : new Intl.NumberFormat('fr-BE').format(n) + ' €'

export type MergeCtx = { name?: string; zone?: string; email?: string | null; portal?: PortalProfile | null }
export type DocVar = { key: string; label?: string; source: string; required?: boolean }

/** Valeur automatique d'une source, ou null si saisie manuelle. */
export function autoValue(source: string, ctx: MergeCtx, stageName: string, user: string): string | null {
  const p = ctx.portal
  const name = (ctx.name ?? '').trim()
  switch (source) {
    case 'candidate.name': return name
    case 'candidate.firstName': return name.split(/\s+/)[0] ?? ''
    case 'candidate.email': return ctx.email ?? ''
    case 'candidate.zone': return ctx.zone ?? ''
    case 'candidate.stage': return stageName
    case 'candidate.age': return p?.age ? p.age + ' ans' : ''
    case 'candidate.dispo': return p?.dispo ?? ''
    case 'candidate.parcours': return p?.parcours ?? ''
    case 'candidate.expBoul': return p?.expBoul ?? ''
    case 'candidate.apport': return eur(p?.apport)
    case 'candidate.needBank': return p?.needBank ?? ''
    case 'candidate.needSubord': return p?.needSubord ?? ''
    case 'candidate.motivation': return p?.motivation ?? ''
    case 'system.today': return todayFR()
    case 'system.user': return user
    default: return null
  }
}

/** Résout toutes les variables auto d'un modèle ; le manuel reste vide. */
export function resolveDocValues(vars: DocVar[], ctx: MergeCtx, stageName: string, user: string): Record<string, string> {
  const out: Record<string, string> = {}
  for (const v of vars) { const a = autoValue(v.source, ctx, stageName, user); out[v.key] = a ?? '' }
  return out
}

export function missingRequired(vars: DocVar[], values: Record<string, string>): string[] {
  return vars.filter((v) => v.required && !(values[v.key] ?? '').trim()).map((v) => v.label || v.key)
}
