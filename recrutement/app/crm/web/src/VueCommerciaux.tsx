import { useEffect, useMemo, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import FrDateInput from './FrDateInput'
import FrDateTimeInput from './FrDateTimeInput'
import { coutSms } from './EcrireGroupe'
import ApercuQuestionnaire from './ApercuQuestionnaire'
import { apercuEtroit } from './docmerge'
import type { Lang } from './langue'
import { e164, smsMobile } from './PremierMailGroupe'
import {
  rcLire, rcDetail, rcQuestLu, rcModifier, rcEffacer, rcNote, rcAppelConsigne, rcEntrevue, rcEntrevueMaj, rcEntrevueRetirer, rcModeles, rcMail, rcMailApercu, rcModelesTous, rcModeleEcrire, rcModeleSupprimer, rcMailGroupe, rcSms, rcSmsGroupe,
  rcPosteEcrire, rcPosteSupprimer, rcCandidatAjouter, rcMissionUrl,
  type RcListe, type RcCandidat, type RcDetail, type RcPoste, type RcMission, type RcEtape, type RcEntrevue, type RcModele, type RcModeleCompose, type RcGroupeTexte, type RcQuest,
} from './api'

/* Recrutement → Commerciaux (client, 18 nov. 2026 ; maquette docs/maquettes/consultants-commerciaux validée,
 * « ok code la maquette » — le suivi de son travail se fait dans le Cockpit, pas ici).
 * Les postes (un par secteur, reliés à un formulaire Meta dans Leads → Formulaires à valider), les candidatures
 * rangées par étape, la fiche à droite : e-mail (modèles FR / NL), appel, entrevues et leur compte rendu,
 * feuille de mission (type de contrat, rémunération) en PDF FR | NL, signature. Serveur : lib/commerciaux.php. */

const ENCRE = '#1C1A17', SEC = '#5C5852', MUT = '#7A736A', FAINT = '#B8B2A8', FILET = '#E6E0D8', PAN = '#FBF9F5', PUCE = '#EDE7DE'
const BX = '#8D1D2C', VERT = '#3f7a52', ROUGE = '#b3261e', OR = '#7A5207', ORP = '#F6E7CE'
const ORDRE: RcEtape[] = ['recu', 'mail', 'tel', 'entrevue', 'contrat', 'engage']
const ETAPE_COUL: Record<RcEtape, [string, string]> = {
  recu: [ORP, OR], mail: [PUCE, SEC], tel: [PUCE, SEC], entrevue: ['#F6EDEE', BX], contrat: ['#F6EDEE', BX], engage: ['#E3EFE6', VERT], ecarte: [PUCE, FAINT],
}
const LANGUES: [string, string][] = [['fr', 'FR'], ['nl', 'NL'], ['en', 'EN']]
const MOTIFS = ['Profil ne correspond pas', 'Pas de néerlandais', 'Pas disponible', 'Rémunération', 'Ne répond plus', 'A retiré sa candidature']

const btn: React.CSSProperties = { border: `1px solid ${FILET}`, background: '#fff', color: SEC, borderRadius: 8, padding: '6px 11px', fontSize: 12.5, fontFamily: 'inherit', cursor: 'pointer', whiteSpace: 'nowrap' }
const btnP: React.CSSProperties = { ...btn, background: BX, borderColor: BX, color: '#fff' }
const champ: React.CSSProperties = { border: `1px solid ${FILET}`, borderRadius: 8, padding: '7px 9px', fontSize: 13, fontFamily: 'inherit', color: ENCRE, background: '#fff', width: '100%', boxSizing: 'border-box' }
const lbl: React.CSSProperties = { display: 'block', fontSize: 11.5, color: MUT, margin: '10px 0 4px' }
const carte: React.CSSProperties = { border: `1px solid ${FILET}`, borderRadius: 12, background: '#fff', padding: '12px 14px' }
const h3: React.CSSProperties = { fontSize: 13, fontWeight: 400, color: ENCRE, margin: '0 0 8px', display: 'flex', alignItems: 'center', gap: 8 }
const badge = (w: number, bg: string, fg: string): React.CSSProperties => ({ flex: '0 0 auto', width: w, textAlign: 'center', fontSize: 11, borderRadius: 6, padding: '3px 0', background: bg, color: fg, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' })

const dateCourte = (s: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s); return m ? `${m[3]}/${m[2]}` : '' }
const dateLongue = (s: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(s); return m ? `${m[3]}/${m[2]}/${m[1]}${m[4] ? ` ${m[4]}:${m[5]}` : ''}` : '' }
/** L'état du questionnaire d'une candidature, en badge de colonne fixe (null = rien à montrer). */
function questBadge(q: RcQuest): { t: string; bg: string; fg: string; titre: string } | null {
  if (q.nouveau) return { t: '📝 Nouveau', bg: VERT, fg: '#fff', titre: `Questionnaire rempli le ${dateLongue(q.rempliLe)}, pas encore lu` }
  if (q.rempliLe) return { t: '✓ Rempli', bg: '#E3EFE6', fg: VERT, titre: `Questionnaire rempli le ${dateLongue(q.rempliLe)}` }
  if (q.ouvertLe) return { t: 'Ouvert', bg: ORP, fg: OR, titre: `Lien ouvert le ${dateLongue(q.ouvertLe)}, pas encore rempli` }
  if (q.envoyeLe) return { t: 'Envoyé', bg: PUCE, fg: SEC, titre: `Questionnaire envoyé le ${dateLongue(q.envoyeLe)}` }
  return null
}
/** Les « trous » d'un texte : [à compléter] et {variable} — le lien du questionnaire, lui, est posé à l'envoi. */
const trousDe = (t: string) => [...new Set((t.match(/\[[^\]\n]{3,40}\]|\{[a-z_]+\}/g) ?? []).filter((x) => x !== '{questionnaire}' && x !== '[lien du questionnaire]'))]

const eur = (v: number | null) => v == null ? '…' : `${v.toLocaleString('fr-BE')} €`

/** Les fenêtres ouvertes, la plus récente en dernier : Échap ne ferme que celle du dessus. */
const PILE: object[] = []

/** Les fenêtres de l'écran : au-dessus de tout, Échap ferme celle du dessus. */
function Fenetre(p: { titre: string; onClose: () => void; children: React.ReactNode; large?: boolean; pied?: React.ReactNode }) {
  const fermer = useRef(p.onClose)
  fermer.current = p.onClose
  useEffect(() => {
    const moi = {}
    PILE.push(moi)
    const k = (e: KeyboardEvent) => {
      if (e.key !== 'Escape' || PILE[PILE.length - 1] !== moi) return
      e.stopPropagation(); fermer.current()
    }
    window.addEventListener('keydown', k, true)
    return () => { window.removeEventListener('keydown', k, true); PILE.splice(PILE.indexOf(moi), 1) }
  }, [])
  return createPortal(
    <div className="crm-plein-fond" onMouseDown={(e) => { if (e.target === e.currentTarget) p.onClose() }}
      style={{ position: 'fixed', inset: 0, background: 'rgba(28,26,23,.35)', zIndex: 250, display: 'flex', alignItems: 'flex-start', justifyContent: 'center', padding: '5vh 16px', overflowY: 'auto' }}>
      <div style={{ background: '#fff', borderRadius: 12, width: p.large ? 1100 : 560, maxWidth: '100%', boxShadow: '0 20px 60px rgba(0,0,0,.18)' }}>
        <div style={{ display: 'flex', alignItems: 'center', padding: '14px 18px', borderBottom: `1px solid ${FILET}` }}>
          <span style={{ fontSize: 16, color: ENCRE }}>{p.titre}</span><span style={{ flex: 1 }} />
          <button type="button" aria-label="Fermer" onClick={p.onClose} style={{ ...btn, border: 'none', fontSize: 16, padding: '2px 6px' }}>✕</button>
        </div>
        <div style={{ padding: '6px 18px 16px' }}>{p.children}</div>
        {p.pied && <div style={{ display: 'flex', gap: 8, justifyContent: 'flex-end', flexWrap: 'wrap', padding: '12px 18px', borderTop: `1px solid ${FILET}` }}>{p.pied}</div>}
      </div>
    </div>, document.body)
}

/* ---------------- Feuille de mission : le formulaire (poste = « type », candidature = la sienne) ---------------- */

function MissionForm(p: { m: RcMission; set: (m: RcMission) => void; contrats: Record<string, string> }) {
  const { m, set } = p
  const r = m.remu
  const setR = (x: Partial<RcMission['remu']>) => set({ ...m, remu: { ...r, ...x } })
  const num = (v: string) => v.trim() === '' ? null : Math.max(0, Number(v.replace(',', '.')) || 0)
  const langues = m.langues.split(',').filter(Boolean)
  return (
    <div>
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: '0 12px' }}>
        <label><span style={lbl}>Type de contrat</span>
          <select style={champ} value={m.contrat} onChange={(e) => set({ ...m, contrat: e.target.value, remu: { ...r, fixeUnite: ['flexi', 'etudiant'].includes(e.target.value) ? 'heure' : r.fixeUnite } })}>
            {Object.entries(p.contrats).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
          </select></label>
        <label><span style={lbl}>Secteur</span><input style={champ} value={m.secteur} onChange={(e) => set({ ...m, secteur: e.target.value })} placeholder="Brabant wallon · Bruxelles" /></label>
        <div><span style={lbl}>Langues</span>
          <div style={{ display: 'flex', gap: 6 }}>{LANGUES.map(([k, l]) => {
            const on = langues.includes(k)
            return <button key={k} type="button" onClick={() => set({ ...m, langues: (on ? langues.filter((x) => x !== k) : [...langues, k]).join(',') })}
              style={{ ...btn, width: 48, ...(on ? { background: BX, borderColor: BX, color: '#fff' } : {}) }}>{l}</button>
          })}</div></div>
        <label><span style={lbl}>Début</span><FrDateInput value={m.debut} onChange={(v) => set({ ...m, debut: v })} style={champ} /></label>
        <label><span style={lbl} title="0 = durée indéterminée">Durée (mois)</span><input style={champ} type="number" min={0} value={m.dureeMois} onChange={(e) => set({ ...m, dureeMois: Math.max(0, Number(e.target.value) || 0) })} /></label>
        <label><span style={lbl}>Temps de travail</span><input style={champ} value={m.heures} onChange={(e) => set({ ...m, heures: e.target.value })} placeholder="20 h / semaine" /></label>
      </div>

      <span style={lbl}>Missions</span>
      {m.missions.map((x, i) => (
        <div key={i} style={{ display: 'flex', gap: 6, marginBottom: 6 }}>
          <input style={champ} value={x} onChange={(e) => set({ ...m, missions: m.missions.map((y, j) => j === i ? e.target.value : y) })} />
          <button type="button" style={btn} aria-label="Retirer cette mission" onClick={() => set({ ...m, missions: m.missions.filter((_, j) => j !== i) })}>✕</button>
        </div>
      ))}
      <button type="button" style={btn} onClick={() => set({ ...m, missions: [...m.missions, ''] })}>＋ Une mission</button>

      <span style={lbl}>Rémunération</span>
      <div style={{ display: 'flex', gap: 0, marginBottom: 10 }}>
        {(['fixe', 'commission', 'mixte'] as const).map((k, i) => (
          <button key={k} type="button" onClick={() => setR({ mode: k })} style={{ ...btn, borderRadius: i === 0 ? '8px 0 0 8px' : i === 2 ? '0 8px 8px 0' : 0, marginLeft: i ? -1 : 0,
            ...(r.mode === k ? { background: BX, borderColor: BX, color: '#fff' } : {}) }}>{{ fixe: 'Fixe', commission: 'Commission', mixte: 'Mixte (fixe + commission)' }[k]}</button>
        ))}
      </div>
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: '0 12px' }}>
        {r.mode !== 'commission' && <>
          <label><span style={lbl}>Fixe (€)</span><input style={champ} inputMode="decimal" value={r.fixe ?? ''} onChange={(e) => setR({ fixe: num(e.target.value) })} /></label>
          <label><span style={lbl}>Par</span><select style={champ} value={r.fixeUnite} onChange={(e) => setR({ fixeUnite: e.target.value as RcMission['remu']['fixeUnite'] })}>
            <option value="mois">mois</option><option value="heure">heure</option><option value="jour">jour presté</option></select></label>
        </>}
        {r.mode !== 'fixe' && <>
          <label><span style={lbl}>Commission (%)</span><input style={champ} inputMode="decimal" value={r.pct ?? ''} onChange={(e) => setR({ pct: num(e.target.value) })} /></label>
          <label><span style={lbl}>Sur le CA HT</span><select style={champ} value={r.base} onChange={(e) => setR({ base: e.target.value as 'apporte' | 'secteur' })}>
            <option value="apporte">des clients qu’il a apportés</option><option value="secteur">des clients pro de son secteur</option></select></label>
          <label><span style={lbl} title="Compté depuis la première commande de chaque client ; 0 = toute la durée de la mission">Pendant (mois)</span>
            <input style={champ} type="number" min={0} value={r.pendantMois} onChange={(e) => setR({ pendantMois: Math.max(0, Number(e.target.value) || 0) })} /></label>
        </>}
        <label><span style={lbl}>Prime par nouveau client (€)</span><input style={champ} inputMode="decimal" value={r.primeClient ?? ''} onChange={(e) => setR({ primeClient: num(e.target.value) })} /></label>
        <label><span style={lbl}>Plafond variable / mois (€)</span><input style={champ} inputMode="decimal" value={r.plafond ?? ''} onChange={(e) => setR({ plafond: num(e.target.value) })} /></label>
        <label><span style={lbl}>Frais</span><input style={champ} value={r.frais} onChange={(e) => setR({ frais: e.target.value })} placeholder="0,43 € / km, téléphone fourni…" /></label>
      </div>
      <label><span style={lbl}>Objectifs (indicatifs)</span><textarea style={{ ...champ, minHeight: 60 }} value={m.objectifs} onChange={(e) => set({ ...m, objectifs: e.target.value })} /></label>
      <label><span style={lbl}>Conditions particulières</span><textarea style={{ ...champ, minHeight: 60 }} value={m.conditions} onChange={(e) => set({ ...m, conditions: e.target.value })} /></label>
    </div>
  )
}

