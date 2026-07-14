// Static-demo data layer. When the app is built with VITE_MOCK=1 (e.g. for the
// GitHub Pages preview), the API client routes to these in-memory functions
// instead of the PHP backend, reproducing the seeded data and the mutations.
import type { Bootstrap, Candidate } from './types'

let level = 1
let applicationSubmitted = false
let booked: string | null = null

const frMonth = (m: number) =>
  ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'][m - 1]

function candidate(): Candidate {
  const n2 = level === 2
  return {
    id: 1,
    firstName: 'Thomas',
    lastName: 'Lambert',
    initials: 'TL',
    age: 34,
    zone: 'Brabant wallon',
    level,
    currentStep: n2 ? 3 : 2,
    completion: n2 ? 90 : 65,
    appliedOn: '2026-06-14',
    interlocutor: 'Pierre Boseret',
    statusLabel: n2 ? 'Candidat validé' : "Dossier en cours d'analyse",
    agendaMeta: n2 ? 'Entretien confirmé · 9 juil' : 'Entretien à planifier',
    profilDone: n2 && applicationSubmitted,
  }
}

function journey() {
  const active = level === 2 ? 3 : 2
  const defs = [
    { name: 'Dossier envoyé', sub: '14 juin', subN2: '14 juin', final: false },
    { name: 'Dossier validé', sub: 'En analyse', subN2: '28 juin', final: false },
    { name: 'Entretien', sub: 'À planifier', subN2: '9 juil · 14h', final: false },
    { name: 'Immersion', sub: '1 mois', subN2: '1 mois', final: false },
    { name: '3 métiers', sub: '3 mois', subN2: '3 mois', final: false },
    { name: 'DIP & signature', sub: 'délai 1 mois', subN2: 'délai 1 mois', final: false },
    { name: 'Manager', sub: '6 mois', subN2: '6 mois', final: false },
    { name: 'Ouverture', sub: 'boutique', subN2: 'boutique', final: true },
  ]
  return defs.map((d, i) => {
    const pos = i + 1
    return {
      position: pos,
      name: d.name,
      subtitle: level === 2 ? d.subN2 : d.sub,
      isFinal: d.final,
      state: pos < active ? 'done' : pos === active ? 'active' : 'future',
    } as Bootstrap['journey'][number]
  })
}

function badges(): Bootstrap['badges'] {
  const n2 = level === 2
  const rows = [
    ['premier-pas', 'Premier Pas', 'baguette', 'Débloqué · 14 juin', true, false],
    ['curieux', 'Curieux', 'eye', 'Débloqué · 20 juin', true, false],
    ['connaisseur', 'Connaisseur', 'book', 'Quiz réussi · 88 %', true, false],
    ['wroclaw', 'Wrocław Insider', 'mixer', 'Regardez la vidéo Wrocław', false, false],
    ['valide', 'Candidat Validé', 'seal', 'À la validation de votre dossier', n2, true],
    ['immerge', 'Immergé', 'apron', "Après votre mois d'immersion", false, false],
    ['trois-metiers', 'Trois Métiers', 'toque', 'Après la formation aux 3 métiers', false, false],
    ['signataire', 'Signataire', 'quill', 'À la signature du contrat', false, false],
    ['franchise', "Franchisé L'Atelier By", 'key', "Le jour de l'ouverture", false, false],
  ] as const
  return rows.map(([code, name, icon, base, earned, requiresN2], i) => ({
    code,
    name,
    icon,
    position: i + 1,
    earned: !!earned,
    label: earned ? (code === 'valide' ? 'Débloqué · 28 juin' : base) : base,
    requiresN2: !!requiresN2,
  }))
}

