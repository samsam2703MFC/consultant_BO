import { useEffect, useMemo, useRef, useState } from 'react'
import L from 'leaflet'
import 'leaflet.markercluster'
import 'leaflet/dist/leaflet.css'
import 'leaflet.markercluster/dist/MarkerCluster.css'
import 'leaflet.markercluster/dist/MarkerCluster.Default.css'
import { fetchGeoCampaign, type Campaign, type GeoCampaign, type GeoCandidate, type GeoStore } from './api'

/**
 * Analyse de localisation d'une campagne — carte OpenStreetMap (Leaflet) :
 * magasin en rouge, candidats en jaune, clustering au-delà de 25 points,
 * fit-bounds automatique. Clic sur un marqueur → modale accessible avec les
 * détails et les données régionales. Section complète : KPI, histogramme des
 * distances, répartition par province et par commune, tableau triable et
 * exportable CSV, filtres croisés carte + graphiques + tableau.
 */

const ACCENT = '#8D1D2C'
const RUBY = '#9B2C2C'
const GREEN = '#1A6629'
const YELLOW = '#E0A81E'

/* ---- couleurs par magasin : foncée = le magasin, claire = SES candidats ----- */
export type ColorPair = { dark: string; light: string }
const STORE_COLORS: ColorPair[] = [
  { dark: '#8D1D2C', light: '#E8A9B2' },   // rubis
  { dark: '#1A6629', light: '#A5D3AE' },   // vert
  { dark: '#2E5E8C', light: '#A9C6E0' },   // bleu
  { dark: '#4B3F7A', light: '#B7AFD8' },   // violet
  { dark: '#6b4420', light: '#D3B492' },   // brun
  { dark: '#0F766E', light: '#99D5CF' },   // sarcelle
  { dark: '#B8842E', light: '#EBD3A4' },   // ambre
  { dark: '#834C69', light: '#DBB4C9' },   // prune
]
const UNLINKED: ColorPair = { dark: '#5C5950', light: '#CFC9BF' }
export const storeColorMap = (stores: GeoStore[]): Map<number, ColorPair> => {
  const m = new Map<number, ColorPair>()
  stores.forEach((st, i) => m.set(st.id, STORE_COLORS[i % STORE_COLORS.length]))
  return m
}

/* ---- marqueurs personnalisés (divIcon : aucun asset externe) -------------- */
const storeIcon = (color: string) => L.divIcon({
  className: '', iconSize: [26, 34], iconAnchor: [13, 32],
  html: `<svg width="26" height="34" viewBox="0 0 24 30" fill="${color}" xmlns="http://www.w3.org/2000/svg"><path d="M12 0C6 0 2 4 2 10c0 7 10 20 10 20s10-13 10-20C22 4 18 0 12 0z"/><circle cx="12" cy="10" r="4" fill="#fff"/></svg>`,
})
const candIcon = (color: string) => L.divIcon({
  className: '', iconSize: [20, 26], iconAnchor: [10, 24],
  html: `<svg width="20" height="26" viewBox="0 0 24 30" fill="${color}" stroke="rgba(35,34,32,.35)" stroke-width="1" xmlns="http://www.w3.org/2000/svg"><path d="M12 0C6 0 2 4 2 10c0 7 10 20 10 20s10-13 10-20C22 4 18 0 12 0z"/><circle cx="12" cy="10" r="3.6" fill="#fff" stroke="none"/></svg>`,
})

export type GeoSelection = { kind: 'store'; store: GeoStore } | { kind: 'candidate'; cand: GeoCandidate }