/** La rémunération en une ligne (fiche, liste des postes). */
export function remuResume(m: RcMission): string {
  const r = m.remu
  const u = { mois: '/ mois', heure: '/ h', jour: '/ jour' }[r.fixeUnite]
  const fixe = `${eur(r.fixe)} ${u}`
  const com = `${r.pct ?? '…'} % du CA ${r.base === 'secteur' ? 'du secteur' : 'apporté'}${r.pendantMois ? ` pendant ${r.pendantMois} mois` : ''}`
  return [r.mode === 'commission' ? com : r.mode === 'fixe' ? fixe : `${fixe} + ${com}`, r.primeClient ? `+ ${eur(r.primeClient)} / nouveau client` : ''].filter(Boolean).join(' ')
}

/* ---------------- L'écran ---------------- */

export default function VueCommerciaux(p: { onFlash: (ok: boolean, t: string) => void; onCompte?: (n: number) => void; sel: number | null; onSel: (id: number | null) => void; onLeads: () => void }) {
  const [liste, setListe] = useState<RcListe | null | 'erreur'>(null)
  const [filtre, setFiltre] = useState<number | 'tous'>('tous')
  const [det, setDet] = useState<RcDetail | null>(null)
  const [ecartesOuverts, setEcartesOuverts] = useState(false)
  const [posteEd, setPosteEd] = useState<Partial<RcPoste> | null>(null)
  const [nouveau, setNouveau] = useState<{ nom: string; email: string; telephone: string; lang: string; posteId: number | null; source: string } | null>(null)
  const [mail, setMail] = useState<{ modeles: RcModeleCompose[]; id: number | 'libre'; objet: string; texte: string; mission: boolean; repli: boolean; sauver: string | null; smsApres: boolean; smsTexte: string } | null>(null)
  const [gerer, setGerer] = useState<'mail' | 'sms' | null>(null)
  const [groupe, setGroupe] = useState<RcCandidat[] | null>(null)
  const [sms, setSms] = useState<{ modeles: RcModeleCompose[]; id: number | 'libre'; texte: string; repli: boolean; sauver: string | null } | null>(null)
  const [appel, setAppel] = useState<{ issue: string; note: string } | null>(null)
  const [entrevue, setEntrevue] = useState<{ quand: string; lieu: string; avec: string } | null>(null)
  const [mission, setMission] = useState<{ m: RcMission; lang: string; vu: number } | null>(null)
  const [ecarter, setEcarter] = useState<{ motif: string } | null>(null)
  const [note, setNote] = useState('')
  const [coord, setCoord] = useState<{ nom: string; email: string; telephone: string } | null>(null)
  const [occupe, setOccupe] = useState(false)

  const charger = async () => {
    const r = await rcLire()
    if (r.d) { setListe(r.d); p.onCompte?.(r.d.candidats.filter((c) => c.etape === 'recu' || c.quest.nouveau).length) } else setListe('erreur')
  }
  useEffect(() => { void charger() }, [])
  useEffect(() => {
    setCoord(null); setNote('')
    if (p.sel == null) { setDet(null); return }
    void rcDetail(p.sel).then(async (r) => {
      if (!r.d) { setDet(null); p.onFlash(false, r.erreur); return }
      setDet(r.d)
      // Un questionnaire rempli est « lu » dès que la candidature s'ouvre (la pastille du rail le décompte).
      if (r.d.candidat.quest.nouveau) { const l = await rcQuestLu(r.d.candidat.id); if (l.d) { setDet({ ...l.d, candidat: { ...l.d.candidat, quest: { ...l.d.candidat.quest, nouveau: true } } }); void charger() } }
    })
  }, [p.sel])

  /** Une action sur la candidature ouverte : la fiche se met à jour, la liste aussi. */
  const agir = async (f: () => Promise<{ d: RcDetail | null; erreur: string }>, ok?: string) => {
    setOccupe(true)
    const r = await f()
    setOccupe(false)
    if (!r.d) { p.onFlash(false, r.erreur); return false }
    setDet(r.d)
    if (ok) p.onFlash(true, ok)
    void charger()
    return true
  }

  const postes = liste && liste !== 'erreur' ? liste.postes : []
  const posteDe = (id: number | null) => postes.find((x) => x.id === id) ?? null
  const cands = useMemo(() => !liste || liste === 'erreur' ? [] : liste.candidats.filter((c) => filtre === 'tous' || c.posteId === filtre), [liste, filtre])

  if (liste === null) return <div style={{ padding: 20, color: MUT }}>Lecture des candidatures…</div>
  if (liste === 'erreur') return <div style={{ padding: 20, color: ROUGE }}>Les candidatures n’ont pas pu être lues. <button type="button" style={btn} onClick={() => { setListe(null); void charger() }}>Réessayer</button></div>

  const c = det?.candidat ?? null
  const poste = c ? posteDe(c.posteId) : null
  const missionDe = (x: RcCandidat): RcMission => x.mission ?? posteDe(x.posteId)?.missionType ?? postes[0]?.missionType ?? {
    contrat: 'independant', secteur: '', langues: 'fr,nl', debut: '', dureeMois: 6, heures: '', missions: [],
    remu: { mode: 'mixte', fixe: null, fixeUnite: 'mois', pct: null, base: 'apporte', pendantMois: 12, primeClient: null, frais: '', plafond: null }, objectifs: '', conditions: '' }

  const ouvrirMail = async (k = 'merci', avecMission = false) => {
    if (!c) return
    if (!c.email) { p.onFlash(false, 'Pas d’adresse e-mail sur cette candidature : ajoutez-la dans les coordonnées.'); return }
    const r = await rcModeles(c.id)
    if (!r.d) { p.onFlash(false, r.erreur); return }
    const mods = r.d.modeles.filter((x) => x.canal !== 'sms')
    // « quest » = le premier modèle qui envoie le questionnaire.
    const m = (k === 'quest' ? mods.find((x) => x.texte.includes('{questionnaire}')) : mods.find((x) => x.k === k)) ?? mods[0]
    // Le SMS « regardez dans vos spams » suit l'e-mail, coché d'office quand il peut partir (mobile, SMS connecté).
    const sm = { smsApres: !raisonSms(c), smsTexte: r.d.smsApres ?? '' }
    setMail(m ? { modeles: mods, id: m.id, objet: m.objet, texte: m.texte, mission: avecMission || (m.mission && !!c.mission), repli: m.repli, sauver: null, ...sm }
      : { modeles: [], id: 'libre', objet: '', texte: '', mission: avecMission, repli: false, sauver: null, ...sm })
  }

  /** Pourquoi un SMS ne peut pas partir à cette candidature ('' = il peut). */
  const raisonSms = (x: RcCandidat) => {
    if (!liste.smsPret) return 'SMS non connecté (Paramètres → Connexions → SMS)'
    const n = e164(x.telephone)
    if (!n) return 'Pas de numéro de téléphone'
    if (!smsMobile(n)) return 'Numéro fixe : un SMS n’y arrivera pas'
    return ''
  }
  const ouvrirSms = async (quest = false) => {
    if (!c) return
    const raison = raisonSms(c)
    if (raison) { p.onFlash(false, raison); return }
    const r = await rcModeles(c.id)
    if (!r.d) { p.onFlash(false, r.erreur); return }
    const mods = r.d.modeles.filter((x) => x.canal === 'sms')
    const m = (quest ? mods.find((x) => x.texte.includes('{questionnaire}')) : null) ?? mods[0]
    setSms(m ? { modeles: mods, id: m.id, texte: m.texte, repli: m.repli, sauver: null } : { modeles: [], id: 'libre', texte: '', repli: false, sauver: null })
  }

  const ligne = (x: RcCandidat) => {
    const [bg, fg] = ETAPE_COUL[x.etape]
    const po = posteDe(x.posteId)
    return (
      <button key={x.id} type="button" onClick={() => p.onSel(x.id)} className="crm-rc-ligne"
        style={{ display: 'flex', alignItems: 'center', gap: 10, width: '100%', textAlign: 'left', padding: '9px 12px', border: 'none', borderBottom: `1px solid ${FILET}`,
          background: p.sel === x.id ? '#F6EDEE' : '#fff', fontFamily: 'inherit', cursor: 'pointer', color: ENCRE }}>
        <span style={badge(86, bg, fg)}>{liste.etapes[x.etape]}</span>
        <span style={{ flex: '1 1 auto', minWidth: 0 }}>
          <span style={{ display: 'block', fontSize: 13, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{x.nom || x.email || 'Sans nom'}</span>
          <span style={{ display: 'block', fontSize: 11.5, color: MUT, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
            {po ? (po.secteur || po.titre) : 'Sans poste'}{x.entrevue ? ` · entrevue ${dateLongue(x.entrevue)}` : ''}</span>
        </span>
        {(() => { const q = questBadge(x.quest); return <span style={q ? badge(74, q.bg, q.fg) : { flex: '0 0 auto', width: 74 }} title={q?.titre}>{q?.t ?? ''}</span> })()}
        <span style={badge(34, PUCE, SEC)}>{x.lang.toUpperCase()}</span>
        <span style={{ flex: '0 0 auto', width: 44, textAlign: 'right', fontSize: 11.5, color: MUT }} title={`Arrivée le ${dateLongue(x.creeLe)}`}>{dateCourte(x.creeLe)}</span>
      </button>
    )
  }

  const groupes = ORDRE.map((e) => ({ e, l: cands.filter((x) => x.etape === e) })).filter((g) => g.l.length)
  const ecartes = cands.filter((x) => x.etape === 'ecarte')
  const compte = (pid: number, f: (x: RcCandidat) => boolean) => liste.candidats.filter((x) => x.posteId === pid && f(x)).length

  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap', marginBottom: 12 }}>
        <h1 style={{ fontSize: 22, fontWeight: 400, margin: 0, color: ENCRE }} title="Le recrutement des commerciaux : un poste par secteur, relié à son formulaire Meta. Leur suivi se fait dans le Cockpit.">Commerciaux</h1>
        <span style={{ flex: 1 }} />
        {(() => {
          const n = cands.filter((x) => x.etape !== 'ecarte' && (x.email || x.telephone)).length
          return <button type="button" style={btn} disabled={!n} title={filtre === 'tous' ? 'Toutes les candidatures en cours qui ont une adresse' : 'Les candidatures en cours de ce poste qui ont une adresse'}
            onClick={() => setGroupe(cands.filter((x) => x.etape !== 'ecarte'))}>✉ Écrire aux {n}</button>
        })()}
        <button type="button" style={btn} title="Les modèles d’e-mail et de SMS de l’équipe" onClick={() => setGerer('mail')}>Modèles</button>
        <button type="button" style={btn} onClick={() => setNouveau({ nom: '', email: '', telephone: '', lang: 'fr', posteId: filtre === 'tous' ? (postes.find((x) => x.statut === 'ouvert')?.id ?? null) : filtre, source: '' })}>＋ Candidat</button>
        <button type="button" style={btn} onClick={() => setPosteEd({ titre: 'Commercial B2B & bureaux', secteur: '', langues: 'fr,nl', annonce: '', statut: 'ouvert', missionType: undefined })}>＋ Poste</button>
      </div>

      {/* Les postes : un par secteur. Un clic filtre la liste. */}
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(260px, 1fr))', gap: 10, marginBottom: 14 }}>
        <button type="button" onClick={() => setFiltre('tous')} style={{ ...carte, textAlign: 'left', cursor: 'pointer', fontFamily: 'inherit', borderColor: filtre === 'tous' ? BX : FILET }}>
          <span style={{ display: 'block', fontSize: 14, color: ENCRE }}>Tous les postes</span>
          <span style={{ display: 'block', fontSize: 12, color: MUT, marginTop: 4 }}>{liste.candidats.length} candidature{liste.candidats.length > 1 ? 's' : ''}</span>
        </button>
        {postes.map((po) => (
          <div key={po.id} role="button" tabIndex={0} onClick={() => setFiltre(po.id)} onKeyDown={(e) => { if (e.key === 'Enter') setFiltre(po.id) }}
            style={{ ...carte, cursor: 'pointer', borderColor: filtre === po.id ? BX : FILET, opacity: po.statut === 'ferme' ? 0.6 : 1 }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: 6 }}>
              <span style={{ fontSize: 14, color: ENCRE, flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }} title={po.titre}>{po.titre}</span>
              <span style={badge(62, po.statut === 'ouvert' ? '#E3EFE6' : PUCE, po.statut === 'ouvert' ? VERT : SEC)}>{{ ouvert: 'Ouvert', pourvu: 'Pourvu', ferme: 'Fermé' }[po.statut]}</span>
              <button type="button" style={{ ...btn, padding: '2px 8px' }} aria-label={`Modifier le poste ${po.titre}`} onClick={(e) => { e.stopPropagation(); setPosteEd(po) }}>✎</button>
            </div>
            <div style={{ fontSize: 12, color: SEC, marginTop: 3 }}>{po.secteur || 'Secteur à préciser'} · {po.langues.toUpperCase().replace(',', ' · ')}</div>
            <div style={{ display: 'flex', gap: 10, fontSize: 11.5, color: MUT, marginTop: 6 }}>
              <span>{compte(po.id, () => true)} candidat{compte(po.id, () => true) > 1 ? 's' : ''}</span>
              <span style={{ color: compte(po.id, (x) => x.etape === 'recu') ? OR : MUT }}>{compte(po.id, (x) => x.etape === 'recu')} à traiter</span>
              <span style={{ color: compte(po.id, (x) => x.etape === 'engage') ? VERT : MUT }}>{compte(po.id, (x) => x.etape === 'engage')} engagé{compte(po.id, (x) => x.etape === 'engage') > 1 ? 's' : ''}</span>
            </div>
            <div style={{ fontSize: 11.5, marginTop: 6, color: po.formulaires.length ? SEC : OR }}>
              {po.formulaires.length
                ? `Meta : ${po.formulaires.map((f) => f.nom || `n° ${f.id}`).join(' · ')}`
                : <>Aucun formulaire Meta relié · <span role="link" tabIndex={0} style={{ textDecoration: 'underline', cursor: 'pointer' }} onClick={(e) => { e.stopPropagation(); p.onLeads() }}>Relier ›</span></>}
            </div>
          </div>
        ))}
      </div>

      <div className={`crm-rc-corps${c ? ' crm-rc-ouvert' : ''}`} style={{ display: 'grid', gridTemplateColumns: 'minmax(320px, 420px) 1fr', gap: 14, alignItems: 'start' }}>
        {/* La liste, par étape */}
        <div className="crm-rc-liste" style={{ border: `1px solid ${FILET}`, borderRadius: 12, background: '#fff', overflow: 'hidden' }}>
          {!cands.length && <div style={{ padding: 16, color: MUT, fontSize: 13 }}>Aucune candidature{filtre !== 'tous' ? ' pour ce poste' : ''}.</div>}
          {groupes.map((g) => (
            <div key={g.e}>
              <div style={{ display: 'flex', alignItems: 'center', fontSize: 10.5, letterSpacing: '.06em', textTransform: 'uppercase', color: MUT, background: PAN, padding: '4px 8px 4px 12px', borderBottom: `1px solid ${FILET}` }}>
                <span style={{ flex: 1 }}>{liste.etapes[g.e]} · {g.l.length}</span>
                <button type="button" title={`Écrire aux candidatures « ${liste.etapes[g.e]} »`} aria-label={`Écrire aux candidatures ${liste.etapes[g.e]}`} disabled={!g.l.some((x) => x.email || x.telephone)}
                  onClick={() => setGroupe(g.l)} style={{ ...btn, padding: '1px 8px', fontSize: 11.5, letterSpacing: 0, textTransform: 'none' }}>✉</button>
              </div>
              {g.l.map(ligne)}
            </div>
          ))}
          {ecartes.length > 0 && <>
            <button type="button" onClick={() => setEcartesOuverts((v) => !v)} style={{ display: 'block', width: '100%', textAlign: 'left', fontSize: 10.5, letterSpacing: '.06em', textTransform: 'uppercase', color: MUT, background: PAN, padding: '6px 12px', border: 'none', borderBottom: `1px solid ${FILET}`, fontFamily: 'inherit', cursor: 'pointer' }}>
              {ecartesOuverts ? '▾' : '▸'} Écartés · {ecartes.length}</button>
            {ecartesOuverts && ecartes.map(ligne)}
          </>}
        </div>

        {/* La fiche */}
        <div className="crm-rc-fiche">
          {!c && <div style={{ ...carte, color: MUT, fontSize: 13 }}>Choisissez une candidature.</div>}
          {c && det && (
            <div style={{ display: 'grid', gap: 12 }}>
              <div style={carte}>
                <button type="button" className="crm-rc-retour" onClick={() => p.onSel(null)} style={{ ...btn, display: 'none', marginBottom: 8 }}>‹ Toutes les candidatures</button>
                <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                  <span style={{ fontSize: 18, color: ENCRE }}>{c.nom || 'Sans nom'}</span>
                  <span style={badge(34, PUCE, SEC)}>{c.lang.toUpperCase()}</span>
                  {c.etape === 'ecarte' && <span style={badge(150, PUCE, MUT)} title={c.motif}>Écarté{c.motif ? ` · ${c.motif}` : ''}</span>}
                  <span style={{ flex: 1 }} />
                  <select aria-label="Poste" style={{ ...champ, width: 'auto', maxWidth: 260 }} value={c.posteId ?? ''} onChange={(e) => void agir(() => rcModifier(c.id, { posteId: e.target.value ? Number(e.target.value) : null }))}>
                    <option value="">— sans poste —</option>
                    {postes.map((x) => <option key={x.id} value={x.id}>{x.titre}{x.secteur ? ` — ${x.secteur}` : ''}</option>)}
                  </select>
                </div>
                <div style={{ fontSize: 12.5, color: SEC, marginTop: 4, display: 'flex', gap: 14, flexWrap: 'wrap' }}>
                  {c.email ? <a href={`mailto:${c.email}`} style={{ color: SEC }}>{c.email}</a> : <span style={{ color: OR }}>sans e-mail</span>}
                  {c.telephone ? <a href={`tel:${c.telephone.replace(/[^\d+]/g, '')}`} style={{ color: SEC }}>{c.telephone}</a> : <span style={{ color: OR }}>sans téléphone</span>}
                  <span style={{ color: MUT }}>{c.source}{c.formName ? ` · « ${c.formName} »` : ''} · arrivé le {dateLongue(c.creeLe)}</span>
                  <button type="button" style={{ ...btn, padding: '1px 8px', fontSize: 11.5 }} onClick={() => setCoord({ nom: c.nom, email: c.email, telephone: c.telephone })}>✎ Coordonnées</button>
                </div>
                {/* Les étapes : un clic pose l'étape (rien n'est envoyé). */}
                <div style={{ display: 'flex', gap: 4, flexWrap: 'wrap', margin: '12px 0 10px' }}>
                  {ORDRE.map((e) => {
                    const i = ORDRE.indexOf(e), ici = ORDRE.indexOf(c.etape as RcEtape)
                    const fait = c.etape !== 'ecarte' && i < ici, cour = c.etape === e
                    return <button key={e} type="button" disabled={occupe} onClick={() => { if (!cour) void agir(() => rcModifier(c.id, { etape: e })) }}
                      style={{ ...btn, padding: '4px 10px', fontSize: 12, ...(cour ? { background: BX, borderColor: BX, color: '#fff' } : fait ? { background: '#E3EFE6', borderColor: '#E3EFE6', color: VERT } : {}) }}>
                      {fait ? '✓ ' : ''}{liste.etapes[e]}</button>
                  })}
                </div>
                <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                  <button type="button" style={btnP} onClick={() => void ouvrirMail(c.etape === 'recu' ? 'merci' : c.etape === 'entrevue' || c.etape === 'tel' ? 'entrevue' : 'merci')}>✉ E-mail</button>
                  <button type="button" style={btn} disabled={!!raisonSms(c)} title={raisonSms(c)} onClick={() => void ouvrirSms(false)}>💬 SMS</button>
                  {c.telephone && <a href={`tel:${c.telephone.replace(/[^\d+]/g, '')}`} style={{ ...btn, textDecoration: 'none' }}>📞 Appeler</a>}
                  <button type="button" style={btn} onClick={() => setAppel({ issue: 'repondu', note: '' })}>Consigner un appel</button>
                  <button type="button" style={btn} onClick={() => setEntrevue({ quand: '', lieu: '', avec: '' })}>📅 Entrevue</button>
                  <button type="button" style={btn} onClick={() => setMission({ m: missionDe(c), lang: c.lang === 'nl' ? 'nl' : 'fr', vu: 0 })}>📝 Feuille de mission</button>
                  {c.etape !== 'ecarte'
                    ? <button type="button" style={btn} onClick={() => setEcarter({ motif: '' })}>Écarter</button>
                    : <button type="button" style={btn} onClick={() => void agir(() => rcModifier(c.id, { etape: 'recu' }))}>Reprendre</button>}
                </div>
              </div>

              <div className="crm-rc-deux" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 12, alignItems: 'start' }}>
                <div style={{ display: 'grid', gap: 12 }}>
                  <div style={carte}>
                    <h3 style={h3} title={det.questionnaire?.nom ?? liste.questionnaires.find((q) => q.id === c.quest.formId)?.nom ?? ''}>Questionnaire
                      {(() => { const q = questBadge(c.quest); return q && <span style={badge(74, q.bg, q.fg)} title={q.titre}>{q.t}</span> })()}</h3>
                    <div style={{ fontSize: 12.5, color: SEC, display: 'grid', gap: 3 }}>
                      {!c.quest.formId && <div style={{ color: ROUGE }}>⚠ Aucun questionnaire : choisissez-en un sur le poste (✎) ou dans Paramètres → Questionnaires.</div>}
                      {!c.email && <div style={{ color: OR }}>⚠ Sans e-mail, le questionnaire ne peut pas lui être relié : ajoutez l’adresse (✎ Coordonnées).</div>}
                      {c.quest.envoyeLe && <div>Envoyé le {dateLongue(c.quest.envoyeLe)}</div>}
                      {c.quest.ouvertLe && !c.quest.rempliLe && <div>Lien ouvert le {dateLongue(c.quest.ouvertLe)}</div>}
                      {c.quest.rempliLe && <div style={{ color: VERT }}>Rempli le {dateLongue(c.quest.rempliLe)}</div>}
                    </div>
                    {c.etape !== 'ecarte' && c.email && c.quest.formId > 0 && <div style={{ display: 'flex', gap: 6, marginTop: 8, flexWrap: 'wrap' }}>
                      <button type="button" style={c.quest.rempliLe ? btn : btnP} onClick={() => void ouvrirMail('quest')}>✉ {c.quest.envoyeLe ? 'Renvoyer' : 'Envoyer'} le questionnaire</button>
                      <button type="button" style={btn} disabled={!!raisonSms(c)} title={raisonSms(c)} onClick={() => void ouvrirSms(true)}>💬 Par SMS</button>
                    </div>}
                    {det.questionnaire && <div style={{ marginTop: 10 }}>
                      {det.questionnaire.lignes.map((l, i) => l.type === 'section'
                        ? <div key={i} style={{ fontSize: 10.5, letterSpacing: '.06em', textTransform: 'uppercase', color: MUT, margin: '10px 0 2px' }}>{l.q}</div>
                        : <div key={i} style={{ display: 'flex', gap: 10, fontSize: 12.5, padding: '5px 0', borderBottom: `1px solid ${FILET}`,
                            ...(l.type === 'dispo' && l.r ? { background: '#E3EFE6', borderRadius: 6, padding: '6px 8px' } : {}) }}>
                            <span style={{ flex: '0 0 42%', color: MUT }}>{l.type === 'dispo' && l.r ? '📞 ' : ''}{l.q}</span>
                            <span style={{ color: l.r ? ENCRE : FAINT, whiteSpace: 'pre-wrap', minWidth: 0, overflowWrap: 'anywhere' }}>{l.r || '—'}</span></div>)}
                    </div>}
                  </div>
                  <div style={carte}>
                    <h3 style={h3}>Feuille de mission</h3>
                    {(() => {
                      const m = missionDe(c)
                      return (
                        <div style={{ fontSize: 12.5, color: SEC, display: 'grid', gap: 4 }}>
                          <div>{liste.contrats[m.contrat] ?? m.contrat}{m.secteur ? ` · ${m.secteur}` : ''}</div>
                          <div>{remuResume(m)}</div>
                          {!c.mission && <div style={{ color: OR }}>Pas encore préparée (celle du poste par défaut).</div>}
                          {c.missionEnvoyeLe && <div>Envoyée le {dateLongue(c.missionEnvoyeLe)}</div>}
                          <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginTop: 4, flexWrap: 'wrap' }}>
                            <span style={{ color: MUT }}>Contrat signé le</span>
                            <FrDateInput value={c.signeLe} onChange={(v) => void agir(() => rcModifier(c.id, { signeLe: v || null }), v ? 'Signature notée : candidat engagé.' : undefined)} style={{ ...champ, width: 150 }} />
                          </div>
                          {c.mission && <div style={{ display: 'flex', gap: 6, marginTop: 6, flexWrap: 'wrap' }}>
                            <a style={{ ...btn, textDecoration: 'none' }} href={rcMissionUrl(c.id, 'fr')} target="_blank" rel="noopener">PDF FR</a>
                            <a style={{ ...btn, textDecoration: 'none' }} href={rcMissionUrl(c.id, 'nl')} target="_blank" rel="noopener">PDF NL</a>
                            <button type="button" style={btn} onClick={() => void ouvrirMail('mission', true)}>Envoyer par e-mail</button>
                          </div>}
                        </div>
                      )
                    })()}
                  </div>
                  <div style={carte}>
                    <h3 style={h3}>Entrevues</h3>
                    {!det.entrevues.length && <div style={{ fontSize: 12.5, color: MUT }}>Aucune entrevue.</div>}
                    {det.entrevues.map((e) => <Entrevue key={e.id} e={e} occupe={occupe} onMaj={(x) => void agir(() => rcEntrevueMaj(e.id, x), 'Entrevue enregistrée.')}
                      onRetirer={() => { if (confirm('Retirer cette entrevue ?')) void agir(() => rcEntrevueRetirer(e.id)) }} />)}
                  </div>
                  {c.reponses.length > 0 && <div style={carte}>
                    <h3 style={h3}>Ses réponses au formulaire</h3>
                    {c.reponses.map((r, i) => {
                      const k = r.indexOf(' : ')
                      return <div key={i} style={{ display: 'flex', gap: 10, fontSize: 12.5, padding: '5px 0', borderBottom: i < c.reponses.length - 1 ? `1px solid ${FILET}` : 'none' }}>
                        <span style={{ flex: '0 0 45%', color: MUT }}>{k > 0 ? r.slice(0, k) : ''}</span><span style={{ color: ENCRE }}>{k > 0 ? r.slice(k + 3) : r}</span></div>
                    })}
                  </div>}
                </div>
                <div style={carte}>
                  <h3 style={h3}>Fil</h3>
                  <textarea style={{ ...champ, minHeight: 54 }} placeholder="Une note…" value={note} onChange={(e) => setNote(e.target.value)} />
                  <div style={{ display: 'flex', justifyContent: 'flex-end', margin: '6px 0 10px' }}>
                    <button type="button" style={btn} disabled={!note.trim() || occupe} onClick={() => void agir(() => rcNote(c.id, note)).then((ok) => { if (ok) setNote('') })}>Ajouter la note</button>
                  </div>
                  {det.fil.map((f) => (
                    <div key={f.id} style={{ padding: '7px 0', borderTop: `1px solid ${FILET}` }}>
                      <div style={{ fontSize: 11, color: MUT }}>{dateLongue(f.le)}{f.par ? ` · ${f.par}` : ''}</div>
                      <div style={{ fontSize: 12.5, color: ENCRE, whiteSpace: 'pre-wrap' }}>{f.texte}</div>
                    </div>
                  ))}
                  <div style={{ marginTop: 12, textAlign: 'right' }}>
                    <button type="button" style={{ ...btn, color: ROUGE }} onClick={async () => {
                      if (!confirm(`Effacer la candidature de ${c.nom || c.email} (RGPD) ? Son fil et ses entrevues partent avec elle.`)) return
                      const r = await rcEffacer(c.id)
                      if (r.d) { setListe(r.d); p.onSel(null); p.onFlash(true, 'Candidature effacée.') } else p.onFlash(false, r.erreur)
                    }}>Effacer la candidature</button>
                  </div>
                </div>
              </div>
            </div>
          )}
        </div>
      </div>

      {/* ---------- fenêtres ---------- */}
      {posteEd && (
        <PosteFenetre p={posteEd} contrats={liste.contrats} questionnaires={liste.questionnaires} questDefaut={liste.questDefaut} onClose={() => setPosteEd(null)} defaut={postes[0]?.missionType ?? null}
          onSave={async (x) => {
            const r = await rcPosteEcrire(x, x.id)
            if (!r.d) { p.onFlash(false, r.erreur); return }
            setListe(r.d); setPosteEd(null); setFiltre(r.d.id); p.onFlash(true, 'Poste enregistré.')
          }}
          onDelete={posteEd.id ? async () => {
            if (!confirm('Supprimer ce poste ?')) return
            const r = await rcPosteSupprimer(posteEd.id!)
            if (!r.d) { p.onFlash(false, r.erreur); return }
            setListe(r.d); setPosteEd(null); setFiltre('tous')
          } : undefined} />
      )}
      {nouveau && (
        <Fenetre titre="Ajouter un candidat" onClose={() => setNouveau(null)} pied={<>
          <button type="button" style={btn} onClick={() => setNouveau(null)}>Annuler</button>
          <button type="button" style={btnP} disabled={!nouveau.nom.trim() || !nouveau.posteId} onClick={async () => {
            const r = await rcCandidatAjouter(nouveau)
            if (!r.d) { p.onFlash(false, r.erreur); return }
            setListe(r.d); setNouveau(null); p.onSel(r.d.id)
            p.onFlash(true, r.d.statut === 'existant' ? 'Déjà candidat à ce poste : la candidature existante est ouverte.' : 'Candidat ajouté.')
          }}>Ajouter</button></>}>
          <label><span style={lbl}>Nom</span><input style={champ} value={nouveau.nom} onChange={(e) => setNouveau({ ...nouveau, nom: e.target.value })} autoFocus /></label>
          <label><span style={lbl}>E-mail</span><input style={champ} type="email" value={nouveau.email} onChange={(e) => setNouveau({ ...nouveau, email: e.target.value })} /></label>
          <label><span style={lbl}>Téléphone</span><input style={champ} type="tel" value={nouveau.telephone} onChange={(e) => setNouveau({ ...nouveau, telephone: e.target.value })} /></label>
          <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 12 }}>
            <label><span style={lbl}>Langue</span><select style={champ} value={nouveau.lang} onChange={(e) => setNouveau({ ...nouveau, lang: e.target.value })}>{LANGUES.map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></label>
            <label><span style={lbl}>Venu par</span><input style={champ} value={nouveau.source} placeholder="Recommandation, Indeed…" onChange={(e) => setNouveau({ ...nouveau, source: e.target.value })} /></label>
          </div>
          <label><span style={lbl}>Poste</span><select style={champ} value={nouveau.posteId ?? ''} onChange={(e) => setNouveau({ ...nouveau, posteId: e.target.value ? Number(e.target.value) : null })}>
            <option value="">— choisir —</option>{postes.filter((x) => x.statut !== 'ferme').map((x) => <option key={x.id} value={x.id}>{x.titre}{x.secteur ? ` — ${x.secteur}` : ''}</option>)}</select></label>
          {!postes.length && <div style={{ color: OR, fontSize: 12.5, marginTop: 8 }}>Créez d’abord un poste (« ＋ Poste »).</div>}
        </Fenetre>
      )}
      {coord && c && (
        <Fenetre titre="Coordonnées" onClose={() => setCoord(null)} pied={<>
          <button type="button" style={btn} onClick={() => setCoord(null)}>Annuler</button>
          <button type="button" style={btnP} onClick={() => void agir(() => rcModifier(c.id, coord)).then((ok) => { if (ok) setCoord(null) })}>Enregistrer</button></>}>
          <label><span style={lbl}>Nom</span><input style={champ} value={coord.nom} onChange={(e) => setCoord({ ...coord, nom: e.target.value })} /></label>
          <label><span style={lbl}>E-mail</span><input style={champ} type="email" value={coord.email} onChange={(e) => setCoord({ ...coord, email: e.target.value })} /></label>
          <label><span style={lbl}>Téléphone</span><input style={champ} type="tel" value={coord.telephone} onChange={(e) => setCoord({ ...coord, telephone: e.target.value })} /></label>
          <span style={lbl}>Langue</span>
          <div style={{ display: 'flex', gap: 6 }}>{LANGUES.map(([k, l]) => <button key={k} type="button" style={{ ...btn, width: 48, ...(c.lang === k ? { background: BX, borderColor: BX, color: '#fff' } : {}) }}
            onClick={() => void agir(() => rcModifier(c.id, { lang: k }))}>{l}</button>)}</div>
        </Fenetre>
      )}
      {mail && c && (() => {
        const choisi = mail.id === 'libre' ? null : mail.modeles.find((x) => x.id === mail.id) ?? null
        const trous = trousDe(`${mail.objet}\n${mail.texte}`)
        const rSms = raisonSms(c)
        const avecSms = mail.smsApres && !rSms
        const coutSmsMail = coutSms(mail.smsTexte)
        const envoyerMail = async () => {
          setOccupe(true)
          const r = await rcMail(c.id, { objet: mail.objet, texte: mail.texte, mission: mail.mission, modele: mail.id, ...(avecSms ? { sms: mail.smsTexte } : {}) })
          setOccupe(false)
          if (!r.d) { p.onFlash(false, r.erreur); return }
          setDet(r.d)
          void charger()
          setMail(null)
          if (r.d.sms && !r.d.sms.ok) p.onFlash(false, `E-mail envoyé, mais le SMS n’est pas parti : ${r.d.sms.error ?? '?'}`)
          else p.onFlash(true, r.d.sms ? 'E-mail et SMS envoyés.' : 'E-mail envoyé.')
        }
        const enregistrer = async () => {
          if (!mail.sauver?.trim()) return
          const l = c.lang === 'nl' && (!choisi || !choisi.repli) ? 'Nl' : 'Fr'
          const r = await rcModeleEcrire({ nom: mail.sauver.trim(), candId: c.id, [`objet${l}`]: mail.objet, [`texte${l}`]: mail.texte, ...(l === 'Nl' ? { objetFr: mail.objet, texteFr: mail.texte } : {}),
            suite: choisi?.suite ?? 'mail', mission: mail.mission })
          if (!r.d) { p.onFlash(false, r.erreur); return }
          const m2 = await rcModeles(c.id)
          setMail({ ...mail, modeles: m2.d?.modeles.filter((x) => x.canal !== 'sms') ?? mail.modeles, id: r.d.id, sauver: null })
          p.onFlash(true, l === 'Nl' ? 'Modèle enregistré (texte néerlandais repris aussi en français : à traduire dans « Modèles d’e-mail »).' : 'Modèle enregistré.')
        }
        return (
        <Fenetre large titre={`E-mail à ${c.nom || c.email}`} onClose={() => setMail(null)} pied={<>
          {mail.sauver === null
            ? <button type="button" style={{ ...btn, marginRight: 'auto' }} title="Le texte redevient générique : son nom, son prénom, le poste deviennent des variables" onClick={() => setMail({ ...mail, sauver: choisi && mail.id !== 'libre' ? `${choisi.nom} (2)` : '' })}>＋ Enregistrer comme modèle</button>
            : <span style={{ display: 'flex', gap: 6, marginRight: 'auto', alignItems: 'center' }}>
                <input style={{ ...champ, width: 200 }} placeholder="Nom du modèle" value={mail.sauver} autoFocus onChange={(e) => setMail({ ...mail, sauver: e.target.value })} onKeyDown={(e) => { if (e.key === 'Enter') void enregistrer() }} />
                <button type="button" style={btn} disabled={!mail.sauver.trim()} onClick={() => void enregistrer()}>Enregistrer</button>
                <button type="button" style={{ ...btn, border: 'none' }} aria-label="Annuler" onClick={() => setMail({ ...mail, sauver: null })}>✕</button>
              </span>}
          <button type="button" style={btn} onClick={() => setMail(null)}>Annuler</button>
          <button type="button" style={btnP} disabled={occupe || !mail.objet.trim() || !mail.texte.trim() || (avecSms && !mail.smsTexte.trim())} onClick={() => void envoyerMail()}>
            {occupe ? 'Envoi…' : avecSms ? 'Envoyer l’e-mail + SMS' : 'Envoyer'}</button></>}>
          <div className="crm-rc-mailcols">
          <div style={{ minWidth: 0 }}>
          <div style={{ display: 'flex', alignItems: 'flex-end', gap: 8 }}>
            <label style={{ flex: 1 }}><span style={lbl}>Modèle</span>
              <select style={champ} value={String(mail.id)} onChange={(e) => {
                const m = mail.modeles.find((x) => String(x.id) === e.target.value)
                setMail(m ? { ...mail, id: m.id, objet: m.objet, texte: m.texte, mission: m.mission && !!c.mission, repli: m.repli }
                  : { ...mail, id: 'libre', objet: '', texte: '', mission: false, repli: false })
              }}>
                {mail.modeles.map((m) => <option key={m.id} value={m.id}>{m.nom}</option>)}
                <option value="libre">Message libre</option>
              </select></label>
            <button type="button" style={btn} onClick={() => setGerer('mail')}>✎ Modèles</button>
          </div>
          {mail.repli && <div style={{ fontSize: 12, color: OR, marginTop: 6 }}>⚠ Ce modèle n’a pas de version néerlandaise : le texte est en français. Traduisez-le ici ou dans « Modèles ».</div>}
          <label><span style={lbl}>À</span><input style={{ ...champ, background: PAN }} value={c.email} readOnly /></label>
          <label><span style={lbl}>Objet</span><input style={champ} value={mail.objet} onChange={(e) => setMail({ ...mail, objet: e.target.value })} /></label>
          <label><span style={lbl}>Texte</span><textarea style={{ ...champ, minHeight: 220 }} value={mail.texte} onChange={(e) => setMail({ ...mail, texte: e.target.value })} /></label>
          {trous.length > 0 && <div style={{ fontSize: 12, color: OR, marginTop: 6 }}>⚠ À compléter avant l’envoi : {trous.join(' · ')}</div>}
          {mail.texte.includes('{questionnaire}') && <div style={{ fontSize: 12, color: c.quest.formId ? VERT : ROUGE, marginTop: 6 }}
            title="{questionnaire} devient son lien personnel (valable 60 jours) au moment de l’envoi">
            {c.quest.formId ? '🔗 Lien personnel du questionnaire posé à l’envoi' : '⚠ Aucun questionnaire relié à ce poste'}</div>}
          <label style={{ display: 'flex', gap: 8, alignItems: 'center', marginTop: 10, fontSize: 13, color: c.mission ? ENCRE : FAINT }} title={c.mission ? '' : 'Préparez d’abord la feuille de mission'}>
            <input type="checkbox" checked={mail.mission} disabled={!c.mission} onChange={(e) => setMail({ ...mail, mission: e.target.checked })} />
            Joindre la feuille de mission (PDF, {c.lang === 'nl' ? 'néerlandais' : 'français'})</label>
          <label style={{ display: 'flex', gap: 8, alignItems: 'center', marginTop: 10, fontSize: 13, color: rSms ? FAINT : ENCRE }} title={rSms || 'Part juste après l’e-mail, au mobile de la candidature'}>
            <input type="checkbox" checked={avecSms} disabled={!!rSms} onChange={(e) => setMail({ ...mail, smsApres: e.target.checked })} />
            + SMS après l’e-mail{rSms ? ` — ${rSms}` : ` (${e164(c.telephone)})`}</label>
          {avecSms && <>
            <textarea style={{ ...champ, minHeight: 64, marginTop: 6 }} value={mail.smsTexte} onChange={(e) => setMail({ ...mail, smsTexte: e.target.value })} aria-label="Texte du SMS" />
            <div style={{ fontSize: 11.5, color: coutSmsMail.parts > 1 ? OR : MUT, marginTop: 3 }}>{[...mail.smsTexte].length} caractères · {coutSmsMail.parts} SMS</div>
          </>}
          {choisi && (mail.mission || choisi.suite) && <div style={{ fontSize: 12, color: MUT, marginTop: 8 }}>
            À l’envoi, la candidature passe « {mail.mission ? liste.etapes.contrat : liste.etapes[choisi.suite as RcEtape] ?? choisi.suite} ».</div>}
          </div>
          <ApercuMail candId={c.id} objet={mail.objet} texte={mail.texte} lang={c.lang === 'nl' ? 'nl' : 'fr'} prenom={(c.nom || '').trim().split(/\s+/)[0] ?? ''}
            mission={mail.mission} sms={avecSms ? mail.smsTexte : ''} />
          </div>
        </Fenetre>
        )
      })()}
      {gerer && <ModelesFenetre etapes={liste.etapes} canal={gerer} onClose={() => {
        setGerer(null)
        if ((mail || sms) && c) void rcModeles(c.id).then((r) => {
          if (!r.d) return
          setMail((m) => m && { ...m, modeles: r.d!.modeles.filter((x) => x.canal !== 'sms') })
          setSms((m) => m && { ...m, modeles: r.d!.modeles.filter((x) => x.canal === 'sms') })
        })
      }} onFlash={p.onFlash} />}
      {sms && c && (() => {
        const choisi = sms.id === 'libre' ? null : sms.modeles.find((x) => x.id === sms.id) ?? null
        const trous = trousDe(sms.texte)
        const cout = coutSms(sms.texte)
        const enregistrer = async () => {
          if (!sms.sauver?.trim()) return
          const l = c.lang === 'nl' && (!choisi || !choisi.repli) ? 'Nl' : 'Fr'
          const r = await rcModeleEcrire({ nom: sms.sauver.trim(), canal: 'sms', candId: c.id, texteFr: sms.texte, ...(l === 'Nl' ? { texteNl: sms.texte } : {}), suite: '' })
          if (!r.d) { p.onFlash(false, r.erreur); return }
          const m2 = await rcModeles(c.id)
          setSms({ ...sms, modeles: m2.d?.modeles.filter((x) => x.canal === 'sms') ?? sms.modeles, id: r.d.id, sauver: null })
          p.onFlash(true, l === 'Nl' ? 'Modèle enregistré (texte néerlandais repris aussi en français : à traduire dans « Modèles »).' : 'Modèle enregistré.')
        }
        return (
          <Fenetre titre={`SMS à ${c.nom || c.telephone}`} onClose={() => setSms(null)} pied={<>
            {sms.sauver === null
              ? <button type="button" style={{ ...btn, marginRight: 'auto' }} title="Le texte redevient générique : son nom, son prénom, le poste deviennent des variables" onClick={() => setSms({ ...sms, sauver: '' })}>＋ Enregistrer comme modèle</button>
              : <span style={{ display: 'flex', gap: 6, marginRight: 'auto', alignItems: 'center' }}>
                  <input style={{ ...champ, width: 200 }} placeholder="Nom du modèle" value={sms.sauver} autoFocus onChange={(e) => setSms({ ...sms, sauver: e.target.value })} onKeyDown={(e) => { if (e.key === 'Enter') void enregistrer() }} />
                  <button type="button" style={btn} disabled={!sms.sauver.trim()} onClick={() => void enregistrer()}>Enregistrer</button>
                  <button type="button" style={{ ...btn, border: 'none' }} aria-label="Annuler" onClick={() => setSms({ ...sms, sauver: null })}>✕</button>
                </span>}
            <button type="button" style={btn} onClick={() => setSms(null)}>Annuler</button>
            <button type="button" style={btnP} disabled={occupe || !sms.texte.trim()} onClick={() => void agir(() => rcSms(c.id, { texte: sms.texte, modele: sms.id }), 'SMS envoyé.').then((ok) => { if (ok) setSms(null) })}>
              {occupe ? 'Envoi…' : 'Envoyer le SMS'}</button></>}>
            <div style={{ display: 'flex', alignItems: 'flex-end', gap: 8 }}>
              <label style={{ flex: 1 }}><span style={lbl}>Modèle</span>
                <select style={champ} value={String(sms.id)} onChange={(e) => {
                  const m = sms.modeles.find((x) => String(x.id) === e.target.value)
                  setSms(m ? { ...sms, id: m.id, texte: m.texte, repli: m.repli } : { ...sms, id: 'libre', texte: '', repli: false })
                }}>
                  {sms.modeles.map((m) => <option key={m.id} value={m.id}>{m.nom}</option>)}
                  <option value="libre">Message libre</option>
                </select></label>
              <button type="button" style={btn} onClick={() => setGerer('sms')}>✎ Modèles</button>
            </div>
            {sms.repli && <div style={{ fontSize: 12, color: OR, marginTop: 6 }}>⚠ Ce modèle n’a pas de version néerlandaise : le texte est en français. Traduisez-le ici ou dans « Modèles ».</div>}
            <label><span style={lbl}>À</span><input style={{ ...champ, background: PAN }} value={e164(c.telephone)} readOnly /></label>
            <label><span style={lbl}>Texte</span><textarea style={{ ...champ, minHeight: 130 }} value={sms.texte} onChange={(e) => setSms({ ...sms, texte: e.target.value })} /></label>
            <div style={{ fontSize: 12, color: cout.parts > 1 ? OR : MUT, marginTop: 4, textAlign: 'right' }}
              title={cout.unicode ? 'Un caractère hors de l’alphabet SMS (À, ç, ’…) fait passer la limite à 70 caractères' : ''}>
              {[...sms.texte].length} caractères · {cout.parts || 0} SMS{cout.unicode ? ' · accents spéciaux : 70 par SMS' : ''}</div>
            {trous.length > 0 && <div style={{ fontSize: 12, color: OR, marginTop: 6 }}>⚠ À compléter avant l’envoi : {trous.join(' · ')}</div>}
            {sms.texte.includes('{questionnaire}') && <div style={{ fontSize: 12, color: c.email && c.quest.formId ? VERT : ROUGE, marginTop: 6 }}
              title="{questionnaire} devient son lien personnel (valable 60 jours, environ 60 caractères) au moment de l’envoi">
              {!c.email ? '⚠ Sans e-mail, le questionnaire ne peut pas lui être relié' : c.quest.formId ? '🔗 Lien personnel du questionnaire posé à l’envoi (≈ 60 caractères de plus)' : '⚠ Aucun questionnaire relié à ce poste'}</div>}
            {choisi?.suite && <div style={{ fontSize: 12, color: MUT, marginTop: 8 }}>À l’envoi, la candidature passe « {liste.etapes[choisi.suite as RcEtape] ?? choisi.suite} ».</div>}
          </Fenetre>
        )
      })()}
      {groupe && <GroupeFenetre cands={groupe} etapes={liste.etapes} posteDe={posteDe} smsPret={liste.smsPret} onClose={() => setGroupe(null)} onGerer={(k) => setGerer(k)} onFlash={p.onFlash}
        onFini={(t, ok) => { p.onFlash(ok, t); void charger(); if (p.sel != null) void rcDetail(p.sel).then((r) => { if (r.d) setDet(r.d) }) }} />}
      {appel && c && (
        <Fenetre titre="Consigner un appel" onClose={() => setAppel(null)} pied={<>
          <button type="button" style={btn} onClick={() => setAppel(null)}>Annuler</button>
          <button type="button" style={btnP} onClick={() => void agir(() => rcAppelConsigne(c.id, appel.issue, appel.note), 'Appel consigné.').then((ok) => { if (ok) setAppel(null) })}>Enregistrer</button></>}>
          <div style={{ display: 'flex', gap: 6, margin: '10px 0' }}>
            {([['repondu', 'A répondu'], ['message', 'Message laissé'], ['pas_reponse', 'Pas de réponse']] as const).map(([k, l]) => (
              <button key={k} type="button" onClick={() => setAppel({ ...appel, issue: k })} style={{ ...btn, ...(appel.issue === k ? { background: BX, borderColor: BX, color: '#fff' } : {}) }}>{l}</button>
            ))}
          </div>
          <label><span style={lbl}>Ce qui s’est dit</span><textarea style={{ ...champ, minHeight: 120 }} value={appel.note} onChange={(e) => setAppel({ ...appel, note: e.target.value })} autoFocus /></label>
        </Fenetre>
      )}
      {entrevue && c && (
        <Fenetre titre="Planifier une entrevue" onClose={() => setEntrevue(null)} pied={<>
          <button type="button" style={btn} onClick={() => setEntrevue(null)}>Annuler</button>
          <button type="button" style={btnP} disabled={!entrevue.quand} onClick={() => void agir(() => rcEntrevue(c.id, entrevue), 'Entrevue planifiée.').then((ok) => {
            if (!ok) return
            setEntrevue(null)
            if (c.email && confirm('Envoyer l’invitation par e-mail ?')) void ouvrirMail('entrevue')
          })}>Planifier</button></>}>
          <label><span style={lbl}>Date et heure</span><FrDateTimeInput value={entrevue.quand} onChange={(v) => setEntrevue({ ...entrevue, quand: v })} style={champ} /></label>
          <label><span style={lbl}>Lieu ou lien de la visio</span><input style={champ} value={entrevue.lieu} onChange={(e) => setEntrevue({ ...entrevue, lieu: e.target.value })} /></label>
          <label><span style={lbl}>Avec</span><input style={champ} value={entrevue.avec} placeholder="Pierre, Sam…" onChange={(e) => setEntrevue({ ...entrevue, avec: e.target.value })} /></label>
        </Fenetre>
      )}
      {mission && c && (
        <Fenetre large titre={`Feuille de mission — ${c.nom || c.email}`} onClose={() => setMission(null)} pied={<>
          <button type="button" style={btn} onClick={() => setMission(null)}>Fermer</button>
          <button type="button" style={btn} disabled={occupe} onClick={() => void agir(() => rcModifier(c.id, { mission: mission.m }), 'Feuille de mission enregistrée.').then((ok) => { if (ok) setMission({ ...mission, vu: Date.now() }) })}>Enregistrer et voir le PDF</button>
          <button type="button" style={btnP} disabled={occupe || !c.email} title={c.email ? '' : 'Pas d’adresse e-mail'} onClick={() => void agir(() => rcModifier(c.id, { mission: mission.m })).then((ok) => { if (ok) { setMission(null); void ouvrirMail('mission', true) } })}>Enregistrer et envoyer</button></>}>
          <div className="crm-rc-mission" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 16 }}>
            <MissionForm m={mission.m} set={(m) => setMission({ ...mission, m })} contrats={liste.contrats} />
            <div>
              <div style={{ display: 'flex', gap: 6, margin: '10px 0 8px', alignItems: 'center' }}>
                {(['fr', 'nl'] as const).map((l) => <button key={l} type="button" onClick={() => setMission({ ...mission, lang: l })} style={{ ...btn, width: 48, ...(mission.lang === l ? { background: BX, borderColor: BX, color: '#fff' } : {}) }}>{l.toUpperCase()}</button>)}
                <span style={{ flex: 1 }} />
                {mission.vu > 0 && <a style={{ ...btn, textDecoration: 'none' }} href={rcMissionUrl(c.id, mission.lang, true)}>⬇ PDF</a>}
              </div>
              {mission.vu > 0
                ? <iframe key={`${mission.vu}-${mission.lang}`} title="Feuille de mission" src={rcMissionUrl(c.id, mission.lang)} style={{ width: '100%', height: 640, border: `1px solid ${FILET}`, borderRadius: 8 }} />
                : <div style={{ ...carte, background: PAN, color: MUT, fontSize: 12.5, height: 200, display: 'flex', alignItems: 'center', justifyContent: 'center', textAlign: 'center' }}>« Enregistrer et voir le PDF » affiche ici la feuille telle qu’elle partira.</div>}
            </div>
          </div>
        </Fenetre>
      )}
      {ecarter && c && (
        <Fenetre titre="Écarter la candidature" onClose={() => setEcarter(null)} pied={<>
          <button type="button" style={btn} onClick={() => setEcarter(null)}>Annuler</button>
          <button type="button" style={btn} onClick={() => void agir(() => rcModifier(c.id, { etape: 'ecarte', motif: ecarter.motif })).then((ok) => { if (ok) setEcarter(null) })}>Écarter sans e-mail</button>
          {c.email && <button type="button" style={btnP} onClick={() => void agir(() => rcModifier(c.id, { etape: 'ecarte', motif: ecarter.motif })).then((ok) => { if (ok) { setEcarter(null); void ouvrirMail('refus') } })}>E-mail de réponse →</button>}</>}>
          <span style={lbl}>Motif</span>
          <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>{MOTIFS.map((m) => <button key={m} type="button" onClick={() => setEcarter({ motif: m })} style={{ ...btn, ...(ecarter.motif === m ? { background: BX, borderColor: BX, color: '#fff' } : {}) }}>{m}</button>)}</div>
          <input style={{ ...champ, marginTop: 8 }} placeholder="Autre motif" value={MOTIFS.includes(ecarter.motif) ? '' : ecarter.motif} onChange={(e) => setEcarter({ motif: e.target.value })} />
        </Fenetre>
      )}
    </div>
  )
}

