import { useContext, useEffect, useRef, useState, useSyncExternalStore } from 'react'
import { NavigationContext } from '../../components/Erreur'
import { ecouteSiege } from '../../lib/social/api-trooper-siege'
import { charger, useSocial } from '../../lib/social/store'
import {
  PHRASE_LOT1,
  abandonner,
  adresseEditeurStory,
  conversationEnCours,
  filmsStory,
  lancerRendu,
  lireConversation,
  lireRendu,
  ouvrirConversation,
  repondre,
  soumettre,
} from '../../lib/social/api-cm-publication'
import type { ChoixCm, ConversationCm, FilmChoisi, FilmStory, OuvertureCm, QuestionCm, RenduStory } from '../../lib/social/api-cm-publication'
import './panneau-cm.css'
import Heure24 from '../../components/Heure24'

/**
 * Le community manager prépare une story Facebook / Instagram (maquette validée le 18/12/2026, écrans a1, a2, a4, a7,
 * a8) : un panneau fixe à droite, qui pousse la page, une question à la fois. Il s'ouvre depuis le calendrier marketing
 * (« + Nouvelle publication », clic sur un jour), l'étape « Publications » de l'assistant campagne, et la régie
 * (« Publier en story »). Seul le community manager de Troop (MET-26) parle.
 *
 * Le panneau vit au-dessus des écrans (`PanneauCmHote`, posé une fois dans l'application) : « Créer une animation »
 * ouvre l'éditeur de film dans le cadre de « Marketing en magasin » sans fermer la conversation, qui reprend à la
 * réception de `regie:animation-prete`.
 */

export const PORTRAIT_CM = `${import.meta.env.BASE_URL}img/trooper/trooper_M04-direction_MET-26_community-manager_H3-neutre.svg`

// ---------------------------------------------------------------------------------------------------------
// L'état partagé : le panneau ouvert, la régie demandée, l'animation enregistrée
// ---------------------------------------------------------------------------------------------------------

interface Partage {
  ouverture: (OuvertureCm & { n: number }) | null
  /** L'adresse de la régie à ouvrir dans le cadre de « Marketing en magasin » (l'éditeur au format Story). */
  regie: string | null
  /** L'animation enregistrée par l'éditeur, pour la conversation `conv`. */
  animation: { filmId: string; conv: string; n: number } | null
}

let partage: Partage = { ouverture: null, regie: null, animation: null }
let compteur = 0
const abonnes = new Set<() => void>()
const publier = (suite: Partial<Partage>) => {
  partage = { ...partage, ...suite }
  abonnes.forEach((f) => f())
}
const abonner = (f: () => void) => {
  abonnes.add(f)
  return () => abonnes.delete(f)
}
const usePartage = () => useSyncExternalStore(abonner, () => partage)

/** Ouvre le panneau (une conversation en cours est reprise, sauf depuis la régie, qui en apporte une nouvelle). */
export function ouvrirPanneauCm(contexte: OuvertureCm) {
  publier({ ouverture: { ...contexte, n: ++compteur }, animation: null })
}

export function fermerPanneauCm() {
  publier({ ouverture: null })
}

/** L'adresse de la régie que « Marketing en magasin » doit ouvrir (puis oublier). */
export function useRegieDemandee(): [string | null, () => void] {
  const p = usePartage()
  return [p.regie, () => publier({ regie: null })]
}

/** L'éditeur de film a enregistré une animation pour la conversation `conv` (message `regie:animation-prete`). */
export function signalerAnimationPrete(filmId: string, conv: string) {
  publier({ animation: { filmId, conv, n: ++compteur } })
}

/** Le panneau, posé une fois au-dessus des écrans du siège. */
export function PanneauCmHote() {
  const { ouverture } = usePartage()
  if (!ouverture) return null
  return <PanneauCm key={ouverture.n} {...ouverture} ouverture={ouverture.n} onFerme={fermerPanneauCm} />
}

// ---------------------------------------------------------------------------------------------------------
// Le panneau
// ---------------------------------------------------------------------------------------------------------

