import { useState } from 'react'
import { api } from '../lib/api'
import { RUBY, INK, MUT, FONT } from '../lib/theme'
import { markPreLoginChoice, setLang, useT } from '../lib/i18n'
import LangSwitch from './LangSwitch'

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
  // Avant connexion : langue mémorisée sur l'appareil, sinon celle du
  // navigateur. Le choix ici n'est retenu que localement — la fiche du
  // candidat prend le relais une fois connecté.
  const T = useT()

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
        setInfo(r.message || T.forgotSent)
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
      if (mode === 'login') setErr(T.errLogin)
      else if (detail?.error === 'weak_password') setErr(T.errWeak)
      else if (mode === 'reset') setErr(T.errCode)
      else setErr(T.errGeneric)
      setBusy(false)
    }
  }

  const input: React.CSSProperties = {
    width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: INK,
    background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '12px 14px',
  }
  const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 8 }
  const linkBtn: React.CSSProperties = { background: 'none', border: 'none', padding: 0, fontFamily: FONT, fontSize: '12.5px', color: RUBY, fontWeight: 600, cursor: 'pointer', textDecoration: 'underline', textUnderlineOffset: 3 }

  const title = mode === 'login' ? T.titleLogin
    : mode === 'forgot' ? T.titleForgot
    : T.titleReset

  return (
    <div style={{ minHeight: '100vh', display: 'grid', placeItems: 'center', padding: 24, fontFamily: FONT, background: '#FCFBF8' }}>
      <div style={{ width: '100%', maxWidth: 400 }}>
        <div style={{ display: 'flex', justifyContent: 'flex-end', marginBottom: 14 }}>
          <LangSwitch onChange={(l) => { setLang(l); markPreLoginChoice(l); setErr(''); setInfo('') }} />
        </div>
        <div style={{ textAlign: 'center', marginBottom: 26 }}>
          <img src="img/logo.png" alt="L'Atelier By" style={{ height: 22, marginBottom: 18 }} />
          <div style={{ fontSize: '11px', letterSpacing: '.2em', textTransform: 'uppercase', color: MUT, fontWeight: 600 }}>{T.portalName}</div>
          <h1 style={{ fontWeight: 400, fontSize: '26px', letterSpacing: '-.02em', margin: '10px 0 0' }}>{title}</h1>
        </div>
        <form onSubmit={submit} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, padding: 28, boxShadow: '0 1px 2px rgba(28,59,46,.04),0 10px 30px -18px rgba(28,59,46,.3)' }}>
          {mode === 'forgot' && (
            <p style={{ fontSize: '13px', color: MUT, lineHeight: 1.55, margin: '0 0 16px' }}>
              {T.forgotIntro}
            </p>
          )}
          {mode === 'reset' && info && (
            <p style={{ fontSize: '12.5px', color: '#1A6629', fontWeight: 600, lineHeight: 1.5, margin: '0 0 16px' }}>{info}</p>
          )}

          <label style={label}>{T.email}</label>
          <input type="email" value={email} onChange={(e) => setEmail(e.target.value)} required autoComplete="email" placeholder={T.emailPh} style={{ ...input, marginBottom: 16 }} />

          {mode === 'reset' && (<>
            <label style={label}>{T.codeLabel}</label>
            <input value={code} onChange={(e) => setCode(e.target.value.toUpperCase())} required autoComplete="one-time-code" placeholder={T.codePh} maxLength={12}
              style={{ ...input, marginBottom: 16, letterSpacing: '.14em', fontWeight: 600 }} />
          </>)}

          {mode !== 'forgot' && (<>
            <label style={label}>{mode === 'reset' ? T.newPw : T.pw}</label>
            <input type="password" value={password} onChange={(e) => setPassword(e.target.value)} required minLength={mode === 'reset' ? 8 : undefined}
              autoComplete={mode === 'reset' ? 'new-password' : 'current-password'} style={{ ...input, marginBottom: err ? 10 : 20 }} />
          </>)}

          {err && <div style={{ fontSize: '12.5px', color: RUBY, marginBottom: 16 }}>{err}</div>}
          <button type="submit" disabled={busy} style={{ width: '100%', background: RUBY, color: '#fff', border: 'none', borderRadius: 999, padding: '13px', fontSize: '14px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', opacity: busy ? 0.7 : 1, fontFamily: FONT }}>
            {busy ? T.wait : mode === 'login' ? T.login : mode === 'forgot' ? T.getCode : T.validateLogin}
          </button>

          <div style={{ textAlign: 'center', marginTop: 16 }}>
            {mode === 'login' && (
              <button type="button" style={linkBtn} onClick={() => { setErr(''); setMode('forgot') }}>
                {T.forgotLink}
              </button>
            )}
            {mode === 'forgot' && (
              <button type="button" style={linkBtn} onClick={() => { setErr(''); setMode('login') }}>{T.backLogin}</button>
            )}
            {mode === 'reset' && (
              <button type="button" style={linkBtn} onClick={() => { setErr(''); setMode('forgot') }}>{T.noCode}</button>
            )}
          </div>
        </form>
        {mode === 'login' && (
          <p style={{ textAlign: 'center', fontSize: '11.5px', color: '#B8B2A8', margin: '18px auto 0', maxWidth: '34ch', lineHeight: 1.5 }}>
            {T.franchiseHint}
          </p>
        )}
        <div style={{ borderTop: '1px solid rgba(35,34,32,.08)', marginTop: 20, paddingTop: 16, textAlign: 'center' }}>
          <a href="/crm/" style={{ fontSize: '12.5px', color: MUT, fontFamily: FONT, textDecoration: 'none' }}>
            {T.consultantQ} <b style={{ color: RUBY, fontWeight: 600 }}>{T.consultantLink}</b>
          </a>
        </div>
      </div>
    </div>
  )
}
