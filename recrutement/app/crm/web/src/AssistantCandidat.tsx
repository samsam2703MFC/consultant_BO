/**
 * Assistant candidat — du premier contact jusqu'au DIP (client, 12 déc. 2026 : « 1 assistant du contact au DIP,
 * 2e assistant candidat franchisé du DIP à l'ouverture » ; maquette `docs/maquettes/assistants-parcours/`, A et B).
 *
 * Les étapes sont celles du parcours (Paramètres → Étapes) AVANT la première étape « DIP » ; sans étape DIP, tout le
 * parcours. Chaque geste est celui de la fiche (`a`, les props que App lui passe pour le dossier ouvert) : voir
 * `PanneauEtape`. La dernière étape validée passe la main à l'assistant candidat franchisé.
 */
import { useEffect, useMemo, useRef } from 'react'
import type { Candidate, Phase, Stage } from './data'
import { clamp, dateEtape, estFerme, phaseDe } from './data'
import type { FicheProps } from './FicheCandidat'
import { PanneauEtape, btnEtape, useEchapAssistant } from './PanneauEtape'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const LIGNE = '#e6e0d8'
const MUT = '#7A736A'
const SEC = '#5C5852'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"

const sansAccent = (t: string) => t.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const jm = (s?: string | null) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s ?? ''); return m ? `${m[3]}/${m[2]}` : '' }
const initiales = (n: string) => n.split(/\s+/).filter(Boolean).slice(0, 2).map((m) => m[0]?.toUpperCase() ?? '').join('')

/** Index de la première étape « DIP » ; -1 sans étape DIP. */
export const indexDip = (stages: Stage[]) => stages.findIndex((s) => /\bdip\b/.test(sansAccent(s.name)))

