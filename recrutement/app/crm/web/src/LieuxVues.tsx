/**
 * « Candidats par emplacement » — deux lectures de la même source, au choix
 * par une bascule (décision client, oct. 2026, parmi cinq maquettes : « toggle
 * avec tableau et carte ») :
 *  - TABLEAU : une ligne par emplacement (statut, candidats en cours, leur
 *    répartition par phase, le plus avancé, dernier mouvement) et, dessous,
 *    ses candidats et leur parcours — dépliés d'office, un clic replie ;
 *  - CARTE : une VUE seule (aucun geste sur les candidats) — les emplacements
 *    à leur place (`lat`/`lng`), pastille = nombre de candidats en cours,
 *    couleur = phase du plus avancé, filtre par emplacement en badges.
 * Les lieux sont calculés dans App.tsx (`memeLieu` : opp_id, puis libellé,
 * puis ville) ; les gestes du lieu (Écrire, Archiver, Libérer) et la pastille
 * du questionnaire viennent d'App.tsx en props — un seul endroit pour chacun.
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import type { Candidate, Phase, Stage } from './data'
import type { GeocodeBilan } from './api'
import { bouge, clamp, phaseInk } from './data'
import { ParcoursLigne } from './ParcoursLigne'

const ACCENT = '#8D1D2C'
const INK = '#232220'
const MUT = '#8A847C'
const LIGNE = 'rgba(35,34,32,.1)'

export type Lieu = {
  id: number; name: string; city: string; type: string; bg: string; fg: string
  assigned: boolean; meta: string; lat?: number | null; lng?: number | null
  list: { c: Candidate; i: number }[]
}
type P = {
  lieux: Lieu[]; stages: Stage[]; phases: Phase[]
  onOuvrir: (i: number) => void; onEcrire: (l: Lieu) => void
  /** Badge de fraîcheur (colonne fixe de 26 px). */
  fresh: (c: Candidate) => React.ReactNode
  /** Pastille du micro-module de l'étape (colonne fixe de 24 px). */
  module: (c: Candidate) => React.ReactNode
  /** Gestes sur le lieu lui-même (Archiver / Libérer). */
  actions: (l: Lieu) => React.ReactNode
}

/* ---------- briques communes ---------- */

const phaseDe = (idx: number, phases: Phase[]): Phase | null => {
  let p: Phase | null = null
  for (const ph of phases) if (ph.start <= idx) p = ph
  return p
}
const ouverts = (l: Lieu) => l.list.filter((x) => !x.c.closed)
const enTete = (l: Lieu) => [...ouverts(l)].sort((a, b) => b.c.stageIdx - a.c.stageIdx)[0] ?? null
const jours = (c: Candidate) => { const t = bouge(c); return t ? Math.max(0, Math.floor((Date.now() - t) / 86400000)) : null }
const ilYaJ = (j: number | null) => j == null ? '—' : j <= 1 ? "aujourd'hui" : `il y a ${j} j`
/** En cours d'abord, du plus avancé au moins avancé ; les dossiers arrêtés ferment la liste. */
const ordre = (l: Lieu) => [...l.list].sort((a, b) => Number(!!a.c.closed) - Number(!!b.c.closed) || b.c.stageIdx - a.c.stageIdx)
const sousTitre = (c: Candidate, stages: Stage[]) => c.closed
  ? `Arrêté${c.closureReason ? ' — ' + c.closureReason : ''}${c.closedDate ? ' · ' + c.closedDate : ''}`
  : stages[clamp(c.stageIdx, stages.length)]?.name ?? ''

/** Répartition des candidats en cours d'un lieu, par phase. */
function BarrePhases({ l, phases }: { l: Lieu; phases: Phase[] }) {
  const o = ouverts(l)
  if (!o.length) return <span style={{ fontSize: 12, color: '#C7C1B6' }}>aucun candidat en cours</span>
  if (!phases.length) return <span style={{ fontSize: 12, color: MUT }}>{o.length} en cours</span>
  const parts = phases.map((ph) => ({ ph, n: o.filter((x) => phaseDe(x.c.stageIdx, phases) === ph).length })).filter((x) => x.n > 0)
  return (
    <div style={{ display: 'flex', height: 22, borderRadius: 6, overflow: 'hidden', gap: 2 }}>
      {parts.map(({ ph, n }) => (
        <span key={ph.name} title={`${ph.name} : ${n}`} style={{ flex: n, background: ph.color, color: phaseInk(ph.color), fontSize: 11, fontWeight: 700, display: 'flex', alignItems: 'center', justifyContent: 'center', minWidth: 24 }}>{n}</span>
      ))}
    </div>
  )
}

