/**
 * Liste du Parcours — UNE ligne par candidat, colonnes alignées, rangées par
 * EMPLACEMENT dans des sections dépliables (client, oct. 2026 : « comme le A,
 * avec des drop lists par emplacement et une sélection rapide en badges
 * au-dessus »). Les badges de lieu, au-dessus (App.tsx), restent le filtre :
 * un clic n'affiche plus que la section de ce lieu.
 *
 * Avant : une carte haute par candidat (bande de phase + 14 pastilles + phrase)
 * — six dossiers par écran. Ici, une ligne de ~50 px. La colonne Parcours est
 * la GRILLE DU LIEU (client, oct. 2026, sa feuille « LIEU X ») : une case par
 * étape — ✓ vert franchie · ruby en cours · vide à venir · ✕ arrêt — sous
 * les phases nommées et les numéros d'étapes, repris en tête de chaque section
 * dépliée. Les TROIS phases restent lisibles sur chaque ligne (client : « je
 * dois voir les 3 étapes ») par un liseré à leur couleur, plein pour celle du
 * dossier.
 *
 * « À traiter » n'est PAS rangé par lieu : c'est une file de travail, son ordre
 * (nouveaux, rappels, blocages, e-mails manquants) passe avant le lieu.
 * Colonnes de largeur FIXE (règle client) : à faire 84 · 1er e-mail 84 ·
 * formulaire 80 · fraîcheur 70 · étape 46 · parcours 252 · immobile 56 ·
 * rappel 118. Les
 * badges sont des rectangles aux coins arrondis (client, oct. 2026), de la
 * largeur de leur colonne.
 * Sous 1000 px la ligne se replie ; entre 1000 et 1200 px elle se compacte
 * (`.crm-pl-*`, styles.css).
 */
import { useState } from 'react'
import type { Candidate, MotifATraiter, Phase, Stage } from './data'
import { bouge, clamp, estFerme, isSuccessClosure, phaseInk, dateEtape, jjmm } from './data'

const ACCENT = '#8D1D2C'
const INK = '#1C1A17'
const MUT = '#7A736A'
const LIGNE = 'rgba(34,34,34,.1)'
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
  /** Badge « 1er e-mail » (84 px) : 📝 Reçu · ✓ date · ↩ Revenu · ✗ Échec · ✉ Jamais. */
  mail: (c: Candidate) => React.ReactNode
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
  const o = cands.filter((c) => !estFerme(c))
  if (!o.length || !phases.length) return <span style={{ display: 'block', height: 6, borderRadius: 8, background: '#EFEBE4' }} />
  const parts = phases.map((ph) => ({ ph, n: o.filter((c) => phaseDe(c.stageIdx, phases) === ph).length })).filter((x) => x.n > 0)
  return (
    <span style={{ display: 'flex', gap: 2, height: 6, borderRadius: 8, overflow: 'hidden' }}>
      {parts.map(({ ph, n }) => <span key={ph.name} title={`${ph.name} : ${n}`} style={{ flex: n, background: ph.color }} />)}
    </span>
  )
}

const VERT = '#1A6629'

/** Les phases du parcours, en blocs d'étapes contiguës [de, a[. */
const blocsPhases = (phases: Phase[], N: number) => phases
  .map((ph, k) => ({ ph, de: ph.start, a: Math.min(k + 1 < phases.length ? phases[k + 1].start : N, N) }))
  .filter((b) => b.a > b.de)
/** Une colonne par étape, même grille partout (en-tête, sections, lignes) :
 *  les cases restent alignées sous leur numéro quelle que soit la largeur. */
const grille = (N: number): React.CSSProperties => ({ display: 'grid', gridTemplateColumns: `repeat(${N}, minmax(0, 1fr))`, columnGap: 2 })

/**
 * La grille du lieu (client, oct. 2026 — sa feuille « LIEU X » : candidats en
 * lignes, étapes en colonnes). Une case par étape : ✓ vert franchie, ruby en
 * cours, vide à venir, ✕ là où le parcours s'est arrêté ; le survol donne la
 * date. Les phases et les numéros coiffent les colonnes UNE fois (en-tête de
 * la liste, et de chaque section dépliée) ; sous les cases, un liseré à la
 * couleur de chaque phase — plein pour celle du dossier — garde les trois
 * phases lisibles sur chaque ligne (client : « je dois voir les 3 étapes »).
 */
