/**
 * Liste du Parcours — UNE ligne par candidat, colonnes alignées, rangées par
 * EMPLACEMENT dans des sections dépliables (client, oct. 2026 : « comme le A,
 * avec des drop lists par emplacement et une sélection rapide en badges
 * au-dessus »). Les badges de lieu, au-dessus (App.tsx), restent le filtre :
 * un clic n'affiche plus que la section de ce lieu.
 *
 * Avant : une carte haute par candidat (bande de phase + 14 pastilles + phrase)
 * — six dossiers par écran. Ici, une ligne de ~50 px. Les TROIS phases restent
 * lisibles sur chaque ligne (client : « je dois voir les 3 étapes — précontrat,
 * contrat, formation ») : trois bandes nommées, la phase du dossier pleine, les
 * autres pâles (même habit que la fiche), et sous chacune ses étapes en
 * segments — vert franchi · ruby en cours · gris à venir.
 *
 * « À traiter » n'est PAS rangé par lieu : c'est une file de travail, son ordre
 * (nouveaux, rappels, blocages, e-mails manquants) passe avant le lieu.
 * Colonnes de largeur FIXE (règle client) : à faire 84 · formulaire 80 ·
 * fraîcheur 70 · étape 46 · parcours 252 · immobile 56 · rappel 118. Les
 * badges sont des rectangles aux coins arrondis (client, oct. 2026), de la
 * largeur de leur colonne.
 * Sous 900 px la ligne se replie (`.crm-pl-*`, styles.css).
 */
import { useState } from 'react'
import type { Candidate, MotifATraiter, Phase, Stage } from './data'
import { bouge, clamp, isSuccessClosure, phaseInk } from './data'

const ACCENT = '#8D1D2C'
const INK = '#232220'
const MUT = '#8A847C'
const LIGNE = 'rgba(35,34,32,.1)'
const SANS_LIEU = '\u0000sans-lieu'

export type LigneParcours = { c: Candidate; idx: number; motif: MotifATraiter | null }

