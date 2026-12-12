/**
 * Développement → Biens proposés : tous les biens des agences, toutes agences
 * confondues, en colonnes par statut (Proposé · À étudier · Visité · Retenu ;
 * « Refusés » à la demande). Glisser une carte d'une colonne à l'autre change
 * son statut (au téléphone : la liste du statut sur la carte). Sur chaque
 * carte : « 🔎 Étudier » (l'Étude de faisabilité sur le bien, le même geste
 * que la fiche d'agence, `etudierBien`), « ＋ Emplacement » (l'assistant
 * prérempli ; le bien passe « Retenu »), et le nom de l'agence ouvre sa fiche.
 */
import { useEffect, useMemo, useState } from 'react'
import { listBiens, majBien, urlPhotoBien, type BienLigne, type BienStatut, type Opportunity } from './api'
import VueAnnonces from './VueAnnonces'
import { STATUTS_BIEN, etudierBien } from './VueAgences'
import NouvelEmplacement from './NouvelEmplacement'
import { KINDS } from './Emplacements'

const MUT = '#7A736A'
const SEC = '#5C5852'
const LIGNE = 'rgba(34,34,34,.1)'
const ACCENT = '#8D1D2C'
const COLONNES: BienStatut[] = ['propose', 'a_etudier', 'visite', 'retenu']
const bouton: React.CSSProperties = { border: '0.5px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '4px 8px', fontSize: 11.5, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }
const eur = (n: number | null) => (n == null ? '' : n.toLocaleString('fr-BE') + ' €')
const sansAccent = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()

export default function VueBiens({ mapsKey, onEtudier, onAgence, onglet = 'tableau', onOnglet }: {
  mapsKey: string
  /** « Tableau des biens » ou « Annonces trouvées » (les sites des agences, VueAnnonces). */
  onglet?: 'tableau' | 'annonces'
  onOnglet?: (o: 'tableau' | 'annonces') => void
  onEtudier: (lat: number, lng: number) => void
  /** Ouvre la fiche de l'agence (écran Agences). */
  onAgence: (id: number) => void
}) {
  const [biens, setBiens] = useState<BienLigne[] | null>(null)
  const [erreur, setErreur] = useState('')
  const [cherche, setCherche] = useState('')
  const [agence, setAgence] = useState(0)
  const [refuses, setRefuses] = useState(false)
  const [survol, setSurvol] = useState<BienStatut | null>(null)
  const [occupe, setOccupe] = useState(0)
  const [emplacementPour, setEmplacementPour] = useState<BienLigne | null>(null)
  const [flash, setFlash] = useState('')
  const [nAnnonces, setNAnnonces] = useState<number | null>(null)
  const lireBiens = () => { void listBiens().then((r) => { setBiens(r.d?.biens ?? null); setErreur(r.erreur) }) }
  useEffect(lireBiens, [])
  useEffect(() => { if (!flash) return; const t = window.setTimeout(() => setFlash(''), 4500); return () => window.clearTimeout(t) }, [flash])

  const agences = useMemo(() => {
    const m = new Map<number, string>()
    for (const b of biens ?? []) m.set(b.agenceId, b.agence)
    return [...m].sort((a, b) => a[1].localeCompare(b[1], 'fr'))
  }, [biens])
  const t = sansAccent(cherche.trim())
  const vus = (biens ?? []).filter((b) => (!agence || b.agenceId === agence)
    && (!t || sansAccent([b.titre, b.adresse, b.cp, b.ville, b.agence].join(' ')).includes(t)))
  const cols: BienStatut[] = refuses ? [...COLONNES, 'refuse'] : COLONNES

  const majLocal = (b: Partial<BienLigne> & { id: number }) => setBiens((l) => l && l.map((x) => (x.id === b.id ? { ...x, ...b } : x)))
  const changer = async (id: number, statut: BienStatut) => {
    const avant = biens?.find((x) => x.id === id)
    if (!avant || avant.statut === statut) return
    majLocal({ id, statut })
    const r = await majBien(id, { statut })
    if (!r.d) { majLocal({ id, statut: avant.statut }); setFlash(`Le statut n’a pas pu être enregistré (${r.erreur}).`) }
  }
  const etudier = async (b: BienLigne) => {
    setOccupe(b.id)
    const r = await etudierBien(b)
    setOccupe(0)
    if (!r) { setFlash('Ce bien n’a pas pu être situé : ajoutez son code postal ou sa ville (fiche de l’agence).'); return }
    if (r.bien) majLocal(r.bien)
    onEtudier(r.lat, r.lng)
  }

  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 12, flexWrap: 'wrap' }}>
        <h1 style={{ margin: 0, fontSize: 24, fontWeight: 400 }} title="Les locaux proposés par les agences et promoteurs, de la proposition à l’emplacement retenu">Biens proposés</h1>
        {onglet === 'tableau' && <span style={{ marginLeft: 'auto', display: 'flex', gap: 6, flexWrap: 'wrap', alignItems: 'center' }}>
          <input value={cherche} onChange={(e) => setCherche(e.target.value)} placeholder="🔍 Rechercher…" title="Adresse, ville, agence" aria-label="Chercher un bien"
            style={{ width: 210, maxWidth: '100%', border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '6px 9px', fontSize: 12.5, fontFamily: 'inherit' }} />
          <select value={agence} onChange={(e) => setAgence(Number(e.target.value))} aria-label="Agence"
            style={{ border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '6px 8px', fontSize: 12.5, fontFamily: 'inherit', background: '#fff', maxWidth: 200 }}>
            <option value={0}>Toutes les agences</option>
            {agences.map(([id, nom]) => <option key={id} value={id}>{nom}</option>)}
          </select>
          <button type="button" onClick={() => setRefuses((v) => !v)} aria-pressed={refuses}
            style={{ ...bouton, padding: '6px 10px', fontSize: 12.5, ...(refuses ? { background: ACCENT, color: '#fff' } : {}) }}>
            Refusés <span style={{ opacity: .75, marginLeft: 3 }}>{vus.filter((b) => b.statut === 'refuse').length}</span>
          </button>
        </span>}
      </div>
      <div role="tablist" style={{ display: 'flex', gap: 4, borderBottom: '1px solid #E6E0D8', margin: '0 0 14px', overflowX: 'auto' }}>
        {([['tableau', `Tableau des biens · ${biens?.length ?? '…'}`], ['annonces', `Annonces trouvées${nAnnonces != null ? ` · ${nAnnonces}` : ''}`]] as ['tableau' | 'annonces', string][]).map(([k, l]) => (
          <button key={k} type="button" role="tab" aria-selected={onglet === k} onClick={() => onOnglet?.(k)}
            title={k === 'annonces' ? 'Les commerces à louer lus sur les sites des agences (à trier)' : undefined}
            style={{ border: 'none', background: 'none', padding: '8px 14px', fontFamily: 'inherit', fontSize: 13, fontWeight: 400, cursor: 'pointer', whiteSpace: 'nowrap',
              color: onglet === k ? ACCENT : MUT, borderBottom: `2px solid ${onglet === k ? ACCENT : 'transparent'}`, marginBottom: -1 }}>{l}</button>
        ))}
      </div>
      {onglet === 'annonces' && <VueAnnonces onEtudier={onEtudier} onAgence={onAgence} onCompte={setNAnnonces} onBienCree={lireBiens} />}
      {onglet === 'tableau' && <>
      {flash && <div style={{ fontSize: 12.5, color: '#9B2C2C', marginBottom: 10 }}>⚠ {flash}</div>}
      {erreur && <div style={{ fontSize: 13, color: '#9B2C2C', marginBottom: 10 }}>⚠ Les biens n'ont pas pu être lus ({erreur}).</div>}
      {biens === null && !erreur && <div style={{ fontSize: 13, color: MUT }}>Lecture des biens…</div>}
      {biens && biens.length === 0 && <div style={{ fontSize: 13, color: MUT }}>Aucun bien. Ils s'ajoutent depuis la fiche d'une agence (« ＋ Bien », ou un e-mail reçu).</div>}
      {biens && biens.length > 0 && (
        <div className="crm-bn-cols" style={{ display: 'grid', gridTemplateColumns: `repeat(${cols.length}, minmax(0, 1fr))`, gap: 12, alignItems: 'start' }}>
          {cols.map((st) => {
            const l = vus.filter((b) => b.statut === st)
            const s = STATUTS_BIEN[st]
            return (
              <section key={st} aria-label={s.label}
                onDragOver={(e) => { e.preventDefault(); setSurvol(st) }} onDragLeave={() => setSurvol((x) => (x === st ? null : x))}
                onDrop={(e) => { e.preventDefault(); setSurvol(null); const id = Number(e.dataTransfer.getData('text/plain')); if (id) void changer(id, st) }}
                style={{ background: survol === st ? '#F6EDEE' : '#FBF9F5', borderRadius: 12, padding: 10, minHeight: 120, border: `1px solid ${survol === st ? ACCENT : 'transparent'}` }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 6, padding: '2px 4px 8px' }}>
                  <span style={{ fontSize: 10.5, fontWeight: 400, borderRadius: 6, padding: '3px 8px', background: s.bg, color: s.fg }}>{s.label}</span>
                  <span style={{ fontSize: 12, color: MUT }}>{l.length}</span>
                </div>
                {l.map((b) => (
                  <article key={b.id} draggable onDragStart={(e) => { e.dataTransfer.setData('text/plain', String(b.id)); e.dataTransfer.effectAllowed = 'move' }}
                    style={{ background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 12, padding: '10px 11px', marginBottom: 8, cursor: 'grab' }}>
                    {b.photoId ? (
                      <div style={{ position: 'relative', height: 96, margin: '-10px -11px 8px', borderRadius: '12px 12px 0 0', overflow: 'hidden', background: '#EDE7DE' }}>
                        <img src={urlPhotoBien(b.photoId)} alt="" loading="lazy" draggable={false} style={{ width: '100%', height: '100%', objectFit: 'cover', display: 'block' }} />
                        {(b.photos ?? 0) > 1 && <span style={{ position: 'absolute', left: 6, top: 6, background: 'rgba(28,26,23,.72)', color: '#fff', borderRadius: 6, padding: '2px 6px', fontSize: 10.5 }}>📷 {b.photos}</span>}
                      </div>
                    ) : null}
                    <div style={{ fontSize: 13, fontWeight: 400, lineHeight: 1.3 }}>{b.titre || b.adresse || [b.cp, b.ville].join(' ')}</div>
                    <div style={{ fontSize: 11.5, color: MUT, marginTop: 2 }}>{[b.titre ? b.adresse : '', [b.cp, b.ville].filter(Boolean).join(' ')].filter(Boolean).join(' · ')}</div>
                    <div style={{ display: 'flex', gap: 8, marginTop: 6, fontSize: 12, color: SEC }}>
                      <span style={{ width: 58, flex: '0 0 auto' }} title="Surface">{b.surface ? `${b.surface} m²` : ''}</span>
                      <span style={{ flex: '1 1 auto', textAlign: 'right' }} title={b.loyer ? 'Loyer par mois' : b.prix ? 'Prix / reprise' : ''}>{b.loyer ? `${eur(b.loyer)}/mois` : b.prix ? eur(b.prix) : ''}</span>
                    </div>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 6, marginTop: 8 }}>
                      <button type="button" onClick={() => onAgence(b.agenceId)} title="Ouvrir la fiche de l’agence"
                        style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontSize: 11.5, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', minWidth: 0, flex: '1 1 auto', textAlign: 'left', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>🏢 {b.agence}</button>
                      {b.lien && <a href={b.lien} target="_blank" rel="noopener noreferrer" style={{ ...bouton, textDecoration: 'none' }} title="L’annonce">↗</a>}
                    </div>
                    <div style={{ display: 'flex', gap: 4, marginTop: 8, flexWrap: 'wrap' }}>
                      <button type="button" style={bouton} disabled={occupe === b.id} onClick={() => void etudier(b)} title="Étude de faisabilité sur ce bien">{occupe === b.id ? '…' : '🔎 Étudier'}</button>
                      {b.oppId ? <span style={{ fontSize: 11, fontWeight: 400, color: '#1A6629', background: '#E3F1E6', borderRadius: 6, padding: '4px 6px' }}>📍 Emplacement créé</span>
                        : <button type="button" style={bouton} onClick={() => setEmplacementPour(b)} title="Créer l’emplacement à partir de ce bien">＋ Emplacement</button>}
                      <select className="crm-bn-statut" value={b.statut} onChange={(e) => void changer(b.id, e.target.value as BienStatut)} aria-label="Statut"
                        style={{ marginLeft: 'auto', border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '3px 4px', fontSize: 11.5, fontFamily: 'inherit', background: '#fff' }}>
                        {(Object.keys(STATUTS_BIEN) as BienStatut[]).map((k) => <option key={k} value={k}>{STATUTS_BIEN[k].label}</option>)}
                      </select>
                    </div>
                  </article>
                ))}
              </section>
            )
          })}
        </div>
      )}
      {emplacementPour && (
        <NouvelEmplacement kinds={KINDS} mapsKey={mapsKey} onClose={() => setEmplacementPour(null)}
          initial={{ city: emplacementPour.ville, postalCode: emplacementPour.cp, spot: emplacementPour.adresse, surface: emplacementPour.surface ? String(emplacementPour.surface) : '',
            lat: emplacementPour.lat, lng: emplacementPour.lng } as Partial<Opportunity>}
          onCree={async (id) => {
            const r = await majBien(emplacementPour.id, { oppId: id, statut: 'retenu' })
            if (r.d) majLocal(r.d.bien)
          }} />
      )}
      </>}
    </div>
  )
}
