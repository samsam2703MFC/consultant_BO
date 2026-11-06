/**
 * Suivi Candidat Franchisé → Guides (client, 5 nov. 2026 : « créer dans le rail la gestion du guide » ;
 * « quand le candidat signe son DIP, quelles sont les étapes, les liens, quels seront ses formateurs ; quand
 * ils signent leur contrat, qui doit faire quoi avec les annexes en PDF » ; maquette validée « 1 oui 2 oui
 * 3 propose »). Quatre onglets :
 *  · Par dossier — qui fait quoi après la signature du DIP puis du contrat, documents PDF, liens, état ;
 *    le pack de signature (contrat signé, guides en PDF, countdown + PIN, application de formation, SMS),
 *    ses formateurs (lien, QR, envoi) et son équipe (plan validé) ;
 *  · Guide pré-ouverture — les sections du guide imprimé (démarches, équipe, commandes, journée test,
 *    contacts) : chaque point avec qui, échéance (J-), preuve, et son point du countdown ;
 *  · Formations et compétences — le référentiel : critère « Réussi si… » (proposé puis accepté),
 *    phase, bloquante, 5 pôles, renouvellement, heures, fiche technique ou vidéo, profils ; et, en
 *    lecture, les standards du réseau reliés à chaque code C-… (référentiel commun du Cockpit,
 *    GET /manuel/referentiel — « aucun standard » en ambre) ;
 *  · Examen et renouvellements — les règles du parcours (journée test, ouverture, équipe), l'état de
 *    chaque dossier, les formations à renouveler.
 * Serveur : api/lib/guides.php et api/lib/formation.php.
 */
import { useEffect, useMemo, useState } from 'react'
import { createPortal } from 'react-dom'
import {
  ajouterEquipier, ajouterGuideAuCountdown, ecrireGuidePreouverture, ecrireReferentielFormation, ecrireReglesGuides, envoyerLienFormation, lireGuides,
  lienCockpit, lireReferentielFormation, lireReferentielReseau, majEquipier, noterRecyclage, packGuides, retablirGuidePreouverture, retirerEquipier, sendSms, urlAttestationFormation, urlPdf,
  type FmtItemEdit, type FmtItemRef, type FmtPhase, type FmtProfil, type FmtReferentiel, type GdDossier, type GdPoint, type GdQui, type GdSection, type GdVue,
  type MrReferentiel, type MrStandard,
} from './api'
import type { DemandeGeneration } from './AssistantContrat'
import type { Stage } from './data'
import { Interrupteur, PHASE_COUL, Qr, ReglagePoles } from './VueAppMobile'

export type OngletGuides = 'dossiers' | 'preouverture' | 'formations' | 'examen'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const AMBRE = '#A0610A'
const BLEU = '#2457A6'
const MUT = '#7A736A'
const SEC = '#5C5852'
const LIGNE = 'rgba(34,34,34,.1)'
const GRIS = '#EDE7DE'

const btn: React.CSSProperties = { border: '0.5px solid transparent', background: GRIS, color: '#1C1A17', borderRadius: 8, padding: '4px 10px', fontSize: 12.5, fontWeight: 500, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }
const btnP: React.CSSProperties = { ...btn, background: ACCENT, color: '#fff' }
const champ: React.CSSProperties = { border: `0.5px solid ${LIGNE}`, borderRadius: 8, padding: '5px 8px', fontSize: 13, fontFamily: 'inherit', background: '#fff', minWidth: 0, width: '100%' }
const badge = (bg: string, fg: string, w?: number): React.CSSProperties => ({ display: 'inline-flex', alignItems: 'center', justifyContent: 'center', height: 20, padding: '0 6px', borderRadius: 999, fontSize: 11.5, fontWeight: 500, background: bg, color: fg, whiteSpace: 'nowrap', flex: '0 0 auto', ...(w ? { width: w } : {}) })
const B_OK = badge('#E7F1E8', VERT), B_AMB = badge('#FBF1E1', AMBRE), B_RUB = badge('#F6E8EA', ACCENT), B_GR = badge(GRIS, SEC), B_BL = badge('#E8EEF8', BLEU)
const QUI_STYLE: Record<GdQui, React.CSSProperties> = { franchise: B_GR, atelier: B_RUB, ensemble: badge('#F3EAF6', '#6B2A86'), formateurs: B_BL }

const jj = (d: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d || ''); return m ? `${m[3]}/${m[2]}` : '' }
const jja = (d: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d || ''); return m ? `${m[3]}/${m[2]}/${m[1]}` : '' }
const plusJours = (d: string, n: number) => { const x = new Date(d.slice(0, 10) + 'T12:00:00'); x.setDate(x.getDate() + n); return x.toISOString().slice(0, 10) }
const joursAvant = (d: string) => Math.round((new Date(d.slice(0, 10) + 'T12:00:00').getTime() - new Date(new Date().toISOString().slice(0, 10) + 'T12:00:00').getTime()) / 86400000)
const PROFILS: { k: FmtProfil; fr: string }[] = [{ k: 'gerant', fr: 'Gérant' }, { k: 'vendeur', fr: 'Vendeur' }, { k: 'etudiant', fr: 'Étudiant' }, { k: 'multi', fr: 'Plusieurs boutiques' }]
const PHASES: FmtPhase[] = ['pre', 'ouv', 'con']

export default function VueGuides({ onglet, onOnglet, stages, onFlash, onOuvrirFiche, onGenerer, onCountdown, onAppMobile }: {
  onglet: OngletGuides
  onOnglet: (o: OngletGuides) => void
  stages: Stage[]
  onFlash: (ok: boolean, msg: string) => void
  onOuvrirFiche: (nom: string) => void
  onGenerer: (d: DemandeGeneration) => void
  onCountdown: (id: number) => void
  onAppMobile: () => void
}) {
  const [v, setV] = useState<GdVue | null>(null)
  const [ref, setRef] = useState<FmtReferentiel | null>(null)
  const [erreur, setErreur] = useState('')
  // Les standards du réseau (référentiel commun du Cockpit), lus à la première ouverture de l'onglet Formations.
  const [reseau, setReseau] = useState<MrReferentiel | null>(null)
  const [reseauErr, setReseauErr] = useState('')
  const lireReseau = async (frais = false) => {
    const r = await lireReferentielReseau(frais)
    if (r.d) { setReseau(r.d); setReseauErr('') } else setReseauErr(r.erreur)
  }
  const lire = async () => {
    const [a, b] = await Promise.all([lireGuides(), lireReferentielFormation()])
    if (a.d) { setV(a.d); setErreur('') } else setErreur(a.erreur)
    if (b.d) setRef(b.d)
    if (reseau || reseauErr) lireReseau()
  }
  useEffect(() => { lire() }, [])
  useEffect(() => { if (onglet === 'formations' && !reseau && !reseauErr) lireReseau() }, [onglet])

  if (!v) {
    return (
      <div style={{ padding: '24px 4px' }}>
        <h1 style={{ margin: 0, fontSize: 24, fontWeight: 600 }}>Guides</h1>
        <p style={{ color: erreur ? ACCENT : MUT, fontSize: 14 }}>{erreur ? <>Les guides n’ont pas pu être lus ({erreur}). <button style={btn} onClick={lire}>Réessayer</button></> : 'Lecture…'}</p>
      </div>
    )
  }
  const nbComp = ref ? ref.blocs.reduce((n, b) => n + b.items.length, 0) : 0
  const ONGLETS: [OngletGuides, string][] = [['dossiers', `Par dossier · ${v.dossiers.length}`], ['preouverture', 'Guide pré-ouverture'], ['formations', `Formations et compétences · ${nbComp}`], ['examen', 'Examen et renouvellements']]
  return (
    <div style={{ padding: '8px 4px 40px' }}>
      <div style={{ display: 'flex', alignItems: 'flex-end', gap: 12, flexWrap: 'wrap', marginBottom: 12 }}>
        <h1 style={{ margin: 0, fontSize: 24, fontWeight: 600, letterSpacing: '-.01em', flex: '1 1 auto' }}
          title="Ce qui suit la signature : qui fait quoi, le Guide pré-ouverture, le Guide des formations et compétences, l’examen et les renouvellements">Guides</h1>
        <button style={btn} onClick={lire} title="Relire">↻</button>
      </div>
      <div style={{ display: 'flex', gap: 6, marginBottom: 14, flexWrap: 'wrap' }}>
        {ONGLETS.map(([k, l]) => (
          <button key={k} onClick={() => onOnglet(k)} style={{ ...btn, padding: '6px 12px', fontSize: 13, background: onglet === k ? ACCENT : GRIS, color: onglet === k ? '#fff' : '#1C1A17' }}>{l}</button>
        ))}
      </div>
      {onglet === 'dossiers' && <ParDossier v={v} stages={stages} onFlash={onFlash} onMaj={lire} onOuvrirFiche={onOuvrirFiche} onGenerer={onGenerer} onCountdown={onCountdown} onAppMobile={onAppMobile} />}
      {onglet === 'preouverture' && <GuidePreouverture v={v} onFlash={onFlash} onMaj={lire} onGenerer={onGenerer} stages={stages} />}
      {onglet === 'formations' && (ref ? <Formations r={ref} onR={setRef} onFlash={onFlash} reseau={reseau} reseauErr={reseauErr} onRelireReseau={() => lireReseau(true)} /> : <p style={{ color: MUT }}>Lecture du référentiel…</p>)}
      {onglet === 'examen' && <Examen v={v} onFlash={onFlash} onMaj={lire} onOuvrirFiche={onOuvrirFiche} stages={stages} />}
    </div>
  )
}

/* ============================ Par dossier ============================ */

type Ligne = { quand: string; faire: string; qui: GdQui; docs: React.ReactNode; lien: React.ReactNode; etat: React.ReactNode }

