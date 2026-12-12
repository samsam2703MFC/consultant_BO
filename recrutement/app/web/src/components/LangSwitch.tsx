import { LANGS, useLang, useT, type Lang } from '../lib/i18n'

/**
 * Sélecteur FR · NL · EN.
 *
 * Trois pastilles de même largeur (colonne fixe) : le sélecteur ne « saute »
 * pas d'une langue à l'autre. Ce composant ne fait qu'annoncer le choix — à
 * l'appelant de décider s'il l'enregistre sur la fiche (connecté) ou seulement
 * sur l'appareil (écran de connexion, questionnaire public).
 */
export default function LangSwitch({ onChange, dark = false, value }: {
  onChange: (l: Lang) => void
  /** Sur fond sombre (bandeau du questionnaire public). */
  dark?: boolean
  /** Langue à montrer active ; par défaut la langue courante. */
  value?: Lang
}) {
  const cur = useLang()
  const T = useT()
  const active = value ?? cur
  return (
    <div role="group" aria-label={T.language}
      style={{ display: 'inline-flex', gap: 2, border: dark ? 'none' : '1px solid rgba(35,34,32,.12)', borderRadius: 999, padding: dark ? 0 : 3, background: dark ? 'transparent' : '#fff', flex: '0 0 auto' }}>
      {LANGS.map((code) => {
        const on = active === code
        return (
          <button key={code} type="button" onClick={() => { if (!on) onChange(code) }} aria-pressed={on}
            style={{
              width: 32, flex: '0 0 auto', border: 'none', borderRadius: 999, padding: '4px 0', cursor: on ? 'default' : 'pointer',
              fontFamily: 'inherit', fontSize: 11, fontWeight: 600, letterSpacing: '.06em', textAlign: 'center',
              background: on ? (dark ? 'rgba(255,255,255,.16)' : '#232220') : 'transparent',
              color: on ? '#fff' : '#8A847C',
            }}>
            {code.toUpperCase()}
          </button>
        )
      })}
    </div>
  )
}
