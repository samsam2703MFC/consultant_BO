import { useEffect, useRef, useState } from 'react'
import { listChat, sendChat, type ChatMsg } from './api'

/* Panneau « Chat avec le candidat » de la fiche (étape 1 du projet chatbox).
 * Le candidat écrit depuis la bulle de son espace ; tout arrive ici, et la
 * réponse du consultant repart dans la même bulle. Ouvrir le panneau acquitte
 * les messages du candidat (read_by_crm). Autonome : il charge son fil seul. */

const ACCENT = '#A02D3E'

export default function ChatPanel({ email, candName }: { email: string; candName: string }) {
  const [msgs, setMsgs] = useState<ChatMsg[] | null>(null)
  const [open, setOpen] = useState(false)
  const [text, setText] = useState('')
  const [busy, setBusy] = useState(false)
  const bodyRef = useRef<HTMLDivElement | null>(null)

  const scrollDown = () => requestAnimationFrame(() => { const el = bodyRef.current; if (el) el.scrollTop = el.scrollHeight })

  useEffect(() => {
    let alive = true
    setMsgs(null); setOpen(false)
    void listChat(email).then((m) => {
      if (!alive) return
      setMsgs(m)
      // Un fil qui vit s'ouvre tout seul ; un fil vide reste replié.
      if (m.length > 0) { setOpen(true); scrollDown() }
    })
    return () => { alive = false }
  }, [email])

  // Fil ouvert : on guette les réponses du candidat (poll léger).
  useEffect(() => {
    if (!open) return
    const t = window.setInterval(() => {
      void listChat(email).then((m) => setMsgs((old) => {
        if (!old || m.length === old.length) return old
        scrollDown()
        return m
      }))
    }, 25000)
    return () => window.clearInterval(t)
  }, [open, email])

  const send = async () => {
    const body = text.trim()
    if (!body || busy) return
    setBusy(true)
    const m = await sendChat(email, body)
    setBusy(false)
    if (m) { setMsgs(m); setText(''); scrollDown() }
  }

  const fmt = (dt: string) => { const m = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})/.exec(dt); return m ? `${m[3]}/${m[2]} à ${m[4]}h${m[5]}` : dt }
  const firstName = candName.split(' ')[0] || candName

  return (
    <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, marginBottom: 20, overflow: 'hidden' }}>
      <button onClick={() => { setOpen((v) => !v); if (!open) scrollDown() }}
        style={{ width: '100%', display: 'flex', alignItems: 'center', gap: 10, padding: '13px 18px', border: 'none', background: 'none', cursor: 'pointer', fontFamily: 'inherit', textAlign: 'left' }}>
        <span style={{ fontSize: '15px' }}>💬</span>
        <b style={{ fontSize: '13.5px', color: '#232220' }}>Chat avec le candidat</b>
        {/* Badge en colonne fixe, aligné quelle que soit la longueur du fil. */}
        <span style={{ width: 120, flex: '0 0 auto', marginLeft: 'auto', textAlign: 'right' }}>
          {msgs === null
            ? <span style={{ fontSize: '11px', color: '#B8B2A8' }}>chargement…</span>
            : <span style={{ fontSize: '11px', fontWeight: 600, background: msgs.length ? '#F9EEF0' : '#F1ECE4', color: msgs.length ? ACCENT : '#8A847C', borderRadius: 999, padding: '3px 10px' }}>{msgs.length ? `${msgs.length} message${msgs.length > 1 ? 's' : ''}` : 'aucun message'}</span>}
        </span>
        <span style={{ color: '#B8B2A8', width: 14, flex: '0 0 auto' }}>{open ? '▾' : '▸'}</span>
      </button>
      {open && (
        <div style={{ padding: '0 18px 16px' }}>
          <div ref={bodyRef} style={{ background: '#FCFBF8', border: '1px solid rgba(35,34,32,.08)', borderRadius: 12, padding: 13, maxHeight: 300, overflowY: 'auto' }}>
            {msgs !== null && msgs.length === 0 && (
              <div style={{ fontSize: '12px', color: '#B8B2A8', textAlign: 'center', padding: '10px 6px', lineHeight: 1.55 }}>
                Aucun échange pour l'instant. Votre message apparaîtra dans la bulle 💬 de l'espace candidat de {firstName}.
              </div>
            )}
            {(msgs ?? []).map((m) => {
              // L'accusé « ce n'est pas un robot » envoyé par le portail : grisé
              // et en italique, pour que le consultant le distingue au premier
              // coup d'œil de ses propres réponses.
              const auto = m.sender === 'consultant' && m.senderName === 'Réponse automatique'
              return (
                <div key={m.id}>
                  <div style={{
                    maxWidth: '86%', fontSize: '12.5px', lineHeight: 1.5, padding: '9px 12px', borderRadius: 12, marginBottom: 3, whiteSpace: 'pre-wrap', wordBreak: 'break-word',
                    ...(m.sender === 'candidat'
                      ? { background: ACCENT, color: '#fff', marginLeft: 'auto', borderBottomRightRadius: 4 }
                      : auto
                        ? { background: '#F7F4EF', border: '1px dashed rgba(35,34,32,.18)', color: '#8A847C', fontStyle: 'italic', borderBottomLeftRadius: 4 }
                        : { background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderBottomLeftRadius: 4 }),
                  }}>{m.body}</div>
                  <div style={{ fontSize: '10px', color: '#B8B2A8', margin: '0 4px 9px', textAlign: m.sender === 'candidat' ? 'right' : 'left' }}>
                    {auto ? 'Réponse automatique du portail' : m.senderName || (m.sender === 'candidat' ? firstName : 'Consultant')} · {fmt(m.createdAt)}
                  </div>
                </div>
              )
            })}
          </div>
          <div style={{ display: 'flex', gap: 9, marginTop: 11 }}>
            <input value={text} onChange={(e) => setText(e.target.value)}
              onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); void send() } }}
              placeholder={`Écrire à ${firstName}…`}
              style={{ flex: 1, border: '1px solid rgba(35,34,32,.14)', borderRadius: 999, padding: '9px 15px', fontSize: '12.5px', fontFamily: 'inherit', background: '#F9F8F5', outline: 'none', minWidth: 0 }} />
            <button onClick={() => void send()} disabled={busy || !text.trim()}
              style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 999, padding: '9px 18px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', opacity: busy || !text.trim() ? 0.5 : 1, flex: '0 0 auto' }}>
              Envoyer
            </button>
          </div>
          <div style={{ fontSize: '11px', color: '#8A847C', marginTop: 9, lineHeight: 1.5 }}>
            Le candidat reçoit vos messages dans la bulle 💬 de son espace, et ses réponses arrivent ici.
          </div>
        </div>
      )}
    </div>
  )
}
