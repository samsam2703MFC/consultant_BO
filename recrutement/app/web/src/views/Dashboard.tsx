import { useEffect, useState } from 'react'
import { RUBY, ABR, INK, MUT, HAIR } from '../lib/theme'
import { Check } from '../components/Icons'
import type { Bootstrap, Candidate } from '../lib/types'
import { api } from '../lib/api'
import FormModal from '../components/FormModal'

/**
 * Blocs d'accueil de la page unique, en deux zones :
 *   · « top »   — bandeaux (parcours clôturé, dossier validé) + questionnaire à
 *                 compléter : tout en haut de la page, avant le parcours.
 *   · « infos » — « Votre interlocuteur recrutement » + « Votre dossier »,
 *                 juste sous le parcours.
 * L'ancien tableau de bord (hero, tuiles de navigation, tracker) a disparu :
 * la page unique montre déjà chaque section en entier.
 */
export default function Dashboard({ candidate, data, zone }: {
  candidate: Candidate
  data: Bootstrap
  zone: 'top' | 'infos'
}) {
  const n2 = candidate.level === 2

  // Questionnaires posés par le parcours : celui qui attend une réponse ouvre
  // la page, avant tout le reste.
  type PendingForm = { formId: number; title: string; subtitle: string; answeredAt: string | null }
  const [journeyForms, setJourneyForms] = useState<PendingForm[]>([])
  const [openFormId, setOpenFormId] = useState<number | null>(null)
  const loadForms = () => {
    if (zone !== 'top') return
    api.parcours().then((p) => {
      if (!p.ready) return
      const mods: PendingForm[] = []
      p.steps.forEach((st) => {
        if (!st.accessible) return
        st.modules.forEach((m) => {
          const fid = Number((m.config as { formId?: number } | null)?.formId ?? 0)
          if (m.moduleKey === 'questionnaire' && fid > 0) {
            mods.push({ formId: fid, title: m.title, subtitle: m.subtitle, answeredAt: m.answeredAt })
          }
        })
      })
      setJourneyForms(mods)
    }).catch(() => { /* la page vit sans */ })
  }
  useEffect(loadForms, [zone])
  const pendingForm = journeyForms.find((f) => !f.answeredAt) ?? null

  const contactEmail = data.contact?.email || 'franchise@atelierby.be'
  const whatsapp = data.contact?.whatsapp || ''

  const checklist = [
    { text: 'Coordonnées & zone', done: true },
    { text: 'Motivation & profil', done: true },
    { text: 'Capacité de financement', done: n2 },
    { text: 'Entretien découverte', done: false },
  ]

  if (zone === 'top') {
    return (
      <>
        {/* Parcours arrêté : on le dit franchement, avant tout le reste. */}
        {candidate.stopped && (
          <div style={{ background: INK, color: '#fff', animation: 'laUp .5s ease both' }}>
            <div className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '16px 28px' }}>
              <div style={{ fontSize: '15px', fontWeight: 600, letterSpacing: '-.01em' }}>
                {candidate.firstName}, votre parcours de candidature a été clôturé.
              </div>
              <div style={{ fontSize: '12.5px', color: 'rgba(255,255,255,.82)', marginTop: 2 }}>
                Votre espace reste consultable, mais les nouvelles démarches y sont suspendues.
                Pour toute question, écrivez à {contactEmail}.
              </div>
            </div>
          </div>
        )}
        {n2 && !candidate.stopped && (
          <div style={{ background: RUBY, color: '#fff', overflow: 'hidden', position: 'relative', animation: 'laUp .5s ease both' }}>
            <div className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '14px 28px', display: 'flex', alignItems: 'center', gap: 16 }}>
              <div style={{ minWidth: 0 }}>
                <div style={{ fontSize: '14.5px', fontWeight: 600, letterSpacing: '-.01em' }}>
                  Félicitations {candidate.firstName} — votre dossier est validé.
                </div>
                <div style={{ fontSize: '12.5px', color: 'rgba(255,255,255,.82)', marginTop: 2 }}>
                  Votre espace complet est ouvert : emplacements, montage financier et investisseurs sont accessibles.
                </div>
              </div>
              <span style={{ marginLeft: 'auto', fontSize: '10px', letterSpacing: '.16em', textTransform: 'uppercase', color: ABR, fontWeight: 500, whiteSpace: 'nowrap' }}>
                Candidat validé
              </span>
            </div>
          </div>
        )}
        {pendingForm && !candidate.stopped && (
          <div className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '22px 28px 0' }}>
            <div style={{ background: '#fff', border: '1.5px solid ' + RUBY, borderRadius: 18, padding: '22px 26px', display: 'flex', alignItems: 'center', gap: 18, flexWrap: 'wrap', boxShadow: '0 6px 24px rgba(141,29,44,.08)', animation: 'laUp .5s ease both' }}>
              <span style={{ width: 46, height: 46, flex: '0 0 auto', borderRadius: 12, background: '#F9EEF0', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 21 }}>📝</span>
              <div style={{ flex: 1, minWidth: 220 }}>
                <div style={{ fontSize: '11px', letterSpacing: '.18em', textTransform: 'uppercase', color: RUBY, fontWeight: 600, marginBottom: 4 }}>À compléter</div>
                <div style={{ fontSize: '17px', fontWeight: 600, color: INK, letterSpacing: '-.01em' }}>{pendingForm.title}</div>
                <div style={{ fontSize: '13px', color: MUT, marginTop: 3, lineHeight: 1.5 }}>
                  {pendingForm.subtitle || 'Quelques questions avant la suite de votre parcours — deux minutes suffisent.'}
                </div>
              </div>
              <button onClick={() => setOpenFormId(pendingForm.formId)}
                style={{ flex: '0 0 auto', background: RUBY, color: '#fff', border: 'none', borderRadius: 999, padding: '13px 26px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
                Répondre maintenant
              </button>
            </div>
          </div>
        )}
        {openFormId !== null && (
          <FormModal formId={openFormId} onClose={() => setOpenFormId(null)} onSaved={loadForms} />
        )}
      </>
    )
  }

  /* zone « infos » — interlocuteur + dossier, sous le parcours. */
  return (
    <div className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '4px 28px 10px' }}>
      <section className="la-cols" style={{ display: 'grid', gridTemplateColumns: '1.5fr 1fr', gap: 22 }}>
        {/* Votre interlocuteur recrutement */}
        <div style={{ background: '#F9F8F5', border: '1px solid rgba(35,34,32,.08)', borderRadius: 18, padding: '26px 30px', display: 'flex', alignItems: 'center', gap: 22, flexWrap: 'wrap' }}>
          {(() => {
            // Portrait : la photo réglée dans le CRM (équipe), sinon les initiales.
            const photo = data.teamPhotos?.[candidate.interlocutor.trim().toLowerCase()]
            const initials = candidate.interlocutor.trim().split(/\s+/).map((w) => w[0] ?? '').join('').slice(0, 2).toUpperCase() || 'LB'
            return photo
              ? <img src={photo} alt={candidate.interlocutor} style={{ width: 64, height: 64, borderRadius: '50%', objectFit: 'cover', flex: '0 0 auto', border: '1px solid rgba(35,34,32,.1)' }} />
              : <div style={{ width: 64, height: 64, borderRadius: '50%', background: ABR, display: 'flex', alignItems: 'center', justifyContent: 'center', flex: '0 0 auto', color: '#6b4420', fontSize: '20px', fontWeight: 600 }}>{initials}</div>
          })()}
          <div style={{ minWidth: 0, flex: 1 }}>
            <span style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: MUT, fontWeight: 500 }}>Votre interlocuteur recrutement</span>
            <div style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em', marginTop: 3 }}>{candidate.interlocutor}</div>
            <div style={{ fontSize: '13px', color: MUT, marginTop: 2 }}>Une question sur votre parcours ? Il vous répond sous 24 h.</div>
          </div>
          <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
            <a
              className="la-cta"
              href={`mailto:${contactEmail}?subject=${encodeURIComponent(`Question de ${candidate.firstName} ${candidate.lastName} — espace candidat`)}`}
              style={{ display: 'inline-flex', alignItems: 'center', gap: 8, background: RUBY, color: '#fff', border: 'none', borderRadius: 999, padding: '12px 20px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', textDecoration: 'none', transition: 'filter .2s,gap .25s' }}
            >
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round"><path d="M4 5h16v12H7l-3 3z" /></svg>
              Envoyer un message
            </a>
            {whatsapp !== '' && (
              <a
                href={`https://wa.me/${whatsapp}`}
                target="_blank" rel="noreferrer"
                style={{ display: 'inline-flex', alignItems: 'center', gap: 8, background: '#fff', color: INK, border: '1px solid rgba(35,34,32,.14)', borderRadius: 999, padding: '12px 20px', fontSize: '13px', fontWeight: 600, textDecoration: 'none' }}
              >
                WhatsApp
              </a>
            )}
          </div>
        </div>

        {/* Votre dossier */}
        <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, padding: '24px 26px 20px', display: 'flex', flexDirection: 'column' }}>
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'baseline' }}>
            <span style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: MUT, fontWeight: 500 }}>Votre dossier</span>
            <span style={{ fontSize: '28px', fontWeight: 400, color: RUBY, letterSpacing: '-.02em' }}>{candidate.completion}%</span>
          </div>
          <div style={{ height: 7, borderRadius: 999, background: '#F4EFE8', overflow: 'hidden', margin: '12px 0 16px' }}>
            <div style={{ height: '100%', width: candidate.completion + '%', background: 'linear-gradient(90deg,#8D1D2C,#c23a4b)', borderRadius: 999, transition: 'width .4s ease' }} />
          </div>
          {checklist.map((c) => (
            <div key={c.text} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '7px 0', borderTop: '1px solid rgba(35,34,32,.06)' }}>
              <span style={{ width: 18, height: 18, borderRadius: '50%', flex: '0 0 auto', display: 'flex', alignItems: 'center', justifyContent: 'center', background: c.done ? ABR : '#F4EFE8', border: c.done ? 'none' : '1px solid ' + HAIR }}>
                {c.done && <Check size={11} width={2.4} stroke={INK} />}
              </span>
              <span style={{ fontSize: '12.5px', color: c.done ? INK : MUT, whiteSpace: 'nowrap' }}>{c.text}</span>
            </div>
          ))}
        </div>
      </section>
    </div>
  )
}
