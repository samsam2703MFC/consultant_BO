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
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import type { Candidate, Phase } from './data'
import type { GeocodeBilan } from './api'
import { phaseInk } from './data'

const ACCENT = '#8D1D2C'
const INK = '#232220'
const MUT = '#8A847C'
const LIGNE = 'rgba(35,34,32,.1)'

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
const ouverts = (l: Lieu) => l.list.filter((x) => !x.c.closed)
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
  const [sel, setSel] = useState<number | null>(null)
  const places = useMemo(() => lieux.filter((l) => l.lat != null && l.lng != null), [lieux])
  const sansGps = lieux.filter((l) => l.lat == null || l.lng == null)
  const visibles = sel == null ? places : places.filter((l) => l.id === sel)
  const cadre = `${sel ?? '*'}|` + visibles.map((l) => `${l.id}:${l.lat}:${l.lng}`).join('|')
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
    calque.current = L.layerGroup().addTo(carte.current)
    return () => { carte.current?.remove(); carte.current = null; calque.current = null }
  }, [])
  // Cadrage : tous les lieux, ou le lieu filtré (zoom sur sa commune).
  useEffect(() => {
    if (!carte.current) return
    if (sel != null && visibles.length === 1) carte.current.setView([Number(visibles[0].lat), Number(visibles[0].lng)], 12)
    else if (visibles.length) carte.current.fitBounds(L.latLngBounds(visibles.map((l) => [Number(l.lat), Number(l.lng)] as [number, number])).pad(0.04))
    else carte.current.setView([50.6, 4.6], 8)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [cadre])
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
        html: `<div style="width:${t}px;height:${t}px;border-radius:50%;background:${col};color:${phaseInk(col)};display:flex;align-items:center;justify-content:center;font:700 13px Gotham,system-ui,sans-serif;border:3px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,.25);cursor:pointer">${n}</div>`,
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
    ...[...lieux].sort((a, b) => a.name.localeCompare(b.name, 'fr')).map((l) => ({ id: l.id, nom: l.name, n: ouverts(l).length, horsCarte: l.lat == null || l.lng == null })),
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
              style={{ display: 'flex', alignItems: 'center', gap: 6, minWidth: 0, border: `1px ${b.horsCarte ? 'dashed' : 'solid'} ` + (on ? ACCENT : 'rgba(35,34,32,.14)'), background: on ? ACCENT : '#fff', color: on ? '#fff' : b.horsCarte ? '#B8B2A8' : '#3A3833', borderRadius: 9, padding: '6px 9px', fontSize: 12, fontWeight: 600, cursor: b.horsCarte ? 'default' : 'pointer', fontFamily: 'inherit', textAlign: 'left' }}>
              <span style={{ flex: '1 1 auto', minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{b.nom}</span>
              <span style={{ flex: '0 0 auto', minWidth: 22, textAlign: 'center', fontSize: 11, fontWeight: 700, background: on ? 'rgba(255,255,255,.22)' : '#F1ECE4', color: on ? '#fff' : '#8A847C', borderRadius: 6, padding: '1px 6px' }}>{b.n}</span>
            </button>
          )
        })}
      </div>
      {(() => {
        const l = sel == null ? null : lieux.find((x) => x.id === sel)
        if (!l || !onVoir) return null
        const n = ouverts(l).length
        return (
          <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', margin: '-2px 0 12px' }}>
            <span style={{ fontSize: 13, color: MUT }}>{l.name} · {n ? `${n} parcours en cours` : 'aucun parcours en cours'}</span>
            {n > 0 && <button type="button" onClick={() => onVoir(l)}
              style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontSize: 13, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>Voir {n > 1 ? `ces ${n} candidats` : 'ce candidat'} dans le Parcours →</button>}
          </div>
        )
      })()}
      <div style={{ borderRadius: 16, overflow: 'hidden', border: `1px solid ${LIGNE}`, position: 'relative' }}>
        <div ref={ref} style={{ height: 600, width: '100%' }} />
        <div style={{ position: 'absolute', left: 12, bottom: 12, right: 12, zIndex: 500, display: 'flex', justifyContent: 'flex-start', pointerEvents: 'none' }}>
          <div style={{ background: 'rgba(255,255,255,.94)', borderRadius: 10, padding: '7px 10px', fontSize: 11.5, color: MUT, lineHeight: 1.5 }}>
            Chiffre = parcours en cours (comme le Parcours) · couleur = phase du plus avancé{phases.length > 0 && <> · <LegendePhases phases={phases} /></>}
            {loc?.enCours && <div style={{ color: INK, fontWeight: 600 }}>📍 Localisation des emplacements sur la carte…{loc.trouves ? ` ${loc.trouves} placé${loc.trouves > 1 ? 's' : ''}` : ''}</div>}
            {!loc?.enCours && loc?.erreur && <div style={{ color: '#9B2C2C' }}>La localisation automatique n'a pas répondu — réessayez plus tard.</div>}
            {!loc?.enCours && sansGps.length > 0 && <div style={{ color: '#B4690E' }}>Pas sur la carte : {sansGps.map((l) => l.name).join(', ')} — {loc && !loc.erreur ? 'introuvables : ajoutez ou corrigez le code postal' : 'coordonnées manquantes'} dans « Gérer les emplacements » (« 📍 Localiser par le code postal »).</div>}
          </div>
        </div>
      </div>
    </div>
  )
}
