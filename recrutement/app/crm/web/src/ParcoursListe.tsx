/**
 * Liste du Parcours — UNE ligne par candidat, colonnes alignées, rangées par
 * EMPLACEMENT dans des sections dépliables (client, oct. 2026 : « comme le A,
 * avec des drop lists par emplacement et une sélection rapide en badges
 * au-dessus »). Les badges de lieu, au-dessus (App.tsx), restent le filtre :
 * un clic n'affiche plus que la section de ce lieu.
 *
 * Avant : une carte haute par candidat (bande de phase + 14 pastilles + phrase)
 * — six dossiers par écran. Ici, une ligne de ~46 px. L'avancement garde son
 * langage (vert franchi · ruby en cours · gris à venir) dans une barre de 14
 * segments ; la phase se lit à la couleur du badge « 3/14 ».
 *
 * « À traiter » n'est PAS rangé par lieu : c'est une file de travail, son ordre
 * (nouveaux, rappels, blocages, e-mails manquants) passe avant le lieu.
 * Colonnes de largeur FIXE (règle client) : motif 84 · questionnaire 26 ·
 * fraîcheur 26 · étape 46 · avancement 126 · immobile 56 · rappel 118.
 * Sous 900 px la ligne se replie sur deux rangs (`.crm-pl-*`, styles.css).
 */
import { useState } from 'react'
import type { Candidate, MotifATraiter, Phase, Stage } from './data'
import { bouge, clamp, phaseInk } from './data'

const ACCENT = '#8D1D2C'
const INK = '#232220'
const MUT = '#8A847C'
const LIGNE = 'rgba(35,34,32,.1)'
const SANS_LIEU = '\u0000sans-lieu'

export type LigneParcours = { c: Candidate; idx: number; motif: MotifATraiter | null }

type Props = {
  lignes: LigneParcours[]
  /** Ranger par emplacement (faux pour « À traiter » : l'ordre des motifs prime). */
  grouper: boolean
  lieuDe: (c: Candidate) => { k: string; label: string }
  stages: Stage[]; phases: Phase[]; horloge: number
  onOuvrir: (idx: number) => void
  onEcrire: (titre: string, fiches: Candidate[]) => void
  /** Badge « À traiter » (colonne de 84 px), vide sans motif. */
  motif: (l: LigneParcours) => React.ReactNode
  /** Pastille du questionnaire de l'étape (26 px). */
  quest: (c: Candidate) => React.ReactNode
  /** Badge de fraîcheur (26 px). */
  fresh: (c: Candidate) => React.ReactNode
  rappel: (c: Candidate) => { dueAt: string; reason: string } | undefined
  /** Petite ligne sous le nom (origine d'un nouveau lead, motif d'arrêt, lieu). */
  sousTitre: (l: LigneParcours) => string
}

const phaseDe = (idx: number, phases: Phase[]): Phase | null => {
  let p: Phase | null = null
  for (const ph of phases) if (ph.start <= idx) p = ph
  return p
}

/** Répartition par phase, en barre fine — l'en-tête d'une section de lieu. */
function BarrePhases({ cands, phases }: { cands: Candidate[]; phases: Phase[] }) {
  const o = cands.filter((c) => !c.closed)
  if (!o.length || !phases.length) return <span style={{ display: 'block', height: 6, borderRadius: 6, background: '#EFEBE4' }} />
  const parts = phases.map((ph) => ({ ph, n: o.filter((c) => phaseDe(c.stageIdx, phases) === ph).length })).filter((x) => x.n > 0)
  return (
    <span style={{ display: 'flex', gap: 2, height: 6, borderRadius: 6, overflow: 'hidden' }}>
      {parts.map(({ ph, n }) => <span key={ph.name} title={`${ph.name} : ${n}`} style={{ flex: n, background: ph.color }} />)}
    </span>
  )
}