function videos(): Bootstrap['videos'] {
  const n2 = level === 2
  const rows = [
    ['Le concept L’Atelier By', '2:45', 'croissant.png', 100, false],
    ['La production centralisée à Wrocław', '3:30', 'bread-1.png', 60, false],
    ['Une journée en boutique', '3:10', 'savoury-tart.png', 0, false],
    ['Le modèle financier expliqué', '4:00', 'cake.png', 0, true],
    ['Témoignage : Harmonie, franchisée à Sombreffe', '1:30', 'cupcake.png', 0, false],
    ['Votre parcours de formation en 12 mois', '2:50', 'bread-3.png', 0, false],
    ['Franchise Buddy : vous n’êtes jamais seul', '2:20', 'sandwiches.png', 0, false],
  ] as const
  return rows.map(([title, duration, thumb, progress, req]) => {
    const locked = !!req && !n2
    return {
      title,
      duration,
      thumb,
      progress,
      locked,
      status: locked ? 'Niveau 2' : progress >= 100 ? 'Vu' : progress > 0 ? progress + ' %' : duration,
    }
  })
}

function documents(): Bootstrap['documents'] {
  const n2 = level === 2
  const rows = [
    ['Brochure franchise', 'PDF · 3,2 Mo', 'lu', 'file', false, null],
    ['FAQ candidat', 'Les 20 questions les plus fréquentes', 'a_lire', 'help', false, null],
    ['Document d’Information Précontractuelle (DIP)', 'À lire attentivement avant la signature', 'a_lire', 'file-lines', true,
      'Accusé de lecture horodaté — un délai de réflexion légal d’un mois s’ouvre à la signature de l’accusé.'],
    ['Modèle de contrat de franchise', 'Pour relecture avant signature', 'a_lire', 'file-lines', true, null],
    ['Sommaire du parcours de formation', 'Les 12 mois, étape par étape', 'lu', 'file-list', false, null],
  ] as const
  return rows.map(([title, meta, status, icon, req, legal]) => ({
    title,
    meta,
    status: status as 'lu' | 'a_lire' | 'signe',
    icon,
    requiresN2: !!req,
    locked: !!req && !n2,
    legalNote: legal,
  }))
}

const locations: Bootstrap['locations'] = [
  { name: 'Halle', type: 'shop', x: 29, y: 44, year: '2019', note: 'Première boutique du réseau — Brabant flamand.', surf: null, dispo: null, loyer: null, bail: null, chal: null },
  { name: 'Wavre', type: 'shop', x: 52, y: 50, year: '2021', note: 'Cœur du Brabant wallon.', surf: null, dispo: null, loyer: null, bail: null, chal: null },
  { name: 'Corbais', type: 'shop', x: 55, y: 58, year: '2022', note: 'Mont-Saint-Guibert.', surf: null, dispo: null, loyer: null, bail: null, chal: null },
  { name: 'Gembloux', type: 'shop', x: 59, y: 66, year: '2023', note: 'Namur.', surf: null, dispo: null, loyer: null, bail: null, chal: null },
  { name: 'Sombreffe', type: 'shop', x: 51, y: 70, year: '2023', note: 'Boutique d’Harmonie.', surf: null, dispo: null, loyer: null, bail: null, chal: null },
  { name: 'Gosselies', type: 'shop', x: 45, y: 78, year: '2024', note: 'Charleroi.', surf: null, dispo: null, loyer: null, bail: null, chal: null },
  { name: 'Nivelles — Grand-Place', type: 'available', x: 42, y: 63, year: null, note: null, surf: '95 m²', dispo: 'T4 2026', loyer: '≈ 3 200 €/mois', bail: '9 ans · disponible', chal: '42 000 habitants · 8 min à pied' },
  { name: 'Louvain-la-Neuve — Agora', type: 'available', x: 61, y: 55, year: null, note: null, surf: '78 m²', dispo: 'T1 2027', loyer: '≈ 2 700 €/mois', bail: 'En négociation', chal: 'Zone universitaire · fort passage' },
  { name: 'Namur', type: 'target', x: 66, y: 72, year: null, note: null, surf: null, dispo: null, loyer: null, bail: null, chal: null },
  { name: 'Bruxelles Sud', type: 'target', x: 44, y: 40, year: null, note: null, surf: null, dispo: null, loyer: null, bail: null, chal: null },
  { name: 'Louvain', type: 'target', x: 64, y: 44, year: null, note: null, surf: null, dispo: null, loyer: null, bail: null, chal: null },
]

