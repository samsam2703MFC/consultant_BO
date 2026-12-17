import { useEffect, useRef, useState } from 'react'
import '../franchise/publier.css'
import './trooper-siege.css'
import { addDays, dLabel } from '../../lib/social/format'
import { apercuSiege, demanderSiege, ecouteSiege, lireTrooperSiege, programmerSiege, voixSiege } from '../../lib/social/api-trooper-siege'
import type { EtatSiege, PageSiege, PostProgramme, PropositionSiege, ReponseSiege, Reseaux, VisuelStudio } from '../../lib/social/api-trooper-siege'
import StudioVisuel from './StudioVisuel'
import type { ControleStudio, StudioApi } from './StudioVisuel'
import type { PhotoVisuel } from './studio-ds'
import { cleVisuel, controleSiege, photosSiege } from './trooper-siege-studio'

/**
 * Trooper dans « Créer un post » du siège (17/12/2026, maquette docs/maquettes/trooper-siege-tous-magasins) : la structure
 * de « Créer un post » du franchisé (src/views/franchise/AssistantCM.tsx), pour tous les magasins à la fois. On choisit
 * les magasins (tous par défaut), le nombre de posts et les jours ; Trooper propose un post par jour ; chaque magasin le
 * reçoit dans la langue de sa Page, à son prix et avec son visuel (aperçu magasin par magasin). « Programmer » crée un
 * post par proposition sur les Pages des magasins, au calendrier du siège : ni quota ni validation.
 *
 * Le visuel passe par le studio du siège (17/12/2026, maquette docs/maquettes/trooper-siege-studio) : le serveur rend les
 * réglages de chaque magasin, la carte les dessine avec `StudioVisuel` (celui de « Moi-même »), et « Programmer » exporte
 * une image par groupe de magasins aux mêmes réglages (langue, prix), envoyée avec la proposition.
 */

export type PhaseSiege = 'questions' | 'propositions' | 'programmes'

interface Carte {
  prop: PropositionSiege
  /** Le magasin dont on regarde le post. */
  vu: string
  /** Le résultat de la programmation. */
  fait?: PostProgramme
}

const message = (e: unknown) => (e instanceof Error ? e.message : String(e)) || 'erreur'
const euros = (n: number) => `${Math.round(n)} €`
const JOURS_COURTS = ['lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.']
const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
const lundi = (j: string) => {
  const d = new Date(`${j}T12:00:00`)
  return addDays(j, -((d.getDay() + 6) % 7))
}
const pluriel = (n: number, mot: string) => `${n} ${mot}${n > 1 ? 's' : ''}`
const okDe = (p: PropositionSiege) => p.magasins.filter((m) => m.ok)
/** La clé d'un aperçu : ce qui change les posts des magasins. */
const cleApercu = (p: PropositionSiege) =>
  [p.modele, p.produit, p.phrase, p.du, p.au, p.remise, p.offre, p.prixPromo, okDe(p).map((m) => m.id).join(',')].join('|')
/** Les posts des magasins d'une proposition : texte et réglages de chacun, la photo préparée pour le studio. */
interface Apercu {
  pages: Record<string, PageSiege>
  photos: PhotoVisuel[]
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
}

