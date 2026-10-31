/**
 * Assistant DIP → contrat (client, oct. 2026 : « faire un assistant : créer un DIP avec les
 * variables générales, ensuite une fois le DIP signé nous allons au contrat et ses
 * variables qui s'appliquent ; on a la période de 31 jours de blocage »).
 *
 * Cinq étapes pour UN candidat : 1. le DIP (les conditions du réseau / de son lieu qui
 * s'appliqueront, puis Générer) · 2. remise et signature du DIP (n°, date de remise —
 * retenue pour le candidat, le contrat la cite à l'article 28 —, envoi DocuSign) · 3. les
 * 31 jours de blocage · 4. le contrat de franchise et le contrat d'associé (grisés tant que
 * le délai court) · 5. les avenants. Rien ne se génère ici : chaque bouton ouvre LA
 * fenêtre Générer (GenererDossier, par App), avec ses variables, son aperçu et son PDF.
 *
 * « Prêt de la marque » (client, 31 oct. 2026 : « à la validation du DIP, s'il y a un prêt
 * de la marque, un toggle qui ouvre alors le pacte et la convention de prêt ») : interrupteur
 * à l'étape 2, retenu pour le candidat sous la clé `pacte_pret` (la condition du pacte
 * d'actionnaires). Activé, l'étape 4 génère AUSSI la convention de prêt et le pacte
 * d'actionnaires, avec le contrat.
 */
import { useEffect, useMemo, useState } from 'react'
import { lireDocTermes, lireDocValeurs, retenirDocValeurs, type DocTemplate, type DocTermes, type LegalSuivi } from './api'
import { clamp, dateEtape, type Candidate, type Stage } from './data'
import { defsConditions, GROUPES } from './ConditionsContrat'
import { annexesDe, dateFr, DELAI_DIP_JOURS, finDelaiDip } from './GenererDossier'

/** Une génération demandée à App : le modèle (par son code), le candidat, l'étape. */
export type DemandeGeneration = { code: string; cand: string; etape: string; avec?: string[]; initiales?: Record<string, string>; sansDeja?: boolean }

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const AMBRE = '#A4520F'
const MUT = '#86868B'
const LIGNE = 'rgba(60,60,67,.1)'
const FONT = "'Inter',-apple-system,system-ui,sans-serif"
const btn = (plein: boolean, actif = true): React.CSSProperties => ({ border: '0.5px solid transparent', borderRadius: 9, padding: '9px 15px', fontSize: 13, fontWeight: 500, fontFamily: FONT, cursor: actif ? 'pointer' : 'default', opacity: actif ? 1 : .55, background: plein ? ACCENT : '#F2F2F7', color: plein ? '#fff' : '#1D1D1F' })
const input: React.CSSProperties = { boxSizing: 'border-box', fontFamily: FONT, fontSize: 13, color: '#1D1D1F', background: '#fff', border: '1px solid rgba(60,60,67,.14)', borderRadius: 9, padding: '7px 10px' }

const jourLong = (d: Date) => d.toLocaleDateString('fr-BE', { day: 'numeric', month: 'long', year: 'numeric' })
const court = (d: Date | null) => (d ? d.toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit', year: 'numeric' }) : '')
const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
const deIso = (s?: string | null): Date | null => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s ?? ''); return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null }

const ETAPES = ['Le DIP', 'Remise du DIP', `${DELAI_DIP_JOURS} jours`, 'Contrat', 'Avenants'] as const

