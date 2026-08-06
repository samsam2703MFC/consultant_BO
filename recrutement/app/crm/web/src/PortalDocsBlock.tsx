import { useEffect, useState } from 'react'
import { listPortalDocs, savePortalDoc, deletePortalDoc, type PortalDoc } from './api'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"
const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 6 }
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#232220', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '10px 12px' }
const btn: React.CSSProperties = { background: '#fff', border: '1px solid rgba(35,34,32,.14)', color: '#5C5950', borderRadius: 8, padding: '7px 13px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }
const primary: React.CSSProperties = { background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '9px 18px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }

/**
 * « Mes documents » de l'espace candidat (cd_documents), piloté depuis le CRM :
 * titre, sous-titre (format, poids…), réservation au Niveau 2, mention légale
 * éventuelle, ordre d'affichage.
 */
export default function PortalDocsBlock() {
  const [docs, setDocs] = useState<PortalDoc[]>([])
  const [loading, setLoading] = useState(true)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)

  const reload = async () => { setDocs(await listPortalDocs()); setLoading(false) }
  useEffect(() => { void reload() }, [])

  const create = async () => {
    const d = await savePortalDoc(null, { title: 'Nouveau document', meta: 'PDF' })
    if (!d) { setMsg({ ok: false, text: 'Création impossible.' }); return }
    setMsg(null); await reload()
  }
  const patch = async (id: number, data: Partial<PortalDoc> & { move?: 'up' | 'down' }) => {
    const d = await savePortalDoc(id, data)
    if (!d) { setMsg({ ok: false, text: "Échec de l'enregistrement." }); return }
    setMsg(null); await reload()
  }
  const remove = async (d: PortalDoc) => {
    if (!confirm(`Supprimer le document « ${d.title} » de l'espace candidat ?`)) return
    if (!(await deletePortalDoc(d.id))) { setMsg({ ok: false, text: 'Suppression impossible.' }); return }
    setMsg({ ok: true, text: 'Document supprimé.' }); await reload()
  }

  return (
    <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '20px 22px' }}>
      <div style={{ display: 'flex', alignItems: 'flex-start', gap: 14, flexWrap: 'wrap' }}>
        <span style={{ fontSize: 20 }}>📄</span>
        <div style={{ flex: 1, minWidth: 220 }}>
          <div style={{ fontSize: '15.5px', fontWeight: 600, color: '#232220' }}>« Mes documents » de l'espace candidat</div>
          <div style={{ fontSize: '12.5px', color: '#8A847C', marginTop: 3, lineHeight: 1.5 }}>
            La liste des documents montrée au candidat dans son dossier (brochure, FAQ, DIP, contrat…).
            Le sous-titre décrit le document (« PDF · 3,2 Mo »). Un document « Niveau 2 » reste verrouillé
            tant que le dossier du candidat n'est pas validé.
          </div>
        </div>
        <button style={primary} onClick={create}>+ Ajouter un document</button>
      </div>

      {msg && <div style={{ marginTop: 14, fontSize: '12.5px', fontWeight: 600, color: msg.ok ? '#1A6629' : ACCENT }}>{msg.text}</div>}

      <div style={{ display: 'flex', flexDirection: 'column', gap: 10, marginTop: 18 }}>
        {loading && <div style={{ fontSize: '13px', color: '#8A847C' }}>Chargement…</div>}
        {!loading && docs.length === 0 && (
          <div style={{ fontSize: '13px', color: '#8A847C', background: '#F9F8F5', border: '1px dashed rgba(35,34,32,.16)', borderRadius: 12, padding: '18px 16px', lineHeight: 1.55 }}>
            Aucun document. La rubrique « Mes documents » de l'espace candidat restera vide tant qu'il n'y en a pas.
          </div>
        )}
        {docs.map((d, i) => (
          <DocRow key={d.id} doc={d} first={i === 0} last={i === docs.length - 1}
            onPatch={(data) => patch(d.id, data)} onDelete={() => remove(d)} />
        ))}
      </div>
    </div>
  )
}

function DocRow({ doc, first, last, onPatch, onDelete }: {
  doc: PortalDoc; first: boolean; last: boolean
  onPatch: (data: Partial<PortalDoc> & { move?: 'up' | 'down' }) => void
  onDelete: () => void
}) {
  // Champs libres enregistrés à la sortie (pas à chaque frappe).
  return (
    <div style={{ border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, padding: '13px 15px' }}>
      <div style={{ display: 'grid', gridTemplateColumns: '1.6fr 1.2fr auto', gap: 10, alignItems: 'end' }} className="crm-contacts-grid">
        <div>
          <label style={label}>Titre</label>
          <input key={'t' + doc.id + doc.title} style={input} defaultValue={doc.title}
            onBlur={(e) => { const t = e.target.value.trim(); if (t !== '' && t !== doc.title) onPatch({ title: t }) }} />
        </div>
        <div>
          <label style={label}>Sous-titre <span style={{ color: '#B8B2A8', fontWeight: 400 }}>(« PDF · 3,2 Mo »…)</span></label>
          <input key={'m' + doc.id + doc.meta} style={input} defaultValue={doc.meta}
            onBlur={(e) => { const m = e.target.value.trim(); if (m !== doc.meta) onPatch({ meta: m }) }} />
        </div>
        <div style={{ display: 'flex', gap: 6, paddingBottom: 2 }}>
          <button style={btn} title="Monter" disabled={first} onClick={() => onPatch({ move: 'up' })}>↑</button>
          <button style={btn} title="Descendre" disabled={last} onClick={() => onPatch({ move: 'down' })}>↓</button>
          <button style={{ ...btn, color: ACCENT }} title="Supprimer" onClick={onDelete}>✕</button>
        </div>
      </div>
      <div style={{ marginTop: 10 }}>
        <label style={label}>Mention légale <span style={{ color: '#B8B2A8', fontWeight: 400 }}>(facultatif — ex. délai de réflexion du DIP)</span></label>
        <input key={'l' + doc.id + doc.legalNote} style={input} defaultValue={doc.legalNote}
          onBlur={(e) => { const l = e.target.value.trim(); if (l !== doc.legalNote) onPatch({ legalNote: l }) }} />
      </div>
      <label style={{ display: 'inline-flex', alignItems: 'center', gap: 8, marginTop: 10, fontSize: '12.5px', color: '#5C5950', cursor: 'pointer' }}>
        <input type="checkbox" checked={doc.requiresN2} onChange={(e) => onPatch({ requiresN2: e.target.checked })} style={{ width: 15, height: 15, accentColor: ACCENT }} />
        Réservé au Niveau 2 (verrouillé tant que le dossier n'est pas validé)
      </label>
    </div>
  )
}
