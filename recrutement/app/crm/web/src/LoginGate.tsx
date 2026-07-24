import { useState } from 'react'
import { login } from './api'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

/** Password gate for the consultant space (CRM). Calls onDone() once the
 *  shared password has been accepted and a session established. */
export default function LoginGate({ onDone }: { onDone: () => void }) {
  const [password, setPassword] = useState('')
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')

  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    if (!password) return
    setBusy(true); setErr('')
    const ok = await login(password)
    if (ok) { onDone(); return }
    setErr('Mot de passe incorrect.')
    setBusy(false)
    setPassword('')
  }

  return (
    <div style={{ minHeight: '100vh', display: 'grid', placeItems: 'center', padding: 24, fontFamily: FONT, background: '#FCFBF8', color: '#232220', WebkitFontSmoothing: 'antialiased' }}>
      <div style={{ width: '100%', maxWidth: 400 }}>
        <div style={{ textAlign: 'center', marginBottom: 26 }}>
          <img src="img/logo.png" alt="L'Atelier By" style={{ height: 22, marginBottom: 18 }} />
          <div style={{ fontSize: '11px', letterSpacing: '.2em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600 }}>Espace consultant · CRM</div>
          <h1 style={{ fontWeight: 400, fontSize: '26px', letterSpacing: '-.02em', margin: '10px 0 0' }}>Accès réservé</h1>
        </div>
        <form onSubmit={submit} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, padding: 28, boxShadow: '0 1px 2px rgba(28,59,46,.04),0 10px 30px -18px rgba(28,59,46,.3)' }}>
          <label htmlFor="crm-pw" style={{ display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 8 }}>Mot de passe</label>
          <input
            id="crm-pw"
            type="password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            required
            autoFocus
            autoComplete="current-password"
            style={{ width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#232220', background: '#F9F8F5', border: '1px solid ' + (err ? 'rgba(141,29,44,.5)' : 'rgba(35,34,32,.12)'), borderRadius: 10, padding: '12px 14px', marginBottom: err ? 10 : 20 }}
          />
          {err && <div style={{ fontSize: '12.5px', color: ACCENT, marginBottom: 16 }}>{err}</div>}
          <button type="submit" disabled={busy} style={{ width: '100%', background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '13px', fontSize: '14px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', opacity: busy ? 0.7 : 1, fontFamily: FONT }}>
            {busy ? 'Vérification…' : 'Accéder au CRM'}
          </button>
        </form>
        <p style={{ textAlign: 'center', fontSize: '11.5px', color: '#B8B2A8', margin: '18px auto 0', maxWidth: '36ch', lineHeight: 1.5 }}>
          Espace réservé à l'équipe. Le mot de passe vous est communiqué par l'administrateur.
        </p>
      </div>
    </div>
  )
}
