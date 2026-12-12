/**
 * Candidats franchisés → « Pack et examen » (il s'appelait « Guides », écran du rail ; client, 6 nov. 2026 :
 * « Guides, Manuel du réseau et Tablettes doivent sortir complètement pour aller dans le portail de formation » —
 * le Guide pré-ouverture et les Formations et compétences s'éditent ET se lisent dans le portail de formation
 * (module Formation du Cockpit, futur `formations/`) ; le CRM garde ce qui est propre au dossier). Deux onglets :
 *  · Par dossier — qui fait quoi après la signature du DIP puis du contrat, documents PDF, liens, état ;
 *    le pack de signature (contrat signé, guides en PDF, countdown + PIN, application de formation, SMS),
 *    ses formateurs (lien, QR, envoi) et son équipe (plan validé) ;
 *  · Examen et renouvellements — les règles du parcours (journée test, ouverture, équipe), l'état de
 *    chaque dossier, les formations à renouveler.
 * Serveur : api/lib/guides.php et api/lib/formation.php.
 */
import { useEffect, useMemo, useState } from 'react'
import { createPortal } from 'react-dom'
import {
  ajouterEquipier, ecrireReglesGuides, envoyerLienFormation, lireGuides,
  majEquipier, noterRecyclage, packGuides, retirerEquipier, sendSms, urlAttestationFormation, urlPdf,
  type FmtProfil, type GdDossier, type GdQui, type GdVue,
  essaiExamen, ouvrirExamen,
} from './api'
import type { DemandeGeneration } from './AssistantContrat'
import type { Stage } from './data'
import { Interrupteur, Qr } from './VueAppMobile'

export type OngletGuides = 'dossiers' | 'examen'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const AMBRE = '#A0610A'
const BLEU = '#2457A6'
const MUT = '#7A736A'
const SEC = '#5C5852'
const LIGNE = 'rgba(34,34,34,.1)'
const GRIS = '#EDE7DE'

const btn: React.CSSProperties = { border: '0.5px solid transparent', background: GRIS, color: '#1C1A17', borderRadius: 8, padding: '4px 10px', fontSize: 12.5, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }
const btnP: React.CSSProperties = { ...btn, background: ACCENT, color: '#fff' }
const champ: React.CSSProperties = { border: `0.5px solid ${LIGNE}`, borderRadius: 8, padding: '5px 8px', fontSize: 13, fontFamily: 'inherit', background: '#fff', minWidth: 0, width: '100%' }
const badge = (bg: string, fg: string, w?: number): React.CSSProperties => ({ display: 'inline-flex', alignItems: 'center', justifyContent: 'center', height: 20, padding: '0 6px', borderRadius: 6, fontSize: 11.5, fontWeight: 400, background: bg, color: fg, whiteSpace: 'nowrap', flex: '0 0 auto', ...(w ? { width: w } : {}) })
const B_OK = badge('#E7F1E8', VERT), B_AMB = badge('#FBF1E1', AMBRE), B_RUB = badge('#F6E8EA', ACCENT), B_GR = badge(GRIS, SEC), B_BL = badge('#E8EEF8', BLEU)
const QUI_STYLE: Record<GdQui, React.CSSProperties> = { franchise: B_GR, atelier: B_RUB, ensemble: badge('#F3EAF6', '#6B2A86'), formateurs: B_BL }

