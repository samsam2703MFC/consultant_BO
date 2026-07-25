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

/** Mise en page par défaut des documents (papier à en-tête). `{{contenu}}` = où le texte du modèle s'insère. */
export const DEFAULT_DOC_LAYOUT = `<!doctype html><meta charset="utf-8">
<style>
  @page { size: A4; margin: 22mm 18mm; }
  body { font-family: Georgia, 'Times New Roman', serif; color: #232220; font-size: 12.5pt; line-height: 1.6; margin: 0; }
  .lb-head { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2px solid #8D1D2C; padding-bottom: 10px; margin-bottom: 26px; }
  .lb-head .brand { font-size: 16pt; font-weight: bold; letter-spacing: .02em; color: #8D1D2C; }
  .lb-head .tag { font-size: 9pt; color: #8A847C; text-transform: uppercase; letter-spacing: .12em; }
  h1 { font-size: 18pt; } h2 { font-size: 14pt; } h3 { font-size: 12.5pt; }
  p { margin: 0 0 10px; } table { width: 100%; border-collapse: collapse; }
  .lb-foot { margin-top: 40px; border-top: 1px solid #d9d4cc; padding-top: 10px; font-size: 8.5pt; color: #8A847C; text-align: center; }
</style>
<div class="lb-head"><span class="brand">L'Atelier By</span><span class="tag">Recrutement franchise</span></div>
{{contenu}}
<div class="lb-foot">L'Atelier By — Recrutement franchise · document généré par le CRM</div>`

/** Injecte le contenu (déjà fusionné) dans la mise en page ; supporte {{contenu}} et {contenu}. */
export const applyLayout = (layout: string | null | undefined, content: string): string => {
  const l = (layout ?? '').trim() || DEFAULT_DOC_LAYOUT
  return /\{\{?\s*contenu\s*\}?\}/.test(l) ? l.replace(/\{\{?\s*contenu\s*\}?\}/, content) : (l + '\n' + content)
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
