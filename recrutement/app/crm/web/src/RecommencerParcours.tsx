import { useEffect, useState } from 'react'
import { recommencerParcours, simulerRecommencer, type Recommencer as Bilan } from './api'

/* « Recommencer le parcours — tout effacer » (fiche → Profil → Zone sensible,
 * administrateur ; client, 31 oct. 2026 : « une fois la remise du DIP et DocuSign
 * déposés on ne peut plus régénérer le DIP ; il faut annuler le parcours du candidat
 * et recommencer — effacer toutes les données »).
 *
 * La fiche garde la personne (nom, e-mail, téléphone, lieu visé, origine, photo) ;
 * tout le parcours part (fil, documents, valeurs retenues, countdown et PIN, rappels,
 * rendez-vous, immersion, questionnaires…) et le dossier repart à l'étape 1, ouvert,
 * comme une demande qui vient d'arriver. La simulation dit EXACTEMENT ce qui part ;
 * on tape le nom pour confirmer. Rien n'est envoyé au candidat. Le serveur fait tout
 * dans une transaction ; l'écran relit ensuite l'état (onFait). */

const ACCENT = '#8D1D2C'
const RUBY = '#9B2C2C'
const MUT = '#7A736A'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"
const LIGNE = 'rgba(34,34,34,.1)'

