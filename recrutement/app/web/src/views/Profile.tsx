import { useEffect, useState } from 'react'
import { RUBY, ABR, INK, MUT, FNT, HAIR, FONT, fmt } from '../lib/theme'
import { Check } from '../components/Icons'
import BackButton from '../components/BackButton'
import { api } from '../lib/api'
import type { Candidate } from '../lib/types'
import type { FormDef } from '../lib/api'
import FormModal from '../components/FormModal'

type Form = {
  parcours: string; expBoul: string; dispo: string; zone: string
  apport: string; needBank: string; needSubord: string; motivation: string
}
const EMPTY: Form = { parcours: '', expBoul: '', dispo: '', zone: '', apport: '', needBank: '', needSubord: '', motivation: '' }
const KEYS = Object.keys(EMPTY) as (keyof Form)[]

const inputStyle: React.CSSProperties = {
  width: '100%', fontFamily: FONT, fontSize: '14px', color: INK, background: '#F9F8F5',
  border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '12px 14px', boxSizing: 'border-box',
}

/** « 2026-07-30 » → « 30 juillet 2026 ». */
const frDate = (iso: string): string => {
  const [y, m, d] = iso.split('-').map(Number)
  const months = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']
  return m >= 1 && m <= 12 ? `${d} ${months[m - 1]} ${y}` : iso
}

