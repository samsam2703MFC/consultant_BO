/* Contours des codes postaux belges — ceux du back-office marque (codes_postaux.geojson,
 * polygones de Voronoï autour de chaque code), chargés à la demande et gardés en mémoire.
 * Lus par l'édition de la zone de chalandise (ZoneChalandise) et par la Carte des
 * emplacements (VueCarte). */

/** Territoire concédé (annexe 1 du DIP, contrat) écrit depuis une zone de chalandise. */
export function texteTerritoire(cps: string[], commune: (cp: string) => string | undefined, lang: 'fr' | 'nl' = 'fr'): string {
  if (!cps.length) return ''
  const l = [...cps].sort().map((cp) => { const c = commune(cp); return c ? `${cp} (${c})` : cp })
  // NL : la version néerlandaise du DIP (texte fixe, relu ; pas de tiret long)
  if (lang === 'nl') return `Het toegekende grondgebied omvat de volgende postcodes: ${l.join(', ')}, hetzij ${l.length} ${l.length > 1 ? 'postcodes' : 'postcode'}.`
  return `Le territoire concédé couvre les codes postaux suivants : ${l.join(', ')} — soit ${l.length} ${l.length > 1 ? 'codes postaux' : 'code postal'}.`
}

export type Contour = { cp: string; feature: GeoJSON.Feature; lat: number; lng: number }
let contours: Contour[] | null = null
let attente: Promise<Contour[]> | null = null

/** Centre de gravité d'un polygone (anneau extérieur ; pour un multipolygone, le plus grand). */
function centre(g: GeoJSON.Geometry): [number, number] {
  const anneaux: number[][][] = g.type === 'Polygon' ? [g.coordinates[0]] : g.type === 'MultiPolygon' ? g.coordinates.map((p) => p[0]) : []
  let A = 0, X = 0, Y = 0
  for (const r of anneaux) for (let i = 0; i < r.length - 1; i++) {
    const [x0, y0] = r[i], [x1, y1] = r[i + 1], c = x0 * y1 - x1 * y0
    A += c; X += (x0 + x1) * c; Y += (y0 + y1) * c
  }
  if (!A) { const r = anneaux[0] ?? [[0, 0]]; return [r.reduce((s, p) => s + p[1], 0) / r.length, r.reduce((s, p) => s + p[0], 0) / r.length] }
  return [Y / (3 * A), X / (3 * A)]
}

/** Contours déjà chargés (null avant le premier chargement). */
export const contoursCharges = () => contours

export function chargerContours(): Promise<Contour[]> {
  if (contours) return Promise.resolve(contours)
  if (!attente) {
    attente = fetch(new URL('geo/codes_postaux.geojson', document.baseURI).href)
      .then((r) => (r.ok ? r.json() : Promise.reject(new Error('HTTP ' + r.status))))
      .then((gj: GeoJSON.FeatureCollection) => {
        contours = gj.features.map((f) => { const [lat, lng] = centre(f.geometry); return { cp: String((f.properties as { postcode?: string })?.postcode ?? ''), feature: f, lat, lng } }).filter((c) => /^\d{4}$/.test(c.cp))
        return contours
      })
      .catch((e) => { attente = null; throw e })
  }
  return attente
}

/** Bord extérieur d'un ensemble de codes : les côtés qu'aucun autre code de l'ensemble ne
 * partage (les polygones voisins ont leurs sommets en commun). Segments [lat, lng]. */
export function bordZone(liste: Contour[]): [number, number][][] {
  const cle = (p: number[]) => `${p[0].toFixed(6)},${p[1].toFixed(6)}`
  const cotes = new Map<string, { n: number; a: number[]; b: number[] }>()
  for (const c of liste) {
    const g = c.feature.geometry
    const polys = g.type === 'Polygon' ? [g.coordinates] : g.type === 'MultiPolygon' ? g.coordinates : []
    for (const p of polys) for (const r of p) for (let i = 0; i < r.length - 1; i++) {
      const ka = cle(r[i]), kb = cle(r[i + 1])
      const k = ka < kb ? ka + '|' + kb : kb + '|' + ka
      const x = cotes.get(k)
      if (x) x.n++
      else cotes.set(k, { n: 1, a: r[i], b: r[i + 1] })
    }
  }
  return [...cotes.values()].filter((x) => x.n === 1).map((x) => [[x.a[1], x.a[0]], [x.b[1], x.b[0]]])
}

/** Contour extérieur d'un ensemble de codes, en UN anneau [lat, lng] (le plus grand si la zone
 * est en plusieurs morceaux) : les côtés du bord (`bordZone`) mis bout à bout. Sert à faire
 * étudier la zone de chalandise par le Scouting (`evaluateZone`, un polygone). */
export function contourZone(liste: Contour[]): [number, number][] {
  const segs = bordZone(liste)
  if (!segs.length) return []
  const k = (p: [number, number]) => `${p[0].toFixed(6)},${p[1].toFixed(6)}`
  const parPoint = new Map<string, number[]>()
  segs.forEach((s, i) => { for (const p of s) { const c = k(p); const l = parPoint.get(c); if (l) l.push(i); else parPoint.set(c, [i]) } })
  const pris = new Array(segs.length).fill(false)
  const anneaux: [number, number][][] = []
  for (let d = 0; d < segs.length; d++) {
    if (pris[d]) continue
    pris[d] = true
    const ring: [number, number][] = [segs[d][0], segs[d][1]]
    let bout = segs[d][1]
    for (let garde = 0; garde < segs.length; garde++) {
      const suivant = (parPoint.get(k(bout)) ?? []).find((i) => !pris[i])
      if (suivant === undefined) break
      pris[suivant] = true
      const s = segs[suivant]
      bout = k(s[0]) === k(bout) ? s[1] : s[0]
      if (k(bout) === k(ring[0])) break
      ring.push(bout)
    }
    if (ring.length >= 3) anneaux.push(ring)
  }
  const aire = (r: [number, number][]) => Math.abs(r.reduce((s, p, i) => { const q = r[(i + 1) % r.length]; return s + p[1] * q[0] - q[1] * p[0] }, 0)) / 2
  return anneaux.sort((a, b) => aire(b) - aire(a))[0] ?? []
}