const ETAPE: Record<string, number> = { type: 1, source: 1, film: 1, magasin: 1, reseaux: 2, quand: 2, boost: 2 }
const TYPE_DIT: Record<string, string> = { post: 'Un post photo', story: 'Une story', reel: 'Un reel', carrousel: 'Un carrousel', evenement: 'Un événement' }
const JOURS = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi']
const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']

/** `2026-12-21 11:30` → « Lundi 21 déc. · 11:30 ». */
export function quandLisible(v: string): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(v)
  if (!m) return v
  const d = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]), 12)
  return `${JOURS[d.getDay()]} ${d.getDate()} ${MOIS[d.getMonth()]}${m[4] ? ` · ${m[4]}:${m[5]}` : ''}`
}

const secondes = (s: number) => `${(Math.round(s * 10) / 10).toLocaleString('fr-BE')} s`
const message = (e: unknown) => (e instanceof Error ? e.message : String(e)) || 'erreur'
const statutHttp = (e: unknown) => (e && typeof e === 'object' && 'status' in e ? Number((e as { status: unknown }).status) : 0)
const film = (v: unknown): FilmChoisi | null =>
  v && typeof v === 'object' && 'filmId' in v ? (v as FilmChoisi) : null

/** Un film proposable, avec le magasin dont les écrans le passent (vidéo écran). */
interface FilmMagasin {
  film: FilmStory
  magasin?: string
  nom?: string
}

/** Une question déjà passée, gardée dans le fil avec la réponse donnée. */
interface Passe {
  question: QuestionCm
  choix: ChoixCm[]
  valeur: string
  dit: string
}

interface Props extends OuvertureCm {
  /** Le numéro de l'ouverture : une même ouverture n'ouvre qu'une conversation (StrictMode rejoue les effets). */
  ouverture?: number
  onFerme: () => void
}

const debuts = new Map<number, Promise<{ conv: ConversationCm; reprise: boolean }>>()

function demarrer(n: number, contexte: OuvertureCm) {
  let p = debuts.get(n)
  if (!p) {
    p = (async () => {
      if (contexte.origine !== 'regie') {
        const enCours = await conversationEnCours().catch(() => null)
        if (enCours && enCours.statut === 'en_cours') return { conv: enCours, reprise: true }
      }
      return { conv: await ouvrirConversation(contexte), reprise: false }
    })()
    debuts.set(n, p)
  }
  return p
}

