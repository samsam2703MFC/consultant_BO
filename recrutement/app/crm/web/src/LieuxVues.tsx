/**
 * « Carte des emplacements » (Emplacements → première vue) — une VUE seule :
 * les emplacements à leur place (`lat`/`lng`), pastille = nombre de parcours
 * en cours, couleur = phase du plus avancé, filtre par emplacement en badges.
 *
 * Décision client (oct. 2026, proposition A parmi quatre) : UNE seule liste de
 * candidats dans le CRM, le Parcours. L'ancien tableau « Candidats par
 * emplacement » (et avant lui les tuiles) listait les mêmes personnes une
 * seconde fois ; il a été retiré — ne pas le recréer. Les candidats d'un lieu
 * se voient dans le Parcours, badge du lieu ; « Voir dans le Parcours » y mène.
 * Les lieux sont calculés dans App.tsx avec la MÊME clé que le filtre Lieu du
 * Parcours (`lieuDe`) : les deux écrans annoncent les mêmes nombres.
 *
 * Zones de chalandise (client, oct. 2026 : « afficher les zones sur la carte des
 * emplacements ») : la zone de chaque lieu (Gérer les emplacements → Éditer) est
 * dessinée sous ses pastilles — une seule couleur, le nom au survol ; un lieu isolé
 * montre ses codes postaux et grise les zones des autres. Lecture seule.
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import type { Candidate, Phase } from './data'
import { listZones, type GeocodeBilan, type ZoneLieu } from './api'
import { estFerme, phaseInk } from './data'
import { chargerContours, contoursCharges, bordZone, type Contour } from './contoursCp'
import { useTableCp } from './cpBelgique'

const ACCENT = '#8D1D2C'
const INK = '#1C1A17'
const MUT = '#7A736A'
const LIGNE = 'rgba(34,34,34,.1)'

/** Un emplacement et ses parcours EN COURS (même règle que le Parcours). */
export type Lieu = {
  id: number; name: string; lat?: number | null; lng?: number | null
  list: { c: Candidate; i: number }[]
}

const phaseDe = (idx: number, phases: Phase[]): Phase | null => {
  let p: Phase | null = null
  for (const ph of phases) if (ph.start <= idx) p = ph
  return p
}
const ouverts = (l: Lieu) => l.list.filter((x) => !estFerme(x.c))
const enTete = (l: Lieu) => [...ouverts(l)].sort((a, b) => b.c.stageIdx - a.c.stageIdx)[0] ?? null

export function LegendePhases({ phases }: { phases: Phase[] }) {
  return (
    <span style={{ display: 'inline-flex', gap: 12, flexWrap: 'wrap' }}>
      {phases.map((ph) => <span key={ph.name} style={{ display: 'inline-flex', alignItems: 'center', gap: 5, fontSize: 11.5, color: MUT }}><span style={{ width: 10, height: 10, borderRadius: 3, background: ph.color }} />{ph.name}</span>)}
    </span>
  )
}

/* ---------- Carte : une vue, filtrée par emplacement ---------- */

