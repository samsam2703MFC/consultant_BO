import { useEffect, useMemo, useRef, useState } from 'react'
import type { ReactNode } from 'react'
import './nouvelle-pub.css'
import { DAYS, addDays, argent, d2, daysBetween, dShort, fmt } from '../../lib/social/format'
import { imageSocial } from '../../lib/social/refs'
import { parId } from '../../lib/social/store'
import type { EtatSocial, Serveur } from '../../lib/social/store'
import { languesDe } from '../../lib/social/ecrans'
import { BOUTONS, CATEGORIES_SPECIALES, ENCHERES_AVEC_MONTANT, LIBELLES_BOUTONS, OBJECTIFS, PLATEFORMES, STRATEGIES_ENCHERE } from '../../lib/social/meta-refs'
import {
  controlerPub,
  ecrireBrouillonPub,
  estimerPub,
  fermerBrouillonPub,
  lireBrouillonPub,
  lireLiensPub,
  lirePublicsPub,
  repartirBudgetPub,
  reprendreCampagne,
  traduirePubNl,
} from '../../lib/social/api-publicites'
import type { ComptesPub, ControlePub, EstimationPub, LienPub, PublicPub, RepartitionPub } from '../../lib/social/api-publicites'
import { deposerFichier, lireCatalogue, lireMediatheque } from '../../lib/social/api-post'
import type { MediaCommun, NavProduit } from '../../lib/social/api-post'
import Erreur from '../../components/Erreur'
import { copierCampagne } from '../../lib/social/api-publicites'
import type { Assistant, MediaPub, PostPub, Pub } from './PublicitesView'
import { formatDe } from './PublicitesView'
import Heure24 from '../../components/Heure24'

/**
 * « Nouvelle publicité » — l'assistant des maquettes du 04/12/2026, en six étapes et un écran de fin :
 * objectif · boutiques et zone · public · créa · budget et dates · vérifier et publier → pub créée.
 *
 * Il produit la même description (`spec`, type Assistant) que l'ancien assistant, gardée sur la pub et lue par le
 * serveur (src/ads.php) : c'est toujours le serveur qui crée chez Meta. Il y ajoute ce que le serveur sait faire
 * depuis le 04/12/2026 (src/pubassistant.php) : une part de budget par boutique, le lien du webshop de chaque
 * boutique, les UTM écrits tout seuls, un visuel de la médiathèque ou du webshop, des publics enregistrés, et un
 * brouillon tenu côté serveur. L'ancien assistant reste derrière « Mode avancé ».
 */

const LIMITES = { message: 125, headline: 40, description: 30 }
const ETAPES = ['Objectif', 'Boutiques et zone', 'Public', 'Créa', 'Budget et dates', 'Vérifier et publier']
const INTERETS = ['Boulangerie', 'Pâtisserie', 'Famille', 'Brunch', 'Café', 'Bio et local', 'Cuisine maison', 'Anti-gaspillage']
const ASSET = import.meta.env.BASE_URL

type But = NonNullable<Assistant['but']>
interface DefBut {
  id: But
  titre: string
  court: string
  desc: string
  icone: string
  objective: string
  goal: string
  dest: string
  cta: string
}
/** Ce que doit faire la pub, dit en clair ; le terme de Meta n'apparaît qu'au survol. */
const BUTS: DefBut[] = [
  { id: 'boutique', titre: 'Faire venir en boutique', court: 'Faire venir', desc: 'Les gens autour de la boutique, avec l’itinéraire.', icone: 'bread-1.png', objective: 'OUTCOME_AWARENESS', goal: 'REACH', dest: '', cta: 'GET_DIRECTIONS' },
  { id: 'site', titre: 'Envoyer vers le site, commander', court: 'Site', desc: 'Le webshop de la boutique ou une page du site.', icone: 'click-collect.png', objective: 'OUTCOME_TRAFFIC', goal: 'LINK_CLICKS', dest: 'WEBSITE', cta: 'ORDER_NOW' },
  { id: 'contacts', titre: 'Récolter des contacts', court: 'Contacts', desc: 'Un formulaire Facebook : nom, e-mail, téléphone.', icone: 'cake-slice.png', objective: 'OUTCOME_LEADS', goal: 'LEAD_GENERATION', dest: 'ON_AD', cta: 'SIGN_UP' },
  { id: 'notoriete', titre: 'Faire connaître', court: 'Notoriété', desc: 'Montrer la marque ou une vidéo au plus grand nombre.', icone: 'croissant.png', objective: 'OUTCOME_AWARENESS', goal: 'REACH', dest: '', cta: 'LEARN_MORE' },
  { id: 'messages', titre: 'Recevoir des messages', court: 'Messages', desc: 'Commandes et questions par Messenger ou WhatsApp.', icone: 'rolls.png', objective: 'OUTCOME_ENGAGEMENT', goal: 'CONVERSATIONS', dest: 'MESSENGER', cta: 'MESSAGE_PAGE' },
]
const butDe = (w: Assistant): DefBut =>
  BUTS.find((b) => b.id === w.but) ??
  BUTS.find((b) => b.objective === w.objective && b.cta === w.cta) ??
  BUTS.find((b) => b.objective === w.objective) ??
  BUTS[1]

/** Les pages du site connues (la liste ne s'invente pas : le reste passe par « Une adresse libre »). */
const PAGES_SITE: [string, string][] = [
  ['https://www.latelierby.be/', 'Accueil du site'],
  ['https://franchise.atelierby.be/', 'Devenir franchisé'],
]

const centimes = (v: number) => Math.round((Number(v) || 0) * 100)
/** Répartit un montant à parts égales, au centime près (le reste va aux premières boutiques). */
function partsEgales(ids: string[], total: number): Record<string, number> {
  const out: Record<string, number> = {}
  if (!ids.length) return out
  const c = centimes(total)
  const base = Math.floor(c / ids.length)
  let reste = c - base * ids.length
  for (const id of ids) {
    out[id] = (base + (reste > 0 ? 1 : 0)) / 100
    if (reste > 0) reste--
  }
  return out
}
const somme = (o: Record<string, number> | undefined, ids?: string[]) =>
  Math.round(Object.entries(o ?? {}).reduce((s, [k, v]) => s + (!ids || ids.includes(k) ? Number(v) || 0 : 0), 0) * 100) / 100

/** Distance en km et surface commune de deux disques (km²) — comme le serveur (socPubChevauchement). */
function km(a: [number, number], b: [number, number]) {
  const r = 6371
  const la1 = (a[0] * Math.PI) / 180
  const la2 = (b[0] * Math.PI) / 180
  const h = Math.sin((la2 - la1) / 2) ** 2 + Math.cos(la1) * Math.cos(la2) * Math.sin((((b[1] - a[1]) * Math.PI) / 180) / 2) ** 2
  return 2 * r * Math.asin(Math.min(1, Math.sqrt(h)))
}
function chevauchement(r1: number, r2: number, d: number) {
  if (d >= r1 + r2) return 0
  if (d <= Math.abs(r1 - r2)) return Math.PI * Math.min(r1, r2) ** 2
  const a = r1 * r1 * Math.acos((d * d + r1 * r1 - r2 * r2) / (2 * d * r1))
  const b = r2 * r2 * Math.acos((d * d + r2 * r2 - r1 * r1) / (2 * d * r2))
  const c = 0.5 * Math.sqrt(Math.max(0, (-d + r1 + r2) * (d + r1 - r2) * (d - r1 + r2) * (d + r1 + r2)))
  return a + b - c
}

