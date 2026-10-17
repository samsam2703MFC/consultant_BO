import { useEffect, useState } from 'react'
import { listForms, saveForm, deleteForm, saveSettings, formPublicLink, FORM_FIELD_TYPES, DISPO_MOMENTS, type AiSettings, type CrmForm, type FormField, type FormFieldType } from './api'
import { TraductionsModele } from './Traductions'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 6 }
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#232220', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '10px 12px' }
const btn: React.CSSProperties = { background: '#fff', border: '1px solid rgba(35,34,32,.14)', color: '#5C5950', borderRadius: 8, padding: '7px 13px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }
const primary: React.CSSProperties = { background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '9px 18px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }

const NEW_FIELD = (): FormField => ({ label: '', ftype: 'text', options: [], required: false, help: '' })
const hasOptions = (t: FormFieldType) => t === 'choice' || t === 'multi' || t === 'dispo'
/** Types dont une réponse peut valoir des points (voir form_field_scorable côté API). */
const scorable = (t: FormFieldType) => t === 'choice' || t === 'multi' || t === 'bool'
/** Réponses pondérables d'un champ : ses options, ou Oui/Non pour un booléen. */
const scoreOpts = (f: FormField) => (f.ftype === 'bool' ? ['Oui', 'Non'] : f.options.filter((o) => o.trim() !== ''))

/**
 * Bibliothèque des formulaires du parcours.
 *
 * Les questions posées au candidat étaient écrites en dur dans le portail : en
 * changer une demandait un déploiement. Elles se composent maintenant ici, et
 * chaque étape peut rattacher un formulaire à son micro-module « Questionnaire ».
 */
/** Notification interne envoyée au consultant quand un candidat valide un
 *  micro-module (premier envoi d'un questionnaire). Jamais au candidat. */
function NotifyBlock({ settings, onSaved }: { settings: AiSettings; onSaved: (s: AiSettings) => void }) {
  const [subj, setSubj] = useState(settings.formNotifySubject || 'Micro-module validé — {nom}')
  const [body, setBody] = useState(settings.formNotifyBody || 'Le candidat {nom} pour la localisation de {zone} a rempli le formulaire « {formulaire} ».')
  const [saving, setSaving] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  const save = async () => {
    setSaving(true); setMsg(null)
    const r = await saveSettings({ formNotifySubject: subj.trim(), formNotifyBody: body.trim() })
    setSaving(false)
    if (r) { onSaved(r); setMsg({ ok: true, text: 'Modèle enregistré.' }) } else setMsg({ ok: false, text: "Échec de l'enregistrement." })
  }
  return (
    <div style={{ marginTop: 20, borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 18 }}>
      <div style={{ fontSize: '13px', fontWeight: 600, color: '#232220' }}>Notification au consultant</div>
      <div style={{ fontSize: '12px', color: '#8A847C', marginTop: 3, lineHeight: 1.5 }}>
        Envoyée à l'adresse de l'équipe (Paramètres → Formulaire franchise) dès qu'un candidat remplit un questionnaire pour la première fois — jamais au candidat.
        Variables : <b>{'{nom}'}</b>, <b>{'{zone}'}</b>, <b>{'{formulaire}'}</b>, <b>{'{email}'}</b>.
      </div>
      <div style={{ display: 'grid', gridTemplateColumns: '1fr 2fr', gap: 10, marginTop: 12 }} className="crm-contacts-grid">
        <div>
          <label style={label}>Objet</label>
          <input style={input} value={subj} onChange={(e) => setSubj(e.target.value)} />
        </div>
        <div>
          <label style={label}>Message (une ligne suffit)</label>
          <input style={input} value={body} onChange={(e) => setBody(e.target.value)} />
        </div>
      </div>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, marginTop: 12 }}>
        <span style={{ fontSize: '12.5px', fontWeight: 600, color: msg ? (msg.ok ? '#1A6629' : ACCENT) : 'transparent' }}>{msg?.text ?? '.'}</span>
        <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={save}>{saving ? '…' : 'Enregistrer le modèle'}</button>
      </div>
    </div>
  )
}

