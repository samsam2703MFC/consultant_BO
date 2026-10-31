import { useEffect, useRef, useState } from 'react'
import L_ from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { EN, LANGS, detectLang, pick, rememberedLang, rememberLang, tr, type Lang } from './i18n'

const RUBY = '#8D1D2C'
const API = (import.meta.env.VITE_API_BASE as string) || './api'
type Account = { email: string; status: 'created' | 'existing' | 'pending'; portalUrl: string }

// Emplacements proposés dans le formulaire — publiés depuis le CRM (GET /zones),
// à partir des opportunités disponibles du portail.
type Zone = { name: string; meta: string; lat?: number | null; lng?: number | null }
/** Point de la carte du réseau : magasin ouvert, ouverture prochaine, ou
 *  emplacement encore en recherche. Servi par GET /map. */
type MapPoint = { ville: string; lieu: string; meta: string; famille: 'ouvert' | 'bientot' | 'recherche'; lat: number; lng: number }
// Aucun emplacement de démonstration : proposer « Nivelles — Grand-Place » à un
// visiteur quand l'API est injoignable, c'est lui faire choisir un local qui
// n'existe peut-être pas. Même règle que les photos et les vidéos.
const FALLBACK_ZONES: Zone[] = []
const OWN_SPOT = '__other__'

const NAV = [
  ['reseau', 'nav.reseau', 'Notre réseau'],
  ['offre', 'nav.offre', 'Notre offre'],
  ['videos', 'nav.videos', 'Vidéos'],
  ['chiffres', 'nav.chiffres', 'Chiffres clés'],
  ['equipe', 'nav.equipe', "L'équipe"],
  ['parcours', 'nav.parcours', 'Le parcours'],
  ['profil', 'nav.profil', 'Profil'],
  ['zones', 'nav.zones', 'Implantations'],
] as const

// Boutiques du réseau. Aucun chiffre de performance ni nom d'exploitant n'est
// affiché : seules les informations d'implantation réelles figurent ici.
// [ville, clé de province, province en français, année, visuel, teinte, largeur]
// — la province et « depuis » se traduisent, la ville reste un nom propre.
const SHOPS = [
  ['Halle', 'prov.bf', 'Brabant flamand', 2016, 'croissant.png', '#F6E7D6', 118],
  ['Corbais', 'prov.bw', 'Brabant wallon', 2018, 'cake.png', '#EFE7DA', 118],
  ['Gosselies', 'prov.hainaut', 'Hainaut', 2020, 'bread-1.png', '#F1E3D0', 118],
  ['Sombreffe', 'prov.namur', 'Namur', 2019, 'savoury-tart.png', '#F5E9DC', 118],
] as const

// Diapositives du carrousel « En images » — servies par GET /photos (table
// crm_fl_photos, gérée depuis les paramètres du CRM). La liste ci-dessous ne sert
// que si l'API est injoignable (aperçu statique). Une src en 'img/…' est un
// visuel détouré sur fond teinté ; une src en '/…' est une photo plein cadre.
type Photo = { src: string; tint: string; w: string; fr: string; sfr: string; nl: string; snl: string; en?: string; sen?: string }
// Aucune photo de démonstration : le carrousel n'affiche que les photos
// réellement téléversées depuis le CRM (GET /photos).
const FALLBACK_PHOTOS: Photo[] = []

// Vidéos du carrousel « En vidéo » — servies par GET /videos (table crm_fl_videos,
// 1 à 5 vidéos gérées depuis le CRM). Liste de secours pour l'aperçu hors ligne.
type Video = { url: string; fr: string; sfr: string; nl: string; snl: string; en?: string; sen?: string; portrait?: boolean }
// Aucune vidéo de démonstration : seules les vidéos configurées dans le CRM
// (GET /videos) s'affichent.
const FALLBACK_VIDEOS: Video[] = []
const VID_BGS = ['linear-gradient(135deg,#3a2f2b,#1f1a18)', 'linear-gradient(135deg,#5a3a2a,#2a1c16)', 'linear-gradient(135deg,#4a3f38,#211c19)']

// ------- Contenus éditables du back office CRM (crm_settings, zéro table) -------
// Offre, chiffres clés et équipe : tant que rien n'est enregistré dans le CRM,
// la page affiche ces défauts (le contenu historique) ; dès qu'un contenu est
// enregistré, la page reflète exactement le back office.
// Les champs « …En » ne sont pas saisis dans le CRM : le serveur les déduit du
// français (GET …?lang=en, traduction mise en cache).
type OfferItem = { t: string; b: string; tNl?: string; bNl?: string; tEn?: string; bEn?: string; label?: string; labelNl?: string; labelEn?: string; accent?: boolean }
type NumberItem = { value: number; suffix: string; suffixNl?: string; suffixEn?: string; label: string; labelNl?: string; labelEn?: string }
type NumbersContent = { items: NumberItem[]; note: string; noteNl?: string; noteEn?: string }
type TeamMember = { avatar: string; name: string; role: string; roleNl?: string; roleEn?: string; photo?: string }
type TeamGroup = { label: string; labelNl?: string; labelEn?: string; members: TeamMember[] }
type LandingContent = { offer: OfferItem[] | null; numbers: NumbersContent | null; team: TeamGroup[] | null }

const DEFAULT_OFFER: OfferItem[] = [
  { t: 'Production 100 % interne', b: 'Des produits premium et artisanaux, exclusifs, préparés et livrés par le franchiseur. Vous vendez, nous produisons.', tNl: '100 % interne productie', bNl: 'Premium en ambachtelijke producten, exclusief, bereid en geleverd door de franchisegever. U verkoopt, wij produceren.', tEn: EN['offre.c1t'], bEn: EN['offre.c1b'] },
  { t: 'Outil de gestion en temps réel', b: 'Franchise Buddy : pilotage financier quotidien, food-cost et planification, en un coup d’œil.', tNl: 'Beheertool in realtime', bNl: 'Franchise Buddy: dagelijkse financiële sturing, food-cost en planning, in één oogopslag.', tEn: EN['offre.c2t'], bEn: EN['offre.c2b'] },
  { t: 'Accompagnement de bout en bout', b: "Un interlocuteur dédié, du premier contact jusqu'au jour de l'ouverture — et au-delà.", tNl: 'Begeleiding van a tot z', bNl: 'Een vaste contactpersoon, van het eerste contact tot de opening — en daarna.', tEn: EN['offre.c3t'], bEn: EN['offre.c3b'] },
  { label: 'Financement facilité', labelNl: 'Vlotte financiering', t: "Démarrez dès 15 000 € d'apport", b: "Grâce à un système de prêts subordonnés accordés par le franchiseur, l'apport de départ peut descendre à 15 000 € — sous conditions, selon dossier (apport standard : 100 000 €).", tNl: 'Start vanaf 15.000 € inbreng', bNl: 'Dankzij een systeem van achtergestelde leningen van de franchisegever kan de startinbreng dalen tot 15.000 € — onder voorwaarden, afhankelijk van het dossier (standaardinbreng: 100.000 €).', accent: true, tEn: EN['offre.c4t'], bEn: EN['offre.c4b'], labelEn: EN['offre.c4label'] },
  { t: 'Marketing commun', b: "Une marque forte et des campagnes nationales, avec l'opportunité de communiquer localement.", tNl: 'Gemeenschappelijke marketing', bNl: 'Een sterk merk en nationale campagnes, met de kans om lokaal te communiceren.', tEn: EN['offre.c5t'], bEn: EN['offre.c5b'] },
  { t: "Étude d'implantation experte", b: "Analyse d'emplacement par Geoconsulting, conforme à la loi Laruelle et au DIP.", tNl: 'Vestigingsstudie door experts', bNl: 'Locatieanalyse door Geoconsulting, conform de wet Laruelle en het DIP.', tEn: EN['offre.c6t'], bEn: EN['offre.c6b'] },
  { t: 'Contrat éthique et transparent', b: 'Conforme à la Fédération Belge et Européenne de la Franchise.', tNl: 'Ethisch en transparant contract', bNl: 'Conform de Belgische en Europese Franchisefederatie.', tEn: EN['offre.c7t'], bEn: EN['offre.c7b'] },
  { t: 'Suivi marketing par des agences de qualité', b: 'Un accompagnement marketing assuré par des agences partenaires reconnues, au service de votre boutique.', tNl: 'Marketingopvolging door kwaliteitsbureaus', bNl: 'Marketingbegeleiding door erkende partnerbureaus, ten dienste van uw winkel.', tEn: EN['offre.c8t'], bEn: EN['offre.c8b'] },
]
const DEFAULT_NUMBERS: NumbersContent = {
  items: [
    { value: 5, suffix: ' %', label: 'de royalties', labelNl: "royalty's", labelEn: EN['chiffres.n1'] },
    { value: 20000, suffix: ' €', label: "de droit d'entrée", labelNl: 'instapvergoeding', labelEn: EN['chiffres.n2'] },
    { value: 9, suffix: ' ans', suffixNl: ' jaar', suffixEn: ' years', label: 'de durée de contrat', labelNl: 'contractduur', labelEn: EN['chiffres.n3'] },
    { value: 15000, suffix: ' €', label: 'pour démarrer votre boutique*', labelNl: 'om uw winkel te starten*', labelEn: EN['chiffres.n4'] },
  ],
  note: '*grâce à notre système de prêts subordonnés, sous conditions et selon dossier (apport standard : 100 000 €).',
  noteNl: '*dankzij ons systeem van achtergestelde leningen, onder voorwaarden en afhankelijk van het dossier (standaardinbreng: 100.000 €).',
  noteEn: EN['chiffres.note'],
}
const DEFAULT_TEAM: TeamGroup[] = [
  { label: 'Notre équipe', labelNl: 'Ons team', labelEn: EN['equipe.g1'], members: [
    { avatar: 'SV', name: 'Sam Verheyden', role: 'Stratégie', roleNl: 'Strategie', roleEn: EN['equipe.r1'] },
    { avatar: 'PB', name: 'Pierre Boseret', role: 'Recrutement', roleNl: 'Rekrutering', roleEn: EN['equipe.r2'] },
    { avatar: 'LV', name: 'Loïc Verheyden', role: 'Opérations', roleNl: 'Operations', roleEn: EN['equipe.r3'] },
  ] },
  { label: 'Les consultants', labelNl: 'De consultants', labelEn: EN['equipe.g2'], members: [
    { avatar: 'S', name: 'Stephano', role: 'Formation', roleNl: 'Opleiding', roleEn: EN['equipe.c1'] },
    { avatar: 'JB', name: 'Jean-Luc Bourchant', role: 'Produit', roleNl: 'Product', roleEn: EN['equipe.c2'] },
    { avatar: 'net', name: 'Collectif Marketing', role: 'Réseaux sociaux', roleNl: 'Sociale media', roleEn: EN['equipe.c3'] },
  ] },
]
// icônes des cartes de l'offre, attribuées par position (la carte accent a la sienne)
const OFFER_ICONS: React.ReactNode[] = [
  <path d="M4 9l1.5-4h13L20 9M4 9v10h16V9M4 9h16M9 19v-6h6v6" />,
  <><path d="M3 3v18h18" /><path d="M7 15l3-4 3 2 5-7" /></>,
  <><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" /><circle cx="9" cy="7" r="4" /><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13A4 4 0 0 1 16 11" /></>,
  <path d="M3 11l19-9-9 19-2-8-8-2z" />,
  <><path d="M21 10c0 7-9 12-9 12s-9-5-9-12a9 9 0 0 1 18 0z" /><circle cx="12" cy="10" r="3" /></>,
  <><path d="M9 11l3 3L22 4" /><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11" /></>,
]

/** URL d'intégration (YouTube/Vimeo) ou null si c'est un fichier vidéo direct. */
/** Identifiant YouTube, toutes formes d'URL confondues (watch, youtu.be,
 *  shorts, embed, live, /v/, nocookie, m., music., paramètre v= déplacé…). */
