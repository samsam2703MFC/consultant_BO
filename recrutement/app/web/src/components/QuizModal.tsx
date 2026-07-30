import { useState } from 'react'
import { RUBY, MUT, FONT } from '../lib/theme'
import { api } from '../lib/api'

const QUESTIONS = [
  { q: "Où sont fabriqués les pains L'Atelier By ?", opts: ['Dans chaque boutique', 'À Wrocław, en production centralisée', 'Chez un sous-traitant local'], correct: 1 },
  { q: 'Faut-il être boulanger de métier pour se lancer ?', opts: ['Oui, un CAP est exigé', 'La marque vous forme entièrement', 'Seulement pour la pâtisserie'], correct: 1 },
  { q: 'Combien de temps dure le parcours de formation ?', opts: ["12 mois, jusqu'à l'ouverture", 'Une semaine', 'Trois ans'], correct: 0 },
]

export default function QuizModal({
  name,
  onClose,
  onGoBadges,
  onEarned,
}: {
  name: string
  onClose: () => void
  onGoBadges: () => void
  onEarned: () => void
}) {
  const [step, setStep] = useState(0) // 0..2 questions, 3 = done
  const [good, setGood] = useState(0)
  const [earned, setEarned] = useState(false)
  const [score, setScore] = useState(0)
  const done = step === 3
  const q = QUESTIONS[Math.min(step, 2)]

  const answer = (choice: number) => async () => {
    const g = good + (choice === QUESTIONS[Math.min(step, 2)].correct ? 1 : 0)
    if (step >= 2) {
      const s = Math.round((g / QUESTIONS.length) * 100)
      setGood(g); setScore(s); setStep(3)
      try {
        const r = await api.passQuiz(s)
        setEarned(r.earned)
        if (r.earned) onEarned()
      } catch {
        /* réessayable */
      }
    } else {
      setGood(g)
      setStep(step + 1)
    }
  }

  const retry = () => { setStep(0); setGood(0); setEarned(false); setScore(0) }

  return (
    <div
      style={{
        position: 'fixed',
        inset: 0,
        zIndex: 200,
        display: 'flex',
        alignItems: 'center',
        justifyContent: 'center',
        padding: 20,
        background: 'rgba(27,26,24,.5)',
        backdropFilter: 'blur(4px)',
      }}
    >
      <div
        style={{
          position: 'relative',
          background: '#FCFBF8',
          width: '100%',
          maxWidth: 460,
          borderRadius: 18,
          boxShadow: '0 40px 90px -30px rgba(0,0,0,.5)',
          padding: 32,
          animation: 'laPop .3s ease both',
        }}
      >
        <button
          onClick={onClose}
          style={{
            position: 'absolute',
            top: 14,
            right: 14,
            width: 34,
            height: 34,
            borderRadius: '50%',
            border: 'none',
            background: 'transparent',
            color: MUT,
            fontSize: 22,
            lineHeight: 1,
            cursor: 'pointer',
          }}
        >
          ×
        </button>

        {!done && (
          <>
            <p style={{ fontSize: '10.5px', letterSpacing: '.18em', textTransform: 'uppercase', color: RUBY, fontWeight: 500, margin: '0 0 14px' }}>
              Quiz · question {step + 1} / 3
            </p>
            <h3 style={{ fontWeight: 400, fontSize: '21px', lineHeight: 1.25, letterSpacing: '-.01em', margin: '0 0 20px' }}>{q.q}</h3>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
              {q.opts.map((o, oi) => (
                <button
                  key={o}
                  onClick={answer(oi)}
                  className="la-ghost"
                  style={{
                    textAlign: 'left',
                    background: '#fff',
                    border: '1px solid rgba(35,34,32,.14)',
                    borderRadius: 12,
                    padding: '14px 16px',
                    fontFamily: FONT,
                    fontSize: '13.5px',
                    color: '#232220',
                    cursor: 'pointer',
                    transition: 'border-color .2s,color .2s',
                  }}
                >
                  {o}
                </button>
              ))}
            </div>
          </>
        )}

        {done && (
          <div style={{ textAlign: 'center', padding: '8px 0' }}>
            <div
              style={{
                position: 'relative',
                width: 96,
                height: 96,
                margin: '0 auto 18px',
                borderRadius: '50%',
                background: earned ? '#F9EEF0' : '#F4EFE8',
                border: '2px solid ' + (earned ? '#8D1D2C' : 'rgba(35,34,32,.25)'),
                display: 'flex',
                alignItems: 'center',
                justifyContent: 'center',
                overflow: 'hidden',
                animation: 'laPop .5s ease both',
              }}
            >
              <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke={earned ? '#8D1D2C' : '#8A847C'} strokeWidth={1.4} strokeLinecap="round" strokeLinejoin="round">
                <path d="M12 6.5C10 5 7 4.5 4 5.5v12c3-1 6-.5 8 1 2-1.5 5-2 8-1v-12c-3-1-6-.5-8 1z" />
                <path d="M12 6.5v12" />
              </svg>
              {earned && (
                <div
                  style={{
                    position: 'absolute',
                    top: '-50%',
                    left: 0,
                    width: '26%',
                    height: '200%',
                    background: 'linear-gradient(90deg,transparent,rgba(255,255,255,.9),transparent)',
                    animation: 'laShine 3.5s ease-in-out infinite',
                  }}
                />
              )}
            </div>
            <p style={{ fontSize: '10.5px', letterSpacing: '.18em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 8px' }}>
              {earned ? 'Badge débloqué' : `Score : ${score} %`}
            </p>
            <h3 style={{ fontWeight: 400, fontSize: '24px', letterSpacing: '-.01em', margin: '0 0 8px' }}>
              {earned ? 'Connaisseur' : 'Presque !'}
            </h3>
            <p style={{ fontSize: '13.5px', lineHeight: 1.55, color: MUT, margin: '0 auto 22px', maxWidth: '34ch' }}>
              {earned
                ? <>Bravo {name} — {score} % de bonnes réponses. Ce badge rejoint votre collection.</>
                : <>Il faut au moins 2 bonnes réponses sur 3 pour débloquer le badge. Revoyez les vidéos et retentez votre chance.</>}
            </p>
            {earned ? (
              <button
                onClick={onGoBadges}
                className="la-cta"
                style={{
                  display: 'inline-flex',
                  alignItems: 'center',
                  gap: 8,
                  background: RUBY,
                  color: '#fff',
                  border: 'none',
                  borderRadius: 999,
                  padding: '12px 22px',
                  fontSize: '13px',
                  fontWeight: 600,
                  cursor: 'pointer',
                  transition: 'filter .2s,gap .25s',
                }}
              >
                Voir ma collection →
              </button>
            ) : (
              <button
                onClick={retry}
                className="la-cta"
                style={{
                  display: 'inline-flex',
                  alignItems: 'center',
                  gap: 8,
                  background: RUBY,
                  color: '#fff',
                  border: 'none',
                  borderRadius: 999,
                  padding: '12px 22px',
                  fontSize: '13px',
                  fontWeight: 600,
                  cursor: 'pointer',
                  transition: 'filter .2s,gap .25s',
                }}
              >
                Réessayer le quiz
              </button>
            )}
          </div>
        )}
      </div>
    </div>
  )
}
