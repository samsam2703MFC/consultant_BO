/**
 * Province › arrondissement › commune d'un lieu belge — UNE règle, lue par Localisations › Par province,
 * Biens proposés › Annonces trouvées et la newsletter des Emplacements.
 * Commune et province = la table bpost (cpBelgique.ts, code postal, sinon nom de commune ou de localité) ;
 * arrondissement = code INS de la commune (arrondissements.data.ts, chargé à la demande : ~10 Ko).
 */
import { useEffect, useMemo, useState } from 'react'
import { useTableCp, type InfoCp, type TableCp } from './cpBelgique'

export const SANS_LIEU = 'Sans localisation'
export const normLieu = (t: string) => t.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim()

let arrCache: Map<string, string> | null = null
/** Commune → nom de l'arrondissement. */
export function useArrondissements(): Map<string, string> | null {
  const [m, setM] = useState(arrCache)
  useEffect(() => {
    if (arrCache) return
    void import('./arrondissements.data').then((d) => {
      const x = new Map<string, string>()
      for (const e of d.ARR_COMMUNES.split(';')) { const [c, n] = e.split('|'); if (c) x.set(c, d.ARRONDISSEMENTS_BE[Number(n)] ?? '') }
      arrCache = x; setM(x)
    })
  }, [])
  return m
}

export type GeoBe = {
  table: TableCp
  arrs: Map<string, string>
  /** Le code postal (4 chiffres) d'abord, sinon le nom (« Wavre — Rue… » → Wavre ; commune ou localité). */
  infoDe: (cp: string | null | undefined, nom: string | null | undefined) => InfoCp | null
  arrDe: (commune: string) => string
  /** Les codes postaux d'une commune. */
  cpsDe: (commune: string) => string[]
  /** Toutes les provinces de la table, dans l'ordre alphabétique. */
  provinces: string[]
}

/** null tant que la table bpost ou les arrondissements se chargent. */
export function useGeoBe(): GeoBe | null {
  const table = useTableCp()
  const arrs = useArrondissements()
  return useMemo(() => {
    if (!table || !arrs) return null
    const parNom = new Map<string, InfoCp>()
    const cps = new Map<string, string[]>()
    const provs = new Set<string>()
    for (const i of table.values()) {
      if (!parNom.has(normLieu(i.commune))) parNom.set(normLieu(i.commune), i)
      for (const l of i.localites) if (!parNom.has(normLieu(l))) parNom.set(normLieu(l), i)
      const a = cps.get(i.commune) ?? []; a.push(i.cp); cps.set(i.commune, a)
      if (i.province) provs.add(i.province)
    }
    const infoDe = (cp: string | null | undefined, nom: string | null | undefined): InfoCp | null => {
      const c = (cp ?? '').trim()
      if (/^\d{4}$/.test(c) && table.get(c)) return table.get(c)!
      const n = normLieu((nom ?? '').split(/\s+[—–-]\s+|,/)[0] ?? '')
      return n ? parNom.get(n) ?? null : null
    }
    return {
      table, arrs, infoDe,
      arrDe: (com: string) => arrs.get(com) || 'Arrondissement inconnu',
      cpsDe: (com: string) => cps.get(com) ?? [],
      provinces: [...provs].sort((a, b) => a.localeCompare(b, 'fr')),
    }
  }, [table, arrs])
}

/**
 * La commune d'un candidat (la règle de Localisations › Par province) : l'emplacement qu'il vise (s'il n'est pas une
 * zone), sinon son propre code postal / sa localité, sinon le lieu saisi quand il ne vise aucun emplacement.
 */
export function lieuCandidat(
  geo: GeoBe,
  c: { postalCode?: string; localite?: string; zone?: string },
  o: { nature?: string; postalCode?: string | null; city?: string | null } | null,
): InfoCp | null {
  let i = o && o.nature !== 'zone' ? geo.infoDe(o.postalCode, o.city) : null
  if (!i) i = geo.infoDe(c.postalCode, c.localite)
  if (!i && !o) i = geo.infoDe(null, c.zone)
  return i
}
