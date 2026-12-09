import { useEffect, useRef, useState } from 'react'
import { addDays, check, creerPost, dLabel, etatFranchise, langues, lundi, media } from '../../lib/franchise/store'
import type { EtatFranchise, PostFranchise } from '../../lib/franchise/store'
import { demanderPropositions, ecouteAssistant, lireAssistant, lireAudit, photoDetouree, photoLocale, voixAssistant } from '../../lib/franchise/api'
import { adresseEspace } from '../../franchise/routes'
import AuditGoogle from './AuditGoogle'
import type { AuditGoogleData } from './AuditGoogle'
import EditionCm from './EditionCm'
import VisuelPost from './VisuelPost'
import type { VisuelHandle } from './VisuelPost'
import { corpsDe, detoureeCle, estFixe, initiale, photoModeDe, pourModele, produitDe, reglagesDe, texteComplet } from './saisie'
import type { Saisie } from './saisie'

/**
 * Le community manager de Troop dans « Créer un post » (04/12/2026) : il demande combien de posts et quels jours (le
 * calendrier des trois semaines, dans les règles du réseau), propose un post par jour (modèle du réseau, produit du
 * catalogue, offre, heure), qu'on modifie (dans sa carte, ou le pas-à-pas déjà rempli), remplace (« Autre idée ») ou retire, puis les
 * programme comme le pas-à-pas (`POST /franchise/posts`). Son portrait et son ton suivent son humeur, celle de la
 * semaine de la boutique ; on lui parle par écrit ou à la voix, et il parle.
 */

interface Humeur {
  n: number
  libelle: string
  mesure: boolean
}
interface Budget {
  mois: string
  budget: number
  depense: number
  pct: number
  epuise: boolean
}
interface JourCal {
  jour: string
  ouvert: boolean
  raison: string | null
  prevus: number
}
interface Calendrier {
  jours: JourCal[]
  places: Record<string, number>
  quota: number
  heureMin: string
  heureMax: string
}
interface EtatCm {
  disponible: boolean
  erreur?: string
  humeur?: Humeur
  portrait?: string | null
  phrase?: string
  budget?: Budget
  voix?: boolean
  calendrier: Calendrier
  postsMax: number
}
export interface PropositionCm {
  jour: string
  heure: string
  modele: string
  modeleNom: string
  produit: string | null
  remise: number | null
  offre: string | null
  prixPromo: number | null
  du: string | null
  au: string | null
  phrase: string | null
  idee: string
  titre?: string
  texte?: string
  erreurs: string[]
}
interface ReponseCm {
  phrase: string
  propositions: PropositionCm[]
  humeur: Humeur
  portrait: string | null
  budget: Budget
}
interface Carte {
  prop: PropositionCm
  saisie: Saisie
  modifiee: boolean
  post?: PostFranchise
  erreur?: string
}
type Phase = 'questions' | 'propositions' | 'programmes'

const message = (e: unknown) => (e instanceof Error ? e.message : String(e)) || 'erreur'
const euros = (n: number) => `${Math.round(n)} €`
const JOURS_COURTS = ['lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.']
const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']

/** La saisie du pas-à-pas pour une proposition : le modèle, puis ce que le community manager a choisi. */
function saisieDe(etat: EtatFranchise, p: PropositionCm): Saisie | null {
  const t = etat.templates.find((x) => x.id === p.modele)
  if (!t) return null
  const base: Saisie = { ...initiale(etat), ...pourModele(t, etat) }
  return {
    ...base,
    product: p.produit,
    discount: p.remise ?? base.discount,
    offer: p.offre ?? base.offer,
    promoPrice: p.prixPromo != null ? p.prixPromo.toFixed(2).replace('.', ',') : '',
    from: p.du || p.jour,
    to: p.au || p.jour,
    free: p.phrase || '',
    date: p.jour,
    time: p.heure,
    wz: t.product === 'choix' || (t.promo?.kind || 'aucune') !== 'aucune' ? 'offre' : 'texte',
  }
}
/** Une carte, dans la forme que le module renvoie au community manager (ce qu'il a proposé, ou ce que le gérant en a fait). */
function versCm(c: Carte): PropositionCm {
  const s = c.saisie
  const prix = Number(String(s.promoPrice || '').replace(',', '.'))
  return {
    ...c.prop,
    jour: s.date,
    heure: s.time,
    modele: s.tpl || c.prop.modele,
    produit: s.product,
    remise: c.prop.remise != null ? s.discount : null,
    offre: c.prop.offre != null ? s.offer : null,
    prixPromo: prix > 0 ? prix : null,
    du: c.prop.du != null ? s.from : null,
    au: c.prop.au != null ? s.to : null,
    phrase: s.free || null,
  }
}

