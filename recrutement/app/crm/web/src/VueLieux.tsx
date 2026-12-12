/**
 * Écran « Localisations » de la refonte « visuel 3 » (client, oct. 2026 :
 * « choisir une localisation et voir ce qu'il faut faire pour la développer
 * — ses candidats »). Au milieu, les lieux classés par leur candidat le plus
 * avancé (l'étape la plus haute) ; à droite, le lieu choisi : ses chiffres,
 * « Pour développer » (les gestes, du plus urgent au plus lointain), ses
 * candidats classés, et ce qui manque au lieu lui-même (études de marché,
 * photo, page franchise, carte, campagne, dossier d'implantation).
 *
 * Tout est DÉDUIT des données existantes (fiches, motifs « À traiter »,
 * crm_cd_opportunities, campagnes, implantations) : rien de nouveau à saisir.
 * Un candidat s'ouvre dans sa fiche, par-dessus : on revient au lieu après.
 */
import type { Campaign, ImplListItem, Opportunity } from './api'
import type { Candidate, MotifATraiter, Phase, Stage } from './data'
import { clamp, phaseInk } from './data'
import { BadgeEtape, initialesDe, type LigneCand } from './VueCandidats'
import { BadgeLangue } from './langueLieu'

const ACCENT = '#8D1D2C'
const MUT = '#7A736A'
const LIGNE = 'rgba(34,34,34,.1)'
const ROUGE = '#9B2C2C'
const VERT = '#1A6629'

export type LieuVue = {
  k: string
  label: string
  /** L'emplacement du CRM (crm_cd_opportunities) ; null = libellé saisi, ou « Sans lieu ». */
  opp: Opportunity | null
  sansLieu: boolean
  /** Dossiers ouverts, le plus avancé d'abord. */
  ouverts: LigneCand[]
  arretes: number
  aFaire: number
  /** Arrivés depuis moins de 30 jours. */
  recents: number
  campagnes: Campaign[]
  implantation: ImplListItem | null
}

/** Les mêmes libellés que « Gérer les emplacements » (KINDS, Emplacements.tsx). */
const STATUT: Record<string, string> = { avail: 'Disponible', prospect: 'Prospection', dip: 'DIP signé', signed: 'Contrat signé', works: 'En travaux', open: 'Ouvert' }