export default function RecommencerParcours({ nom, onClose, onFait }: {
  nom: string
  onClose: () => void
  /** Fait côté serveur : l'écran relit l'état et rouvre la fiche. */
  onFait: (b: Bilan) => void
}) {
  const [sim, setSim] = useState<Bilan | null>(null)
  const [fait, setFait] = useState<Bilan | null>(null)
  const [saisie, setSaisie] = useState('')
  const [busy, setBusy] = useState(false)
  const [erreur, setErreur] = useState('')

  useEffect(() => { setSim(null); void simulerRecommencer(nom).then(setSim) }, [nom])
  // Échap : cette fenêtre seule (capture), jamais la fiche dessous.
  useEffect(() => {
    const esc = (e: KeyboardEvent) => {
      if (e.key !== 'Escape') return
      e.stopPropagation(); e.preventDefault()
      if (busy) return
      if (fait) onFait(fait); else onClose()
    }
    window.addEventListener('keydown', esc, true)
    return () => window.removeEventListener('keydown', esc, true)
  }, [busy, fait, onClose, onFait])

  const b = fait ?? sim
  const lignes = b ? Object.entries(b.efface) : []
  const total = lignes.reduce((n, [, v]) => n + v, 0)
  const norm = (v: string) => v.trim().replace(/\s+/g, ' ').toLowerCase()
  const confirme = norm(saisie) === norm(nom)
  const bloque = !!sim && sim.blocages.length > 0
  const possible = !!sim && sim.ok && !bloque && confirme && !busy

  const lancer = async () => {
    if (!possible) return
    setBusy(true); setErreur('')
    const r = await recommencerParcours(nom)
    setBusy(false)
    if (r.ok && r.applique) setFait(r)
    else setErreur(r.message || "Le parcours n'a pas pu être recommencé ; rien n'a été modifié.")
  }
  const fermerBtn = (onClick: () => void, plein = false) => (
    <button onClick={onClick} style={plein
      ? { border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '9px 18px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }
      : { border: '1px solid transparent', background: '#EDE7DE', borderRadius: 8, padding: '8px 16px', cursor: 'pointer', fontFamily: 'inherit' }}>Fermer</button>
  )

  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 262, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16, fontFamily: FONT }}>
      <div onClick={() => { if (!busy) { if (fait) onFait(fait); else onClose() } }} style={{ position: 'absolute', inset: 0, background: 'rgba(28,24,20,.45)' }} />
      <div role="dialog" aria-modal="true" aria-label="Recommencer le parcours" style={{ position: 'relative', width: 'min(600px, 100%)', maxHeight: '90vh', overflowY: 'auto', background: '#FBF9F5', borderRadius: 12, boxShadow: '0 24px 60px rgba(0,0,0,.25)', padding: '20px 22px' }}>
        <div style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: RUBY, fontWeight: 600 }}>Zone sensible · administrateur</div>
        <h2 style={{ fontSize: '20px', fontWeight: 600, margin: '4px 0 12px', color: '#1C1A17' }}>{fait ? `${nom} : parcours recommencé` : `Recommencer le parcours de ${nom}`}</h2>

        {!b ? (
          <div style={{ fontSize: '13px', color: MUT, padding: '12px 0' }}>Inventaire de ce qui sera effacé…</div>
        ) : !b.ok && !fait && !bloque ? (<>
          <div style={{ fontSize: '13px', color: RUBY, margin: '8px 0 14px' }}>{b.message || 'Simulation impossible.'}</div>
          <div style={{ display: 'flex', justifyContent: 'flex-end' }}>{fermerBtn(onClose)}</div>
        </>) : (<>
          {fait && <div style={{ fontSize: '13px', color: '#1A6629', fontWeight: 600, marginBottom: 8 }}>✓ Effacé. Le dossier repart à l'étape 1 ; rien n'a été envoyé au candidat.</div>}
          {bloque && !fait && b.blocages.map((m) => (
            <div key={m} style={{ background: '#FCEBEC', border: '1px solid rgba(155,44,44,.25)', borderRadius: 10, padding: '9px 12px', fontSize: '12.5px', color: RUBY, lineHeight: 1.5, marginBottom: 10 }}>⛔ {m}</div>
          ))}
          <div style={{ border: `1px solid ${LIGNE}`, borderRadius: 10, background: '#fff', overflow: 'hidden', marginBottom: 10 }}>
            <div style={{ padding: '8px 12px', fontSize: '12.5px', color: '#5C5852' }}>
              Étape : <b>{(b.etape ?? 0) + 1} · {b.nomEtape}</b>{b.closed ? ' (parcours arrêté)' : ''} → <b style={{ color: ACCENT }}>1 · {b.etape1}</b>{b.closed ? ', rouvert' : ''}
            </div>
            {lignes.map(([titre, n]) => (
              <div key={titre} style={{ borderTop: `1px solid ${LIGNE}`, padding: '7px 12px', display: 'flex', alignItems: 'baseline', gap: 10 }}>
                <span style={{ flex: 1, minWidth: 0, fontSize: '12.5px', color: '#1C1A17' }}>{titre}</span>
                <span style={{ flex: '0 0 auto', width: 54, textAlign: 'right', fontSize: '12.5px', fontWeight: 600, fontVariantNumeric: 'tabular-nums', color: '#1C1A17' }}>{n}</span>
              </div>
            ))}
            <div style={{ borderTop: `1px solid ${LIGNE}`, padding: '7px 12px', display: 'flex', alignItems: 'baseline', gap: 10 }}>
              <span style={{ flex: 1, minWidth: 0, fontSize: '12.5px', color: '#1C1A17' }} title="Étape, dates de validation, cases cochées, formule, statut, arrêt">Avancement du parcours</span>
              <span style={{ flex: '0 0 auto', width: 96, textAlign: 'right', fontSize: '12.5px', fontWeight: 600, color: '#1C1A17', whiteSpace: 'nowrap' }}>remis à zéro</span>
            </div>
          </div>
          {b.restent.length > 0 && (
            <>
              <div style={{ fontSize: '12px', fontWeight: 600, color: '#5C5852', margin: '2px 0 4px' }}>Restent</div>
              <ul style={{ margin: '0 0 12px', paddingLeft: 18, fontSize: '12px', color: '#5C5852', lineHeight: 1.6 }}>{b.restent.map((m) => <li key={m}>{m}</li>)}</ul>
            </>
          )}
          {fait ? (
            <div style={{ display: 'flex', justifyContent: 'flex-end' }}>{fermerBtn(() => onFait(fait), true)}</div>
          ) : bloque ? (
            <div style={{ display: 'flex', justifyContent: 'flex-end' }}>{fermerBtn(onClose)}</div>
          ) : (<>
            <label style={{ display: 'block', fontSize: '12.5px', fontWeight: 600, color: '#1C1A17', marginBottom: 5 }}>Pour confirmer, tapez le nom du candidat : <span style={{ color: RUBY }}>{nom}</span></label>
            <input value={saisie} onChange={(e) => setSaisie(e.target.value)} disabled={busy} autoFocus placeholder={nom}
              onKeyDown={(e) => { if (e.key === 'Enter') void lancer() }}
              style={{ width: '100%', boxSizing: 'border-box', border: '1px solid rgba(34,34,34,.18)', borderRadius: 10, padding: '9px 11px', fontSize: '14px', fontFamily: 'inherit', background: '#fff' }} />
            {erreur && <div style={{ fontSize: '12.5px', color: RUBY, marginTop: 8 }}>{erreur}</div>}
            <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8, marginTop: 14 }}>
              <button onClick={onClose} disabled={busy} style={{ border: '1px solid transparent', background: '#EDE7DE', borderRadius: 8, padding: '8px 16px', cursor: 'pointer', fontFamily: 'inherit' }}>Annuler</button>
              <button onClick={() => void lancer()} disabled={!possible} title={total ? `${total} élément${total > 1 ? 's' : ''} effacé${total > 1 ? 's' : ''}` : undefined}
                style={{ border: 'none', background: possible ? RUBY : '#D9C9C9', color: '#fff', borderRadius: 8, padding: '8px 16px', fontWeight: 600, cursor: possible ? 'pointer' : 'default', fontFamily: 'inherit' }}>
                {busy ? 'Effacement…' : 'Tout effacer et recommencer'}
              </button>
            </div>
          </>)}
        </>)}
      </div>
    </div>
  )
}