function ParDossier({ v, stages, onFlash, onMaj, onOuvrirFiche, onGenerer, onCountdown, onAppMobile }: {
  v: GdVue; stages: Stage[]; onFlash: (ok: boolean, m: string) => void; onMaj: () => void; onOuvrirFiche: (n: string) => void
  onGenerer: (d: DemandeGeneration) => void; onCountdown: (id: number) => void; onAppMobile: () => void
}) {
  // Les dossiers dont le contrat est signé d'abord, puis ceux au DIP (les plus avancés en tête).
  const dossiers = useMemo(() => [...v.dossiers].sort((a, b) => Number(b.contrat.aSigne) - Number(a.contrat.aSigne) || b.etape - a.etape || a.nom.localeCompare(b.nom, 'fr')), [v.dossiers])
  const [sel, setSel] = useState<string>(() => dossiers[0]?.nom ?? '')
  const [quiF, setQuiF] = useState<GdQui | ''>('')
  const [q, setQ] = useState('')
  const d = dossiers.find((x) => x.nom === sel) ?? dossiers[0]
  if (!d) return <p style={{ color: MUT, fontSize: 14 }}>Aucun dossier au DIP ni signé.</p>
  const f = q.trim().toLowerCase()
  const liste = dossiers.filter((x) => !f || `${x.nom} ${x.zone}`.toLowerCase().includes(f))
  const etapeSig = stages.find((s) => /\bsignature\b/i.test(s.name.normalize('NFD').replace(/[̀-ͯ]/g, '')))?.name ?? ''
  const etapeForm = stages.find((s) => /\bformation\b/i.test(s.name))?.name ?? etapeSig
  const generer = (code: string, etape: string) => onGenerer({ code, cand: d.nom, etape })
  const lienPdf = (id: number, l: string) => <a href={urlPdf([id], l)} target="_blank" rel="noreferrer" style={{ color: '#1C1A17' }}>📄 {l}</a>

  // ① Le DIP signé, ② le contrat signé : qui fait quoi, documents, liens, état.
  const debutDip = d.dip.valide || d.dip.accuse || d.dip.signe || d.dip.genere
  const finDelai = debutDip ? plusJours(debutDip, 31) : ''
  const designes = d.formateurs.filter((x) => x.nom).length
  const sigLe = d.contrat.valide || d.contrat.signe
  const guidePre = d.guides['guide-pre-ouverture']
  const guideForm = d.guides['guide-formations-competences']
  const cd = d.countdown
  const ouv = cd?.ouverture ?? ''
  const valides = d.formateurs.filter((x) => x.valideLe).length
  const eqVal = d.equipe.filter((x) => x.valideLe).length
  const dip: Ligne[] = [
    { quand: jj(d.dip.remise ? d.dip.genere : debutDip) || '—', faire: 'Remettre le DIP et ses annexes, faire signer l’accusé', qui: 'atelier',
      docs: <span>📄 DIP + annexes · 📄 Accusé signé</span>, lien: <span style={{ color: MUT }}>—</span>,
      etat: d.dip.accuse || d.dip.signe ? <span style={B_OK}>✓ {jj(d.dip.accuse || d.dip.signe)}</span> : d.dip.genere ? <span style={B_AMB}>à remettre</span> : <span style={B_GR}>à générer</span> },
    { quand: finDelai ? `→ ${jj(finDelai)}` : '31 jours', faire: '31 jours de réflexion : société, financement, bail', qui: 'franchise',
      docs: <span>📄 Annexe 10 · cadre de bail · 📄 Annexe 17</span>, lien: <span style={{ color: MUT }}>—</span>,
      etat: d.contrat.aSigne || (finDelai && joursAvant(finDelai) <= 0) ? <span style={B_OK}>✓</span> : finDelai ? <span style={B_AMB}>J-{joursAvant(finDelai)}</span> : <span style={B_GR}>—</span> },
    { quand: 'avant contrat', faire: 'Désigner les formateurs des 11 blocs', qui: 'atelier', docs: <span style={{ color: MUT }}>—</span>,
      lien: <button style={{ ...btn, padding: '2px 8px' }} onClick={onAppMobile}>Application mobile ↗</button>,
      etat: <span style={designes === d.formateurs.length ? B_OK : B_AMB}>{designes === d.formateurs.length ? '✓ ' : ''}{designes}/{d.formateurs.length}</span> },
  ]
  const contrat: Ligne[] = [
    { quand: jj(sigLe) || '—', faire: 'Envoyer le pack de signature (contrat, guides, accès)', qui: 'atelier',
      docs: <span>{d.contrat.signeId ? lienPdf(d.contrat.signeId, 'Contrat signé') : '📄 Contrat signé'} · guides</span>, lien: <span>✉ e-mail + SMS</span>,
      etat: d.packLe ? <span style={B_OK}>✓ {jj(d.packLe)}</span> : <span style={B_AMB}>à envoyer</span> },
    { quand: jj(sigLe) || '—', faire: 'Lire le Guide pré-ouverture et ouvrir son countdown', qui: 'franchise',
      docs: guidePre ? lienPdf(guidePre.id, 'Guide pré-ouverture') : <button style={{ ...btn, padding: '2px 8px' }} onClick={() => generer('guide-pre-ouverture', etapeSig)}>Générer le guide</button>,
      lien: cd ? <button style={{ ...btn, padding: '2px 8px' }} onClick={() => onCountdown(cd.id)}>📱 Countdown · PIN {cd.pin}</button> : <span style={{ color: MUT }}>countdown à créer</span>,
      etat: cd ? <span style={B_GR}>{cd.faits}/{cd.total}</span> : <span style={B_GR}>—</span> },
    { quand: jj(sigLe) || '—', faire: 'Installer l’application de formation', qui: 'franchise',
      docs: guideForm ? lienPdf(guideForm.id, 'Guide des formations') : <button style={{ ...btn, padding: '2px 8px' }} onClick={() => generer('guide-formations-competences', etapeForm)}>Générer le guide</button>,
      lien: <span>📱 lien + QR</span>, etat: <span style={B_GR}>—</span> },
    { quand: sigLe ? `dès le ${jj(plusJours(sigLe, 1))}` : '—', faire: 'Former et valider ses blocs (signatures, photos)', qui: 'formateurs',
      docs: <span>📄 Fiches de validation</span>, lien: <span>📱 1 lien par formateur</span>,
      etat: <span style={valides >= d.formateurs.length - 1 ? B_OK : B_GR}>{valides}/{d.formateurs.length}</span> },
    { quand: 'J-90 → J-7', faire: 'Démarches administratives (BCE, TVA, AFSCA, assurances…)', qui: 'franchise',
      docs: <span>📄 Section 1 du guide</span>, lien: cd ? <span>📱 Countdown</span> : <span style={{ color: MUT }}>—</span>,
      etat: <span style={d.admin.faits === d.admin.n ? B_OK : B_AMB}>{d.admin.faits}/{d.admin.n}</span> },
    { quand: 'J-60 → J-10', faire: 'Recruter et former l’équipe', qui: 'ensemble', docs: <span>📄 Section 2 du guide</span>, lien: <span style={{ color: MUT }}>—</span>,
      etat: <span style={d.equipe.length && eqVal === d.equipe.length ? B_OK : B_AMB}>{eqVal}/{d.equipe.length}</span> },
    { quand: ouv ? jj(plusJours(ouv, -7)) : 'J-7', faire: 'Journée test et examen (bloc 10)', qui: 'formateurs',
      docs: d.formation.complet ? <a href={urlAttestationFormation(d.nom)} target="_blank" rel="noreferrer" style={{ color: '#1C1A17' }}>📄 Attestation de formation</a> : <span>📄 Attestation de formation</span>,
      lien: <span style={{ color: MUT }}>—</span>,
      etat: d.examen.valideLe ? <span style={d.examen.reussi ? B_OK : B_RUB}>{d.examen.reussi ? '✓' : '✗'} {jj(d.examen.valideLe)}</span> : <span style={B_GR}>prévue</span> },
    { quand: ouv ? jja(ouv) : '—', faire: 'Ouverture · garant d’ouverture six semaines', qui: 'ensemble', docs: <span>📄 Guide · annexe 2</span>, lien: <span style={{ color: MUT }}>—</span>,
      etat: ouv ? <span style={B_GR}>{joursAvant(ouv) > 0 ? `J-${joursAvant(ouv)}` : 'ouvert'}</span> : <span style={B_AMB}>à dater</span> },
  ]
  const filtre = (l: Ligne[]) => l.filter((x) => !quiF || x.qui === quiF)
  const Tableau = ({ titre, lignes }: { titre: string; lignes: Ligne[] }) => (
    <>
      <div style={{ padding: '8px 10px', background: '#FBF9F5', color: ACCENT, fontWeight: 500, fontSize: 13.5, borderBottom: `0.5px solid ${LIGNE}` }}>{titre}</div>
      {filtre(lignes).map((l, i) => (
        <div key={i} style={{ display: 'flex', alignItems: 'flex-start', gap: 12, padding: '8px 10px', borderBottom: `0.5px solid ${LIGNE}`, fontSize: 13 }}>
          <span style={{ width: 92, flex: '0 0 auto', color: SEC }}>{l.quand}</span>
          <span style={{ flex: '1 1 auto', minWidth: 0 }}>{l.faire}</span>
          <span style={{ width: 96, flex: '0 0 auto' }}><span style={{ ...QUI_STYLE[l.qui], width: 92 }}>{v.qui[l.qui][0]}</span></span>
          <span style={{ width: 210, flex: '0 0 auto', fontSize: 12.5 }}>{l.docs}</span>
          <span style={{ width: 170, flex: '0 0 auto', fontSize: 12.5 }}>{l.lien}</span>
          <span style={{ width: 84, flex: '0 0 auto' }}>{l.etat}</span>
        </div>
      ))}
    </>
  )
  return (
    <div className="crm-gd-dos" style={{ display: 'flex', gap: 16, alignItems: 'flex-start', flexWrap: 'wrap' }}>
      <div className="crm-gd-liste" style={{ width: 240, flex: '0 0 auto' }}>
        <input placeholder="Rechercher" value={q} onChange={(e) => setQ(e.target.value)} style={{ ...champ, marginBottom: 8 }} />
        {liste.map((x) => (
          <button key={x.nom} onClick={() => setSel(x.nom)}
            style={{ display: 'flex', width: '100%', alignItems: 'center', gap: 8, padding: '8px 8px', border: 0, borderRadius: 7, background: x.nom === d.nom ? '#F6EDEE' : 'transparent', cursor: 'pointer', textAlign: 'left', fontFamily: 'inherit', marginBottom: 2 }}>
            <span style={{ flex: '1 1 auto', minWidth: 0 }}>
              <span style={{ display: 'block', fontSize: 13.5, fontWeight: x.nom === d.nom ? 500 : 400, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{x.nom}</span>
              <span style={{ display: 'block', fontSize: 11.5, color: MUT, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{x.zone || '—'}</span>
            </span>
            <span style={{ ...(x.contrat.aSigne ? B_OK : B_AMB), width: 74 }}>{x.contrat.aSigne ? 'Contrat ✓' : 'DIP'}</span>
          </button>
        ))}
        <div style={{ fontSize: 11, letterSpacing: '.06em', color: MUT, margin: '14px 4px 6px' }}>QUI</div>
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 4 }}>
          <button style={{ ...btn, background: !quiF ? ACCENT : GRIS, color: !quiF ? '#fff' : '#1C1A17' }} onClick={() => setQuiF('')}>Tous</button>
          {(Object.keys(v.qui) as GdQui[]).map((k) => <button key={k} style={{ ...btn, background: quiF === k ? ACCENT : GRIS, color: quiF === k ? '#fff' : '#1C1A17' }} onClick={() => setQuiF(quiF === k ? '' : k)}>{v.qui[k][0]}</button>)}
        </div>
      </div>
      <div style={{ flex: '1 1 820px', minWidth: 0 }}>
        <div style={{ display: 'flex', alignItems: 'baseline', gap: 10, marginBottom: 8, flexWrap: 'wrap' }}>
          <button style={{ border: 0, background: 'none', padding: 0, fontSize: 16, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }} onClick={() => onOuvrirFiche(d.nom)} title="Ouvrir la fiche">{d.nom}</button>
          <span style={{ color: MUT, fontSize: 13 }}>{d.zone}{ouv ? ` · ouverture le ${jja(ouv)}` : ''} · {d.etapeNom}</span>
        </div>
        <div style={{ overflowX: 'auto', border: `0.5px solid ${LIGNE}`, borderRadius: 10 }}>
          <div style={{ minWidth: 860 }}>
            <div style={{ display: 'flex', gap: 12, padding: '6px 10px', fontSize: 12, color: MUT, borderBottom: `0.5px solid ${LIGNE}` }}>
              <span style={{ width: 92, flex: '0 0 auto' }}>Quand</span><span style={{ flex: '1 1 auto' }}>À faire</span><span style={{ width: 96, flex: '0 0 auto' }}>Qui</span><span style={{ width: 210, flex: '0 0 auto' }}>Documents PDF</span><span style={{ width: 170, flex: '0 0 auto' }}>Lien</span><span style={{ width: 84, flex: '0 0 auto' }}>État</span>
            </div>
            <Tableau titre={`① DIP${debutDip ? ` remis le ${jja(debutDip)}` : ''}`} lignes={dip} />
            <Tableau titre={`② Contrat${sigLe ? ` signé le ${jja(sigLe)}` : ' — pas encore signé'}`} lignes={contrat} />
          </div>
        </div>
      </div>
      <div className="crm-gd-cote" style={{ width: 340, flex: '0 0 auto' }}>
        <Pack d={d} onFlash={onFlash} onMaj={onMaj} />
        <FormateursDossier d={d} onFlash={onFlash} onMaj={onMaj} />
        <Equipe d={d} v={v} onFlash={onFlash} onMaj={onMaj} />
      </div>
    </div>
  )
}

/** Le pack de signature : contrat signé, guides en PDF, countdown + PIN, application de formation, SMS. */
function Pack({ d, onFlash, onMaj }: { d: GdDossier; onFlash: (ok: boolean, m: string) => void; onMaj: () => void }) {
  const docs = [
    d.contrat.signeId ? { id: d.contrat.signeId, nom: 'Contrat signé (DocuSign)' } : null,
    d.guides['guide-pre-ouverture'] ? { id: d.guides['guide-pre-ouverture'].id, nom: 'Guide pré-ouverture' } : null,
    d.guides['guide-pre-ouverture-annexe-1'] ? { id: d.guides['guide-pre-ouverture-annexe-1'].id, nom: 'Guide · annexe 1 (rétro-planning)' } : null,
    d.guides['guide-pre-ouverture-annexe-2'] ? { id: d.guides['guide-pre-ouverture-annexe-2'].id, nom: 'Guide · annexe 2 (accompagnement)' } : null,
    d.guides['guide-formations-competences'] ? { id: d.guides['guide-formations-competences'].id, nom: 'Guide des formations et compétences' } : null,
  ].filter((x): x is { id: number; nom: string } => !!x)
  const [coches, setCoches] = useState<Set<number>>(() => new Set(docs.map((x) => x.id)))
  const [sms, setSms] = useState(true)
  const [apercu, setApercu] = useState<{ objet: string; corps: string } | null>(null)
  const [envoi, setEnvoi] = useState(false)
  useEffect(() => { setCoches(new Set(docs.map((x) => x.id))); setApercu(null) }, [d.nom])   // eslint-disable-line react-hooks/exhaustive-deps
  const ids = docs.filter((x) => coches.has(x.id)).map((x) => x.id)
  const voir = async () => { const r = await packGuides(d.nom, ids, false); if (r.d?.objet) setApercu({ objet: r.d.objet, corps: r.d.corps ?? '' }); else onFlash(false, `Aperçu impossible : ${r.erreur}`) }
  const envoyer = async () => {
    if (!d.email) { onFlash(false, 'La fiche n’a pas d’adresse e-mail.'); return }
    if (!window.confirm(`Envoyer le pack de signature à ${d.email}${sms && d.telephone ? ' (et le SMS)' : ''} ?`)) return
    setEnvoi(true)
    const r = await packGuides(d.nom, ids, true)
    if (r.d?.ok && sms && d.telephone && r.d.sms) await sendSms(d.nom, r.d.sms, 'sms', ['Pack signature'])
    setEnvoi(false)
    onFlash(!!r.d?.ok, r.d?.ok ? 'Pack de signature envoyé.' : `Envoi impossible : ${r.d?.message || r.d?.error || r.erreur}`)
    onMaj()
  }
  return (
    <div style={{ border: `1px solid ${d.packLe ? LIGNE : ACCENT}`, borderRadius: 10, padding: '12px 14px', marginBottom: 12 }}>
      <div style={{ display: 'flex', alignItems: 'baseline', gap: 8 }}>
        <b style={{ fontWeight: 500, flex: 1 }}>Pack de signature du contrat</b>
        {d.packLe && <span style={B_OK}>✓ {jj(d.packLe)}</span>}
      </div>
      <div style={{ fontSize: 12, color: MUT, margin: '2px 0 8px' }}>{d.nom} · {d.lang === 'nl' ? 'en néerlandais' : 'en français'}</div>
      {docs.map((x) => (
        <label key={x.id} style={{ display: 'flex', gap: 6, alignItems: 'center', fontSize: 12.5, padding: '2px 0', cursor: 'pointer' }}>
          <input type="checkbox" checked={coches.has(x.id)} onChange={() => setCoches((s) => { const n = new Set(s); if (n.has(x.id)) n.delete(x.id); else n.add(x.id); return n })} />
          <span style={{ flex: 1 }}>📄 {x.nom}</span>
          <a href={urlPdf([x.id], x.nom)} target="_blank" rel="noreferrer" style={{ color: SEC, fontSize: 12 }}>👁</a>
        </label>
      ))}
      {!d.contrat.signeId && <div style={{ fontSize: 12, color: AMBRE }}>⚠ Contrat signé pas encore déposé (Assistant franchisé, étape 5)</div>}
      {!d.guides['guide-pre-ouverture'] && <div style={{ fontSize: 12, color: AMBRE }}>⚠ Guide pré-ouverture à générer</div>}
      {!d.guides['guide-formations-competences'] && <div style={{ fontSize: 12, color: AMBRE }}>⚠ Guide des formations à générer</div>}
      <div style={{ fontSize: 12.5, padding: '4px 0' }}>📱 Countdown : {d.countdown ? <>adresse + PIN {d.countdown.pin}</> : <span style={{ color: AMBRE }}>pas encore créé</span>}</div>
      <div style={{ fontSize: 12.5, padding: '2px 0' }}>📱 Application de formation : lien</div>
      <label style={{ display: 'flex', gap: 6, alignItems: 'center', fontSize: 12.5, padding: '4px 0', opacity: d.telephone ? 1 : 0.5 }} title={d.telephone ? '' : 'Pas de numéro sur la fiche'}>
        <input type="checkbox" checked={sms && !!d.telephone} disabled={!d.telephone} onChange={() => setSms(!sms)} /> 💬 SMS « je vous ai envoyé un e-mail »
      </label>
      <div style={{ display: 'flex', gap: 6, marginTop: 8 }}>
        <button style={btn} onClick={voir}>👁 Aperçu</button>
        <button style={{ ...btnP, opacity: envoi ? 0.6 : 1 }} disabled={envoi} onClick={envoyer}>{envoi ? 'Envoi…' : 'Envoyer'}</button>
      </div>
      {apercu && (
        <div style={{ marginTop: 10, border: `0.5px solid ${LIGNE}`, borderRadius: 8, padding: 10, background: '#FBF9F5', fontSize: 12.5, whiteSpace: 'pre-wrap' }}>
          <b style={{ fontWeight: 500 }}>{apercu.objet}</b>{'\n\n'}{apercu.corps}
        </div>
      )}
    </div>
  )
}

function FormateursDossier({ d, onFlash, onMaj }: { d: GdDossier; onFlash: (ok: boolean, m: string) => void; onMaj: () => void }) {
  const [qr, setQr] = useState<{ url: string; nom: string } | null>(null)
  useEffect(() => {
    if (!qr) return
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); setQr(null) } }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  }, [qr])
  const copier = async (u: string) => { try { await navigator.clipboard.writeText(u); onFlash(true, 'Lien copié.') } catch { window.prompt('Copiez le lien :', u) } }
  const envoyer = async (nom: string, email: string) => {
    if (!email) { onFlash(false, 'Ajoutez d’abord l’e-mail du formateur (Application mobile).'); return }
    if (!window.confirm(`Envoyer son lien à ${nom} (${email}) ?`)) return
    const r = await envoyerLienFormation({ role: 'f', nom })
    onFlash(!!r.d?.ok, r.d?.ok ? `Lien envoyé à ${email}.` : `Envoi impossible : ${r.erreur}`)
    onMaj()
  }
  const parNom = new Map<string, { nom: string; email: string; lien: string; envoyeLe: string; blocs: number[] }>()
  for (const f of d.formateurs) if (f.nom) { const x = parNom.get(f.nom) ?? { nom: f.nom, email: f.email, lien: f.lien, envoyeLe: f.envoyeLe, blocs: [] }; x.blocs.push(f.n); parNom.set(f.nom, x) }
  const sans = d.formateurs.filter((f) => !f.nom).map((f) => f.n)
  return (
    <div style={{ border: `0.5px solid ${LIGNE}`, borderRadius: 10, padding: '10px 12px', marginBottom: 12 }}>
      <div style={{ fontSize: 11, letterSpacing: '.06em', color: MUT, marginBottom: 6 }}>SES FORMATEURS · {d.formateurs.length} BLOCS</div>
      {[...parNom.values()].map((f) => (
        <div key={f.nom} style={{ display: 'flex', alignItems: 'center', gap: 6, padding: '5px 0', borderBottom: `0.5px solid ${LIGNE}`, fontSize: 12.5 }}>
          <span style={{ ...B_GR, width: 54 }} title="Blocs">{f.blocs.join(', ')}</span>
          <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }} title={f.email}>{f.nom}</span>
          <button style={{ ...btn, padding: '2px 6px' }} title="Copier son lien" onClick={() => copier(f.lien)}>⧉</button>
          <button style={{ ...btn, padding: '2px 6px' }} title="QR code" onClick={() => setQr({ url: f.lien, nom: f.nom })}>▦</button>
          <button style={{ ...btn, padding: '2px 6px' }} title="Envoyer son lien par e-mail" onClick={() => envoyer(f.nom, f.email)}>✉</button>
          <span style={{ ...(f.envoyeLe ? B_OK : B_AMB), width: 70 }}>{f.envoyeLe ? 'envoyé' : 'à envoyer'}</span>
        </div>
      ))}
      {sans.length > 0 && <div style={{ fontSize: 12, color: AMBRE, marginTop: 6 }}>⚠ Formateur à désigner : bloc{sans.length > 1 ? 's' : ''} {sans.join(', ')}</div>}
      {qr && createPortal(
        <div onClick={() => setQr(null)} style={{ position: 'fixed', inset: 0, zIndex: 300, background: 'rgba(0,0,0,.35)', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
          <div onClick={(e) => e.stopPropagation()} style={{ background: '#fff', borderRadius: 12, padding: 20, textAlign: 'center', boxShadow: '0 20px 60px rgba(0,0,0,.25)' }}>
            <div style={{ fontWeight: 500, marginBottom: 10 }}>{qr.nom}</div>
            <Qr url={qr.url} taille={260} />
            <div style={{ marginTop: 10 }}><button style={btn} onClick={() => copier(qr.url)}>⧉ Copier le lien</button></div>
          </div>
        </div>, document.body)}
    </div>
  )
}

