import { useEffect, useMemo, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { apercuAccuse, envoyerPremierMail, listLeadsReponses, raisonSmsPremier, telLisible, type ApercuAccuse as Apercu, type LeadReponses, type PremierMailEnvoi } from './api'
import { DEMARCHE, INVESTIR, MOTIVATION, valeurMeta } from './noteLead'
import { importeEnSilence, type Candidate } from './data'
import Visionneuse, { ongletValide } from './Visionneuse'
import type { Lang } from './langue'
import { apercuEtroit } from './docmerge'
import { coutSms } from './EcrireGroupe'

/**
 * Envoi groupé du PREMIER e-mail (« Dossier reçu ») aux dossiers qui n'ont
 * jamais rien reçu — client, oct. 2026 : « je ne sais pas qui a reçu le
 * premier et qui ne l'a pas reçu » (maquette B, avec l'envoi groupé de A).
 * Surtout les leads Facebook importés en silence : aucun accusé n'est parti.
 *
 * Aperçu d'abord : l'e-mail de CHAQUE candidat, tel qu'il partira — composé
 * par l'API de la page franchise, la fonction de l'accusé automatique
 * (fl_premier_mail → fl_accuse_composer) : sa langue, ses annexes, le lien
 * nominatif de son questionnaire. Pas de français en silence : une langue sans
 * traduction est décochée et NOMMÉE. Chaque envoi rejoint le fil du candidat,
 * au nom du consultant. Par lots de cinq.
 *
 * À droite (client, oct. 2026 : « rajouter à droite un visualiseur de pièces
 * jointes et un visualiseur de questionnaire, dans la bonne langue ») : ce que
 * le candidat OUVRIRA — chaque pièce jointe telle qu'elle part (le serveur a
 * déjà choisi celles de sa langue, `tr_annexes_langue`) et le questionnaire
 * dont l'e-mail porte le lien (`formId` de l'aperçu), dans sa langue
 * (`ApercuQuestionnaire`).
 *
 * « + SMS » (client, oct. 2026 — maquette C) : cochée d'office quand le SMS est
 * connecté, chaque e-mail parti est suivi du SMS « je viens de vous envoyer un
 * e-mail » (prénom, sa langue, signé du prénom du consultant) et de sa copie
 * complète au numéro de supervision. Une colonne FIXE dit, par candidat, à quel
 * mobile il part — ou pourquoi il ne part pas (sans mobile, fixe, pas traduit) ;
 * le SMS du candidat choisi s'affiche sous son e-mail. Règles : lib/sms.php.
 *
 * Sous chaque nom (client, oct. 2026 : « rajouter à côté de chaque personne les
 * réponses au questionnaire Meta ») : ses trois réponses au formulaire
 * Facebook / Instagram — démarche · prêt à investir · motivation —, mêmes mots
 * et couleurs que « Réponses & tri » (`GET /leads/reponses`, par adresse), en
 * colonnes fixes ; la question et la réponse telle qu'il l'a donnée au survol.
 *
 * « Renvoyer l'étape 1 » (prop `renvoi` ; client, oct. 2026 : « renvoyer
 * l'étape 1 à tous les candidats d'une localisation, e-mail + SMS fonctionne
 * beaucoup mieux ») : la MÊME fenêtre et le MÊME e-mail, mais pour les dossiers
 * OUVERTS d'un lieu (liste « 📍 » en tête, clé `lieuDe`), y compris ceux qui
 * l'ont déjà reçu. Cochés d'office : encore à l'étape 1, questionnaire pas
 * rempli, aucun e-mail depuis 7 jours, adresse qui n'est pas revenue — les
 * autres sont décochés avec leur raison (`raison`). Le serveur n'arrête qu'un
 * e-mail parti à l'adresse depuis moins de 24 h (`recent`) ; étiquette
 * « Renvoi groupé » au fil.
 */
const ACCENT = '#8D1D2C'
const MUT = '#86868B'
const LIGNE = 'rgba(60,60,67,.1)'
const LOT = 5
const NOM_LANGUE: Record<string, string> = { fr: 'français', nl: 'néerlandais', en: 'anglais' }
const ko = (n: number) => n >= 1024 * 1024 ? (n / 1024 / 1024).toFixed(1).replace('.', ',') + ' Mo' : Math.max(1, Math.round(n / 1024)) + ' Ko'
const cle = (c: Candidate) => (c.email ?? '').trim().toLowerCase()

/** Le numéro d'une fiche en E.164 — même lecture que sms_e164 (lib/sms.php). */
export function e164(raw: string): string {
  let t = raw.trim().replace(/[^\d+]/g, '')
  if (!t) return ''
  if (t.startsWith('+')) return t.length >= 9 ? t : ''
  if (t.startsWith('00')) { t = t.slice(2); return t.length >= 8 ? '+' + t : '' }
  if (t.startsWith('0')) t = t.slice(1)
  return t.length < 8 ? '' : '+32' + t
}
/** Un SMS peut-il y arriver ? Même règle que sms_mobile (lib/sms.php) : BE, FR, NL, LU = mobiles seulement. */
export function smsMobile(n: string): boolean {
  if (n.startsWith('+32')) return /^\+324\d{8}$/.test(n)
  if (n.startsWith('+33')) return /^\+33[67]\d{8}$/.test(n)
  if (n.startsWith('+31')) return /^\+316\d{8}$/.test(n)
  if (n.startsWith('+352')) return /^\+3526\d{8}$/.test(n)
  return n !== ''
}
const lisible = telLisible

const RESULTAT: Record<PremierMailEnvoi['statut'], { label: string; bg: string; fg: string }> = {
  envoye: { label: '✓ Envoyé', bg: '#E7F2EA', fg: '#1A6629' },
  echec: { label: '✗ Échec', bg: '#FBEEEF', fg: '#9B2C2C' },
  deja: { label: 'Déjà parti', bg: '#F2F2F7', fg: '#5A5A5F' },
  recent: { label: 'Parti < 24 h', bg: '#F2F2F7', fg: '#5A5A5F' },
  non_traduit: { label: 'Pas traduit', bg: '#FBF1DE', fg: '#8A5A12' },
  arrete: { label: 'Arrêté', bg: '#F2F2F7', fg: '#5A5A5F' },
  introuvable: { label: 'Introuvable', bg: '#F2F2F7', fg: '#5A5A5F' },
  sans_smtp: { label: 'Non connecté', bg: '#FBEEEF', fg: '#9B2C2C' },
  adresse_invalide: { label: 'Adresse invalide', bg: '#FBEEEF', fg: '#9B2C2C' },
}

export type RenvoiEtape1 = {
  /** Les dossiers OUVERTS, tous lieux : la liste se lit dans le lieu choisi. */
  tous: Candidate[]
  lieuDe: (c: Candidate) => { k: string; label: string }
  /** Lieu choisi à l'ouverture (clé `lieuDe`) ; '' = tous les lieux. */
  lieu: string
  /** Pourquoi un dossier n'est pas coché d'office ; null = coché. */
  raison: (c: Candidate) => string | null
}

export default function PremierMailGroupe({ fiches, smsPret = false, renvoi, onClose, onTermine }: {
  fiches: Candidate[]
  /** SMS connecté (Paramètres → Intégrations → SMS) : la case « + SMS » est proposée, cochée. */
  smsPret?: boolean
  /** « Renvoyer l'étape 1 » aux dossiers ouverts d'un lieu (ignore `fiches`). */
  renvoi?: RenvoiEtape1
  onClose: () => void
  /** Après l'envoi : les résultats, pour mettre la liste à jour. */
  onTermine: (resultats: PremierMailEnvoi[]) => void
}) {
  // La liste est figée à l'ouverture (au renvoi : à chaque choix de lieu) :
  // elle ne doit pas fondre sous les yeux pendant l'envoi (chaque e-mail parti
  // fait sortir son dossier de « Rien reçu »).
  const [lieu, setLieu] = useState(renvoi?.lieu ?? '')
  const [figee] = useState(() => fiches.filter((c) => cle(c)))
  const lieux = useMemo(() => {
    if (!renvoi) return []
    const m = new Map<string, { k: string; label: string; n: number }>()
    for (const c of renvoi.tous) {
      const l = renvoi.lieuDe(c)
      const v = m.get(l.k) ?? { ...l, n: 0 }
      v.n++
      m.set(l.k, v)
    }
    return [...m.values()].sort((a, b) => Number(a.label === 'Sans lieu') - Number(b.label === 'Sans lieu') || a.label.localeCompare(b.label, 'fr'))
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])
  const { liste, sansAdresse, raisons } = useMemo(() => {
    if (!renvoi) return { liste: figee, sansAdresse: [] as Candidate[], raisons: new Map<string, string>() }
    const ici = renvoi.tous.filter((c) => !lieu || renvoi.lieuDe(c).k === lieu)
    const r = new Map<string, string>()
    for (const c of ici) { const x = renvoi.raison(c); if (x && cle(c)) r.set(cle(c), x) }
    return { liste: ici.filter((c) => cle(c)), sansAdresse: ici.filter((c) => !cle(c)), raisons: r }
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [lieu])
  const [coches, setCoches] = useState<Set<string>>(() => new Set(liste.filter((c) => !raisons.has(cle(c))).map(cle)))
  // L'aperçu s'ouvre sur le premier candidat coché d'office (sinon le premier).
  const premierVu = () => { const c = liste.find((x) => !raisons.has(cle(x))) ?? liste[0]; return c ? cle(c) : '' }
  const [vue, setVue] = useState<string>(premierVu)
  // Un autre lieu : sa liste, cochée par la règle, et son premier candidat à l'aperçu.
  const premierRendu = useRef(true)
  useEffect(() => {
    if (premierRendu.current) { premierRendu.current = false; return }
    setCoches(new Set(liste.filter((c) => !raisons.has(cle(c))).map(cle)))
    setVue(premierVu())
    setCherche('')
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [liste])
  const [apercus, setApercus] = useState<Record<string, Apercu>>({})
  const [rendu, setRendu] = useState(true)
  // Volet de droite : `pj:<clé>` (une pièce jointe) ou `q` (le questionnaire).
  const [onglet, setOnglet] = useState('')
  // Par langue : la traduction existe-t-elle ? (aperçu du premier candidat de cette langue)
  const [langues, setLangues] = useState<Record<string, Apercu | 'charge'>>({})
  const [envoi, setEnvoi] = useState<{ fait: number; total: number } | null>(null)
  const [resultats, setResultats] = useState<Record<string, PremierMailEnvoi>>({})
  const [erreur, setErreur] = useState('')
  const [cherche, setCherche] = useState('')
  const [avecSms, setAvecSms] = useState(smsPret)
  // Ses réponses au formulaire Meta, par adresse.
  const [meta, setMeta] = useState<Map<string, LeadReponses>>(new Map())
  useEffect(() => {
    let vivant = true
    listLeadsReponses().then((l) => { if (vivant && l) setMeta(new Map(l.map((x) => [x.email.trim().toLowerCase(), x]))) })
    return () => { vivant = false }
  }, [])
  const enCours = useRef(false)
  // Un aperçu n'est demandé qu'une fois par candidat (langue et lecture
  // peuvent le demander en même temps).
  const demandes = useRef(new Map<string, Promise<Apercu>>())
  const charger = (k: string): Promise<Apercu> => {
    let p = demandes.current.get(k)
    if (!p) {
      p = apercuAccuse('fr', k)
      demandes.current.set(k, p)
      p.then((r) => setApercus((a) => ({ ...a, [k]: r })))
    }
    return p
  }

  const langDe = (c: Candidate) => (c.lang || 'fr') as string
  const parLangue = useMemo(() => {
    const m = new Map<string, Candidate>()
    for (const c of liste) if (!m.has(langDe(c))) m.set(langDe(c), c)
    return m
  }, [liste])

  // Une langue sans traduction : ses candidats ne partiront pas (le serveur
  // le refuserait aussi) — décochés et nommés d'emblée, pas après l'envoi.
  useEffect(() => {
    let vivant = true
    for (const [lg, c] of parLangue) {
      if (langues[lg]) continue
      setLangues((l) => ({ ...l, [lg]: 'charge' }))
      charger(cle(c)).then((r) => {
        if (!vivant) return
        setLangues((l) => ({ ...l, [lg]: r }))
        if (r.ok && r.traduit === false && lg !== 'fr') {
          setCoches((s) => { const n = new Set(s); for (const x of liste) if (langDe(x) === lg) n.delete(cle(x)); return n })
        }
      })
    }
    return () => { vivant = false }
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [parLangue])
  const sansTraduction = (c: Candidate) => {
    const l = langues[langDe(c)]
    return langDe(c) !== 'fr' && l && l !== 'charge' && l.ok && l.traduit === false
  }

  // L'aperçu du candidat choisi, composé pour lui.
  useEffect(() => { if (vue) void charger(vue) }, [vue])

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); if (!enCours.current) onClose() } }
    window.addEventListener('keydown', onKey, true)
    return () => window.removeEventListener('keydown', onKey, true)
  }, [onClose])

  const d = vue ? apercus[vue] : undefined
  // L'onglet demandé, ou le premier qui existe pour CE candidat.
  const annexes = d?.ok ? (d.annexes ?? []).filter((a) => a.key) : []
  const ongletVu = ongletValide(onglet, annexes, d?.ok ? d.formId ?? 0 : 0)
  const choisis = liste.filter((c) => coches.has(cle(c)) && !sansTraduction(c))
  const smtpKo = Object.values(langues).some((l) => l !== 'charge' && l.ok && l.smtp === false)
  const termine = Object.keys(resultats).length > 0 && !envoi
  const t = cherche.trim().toLowerCase()
  const affichees = t ? liste.filter((c) => (c.name + ' ' + (c.email ?? '')).toLowerCase().includes(t)) : liste
  const nonTraduits = liste.filter(sansTraduction)

  // Le SMS de chacun : son mobile, ou pourquoi il ne partira pas. La traduction
  // se lit sur l'aperçu du premier candidat de sa langue (le texte est commun).
  const smsDe = (c: Candidate): { ok: boolean; label: string; titre: string } => {
    const n = e164(c.phone ?? '')
    if (!n) return { ok: false, label: '— sans mobile', titre: 'Pas de numéro sur la fiche.' }
    if (!smsMobile(n)) return { ok: false, label: '⚠ fixe ' + lisible(n), titre: 'Un fixe ne reçoit pas de SMS.' }
    const l = langues[langDe(c)]
    if (l && l !== 'charge' && l.sms?.statut === 'non_traduit') return { ok: false, label: '⚠ SMS non traduit', titre: raisonSmsPremier(l.sms) }
    return { ok: true, label: '✓ ' + lisible(n), titre: 'Le SMS part à ce numéro.' }
  }
  const nSms = choisis.filter((c) => smsDe(c).ok).length

  const envoyer = async () => {
    if (enCours.current || !choisis.length) return
    enCours.current = true
    setErreur('')
    const cibles = choisis.map(cle)
    setEnvoi({ fait: 0, total: cibles.length })
    const tous: PremierMailEnvoi[] = []
    for (let i = 0; i < cibles.length; i += LOT) {
      const r = await envoyerPremierMail(cibles.slice(i, i + LOT), smsPret && avecSms, !!renvoi)
      if (!r.ok || !r.resultats) { setErreur(r.error || "L'envoi a été interrompu."); break }
      tous.push(...r.resultats)
      setResultats((x) => { const n = { ...x }; for (const y of r.resultats!) n[y.email] = y; return n })
      setEnvoi({ fait: Math.min(cibles.length, i + LOT), total: cibles.length })
      if (r.resultats.some((y) => y.statut === 'sans_smtp')) { setErreur("L'e-mail n'est pas connecté (Paramètres → Intégrations → E-mail) : rien n'est parti."); break }
    }
    setEnvoi(null)
    enCours.current = false
    onTermine(tous)
  }

  const n = (s: PremierMailEnvoi['statut']) => Object.values(resultats).filter((r) => r.statut === s).length
  const smsPartis = Object.values(resultats).filter((r) => r.sms?.statut === 'envoye').length
  const smsRates = Object.values(resultats).filter((r) => r.sms && r.sms.statut !== 'envoye')
  const colSms = smsPret && avecSms
  const alerte = (txt: React.ReactNode, rouge = false) => (
    <div style={{ fontSize: '12.5px', lineHeight: 1.5, borderRadius: 10, padding: '9px 12px', marginBottom: 10,
      color: rouge ? '#9B2C2C' : '#8A5A12', background: rouge ? '#FBEEEF' : '#FBF1DE', border: '1px solid ' + (rouge ? 'rgba(155,44,44,.22)' : 'rgba(158,113,35,.25)') }}>{txt}</div>
  )

  return createPortal(
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex: 250, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16, fontFamily: "'Inter',-apple-system,system-ui,sans-serif", color: '#1D1D1F', WebkitFontSmoothing: 'antialiased' }}>
      <div onClick={() => { if (!enCours.current) onClose() }} style={{ position: 'absolute', inset: 0, background: 'rgba(60,60,67,.5)', backdropFilter: 'blur(3px)' }} />
      <div style={{ position: 'relative', width: 'min(1500px, 97vw)', maxHeight: '94vh', overflowY: 'auto', background: '#FFFFFF', borderRadius: 16, padding: '20px 22px 18px', boxShadow: '0 24px 60px rgba(0,0,0,.28)', boxSizing: 'border-box' }}>
        <button onClick={() => { if (!enCours.current) onClose() }} aria-label="Fermer" style={{ position: 'absolute', top: 12, right: 14, width: 32, height: 32, borderRadius: '50%', border: 'none', background: 'transparent', color: MUT, fontSize: 22, lineHeight: 1, cursor: 'pointer' }}>×</button>
        <div style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: MUT, fontWeight: 600, marginBottom: 4 }}>{renvoi ? "Renvoyer l'étape 1" : 'Premier e-mail de contact'} · aperçu avant l'envoi</div>
        {renvoi ? (
          <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginBottom: 12, paddingRight: 30 }}>
            <span style={{ fontSize: '18px', fontWeight: 600 }}>Renvoyer l'e-mail de l'étape 1</span>
            <select value={lieu} onChange={(e) => setLieu(e.target.value)} disabled={!!envoi || termine} aria-label="Lieu"
              title="Les dossiers ouverts de ce lieu"
              style={{ flex: '0 1 320px', minWidth: 0, border: `1px solid ${lieu ? ACCENT : 'rgba(60,60,67,.16)'}`, background: '#fff', color: '#1D1D1F', borderRadius: 8, padding: '6px 10px', fontSize: '13px', fontFamily: 'inherit', cursor: 'pointer' }}>
              <option value="">📍 Tous les lieux ({renvoi.tous.length})</option>
              {lieux.map((l) => <option key={l.k} value={l.k}>{l.label} ({l.n})</option>)}
            </select>
          </div>
        ) : (
          <div style={{ fontSize: '18px', fontWeight: 600, marginBottom: 12, paddingRight: 30 }}>Envoyer le 1er e-mail à {liste.length} candidat{liste.length > 1 ? 's' : ''} qui n'ont rien reçu</div>
        )}

        {smtpKo && alerte(<>L'e-mail n'est pas connecté (Paramètres → Intégrations → E-mail) : <b>rien ne peut partir</b> tant qu'il ne l'est pas.</>, true)}
        {nonTraduits.length > 0 && alerte(<>
          Pas de traduction en {[...new Set(nonTraduits.map((c) => NOM_LANGUE[langDe(c)] ?? langDe(c)))].join(' et ')} : <b>{nonTraduits.map((c) => c.name).join(', ')}</b> ne recevr{nonTraduits.length > 1 ? 'ont' : 'a'} rien.
          À ajouter : étape 1 → « 🌐 Traductions », puis rouvrir cette fenêtre.
        </>)}
        {sansAdresse.length > 0 && alerte(<>{sansAdresse.length} sans adresse e-mail, rien ne peut leur partir : <b>{sansAdresse.map((c) => c.name).join(', ')}</b>.</>)}
        {erreur && alerte(erreur, true)}
        {termine && (
          <div style={{ fontSize: '13px', lineHeight: 1.5, borderRadius: 10, padding: '10px 12px', marginBottom: 10, background: '#E7F2EA', color: '#1A6629', border: '1px solid rgba(26,102,41,.2)' }}>
            <b>{n('envoye')} envoyé{n('envoye') > 1 ? 's' : ''}</b>
            {n('echec') > 0 && <> · <span style={{ color: '#9B2C2C' }}>{n('echec')} échec{n('echec') > 1 ? 's' : ''} (raison sur la ligne)</span></>}
            {n('deja') > 0 && <> · {n('deja')} avai{n('deja') > 1 ? 'en' : ''}t déjà reçu un e-mail entre-temps</>}
            {n('recent') > 0 && <> · {n('recent')} avai{n('recent') > 1 ? 'en' : ''}t reçu un e-mail il y a moins de 24 h</>}
            {n('non_traduit') > 0 && <> · {n('non_traduit')} sans traduction</>}
            {n('arrete') + n('introuvable') + n('adresse_invalide') > 0 && <> · {n('arrete') + n('introuvable') + n('adresse_invalide')} non envoyé{n('arrete') + n('introuvable') + n('adresse_invalide') > 1 ? 's' : ''} (voir la ligne)</>}
            {colSms && <> · 💬 {smsPartis} SMS parti{smsPartis > 1 ? 's' : ''}{smsRates.length > 0 && <span style={{ color: '#8A5A12' }}> — {smsRates.length} sans SMS (raison sur la ligne)</span>}</>}
          </div>
        )}

        <div style={{ display: 'flex', gap: 16, flexWrap: 'wrap', alignItems: 'flex-start' }}>
          {/* Destinataires : colonnes FIXES (case · nom · langue · état). */}
          <div style={{ flex: colSms ? '0 1 460px' : '0 1 310px', minWidth: 0, maxWidth: '100%' }}>
            {smsPret && (
              <label style={{ display: 'flex', alignItems: 'center', gap: 8, background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 10, padding: '8px 10px', marginBottom: 8, fontSize: '12.5px', cursor: envoi || termine ? 'default' : 'pointer' }}
                title="Après chaque e-mail parti : « Bonjour {prénom}, je viens de vous envoyer un e-mail… », dans sa langue, signé de votre prénom. Copie complète au numéro de supervision.">
                <input type="checkbox" checked={avecSms} disabled={!!envoi || termine} onChange={(e) => setAvecSms(e.target.checked)} style={{ width: 16, height: 16, margin: 0, accentColor: ACCENT, flex: '0 0 auto' }} />
                <b style={{ whiteSpace: 'nowrap' }}>+ SMS « je viens de vous envoyer un e-mail »</b>
                {avecSms && <span style={{ marginLeft: 'auto', color: MUT, whiteSpace: 'nowrap' }}>{nSms} sur {choisis.length}</span>}
              </label>
            )}
            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 8, marginBottom: 6, flexWrap: 'wrap' }}>
              <span style={{ fontSize: '12px', color: '#5A5A5F', fontWeight: 600 }}>{choisis.length} coché{choisis.length > 1 ? 's' : ''} sur {liste.length}</span>
              {!termine && !envoi && (
                <span style={{ display: 'inline-flex', gap: 10 }}>
                  {renvoi && <button type="button" onClick={() => setCoches(new Set(liste.filter((c) => !raisons.has(cle(c))).map(cle)))} style={lien}
                    title="Encore à l'étape 1, questionnaire pas rempli, aucun e-mail depuis 7 jours, adresse qui n'est pas revenue">Les proposés</button>}
                  <button type="button" onClick={() => setCoches(new Set(liste.filter((c) => !sansTraduction(c)).map(cle)))} style={lien}>Tout cocher</button>
                  <button type="button" onClick={() => setCoches(new Set())} style={lien}>Tout décocher</button>
                </span>
              )}
            </div>
            {liste.length > 8 && (
              <input value={cherche} onChange={(e) => setCherche(e.target.value)} placeholder="Chercher un nom…" aria-label="Chercher un destinataire"
                style={{ width: '100%', boxSizing: 'border-box', border: '1px solid rgba(60,60,67,.16)', borderRadius: 8, padding: '6px 10px', fontSize: '12.5px', fontFamily: 'inherit', marginBottom: 6, background: '#fff' }} />
            )}
            <div style={{ border: `1px solid ${LIGNE}`, borderRadius: 12, background: '#fff', maxHeight: '52vh', overflowY: 'auto' }}>
              {liste.length === 0 && <div style={{ padding: '12px', fontSize: '12.5px', color: MUT }}>Aucun dossier ouvert avec une adresse e-mail ici.</div>}
              {affichees.map((c) => {
                const k = cle(c)
                const r = resultats[k]
                const bloque = sansTraduction(c)
                const pm = c.premierMail
                return (
                  <div key={k} className="crm-pmg-ligne" onClick={() => setVue(k)} role="button" tabIndex={0} onKeyDown={(e) => { if (e.key === 'Enter') setVue(k) }}
                    style={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', columnGap: 8, rowGap: 5, padding: '7px 10px', borderTop: `1px solid ${LIGNE}`, cursor: 'pointer', background: vue === k ? '#EDEDF2' : '#fff' }}>
                    <input type="checkbox" checked={coches.has(k) && !bloque} disabled={bloque || !!envoi || termine} onClick={(e) => e.stopPropagation()}
                      onChange={() => setCoches((s) => { const x = new Set(s); if (x.has(k)) x.delete(k); else x.add(k); return x })}
                      aria-label={`Envoyer à ${c.name}`} style={{ flex: '0 0 auto', width: 16, height: 16, margin: 0, accentColor: ACCENT }} />
                    <span className="crm-pmg-nom" style={{ flex: '1 1 0', minWidth: 0 }}>
                      <span style={{ display: 'block', fontSize: '12.5px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{c.name}</span>
                      <span style={{ display: 'block', fontSize: '11px', color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
                        {r?.erreur ? <span style={{ color: '#9B2C2C' }}>{r.erreur}</span>
                          : raisons.has(k) ? <span title={c.email ?? ''} style={{ color: '#8A5A12' }}>{raisons.get(k)}</span>
                          : <>{c.email}{importeEnSilence(c) ? ' · importé en silence' : ''}</>}
                      </span>
                    </span>
                    <span style={{ flex: '0 0 auto', width: 30, textAlign: 'center', fontSize: '10px', fontWeight: 600, color: '#5A5A5F', background: '#F2F2F7', borderRadius: 4, padding: '2px 0' }}>{langDe(c).toUpperCase()}</span>
                    {colSms && (() => {
                      // Colonne FIXE : le mobile où part le SMS, son résultat après l'envoi, ou la raison.
                      const rs = r?.sms
                      const v = rs ? (rs.statut === 'envoye' ? { ok: true, label: '✓ SMS parti', titre: 'SMS parti au ' + (rs.to ?? '') }
                          : { ok: false, label: ({ sans_mobile: '— sans mobile', fixe: '⚠ fixe', non_traduit: '⚠ SMS non traduit' } as Record<string, string>)[rs.statut] ?? '✗ SMS non parti', titre: raisonSmsPremier(rs) })
                        : r && r.statut !== 'envoye' ? { ok: false, label: '—', titre: "L'e-mail n'est pas parti : pas de SMS." }
                        : smsDe(c)
                      return (
                        // Décoché ou e-mail bloqué : pas d'e-mail, donc pas de SMS — la case s'efface.
                        <span className="crm-pmg-sms" style={{ flex: '0 0 auto', width: 124, opacity: !r && (bloque || !coches.has(k)) ? .4 : 1 }} title={v.titre}>
                          <span style={{ ...badge, background: v.ok ? '#E7F2EA' : v.label.startsWith('—') ? '#F2F2F7' : '#FBF1DE', color: v.ok ? '#1A6629' : v.label.startsWith('—') ? '#86868B' : '#8A5A12' }}>{v.label}</span>
                        </span>
                      )
                    })()}
                    <span style={{ flex: '0 0 auto', width: 84 }}>
                      {r ? <span title={r.erreur || undefined} style={{ ...badge, background: RESULTAT[r.statut].bg, color: RESULTAT[r.statut].fg }}>{RESULTAT[r.statut].label}</span>
                        : bloque ? <span style={{ ...badge, background: '#FBF1DE', color: '#8A5A12' }}>Pas traduit</span>
                        : pm?.statut === 'echec' ? <span title={pm.motif} style={{ ...badge, background: '#FBEEEF', color: '#9B2C2C' }}>✗ Échec</span>
                        : renvoi && pm?.statut === 'recu' ? <span title={pm.dernier ? 'Dernier e-mail le ' + jjmm(pm.dernier) : undefined} style={{ ...badge, background: '#E7F2EA', color: '#1A6629' }}>📝 Reçu</span>
                        : renvoi && pm?.statut === 'parti' ? <span title="Dernier e-mail parti" style={{ ...badge, background: '#F2F2F7', color: '#5A5A5F' }}>✓ {jjmm(pm.dernier || pm.at || '')}</span>
                        : renvoi && pm?.statut === 'revenu' ? <span title={pm.motif} style={{ ...badge, background: '#FBEEEF', color: '#9B2C2C' }}>↩ Revenu</span>
                        : <span style={{ ...badge, background: '#fff', color: ACCENT, border: '1px solid #E5C9C9' }}>✉ Jamais</span>}
                    </span>
                    {(() => {
                      // Ses réponses au formulaire Meta : trois colonnes fixes, alignées d'une ligne à l'autre.
                      const m = meta.get(k)
                      if (!m || !(m.d || m.i || m.m || m.brut.d || m.brut.i || m.brut.m)) return null
                      const col = (code: string, table: Record<string, [string, string, string]>, b: [string, string] | undefined, w: number) => {
                        const t = code ? table[code] : undefined
                        const v = t ?? (b ? [valeurMeta(b[1]), '#F2F2F7', '#5A5A5F'] as const : null)
                        return (
                          <span style={{ flex: '0 0 auto', width: w }} title={b ? `${b[0]} : ${valeurMeta(b[1])}` : undefined}>
                            {v && <span style={{ ...badge, background: v[1], color: v[2] }}>{v[0]}</span>}
                          </span>
                        )
                      }
                      return (
                        <div className="crm-pmg-meta" title={`Formulaire ${m.form ? `« ${m.form} »` : 'Facebook / Instagram'}${m.at ? ` — rempli le ${jjmm(m.at)}` : ''}`}
                          style={{ flex: '0 0 100%', display: 'flex', gap: 6, paddingLeft: 24, boxSizing: 'border-box', minWidth: 0 }}>
                          {col(m.d, DEMARCHE, m.brut.d, 118)}
                          {col(m.i, INVESTIR, m.brut.i, 140)}
                          {col(m.m, MOTIVATION, m.brut.m, 128)}
                        </div>
                      )
                    })()}
                  </div>
                )
              })}
            </div>
          </div>

          {/* L'e-mail du candidat choisi, tel qu'il partira. */}
          <div style={{ flex: '1 1 400px', minWidth: 0, maxWidth: '100%' }}>
            {!d && <div style={{ fontSize: '13px', color: MUT, padding: '24px 0' }}>Composition de l'e-mail…</div>}
            {d && !d.ok && alerte(<>L'aperçu n'a pas pu être composé : {d.error || 'erreur inconnue'}.</>, true)}
            {d?.ok && (
              <>
                <div title="Lien du questionnaire montré en exemple : le sien, personnel, est créé à l'envoi." style={{ fontSize: '11.5px', color: MUT, marginBottom: 6 }}>
                  E-mail de <b style={{ color: '#5A5A5F' }}>{d.exemple?.nom}</b> — en {NOM_LANGUE[d.lang ?? 'fr'] ?? d.lang}
                  {d.traduit === false && d.lang !== 'fr' && <span style={{ color: '#9B2C2C', fontWeight: 600 }}> · traduction manquante, il ne partira pas</span>}
                </div>
                {d.etape === false && alerte(<>L'étape 1 n'a <b>pas de modèle d'e-mail</b> : c'est l'ancien accusé générique qui part, sans annexe.</>)}
                {(d.manque ?? []).length > 0 && alerte(<>Ne partirai{(d.manque ?? []).length > 1 ? 'en' : ''}t pas : {(d.manque ?? []).join(', ')}.</>, true)}
                <div style={{ border: `1px solid rgba(60,60,67,.12)`, borderRadius: 12, overflow: 'hidden', background: '#fff' }}>
                  <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '9px 12px', borderBottom: `1px solid ${LIGNE}`, background: '#F8F8FA' }}>
                    <span style={{ fontSize: '11px', color: MUT, flex: '0 0 auto' }}>Objet</span>
                    <span style={{ fontSize: '13px', fontWeight: 600, flex: 1, minWidth: 0 }}>{d.subject}</span>
                    <span style={{ display: 'inline-flex', flex: '0 0 auto', border: '1px solid rgba(60,60,67,.14)', borderRadius: 6, overflow: 'hidden' }}>
                      {([[true, 'Rendu'], [false, 'Texte']] as const).map(([v, l]) => (
                        <button key={l} type="button" onClick={() => setRendu(v)} disabled={v && !d.html}
                          style={{ border: 'none', background: rendu === v ? ACCENT : '#fff', color: rendu === v ? '#fff' : '#5A5A5F', padding: '4px 11px', fontSize: '11.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>{l}</button>
                      ))}
                    </span>
                  </div>
                  {rendu && d.html
                    ? <iframe title="aperçu-premier-mail" srcDoc={apercuEtroit(d.html)} sandbox="" style={{ width: '100%', height: '42vh', border: 'none', display: 'block', background: '#fff' }} />
                    : <pre style={{ margin: 0, padding: '12px 14px', whiteSpace: 'pre-wrap', fontFamily: 'inherit', fontSize: '12.5px', lineHeight: 1.6, maxHeight: '42vh', overflowY: 'auto' }}>{d.text}</pre>}
                </div>
                {colSms && d.sms && (
                  d.sms.statut === 'pret' && d.sms.texte
                    ? (() => {
                        const k = coutSms(d.sms.texte)
                        return (
                          <div style={{ marginTop: 10, border: `1px solid rgba(60,60,67,.12)`, borderRadius: 12, background: '#fff', padding: '9px 12px' }}>
                            <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 7, fontSize: '12px', fontWeight: 600 }}>
                              💬 SMS · {lisible(d.sms.to ?? '')}
                              <span style={{ marginLeft: 'auto', ...badge, width: 64, background: k.parts > 1 ? '#FBF1DE' : '#E7F2EA', color: k.parts > 1 ? '#8A5A12' : '#1A6629' }}>{k.parts} SMS</span>
                            </div>
                            <div style={{ background: '#E9E9EE', borderRadius: 14, padding: '8px 12px', fontSize: '13px', lineHeight: 1.45 }}>{d.sms.texte}</div>
                            {d.sms.copie && <div style={{ fontSize: '11px', color: MUT, marginTop: 6 }}>Copie à {lisible(d.sms.copie)}</div>}
                          </div>
                        )
                      })()
                    : alerte(<>Pas de SMS pour {d.exemple?.nom} : {raisonSmsPremier(d.sms)}.</>)
                )}
                <div style={{ marginTop: 8, display: 'flex', flexDirection: 'column', gap: 5 }}>
                  {(d.annexes ?? []).length === 0 && <span style={{ fontSize: '12px', color: '#5A5A5F' }}>Aucune pièce jointe.</span>}
                  {(d.annexes ?? []).map((a, i) => (
                    <div key={a.key || i} style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                      {a.key
                        ? <button type="button" onClick={() => setOnglet('pj:' + a.key)} title="L'afficher à droite" style={{ width: 82, flex: '0 0 auto', boxSizing: 'border-box', textAlign: 'center', border: '1px solid rgba(141,29,44,.3)', color: ongletVu === 'pj:' + a.key ? '#fff' : ACCENT, background: ongletVu === 'pj:' + a.key ? ACCENT : '#fff', borderRadius: 6, padding: '3px 0', fontSize: '11.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>👁 Voir</button>
                        : <span style={{ width: 82, flex: '0 0 auto' }} />}
                      <span style={{ fontSize: '12.5px', fontWeight: 600, wordBreak: 'break-word' }}>📄 {a.name}</span>
                      <span style={{ fontSize: '11px', color: MUT }}>{ko(a.size)}</span>
                      {a.repli && <span style={{ fontSize: '11px', fontWeight: 600, color: '#B4690E' }}>version française — pas de version en {NOM_LANGUE[d.lang ?? 'fr']}</span>}
                    </div>
                  ))}
                </div>
              </>
            )}
          </div>

          {/* Ce que le candidat OUVRIRA : ses pièces jointes et son questionnaire, dans sa langue. */}
          <div style={{ flex: '1 1 400px', minWidth: 0, maxWidth: '100%' }}>
            {d?.ok && (
              <Visionneuse pieces={annexes} formId={d.formId ?? 0} lang={(d.lang ?? 'fr') as Lang}
                prenom={(d.exemple?.nom ?? '').trim().split(/\s+/)[0] ?? ''} onglet={onglet} onOnglet={setOnglet} />
            )}
          </div>
        </div>

        <div style={{ display: 'flex', justifyContent: 'flex-end', alignItems: 'center', gap: 10, marginTop: 16, flexWrap: 'wrap' }}>
          {envoi && <span style={{ fontSize: '12.5px', color: '#5A5A5F', fontWeight: 600 }}>Envoi… {envoi.fait}/{envoi.total}</span>}
          <button type="button" onClick={onClose} disabled={!!envoi}
            style={{ border: '1px solid transparent', background: '#F2F2F7', color: '#1D1D1F', borderRadius: 9, padding: '9px 20px', fontSize: '13px', fontWeight: 600, cursor: envoi ? 'default' : 'pointer', fontFamily: 'inherit' }}>{termine ? 'Fermer' : 'Annuler'}</button>
          {!termine && (
            <button type="button" onClick={envoyer} disabled={!!envoi || !choisis.length || smtpKo}
              style={{ border: 'none', background: !!envoi || !choisis.length || smtpKo ? '#C9A9A9' : ACCENT, color: '#fff', borderRadius: 9, padding: '10px 22px', fontSize: '13px', fontWeight: 600, cursor: !!envoi || !choisis.length || smtpKo ? 'default' : 'pointer', fontFamily: 'inherit' }}>
              ✉ {renvoi ? 'Renvoyer' : 'Envoyer'} à {choisis.length}{colSms && nSms > 0 ? ` + ${nSms} SMS` : ''}
            </button>
          )}
        </div>
      </div>
    </div>,
    document.body
  )
}

/** « 2026-10-12 09:30:00 » → « 12/10 ». */
const jjmm = (d: string): string => { const m = /^\d{4}-(\d{2})-(\d{2})/.exec(d); return m ? `${m[2]}/${m[1]}` : '' }
const lien: React.CSSProperties = { border: 'none', background: 'none', padding: 0, color: ACCENT, fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }
const badge: React.CSSProperties = {
  display: 'inline-flex', alignItems: 'center', justifyContent: 'center', width: '100%', height: 20, boxSizing: 'border-box',
  borderRadius: 5, fontSize: '10.5px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', padding: '0 4px',
}