function ytId(url: string): string | null {
  const m = url.match(/(?:youtube(?:-nocookie)?\.com\/(?:watch\?[^#]*v=|shorts\/|embed\/|live\/|v\/)|youtu\.be\/)([\w-]{6,})/)
    || url.match(/youtube(?:-nocookie)?\.com\/[^#\s]*[?&]v=([\w-]{6,})/)
  return m ? m[1] : null
}
/** Fichier vidéo lisible directement dans une balise <video>. */
function fileVideoUrl(url: string): string | null {
  // lien de partage Dropbox → fichier direct (avant le test d'extension :
  // la page dropbox.com n'est pas le fichier, même si l'URL finit en .mp4)
  const db = url.match(/^https?:\/\/(?:www\.)?dropbox\.com(\/s(?:cl)?\/[^\s?]+)/)
  if (db) return 'https://dl.dropboxusercontent.com' + db[1]
  if (/\.(mp4|webm|ogv?|mov|m4v)([?#]|$)/i.test(url)) return url
  return null
}
function embedUrl(url: string): string | null {
  const u = url.trim()
  const yt = ytId(u)
  if (yt) return `https://www.youtube-nocookie.com/embed/${yt}?autoplay=1&rel=0`
  const vm = u.match(/vimeo\.com\/(?:video\/)?(\d+)/)
  // dnt=1 : le lecteur Vimeo ne pose ni cookie ni statistique de suivi
  // (la politique de confidentialité dit « aucun outil de mesure d'audience »).
  if (vm) return `https://player.vimeo.com/video/${vm[1]}?autoplay=1&dnt=1`
  const gd = u.match(/drive\.google\.com\/(?:file\/d\/|open\?id=)([\w-]{10,})/)
  if (gd) return `https://drive.google.com/file/d/${gd[1]}/preview`
  const dm = u.match(/dailymotion\.com\/(?:embed\/)?video\/([a-z0-9]+)/i) || u.match(/dai\.ly\/([a-z0-9]+)/i)
  if (dm) return `https://geo.dailymotion.com/player.html?video=${dm[1]}`
  return null
}
/** Vignette YouTube si détectable (les autres gardent le fond sombre). */
function videoThumb(url: string): string | null {
  const yt = ytId(url)
  return yt ? `https://img.youtube.com/vi/${yt}/hqdefault.jpg` : null
}

export default function App() {
  // Langue : le choix mémorisé sur cet appareil, sinon celle du navigateur
  // (nl → néerlandais, en → anglais, le reste en français). `explicit` dit si
  // elle a été CHOISIE (clic, ou choix d'une visite précédente) : seul un choix
  // explicite peut changer la langue d'une fiche CRM qui existait déjà.
  const [lang, setLangState] = useState<Lang>(() => rememberedLang() ?? detectLang())
  const [langExplicit, setLangExplicit] = useState(() => rememberedLang() !== null)
  const setLang = (l: Lang) => { setLangState(l); setLangExplicit(true); rememberLang(l) }
  useEffect(() => { try { document.documentElement.lang = lang } catch { /* hors navigateur */ } }, [lang])
  // Paramètre des contenus servis par l'API : en néerlandais et en anglais, le
  // serveur complète ce que le CRM n'a saisi qu'en français.
  const langQ = lang === 'fr' ? '' : `?lang=${lang}`
  const [menu, setMenu] = useState(false)
  const [modal, setModal] = useState(false)
  const [account, setAccount] = useState<Account | null>(null)
  const [sending, setSending] = useState(false)
  const [zones, setZones] = useState<Zone[]>(FALLBACK_ZONES)
  const [zoneChoice, setZoneChoice] = useState('')
  const [condensed, setCondensed] = useState(false)
  const [active, setActive] = useState('')
  const root = useRef<HTMLDivElement>(null)
  const L = (key: string, fr: string) => tr(lang, key, fr)

  // scroll-reveal + counters (imperative classList persists across lang re-renders
  // because the className prop itself never changes)
  useEffect(() => {
    const r = root.current
    if (!r) return

    const spy = new IntersectionObserver(
      (ents) => ents.forEach((e) => { if (e.isIntersecting) setActive((e.target as HTMLElement).id) }),
      { rootMargin: '-14% 0px -80% 0px', threshold: 0 },
    )
    NAV.forEach(([id]) => { const s = document.getElementById(id); if (s) spy.observe(s) })

    const sentinel = document.getElementById('la-hero-end')
    const hobs = new IntersectionObserver(
      (ents) => ents.forEach((e) => setCondensed(e.boundingClientRect.top <= 78)),
      { rootMargin: '-78px 0px 0px 0px', threshold: 0 },
    )
    if (sentinel) hobs.observe(sentinel)

    const esc = (e: KeyboardEvent) => { if (e.key === 'Escape') setModal(false) }
    document.addEventListener('keydown', esc)
    return () => { spy.disconnect(); hobs.disconnect(); document.removeEventListener('keydown', esc) }
  }, [])


  // emplacements publiés par le CRM ; en cas d'échec on garde la liste de secours
  useEffect(() => {
    let alive = true
    fetch(`${API}/zones${langQ}`)
      .then((r) => (r.ok ? r.json() : null))
      .then((j) => { if (alive && j && Array.isArray(j.zones)) setZones(j.zones) })
      .catch(() => { /* liste de secours */ })
    return () => { alive = false }
  }, [langQ])

  // carrousel « En vidéo » : 1 à 5 vidéos, navigation manuelle (pas d'avance
  // automatique — on ne fait pas défiler quelqu'un qui regarde)
  const vidTrack = useRef<HTMLDivElement>(null)
  const [videos, setVideos] = useState<Video[]>(FALLBACK_VIDEOS)
  const [points, setPoints] = useState<MapPoint[]>([])
  const [vidIdx, setVidIdx] = useState(0)
  const [playing, setPlaying] = useState<number | null>(null)

  // offre / chiffres / équipe gérés depuis le CRM (défauts tant que rien n'est enregistré)
  const [content, setContent] = useState<LandingContent>({ offer: null, numbers: null, team: null })
  useEffect(() => {
    let alive = true
    fetch(`${API}/content${langQ}`)
      .then((r) => (r.ok ? r.json() : null))
      .then((j) => { if (alive && j) setContent({ offer: j.offer ?? null, numbers: j.numbers ?? null, team: j.team ?? null }) })
      .catch(() => { /* défauts */ })
    return () => { alive = false }
  }, [langQ])
  const offer = content.offer ?? DEFAULT_OFFER
  const numbers = content.numbers ?? DEFAULT_NUMBERS
  const team = content.team ?? DEFAULT_TEAM
  // une section vidée depuis le CRM disparaît de la page et du menu
  const secVisible: Record<string, boolean> = {
    videos: videos.length > 0, offre: offer.length > 0,
    chiffres: numbers.items.length > 0, equipe: team.length > 0,
  }
  useEffect(() => {
    let alive = true
    // Carte du réseau : magasins ouverts + emplacements en recherche.
    fetch(`${API}/map${langQ}`)
      .then((r) => (r.ok ? r.json() : null))
      .then((j) => { if (alive && j && Array.isArray(j.points)) setPoints(j.points) })
      .catch(() => { /* carte indisponible : on retombe sur les zones publiées */ })
    fetch(`${API}/videos${langQ}`)
      .then((r) => (r.ok ? r.json() : null))
      // migration importée (ready) : le site reflète exactement le back office,
      // même vide ; sinon, liste de secours tant qu'il n'y a rien en base.
      .then((j) => {
        if (!alive || !j || !Array.isArray(j.videos)) return
        if (j.ready || j.videos.length) setVideos(j.videos.slice(0, 5))
      })
      .catch(() => { /* liste de secours */ })
    return () => { alive = false }
  }, [langQ])
  // la rangée est centrée quand toutes les cartes tiennent sans défilement
  const [vidCentered, setVidCentered] = useState(false)
  useEffect(() => {
    const measure = () => {
      const el = vidTrack.current
      setVidCentered(!!el && el.scrollWidth <= el.clientWidth + 4)
    }
    measure()
    const t = setTimeout(measure, 300) // après chargement des polices/vignettes
    window.addEventListener('resize', measure)
    return () => { clearTimeout(t); window.removeEventListener('resize', measure) }
  }, [videos])
  const vidStep = () => {
    const first = vidTrack.current?.firstElementChild as HTMLElement | null
    return first ? first.offsetWidth + 18 : 0
  }
  const vidGo = (i: number) => {
    const t = vidTrack.current, st = vidStep()
    if (t && st) t.scrollTo({ left: (((i % videos.length) + videos.length) % videos.length) * st, behavior: 'smooth' })
  }
  const vidScroll = () => {
    const el = vidTrack.current, st = vidStep()
    if (el && st) setVidIdx(Math.min(videos.length - 1, Math.max(0, Math.round(el.scrollLeft / st))))
  }

  // carrousel « En images » : défilement natif (scroll-snap) + avance auto
  const phTrack = useRef<HTMLDivElement>(null)
  const [photos, setPhotos] = useState<Photo[]>(FALLBACK_PHOTOS)
  const [phIdx, setPhIdx] = useState(0)
  const [phPaused, setPhPaused] = useState(false)
  useEffect(() => {
    let alive = true
    fetch(`${API}/photos${langQ}`)
      .then((r) => (r.ok ? r.json() : null))
      // même règle que les vidéos : le nombre de photos affichées correspond
      // au back office dès que la migration est en place.
      .then((j) => {
        if (!alive || !j || !Array.isArray(j.photos)) return
        if (j.ready || j.photos.length) setPhotos(j.photos)
      })
      .catch(() => { /* liste de secours */ })
    return () => { alive = false }
  }, [langQ])
  /**
   * Révélation au défilement (.la-rev → .in).
   *
   * Balayée à chaque arrivée de contenu, et pas seulement au montage : les
   * sections nourries par l'API (vidéos, photos, carte, contenus éditables)
   * n'existent pas encore quand la page s'affiche. Observées une seule fois,
   * leurs cartes restaient à `opacity: 0` pour toujours — la section « En
   * vidéo » était bien dans la page, simplement invisible.
   */
  const revIO = useRef<IntersectionObserver | null>(null)
  useEffect(() => {
    const r = root.current
    if (!r) return
    if (!revIO.current) {
      revIO.current = new IntersectionObserver(
        (ents) => ents.forEach((x) => {
          if (x.isIntersecting) { x.target.classList.add('in'); revIO.current?.unobserve(x.target) }
        }),
        { threshold: 0.16, rootMargin: '0px 0px -8% 0px' },
      )
    }
    // Ré-observer un élément déjà suivi ne coûte rien : le navigateur ignore.
    r.querySelectorAll('.la-rev:not(.in)').forEach((el) => revIO.current?.observe(el))
  }, [videos, photos, points, zones, content])
  useEffect(() => () => revIO.current?.disconnect(), [])

  const phStep = () => {
    const t = phTrack.current
    const first = t?.firstElementChild as HTMLElement | null
    return first ? first.offsetWidth + 18 : 0
  }
  const phGo = (i: number) => {
    const t = phTrack.current, st = phStep()
    if (t && st) t.scrollTo({ left: (((i % photos.length) + photos.length) % photos.length) * st, behavior: 'smooth' })
  }
  useEffect(() => {
    if (phPaused || photos.length < 2) return
    const t = setInterval(() => {
      const el = phTrack.current, st = phStep()
      if (!el || !st) return
      const cur = Math.round(el.scrollLeft / st)
      phGo(cur + 1 >= photos.length ? 0 : cur + 1)
    }, 4000)
    return () => clearInterval(t)
  }, [phPaused, photos.length])
  const phScroll = () => {
    const el = phTrack.current, st = phStep()
    if (el && st) setPhIdx(Math.min(photos.length - 1, Math.max(0, Math.round(el.scrollLeft / st))))
  }

  // carte OpenStreetMap de la section Implantations — épingles rubis sur fond
  // clair (tuiles CARTO/OSM), un marqueur par emplacement géolocalisé
  const mapEl = useRef<HTMLDivElement>(null)
  const mapRef = useRef<L_.Map | null>(null)
  // Les points du réseau quand le serveur les fournit ; à défaut, les zones
  // publiées — un serveur d'avant cette version n'a pas la route /map.
  const located: MapPoint[] = points.length > 0
    ? points
    : zones.filter((z): z is Zone & { lat: number; lng: number } => z.lat != null && z.lng != null)
      .map((z) => ({ ville: z.name, lieu: '', meta: z.meta, famille: 'recherche' as const, lat: z.lat, lng: z.lng }))
  useEffect(() => {
    const el = mapEl.current
    if (!el || located.length === 0) return
    const map = L_.map(el, { scrollWheelZoom: false, attributionControl: true })
    mapRef.current = map
    L_.tileLayer('https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png', {
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> &copy; <a href="https://carto.com/attributions">CARTO</a>',
      maxZoom: 18,
    }).addTo(map)
    // Une couleur par famille : le réseau ouvert se distingue au premier coup
    // d'œil de ce qui reste à ouvrir — c'est toute la question que se pose un
    // candidat en regardant la carte.
    const TEINTE: Record<MapPoint['famille'], string> = { ouvert: '#1A6629', bientot: '#E38A3C', recherche: RUBY }
    const epingle = (c: string) => L_.divIcon({
      className: 'la-pin',
      html: `<svg width="34" height="34" viewBox="0 0 24 24" fill="${c}" stroke="#FCFBF8" stroke-width="1.2"><path d="M12 2a7.4 7.4 0 0 0-7.4 7.4C4.6 14.9 12 22 12 22s7.4-7.1 7.4-12.6A7.4 7.4 0 0 0 12 2z"/><circle cx="12" cy="9.4" r="2.7" fill="#FCFBF8" stroke="none"/></svg>`,
      iconSize: [34, 34], iconAnchor: [17, 32], popupAnchor: [0, -30],
    })
    located.forEach((z) => {
      const nom = z.lieu ? `${z.ville} — ${z.lieu}` : z.ville
      const el2 = document.createElement('div')
      el2.style.cssText = 'font-family:Gotham,system-ui,sans-serif;min-width:180px'
      el2.innerHTML = `<div style="font-size:13.5px;font-weight:600;color:#232220">${nom}</div>`
        + (z.meta ? `<div style="font-size:11.5px;color:#8A847C;margin-top:2px">${z.meta}</div>` : '')
        + (z.famille === 'ouvert' ? `<div style="font-size:11.5px;color:#1A6629;font-weight:600;margin-top:4px">${L('map.open', 'Magasin ouvert')}</div>` : '')
        + (z.famille === 'bientot' ? `<div style="font-size:11.5px;color:#E38A3C;font-weight:600;margin-top:4px">${L('map.soon', 'Ouverture prochaine')}</div>` : '')
      // On ne postule pas pour un magasin qui tourne déjà : le bouton n'a de
      // sens que sur un emplacement encore à prendre.
      if (z.famille === 'recherche') {
        const btn = document.createElement('button')
        btn.textContent = L('map.choose', 'Choisir cet emplacement')
        btn.style.cssText = `margin-top:9px;background:${RUBY};color:#fff;border:none;border-radius:999px;padding:7px 13px;font-size:11.5px;font-weight:600;cursor:pointer;font-family:inherit`
        btn.onclick = () => { setZoneChoice(nom); document.getElementById('contact')?.scrollIntoView({ behavior: 'smooth' }) }
        el2.appendChild(btn)
      }
      L_.marker([z.lat, z.lng], { icon: epingle(TEINTE[z.famille]) }).addTo(map).bindPopup(el2, { closeButton: false })
    })
    if (located.length === 1) map.setView([located[0].lat, located[0].lng], 11)
    else map.fitBounds(L_.latLngBounds(located.map((z) => [z.lat, z.lng])), { padding: [36, 36] })
    return () => { map.remove(); mapRef.current = null }
  }, [zones, points, lang])

  const nav = (id: string) => (e: React.MouseEvent) => {
    e.preventDefault(); setMenu(false)
    document.getElementById(id)?.scrollIntoView({ behavior: 'smooth' })
  }

  const submit = async (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const f = e.currentTarget
    if (!f.checkValidity()) { f.reportValidity(); return }
    // La langue de la page part avec la demande : elle devient celle de la
    // fiche CRM et de tous les e-mails à venir (accusé de réception compris).
    const data = { ...Object.fromEntries(new FormData(f).entries()), lang, langExplicit }
    setSending(true)
    let acct: Account | null = null
    try {
      const r = await fetch(`${API}/lead`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
      const j = await r.json().catch(() => null)
      if (j && j.account) acct = { email: j.account.email, status: j.account.status || 'pending', portalUrl: j.portalUrl || '/espace-candidat/' }
    } catch { /* show modal anyway */ }
    setAccount(acct); setSending(false); setModal(true); f.reset(); setZoneChoice('')
  }

  const navLinkStyle = (id: string): React.CSSProperties => ({
    position: 'relative', fontSize: '12.5px', letterSpacing: '.02em', textDecoration: 'none',
    transition: 'color .2s', whiteSpace: 'nowrap', padding: '2px 0',
    color: active === id ? RUBY : '#8A847C', fontWeight: active === id ? 600 : 400,
  })

  const eyebrow = (n: string, key: string, fr: string) => (
    <p style={{ fontSize: '11px', letterSpacing: '.24em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 500, margin: '0 0 14px', display: 'flex', alignItems: 'baseline', gap: 12 }}>
      <span style={{ color: RUBY, fontWeight: 600 }}>{n}</span><span>{L(key, fr)}</span>
    </p>
  )

  return (
    <div ref={root} style={{ fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: '#232220', background: '#FCFBF8', WebkitFontSmoothing: 'antialiased' }}>
      {/* HEADER */}
      <header id="la-header" style={{ position: 'sticky', top: 0, zIndex: 60, background: condensed ? 'rgba(252,251,248,.92)' : 'rgba(252,251,248,.72)', backdropFilter: 'blur(12px)', borderBottom: '1px solid ' + (condensed ? 'rgba(35,34,32,.1)' : 'rgba(35,34,32,.06)'), boxShadow: condensed ? '0 6px 24px -14px rgba(35,34,32,.4)' : 'none', transition: 'background .3s ease,box-shadow .3s ease,border-color .3s ease' }}>
        <div className="la-pad" style={{ maxWidth: 1240, margin: '0 auto', padding: '12px 32px', display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 20 }}>
          <a href="#top" onClick={nav('top')} style={{ display: 'flex', alignItems: 'center', textDecoration: 'none', flex: '0 0 auto' }}><img src="img/logo.png" alt="L'Atelier By" style={{ height: 22, width: 'auto', display: 'block' }} /></a>
          <nav className="la-nav-wrap" style={{ display: 'flex', alignItems: 'center', gap: 18 }}>
            {NAV.filter(([id]) => secVisible[id] !== false).map(([id, key, fr]) => (
              <a key={id} className="la-nav" href={'#' + id} onClick={nav(id)} style={navLinkStyle(id)}>
                {L(key, fr)}
                <span style={{ position: 'absolute', left: 0, bottom: -5, height: 2, width: active === id ? '100%' : 0, background: RUBY, borderRadius: 2, transition: 'width .3s ease' }} />
              </a>
            ))}
          </nav>
          <div style={{ display: 'flex', alignItems: 'center', gap: 12, flex: '0 0 auto' }}>
            <div className="la-lang-hd" role="group" aria-label={L('aria.lang', 'Langue')} style={{ display: 'inline-flex', gap: 2, border: '1px solid rgba(35,34,32,.12)', borderRadius: 999, padding: 3 }}>
              {LANGS.map((code) => <LangBtn key={code} on={lang === code} onClick={() => setLang(code)}>{code.toUpperCase()}</LangBtn>)}
            </div>
            <a href="/espace-candidat/" className="la-cta" style={{ display: 'inline-flex', alignItems: 'center', gap: 8, background: RUBY, color: '#fff', borderRadius: 999, padding: '10px 18px', fontSize: '12.5px', fontWeight: 500, letterSpacing: '.02em', textDecoration: 'none', transition: 'filter .25s,gap .3s', whiteSpace: 'nowrap' }}>{L('cta', 'Se connecter')}</a>
            <button className="la-burger" aria-label={L('aria.menu', 'Menu')} onClick={() => setMenu((m) => !m)} style={{ display: 'none', width: 40, height: 40, borderRadius: 10, border: '1px solid rgba(35,34,32,.14)', background: '#fff', cursor: 'pointer', alignItems: 'center', justifyContent: 'center', padding: 0, flex: '0 0 auto' }}>
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#232220" strokeWidth={1.7} strokeLinecap="round"><path d="M4 7h16M4 12h16M4 17h16" /></svg>
            </button>
          </div>
        </div>
        {menu && (
          <div style={{ borderTop: '1px solid rgba(35,34,32,.08)', background: 'rgba(252,251,248,.98)', backdropFilter: 'blur(12px)' }}>
            <div style={{ maxWidth: 1240, margin: '0 auto', padding: '12px 24px 20px', display: 'flex', flexDirection: 'column' }}>
              {[...NAV.filter(([id]) => secVisible[id] !== false), ['contact', 'nav.contact', 'Contact'] as const].map(([id, key, fr]) => (
                <a key={id} href={'#' + id} onClick={nav(id)} style={{ fontSize: '15px', color: '#8A847C', textDecoration: 'none', padding: '12px 4px', borderBottom: '1px solid rgba(35,34,32,.06)' }}>{L(key, fr)}</a>
              ))}
              <div style={{ display: 'inline-flex', gap: 2, border: '1px solid rgba(35,34,32,.12)', borderRadius: 999, padding: 3, marginTop: 16, alignSelf: 'flex-start' }}>
                {LANGS.map((code) => <LangBtn key={code} on={lang === code} onClick={() => setLang(code)} big>{code.toUpperCase()}</LangBtn>)}
              </div>
            </div>
          </div>
        )}
      </header>

      {/* HERO */}
      <section id="top" style={{ position: 'relative', overflow: 'hidden' }}>
        <div id="la-hero-end" style={{ position: 'absolute', left: 0, bottom: 0, width: 1, height: 1, pointerEvents: 'none' }} />
        <img src="img/swirl.svg" alt="" aria-hidden style={{ position: 'absolute', top: -40, right: -60, width: 340, opacity: 0.06, pointerEvents: 'none' }} />
        <div className="la-pad la-2col" style={{ maxWidth: 1180, margin: '0 auto', padding: '76px 32px 68px', display: 'grid', gridTemplateColumns: '1.12fr .88fr', gap: 56, alignItems: 'center' }}>
          <div className="la-rev in">
            <p style={{ fontSize: '11px', letterSpacing: '.24em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 500, margin: '0 0 20px', display: 'flex', alignItems: 'baseline', gap: 11 }}>
              <span style={{ color: RUBY, fontWeight: 600 }}>Franchise</span><span style={{ width: 26, height: 1, background: 'rgba(35,34,32,.25)' }} /><span>{L('hero.kicker', 'Belgique · depuis 2004')}</span>
            </p>
            <h1 className="la-hero-h" style={{ fontWeight: 400, fontSize: 'clamp(34px,4.6vw,54px)', lineHeight: 1.06, letterSpacing: '-.025em', margin: '0 0 22px', maxWidth: '15ch' }}>
              {L('hero.title.a', 'Rejoindre les franchises')} <span style={{ color: RUBY }}>{L('hero.title.b', 'Atelier By')}</span>
            </h1>
            <p style={{ fontSize: '17px', lineHeight: 1.62, color: '#5C5950', margin: '0 0 30px', maxWidth: '52ch' }}>{L('hero.lede', 'Enseigne belge de boulangerie sucré-salé fondée en 2004, développée en franchise depuis 2021 — et accessible sans aucune expérience en boulangerie.')}</p>
            <div style={{ display: 'inline-flex', flexDirection: 'column', gap: 6, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderLeft: '3px solid ' + RUBY, borderRadius: 12, padding: '16px 22px', margin: '0 0 30px' }}>
              <span style={{ fontSize: '16.5px', fontWeight: 500, color: '#232220', letterSpacing: '-.01em' }}>{L('hero.hook', "Démarrez votre boutique dès 15 000 € d'apport")}<span style={{ color: RUBY }}>*</span></span>
              <span style={{ fontSize: '12px', color: '#8A847C' }}>{L('hero.hooknote', '*sous conditions, selon dossier')}</span>
            </div>
            <div style={{ display: 'flex', alignItems: 'center', gap: 18, flexWrap: 'wrap' }}>
              <a href="#contact" onClick={nav('contact')} className="la-cta" style={ctaStyle}>{L('cta.contact', 'Contactez-nous')}<Arrow /></a>
              <a href="#offre" onClick={nav('offre')} style={{ fontSize: '14px', color: '#8A847C', textDecoration: 'none', borderBottom: '1px solid rgba(35,34,32,.18)', paddingBottom: 2 }}>{L('hero.discover', "Découvrir l'offre")}</a>
            </div>
          </div>
          <div className="la-hero-art la-rev in" style={{ position: 'relative', minHeight: 420 }}>
            <div style={{ width: '100%', height: '100%', minHeight: 420, borderRadius: 18, overflow: 'hidden', boxShadow: '0 34px 70px -40px rgba(35,34,32,.5)', background: 'linear-gradient(150deg,#F6E7D6,#Eddfce)', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
              <img src="img/bread-1.png" alt="Boutique L'Atelier By" style={{ width: '68%', height: 'auto', filter: 'drop-shadow(0 20px 40px rgba(35,34,32,.25))' }} />
            </div>
          </div>
        </div>
      </section>

      {/* 01 · RÉSEAU */}
      <section id="reseau" style={{ padding: '64px 0', borderTop: '1px solid rgba(35,34,32,.08)', background: '#F7F2EA' }}>
        <div className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '0 32px' }}>
          <div className="la-rev" style={{ maxWidth: '60ch' }}>
            {eyebrow('01', 'reseau.eyebrow', 'Notre réseau')}
            <h2 style={h2Style}>{L('reseau.title', '4 boutiques en Wallonie et Brabant')}</h2>
            <p style={ledeStyle}>{L('reseau.lede', 'De Halle à Sombreffe, nos boutiques sont alimentées chaque jour par nos ateliers de production : un atelier central et plusieurs franchisés producteurs. Un maillage régional, une production maîtrisée en interne.')}</p>
          </div>
          <div className="la-rev" style={{ margin: '38px 0 34px', background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 20, padding: '34px 30px', overflow: 'hidden' }}>
            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'center', flexWrap: 'wrap', gap: '14px 26px' }}>
              <div style={{ display: 'flex', flexDirection: 'column', alignItems: 'center', gap: 10, margin: '0 8px' }}>
                <div style={{ width: 96, height: 96, borderRadius: '50%', background: RUBY, display: 'flex', alignItems: 'center', justifyContent: 'center', boxShadow: '0 18px 40px -16px rgba(141,29,44,.6)' }}>
                  <svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="#F2C9A0" strokeWidth={1.4} strokeLinecap="round" strokeLinejoin="round"><path d="M4 9l1.5-4h13L20 9M4 9v10h16V9M4 9h16" /><path d="M9 19v-6h6v6" /></svg>
                </div>
                <div style={{ textAlign: 'center' }}><div style={{ fontSize: '13px', fontWeight: 600 }}>{L('reseau.prodname', 'Nos ateliers de production')}</div><div style={{ fontSize: '11px', color: '#8A847C' }}>{L('reseau.prod', 'Atelier central + franchisés producteurs')}</div></div>
              </div>
            </div>
            <div style={{ textAlign: 'center', marginTop: 16 }}><span style={{ fontSize: 'clamp(16px,2vw,20px)', fontWeight: 400, color: '#232220', letterSpacing: '-.01em', maxWidth: '40ch', lineHeight: 1.4, display: 'inline-block' }}>{L('reseau.key', '« Un modèle éprouvé, réplicable, avec une production 100 % maîtrisée en interne. »')}</span></div>
          </div>
          <div className="la-shops la-rev" style={{ display: 'grid', gridTemplateColumns: 'repeat(3,1fr)', gap: 16 }}>
            {SHOPS.map(([name, provKey, provFr, year, img, bg, w]) => (
              <a key={name} href="#contact" onClick={nav('contact')} className="la-shop" style={{ textDecoration: 'none', color: 'inherit', background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, overflow: 'hidden', transition: 'transform .3s', display: 'block' }}>
                <div style={{ height: 132, background: bg as string, display: 'flex', alignItems: 'center', justifyContent: 'center', overflow: 'hidden' }}><img className="la-shop-img" src={`img/${img}`} alt="" style={{ width: w as number, height: 'auto', transition: 'transform .4s' }} /></div>
                <div style={{ padding: '14px 16px' }}>
                  <div style={{ fontSize: '15px', fontWeight: 600, letterSpacing: '-.01em' }}>{name}</div>
                  <div style={{ fontSize: '12px', color: '#8A847C', marginTop: 2 }}>{L(provKey, provFr)} · {L('shops.since', 'depuis')} {year}</div>
                </div>
              </a>
            ))}
          </div>
        </div>
      </section>

      {/* 02 · PHOTOS — masquée si le back office n'affiche aucune photo */}
      {photos.length > 0 && (
      <section id="photos" style={{ padding: '64px 0', borderTop: '1px solid rgba(35,34,32,.08)' }}
        onMouseEnter={() => setPhPaused(true)} onMouseLeave={() => setPhPaused(false)}
        onTouchStart={() => setPhPaused(true)} onTouchEnd={() => setPhPaused(false)}>
        <div className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '0 32px' }}>
          <div className="la-rev la-phhead" style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 24 }}>
            <div style={{ maxWidth: '60ch' }}>
              {eyebrow('02', 'photos.eyebrow', 'En images')}
              <h2 style={h2Style}>{L('photos.title', 'La vie du réseau, en grand')}</h2>
              <p style={ledeStyle}>{L('photos.lede', 'Boutiques, vitrines et savoir-faire : un aperçu du quotidien. Le carrousel défile tout seul — naviguez à la flèche, ou du doigt sur mobile.')}</p>
            </div>
            {photos.length > 1 && (
              <div style={{ display: 'flex', gap: 10, flex: '0 0 auto', paddingBottom: 6 }}>
                <button className="la-pharrow" aria-label={L('photos.prev', 'Photo précédente')} onClick={() => phGo(phIdx - 1)} style={{ width: 46, height: 46, borderRadius: '50%', border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#232220', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center', transition: 'background .2s,color .2s,border-color .2s' }}>
                  <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.8} strokeLinecap="round" strokeLinejoin="round"><path d="M19 12H5M11 19l-7-7 7-7" /></svg>
                </button>
                <button className="la-pharrow" aria-label={L('photos.next', 'Photo suivante')} onClick={() => phGo(phIdx + 1)} style={{ width: 46, height: 46, borderRadius: '50%', border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#232220', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center', transition: 'background .2s,color .2s,border-color .2s' }}>
                  <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.8} strokeLinecap="round" strokeLinejoin="round"><path d="M5 12h14M13 5l7 7-7 7" /></svg>
                </button>
              </div>
            )}
          </div>
          <div ref={phTrack} onScroll={phScroll} className="la-rev la-phtrack" style={{ display: 'flex', gap: 18, marginTop: 34, overflowX: 'auto', scrollSnapType: 'x mandatory', WebkitOverflowScrolling: 'touch' }}>
            {photos.map((ph, i) => {
              const title = pick(lang, ph.fr, ph.nl, ph.en)
              const sub = pick(lang, ph.sfr, ph.snl, ph.sen)
              const cover = !ph.w || /^(https?:)?\//.test(ph.src)   // photo plein cadre (téléversée)
              return (
                <figure key={`${ph.src}-${i}`} className="la-phslide" style={{ margin: 0, scrollSnapAlign: 'start' }}>
                  <div style={{ position: 'relative', height: 'clamp(240px,34vw,330px)', borderRadius: 18, border: '1px solid rgba(35,34,32,.1)', background: ph.tint || '#F1E3D0', overflow: 'hidden', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                    <img src={ph.src} alt={title} style={cover
                      ? { position: 'absolute', inset: 0, width: '100%', height: '100%', objectFit: 'cover' }
                      : { width: ph.w, maxWidth: 420, filter: 'drop-shadow(0 18px 28px rgba(60,40,20,.28))' }} />
                    <figcaption style={{ position: 'absolute', left: 0, right: 0, bottom: 0, padding: '26px 16px 12px', background: 'linear-gradient(to top, rgba(28,20,12,.55) 30%, rgba(28,20,12,0))', color: '#fff' }}>
                      <b style={{ display: 'block', fontSize: '14px', fontWeight: 600, letterSpacing: '.01em' }}>{title}</b>
                      <span style={{ fontSize: '11.5px', opacity: 0.85 }}>{sub}</span>
                    </figcaption>
                  </div>
                </figure>
              )
            })}
          </div>
          {photos.length > 1 && (
            <div style={{ display: 'flex', gap: 7, justifyContent: 'center', marginTop: 24, alignItems: 'center' }}>
              {photos.map((ph, i) => (
                <button key={`${ph.src}-${i}`} aria-label={`${i + 1}/${photos.length}`} onClick={() => phGo(i)} style={{ width: phIdx === i ? 22 : 7, height: 7, borderRadius: 999, border: 'none', padding: 0, cursor: 'pointer', background: phIdx === i ? RUBY : '#D8D3CA', transition: 'width .3s,background .3s' }} />
              ))}
            </div>
          )}
          {photos.length > 1 && <p style={{ textAlign: 'center', fontSize: '11.5px', color: '#B8B2A8', margin: '12px 0 0' }}>{L('photos.auto', 'Défilement automatique · en pause au survol')}</p>}
        </div>
      </section>
      )}

      {/* 03 · OFFRE — éditable depuis le CRM ; masquée si vidée */}
      {offer.length > 0 && (
      <section id="offre" style={{ padding: '70px 0', borderTop: '1px solid rgba(35,34,32,.08)' }}>
        <div className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '0 32px' }}>
          <div className="la-rev" style={{ maxWidth: '60ch', marginBottom: 34 }}>
            {eyebrow('03', 'offre.eyebrow', 'Ce que nous offrons')}
            <h2 style={h2Style}>{L('offre.title', "Un accompagnement complet, du premier contact à l'ouverture")}</h2>
            <p style={ledeStyle}>{L('offre.lede', "Tout ce dont vous avez besoin pour lancer et piloter votre boutique — la production, les outils, le financement et l'humain.")}</p>
          </div>
          <div className="la-offer" style={{ display: 'grid', gridTemplateColumns: 'repeat(3,1fr)', gap: 16 }}>
            {offer.map((c, i) => {
              const t = pick(lang, c.t, c.tNl, c.tEn)
              const b = pick(lang, c.b, c.bNl, c.bEn)
              if (c.accent) {
                const lab = c.label === undefined ? undefined : pick(lang, c.label, c.labelNl, c.labelEn)
                return (
                  <div key={`${c.t}-${i}`} className="la-card la-rev span2" style={{ background: RUBY, color: '#fff', border: '1px solid ' + RUBY, borderRadius: 16, padding: '26px 24px', transition: 'transform .3s', gridColumn: 'span 2', position: 'relative', overflow: 'hidden' }}>
                    <img src="img/loops-a.svg" alt="" style={{ position: 'absolute', right: -30, bottom: -30, width: 180, opacity: 0.12 }} />
                    <div style={{ width: 44, height: 44, borderRadius: 12, background: 'rgba(242,201,160,.2)', display: 'flex', alignItems: 'center', justifyContent: 'center', marginBottom: 18 }}><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#F2C9A0" strokeWidth={1.6} strokeLinecap="round" strokeLinejoin="round"><line x1="12" y1="1" x2="12" y2="23" /><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6" /></svg></div>
                    {lab && <div style={{ display: 'inline-block', fontSize: '10px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#F2C9A0', fontWeight: 600, marginBottom: 8 }}>{lab}</div>}
                    <h3 style={{ fontWeight: 600, fontSize: '19px', letterSpacing: '-.01em', margin: '0 0 8px', maxWidth: '24ch' }}>{t}</h3>
                    <p style={{ fontSize: '14.5px', lineHeight: 1.6, color: 'rgba(255,255,255,.85)', margin: 0, maxWidth: '52ch' }}>{b}</p>
                  </div>
                )
              }
              return <OfferCard key={`${c.t}-${i}`} icon={OFFER_ICONS[i % OFFER_ICONS.length]} t={t} b={b} />
            })}
          </div>
          <div className="la-rev" style={{ display: 'flex', alignItems: 'center', justifyContent: 'center', gap: 18, flexWrap: 'wrap', marginTop: 38 }}>
            <span style={{ fontSize: '15px', color: '#5C5950' }}>{L('cta.line1', "Envie d'en savoir plus sur notre modèle ?")}</span>
            <a href="#contact" onClick={nav('contact')} className="la-cta" style={{ ...ctaStyle, padding: '14px 26px' }}>{L('cta.contact', 'Contactez-nous')}<Arrow /></a>
          </div>
        </div>
      </section>
      )}

      {/* 03 · VIDÉOS — masquée si le back office n'affiche aucune vidéo */}
      {videos.length > 0 && (
      <section id="videos" style={{ padding: '64px 0', borderTop: '1px solid rgba(35,34,32,.08)', background: '#F7F2EA' }}>
        <div className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '0 32px' }}>
          <div className="la-rev" style={{ maxWidth: '60ch', marginBottom: 30 }}>
            {eyebrow('04', 'videos.eyebrow', 'En vidéo')}
            <h2 style={h2Style}>{L('videos.title', 'Le réseau, raconté par ceux qui le vivent')}</h2>
            <p style={ledeStyle}>{L('videos.lede', 'Immersion en boutique, parcours de franchisés, coulisses de la production.')}</p>
          </div>
          {videos.length > 2 && (
            <div className="la-rev" style={{ display: 'flex', gap: 10, justifyContent: 'flex-end', marginBottom: 16 }}>
              <button className="la-pharrow" aria-label={L('videos.prev', 'Vidéo précédente')} onClick={() => vidGo(vidIdx - 1)} style={{ width: 46, height: 46, borderRadius: '50%', border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#232220', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center', transition: 'background .2s,color .2s,border-color .2s' }}>
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.8} strokeLinecap="round" strokeLinejoin="round"><path d="M19 12H5M11 19l-7-7 7-7" /></svg>
              </button>
              <button className="la-pharrow" aria-label={L('videos.next', 'Vidéo suivante')} onClick={() => vidGo(vidIdx + 1)} style={{ width: 46, height: 46, borderRadius: '50%', border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#232220', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center', transition: 'background .2s,color .2s,border-color .2s' }}>
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.8} strokeLinecap="round" strokeLinejoin="round"><path d="M5 12h14M13 5l7 7-7 7" /></svg>
              </button>
            </div>
          )}
          <div ref={vidTrack} onScroll={vidScroll} className="la-rev la-phtrack" style={{ display: 'flex', gap: 18, overflowX: 'auto', scrollSnapType: 'x mandatory', WebkitOverflowScrolling: 'touch', justifyContent: vidCentered ? 'center' : 'flex-start' }}>
            {videos.map((v, i) => {
              const title = pick(lang, v.fr, v.nl, v.en)
              const sub = pick(lang, v.sfr, v.snl, v.sen)
              const thumb = v.url ? videoThumb(v.url) : null
              const emb = playing === i && v.url ? embedUrl(v.url) : null
              // vidéo verticale : case « Portrait » du CRM, ou lien YouTube Shorts
              const port = !!v.portrait || /\/shorts\//.test(v.url)
              // en portrait, la vignette verticale de YouTube (oardefault) remplit la
              // carte ; la 4:3 classique reste en dessous au cas où elle n'existe pas
              const yt = v.url ? ytId(v.url) : null
              return (
                <figure key={`${v.url}-${i}`} className={port ? 'la-vidslide la-vidslide-portrait' : 'la-vidslide'} style={{ margin: 0, scrollSnapAlign: 'start' }}>
                  <div className={v.url ? 'la-vid' : undefined} onClick={() => {
                    if (!v.url || playing === i) return
                    // lecteur intégré (YouTube, Vimeo, Drive, Dailymotion, Dropbox, fichier) ;
                    // en tout dernier recours, le lien s'ouvre dans un onglet
                    const inline = !!embedUrl(v.url) || !!fileVideoUrl(v.url)
                    if (inline) { setPlaying(i); vidGo(i) } else window.open(v.url, '_blank', 'noopener')
                  }} style={{ position: 'relative', aspectRatio: port ? '9/16' : '16/9', borderRadius: 14, overflow: 'hidden', background: yt || thumb ? '#000' : VID_BGS[i % VID_BGS.length], border: '1px solid rgba(35,34,32,.1)', display: 'flex', alignItems: 'center', justifyContent: 'center', cursor: v.url ? 'pointer' : 'default' }}>
                    {yt && playing !== i && (
                      // vignette en <img> (object-fit: cover) : remplissage centré garanti ;
                      // portrait = vignette verticale, remplacée par la classique si absente
                      // (le substitut gris 120 px de YouTube est écarté via naturalWidth)
                      <img src={`https://img.youtube.com/vi/${yt}/${port ? 'oardefault' : 'hqdefault'}.jpg`} alt=""
                        onLoad={(e) => { const el = e.currentTarget; if (el.naturalWidth <= 120 && !el.dataset.fb) { el.dataset.fb = '1'; el.src = `https://img.youtube.com/vi/${yt}/hqdefault.jpg` } }}
                        onError={(e) => { const el = e.currentTarget; if (!el.dataset.fb) { el.dataset.fb = '1'; el.src = `https://img.youtube.com/vi/${yt}/hqdefault.jpg` } else el.style.display = 'none' }}
                        style={{ position: 'absolute', inset: 0, width: '100%', height: '100%', objectFit: 'cover' }} />
                    )}
                    {playing === i && v.url ? (
                      emb
                        ? <iframe src={emb} title={title} allow="autoplay; fullscreen; picture-in-picture" allowFullScreen style={{ position: 'absolute', inset: 0, width: '100%', height: '100%', border: 0 }} />
                        : <video src={fileVideoUrl(v.url) || v.url} controls autoPlay style={{ position: 'absolute', inset: 0, width: '100%', height: '100%', background: '#000' }} />
                    ) : (
                      <>
                        <div className="la-play" style={{ width: 56, height: 56, borderRadius: '50%', background: 'rgba(255,255,255,.92)', color: RUBY, display: 'flex', alignItems: 'center', justifyContent: 'center', transition: 'transform .3s,background .3s,color .3s', opacity: v.url ? 1 : 0.55, position: 'relative' }}><svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z" /></svg></div>
                        {!v.url && <span style={{ position: 'absolute', bottom: 10, right: 12, fontSize: '11px', fontWeight: 600, letterSpacing: '.06em', textTransform: 'uppercase', color: 'rgba(255,255,255,.75)' }}>{L('videos.soon', 'Bientôt')}</span>}
                      </>
                    )}
                  </div>
                  <figcaption style={{ marginTop: 11 }}>
                    <div style={{ fontSize: '14px', fontWeight: 600, color: '#232220' }}>{title}</div>
                    <div style={{ fontSize: '12px', color: '#8A847C' }}>{sub}</div>
                  </figcaption>
                </figure>
              )
            })}
          </div>
          {videos.length > 2 && (
            <div style={{ display: 'flex', gap: 7, justifyContent: 'center', marginTop: 22, alignItems: 'center' }}>
              {videos.map((v, i) => (
                <button key={`${v.url}-${i}`} aria-label={`${i + 1}/${videos.length}`} onClick={() => vidGo(i)} style={{ width: vidIdx === i ? 22 : 7, height: 7, borderRadius: 999, border: 'none', padding: 0, cursor: 'pointer', background: vidIdx === i ? RUBY : '#D8D3CA', transition: 'width .3s,background .3s' }} />
              ))}
            </div>
          )}
        </div>
      </section>
      )}

      {/* TÉMOIGNAGE */}
      <section id="temoignages" style={{ padding: '60px 0', borderTop: '1px solid rgba(35,34,32,.08)' }}>
        <div className="la-pad" style={{ maxWidth: 1080, margin: '0 auto', padding: '0 32px' }}>
          <p className="la-rev" style={{ fontSize: '11px', letterSpacing: '.24em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 500, margin: '0 0 20px' }}>{L('temoin.eyebrow', "Elles & ils l'ont fait")}</p>
          <div className="la-rev">
            <div style={{ background: '#F7EFE6', border: '1px solid rgba(141,29,44,.14)', borderRadius: 18, padding: '34px 36px', display: 'flex', gap: 26, alignItems: 'flex-start', flexWrap: 'wrap' }}>
              <svg width="36" height="36" viewBox="0 0 24 24" fill={RUBY} style={{ opacity: 0.5, flex: '0 0 auto' }}><path d="M7 7h4v4a4 4 0 0 1-4 4V7zm8 0h4v4a4 4 0 0 1-4 4V7z" /></svg>
              <div style={{ flex: 1, minWidth: 260 }}>
                <p style={{ fontWeight: 400, fontSize: 'clamp(19px,2.3vw,25px)', lineHeight: 1.45, letterSpacing: '-.01em', color: '#232220', margin: '0 0 18px', maxWidth: '44ch' }}>{L('equipe.quote', "« On m'a accompagnée à chaque étape. Je ne suis pas boulangère, et pourtant j'ai ouvert ma boutique sereinement. »")}</p>
                <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}><div style={{ width: 44, height: 44, borderRadius: '50%', background: RUBY, color: '#F2C9A0', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '15px', fontWeight: 600 }}>H</div><div><div style={{ fontSize: '14.5px', fontWeight: 600 }}>Harmonie</div><div style={{ fontSize: '12.5px', color: '#8A847C' }}>{L('equipe.qrole', 'Franchisée à Sombreffe')}</div></div></div>
              </div>
            </div>
          </div>
        </div>
      </section>

      {/* 04 · CHIFFRES (dark) — éditable depuis le CRM ; masquée si vidée */}
      {numbers.items.length > 0 && (
      <section id="chiffres" style={{ padding: '72px 0', background: '#232220', color: '#fff', position: 'relative', overflow: 'hidden' }}>
        <img src="img/sprig.svg" alt="" style={{ position: 'absolute', top: 24, right: 30, width: 120, opacity: 0.1 }} />
        <div className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '0 32px', position: 'relative' }}>
          <div className="la-rev" style={{ textAlign: 'center', marginBottom: 44 }}>
            <p style={{ fontSize: '11px', letterSpacing: '.24em', textTransform: 'uppercase', color: '#F2C9A0', fontWeight: 500, margin: '0 0 12px' }}>{L('chiffres.eyebrow', 'Chiffres clés')}</p>
            <h2 style={{ fontWeight: 400, fontSize: 'clamp(24px,3vw,34px)', lineHeight: 1.15, letterSpacing: '-.02em', margin: '0 auto', maxWidth: '24ch' }}>{L('chiffres.title', 'Un modèle qui a fait ses preuves')}</h2>
          </div>
          <div className="la-nums" style={{ display: 'grid', gridTemplateColumns: `repeat(${Math.min(Math.max(numbers.items.length, 1), 4)},1fr)`, gap: 20 }}>
            {numbers.items.map((n, i) => (
              <Num key={`${n.label}-${i}`} target={n.value} suffix={pick(lang, n.suffix, n.suffixNl, n.suffixEn)}
                label={pick(lang, n.label, n.labelNl, n.labelEn)} first={i === 0}
                accent={numbers.items.length > 1 && i === numbers.items.length - 1} />
            ))}
          </div>
          {pick(lang, numbers.note, numbers.noteNl, numbers.noteEn) !== '' && (
            <p style={{ textAlign: 'center', fontSize: '12px', color: 'rgba(255,255,255,.5)', margin: '30px auto 0', maxWidth: '60ch', lineHeight: 1.6 }}>{pick(lang, numbers.note, numbers.noteNl, numbers.noteEn)}</p>
          )}
        </div>
      </section>
      )}

      {/* 05 · ÉQUIPE — éditable depuis le CRM ; masquée si vidée */}
      {team.length > 0 && (
      <section id="equipe" style={{ padding: '70px 0', borderTop: '1px solid rgba(35,34,32,.08)' }}>
        <div className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '0 32px' }}>
          <div className="la-rev" style={{ maxWidth: '60ch', marginBottom: 34 }}>
            {eyebrow('05', 'equipe.eyebrow', "L'équipe")}
            <h2 style={h2Style}>{L('equipe.title', 'Des personnes réelles derrière chaque étape')}</h2>
            <p style={ledeStyle}>{L('equipe.lede', 'De la direction à la production, une équipe qui vous accompagne à chaque instant de votre projet.')}</p>
          </div>
          {team.map((g, gi) => (
            <TeamRow key={`${g.label}-${gi}`} label={pick(lang, g.label, g.labelNl, g.labelEn)} last={gi === team.length - 1}
              members={g.members.map((m, mi) => {
                // couleurs de la charte, attribuées par position : le premier visage
                // en rubis, le dernier du dernier groupe en sombre, les autres en crème
                const [bg, fg] = gi === 0 && mi === 0 ? [RUBY, '#F2C9A0']
                  : gi === team.length - 1 && mi === g.members.length - 1 && team.length > 1 ? ['#232220', '#F2C9A0']
                  : ['#EFE1D2', RUBY]
                return [m.avatar || m.name.split(/\s+/).map((w) => w[0] || '').join('').slice(0, 2).toUpperCase(), m.name, pick(lang, m.role, m.roleNl, m.roleEn), bg, fg, m.photo || ''] as const
              })} />
          ))}
        </div>
      </section>
      )}

      {/* 06 · PARCOURS */}
      <section id="parcours" style={{ padding: '70px 0', borderTop: '1px solid rgba(35,34,32,.08)', background: '#F7F2EA' }}>
        <div className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '0 32px' }}>
          <div className="la-rev" style={{ maxWidth: '60ch', marginBottom: 40 }}>
            {eyebrow('06', 'parcours.eyebrow', 'Le parcours de lancement')}
            <h2 style={h2Style}>{L('parcours.title', "Dix étapes, de la découverte à l'ouverture")}</h2>
            <p style={ledeStyle}>{L('parcours.lede', 'Un chemin clair et balisé — vous savez toujours où vous en êtes et ce qui vient ensuite.')}</p>
          </div>
          <div style={{ position: 'relative', maxWidth: 820, margin: '0 auto' }}>
            <div style={{ position: 'absolute', left: 23, top: 14, bottom: 14, width: 2, background: 'rgba(141,29,44,.18)' }} />
            <div style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
              {[1, 2, 3, 4, 5, 6, 7, 8, 9, 10].map((n) => {
                const last = n === 10
                return (
                  <div key={n} className="la-rev" style={{ display: 'flex', gap: 22, alignItems: 'flex-start', padding: '12px 0' }}>
                    <div style={{ width: 48, height: 48, borderRadius: '50%', background: last ? RUBY : '#fff', border: '2px solid ' + RUBY, color: last ? '#F2C9A0' : RUBY, display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '16px', fontWeight: 600, flex: '0 0 auto', position: 'relative', zIndex: 2 }}>
                      {last ? <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round"><path d="M4 9l1.5-4h13L20 9M4 9v10h16V9M4 9h16" /><path d="M9 19v-6h6v6" /></svg> : n}
                    </div>
                    <div style={{ paddingTop: 4 }}>
                      <div style={{ fontSize: '16px', fontWeight: 600, letterSpacing: '-.01em', color: last ? RUBY : '#232220' }}>{L(`parcours.s${n}`, PARCOURS_FR[n - 1][0])}</div>
                      <div style={{ fontSize: '14px', color: '#7A756C', lineHeight: 1.55, marginTop: 3, maxWidth: '60ch' }}>{L(`parcours.s${n}b`, PARCOURS_FR[n - 1][1])}</div>
                    </div>
                  </div>
                )
              })}
            </div>
          </div>
          <div className="la-rev" style={{ display: 'flex', alignItems: 'center', justifyContent: 'center', gap: 18, flexWrap: 'wrap', marginTop: 34 }}>
            <span style={{ fontSize: '15px', color: '#5C5950' }}>{L('cta.line2', 'Prêt à démarrer votre parcours ?')}</span>
            <a href="#contact" onClick={nav('contact')} className="la-cta" style={{ ...ctaStyle, padding: '14px 26px' }}>{L('cta.contact', 'Contactez-nous')}<Arrow /></a>
          </div>
        </div>
      </section>

      {/* 07 · PROFIL */}
      <section id="profil" style={{ padding: '70px 0', borderTop: '1px solid rgba(35,34,32,.08)' }}>
        <div className="la-pad la-2col" style={{ maxWidth: 1180, margin: '0 auto', padding: '0 32px', display: 'grid', gridTemplateColumns: '.9fr 1.1fr', gap: 48, alignItems: 'start' }}>
          <div className="la-rev">
            {eyebrow('07', 'profil.eyebrow', 'Profil recherché')}
            <h2 style={{ ...h2Style, maxWidth: '16ch' }}>{L('profil.title', 'Et si c\'était vous ?')}</h2>
            <p style={{ ...ledeStyle, marginBottom: 24, maxWidth: '46ch' }}>{L('profil.lede', 'Nous cherchons avant tout des personnalités. Voici ce qui compte vraiment pour réussir avec L\'Atelier By.')}</p>
            <div style={{ background: RUBY, color: '#fff', borderRadius: 16, padding: '24px 26px', position: 'relative', overflow: 'hidden' }}>
              <img src="img/swirl.svg" alt="" style={{ position: 'absolute', right: -24, bottom: -24, width: 150, opacity: 0.12 }} />
              <div style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#F2C9A0', fontWeight: 600, marginBottom: 10 }}>{L('profil.hl', 'Bonne nouvelle')}</div>
              <p style={{ fontSize: '16.5px', lineHeight: 1.5, margin: 0, fontWeight: 500, maxWidth: '34ch' }}>{L('profil.hlbody', "Aucune formation en boulangerie n'est nécessaire — nous vous formons. Ne pas être boulanger est même un avantage.")}</p>
            </div>
          </div>
          <div className="la-rev la-chips" style={{ display: 'flex', flexWrap: 'wrap', gap: 12, paddingTop: 8 }}>
            {[['profil.p1', 'Motivé et rayonnant'], ['profil.p2', 'Autonome'], ['profil.p3', 'Investi dans un projet stimulant'], ['profil.p4', 'Courageux'], ['profil.p5', "Sensible au détail et aux normes d'hygiène"], ['profil.p6', 'Capable de gérer une petite équipe']].map(([k, fr]) => (
              <span key={k} style={{ display: 'inline-flex', alignItems: 'center', gap: 9, background: '#fff', border: '1px solid rgba(35,34,32,.12)', borderRadius: 999, padding: '12px 20px', fontSize: '14.5px' }}><span style={{ width: 6, height: 6, borderRadius: '50%', background: RUBY }} />{L(k, fr)}</span>
            ))}
            <span style={{ display: 'inline-flex', alignItems: 'center', gap: 9, background: '#F7EFE6', border: '1px solid rgba(141,29,44,.18)', borderRadius: 999, padding: '12px 20px', fontSize: '14.5px' }}>{L('profil.p7', 'Expérience commerciale')}<span style={{ fontSize: '11px', color: '#8A847C', textTransform: 'uppercase', letterSpacing: '.08em' }}>{L('profil.p7t', 'Atout')}</span></span>
            <span style={{ display: 'inline-flex', alignItems: 'center', gap: 9, background: '#232220', color: '#fff', border: '1px solid #232220', borderRadius: 999, padding: '12px 20px', fontSize: '14.5px' }}><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#F2C9A0" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round"><path d="M5 13l4 4L19 7" /></svg>{L('profil.p8', 'Certificat de gestion')}<span style={{ fontSize: '11px', color: '#F2C9A0', textTransform: 'uppercase', letterSpacing: '.08em' }}>{L('profil.p8t', 'Requis')}</span></span>
          </div>
        </div>
      </section>

      {/* 08 · ZONES */}
      <section id="zones" style={{ padding: '64px 0', borderTop: '1px solid rgba(35,34,32,.08)', background: '#F7F2EA' }}>
        <div className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '0 32px' }}>
          <div className="la-rev" style={{ maxWidth: '60ch', marginBottom: 30 }}>
            {eyebrow('08', 'zones.eyebrow', "Opportunités d'implantation")}
            <h2 style={h2Style}>{L('zones.title', 'Des zones disponibles, partout en Belgique')}</h2>
            <p style={ledeStyle}>{L('zones.lede', 'Nous étudions les implantations dans toute la Wallonie, le Brabant et la Flandre. Voici les emplacements ouverts aujourd’hui — dites-nous le vôtre.')}</p>
          </div>
          <div className="la-2col" style={{ display: 'grid', gridTemplateColumns: '1.1fr .9fr', gap: 20, alignItems: 'stretch' }}>
            <div className="la-rev" style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, padding: 12, position: 'relative', overflow: 'hidden', minHeight: 300, display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
              {located.length > 0 ? (
                <>
                  <div ref={mapEl} className="la-map" style={{ position: 'absolute', inset: 12, borderRadius: 12, overflow: 'hidden', zIndex: 0 }} />
                  {/* Sans légende, trois couleurs d'épingle ne veulent rien
                      dire. Elle ne montre que les familles réellement posées
                      sur la carte — une entrée pour zéro point égare. */}
                  {points.length > 0 && (
                    <div style={{ position: 'absolute', left: 22, bottom: 22, zIndex: 400, background: 'rgba(252,251,248,.94)', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '9px 12px', display: 'flex', flexDirection: 'column', gap: 5, boxShadow: '0 2px 10px rgba(28,25,22,.10)' }}>
                      {([
                        ['ouvert', '#1A6629', L('map.open', 'Magasin ouvert')],
                        ['bientot', '#E38A3C', L('map.soon', 'Ouverture prochaine')],
                        ['recherche', RUBY, L('map.search', 'Emplacement recherché')],
                      ] as const).filter(([f]) => points.some((p) => p.famille === f)).map(([f, c, texte]) => (
                        <span key={f} style={{ display: 'inline-flex', alignItems: 'center', gap: 7, fontSize: 11.5, color: '#3A3833', whiteSpace: 'nowrap' }}>
                          <span style={{ width: 9, height: 9, borderRadius: '50%', background: c, flex: '0 0 auto' }} />{texte}
                        </span>
                      ))}
                    </div>
                  )}
                </>
              ) : (
                <>
                  <div style={{ position: 'absolute', inset: 12, borderRadius: 12, background: 'repeating-linear-gradient(45deg,#F3ECE1,#F3ECE1 12px,#F7F2EA 12px,#F7F2EA 24px)', opacity: 0.7 }} />
                  <div style={{ position: 'relative', textAlign: 'center', color: '#8A847C' }}><svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke={RUBY} strokeWidth={1.4} strokeLinecap="round" strokeLinejoin="round" style={{ opacity: 0.7 }}><path d="M21 10c0 7-9 12-9 12s-9-5-9-12a9 9 0 0 1 18 0z" /><circle cx="12" cy="10" r="3" /></svg><div style={{ fontSize: '13px', marginTop: 12, maxWidth: '24ch', lineHeight: 1.5 }}>{L('zones.mapph', 'Carte interactive des zones disponibles')}</div></div>
                </>
              )}
            </div>
            <div className="la-rev" style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, padding: '24px 26px' }}>
              {zones.length > 0 && (
                <>
                  <div style={zoneHead}>{L('zones.spots', 'Emplacements disponibles')}</div>
                  <div style={{ display: 'flex', flexDirection: 'column', gap: 10, marginBottom: 22 }}>
                    {zones.map((z) => (
                      <button key={z.name} type="button" className="la-spot" onClick={(e) => { setZoneChoice(z.name); nav('contact')(e) }} style={{ display: 'flex', alignItems: 'center', gap: 12, width: '100%', textAlign: 'left', font: 'inherit', background: '#FCFBF8', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '11px 14px', cursor: 'pointer', transition: 'border-color .2s,background .2s' }}>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke={RUBY} strokeWidth={1.6} strokeLinecap="round" strokeLinejoin="round" style={{ flex: '0 0 auto' }}><path d="M21 10c0 7-9 12-9 12s-9-5-9-12a9 9 0 0 1 18 0z" /><circle cx="12" cy="10" r="3" /></svg>
                        <span style={{ minWidth: 0 }}>
                          <span style={{ display: 'block', fontSize: '14px', fontWeight: 500, color: '#232220' }}>{z.name}</span>
                          {z.meta && <span style={{ display: 'block', fontSize: '12px', color: '#8A847C', marginTop: 2 }}>{z.meta}</span>}
                        </span>
                      </button>
                    ))}
                  </div>
                </>
              )}
              {/* Une seule liste de villes, celle du CRM. Il y en avait deux :
                  les emplacements publiés, et huit « zones prioritaires »
                  écrites en dur dans le code — invisibles au back office, donc
                  jamais mises à jour, et qui finissaient par contredire la
                  première. */}
              {zones.length === 0 && (
                <div style={{ fontSize: '14px', color: '#5C5950', lineHeight: 1.6 }}>
                  {L('zones.none', 'Aucun emplacement publié pour le moment. Nous étudions les implantations partout en Belgique — dites-nous la vôtre.')}
                </div>
              )}
              <p style={{ fontSize: '13.5px', lineHeight: 1.6, color: '#8A847C', margin: '18px 0 0' }}>{L('zones.note', "Votre commune n'est pas dans la liste ? Elle est peut-être disponible. Parlons-en.")}</p>
            </div>
          </div>
        </div>
      </section>

      {/* 09 · CONTACT */}
      <section id="contact" style={{ padding: '74px 0', borderTop: '1px solid rgba(35,34,32,.08)' }}>
        <div className="la-pad la-2col" style={{ maxWidth: 1080, margin: '0 auto', padding: '0 32px', display: 'grid', gridTemplateColumns: '.95fr 1.05fr', gap: 52, alignItems: 'start' }}>
          <div className="la-rev">
            {eyebrow('09', 'contact.eyebrow', 'Contact')}
            <h2 style={{ fontWeight: 400, fontSize: 'clamp(28px,3.6vw,42px)', lineHeight: 1.1, letterSpacing: '-.02em', margin: '0 0 18px', maxWidth: '14ch' }}>{L('contact.title', 'Parlons de votre projet')}</h2>
            <p style={{ fontSize: '16.5px', lineHeight: 1.62, color: '#5C5950', margin: '0 0 28px', maxWidth: '44ch' }}>{L('contact.lede', 'Contactez-nous et nous vous recontacterons dans les plus brefs délais pour organiser une présentation détaillée.')}</p>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
              <ContactLine label={L('contact.email', 'E-mail')} value="franchise@atelierby.be" icon={<><path d="M4 4h16v16H4z" /><path d="M22 6l-10 7L2 6" /></>} />
              <ContactLine label={L('contact.phone', 'Téléphone')} value="0486.13.25.77" icon={<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3 19.5 19.5 0 0 1-6-6 19.8 19.8 0 0 1-3-8.6A2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.6a2 2 0 0 1-.5 2.1L8 9.6a16 16 0 0 0 6 6l1.2-1.2a2 2 0 0 1 2.1-.5c.8.3 1.7.5 2.6.6a2 2 0 0 1 1.7 2z" />} />
            </div>
          </div>
          <form className="la-rev" onSubmit={submit} noValidate style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, padding: 'clamp(24px,3vw,36px)', boxShadow: '0 30px 70px -46px rgba(35,34,32,.4)' }}>
            <div className="la-frow" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 16, marginBottom: 16 }}>
              <Field label={L('form.firstname', 'Prénom')}><input type="text" name="first" required autoComplete="given-name" style={inputStyle} /></Field>
              <Field label={L('form.lastname', 'Nom')}><input type="text" name="last" required autoComplete="family-name" style={inputStyle} /></Field>
            </div>
            <Field label={L('form.email', 'E-mail')} mb><input type="email" name="email" required autoComplete="email" placeholder={L('form.email.ph', 'vous@exemple.be')} style={inputStyle} /></Field>
            <Field label={L('form.phone', 'Téléphone')} mb><input type="tel" name="phone" autoComplete="tel" placeholder="+32 …" style={inputStyle} /></Field>
            <Field label={L('form.zone', 'Emplacement souhaité')} mb>
              <span style={{ position: 'relative', display: 'block' }}>
                <select name="zone" value={zoneChoice} onChange={(e) => setZoneChoice(e.target.value)} style={selectStyle}>
                  <option value="">{L('form.zone.ph', 'Choisissez un emplacement…')}</option>
                  {zones.length > 0 && (
                    <optgroup label={L('form.zone.group', 'Emplacements disponibles')}>
                      {zones.map((z) => <option key={z.name} value={z.name}>{z.meta ? `${z.name} · ${z.meta}` : z.name}</option>)}
                    </optgroup>
                  )}
                  <option value={OWN_SPOT}>{L('form.zone.own', "L'emplacement de mon choix")}</option>
                </select>
                <span style={{ position: 'absolute', right: 15, top: '50%', transform: 'translateY(-50%)', pointerEvents: 'none', display: 'flex', color: '#8A847C' }}>
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.9} strokeLinecap="round" strokeLinejoin="round"><path d="m6 9 6 6 6-6" /></svg>
                </span>
              </span>
            </Field>
            {zoneChoice === OWN_SPOT && (
              <Field label={L('form.zone.wish', 'Votre commune ou quartier')} mb>
                <input type="text" name="zoneWish" maxLength={160} placeholder={L('form.zone.wishph', 'Ex. : Waterloo, Uccle, Namur…')} style={inputStyle} />
              </Field>
            )}
            <Field label={L('form.message', 'Message')} mb><textarea name="message" rows={4} placeholder={L('form.message.ph', 'Votre projet, votre zone, vos questions…')} style={{ ...inputStyle, resize: 'vertical' }} /></Field>
            <button type="submit" disabled={sending} className="la-cta" style={{ width: '100%', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 10, background: RUBY, color: '#fff', border: 'none', cursor: sending ? 'default' : 'pointer', fontSize: '15px', fontWeight: 500, letterSpacing: '.02em', borderRadius: 999, padding: '15px 24px', transition: 'filter .25s,gap .3s', opacity: sending ? 0.75 : 1 }}>{sending ? L('form.sending', 'Envoi…') : L('form.submit', 'Envoyer ma demande')}<Arrow /></button>
            {/* « Jamais partagées » était faux (Meta, Google, SMSAPI… sont
                nommés dans la politique) : on promet ce qui est vrai, « jamais
                vendues », et la politique s'ouvre là où les données sont saisies. */}
            <p style={{ textAlign: 'center', fontSize: '12px', color: '#B8B2A8', margin: '14px 0 0' }}>
              {L('form.note', 'Sans engagement. Vos données restent confidentielles et ne sont jamais vendues.')}{' '}
              <a href={`confidentialite/?lang=${lang}`} target="_blank" rel="noopener" style={{ color: '#8A847C', textDecoration: 'underline', textUnderlineOffset: 3 }}>{L('form.privacy', 'En savoir plus')}</a>
            </p>
          </form>
        </div>
      </section>

      {/* FOOTER */}
      <footer style={{ background: '#232220', color: '#fff', padding: '56px 0 32px' }}>
        <div className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '0 32px' }}>
          <div className="la-2col" style={{ display: 'grid', gridTemplateColumns: '1.4fr 1fr', gap: 36, alignItems: 'start', paddingBottom: 36, borderBottom: '1px solid rgba(255,255,255,.12)' }}>
            <div>
              <img src="img/logo-white.png" alt="L'Atelier By" style={{ height: 24, width: 'auto', display: 'block', marginBottom: 16 }} />
              <p style={{ fontSize: '14px', lineHeight: 1.6, color: 'rgba(255,255,255,.65)', margin: '0 0 22px', maxWidth: '38ch' }}>{L('footer.tag', 'Enseigne belge de boulangerie sucré-salé depuis 2004, en franchise depuis 2021. Une production 100 % maîtrisée en interne.')}</p>
              <div style={{ display: 'flex', gap: 12 }}>
                <a href="#" aria-label="Instagram" className="la-soc" style={socStyle}><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.6} strokeLinecap="round" strokeLinejoin="round"><rect x="2" y="2" width="20" height="20" rx="5" /><circle cx="12" cy="12" r="4" /><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none" /></svg></a>
                <a href="#" aria-label="Facebook" className="la-soc" style={socStyle}><svg width="19" height="19" viewBox="0 0 24 24" fill="currentColor"><path d="M14 9h3V6h-3c-2.2 0-4 1.8-4 4v2H7v3h3v6h3v-6h3l1-3h-4v-2c0-.6.4-1 1-1z" /></svg></a>
              </div>
            </div>
            <div style={{ display: 'flex', flexDirection: 'column', alignItems: 'flex-start', gap: 16 }}>
              <div style={{ fontSize: '15px', color: 'rgba(255,255,255,.8)', maxWidth: '30ch', lineHeight: 1.5 }}>{L('footer.cta', 'Recevez notre brochure franchise complète, avec chiffres, contrat-type et parcours détaillé.')}</div>
              <a href={lang === 'fr' ? '?brochure' : `?brochure&lang=${lang}`} target="_blank" rel="noopener" className="la-cta" style={{ display: 'inline-flex', alignItems: 'center', gap: 10, background: '#F2C9A0', color: '#6b4420', borderRadius: 999, padding: '14px 24px', fontSize: '14.5px', fontWeight: 600, textDecoration: 'none', transition: 'filter .25s,gap .3s' }}><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.8} strokeLinecap="round" strokeLinejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" /><path d="M7 10l5 5 5-5M12 15V3" /></svg>{L('footer.brochure', 'Télécharger notre brochure')}</a>
            </div>
          </div>
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 16, flexWrap: 'wrap', marginTop: 24 }}>
            <span style={{ fontSize: '12px', color: 'rgba(255,255,255,.45)' }}>{L('footer.copy', '© 2026 L\'Atelier By — Tous droits réservés.')}</span>
            {/* « Confidentialité » mène à la page statique public/confidentialite/
                (FR · NL · EN, URL déclarée chez Meta). La langue affichée part
                avec le lien : la page s'ouvre dans celle que le visiteur lit.
                Les deux autres mots restent du texte tant que leurs pages
                n'existent pas. */}
            <span style={{ fontSize: '12px', color: 'rgba(255,255,255,.45)' }}>
              {L('footer.mentions', 'Mentions légales')}{' · '}
              <a href={`confidentialite/?lang=${lang}`} target="_blank" rel="noopener" style={{ color: 'rgba(255,255,255,.72)', textDecoration: 'underline', textUnderlineOffset: 3 }}>{L('footer.privacy', 'Confidentialité')}</a>
              {' · '}{L('footer.terms', 'Conditions')}
            </span>
          </div>
        </div>
      </footer>

      {/* MODAL */}
      {modal && (
        <div style={{ position: 'fixed', inset: 0, zIndex: 300, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
          <div onClick={() => setModal(false)} style={{ position: 'absolute', inset: 0, background: 'rgba(27,26,24,.55)', backdropFilter: 'blur(3px)' }} />
          <div style={{ position: 'relative', background: '#FCFBF8', width: '100%', maxWidth: 440, borderRadius: 18, boxShadow: '0 40px 90px -30px rgba(0,0,0,.5)', padding: '38px 36px', textAlign: 'center' }}>
            <button onClick={() => setModal(false)} aria-label={L('aria.close', 'Fermer')} style={{ position: 'absolute', top: 14, right: 14, width: 36, height: 36, borderRadius: '50%', border: 'none', background: 'transparent', color: '#8A847C', fontSize: 22, lineHeight: 1, cursor: 'pointer' }}>×</button>
            <div style={{ width: 56, height: 56, margin: '0 auto 20px', borderRadius: '50%', background: RUBY, display: 'inline-flex', alignItems: 'center', justifyContent: 'center' }}><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#F2C9A0" strokeWidth={1.9} strokeLinecap="round" strokeLinejoin="round"><path d="M5 13l4 4L19 7" /></svg></div>
            <p style={{ fontSize: '11px', fontWeight: 500, letterSpacing: '.24em', textTransform: 'uppercase', color: '#8A847C', margin: '0 0 12px' }}>{L('modal.eyebrow', 'Merci')}</p>
            <h3 style={{ fontWeight: 400, fontSize: '25px', letterSpacing: '-.01em', lineHeight: 1.2, margin: '0 auto', maxWidth: '18ch' }}>{L('modal.title', 'Votre demande est bien reçue.')}</h3>
            <p style={{ fontSize: '14.5px', lineHeight: 1.6, color: '#8A847C', margin: '14px auto 0', maxWidth: '36ch' }}>{L('modal.body', 'Nous vous recontactons dans les plus brefs délais pour organiser une présentation détaillée de la franchise.')}</p>

            {/* Les identifiants ne s'affichent plus à l'écran : ils partent par
                e-mail, à l'adresse du candidat. Quiconque remplissait le
                formulaire avec l'adresse d'un tiers récupérait sinon l'accès à
                son espace. */}
            {account && account.status === 'created' && (
              <div style={{ marginTop: 20, background: '#F7EFE6', border: '1px solid rgba(141,29,44,.16)', borderRadius: 14, padding: '18px 20px', textAlign: 'left' }}>
                <div style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: RUBY, fontWeight: 600, marginBottom: 10 }}>{L('modal.created', 'Votre espace candidat est créé')}</div>
                <p style={{ fontSize: '13px', lineHeight: 1.6, color: '#5C5950', margin: 0 }}>
                  {L('modal.createdBody.a', "Vos identifiants viennent d'être envoyés à ")}<b style={{ color: '#232220' }}>{account.email}</b>{L('modal.createdBody.b', '. Pensez à vérifier vos courriers indésirables.')}
                </p>
                <a href={account.portalUrl} style={{ display: 'inline-flex', alignItems: 'center', gap: 8, marginTop: 14, background: RUBY, color: '#fff', borderRadius: 999, padding: '11px 20px', fontSize: '13px', fontWeight: 600, textDecoration: 'none' }}>{L('modal.portal', 'Accéder à mon espace candidat')}<Arrow /></a>
              </div>
            )}
            {account && account.status === 'existing' && (
              <p style={{ marginTop: 14, fontSize: '13px', color: '#8A847C' }}>{L('modal.existing.a', 'Un espace candidat existe déjà pour cet e-mail — ')}<a href={account.portalUrl} style={{ color: RUBY, fontWeight: 600 }}>{L('modal.existing.link', 'connectez-vous')}</a>.</p>
            )}
            {account && account.status === 'pending' && (
              <p style={{ marginTop: 14, fontSize: '13px', color: '#8A847C' }}>{L('modal.pending', "Votre demande est enregistrée. Notre équipe vous transmet vos accès à l'espace candidat par e-mail dans les meilleurs délais.")}</p>
            )}

            <button onClick={() => setModal(false)} style={{ marginTop: 22, display: 'inline-flex', alignItems: 'center', gap: 9, fontSize: '13px', letterSpacing: '.03em', color: '#232220', background: 'transparent', border: '1px solid rgba(35,34,32,.16)', borderRadius: 999, padding: '12px 24px', cursor: 'pointer' }}>{L('modal.close', 'Fermer')}</button>
          </div>
        </div>
      )}
    </div>
  )
}