/** L'équipe du franchisé : chaque collaborateur, son profil, son plan validé (exigé pour l'ouverture). */
function Equipe({ d, v, onFlash, onMaj }: { d: GdDossier; v: GdVue; onFlash: (ok: boolean, m: string) => void; onMaj: () => void }) {
  const [nom, setNom] = useState('')
  const [profil, setProfil] = useState<FmtProfil>('vendeur')
  const ajouter = async () => {
    if (!nom.trim()) return
    const r = await ajouterEquipier(d.nom, nom.trim(), profil)
    if (!r.d?.ok) onFlash(false, `Ajout impossible : ${r.erreur}`)
    setNom(''); onMaj()
  }
  const basculer = async (id: number, valide: boolean) => { const r = await majEquipier(id, { valide }); if (!r.d?.ok) onFlash(false, `Impossible : ${r.erreur}`); onMaj() }
  const retirer = async (id: number, n: string) => { if (!window.confirm(`Retirer ${n} de l’équipe ?`)) return; await retirerEquipier(id); onMaj() }
  return (
    <div style={{ border: `0.5px solid ${LIGNE}`, borderRadius: 10, padding: '10px 12px' }}>
      <div style={{ fontSize: 11, letterSpacing: '.06em', color: MUT, marginBottom: 6 }} title="L’ouverture attend que chaque collaborateur ait validé son plan de formation">
        SON ÉQUIPE · {d.equipe.filter((x) => x.valideLe).length}/{d.equipe.length} PLANS VALIDÉS
      </div>
      {d.equipe.map((x) => (
        <div key={x.id} style={{ display: 'flex', alignItems: 'center', gap: 6, padding: '4px 0', borderBottom: `0.5px solid ${LIGNE}`, fontSize: 12.5 }}>
          <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{x.nom}</span>
          <span style={{ ...B_GR, width: 74 }}>{v.profils[x.profil]?.[0].split(' ')[0] ?? x.profil}</span>
          <button style={{ ...(x.valideLe ? B_OK : B_AMB), width: 82, border: 0, cursor: 'pointer', fontFamily: 'inherit' }} title={x.valideLe ? `Plan validé le ${jja(x.valideLe)} par ${x.validePar} — cliquer pour retirer` : 'Marquer le plan validé'}
            onClick={() => basculer(x.id, !x.valideLe)}>{x.valideLe ? `✓ ${jj(x.valideLe)}` : 'à valider'}</button>
          <button style={{ border: 0, background: 'none', color: MUT, cursor: 'pointer', width: 16 }} title="Retirer" onClick={() => retirer(x.id, x.nom)}>✕</button>
        </div>
      ))}
      <div style={{ display: 'flex', gap: 6, marginTop: 8 }}>
        <input placeholder="Nom du collaborateur" value={nom} onChange={(e) => setNom(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') ajouter() }} style={champ} />
        <select value={profil} onChange={(e) => setProfil(e.target.value as FmtProfil)} style={{ ...champ, width: 100 }}>
          {PROFILS.filter((p) => p.k !== 'gerant').map((p) => <option key={p.k} value={p.k}>{p.fr}</option>)}
        </select>
        <button style={btn} onClick={ajouter}>＋</button>
      </div>
    </div>
  )
}

/* ============================ Guide pré-ouverture ============================ */

function GuidePreouverture({ v, onFlash, onMaj, onGenerer, stages }: {
  v: GdVue; onFlash: (ok: boolean, m: string) => void; onMaj: () => void; onGenerer: (d: DemandeGeneration) => void; stages: Stage[]
}) {
  const [sections, setSections] = useState<GdSection[]>(v.guide)
  const [selK, setSelK] = useState(v.guide[0]?.k ?? '')
  const [modifie, setModifie] = useState(false)
  const [lang, setLang] = useState<'fr' | 'nl'>('fr')
  const [glisse, setGlisse] = useState<number | null>(null)
  const [dossier, setDossier] = useState(v.dossiers.find((d) => d.countdown)?.nom ?? v.dossiers[0]?.nom ?? '')
  useEffect(() => { setSections(v.guide); setModifie(false) }, [v.guide])
  const modele = useMemo(() => new Set(v.modele), [v.modele])
  const cle = (t: string) => t.trim().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/’/g, "'").replace(/[^a-z0-9]+/g, ' ').trim()
  const s = sections.find((x) => x.k === selK) ?? sections[0]
  const maj = (f: (x: GdSection[]) => GdSection[]) => { setSections(f); setModifie(true) }
  const majSection = (k: string, p: Partial<GdSection>) => maj((xs) => xs.map((x) => (x.k === k ? { ...x, ...p } : x)))
  const majPoint = (k: string, i: number, p: Partial<GdPoint>) => maj((xs) => xs.map((x) => (x.k === k ? { ...x, points: x.points.map((y, j) => (j === i ? { ...y, ...p } : y)) } : x)))
  const enregistrer = async () => {
    const r = await ecrireGuidePreouverture(sections)
    if (r.d?.ok) { setModifie(false); onFlash(true, 'Guide pré-ouverture enregistré.'); onMaj() } else onFlash(false, `Enregistrement impossible : ${r.erreur}`)
  }
  const retablir = async () => {
    if (!window.confirm('Revenir au contenu de départ du guide ? Vos modifications des sections et des points sont retirées.')) return
    const r = await retablirGuidePreouverture()
    if (r.d?.ok) { onFlash(true, 'Contenu de départ rétabli.'); onMaj() }
  }
  const manquants = s ? s.points.filter((p) => s.type === 'points' && p.j !== null && !modele.has(cle(p.titre.fr))) : []
  const ajouterCountdown = async (cles: string[]) => {
    if (modifie) { onFlash(false, 'Enregistrez d’abord le guide.'); return }
    const r = await ajouterGuideAuCountdown(cles)
    onFlash(!!r.d?.ok, r.d?.ok ? `${r.d.ajoutes} point${r.d.ajoutes > 1 ? 's' : ''} ajouté${r.d.ajoutes > 1 ? 's' : ''} au modèle du countdown et aux countdowns ouverts.` : `Impossible : ${r.erreur}`)
    onMaj()
  }
  const deplacer = (de: number, vers: number) => maj((xs) => { const n = [...xs]; const [x] = n.splice(de, 1); n.splice(vers, 0, x); return n })
  const etapeSig = stages.find((x) => /\bsignature\b/i.test(x.name.normalize('NFD').replace(/[̀-ͯ]/g, '')))?.name ?? ''
  const t = (x: { fr: string; nl: string }) => (lang === 'nl' ? x.nl : x.fr)
  const setT = (x: { fr: string; nl: string }, val: string) => (lang === 'nl' ? { ...x, nl: val } : { ...x, fr: val })
  if (!s) return null
  return (
    <div className="crm-gd-pre" style={{ display: 'flex', gap: 16, alignItems: 'flex-start' }}>
      <div style={{ width: 270, flex: '0 0 auto' }}>
        <div style={{ fontSize: 11, letterSpacing: '.06em', color: MUT, margin: '0 4px 6px' }}>SECTIONS DU GUIDE</div>
        <div style={{ ...rowSec(false), cursor: 'default' }}><span style={{ color: MUT }}>·</span><span style={{ flex: 1 }}>Page de garde et sommaire</span><span style={{ ...B_OK, width: 30 }}>✓</span></div>
        {sections.map((x, i) => (
          <div key={x.k} draggable onDragStart={() => setGlisse(i)} onDragOver={(e) => e.preventDefault()} onDrop={() => { if (glisse !== null && glisse !== i) deplacer(glisse, i); setGlisse(null) }}
            onClick={() => setSelK(x.k)} style={rowSec(x.k === s.k)}>
            <span style={{ color: MUT, cursor: 'grab' }} title="Glisser pour réordonner">⋮⋮</span>
            <span style={{ flex: 1, minWidth: 0 }}>{i + 1}. {x.titre.fr}</span>
            <span style={{ ...B_GR, width: 30 }}>{x.points.length}</span>
          </div>
        ))}
        <div style={rowSec(false)}><span style={{ color: MUT }}>·</span><span style={{ flex: 1 }}>Annexe 1 · Rétro-planning <span style={{ color: MUT, fontSize: 12 }}>— lu dans le countdown</span></span><span style={{ ...B_BL, width: 30 }}>⟲</span></div>
        <div style={rowSec(false)}><span style={{ color: MUT }}>·</span><span style={{ flex: 1 }}>Annexe 2 · Accompagnement commercial</span><span style={{ ...(v.aTrancher.length ? B_AMB : B_OK), width: 30 }}>{v.aTrancher.length ? `⚠${v.aTrancher.length}` : '✓'}</span></div>
        <div style={{ display: 'flex', gap: 6, marginTop: 8, flexWrap: 'wrap' }}>
          <button style={btn} onClick={() => { const k = 's' + Date.now().toString(36); maj((xs) => [...xs, { k, titre: { fr: 'Nouvelle section', nl: '' }, intro: { fr: '', nl: '' }, type: 'points', points: [] }]); setSelK(k) }}>＋ Section</button>
          <button style={btn} onClick={retablir} title="Revenir au contenu de départ">↺</button>
        </div>
        {v.aTrancher.length > 0 && (
          <div style={{ marginTop: 14, border: `0.5px solid ${LIGNE}`, borderRadius: 10, padding: '10px 12px', background: '#FBF9F5' }}>
            <div style={{ fontSize: 11, letterSpacing: '.06em', color: MUT, marginBottom: 4 }} title="Les « [À CONFIRMER] » restés dans le texte de l’annexe 2 (Paramètres → Documents)">ANNEXE 2 · À TRANCHER</div>
            {v.aTrancher.map((x, i) => <div key={i} style={{ fontSize: 12.5, color: AMBRE, padding: '1px 0' }}>⚠ {x}</div>)}
          </div>
        )}
      </div>
      <div style={{ flex: '1 1 auto', minWidth: 0 }}>
        <div style={{ display: 'flex', gap: 8, alignItems: 'center', marginBottom: 8, flexWrap: 'wrap' }}>
          <input value={t(s.titre)} onChange={(e) => majSection(s.k, { titre: setT(s.titre, e.target.value) })} style={{ ...champ, fontSize: 15, fontWeight: 500, flex: '1 1 260px', width: 'auto' }} placeholder={lang === 'nl' ? 'Titel (Nederlands)' : 'Titre'} />
          <div style={{ display: 'flex', gap: 2 }}>
            {(['fr', 'nl'] as const).map((l) => <button key={l} style={{ ...btn, background: lang === l ? '#1C1A17' : GRIS, color: lang === l ? '#fff' : '#1C1A17' }} onClick={() => setLang(l)}>{l.toUpperCase()}</button>)}
          </div>
          <button style={{ ...btn, color: ACCENT }} title="Supprimer la section" onClick={() => { if (window.confirm(`Supprimer la section « ${s.titre.fr} » ?`)) { maj((xs) => xs.filter((x) => x.k !== s.k)); setSelK(sections[0]?.k ?? '') } }}>✕</button>
        </div>
        <textarea value={t(s.intro)} onChange={(e) => majSection(s.k, { intro: setT(s.intro, e.target.value) })} rows={2} placeholder="Texte d’introduction (imprimé)" style={{ ...champ, resize: 'vertical', marginBottom: 10 }} />
        <div style={{ border: `0.5px solid ${LIGNE}`, borderRadius: 10, overflowX: 'auto' }}>
          <div style={{ minWidth: 760 }}>
            <div style={{ display: 'flex', gap: 8, padding: '6px 10px', fontSize: 12, color: MUT, borderBottom: `0.5px solid ${LIGNE}` }}>
              <span style={{ flex: '1 1 auto' }}>{s.type === 'contacts' ? 'Rôle' : 'Point'}</span>
              {s.type === 'points' && <><span style={{ width: 112 }}>Qui</span><span style={{ width: 70 }} title="Jours avant l’ouverture (vide = pas de date)">Échéance</span></>}
              <span style={{ width: 150 }}>{s.type === 'contacts' ? 'Contact' : 'Preuve'}</span>
              {s.type === 'points' && <span style={{ width: 96 }}>Countdown</span>}
              <span style={{ width: 54 }} />
            </div>
            {s.points.map((p, i) => {
              const lie = modele.has(cle(p.titre.fr))
              return (
                <div key={p.k + i} style={{ display: 'flex', gap: 8, alignItems: 'center', padding: '5px 10px', borderBottom: `0.5px solid ${LIGNE}` }}>
                  <input value={t(p.titre)} onChange={(e) => majPoint(s.k, i, { titre: setT(p.titre, e.target.value) })} style={{ ...champ, flex: '1 1 auto', width: 'auto' }} placeholder={lang === 'nl' ? (p.titre.fr || 'Nederlands') : ''} />
                  {s.type === 'points' && <>
                    <select value={p.qui} onChange={(e) => majPoint(s.k, i, { qui: e.target.value as GdQui })} style={{ ...champ, width: 112 }}>
                      {(Object.keys(v.qui) as GdQui[]).map((k) => <option key={k} value={k}>{v.qui[k][0]}</option>)}
                    </select>
                    <span style={{ width: 70, display: 'flex', alignItems: 'center', gap: 2 }}>
                      <span style={{ fontSize: 12, color: SEC }}>J-</span>
                      <input value={p.j ?? ''} onChange={(e) => majPoint(s.k, i, { j: e.target.value === '' ? null : Number(e.target.value.replace(/\D/g, '')) || 0 })} style={{ ...champ, width: 50 }} />
                    </span>
                  </>}
                  <input value={t(p.preuve)} onChange={(e) => majPoint(s.k, i, { preuve: setT(p.preuve, e.target.value) })} style={{ ...champ, width: 150 }} placeholder={lang === 'nl' ? (p.preuve.fr || '') : ''} />
                  {s.type === 'points' && <span style={{ width: 96 }}>
                    {p.j === null ? <span style={{ color: MUT, fontSize: 12 }}>—</span> : lie ? <span style={{ ...B_OK, width: 92 }}>✓ point lié</span>
                      : <button style={{ ...B_AMB, width: 92, border: 0, cursor: 'pointer', fontFamily: 'inherit' }} onClick={() => ajouterCountdown([`${s.k}.${p.k}`])}>＋ ajouter</button>}
                  </span>}
                  <span style={{ width: 54, display: 'flex', gap: 2 }}>
                    <button style={{ border: 0, background: 'none', cursor: 'pointer', color: SEC, padding: 0, width: 16 }} disabled={i === 0} onClick={() => maj((xs) => xs.map((x) => { if (x.k !== s.k) return x; const n = [...x.points]; [n[i - 1], n[i]] = [n[i], n[i - 1]]; return { ...x, points: n } }))}>↑</button>
                    <button style={{ border: 0, background: 'none', cursor: 'pointer', color: SEC, padding: 0, width: 16 }} disabled={i === s.points.length - 1} onClick={() => maj((xs) => xs.map((x) => { if (x.k !== s.k) return x; const n = [...x.points]; [n[i + 1], n[i]] = [n[i], n[i + 1]]; return { ...x, points: n } }))}>↓</button>
                    <button style={{ border: 0, background: 'none', cursor: 'pointer', color: MUT, padding: 0, width: 16 }} title="Retirer" onClick={() => maj((xs) => xs.map((x) => (x.k === s.k ? { ...x, points: x.points.filter((_, j) => j !== i) } : x)))}>✕</button>
                  </span>
                </div>
              )
            })}
          </div>
        </div>
        <div style={{ display: 'flex', gap: 8, marginTop: 10, flexWrap: 'wrap', alignItems: 'center' }}>
          <button style={btn} onClick={() => maj((xs) => xs.map((x) => (x.k === s.k ? { ...x, points: [...x.points, { k: 'p' + Date.now().toString(36), titre: { fr: '', nl: '' }, qui: 'franchise', j: s.type === 'points' ? 30 : null, preuve: { fr: '', nl: '' } }] } : x)))}>＋ Point</button>
          {manquants.length > 0 && <button style={btn} onClick={() => ajouterCountdown(manquants.map((p) => `${s.k}.${p.k}`))}>⇄ Ajouter les {manquants.length} points manquants au modèle du countdown</button>}
          <span style={{ flex: 1 }} />
          {modifie && <span style={{ fontSize: 12.5, color: AMBRE }}>Modifié</span>}
          <button style={{ ...btnP, opacity: modifie ? 1 : 0.5 }} disabled={!modifie} onClick={enregistrer}>Enregistrer le guide</button>
        </div>
      </div>
      <div className="crm-gd-cote" style={{ width: 300, flex: '0 0 auto' }}>
        <div style={{ fontSize: 11, letterSpacing: '.06em', color: MUT, margin: '0 4px 6px' }}>IMPRIMER POUR UN DOSSIER</div>
        <select value={dossier} onChange={(e) => setDossier(e.target.value)} style={{ ...champ, marginBottom: 8 }}>
          {v.dossiers.map((d) => <option key={d.nom} value={d.nom}>{d.nom}{d.countdown?.ouverture ? ` · ouverture ${jja(d.countdown.ouverture)}` : ''}</option>)}
        </select>
        <div style={{ fontSize: 12.5, color: SEC, marginBottom: 8 }} title="Le guide imprimé reprend ces sections, avec les dates du countdown du dossier (échéances, points faits) ; l’annexe 1 reprend son calendrier">
          Dates lues dans le countdown du dossier
        </div>
        <button style={{ ...btnP, width: '100%' }} disabled={!dossier || modifie} title={modifie ? 'Enregistrez d’abord le guide' : ''}
          onClick={() => onGenerer({ code: 'guide-pre-ouverture', cand: dossier, etape: etapeSig })}>Générer le guide + 2 annexes</button>
      </div>
    </div>
  )
}
const rowSec = (on: boolean): React.CSSProperties => ({ display: 'flex', alignItems: 'center', gap: 8, padding: '8px 8px', borderRadius: 7, background: on ? '#F6EDEE' : 'transparent', fontSize: 13.5, cursor: 'pointer', borderBottom: `0.5px solid ${LIGNE}` })

/* ============================ Formations et compétences ============================ */

/**
 * Les standards du réseau reliés à une compétence (code C-… du référentiel v25) : ceux du Cockpit qui la
 * citent, plus ceux que la compétence cite elle-même. null = référentiel pas encore lu ; [] = aucun.
 */
function standardsDe(reseau: MrReferentiel | null, code: string): MrStandard[] | null {
  if (!reseau || !reseau.disponible) return null
  const ids = new Set(reseau.competences.find((c) => c.code === code)?.standards ?? [])
  return reseau.standards.filter((s) => s.competences.includes(code) || ids.has(s.id))
}

/** La case « Standards » d'une compétence (largeur fixe, lecture seule). */
function CelStandards({ it, reseau, reseauErr }: { it: FmtItemRef; reseau: MrReferentiel | null; reseauErr: string }) {
  if (!it.id.startsWith('C-')) return <span style={{ color: MUT }} title="Point de formation (FO) : pas de code de compétence C-… à relier">—</span>
  if (!reseau) return <span style={{ color: MUT }} title={reseauErr ? `Référentiel du Cockpit illisible : ${reseauErr}` : 'Lecture du référentiel du Cockpit…'}>{reseauErr ? '—' : '…'}</span>
  const l = standardsDe(reseau, it.id)
  if (!l) return <span style={{ color: MUT }} title={`Référentiel du Cockpit illisible : ${reseau.erreur}`}>—</span>
  if (!l.length) return <span style={{ ...B_AMB, width: 112 }} title={`Aucun standard du Cockpit n’est relié à ${it.id} : à écrire ou à relier dans le Cockpit › Formation`}>aucun standard</span>
  const vus = l.slice(0, 2)
  return (
    <span style={{ display: 'flex', flexDirection: 'column', gap: 1, minWidth: 0 }} title={l.map((s) => `${s.code} · ${s.fr}${s.statut === 'brouillon' ? ' (brouillon)' : ''}`).join('\n')}>
      {vus.map((s) => (
        <a key={s.id} href={lienCockpit(reseau, s.lien)} target="_blank" rel="noopener" onClick={(e) => e.stopPropagation()} title={`${s.code} · ${s.fr}${s.statut === 'brouillon' ? ' (brouillon)' : ''} — ouvrir dans le Cockpit`}
          style={{ fontSize: 11.5, fontWeight: 600, color: s.statut === 'brouillon' ? MUT : ACCENT, textDecoration: 'none', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{s.code}</a>
      ))}
      {l.length > 2 && <span style={{ fontSize: 11.5, color: SEC }}>+ {l.length - 2} autre{l.length > 3 ? 's' : ''}</span>}
    </span>
  )
}

function Formations({ r, onR, onFlash, reseau, reseauErr, onRelireReseau }: {
  r: FmtReferentiel; onR: (x: FmtReferentiel) => void; onFlash: (ok: boolean, m: string) => void
  reseau: MrReferentiel | null; reseauErr: string; onRelireReseau: () => void
}) {
  const [blocN, setBlocN] = useState(r.blocs.find((b) => b.items.some((it) => it.critPropose))?.n ?? r.blocs[0].n)
  const [selId, setSelId] = useState<string>('')
  const [reglage, setReglage] = useState(false)
  const [q, setQ] = useState('')
  const b = r.blocs.find((x) => x.n === blocN) ?? r.blocs[0]
  const tous = r.blocs.flatMap((x) => x.items.map((it) => ({ ...it, bloc: x })))
  const f = q.trim().toLowerCase()
  const items = f ? tous.filter((it) => `${it.fr} ${it.fo} ${it.crit}`.toLowerCase().includes(f)) : b.items.map((it) => ({ ...it, bloc: b }))
  const sel = tous.find((it) => it.id === selId) ?? items[0]
  const poser = async (id: string, x: FmtItemEdit) => {
    const res = await ecrireReferentielFormation({ [id]: x })
    if (res.d) onR(res.d); else onFlash(false, `Enregistrement impossible : ${res.erreur}`)
  }
  const poserHeures = async (n: number, h: string) => {
    const res = await ecrireReferentielFormation({}, { heuresBlocs: { [n]: h === '' ? '' : Number(h.replace(',', '.')) } })
    if (res.d) onR(res.d); else onFlash(false, `Enregistrement impossible : ${res.erreur}`)
  }
  const accepterTout = async () => {
    const props = b.items.filter((it) => it.critPropose)
    if (!props.length || !window.confirm(`Accepter les ${props.length} critères proposés du bloc ${b.n} ? Ils restent modifiables.`)) return
    const res = await ecrireReferentielFormation(Object.fromEntries(props.map((it) => [it.id, { crit: it.critPropFr, critNl: it.critPropNl }])))
    if (res.d) { onR(res.d); onFlash(true, 'Critères acceptés.') }
  }
  const total = r.blocs.reduce((n, x) => n + x.heures, 0)
  const nbProp = (x: typeof b) => x.items.filter((it) => it.critPropose).length
  const exporter = () => {
    const l = [['Bloc', 'Compétence', 'Code', 'Réussi si…', 'Proposé', 'Phase', 'Bloquante', '5 pôles', 'Renouvellement (mois)', 'Profils', 'Fiche', 'Vidéo'].join(';')]
    for (const it of tous) l.push([`${it.bloc.n}. ${it.bloc.fr}`, it.fr, it.fo, it.crit, it.critPropose ? 'oui' : 'non', PHASE_COUL[it.phase].titre, it.bloq ? 'oui' : 'non', it.poles ? 'oui' : 'non', it.renouv || '', it.profils.join(', '), it.fiche, it.video].map((x) => `"${String(x).replace(/"/g, '""')}"`).join(';'))
    const a = document.createElement('a')
    a.href = URL.createObjectURL(new Blob(['﻿' + l.join('\r\n')], { type: 'text/csv;charset=utf-8' }))
    a.download = 'formations-et-competences.csv'; a.click()
  }
  return (
    <div>
      <div style={{ display: 'flex', gap: 6, alignItems: 'center', flexWrap: 'wrap', marginBottom: 10 }}>
        <input placeholder="Rechercher dans toutes les compétences" value={q} onChange={(e) => setQ(e.target.value)} style={{ ...champ, width: 280 }} />
        <span style={{ flex: 1 }} />
        <button style={{ ...btn, background: reglage ? '#1C1A17' : GRIS, color: reglage ? '#fff' : '#1C1A17' }} onClick={() => setReglage(!reglage)}>⚙ Les 5 pôles</button>
        <button style={btn} onClick={exporter}>⬇ Exporter</button>
      </div>
      {reglage && <ReglagePoles r={r} onFlash={onFlash} onR={onR} />}
      {(reseauErr || (reseau && (!reseau.disponible || reseau.perime))) && (
        <div style={{ fontSize: 12.5, color: AMBRE, margin: '0 0 10px', display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
          ⚠ {reseau?.disponible ? `Standards du réseau : copie du Cockpit${reseau.lu ? ` du ${jja(reseau.lu)}` : ''} (${reseau.erreur})` : `Standards du réseau illisibles : ${reseau?.erreur || reseauErr}`}
          <button style={btn} onClick={onRelireReseau}>↻ Réessayer</button>
        </div>
      )}
      <div className="crm-gd-fmt" style={{ display: 'flex', gap: 16, alignItems: 'flex-start' }}>
        <div style={{ width: 280, flex: '0 0 auto' }}>
          <div style={{ fontSize: 11, letterSpacing: '.06em', color: MUT, margin: '0 4px 6px' }}>LES {r.blocs.length} BLOCS · {String(total).replace('.', ',')} H PRÉVUES</div>
          {r.blocs.map((x) => (
            <div key={x.n} onClick={() => { setBlocN(x.n); setQ(''); setSelId('') }} style={{ ...rowSec(x.n === b.n && !f), padding: '7px 8px' }}>
              <span style={{ ...(x.n === b.n ? B_RUB : B_GR), width: 24 }}>{x.n}</span>
              <span style={{ flex: 1, minWidth: 0, fontSize: 13 }}>{x.fr}</span>
              <span style={{ width: 40, fontSize: 12, color: SEC, textAlign: 'right' }}>{x.heures ? `${String(x.heures).replace('.', ',')} h` : '—'}</span>
              <span style={{ ...(nbProp(x) ? B_AMB : B_OK), width: 40 }} title={nbProp(x) ? `${nbProp(x)} critère(s) proposé(s), à accepter ou réécrire` : 'Critères acceptés'}>{nbProp(x) ? `⚠ ${nbProp(x)}` : '✓'}</span>
            </div>
          ))}
        </div>
        <div style={{ flex: '1 1 auto', minWidth: 0 }}>
          {!f && (
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 8, flexWrap: 'wrap' }}>
              <b style={{ fontWeight: 500, fontSize: 14 }}>Bloc {b.n} · {b.fr}</b>
              <span style={{ fontSize: 12.5, color: MUT }}>{b.role} · {b.fo}</span>
              <span style={{ flex: 1 }} />
              <span style={{ fontSize: 12.5, color: SEC }}>Heures prévues</span>
              <input key={`h${b.n}${b.heures}`} defaultValue={String(b.heures).replace('.', ',')} onBlur={(e) => { if (e.target.value.replace(',', '.') !== String(b.heures)) poserHeures(b.n, e.target.value) }} style={{ ...champ, width: 60 }} />
              {nbProp(b) > 0 && <button style={btn} onClick={accepterTout}>✓ Accepter les {nbProp(b)} critères proposés</button>}
            </div>
          )}
          <div style={{ border: `0.5px solid ${LIGNE}`, borderRadius: 10, overflowX: 'auto' }}>
            <div style={{ minWidth: 890 }}>
              <div style={{ display: 'flex', gap: 10, padding: '6px 10px', fontSize: 12, color: MUT, borderBottom: `0.5px solid ${LIGNE}` }}>
                <span style={{ width: 170 }}>Compétence</span>
                <span style={{ width: 120, flex: '0 0 auto' }} title="Les standards du réseau reliés à ce code C-… dans le Cockpit (lecture seule)">Standards</span>
                <span style={{ flex: 1 }}>Réussi si…</span><span style={{ width: 84 }}>Phase</span>
                <span style={{ width: 52 }} title="Bloquante pour l’attestation">Bloq.</span><span style={{ width: 52 }} title="Notée sur les 5 pôles">Pôles</span><span style={{ width: 60 }}>Renouv.</span><span style={{ width: 44 }}>Fiche</span>
              </div>
              {items.map((it) => (
                <div key={it.id} onClick={() => setSelId(it.id)} style={{ display: 'flex', gap: 10, alignItems: 'flex-start', padding: '7px 10px', borderBottom: `0.5px solid ${LIGNE}`, cursor: 'pointer', background: sel?.id === it.id ? '#F6EDEE' : 'transparent', fontSize: 13 }}>
                  <span style={{ width: 170, flex: '0 0 auto' }}>{it.fr}{f && <span style={{ display: 'block', fontSize: 11.5, color: MUT }}>bloc {it.bloc.n}</span>}</span>
                  <span style={{ width: 120, flex: '0 0 auto', display: 'flex', minWidth: 0 }}><CelStandards it={it} reseau={reseau} reseauErr={reseauErr} /></span>
                  <span style={{ flex: '1 1 auto', minWidth: 0, fontSize: 12.5, color: it.critPropose ? SEC : '#1C1A17', fontStyle: it.critPropose ? 'italic' : 'normal' }}>
                    {it.critPropose && <span style={{ ...B_AMB, marginRight: 6, fontStyle: 'normal' }}>proposé</span>}{it.crit || <span style={B_AMB}>⚠ à écrire</span>}
                  </span>
                  <span style={{ width: 84, flex: '0 0 auto' }}><span style={{ ...badge(PHASE_COUL[it.phase].bg, PHASE_COUL[it.phase].fg), width: 80 }}>{PHASE_COUL[it.phase].titre}</span></span>
                  <span style={{ width: 52, flex: '0 0 auto' }}><span style={{ ...(it.bloq ? B_RUB : B_GR), width: 44 }}>{it.bloq ? 'oui' : 'non'}</span></span>
                  <span style={{ width: 52, flex: '0 0 auto' }}><span style={{ ...(it.poles ? B_BL : B_GR), width: 44 }}>{it.poles ? 'oui' : 'non'}</span></span>
                  <span style={{ width: 60, flex: '0 0 auto', color: it.renouv ? '#1C1A17' : MUT }}>{it.renouv ? `${it.renouv} mois` : '—'}</span>
                  <span style={{ width: 44, flex: '0 0 auto' }}>{it.fiche ? '📄' : ''}{it.video ? '▶' : ''}{!it.fiche && !it.video ? <span style={{ color: MUT }}>＋</span> : ''}</span>
                </div>
              ))}
            </div>
          </div>
        </div>
        {sel && <FicheCompetence key={sel.id} it={sel} bloc={sel.bloc} onPoser={(x) => poser(sel.id, x)} reseau={reseau} />}
      </div>
    </div>
  )
}

function FicheCompetence({ it, bloc, onPoser, reseau }: { it: FmtItemRef; bloc: FmtReferentiel['blocs'][number]; onPoser: (x: FmtItemEdit) => void; reseau: MrReferentiel | null }) {
  const stds = it.id.startsWith('C-') ? standardsDe(reseau, it.id) : null
  const [crit, setCrit] = useState(it.crit)
  const [critNl, setCritNl] = useState(it.critNl)
  const [fiche, setFiche] = useState(it.fiche)
  const [video, setVideo] = useState(it.video)
  const ecrireCrit = () => { if (crit !== it.crit || critNl !== it.critNl) onPoser({ crit, critNl }) }
  const modifie = it.phase !== it.phaseDefaut || it.bloq !== it.bloqDefaut || it.poles !== it.polesDefaut
  return (
    <div className="crm-gd-cote" style={{ width: 340, flex: '0 0 auto', border: `0.5px solid ${LIGNE}`, borderRadius: 10, padding: '12px 14px' }}>
      <div style={{ fontSize: 11, letterSpacing: '.06em', color: MUT }}>{it.fo}{it.fo !== it.id ? ` · ${it.id}` : ''} · BLOC {bloc.n}</div>
      <div style={{ fontSize: 15, fontWeight: 500, margin: '2px 0 10px' }}>{it.fr}</div>
      <label style={{ display: 'block', fontSize: 12, color: MUT, marginBottom: 2 }} title="Ce que le formateur VOIT pour cocher « Réussi » — il le lit dans son application et sur la fiche de validation imprimée">
        Réussi si… {it.critPropose && <span style={{ ...B_AMB, marginLeft: 4 }}>proposé</span>}
      </label>
      <textarea value={crit} onChange={(e) => setCrit(e.target.value)} onBlur={ecrireCrit} rows={3} style={{ ...champ, resize: 'vertical' }} />
      <label style={{ display: 'block', fontSize: 12, color: MUT, margin: '6px 0 2px' }}>Geslaagd als… (néerlandais)</label>
      <textarea value={critNl} onChange={(e) => setCritNl(e.target.value)} onBlur={ecrireCrit} rows={2} style={{ ...champ, resize: 'vertical' }} />
      <div style={{ display: 'flex', gap: 6, marginTop: 6 }}>
        {it.critPropose && <button style={btn} onClick={() => onPoser({ crit: it.critPropFr, critNl: it.critPropNl })}>✓ Accepter la proposition</button>}
        {!it.critPropose && it.critPropFr && it.crit !== it.critPropFr && <button style={btn} title={it.critPropFr} onClick={() => { setCrit(''); setCritNl(''); onPoser({ crit: '' }) }}>↺ Proposition</button>}
      </div>
      {it.dfr && it.dfr !== 'Formation suivie' && it.dfr !== 'Formation continue' && <div style={{ fontSize: 12, color: SEC, marginTop: 8 }} title="Ce que le franchisé apprend (référentiel)">{it.dfr}</div>}
      <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 8, marginTop: 12 }}>
        <label style={{ fontSize: 12, color: MUT }}>Phase
          <select value={it.phase} onChange={(e) => onPoser({ phase: e.target.value as FmtPhase })} style={{ ...champ, marginTop: 2, background: PHASE_COUL[it.phase].bg, color: PHASE_COUL[it.phase].fg, border: 0 }}>
            {PHASES.map((x) => <option key={x} value={x}>{PHASE_COUL[x].titre}</option>)}
          </select>
        </label>
        <label style={{ fontSize: 12, color: MUT }} title="Une formation à refaire régulièrement (HACCP chaque année…) : rappel par e-mail 30 jours avant">Renouvellement
          <select value={String(it.renouv)} onChange={(e) => onPoser({ renouv: Number(e.target.value) })} style={{ ...champ, marginTop: 2 }}>
            {[0, 6, 12, 18, 24, 36].map((m) => <option key={m} value={m}>{m ? `tous les ${m} mois` : 'aucun'}</option>)}
          </select>
        </label>
      </div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginTop: 10 }}>
        <Interrupteur on={it.bloq} onClick={() => onPoser({ bloq: !it.bloq })} titre="Bloquante pour l’attestation" /><span style={{ fontSize: 12.5 }}>Bloquante pour l’attestation</span>
      </div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginTop: 8 }}>
        <Interrupteur on={it.poles} onClick={() => onPoser({ poles: !it.poles })} titre="Notée sur les 5 pôles" /><span style={{ fontSize: 12.5 }}>Notée sur les 5 pôles</span>
        {modifie && <button style={{ border: 0, background: 'none', cursor: 'pointer', color: SEC, marginLeft: 'auto' }} title="Phase, bloquante et pôles du référentiel" onClick={() => onPoser({ phase: it.phaseDefaut, bloq: it.bloqDefaut, poles: it.polesDefaut })}>↺</button>}
      </div>
      <label style={{ display: 'block', fontSize: 12, color: MUT, margin: '12px 0 2px' }} title="Ouverte dans l’application du formateur et du candidat (adresse https)">Fiche technique (lien)</label>
      <input value={fiche} onChange={(e) => setFiche(e.target.value)} onBlur={() => { if (fiche !== it.fiche) onPoser({ fiche }) }} placeholder="https://…" style={champ} />
      <label style={{ display: 'block', fontSize: 12, color: MUT, margin: '8px 0 2px' }}>Vidéo (lien)</label>
      <input value={video} onChange={(e) => setVideo(e.target.value)} onBlur={() => { if (video !== it.video) onPoser({ video }) }} placeholder="https://…" style={champ} />
      {((fiche && !it.fiche && fiche === fiche.trim() && !/^https:\/\//.test(fiche)) || (video && !/^https:\/\//.test(video))) && <div style={{ fontSize: 12, color: ACCENT, marginTop: 4 }}>⚠ Adresse en https:// seulement</div>}
      {stds && (
        <>
          <div style={{ fontSize: 12, color: MUT, margin: '12px 0 4px' }} title="Le référentiel commun, édité dans le Cockpit › Formation">Standards du réseau</div>
          {stds.length ? stds.map((s) => (
            <a key={s.id} href={lienCockpit(reseau!, s.lien)} target="_blank" rel="noopener" style={{ display: 'flex', gap: 8, fontSize: 12.5, color: '#1C1A17', textDecoration: 'none', padding: '2px 0' }} title="Ouvrir dans le Cockpit (nouvel onglet)">
              <span style={{ width: 112, flex: '0 0 auto', fontWeight: 600, color: s.statut === 'brouillon' ? MUT : ACCENT, fontSize: 11.5, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{s.code}</span>
              <span style={{ flex: 1, minWidth: 0 }}>{s.fr}{s.statut === 'brouillon' ? <span style={{ color: MUT }}> · brouillon</span> : null}</span>
              <span style={{ color: MUT }}>↗</span>
            </a>
          )) : <span style={{ ...B_AMB }} title="À écrire ou à relier dans le Cockpit › Formation">aucun standard</span>}
        </>
      )}
      <div style={{ fontSize: 12, color: MUT, margin: '12px 0 4px' }}>Profils concernés (plans de formation)</div>
      <div style={{ display: 'flex', flexWrap: 'wrap', gap: 4 }}>
        {PROFILS.map((p) => {
          const on = it.profils.includes(p.k)
          return <button key={p.k} style={{ ...btn, background: on ? ACCENT : GRIS, color: on ? '#fff' : '#1C1A17' }} onClick={() => onPoser({ profils: on ? it.profils.filter((x) => x !== p.k) : [...it.profils, p.k] })}>{p.fr}</button>
        })}
      </div>
    </div>
  )
}

/* ============================ Examen et renouvellements ============================ */

function Examen({ v, onFlash, onMaj, onOuvrirFiche, stages }: { v: GdVue; onFlash: (ok: boolean, m: string) => void; onMaj: () => void; onOuvrirFiche: (n: string) => void; stages: Stage[] }) {
  const regle = async (k: keyof typeof v.regles) => {
    const r = await ecrireReglesGuides({ [k]: !v.regles[k] })
    if (r.d?.ok) onMaj(); else onFlash(false, `Impossible : ${r.erreur}`)
  }
  const nomEtape = (i: number | null) => (i != null && stages[i] ? `Étape ${i + 1} « ${stages[i].name} »` : null)
  const exam = nomEtape(v.etapes.examen), ouv = nomEtape(v.etapes.ouverture)
  const renouv = async (prospect: string, item: string, titre: string) => {
    if (!window.confirm(`Noter « ${titre} » renouvelée aujourd’hui pour ${prospect} ?`)) return
    const r = await noterRecyclage(prospect, item)
    onFlash(!!r.d?.ok, r.d?.ok ? 'Renouvellement noté.' : `Impossible : ${r.erreur}`)
    onMaj()
  }
  const signes = v.dossiers.filter((d) => d.contrat.aSigne || d.formation.valides > 0)
  return (
    <div className="crm-gd-exam" style={{ display: 'flex', gap: 16, alignItems: 'flex-start' }}>
      <div style={{ flex: '1 1 auto', minWidth: 0 }}>
        <div style={{ border: `0.5px solid ${LIGNE}`, borderRadius: 10, padding: '12px 14px', marginBottom: 14 }}>
          <b style={{ fontWeight: 500 }}>Règles du parcours</b>
          {[
            { k: 'examen' as const, txt: <><b style={{ fontWeight: 500 }}>{exam ?? 'Étape « Journée test & examen »'}</b> : la valider exige le bloc 10 « Mise en route · examen » validé et signé, ses compétences bloquantes réussies</>, manque: !exam },
            { k: 'ouverture' as const, txt: <><b style={{ fontWeight: 500 }}>{ouv ?? 'Étape « Ouverture »'}</b> : grisée tant que l’attestation de fin de formation n’est pas délivrée (toutes les compétences bloquantes réussies)</>, manque: !ouv },
            { k: 'equipe' as const, txt: <><b style={{ fontWeight: 500 }}>Équipe formée</b> : l’ouverture attend aussi que chaque collaborateur ait validé son plan de formation</>, manque: !ouv },
          ].map((x) => (
            <div key={x.k} style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '8px 0', borderTop: `0.5px solid ${LIGNE}`, fontSize: 13 }}>
              <Interrupteur on={v.regles[x.k]} onClick={() => regle(x.k)} titre={v.regles[x.k] ? 'Règle active' : 'Règle éteinte'} />
              <span style={{ flex: 1 }}>{x.txt}{x.manque && <span style={{ color: AMBRE }}> · ⚠ aucune étape de ce nom dans le parcours</span>}</span>
            </div>
          ))}
        </div>
        <div style={{ fontSize: 11, letterSpacing: '.06em', color: MUT, margin: '0 4px 6px' }}>CANDIDATS FRANCHISÉS EN FORMATION · {signes.length}</div>
        <div style={{ border: `0.5px solid ${LIGNE}`, borderRadius: 10, overflowX: 'auto' }}>
          <div style={{ minWidth: 820 }}>
            <div style={{ display: 'flex', gap: 10, padding: '6px 10px', fontSize: 12, color: MUT, borderBottom: `0.5px solid ${LIGNE}` }}>
              <span style={{ flex: 1 }}>Candidat · lieu</span><span style={{ width: 96 }}>Blocs</span><span style={{ width: 150 }}>Examen (journée test)</span><span style={{ width: 120 }}>Attestation</span><span style={{ width: 90 }}>Équipe</span><span style={{ width: 100 }}>Ouverture</span>
            </div>
            {signes.map((d) => {
              const eqV = d.equipe.filter((x) => x.valideLe).length
              return (
                <div key={d.nom} style={{ display: 'flex', gap: 10, alignItems: 'center', padding: '8px 10px', borderBottom: `0.5px solid ${LIGNE}`, fontSize: 13 }}>
                  <span style={{ flex: 1, minWidth: 0 }}><button onClick={() => onOuvrirFiche(d.nom)} style={{ border: 0, background: 'none', padding: 0, cursor: 'pointer', fontFamily: 'inherit', fontSize: 13.5 }}>{d.nom}</button>
                    <span style={{ display: 'block', fontSize: 11.5, color: MUT }}>{d.zone}</span></span>
                  <span style={{ width: 96 }}><span style={{ ...(d.formation.complet ? B_OK : d.formation.valides ? B_AMB : B_GR), width: 88 }} title={d.formation.manque.join(' · ')}>{d.formation.valides}/{d.formateurs.length} blocs</span></span>
                  <span style={{ width: 150 }}><span style={{ ...(d.examen.valideLe ? (d.examen.reussi ? B_OK : B_RUB) : B_GR), width: 140 }}>{d.examen.valideLe ? (d.examen.reussi ? `✓ réussi le ${jj(d.examen.valideLe)}` : `✗ à refaire · bloc 10`) : 'à planifier'}</span></span>
                  <span style={{ width: 120 }}>{d.formation.complet ? <a href={urlAttestationFormation(d.nom)} target="_blank" rel="noreferrer" style={{ ...B_OK, width: 112, textDecoration: 'none' }}>✓ Attestation</a> : <span style={{ ...B_GR, width: 112 }} title={d.formation.manque.join(' · ')}>à délivrer</span>}</span>
                  <span style={{ width: 90 }}><span style={{ ...(d.equipe.length && eqV === d.equipe.length ? B_OK : d.equipe.length ? B_AMB : B_GR), width: 84 }}>{d.equipe.length ? `${eqV}/${d.equipe.length}` : '—'}</span></span>
                  <span style={{ width: 100, fontSize: 12.5, color: SEC }}>{d.countdown?.ouverture ? jja(d.countdown.ouverture) : '—'}</span>
                </div>
              )
            })}
            {!signes.length && <div style={{ padding: 16, color: MUT, fontSize: 13 }}>Aucun candidat signé en formation.</div>}
          </div>
        </div>
      </div>
      <div className="crm-gd-cote" style={{ width: 340, flex: '0 0 auto' }}>
        <div style={{ fontSize: 11, letterSpacing: '.06em', color: MUT, margin: '0 4px 6px' }} title="E-mail au franchisé et à l’équipe (« Prévenir à chaque nouveau lead ») 30 jours avant l’échéance">
          RENOUVELLEMENTS · {v.renouvellements.length}
        </div>
        {v.renouvellements.slice(0, 30).map((x, i) => (
          <div key={i} style={{ border: `0.5px solid ${LIGNE}`, borderRadius: 10, padding: '10px 12px', marginBottom: 8 }}>
            <div style={{ display: 'flex', gap: 8, alignItems: 'baseline' }}>
              <b style={{ fontWeight: 500, flex: 1, fontSize: 13 }}>{x.titre}</b>
              <span style={{ ...(x.jours < 0 ? B_RUB : x.jours <= 30 ? B_AMB : B_GR), width: 92 }}>{x.jours < 0 ? `dépassé ${-x.jours} j` : `dans ${x.jours > 60 ? `${Math.round(x.jours / 30)} mois` : `${x.jours} j`}`}</span>
            </div>
            <div style={{ fontSize: 12, color: MUT, marginTop: 2 }}>{x.prospect} · tous les {x.mois} mois · avant le {jja(x.echeance)}{x.formateur ? ` · ${x.formateur}` : ''}</div>
            <div style={{ marginTop: 6 }}><button style={{ ...btn, padding: '2px 8px' }} onClick={() => renouv(x.prospect, x.item, x.titre)}>✓ Renouvelée</button></div>
          </div>
        ))}
        {!v.renouvellements.length && <div style={{ fontSize: 13, color: MUT }}>Aucune formation à renouveler.</div>}
      </div>
    </div>
  )
}

/** La règle des étapes du parcours (fiche) : la raison qui grise « Valider l'étape », sinon null. */
export function raisonGuides(etat: { regles: { examen: boolean; ouverture: boolean; equipe: boolean }; examen: { valideLe: string; reussi: boolean }; attestation: { complet: boolean; manque: string[] }; equipe: { n: number; valides: number } } | null,
  quoi: 'examen' | 'ouverture'): string | null {
  if (!etat) return null
  if (quoi === 'examen' && etat.regles.examen) {
    if (!etat.examen.valideLe) return 'Le bloc 10 (mise en route · examen) n’est pas encore validé et signé par le formateur.'
    if (!etat.examen.reussi) return 'Une compétence bloquante du bloc 10 n’est pas réussie : examen à refaire.'
  }
  if (quoi === 'ouverture') {
    if (etat.regles.ouverture && !etat.attestation.complet) return `Attestation de fin de formation pas encore délivrée${etat.attestation.manque.length ? ` : ${etat.attestation.manque.join(', ')}` : ''}.`
    if (etat.regles.equipe && (etat.equipe.n === 0 || etat.equipe.valides < etat.equipe.n)) return etat.equipe.n === 0 ? 'Aucun collaborateur dans l’équipe (Guides → Par dossier).' : `Plans de formation de l’équipe : ${etat.equipe.valides}/${etat.equipe.n} validés.`
  }
  return null
}

