import { useEffect, useState } from 'react'
import { listPortalVideos, savePortalVideo, deletePortalVideo, type PortalVideo } from './api'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"
const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5852', fontWeight: 500, marginBottom: 6 }
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#1C1A17', background: '#FBF9F5', border: '1px solid rgba(34,34,34,.12)', borderRadius: 10, padding: '10px 12px' }
const btn: React.CSSProperties = { background: '#EDE7DE', border: '1px solid transparent', color: '#1C1A17', borderRadius: 8, padding: '7px 13px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }
const primary: React.CSSProperties = { background: ACCENT, color: '#fff', border: 'none', borderRadius: 8, padding: '9px 18px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }

/**
 * Vidéothèque de l'espace candidat (crm_cd_videos), pilotée depuis le CRM :
 * titre, lien (YouTube, Vimeo ou fichier), durée affichée, réservation au
 * Niveau 2, ordre. Sans lien, la vidéo reste une carte que le candidat marque
 * comme vue.
 */
export default function VideothequeBlock() {
  const [videos, setVideos] = useState<PortalVideo[]>([])
  const [loading, setLoading] = useState(true)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)

  const reload = async () => { setVideos(await listPortalVideos()); setLoading(false) }
  useEffect(() => { void reload() }, [])

  const create = async () => {
    const v = await savePortalVideo(null, { title: 'Nouvelle vidéo', duration: '2:00' })
    if (!v) { setMsg({ ok: false, text: 'Création impossible.' }); return }
    setMsg(null); await reload()
  }
  const patch = async (id: number, data: Partial<PortalVideo> & { move?: 'up' | 'down' }) => {
    const v = await savePortalVideo(id, data)
    if (!v) { setMsg({ ok: false, text: "Échec de l'enregistrement." }); return }
    setMsg(null); await reload()
  }
  const remove = async (v: PortalVideo) => {
    if (!confirm(`Supprimer la vidéo « ${v.title} » ? La progression des candidats sur cette vidéo sera perdue.`)) return
    if (!(await deletePortalVideo(v.id))) { setMsg({ ok: false, text: 'Suppression impossible.' }); return }
    setMsg({ ok: true, text: 'Vidéo supprimée.' }); await reload()
  }

  return (
    <div style={{ background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: '20px 22px' }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 14, flexWrap: 'wrap' }}>
        <span style={{ fontSize: 20 }}>🎬</span>
        <div style={{ flex: 1, minWidth: 220 }}>
          <div style={{ fontSize: '15.5px', fontWeight: 600, color: '#1C1A17' }}>Vidéothèque de l'espace candidat</div>
        </div>
        <button style={primary} onClick={create}>+ Ajouter une vidéo</button>
      </div>

      {msg && <div style={{ marginTop: 14, fontSize: '12.5px', fontWeight: 600, color: msg.ok ? '#1A6629' : ACCENT }}>{msg.text}</div>}

      <div style={{ display: 'flex', flexDirection: 'column', gap: 10, marginTop: 18 }}>
        {loading && <div style={{ fontSize: '13px', color: '#7A736A' }}>Chargement…</div>}
        {!loading && videos.length === 0 && (
          <div style={{ fontSize: '13px', color: '#7A736A', background: '#FBF9F5', border: '1px dashed rgba(34,34,34,.16)', borderRadius: 12, padding: '18px 16px', lineHeight: 1.55 }}>
            Aucune vidéo.
          </div>
        )}
        {videos.map((v, i) => (
          <VideoRow key={v.id} video={v} first={i === 0} last={i === videos.length - 1}
            onPatch={(data) => patch(v.id, data)} onDelete={() => remove(v)} />
        ))}
      </div>
    </div>
  )
}

function VideoRow({ video, first, last, onPatch, onDelete }: {
  video: PortalVideo; first: boolean; last: boolean
  onPatch: (data: Partial<PortalVideo> & { move?: 'up' | 'down' }) => void
  onDelete: () => void
}) {
  // Champs libres enregistrés à la sortie (pas à chaque frappe).
  return (
    <div style={{ border: '1px solid rgba(34,34,34,.12)', borderRadius: 12, padding: '13px 15px' }}>
      <div style={{ display: 'grid', gridTemplateColumns: '1.4fr 90px 2fr auto', gap: 10, alignItems: 'end' }} className="crm-contacts-grid">
        <div>
          <label style={label}>Titre</label>
          <input key={'t' + video.id + video.title} style={input} defaultValue={video.title}
            onBlur={(e) => { const t = e.target.value.trim(); if (t !== '' && t !== video.title) onPatch({ title: t }) }} />
        </div>
        <div>
          <label style={label}>Durée</label>
          <input key={'d' + video.id + video.duration} style={input} defaultValue={video.duration} placeholder="2:45"
            onBlur={(e) => { const d = e.target.value.trim(); if (d !== video.duration) onPatch({ duration: d }) }} />
        </div>
        <div>
          <label style={label}>Lien de la vidéo <span style={{ color: '#B8B2A8', fontWeight: 400 }}>(YouTube, Vimeo, .mp4 — facultatif)</span></label>
          <input key={'u' + video.id + video.url} style={input} defaultValue={video.url} placeholder="https://youtu.be/…"
            onBlur={(e) => { const u = e.target.value.trim(); if (u !== video.url) onPatch({ url: u }) }} />
        </div>
        <div style={{ display: 'flex', gap: 6, paddingBottom: 2 }}>
          <button style={btn} title="Monter" disabled={first} onClick={() => onPatch({ move: 'up' })}>↑</button>
          <button style={btn} title="Descendre" disabled={last} onClick={() => onPatch({ move: 'down' })}>↓</button>
          <button style={{ ...btn, color: ACCENT }} title="Supprimer" onClick={onDelete}>✕</button>
        </div>
      </div>
      <label title="Verrouillée tant que le candidat n'est pas au Niveau 2" style={{ display: 'inline-flex', alignItems: 'center', gap: 8, marginTop: 10, fontSize: '12.5px', color: '#5C5852', cursor: 'pointer' }}>
        <input type="checkbox" checked={video.requiresN2} onChange={(e) => onPatch({ requiresN2: e.target.checked })} style={{ width: 15, height: 15, accentColor: ACCENT }} />
        Réservée au Niveau 2
      </label>
    </div>
  )
}
