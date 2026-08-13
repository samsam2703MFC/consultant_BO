/**
 * Le ruban de décision — le même geste sur chaque dossier, à tout moment.
 *
 * Trois questions de gauche à droite : on continue ou on arrête, quelle
 * action, par quel moyen. Rien d'autre. Les actions dispersées dans la fiche
 * (barre de verbes, bandeau « prochaine étape », renvois du fil) posaient la
 * même question de six manières ; ici elle est posée une fois.
 *
 * Le fil du dossier reste à droite, visible pendant tout le parcours du
 * ruban : on relit ce qui s'est dit AVANT de choisir quoi faire — c'était
 * tout l'intérêt de le garder sous les yeux.
 *
 * Le ruban ne fait rien lui-même : il appelle les envois et les écrans qui
 * existent déjà. Une seule décision, les mêmes routes qu'avant.
 */
import { useEffect, useState } from 'react'

const ACCENT = '#8D1D2C'
const BD = 'rgba(35,34,32,.1)'

export type WizCanal = 'email' | 'sms' | 'whatsapp'
export type WizAction = 'relancer' | 'rdv' | 'rappel' | 'valider' | 'ecrire'
export type WizCap = { ok: boolean; raison?: string }
/** Une ligne du fil, déjà mise en forme par la fiche. */
export type WizFil = { icon: string; title: string; sub: string }

const ACTIONS: { k: WizAction; nom: string; cta: string; aide: string }[] = [
  { k: 'relancer', nom: 'Relancer', cta: 'Envoyer et noter au fil', aide: "Le message de l'étape, par le canal choisi." },
  { k: 'rdv', nom: 'Rendez-vous', cta: 'Ouvrir le rendez-vous', aide: "Planifier le rendez-vous de l'étape suivante." },
  { k: 'rappel', nom: 'Rappel', cta: 'Poser le rappel', aide: 'Poser (ou déplacer) le prochain point de contact.' },
  { k: 'valider', nom: "Valider l'étape", cta: "Valider l'étape", aide: "Faire avancer le dossier à l'étape suivante." },
  { k: 'ecrire', nom: 'Écrire', cta: 'Composer le message', aide: 'Un message libre, hors modèle d’étape.' },
]

const CANAUX: { k: WizCanal; icone: string; nom: string }[] = [
  { k: 'email', icone: '✉', nom: 'E-mail' },
  { k: 'sms', icone: '💬', nom: 'SMS' },
  { k: 'whatsapp', icone: '🟢', nom: 'WhatsApp' },
]

/**
 * Un seul gabarit de pastille pour tout le ruban : même hauteur, même largeur,
 * mêmes coins. Des boutons de tailles différentes se lisent comme des
 * importances différentes — ici ce sont des choix de même rang, ils doivent
 * s'aligner en colonnes d'une ligne à l'autre (règle d'UI du projet).
 */
const H_CHIP = 34
const L_CHIP = 138
const chipStyle = (on: boolean, bloque = false): React.CSSProperties => ({
  display: 'inline-flex', alignItems: 'center', justifyContent: 'center',
  height: H_CHIP, width: L_CHIP, flex: '0 0 auto', boxSizing: 'border-box',
  border: '1px solid ' + (on ? ACCENT : 'rgba(35,34,32,.16)'),
  background: on ? ACCENT : '#fff', color: on ? '#fff' : bloque ? '#B8B2A8' : '#3A3833',
  borderRadius: 9, padding: '0 10px', fontSize: '12px', fontWeight: 600,
  cursor: bloque ? 'not-allowed' : 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap',
  overflow: 'hidden', textOverflow: 'ellipsis',
  opacity: bloque ? .55 : 1, textDecoration: bloque ? 'line-through' : 'none',
})

