export type Doc = { name: string; required: boolean }
export type Stage = { name: string; blocking: boolean; subject: string; body: string; docs: Doc[] }
export type Note = { text: string; private: boolean; author: string; date: string }
export type DocState = Record<string, { received: boolean; file: string }>
export type Candidate = {
  // email : clé de liaison avec le lead de la landing et le compte portail —
  // conservée telle quelle par l'app et renvoyée à l'enregistrement.
  name: string; email?: string; zone: string; stageIdx: number; waiting: boolean; updated: string
  docState: DocState; notes: Note[]
  closed?: boolean; closureNote?: string; closedDate?: string
}
export type Zone = { name: string; type: string; kind: 'available' | 'shop' | 'target'; meta: string }

// Opportunité disponible (cd_opportunities). onLanding : proposée dans la liste
// déroulante du formulaire de la page franchise.
// ready : faux tant que la migration landing-zones.sql n'a pas été passée.
export type Opportunity = { id: number; name: string; meta: string; status: string; onLanding: boolean; ready?: boolean }

// Localisation d'un candidat qui n'a pas encore d'emplacement attribué.
export const PENDING_ZONE = 'En attente'

export const AV = ['#8D1D2C', '#232220', '#7A2E4A', '#6b4420', '#3F5B4C']

export const STAGES: Stage[] = [
  { name: 'Dossier reçu', blocking: false, subject: 'Bonne réception de votre candidature',
    body: "Bonjour {prenom},\n\nNous avons bien reçu votre candidature pour L'Atelier By et vous en remercions. Notre équipe l'étudie et revient vers vous sous 5 jours ouvrés.\n\nÀ très vite,\nL'équipe recrutement",
    docs: [{ name: 'CV', required: true }, { name: 'Lettre de motivation', required: true }] },
  { name: 'Analyse & validation du dossier', blocking: true, subject: 'Votre dossier est validé',
    body: "Bonjour {prenom},\n\nBonne nouvelle : votre dossier est validé ! Nous aimerions vous rencontrer. Répondez à cet e-mail pour convenir d'un créneau d'entretien.\n\nPierre Boseret — L'Atelier By",
    docs: [{ name: "Pièce d'identité", required: true }, { name: "Justificatif de capacité d'apport", required: true }] },
  { name: 'Entretien découverte', blocking: true, subject: 'Confirmation de votre entretien découverte',
    body: "Bonjour {prenom},\n\nVotre entretien découverte est confirmé le {date}. Nous parlerons de votre projet, de votre zone ({zone}) et répondrons à toutes vos questions.\n\nÀ bientôt,\nL'équipe recrutement",
    docs: [] },
  { name: 'Immersion en boutique', blocking: false, subject: "Votre programme d'immersion",
    body: "Bonjour {prenom},\n\nVoici le programme de votre immersion en boutique. Merci de nous retourner la convention signée avant votre premier jour.\n\nL'équipe L'Atelier By",
    docs: [{ name: "Convention d'immersion signée", required: true }] },
  { name: 'Formation aux 3 métiers', blocking: false, subject: 'Votre planning de formation',
    body: "Bonjour {prenom},\n\nVotre formation aux 3 métiers démarre bientôt. Vous trouverez le planning détaillé en pièce jointe.\n\nL'équipe formation",
    docs: [{ name: "Attestation sur l'honneur", required: false }] },
  { name: 'DIP & signature du contrat', blocking: true, subject: 'Remise du DIP et du contrat de franchise',
    body: "Bonjour {prenom},\n\nVeuillez trouver le Document d'Information Précontractuelle (DIP) et le contrat de franchise. Le délai légal de réflexion est de 1 mois avant la signature.\n\nL'équipe L'Atelier By",
    docs: [{ name: 'DIP signé', required: true }, { name: 'Contrat de franchise signé', required: true }, { name: "Justificatif d'apport", required: true }] },
  { name: 'Montage financier', blocking: true, subject: 'Validation de votre montage financier',
    body: "Bonjour {prenom},\n\nFélicitations, votre montage financier est validé. Nous pouvons avancer vers la signature du bail et la préparation de l'ouverture.\n\nL'équipe L'Atelier By",
    docs: [{ name: 'Business plan', required: true }, { name: 'Accord de principe bancaire', required: true }] },
  { name: 'Ouverture de la boutique', blocking: false, subject: "Félicitations — préparons l'ouverture",
    body: "Bonjour {prenom},\n\nLe grand jour approche ! Voici la checklist finale avant l'ouverture de votre boutique ({zone}).\n\nToute l'équipe L'Atelier By",
    docs: [{ name: 'Bail commercial', required: true }, { name: "Attestations d'assurance", required: true }, { name: 'Enregistrement AFSCA', required: true }] },
]

