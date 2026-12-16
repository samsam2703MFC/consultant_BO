import { useEffect, useMemo, useRef, useState } from 'react'
import type { ReactNode } from 'react'
import './trooper-post.css'
import { DAYS, addDays, at, check, creerPost, d2, dLabel, dShort, iso, langues, lienFranchise, media, pad } from '../../lib/franchise/store'
import type { EtatFranchise, Modele, SaisiePost } from '../../lib/franchise/store'
import { datesPeriode, finPeriode } from '../../lib/franchise/store'
import { ErreurFranchise, lireTrooper, lireVues, photoLocale, trooperLien, trooperPub, trooperTextes } from '../../lib/franchise/api'
import { CHAMPS_DIAPO, FAMILLES, GABARITS_BILAN, carrouselPossible, carrouselPropose, diaposCarrousel, gabaritServeur, gabaritsPour, pdfA4, rendre, rendreCarrousel, telecharger } from '../../lib/franchise/trooper'
import type { BudgetsPub, ChampDiapo, GrillePub, OptionPub, DiapoTr, DonneesVisuel, Famille, LienPartage, ProduitTr, Proposition, Propositions, TextesTr, TextesVisuel } from '../../lib/franchise/trooper'
import { GABARITS_BILAN as MODELES_BILAN } from '../social/montage'
import type { DiapoBilan, GabaritBilan } from '../social/montage'

/**
 * « Créer un post » avec Trooper, le community manager du réseau (04/12/2026 ; maquette : docs/maquettes/trooper-cm/).
 * Quatre étapes : quoi publier (ses propositions de la semaine, « autre chose », un lien Instagram ou Facebook partagé),
 * le visuel (tous les gabarits : ses modèles, le visuel des posts du réseau, les gabarits chiffre ; l'affiche A4 en PDF),
 * les infos (les textes dans la langue de la Page, le lien), quand (la date, la répétition, un texte par date). Le post
 * part avec le modèle du réseau « Avec Trooper » : le serveur revérifie toutes les règles de l'espace.
 */

export interface TrooperPostProps {
  etat: EtatFranchise
  modele: Modele
  /** L'éditeur actuel (« Moi-même »). */
  onMoiMeme: () => void
  /** L'agent Trooper, le chat qui demande combien de posts et quels jours (AssistantCM), par lequel « Créer un post » s'ouvre. */
  onSemaine?: () => void
  onCalendrier?: (query: string) => void
}

type Etape = 'quoi' | 'visuel' | 'infos' | 'quand'
const ETAPES: [Etape, string][] = [
  ['quoi', 'Quoi publier'],
  ['visuel', 'Le visuel'],
  ['infos', 'Les infos'],
  ['quand', 'Quand'],
]
const TYPES: Record<string, string> = {
  gamme: 'Gamme de saison',
  promotion: 'Promotion du réseau',
  operation: 'Opération du réseau',
  chiffre: 'Votre caisse',
  lien: 'Lien partagé',
  'autre-produit': 'Un produit',
  'autre-annonce': 'Une annonce',
  'autre-photo': 'Votre photo',
}
const REPETITIONS: [string, string][] = [
  ['une', 'Une fois'],
  ['semaine', 'Chaque semaine'],
  ['2semaines', 'Toutes les 2 semaines'],
  ['jour', 'Chaque jour'],
  ['mois', 'Chaque mois'],
]
const BASE = import.meta.env.BASE_URL || '/'
const message = (e: unknown) => (e instanceof Error ? e.message : String(e)) || 'erreur'
const norm = (x: string) =>
  String(x || '')
    .toLowerCase()
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
const INTERDIT = /https?:\/\/|www\.|@\w|#\w/i
const MOIS = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre']
/** Un montant en euros, à la belge : « 15 € », « 12,50 € », « 1.500 € ». */
const euros = (v: number) => {
  const [e, c] = (Math.round(v * 100) / 100).toFixed(2).split('.')
  return `${e.replace(/\B(?=(\d{3})+(?!\d))/g, '.')}${c === '00' ? '' : `,${c}`} €`
}
const nombre = (v: number) => String(Math.round(v)).replace(/\B(?=(\d{3})+(?!\d))/g, '.')

/** Les langues du visuel : celle de la Page d'abord ; une boutique néerlandophone garde le français dessous (comme le serveur). */
function languesVisuel(l: string[]): string[] {
  const l0 = l[0] || 'fr'
  const deux = l0 === 'nl' ? 'fr' : l.includes('nl') ? 'nl' : null
  return deux ? [l0, deux] : [l0]
}

/** Le premier créneau permis par les règles du réseau. */
function premierCreneau(e: EtatFranchise): { date: string; time: string } {
  const r = e.rules
  const start = new Date(Date.now() + r.delaiMinHeures * 3600000 + 5 * 60000)
  for (let i = 0; i <= r.horizonJours; i++) {
    const d = new Date(start)
    d.setDate(start.getDate() + i)
    if (!(r.jours || []).includes(d.getDay())) continue
    let t = i === 0 ? `${pad(d.getHours())}:${pad((Math.ceil(d.getMinutes() / 15) * 15) % 60)}` : ''
    if (i === 0 && d.getMinutes() > 45) t = `${pad(d.getHours() + 1)}:00`
    if (!t || t < r.heureMin) t = r.heureMin < '09:00' && r.heureMax >= '09:00' ? '09:00' : r.heureMin
    if (t > r.heureMax) continue
    return { date: iso(d), time: t }
  }
  return { date: iso(start), time: r.heureMin }
}