export default function AssistantCandidat({ candidates, stages, phases = [], nom, a, couvert, onCandidat, onClose, onFiche, onSuivant }: {
  candidates: Candidate[]
  stages: Stage[]
  /** Les phases du parcours : leurs couleurs bordent les étapes de la frise (client : « garder les codes couleur »). */
  phases?: Phase[]
  /** Le candidat du dossier ouvert. */
  nom: string
  /** Les props de la fiche pour ce dossier (null le temps que le dossier s'ouvre). */
  a: FicheProps | null
  /** Une fenêtre est ouverte par-dessus (aperçu d'e-mail, Écrire, rendez-vous…) : Échap est pour elle. */
  couvert: boolean
  onCandidat: (nom: string) => void
  onClose: () => void
  /** Afficher la fiche par-dessus l'assistant. */
  onFiche: () => void
  /** Passer à l'assistant candidat franchisé (étape DIP). */
  onSuivant: (nom: string) => void
}) {
  const N = stages.length
  const di = indexDip(stages)
  const fin = di > 0 ? di - 1 : N - 1
  const c = candidates.find((x) => x.name === nom) ?? null
  const ici = c ? clamp(c.stageIdx, N) : 0
  const vue = a?.vue != null && a.vue >= 0 && a.vue < N ? a.vue : ici
  const auDip = di >= 0 && ici >= di
  const liste = useMemo(() => candidates.filter((x) => (!estFerme(x) && (di < 0 || clamp(x.stageIdx, N) < di)) || x.name === nom)
    .sort((p, q) => p.name.localeCompare(q.name)), [candidates, di, N, nom])

  useEchapAssistant(couvert, onClose)
  // « Valider l'étape et ouvrir l'assistant candidat franchisé » : la main passe quand l'étape a VRAIMENT avancé
  // (la validation peut être annulée — rendez-vous manquant —, et l'état n'est relu qu'au rendu suivant).
  const attendSuivant = useRef(false)
  useEffect(() => { if (attendSuivant.current && di >= 0 && ici >= di) { attendSuivant.current = false; onSuivant(nom) } }, [ici])   // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { attendSuivant.current = false }, [nom])

  const frise = useRef<HTMLOListElement>(null)
  useEffect(() => { frise.current?.querySelector('[aria-current="step"]')?.scrollIntoView?.({ block: 'nearest' }) }, [vue, nom])

  const montrer = (k: number) => a?.onVue?.(k === ici ? null : k)
  const pas = (k: number, compact = false) => {
    if (!c) return null
    const st = stages[k]
    const fait = k < ici
    const courant = k === ici && !c.closed
    const date = k < ici ? jm(dateEtape(c, k)) : ''
    const actif = k === vue
    const ph = phaseDe(phases, k)
    return (
      <li key={k} aria-current={actif ? 'step' : undefined} style={ph && !compact ? { borderLeft: `3px solid ${ph.color}`, borderRadius: 2, paddingLeft: 3 } : undefined}>
        <button type="button" onClick={() => montrer(k)} className="crm-af-pas"
          style={{ display: 'grid', gridTemplateColumns: compact ? '22px auto' : '40px 22px 1fr', gap: 6, alignItems: 'start', width: '100%', textAlign: 'left', border: 'none', borderRadius: 9, padding: '7px 6px', background: actif ? '#F6EDEE' : 'transparent', cursor: 'pointer', fontFamily: FONT, color: '#1C1A17' }}>
          {!compact && <span style={{ fontSize: 11, color: MUT, paddingTop: 3 }}>{date}</span>}
          <span style={{ width: 20, height: 20, borderRadius: '50%', boxSizing: 'border-box', fontSize: 10.5, display: 'inline-flex', alignItems: 'center', justifyContent: 'center',
            background: fait ? '#E3EFE6' : courant ? ACCENT : '#fff', color: fait ? VERT : courant ? '#fff' : MUT, border: `1px solid ${fait ? '#E3EFE6' : courant ? ACCENT : LIGNE}` }}>{fait ? '✓' : k + 1}</span>
          <span style={{ minWidth: 0 }}>
            <span style={{ display: 'block', fontSize: 13 }}>{st?.name}</span>
            {!compact && <span className="crm-af-sous" style={{ display: 'block', fontSize: 11.5, color: courant ? ACCENT : MUT }}>
              {fait ? `validée${date ? ` le ${date}` : ''}` : courant ? (a?.bloque ? 'à compléter' : 'en cours') : c.closed && k === ici ? 'parcours arrêté' : 'à venir'}</span>}
          </span>
        </button>
      </li>
    )
  }
  const etapes = Array.from({ length: fin + 1 }, (_, k) => k)

  return (
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex: 230, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: '20px 16px' }}>
      <div onClick={() => { if (!couvert) onClose() }} style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,.42)', backdropFilter: 'blur(2px)' }} />
      <div className="crm-modal-card crm-af" style={{ position: 'relative', width: 'min(1240px, 96vw)', height: 'min(860px, 92vh)', display: 'flex', flexDirection: 'column', boxSizing: 'border-box', background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, boxShadow: '0 30px 60px -20px rgba(0,0,0,.4)', fontFamily: FONT, color: '#1C1A17', overflow: 'hidden' }}>
        <header className="crm-af-tete" style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '14px 20px', borderBottom: `1px solid ${LIGNE}`, flexWrap: 'wrap' }}>
          <span aria-hidden="true" style={{ width: 40, height: 40, flex: '0 0 auto', borderRadius: '50%', background: '#EDE7DE', color: SEC, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 14 }}>{initiales(nom)}</span>
          <span style={{ display: 'flex', flexDirection: 'column', flex: '1 1 220px', minWidth: 0 }}>
            <span style={{ fontSize: 17 }} title="Du premier contact jusqu’au DIP, avec les gestes de la fiche">{nom}</span>
            <span style={{ fontSize: 12.5, color: SEC, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>Assistant candidat{c?.zone ? ` · ${c.zone}` : ''}</span>
          </span>
          {c?.lang && c.lang !== 'fr' && <span style={{ borderRadius: 6, background: '#EDE7DE', fontSize: 12, padding: '4px 8px' }}>{c.lang.toUpperCase()}</span>}
          <button type="button" onClick={onFiche} style={btnEtape()}>Ouvrir la fiche ↗</button>
          <select value={nom} onChange={(e) => { if (e.target.value) onCandidat(e.target.value) }} aria-label="Candidat"
            style={{ border: `1px solid ${LIGNE}`, borderRadius: 8, padding: '7px 10px', fontSize: 13, fontFamily: FONT, background: '#fff', width: 220, maxWidth: '100%' }}>
            {liste.map((x) => <option key={x.name} value={x.name}>{x.name}{x.zone ? ` · ${x.zone}` : ''} — étape {clamp(x.stageIdx, N) + 1}/{N}</option>)}
          </select>
          <button type="button" onClick={onClose} aria-label="Fermer l’assistant" style={{ width: 32, height: 32, border: 'none', borderRadius: 8, background: '#EDE7DE', cursor: 'pointer', fontSize: 14 }}>✕</button>
        </header>

        <div className="crm-af-corps" style={{ display: 'flex', flex: '1 1 auto', minHeight: 0 }}>
          <div className="crm-af-frise" style={{ width: 300, flex: '0 0 auto', boxSizing: 'border-box', background: '#FBF9F5', borderRight: `1px solid ${LIGNE}`, overflowY: 'auto', padding: '12px 10px' }}>
            <div style={{ fontSize: 10.5, letterSpacing: '.08em', textTransform: 'uppercase', color: MUT, margin: '2px 6px 8px' }}>{di >= 0 ? 'Du contact au DIP' : 'Le parcours'}</div>
            <ol ref={frise} style={{ listStyle: 'none', margin: 0, padding: 0, display: 'flex', flexDirection: 'column', gap: 2 }}>
              {etapes.flatMap((k) => [
                phases.some((p) => p.start === k) ? (
                  <li key={'ph' + k} aria-hidden="true" style={{ fontSize: 10, letterSpacing: '.08em', textTransform: 'uppercase', color: phaseDe(phases, k)!.color, margin: '10px 6px 2px' }}>{phaseDe(phases, k)!.name}</li>
                ) : null,
                c && k === ici && !c.closed ? (
                  <li key={'auj' + k} aria-hidden="true" style={{ display: 'flex', alignItems: 'center', gap: 8, margin: '6px 0' }}>
                    <span style={{ background: ACCENT, color: '#fff', borderRadius: 6, fontSize: 11, padding: '1px 7px' }}>Aujourd’hui</span>
                    <i style={{ flex: 1, borderTop: '1px solid #B8B2A8' }} />
                  </li>
                ) : null,
                pas(k),
              ])}
              {di >= 0 && (
                <li key="dip">
                  <button type="button" onClick={() => onSuivant(nom)} disabled={!auDip}
                    style={{ display: 'grid', gridTemplateColumns: '40px 22px 1fr', gap: 6, width: '100%', textAlign: 'left', border: 'none', background: 'transparent', padding: '7px 6px', fontFamily: FONT, cursor: auDip ? 'pointer' : 'default', color: '#1C1A17' }}>
                    <span />
                    <span style={{ width: 20, height: 20, borderRadius: '50%', border: `1px solid ${LIGNE}`, fontSize: 11, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', color: MUT }}>→</span>
                    <span><span style={{ display: 'block', fontSize: 13 }}>{stages[di]?.name}</span>
                      <span style={{ display: 'block', fontSize: 11.5, color: auDip ? ACCENT : MUT }}>{auDip ? 'Assistant candidat franchisé ›' : 'passe à l’assistant candidat franchisé'}</span></span>
                  </button>
                </li>
              )}
            </ol>
          </div>
          <ol className="crm-af-rail" style={{ display: 'flex', flexDirection: 'column', listStyle: 'none', margin: 0, padding: 0 }}>{etapes.map((k) => pas(k, true))}</ol>

          <div className="crm-af-centre" style={{ flex: '1 1 auto', minWidth: 0, overflowY: 'auto', padding: '20px 24px' }}>
            {!c && <div style={{ fontSize: 13, color: MUT }}>Candidat introuvable.</div>}
            {c && !a && <div style={{ fontSize: 13, color: MUT }}>Ouverture du dossier…</div>}
            {c && a && auDip && (
              <div style={{ display: 'flex', alignItems: 'center', gap: 12, background: '#E3EFE6', color: VERT, borderRadius: 12, padding: '12px 14px', marginBottom: 14, flexWrap: 'wrap' }}>
                <span style={{ flex: '1 1 200px' }}>Ce dossier est à l’étape « {stages[ici]?.name} » : la suite se fait dans l’assistant candidat franchisé.</span>
                <button type="button" onClick={() => onSuivant(nom)} style={btnEtape(true)}>Assistant candidat franchisé →</button>
              </div>
            )}
            {c && a && vue <= fin && (
              <PanneauEtape c={c} stages={stages} i={vue} a={a}
                dedie={/immersion/.test(sansAccent(stages[vue]?.name ?? '')) && a.immersion ? <div style={{ border: `1px solid ${LIGNE}`, borderRadius: 12, padding: '12px 14px' }}>{a.immersion}</div> : undefined}
                finale={di > 0 && vue === fin && ici === fin ? { libelle: `✓ Valider l’étape et ouvrir l’assistant candidat franchisé →`, apres: () => { attendSuivant.current = true } } : undefined} />
            )}
          </div>
        </div>
      </div>
    </div>
  )
}
