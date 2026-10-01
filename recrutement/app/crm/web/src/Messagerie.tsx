import { useEffect, useMemo, useRef, useState } from 'react'
import {
  listMessages, sendMessage, resendMessage, hideMessage, getSettings, saveSettings, testEmail, fetchInbox, setMessageTags,
  markMessageRead, markMessagesRead,
  type Message, type MsgChannel, type MsgDirection, type AiSettings,
} from './api'
import { BandeauLangue } from './langue'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

export type ProspectLite = { name: string; zone: string; lang?: 'fr' | 'nl' | 'en' }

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
/** Date compacte façon boîte mail : heure si aujourd'hui, sinon jour + mois (+ année si autre). */
const fmtList = (s: string) => {
  const d = new Date(s.replace(' ', 'T'))
  const now = new Date()
  if (d.toDateString() === now.toDateString()) return d.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })
  if (d.getFullYear() === now.getFullYear()) return d.toLocaleDateString('fr-BE', { day: '2-digit', month: 'short' })
  return d.toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit', year: '2-digit' })
}

/* Avatar rond à initiales, couleur stable par nom (repère visuel façon boîte mail). */
const AV_COLORS = ['#8D1D2C', '#6b4420', '#3F5B4C', '#4B3F7A', '#B8842E', '#2E5E8C', '#9B6A2F']
const avColor = (s: string) => AV_COLORS[[...s].reduce((a, c) => a + c.charCodeAt(0), 0) % AV_COLORS.length]
const avInitials = (s: string) => {
  const w = s.trim().split(/\s+/).filter(Boolean)
  return ((w[0]?.[0] ?? '?') + (w[1]?.[0] ?? '')).toUpperCase()
}
function Avatar({ name, size = 34 }: { name: string; size?: number }) {
  return (
    <span style={{ width: size, height: size, borderRadius: '50%', flex: '0 0 auto', background: avColor(name), color: '#fff', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: size * 0.36, fontWeight: 700, letterSpacing: '.02em' }}>
      {avInitials(name)}
    </span>
  )
}

/** Qui afficher dans la liste : le prospect, sinon l'adresse, sinon le type. */
const rowWho = (m: Message) => m.prospect || (m.direction === 'entrant' ? (m.from || 'Reçu') : (m.to || (m.channel === 'note' ? 'Note interne' : 'Envoyé')))
const snippet = (m: Message) => m.body.split('\n').find((l) => l.trim())?.trim() ?? ''
// Une note interne n'est pas un courrier à lire, même consignée en « entrant ».
const isUnread = (m: Message) => m.direction === 'entrant' && m.channel !== 'note' && m.read === false