/* ---- la carte ------------------------------------------------------------- */
export function CampaignMap({ stores, candidates, height = 420, onSelect }: {
  stores: GeoStore[]; candidates: GeoCandidate[]; height?: number
  onSelect: (s: GeoSelection) => void
}) {
  const ref = useRef<HTMLDivElement>(null)
  const mapRef = useRef<L.Map | null>(null)
  const layerRef = useRef<L.LayerGroup | null>(null)
  useEffect(() => {
    if (!ref.current) return
    if (!mapRef.current) {
      mapRef.current = L.map(ref.current, { scrollWheelZoom: false })
      L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19, attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
      }).addTo(mapRef.current)
    }
    const map = mapRef.current
    if (layerRef.current) { map.removeLayer(layerRef.current); layerRef.current = null }

    const pts: L.LatLng[] = []
    const geocoded = candidates.filter((c) => c.lat != null && c.lng != null)
    const colors = storeColorMap(stores)
    const root = L.layerGroup()

    // UN groupe de clustering PAR magasin : les clusters portent la couleur du
    // magasin (fond clair, bord et chiffre foncés) — un cluster ne mélange
    // jamais les candidats de deux magasins.
    const byStore = new Map<number | null, typeof geocoded>()
    geocoded.forEach((c) => {
      const key = c.storeId ?? null
      const arr = byStore.get(key) ?? []
      arr.push(c)
      byStore.set(key, arr)
    })
    byStore.forEach((list, storeId) => {
      const pair = (storeId != null ? colors.get(storeId) : undefined) ?? UNLINKED
      const cluster = L.markerClusterGroup({
        showCoverageOnHover: false, maxClusterRadius: 44,
        iconCreateFunction: (cl) => L.divIcon({
          className: '', iconSize: [38, 38],
          html: `<div style="width:38px;height:38px;border-radius:50%;background:${pair.light};border:2.5px solid ${pair.dark};color:${pair.dark};display:flex;align-items:center;justify-content:center;font-weight:700;font-size:12.5px;font-family:'Gotham',system-ui,sans-serif;box-shadow:0 2px 8px rgba(28,25,22,.25)">${cl.getChildCount()}</div>`,
        }),
      })
      const storeName = storeId != null ? stores.find((st) => st.id === storeId)?.name : undefined
      list.forEach((c) => {
        const m = L.marker([c.lat as number, c.lng as number], { icon: candIcon(pair.light) })
        m.bindTooltip(`${c.name}${c.zip ? ' · ' + c.zip : ''}${storeName ? ' → ' + storeName : ''}`, { direction: 'top', offset: [0, -22] })
        m.on('click', () => onSelect({ kind: 'candidate', cand: c }))
        cluster.addLayer(m)
        pts.push(L.latLng(c.lat as number, c.lng as number))
      })
      root.addLayer(cluster)
    })

    stores.forEach((store) => {
      if (store.lat == null || store.lng == null) return
      const pair = colors.get(store.id) ?? UNLINKED
      const m = L.marker([store.lat, store.lng], { icon: storeIcon(pair.dark), zIndexOffset: 1000 })
      m.bindTooltip(`Magasin — ${store.name}`, { direction: 'top', offset: [0, -28] })
      m.on('click', () => onSelect({ kind: 'store', store }))
      root.addLayer(m)
      pts.push(L.latLng(store.lat, store.lng))
    })
    root.addTo(map)
    layerRef.current = root
    if (pts.length > 1) map.fitBounds(L.latLngBounds(pts).pad(0.18))
    else if (pts.length === 1) map.setView(pts[0], 11)
    else map.setView([50.5, 4.5], 8)          // Belgique par défaut
  }, [stores, candidates, onSelect])
  useEffect(() => () => { mapRef.current?.remove(); mapRef.current = null }, [])
  return (
    <div style={{ position: 'relative' }}>
      <div ref={ref} style={{ height, borderRadius: 14, border: '1px solid rgba(35,34,32,.12)', zIndex: 0 }} />
      {/* Légende : une paire de couleurs par magasin — foncé = le magasin,
          clair = les candidats qui lui sont rattachés. */}
      <div style={{ position: 'absolute', left: 10, bottom: 10, zIndex: 500, background: 'rgba(255,255,255,.95)', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '8px 12px', display: 'flex', flexDirection: 'column', gap: 5, fontSize: '11px', color: '#3A3833', fontWeight: 600, maxWidth: 260 }}>
        {stores.map((st) => {
          const pair = storeColorMap(stores).get(st.id) ?? UNLINKED
          return (
            <span key={st.id} style={{ display: 'inline-flex', alignItems: 'center', gap: 6 }}>
              <span style={{ width: 11, height: 11, borderRadius: '50%', background: pair.dark, flex: '0 0 auto' }} />
              <span style={{ width: 9, height: 9, borderRadius: '50%', background: pair.light, border: '1px solid rgba(35,34,32,.25)', flex: '0 0 auto' }} />
              <span style={{ overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{st.name}</span>
            </span>
          )
        })}
        {candidates.some((c) => c.storeId == null) && (
          <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6 }}>
            <span style={{ width: 9, height: 9, borderRadius: '50%', background: UNLINKED.light, border: '1px solid rgba(35,34,32,.25)', flex: '0 0 auto' }} />
            <span>Non rattachés</span>
          </span>
        )}
        <span style={{ fontWeight: 400, color: '#8A847C' }}>foncé = magasin · clair = ses candidats</span>
      </div>
    </div>
  )
}

