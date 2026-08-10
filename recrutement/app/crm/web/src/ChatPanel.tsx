import { useEffect, useRef, useState } from 'react'
import { listChat, sendChat, sendChatAction, getChatQuestions, saveChatQuestions, type ChatMsg } from './api'

/* Panneau « Chat avec le candidat » de la fiche (étape 1 du projet chatbox).
 * Le candidat écrit depuis la bulle de son espace ; tout arrive ici, et la
 * réponse du consultant repart dans la même bulle. Ouvrir le panneau acquitte
 * les messages du candidat (read_by_crm). Autonome : il charge son fil seul. */

const ACCENT = '#A02D3E'

/* Bloc de réglage des questions de l'agent, posé dans le panneau de l'étape
 * (à côté des relances) : une question par ligne, envoyées dans la chatbox
 * par « Mr Pierre » via l'action « Questions de l'étape » de la fiche. */
export function ChatQuestionsConfig({ stageIdx, stageName }: { stageIdx: number; stageName: string }) {
  const [text, setText] = useState<string | null>(null)
  const [saved, setSaved] = useState('')
  useEffect(() => {
    let alive = true
    setText(null); setSaved('')
    void getChatQuestions(stageIdx).then((qs) => { if (alive) setText(qs.join('\n')) })
    return () => { alive = false }
  }, [stageIdx])
  if (text === null) return null
  const save = async () => {
    const qs = text.split('\n').map((q) => q.trim()).filter(Boolean)
    const ok = await saveChatQuestions(stageIdx, qs)
    setSaved(ok ? `✓ ${qs.length ? qs.length + ' question' + (qs.length > 1 ? 's' : '') : 'Aucune question'} pour cette étape` : 'Échec de l’enregistrement — vérifiez la connexion.')
  }
  return (
    <section style={{ marginBottom: 28, borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 24 }}>
      <div style={{ fontSize: '14px', fontWeight: 600, marginBottom: 6 }}>💬 Questions de la chatbox</div>
      <div style={{ fontSize: '12px', color: '#8A847C', lineHeight: 1.55, marginBottom: 10, maxWidth: '80ch' }}>
        Une question par ligne. Depuis la fiche d'un candidat à l'étape « {stageName} », l'action <b>« ❓ Questions de l'étape en cours »</b> les envoie dans sa bulle 💬, numérotées et signées de l'agent « Mr Pierre ».
      </div>
      <textarea value={text} onChange={(e) => { setText(e.target.value); setSaved('') }} rows={4}
        placeholder={'Avez-vous déjà géré une équipe dans votre parcours ?\nVotre apport personnel se situe plutôt : < 40 k€, 40–80 k€, > 80 k€ ?'}
        style={{ width: '100%', boxSizing: 'border-box', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, fontSize: '13px', fontFamily: 'inherit', padding: '10px 12px', lineHeight: 1.6, outline: 'none', resize: 'vertical' }} />
      <div style={{ display: 'flex', alignItems: 'center', gap: 12, marginTop: 9 }}>
        <button onClick={() => void save()}
          style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 999, padding: '8px 18px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
          Enregistrer les questions
        </button>
        {saved && <span style={{ fontSize: '12px', color: saved.startsWith('✓') ? '#1A6629' : '#9B2C2C' }}>{saved}</span>}
      </div>
    </section>
  )
}

