/* Habitants par code postal (client, 1er nov. 2026 : « dans Réseau, le nombre de personnes qui
 * habitent dans les codes postaux, pour un taux de pénétration par zone »).
 * Source : la grille de 1 km² du recensement 2021 (StatBel, diffusion Eurostat/GISCO) déjà servie
 * pour l'Étude de faisabilité (`public/geo/population_grid_2021.json`) ; chaque maille est rangée
 * dans le code postal dont le contour contient son centre (`contoursCp.ts`, polygones de Voronoï
 * du back-office marque). C'est une ESTIMATION : contours approchés, maille de 1 km². */
import { chargerContours, type Contour } from './contoursCp'

type Grille = { cellules: [number, number, number, string][] }
let parCp: Map<string, number> | null = null
let attente: Promise<Map<string, number>> | null = null

function dedans(anneau: number[][], x: number, y: number): boolean {
  let c = false
  for (let i = 0, j = anneau.length - 1; i < anneau.length; j = i++) {
    const [xi, yi] = anneau[i], [xj, yj] = anneau[j]
    if ((yi > y) !== (yj > y) && x < ((xj - xi) * (y - yi)) / (yj - yi) + xi) c = !c
  }
  return c
}
function contient(g: GeoJSON.Geometry, x: number, y: number): boolean {
  const polys = g.type === 'Polygon' ? [g.coordinates] : g.type === 'MultiPolygon' ? g.coordinates : []
  return polys.some((p) => dedans(p[0], x, y) && !p.slice(1).some((trou) => dedans(trou, x, y)))
}

function calculer(contours: Contour[], grille: Grille): Map<string, number> {
  // boîtes des contours, rangées par case de 0,1° pour ne tester que les voisins
  const cases = new Map<string, { c: Contour; b: [number, number, number, number] }[]>()
  for (const c of contours) {
    const g = c.feature.geometry
    const pts = (g.type === 'Polygon' ? g.coordinates.flat() : g.type === 'MultiPolygon' ? g.coordinates.flat(2) : []) as number[][]
    if (!pts.length) continue
    let w = 180, e = -180, s = 90, n = -90
    for (const [x, y] of pts) { if (x < w) w = x; if (x > e) e = x; if (y < s) s = y; if (y > n) n = y }
    const it = { c, b: [w, s, e, n] as [number, number, number, number] }
    for (let i = Math.floor(w * 10); i <= Math.floor(e * 10); i++) for (let j = Math.floor(s * 10); j <= Math.floor(n * 10); j++) {
      const k = i + ':' + j
      const l = cases.get(k); if (l) l.push(it); else cases.set(k, [it])
    }
  }
  const out = new Map<string, number>()
  for (const [lat, lng, pop] of grille.cellules) {
    if (!(pop > 0)) continue
    const l = cases.get(Math.floor(lng * 10) + ':' + Math.floor(lat * 10))
    const hit = l?.find(({ c, b }) => lng >= b[0] && lng <= b[2] && lat >= b[1] && lat <= b[3] && contient(c.feature.geometry, lng, lat))
    if (hit) out.set(hit.c.cp, (out.get(hit.c.cp) ?? 0) + pop)
  }
  return out
}

/** Habitants estimés de chaque code postal (chargé une fois, gardé en mémoire). */
export function chargerPopulationCp(): Promise<Map<string, number>> {
  if (parCp) return Promise.resolve(parCp)
  if (!attente) {
    attente = Promise.all([
      chargerContours(),
      fetch(new URL('geo/population_grid_2021.json', document.baseURI).href).then((r) => (r.ok ? r.json() as Promise<Grille> : Promise.reject(new Error('HTTP ' + r.status)))),
    ]).then(([c, g]) => (parCp = calculer(c, g))).catch((e) => { attente = null; throw e })
  }
  return attente
}

/** Habitants d'un ensemble de codes postaux (null si la grille n'est pas lue). */
export function habitants(pop: Map<string, number> | null, cps: string[]): number | null {
  if (!pop || !cps.length) return null
  return Math.round(cps.reduce((s, cp) => s + (pop.get(cp) ?? 0), 0))
}