export const ZONES: Zone[] = [
  { name: 'Nivelles — Grand-Place', type: 'Emplacement disponible', kind: 'available', meta: '95 m² · T4 2026' },
  { name: 'Louvain-la-Neuve — Agora', type: 'Emplacement disponible', kind: 'available', meta: '78 m² · T1 2027' },
  { name: 'Namur', type: 'Zone ciblée', kind: 'target', meta: 'En prospection' },
  { name: 'Wavre', type: 'Boutique existante', kind: 'shop', meta: 'depuis 2021' },
  { name: 'Charleroi', type: 'Zone ciblée', kind: 'target', meta: 'En prospection' },
]

export const CANDIDATES: Candidate[] = [
  { name: 'Thomas Lemaire', zone: 'Nivelles — Grand-Place', stageIdx: 5, waiting: true, updated: "aujourd'hui",
    docState: { '5|DIP signé': { received: true, file: 'DIP-lemaire-signe.pdf' } },
    notes: [ { text: 'Très motivé, apport confirmé. Relancer pour le contrat signé.', private: false, author: 'Pierre B.', date: 'hier' },
             { text: 'Note interne : négocie encore le loyer avec le bailleur.', private: true, author: 'Pierre B.', date: 'il y a 3 j' } ] },
  { name: 'Sophie Marchal', zone: 'Louvain-la-Neuve — Agora', stageIdx: 2, waiting: false, updated: 'hier', docState: {}, notes: [] },
  { name: 'Karim Haddad', zone: 'Namur', stageIdx: 1, waiting: true, updated: 'il y a 2 j', docState: {}, notes: [] },
  { name: 'Élise Dubois', zone: 'Nivelles — Grand-Place', stageIdx: 3, waiting: false, updated: 'il y a 3 j', docState: {}, notes: [] },
  { name: 'Marc Ferolli', zone: 'Wavre', stageIdx: 6, waiting: true, updated: 'hier', docState: {}, notes: [] },
  { name: 'Nadia Ben Salah', zone: 'Charleroi', stageIdx: 0, waiting: false, updated: "aujourd'hui", docState: {}, notes: [] },
  { name: 'Julien Piret', zone: 'Louvain-la-Neuve — Agora', stageIdx: 4, waiting: false, updated: 'il y a 5 j', docState: {}, notes: [] },
  { name: 'Amélie Renard', zone: 'Namur', stageIdx: 7, waiting: false, updated: 'il y a 1 j', docState: {}, notes: [] },
]

export const initials = (n: string) => n.trim().split(/\s+/).map((w) => w[0]).slice(0, 2).join('').toUpperCase()
export const zoneShort = (z: string) => z.split(' — ')[0]
export const docLabel = (n: number) => (n === 0 ? 'Aucun document' : n + (n > 1 ? ' documents' : ' document'))
export const clamp = (i: number, n: number) => Math.max(0, Math.min(i, n - 1))

export function avatar(i: number, sz = 36): React.CSSProperties {
  return { width: sz, height: sz, borderRadius: '50%', background: AV[i % AV.length], color: '#fff', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: sz < 32 ? '11px' : '12.5px', fontWeight: 600, flex: '0 0 auto', letterSpacing: '.02em' }
}

export type Status = { label: string; bg: string; fg: string; dot: string }
export function status(c: Candidate, stages: Stage[]): Status {
  const last = stages.length - 1
  const idx = clamp(c.stageIdx, stages.length)
  const stg = stages[idx]
  if (idx >= last) return { label: 'Ouverture', bg: '#F7EFE6', fg: '#6b4420', dot: '#C9821E' }
  if (c.waiting && stg.blocking) return { label: 'En attente', bg: '#F9EEF0', fg: '#8D1D2C', dot: '#8D1D2C' }
  if (idx === 0) return { label: 'Nouveau', bg: '#EFEDF6', fg: '#4B3F7A', dot: '#6C5CC4' }
  return { label: 'En cours', bg: '#E7F2EA', fg: '#1A6629', dot: '#1A6629' }
}
export const chip = (st: Status): React.CSSProperties => ({ display: 'inline-flex', alignItems: 'center', gap: 6, background: st.bg, color: st.fg, borderRadius: 999, padding: '4px 11px', fontSize: '11.5px', fontWeight: 600, whiteSpace: 'nowrap' })
