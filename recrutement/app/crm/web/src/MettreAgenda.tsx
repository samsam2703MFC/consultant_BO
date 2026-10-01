/**
 * « Mettre à l'agenda » un créneau proposé dans une réponse de questionnaire.
 *
 * Ce n'est plus qu'un bouton : il ouvre LE formulaire de rendez-vous
 * (RendezVousForm), pré-rempli avec la date et l'heure lues dans la réponse.
 * Il avait ses propres champs — un troisième formulaire de rendez-vous, qui
 * promettait « aucun e-mail ne part » alors que le serveur en envoyait un.
 * La case « prévenir le candidat » du formulaire est décochée d'emblée :
 * poser le créneau reste un geste interne, confirmer en est un autre.
 *
 * Une fois posé, le bouton cède la place à l'état — l'anti-doublon : à
 * plusieurs consultants sur la même fiche, c'est le geste le plus facile à
 * refaire deux fois.
 */
import type { CreneauLu } from './data'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

const btn: React.CSSProperties = {
  border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999,
  padding: '7px 13px', fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT,
}
const primary: React.CSSProperties = { ...btn, background: ACCENT, borderColor: ACCENT, color: '#fff' }

const frJour = (iso: string) => {
  const d = new Date(iso + 'T00:00:00')
  return Number.isFinite(d.getTime()) ? d.toLocaleDateString('fr-BE', { weekday: 'long', day: '2-digit', month: 'long' }) : iso
}

export function MettreAgenda({ dejaPose, onOuvrir, onVoir }: {
  /** Déjà à l'agenda : on n'offre plus de le reposer. */
  dejaPose?: { quand: string } | null
  /** Ouvre le formulaire de rendez-vous pré-rempli. */
  onOuvrir: () => void
  onVoir: () => void
}) {
  if (dejaPose) {
    return (
      <span style={{ display: 'inline-flex', alignItems: 'center', gap: 9, flex: '0 0 auto' }}>
        <span style={{ borderRadius: 999, padding: '3px 10px', fontSize: '11px', fontWeight: 700, background: '#E7F2EA', color: VERT, whiteSpace: 'nowrap' }}>✓ À l'agenda</span>
        <button style={btn} onClick={onVoir}>Voir dans Rendez-vous →</button>
      </span>
    )
  }
  return (
    <button style={{ ...primary, flex: '0 0 auto', whiteSpace: 'nowrap' }} onClick={onOuvrir}>
      📅 Mettre à l'agenda
    </button>
  )
}

/** Le libellé « lundi 24 août à 11h00 » d'un créneau lu. */
export const libelleCreneau = (c: CreneauLu) => frJour(c.date) + (c.heure ? ` à ${c.heure.replace(':', 'h')}` : '')
