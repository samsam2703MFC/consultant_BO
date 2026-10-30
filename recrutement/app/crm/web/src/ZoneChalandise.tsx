import { useEffect, useMemo, useRef, useState } from 'react'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { useTableCp } from './cpBelgique'
import type { ZoneCp, ZoneLieu, ZoneOrigine } from './api'

/* Zone de chalandise d'un emplacement (client, oct. 2026 : « récupérer du back-office
 * marque la possibilité de générer une zone de chalandise sur carte, avec des formes
 * géométriques sur les codes postaux, dans l'édition de chaque localisation » —
 * maquette validée). Les contours des codes postaux sont ceux du back-office marque
 * (codes_postaux.geojson, polygones de Voronoï autour de chaque code) ; communes et
 * provinces : la table bpost du CRM (cpBelgique). Un code n'appartient qu'à UNE zone. */

const ACCENT = '#8D1D2C'
const VIOLET = '#4B3C8C'
const FONT = "'Inter',-apple-system,system-ui,sans-serif"
const RAYONS = [5, 8, 10, 15]

type Contour = { cp: string; feature: GeoJSON.Feature; lat: number; lng: number }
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
function chargerContours(): Promise<Contour[]> {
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

export const km = (a: [number, number], b: [number, number]) => {
  const r = Math.PI / 180, h = Math.sin((b[0] - a[0]) * r / 2) ** 2 + Math.cos(a[0] * r) * Math.cos(b[0] * r) * Math.sin((b[1] - a[1]) * r / 2) ** 2
  return 2 * 6371 * Math.asin(Math.sqrt(h))
}
const dedans = (pt: [number, number], poly: [number, number][]) => {
  let c = false
  for (let i = 0, j = poly.length - 1; i < poly.length; j = i++) {
    const [yi, xi] = poly[i], [yj, xj] = poly[j]
    if ((yi > pt[0]) !== (yj > pt[0]) && pt[1] < (xj - xi) * (pt[0] - yi) / (yj - yi) + xi) c = !c
  }
  return c
}
const sansAccent = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()

const ORIGINES: Record<ZoneOrigine, { txt: string; bg: string; fg: string }> = {
  cercle: { txt: '◯ Cercle', bg: '#F6E7E9', fg: ACCENT },
  forme: { txt: '⬠ Forme', bg: '#EFEAF8', fg: VIOLET },
  commune: { txt: '🏘 Commune', bg: '#E8F0FB', fg: '#2F5597' },
  province: { txt: '🗺 Province', bg: '#E8F0FB', fg: '#2F5597' },
  manuel: { txt: '✎ Ajouté', bg: '#F2F2F7', fg: '#5A5A5F' },
}

const btn = (on = false): React.CSSProperties => ({
  border: '1px solid transparent', background: on ? ACCENT : '#F2F2F7', color: on ? '#fff' : '#1D1D1F', borderRadius: 6,
  padding: '7px 12px', fontSize: '12.5px', fontWeight: 600, fontFamily: FONT, cursor: 'pointer', whiteSpace: 'nowrap',
})
const primaire: React.CSSProperties = { ...btn(true) }
const badge = (bg: string, fg: string, w: number): React.CSSProperties => ({ display: 'block', width: w, flex: '0 0 auto', textAlign: 'center', borderRadius: 5, padding: '3px 0', fontSize: '11px', fontWeight: 600, background: bg, color: fg, boxSizing: 'border-box' })

export default function ZoneChalandise({ nom, centre: lieu, cps, exclusif, autres, onChange }: {
  /** Nom court du lieu (« Tubize »). */
  nom: string
  /** Position de l'emplacement (null : pas encore localisé — le cercle attend). */
  centre: [number, number] | null
  cps: ZoneCp[]
  exclusif: boolean
  /** Zones des AUTRES emplacements : leurs codes sont refusés, et montrés en gris. */
  autres: ZoneLieu[]
  onChange: (cps: ZoneCp[], exclusif: boolean) => void
}) {
  const table = useTableCp()
  const [geo, setGeo] = useState<Contour[] | null>(contours)
  const [geoKo, setGeoKo] = useState(false)
  useEffect(() => { if (!geo) void chargerContours().then(setGeo).catch(() => setGeoKo(true)) }, [geo])
  const [outil, setOutil] = useState<'cercle' | 'forme' | 'recherche'>(lieu ? 'cercle' : 'recherche')
  const [rayon, setRayon] = useState(8)
  const [forme, setForme] = useState<[number, number][]>([])
  const [fermee, setFermee] = useState(false)
  const [q, setQ] = useState('')
  const [refus, setRefus] = useState<{ cp: string; lieu: string }[]>([])

  const dansZone = useMemo(() => new Set(cps.map((c) => c.cp)), [cps])
  const ailleurs = useMemo(() => { const m = new Map<string, string>(); for (const z of autres) for (const c of z.cps) m.set(c.cp, z.lieu || `Emplacement ${z.oppId}`); return m }, [autres])
  const parCp = useMemo(() => new Map((geo ?? []).map((c) => [c.cp, c])), [geo])

  const ajouter = (liste: string[], origine: ZoneOrigine) => {
    const neufs: ZoneCp[] = [], refuses: { cp: string; lieu: string }[] = []
    for (const cp of liste) {
      if (dansZone.has(cp) || neufs.some((n) => n.cp === cp)) continue
      const chez = ailleurs.get(cp)
      if (chez) { refuses.push({ cp, lieu: chez }); continue }
      neufs.push({ cp, origine })
    }
    setRefus(refuses)
    if (neufs.length) onChange([...cps, ...neufs], exclusif)
  }
  const retirer = (cp: string) => onChange(cps.filter((c) => c.cp !== cp), exclusif)

  // Ce que l'outil choisi ajouterait (aperçu sur la carte).
  const duCercle = useMemo(() => (lieu && geo ? geo.filter((c) => km(lieu, [c.lat, c.lng]) <= rayon).map((c) => c.cp) : []), [lieu, geo, rayon])
  const deLaForme = useMemo(() => (fermee && forme.length >= 3 && geo ? geo.filter((c) => dedans([c.lat, c.lng], forme)).map((c) => c.cp) : []), [fermee, forme, geo])
  const apercu = outil === 'cercle' ? duCercle : outil === 'forme' ? deLaForme : []
  const nouveaux = (l: string[]) => l.filter((cp) => !dansZone.has(cp) && !ailleurs.has(cp))

  // Recherche : communes, provinces, codes.
  const suggestions = useMemo(() => {
    const s = sansAccent(q.trim())
    if (!table || s.length < 2) return []
    const communes = new Map<string, string[]>(), provinces = new Map<string, string[]>()
    for (const i of table.values()) {
      if (!parCp.has(i.cp)) continue
      ;(communes.get(i.commune) ?? communes.set(i.commune, []).get(i.commune)!).push(i.cp)
      if (i.province) (provinces.get(i.province) ?? provinces.set(i.province, []).get(i.province)!).push(i.cp)
    }
    const out: { genre: 'Commune' | 'Province' | 'Code'; nom: string; cps: string[]; origine: ZoneOrigine }[] = []
    for (const [n, l] of communes) if (sansAccent(n).includes(s)) out.push({ genre: 'Commune', nom: n, cps: l, origine: 'commune' })
    for (const [n, l] of provinces) if (sansAccent(n).includes(s)) out.push({ genre: 'Province', nom: n, cps: l, origine: 'province' })
    if (/^\d{2,4}$/.test(s)) for (const i of table.values()) if (i.cp.startsWith(s) && parCp.has(i.cp)) out.push({ genre: 'Code', nom: `${i.cp} ${i.commune}`, cps: [i.cp], origine: 'manuel' })
    return out.slice(0, 8)
  }, [q, table, parCp])

  /* ---- Carte ---- */
  const boite = useRef<HTMLDivElement>(null)
  const carte = useRef<L.Map | null>(null)
  const calque = useRef<L.LayerGroup | null>(null)
  const vue = useRef(false)
  const outilRef = useRef(outil); outilRef.current = outil
  const fermeeRef = useRef(fermee); fermeeRef.current = fermee
  const actions = useRef({ ajouter, retirer }); actions.current = { ajouter, retirer }
  useEffect(() => {
    if (!boite.current || carte.current) return
    const m = L.map(boite.current, { preferCanvas: true, zoomControl: true, doubleClickZoom: false }).setView(lieu ?? [50.64, 4.45], lieu ? 11 : 8)
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18, attribution: '© OpenStreetMap', opacity: 0.85 }).addTo(m)
    m.on('click', (e: L.LeafletMouseEvent) => {
      if (outilRef.current !== 'forme' || fermeeRef.current) return
      setForme((f) => [...f, [e.latlng.lat, e.latlng.lng]])
    })
    m.on('dblclick', () => { if (outilRef.current === 'forme') setFermee(true) })
    calque.current = L.layerGroup().addTo(m)
    carte.current = m
    return () => { m.remove(); carte.current = null }
  }, [])   // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    const m = carte.current, g = calque.current
    if (!m || !g || !geo) return
    g.clearLayers()
    const enApercu = new Set(nouveaux(apercu))
    // Autour du lieu seulement (45 km) — plus la zone elle-même où qu'elle soit : 1 144 contours
    // redessinés à chaque changement alourdissaient la carte pour rien.
    const proche = (c: Contour) => !lieu || dansZone.has(c.cp) || enApercu.has(c.cp) || km(lieu, [c.lat, c.lng]) <= 45
    for (const c of geo) {
      if (!proche(c)) continue
      const pris = ailleurs.get(c.cp)
      const style: L.PathOptions = dansZone.has(c.cp) ? { color: '#fff', weight: 1.2, fillColor: ACCENT, fillOpacity: 0.36 }
        : pris ? { color: '#fff', weight: 1, fillColor: '#8E8E93', fillOpacity: 0.28 }
        : enApercu.has(c.cp) ? { color: VIOLET, weight: 1, dashArray: '3 3', fillColor: '#7B68C8', fillOpacity: 0.26 }
        : { color: '#9a9aa0', weight: 0.5, fillColor: '#fff', fillOpacity: 0.01 }
      const lay = L.geoJSON(c.feature, { style })
      const i = table?.get(c.cp)
      lay.bindTooltip(`${c.cp}${i ? ' ' + i.commune : ''}${dansZone.has(c.cp) ? ' — dans la zone · clic pour retirer' : pris ? ` — zone « ${pris} »` : ' — clic pour ajouter'}`, { sticky: true })
      lay.on('click', (e: L.LeafletMouseEvent) => {
        if (outilRef.current === 'forme' && !fermeeRef.current) return   // le clic pose un sommet
        L.DomEvent.stopPropagation(e)
        if (dansZone.has(c.cp)) actions.current.retirer(c.cp)
        else if (!pris) actions.current.ajouter([c.cp], 'manuel')
      })
      g.addLayer(lay)
      if (dansZone.has(c.cp) || enApercu.has(c.cp)) {
        g.addLayer(L.tooltip({ permanent: true, direction: 'center', className: 'crm-zone-cpl', interactive: false }).setLatLng([c.lat, c.lng]).setContent((enApercu.has(c.cp) ? '+' : '') + c.cp))
      }
    }
    for (const z of autres) {
      const pts = z.cps.map((x) => parCp.get(x.cp)).filter((x): x is Contour => !!x)
      if (!pts.length) continue
      const lat = pts.reduce((s, p) => s + p.lat, 0) / pts.length, lng = pts.reduce((s, p) => s + p.lng, 0) / pts.length
      g.addLayer(L.tooltip({ permanent: true, direction: 'center', className: 'crm-zone-lab', interactive: false }).setLatLng([lat, lng]).setContent(`Zone « ${z.lieu || 'Emplacement ' + z.oppId} »`))
    }
    if (outil === 'cercle' && lieu) g.addLayer(L.circle(lieu, { radius: rayon * 1000, color: ACCENT, weight: 1.6, dashArray: '6 6', fill: false, interactive: false }))
    if (outil === 'forme' && forme.length) {
      g.addLayer(fermee && forme.length >= 3 ? L.polygon(forme, { color: VIOLET, weight: 2, dashArray: '7 5', fillOpacity: 0.04, interactive: false }) : L.polyline(forme, { color: VIOLET, weight: 2, dashArray: '7 5', interactive: false }))
      for (const p of forme) g.addLayer(L.circleMarker(p, { radius: 4, color: VIOLET, weight: 2, fillColor: '#fff', fillOpacity: 1, interactive: false }))
    }
    if (lieu) {
      g.addLayer(L.circleMarker(lieu, { radius: 8, color: '#fff', weight: 3, fillColor: ACCENT, fillOpacity: 1, interactive: false }))
      g.addLayer(L.tooltip({ permanent: true, direction: 'top', offset: [0, -10], className: 'crm-zone-lab crm-zone-lieu', interactive: false }).setLatLng(lieu).setContent(nom || 'Le lieu'))
    }
    // Premier affichage : la zone, sinon les environs du lieu.
    if (!vue.current) {
      vue.current = true
      const b = L.latLngBounds([])
      for (const c of cps) { const x = parCp.get(c.cp); if (x) b.extend([x.lat, x.lng]) }
      if (lieu) { b.extend(L.latLng(lieu).toBounds(2 * rayon * 1000)) }
      if (b.isValid()) m.fitBounds(b, { padding: [24, 24], maxZoom: 12 })
    }
  }, [geo, table, cps, autres, outil, rayon, forme, fermee, lieu, nom])   // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => { const t = setTimeout(() => carte.current?.invalidateSize(), 60); return () => clearTimeout(t) }, [])

  const choisir = (o: typeof outil) => { setOutil(o); setRefus([]); if (o !== 'forme') { setForme([]); setFermee(false) } }
  const communes = new Set(cps.map((c) => table?.get(c.cp)?.commune ?? c.cp)).size
  const lignes = cps.slice().sort((a, b) => (lieu && parCp.get(a.cp) && parCp.get(b.cp) ? km(lieu, [parCp.get(a.cp)!.lat, parCp.get(a.cp)!.lng]) - km(lieu, [parCp.get(b.cp)!.lat, parCp.get(b.cp)!.lng]) : a.cp.localeCompare(b.cp)))
  const aAjouter = nouveaux(apercu)

  return (
    <div className="crm-zone" style={{ border: '1px solid #E5E5EA', borderRadius: 14, padding: '16px 16px 14px', fontFamily: FONT }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 12, flexWrap: 'wrap' }}>
        <span style={{ fontSize: '15px', fontWeight: 600 }} title="Les codes postaux réservés à cet emplacement. Un code postal n'appartient qu'à une seule zone : il est refusé s'il est déjà dans celle d'un autre emplacement.">Zone de chalandise</span>
        <span style={badge(cps.length ? '#F6E7E9' : '#F2F2F7', cps.length ? ACCENT : '#86868B', 200)}>{cps.length ? `${cps.length} ${cps.length > 1 ? 'codes postaux' : 'code postal'} · ${communes} commune${communes > 1 ? 's' : ''}` : 'Aucun code postal'}</span>
        <span style={{ flex: 1 }} />
        <label style={{ display: 'flex', alignItems: 'center', gap: 9, fontSize: '12.5px', color: '#5A5A5F', cursor: 'pointer' }} title="Aucun autre emplacement ne peut proposer ces codes postaux.">
          Territoire exclusif
          <input type="checkbox" checked={exclusif} onChange={(e) => onChange(cps, e.target.checked)} style={{ position: 'absolute', opacity: 0, width: 1, height: 1 }} />
          <span style={{ width: 46, height: 27, borderRadius: 14, background: exclusif ? '#34C759' : '#D1D1D6', position: 'relative', flex: '0 0 auto', transition: 'background .15s' }}>
            <span style={{ position: 'absolute', top: 2, left: exclusif ? 21 : 2, width: 23, height: 23, borderRadius: '50%', background: '#fff', boxShadow: '0 1px 3px rgba(0,0,0,.25)', transition: 'left .15s' }} />
          </span>
        </label>
      </div>

      <div className="crm-zone-outils" style={{ display: 'flex', alignItems: 'center', gap: 6, marginBottom: 10, flexWrap: 'wrap' }}>
        <button style={btn(outil === 'cercle')} onClick={() => choisir('cercle')} disabled={!lieu} title={lieu ? undefined : 'Localisez d’abord l’emplacement (📍 Localiser par le code postal)'}>◯ Cercle</button>
        <button style={btn(outil === 'forme')} onClick={() => choisir('forme')}>⬠ Forme libre</button>
        <button style={btn(outil === 'recherche')} onClick={() => choisir('recherche')}>🏘 Commune · province</button>
        {outil === 'cercle' && lieu && (<>
          <span style={{ width: 1, height: 22, background: '#E5E5EA', margin: '0 4px' }} />
          {RAYONS.map((r) => <button key={r} style={{ ...btn(r === rayon), width: 54, padding: '7px 0' }} onClick={() => setRayon(r)}>{r} km</button>)}
          <span style={{ flex: 1 }} />
          <button style={{ ...primaire, opacity: aAjouter.length ? 1 : 0.5 }} disabled={!aAjouter.length} onClick={() => ajouter(duCercle, 'cercle')}>
            {aAjouter.length ? `Ajouter les ${aAjouter.length}` : 'Rien à ajouter'}
          </button>
        </>)}
        {outil === 'cercle' && !lieu && <span style={{ fontSize: '12px', color: '#8A6215' }}>⚠ Emplacement non localisé : 📍 Localiser par le code postal</span>}
      </div>

      {outil === 'recherche' && (
        <div style={{ position: 'relative', marginBottom: 10 }}>
          <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Commune, province ou code postal"
            style={{ width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '13px', border: '1px solid rgba(60,60,67,.14)', borderRadius: 8, padding: '9px 11px', background: '#fff' }} />
          {suggestions.length > 0 && (
            <div style={{ position: 'absolute', zIndex: 900, left: 0, right: 0, top: 42, background: '#fff', border: '1px solid #E5E5EA', borderRadius: 10, boxShadow: '0 14px 30px -12px rgba(0,0,0,.3)', padding: 5 }}>
              {suggestions.map((s, i) => {
                const libres = nouveaux(s.cps).length, deja = s.cps.filter((cp) => dansZone.has(cp)).length, pris = s.cps.length - libres - deja
                return (
                  <button key={i} onClick={() => { ajouter(s.cps, s.origine); setQ('') }} disabled={!libres}
                    className="crm-zone-sug" style={{ display: 'flex', alignItems: 'center', gap: 10, width: '100%', padding: '7px 8px', border: 'none', borderRadius: 7, background: 'transparent', fontFamily: FONT, fontSize: '12.5px', textAlign: 'left', cursor: libres ? 'pointer' : 'default', color: '#1D1D1F' }}>
                    <span style={badge(s.genre === 'Province' ? '#EAF0FB' : '#F2F2F7', s.genre === 'Province' ? '#2F5597' : '#5A5A5F', 74)}>{s.genre}</span>
                    <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{s.nom}</span>
                    <span style={{ width: 54, flex: '0 0 auto', textAlign: 'right', color: '#5A5A5F', fontWeight: 600 }}>{s.cps.length} CP</span>
                    <span style={{ width: 170, flex: '0 0 auto', fontSize: '11.5px', color: libres ? '#1A6629' : '#86868B', fontWeight: libres ? 600 : 400 }}>
                      {libres ? `＋ ${libres} libre${libres > 1 ? 's' : ''}` : deja ? '✓ déjà dans la zone' : ''}{pris ? ` · ${pris} ailleurs` : ''}
                    </span>
                  </button>
                )
              })}
            </div>
          )}
        </div>
      )}

      <div style={{ position: 'relative' }}>
        <div ref={boite} className="crm-zone-carte" style={{ height: 420, borderRadius: 10, border: '1px solid #E5E5EA', background: '#EEF0F2', cursor: outil === 'forme' && !fermee ? 'crosshair' : undefined }} />
        {!geo && <div style={{ position: 'absolute', inset: 0, display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '12.5px', color: geoKo ? '#9B2C2C' : '#86868B', pointerEvents: 'none', zIndex: 500 }}>{geoKo ? '⚠ Les contours des codes postaux n’ont pas pu être chargés — rechargez la page.' : 'Chargement des codes postaux…'}</div>}
        {outil === 'forme' && (
          <div style={{ position: 'absolute', zIndex: 500, left: 12, right: 12, bottom: 12, background: '#fff', border: '1px solid #E5E5EA', borderRadius: 10, padding: '9px 12px', display: 'flex', alignItems: 'center', gap: 10, boxShadow: '0 6px 18px -8px rgba(0,0,0,.3)' }}>
            {!fermee
              ? <span style={{ flex: 1, fontSize: '12.5px', color: '#5A5A5F' }} title="Un clic pose un sommet ; un double-clic ferme la forme.">{forme.length ? `${forme.length} sommet${forme.length > 1 ? 's' : ''}` : 'Forme libre'}</span>
              : <span style={{ flex: 1, minWidth: 0, fontSize: '12.5px', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}><b>Forme : {aAjouter.length} {aAjouter.length > 1 ? 'codes postaux' : 'code postal'}</b> <span style={{ color: '#5A5A5F' }}>{aAjouter.map((cp) => `${cp} ${table?.get(cp)?.commune ?? ''}`).join(' · ')}</span></span>}
            {forme.length > 0 && <button style={btn()} onClick={() => { setForme([]); setFermee(false) }}>Effacer la forme</button>}
            {!fermee && forme.length >= 3 && <button style={btn()} onClick={() => setFermee(true)}>Fermer la forme</button>}
            {fermee && <button style={{ ...primaire, opacity: aAjouter.length ? 1 : 0.5 }} disabled={!aAjouter.length} onClick={() => { ajouter(deLaForme, 'forme'); setForme([]); setFermee(false) }}>Ajouter les {aAjouter.length}</button>}
          </div>
        )}
      </div>

      {refus.length > 0 && (
        <div style={{ marginTop: 10, background: '#FFF6E5', border: '1px solid #F2DDB0', color: '#8A5300', borderRadius: 9, padding: '8px 12px', fontSize: '12px' }}>
          ⚠ <b>{refus.length} code{refus.length > 1 ? 's' : ''} non ajouté{refus.length > 1 ? 's' : ''}</b> — déjà dans une autre zone :{' '}
          {[...new Set(refus.map((r) => r.lieu))].map((l) => `« ${l} » (${refus.filter((r) => r.lieu === l).map((r) => r.cp).join(' · ')})`).join(', ')}
        </div>
      )}

      {cps.length > 0 && (
        <div style={{ marginTop: 12, border: '1px solid #E5E5EA', borderRadius: 10, overflow: 'hidden', maxHeight: 300, overflowY: 'auto' }}>
          <div className="crm-zone-tr" style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '7px 12px', background: '#F8F8FA', color: '#86868B', fontSize: '10.5px', fontWeight: 600, textTransform: 'uppercase', letterSpacing: '.06em', position: 'sticky', top: 0 }}>
            <span style={{ width: 44, flex: '0 0 auto' }}>CP</span>
            <span style={{ flex: 1, minWidth: 0 }}>Commune · localités</span>
            <span className="crm-zone-pr" style={{ width: 130, flex: '0 0 auto' }}>Province</span>
            <span className="crm-zone-or" style={{ width: 92, flex: '0 0 auto' }}>Origine</span>
            {lieu && <span style={{ width: 56, flex: '0 0 auto', textAlign: 'right' }}>Distance</span>}
            <span style={{ width: 18, flex: '0 0 auto' }} />
          </div>
          {lignes.map((c) => {
            const i = table?.get(c.cp), p = parCp.get(c.cp), o = ORIGINES[c.origine] ?? ORIGINES.manuel
            const locs = i && (i.localites.length > 1 || i.localites[0] !== i.commune) ? i.localites.slice(0, 3).join(', ') : ''
            return (
              <div key={c.cp} className="crm-zone-tr" style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '6px 12px', borderTop: '1px solid #F0F0F3', fontSize: '12.5px' }}>
                <span style={{ width: 44, flex: '0 0 auto', fontFamily: 'ui-monospace,Menlo,monospace', fontSize: '12px' }}>{c.cp}</span>
                <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{i?.commune ?? '—'}{locs && <span style={{ color: '#86868B' }}> · {locs}</span>}</span>
                <span className="crm-zone-pr" style={{ width: 130, flex: '0 0 auto', color: '#5A5A5F' }}>{i?.province ?? ''}</span>
                <span className="crm-zone-or" style={badge(o.bg, o.fg, 92)}>{o.txt}</span>
                {lieu && <span style={{ width: 56, flex: '0 0 auto', textAlign: 'right', color: '#5A5A5F' }}>{p ? `${km(lieu, [p.lat, p.lng]).toFixed(1).replace('.', ',')} km` : ''}</span>}
                <button onClick={() => retirer(c.cp)} title="Retirer de la zone" style={{ width: 18, flex: '0 0 auto', border: 'none', background: 'none', color: '#86868B', cursor: 'pointer', padding: 0, fontSize: '13px' }}>✕</button>
              </div>
            )
          })}
        </div>
      )}
    </div>
  )
}