export default function Profile({
  candidate,
  onBack,
  onApplied,
}: {
  candidate: Candidate
  onBack: () => void
  onApplied: () => void
}) {
  const n2 = candidate.level === 2
  // Réponses déjà données aux questionnaires du parcours : le profil regroupe
  // tout ce que le candidat a transmis, avec la possibilité de corriger.
  const [answered, setAnswered] = useState<FormDef[]>([])
  const [editFormId, setEditFormId] = useState<number | null>(null)
  const loadAnswered = () => {
    api.parcours().then(async (p) => {
      if (!p.ready) return
      const ids: number[] = []
      p.steps.forEach((st) => st.accessible && st.modules.forEach((m) => {
        const fid = Number((m.config as { formId?: number } | null)?.formId ?? 0)
        if (m.moduleKey === 'questionnaire' && fid > 0 && m.answeredAt && !ids.includes(fid)) ids.push(fid)
      }))
      const defs = await Promise.all(ids.map((id) => api.form(id).catch(() => null)))
      setAnswered(defs.filter((d): d is FormDef => !!d))
    }).catch(() => { /* le profil vit sans */ })
  }
  useEffect(loadAnswered, [])
  const [form, setForm] = useState<Form>(EMPTY)
  const [submitting, setSubmitting] = useState(false)
  const filled = KEYS.filter((k) => form[k].trim() !== '').length
  const complete = filled === KEYS.length
  const upd = (k: keyof Form, v: string) => setForm((f) => ({ ...f, [k]: v }))

  const segBtn = (on: boolean): React.CSSProperties => ({
    padding: '9px 15px', borderRadius: 999, border: '1px solid ' + (on ? RUBY : HAIR),
    background: on ? '#F9EEF0' : '#fff', color: on ? RUBY : INK, fontSize: '13px', fontWeight: 500,
    cursor: 'pointer', fontFamily: FONT, transition: 'all .2s',
  })

  const validate = async () => {
    if (!complete || submitting) return
    setSubmitting(true)
    try {
      await api.submitApplication(form)
      onApplied() // parent refetches bootstrap -> level 2 + badge
    } catch {
      setSubmitting(false)
    }
  }

  return (
    <main className="la-pad" style={{ maxWidth: 1000, margin: '0 auto', padding: '32px 28px 72px', animation: 'laUp .35s ease both' }}>
      <BackButton onClick={onBack} />
      {answered.length > 0 && (
        <section style={{ marginBottom: 34 }}>
          <p style={{ fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 12px' }}>Vos réponses</p>
          <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
            {answered.map((d) => (
              <div key={d.id} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '20px 24px' }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginBottom: 14 }}>
                  <span style={{ fontSize: 17 }}>📝</span>
                  <span style={{ fontSize: '15.5px', fontWeight: 600, color: INK, flex: 1, minWidth: 160 }}>{d.name}</span>
                  <button onClick={() => setEditFormId(d.id)}
                    style={{ background: '#fff', border: '1px solid rgba(35,34,32,.16)', color: '#5C5950', borderRadius: 999, padding: '8px 16px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
                    Modifier mes réponses
                  </button>
                </div>
                <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
                  {d.fields.map((f) => {
                    const v = (d.answers[String(f.id)] ?? '').trim()
                    return (
                      <div key={f.id}>
                        <div style={{ fontSize: '12px', color: FNT, marginBottom: 2 }}>{f.label}</div>
                        <div style={{ fontSize: '13.5px', color: INK, lineHeight: 1.55, whiteSpace: 'pre-wrap' }}>
                          {v !== '' ? v : <span style={{ color: FNT }}>— sans réponse —</span>}
                        </div>
                      </div>
                    )
                  })}
                </div>
              </div>
            ))}
          </div>
        </section>
      )}
      {editFormId !== null && (
        <FormModal formId={editFormId} onClose={() => setEditFormId(null)} onSaved={loadAnswered} />
      )}
      <div style={{ marginBottom: 22 }}>
        <p style={{ fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 12px' }}>Candidat</p>
        {!n2 ? (
          <>
            <h1 style={{ fontWeight: 400, fontSize: '32px', letterSpacing: '-.02em', margin: '0 0 10px' }}>Complétez votre candidature</h1>
            <p style={{ fontSize: '14.5px', lineHeight: 1.55, color: MUT, margin: 0, maxWidth: '56ch' }}>Renseignez l'ensemble des champs pour débloquer votre badge et accéder au Niveau 2 de votre espace.</p>
          </>
        ) : (
          <>
            <h1 style={{ fontWeight: 400, fontSize: '32px', letterSpacing: '-.02em', margin: '0 0 10px' }}>Ma fiche profil</h1>
            <p style={{ fontSize: '14.5px', lineHeight: 1.55, color: MUT, margin: 0, maxWidth: '56ch' }}>Dossier complet et validé — votre espace est déverrouillé.</p>
          </>
        )}
      </div>

      <div style={{ display: 'flex', alignItems: 'center', gap: 20, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.08)', borderRadius: 18, padding: '22px 26px', flexWrap: 'wrap', marginBottom: 20 }}>
        <div style={{ width: 62, height: 62, borderRadius: '50%', background: RUBY, color: '#fff', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '19px', fontWeight: 600, flex: '0 0 auto' }}>{candidate.initials}</div>
        <div style={{ flex: 1, minWidth: 0 }}>
          <div style={{ fontSize: '22px', fontWeight: 400, letterSpacing: '-.01em' }}>{candidate.firstName} {candidate.lastName}</div>
          <div style={{ fontSize: '13px', color: MUT, marginTop: 3 }}>
            {[candidate.age ? `${candidate.age} ans` : '', candidate.zone, candidate.appliedOn ? `Candidat depuis le ${frDate(candidate.appliedOn)}` : ''].filter(Boolean).join(' · ')}
          </div>
        </div>
        <span style={{ display: 'inline-flex', alignItems: 'center', gap: 8, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 999, padding: '9px 16px', whiteSpace: 'nowrap' }}>
          <span style={{ width: 8, height: 8, borderRadius: '50%', background: n2 ? '#1A6629' : RUBY, flex: '0 0 auto' }} />
          <span style={{ fontSize: '12.5px', color: INK, fontWeight: 500 }}>{candidate.statusLabel}</span>
        </span>
      </div>

      {!n2 ? (
        <div style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
          <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '18px 22px', display: 'flex', alignItems: 'center', gap: 18, flexWrap: 'wrap', boxShadow: '0 1px 2px rgba(28,59,46,.04)' }}>
            <div style={{ flex: 1, minWidth: 180 }}>
              <div style={{ fontSize: '13px', fontWeight: 600, color: INK, marginBottom: 9 }}>Progression du dossier · {filled} / {KEYS.length} champs</div>
              <div style={{ height: 7, borderRadius: 999, background: '#F4EFE8', overflow: 'hidden' }}>
                <div style={{ height: '100%', width: (filled / KEYS.length) * 100 + '%', background: 'linear-gradient(90deg,#8D1D2C,#c23a4b)', borderRadius: 999, transition: 'width .3s ease' }} />
              </div>
            </div>
            <span style={{ fontSize: '26px', fontWeight: 400, letterSpacing: '-.02em', color: RUBY }}>{Math.round((filled / KEYS.length) * 100)} %</span>
          </div>

          <Card title="Expérience & profil">
            <Field label="Parcours professionnel">
              <input value={form.parcours} onChange={(e) => upd('parcours', e.target.value)} placeholder="Ex. 12 ans dans le retail — responsable de magasin" style={inputStyle} />
            </Field>
            <Field label="Expérience en boulangerie">
              <div style={{ display: 'flex', flexWrap: 'wrap', gap: 9 }}>
                {['Aucune', 'Quelques mois', 'Confirmée'].map((o) => (
                  <button key={o} onClick={() => upd('expBoul', o)} style={segBtn(form.expBoul === o)}>{o}</button>
                ))}
              </div>
            </Field>
            <Field label="Disponibilité">
              <input value={form.dispo} onChange={(e) => upd('dispo', e.target.value)} placeholder="Ex. Temps plein dès septembre 2026" style={inputStyle} />
            </Field>
            <Field label="Zone géographique souhaitée">
              <input value={form.zone} onChange={(e) => upd('zone', e.target.value)} placeholder="Ex. Brabant wallon" style={inputStyle} />
            </Field>
          </Card>

          <Card title="Profil financier">
            <Field label="Apport personnel disponible (€)">
              <input value={form.apport} onChange={(e) => upd('apport', e.target.value)} inputMode="numeric" placeholder="Ex. 45 000" style={inputStyle} />
            </Field>
            <Field label="Avez-vous besoin d'un financement bancaire ?">
              <div style={{ display: 'flex', gap: 9 }}>
                {['Oui', 'Non'].map((o) => <button key={o} onClick={() => upd('needBank', o)} style={segBtn(form.needBank === o)}>{o}</button>)}
              </div>
            </Field>
            <div>
              <label style={{ display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 4 }}>Besoin d'un prêt subordonné pour compléter votre apport ?</label>
              <div style={{ fontSize: '11.5px', color: MUT, marginBottom: 9 }}>Prêteur subordonné : la marque ou un investisseur partenaire.</div>
              <div style={{ display: 'flex', gap: 9 }}>
                {['Oui', 'Non'].map((o) => <button key={o} onClick={() => upd('needSubord', o)} style={segBtn(form.needSubord === o)}>{o}</button>)}
              </div>
            </div>
          </Card>

          <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '24px 26px' }}>
            <span style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: MUT, fontWeight: 600 }}>Motivation</span>
            <label style={{ display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, margin: '18px 0 8px' }}>Pourquoi voulez-vous ouvrir une boutique L'Atelier By ?</label>
            <textarea value={form.motivation} onChange={(e) => upd('motivation', e.target.value)} placeholder="En quelques lignes…" style={{ ...inputStyle, resize: 'vertical', minHeight: 92, lineHeight: 1.5 }} />
          </div>

          <div style={{ background: '#F9F8F5', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '20px 24px', display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 16, flexWrap: 'wrap' }}>
            <div style={{ maxWidth: '46ch' }}>
              <div style={{ fontSize: '14.5px', fontWeight: 600, color: INK }}>Valider ma candidature</div>
              {complete ? (
                <div style={{ fontSize: '12.5px', color: '#1A6629', marginTop: 2 }}>Tout est complété — validez pour débloquer votre badge et le Niveau 2.</div>
              ) : (
                <div style={{ fontSize: '12.5px', color: MUT, marginTop: 2 }}>Complétez tous les champs pour pouvoir valider votre dossier.</div>
              )}
            </div>
            <button
              onClick={validate}
              style={{ display: 'inline-flex', alignItems: 'center', gap: 8, border: 'none', borderRadius: 999, padding: '13px 24px', fontFamily: FONT, fontSize: '13.5px', fontWeight: 600, cursor: complete ? 'pointer' : 'not-allowed', background: complete ? RUBY : '#E8E4DA', color: complete ? '#fff' : '#9A9488', transition: 'all .2s' }}
            >
              Valider ma candidature →
            </button>
          </div>
        </div>
      ) : (
        <ValidatedFiche candidate={candidate} onGoBadges={onBack} />
      )}
    </main>
  )
}