/* ---- statistiques utilitaires --------------------------------------------- */
/** Haversine côté client — distances vers UN magasin précis (modale). */
const havKm = (aLat: number, aLng: number, bLat: number, bLng: number) => {
  const R = 6371, dLat = (bLat - aLat) * Math.PI / 180, dLng = (bLng - aLng) * Math.PI / 180
  const h = Math.sin(dLat / 2) ** 2 + Math.cos(aLat * Math.PI / 180) * Math.cos(bLat * Math.PI / 180) * Math.sin(dLng / 2) ** 2
  return R * 2 * Math.atan2(Math.sqrt(h), Math.sqrt(1 - h))
}
const median = (xs: number[]) => { if (!xs.length) return 0; const s = [...xs].sort((a, b) => a - b); const m = Math.floor(s.length / 2); return s.length % 2 ? s[m] : (s[m - 1] + s[m]) / 2 }
const pct80 = (xs: number[]) => { if (!xs.length) return 0; const s = [...xs].sort((a, b) => a - b); return s[Math.min(s.length - 1, Math.ceil(s.length * 0.8) - 1)] }
const DIST_BUCKETS = [
  { label: '0–5 km', min: 0, max: 5 }, { label: '5–10 km', min: 5, max: 10 },
  { label: '10–25 km', min: 10, max: 25 }, { label: '25–50 km', min: 25, max: 50 },
  { label: '50 km +', min: 50, max: Infinity },
]