export default function PanneauCm({ origine, date, campagneId, filmId, magasin: magasinDonne, magasinNom, ouverture = 0, onFerme }: Props) {
  const aller = useContext(NavigationContext)
  const { etat } = useSocial()
  const { animation } = usePartage()
  // Le magasin venu de la régie se dit par son nom : il est retrouvé parmi ceux du Social ; sinon, la question est posée.
  const plat = (x: string) => x.normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().toLowerCase()
  const magasin = magasinDonne ?? (magasinNom ? etat?.shops.find((s) => plat(s.name) === plat(magasinNom))?.id : undefined)
  const [conv, setConv] = useState<ConversationCm | null>(null)
  const [reprise, setReprise] = useState(false)
  const [passes, setPasses] = useState<Passe[]>([])
  const [erreur, setErreur] = useState('')
  const [occupe, setOccupe] = useState(false)
  const [saisie, setSaisie] = useState('')
  const [autre, setAutre] = useState<string | null>(null)
  const [champAutre, setChampAutre] = useState('')
  const [films, setFilms] = useState<{ cle: string; liste: FilmMagasin[] | null; erreur: string }>({ cle: '', liste: null, erreur: '' })
  const [tousFilms, setTousFilms] = useState(false)
  const [rendu, setRendu] = useState<{ etat: 'rendu' | 'envoi' | 'envoye' | 'erreur'; secondes: number; story?: RenduStory; erreur?: string } | null>(null)
  const [ecoute, setEcoute] = useState(false)
  const rec = useRef<MediaRecorder | null>(null)
  const fil = useRef<HTMLDivElement>(null)
  const vivant = useRef(true)

  // La page se pousse pour laisser la place au panneau.
  useEffect(() => {
    vivant.current = true
    document.body.classList.add('cmp-ouvert')
    return () => {
      vivant.current = false
      document.body.classList.remove('cmp-ouvert')
    }
  }, [])

  useEffect(() => {
    demarrer(ouverture, { origine, date, campagneId, filmId, magasin })
      .then((r) => {
        if (!vivant.current) return
        setConv(r.conv)
        setReprise(r.reprise)
      })
      .catch((e: unknown) => vivant.current && setErreur(`Je n’arrive pas à ouvrir la conversation : ${message(e)}`))
    // L'ouverture ne se rejoue pas : son contexte est fixé à l'ouverture.
  }, [ouverture])

  useEffect(() => {
    fil.current?.scrollTo({ top: fil.current.scrollHeight })
  }, [conv, passes, rendu, films])

  const q = conv?.statut === 'en_cours' ? conv.question : null
  const rep = conv?.reponses ?? {}
  const source = (rep.source as string | undefined) ?? (conv?.contexte?.filmId || filmId ? 'video_ecran' : undefined)
  const magasinConnu = (rep.magasin as string | undefined) ?? conv?.contexte?.magasin ?? magasin ?? ''
  const nomMagasin = (id: string) => etat?.shops.find((s) => s.id === id)?.name ?? id

  // La question « Laquelle ? » : la liste vient de la régie, par le navigateur. Les vidéos écran d'un magasin pas encore
  // choisi : celles de chaque magasin du Social, chacune avec son magasin (« Bûche praliné · Halle », écran a1).
  const boutiques = (etat?.shops ?? []).filter((x) => !x.test)
  const cleFilms = q?.cle === 'film' ? `${source}|${magasinConnu}|${magasinConnu || source === 'animation' ? '' : boutiques.length}` : ''
  useEffect(() => {
    if (!cleFilms || films.cle === cleFilms) return
    if (source !== 'animation' && !magasinConnu && !boutiques.length) return
    setFilms({ cle: cleFilms, liste: null, erreur: '' })
    const lire = async (): Promise<FilmMagasin[]> => {
      if (source === 'animation') return (await filmsStory(magasinConnu, 'animation')).films.map((film) => ({ film }))
      if (magasinConnu) {
        const r = await filmsStory(magasinConnu, 'video_ecran')
        return r.films.map((film) => ({ film, magasin: magasinConnu, nom: r.store?.name || nomMagasin(magasinConnu) }))
      }
      const lus = await Promise.allSettled(boutiques.map((b) => filmsStory(b.id, 'video_ecran').then((r) => r.films.map((film) => ({ film, magasin: b.id, nom: b.name })))))
      const ok = lus.flatMap((x) => (x.status === 'fulfilled' ? x.value : []))
      const refus = lus.find((x): x is PromiseRejectedResult => x.status === 'rejected')
      // Un magasin sans écran relié à la régie répond 404 ou 422 : seul un refus général (session, régie absente) se dit.
      if (!ok.length && refus && ![404, 422].includes(statutHttp(refus.reason))) throw refus.reason
      return ok
    }
    lire()
      .then((liste) => vivant.current && setFilms({ cle: cleFilms, liste, erreur: liste.length ? '' : source === 'animation' ? 'Aucune animation à scènes dans la régie pour l’instant.' : 'Aucune vidéo à scènes ne passe en ce moment sur les écrans.' }))
      .catch((e: unknown) => vivant.current && setFilms({ cle: cleFilms, liste: [], erreur: `La régie : ${message(e)}` }))
  }, [cleFilms, films.cle, source, magasinConnu, boutiques])

  // L'animation enregistrée dans l'éditeur répond à « Laquelle ? ».
  const animationVue = useRef(0)
  useEffect(() => {
    if (!animation || !conv || animation.conv !== conv.id || animationVue.current === animation.n) return
    animationVue.current = animation.n
    void (async () => {
      const liste = await filmsStory(magasinConnu, 'animation').then((r) => r.films).catch(() => [] as FilmStory[])
      const f = liste.find((x) => x.id === animation.filmId)
      const choisi: FilmChoisi = { filmId: animation.filmId, nom: f?.name ?? 'Mon animation', duree: f?.duration ?? 0 }
      const actuelle = await lireConversation(conv.id).catch(() => conv)
      if (!vivant.current) return
      setConv(actuelle)
      if (actuelle.question?.cle === 'film') await envoyer(actuelle.question, JSON.stringify(choisi), choisi, `${choisi.nom} · story${choisi.duree ? ` · ${secondes(choisi.duree)}` : ''}`)
    })()
  }, [animation, conv?.id])

  /** Les choix montrés : ceux du serveur, et pour « Laquelle ? » les films de la régie avant eux. */
  function choixDe(question: QuestionCm): ChoixCm[] {
    if (question.cle !== 'film') return question.choix
    const liste = (films.cle === cleFilms ? films.liste : null) ?? []
    const libelle = ({ film: f, nom }: FilmMagasin) => (source === 'animation' ? `${f.name} · story · ${secondes(f.duration)}` : `${f.name}${nom ? ` · ${nom}` : ''}`)
    const deFilms = liste.map((x) => ({ valeur: JSON.stringify({ filmId: x.film.id, nom: x.film.name, duree: x.film.duration, m: x.magasin ?? '' }), libelle: libelle(x) }))
    const montres = tousFilms || deFilms.length <= 5 ? deFilms : deFilms.slice(0, 4)
    const plus = !tousFilms && deFilms.length > 5 ? [{ valeur: '__tous', libelle: `Voir les ${deFilms.length}` }] : []
    return [...montres, ...plus, ...question.choix]
  }

  async function envoyer(question: QuestionCm, valeurAffichee: string, valeur: unknown, dit: string) {
    if (!conv || occupe) return
    setOccupe(true)
    setErreur('')
    try {
      const suite = await repondre(conv.id, String(question.cle), valeur)
      if (!vivant.current) return
      setPasses((p) => [...p, { question, choix: choixDe(question), valeur: valeurAffichee, dit }])
      setConv(suite)
      setAutre(null)
      setChampAutre('')
      setSaisie('')
    } catch (e) {
      if (!vivant.current) return
      // 409 : la question a changé ailleurs (un autre onglet, un autre poste) — on relit où l'on en est.
      if (statutHttp(e) === 409) {
        const actuelle = await lireConversation(conv.id).catch(() => null)
        if (actuelle && vivant.current) setConv(actuelle)
      }
      setErreur(message(e))
    } finally {
      if (vivant.current) setOccupe(false)
    }
  }

  function choisir(question: QuestionCm, c: ChoixCm) {
    if (c.valeur === '__tous') {
      setTousFilms(true)
      return
    }
    if (question.cle === 'film' && c.valeur === 'creer') {
      creerAnimation()
      return
    }
    if ((question.cle === 'quand' || question.cle === 'boost') && c.valeur === 'autre') {
      setAutre(String(question.cle))
      return
    }
    if (question.cle === 'film') {
      const f = film(JSON.parse(c.valeur))
      if (f) void envoyer(question, c.valeur, { filmId: f.filmId, nom: f.nom, duree: f.duree } satisfies FilmChoisi, c.libelle)
      return
    }
    const dit = question.cle === 'type' ? TYPE_DIT[c.valeur] ?? c.libelle : c.libelle
    void envoyer(question, c.valeur, c.valeur, dit)
  }

  function validerAutre(question: QuestionCm) {
    if (question.cle === 'quand') {
      const v = champAutre.replace('T', ' ').slice(0, 16)
      if (!/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/.test(v)) return setErreur('Une date et une heure, dans le futur.')
      return void envoyer(question, 'autre', v, quandLisible(v))
    }
    const euros = Number(champAutre.replace(',', '.'))
    if (!(euros >= 1 && euros <= 200)) return setErreur('Un montant entre 1 € et 200 €.')
    const centimes = Math.round(euros * 100)
    void envoyer(question, 'autre', String(centimes), `${euros.toLocaleString('fr-BE')} €`)
  }

  /** Le champ libre : une réponse écrite (ou dictée), ou le libellé d'un choix. */
  function envoyerSaisie() {
    const t = saisie.trim()
    if (!q || !t) return
    const c = choixDe(q).find((x) => x.libelle.toLowerCase() === t.toLowerCase() || x.valeur.toLowerCase() === t.toLowerCase())
    if (c) return choisir(q, c)
    if (q.libre) return void envoyer(q, t, t, t)
    setErreur('Choisissez une des options proposées.')
  }

  function creerAnimation() {
    if (!conv) return
    publier({ regie: adresseEditeurStory(conv.id) })
    aller?.('instore')
  }

  async function recommencer() {
    if (!conv) return
    setOccupe(true)
    try {
      await abandonner(conv.id)
      const neuve = await ouvrirConversation({ origine, date, campagneId, filmId, magasin })
      if (!vivant.current) return
      setConv(neuve)
      setReprise(false)
      setPasses([])
      setErreur('')
    } catch (e) {
      if (vivant.current) setErreur(message(e))
    } finally {
      if (vivant.current) setOccupe(false)
    }
  }

  /** « Voir l'aperçu » : la régie rend la story (sondage toutes les 2 s, 120 s au plus), puis elle part à validation. */
  async function voirApercu() {
    if (!conv) return
    const filmChoisi = film(rep.film)?.filmId ?? conv.contexte?.filmId ?? filmId ?? ''
    if (!filmChoisi || !magasinConnu) {
      setErreur('Il me manque le film ou le magasin : je ne peux pas rendre la story.')
      return
    }
    const debut = Date.now()
    setErreur('')
    setRendu({ etat: 'rendu', secondes: 0 })
    try {
      const { id } = await lancerRendu(filmChoisi, magasinConnu)
      let r: RenduStory | null = null
      while (vivant.current) {
        await new Promise((ok) => window.setTimeout(ok, 2000))
        const s = Math.round((Date.now() - debut) / 1000)
        r = await lireRendu(id)
        if (r.status === 'pret' || r.status === 'erreur') break
        if (s >= 120) throw new Error('le rendu dépasse 120 s')
        if (vivant.current) setRendu({ etat: 'rendu', secondes: s })
      }
      if (!vivant.current || !r) return
      if (r.status === 'erreur' || !r.url) throw new Error(r.error || 'la régie n’a pas rendu de vidéo')
      setRendu({ etat: 'envoi', secondes: 0, story: r })
      await soumettre(conv.id, { video: r.url, apercu: r.apercu ?? '' })
      if (!vivant.current) return
      setRendu({ etat: 'envoye', secondes: 0, story: r })
      void charger()
    } catch (e) {
      if (vivant.current) setRendu((x) => ({ etat: 'erreur', secondes: 0, story: x?.story, erreur: message(e) }))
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
            .then((x) => setSaisie((d) => `${d ? `${d} ` : ''}${x.texte}`.trim()))
            .catch((e: unknown) => setErreur(message(e)))
        }
        rd.readAsDataURL(blob)
      }
      rec.current = r
      r.start()
      setEcoute(true)
      window.setTimeout(() => r.state === 'recording' && r.stop(), 60000)
    } catch (e) {
      setErreur(`Micro indisponible : ${message(e)}`)
    }
  }

  // Étape 3 : l'aperçu rendu et l'envoi au franchiseur (« Voir l'aperçu » se propose encore à l'étape 2, écran a2).
  const etape = !conv ? 1 : q ? ETAPE[String(q.cle)] ?? 1 : conv.statut === 'abandonnee' ? 1 : conv.statut === 'soumise' || rendu ? 3 : 2
  const titre = reprise ? 'Publication en cours' : 'Nouvelle publication'
  const connu = conv ? (reprise && conv.creeLe ? `Commencée ${depuis(conv.creeLe)} : ${conv.connu.replace(/^[^:]*:\s*/, '')}` : conv.connu) : ''
  const sourceDite = source === 'animation' ? 'l’animation' : 'la vidéo'

  return (
    <aside className="cmp" aria-label="Community manager · nouvelle publication">
      <div className="cmp-tete">
        <img src={PORTRAIT_CM} alt="" />
        <div>
          <b>{titre}</b>
          <small>Community manager · Facebook et Instagram</small>
        </div>
        <span className="sp" />
        <span className="et">Étape {etape} sur 3</span>
        <button type="button" className="x" aria-label="Fermer" onClick={onFerme}>
          ×
        </button>
      </div>
      {connu ? <div className="cmp-connu">{connuEnGras(connu)}</div> : null}

      <div className="cmp-fil" ref={fil}>
        {!conv && !erreur ? <div className="cmp-q">Je regarde où on en est…</div> : null}

        {passes.map((p, i) => (
          <PasseBloc key={i} passe={p} />
        ))}

        {q ? (
          <div className="cmp-q">
            {reprise && passes.length === 0 ? `On reprend où on s’était arrêtés. ${q.texte}` : q.texte}
            {q.cle === 'film' && films.cle === cleFilms && films.liste === null ? <div className="cmp-note">Je lis la régie…</div> : null}
            <div className="cmp-ch">
              {choixDe(q).map((c) => (
                <button
                  key={c.valeur}
                  type="button"
                  className={`cmp-b${autre === q.cle && c.valeur === 'autre' ? ' on' : ''}`}
                  disabled={occupe}
                  onClick={() => choisir(q, c)}
                >
                  {c.libelle}
                </button>
              ))}
            </div>
            {autre === q.cle ? (
              <div className="cmp-saisie">
                {q.cle === 'quand' ? (
                  <>
                    <input type="date" aria-label="Date" value={champAutre.slice(0, 10)} onChange={(e) => setChampAutre(`${e.target.value}T${champAutre.slice(11, 16)}`)} />
                    <Heure24 vide aria-label="Heure" value={champAutre.slice(11, 16)} onChange={(v) => setChampAutre(`${champAutre.slice(0, 10)}T${v}`)} />
                  </>
                ) : (
                  <input type="number" min={1} max={200} step={1} aria-label="Montant en euros" placeholder="Montant en €" value={champAutre} onChange={(e) => setChampAutre(e.target.value)} />
                )}
                <button type="button" className="cmp-b" disabled={occupe || !champAutre} onClick={() => validerAutre(q)}>
                  Valider
                </button>
              </div>
            ) : null}
            {q.note ? <div className="cmp-note">{q.note}</div> : null}
            {q.cle === 'film' && films.erreur ? <div className="cmp-err">{films.erreur}</div> : null}
            {q.cle === 'film' && q.choix.some((c) => c.valeur === 'creer') && source === 'animation' && !q.note ? (
              <div className="cmp-note">Créer une animation ouvre l’éditeur de film au format Story. Une fois enregistrée, on reprend ici.</div>
            ) : null}
            {reprise && passes.length === 0 ? (
              <button type="button" className="cmp-lien" disabled={occupe} onClick={() => void recommencer()}>
                Recommencer
              </button>
            ) : null}
          </div>
        ) : null}

        {conv?.statut === 'abandonnee' ? <div className="cmp-q">{conv.message || PHRASE_LOT1}</div> : null}

        {conv?.statut === 'en_cours' && !q ? (
          <div className="cmp-q">
            J’ai tout. Je passe {sourceDite} en story 9:16 (textes, prix et durée repris) et je l’envoie au franchiseur pour validation.
            {!rendu || rendu.etat === 'erreur' ? (
              <button type="button" className="cmp-go" onClick={() => void voirApercu()}>
                {rendu?.etat === 'erreur' ? 'Réessayer →' : 'Voir l’aperçu →'}
              </button>
            ) : null}
            {rendu?.etat === 'rendu' ? <div className="cmp-note">Je rends la story sur le serveur de la régie… {rendu.secondes ? `${rendu.secondes} s` : ''}</div> : null}
            {rendu?.etat === 'envoi' ? <div className="cmp-note">Story prête. Je l’envoie au franchiseur…</div> : null}
            {rendu?.etat === 'erreur' ? <div className="cmp-err">La story n’est pas partie : {rendu.erreur}</div> : null}
          </div>
        ) : null}

        {rendu?.story?.url ? (
          <div className="cmp-q">
            <div className="cmp-apercu">
              <div className="st">
                <video src={rendu.story.url} poster={rendu.story.apercu ?? undefined} autoPlay loop muted playsInline />
                <div className="z h" />
                <div className="z bas" />
              </div>
              <div className="st-c">
                <span>250 px</span>
                <span>300 px</span>
              </div>
            </div>
            <div className="cmp-note">Story · 1080 × 1920 · MP4</div>
          </div>
        ) : null}

        {conv?.statut === 'soumise' || rendu?.etat === 'envoye' ? (
          <div className="cmp-q">
            Envoyée au franchiseur pour validation. Rien ne part avant son accord ; refus ou expiration : rien n’est publié, rien n’est payé.
          </div>
        ) : null}

        {erreur ? <div className="cmp-err">{erreur}</div> : null}
      </div>

      <form
        className="cmp-pied"
        onSubmit={(e) => {
          e.preventDefault()
          envoyerSaisie()
        }}
      >
        <input className="in" placeholder="Réponds ou choisis une option" value={saisie} disabled={!q} onChange={(e) => setSaisie(e.target.value)} />
        <button type="button" className={`cmp-b${ecoute ? ' ecoute' : ''}`} disabled={!q} onClick={() => void dicter()}>
          {ecoute ? 'Stop' : 'Micro'}
        </button>
        <button type="submit" className="cmp-b" disabled={!q || occupe || !saisie.trim()}>
          Envoyer
        </button>
      </form>
    </aside>
  )
}