type Props = {
  lignes: LigneParcours[]
  /** Ranger en sections (faux pour « À traiter » : l'ordre des motifs prime). */
  grouper: boolean
  /** Sections par EMPLACEMENT (défaut) ou par ÉTAPE, tous magasins confondus
   *  (client, oct. 2026 : « un toggle, un tri par étape, tout magasin confondu »). */
  rangement?: 'lieu' | 'etape'
  /** À gauche de « Tout déplier » : le choix « Ranger par ». */
  outils?: React.ReactNode
  lieuDe: (c: Candidate) => { k: string; label: string }
  stages: Stage[]; phases: Phase[]; horloge: number
  onOuvrir: (idx: number) => void
  onEcrire: (titre: string, fiches: Candidate[]) => void
  /** Badge « À traiter » (colonne de 84 px), vide sans motif. */
  motif: (l: LigneParcours) => React.ReactNode
  /** Badge « Formulaire » (80 px) : 📝 Nouveau · ✓ Rempli · En attente. */
  quest: (c: Candidate) => React.ReactNode
  /** Badge de fraîcheur (70 px) : « Nouveau » en abricot, sinon les jours. */
  fresh: (c: Candidate) => React.ReactNode
  rappel: (c: Candidate) => { dueAt: string; reason: string } | undefined
  /** Dossier « Nouveau » (badge abricot) — compté sur l'en-tête de chaque lieu. */
  estNouveau: (c: Candidate) => boolean
  /** Formulaire tout juste rempli (« 📝 Nouveau ») — compté aussi sur l'en-tête. */
  formulaireNouveau: (c: Candidate) => boolean
  /** Réponse SMS non lue (« 💬 Réponse SMS ») — comptée aussi sur l'en-tête. */
  smsNonLu: (c: Candidate) => boolean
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

const VERT = '#1A6629'
const GRIS = '#E9E4DB'

/**
 * Le parcours en trois phases : une bande nommée par phase (pleine pour celle
 * du dossier, pâle sinon — l'habit de la fiche), ses étapes en segments
 * dessous. Une bande couvre exactement ses étapes. Sans phases réglées : les
 * segments seuls.
 */
function Avancement({ c, stages, phases }: { c: Candidate; stages: Stage[]; phases: Phase[] }) {
  const N = stages.length
  const ici = clamp(c.stageIdx, N)
  const abouti = isSuccessClosure(c.closureReason)
  const teinte = (k: number) => abouti ? VERT : c.closed ? GRIS : k < ici ? VERT : k === ici ? ACCENT : GRIS
  const segments = (de: number, a: number) => (
    <span style={{ display: 'flex', gap: 2 }}>
      {Array.from({ length: a - de }, (_, j) => <span key={j} title={stages[de + j]?.name} style={{ flex: 1, height: 7, borderRadius: 2, background: teinte(de + j) }} />)}
    </span>
  )
  const blocs = phases.map((ph, k) => ({ ph, de: ph.start, a: Math.min(k + 1 < phases.length ? phases[k + 1].start : N, N) })).filter((b) => b.a > b.de)
  if (!blocs.length) return segments(0, N)
  return (
    <span style={{ display: 'flex', gap: 4 }}>
      {blocs.map((b, k) => {
        const dedans = abouti ? k === blocs.length - 1 : ici >= b.de && ici < b.a
        return (
          <span key={b.ph.name} style={{ flex: b.a - b.de, minWidth: 0, display: 'flex', flexDirection: 'column', gap: 3 }}>
            <span style={{ position: 'relative', height: 15, borderRadius: 4, display: 'flex', alignItems: 'center', justifyContent: 'center', overflow: 'hidden' }}>
              <span style={{ position: 'absolute', inset: 0, background: b.ph.color, opacity: dedans ? 1 : 0.22 }} />
              <span style={{ position: 'relative', fontSize: 8.5, fontWeight: 800, letterSpacing: '.05em', textTransform: 'uppercase', color: dedans ? phaseInk(b.ph.color) : '#6B665E', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', padding: '0 4px' }}>{b.ph.name}</span>
            </span>
            {segments(b.de, b.a)}
          </span>
        )
      })}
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
      {/* Colonne vide : présente (alignement) sauf sous 900 px, où la ligne se
          replie et une case vide décalerait les badges suivants. */}
      {([[p.motif(l), 84], [p.quest(c), 80], [p.fresh(c), 70]] as const).map(([b, w], k) => (
        <span key={k} className={b ? undefined : 'crm-pl-vide'} style={{ flex: '0 0 auto', width: w, display: 'inline-flex', justifyContent: 'center' }}>{b}</span>
      ))}
      <span className="crm-pl-etape" style={{ flex: '1 1 190px', minWidth: 0, display: 'flex', alignItems: 'center', gap: 8 }}>
        <span style={{ flex: '0 0 auto', width: 46, textAlign: 'center', fontSize: 11, fontWeight: 700, background: col, color: phaseInk(col), borderRadius: 6, padding: '3px 0' }}>{i + 1}/{N}</span>
        <span style={{ fontSize: 12.5, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{p.stages[i]?.name}</span>
      </span>
      <span className="crm-pl-barre" title={`Étape ${i + 1} sur ${N} — ${p.stages[i]?.name ?? ''}`} style={{ flex: '0 0 auto', width: 252 }}>
        <Avancement c={c} stages={p.stages} phases={p.phases} />
      </span>
      <span className="crm-pl-imm" title="Jours sans mouvement" style={{ flex: '0 0 auto', width: 56, textAlign: 'right', fontSize: 12, color: j != null && j > 14 && !c.closed ? '#B4690E' : '#5C5950' }}>{c.closed || j == null ? '—' : j <= 1 ? "auj." : `${j} j`}</span>
      <span className="crm-pl-rappel" title={r ? r.reason : undefined} style={{ flex: '0 0 auto', width: 118, textAlign: 'right', fontSize: 11.5, whiteSpace: 'nowrap', fontWeight: r ? 600 : 400, color: !r ? '#C7C1B6' : retard ? '#9B2C2C' : '#5C5950' }}>
        {!du ? 'aucun rappel' : `${retard ? '⏰ ' : ''}${du.toLocaleDateString('fr-BE', { weekday: 'short', day: 'numeric', month: 'short' })} · ${du.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })}`}
      </span>
    </button>
  )
}

export function ListeParcours(p: Props) {
  // Sections REPLIÉES par défaut (client, oct. 2026) : on lit d'abord la liste
  // des lieux, on ouvre celui qu'on vient travailler. Un lieu choisi par son
  // badge (section seule) s'ouvre de lui-même.
  const [deplies, setDeplies] = useState<Set<string>>(new Set())
  if (!p.lignes.length) return null
  const th: React.CSSProperties = { fontSize: 10, letterSpacing: '.12em', textTransform: 'uppercase', color: MUT, fontWeight: 700, flex: '0 0 auto' }
  const tete = (
    <div className="crm-pl-tete" style={{ display: 'flex', alignItems: 'center', gap: 14, padding: '10px 16px', background: '#FBF9F5' }}>
      <span style={{ ...th, flex: '1 1 180px' }}>Candidat</span>
      <span style={{ ...th, width: 84, textAlign: 'center' }}>À faire</span>
      <span style={{ ...th, width: 80, textAlign: 'center' }}>Formulaire</span>
      <span style={{ ...th, width: 70, textAlign: 'center' }}>Fraîcheur</span>
      <span style={{ ...th, flex: '1 1 190px' }}>Étape</span>
      <span style={{ ...th, width: 252 }}>Parcours</span>
      <span style={{ ...th, width: 56, textAlign: 'right' }}>Immobile</span>
      <span style={{ ...th, width: 118, textAlign: 'right' }}>Rappel</span>
    </div>
  )
  const carte: React.CSSProperties = { background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 14, overflow: 'hidden' }
  if (!p.grouper) return <div style={carte}>{tete}{p.lignes.map((l) => <Ligne key={l.idx} l={l} p={p} />)}</div>

  // Par EMPLACEMENT : mêmes lieux, même clé et même ordre que les badges du
  // dessus — alphabétique, « Sans lieu » en dernier. Par ÉTAPE : une section
  // par étape, dans l'ordre du parcours, tous magasins confondus (le lieu reste
  // dans le sous-titre de chaque ligne). L'ordre de tri choisi vaut à
  // l'intérieur de chaque section.
  const parEtape = p.rangement === 'etape'
  const N = p.stages.length
  const groupes = new Map<string, { label: string; lignes: LigneParcours[]; etape?: number }>()
  for (const l of p.lignes) {
    const i = clamp(l.c.stageIdx, N)
    const { k, label } = parEtape ? { k: `e:${i}`, label: `Étape ${i + 1} · ${p.stages[i]?.name ?? ''}` } : p.lieuDe(l.c)
    const g = groupes.get(k) ?? { label, lignes: [], ...(parEtape ? { etape: i } : {}) }
    g.lignes.push(l)
    groupes.set(k, g)
  }
  const liste = [...groupes.entries()].sort(([ka, a], [kb, b]) => parEtape
    ? (a.etape ?? 0) - (b.etape ?? 0)
    : Number(ka === SANS_LIEU) - Number(kb === SANS_LIEU) || a.label.localeCompare(b.label, 'fr'))
  const seul = liste.length === 1
  const toutReplie = !seul && !liste.some(([k]) => deplies.has(k))
  const basculer = (k: string) => setDeplies((s) => { const n = new Set(s); if (n.has(k)) n.delete(k); else n.add(k); return n })
  return (
    <div>
      {(!seul || p.outils) && (
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, flexWrap: 'wrap', marginBottom: 8 }}>
          {p.outils ?? <span />}
          {!seul && (
            <button type="button" onClick={() => setDeplies(toutReplie ? new Set(liste.map(([k]) => k)) : new Set())}
              style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontSize: 12.5, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
              {toutReplie ? '▾ Tout déplier' : '▴ Tout replier'}
            </button>
          )}
        </div>
      )}
      <div style={carte}>
        {tete}
        {liste.map(([k, g]) => {
          const ouvert = seul || deplies.has(k)
          const ouvertes = g.lignes.filter((l) => !l.c.closed).map((l) => l.c)
          // Repliée, une section cachait ses badges (client : « je dois avoir le
          // badge Nouveau au-dessus, sinon il est invisible quand les
          // emplacements sont repliés ») : l'en-tête les compte.
          const nouveaux = g.lignes.filter((l) => p.estNouveau(l.c)).length
          const formsNeufs = g.lignes.filter((l) => p.formulaireNouveau(l.c)).length
          const smsNeufs = g.lignes.filter((l) => p.smsNonLu(l.c)).length
          return (
            <div key={k}>
              <div className="crm-pl-groupe" role="button" tabIndex={0} aria-expanded={ouvert}
                onClick={() => basculer(k)} onKeyDown={(e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); basculer(k) } }}
                style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '10px 16px', borderTop: `1px solid ${LIGNE}`, background: ouvert ? '#F6F3EE' : '#FBF9F5', cursor: seul ? 'default' : 'pointer' }}>
                <span aria-hidden style={{ flex: '0 0 auto', width: 14, color: MUT, transform: ouvert ? 'rotate(90deg)' : undefined, transition: 'transform .15s' }}>▸</span>
                {g.etape != null ? (() => {
                  // Section d'étape : le badge « 3/14 » à la couleur de sa phase, puis le nom.
                  const col = phaseDe(g.etape, p.phases)?.color ?? ACCENT
                  return (
                    <span style={{ flex: '1 1 auto', minWidth: 0, display: 'flex', alignItems: 'center', gap: 8 }}>
                      <span style={{ flex: '0 0 auto', width: 46, textAlign: 'center', fontSize: 11, fontWeight: 700, background: col, color: phaseInk(col), borderRadius: 6, padding: '3px 0' }}>{g.etape + 1}/{N}</span>
                      <span style={{ minWidth: 0, fontSize: 13.5, fontWeight: 700, color: INK, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{p.stages[g.etape]?.name}</span>
                    </span>
                  )
                })() : <span style={{ flex: '1 1 auto', minWidth: 0, fontSize: 13.5, fontWeight: 700, color: INK, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', fontStyle: k === SANS_LIEU ? 'italic' : undefined }}>{g.label}</span>}
                {/* Colonnes FIXES, vides quand il n'y a rien : les compteurs restent alignés d'un lieu à l'autre. */}
                <span className={nouveaux ? 'crm-pl-gnouv' : 'crm-pl-vide'} style={{ flex: '0 0 auto', width: 96, display: 'inline-flex', justifyContent: 'center' }}>
                  {nouveaux > 0 && <span title={`${nouveaux} dossier${nouveaux > 1 ? 's' : ''} nouveau${nouveaux > 1 ? 'x' : ''} dans cette section (encore à la 1re étape, arrivé${nouveaux > 1 ? 's' : ''} il y a moins de 7 jours)`}
                    style={{ width: '100%', height: 20, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', borderRadius: 5, background: '#E38A3C', color: '#fff', fontSize: 10.5, fontWeight: 700, whiteSpace: 'nowrap' }}><span className="crm-pl-long">{nouveaux} nouveau{nouveaux > 1 ? 'x' : ''}</span><span className="crm-pl-court">+{nouveaux}</span></span>}
                </span>
                <span className={formsNeufs ? 'crm-pl-gform' : 'crm-pl-vide'} style={{ flex: '0 0 auto', width: 56, display: 'inline-flex', justifyContent: 'center' }}>
                  {formsNeufs > 0 && <span title={`${formsNeufs} formulaire${formsNeufs > 1 ? 's' : ''} tout juste rempli${formsNeufs > 1 ? 's' : ''} — rien n'a bougé sur le dossier depuis`}
                    style={{ width: '100%', height: 20, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', borderRadius: 5, background: '#1A6629', color: '#fff', fontSize: 10.5, fontWeight: 700, whiteSpace: 'nowrap' }}>📝 {formsNeufs}</span>}
                </span>
                <span className={smsNeufs ? 'crm-pl-gform' : 'crm-pl-vide'} style={{ flex: '0 0 auto', width: 56, display: 'inline-flex', justifyContent: 'center' }}>
                  {smsNeufs > 0 && <span title={`${smsNeufs} réponse${smsNeufs > 1 ? 's' : ''} SMS pas encore lue${smsNeufs > 1 ? 's' : ''}`}
                    style={{ width: '100%', height: 20, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', borderRadius: 5, background: '#2E5E8C', color: '#fff', fontSize: 10.5, fontWeight: 700, whiteSpace: 'nowrap' }}>💬 {smsNeufs}</span>}
                </span>
                <span style={{ flex: '0 0 auto', width: 34, textAlign: 'center', fontSize: 11.5, fontWeight: 700, background: '#fff', color: INK, borderRadius: 6, padding: '2px 0' }}>{g.lignes.length}</span>
                <span className="crm-pl-gbarre" style={{ flex: '0 0 auto', width: 140 }}><BarrePhases cands={g.lignes.map((l) => l.c)} phases={p.phases} /></span>
                <span className="crm-pl-gecr" style={{ flex: '0 0 auto', width: 118, textAlign: 'right' }}>
                  {ouvertes.length > 0 && k !== SANS_LIEU && (
                    <button type="button" onClick={(e) => { e.stopPropagation(); p.onEcrire(g.label, ouvertes) }}
                      title={`E-mail ou SMS aux ${ouvertes.length} dossiers ouverts ${parEtape ? 'à l’' : 'de '}${g.label} affichés ici — les sans-adresse sont nommés avant l'envoi.`}
                      style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontSize: 12, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>✉ <span className="crm-pl-long">Écrire aux </span>{ouvertes.length}</button>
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