function Statut({ l, w = 130, className }: { l: Lieu; w?: number; className?: string }) {
  return <span title={l.type} className={className} style={{ flex: '0 0 auto', width: w, boxSizing: 'border-box', textAlign: 'center', fontSize: 11, fontWeight: 600, color: l.fg, background: l.bg, borderRadius: 6, padding: '3px 6px', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{l.type}</span>
}

/** « Écrire aux N » — N = dossiers EN COURS (le composeur écarte les arrêtés par défaut). */
function BoutonEcrire({ l, onEcrire, compact }: { l: Lieu; onEcrire: (l: Lieu) => void; compact?: boolean }) {
  const n = ouverts(l).length
  if (!n) return compact ? <span style={{ width: 34, flex: '0 0 auto' }} /> : null
  return (
    <button type="button" onClick={(e) => { e.stopPropagation(); onEcrire(l) }} title={`Écrire aux ${n} candidats en cours de ${l.name} — e-mail ou SMS. Les dossiers arrêtés sont écartés par défaut.`}
      style={compact
        ? { width: 34, height: 34, flex: '0 0 auto', border: '1px solid rgba(141,29,44,.25)', background: '#fff', color: ACCENT, borderRadius: 10, cursor: 'pointer', fontSize: 15 }
        : { border: 'none', background: ACCENT, color: '#fff', borderRadius: 999, padding: '8px 14px', fontSize: 12.5, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>
      {compact ? '✉' : `✉ Écrire aux ${n} candidat${n > 1 ? 's' : ''}`}
    </button>
  )
}

export function LegendePhases({ phases }: { phases: Phase[] }) {
  return (
    <span style={{ display: 'inline-flex', gap: 12, flexWrap: 'wrap' }}>
      {phases.map((ph) => <span key={ph.name} style={{ display: 'inline-flex', alignItems: 'center', gap: 5, fontSize: 11.5, color: MUT }}><span style={{ width: 10, height: 10, borderRadius: 3, background: ph.color }} />{ph.name}</span>)}
    </span>
  )
}

/** Un candidat dans un lieu : nom, parcours, pastille module, fraîcheur — colonnes fixes. */
function LigneCandidat({ c, i, stages, phases, onOuvrir, fresh, module }: { c: Candidate; i: number } & Pick<P, 'stages' | 'phases' | 'onOuvrir' | 'fresh' | 'module'>) {
  return (
    <div onClick={() => onOuvrir(i)} className="crm-ltab-cand"
      style={{ display: 'flex', alignItems: 'center', gap: 16, padding: '10px 12px', background: c.closed ? '#FBF1F2' : '#fff', border: `1px solid ${LIGNE}`, borderRadius: 12, marginTop: 7, cursor: 'pointer', boxShadow: c.closed ? `inset 3px 0 0 ${ACCENT}` : undefined }}>
      <span className="crm-ltab-cnom" style={{ width: 190, flex: '0 0 auto', minWidth: 0 }}>
        <span style={{ display: 'block', fontSize: 13.5, fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', color: c.closed ? ACCENT : INK, textDecoration: c.closed ? 'line-through' : undefined }}>{c.name}</span>
        <span style={{ display: 'block', fontSize: 11.5, color: c.closed ? ACCENT : MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{sousTitre(c, stages)}</span>
      </span>
      <span className="crm-ltab-cligne" style={{ flex: 1, minWidth: 0, opacity: c.closed ? 0.5 : 1 }}><ParcoursLigne c={c} stages={stages} phases={phases} /></span>
      <span style={{ width: 24, flex: '0 0 auto', display: 'inline-flex', justifyContent: 'center' }}>{module(c)}</span>
      <span style={{ width: 26, flex: '0 0 auto', display: 'inline-flex', justifyContent: 'center' }}>{fresh(c)}</span>
    </div>
  )
}

/* ---------- Tableau : une ligne par emplacement, dépliable ---------- */

export function VueTableau({ lieux, stages, phases, onOuvrir, onEcrire, fresh, module, actions }: P) {
  // Dépliés D'OFFICE dès qu'un lieu a des candidats (client : « je n'ai plus de
  // candidats » — repliés, le tableau ne montrait plus personne) ; un clic replie.
  // Seul l'écart au défaut est retenu : un lieu qui gagne son premier candidat
  // s'ouvre de lui-même.
  const [bascules, setBascules] = useState<Record<number, boolean>>({})
  const estOuvert = (l: Lieu) => bascules[l.id] ?? l.list.length > 0
  const N = stages.length
  const th: React.CSSProperties = { fontSize: 10.5, letterSpacing: '.12em', textTransform: 'uppercase', color: MUT, fontWeight: 700 }
  // Les lieux où il se passe le plus en tête : c'est là qu'on vient regarder.
  const tries = [...lieux].sort((a, b) => ouverts(b).length - ouverts(a).length || a.name.localeCompare(b.name, 'fr'))
  const basculer = (l: Lieu) => setBascules((b) => ({ ...b, [l.id]: !estOuvert(l) }))
  const avecCandidats = tries.filter((l) => l.list.length > 0)
  const toutOuvert = avecCandidats.length > 0 && avecCandidats.every(estOuvert)
  const toutBasculer = () => setBascules(Object.fromEntries(tries.map((l) => [l.id, !toutOuvert && l.list.length > 0])))
  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginBottom: 8 }}>
        {avecCandidats.length > 0 && <button type="button" onClick={toutBasculer} style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontSize: 12.5, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>{toutOuvert ? '▴ Replier les candidats' : '▾ Voir tous les candidats'}</button>}
        <span style={{ flex: 1 }} />
        {phases.length > 0 && <LegendePhases phases={phases} />}
      </div>
      <div style={{ background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 16, overflow: 'hidden' }}>
        {/* Colonnes de largeur FIXE (règle client) : statut, nombre, « plus
            avancé », mouvement et boutons restent alignés d'une ligne à l'autre. */}
        <div className="crm-ltab-tete" style={{ display: 'flex', alignItems: 'center', gap: 14, padding: '11px 18px', borderBottom: `1px solid ${LIGNE}`, background: '#FBF9F5' }}>
          <span style={{ ...th, flex: '1 1 220px' }}>Emplacement</span>
          <span style={{ ...th, width: 130 }}>Statut</span>
          <span style={{ ...th, width: 70, textAlign: 'center' }}>En cours</span>
          <span style={{ ...th, flex: '1 1 220px' }}>Candidats par phase</span>
          <span style={{ ...th, width: 200 }}>Le plus avancé</span>
          <span style={{ ...th, width: 96 }}>Mouvement</span>
          <span style={{ width: 34 + 20 + 14 }} />
        </div>
        {tries.map((l) => {
          const tete = enTete(l)
          const dernier = l.list.filter((x) => !x.c.closed).map((x) => jours(x.c)).filter((j): j is number => j != null).sort((a, b) => a - b)[0] ?? null
          const ouvert = estOuvert(l)
          return (
            <div key={l.id} style={{ borderBottom: `1px solid ${LIGNE}` }}>
              <div className="crm-ltab-row" onClick={() => basculer(l)} role="button" tabIndex={0} aria-expanded={ouvert}
                onKeyDown={(e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); basculer(l) } }}
                style={{ display: 'flex', alignItems: 'center', gap: 14, padding: '13px 18px', cursor: 'pointer', background: ouvert ? '#FBF6F7' : undefined }}>
                <span className="crm-ltab-nom" style={{ flex: '1 1 220px', minWidth: 0 }}>
                  <span style={{ display: 'block', fontSize: 14, fontWeight: 600, color: INK, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{l.name}</span>
                  {l.meta && !l.assigned && <span style={{ display: 'block', fontSize: 11.5, color: '#B8B2A8', marginTop: 2 }}>{l.meta}</span>}
                </span>
                <Statut l={l} className="crm-ltab-statut" />
                <span title="Candidats en cours" className="crm-ltab-nb" style={{ width: 70, flex: '0 0 auto', textAlign: 'center', fontSize: 20, fontWeight: 600, color: INK }}>{ouverts(l).length}</span>
                <span className="crm-ltab-phases" style={{ flex: '1 1 220px', minWidth: 0 }}><BarrePhases l={l} phases={phases} /></span>
                <span className="crm-ltab-tetec" style={{ width: 200, flex: '0 0 auto', minWidth: 0 }}>
                  {tete ? <>
                    <span style={{ display: 'block', fontSize: 13, fontWeight: 600, color: INK, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{tete.c.name}</span>
                    <span style={{ display: 'block', fontSize: 11.5, color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>Étape {clamp(tete.c.stageIdx, N) + 1}/{N} · {stages[clamp(tete.c.stageIdx, N)]?.name}</span>
                  </> : <span style={{ fontSize: 12, color: '#C7C1B6' }}>—</span>}
                </span>
                <span className="crm-ltab-mvt" title="Dernier mouvement d'un candidat en cours" style={{ width: 96, flex: '0 0 auto', fontSize: 12, color: dernier != null && dernier > 14 ? '#B4690E' : '#5C5950' }}>{ilYaJ(dernier)}</span>
                <BoutonEcrire l={l} onEcrire={onEcrire} compact />
                <span aria-hidden className="crm-ltab-chev" style={{ width: 20, flex: '0 0 auto', color: '#B8B2A8', transform: ouvert ? 'rotate(90deg)' : undefined, transition: 'transform .15s' }}>▸</span>
              </div>
              {ouvert && (
                <div className="crm-ltab-detail" style={{ padding: '2px 18px 14px 34px', background: '#FBF6F7' }}>
                  {ordre(l).map(({ c, i }) => <LigneCandidat key={i} c={c} i={i} stages={stages} phases={phases} onOuvrir={onOuvrir} fresh={fresh} module={module} />)}
                  {l.list.length === 0 && <div style={{ fontSize: 12.5, color: '#B8B2A8', padding: '10px 2px 2px' }}>Aucun candidat positionné.</div>}
                  <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginTop: 12, flexWrap: 'wrap' }}>
                    <BoutonEcrire l={l} onEcrire={onEcrire} />
                    <span style={{ flex: 1 }} />
                    {actions(l)}
                  </div>
                </div>
              )}
            </div>
          )
        })}
      </div>
    </div>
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
 * de la carte, avec badges distribués, emplacement filtre ») : les candidats se
 * suivent dans le Tableau ; ici on voit OÙ ils sont. Au-dessus, le filtre par
 * emplacement en badges répartis sur toute la largeur (comme le filtre Lieu du
 * Parcours) ; un badge — ou une pastille — isole l'emplacement et zoome dessus,
 * le recliquer revient à tous.
 */
export function VueCarte({ lieux, phases, onLocaliser }: Pick<P, 'lieux' | 'phases'> & {
  /** Situe (et enregistre) les emplacements sans coordonnées, puis rafraîchit les lieux. */
  onLocaliser?: () => Promise<GeocodeBilan | null>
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
      <div style={{ borderRadius: 16, overflow: 'hidden', border: `1px solid ${LIGNE}`, position: 'relative' }}>
        <div ref={ref} style={{ height: 600, width: '100%' }} />
        <div style={{ position: 'absolute', left: 12, bottom: 12, right: 12, zIndex: 500, display: 'flex', justifyContent: 'flex-start', pointerEvents: 'none' }}>
          <div style={{ background: 'rgba(255,255,255,.94)', borderRadius: 10, padding: '7px 10px', fontSize: 11.5, color: MUT, lineHeight: 1.5 }}>
            Chiffre = candidats en cours · couleur = phase du plus avancé{phases.length > 0 && <> · <LegendePhases phases={phases} /></>}
            {loc?.enCours && <div style={{ color: INK, fontWeight: 600 }}>📍 Localisation des emplacements sur la carte…{loc.trouves ? ` ${loc.trouves} placé${loc.trouves > 1 ? 's' : ''}` : ''}</div>}
            {!loc?.enCours && loc?.erreur && <div style={{ color: '#9B2C2C' }}>La localisation automatique n'a pas répondu — réessayez plus tard.</div>}
            {!loc?.enCours && sansGps.length > 0 && <div style={{ color: '#B4690E' }}>Pas sur la carte : {sansGps.map((l) => l.name).join(', ')} — {loc && !loc.erreur ? 'introuvables : ajoutez ou corrigez le code postal' : 'coordonnées manquantes'} dans « Gérer les emplacements » (« 📍 Localiser par le code postal »).</div>}
          </div>
        </div>
      </div>
    </div>
  )
}
