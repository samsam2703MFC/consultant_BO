/**
 * « Newsletters » (client, oct. 2026 — maquette B retenue, puis « plus
 * minimaliste » : trois écrans validés — les types, le calendrier de l'année,
 * l'éditeur glisser-déposer).
 *
 *  - Types : une ligne par type (son rythme, à qui il part), réordonnés en
 *    glissant (⠿) ; « ＋ Nouveau type » ; un clic ouvre son réglage.
 *  - Calendrier : l'année se DÉDUIT des récurrences (lib/newsletters.php,
 *    `nl_occurrences`) — dates fixes, et événements du parcours (contrat
 *    signé, magasin ouvert + N mois). Un clic prépare l'édition.
 *  - Envoyées : l'historique.
 *  - Destinataires : la liste de diffusion en tableau (`NlListe.tsx`).
 *
 * L'éditeur et l'envoi vivent dans `NewsletterEditeur.tsx`.
 */
import { useEffect, useRef, useState } from 'react'
import {
  listNlTypes, creerNlType, majNlType, supprimerNlType, ordreNlTypes, calendrierNl, listNlEditions, creerNlEdition, getNlEdition,
  type NlType, type NlRecurrence, type NlPublic, type NlOccurrence, type NlEdition, type NlStatut,
} from './api'
import { mono, type Candidate } from './data'
import NewsletterEditeur, { PUBLICS } from './NewsletterEditeur'
import NlListe, { type NlChoix } from './NlListe'

const ACCENT = '#8D1D2C'
const MUT = '#7A736A'
const PALE = '#B8B2A8'
const LIGNE = 'rgba(34,34,34,.09)'

export const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']
const DELAIS = [0, 3, 6, 12, 24]

export function recurrenceLabel(r: NlRecurrence): string {
  if (r.mode === 'une') return `Une fois · ${new Date(r.date + 'T12:00:00').toLocaleDateString('fr-BE', { day: 'numeric', month: 'long', year: 'numeric' })}`
  if (r.mode === 'event') {
    const ev = r.event === 'signature' ? 'À chaque contrat signé' : 'À chaque ouverture'
    const plus = r.apres.filter((a) => a > 0)
    const zero = r.apres.includes(0)
    if (!plus.length) return ev
    return `${zero ? ev : ev.replace('À chaque', 'Après chaque')}${zero ? ', puis' : ' :'} ${plus.map((a) => `+${a} mois`).join(', ')}`
  }
  if (r.tous === 12) return `Chaque année · ${r.jour} ${MOIS[r.mois - 1]}`
  const mois: number[] = []
  for (let k = 0; k < 12 / r.tous; k++) mois.push(((r.mois - 1 + k * r.tous) % 12) + 1)
  mois.sort((a, b) => a - b)
  if (r.tous === 1) return `Chaque mois · le ${r.jour}`
  return `Tous les ${r.tous} mois · ${mois.map((m) => MOIS[m - 1]).join(', ')}`
}
const publicLabel = (pour: NlPublic[]) => pour.map((k) => PUBLICS.find((x) => x.k === k)?.label ?? k).join(' · ')
/** Le « quand » court d'une occurrence du calendrier. */
function quandCourt(t: NlType | undefined, o: NlOccurrence): string {
  if (!t) return ''
  if (o.cle.startsWith('libre:')) return 'ponctuelle'
  const r = t.recurrence
  if (r.mode === 'event') return `${r.event === 'signature' ? 'signature' : 'ouverture'}${o.contexte.mois ? ` + ${o.contexte.mois} mois` : ''}`
  if (r.mode === 'une') return 'une fois'
  return r.tous === 12 ? 'chaque année' : r.tous === 1 ? 'chaque mois' : `tous les ${r.tous} mois`
}
export const STATUTS: Record<NlStatut, { label: string; puce: string; fg: string; bord?: string }> = {
  envoyee: { label: 'envoyée', puce: PALE, fg: PALE },
  brouillon: { label: 'brouillon', puce: '#E38A3C', fg: '#A75F16' },
  a_preparer: { label: 'à préparer', puce: ACCENT, fg: ACCENT },
  prevue: { label: 'prévue', puce: 'transparent', fg: MUT, bord: PALE },
  manquee: { label: 'non envoyée', puce: 'transparent', fg: PALE, bord: '#E5DFD6' },
}

type Cible = { kind: 'edition'; edition: NlEdition } | { kind: 'type'; type: NlType }

