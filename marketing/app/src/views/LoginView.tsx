import { useState } from 'react'
import type { FormEvent } from 'react'
import * as api from '../lib/api/module'

/**
 * Connexion au module par les identifiants de l'ERP TFBuddy.
 *
 * Le module sert au pilotage de la marque : il s'ouvre avec un compte réseau de
 * l'ERP, et avec lui seulement — un compte de boutique est refusé par l'API. Le
 * module ne garde aucun mot de passe : il les présente à l'ERP, qui tranche.
 */
interface Props {
  onDone: () => void
  /** Présent quand une identité existe déjà (identité de développement) : on peut revenir sans se connecter. */
  onCancel?: () => void
  /** Le passage depuis le cockpit a été refusé (ticket échu, portail non permis) : pourquoi. */
  notice?: string | null
  /**
   * L'« aller » du cockpit vers ce portail (18/12/2026) : la connexion commune des portails, par SMS, qui revient ici
   * avec un ticket — déjà connecté au cockpit, en un clic. Absent : seul le compte de l'ERP est proposé.
   */
  connexionCommune?: string | null
}

export default function LoginView({ onDone, onCancel, notice, connexionCommune }: Props) {
  const [phone, setPhone] = useState('')
  const [password, setPassword] = useState('')
  const [pending, setPending] = useState(false)
  const [error, setError] = useState<string | null>(null)

  async function submit(event: FormEvent) {
    event.preventDefault()
    setPending(true)
    setError(null)
    try {
      await api.openSession(phone.trim(), password)
      setPassword('')
      onDone()
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : String(cause))
    } finally {
      setPending(false)
    }
  }

  return (
    <div className="auth">
      <form className="auth__card login" onSubmit={submit}>
        <img src={`${import.meta.env.BASE_URL}img/logo.png`} alt="L'Atelier By" className="login__logo" />
        <h1 className="login__title">Module Marketing</h1>
        {connexionCommune ? (
          <>
            <p className="muted login__sub">Pilotage de la marque</p>
            <a className="login__commune" href={connexionCommune}>
              Se connecter avec mon téléphone
            </a>
            <p className="muted login__ou">ou avec le compte de l’ERP TFBuddy</p>
          </>
        ) : (
          <p className="muted login__sub">
            Pilotage de la marque · connectez-vous avec votre compte réseau de l’ERP TFBuddy.
          </p>
        )}

        <label htmlFor="login-phone">Téléphone</label>
        <input
          id="login-phone"
          type="tel"
          inputMode="tel"
          autoComplete="username"
          placeholder="+32 470 12 34 56"
          value={phone}
          onChange={(event) => setPhone(event.target.value)}
          required
          autoFocus={!connexionCommune}
        />

        <label htmlFor="login-password">Mot de passe</label>
        <input
          id="login-password"
          type="password"
          autoComplete="current-password"
          value={password}
          onChange={(event) => setPassword(event.target.value)}
          required
        />

        {notice && !error ? (
          <p className="error login__error" role="alert">
            {notice}
          </p>
        ) : null}

        {error ? (
          <p className="error login__error" role="alert">
            {error}
          </p>
        ) : null}

        <button
          type="submit"
          className={connexionCommune ? 'ghost login__erp' : undefined}
          disabled={pending || phone.trim() === '' || password === ''}
        >
          {pending ? 'Connexion…' : connexionCommune ? 'Se connecter avec l’ERP' : 'Se connecter'}
        </button>
        {onCancel ? (
          <button type="button" className="ghost login__cancel" onClick={onCancel}>
            Revenir sans se connecter
          </button>
        ) : null}
        <p className="muted login__note">
          {connexionCommune ? 'Le module ne garde pas votre mot de passe.' : 'Le module ne garde pas votre mot de passe. La session dure douze heures.'}
        </p>
      </form>
    </div>
  )
}
