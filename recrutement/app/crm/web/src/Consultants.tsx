import { useEffect, useMemo, useState } from 'react'
import { listUsers, createUser, updateUser, listAudit, type AdminUser, type AuditEntry, type AiSettings, type CrmUser } from './api'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"
const card: React.CSSProperties = { background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '18px 20px' }
const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 6 }
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#232220', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '10px 12px' }
const btn: React.CSSProperties = { background: '#fff', border: '1px solid rgba(35,34,32,.14)', color: '#5C5950', borderRadius: 8, padding: '8px 14px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }
const primary: React.CSSProperties = { background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '10px 18px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }
const eyebrow: React.CSSProperties = { fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: 0 }

const ACTION_LABELS: Record<string, string> = {
  login: 'Connexion', logout: 'Déconnexion',
  candidate_created: 'Candidat créé', state_saved: 'Modification du CRM',
  email_sent: 'E-mail envoyé', note_added: 'Note ajoutée',
  appointment_saved: 'Rendez-vous créé', appointment_updated: 'Rendez-vous modifié',
  document_saved: 'Document enregistré',
  user_created: 'Consultant créé', user_updated: 'Consultant modifié',
}
const ERR_LABELS: Record<string, string> = {
  email_invalid: 'E-mail invalide.', email_exists: 'Cet e-mail a déjà un compte.',
  name_required: 'Le nom est requis.', weak_password: 'Mot de passe trop court (min. 10 caractères).',
  forbidden: 'Réservé aux administrateurs.', network: 'Réseau indisponible.',
}
const errText = (e?: string) => (e ? (ERR_LABELS[e] || e) : '')
const fmtDT = (s: string) => { if (!s) return '—'; try { return new Date(s.replace(' ', 'T')).toLocaleString('fr-BE', { day: '2-digit', month: 'short', year: '2-digit', hour: '2-digit', minute: '2-digit' }) } catch { return s } }

export default function Consultants({ settings, user }: { settings: AiSettings; user: CrmUser | null }) {
  const [users, setUsers] = useState<AdminUser[]>([])
  const [audit, setAudit] = useState<AuditEntry[]>([])
  const [loading, setLoading] = useState(true)
  const [auditUser, setAuditUser] = useState<string>('all')

  const reloadUsers = () => listUsers().then(setUsers)
  const reloadAudit = () => listAudit({ limit: 250, user: auditUser !== 'all' ? Number(auditUser) : undefined }).then(setAudit)
  useEffect(() => { Promise.all([listUsers().then(setUsers), listAudit({ limit: 250 }).then(setAudit)]).finally(() => setLoading(false)) }, [])
  useEffect(() => { reloadAudit() /* eslint-disable-line react-hooks/exhaustive-deps */ }, [auditUser])

  const brandFrom = settings.smtpFrom || settings.recruiterEmail || 'franchise@atelierby.be'

  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
      {/* Distinction adresse marque ↔ consultant connecté */}
      <div style={{ ...card, background: '#F9F8F5', display: 'flex', gap: 12, alignItems: 'flex-start' }}>
        <span style={{ flex: '0 0 auto', fontSize: 20 }}>📮</span>
        <div style={{ fontSize: '12.5px', lineHeight: 1.55, color: '#5C5950' }}>
          Les e-mails partent tous de l'adresse générique de la marque <b style={{ color: '#232220' }}>{brandFrom}</b>, mais chaque action est <b>tracée au nom du consultant réellement connecté</b>. Vous êtes connecté en tant que <b style={{ color: ACCENT }}>{user?.name || '—'}</b>{user?.role === 'admin' ? ' (administrateur)' : ''} — toutes vos actions apparaissent dans le journal ci-dessous.
        </div>
      </div>

      <ConsultantsBlock users={users} me={user} onChanged={reloadUsers} loading={loading} />
      <AuditBlock audit={audit} users={users} auditUser={auditUser} setAuditUser={setAuditUser} onRefresh={reloadAudit} loading={loading} />
    </div>
  )
}

/* ---------------- Gestion des consultants ---------------- */
function ConsultantsBlock({ users, me, onChanged, loading }: { users: AdminUser[]; me: CrmUser | null; onChanged: () => void; loading: boolean }) {
  const [adding, setAdding] = useState(false)
  return (
    <div style={card}>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, marginBottom: 14 }}>
        <div>
          <p style={eyebrow}>Accès</p>
          <h3 style={{ fontSize: '17px', fontWeight: 600, margin: '2px 0 0', color: '#232220' }}>Consultants ({users.filter((u) => u.active).length} actifs)</h3>
        </div>
        <button style={primary} onClick={() => setAdding((v) => !v)}>{adding ? 'Fermer' : '+ Consultant'}</button>
      </div>
      {loading && <p style={{ fontSize: '12.5px', color: '#B8B2A8' }}>Chargement…</p>}
      <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
        {users.map((u) => <ConsultantRow key={u.id} u={u} isMe={me?.email === u.email} onChanged={onChanged} />)}
      </div>
      {adding && <AddConsultant onDone={() => { setAdding(false); onChanged() }} />}
    </div>
  )
}