/** « 4 en cours · Précontrat 3 · Contrat 1 » — ce que dit une pastille au survol. */
const resumeLieu = (l: Lieu, phases: Phase[]) => {
  const o = ouverts(l)
  const parts = phases.map((ph) => ({ ph, n: o.filter((x) => phaseDe(x.c.stageIdx, phases) === ph).length })).filter((x) => x.n > 0)
  return `${o.length} en cours${parts.length ? ' · ' + parts.map((x) => `${x.ph.name} ${x.n}`).join(' · ') : ''}`
}
const CLE_ZONES = 'atelierby.crm.carteZones'
const lireVoirZones = () => { try { return localStorage.getItem(CLE_ZONES) !== '0' } catch { return true } }
const nCp = (n: number) => `${n} ${n > 1 ? 'codes postaux' : 'code postal'}`
const echappe = (t: string) => t.replace(/[<>&"]/g, (ch) => ({ '<': '&lt;', '>': '&gt;', '&': '&amp;', '"': '&quot;' })[ch] as string)

/**
 * Carte SEULE (demande client : « pas d'édition de candidat, seulement une vue
 * de la carte, avec badges distribués, emplacement filtre ») : ici on voit OÙ
 * sont les candidats ; on les suit dans le Parcours. Au-dessus, le filtre par
 * emplacement en badges répartis sur toute la largeur (comme le filtre Lieu du
 * Parcours) ; un badge — ou une pastille — isole l'emplacement et zoome dessus,
 * le recliquer revient à tous. Un lieu isolé propose « Voir dans le Parcours ».
 */
export function VueCarte({ lieux, phases, onLocaliser, onVoir }: {
  lieux: Lieu[]; phases: Phase[]
  /** Situe (et enregistre) les emplacements sans coordonnées, puis rafraîchit les lieux. */
  onLocaliser?: () => Promise<GeocodeBilan | null>
  /** Ouvre le Parcours filtré sur ce lieu (même clé, mêmes nombres). */
  onVoir?: (l: Lieu) => void
}) {
  const ref = useRef<HTMLDivElement>(null)
  const carte = useRef<L.Map | null>(null)
  const calque = useRef<L.LayerGroup | null>(null)
  const calqueZones = useRef<L.LayerGroup | null>(null)
  const [sel, setSel] = useState<number | null>(null)
  // Zones de chalandise : lues une fois ; les contours des codes postaux à la demande.
  const [zones, setZones] = useState<ZoneLieu[] | null | 'ko'>(null)
  const [geo, setGeo] = useState<Contour[] | null>(contoursCharges)
  const [geoKo, setGeoKo] = useState(false)
  const [voirZones, setVoirZones] = useState(lireVoirZones)
  const table = useTableCp()
  useEffect(() => { void listZones().then((z) => setZones(z ?? 'ko')) }, [])
  const zoneDe = useMemo(() => {
    const m = new Map<number, ZoneLieu>()
    if (Array.isArray(zones)) for (const z of zones) if (z.cps.length) m.set(z.oppId, z)
    return m
  }, [zones])
  const avecZone = lieux.filter((l) => zoneDe.has(l.id))
  const montrer = voirZones && avecZone.length > 0
  useEffect(() => { if (montrer && !geo && !geoKo) void chargerContours().then(setGeo).catch(() => setGeoKo(true)) }, [montrer, geo, geoKo])
  const parCp = useMemo(() => new Map((geo ?? []).map((c) => [c.cp, c])), [geo])
  const contoursDe = (id: number) => (zoneDe.get(id)?.cps ?? []).map((x) => parCp.get(x.cp)).filter((x): x is Contour => !!x)
  const dessine = montrer && !!geo
  const basculerZones = () => setVoirZones((v) => { try { localStorage.setItem(CLE_ZONES, v ? '0' : '1') } catch { /* poste sans stockage */ } return !v })

  const places = useMemo(() => lieux.filter((l) => l.lat != null && l.lng != null), [lieux])
  const sansGps = lieux.filter((l) => (l.lat == null || l.lng == null) && !(dessine && zoneDe.has(l.id)))
  const visibles = sel == null ? places : places.filter((l) => l.id === sel)
  const zonesVues = dessine ? avecZone.filter((l) => sel == null || l.id === sel) : []
  const cadre = `${sel ?? '*'}|` + visibles.map((l) => `${l.id}:${l.lat}:${l.lng}`).join('|') + '|' + zonesVues.map((l) => `${l.id}:${zoneDe.get(l.id)?.cps.length}`).join('|')
  // Les emplacements sans coordonnées sont situés d'office à l'ouverture de la
  // carte, PAR LEUR CODE POSTAL (demande client), à défaut leur ville —
  // OpenStreetMap, sans clé : la recherche Google de « Gérer les emplacements »
  // exige une clé que le CRM n'a pas toujours. Une fois par ouverture ;
  // passages enchaînés tant que le serveur en a encore à situer.
  const [loc, setLoc] = useState<{ enCours: boolean; trouves: number; introuvables: string[]; erreur?: boolean } | null>(null)
  const lance = useRef(false)
  useEffect(() => {
    if (lance.current || !onLocaliser || !sansGps.length) return
    lance.current = true
    void (async () => {
      setLoc({ enCours: true, trouves: 0, introuvables: [] })
      let trouves = 0; let introuvables: string[] = []
      for (let passe = 0; passe < 8; passe++) {
        const r = await onLocaliser()
        if (!r || !r.ok) { setLoc({ enCours: false, trouves, introuvables, erreur: true }); return }
        trouves += r.trouves.length; introuvables = r.introuvables
        setLoc({ enCours: r.pending > 0, trouves, introuvables })
        if (r.pending <= 0) return
      }
      setLoc((x) => x && { ...x, enCours: false })
    })()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])
  useEffect(() => {
    if (!ref.current || carte.current) return
    carte.current = L.map(ref.current, { scrollWheelZoom: false })
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18, attribution: '© OpenStreetMap' }).addTo(carte.current)
    calqueZones.current = L.layerGroup().addTo(carte.current)
    calque.current = L.layerGroup().addTo(carte.current)
    // La mise en page (barre du lieu choisi, téléphone) change la taille du cadre : Leaflet doit la relire.
    const obs = new ResizeObserver(() => carte.current?.invalidateSize())
    obs.observe(ref.current)
    return () => { obs.disconnect(); carte.current?.remove(); carte.current = null; calque.current = null; calqueZones.current = null }
  }, [])
  // Cadrage : tous les lieux (et leurs zones), ou le lieu filtré — sa zone, sinon sa commune.
  useEffect(() => {
    if (!carte.current) return
    carte.current.invalidateSize()
    const pts: [number, number][] = visibles.map((l) => [Number(l.lat), Number(l.lng)])
    for (const l of zonesVues) for (const seg of bordZone(contoursDe(l.id))) pts.push(...seg)
    if (sel != null && visibles.length === 1 && !zonesVues.length) carte.current.setView(pts[0], 12)
    else if (pts.length) carte.current.fitBounds(L.latLngBounds(pts).pad(sel != null ? 0.08 : 0.04))
    else carte.current.setView([50.6, 4.6], 8)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [cadre])
  // Zones de chalandise, sous les pastilles. Tous les lieux : chaque zone en bordeaux.
  // Un lieu isolé : sa zone plus marquée avec ses codes postaux, les autres en gris.
  useEffect(() => {
    const g = calqueZones.current
    if (!g) return
    g.clearLayers()
    if (!dessine) return
    for (const l of avecZone) {
      const z = zoneDe.get(l.id)!
      const liste = contoursDe(l.id)
      if (!liste.length) continue
      const isole = sel === l.id
      const actif = sel == null || isole
      const col = actif ? ACCENT : '#7A736A'
      const resume = `Zone « ${l.name} » · ${nCp(liste.length)}${z.exclusif ? ' · territoire exclusif' : ''}`
      for (const c of liste) {
        const info = table?.get(c.cp)
        L.geoJSON(c.feature, { style: { color: col, weight: 0.6, opacity: 0.35, fillColor: col, fillOpacity: isole ? 0.3 : actif ? 0.2 : 0.1 } })
          .bindTooltip(`<b>${c.cp}${info ? ' ' + echappe(info.commune) : ''}</b><br>${echappe(resume)}`, { sticky: true })
          .on('click', () => setSel((s) => (s === l.id ? null : l.id)))
          .addTo(g)
        if (isole) g.addLayer(L.tooltip({ permanent: true, direction: 'center', className: 'crm-zone-cpl', interactive: false }).setLatLng([c.lat, c.lng]).setContent(c.cp))
      }
      g.addLayer(L.polyline(bordZone(liste), { color: col, weight: actif ? 2 : 1.4, opacity: actif ? 0.85 : 0.6, dashArray: z.exclusif ? undefined : '6 5', interactive: false }))
      if (sel != null && !isole) {
        const lat = liste.reduce((n, c) => n + c.lat, 0) / liste.length, lng = liste.reduce((n, c) => n + c.lng, 0) / liste.length
        g.addLayer(L.tooltip({ permanent: true, direction: 'center', className: 'crm-zone-lab', interactive: false }).setLatLng([lat, lng]).setContent(echappe(l.name)))
      }
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [sel, dessine, geo, zones, table, lieux])
  useEffect(() => {
    if (!calque.current) return
    calque.current.clearLayers()
    for (const l of visibles) {
      const n = ouverts(l).length
      const tete = enTete(l)
      const col = tete ? (phaseDe(tete.c.stageIdx, phases)?.color ?? ACCENT) : '#B8B2A8'
      const t = 30 + Math.min(n, 8) * 3
      const icon = L.divIcon({
        className: '', iconSize: [t, t], iconAnchor: [t / 2, t / 2],
        html: `<div style="width:${t}px;height:${t}px;border-radius:50%;background:${col};color:${phaseInk(col)};display:flex;align-items:center;justify-content:center;font:600 13px 'Gotham UI',system-ui,sans-serif;border:3px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,.25);cursor:pointer">${n}</div>`,
      })
      // Lieu filtré : son nom reste affiché ; sinon au survol.
      L.marker([Number(l.lat), Number(l.lng)], { icon })
        .on('click', () => setSel((s) => (s === l.id ? null : l.id)))
        .bindTooltip(`<b>${echappe(l.name)}</b><br>${echappe(resumeLieu(l, phases))}`, { direction: 'top', offset: [0, -t / 2], permanent: sel === l.id })
        .addTo(calque.current)
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [cadre, phases, lieux])

  const total = lieux.reduce((n, l) => n + ouverts(l).length, 0)
  const badges: { id: number | null; nom: string; n: number; horsCarte: boolean }[] = [
    { id: null, nom: 'Tous les lieux', n: total, horsCarte: false },
    ...[...lieux].sort((a, b) => a.name.localeCompare(b.name, 'fr')).map((l) => ({ id: l.id, nom: l.name, n: ouverts(l).length, horsCarte: (l.lat == null || l.lng == null) && !(dessine && zoneDe.has(l.id)) })),
  ]
  return (
    <div>
      {/* Filtre par emplacement : badges en grille sur toute la largeur —
          colonnes égales, compteur dans sa propre case (règle des badges). */}
      <div role="group" aria-label="Filtrer par emplacement" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(160px, 1fr))', gap: 6, marginBottom: 12 }}>
        {badges.map((b) => {
          const on = sel === b.id
          return (
            <button key={b.id ?? '*'} type="button" aria-pressed={on} disabled={b.horsCarte}
              onClick={() => setSel(on && b.id != null ? null : b.id)}
              title={b.horsCarte ? `${b.nom} — pas encore sur la carte (code postal à compléter dans « Gérer les emplacements »)` : b.id == null ? 'Voir tous les emplacements' : `Voir ${b.nom} sur la carte`}
              style={{ display: 'flex', alignItems: 'center', gap: 6, minWidth: 0, border: `1px ${b.horsCarte ? 'dashed' : 'solid'} ` + (on ? ACCENT : b.horsCarte ? '#B8B2A8' : 'transparent'), background: on ? ACCENT : '#EDE7DE', color: on ? '#fff' : b.horsCarte ? '#B8B2A8' : '#5C5852', borderRadius: 8, padding: '6px 9px', fontSize: 12, fontWeight: 400, cursor: b.horsCarte ? 'default' : 'pointer', fontFamily: 'inherit', textAlign: 'left' }}>
              <span style={{ flex: '1 1 auto', minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{b.nom}</span>
              <span style={{ flex: '0 0 auto', minWidth: 22, textAlign: 'center', fontSize: 11, fontWeight: 400, background: on ? 'rgba(255,255,255,.22)' : '#fff', color: on ? '#fff' : '#7A736A', borderRadius: 8, padding: '1px 6px' }}>{b.n}</span>
            </button>
          )
        })}
      </div>
      {(() => {
        const l = sel == null ? null : lieux.find((x) => x.id === sel)
        const z = l ? zoneDe.get(l.id) : undefined
        const n = l ? ouverts(l).length : 0
        if (!l && !avecZone.length && zones !== 'ko') return null
        return (
          <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', margin: '-2px 0 12px' }}>
            {l && <span style={{ fontSize: 13, color: MUT }}>{l.name} · {n ? `${n} parcours en cours` : 'aucun parcours en cours'}{z && ` · zone de chalandise : ${nCp(z.cps.length)}${z.exclusif ? ', exclusive' : ''}`}</span>}
            {l && onVoir && n > 0 && <button type="button" onClick={() => onVoir(l)}
              style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontSize: 13, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>Voir {n > 1 ? `ces ${n} candidats` : 'ce candidat'} dans le Parcours →</button>}
            <span style={{ flex: 1 }} />
            {zones === 'ko' && <span style={{ fontSize: 12.5, color: '#9B2C2C' }}>⚠ Les zones de chalandise n'ont pas pu être lues — rechargez la page.</span>}
            {avecZone.length > 0 && (
              <button type="button" aria-pressed={voirZones} onClick={basculerZones}
                title={voirZones ? 'Masquer les zones de chalandise' : 'Afficher les zones de chalandise (Gérer les emplacements → Éditer)'}
                style={{ display: 'inline-flex', alignItems: 'center', gap: 6, border: '1px solid transparent', background: voirZones ? ACCENT : '#EDE7DE', color: voirZones ? '#fff' : '#1C1A17', borderRadius: 8, padding: '6px 10px', fontSize: 12, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>
                🗺 Zones de chalandise
                <span style={{ minWidth: 22, textAlign: 'center', fontSize: 11, fontWeight: 400, background: voirZones ? 'rgba(255,255,255,.22)' : '#fff', color: voirZones ? '#fff' : '#7A736A', borderRadius: 8, padding: '1px 6px' }}>{avecZone.length}</span>
              </button>
            )}
          </div>
        )
      })()}
      <div style={{ borderRadius: 12, overflow: 'hidden', border: `1px solid ${LIGNE}`, position: 'relative' }}>
        <div ref={ref} style={{ height: 600, width: '100%' }} />
        <div style={{ position: 'absolute', left: 12, bottom: 12, right: 12, zIndex: 500, display: 'flex', justifyContent: 'flex-start', pointerEvents: 'none' }}>
          <div style={{ background: 'rgba(255,255,255,.94)', borderRadius: 10, padding: '7px 10px', fontSize: 11.5, color: MUT, lineHeight: 1.5 }}>
            Chiffre = parcours en cours · couleur = phase du plus avancé{phases.length > 0 && <> · <LegendePhases phases={phases} /></>}
            {dessine && (
              <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap', marginTop: 2 }}>
                <span style={{ display: 'inline-flex', alignItems: 'center', gap: 5 }}><span style={{ width: 12, height: 10, borderRadius: 3, background: 'rgba(141,29,44,.22)', border: `2px solid ${ACCENT}`, boxSizing: 'border-box' }} />Zone de chalandise</span>
                {zonesVues.some((l) => !zoneDe.get(l.id)?.exclusif) && <span style={{ display: 'inline-flex', alignItems: 'center', gap: 5 }}><span style={{ width: 12, height: 10, borderRadius: 3, background: 'rgba(141,29,44,.22)', border: `2px dashed ${ACCENT}`, boxSizing: 'border-box' }} />non exclusive</span>}
              </div>
            )}
            {montrer && geoKo && <div style={{ color: '#9B2C2C' }}>⚠ Les contours des codes postaux n'ont pas pu être chargés — rechargez la page.</div>}
            {loc?.enCours && <div style={{ color: INK, fontWeight: 400 }}>📍 Localisation des emplacements sur la carte…{loc.trouves ? ` ${loc.trouves} placé${loc.trouves > 1 ? 's' : ''}` : ''}</div>}
            {!loc?.enCours && loc?.erreur && <div style={{ color: '#9B2C2C' }}>La localisation automatique n'a pas répondu — réessayez plus tard.</div>}
            {!loc?.enCours && sansGps.length > 0 && <div style={{ color: '#B4690E' }}>Pas sur la carte : {sansGps.map((l) => l.name).join(', ')} — {loc && !loc.erreur ? 'introuvables : ajoutez ou corrigez le code postal' : 'coordonnées manquantes'}.</div>}
          </div>
        </div>
      </div>
    </div>
  )
}