export interface AssistantCMProps {
  etat: EtatFranchise
  /** Les photos du webshop déjà rapatriées (adresse → data:), partagées avec le pas-à-pas. */
  ws: Record<string, string>
  poserPhoto: (src: string, data: string) => void
  /** « Tout modifier pas à pas » : le pas-à-pas s'ouvre sur cette saisie ; `rendre` y revient avec la saisie changée. */
  onModifier: (s: Saisie, rendre: (s: Saisie) => void) => void
  onPasAPas: () => void
  onCalendrier: () => void
  /** Venu du calendrier (le « + » d'un jour) : ce jour coché d'office, s'il est ouvert. */
  jourVoulu?: string | null
  /** Venu d'un modèle ou d'une promotion : l'idée déjà écrite. */
  ideeVoulue?: string
  /** « Répondre » de l'audit Google : l'écran des avis Google à traiter. Sans elle, on y va par l'adresse de l'espace. */
  onAvisGoogle?: () => void
}

export default function AssistantCM({ etat, ws, poserPhoto, onModifier, onPasAPas, onCalendrier, jourVoulu, ideeVoulue, onAvisGoogle }: AssistantCMProps) {
  const [cm, setCm] = useState<EtatCm | null>(null)
  const [lecture, setLecture] = useState(true)
  const [n, setN] = useState(3)
  const [jours, setJours] = useState<string[]>([])
  const [idee, setIdee] = useState(ideeVoulue ?? '')
  const [phase, setPhase] = useState<Phase>('questions')
  const [cartes, setCartes] = useState<Carte[]>([])
  const [busy, setBusy] = useState<string | null>(null)
  const [erreur, setErreur] = useState('')
  const [dire, setDire] = useState('')
  /** L'audit Google : sa dernière lecture, et s'il remplace les questions / propositions dans la colonne. */
  const [audit, setAudit] = useState<AuditGoogleData | null>(null)
  const [auditOuvert, setAuditOuvert] = useState(false)
  const [ecoute, setEcoute] = useState(false)
  const [parle, setParle] = useState(false)
  /** Le jour de la carte qu'on modifie (son éditeur s'ouvre dans la carte). */
  const [edite, setEdite] = useState<string | null>(null)
  const refs = useRef<Record<string, VisuelHandle | null>>({})
  const rec = useRef<MediaRecorder | null>(null)
  const L = langues(etat)[0]

  const relireCm = () =>
    lireAssistant<EtatCm>()
      .then((x) => {
        setCm(x)
        // Le jour demandé par le calendrier, coché d'office s'il est ouvert à la publication.
        if (jourVoulu && (x.calendrier?.jours || []).some((j) => j.jour === jourVoulu && j.ouvert) && (x.calendrier?.places?.[lundi(jourVoulu)] || 0) > 0)
          setJours((l) => (l.length ? l : [jourVoulu]))
      })
      .catch((e) => setCm({ disponible: false, erreur: message(e), calendrier: { jours: [], places: {}, quota: 0, heureMin: '', heureMax: '' }, postsMax: 9 }))
      .finally(() => setLecture(false))
  useEffect(() => {
    void relireCm()
  }, [])

  // Les photos du webshop des produits proposés, rapatriées pour que leurs visuels se dessinent et s'exportent, et leur
  // version détourée (par défaut sur le visuel ; '' si le détourage n'est pas possible).
  const photos = cartes.map((c) => produitDe(etat, c.saisie)?.photo || '').filter(Boolean)
  const aCharger = photos.filter((src) => !ws[src])
  const aDetourer = photos.filter((src) => ws[detoureeCle(src)] === undefined)
  useEffect(() => {
    aCharger.forEach((src) => {
      photoLocale(src)
        .then((d) => poserPhoto(src, d))
        .catch(() => {})
    })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [aCharger.join('|')])
  useEffect(() => {
    aDetourer.forEach((src) => void photoDetouree(src).then((d) => poserPhoto(detoureeCle(src), d)))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [aDetourer.join('|')])

  if (lecture) return <p className="muted">Trooper arrive…</p>
  const cal = cm?.calendrier
  const humeur = cm?.humeur
  const budget = cm?.budget
  const epuise = !!budget?.epuise
  const indispo = !cm?.disponible

  // ----- Le calendrier : jours choisis, places par semaine -----
  const ouverts = new Set((cal?.jours || []).filter((j) => j.ouvert).map((j) => j.jour))
  const parSemaine = (liste: string[]) => liste.reduce<Record<string, number>>((m, j) => ({ ...m, [lundi(j)]: (m[lundi(j)] || 0) + 1 }), {})
  const choisisSem = parSemaine(jours)
  const placesTotal = Object.values(cal?.places || {}).reduce((a, b) => a + b, 0)
  const nMax = Math.max(1, Math.min(cm?.postsMax || 9, placesTotal || 1))
  const basculer = (j: string) => {
    setErreur('')
    if (jours.includes(j)) return setJours(jours.filter((x) => x !== j))
    if (!ouverts.has(j) || jours.length >= n || (choisisSem[lundi(j)] || 0) >= (cal?.places[lundi(j)] || 0)) return
    setJours([...jours, j].sort())
  }

  // ----- Ses propositions -----
  const recevoir = (r: ReponseCm, remplacer?: string) => {
    setCm((x) => (x ? { ...x, phrase: r.phrase, humeur: r.humeur, portrait: r.portrait ?? x.portrait, budget: r.budget } : x))
    const neuves: Carte[] = []
    for (const p of r.propositions || []) {
      const s = saisieDe(etat, p)
      if (s) neuves.push({ prop: p, saisie: s, modifiee: false })
    }
    if (remplacer) setCartes((cs) => cs.map((c) => (c.saisie.date === remplacer ? (neuves.find((x) => x.saisie.date === remplacer) ?? c) : c)))
    else setCartes(neuves)
  }
  const demander = async (corps: object, quoi: string, remplacer?: string) => {
    setBusy(quoi)
    setErreur('')
    try {
      const r = await demanderPropositions<ReponseCm>(corps)
      setEdite(null)
      recevoir(r, remplacer)
      setPhase('propositions')
    } catch (e) {
      setErreur(message(e))
    } finally {
      setBusy(null)
    }
  }
  const proposer = () => void demander({ genre: 'proposer', jours, idee }, 'proposer')
  const autreIdee = (jour: string) => void demander({ genre: 'autre', jour, propositions: cartes.map(versCm) }, `autre:${jour}`, jour)
  const envoyer = () => {
    const m = dire.trim()
    if (!m) return
    if (phase !== 'propositions' || !cartes.length) {
      // Avant ses propositions, ce qu'on lui dit est l'idée.
      setIdee(m)
      setDire('')
      return
    }
    setDire('')
    void demander({ genre: 'message', message: m, propositions: cartes.map(versCm) }, 'message')
  }

  // ----- L'audit Google -----
  const ouvrirAudit = async (relire: boolean) => {
    setBusy('audit')
    setErreur('')
    try {
      const a = await lireAudit<AuditGoogleData>(relire)
      setAudit(a)
      setAuditOuvert(true)
      setCm((x) => (x ? { ...x, phrase: a.phrases.phrase, humeur: a.humeur ?? x.humeur, portrait: a.portrait ?? x.portrait, budget: a.budget ?? x.budget } : x))
    } catch (e) {
      setErreur(message(e))
    } finally {
      setBusy(null)
    }
  }

  // ----- Programmer, comme le pas-à-pas -----
  async function programmer() {
    setEdite(null)
    setBusy('programmer')
    setErreur('')
    let suite = [...cartes]
    for (let i = 0; i < suite.length; i++) {
      const c = suite[i]
      if (c.post) continue
      const e = etatFranchise() ?? etat
      const t = e.templates.find((x) => x.id === c.saisie.tpl) ?? null
      try {
        if (!t) throw new Error('Ce modèle n’est plus ouvert.')
        const b = corpsDe(e, t, c.saisie)
        const errs = check(e, b)
        if (errs.length) throw new Error(errs.join(' '))
        if (!estFixe(t)) {
          const prod = produitDe(e, c.saisie)
          const mode = photoModeDe(t, c.saisie, prod, ws)
          if ((mode === 'webshop' || mode === 'detouree') && prod?.photo && !ws[prod.photo]) {
            poserPhoto(prod.photo, await photoLocale(prod.photo))
            await new Promise((ok) => setTimeout(ok, 400))
          }
          if (mode === 'detouree' && prod?.photo && ws[detoureeCle(prod.photo)] === undefined) {
            poserPhoto(detoureeCle(prod.photo), await photoDetouree(prod.photo))
            await new Promise((ok) => setTimeout(ok, 400))
          }
          const h = refs.current[c.saisie.date]
          if (!h) throw new Error('Le visuel n’est pas prêt : recommencez dans une seconde.')
          b.visual = await h.toImage({ jpeg: true, quality: 0.9 })
        }
        suite[i] = { ...c, post: await creerPost(b), erreur: undefined }
      } catch (x) {
        suite[i] = { ...c, erreur: message(x) }
      }
      suite = [...suite]
      setCartes(suite)
    }
    setBusy(null)
    if (suite.every((c) => c.post)) {
      setPhase('programmes')
      void relireCm()
    }
  }

  // ----- Sa voix, la dictée -----
  async function ecouter() {
    if (parle) return
    setParle(true)
    try {
      const { audio } = await voixAssistant()
      const a = new Audio(`data:audio/mpeg;base64,${audio}`)
      a.onended = () => setParle(false)
      a.onerror = () => setParle(false)
      await a.play()
    } catch (e) {
      setParle(false)
      setErreur(message(e))
    }
  }
  async function dicter() {
    if (ecoute) {
      rec.current?.stop()
      return
    }
    try {
      const flux = await navigator.mediaDevices.getUserMedia({ audio: true })
      const r = new MediaRecorder(flux)
      const morceaux: Blob[] = []
      r.ondataavailable = (ev) => morceaux.push(ev.data)
      r.onstop = () => {
        flux.getTracks().forEach((x) => x.stop())
        setEcoute(false)
        const blob = new Blob(morceaux, { type: r.mimeType || 'audio/webm' })
        const rd = new FileReader()
        rd.onload = () => {
          const b64 = String(rd.result).replace(/^data:[^,]*,/, '')
          ecouteAssistant(b64, blob.type)
            .then((x) => setDire((d) => `${d ? `${d} ` : ''}${x.texte}`.trim()))
            .catch((e) => setErreur(message(e)))
        }
        rd.readAsDataURL(blob)
      }
      rec.current = r
      r.start()
      setEcoute(true)
      setTimeout(() => r.state === 'recording' && r.stop(), 60000)
    } catch (e) {
      setErreur(`Micro indisponible : ${message(e)}`)
    }
  }

  // ----- Le panneau du community manager -----
  const h = humeur?.n ?? 3
  const bulle = busy === 'audit' ? 'Je relis ta fiche Google…' : busy === 'proposer' || busy === 'message' ? 'Je regarde ta boutique et je prépare…' : busy?.startsWith('autre:') ? 'Une autre idée, je cherche…' : cm?.phrase || ''
  const panneau = (
    <aside className="card fcm__cm">
      {cm?.portrait ? <img className="fcm__portrait" src={cm.portrait} alt="" /> : null}
      <span className="fcm__qui">Trooper · community manager</span>
      {humeur ? (
        <span
          className={`fcm__humeur is-h${h}`}
          title="Son humeur suit la semaine de la boutique : posts publiés sur le quota, commentaires et avis à traiter, retards, note Google. Son ton suit son humeur."
        >
          {humeur.libelle || `H${h}`}
          {humeur.mesure ? '' : ' · pas encore de mesure'}
        </span>
      ) : null}
      {indispo ? (
        <p className="fcm__bulle">Je ne suis pas joignable pour l’instant. Le pas-à-pas reste ouvert.</p>
      ) : (
        <p className={`fcm__bulle${busy && busy !== 'programmer' ? ' is-calcul' : ''}`}>{bulle}</p>
      )}
      {!indispo && !epuise ? (
        <div className="fcm__dire">
          <input
            className="fpub__champ"
            value={dire}
            onChange={(e) => setDire(e.target.value)}
            onKeyDown={(e) => e.key === 'Enter' && envoyer()}
            placeholder={phase === 'propositions' ? 'Réponds-lui…' : 'Une idée ? Dis-la-lui…'}
          />
          <button type="button" className={`btn btn--sm${ecoute ? ' is-on' : ''}`} title={ecoute ? 'Arrêter et écrire ce que j’ai dit' : 'Dicter'} onClick={() => void dicter()}>
            {ecoute ? 'Stop' : 'Micro'}
          </button>
          <button type="button" className="btn btn--sm" disabled={!dire.trim() || !!busy} onClick={envoyer}>
            Envoyer
          </button>
        </div>
      ) : null}
      {!indispo ? (
        <button type="button" className="btn btn--sm" disabled={!!busy} onClick={() => void ouvrirAudit(false)}>
          Audit Google
        </button>
      ) : null}
      <div className="fcm__pied">
        {cm?.voix && !indispo ? (
          <button type="button" className="btn btn--sm btn--ghost" disabled={parle || !cm.phrase} onClick={() => void ecouter()}>
            {parle ? 'Il parle…' : 'Écouter'}
          </button>
        ) : (
          <span />
        )}
        {budget ? (
          <span className="fcm__budget" title="Ce que Trooper a coûté ce mois-ci pour ta boutique, sur son budget du mois. Au-delà, il revient le 1er ; le pas-à-pas reste ouvert.">
            <span>
              Budget du mois : {euros(budget.depense)} sur {euros(budget.budget)}
            </span>
            <span className={`fcm__jauge${epuise ? ' is-plein' : ''}`}>
              <i style={{ width: `${Math.min(100, budget.pct)}%` }} />
            </span>
          </span>
        ) : null}
      </div>
    </aside>
  )

  // ----- Les questions -----
  const debut = lundi(etat.today)
  const semaines = [0, 1, 2, 3].map((k) => Array.from({ length: 7 }, (_, i) => addDays(debut, k * 7 + i)))
  const dansFenetre = new Set((cal?.jours || []).map((j) => j.jour))
  const infoJour = Object.fromEntries((cal?.jours || []).map((j) => [j.jour, j]))
  const questions = (
    <>
      <section className="card fpub__bloc">
        <span className="fpub__etiquette">Combien de posts je te prépare ?</span>
        <div className="fpub__puces">
          {Array.from({ length: cm?.postsMax || 9 }, (_, i) => i + 1).map((k) => (
            <button
              key={k}
              type="button"
              className={`fpub__puce${k === n ? ' is-on' : ''}`}
              disabled={k > nMax}
              title={k > nMax ? 'Plus que les places du quota du réseau sur trois semaines' : undefined}
              onClick={() => {
                setN(k)
                if (jours.length > k) setJours(jours.slice(0, k))
              }}
            >
              {k}
            </button>
          ))}
        </div>
      </section>
      <section className="card fpub__bloc">
        <span className="fpub__etiquette" title={`Trois semaines au plus ; ${cal?.quota ?? 0} posts par semaine ; de ${cal?.heureMin} à ${cal?.heureMax}. L’heure, je la propose.`}>
          Pour quels jours ? Touche-les
        </span>
        <div className="fcm__cal">
          {JOURS_COURTS.map((j) => (
            <span key={j} className="fcm__cal-j">
              {j}
            </span>
          ))}
          {semaines.map((sem) => [
            <span key={`s${sem[0]}`} className="fcm__cal-sem">
              {sem[0] <= etat.today ? 'Cette semaine' : `Semaine du ${Number(sem[0].slice(8))} ${MOIS[Number(sem[0].slice(5, 7)) - 1]}`} · {choisisSem[sem[0]] || 0} sur {cal?.places[sem[0]] ?? 0}{' '}
              place{(cal?.places[sem[0]] ?? 0) > 1 ? 's' : ''}
            </span>,
            ...sem.map((j) => {
              if (!dansFenetre.has(j)) return <span key={j} className="fcm__cal-d is-hors" />
              const info = infoJour[j]
              const on = jours.includes(j)
              return (
                <button
                  key={j}
                  type="button"
                  className={`fcm__cal-d${on ? ' is-on' : ''}${info.ouvert ? '' : ' is-off'}${j === etat.today ? ' is-auj' : ''}`}
                  disabled={!info.ouvert}
                  title={info.ouvert ? (info.prevus ? `${info.prevus} déjà prévu${info.prevus > 1 ? 's' : ''} ce jour-là` : undefined) : String(info.raison || '')}
                  onClick={() => basculer(j)}
                >
                  <span>{Number(j.slice(8))}</span>
                  {info.prevus ? <i className="fcm__point" /> : null}
                </button>
              )
            }),
          ])}
        </div>
        <span className="muted fpub__petit">
          {jours.length} jour{jours.length > 1 ? 's' : ''} choisi{jours.length > 1 ? 's' : ''} sur {n}
        </span>
      </section>
      <section className="card fpub__bloc">
        <span className="fpub__etiquette">Une idée en tête ? (facultatif)</span>
        <input className="fpub__champ" value={idee} maxLength={500} onChange={(e) => setIdee(e.target.value)} placeholder="Une fête, un produit, une promo…" />
      </section>
      <div className="fpub__cta">
        <span className="muted fpub__petit">Rien n’est programmé avant que tu valides.</span>
        <button type="button" className={`btn btn--primary${busy === 'proposer' ? ' is-busy' : ''}`} disabled={jours.length !== n || !!busy || indispo || epuise} onClick={proposer}>
          {busy === 'proposer' ? 'Il prépare…' : `Prépare ${n > 1 ? `mes ${n} posts` : 'mon post'}`}
        </button>
      </div>
    </>
  )

  // ----- Ses propositions -----
  const aProgrammer = cartes.filter((c) => !c.post)
  const propositions = (
    <section className="card fpub__bloc">
      <div className="fpub__ligne-tete">
        <span className="fpub__etiquette">
          {phase === 'programmes' ? 'Programmés' : `Tes ${cartes.length} post${cartes.length > 1 ? 's' : ''} · à relire`}
        </span>
        {phase === 'propositions' ? (
          <button type="button" className="btn btn--sm btn--ghost" disabled={!!busy} onClick={() => setPhase('questions')}>
            Changer le nombre ou les jours
          </button>
        ) : null}
      </div>
      {!cartes.length ? <span className="muted">Aucune proposition : dis-lui ce que tu veux, ou change les jours.</span> : null}
      <div className="fcm__cartes">
        {cartes.map((c) => {
          const t = etat.templates.find((x) => x.id === c.saisie.tpl)
          if (!t) return null
          const v = reglagesDe(etat, t, c.saisie, ws, L)
          const j = c.saisie.date
          const canaux = [c.saisie.fb ? 'Facebook' : '', c.saisie.ig ? 'Instagram' : ''].filter(Boolean).join(' + ')
          const autre = busy === `autre:${j}`
          const enEdition = edite === j && !c.post
          const changer = (patch: Partial<Saisie>) =>
            setCartes((cs) => cs.map((x) => (x.saisie.date === j ? { ...x, saisie: { ...x.saisie, ...patch }, modifiee: true, erreur: undefined } : x)))
          const visuel = estFixe(t) ? (
            <img className="fcm__fixe" src={media(t.visual?.media?.[0]?.src)} alt="" />
          ) : v ? (
            <VisuelPost
              ref={(x) => {
                refs.current[j] = x
              }}
              reglages={v}
            />
          ) : null
          return (
            <article key={j} className={`card fcm__carte${c.post ? ' is-fait' : ''}${enEdition ? ' is-edition' : ''}`}>
              <div className="fcm__carte-tete">
                <div>
                  <span className="fpub__fort">{dLabel(j)}</span>
                  <span className="muted fpub__petit">
                    {c.saisie.time} · {canaux || 'aucun canal'}
                  </span>
                </div>
                {c.post ? null : (
                  <button
                    type="button"
                    className="fcm__retirer"
                    title="Retirer ce post"
                    aria-label="Retirer ce post"
                    disabled={!!busy}
                    onClick={() => {
                      if (enEdition) setEdite(null)
                      setCartes((cs) => cs.filter((x) => x.saisie.date !== j))
                    }}
                  >
                    ×
                  </button>
                )}
              </div>
              <span className="muted fpub__petit" title={c.prop.idee || undefined}>
                Modèle « {t.name} »{c.modifiee ? ' · modifié' : ''}
              </span>
              {enEdition ? (
                <div className="fcm__edition-corps">
                  <div className="fcm__edition-apercu">
                    {visuel}
                    <p className="fcm__texte is-entier">{texteComplet(etat, t, c.saisie)}</p>
                  </div>
                  <EditionCm etat={etat} t={t} s={c.saisie} ws={ws} onChange={changer} />
                </div>
              ) : (
                <>
                  {visuel}
                  <p className="fcm__texte">{texteComplet(etat, t, c.saisie)}</p>
                </>
              )}
              {c.prop.erreurs.length && !c.modifiee ? <span className="fcm__ko">{c.prop.erreurs.join(' ')}</span> : null}
              {c.erreur ? <span className="fcm__ko">{c.erreur}</span> : null}
              {c.post ? (
                <span className="fpub__statut is-ok">{c.post.status === 'À valider' ? 'Envoyé au réseau' : 'Programmé'}</span>
              ) : enEdition ? (
                <div className="fcm__actions">
                  <button type="button" className="btn btn--sm btn--primary" onClick={() => setEdite(null)}>
                    OK
                  </button>
                  <button
                    type="button"
                    className="btn btn--sm btn--ghost"
                    title="Le modèle, le texte, le visuel en détail"
                    onClick={() => {
                      setEdite(null)
                      onModifier(c.saisie, (s) => setCartes((cs) => cs.map((x) => (x.saisie.date === j ? { ...x, saisie: s, modifiee: true, erreur: undefined } : x))))
                    }}
                  >
                    Tout modifier pas à pas
                  </button>
                </div>
              ) : (
                <div className="fcm__actions">
                  <button type="button" className="btn btn--sm" disabled={!!busy} onClick={() => setEdite(j)}>
                    Modifier
                  </button>
                  <button type="button" className={`btn btn--sm${autre ? ' is-busy' : ''}`} disabled={!!busy} onClick={() => autreIdee(j)}>
                    Autre idée
                  </button>
                </div>
              )}
            </article>
          )
        })}
      </div>
      {phase === 'programmes' ? (
        <div className="fpub__cta">
          <span className="muted fpub__petit">Dans le calendrier de la boutique, comme ceux faits à la main.</span>
          <span className="fpub__nav-boutons">
            <button
              type="button"
              className="btn btn--sm"
              onClick={() => {
                setCartes([])
                setJours([])
                setPhase('questions')
              }}
            >
              D’autres posts
            </button>
            <button type="button" className="btn btn--primary" onClick={onCalendrier}>
              Voir le calendrier
            </button>
          </span>
        </div>
      ) : (
        <div className="fpub__cta">
          <span className="muted fpub__petit">Chaque post suit les règles du réseau, comme un post fait pas à pas.</span>
          <button type="button" className={`btn btn--primary${busy === 'programmer' ? ' is-busy' : ''}`} disabled={!aProgrammer.length || !!busy} onClick={() => void programmer()}>
            {busy === 'programmer' ? 'Programmation…' : `Programmer ${aProgrammer.length > 1 ? `les ${aProgrammer.length} posts` : 'le post'}`}
          </button>
        </div>
      )}
    </section>
  )

  return (
    <div className="fpub__corps fcm">
      <div className="fpub__gauche">
        {erreur ? (
          <div className="fpub__erreurs" role="alert">
            <span>{erreur}</span>
          </div>
        ) : null}
        {indispo || epuise ? (
          <section className="card fpub__bloc">
            <span>{indispo ? `Trooper n’est pas joignable (${cm?.erreur || 'sans réponse'}).` : 'Son budget du mois pour ta boutique est épuisé : il revient le 1er.'}</span>
            <span>
              <button type="button" className="btn btn--sm" onClick={onPasAPas}>
                Faire mon post pas à pas
              </button>
            </span>
          </section>
        ) : null}
        {auditOuvert && audit ? (
          <AuditGoogle
            audit={audit}
            enCours={busy === 'audit'}
            onRevenir={() => setAuditOuvert(false)}
            onRelire={() => void ouvrirAudit(true)}
            onCreerPost={(i) => {
              setIdee(i)
              setAuditOuvert(false)
              setPhase('questions')
            }}
            onRepondre={() => (onAvisGoogle ? onAvisGoogle() : window.location.assign(adresseEspace('google', 'nonTraites=1')))}
          />
        ) : phase === 'questions' ? (
          questions
        ) : (
          propositions
        )}
      </div>
      {panneau}
    </div>
  )
}