const VARIABLES: [string, string][] = [['prenom', 'Prénom'], ['nom', 'Nom complet'], ['poste', 'Poste'], ['secteur', 'Secteur'],
  ['date_entrevue', 'Date de l’entrevue prévue'], ['lieu_entrevue', 'Lieu de l’entrevue prévue'], ['moi', 'Mon prénom'], ['questionnaire', 'Lien du questionnaire']]
const SUITES: [string, string][] = [['', 'Ne change pas'], ['mail', 'E-mail'], ['tel', 'Contact tél.'], ['entrevue', 'Entrevue'], ['contrat', 'Contrat'], ['ecarte', 'Écarté']]

/** Un objet et un texte, en FR | NL, avec les variables à insérer là où est le curseur. */
function EditeurTexte(p: { t: RcGroupeTexte; set: (t: RcGroupeTexte) => void; lang: 'Fr' | 'Nl'; setLang: (l: 'Fr' | 'Nl') => void; hauteur?: number; sms?: boolean }) {
  const zone = useRef<HTMLTextAreaElement | null>(null)
  const ok = { Fr: !!p.t.texteFr.trim(), Nl: !!p.t.texteNl.trim() }
  const inserer = (v: string) => {
    const k = `texte${p.lang}` as const, el = zone.current, t = p.t[k]
    const a = el?.selectionStart ?? t.length, b = el?.selectionEnd ?? t.length
    p.set({ ...p.t, [k]: t.slice(0, a) + `{${v}}` + t.slice(b) })
    requestAnimationFrame(() => { if (el) { el.focus(); el.selectionStart = el.selectionEnd = a + v.length + 2 } })
  }
  return (
    <div>
      <div style={{ display: 'flex', gap: 6, margin: '10px 0 2px', alignItems: 'center' }}>
        {(['Fr', 'Nl'] as const).map((l) => <button key={l} type="button" onClick={() => p.setLang(l)}
          title={l === 'Nl' ? 'Version néerlandaise (vide : les néerlandophones reçoivent le français)' : 'Version française (requise)'} style={{ ...btn, width: 56, ...(p.lang === l ? { background: BX, borderColor: BX, color: '#fff' } : ok[l] ? {} : { color: FAINT, borderStyle: 'dashed' }) }}>{l.toUpperCase()}</button>)}
      </div>
      {!p.sms && <label><span style={lbl}>Objet</span><input style={champ} value={p.t[`objet${p.lang}`]} onChange={(e) => p.set({ ...p.t, [`objet${p.lang}`]: e.target.value })} /></label>}
      <label><span style={lbl}>{p.sms ? 'SMS' : 'Texte'}</span><textarea ref={zone} style={{ ...champ, minHeight: p.sms ? 110 : p.hauteur ?? 240 }} value={p.t[`texte${p.lang}`]} onChange={(e) => p.set({ ...p.t, [`texte${p.lang}`]: e.target.value })} /></label>
      {p.sms && (() => {
        const t = p.t[`texte${p.lang}`], k = coutSms(t)
        return <div style={{ fontSize: 12, color: k.parts > 1 ? OR : MUT, marginTop: 4, textAlign: 'right' }} title="Variables comprises : le SMS composé peut être un peu plus long">
          {[...t].length} caractères · {k.parts || 0} SMS{k.unicode ? ' · accents spéciaux : 70 par SMS' : ''}</div>
      })()}
      <div style={{ display: 'flex', gap: 4, flexWrap: 'wrap', marginTop: 6, alignItems: 'center' }}>
        <span style={{ fontSize: 11.5, color: MUT, marginRight: 2 }}>Insérer :</span>
        {VARIABLES.map(([v, l]) => <button key={v} type="button" title={l} onClick={() => inserer(v)} style={{ ...btn, padding: '2px 7px', fontSize: 11.5 }}>{`{${v}}`}</button>)}
      </div>
    </div>
  )
}

