import { useEffect, useMemo, useState } from 'react'
import { listTemplates, listOpportunities, lireDocTermes, ecrireDocTermes, lireBoutiquesReseau, listZones, type BoutiquesReseau, type DocTemplate, type DocTermes, type Opportunity, type ZoneLieu } from './api'
import { texteTerritoire } from './contoursCp'
import { useTableCp } from './cpBelgique'
import ReseauDipBloc from './ReseauDipBloc'

/* Conditions du contrat (client, oct. 2026 : « les variables des contrats sont les mêmes
 * pour tous les DIP, avec possibilité de varier ou adapter pour chaque localisation si
 * nécessaire »). Une valeur pour le réseau ; un emplacement peut la remplacer. La
 * génération (GenererDossier) prend : retenu pour le candidat → son emplacement → le
 * réseau → la valeur par défaut du modèle. */

const ACCENT = '#8D1D2C'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"
const card: React.CSSProperties = { background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, boxShadow: 'none' }
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '13px', color: '#1C1A17', background: '#fff', border: '1px solid rgba(34,34,34,.14)', borderRadius: 8, padding: '8px 10px' }

/** Les conditions, dans l'ordre du contrat. Les données du candidat et des parties n'y sont pas. */
export const GROUPES: { titre: string; cles: string[] }[] = [
  { titre: 'Montants', cles: ['droit_entree', 'droit_entree_detail', 'acompte_droit_entree', 'droit_entree_cession', 'com_lancement', 'stock_depart', 'investissement_global', 'bfr_conseille', 'ligne_credit_conseillee'] },
  { titre: 'Budget indicatif', cles: ['croissance_ca'] },
  { titre: 'Redevances', cles: ['redevance_marque', 'redevance_assistance', 'redevance_marketing', 'marque_depart', 'redevance_marque_depart_taux', 'redevance_marque_depart_duree', 'redevance_caisse', 'redevance_cashdro', 'com_numerique'] },
  { titre: 'Formation', cles: ['formation_theorique', 'formation_pratique', 'formation_cessionnaire'] },
  { titre: 'La marque', cles: ['marque_description', 'marque_office', 'marque_titulaire', 'marque_date', 'marque_numero', 'marque_classes', 'nom_domaine'] },
  { titre: 'Contrat', cles: ['conditions_suspensives_delai', 'ref_territoire'] },
  { titre: 'Ouverture et accompagnement', cles: ['delai_signature_ouverture', 'visio_duree', 'visio_periode_obligatoire'] },
  { titre: 'Période de lancement', cles: ['lancement_garant_presence', 'lancement_rupture_max', 'lancement_ecart_production', 'lancement_prolongation_max', 'lancement_prolongation_tarif'] },
  { titre: 'Bail commercial', cles: ['bail_preavis', 'bail_paliers', 'bail_deduction', 'bail_preemption_delai', 'bail_financement_delai', 'bail_permis_delai'] },
  { titre: 'Le franchiseur (Asima sp. z o.o.)', cles: ['franchiseur_siege', 'franchiseur_bce', 'franchiseur_representant'] },
  { titre: 'Convention de prêt', cles: ['pret_taux'] },
  { titre: 'Pacte d’actionnaires', cles: ['pacte_part_franchiseur', 'pacte_part_franchise', 'pacte_seuil_impaye', 'pacte_multiple_ebe', 'pacte_duree'] },
  { titre: 'Réseau', cles: ['reseau_points_vente', 'reseau_franchises'] },
  { titre: 'Le lieu', cles: ['territoire', 'pdv_adresse', 'pdv_surface', 'pdv_surface_vente'] },
]

/** Libellé et valeur par défaut de chaque clé : ceux des modèles du DIP et du contrat. */
export function defsConditions(modeles: DocTemplate[]): Map<string, { label: string; defaut: string; defautNl: string }> {
  const m = new Map<string, { label: string; defaut: string; defautNl: string }>()
  for (const t of modeles) {
    // Le DIP et ses annexes, puis les documents autonomes qui ont leurs conditions
    // (taux du prêt, pacte) : sans eux leurs groupes restaient vides, donc cachés.
    if (!/^(dip(-|$)|convention-pret$|pacte-actionnaires$|guide-)/.test(t.code ?? '')) continue
    for (const v of t.variables) {
      const x = m.get(v.key)
      if (!x) m.set(v.key, { label: v.label || v.key, defaut: v.defaultValue ?? '', defautNl: v.defaultValueNl ?? '' })
      else {
        if (!x.defaut && v.defaultValue) x.defaut = v.defaultValue
        if (!x.defautNl && v.defaultValueNl) x.defautNl = v.defaultValueNl
      }
    }
  }
  return m
}