/** Une photo importée, réduite à 2048 px (JPEG). */
function lirePhoto(file: File | undefined): Promise<string | null> {
  return new Promise((res) => {
    if (!file || !/^image\//.test(file.type)) return res(null)
    const rd = new FileReader()
    rd.onerror = () => res(null)
    rd.onload = () => {
      const img = new Image()
      img.onerror = () => res(null)
      img.onload = () => {
        const k = Math.min(1, 2048 / Math.max(img.width, img.height))
        const c = document.createElement('canvas')
        c.width = Math.round(img.width * k)
        c.height = Math.round(img.height * k)
        c.getContext('2d')?.drawImage(img, 0, 0, c.width, c.height)
        res(c.toDataURL('image/jpeg', 0.88))
      }
      img.src = String(rd.result)
    }
    rd.readAsDataURL(file)
  })
}

/** Trooper qui parle : son portrait (le community manager de Troop, MET-26) et sa bulle. */
function Bulle({ children }: { children: ReactNode }) {
  return (
    <div className="ftr__tr">
      <img className="ftr__portrait" src={`${BASE}img/trooper/community-manager.svg`} alt="" />
      <div className="ftr__dit">
        <span className="ftr__nom">Trooper · community manager</span>
        {children}
      </div>
    </div>
  )
}

function Bloc({ titre, children, aide }: { titre: string; children: ReactNode; aide?: string }) {
  return (
    <section className="card fpub__bloc">
      <span className="fpub__etiquette" title={aide}>
        {titre}
      </span>
      {children}
    </section>
  )
}

/** La vignette d'une proposition : le chiffre, ou la photo du premier produit. */
function Vignette({ p }: { p: Proposition }) {
  const l0 = p.chiffre?.lignes[0]
  if (l0)
    return (
      <span className="ftr__vign ftr__vign--chiffre">
        <b>{new Intl.NumberFormat('fr-BE').format(l0.valeur)}</b>
        <span>{l0.nom}</span>
      </span>
    )
  const x = p.produits[0]
  const src = x ? x.photo || media(x.img) : ''
  return src ? <img className="ftr__vign" src={src} alt="" /> : <span className="ftr__vign ftr__vign--vide">{TYPES[p.type] || p.type}</span>
}

const vide: TextesVisuel = { surtitre: '', titre: '', quand: '', grand: '', phrase: '', encadre: '', fin: '' }
/** Un post d'une série : son texte (par langue de la Page), les textes de son visuel, ses produits (le mis en avant d'abord), son gabarit. */
interface PostSerie {
  textes: Record<string, string>
  visuel: Record<string, TextesVisuel>
  produits: string[]
  /** Vide : celui que Trooper propose pour cette date (le gabarit choisi, puis les autres, à tour de rôle). */
  gabarit: string
}
/** Une liste tournée de i crans : l'élément i d'abord. */
const tourner = <T,>(l: T[], i: number): T[] => (l.length ? l.slice(i % l.length).concat(l.slice(0, i % l.length)) : [])
const CHAMPS_VISUEL: [keyof TextesVisuel, string, number][] = [
  ['titre', 'Titre', 28],
  ['surtitre', 'Accroche', 40],
  ['quand', 'Quand', 40],
  ['grand', 'En grand', 8],
  ['phrase', 'Phrase', 60],
  ['encadre', 'Encadré', 48],
  ['fin', 'Mot de la fin', 40],
]

/**
 * La pub d'un post en euros payés à Meta (12/12/2026, maquette consultant_BO panel/docs/maquettes/pub-euros-meta) :
 * un montant par jour × une durée, le total, puis ce qui reste du budget pub du mois de la boutique. Une case qui
 * dépasse ce qui reste (Troop ne la propose pas) est éteinte, avec sa raison.
 */
function GrillePubVue({ grille: g, choix, conseil, raison, pubDe, choisir, habituel }: {
  grille: GrillePub
  choix: OptionPub | null
  conseil: number
  raison: string
  pubDe: (parJour: number, jours: number) => OptionPub | null
  choisir: (parJour: number | null, jours: number | null) => void
  habituel: { personnes: number; posts: number } | null
}) {
  const nomMois = (MOIS[Number(g.mois.mois.slice(5, 7)) - 1] ?? g.mois.mois).toLowerCase()
  const de = (m: string) => (/^[aeiouy]/i.test(m) ? `d’${m}` : `de ${m}`)
  const pj = choix?.parJour ?? (choix ? choix.montant / Math.max(1, choix.jours) : null)
  const joursChoix = choix?.jours ?? null
  const durees = g.durees.filter((j) => j <= g.joursMax)
  const dureesVues = durees.length ? durees : [g.joursMax]
  const ceMontant = choix ? choix.montant : 0
  const apres = Math.max(0, g.mois.reste - ceMontant)
  const pct = (v: number) => (g.mois.plafond > 0 ? Math.min(100, Math.max(0, (v / g.mois.plafond) * 100)) : 0)
  const conseilPj = conseil > 1 ? Math.floor(conseil / 100) / 100 : null
  const fin = joursChoix ? new Date(Date.now() + (joursChoix - 1) * 86400000) : null
  return (
    <div className="bpg">
      <div className="bpg__lab">Par jour</div>
      <div className="bpg__cases">
        <button type="button" className={`bpg__case${!choix ? ' is-on' : ''}`} aria-pressed={!choix} onClick={() => choisir(null, null)}>
          <b>Sans pub</b>
          <span>{habituel ? `environ ${nombre(habituel.personnes)} personnes` : 'vos abonnés'}</span>
        </button>
        {g.montants.map((m) => {
          const ok = !raison && dureesVues.some((j) => pubDe(m, j))
          const on = pj !== null && Math.abs(pj - m) < 0.005
          return (
            <button key={m} type="button" className={`bpg__case${on ? ' is-on' : ''}`} aria-pressed={on} disabled={!ok}
              title={ok ? undefined : raison || `Dépasse ce qui reste du budget pub ${de(nomMois)}`} onClick={() => choisir(m, null)}>
              <b>{euros(m)}</b>
              <span>{conseilPj !== null && Math.abs(conseilPj - m) < 0.005 ? 'conseillé' : 'par jour'}</span>
            </button>
          )
        })}
      </div>
      <div className="bpg__lab">Pendant</div>
      <div className="bpg__cases">
        {dureesVues.map((j) => {
          const ok = pj !== null && !!pubDe(pj, j)
          const on = joursChoix === j
          return (
            <button key={j} type="button" className={`bpg__case bpg__case--j${on ? ' is-on' : ''}`} aria-pressed={on} disabled={!ok}
              title={pj === null ? 'Choisissez d’abord un montant par jour' : ok ? undefined : `Dépasse ce qui reste du budget pub ${de(nomMois)}`}
              onClick={() => pj !== null && choisir(pj, j)}>
              <b>{j} jours</b>
            </button>
          )
        })}
      </div>
      {g.durees.some((j) => j > g.joursMax) ? <span className="muted fpub__petit">Pas plus de {g.joursMax} jour{g.joursMax > 1 ? 's' : ''} : la promotion du post finit avant.</span> : null}
      {choix ? (
        <div className="bpg__tot">
          <b>{euros(choix.montant)}</b> payés à Meta · {euros(pj ?? 0)} × {choix.jours} jours
          {fin ? `, jusqu’au ${fin.getDate()} ${MOIS[fin.getMonth()].toLowerCase()}` : ''} · {choix.rayon} km autour de la boutique · Facebook
          {choix.portee != null ? <span>environ {nombre(choix.portee)} personnes, estimation de Meta</span> : null}
        </div>
      ) : null}
      {raison ? <span className="muted fpub__petit">{raison}</span> : null}
      <div className="bpg__mois">
        <div className="bpg__mois-t">
          <span>Budget pub {de(nomMois)}</span>
          <span>
            reste <b className={apres < 10 ? 'is-bas' : ''}>{euros(apres)}</b> sur {euros(g.mois.plafond)}
          </span>
        </div>
        <div className="bpg__barre" aria-hidden="true">
          <i style={{ width: `${pct(g.mois.engage)}%` }} />
          <i className="is-ce" style={{ width: `${pct(ceMontant)}%` }} />
        </div>
        <div className="bpg__mois-d">
          {euros(g.mois.engage)} déjà engagés{g.mois.posts ? ` (${g.mois.posts} post${g.mois.posts > 1 ? 's' : ''})` : ''}
          {choix ? `, ${euros(choix.montant)} avec celui-ci` : ''}. Plafonds du réseau : {euros(g.jourMax)} par jour et par post, {euros(g.mois.plafond)} par mois.
        </div>
      </div>
      <div className="bpg__regle">Euros payés à Meta, à part du budget IA de Trooper. Si le post ne part pas, le montant revient au budget pub.</div>
    </div>
  )
}

export default function TrooperPost({ etat, modele, onMoiMeme, onSemaine, onCalendrier }: TrooperPostProps) {
  const r = etat.rules
  const langs = langues(etat)
  const vlangs = languesVisuel(langs)
  const [props, setProps] = useState<Propositions | null>(null)
  const [errProps, setErrProps] = useState('')
  const [etape, setEtape] = useState<Etape>('quoi')
  const [prop, setProp] = useState<Proposition | null>(null)
  const [tx, setTx] = useState<TextesTr | null>(null)
  const [occupe, setOccupe] = useState('')
  const [erreurs, setErreurs] = useState<string[]>([])
  // « Autre chose »
  const [autre, setAutre] = useState<'' | 'produit' | 'annonce' | 'photo'>('')
  const [q, setQ] = useState('')
  const [phrase, setPhrase] = useState('')
  // Le lien partagé
  const [url, setUrl] = useState('')
  const [note, setNote] = useState('')
  const [lien, setLien] = useState<LienPartage | null>(null)
  // Le visuel
  const [gabarit, setGabarit] = useState('annonce-4x5')
  const [vis, setVis] = useState<Record<string, TextesVisuel>>({})
  const [choisis, setChoisis] = useState<string[]>([])
  const [photoBoutique, setPhotoBoutique] = useState<string | null>(null)
  const [photos, setPhotos] = useState<Record<string, string>>({})
  const [format, setFormat] = useState<'post' | 'story' | 'post_story' | 'carrousel'>('post')
  // Le carrousel : les diapositives de Trooper (réécrites par la boutique), et leur dernier rendu.
  const [diapos, setDiapos] = useState<DiapoTr[]>([])
  const [car, setCar] = useState<{ diapos: DiapoBilan[]; images: string[] }>({ diapos: [], images: [] })
  const carrousel = format === 'carrousel'
  const [formatReseau, setFormatReseau] = useState('portrait')
  const [apercus, setApercus] = useState<Record<string, string>>({})
  // Les infos
  const [textes, setTextes] = useState<Record<string, string>>({})
  const [titre, setTitre] = useState('')
  const [lienPost, setLienPost] = useState(modele.link ? 'modele' : 'webshop')
  // Quand
  const slot = useMemo(() => premierCreneau(etat), [etat])
  const [date, setDate] = useState(slot.date)
  const [time, setTime] = useState(slot.time)
  const [fb, setFb] = useState(!!(modele.fb && r.fb && etat.shop.fb === 'connected'))
  const [ig, setIg] = useState(!!(modele.ig && r.ig && etat.shop.igs === 'connected'))
  const [rec, setRec] = useState('une')
  /** La fin de la période d'une série (« entre le … et le … ») ; vide : la fin du mois en cours. */
  const [au, setAu] = useState('')
  const [differents, setDifferents] = useState(true)
  /** La série : un post différent à chaque date, préparé par Trooper. */
  const [serie, setSerie] = useState<PostSerie[] | null>(null)
  const [apercusSerie, setApercusSerie] = useState<string[]>([])
  const [ouvert, setOuvert] = useState(-1)
  /** Le budget pub : les trois budgets de Trooper, celui choisi (0 : celui qu'il conseille), la portée habituelle des posts. */
  const [pubs, setPubs] = useState<BudgetsPub | null>(null)
  const [errPub, setErrPub] = useState('')
  const [pubN, setPubN] = useState(0)
  const [habituel, setHabituel] = useState<{ personnes: number; posts: number } | null>(null)

  const lire = (relire = false) => {
    setErrProps('')
    lireTrooper<Propositions>(relire)
      .then(setProps)
      .catch((e) => setErrProps(message(e)))
  }
  useEffect(() => lire(), [])

  // Le catalogue de la boutique, au format de Trooper.
  const catalogue: ProduitTr[] = useMemo(
    () =>
      etat.catalogue.map((c) => ({
        id: c.id,
        apiId: c.apiId != null ? Number(c.apiId) : null,
        nom: c.name,
        nomNl: c.nameNl || c.name,
        prix: c.price || '',
        photo: c.photo || null,
        img: c.img || '',
        gamme: c.gamme || '',
      })),
    [etat.catalogue],
  )
  const tous = useMemo(() => {
    const m = new Map<string, ProduitTr>()
    for (const x of (prop?.produits ?? []).concat(catalogue)) if (!m.has(x.id)) m.set(x.id, x)
    return m
  }, [prop, catalogue])
  const produits: ProduitTr[] = useMemo(() => choisis.map((id) => tous.get(id)).filter((x): x is ProduitTr => !!x), [choisis, tous])

  // Les photos du webshop des produits choisis, rapatriées par le module (sinon le visuel ne s'exporte pas).
  useEffect(() => {
    let vivant = true
    for (const p of produits) {
      const src = p.photo
      if (!src || photos[src]) continue
      photoLocale(src)
        .then((d) => vivant && setPhotos((x) => ({ ...x, [src]: d })))
        .catch(() => {})
    }
    for (const l of prop?.chiffre?.lignes ?? []) {
      const src = l.photo
      if (!src || photos[src]) continue
      photoLocale(src)
        .then((d) => vivant && setPhotos((x) => ({ ...x, [src]: d })))
        .catch(() => {})
    }
    return () => {
      vivant = false
    }
  }, [produits, prop, photos])

  const donnees: DonneesVisuel | null = useMemo(
    () =>
      prop
        ? {
            boutique: { nom: etat.shop.name, adresse: etat.shop.address || '' },
            langues: vlangs,
            textes: vis,
            produits,
            photos,
            photoBoutique,
            chiffre: prop.chiffre,
          }
        : null,
    // vlangs suit etat.shop.langs
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [prop, vis, produits, photos, photoBoutique, etat.shop],
  )
  const gabarits = useMemo(() => (prop ? gabaritsPour(prop, !!photoBoutique) : []), [prop, photoBoutique])

  // Les aperçus des gabarits, redessinés (un court délai) quand les textes, les produits ou les photos changent.
  const cle = JSON.stringify([donnees && { ...donnees, photos: Object.keys(photos).length }, formatReseau, gabarits.map((g) => g.id)])
  const dernier = useRef(0)
  useEffect(() => {
    if (!donnees || etape === 'quoi') return
    const n = ++dernier.current
    const t = setTimeout(async () => {
      for (const g of [gabarits.find((x) => x.id === gabarit), ...gabarits.filter((x) => x.id !== gabarit)]) {
        if (!g || n !== dernier.current) continue
        try {
          const src = await rendre(g.id, donnees, 'post', formatReseau)
          if (n === dernier.current) setApercus((x) => ({ ...x, [g.id]: src }))
        } catch {
          /* aperçu manquant */
        }
      }
    }, 350)
    return () => clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [cle, etape])

  // Le carrousel : proposé par Trooper la première fois, redessiné (un court délai) quand une diapositive change.
  useEffect(() => {
    if (carrousel && prop && donnees && !diapos.length) setDiapos(carrouselPropose(prop, donnees))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [carrousel, prop, !!donnees, diapos.length])
  const cleCar = JSON.stringify([diapos, donnees && { ...donnees, photos: Object.keys(photos).length }])
  const dernierCar = useRef(0)
  useEffect(() => {
    if (!carrousel || !donnees || !diapos.length || etape === 'quoi') return
    const n = ++dernierCar.current
    const t = setTimeout(async () => {
      try {
        const { diapos: ds, banque } = await diaposCarrousel(diapos, donnees)
        const images = await rendreCarrousel(ds, banque)
        if (n === dernierCar.current) setCar({ diapos: ds, images })
      } catch {
        /* aperçu manquant */
      }
    }, 400)
    return () => clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [cleCar, carrousel, etape])
  const changerDiapo = (i: number, f: (x: DiapoTr) => DiapoTr) => setDiapos((l) => l.map((x, j) => (j === i ? f(x) : x)))
  const deplacerDiapo = (i: number, k: number) =>
    setDiapos((l) => {
      const j = i + k
      if (j < 0 || j >= l.length) return l
      const m = [...l]
      ;[m[i], m[j]] = [m[j], m[i]]
      return m
    })

  // ----- Choisir une proposition : Trooper écrit -----
  async function choisir(p: Proposition, extra: { produits?: string[]; phrase?: string; photo?: string | null } = {}) {
    setErreurs([])
    setOccupe('Trooper écrit les textes…')
    try {
      const ids = extra.produits ?? p.produits.slice(0, 3).map((x) => x.id)
      const g0 = gabaritsPour(p, !!extra.photo)[0]?.id ?? 'annonce-4x5'
      const t = await trooperTextes<TextesTr>({ id: p.id, produits: ids, phrase: extra.phrase ?? '', gabarit: gabaritServeur(g0) })
      const pp = { ...t.proposition, produits: t.proposition.produits?.length ? t.proposition.produits : p.produits }
      setProp(pp)
      setTx(t)
      setChoisis(ids)
      setPhotoBoutique(extra.photo ?? null)
      setGabarit(gabaritsPour(pp, !!extra.photo)[0]?.id ?? g0)
      const v: Record<string, TextesVisuel> = {}
      for (const L of vlangs) v[L] = { ...vide, ...(t.visuel[L] ?? {}) }
      setVis(v)
      const tt: Record<string, string> = {}
      for (const L of langs) tt[L] = t.textes[L]?.[0] ?? ''
      setTextes(tt)
      setTitre(pp.titre.slice(0, 120))
      setSerie(null)
      setApercus({})
      setDiapos([])
      setCar({ diapos: [], images: [] })
      if (format === 'carrousel' && !carrouselPossible(pp, !!extra.photo)) setFormat('post')
      setEtape('visuel')
      window.scrollTo({ top: 0, behavior: 'smooth' })
    } catch (e) {
      setErreurs([message(e)])
    } finally {
      setOccupe('')
    }
  }

  async function partagerLien() {
    if (!url.trim()) return
    setErreurs([])
    setOccupe('Trooper lit le lien…')
    try {
      setLien(await trooperLien<LienPartage>({ url: url.trim(), note: note.trim() }))
    } catch (e) {
      setLien(null)
      setErreurs([message(e)])
    } finally {
      setOccupe('')
    }
  }

  // ----- La série : entre le … et le … (par défaut, jusqu'à la fin du mois en cours), un texte par date -----
  const minDate = iso(new Date(Date.now() + r.delaiMinHeures * 3600000))
  const maxDate = addDays(etat.today, r.horizonJours)
  const finDuMois = (j: string) => {
    const x = d2(j)
    return iso(new Date(x.getFullYear(), x.getMonth() + 1, 0))
  }
  // Une gamme ou une promotion qui finit avant : la série s'arrête avec elle.
  const finProp = prop?.au && prop.type !== 'chiffre' && prop.au >= date ? prop.au : ''
  const jusqua = finPeriode(etat, date, au, finProp)
  const dates = datesPeriode(date, rec, jusqua)
  const cleDates = dates.join(',')
  const cleSerie = [prop?.id ?? '', cleDates, choisis.join(','), photoBoutique ? 'photo' : ''].join('|')
  const demande = useRef(0)
  useEffect(() => {
    // Une préparation en cours pour l'ancienne période est oubliée.
    demande.current++
    setOccupe((o) => (o.startsWith('Trooper prépare') ? '' : o))
    setSerie(null)
    setApercusSerie([])
    setOuvert(-1)
  }, [cleSerie])
  const recMax = Number(r.recurrenceMax) || 0
  const avisSerie =
    rec === 'une'
      ? ''
      : dates.length < 2
        ? 'Une seule date dans cette période : allongez-la, ou publiez une fois.'
        : dates.length > recMax
          ? `Le réseau permet ${recMax} posts au plus dans une série : raccourcissez la période (${dates.length} dates).`
          : ''
  // Trooper prépare la série dès que la période tient dans les règles : un post différent à chaque date
  // (son texte, le visuel de son produit). Une réponse arrivée après un changement de période est ignorée.
  const enSerie = rec !== 'une' && differents && !avisSerie && dates.length >= 2

  // ----- Le budget pub : Trooper propose trois budgets, dans le budget du mois de la boutique -----
  // La pub dure 7 jours au plus, et pas au-delà de la fin de la promotion (le serveur fait le même calcul).
  const finPub = prop?.offre?.au || ''
  const joursPub = Math.max(1, Math.min(7, finPub ? Math.round((d2(finPub).getTime() - d2(date).getTime()) / 86400000) + 1 : 7))
  const demandePub = useRef(0)
  const lirePub = () => {
    const n = ++demandePub.current
    setErrPub('')
    trooperPub<BudgetsPub>(joursPub)
      .then((d) => n === demandePub.current && setPubs(d))
      .catch((e) => n === demandePub.current && setErrPub(message(e)))
  }
  useEffect(() => {
    if (etape !== 'quand') return
    const t = setTimeout(lirePub, 300)
    return () => clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [etape, joursPub])
  // « Sans pub » : la portée habituelle des posts Facebook de la boutique (la médiane de ses posts des 28 derniers jours, lue chez Meta).
  const vuesLues = useRef(false)
  useEffect(() => {
    if (etape !== 'quand' || vuesLues.current) return
    vuesLues.current = true
    lireVues<{ publications?: { channel?: string; personnes?: number | null }[] }>(28)
      .then((v) => {
        const l = (v.publications ?? [])
          .filter((x) => x.channel === 'Facebook' && typeof x.personnes === 'number')
          .map((x) => Number(x.personnes))
          .sort((a, b) => a - b)
        if (!l.length) return
        const m = l.length % 2 ? l[(l.length - 1) / 2] : (l[l.length / 2 - 1] + l[l.length / 2]) / 2
        setHabituel({ personnes: m >= 100 ? Math.round(m / 10) * 10 : Math.round(m), posts: l.length })
      })
      .catch(() => {})
  }, [etape])
  // Une pub sponsorise un seul post Facebook ; sinon seul « Sans pub » reste, et la raison s'affiche.
  const fbOn = fb && etat.shop.fb === 'connected'
  const raisonPub = !pubs
    ? ''
    : !pubs.ouvert
      ? pubs.raison || 'La pub n’est pas ouverte pour cet espace.'
      : rec !== 'une' && dates.length > 1
        ? 'Une pub accompagne un seul post : sans répétition.'
        : !fbOn
          ? 'La pub sponsorise le post Facebook de votre Page : cochez Facebook.'
          : format === 'story'
            ? 'Une story seule ne se sponsorise pas : choisissez un post.'
            : pubs.grille
              ? pubs.grille.mois.plafond <= 0
                ? 'La pub des posts est fermée par le réseau ce mois-ci.'
                : !pubs.options.some((o) => o.n > 1)
                  ? `Le budget pub du mois est utilisé : il reste ${euros(pubs.grille.mois.reste)}.`
                  : ''
              : pubs.budget.epuise
                ? 'Le budget du mois de Trooper est épuisé pour votre boutique.'
                : ''
  const choixPub = (!raisonPub && pubs?.options.find((o) => o.n > 1 && o.n === (pubN || pubs.conseil))) || null
  // La grille (12/12/2026) : un montant par jour × une durée ; l'option est celle de Troop, n = centimes par jour × 100 + jours.
  const nPub = (parJour: number, jours: number) => Math.round(parJour * 100) * 100 + jours
  const pubDe = (parJour: number, jours: number) => pubs?.options.find((o) => o.n === nPub(parJour, jours)) || null
  const choisirPub = (parJour: number | null, jours: number | null) => {
    const g = pubs?.grille
    if (!g) return
    if (parJour === null) return setPubN(1)
    const j = jours ?? choixPub?.jours ?? g.conseil.jours
    // la durée gardée si l'option existe ; sinon la plus longue qui tient
    const o = pubDe(parJour, j) || [...g.durees].reverse().map((d) => pubDe(parJour, d)).find(Boolean) || null
    if (o) setPubN(o.n)
  }
  async function preparerSerie() {
    if (!prop) return
    const n = ++demande.current
    setErreurs([])
    setOccupe(`Trooper prépare les ${dates.length} posts…`)
    try {
      const t = await trooperTextes<TextesTr>({ id: prop.id, n: dates.length, dates, produits: choisis, phrase: prop.phrase ?? '', gabarit: carrousel ? 'carrousel' : gabaritServeur(gabarit) })
      if (n !== demande.current) return
      setSerie(
        dates.map((_, i) => ({
          textes: Object.fromEntries(langs.map((L) => [L, t.serie?.[L]?.[i] ?? textes[L] ?? ''])),
          visuel: Object.fromEntries(vlangs.map((L) => [L, { ...vide, ...(t.serieVisuel?.[L]?.[i] ?? vis[L] ?? {}) }])),
          produits: (t.serieProduits?.[i] ?? tourner(choisis, i)).filter((id) => tous.has(id)),
          gabarit: '',
        })),
      )
      setApercusSerie([])
    } catch (e) {
      if (n === demande.current) setErreurs([message(e)])
    } finally {
      if (n === demande.current) setOccupe('')
    }
  }
  useEffect(() => {
    if (etape !== 'quand' || !enSerie || serie) return
    const t = setTimeout(preparerSerie, 700)
    return () => clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [etape, enSerie, serie, cleSerie])

  // Le gabarit de chaque date : celui choisi d'abord, puis les autres de sa famille, puis les autres, à tour de rôle.
  const ordreGabarits = useMemo(() => {
    const g0 = gabarits.find((x) => x.id === gabarit) ?? gabarits[0]
    if (!g0) return []
    return [g0, ...gabarits.filter((x) => x.famille === g0.famille && x.id !== g0.id), ...gabarits.filter((x) => x.famille !== g0.famille)].map((x) => x.id)
  }, [gabarits, gabarit])
  const gabaritDe = (i: number) => serie?.[i]?.gabarit || ordreGabarits[i % Math.max(1, ordreGabarits.length)] || gabarit
  const donneesDe = (i: number, ph: Record<string, string> = photos): DonneesVisuel | null => {
    const x = serie?.[i]
    if (!donnees || !x) return donnees
    return {
      ...donnees,
      photos: ph,
      textes: x.visuel,
      produits: x.produits.map((id) => tous.get(id)).filter((y): y is ProduitTr => !!y),
      chiffre: prop?.chiffre ? { ...prop.chiffre, lignes: tourner(prop.chiffre.lignes, i) } : undefined,
    }
  }
  // Les visuels de la série, redessinés (un court délai) quand un post change.
  const cleApercus = JSON.stringify([serie, ordreGabarits, formatReseau, Object.keys(photos).length, !!photoBoutique])
  const dernierSerie = useRef(0)
  useEffect(() => {
    if (!serie || etape !== 'quand' || !enSerie || carrousel) return
    const n = ++dernierSerie.current
    const t = setTimeout(async () => {
      for (let i = 0; i < serie.length; i++) {
        const d = donneesDe(i)
        if (!d || n !== dernierSerie.current) return
        try {
          const src = await rendre(gabaritDe(i), d, 'post', formatReseau)
          if (n === dernierSerie.current) setApercusSerie((x) => Object.assign([...x], { [i]: src }))
        } catch {
          /* aperçu manquant */
        }
      }
    }, 300)
    return () => clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [cleApercus, etape, enSerie])
  const changerPost = (i: number, f: (x: PostSerie) => PostSerie) => setSerie((s) => (s ? s.map((x, j) => (j === i ? f(x) : x)) : s))

  // ----- Le corps envoyé au serveur -----
  const p0 = produits[0] ?? null
  const corps = (): SaisiePost => {
    const s = enSerie && serie && serie.length === dates.length ? serie : null
    const base = titre.trim() || prop?.titre || ''
    // Le nom du produit, sans sa précision (« Bûche Chocolat », pas « … - 4/6 personnes »).
    const nomDe = (x: PostSerie) => ((x.produits[0] ? tous.get(x.produits[0])?.nom : '') || '').replace(/\s+[-–].*$/, '')
    const textesSerie = s
      ? s.map((x) => ({
          texte: langs.includes('fr') ? x.textes.fr || '' : '',
          texteNl: langs.includes('nl') ? x.textes.nl || '' : '',
          titre: choisis.length > 1 && !carrousel && nomDe(x) ? `${base} · ${nomDe(x)}`.slice(0, 120) : '',
        }))
      : undefined
    // Le produit mis en avant à chaque date (une promotion garde le sien : le serveur le refuse autrement).
    // Un carrousel est le même à chaque date : il garde ses produits.
    const produitsSerie = s && choisis.length > 1 && !prop?.offre && !carrousel ? s.map((x) => x.produits[0] ?? '') : undefined
    return {
      template: modele.id,
      product: p0?.id ?? null,
      link: lienPost,
      fb,
      ig,
      date,
      time,
      offre: prop?.offre ? { genre: 'promotion', id: prop.offre.id, nom: prop.offre.nom, du: prop.offre.du, au: prop.offre.au } : null,
      format: carrousel ? 'post' : format,
      recurrence: rec !== 'une' ? { freq: rec, n: dates.length } : null,
      texte: langs.includes('fr') ? textes.fr || '' : '',
      texteNl: langs.includes('nl') ? textes.nl || '' : '',
      textes: textesSerie,
      produitsSerie,
      titre: titre.trim(),
      postType: prop?.postType,
      trooper: { proposition: prop?.id ?? '', type: prop?.type ?? '', gabarit: carrousel ? 'carrousel' : gabarit },
      pub: choixPub ? { n: choixPub.n, montant: choixPub.montant, jours: joursPub } : null,
    }
  }
  const verifier = (b: SaisiePost): string[] => {
    const err = avisSerie ? [avisSerie, ...check(etat, b).filter((e) => !e.startsWith('Une série compte'))] : check(etat, b)
    if (enSerie && !b.textes) err.push('Trooper prépare encore les posts de la série : un instant.')
    if (carrousel && (diapos.length < 2 || diapos.length > 10)) err.push('Un carrousel compte de 2 à 10 diapositives.')
    const tous = [b.texte, b.texteNl].concat((b.textes ?? []).flatMap((x) => [x.texte, x.texteNl]))
    for (const L of langs) {
      const champ = L === 'nl' ? 'texteNl' : 'texte'
      if (!String(b[champ] ?? '').trim() || (b.textes ?? []).some((x) => !String(x[champ] ?? '').trim())) err.push(`Écrivez le texte en ${L === 'nl' ? 'néerlandais' : 'français'}, la langue de votre Page.`)
    }
    if (tous.some((t) => INTERDIT.test(String(t || '')))) err.push('Pas de lien, de compte (@) ni de hashtag dans le texte : le réseau ajoute le lien choisi.')
    if (tous.some((t) => String(t || '').length > 700)) err.push('Un texte fait au plus 700 caractères.')
    return Array.from(new Set(err))
  }

  async function programmer() {
    if (!prop || !donnees) return
    const b = corps()
    const errs = verifier(b)
    if (errs.length) {
      setErreurs(errs)
      return
    }
    setErreurs([])
    setOccupe('Programmation…')
    try {
      // Les photos du webshop d'abord (sinon le visuel part sans le produit).
      const manquent = produits.filter((p) => p.photo && !photos[p.photo])
      const ph = { ...photos }
      for (const p of manquent) ph[String(p.photo)] = await photoLocale(String(p.photo)).catch(() => '')
      const d = { ...donnees, photos: ph }
      if (carrousel) {
        // Le carrousel : une image par diapositive, le même à chaque date d'une série.
        setOccupe(`Trooper dessine les ${diapos.length} diapositives…`)
        const { diapos: ds, banque } = await diaposCarrousel(diapos, d)
        b.carrousel = await rendreCarrousel(ds, banque)
        b.visual = b.carrousel[0]
        setOccupe('Programmation…')
      } else if (b.textes && serie) {
        // Une série : le visuel de chaque date (et sa story), chacun avec son gabarit, ses textes et son produit.
        b.visuels = []
        b.visuelsStory = format === 'post_story' ? [] : undefined
        for (let i = 0; i < serie.length; i++) {
          setOccupe(`Trooper dessine le visuel ${i + 1} sur ${serie.length}…`)
          const di = donneesDe(i, ph) ?? d
          b.visuels.push(await rendre(gabaritDe(i), di, format === 'story' ? 'story' : 'post', formatReseau))
          if (b.visuelsStory) b.visuelsStory.push(await rendre(gabaritDe(i), di, 'story', formatReseau))
        }
        b.visual = b.visuels[0]
        if (b.visuelsStory) b.visualStory = b.visuelsStory[0]
        setOccupe('Programmation…')
      } else if (format === 'story') b.visual = await rendre(gabarit, d, 'story', formatReseau)
      else {
        b.visual = await rendre(gabarit, d, 'post', formatReseau)
        if (format === 'post_story') b.visualStory = await rendre(gabarit, d, 'story', formatReseau)
      }
      const post = await creerPost(b)
      const n = b.recurrence ? Number(b.recurrence.n) : 1
      const query = `post=${encodeURIComponent(post?.id ?? '')}&ok=${post?.status === 'À valider' ? 'valider' : 'prog'}${n > 1 ? `&n=${n}` : ''}${b.format !== 'post' ? `&f=${b.format}` : ''}`
      if (onCalendrier) onCalendrier(query)
      else window.location.assign(lienFranchise('cal', query))
    } catch (e) {
      setErreurs([message(e)])
      setOccupe('')
      // Le budget a changé depuis l'écran (409) : Trooper relit les budgets.
      if (e instanceof ErreurFranchise && (e.status === 409 || e.status === 402)) lirePub()
    }
  }

  async function affiche() {
    if (!donnees) return
    setOccupe('Trooper prépare l’affiche A4…')
    try {
      const src = await rendre(gabarit, donnees, 'a4', formatReseau)
      telecharger(pdfA4(src), `affiche-${norm(etat.shop.name).replace(/[^a-z0-9]+/g, '-')}-${norm(prop?.titre || 'trooper').replace(/[^a-z0-9]+/g, '-').slice(0, 40)}.pdf`)
    } catch (e) {
      setErreurs([message(e)])
    } finally {
      setOccupe('')
    }
  }

  // ----- L'écran -----
  const cur = ETAPES.findIndex(([k]) => k === etape)
  const aller = (k: Etape) => {
    if (k !== 'quoi' && !prop) return
    setErreurs([])
    setEtape(k)
  }
  const quota = etat.quota || { used: 0, max: r.quotaSemaine }
  const tete = (
    <header className="fpub__tete ftr__haut">
      <div className="ftr__haut-txt">
        <span className="fpub__etiquette">Publier · L’Atelier By {etat.shop.name}</span>
        <h1>Créer un post</h1>
      </div>
      <div className="seg" role="group" aria-label="Qui prépare le post">
        {onSemaine ? (
          <button type="button" onClick={onSemaine}>
            Trooper
          </button>
        ) : null}
        <button type="button" className="is-on" aria-pressed>
          Ses propositions
        </button>
        <button type="button" onClick={onMoiMeme}>
          Moi-même
        </button>
      </div>
    </header>
  )
  const nav = (
    <nav className="card fpub__etapes" aria-label="Étapes">
      {ETAPES.map(([key, label], i) => (
        <span key={key} className="fpub__etape-bloc">
          <button type="button" className={`fpub__etape${i === cur ? ' is-cur' : i < cur ? ' is-fait' : ''}`} onClick={() => aller(key)} disabled={key !== 'quoi' && !prop}>
            <span className="fpub__rond">{i < cur ? '✓' : i + 1}</span>
            <span>{label}</span>
          </button>
          {i < ETAPES.length - 1 ? <span className={`fpub__trait${i < cur ? ' is-fait' : ''}`} /> : null}
        </span>
      ))}
    </nav>
  )
  const blocErreurs = erreurs.length ? (
    <div className="error ftr__erreurs" role="alert">
      {erreurs.map((e) => (
        <span key={e}>{e}</span>
      ))}
    </div>
  ) : null
  const blocOccupe = occupe ? <p className="muted ftr__occupe">{occupe}</p> : null
  // À l'étape « Quand », les erreurs et l'attente s'affichent au-dessus de « Programmer », là où l'on regarde.
  const bandeau = (
    <>
      {quota.used >= quota.max ? <p className="warning">Vous avez atteint le quota de la semaine ({quota.max} posts) : vous pourrez de nouveau publier la semaine prochaine.</p> : null}
      {etape !== 'quand' ? blocErreurs : null}
      {etape !== 'quand' ? blocOccupe : null}
    </>
  )
  const suivant = (k: Etape, label: string) => (
    <div className="fpub__nav">
      <button type="button" className="btn" onClick={() => aller(ETAPES[Math.max(0, cur - 1)][0])}>
        Retour
      </button>
      <button type="button" className="btn btn--primary" onClick={() => aller(k)}>
        {label}
      </button>
    </div>
  )

  // ===== Étape 1 : quoi publier =====
  if (etape === 'quoi') {
    const liste = props?.propositions ?? []
    const cat = catalogue.filter((c) => !q || norm(`${c.nom} ${c.gamme}`).includes(norm(q))).slice(0, 40)
    return (
      <div className="social-native fpub ftr">
        {tete}
        {nav}
        {bandeau}
        <div className="fpub__corps">
          <div className="fpub__gauche">
            <Bulle>
              {props ? (
                liste.length ? (
                  <>
                    Voici ce que je vous propose cette semaine : <b>{liste.length} idée{liste.length > 1 ? 's' : ''}</b>, avec ma raison pour chacune. Choisissez-en une, ou dites-moi
                    autre chose.
                  </>
                ) : (
                  <>Rien de particulier à annoncer cette semaine dans vos gammes, promotions et chiffres. Dites-moi ce que vous voulez publier.</>
                )
              ) : errProps ? (
                <>Je n’arrive pas à lire vos sources pour l’instant ({errProps}). Dites-moi ce que vous voulez publier.</>
              ) : (
                <>Je lis vos gammes en vente, les promotions et opérations du réseau, votre caisse et votre calendrier…</>
              )}
            </Bulle>
            {liste.length ? (
              <div className="ftr__props">
                {liste.map((p) => (
                  <div key={p.id} className="ftr__prop">
                    <Vignette p={p} />
                    <div className="ftr__prop-corps">
                      <span className="ftr__type">{TYPES[p.type] || p.type}</span>
                      <span className="ftr__titre">{p.titre}</span>
                      <span className="ftr__pourquoi">{p.pourquoi}</span>
                      <div className="ftr__act">
                        <button type="button" className="btn btn--sm btn--primary" disabled={!!occupe} onClick={() => choisir(p)}>
                          Choisir
                        </button>
                      </div>
                    </div>
                  </div>
                ))}
              </div>
            ) : null}

            <Bloc titre="Autre chose ?">
              <div className="fpub__puces">
                {(
                  [
                    ['produit', 'Un produit'],
                    ['annonce', 'Une annonce'],
                    ['photo', 'Votre photo'],
                  ] as ['produit' | 'annonce' | 'photo', string][]
                ).map(([k, label]) => (
                  <button key={k} type="button" className={`fpub__puce${autre === k ? ' is-on' : ''}`} onClick={() => setAutre(autre === k ? '' : k)}>
                    {label}
                  </button>
                ))}
                <button type="button" className="fpub__puce" onClick={onMoiMeme}>
                  Un modèle du réseau
                </button>
              </div>
              {autre === 'produit' ? (
                <>
                  <input type="search" className="fpub__champ" value={q} onChange={(e) => setQ(e.target.value)} placeholder={`Rechercher parmi vos ${catalogue.length} produits…`} />
                  <div className="fpub__produits">
                    {cat.map((c) => (
                      <button
                        key={c.id}
                        type="button"
                        className="fpub__produit"
                        disabled={!!occupe}
                        onClick={() => choisir({ id: 'autre-produit', type: 'autre-produit', titre: c.nom, pourquoi: '', source: '', du: null, au: null, produits: [c], gabarits: [], postType: 'Produit' }, { produits: [c.id] })}
                      >
                        <span className="fpub__produit-img">{c.photo || c.img ? <img src={c.photo || media(c.img)} alt="" style={{ objectFit: 'contain' }} /> : null}</span>
                        <span className="fpub__produit-nom">
                          <span>{c.nom}</span>
                          <span className="muted">{c.prix ? `${c.prix} €` : 'prix non renseigné'}</span>
                        </span>
                      </button>
                    ))}
                  </div>
                </>
              ) : null}
              {autre === 'annonce' || autre === 'photo' ? (
                <div className="ftr__autre">
                  <textarea
                    className="fpub__champ"
                    rows={2}
                    maxLength={300}
                    value={phrase}
                    onChange={(e) => setPhrase(e.target.value)}
                    placeholder={autre === 'annonce' ? 'En une phrase : ce que vous annoncez (ex. fermé lundi 14 pour travaux, dégustation samedi à 11:00)' : 'En une phrase, si vous voulez : ce que montre votre photo'}
                  />
                  {autre === 'annonce' ? (
                    <button
                      type="button"
                      className="btn btn--primary"
                      disabled={!phrase.trim() || !!occupe}
                      onClick={() => choisir({ id: 'autre-annonce', type: 'autre-annonce', titre: phrase.slice(0, 60), pourquoi: '', source: '', du: null, au: null, produits: [], gabarits: ['annonce-4x5'], postType: 'Événement local' }, { produits: [], phrase })}
                    >
                      Demander à Trooper
                    </button>
                  ) : (
                    <label className="btn btn--primary ftr__fichier">
                      Choisir la photo
                      <input
                        type="file"
                        accept="image/*"
                        onChange={async (e) => {
                          const ph = await lirePhoto(e.target.files?.[0])
                          e.target.value = ''
                          if (ph) void choisir({ id: 'autre-photo', type: 'autre-photo', titre: phrase.slice(0, 60) || 'Votre photo', pourquoi: '', source: '', du: null, au: null, produits: [], gabarits: ['produit-4x5'], postType: 'Produit' }, { produits: [], phrase, photo: ph })
                        }}
                      />
                    </label>
                  )}
                </div>
              ) : null}
            </Bloc>

            <Bloc titre="Partager un lien Instagram ou Facebook" aide="Trooper lit le post et s’en inspire : jamais son texte ni sa photo.">
              <div className="ftr__lien">
                <input type="url" className="fpub__champ" value={url} onChange={(e) => setUrl(e.target.value)} placeholder="https://www.instagram.com/p/… ou https://www.facebook.com/…" />
                <input type="text" className="fpub__champ" maxLength={300} value={note} onChange={(e) => setNote(e.target.value)} placeholder="Ce qui vous plaît dans ce post (facultatif)" />
                <button type="button" className="btn" disabled={!url.trim() || !!occupe} onClick={partagerLien}>
                  Lire le lien
                </button>
              </div>
              {lien ? (
                <div className="ftr__lu">
                  <span className="ftr__type">
                    {lien.lien.reseau === 'instagram' ? 'Instagram' : 'Facebook'} · {lien.lien.genre}
                    {lien.lien.auteur ? ` · ${lien.lien.auteur}` : ''}
                  </span>
                  {lien.lien.texte ? <span className="ftr__cite">« {lien.lien.texte.slice(0, 220)}{lien.lien.texte.length > 220 ? '…' : ''} »</span> : null}
                  {lien.analyse ? (
                    <span className="ftr__pourquoi">
                      <b>Sujet</b> {lien.analyse.sujet} · <b>Ton</b> {lien.analyse.ton} · <b>Mise en page</b> {lien.analyse.miseEnPage}
                    </span>
                  ) : lien.erreur ? (
                    <span className="muted">{lien.erreur}</span>
                  ) : null}
                  <div className="ftr__prop ftr__prop--seul">
                    <div className="ftr__prop-corps">
                      <span className="ftr__type">À sa manière</span>
                      <span className="ftr__titre">{lien.proposition.titre}</span>
                      <span className="ftr__pourquoi">{lien.proposition.pourquoi}</span>
                      <div className="ftr__act">
                        <button type="button" className="btn btn--sm btn--primary" disabled={!!occupe} onClick={() => choisir(lien.proposition)}>
                          Choisir
                        </button>
                      </div>
                    </div>
                  </div>
                </div>
              ) : null}
            </Bloc>
          </div>

          <aside className="ftr__droite">
            <Bloc titre="Ce que Trooper a lu">
              <div className="ftr__sources">
                {(props?.sources ?? []).map((s) => (
                  <div key={s.nom} className="ftr__source">
                    <span>{s.nom}</span>
                    <span className={s.lu ? 'muted' : 'is-ko'}>{s.detail}</span>
                  </div>
                ))}
                {!props && !errProps ? <span className="muted">Lecture…</span> : null}
              </div>
              {props ? (
                <div className="fpub__inline">
                  <span className="muted fpub__petit">Lu le {props.le.slice(8, 10)}/{props.le.slice(5, 7)} à {props.le.slice(11, 16)}{props.ia ? '' : ' · textes simples (IA non configurée par le réseau)'}</span>
                  <button type="button" className="btn btn--sm" onClick={() => lire(true)}>
                    Relire
                  </button>
                </div>
              ) : null}
            </Bloc>
          </aside>
        </div>
      </div>
    )
  }

  if (!prop || !donnees) return null
  const g = gabarits.find((x) => x.id === gabarit) ?? gabarits[0]
  // À l'étape « Quand », une série montre son premier post.
  const premier = etape === 'quand' && enSerie && serie ? serie[0] : null
  const apercu = (carrousel ? car.images[0] : premier ? apercusSerie[0] : apercus[g?.id ?? '']) || ''
  const texteApercu = langs.map((L) => (premier ? premier.textes[L] : textes[L]) || '').filter(Boolean).join('\n\n')
  const familles = (Object.keys(FAMILLES) as Famille[]).filter((f) => gabarits.some((x) => x.famille === f))
  const droite = (
    <aside className="ftr__droite">
      <section className="card fpub__bloc">
        <span className="fpub__etiquette">Aperçu Facebook</span>
        <div className="ftr__fb">
          <div className="ftr__fb-h">
            <span className="ftr__fb-av" style={{ backgroundImage: `url(${BASE}img/logo.png)` }} />
            <span>
              L’Atelier By {etat.shop.name}
              <span className="muted ftr__fb-quand">
                {etape === 'quand' && choixPub ? 'Sponsorisé · ' : ''}
                {dLabel(date)} · {time}
              </span>
            </span>
          </div>
          {texteApercu ? <p className="ftr__fb-t">{texteApercu}</p> : null}
          {apercu ? <img src={apercu} alt="Visuel du post" /> : <div className="ftr__fb-vide">Trooper dessine le visuel…</div>}
          {carrousel && car.images.length > 1 ? (
            <div className="ftr__fb-car" aria-label={`Carrousel de ${car.images.length} images`}>
              {car.images.map((x, i) => (
                <img key={i} src={x} alt={`Diapositive ${i + 1}`} />
              ))}
            </div>
          ) : null}
        </div>
      </section>
    </aside>
  )

  // Le carrousel : ses diapositives, chacune son gabarit, sa photo, ses textes.
  const photosCar: [string, string][] = [
    ...(photoBoutique ? [['boutique', 'Votre photo'] as [string, string]] : []),
    ...produits.filter((x) => !!x.photo).map((x): [string, string] => [x.id, x.nom.replace(/\s+[-–].*$/, '')]),
  ]
  const blocDiapos = (
    <Bloc titre={`Les diapositives du carrousel (${diapos.length} sur 10 au plus)`}>
      <div className="ftr__diapos">
        {diapos.map((x, i) => {
          const m = MODELES_BILAN.find((y) => y.id === x.gabarit)
          const champs = (m?.champs ?? []).filter((k): k is ChampDiapo => k in CHAMPS_DIAPO)
          const vu = car.diapos[i]
          return (
            <div key={i} className="ftr__diapo">
              <div className="ftr__serie-vis">{car.images[i] ? <img src={car.images[i]} alt={`Diapositive ${i + 1}`} /> : <span className="ftr__gab-vide" />}</div>
              <div className="ftr__serie-corps">
                <div className="ftr__diapo-tete">
                  <span className="ftr__serie-date">Diapositive {i + 1}</span>
                  <span className="ftr__diapo-act">
                    <button type="button" className="ftr__lien-txt" disabled={i === 0} onClick={() => deplacerDiapo(i, -1)}>
                      Monter
                    </button>
                    <button type="button" className="ftr__lien-txt" disabled={i === diapos.length - 1} onClick={() => deplacerDiapo(i, 1)}>
                      Descendre
                    </button>
                    <button type="button" className="ftr__lien-txt" disabled={diapos.length <= 2} onClick={() => setDiapos((l) => l.filter((_, j) => j !== i))}>
                      Retirer
                    </button>
                  </span>
                </div>
                <div className="ftr__serie-choix">
                  <label className="ftr__champ">
                    <span>Gabarit</span>
                    <select
                      className="fpub__champ"
                      value={x.gabarit}
                      onChange={(e) => changerDiapo(i, (y) => ({ ...y, gabarit: e.target.value as GabaritBilan, champs: {} }))}
                    >
                      {GABARITS_BILAN.map(([k, nom]) => (
                        <option key={k} value={k} disabled={k === 'classement' && !prop?.chiffre}>
                          {nom}
                        </option>
                      ))}
                    </select>
                  </label>
                  {m?.champs.includes('photo') ? (
                    <label className="ftr__champ">
                      <span>Photo</span>
                      <select
                        className="fpub__champ"
                        value={x.photo === undefined ? 'auto' : x.photo === null ? 'aucune' : x.photo}
                        onChange={(e) => changerDiapo(i, (y) => ({ ...y, photo: e.target.value === 'auto' ? undefined : e.target.value === 'aucune' ? null : e.target.value }))}
                      >
                        <option value="auto">Celle de Trooper</option>
                        {photosCar.map(([k, nom]) => (
                          <option key={k} value={k}>
                            {nom}
                          </option>
                        ))}
                        <option value="aucune">Aucune</option>
                      </select>
                    </label>
                  ) : null}
                </div>
                <div className="ftr__champs">
                  {champs.map((k) => (
                    <label key={k} className="ftr__champ">
                      <span>{CHAMPS_DIAPO[k]}</span>
                      {k === 'titre' || k === 'question' ? (
                        <textarea
                          className="fpub__champ"
                          rows={2}
                          maxLength={90}
                          value={x.champs[k] ?? String(vu?.[k] ?? '')}
                          onChange={(e) => changerDiapo(i, (y) => ({ ...y, champs: { ...y.champs, [k]: e.target.value } }))}
                        />
                      ) : (
                        <input
                          type="text"
                          className="fpub__champ"
                          maxLength={60}
                          value={x.champs[k] ?? String(vu?.[k] ?? '')}
                          onChange={(e) => changerDiapo(i, (y) => ({ ...y, champs: { ...y.champs, [k]: e.target.value } }))}
                        />
                      )}
                    </label>
                  ))}
                </div>
              </div>
            </div>
          )
        })}
      </div>
      <div className="fpub__inline">
        <button type="button" className="btn" disabled={diapos.length >= 10} onClick={() => setDiapos((l) => l.concat({ gabarit: 'photo-titre', champs: {} }))}>
          Ajouter une diapositive
        </button>
        <button type="button" className="ftr__lien-txt" onClick={() => prop && donnees && setDiapos(carrouselPropose(prop, donnees))}>
          Reprendre le carrousel de Trooper
        </button>
      </div>
      <span className="muted fpub__petit">Un titre va à la ligne où vous allez à la ligne. Les chiffres viennent de votre caisse (TF Buddy).</span>
    </Bloc>
  )

  // ===== Étape 2 : le visuel =====
  if (etape === 'visuel') {
    return (
      <div className="social-native fpub ftr">
        {tete}
        {nav}
        {bandeau}
        <div className="fpub__corps">
          <div className="fpub__gauche">
            <Bulle>
              {tx?.ia === false && tx.motif ? <span className="muted">{tx.motif} </span> : null}
              {carrousel ? (
                <>
                  Pour « {prop.titre} », voici un carrousel de <b>{diapos.length} diapositives</b>, comme le carrousel bilan du réseau. Changez le gabarit, la photo ou les
                  textes de chacune, leur ordre, ou ajoutez-en (10 au plus).
                </>
              ) : (
                <>
                  Pour « {prop.titre} », je prendrais <b>{g?.nom}</b>. Tous les visuels sont possibles : choisissez, et changez les textes posés si vous voulez. Plusieurs
                  images dans un seul post : le format Carrousel, en bas.
                </>
              )}
            </Bulle>
            {carrousel ? blocDiapos : null}
            {(carrousel ? [] : familles).map((f) => (
              <Bloc key={f} titre={FAMILLES[f]}>
                <div className="ftr__gabarits">
                  {gabarits
                    .filter((x) => x.famille === f)
                    .map((x) => (
                      <button key={x.id} type="button" className={`ftr__gab${x.id === g?.id ? ' is-on' : ''}`} onClick={() => setGabarit(x.id)}>
                        {apercus[x.id] ? <img src={apercus[x.id]} alt="" /> : <span className="ftr__gab-vide" />}
                        <span>{x.nom}</span>
                      </button>
                    ))}
                </div>
              </Bloc>
            ))}
            {carrousel ? null : (
            <Bloc titre="Les textes posés sur le visuel">
              {vlangs.map((L) => (
                <div key={L} className="ftr__champs">
                  {vlangs.length > 1 ? <span className="fpub__tag">{L.toUpperCase()}</span> : null}
                  {CHAMPS_VISUEL.map(([k, label, max]) => (
                    <label key={k} className="ftr__champ">
                      <span>{label}</span>
                      <input
                        type="text"
                        className="fpub__champ"
                        maxLength={max}
                        value={vis[L]?.[k] ?? ''}
                        onChange={(e) => setVis((x) => ({ ...x, [L]: { ...vide, ...(x[L] ?? {}), [k]: e.target.value } }))}
                      />
                    </label>
                  ))}
                </div>
              ))}
            </Bloc>
            )}
            <Bloc titre={carrousel ? 'Les produits du carrousel' : 'Les produits sur le visuel'}>
              <div className="fpub__puces">
                {(prop.produits.length ? prop.produits : produits).map((x) => {
                  const on = choisis.includes(x.id)
                  return (
                    <button key={x.id} type="button" className={`fpub__puce${on ? ' is-on' : ''}`} onClick={() => setChoisis((c) => (on ? c.filter((y) => y !== x.id) : c.concat(x.id)))}>
                      {x.nom}
                      {x.prix ? ` · ${x.prix} €` : ''}
                    </button>
                  )
                })}
                <label className="fpub__puce ftr__fichier">
                  {photoBoutique ? 'Changer votre photo' : 'Votre photo à la place'}
                  <input
                    type="file"
                    accept="image/*"
                    onChange={async (e) => {
                      const ph = await lirePhoto(e.target.files?.[0])
                      e.target.value = ''
                      if (ph) setPhotoBoutique(ph)
                    }}
                  />
                </label>
                {photoBoutique ? (
                  <button type="button" className="fpub__puce" onClick={() => setPhotoBoutique(null)}>
                    Retirer votre photo
                  </button>
                ) : null}
              </div>
              {produits.some((x) => !x.prix) ? <span className="muted fpub__petit">Prix non renseigné dans TF Buddy : Trooper ne l’écrit pas.</span> : null}
            </Bloc>
            <Bloc titre="Format">
              <div className="fpub__puces">
                {(
                  [
                    ['post', 'Post'],
                    ['post_story', 'Post et story'],
                    ['story', 'Story seule'],
                    ['carrousel', 'Carrousel'],
                  ] as ['post' | 'post_story' | 'story' | 'carrousel', string][]
                )
                  .filter(([k]) => k === 'post' || (k === 'carrousel' ? carrouselPossible(prop, !!photoBoutique) : r.story !== false))
                  .map(([k, label]) => (
                    <button key={k} type="button" className={`fpub__puce${format === k ? ' is-on' : ''}`} onClick={() => setFormat(k)}>
                      {label}
                    </button>
                  ))}
                {g?.famille === 'reseau' && !carrousel
                  ? (
                      [
                        ['portrait', 'Portrait 4:5'],
                        ['carre', 'Carré'],
                      ] as [string, string][]
                    ).map(([k, label]) => (
                      <button key={k} type="button" className={`fpub__puce${formatReseau === k ? ' is-on' : ''}`} onClick={() => setFormatReseau(k)}>
                        {label}
                      </button>
                    ))
                  : null}
              </div>
              <div className="fpub__inline">
                <button type="button" className="btn" disabled={!!occupe} onClick={affiche}>
                  Affiche A4 du comptoir (PDF)
                </button>
                <span className="muted fpub__petit">À imprimer : le même visuel, au format A4.</span>
              </div>
            </Bloc>
            {suivant('infos', 'Les infos')}
          </div>
          {droite}
        </div>
      </div>
    )
  }

  // ===== Étape 3 : les infos =====
  if (etape === 'infos') {
    const wsP = !!(p0 && p0.apiId)
    return (
      <div className="social-native fpub ftr">
        {tete}
        {nav}
        {bandeau}
        <div className="fpub__corps">
          <div className="fpub__gauche">
            <Bulle>
              Trois textes {langs.length > 1 ? 'par langue de votre Page' : `en ${langs[0] === 'nl' ? 'néerlandais, la langue de votre Page' : 'français'}`}. Prenez celui qui vous ressemble, et changez ce que
              vous voulez.
              {prop.offre ? ' La mention de la promotion (dates, boutiques) est ajoutée au post.' : ''}
            </Bulle>
            {langs.map((L) => (
              <Bloc key={L} titre={`Le texte${langs.length > 1 ? ` · ${L.toUpperCase()}` : ''}`}>
                <div className="ftr__textes">
                  {(tx?.textes[L] ?? []).map((t, i) => (
                    <button key={i} type="button" className={`ftr__texte${textes[L] === t ? ' is-on' : ''}`} onClick={() => setTextes((x) => ({ ...x, [L]: t }))}>
                      <i />
                      <span>{t}</span>
                    </button>
                  ))}
                </div>
                <textarea className="fpub__champ" rows={4} maxLength={700} value={textes[L] ?? ''} onChange={(e) => setTextes((x) => ({ ...x, [L]: e.target.value }))} />
              </Bloc>
            ))}
            <Bloc titre="Titre et lien">
              <label className="ftr__champ">
                <span>Titre (votre calendrier)</span>
                <input type="text" className="fpub__champ" maxLength={120} value={titre} onChange={(e) => setTitre(e.target.value)} />
              </label>
              <div className="fpub__puces">
                {(
                  [
                    ['aucun', 'Aucun lien', true],
                    ['webshop', 'Votre webshop', true],
                    ['produit', p0 ? `${p0.nom} sur le webshop` : 'Le produit sur le webshop', wsP],
                    ['modele', 'Le lien du réseau', !!modele.link],
                  ] as [string, string, boolean][]
                )
                  .filter(([, , ok]) => ok)
                  .map(([k, label]) => (
                    <button key={k} type="button" className={`fpub__puce${lienPost === k ? ' is-on' : ''}`} onClick={() => setLienPost(k)}>
                      {label}
                    </button>
                  ))}
              </div>
            </Bloc>
            {suivant('quand', 'Quand')}
          </div>
          {droite}
        </div>
      </div>
    )
  }

  // ===== Étape 4 : quand =====
  const canaux = (
    [
      ['fb', 'Facebook', !!(modele.fb && r.fb), etat.shop.fb === 'connected', fb, setFb],
      ['ig', 'Instagram', !!(modele.ig && r.ig), etat.shop.igs === 'connected', ig, setIg],
    ] as [string, string, boolean, boolean, boolean, (v: boolean) => void][]
  ).filter(([, , ok]) => ok)
  const horsRegle = (d: string) =>
    at(d, time) > Date.now() + r.horizonJours * 86400000 ? `au-delà de ${r.horizonJours} jours` : !(r.jours || []).includes(d2(d).getDay()) ? 'jour fermé à la publication' : ''
  return (
    <div className="social-native fpub ftr">
      {tete}
      {nav}
      {bandeau}
      <div className="fpub__corps">
        <div className="fpub__gauche">
          <Bulle>
            Je propose le <b>{dLabel(slot.date)}</b> à <b>{slot.time}</b>, le premier moment permis par le réseau. Une répétition court jusqu’à la fin du mois, ou entre les dates
            que vous choisissez. Je prépare alors un post différent pour chaque date :{' '}
            {carrousel ? 'son texte, avec le même carrousel' : `son texte et son visuel${choisis.length > 1 && !prop.offre ? ', avec un autre produit mis en avant' : ''}`}.
            {pubs && !raisonPub && pubs.options.some((o) => o.n === pubs.conseil && o.n > 1) ? (
              <>
                {' '}
                Et {pubs.options.length > 2 ? 'trois' : 'des'} budgets pub : je prendrais le <b>{pubs.conseil}</b>, « {pubs.options.find((o) => o.n === pubs.conseil)?.nom} ».
              </>
            ) : null}
          </Bulle>
          <Bloc titre="Date et heure" aide={`Jours ouverts : ${(r.jours || []).map((j) => DAYS[j]).join(', ')} · entre ${r.heureMin} et ${r.heureMax}`}>
            <div className="fpub__inline">
              <input type="date" className="fpub__champ" min={minDate} max={maxDate} value={date} onChange={(e) => setDate(e.target.value)} />
              <input type="time" className="fpub__champ" min={r.heureMin} max={r.heureMax} step={900} value={time} onChange={(e) => setTime(e.target.value)} />
              {canaux.map(([k, label, , conn, on, set]) => (
                <label key={k} className="fpub__puce">
                  <input type="checkbox" checked={on && conn} disabled={!conn} onChange={() => set(!on)} /> {label}
                  {conn ? '' : ' (non connecté)'}
                </label>
              ))}
            </div>
          </Bloc>
          {Number(r.recurrenceMax) >= 2 ? (
            <Bloc titre="Répétition">
              <div className="fpub__puces">
                {REPETITIONS.map(([k, label]) => (
                  <button
                    key={k}
                    type="button"
                    className={`fpub__puce${rec === k ? ' is-on' : ''}`}
                    onClick={() => setRec(k)}
                  >
                    {label}
                  </button>
                ))}
              </div>
              {rec !== 'une' ? (
                <>
                  <div className="fpub__inline">
                    <span>Entre le</span>
                    <input type="date" className="fpub__champ" aria-label="Première date" min={minDate} max={maxDate} value={date} onChange={(e) => setDate(e.target.value)} />
                    <span>et le</span>
                    <input type="date" className="fpub__champ" aria-label="Dernière date" min={date} max={maxDate} value={jusqua} onChange={(e) => setAu(e.target.value)} />
                    <span className="muted">
                      {dates.length} post{dates.length > 1 ? 's' : ''}
                    </span>
                  </div>
                  {avisSerie ? <span className="fpub__petit is-ko">{avisSerie}</span> : null}
                  {!au && finProp && finProp < finDuMois(etat.today) && finProp <= maxDate ? (
                    <span className="muted fpub__petit">
                      Jusqu’au {dShort(finProp)}, la fin de « {prop.titre} » : changez la dernière date si vous voulez.
                    </span>
                  ) : null}
                  {!au && finDuMois(etat.today) > maxDate && !(finProp && finProp <= maxDate) ? (
                    <span className="muted fpub__petit">Jusqu’à la fin du mois, sauf ce que le réseau ne permet pas : il programme jusqu’au {dShort(maxDate)}.</span>
                  ) : null}
                  <label className="fpub__inline">
                    <input type="checkbox" checked={differents} onChange={() => setDifferents(!differents)} /> Un post différent à chaque date : son texte
                    {carrousel ? ' (le carrousel reste le même)' : `, son visuel${choisis.length > 1 && !prop.offre ? ', son produit' : ''}`}
                  </label>
                  {!differents ? (
                    <span className="muted fpub__petit">Le même post à chaque date : {dates.map((d) => dShort(d)).join(', ')}.</span>
                  ) : enSerie && serie ? (
                    <div className="ftr__serie">
                      {dates.map((d, i) => {
                        const x = serie[i]
                        if (!x) return null
                        const gi = gabaritDe(i)
                        return (
                          <div key={d} className="ftr__serie-ligne">
                            <div className="ftr__serie-vis">
                              {carrousel ? (
                                car.images[0] ? <img src={car.images[0]} alt={`Carrousel du ${dLabel(d)}`} /> : <span className="ftr__gab-vide" />
                              ) : apercusSerie[i] ? (
                                <img src={apercusSerie[i]} alt={`Visuel du ${dLabel(d)}`} />
                              ) : (
                                <span className="ftr__gab-vide" />
                              )}
                            </div>
                            <div className="ftr__serie-corps">
                              <span className={`ftr__serie-date${horsRegle(d) ? ' is-ko' : ''}`} title={horsRegle(d) || undefined}>
                                {dLabel(d)} · {time}
                                {horsRegle(d) ? ` · ${horsRegle(d)}` : ''}
                              </span>
                              <div className="ftr__serie-choix">
                                {carrousel ? (
                                  <span className="muted fpub__petit">Le même carrousel de {diapos.length} diapositives, avec le texte de cette date.</span>
                                ) : (
                                <label className="ftr__champ">
                                  <span>Visuel</span>
                                  <select className="fpub__champ" value={gi} onChange={(e) => changerPost(i, (y) => ({ ...y, gabarit: e.target.value }))}>
                                    {familles.map((f) => (
                                      <optgroup key={f} label={FAMILLES[f]}>
                                        {gabarits
                                          .filter((y) => y.famille === f)
                                          .map((y) => (
                                            <option key={y.id} value={y.id}>
                                              {y.nom}
                                            </option>
                                          ))}
                                      </optgroup>
                                    ))}
                                  </select>
                                </label>
                                )}
                                {choisis.length > 1 && !prop.offre && !carrousel ? (
                                  <label className="ftr__champ">
                                    <span>Produit mis en avant</span>
                                    <select
                                      className="fpub__champ"
                                      value={x.produits[0] ?? ''}
                                      onChange={(e) => {
                                        const id = e.target.value
                                        changerPost(i, (y) => ({ ...y, produits: [id, ...choisis.filter((c) => c !== id)] }))
                                      }}
                                    >
                                      {choisis.map((id) => (
                                        <option key={id} value={id}>
                                          {tous.get(id)?.nom ?? id}
                                        </option>
                                      ))}
                                    </select>
                                  </label>
                                ) : null}
                              </div>
                              {langs.map((L) => (
                                <textarea
                                  key={L}
                                  className="fpub__champ"
                                  rows={3}
                                  maxLength={700}
                                  aria-label={`Texte du ${dLabel(d)}${langs.length > 1 ? ` (${L.toUpperCase()})` : ''}`}
                                  value={x.textes[L] ?? ''}
                                  onChange={(e) => changerPost(i, (y) => ({ ...y, textes: { ...y.textes, [L]: e.target.value } }))}
                                />
                              ))}
                              {carrousel ? null : (
                              <button type="button" className="ftr__lien-txt" onClick={() => setOuvert(ouvert === i ? -1 : i)}>
                                {ouvert === i ? 'Fermer les textes du visuel' : 'Les textes posés sur le visuel'}
                              </button>
                              )}
                              {ouvert === i && !carrousel
                                ? vlangs.map((L) => (
                                    <div key={L} className="ftr__champs">
                                      {vlangs.length > 1 ? <span className="fpub__tag">{L.toUpperCase()}</span> : null}
                                      {CHAMPS_VISUEL.map(([k, label, max]) => (
                                        <label key={k} className="ftr__champ">
                                          <span>{label}</span>
                                          <input
                                            type="text"
                                            className="fpub__champ"
                                            maxLength={max}
                                            value={x.visuel[L]?.[k] ?? ''}
                                            onChange={(e) => changerPost(i, (y) => ({ ...y, visuel: { ...y.visuel, [L]: { ...vide, ...(y.visuel[L] ?? {}), [k]: e.target.value } } }))}
                                          />
                                        </label>
                                      ))}
                                    </div>
                                  ))
                                : null}
                            </div>
                          </div>
                        )
                      })}
                      <div className="fpub__inline">
                        <button type="button" className="btn" disabled={!!occupe} onClick={preparerSerie}>
                          Trooper réécrit les {dates.length} posts
                        </button>
                        <span className="muted fpub__petit">Vos changements sur cette série seront remplacés.</span>
                      </div>
                    </div>
                  ) : enSerie ? (
                    <span className="muted fpub__petit">
                      {occupe || `Trooper prépare les ${dates.length} posts…`}{' '}
                      {!occupe ? (
                        <button type="button" className="ftr__lien-txt" onClick={preparerSerie}>
                          Relancer
                        </button>
                      ) : null}
                    </span>
                  ) : null}
                </>
              ) : null}
            </Bloc>
          ) : null}
          <Bloc titre="Budget pub" aide={pubs?.grille ? 'Un montant par jour et une durée, en euros payés à Meta, dans le budget pub du mois de la boutique (à part du budget IA). La pub démarre quand le post est publié, sur le compte publicitaire du réseau ; si le post ne part pas, le montant revient au budget.' : 'Trooper calcule les budgets selon ce qui reste du budget du mois de la boutique. La pub démarre quand le post est publié, sur le compte publicitaire du réseau ; si le post ne part pas, le montant revient au budget.'}>
            {errPub ? (
              <span className="fpub__petit is-ko">
                {errPub}{' '}
                <button type="button" className="ftr__lien-txt" onClick={lirePub}>
                  Relire
                </button>
              </span>
            ) : !pubs ? (
              <span className="muted fpub__petit">Trooper calcule les budgets…</span>
            ) : pubs.grille ? (
              <GrillePubVue
                grille={pubs.grille}
                choix={choixPub}
                conseil={raisonPub ? 1 : pubs.conseil}
                raison={raisonPub}
                pubDe={pubDe}
                choisir={choisirPub}
                habituel={habituel}
              />
            ) : (
              <>
                <div className="bp__grille">
                  {pubs.options.map((o) => {
                    const ko = o.n > 1 ? raisonPub : ''
                    const on = o.n === (choixPub?.n ?? 1)
                    return (
                      <button key={o.n} type="button" className={`bp__opt${on ? ' is-on' : ''}`} aria-pressed={on} disabled={!!ko} title={ko || undefined} onClick={() => setPubN(o.n)}>
                        <span className="bp__tete">
                          <span className="bp__titre">{o.nom}</span>
                          <span className="bp__num">
                            {o.n}
                            {o.n === pubs.conseil && o.n > 1 && !raisonPub ? ' · conseillé' : ''}
                          </span>
                        </span>
                        <span className="bp__montant">{euros(o.montant)}</span>
                        {o.n > 1 ? (
                          <>
                            <span className="bp__ligne">
                              {o.jours} jour{o.jours > 1 ? 's' : ''} · {o.rayon} km autour de la boutique
                            </span>
                            <span className="bp__ligne">Facebook</span>
                            {o.portee != null ? (
                              <span className="bp__estim">
                                environ {nombre(o.portee)} personnes<span>estimation de Meta</span>
                              </span>
                            ) : null}
                          </>
                        ) : (
                          <>
                            <span className="bp__ligne">Vos abonnés</span>
                            <span className="bp__ligne">{canaux.filter(([, , , conn, v]) => v && conn).map(([, label]) => label).join(' et ') || 'aucun canal'}</span>
                            {habituel ? (
                              <span className="bp__estim">
                                environ {nombre(habituel.personnes)} personnes
                                <span>
                                  {habituel.posts > 1 ? `vos ${habituel.posts} derniers posts Facebook` : 'votre dernier post Facebook'}
                                </span>
                              </span>
                            ) : null}
                          </>
                        )}
                      </button>
                    )
                  })}
                </div>
                {raisonPub ? <span className="muted fpub__petit">{raisonPub}</span> : null}
                <div className="bp__pied">
                  <span>
                    {MOIS[Number(pubs.budget.mois.slice(5, 7)) - 1] ?? pubs.budget.mois} : <b>{euros(pubs.budget.depense)}</b> engagés sur les <b>{euros(pubs.budget.montant)}</b> du
                    budget de Trooper
                  </span>
                  <span>pub et textes de Trooper compris</span>
                </div>
              </>
            )}
          </Bloc>
          <Bloc titre="Récapitulatif">
            <table className="ftr__recap">
              <tbody>
                <tr>
                  <td>Post</td>
                  <td>{titre || prop.titre}</td>
                </tr>
                <tr>
                  <td>Visuel</td>
                  <td>
                    {carrousel
                      ? `carrousel de ${diapos.length} diapositives${rec !== 'une' && dates.length > 1 ? ', le même à chaque date' : ''}`
                      : enSerie && serie
                      ? `un visuel par date (${Array.from(new Set(dates.map((_, i) => gabarits.find((y) => y.id === gabaritDe(i))?.nom).filter(Boolean))).join(', ')})`
                      : g?.nom}{' '}
                    {carrousel ? '' : ` · ${format === 'post' ? 'post' : format === 'story' ? 'story seule' : 'post et story'}`}
                  </td>
                </tr>
                <tr>
                  <td>Quand</td>
                  <td>
                    {dLabel(date)} à {time}
                    {rec !== 'une' && dates.length > 1
                      ? `, puis ${dates.slice(1).map((d) => dShort(d)).join(', ')} : ${dates.length} posts entre le ${dShort(date)} et le ${dShort(jusqua)}`
                      : ''}
                  </td>
                </tr>
                <tr>
                  <td>Où</td>
                  <td>{canaux.filter(([, , , conn, on]) => on && conn).map(([, label]) => label).join(' et ') || 'aucun canal'}</td>
                </tr>
                <tr>
                  <td>Budget pub</td>
                  <td>{choixPub ? `${euros(choixPub.montant)} · ${choixPub.jours} jour${choixPub.jours > 1 ? 's' : ''} · ${choixPub.rayon} km · Facebook` : 'sans pub'}</td>
                </tr>
                <tr>
                  <td>Validation</td>
                  <td>
                    {r.validation === 'toujours' || (r.validation === 'modele' && modele.validation) ? 'le réseau valide avant publication' : 'publication directe, dans les règles du réseau'}
                    {choixPub ? ' ; la pub démarre avec le post, sur le compte publicitaire du réseau' : ''}
                  </td>
                </tr>
              </tbody>
            </table>
          </Bloc>
          {blocErreurs}
          {blocOccupe}
          <div className="fpub__nav">
            <button type="button" className="btn" onClick={() => aller('infos')}>
              Retour
            </button>
            <div className="fpub__nav-boutons">
              <button type="button" className="btn" disabled={!!occupe} onClick={affiche}>
                Affiche A4 (PDF)
              </button>
              <button type="button" className="btn btn--primary" disabled={!!occupe || quota.used >= quota.max} onClick={programmer}>
                Programmer{choixPub ? ` · pub ${euros(choixPub.montant)}` : ''}
              </button>
            </div>
          </div>
        </div>
        {droite}
      </div>
    </div>
  )
}