export default function TrooperSiege({ phase, onPhase, onPropositions, onCalendrier, onMoiMeme }: TrooperSiegeProps) {
  const [cm, setCm] = useState<EtatSiege | null>(null)
  const [lecture, setLecture] = useState(true)
  const [choisis, setChoisis] = useState<string[]>([])
  const [n, setN] = useState(3)
  const [jours, setJours] = useState<string[]>([])
  const [idee, setIdee] = useState('')
  // Instagram (17/12/2026, maquette docs/maquettes/trooper-siege-instagram) : sur le compte de chaque magasin.
  const [reseaux, setReseaux] = useState<Reseaux>({ fb: true, ig: true })
  const [cartes, setCartes] = useState<Carte[]>([])
  const [apercus, setApercus] = useState<Record<string, Apercu | { erreur: string } | null>>({})
  // L'atelier : un studio hors de l'écran, qui exporte l'image de chaque groupe de magasins à la programmation.
  const [atelier, setAtelier] = useState<ControleStudio | null>(null)
  const atelierApi = useRef<StudioApi | null>(null)
  const atelierPret = useRef<(() => void) | null>(null)
  const [busy, setBusy] = useState<string | null>(null)
  const [erreur, setErreur] = useState('')
  const [dire, setDire] = useState('')
  const [edite, setEdite] = useState<string | null>(null)
  const [ecoute, setEcoute] = useState(false)
  const [parle, setParle] = useState(false)
  const rec = useRef<MediaRecorder | null>(null)

  const relire = () =>
    lireTrooperSiege()
      .then((x) => {
        setCm(x)
        setChoisis((l) => (l.length ? l : x.magasins.filter((m) => m.facebook).map((m) => m.id)))
      })
      .catch((e) => setCm({ disponible: false, erreur: message(e), calendrier: { jours: [] }, magasins: [], postsMax: 9 }))
      .finally(() => setLecture(false))
  useEffect(() => {
    void relire()
  }, [])
  useEffect(() => onPropositions(cartes.length), [cartes.length])

  // Les aperçus d'une proposition, lus une fois pour tous ses magasins (rien n'est créé) ; la photo préparée pour le studio.
  const manquants = cartes.filter((c) => c.vu && apercus[cleApercu(c.prop)] === undefined)
  useEffect(() => {
    for (const c of manquants) {
      const k = cleApercu(c.prop)
      setApercus((a) => ({ ...a, [k]: null }))
      apercuSiege(
        c.prop,
        okDe(c.prop).map((m) => m.id),
      )
        .then(async (x) => {
          const photos = await photosSiege(x.pages.find((pg) => pg.reglages)?.reglages ?? null)
          setApercus((a) => ({ ...a, [k]: { pages: Object.fromEntries(x.pages.map((pg) => [pg.magasin, pg])), photos } }))
        })
        .catch((e) => setApercus((a) => ({ ...a, [k]: { erreur: message(e) } })))
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [manquants.map((c) => cleApercu(c.prop)).join('/')])
  useEffect(() => {
    if (!atelier) return
    atelierPret.current?.()
    atelierPret.current = null
  }, [atelier])

  if (lecture) return <p className="muted">Trooper arrive…</p>
  const magasins = cm?.magasins ?? []
  const igUnique = !!cm?.instagramUnique
  const ig = reseaux.ig && !igUnique
  const aInsta = (id: string) => !!magasins.find((m) => m.id === id)?.instagram
  /** Les publications d'un magasin pour un post : Facebook, et Instagram s'il a son compte. */
  const canauxDe = (id: string) => (reseaux.fb ? 1 : 0) + (ig && aInsta(id) ? 1 : 0)
  const libelleReseaux = reseaux.fb && ig ? 'Facebook + Instagram' : ig ? 'Instagram' : 'Facebook'
  const budget = cm?.budget
  const epuise = !!budget?.epuise
  const indispo = !cm?.disponible

  // ----- Ses propositions -----
  const recevoir = (r: ReponseSiege, remplacer?: string) => {
    setCm((x) => (x ? { ...x, phrase: r.phrase, humeur: r.humeur, portrait: r.portrait ?? x.portrait, budget: r.budget } : x))
    const neuves: Carte[] = (r.propositions || []).map((p) => ({ prop: p, vu: okDe(p)[0]?.id ?? '' }))
    if (remplacer) setCartes((cs) => cs.map((c) => (c.prop.jour === remplacer ? (neuves.find((x) => x.prop.jour === remplacer) ?? c) : c)))
    else setCartes(neuves)
  }
  const demander = async (corps: object, quoi: string, remplacer?: string) => {
    setBusy(quoi)
    setErreur('')
    try {
      const r = await demanderSiege({ ...corps, magasins: choisis })
      setEdite(null)
      recevoir(r, remplacer)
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
  const envoyer = () => {
    const m = dire.trim()
    if (!m) return
    setDire('')
    if (phase !== 'propositions' || !cartes.length) return setIdee(m)
    void demander({ genre: 'message', message: m, propositions: actuelles() }, 'message')
  }
  const changer = (jour: string, patch: Partial<PropositionSiege>) => setCartes((cs) => cs.map((c) => (c.prop.jour === jour ? { ...c, prop: { ...c.prop, ...patch } } : c)))

  /** L'image d'un visuel, exportée par l'atelier (le studio hors de l'écran). */
  async function exporter(control: ControleStudio): Promise<string> {
    await new Promise<void>((ok) => {
      atelierPret.current = ok
      setAtelier(control)
    })
    // Le temps que le studio pose ses polices et sa photo (comme « Moi-même », PostView).
    await new Promise((r) => setTimeout(r, 250))
    if (!atelierApi.current) throw new Error('le studio n’est pas prêt')
    try {
      return await atelierApi.current.toImage({ jpeg: true, pixelRatio: 1, quality: 0.9 })
    } catch (e) {
      // La bibliothèque d'export rejette avec l'événement d'une image qui ne se charge pas.
      if (e instanceof Event) throw new Error('une image du visuel n’a pas pu être lue')
      throw e
    }
  }
  /** Les images d'une proposition : une par groupe de magasins aux mêmes réglages (langue, prix). Null : un modèle figé. */
  async function visuelsDe(p: PropositionSiege): Promise<VisuelStudio[] | null> {
    const ap = apercus[cleApercu(p)]
    if (!ap) throw new Error('Les visuels se dessinent encore : un instant, puis « Programmer ».')
    if ('erreur' in ap) throw new Error(ap.erreur)
    const groupes = new Map<string, { magasins: string[]; reglages: Record<string, unknown> }>()
    for (const m of okDe(p)) {
      const r = ap.pages[m.id]?.reglages
      if (!r) return null
      const k = cleVisuel(r)
      const g = groupes.get(k) ?? { magasins: [], reglages: r }
      g.magasins.push(m.id)
      groupes.set(k, g)
    }
    const out: VisuelStudio[] = []
    for (const g of groupes.values()) out.push({ magasins: g.magasins, image: await exporter(controleSiege(g.reglages, ap.photos)) })
    return out
  }

  async function programmer() {
    setEdite(null)
    setBusy('programmer')
    setErreur('')
    try {
      const restantes = cartes.filter((c) => !c.fait?.id)
      const corps: PropositionSiege[] = []
      try {
        for (const c of restantes) {
          const visuels = await visuelsDe(c.prop)
          corps.push({ ...c.prop, magasins: okDe(c.prop), ...(visuels ? { visuels } : {}) })
        }
      } catch (e) {
        throw new Error(`Les visuels n’ont pas pu être dessinés (${message(e)}). Rien n’est programmé : réessayez.`)
      } finally {
        setAtelier(null)
      }
      const r = await programmerSiege(corps, { fb: reseaux.fb, ig })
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
      const { audio } = await voixSiege()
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
          ecouteSiege(b64, blob.type)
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
          ? 'Je programme chaque magasin…'
          : cm?.phrase || ''
  const panneau = (
    <aside className="card fcm__cm">
      {cm?.portrait ? <img className="fcm__portrait" src={cm.portrait} alt="" /> : null}
      <span className="fcm__qui">Trooper · community manager de la marque</span>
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
      <div className="fcm__pied">
        {cm?.voix && !indispo ? (
          <button type="button" className="btn btn--sm btn--ghost" disabled={parle || !cm.phrase} onClick={() => void ecouter()}>
            {parle ? 'Il parle…' : 'Écouter'}
          </button>
        ) : (
          <span />
        )}
        {budget ? (
          <span className="fcm__budget" title="Ce que Trooper a coûté ce mois-ci pour le siège, sur son budget du mois. Au-delà, il revient le 1er.">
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
  const basculer = (j: string) => {
    setErreur('')
    if (jours.includes(j)) return setJours(jours.filter((x) => x !== j))
    if (!infoJour[j]?.ouvert || jours.length >= n) return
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
  const questions = (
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
            onClick={() => (ig && !reseaux.fb ? undefined : setReseaux({ ...reseaux, ig: !reseaux.ig }))}
          >
            Instagram
          </button>
        </div>
        <span className="muted fpub__petit">{noteReseaux}</span>
      </section>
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
                  title={info.ouvert ? (info.prevus ? `${pluriel(info.prevus, 'post')} du siège déjà prévu${info.prevus > 1 ? 's' : ''}` : undefined) : String(info.raison || '')}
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
          {jours.length} jour{jours.length > 1 ? 's' : ''} choisi{jours.length > 1 ? 's' : ''} sur {n} · le calendrier du siège : ni quota ni validation, tu confirmes chaque post.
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
          {busy === 'proposer' ? 'Il prépare…' : `Prépare ${n > 1 ? `mes ${n} posts` : 'mon post'} · ${pluriel(choisis.length, 'magasin')}`}
        </button>
      </div>
    </>
  )

  // ----- Ses propositions -----
  const aProgrammer = cartes.filter((c) => !c.fait?.id)
  const publications = aProgrammer.reduce((t, c) => t + okDe(c.prop).reduce((u, m) => u + canauxDe(m.id), 0), 0)
  const propositions = (
    <section className="card fpub__bloc">
      <div className="fpub__ligne-tete">
        <span className="fpub__etiquette">
          {phase === 'programmes' ? 'Programmés' : `Tes ${pluriel(cartes.length, 'post')} · ${pluriel(choisis.length, 'magasin')} · à relire`}
        </span>
        {phase === 'propositions' ? (
          <button type="button" className="btn btn--sm btn--ghost" disabled={!!busy} onClick={() => onPhase('questions')}>
            Changer les magasins, le nombre ou les jours
          </button>
        ) : null}
      </div>
      {!cartes.length ? <span className="muted">Aucune proposition : dis-lui ce que tu veux, ou change les jours.</span> : null}
      <div className="fcm__cartes tsg__cartes">
        {cartes.map((c) => {
          const p = c.prop
          const j = p.jour
          const ap = c.vu ? apercus[cleApercu(p)] : undefined
          const page = ap && !('erreur' in ap) ? ap.pages[c.vu] : undefined
          const enEdition = edite === j && !c.fait?.id
          const autre = busy === `autre:${j}`
          const vuNom = p.magasins.find((m) => m.id === c.vu)
          return (
            <article key={j} className={`card fcm__carte${c.fait?.id ? ' is-fait' : ''}${enEdition ? ' is-edition' : ''}`}>
              <div className="fcm__carte-tete">
                <div>
                  <span className="fpub__fort">{dLabel(j)}</span>
                  <span className="muted fpub__petit">
                    {p.heure} · {libelleReseaux}
                  </span>
                </div>
                {c.fait?.id ? null : (
                  <button
                    type="button"
                    className="fcm__retirer"
                    title="Retirer ce post"
                    aria-label="Retirer ce post"
                    disabled={!!busy}
                    onClick={() => {
                      if (enEdition) setEdite(null)
                      setCartes((cs) => cs.filter((x) => x.prop.jour !== j))
                    }}
                  >
                    ×
                  </button>
                )}
              </div>
              <span className="muted fpub__petit" title={p.idee || undefined}>
                Modèle « {p.modeleNom} »
              </span>
              <div className="tsg__magasins" role="group" aria-label="Voir le post d’un magasin">
                {p.magasins.map((m) => (
                  <button
                    key={m.id}
                    type="button"
                    className={`tsg__magasin${m.id === c.vu ? ' is-on' : ''}${m.ok ? '' : ' is-ko'}`}
                    disabled={!m.ok}
                    title={m.ok ? `Voir le post de ${m.nom}` : `${m.nom} : ${m.raison}`}
                    onClick={() => setCartes((cs) => cs.map((x) => (x.prop.jour === j ? { ...x, vu: m.id } : x)))}
                  >
                    {m.nom} · {m.langue.toUpperCase()}
                  </button>
                ))}
              </div>
              {!c.vu ? (
                <span className="fcm__ko">Aucun des magasins choisis ne peut publier ce post.</span>
              ) : ap && 'erreur' in ap ? (
                <span className="fcm__ko">{ap.erreur}</span>
              ) : !ap || !page ? (
                <div className="tsg__visuel is-attente">Son visuel se dessine…</div>
              ) : (
                <>
                  {page.reglages ? (
                    <div className="tsg__studio" aria-label={`Le visuel de ${vuNom?.nom ?? ''}`}>
                      <StudioVisuel control={controleSiege(page.reglages, ap.photos)} />
                    </div>
                  ) : (
                    <img className="tsg__visuel" src={page.image} alt={`Le visuel de ${vuNom?.nom ?? ''}`} />
                  )}
                  <p className={`fcm__texte${enEdition ? ' is-entier' : ''}`}>
                    <b>
                      {vuNom?.nom} · {vuNom?.langue.toUpperCase()}
                    </b>{' '}
                    — {page.message}
                  </p>
                  {ig && vuNom ? (
                    <span className="muted fpub__petit">
                      {vuNom.nom} :{' '}
                      {aInsta(vuNom.id)
                        ? reseaux.fb
                          ? 'Facebook et Instagram'
                          : 'Instagram'
                        : reseaux.fb
                          ? 'Facebook seulement, pas de compte Instagram relié'
                          : 'ne reçoit pas ce post, pas de compte Instagram relié'}
                    </span>
                  ) : null}
                </>
              )}
              {enEdition ? (
                <div className="fcm__edit">
                  <label className="fcm__champ">
                    <span className="fcm__libelle">Heure</span>
                    <input className="fpub__champ fcm__heure" type="time" min="06:00" max="22:00" value={p.heure} onChange={(e) => changer(j, { heure: e.target.value })} />
                  </label>
                  {p.phrase !== null ? (
                    <label className="fcm__champ">
                      <span className="fcm__libelle">La phrase du modèle</span>
                      <input className="fpub__champ" value={p.phrase} maxLength={120} onChange={(e) => changer(j, { phrase: e.target.value })} />
                    </label>
                  ) : null}
                </div>
              ) : null}
              {p.erreurs.length ? <span className="fcm__ko">{p.erreurs.join(' ')}</span> : null}
              {c.fait?.erreur ? <span className="fcm__ko">{c.fait.erreur}</span> : null}
              {c.fait?.id ? (
                <span className="tsg__fait">
                  Programmé · {pluriel(c.fait.magasins.length, 'magasin')}
                  {c.fait.publications ? ` · ${pluriel(c.fait.publications, 'publication')}` : ''}
                </span>
              ) : enEdition ? (
                <div className="fcm__actions">
                  <button type="button" className="btn btn--sm btn--primary" onClick={() => setEdite(null)}>
                    OK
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
          <span className="muted fpub__petit">Dans le calendrier du siège ; chaque post passe par la vérification du community manager, pour information.</span>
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
          <span className="muted fpub__petit">Chaque post suit les règles de son modèle ; un visuel par magasin, à son prix et dans sa langue.</span>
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
        {phase === 'questions' ? questions : propositions}
      </div>
      {panneau}
      {atelier ? (
        <div className="tsg__atelier" aria-hidden="true">
          <StudioVisuel control={atelier} onApi={(x) => (atelierApi.current = x)} />
        </div>
      ) : null}
    </div>
  )
}
