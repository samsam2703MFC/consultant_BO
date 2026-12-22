import { useEffect, useRef, useState } from 'react'
import type { ReactNode } from 'react'
import '../franchise/publier.css'
import './trooper-siege.css'
import { addDays } from '../../lib/social/format'
import { apiSiege } from '../../lib/social/api-trooper-siege'
import type { ApiEditeur, EtatEditeur, ProduitsSiege, PropositionSiege, PubEditeur, ReponseSiege, Reseaux } from '../../lib/social/api-trooper-siege'
import CarteSiege from './CarteSiege'
import type { Carte } from './CarteSiege'

/**
 * Trooper dans « Créer un post » du siège (17/12/2026, maquette docs/maquettes/trooper-siege-tous-magasins) : la structure
 * de « Créer un post » du franchisé (src/views/franchise/AssistantCM.tsx), pour tous les magasins à la fois. On choisit
 * les magasins (tous par défaut), le nombre de posts et les jours ; Trooper propose un post par jour ; chaque magasin le
 * reçoit dans la langue de sa Page, à son prix et avec son visuel (aperçu magasin par magasin). « Programmer » crée un
 * post par proposition sur les Pages des magasins, au calendrier du siège : ni quota ni validation.
 * Depuis le 17/12/2026 (maquette docs/maquettes/editeur-unique), chaque proposition est la carte du dashboard du magasin
 * (CarteSiege), dessinée par le même moteur : mise en page, fond, prix, promotion, phrase, produits.
 * Depuis le 17/12/2026 (maquette docs/maquettes/editeur-unique-magasin), c'est L'éditeur : le même pour le magasin
 * (`api` : src/lib/franchise/editeur.ts), bloqué sur le magasin de sa session et sa langue, sa Page Facebook seulement
 * (ni Instagram ni Page de la marque), avec les règles du réseau (quota, heures, « À valider ») et le dark post.
 */

export type PhaseSiege = 'questions' | 'propositions' | 'programmes'

const message = (e: unknown) => (e instanceof Error ? e.message : String(e)) || 'erreur'
const euros = (n: number) => `${Math.round(n)} €`
const JOURS_COURTS = ['lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.']
const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
const lundi = (j: string) => {
  const d = new Date(`${j}T12:00:00`)
  return addDays(j, -((d.getDay() + 6) % 7))
}
const pluriel = (n: number, mot: string) => `${n} ${mot}${n > 1 ? 's' : ''}`
/** « 07:00 » → « 7 h », « 20:30 » → « 20 h 30 ». */
const heureCourte = (h?: string) => (h ? `${Number(h.slice(0, 2))} h${h.slice(3, 5) !== '00' ? ` ${h.slice(3, 5)}` : ''}` : '')
const okDe = (p: PropositionSiege) => p.magasins.filter((m) => m.ok)
/**
 * Ce qu'un message demande pour Instagram (17/12/2026, Sam : « faire des posts spécifiquement pour Instagram, quand on
 * demande à l'agent ») : « instagram » ou « insta » l'allume ; avec lui, « carrousel », « annonce » ou « éditorial »
 * choisit le modèle (sans le mot Instagram, ces mots restent pour Facebook).
 */
export const igDemande = (m: string): { on: boolean; modele: string | null } => {
  const t = m.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
  if (!/\binsta(gram)?\b/.test(t)) return { on: false, modele: null }
  const modele = /carr?ou?sel/.test(t) ? 'carrousel' : /\b(annonce|aankondiging)\b/.test(t) ? 'annonce' : /\b(edito|editorial|plein cadre)\b/.test(t) ? 'edito' : null
  return { on: true, modele }
}
/** « Halle », « Halle et Corbais », « Halle, Corbais et Wavre ». */
const listeNoms = (l: string[]) => (l.length > 1 ? `${l.slice(0, -1).join(', ')} et ${l[l.length - 1]}` : (l[0] ?? ''))