/* ---- modale accessible d'un marqueur -------------------------------------- */
export function GeoMarkerModal({ sel, data, onClose }: { sel: GeoSelection; data: GeoCampaign; onClose: () => void }) {
  const boxRef = useRef<HTMLDivElement>(null)
  useEffect(() => {
    const el = boxRef.current
    el?.focus()
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') { e.stopPropagation(); onClose() }
      // Piège à focus : Tab reste dans la modale.
      if (e.key === 'Tab' && el) {
        const f = el.querySelectorAll<HTMLElement>('button, a[href], input, select, [tabindex]:not([tabindex="-1"])')
        if (!f.length) return
        const first = f[0]; const last = f[f.length - 1]
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus() }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus() }
      }
    }
    document.addEventListener('keydown', onKey, true)
    return () => document.removeEventListener('keydown', onKey, true)
  }, [onClose])

  // Distance moyenne vers LE magasin cliqué (pas le plus proche) : recalculée ici.
  const storeDists = sel.kind === 'store' && sel.store.lat != null
    ? data.candidates.filter((c) => c.lat != null).map((c) => havKm(sel.store.lat as number, sel.store.lng as number, c.lat as number, c.lng as number))
    : []
  const avg = storeDists.length ? storeDists.reduce((a, b) => a + b, 0) / storeDists.length : null
  const province = sel.kind === 'store' ? sel.store.province : sel.cand.province
  const inProv = data.candidates.filter((c) => c.province === province && province !== '')
  const inProvDist = inProv.map((c) => c.distanceKm).filter((d): d is number => d != null)
  const byZip = new Map<string, number>()
  inProv.forEach((c) => { const k = c.zip || '—'; byZip.set(k, (byZip.get(k) ?? 0) + 1) })
  const provinces = new Map<string, number>()
  data.candidates.forEach((c) => { if (c.province) provinces.set(c.province, (provinces.get(c.province) ?? 0) + 1) })
  const provList = [...provinces.entries()].sort((a, b) => b[1] - a[1])
  const share = data.candidates.length ? Math.round(inProv.length / data.candidates.length * 100) : 0

  const row: React.CSSProperties = { display: 'flex', justifyContent: 'space-between', gap: 12, padding: '6px 0', borderBottom: '1px solid rgba(35,34,32,.06)', fontSize: '12.5px' }
  const k: React.CSSProperties = { color: '#8A847C' }
  const v: React.CSSProperties = { fontWeight: 600, color: '#232220', textAlign: 'right' }
  const h4: React.CSSProperties = { fontSize: '11px', letterSpacing: '.1em', textTransform: 'uppercase', color: ACCENT, fontWeight: 700, margin: '16px 0 8px' }

  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 640, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 18, fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: '#232220' }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(35,34,32,.5)', backdropFilter: 'blur(2px)' }} />
      <div ref={boxRef} role="dialog" aria-modal="true" aria-labelledby="geo-modal-title" tabIndex={-1}
        style={{ position: 'relative', width: 'min(480px, 96vw)', maxHeight: '88vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: 16, padding: '22px 24px', boxShadow: '0 24px 60px rgba(28,25,22,.34)', animation: 'crmUp .22s ease', outline: 'none' }}>
        <button onClick={onClose} aria-label="Fermer" style={{ position: 'absolute', top: 12, right: 14, width: 32, height: 32, borderRadius: '50%', border: '1px solid rgba(35,34,32,.14)', background: '#fff', color: '#5C5950', fontSize: 17, lineHeight: 1, cursor: 'pointer' }}>×</button>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 4 }}>
          <span style={{ width: 12, height: 12, borderRadius: '50%', background: sel.kind === 'store' ? ACCENT : YELLOW, border: sel.kind === 'store' ? 'none' : '1px solid #a97f10', flex: '0 0 auto' }} />
          <h2 id="geo-modal-title" style={{ fontSize: '19px', fontWeight: 400, letterSpacing: '-.01em', margin: 0 }}>
            {sel.kind === 'store' ? sel.store.name : sel.cand.name}
          </h2>
        </div>
        <div style={{ fontSize: '11.5px', color: '#8A847C', marginBottom: 12 }}>{sel.kind === 'store' ? 'Magasin de la campagne' : 'Candidat de la campagne'} · {data.campaign.name}</div>

        {sel.kind === 'store' ? (<>
          <div style={row}><span style={k}>Adresse</span><span style={v}>{sel.store.address || '—'}</span></div>
          <div style={row}><span style={k}>Ville</span><span style={v}>{[sel.store.zip, sel.store.city].filter(Boolean).join(' ') || '—'}</span></div>
          <div style={row}><span style={k}>Province</span><span style={v}>{sel.store.province || '—'}</span></div>
          <div style={row}><span style={k}>Candidats rattachés</span><span style={v}>{data.candidates.length}</span></div>
          <div style={row}><span style={k}>Distance moyenne des candidats</span><span style={v}>{avg == null ? '—' : avg.toFixed(1) + ' km'}</span></div>
        </>) : (<>
          <div style={row}><span style={k}>Localité (code postal)</span><span style={v}>{sel.cand.zip || 'non renseigné'}</span></div>
          <div style={row}><span style={k}>Province</span><span style={v}>{sel.cand.province || '—'}</span></div>
          <div style={row}><span style={k}>Distance au magasin</span><span style={v}>{sel.cand.distanceKm == null ? '—' : sel.cand.distanceKm + ' km'}</span></div>
          <div style={row}><span style={k}>Étape du parcours</span><span style={v}><StageBadge idx={sel.cand.stageIdx} total={data.stageCount} /></span></div>
          <div style={row}><span style={k}>Micro-modules demandés faits</span><span style={v}><ModulesBadge m={sel.cand.modules} /></span></div>
          <div style={row}><span style={k}>Statut dans le pipeline</span><span style={{ ...v, color: sel.cand.status === 'converti' ? GREEN : sel.cand.status === 'arrêté' ? RUBY : '#232220' }}>{sel.cand.status}</span></div>
          <div style={row}><span style={k}>Date de candidature</span><span style={v}>{sel.cand.createdAt ? sel.cand.createdAt.slice(0, 10) : '—'}</span></div>
          {sel.cand.zone && <div style={row}><span style={k}>Emplacement souhaité</span><span style={v}>{sel.cand.zone}</span></div>}
          {sel.cand.storeId != null && <div style={row}><span style={k}>Magasin de rattachement</span><span style={v}>{data.stores.find((st) => st.id === sel.cand.storeId)?.name ?? '—'}</span></div>}
        </>)}

        {province !== '' && (<>
          <h3 style={h4}>Région · {province}</h3>
          <div style={row}><span style={k}>Candidats de la campagne dans la région</span><span style={v}>{inProv.length} ({share} %)</span></div>
          <div style={row}><span style={k}>Distance moyenne / médiane</span><span style={v}>{inProvDist.length ? `${(inProvDist.reduce((a, b) => a + b, 0) / inProvDist.length).toFixed(1)} / ${median(inProvDist).toFixed(1)} km` : '—'}</span></div>
          <div style={row}><span style={k}>Distance min / max</span><span style={v}>{inProvDist.length ? `${Math.min(...inProvDist)} / ${Math.max(...inProvDist)} km` : '—'}</span></div>
          {byZip.size > 0 && (<>
            <h3 style={h4}>Par commune (code postal)</h3>
            {[...byZip.entries()].sort((a, b) => b[1] - a[1]).slice(0, 8).map(([zip, n]) => (
              <div key={zip} style={row}><span style={k}>{zip}</span><span style={v}>{n}</span></div>
            ))}
          </>)}
          {provList.length > 1 && (<>
            <h3 style={h4}>Comparaison des régions</h3>
            {provList.map(([p, n]) => (
              <div key={p} style={{ display: 'flex', alignItems: 'center', gap: 9, padding: '4px 0' }}>
                <span style={{ flex: '0 0 150px', fontSize: '12px', color: p === province ? ACCENT : '#5C5950', fontWeight: p === province ? 700 : 400 }}>{p}</span>
                <div style={{ flex: 1, height: 8, borderRadius: 999, background: '#F1ECE4', overflow: 'hidden' }}>
                  <div style={{ height: '100%', width: (n / Math.max(1, provList[0][1]) * 100) + '%', background: p === province ? ACCENT : '#C9C3B8' }} />
                </div>
                <span style={{ flex: '0 0 26px', textAlign: 'right', fontSize: '12px', fontWeight: 600 }}>{n}</span>
              </div>
            ))}
          </>)}
        </>)}
      </div>
    </div>
  )
}

