/**
 * Premier accès par lien direct : le candidat est déjà connecté, on lui
 * propose de choisir un mot de passe pour ses prochaines visites.
 *
 * Volontairement sautable. Le lien l'a fait entrer ; l'obliger à inventer un
 * mot de passe avant de voir son dossier serait le meilleur moyen qu'il
 * referme l'onglet. Le bandeau réapparaîtra tant qu'il n'en aura pas.
 */
import { useState } from 'react'
import { api } from '../lib/api'

export default function ChoosePassword({ firstName, onDone }: { firstName?: string; onDone: () => void }) {
  const [pw, setPw] = useState('')
  const [pw2, setPw2] = useState('')
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')

  const submit = async () => {
    if (busy) return
    if (pw.length < 8) { setErr('Choisissez un mot de passe d’au moins 8 caractères.'); return }
    if (pw !== pw2) { setErr('Les deux mots de passe ne sont pas identiques.'); return }
    setBusy(true); setErr('')
    try { await api.choosePassword(pw); onDone() }
    catch { setBusy(false); setErr("Le mot de passe n'a pas pu être enregistré. Réessayez.") }
  }

  const input: React.CSSProperties = {
    width: '100%', boxSizing: 'border-box', border: '1px solid rgba(35,34,32,.18)', borderRadius: 10,
    padding: '11px 13px', fontSize: '15px', fontFamily: 'inherit', color: '#232220', background: '#fff',
  }

  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 400, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20, background: 'rgba(35,34,32,.5)', backdropFilter: 'blur(3px)' }}>
      <div style={{ width: 'min(430px,96vw)', background: '#FCFBF8', borderRadius: 18, padding: '26px 24px 24px', boxShadow: '0 24px 60px rgba(28,25,22,.34)', fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: '#232220' }}>
        <div style={{ fontSize: '21px', fontWeight: 400, letterSpacing: '-.01em', marginBottom: 6 }}>
          Bienvenue{firstName ? `, ${firstName}` : ''} 👋
        </div>
        <p style={{ fontSize: '13.5px', color: '#8A847C', lineHeight: 1.6, margin: '0 0 18px' }}>
          Vous êtes connecté. Choisissez un mot de passe pour revenir quand vous voulez, sans repasser par votre e-mail.
        </p>
        <label style={{ display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 6 }}>Mot de passe</label>
        <input type="password" value={pw} onChange={(e) => setPw(e.target.value)} autoFocus autoComplete="new-password"
          placeholder="8 caractères minimum" style={{ ...input, marginBottom: 12 }} />
        <label style={{ display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 6 }}>Confirmation</label>
        <input type="password" value={pw2} onChange={(e) => setPw2(e.target.value)} autoComplete="new-password"
          onKeyDown={(e) => { if (e.key === 'Enter') void submit() }}
          placeholder="Retapez le mot de passe" style={input} />
        {err && <div style={{ fontSize: '12.5px', color: '#9B2C2C', marginTop: 10, fontWeight: 500 }}>⚠ {err}</div>}
        <button onClick={submit} disabled={busy}
          style={{ width: '100%', marginTop: 16, border: 'none', background: '#8D1D2C', color: '#fff', borderRadius: 999, padding: '13px 0', fontSize: '14.5px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', fontFamily: 'inherit', opacity: busy ? .6 : 1 }}>
          {busy ? 'Enregistrement…' : 'Enregistrer et continuer'}
        </button>
        <button onClick={onDone}
          style={{ width: '100%', marginTop: 10, border: 'none', background: 'none', color: '#8A847C', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', textDecoration: 'underline' }}>
          Plus tard
        </button>
      </div>
    </div>
  )
}
