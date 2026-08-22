/**
 * Journées d'immersion en boutique — l'onglet de la fiche candidat.
 *
 * Une journée porte plusieurs accompagnants, et chacun rend SA fiche : c'est
 * la demande du métier (plusieurs personnes encadrent la même journée) et
 * c'est aussi ce qui permet de comparer deux regards sur la même journée.
 *
 * Ce document ne sort jamais vers le candidat. Il n'y a donc ici aucun bouton
 * qui lui écrive quoi que ce soit : les seuls e-mails partent aux
 * accompagnants et au responsable recrutement.
 */
import { useState } from 'react'
import type { ImmersionDay, ImmersionEval } from './api'
import { createImmersionDay, resendImmersionLink, deleteImmersionDay } from './api'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const AMBRE = '#8A6215'
const VIOLET = '#4B3F7A'
const MUT = '#8A847C'
const BD = 'rgba(35,34,32,.1)'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

const btn: React.CSSProperties = {
  border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999,
  padding: '7px 13px', fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT,
}
const primary: React.CSSProperties = { ...btn, background: ACCENT, borderColor: ACCENT, color: '#fff', padding: '9px 16px', fontSize: '12.5px' }
const champ: React.CSSProperties = {
  border: '1px solid rgba(35,34,32,.16)', borderRadius: 10, padding: '9px 11px',
  fontSize: '13px', fontFamily: FONT, background: '#fff', color: '#232220', width: '100%', boxSizing: 'border-box',
}
const lb: React.CSSProperties = { display: 'block', fontSize: '10px', letterSpacing: '.1em', textTransform: 'uppercase', color: MUT, fontWeight: 600, marginBottom: 5 }

const frDate = (iso: string) => {
  const d = new Date(iso + 'T00:00:00')
  return Number.isFinite(d.getTime()) ? d.toLocaleDateString('fr-BE', { day: '2-digit', month: 'long', year: 'numeric' }) : iso
}
/** Durée de présence, à partir des deux heures saisies par l'accompagnant. */
const duree = (a: string, b: string) => {
  const m = (h: string) => { const [x, y] = h.split(':').map(Number); return Number.isFinite(x) && Number.isFinite(y) ? x * 60 + y : NaN }
  const d = m(b) - m(a)
  if (!Number.isFinite(d) || d <= 0) return ''
  return `${Math.floor(d / 60)} h ${String(d % 60).padStart(2, '0')}`
}

/** Le verdict de la journée, dit en clair — y compris quand il n'y en a pas. */
function VerdictJour({ d }: { d: ImmersionDay }) {
  const rendus = d.evals.filter((e) => e.submittedAt).length
  if (d.decision === 'partiel') {
    return <span style={{ ...pill, background: '#FBF6EC', color: AMBRE }}>⏳ {rendus}/{d.evals.length} rendue{d.evals.length > 1 ? 's' : ''}</span>
  }
  if (d.decision === 'GO') return <span style={{ ...pill, background: '#E7F2EA', color: VERT }}>✓ GO</span>
  if (d.decision === 'NOGO') return <span style={{ ...pill, background: '#FBEEEF', color: '#9B2C2C' }}>⛔ NO GO</span>
  return <span style={{ ...pill, background: '#EFEDF6', color: VIOLET }}>⚖ Avis divergents</span>
}
const pill: React.CSSProperties = { borderRadius: 999, padding: '4px 11px', fontSize: '11px', fontWeight: 700, whiteSpace: 'nowrap' }

