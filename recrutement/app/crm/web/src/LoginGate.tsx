import { useState } from 'react'
import { login, requestPasswordCode, resetPassword, type CrmUser } from './api'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

const RESET_ERRORS: Record<string, string> = {
  weak_password: 'Le mot de passe doit faire au moins 10 caractères.',
  // Volontairement identique pour un code faux, expiré, déjà utilisé ou une
  // adresse inconnue : le message ne doit rien apprendre sur les comptes.
  bad_code: 'Code incorrect ou expiré. Demandez-en un nouveau ci-dessous.',
  network: 'Connexion impossible — réessayez.',
}

/** Sign-in gate for the consultant space (CRM).
 *
 *  Mot de passe oublié : le serveur envoie un code à usage unique sur la boîte
 *  du consultant, qui le recopie ici avec son nouveau mot de passe. Auparavant
 *  il suffisait de connaître l'adresse d'un collègue pour prendre son compte. */
export default function LoginGate({ onDone }: { onDone: (user: CrmUser) => void }) {
  const [mode, setMode] = useState<'login' | 'ask' | 'reset'>('login')
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [code, setCode] = useState('')
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  const [info, setInfo] = useState('')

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

  const submitAsk = async (e: React.FormEvent) => {
    e.preventDefault()
    if (!email) return
    setBusy(true); setErr(''); setInfo('')
    const r = await requestPasswordCode(email.trim())
    setBusy(false)
    if (!r.ok) { setErr('Connexion impossible — réessayez.'); return }
    setInfo(r.message || "Si un compte consultant existe pour cette adresse, un code vient de lui être envoyé.")
    setMode('reset')
  }

  const submitReset = async (e: React.FormEvent) => {
    e.preventDefault()
    if (!email || !code || !password) return
    setBusy(true); setErr('')
    const res = await resetPassword(email.trim(), code.trim(), password)
    if (res.ok && res.user) { onDone(res.user); return } // mot de passe changé → connecté
    setBusy(false)
    setErr(RESET_ERRORS[res.error ?? ''] ?? 'Impossible de mettre à jour le mot de passe.')
  }

  const switchMode = (m: 'login' | 'ask' | 'reset') => {
    setMode(m); setErr(''); setPassword('')
    if (m !== 'reset') { setCode(''); setInfo('') }
  }

  const input: React.CSSProperties = {
    width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#232220',
    background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '12px 14px',
  }
  const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 8 }
  const linkBtn: React.CSSProperties = { background: 'none', border: 'none', cursor: 'pointer', fontSize: '12.5px', color: '#8A847C', fontFamily: FONT, textDecoration: 'underline', textUnderlineOffset: 3 }
  const card: React.CSSProperties = { background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, padding: 28, boxShadow: '0 1px 2px rgba(28,59,46,.04),0 10px 30px -18px rgba(28,59,46,.3)' }
  const cta: React.CSSProperties = { width: '100%', background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '13px', fontSize: '14px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', opacity: busy ? 0.7 : 1, fontFamily: FONT }
  const errLine = <div style={{ fontSize: '12.5px', color: ACCENT, marginBottom: 16, lineHeight: 1.4 }}>{err}</div>
  const title = mode === 'login' ? 'Connexion' : mode === 'ask' ? 'Mot de passe oublié' : 'Nouveau mot de passe'

  return (
    <div style={{ minHeight: '100vh', display: 'grid', placeItems: 'center', padding: 24, fontFamily: FONT, background: '#FCFBF8', color: '#232220', WebkitFontSmoothing: 'antialiased' }}>
      <div style={{ width: '100%', maxWidth: 400 }}>
        <div style={{ textAlign: 'center', marginBottom: 26 }}>
          <img src="img/logo.png" alt="L'Atelier By" style={{ height: 22, marginBottom: 18 }} />
          <div style={{ fontSize: '11px', letterSpacing: '.2em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600 }}>Espace consultant · CRM</div>
          <h1 style={{ fontWeight: 400, fontSize: '26px', letterSpacing: '-.02em', margin: '10px 0 0' }}>{title}</h1>
        </div>

        {mode === 'login' && (
          <form onSubmit={submitLogin} style={card}>
            <label htmlFor="crm-email" style={label}>E-mail</label>
            <input id="crm-email" type="email" value={email} onChange={(e) => setEmail(e.target.value)} required autoFocus autoComplete="username" placeholder="vous@latelierby.be" style={{ ...input, marginBottom: 16 }} />
            <label htmlFor="crm-pw" style={label}>Mot de passe</label>
            <input id="crm-pw" type="password" value={password} onChange={(e) => setPassword(e.target.value)} required autoComplete="current-password" style={{ ...input, border: '1px solid ' + (err ? 'rgba(141,29,44,.5)' : 'rgba(35,34,32,.12)'), marginBottom: err ? 10 : 20 }} />
            {err && errLine}
            <button type="submit" disabled={busy} style={cta}>{busy ? 'Connexion…' : 'Se connecter'}</button>
            <div style={{ textAlign: 'center', marginTop: 16 }}>
              <button type="button" onClick={() => switchMode('ask')} style={linkBtn}>Mot de passe oublié ?</button>
            </div>
          </form>
        )}

        {mode === 'ask' && (
          <form onSubmit={submitAsk} style={card}>
            <p style={{ fontSize: '13px', lineHeight: 1.55, color: '#5C5950', margin: '0 0 18px' }}>
              Indiquez l'adresse de votre compte consultant. Nous vous y envoyons un code à usage unique, valable 30 minutes.
            </p>
            <label htmlFor="crm-remail" style={label}>E-mail du compte</label>
            <input id="crm-remail" type="email" value={email} onChange={(e) => setEmail(e.target.value)} required autoFocus autoComplete="username" placeholder="vous@latelierby.be" style={{ ...input, marginBottom: err ? 10 : 20 }} />
            {err && errLine}
            <button type="submit" disabled={busy} style={cta}>{busy ? 'Envoi…' : 'Recevoir un code'}</button>
            <div style={{ textAlign: 'center', marginTop: 16 }}>
              <button type="button" onClick={() => switchMode('login')} style={linkBtn}>← Retour à la connexion</button>
            </div>
          </form>
        )}

        {mode === 'reset' && (
          <form onSubmit={submitReset} style={card}>
            {info && (
              <p style={{ fontSize: '13px', lineHeight: 1.55, color: '#5C5950', background: '#F7F5F1', border: '1px solid rgba(35,34,32,.1)', borderRadius: 10, padding: '11px 13px', margin: '0 0 18px' }}>{info}</p>
            )}
            <label htmlFor="crm-code" style={label}>Code reçu par e-mail</label>
            <input id="crm-code" value={code} onChange={(e) => setCode(e.target.value.toUpperCase())} required autoFocus inputMode="text" autoComplete="one-time-code" maxLength={8} placeholder="ABCD2345" style={{ ...input, marginBottom: 16, letterSpacing: '.22em', fontFamily: 'ui-monospace,SFMono-Regular,Menlo,monospace' }} />
            <label htmlFor="crm-npw" style={label}>Nouveau mot de passe</label>
            <input id="crm-npw" type="password" value={password} onChange={(e) => setPassword(e.target.value)} required minLength={10} autoComplete="new-password" placeholder="10 caractères minimum" style={{ ...input, border: '1px solid ' + (err ? 'rgba(141,29,44,.5)' : 'rgba(35,34,32,.12)'), marginBottom: err ? 10 : 20 }} />
            {err && errLine}
            <button type="submit" disabled={busy} style={cta}>{busy ? 'Enregistrement…' : 'Définir et se connecter'}</button>
            <div style={{ display: 'flex', justifyContent: 'center', gap: 16, marginTop: 16 }}>
              <button type="button" onClick={() => switchMode('ask')} style={linkBtn}>Renvoyer un code</button>
              <button type="button" onClick={() => switchMode('login')} style={linkBtn}>← Connexion</button>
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