const PARCOURS_FR: [string, string][] = [
  ['Découverte mutuelle', 'Un premier échange pour faire connaissance et vérifier que nos visions se rejoignent.'],
  ["Journée d'immersion", 'Une journée en boutique pour vivre le métier de l\'intérieur.'],
  ['Analyse approfondie', 'Étude de votre profil, de votre projet et de votre montage financier.'],
  ['Remise du D.I.P.', "Le Document d'Information Précontractuelle vous est remis, suivi d'une période de réflexion obligatoire d'un mois avant toute signature."],
  ["Recherche et analyse de l'emplacement", 'Étude d\'implantation par nos experts (Geoconsulting), conforme au cadre légal.'],
  ['Signature du contrat de franchise', 'Un contrat éthique et transparent, conforme au DIP et à la loi Laruelle.'],
  ['Formation et planification', 'Vous vous formez au métier et au pilotage ; nous préparons l\'ouverture ensemble.'],
  ['Aménagement du point de vente', 'Agencement aux standards de l\'enseigne, clé en main.'],
  ['Test avant ouverture', 'Une répétition générale pour roder l\'équipe et les process.'],
  ['Ouverture accompagnée', 'Le jour J, nous sommes à vos côtés — et nous le restons après.'],
]

const ctaStyle: React.CSSProperties = { display: 'inline-flex', alignItems: 'center', gap: 10, background: RUBY, color: '#fff', borderRadius: 999, padding: '15px 28px', fontSize: '14.5px', fontWeight: 500, letterSpacing: '.02em', textDecoration: 'none', transition: 'filter .25s,gap .3s' }
const h2Style: React.CSSProperties = { fontWeight: 400, fontSize: 'clamp(26px,3.4vw,38px)', lineHeight: 1.12, letterSpacing: '-.02em', margin: '0 0 14px', maxWidth: '20ch' }
const ledeStyle: React.CSSProperties = { fontSize: '16px', lineHeight: 1.62, color: '#5C5950', margin: 0, maxWidth: '56ch' }
const inputStyle: React.CSSProperties = { fontFamily: "'Gotham'", fontSize: '15px', color: '#232220', background: '#FCFBF8', border: '1px solid rgba(35,34,32,.14)', borderRadius: 10, padding: '13px 15px', width: '100%', transition: 'border-color .2s,box-shadow .2s', boxSizing: 'border-box' }
const selectStyle: React.CSSProperties = { ...inputStyle, display: 'block', paddingRight: 40, cursor: 'pointer', appearance: 'none', WebkitAppearance: 'none', MozAppearance: 'none' }
const zoneHead: React.CSSProperties = { fontSize: '12px', fontWeight: 600, letterSpacing: '.12em', textTransform: 'uppercase', color: RUBY, margin: '0 0 16px' }
const socStyle: React.CSSProperties = { width: 42, height: 42, borderRadius: '50%', border: '1px solid rgba(255,255,255,.2)', color: '#fff', display: 'flex', alignItems: 'center', justifyContent: 'center', transition: 'background .25s,border-color .25s,color .25s' }