/** « Modèles d'e-mail » : les modèles de l'équipe, en FR et NL, l'étape après l'envoi, la feuille de mission jointe. */
/**
 * À droite de la fenêtre « E-mail à … » (client, 19 nov. 2026 : « montrer le mail en HTML, plus le questionnaire
 * relié ») : l'e-mail rendu par le serveur tel qu'il partira (mise en page e-mail, boutons « 👉 »), dans la langue de
 * la candidature, et le questionnaire dont il porte le lien, tel que le candidat le lira. Relu 0,5 s après la frappe.
 */
function ApercuMail(p: { candId: number; objet: string; texte: string; lang: Lang; prenom: string; mission: boolean; sms: string }) {
  const [d, setD] = useState<{ html: string; formId: number } | null>(null)
  const [err, setErr] = useState('')
  const [vue, setVue] = useState<'mail' | 'q'>('mail')
  useEffect(() => {
    let vivant = true
    const t = setTimeout(() => {
      void rcMailApercu(p.candId, { objet: p.objet, texte: p.texte }).then((r) => {
        if (!vivant) return
        if (r.d) { setD({ html: r.d.html, formId: r.d.formId }); setErr('') } else setErr(r.erreur)
      })
    }, 500)
    return () => { vivant = false; clearTimeout(t) }
  }, [p.candId, p.objet, p.texte])
  const lien = p.texte.includes('{questionnaire}')
  const fid = d?.formId ?? 0
  const v = vue === 'q' && fid > 0 ? 'q' : 'mail'
  const onglet = (k: 'mail' | 'q', l: string) => (
    <button type="button" role="tab" aria-selected={v === k} onClick={() => setVue(k)}
      style={{ ...btn, padding: '5px 12px', fontSize: 12, ...(v === k ? { background: BX, borderColor: BX, color: '#fff' } : {}) }}>{l}</button>
  )
  return (
    <div className="crm-rc-apercu">
      <div role="tablist" aria-label="Aperçu" style={{ display: 'flex', gap: 6, alignItems: 'center', marginBottom: 8, flexWrap: 'wrap' }}>
        {onglet('mail', '✉ E-mail')}
        {fid > 0 && onglet('q', '📝 Questionnaire')}
        <span style={{ marginLeft: 'auto', fontSize: 11.5, color: MUT }}>{p.lang === 'nl' ? 'Néerlandais' : 'Français'}</span>
      </div>
      {err && <div style={{ fontSize: 12, color: ROUGE }}>Aperçu impossible : {err}</div>}
      {v === 'mail' && <>
        <div style={{ border: `1px solid ${FILET}`, borderRadius: 12, overflow: 'hidden', background: '#fff' }}>
          <div style={{ padding: '8px 12px', borderBottom: `1px solid ${FILET}`, background: PAN, fontSize: 12.5 }}>
            <span style={{ color: MUT }}>Objet : </span>{p.objet || <span style={{ color: FAINT }}>—</span>}
            {p.mission && <div style={{ color: MUT, marginTop: 2 }}>📎 Feuille de mission (PDF)</div>}
          </div>
          {d?.html
            ? <iframe title="Aperçu de l’e-mail" srcDoc={apercuEtroit(d.html)} sandbox="" style={{ width: '100%', height: '52vh', border: 'none', display: 'block', background: '#fff' }} />
            : <div style={{ padding: 16, fontSize: 12.5, color: MUT }}>{d ? 'Le texte est vide.' : 'Préparation de l’aperçu…'}</div>}
        </div>
        {lien && <div style={{ fontSize: 11.5, color: MUT, marginTop: 6 }} title="Le vrai lien, personnel et valable 60 jours, est posé à l’envoi">Le bouton du questionnaire mène ici à un lien d’exemple.</div>}
        {lien && fid === 0 && d && <div style={{ fontSize: 12, color: ROUGE, marginTop: 6 }}>⚠ Aucun questionnaire relié à ce poste : l’e-mail ne partira pas.</div>}
        {p.sms && <div style={{ marginTop: 10 }}>
          <div style={{ fontSize: 11.5, color: MUT, marginBottom: 4 }}>Puis le SMS</div>
          <div style={{ display: 'inline-block', maxWidth: '85%', background: '#EDE7DE', borderRadius: 12, padding: '8px 12px', fontSize: 13, color: ENCRE, whiteSpace: 'pre-wrap' }}>{p.sms}</div>
        </div>}
      </>}
      {v === 'q' && <>
        {!lien && <div style={{ fontSize: 12, color: OR, marginBottom: 6 }}>⚠ Le lien {'{questionnaire}'} n’est pas dans le texte : ce questionnaire ne part pas avec cet e-mail.</div>}
        <div style={{ border: `1px solid ${FILET}`, borderRadius: 12, padding: 12, maxHeight: '60vh', overflowY: 'auto', background: '#fff' }}>
          <ApercuQuestionnaire formId={fid} lang={p.lang} prenom={p.prenom} />
        </div>
      </>}
    </div>
  )
}