function Grille({ c, stages, phases }: { c: Candidate; stages: Stage[]; phases: Phase[] }) {
  const N = stages.length
  const ici = clamp(c.stageIdx, N)
  const abouti = isSuccessClosure(c.closureReason)
  const arret = c.closed && !abouti ? clamp(c.closedStageIdx ?? c.stageIdx, N) : -1
  const etat = (k: number): 'fait' | 'ici' | 'stop' | 'reste' =>
    abouti ? 'fait' : k === arret ? 'stop' : k < ici ? 'fait' : k === ici && !c.closed ? 'ici' : 'reste'
  const vertCase = c.closed && !abouti ? '#9DBFA3' : VERT
  const blocs = blocsPhases(phases, N)
  return (
    <span style={{ display: 'flex', flexDirection: 'column', gap: 3 }}>
      <span style={grille(N)}>
        {stages.map((st, k) => {
          const e = etat(k)
          const d = e === 'fait' ? jjmm(dateEtape(c, k)) : ''
          return (
            <span key={k} title={`${k + 1}. ${st.name}${e === 'fait' ? (d ? ` — franchie le ${d}` : ' — franchie') : e === 'ici' ? ' — en cours' : e === 'stop' ? ' — parcours arrêté ici' : ''}`}
              style={{ height: 16, borderRadius: 4, boxSizing: 'border-box', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 9, fontWeight: 400, lineHeight: 1,
                background: e === 'fait' ? vertCase : e === 'ici' ? ACCENT : '#fff',
                border: '1.5px solid ' + (e === 'fait' ? vertCase : e === 'ici' ? ACCENT : e === 'stop' ? '#C9A9A9' : '#DDD6CC'),
                color: e === 'stop' ? '#9B2C2C' : e === 'reste' ? '#B8B2A8' : '#fff' }}>
              {e === 'fait' ? '✓' : e === 'stop' ? '✕' : <span className="crm-pl-sqn">{k + 1}</span>}
            </span>
          )
        })}
      </span>
      {blocs.length > 0 && (
        <span style={grille(N)}>
          {blocs.map((b, k) => {
            const dedans = abouti ? k === blocs.length - 1 : ici >= b.de && ici < b.a
            return <span key={b.ph.name + k} title={b.ph.name} style={{ gridColumn: `${b.de + 1} / span ${b.a - b.de}`, height: 3, borderRadius: 2, background: b.ph.color, opacity: dedans && !c.closed ? 1 : 0.25 }} />
          })}
        </span>
      )}
    </span>
  )
}