export default function Newsletters(p: {
  candidats: Candidate[]
  lieuCle: (c: Candidate) => string
  lieuLabel: (c: Candidate) => string
  nEtapes: number
  /** Liste de diffusion : enregistre le choix, met les fiches à jour ; false = échec. */
  onChoixListe: (emails: string[], choix: NlChoix) => Promise<boolean>
  vivant: (c: Candidate) => boolean
  etapeSig: number | null
  onFlash: (ok: boolean, msg: string) => void
  onAPreparer: (n: number) => void
  onReglages: () => void
  /** L'onglet affiché, piloté par l'adresse (#/newsletters/types…) ; onOnglet le signale. */
  onglet?: 'types' | 'calendrier' | 'envoyees' | 'liste'
  onOnglet?: (o: 'types' | 'calendrier' | 'envoyees' | 'liste') => void
  /** Une édition à ouvrir dans l'éditeur à l'arrivée (Emplacements → « Ouvrir dans l'éditeur › ») ; onOuvertLu la consomme. */
  ouvrirEdition?: number | null
  onOuvertLu?: () => void
}) {
  const [ongletI, setOngletI] = useState<'types' | 'calendrier' | 'envoyees' | 'liste'>(p.onglet ?? 'calendrier')
  const onglet = p.onglet ?? ongletI
  const setOnglet = (o: 'types' | 'calendrier' | 'envoyees' | 'liste') => { setOngletI(o); p.onOnglet?.(o) }
  const [types, setTypes] = useState<NlType[] | null | 'erreur'>(null)
  const [annee, setAnnee] = useState(new Date().getFullYear())
  const [occ, setOcc] = useState<NlOccurrence[] | null | 'erreur'>(null)
  const [occAnnee, setOccAnnee] = useState<NlOccurrence[]>([])
  const [envoyees, setEnvoyees] = useState<NlEdition[] | null | 'erreur'>(null)
  const [cible, setCible] = useState<Cible | null>(null)
  const [edite, setEdite] = useState<number | 'nouveau' | null>(null)
  const [ponctuelle, setPonctuelle] = useState(false)
  const [busy, setBusy] = useState('')
  const anneeCourante = new Date().getFullYear()

  const lireTypes = async () => {
    const d = await listNlTypes()
    if (!d) { setTypes('erreur'); return }
    setTypes(d.types); p.onAPreparer(d.aPreparer)
  }
  const lireCalendrier = async (a = annee) => {
    setOcc(null)
    const d = await calendrierNl(a)
    if (!d) { setOcc('erreur'); return }
    setOcc(d.occurrences); p.onAPreparer(d.aPreparer)
    if (a === anneeCourante) setOccAnnee(d.occurrences)
  }
  const lireEnvoyees = async () => {
    const d = await listNlEditions()
    setEnvoyees(d ? d.filter((e) => e.statut === 'envoyee') : 'erreur')
  }
  useEffect(() => { void lireTypes() }, [])
  useEffect(() => { void lireCalendrier(annee) }, [annee])
  useEffect(() => {
    if (annee === anneeCourante) return
    calendrierNl(anneeCourante).then((d) => { if (d) setOccAnnee(d.occurrences) })
  }, [])
  useEffect(() => { if (onglet === 'envoyees') void lireEnvoyees() }, [onglet])

  const listeTypes = Array.isArray(types) ? types : []
  const typeDe = (id: number) => listeTypes.find((t) => t.id === id)

  const ouvrirOccurrence = async (o: NlOccurrence) => {
    if (busy) return
    setBusy(o.typeId + o.cle)
    let ed: NlEdition | null = null
    if (o.editionId) ed = await getNlEdition(o.editionId)
    else {
      const r = await creerNlEdition({ typeId: o.typeId, cle: o.cle, date: o.date, titre: o.titre, contexte: o.contexte })
      ed = r.d?.edition ?? null
      if (!ed) p.onFlash(false, r.message || "L'édition n'a pas pu être créée.")
    }
    setBusy('')
    if (ed) setCible({ kind: 'edition', edition: ed })
  }
  useEffect(() => {
    if (!p.ouvrirEdition) return
    const id = p.ouvrirEdition
    p.onOuvertLu?.()
    void getNlEdition(id).then((ed) => { if (ed) setCible({ kind: 'edition', edition: ed }); else p.onFlash(false, 'L’édition n’a pas pu être ouverte.') })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [p.ouvrirEdition])
  const creerPonctuelle = async (t: NlType) => {
    setPonctuelle(false)
    const r = await creerNlEdition({ typeId: t.id, cle: 'libre', date: new Date().toISOString().slice(0, 10) })
    if (r.d?.edition) setCible({ kind: 'edition', edition: r.d.edition })
    else p.onFlash(false, r.message || "L'édition n'a pas pu être créée.")
  }
  const fermerEditeur = () => { setCible(null); void lireCalendrier(annee); void lireTypes(); if (onglet === 'envoyees') void lireEnvoyees() }

  if (cible) {
    const t = cible.kind === 'type' ? cible.type : typeDe(cible.edition.typeId)
    return (
      <NewsletterEditeur
        cible={cible} type={t}
        candidats={p.candidats} lieuCle={p.lieuCle} lieuLabel={p.lieuLabel} vivant={p.vivant} etapeSig={p.etapeSig}
        onRetour={fermerEditeur} onFlash={p.onFlash} onReglages={p.onReglages}
        onTypeMaj={(nt) => setTypes((xs) => (Array.isArray(xs) ? xs.map((x) => (x.id === nt.id ? nt : x)) : xs))}
      />
    )
  }

  const btn = (plein: boolean): React.CSSProperties => ({
    border: plein ? 'none' : '1px solid transparent', background: plein ? ACCENT : '#EDE7DE', color: plein ? '#fff' : '#5C5852',
    borderRadius: 8, padding: '7px 15px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap', flex: '0 0 auto',
  })
  const ongletBtn = (k: typeof onglet, label: string, n?: number) => (
    <button type="button" key={k} onClick={() => setOnglet(k)}
      style={{ border: 'none', background: 'none', padding: '0 0 10px', fontSize: '13.5px', fontWeight: 400, fontFamily: 'inherit', cursor: 'pointer',
        color: onglet === k ? '#1C1A17' : MUT, boxShadow: onglet === k ? `inset 0 -2px 0 ${ACCENT}` : 'none' }}>
      {label}{n ? <span style={{ marginLeft: 6, fontSize: '10.5px', fontWeight: 400, background: ACCENT, color: '#fff', borderRadius: 6, padding: '1px 7px' }}>{n}</span> : null}
    </button>
  )
  const aPreparerAnnee = occAnnee.filter((o) => o.statut === 'a_preparer').length
  const droite = onglet === 'types'
    ? <button type="button" style={btn(false)} onClick={() => setEdite('nouveau')}>＋ Nouveau type</button>
    : onglet === 'calendrier'
      ? <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: 15, fontWeight: 400 }}>
          <button type="button" aria-label="Année précédente" onClick={() => setAnnee((a) => a - 1)} style={{ border: 'none', background: 'none', color: MUT, fontSize: 18, cursor: 'pointer', padding: '0 6px' }}>‹</button>
          {annee}
          <button type="button" aria-label="Année suivante" onClick={() => setAnnee((a) => a + 1)} style={{ border: 'none', background: 'none', color: MUT, fontSize: 18, cursor: 'pointer', padding: '0 6px' }}>›</button>
        </span>
      : null

  return (
    <div style={{ animation: 'crmUp .3s ease' }}>
      <div style={{ display: 'flex', alignItems: 'baseline', gap: 16, flexWrap: 'wrap' }}>
        <h2 style={{ margin: 0, fontSize: 24, fontWeight: 400, letterSpacing: '-.01em' }}>Newsletters</h2>
        <span style={{ marginLeft: 'auto' }}>{droite}</span>
      </div>
      <div style={{ display: 'flex', gap: 26, borderBottom: `1px solid ${LIGNE}`, margin: '14px 0 22px' }}>
        {ongletBtn('types', 'Types')}
        {ongletBtn('calendrier', 'Calendrier', aPreparerAnnee)}
        {ongletBtn('envoyees', 'Envoyées')}
        {ongletBtn('liste', 'Destinataires')}
      </div>

      {onglet === 'liste' && <NlListe candidats={p.candidats} lieuLabel={p.lieuLabel} N={p.nEtapes} onChoix={p.onChoixListe} />}

      {onglet === 'types' && (
        types === null ? <div style={{ color: MUT, fontSize: 13 }}>Lecture des types…</div>
          : types === 'erreur' ? <ErreurLecture onRetry={lireTypes} />
            : <ListeTypes types={types} occAnnee={occAnnee} annee={anneeCourante} edite={edite} setEdite={setEdite}
                onTypes={setTypes} onFlash={p.onFlash} onStructure={(t) => setCible({ kind: 'type', type: t })} relire={() => { void lireTypes(); void lireCalendrier(annee) }} />
      )}

      {onglet === 'calendrier' && (
        <div className="crm-nl-cal" style={{ display: 'flex', gap: 40, alignItems: 'flex-start' }}>
          <div style={{ flex: 1, minWidth: 0 }}>
            {occ === null ? <div style={{ color: MUT, fontSize: 13 }}>Lecture du calendrier…</div>
              : occ === 'erreur' ? <ErreurLecture onRetry={() => lireCalendrier(annee)} />
                : MOIS.map((m, i) => {
                  const du = occ.filter((o) => Number(o.date.slice(5, 7)) === i + 1)
                  return (
                    <div key={m} style={{ display: 'flex', gap: 18, padding: '12px 0', borderBottom: `1px solid ${LIGNE}`, alignItems: 'flex-start' }}>
                      <span className="crm-nl-mois" style={{ width: 96, flex: '0 0 auto', fontSize: 13, fontWeight: 400, paddingTop: 3, color: du.length ? '#1C1A17' : PALE, textTransform: 'capitalize' }}>{m}</span>
                      <div style={{ flex: 1, minWidth: 0 }}>
                        {du.length === 0 ? <span style={{ color: PALE, fontSize: 13 }}>—</span> : du.map((o) => {
                          const t = typeDe(o.typeId)
                          const st = STATUTS[o.statut]
                          const enCours = busy === o.typeId + o.cle
                          return (
                            <button type="button" key={o.typeId + o.cle} onClick={() => ouvrirOccurrence(o)} disabled={!!busy}
                              title={`${new Date(o.date + 'T12:00:00').toLocaleDateString('fr-BE', { weekday: 'long', day: 'numeric', month: 'long' })}${o.envoyes ? ` · envoyée à ${o.envoyes}` : ''}`}
                              className="crm-nl-ligne"
                              style={{ display: 'flex', alignItems: 'center', gap: 10, width: '100%', border: 'none', background: 'none', padding: '4px 6px', margin: '0 -6px', borderRadius: 8, fontFamily: 'inherit', cursor: busy ? 'wait' : 'pointer', textAlign: 'left', fontSize: '13.5px', color: o.statut === 'envoyee' || o.statut === 'manquee' ? '#A9A399' : '#1C1A17' }}>
                              <span style={{ width: 8, height: 8, borderRadius: '50%', flex: '0 0 auto', background: st.puce, border: st.bord ? `1.5px solid ${st.bord}` : 'none', boxSizing: 'border-box' }} />
                              <span style={{ width: 24, flex: '0 0 auto', textAlign: 'center', fontSize: 14 }}>{mono(t?.icone) || '✉'}</span>
                              <span style={{ width: 22, flex: '0 0 auto', fontSize: 12, color: MUT, textAlign: 'right' }}>{Number(o.date.slice(8, 10))}</span>
                              <span className="crm-nl-titre" style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{o.titre}</span>
                              <span className="crm-nl-quand" style={{ width: 150, flex: '0 0 auto', fontSize: 12, color: MUT, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{quandCourt(t, o)}</span>
                              <span className="crm-nl-statut" style={{ width: 96, flex: '0 0 auto', textAlign: 'right', fontSize: 12.5, fontWeight: o.statut === 'a_preparer' ? 400 : 400, color: st.fg }}>
                                {enCours ? '…' : o.statut === 'envoyee' && o.envoyes ? `envoyée · ${o.envoyes}` : st.label}
                              </span>
                            </button>
                          )
                        })}
                      </div>
                    </div>
                  )
                })}
            <div style={{ marginTop: 12, position: 'relative' }}>
              <button type="button" onClick={() => setPonctuelle((x) => !x)} style={{ ...btn(false), border: 'none', color: ACCENT, padding: '7px 4px' }}>＋ Ajouter une édition ponctuelle</button>
              {ponctuelle && (
                <div style={{ position: 'absolute', top: 36, left: 0, background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 12, boxShadow: '0 12px 30px rgba(0,0,0,.12)', padding: 6, zIndex: 20, minWidth: 280 }}>
                  {listeTypes.filter((t) => t.actif).map((t) => (
                    <button type="button" key={t.id} onClick={() => creerPonctuelle(t)} className="crm-nl-ligne"
                      style={{ display: 'flex', alignItems: 'center', gap: 10, width: '100%', border: 'none', background: 'none', padding: '8px 10px', borderRadius: 8, fontFamily: 'inherit', fontSize: 13, cursor: 'pointer', textAlign: 'left' }}>
                      <span style={{ width: 22, textAlign: 'center' }}>{mono(t.icone) || '✉'}</span>{t.nom}
                    </button>
                  ))}
                </div>
              )}
            </div>
          </div>
          <CalendrierCote types={listeTypes} occ={Array.isArray(occ) ? occ : []} annee={annee} />
        </div>
      )}

      {onglet === 'envoyees' && (
        envoyees === null ? <div style={{ color: MUT, fontSize: 13 }}>Lecture…</div>
          : envoyees === 'erreur' ? <ErreurLecture onRetry={lireEnvoyees} />
            : envoyees.length === 0 ? <div style={{ color: PALE, fontSize: 13 }}>Aucune newsletter envoyée.</div>
              : <div>
                  {envoyees.map((e) => {
                    const t = typeDe(e.typeId)
                    return (
                      <button type="button" key={e.id} onClick={() => setCible({ kind: 'edition', edition: e })} className="crm-nl-ligne"
                        style={{ display: 'flex', alignItems: 'center', gap: 14, width: '100%', height: 52, border: 'none', borderBottom: `1px solid ${LIGNE}`, background: 'none', fontFamily: 'inherit', fontSize: '13.5px', cursor: 'pointer', textAlign: 'left', padding: '0 6px' }}>
                        <span style={{ width: 92, flex: '0 0 auto', fontSize: 12.5, color: MUT }}>{e.envoyeeLe ? new Date(e.envoyeeLe.replace(' ', 'T')).toLocaleDateString('fr-BE', { day: 'numeric', month: 'short', year: 'numeric' }) : ''}</span>
                        <span style={{ width: 24, flex: '0 0 auto', textAlign: 'center', fontSize: 15 }}>{mono(t?.icone) || '✉'}</span>
                        <span style={{ flex: 1, minWidth: 0, fontWeight: 400, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{e.titre}</span>
                        <span style={{ width: 130, flex: '0 0 auto', fontSize: 12.5, color: MUT, textAlign: 'right' }}>{e.envoyes} destinataire{e.envoyes > 1 ? 's' : ''}</span>
                        <span style={{ width: 80, flex: '0 0 auto', fontSize: 12.5, textAlign: 'right', color: e.echecs ? '#9B2C2C' : PALE }}>{e.echecs ? `${e.echecs} échec${e.echecs > 1 ? 's' : ''}` : ''}</span>
                        <span style={{ width: 16, flex: '0 0 auto', color: PALE }}>›</span>
                      </button>
                    )
                  })}
                </div>
      )}
    </div>
  )
}

function ErreurLecture({ onRetry }: { onRetry: () => void }) {
  return (
    <div style={{ fontSize: 13, color: '#9B2C2C', background: '#FBEFEF', border: '1px solid #EBCACA', borderRadius: 10, padding: '10px 14px' }}>
      La lecture a échoué. <button type="button" onClick={onRetry} style={{ border: 'none', background: 'none', color: ACCENT, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', padding: 0 }}>Réessayer</button>
    </div>
  )
}

/** Colonne de droite du calendrier : les types à l'événement, les comptes de l'année. */
function CalendrierCote({ types, occ, annee }: { types: NlType[]; occ: NlOccurrence[]; annee: number }) {
  const ev = types.filter((t) => t.actif && t.recurrence.mode === 'event')
  const n = (s: NlStatut) => occ.filter((o) => o.statut === s).length
  const lab: React.CSSProperties = { fontSize: 11, color: MUT, margin: '18px 0 6px', fontWeight: 400, textTransform: 'uppercase', letterSpacing: '.06em' }
  return (
    <div className="crm-nl-cote" style={{ width: 290, flex: '0 0 auto', paddingTop: 4 }}>
      {ev.length > 0 && <>
        <div style={{ ...lab, marginTop: 0 }}>À l’événement</div>
        {ev.map((t) => {
          const du = occ.filter((o) => o.typeId === t.id)
          return (
            <div key={t.id} style={{ padding: '4px 0' }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13 }}>
                <span style={{ width: 22, textAlign: 'center' }}>{mono(t.icone) || '✉'}</span>
                <span style={{ flex: 1, fontWeight: 400 }}>{t.nom}</span>
                <span style={{ color: MUT, fontSize: 12 }}>{du.length} en {annee}</span>
              </div>
              {du.length > 0 && (
                <div style={{ fontSize: 12, color: MUT, paddingLeft: 30, lineHeight: 1.6 }}>
                  {du.slice(-4).map((o) => o.contexte.ville || o.contexte.lieu || '').filter(Boolean).join(' · ')}
                </div>
              )}
            </div>
          )
        })}
      </>}
      <div style={lab}>{annee}</div>
      <div style={{ fontSize: 13, lineHeight: 1.9 }}>
        <div><b>{occ.length}</b> <span style={{ color: MUT }}>édition{occ.length > 1 ? 's' : ''}</span></div>
        {n('a_preparer') > 0 && <div><b style={{ color: ACCENT }}>{n('a_preparer')}</b> <span style={{ color: MUT }}>à préparer</span></div>}
        {n('brouillon') > 0 && <div><b>{n('brouillon')}</b> <span style={{ color: MUT }}>en brouillon</span></div>}
        <div><b>{n('envoyee')}</b> <span style={{ color: MUT }}>envoyée{n('envoyee') > 1 ? 's' : ''}</span></div>
      </div>
    </div>
  )
}

/* ------------------------------------------------------------------ types */

function ListeTypes(p: {
  types: NlType[]; occAnnee: NlOccurrence[]; annee: number
  edite: number | 'nouveau' | null; setEdite: (v: number | 'nouveau' | null) => void
  onTypes: (t: NlType[]) => void; onFlash: (ok: boolean, m: string) => void
  onStructure: (t: NlType) => void; relire: () => void
}) {
  const [glisse, setGlisse] = useState<number | null>(null)
  const [cible, setCible] = useState<number | null>(null)
  const deposer = async (sur: number) => {
    if (glisse == null || glisse === sur) return
    const ids = p.types.map((t) => t.id)
    const de = ids.indexOf(glisse), a = ids.indexOf(sur)
    ids.splice(de, 1); ids.splice(a, 0, glisse)
    p.onTypes(ids.map((id) => p.types.find((t) => t.id === id)!))
    const r = await ordreNlTypes(ids)
    if (!r.ok) p.onFlash(false, 'Le nouvel ordre n’a pas pu être enregistré.')
  }
  const col = (w: number | string, extra?: React.CSSProperties): React.CSSProperties => ({ ...(typeof w === 'number' ? { width: w, flex: '0 0 auto' } : { flex: w, minWidth: 0 }), overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', ...extra })
  return (
    <div>
      <div className="crm-nl-tete" style={{ display: 'flex', alignItems: 'center', gap: 16, height: 30, borderBottom: `1px solid ${LIGNE}`, fontSize: 11, color: PALE, fontWeight: 400, letterSpacing: '.06em', textTransform: 'uppercase' }}>
        <span style={{ width: 14 }} /><span style={{ width: 26 }} />
        <span style={col('1.3 1 0')}>Type</span>
        <span style={col('1.2 1 0')}>Récurrence</span>
        <span style={col('1 1 0')}>Pour</span>
        <span style={col(90, { textAlign: 'right' })}>{p.annee}</span>
        <span style={{ width: 16 }} />
      </div>
      {p.types.map((t) => {
        const n = p.occAnnee.filter((o) => o.typeId === t.id).length
        const ouvert = p.edite === t.id
        return (
          <div key={t.id}>
            <div draggable onDragStart={() => setGlisse(t.id)} onDragEnd={() => { setGlisse(null); setCible(null) }}
              onDragOver={(e) => { if (glisse != null) { e.preventDefault(); setCible(t.id) } }}
              onDrop={(e) => { e.preventDefault(); void deposer(t.id); setGlisse(null); setCible(null) }}
              onClick={() => p.setEdite(ouvert ? null : t.id)} className="crm-nl-ligne crm-nl-type"
              style={{ display: 'flex', alignItems: 'center', gap: 16, minHeight: 58, borderBottom: `1px solid ${LIGNE}`, fontSize: '13.5px', cursor: 'pointer',
                opacity: t.actif ? (glisse === t.id ? 0.4 : 1) : 0.5, boxShadow: cible === t.id && glisse !== t.id ? `inset 0 2px 0 ${ACCENT}` : 'none' }}>
              <span title="Glisser pour réordonner" style={{ width: 14, flex: '0 0 auto', color: '#C9C3BA', fontSize: 15, cursor: 'grab', letterSpacing: -2 }}>⠿</span>
              <span style={{ width: 26, flex: '0 0 auto', textAlign: 'center', fontSize: 17 }}>{mono(t.icone) || '✉'}</span>
              <span className="crm-nl-t-nom" style={col('1.3 1 0', { fontWeight: 400 })}>{t.nom}{!t.actif && <span style={{ fontWeight: 400, color: MUT }}> · archivé</span>}</span>
              <span className="crm-nl-t-info" style={col('1.2 1 0', { color: MUT })}>{recurrenceLabel(t.recurrence)}</span>
              <span className="crm-nl-t-info" style={col('1 1 0', { color: MUT })}>{publicLabel(t.pour)}</span>
              <span className="crm-nl-t-n" style={col(90, { textAlign: 'right', color: MUT })}>{n} en {p.annee}</span>
              <span className="crm-nl-t-n" style={{ width: 16, flex: '0 0 auto', color: PALE, transform: ouvert ? 'rotate(90deg)' : 'none' }}>›</span>
            </div>
            {ouvert && <FormType type={t} onFerme={() => p.setEdite(null)} onFlash={p.onFlash} onStructure={p.onStructure}
              onEnregistre={(nt) => { p.onTypes(p.types.map((x) => (x.id === nt.id ? nt : x))); p.setEdite(null); p.relire() }}
              onSupprime={() => { p.setEdite(null); p.relire() }} />}
          </div>
        )
      })}
      {p.types.length === 0 && <div style={{ padding: '16px 0', color: PALE, fontSize: 13 }}>Aucun type de newsletter.</div>}
      {p.edite === 'nouveau' && <FormType onFerme={() => p.setEdite(null)} onFlash={p.onFlash} onStructure={p.onStructure}
        onEnregistre={(nt) => { p.onTypes([...p.types, nt]); p.setEdite(null); p.relire() }} onSupprime={() => {}} />}
    </div>
  )
}

/** Réglage d'un type (ou création) : nom, icône, public, récurrence, objet. */
function FormType({ type, onFerme, onEnregistre, onSupprime, onFlash, onStructure }: {
  type?: NlType; onFerme: () => void; onEnregistre: (t: NlType) => void; onSupprime: () => void
  onFlash: (ok: boolean, m: string) => void; onStructure: (t: NlType) => void
}) {
  const [nom, setNom] = useState(type?.nom ?? '')
  const [icone, setIcone] = useState(mono(type?.icone ?? '✉'))
  const [pour, setPour] = useState<NlPublic[]>(type?.pour ?? ['en_cours'])
  const [rec, setRec] = useState<NlRecurrence>(type?.recurrence ?? { mode: 'periode', tous: 12, mois: new Date().getMonth() + 1, jour: 15 })
  const [objet, setObjet] = useState(type?.objet ?? '')
  const [busy, setBusy] = useState(false)
  const nomRef = useRef<HTMLInputElement>(null)
  useEffect(() => { if (!type) nomRef.current?.focus() }, [])
  const mode: 'une' | 'event' | 'periode' | 'annee' = rec.mode === 'periode' && rec.tous === 12 ? 'annee' : rec.mode
  const choisirMode = (m: typeof mode) => {
    const auj = new Date()
    if (m === 'une') setRec({ mode: 'une', date: auj.toISOString().slice(0, 10) })
    else if (m === 'event') setRec({ mode: 'event', event: 'signature', apres: [0] })
    else if (m === 'annee') setRec({ mode: 'periode', tous: 12, mois: rec.mode === 'periode' ? rec.mois : auj.getMonth() + 1, jour: rec.mode === 'periode' ? rec.jour : 15 })
    else setRec({ mode: 'periode', tous: 6, mois: rec.mode === 'periode' ? rec.mois : auj.getMonth() + 1, jour: rec.mode === 'periode' ? rec.jour : 15 })
  }
  const enregistrer = async () => {
    if (!nom.trim()) { nomRef.current?.focus(); return }
    setBusy(true)
    const corps = { nom: nom.trim(), icone, pour, recurrence: rec, objet: objet.trim() || nom.trim() }
    const r = type ? await majNlType(type.id, corps) : await creerNlType(corps)
    setBusy(false)
    if (r.d?.type) { onEnregistre(r.d.type); onFlash(true, type ? 'Type enregistré.' : `Type « ${r.d.type.nom} » ajouté.`) }
    else onFlash(false, r.message || 'Enregistrement impossible.')
  }
  const supprimer = async () => {
    if (!type) return
    if (!window.confirm(`Retirer le type « ${type.nom} » ?\n\n${type.editions ? 'Il a déjà des éditions : il sera archivé (elles restent dans l’historique).' : 'Il n’a aucune édition : il sera supprimé.'}`)) return
    const r = await supprimerNlType(type.id)
    if (r.ok) { onSupprime(); onFlash(true, r.d?.archive ? 'Type archivé.' : 'Type supprimé.') } else onFlash(false, r.message || 'Impossible.')
  }
  const champ: React.CSSProperties = { border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '7px 10px', fontSize: 13, background: '#fff', color: '#5C5852', fontFamily: 'inherit' }
  const seg = (on: boolean): React.CSSProperties => ({ border: 'none', borderRight: '1px solid rgba(34,34,34,.12)', background: on ? '#1C1A17' : '#fff', color: on ? '#fff' : '#5C5852', padding: '6px 12px', fontSize: 12.5, cursor: 'pointer', fontFamily: 'inherit' })
  const puce = (on: boolean): React.CSSProperties => ({ border: `1px solid ${on ? '#1C1A17' : 'rgba(34,34,34,.16)'}`, background: on ? '#1C1A17' : '#fff', color: on ? '#fff' : '#5C5852', borderRadius: 8, padding: '5px 11px', fontSize: 12.5, cursor: 'pointer', fontFamily: 'inherit' })
  const lab: React.CSSProperties = { width: 86, flex: '0 0 auto', fontSize: 12, color: MUT }
  const ligne: React.CSSProperties = { display: 'flex', gap: 14, alignItems: 'center', flexWrap: 'wrap', padding: '6px 0' }
  return (
    <div style={{ border: `1px solid ${LIGNE}`, borderRadius: 12, padding: '16px 18px', margin: '14px 0 18px', background: '#FFFFFF' }} onClick={(e) => e.stopPropagation()}>
      <div style={{ display: 'flex', gap: 12, alignItems: 'center', marginBottom: 8, flexWrap: 'wrap' }}>
        <input value={icone} onChange={(e) => setIcone(e.target.value)} aria-label="Icône" title="Icône (un émoji)" style={{ ...champ, width: 46, textAlign: 'center', fontSize: 16, padding: '5px 4px' }} />
        <input ref={nomRef} value={nom} onChange={(e) => setNom(e.target.value)} placeholder="Nom du type" style={{ ...champ, flex: '1 1 260px', fontWeight: 400 }} onKeyDown={(e) => { if (e.key === 'Enter') void enregistrer() }} />
      </div>
      <div style={ligne}>
        <span style={lab}>Pour</span>
        <span style={{ display: 'inline-flex', gap: 6, flexWrap: 'wrap' }}>
          {PUBLICS.map((x) => {
            const on = pour.includes(x.k)
            return <button type="button" key={x.k} title={x.titre} style={puce(on)}
              onClick={() => setPour((xs) => (on ? (xs.length > 1 ? xs.filter((k) => k !== x.k) : xs) : [...xs, x.k]))}>{x.label}</button>
          })}
        </span>
      </div>
      <div style={ligne}>
        <span style={lab}>Récurrence</span>
        <span style={{ display: 'inline-flex', border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, overflow: 'hidden' }}>
          <button type="button" style={seg(mode === 'une')} onClick={() => choisirMode('une')}>Une fois</button>
          <button type="button" style={seg(mode === 'event')} onClick={() => choisirMode('event')}>À un événement</button>
          <button type="button" style={seg(mode === 'periode')} onClick={() => choisirMode('periode')}>Tous les N mois</button>
          <button type="button" style={{ ...seg(mode === 'annee'), borderRight: 'none' }} onClick={() => choisirMode('annee')}>Chaque année</button>
        </span>
      </div>
      <div style={{ ...ligne, paddingLeft: 100, fontSize: 13 }}>
        {rec.mode === 'une' && <>le <input type="date" value={rec.date} onChange={(e) => setRec({ mode: 'une', date: e.target.value || rec.date })} style={champ} /></>}
        {rec.mode === 'event' && <>
          <select value={rec.event} onChange={(e) => setRec({ ...rec, event: e.target.value as 'signature' | 'ouverture' })} style={{ ...champ, appearance: 'auto' }}>
            <option value="signature">Contrat signé</option>
            <option value="ouverture">Magasin ouvert</option>
          </select>
          <span style={{ display: 'inline-flex', gap: 6, flexWrap: 'wrap' }}>
            {DELAIS.map((a) => {
              const on = rec.apres.includes(a)
              return <button type="button" key={a} style={puce(on)}
                onClick={() => setRec({ ...rec, apres: on ? (rec.apres.length > 1 ? rec.apres.filter((x) => x !== a) : rec.apres) : [...rec.apres, a].sort((x, y) => x - y) })}>
                {a === 0 ? 'le jour même' : `+${a} mois`}</button>
            })}
          </span>
        </>}
        {rec.mode === 'periode' && <>
          {rec.tous !== 12 && <>tous les <select value={rec.tous} onChange={(e) => setRec({ ...rec, tous: Number(e.target.value) })} style={{ ...champ, appearance: 'auto' }}>
            {[1, 2, 3, 4, 6].map((n) => <option key={n} value={n}>{n}</option>)}
          </select> mois, {rec.tous === 1 ? '' : 'à partir de'}</>}
          {(rec.tous !== 1) && <select value={rec.mois} onChange={(e) => setRec({ ...rec, mois: Number(e.target.value) })} style={{ ...champ, appearance: 'auto' }}>
            {MOIS.map((m, i) => <option key={m} value={i + 1}>{m}</option>)}
          </select>}
          le <input type="number" min={1} max={28} value={rec.jour} onChange={(e) => setRec({ ...rec, jour: Math.max(1, Math.min(28, Number(e.target.value) || 1)) })} style={{ ...champ, width: 64 }} />
        </>}
      </div>
      <div style={ligne}>
        <span style={lab}>Objet</span>
        <input value={objet} onChange={(e) => setObjet(e.target.value)} placeholder={nom || 'Objet de l’e-mail'} title="Objet proposé à chaque nouvelle édition ; variables {prenom} {ville} {lieu}" style={{ ...champ, flex: '1 1 300px' }} />
      </div>
      <div style={{ display: 'flex', gap: 10, alignItems: 'center', marginTop: 10, flexWrap: 'wrap' }}>
        {type && <button type="button" onClick={supprimer} style={{ border: 'none', background: 'none', color: '#9B2C2C', fontSize: 12.5, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', padding: '7px 4px' }}>{type.editions ? 'Archiver' : 'Supprimer'}</button>}
        {type && <button type="button" onClick={() => onStructure(type)} title="Les blocs de départ de chaque nouvelle édition de ce type"
          style={{ border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '7px 14px', fontSize: 12.5, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>✎ Structure ({type.blocs.length} blocs)</button>}
        <span style={{ marginLeft: 'auto' }} />
        <button type="button" onClick={onFerme} style={{ border: 'none', background: 'none', color: ACCENT, fontSize: 12.5, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', padding: '7px 4px' }}>Annuler</button>
        <button type="button" onClick={enregistrer} disabled={busy}
          style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '8px 16px', fontSize: 12.5, fontWeight: 400, cursor: busy ? 'wait' : 'pointer', fontFamily: 'inherit' }}>
          {type ? 'Enregistrer' : 'Ajouter le type'}</button>
      </div>
    </div>
  )
}