const opportunities: Bootstrap['opportunities'] = [
  { city: 'Nivelles', spot: 'Grand-Place', surf: '95 m²', ca: '640 k€', inv: '220 k€', fin: 'T4 2026', status: 'Disponible', kind: 'avail' },
  { city: 'Louvain-la-Neuve', spot: 'Place de l’Agora', surf: '78 m²', ca: '580 k€', inv: '195 k€', fin: 'T1 2027', status: 'Disponible', kind: 'avail' },
  { city: 'Waterloo', spot: 'Chaussée de Bruxelles', surf: '100 m²', ca: '690 k€', inv: '235 k€', fin: 'T1 2027', status: 'Bail signé', kind: 'signed' },
  { city: 'Wavre', spot: 'Rue du Commerce', surf: '88 m²', ca: '610 k€', inv: '210 k€', fin: 'T3 2026', status: 'Travaux en cours', kind: 'works' },
  { city: 'Namur', spot: 'Rue de Fer', surf: '110 m²', ca: '720 k€', inv: '250 k€', fin: 'T2 2027', status: 'Prospection avancée', kind: 'prospect' },
  { city: 'Ottignies', spot: 'Quartier de la gare', surf: '72 m²', ca: '540 k€', inv: '185 k€', fin: 'T2 2027', status: 'Disponible', kind: 'avail' },
  { city: 'Bruxelles Sud', spot: 'Uccle — Ch. d’Alsemberg', surf: '120 m²', ca: '760 k€', inv: '265 k€', fin: 'T3 2027', status: 'Prospection', kind: 'prospect' },
]

const investors: Bootstrap['investors'] = [
  { letter: 'A', kind: 'Prêt subordonné', amount: '50 – 100 k€', zones: 'Brabant wallon · Namur' },
  { letter: 'B', kind: 'Participation minoritaire', amount: '30 – 60 k€', zones: 'toute la Wallonie' },
  { letter: 'C', kind: 'Prêt subordonné · réseau', amount: '40 – 80 k€', zones: 'Brabant wallon · Bruxelles' },
]

function agenda(): Bootstrap['agenda'] {
  return {
    days: [
      { day: 'Mardi 8 juillet', times: [{ id: 1, label: '10h00' }, { id: 2, label: '14h30' }] },
      { day: 'Mercredi 9 juillet', times: [{ id: 3, label: '14h00' }, { id: 4, label: '16h30' }] },
      { day: 'Jeudi 10 juillet', times: [{ id: 5, label: '11h00' }] },
      { day: 'Vendredi 11 juillet', times: [{ id: 6, label: '09h30' }, { id: 7, label: '16h00' }] },
    ],
    booked,
  }
}

const slotLabel: Record<number, string> = {
  1: 'Mardi 8 juillet · 10h00', 2: 'Mardi 8 juillet · 14h30',
  3: 'Mercredi 9 juillet · 14h00', 4: 'Mercredi 9 juillet · 16h30',
  5: 'Jeudi 10 juillet · 11h00', 6: 'Vendredi 11 juillet · 09h30', 7: 'Vendredi 11 juillet · 16h00',
}

export const mock = {
  bootstrap(): Bootstrap {
    return {
      candidate: candidate(),
      journey: journey(),
      badges: badges(),
      videos: videos(),
      documents: documents(),
      locations,
      opportunities,
      investors,
      agenda: agenda(),
    }
  },
  submitApplication() {
    level = 2
    applicationSubmitted = true
    const d = new Date()
    return { ok: true, candidate: candidate(), badge: { code: 'valide', name: 'Candidat Validé' } }
  },
  passQuiz() {
    return { ok: true, badge: { code: 'connaisseur', name: 'Connaisseur' } }
  },
  book(slotId: number) {
    booked = slotLabel[slotId] ?? null
    return { ok: true, booked: booked ?? '' }
  },
  interest() {
    return { ok: true }
  },
  setLevel(l: 1 | 2) {
    level = l
    if (l === 1) applicationSubmitted = false
    return { ok: true, candidate: candidate() }
  },
}
