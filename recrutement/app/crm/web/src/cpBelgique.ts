/**
 * Code postal belge → localité, commune et province (demande client, oct.
 * 2026 : « en plus du code postal, la localité et la province »).
 *
 * Source : la liste officielle de bpost, mise en table par
 * `tools/cp-belgique.py` (cpBelgique.data.ts, ~46 Ko) — chargée À LA DEMANDE
 * par le premier écran qui en a besoin, jamais dans le paquet de départ.
 *
 * La province se DÉDUIT du code postal, elle ne se saisit pas. La localité se
 * choisit parmi celles du code postal (1480 = Tubize, Clabecq, Oisquercq,
 * Saintes) ; tant qu'aucune n'est choisie, on affiche celle que le code
 * désigne seul — la commune quand il en couvre plusieurs.
 */
import { useEffect, useState } from 'react'

/** Le nom d'une province (table bpost, en français) dans la langue d'un document. */
const PROVINCES_NL: Record<string, string> = { 'Bruxelles-Capitale': 'Brussel-Hoofdstad', 'Brabant wallon': 'Waals-Brabant', 'Brabant flamand': 'Vlaams-Brabant',
  Anvers: 'Antwerpen', Limbourg: 'Limburg', 'Flandre-Orientale': 'Oost-Vlaanderen', 'Flandre-Occidentale': 'West-Vlaanderen', Hainaut: 'Henegouwen',
  Liège: 'Luik', Namur: 'Namen', Luxembourg: 'Luxemburg' }
export const provinceDans = (p: string, lang: string): string => (lang === 'nl' ? PROVINCES_NL[p] ?? p : p)

export type InfoCp = { cp: string; province: string; commune: string; localites: string[] }
export type TableCp = Map<string, InfoCp>

let table: TableCp | null = null
let attente: Promise<TableCp> | null = null

export function chargerCp(): Promise<TableCp> {
  if (table) return Promise.resolve(table)
  if (!attente) {
    attente = import('./cpBelgique.data').then(({ CP_BE, PROVINCES_BE }) => {
      const t: TableCp = new Map()
      for (const e of CP_BE.split(';')) {
        const [cp, p, commune, locs] = e.split('|')
        t.set(cp, { cp, province: PROVINCES_BE[Number(p)] ?? '', commune, localites: locs ? locs.split(',') : [commune] })
      }
      table = t
      return t
    }).catch(() => {
      // Réseau coupé pendant le chargement du morceau : on réessaiera au
      // prochain écran, sans rien afficher de faux en attendant.
      attente = null
      return new Map() as TableCp
    })
  }
  return attente
}

/** La table, une fois chargée (null pendant le chargement — l'écran se redessine à son arrivée). */
export function useTableCp(): TableCp | null {
  const [t, setT] = useState<TableCp | null>(table)
  useEffect(() => {
    if (t && t.size) return
    let vivant = true
    void chargerCp().then((x) => { if (vivant && x.size) setT(x) })
    return () => { vivant = false }
  }, [t])
  return t
}

/** « 1480 », « B-1480 », « 1480 Tubize » → « 1480 » ; un code étranger (« 59000 ») → ''. */
export const cpBelge = (cp: string | null | undefined) => {
  const m = /^\s*(?:B\s*-?\s*)?(\d{4})(?!\d)/i.exec(cp || '')
  return m ? m[1] : ''
}

export const infoCp = (t: TableCp | null, cp: string | null | undefined): InfoCp | null => {
  const c = cpBelge(cp)
  return t && c ? t.get(c) ?? null : null
}

/** La localité que le code postal désigne seul : l'unique, sinon la commune. */
export const localiteDuCode = (i: InfoCp) => (i.localites.length === 1 ? i.localites[0] : i.commune)

const plat = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim()

/** Une saisie (« tubize », « LOUVAIN LA NEUVE ») → sa graphie dans la liste du code postal, sinon null. */
export function localiteDuCp(i: InfoCp, saisie: string | null | undefined): string | null {
  const n = plat(saisie || '')
  if (!n) return null
  return i.localites.find((l) => plat(l) === n) ?? (plat(i.commune) === n ? i.commune : null)
}

/**
 * Ce que l'on écrit sur la fiche : la localité choisie (dans la graphie de
 * bpost quand elle est dans la liste du code), sinon celle du code seul.
 * Code inconnu ou étranger : la saisie telle quelle.
 */
export function localiteAEnregistrer(t: TableCp | null, cp: string, saisie: string): string {
  const i = infoCp(t, cp)
  const s = (saisie || '').trim()
  if (!i) return s
  return s ? localiteDuCp(i, s) ?? s : localiteDuCode(i)
}

/** Province d'une localité seule (pas de code postal) — si elle n'en désigne qu'une. */
function provinceDeLocalite(t: TableCp, localite: string): string {
  const n = plat(localite)
  if (!n) return ''
  const vues = new Set<string>()
  for (const i of t.values()) if (plat(i.commune) === n || i.localites.some((l) => plat(l) === n)) vues.add(i.province)
  return vues.size === 1 ? [...vues][0] : ''
}

/**
 * L'adresse lisible d'une fiche : localité (choisie, sinon déduite du code),
 * commune quand la localité n'en est qu'une partie, province.
 */
export function lieuDeVie(t: TableCp | null, cp: string | null | undefined, localite: string | null | undefined): { cp: string; localite: string; commune: string; province: string } {
  const c = (cp || '').trim()
  const l = (localite || '').trim()
  const i = infoCp(t, c)
  if (!i) return { cp: c, localite: l, commune: '', province: t && l ? provinceDeLocalite(t, l) : '' }
  const loc = l ? localiteDuCp(i, l) ?? l : localiteDuCode(i)
  return { cp: c, localite: loc, commune: loc !== i.commune && i.localites.includes(loc) ? i.commune : '', province: i.province }
}

/** « 1480 Tubize · Brabant wallon » (vide quand il n'y a rien). */
export function lieuDeVieTexte(t: TableCp | null, cp: string | null | undefined, localite: string | null | undefined): string {
  const v = lieuDeVie(t, cp, localite)
  return [[v.cp, v.localite].filter(Boolean).join(' '), v.province].filter(Boolean).join(' · ')
}