export default function FormsBlock({ settings, onSaved }: { settings: AiSettings; onSaved: (s: AiSettings) => void }) {
  const [forms, setForms] = useState<CrmForm[]>([])
  const [openId, setOpenId] = useState<number | null>(null)
  const [loading, setLoading] = useState(true)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)

  const reload = async () => { setForms(await listForms(true)); setLoading(false) }
  useEffect(() => { void reload() }, [])

  const create = async () => {
    const f = await saveForm(null, { name: 'Nouveau formulaire', fields: [NEW_FIELD()] })
    if (!f) { setMsg({ ok: false, text: 'Création impossible.' }); return }
    await reload(); setOpenId(f.id); setMsg(null)
  }

  const remove = async (f: CrmForm) => {
    if (!confirm(`Supprimer le formulaire « ${f.name} » et ses questions ?`)) return
    const err = await deleteForm(f.id)
    if (err) { setMsg({ ok: false, text: err }); return }
    setMsg({ ok: true, text: 'Formulaire supprimé.' })
    if (openId === f.id) setOpenId(null)
    await reload()
  }

  return (
    <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '20px 22px' }}>
      <div style={{ display: 'flex', alignItems: 'flex-start', gap: 14, flexWrap: 'wrap' }}>
        <span style={{ fontSize: 20 }}>📝</span>
        <div style={{ flex: 1, minWidth: 220 }}>
          <div style={{ fontSize: '15.5px', fontWeight: 600, color: '#232220' }}>Formulaires du parcours</div>
          <div style={{ fontSize: '12.5px', color: '#8A847C', marginTop: 3, lineHeight: 1.5 }}>
            Les questions posées au candidat dans son espace. Rattachez un formulaire à une étape depuis
            <b> Étapes du parcours → micro-module « Questionnaire »</b>.
          </div>
        </div>
        <button style={primary} onClick={create}>+ Nouveau formulaire</button>
      </div>

      {msg && (
        <div style={{ marginTop: 14, fontSize: '12.5px', fontWeight: 600, color: msg.ok ? '#1A6629' : ACCENT }}>{msg.text}</div>
      )}

      <div style={{ display: 'flex', flexDirection: 'column', gap: 10, marginTop: 18 }}>
        {loading && <div style={{ fontSize: '13px', color: '#8A847C' }}>Chargement…</div>}
        {!loading && forms.length === 0 && (
          <div style={{ fontSize: '13px', color: '#8A847C', background: '#F9F8F5', border: '1px dashed rgba(35,34,32,.16)', borderRadius: 12, padding: '18px 16px', lineHeight: 1.55 }}>
            Aucun formulaire. Créez-en un, ajoutez-y vos questions, puis rattachez-le à l'étape de votre choix.
          </div>
        )}
        {forms.map((f) => (
          <FormRow key={f.id} form={f} open={openId === f.id}
            onToggle={() => setOpenId(openId === f.id ? null : f.id)}
            onSaved={reload} onDelete={() => remove(f)} />
        ))}
      </div>
      <NotifyBlock settings={settings} onSaved={onSaved} />
    </div>
  )
}