export default function ChatPanel({ email, candName, stageIdx, stageName }: { email: string; candName: string; stageIdx: number; stageName: string }) {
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
      // Le fil reste REPLIÉ à l'ouverture de la fiche, quel qu'en soit le
      // contenu (demande client) : déplié, il repoussait la progression du
      // parcours et les documents sous la ligne de flottaison. Le nombre de
      // messages est annoncé sur l'en-tête — on déplie si on veut le lire.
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
    const m = await sendChat(email, body, notify)
    setBusy(false)
    if (m) { setMsgs(m); setText(''); scrollDown() }
  }

  // Actions de l'agent Mr Pierre : demande de disponibilités / questions d'étape.
  const [flash, setFlash] = useState('')
  // Case « prévenir par e-mail » : e-mail ultra-minimal « Mr Pierre vous a
  // envoyé un message » + bouton connecté vers le chat (1er non-lu seulement).
  const [notify, setNotify] = useState(true)
  const action = async (a: { kind: 'dispo_request' } | { kind: 'stage_questions'; stageIdx: number; stageLabel?: string }) => {
    if (busy) return
    setBusy(true); setFlash('')
    const m = await sendChatAction(email, a, notify)
    setBusy(false)
    if (m) { setMsgs(m); scrollDown() }
    else setFlash(a.kind === 'stage_questions'
      ? `Aucune question configurée pour « ${stageName} » — réglez-les dans le panneau de l'étape (Paramètres → Étapes).`
      : "Échec de l'envoi — vérifiez la connexion.")
  }

  const fmt = (dt: string) => { const m = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})/.exec(dt); return m ? `${m[3]}/${m[2]} à ${m[4]}h${m[5]}` : dt }
  const firstName = candName.split(' ')[0] || candName
  // Bandeau « À joindre » : la dernière réponse de disponibilités du candidat.
  const lastDispo = [...(msgs ?? [])].reverse().find((m) => m.kind === 'dispo_reply') ?? null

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
          {/* « À joindre » : les créneaux donnés par le candidat via les chips. */}
          {lastDispo && (
            <div style={{ display: 'flex', gap: 10, alignItems: 'center', background: '#FBF6EC', border: '1px solid #EAD9B8', borderRadius: 12, padding: '11px 14px', marginBottom: 11 }}>
              <span style={{ fontSize: '16px', flex: '0 0 auto' }}>☎️</span>
              <span style={{ fontSize: '12.5px', lineHeight: 1.5, minWidth: 0 }}>
                <b style={{ color: '#8A6A25' }}>À joindre :</b> {lastDispo.body}
                <span style={{ display: 'block', color: '#B8B2A8', fontSize: '11px' }}>donné via la chatbox le {fmt(lastDispo.createdAt)}</span>
              </span>
            </div>
          )}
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
          {/* Actions de l'agent : elles écrivent dans le fil au nom de « Mr Pierre ». */}
          <div style={{ display: 'flex', flexWrap: 'wrap', gap: 7, marginTop: 11 }}>
            <button onClick={() => void action({ kind: 'dispo_request' })} disabled={busy}
              style={{ border: '1px dashed rgba(35,34,32,.22)', background: 'none', color: '#5C5950', fontSize: '11.5px', padding: '6px 12px', borderRadius: 999, cursor: 'pointer', fontFamily: 'inherit' }}>
              📆 Demander ses disponibilités
            </button>
            <button onClick={() => void action({ kind: 'stage_questions', stageIdx, stageLabel: stageName })} disabled={busy}
              style={{ border: '1px dashed rgba(35,34,32,.22)', background: 'none', color: '#5C5950', fontSize: '11.5px', padding: '6px 12px', borderRadius: 999, cursor: 'pointer', fontFamily: 'inherit' }}>
              ❓ Questions de l'étape en cours
            </button>
          </div>
          <label style={{ display: 'flex', alignItems: 'center', gap: 7, marginTop: 10, fontSize: '11.5px', color: '#5C5950', cursor: 'pointer' }}>
            <input type="checkbox" checked={notify} onChange={(e) => setNotify(e.target.checked)} />
            📧 Prévenir par e-mail — « Mr Pierre vous a envoyé un message » + bouton connecté vers le chat (un seul e-mail par salve)
          </label>
          {flash && <div style={{ fontSize: '11.5px', color: '#9B2C2C', marginTop: 8, lineHeight: 1.5 }}>{flash}</div>}
          <div style={{ fontSize: '11px', color: '#8A847C', marginTop: 9, lineHeight: 1.5 }}>
            Le candidat reçoit vos messages dans la bulle 💬 de son espace, et ses réponses arrivent ici. Les actions ci-dessus sont envoyées par l'agent « Mr Pierre ».
          </div>
        </div>
      )}
    </div>
  )
}
