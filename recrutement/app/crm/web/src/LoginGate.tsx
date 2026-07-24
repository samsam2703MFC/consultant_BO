import { useState } from 'react'
import { login, resetPassword, type CrmUser } from './api'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

const RESET_ERRORS: Record<string, string> = {
  bad_code: 'Code administrateur incorrect.',
  weak_password: 'Le mot de passe doit faire au moins 6 caractères.',
  user_not_found: 'Aucun compte consultant pour cet e-mail.',
}

/** Sign-in gate for the consultant space (CRM). Also lets a consultant set or
 *  reset their password inline, guarded by the admin code. */
export default function LoginGate({ onDone }: { onDone: (user: CrmUser) => void }) {
  const [mode, setMode] = useState<'login' | 'reset'>('login')
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [code, setCode] = useState('')
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  const [notice, setNotice] = useState('')

  const submitLogin = async (e: React.FormEvent) => {
    e.preventDefault()
    if (!email || !password) return
    setBusy(true); setErr('')
    const user = await login(email.trim(), password)
    if (user) { onDone(user); return }
    setErr('E-mail ou mot de passe incorrect.')
    setBusy(false)
    setPassword('')
  }

  const submitReset = async (e: React.FormEvent) => {
    e.preventDefault()
    if (!email || !password || !code) return
    setBusy(true); setErr('')
    const res = await resetPassword(email.trim(), password, code)
    setBusy(false)
    if (res.ok) {
      setMode('login'); setPassword(''); setCode('')
      setNotice('Mot de passe mis à jour — connectez-vous.')
      return
    }
    setErr(RESET_ERRORS[res.error ?? ''] ?? 'Impossible de mettre à jour le mot de passe.')
  }

  const switchMode = (m: 'login' | 'reset') => { setMode(m); setErr(''); setNotice(''); setPassword(''); setCode('') }

  const input: React.CSSProperties = {
    width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#232220',
    background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '12px 14px',
  }
  const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 8 }
  const linkBtn: React.CSSProperties = { background: 'none', border: 'none', cursor: 'pointer', fontSize: '12.5px', color: '#8A847C', fontFamily: FONT, textDecoration: 'underline', textUnderlineOffset: 3 }

  return (
    <div style={{ minHeight: '100vh', display: 'grid', placeItems: 'center', padding: 24, fontFamily: FONT, background: '#FCFBF8', color: '#232220', WebkitFontSmoothing: 'antialiased' }}>
      <div style={{ width: '100%', maxWidth: 400 }}>
        <div style={{ textAlign: 'center', marginBottom: 26 }}>
          <img src="img/logo.png" alt="L'Atelier By" style={{ height: 22, marginBottom: 18 }} />
          <div style={{ fontSize: '11px', letterSpacing: '.2em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600 }}>Espace consultant · CRM</div>
          <h1 style={{ fontWeight: 400, fontSize: '26px', letterSpacing: '-.02em', margin: '10px 0 0' }}>{mode === 'login' ? 'Connexion' : 'Définir un mot de passe'}</h1>
        </div>

        {mode === 'login' ? (
          <form onSubmit={submitLogin} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, padding: 28, boxShadow: '0 1px 2px rgba(28,59,46,.04),0 10px 30px -18px rgba(28,59,46,.3)' }}>
            {notice && <div style={{ fontSize: '12.5px', color: '#1A6629', background: '#E7F2EA', border: '1px solid rgba(26,102,41,.2)', borderRadius: 10, padding: '10px 12px', marginBottom: 16 }}>{notice}</div>}
            <label htmlFor="crm-email" style={label}>E-mail</label>
            <input id="crm-email" type="email" value={email} onChange={(e) => setEmail(e.target.value)} required autoFocus autoComplete="username" placeholder="vous@latelierby.be" style={{ ...input, marginBottom: 16 }} />
            <label htmlFor="crm-pw" style={label}>Mot de passe</label>
            <input id="crm-pw" type="password" value={password} onChange={(e) => setPassword(e.target.value)} required autoComplete="current-password" style={{ ...input, border: '1px solid ' + (err ? 'rgba(141,29,44,.5)' : 'rgba(35,34,32,.12)'), marginBottom: err ? 10 : 20 }} />
            {err && <div style={{ fontSize: '12.5px', color: ACCENT, marginBottom: 16 }}>{err}</div>}
            <button type="submit" disabled={busy} style={{ width: '100%', background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '13px', fontSize: '14px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', opacity: busy ? 0.7 : 1, fontFamily: FONT }}>
              {busy ? 'Connexion…' : 'Se connecter'}
            </button>
            <div style={{ textAlign: 'center', marginTop: 16 }}>
              <button type="button" onClick={() => switchMode('reset')} style={linkBtn}>Mot de passe oublié ou premier accès ?</button>
            </div>
          </form>
        ) : (
          <form onSubmit={submitReset} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, padding: 28, boxShadow: '0 1px 2px rgba(28,59,46,.04),0 10px 30px -18px rgba(28,59,46,.3)' }}>
            <label htmlFor="crm-remail" style={label}>E-mail du compte</label>
            <input id="crm-remail" type="email" value={email} onChange={(e) => setEmail(e.target.value)} required autoFocus autoComplete="username" placeholder="vous@latelierby.be" style={{ ...input, marginBottom: 16 }} />
            <label htmlFor="crm-npw" style={label}>Nouveau mot de passe</label>
            <input id="crm-npw" type="password" value={password} onChange={(e) => setPassword(e.target.value)} required minLength={6} autoComplete="new-password" placeholder="6 caractères minimum" style={{ ...input, marginBottom: 16 }} />
            <label htmlFor="crm-code" style={label}>Code administrateur</label>
            <input id="crm-code" type="password" value={code} onChange={(e) => setCode(e.target.value)} required autoComplete="off" style={{ ...input, border: '1px solid ' + (err ? 'rgba(141,29,44,.5)' : 'rgba(35,34,32,.12)'), marginBottom: 8 }} />
            <p style={{ fontSize: '11.5px', color: '#B8B2A8', margin: '0 0 ' + (err ? '10px' : '20px'), lineHeight: 1.45 }}>Fourni par votre administrateur — il autorise la modification du mot de passe.</p>
            {err && <div style={{ fontSize: '12.5px', color: ACCENT, marginBottom: 16 }}>{err}</div>}
            <button type="submit" disabled={busy} style={{ width: '100%', background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '13px', fontSize: '14px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', opacity: busy ? 0.7 : 1, fontFamily: FONT }}>
              {busy ? 'Enregistrement…' : 'Définir le mot de passe'}
            </button>
            <div style={{ textAlign: 'center', marginTop: 16 }}>
              <button type="button" onClick={() => switchMode('login')} style={linkBtn}>← Retour à la connexion</button>
            </div>
          </form>
        )}

        <p style={{ textAlign: 'center', fontSize: '11.5px', color: '#B8B2A8', margin: '18px auto 0', maxWidth: '36ch', lineHeight: 1.5 }}>
          Espace réservé à l'équipe. Votre compte consultant est créé par un administrateur.
        </p>
      </div>
    </div>
  )
}
