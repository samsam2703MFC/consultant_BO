import { useEffect, useMemo, useRef, useState } from 'react'
import type { ReactNode } from 'react'
import './trooper-post.css'
import { DAYS, addDays, at, check, creerPost, d2, dLabel, dShort, iso, langues, lienFranchise, media, pad } from '../../lib/franchise/store'
import type { EtatFranchise, Modele, SaisiePost } from '../../lib/franchise/store'
import { datesSerie } from '../../lib/franchise/store'
import { lireTrooper, photoLocale, trooperLien, trooperTextes } from '../../lib/franchise/api'
import { FAMILLES, gabaritServeur, gabaritsPour, pdfA4, rendre, telecharger } from '../../lib/franchise/trooper'
import type { DonneesVisuel, Famille, LienPartage, ProduitTr, Proposition, Propositions, TextesTr, TextesVisuel } from '../../lib/franchise/trooper'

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
const CHAMPS_VISUEL: [keyof TextesVisuel, string, number][] = [
  ['titre', 'Titre', 28],
  ['surtitre', 'Accroche', 40],
  ['quand', 'Quand', 40],
  ['grand', 'En grand', 8],
  ['phrase', 'Phrase', 60],
  ['encadre', 'Encadré', 48],
  ['fin', 'Mot de la fin', 40],
]