function FormRow({ form, open, onToggle, onSaved, onDelete }: {
  form: CrmForm; open: boolean; onToggle: () => void; onSaved: () => Promise<void>; onDelete: () => void
}) {
  const [name, setName] = useState(form.name)
  const [intro, setIntro] = useState(form.intro)
  const [fields, setFields] = useState<FormField[]>(form.fields)
  const [saving, setSaving] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  // Lien de test : voir la page publique telle qu'elle arrive au candidat,
  // sans avoir à envoyer un e-mail d'étape à quelqu'un.
  const [testTo, setTestTo] = useState('')
  const [testLink, setTestLink] = useState('')

  // Rouvrir une fiche repart de ce que le serveur a réellement enregistré.
  useEffect(() => { setName(form.name); setIntro(form.intro); setFields(form.fields); setMsg(null); setTestLink('') }, [form])

  const patch = (i: number, p: Partial<FormField>) => setFields((l) => l.map((f, fi) => (fi === i ? { ...f, ...p } : f)))
  const move = (i: number, d: number) => setFields((l) => {
    const j = i + d; if (j < 0 || j >= l.length) return l
    const out = l.slice(); const t = out[i]; out[i] = out[j]; out[j] = t; return out
  })

  const save = async () => {
    if (saving) return
    if (name.trim() === '') { setMsg({ ok: false, text: 'Donnez un nom au formulaire.' }); return }
    const clean = fields.filter((f) => f.label.trim() !== '')
    if (clean.length !== fields.length) setFields(clean)
    setSaving(true); setMsg(null)
    const r = await saveForm(form.id, { name: name.trim(), intro: intro.trim(), fields: clean })
    setSaving(false)
    if (!r) { setMsg({ ok: false, text: "Échec de l'enregistrement." }); return }
    setMsg({ ok: true, text: `Enregistré — ${clean.length} question${clean.length > 1 ? 's' : ''}.` })
    await onSaved()
  }

  return (
    <div style={{ border: '1px solid ' + (open ? 'rgba(141,29,44,.25)' : 'rgba(35,34,32,.12)'), borderRadius: 12, overflow: 'hidden' }}>
      <div role="button" tabIndex={0} onClick={onToggle}
        onKeyDown={(e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); onToggle() } }}
        style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '13px 15px', cursor: 'pointer', background: open ? '#F9EEF0' : '#fff' }}>
        <span style={{ flex: 1, minWidth: 0 }}>
          <span style={{ display: 'block', fontSize: '14px', fontWeight: 600, color: '#232220' }}>{form.name}</span>
          <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', marginTop: 2 }}>
            {form.fields.length === 0 ? 'Aucune question' : `${form.fields.length} question${form.fields.length > 1 ? 's' : ''}`}
            {form.archived && ' · archivé'}
          </span>
        </span>
        <span style={{ fontSize: '11px', color: '#B8B2A8', fontWeight: 600 }}>{open ? 'Fermer' : 'Modifier'}</span>
      </div>

      {open && (
        <div style={{ padding: '4px 15px 16px', borderTop: '1px solid rgba(35,34,32,.08)' }}>
          <div style={{ display: 'grid', gridTemplateColumns: '1fr 2fr', gap: 12, marginTop: 14 }} className="crm-contacts-grid">
            <div>
              <label style={label}>Nom du formulaire</label>
              <input style={input} value={name} onChange={(e) => setName(e.target.value)} placeholder="Ex. Questions préalables à l'entretien" />
            </div>
            <div>
              <label style={label}>Introduction <span style={{ color: '#B8B2A8', fontWeight: 400 }}>(affichée au candidat, facultative)</span></label>
              <textarea style={{ ...input, minHeight: 60, resize: 'vertical', lineHeight: 1.5 }} value={intro} maxLength={500}
                onChange={(e) => setIntro(e.target.value)} placeholder="Quelques mots pour situer le questionnaire" />
            </div>
          </div>

          {/* Voir la page publique telle que le candidat la reçoit, sans écrire
              à personne. Placé ici, avec le nom et l'introduction : c'est une
              action sur CE formulaire, pas une opération de maintenance — et
              surtout pas un voisin du bouton de suppression. */}
          <div style={{ marginTop: 14, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, padding: '12px 14px' }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
              <div style={{ flex: '1 1 260px', minWidth: 0 }}>
                <div style={{ fontSize: '12.5px', fontWeight: 700 }}>Voir la page du candidat</div>
                <div style={{ fontSize: '11.5px', color: '#8A847C', lineHeight: 1.5, marginTop: 2 }}>
                  Le lien est nominatif : indiquez l'adresse pour laquelle l'émettre — la vôtre, de préférence.
                </div>
              </div>
              <input style={{ ...input, flex: '0 1 240px', background: '#fff' }} type="email" value={testTo}
                onChange={(e) => setTestTo(e.target.value)} placeholder="votre.adresse@atelierby.be" autoComplete="off" />
              <button style={btn} onClick={async () => {
                const mail = testTo.trim()
                if (!mail) { setMsg({ ok: false, text: 'Indiquez une adresse e-mail pour le lien de test.' }); return }
                const url = await formPublicLink(form.id, mail, 'Test', 7)
                if (url) { setTestLink(url); setMsg(null) }
                else setMsg({ ok: false, text: "Le lien n'a pas pu être créé — enregistrez d'abord le formulaire." })
              }}>🔗 Lien de test</button>
            </div>
            {testLink && (
              <div style={{ marginTop: 11, borderTop: '1px solid rgba(35,34,32,.1)', paddingTop: 11 }}>
                <div style={{ fontSize: '11.5px', color: '#8A847C', lineHeight: 1.5, marginBottom: 8 }}>
                  Valable 7 jours. Ouvrez-le en <b>fenêtre privée</b> pour voir la page sans votre session.
                  Les réponses envoyées seront enregistrées pour cette adresse.
                </div>
                <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
                  <input readOnly value={testLink} onFocus={(e) => e.currentTarget.select()}
                    style={{ ...input, flex: '1 1 260px', background: '#fff', fontFamily: 'ui-monospace,monospace', fontSize: '12px' }} />
                  <a href={testLink} target="_blank" rel="noreferrer" style={{ ...primary, textDecoration: 'none', display: 'inline-block' }}>Ouvrir</a>
                  <button style={btn} onClick={() => { void navigator.clipboard?.writeText(testLink); setMsg({ ok: true, text: 'Lien copié.' }) }}>Copier</button>
                </div>
              </div>
            )}
          </div>

          <div style={{ fontSize: '12px', letterSpacing: '.1em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, margin: '22px 0 10px' }}>Questions</div>

          <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
            {fields.map((f, i) => (
              <div key={i} style={{ background: '#F9F8F5', border: '1px solid rgba(35,34,32,.1)', borderRadius: 10, padding: '12px 13px' }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 10 }}>
                  <span style={{ width: 22, height: 22, flex: '0 0 auto', borderRadius: '50%', background: ACCENT, color: '#fff', fontSize: '11.5px', fontWeight: 700, display: 'inline-flex', alignItems: 'center', justifyContent: 'center' }}>{f.ftype === 'section' ? '§' : fields.slice(0, i + 1).filter((x) => x.ftype !== 'section').length}</span>
                  <input style={{ ...input, flex: 1, background: '#fff', ...(f.ftype === 'section' ? { fontWeight: 700, color: ACCENT } : {}) }} value={f.label} onChange={(e) => patch(i, { label: e.target.value })}
                    placeholder={f.ftype === 'section' ? 'Titre de la section — ex. Projet et moyens financiers' : 'Intitulé de la question'} />
                  <button style={btn} title="Monter" onClick={() => move(i, -1)} disabled={i === 0}>↑</button>
                  <button style={btn} title="Descendre" onClick={() => move(i, 1)} disabled={i === fields.length - 1}>↓</button>
                  <button style={{ ...btn, color: ACCENT }} title="Supprimer la question" onClick={() => setFields((l) => l.filter((_, fi) => fi !== i))}>✕</button>
                </div>
                <div style={{ display: 'grid', gridTemplateColumns: '180px 1fr auto', gap: 10, alignItems: 'center' }} className="crm-contacts-grid">
                  <select style={{ ...input, background: '#fff' }} value={f.ftype}
                    onChange={(e) => {
                      const t = e.target.value as FormFieldType
                      // « Disponibilités » arrive avec ses quatre moments, à ajuster ;
                      // un titre de section n'est jamais obligatoire.
                      const options = t === 'dispo' && !f.options.some((o) => o.trim()) ? DISPO_MOMENTS : hasOptions(t) ? f.options : []
                      patch(i, { ftype: t, options, ...(t === 'section' ? { required: false } : {}) })
                    }}>
                    {FORM_FIELD_TYPES.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
                  </select>
                  <input style={{ ...input, background: '#fff' }} value={f.help} onChange={(e) => patch(i, { help: e.target.value })}
                    placeholder={f.ftype === 'section' ? 'Texte sous le titre (facultatif)' : 'Précision affichée sous la question (facultative)'} />
                  <label style={{ display: 'inline-flex', alignItems: 'center', gap: 7, fontSize: '12.5px', color: '#5C5950', whiteSpace: 'nowrap', cursor: 'pointer', visibility: f.ftype === 'section' ? 'hidden' : 'visible' }}>
                    <input type="checkbox" checked={f.required} onChange={(e) => patch(i, { required: e.target.checked })} style={{ width: 15, height: 15, accentColor: ACCENT }} />
                    Obligatoire
                  </label>
                </div>
                {hasOptions(f.ftype) && (
                  <div style={{ marginTop: 10 }}>
                    <label style={label}>{f.ftype === 'dispo' ? 'Moments proposés pour chaque jour' : 'Réponses proposées'} <span style={{ color: '#B8B2A8', fontWeight: 400 }}>(une par ligne{f.ftype === 'dispo' ? ' — l’heure entre parenthèses fixe celle du rappel : « Matin (9 h – 12 h) »' : ''})</span></label>
                    <textarea style={{ ...input, background: '#fff', minHeight: 74, resize: 'vertical', lineHeight: 1.5 }}
                      value={f.options.join('\n')}
                      onChange={(e) => patch(i, { options: e.target.value.split('\n').map((o) => o.replace(/\r/g, '')) })}
                      placeholder={'Oui\nNon\nJe ne sais pas'} />
                  </div>
                )}
                {/* Pondération : ce qui alimente le score, donc le palier A/B/C/D.
                    Réservée aux réponses fermées — pondérer du texte libre
                    demanderait d'interpréter, donc d'arbitrer. */}
                {/* Type non pondérable : on le DIT ici. Ne rien afficher laissait
                    croire que la pondération n'existait pas, alors qu'elle
                    attendait simplement un type de réponse fermé. */}
                {!scorable(f.ftype) && f.ftype !== 'section' && f.ftype !== 'dispo' && (
                  <div style={{ marginTop: 10, fontSize: '12px', color: '#8A847C', lineHeight: 1.55 }}>
                    Pas de points sur ce type de réponse. Pour pondérer cette question, choisissez
                    <b> Choix unique</b>, <b>Choix multiple</b> ou <b>Oui / Non</b> — le texte libre
                    devrait être interprété pour être noté.
                  </div>
                )}
                {scorable(f.ftype) && scoreOpts(f).length === 0 && (
                  <div style={{ marginTop: 10, fontSize: '12px', color: '#8A847C', lineHeight: 1.55 }}>
                    Écrivez d'abord les réponses proposées ci-dessus : les points s'attribuent réponse par réponse.
                  </div>
                )}
                {scorable(f.ftype) && scoreOpts(f).length > 0 && (
                  <div style={{ marginTop: 10 }}>
                    <label style={label}>Points par réponse</label>
                    <div style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
                      {scoreOpts(f).map((o) => (
                        <div key={o} style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
                          <span style={{ flex: 1, minWidth: 0, fontSize: '13px', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{o}</span>
                          <input type="number" value={String(f.points?.[o] ?? 0)}
                            onChange={(e) => patch(i, { points: { ...(f.points ?? {}), [o]: parseInt(e.target.value, 10) || 0 } })}
                            style={{ ...input, background: '#fff', width: 92, flex: '0 0 auto', textAlign: 'right' }} />
                          <span style={{ fontSize: '12px', color: '#8A847C', flex: '0 0 auto', width: 26 }}>pts</span>
                        </div>
                      ))}
                    </div>
                  </div>
                )}
              </div>
            ))}
          </div>

          {(() => {
            // Un formulaire qui plafonne à 60 ne produira jamais de A : le total
            // maximum est la seule façon de voir si les seuils sont atteignables.
            const max = fields.reduce((acc, f) => {
              if (!scorable(f.ftype) || !f.points) return acc
              const vals = scoreOpts(f).map((o) => f.points?.[o] ?? 0)
              if (vals.length === 0) return acc
              // Choix multiple : toutes les réponses positives peuvent se cumuler.
              return acc + (f.ftype === 'multi' ? vals.filter((v) => v > 0).reduce((a, b) => a + b, 0) : Math.max(...vals))
            }, 0)
            // Total nul : le panneau reste, mais explique quoi faire. Le masquer
            // rendait la pondération invisible exactement là où elle manquait.
            if (max === 0) {
              return (
                <div style={{ display: 'flex', alignItems: 'center', gap: 11, background: '#F9F8F5', border: '1px dashed rgba(35,34,32,.18)', borderRadius: 12, padding: '12px 14px', marginTop: 12 }}>
                  <span style={{ fontSize: '24px', fontWeight: 600, letterSpacing: '-.02em', color: '#B8B2A8' }}>0</span>
                  <div style={{ fontSize: '11.5px', color: '#8A847C', lineHeight: 1.55 }}>
                    <b style={{ color: '#232220', fontSize: '12.5px' }}>Ce formulaire ne rapporte aucun point</b><br />
                    Il n'entrera donc pas dans le classement automatique des candidats. Pour l'activer,
                    passez une question en <b>Choix unique</b>, <b>Choix multiple</b> ou <b>Oui / Non</b>,
                    puis donnez des points à ses réponses.
                  </div>
                </div>
              )
            }
            return (
              <div style={{ display: 'flex', alignItems: 'center', gap: 11, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, padding: '12px 14px', marginTop: 12 }}>
                <span style={{ fontSize: '24px', fontWeight: 600, letterSpacing: '-.02em' }}>{max}</span>
                <div style={{ fontSize: '11.5px', color: '#8A847C', lineHeight: 1.55 }}>
                  <b style={{ color: '#232220', fontSize: '12.5px' }}>Total maximum de ce formulaire</b><br />
                  un total plus bas que le seuil A ne produira jamais de candidat A.
                </div>
              </div>
            )
          })()}
          <button style={{ ...btn, marginTop: 12 }} onClick={() => setFields((l) => [...l, NEW_FIELD()])}>+ Ajouter une question</button>

          {/* Versions NL / EN du questionnaire, à relire (demande client :
              « bien vérifier que tout est traduit »). Elles suivent le texte
              ENREGISTRÉ (`form`, pas la saisie en cours) : c'est lui que lit le
              candidat, et la traduction est indexée sur son français. Les
              valeurs restent françaises — seul l'affichage est traduit. */}
          <TraductionsModele contexte="questionnaire"
            intro="Le candidat lit ce questionnaire dans sa langue (bascule FR · NL · EN). Relisez chaque question, aide et choix — après avoir enregistré le français."
            textes={[
              { label: 'Nom du formulaire', fr: form.name },
              { label: 'Introduction', fr: form.intro, lignes: 2 },
              ...form.fields.flatMap((f, i) => [
                { label: `Question ${i + 1}`, fr: f.label },
                { label: `Question ${i + 1} — aide`, fr: f.help, lignes: 2 },
                ...f.options.map((o, k) => ({ label: `Question ${i + 1} — choix ${k + 1}`, fr: o })),
              ]),
            ].filter((t) => t.fr.trim() !== '')} />

          <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, marginTop: 18, flexWrap: 'wrap' }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: 14, flexWrap: 'wrap' }}>
              <button style={{ ...btn, color: ACCENT, borderColor: 'rgba(141,29,44,.3)' }} onClick={onDelete}>Supprimer le formulaire</button>
              {msg && <span style={{ fontSize: '12.5px', fontWeight: 600, color: msg.ok ? '#1A6629' : ACCENT }}>{msg.text}</span>}
            </div>
            <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={save}>{saving ? '…' : 'Enregistrer'}</button>
          </div>

        </div>
      )}
    </div>
  )
}
