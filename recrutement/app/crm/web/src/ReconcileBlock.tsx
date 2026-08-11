/**
 * Vérification de la répartition contacts / candidats.
 *
 * Le statut d'une personne a été posé au moment où elle a franchi l'étape de
 * bascule. Déplacer ensuite le drapeau ne reclasse personne : les fiches
 * d'avant restent du côté décidé par l'ANCIEN drapeau et se retrouvent dans le
 * mauvais écran. Ce bloc compare tout le monde au drapeau ACTUEL, montre qui
 * n'est pas au bon endroit — puis corrige, mais seulement sur demande :
 * déplacer des fiches d'un écran à l'autre sans les avoir montrées serait une
 * décision prise à la place du consultant.
 */
import { useState } from 'react'
import { reconcilePersons, type ReconcileReport } from './api'

const ACCENT = '#8D1D2C'
const APRICOT = '#E38A3C'

export function ReconcileBlock({ onFixed }: { onFixed: () => void }) {
  const [rep, setRep] = useState<ReconcileReport | null>(null)
  const [busy, setBusy] = useState(false)
  const [erreur, setErreur] = useState('')
  const [fait, setFait] = useState(0)

  const verifier = async () => {
    setBusy(true); setFait(0); setErreur('')
    const r = await reconcilePersons(false)
    if (!r) setErreur('Vérification impossible — réessayez dans un instant.')
    setRep(r); setBusy(false)
  }
  const corriger = async () => {
    setBusy(true); setErreur('')
    const r = await reconcilePersons(true)
    setBusy(false)
    if (!r) { setErreur("La correction n'a pas pu être appliquée — rien n'a été modifié."); return }
    setFait(r.ecarts.length)
    setRep({ ...r, ecarts: [] })
    onFixed()
  }

  const etape = (r: ReconcileReport) => r.basculeName || `l'étape ${r.basculeIdx + 1}`

  return (
    <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '16px 18px', marginBottom: 16 }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 14, flexWrap: 'wrap' }}>
        <span style={{ width: 38, height: 38, flex: '0 0 auto', borderRadius: 10, background: '#FBF1E6', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke={APRICOT} strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round"><path d="M20 6 9 17l-5-5" /></svg>
        </span>
        <div style={{ flex: 1, minWidth: 220 }}>
          <div style={{ fontSize: '13.5px', fontWeight: 600 }}>Vérifier la répartition contacts / candidats</div>
          <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 2, lineHeight: 1.5 }}>
            Déplacer l'étape de bascule ne reclasse pas les fiches déjà en cours. Ce contrôle les compare au drapeau actuel.
          </div>
        </div>
        <button onClick={verifier} disabled={busy} style={{
          flex: '0 0 auto', border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950',
          borderRadius: 999, padding: '9px 16px', fontSize: '12.5px', fontWeight: 600,
          cursor: busy ? 'default' : 'pointer', fontFamily: 'inherit',
        }}>{busy ? 'Vérification…' : 'Vérifier'}</button>
      </div>

      {erreur && (
        <div style={{ marginTop: 14, fontSize: '12.5px', color: '#9B2C2C', background: '#FBEEEF', border: '1px solid rgba(155,44,44,.24)', borderRadius: 10, padding: '11px 14px' }}>{erreur}</div>
      )}

      {rep && rep.ecarts.length === 0 && (
        <div style={{ marginTop: 14, fontSize: '12.5px', color: '#1A6629', background: '#E7F2EA', border: '1px solid rgba(26,102,41,.25)', borderRadius: 10, padding: '11px 14px', lineHeight: 1.5 }}>
          {fait > 0
            ? <>{fait} fiche{fait > 1 ? 's' : ''} replacée{fait > 1 ? 's' : ''}. Tout le monde est maintenant du bon côté de « {etape(rep)} ».</>
            : <>Rien à corriger : les {rep.checked} fiche{rep.checked > 1 ? 's' : ''} en cours sont du bon côté de « {etape(rep)} ».</>}
        </div>
      )}

      {rep && rep.ecarts.length > 0 && (
        <div style={{ marginTop: 14 }}>
          <div style={{ fontSize: '12.5px', color: '#8A6215', background: '#FBF6EC', border: '1px solid rgba(158,113,35,.28)', borderRadius: 10, padding: '11px 14px', lineHeight: 1.5, marginBottom: 10 }}>
            <b>{rep.ecarts.length} fiche{rep.ecarts.length > 1 ? 's' : ''}</b> {rep.ecarts.length > 1 ? 'ne sont pas' : "n'est pas"} du bon côté de « {etape(rep)} », sur {rep.checked} vérifiée{rep.checked > 1 ? 's' : ''}. Les dossiers arrêtés ne sont pas concernés.
          </div>
          <div style={{ border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, overflow: 'hidden', maxHeight: 280, overflowY: 'auto' }}>
            {rep.ecarts.map((e, i) => (
              <div key={e.id} style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '10px 14px', borderTop: i ? '1px solid rgba(35,34,32,.07)' : 'none', background: '#fff' }}>
                <div style={{ flex: 1, minWidth: 0 }}>
                  <div style={{ fontSize: '13px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{e.name}</div>
                  <div style={{ fontSize: '11px', color: '#B8B2A8', marginTop: 1, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>étape {e.stageIdx + 1}{e.email ? ` · ${e.email}` : ''}</div>
                </div>
                {/* Le sens du déplacement, écrit : « corriger » ne dit pas dans
                    quel écran la fiche va atterrir. */}
                <div style={{ flex: '0 0 auto', fontSize: '11.5px', fontWeight: 600, color: '#5C5950', whiteSpace: 'nowrap' }}>
                  {e.from === 'candidat' ? 'Candidats' : 'Contacts'} <span style={{ color: APRICOT }}>→</span> {e.to === 'candidat' ? 'Candidats' : 'Contacts'}
                </div>
              </div>
            ))}
          </div>
          <button onClick={corriger} disabled={busy} style={{
            marginTop: 12, border: 'none', background: ACCENT, color: '#fff', borderRadius: 999,
            padding: '10px 18px', fontSize: '12.5px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', fontFamily: 'inherit',
          }}>{busy ? 'Correction…' : `Replacer ${rep.ecarts.length} fiche${rep.ecarts.length > 1 ? 's' : ''}`}</button>
        </div>
      )}
    </div>
  )
}
