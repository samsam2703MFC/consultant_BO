import { useEffect, useMemo, useRef, useState } from 'react'
import { sendNewsletter, listDocuments, listForms, type AiSettings, type DocItem, type CrmForm } from './api'
import { applyMailLayout, textToEmailHtml } from './docmerge'
import type { Candidate, Stage } from './data'

const ACCENT = '#8D1D2C'

/**
 * Le répertoire : TOUS les candidats encodés, sans exception.
 *
 * Le Parcours ne montre que les dossiers vivants, les Archives que les
 * dossiers clos : personne ne voyait l'ensemble, alors que c'est l'ensemble
 * qu'on interroge quand on cherche « qui avons-nous déjà rencontré ». C'est
 * aussi depuis cette liste complète qu'on choisit à qui écrire.
 */
export default function Repertoire({ candidates, stages, settings, user, onOpen, onFlash }: {
  candidates: Candidate[]
  stages: Stage[]
  settings: AiSettings | null
  user: string
  onOpen: (idx: number) => void
  onFlash: (ok: boolean, text: string) => void
}) {
  const [q, setQ] = useState('')
  const [statut, setStatut] = useState<'tous' | 'encours' | 'sortis'>('tous')
  const [notesOuvertes, setNotesOuvertes] = useState<Set<number>>(new Set())
  const [choisis, setChoisis] = useState<Set<string>>(new Set())
  const [lettre, setLettre] = useState(false)
  const [sujet, setSujet] = useState('')
  const [corps, setCorps] = useState('')
  const [envoi, setEnvoi] = useState(false)
  const [apercu, setApercu] = useState(false)
  // Pièces jointes et questionnaire : chargés à l'ouverture de la modale
  // seulement — inutile d'interroger le serveur pour consulter le répertoire.
  const [docs, setDocs] = useState<DocItem[]>([])
  const [forms, setForms] = useState<CrmForm[]>([])
  const [docsChoisis, setDocsChoisis] = useState<number[]>([])
  const [formId, setFormId] = useState<number | ''>('')
  const corpsRef = useRef<HTMLTextAreaElement | null>(null)
  useEffect(() => {
    if (!lettre) return
    listDocuments().then((d) => setDocs(d.slice(0, 200)))
    listForms().then(setForms)
  }, [lettre])

  /** Insère une variable À L'ENDROIT DU CURSEUR — l'ajouter en fin de texte
   *  obligeait à la déplacer à la main à chaque fois. */
  const inserer = (jeton: string) => {
    const el = corpsRef.current
    if (!el) { setCorps((c) => c + jeton); return }
    const a = el.selectionStart ?? corps.length
    const b = el.selectionEnd ?? a
    const neuf = corps.slice(0, a) + jeton + corps.slice(b)
    setCorps(neuf)
    requestAnimationFrame(() => { el.focus(); el.setSelectionRange(a + jeton.length, a + jeton.length) })
  }

  const lignes = useMemo(() => {
    const t = q.trim().toLowerCase()
    return candidates
      .map((c, idx) => ({ c, idx }))
      .filter(({ c }) => statut === 'tous' || (statut === 'sortis' ? !!c.closed : !c.closed))
      .filter(({ c }) => {
        if (!t) return true
        // La recherche porte AUSSI sur les notes : c'est souvent la seule trace
        // de ce qu'on cherche (« a un local », « rappelé en mai »).
        const notes = [c.notesText ?? '', ...(c.notes ?? []).map((n) => n.text)].join(' ')
        return [c.name, c.email ?? '', c.phone ?? '', c.zone ?? '', notes].join(' ').toLowerCase().includes(t)
      })
      .sort((a, b) => a.c.name.localeCompare(b.c.name, 'fr'))
  }, [candidates, q, statut])

  const avecMail = lignes.filter(({ c }) => (c.email ?? '').trim() !== '')
  const tousChoisis = avecMail.length > 0 && avecMail.every(({ c }) => choisis.has(c.email!.toLowerCase()))
  const basculerTout = () => {
    const n = new Set(choisis)
    if (tousChoisis) avecMail.forEach(({ c }) => n.delete(c.email!.toLowerCase()))
    else avecMail.forEach(({ c }) => n.add(c.email!.toLowerCase()))
    setChoisis(n)
  }
  const basculer = (mail: string) => {
    const n = new Set(choisis)
    if (n.has(mail)) n.delete(mail); else n.add(mail)
    setChoisis(n)
  }

  const envoyer = async () => {
    if (envoi) return
    const to = [...choisis]
    if (!to.length) { onFlash(false, 'Choisissez au moins un destinataire.'); return }
    if (!window.confirm(`Envoyer « ${sujet.trim() || '(sans objet)'} » à ${to.length} candidat(s) ?\n\nChaque envoi laisse une trace dans le fil du candidat.`)) return
    setEnvoi(true)
    const r = await sendNewsletter({ subject: sujet.trim(), body: corps, to, documentIds: docsChoisis, formId: formId === '' ? null : Number(formId) })
    setEnvoi(false)
    if (!r.ok) { onFlash(false, `Envoi refusé : ${r.error}.`); return }
    onFlash(r.failed === 0, r.failed === 0
      ? `Lettre envoyée à ${r.sent} candidat(s).`
      : `${r.sent} envoi(s) réussi(s), ${r.failed} échec(s) — détail dans la Messagerie.`)
    if (r.failed === 0) { setLettre(false); setChoisis(new Set()); setSujet(''); setCorps(''); setDocsChoisis([]); setFormId('') }
  }

  const champ: React.CSSProperties = {
    width: '100%', boxSizing: 'border-box', border: '1px solid rgba(35,34,32,.16)', borderRadius: 10,
    padding: '10px 12px', fontSize: '13.5px', fontFamily: 'inherit', color: '#232220', background: '#fff',
  }
  const onglet = (on: boolean): React.CSSProperties => ({
    border: '1px solid ' + (on ? ACCENT : 'rgba(35,34,32,.16)'), background: on ? ACCENT : '#fff',
    color: on ? '#fff' : '#5C5950', borderRadius: 999, padding: '6px 14px', fontSize: '12.5px',
    fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit',
  })

  return (
    <div style={{ animation: 'crmUp .3s ease' }}>
      <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 16, flexWrap: 'wrap', marginBottom: 20 }}>
        <div>
          <p style={{ fontSize: '10.5px', letterSpacing: '.18em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, margin: 0 }}>Tous les candidats</p>
          <h1 style={{ fontSize: '30px', fontWeight: 400, letterSpacing: '-.02em', margin: '6px 0 0' }}>{lignes.length} fiche{lignes.length > 1 ? 's' : ''}</h1>
          <p style={{ fontSize: '13px', color: '#8A847C', margin: '6px 0 0', lineHeight: 1.6 }}>
            Encodés depuis le début, en cours comme sortis. La recherche porte aussi sur les notes.
          </p>
        </div>
        <button className="crm-cta" disabled={choisis.size === 0} onClick={() => setLettre(true)}
          style={{ flex: '0 0 auto', border: 'none', background: choisis.size ? ACCENT : '#D8D2C8', color: '#fff', borderRadius: 999, padding: '12px 20px', fontSize: '13.5px', fontWeight: 600, cursor: choisis.size ? 'pointer' : 'default', fontFamily: 'inherit' }}>
          ✉ Écrire à {choisis.size || 'la sélection'}
        </button>
      </div>

      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'center', marginBottom: 14 }}>
        <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Nom, e-mail, téléphone, localisation, note…"
          style={{ ...champ, flex: '1 1 280px', maxWidth: 420 }} />
        {([['tous', 'Tous'], ['encours', 'En cours'], ['sortis', 'Sortis']] as const).map(([k, lbl]) => (
          <button key={k} onClick={() => setStatut(k)} style={onglet(statut === k)}>{lbl}</button>
        ))}
        {avecMail.length > 0 && (
          <button onClick={basculerTout} style={onglet(false)}>{tousChoisis ? 'Tout décocher' : `Tout cocher (${avecMail.length})`}</button>
        )}
      </div>

      {lignes.length === 0 && <div style={{ fontSize: '13px', color: '#8A847C' }}>Aucune fiche ne correspond.</div>}

      <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
        {lignes.map(({ c, idx }) => {
          const mail = (c.email ?? '').trim().toLowerCase()
          const sorti = !!c.closed
          const notes = [...(c.notes ?? [])]
          const libre = (c.notesText ?? '').trim()
          const nbNotes = notes.length + (libre ? 1 : 0)
          const ouvert = notesOuvertes.has(idx)
          const etape = stages[Math.max(0, Math.min(stages.length - 1, c.stageIdx))]?.name ?? ''
          return (
            <div key={idx} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.11)', borderRadius: 12, padding: '12px 14px', boxShadow: sorti ? 'inset 3px 0 0 ' + ACCENT : undefined }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
                {/* Colonne fixe : la case ne bouge pas d'une ligne à l'autre. */}
                <span style={{ flex: '0 0 22px', width: 22, display: 'inline-flex', justifyContent: 'center' }}>
                  <input type="checkbox" disabled={!mail} checked={!!mail && choisis.has(mail)} onChange={() => mail && basculer(mail)}
                    title={mail ? 'Inclure dans la lettre' : "Pas d'e-mail sur cette fiche"} style={{ width: 15, height: 15, accentColor: ACCENT, cursor: mail ? 'pointer' : 'default' }} />
                </span>
                <button onClick={() => onOpen(idx)} style={{ flex: '1 1 220px', minWidth: 0, textAlign: 'left', border: 'none', background: 'none', padding: 0, cursor: 'pointer', fontFamily: 'inherit', color: 'inherit' }}>
                  <span style={{ display: 'block', fontSize: '14px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', color: sorti ? ACCENT : '#232220', textDecoration: sorti ? 'line-through' : undefined }}>{c.name}</span>
                  <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', marginTop: 2, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
                    {[c.email || 'sans e-mail', c.phone || null, c.zone || 'sans localisation'].filter(Boolean).join(' · ')}
                  </span>
                </button>
                <span style={{ flex: '0 0 150px', width: 150, fontSize: '11.5px', color: sorti ? ACCENT : '#5C5950', fontWeight: sorti ? 600 : undefined, textAlign: 'right', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
                  {sorti ? `Sorti${c.closureReason ? ' — ' + c.closureReason : ''}` : etape}
                </span>
                <span style={{ flex: '0 0 86px', width: 86, display: 'inline-flex', justifyContent: 'flex-end' }}>
                  {nbNotes > 0 && (
                    <button onClick={() => { const n = new Set(notesOuvertes); if (ouvert) n.delete(idx); else n.add(idx); setNotesOuvertes(n) }}
                      style={{ border: '1px solid rgba(35,34,32,.14)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '4px 10px', fontSize: '11.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>
                      {nbNotes} note{nbNotes > 1 ? 's' : ''} {ouvert ? '▴' : '▾'}
                    </button>
                  )}
                </span>
              </div>
              {ouvert && (
                <div style={{ borderTop: '1px dashed rgba(35,34,32,.14)', marginTop: 11, paddingTop: 10, display: 'flex', flexDirection: 'column', gap: 9 }}>
                  {libre && (
                    <div style={{ fontSize: '12.5px', color: '#3A3833', lineHeight: 1.55, whiteSpace: 'pre-wrap' }}>
                      <span style={{ fontSize: '11px', color: '#8A847C', display: 'block', marginBottom: 2 }}>Note d'encodage</span>{libre}
                    </div>
                  )}
                  {notes.map((n, i) => (
                    <div key={i} style={{ fontSize: '12.5px', color: '#3A3833', lineHeight: 1.55, whiteSpace: 'pre-wrap' }}>
                      <span style={{ fontSize: '11px', color: '#8A847C', display: 'block', marginBottom: 2 }}>{[n.author, n.date].filter(Boolean).join(' · ')}</span>{n.text}
                    </div>
                  ))}
                </div>
              )}
            </div>
          )
        })}
      </div>

      {lettre && (
        <div style={{ position: 'fixed', inset: 0, zIndex: 240, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16 }}>
          <div onClick={() => !envoi && setLettre(false)} style={{ position: 'absolute', inset: 0, background: 'rgba(35,34,32,.5)', backdropFilter: 'blur(3px)' }} />
          <div style={{ position: 'relative', width: 'min(680px, 96vw)', maxHeight: '92vh', overflowY: 'auto', background: '#fff', borderRadius: 16, padding: '22px 24px 20px', boxShadow: '0 20px 60px rgba(20,19,18,.3)', fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: '#232220' }}>
            <div style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 5 }}>Lettre d'information</div>
            <div style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em', marginBottom: 4 }}>À {choisis.size} candidat{choisis.size > 1 ? 's' : ''}</div>
            <div style={{ fontSize: '12px', color: '#8A847C', marginBottom: 16, lineHeight: 1.55 }}>
              Variables : <b>{'{prenom}'}</b>, <b>{'{nom}'}</b>, <b>{'{email}'}</b>. Chaque envoi est personnalisé et tracé dans le fil du candidat. Une adresse présente sur deux fiches ne reçoit qu'un exemplaire.
            </div>
            <label style={{ display: 'block', fontSize: '12px', color: '#8A847C', marginBottom: 6 }}>Objet</label>
            <input value={sujet} onChange={(e) => setSujet(e.target.value)} style={{ ...champ, fontWeight: 600, marginBottom: 14 }} placeholder="Des nouvelles de L'Atelier By" />
            <label style={{ display: 'block', fontSize: '12px', color: '#8A847C', marginBottom: 6 }}>Message</label>
            <textarea ref={corpsRef} value={corps} onChange={(e) => setCorps(e.target.value)} rows={10}
              style={{ ...champ, lineHeight: 1.6, resize: 'vertical' }}
              placeholder={"Bonjour {prenom},\n\n…\n\nL'équipe L'Atelier By"} />
            <div style={{ fontSize: '11px', color: '#B8B2A8', margin: '7px 2px 0', lineHeight: 1.5 }}>
              Le message part dans l'habillage HTML de la marque. Une ligne qui n'est qu'une adresse devient un bouton.
            </div>
            {/* Variables : cliquables, insérées au curseur. */}
            <div style={{ marginTop: 10 }}>
              <div style={{ fontSize: '11px', color: '#B8B2A8', marginBottom: 6 }}>Variables — cliquez pour insérer au curseur :</div>
              <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6 }}>
                {[
                  ['prenom', 'Prénom du candidat'],
                  ['nom', 'Nom complet'],
                  ['email', 'Son adresse e-mail'],
                  ['formulaire', 'Lien vers le questionnaire choisi ci-dessous — propre à chaque destinataire'],
                ].map(([k, aide]) => (
                  <button key={k} type="button" title={aide} onClick={() => inserer(`{${k}}`)}
                    style={{ fontSize: '11px', background: '#F4EFE8', color: '#6b4420', border: '1px solid rgba(107,68,32,.15)', borderRadius: 6, padding: '3px 8px', cursor: 'pointer', fontFamily: 'ui-monospace,Menlo,monospace' }}>{`{${k}}`}</button>
                ))}
              </div>
            </div>

            {/* Questionnaire : un lien NOMINATIF par destinataire — un lien
                unique partagé à toute la liste enregistrerait toutes les
                réponses sur la même personne. */}
            <div style={{ marginTop: 14 }}>
              <label style={{ display: 'block', fontSize: '12px', color: '#8A847C', marginBottom: 6 }}>Joindre un questionnaire</label>
              <select value={formId} onChange={(e) => setFormId(e.target.value === '' ? '' : Number(e.target.value))} style={{ ...champ, appearance: 'auto', cursor: 'pointer' }}>
                <option value="">— aucun —</option>
                {forms.map((f) => <option key={f.id} value={f.id}>{f.name}</option>)}
              </select>
              {formId !== '' && (
                <div style={{ fontSize: '11.5px', color: '#5C5950', marginTop: 6, lineHeight: 1.5 }}>
                  Chaque candidat reçoit <b>son propre lien</b>, valable 60 jours. Placez <code style={{ fontFamily: 'ui-monospace,monospace' }}>{'{formulaire}'}</code> dans le message pour choisir où il apparaît — sinon il est ajouté en bouton, en pied.
                </div>
              )}
            </div>

            {/* Documents : les mêmes pour tout le monde. */}
            <div style={{ marginTop: 14 }}>
              <label style={{ display: 'block', fontSize: '12px', color: '#8A847C', marginBottom: 6 }}>
                Joindre un document {docsChoisis.length > 0 && <span style={{ color: ACCENT, fontWeight: 600 }}>· {docsChoisis.length} sur 5</span>}
              </label>
              {docs.length === 0 && <div style={{ fontSize: '12px', color: '#B8B2A8' }}>Aucun document disponible (onglet Documents).</div>}
              {docs.length > 0 && (
                <div style={{ maxHeight: 150, overflowY: 'auto', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '8px 10px', display: 'flex', flexDirection: 'column', gap: 6 }}>
                  {docs.map((d) => {
                    const on = docsChoisis.includes(d.id)
                    const plein = !on && docsChoisis.length >= 5
                    return (
                      <label key={d.id} title={plein ? 'Cinq pièces jointes au maximum' : ''} style={{ display: 'flex', alignItems: 'flex-start', gap: 8, cursor: plein ? 'default' : 'pointer', opacity: plein ? 0.45 : 1 }}>
                        <input type="checkbox" checked={on} disabled={plein}
                          onChange={() => setDocsChoisis((xs) => on ? xs.filter((x) => x !== d.id) : [...xs, d.id])}
                          style={{ marginTop: 2, accentColor: ACCENT }} />
                        <span style={{ fontSize: '12.5px', color: '#3A3833', lineHeight: 1.45 }}>
                          {d.name}
                          {d.prospect && <span style={{ color: '#8A847C' }}> · {d.prospect}</span>}
                        </span>
                      </label>
                    )
                  })}
                </div>
              )}
              {docsChoisis.some((id) => docs.find((d) => d.id === id)?.prospect) && (
                <div style={{ fontSize: '11.5px', color: ACCENT, marginTop: 6, lineHeight: 1.5, fontWeight: 600 }}>
                  ⚠ Un des documents choisis a été généré pour un candidat précis : il partira tel quel à TOUTE la liste.
                </div>
              )}
            </div>
            <div style={{ display: 'flex', gap: 10, marginTop: 12, flexWrap: 'wrap' }}>
              <button onClick={() => setApercu((a) => !a)} style={onglet(apercu)}>{apercu ? "Masquer l'aperçu" : "Voir l'aperçu"}</button>
            </div>
            {apercu && (
              <div style={{ border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, overflow: 'hidden', marginTop: 12 }}>
                <div style={{ padding: '11px 14px', background: '#F9F8F5', borderBottom: '1px solid rgba(35,34,32,.1)', fontSize: '14px', fontWeight: 600 }}>{sujet.trim() || <span style={{ color: '#B8B2A8' }}>(sans objet)</span>}</div>
                <iframe title="aperçu-lettre" srcDoc={applyMailLayout(settings?.mailLayout, textToEmailHtml(corps.replace(/\{prenom\}/g, 'Marie').replace(/\{nom\}/g, 'Marie Dupont')))} sandbox="" style={{ width: '100%', height: '38vh', border: 'none', background: '#fff', display: 'block' }} />
              </div>
            )}
            <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 10, marginTop: 18 }}>
              <button disabled={envoi} onClick={() => setLettre(false)} style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '11px 20px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>Annuler</button>
              <button disabled={envoi || !sujet.trim() || !corps.trim()} onClick={envoyer}
                style={{ border: 'none', background: envoi || !sujet.trim() || !corps.trim() ? '#D8D2C8' : ACCENT, color: '#fff', borderRadius: 999, padding: '11px 22px', fontSize: '13.5px', fontWeight: 600, cursor: envoi ? 'default' : 'pointer', fontFamily: 'inherit' }}>
                {envoi ? 'Envoi en cours…' : `Envoyer à ${choisis.size}`}
              </button>
            </div>
            <div style={{ fontSize: '10.5px', color: '#B8B2A8', textAlign: 'right', marginTop: 8 }}>Envoyé par {user || 'vous'}</div>
          </div>
        </div>
      )}
    </div>
  )
}
