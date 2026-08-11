/**
 * Renvoyer le message d'une étape, depuis le fil du candidat.
 *
 * Le fil ne proposait que l'e-mail, et sans choix : ni SMS, ni WhatsApp, ni la
 * possibilité d'envoyer le message SANS le lien du questionnaire (relancer
 * quelqu'un qui a déjà répondu, par exemple). Cette modale ouvre les trois
 * canaux, laisse décider du questionnaire, et dit ce qui partira vraiment —
 * un canal impossible (pas d'e-mail, pas de numéro, Twilio pas branché) est
 * barré avec son motif, plutôt que d'échouer après le clic.
 *
 * Chaque envoi est journalisé sous l'étape dans le suivi : l'e-mail par la
 * route des messages, le SMS et WhatsApp par la route Twilio, tous deux
 * étiquetés « Étape » + nom de l'étape.
 */
import { useState } from 'react'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

export type ResendChannel = 'email' | 'sms' | 'whatsapp'

export type ResendCapability = {
  /** Canal proposable ? Sinon `raison` dit pourquoi il est barré. */
  ok: boolean
  raison?: string
}

export function StageResendModal({
  candidate, stageName, caps, defaults, hasForm, hasShortText, onClose, onSend,
}: {
  candidate: string
  stageName: string
  caps: Record<ResendChannel, ResendCapability>
  /** Cases pré-cochées : les canaux réglés sur l'étape. */
  defaults: Record<ResendChannel, boolean>
  /** L'étape porte-t-elle un questionnaire ? Sinon le choix n'a pas lieu d'être. */
  hasForm: boolean
  /** Un texte court est-il rédigé sur l'étape ? Sans lui, SMS et WhatsApp n'ont rien à dire. */
  hasShortText: boolean
  onClose: () => void
  onSend: (canaux: ResendChannel[], avecFormulaire: boolean) => void
}) {
  const dispo = (k: ResendChannel) => caps[k].ok
  const [coche, setCoche] = useState<Record<ResendChannel, boolean>>({
    email: defaults.email && dispo('email'),
    sms: defaults.sms && dispo('sms'),
    whatsapp: defaults.whatsapp && dispo('whatsapp'),
  })
  const [avecForm, setAvecForm] = useState(true)

  const LIGNES: { k: ResendChannel; icone: string; nom: string; aide: string }[] = [
    { k: 'email', icone: '✉', nom: 'E-mail', aide: "Le modèle de l'étape, variables résolues, avec ses annexes. Aperçu avant départ." },
    { k: 'sms', icone: '💬', nom: 'SMS', aide: hasShortText ? "Le texte court de l'étape, au numéro de la fiche." : "Aucun texte court sur cette étape — rédigez-le dans Paramètres → Étapes." },
    { k: 'whatsapp', icone: '🟢', nom: 'WhatsApp', aide: hasShortText ? "Le même texte court, par WhatsApp." : "Aucun texte court sur cette étape — rédigez-le dans Paramètres → Étapes." },
  ]

  const choisis = (Object.keys(coche) as ResendChannel[]).filter((k) => coche[k] && dispo(k))

  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 150, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20, fontFamily: FONT }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(28,25,22,.45)' }} />
      <div style={{ position: 'relative', width: 'min(560px, 100%)', maxHeight: '86vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: 18, boxShadow: '0 18px 50px rgba(28,25,22,.28)', color: '#232220' }}>
        <div style={{ display: 'flex', alignItems: 'flex-start', gap: 12, padding: '22px 24px 0' }}>
          <div style={{ minWidth: 0, flex: 1 }}>
            <div style={{ fontSize: '10.5px', letterSpacing: '.18em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600 }}>Renvoyer · {stageName}</div>
            <div style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em', marginTop: 5, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{candidate}</div>
          </div>
          <button onClick={onClose} aria-label="Fermer" style={{ flex: '0 0 auto', width: 34, height: 34, borderRadius: 9, border: '1px solid rgba(35,34,32,.12)', background: '#fff', color: '#5C5950', cursor: 'pointer', fontSize: 16, lineHeight: 1, fontFamily: 'inherit' }}>×</button>
        </div>

        <div style={{ padding: '18px 24px 24px' }}>
          <div style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 10 }}>Par quel canal</div>
          <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
            {LIGNES.map((l) => {
              const bloque = !dispo(l.k)
              const on = coche[l.k] && !bloque
              return (
                <label key={l.k} style={{
                  display: 'flex', gap: 11, alignItems: 'flex-start', cursor: bloque ? 'not-allowed' : 'pointer', opacity: bloque ? .6 : 1,
                  background: on ? '#F9F8F5' : '#fff', border: '1px solid ' + (on ? 'rgba(141,29,44,.22)' : 'rgba(35,34,32,.12)'),
                  borderRadius: 12, padding: '12px 14px',
                }}>
                  <input type="checkbox" checked={on} disabled={bloque}
                    onChange={() => setCoche((c) => ({ ...c, [l.k]: !c[l.k] }))}
                    style={{ width: 16, height: 16, accentColor: ACCENT, marginTop: 2, flex: '0 0 auto' }} />
                  <span style={{ minWidth: 0 }}>
                    <span style={{ fontSize: '13.5px', fontWeight: 600 }}>{l.icone} {l.nom}</span>
                    <span style={{ display: 'block', fontSize: '11.5px', color: bloque ? '#9B2C2C' : '#8A847C', lineHeight: 1.5, marginTop: 2 }}>
                      {bloque ? caps[l.k].raison : l.aide}
                    </span>
                  </span>
                </label>
              )
            })}
          </div>

          {/* Le questionnaire ne se rejoint pas toujours : relancer quelqu'un
              qui a déjà répondu avec « remplissez le questionnaire » agace. */}
          {hasForm && (
            <label style={{ display: 'flex', alignItems: 'flex-start', gap: 9, marginTop: 14, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.09)', borderRadius: 10, padding: '11px 13px', cursor: 'pointer' }}>
              <input type="checkbox" checked={avecForm} onChange={(e) => setAvecForm(e.target.checked)} style={{ marginTop: 2, accentColor: ACCENT }} />
              <span style={{ fontSize: '12.5px', color: '#5C5950', lineHeight: 1.5 }}>
                <b>Joindre le lien du questionnaire</b> — décochez pour un simple rappel, sans redemander de le remplir.
              </span>
            </label>
          )}

          {choisis.length === 0 && (
            <div style={{ marginTop: 14, fontSize: '12.5px', color: '#8A6215', background: '#FBF6EC', border: '1px solid rgba(158,113,35,.28)', borderRadius: 10, padding: '11px 14px', lineHeight: 1.5 }}>
              Cochez au moins un canal.
            </div>
          )}

          <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'flex-end', gap: 10, marginTop: 18 }}>
            <button onClick={onClose} style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '10px 18px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>Annuler</button>
            <button onClick={() => onSend(choisis, avecForm)} disabled={choisis.length === 0}
              style={{ border: 'none', background: choisis.length ? ACCENT : '#C7C1B6', color: '#fff', borderRadius: 999, padding: '10px 20px', fontSize: '12.5px', fontWeight: 600, cursor: choisis.length ? 'pointer' : 'default', fontFamily: 'inherit' }}>
              Envoyer{choisis.length > 1 ? ` (${choisis.length} canaux)` : ''}
            </button>
          </div>
          <p style={{ fontSize: '11.5px', color: '#B8B2A8', textAlign: 'center', margin: '12px 0 0', lineHeight: 1.5 }}>
            Chaque envoi est journalisé sous cette étape dans le suivi.
          </p>
        </div>
      </div>
    </div>
  )
}
