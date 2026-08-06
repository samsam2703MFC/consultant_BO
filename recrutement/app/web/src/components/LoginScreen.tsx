import { useState } from 'react'
import { api } from '../lib/api'
import { RUBY, INK, MUT, FONT } from '../lib/theme'

/**
 * Connexion à l'espace candidat.
 *
 * « Mot de passe oublié / pas encore de mot de passe ? » : le candidat demande
 * un code (envoyé à son adresse), puis choisit son mot de passe — le premier
 * e-mail du parcours contient le lien direct vers cette page, la demande de
 * mot de passe se fait donc entièrement ici, sans intervention du consultant.
 */
export default function LoginScreen({ onDone }: { onDone: () => void }) {
  const [mode, setMode] = useState<'login' | 'forgot' | 'reset'>('login')
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [code, setCode] = useState('')
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  const [info, setInfo] = useState('')

  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    setBusy(true); setErr('')
    try {
      if (mode === 'login') {
        await api.login(email.trim(), password)
        onDone()
        return
      }
      if (mode === 'forgot') {
        const r = await api.forgotPassword(email.trim())
        setInfo(r.message || 'Si un compte existe pour cette adresse, un code vient de lui être envoyé.')
        setPassword('')
        setMode('reset')
        setBusy(false)
        return
      }
      // reset : code + nouveau mot de passe → connecté dans la foulée.
      await api.resetPassword(email.trim(), code.trim(), password)
      onDone()
    } catch (ex) {
      const detail = (ex as { detail?: { error?: string } }).detail
      if (mode === 'login') setErr('E-mail ou mot de passe incorrect.')
      else if (detail?.error === 'weak_password') setErr('Choisissez un mot de passe d\'au moins 8 caractères.')
      else if (mode === 'reset') setErr('Code incorrect ou expiré — vérifiez le code reçu par e-mail, ou redemandez-en un.')
      else setErr('Une erreur est survenue. Réessayez dans un instant.')
      setBusy(false)
    }
  }

  const input: React.CSSProperties = {
    width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: INK,
    background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '12px 14px',
  }
  const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 8 }
  const linkBtn: React.CSSProperties = { background: 'none', border: 'none', padding: 0, fontFamily: FONT, fontSize: '12.5px', color: RUBY, fontWeight: 600, cursor: 'pointer', textDecoration: 'underline', textUnderlineOffset: 3 }

  const title = mode === 'login' ? 'Connexion à votre espace'
    : mode === 'forgot' ? 'Demander un mot de passe'
    : 'Choisissez votre mot de passe'

  return (
    <div style={{ minHeight: '100vh', display: 'grid', placeItems: 'center', padding: 24, fontFamily: FONT, background: '#FCFBF8' }}>
      <div style={{ width: '100%', maxWidth: 400 }}>
        <div style={{ textAlign: 'center', marginBottom: 26 }}>
          <img src="img/logo.png" alt="L'Atelier By" style={{ height: 22, marginBottom: 18 }} />
          <div style={{ fontSize: '11px', letterSpacing: '.2em', textTransform: 'uppercase', color: MUT, fontWeight: 600 }}>Espace candidat</div>
          <h1 style={{ fontWeight: 400, fontSize: '26px', letterSpacing: '-.02em', margin: '10px 0 0' }}>{title}</h1>
        </div>
        <form onSubmit={submit} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, padding: 28, boxShadow: '0 1px 2px rgba(28,59,46,.04),0 10px 30px -18px rgba(28,59,46,.3)' }}>
          {mode === 'forgot' && (
            <p style={{ fontSize: '13px', color: MUT, lineHeight: 1.55, margin: '0 0 16px' }}>
              Indiquez l'adresse e-mail de votre candidature : vous recevrez un code pour choisir votre mot de passe.
            </p>
          )}
          {mode === 'reset' && info && (
            <p style={{ fontSize: '12.5px', color: '#1A6629', fontWeight: 600, lineHeight: 1.5, margin: '0 0 16px' }}>{info}</p>
          )}

          <label style={label}>E-mail</label>
          <input type="email" value={email} onChange={(e) => setEmail(e.target.value)} required autoComplete="email" placeholder="vous@exemple.be" style={{ ...input, marginBottom: 16 }} />

          {mode === 'reset' && (<>
            <label style={label}>Code reçu par e-mail</label>
            <input value={code} onChange={(e) => setCode(e.target.value.toUpperCase())} required autoComplete="one-time-code" placeholder="ex. K7PMQ2WX" maxLength={12}
              style={{ ...input, marginBottom: 16, letterSpacing: '.14em', fontWeight: 600 }} />
          </>)}

          {mode !== 'forgot' && (<>
            <label style={label}>{mode === 'reset' ? 'Nouveau mot de passe (8 caractères min.)' : 'Mot de passe'}</label>
            <input type="password" value={password} onChange={(e) => setPassword(e.target.value)} required minLength={mode === 'reset' ? 8 : undefined}
              autoComplete={mode === 'reset' ? 'new-password' : 'current-password'} style={{ ...input, marginBottom: err ? 10 : 20 }} />
          </>)}

          {err && <div style={{ fontSize: '12.5px', color: RUBY, marginBottom: 16 }}>{err}</div>}
          <button type="submit" disabled={busy} style={{ width: '100%', background: RUBY, color: '#fff', border: 'none', borderRadius: 999, padding: '13px', fontSize: '14px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', opacity: busy ? 0.7 : 1, fontFamily: FONT }}>
            {busy ? 'Un instant…' : mode === 'login' ? 'Se connecter' : mode === 'forgot' ? 'Recevoir mon code' : 'Valider et me connecter'}
          </button>

          <div style={{ textAlign: 'center', marginTop: 16 }}>
            {mode === 'login' && (
              <button type="button" style={linkBtn} onClick={() => { setErr(''); setMode('forgot') }}>
                Mot de passe oublié ou pas encore de mot de passe ?
              </button>
            )}
            {mode === 'forgot' && (
              <button type="button" style={linkBtn} onClick={() => { setErr(''); setMode('login') }}>← Retour à la connexion</button>
            )}
            {mode === 'reset' && (
              <button type="button" style={linkBtn} onClick={() => { setErr(''); setMode('forgot') }}>Je n'ai pas reçu de code — recommencer</button>
            )}
          </div>
        </form>
        {mode === 'login' && (
          <p style={{ textAlign: 'center', fontSize: '11.5px', color: '#B8B2A8', margin: '18px auto 0', maxWidth: '34ch', lineHeight: 1.5 }}>
            Vous venez d'envoyer le formulaire franchise ? Utilisez l'e-mail et le mot de passe temporaire qui vous ont été communiqués.
          </p>
        )}
        <div style={{ borderTop: '1px solid rgba(35,34,32,.08)', marginTop: 20, paddingTop: 16, textAlign: 'center' }}>
          <a href="/crm/" style={{ fontSize: '12.5px', color: MUT, fontFamily: FONT, textDecoration: 'none' }}>
            Vous êtes consultant ? <b style={{ color: RUBY, fontWeight: 600 }}>Espace consultant →</b>
          </a>
        </div>
      </div>
    </div>
  )
}
