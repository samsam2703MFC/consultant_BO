/**
 * Le rail du dossier — où en est cette personne, du premier appel à l'ouverture.
 *
 * Le CRM sait tout cela, mais éparpillé : le statut contact/candidat dans un
 * onglet, la priorité dans une pastille, l'étape dans une barre, la clôture
 * dans un bandeau. Quatre endroits pour une seule question — « on en est où ? ».
 *
 * Cinq stations, lues des données existantes, rien de nouveau en base. Chaque
 * station reste CLIQUABLE même en avance ou en arrière : un rail qui interdit
 * de revenir en arrière n'est plus un repère, c'est une prison.
 */
import type { Candidate, Stage } from './data'
import { clamp, isCandidat, isSuccessClosure } from './data'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const BD = 'rgba(35,34,32,.12)'

export type RailStation = 'arrivee' | 'qualifier' | 'parcours' | 'decision' | 'ouverture'

/** État d'une station : faite, en cours, ou pas encore atteinte. */
type Etat = 'fait' | 'on' | 'gris'

export function DossierRail({ c, stages, onAller }: {
  c: Candidate
  stages: Stage[]
  /** Le clic ne « fait » rien : il emmène là où la station se travaille. */
  onAller: (s: RailStation) => void
}) {
  const N = stages.length
  const sidx = clamp(c.stageIdx, N)
  const candidat = isCandidat(c, stages)
  const classe = !!(c.priority ?? '').trim()
  const abouti = isSuccessClosure(c.closureReason)
  const clos = !!c.closed

  // Une station est « faite » quand ce qu'elle demande est acquis, pas quand on
  // est passé devant : un contact classé A a bien qualifié, même sans appel.
  const etat = (s: RailStation): Etat => {
    switch (s) {
      case 'arrivee': return 'fait'
      case 'qualifier': return classe ? (candidat ? 'fait' : 'on') : 'on'
      case 'parcours': return clos ? 'fait' : candidat ? 'on' : 'gris'
      case 'decision': return clos ? (abouti ? 'fait' : 'on') : candidat && sidx >= N - 1 ? 'on' : 'gris'
      case 'ouverture': return abouti ? 'on' : 'gris'
    }
  }

  const valeur = (s: RailStation): string => {
    switch (s) {
      case 'arrivee': return (c.source ?? '').trim() || 'Saisie manuelle'
      case 'qualifier': return classe ? `Priorité ${c.priority}` : 'À classer'
      case 'parcours': return candidat || clos ? `Étape ${sidx + 1}/${N} · ${stages[sidx]?.name ?? ''}` : '—'
      case 'decision': return clos ? (abouti ? 'Parcours abouti' : (c.closureReason || 'Arrêté')) : '—'
      case 'ouverture': return abouti ? 'Boutique ouverte' : '—'
    }
  }

  const STATIONS: { k: RailStation; n: number; titre: string }[] = [
    { k: 'arrivee', n: 1, titre: 'Arrivée' },
    { k: 'qualifier', n: 2, titre: 'Qualifier' },
    { k: 'parcours', n: 3, titre: 'Parcours' },
    { k: 'decision', n: 4, titre: 'Décision' },
    { k: 'ouverture', n: 5, titre: 'Ouverture' },
  ]

  return (
    <div style={{ display: 'flex', border: '1px solid ' + BD, borderRadius: 12, overflow: 'hidden', background: '#F9F8F5', marginBottom: 16 }}>
      {STATIONS.map((s) => {
        const e = etat(s.k)
        return (
          <button key={s.k} onClick={() => onAller(s.k)} title={`Aller à « ${s.titre} »`}
            style={{
              flex: 1, minWidth: 0, textAlign: 'left', fontFamily: 'inherit', cursor: 'pointer',
              padding: '9px 12px', border: 'none', borderRight: '1px solid ' + BD,
              background: e === 'gris' ? 'transparent' : '#fff',
              boxShadow: e === 'on' ? 'inset 0 0 0 2px rgba(141,29,44,.85)' : undefined,
              opacity: e === 'gris' ? .5 : 1,
            }}>
            <span style={{ display: 'flex', alignItems: 'center', gap: 6, fontSize: '10px', letterSpacing: '.09em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600 }}>
              <span style={{
                width: 15, height: 15, borderRadius: '50%', display: 'inline-flex', alignItems: 'center', justifyContent: 'center',
                fontSize: '9px', letterSpacing: 0, fontWeight: 600,
                background: e === 'fait' ? VERT : e === 'on' ? ACCENT : '#E4DFD6',
                color: e === 'gris' ? '#5C5950' : '#fff',
              }}>{e === 'fait' ? '✓' : s.n}</span>
              {s.titre}
            </span>
            <span style={{ display: 'block', fontSize: '12.5px', fontWeight: 600, marginTop: 4, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
              {valeur(s.k)}
            </span>
          </button>
        )
      })}
    </div>
  )
}