export default function TrooperPost({ etat, modele, onMoiMeme, onCalendrier }: TrooperPostProps) {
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
  const [format, setFormat] = useState<'post' | 'story' | 'post_story'>('post')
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
  const [serie, setSerie] = useState<Record<string, string[]> | null>(null)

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
  const produits: ProduitTr[] = useMemo(() => {
    const tous = new Map<string, ProduitTr>()
    for (const x of (prop?.produits ?? []).concat(catalogue)) if (!tous.has(x.id)) tous.set(x.id, x)
    return choisis.map((id) => tous.get(id)).filter((x): x is ProduitTr => !!x)
  }, [choisis, prop, catalogue])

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
  const auDefaut = () => {
    let fin = finDuMois(etat.today)
    if (fin <= date) fin = finDuMois(date)
    return fin > maxDate ? (maxDate > date ? maxDate : date) : fin
  }
  const jusqua = au && au >= date ? au : auDefaut()
  const dates = rec !== 'une' ? datesSerie(date, rec, 120).filter((d) => d <= jusqua) : [date]
  const cleDates = dates.join(',')
  useEffect(() => setSerie(null), [cleDates])
  const recMax = Number(r.recurrenceMax) || 0
  const avisSerie =
    rec === 'une'
      ? ''
      : dates.length < 2
        ? 'Une seule date dans cette période : allongez-la, ou publiez une fois.'
        : dates.length > recMax
          ? `Le réseau permet ${recMax} posts au plus dans une série : raccourcissez la période (${dates.length} dates).`
          : ''
  async function ecrireSerie() {
    if (!prop) return
    setErreurs([])
    setOccupe(`Trooper écrit ${dates.length} textes…`)
    try {
      const t = await trooperTextes<TextesTr>({ id: prop.id, n: dates.length, dates, produits: choisis, phrase: prop.phrase ?? '', gabarit: gabaritServeur(gabarit) })
      setSerie(t.serie)
    } catch (e) {
      setErreurs([message(e)])
    } finally {
      setOccupe('')
    }
  }

  // ----- Le corps envoyé au serveur -----
  const p0 = produits[0] ?? null
  const corps = (): SaisiePost => {
    const textesSerie =
      rec !== 'une' && differents && serie
        ? dates.map((_, i) => ({ texte: langs.includes('fr') ? (serie.fr?.[i] ?? textes.fr ?? '') : '', texteNl: langs.includes('nl') ? (serie.nl?.[i] ?? textes.nl ?? '') : '' }))
        : undefined
    return {
      template: modele.id,
      product: p0?.id ?? null,
      link: lienPost,
      fb,
      ig,
      date,
      time,
      offre: prop?.offre ? { genre: 'promotion', id: prop.offre.id, nom: prop.offre.nom, du: prop.offre.du, au: prop.offre.au } : null,
      format,
      recurrence: rec !== 'une' ? { freq: rec, n: dates.length } : null,
      texte: langs.includes('fr') ? textes.fr || '' : '',
      texteNl: langs.includes('nl') ? textes.nl || '' : '',
      textes: textesSerie,
      titre: titre.trim(),
      postType: prop?.postType,
      trooper: { proposition: prop?.id ?? '', type: prop?.type ?? '', gabarit },
    }
  }
  const verifier = (b: SaisiePost): string[] => {
    const err = avisSerie ? [avisSerie, ...check(etat, b).filter((e) => !e.startsWith('Répétez le post'))] : check(etat, b)
    const tous = [b.texte, b.texteNl].concat((b.textes ?? []).flatMap((x) => [x.texte, x.texteNl]))
    for (const L of langs) if (!String(L === 'nl' ? b.texteNl : b.texte).trim()) err.push(`Écrivez le texte en ${L === 'nl' ? 'néerlandais' : 'français'}, la langue de votre Page.`)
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
      if (format === 'story') b.visual = await rendre(gabarit, d, 'story', formatReseau)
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
        <button type="button" className="is-on" aria-pressed>
          Avec Trooper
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
  const apercu = apercus[g?.id ?? ''] || ''
  const texteApercu = langs.map((L) => textes[L] || '').filter(Boolean).join('\n\n')
  const familles = (['agent', 'reseau', 'chiffre'] as Famille[]).filter((f) => gabarits.some((x) => x.famille === f))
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
                {dLabel(date)} · {time}
              </span>
            </span>
          </div>
          {texteApercu ? <p className="ftr__fb-t">{texteApercu}</p> : null}
          {apercu ? <img src={apercu} alt="Visuel du post" /> : <div className="ftr__fb-vide">Trooper dessine le visuel…</div>}
        </div>
      </section>
    </aside>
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
              Pour « {prop.titre} », je prendrais <b>{g?.nom}</b>. Tous les visuels sont possibles : choisissez, et changez les textes posés si vous voulez.
            </Bulle>
            {familles.map((f) => (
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
            <Bloc titre="Les produits sur le visuel">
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
                  ] as ['post' | 'post_story' | 'story', string][]
                )
                  .filter(([k]) => k === 'post' || r.story !== false)
                  .map(([k, label]) => (
                    <button key={k} type="button" className={`fpub__puce${format === k ? ' is-on' : ''}`} onClick={() => setFormat(k)}>
                      {label}
                    </button>
                  ))}
                {g?.famille === 'reseau'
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
            que vous choisissez, avec un texte différent à chaque date si vous voulez.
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
                  {!au && finDuMois(etat.today) > maxDate ? (
                    <span className="muted fpub__petit">Jusqu’à la fin du mois, sauf ce que le réseau ne permet pas : il programme jusqu’au {dShort(maxDate)}.</span>
                  ) : null}
                  <label className="fpub__inline">
                    <input type="checkbox" checked={differents} onChange={() => setDifferents(!differents)} /> Un texte différent à chaque date
                  </label>
                  {differents ? (
                    serie ? (
                      <div className="ftr__serie">
                        {dates.map((d, i) => (
                          <div key={d} className="ftr__serie-ligne">
                            <span className={`ftr__serie-date${horsRegle(d) ? ' is-ko' : ''}`} title={horsRegle(d) || undefined}>
                              {dLabel(d)}
                            </span>
                            <div className="ftr__serie-textes">
                              {langs.map((L) => (
                                <textarea
                                  key={L}
                                  className="fpub__champ"
                                  rows={2}
                                  maxLength={700}
                                  value={serie[L]?.[i] ?? ''}
                                  onChange={(e) => setSerie((x) => (x ? { ...x, [L]: (x[L] ?? []).map((t, j) => (j === i ? e.target.value : t)) } : x))}
                                />
                              ))}
                            </div>
                          </div>
                        ))}
                      </div>
                    ) : (
                      <button type="button" className="btn" disabled={!!occupe} onClick={ecrireSerie}>
                        Trooper écrit les {dates.length} textes
                      </button>
                    )
                  ) : (
                    <span className="muted fpub__petit">Le même texte à chaque date : {dates.map((d) => dShort(d)).join(', ')}.</span>
                  )}
                </>
              ) : null}
            </Bloc>
          ) : null}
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
                    {g?.nom} · {format === 'post' ? 'post' : format === 'story' ? 'story seule' : 'post et story'}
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
                  <td>Validation</td>
                  <td>{r.validation === 'toujours' || (r.validation === 'modele' && modele.validation) ? 'le réseau valide avant publication' : 'publication directe, dans les règles du réseau'}</td>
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
                Programmer
              </button>
            </div>
          </div>
        </div>
        {droite}
      </div>
    </div>
  )
}
