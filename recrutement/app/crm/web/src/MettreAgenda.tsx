/**
 * Mettre à l'agenda un créneau proposé dans une réponse de questionnaire.
 *
 * Le panneau se déplie SOUS la réponse, pas dans une modale par-dessus la
 * modale : on reste dans le contexte de ce qu'on lit.
 *
 * Trois règles de conduite, qui sont des décisions et pas des détails :
 *  – la date et l'heure viennent de la réponse, on ne les retape pas ;
 *  – aucun e-mail ne part au candidat. Mettre à l'agenda est un geste
 *    interne ; confirmer est un geste séparé, qu'on déclenche quand le
 *    créneau convient — pas avant d'avoir vérifié sa propre disponibilité ;
 *  – une fois posé, le bouton cède la place à l'état. C'est l'anti-doublon :
 *    à plusieurs consultants sur la même fiche, c'est le geste le plus
 *    facile à refaire deux fois.
 */
import { useState } from 'react'
import type { CreneauLu } from './data'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const AMBRE = '#8A6215'
const VIOLET = '#4B3F7A'
const MUT = '#8A847C'
const BD = 'rgba(35,34,32,.1)'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

export type TypeRdv = 'physique' | 'telephone' | 'visio'

const champ: React.CSSProperties = {
  border: '1px solid rgba(35,34,32,.16)', borderRadius: 10, padding: '9px 11px',
  fontSize: '13px', fontFamily: FONT, background: '#fff', color: '#232220', width: '100%', boxSizing: 'border-box',
}
const lb: React.CSSProperties = { display: 'block', fontSize: '10px', letterSpacing: '.1em', textTransform: 'uppercase', color: MUT, fontWeight: 600, marginBottom: 5 }
const btn: React.CSSProperties = {
  border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999,
  padding: '7px 13px', fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT,
}
const primary: React.CSSProperties = { ...btn, background: ACCENT, borderColor: ACCENT, color: '#fff' }

const frJour = (iso: string) => {
  const d = new Date(iso + 'T00:00:00')
  return Number.isFinite(d.getTime()) ? d.toLocaleDateString('fr-BE', { weekday: 'long', day: '2-digit', month: 'long' }) : iso
}

