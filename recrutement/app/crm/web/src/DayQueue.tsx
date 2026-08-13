/**
 * La file du jour — les rappels échus, traités un par un.
 *
 * Une liste de 43 rappels ne se traite pas : on relit les mêmes noms, on perd
 * sa place, et rien ne dit où on en est. La file impose un ordre (A → D, puis
 * les plus en retard), n'affiche qu'un candidat à la fois avec tout ce qu'il
 * faut pour décider, et fait avancer un compteur.
 *
 * Aucune donnée nouvelle : même source que l'agenda et que « Actions requises ».
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import { createReminder, type PriorityTier, type Reminder } from './api'
import FrDateTimeInput from './FrDateTimeInput'
import { PriorityBadge, dueLabel } from './Priority'
import { clamp, type Candidate, type Stage } from './data'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"
const toDate = (s: string) => new Date(s.replace(' ', 'T'))
const RANK: Record<string, number> = { A: 0, B: 1, C: 2, D: 3, '': 4 }

const btn = (kind: 'pri' | 'amb' | 'plain' | 'ghost' = 'plain'): React.CSSProperties => ({
  display: 'inline-flex', alignItems: 'center', gap: 6, borderRadius: 999, padding: '10px 15px',
  fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT, whiteSpace: 'nowrap',
  background: kind === 'pri' ? ACCENT : kind === 'amb' ? '#FBF6EC' : '#fff',
  color: kind === 'pri' ? '#fff' : kind === 'amb' ? '#8A6215' : kind === 'ghost' ? '#8A847C' : '#3A3833',
  border: '1px solid ' + (kind === 'pri' ? ACCENT : kind === 'amb' ? 'rgba(158,113,35,.35)' : 'rgba(35,34,32,.16)'),
})
const chip: React.CSSProperties = {
  display: 'inline-flex', alignItems: 'center', gap: 5, borderRadius: 999, padding: '3px 10px',
  fontSize: '11px', fontWeight: 600, background: '#F1ECE4', color: '#5C5950', whiteSpace: 'nowrap',
}
const kbd: React.CSSProperties = {
  fontFamily: 'ui-monospace,monospace', fontSize: '10px', background: 'rgba(255,255,255,.22)',
  border: '1px solid currentColor', borderRadius: 5, padding: '0 4px', marginLeft: 5, opacity: .75,
}

export type QueueAction = 'mail' | 'rendezvous' | 'stop' | 'fiche'

export default function DayQueue({ reminders, candidates, stages, priorityTiers, onDone, onAction, onReminders }: {
  reminders: Reminder[]
  candidates: Candidate[]
  stages: Stage[]
  priorityTiers: PriorityTier[]
  /** Marque le rappel traité (même route que l'agenda : relance cyclique comprise). */
  onDone: (id: number) => void
  onAction: (kind: QueueAction, candidate: string) => void
  /** Remonte la file rafraîchie après une replanification. */
  onReminders: (rs: Reminder[]) => void
}) {
  // Échus ou du jour : la charge réelle. Un rappel de la semaine prochaine n'a
  // rien à faire dans la file d'aujourd'hui.
  const due = useMemo(() => {
    const end = new Date(); end.setHours(23, 59, 59, 999)
    return reminders
      .filter((r) => toDate(r.dueAt).getTime() <= end.getTime())
      .sort((a, b) => (RANK[a.priority] ?? 4) - (RANK[b.priority] ?? 4) || toDate(a.dueAt).getTime() - toDate(b.dueAt).getTime())
  }, [reminders])

  // Ce qui vient APRÈS aujourd'hui. Une file vide ne dit pas « rien à faire » :
  // elle dit « rien aujourd'hui ». Sans la suite affichée, on referme l'écran
  // sans savoir si le prochain appel est demain ou dans trois semaines.
  const aVenir = useMemo(() => {
    const finJour = new Date(); finJour.setHours(23, 59, 59, 999)
    return reminders
      .filter((r) => toDate(r.dueAt).getTime() > finJour.getTime())
      .sort((a, b) => toDate(a.dueAt).getTime() - toDate(b.dueAt).getTime())
  }, [reminders])

  // Reportés « à plus tard » dans cette session : ils repassent en fin de file
  // sans rien écrire en base — le rappel reste dû.
  const [skipped, setSkipped] = useState<number[]>([])
  const ordered = useMemo(() => [...due.filter((r) => !skipped.includes(r.id)), ...due.filter((r) => skipped.includes(r.id))], [due, skipped])
  const cur = ordered[0] ?? null

  // Compteur de la session : ce qui a été traité depuis l'ouverture de l'écran.
  const start = useRef<number | null>(null)
  if (start.current == null && due.length > 0) start.current = due.length
  const total = start.current ?? 0
  const doneCount = Math.max(0, total - due.length)

  // Replanification : jour ET heure (« YYYY-MM-DDTHH:mm »). Au téléphone on
  // convient d'un moment, pas d'une journée entière.
  const [again, setAgain] = useState('')
  const [busy, setBusy] = useState(false)
  useEffect(() => { setAgain('') }, [cur?.id])

  const cand = cur ? candidates.find((c) => c.name === cur.candidate) : undefined
  const tier = cur ? priorityTiers.find((t) => t.code === cur.priority) : undefined
  const late = cur ? toDate(cur.dueAt).getTime() < Date.now() : false
  const lateDays = cur ? Math.floor((Date.now() - toDate(cur.dueAt).getTime()) / 86400000) : 0
  // Dernière annotation du candidat : ce qu'on avait retenu du dernier échange.
  const lastNote = cand?.notes?.filter((n) => n.type !== 'appel' && (n.text ?? '').trim() !== '').slice(-1)[0]

  const doDone = () => { if (cur && !busy) onDone(cur.id) }
  const doSkip = () => { if (cur) setSkipped((xs) => (xs.includes(cur.id) ? xs : [...xs, cur.id])) }
  const doAgain = () => {
    if (!cur || !again || busy) return
    setBusy(true)
    // Replanifier = refermer celui-ci et en poser un neuf à la date choisie.
    void createReminder(cur.candidate, again, cur.reason || 'Rappel').then((rs) => {
      if (rs) onReminders(rs)
      onDone(cur.id)
      setBusy(false); setAgain('')
    })
  }

  // Raccourcis clavier : on enchaîne les appels sans lâcher le téléphone.
  // Neutralisés dès qu'on saisit dans un champ, sinon « r » deviendrait
  // impossible à taper dans une date ou une note.
  useEffect(() => {
    const h = (e: KeyboardEvent) => {
      if (!cur || e.metaKey || e.ctrlKey || e.altKey) return
      const t = e.target as HTMLElement | null
      if (t && (/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName) || t.isContentEditable)) return
      if (e.key === 'Enter') { e.preventDefault(); doDone() }
      else if (e.key === 'ArrowRight') { e.preventDefault(); doSkip() }
      else if (e.key === 'r' || e.key === 'R') { e.preventDefault(); document.getElementById('crm-queue-again')?.focus() }
    }
    window.addEventListener('keydown', h)
    return () => window.removeEventListener('keydown', h)
  }, [cur, busy])

  /** « sam. 15/08 · 09:30 » — pour la colonne étroite, où la date longue
   *  mangerait le nom du candidat. */
  const quandCourt = (iso: string) => {
    const d = toDate(iso)
    if (isNaN(d.getTime())) return iso
    return d.toLocaleDateString('fr-BE', { weekday: 'short', day: '2-digit', month: '2-digit' })
      + ' · ' + d.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })
  }

  /** Les prochains rappels, hors aujourd'hui : qui, quand, et à quel titre. */
  const listeAVenir = (max: number, etroit = false) => (
    <>
      {aVenir.slice(0, max).map((r, i) => (
        <button key={r.id} onClick={() => onAction('fiche', r.candidate)} title={`Ouvrir le dossier de ${r.candidate}`}
          style={{
            display: 'flex', alignItems: 'center', gap: 8, width: '100%', textAlign: 'left', fontFamily: FONT,
            padding: '8px 13px', border: 'none', borderTop: i ? '1px solid rgba(35,34,32,.06)' : 'none',
            background: 'none', fontSize: '12px', cursor: 'pointer',
          }}>
          <PriorityBadge code={r.priority} tiers={priorityTiers} compact />
          <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{r.candidate}</span>
          {/* Colonne de largeur fixe : les dates restent alignées. */}
          <span style={{ width: etroit ? 118 : 180, flex: '0 0 auto', textAlign: 'right', color: '#8A847C', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{etroit ? quandCourt(r.dueAt) : dueLabel(r.dueAt)}</span>
        </button>
      ))}
      {aVenir.length > max && (
        <div style={{ padding: '8px 13px', fontSize: '11.5px', color: '#B8B2A8' }}>+ {aVenir.length - max} autre{aVenir.length - max > 1 ? 's' : ''}…</div>
      )}
    </>
  )

  if (due.length === 0) {
    return (
      <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, overflow: 'hidden' }}>
        <div style={{ padding: '20px 22px 16px', textAlign: 'center' }}>
          <div style={{ fontSize: '15px', fontWeight: 600, marginBottom: 4 }}>Rien à appeler aujourd'hui 🎉</div>
          <div style={{ fontSize: '12.5px', color: '#8A847C' }}>
            {aVenir.length === 0
              ? 'Aucun rappel en attente — posez-en un depuis une fiche.'
              : <>Prochain rappel : <b style={{ color: '#232220' }}>{aVenir[0].candidate}</b>, {dueLabel(aVenir[0].dueAt)}.</>}
          </div>
        </div>
        {aVenir.length > 0 && (
          <>
            <div style={{ padding: '9px 13px', background: '#F9F8F5', borderTop: '1px solid rgba(35,34,32,.08)', borderBottom: '1px solid rgba(35,34,32,.08)', fontSize: '10.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 700 }}>
              À venir · {aVenir.length} rappel{aVenir.length > 1 ? 's' : ''}
            </div>
            {listeAVenir(8)}
          </>
        )}
      </div>
    )
  }

  return (
    <div style={{ display: 'flex', gap: 18, alignItems: 'flex-start', flexWrap: 'wrap' }}>
      <div style={{ flex: '1 1 520px', minWidth: 0 }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 11, marginBottom: 13 }}>
          <div style={{ flex: 1, height: 6, borderRadius: 99, background: '#E4DFD6', overflow: 'hidden' }}>
            <div style={{ height: '100%', width: `${total ? Math.round((doneCount / total) * 100) : 0}%`, background: ACCENT, borderRadius: 99, transition: 'width .3s ease' }} />
          </div>
          <span style={{ fontSize: '11.5px', fontWeight: 700, color: '#5C5950', whiteSpace: 'nowrap' }}>
            {doneCount} traité{doneCount > 1 ? 's' : ''} · {due.length} restant{due.length > 1 ? 's' : ''}
          </span>
        </div>

        {cur && (
          <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.12)', borderRadius: 14, padding: '16px 18px' }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
              <button onClick={() => onAction('fiche', cur.candidate)} title="Ouvrir le dossier"
                style={{ border: 'none', background: 'none', padding: 0, fontFamily: FONT, fontSize: '20px', fontWeight: 600, letterSpacing: '-.01em', color: '#232220', cursor: 'pointer', textAlign: 'left' }}>
                {cur.candidate}
              </button>
              <PriorityBadge code={cur.priority} tiers={priorityTiers} compact />
              {late && <span style={{ ...chip, background: ACCENT, color: '#fff' }}>{lateDays >= 1 ? `En retard de ${lateDays} j` : 'Échu'}</span>}
              <span style={{ flex: 1 }} />
              <span style={{ fontSize: '11.5px', color: '#8A847C' }}>
                {cur.zone || 'Localisation en attente'}{cand ? ` · étape ${clamp(cand.stageIdx, stages.length) + 1}/${stages.length}` : ''}
              </span>
            </div>
            <div style={{ fontSize: '12px', color: '#8A847C', marginTop: 4 }}>
              {cur.reason} · {dueLabel(cur.dueAt)}{tier?.action ? <> · <b style={{ color: '#5C5950' }}>{tier.action}</b></> : null}
            </div>

            {lastNote && (
              <div style={{ background: '#F9F8F5', borderLeft: '3px solid #E4DFD6', borderRadius: '0 8px 8px 0', padding: '9px 12px', fontSize: '12.5px', color: '#5C5950', lineHeight: 1.55, margin: '12px 0' }}>
                « {lastNote.text} » <span style={{ color: '#B8B2A8' }}>— {lastNote.author}, {lastNote.date}</span>
              </div>
            )}

            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginTop: lastNote ? 0 : 12 }}>
              {cand?.phone && <span style={chip}>📞 {cand.phone}</span>}
              {cand?.email ? <span style={chip}>✉ {cand.email}</span> : <span style={{ ...chip, background: '#FBEEEF', color: '#9B2C2C' }}>✉ Pas d'e-mail</span>}
              {cur.mailPending
                ? <span style={{ ...chip, background: '#FBF6EC', color: '#8A6215' }}>✉ Modèle {cur.priority} pas encore envoyé</span>
                : tier?.mailSubject ? <span style={{ ...chip, background: '#E7F2EA', color: '#1A6629' }}>✓ Modèle {cur.priority} envoyé</span> : null}
            </div>

            <div style={{ display: 'flex', gap: 9, flexWrap: 'wrap', marginTop: 14 }}>
              <button onClick={doDone} disabled={busy} style={btn('pri')}>📞 Appelé — traité<span style={kbd}>↵</span></button>
              {cur.mailPending && <button onClick={() => onAction('mail', cur.candidate)} style={btn('amb')}>✉ Envoyer le modèle {cur.priority}</button>}
              <button onClick={() => onAction('rendezvous', cur.candidate)} style={btn()}>📅 Rendez-vous</button>
              <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, border: '1px solid rgba(35,34,32,.16)', borderRadius: 999, padding: '4px 6px 4px 12px', background: '#fff' }}>
                <span style={{ fontSize: '12.5px', fontWeight: 600, color: '#3A3833' }}>↻ Replanifier</span>
                {/* Minuit n'est l'heure de personne : un jour choisi au
                    calendrier se pose à 9 h, l'heure reste modifiable. */}
                <FrDateTimeInput id="crm-queue-again" ariaLabel="Replanifier ce rappel au"
                  value={again} onChange={(v) => setAgain(v.endsWith('T00:00') ? v.slice(0, 11) + '09:00' : v)}
                  style={{ width: 186 }} />
                <button onClick={doAgain} disabled={!again || busy}
                  style={{ ...btn('plain'), padding: '5px 11px', fontSize: '12px', opacity: !again || busy ? .45 : 1, cursor: !again || busy ? 'default' : 'pointer' }}>OK</button>
              </span>
              <button onClick={doSkip} style={btn('ghost')}>⏭ Plus tard<span style={{ ...kbd, border: '1px solid rgba(35,34,32,.2)' }}>→</span></button>
              <button onClick={() => onAction('stop', cur.candidate)} style={{ ...btn('ghost'), color: '#9B2C2C', borderColor: 'rgba(155,44,44,.25)' }}>⛔ Hors course</button>
            </div>
          </div>
        )}
        <p style={{ fontSize: '11.5px', color: '#8A847C', lineHeight: 1.6, margin: '10px 0 0' }}>
          Au clavier : <b>↵</b> traité · <b>→</b> plus tard · <b>R</b> replanifier.
        </p>
      </div>

      {/* La file : où l'on en est, et qui vient ensuite. */}
      <div style={{ flex: '0 1 300px', minWidth: 240, background: '#fff', border: '1px solid rgba(35,34,32,.12)', borderRadius: 14, overflow: 'hidden' }}>
        <div style={{ padding: '9px 13px', background: '#F9F8F5', borderBottom: '1px solid rgba(35,34,32,.08)', fontSize: '10.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 700 }}>
          La file · {due.length} rappel{due.length > 1 ? 's' : ''}
        </div>
        {ordered.slice(0, 12).map((r, i) => (
          <div key={r.id} style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '8px 13px', borderBottom: '1px solid rgba(35,34,32,.06)', fontSize: '12px', background: i === 0 ? '#F9EEF0' : undefined, fontWeight: i === 0 ? 600 : 400 }}>
            <PriorityBadge code={r.priority} tiers={priorityTiers} compact />
            <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{r.candidate}</span>
            {skipped.includes(r.id) ? <span title="Reporté à la fin de la file" style={{ color: '#B8B2A8' }}>⏭</span> : i === 0 ? <span style={{ color: ACCENT }}>▸</span> : null}
          </div>
        ))}
        {due.length > 12 && <div style={{ padding: '8px 13px', fontSize: '11.5px', color: '#B8B2A8' }}>+ {due.length - 12} autres…</div>}
        {/* Ce qui suit la journée : vider la file ne doit pas cacher que
            quelqu'un est à rappeler demain matin. */}
        {aVenir.length > 0 && (
          <>
            <div style={{ padding: '9px 13px', background: '#F9F8F5', borderTop: '1px solid rgba(35,34,32,.08)', borderBottom: '1px solid rgba(35,34,32,.08)', fontSize: '10.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 700 }}>
              À venir · {aVenir.length}
            </div>
            {listeAVenir(4, true)}
          </>
        )}
      </div>
    </div>
  )
}