function ModelesFenetre(p: { etapes: Record<RcEtape, string>; canal: 'mail' | 'sms'; onClose: () => void; onFlash: (ok: boolean, t: string) => void }) {
  const [tous, setListe] = useState<RcModele[] | null>(null)
  const [canal, setCanal] = useState<'mail' | 'sms'>(p.canal)
  const liste = tous && tous.filter((m) => (m.canal ?? 'mail') === canal)
  const [ed, setEd] = useState<(Partial<RcModele> & RcGroupeTexte) | null>(null)
  const [lang, setLang] = useState<'Fr' | 'Nl'>('Fr')
  const [modifie, setModifie] = useState(false)
  useEffect(() => { void rcModelesTous().then((r) => {
    if (!r.d) { p.onFlash(false, r.erreur); return }
    setListe(r.d.modeles)
    const m = r.d.modeles.find((x) => (x.canal ?? 'mail') === p.canal)
    if (m) setEd(m)
  }) }, [])
  const choisir = (m: Partial<RcModele> & RcGroupeTexte) => {
    if (modifie && !confirm('Abandonner les modifications de ce modèle ?')) return
    setEd(m); setLang('Fr'); setModifie(false)
  }
  const maj = (x: Partial<RcModele>) => { setEd((e) => e && { ...e, ...x }); setModifie(true) }
  const enregistrer = async () => {
    if (!ed) return
    const r = await rcModeleEcrire({ nom: ed.nom, objetFr: ed.objetFr, texteFr: ed.texteFr, objetNl: ed.objetNl, texteNl: ed.texteNl, suite: ed.suite, mission: ed.mission, canal: ed.canal ?? canal }, ed.id)
    if (!r.d) { p.onFlash(false, r.erreur); return }
    setListe(r.d.modeles); setEd(r.d.modeles.find((x) => x.id === r.d!.id) ?? null); setModifie(false); p.onFlash(true, 'Modèle enregistré.')
  }
  const fermer = () => { if (!modifie || confirm('Fermer sans enregistrer ce modèle ?')) p.onClose() }
  return (
    <Fenetre large titre="Modèles d’e-mail et de SMS — commerciaux" onClose={fermer} pied={<>
      {ed?.id && <button type="button" style={{ ...btn, color: ROUGE, marginRight: 'auto' }} onClick={async () => {
        if (!confirm(`Supprimer le modèle « ${ed.nom} » pour toute l’équipe ?`)) return
        const r = await rcModeleSupprimer(ed.id!)
        if (!r.d) { p.onFlash(false, r.erreur); return }
        setListe(r.d.modeles); setEd(r.d.modeles.find((x) => (x.canal ?? 'mail') === canal) ?? null); setModifie(false)
      }}>Supprimer</button>}
      <button type="button" style={btn} onClick={fermer}>Fermer</button>
      <button type="button" style={btnP} disabled={!ed || !modifie || !ed.nom?.trim() || (canal === 'mail' && !ed.objetFr.trim()) || !ed.texteFr.trim()} onClick={() => void enregistrer()}>Enregistrer</button></>}>
      <div style={{ display: 'flex', gap: 6, marginTop: 10 }}>
        {(['mail', 'sms'] as const).map((k) => <button key={k} type="button" onClick={() => {
          if (k === canal || (modifie && !confirm('Abandonner les modifications de ce modèle ?'))) return
          setCanal(k); setModifie(false); setLang('Fr'); setEd(tous?.find((x) => (x.canal ?? 'mail') === k) ?? null)
        }} style={{ ...btn, ...(canal === k ? { background: BX, borderColor: BX, color: '#fff' } : {}) }}>
          {k === 'mail' ? 'E-mails' : 'SMS'} · {tous?.filter((x) => (x.canal ?? 'mail') === k).length ?? 0}</button>)}
      </div>
      {liste === null ? <div style={{ padding: 16, color: MUT }}>Lecture des modèles…</div> : (
        <div className="crm-rc-mission" style={{ display: 'grid', gridTemplateColumns: '280px 1fr', gap: 16, alignItems: 'start' }}>
          <div style={{ border: `1px solid ${FILET}`, borderRadius: 12, overflow: 'hidden', marginTop: 10 }}>
            {liste.map((m) => (
              <button key={m.id} type="button" onClick={() => choisir(m)}
                style={{ display: 'flex', alignItems: 'center', gap: 8, width: '100%', textAlign: 'left', padding: '8px 10px', border: 'none', borderBottom: `1px solid ${FILET}`, fontFamily: 'inherit', cursor: 'pointer', color: ENCRE, background: ed?.id === m.id ? '#F6EDEE' : '#fff' }}>
                <span style={{ flex: 1, minWidth: 0, fontSize: 13, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }} title={m.nom}>{m.nom}</span>
                <span style={badge(30, m.texteNl ? PUCE : '#fff', m.texteNl ? SEC : FAINT)} title={m.texteNl ? 'Version néerlandaise' : 'Pas de version néerlandaise'}>NL</span>
                <span style={{ flex: '0 0 auto', width: 34, textAlign: 'right', fontSize: 11, color: MUT }} title="Envois">{m.uses}×</span>
              </button>
            ))}
            <button type="button" onClick={() => choisir(canal === 'sms'
              ? { nom: '', canal: 'sms', objetFr: '', texteFr: "Bonjour {prenom}, … {moi} - L'Atelier By", objetNl: '', texteNl: '', suite: '', mission: false }
              : { nom: '', canal: 'mail', objetFr: '', texteFr: 'Bonjour {prenom},\n\n\n\nBien à vous,\n{moi}\nL’Atelier By', objetNl: '', texteNl: '', suite: 'mail', mission: false })}
              style={{ display: 'block', width: '100%', textAlign: 'left', padding: '8px 10px', border: 'none', background: PAN, color: SEC, fontFamily: 'inherit', fontSize: 13, cursor: 'pointer' }}>＋ Nouveau modèle</button>
          </div>
          {ed ? (
            <div>
              <label><span style={lbl}>Nom du modèle</span><input style={champ} value={ed.nom ?? ''} onChange={(e) => maj({ nom: e.target.value })} /></label>
              <EditeurTexte t={ed} set={(t) => maj(t)} lang={lang} setLang={setLang} sms={canal === 'sms'} />
              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 12, alignItems: 'end' }}>
                <label><span style={lbl}>À l’envoi, la candidature passe</span>
                  <select style={champ} value={ed.suite ?? 'mail'} onChange={(e) => maj({ suite: e.target.value })}>
                    {SUITES.map(([k, l]) => <option key={k} value={k}>{k ? `« ${p.etapes[k as RcEtape] ?? l} »` : l}</option>)}</select></label>
                {canal === 'mail' && <label style={{ display: 'flex', gap: 8, alignItems: 'center', fontSize: 13, color: ENCRE, paddingBottom: 8 }}>
                  <input type="checkbox" checked={!!ed.mission} onChange={(e) => maj({ mission: e.target.checked })} />Joindre la feuille de mission</label>}
              </div>
              {ed.par && <div style={{ fontSize: 11.5, color: MUT, marginTop: 8 }}>Modifié par {ed.par}{ed.majLe ? ` le ${dateLongue(ed.majLe)}` : ''}</div>}
            </div>
          ) : <div style={{ color: MUT, fontSize: 13, marginTop: 14 }}>Aucun modèle.</div>}
        </div>
      )}
    </Fenetre>
  )
}

