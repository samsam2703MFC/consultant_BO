/**
 * La barre de parcours — l'avancement d'un candidat, lisible d'un coup d'œil.
 *
 * Une seule source pour deux usages, parce que c'est le MÊME objet : en liste
 * on veut comparer quinze candidats sans ouvrir quinze fiches ; en fiche on
 * veut naviguer d'étape en étape. Deux composants auraient divergé à la
 * première retouche.
 *
 * Le parcours compte quatorze étapes. À cette longueur, une barre à libellés
 * ne tient sur aucun écran : elle se replie donc par paliers (libellés →
 * numéros → étape courante seule) plutôt que de tronquer jusqu'à l'illisible.
 *
 * Trois choses s'y lisent, en plus de l'avancement :
 *   — la BASCULE contact → candidat, marquée d'un trait : à gauche on qualifie,
 *     à droite on déroule le parcours ;
 *   — les étapes en ATTENTE DU CANDIDAT (dossier à remettre, formulaire à
 *     remplir), en contour : l'équipe n'y a rien à faire qu'attendre ;
 *   — l'étape CONSULTÉE quand elle diffère de l'étape courante — on remonte le
 *     fil sans jamais déplacer le candidat.
 */
import { useEffect, useRef, useState } from 'react'
import { clamp, type Candidate, type Stage } from './data'

const ACCENT = '#8D1D2C'
const APRICOT = '#E38A3C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"
const DONE = '#1A6629'
const DONE_BG = '#E7F2EA'

export type ParcoursMode = 'compact' | 'full'

/** Paliers de repli, mesurés sur le conteneur (pas sur la fenêtre : la barre
 *  vit aussi dans un panneau étroit). */
type Repli = 'labels' | 'numbers' | 'single'

function useRepli(ref: React.RefObject<HTMLElement | null>, n: number, mode: ParcoursMode): Repli {
  const [repli, setRepli] = useState<Repli>(mode === 'compact' ? 'numbers' : 'labels')
  useEffect(() => {
    if (mode === 'compact') return
    const el = ref.current
    if (!el) return
    const measure = () => {
      const w = el.clientWidth || 0
      // ~66 px suffisent à un libellé sur deux lignes (10 px, coupé à 2 lignes),
      // ~34 px à une pastille numérotée. En deçà, plus rien n'est lisible : on
      // ne garde que l'étape regardée. À quatorze étapes, les libellés ne
      // tiennent que sur un écran large — d'où les paliers.
      if (w >= n * 66) setRepli('labels')
      else if (w >= n * 34) setRepli('numbers')
      else setRepli('single')
    }
    measure()
    if (typeof ResizeObserver === 'undefined') {
      window.addEventListener('resize', measure)
      return () => window.removeEventListener('resize', measure)
    }
    const ro = new ResizeObserver(measure)
    ro.observe(el)
    return () => ro.disconnect()
  }, [ref, n, mode])
  return repli
}

/** État d'une étape vis-à-vis de l'étape courante du candidat. */
const etatDe = (i: number, cur: number): 'done' | 'current' | 'todo' =>
  i < cur ? 'done' : i === cur ? 'current' : 'todo'

