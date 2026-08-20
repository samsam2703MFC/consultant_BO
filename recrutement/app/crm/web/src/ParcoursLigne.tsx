/**
 * La ligne d'un candidat — son parcours, du premier contact à l'ouverture.
 *
 * Un candidat, une ligne. C'est le seul repère du CRM : le point plein dit où
 * on en est, le vert ce qui est franchi, le gris ce qui reste. La même ligne
 * sert dans la liste (compacte, sans libellés) et dans la modale (avec les
 * noms d'étape) — une seule vérité, deux tailles.
 */
import type { Candidate, Stage } from './data'
import { clamp, isSuccessClosure } from './data'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const GRIS = '#D8D2C6'

export function ParcoursLigne({ c, stages, libelles = false, onEtape, actif }: {
  c: Candidate
  stages: Stage[]
  /** Afficher le nom de chaque étape sous son point (modale uniquement). */
  libelles?: boolean
  /** Rendre les étapes DÉJÀ FRANCHIES cliquables, pour les consulter. */
  onEtape?: (i: number) => void
  /** L'étape actuellement consultée, si ce n'est pas celle en cours. */
  actif?: number | null
}) {
  const N = stages.length
  const ici = clamp(c.stageIdx, N)
  const abouti = isSuccessClosure(c.closureReason)
  // Un parcours abouti est vert de bout en bout : la dernière étape n'est plus
  // « en cours », elle est franchie. Sans ça la ligne d'Yves resterait rouge
  // alors que sa boutique a ouvert.
  const etat = (i: number): 'fait' | 'ici' | 'reste' =>
    abouti ? 'fait' : i < ici ? 'fait' : i === ici ? 'ici' : 'reste'

  const taille = libelles ? 21 : 18

  return (
    <div style={{ display: 'flex', alignItems: 'flex-start' }}>
      {stages.map((st, i) => {
        const e = etat(i)
        const avant = i > 0 ? etat(i - 1) : null
        // On ne consulte que ce qui est derrière : une étape à venir n'a rien
        // à montrer, et la rendre cliquable laisserait croire le contraire.
        const consultable = !!onEtape && i <= ici
        const consulte = actif != null && actif === i
        return (
          // Colonnes de largeur ÉGALE, trait en position absolue : c'est la
          // seule façon de garder les libellés sous leur point. Laisser la
          // colonne s'ajuster au texte faisait chevaucher « Analyse &
          // validation du dossier » avec ses voisines.
          <div key={i} style={{ flex: 1, minWidth: 0, position: 'relative', textAlign: 'center' }}>
            {i > 0 && (
              <span style={{
                position: 'absolute', top: taille / 2 - 1, left: '-50%', width: '100%', height: 2,
                background: avant === 'reste' ? GRIS : VERT,
              }} />
            )}
            <span
              onClick={consultable ? (ev) => { ev.stopPropagation(); onEtape!(i) } : undefined}
              role={consultable ? 'button' : undefined}
              tabIndex={consultable ? 0 : undefined}
              onKeyDown={consultable ? (ev) => { if (ev.key === 'Enter') { ev.stopPropagation(); onEtape!(i) } } : undefined}
              title={consultable ? `Voir l'étape ${i + 1} · ${st.name}` : undefined}
              style={{
              position: 'relative', zIndex: 1,
              display: 'flex', alignItems: 'center', justifyContent: 'center',
              width: taille, height: taille, borderRadius: '50%', margin: '0 auto',
              fontSize: libelles ? '10px' : '9px', fontWeight: 700, boxSizing: 'border-box',
              background: e === 'fait' ? VERT : e === 'ici' ? ACCENT : '#fff',
              border: '2px solid ' + (e === 'fait' ? VERT : e === 'ici' ? ACCENT : GRIS),
              color: e === 'reste' ? '#8A847C' : '#fff',
              cursor: consultable ? 'pointer' : undefined,
              boxShadow: consulte ? '0 0 0 4px rgba(35,34,32,.22)' : e === 'ici' ? '0 0 0 4px rgba(141,29,44,.14)' : undefined,
            }}>{e === 'fait' ? '✓' : i + 1}</span>
            {libelles && (
              <div style={{
                fontSize: '9.5px', lineHeight: 1.3, marginTop: 7, padding: '0 3px',
                color: e === 'ici' ? '#232220' : '#8A847C', fontWeight: e === 'ici' ? 600 : 400,
                overflowWrap: 'anywhere',
              }}>{st.name}</div>
            )}
          </div>
        )
      })}
    </div>
  )
}