/** « ✉ Écrire aux N » : le même modèle, composé pour chacun dans sa langue, par e-mail OU par SMS ;
 *  cochés d'office ceux que le canal peut atteindre (adresse, ou mobile), jamais les écartés. */
function GroupeFenetre(p: { cands: RcCandidat[]; etapes: Record<RcEtape, string>; posteDe: (id: number | null) => RcPoste | null; smsPret: boolean; onClose: () => void; onGerer: (k: 'mail' | 'sms') => void; onFlash: (ok: boolean, t: string) => void; onFini: (t: string, ok: boolean) => void }) {
  const VIDE: RcGroupeTexte = { objetFr: '', texteFr: '', objetNl: '', texteNl: '' }
  const [canal, setCanal] = useState<'mail' | 'sms'>('mail')
  const [tous, setTous] = useState<RcModele[]>([])
  const [modeleId, setModeleId] = useState<number | null>(null)
  const [t, setT] = useState<RcGroupeTexte>(VIDE)
  const [lang, setLang] = useState<'Fr' | 'Nl'>('Fr')
  /** Ce que le canal peut atteindre : '' = joignable, sinon la raison. */
  const raison = (x: RcCandidat, k = canal) => {
    if (k === 'mail') return x.email ? '' : 'sans e-mail'
    const n = e164(x.telephone)
    return !n ? 'sans mobile' : !smsMobile(n) ? 'numéro fixe' : ''
  }
  const proposes = (k: 'mail' | 'sms') => new Set(p.cands.filter((x) => !raison(x, k) && x.etape !== 'ecarte').map((x) => x.id))
  const [coches, setCoches] = useState<Set<number>>(() => proposes('mail'))
  const [apercu, setApercu] = useState<{ objet: string; texte: string; lang: string; repli: boolean; nom: string } | null>(null)
  const [envoi, setEnvoi] = useState<{ fait: number; total: number } | null>(null)
  /** « + SMS » après l'e-mail groupé : « je vous ai envoyé un e-mail, regardez dans vos spams » (mobiles seulement). */
  const [smsApres, setSmsApres] = useState(p.smsPret)
  const modeles = tous.filter((m) => (m.canal ?? 'mail') === canal)
  const choisir = (k: 'mail' | 'sms', liste: RcModele[]) => {
    const l = liste.filter((m) => (m.canal ?? 'mail') === k)
    const m = (k === 'mail' ? l.find((x) => x.base === 'merci') : undefined) ?? l[0]
    setModeleId(m?.id ?? null); setT(m ?? VIDE); setApercu(null)
  }
  const charger = (premier = false) => void rcModelesTous().then((r) => {
    if (!r.d) return
    setTous(r.d.modeles)
    if (premier) choisir('mail', r.d.modeles)
  })
  useEffect(() => charger(true), [])
  const basculer = (k: 'mail' | 'sms') => {
    if (k === canal) return
    setCanal(k); setLang('Fr'); setCoches(proposes(k)); choisir(k, tous)
  }
  const ids = p.cands.filter((x) => coches.has(x.id)).map((x) => x.id)
  const nl = p.cands.filter((x) => coches.has(x.id) && x.lang === 'nl').length
  const modele = modeles.find((x) => x.id === modeleId) ?? null
  const sms = canal === 'sms'
  const envoyer = async () => {
    if (!confirm(`Envoyer ce ${sms ? 'SMS' : 'e-mail'} à ${ids.length} candidature${ids.length > 1 ? 's' : ''} ?`)) return
    let envoyes = 0, smsN = 0; const echecs: string[] = [], smsKo: string[] = []
    const avecSms = !sms && smsApres && p.smsPret
    setEnvoi({ fait: 0, total: ids.length })
    for (let i = 0; i < ids.length; i += 10) {
      const lot = ids.slice(i, i + 10)
      const r = sms ? await rcSmsGroupe(lot, modeleId, t) : await rcMailGroupe(lot, modeleId, t, false, avecSms)
      if (!r.d) { echecs.push(`${ids.length - i} non envoyés : ${r.erreur}`); break }
      envoyes += r.d.envoyes
      const ds = r.d as { smsEnvoyes?: number; smsSans?: { nom: string; raison: string }[] }
      smsN += ds.smsEnvoyes ?? 0
      smsKo.push(...(ds.smsSans ?? []).map((e) => `${e.nom} (${e.raison})`))
      echecs.push(...r.d.echecs.map((e) => `${e.nom} (${e.raison})`))
      setEnvoi({ fait: Math.min(i + 10, ids.length), total: ids.length })
    }
    setEnvoi(null)
    const mot = sms ? 'SMS' : `e-mail${envoyes > 1 ? 's' : ''}`
    const smsTxt = avecSms ? ` · ${smsN} SMS${smsKo.length ? ` (sans SMS : ${smsKo.join(', ')})` : ''}` : ''
    p.onFini(`${envoyes} ${mot} envoyé${envoyes > 1 ? 's' : ''}${smsTxt}${echecs.length ? ` · non partis : ${echecs.join(', ')}` : ''}.`, !echecs.length)
    p.onClose()
  }
  return (
    <Fenetre large titre={`Écrire aux candidatures (${ids.length})`} onClose={() => { if (!envoi) p.onClose() }} pied={<>
      <button type="button" style={{ ...btn, marginRight: 'auto' }} disabled={!ids.length || !t.texteFr.trim()} onClick={async () => {
        const r = sms ? await rcSmsGroupe(ids.slice(0, 1), modeleId, t, true) : await rcMailGroupe(ids.slice(0, 1), modeleId, t, true)
        if (r.d?.apercu) setApercu(r.d.apercu); else p.onFlash(false, r.erreur)
      }}>👁 Aperçu</button>
      <button type="button" style={btn} disabled={!!envoi} onClick={p.onClose}>Annuler</button>
      <button type="button" style={btnP} disabled={!!envoi || !ids.length || (!sms && !t.objetFr.trim()) || !t.texteFr.trim() || (sms && !p.smsPret)} onClick={() => void envoyer()}>
        {envoi ? `Envoi… ${envoi.fait}/${envoi.total}` : `Envoyer ${sms ? 'le SMS' : ''} à ${ids.length}`.replace('  ', ' ')}</button></>}>
      <div style={{ display: 'flex', gap: 6, marginTop: 10 }}>
        {(['mail', 'sms'] as const).map((k) => <button key={k} type="button" disabled={!!envoi} onClick={() => basculer(k)}
          title={k === 'sms' && !p.smsPret ? 'SMS non connecté (Paramètres → Connexions → SMS)' : ''}
          style={{ ...btn, ...(canal === k ? { background: BX, borderColor: BX, color: '#fff' } : {}) }}>{k === 'mail' ? '✉ E-mail' : '💬 SMS'}</button>)}
      </div>
      {sms && !p.smsPret && <div style={{ fontSize: 12, color: ROUGE, marginTop: 8 }}>⚠ SMS non connecté : Paramètres → Connexions → SMS.</div>}
      <div className="crm-rc-mission" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 16, alignItems: 'start' }}>
        <div>
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, margin: '10px 0 6px' }}>
            <span style={{ fontSize: 12.5, color: SEC, flex: 1 }}>{ids.length} coché{ids.length > 1 ? 's' : ''} sur {p.cands.length}{nl ? ` · ${nl} en néerlandais` : ''}</span>
            <button type="button" style={{ ...btn, padding: '2px 8px', fontSize: 11.5 }} onClick={() => setCoches(new Set(p.cands.filter((x) => !raison(x)).map((x) => x.id)))}>Tout cocher</button>
            <button type="button" style={{ ...btn, padding: '2px 8px', fontSize: 11.5 }} onClick={() => setCoches(new Set())}>Tout décocher</button>
          </div>
          <div style={{ border: `1px solid ${FILET}`, borderRadius: 12, overflow: 'hidden', maxHeight: 460, overflowY: 'auto' }}>
            {p.cands.map((x) => {
              const [bg, fg] = ETAPE_COUL[x.etape]
              const po = p.posteDe(x.posteId)
              const r = raison(x)
              const contact = sms ? (e164(x.telephone) || x.telephone) : x.email
              return (
                <label key={x.id} className="crm-rc-dest" style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '7px 10px', borderBottom: `1px solid ${FILET}`, fontSize: 12.5, color: r ? FAINT : ENCRE, cursor: r ? 'default' : 'pointer' }}>
                  <input type="checkbox" style={{ flex: '0 0 auto' }} disabled={!!r} checked={coches.has(x.id) && !r} onChange={(e) => {
                    const n = new Set(coches); if (e.target.checked) n.add(x.id); else n.delete(x.id); setCoches(n)
                  }} />
                  <span style={{ flex: '1 1 auto', minWidth: 0 }}>
                    <span style={{ display: 'block', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{x.nom || 'Sans nom'}</span>
                    <span style={{ display: 'block', fontSize: 11.5, color: r ? OR : MUT, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                      {r ? (contact ? `${contact} · ${r}` : r) : contact}{po?.secteur ? ` · ${po.secteur}` : ''}</span>
                  </span>
                  <span style={badge(34, PUCE, SEC)}>{x.lang.toUpperCase()}</span>
                  <span style={badge(86, bg, fg)}>{p.etapes[x.etape]}</span>
                </label>
              )
            })}
          </div>
        </div>
        <div>
          <div style={{ display: 'flex', alignItems: 'flex-end', gap: 8 }}>
            <label style={{ flex: 1 }}><span style={lbl}>Modèle</span>
              <select style={champ} value={modeleId ?? ''} onChange={(e) => {
                const m = modeles.find((x) => String(x.id) === e.target.value)
                setModeleId(m?.id ?? null); setT(m ?? VIDE); setApercu(null)
              }}>
                {modeles.map((m) => <option key={m.id} value={m.id}>{m.nom}</option>)}
                <option value="">Message libre</option>
              </select></label>
            <button type="button" style={btn} onClick={() => p.onGerer(canal)}>✎ Modèles</button>
            <button type="button" style={{ ...btn, padding: '6px 8px' }} title="Relire les modèles" aria-label="Relire les modèles" onClick={() => charger()}>↻</button>
          </div>
          <EditeurTexte t={t} set={(x) => { setT(x); setApercu(null) }} lang={lang} setLang={setLang} hauteur={200} sms={sms} />
          {nl > 0 && !t.texteNl.trim() && <div style={{ fontSize: 12, color: OR, marginTop: 6 }}>⚠ Pas de version néerlandaise : les {nl} néerlandophones recevront le français.</div>}
          {!sms && (() => {
            const mob = p.cands.filter((x) => coches.has(x.id) && !raison(x, 'sms')).length
            return <label style={{ display: 'flex', gap: 8, alignItems: 'center', marginTop: 10, fontSize: 13, color: p.smsPret ? ENCRE : FAINT }}
              title={p.smsPret ? 'Après chaque e-mail parti : « je vous ai envoyé un e-mail, regardez dans vos spams », dans sa langue, à un mobile' : 'SMS non connecté (Paramètres → Connexions → SMS)'}>
              <input type="checkbox" checked={smsApres && p.smsPret} disabled={!p.smsPret || !!envoi} onChange={(e) => setSmsApres(e.target.checked)} />
              + SMS après l’e-mail{p.smsPret ? ` · ${mob} mobile${mob > 1 ? 's' : ''} sur ${ids.length}` : ''}</label>
          })()}
          {!sms && modele?.mission && <div style={{ fontSize: 12, color: MUT, marginTop: 6 }}>La feuille de mission n’est jamais jointe à un envoi groupé (elle est personnelle).</div>}
          {modele && modele.suite && modele.suite !== 'contrat' && <div style={{ fontSize: 12, color: MUT, marginTop: 6 }}>À l’envoi, chaque candidature passe « {p.etapes[modele.suite as RcEtape]} ».</div>}
          {apercu && (
            <div style={{ ...carte, background: PAN, marginTop: 10 }}>
              <div style={{ fontSize: 11.5, color: MUT }}>Aperçu pour {apercu.nom} · {apercu.lang.toUpperCase()}{apercu.repli ? ' (version française faute de NL)' : ''}</div>
              {!sms && <div style={{ fontSize: 13, color: ENCRE, margin: '6px 0' }}>{apercu.objet}</div>}
              <div style={{ fontSize: 12.5, color: SEC, whiteSpace: 'pre-wrap', marginTop: sms ? 6 : 0 }}>{apercu.texte}</div>
              {sms && <div style={{ fontSize: 11.5, color: MUT, marginTop: 6 }}>{[...apercu.texte].length} caractères · {coutSms(apercu.texte).parts} SMS</div>}
            </div>
          )}
        </div>
      </div>
    </Fenetre>
  )
}