/** Comptées par le Cockpit (boutiques actives / sous franchise) : elles l'emportent sur la saisie à la génération. */
const DU_COCKPIT: Record<string, 'pointsVente' | 'franchises'> = { reseau_points_vente: 'pointsVente', reseau_franchises: 'franchises' }

export const nomLieu = (o: Opportunity) => [o.city, o.spot].filter((x) => (x ?? '').trim()).join(' — ') || `Emplacement ${o.id}`

export default function ConditionsContrat({ cible, onEmplacement }: {
  cible?: { cle: string; portee: string; t: number } | null
  /** « Territoire concédé » vient de la zone de chalandise : l'éditer sur l'emplacement. */
  onEmplacement?: (oppId: number) => void
} = {}) {
  const [modeles, setModeles] = useState<DocTemplate[]>([])
  const [lieux, setLieux] = useState<Opportunity[]>([])
  const [termes, setTermes] = useState<DocTermes | null>(null)
  const [erreur, setErreur] = useState(false)
  const [portee, setPortee] = useState(cible?.portee || 'reseau')
  // Venu de la génération (« à fixer », « ✎ ») : la condition visée, mise en évidence.
  const [vise, setVise] = useState(cible?.cle ?? '')
  useEffect(() => { if (cible) { setPortee(cible.portee || 'reseau'); setVise(cible.cle) } }, [cible?.t])   // eslint-disable-line react-hooks/exhaustive-deps
  const [saisie, setSaisie] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState('')
  // Version des valeurs éditée (client, 31 oct. 2026 : documents bilingues FR / NL) : la NL vit
  // sous la clé « <clé>.nl » ; vide = la française s'écrit dans le document NL (dit à la génération).
  const [langue, setLangue] = useState<'fr' | 'nl'>('fr')
  const cleDe = (k: string) => (langue === 'nl' ? k + '.nl' : k)

  // Points de vente du réseau : comptés par le Cockpit (↻ relit) ; territoire : la zone de chalandise du lieu.
  const [boutiques, setBoutiques] = useState<BoutiquesReseau | null>(null)
  const [relecture, setRelecture] = useState(false)
  const relireCockpit = async (frais: boolean) => { setRelecture(true); setBoutiques(await lireBoutiquesReseau(frais)); setRelecture(false) }
  const [zones, setZones] = useState<ZoneLieu[] | null>(null)
  const tableCp = useTableCp()
  useEffect(() => {
    void relireCockpit(false)
    void listZones().then(setZones)
    void listTemplates().then(setModeles)
    void listOpportunities().then((l) => setLieux(l.slice().sort((a, b) => nomLieu(a).localeCompare(nomLieu(b), 'fr'))))
    void lireDocTermes().then((t) => { if (t) setTermes(t); else setErreur(true) })
  }, [])

  const defs = useMemo(() => defsConditions(modeles), [modeles])
  // La condition visée vient à l'écran, son champ prêt à la saisie.
  useEffect(() => {
    if (!vise || !defs.size || !termes) return
    const el = document.getElementById('cond-' + vise)
    el?.scrollIntoView({ block: 'center' })
    el?.querySelector('input')?.focus()
  }, [vise, defs.size, termes, portee])
  const groupes = GROUPES.map((g) => ({ ...g, cles: g.cles.filter((k) => defs.has(k)) })).filter((g) => g.cles.length)

  const lieuId = portee.startsWith('opp:') ? portee.slice(4) : ''
  const reseau = termes?.reseau ?? {}
  const duLieu = (lieuId && termes?.lieux[lieuId]) || {}
  // La saisie de la portée affichée part de ce qui est enregistré.
  useEffect(() => { setSaisie({ ...(lieuId ? duLieu : reseau) }) }, [portee, termes])   // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { setMsg('') }, [portee])

  const modifie = groupes.some((g) => g.cles.some((k) => [k, k + '.nl'].some((c) => (saisie[c] ?? '') !== ((lieuId ? duLieu : reseau)[c] ?? ''))))
  const nAdaptes = (id: number) => Object.keys(termes?.lieux[String(id)] ?? {}).length

  const enregistrer = async () => {
    const valeurs: Record<string, string> = {}
    for (const g of groupes) for (const k of g.cles) { valeurs[k] = (saisie[k] ?? '').trim(); valeurs[k + '.nl'] = (saisie[k + '.nl'] ?? '').trim() }
    setBusy(true)
    const t = await ecrireDocTermes(portee, valeurs)
    setBusy(false)
    if (!t) { setMsg('⚠ Non enregistré — réessayez.'); return }
    setTermes(t)
    setMsg(lieuId ? '✓ Conditions du lieu enregistrées' : '✓ Conditions du réseau enregistrées')
  }

  if (!defs.size) return null   // pas de DIP dans les modèles
  return (
    <div style={{ ...card, padding: '22px 24px', marginTop: 16, fontFamily: FONT }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 12, marginBottom: 14, flexWrap: 'wrap' }}>
        <div style={{ fontSize: '16px', fontWeight: 400 }}
          title="Les mêmes pour tous les DIP et contrats ; un emplacement peut les adapter. À la génération : la valeur déjà retenue pour le candidat, sinon celle de son emplacement, sinon celle du réseau, sinon celle du modèle.">
          📜 Conditions du contrat
        </div>
        <span style={{ flex: 1 }} />
        <div role="group" aria-label="Langue des valeurs" title="Les valeurs écrites dans les documents français (FR) ou néerlandais (NL)"
          style={{ display: 'inline-flex', background: '#EDE7DE', borderRadius: 7, padding: 3, gap: 2 }}>
          {(['fr', 'nl'] as const).map((l) => (
            <button key={l} type="button" aria-pressed={langue === l} onClick={() => setLangue(l)}
              style={{ border: 'none', borderRadius: 6, padding: '5px 12px', fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT, background: langue === l ? '#fff' : 'transparent', color: langue === l ? '#1C1A17' : '#7A736A', boxShadow: langue === l ? '0 1px 2px rgba(34,34,34,.14)' : 'none' }}>{l.toUpperCase()}</button>
          ))}
        </div>
        <select value={portee} onChange={(e) => setPortee(e.target.value)} disabled={modifie}
          title={modifie ? 'Enregistrez d’abord les changements' : undefined}
          style={{ ...input, width: 'auto', minWidth: 300, appearance: 'auto', fontWeight: 400, background: '#EDE7DE', border: '1px solid transparent' }}>
          <option value="reseau">Tout le réseau — tous les DIP</option>
          {lieux.map((o) => {
            const n = nAdaptes(o.id)
            return <option key={o.id} value={`opp:${o.id}`}>{nomLieu(o)}{n ? ` — ${n} adaptée${n > 1 ? 's' : ''}` : ''}{o.archived && !o.assignedCandidateId ? ' (archivé)' : ''}</option>
          })}
        </select>
      </div>
      {erreur && <div style={{ fontSize: '12.5px', color: '#9B2C2C', marginBottom: 10 }}>⚠ Les conditions n’ont pas pu être lues — rechargez la page.</div>}

      <div style={{ border: '1px solid rgba(34,34,34,.08)', borderRadius: 12, overflow: 'hidden' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '9px 14px', background: '#FBF9F5', borderBottom: '1px solid rgba(34,34,34,.08)', fontSize: '10.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400 }}>
          <span style={{ flex: 1, minWidth: 0 }}>Condition</span>
          <span style={{ width: 420, flex: '0 0 auto' }}>{lieuId ? 'Pour ce lieu' : 'Valeur du réseau'}</span>
          <span style={{ width: 96, flex: '0 0 auto' }}>{lieuId ? 'Source' : ''}</span>
          <span style={{ width: 22, flex: '0 0 auto' }} />
        </div>
        {groupes.map((g) => (
          <div key={g.titre}>
            <div style={{ padding: '10px 14px 4px', fontSize: '11px', fontWeight: 400, color: '#5C5852', letterSpacing: '.06em', textTransform: 'uppercase' }}>{g.titre}</div>
            {g.cles.map((k) => {
              const d = defs.get(k)!
              const ck0 = cleDe(k)
              const v = saisie[ck0] ?? ''
              const herite = langue === 'nl'
                ? (lieuId ? (reseau[ck0] || d.defautNl) : d.defautNl) || `FR : ${(lieuId ? duLieu[k] || reseau[k] : reseau[k]) || d.defaut || '—'}`
                : lieuId ? (reseau[k] || d.defaut) : d.defaut
              const adaptee = !!lieuId && !!v.trim()
              const ck = DU_COCKPIT[k]
              const nCk = ck && boutiques?.ok ? boutiques[ck] : null
              if (ck) {
                const lu = boutiques?.lu ? new Date(boutiques.lu.replace(' ', 'T')).toLocaleString('fr-BE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : ''
                const liste = (boutiques?.boutiques ?? []).filter((b) => ck === 'pointsVente' || b.franchise).map((b) => b.nom).join(', ')
                const muet = nCk == null
                return (
                  <div key={k} id={'cond-' + k} style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '6px 14px', borderTop: '1px solid rgba(34,34,34,.05)', background: k === vise ? '#FBF3F4' : undefined }}>
                    <span style={{ flex: 1, minWidth: 0, fontSize: '12.5px', color: '#1C1A17' }} title={k}>{d.label}</span>
                    <span style={{ width: 420, flex: '0 0 auto', display: 'flex', alignItems: 'center', gap: 8 }}>
                      {muet
                        ? <input style={{ ...input, flex: 1, borderColor: 'rgba(181,113,0,.45)' }} value={v} placeholder={herite || '—'}
                            title="Le Cockpit ne répond pas : cette valeur sert en attendant" onChange={(e) => setSaisie((s) => ({ ...s, [k]: e.target.value }))} />
                        : <span style={{ ...input, flex: 1, background: '#EDE7DE', border: '1px solid transparent', fontWeight: 400 }}
                            title={`${liste || '—'}${lu ? ` · lu le ${lu}` : ''}`}>{nCk}</span>}
                      <button type="button" onClick={() => void relireCockpit(true)} disabled={relecture} aria-label="Relire le Cockpit"
                        title={lu ? `Relire le Cockpit (lu le ${lu})` : 'Relire le Cockpit'}
                        style={{ width: 32, height: 32, flex: '0 0 auto', border: 'none', borderRadius: 8, background: '#EDE7DE', color: '#1C1A17', cursor: relecture ? 'default' : 'pointer', fontSize: '14px', fontFamily: FONT, opacity: relecture ? 0.5 : 1 }}>
                        {relecture ? '…' : '↻'}
                      </button>
                    </span>
                    <span style={{ width: 96, flex: '0 0 auto' }}>
                      {muet
                        ? <span style={{ display: 'block', textAlign: 'center', borderRadius: 6, padding: '3px 0', fontSize: '11px', fontWeight: 400, background: '#FDF3E1', color: '#8A5A00' }}
                            title={boutiques?.erreur || (ck === 'franchises' && boutiques?.ok ? 'Le Cockpit ne dit pas quelles boutiques sont sous franchise' : 'Le Cockpit ne répond pas')}>⚠ Cockpit</span>
                        : <span style={{ display: 'block', textAlign: 'center', borderRadius: 6, padding: '3px 0', fontSize: '11px', fontWeight: 400, background: '#E8F3EA', color: '#1A6629' }}
                            title="Boutiques actives du Cockpit : la valeur de tous les DIP">Cockpit</span>}
                    </span>
                    <span style={{ width: 22, flex: '0 0 auto' }} />
                  </div>
                )
              }
              if (k === 'territoire') {
                // Relié à l'emplacement : le texte de SA zone de chalandise, jamais saisi ici.
                const z = lieuId ? zones?.find((x) => String(x.oppId) === lieuId) : undefined
                const txt = z?.cps.length ? texteTerritoire(z.cps.map((c) => c.cp), (cp) => tableCp?.get(cp)?.commune, langue) : ''
                const aEffacer = !!(lieuId ? duLieu : reseau)[k]
                return (
                  <div key={k} id={'cond-' + k} style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '6px 14px', borderTop: '1px solid rgba(34,34,34,.05)', background: k === vise ? '#FBF3F4' : undefined }}>
                    <span style={{ flex: 1, minWidth: 0, fontSize: '12.5px', color: '#1C1A17' }} title={k}>{d.label}</span>
                    <span style={{ width: 420, flex: '0 0 auto', display: 'flex', alignItems: 'center', gap: 8 }}>
                      <span style={{ ...input, flex: 1, background: '#EDE7DE', border: '1px solid transparent', color: txt ? '#1C1A17' : '#7A736A', fontSize: '12px', lineHeight: 1.4, overflow: 'hidden', display: '-webkit-box', WebkitLineClamp: 3, WebkitBoxOrient: 'vertical' }}
                        title={txt || (lieuId ? 'Aucune zone de chalandise tracée pour cet emplacement' : 'Chaque emplacement : sa zone de chalandise')}>
                        {lieuId ? (txt || (zones == null ? '…' : '⚠ Zone de chalandise à tracer')) : 'Relié à l’emplacement — sa zone de chalandise'}
                      </span>
                      {lieuId && onEmplacement && (
                        <button type="button" onClick={() => onEmplacement(Number(lieuId))} title="Éditer l’emplacement et sa zone de chalandise"
                          style={{ flex: '0 0 auto', border: 'none', borderRadius: 8, background: '#EDE7DE', color: '#1C1A17', cursor: 'pointer', fontSize: '12px', fontWeight: 400, fontFamily: FONT, padding: '7px 10px', whiteSpace: 'nowrap' }}>
                          🗺 Zone{z?.cps.length ? ` · ${z.cps.length}` : ''} →
                        </button>
                      )}
                    </span>
                    <span style={{ width: 96, flex: '0 0 auto' }}>
                      <span style={{ display: 'block', textAlign: 'center', borderRadius: 6, padding: '3px 0', fontSize: '11px', fontWeight: 400, background: '#EDE7DE', color: '#5C5852' }}
                        title="La zone de chalandise de l’emplacement (Emplacements → Éditer)">🗺 emplacement</span>
                    </span>
                    <span style={{ width: 22, flex: '0 0 auto', textAlign: 'center' }}>
                      {aEffacer && v.trim() && (
                        <button onClick={() => setSaisie((s) => ({ ...s, [k]: '' }))} title={`Retirer l’ancienne saisie (« ${v.slice(0, 80)}… ») : la zone seule compte`}
                          style={{ border: 'none', background: 'none', color: '#7A736A', cursor: 'pointer', fontSize: '13px', padding: 0 }}>↺</button>
                      )}
                    </span>
                  </div>
                )
              }
              return (
                <div key={k} id={'cond-' + k} style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '6px 14px', borderTop: '1px solid rgba(34,34,34,.05)', background: k === vise ? '#FBF3F4' : undefined }}>
                  <span style={{ flex: 1, minWidth: 0, fontSize: '12.5px', color: '#1C1A17' }} title={k}>{d.label}</span>
                  <span style={{ width: 420, flex: '0 0 auto' }}>
                    <input style={{ ...input, borderColor: adaptee ? 'rgba(141,29,44,.45)' : 'rgba(34,34,34,.14)' }} value={v} lang={langue}
                      placeholder={herite || '—'} onChange={(e) => setSaisie((s) => ({ ...s, [ck0]: e.target.value }))} />
                  </span>
                  <span style={{ width: 96, flex: '0 0 auto' }}>
                    {lieuId && (adaptee
                      ? <span style={{ display: 'block', textAlign: 'center', borderRadius: 6, padding: '3px 0', fontSize: '11px', fontWeight: 400, background: '#F6E7E9', color: ACCENT }}>📍 adaptée</span>
                      : <span style={{ display: 'block', textAlign: 'center', borderRadius: 6, padding: '3px 0', fontSize: '11px', fontWeight: 400, background: '#EDE7DE', color: '#7A736A' }}>{reseau[ck0] ? '= réseau' : 'défaut'}</span>)}
                  </span>
                  <span style={{ width: 22, flex: '0 0 auto', textAlign: 'center' }}>
                    {v.trim() && (
                      <button onClick={() => setSaisie((s) => ({ ...s, [ck0]: '' }))} title={lieuId ? 'Revenir à la valeur du réseau' : 'Revenir à la valeur du modèle'}
                        style={{ border: 'none', background: 'none', color: '#7A736A', cursor: 'pointer', fontSize: '13px', padding: 0 }}>↺</button>
                    )}
                  </span>
                </div>
              )
            })}
          </div>
        ))}
      </div>

      <div style={{ display: 'flex', alignItems: 'center', gap: 12, marginTop: 14 }}>
        <button onClick={() => void enregistrer()} disabled={busy || !modifie}
          style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '10px 18px', fontSize: '13px', fontWeight: 400, fontFamily: FONT, cursor: busy || !modifie ? 'default' : 'pointer', opacity: busy || !modifie ? 0.5 : 1 }}>
          {busy ? 'Enregistrement…' : 'Enregistrer'}
        </button>
        {modifie && <button onClick={() => setSaisie({ ...(lieuId ? duLieu : reseau) })} style={{ border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '10px 16px', fontSize: '13px', fontWeight: 400, fontFamily: FONT, cursor: 'pointer' }}>Annuler</button>}
        {msg && <span style={{ fontSize: '12.5px', fontWeight: 400, color: msg.startsWith('✓') ? '#1A6629' : '#9B2C2C' }}>{msg}</span>}
      </div>
      {!lieuId && termes && <ReseauDipBloc termes={termes} onTermes={setTermes} />}
    </div>
  )
}
