import { bordZone, type Contour } from './contoursCp'
import { provinceDans, type TableCp } from './cpBelgique'
import type { ZoneCp } from './api'

/* La carte du territoire concédé, dans l'annexe 1 du DIP (client, 31 oct. 2026 : « pour
 * l'annexe, mets la carte de l'emplacement avec les codes postaux et la map »).
 *
 * Dessinée en SVG à partir des MÊMES contours de codes postaux que l'outil de zone
 * (`public/geo/codes_postaux.geojson`) : un document généré ne dépend d'aucun serveur de
 * tuiles, reste net à l'impression et se lit hors ligne. La zone en bordeaux (bord
 * extérieur plein = exclusif, pointillés = non exclusif), les codes voisins en gris,
 * l'emplacement, une échelle ; puis la liste des codes (commune, localités, province).
 * Remplace `<div data-carte="zone"></div>` du modèle à la génération. */

const RUBIS = '#8D1D2C'
const esc = (s: string) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;')

export const MARQUE_CARTE = /<div data-carte="zone"><\/div>/g

/** Rayon du cadre d'une carte sans zone (l'emplacement et ses environs), en km. */
const RAYON_LIEU_KM = 9

export function carteZoneHtml(o: {
  cps: ZoneCp[]
  /** null = inconnu (codes lus dans le texte du territoire) : bord plein, rien n'est dit. */
  exclusif: boolean | null
  lieu: string
  centre: [number, number] | null
  contours: Contour[]
  table: TableCp | null
  /** langue du document (textes fixes de la carte) */
  lang?: 'fr' | 'nl'
}): string {
  const nl = o.lang === 'nl'
  const L = (fr: string, n: string) => (nl ? n : fr)
  const parCp = new Map(o.contours.map((c) => [c.cp, c]))
  const zone = o.cps.map((z) => parCp.get(z.cp)).filter((c): c is Contour => !!c)
  // Sans zone (pas encore tracée) : la carte de l'emplacement et des codes postaux voisins.
  if (!zone.length && !o.centre) return ''

  // Cadre : les polygones de la zone (et l'emplacement), 30 % de marge, proportions tenues ;
  // sans zone, l'emplacement au centre et RAYON_LIEU_KM autour.
  let minLat = 90, maxLat = -90, minLng = 180, maxLng = -180
  const etendre = (lat: number, lng: number) => { minLat = Math.min(minLat, lat); maxLat = Math.max(maxLat, lat); minLng = Math.min(minLng, lng); maxLng = Math.max(maxLng, lng) }
  const anneaux = (c: Contour): number[][][] => {
    const g = c.feature.geometry
    return g.type === 'Polygon' ? g.coordinates : g.type === 'MultiPolygon' ? g.coordinates.flat() : []
  }
  for (const c of zone) for (const r of anneaux(c)) for (const p of r) etendre(p[1], p[0])
  if (o.centre) etendre(o.centre[0], o.centre[1])
  if (!zone.length && o.centre) {
    const dl = RAYON_LIEU_KM / 111.32, dg = dl / Math.cos((o.centre[0] * Math.PI) / 180)
    etendre(o.centre[0] - dl, o.centre[1] - dg); etendre(o.centre[0] + dl, o.centre[1] + dg)
  }
  const lat0 = (minLat + maxLat) / 2
  const kx = Math.cos((lat0 * Math.PI) / 180)
  const marge = zone.length ? 1.3 : 1
  let dLat = (maxLat - minLat) * marge || 0.05, dLng = (maxLng - minLng) * marge || 0.05
  const cLat = (minLat + maxLat) / 2, cLng = (minLng + maxLng) / 2
  // Hauteur / largeur entre 0,55 et 0,85 (une demi-page A4).
  const ratio = dLat / (dLng * kx)
  if (ratio > 0.85) dLng = dLat / (0.85 * kx)
  if (ratio < 0.55) dLat = 0.55 * dLng * kx
  const W = 1000
  const s = W / (dLng * kx)
  const H = Math.round(dLat * s)
  const x0 = cLng - dLng / 2, y0 = cLat + dLat / 2
  const X = (lng: number) => ((lng - x0) * kx * s).toFixed(1)
  const Y = (lat: number) => ((y0 - lat) * s).toFixed(1)
  const chemin = (c: Contour) => anneaux(c).map((r) => 'M' + r.map((p) => `${X(p[0])},${Y(p[1])}`).join('L') + 'Z').join('')
  const dedans = (lat: number, lng: number, m = 0) => lat <= y0 + m && lat >= y0 - dLat - m && lng >= x0 - m && lng <= x0 + dLng + m

  const dansZone = new Set(zone.map((c) => c.cp))
  const voisins = o.contours.filter((c) => !dansZone.has(c.cp) && dedans(c.lat, c.lng, 0.08))
  const bord = bordZone(zone).map(([a, b]) => `M${X(a[1])},${Y(a[0])}L${X(b[1])},${Y(b[0])}`).join('')

  // Échelle : 1, 2, 5, 10 ou 20 km, la plus longue sous 22 % de la largeur.
  const pxKm = s / 111.32
  const km = [20, 10, 5, 2, 1].find((k) => k * pxKm <= W * 0.22) ?? 1
  const lg = km * pxKm

  // Le halo blanc est un texte À PART dessous (pas de paint-order : les moteurs PDF anciens
  // l'ignorent et le trait blanc recouvrirait les lettres).
  const t = (x: string, y: string, txt: string, taille: number, couleur: string, gras = false, ancre = 'middle') => {
    const a = `x="${x}" y="${y}" text-anchor="${ancre}" dominant-baseline="central" font-size="${taille}" font-weight="${gras ? 600 : 400}" style="font-family:Arial,Helvetica,sans-serif"`
    return `<text ${a} fill="#fff" stroke="#fff" stroke-width="${gras ? 4 : 3}" stroke-linejoin="round">${esc(txt)}</text><text ${a} fill="${couleur}">${esc(txt)}</text>`
  }

  const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${W} ${H}" width="100%" style="display:block;max-height:150mm;background:#FBFBFD;border:.3mm solid rgba(35,34,32,.24)" role="img" aria-label="${zone.length ? L('Carte du territoire concédé', 'Kaart van het toegekende grondgebied') : L('Carte de l’emplacement', 'Kaart van de vestigingsplaats')}">`
    + `<clipPath id="cadre-zone"><rect width="${W}" height="${H}"/></clipPath><g clip-path="url(#cadre-zone)">`
    + voisins.map((c) => `<path d="${chemin(c)}" fill="#F2F2F7" stroke="#C7C7CC" stroke-width="1"/>`).join('')
    + zone.map((c) => `<path d="${chemin(c)}" fill="${RUBIS}" fill-opacity=".16" stroke="${RUBIS}" stroke-opacity=".55" stroke-width="1"/>`).join('')
    + (bord ? `<path d="${bord}" fill="none" stroke="${RUBIS}" stroke-width="3.5" stroke-linecap="round"${o.exclusif === false ? ' stroke-dasharray="10 7"' : ''}/>` : '')
    + voisins.filter((c) => dedans(c.lat, c.lng)).map((c) => t(X(c.lng), Y(c.lat), c.cp, 12, '#8E8E93')).join('')
    + zone.map((c) => t(X(c.lng), Y(c.lat), c.cp, 17, '#6E1622', true)).join('')
    + (o.centre
      ? `<circle cx="${X(o.centre[1])}" cy="${Y(o.centre[0])}" r="9" fill="${RUBIS}" stroke="#fff" stroke-width="3"/>`
        + t((+X(o.centre[1]) + 16).toFixed(1), Y(o.centre[0]), o.lieu, 17, '#1D1D1F', true, 'start')
      : '')
    + `</g>`
    + `<g transform="translate(24,${H - 30})"><rect x="-8" y="-20" width="${(lg + 70).toFixed(0)}" height="36" fill="#fff" opacity=".85"/>`
    + `<path d="M0,0H${lg.toFixed(1)}M0,-6V6M${lg.toFixed(1)},-6V6" stroke="#1D1D1F" stroke-width="2.5"/>`
    + `<text x="${(lg + 10).toFixed(1)}" y="5" font-size="15" fill="#1D1D1F" style="font-family:Arial,Helvetica,sans-serif">${km} km</text></g>`
    + `<g transform="translate(${W - 34},40)"><path d="M0,-22L9,6L0,0L-9,6Z" fill="#1D1D1F"/><text x="0" y="24" text-anchor="middle" font-size="15" font-weight="600" fill="#1D1D1F" style="font-family:Arial,Helvetica,sans-serif">N</text></g>`
    + `</svg>`

  if (!zone.length) {
    // L'emplacement seul : sa zone de chalandise n'est pas encore tracée.
    return `<h4>${L('Carte de l’emplacement', 'Kaart van de vestigingsplaats')}</h4>`
      + `<figure style="margin:0 0 4mm;break-inside:avoid">${svg}`
      + `<figcaption style="font-size:9pt;color:#5A5A5F;margin-top:1.5mm;text-align:left">`
      + `<span style="display:inline-block;width:3mm;height:3mm;border-radius:50%;background:${RUBIS};vertical-align:middle;margin-right:1.5mm"></span>${esc(o.lieu || L('Emplacement', 'Vestigingsplaats'))}`
      + `<span style="display:inline-block;width:9mm;height:3mm;background:#F2F2F7;border:.3mm solid #C7C7CC;vertical-align:middle;margin:0 1.5mm 0 5mm"></span>${L('Codes postaux des environs', 'Postcodes in de omgeving')} (${RAYON_LIEU_KM} km)`
      + `</figcaption></figure>`
  }
  const lignes = [...o.cps].sort((a, b) => a.cp.localeCompare(b.cp)).filter((z) => parCp.has(z.cp)).map((z) => {
    const i = o.table?.get(z.cp)
    return `<tr><td style="width:24mm">${esc(z.cp)}</td><td>${esc(i?.commune ?? '')}</td><td>${esc((i?.localites ?? []).filter((l) => l !== i?.commune).join(', '))}</td><td style="width:34mm">${esc(provinceDans(i?.province ?? '', nl ? 'nl' : 'fr'))}</td></tr>`
  }).join('')
  const n = zone.length
  return `<h4>${L('Carte du territoire concédé', 'Kaart van het toegekende grondgebied')}</h4>`
    + `<figure style="margin:0 0 4mm;break-inside:avoid">${svg}`
    + `<figcaption style="font-size:9pt;color:#5A5A5F;margin-top:1.5mm;text-align:left">`
    + `<span style="display:inline-block;width:9mm;height:3mm;background:rgba(141,29,44,.16);border:.5mm ${o.exclusif === false ? 'dashed' : 'solid'} ${RUBIS};vertical-align:middle;margin-right:1.5mm"></span>${L('Territoire concédé', 'Toegekend grondgebied')}${o.exclusif === true ? L(' (exclusif)', ' (exclusief)') : o.exclusif === false ? L(' (non exclusif)', ' (niet-exclusief)') : ''}${L(' : ', ': ')}${n} ${nl ? (n > 1 ? 'postcodes' : 'postcode') : `code${n > 1 ? 's' : ''} postal${n > 1 ? 'aux' : ''}`}`
    + `<span style="display:inline-block;width:9mm;height:3mm;background:#F2F2F7;border:.3mm solid #C7C7CC;vertical-align:middle;margin:0 1.5mm 0 5mm"></span>${L('Codes postaux voisins', 'Aangrenzende postcodes')}`
    + (o.centre ? `<span style="display:inline-block;width:3mm;height:3mm;border-radius:50%;background:${RUBIS};vertical-align:middle;margin:0 1.5mm 0 5mm"></span>${esc(o.lieu)}` : '')
    + `</figcaption></figure>`
    + `<p class="dip-intro">${L('Codes postaux du territoire :', 'Postcodes van het grondgebied:')}</p>`
    + `<table><thead><tr><td><strong>${L('Code postal', 'Postcode')}</strong></td><td><strong>${L('Commune', 'Gemeente')}</strong></td><td><strong>${L('Localités', 'Deelgemeenten')}</strong></td><td><strong>${L('Province', 'Provincie')}</strong></td></tr></thead>${lignes}</table>`
}

/** Les codes postaux belges cités dans un texte (« 1480 (Tubize), 1490… ») et connus des contours. */
export function codesDuTexte(txt: string, contours: Contour[]): ZoneCp[] {
  const connus = new Set(contours.map((c) => c.cp))
  const vus = new Set<string>()
  for (const m of (txt || '').matchAll(/(?<![\d.,])([1-9]\d{3})(?![\d.,]\d)/g)) if (connus.has(m[1])) vus.add(m[1])
  return [...vus].map((cp) => ({ cp, origine: 'manuel' as ZoneCp['origine'] }))
}

/** Le centre d'un code postal (contour), pour situer un emplacement sans coordonnées. */
export function centreDuCp(cp: string | undefined, contours: Contour[]): [number, number] | null {
  const c = cp ? contours.find((x) => x.cp === cp.trim()) : undefined
  return c ? [c.lat, c.lng] : null
}
