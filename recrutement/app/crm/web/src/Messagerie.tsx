import { useEffect, useMemo, useState } from 'react'
import {
  listMessages, sendMessage, resendMessage, hideMessage, getSettings, saveSettings, testEmail, fetchInbox, setMessageTags,
  type Message, type MsgChannel, type MsgDirection, type AiSettings,
} from './api'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

export type ProspectLite = { name: string; zone: string }

const STATUS: Record<string, { label: string; bg: string; fg: string }> = {
  brouillon: { label: 'Brouillon', bg: '#F1ECE4', fg: '#5C5950' },
  envoye: { label: 'Envoyé', bg: '#E7F2EA', fg: '#1A6629' },
  echec: { label: 'Échec', bg: '#F7E6E6', fg: '#9B2C2C' },
  recu: { label: 'Reçu', bg: '#EFEDF6', fg: '#4B3F7A' },
}
const statusStyle = (s: string): React.CSSProperties => {
  const o = STATUS[s]
  return { display: 'inline-flex', borderRadius: 999, padding: '2px 9px', fontSize: '10.5px', fontWeight: 600, background: o?.bg ?? '#EFEAE1', color: o?.fg ?? '#5C5950', whiteSpace: 'nowrap' }
}

const eyebrow: React.CSSProperties = { fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: 0 }
const h1: React.CSSProperties = { fontSize: '30px', fontWeight: 400, letterSpacing: '-.02em', margin: '4px 0 0' }
const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 6 }
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#232220', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '10px 12px' }
const btn = (): React.CSSProperties => ({ background: '#fff', border: '1px solid rgba(35,34,32,.14)', color: '#5C5950', borderRadius: 8, padding: '7px 13px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT })
const primary: React.CSSProperties = { background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '10px 18px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }

const fmtWhen = (s: string) => new Date(s.replace(' ', 'T')).toLocaleString('fr-BE', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })

export default function Messagerie({ candidates, user }: { candidates: ProspectLite[]; user: string }) {
  const [messages, setMessages] = useState<Message[]>([])
  const [hiddenMsgs, setHiddenMsgs] = useState<Message[]>([])
  const [smtpConfigured, setSmtpConfigured] = useState(false)
  const [imapConfigured, setImapConfigured] = useState(false)
  const [loading, setLoading] = useState(true)
  const [fetching, setFetching] = useState(false)
  const [selected, setSelected] = useState<string>('') // '' = tous · '—' · '@etapes/@recus/@envoyes' · '#tag' · nom de prospect
  const [search, setSearch] = useState('')
  const [showSettings, setShowSettings] = useState(false)
  const [settings, setSettings] = useState<AiSettings | null>(null)

  const reload = async () => {
    setLoading(true)
    const { messages, smtpConfigured, imapConfigured } = await listMessages()
    setMessages(messages)
    setSmtpConfigured(smtpConfigured)
    setImapConfigured(imapConfigured)
    setLoading(false)
  }
  const loadHidden = async () => { const { messages } = await listMessages({ hidden: true }); setHiddenMsgs(messages) }
  // Masquer / réafficher : met à jour le serveur puis rafraîchit les deux listes.
  const setHidden = async (id: number, hidden: boolean) => {
    if (!(await hideMessage(id, hidden))) return
    await reload()
    if (selected === '@masques') await loadHidden()
  }
  useEffect(() => { if (selected === '@masques') void loadHidden() }, [selected])
  const relever = async () => {
    setFetching(true)
    const r = await fetchInbox()
    setFetching(false)
    if (r.ok) { await reload(); alert(r.added ? `${r.added} nouvel(s) e-mail(s) reçu(s).` : 'Aucun nouvel e-mail.') }
    else alert('Relève impossible : ' + (r.error || 'erreur'))
  }
  useEffect(() => { void reload() }, [])
  // Relève IMAP automatique toutes les 3 min tant que la réception est active.
  useEffect(() => {
    if (!imapConfigured) return
    const iv = setInterval(async () => {
      const r = await fetchInbox()
      if (r.ok && r.added) void reload()
    }, 180000)
    return () => clearInterval(iv)
  }, [imapConfigured])

  // Prospects that have at least one message, plus all known candidates.
  const prospects = useMemo(() => {
    const counts = new Map<string, number>()
    for (const m of messages) {
      const k = m.prospect ?? '—'
      counts.set(k, (counts.get(k) ?? 0) + 1)
    }
    const names = new Set<string>([...candidates.map((c) => c.name), ...[...counts.keys()].filter((k) => k !== '—')])
    const list = [...names].map((name) => ({ name, count: counts.get(name) ?? 0 }))
    list.sort((a, b) => b.count - a.count || a.name.localeCompare(b.name))
    const general = counts.get('—') ?? 0
    return { list, general }
  }, [messages, candidates])

  const filteredProspects = useMemo(() => {
    const q = search.trim().toLowerCase()
    return q ? prospects.list.filter((p) => p.name.toLowerCase().includes(q)) : prospects.list
  }, [prospects, search])

  // selected: '' = tous · '—' = sans prospect · '@etapes/@recus/@envoyes' = dossiers
  // · '#tag' = dossier étiquette · sinon = nom de prospect
  const thread = useMemo(() => {
    const s = selected
    if (s === '@masques') return hiddenMsgs
    if (s === '') return messages
    if (s === '—') return messages.filter((m) => !m.prospect)
    if (s === '@etapes') return messages.filter((m) => (m.tags ?? []).includes('Étape'))
    if (s === '@recus') return messages.filter((m) => m.direction === 'entrant')
    if (s === '@envoyes') return messages.filter((m) => m.direction === 'sortant' && m.channel === 'email')
    if (s.startsWith('#')) return messages.filter((m) => (m.tags ?? []).includes(s.slice(1)))
    return messages.filter((m) => m.prospect === s)
  }, [messages, hiddenMsgs, selected])

  // Étiquettes distinctes (hors « Étape » qui a son propre dossier).
  const allTags = useMemo(() => {
    const set = new Set<string>()
    messages.forEach((m) => (m.tags ?? []).forEach((t) => { if (t !== 'Étape') set.add(t) }))
    return [...set].sort((a, b) => a.localeCompare(b))
  }, [messages])
  const nEtapes = useMemo(() => messages.filter((m) => (m.tags ?? []).includes('Étape')).length, [messages])
  const nRecus = useMemo(() => messages.filter((m) => m.direction === 'entrant').length, [messages])
  const nEnvoyes = useMemo(() => messages.filter((m) => m.direction === 'sortant' && m.channel === 'email').length, [messages])

  const folderLabel = selected === '' ? 'Tous les échanges'
    : selected === '—' ? 'Sans prospect'
    : selected === '@etapes' ? '📩 Étapes'
    : selected === '@recus' ? '📥 Reçus'
    : selected === '@envoyes' ? '📤 Envoyés'
    : selected === '@masques' ? '🙈 Masqués'
    : selected.startsWith('#') ? '🏷 ' + selected.slice(1)
    : selected
  // Le compositeur ne pré-remplit le prospect que pour un vrai dossier prospect.
  const composerProspect = selected && !'—@#'.includes(selected[0]) ? selected : ''

  const openSettings = async () => { setSettings(await getSettings()); setShowSettings(true) }

  return (
    <div className="crm-messagerie crm-compact" style={{ animation: 'crmUp .3s ease' }}>
      <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 16, flexWrap: 'wrap', marginBottom: 20 }}>
        <div>
          <p style={eyebrow}>Communication</p>
          <h1 style={h1}>Messagerie</h1>
          <p style={{ fontSize: '14.5px', lineHeight: 1.6, color: '#8A847C', margin: '8px 0 0', maxWidth: '58ch' }}>
            L'historique des échanges avec chaque prospect. {smtpConfigured
              ? 'Les e-mails sont envoyés directement depuis le CRM.'
              : 'Connectez votre e-mail pour envoyer directement depuis le CRM.'}
          </p>
        </div>
        <div className="crm-msg-actions" style={{ display: 'flex', gap: 9, alignItems: 'center', flexWrap: 'wrap' }}>
          <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: '11.5px', fontWeight: 600, color: smtpConfigured ? '#1A6629' : '#B8B2A8' }}>
            <span style={{ width: 8, height: 8, borderRadius: 999, background: smtpConfigured ? '#1A6629' : '#CFC8BC' }} />
            {smtpConfigured ? 'E-mail connecté' : 'E-mail non connecté'}
          </span>
          {imapConfigured && <button style={{ ...btn(), opacity: fetching ? 0.6 : 1 }} disabled={fetching} onClick={relever}>{fetching ? 'Relève…' : '⭳ Relever les e-mails'}</button>}
          <button style={btn()} onClick={openSettings}>⚙ E-mail</button>
        </div>
      </div>

      <div style={{ display: 'grid', gridTemplateColumns: 'minmax(200px, 264px) 1fr', gap: 18, alignItems: 'start' }} className="crm-msg-grid">
        {/* Dossiers · Étiquettes · Prospects */}
        <div className="crm-msg-side" style={{ background: '#fff', border: '1px solid rgba(35,34,32,.09)', borderRadius: 14, overflow: 'hidden' }}>
          <div className="crm-msg-side-scroll" style={{ maxHeight: 560, overflowY: 'auto' }}>
            <SideGroup title="Dossiers">
              <SideItem icon="🗂" name="Tous les échanges" active={selected === ''} count={messages.length} onClick={() => setSelected('')} bold />
              <SideItem icon="📩" name="Étapes" active={selected === '@etapes'} count={nEtapes} onClick={() => setSelected('@etapes')} />
              <SideItem icon="📥" name="Reçus" active={selected === '@recus'} count={nRecus} onClick={() => setSelected('@recus')} />
              <SideItem icon="📤" name="Envoyés" active={selected === '@envoyes'} count={nEnvoyes} onClick={() => setSelected('@envoyes')} />
              {prospects.general > 0 && <SideItem icon="•" name="Sans prospect" active={selected === '—'} count={prospects.general} onClick={() => setSelected('—')} />}
              <SideItem icon="🙈" name="Masqués" active={selected === '@masques'} count={hiddenMsgs.length} onClick={() => setSelected('@masques')} />
            </SideGroup>

            {allTags.length > 0 && (
              <SideGroup title="Étiquettes">
                {allTags.map((t) => (
                  <SideItem key={t} icon="🏷" name={t} active={selected === '#' + t} count={messages.filter((m) => (m.tags ?? []).includes(t)).length} onClick={() => setSelected('#' + t)} />
                ))}
              </SideGroup>
            )}

            <SideGroup title="Prospects">
              <div style={{ padding: '4px 10px 8px' }}>
                <input style={{ ...input, padding: '7px 10px', fontSize: '12.5px' }} placeholder="Rechercher un prospect…" value={search} onChange={(e) => setSearch(e.target.value)} />
              </div>
              {filteredProspects.map((p) => (
                <SideItem key={p.name} name={p.name} active={selected === p.name} count={p.count} onClick={() => setSelected(p.name)} />
              ))}
              {filteredProspects.length === 0 && <div style={{ padding: '8px 14px 12px', fontSize: '12.5px', color: '#B8B2A8' }}>Aucun prospect.</div>}
            </SideGroup>
          </div>
        </div>

        {/* Thread + composer */}
        <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
          <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.09)', borderRadius: 14, padding: 18, minHeight: 220 }}>
            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, marginBottom: 14, flexWrap: 'wrap' }}>
              <div style={{ fontSize: '14px', fontWeight: 600, color: '#232220' }}>{folderLabel}</div>
              {thread.length > 0 && <span style={{ fontSize: '11.5px', color: '#B8B2A8', fontWeight: 600 }}>{thread.length} message{thread.length > 1 ? 's' : ''}</span>}
            </div>
            {loading ? (
              <div style={{ fontSize: '13.5px', color: '#B8B2A8' }}>Chargement…</div>
            ) : thread.length === 0 ? (
              <div style={{ textAlign: 'center', color: '#8A847C', padding: '38px 10px' }}>
                <div style={{ fontSize: '14.5px', fontWeight: 500, color: '#5C5950' }}>Aucun message dans ce dossier</div>
                <div style={{ fontSize: '13px', marginTop: 6 }}>Choisissez un autre dossier ou écrivez le premier message ci-dessous.</div>
              </div>
            ) : (
              <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
                {thread.map((m) => <Bubble key={m.id} m={m} onResend={reload} onTag={(t) => setSelected('#' + t)} hiddenView={selected === '@masques'} onHide={(h) => setHidden(m.id, h)} />)}
              </div>
            )}
          </div>

          <Composer
            prospect={composerProspect}
            candidates={candidates}
            smtpConfigured={smtpConfigured}
            onSent={reload}
          />
        </div>
      </div>

      {showSettings && settings && (
        <SmtpSettingsModal
          settings={settings}
          onClose={() => setShowSettings(false)}
          onPersist={(s) => { setSettings(s); setSmtpConfigured(!!s.smtpConfigured) }}
        />
      )}
    </div>
  )
}