/** Une évaluation : rendue (on la déplie) ou en attente (on relance). */
function LigneEval({ e, onFlash }: { e: ImmersionEval; onFlash: (ok: boolean, t: string) => void }) {
  const [ouvert, setOuvert] = useState(false)
  const [envoi, setEnvoi] = useState(false)
  const rendu = !!e.submittedAt
  const teinte = e.decision === 'GO' ? VERT : e.decision === 'NOGO' ? '#9B2C2C' : MUT
  return (
    <div style={{ border: '1px solid ' + BD, borderRadius: 12, padding: '12px 14px', background: '#fff', marginBottom: 8 }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
        <div style={{ flex: 1, minWidth: 160 }}>
          <div style={{ fontSize: '13.5px', fontWeight: 600 }}>
            {e.hostName}
            {e.hostRole ? <span style={{ fontWeight: 400, color: MUT }}> — {e.hostRole}</span> : null}
          </div>
          <div style={{ fontSize: '11.5px', color: MUT, marginTop: 2 }}>
            {rendu
              ? <>{e.arrivee} → {e.depart}{duree(e.arrivee, e.depart) ? <span style={{ color: '#C9C4BB' }}> ({duree(e.arrivee, e.depart)})</span> : null}</>
              : <>Lien envoyé à {e.hostEmail}{e.sentAt ? ' · ' + e.sentAt.slice(0, 10) : ''}</>}
          </div>
        </div>
        {rendu ? (
          <>
            <div style={{ textAlign: 'right', flex: '0 0 auto' }}>
              <div style={{ fontSize: '21px', fontWeight: 600, letterSpacing: '-.02em', color: teinte }}>
                {e.score}<span style={{ fontSize: '12px', color: MUT, fontWeight: 400 }}>/50</span>
              </div>
            </div>
            <span style={{ ...pill, background: e.decision === 'GO' ? '#E7F2EA' : '#FBEEEF', color: teinte, flex: '0 0 auto' }}>
              {e.decision === 'GO' ? 'GO' : 'NO GO'}
            </span>
            <button style={{ ...btn, flex: '0 0 auto' }} onClick={() => setOuvert((v) => !v)}>{ouvert ? 'Replier' : 'Voir le détail'}</button>
          </>
        ) : (
          <button style={{ ...btn, flex: '0 0 auto' }} disabled={envoi}
            title="Régénère un lien et le renvoie à cette adresse."
            onClick={async () => {
              setEnvoi(true)
              const err = await resendImmersionLink(e.id)
              setEnvoi(false)
              onFlash(!err, err ?? `Lien renvoyé à ${e.hostEmail}.`)
            }}>{envoi ? '…' : '✉ Renvoyer le lien'}</button>
        )}
      </div>

      {rendu && ouvert && (
        <div style={{ marginTop: 12, paddingTop: 12, borderTop: '1px solid ' + BD }}>
          <div style={{ fontSize: '11.5px', color: teinte, fontWeight: 600, marginBottom: 10 }}>{e.lecture.texte}</div>
          <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginBottom: 12 }}>
            {['Rythme et présence', 'Contact client', 'Engagement', 'Questions et curiosité', 'Lucidité et projection'].map((q, i) => (
              <span key={q} title={q} style={{ border: '1px solid ' + BD, borderRadius: 9, padding: '5px 9px', fontSize: '11px', color: '#5C5950' }}>
                {q} <b style={{ color: '#232220' }}>{e.notes[i] ?? '—'}</b>
              </span>
            ))}
          </div>
          {[['Justification', e.justification], ['Verbatim du candidat', e.verbatim], ['À creuser au prochain rendez-vous', e.aCreuser]]
            .filter(([, v]) => (v ?? '').trim() !== '')
            .map(([t, v]) => (
              <div key={t as string} style={{ marginBottom: 9 }}>
                <div style={lb}>{t}</div>
                <div style={{ fontSize: '12.5px', lineHeight: 1.6, color: '#5C5950', whiteSpace: 'pre-wrap' }}>{v}</div>
              </div>
            ))}
        </div>
      )}
    </div>
  )
}

