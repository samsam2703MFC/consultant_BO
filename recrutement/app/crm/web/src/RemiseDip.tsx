import { useEffect, useState } from 'react'
import { remettreAuDip, simulerRemiseDip, type RemiseDip as Bilan } from './api'

/* « Remettre le dossier au DIP » (fiche → Profil → Zone sensible, administrateur) :
 * défait ce qui suit le DIP — après des essais, ou un dossier à reprendre.
 *
 * Deux portées : « Après le DIP » (le DIP, ses annexes et sa remise restent) ou
 * « Depuis le DIP » (ils repartent aussi). La simulation dit EXACTEMENT ce qui
 * part avant le moindre geste ; on tape le nom du candidat pour confirmer.
 * Le serveur retire documents, valeurs retenues, countdown (PIN compris) et
 * envois DocuSign notés ; l'écran ramène l'étape, les dates d'étape et les
 * cases cochées (onFait), comme « Ramener le dossier à cette étape ». Rien
 * n'est envoyé au candidat. */

const ACCENT = '#8D1D2C'
const RUBY = '#9B2C2C'
const MUT = '#7A736A'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"
const LIGNE = 'rgba(34,34,34,.1)'

type Jalons = Record<string, Record<string, unknown>> | undefined

/** Les cases cochées et les dates d'étape qui partent avec la portée. */
export const debutRemise = (b: Bilan) => (b.tout ? (b.dip ?? 0) : (b.dip ?? 0) + 1)