export interface TrooperSiegeProps {
  phase: PhaseSiege
  onPhase: (p: PhaseSiege) => void
  /** Il y a des propositions (l'onglet « Ses propositions » s'ouvre). */
  onPropositions: (n: number) => void
  onCalendrier: () => void
  onMoiMeme: () => void
  /** Son API : le siège par défaut ; le magasin, bloqué sur sa session (src/lib/franchise/editeur.ts). */
  api?: ApiEditeur
  /** Venu d'un jour du calendrier (au magasin) : ce jour est coché s'il est ouvert. */
  jourVoulu?: string | null
  /** Une idée déjà écrite (un modèle, une promotion, l'audit Google). */
  ideeVoulue?: string
  /** Sous sa bulle, en plus (au magasin : « Audit Google »). */
  panneauEnPlus?: ReactNode
  /** À la place des questions et des cartes (au magasin : l'audit Google ouvert). */
  aLaPlace?: ReactNode
}

export default function TrooperSiege(props: TrooperSiegeProps) {
  const { phase, onPhase, onPropositions, onCalendrier, onMoiMeme, api = apiSiege, jourVoulu, ideeVoulue, panneauEnPlus, aLaPlace } = props
  const auMagasin = api.mode === 'magasin'
  const [cm, setCm] = useState<EtatEditeur | null>(null)
  const [lecture, setLecture] = useState(true)
  const [choisis, setChoisis] = useState<string[]>([])
  const [n, setN] = useState(3)
  const [jours, setJours] = useState<string[]>([])
  const [idee, setIdee] = useState(ideeVoulue ?? '')
  // Instagram (17/12/2026, maquette docs/maquettes/trooper-siege-instagram) : sur le compte de chaque magasin.
  // Au magasin : sa Page Facebook seulement (Sam, 17/12/2026 : « pas d'Instagram et de pages marque dans les modules de shop »).
  const [reseaux, setReseaux] = useState<Reseaux>(auMagasin ? { fb: true, ig: false } : { fb: true, ig: true })
  // Les budgets d'un dark post (au magasin), lus à la première carte.
  const [pub, setPub] = useState<PubEditeur | null>(null)
  const [cartes, setCartes] = useState<Carte[]>([])
  // Le catalogue commun aux magasins choisis, lu quand on ouvre « Les produits » d'une carte.
  const [catalogue, setCatalogue] = useState<{ cle: string; l: ProduitsSiege | null; erreur: string } | null>(null)
  // Le dernier dessin demandé par carte : une réponse plus ancienne est jetée.
  const seq = useRef<Record<string, number>>({})
  // Instagram demandé aux dessins (le siège seulement) : lu au moment du dessin, pas celui du rendu qui l'a lancé.
  const igDessin = useRef(false)
  const [busy, setBusy] = useState<string | null>(null)
  const [erreur, setErreur] = useState('')
  const [dire, setDire] = useState('')
  const [ecoute, setEcoute] = useState(false)
  const [parle, setParle] = useState(false)
  const rec = useRef<MediaRecorder | null>(null)

  const relire = () =>
    api
      .lire()
      .then((x) => {
        setCm(x)
        setChoisis((l) => (l.length ? l : x.magasins.filter((m) => m.facebook).map((m) => m.id)))
        if (jourVoulu && x.calendrier.jours.some((j) => j.jour === jourVoulu && j.ouvert)) setJours((l) => (l.length ? l : [jourVoulu]))
      })
      .catch((e) => setCm({ disponible: false, erreur: message(e), calendrier: { jours: [] }, magasins: [], postsMax: 9 }))
      .finally(() => setLecture(false))
  useEffect(() => {
    void relire()
  }, [])
  useEffect(() => onPropositions(cartes.length), [cartes.length])
  useEffect(() => {
    if (ideeVoulue) setIdee(ideeVoulue)
  }, [ideeVoulue])
  useEffect(() => {
    if (!api.pub || pub || !cartes.length) return
    api
      .pub()
      .then(setPub)
      .catch((e) => setPub({ ouvert: false, raison: message(e), options: [] }))
  }, [cartes.length])

  if (lecture) return <p className="muted">Trooper arrive…</p>
  const magasins = cm?.magasins ?? []
  const igUnique = !!cm?.instagramUnique
  const ig = reseaux.ig && !igUnique && !auMagasin
  igDessin.current = ig
  const magasin = cm?.magasin
  const aInsta = (id: string) => !!magasins.find((m) => m.id === id)?.instagram
  /** Les publications d'un magasin pour un post : Facebook, et Instagram s'il a son compte. */
  const canauxDe = (id: string) => (reseaux.fb ? 1 : 0) + (ig && aInsta(id) ? 1 : 0)
  const libelleReseaux = reseaux.fb && ig ? 'Facebook + Instagram' : ig ? 'Instagram' : 'Facebook'
  const budget = cm?.budget
  const epuise = !!budget?.epuise
  const indispo = !cm?.disponible

  // ----- Ses propositions -----
  /** Dessine le post d'une carte pour le magasin regardé (le même moteur que le dashboard) ; rien n'est créé. */
  const dessiner = (jour: string, prop: PropositionSiege, voir: string, avant?: PropositionSiege) => {
    const k = (seq.current[jour] ?? 0) + 1
    seq.current[jour] = k
    const sur = (f: (c: Carte) => Carte) => setCartes((cs) => cs.map((c) => (c.prop.jour === jour ? f(c) : c)))
    sur((c) => ({ ...c, prop, vu: voir || c.vu, charge: true, erreurDessin: undefined }))
    api
      .apercu(prop, prop.magasins.map((m) => m.id), voir, igDessin.current)
      .then((r) => {
        if (seq.current[jour] !== k) return
        sur((c) => ({
          ...c,
          prop: { ...r.proposition, heure: c.prop.heure },
          vu: r.voir ?? '',
          vue: { image: r.image, pages: r.pages, options: r.options, instagram: r.instagram ?? null, textes: r.textes ?? null, anime: r.anime ?? null, langues: r.langues ?? [] },
          charge: false,
        }))
      })
      .catch((e) => {
        if (seq.current[jour] !== k) return
        sur((c) => ({ ...c, prop: avant ?? c.prop, charge: false, erreurDessin: message(e) }))
      })
  }
  const recevoir = (r: ReponseSiege, remplacer?: string, envoyees?: PropositionSiege[]) => {
    setCm((x) => (x ? { ...x, phrase: r.phrase, humeur: r.humeur, portrait: r.portrait ?? x.portrait, budget: r.budget } : x))
    // Le modèle Instagram choisi reste ; les textes retouchés aussi tant que le produit ne change pas.
    const avant = Object.fromEntries((envoyees ?? cartes.map((c) => c.prop)).map((p) => [p.jour, p]))
    const garderIg = (p: PropositionSiege): PropositionSiege => {
      const a = avant[p.jour]
      if (p.ig || !a?.ig) return p
      return { ...p, ig: { modele: a.ig.modele ?? null, textes: a.produit === p.produit ? (a.ig.textes ?? {}) : {} } }
    }
    const neuves: Carte[] = (r.propositions || []).map((p) => {
      const q = garderIg(p)
      return { prop: q, vu: okDe(q)[0]?.id ?? '', charge: true }
    })
    if (remplacer) setCartes((cs) => cs.map((c) => (c.prop.jour === remplacer ? (neuves.find((x) => x.prop.jour === remplacer) ?? c) : c)))
    else setCartes(neuves)
    for (const c of neuves) if (!remplacer || c.prop.jour === remplacer) dessiner(c.prop.jour, c.prop, c.vu)
  }
  const demander = async (corps: object, quoi: string, remplacer?: string, envoyees?: PropositionSiege[]) => {
    setBusy(quoi)
    setErreur('')
    try {
      const r = await api.demander(auMagasin ? corps : { ...corps, magasins: choisis })
      recevoir(r, remplacer, envoyees)
      onPhase('propositions')
    } catch (e) {
      setErreur(message(e))
    } finally {
      setBusy(null)
    }
  }
  const actuelles = () => cartes.map((c) => c.prop)
  const proposer = () => void demander({ genre: 'proposer', jours, idee }, 'proposer')
  const autreIdee = (jour: string) => void demander({ genre: 'autre', jour, propositions: actuelles() }, `autre:${jour}`, jour)
  /** Instagram allumé ou éteint : les cartes sont redessinées (avec ou sans leur post Instagram). */
  const mettreIg = (on: boolean, modele: string | null = null) => {
    setReseaux((x) => ({ ...x, ig: on }))
    igDessin.current = on && !igUnique && !auMagasin
    for (const c of cartes) {
      if (c.fait?.id) continue
      const prop = modele ? { ...c.prop, ig: { ...(c.prop.ig ?? {}), modele } } : c.prop
      dessiner(c.prop.jour, prop, c.vu)
    }
  }
  const envoyer = () => {
    const m = dire.trim()
    if (!m) return
    setDire('')
    const d = auMagasin || igUnique ? { on: false, modele: null } : igDemande(m)
    if (d.on) {
      setReseaux((x) => ({ ...x, ig: true }))
      igDessin.current = true
    }
    if (phase !== 'propositions' || !cartes.length) return setIdee(m)
    const props = d.modele ? actuelles().map((p) => ({ ...p, ig: { ...(p.ig ?? {}), modele: d.modele } })) : actuelles()
    void demander({ genre: 'message', message: m, propositions: props }, 'message', undefined, props)
  }
  /** Un réglage de la carte : le post est redessiné ; l'heure ne change pas le dessin. */
  const changer = (jour: string, patch: Partial<PropositionSiege>) => {
    const c = cartes.find((x) => x.prop.jour === jour)
    if (c) dessiner(jour, { ...c.prop, ...patch }, c.vu, c.prop)
  }
  const voir = (jour: string, id: string) => {
    const c = cartes.find((x) => x.prop.jour === jour)
    if (c && id !== c.vu) dessiner(jour, c.prop, id)
  }
  const heure = (jour: string, h: string) => setCartes((cs) => cs.map((c) => (c.prop.jour === jour ? { ...c, prop: { ...c.prop, heure: h } } : c)))
  const cleCatalogue = [...choisis].sort().join(',')
  const lireCatalogue = () => {
    if (catalogue?.cle === cleCatalogue && (catalogue.l || !catalogue.erreur)) return
    setCatalogue({ cle: cleCatalogue, l: null, erreur: '' })
    api
      .produits(choisis)
      .then((l) => setCatalogue((x) => (x?.cle === cleCatalogue ? { ...x, l } : x)))
      .catch((e) => setCatalogue((x) => (x?.cle === cleCatalogue ? { ...x, erreur: message(e) } : x)))
  }

  async function programmer() {
    setBusy('programmer')
    setErreur('')
    try {
      const restantes = cartes.filter((c) => !c.fait?.id)
      const r = await api.programmer(
        restantes.map((c) => ({ ...c.prop, magasins: okDe(c.prop) })),
        { fb: reseaux.fb, ig },
      )
      const parJour = Object.fromEntries(r.posts.map((x) => [x.jour, x]))
      const suite = cartes.map((c) => (parJour[c.prop.jour] ? { ...c, fait: parJour[c.prop.jour] } : c))
      setCartes(suite)
      if (suite.every((c) => c.fait?.id)) {
        onPhase('programmes')
        void relire()
      }
    } catch (e) {
      setErreur(message(e))
    } finally {
      setBusy(null)
    }
  }

  // ----- Sa voix, la dictée -----
  async function ecouter() {
    if (parle) return
    setParle(true)
    try {
      const { audio } = await api.voix()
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
          api
            .ecoute(b64, blob.type)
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

  // ----- Le panneau de Trooper -----
  const h = cm?.humeur?.n ?? 3
  const bulle =
    busy === 'proposer' || busy === 'message'
      ? 'Je regarde le réseau et je prépare…'
      : busy?.startsWith('autre:')
        ? 'Une autre idée, je cherche…'
        : busy === 'programmer'
          ? auMagasin
            ? 'Je programme sur ta Page…'
            : 'Je programme chaque magasin…'
          : cm?.phrase || ''
  const panneau = (
    <aside className="card fcm__cm">
      {cm?.portrait ? <img className="fcm__portrait" src={cm.portrait} alt="" /> : null}
      <span className="fcm__qui">Trooper · community manager {auMagasin ? `de ${magasin?.nom ?? 'ton magasin'}` : 'de la marque'}</span>
      {cm?.humeur ? (
        <span className={`fcm__humeur is-h${h}`} title="Son humeur suit les posts du réseau. Son ton suit son humeur.">
          {cm.humeur.libelle || `H${h}`}
        </span>
      ) : null}
      {indispo ? (
        <p className="fcm__bulle">Je ne suis pas joignable pour l’instant. « Moi-même » reste ouvert.</p>
      ) : (
        <p className={`fcm__bulle${busy ? ' is-calcul' : ''}`}>{bulle}</p>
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
      {panneauEnPlus}
      <div className="fcm__pied">
        {cm?.voix && !indispo ? (
          <button type="button" className="btn btn--sm btn--ghost" disabled={parle || !cm.phrase} onClick={() => void ecouter()}>
            {parle ? 'Il parle…' : 'Écouter'}
          </button>
        ) : (
          <span />
        )}
        {budget ? (
          <span
            className="fcm__budget"
            title={`Ce que Trooper a coûté ce mois-ci pour ${auMagasin ? 'ton magasin' : 'le siège'}, sur son budget du mois. Au-delà, il revient le 1er.`}
          >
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
  const cal = cm?.calendrier.jours ?? []
  const aujourdhui = cal[0]?.jour ?? new Date().toISOString().slice(0, 10)
  const debut = lundi(aujourdhui)
  const semaines = [0, 1, 2, 3].map((k) => Array.from({ length: 7 }, (_, i) => addDays(debut, k * 7 + i)))
  const infoJour = Object.fromEntries(cal.map((j) => [j.jour, j]))
  const places = cm?.calendrier.places
  const basculer = (j: string) => {
    setErreur('')
    if (jours.includes(j)) return setJours(jours.filter((x) => x !== j))
    if (!infoJour[j]?.ouvert || jours.length >= n) return
    // Au magasin, le quota de la semaine du réseau : pas plus de jours que de places.
    const l = lundi(j)
    if (places && places[l] !== undefined && jours.filter((x) => lundi(x) === l).length >= places[l]) {
      return setErreur(`Ta semaine du ${Number(l.slice(8))} ${MOIS[Number(l.slice(5, 7)) - 1]} n’a plus de place : ${pluriel(cm?.calendrier.quota ?? 0, 'post')} par semaine au plus.`)
    }
    setJours([...jours, j].sort())
  }
  const avecPage = magasins.filter((m) => m.facebook)
  const sansInsta = magasins.filter((m) => choisis.includes(m.id) && !m.instagram).map((m) => m.nom)
  const noteReseaux = igUnique
    ? 'Instagram : un seul compte pour le réseau, ces posts n’y partent pas. Un post pour tout le réseau se fait dans « Moi-même ».'
    : !ig
      ? 'Facebook seulement.'
      : 'Instagram part sur le compte de chaque magasin.' +
        (sansInsta.length
          ? ` ${listeNoms(sansInsta)} ${sansInsta.length > 1 ? 'n’en ont' : 'n’en a'} pas : ${reseaux.fb ? 'Facebook seulement' : sansInsta.length > 1 ? 'ils ne reçoivent pas ces posts' : 'il ne reçoit pas ces posts'}.`
          : '')
  const tonMagasin = (
    <section className="card fpub__bloc">
      <span className="fpub__etiquette">Ton magasin</span>
      <span className="fpub__fort">
        {magasin
          ? `${magasin.nom} · ${magasin.facebook ? `sa Page Facebook, en ${magasin.langue === 'nl' ? 'néerlandais' : 'français'}` : 'pas de Page Facebook reliée'}`
          : 'Ton magasin'}
      </span>
      <span className="muted fpub__petit">Fixés par ta session : ni un autre magasin, ni une autre langue.</span>
    </section>
  )
  const questions = (
    <>
      {auMagasin ? (
        tonMagasin
      ) : (
        <>
      <section className="card fpub__bloc">
        <div className="fpub__ligne-tete">
          <span className="fpub__etiquette">Pour quels magasins ?</span>
          <span className="tsg__liens">
            <button type="button" className="tsg__lien" onClick={() => setChoisis([])}>
              Aucun
            </button>
            {' · '}
            <button type="button" className="tsg__lien" onClick={() => setChoisis(avecPage.map((m) => m.id))}>
              Tous
            </button>
          </span>
        </div>
        <div className="fpub__puces">
          {magasins.map((m) => {
            const on = choisis.includes(m.id)
            return (
              <button
                key={m.id}
                type="button"
                className={`fpub__puce${on ? ' is-on' : ''}`}
                disabled={!m.facebook}
                title={m.facebook ? `Sa Page publie en ${m.langue === 'nl' ? 'néerlandais' : 'français'}` : 'Pas de Page Facebook reliée'}
                onClick={() => setChoisis(on ? choisis.filter((x) => x !== m.id) : [...choisis, m.id])}
              >
                {m.nom}
                <small className="tsg__langue">{m.langue.toUpperCase()}</small>
              </button>
            )
          })}
        </div>
        <span className="muted fpub__petit">Chaque magasin reçoit son post, dans la langue de sa Page, à son prix et avec son visuel.</span>
      </section>
      <section className="card fpub__bloc">
        <span className="fpub__etiquette">Sur quels réseaux ?</span>
        <div className="fpub__puces">
          <button
            type="button"
            className={`fpub__puce${reseaux.fb ? ' is-on' : ''}`}
            onClick={() => (reseaux.fb && !ig ? undefined : setReseaux({ ...reseaux, fb: !reseaux.fb }))}
          >
            Facebook
          </button>
          <button
            type="button"
            className={`fpub__puce${ig ? ' is-on' : ''}`}
            disabled={igUnique}
            title={igUnique ? 'Un seul compte Instagram pour le réseau' : 'Sur le compte Instagram de chaque magasin'}
            onClick={() => (ig && !reseaux.fb ? undefined : mettreIg(!reseaux.ig))}
          >
            Instagram
          </button>
        </div>
        <span className="muted fpub__petit">{noteReseaux}</span>
      </section>
        </>
      )}
      <section className="card fpub__bloc">
        <span className="fpub__etiquette">Combien de posts je te prépare ?</span>
        <div className="fpub__puces">
          {Array.from({ length: cm?.postsMax || 9 }, (_, i) => i + 1).map((k) => (
            <button
              key={k}
              type="button"
              className={`fpub__puce${k === n ? ' is-on' : ''}`}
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
        <span className="fpub__etiquette">Pour quels jours ? Touche-les</span>
        <div className="fcm__cal">
          {JOURS_COURTS.map((j) => (
            <span key={j} className="fcm__cal-j">
              {j}
            </span>
          ))}
          {semaines.map((sem) => [
            <span key={`s${sem[0]}`} className="fcm__cal-sem">
              {sem[0] <= aujourdhui ? 'Cette semaine' : `Semaine du ${Number(sem[0].slice(8))} ${MOIS[Number(sem[0].slice(5, 7)) - 1]}`}
            </span>,
            ...sem.map((j) => {
              const info = infoJour[j]
              if (!info) return <span key={j} className="fcm__cal-d is-hors" />
              const on = jours.includes(j)
              return (
                <button
                  key={j}
                  type="button"
                  className={`fcm__cal-d${on ? ' is-on' : ''}${info.ouvert ? '' : ' is-off'}${j === aujourdhui ? ' is-auj' : ''}`}
                  disabled={!info.ouvert}
                  title={
                    info.ouvert
                      ? info.prevus
                        ? `${pluriel(info.prevus, 'post')} ${auMagasin ? '' : 'du siège '}déjà prévu${info.prevus > 1 ? 's' : ''}`
                        : undefined
                      : String(info.raison || '')
                  }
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
          {jours.length} jour{jours.length > 1 ? 's' : ''} choisi{jours.length > 1 ? 's' : ''} sur {n} ·{' '}
          {auMagasin
            ? `le calendrier de ton magasin : ${pluriel(cm?.calendrier.quota ?? 0, 'post')} par semaine au plus, de ${heureCourte(cm?.calendrier.heureMin)} à ${heureCourte(cm?.calendrier.heureMax)}.`
            : 'le calendrier du siège : ni quota ni validation, tu confirmes chaque post.'}
        </span>
      </section>
      <section className="card fpub__bloc">
        <span className="fpub__etiquette">Une idée en tête ? (facultatif)</span>
        <input className="fpub__champ" value={idee} maxLength={500} onChange={(e) => setIdee(e.target.value)} placeholder="Les bûches de fêtes, la galette des rois…" />
      </section>
      <div className="fpub__cta">
        <span className="muted fpub__petit">Rien n’est programmé avant que tu valides.</span>
        <button
          type="button"
          className={`btn btn--primary${busy === 'proposer' ? ' is-busy' : ''}`}
          disabled={jours.length !== n || !choisis.length || !!busy || indispo || epuise}
          onClick={proposer}
        >
          {busy === 'proposer' ? 'Il prépare…' : `Prépare ${n > 1 ? `mes ${n} posts` : 'mon post'}${auMagasin ? '' : ` · ${pluriel(choisis.length, 'magasin')}`}`}
        </button>
      </div>
    </>
  )

  // ----- Ses propositions -----
  const aProgrammer = cartes.filter((c) => !c.fait?.id)
  const publications = aProgrammer.reduce((t, c) => t + okDe(c.prop).reduce((u, m) => u + canauxDe(m.id), 0), 0)
  // Au magasin : les places de ses semaines (le quota du réseau) ; une phrase changée passe « À valider ».
  const lundis = [...new Set(aProgrammer.map((c) => lundi(c.prop.jour)))].sort()
  const placesDe = lundis.map((l) => places?.[l]).filter((x): x is number => x !== undefined)
  const semaineTexte = `${placesDe.length > 1 ? 'Tes semaines' : 'Ta semaine'} : ${placesDe.length ? `${placesDe.join(' et ')} place${placesDe.some((x) => x > 1) ? 's' : ''} sur ${cm?.calendrier.quota ?? 0} ; ` : ''}une phrase changée passe « À valider ».`
  const propositions = (
    <section className="card fpub__bloc">
      <div className="fpub__ligne-tete">
        <span className="fpub__etiquette">
          {phase === 'programmes' ? 'Programmés' : `Tes ${pluriel(cartes.length, 'post')}${auMagasin ? '' : ` · ${pluriel(choisis.length, 'magasin')}`} · à relire`}
        </span>
        {phase === 'propositions' ? (
          <button type="button" className="btn btn--sm btn--ghost" disabled={!!busy} onClick={() => onPhase('questions')}>
            {auMagasin ? 'Changer le nombre ou les jours' : 'Changer les magasins, le nombre ou les jours'}
          </button>
        ) : null}
      </div>
      {!cartes.length ? <span className="muted">Aucune proposition : dis-lui ce que tu veux, ou change les jours.</span> : null}
      <div className={`fcm__cartes tsg__cartes${auMagasin ? '' : ' tsg__cartes--lignes'}`}>
        {cartes.map((c) => {
          const j = c.prop.jour
          const vuNom = magasins.find((m) => m.id === c.vu)
          return (
            <CarteSiege
              key={j}
              carte={c}
              libelleReseaux={libelleReseaux}
              noteReseau={
                ig && vuNom
                  ? `${vuNom.nom} : ${
                      aInsta(vuNom.id)
                        ? reseaux.fb
                          ? 'Facebook et Instagram'
                          : 'Instagram'
                        : reseaux.fb
                          ? 'Facebook seulement, pas de compte Instagram relié'
                          : 'ne reçoit pas ce post, pas de compte Instagram relié'
                    }`
                  : ''
              }
              occupe={!!busy}
              autreEnCours={busy === `autre:${j}`}
              auMagasin={auMagasin}
              pub={pub}
              onIllustrations={(produit) => api.illustrations(produit, c.vu)}
              onEnregistrerAnimation={api.animations ? async (nom, compo) => (await api.animations!.enregistrer(nom, compo)).id : undefined}
              onRetirerAnimation={api.animations ? async (id) => void (await api.animations!.retirer(id)) : undefined}
              catalogue={catalogue?.cle === cleCatalogue ? catalogue.l : null}
              catalogueErreur={catalogue?.cle === cleCatalogue ? catalogue.erreur : ''}
              onCatalogue={lireCatalogue}
              onVoir={(id) => voir(j, id)}
              onChanger={(patch) => changer(j, patch)}
              onHeure={(h) => heure(j, h)}
              onRetirer={() => setCartes((cs) => cs.filter((x) => x.prop.jour !== j))}
              onAutre={() => autreIdee(j)}
            />
          )
        })}
      </div>
      {phase === 'programmes' ? (
        <div className="fpub__cta">
          <span className="muted fpub__petit">
            {auMagasin
              ? 'Dans le calendrier de ton magasin ; une phrase changée attend la validation du réseau.'
              : 'Dans le calendrier du siège ; chaque post passe par la vérification du community manager, pour information.'}
          </span>
          <span className="fpub__nav-boutons">
            <button
              type="button"
              className="btn btn--sm"
              onClick={() => {
                setCartes([])
                setJours([])
                onPhase('questions')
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
          <span className="muted fpub__petit">
            {auMagasin ? semaineTexte : 'Chaque post suit les règles de son modèle ; un visuel par magasin, à son prix et dans sa langue.'}
          </span>
          <button
            type="button"
            className={`btn btn--primary${busy === 'programmer' ? ' is-busy' : ''}`}
            disabled={!aProgrammer.length || !publications || !!busy}
            onClick={() => void programmer()}
          >
            {busy === 'programmer'
              ? 'Programmation…'
              : `Programmer ${aProgrammer.length > 1 ? `les ${aProgrammer.length} posts` : 'le post'} · ${pluriel(publications, 'publication')}`}
          </button>
        </div>
      )}
    </section>
  )

  return (
    <div className="fpub__corps fcm tsg">
      <div className="fpub__gauche">
        {erreur ? (
          <div className="fpub__erreurs" role="alert">
            <span>{erreur}</span>
          </div>
        ) : null}
        {indispo || epuise ? (
          <section className="card fpub__bloc">
            <span>{indispo ? `Trooper n’est pas joignable (${cm?.erreur || 'sans réponse'}).` : 'Son budget du mois est épuisé : il revient le 1er.'}</span>
            <span>
              <button type="button" className="btn btn--sm" onClick={onMoiMeme}>
                Faire le post moi-même
              </button>
            </span>
          </section>
        ) : null}
        {aLaPlace ?? (phase === 'questions' ? questions : propositions)}
      </div>
      {panneau}
    </div>
  )
}
