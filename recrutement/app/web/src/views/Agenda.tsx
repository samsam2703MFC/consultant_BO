import { useState } from 'react'
import { RUBY, ABR, INK, MUT, HAIR, FONT } from '../lib/theme'
import { Clock, Check } from '../components/Icons'
import BackButton from '../components/BackButton'
import { api } from '../lib/api'
import type { Agenda as AgendaData } from '../lib/types'

export default function Agenda({
  agenda,
  level,
  onBack,
  onBooked,
}: {
  agenda: AgendaData
  level: number
  onBack: () => void
  onBooked: () => void
}) {
  const [chosen, setChosen] = useState<string | null>(agenda.booked)

  const book = async (slotId: number, label: string) => {
    setChosen(label) // optimistic
    try {
      const r = await api.book(slotId)
      setChosen(r.booked)
      onBooked() // le tableau de bord reflète le rendez-vous aussitôt
    } catch {
      /* keep optimistic value in demo */
    }
  }

  const chip = (selected: boolean): React.CSSProperties => ({
    display: 'inline-flex',
    alignItems: 'center',
    gap: 7,
    padding: '10px 15px',
    borderRadius: 999,
    border: '1px solid ' + (selected ? RUBY : HAIR),
    background: selected ? '#F9EEF0' : '#fff',
    color: selected ? RUBY : INK,
    fontSize: '13px',
    fontWeight: 500,
    cursor: 'pointer',
    fontFamily: FONT,
    transition: 'all .2s',
    whiteSpace: 'nowrap',
  })

  return (
    <main className="la-pad" style={{ maxWidth: 920, margin: '0 auto', padding: '32px 28px 72px', animation: 'laUp .35s ease both' }}>
      <BackButton onClick={onBack} />
      <div style={{ marginBottom: 24 }}>
        <p style={{ fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 12px' }}>Rendez-vous</p>
        <h1 style={{ fontWeight: 400, fontSize: '32px', letterSpacing: '-.02em', margin: '0 0 10px' }}>Réservez votre entretien découverte</h1>
        <p style={{ fontSize: '14.5px', lineHeight: 1.55, color: MUT, margin: 0, maxWidth: '56ch' }}>Un premier échange pour parler de votre projet, votre zone et vos questions.</p>
      </div>

      <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, overflow: 'hidden', boxShadow: '0 1px 2px rgba(28,59,46,.04)', marginBottom: 20 }}>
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
                <span style={{ width: 34, height: 34, borderRadius: '50%', background: ABR, color: '#6b4420', display: 'flex', alignItems: 'center', justifyContent: 'center', flex: '0 0 auto', fontSize: '12px', fontWeight: 600 }}>PB</span>
                <span style={{ fontSize: '13.5px', color: INK }}>avec Pierre Boseret</span>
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

        {chosen && (
          <div style={{ display: 'flex', alignItems: 'center', gap: 12, margin: '0 22px 22px', background: '#F9EEF0', border: '1px solid rgba(141,29,44,.16)', borderRadius: 12, padding: '15px 18px', animation: 'laUp .25s ease both' }}>
            <span style={{ width: 34, height: 34, borderRadius: '50%', background: RUBY, display: 'flex', alignItems: 'center', justifyContent: 'center', flex: '0 0 auto' }}>
              <Check size={16} width={2.2} stroke="#fff" />
            </span>
            <div style={{ flex: 1, minWidth: 0 }}>
              <div style={{ fontSize: '13.5px', fontWeight: 600, color: INK }}>Créneau réservé — {chosen}</div>
              <div style={{ fontSize: '12.5px', color: MUT }}>Un lien de visioconférence vous a été envoyé par e-mail.</div>
            </div>
          </div>
        )}
      </div>

      {level === 2 && (
        <div style={{ display: 'flex', alignItems: 'center', gap: 22, background: RUBY, color: '#fff', borderRadius: 18, padding: '26px 30px', flexWrap: 'wrap' }}>
          <div style={{ flex: 1, minWidth: 220 }}>
            <span style={{ fontSize: '10.5px', letterSpacing: '.18em', textTransform: 'uppercase', color: ABR, fontWeight: 500 }}>Prochaine invitation</span>
            <h3 style={{ fontWeight: 400, fontSize: '23px', letterSpacing: '-.01em', margin: '8px 0 6px' }}>Discovery Day en boutique</h3>
            <p style={{ fontSize: '13.5px', lineHeight: 1.55, color: 'rgba(255,255,255,.82)', margin: 0, maxWidth: '46ch' }}>
              Passez une matinée à Wavre : rencontrez l'équipe, mettez la main à la pâte et vivez une vraie journée L'Atelier By.
            </p>
          </div>
          <button className="la-cta" style={{ display: 'inline-flex', alignItems: 'center', gap: 8, background: '#fff', color: RUBY, border: 'none', borderRadius: 999, padding: '13px 22px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', transition: 'filter .2s,gap .25s' }}>
            Choisir une date →
          </button>
        </div>
      )}
    </main>
  )
}