/* ---- section complète pour l'onglet Analyse -------------------------------- */
export default function GeoSection({ campaigns }: { campaigns: Campaign[] }) {
  const linked = campaigns.filter((c) => (c.emplacementIds?.length ?? 0) > 0 || c.emplacementId != null)
  const [campId, setCampId] = useState<number | null>(null)
  const [data, setData] = useState<GeoCampaign | null>(null)
  const [loading, setLoading] = useState(false)
  const [err, setErr] = useState('')
  const [sel, setSel] = useState<GeoSelection | null>(null)
  // Filtres croisés : carte + graphiques + tableau.
  const [fProv, setFProv] = useState('all')
  const [fDist, setFDist] = useState('all')
  const [fStatus, setFStatus] = useState('all')
  const [sort, setSort] = useState<{ key: keyof GeoCandidate; dir: 1 | -1 }>({ key: 'distanceKm', dir: 1 })
  // Le tableau détaillé est une liste déroulante : replié par défaut (il peut
  // faire plusieurs dizaines de lignes et noyer les graphiques au-dessus).
  const [tableOpen, setTableOpen] = useState(false)

  const effId = campId ?? (linked[0]?.id ?? null)
  useEffect(() => {
    if (effId == null) { setData(null); return }
    let alive = true
    let tries = 0
    setLoading(true); setErr(''); setSel(null)
    const load = async () => {
      const d = await fetchGeoCampaign(effId)
      if (!alive) return
      if (!d) { setErr('Analyse indisponible — réessayez dans un instant.'); setLoading(false); return }
      setData(d); setLoading(false)
      // Géocodages restants (budget Nominatim par appel) : on repasse jusqu'à
      // cache complet, sans marteler le serveur.
      if (d.pending > 0 && tries < 20) { tries++; setTimeout(load, 1600) }
    }
    void load()
    return () => { alive = false }
  }, [effId])

  const cands = data?.candidates ?? []
  const provinces = useMemo(() => [...new Set(cands.map((c) => c.province).filter(Boolean))].sort(), [cands])
  const filtered = useMemo(() => cands.filter((c) => {
    if (fProv !== 'all' && c.province !== fProv) return false
    if (fStatus !== 'all' && c.status !== fStatus) return false
    if (fDist !== 'all') {
      const b = DIST_BUCKETS[Number(fDist)]
      if (c.distanceKm == null || c.distanceKm < b.min || c.distanceKm >= b.max) return false
    }
    return true
  }), [cands, fProv, fDist, fStatus])
  const dists = filtered.map((c) => c.distanceKm).filter((d): d is number => d != null)
  const sorted = useMemo(() => [...filtered].sort((a, b) => {
    // « Modules » se trie par taux de complétion (les objets ne se comparent pas).
    const val = (c: GeoCandidate) => sort.key === 'modules' ? (c.modules ? c.modules.done / Math.max(1, c.modules.total) : null) : c[sort.key]
    const av = val(a); const bv = val(b)
    if (av == null && bv == null) return 0
    if (av == null) return 1
    if (bv == null) return -1
    return (av < bv ? -1 : av > bv ? 1 : 0) * sort.dir
  }), [filtered, sort])
  const open = tableOpen && sorted.length > 0

  const byProv = useMemo(() => {
    const m = new Map<string, number>()
    filtered.forEach((c) => { if (c.province) m.set(c.province, (m.get(c.province) ?? 0) + 1) })
    return [...m.entries()].map(([label, value]) => ({ label, value })).sort((a, b) => b.value - a.value)
  }, [filtered])
  const byZip = useMemo(() => {
    const m = new Map<string, number>()
    filtered.forEach((c) => { if (c.zip) m.set(c.zip, (m.get(c.zip) ?? 0) + 1) })
    return [...m.entries()].map(([label, value]) => ({ label, value })).sort((a, b) => b.value - a.value).slice(0, 10)
  }, [filtered])
  const buckets = DIST_BUCKETS.map((b) => ({ label: b.label, value: dists.filter((d) => d >= b.min && d < b.max).length }))

  const exportCsv = () => {
    const head = ['Nom', 'Magasin', 'Code postal', 'Province', 'Distance (km)', 'Étape', 'Modules faits', 'Statut', 'Candidature', 'Géocodé']
    const lines = sorted.map((c) => [c.name, (c.storeId != null ? data?.stores.find((x) => x.id === c.storeId)?.name : '') ?? '', c.zip, c.province, c.distanceKm ?? '', c.stageIdx != null && data ? `${c.stageIdx + 1}/${data.stageCount}` : '', c.modules ? `${c.modules.done}/${c.modules.total}` : '', c.status, c.createdAt.slice(0, 10), c.geocoded ? 'oui' : 'non']
      .map((x) => `"${String(x).replace(/"/g, '""')}"`).join(';'))
    const blob = new Blob(['﻿' + [head.join(';'), ...lines].join('\n')], { type: 'text/csv;charset=utf-8' })
    const a = document.createElement('a')
    a.href = URL.createObjectURL(blob)
    a.download = `analyse-localisation-${(data?.campaign.name ?? 'campagne').replace(/\W+/g, '-')}.csv`
    a.click()
    URL.revokeObjectURL(a.href)
  }

  const panel: React.CSSProperties = { background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '16px 18px', boxShadow: '0 1px 2px rgba(28,59,46,.04)' }
  const h3: React.CSSProperties = { fontSize: '13px', fontWeight: 700, color: '#232220', margin: '0 0 10px' }
  const fsel: React.CSSProperties = { fontFamily: 'inherit', fontSize: '12.5px', color: '#3A3833', background: '#fff', border: '1px solid rgba(35,34,32,.14)', borderRadius: 9, padding: '7px 10px', cursor: 'pointer' }
  const th = (key: keyof GeoCandidate, label: string) => (
    <th onClick={() => setSort((s) => ({ key, dir: s.key === key ? (s.dir === 1 ? -1 : 1) : 1 }))}
      style={{ textAlign: 'left', fontSize: '11px', letterSpacing: '.06em', textTransform: 'uppercase', color: sort.key === key ? ACCENT : '#8A847C', fontWeight: 700, padding: '6px 10px', borderBottom: '1px solid rgba(35,34,32,.1)', cursor: 'pointer', userSelect: 'none', whiteSpace: 'nowrap' }}>
      {label}{sort.key === key ? (sort.dir === 1 ? ' ▲' : ' ▼') : ''}
    </th>
  )
  const td: React.CSSProperties = { fontSize: '12.5px', color: '#3A3833', padding: '7px 10px', borderBottom: '1px solid rgba(35,34,32,.06)' }

  if (linked.length === 0) {
    return (
      <section style={{ marginTop: 28 }}>
        <SectionTitle />
        <div style={{ ...panel, fontSize: '13px', color: '#8A847C', lineHeight: 1.6 }}>
          Aucune campagne n'est rattachée à un magasin. Reliez une campagne à son emplacement dans
          <b> Paramètres → Paramètres généraux → Campagnes → « Magasins »</b>, et l'analyse géographique apparaîtra ici.
        </div>
      </section>
    )
  }

  return (
    <section style={{ marginTop: 28 }}>
      <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap', marginBottom: 12 }}>
        <SectionTitle />
        <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
          <select value={String(effId ?? '')} onChange={(e) => setCampId(Number(e.target.value))} style={fsel} title="Campagne">
            {linked.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
          </select>
          <select value={fProv} onChange={(e) => setFProv(e.target.value)} style={fsel} title="Région"><option value="all">Toutes régions</option>{provinces.map((p) => <option key={p} value={p}>{p}</option>)}</select>
          <select value={fDist} onChange={(e) => setFDist(e.target.value)} style={fsel} title="Distance"><option value="all">Toutes distances</option>{DIST_BUCKETS.map((b, i) => <option key={i} value={i}>{b.label}</option>)}</select>
          <select value={fStatus} onChange={(e) => setFStatus(e.target.value)} style={fsel} title="Statut"><option value="all">Tous statuts</option><option value="actif">Actifs</option><option value="converti">Convertis</option><option value="arrêté">Arrêtés</option></select>
        </div>
      </div>

      {loading && !data && <div style={{ ...panel, textAlign: 'center', color: '#8A847C', fontSize: '13px' }}>Chargement de l'analyse…</div>}
      {err && <div style={{ ...panel, textAlign: 'center', color: RUBY, fontSize: '13px' }}>{err}</div>}

      {data && (<>
        {data.stores.every((st) => st.lat == null) && (
          <div style={{ ...panel, marginBottom: 14, borderColor: 'rgba(155,44,44,.25)', color: RUBY, fontSize: '12.5px' }}>
            Aucun magasin localisable pour cette campagne — vérifiez les emplacements (adresse, code postal) dans l'onglet Emplacements.
          </div>
        )}
        {data.pending > 0 && (
          <div style={{ ...panel, marginBottom: 14, color: '#6b4420', fontSize: '12.5px' }}>
            Géocodage en cours… {data.pending} adresse{data.pending > 1 ? 's' : ''} restante{data.pending > 1 ? 's' : ''} — la carte se complète automatiquement.
          </div>
        )}

        {/* KPI */}
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(170px, 1fr))', gap: 12, marginBottom: 14 }}>
          <Kpi label="Candidats de la campagne" value={String(filtered.length)} />
          <Kpi label="Distance moyenne → magasin le plus proche" value={dists.length ? (dists.reduce((a, b) => a + b, 0) / dists.length).toFixed(1) + ' km' : '—'} />
          <Kpi label="Rayon couvrant 80 %" value={dists.length ? pct80(dists).toFixed(1) + ' km' : '—'} />
          <Kpi label="Régions couvertes" value={String(byProv.length)} />
        </div>

        {/* Carte principale */}
        <div style={{ ...panel, marginBottom: 14 }}>
          {cands.length === 0
            ? <div style={{ textAlign: 'center', color: '#8A847C', fontSize: '13px', padding: '30px 0' }}>Aucun candidat rattaché à cette campagne — la carte apparaîtra dès le premier candidat relié.</div>
            : <CampaignMap stores={data.stores} candidates={filtered} onSelect={setSel} />}
        </div>

        {/* Graphiques */}
        <div className="crm-tiles" style={{ marginBottom: 14 }}>
          <div style={panel}><h3 style={h3}>Distribution des distances</h3>{dists.length === 0 ? <GeoEmpty /> : <HBars data={buckets} color="#6b4420" />}</div>
          <div style={panel}><h3 style={h3}>Candidats par région</h3>{byProv.length === 0 ? <GeoEmpty /> : <HBars data={byProv} color={ACCENT} />}</div>
        </div>
        <div style={{ ...panel, marginBottom: 14 }}>
          <h3 style={h3}>Top 10 des communes (code postal)</h3>
          {byZip.length === 0 ? <GeoEmpty /> : <HBars data={byZip} color="#3F5B4C" />}
        </div>

        {/* Tableau détaillé */}
        <div style={panel}>
          <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, marginBottom: open ? 8 : 0 }}>
            <button onClick={() => setTableOpen((v) => !v)} disabled={sorted.length === 0} aria-expanded={open}
              style={{ display: 'inline-flex', alignItems: 'center', gap: 8, border: 'none', background: 'none', padding: 0, cursor: sorted.length === 0 ? 'default' : 'pointer', fontFamily: 'inherit' }}>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#8A847C" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round"
                style={{ flex: '0 0 auto', transform: open ? 'rotate(90deg)' : 'none', transition: 'transform .2s ease' }}><path d="m9 18 6-6-6-6" /></svg>
              <h3 style={{ ...h3, margin: 0 }}>Candidats ({sorted.length})</h3>
            </button>
            <button onClick={exportCsv} disabled={sorted.length === 0}
              style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#3A3833', borderRadius: 999, padding: '7px 14px', fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
              ⬇ Exporter CSV
            </button>
          </div>
          {sorted.length === 0 ? <GeoEmpty /> : !open ? null : (
            <div style={{ overflowX: 'auto' }}>
              <table style={{ width: '100%', borderCollapse: 'collapse' }}>
                <thead><tr>{th('name', 'Nom')}{th('storeId', 'Magasin')}{th('zip', 'Commune (CP)')}{th('province', 'Région')}{th('distanceKm', 'Distance')}{th('stageIdx', 'Étape')}{th('modules', 'Modules')}{th('status', 'Statut')}{th('createdAt', 'Candidature')}</tr></thead>
                <tbody>
                  {sorted.map((c, i) => (
                    <tr key={i}>
                      <td style={{ ...td, fontWeight: 600 }}>{c.name}{!c.geocoded && <span title="Adresse non géocodable — absent de la carte" style={{ marginLeft: 6, fontSize: '10px', fontWeight: 700, color: '#a97f10', background: '#FDF3DC', borderRadius: 999, padding: '1px 7px' }}>hors carte</span>}</td>
                      <td style={td}>{(() => {
                        const st = c.storeId != null ? data.stores.find((x) => x.id === c.storeId) : undefined
                        const pair = (c.storeId != null ? storeColorMap(data.stores).get(c.storeId) : undefined) ?? UNLINKED
                        return <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6 }}><span style={{ width: 9, height: 9, borderRadius: '50%', background: pair.dark, flex: '0 0 auto' }} />{st?.name ?? '—'}</span>
                      })()}</td>
                      <td style={td}>{c.zip || '—'}</td>
                      <td style={td}>{c.province || '—'}</td>
                      <td style={td}>{c.distanceKm == null ? '—' : c.distanceKm + ' km'}</td>
                      <td style={td}><StageBadge idx={c.stageIdx} total={data.stageCount} /></td>
                      <td style={td}><ModulesBadge m={c.modules} /></td>
                      <td style={{ ...td, color: c.status === 'converti' ? GREEN : c.status === 'arrêté' ? RUBY : '#3A3833', fontWeight: 600 }}>{c.status}</td>
                      <td style={td}>{c.createdAt ? c.createdAt.slice(0, 10) : '—'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>
      </>)}

      {sel && data && <GeoMarkerModal sel={sel} data={data} onClose={() => setSel(null)} />}
    </section>
  )
}

/** Badge compact « étape x/y » — sans dérouler les 14 étapes. */
function StageBadge({ idx, total }: { idx?: number; total: number }) {
  if (idx == null || total <= 0) return <span style={{ color: '#B8B2A8' }}>—</span>
  return (
    <span style={{ display: 'inline-flex', alignItems: 'center', gap: 4, fontSize: '11px', fontWeight: 700, background: '#F1ECE4', color: '#5C5950', borderRadius: 999, padding: '2px 9px', whiteSpace: 'nowrap' }}>
      {Math.min(idx + 1, total)}<span style={{ fontWeight: 400, color: '#8A847C' }}>/{total}</span>
    </span>
  )
}
/** Badge oui/non : les micro-modules demandés (questionnaires…) sont-ils remplis ? */
function ModulesBadge({ m }: { m?: { done: number; total: number } | null }) {
  if (!m || m.total === 0) return <span style={{ color: '#B8B2A8' }}>—</span>
  const ok = m.done >= m.total
  return (
    <span title={`${m.done}/${m.total} micro-module${m.total > 1 ? 's' : ''} rempli${m.done > 1 ? 's' : ''}`}
      style={{ display: 'inline-flex', alignItems: 'center', gap: 5, fontSize: '11px', fontWeight: 700, borderRadius: 999, padding: '2px 9px', whiteSpace: 'nowrap', background: ok ? '#E7F2EA' : '#FBEEEF', color: ok ? GREEN : RUBY, border: '1px solid ' + (ok ? 'rgba(26,102,41,.25)' : 'rgba(155,44,44,.25)') }}>
      {ok ? '✓ oui' : '✗ non'}<span style={{ fontWeight: 500, opacity: .75 }}>{m.done}/{m.total}</span>
    </span>
  )
}

function SectionTitle() {
  return (
    <div>
      <p style={{ fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: 0 }}>Par campagne</p>
      <h2 style={{ fontSize: '19px', fontWeight: 400, letterSpacing: '-.01em', margin: '3px 0 0' }}>📍 Analyse de localisation</h2>
    </div>
  )
}
function Kpi({ label, value }: { label: string; value: string }) {
  return (
    <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, padding: '13px 16px' }}>
      <div style={{ fontSize: '22px', fontWeight: 600, letterSpacing: '-.02em', color: '#232220' }}>{value}</div>
      <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 2 }}>{label}</div>
    </div>
  )
}
function HBars({ data, color }: { data: { label: string; value: number }[]; color: string }) {
  const max = Math.max(1, ...data.map((d) => d.value))
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 7 }}>
      {data.map((d, i) => (
        <div key={i} style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
          <span style={{ flex: '0 0 130px', fontSize: '12px', color: '#5C5950', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{d.label}</span>
          <div style={{ flex: 1, height: 9, borderRadius: 999, background: '#F1ECE4', overflow: 'hidden' }}>
            <div style={{ height: '100%', width: (d.value / max * 100) + '%', background: color, transition: 'width .35s ease' }} />
          </div>
          <span style={{ flex: '0 0 30px', textAlign: 'right', fontSize: '12px', fontWeight: 600, color: '#232220' }}>{d.value}</span>
        </div>
      ))}
    </div>
  )
}
function GeoEmpty() {
  return <div style={{ fontSize: '12.5px', color: '#B8B2A8', padding: '14px 4px', textAlign: 'center' }}>Aucune donnée avec ces filtres.</div>
}