/** Une entrevue : quand, où, avec qui ; puis faite / annulée, l'avis et le compte rendu. */
function Entrevue(p: { e: RcEntrevue; occupe: boolean; onMaj: (x: Partial<RcEntrevue>) => void; onRetirer: () => void }) {
  const [x, setX] = useState(p.e)
  useEffect(() => setX(p.e), [p.e])
  const change = x.statut !== p.e.statut || x.avis !== p.e.avis || x.notes !== p.e.notes
  return (
    <div style={{ borderTop: `1px solid ${FILET}`, padding: '8px 0' }}>
      <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap', fontSize: 12.5 }}>
        <span style={{ color: ENCRE }}>{dateLongue(p.e.quand)}</span>
        <span style={{ color: MUT, flex: 1, minWidth: 0 }}>{[p.e.lieu, p.e.avec && `avec ${p.e.avec}`].filter(Boolean).join(' · ')}</span>
        <button type="button" style={{ ...btn, padding: '1px 7px' }} aria-label="Retirer l’entrevue" onClick={p.onRetirer}>✕</button>
      </div>
      <div style={{ display: 'flex', gap: 6, marginTop: 6, flexWrap: 'wrap' }}>
        <select style={{ ...champ, width: 'auto' }} value={x.statut} onChange={(e) => setX({ ...x, statut: e.target.value as RcEntrevue['statut'] })}>
          <option value="prevue">Prévue</option><option value="faite">Faite</option><option value="annulee">Annulée</option></select>
        <select style={{ ...champ, width: 'auto' }} value={x.avis} onChange={(e) => setX({ ...x, avis: e.target.value as RcEntrevue['avis'] })}>
          <option value="">Avis —</option><option value="favorable">Favorable</option><option value="reserve">Réservé</option><option value="defavorable">Défavorable</option></select>
      </div>
      <textarea style={{ ...champ, minHeight: 50, marginTop: 6 }} placeholder="Compte rendu" value={x.notes} onChange={(e) => setX({ ...x, notes: e.target.value })} />
      {change && <div style={{ textAlign: 'right', marginTop: 4 }}><button type="button" style={btnP} disabled={p.occupe} onClick={() => p.onMaj({ statut: x.statut, avis: x.avis, notes: x.notes })}>Enregistrer</button></div>}
    </div>
  )
}