function ConsultantRow({ u, isMe, onChanged }: { u: AdminUser; isMe: boolean; onChanged: () => void }) {
  const [busy, setBusy] = useState(false)
  const [pwOpen, setPwOpen] = useState(false)
  const [pw, setPw] = useState('')
  const [msg, setMsg] = useState('')
  const patch = async (data: Partial<{ role: string; active: boolean; password: string }>) => {
    setBusy(true); setMsg('')
    const r = await updateUser(u.id, data)
    setBusy(false)
    if (r.user) { onChanged(); if (data.password !== undefined) { setPw(''); setPwOpen(false); setMsg('Mot de passe changé ✓') } } else setMsg(errText(r.error))
  }
  return (
    <div style={{ border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '12px 14px', opacity: u.active ? 1 : 0.6 }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
        <span style={{ width: 34, height: 34, flex: '0 0 auto', borderRadius: '50%', background: u.role === 'admin' ? '#F9EEF0' : '#F1ECE4', color: u.role === 'admin' ? ACCENT : '#5C5950', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 12, fontWeight: 700 }}>{(u.name || u.email).slice(0, 2).toUpperCase()}</span>
        <div style={{ flex: 1, minWidth: 140 }}>
          <div style={{ fontSize: '14px', fontWeight: 600, color: '#232220' }}>{u.name}{isMe && <span style={{ fontSize: 10.5, color: ACCENT, fontWeight: 600 }}> · vous</span>}</div>
          <div style={{ fontSize: '11.5px', color: '#8A847C' }}>{u.email} · dernière connexion {fmtDT(u.lastLoginAt)}</div>
        </div>
        <select value={u.role} disabled={busy || isMe} onChange={(e) => patch({ role: e.target.value })} style={{ ...input, width: 130, appearance: 'auto', opacity: isMe ? 0.6 : 1 }} title={isMe ? 'Vous ne pouvez pas changer votre propre rôle' : ''}>
          <option value="consultant">Consultant</option>
          <option value="admin">Administrateur</option>
        </select>
        <button style={{ ...btn, color: u.active ? '#9B2C2C' : '#1A6629', opacity: isMe ? 0.5 : 1 }} disabled={busy || isMe} onClick={() => patch({ active: !u.active })} title={isMe ? 'Vous ne pouvez pas vous désactiver' : ''}>{u.active ? 'Désactiver' : 'Réactiver'}</button>
        <button style={btn} disabled={busy} onClick={() => setPwOpen((v) => !v)}>Mot de passe</button>
      </div>
      {pwOpen && (
        <div style={{ display: 'flex', gap: 8, marginTop: 10, alignItems: 'center', flexWrap: 'wrap' }}>
          <input type="password" style={{ ...input, flex: 1, minWidth: 160 }} value={pw} onChange={(e) => setPw(e.target.value)} placeholder="Nouveau mot de passe (min. 10)" />
          <button style={primary} disabled={busy || pw.length < 6} onClick={() => patch({ password: pw })}>Définir</button>
        </div>
      )}
      {msg && <div style={{ fontSize: '11.5px', marginTop: 6, color: msg.includes('✓') ? '#1A6629' : '#9B2C2C' }}>{msg}</div>}
    </div>
  )
}

function AddConsultant({ onDone }: { onDone: () => void }) {
  const [email, setEmail] = useState('')
  const [name, setName] = useState('')
  const [role, setRole] = useState('consultant')
  const [pw, setPw] = useState('')
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  const submit = async () => {
    setBusy(true); setErr('')
    const r = await createUser({ email: email.trim(), name: name.trim(), role, password: pw })
    setBusy(false)
    if (r.user) onDone(); else setErr(errText(r.error))
  }
  return (
    <div style={{ marginTop: 14, paddingTop: 14, borderTop: '1px solid rgba(35,34,32,.1)' }}>
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(160px, 1fr))', gap: 10 }}>
        <div><label style={label}>Nom</label><input style={input} value={name} onChange={(e) => setName(e.target.value)} placeholder="Marie Dupont" /></div>
        <div><label style={label}>E-mail</label><input type="email" style={input} value={email} onChange={(e) => setEmail(e.target.value)} placeholder="marie@atelierby.be" /></div>
        <div><label style={label}>Rôle</label><select style={{ ...input, appearance: 'auto' }} value={role} onChange={(e) => setRole(e.target.value)}><option value="consultant">Consultant</option><option value="admin">Administrateur</option></select></div>
        <div><label style={label}>Mot de passe</label><input type="password" style={input} value={pw} onChange={(e) => setPw(e.target.value)} placeholder="min. 10 caractères" /></div>
      </div>
      {err && <div style={{ fontSize: '12.5px', color: '#9B2C2C', fontWeight: 500, marginTop: 8 }}>⚠ {err}</div>}
      <div style={{ display: 'flex', justifyContent: 'flex-end', marginTop: 12 }}>
        <button style={{ ...primary, opacity: busy || !email || !name || pw.length < 6 ? 0.6 : 1 }} disabled={busy || !email || !name || pw.length < 6} onClick={submit}>{busy ? 'Création…' : 'Créer le consultant'}</button>
      </div>
    </div>
  )
}