function SideGroup({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <div style={{ borderBottom: '1px solid rgba(35,34,32,.07)' }}>
      <div style={{ padding: '11px 14px 5px', fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 700 }}>{title}</div>
      {children}
    </div>
  )
}

function SideItem({ name, active, count, onClick, bold, icon }: { name: string; active: boolean; count: number; onClick: () => void; bold?: boolean; icon?: string }) {
  return (
    <button onClick={onClick} style={{
      width: '100%', textAlign: 'left', border: 'none', cursor: 'pointer',
      background: active ? '#F7EFE6' : 'transparent', padding: '8px 14px', fontFamily: FONT,
      display: 'flex', alignItems: 'center', gap: 9,
    }}>
      {icon && <span style={{ fontSize: '13px', flex: '0 0 auto', width: 16, textAlign: 'center', opacity: active ? 1 : 0.85 }}>{icon}</span>}
      <span style={{ flex: 1, fontSize: '13px', fontWeight: bold ? 600 : 500, color: active ? ACCENT : '#3A3833', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{name}</span>
      {count > 0 && <span style={{ fontSize: '11px', fontWeight: 600, color: active ? ACCENT : '#B8B2A8', flex: '0 0 auto' }}>{count}</span>}
    </button>
  )
}

function Bubble({ m, onResend, onHide, onTag, hiddenView }: { m: Message; onResend: () => void; onHide: (hidden: boolean) => void; onTag?: (t: string) => void; hiddenView?: boolean }) {
  const out = m.direction === 'sortant'
  const recu = m.direction === 'entrant'   // e-mail reçu → couleur distincte (bleu)
  const [busy, setBusy] = useState(false)
  const [open, setOpen] = useState(false)
  const [tags, setTags] = useState<string[]>(m.tags ?? [])
  const resend = async () => { setBusy(true); await resendMessage(m.id); setBusy(false); onResend() }
  const upd = async (next: string[]) => { const r = await setMessageTags(m.id, next); if (r) setTags(r) }
  const addTag = () => { const t = prompt('Étiquette (ex. « à relancer », « important ») :'); if (t && t.trim()) void upd([...tags, t.trim()]) }
  // Titre = objet si présent, sinon 1re ligne du corps.
  const title = m.subject?.trim() || m.body.split('\n').find((l) => l.trim())?.trim() || (m.channel === 'note' ? 'Note' : 'Message')
  const who = m.channel === 'note' ? '📝 Note interne' : out ? '↗ ' + (m.to || 'e-mail') : '↘ ' + (m.from || 'reçu')

  const headBorder = recu ? 'rgba(46,94,140,.20)' : 'rgba(35,34,32,.10)'
  return (
    <div>
      {/* Titre replié : reçus alignés à gauche, envoyés à droite (chat). */}
      <div style={{ display: 'flex', justifyContent: recu ? 'flex-start' : 'flex-end' }}>
        <button onClick={() => setOpen((v) => !v)} className="crm-bubblehead" style={{
          textAlign: 'left', cursor: 'pointer', fontFamily: FONT,
          background: recu ? '#EDF3FA' : out ? '#FBF7F1' : '#F6F3EE',
          border: '1px solid ' + headBorder,
          borderLeft: recu ? '3px solid #4E7FA8' : '1px solid ' + headBorder,
          borderRight: (out && m.channel === 'email') ? '3px solid #C9A24B' : '1px solid ' + headBorder,
          borderRadius: 12, padding: '10px 13px', display: 'flex', alignItems: 'flex-start', gap: 10,
        }}>
          <span style={{ fontSize: '13px', color: '#8A847C', flex: '0 0 auto', marginTop: 2, transform: open ? 'rotate(90deg)' : 'none', transition: 'transform .15s' }}>▸</span>
          <span style={{ flex: 1, minWidth: 0 }}>
            <span style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap', marginBottom: 3 }}>
              <span style={{ fontSize: '10.5px', fontWeight: 600, color: recu ? '#2E5E8C' : '#8A847C' }}>{who}</span>
              <span style={statusStyle(m.status)}>{STATUS[m.status]?.label ?? m.status}</span>
              <span style={{ fontSize: '10.5px', color: '#B8B2A8' }}>{fmtWhen(m.createdAt)}</span>
              {tags.map((t) => <span key={t} style={{ fontSize: '10px', fontWeight: 600, background: '#EAE3F2', color: '#4B3F7A', borderRadius: 999, padding: '1px 7px' }}>{t}</span>)}
            </span>
            <span style={{ display: 'block', fontSize: '13.5px', fontWeight: 600, color: '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: open ? 'normal' : 'nowrap' }}>{title}</span>
          </span>
        </button>
      </div>

      {open && (
        <div className="crm-bub-body" style={{ marginTop: 6, background: '#fff', border: '1px solid rgba(35,34,32,.10)', borderRadius: 12, padding: '12px 16px' }}>
          <div style={{ fontSize: '13px', lineHeight: 1.55, color: '#3A3833', whiteSpace: 'pre-wrap', wordBreak: 'break-word' }}>{m.body}</div>
          {m.error && <div style={{ fontSize: '11px', color: '#9B2C2C', marginTop: 5 }}>⚠ {m.error}</div>}
          <div style={{ display: 'flex', flexWrap: 'wrap', gap: 5, marginTop: 10, alignItems: 'center' }}>
            {tags.map((t) => (
              <span key={t} style={{ display: 'inline-flex', alignItems: 'center', gap: 4, fontSize: '10.5px', fontWeight: 600, background: '#EAE3F2', color: '#4B3F7A', borderRadius: 999, padding: '2px 8px' }}>
                <span onClick={() => onTag?.(t)} title={onTag ? 'Ouvrir le dossier de cette étiquette' : ''} style={{ cursor: onTag ? 'pointer' : 'default' }}>{t}</span>
                <button onClick={() => void upd(tags.filter((x) => x !== t))} style={{ border: 'none', background: 'none', cursor: 'pointer', color: '#8478A6', fontSize: '12px', lineHeight: 1, padding: 0 }}>×</button>
              </span>
            ))}
            <button onClick={addTag} style={{ border: '1px dashed rgba(35,34,32,.22)', background: 'none', cursor: 'pointer', fontSize: '10.5px', fontWeight: 600, color: '#8A847C', borderRadius: 999, padding: '2px 8px', fontFamily: FONT }}>＋ étiquette</button>
          </div>
          <div style={{ display: 'flex', gap: 8, marginTop: 10, justifyContent: 'flex-end' }}>
            {out && m.channel === 'email' && (m.status === 'echec' || m.status === 'brouillon') && (
              <button style={{ ...btn(), padding: '4px 10px', fontSize: '11.5px' }} disabled={busy} onClick={resend}>{busy ? '…' : m.status === 'echec' ? 'Réessayer' : 'Envoyer'}</button>
            )}
            {hiddenView
              ? <button style={{ ...btn(), padding: '4px 10px', fontSize: '11.5px', color: '#1A6629', borderColor: 'rgba(26,102,41,.25)' }} onClick={() => onHide(false)}>↩ Réafficher</button>
              : <button style={{ ...btn(), padding: '4px 10px', fontSize: '11.5px' }} onClick={() => onHide(true)} aria-label="Masquer">🙈 Masquer</button>}
          </div>
        </div>
      )}
    </div>
  )
}

function Composer({ prospect, candidates, smtpConfigured, onSent }: {
  prospect: string; candidates: ProspectLite[]; smtpConfigured: boolean; onSent: () => void
}) {
  const [channel, setChannel] = useState<MsgChannel>('email')
  const [direction, setDirection] = useState<MsgDirection>('sortant')
  const [prospectName, setProspectName] = useState(prospect)
  const [to, setTo] = useState('')
  const [subject, setSubject] = useState('')
  const [body, setBody] = useState('')
  const [busy, setBusy] = useState(false)
  const [flash, setFlash] = useState('')
  useEffect(() => { setProspectName(prospect) }, [prospect])

  const submit = async () => {
    if (!body.trim()) { setFlash('Le message est vide.'); return }
    if (channel === 'email' && direction === 'sortant' && !to.trim()) { setFlash('Indiquez le destinataire.'); return }
    setBusy(true); setFlash('')
    const res = await sendMessage({ prospect: prospectName || null, direction, channel, to: to.trim() || undefined, subject: subject.trim() || undefined, body })
    setBusy(false)
    if (!res.ok) { setFlash('Échec : ' + (res.error || 'erreur')); return }
    setBody(''); setSubject('')
    setFlash(res.status === 'envoye' ? '✓ Message envoyé.' : res.status === 'brouillon' ? '✓ Enregistré (e-mail non connecté — brouillon).' : res.status === 'echec' ? '⚠ Envoi échoué : ' + (res.error || '') + ' — enregistré.' : '✓ Enregistré.')
    onSent()
  }

  const seg = (active: boolean): React.CSSProperties => ({ ...btn(), padding: '5px 11px', fontSize: '12px', background: active ? ACCENT : '#fff', color: active ? '#fff' : '#5C5950', borderColor: active ? ACCENT : 'rgba(35,34,32,.14)' })

  return (
    <div className="crm-composer" style={{ background: '#fff', border: '1px solid rgba(35,34,32,.09)', borderRadius: 14, padding: 16 }}>
      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginBottom: 12, alignItems: 'center' }}>
        <div style={{ display: 'flex', gap: 6 }}>
          <button style={seg(channel === 'email')} onClick={() => setChannel('email')}>E-mail</button>
          <button style={seg(channel === 'note')} onClick={() => setChannel('note')}>Note interne</button>
        </div>
        {channel === 'email' && (
          <div style={{ display: 'flex', gap: 6 }}>
            <button style={seg(direction === 'sortant')} onClick={() => setDirection('sortant')}>Envoyé</button>
            <button style={seg(direction === 'entrant')} onClick={() => setDirection('entrant')}>Reçu (log)</button>
          </div>
        )}
      </div>

      <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 10 }}>
          <div>
            <label style={label}>Prospect</label>
            <input style={input} list="crm-msg-prospects" value={prospectName} onChange={(e) => setProspectName(e.target.value)} placeholder="Nom du prospect" />
            <datalist id="crm-msg-prospects">{candidates.map((c) => <option key={c.name} value={c.name}>{c.zone}</option>)}</datalist>
          </div>
          {channel === 'email' && (
            <div>
              <label style={label}>{direction === 'sortant' ? 'Destinataire' : 'Expéditeur'}</label>
              <input style={input} type="email" value={to} onChange={(e) => setTo(e.target.value)} placeholder="adresse@exemple.be" />
            </div>
          )}
        </div>
        {channel === 'email' && (
          <div>
            <label style={label}>Objet</label>
            <input style={input} value={subject} onChange={(e) => setSubject(e.target.value)} placeholder="Objet de l'e-mail" />
          </div>
        )}
        <div>
          <label style={label}>{channel === 'note' ? 'Note' : 'Message'}</label>
          <textarea style={{ ...input, minHeight: 96, resize: 'vertical' }} value={body} onChange={(e) => setBody(e.target.value)} placeholder={channel === 'note' ? 'Note interne (non envoyée)…' : 'Votre message…'} />
        </div>

        {channel === 'email' && direction === 'sortant' && !smtpConfigured && (
          <div style={{ fontSize: '12px', color: '#8A847C', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.08)', borderRadius: 10, padding: '9px 12px' }}>
            E-mail non connecté : le message sera enregistré comme brouillon. Configurez l'envoi via « ⚙ E-mail ».
          </div>
        )}
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12 }}>
          <span style={{ fontSize: '12.5px', color: flash.startsWith('⚠') || flash.startsWith('Échec') ? '#9B2C2C' : '#1A6629', fontWeight: 500 }}>{flash}</span>
          <button style={{ ...primary, opacity: busy ? 0.6 : 1 }} disabled={busy} onClick={submit}>
            {busy ? '…' : channel === 'note' ? 'Enregistrer la note' : direction === 'sortant' ? (smtpConfigured ? 'Envoyer' : 'Enregistrer') : 'Enregistrer le message reçu'}
          </button>
        </div>
      </div>
    </div>
  )
}