export function VueLieux(p: {
  lieux: LieuVue[]
  selection: string | null
  onChoisir: (k: string) => void
  /** Sous 1000 px : le détail remplace la liste ; « ‹ Retour » la rend. */
  detailMobile: boolean
  onRetour: () => void
  stages: Stage[]; phases: Phase[]
  cherche: string; onCherche: (t: string) => void
  onOuvrirCandidat: (idx: number) => void
  onEcrire: (titre: string, fiches: Candidate[]) => void
  /** « Renvoyer l'étape 1 » (e-mail + SMS) aux dossiers ouverts du lieu. */
  onRenvoyerEtape1?: (k: string) => void
  onCarte: () => void
  onGerer: () => void
  /** « 🗂 Par province » : province › arrondissement › localité, score et CA du Scouting. */
  onProvinces?: () => void
  onImplantation: (id: string) => void
  /** « 📁 Fichiers » du lieu : business plans, plans, études, devis, photos. */
  onFichiers?: (oppId: number) => void
  onCampagnes: () => void
  /** Le geste qu'attend un dossier (texte court), d'après son motif « À traiter ». */
  geste: (l: LigneCand) => string
  /** Vivant (rappel, étape franchie, mouvement récent) — sinon dormant. */
  vivant: (c: Candidate) => boolean
}) {
  const N = p.stages.length
  const t = p.cherche.trim().toLowerCase()
  const liste = t ? p.lieux.filter((l) => l.label.toLowerCase().includes(t) || l.ouverts.some((o) => o.c.name.toLowerCase().includes(t))) : p.lieux
  const L = p.lieux.find((l) => l.k === p.selection) ?? null
  let groupePrec = ''
  const groupeDe = (l: LieuVue) => l.sansLieu ? 'Sans lieu' : l.opp?.archived ? 'Attribués / archivés' : l.opp ? 'Emplacements' : 'Lieux saisis, sans emplacement du CRM'
  return (
    <div className={'crm-volets' + (p.detailMobile ? ' crm-volets-detail' : '')}>
      <section className="crm-vliste" aria-label="Localisations">
        <div style={{ padding: '14px 14px 10px', borderBottom: `1px solid ${LIGNE}` }}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 10 }}>
            <h1 style={{ margin: 0, fontSize: 18, fontWeight: 400 }}>Localisations</h1>
            <span style={{ fontSize: '12px', color: MUT }}>{p.lieux.filter((l) => !l.sansLieu).length}</span>
            <span style={{ marginLeft: 'auto', display: 'inline-flex', gap: 10 }}>
              {p.onProvinces && <button type="button" onClick={p.onProvinces} style={lien} title="Province › arrondissement › localité, score et CA du Scouting">🗂 Par province</button>}
              <button type="button" onClick={p.onCarte} style={lien}>🗺 Carte</button>
              <button type="button" onClick={p.onGerer} style={lien}>✎ Gérer</button>
            </span>
          </div>
          <input value={p.cherche} onChange={(e) => p.onCherche(e.target.value)} placeholder="🔍 Un lieu, un candidat…" aria-label="Chercher un lieu"
            style={{ width: '100%', boxSizing: 'border-box', border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '6px 9px', fontSize: '12.5px', fontFamily: 'inherit', background: '#FBF9F5' }} />
        </div>
        <div className="crm-vliste-corps">
          {liste.length === 0 && <div style={{ padding: 18, fontSize: '12.5px', color: MUT }}>Aucun lieu ne correspond.</div>}
          {liste.map((l) => {
            const g = groupeDe(l)
            const sep = g !== groupePrec
            groupePrec = g
            const best = l.ouverts[0]
            const on = p.selection === l.k
            return (
              <div key={l.k}>
                {sep && <div className="crm-vsep">{g}</div>}
                <button type="button" onClick={() => p.onChoisir(l.k)} className={'crm-vit' + (on ? ' crm-vit-on' : '')} aria-current={on || undefined}>
                  <span style={{ flex: '1 1 auto', minWidth: 0 }}>
                    <span style={{ display: 'block', fontSize: '13px', fontWeight: 400, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', fontStyle: l.sansLieu ? 'italic' : undefined }}>{l.label}</span>
                    <span style={{ display: 'block', fontSize: '11.5px', color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
                      {l.ouverts.length ? `${l.ouverts.length} candidat${l.ouverts.length > 1 ? 's' : ''} · le plus avancé : ${best.c.name.split(/\s+/)[0]}` : l.opp?.assignedName ? `★ attribué à ${l.opp.assignedName}` : 'aucun candidat en cours'}
                    </span>
                  </span>
                  <span style={{ width: 46, flex: '0 0 auto', display: 'inline-flex', justifyContent: 'center' }}>{!l.sansLieu && <BadgeLangue cp={l.opp?.postalCode} nom={l.opp?.city || l.label} />}</span>
                  {best ? <BadgeEtape i={clamp(best.c.stageIdx, N)} N={N} phases={p.phases} /> : <span style={{ width: 44, flex: '0 0 auto' }} />}
                  <span style={{ width: 30, flex: '0 0 auto', textAlign: 'center' }}>{l.aFaire > 0 && <span title={`${l.aFaire} dossier${l.aFaire > 1 ? 's attendent' : ' attend'} un geste`} style={pastille}>{l.aFaire}</span>}</span>
                </button>
              </div>
            )
          })}
        </div>
      </section>
      <section className="crm-vdetail">
        {L ? <DetailLieu L={L} p={p} /> : <div style={{ padding: 24, fontSize: '13px', color: MUT }}>Aucun lieu sélectionné.</div>}
      </section>
    </div>
  )
}

type Geste = { texte: React.ReactNode; bouton: string; onClick: () => void; urgent: boolean }

function DetailLieu({ L, p }: { L: LieuVue; p: Parameters<typeof VueLieux>[0] }) {
  const N = p.stages.length
  const o = L.opp
  const best = L.ouverts[0] ?? null
  const bestI = best ? clamp(best.c.stageIdx, N) : -1
  const dormants = L.ouverts.filter((l) => !l.motif && !p.vivant(l.c))
  const aujourdhui = new Date().toISOString().slice(0, 10)
  const campActives = L.campagnes.filter((c) => !c.endDate || c.endDate >= aujourdhui)

  // « Pour développer » : les gestes, du plus urgent au plus lointain.
  const gestes: Geste[] = []
  for (const l of L.ouverts.filter((x) => x.motif)) {
    gestes.push({ texte: <><b>{l.c.name}</b> — {p.geste(l)}</>, bouton: 'Ouvrir', onClick: () => p.onOuvrirCandidat(l.idx), urgent: true })
  }
  if (best && !best.motif && bestI + 1 < N) {
    gestes.push({ texte: <>Faire passer <b>{best.c.name}</b>, le plus avancé, à l'étape {bestI + 2} « {p.stages[bestI + 1]?.name} »</>, bouton: 'Ouvrir', onClick: () => p.onOuvrirCandidat(best.idx), urgent: false })
  }
  if (dormants.length) {
    gestes.push({ texte: <>Relancer les <b>{dormants.length} dossier{dormants.length > 1 ? 's' : ''} dormant{dormants.length > 1 ? 's' : ''}</b></>, bouton: `✉ ${dormants.length}`, onClick: () => p.onEcrire(`${L.label} — dormants`, dormants.map((d) => d.c)), urgent: false })
  }
  if (!L.sansLieu && !L.ouverts.length && !o?.assignedCandidateId) {
    gestes.push({ texte: <>Aucun candidat en cours : lancer ou relier une <b>campagne Facebook</b> à ce lieu</>, bouton: 'Campagnes', onClick: p.onCampagnes, urgent: false })
  }
  if (o && !o.archived) {
    // La pré-étude part avec le DIP (annexe 4) ; l'étude certifiée avec le contrat (son annexe).
    if (!o.marketPre) gestes.push({ texte: <>Déposer la <b>pré-étude de marché</b> (annexe 4 du DIP)</>, bouton: 'Gérer', onClick: p.onGerer, urgent: bestI >= 4 })
    if (!o.marketCert && bestI >= 6) gestes.push({ texte: <><b>Étude de marché certifiée</b> à préparer (annexe du contrat)</>, bouton: 'Gérer', onClick: p.onGerer, urgent: true })
    if (!L.implantation && bestI >= 5) gestes.push({ texte: <>Ouvrir le <b>dossier d'implantation</b></>, bouton: 'Implantations', onClick: () => p.onImplantation(''), urgent: false })
    if (!campActives.length && L.ouverts.length < 3) gestes.push({ texte: <>Peu de candidats et <b>aucune campagne active</b> sur ce lieu</>, bouton: 'Campagnes', onClick: p.onCampagnes, urgent: false })
  }
  if (!o && !L.sansLieu) gestes.push({ texte: <>« {L.label} » n'est pas un emplacement du CRM : le <b>créer</b></>, bouton: 'Gérer', onClick: p.onGerer, urgent: false })

  const carte: React.CSSProperties = { background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 12, padding: '14px 16px' }
  const kick: React.CSSProperties = { fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: MUT, fontWeight: 400, margin: '0 0 8px' }
  const ligne: React.CSSProperties = { display: 'flex', alignItems: 'center', gap: 10, padding: '7px 0', borderTop: `1px solid ${LIGNE}`, fontSize: '12.5px' }
  const tuile = (n: React.ReactNode, l: string, rouge = false) => (
    <div style={{ ...carte, padding: '11px 14px' }}><div style={{ fontSize: 22, fontWeight: 700, color: rouge ? ROUGE : '#1C1A17', lineHeight: 1.15 }}>{n}</div><div style={{ fontSize: '11.5px', color: MUT, fontWeight: 400 }}>{l}</div></div>
  )
  const coche = (ok: boolean, texte: React.ReactNode) => (
    <div style={ligne}><span style={{ width: 14, flex: '0 0 auto', fontWeight: 400, color: ok ? VERT : ROUGE }}>{ok ? '✓' : '✗'}</span><span style={{ flex: 1 }}>{texte}</span></div>
  )
  return (
    <div className="crm-ens" style={{ padding: '20px 24px 40px' }}>
      <button type="button" className="crm-vretour" onClick={p.onRetour} style={{ ...lien, marginBottom: 10 }}>‹ Toutes les localisations</button>
      <div style={{ display: 'flex', alignItems: 'flex-start', gap: 12, flexWrap: 'wrap' }}>
        <div style={{ flex: '1 1 280px', minWidth: 0 }}>
          <h2 style={{ margin: 0, fontSize: 22, display: 'flex', alignItems: 'center', gap: 10 }}><span style={{ minWidth: 0 }}>{L.label}</span>{!L.sansLieu && <BadgeLangue cp={L.opp?.postalCode} nom={L.opp?.city || L.label} />}</h2>
          <div style={{ fontSize: '12.5px', color: MUT, marginTop: 3 }}>
            {o ? [STATUT[o.kind] ?? o.kind, o.postalCode, o.assignedName ? `★ attribué à ${o.assignedName}` : '', campActives.length ? `campagne ${campActives.map((c) => `« ${c.name} »`).join(', ')}` : ''].filter(Boolean).join(' · ')
              : L.sansLieu ? 'Emplacement pas encore choisi' : 'Lieu saisi sur les fiches'}
          </div>
        </div>
        {L.ouverts.length > 0 && <button type="button" onClick={() => p.onEcrire(L.label, L.ouverts.map((l) => l.c))} style={bouton}>✉ Écrire aux {L.ouverts.length}</button>}
        {L.ouverts.length > 0 && p.onRenvoyerEtape1 && <button type="button" onClick={() => p.onRenvoyerEtape1!(L.k)} style={bouton} title="E-mail de l'étape 1 + SMS, aperçu d'abord">↻ Renvoyer l'étape 1</button>}
        {o && p.onFichiers && <button type="button" onClick={() => p.onFichiers!(o.id)} style={bouton} title="Business plans, plans d'implantation, études, devis, photos de ce lieu">📁 Fichiers</button>}
        {o && <button type="button" onClick={p.onCarte} style={bouton}>🗺 Carte</button>}
      </div>

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(140px, 1fr))', gap: 10, margin: '16px 0' }}>
        {tuile(L.ouverts.length, 'candidats en cours')}
        {tuile(best ? `${bestI + 1}/${N}` : '—', best ? `le plus avancé : ${best.c.name}` : 'le plus avancé')}
        {tuile(L.recents, 'arrivés ces 30 jours')}
        {tuile(L.aFaire, L.aFaire > 1 ? 'attendent un geste' : 'attend un geste', L.aFaire > 0)}
      </div>

      <div className="crm-lieu-grille">
        <div style={carte}>
          <p style={kick}>Pour développer {L.sansLieu ? 'ces dossiers' : L.label}</p>
          {gestes.length === 0 && <div style={{ fontSize: '12.5px', color: MUT }}>Rien en attente : tout est à jour.</div>}
          {gestes.slice(0, 12).map((g, k) => (
            <div key={k} style={{ ...ligne, borderTop: k ? ligne.borderTop : 'none' }}>
              <span style={{ width: 18, flex: '0 0 auto', fontWeight: 400, color: g.urgent ? ROUGE : MUT }}>{k + 1}</span>
              <span style={{ flex: 1, minWidth: 0, lineHeight: 1.4 }}>{g.texte}</span>
              <button type="button" onClick={g.onClick} style={{ flex: '0 0 auto', border: g.urgent ? 'none' : `1px solid ${ACCENT}`, background: g.urgent ? ACCENT : '#fff', color: g.urgent ? '#fff' : ACCENT, borderRadius: 8, padding: '4px 11px', fontSize: '11.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>{g.bouton}</button>
            </div>
          ))}
          {gestes.length > 12 && <div style={{ fontSize: '11.5px', color: MUT, marginTop: 6 }}>+ {gestes.length - 12} autres</div>}
        </div>

        <div className="crm-lieu-droite">
          <div style={carte}>
            <p style={kick}>Ses candidats · le plus avancé d'abord</p>
            {L.ouverts.length === 0 && <div style={{ fontSize: '12.5px', color: MUT }}>Aucun dossier en cours{L.arretes ? ` (${L.arretes} arrêté${L.arretes > 1 ? 's' : ''})` : ''}.</div>}
            {L.ouverts.slice(0, 15).map((l, k) => {
              const i = clamp(l.c.stageIdx, N)
              const col = p.phases.length ? (p.phases.filter((ph) => ph.start <= i).pop()?.color ?? ACCENT) : ACCENT
              return (
                <button key={l.idx} type="button" onClick={() => p.onOuvrirCandidat(l.idx)}
                  style={{ ...ligne, border: 'none', borderTop: k ? `1px solid ${LIGNE}` : 'none', width: '100%', background: 'none', cursor: 'pointer', fontFamily: 'inherit', textAlign: 'left', color: '#1C1A17' }}>
                  <span style={{ width: 26, height: 26, borderRadius: '50%', background: col, color: phaseInk(col), display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '10px', fontWeight: 400, flex: '0 0 auto' }}>{initialesDe(l.c.name)}</span>
                  <span style={{ flex: 1, minWidth: 0 }}>
                    <b style={{ display: 'block', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{l.c.name}</b>
                    <span style={{ display: 'block', fontSize: '11px', color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{p.stages[i]?.name}</span>
                  </span>
                  <BadgeEtape i={i} N={N} phases={p.phases} />
                </button>
              )
            })}
            {L.ouverts.length > 15 && <div style={{ fontSize: '11.5px', color: MUT, marginTop: 6 }}>+ {L.ouverts.length - 15} autres</div>}
          </div>

          {o && (
            <div style={carte}>
              <p style={kick}>Le lieu lui-même</p>
              {coche(!!o.marketPre, 'Pré-étude de marché')}
              {coche(!!o.marketFull, 'Étude de marché complète')}
              {coche(!!o.marketCert, 'Étude de marché certifiée')}
              {coche(!!o.photo, 'Photo de présentation')}
              {coche(o.onLanding !== false, 'Proposé sur la page franchise')}
              {coche(o.lat != null && o.lng != null, 'Situé sur la carte')}
              {coche(campActives.length > 0, campActives.length ? `Campagne active : ${campActives.map((c) => c.name).join(', ')}` : 'Campagne Facebook active')}
              {coche(!!L.implantation, L.implantation ? <>Dossier d'implantation · {L.implantation.statut || 'ouvert'} <button type="button" onClick={() => p.onImplantation(L.implantation!.id)} style={{ ...lien, marginLeft: 6 }}>ouvrir</button></> : "Dossier d'implantation")}
              <div style={{ marginTop: 10, display: 'flex', gap: 16, flexWrap: 'wrap' }}>
                {p.onFichiers && <button type="button" onClick={() => p.onFichiers!(o.id)} style={lien}>📁 Tous les fichiers du lieu</button>}
                <button type="button" onClick={p.onGerer} style={lien}>✎ Modifier l'emplacement</button>
              </div>
            </div>
          )}
        </div>
      </div>
    </div>
  )
}

const lien: React.CSSProperties = { border: 'none', background: 'none', padding: 0, color: ACCENT, fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }
const bouton: React.CSSProperties = { border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '7px 14px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap', flex: '0 0 auto' }
const pastille: React.CSSProperties = { display: 'inline-block', minWidth: 20, fontSize: '10px', fontWeight: 400, background: '#9B2C2C', color: '#fff', borderRadius: 8, padding: '1px 5px', boxSizing: 'border-box' }
export type { MotifATraiter }
