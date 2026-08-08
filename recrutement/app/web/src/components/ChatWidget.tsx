import { useCallback, useEffect, useRef, useState } from 'react'
import { api, type ChatMessage } from '../lib/api'

/* Chatbox de l'espace candidat (étape 1 du projet) : bulle flottante en bas à
 * droite + panneau de fil avec le consultant. Les candidats décrochent de
 * moins en moins au téléphone — ici ils répondent quand ça les arrange et
 * tout arrive dans la fiche candidat du CRM (panneau « Chat avec le
 * candidat »). La bulle porte un badge doré quand un message attend. */

const RUBY = '#8D1D2C'

export default function ChatWidget({ interlocutor }: { interlocutor: string }) {
  // Deeplink de l'e-mail « Mr Pierre vous a envoyé un message » :
  // #chat=1(&u=&k= consommés par la connexion automatique) ouvre la bulle
  // directement. Le marqueur est retiré de l'URL une fois le panneau ouvert.
  const [open, setOpen] = useState(() => /[#&]chat\b/.test(window.location.hash))
  useEffect(() => {
    if (!/[#&]chat\b/.test(window.location.hash)) return
    const rest = window.location.hash.slice(1).split('&').filter((p) => !/^chat\b/.test(p)).join('&')
    window.history.replaceState(null, '', window.location.pathname + window.location.search + (rest ? '#' + rest : ''))
  }, [])
  const [msgs, setMsgs] = useState<ChatMessage[]>([])
  const [unread, setUnread] = useState(0)
  const [text, setText] = useState('')
  const [busy, setBusy] = useState(false)
  const bodyRef = useRef<HTMLDivElement | null>(null)
  const openRef = useRef(false)
  openRef.current = open

  const scrollDown = () => {
    requestAnimationFrame(() => { const el = bodyRef.current; if (el) el.scrollTop = el.scrollHeight })
  }

  const loadThread = useCallback(async () => {
    try {
      const r = await api.chatList()
      setMsgs(r.messages)
      setUnread(0)   // ouvrir le fil acquitte côté serveur
      scrollDown()
    } catch { /* silencieux : la bulle réessaie au prochain tour */ }
  }, [])

  // Sonde légère : badge quand le panneau est fermé, rafraîchissement du fil
  // quand il est ouvert. Un seul minuteur pour les deux.
  useEffect(() => {
    let alive = true
    const tick = async () => {
      if (!alive) return
      try {
        if (openRef.current) {
          const r = await api.chatList()
          if (alive) { setMsgs((old) => (r.messages.length !== old.length ? (scrollDown(), r.messages) : old)) }
        } else {
          const r = await api.chatUnread()
          if (alive) setUnread(r.unread)
        }
      } catch { /* réessaie au prochain tour */ }
    }
    void tick()
    const t = window.setInterval(tick, 25000)
    return () => { alive = false; window.clearInterval(t) }
  }, [])

  const send = async () => {
    const body = text.trim()
    if (!body || busy) return
    setBusy(true)
    try {
      const r = await api.chatSend(body)
      setMsgs(r.messages)
      setText('')
      scrollDown()
    } catch { /* le texte reste dans le champ, le candidat peut réessayer */ }
    setBusy(false)
  }

  // ── Disponibilités (agent) : chips jours / moments tant qu'une demande
  //    du consultant attend une réponse. ──
  const [dJours, setDJours] = useState<string[]>([])
  const [dMoments, setDMoments] = useState<string[]>([])
  const lastOf = (kind: string) => { let k = -1; msgs.forEach((m, i) => { if (m.kind === kind) k = i }); return k }
  const dispoPending = lastOf('dispo_request') > lastOf('dispo_reply')
  const toggle = (list: string[], set: (v: string[]) => void, v: string) =>
    set(list.includes(v) ? list.filter((x) => x !== v) : [...list, v])
  const sendDispo = async () => {
    if (busy || (!dJours.length && !dMoments.length)) return
    const body = [dJours.join(', '), dMoments.join(' · ')].filter(Boolean).join(' — ')
    setBusy(true)
    try {
      const r = await api.chatSend(body, 'dispo_reply')
      setMsgs(r.messages)
      setDJours([]); setDMoments([])
      scrollDown()
    } catch { /* réessaie au prochain clic */ }
    setBusy(false)
  }

  const openPanel = () => { setOpen(true); void loadThread() }

  const fmtDay = (dt: string) => {
    const m = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})/.exec(dt)
    return m ? `${m[3]}/${m[2]} · ${m[4]}:${m[5]}` : dt
  }

  return (
    <>
      {/* La bulle : toujours visible, badge doré quand un message attend. */}
      {!open && (
        <button onClick={openPanel} aria-label="Ouvrir la messagerie"
          style={{ position: 'fixed', right: 26, bottom: 26, zIndex: 400, width: 62, height: 62, borderRadius: '50%', border: 'none', background: RUBY, color: '#fff', fontSize: 24, cursor: 'pointer', boxShadow: '0 10px 28px rgba(141,29,44,.4)' }}>
          💬
          {unread > 0 && (
            <span style={{ position: 'absolute', top: -4, right: -4, background: '#C9973B', color: '#fff', fontSize: 11, fontWeight: 700, minWidth: 22, height: 22, borderRadius: 999, display: 'flex', alignItems: 'center', justifyContent: 'center', border: '2.5px solid #FCFBF8', padding: '0 4px', boxSizing: 'border-box' }}>{unread}</span>
          )}
        </button>
      )}

      {open && (
        <div style={{ position: 'fixed', right: 26, bottom: 26, zIndex: 400, width: 'min(392px, calc(100vw - 32px))', background: '#fff', borderRadius: 20, boxShadow: '0 18px 60px rgba(35,34,32,.25)', overflow: 'hidden', border: '1px solid rgba(35,34,32,.08)', display: 'flex', flexDirection: 'column', maxHeight: 'min(560px, calc(100vh - 60px))', fontFamily: "'Gotham',-apple-system,sans-serif" }}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '14px 18px', background: RUBY, color: '#fff', flex: '0 0 auto' }}>
            <span style={{ width: 38, height: 38, borderRadius: '50%', background: '#fff', color: RUBY, display: 'flex', alignItems: 'center', justifyContent: 'center', fontWeight: 700, fontSize: 15, position: 'relative', flex: '0 0 auto' }}>
              L
              <i style={{ position: 'absolute', right: -1, bottom: -1, width: 11, height: 11, borderRadius: '50%', background: '#3BA55D', border: `2px solid ${RUBY}` }} />
            </span>
            <span style={{ minWidth: 0 }}>
              <b style={{ fontSize: 14, display: 'block' }}>Messages · L'Atelier By</b>
              <span style={{ fontSize: 11, opacity: 0.82 }}>{interlocutor ? `avec ${interlocutor}, votre consultant` : 'avec votre consultant'}</span>
            </span>
            <button onClick={() => setOpen(false)} aria-label="Réduire" style={{ marginLeft: 'auto', border: 'none', background: 'none', color: '#fff', opacity: 0.8, fontSize: 18, cursor: 'pointer', lineHeight: 1, padding: 4 }}>—</button>
          </div>

          <div ref={bodyRef} style={{ padding: '16px 14px 8px', background: '#FCFBF8', overflowY: 'auto', flex: '1 1 auto' }}>
            {msgs.length === 0 && (
              <div style={{ fontSize: 12.5, color: '#8A847C', lineHeight: 1.6, textAlign: 'center', padding: '18px 10px' }}>
                Posez votre question ou laissez un message ici — plus besoin de guetter un appel.<br />
                {interlocutor ? `${interlocutor} vous répond directement dans ce fil.` : 'Votre consultant vous répond directement dans ce fil.'}
              </div>
            )}
            {msgs.map((m) => {
              // L'accusé automatique se distingue d'un vrai message du
              // consultant : bulle beige, italique, étiquetée comme telle.
              const auto = m.sender === 'consultant' && m.senderName === 'Réponse automatique'
              return (
                <div key={m.id}>
                  <div style={{
                    maxWidth: '82%', fontSize: auto ? 12.5 : 13, lineHeight: 1.5, padding: '10px 13px', borderRadius: 15, marginBottom: 3, whiteSpace: 'pre-wrap', wordBreak: 'break-word',
                    ...(m.sender === 'candidat'
                      ? { background: RUBY, color: '#fff', marginLeft: 'auto', borderBottomRightRadius: 5 }
                      : auto
                        ? { background: '#F7F4EF', border: '1px dashed rgba(35,34,32,.18)', color: '#5C5950', fontStyle: 'italic', borderBottomLeftRadius: 5 }
                        : { background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderBottomLeftRadius: 5 }),
                  }}>{m.body}</div>
                  <div style={{ fontSize: 10, color: '#B8B2A8', margin: '0 4px 9px', textAlign: m.sender === 'candidat' ? 'right' : 'left' }}>
                    {m.sender === 'candidat' ? 'Vous' : auto ? 'Réponse automatique' : m.senderName || 'Votre consultant'} · {fmtDay(m.createdAt)}
                  </div>
                </div>
              )
            })}
            {/* Le sélecteur de disponibilités, tant que la demande attend. */}
            {dispoPending && (
              <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, padding: '12px 13px', marginBottom: 10 }}>
                {([
                  ['Vos jours', ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam'], dJours, setDJours],
                  ['Vos moments', ['Matin (9h–12h)', 'Midi (12h–14h)', 'Après-midi', 'Après 17h'], dMoments, setDMoments],
                ] as const).map(([lbl, opts, sel, set]) => (
                  <div key={lbl}>
                    <div style={{ fontSize: 10.5, letterSpacing: '.12em', color: '#B8B2A8', fontWeight: 500, textTransform: 'uppercase', margin: '2px 2px 7px' }}>{lbl}</div>
                    <div style={{ display: 'flex', flexWrap: 'wrap', gap: 7, marginBottom: 10 }}>
                      {opts.map((o) => {
                        const on = sel.includes(o)
                        return (
                          <button key={o} onClick={() => toggle(sel as string[], set as (v: string[]) => void, o)}
                            style={{ border: `1.5px solid ${on ? RUBY : 'rgba(35,34,32,.18)'}`, background: on ? RUBY : '#fff', color: on ? '#fff' : '#5C5950', fontSize: 12, fontWeight: 500, padding: '6px 12px', borderRadius: 999, cursor: 'pointer', fontFamily: 'inherit' }}>
                            {o}
                          </button>
                        )
                      })}
                    </div>
                  </div>
                ))}
                <button onClick={() => void sendDispo()} disabled={busy || (!dJours.length && !dMoments.length)}
                  style={{ width: '100%', border: 'none', background: RUBY, color: '#fff', fontSize: 13, fontWeight: 500, borderRadius: 999, padding: 11, cursor: 'pointer', fontFamily: 'inherit', opacity: busy || (!dJours.length && !dMoments.length) ? 0.5 : 1 }}>
                  Valider mes disponibilités
                </button>
                <div style={{ fontSize: 10.5, color: '#B8B2A8', textAlign: 'center', marginTop: 7 }}>Ou précisez librement dans le champ ci-dessous.</div>
              </div>
            )}
          </div>

          <div style={{ display: 'flex', gap: 10, padding: '11px 13px', borderTop: '1px solid rgba(35,34,32,.08)', background: '#fff', alignItems: 'center', flex: '0 0 auto' }}>
            <input value={text} onChange={(e) => setText(e.target.value)}
              onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); void send() } }}
              placeholder="Écrivez votre message…"
              style={{ flex: 1, border: '1px solid rgba(35,34,32,.14)', borderRadius: 999, padding: '10px 16px', fontSize: 13, fontFamily: 'inherit', background: '#FCFBF8', outline: 'none', minWidth: 0 }} />
            <button onClick={() => void send()} disabled={busy || !text.trim()} aria-label="Envoyer"
              style={{ width: 38, height: 38, borderRadius: '50%', border: 'none', background: RUBY, color: '#fff', fontSize: 15, cursor: 'pointer', opacity: busy || !text.trim() ? 0.5 : 1, flex: '0 0 auto' }}>➤</button>
          </div>
          <div style={{ textAlign: 'center', fontSize: 10, color: '#B8B2A8', padding: '0 16px 10px', background: '#fff', flex: '0 0 auto' }}>
            Vos messages arrivent directement dans votre dossier — inutile de rappeler l'agence.
          </div>
        </div>
      )}
    </>
  )
}
