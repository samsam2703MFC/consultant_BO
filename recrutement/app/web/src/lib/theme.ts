import { getLang, locale } from './i18n'

// Brand tokens — ported verbatim from the prototype's renderVals().
export const RUBY = '#8D1D2C'
export const ABR = '#F2C9A0'
export const INK = '#232220'
export const MUT = '#8A847C'
export const FNT = '#B8B2A8'
export const HAIR = 'rgba(35,34,32,.14)'
export const PLUM = '#78554B'
export const PAPER = '#FCFBF8'

export const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

/** k€ integer → "45 000 €" — séparateurs de milliers de la langue du candidat. */
export const fmt = (k: number) =>
  Math.round(k * 1000).toLocaleString(locale(getLang())) + ' €'