function Card({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '24px 26px' }}>
      <span style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: MUT, fontWeight: 600 }}>{title}</span>
      <div style={{ marginTop: 18, display: 'flex', flexDirection: 'column', gap: 18 }}>{children}</div>
    </div>
  )
}

function Field({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div>
      <label style={{ display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 8 }}>{label}</label>
      {children}
    </div>
  )
}

function ValidatedFiche({ candidate, onGoBadges }: { candidate: Candidate; onGoBadges: () => void }) {
  const proj = 220, appPerso = 45, subord = 35, pbank = proj - appPerso - subord
  const appConso = appPerso + subord
  const cover = [
    { label: 'Apport personnel', k: appPerso, color: RUBY },
    { label: "Prêt subordonné — renfort d'apport", k: subord, color: ABR },
    { label: 'Prêt bancaire', k: pbank, color: INK },
  ]
  const chip = (t: string) => <span style={{ fontSize: '12px', color: INK, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.1)', borderRadius: 999, padding: '5px 12px' }}>{t}</span>

  return (
    <>
      {candidate.profilDone && (
        <div style={{ display: 'flex', alignItems: 'center', gap: 18, background: RUBY, color: '#fff', borderRadius: 18, padding: '20px 24px', marginBottom: 18, animation: 'laUp .4s ease both' }}>
          <div style={{ position: 'relative', width: 56, height: 56, borderRadius: '50%', background: 'rgba(255,255,255,.12)', border: '2px solid #F2C9A0', display: 'flex', alignItems: 'center', justifyContent: 'center', overflow: 'hidden', flex: '0 0 auto', animation: 'laPop .5s ease both' }}>
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke={ABR} strokeWidth={1.4} strokeLinecap="round" strokeLinejoin="round"><circle cx="12" cy="9.5" r="5.5" /><path d="M8.5 14l-1 7 4.5-2.4L16.5 21l-1-7" /></svg>
            <div style={{ position: 'absolute', top: '-50%', left: 0, width: '26%', height: '200%', background: 'linear-gradient(90deg,transparent,rgba(255,255,255,.85),transparent)', animation: 'laShine 3.5s ease-in-out infinite' }} />
          </div>
          <div style={{ flex: 1, minWidth: 0 }}>
            <div style={{ fontSize: '10.5px', letterSpacing: '.18em', textTransform: 'uppercase', color: ABR, fontWeight: 600 }}>Badge débloqué</div>
            <div style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em', marginTop: 3 }}>Candidat Validé</div>
            <div style={{ fontSize: '12.5px', color: 'rgba(255,255,255,.82)', marginTop: 2 }}>Félicitations {candidate.firstName} — votre dossier est complet. Le Niveau 2 de votre espace est désormais ouvert.</div>
          </div>
          <button onClick={onGoBadges} style={{ flex: '0 0 auto', display: 'inline-flex', alignItems: 'center', gap: 7, background: '#fff', color: RUBY, border: 'none', borderRadius: 999, padding: '11px 18px', fontFamily: FONT, fontSize: '12.5px', fontWeight: 600, cursor: 'pointer' }}>Voir le tableau de bord →</button>
        </div>
      )}

      <div className="la-cols" style={{ display: 'grid', gridTemplateColumns: '1fr 1.12fr', gap: 18, alignItems: 'start', marginBottom: 18 }}>
        <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, padding: '24px 26px' }}>
          <span style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: MUT, fontWeight: 600 }}>Expérience & profil</span>
          <div style={{ marginTop: 16, display: 'flex', flexDirection: 'column' }}>
            <div style={{ padding: '12px 0', borderBottom: '1px solid rgba(35,34,32,.06)' }}>
              <div style={{ fontSize: '11.5px', color: MUT, marginBottom: 3 }}>Parcours professionnel</div>
              <div style={{ fontSize: '14px', color: INK, lineHeight: 1.5 }}>12 ans dans le retail alimentaire — responsable de magasin</div>
            </div>
            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, padding: '12px 0', borderBottom: '1px solid rgba(35,34,32,.06)' }}>
              <div style={{ fontSize: '14px', color: INK }}>Expérience en boulangerie</div>
              <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, padding: '5px 11px', borderRadius: 999, background: '#F3E7D8', color: '#6b4420', fontSize: '11px', fontWeight: 500, whiteSpace: 'nowrap', textAlign: 'right' }}>Aucune — formation par la marque</span>
            </div>
            <div style={{ padding: '12px 0', borderBottom: '1px solid rgba(35,34,32,.06)' }}>
              <div style={{ fontSize: '11.5px', color: MUT, marginBottom: 8 }}>Atouts</div>
              <div style={{ display: 'flex', flexWrap: 'wrap', gap: 7 }}>{['Management d\'équipe', 'Gestion de stock', 'Relation client', 'Rigueur budgétaire'].map(chip)}</div>
            </div>
            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, padding: '12px 0', borderBottom: '1px solid rgba(35,34,32,.06)' }}>
              <div style={{ fontSize: '14px', color: INK }}>Disponibilité</div>
              <div style={{ fontSize: '13px', color: '#5C5950', textAlign: 'right' }}>Temps plein dès sept. 2026</div>
            </div>
            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, padding: '12px 0' }}>
              <div style={{ fontSize: '14px', color: INK }}>Mobilité</div>
              <div style={{ fontSize: '13px', color: '#5C5950', textAlign: 'right' }}>Brabant wallon · rayon 20 km</div>
            </div>
          </div>
        </div>

        <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, padding: '24px 26px' }}>
          <span style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: MUT, fontWeight: 600 }}>Profil financier</span>
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-end', gap: 14, margin: '14px 0 18px', paddingBottom: 18, borderBottom: '1px solid rgba(35,34,32,.08)' }}>
            <div>
              <div style={{ fontSize: '12.5px', color: '#5C5950', marginBottom: 4 }}>Apport personnel disponible</div>
              <div style={{ fontSize: '34px', fontWeight: 400, letterSpacing: '-.02em', color: RUBY, lineHeight: 1 }}>{fmt(appPerso)}</div>
            </div>
            <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, padding: '5px 11px', borderRadius: 999, background: '#D4EDDA', color: '#1A6629', fontSize: '11px', fontWeight: 600, whiteSpace: 'nowrap' }}><Check size={11} width={2.6} stroke="#1A6629" />Confirmé</span>
          </div>
          <div style={{ display: 'flex', alignItems: 'flex-start', justifyContent: 'space-between', gap: 12, padding: '11px 0', borderBottom: '1px solid rgba(35,34,32,.06)' }}>
            <div style={{ fontSize: '14px', color: INK }}>Financement bancaire nécessaire</div>
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, flex: '0 0 auto' }}><span style={{ padding: '4px 10px', borderRadius: 999, background: '#F9EEF0', color: RUBY, fontSize: '11px', fontWeight: 600 }}>Oui</span><span style={{ fontSize: '14px', fontWeight: 600, color: INK }}>{fmt(pbank)}</span></div>
          </div>
          <div style={{ display: 'flex', alignItems: 'flex-start', justifyContent: 'space-between', gap: 12, padding: '11px 0', borderBottom: '1px solid rgba(35,34,32,.06)' }}>
            <div style={{ minWidth: 0 }}><div style={{ fontSize: '14px', color: INK }}>Prêt subordonné — renfort d'apport</div><div style={{ fontSize: '11.5px', color: MUT, marginTop: 2 }}>Prêteur subordonné : la marque / investisseur partenaire</div></div>
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, flex: '0 0 auto' }}><span style={{ padding: '4px 10px', borderRadius: 999, background: '#F9EEF0', color: RUBY, fontSize: '11px', fontWeight: 600 }}>Oui</span><span style={{ fontSize: '14px', fontWeight: 600, color: INK }}>{fmt(subord)}</span></div>
          </div>
          <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, padding: '13px 0 0' }}>
            <div><div style={{ fontSize: '14px', color: INK, fontWeight: 600 }}>Apport consolidé</div><div style={{ fontSize: '11.5px', color: MUT, marginTop: 2 }}>Apport + prêt subordonné · {Math.round(appConso / proj * 100)} % du projet</div></div>
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, flex: '0 0 auto' }}><span style={{ display: 'inline-flex', alignItems: 'center', gap: 5, padding: '4px 10px', borderRadius: 999, background: '#F3E7D8', color: '#6b4420', fontSize: '11px', fontWeight: 600, whiteSpace: 'nowrap' }}><Check size={10} width={2.6} stroke="#6b4420" />Seuil atteint</span><span style={{ fontSize: '15px', fontWeight: 600, color: RUBY }}>{fmt(appConso)}</span></div>
          </div>
        </div>
      </div>

      <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, padding: '24px 26px' }}>
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'baseline', gap: 14, marginBottom: 16 }}>
          <span style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: MUT, fontWeight: 600 }}>Couverture du projet</span>
          <span style={{ fontSize: '13px', color: '#5C5950' }}>Coût d'ouverture estimé · <b style={{ color: INK, fontWeight: 600 }}>{fmt(proj)}</b></span>
        </div>
        <div style={{ display: 'flex', height: 30, borderRadius: 8, overflow: 'hidden', marginBottom: 16 }}>
          {cover.map((c) => <div key={c.label} style={{ width: (c.k / proj) * 100 + '%', background: c.color, height: '100%' }} />)}
        </div>
        <div className="la-mods" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr 1fr', gap: 12 }}>
          {cover.map((c) => (
            <div key={c.label} style={{ display: 'flex', alignItems: 'center', gap: 9 }}>
              <span style={{ width: 11, height: 11, borderRadius: 3, background: c.color, flex: '0 0 auto' }} />
              <span style={{ fontSize: '12px', color: '#5C5950', flex: 1 }}>{c.label}</span>
              <span style={{ fontSize: '13px', color: INK, fontWeight: 600 }}>{fmt(c.k)}</span>
            </div>
          ))}
        </div>
        <p style={{ fontSize: '11.5px', lineHeight: 1.5, color: FNT, margin: '18px 0 0', borderTop: '1px solid rgba(35,34,32,.07)', paddingTop: 14 }}>
          Ajustez le montage dans le module Investisseurs. Montages indicatifs, sous réserve de validation bancaire et du DIP.
        </p>
      </div>
    </>
  )
}
