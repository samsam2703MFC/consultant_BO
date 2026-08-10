import { useEffect, useRef, useState } from 'react'
import type { PriorityTier } from './api'

/**
 * Priorité commerciale A / B / C / D — sélecteur du formulaire d'ajout, badge,
 * et infobulle (i) qui rappelle la plage de score, le nom de la priorité et
 * l'action recommandée, puis renvoie vers cette action.
 *
 * Les libellés, plages et délais viennent du serveur (GET /priorities) : ce
 * fichier ne connaît que les couleurs.
 */

const TONE: Record<string, { bg: string; fg: string; br: string }> = {
  A: { bg: '#F9EEF0', fg: '#8D1D2C', br: 'rgba(141,29,44,.30)' },
  B: { bg: '#FBF6EC', fg: '#8A6215', br: 'rgba(158,113,35,.32)' },
  C: { bg: '#EEF3FA', fg: '#2E5E8C', br: 'rgba(46,94,140,.28)' },
  D: { bg: '#F1ECE4', fg: '#5C5950', br: 'rgba(35,34,32,.14)' },
}
export const priorityTone = (code: string) => TONE[code] ?? TONE.D
const TIP_W = 290

/** L'action recommandée se traduit par un renvoi : rendez-vous ou messagerie. */
export type PriorityActionKind = 'rendezvous' | 'messagerie'
export const priorityActionKind = (code: string): PriorityActionKind =>
  (code === 'A' || code === 'B') ? 'rendezvous' : 'messagerie'
export const priorityActionLabel = (code: string): string =>
  priorityActionKind(code) === 'rendezvous' ? 'Planifier le rendez-vous' : 'Ouvrir la messagerie'

/** Badge coloré « A · Chaud ». Compact = la lettre seule (colonnes de liste). */
export function PriorityBadge({ code, tiers, compact = false }: { code: string; tiers: PriorityTier[]; compact?: boolean }) {
  if (!code) return null
  const t = tiers.find((x) => x.code === code)
  const tone = priorityTone(code)
  return (
    <span style={{
      display: 'inline-flex', alignItems: 'center', gap: 6, borderRadius: 999, padding: compact ? '3px 9px' : '3px 11px',
      fontSize: '11.5px', fontWeight: 700, whiteSpace: 'nowrap',
      background: tone.bg, color: tone.fg, border: '1px solid ' + tone.br,
    }}>
      <span style={{ width: 7, height: 7, borderRadius: '50%', background: 'currentColor', flex: '0 0 auto' }} />
      {compact ? code : `${code} · ${t?.label ?? ''}`}
    </span>
  )
}

/**
 * L'icône (i) et son infobulle. Au survol comme au clic (indispensable sur
 * mobile, où il n'y a pas de survol). `onAction` ajoute le bouton de renvoi.
 */