export function MettreAgenda({ creneau, telephone, dejaPose, onPoser, onVoir }: {
  creneau: CreneauLu
  /** Pré-remplit le champ « lieu ou numéro » pour un rendez-vous téléphonique. */
  telephone?: string
  /** Déjà à l'agenda : on n'offre plus de le reposer. */
  dejaPose?: { quand: string } | null
  onPoser: (v: { date: string; heure: string; type: TypeRdv; duree: number; lieu: string }) => Promise<boolean>
  onVoir: () => void
}) {
  const [ouvert, setOuvert] = useState(false)
  const [date, setDate] = useState(creneau.date)
  const [heure, setHeure] = useState(creneau.heure)
  const [type, setType] = useState<TypeRdv>('telephone')
  const [duree, setDuree] = useState(30)
  const [lieu, setLieu] = useState(telephone ?? '')
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')

  if (dejaPose) {
    return (
      <span style={{ display: 'inline-flex', alignItems: 'center', gap: 9, flex: '0 0 auto' }}>
        <span style={{ borderRadius: 999, padding: '3px 10px', fontSize: '11px', fontWeight: 700, background: '#E7F2EA', color: VERT, whiteSpace: 'nowrap' }}>✓ À l'agenda</span>
        <button style={btn} onClick={onVoir}>Voir dans Rendez-vous →</button>
      </span>
    )
  }

  if (!ouvert) {
    return (
      <button style={{ ...primary, flex: '0 0 auto', whiteSpace: 'nowrap' }} onClick={() => setOuvert(true)}>
        📅 Mettre à l'agenda
      </button>
    )
  }

  return (
    <div style={{ width: '100%', marginTop: 12 }}>
      {creneau.sur === 'probable' && (
        <div style={{ background: '#FBF6EC', border: '1px solid rgba(138,98,21,.22)', borderRadius: 10, padding: '9px 12px', marginBottom: 12, fontSize: '12px', color: AMBRE, lineHeight: 1.5 }}>
          ⚠ Date lue dans une réponse en texte libre — vérifiez avant d'enregistrer.
          {!creneau.heure && " L'heure n'a pas été trouvée : indiquez-la."}
        </div>
      )}

      <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 12, marginBottom: 12 }}>
        <div><label style={lb}>Date</label><input type="date" value={date} onChange={(e) => { setErr(''); setDate(e.target.value) }} style={champ} /></div>
        <div><label style={lb}>Heure</label><input type="time" value={heure} onChange={(e) => { setErr(''); setHeure(e.target.value) }} style={champ} /></div>
      </div>

      <div style={{ marginBottom: 12 }}>
        <label style={lb}>Type de rendez-vous</label>
        <div style={{ display: 'flex', gap: 6 }}>
          {([['physique', '📍 Sur place'], ['telephone', '📞 Téléphone'], ['visio', '💻 Visio']] as const).map(([k, t]) => (
            <button key={k} onClick={() => setType(k)}
              style={{
                flex: 1, border: '1px solid ' + (type === k ? ACCENT : 'rgba(35,34,32,.16)'),
                background: type === k ? '#FBF3F4' : '#fff', color: type === k ? ACCENT : '#5C5950',
                borderRadius: 9, padding: '9px 4px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT,
              }}>{t}</button>
          ))}
        </div>
      </div>

      <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 12, marginBottom: 12 }}>
        <div>
          <label style={lb}>Durée</label>
          <select value={duree} onChange={(e) => setDuree(Number(e.target.value))} style={{ ...champ, cursor: 'pointer' }}>
            {[15, 30, 45, 60, 90, 120].map((n) => <option key={n} value={n}>{n < 60 ? `${n} minutes` : `${n / 60} h${n % 60 ? String(n % 60) : ''}`}</option>)}
          </select>
        </div>
        <div>
          <label style={lb}>Lieu ou numéro <span style={{ textTransform: 'none', letterSpacing: 0, fontWeight: 400 }}>(facultatif)</span></label>
          <input value={lieu} onChange={(e) => setLieu(e.target.value)} placeholder={type === 'telephone' ? 'Numéro à appeler' : type === 'visio' ? 'Lien de visio' : 'Adresse'} style={champ} />
        </div>
      </div>

      <div style={{ background: '#EFEDF6', border: '1px solid rgba(75,63,122,.2)', borderRadius: 10, padding: '10px 13px', marginBottom: 12, fontSize: '12.5px', color: VIOLET, lineHeight: 1.55 }}>
        <b>Ce que ça crée :</b> un rendez-vous dans l'agenda, un rappel interne la veille, et la ligne dans le fil du candidat.
        <b> Aucun e-mail ne part</b> — vous confirmerez au candidat quand vous le déciderez.
      </div>

      {err && <p style={{ fontSize: '12.5px', color: ACCENT, fontWeight: 600, margin: '0 0 10px' }}>⚠ {err}</p>}

      <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
        <button style={btn} onClick={() => { setOuvert(false); setErr('') }}>Annuler</button>
        <button style={{ ...primary, opacity: busy ? 0.6 : 1 }} disabled={busy}
          onClick={async () => {
            if (!date || !heure) { setErr("Indiquez la date et l'heure du rendez-vous."); return }
            setBusy(true)
            const ok = await onPoser({ date, heure, type, duree, lieu: lieu.trim() })
            setBusy(false)
            if (ok) setOuvert(false); else setErr("Le rendez-vous n'a pas pu être enregistré. Réessayez.")
          }}>{busy ? '…' : "Mettre à l'agenda"}</button>
      </div>
    </div>
  )
}

/** Le libellé « lundi 24 août à 11h00 » d'un créneau lu. */
export const libelleCreneau = (c: CreneauLu) => frJour(c.date) + (c.heure ? ` à ${c.heure.replace(':', 'h')}` : '')

/** Bordure et fond de la réponse porteuse d'un créneau, selon son état. */
export const teinteCreneau = (pose: boolean): React.CSSProperties =>
  pose ? { borderColor: 'rgba(26,102,41,.3)', background: '#FCFEFC' } : { borderColor: 'rgba(141,29,44,.28)', background: '#FDFBFA' }

export const BORDURE = BD
