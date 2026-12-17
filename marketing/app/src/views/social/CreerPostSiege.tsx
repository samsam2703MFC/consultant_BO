import { useState } from 'react'
import './social.css'
import './trooper-siege.css'
import PostView from './PostView'
import type { PostViewProps } from './PostView'
import TrooperSiege from './TrooperSiege'
import type { PhaseSiege } from './TrooperSiege'

/**
 * « Créer un post » du siège (17/12/2026, maquette docs/maquettes/trooper-siege-tous-magasins) : les onglets du franchisé,
 * Trooper · Ses propositions · Moi-même. « Moi-même » est l'éditeur du siège, inchangé ; un post qu'on rouvre (`?id=`)
 * s'ouvre directement dans l'éditeur, sans onglets.
 */
export default function CreerPostSiege(props: PostViewProps) {
  const rouvert = !!new URLSearchParams(window.location.search).get('id')
  const [qui, setQui] = useState<'trooper' | 'moi'>('trooper')
  const [phase, setPhase] = useState<PhaseSiege>('questions')
  const [nProps, setNProps] = useState(0)
  if (rouvert) return <PostView {...props} />

  const onglet = qui === 'moi' ? 'moi' : phase === 'questions' ? 'trooper' : 'propositions'
  const onglets = (
    <div className="seg" role="group" aria-label="Qui prépare le post">
      <button type="button" className={onglet === 'trooper' ? 'is-on' : ''} aria-pressed={onglet === 'trooper'} onClick={() => (setQui('trooper'), setPhase('questions'))}>
        Trooper
      </button>
      <button
        type="button"
        className={onglet === 'propositions' ? 'is-on' : ''}
        aria-pressed={onglet === 'propositions'}
        disabled={!nProps}
        title={nProps ? undefined : 'Demande-lui d’abord des posts'}
        onClick={() => (setQui('trooper'), setPhase('propositions'))}
      >
        Ses propositions
      </button>
      <button type="button" className={onglet === 'moi' ? 'is-on' : ''} aria-pressed={onglet === 'moi'} onClick={() => setQui('moi')}>
        Moi-même
      </button>
    </div>
  )
  const retour = () => (props.onRetour ? props.onRetour() : window.history.back())
  return (
    <div className="social-native cps">
      {qui === 'moi' ? (
        <div className="cps__onglets">{onglets}</div>
      ) : (
        <div className="cps__tete">
          <button type="button" className="btn btn--ghost btn--sm" onClick={retour}>
            ← Calendrier
          </button>
          <span className="cps__titre">Créer un post</span>
          {onglets}
        </div>
      )}
      {/* Trooper reste monté pendant « Moi-même » : ses propositions ne se perdent pas en changeant d'onglet. */}
      <div hidden={qui === 'moi'}>
        <TrooperSiege
          phase={phase}
          onPhase={setPhase}
          onPropositions={setNProps}
          onCalendrier={props.onCalendrier ?? retour}
          onMoiMeme={() => setQui('moi')}
        />
      </div>
      {qui === 'moi' ? <PostView {...props} /> : null}
    </div>
  )
}