/** Créer / modifier un poste : titre, secteur, langues, statut, annonce, feuille de mission type. */
function PosteFenetre(p: { p: Partial<RcPoste>; contrats: Record<string, string>; questionnaires: { id: number; nom: string }[]; questDefaut: number; defaut: RcMission | null; onClose: () => void; onSave: (x: Partial<RcPoste>) => void; onDelete?: () => void }) {
  const base: RcMission = p.p.missionType ?? p.defaut ?? {
    contrat: 'independant', secteur: p.p.secteur ?? '', langues: p.p.langues ?? 'fr,nl', debut: '', dureeMois: 6, heures: '',
    missions: ['Prospecter les entreprises et les bureaux de son secteur (petits-déjeuners, réunions, cadeaux d’affaires).',
      'Les inscrire comme clients professionnels sur le site web et les accompagner jusqu’à leur première commande.',
      'Développer les vouchers et les commandes récurrentes des entreprises.', 'Remettre les catalogues de la marque à ses prospects.',
      'Rendre compte de son activité dans l’application du commercial.'],
    remu: { mode: 'mixte', fixe: null, fixeUnite: 'mois', pct: null, base: 'apporte', pendantMois: 12, primeClient: null, frais: '', plafond: null }, objectifs: '', conditions: '' }
  const [x, setX] = useState<Partial<RcPoste> & { missionType: RcMission }>({ ...p.p, missionType: base })
  const langues = (x.langues ?? 'fr,nl').split(',').filter(Boolean)
  return (
    <Fenetre large titre={p.p.id ? 'Modifier le poste' : 'Nouveau poste'} onClose={p.onClose} pied={<>
      {p.onDelete && <button type="button" style={{ ...btn, color: ROUGE, marginRight: 'auto' }} onClick={p.onDelete}>Supprimer</button>}
      <button type="button" style={btn} onClick={p.onClose}>Annuler</button>
      <button type="button" style={btnP} disabled={!x.titre?.trim()} onClick={() => p.onSave(x)}>Enregistrer</button></>}>
      <div className="crm-rc-mission" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 16 }}>
        <div>
          <label><span style={lbl}>Titre du poste</span><input style={champ} value={x.titre ?? ''} onChange={(e) => setX({ ...x, titre: e.target.value })} autoFocus /></label>
          <label><span style={lbl}>Secteur</span><input style={champ} value={x.secteur ?? ''} placeholder="Brabant wallon · Bruxelles" onChange={(e) => setX({ ...x, secteur: e.target.value, missionType: { ...x.missionType, secteur: e.target.value } })} /></label>
          <span style={lbl}>Langues</span>
          <div style={{ display: 'flex', gap: 6 }}>{LANGUES.map(([k, l]) => {
            const on = langues.includes(k)
            const v = (on ? langues.filter((y) => y !== k) : [...langues, k]).join(',')
            return <button key={k} type="button" onClick={() => setX({ ...x, langues: v, missionType: { ...x.missionType, langues: v } })} style={{ ...btn, width: 48, ...(on ? { background: BX, borderColor: BX, color: '#fff' } : {}) }}>{l}</button>
          })}</div>
          <span style={lbl}>Statut</span>
          <div style={{ display: 'flex', gap: 6 }}>{(['ouvert', 'pourvu', 'ferme'] as const).map((k) => (
            <button key={k} type="button" onClick={() => setX({ ...x, statut: k })} style={{ ...btn, ...(x.statut === k ? { background: BX, borderColor: BX, color: '#fff' } : {}) }}>{{ ouvert: 'Ouvert', pourvu: 'Pourvu', ferme: 'Fermé' }[k]}</button>
          ))}</div>
          <label><span style={lbl} title="Le questionnaire envoyé aux candidats de ce poste ({questionnaire} des modèles)">Questionnaire</span>
            <select style={champ} value={x.formId ?? ''} onChange={(e) => setX({ ...x, formId: e.target.value ? Number(e.target.value) : null })}>
              <option value="">{p.questionnaires.find((q) => q.id === p.questDefaut)?.nom ?? 'Questionnaire candidat commercial'} (par défaut)</option>
              {p.questionnaires.filter((q) => q.id !== p.questDefaut).map((q) => <option key={q.id} value={q.id}>{q.nom}</option>)}
            </select></label>
          <label><span style={lbl}>Annonce</span><textarea style={{ ...champ, minHeight: 140 }} value={x.annonce ?? ''} placeholder="Nous cherchons un commercial francophone et néerlandophone qui développe les clients B2B et les bureaux, et les engage à commander sur notre site web." onChange={(e) => setX({ ...x, annonce: e.target.value })} /></label>
        </div>
        <div>
          <div style={{ fontSize: 13, color: ENCRE, marginTop: 10 }} title="Elle sert de départ à la feuille de mission de chaque candidat de ce poste">Feuille de mission type</div>
          <MissionForm m={x.missionType} set={(m) => setX({ ...x, missionType: m })} contrats={p.contrats} />
        </div>
      </div>
    </Fenetre>
  )
}
