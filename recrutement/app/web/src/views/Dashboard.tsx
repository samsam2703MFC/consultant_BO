import { useEffect, useState, type ReactNode } from 'react'
import { RUBY, ABR, INK, MUT, FNT, HAIR } from '../lib/theme'
import { Check } from '../components/Icons'
import ModuleCard from '../components/ModuleCard'
import type { Bootstrap, Candidate, Step } from '../lib/types'
import { api } from '../lib/api'
import FormModal from '../components/FormModal'
import type { View } from '../App'

const mIcon = (children: ReactNode) => (
  <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke={RUBY} strokeWidth={1.5} strokeLinecap="round" strokeLinejoin="round">
    {children}
  </svg>
)

export default function Dashboard({
  candidate,
  steps,
  data,
  sections,
  onNav,
}: {
  candidate: Candidate
  steps: Step[]
  data: Bootstrap
  sections: NonNullable<Bootstrap['sections']>
  onNav: (v: View) => void
}) {
  const n2 = candidate.level === 2
  const n1 = !n2
  const completion = candidate.completion

  // Questionnaires posés par le parcours (micro-modules des étapes atteintes).
  // Celui qui attend une réponse passe en PREMIÈRE tuile de la page : c'est la
  // prochaine action du candidat, avant tout le reste.
  type PendingForm = { formId: number; title: string; subtitle: string; answeredAt: string | null }
  const [journeyForms, setJourneyForms] = useState<PendingForm[]>([])
  const [openFormId, setOpenFormId] = useState<number | null>(null)
  const loadForms = () => {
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
    }).catch(() => { /* le tableau de bord vit sans */ })
  }
  useEffect(loadForms, [])
  const pendingForm = journeyForms.find((f) => !f.answeredAt) ?? null

  // Compteurs réels du candidat — rien d'inventé.
  const badgesEarned = data.badges.filter((b) => b.earned).length
  const videosSeen = data.videos.filter((v) => v.progress >= 100).length
  const docsToRead = data.documents.filter((d) => d.status === 'a_lire' && !d.locked).length
  const availableSpots = data.opportunities.filter((o) => o.kind === 'avail').length
  const nextVideo = sections.videos ? data.videos.find((v) => !v.locked && v.progress < 100) : undefined
  const moduleCount = Number(sections.badges) + Number(sections.videos) + Number(sections.documents)
    + Number(sections.investors) + Number(sections.map) + Number(sections.agenda)
  const contactEmail = data.contact?.email || 'franchise@atelierby.be'
  const whatsapp = data.contact?.whatsapp || ''

  const checklist = [
    { text: 'Coordonnées & zone', done: true },
    { text: 'Motivation & profil', done: true },
    { text: 'Capacité de financement', done: n2 },
    { text: 'Entretien découverte', done: false },
  ]

  const gated = (v: View) => () => {
    if (n1) return
    onNav(v)
  }

  return (
    <>
      {/* Parcours arrêté : on le dit franchement, avant tout le reste, et on
          n'affiche évidemment plus le bandeau « dossier validé ». */}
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
      {n2 && !candidate.stopped && (
        <div style={{ background: RUBY, color: '#fff', overflow: 'hidden', position: 'relative', animation: 'laUp .5s ease both' }}>
          <div className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '16px 28px', display: 'flex', alignItems: 'center', gap: 16 }}>
            <svg width="34" height="34" viewBox="0 0 48 48" fill="none" stroke={ABR} strokeWidth={1.6} strokeLinecap="round" strokeLinejoin="round" style={{ flex: '0 0 auto' }}>
              <path d="M24 6c-2 8-2 20 0 36M24 6c2 8 2 20 0 36" />
              <path d="M18 12c-1 6-1 15 1 24M30 12c1 6 1 15-1 24M13 20c0 6 1 12 3 17M35 20c0 6-1 12-3 17" />
            </svg>
            <div style={{ minWidth: 0 }}>
              <div style={{ fontSize: '15px', fontWeight: 600, letterSpacing: '-.01em' }}>
                Félicitations {candidate.firstName} — votre dossier est validé.
              </div>
              <div style={{ fontSize: '12.5px', color: 'rgba(255,255,255,.82)', marginTop: 2 }}>
                Votre espace complet est ouvert : emplacements, montage financier et investisseurs sont désormais accessibles.
              </div>
            </div>
            <span style={{ marginLeft: 'auto', fontSize: '10px', letterSpacing: '.16em', textTransform: 'uppercase', color: ABR, fontWeight: 500, whiteSpace: 'nowrap' }}>
              Candidat validé
            </span>
          </div>
        </div>
      )}

      <main className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '40px 28px 72px' }}>
        {/* HERO */}
        <section style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-end', gap: 24, flexWrap: 'wrap', marginBottom: 36 }}>
          <div style={{ maxWidth: 640 }}>
            <p style={{ fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 16px' }}>
              Espace candidat · {candidate.zone}
            </p>
            <h1 className="la-hero-h" style={{ fontWeight: 400, fontSize: '40px', lineHeight: 1.12, letterSpacing: '-.02em', margin: '0 0 16px' }}>
              Bonjour {candidate.firstName},<br />
              <span style={{ color: RUBY }}>bienvenue dans votre parcours.</span>
            </h1>
            <p style={{ fontSize: '15.5px', lineHeight: 1.6, color: MUT, margin: 0, maxWidth: '52ch' }}>
              Voici où vous en êtes dans votre projet L'Atelier By. Chaque étape vous rapproche un peu plus de l'ouverture de votre boutique en Belgique.
            </p>
          </div>
          <div style={{ display: 'inline-flex', alignItems: 'center', gap: 10, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 999, padding: '9px 18px 9px 14px', whiteSpace: 'nowrap', alignSelf: 'flex-end' }}>
            <span style={{ width: 8, height: 8, borderRadius: '50%', background: n2 ? '#1A6629' : RUBY, flex: '0 0 auto' }} />
            <span style={{ fontSize: '12.5px', color: INK, fontWeight: 500, whiteSpace: 'nowrap' }}>{candidate.statusLabel}</span>
          </div>
        </section>

        {/* L'ancien tracker (cd_journey_steps) faisait double emploi avec le
            Parcours piloté par le CRM, juste en dessous sur la même page. */}

        {/* NEXT ACTION + COMPLETION */}
        <section className="la-cols" style={{ display: 'grid', gridTemplateColumns: '1.5fr 1fr', gap: 22, marginBottom: 26 }}>
          <div style={{ background: RUBY, color: '#fff', borderRadius: 18, padding: '28px 30px', position: 'relative', overflow: 'hidden', display: 'flex', flexDirection: 'column' }}>
            <svg viewBox="0 0 200 200" style={{ position: 'absolute', right: -30, bottom: -40, width: 210, height: 210, opacity: 0.14 }} fill="none" stroke="#fff" strokeWidth={2}>
              <circle cx="100" cy="100" r="70" />
              <path d="M85 70l50 30-50 30z" />
            </svg>
            <span style={{ fontSize: '10.5px', letterSpacing: '.18em', textTransform: 'uppercase', color: ABR, fontWeight: 500, marginBottom: 14 }}>Votre prochaine action</span>
            {nextVideo ? (
              <>
                <h3 style={{ fontWeight: 400, fontSize: '24px', lineHeight: 1.22, letterSpacing: '-.01em', margin: '0 0 8px', maxWidth: '22ch' }}>
                  Regardez la vidéo «&nbsp;{nextVideo.title}&nbsp;».
                </h3>
                <p style={{ fontSize: '13.5px', lineHeight: 1.55, color: 'rgba(255,255,255,.8)', margin: '0 0 22px', maxWidth: '40ch' }}>
                  Quelques minutes pour comprendre la production centralisée, le modèle et l'accompagnement — l'idéal pour préparer votre échange.
                </p>
                <button
                  onClick={() => onNav('videos')}
                  className="la-cta"
                  style={{ marginTop: 'auto', alignSelf: 'flex-start', display: 'inline-flex', alignItems: 'center', gap: 9, background: '#fff', color: RUBY, border: 'none', borderRadius: 999, padding: '13px 22px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', transition: 'filter .2s,gap .25s' }}
                >
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor"><path d="M7 5v14l12-7z" /></svg>
                  Regarder maintenant · {nextVideo.duration}
                </button>
              </>
            ) : (
              <>
                <h3 style={{ fontWeight: 400, fontSize: '24px', lineHeight: 1.22, letterSpacing: '-.01em', margin: '0 0 8px', maxWidth: '22ch' }}>
                  Complétez votre profil candidat.
                </h3>
                <p style={{ fontSize: '13.5px', lineHeight: 1.55, color: 'rgba(255,255,255,.8)', margin: '0 0 22px', maxWidth: '40ch' }}>
                  Plus votre dossier est complet, plus vite votre interlocuteur peut avancer avec vous.
                </p>
                <button
                  onClick={() => onNav('profil')}
                  className="la-cta"
                  style={{ marginTop: 'auto', alignSelf: 'flex-start', display: 'inline-flex', alignItems: 'center', gap: 9, background: '#fff', color: RUBY, border: 'none', borderRadius: 999, padding: '13px 22px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', transition: 'filter .2s,gap .25s' }}
                >
                  Compléter mon profil
                </button>
              </>
            )}
          </div>

          <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, padding: '26px 26px 22px', display: 'flex', flexDirection: 'column' }}>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'baseline' }}>
              <span style={{ fontSize: '12.5px', color: '#5C5950', fontWeight: 500 }}>Profil candidat</span>
              <span style={{ fontSize: '30px', fontWeight: 400, color: RUBY, letterSpacing: '-.02em' }}>{completion}%</span>
            </div>
            <div style={{ height: 7, borderRadius: 999, background: '#F4EFE8', overflow: 'hidden', margin: '12px 0 18px' }}>
              <div style={{ height: '100%', width: completion + '%', background: 'linear-gradient(90deg,#8D1D2C,#c23a4b)', borderRadius: 999, transition: 'width .4s ease' }} />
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

        {n1 && <DiscoverySection />}

        {/* MODULES */}
        <div id="modules" style={{ display: 'flex', alignItems: 'baseline', justifyContent: 'space-between', margin: '36px 0 16px' }}>
          <h2 style={{ fontWeight: 400, fontSize: '20px', letterSpacing: '-.01em', margin: 0 }}>Votre espace</h2>
          <span style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: FNT, fontWeight: 500 }}>{moduleCount} module{moduleCount > 1 ? 's' : ''}</span>
        </div>
        <section className="la-mods" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr 1fr', gap: 16, marginBottom: 34 }}>
          {sections.badges && (
            <ModuleCard
              icon={mIcon(<><circle cx="12" cy="9" r="5" /><path d="M9 13.5L7.5 21l4.5-2.6L16.5 21 15 13.5" /></>)}
              title="Mes badges" subtitle={`${badgesEarned} badge${badgesEarned > 1 ? 's' : ''} débloqué${badgesEarned > 1 ? 's' : ''} sur ${data.badges.length}`} cta="Voir ma collection" onClick={() => onNav('badges')}
            />
          )}
          {sections.videos && (
            <ModuleCard
              icon={mIcon(<><rect x="3" y="5" width="18" height="14" rx="2.5" /><path d="M10 9.5v5l4-2.5z" fill={RUBY} stroke="none" /></>)}
              title="Vidéothèque" subtitle={videosSeen > 0 ? `${videosSeen} / ${data.videos.length} vidéos vues · « Comment ça marche »` : `${data.videos.length} vidéo${data.videos.length > 1 ? 's' : ''} · « Comment ça marche »`} cta={videosSeen > 0 ? 'Continuer à regarder' : 'Commencer'} onClick={() => onNav('videos')}
            />
          )}
          {sections.documents && (
            <ModuleCard
              icon={mIcon(<><path d="M7 3h7l4 4v14H7z" /><path d="M14 3v4h4M10 12h5M10 16h5" /></>)}
              title="Mes documents" subtitle={`${data.documents.length} document${data.documents.length > 1 ? 's' : ''}${docsToRead > 0 ? ` · ${docsToRead} à lire` : ''}`} cta="Consulter" onClick={() => onNav('documents')}
            />
          )}
          {sections.investors && (
            <ModuleCard
              icon={mIcon(<><circle cx="12" cy="12" r="8" /><path d="M12 8v8M9.5 14c0 1.2 1.1 2 2.5 2s2.5-.7 2.5-1.8-1-1.5-2.5-1.8-2.5-.8-2.5-1.8S10.6 8 12 8s2.5.8 2.5 2" /></>)}
              title="Investisseurs" subtitle="Co-financement de votre ouverture" cta="Voir les partenaires" locked={n1} onClick={gated('investisseurs')}
            />
          )}
          {sections.map && (
            <ModuleCard
              icon={mIcon(<><path d="M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11z" /><circle cx="12" cy="10" r="2.6" /></>)}
              title="Emplacements" subtitle={`${availableSpots} emplacement${availableSpots > 1 ? 's' : ''} disponible${availableSpots > 1 ? 's' : ''}`} cta="Explorer la carte" locked={n1} onClick={gated('map')}
            />
          )}
          {sections.agenda && (
            <ModuleCard
              icon={mIcon(<><rect x="4" y="5" width="16" height="16" rx="2.5" /><path d="M4 9h16M8 3v4M16 3v4M9 14l2 2 4-4" /></>)}
              title="Agenda" subtitle={candidate.agendaMeta} cta="Réserver un créneau" locked={n1} onClick={gated('agenda')}
            />
          )}
        </section>

        {/* CONTACT */}
        <section style={{ background: '#F9F8F5', border: '1px solid rgba(35,34,32,.08)', borderRadius: 18, padding: '26px 30px', display: 'flex', alignItems: 'center', gap: 22, flexWrap: 'wrap' }}>
          {(() => {
            // Portrait de l'interlocuteur : la photo réglée dans le CRM (équipe de
            // la landing), retrouvée par son nom ; à défaut, ses initiales.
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
                className="la-ghost"
                href={`https://wa.me/${whatsapp}`}
                target="_blank"
                rel="noreferrer"
                style={{ display: 'inline-flex', alignItems: 'center', gap: 8, background: 'transparent', color: INK, border: '1px solid rgba(35,34,32,.2)', borderRadius: 999, padding: '12px 20px', fontSize: '13px', fontWeight: 500, cursor: 'pointer', textDecoration: 'none', transition: 'border-color .2s,color .2s' }}
              >
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round"><path d="M5 4h3l2 5-2 1a11 11 0 0 0 6 6l1-2 5 2v3a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z" /></svg>
                WhatsApp
              </a>
            )}
          </div>
        </section>
      </main>
    </>
  )
}

