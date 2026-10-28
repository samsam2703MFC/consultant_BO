/**
 * La ligne d'un candidat — son parcours, du premier contact à l'ouverture.
 *
 * Un candidat, une ligne. C'est le seul repère du CRM : le point plein dit où
 * on en est, le vert ce qui est franchi, le gris ce qui reste. La même ligne
 * sert dans la liste (compacte, sans libellés) et dans la modale (avec les
 * noms d'étape) — une seule vérité, deux tailles.
 */
import type { Candidate, Stage, Phase } from './data'
import { clamp, isSuccessClosure, phaseInk } from './data'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const GRIS = '#D8D2C6'

export function ParcoursLigne({ c, stages, libelles = false, onEtape, actif, phases = [], nomsPhases = 'aucun', dates }: {
  c: Candidate
  stages: Stage[]
  /** Afficher le nom de chaque étape sous son point (modale uniquement). */
  libelles?: boolean
  /** Rendre les étapes DÉJÀ FRANCHIES cliquables, pour les consulter. */
  onEtape?: (i: number) => void
  /** L'étape actuellement consultée, si ce n'est pas celle en cours. */
  actif?: number | null
  /** Phases du parcours (Paramètres → Étapes). Vide = pas de bande. */
  phases?: Phase[]
  /**
   * Noms de phase écrits dans les bandes :
   *  - 'aucun'    : bandes muettes, la couleur seule (défaut) ;
   *  - 'courante' : seule la phase du dossier est nommée — dans une liste de
   *                 vingt lignes, nommer les trois phases sur chaque ligne
   *                 ferait soixante étiquettes pour une seule information ;
   *  - 'toutes'   : la fiche, où il y a la place et une seule ligne.
   */
  nomsPhases?: 'aucun' | 'courante' | 'toutes'
  /** Petite date sous chaque point (la fiche : « 21/08 » sous une étape
   *  franchie, « en cours » sous la sienne) ; '' = rien. */
  dates?: (i: number) => string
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

  // La bande de phases coiffe la ligne. Les couleurs restent AU-DESSUS des
  // points et n'y touchent pas : les pastilles disent l'avancement (vert
  // franchi, ruby ici, gris à venir) et ce langage-là ne se négocie pas. Une
  // phase colorée qui repeindrait les points ferait perdre les deux lectures.
  const bandes = phases.map((ph, k) => ({
    ph,
    debut: ph.start,
    fin: (k + 1 < phases.length ? phases[k + 1].start : N) - 1,
  })).filter((b) => b.fin >= b.debut && b.debut < N)

  const ligne = (
    <div style={{ display: 'flex', alignItems: 'flex-start' }}>
      {stages.map((st, i) => {
        const e = etat(i)
        const avant = i > 0 ? etat(i - 1) : null
        // Toutes les étapes se consultent : une étape franchie pour relire et
        // renvoyer son message, une étape À VENIR pour préparer ses pièces ou
        // envoyer son message en avance (ce que faisait l'ancien tiroir).
        const consultable = !!onEtape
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
              title={consultable ? `Voir l'étape ${i + 1} · ${st.name}${i > ici ? ' (à venir)' : ''}` : undefined}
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
            {dates && !libelles && (
              <div className="crm-rail-date" style={{ fontSize: '9.5px', fontWeight: 700, marginTop: 3, height: 12, lineHeight: '12px', whiteSpace: 'nowrap', color: e === 'fait' ? VERT : e === 'ici' ? ACCENT : '#B8B2A8' }}>{dates(i)}</div>
            )}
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

  if (!bandes.length) return ligne
  // Une seule hauteur pour toute la rangée : si les bandes nommées étaient
  // plus hautes que les muettes, elles ne s'aligneraient plus entre elles.
  const nomme = nomsPhases !== 'aucun'
  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'stretch', gap: 3, marginBottom: nomme ? 9 : 6 }}>
        {bandes.map((b, k) => {
          // Une bande occupe exactement les colonnes de ses étapes : même
          // unité de largeur que les points, donc elle reste alignée sur eux
          // quelle que soit la largeur de l'écran.
          const n = Math.min(b.fin, N - 1) - b.debut + 1
          // Un parcours abouti n'est « dans » aucune phase au sens strict :
          // on nomme alors la dernière, sinon la ligne d'un dossier terminé
          // serait la seule sans nom de phase.
          const dedans = abouti ? k === bandes.length - 1 : ici >= b.debut && ici <= b.fin
          const ecrire = nomsPhases === 'toutes' || (nomsPhases === 'courante' && dedans)
          return (
            <div key={k} title={`${b.ph.name} · étapes ${b.debut + 1} à ${Math.min(b.fin, N - 1) + 1}`}
              style={{
                position: 'relative', flex: n, minWidth: 0, borderRadius: 999, height: nomme ? 17 : 6,
                display: 'flex', alignItems: 'center', justifyContent: 'center',
                overflow: 'hidden', whiteSpace: 'nowrap',
              }}>
              {/* La couleur est peinte sur un calque À PART, et l'atténuation
                  ne porte que sur lui. Estomper le bloc entier emportait le
                  nom de la phase avec le fond : « CONTRAT » devenait un
                  fantôme blanc sur abricot pâle. */}
              <span style={{
                position: 'absolute', inset: 0, borderRadius: 999, background: b.ph.color,
                // La phase où l'on se trouve est pleine, les autres s'effacent :
                // sur une liste de vingt lignes, c'est ce contraste qui donne
                // la position d'un coup d'œil, pas la couleur elle-même.
                opacity: dedans ? 1 : 0.26,
              }} />
              {ecrire && (
                <span style={{ position: 'relative', fontSize: '9.5px', fontWeight: 700, letterSpacing: '.04em', textTransform: 'uppercase', color: dedans ? phaseInk(b.ph.color) : '#6B665E', padding: '0 6px', overflow: 'hidden', textOverflow: 'ellipsis' }}>{b.ph.name}</span>
              )}
            </div>
          )
        })}
      </div>
      {ligne}
    </div>
  )
}