export default function ParcoursBar({ stages, candidate, mode, viewIdx, onStep }: {
  stages: Stage[]
  candidate: Candidate
  mode: ParcoursMode
  /** Étape actuellement CONSULTÉE (fiche). Absente = l'étape courante. */
  viewIdx?: number | null
  /** Cliquer une étape la consulte — cela ne fait pas avancer le candidat. */
  onStep?: (i: number) => void
}) {
  const n = stages.length
  const cur = clamp(candidate.stageIdx, n)
  const shown = viewIdx == null ? cur : clamp(viewIdx, n)
  const wrapRef = useRef<HTMLDivElement>(null)
  const repli = useRepli(wrapRef, n, mode)
  if (n === 0) return null

  const basc = stages.findIndex((s) => s.isBascule)

  // ---------- déclinaison COMPRESSÉE : une ligne de liste ----------
  // Pas de libellés, pas de clic : on lit, on ne manipule pas. La largeur est
  // fixe pour que les barres restent alignées d'une ligne à l'autre.
  if (mode === 'compact') {
    return (
      <div title={`Étape ${cur + 1}/${n} · ${stages[cur]?.name ?? ''}`}
        style={{ display: 'flex', alignItems: 'center', gap: 2, width: '100%' }}>
        {stages.map((s, i) => {
          const et = etatDe(i, cur)
          const attente = !!s.awaitsCandidate
          return (
            <span key={i} style={{ display: 'contents' }}>
              {/* Le trait de bascule : à gauche un contact, à droite un candidat. */}
              {basc >= 0 && i === basc + 1 && (
                <span aria-hidden style={{ width: 1, height: 13, background: 'rgba(227,138,60,.75)', flex: '0 0 auto', margin: '0 2px' }} />
              )}
              <span style={{
                flex: '1 1 0', minWidth: 0, height: 6, borderRadius: 3,
                background: et === 'done' ? DONE : et === 'current' ? ACCENT : (attente ? 'transparent' : '#EFEAE1'),
                border: et === 'todo' && attente ? '1px dashed rgba(158,113,35,.6)' : undefined,
                boxSizing: 'border-box',
              }} />
            </span>
          )
        })}
        <span style={{ flex: '0 0 auto', fontSize: '10.5px', color: '#B8B2A8', fontWeight: 600, marginLeft: 5, fontVariantNumeric: 'tabular-nums' }}>{cur + 1}/{n}</span>
      </div>
    )
  }

  // ---------- déclinaison PLEINE : la fiche ----------
  const stg = stages[shown]

  // Écran étroit : la barre entière ne tient pas, on garde l'essentiel —
  // où on en est, et de quoi se déplacer.
  if (repli === 'single') {
    return (
      <div ref={wrapRef} style={{ width: '100%' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
          <button type="button" disabled={shown === 0} onClick={() => onStep?.(shown - 1)} aria-label="Étape précédente"
            style={navBtn(shown === 0)}>‹</button>
          <div style={{ flex: 1, minWidth: 0, textAlign: 'center' }}>
            <div style={{ fontSize: '10.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600 }}>
              Étape {shown + 1}/{n}{shown !== cur ? ' · consultée' : ''}
            </div>
            <div style={{ fontSize: '14px', fontWeight: 600, letterSpacing: '-.01em', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{stg?.name ?? ''}</div>
          </div>
          <button type="button" disabled={shown >= n - 1} onClick={() => onStep?.(shown + 1)} aria-label="Étape suivante"
            style={navBtn(shown >= n - 1)}>›</button>
        </div>
        <div style={{ display: 'flex', gap: 2, marginTop: 9 }}>
          {stages.map((_, i) => (
            <span key={i} style={{ flex: '1 1 0', height: 4, borderRadius: 2, background: i < cur ? DONE : i === cur ? ACCENT : '#EFEAE1' }} />
          ))}
        </div>
      </div>
    )
  }

  const avecLibelles = repli === 'labels'
  return (
    <div ref={wrapRef} style={{ width: '100%' }}>
      <div style={{ display: 'flex', alignItems: 'flex-start', width: '100%' }}>
        {stages.map((s, i) => {
          const et = etatDe(i, cur)
          const consultee = i === shown
          const attente = !!s.awaitsCandidate
          const bg = et === 'done' ? DONE_BG : et === 'current' ? ACCENT : '#F1ECE4'
          const fg = et === 'done' ? DONE : et === 'current' ? '#fff' : '#8A847C'
          return (
            <span key={i} style={{ display: 'contents' }}>
              {/* Bascule : le parcours change de nature ici. */}
              {basc >= 0 && i === basc + 1 && (
                <span aria-hidden title="Le contact devient candidat"
                  style={{ flex: '0 0 auto', alignSelf: 'stretch', width: 0, borderLeft: '1px dashed rgba(227,138,60,.7)', margin: '2px 7px 0' }} />
              )}
              <button type="button" onClick={() => onStep?.(i)}
                title={`${i + 1}. ${s.name}${attente ? ' — en attente du candidat' : ''}${i === basc ? ' — le contact devient candidat ici' : ''}${i === cur ? ' (étape en cours)' : ''}`}
                style={{
                  flex: '1 1 0', minWidth: 0, display: 'flex', flexDirection: 'column', alignItems: 'center', gap: 5,
                  border: 'none', background: 'none', padding: '2px 1px 0', cursor: onStep ? 'pointer' : 'default', fontFamily: FONT,
                }}>
                <span style={{ display: 'flex', alignItems: 'center', width: '100%' }}>
                  {/* Liaison gauche/droite : la ligne de progression. */}
                  <span aria-hidden style={{ flex: 1, height: 2, background: i === 0 ? 'transparent' : (i <= cur ? DONE : '#EFEAE1') }} />
                  <span style={{
                    width: 22, height: 22, flex: '0 0 auto', borderRadius: '50%', display: 'inline-flex', alignItems: 'center', justifyContent: 'center',
                    fontSize: '10.5px', fontWeight: 700, background: attente && et === 'todo' ? 'transparent' : bg, color: attente && et === 'todo' ? '#8A6215' : fg,
                    border: consultee ? `2px solid ${ACCENT}` : i === basc ? `2px solid ${APRICOT}` : (attente && et === 'todo' ? '1px dashed rgba(158,113,35,.7)' : '1px solid transparent'),
                    boxShadow: consultee ? '0 0 0 3px rgba(141,29,44,.12)' : undefined,
                    boxSizing: 'border-box', transition: 'background .18s',
                  }}>{et === 'done' ? '✓' : i + 1}</span>
                  <span aria-hidden style={{ flex: 1, height: 2, background: i === n - 1 ? 'transparent' : (i < cur ? DONE : '#EFEAE1') }} />
                </span>
                {avecLibelles && (
                  <span style={{
                    fontSize: '10px', lineHeight: 1.3, textAlign: 'center', width: '100%',
                    color: consultee ? '#232220' : et === 'todo' ? '#B8B2A8' : '#5C5950',
                    fontWeight: consultee || et === 'current' ? 700 : 500,
                    display: '-webkit-box', WebkitLineClamp: 2, WebkitBoxOrient: 'vertical', overflow: 'hidden',
                  }}>{s.name}</span>
                )}
              </button>
            </span>
          )
        })}
      </div>
      {/* En mode numéros, le libellé ne tient pas sous chaque pastille : on
          n'affiche que celui qu'on regarde, une fois, en dessous. */}
      {!avecLibelles && (
        <div style={{ textAlign: 'center', marginTop: 8, fontSize: '12.5px', fontWeight: 600, color: '#232220' }}>
          {shown + 1}. {stg?.name ?? ''}
          {shown !== cur && <span style={{ fontWeight: 500, color: '#8A847C' }}> · consultée</span>}
        </div>
      )}
    </div>
  )
}

const navBtn = (off: boolean): React.CSSProperties => ({
  width: 30, height: 30, flex: '0 0 auto', borderRadius: 999,
  border: '1px solid rgba(35,34,32,.16)', background: '#fff',
  color: off ? '#CFC8BC' : '#5C5950', cursor: off ? 'default' : 'pointer',
  fontSize: '16px', lineHeight: 1, fontFamily: FONT, padding: 0,
})

/** Légende de la barre — n'a de sens qu'une fois par écran, sous la barre pleine. */
export function ParcoursLegende({ stages }: { stages: Stage[] }) {
  const aAttente = stages.some((s) => s.awaitsCandidate)
  const basc = stages.findIndex((s) => s.isBascule)
  if (!aAttente && basc < 0) return null
  const item: React.CSSProperties = { display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: '11px', color: '#8A847C' }
  return (
    <div style={{ display: 'flex', gap: 16, flexWrap: 'wrap', justifyContent: 'center', marginTop: 10 }}>
      {basc >= 0 && (
        <span style={item}>
          <span aria-hidden style={{ width: 0, height: 12, borderLeft: '1px dashed rgba(141,29,44,.6)' }} />
          {/* Le nom de l'étape, sinon cette légende centrée se lit comme si
              elle désignait l'étape au-dessus d'elle — et on cherche le point
              de bascule au mauvais endroit du parcours. */}
          Bascule contact → candidat : à la validation de « {stages[basc]?.name ?? `l'étape ${basc + 1}`} »
        </span>
      )}
      {aAttente && (
        <span style={item}>
          <span aria-hidden style={{ width: 12, height: 12, borderRadius: '50%', border: '1px dashed rgba(158,113,35,.8)' }} />
          En attente du candidat
        </span>
      )}
    </div>
  )
}
