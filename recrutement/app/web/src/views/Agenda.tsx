import { useState } from 'react'
import { RUBY, INK, MUT, HAIR, FONT } from '../lib/theme'
import { Clock, Check } from '../components/Icons'
import HostAvatar from '../components/HostAvatar'
import { api } from '../lib/api'
import type { Agenda as AgendaData } from '../lib/types'

/**
 * Rendez-vous & entretien.
 *
 * Si un créneau est réservé, la confirmation mène la section — les autres
 * créneaux ne réapparaissent que si le candidat veut changer. L'hôte affiché
 * est son vrai interlocuteur (photo réglée dans le CRM), plus un « PB » figé.
 */
export default function Agenda({
  agenda,
  interlocutor,
  interlocutorPhoto,
  onBack: _onBack,
  onBooked,
}: {
  agenda: AgendaData
  interlocutor: string
  interlocutorPhoto?: string
  level?: number
  onBack: () => void
  onBooked: () => void
}) {
  const [chosen, setChosen] = useState<string | null>(agenda.booked)
  const [changing, setChanging] = useState(false)
  const [bookErr, setBookErr] = useState('')

  const book = async (slotId: number, label: string) => {
    // Optimiste, mais JAMAIS de fausse confirmation : si l'enregistrement
    // échoue (session expirée, créneau déjà pris, panne), on revient à l'état
    // précédent, on ré-affiche les créneaux et on le dit clairement.
    const prev = chosen
    const prevChanging = changing
    setChosen(label)
    setChanging(false)
    setBookErr('')
    try {
      const r = await api.book(slotId)
      setChosen(r.booked)
      onBooked() // le reste de la page reflète le rendez-vous aussitôt
    } catch {
      setChosen(prev)
      setChanging(prevChanging || !prev)
      setBookErr("La réservation n'a pas pu être enregistrée — le créneau est peut-être déjà pris ou votre session a expiré. Rechargez la page et réessayez.")
    }
  }

  const chip = (selected: boolean): React.CSSProperties => ({
    display: 'inline-flex', alignItems: 'center', gap: 7, padding: '10px 15px', borderRadius: 999,
    border: '1px solid ' + (selected ? RUBY : HAIR), background: selected ? '#F9EEF0' : '#fff',
    color: selected ? RUBY : INK, fontSize: '13px', fontWeight: 500, cursor: 'pointer',
    fontFamily: FONT, transition: 'all .2s', whiteSpace: 'nowrap',
  })

  const showSlots = !chosen || changing

  return (
    <main className="la-pad" style={{ maxWidth: 920, margin: '0 auto', padding: '32px 28px 56px', animation: 'laUp .35s ease both' }}>
      <div style={{ marginBottom: 22 }}>
        <p style={{ fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 12px' }}>Rendez-vous & entretien</p>
        <h1 style={{ fontWeight: 400, fontSize: '30px', letterSpacing: '-.02em', margin: '0 0 8px' }}>
          {chosen && !changing ? 'Votre entretien est réservé' : 'Réservez votre entretien découverte'}
        </h1>
        <p style={{ fontSize: '14.5px', lineHeight: 1.55, color: MUT, margin: 0, maxWidth: '56ch' }}>
          Un premier échange pour parler de votre projet, votre zone et vos questions.
        </p>
      </div>

      {bookErr && (
        <div role="alert" style={{ background: '#FBEEEF', border: '1px solid rgba(155,44,44,.28)', color: '#9B2C2C', borderRadius: 12, padding: '12px 16px', fontSize: '13px', fontWeight: 500, lineHeight: 1.5, marginBottom: 18 }}>
          {bookErr}
        </div>
      )}

      {/* Confirmation en tête quand le rendez-vous est pris. */}
      {chosen && (
        <div style={{ display: 'flex', alignItems: 'center', gap: 16, background: '#fff', border: '1.5px solid ' + RUBY, borderRadius: 18, padding: '20px 24px', flexWrap: 'wrap', marginBottom: 18, boxShadow: '0 6px 24px rgba(141,29,44,.08)' }}>
          <span style={{ width: 42, height: 42, borderRadius: '50%', background: RUBY, display: 'flex', alignItems: 'center', justifyContent: 'center', flex: '0 0 auto' }}>
            <Check size={18} width={2.2} stroke="#fff" />
          </span>
          <div style={{ flex: 1, minWidth: 200 }}>
            <div style={{ fontSize: '15.5px', fontWeight: 600, color: INK }}>{chosen}</div>
            <div style={{ fontSize: '12.5px', color: MUT, marginTop: 2 }}>
              45 minutes en visioconférence avec {interlocutor} — le lien vous a été envoyé par e-mail.
            </div>
          </div>
          {agenda.days.length > 0 && (
            <button onClick={() => setChanging((v) => !v)}
              style={{ flex: '0 0 auto', background: 'transparent', border: '1px solid rgba(35,34,32,.16)', color: '#5C5950', borderRadius: 999, padding: '10px 18px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }}>
              {changing ? 'Garder ce créneau' : 'Changer de créneau'}
            </button>
          )}
        </div>
      )}

      {showSlots && (
        <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, overflow: 'hidden', boxShadow: '0 1px 2px rgba(28,59,46,.04)' }}>
          <div className="la-cols" style={{ display: 'grid', gridTemplateColumns: '280px 1fr' }}>
            <div style={{ background: '#F9F8F5', borderRight: '1px solid rgba(35,34,32,.07)', padding: '26px 26px' }}>
              <span style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: MUT, fontWeight: 600 }}>L'entretien</span>
              <h2 style={{ fontWeight: 400, fontSize: '21px', letterSpacing: '-.01em', margin: '8px 0 20px' }}>Entretien découverte</h2>
              <div style={{ display: 'flex', flexDirection: 'column', gap: 15 }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
                  <span style={{ width: 34, height: 34, borderRadius: 9, background: '#fff', border: '1px solid rgba(35,34,32,.1)', display: 'flex', alignItems: 'center', justifyContent: 'center', flex: '0 0 auto' }}><Clock size={16} stroke={RUBY} /></span>
                  <span style={{ fontSize: '13.5px', color: INK }}>45 minutes</span>
                </div>
                <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
                  <span style={{ width: 34, height: 34, borderRadius: 9, background: '#fff', border: '1px solid rgba(35,34,32,.1)', display: 'flex', alignItems: 'center', justifyContent: 'center', flex: '0 0 auto' }}>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke={RUBY} strokeWidth={1.6} strokeLinecap="round" strokeLinejoin="round"><rect x="3" y="6" width="13" height="12" rx="2" /><path d="M16 10l5-3v10l-5-3z" /></svg>
                  </span>
                  <span style={{ fontSize: '13.5px', color: INK }}>Visioconférence</span>
                </div>
                <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
                  <HostAvatar photo={interlocutorPhoto} name={interlocutor} size={34} />
                  <span style={{ fontSize: '13.5px', color: INK }}>avec {interlocutor}</span>
                </div>
              </div>
            </div>

            <div style={{ padding: '26px 28px' }}>
              <span style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: MUT, fontWeight: 600 }}>Créneaux disponibles</span>
              {agenda.days.length === 0 && (
                <p style={{ fontSize: '13.5px', lineHeight: 1.6, color: MUT, margin: '14px 0 0', maxWidth: '46ch' }}>
                  Aucun créneau proposé pour le moment — votre interlocuteur vous contactera pour convenir d'un rendez-vous.
                </p>
              )}
              <div style={{ marginTop: 16, display: 'flex', flexDirection: 'column', gap: 16 }}>
                {agenda.days.map((d) => (
                  <div key={d.day}>
                    <div style={{ fontSize: '12px', color: MUT, fontWeight: 500, marginBottom: 9 }}>{d.day}</div>
                    <div style={{ display: 'flex', flexWrap: 'wrap', gap: 9 }}>
                      {d.times.map((t) => {
                        const label = `${d.day} · ${t.label}`
                        return (
                          <button key={t.id} className="la-slot" onClick={() => book(t.id, label)} style={chip(label === chosen)}>
                            <Clock size={13} width={1.7} />
                            {t.label}
                          </button>
                        )
                      })}
                    </div>
                  </div>
                ))}
              </div>
            </div>
          </div>
        </div>
      )}
    </main>
  )
}