/** « Sam. 5/12 » */
const jourCourt = (s: string) => {
  if (!s) return '—'
  const d = d2(s)
  const j = DAYS[d.getDay()]
  return `${j.charAt(0).toUpperCase()}${j.slice(1)} ${d.getDate()}/${d.getMonth() + 1}`
}
const domaineDe = (u: string) => ((u.match(/^https?:\/\/([^/?#]+)/i) || [])[1] || '').toLowerCase().split('.').slice(-2).join('.')

export interface NouvellePubProps {
  initial: Assistant
  /** Ouvert par « Nouvelle publicité » : le brouillon enregistré, s'il y en a un, est repris. */
  reprendreBrouillon: boolean
  etapeInitiale?: number
  etat: EtatSocial
  serveur: Serveur
  TODAY: string
  COMPTES: ComptesPub
  RESEAU_ACC: string
  IDS: Record<string, Record<string, string>>
  GEO: (sid: string) => [number, number]
  totalOf: (a: Pub) => number
  lienLeads: string
  onGererFormulaires?: () => void
  /** Une nouvelle pub, prête à enregistrer : le serveur la crée chez Meta. */
  onEnvoyer: (ad: Pub) => void
  onQuitter: () => void
  onModeAvance: (w: Assistant) => void
  onSuivi: (id: string) => void
  onAutre: () => void
  onDupliquer: (w: Assistant) => void
  /** « Partir d’une idée » : le spécialiste marketing monte la campagne (01/01/2027). */
  onAgent?: (pour: 'magasin' | 'magasins' | 'marque') => void
  /** Une campagne a été copiée telle quelle chez Meta : l’assistant se ferme, la liste se relit. */
  onCopiee?: (message: string) => void
}

export default function NouvellePub(P: NouvellePubProps) {
  const { etat, serveur } = P
  const [w, setWBrut] = useState<Assistant>(P.initial)
  const [etape, setEtape] = useState(P.etapeInitiale ?? 1)
  const [maj, setMaj] = useState('')
  const [repris, setRepris] = useState<string | null>(null)
  /** « Reprendre une campagne » depuis l’écran d’entrée : ouvre et amène au bloc de reprise. */
  const [voirReprise, setVoirReprise] = useState(false)
  const repriseRef = useRef<HTMLDivElement>(null)
  const [enregistrement, setEnregistrement] = useState<'' | 'encours' | 'erreur'>('')
  const [err, setErr] = useState('')
  const [placement, setPlacement] = useState<'fil' | 'ig' | 'story'>('fil')
  const [shopApercu, setShopApercu] = useState('')
  const [liens, setLiens] = useState<LienPub[]>([])
  const [ventes, setVentes] = useState<RepartitionPub | null>(null)
  const [ventesLecture, setVentesLecture] = useState(false)
  const [controles, setControles] = useState<{ liste: ControlePub[]; erreurs: number; conseils: number } | null>(null)
  const [controlesLecture, setControlesLecture] = useState(false)
  const [estim, setEstim] = useState<EstimationPub | null>(null)
  const [publics, setPublics] = useState<PublicPub[]>([])
  const [avances, setAvances] = useState(false)
  const [creeId, setCreeId] = useState<string | null>(null)
  /** Le brouillon enregistré est lu (ou il n'y avait rien à lire) : l'enregistrement au fil de la saisie peut commencer. */
  const [pret, setPret] = useState(!P.reprendreBrouillon)
  const corps = useRef<HTMLDivElement>(null)
  // Une nouvelle étape s'ouvre en haut.
  useEffect(() => {
    corps.current?.scrollTo(0, 0)
  }, [etape])

  const SHOPS = etat.shops.filter((x) => !x.test)
  const ads = etat.ads as unknown as Pub[]
  const posts = etat.posts as unknown as PostPub[]
  const nom = (id: string) => parId(etat.shops, id)?.name ?? id
  const ids = (sid: string) => P.IDS[sid] || {}
  const propres = SHOPS.filter((sh) => sh.ads === 'connected' || !!ids(sh.id).ad_account_id)
  const but = butDe(w)
  const obj = OBJECTIFS.find((o) => o.id === w.objective) || OBJECTIFS[1]
  const reseau = w.account === 'reseau'
  const dark = w.crea === 'new'
  const jours = Math.max(1, daysBetween(w.start, w.end) + 1)
  const camp = w.campaign ? parId(etat.campaigns, w.campaign) : null
  const actDe = (sid: string) => (reseau ? P.RESEAU_ACC : ids(sid).ad_account_id || '')
  const cpt = P.COMPTES[actDe(w.shops[0] || SHOPS[0]?.id || '')] || {}
  const dev = cpt.devise || 'EUR'
  const m$ = (v: number | null | undefined, d = 0) => argent(v, dev, d)
  const total = somme(w.budgets, w.shops)
  const parBoutique = (sid: string) => Number(w.budgets?.[sid] ?? 0)
  const nlRequis = (sid: string) => (w.lang === 'nl' || w.lang === 'both' ? true : w.lang === 'fr' ? false : languesDe(etat, sid).includes('nl'))
  const shopsNl = w.shops.filter(nlRequis)
  const campLeft = camp ? Number(camp.budget || 0) - ads.filter((x) => x.campaign === camp.id).reduce((x, y) => x + Math.min(P.totalOf(y), y.cap || Infinity), 0) : null
  const depense = w.budgetType === 'daily' ? total * jours : total
  const shopVu = w.shops.includes(shopApercu) ? shopApercu : w.shops[0] || SHOPS[0]?.id || ''

  /** Une modification : l'écran se met à jour, le brouillon s'enregistre un instant plus tard. */
  const W = (patch: Partial<Assistant>) => {
    setWBrut((x) => ({ ...x, ...patch }))
    setErr('')
  }

  // ---- Brouillon : repris à l'ouverture, enregistré au fil de la saisie (côté serveur, un par personne) ----
  useEffect(() => {
    if (!P.reprendreBrouillon) return
    let vivant = true
    lireBrouillonPub()
      .then((b) => {
        if (!vivant) return
        if (b && b.spec && typeof b.spec === 'object' && Array.isArray((b.spec as { shops?: unknown }).shops)) {
          setWBrut({ ...P.initial, ...(b.spec as Partial<Assistant>) })
          setEtape(Math.min(6, Math.max(1, b.etape || 1)))
          setMaj(b.maj)
          setRepris(b.maj)
        }
      })
      .catch(() => {})
      .finally(() => {
        if (vivant) setPret(true)
      })
    return () => {
      vivant = false
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])
  useEffect(() => {
    if (!pret || creeId) return
    const t = window.setTimeout(() => {
      setEnregistrement('encours')
      ecrireBrouillonPub(w, etape)
        .then((b) => {
          setMaj(b.maj)
          setEnregistrement('')
        })
        .catch(() => setEnregistrement('erreur'))
    }, 900)
    return () => window.clearTimeout(t)
  }, [w, etape, creeId, pret])
  /** « Quitter » : le brouillon est enregistré tel quel, sans attendre. */
  const quitter = () => {
    if (pret && !creeId) ecrireBrouillonPub(w, etape).catch(() => {})
    P.onQuitter()
  }

  // ---- Liens et UTM de chaque boutique, tels que le serveur les enverra ----
  const cleLiens = JSON.stringify([w.shops, w.lienMode, w.lienProduit, w.link, w.utmAuto, w.urlTags, w.campaign])
  useEffect(() => {
    if (!w.shops.length) {
      setLiens([])
      return
    }
    const t = window.setTimeout(() => {
      lireLiensPub(w)
        .then(setLiens)
        .catch(() => {})
    }, 350)
    return () => window.clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [cleLiens])

  // ---- Répartition : parts égales et « à la main » ici ; « selon les ventes » par le serveur (caisse, 28 jours) ----
  const repartir = (mode: Assistant['repartition'], montant: number, shops: string[]) => {
    if (mode === 'main') {
      const b: Record<string, number> = {}
      shops.forEach((id) => (b[id] = Number(w.budgets?.[id] ?? 0)))
      const s = somme(b)
      W({ repartition: 'main', budgets: s > 0 ? b : partsEgales(shops, montant) })
      return
    }
    W({ repartition: mode, budgets: partsEgales(shops, montant) })
    if (mode === 'ventes' && shops.length) {
      setVentesLecture(true)
      repartirBudgetPub(shops, montant, 'ventes')
        .then((r) => {
          setVentes(r)
          setWBrut((x) => (x.repartition === 'ventes' ? { ...x, budgets: r.parts } : x))
        })
        .catch((e: unknown) => setVentes({ mode: 'egal', parts: {}, ca: {}, note: `Ventes illisibles : ${e instanceof Error ? e.message : String(e)} — parts égales.`, erreurs: [] }))
        .finally(() => setVentesLecture(false))
    }
  }
  const changerTotal = (montant: number) => repartir(w.repartition === 'main' ? 'egal' : w.repartition || 'egal', montant, w.shops)
  const basculerBoutique = (sid: string) => {
    const shops = w.shops.includes(sid) ? w.shops.filter((x) => x !== sid) : w.shops.concat(sid)
    const radius = { ...w.radius, [sid]: w.radius[sid] ?? 8 }
    setWBrut((x) => ({ ...x, shops, radius }))
    // La part d'une boutique reste la même : le total suit le nombre de boutiques cochées.
    const parShop = w.shops.length && total > 0 ? total / w.shops.length : 7.5
    repartir(w.repartition === 'main' ? 'egal' : w.repartition || 'egal', Math.round(parShop * shops.length * 100) / 100, shops)
  }

  // ---- Estimation de Meta (étapes 3 et 5) ----
  const cleEstim = JSON.stringify([w.shops, w.radius, w.ageMin, w.ageMax, w.gender, w.interests, w.advantage, w.budgets, w.start, w.end, w.budgetType, w.goal, w.account])
  useEffect(() => {
    if (etape !== 3 && etape !== 5) return
    const t = window.setTimeout(() => {
      estimerPub(w)
        .then(setEstim)
        .catch((e: unknown) => setEstim({ source: 'module', raison: e instanceof Error ? e.message : String(e) }))
    }, 600)
    return () => window.clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [cleEstim, etape])

  // ---- Publics enregistrés ----
  useEffect(() => {
    lirePublicsPub()
      .then(setPublics)
      .catch(() => {})
  }, [])

  // ---- Contrôles avant envoi (étape 6) ----
  const relireControles = () => {
    setControlesLecture(true)
    controlerPub(w)
      .then((r) => setControles({ liste: r.controles, erreurs: r.erreurs, conseils: r.conseils }))
      .catch((e: unknown) => setControles({ liste: [{ niveau: 'erreur', etape: 6, texte: `Contrôles impossibles : ${e instanceof Error ? e.message : String(e)}` }], erreurs: 1, conseils: 0 }))
      .finally(() => setControlesLecture(false))
  }
  useEffect(() => {
    if (etape === 6) relireControles()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [etape])

  // ---- Estimation du module (sans Meta) : densité moyenne autour des boutiques, comme l'ancien assistant ----
  const audModule =
    w.shops.reduce((x, id) => x + Math.round(Math.PI * (w.radius[id] ?? 8) * (w.radius[id] ?? 8) * 210), 0) *
    ((w.ageMax - w.ageMin) / 47) *
    (w.gender === 'all' ? 1 : 0.5) *
    (w.advantage ? 1.35 : 1) *
    (1 - 0.06 * Math.max(0, w.interests.length - 1))

  // ---- Les textes vus dans l'aperçu : ceux de la langue de la boutique ----
  const enNl = nlRequis(shopVu) && !(languesDe(etat, shopVu).includes('fr') && w.lang !== 'nl') && !!w.messageNl
  const remplirApercu = (t: string) => t.replace(/\{boutique\}|\{ville\}/g, nom(shopVu))
  const msgVu = remplirApercu(enNl ? w.messageNl : w.message)
  const titreVu = enNl && w.headlineNl ? w.headlineNl : w.headline
  const descVu = enNl && w.descriptionNl ? w.descriptionNl : w.description
  const post = w.post ? posts.find((p) => p.id === w.post) ?? null : null
  const visuel = w.boost?.img || (dark ? w.media?.items?.[0]?.poster || w.media?.items?.[0]?.src || post?.img : post?.img) || ''
  const lienVu = liens.find((l) => l.shop === shopVu)?.lien || w.link || ''
  const ctaLabel = LIBELLES_BOUTONS[w.cta] || 'En savoir plus'

  // ---- Les étapes faites (sous-titres de la frise) ----
  const resume: Record<number, string> = {
    1: `${but.court}${camp ? ` · ${camp.name}` : ''}`,
    2: w.shops.map(nom).join(', ') || '—',
    3: `${w.ageMin}–${w.ageMax >= 65 ? '65+' : w.ageMax} ans`,
    4: w.boost ? 'Post boosté' : `${dark ? 'Dark post' : 'Post sponsorisé'} · ${dark ? { image: 'image', carousel: 'carrousel', video: 'vidéo' }[w.media?.kind || 'image'] : formatDe(post).label.toLowerCase()}`,
    5: `${m$(total)}${w.budgetType === 'daily' ? ' / jour' : ' au total'}`,
  }

  // ---- Ce qui empêche de passer à l'étape suivante (le reste est contrôlé à l'étape 6, par le serveur) ----
  const bloquant = (n: number): string => {
    if (n === 1 && !w.adName.trim()) return 'Donnez un nom à la pub.'
    if (n === 2 && !w.shops.length) return 'Cochez au moins une boutique.'
    if (n === 4 && !w.boost && dark && !(w.media?.items?.length || w.post)) return 'Choisissez un visuel.'
    if (n === 4 && !w.boost && !dark && !w.post) return 'Choisissez la publication à sponsoriser.'
    if (n === 4 && w.objective === 'OUTCOME_LEADS' && !w.leadForm) return 'Choisissez le formulaire de leads.'
    if (n === 5 && (w.end < w.start || total <= 0)) return 'Vérifiez les dates et le montant.'
    return ''
  }
  const aller = (n: number) => {
    setEtape(n)
    setErr('')
  }
  const nomPropose = `${camp ? `${camp.name} · ` : ''}${but.court.toLowerCase()} · ${MOIS_COURT[d2(w.start).getMonth()]} ${d2(w.start).getFullYear()}`
  const suivant = () => {
    // Sans nom saisi, la pub prend le nom proposé (affiché dans le champ).
    if (etape === 1 && !w.adName.trim()) {
      W({ adName: nomPropose, name: nomPropose })
      aller(2)
      return
    }
    const e = bloquant(etape)
    if (e) {
      setErr(e)
      return
    }
    aller(Math.min(6, etape + 1))
  }

  // ---- Envoi ----
  const envoyer = (publier: boolean) => {
    const statut = publier ? 'ACTIVE' : 'PAUSED'
    const spec: Assistant = { ...w, status: statut, adStatus: statut, amount: total, name: w.name.trim() || w.adName }
    const id = `a${Date.now()}`
    const ad: Pub = {
      id,
      name: w.adName,
      campaign: w.campaign || null,
      objective: w.boost ? `${obj.label} · boost` : obj.label,
      metaObjective: w.objective,
      shops: w.shops,
      scope: reseau ? 'reseau' : 'boutique',
      budgetType: w.budgetType === 'daily' ? 'quotidien' : 'total',
      budget: total,
      cap: w.spendCap,
      spent: 0,
      start: w.start,
      end: w.end,
      status: publier ? 'En revue' : 'En pause',
      radius: Math.round(w.shops.reduce((x, s) => x + (w.radius[s] ?? 8), 0) / Math.max(1, w.shops.length)),
      post: w.post,
      leadForm: w.leadForm || null,
      dark,
      variants: 1 + (w.variants || []).length,
      devise: dev,
      spec,
    }
    if (w.boost) {
      ad.boost = w.boost
      if (w.boost.img) ad.thumb = w.boost.img
    } else if (dark && w.media?.items?.[0]) ad.thumb = w.media.items[0].poster || w.media.items[0].src
    P.onEnvoyer(ad)
    setCreeId(id)
    fermerBrouillonPub().catch(() => {})
  }

  const nPubs = reseau ? 1 : w.shops.length
  const cree = creeId ? ads.find((a) => a.id === creeId) ?? null : null

  // ---------------------------------------------------------------------------------------------
  const seg = <T extends string>(valeur: T, choix: [T, ReactNode, string?][], onPick: (v: T) => void) => (
    <div className="npub__seg" role="group">
      {choix.map(([v, l, t]) => (
        <button key={v} type="button" className={valeur === v ? 'is-on' : ''} aria-pressed={valeur === v} title={t} onClick={() => onPick(v)}>
          {l}
        </button>
      ))}
    </div>
  )

  const apercu = (
    <Apercu
      placement={placement}
      setPlacement={setPlacement}
      shops={w.shops.length ? w.shops : SHOPS.slice(0, 1).map((s) => s.id)}
      shop={shopVu}
      setShop={setShopApercu}
      nom={nom}
      message={msgVu}
      titre={titreVu}
      description={descVu}
      image={visuel}
      domaine={domaineDe(lienVu) || 'latelierby.be'}
      cta={ctaLabel}
      sansLien={w.cta === 'GET_DIRECTIONS' || w.cta === 'MESSAGE_PAGE' || w.objective === 'OUTCOME_LEADS'}
    />
  )

  return (
    <div className="npub" role="dialog" aria-modal="true" aria-label="Nouvelle publicité">
      <header className="npub__tete">
        <div>
          <p className="npub__k">Réseaux sociaux · Publicités Meta</p>
          <h1>{creeId ? 'Pub créée' : 'Nouvelle publicité'}</h1>
        </div>
        <span className="npub__sp" />
        {!creeId ? (
          <>
            <span className="npub__enreg" title="Le brouillon est gardé sur le serveur : il vous attend à la prochaine « Nouvelle publicité ».">
              <i className={enregistrement === 'erreur' ? 'is-ko' : enregistrement === 'encours' ? 'is-encours' : ''} />
              {enregistrement === 'erreur' ? 'Brouillon non enregistré' : maj ? `Brouillon enregistré · ${maj.slice(11, 16)}` : 'Brouillon'}
            </span>
            <button
              type="button"
              className="btn btn--ghost"
              title="L’ancien assistant, champ par champ (campagne → ad set → créa → pub), avec les réglages de cette pub"
              onClick={() => P.onModeAvance(w)}
            >
              Mode avancé
            </button>
            <button type="button" className="btn" onClick={quitter} title="Le brouillon reste enregistré : il vous attend à la prochaine « Nouvelle publicité ».">
              Quitter
            </button>
          </>
        ) : null}
      </header>

      {!creeId ? (
        <nav className="npub__frise" aria-label="Étapes">
          {ETAPES.map((l, i) => {
            const n = i + 1
            const fait = n < etape
            return (
              <button key={l} type="button" className={`npub__st${fait ? ' is-fait' : ''}${n === etape ? ' is-on' : ''}`} onClick={() => (n < etape ? aller(n) : n > etape && !bloquant(etape) ? aller(n) : null)}>
                <span className="npub__n">{fait ? '✓' : n}</span>
                <span className="npub__st-txt">
                  {l}
                  {fait && resume[n] ? <span className="npub__sub">{resume[n]}</span> : null}
                </span>
                {n < 6 ? <span className="npub__barre" /> : null}
              </button>
            )
          })}
        </nav>
      ) : null}

      <div className="npub__corps" ref={corps}>
        <div className="npub__col">
          {repris && etape < 7 && !creeId ? (
            <div className="npub__alerte is-g">
              Brouillon du {dShort(repris.slice(0, 10))} à {repris.slice(11, 16)} repris.
              <span className="npub__sp" />
              <button
                type="button"
                className="btn btn--sm"
                onClick={() => {
                  setWBrut(P.initial)
                  setEtape(1)
                  setRepris(null)
                }}
              >
                Repartir de zéro
              </button>
            </div>
          ) : null}

          {creeId ? (
            <Fin
              w={w}
              cree={cree}
              nom={nom}
              camp={camp}
              SHOPS={SHOPS}
              parBoutique={parBoutique}
              m$={m$}
              visuel={visuel}
              onSuivi={() => P.onSuivi(creeId)}
              onAutre={P.onAutre}
              onDupliquer={P.onDupliquer}
            />
          ) : null}

          {/* ---- 1 · Objectif ---- */}
          {!creeId && etape === 1 ? (
            <>
              <ParOuCommencer
                ads={ads}
                w={w}
                W={W}
                onAgent={P.onAgent}
                onCopiee={P.onCopiee}
                onReprendre={() => {
                  setVoirReprise(true)
                  setTimeout(() => repriseRef.current?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 60)
                }}
              />
              <section className="npub__carte">
                <h2>Que doit faire cette pub ?</h2>
                <div className="npub__buts">
                  {BUTS.map((b) => {
                    const o = OBJECTIFS.find((x) => x.id === b.objective)
                    const on = but.id === b.id
                    return (
                      <button
                        key={b.id}
                        type="button"
                        className={`npub__choix${on ? ' is-on' : ''}`}
                        title={`Meta : ${o?.label ?? ''} (${b.objective}) · bouton ${LIBELLES_BOUTONS[b.cta]}`}
                        aria-pressed={on}
                        onClick={() => {
                          const lien = b.id === 'site' ? { lienMode: w.lienMode || ('webshop' as const) } : {}
                          W({ but: b.id, objective: b.objective, goal: b.goal, dest: b.dest, cta: b.cta, ...lien })
                        }}
                      >
                        <span className="npub__choix-l">
                          <img src={`${ASSET}img/${b.icone}`} alt="" />
                          <span className={`npub__radio${on ? ' is-on' : ''}`} />
                        </span>
                        <span className="npub__choix-t">{b.titre}</span>
                        <span className="npub__choix-d">{b.desc}</span>
                        <span className={`npub__badge${on ? ' is-g' : ''}`}>Bouton : {LIBELLES_BOUTONS[b.cta]}</span>
                      </button>
                    )
                  })}
                </div>
                <p className="npub__petit">Le bouton suit l’objectif ; il se change à l’étape 4.</p>
              </section>
              <section className="npub__carte npub__g2">
                <label className="npub__champ">
                  <span>Opération marketing</span>
                  <select
                    value={w.campaign}
                    onChange={(e) => {
                      const c = parId(etat.campaigns, e.target.value)
                      W({ campaign: e.target.value, adName: w.adName || (c ? `${c.name}` : '') })
                    }}
                  >
                    <option value="">Hors opération</option>
                    {etat.campaigns
                      .filter((c) => c.status !== 'terminée')
                      .map((c) => (
                        <option key={c.id} value={c.id}>
                          {c.name}
                        </option>
                      ))}
                  </select>
                  {camp && campLeft != null && dev === 'EUR' ? <span className="npub__petit">reste {m$(campLeft)} au fonds de l’opération</span> : null}
                </label>
                <label className="npub__champ">
                  <span>Nom de la pub</span>
                  <span className="npub__inp">
                    <input type="text" value={w.adName} placeholder={nomPropose} onChange={(e) => W({ adName: e.target.value, name: e.target.value })} />
                    {!w.adName ? <span className="npub__petit">proposé</span> : null}
                  </span>
                </label>
              </section>
              <div ref={repriseRef}>
                <RepartirDe ads={ads} TODAY={P.TODAY} w={w} setW={(x) => setWBrut(x)} ouvert={voirReprise} />
              </div>
            </>
          ) : null}

          {/* ---- 2 · Boutiques et zone ---- */}
          {!creeId && etape === 2 ? (
            <>
              <section className="npub__carte npub__ligne">
                <span>Qui paie et diffuse</span>
                {seg(
                  w.account,
                  [
                    ['boutique', 'Une pub par boutique', propres.length ? 'Chaque boutique sur son compte publicitaire, sa Page, sa langue' : 'Aucune boutique n’a son propre compte publicitaire'],
                    ['reseau', 'Une pub pour le réseau', P.RESEAU_ACC ? `Une campagne sur le compte réseau ${P.RESEAU_ACC}, un ensemble par boutique` : 'Compte réseau non renseigné (Paramètres → API Meta)'],
                  ],
                  (v) => W({ account: v }),
                )}
                <span className="npub__petit">{reseau ? 'une campagne sur le compte réseau, une zone par boutique' : 'chaque boutique sur son compte publicitaire, sa Page, sa langue'}</span>
              </section>
              <section className="npub__carte npub__table-carte">
                <table className="npub__table">
                  <thead>
                    <tr>
                      <th style={{ width: 34 }} />
                      <th>Boutique</th>
                      <th>Langue</th>
                      <th>Rayon autour de la boutique</th>
                      <th />
                    </tr>
                  </thead>
                  <tbody>
                    {SHOPS.map((sh) => {
                      const on = w.shops.includes(sh.id)
                      const compte = reseau || !!ids(sh.id).ad_account_id
                      const r = w.radius[sh.id] ?? 8
                      const min = w.special.length ? 15 : 1
                      return (
                        <tr key={sh.id} className={on ? '' : 'is-off'}>
                          <td>
                            <input type="checkbox" checked={on} disabled={!compte && !on} aria-label={sh.name} onChange={() => basculerBoutique(sh.id)} />
                          </td>
                          <td>
                            {sh.name}
                            <span className="npub__sub">{sh.address || 'adresse inconnue'}</span>
                          </td>
                          <td>
                            {languesDe(etat, sh.id).map((L) => (
                              <span key={L} className="npub__badge">
                                {L.toUpperCase()}
                              </span>
                            ))}
                          </td>
                          <td>
                            {on ? (
                              <span className="npub__rayon">
                                <input
                                  type="range"
                                  min={min}
                                  max={40}
                                  value={r}
                                  aria-label={`Rayon de ${sh.name}`}
                                  onChange={(e) => W({ radius: { ...w.radius, [sh.id]: Math.max(min, Number(e.target.value)) } })}
                                />
                                <span>{r} km</span>
                              </span>
                            ) : (
                              <span className="npub__petit">non ciblée</span>
                            )}
                          </td>
                          <td className="npub__petit">
                            {!compte ? <span className="npub__rouge">sans compte publicitaire</span> : on ? (reseau ? 'compte réseau' : 'compte propre') : ''}
                            {on && nlRequis(sh.id) && dark ? <span className="npub__badge is-w">NL requis</span> : null}
                          </td>
                        </tr>
                      )
                    })}
                  </tbody>
                </table>
                <p className="npub__petit">Langue de chaque boutique : celle de ses réglages. Une boutique NL ou bilingue demande le texte néerlandais à l’étape 4.</p>
              </section>
              <CarteZones shops={w.shops} tous={SHOPS.map((s) => s.id)} radius={w.radius} GEO={P.GEO} nom={nom} />
            </>
          ) : null}

          {/* ---- 3 · Public ---- */}
          {!creeId && etape === 3 ? (
            <>
              <section className="npub__carte npub__ligne npub__ligne--haut">
                <div className="npub__champ npub__grand">
                  <span>Âge</span>
                  <span className="npub__ages">
                    <span>{w.ageMin}</span>
                    <span className="npub__double">
                      <i style={{ left: `${((w.ageMin - 18) / 47) * 100}%`, right: `${100 - ((w.ageMax - 18) / 47) * 100}%` }} />
                      <input type="range" min={18} max={65} value={w.ageMin} disabled={!!w.special.length} aria-label="Âge minimum" onChange={(e) => W({ ageMin: Math.min(Number(e.target.value), w.ageMax) })} />
                      <input type="range" min={18} max={65} value={w.ageMax} disabled={!!w.special.length} aria-label="Âge maximum" onChange={(e) => W({ ageMax: Math.max(Number(e.target.value), w.ageMin) })} />
                    </span>
                    <span>{w.ageMax >= 65 ? '65+' : w.ageMax}</span>
                  </span>
                </div>
                <div className="npub__champ">
                  <span>Sexe</span>
                  {seg(
                    w.gender,
                    [
                      ['all', 'Tous'],
                      ['women', 'Femmes'],
                      ['men', 'Hommes'],
                    ],
                    (v) => (v === 'all' || !w.special.length) && W({ gender: v }),
                  )}
                </div>
              </section>
              <section className="npub__carte">
                <h2>Centres d’intérêt</h2>
                <div className="npub__puces">
                  {INTERETS.concat(w.interests.filter((n) => !INTERETS.includes(n))).map((n) => {
                    const on = w.interests.includes(n)
                    return (
                      <button key={n} type="button" className={`npub__puce${on ? ' is-on' : ''}`} aria-pressed={on} onClick={() => W({ interests: on ? w.interests.filter((x) => x !== n) : w.interests.concat(n) })}>
                        {on ? '✓ ' : ''}
                        {n}
                      </button>
                    )
                  })}
                  <AjoutInteret onAjout={(n) => !w.interests.includes(n) && W({ interests: w.interests.concat(n) })} />
                </div>
                <label className="npub__interrupteur">
                  <input type="checkbox" checked={w.advantage} onChange={() => W({ advantage: !w.advantage })} />
                  <span className="npub__switch" />
                  Laisser Meta élargir le public s’il trouve mieux
                </label>
              </section>
              <section className="npub__carte npub__table-carte">
                <h2>Publics enregistrés</h2>
                <table className="npub__table">
                  <thead>
                    <tr>
                      <th>Public</th>
                      <th>Source</th>
                      <th>Inclure</th>
                      <th>Exclure</th>
                    </tr>
                  </thead>
                  <tbody>
                    {publics.map((p) => {
                      const sens = w.publics?.[p.id]
                      const poser = (v: 'inclure' | 'exclure') => {
                        const x = { ...(w.publics || {}) }
                        if (x[p.id] === v) delete x[p.id]
                        else x[p.id] = v
                        W({ publics: x })
                      }
                      return (
                        <tr key={p.id} className={p.indisponible ? 'is-off' : ''} title={p.indisponible}>
                          <td>
                            {p.nom}
                            {p.indisponible ? <span className="npub__sub">{p.indisponible}</span> : null}
                          </td>
                          <td className="npub__petit">{p.source === 'page' ? 'Page de chaque boutique' : p.source === 'pixel' ? 'pixel de chaque boutique' : 'fichier clients'}</td>
                          <td>
                            <input type="radio" disabled={!!p.indisponible} checked={sens === 'inclure'} onChange={() => {}} onClick={() => poser('inclure')} aria-label={`Inclure ${p.nom}`} />
                          </td>
                          <td>
                            <input type="radio" disabled={!!p.indisponible} checked={sens === 'exclure'} onChange={() => {}} onClick={() => poser('exclure')} aria-label={`Exclure ${p.nom}`} />
                          </td>
                        </tr>
                      )
                    })}
                  </tbody>
                </table>
                <p className="npub__petit">Créés chez Meta à l’envoi, une fois par compte publicitaire ; leur taille se lit ensuite dans le Gestionnaire de publicités.</p>
              </section>
            </>
          ) : null}

          {/* ---- 4 · Créa ---- */}
          {!creeId && etape === 4 ? (
            <Crea w={w} W={W} etat={etat} serveur={serveur} posts={posts} shopsNl={shopsNl} nom={nom} liens={liens} lienLeads={P.lienLeads} onGererFormulaires={P.onGererFormulaires} but={but} />
          ) : null}

          {/* ---- 5 · Budget et dates ---- */}
          {!creeId && etape === 5 ? (
            <>
              <section className="npub__carte">
                <div className="npub__budget">
                  <div className="npub__champ">
                    <span>Budget</span>
                    {seg(
                      w.budgetType,
                      [
                        ['daily', 'Par jour'],
                        ['lifetime', 'Total'],
                      ],
                      (v) => {
                        const montant = v === w.budgetType ? total : v === 'lifetime' ? Math.round(total * jours) : Math.round((total / jours) * 100) / 100
                        setWBrut((x) => ({ ...x, budgetType: v }))
                        repartir(w.repartition === 'main' ? 'egal' : w.repartition || 'egal', montant, w.shops)
                      },
                    )}
                  </div>
                  <label className="npub__champ">
                    <span>Montant</span>
                    <span className="npub__inp">
                      <input type="number" min="1" step="1" value={total || ''} onChange={(e) => changerTotal(Number(e.target.value) || 0)} />
                      <span className="npub__petit">{w.budgetType === 'daily' ? '/ jour' : 'au total'}</span>
                    </span>
                  </label>
                  <label className="npub__champ">
                    <span>Début</span>
                    <span className="npub__inp">
                      <input type="date" value={w.start} min={P.TODAY} onChange={(e) => W({ start: e.target.value })} />
                      <Heure24 value={w.startTime || '07:00'} onChange={(v) => W({ startTime: v })} />
                    </span>
                  </label>
                  <label className="npub__champ">
                    <span>Fin</span>
                    <span className="npub__inp">
                      <input type="date" value={w.end} min={w.start} onChange={(e) => W({ end: e.target.value })} />
                      <Heure24 value={w.endTime || '22:00'} onChange={(v) => W({ endTime: v })} />
                      <span className="npub__petit">{jours} jours</span>
                    </span>
                  </label>
                </div>
                <div className="npub__puces">
                  <span className="npub__petit">Raccourcis :</span>
                  {raccourcis(w.start).map(([l, fin]) => (
                    <button key={l} type="button" className={`npub__puce${w.end === fin ? ' is-on' : ''}`} onClick={() => W({ end: fin })}>
                      {l}
                    </button>
                  ))}
                </div>
              </section>
              <section className="npub__carte npub__table-carte">
                <div className="npub__ligne">
                  <h2>Répartition entre boutiques</h2>
                  <span className="npub__sp" />
                  {seg(
                    (w.repartition || 'egal') as 'egal' | 'ventes' | 'main',
                    [
                      ['egal', 'À parts égales'],
                      ['ventes', 'Selon les ventes', 'Au prorata du chiffre d’affaires de caisse de chaque boutique sur les 28 derniers jours'],
                      ['main', 'À la main'],
                    ],
                    (v) => repartir(v, total || w.amount, w.shops),
                  )}
                </div>
                {w.repartition === 'ventes' && ventes?.note ? <div className="npub__alerte is-w">{ventes.note}</div> : null}
                {w.repartition === 'ventes' && ventesLecture ? <p className="npub__petit">Lecture des ventes de la caisse…</p> : null}
                <table className="npub__table">
                  <thead>
                    <tr>
                      <th>Boutique</th>
                      <th>Part</th>
                      <th>{w.budgetType === 'daily' ? 'Par jour' : 'Total'}</th>
                      <th>{w.budgetType === 'daily' ? `Sur ${jours} jours` : 'Par jour'}</th>
                      {w.repartition === 'ventes' ? <th title="Chiffre d’affaires de caisse des 28 derniers jours">Ventes 28 j</th> : null}
                      <th>Payé par</th>
                    </tr>
                  </thead>
                  <tbody>
                    {w.shops.map((sid) => {
                      const v = parBoutique(sid)
                      const part = total > 0 ? v / total : 0
                      return (
                        <tr key={sid}>
                          <td>{nom(sid)}</td>
                          <td style={{ width: 220 }}>
                            {w.repartition === 'main' ? (
                              <input
                                type="range"
                                min={0}
                                max={Math.max(1, Math.ceil(total * 2))}
                                step={0.5}
                                value={v}
                                aria-label={`Budget de ${nom(sid)}`}
                                onChange={(e) => W({ budgets: { ...w.budgets, [sid]: Number(e.target.value) } })}
                              />
                            ) : (
                              <span className="npub__jauge">
                                <i style={{ width: `${Math.round(part * 100)}%` }} />
                              </span>
                            )}
                          </td>
                          <td>{w.repartition === 'main' ? <input className="npub__mini" type="number" min="0" step="0.5" value={v} onChange={(e) => W({ budgets: { ...w.budgets, [sid]: Number(e.target.value) || 0 } })} /> : m$(v, 2)}</td>
                          <td>{w.budgetType === 'daily' ? m$(v * jours) : m$(v / jours, 2)}</td>
                          {w.repartition === 'ventes' ? <td className="npub__petit">{ventes?.ca?.[sid] != null ? m$(ventes.ca[sid]) : '—'}</td> : null}
                          <td className="npub__petit">{reseau ? 'le compte réseau' : 'son compte publicitaire'}</td>
                        </tr>
                      )
                    })}
                    <tr className="is-total">
                      <td>Total</td>
                      <td />
                      <td>{m$(total, Number.isInteger(total) ? 0 : 2)}</td>
                      <td>{w.budgetType === 'daily' ? m$(depense) : m$(total / jours, 2)}</td>
                      {w.repartition === 'ventes' ? <td /> : null}
                      <td className="npub__petit">{camp && campLeft != null && dev === 'EUR' ? `reste au fonds : ${m$(campLeft - depense)}` : camp ? '' : 'hors opération'}</td>
                    </tr>
                  </tbody>
                </table>
                {camp && campLeft != null && dev === 'EUR' && campLeft - depense < 0 ? <div className="npub__alerte is-w">La dépense prévue dépasse le reste du fonds de « {camp.name} » ({m$(campLeft)}).</div> : null}
              </section>
              <Avances w={w} W={W} ouvert={avances} setOuvert={setAvances} m$={m$} cpt={cpt} />
            </>
          ) : null}

          {/* ---- 6 · Vérifier et publier ---- */}
          {!creeId && etape === 6 ? (
            <>
              <section className="npub__carte">
                <h2>Récapitulatif</h2>
                <table className="npub__recap">
                  <tbody>
                    {[
                      [1, 'Objectif', `${but.titre} · bouton ${ctaLabel}${camp ? ` · opération « ${camp.name} »` : ''}`],
                      [2, 'Boutiques', `${w.shops.map((s) => `${nom(s)} ${w.radius[s] ?? 8} km`).join(' · ')} · ${reseau ? 'une pub pour le réseau' : 'une pub par boutique'}`],
                      [
                        3,
                        'Public',
                        `${w.ageMin}–${w.ageMax >= 65 ? '65+' : w.ageMax} ans${w.interests.length ? ` · ${w.interests.join(', ')}` : ''}${Object.entries(w.publics || {})
                          .map(([k, v]) => ` · ${publics.find((p) => p.id === k)?.nom.toLowerCase() || k} ${v === 'inclure' ? 'inclus' : 'exclus'}`)
                          .join('')}`,
                      ],
                      [4, 'Créa', `${resume[4]}${w.headline ? ` « ${w.headline} »` : ''} · ${w.lienMode === 'webshop' ? 'vers le webshop de chaque boutique' : w.lienMode === 'produit' ? `vers « ${w.lienProduit?.name || 'un produit'} »` : lienVu}`],
                      [5, 'Budget', `${m$(total)}${w.budgetType === 'daily' ? ' / jour' : ' au total'} · ${jourCourt(w.start)} → ${jourCourt(w.end)} · ${m$(depense)}${camp ? ` · ${camp.name}` : ''}`],
                    ].map(([n, k, v]) => (
                      <tr key={k as string}>
                        <td className="npub__petit">{k}</td>
                        <td>{v}</td>
                        <td>
                          <button type="button" className="npub__lien" onClick={() => aller(n as number)}>
                            Modifier ›
                          </button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </section>
              <section className="npub__carte">
                <div className="npub__ligne">
                  <h2>À vérifier avant de publier</h2>
                  <span className="npub__sp" />
                  {controles ? (
                    <>
                      {controles.erreurs ? <span className="npub__badge is-r">{controles.erreurs} à corriger</span> : null}
                      {controles.conseils ? <span className="npub__badge is-w">{controles.conseils} conseil{controles.conseils > 1 ? 's' : ''}</span> : null}
                    </>
                  ) : null}
                  <button type="button" className="btn btn--sm btn--ghost" onClick={relireControles} disabled={controlesLecture}>
                    {controlesLecture ? 'Vérification…' : '↻ Revérifier'}
                  </button>
                </div>
                {!controles ? <p className="npub__petit">Vérification du lien, des textes et des visuels…</p> : null}
                <div className="npub__controles">
                  {(controles?.liste || []).map((c, i) => (
                    <div key={i} className={`npub__alerte ${c.niveau === 'erreur' ? 'is-r' : c.niveau === 'conseil' ? 'is-w' : 'is-g'}`}>
                      <span className="npub__ico">{c.niveau === 'erreur' ? '×' : c.niveau === 'conseil' ? '!' : '✓'}</span>
                      <span className="npub__alerte-t">{c.texte}</span>
                      {c.niveau !== 'ok' && c.etape > 0 && c.etape < 6 ? (
                        <button type="button" className="btn btn--sm" onClick={() => aller(c.etape)}>
                          {c.action && /[ée]tape/i.test(c.action) ? c.action : `${c.action || 'Corriger'} · étape ${c.etape}`} ›
                        </button>
                      ) : null}
                    </div>
                  ))}
                </div>
              </section>
            </>
          ) : null}

          {!creeId && err ? <Erreur>{err}</Erreur> : null}
        </div>

        {/* ---- Colonne de droite : estimation, aperçu ---- */}
        <aside className="npub__col npub__droite">
          {!creeId && etape === 3 ? <Portee estim={estim} audModule={audModule} noms={w.shops.map(nom)} /> : null}
          {!creeId && etape === 5 ? <Prevision estim={estim} jours={jours} depense={depense} m$={m$} but={but} audModule={audModule} /> : null}
          {!creeId && etape === 6 ? (
            <>
              <section className="npub__carte">
                <div className="npub__ligne">
                  <h2>Aperçu par placement</h2>
                  <span className="npub__sp" />
                  <select className="npub__select-mini" value={shopVu} onChange={(e) => setShopApercu(e.target.value)} aria-label="Boutique de l’aperçu">
                    {w.shops.map((s) => (
                      <option key={s} value={s}>
                        {nom(s)}
                      </option>
                    ))}
                  </select>
                </div>
                <Placements image={visuel} cta={ctaLabel} media={w.media} />
              </section>
              <section className="npub__carte">
                <h2>Envoi chez Meta</h2>
                <p className="npub__texte">
                  <b>Créer en pause</b> : les pubs sont prêtes chez Meta et se lancent plus tard, depuis le suivi. <b>Publier tout de suite</b> : elles partent en revue chez Meta (1 à 24 h).
                </p>
                <p className="npub__petit">
                  {nPubs} pub{nPubs > 1 ? 's seront créées' : ' sera créée'} : {reseau ? 'une pour le réseau, une zone par boutique' : nPubs > 1 ? 'une par boutique' : `pour ${nom(w.shops[0])}`}.
                </p>
              </section>
            </>
          ) : null}
          {(!creeId && etape !== 6) || creeId ? apercu : null}
        </aside>
      </div>

      <footer className="npub__pied">
        {creeId ? (
          <>
            <span className="npub__petit">Le brouillon est fermé.</span>
            <span className="npub__sp" />
            <button type="button" className="btn" onClick={P.onQuitter}>
              Retour aux publicités
            </button>
          </>
        ) : (
          <>
            <button type="button" className="btn" disabled={etape === 1} onClick={() => aller(etape - 1)}>
              ‹ Précédent
            </button>
            <span className="npub__sp" />
            {etape < 6 ? (
              <>
                <span className="npub__petit">Étape {etape} sur 6</span>
                <button type="button" className="btn btn--primary" onClick={suivant}>
                  Suivant ›
                </button>
              </>
            ) : (
              <>
                <span className="npub__petit">
                  {!controles || controlesLecture ? 'Vérification en cours…' : controles.erreurs ? `Corrigez ${controles.erreurs > 1 ? `les ${controles.erreurs} points rouges` : 'le point rouge'} pour publier` : 'Prêt à partir chez Meta'}
                </span>
                <button type="button" className="btn" disabled={!controles || controlesLecture || controles.erreurs > 0} onClick={() => envoyer(true)}>
                  Publier tout de suite
                </button>
                <button type="button" className="btn btn--primary" disabled={!controles || controlesLecture || controles.erreurs > 0} onClick={() => envoyer(false)}>
                  Créer en pause · {nPubs} pub{nPubs > 1 ? 's' : ''}
                </button>
              </>
            )}
          </>
        )}
      </footer>
    </div>
  )
}

const MOIS_COURT = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']

/** Les raccourcis de fin : les fêtes de la saison (après le début), puis une et deux semaines. */
function raccourcis(debut: string): [string, string][] {
  const an = Number(debut.slice(0, 4))
  const out: [string, string][] = []
  for (const [l, md] of [
    ['Jusqu’à Saint-Nicolas', '12-06'],
    ['Jusqu’à Noël', '12-25'],
    ['Jusqu’au Nouvel An', '12-31'],
    ['Jusqu’à Pâques', ''],
    ['Jusqu’à la Saint-Valentin', '02-14'],
  ] as [string, string][]) {
    if (!md) continue
    let fin = `${an}-${md}`
    if (fin < debut) fin = `${an + 1}-${md}`
    if (daysBetween(debut, fin) <= 70) out.push([l, fin])
  }
  out.push(['1 semaine', addDays(debut, 6)], ['2 semaines', addDays(debut, 13)])
  return out
}

// -------------------------------------------------------------------------------------------------
// « Par quoi commencez-vous ? » — l'entrée de l'assistant (01/01/2027)
// -------------------------------------------------------------------------------------------------

/**
 * Les trois chemins vers une campagne, demandés par Sam le 01/01/2027, et le « pour qui » qui les précède.
 * Maquette `docs/maquettes/assistant-campagnes-pub/3-apres-trois-options.png`, validée.
 *
 * Rien n'est décoratif : le nombre de campagnes reprenables est compté sur la liste réelle, celui des campagnes
 * copiables aussi, et l'avertissement du bas n'apparaît que si Meta a vraiment signalé quelque chose sur le compte
 * (la note que `metacampagnes.php` pose à la récupération). Aucun des trois chemins n'est un écran de plus : 1 ouvre
 * le bloc de reprise déjà là, 2 appelle la duplication native de Meta, 3 ouvre le spécialiste marketing.
 */
const POUR_QUI: ['magasin' | 'magasins' | 'marque', string, 'boutique' | 'reseau'][] = [
  ['magasin', 'Un magasin', 'boutique'],
  ['magasins', 'Plusieurs magasins', 'boutique'],
  ['marque', 'La marque (compte réseau)', 'reseau'],
]

function ParOuCommencer({
  ads,
  w,
  W,
  onAgent,
  onCopiee,
  onReprendre,
}: {
  ads: Pub[]
  w: Assistant
  W: (p: Partial<Assistant>) => void
  onAgent?: (pour: 'magasin' | 'magasins' | 'marque') => void
  onCopiee?: (message: string) => void
  onReprendre: () => void
}) {
  const [pour, setPour] = useState<'magasin' | 'magasins' | 'marque'>(w.account === 'reseau' ? 'marque' : w.shops.length > 1 ? 'magasins' : 'magasin')
  const [chemin, setChemin] = useState<'' | 'copier'>('')
  const [aCopier, setACopier] = useState('')
  const [occupe, setOccupe] = useState(false)
  const [erreur, setErreur] = useState('')

  const reprenables = ads.filter((a) => (a.origin !== 'meta' && a.spec && Array.isArray(a.spec.shops)) || (a.origin === 'meta' && !a.gone))
  const copiables = ads.filter((a) => a.origin === 'meta' && !a.gone)
  // Ce que Meta dit du compte, tel que la récupération l'a noté — pas une phrase écrite d'avance.
  const alerte = copiables.map((a) => a.note).find((n) => !!n) || ''

  const copier = async () => {
    const a = copiables.find((x) => x.id === aCopier)
    if (!a) return
    setOccupe(true)
    setErreur('')
    try {
      const r = await copierCampagne(a.id, `${a.name} · copie`)
      onCopiee?.(
        `« ${a.name} » copiée chez Meta, en pause (campagne ${r.metaId}). Elle apparaîtra à la prochaine récupération ; rien ne diffuse tant que vous ne la réveillez pas.`,
      )
    } catch (e) {
      setErreur(e instanceof Error ? e.message : 'Meta n’a pas répondu.')
    } finally {
      setOccupe(false)
    }
  }

  return (
    <section className="npub__carte">
      <h2>Par quoi commencez-vous ?</h2>
      <p className="npub__petit">Trois chemins, le même assistant ensuite — tout reste modifiable jusqu’à l’envoi.</p>

      <div className="npub__pq">
        <span className="npub__pq-t">Pour qui</span>
        <div className="npub__pq-ch">
          {POUR_QUI.map(([cle, libelle, compte]) => (
            <button
              key={cle}
              type="button"
              className={`npub__pq-b${pour === cle ? ' is-on' : ''}`}
              aria-pressed={pour === cle}
              onClick={() => {
                setPour(cle)
                W(cle === 'magasin' && w.shops.length > 1 ? { account: compte, shops: w.shops.slice(0, 1) } : { account: compte })
              }}
            >
              {libelle}
            </button>
          ))}
        </div>
        <p className="npub__petit">
          La marque parle au nom du réseau, sur son compte publicitaire ; un magasin parle depuis sa Page, avec sa zone
          et sa langue.
        </p>
      </div>

      <div className="npub__chemins">
        <button type="button" className="npub__chemin" onClick={onReprendre} disabled={reprenables.length === 0}>
          <span className="npub__chemin-n">1</span>
          <b>Reprendre une campagne</b>
          <span>Une des vôtres, ou une de l’agence. L’assistant se remplit ; vous changez ce que vous voulez.</span>
          <span className="npub__petit">
            {reprenables.length === 0 ? 'aucune campagne à reprendre' : `${reprenables.length} campagne${reprenables.length > 1 ? 's' : ''} disponible${reprenables.length > 1 ? 's' : ''}`}
          </span>
        </button>

        <button
          type="button"
          className={`npub__chemin${chemin === 'copier' ? ' is-on' : ''}`}
          onClick={() => setChemin(chemin === 'copier' ? '' : 'copier')}
          disabled={copiables.length === 0}
        >
          <span className="npub__chemin-n">2</span>
          <b>Copier telle quelle chez Meta</b>
          <span>La campagne entière recopiée, en pause. Fidèle au détail près, mais hors des contrôles du module.</span>
          <span className="npub__petit">{copiables.length === 0 ? 'aucune campagne récupérée de Meta' : 'copie fidèle · un clic'}</span>
        </button>

        <button type="button" className="npub__chemin" onClick={() => onAgent?.(pour)} disabled={!onAgent}>
          <span className="npub__chemin-n">3</span>
          <b>Partir d’une idée, avec le spécialiste marketing</b>
          <span>Il pose quelques questions, puis propose tout : objectif, public, budget par magasin, textes FR et NL.</span>
          <span className="npub__petit npub__bordeaux">conseillé si vous partez de zéro</span>
        </button>
      </div>

      {chemin === 'copier' ? (
        <div className="npub__copie">
          <select value={aCopier} disabled={occupe} onChange={(e) => setACopier(e.target.value)}>
            <option value="">Quelle campagne ?</option>
            {copiables.map((a) => (
              <option key={a.id} value={a.id}>
                {a.name} · {dShort(a.start)}
              </option>
            ))}
          </select>
          <button type="button" className="btn" disabled={!aCopier || occupe} onClick={() => void copier()}>
            {occupe ? 'Copie chez Meta…' : 'Copier, en pause'}
          </button>
          <span className="npub__petit">
            Meta recopie la campagne, ses ensembles et ses pubs, tous en pause. Elle n’aura pas de `spec` ici : pour la
            modifier dans l’assistant, passez par « Reprendre ».
          </span>
          {erreur ? <div className="npub__rouge">{erreur}</div> : null}
        </div>
      ) : null}

      {alerte ? <p className="npub__rouge">{alerte}</p> : null}
    </section>
  )
}

// -------------------------------------------------------------------------------------------------
// « Repartir d'une pub existante »
// -------------------------------------------------------------------------------------------------
function RepartirDe({ ads, TODAY, w, setW, ouvert = false }: { ads: Pub[]; TODAY: string; w: Assistant; setW: (w: Assistant) => void; ouvert?: boolean }) {
  // Les pubs du module : leur `spec` est là, la reprise est immédiate.
  const miennes = ads.filter((a) => a.origin !== 'meta' && a.spec && Array.isArray(a.spec.shops)).sort((a, b) => b.start.localeCompare(a.start))
  // Celles faites hors du module (agence, Gestionnaire de publicités) : pas de `spec`, le serveur le fabrique en
  // relisant la campagne chez Meta (01/01/2027, demande de Sam — avant, elles étaient simplement exclues d'ici).
  const dehors = ads.filter((a) => a.origin === 'meta' && !a.gone).sort((a, b) => b.start.localeCompare(a.start))
  const [occupe, setOccupe] = useState('')
  const [erreur, setErreur] = useState('')
  const [bilan, setBilan] = useState<{ lu: string[]; manque: string[] } | null>(null)

  const prendreMienne = (a: Pub) => {
    const s = a.spec
    if (!s) return
    const duree = Math.max(0, daysBetween(s.start, s.end))
    const start = addDays(TODAY, 1)
    setBilan(null)
    setW({ ...w, ...s, boost: null, start, end: addDays(start, duree), adName: `${s.adName || a.name} · reprise`, name: `${s.adName || a.name} · reprise`, repartiDe: a.name })
  }

  const prendreDeMeta = async (a: Pub) => {
    setOccupe(a.id)
    setErreur('')
    setBilan(null)
    try {
      const r = await reprendreCampagne<Assistant>(a.id)
      setW({ ...w, ...r.spec, boost: null, repartiDe: a.name })
      setBilan({ lu: r.lu ?? [], manque: r.manque ?? [] })
    } catch (e) {
      setErreur(e instanceof Error ? e.message : 'Meta n’a pas répondu.')
    } finally {
      setOccupe('')
    }
  }

  return (
    <section className={`npub__carte${ouvert ? ' npub__vise' : ''}`}>
      <div className="npub__ligne">
        <div>
          <div>Repartir d’une pub existante</div>
          <div className="npub__petit">
            Reprend boutiques, public, créa et budget ; tout reste modifiable. Les campagnes faites hors du module sont
            relues chez Meta.
          </div>
        </div>
        <span className="npub__sp" />
        <select
          value=""
          disabled={!!occupe || (!miennes.length && !dehors.length)}
          onChange={(e) => {
            const id = e.target.value
            const a = miennes.find((x) => x.id === id)
            if (a) return prendreMienne(a)
            const m = dehors.find((x) => x.id === id)
            if (m) void prendreDeMeta(m)
          }}
        >
          <option value="">
            {occupe
              ? 'Lecture chez Meta…'
              : miennes.length || dehors.length
                ? w.repartiDe
                  ? `Repris de « ${w.repartiDe} »`
                  : 'Choisir une pub…'
                : 'Aucune pub'}
          </option>
          {miennes.length > 0 && (
            <optgroup label="Créées ici">
              {miennes.map((a) => (
                <option key={a.id} value={a.id}>
                  {a.name} · {dShort(a.start)}
                </option>
              ))}
            </optgroup>
          )}
          {dehors.length > 0 && (
            <optgroup label="Faites hors du module (récupérées de Meta)">
              {dehors.map((a) => (
                <option key={a.id} value={a.id}>
                  {a.name} · {dShort(a.start)}
                </option>
              ))}
            </optgroup>
          )}
        </select>
      </div>
      {erreur !== '' && <p className="npub__petit npub__rouge">{erreur}</p>}
      {bilan && (
        <>
          {bilan.lu.length > 0 && <p className="npub__petit">Repris de Meta : {bilan.lu.join(', ')}.</p>}
          {bilan.manque.length > 0 && (
            <p className="npub__petit npub__rouge">
              À refaire, parce que Meta ne le rend pas : {bilan.manque.join(' · ')}.
            </p>
          )}
        </>
      )}
    </section>
  )
}

function AjoutInteret({ onAjout }: { onAjout: (n: string) => void }) {
  const [v, setV] = useState('')
  const [ouvert, setOuvert] = useState(false)
  if (!ouvert)
    return (
      <button type="button" className="npub__puce is-ajout" onClick={() => setOuvert(true)} title="Meta cherche le centre d’intérêt de ce nom à l’envoi (Targeting Search)">
        ＋ Chercher chez Meta…
      </button>
    )
  return (
    <form
      className="npub__ajout"
      onSubmit={(e) => {
        e.preventDefault()
        if (v.trim()) onAjout(v.trim())
        setV('')
        setOuvert(false)
      }}
    >
      <input autoFocus type="text" value={v} placeholder="ex. Chocolat" onChange={(e) => setV(e.target.value)} />
      <button type="submit" className="btn btn--sm">
        Ajouter
      </button>
    </form>
  )
}

// -------------------------------------------------------------------------------------------------
// La carte des zones (dessinée, sans fond de carte : positions des boutiques et rayons à l'échelle)
// -------------------------------------------------------------------------------------------------
function CarteZones({ shops, tous, radius, GEO, nom }: { shops: string[]; tous: string[]; radius: Record<string, number>; GEO: (s: string) => [number, number]; nom: (s: string) => string }) {
  const [zoom, setZoom] = useState(1)
  const vus = shops.length ? shops : tous
  if (!vus.length) return null
  const lat0 = vus.reduce((s, id) => s + GEO(id)[0], 0) / vus.length
  const lng0 = vus.reduce((s, id) => s + GEO(id)[1], 0) / vus.length
  const kx = 111.32 * Math.cos((lat0 * Math.PI) / 180)
  const xy = (id: string) => [(GEO(id)[1] - lng0) * kx, (lat0 - GEO(id)[0]) * 110.57] as [number, number]
  let minX = Infinity
  let maxX = -Infinity
  let minY = Infinity
  let maxY = -Infinity
  for (const id of vus) {
    const [x, y] = xy(id)
    const r = shops.includes(id) ? radius[id] ?? 8 : 2
    minX = Math.min(minX, x - r)
    maxX = Math.max(maxX, x + r)
    minY = Math.min(minY, y - r)
    maxY = Math.max(maxY, y + r)
  }
  const W = 720
  const H = 250
  const cx = (minX + maxX) / 2
  const cy = (minY + maxY) / 2
  const ech = (Math.min(W / Math.max(1, maxX - minX), H / Math.max(1, maxY - minY)) * 0.86 * zoom) || 1
  const px = (id: string) => {
    const [x, y] = xy(id)
    return [W / 2 + (x - cx) * ech, H / 2 + (y - cy) * ech]
  }
  // Les chevauchements, comme le serveur.
  let surface = 0
  for (let i = 0; i < shops.length; i++)
    for (let j = i + 1; j < shops.length; j++) surface += chevauchement(radius[shops[i]] ?? 8, radius[shops[j]] ?? 8, km(GEO(shops[i]), GEO(shops[j])))
  const barre = 5 * ech
  return (
    <section className="npub__carte npub__carte-zones">
      {surface >= 0.5 ? <span className="npub__badge is-w npub__zones-alerte">Zones qui se chevauchent · {Math.round(surface)} km²</span> : null}
      <svg viewBox={`0 0 ${W} ${H}`} width="100%" height={H} role="img" aria-label="Zones de diffusion autour des boutiques">
        <rect x="0" y="0" width={W} height={H} fill="#F3EEE6" />
        {tous
          .filter((id) => !shops.includes(id))
          .map((id) => {
            const [x, y] = px(id)
            return x > -20 && x < W + 20 && y > -20 && y < H + 20 ? (
              <g key={id}>
                <circle cx={x} cy={y} r={4} fill="#B8B2A8" />
                <text x={x + 7} y={y + 4} fontSize="11" fill="#6e675e">
                  {nom(id)}
                </text>
              </g>
            ) : null
          })}
        {shops.map((id) => {
          const [x, y] = px(id)
          return <circle key={`z${id}`} cx={x} cy={y} r={(radius[id] ?? 8) * ech} fill="rgba(141,29,44,.10)" stroke="#8D1D2C" strokeWidth="1.5" />
        })}
        {shops.map((id) => {
          const [x, y] = px(id)
          const label = nom(id)
          return (
            <g key={`p${id}`}>
              <circle cx={x} cy={y} r={5.5} fill="#8D1D2C" />
              <rect x={x - label.length * 3.6 - 10} y={y + 12} width={label.length * 7.2 + 20} height={20} rx={4} fill="#fff" stroke="#e6e0d8" />
              <text x={x} y={y + 26} fontSize="12" textAnchor="middle" fill="#1c1a17">
                {label}
              </text>
            </g>
          )
        })}
        <g transform={`translate(16 ${H - 18})`}>
          <line x1="0" y1="0" x2={barre} y2="0" stroke="#5c5852" strokeWidth="2" />
          <text x={barre + 6} y="4" fontSize="11" fill="#5c5852">
            5 km
          </text>
        </g>
      </svg>
      <span className="npub__zoom">
        <button type="button" className="btn btn--sm" aria-label="Dézoomer" onClick={() => setZoom((z) => Math.max(0.4, z / 1.4))}>
          −
        </button>
        <button type="button" className="btn btn--sm" aria-label="Zoomer" onClick={() => setZoom((z) => Math.min(4, z * 1.4))}>
          ＋
        </button>
      </span>
    </section>
  )
}

// -------------------------------------------------------------------------------------------------
// 4 · Créa : d'où vient la pub, le visuel, les textes, le bouton et son lien
// -------------------------------------------------------------------------------------------------
interface CreaProps {
  w: Assistant
  W: (p: Partial<Assistant>) => void
  etat: EtatSocial
  serveur: Serveur
  posts: PostPub[]
  shopsNl: string[]
  nom: (s: string) => string
  liens: LienPub[]
  lienLeads: string
  onGererFormulaires?: () => void
  but: DefBut
}
type Tuile = { id: string; src: string; nom: string; w?: number; h?: number; kind: 'image' | 'video'; poster?: string; info?: string }

function Crea({ w, W, etat, serveur, posts, shopsNl, nom, liens, lienLeads, onGererFormulaires, but }: CreaProps) {
  const [source, setSource] = useState<'operation' | ''>(w.crea === 'new' && w.post && posts.find((p) => p.id === w.post)?.campaign ? 'operation' : '')
  const [biblio, setBiblio] = useState<'media' | 'webshop' | 'posts'>('media')
  const [cherche, setCherche] = useState('')
  const [medias, setMedias] = useState<(MediaCommun & { width?: number; height?: number })[] | null>(null)
  const [catalogue, setCatalogue] = useState<NavProduit[] | null>(null)
  const [erreur, setErreur] = useState('')
  const [dims, setDims] = useState<Record<string, [number, number]>>({})
  const [langue, setLangue] = useState<'fr' | 'nl'>('fr')
  const [trad, setTrad] = useState<'' | 'encours' | string>('')
  const [envoi, setEnvoi] = useState(false)
  const [utmEdit, setUtmEdit] = useState(!w.utmAuto)
  const [autreProduit, setAutreProduit] = useState(false)
  const fichier = useRef<HTMLInputElement>(null)
  const dark = w.crea === 'new'
  const kind = w.media?.kind || 'image'
  const iaPret = !!(serveur.ia as { configure?: boolean } | undefined)?.configure

  useEffect(() => {
    if (!dark || medias !== null) return
    lireMediatheque(1)
      .then((r) => setMedias((r?.data as (MediaCommun & { width?: number; height?: number })[]) || []))
      .catch((e: unknown) => {
        setMedias([])
        setErreur(`Médiathèque illisible : ${e instanceof Error ? e.message : String(e)}`)
      })
  }, [dark, medias])
  useEffect(() => {
    if (catalogue !== null) return
    if (!(dark && biblio === 'webshop') && w.lienMode !== 'produit' && !(w.but === 'site' || !w.but)) return
    lireCatalogue('')
      .then((r) => setCatalogue(r?.produits || []))
      .catch(() => setCatalogue([]))
  }, [dark, biblio, catalogue, w.lienMode, w.but])

  const camp = w.campaign
  const postsVisibles = posts
    .filter((p) => (source === 'operation' ? p.campaign === camp : dark ? p.status !== 'Échec' : ['Publié', 'Programmé'].includes(p.status) || p.dark))
    .sort((x, y) => y.date.localeCompare(x.date))
  const q = cherche.trim().toLowerCase()
  const tuiles: Tuile[] = useMemo(() => {
    if (!dark || source === 'operation' || biblio === 'posts') {
      return postsVisibles.map((p) => ({ id: `p:${p.id}`, src: imageSocial(p.img || 'img/illus/decorative/bubble.png'), nom: p.title, kind: 'image' as const, info: p.dark ? 'dark post' : `${dShort(p.date)} · ${p.status}` }))
    }
    if (biblio === 'webshop')
      return (catalogue || [])
        .filter((p) => p.image)
        .map((p) => ({ id: `w:${p.id}`, src: String(p.image), nom: p.name, kind: 'image' as const }))
    return (medias || [])
      .filter((m) => (kind === 'video' ? m.kind === 'video' : m.kind !== 'video'))
      .map((m) => ({
        id: `m:${m.id}`,
        src: String(m.kind === 'video' ? m.url : m.webUrl || m.url),
        poster: m.thumbnailUrl || undefined,
        nom: m.name,
        w: m.width || undefined,
        h: m.height || undefined,
        kind: (m.kind === 'video' ? 'video' : 'image') as 'video' | 'image',
        info: [m.season?.label, m.category?.label].filter(Boolean).join(' · '),
      }))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [dark, source, biblio, medias, catalogue, kind, posts, camp])
  const filtrees = tuiles.filter((t) => !q || `${t.nom} ${t.info || ''}`.toLowerCase().includes(q)).slice(0, 48)
  const dimsDe = (t: Tuile): [number, number] | null => (t.w && t.h ? [t.w, t.h] : dims[t.src] || null)
  const choisis = new Set((w.media?.items || []).map((i) => i.src))

  const choisir = (t: Tuile) => {
    if (t.id.startsWith('p:')) {
      const p = posts.find((x) => `p:${x.id}` === t.id)
      if (!p) return
      W({
        post: p.id,
        media: { kind: 'image', items: [] },
        message: w.message || p.text || '',
        messageNl: w.messageNl || p.textNl || '',
        headline: w.headline || p.title,
      })
      return
    }
    const d = dimsDe(t)
    const item: MediaPub = { src: t.src, kind: t.kind, name: t.nom, ...(d ? { w: d[0], h: d[1] } : {}), ...(t.poster ? { poster: t.poster } : {}) }
    const items = w.media?.items || []
    if (kind === 'carousel') {
      const deja = items.some((i) => i.src === t.src)
      W({ post: null, media: { kind, items: deja ? items.filter((i) => i.src !== t.src) : items.concat(item).slice(0, 10) } })
    } else W({ post: null, media: { kind, items: [item] } })
  }

  const importer = async (f: File) => {
    setEnvoi(true)
    setErreur('')
    try {
      const r = await deposerFichier(f, { name: f.name.replace(/\.[^.]+$/, ''), cutout: false, category: null, subcategory: null, season: null })
      const m = r?.data as (MediaCommun & { width?: number; height?: number }) | undefined
      if (m) {
        setMedias((x) => [m, ...(x || [])])
        choisir({ id: `m:${m.id}`, src: String(m.webUrl || m.url), nom: m.name, w: m.width, h: m.height, kind: m.kind === 'video' ? 'video' : 'image', poster: m.thumbnailUrl || undefined })
      }
    } catch (e) {
      setErreur(`Import impossible : ${e instanceof Error ? e.message : String(e)}`)
    } finally {
      setEnvoi(false)
    }
  }

  const traduire = async () => {
    setTrad('encours')
    try {
      const r = await traduirePubNl({ message: w.message, headline: w.headline, description: w.description })
      W({ messageNl: r.nl.message || w.messageNl, headlineNl: r.nl.headline || w.headlineNl, descriptionNl: r.nl.description || w.descriptionNl || '' })
      setLangue('nl')
      setTrad(r.remarques.length ? r.remarques.join(' ') : 'Proposition de l’IA : relisez-la avant d’envoyer.')
    } catch (e) {
      setTrad(`Traduction impossible : ${e instanceof Error ? e.message : String(e)}`)
    }
  }

  const sansLien = w.cta === 'GET_DIRECTIONS' || w.cta === 'MESSAGE_PAGE' || w.cta === 'WHATSAPP_MESSAGE' || w.cta === 'CALL_NOW' || w.objective === 'OUTCOME_LEADS'
  const cpt = (v: string, max: number, dur: boolean) => {
    const n = [...(v || '')].length
    return <span className={`npub__cnt${n > max ? (dur ? ' is-r' : ' is-w') : ''}`}>{`${n} / ${max}`}</span>
  }
  const nl = langue === 'nl'
  const champ = (k: 'message' | 'headline' | 'description') => (nl ? (`${k}Nl` as 'messageNl' | 'headlineNl' | 'descriptionNl') : k)
  const valeur = (k: 'message' | 'headline' | 'description') => String(w[champ(k)] ?? '')
  const produitsLien = (catalogue || []).slice(0, 400)
  const proposes = produitsLien.filter((p) => w.headline && p.name && w.headline.toLowerCase().includes(p.name.toLowerCase().split(' ')[0])).slice(0, 2)
  const utm = liens[0]?.urlTags || ''

  return (
    <>
      <section className="npub__carte">
        <h2>D’où vient la pub ?</h2>
        {w.boost ? (
          <div className="npub__boost">
            <img src={imageSocial(w.boost.img || 'img/illus/decorative/bubble.png')} alt="" />
            <div>
              <div>{w.boost.titre || 'Publication'}</div>
              <div className="npub__petit">
                Post {w.boost.canal} à booster · {w.boost.shop ? nom(w.boost.shop) : 'Marque'}
                {w.boost.date ? ` · publié le ${dShort(w.boost.date)}` : ''} — sponsorisé tel quel : ses réactions et commentaires se cumulent.
              </div>
            </div>
            <button type="button" className="btn btn--sm" onClick={() => W({ boost: null })}>
              Choisir autre chose
            </button>
          </div>
        ) : (
          <div className="npub__g3">
            {(
              [
                ['existing', '', 'Sponsoriser un post publié', 'Un post déjà sur la Page : ses likes et commentaires restent.'],
                ['new', '', 'Dark post · pub uniquement', 'Créée pour la pub, jamais visible sur la Page. Bouton et lien libres.'],
                ['new', 'operation', 'Partir d’une campagne', w.campaign ? `Visuels et textes des posts de l’opération « ${parId(etat.campaigns, w.campaign)?.name ?? ''} ».` : 'Choisissez d’abord une opération (étape 1).'],
              ] as ['existing' | 'new', '' | 'operation', string, string][]
            ).map(([c, s, t, d]) => {
              const on = w.crea === c && source === s
              return (
                <button
                  key={t}
                  type="button"
                  className={`npub__choix npub__choix--ligne${on ? ' is-on' : ''}`}
                  disabled={s === 'operation' && !w.campaign}
                  onClick={() => {
                    setSource(s)
                    W({ crea: c, post: c === w.crea && s === source ? w.post : null, variants: [] })
                  }}
                >
                  <span className={`npub__radio${on ? ' is-on' : ''}`} />
                  <span>
                    <span className="npub__choix-t">{t}</span>
                    <span className="npub__choix-d">{d}</span>
                  </span>
                </button>
              )
            })}
          </div>
        )}
      </section>

      {!w.boost ? (
        <section className="npub__carte">
          <div className="npub__ligne">
            {dark && source !== 'operation'
              ? (
                  <div className="npub__seg">
                    {(
                      [
                        ['image', 'Image'],
                        ['carousel', 'Carrousel'],
                        ['video', 'Vidéo'],
                      ] as [NonNullable<Assistant['media']>['kind'], string][]
                    ).map(([k, l]) => (
                      <button key={k} type="button" className={kind === k ? 'is-on' : ''} onClick={() => W({ media: { kind: k, items: [] }, post: null })}>
                        {l}
                      </button>
                    ))}
                  </div>
                )
              : <span>{dark ? 'Posts de l’opération' : 'Publications de la Page'}</span>}
            <span className="npub__sp" />
            {dark && source !== 'operation' ? (
              <div className="npub__seg">
                {(
                  [
                    ['media', 'Médiathèque'],
                    ['webshop', 'Photos du webshop'],
                    ['posts', 'Posts'],
                  ] as ['media' | 'webshop' | 'posts', string][]
                ).map(([k, l]) => (
                  <button key={k} type="button" className={biblio === k ? 'is-on' : ''} disabled={kind === 'video' && k === 'webshop'} onClick={() => setBiblio(k)}>
                    {l}
                  </button>
                ))}
              </div>
            ) : null}
          </div>
          <input className="npub__cherche" type="search" value={cherche} placeholder="Rechercher : cougnou, bûche, Noël…" onChange={(e) => setCherche(e.target.value)} />
          {erreur ? <Erreur>{erreur}</Erreur> : null}
          {(biblio === 'media' && medias === null && dark) || (biblio === 'webshop' && catalogue === null && dark) ? <p className="npub__petit">Lecture…</p> : null}
          <div className="npub__tuiles">
            {filtrees.map((t) => {
              const d = dimsDe(t)
              const on = t.id.startsWith('p:') ? `p:${w.post}` === t.id : choisis.has(t.src)
              const petit = d && Math.min(d[0], d[1]) < 1080
              const rang = kind === 'carousel' ? (w.media?.items || []).findIndex((i) => i.src === t.src) : -1
              return (
                <button key={t.id} type="button" className={`npub__tuile${on ? ' is-on' : ''}`} onClick={() => choisir(t)} title={t.info || t.nom}>
                  <span className="npub__tuile-img">
                    {t.kind === 'video' && !t.poster ? (
                      <video src={t.src} muted preload="metadata" />
                    ) : (
                      <img
                        src={t.poster || t.src}
                        alt=""
                        loading="lazy"
                        onLoad={(e) => {
                          const i = e.currentTarget
                          if (!t.w && i.naturalWidth && !dims[t.src]) setDims((x) => ({ ...x, [t.src]: [i.naturalWidth, i.naturalHeight] }))
                        }}
                      />
                    )}
                    {rang >= 0 ? <span className="npub__rang">{rang + 1}</span> : null}
                  </span>
                  <span className="npub__tuile-nom">{t.nom}</span>
                  {t.id.startsWith('p:') ? (
                    <span className="npub__badge">{t.info}</span>
                  ) : d ? (
                    <span className={`npub__badge${on ? ' is-g' : petit ? ' is-w' : ''}`}>
                      {d[0]} × {d[1]}
                      {petit ? ' petit' : on ? ' ✓' : ''}
                    </span>
                  ) : (
                    <span className="npub__badge">{t.kind === 'video' ? 'vidéo' : '…'}</span>
                  )}
                </button>
              )
            })}
            {!filtrees.length && (medias !== null || !dark) ? <p className="npub__petit">Rien à montrer ici{q ? ' pour cette recherche' : ''}.</p> : null}
          </div>
          {dark && source !== 'operation' ? (
            <div className="npub__ligne">
              <span className="npub__petit">
                {kind === 'carousel' ? `${(w.media?.items || []).length} / 10 cartes, dans l’ordre des clics · ` : ''}Recadrages par placement : fil 1,91:1 · Instagram 1:1 · Story 9:16.
              </span>
              <span className="npub__sp" />
              <input ref={fichier} type="file" accept="image/*,video/*" hidden onChange={(e) => e.target.files?.[0] && void importer(e.target.files[0])} />
              <button type="button" className="btn btn--sm" disabled={envoi} onClick={() => fichier.current?.click()}>
                {envoi ? 'Import…' : '⇪ Importer'}
              </button>
            </div>
          ) : null}
        </section>
      ) : null}

      {dark && !w.boost ? (
        <section className="npub__carte">
          <div className="npub__ligne">
            <h2>Textes</h2>
            <span className="npub__sp" />
            <div className="npub__seg">
              <button type="button" className={!nl ? 'is-on' : ''} onClick={() => setLangue('fr')}>
                FR
              </button>
              <button type="button" className={nl ? 'is-on' : ''} onClick={() => setLangue('nl')}>
                NL {shopsNl.length && !w.messageNl ? <span className="npub__badge is-w">à écrire</span> : null}
              </button>
            </div>
            {iaPret ? (
              <button type="button" className="btn btn--sm" disabled={trad === 'encours' || !w.message.trim()} onClick={() => void traduire()} title="Une proposition de l’IA (Rédaction IA), à relire">
                {trad === 'encours' ? 'Traduction…' : '✨ Traduire en NL'}
              </button>
            ) : null}
          </div>
          {trad && trad !== 'encours' ? <p className="npub__petit">{trad}</p> : null}
          {nl && !shopsNl.length ? <p className="npub__petit">Aucune boutique cochée n’est néerlandophone : la version NL ne partira pas (sauf langue « néerlandais » dans les réglages avancés).</p> : null}
          <label className="npub__champ">
            <span title="{boutique} devient le nom de chaque boutique">Texte principal{nl ? ' (NL)' : ''}</span>
            <span className="npub__inp npub__inp--area">
              <textarea rows={3} value={valeur('message')} onChange={(e) => W({ [champ('message')]: e.target.value } as Partial<Assistant>)} />
              {cpt(valeur('message'), LIMITES.message, false)}
            </span>
          </label>
          <div className="npub__g2">
            <label className="npub__champ">
              <span>Titre{nl ? ' (NL)' : ''}</span>
              <span className="npub__inp">
                <input type="text" value={valeur('headline')} onChange={(e) => W({ [champ('headline')]: e.target.value } as Partial<Assistant>)} />
                {cpt(valeur('headline'), LIMITES.headline, true)}
              </span>
            </label>
            <label className="npub__champ">
              <span>Description{nl ? ' (NL)' : ''}</span>
              <span className="npub__inp">
                <input type="text" value={valeur('description')} onChange={(e) => W({ [champ('description')]: e.target.value } as Partial<Assistant>)} />
                {cpt(valeur('description'), LIMITES.description, true)}
              </span>
            </label>
          </div>
        </section>
      ) : null}

      <section className="npub__carte npub__bouton">
        <label className="npub__champ">
          <span>Bouton</span>
          <select value={w.cta} onChange={(e) => W({ cta: e.target.value })}>
            {BOUTONS.map((id) => (
              <option key={id} value={id}>
                {LIBELLES_BOUTONS[id]}
                {id === but.cta ? ' · conseillé' : ''}
              </option>
            ))}
          </select>
          {w.objective === 'OUTCOME_LEADS' ? (
            <>
              <span>Formulaire de leads</span>
              <select value={w.leadForm} onChange={(e) => W({ leadForm: e.target.value })}>
                <option value="">Choisir un formulaire actif…</option>
                {(etat.leadforms as { id: string; status?: string; name?: string; version?: number }[])
                  .filter((f) => f.status === 'Actif')
                  .map((l) => (
                    <option key={l.id} value={l.id}>
                      {l.name} · v{l.version}
                    </option>
                  ))}
              </select>
              {onGererFormulaires ? (
                <button type="button" className="npub__lien" onClick={onGererFormulaires}>
                  Gérer les formulaires →
                </button>
              ) : (
                <a className="npub__lien" href={lienLeads}>
                  Gérer les formulaires →
                </a>
              )}
            </>
          ) : null}
        </label>
        <div className="npub__champ">
          <span>Où mène le bouton</span>
          {sansLien ? (
            <p className="npub__petit">
              {w.cta === 'GET_DIRECTIONS'
                ? '« Itinéraire » ouvre le plan vers chaque boutique (sa position).'
                : w.objective === 'OUTCOME_LEADS'
                  ? 'Le bouton ouvre le formulaire de leads, dans Facebook.'
                  : 'Le bouton ouvre la conversation avec la Page de la boutique.'}
            </p>
          ) : (
            <div className="npub__dest">
              <label className={`npub__dest-l${w.lienMode === 'webshop' ? ' is-on' : ''}`}>
                <input type="radio" checked={w.lienMode === 'webshop'} onChange={() => W({ lienMode: 'webshop' })} />
                <span>Le webshop de chaque boutique</span>
                <span className="npub__petit npub__dest-x">{liens.map((l) => l.lien.replace(/^https?:\/\//, '')).join(' · ') || 'webshop.atelierby.be/?shop=…'}</span>
              </label>
              <label className={`npub__dest-l${w.lienMode === 'produit' ? ' is-on' : ''}`}>
                <input type="radio" checked={w.lienMode === 'produit'} onChange={() => W({ lienMode: 'produit' })} />
                <span>Un produit du webshop</span>
                <span className="npub__dest-x npub__puces">
                  {(w.lienProduit ? [{ id: w.lienProduit.id, name: w.lienProduit.name } as NavProduit] : []).concat(proposes.filter((p) => p.id !== w.lienProduit?.id)).map((p) => (
                    <button key={p.id} type="button" className={`npub__puce${w.lienProduit?.id === p.id ? ' is-on' : ''}`} onClick={() => W({ lienMode: 'produit', lienProduit: { id: p.id, name: p.name, categoryId: p.cat } })}>
                      {p.name}
                    </button>
                  ))}
                  {autreProduit ? (
                    <select
                      autoFocus
                      value=""
                      onChange={(e) => {
                        const p = produitsLien.find((x) => String(x.id) === e.target.value)
                        if (p) W({ lienMode: 'produit', lienProduit: { id: p.id, name: p.name, categoryId: p.cat } })
                        setAutreProduit(false)
                      }}
                    >
                      <option value="">{catalogue === null ? 'Lecture du webshop…' : 'Choisir un produit…'}</option>
                      {produitsLien.map((p) => (
                        <option key={p.id} value={p.id}>
                          {p.name}
                        </option>
                      ))}
                    </select>
                  ) : (
                    <button type="button" className="npub__puce is-ajout" onClick={() => setAutreProduit(true)}>
                      Autre…
                    </button>
                  )}
                </span>
              </label>
              <label className={`npub__dest-l${w.lienMode === 'page' ? ' is-on' : ''}`}>
                <input type="radio" checked={w.lienMode === 'page'} onChange={() => W({ lienMode: 'page', link: PAGES_SITE[0][0] })} />
                <span>Une page du site</span>
                <span className="npub__dest-x">
                  <select value={w.lienMode === 'page' ? w.link : ''} onChange={(e) => W({ lienMode: 'page', link: e.target.value })}>
                    <option value="" disabled>
                      Choisir…
                    </option>
                    {PAGES_SITE.map(([u, l]) => (
                      <option key={u} value={u}>
                        {l}
                      </option>
                    ))}
                  </select>
                </span>
              </label>
              <label className={`npub__dest-l${w.lienMode === 'libre' || !w.lienMode ? ' is-on' : ''}`}>
                <input type="radio" checked={w.lienMode === 'libre' || !w.lienMode} onChange={() => W({ lienMode: 'libre' })} />
                <span>Une adresse libre</span>
                <span className="npub__dest-x">
                  <input type="url" placeholder="https://…" value={w.lienMode === 'libre' || !w.lienMode ? w.link : ''} onChange={(e) => W({ lienMode: 'libre', link: e.target.value })} />
                </span>
              </label>
            </div>
          )}
        </div>
        <div className="npub__utm">
          {w.utmAuto && !utmEdit ? <span className="npub__badge is-g">✓ Suivi automatique</span> : <span className="npub__badge">Suivi saisi</span>}
          {w.utmAuto && !utmEdit ? (
            <span className="npub__petit npub__utm-x">{utm.replace(/&/g, ' · ')}</span>
          ) : (
            <input type="text" value={w.urlTags} placeholder="utm_source=facebook&utm_medium=paid&…" onChange={(e) => W({ urlTags: e.target.value, utmAuto: false })} />
          )}
          <span className="npub__sp" />
          <button
            type="button"
            className="npub__lien"
            onClick={() => {
              if (utmEdit) {
                W({ utmAuto: true })
                setUtmEdit(false)
              } else {
                W({ utmAuto: false, urlTags: utm || w.urlTags })
                setUtmEdit(true)
              }
            }}
          >
            {utmEdit ? 'Revenir au suivi automatique' : 'Modifier'}
          </button>
        </div>
      </section>

      {!w.boost ? <Variantes w={w} W={W} posts={posts} dark={dark} nl={shopsNl.length > 0} /> : null}
    </>
  )
}

/** Variantes A/B : un réglage avancé, replié. */
function Variantes({ w, W, posts, dark, nl }: { w: Assistant; W: (p: Partial<Assistant>) => void; posts: PostPub[]; dark: boolean; nl: boolean }) {
  const [ouvert, setOuvert] = useState((w.variants || []).length > 0)
  const pool = posts.filter((p) => (dark ? p.status !== 'Échec' : ['Publié', 'Programmé'].includes(p.status))).slice(0, 40)
  return (
    <section className="npub__carte npub__replie">
      <button type="button" className="npub__replie-t" aria-expanded={ouvert} onClick={() => setOuvert(!ouvert)}>
        <span>Variantes à tester (A/B)</span>
        <span className="npub__petit">{(w.variants || []).length ? `${1 + w.variants.length} variantes` : 'une seule version'} · réglage avancé</span>
        <span className="npub__sp" />
        <span>{ouvert ? '▾' : '▸'}</span>
      </button>
      {ouvert ? (
        <>
          <p className="npub__petit">Jusqu’à 3 versions : Meta répartit la diffusion et privilégie la plus performante. Un champ vide reprend celui de la version A.</p>
          {(w.variants || []).map((v, i) => {
            const setV = (patch: Partial<typeof v>) => W({ variants: w.variants.map((x, j) => (j === i ? { ...x, ...patch } : x)) })
            return (
              <div key={i} className="npub__variante">
                <div className="npub__ligne">
                  <span>Variante {String.fromCharCode(66 + i)}</span>
                  <span className="npub__sp" />
                  <button type="button" className="btn btn--sm btn--ghost" onClick={() => W({ variants: w.variants.filter((_, j) => j !== i) })}>
                    Retirer
                  </button>
                </div>
                <select value={v.post || ''} onChange={(e) => setV({ post: e.target.value })}>
                  <option value="">{dark ? 'Même visuel que la version A' : 'Choisir un post…'}</option>
                  {pool.map((p) => (
                    <option key={p.id} value={p.id}>
                      {p.title} · {dShort(p.date)}
                    </option>
                  ))}
                </select>
                {dark ? (
                  <>
                    <textarea rows={2} placeholder="Texte principal — vide : celui de la version A" value={v.message || ''} onChange={(e) => setV({ message: e.target.value })} />
                    <input type="text" placeholder="Titre — vide : celui de la version A" value={v.headline || ''} onChange={(e) => setV({ headline: e.target.value })} />
                    {nl ? <textarea rows={2} placeholder="Hoofdtekst (NL) — leeg: die van versie A" value={v.messageNl || ''} onChange={(e) => setV({ messageNl: e.target.value })} /> : null}
                  </>
                ) : null}
              </div>
            )
          })}
          {(w.variants || []).length < 2 ? (
            <button type="button" className="btn btn--sm" onClick={() => W({ variants: (w.variants || []).concat({ post: '', message: '', headline: '', messageNl: '', headlineNl: '' }) })}>
              ＋ Ajouter une variante
            </button>
          ) : null}
        </>
      ) : null}
    </section>
  )
}

// -------------------------------------------------------------------------------------------------
// 5 · Réglages avancés (repliés) : enchère, plafond, niveau du budget, catégorie spéciale, plateformes, DSA…
// -------------------------------------------------------------------------------------------------
function Avances({ w, W, ouvert, setOuvert, m$, cpt }: { w: Assistant; W: (p: Partial<Assistant>) => void; ouvert: boolean; setOuvert: (v: boolean) => void; m$: (v: number) => string; cpt: { minCap?: number } }) {
  const ench = (STRATEGIES_ENCHERE.find(([k]) => k === w.bid) || STRATEGIES_ENCHERE[0])[1].replace(/ \(recommandé\)/, '').toLowerCase()
  const obj = OBJECTIFS.find((o) => o.id === w.objective) || OBJECTIFS[1]
  return (
    <section className="npub__carte npub__replie">
      <button type="button" className="npub__replie-t" aria-expanded={ouvert} onClick={() => setOuvert(!ouvert)}>
        <span>Réglages avancés</span>
        <span className="npub__petit">
          enchère : {ench} · plafond : {w.spendCap > 0 ? m$(w.spendCap) : 'le budget'} · heures {w.startTime || '07:00'}–{w.endTime || '22:00'}
          {w.special.length ? ' · catégorie spéciale' : ''}
        </span>
        <span className="npub__sp" />
        <span>{ouvert ? '▾' : '▸'}</span>
      </button>
      {ouvert ? (
        <div className="npub__avances">
          <label className="npub__champ">
            <span>Stratégie d’enchère</span>
            <select value={w.bid} onChange={(e) => W({ bid: e.target.value })}>
              {STRATEGIES_ENCHERE.map(([id, l]) => (
                <option key={id} value={id}>
                  {l}
                </option>
              ))}
            </select>
          </label>
          {ENCHERES_AVEC_MONTANT.includes(w.bid) ? (
            <label className="npub__champ">
              <span>Enchère max</span>
              <input type="number" step="0.05" value={w.bidAmount} onChange={(e) => W({ bidAmount: Number(e.target.value) })} />
            </label>
          ) : null}
          <label className="npub__champ">
            <span>Plafond de dépense</span>
            <input type="number" min="0" value={w.spendCap || ''} placeholder="aucun : le budget suffit" onChange={(e) => W({ spendCap: Number(e.target.value) })} />
            {cpt.minCap ? <span className="npub__petit">minimum Meta : {m$(cpt.minCap)}</span> : null}
          </label>
          <label className="npub__champ">
            <span>Niveau du budget</span>
            <select value={w.budgetLevel} onChange={(e) => W({ budgetLevel: e.target.value as Assistant['budgetLevel'] })}>
              <option value="adset">Par boutique (ensemble de pubs)</option>
              <option value="campaign">Sur la campagne</option>
            </select>
          </label>
          <label className="npub__champ">
            <span>Optimiser pour</span>
            <select value={w.goal} onChange={(e) => W({ goal: e.target.value })}>
              {obj.goals.map((g) => (
                <option key={g} value={g}>
                  {g}
                </option>
              ))}
            </select>
          </label>
          <label className="npub__champ">
            <span>Langue des pubs</span>
            <select value={w.lang} onChange={(e) => W({ lang: e.target.value as Assistant['lang'] })}>
              <option value="shop">Celle de chaque boutique</option>
              <option value="fr">Français, ciblé</option>
              <option value="nl">Néerlandais, ciblé</option>
              <option value="both">Les deux, chacune ciblée</option>
            </select>
          </label>
          <div className="npub__champ npub__large">
            <span>Plateformes</span>
            <span className="npub__puces">
              {PLATEFORMES.map((p) => {
                const on = w.platforms.includes(p)
                return (
                  <button key={p} type="button" className={`npub__puce${on ? ' is-on' : ''}`} onClick={() => W({ platforms: on ? w.platforms.filter((x) => x !== p) : w.platforms.concat(p) })}>
                    {p}
                  </button>
                )
              })}
            </span>
          </div>
          <div className="npub__champ npub__large">
            <span>Catégorie spéciale</span>
            <span className="npub__puces">
              {CATEGORIES_SPECIALES.map(([id, l]) => {
                const on = w.special.includes(id)
                return (
                  <button
                    key={id}
                    type="button"
                    className={`npub__puce${on ? ' is-on' : ''}`}
                    onClick={() => {
                      const sp = on ? w.special.filter((x) => x !== id) : w.special.concat(id)
                      const r = { ...w.radius }
                      if (sp.length) Object.keys(r).forEach((k) => (r[k] = Math.max(15, r[k])))
                      W({ special: sp, radius: r, ageMin: sp.length ? 18 : w.ageMin, ageMax: sp.length ? 65 : w.ageMax, gender: sp.length ? 'all' : w.gender })
                    }}
                  >
                    {l}
                  </button>
                )
              })}
            </span>
            {w.special.length ? <span className="npub__petit">Meta impose alors un rayon d’au moins 15 km, tous âges et tous genres.</span> : null}
          </div>
          <label className="npub__champ">
            <span>Bénéficiaire (DSA)</span>
            <input type="text" value={w.dsaB} onChange={(e) => W({ dsaB: e.target.value })} />
          </label>
          <label className="npub__champ">
            <span>Payeur (DSA)</span>
            <input type="text" value={w.dsaP} onChange={(e) => W({ dsaP: e.target.value })} />
          </label>
          <label className="npub__interrupteur npub__large">
            <input type="checkbox" checked={w.pixel} onChange={() => W({ pixel: !w.pixel })} />
            <span className="npub__switch" />
            Mesurer les commandes du webshop avec le pixel de chaque boutique
          </label>
        </div>
      ) : null}
    </section>
  )
}

// -------------------------------------------------------------------------------------------------
// Colonne de droite
// -------------------------------------------------------------------------------------------------
function Portee({ estim, audModule, noms }: { estim: EstimationPub | null; audModule: number; noms: string[] }) {
  const meta = estim?.source === 'meta' && estim.audience
  const cent = (v: number) => Math.round(v / 100) * 100
  const lo = cent(meta ? estim.audience![0] : audModule * 0.8)
  const hi = cent(meta ? estim.audience![1] : audModule * 1.2)
  const milieu = (lo + hi) / 2
  // Échelle logarithmique de 2 000 (trop étroit) à 1 000 000 (trop large).
  const pos = Math.max(0, Math.min(1, (Math.log10(Math.max(1, milieu)) - Math.log10(2000)) / (Math.log10(1e6) - Math.log10(2000))))
  const verdict = milieu < 8000 ? ['trop étroit', 'is-w'] : milieu > 400000 ? ['trop large', 'is-w'] : ['bien ciblé', 'is-g']
  return (
    <section className="npub__carte">
      <div className="npub__ligne">
        <h2>Portée estimée</h2>
        <span className="npub__sp" />
        <span className={`npub__badge ${verdict[1]}`}>{verdict[0]}</span>
      </div>
      <div className="npub__chiffre">
        {fmt(lo)} – {fmt(hi)} <span className="npub__petit">personnes</span>
      </div>
      <span className="npub__echelle">
        <i style={{ left: `${Math.max(0, pos * 100 - 15)}%`, width: '30%' }} />
      </span>
      <div className="npub__ligne npub__petit">
        <span>trop étroit</span>
        <span className="npub__sp" />
        <span>trop large</span>
      </div>
      <p className="npub__petit">
        {meta
          ? `Estimation de Meta pour ${noms.join(' + ') || '—'}.`
          : `Estimation du module (densité moyenne autour des boutiques) : ${estim?.raison || 'estimation de Meta en cours…'}`}
      </p>
    </section>
  )
}

function Prevision({ estim, jours, depense, m$, but, audModule }: { estim: EstimationPub | null; jours: number; depense: number; m$: (v: number, d?: number) => string; but: DefBut; audModule: number }) {
  const meta = estim?.source === 'meta'
  const res = { site: 'Clics vers le webshop', contacts: 'Contacts', messages: 'Conversations', boutique: 'Personnes touchées par jour', notoriete: 'Personnes touchées par jour' }[but.id]
  return (
    <section className="npub__carte">
      <div className="npub__ligne">
        <h2>Ce que Meta prévoit</h2>
        <span className="npub__sp" />
        <span className="npub__petit">
          {jours} jours · {m$(depense)}
        </span>
      </div>
      {meta ? (
        <>
          <div className="npub__g2">
            <div>
              <div className="npub__petit">Personnes touchées (environ)</div>
              <div className="npub__chiffre">{fmt(estim!.portee || 0)}</div>
            </div>
            <div>
              <div className="npub__petit">{res} (environ)</div>
              <div className="npub__chiffre">{fmt(but.id === 'boutique' || but.id === 'notoriete' ? Math.round((estim!.portee || 0) / jours) : estim!.resultats || 0)}</div>
            </div>
          </div>
          <p className="npub__petit">
            {estim!.coutParResultat ? `Coût par résultat attendu : environ ${m$(estim!.coutParResultat, 2)} · ` : ''}courbe de diffusion de Meta, au budget de chaque boutique (somme sur {jours} jours ; une même personne peut compter deux fois).
          </p>
          {estim!.erreurs?.length ? <p className="npub__petit npub__rouge">{estim!.erreurs.join(' · ')}</p> : null}
        </>
      ) : (
        <>
          <div className="npub__petit">Public autour des boutiques</div>
          <div className="npub__chiffre">{fmt(Math.round(audModule / 100) * 100)} <span className="npub__petit">personnes</span></div>
          <p className="npub__petit">Estimation du module, pas celle de Meta : {estim?.raison || 'lecture en cours…'}</p>
        </>
      )}
    </section>
  )
}

/** L'aperçu en direct : fil Facebook, Instagram, Story ; bouton et domaine. */
function Apercu(p: {
  placement: 'fil' | 'ig' | 'story'
  setPlacement: (v: 'fil' | 'ig' | 'story') => void
  shops: string[]
  shop: string
  setShop: (s: string) => void
  nom: (s: string) => string
  message: string
  titre: string
  description: string
  image: string
  domaine: string
  cta: string
  sansLien: boolean
}) {
  const page = `L’Atelier By ${p.nom(p.shop)}`
  const img = p.image ? <img className="npub__ph-img" src={imageSocial(p.image)} alt="" /> : <span className="npub__ph-vide">Visuel à choisir à l’étape 4</span>
  return (
    <div className="npub__apercu">
      <div className="npub__ligne">
        <div className="npub__seg">
          {(
            [
              ['fil', 'Fil Facebook'],
              ['ig', 'Instagram'],
              ['story', 'Story'],
            ] as ['fil' | 'ig' | 'story', string][]
          ).map(([k, l]) => (
            <button key={k} type="button" className={p.placement === k ? 'is-on' : ''} onClick={() => p.setPlacement(k)}>
              {l}
            </button>
          ))}
        </div>
        <span className="npub__sp" />
        {p.shops.length > 1 ? (
          <select className="npub__select-mini" value={p.shop} onChange={(e) => p.setShop(e.target.value)} aria-label="Boutique de l’aperçu">
            {p.shops.map((s) => (
              <option key={s} value={s}>
                {p.nom(s)}
              </option>
            ))}
          </select>
        ) : (
          <span className="npub__petit">{p.nom(p.shop)}</span>
        )}
      </div>
      {p.placement === 'fil' ? (
        <div className="npub__phone">
          <div className="npub__ph-tete">
            <span className="npub__av">A</span>
            <span>
              <span className="npub__ph-n">{page}</span>
              <span className="npub__ph-s">Sponsorisé · 🌐</span>
            </span>
            <span className="npub__sp" />
            <span className="npub__ph-s">···</span>
          </div>
          <div className="npub__ph-msg">{p.message || <span className="npub__ph-s">Le texte de la pub apparaîtra ici…</span>}</div>
          <div className="npub__ph-visuel">{img}</div>
          <div className="npub__ph-lien">
            <span>
              <span className="npub__ph-dom">{p.sansLien ? 'facebook.com' : p.domaine}</span>
              <span className="npub__ph-titre">{p.titre || 'Titre'}</span>
              {p.description ? <span className="npub__ph-s">{p.description}</span> : null}
            </span>
            <span className="npub__ph-cta">{p.cta}</span>
          </div>
          <div className="npub__ph-react">
            <span>👍 J’aime</span>
            <span>💬 Commenter</span>
            <span>↗ Partager</span>
          </div>
        </div>
      ) : p.placement === 'ig' ? (
        <div className="npub__phone">
          <div className="npub__ph-tete">
            <span className="npub__av">A</span>
            <span>
              <span className="npub__ph-n">latelierby.{p.nom(p.shop).toLowerCase().replace(/[^a-z0-9]+/g, '')}</span>
              <span className="npub__ph-s">Sponsorisé</span>
            </span>
          </div>
          <div className="npub__ph-visuel npub__ph-carre">{img}</div>
          <div className="npub__ph-ctaig">
            {p.cta} <span>›</span>
          </div>
          <div className="npub__ph-msg">
            <b>latelierby</b> {p.message}
          </div>
        </div>
      ) : (
        <div className="npub__phone npub__story">
          <div className="npub__story-tete">
            <span className="npub__av">A</span>
            <span>{page}</span>
            <span className="npub__ph-s">Sponsorisé</span>
          </div>
          <div className="npub__story-img">{img}</div>
          <div className="npub__story-cta">⌃ {p.cta}</div>
        </div>
      )}
    </div>
  )
}

/** Étape 6 : les trois placements côte à côte. */
function Placements({ image, cta, media }: { image: string; cta: string; media?: Assistant['media'] }) {
  const it = media?.items?.[0]
  const story = it?.w && it?.h ? it.h / it.w < 1.5 : !!image
  const src = image ? imageSocial(image) : ''
  const v = (cls: string) => (src ? <img src={src} alt="" className={cls} /> : <span className="npub__ph-vide">—</span>)
  return (
    <div className="npub__placements">
      <div>
        <span className="npub__petit">Fil Facebook</span>
        <div className="npub__pl npub__pl--fil">
          {v('')}
          <span className="npub__pl-cta">{cta}</span>
        </div>
      </div>
      <div>
        <span className="npub__petit">Instagram</span>
        <div className="npub__pl npub__pl--ig">
          {v('')}
          <span className="npub__pl-cta">{cta}</span>
        </div>
      </div>
      <div>
        <span className="npub__petit">Story</span>
        <div className="npub__pl npub__pl--story">
          {v('')}
          <span className="npub__pl-cta">{cta}</span>
        </div>
        {story ? <span className="npub__badge is-w">bandes</span> : null}
      </div>
    </div>
  )
}

// -------------------------------------------------------------------------------------------------
// Pub créée
// -------------------------------------------------------------------------------------------------
function Fin(p: {
  w: Assistant
  cree: Pub | null
  nom: (s: string) => string
  camp: { id: string; name: string; lien?: string } | null | undefined
  SHOPS: { id: string; name: string }[]
  parBoutique: (s: string) => number
  m$: (v: number, d?: number) => string
  visuel: string
  onSuivi: () => void
  onAutre: () => void
  onDupliquer: (w: Assistant) => void
}) {
  const { w, cree } = p
  const reseau = w.account === 'reseau'
  const n = reseau ? 1 : w.shops.length
  const etatDe = (sid: string) => {
    if (!cree) return ['Envoi…', '']
    const raison = cree.reason || ''
    if (cree.status === 'Refusée' && (!raison.includes('partiellement') || raison.includes(p.nom(sid)))) return ['Refusée', 'is-r']
    if (raison.includes('partiellement') && raison.includes(p.nom(sid))) return ['Non créée', 'is-r']
    return [cree.status, cree.status === 'En pause' ? '' : 'is-w']
  }
  const autre = p.SHOPS.find((s) => !w.shops.includes(s.id))
  return (
    <>
      <section className="npub__carte">
        <div className="npub__fin-tete">
          <span className="npub__fin-ok">✓</span>
          <div>
            <h2>
              {n} pub{n > 1 ? 's envoyées' : ' envoyée'} à Meta
            </h2>
            <div className="npub__petit">
              {w.adName}
              {p.camp ? ` · opération ${p.camp.name}` : ''}
            </div>
          </div>
        </div>
        <table className="npub__table">
          <thead>
            <tr>
              <th>Boutique</th>
              <th>État chez Meta</th>
              <th>Diffusion</th>
              <th>Budget</th>
            </tr>
          </thead>
          <tbody>
            {w.shops.map((sid) => {
              const [e, c] = etatDe(sid)
              return (
                <tr key={sid}>
                  <td>{p.nom(sid)}</td>
                  <td>
                    <span className={`npub__badge ${c}`}>{e}</span>
                  </td>
                  <td>
                    {dShort(w.start)} → {dShort(w.end)}
                  </td>
                  <td>
                    {p.m$(p.parBoutique(sid), 2)}
                    {w.budgetType === 'daily' ? ' / jour' : ' au total'}
                  </td>
                </tr>
              )
            })}
          </tbody>
        </table>
        {cree?.reason ? <Erreur>{cree.reason}</Erreur> : null}
        <p className="npub__petit">
          {cree?.status === 'En pause'
            ? 'Créée en pause : lancez-la depuis le suivi quand vous êtes prêt.'
            : 'Meta relit une pub en 1 à 24 h. Un refus arrive avec sa raison dans le suivi.'}
        </p>
        <div className="npub__actions">
          <button type="button" className="btn btn--primary" onClick={p.onSuivi}>
            Ouvrir le suivi
          </button>
          <button type="button" className="btn" onClick={p.onAutre}>
            Créer une autre pub
          </button>
          {autre ? (
            <button
              type="button"
              className="btn"
              onClick={() => p.onDupliquer({ ...w, shops: [autre.id], budgets: { [autre.id]: p.parBoutique(w.shops[0]) }, repartition: 'egal', adName: w.adName, repartiDe: w.adName })}
            >
              Dupliquer pour {autre.name}
            </button>
          ) : null}
        </div>
      </section>
      {p.camp ? (
        <section className="npub__carte npub__ligne">
          {p.visuel ? <img className="npub__fin-img" src={imageSocial(p.visuel)} alt="" /> : null}
          <div>
            <div>Rattachée à « {p.camp.name} »</div>
            <div className="npub__petit">Dépense et ventes dans les résultats de l’opération, avec les UTM du webshop.</div>
          </div>
          <span className="npub__sp" />
          {p.camp.lien ? (
            <a className="btn btn--sm" href={p.camp.lien}>
              Voir l’opération ›
            </a>
          ) : null}
        </section>
      ) : null}
    </>
  )
}