/** Une pastille du sélecteur de langue — largeur fixe : FR, NL et EN restent
 *  alignés, le sélecteur ne bouge pas quand on change de langue. */
function LangBtn({ on, onClick, children, big }: { on: boolean; onClick: () => void; children: React.ReactNode; big?: boolean }) {
  return <button onClick={onClick} aria-pressed={on} style={{ border: 'none', background: on ? '#232220' : 'transparent', color: on ? '#FCFBF8' : '#8A847C', font: 'inherit', fontSize: big ? '12px' : '11px', letterSpacing: '.06em', width: big ? 48 : 34, flex: '0 0 auto', textAlign: 'center', padding: big ? '7px 0' : '5px 0', borderRadius: 999, cursor: 'pointer' }}>{children}</button>
}
function Arrow() { return <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.8} strokeLinecap="round" strokeLinejoin="round"><path d="M5 12h14M13 5l7 7-7 7" /></svg> }
function OfferCard({ icon, t, b }: { icon: React.ReactNode; t: string; b: string }) {
  return (
    <div className="la-card la-rev" style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '26px 24px', transition: 'transform .3s,border-color .3s' }}>
      <div style={{ width: 44, height: 44, borderRadius: 12, background: '#F7EFE6', display: 'flex', alignItems: 'center', justifyContent: 'center', marginBottom: 18 }}><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke={RUBY} strokeWidth={1.6} strokeLinecap="round" strokeLinejoin="round">{icon}</svg></div>
      <h3 style={{ fontWeight: 600, fontSize: '16.5px', letterSpacing: '-.01em', margin: '0 0 8px' }}>{t}</h3>
      <p style={{ fontSize: '14px', lineHeight: 1.6, color: '#7A756C', margin: 0 }}>{b}</p>
    </div>
  )
}
function TeamRow({ label, members, last }: { label: string; members: (readonly [string, string, string, string, string, string?])[]; last?: boolean }) {
  return (
    <div className="la-rev" style={{ marginBottom: last ? 30 : 26 }}>
      <p style={{ fontSize: '12px', fontWeight: 600, letterSpacing: '.12em', textTransform: 'uppercase', color: RUBY, margin: '0 0 16px', paddingBottom: 12, borderBottom: '1px solid rgba(35,34,32,.12)' }}>{label}</p>
      <div className="la-team" style={{ display: 'grid', gridTemplateColumns: 'repeat(3,1fr)', gap: 16 }}>
        {members.map(([ini, name, role, bg, fg, photo]) => (
          <div key={name} style={{ display: 'flex', alignItems: 'center', gap: 16, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '18px 20px' }}>
            <div style={{ width: 58, height: 58, borderRadius: '50%', background: bg, color: fg, display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '19px', fontWeight: 600, flex: '0 0 auto', overflow: 'hidden' }}>
              {photo
                ? <img src={photo} alt={name} style={{ width: '100%', height: '100%', objectFit: 'cover' }} />
                : ini === 'net' ? <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.5} strokeLinecap="round" strokeLinejoin="round"><circle cx="18" cy="5" r="3" /><circle cx="6" cy="12" r="3" /><circle cx="18" cy="19" r="3" /><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4" /></svg> : ini}
            </div>
            <div><div style={{ fontSize: '15.5px', fontWeight: 600, letterSpacing: '-.01em' }}>{name}</div><div style={{ fontSize: '12.5px', color: '#8A847C', marginTop: 2 }}>{role}</div></div>
          </div>
        ))}
      </div>
    </div>
  )
}
function ContactLine({ label, value, icon }: { label: string; value: string; icon: React.ReactNode }) {
  return (
    <div style={{ display: 'flex', alignItems: 'center', gap: 14 }}>
      <div style={{ width: 40, height: 40, borderRadius: 11, background: '#F7EFE6', display: 'flex', alignItems: 'center', justifyContent: 'center', flex: '0 0 auto' }}><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke={RUBY} strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round">{icon}</svg></div>
      <div><div style={{ fontSize: '11px', letterSpacing: '.1em', textTransform: 'uppercase', color: '#8A847C' }}>{label}</div><div style={{ fontSize: '14.5px', fontWeight: 500 }}>{value}</div></div>
    </div>
  )
}
function Field({ label, children, mb }: { label: string; children: React.ReactNode; mb?: boolean }) {
  return <label style={{ display: 'flex', flexDirection: 'column', gap: 8, marginBottom: mb ? 16 : 0 }}><span style={{ fontSize: '11px', fontWeight: 500, letterSpacing: '.12em', textTransform: 'uppercase', color: '#8A847C' }}>{label}</span>{children}</label>
}
function Num({ target, suffix, label, accent, first }: { target: number; suffix: string; label: string; accent?: boolean; first?: boolean }) {
  const [val, setVal] = useState(0)
  const ref = useRef<HTMLDivElement>(null)
  useEffect(() => {
    const el = ref.current; if (!el) return
    const io = new IntersectionObserver((ents) => ents.forEach((e) => {
      if (e.isIntersecting) {
        io.unobserve(el); const t0 = performance.now(), dur = 1500
        const tick = (now: number) => { let p = Math.min(1, (now - t0) / dur); p = 1 - Math.pow(1 - p, 3); setVal(target * p); if (p < 1) requestAnimationFrame(tick) }
        requestAnimationFrame(tick)
      }
    }), { threshold: 0.16 })
    io.observe(el); return () => io.disconnect()
  }, [target])
  const s = Math.round(val).toLocaleString('fr-BE').replace(/[  ]/g, ' ').replace(/,/g, ' ')
  return (
    <div ref={ref} className="la-rev" style={{ textAlign: 'center', padding: '0 8px', borderLeft: first ? undefined : '1px solid rgba(255,255,255,.12)' }}>
      <div style={{ fontWeight: 600, fontSize: 'clamp(24px,2.9vw,32px)', lineHeight: 1.15, color: accent ? '#F2C9A0' : '#fff', letterSpacing: '-.02em' }}>{s}{suffix}</div>
      <div style={{ fontSize: '13.5px', color: 'rgba(255,255,255,.72)', marginTop: 12, lineHeight: 1.5, maxWidth: '20ch', marginLeft: 'auto', marginRight: 'auto' }}>{label}</div>
    </div>
  )
}