/* ---------------- Journal d'activité (audit) ---------------- */
function AuditBlock({ audit, users, auditUser, setAuditUser, onRefresh, loading }: {
  audit: AuditEntry[]; users: AdminUser[]; auditUser: string; setAuditUser: (v: string) => void; onRefresh: () => void; loading: boolean
}) {
  const actionColor = (a: string) => a === 'login' || a === 'logout' ? '#6b4420' : a.startsWith('user_') ? '#4B3F7A' : a === 'email_sent' ? '#2E5E8C' : a.startsWith('appointment') ? '#3F5B4C' : ACCENT
  const detailText = useMemo(() => (e: AuditEntry) => {
    if (!e.detail) return ''
    try { const d = JSON.parse(e.detail); return Object.entries(d).filter(([, v]) => v !== '' && v !== null && v !== false).map(([k, v]) => `${k}: ${v}`).join(' · ') } catch { return e.detail }
  }, [])
  return (
    <div style={card}>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, marginBottom: 14, flexWrap: 'wrap' }}>
        <div>
          <p style={eyebrow}>Traçabilité</p>
          <h3 style={{ fontSize: '17px', fontWeight: 600, margin: '2px 0 0', color: '#232220' }}>Journal d'activité</h3>
        </div>
        <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
          <select value={auditUser} onChange={(e) => setAuditUser(e.target.value)} style={{ ...input, width: 180, appearance: 'auto' }}>
            <option value="all">Tous les consultants</option>
            {users.map((u) => <option key={u.id} value={String(u.id)}>{u.name}</option>)}
          </select>
          <button style={btn} onClick={onRefresh}>↻ Actualiser</button>
        </div>
      </div>
      <p style={{ fontSize: '11.5px', color: '#8A847C', margin: '0 0 12px', lineHeight: 1.5 }}>Chaque action (e-mail, note, rendez-vous, document, modification, connexion…) est enregistrée avec son auteur, la date/heure et la session. Cette table est aussi la fondation de la traçabilité des futurs modules.</p>
      {loading ? <p style={{ fontSize: '12.5px', color: '#B8B2A8' }}>Chargement…</p> : audit.length === 0 ? (
        <p style={{ fontSize: '12.5px', color: '#B8B2A8', padding: '8px 0' }}>Aucune action enregistrée pour l'instant.</p>
      ) : (
        <div style={{ display: 'flex', flexDirection: 'column', gap: 2, maxHeight: 460, overflowY: 'auto' }}>
          {audit.map((e) => (
            <div key={e.id} style={{ display: 'flex', alignItems: 'baseline', gap: 12, padding: '8px 4px', borderBottom: '1px solid rgba(35,34,32,.06)' }}>
              <span style={{ flex: '0 0 auto', width: 96, fontSize: '11px', color: '#8A847C' }}>{fmtDT(e.createdAt)}</span>
              <span style={{ flex: '0 0 auto', minWidth: 120, fontSize: '12px', fontWeight: 600, color: actionColor(e.action) }}>{ACTION_LABELS[e.action] || e.action}</span>
              <span style={{ flex: 1, minWidth: 0, fontSize: '12px', color: '#3A3833' }}>
                <b style={{ fontWeight: 600 }}>{e.userName || '—'}</b>
                {e.entityRef && <span style={{ color: '#5C5950' }}> → {e.entityRef}</span>}
                {detailText(e) && <span style={{ color: '#B8B2A8' }}> · {detailText(e)}</span>}
              </span>
            </div>
          ))}
        </div>
      )}
    </div>
  )
}