function PasseBloc({ passe }: { passe: Passe }) {
  return (
    <>
      <div className="cmp-q">
        {passe.question.texte}
        <div className="cmp-ch">
          {passe.choix
            .filter((c) => c.valeur !== '__tous')
            .map((c) => (
              <button key={c.valeur} type="button" className={`cmp-b${c.valeur === passe.valeur ? ' on' : ''}`} disabled>
                {c.libelle}
              </button>
            ))}
        </div>
        {passe.question.note ? <div className="cmp-note">{passe.question.note}</div> : null}
      </div>
      <div className="cmp-r">{passe.dit}</div>
    </>
  )
}

/** « Depuis le calendrier : lundi 21 décembre » : ce qui suit les deux-points est en gras, élément par élément. */
function connuEnGras(t: string) {
  const i = t.indexOf(' : ')
  if (i < 0) return t
  const tete = t.slice(0, i + 3)
  const parts = t.slice(i + 3).split(' · ')
  return (
    <>
      {tete}
      {parts.map((p, k) => (
        <span key={k}>
          {k ? ' · ' : ''}
          <b>{p}</b>
        </span>
      ))}
    </>
  )
}

/** `2026-12-17 17:12:00` → « hier à 17:12 », « aujourd’hui à 9:05 », « le 15 déc. à 10:00 ». */
function depuis(v: string): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(v)
  if (!m) return ''
  const jour = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]))
  const auj = new Date()
  auj.setHours(0, 0, 0, 0)
  const ecart = Math.round((auj.getTime() - jour.getTime()) / 864e5)
  const h = `${m[4]}:${m[5]}`
  if (ecart === 0) return `aujourd’hui à ${h}`
  if (ecart === 1) return `hier à ${h}`
  return `le ${jour.getDate()} ${MOIS[jour.getMonth()]} à ${h}`
}

