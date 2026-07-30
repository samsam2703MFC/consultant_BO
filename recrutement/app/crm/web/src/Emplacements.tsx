import { useEffect, useRef, useState } from 'react'
import {
  listOpportunities, saveOpportunity, archiveOpportunity, deleteOpportunity,
  uploadOpportunityPhoto, type Opportunity, type OppKind,
} from './api'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

// list-box options for the `kind` enum
const KINDS: { value: OppKind; label: string; bg: string; fg: string }[] = [
  { value: 'avail', label: 'Disponible', bg: '#F7EFE6', fg: '#6b4420' },
  { value: 'prospect', label: 'Prospection', bg: '#EFEDF6', fg: '#4B3F7A' },
  { value: 'signed', label: 'Bail signé', bg: '#E7F2EA', fg: '#1A6629' },
  { value: 'works', label: 'Travaux en cours', bg: '#F9EEF0', fg: ACCENT },
]
const kindStyle = (k: string): React.CSSProperties => {
  const o = KINDS.find((x) => x.value === k)
  return { display: 'inline-flex', alignItems: 'center', borderRadius: 999, padding: '4px 11px', fontSize: '11.5px', fontWeight: 600, background: o?.bg ?? '#EFEAE1', color: o?.fg ?? '#5C5950', whiteSpace: 'nowrap' }
}
const kindLabel = (k: string) => KINDS.find((x) => x.value === k)?.label ?? k

const emptyOpp = (): Partial<Opportunity> => ({
  position: 0, city: '', spot: '', surface: '', revenue: '', investment: '',
  completion: '', status: 'Disponible', kind: 'avail', photo: null, archived: 0, lat: null, lng: null,
})

const eyebrow: React.CSSProperties = { fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: 0 }
const h1: React.CSSProperties = { fontSize: '30px', fontWeight: 400, letterSpacing: '-.02em', margin: '4px 0 0' }
const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 6 }
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#232220', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '10px 12px' }

