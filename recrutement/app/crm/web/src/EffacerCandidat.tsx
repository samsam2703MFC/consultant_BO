import { useEffect, useState } from 'react'
import { effacerCandidat, simulerEffacement, type EffacementBilan } from './api'

/* « Effacer ce candidat (RGPD) » — l'effacement définitif d'une personne, à
 * sa demande (la page de confidentialité le promet sous 30 jours).
 *
 * Deux temps, comme « Rattacher les fiches » : la simulation dit tout ce qui
 * va partir (et ce qui bloque) AVANT le moindre geste ; puis on tape le nom du
 * candidat pour confirmer — un effacement ne se rattrape pas, un clic de trop
 * ne doit pas suffire. Après coup, la fenêtre reste ouverte sur ce qui reste à
 * faire À LA MAIN hors du CRM (boîte e-mail, SMSAPI, DocuSign, Meta). */

const ACCENT = '#8D1D2C'
const RUBY = '#9B2C2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

export default function EffacerCandidat({ nom, email, onClose, onEfface }: {
  nom: string
  email: string
  /** Fermeture SANS effacement (Annuler, Échap). */
  onClose: () => void
  /** Fermeture APRÈS effacement : le candidat sort de l'écran. */
  onEfface: () => void
}) {
  const [sim, setSim] = useState<EffacementBilan | null>(null)
  const [fait, setFait] = useState<EffacementBilan | null>(null)
  const [saisie, setSaisie] = useState('')
  const [busy, setBusy] = useState(false)
  const [erreur, setErreur] = useState('')

  useEffect(() => { void simulerEffacement(email, nom).then(setSim) }, [email, nom])
  // Échap : cette fenêtre seule (capture), jamais la fiche dessous. Pendant
  // l'écriture, rien ; une fois effacé, fermer = sortir le candidat de l'écran.
  useEffect(() => {
    const esc = (e: KeyboardEvent) => {
      if (e.key !== 'Escape') return
      e.stopPropagation(); e.preventDefault()
      if (busy) return
      if (fait) onEfface(); else onClose()
    }
    window.addEventListener('keydown', esc, true)
    return () => window.removeEventListener('keydown', esc, true)
  }, [busy, fait, onClose, onEfface])

  const norm = (v: string) => v.trim().replace(/\s+/g, ' ').toLowerCase()
  const confirme = norm(saisie) === norm(nom)
  const bloque = !!sim && sim.blocages.length > 0
  const effacer = async () => {
    if (!confirme || busy || bloque) return
    setBusy(true); setErreur('')
    const r = await effacerCandidat(email, nom)
    setBusy(false)
    if (r.ok && r.applique) setFait(r)
    else setErreur(r.message || (r.blocages[0] ?? "L'effacement a échoué ; rien n'a été modifié."))
  }

  const liste = (o: Record<string, number>) => (
    <div style={{ border: '1px solid rgba(35,34,32,.1)', borderRadius: 10, background: '#fff', margin: '8px 0 12px' }}>
      {Object.entries(o).map(([k, n]) => (
        <div key={k} style={{ display: 'flex', alignItems: 'baseline', gap: 10, padding: '6px 11px', borderBottom: '1px solid rgba(35,34,32,.05)', fontSize: '12.5px' }}>
          <span style={{ flex: 1, minWidth: 0, color: '#3A3833' }}>{k}</span>
          <span style={{ flex: '0 0 auto', width: 44, textAlign: 'right', fontWeight: 700, fontVariantNumeric: 'tabular-nums', color: '#232220' }}>{n}</span>
        </div>
      ))}
    </div>
  )
  const total = (o: Record<string, number>) => Object.values(o).reduce((a, b) => a + b, 0)

  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 262, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16, fontFamily: FONT }}>
      <div onClick={() => { if (!busy) { if (fait) onEfface(); else onClose() } }} style={{ position: 'absolute', inset: 0, background: 'rgba(28,24,20,.45)' }} />
      <div role="dialog" aria-modal="true" aria-label="Effacer ce candidat" style={{ position: 'relative', width: 'min(560px, 100%)', maxHeight: '90vh', overflowY: 'auto', background: '#FBF8F3', borderRadius: 16, boxShadow: '0 24px 60px rgba(0,0,0,.25)', padding: '20px 22px' }}>
        <div style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: RUBY, fontWeight: 700 }}>Effacement RGPD · définitif</div>
        <h2 style={{ fontSize: '20px', fontWeight: 600, margin: '4px 0 2px', color: '#232220' }}>{fait ? `${nom} a été effacé` : `Effacer ${nom}`}</h2>
        {email && <div style={{ fontSize: '12.5px', color: '#8A847C', marginBottom: 12 }}>{email}</div>}

        {fait ? (<>
          <div style={{ fontSize: '13px', color: '#1A6629', fontWeight: 600 }}>{total(fait.efface)} élément{total(fait.efface) > 1 ? 's' : ''} effacé{total(fait.efface) > 1 ? 's' : ''} ou vidé{total(fait.efface) > 1 ? 's' : ''} dans le CRM, l'espace candidat et la page franchise.</div>
          {liste(fait.efface)}
          <div style={{ fontSize: '12.5px', fontWeight: 700, color: '#232220', margin: '4px 0 6px' }}>À faire à la main, hors du CRM :</div>
          <ul style={{ margin: '0 0 14px', paddingLeft: 18, fontSize: '12.5px', color: '#5C5950', lineHeight: 1.6 }}>{fait.manuel.map((m) => <li key={m}>{m}</li>)}</ul>
          <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
            <button onClick={onEfface} style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 999, padding: '9px 18px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>Fermer</button>
          </div>
        </>) : !sim ? (
          <div style={{ fontSize: '13px', color: '#8A847C', padding: '12px 0' }}>Inventaire de ce qui sera effacé…</div>
        ) : !sim.ok && !bloque ? (<>
          <div style={{ fontSize: '13px', color: RUBY, margin: '8px 0 14px' }}>{sim.message || 'Simulation impossible.'}</div>
          <div style={{ display: 'flex', justifyContent: 'flex-end' }}><button onClick={onClose} style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', borderRadius: 999, padding: '8px 16px', cursor: 'pointer', fontFamily: 'inherit' }}>Fermer</button></div>
        </>) : (<>
          {bloque && (
            <div style={{ background: '#FCEBEC', border: '1px solid rgba(155,44,44,.25)', borderRadius: 10, padding: '9px 12px', fontSize: '12.5px', color: RUBY, lineHeight: 1.5, marginBottom: 10 }}>
              {sim.blocages.map((b) => <div key={b}>⛔ {b}</div>)}
            </div>
          )}
          <div style={{ fontSize: '13px', color: '#3A3833', lineHeight: 1.5 }}>
            Tout ce que le CRM sait de cette personne va être <b>effacé définitivement</b> — sans retour possible :
          </div>
          {liste(sim.efface)}
          <div style={{ fontSize: '12px', color: '#8A847C', lineHeight: 1.5, marginBottom: 12 }}>
            Le journal Facebook et les e-mails reçus sont <b>vidés mais gardés</b> : sinon les relèves automatiques les réimporteraient. Le journal d'activité garde « candidat effacé », sans nom ni adresse.
          </div>
          <label style={{ display: 'block', fontSize: '12.5px', fontWeight: 600, color: '#232220', marginBottom: 5 }}>Pour confirmer, tapez le nom du candidat : <span style={{ color: RUBY }}>{nom}</span></label>
          <input value={saisie} onChange={(e) => setSaisie(e.target.value)} disabled={bloque || busy} autoFocus placeholder={nom}
            onKeyDown={(e) => { if (e.key === 'Enter') void effacer() }}
            style={{ width: '100%', boxSizing: 'border-box', border: '1px solid rgba(35,34,32,.18)', borderRadius: 10, padding: '9px 11px', fontSize: '14px', fontFamily: 'inherit', background: '#fff' }} />
          {erreur && <div style={{ fontSize: '12.5px', color: RUBY, marginTop: 8 }}>{erreur}</div>}
          <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8, marginTop: 14 }}>
            <button onClick={onClose} disabled={busy} style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', borderRadius: 999, padding: '8px 16px', cursor: 'pointer', fontFamily: 'inherit' }}>Annuler</button>
            <button onClick={() => void effacer()} disabled={!confirme || busy || bloque}
              style={{ border: 'none', background: confirme && !bloque ? RUBY : '#D9C9C9', color: '#fff', borderRadius: 999, padding: '8px 16px', fontWeight: 600, cursor: confirme && !bloque ? 'pointer' : 'default', fontFamily: 'inherit' }}>
              {busy ? 'Effacement…' : 'Effacer définitivement'}
            </button>
          </div>
        </>)}
      </div>
    </div>
  )
}