export function PriorityInfo({ code, tiers, onAction }: {
  code: string; tiers: PriorityTier[]; onAction?: (kind: PriorityActionKind) => void
}) {
  // Survol et clic sont deux sources distinctes : sans cette séparation, le tap
  // (qui déclenche mouseenter PUIS click sur mobile) refermerait aussitôt ce
  // que le survol vient d'ouvrir.
  const [pinned, setPinned] = useState(false)
  const [hover, setHover] = useState(false)
  const open = pinned || hover
  const box = useRef<HTMLSpanElement>(null)
  // L'icône vit souvent en bout de ligne : l'infobulle s'ancre à droite quand
  // elle déborderait de la fenêtre.
  const [flip, setFlip] = useState(false)
  useEffect(() => {
    if (!open || !box.current) return
    setFlip(box.current.getBoundingClientRect().left + TIP_W + 24 > window.innerWidth)
  }, [open])
  useEffect(() => {
    if (!pinned) return
    const away = (e: MouseEvent) => { if (box.current && !box.current.contains(e.target as Node)) setPinned(false) }
    document.addEventListener('mousedown', away)
    return () => document.removeEventListener('mousedown', away)
  }, [pinned])
  const t = tiers.find((x) => x.code === code)
  if (!t) return null
  return (
    <span ref={box} style={{ position: 'relative', display: 'inline-flex', flex: '0 0 auto' }}
      onMouseEnter={() => setHover(true)} onMouseLeave={() => setHover(false)}>
      <button type="button" onClick={(e) => { e.stopPropagation(); setPinned((o) => !o) }}
        aria-label={`Priorité ${t.code} — ${t.label} : que faire ?`} aria-expanded={open}
        style={{
          width: 17, height: 17, borderRadius: '50%', border: '1px solid rgba(35,34,32,.26)', background: '#fff',
          color: '#8A847C', fontSize: '10px', fontWeight: 700, lineHeight: 1, cursor: 'pointer', fontFamily: 'inherit',
          display: 'inline-flex', alignItems: 'center', justifyContent: 'center', padding: 0,
        }}>i</button>
      {open && (
        <span role="tooltip" onClick={(e) => e.stopPropagation()} style={{
          position: 'absolute', zIndex: 40, top: 'calc(100% + 8px)',
          ...(flip ? { right: -10 } : { left: -10 }), width: TIP_W,
          background: '#232220', color: '#fff', borderRadius: 11, padding: '11px 13px',
          boxShadow: '0 12px 30px rgba(20,19,18,.3)', fontSize: '11.5px', lineHeight: 1.55, textAlign: 'left',
        }}>
          <span style={{ display: 'block', fontSize: '10px', letterSpacing: '.1em', textTransform: 'uppercase', color: '#C9C3B8', fontWeight: 700, marginBottom: 4 }}>{t.range}</span>
          <b style={{ fontWeight: 700 }}>Candidat {t.label.toLowerCase()}.</b> {t.action}
          <span style={{ display: 'block', color: '#C9C3B8', marginTop: 6 }}>Rappel interne : {t.delayLabel}.</span>
          {onAction && (
            <button type="button" onClick={() => { setPinned(false); setHover(false); onAction(priorityActionKind(code)) }}
              style={{
                marginTop: 10, width: '100%', border: 'none', background: '#fff', color: '#232220', borderRadius: 999,
                padding: '8px 0', fontSize: '12px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit',
              }}>{priorityActionLabel(code)} →</button>
          )}
        </span>
      )}
    </span>
  )
}

/**
 * Le sélecteur du formulaire d'ajout : quatre badges, re-cliquer désélectionne.
 * Le (i) porte sur la priorité sélectionnée, ou sur A tant que rien n'est choisi.
 */
export function PriorityPicker({ value, onChange, tiers }: {
  value: string; onChange: (v: string) => void; tiers: PriorityTier[]
}) {
  if (tiers.length === 0) return null
  return (
    <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', alignItems: 'center' }}>
      {tiers.map((t) => {
        const on = value === t.code
        const tone = priorityTone(t.code)
        return (
          <button key={t.code} type="button" onClick={() => onChange(on ? '' : t.code)}
            title={`${t.range} — ${t.action}`}
            style={{
              display: 'inline-flex', alignItems: 'center', gap: 6, borderRadius: 999, padding: '6px 13px',
              fontSize: '12px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit', flex: '0 0 auto',
              background: on ? tone.fg : tone.bg, color: on ? '#fff' : tone.fg,
              border: '1px solid ' + (on ? tone.fg : tone.br),
            }}>
            <span style={{ width: 7, height: 7, borderRadius: '50%', background: 'currentColor', flex: '0 0 auto' }} />
            {t.code} · {t.label}
          </button>
        )
      })}
      <PriorityInfo code={value || tiers[0].code} tiers={tiers} />
    </div>
  )
}

/** « mardi 12 août à 9 h 00 » — échéance d'un rappel, lisible. */
export const dueLabel = (iso: string): string => {
  const d = new Date(iso.replace(' ', 'T'))
  if (isNaN(d.getTime())) return iso
  return d.toLocaleDateString('fr-BE', { weekday: 'long', day: '2-digit', month: 'long' })
    + ' à ' + d.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })
}