function DiscoverySection() {
  const stat = (n: string, l: string, first: boolean) => (
    <div style={{ flex: 1, minWidth: 130, ...(first ? {} : { borderLeft: '1px solid rgba(35,34,32,.08)', paddingLeft: 24 }) }}>
      <div style={{ fontSize: '30px', fontWeight: 400, letterSpacing: '-.02em', color: RUBY, lineHeight: 1 }}>{n}</div>
      <div style={{ fontSize: '12px', color: MUT, marginTop: 5 }}>{l}</div>
    </div>
  )
  const atout = (icon: ReactNode, title: string, body: string) => (
    <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: 22, display: 'flex', flexDirection: 'column', gap: 12 }}>
      <span style={{ width: 40, height: 40, borderRadius: '50%', background: '#F9EEF0', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>{icon}</span>
      <div style={{ fontSize: '15px', fontWeight: 600 }}>{title}</div>
      <div style={{ fontSize: '13px', lineHeight: 1.55, color: MUT }}>{body}</div>
    </div>
  )
  const at = (children: ReactNode) => (
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke={RUBY} strokeWidth={1.5} strokeLinecap="round" strokeLinejoin="round">{children}</svg>
  )
  const chip = (text: string, kind: 'plain' | 'atout' | 'req' = 'plain') => {
    const styles = {
      plain: { color: INK, background: '#fff', border: '1px solid rgba(35,34,32,.12)' },
      atout: { color: '#6b4420', background: '#F3E7D8', border: '1px solid rgba(193,122,42,.3)' },
      req: { color: RUBY, background: '#F9EEF0', border: '1px solid rgba(141,29,44,.2)' },
    }[kind]
    return <span style={{ fontSize: '12.5px', borderRadius: 999, padding: '7px 14px', ...styles }}>{text}</span>
  }

  return (
    <>
      <div style={{ margin: '38px 0 16px' }}>
        <p style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: FNT, fontWeight: 500, margin: '0 0 4px' }}>Découverte</p>
        <h2 style={{ fontWeight: 400, fontSize: '20px', letterSpacing: '-.01em', margin: 0 }}>L'essentiel de la franchise L'Atelier By</h2>
      </div>

      <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, padding: '24px 28px', display: 'flex', flexWrap: 'wrap', gap: 24, marginBottom: 16 }}>
        {stat('2004', 'Enseigne belge fondée', true)}
        {stat('2021', 'Développée en franchise', false)}
        {stat('100 %', 'Production interne', false)}
        {stat('Aucune', 'Expérience boulangerie requise', false)}
      </div>

      <div className="la-mods" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr 1fr', gap: 16, marginBottom: 16 }}>
        {atout(at(<path d="M12 3v18M7 7h7a3 3 0 0 1 0 6H8a3 3 0 0 0 0 6h8" />), 'Investissement maîtrisé', "Un ticket d'entrée réduit et un modèle pensé pour la rentabilité dès les premières années.")}
        {atout(at(<><path d="M4 9l1.4-4h13.2L20 9M4 9v10h16V9M4 9h16" /><path d="M9 19v-5h6v5" /></>), 'Production 100 % interne', 'Des produits exclusifs, fabriqués et fournis par le franchiseur — une qualité constante, sans sous-traitance.')}
        {atout(at(<path d="M4 19V5M4 19h16M8 15l3-4 3 2 4-6" />), 'Pilotage en temps réel', "Un outil de gestion simple qui allège l'administratif et vous donne la main sur vos finances au quotidien.")}
      </div>

      <div style={{ background: '#F9F8F5', border: '1px solid rgba(35,34,32,.08)', borderRadius: 18, padding: '24px 28px', marginBottom: 12 }}>
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'baseline', gap: 14, flexWrap: 'wrap', marginBottom: 14 }}>
          <span style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: MUT, fontWeight: 600 }}>Le profil recherché</span>
          <span style={{ fontSize: '12px', color: MUT }}>Aucune formation en boulangerie nécessaire — nous vous formons.</span>
        </div>
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8 }}>
          {chip("Commerçant dans l'âme")}
          {chip('Autonome & motivé')}
          {chip("Sens du détail & de l'hygiène")}
          {chip("Gestion d'une petite équipe")}
          {chip('Expérience commerciale — atout', 'atout')}
          {chip('Certificat de gestion — requis', 'req')}
        </div>
        <p style={{ fontSize: '11.5px', lineHeight: 1.5, color: FNT, margin: '16px 0 0', borderTop: '1px solid rgba(35,34,32,.07)', paddingTop: 14 }}>
          Chaque emplacement fait l'objet d'une étude de marché approfondie (Geoconsulting), dans le respect de la loi Laruelle et du DIP. Contrat conforme à l'éthique des Fédérations Belge et Européenne de la Franchise.
        </p>
      </div>
    </>
  )
}