export default function RemiseDip({ nom, etapes, stageIdx, dates, jalons, onClose, onFait }: {
  nom: string
  etapes: string[]
  stageIdx: number
  dates: Record<string, string> | undefined
  jalons: Jalons
  onClose: () => void
  /** Retiré côté serveur : l'écran ramène l'étape et ferme. */
  onFait: (b: Bilan) => void
}) {
  const [tout, setTout] = useState(false)
  const [sim, setSim] = useState<Bilan | null>(null)
  const [fait, setFait] = useState<Bilan | null>(null)
  const [saisie, setSaisie] = useState('')
  const [busy, setBusy] = useState(false)
  const [erreur, setErreur] = useState('')

  useEffect(() => { setSim(null); void simulerRemiseDip(nom, tout).then(setSim) }, [nom, tout])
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
  const debut = b && b.ok ? debutRemise(b) : 0
  const nbCases = b && b.ok ? Object.entries(jalons ?? {}).filter(([k, v]) => Number(k) >= debut && v && Object.keys(v).length).reduce((n, [, v]) => n + Object.keys(v).length, 0) : 0
  const nbDates = b && b.ok ? Object.keys(dates ?? {}).filter((k) => Number(k) >= debut).length : 0
  const etapeRecule = !!b && b.ok && b.cible != null && stageIdx > b.cible
  const rien = !!b && b.ok && !b.documents.length && !b.valeurs.length && !b.countdown && !b.suiviFranchise && !b.docusign.length && !etapeRecule && !nbCases && !nbDates
  const norm = (v: string) => v.trim().replace(/\s+/g, ' ').toLowerCase()
  const confirme = norm(saisie) === norm(nom)
  const clos = !!sim?.closed
  const possible = !!sim && sim.ok && !clos && !rien && confirme && !busy

  const lancer = async () => {
    if (!possible) return
    setBusy(true); setErreur('')
    const r = await remettreAuDip(nom, tout)
    setBusy(false)
    if (r.ok && r.applique) setFait(r)
    else setErreur(r.message || "La remise au DIP a échoué ; rien n'a été modifié.")
  }

  const jour = (s: string) => { const d = new Date(s.replace(' ', 'T')); return Number.isNaN(d.getTime()) ? '' : d.toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit', year: '2-digit' }) }
  const nomEtape = (i: number) => `${i + 1} · ${etapes[i] ?? ''}`
  const bloc = (titre: string, n: number | string, corps?: React.ReactNode) => (
    <div style={{ borderTop: `1px solid ${LIGNE}`, padding: '8px 12px' }}>
      <div style={{ display: 'flex', alignItems: 'baseline', gap: 10 }}>
        <span style={{ flex: 1, minWidth: 0, fontSize: '12.5px', fontWeight: 400, color: '#1C1A17' }}>{titre}</span>
        <span style={{ flex: '0 0 auto', width: 54, textAlign: 'right', fontSize: '12.5px', fontWeight: 400, fontVariantNumeric: 'tabular-nums', color: '#1C1A17' }}>{n}</span>
      </div>
      {corps && <div style={{ marginTop: 4, fontSize: '12px', color: '#5C5852', lineHeight: 1.5 }}>{corps}</div>}
    </div>
  )
  const portee = (val: boolean, titre: string, sous: string) => (
    <button type="button" onClick={() => { if (!busy && !fait) setTout(val) }} aria-pressed={tout === val}
      style={{ flex: '1 1 0', minWidth: 0, textAlign: 'left', border: `1px solid ${tout === val ? ACCENT : 'rgba(34,34,34,.14)'}`, background: tout === val ? '#FBF3F4' : '#fff', borderRadius: 10, padding: '9px 12px', cursor: fait ? 'default' : 'pointer', fontFamily: 'inherit' }}>
      <div style={{ fontSize: '13px', fontWeight: 400, color: tout === val ? ACCENT : '#1C1A17' }}>{titre}</div>
      <div style={{ fontSize: '11.5px', color: MUT, marginTop: 2 }}>{sous}</div>
    </button>
  )

  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 262, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16, fontFamily: FONT }}>
      <div onClick={() => { if (!busy) { if (fait) onFait(fait); else onClose() } }} style={{ position: 'absolute', inset: 0, background: 'rgba(28,24,20,.45)' }} />
      <div role="dialog" aria-modal="true" aria-label="Remettre le dossier au DIP" style={{ position: 'relative', width: 'min(600px, 100%)', maxHeight: '90vh', overflowY: 'auto', background: '#FBF9F5', borderRadius: 12, boxShadow: '0 24px 60px rgba(0,0,0,.25)', padding: '20px 22px' }}>
        <div style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: RUBY, fontWeight: 400 }}>Zone sensible · administrateur</div>
        <h2 style={{ fontSize: '20px', fontWeight: 400, margin: '4px 0 12px', color: '#1C1A17' }}>{fait ? `${nom} : dossier remis au DIP` : `Remettre ${nom} au DIP`}</h2>

        {!fait && (
          <div style={{ display: 'flex', gap: 8, marginBottom: 12 }}>
            {portee(false, 'Après le DIP', 'Le DIP, ses annexes et sa remise restent')}
            {portee(true, 'Depuis le DIP', 'Le DIP et ses annexes repartent aussi')}
          </div>
        )}

        {!b ? (
          <div style={{ fontSize: '13px', color: MUT, padding: '12px 0' }}>Inventaire de ce qui sera retiré…</div>
        ) : !b.ok && !fait ? (<>
          <div style={{ fontSize: '13px', color: RUBY, margin: '8px 0 14px' }}>{b.message || 'Simulation impossible.'}</div>
          <div style={{ display: 'flex', justifyContent: 'flex-end' }}><button onClick={onClose} style={{ border: '1px solid transparent', background: '#EDE7DE', borderRadius: 8, padding: '8px 16px', cursor: 'pointer', fontFamily: 'inherit' }}>Fermer</button></div>
        </>) : (<>
          {fait && <div style={{ fontSize: '13px', color: '#1A6629', fontWeight: 400, marginBottom: 8 }}>✓ Retiré. Rien n'a été envoyé au candidat.</div>}
          {clos && !fait && (
            <div style={{ background: '#FCEBEC', border: '1px solid rgba(155,44,44,.25)', borderRadius: 10, padding: '9px 12px', fontSize: '12.5px', color: RUBY, lineHeight: 1.5, marginBottom: 10 }}>
              ⛔ Le parcours est arrêté : rouvrez-le d'abord (barre du bas de la fiche).
            </div>
          )}
          <div style={{ border: `1px solid ${LIGNE}`, borderRadius: 10, background: '#fff', overflow: 'hidden', marginBottom: 10 }}>
            <div style={{ padding: '8px 12px', fontSize: '12.5px', color: '#5C5852' }}>
              {etapeRecule
                ? <>Étape : <b>{nomEtape(stageIdx)}</b> → <b style={{ color: ACCENT }}>{nomEtape(b.cible ?? 0)}</b></>
                : <>Étape inchangée : <b>{nomEtape(stageIdx)}</b></>}
            </div>
            {bloc('Documents', b.documents.length, b.documents.length ? (
              <div style={{ display: 'grid', gap: 2 }}>
                {b.documents.map((d) => (
                  <div key={d.id} style={{ display: 'flex', gap: 8 }}>
                    <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }} title={d.nom}>{d.nom}</span>
                    <span style={{ flex: '0 0 auto', width: 64, textAlign: 'right', color: MUT, fontVariantNumeric: 'tabular-nums' }}>{jour(d.le)}</span>
                  </div>
                ))}
              </div>
            ) : undefined)}
            {bloc('Valeurs retenues pour ses documents', b.valeurs.length, b.valeurs.length ? b.valeurs.map((v) => v.libelle).join(' · ') : undefined)}
            {bloc("Countdown d'ouverture et code PIN", b.countdown ? 1 : 0, b.countdown
              ? `${b.countdown.nom} · ${b.countdown.points} points${b.countdown.appareils ? ` · ${b.countdown.appareils} appareil${b.countdown.appareils > 1 ? 's' : ''} déconnecté${b.countdown.appareils > 1 ? 's' : ''}` : ''}`
              : undefined)}
            {bloc('Dossier du Suivi franchisé (cockpit), s’il existe', b.suiviFranchise ? 1 : 0)}
            {bloc('Envois DocuSign notés au fil', b.docusign.length, b.docusign.length ? b.docusign.join(' · ') : undefined)}
            {bloc("Dates de validation d'étape", nbDates)}
            {bloc('Cases cochées des étapes', nbCases)}
          </div>
          {b.reste.length > 0 && (
            <ul style={{ margin: '0 0 12px', paddingLeft: 18, fontSize: '12px', color: '#5C5852', lineHeight: 1.6 }}>{b.reste.map((m) => <li key={m}>{m}</li>)}</ul>
          )}
          {fait ? (
            <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
              <button onClick={() => onFait(fait)} style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '9px 18px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>Fermer</button>
            </div>
          ) : rien ? (<>
            <div style={{ fontSize: '13px', color: '#1A6629', margin: '4px 0 12px' }}>✓ Rien à retirer : le dossier n'a rien {tout ? 'depuis' : 'après'} le DIP.</div>
            <div style={{ display: 'flex', justifyContent: 'flex-end' }}><button onClick={onClose} style={{ border: '1px solid transparent', background: '#EDE7DE', borderRadius: 8, padding: '8px 16px', cursor: 'pointer', fontFamily: 'inherit' }}>Fermer</button></div>
          </>) : (<>
            <label style={{ display: 'block', fontSize: '12.5px', fontWeight: 400, color: '#1C1A17', marginBottom: 5 }}>Pour confirmer, tapez le nom du candidat : <span style={{ color: RUBY }}>{nom}</span></label>
            <input value={saisie} onChange={(e) => setSaisie(e.target.value)} disabled={clos || busy} autoFocus placeholder={nom}
              onKeyDown={(e) => { if (e.key === 'Enter') void lancer() }}
              style={{ width: '100%', boxSizing: 'border-box', border: '1px solid rgba(34,34,34,.18)', borderRadius: 10, padding: '9px 11px', fontSize: '14px', fontFamily: 'inherit', background: '#fff' }} />
            {erreur && <div style={{ fontSize: '12.5px', color: RUBY, marginTop: 8 }}>{erreur}</div>}
            <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8, marginTop: 14 }}>
              <button onClick={onClose} disabled={busy} style={{ border: '1px solid transparent', background: '#EDE7DE', borderRadius: 8, padding: '8px 16px', cursor: 'pointer', fontFamily: 'inherit' }}>Annuler</button>
              <button onClick={() => void lancer()} disabled={!possible}
                style={{ border: 'none', background: possible ? RUBY : '#D9C9C9', color: '#fff', borderRadius: 8, padding: '8px 16px', fontWeight: 400, cursor: possible ? 'pointer' : 'default', fontFamily: 'inherit' }}>
                {busy ? 'Retrait…' : 'Remettre au DIP'}
              </button>
            </div>
          </>)}
        </>)}
      </div>
    </div>
  )
}