const jj = (d: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d || ''); return m ? `${m[3]}/${m[2]}` : '' }
const jja = (d: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d || ''); return m ? `${m[3]}/${m[2]}/${m[1]}` : '' }
const plusJours = (d: string, n: number) => { const x = new Date(d.slice(0, 10) + 'T12:00:00'); x.setDate(x.getDate() + n); return x.toISOString().slice(0, 10) }
const joursAvant = (d: string) => Math.round((new Date(d.slice(0, 10) + 'T12:00:00').getTime() - new Date(new Date().toISOString().slice(0, 10) + 'T12:00:00').getTime()) / 86400000)
const PROFILS: { k: FmtProfil; fr: string }[] = [{ k: 'gerant', fr: 'Gérant' }, { k: 'vendeur', fr: 'Vendeur' }, { k: 'etudiant', fr: 'Étudiant' }, { k: 'multi', fr: 'Plusieurs boutiques' }]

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
  const [erreur, setErreur] = useState('')
  const lire = async () => {
    const a = await lireGuides()
    if (a.d) { setV(a.d); setErreur('') } else setErreur(a.erreur)
  }
  useEffect(() => { lire() }, [])

  if (!v) {
    return <p style={{ color: erreur ? ACCENT : MUT, fontSize: 14, padding: '8px 0' }}>{erreur ? <>Le suivi des dossiers n’a pas pu être lu ({erreur}). <button style={btn} onClick={lire}>Réessayer</button></> : 'Lecture…'}</p>
  }
  const ONGLETS: [OngletGuides, string][] = [['dossiers', `Par dossier · ${v.dossiers.length}`], ['examen', 'Examen et renouvellements']]
  const ici: OngletGuides = onglet === 'examen' ? 'examen' : 'dossiers'
  return (
    <div style={{ padding: '0 0 40px' }}>
      <div style={{ display: 'flex', gap: 6, marginBottom: 14, flexWrap: 'wrap', alignItems: 'center' }}>
        {ONGLETS.map(([k, l]) => (
          <button key={k} onClick={() => onOnglet(k)} style={{ ...btn, padding: '6px 12px', fontSize: 13, background: ici === k ? ACCENT : GRIS, color: ici === k ? '#fff' : '#1C1A17' }}>{l}</button>
        ))}
        <button style={{ ...btn, marginLeft: 'auto' }} onClick={lire} title="Relire">↻</button>
      </div>
      {ici === 'dossiers' && <ParDossier v={v} stages={stages} onFlash={onFlash} onMaj={lire} onOuvrirFiche={onOuvrirFiche} onGenerer={onGenerer} onCountdown={onCountdown} onAppMobile={onAppMobile} />}
      {ici === 'examen' && <Examen v={v} onFlash={onFlash} onMaj={lire} onOuvrirFiche={onOuvrirFiche} stages={stages} />}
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
      <div style={{ padding: '8px 10px', background: '#FBF9F5', color: ACCENT, fontWeight: 400, fontSize: 13.5, borderBottom: `0.5px solid ${LIGNE}` }}>{titre}</div>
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
              <span style={{ display: 'block', fontSize: 13.5, fontWeight: x.nom === d.nom ? 400 : 400, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{x.nom}</span>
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
          <button style={{ border: 0, background: 'none', padding: 0, fontSize: 16, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }} onClick={() => onOuvrirFiche(d.nom)} title="Ouvrir la fiche">{d.nom}</button>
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
        <b style={{ fontWeight: 400, flex: 1 }}>Pack de signature du contrat</b>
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
          <b style={{ fontWeight: 400 }}>{apercu.objet}</b>{'\n\n'}{apercu.corps}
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
            <div style={{ fontWeight: 400, marginBottom: 10 }}>{qr.nom}</div>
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

/**
 * D'où viennent les guides (lot 4b de la fusion « Manuel du réseau ») : le Cockpit › Formation est leur éditeur ;
 * le CRM les lit. Un bandeau ambre quand ce n'est pas la lecture fraîche du Cockpit : copie gardée (Cockpit muet) ou
 * contenu local du CRM (le Cockpit ne les a jamais rendus) — avec « ↻ Relire le Cockpit ».
 */
function Examen({ v, onFlash, onMaj, onOuvrirFiche, stages }: { v: GdVue; onFlash: (ok: boolean, m: string) => void; onMaj: () => void; onOuvrirFiche: (n: string) => void; stages: Stage[] }) {
  const regle = async (k: keyof typeof v.regles) => {
    const r = await ecrireReglesGuides({ [k]: v.regles[k] === false })
    if (r.d?.ok) onMaj(); else onFlash(false, `Impossible : ${r.erreur}`)
  }
  const nomEtape = (i: number | null) => (i != null && stages[i] ? `Étape ${i + 1} « ${stages[i].name} »` : null)
  const exam = nomEtape(v.etapes.examen), ouv = nomEtape(v.etapes.ouverture), form = nomEtape(v.etapes.formation ?? null)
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
          <b style={{ fontWeight: 400 }}>Règles du parcours</b>
          {[
            { k: 'examen' as const, txt: <><b style={{ fontWeight: 400 }}>{exam ?? 'Étape « Journée test & examen »'}</b> : la valider exige le bloc 10 « Mise en route · examen » validé et signé, ses compétences bloquantes réussies</>, manque: !exam },
            { k: 'theorique' as const, txt: <><b style={{ fontWeight: 400 }}>{exam ?? 'Étape « Journée test & examen »'}</b> : la valider exige aussi l’examen théorique réussi (questions du portail de formation, passé dans l’application du candidat)</>, manque: !exam },
            { k: 'formation' as const, txt: <><b style={{ fontWeight: 400 }}>{form ?? 'Étape « Formation »'}</b> : la valider exige chaque bloc de formation d’avant l’ouverture validé et signé par son formateur, ses compétences bloquantes réussies</>, manque: !form },
            { k: 'ouverture' as const, txt: <><b style={{ fontWeight: 400 }}>{ouv ?? 'Étape « Ouverture »'}</b> : grisée tant que l’attestation de fin de formation n’est pas délivrée (toutes les compétences bloquantes réussies)</>, manque: !ouv },
            { k: 'equipe' as const, txt: <><b style={{ fontWeight: 400 }}>Équipe formée</b> : l’ouverture attend aussi que chaque collaborateur ait validé son plan de formation</>, manque: !ouv },
          ].map((x) => (
            <div key={x.k} style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '8px 0', borderTop: `0.5px solid ${LIGNE}`, fontSize: 13 }}>
              <Interrupteur on={v.regles[x.k] !== false} onClick={() => regle(x.k)} titre={v.regles[x.k] !== false ? 'Règle active' : 'Règle éteinte'} />
              <span style={{ flex: 1 }}>{x.txt}{x.manque && <span style={{ color: AMBRE }}> · ⚠ aucune étape de ce nom dans le parcours</span>}</span>
            </div>
          ))}
        </div>
        <div style={{ fontSize: 11, letterSpacing: '.06em', color: MUT, margin: '0 4px 6px' }}>CANDIDATS FRANCHISÉS EN FORMATION · {signes.length}</div>
        <div style={{ border: `0.5px solid ${LIGNE}`, borderRadius: 10, overflowX: 'auto' }}>
          <div style={{ minWidth: 1020 }}>
            <div style={{ display: 'flex', gap: 10, padding: '6px 10px', fontSize: 12, color: MUT, borderBottom: `0.5px solid ${LIGNE}` }}>
              <span style={{ flex: 1 }}>Candidat · lieu</span><span style={{ width: 96 }}>Blocs</span><span style={{ width: 150 }}>Examen (journée test)</span><span style={{ width: 190 }}>Examen théorique</span><span style={{ width: 120 }}>Attestation</span><span style={{ width: 90 }}>Équipe</span><span style={{ width: 100 }}>Ouverture</span>
            </div>
            {signes.map((d) => {
              const eqV = d.equipe.filter((x) => x.valideLe).length
              return (
                <div key={d.nom} style={{ display: 'flex', gap: 10, alignItems: 'center', padding: '8px 10px', borderBottom: `0.5px solid ${LIGNE}`, fontSize: 13 }}>
                  <span style={{ flex: 1, minWidth: 0 }}><button onClick={() => onOuvrirFiche(d.nom)} style={{ border: 0, background: 'none', padding: 0, cursor: 'pointer', fontFamily: 'inherit', fontSize: 13.5 }}>{d.nom}</button>
                    <span style={{ display: 'block', fontSize: 11.5, color: MUT }}>{d.zone}</span></span>
                  <span style={{ width: 96 }}><span style={{ ...(d.formation.complet ? B_OK : d.formation.valides ? B_AMB : B_GR), width: 88 }} title={d.formation.manque.join(' · ')}>{d.formation.valides}/{d.formateurs.length} blocs</span></span>
                  <span style={{ width: 150 }}><span style={{ ...(d.examen.valideLe ? (d.examen.reussi ? B_OK : B_RUB) : B_GR), width: 140 }}>{d.examen.valideLe ? (d.examen.reussi ? `✓ réussi le ${jj(d.examen.valideLe)}` : `✗ à refaire · bloc 10`) : 'à planifier'}</span></span>
                  <span style={{ width: 190 }}><Theorique d={d} onMaj={onMaj} onFlash={onFlash} /></span>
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
              <b style={{ fontWeight: 400, flex: 1, fontSize: 13 }}>{x.titre}</b>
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

/** L'examen théorique d'un dossier (questions du portail de formation, passé dans l'application) : état et geste du consultant. */
function Theorique({ d, onMaj, onFlash }: { d: GdDossier; onMaj: () => void; onFlash: (ok: boolean, m: string) => void }) {
  const th = d.theorique
  if (!th) return <span style={{ ...B_GR, width: 120 }}>—</span>
  const agir = async (f: () => Promise<{ d: { ok: boolean } | null; erreur: string }>, ok: string) => {
    const r = await f()
    onFlash(!!r.d?.ok, r.d?.ok ? ok : `Impossible : ${r.erreur}`)
    if (r.d?.ok) onMaj()
  }
  if (!th.banque) return <span style={{ ...B_GR, width: 120 }} title="Le portail de formation ne rend pas les questions pour le moment.">questions illisibles</span>
  if (th.reussi) return <span style={{ ...B_OK, width: 120 }}>✓ réussi le {jj(th.reussiLe)}</span>
  const btnT: React.CSSProperties = { ...btn, padding: '2px 8px', fontSize: 12 }
  if (!th.ouvert) return <button style={btnT} title="L’examen final s’ouvre dans l’application du candidat (onglet Compétences › Examen théorique). L’entraînement, lui, est libre."
    onClick={() => void agir(() => ouvrirExamen(d.nom), `Examen théorique ouvert pour ${d.nom}.`)}>Ouvrir l’examen</button>
  const epuise = th.essaisFaits >= th.essais
  const tip = th.aRefaire.length ? `À refaire : ${th.aRefaire.join(', ')}` : ''
  return <span style={{ display: 'inline-flex', gap: 6, alignItems: 'center' }}>
    <span style={{ ...(epuise ? B_RUB : B_AMB), width: 112 }} title={tip}>{th.essaisFaits ? `essai ${th.essaisFaits}/${th.essais} · ${th.aRefaire.length} à refaire` : 'ouvert · à passer'}</span>
    {epuise && <button style={btnT} title="Après l’entretien avec le formateur : un essai de plus, sur les thèmes à refaire." onClick={() => void agir(() => essaiExamen(d.nom), 'Un essai de plus est ouvert.')}>＋ 1 essai</button>}
  </span>
}

/** La règle des étapes du parcours (fiche) : la raison qui grise « Valider l'étape », sinon null. */
export function raisonGuides(etat: { regles: { examen: boolean; theorique?: boolean; formation?: boolean; ouverture: boolean; equipe: boolean }; examen: { valideLe: string; reussi: boolean }; theorique?: { ouvert: boolean; reussi: boolean; aRefaire: string[]; banque: boolean }; formation?: { requis: number; valides: number; manque: number[] }; attestation: { complet: boolean; manque: string[] }; equipe: { n: number; valides: number } } | null,
  quoi: 'examen' | 'formation' | 'ouverture'): string | null {
  if (!etat) return null
  // Formation (client, 12 déc. 2026) : chaque bloc d'avant l'ouverture validé et signé par son formateur.
  if (quoi === 'formation' && etat.regles.formation !== false && etat.formation && etat.formation.requis > 0 && etat.formation.valides < etat.formation.requis) {
    const m = etat.formation.manque
    return `Blocs de formation d’avant l’ouverture : ${etat.formation.valides}/${etat.formation.requis} validés${m.length ? ` (${m.length > 1 ? 'blocs' : 'bloc'} ${m.join(', ')} à valider et signer par le formateur)` : ''}.`
  }
  if (quoi === 'examen' && etat.regles.examen) {
    if (!etat.examen.valideLe) return 'Le bloc 10 (mise en route · examen) n’est pas encore validé et signé par le formateur.'
    if (!etat.examen.reussi) return 'Une compétence bloquante du bloc 10 n’est pas réussie : examen à refaire.'
  }
  if (quoi === 'examen' && etat.regles.theorique !== false && etat.theorique && etat.theorique.banque && !etat.theorique.reussi) {
    return etat.theorique.ouvert ? `Examen théorique pas encore réussi${etat.theorique.aRefaire.length ? ` (${etat.theorique.aRefaire.length} thème(s) à refaire)` : ''}.`
      : 'Examen théorique pas encore ouvert (Candidats franchisés › Pack et examen › « Ouvrir l’examen théorique »).'
  }
  if (quoi === 'ouverture') {
    if (etat.regles.ouverture && !etat.attestation.complet) return `Attestation de fin de formation pas encore délivrée${etat.attestation.manque.length ? ` : ${etat.attestation.manque.join(', ')}` : ''}.`
    if (etat.regles.equipe && (etat.equipe.n === 0 || etat.equipe.valides < etat.equipe.n)) return etat.equipe.n === 0 ? 'Aucun collaborateur dans l’équipe (Guides → Par dossier).' : `Plans de formation de l’équipe : ${etat.equipe.valides}/${etat.equipe.n} validés.`
  }
  return null
}