export default function Messagerie({ candidates, user, onUnread, initialProspect }: { candidates: ProspectLite[]; user: string; onUnread?: (n: number) => void; initialProspect?: string | null }) {
  const [messages, setMessages] = useState<Message[]>([])
  const [hiddenMsgs, setHiddenMsgs] = useState<Message[]>([])
  const [smtpConfigured, setSmtpConfigured] = useState(false)
  const [imapConfigured, setImapConfigured] = useState(false)
  const [loading, setLoading] = useState(true)
  const [fetching, setFetching] = useState(false)
  const [refreshing, setRefreshing] = useState(false)
  // Ouverture ciblée depuis le Suivi candidats (clic sur l'icône Mail d'une
  // ligne) : on démarre sur la conversation de ce candidat ; sinon boîte de réception.
  const [selected, setSelected] = useState<string>(initialProspect || '@nonlus') // '@nonlus' = Non lus (position standard à l'ouverture)
  const [search, setSearch] = useState('')
  const [openId, setOpenId] = useState<number | null>(null)
  const [compose, setCompose] = useState<null | { prospect?: string; to?: string; subject?: string }>(null)
  // Rédaction depuis un fil : composeur ancré dans la colonne principale, pré-rempli.
  const [inline, setInline] = useState<null | { prospect?: string; to?: string; cc?: string; subject?: string }>(null)
  const [showSettings, setShowSettings] = useState(false)
  const [settings, setSettings] = useState<AiSettings | null>(null)

  const reload = async (silent = false) => {
    if (!silent) setLoading(true)
    const { messages, smtpConfigured, imapConfigured } = await listMessages()
    setMessages(messages)
    setSmtpConfigured(smtpConfigured)
    setImapConfigured(imapConfigured)
    if (!silent) setLoading(false)
  }
  const loadHidden = async () => { const { messages } = await listMessages({ hidden: true }); setHiddenMsgs(messages) }
  const setHidden = async (id: number, hidden: boolean) => {
    if (!(await hideMessage(id, hidden))) return
    if (openId === id) setOpenId(null)
    await reload()
    await loadHidden()
  }
  useEffect(() => { if (selected === '@masques') void loadHidden() }, [selected])
  // Si le candidat ciblé change (nouveau clic depuis le Suivi candidats), on
  // recadre le fil sur sa conversation.
  useEffect(() => { if (initialProspect) setSelected(initialProspect) }, [initialProspect])
  const relever = async () => {
    setFetching(true)
    const r = await fetchInbox()
    setFetching(false)
    if (r.ok) { await reload(); alert(r.added ? `${r.added} nouvel(s) e-mail(s) reçu(s).` : 'Aucun nouvel e-mail.') }
    else alert('Relève impossible : ' + (r.error || 'erreur'))
  }
  // Actualisation manuelle immédiate (relève + rechargement silencieux).
  const refreshNow = async () => {
    if (refreshing) return
    setRefreshing(true)
    try { if (imapConfigured) await fetchInbox(); await reload(true) }
    finally { setRefreshing(false) }
  }
  useEffect(() => { void reload(); getSettings().then(setSettings) }, [])
  // Actualisation automatique de la boîte à l'intervalle réglé dans les
  // Paramètres (défaut 10 s) : relève IMAP (si la réception est active) puis
  // rechargement silencieux de la liste, pour voir arriver les e-mails sans
  // action manuelle. Suspendue quand l'onglet est en arrière-plan.
  const pollSeconds = Math.max(3, settings?.mailPollSeconds ?? 10)
  useEffect(() => {
    const iv = setInterval(async () => {
      if (typeof document !== 'undefined' && document.hidden) return
      if (imapConfigured) {
        const r = await fetchInbox()
        if (r.ok && r.added) { await reload(true); return }
      }
      await reload(true)
    }, pollSeconds * 1000)
    return () => clearInterval(iv)
  }, [imapConfigured, pollSeconds])

  // Pastille de l'onglet : suit le nombre réel de non-lus (lecture par message).
  const unreadCount = useMemo(() => messages.filter(isUnread).length, [messages])
  useEffect(() => { onUnread?.(unreadCount) }, [unreadCount, onUnread])

  // Ouvrir un message = le lire (comme une boîte mail) : maj optimiste + serveur.
  const openMessage = (m: Message) => {
    setOpenId(m.id)
    if (isUnread(m)) {
      setMessages((ms) => ms.map((x) => (x.id === m.id ? { ...x, read: true } : x)))
      void markMessageRead(m.id)
    }
  }
  const markAll = async () => {
    await markMessagesRead()
    setMessages((ms) => ms.map((m) => (m.direction === 'entrant' ? { ...m, read: true } : m)))
  }

  // Échap : ferme la fenêtre flottante, puis le composeur du fil, puis revient à la liste.
  useEffect(() => {
    const h = (e: KeyboardEvent) => { if (e.key === 'Escape') { if (compose) setCompose(null); else if (inline) setInline(null); else setOpenId(null) } }
    window.addEventListener('keydown', h)
    return () => window.removeEventListener('keydown', h)
  }, [compose, inline])

  // Prospects ayant au moins un message + tous les candidats connus.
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

  const [prospectFilter, setProspectFilter] = useState('')
  const filteredProspects = useMemo(() => {
    const q = prospectFilter.trim().toLowerCase()
    return q ? prospects.list.filter((p) => p.name.toLowerCase().includes(q)) : prospects.list
  }, [prospects, prospectFilter])

  // selected : '@recus' boîte de réception · '@envoyes' · '@etapes' · '' tous
  // · '—' sans prospect · '@masques' · '#tag' étiquette · sinon nom de prospect.
  const folderRows = useMemo(() => {
    const s = selected
    if (s === '@masques') return hiddenMsgs
    if (s === '') return messages
    if (s === '—') return messages.filter((m) => !m.prospect)
    if (s === '@etapes') return messages.filter((m) => (m.tags ?? []).includes('Étape'))
    if (s === '@nonlus') return messages.filter(isUnread)
    if (s === '@recus') return messages.filter((m) => m.direction === 'entrant')
    if (s === '@envoyes') return messages.filter((m) => m.direction === 'sortant' && m.channel === 'email')
    if (s.startsWith('#')) return messages.filter((m) => (m.tags ?? []).includes(s.slice(1)))
    return messages.filter((m) => m.prospect === s)
  }, [messages, hiddenMsgs, selected])

  // Recherche plein texte dans le dossier courant, liste du plus récent au plus ancien.
  const rows = useMemo(() => {
    const q = search.trim().toLowerCase()
    const f = q
      ? folderRows.filter((m) => [m.subject, m.body, m.prospect, m.to, m.from].some((v) => (v ?? '').toLowerCase().includes(q)))
      : folderRows
    return [...f].reverse()
  }, [folderRows, search])

  const openMsg = useMemo(() => (openId == null ? null : [...messages, ...hiddenMsgs].find((m) => m.id === openId) ?? null), [openId, messages, hiddenMsgs])

  // Fil de droite : le prospect du message ouvert, sinon le dossier prospect sélectionné.
  const ctxProspect = openMsg ? (openMsg.prospect ?? '—') : (selected === '—' ? '—' : (selected && !'@#'.includes(selected[0]) ? selected : null))
  const threadMsgs = useMemo(() => {
    if (ctxProspect === null) return []
    if (ctxProspect === '—') return messages.filter((m) => !m.prospect)
    return messages.filter((m) => m.prospect === ctxProspect)
  }, [messages, ctxProspect])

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
    : selected === '@etapes' ? 'Étapes'
    : selected === '@nonlus' ? 'Non lus'
    : selected === '@recus' ? 'Boîte de réception'
    : selected === '@envoyes' ? 'Envoyés'
    : selected === '@masques' ? 'Masqués'
    : selected.startsWith('#') ? '🏷 ' + selected.slice(1)
    : selected

  const goFolder = (s: string) => { setSelected(s); setOpenId(null); setSearch(''); setInline(null) }
  const reSubject = (s: string | null | undefined) => (s?.trim() ? (/^re\s*:/i.test(s) ? s : 'Re: ' + s) : '')
  // Répondre : destinataire, Cc et objet du message repris dans le composeur du fil.
  const reply = (m: Message) => {
    setInline({ prospect: m.prospect ?? '', to: (m.direction === 'entrant' ? m.from : m.to) ?? '', cc: m.cc ?? '', subject: reSubject(m.subject) })
  }
  // Écrire depuis le fil : pré-rempli avec le dernier e-mail de la conversation.
  const writeFromThread = () => {
    const last = [...threadMsgs].reverse().find((m) => m.channel === 'email' && ((m.direction === 'entrant' ? m.from : m.to) ?? '') !== '')
    setInline({
      prospect: ctxProspect === '—' || ctxProspect === null ? '' : ctxProspect,
      to: last ? ((last.direction === 'entrant' ? last.from : last.to) ?? '') : '',
      cc: last?.cc ?? '',
      subject: last ? reSubject(last.subject) : '',
    })
  }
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
          <button style={{ ...btn(), opacity: refreshing ? 0.6 : 1 }} disabled={refreshing} onClick={refreshNow} title="Actualiser la boîte maintenant">{refreshing ? '⟳ Actualisation…' : '⟳ Actualiser'}</button>
          <button style={{ ...btn(), color: '#8A847C', fontWeight: 500 }} onClick={openSettings} title="Régler l'intervalle d'actualisation automatique de la boîte">⟳ Auto : {pollSeconds}s</button>
          {imapConfigured && <button style={{ ...btn(), opacity: fetching ? 0.6 : 1 }} disabled={fetching} onClick={relever}>{fetching ? 'Relève…' : '⭳ Relever les e-mails'}</button>}
          <button style={btn()} onClick={openSettings}>⚙ E-mail</button>
        </div>
      </div>

      <div className="crm-mail-grid">
        {/* Rail gauche : nouveau message · dossiers · étiquettes · prospects */}
        <div className="crm-msg-side" style={{ background: '#fff', border: '1px solid rgba(35,34,32,.09)', borderRadius: 14, overflow: 'hidden' }}>
          <div style={{ padding: '12px 12px 4px' }}>
            <button onClick={() => setCompose({ prospect: selected && !'@#—'.includes(selected[0]) ? selected : '' })}
              style={{ ...primary, width: '100%', padding: '12px 16px', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 8, boxShadow: '0 6px 18px -8px rgba(141,29,44,.55)' }}>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z" /></svg>
              Nouveau message
            </button>
          </div>
          <div className="crm-msg-side-scroll" style={{ maxHeight: 560, overflowY: 'auto' }}>
            <SideGroup title="Dossiers">
              <SideItem icon="📥" name="Boîte de réception" active={selected === '@recus'} count={nRecus} hot={unreadCount} onClick={() => goFolder('@recus')} bold />
              <SideItem icon="📬" name="Non lus" active={selected === '@nonlus'} count={0} hot={unreadCount} onClick={() => goFolder('@nonlus')} />
              <SideItem icon="📤" name="Envoyés" active={selected === '@envoyes'} count={nEnvoyes} onClick={() => goFolder('@envoyes')} />
              <SideItem icon="📩" name="Étapes" active={selected === '@etapes'} count={nEtapes} onClick={() => goFolder('@etapes')} />
              <SideItem icon="🗂" name="Tous les échanges" active={selected === ''} count={messages.length} onClick={() => goFolder('')} />
              {prospects.general > 0 && <SideItem icon="•" name="Sans prospect" active={selected === '—'} count={prospects.general} onClick={() => goFolder('—')} />}
              <SideItem icon="🙈" name="Masqués" active={selected === '@masques'} count={hiddenMsgs.length} onClick={() => goFolder('@masques')} />
            </SideGroup>

            {allTags.length > 0 && (
              <SideGroup title="Étiquettes">
                {allTags.map((t) => (
                  <SideItem key={t} icon="🏷" name={t} active={selected === '#' + t} count={messages.filter((m) => (m.tags ?? []).includes(t)).length} onClick={() => goFolder('#' + t)} />
                ))}
              </SideGroup>
            )}

            <SideGroup title="Prospects">
              <div style={{ padding: '4px 10px 8px' }}>
                <input style={{ ...input, padding: '7px 10px', fontSize: '12.5px' }} placeholder="Rechercher un prospect…" value={prospectFilter} onChange={(e) => setProspectFilter(e.target.value)} />
              </div>
              {filteredProspects.map((p) => (
                <SideItem key={p.name} name={p.name} active={selected === p.name} count={p.count} onClick={() => goFolder(p.name)} />
              ))}
              {filteredProspects.length === 0 && <div style={{ padding: '8px 14px 12px', fontSize: '12.5px', color: '#B8B2A8' }}>Aucun prospect.</div>}
            </SideGroup>
          </div>
        </div>

        {/* Partie principale : liste de la boîte, ou message ouvert (+ rédaction dans le fil) */}
        <div style={{ minWidth: 0, display: 'flex', flexDirection: 'column', gap: 14 }}>
          <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.09)', borderRadius: 14, overflow: 'hidden' }}>
          {openMsg ? (
            <MailOpen
              m={openMsg}
              hiddenView={!!openMsg.hidden}
              onBack={() => setOpenId(null)}
              onReply={() => reply(openMsg)}
              onResend={reload}
              onHide={(h) => setHidden(openMsg.id, h)}
              onTagFolder={(t) => goFolder('#' + t)}
              smtpConfigured={smtpConfigured}
            />
          ) : (
            <>
              <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '12px 14px', borderBottom: '1px solid rgba(35,34,32,.08)', flexWrap: 'wrap' }}>
                <div style={{ position: 'relative', flex: '1 1 200px', minWidth: 160 }}>
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#B8B2A8" strokeWidth={2.2} strokeLinecap="round" style={{ position: 'absolute', left: 11, top: '50%', transform: 'translateY(-50%)' }}><circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" /></svg>
                  <input style={{ ...input, padding: '9px 12px 9px 32px', fontSize: '13px', borderRadius: 999 }} placeholder={`Rechercher dans « ${folderLabel} »…`} value={search} onChange={(e) => setSearch(e.target.value)} />
                </div>
                <span style={{ fontSize: '11.5px', color: '#B8B2A8', fontWeight: 600, whiteSpace: 'nowrap' }}>{rows.length} message{rows.length > 1 ? 's' : ''}</span>
                {unreadCount > 0 && <button style={{ ...btn(), padding: '5px 11px', fontSize: '11.5px' }} onClick={markAll}>✓ Tout marquer lu</button>}
              </div>
              <div className="crm-mail-list" style={{ maxHeight: 620, overflowY: 'auto' }}>
                {loading ? (
                  <div style={{ fontSize: '13.5px', color: '#B8B2A8', padding: 18 }}>Chargement…</div>
                ) : rows.length === 0 ? (
                  <div style={{ textAlign: 'center', color: '#8A847C', padding: '46px 10px' }}>
                    <div style={{ fontSize: '15px', fontWeight: 500, color: '#5C5950' }}>{search ? 'Aucun résultat' : 'Aucun message dans ce dossier'}</div>
                    <div style={{ fontSize: '13px', marginTop: 6 }}>{search ? 'Essayez un autre terme.' : '« Nouveau message » pour écrire, ou choisissez un autre dossier.'}</div>
                  </div>
                ) : (
                  rows.map((m) => (
                    <MailRow key={m.id} m={m} onOpen={() => openMessage(m)} hiddenView={selected === '@masques'} onHide={(h) => setHidden(m.id, h)} />
                  ))
                )}
              </div>
            </>
          )}
          </div>
          {inline && (
            <InlineComposer
              key={`${inline.prospect ?? ''}|${inline.to ?? ''}|${inline.subject ?? ''}`}
              prefill={inline}
              candidates={candidates}
              smtpConfigured={smtpConfigured}
              onClose={() => setInline(null)}
              onSent={() => { setInline(null); void reload() }}
            />
          )}
        </div>

        {/* Fil type messagerie, conservé à droite : la conversation du prospect */}
        <div className="crm-mail-thread" style={{ background: '#fff', border: '1px solid rgba(35,34,32,.09)', borderRadius: 14, overflow: 'hidden', position: 'sticky', top: 12 }}>
          <div style={{ padding: '13px 15px 11px', borderBottom: '1px solid rgba(35,34,32,.08)', display: 'flex', alignItems: 'center', gap: 9 }}>
            {ctxProspect && ctxProspect !== '—' && <Avatar name={ctxProspect} size={26} />}
            <div style={{ flex: 1, minWidth: 0 }}>
              <div style={{ fontSize: '13px', fontWeight: 600, color: '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                {ctxProspect === null ? 'Fil de conversation' : ctxProspect === '—' ? 'Sans prospect' : ctxProspect}
              </div>
              <div style={{ fontSize: '10.5px', color: '#B8B2A8', fontWeight: 600 }}>{ctxProspect === null ? '' : `${threadMsgs.length} échange${threadMsgs.length > 1 ? 's' : ''}`}</div>
            </div>
          </div>
          <div className="crm-mail-thread-scroll" style={{ maxHeight: 520, overflowY: 'auto', padding: '12px 12px 8px', display: 'flex', flexDirection: 'column', gap: 8 }}>
            {ctxProspect === null ? (
              <div style={{ fontSize: '12.5px', color: '#B8B2A8', textAlign: 'center', padding: '34px 8px', lineHeight: 1.6 }}>
                Ouvrez un message ou choisissez un prospect :<br />sa conversation complète s'affiche ici.
              </div>
            ) : threadMsgs.length === 0 ? (
              <div style={{ fontSize: '12.5px', color: '#B8B2A8', textAlign: 'center', padding: '34px 8px' }}>Aucun échange pour l'instant.</div>
            ) : (
              threadMsgs.map((m) => <ThreadBubble key={m.id} m={m} current={m.id === openId} onOpen={() => openMessage(m)} />)
            )}
          </div>
          {ctxProspect !== null && (
            <div style={{ padding: '10px 12px', borderTop: '1px solid rgba(35,34,32,.08)' }}>
              <button style={{ ...btn(), width: '100%', textAlign: 'center', padding: '9px 12px' }} onClick={writeFromThread}>
                ✎ Écrire {ctxProspect === '—' ? 'un message' : 'à ' + ctxProspect.split(' ')[0]}
              </button>
            </div>
          )}
        </div>
      </div>

      {compose && (
        <ComposeWin
          key={`${compose.prospect ?? ''}|${compose.to ?? ''}|${compose.subject ?? ''}`}
          prefill={compose}
          candidates={candidates}
          smtpConfigured={smtpConfigured}
          onClose={() => setCompose(null)}
          onSent={() => { void reload() }}
        />
      )}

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

function SideItem({ name, active, count, onClick, bold, icon, hot }: { name: string; active: boolean; count: number; onClick: () => void; bold?: boolean; icon?: string; hot?: number }) {
  return (
    <button onClick={onClick} style={{
      width: '100%', textAlign: 'left', border: 'none', cursor: 'pointer',
      background: active ? '#F7EFE6' : 'transparent', padding: '8px 14px', fontFamily: FONT,
      display: 'flex', alignItems: 'center', gap: 9,
    }}>
      {icon && <span style={{ fontSize: '13px', flex: '0 0 auto', width: 16, textAlign: 'center', opacity: active ? 1 : 0.85 }}>{icon}</span>}
      <span style={{ flex: 1, fontSize: '13px', fontWeight: bold || (hot ?? 0) > 0 ? 600 : 500, color: active ? ACCENT : '#3A3833', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{name}</span>
      {(hot ?? 0) > 0 && <span style={{ fontSize: '10.5px', fontWeight: 700, color: '#fff', background: ACCENT, borderRadius: 999, padding: '1px 7px', flex: '0 0 auto' }}>{hot}</span>}
      {count > 0 && <span style={{ fontSize: '11px', fontWeight: 600, color: active ? ACCENT : '#B8B2A8', flex: '0 0 auto' }}>{count}</span>}
    </button>
  )
}

/** Ligne de la boîte : avatar · expéditeur · objet — aperçu · état · date. Non-lu = gras. */
function MailRow({ m, onOpen, hiddenView, onHide }: { m: Message; onOpen: () => void; hiddenView: boolean; onHide: (h: boolean) => void }) {
  const unread = isUnread(m)
  const who = rowWho(m)
  const title = m.subject?.trim() || snippet(m) || (m.channel === 'note' ? 'Note' : 'Message')
  const sub = m.subject?.trim() ? snippet(m) : ''
  return (
    <div className="crm-mailrow" onClick={onOpen} role="button" tabIndex={0}
      onKeyDown={(e) => { if (e.key === 'Enter') onOpen() }}
      style={{
        display: 'flex', alignItems: 'center', gap: 11, padding: '11px 14px', cursor: 'pointer',
        background: unread ? '#fff' : '#FAF8F4', borderBottom: '1px solid rgba(35,34,32,.06)',
      }}>
      {m.channel === 'note'
        ? <span style={{ width: 34, height: 34, borderRadius: '50%', flex: '0 0 auto', background: '#EFEDF6', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 15 }}>📝</span>
        : <Avatar name={who} />}
      <span className="crm-mailrow-who" style={{ flex: '0 0 148px', fontSize: '13px', fontWeight: unread ? 700 : 500, color: '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
        {who}
      </span>
      <span style={{ flex: 1, minWidth: 0, fontSize: '13px', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
        <span style={{ fontWeight: unread ? 700 : 500, color: '#232220' }}>{title}</span>
        {sub && <span style={{ color: '#8A847C' }}> — {sub}</span>}
      </span>
      {(m.status === 'echec' || m.status === 'brouillon') && <span style={statusStyle(m.status)}>{STATUS[m.status].label}</span>}
      {m.channel === 'note' && <span style={{ fontSize: '10px', fontWeight: 600, background: '#EFEDF6', color: '#4B3F7A', borderRadius: 999, padding: '2px 8px', whiteSpace: 'nowrap' }}>Note</span>}
      <span className="crm-rowact" onClick={(e) => { e.stopPropagation(); onHide(!hiddenView) }} title={hiddenView ? 'Réafficher' : 'Masquer'}
        style={{ fontSize: '13px', color: '#8A847C', cursor: 'pointer', flex: '0 0 auto', padding: '2px 4px' }}>
        {hiddenView ? '↩' : '🙈'}
      </span>
      <span style={{ flex: '0 0 auto', fontSize: '11.5px', fontWeight: unread ? 700 : 500, color: unread ? ACCENT : '#B8B2A8', width: 52, textAlign: 'right', whiteSpace: 'nowrap' }}>
        {fmtList(m.createdAt)}
      </span>
    </div>
  )
}

/** Message ouvert dans la partie principale (retour, répondre, réessayer, étiquettes…). */
function MailOpen({ m, hiddenView, onBack, onReply, onResend, onHide, onTagFolder, smtpConfigured }: {
  m: Message; hiddenView: boolean; onBack: () => void; onReply: () => void
  onResend: () => void; onHide: (h: boolean) => void; onTagFolder: (t: string) => void; smtpConfigured: boolean
}) {
  const [busy, setBusy] = useState(false)
  const [tags, setTags] = useState<string[]>(m.tags ?? [])
  useEffect(() => { setTags(m.tags ?? []) }, [m.id])
  const resend = async () => { setBusy(true); await resendMessage(m.id); setBusy(false); onResend() }
  const upd = async (next: string[]) => { const r = await setMessageTags(m.id, next); if (r) setTags(r) }
  const addTag = () => { const t = prompt('Étiquette (ex. « à relancer », « important ») :'); if (t && t.trim()) void upd([...tags, t.trim()]) }
  const who = rowWho(m)
  const out = m.direction === 'sortant'
  const title = m.subject?.trim() || (m.channel === 'note' ? 'Note interne' : 'Message')
  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '11px 14px', borderBottom: '1px solid rgba(35,34,32,.08)', flexWrap: 'wrap' }}>
        <button onClick={onBack} aria-label="Retour à la liste" style={{ ...btn(), padding: '6px 12px', borderRadius: 999 }}>←</button>
        <span style={{ flex: 1 }} />
        {m.channel === 'email' && out && (m.status === 'echec' || m.status === 'brouillon') && (
          <button style={{ ...btn(), padding: '6px 12px' }} disabled={busy} onClick={resend}>{busy ? '…' : m.status === 'echec' ? '↻ Réessayer' : '➤ Envoyer'}</button>
        )}
        {m.channel === 'email' && smtpConfigured && <button style={{ ...btn(), padding: '6px 12px' }} onClick={onReply}>↩ Répondre</button>}
        {hiddenView
          ? <button style={{ ...btn(), padding: '6px 12px', color: '#1A6629', borderColor: 'rgba(26,102,41,.25)' }} onClick={() => onHide(false)}>↩ Réafficher</button>
          : <button style={{ ...btn(), padding: '6px 12px' }} onClick={() => onHide(true)}>🙈 Masquer</button>}
      </div>
      <div className="crm-mail-open" style={{ padding: '18px 22px 20px', maxHeight: 600, overflowY: 'auto' }}>
        <h2 style={{ fontSize: '20px', fontWeight: 500, letterSpacing: '-.01em', margin: '0 0 14px', lineHeight: 1.3 }}>{title}</h2>
        <div style={{ display: 'flex', alignItems: 'center', gap: 11, marginBottom: 16, flexWrap: 'wrap' }}>
          {m.channel === 'note'
            ? <span style={{ width: 38, height: 38, borderRadius: '50%', background: '#EFEDF6', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 17 }}>📝</span>
            : <Avatar name={who} size={38} />}
          <div style={{ flex: 1, minWidth: 0 }}>
            <div style={{ fontSize: '13.5px', fontWeight: 600, color: '#232220' }}>
              {m.channel === 'note' ? 'Note interne' : out ? (m.prospect || 'Message envoyé') : (m.prospect || m.from || 'Message reçu')}
              {m.prospect && m.channel !== 'note' && <span style={{ color: '#B8B2A8', fontWeight: 500 }}> · {out ? 'à' : 'de'} {(out ? m.to : m.from) || '—'}</span>}
              {m.cc && <span style={{ color: '#B8B2A8', fontWeight: 500 }}> · Cc {m.cc}</span>}
            </div>
            <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 2 }}>
              {fmtWhen(m.createdAt)}{m.createdBy ? ` · par ${m.createdBy}` : ''}
            </div>
          </div>
          <span style={statusStyle(m.status)}>{STATUS[m.status]?.label ?? m.status}</span>
        </div>
        <div style={{ fontSize: '13.5px', lineHeight: 1.62, color: '#3A3833', whiteSpace: 'pre-wrap', wordBreak: 'break-word' }}>{m.body}</div>
        {m.error && <div style={{ fontSize: '12px', color: '#9B2C2C', marginTop: 12, background: '#FBF1F1', border: '1px solid rgba(155,44,44,.18)', borderRadius: 10, padding: '9px 12px' }}>⚠ {m.error}</div>}
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 5, marginTop: 16, alignItems: 'center', borderTop: '1px solid rgba(35,34,32,.07)', paddingTop: 13 }}>
          {tags.map((t) => (
            <span key={t} style={{ display: 'inline-flex', alignItems: 'center', gap: 4, fontSize: '10.5px', fontWeight: 600, background: '#EAE3F2', color: '#4B3F7A', borderRadius: 999, padding: '2px 8px' }}>
              <span onClick={() => onTagFolder(t)} title="Ouvrir le dossier de cette étiquette" style={{ cursor: 'pointer' }}>{t}</span>
              <button onClick={() => void upd(tags.filter((x) => x !== t))} style={{ border: 'none', background: 'none', cursor: 'pointer', color: '#8478A6', fontSize: '12px', lineHeight: 1, padding: 0 }}>×</button>
            </span>
          ))}
          <button onClick={addTag} style={{ border: '1px dashed rgba(35,34,32,.22)', background: 'none', cursor: 'pointer', fontSize: '10.5px', fontWeight: 600, color: '#8A847C', borderRadius: 999, padding: '2px 8px', fontFamily: FONT }}>＋ étiquette</button>
        </div>
      </div>
    </div>
  )
}

/** Bulle compacte du fil de droite — cliquer ouvre le message dans la partie principale. */
function ThreadBubble({ m, current, onOpen }: { m: Message; current: boolean; onOpen: () => void }) {
  const recu = m.direction === 'entrant'
  const note = m.channel === 'note'
  const title = m.subject?.trim() || snippet(m) || (note ? 'Note' : 'Message')
  return (
    <div style={{ display: 'flex', justifyContent: recu ? 'flex-start' : 'flex-end' }}>
      <button onClick={onOpen} className="crm-thread-bub" style={{
        maxWidth: '88%', textAlign: 'left', cursor: 'pointer', fontFamily: FONT,
        background: note ? '#F4F1F9' : recu ? '#EDF3FA' : '#FBF7F1',
        border: current ? `1.5px solid ${ACCENT}` : '1px solid ' + (recu ? 'rgba(46,94,140,.20)' : 'rgba(35,34,32,.10)'),
        borderRadius: recu ? '12px 12px 12px 4px' : '12px 12px 4px 12px',
        padding: '8px 11px',
      }}>
        <span style={{ display: 'flex', alignItems: 'center', gap: 6, marginBottom: 2, flexWrap: 'wrap' }}>
          <span style={{ fontSize: '10px', fontWeight: 700, color: note ? '#4B3F7A' : recu ? '#2E5E8C' : '#8A847C' }}>
            {note ? '📝 Note' : recu ? '↘ Reçu' : '↗ Envoyé'}
          </span>
          {isUnread(m) && <span style={{ width: 7, height: 7, borderRadius: 999, background: ACCENT, flex: '0 0 auto' }} />}
          {m.status === 'echec' && <span style={{ fontSize: '9.5px', fontWeight: 700, color: '#9B2C2C' }}>échec</span>}
          <span style={{ fontSize: '10px', color: '#B8B2A8' }}>{fmtList(m.createdAt)}</span>
        </span>
        <span style={{ display: 'block', fontSize: '12px', fontWeight: isUnread(m) ? 700 : 500, color: '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', maxWidth: 210 }}>{title}</span>
      </button>
    </div>
  )
}

/** Rédaction ancrée dans la colonne principale (sous le message ouvert) —
 *  utilisée en répondant ou en écrivant depuis le fil, avec destinataire,
 *  Cc et objet déjà repris de la conversation. E-mail sortant uniquement. */
function InlineComposer({ prefill, candidates, smtpConfigured, onClose, onSent }: {
  prefill: { prospect?: string; to?: string; cc?: string; subject?: string }
  candidates: ProspectLite[]; smtpConfigured: boolean; onClose: () => void; onSent: () => void
}) {
  const [prospectName, setProspectName] = useState(prefill.prospect ?? '')
  const [to, setTo] = useState(prefill.to ?? '')
  const [cc, setCc] = useState(prefill.cc ?? '')
  const [subject, setSubject] = useState(prefill.subject ?? '')
  const [body, setBody] = useState('')
  const [busy, setBusy] = useState(false)
  const [flash, setFlash] = useState('')
  const boxRef = useRef<HTMLDivElement | null>(null)
  const bodyRef = useRef<HTMLTextAreaElement | null>(null)
  useEffect(() => {
    boxRef.current?.scrollIntoView({ behavior: 'smooth', block: 'nearest' })
    bodyRef.current?.focus()
  }, [])
  const submit = async () => {
    if (!body.trim()) { setFlash('Le message est vide.'); return }
    if (!to.trim()) { setFlash('Indiquez le destinataire.'); return }
    setBusy(true); setFlash('')
    const res = await sendMessage({ prospect: prospectName || null, direction: 'sortant', channel: 'email', to: to.trim(), cc: cc.trim() || undefined, subject: subject.trim() || undefined, body })
    setBusy(false)
    if (!res.ok) { setFlash('Échec : ' + (res.error || 'erreur')); return }
    if (res.status === 'echec') { setFlash('⚠ Envoi échoué : ' + (res.error || '') + ' — enregistré, réessayable depuis la liste.'); onSent(); return }
    onSent()
  }
  const field: React.CSSProperties = { display: 'grid', gridTemplateColumns: '76px 1fr', alignItems: 'center', gap: 8, borderBottom: '1px solid rgba(35,34,32,.07)', padding: '2px 0' }
  const flab: React.CSSProperties = { fontSize: '11.5px', color: '#8A847C', fontWeight: 600, textAlign: 'right' }
  const fin: React.CSSProperties = { border: 'none', outline: 'none', background: 'transparent', fontFamily: FONT, fontSize: '13.5px', color: '#232220', padding: '8px 4px', width: '100%', boxSizing: 'border-box' }
  return (
    <div ref={boxRef} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.14)', borderRadius: 14, overflow: 'hidden', boxShadow: '0 14px 40px -22px rgba(20,19,18,.35)', animation: 'crmUp .22s ease' }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '10px 16px', borderBottom: '1px solid rgba(35,34,32,.08)', background: '#FBFAF7' }}>
        <span style={{ fontSize: '13px', fontWeight: 700, color: '#232220', flex: 1 }}>✎ {subject.trim() || 'Écrire dans ce fil'}</span>
        <button onClick={onClose} aria-label="Annuler" style={{ background: 'none', border: 'none', fontSize: 17, color: '#8A847C', cursor: 'pointer', lineHeight: 1 }}>✕</button>
      </div>
      <div style={{ padding: '6px 16px 0' }}>
        <div style={field}><span style={flab}>Prospect</span>
          <input style={fin} list="crm-msg-prospects" value={prospectName} onChange={(e) => setProspectName(e.target.value)} placeholder="Fil de rattachement" /></div>
        <div style={field}><span style={flab}>À</span>
          <input style={fin} type="email" value={to} onChange={(e) => setTo(e.target.value)} placeholder="adresse@exemple.be" /></div>
        <div style={field}><span style={flab}>Cc</span>
          <input style={fin} value={cc} onChange={(e) => setCc(e.target.value)} placeholder="copies : adresse1@…, adresse2@… (facultatif)" /></div>
        {(() => { const p = candidates.find((c) => c.name === prospectName); return p ? <div style={{ padding: '8px 0 0' }}><BandeauLangue lang={p.lang} nom={p.name} textes={[subject, body]} onTraduit={([a, b]) => { setSubject(a); setBody(b) }} /></div> : null })()}
        <div style={field}><span style={flab}>Objet</span>
          <input style={fin} value={subject} onChange={(e) => setSubject(e.target.value)} placeholder="Objet de l'e-mail" /></div>
        <textarea ref={bodyRef} style={{ ...fin, minHeight: 130, resize: 'vertical', padding: '10px 4px' }} value={body} onChange={(e) => setBody(e.target.value)} placeholder="Votre message…" />
      </div>
      {!smtpConfigured && (
        <div style={{ fontSize: '11.5px', color: '#8A847C', background: '#F9F8F5', borderTop: '1px solid rgba(35,34,32,.08)', padding: '8px 16px' }}>
          E-mail non connecté : enregistré comme brouillon. Configurez l'envoi via « ⚙ E-mail ».
        </div>
      )}
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '10px 16px', borderTop: '1px solid rgba(35,34,32,.08)' }}>
        <button style={{ ...primary, padding: '9px 22px', opacity: busy ? 0.6 : 1 }} disabled={busy} onClick={submit}>{busy ? '…' : smtpConfigured ? 'Envoyer' : 'Enregistrer'}</button>
        <button style={{ ...btn(), padding: '8px 14px' }} onClick={onClose}>Annuler</button>
        <span style={{ flex: 1, fontSize: '12px', color: flash.startsWith('⚠') || flash.startsWith('Échec') ? '#9B2C2C' : '#1A6629', fontWeight: 500 }}>{flash}</span>
      </div>
    </div>
  )
}