export default function Emplacements() {
  const [items, setItems] = useState<Opportunity[]>([])
  const [showArchived, setShowArchived] = useState(false)
  const [editing, setEditing] = useState<Partial<Opportunity> | null>(null)
  const [photoFile, setPhotoFile] = useState<File | null>(null)
  const [busy, setBusy] = useState(false)
  const fileRef = useRef<HTMLInputElement>(null)

  const load = () => listOpportunities().then(setItems)
  useEffect(() => { load() }, [])

  const set = (patch: Partial<Opportunity>) => setEditing((e) => (e ? { ...e, ...patch } : e))
  const openNew = () => { setEditing(emptyOpp()); setPhotoFile(null) }
  const openEdit = (o: Opportunity) => { setEditing({ ...o }); setPhotoFile(null) }
  const close = () => { setEditing(null); setPhotoFile(null) }

  const save = async () => {
    if (!editing || busy) return
    setBusy(true)
    const id = await saveOpportunity(editing.id ?? null, editing)
    if (id != null && photoFile) await uploadOpportunityPhoto(id, photoFile)
    setBusy(false)
    close()
    await load()
  }
  const toggleArchive = async (o: Opportunity) => { await archiveOpportunity(o.id, !o.archived); await load() }
  /** Propose (ou retire) l'emplacement dans la liste du formulaire de la page franchise. */
  const toggleLanding = async (o: Opportunity) => { await saveOpportunity(o.id, { ...o, onLanding: !o.onLanding }); await load() }
  const remove = async (o: Opportunity) => {
    if (window.confirm(`Supprimer définitivement « ${o.city} — ${o.spot} » ? Cette action est irréversible.`)) {
      await deleteOpportunity(o.id); await load()
    }
  }

  const visible = items.filter((o) => (showArchived ? true : !o.archived))
  const previewUrl = photoFile ? URL.createObjectURL(photoFile) : (editing?.photo || null)

  return (
    <div style={{ animation: 'crmUp .3s ease' }}>
      <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 16, flexWrap: 'wrap', marginBottom: 24 }}>
        <div>
          <p style={eyebrow}>Développement du réseau</p>
          <h1 style={h1}>Emplacements & opportunités</h1>
          <p style={{ fontSize: '14px', color: '#8A847C', margin: '8px 0 0', maxWidth: '60ch', lineHeight: 1.5 }}>Les emplacements libres ou en voie de l'être, affichés aux candidats. Ajoutez, éditez, archivez et illustrez-les d'une photo.</p>
        </div>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
          <label style={{ display: 'inline-flex', alignItems: 'center', gap: 7, fontSize: '12.5px', color: '#5C5950', cursor: 'pointer' }}>
            <input type="checkbox" checked={showArchived} onChange={(e) => setShowArchived(e.target.checked)} /> Voir les archivés
          </label>
          <button onClick={openNew} style={{ display: 'inline-flex', alignItems: 'center', gap: 7, background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '10px 18px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }}>+ Ajouter un emplacement</button>
        </div>
      </div>

      <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, overflow: 'hidden', boxShadow: '0 1px 2px rgba(28,59,46,.04),0 6px 22px rgba(28,59,46,.04)' }}>
        {items.some((o) => o.ready === false) && (
          <div style={{ background: '#F9EEF0', borderBottom: '1px solid rgba(141,29,44,.16)', padding: '12px 18px', fontSize: '12.5px', lineHeight: 1.5, color: '#5C5950' }}>
            <b style={{ color: ACCENT, fontWeight: 600 }}>Migration à passer.</b> Importez <code style={{ fontSize: '11.5px', background: '#F4EFE8', borderRadius: 4, padding: '1px 5px' }}>app/db/landing-zones.sql</code> dans phpMyAdmin pour proposer des emplacements sur la page franchise.
          </div>
        )}
        {visible.length === 0 && <div style={{ padding: '28px 22px', textAlign: 'center', color: '#B8B2A8', fontSize: '13.5px' }}>Aucun emplacement. Cliquez sur « Ajouter un emplacement ».</div>}
        {visible.map((o, i) => (
          <div key={o.id} className="crm-emp-row" style={{ display: 'flex', alignItems: 'center', gap: 14, padding: '13px 18px', borderTop: i ? '1px solid rgba(35,34,32,.06)' : 'none', opacity: o.archived ? 0.55 : 1 }}>
            <span className="crm-emp-photo" style={{ width: 52, height: 52, flex: '0 0 auto', borderRadius: 10, background: o.photo ? `center/cover no-repeat url("${o.photo}")` : '#F1ECE4', display: 'flex', alignItems: 'center', justifyContent: 'center', color: '#B8B2A8', fontSize: '10px' }}>{o.photo ? '' : 'photo'}</span>
            <div style={{ flex: 1, minWidth: 0 }}>
              <div style={{ fontSize: '14.5px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{o.city} — {o.spot}</div>
              <div style={{ fontSize: '12px', color: '#8A847C', marginTop: 2 }}>{[o.surface, o.completion].filter(Boolean).join(' · ') || '—'}{o.archived ? ' · archivé' : ''}</div>
            </div>
            <span style={kindStyle(o.kind)}>{kindLabel(o.kind)}</span>
            {o.kind === 'avail' && !o.archived && (
              <label
                title="Proposé dans la liste « Emplacement souhaité » du formulaire de la page franchise"
                style={{ display: 'inline-flex', alignItems: 'center', gap: 7, flex: '0 0 auto', cursor: o.ready === false ? 'default' : 'pointer', opacity: o.ready === false ? 0.5 : 1, whiteSpace: 'nowrap' }}
              >
                <input type="checkbox" checked={!!o.onLanding} disabled={o.ready === false} onChange={() => toggleLanding(o)} style={{ width: 15, height: 15, accentColor: ACCENT, cursor: o.ready === false ? 'default' : 'pointer' }} />
                <span style={{ fontSize: '12px', fontWeight: 600, color: o.onLanding ? '#1A6629' : '#8A847C' }}>Sur le site</span>
              </label>
            )}
            <div className="crm-emp-actions" style={{ display: 'flex', gap: 6, flex: '0 0 auto' }}>
              <button onClick={() => openEdit(o)} style={btn()}>Éditer</button>
              <button onClick={() => toggleArchive(o)} style={btn()}>{o.archived ? 'Désarchiver' : 'Archiver'}</button>
              <button onClick={() => remove(o)} title="Supprimer" style={{ ...btn(), color: ACCENT }}>✕</button>
            </div>
          </div>
        ))}
      </div>

      {editing && (
        <div style={{ position: 'fixed', inset: 0, zIndex: 120, display: 'flex', alignItems: 'flex-start', justifyContent: 'center', overflowY: 'auto', padding: '40px 16px' }}>
          <div onClick={close} style={{ position: 'fixed', inset: 0, background: 'rgba(28,25,22,.42)', backdropFilter: 'blur(2px)' }} />
          <div style={{ position: 'relative', width: '100%', maxWidth: 560, background: '#FCFBF8', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, padding: 26, boxShadow: '0 30px 60px -20px rgba(28,25,22,.4)' }}>
            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 18 }}>
              <div style={{ fontSize: '19px', fontWeight: 600 }}>{editing.id ? 'Éditer l’emplacement' : 'Nouvel emplacement'}</div>
              <button onClick={close} aria-label="Fermer" style={{ ...btn(), fontSize: '16px' }}>✕</button>
            </div>

            <div style={{ display: 'flex', gap: 14, marginBottom: 16 }}>
              <div style={{ width: 96, height: 96, flex: '0 0 auto', borderRadius: 12, border: '1px solid rgba(35,34,32,.12)', background: previewUrl ? `center/cover no-repeat url("${previewUrl}")` : '#F1ECE4', display: 'flex', alignItems: 'center', justifyContent: 'center', color: '#B8B2A8', fontSize: '11px' }}>{previewUrl ? '' : 'aperçu'}</div>
              <div style={{ flex: 1, minWidth: 0, display: 'flex', flexDirection: 'column', justifyContent: 'center', gap: 8 }}>
                <label style={label}>Photo</label>
                <input ref={fileRef} type="file" accept="image/*" onChange={(e) => setPhotoFile(e.target.files?.[0] ?? null)} style={{ fontSize: '12.5px' }} />
                <span style={{ fontSize: '11px', color: '#B8B2A8' }}>JPG/PNG/WebP, 5 Mo max. Enregistrée à la sauvegarde.</span>
              </div>
            </div>

            <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 12 }}>
              <Field label="Ville"><input style={input} value={editing.city ?? ''} onChange={(e) => set({ city: e.target.value })} /></Field>
              <Field label="Emplacement / adresse"><input style={input} value={editing.spot ?? ''} onChange={(e) => set({ spot: e.target.value })} /></Field>
              <Field label="Type (affiché)">
                <select style={{ ...input, appearance: 'auto' }} value={editing.kind} onChange={(e) => set({ kind: e.target.value as OppKind })}>
                  {KINDS.map((k) => <option key={k.value} value={k.value}>{k.label}</option>)}
                </select>
              </Field>
              <Field label="Statut (texte libre)"><input style={input} value={editing.status ?? ''} onChange={(e) => set({ status: e.target.value })} placeholder="ex. Disponible" /></Field>
              <Field label="Surface"><input style={input} value={editing.surface ?? ''} onChange={(e) => set({ surface: e.target.value })} placeholder="ex. 95 m²" /></Field>
              <Field label="Échéance / fin travaux"><input style={input} value={editing.completion ?? ''} onChange={(e) => set({ completion: e.target.value })} placeholder="ex. T4 2026" /></Field>
              <Field label="CA prévu (an 2)"><input style={input} value={editing.revenue ?? ''} onChange={(e) => set({ revenue: e.target.value })} placeholder="ex. 640 k€" /></Field>
              <Field label="Investissement"><input style={input} value={editing.investment ?? ''} onChange={(e) => set({ investment: e.target.value })} placeholder="ex. 220 k€" /></Field>
              <Field label="Ordre d'affichage"><input type="number" style={input} value={editing.position ?? 0} onChange={(e) => set({ position: parseInt(e.target.value, 10) || 0 })} /></Field>
              <Field label="Latitude (carte du site)"><input type="number" step="any" style={input} value={editing.lat ?? ''} onChange={(e) => set({ lat: e.target.value === '' ? null : parseFloat(e.target.value) })} placeholder="ex. 50.5981" /></Field>
              <Field label="Longitude (carte du site)"><input type="number" step="any" style={input} value={editing.lng ?? ''} onChange={(e) => set({ lng: e.target.value === '' ? null : parseFloat(e.target.value) })} placeholder="ex. 4.3285" /></Field>
            </div>
            <p style={{ fontSize: '11.5px', color: '#B8B2A8', margin: '10px 0 0', lineHeight: 1.5 }}>Avec des coordonnées, l'emplacement apparaît en épingle sur la carte de la page franchise (openstreetmap.org — clic droit → « Afficher l'adresse » pour les trouver). Sans coordonnées, il n'y figure pas.</p>

            <div style={{ display: 'flex', gap: 10, marginTop: 22 }}>
              <button onClick={save} disabled={busy} style={{ flex: 1, background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: 13, fontSize: '14px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', opacity: busy ? 0.7 : 1, fontFamily: FONT }}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button>
              <button onClick={close} style={{ background: 'none', border: '1px solid rgba(35,34,32,.15)', color: '#5C5950', borderRadius: 999, padding: '13px 22px', fontSize: '14px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }}>Annuler</button>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}

function Field({ label: l, children }: { label: string; children: React.ReactNode }) {
  return <div><label style={label}>{l}</label>{children}</div>
}

function btn(): React.CSSProperties {
  return { background: '#fff', border: '1px solid rgba(35,34,32,.14)', color: '#5C5950', borderRadius: 8, padding: '6px 11px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }
}