export function StageWizard({
  candidate, stageName, stageNum, stageTotal, caps, defauts, hasForm, apercu, fil,
  onStop, onRelancer, onRdv, onRappel, onValider, onEcrire,
}: {
  candidate: string
  stageName: string
  stageNum: number
  stageTotal: number
  caps: Record<WizCanal, WizCap>
  /** Canaux réglés sur l'étape : ce que le ruban propose d'emblée. */
  defauts: Record<WizCanal, boolean>
  hasForm: boolean
  /** Objet du modèle de l'étape, pour savoir ce qui va partir. */
  apercu: string
  fil: WizFil[]
  onStop: () => void
  onRelancer: (canaux: WizCanal[], avecFormulaire: boolean) => void
  onRdv: () => void
  onRappel: () => void
  onValider: () => void
  onEcrire: () => void
}) {
  const [suite, setSuite] = useState<boolean | null>(null)
  const [action, setAction] = useState<WizAction | null>(null)
  const [coche, setCoche] = useState<Record<WizCanal, boolean>>({ email: false, sms: false, whatsapp: false })
  const [avecForm, setAvecForm] = useState(true)
  // Changer de dossier remet le ruban à sa première question : une décision
  // prise sur quelqu'un d'autre n'a rien à faire ici.
  useEffect(() => {
    setSuite(null); setAction(null); setAvecForm(true)
    setCoche({ email: defauts.email && caps.email.ok, sms: defauts.sms && caps.sms.ok, whatsapp: defauts.whatsapp && caps.whatsapp.ok })
  }, [candidate])

  const act = ACTIONS.find((a) => a.k === action)
  const choisis = (Object.keys(coche) as WizCanal[]).filter((k) => coche[k] && caps[k].ok)
  const demandeCanal = action === 'relancer'
  const pret = action !== null && (!demandeCanal || choisis.length > 0)

  const lancer = () => {
    if (!pret) return
    if (action === 'relancer') onRelancer(choisis, avecForm)
    else if (action === 'rdv') onRdv()
    else if (action === 'rappel') onRappel()
    else if (action === 'valider') onValider()
    else if (action === 'ecrire') onEcrire()
  }

  const pas = (n: number, titre: string, fait: boolean, actif: boolean, contenu: React.ReactNode) => (
    <div style={{
      flex: 1, minWidth: 0, padding: '12px 15px', borderRight: '1px solid ' + BD,
      background: fait || actif ? '#fff' : 'transparent',
      boxShadow: actif ? 'inset 0 0 0 2px rgba(141,29,44,.8)' : undefined,
      opacity: !fait && !actif ? .5 : 1,
    }}>
      <div style={{ display: 'inline-flex', alignItems: 'center', gap: 7, fontSize: '10.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 9 }}>
        <span style={{
          width: 17, height: 17, borderRadius: '50%', display: 'inline-flex', alignItems: 'center', justifyContent: 'center',
          fontSize: '9.5px', letterSpacing: 0, background: fait ? '#1A6629' : actif ? ACCENT : '#E4DFD6', color: fait || actif ? '#fff' : '#5C5950',
        }}>{fait ? '✓' : n}</span>
        {titre}
      </div>
      <div>{contenu}</div>
    </div>
  )

  return (
    <div style={{ marginBottom: 22 }}>
      <div>
        {/* Les trois temps occupent toute la largeur : à l'étroit dans deux
            tiers d'écran, les pastilles passaient à la ligne et la décision
            se lisait sur trois hauteurs. */}
        <div style={{ display: 'flex', border: '1px solid ' + BD, borderRadius: 14, overflow: 'hidden', background: '#F9F8F5' }}>
          {pas(1, 'On continue ?', suite === true, suite === null, suite === true
            ? <button onClick={() => { setSuite(null); setAction(null) }} title="Revenir sur cette réponse"
              style={{ border: 'none', background: 'none', padding: 0, fontFamily: 'inherit', fontSize: '13.5px', fontWeight: 600, color: '#232220', cursor: 'pointer' }}>On continue</button>
            : (
              <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                <button onClick={() => setSuite(true)} style={chipStyle(false)}>On continue</button>
                <button onClick={onStop} style={{ ...chipStyle(false), color: '#9B2C2C', borderColor: 'rgba(155,44,44,.3)' }}>⛔ Stop</button>
              </div>
            ))}

          {pas(2, 'Quelle action ?', action !== null, suite === true && action === null, suite !== true
            ? <span style={{ fontSize: '12.5px', color: '#B8B2A8' }}>—</span>
            : action !== null
              ? <button onClick={() => setAction(null)} title="Changer d'action"
                style={{ border: 'none', background: 'none', padding: 0, fontFamily: 'inherit', fontSize: '13.5px', fontWeight: 600, color: '#232220', cursor: 'pointer' }}>{act?.nom}</button>
              : (
                <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                  {ACTIONS.map((a) => <button key={a.k} title={a.aide} onClick={() => setAction(a.k)} style={chipStyle(false)}>{a.nom}</button>)}
                </div>
              ))}

          {pas(3, demandeCanal ? 'Par quel moyen ?' : 'Ce qui va se passer', false, suite === true && action !== null, action === null
            ? <span style={{ fontSize: '12.5px', color: '#B8B2A8' }}>—</span>
            : demandeCanal
              ? (
                <>
                  <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                    {CANAUX.map((c) => {
                      const bloque = !caps[c.k].ok
                      return (
                        <button key={c.k} disabled={bloque} title={bloque ? caps[c.k].raison : undefined}
                          onClick={() => setCoche((v) => ({ ...v, [c.k]: !v[c.k] }))}
                          style={chipStyle(coche[c.k] && !bloque, bloque)}>{c.icone} {c.nom}</button>
                      )
                    })}
                  </div>
                  {/* Trois canaux barrés sans un mot laisseraient chercher
                      pourquoi : le motif du premier suffit à orienter. */}
                  {!CANAUX.some((c) => caps[c.k].ok) && (
                    <div style={{ fontSize: '11.5px', color: '#9B2C2C', marginTop: 7, lineHeight: 1.45 }}>
                      {caps.email.raison || caps.sms.raison || 'Aucun canal disponible sur cette étape.'}
                    </div>
                  )}
                </>
              )
              : <span style={{ fontSize: '12.5px', color: '#5C5950', lineHeight: 1.45 }}>{act?.aide}</span>)}
        </div>

        {/* Ce qui va réellement partir : on ne confirme pas à l'aveugle. */}
        {action === 'relancer' && choisis.length > 0 && (
          <div style={{ marginTop: 11, background: '#F9F8F5', border: '1px solid ' + BD, borderRadius: 12, padding: '11px 14px' }}>
            <div style={{ fontSize: '11.5px', color: '#8A847C', marginBottom: 5 }}>
              Message de l'étape « {stageName} » · {choisis.map((k) => CANAUX.find((c) => c.k === k)!.nom).join(' + ')}
            </div>
            {choisis.includes('email') && apercu && (
              <div style={{ fontSize: '13px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{apercu}</div>
            )}
            {hasForm && (
              <label style={{ display: 'inline-flex', alignItems: 'center', gap: 7, marginTop: 8, fontSize: '12.5px', cursor: 'pointer' }}>
                <input type="checkbox" checked={avecForm} onChange={(e) => setAvecForm(e.target.checked)} />
                Joindre le lien du questionnaire
              </label>
            )}
          </div>
        )}

        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, marginTop: 12, flexWrap: 'wrap' }}>
          {/* Mêmes coins, même hauteur, même largeur que les pastilles du
              ruban : deux boutons de tailles différentes se liraient comme
              deux importances différentes. */}
          <button onClick={onStop} style={{ ...chipStyle(false), width: 'auto', minWidth: L_CHIP, padding: '0 16px', color: '#9B2C2C', borderColor: 'rgba(155,44,44,.3)' }}>
            ⛔ Stop — arrêter ou requalifier
          </button>
          <button onClick={lancer} disabled={!pret}
            style={{
              ...chipStyle(false), width: 'auto', minWidth: L_CHIP, padding: '0 20px', fontSize: '12.5px',
              border: 'none', background: pret ? ACCENT : '#F1ECE4', color: pret ? '#fff' : '#B8B2A8',
              cursor: pret ? 'pointer' : 'default',
            }}>{act?.cta ?? 'Confirmer'}</button>
        </div>
      </div>

      {/* Le fil sous le ruban, sur toute la largeur : le détail de chaque
          échange tient enfin sur une ligne au lieu d'être coupé dans une
          colonne de 300 px. */}
      <div style={{ marginTop: 16, borderTop: '1px solid ' + BD, paddingTop: 13 }}>
        <div style={{ fontSize: '11px', letterSpacing: '.12em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 9 }}>
          Fil du dossier · étape {stageNum}/{stageTotal}
        </div>
        {fil.length === 0
          ? <div style={{ fontSize: '12.5px', color: '#B8B2A8' }}>Rien d'échangé pour l'instant.</div>
          : fil.map((f, i) => (
            <div key={i} style={{ display: 'flex', alignItems: 'center', gap: 11, padding: '8px 0', borderTop: i ? '1px solid rgba(35,34,32,.07)' : 'none' }}>
              <span style={{ width: 24, height: 24, flex: '0 0 auto', borderRadius: 7, background: '#F9F8F5', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 11 }}>{f.icon}</span>
              <div style={{ flex: 1, minWidth: 0, fontSize: '12.5px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{f.title}</div>
              {/* Colonne de largeur FIXE : le détail reste aligné d'une ligne
                  à l'autre, quelle que soit la longueur du titre. */}
              <div style={{ width: 260, flex: '0 0 auto', fontSize: '11.5px', color: '#8A847C', textAlign: 'right', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{f.sub}</div>
            </div>
          ))}
      </div>
    </div>
  )
}