/** Fenêtre de rédaction flottante en bas à droite, façon boîte mail. */
function ComposeWin({ prefill, candidates, smtpConfigured, onClose, onSent }: {
  prefill: { prospect?: string; to?: string; subject?: string }
  candidates: ProspectLite[]; smtpConfigured: boolean; onClose: () => void; onSent: () => void
}) {
  const [channel, setChannel] = useState<MsgChannel>('email')
  const [direction, setDirection] = useState<MsgDirection>('sortant')
  const [prospectName, setProspectName] = useState(prefill.prospect ?? '')
  const [to, setTo] = useState(prefill.to ?? '')
  const [cc, setCc] = useState('')
  const [subject, setSubject] = useState(prefill.subject ?? '')
  const [body, setBody] = useState('')
  const [busy, setBusy] = useState(false)
  const [flash, setFlash] = useState('')
  const [mini, setMini] = useState(false)
  const bodyRef = useRef<HTMLTextAreaElement | null>(null)
  useEffect(() => { bodyRef.current?.focus() }, [])

  // Prospect connu → son adresse n'est pas dans ProspectLite ; on laisse l'utilisateur saisir.
  const submit = async () => {
    if (!body.trim()) { setFlash('Le message est vide.'); return }
    if (channel === 'email' && direction === 'sortant' && !to.trim()) { setFlash('Indiquez le destinataire.'); return }
    setBusy(true); setFlash('')
    const res = await sendMessage({ prospect: prospectName || null, direction, channel, to: to.trim() || undefined, cc: channel === 'email' && direction === 'sortant' ? (cc.trim() || undefined) : undefined, subject: subject.trim() || undefined, body })
    setBusy(false)
    if (!res.ok) { setFlash('Échec : ' + (res.error || 'erreur')); return }
    onSent()
    if (res.status === 'envoye' || res.status === 'recu' || channel === 'note') { onClose(); return }
    setFlash(res.status === 'brouillon' ? '✓ Enregistré en brouillon (e-mail non connecté).' : '⚠ Envoi échoué : ' + (res.error || '') + ' — enregistré, réessayable depuis la liste.')
  }

  const seg = (active: boolean): React.CSSProperties => ({ ...btn(), padding: '4px 10px', fontSize: '11.5px', background: active ? ACCENT : '#fff', color: active ? '#fff' : '#5C5950', borderColor: active ? ACCENT : 'rgba(35,34,32,.14)' })
  const bare: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '13.5px', color: '#232220', background: 'transparent', border: 'none', outline: 'none', padding: '10px 14px', borderBottom: '1px solid rgba(35,34,32,.08)' }

  return (
    <div className="crm-compose-win">
      <div onClick={() => setMini((v) => !v)} style={{ background: '#232220', color: '#fff', padding: '10px 14px', display: 'flex', alignItems: 'center', gap: 10, cursor: 'pointer' }}>
        <span style={{ flex: 1, fontSize: '13px', fontWeight: 600, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
          {channel === 'note' ? 'Nouvelle note' : subject.trim() ? subject : 'Nouveau message'}
        </span>
        <button onClick={(e) => { e.stopPropagation(); setMini((v) => !v) }} aria-label={mini ? 'Agrandir' : 'Réduire'}
          style={{ background: 'none', border: 'none', color: '#B8B2A8', fontSize: 15, cursor: 'pointer', lineHeight: 1, padding: '0 2px' }}>{mini ? '▢' : '—'}</button>
        <button onClick={(e) => { e.stopPropagation(); onClose() }} aria-label="Fermer"
          style={{ background: 'none', border: 'none', color: '#B8B2A8', fontSize: 17, cursor: 'pointer', lineHeight: 1, padding: '0 2px' }}>✕</button>
      </div>
      {!mini && (
        <div>
          <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', padding: '10px 14px 8px', borderBottom: '1px solid rgba(35,34,32,.08)', alignItems: 'center' }}>
            <button style={seg(channel === 'email')} onClick={() => setChannel('email')}>E-mail</button>
            <button style={seg(channel === 'note')} onClick={() => setChannel('note')}>Note interne</button>
            {channel === 'email' && (
              <>
                <span style={{ width: 1, height: 16, background: 'rgba(35,34,32,.12)' }} />
                <button style={seg(direction === 'sortant')} onClick={() => setDirection('sortant')}>Envoyé</button>
                <button style={seg(direction === 'entrant')} onClick={() => setDirection('entrant')}>Reçu (log)</button>
              </>
            )}
          </div>
          <input style={bare} list="crm-msg-prospects" value={prospectName} onChange={(e) => setProspectName(e.target.value)} placeholder="Prospect (fil de rattachement)" />
          <datalist id="crm-msg-prospects">{candidates.map((c) => <option key={c.name} value={c.name}>{c.zone}</option>)}</datalist>
          {channel === 'email' && (
            <>
              <input style={bare} type="email" value={to} onChange={(e) => setTo(e.target.value)} placeholder={direction === 'sortant' ? 'À : adresse@exemple.be' : 'De : adresse@exemple.be'} />
              {direction === 'sortant' && <input style={bare} value={cc} onChange={(e) => setCc(e.target.value)} placeholder="Cc : copies, séparées par des virgules (facultatif)" />}
              {direction === 'sortant' && (() => { const p = candidates.find((c) => c.name === prospectName); return p ? <div style={{ padding: '8px 12px 0' }}><BandeauLangue lang={p.lang} nom={p.name} textes={[subject, body]} onTraduit={([a, b]) => { setSubject(a); setBody(b) }} /></div> : null })()}
              <input style={bare} value={subject} onChange={(e) => setSubject(e.target.value)} placeholder="Objet" />
            </>
          )}
          <textarea ref={bodyRef} style={{ ...bare, minHeight: 150, resize: 'vertical', borderBottom: 'none' }} value={body} onChange={(e) => setBody(e.target.value)} placeholder={channel === 'note' ? 'Note interne (non envoyée)…' : 'Votre message…'} />
          {channel === 'email' && direction === 'sortant' && !smtpConfigured && (
            <div style={{ fontSize: '11.5px', color: '#8A847C', background: '#F9F8F5', borderTop: '1px solid rgba(35,34,32,.08)', padding: '8px 14px' }}>
              E-mail non connecté : enregistré comme brouillon. Configurez l'envoi via « ⚙ E-mail ».
            </div>
          )}
          <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '10px 14px', borderTop: '1px solid rgba(35,34,32,.08)' }}>
            <button style={{ ...primary, padding: '9px 22px', opacity: busy ? 0.6 : 1 }} disabled={busy} onClick={submit}>
              {busy ? '…' : channel === 'note' ? 'Enregistrer' : direction === 'sortant' ? (smtpConfigured ? 'Envoyer' : 'Enregistrer') : 'Enregistrer le reçu'}
            </button>
            <span style={{ flex: 1, fontSize: '12px', color: flash.startsWith('⚠') || flash.startsWith('Échec') ? '#9B2C2C' : '#1A6629', fontWeight: 500 }}>{flash}</span>
          </div>
        </div>
      )}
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
  // Actualisation automatique de la boîte (secondes).
  const [pollSec, setPollSec] = useState(String(settings.mailPollSeconds ?? 10))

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
    const p: Record<string, string | boolean | number> = { smtpHost: host.trim(), smtpPort: port.trim(), smtpSecure: secure, smtpUser: userName.trim(), smtpFrom: (from || userName).trim(), smtpFromName: fromName.trim(), imapEnabled, imapHost: imapHost.trim(), imapPort: imapPort.trim(), mailPollSeconds: Math.max(3, parseInt(pollSec, 10) || 10) }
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
      // « Envoyé » ne veut pas dire « arrivé » : on rend la réponse du serveur
      // (identifiant de file) et l'expéditeur réel, seules prises pour tracer
      // un message accepté puis jamais reçu.
      ? { ok: true, text: `Accepté par ${r.host || 'le serveur'} pour ${r.to || testTo}, expédié depuis ${r.from || '?'}.`
          + (r.reply ? ` Réponse : « ${r.reply} ».` : '')
          + (r.bcc && r.bcc.length ? ` Copie cachée : ${r.bcc.join(', ')}.` : '')
          + (r.html === false ? ' ⚠ Habillage HTML désactivé : les liens partiront en toutes lettres — activez-le dans Paramètres → E-mail pour lire « Ici notre formulaire ».' : '')
          + ' Si rien n\'arrive : regardez les indésirables, puis demandez à votre hébergeur de tracer ce message.' }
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

          {/* Actualisation automatique de la boîte */}
          <div style={{ borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 14 }}>
            <label style={label}>Actualisation automatique (secondes)</label>
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
              <input style={{ ...input, width: 110 }} type="number" min={3} max={3600} value={pollSec} onChange={(e) => setPollSec(e.target.value)} />
              <span style={{ fontSize: '11.5px', color: '#8A847C', lineHeight: 1.45, flex: 1, minWidth: 180 }}>La boîte se recharge et relève les nouveaux e-mails à cet intervalle (défaut&nbsp;: 10&nbsp;s, minimum 3&nbsp;s).</span>
            </div>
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