export function ImmersionTab({ candidate, days, emplacements, onDays, onFlash }: {
  candidate: string
  days: ImmersionDay[]
  /** Emplacements actifs — le point de vente se choisit dedans (décision client). */
  emplacements: { id: number; label: string }[]
  onDays: (d: ImmersionDay[]) => void
  onFlash: (ok: boolean, t: string) => void
}) {
  const [ouvrir, setOuvrir] = useState(false)
  const [date, setDate] = useState('')
  const [oppId, setOppId] = useState('')
  const [hosts, setHosts] = useState<{ name: string; role: string; email: string }[]>([{ name: '', role: '', email: '' }])
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')

  const patch = (i: number, p: Partial<{ name: string; role: string; email: string }>) =>
    setHosts((l) => l.map((h, hi) => (hi === i ? { ...h, ...p } : h)))

  const creer = async () => {
    setErr('')
    const propres = hosts
      .map((h) => ({ name: h.name.trim(), role: h.role.trim(), email: h.email.trim() }))
      .filter((h) => h.name !== '' && /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(h.email))
    if (!date) { setErr("Indiquez la date de l'immersion."); return }
    if (!propres.length) { setErr('Indiquez au moins un accompagnant, avec son nom et une adresse e-mail valide.'); return }
    setBusy(true)
    const opp = emplacements.find((o) => String(o.id) === oppId)
    const r = await createImmersionDay({ candidate, date, oppId: opp ? opp.id : null, spot: opp?.label ?? '', hosts: propres })
    setBusy(false)
    if (typeof r === 'string') { setErr(r); return }
    onDays(r.days)
    setOuvrir(false); setDate(''); setOppId(''); setHosts([{ name: '', role: '', email: '' }])
    // Une journée créée dont les liens ne sont pas partis doit se voir : sans
    // ça, on attendrait une évaluation que personne n'a été invité à remplir.
    onFlash(r.failed.length === 0,
      r.failed.length === 0
        ? `Journée du ${frDate(date)} créée — ${r.sent} lien${r.sent > 1 ? 's' : ''} envoyé${r.sent > 1 ? 's' : ''}.`
        : `Journée créée, mais le lien n'est pas parti à : ${r.failed.join(', ')}. Utilisez « Renvoyer le lien ».`)
  }

  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap', marginBottom: 12 }}>
        <span style={{ fontSize: '12.5px', color: MUT }}>
          {days.length === 0 ? 'Aucune journée d’immersion' : `${days.length} journée${days.length > 1 ? 's' : ''} d’immersion`}
        </span>
        {!ouvrir && <button style={primary} onClick={() => setOuvrir(true)}>+ Organiser une journée d'immersion</button>}
      </div>

      {ouvrir && (
        <div style={{ border: '1px solid rgba(141,29,44,.25)', borderRadius: 14, padding: '16px 18px', background: '#FDFBFA', marginBottom: 14 }}>
          <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 12, marginBottom: 14 }}>
            <div>
              <label style={lb}>Date de l'immersion *</label>
              <input type="date" value={date} onChange={(e) => setDate(e.target.value)} style={champ} />
            </div>
            <div>
              <label style={lb}>Point de vente</label>
              <select value={oppId} onChange={(e) => setOppId(e.target.value)} style={{ ...champ, cursor: 'pointer' }}>
                <option value="">— à préciser —</option>
                {emplacements.map((o) => <option key={o.id} value={String(o.id)}>{o.label}</option>)}
              </select>
            </div>
          </div>

          <div style={lb}>Accompagnants — chacun reçoit son propre lien</div>
          {hosts.map((h, i) => (
            <div key={i} style={{ display: 'flex', gap: 8, marginBottom: 8, flexWrap: 'wrap' }}>
              <input value={h.name} onChange={(e) => patch(i, { name: e.target.value })} placeholder="Nom" style={{ ...champ, flex: '1 1 150px' }} />
              <input value={h.role} onChange={(e) => patch(i, { role: e.target.value })} placeholder="Fonction — franchisé, responsable…" style={{ ...champ, flex: '1 1 170px' }} />
              <input value={h.email} onChange={(e) => patch(i, { email: e.target.value })} placeholder="adresse@exemple.be" type="email" style={{ ...champ, flex: '1 1 190px' }} />
              {hosts.length > 1 && (
                <button style={{ ...btn, color: ACCENT, flex: '0 0 auto' }} onClick={() => setHosts((l) => l.filter((_, hi) => hi !== i))} title="Retirer">✕</button>
              )}
            </div>
          ))}
          <button style={btn} onClick={() => setHosts((l) => [...l, { name: '', role: '', email: '' }])} disabled={hosts.length >= 10}>
            + Ajouter un accompagnant
          </button>

          <p style={{ fontSize: '11.5px', color: MUT, lineHeight: 1.55, margin: '12px 0 0' }}>
            Chaque accompagnant reçoit un lien personnel pour remplir sa fiche <b>le jour même</b>, sans compte CRM.
            Rien ne se décide tant qu'ils n'ont pas tous rendu. <b>Aucun message ne part au candidat.</b>
          </p>

          {err && <p style={{ fontSize: '12.5px', color: ACCENT, fontWeight: 600, margin: '10px 0 0' }}>⚠ {err}</p>}

          <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8, marginTop: 14 }}>
            <button style={btn} onClick={() => { setOuvrir(false); setErr('') }}>Annuler</button>
            <button style={{ ...primary, opacity: busy ? 0.6 : 1 }} disabled={busy} onClick={creer}>
              {busy ? '…' : 'Créer et envoyer les liens'}
            </button>
          </div>
        </div>
      )}

      {days.length === 0 && !ouvrir && (
        <p style={{ fontSize: '12.5px', color: '#B8B2A8', lineHeight: 1.6, margin: 0 }}>
          Aucune journée d'immersion pour ce candidat. Organisez-en une : chaque accompagnant recevra un lien
          pour évaluer la journée, et le responsable recrutement recevra le score et la décision.
        </p>
      )}

      {days.map((d) => (
        <div key={d.id} style={{ border: '1px solid ' + BD, borderRadius: 14, padding: '14px 16px', marginBottom: 12, background: '#FCFBF8' }}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginBottom: 11 }}>
            <VerdictJour d={d} />
            <span style={{ fontSize: '14px', fontWeight: 600 }}>{frDate(d.date)}</span>
            {d.spot ? <span style={{ fontSize: '12.5px', color: MUT }}>· {d.spot}</span> : null}
            {d.scoreMoyen !== null && d.evals.length > 1 && (
              <span style={{ fontSize: '12px', color: MUT }}>· moyenne <b style={{ color: '#232220' }}>{d.scoreMoyen}</b>/50</span>
            )}
            <span style={{ marginLeft: 'auto', display: 'flex', gap: 8 }}>
              {d.evals.every((e) => !e.submittedAt) && (
                <button style={{ ...btn, color: ACCENT }}
                  onClick={async () => {
                    if (!window.confirm(`Supprimer la journée du ${frDate(d.date)} ?\n\nLes liens envoyés aux accompagnants cesseront de fonctionner.`)) return
                    const r = await deleteImmersionDay(d.id)
                    if (typeof r === 'string') onFlash(false, r); else { onDays(r.days); onFlash(true, 'Journée supprimée.') }
                  }}>Supprimer</button>
              )}
            </span>
          </div>

          {d.decision === 'divergent' && (
            <div style={{ background: '#EFEDF6', border: '1px solid rgba(75,63,122,.2)', borderRadius: 10, padding: '10px 13px', marginBottom: 10, fontSize: '12.5px', color: VIOLET, lineHeight: 1.55 }}>
              <b>Les accompagnants ne sont pas d'accord.</b> Rien n'a été décidé automatiquement : ni statut, ni clôture.
              L'arbitrage vous revient — un rappel a été posé et le responsable recrutement prévenu.
            </div>
          )}

          {d.evals.map((e) => <LigneEval key={e.id} e={e} onFlash={onFlash} />)}
        </div>
      ))}
    </div>
  )
}
