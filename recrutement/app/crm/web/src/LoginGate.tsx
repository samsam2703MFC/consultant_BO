import { useState } from 'react'
import { login, type CrmUser } from './api'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

/** Sign-in gate for the consultant space (CRM). Calls onDone(user) once a
 *  consultant account has been authenticated and a session established. */
export default function LoginGate({ onDone }: { onDone: (user: CrmUser) => void }) {
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')

  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    if (!email || !password) return
    setBusy(true); setErr('')
    const user = await login(email.trim(), password)
    if (user) { onDone(user); return }
    setErr('E-mail ou mot de passe incorrect.')
    setBusy(false)
    setPassword('')
  }

  const input: React.CSSProperties = {
    width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#232220',
    background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '12px 14px',
  }

  return (
    <div style={{ minHeight: '100vh', display: 'grid', placeItems: 'center', padding: 24, fontFamily: FONT, background: '#FCFBF8', color: '#232220', WebkitFontSmoothing: 'antialiased' }}>
      <div style={{ width: '100%', maxWidth: 400 }}>
        <div style={{ textAlign: 'center', marginBottom: 26 }}>
          <img src="img/logo.png" alt="L'Atelier By" style={{ height: 22, marginBottom: 18 }} />
          <div style={{ fontSize: '11px', letterSpacing: '.2em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600 }}>Espace consultant · CRM</div>
          <h1 style={{ fontWeight: 400, fontSize: '26px', letterSpacing: '-.02em', margin: '10px 0 0' }}>Connexion</h1>
        </div>
        <form onSubmit={submit} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, padding: 28, boxShadow: '0 1px 2px rgba(28,59,46,.04),0 10px 30px -18px rgba(28,59,46,.3)' }}>
          <label htmlFor="crm-email" style={{ display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 8 }}>E-mail</label>
          <input id="crm-email" type="email" value={email} onChange={(e) => setEmail(e.target.value)} required autoFocus autoComplete="username" placeholder="vous@latelierby.be" style={{ ...input, marginBottom: 16 }} />
          <label htmlFor="crm-pw" style={{ display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 8 }}>Mot de passe</label>
          <input id="crm-pw" type="password" value={password} onChange={(e) => setPassword(e.target.value)} required autoComplete="current-password" style={{ ...input, border: '1px solid ' + (err ? 'rgba(141,29,44,.5)' : 'rgba(35,34,32,.12)'), marginBottom: err ? 10 : 20 }} />
          {err && <div style={{ fontSize: '12.5px', color: ACCENT, marginBottom: 16 }}>{err}</div>}
          <button type="submit" disabled={busy} style={{ width: '100%', background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '13px', fontSize: '14px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', opacity: busy ? 0.7 : 1, fontFamily: FONT }}>
            {busy ? 'Connexion…' : 'Se connecter'}
          </button>
        </form>
        <p style={{ textAlign: 'center', fontSize: '11.5px', color: '#B8B2A8', margin: '18px auto 0', maxWidth: '36ch', lineHeight: 1.5 }}>
          Espace réservé à l'équipe. Votre compte consultant est créé par un administrateur.
        </p>
      </div>
    </div>
  )
}