function SmtpSettingsModal({ settings, onClose, onPersist }: { settings: AiSettings; onClose: () => void; onPersist: (s: AiSettings) => void }) {
  const [host, setHost] = useState(settings.smtpHost ?? '')
  const [port, setPort] = useState(settings.smtpPort ?? '587')
  const [secure, setSecure] = useState(settings.smtpSecure ?? 'tls')
  const [userName, setUserName] = useState(settings.smtpUser ?? '')
  const [pass, setPass] = useState('')
  const [from, setFrom] = useState(settings.smtpFrom ?? '')
  const [fromName, setFromName] = useState(settings.smtpFromName || "L'Atelier By")
  const [fromEdited, setFromEdited] = useState(!!settings.smtpFrom)
  const [secureEdited, setSecureEdited] = useState(false)
  const [saving, setSaving] = useState(false)
  const [err, setErr] = useState('')
  const [testTo, setTestTo] = useState(settings.smtpFrom ?? '')
  const [testTouched, setTestTouched] = useState(!!settings.smtpFrom)
  const [testing, setTesting] = useState(false)
  const [testMsg, setTestMsg] = useState<{ ok: boolean; text: string } | null>(null)
  // Réception IMAP
  const [imapEnabled, setImapEnabled] = useState(!!settings.imapEnabled)
  const [imapHost, setImapHost] = useState(settings.imapHost ?? '')
  const [imapPort, setImapPort] = useState(settings.imapPort ?? '993')

  // Pré-remplissage intelligent : l'expéditeur (et le destinataire de test)
  // suivent l'utilisateur tant qu'ils n'ont pas été édités à la main.
  const onUser = (v: string) => {
    setUserName(v)
    if (!fromEdited) setFrom(v)
    if (!testTouched) setTestTo(v)
  }
  // La sécurité suit le port (465 → SSL, sinon STARTTLS) sauf choix manuel.
  const onPort = (v: string) => {
    setPort(v)
    if (!secureEdited) { const p = parseInt(v, 10); setSecure(p === 465 ? 'ssl' : p === 25 ? 'none' : 'tls') }
  }

  const buildPayload = () => {
    const p: Record<string, string | boolean> = { smtpHost: host.trim(), smtpPort: port.trim(), smtpSecure: secure, smtpUser: userName.trim(), smtpFrom: (from || userName).trim(), smtpFromName: fromName.trim(), imapEnabled, imapHost: imapHost.trim(), imapPort: imapPort.trim() }
    if (pass.trim()) p.smtpPass = pass
    return p as Parameters<typeof saveSettings>[0]
  }
  const persist = async (): Promise<AiSettings | null> => {
    const res = await saveSettings(buildPayload())
    if (res) onPersist(res)
    return res
  }
  const save = async () => {
    if (!host.trim() || !(from || userName).trim()) { setErr('Serveur et adresse expéditeur sont requis.'); return }
    setSaving(true); setErr('')
    const res = await persist()
    setSaving(false)
    if (!res) { setErr('Échec de l\'enregistrement.'); return }
    onClose()
  }
  const runTest = async () => {
    if (!host.trim() || !(from || userName).trim()) { setErr('Renseignez au moins le serveur et l\'expéditeur avant de tester.'); return }
    setTesting(true); setErr(''); setTestMsg(null)
    const res = await persist()                       // save first so the test uses these values
    if (!res) { setTesting(false); setTestMsg({ ok: false, text: 'Impossible d\'enregistrer avant le test.' }); return }
    const r = await testEmail(testTo.trim() || undefined)
    setTesting(false)
    setPass('')                                       // saved now — clear the field
    setTestMsg(r.ok
      ? { ok: true, text: `E-mail de test envoyé à ${r.to || testTo}. Vérifiez la boîte de réception.` }
      : { ok: false, text: `Échec de l'envoi : ${r.error || 'erreur inconnue'}` })
  }

  return (
    <div onClick={onClose} style={{ position: 'fixed', inset: 0, background: 'rgba(20,19,18,.44)', display: 'flex', alignItems: 'center', justifyContent: 'center', zIndex: 60, padding: 16, animation: 'crmFade .2s ease' }}>
      <div style={{ width: 'min(560px, 94vw)', maxHeight: '92vh', overflowY: 'auto', background: '#fff', borderRadius: 16, padding: '26px 26px 22px' }} onClick={(e) => e.stopPropagation()}>
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 8 }}>
          <h2 style={{ fontSize: '20px', fontWeight: 500, margin: 0 }}>Connexion e-mail (SMTP)</h2>
          <button onClick={onClose} aria-label="Fermer" style={{ background: 'none', border: 'none', fontSize: 22, color: '#B8B2A8', cursor: 'pointer', lineHeight: 1 }}>×</button>
        </div>
        <p style={{ fontSize: '13px', lineHeight: 1.6, color: '#8A847C', margin: '0 0 18px' }}>
          Renseignez le serveur d'envoi de votre boîte e-mail (ex. Gmail : <b>smtp.gmail.com</b> port <b>587</b> TLS, avec un mot de passe d'application).
          {settings.smtpConfigured && <><br /><span style={{ color: '#1A6629', fontWeight: 600 }}>✓ Un serveur est déjà configuré</span> — laissez le mot de passe vide pour le conserver.</>}
        </p>
        <div style={{ display: 'flex', flexDirection: 'column', gap: 13 }}>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(130px, 1fr))', gap: 10 }}>
            <div><label style={label}>Serveur SMTP</label><input style={input} value={host} onChange={(e) => setHost(e.target.value)} placeholder="smtp.exemple.be" /></div>
            <div><label style={label}>Port</label><input style={input} value={port} onChange={(e) => onPort(e.target.value)} placeholder="587" /></div>
            <div><label style={label}>Sécurité</label>
              <select style={input} value={secure} onChange={(e) => { setSecureEdited(true); setSecure(e.target.value) }}>
                <option value="tls">STARTTLS</option><option value="ssl">SSL</option><option value="none">Aucune</option>
              </select>
            </div>
          </div>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 10 }}>
            <div><label style={label}>Utilisateur</label><input style={input} value={userName} onChange={(e) => onUser(e.target.value)} placeholder="adresse@exemple.be" /></div>
            <div><label style={label}>Mot de passe {settings.smtpConfigured ? '(laisser vide)' : ''}</label><input style={input} type="password" value={pass} onChange={(e) => setPass(e.target.value)} placeholder="••••••••" autoComplete="new-password" /></div>
          </div>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 10 }}>
            <div><label style={label}>Adresse expéditeur</label><input style={input} type="email" value={from} onChange={(e) => { setFromEdited(true); setFrom(e.target.value) }} placeholder="franchise@atelierby.be" /></div>
            <div><label style={label}>Nom affiché</label><input style={input} value={fromName} onChange={(e) => setFromName(e.target.value)} placeholder="L'Atelier By" /></div>
          </div>
          {err && <div style={{ fontSize: '12.5px', color: '#9B2C2C', fontWeight: 500 }}>{err}</div>}
          <div style={{ fontSize: '11.5px', color: '#B8B2A8' }}>Le mot de passe est stocké côté serveur et n'est jamais réaffiché.</div>

          {/* Test de connexion : enregistre puis envoie un vrai e-mail */}
          <div style={{ borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 14, marginTop: 2 }}>
            <label style={label}>Tester l'envoi</label>
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
              <input style={{ ...input, flex: '1 1 200px' }} type="email" value={testTo} onChange={(e) => { setTestTouched(true); setTestTo(e.target.value) }} placeholder="destinataire du test" />
              <button style={{ ...btn(), padding: '10px 16px', whiteSpace: 'nowrap', opacity: testing ? 0.6 : 1 }} disabled={testing} onClick={runTest}>{testing ? 'Envoi…' : '✉ Envoyer un test'}</button>
            </div>
            {testMsg && <div style={{ fontSize: '12.5px', fontWeight: 500, marginTop: 8, color: testMsg.ok ? '#1A6629' : '#9B2C2C' }}>{testMsg.ok ? '✓ ' : '⚠ '}{testMsg.text}</div>}
            <div style={{ fontSize: '11px', color: '#B8B2A8', marginTop: 6 }}>Le test enregistre d'abord les réglages, puis envoie un e-mail réel — l'erreur SMTP exacte s'affiche en cas d'échec.</div>
          </div>

          {/* Réception IMAP */}
          <div style={{ borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 14 }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
              <div style={{ flex: 1 }}>
                <div style={{ fontSize: '13.5px', fontWeight: 600, color: '#232220' }}>Recevoir les réponses (IMAP)</div>
                <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 2, lineHeight: 1.45 }}>Relève la boîte de réception et affiche les e-mails reçus dans le fil du prospect{settings.imapAvailable === false ? ' — (indisponible : extension IMAP absente du serveur)' : '. Réutilise les identifiants ci-dessus.'}</div>
              </div>
              <button onClick={() => setImapEnabled((v) => !v)} disabled={settings.imapAvailable === false} aria-label="Basculer" style={{ width: 46, height: 27, flex: '0 0 auto', borderRadius: 999, border: 'none', cursor: settings.imapAvailable === false ? 'not-allowed' : 'pointer', background: imapEnabled ? ACCENT : '#DDD8CF', position: 'relative', transition: 'background .2s', opacity: settings.imapAvailable === false ? 0.5 : 1 }}><span style={{ position: 'absolute', top: 3, left: imapEnabled ? 22 : 3, width: 21, height: 21, borderRadius: '50%', background: '#fff', transition: 'left .2s' }} /></button>
            </div>
            {imapEnabled && (
              <div style={{ display: 'grid', gridTemplateColumns: '2fr 1fr', gap: 10, marginTop: 12 }}>
                <div><label style={label}>Serveur IMAP</label><input style={input} value={imapHost} onChange={(e) => setImapHost(e.target.value)} placeholder="ssl0.ovh.net (défaut : serveur SMTP)" /></div>
                <div><label style={label}>Port</label><input style={input} value={imapPort} onChange={(e) => setImapPort(e.target.value)} placeholder="993" /></div>
              </div>
            )}
          </div>
        </div>
        <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 10, marginTop: 20 }}>
          <button style={btn()} onClick={onClose}>Fermer</button>
          <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={save}>{saving ? 'Enregistrement…' : 'Enregistrer'}</button>
        </div>
      </div>
    </div>
  )
}