function Ligne({ l, p }: { l: LigneParcours; p: Props }) {
  const { c } = l
  const N = p.stages.length
  const i = clamp(c.stageIdx, N)
  const col = c.closed ? '#B8B2A8' : phaseDe(i, p.phases)?.color ?? ACCENT
  const t = bouge(c)
  const j = t ? Math.max(0, Math.floor((p.horloge - t) / 86400000)) : null
  const r = p.rappel(c)
  const du = r ? new Date(r.dueAt.replace(' ', 'T')) : null
  const retard = !!du && du.getTime() < p.horloge
  return (
    <button type="button" onClick={() => p.onOuvrir(l.idx)} className="crm-pl-row"
      style={{ display: 'flex', alignItems: 'center', gap: 14, width: '100%', textAlign: 'left', border: 'none', borderTop: `1px solid ${LIGNE}`, background: '#fff', padding: '8px 16px', cursor: 'pointer', fontFamily: 'inherit', color: INK }}>
      <span className="crm-pl-nom" style={{ flex: '1 1 180px', minWidth: 0 }}>
        <span style={{ display: 'block', fontSize: 13.5, fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', color: c.closed ? MUT : INK }}>{c.name}</span>
        <span style={{ display: 'block', fontSize: 11, color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{p.sousTitre(l)}</span>
      </span>
      <span style={{ flex: '0 0 auto', width: 84, display: 'inline-flex', justifyContent: 'center' }}>{p.motif(l)}</span>
      <span style={{ flex: '0 0 auto', width: 26, display: 'inline-flex', justifyContent: 'center' }}>{p.quest(c)}</span>
      <span style={{ flex: '0 0 auto', width: 26, display: 'inline-flex', justifyContent: 'center' }}>{p.fresh(c)}</span>
      <span className="crm-pl-etape" style={{ flex: '1 1 190px', minWidth: 0, display: 'flex', alignItems: 'center', gap: 8 }}>
        <span style={{ flex: '0 0 auto', width: 46, textAlign: 'center', fontSize: 11, fontWeight: 700, background: col, color: phaseInk(col), borderRadius: 6, padding: '3px 0' }}>{i + 1}/{N}</span>
        <span style={{ fontSize: 12.5, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{p.stages[i]?.name}</span>
      </span>
      {/* Même langage que les pastilles de la fiche : vert franchi, ruby en cours, gris à venir. */}
      <span className="crm-pl-barre" title={`Étape ${i + 1} sur ${N}`} style={{ flex: '0 0 auto', width: 126, display: 'flex', gap: 2 }}>
        {p.stages.map((_, k) => <span key={k} style={{ flex: 1, height: 8, borderRadius: 2, background: c.closed ? '#E9E4DB' : k < i ? '#1A6629' : k === i ? ACCENT : '#E9E4DB' }} />)}
      </span>
      <span className="crm-pl-imm" title="Jours sans mouvement" style={{ flex: '0 0 auto', width: 56, textAlign: 'right', fontSize: 12, color: j != null && j > 14 && !c.closed ? '#B4690E' : '#5C5950' }}>{c.closed || j == null ? '—' : j <= 1 ? "auj." : `${j} j`}</span>
      <span className="crm-pl-rappel" title={r ? r.reason : undefined} style={{ flex: '0 0 auto', width: 118, textAlign: 'right', fontSize: 11.5, whiteSpace: 'nowrap', fontWeight: r ? 600 : 400, color: !r ? '#C7C1B6' : retard ? '#9B2C2C' : '#5C5950' }}>
        {!du ? 'aucun rappel' : `${retard ? '⏰ ' : ''}${du.toLocaleDateString('fr-BE', { weekday: 'short', day: 'numeric', month: 'short' })} · ${du.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })}`}
      </span>
    </button>
  )
}

export function ListeParcours(p: Props) {
  // Sections repliées (les autres sont ouvertes : c'est la liste qu'on vient lire).
  const [replies, setReplies] = useState<Set<string>>(new Set())
  if (!p.lignes.length) return null
  const th: React.CSSProperties = { fontSize: 10, letterSpacing: '.12em', textTransform: 'uppercase', color: MUT, fontWeight: 700, flex: '0 0 auto' }
  const tete = (
    <div className="crm-pl-tete" style={{ display: 'flex', alignItems: 'center', gap: 14, padding: '10px 16px', background: '#FBF9F5' }}>
      <span style={{ ...th, flex: '1 1 180px' }}>Candidat</span>
      <span style={{ ...th, width: 84, textAlign: 'center' }}>À faire</span>
      <span style={{ ...th, width: 26 }} />
      <span style={{ ...th, width: 26 }} />
      <span style={{ ...th, flex: '1 1 190px' }}>Étape</span>
      <span style={{ ...th, width: 126 }}>Avancement</span>
      <span style={{ ...th, width: 56, textAlign: 'right' }}>Immobile</span>
      <span style={{ ...th, width: 118, textAlign: 'right' }}>Rappel</span>
    </div>
  )
  const carte: React.CSSProperties = { background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 14, overflow: 'hidden' }
  if (!p.grouper) return <div style={carte}>{tete}{p.lignes.map((l) => <Ligne key={l.idx} l={l} p={p} />)}</div>

  // Mêmes lieux, même clé et même ordre que les badges du dessus : alphabétique,
  // « Sans lieu » en dernier. L'ordre de tri choisi vaut à l'intérieur de chaque lieu.
  const groupes = new Map<string, { label: string; lignes: LigneParcours[] }>()
  for (const l of p.lignes) {
    const { k, label } = p.lieuDe(l.c)
    const g = groupes.get(k) ?? { label, lignes: [] }
    g.lignes.push(l)
    groupes.set(k, g)
  }
  const liste = [...groupes.entries()].sort(([ka, a], [kb, b]) => Number(ka === SANS_LIEU) - Number(kb === SANS_LIEU) || a.label.localeCompare(b.label, 'fr'))
  const seul = liste.length === 1
  const toutReplie = !seul && liste.every(([k]) => replies.has(k))
  const basculer = (k: string) => setReplies((s) => { const n = new Set(s); if (n.has(k)) n.delete(k); else n.add(k); return n })
  return (
    <div>
      {!seul && (
        <div style={{ display: 'flex', justifyContent: 'flex-end', marginBottom: 8 }}>
          <button type="button" onClick={() => setReplies(toutReplie ? new Set() : new Set(liste.map(([k]) => k)))}
            style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontSize: 12.5, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
            {toutReplie ? '▾ Tout déplier' : '▴ Tout replier'}
          </button>
        </div>
      )}
      <div style={carte}>
        {tete}
        {liste.map(([k, g]) => {
          const ouvert = seul || !replies.has(k)
          const ouvertes = g.lignes.filter((l) => !l.c.closed).map((l) => l.c)
          return (
            <div key={k}>
              <div className="crm-pl-groupe" role="button" tabIndex={0} aria-expanded={ouvert}
                onClick={() => basculer(k)} onKeyDown={(e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); basculer(k) } }}
                style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '10px 16px', borderTop: `1px solid ${LIGNE}`, background: ouvert ? '#F6F3EE' : '#FBF9F5', cursor: seul ? 'default' : 'pointer' }}>
                <span aria-hidden style={{ flex: '0 0 auto', width: 14, color: MUT, transform: ouvert ? 'rotate(90deg)' : undefined, transition: 'transform .15s' }}>▸</span>
                <span style={{ flex: '1 1 auto', minWidth: 0, fontSize: 13.5, fontWeight: 700, color: INK, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', fontStyle: k === SANS_LIEU ? 'italic' : undefined }}>{g.label}</span>
                <span style={{ flex: '0 0 auto', width: 34, textAlign: 'center', fontSize: 11.5, fontWeight: 700, background: '#fff', color: INK, borderRadius: 999, padding: '2px 0' }}>{g.lignes.length}</span>
                <span className="crm-pl-gbarre" style={{ flex: '0 0 auto', width: 140 }}><BarrePhases cands={g.lignes.map((l) => l.c)} phases={p.phases} /></span>
                <span style={{ flex: '0 0 auto', width: 118, textAlign: 'right' }}>
                  {ouvertes.length > 0 && k !== SANS_LIEU && (
                    <button type="button" onClick={(e) => { e.stopPropagation(); p.onEcrire(g.label, ouvertes) }}
                      title={`E-mail ou SMS aux ${ouvertes.length} dossiers ouverts de ${g.label} affichés ici — les sans-adresse sont nommés avant l'envoi.`}
                      style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontSize: 12, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>✉ Écrire aux {ouvertes.length}</button>
                  )}
                </span>
              </div>
              {ouvert && g.lignes.map((l) => <Ligne key={l.idx} l={l} p={p} />)}
            </div>
          )
        })}
      </div>
    </div>
  )
}