export default function AssistantContrat({ candidates, stages, templates, suivi, initial, dipIdx, sigIdx, onGenerer, onAvenant, onOuvrir, onClose, onMaj }: {
  candidates: Candidate[]; stages: Stage[]; templates: DocTemplate[]; suivi: LegalSuivi | null
  /** Candidat de la ligne choisie ('' = à choisir). */
  initial: string
  dipIdx: number; sigIdx: number
  onGenerer: (d: DemandeGeneration) => void
  onAvenant: (nom: string) => void
  onOuvrir: (idx: number) => void
  onClose: () => void
  /** Un réglage retenu pour le candidat a changé (prêt de la marque) : le suivi se relit. */
  onMaj?: () => void
}) {
  const ouverts = useMemo(() => candidates.map((c, idx) => ({ c, idx })).filter(({ c }) => !c.closed || c.name === initial)
    .sort((a, b) => b.c.stageIdx - a.c.stageIdx || a.c.name.localeCompare(b.c.name, 'fr')), [candidates, initial])
  const [nom, setNom] = useState(initial)
  const sel = ouverts.find((x) => x.c.name === nom) ?? null
  const c = sel?.c ?? null
  const [vals, setVals] = useState<Record<string, string>>({})
  const [termes, setTermes] = useState<DocTermes | null>(null)
  useEffect(() => { void lireDocTermes().then(setTermes) }, [])
  useEffect(() => { let v = true; if (!nom) { setVals({}); return } void lireDocValeurs(nom).then((x) => { if (v) setVals(x) }); return () => { v = false } }, [nom, suivi])

  const docs = (c && suivi?.docs[c.name]) || {}
  const ds = (c && suivi?.docusign[c.name]) || []
  const N = stages.length
  const i = c ? clamp(c.closed ? (c.closedStageIdx ?? c.stageIdx) : c.stageIdx, N) : 0
  const dipRemis = c && dipIdx >= 0 && i > dipIdx ? deIso(dateEtape(c, dipIdx)) : null
  const remise = dateFr(vals.date_signature_dip) ?? dipRemis
  const fin = remise ? finDelaiDip(remise) : null
  const auj = new Date(); auj.setHours(0, 0, 0, 0)
  const delaiPasse = !!fin && fin.getTime() <= auj.getTime()
  const aContrat = !!docs.contrat || (sigIdx >= 0 && i > sigIdx)
  // Prêt de la marque : retenu pour le candidat (pacte_pret), lu aussi par le suivi.
  const pret = (vals.pacte_pret ?? '').trim().toLowerCase() === 'oui'
  const docsPret = !pret || (!!docs.pret && !!docs.pacte)

  const faits = [!!docs.dip, !!remise, delaiPasse, aContrat && !!docs.associe && docsPret, (docs.avenants ?? 0) > 0]
  const premierAFaire = Math.max(0, faits.findIndex((f) => !f))
  const [etape, setEtape] = useState<number | null>(null)
  const vue = etape ?? (c ? (faits.slice(0, 4).every(Boolean) ? 4 : premierAFaire) : 0)

  // Échap ferme l'assistant (la fenêtre Générer, au-dessus, garde le sien).
  useEffect(() => {
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape') { const t = e.target as HTMLElement | null; if (t && /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)) { t.blur(); return } onClose() } }
    window.addEventListener('keydown', k)
    return () => window.removeEventListener('keydown', k)
  }, [onClose])

  const dip = templates.find((t) => t.code === 'dip' && t.active !== false)
  const nbAnnexes = dip ? annexesDe(dip, templates).length : 0
  const etapeDip = dipIdx >= 0 ? stages[dipIdx].name : (c ? stages[i]?.name ?? '' : '')
  const etapeSig = sigIdx >= 0 ? stages[sigIdx].name : (c ? stages[i]?.name ?? '' : '')

  // Variables générales : les conditions du réseau, adaptées par son lieu.
  const defs = useMemo(() => defsConditions(templates), [templates])
  const reseau = termes?.reseau ?? {}
  const duLieu = (c?.oppId && termes?.lieux[String(c.oppId)]) || {}
  const conditions = GROUPES.filter((g) => g.titre !== 'Le lieu').flatMap((g) => g.cles.filter((k) => defs.has(k)).map((k) => {
    const d = defs.get(k)!
    const v = duLieu[k] ? { val: duLieu[k], src: '📍 lieu' } : reseau[k] ? { val: reseau[k], src: 'réseau' } : d.defaut ? { val: d.defaut, src: 'défaut' } : { val: '', src: 'à saisir' }
    return { k, label: d.label, groupe: g.titre, ...v }
  }))

  // Remise du DIP : date saisie ici, retenue pour le candidat (le contrat la cite, art. 28).
  const [dateSaisie, setDateSaisie] = useState('')
  useEffect(() => { setDateSaisie(remise ? iso(remise) : '') }, [nom, vals.date_signature_dip])   // eslint-disable-line react-hooks/exhaustive-deps
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState('')
  const [busyPret, setBusyPret] = useState(false)
  const basculerPret = async () => {
    if (!c || busyPret) return
    const v = pret ? 'non' : 'oui'
    setBusyPret(true); setMsg('')
    const ok = await retenirDocValeurs(c.name, { pacte_pret: v })
    setBusyPret(false)
    if (ok) { setVals((x) => ({ ...x, pacte_pret: v })); onMaj?.() } else setMsg('⚠ Échec de l’enregistrement du prêt de la marque')
  }
  const convention = templates.find((t) => t.code === 'convention-pret' && t.active !== false)
  const pacte = templates.find((t) => t.code === 'pacte-actionnaires' && t.active !== false)
  const enregistrerRemise = async () => {
    const d = deIso(dateSaisie)
    if (!c || !d || busy) return
    setBusy(true); setMsg('')
    const ok = await retenirDocValeurs(c.name, { date_signature_dip: jourLong(d) })
    setBusy(false)
    if (ok) { setVals((x) => ({ ...x, date_signature_dip: jourLong(d) })); setMsg('✓ Date de remise enregistrée') } else setMsg('⚠ Échec de l’enregistrement')
  }

  const pastille = (n: number) => {
    const fait = c ? faits[n] : false
    const actif = vue === n
    return (
      <button key={n} type="button" onClick={() => c && setEtape(n)} disabled={!c} className="crm-ac-pas"
        style={{ display: 'flex', alignItems: 'center', gap: 8, border: 'none', background: actif ? '#EDEDF2' : 'transparent', borderRadius: 9, padding: '7px 10px', cursor: c ? 'pointer' : 'default', fontFamily: FONT, textAlign: 'left', flex: '1 1 0', minWidth: 0 }}>
        <span style={{ width: 24, height: 24, flex: '0 0 auto', borderRadius: '50%', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 12, fontWeight: 600,
          background: fait ? VERT : actif ? ACCENT : '#F2F2F7', color: fait || actif ? '#fff' : '#5A5A5F' }}>{fait ? '✓' : n + 1}</span>
        <span style={{ fontSize: 12.5, fontWeight: actif ? 600 : 500, color: '#1D1D1F', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{ETAPES[n]}</span>
      </button>
    )
  }
  const etat = (ok: boolean, txt: string) => <div style={{ fontSize: 13, fontWeight: 600, color: ok ? VERT : AMBRE, marginBottom: 12 }}>{ok ? '✓ ' : ''}{txt}</div>
  const dateGen = (s?: string) => court(deIso(s))

  return (
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex: 230, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: '20px 16px' }}>
      <div onClick={onClose} style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,.42)', backdropFilter: 'blur(2px)' }} />
      <div className="crm-modal-card" style={{ position: 'relative', width: 'min(980px, 96vw)', maxHeight: '92vh', overflowY: 'auto', boxSizing: 'border-box', background: '#fff', border: '1px solid rgba(60,60,67,.1)', borderRadius: 18, padding: 22, boxShadow: '0 30px 60px -20px rgba(0,0,0,.4)', fontFamily: FONT, color: '#1D1D1F' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 14, flexWrap: 'wrap' }}>
          <div style={{ fontSize: 18, fontWeight: 600, flex: '1 1 auto' }}>Assistant DIP → contrat</div>
          <select value={nom} onChange={(e) => { setNom(e.target.value); setEtape(null); setMsg('') }} aria-label="Candidat"
            style={{ ...input, appearance: 'auto', width: 300, maxWidth: '100%' }}>
            <option value="">— Choisir un candidat —</option>
            {ouverts.map(({ c: x }) => <option key={x.name} value={x.name}>{x.name}{x.zone ? ` · ${x.zone}` : ''} — étape {clamp(x.stageIdx, N) + 1}/{N}</option>)}
          </select>
          <button type="button" onClick={onClose} aria-label="Fermer" style={{ ...btn(false), padding: '6px 11px', fontSize: 15 }}>✕</button>
        </div>
        <div className="crm-ac-rail" style={{ display: 'flex', gap: 4, borderBottom: `1px solid ${LIGNE}`, paddingBottom: 10, marginBottom: 16 }}>
          {ETAPES.map((_, n) => pastille(n))}
        </div>

        {!c && <div style={{ fontSize: 13, color: MUT, padding: '18px 0' }}>Aucun candidat choisi.</div>}

        {c && vue === 0 && (
          <div>
            {etat(!!docs.dip, docs.dip ? `DIP généré le ${dateGen(docs.dip)}` : 'Le DIP n’est pas encore généré')}
            <div style={{ fontSize: 11, letterSpacing: '.1em', textTransform: 'uppercase', color: MUT, fontWeight: 600, marginBottom: 6 }}
              title="Les conditions du réseau, adaptées pour son emplacement quand il le faut (Légal → Contrats → Conditions du contrat)">Variables générales</div>
            <div style={{ border: `1px solid ${LIGNE}`, borderRadius: 12, overflow: 'hidden', marginBottom: 14 }}>
              {conditions.map((x, n) => (
                <div key={x.k} className="crm-ac-cond" style={{ display: 'flex', gap: 10, alignItems: 'baseline', padding: '7px 12px', borderTop: n ? `1px solid ${LIGNE}` : 'none', fontSize: 12.5 }}>
                  <span style={{ flex: '1 1 auto', minWidth: 0, color: '#5A5A5F' }}>{x.label}</span>
                  <span style={{ width: 340, flex: '0 0 auto', color: x.val ? '#1D1D1F' : ACCENT }}>{x.val || '—'}</span>
                  <span style={{ width: 70, flex: '0 0 auto', fontSize: 11, fontWeight: 600, color: x.src === '📍 lieu' ? ACCENT : x.src === 'à saisir' ? AMBRE : MUT, textAlign: 'right' }}>{x.src}</span>
                </div>
              ))}
            </div>
            <button type="button" disabled={!dip} style={btn(true, !!dip)} title={dip ? '' : 'Modèle « DIP » introuvable (Paramètres → Documents)'}
              onClick={() => onGenerer({ code: 'dip', cand: c.name, etape: etapeDip })}>
              {docs.dip ? 'Régénérer' : 'Générer'} le DIP{nbAnnexes ? ` et ses ${nbAnnexes} annexes` : ''} →</button>
          </div>
        )}

        {c && vue === 1 && (
          <div>
            {etat(!!remise, remise ? `DIP remis le ${jourLong(remise)}` : 'Date de remise du DIP à enregistrer')}
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: 12, marginBottom: 14 }}>
              <div style={{ border: `1px solid ${LIGNE}`, borderRadius: 12, padding: '12px 14px' }}>
                <div style={{ fontSize: 12, color: MUT, marginBottom: 6 }}>Numéro du DIP</div>
                <div style={{ fontSize: 14, fontWeight: 600 }}>{vals.dip_numero && vals.dip_numero !== '[-]' ? vals.dip_numero : <span style={{ color: AMBRE }}>donné à la génération du DIP</span>}</div>
              </div>
              <div style={{ border: `1px solid ${LIGNE}`, borderRadius: 12, padding: '12px 14px' }}>
                <div style={{ fontSize: 12, color: MUT, marginBottom: 6 }} title="Date de l’accusé de réception (annexe 13) : les 31 jours partent d’elle, le contrat la cite (article 28)">Date de remise / signature du DIP</div>
                <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                  <input type="date" value={dateSaisie} onChange={(e) => setDateSaisie(e.target.value)} style={input} aria-label="Date de remise du DIP" />
                  <button type="button" onClick={() => void enregistrerRemise()} disabled={!dateSaisie || busy} style={btn(false, !!dateSaisie && !busy)}>{busy ? '…' : 'Enregistrer'}</button>
                </div>
                {dipRemis && <div style={{ fontSize: 12, color: MUT, marginTop: 6 }}>Étape « {stages[dipIdx]?.name} » validée le {court(dipRemis)}</div>}
                {msg && <div style={{ fontSize: 12, marginTop: 6, color: msg.startsWith('✓') ? VERT : ACCENT }}>{msg}</div>}
              </div>
              <div style={{ border: `1px solid ${LIGNE}`, borderRadius: 12, padding: '12px 14px' }}>
                <div style={{ fontSize: 12, color: MUT, marginBottom: 6 }}>Signature électronique (DocuSign)</div>
                {ds.length
                  ? <div style={{ fontSize: 13, fontWeight: 600, color: VERT }}>✍ « {ds[ds.length - 1].doc} » envoyé le {court(deIso(ds[ds.length - 1].le))}</div>
                  : <div style={{ fontSize: 13, color: AMBRE }}>{remise ? `⚠ Pas encore envoyé — à faire au plus tard le ${court(new Date(remise.getFullYear(), remise.getMonth(), remise.getDate() + 3))}` : 'Pas encore envoyé'}</div>}
                <button type="button" onClick={() => sel && onOuvrir(sel.idx)} style={{ ...btn(false), marginTop: 8, padding: '6px 11px', fontSize: 12 }} title="Fiche → Documents → ✍ À signer">Ouvrir la fiche ↗</button>
              </div>
              <div style={{ border: `1px solid ${pret ? ACCENT : LIGNE}`, borderRadius: 12, padding: '12px 14px' }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
                  <span style={{ flex: '1 1 auto', fontSize: 12, color: MUT }} title="La marque prête au franchisé : la convention de prêt et le pacte d’actionnaires sont générés avec le contrat (étape 4)">Prêt de la marque</span>
                  <button type="button" role="switch" aria-checked={pret} aria-label="Prêt de la marque" onClick={() => void basculerPret()} disabled={busyPret}
                    style={{ width: 46, height: 27, flex: '0 0 auto', borderRadius: 999, border: 'none', cursor: busyPret ? 'default' : 'pointer', background: pret ? ACCENT : '#D8D8DC', position: 'relative', opacity: busyPret ? .6 : 1 }}>
                    <span style={{ position: 'absolute', top: 3, left: pret ? 22 : 3, width: 21, height: 21, borderRadius: '50%', background: '#fff', transition: 'left .2s' }} />
                  </button>
                </div>
                <div style={{ fontSize: 14, fontWeight: 600, marginTop: 6, color: pret ? ACCENT : '#1D1D1F' }}>{pret ? 'Oui' : 'Non'}</div>
                {pret && <div style={{ fontSize: 12.5, color: '#5A5A5F', marginTop: 4 }}>Convention de prêt · pacte d’actionnaires</div>}
                {pret && (!convention || !pacte) && <div style={{ fontSize: 12, color: ACCENT, marginTop: 4 }}>⚠ Modèle introuvable : {[!convention && 'convention de prêt', !pacte && 'pacte d’actionnaires'].filter(Boolean).join(', ')} (Paramètres → Documents)</div>}
              </div>
            </div>
          </div>
        )}

        {c && vue === 2 && (
          <div>
            {!remise ? etat(false, 'Le délai part de la remise du DIP : enregistrez d’abord sa date (étape 2)')
              : etat(delaiPasse, delaiPasse ? `Signature possible depuis le ${jourLong(fin!)}` : `Signature possible à partir du ${jourLong(fin!)}`)}
            {remise && fin && (() => {
              const total = DELAI_DIP_JOURS
              const ecoules = Math.max(0, Math.min(total, Math.round((auj.getTime() - remise.getTime()) / 86400000)))
              return (
                <div style={{ border: `1px solid ${LIGNE}`, borderRadius: 12, padding: '14px 16px' }}>
                  <div style={{ display: 'flex', justifyContent: 'space-between', fontSize: 12.5, color: MUT, marginBottom: 8 }}>
                    <span>Remis le {court(remise)}</span>
                    <span style={{ fontWeight: 600, color: delaiPasse ? VERT : AMBRE }}>{delaiPasse ? '✓ délai écoulé' : `J-${Math.round((fin.getTime() - auj.getTime()) / 86400000)}`}</span>
                    <span>Fin le {court(fin)}</span>
                  </div>
                  <div style={{ height: 10, background: '#F2F2F7', borderRadius: 5, overflow: 'hidden' }}>
                    <div style={{ width: `${(ecoules / total) * 100}%`, height: '100%', background: delaiPasse ? VERT : AMBRE, borderRadius: 5 }} />
                  </div>
                  <div style={{ fontSize: 12, color: MUT, marginTop: 8 }} title="Article X.27 du Code de droit économique : un mois au moins entre la remise du DIP et la conclusion du contrat">{ecoules} / {total} jours</div>
                </div>
              )
            })()}
          </div>
        )}

        {c && vue === 3 && (() => {
          const liste: [string, string | undefined][] = [['Contrat de franchise', docs.contrat], ['Contrat d’associé', docs.associe],
            ...(pret ? [['Convention de prêt', docs.pret], ['Pacte d’actionnaires', docs.pacte]] as [string, string | undefined][] : [])]
          const tous = aContrat && liste.every(([, d]) => !!d)
          return (
            <div>
              {etat(tous, tous ? (pret ? 'Contrat, contrat d’associé, convention de prêt et pacte générés' : `Contrat généré le ${dateGen(docs.contrat)} · contrat d’associé le ${dateGen(docs.associe)}`) : docs.contrat ? 'Documents du contrat à compléter' : 'Le contrat n’est pas encore généré')}
              <div style={{ border: `1px solid ${LIGNE}`, borderRadius: 12, overflow: 'hidden', marginBottom: 12 }}>
                {liste.map(([nom, d], n) => (
                  <div key={nom} style={{ display: 'flex', gap: 10, alignItems: 'center', padding: '7px 12px', borderTop: n ? `1px solid ${LIGNE}` : 'none', fontSize: 12.5 }}>
                    <span style={{ flex: '1 1 auto', minWidth: 0 }}>{nom}</span>
                    <span style={{ width: 130, flex: '0 0 auto', textAlign: 'right', fontWeight: d ? 600 : 500, color: d ? VERT : AMBRE }}>{d ? `✓ ${dateGen(d)}` : 'à générer'}</span>
                  </div>
                ))}
              </div>
              <div style={{ fontSize: 12.5, color: pret ? ACCENT : MUT, marginBottom: 12 }}>
                Prêt de la marque : {pret ? 'oui' : 'non'} <button type="button" onClick={() => setEtape(1)} style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, cursor: 'pointer', fontFamily: FONT, fontSize: 12.5, textDecoration: 'underline' }}>changer</button>
              </div>
              {!delaiPasse && <div style={{ fontSize: 13, color: ACCENT, marginBottom: 12 }}>⚠ {remise ? `Délai de ${DELAI_DIP_JOURS} jours en cours : le contrat ne peut pas être conclu avant le ${jourLong(fin!)}.` : 'La date de remise du DIP n’est pas enregistrée (étape 2).'}</div>}
              <button type="button" disabled={!delaiPasse} style={btn(true, delaiPasse)}
                title={delaiPasse ? 'Avec les variables des parties (société, BCE, fiduciaire, apport…)' + (pret ? ', du prêt (prêteur, montant, objet) et du pacte (actions, parts)' : '') : 'Le délai de 31 jours n’est pas écoulé'}
                onClick={() => onGenerer({ code: 'dip-annexe-7', cand: c.name, etape: etapeSig,
                  avec: pret ? ['contrat-associe', 'convention-pret', 'pacte-actionnaires'] : ['contrat-associe'],
                  ...(pret ? { initiales: { pacte_pret: 'oui' } } : {}) })}>
                {docs.contrat ? 'Régénérer' : 'Générer'} {pret ? 'le contrat, le contrat d’associé, la convention de prêt et le pacte' : 'le contrat et le contrat d’associé'} →</button>
            </div>
          )
        })()}

        {c && vue === 4 && (
          <div>
            {etat((docs.avenants ?? 0) > 0, docs.avenants ? `${docs.avenants} avenant${docs.avenants > 1 ? 's' : ''} — le dernier le ${dateGen(docs.avenantLe)}` : 'Aucun avenant')}
            <button type="button" disabled={!aContrat} style={btn(true, aContrat)} title={aContrat ? 'Modifier un ou plusieurs articles du contrat signé' : 'Pas encore de contrat pour ce candidat'}
              onClick={() => onAvenant(c.name)}>＋ Nouvel avenant →</button>
          </div>
        )}
      </div>
    </div>
  )
}