/** En-tête de la grille : les phases nommées, puis le numéro de chaque étape. */
function GrilleTete({ stages, phases }: { stages: Stage[]; phases: Phase[] }) {
  const N = stages.length
  const blocs = blocsPhases(phases, N)
  return (
    <span style={{ display: 'flex', flexDirection: 'column', gap: 3, letterSpacing: 0, textTransform: 'none' }}>
      {blocs.length > 0 && (
        <span style={grille(N)}>
          {blocs.map((b, k) => (
            <span key={b.ph.name + k} title={`${b.ph.name} · étapes ${b.de + 1} à ${b.a}`}
              style={{ gridColumn: `${b.de + 1} / span ${b.a - b.de}`, height: 14, borderRadius: 4, background: b.ph.color, color: phaseInk(b.ph.color), fontSize: 8.5, fontWeight: 400, letterSpacing: '.05em', textTransform: 'uppercase', display: 'flex', alignItems: 'center', justifyContent: 'center', overflow: 'hidden', whiteSpace: 'nowrap', padding: '0 3px' }}>
              <span style={{ overflow: 'hidden', textOverflow: 'ellipsis' }}>{b.ph.name}</span>
            </span>
          ))}
        </span>
      )}
      <span style={grille(N)}>
        {stages.map((st, k) => <span key={k} title={st.name} style={{ textAlign: 'center', fontSize: 9.5, fontWeight: 400, color: MUT }}>{k + 1}</span>)}
      </span>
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
        <span style={{ display: 'block', fontSize: 13.5, fontWeight: 400, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', color: c.closed ? MUT : INK }}>{c.name}</span>
        <span style={{ display: 'block', fontSize: 11, color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{p.sousTitre(l)}</span>
      </span>
      {/* Colonne vide : présente (alignement) sauf sous 1000 px, où la ligne se
          replie et une case vide décalerait les badges suivants. */}
      {([[p.motif(l), 84], [p.mail(c), 84], [p.quest(c), 80], [p.fresh(c), 70]] as const).map(([b, w], k) => (
        <span key={k} className={b ? undefined : 'crm-pl-vide'} style={{ flex: '0 0 auto', width: w, display: 'inline-flex', justifyContent: 'center' }}>{b}</span>
      ))}
      <span className="crm-pl-etape" style={{ flex: '1 1 190px', minWidth: 0, display: 'flex', alignItems: 'center', gap: 8 }}>
        <span title={`Étape ${i + 1} · ${p.stages[i]?.name ?? ''}`} style={{ flex: '0 0 auto', width: 46, textAlign: 'center', fontSize: 11, fontWeight: 400, background: col, color: phaseInk(col), borderRadius: 8, padding: '3px 0' }}>{i + 1}/{N}</span>
        <span className="crm-pl-etnom" style={{ fontSize: 12.5, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{p.stages[i]?.name}</span>
      </span>
      <span className="crm-pl-barre" style={{ flex: '0 0 auto', width: 252 }}>
        <Grille c={c} stages={p.stages} phases={p.phases} />
      </span>
      <span className="crm-pl-imm" title="Jours sans mouvement" style={{ flex: '0 0 auto', width: 56, textAlign: 'right', fontSize: 12, color: j != null && j > 14 && !c.closed ? '#B4690E' : '#5C5852' }}>{c.closed || j == null ? '—' : j <= 1 ? "auj." : `${j} j`}</span>
      <span className="crm-pl-rappel" title={r ? r.reason : undefined} style={{ flex: '0 0 auto', width: 118, textAlign: 'right', fontSize: 11.5, whiteSpace: 'nowrap', fontWeight: r ? 400 : 400, color: !r ? '#B8B2A8' : retard ? '#9B2C2C' : '#5C5852' }}>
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
  const th: React.CSSProperties = { fontSize: 10, letterSpacing: '.12em', textTransform: 'uppercase', color: MUT, fontWeight: 400, flex: '0 0 auto' }
  const tete = (
    <div className="crm-pl-tete" style={{ display: 'flex', alignItems: 'center', gap: 14, padding: '10px 16px', background: '#FBF9F5' }}>
      <span style={{ ...th, flex: '1 1 180px' }}>Candidat</span>
      <span style={{ ...th, width: 84, textAlign: 'center' }}>À faire</span>
      <span style={{ ...th, width: 84, textAlign: 'center', letterSpacing: '.06em' }}>1er e-mail</span>
      <span style={{ ...th, width: 80, textAlign: 'center' }}>Formulaire</span>
      <span style={{ ...th, width: 70, textAlign: 'center' }}>Fraîcheur</span>
      <span className="crm-pl-etape" style={{ ...th, flex: '1 1 190px' }}>Étape</span>
      <span className="crm-pl-barre" style={{ ...th, width: 252 }}><GrilleTete stages={p.stages} phases={p.phases} /></span>
      <span className="crm-pl-imm" style={{ ...th, width: 56, textAlign: 'right' }}>Immobile</span>
      <span style={{ ...th, width: 118, textAlign: 'right' }}>Rappel</span>
    </div>
  )
  const carte: React.CSSProperties = { background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 12, overflow: 'hidden' }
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
              style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontSize: 12.5, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>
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
                style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '10px 16px', borderTop: `1px solid ${LIGNE}`, background: ouvert ? '#FBF9F5' : '#FBF9F5', cursor: seul ? 'default' : 'pointer' }}>
                <span aria-hidden style={{ flex: '0 0 auto', width: 14, color: MUT, transform: ouvert ? 'rotate(90deg)' : undefined, transition: 'transform .15s' }}>▸</span>
                {g.etape != null ? (() => {
                  // Section d'étape : le badge « 3/14 » à la couleur de sa phase, puis le nom.
                  const col = phaseDe(g.etape, p.phases)?.color ?? ACCENT
                  return (
                    <span style={{ flex: '1 1 auto', minWidth: 0, display: 'flex', alignItems: 'center', gap: 8 }}>
                      <span style={{ flex: '0 0 auto', width: 46, textAlign: 'center', fontSize: 11, fontWeight: 400, background: col, color: phaseInk(col), borderRadius: 8, padding: '3px 0' }}>{g.etape + 1}/{N}</span>
                      <span style={{ minWidth: 0, fontSize: 13.5, fontWeight: 400, color: INK, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{p.stages[g.etape]?.name}</span>
                    </span>
                  )
                })() : <span style={{ flex: '1 1 auto', minWidth: 0, fontSize: 13.5, fontWeight: 400, color: INK, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', fontStyle: k === SANS_LIEU ? 'italic' : undefined }}>{g.label}</span>}
                {/* Colonnes FIXES, vides quand il n'y a rien : les compteurs restent alignés d'un lieu à l'autre. */}
                <span className={nouveaux ? 'crm-pl-gnouv' : 'crm-pl-vide'} style={{ flex: '0 0 auto', width: 96, display: 'inline-flex', justifyContent: 'center' }}>
                  {nouveaux > 0 && <span title={`${nouveaux} dossier${nouveaux > 1 ? 's' : ''} nouveau${nouveaux > 1 ? 'x' : ''} dans cette section (encore à la 1re étape, arrivé${nouveaux > 1 ? 's' : ''} il y a moins de 7 jours)`}
                    style={{ width: '100%', height: 20, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', borderRadius: 6, background: '#E38A3C', color: '#fff', fontSize: 10.5, fontWeight: 400, whiteSpace: 'nowrap' }}><span className="crm-pl-long">{nouveaux} nouveau{nouveaux > 1 ? 'x' : ''}</span><span className="crm-pl-court">+{nouveaux}</span></span>}
                </span>
                <span className={formsNeufs ? 'crm-pl-gform' : 'crm-pl-vide'} style={{ flex: '0 0 auto', width: 56, display: 'inline-flex', justifyContent: 'center' }}>
                  {formsNeufs > 0 && <span title={`${formsNeufs} formulaire${formsNeufs > 1 ? 's' : ''} tout juste rempli${formsNeufs > 1 ? 's' : ''} — rien n'a bougé sur le dossier depuis`}
                    style={{ width: '100%', height: 20, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', borderRadius: 6, background: '#1A6629', color: '#fff', fontSize: 10.5, fontWeight: 400, whiteSpace: 'nowrap' }}>📝 {formsNeufs}</span>}
                </span>
                <span className={smsNeufs ? 'crm-pl-gform' : 'crm-pl-vide'} style={{ flex: '0 0 auto', width: 56, display: 'inline-flex', justifyContent: 'center' }}>
                  {smsNeufs > 0 && <span title={`${smsNeufs} réponse${smsNeufs > 1 ? 's' : ''} SMS pas encore lue${smsNeufs > 1 ? 's' : ''}`}
                    style={{ width: '100%', height: 20, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', borderRadius: 6, background: '#2E5E8C', color: '#fff', fontSize: 10.5, fontWeight: 400, whiteSpace: 'nowrap' }}>💬 {smsNeufs}</span>}
                </span>
                <span style={{ flex: '0 0 auto', width: 34, textAlign: 'center', fontSize: 11.5, fontWeight: 400, background: '#fff', color: INK, borderRadius: 8, padding: '2px 0' }}>{g.lignes.length}</span>
                <span className="crm-pl-gbarre" style={{ flex: '0 0 auto', width: 140 }}><BarrePhases cands={g.lignes.map((l) => l.c)} phases={p.phases} /></span>
                <span className="crm-pl-gecr" style={{ flex: '0 0 auto', width: 118, textAlign: 'right' }}>
                  {ouvertes.length > 0 && k !== SANS_LIEU && (
                    <button type="button" onClick={(e) => { e.stopPropagation(); p.onEcrire(g.label, ouvertes) }}
                      title={`E-mail ou SMS aux ${ouvertes.length} dossiers ouverts ${parEtape ? 'à l’' : 'de '}${g.label} affichés ici — les sans-adresse sont nommés avant l'envoi.`}
                      style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontSize: 12, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>✉ <span className="crm-pl-long">Écrire aux </span>{ouvertes.length}</button>
                  )}
                </span>
              </div>
              {/* La grille du lieu : les numéros d'étapes repris en tête de la
                  section dépliée — l'en-tête de la liste est loin dès qu'on
                  descend de quelques lieux. */}
              {ouvert && !seul && (
                <div className="crm-pl-gtete" aria-hidden style={{ display: 'flex', alignItems: 'center', gap: 14, padding: '6px 16px 5px', borderTop: `1px solid ${LIGNE}`, background: '#FDFCFA' }}>
                  <span style={{ flex: '1 1 180px' }} />
                  <span className="crm-pl-gbadges" style={{ flex: '0 0 auto', width: 84 + 84 + 80 + 70 + 42 }} />
                  <span className="crm-pl-etape" style={{ flex: '1 1 190px' }} />
                  <span className="crm-pl-barre" style={{ flex: '0 0 auto', width: 252 }}><GrilleTete stages={p.stages} phases={p.phases} /></span>
                  <span style={{ flex: '0 0 auto', width: 56 + 118 + 14 }} />
                </div>
              )}
              {ouvert && g.lignes.map((l) => <Ligne key={l.idx} l={l} p={p} />)}
            </div>
          )
        })}
      </div>
    </div>
  )
}
