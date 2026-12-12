/**
 * Développement → Retours agences (client, 6 nov. 2026 : « les retours dans un sous-menu, en tableau » — maquette
 * validée : « c'est parfait, tu peux tout coder »). Les réponses des agences écrites par l'Assistant expansion,
 * rangées par lieu (lib/expansion_retours.php) — trois tableaux à colonnes fixes :
 *  - Réponses : une ligne par e-mail ; un clic l'ouvre sur place (le texte, le bien lu dedans en champs à vérifier,
 *    « 🏠 En faire un bien à valider », « ✗ Rien pour nous », « ↩ Répondre », « ⇄ Autre lieu ») ;
 *  - Biens à valider : m², loyer, parking, distance au point (ambre hors critères), « ✓ Valider → emplacement »,
 *    « 📅 » visite, « ✗ » refus (motif + e-mail court à l'agence dans la langue du lieu) ;
 *  - Par lieu : écrites, réponses, biens, à valider, emplacements, « ↻ Relancer les N ».
 * Le même composant est l'étape 5 de l'assistant (prop `lieu` : le tableau filtré sur ce lieu).
 */
import { useEffect, useMemo, useState } from 'react'
import {
  bienDepuisRetour, classerRetour, deciderBien, envoyerAgencesExpansion, listerExpansions, localiserLieu, majBien, majExpansion, repondreRetour,
  retoursExpansion, retoursTout, smsPretAgences, lireSuiviEnvoi,
  type AgenceBien, type BienStatut, type ExpBienTout, type Expansion, type ExpRelance, type ExpRetourTout, type ExpRetoursLieu, type ExpRetoursTout, type Opportunity,
} from './api'
import { bienDepuisMail, etudierBien } from './VueAgences'
import NouvelEmplacement from './NouvelEmplacement'
import { KINDS } from './Emplacements'

const ACCENT = '#8D1D2C'
const VERT = '#3F7A52'
const MUT = '#7A736A'
const SEC = '#5C5852'
const LIGNE = '#E6E0D8'
const GRIS = '#EDE7DE'
const PAN = '#FBF9F5'
const OR_P = '#F6E7CE'
const OR_F = '#7A5207'

const btn: React.CSSProperties = { border: `1px solid ${LIGNE}`, background: '#fff', color: SEC, borderRadius: 8, padding: '5px 10px', fontSize: 12.5, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }
const btnP: React.CSSProperties = { ...btn, background: ACCENT, borderColor: ACCENT, color: '#fff' }
const champ: React.CSSProperties = { border: `1px solid ${LIGNE}`, borderRadius: 8, padding: '6px 9px', fontSize: 13, fontFamily: 'inherit', background: '#fff', minWidth: 0, width: '100%', boxSizing: 'border-box', color: '#1C1A17' }
const carte: React.CSSProperties = { border: `1px solid ${LIGNE}`, borderRadius: 12, padding: '14px 16px', background: '#fff' }
const badge = (bg: string, fg: string, w?: number): React.CSSProperties => ({ display: 'inline-flex', alignItems: 'center', justifyContent: 'center', height: 20, padding: '0 6px', borderRadius: 6, fontSize: 11.5, fontWeight: 400, background: bg, color: fg, whiteSpace: 'nowrap', flex: '0 0 auto', boxSizing: 'border-box', ...(w ? { width: w } : {}) })
const puce = (on: boolean): React.CSSProperties => ({ ...btn, background: on ? ACCENT : '#fff', borderColor: on ? ACCENT : LIGNE, color: on ? '#fff' : SEC })
const th: React.CSSProperties = { fontWeight: 400, color: MUT, fontSize: 11.5, textAlign: 'left', padding: '8px', background: PAN, borderBottom: `1px solid ${LIGNE}`, whiteSpace: 'nowrap' }
const td: React.CSSProperties = { padding: '9px 8px', borderBottom: '1px solid rgba(34,34,34,.06)', verticalAlign: 'middle', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', fontSize: 13.5 }

const jj = (d: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d || ''); return m ? `${m[3]}/${m[2]}` : '' }
const jja = (d: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d || ''); return m ? `${m[3]}/${m[2]}/${m[1]}` : '' }
function km(a: number, b: number, c: number, d: number) {
  const r = Math.PI / 180, x = Math.sin((c - a) * r / 2) ** 2 + Math.cos(a * r) * Math.cos(c * r) * Math.sin((d - b) * r / 2) ** 2
  return 6371 * 2 * Math.atan2(Math.sqrt(x), Math.sqrt(1 - x))
}
const quand = (le: string) => {
  const d = new Date(le.replace(' ', 'T'))
  if (Number.isNaN(d.getTime())) return jj(le)
  const hh = d.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })
  const auj = new Date(); const hier = new Date(); hier.setDate(hier.getDate() - 1)
  if (auj.toDateString() === d.toDateString()) return `Aujourd’hui ${hh}`
  if (hier.toDateString() === d.toDateString()) return `Hier ${hh}`
  return jj(le)
}
const adresseDe = (s: string) => (/[^\s<>"]+@[^\s<>"]+/.exec(s)?.[0] ?? s)

/** Ce que l'agence doit proposer (la brochure « Emplacements ») : rappelé sur chaque bien. */
export const CRIT = { surfMin: 150, surfMax: 200, parking: 10, loyerMax: 4000 }
const MOTIFS: { k: string; l: string; fr: string; nl: string }[] = [
  { k: 'petit', l: 'Trop petit', fr: 'la surface est trop petite pour notre concept (nous cherchons 150 à 200 m²)', nl: 'de oppervlakte is te klein voor ons concept (wij zoeken 150 à 200 m²)' },
  { k: 'cher', l: 'Trop cher', fr: 'le loyer dépasse notre budget', nl: 'de huurprijs ligt boven ons budget' },
  { k: 'situation', l: 'Mauvaise situation', fr: 'la situation ne convient pas à notre concept', nl: 'de ligging past niet bij ons concept' },
  { k: 'parking', l: 'Pas de parking', fr: 'il manque un parking (10 places au minimum)', nl: 'er ontbreekt een parking (minimaal 10 plaatsen)' },
  { k: 'autre', l: 'Autre', fr: '', nl: '' },
]
/** L'e-mail court qui prévient l'agence d'un refus, dans la langue du lieu (textes fixes, relus). */
function texteRefus(lang: string, adresse: string, motif: string): { objet: string; texte: string } {
  const m = MOTIFS.find((x) => x.k === motif)
  if (lang === 'nl') {
    const r = m?.nl ? `Helaas past het pand niet bij onze zoekopdracht: ${m.nl}.` : 'Helaas past het pand niet bij onze zoekopdracht.'
    return { objet: `Uw voorstel${adresse ? ` — ${adresse}` : ''}`, texte: `Beste,\n\nBedankt voor uw voorstel${adresse ? ` « ${adresse} »` : ''}. ${r}\n\nWij houden graag contact voor andere opportuniteiten.\n\nMet vriendelijke groeten,\nL’Atelier By` }
  }
  const r = m?.fr ? `Malheureusement, le bien ne correspond pas à notre recherche : ${m.fr}.` : 'Malheureusement, le bien ne correspond pas à notre recherche.'
  return { objet: `Votre proposition${adresse ? ` — ${adresse}` : ''}`, texte: `Bonjour,\n\nMerci pour votre proposition${adresse ? ` « ${adresse} »` : ''}. ${r}\n\nNous restons volontiers en contact pour d’autres opportunités.\n\nBien à vous,\nL’Atelier By` }
}
/** La relance des agences sans réponse ({salutation}, {lieu}, {date}, {moi} remplis à l'envoi). */
const RELANCE: Record<'fr' | 'nl', { objet: string; texte: string }> = {
  fr: { objet: 'Recherche d’un local commercial à {lieu}',
    texte: '{salutation}\n\nJe vous ai écrit le {date} au sujet de notre recherche d’un local commercial à {lieu} (150 à 200 m², 10 places de parking). Auriez-vous quelque chose qui pourrait convenir ?\n\nVous trouverez à nouveau notre brochure en pièce jointe.\n\nMerci d’avance,\n{moi}\nL’Atelier By' },
  nl: { objet: 'Zoektocht naar een handelspand in {lieu}',
    texte: '{salutation}\n\nIk stuurde u op {date} onze zoekopdracht voor een handelspand in {lieu} (150 à 200 m², 10 parkeerplaatsen). Heeft u iets dat zou passen?\n\nU vindt onze brochure opnieuw in bijlage.\n\nAlvast bedankt,\n{moi}\nL’Atelier By' },
}

type Detecte = Partial<AgenceBien> & { parking: string; dispo: string }
/** Ce qu'une réponse d'agence dit d'un bien (bienDepuisMail + parking, disponibilité). null = rien de lisible. */
function detecter(objet: string, texte: string): Detecte | null {
  const b = bienDepuisMail(objet, texte)
  const t = texte.replace(/ /g, ' ')
  const pk = /(\d{1,3})\s*(?:places?\s+de\s+parking|places?\s+de\s+stationnement|parkeerplaats(?:en)?|parkings?|places?)\b/i.exec(t)
  const dispo = /(?:libre|disponible|vrij|beschikbaar)\s+(?:à partir d[eu]|à partir de|dès|vanaf|per)?\s*([^\n.,;]{3,30})/i.exec(t)
  const d: Detecte = { ...b, parking: pk ? `${pk[1]} places` : '', dispo: dispo ? dispo[1].trim() : '' }
  return d.surface || d.loyer || d.prix || d.adresse || d.parking ? d : null
}
const resumeBien = (d: Detecte | null) => (d ? [d.surface ? `${d.surface} m²` : '', d.loyer ? `${d.loyer.toLocaleString('fr-BE')} €` : d.prix ? `${d.prix.toLocaleString('fr-BE')} € (vente)` : '', d.parking ? d.parking.replace(' places', ' pl.') : ''].filter(Boolean).join(' · ') : '')
const ETAT: Record<string, [string, string, string]> = {
  det: [OR_P, OR_F, '🏠 bien détecté'], '': ['#F6EDEE', ACCENT, 'à traiter'], rien: [GRIS, MUT, 'classée · rien'],
  repondu: ['#E7F1E8', VERT, '↩ répondu'], bien: ['#E7F1E8', VERT, '✓ bien créé'],
}

type Onglet = 'reponses' | 'biens' | 'lieux' | 'pub'

export default function VueRetours({ lieu, pub, onFlash, onAgence, onEtudier, mapsKey, onCompte, onLieuMaj }: {
  /** Étape 5 de l'assistant : le tableau filtré sur ce lieu (pas de liste des lieux ni d'onglet « Par lieu »). */
  lieu?: Expansion
  /** Étape 5 : l'onglet « Publicité & candidats » (le suivi de la pub Meta du lieu). */
  pub?: React.ReactNode
  onFlash: (ok: boolean, m: string) => void
  onAgence: (id: number) => void
  onEtudier: (lat: number, lng: number) => void
  mapsKey: string
  /** Réponses à traiter + biens à valider (pastille du rail). */
  onCompte?: (n: number) => void
  /** Un lieu de l'assistant a changé (emplacement rattaché) : l'assistant le relit. */
  onLieuMaj?: (x: Expansion) => void
}) {
  const [d, setD] = useState<ExpRetoursTout | null>(null)
  const [erreur, setErreur] = useState('')
  const [exps, setExps] = useState<Expansion[]>([])
  const [onglet, setOnglet] = useState<Onglet>('reponses')
  const [filtreLieu, setFiltreLieu] = useState<number>(0)
  const [cherche, setCherche] = useState('')
  const [relance, setRelance] = useState<{ exp: Expansion; liste: ExpRelance[]; envoyeLe: string } | null>(null)
  const lire = async () => {
    const r = await retoursTout()
    if (!r.d) { setErreur(r.erreur); return }
    setErreur(''); setD(r.d)
    onCompte?.(r.d.mails.filter((m) => m.etat === '').length + r.d.biens.filter((b) => b.statut === 'propose' || b.statut === 'a_etudier').length)
  }
  useEffect(() => { void lire(); void listerExpansions().then((r) => { if (r.d) setExps(r.d.expansions) }) }, [])
  const lieuId = lieu?.id ?? filtreLieu
  const expDe = (id: number): Expansion | undefined => (lieu && lieu.id === id ? lieu : exps.find((x) => x.id === id))
  const q = cherche.trim().toLowerCase()
  const mails = useMemo(() => (d?.mails ?? []).filter((m) => (!lieuId || m.expansionId === lieuId)
    && (!q || `${m.agence} ${m.objet} ${m.texte} ${m.de} ${m.lieu}`.toLowerCase().includes(q))), [d, lieuId, q])
  const biens = useMemo(() => (d?.biens ?? []).filter((b) => (!lieuId || b.expansionId === lieuId)
    && (!q || `${b.agence} ${b.adresse} ${b.ville} ${b.titre} ${b.lieu}`.toLowerCase().includes(q))), [d, lieuId, q])
  const stats = useMemo(() => {
    const l = (d?.lieux ?? []).filter((x) => !lieuId || x.id === lieuId)
    const s = (k: keyof ExpRetoursLieu) => l.reduce((t, x) => t + (Number(x[k]) || 0), 0)
    const delais = l.filter((x) => x.delai !== null)
    return { lieux: l.length, ecrites: s('ecrites'), repondu: s('repondu'), biens: s('biens'), aValider: s('aValider'), visites: s('visites'), emplacements: s('emplacements'),
      sansReponse: s('sansReponse'), relancables: s('relancables'), relancees: s('relancees'), envoyeLe: l.length === 1 ? l[0].envoyeLe : '',
      lues: s('lues'), brochure: s('brochure'), accuseDemande: s('accuseDemande'), lienEnvoye: s('lienEnvoye'), sansSigne: s('sansSigne'),
      leads: s('leads'), depense: s('depense'), candidats: s('candidats'), pubs: l.filter((x) => x.pub).length, actives: l.filter((x) => x.pub && x.metaStatut === 'Active').length,
      delai: delais.length ? delais.reduce((t, x) => t + (x.delai ?? 0), 0) / delais.length : null }
  }, [d, lieuId])
  const ouvrirRelance = async (id: number) => {
    const e = expDe(id)
    if (!e) { onFlash(false, 'Lieu introuvable'); return }
    const r = await retoursExpansion(id)
    if (!r.d) { onFlash(false, r.erreur); return }
    setRelance({ exp: e, liste: r.d.relance.filter((x) => x.pret), envoyeLe: r.d.stats?.envoyeLe ?? '' })
  }
  const tuile = (v: string, l: string, sous: React.ReactNode, k: number) => (
    <div key={k} style={{ flex: '1 1 140px', padding: '12px 16px', borderLeft: k ? `1px solid ${LIGNE}` : 0, minWidth: 0 }}>
      <div style={{ fontSize: 24, fontWeight: 700 }}>{v}</div><div style={{ color: MUT, fontSize: 12 }}>{l}</div><div style={{ color: SEC, fontSize: 11.5, marginTop: 2 }}>{sous}</div>
    </div>
  )
  const aValider = biens.filter((b) => b.statut === 'propose' || b.statut === 'a_etudier').length
  return (
    <div>
      <h2 style={{ fontSize: 26, fontWeight: 400, margin: '0 0 14px' }}>{lieu ? `Retours · ${lieu.communeLocale || lieu.nom}` : 'Retours agences'}</h2>
      {erreur && <div style={{ ...carte, color: ACCENT, marginBottom: 14 }}>⚠ {erreur} <button style={btn} onClick={() => void lire()}>Réessayer</button></div>}
      {d && (
        <div style={{ display: 'flex', flexWrap: 'wrap', background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 12, marginBottom: 14 }}>
          {tuile(String(stats.ecrites), 'Agences écrites', stats.envoyeLe ? `le ${jj(stats.envoyeLe)}` : `${stats.lieux} lieu${stats.lieux > 1 ? 'x' : ''}`, 0)}
          {tuile(String(stats.repondu), 'Ont répondu', `${stats.ecrites ? Math.round(stats.repondu / stats.ecrites * 100) : 0} %${stats.delai !== null ? ` · délai moyen ${stats.delai.toFixed(1).replace('.', ',')} j` : ''}`, 1)}
          {(stats.accuseDemande > 0 || stats.lienEnvoye > 0) && tuile(String(stats.lues), 'Accusé de lecture', stats.accuseDemande ? `${Math.round(stats.lues / stats.accuseDemande * 100)} % des ${stats.accuseDemande} demandés` : 'non demandé', 11)}
          {(stats.accuseDemande > 0 || stats.lienEnvoye > 0) && tuile(String(stats.brochure), 'Brochure ouverte', stats.lienEnvoye ? `${Math.round(stats.brochure / stats.lienEnvoye * 100)} % des ${stats.lienEnvoye} liens` : 'jointe en PDF', 12)}
          {tuile(String(stats.biens), 'Biens proposés', '', 2)}
          {tuile(String(stats.aValider), 'À valider', stats.visites ? `${stats.visites} visite${stats.visites > 1 ? 's' : ''} prévue${stats.visites > 1 ? 's' : ''}` : '', 3)}
          {tuile(String(stats.emplacements), stats.emplacements > 1 ? 'Emplacements créés' : 'Emplacement créé', '', 4)}
          {(stats.accuseDemande > 0 || stats.lienEnvoye > 0) && tuile(String(stats.sansSigne), `Aucun signe ≥ ${d.relanceJours} j`, 'ni réponse, ni accusé, ni brochure', 13)}
          {tuile(String(stats.sansReponse), `Sans réponse ≥ ${d.relanceJours} j`, stats.relancables
            ? <button style={{ ...btn, padding: '3px 9px', marginTop: 2 }} onClick={() => (lieuId ? void ouvrirRelance(lieuId) : setOnglet('lieux'))}>↻ Relancer {lieuId ? `les ${stats.relancables}` : '…'}</button>
            : stats.relancees ? `${stats.relancees} relancée${stats.relancees > 1 ? 's' : ''}` : '', 5)}
          {tuile(String(stats.leads), 'Leads Meta', stats.pubs
            ? `${stats.actives} pub${stats.actives > 1 ? 's' : ''} active${stats.actives > 1 ? 's' : ''} · ${eur(stats.depense)}${stats.leads ? ` · ${eur(stats.depense / stats.leads)} / lead` : ''}`
            : 'aucune publicité', 6)}
        </div>
      )}
      <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', alignItems: 'center', marginBottom: 10 }}>
        <button style={puce(onglet === 'reponses')} onClick={() => setOnglet('reponses')}>Réponses <span style={{ opacity: 0.75 }}>{mails.length}</span></button>
        <button style={puce(onglet === 'biens')} onClick={() => setOnglet('biens')}>Biens à valider <span style={{ opacity: 0.75 }}>{aValider}</span></button>
        {!lieu && <button style={puce(onglet === 'lieux')} onClick={() => setOnglet('lieux')}>Par lieu <span style={{ opacity: 0.75 }}>{d?.lieux.length ?? 0}</span></button>}
        {pub && <button style={puce(onglet === 'pub')} onClick={() => setOnglet('pub')} title="Dépense, prospects et candidats de la publicité Meta du lieu">Publicité &amp; candidats</button>}
        <span style={{ flex: 1 }} />
        {!lieu && (
          <select value={filtreLieu} onChange={(ev) => setFiltreLieu(Number(ev.target.value))} style={{ ...champ, width: 'auto' }}>
            <option value={0}>Tous les lieux</option>
            {(d?.tousLieux ?? []).filter((l) => (d?.lieux ?? []).some((x) => x.id === l.id) || (d?.mails ?? []).some((m) => m.expansionId === l.id))
              .map((l) => <option key={l.id} value={l.id}>{l.nom}</option>)}
          </select>
        )}
        {onglet !== 'pub' && onglet !== 'lieux' && <input value={cherche} onChange={(ev) => setCherche(ev.target.value)} placeholder="🔎 Rechercher…" title="Agence, objet, adresse" style={{ ...champ, width: 230 }} />}
      </div>
      {!d && !erreur && onglet !== 'pub' && <div style={{ color: MUT }}>Lecture…</div>}
      {d && onglet === 'reponses' && <TableReponses mails={mails} tous={d} lieu={lieu} onMaj={lire} onFlash={onFlash} onAgence={onAgence} onBiens={() => setOnglet('biens')} />}
      {d && onglet === 'biens' && <TableBiens biens={biens} lieu={lieu} expDe={expDe} onMaj={lire} onFlash={onFlash} onAgence={onAgence} onEtudier={onEtudier} mapsKey={mapsKey}
        onLieuMaj={(x) => { setExps((l) => l.map((y) => (y.id === x.id ? x : y))); onLieuMaj?.(x) }} />}
      {d && onglet === 'lieux' && <TableLieux lieux={d.lieux} relanceJours={d.relanceJours} onLieu={(id) => { setFiltreLieu(id); setOnglet('reponses') }} onRelancer={(id) => void ouvrirRelance(id)} />}
      {onglet === 'pub' && pub}
      {relance && <RelanceAgences exp={relance.exp} liste={relance.liste} envoyeLe={relance.envoyeLe} onClose={() => setRelance(null)} onFlash={onFlash}
        onFait={() => { setRelance(null); void lire() }} />}
    </div>
  )
}

/* ------------------------------------------------------------------------------------- les réponses */

function TableReponses({ mails, tous, lieu, onMaj, onFlash, onAgence, onBiens }: {
  mails: ExpRetourTout[]; tous: ExpRetoursTout; lieu?: Expansion; onMaj: () => Promise<void>; onFlash: (ok: boolean, m: string) => void; onAgence: (id: number) => void; onBiens: () => void
}) {
  const [filtre, setFiltre] = useState<'traiter' | 'det' | 'classees' | 'toutes'>('traiter')
  const dets = useMemo(() => new Map(mails.map((m) => [m.id, detecter(m.objet, m.texte)])), [mails])
  const cat = (m: ExpRetourTout) => (m.etat === '' && dets.get(m.id) ? 'det' : m.etat)
  const n = { traiter: mails.filter((m) => m.etat === '').length, det: mails.filter((m) => cat(m) === 'det').length, classees: mails.filter((m) => m.etat !== '').length, toutes: mails.length }
  const liste = mails.filter((m) => filtre === 'toutes' || (filtre === 'traiter' ? m.etat === '' : filtre === 'det' ? cat(m) === 'det' : m.etat !== ''))
  const [ouvert, setOuvert] = useState<number | null>(null)
  const [lus, setLus] = useState<Set<number>>(new Set())
  const ouvrir = (m: ExpRetourTout) => {
    setOuvert(ouvert === m.id ? null : m.id)
    if (!m.lu && !lus.has(m.id)) { setLus((x) => new Set(x).add(m.id)); void classerRetour(m.expansionId, { msgId: m.id, lu: true }) }
  }
  const cols = lieu ? 6 : 7
  if (!mails.length) return <div style={{ ...carte, color: SEC }}>Aucune réponse d’agence{lieu ? ' pour ce lieu' : ''} pour l’instant.</div>
  return (
    <>
      <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginBottom: 10 }}>
        {([['traiter', 'À traiter'], ['det', 'Biens détectés'], ['classees', 'Classées'], ['toutes', 'Toutes']] as const).map(([k, l]) => (
          <button key={k} style={puce(filtre === k)} onClick={() => setFiltre(k)}>{l} <span style={{ opacity: 0.75 }}>{n[k]}</span></button>
        ))}
      </div>
      <div className="crm-ret-tab" style={{ overflowX: 'auto', border: `1px solid ${LIGNE}`, borderRadius: 12, background: '#fff' }}>
        <table style={{ width: '100%', minWidth: 900, borderCollapse: 'collapse', tableLayout: 'fixed' }}>
          <colgroup><col style={{ width: 30 }} /><col style={{ width: 122 }} /><col style={{ width: 170 }} />{!lieu && <col style={{ width: 130 }} />}<col /><col style={{ width: 180 }} /><col style={{ width: 134 }} /></colgroup>
          <thead><tr><th style={th} /><th style={th}>Reçu</th><th style={th}>Agence</th>{!lieu && <th style={th}>Lieu</th>}<th style={th}>Objet · extrait</th><th style={th}>Bien lu dans la réponse</th><th style={th}>État</th></tr></thead>
          <tbody>
            {!liste.length && <tr><td colSpan={cols} style={{ ...td, color: MUT }}>Rien ici.</td></tr>}
            {liste.map((m) => {
              const et = ETAT[cat(m)]
              const lu = m.lu || lus.has(m.id)
              return [
                <tr key={m.id} onClick={() => ouvrir(m)} style={{ cursor: 'pointer', background: ouvert === m.id ? PAN : 'transparent' }}>
                  <td style={td}>{!lu && <span style={{ display: 'inline-block', width: 8, height: 8, borderRadius: '50%', background: ACCENT }} />}</td>
                  <td style={td}>{quand(m.le)}</td>
                  <td style={td} title={m.agence}>{m.agence}</td>
                  {!lieu && <td style={td}>{m.lieu} <span style={{ ...badge(GRIS, SEC, 30), marginLeft: 4 }}>{m.lang.toUpperCase()}</span></td>}
                  <td style={{ ...td, whiteSpace: 'normal' }}>
                    <span style={{ display: 'block', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{m.objet || '(sans objet)'}</span>
                    <span style={{ display: 'block', fontSize: 12, color: MUT, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{m.texte.replace(/\s+/g, ' ').slice(0, 160)}</span>
                  </td>
                  <td style={td}>{resumeBien(dets.get(m.id) ?? null) || <span style={{ color: MUT }}>—</span>}</td>
                  <td style={td}><span style={badge(et[0], et[1], 118)}>{et[2]}</span></td>
                </tr>,
                ouvert === m.id && (
                  <tr key={`${m.id}-o`}><td colSpan={cols} style={{ background: PAN, padding: '12px 16px 16px', borderBottom: '1px solid rgba(34,34,34,.06)' }}>
                    <DetailReponse m={m} det={dets.get(m.id) ?? null} lieux={tous.tousLieux} onMaj={onMaj} onFlash={onFlash} onAgence={onAgence} onBiens={onBiens} />
                  </td></tr>
                ),
              ]
            })}
          </tbody>
        </table>
      </div>
    </>
  )
}

function DetailReponse({ m, det, lieux, onMaj, onFlash, onAgence, onBiens }: {
  m: ExpRetourTout; det: Detecte | null; lieux: { id: number; nom: string }[]; onMaj: () => Promise<void>; onFlash: (ok: boolean, m: string) => void; onAgence: (id: number) => void; onBiens: () => void
}) {
  const [champs, setChamps] = useState<Detecte | null>(det)
  const [rep, setRep] = useState<string | null>(null)
  const [occupe, setOccupe] = useState(false)
  const x = m.expansionId
  const classer = async (etat: '' | 'rien') => {
    const r = await classerRetour(x, { msgId: m.id, etat })
    if (!r.d) { onFlash(false, r.erreur); return }
    await onMaj()
  }
  const deplacer = async (id: number) => {
    if (!id || id === x) return
    const r = await classerRetour(x, { msgId: m.id, expansionId: id })
    if (!r.d) { onFlash(false, r.erreur); return }
    onFlash(true, `Réponse rangée sous « ${lieux.find((l) => l.id === id)?.nom ?? ''} »`); await onMaj()
  }
  const enBien = async () => {
    if (!champs) { setChamps({ ...bienDepuisMail(m.objet, m.texte), parking: '', dispo: '' }); return }
    const c = champs
    setOccupe(true)
    const pos = c.adresse || c.cp ? await localiserLieu({ city: c.ville || m.villeAgence, postalCode: c.cp || '', spot: c.adresse || '' }) : null
    const r = await bienDepuisRetour(x, { msgId: m.id, titre: c.titre, adresse: c.adresse, cp: c.cp, ville: c.ville, surface: c.surface ?? null, loyer: c.loyer ?? null,
      prix: c.prix ?? null, lien: c.lien, parking: c.parking, dispo: c.dispo, lat: pos?.lat ?? null, lng: pos?.lng ?? null })
    setOccupe(false)
    if (!r.d) { onFlash(false, r.erreur); return }
    onFlash(true, 'Bien ajouté aux biens à valider'); await onMaj()
  }
  const repondre = async () => {
    if (!rep?.trim()) return
    setOccupe(true)
    const r = await repondreRetour(x, { msgId: m.id, texte: rep })
    setOccupe(false)
    if (!r.d) { onFlash(false, r.erreur); return }
    onFlash(true, `Réponse envoyée à ${m.agence}`); setRep(null); await onMaj()
  }
  const ch = (k: keyof Detecte, l: string, num = false) => (
    <label style={{ minWidth: 0 }}><span style={{ display: 'block', fontSize: 11, color: OR_F }}>{l}</span>
      <input value={champs?.[k] == null ? '' : String(champs[k])} style={{ ...champ, padding: '3px 7px', fontSize: 12.5 }}
        onChange={(ev) => setChamps((c) => ({ ...(c ?? { parking: '', dispo: '' }), [k]: num ? (parseInt(ev.target.value.replace(/\D/g, ''), 10) || null) : ev.target.value }))} /></label>
  )
  return (
    <div className="crm-ret-detail" style={{ display: 'grid', gridTemplateColumns: 'minmax(0, 1fr) minmax(0, 1fr)', gap: 16, alignItems: 'start' }}>
      <div style={{ ...carte, padding: 12 }}>
        <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap', color: MUT, fontSize: 12.5, marginBottom: 8 }}>
          <span style={{ minWidth: 0 }}>{m.agence} · {adresseDe(m.de)} · {jja(m.le)} {m.le.slice(11, 16)}</span>
          <button style={{ ...btn, padding: '2px 8px' }} onClick={() => onAgence(m.agenceId)}>↗ Fiche agence</button>
        </div>
        <div style={{ whiteSpace: 'pre-wrap', fontSize: 13.5, lineHeight: 1.5, maxHeight: 320, overflow: 'auto' }}>{m.texte}</div>
      </div>
      <div>
        {m.etat === 'bien' ? (
          <div style={{ ...carte, padding: 12, display: 'flex', gap: 8, alignItems: 'center', justifyContent: 'space-between', color: VERT }}>
            <span>✓ Bien créé depuis cette réponse</span><button style={btn} onClick={onBiens}>Biens à valider ›</button></div>
        ) : (
          <div style={{ background: champs ? OR_P : 'transparent', borderRadius: 12, padding: champs ? 12 : 0, color: OR_F }}>
            {champs && (
              <>
                <div style={{ fontSize: 13 }}>{det ? '🏠 Bien détecté — à vérifier' : '🏠 Le bien proposé — à compléter'}</div>
                <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(130px, 1fr))', gap: '6px 10px', margin: '8px 0 10px' }}>
                  {ch('adresse', 'Adresse')}{ch('cp', 'Code postal')}{ch('ville', 'Localité')}{ch('surface', 'Surface (m²)', true)}{ch('loyer', 'Loyer (€ / mois)', true)}
                  {ch('parking', 'Parking')}{ch('dispo', 'Disponible')}
                </div>
              </>
            )}
            {rep !== null && (
              <div style={{ marginBottom: 10 }}>
                <textarea autoFocus value={rep} onChange={(ev) => setRep(ev.target.value)} rows={6} style={{ ...champ, resize: 'vertical' }} />
                <div style={{ display: 'flex', gap: 6, marginTop: 6 }}>
                  <button style={btnP} disabled={occupe || !rep.trim()} onClick={() => void repondre()}>{occupe ? 'Envoi…' : `Envoyer à ${adresseDe(m.de)}`}</button>
                  <button style={btn} onClick={() => setRep(null)}>Annuler</button>
                </div>
              </div>
            )}
            <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', alignItems: 'center' }}>
              <button style={btnP} disabled={occupe} onClick={() => void enBien()}>{occupe ? '…' : champs ? '🏠 En faire un bien à valider' : '🏠 Un bien proposé…'}</button>
              {m.etat === '' && <button style={btn} onClick={() => void classer('rien')}>✗ Rien pour nous</button>}
              {(m.etat === 'rien' || m.etat === 'repondu') && <button style={btn} onClick={() => void classer('')}>↺ Remettre à traiter</button>}
              {rep === null && <button style={btn} onClick={() => setRep(m.lang === 'nl' ? 'Beste,\n\n\n\nMet vriendelijke groeten,\nL’Atelier By' : 'Bonjour,\n\n\n\nBien à vous,\nL’Atelier By')}>↩ Répondre</button>}
              <select value="" onChange={(ev) => void deplacer(Number(ev.target.value))} style={{ ...champ, width: 'auto', padding: '4px 6px', fontSize: 12.5 }} title="Ranger cette réponse sous un autre lieu de l’assistant">
                <option value="">⇄ Autre lieu…</option>
                {lieux.filter((l) => l.id !== x).map((l) => <option key={l.id} value={l.id}>{l.nom}</option>)}
              </select>
            </div>
          </div>
        )}
      </div>
    </div>
  )
}

/* ----------------------------------------------------------------------------------- les biens */

function TableBiens({ biens, lieu, expDe, onMaj, onFlash, onAgence, onEtudier, mapsKey, onLieuMaj }: {
  biens: ExpBienTout[]; lieu?: Expansion; expDe: (id: number) => Expansion | undefined; onMaj: () => Promise<void>; onFlash: (ok: boolean, m: string) => void
  onAgence: (id: number) => void; onEtudier: (lat: number, lng: number) => void; mapsKey: string; onLieuMaj: (x: Expansion) => void
}) {
  const [filtre, setFiltre] = useState<'valider' | 'visite' | 'retenu' | 'refuse'>('valider')
  const de = (b: ExpBienTout) => (b.statut === 'propose' || b.statut === 'a_etudier' ? 'valider' : b.statut)
  const n = (k: string) => biens.filter((b) => de(b) === k).length
  const liste = biens.filter((b) => de(b) === filtre)
  const [refus, setRefus] = useState<ExpBienTout | null>(null)
  const [visite, setVisite] = useState<{ id: number; jour: string; heure: string } | null>(null)
  const [valider, setValider] = useState<ExpBienTout | null>(null)
  const decider = async (b: ExpBienTout, p: { statut: BienStatut; motif?: string; visite?: string; prevenir?: boolean; objet?: string; texte?: string }) => {
    const r = await deciderBien(b.expansionId, b.id, p)
    if (!r.d) { onFlash(false, r.erreur); return false }
    await onMaj(); return true
  }
  const etudier = async (b: ExpBienTout) => {
    const r = await etudierBien(b, b.villeAgence)
    if (!r) { onFlash(false, 'Adresse introuvable : complétez l’adresse ou le code postal du bien'); return }
    onEtudier(r.lat, r.lng)
  }
  const amb = (v: React.ReactNode, mauvais: boolean) => (mauvais ? <span style={badge(OR_P, OR_F)}>{v}</span> : v)
  const pk = (p: string) => parseInt(p, 10) || 0
  const vValider = valider ? expDe(valider.expansionId) : undefined
  return (
    <>
      <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', alignItems: 'center', marginBottom: 10 }}>
        {([['valider', 'À valider'], ['visite', 'Visite prévue'], ['retenu', 'Validés'], ['refuse', 'Refusés']] as const).map(([k, l]) => (
          <button key={k} style={puce(filtre === k)} onClick={() => setFiltre(k)}>{l} <span style={{ opacity: 0.75 }}>{n(k)}</span></button>
        ))}
        <span style={{ color: MUT, fontSize: 12.5, marginLeft: 6 }} title="Les critères de la brochure « Emplacements » envoyée aux agences">
          Critères : {CRIT.surfMin}–{CRIT.surfMax} m² · {CRIT.parking} places · ≤ {CRIT.loyerMax.toLocaleString('fr-BE')} €/mois</span>
      </div>
      <div className="crm-ret-tab" style={{ overflowX: 'auto', border: `1px solid ${LIGNE}`, borderRadius: 12, background: '#fff' }}>
        <table style={{ width: '100%', minWidth: 1060, borderCollapse: 'collapse', tableLayout: 'fixed' }}>
          <colgroup><col /><col style={{ width: 150 }} />{!lieu && <col style={{ width: 100 }} />}<col style={{ width: 64 }} /><col style={{ width: 104 }} /><col style={{ width: 76 }} />
            <col style={{ width: 70 }} /><col style={{ width: 108 }} /><col style={{ width: 112 }} /><col style={{ width: 290 }} /></colgroup>
          <thead><tr><th style={th}>Bien</th><th style={th}>Agence</th>{!lieu && <th style={th}>Lieu</th>}<th style={{ ...th, textAlign: 'right' }}>m²</th>
            <th style={{ ...th, textAlign: 'right' }}>Loyer / mois</th><th style={{ ...th, textAlign: 'right' }}>Parking</th><th style={{ ...th, textAlign: 'right' }}>Distance</th>
            <th style={th}>Étude</th><th style={th}>Statut</th><th style={th} /></tr></thead>
          <tbody>
            {!liste.length && <tr><td colSpan={lieu ? 9 : 10} style={{ ...td, color: MUT }}>{biens.length ? 'Aucun bien ici.' : 'Aucun bien : ouvrez une réponse d’agence et « 🏠 En faire un bien à valider ».'}</td></tr>}
            {liste.map((b) => {
              const e = expDe(b.expansionId)
              const dist = b.lat !== null && b.lng !== null && e && e.lat !== null && e.lng !== null ? km(e.lat, e.lng, b.lat, b.lng) : null
              const titre = b.adresse ? `${b.adresse}${b.ville ? `, ${b.ville}` : ''}` : b.titre || b.ville || 'Bien'
              const st: [string, string, string] = b.statut === 'visite' ? [GRIS, SEC, `visite ${b.notes.match(/le (\d{2}\/\d{2})/)?.[1] ?? ''}`.trim()]
                : b.statut === 'retenu' ? ['#E7F1E8', VERT, b.oppId ? '✓ emplacement' : '✓ validé'] : b.statut === 'refuse' ? [GRIS, MUT, 'refusé'] : [OR_P, OR_F, 'à valider']
              return (
                <tr key={b.id}>
                  <td style={td} title={[titre, b.dispo ? `Disponible : ${b.dispo}` : '', b.notes].filter(Boolean).join('\n')}>{titre}</td>
                  <td style={td}><button onClick={() => onAgence(b.agenceId)} style={{ border: 0, background: 'none', padding: 0, font: 'inherit', cursor: 'pointer', color: '#1C1A17', maxWidth: '100%', overflow: 'hidden', textOverflow: 'ellipsis' }}>{b.agence}</button></td>
                  {!lieu && <td style={td}>{b.lieu}</td>}
                  <td style={{ ...td, textAlign: 'right' }}>{b.surface ? amb(b.surface, b.surface < CRIT.surfMin || b.surface > CRIT.surfMax) : '—'}</td>
                  <td style={{ ...td, textAlign: 'right' }}>{b.loyer ? amb(`${b.loyer.toLocaleString('fr-BE')} €`, b.loyer > CRIT.loyerMax) : b.prix ? `${b.prix.toLocaleString('fr-BE')} € (v.)` : '—'}</td>
                  <td style={{ ...td, textAlign: 'right' }}>{b.parking ? amb(b.parking.replace(' places', ''), pk(b.parking) < CRIT.parking) : '—'}</td>
                  <td style={{ ...td, textAlign: 'right' }}>{dist !== null ? `${dist.toFixed(1).replace('.', ',')} km` : '—'}</td>
                  <td style={td}><button style={{ ...btn, padding: '3px 8px' }} onClick={() => void etudier(b)} title="Ouvrir l’Étude de faisabilité sur ce bien : ménages, concurrence, CA estimé">🔎 Étudier</button></td>
                  <td style={td}><span style={badge(st[0], st[1], 96)} title={b.motif ? `Motif : ${b.motif}` : undefined}>{st[2]}</span></td>
                  <td style={{ ...td, overflow: 'visible' }}>
                    {visite?.id === b.id ? (
                      <span style={{ display: 'flex', gap: 4, alignItems: 'center' }}>
                        <input type="date" value={visite.jour} onChange={(ev) => setVisite({ ...visite, jour: ev.target.value })} style={{ ...champ, padding: '3px 6px', flex: 1 }} />
                        <input type="time" value={visite.heure} onChange={(ev) => setVisite({ ...visite, heure: ev.target.value })} style={{ ...champ, padding: '3px 6px', width: 82 }} />
                        <button style={btnP} disabled={!visite.jour} onClick={async () => { if (await decider(b, { statut: 'visite', visite: `${jja(visite.jour)}${visite.heure ? ` à ${visite.heure}` : ''}` })) setVisite(null) }}>OK</button>
                        <button style={btn} onClick={() => setVisite(null)}>✕</button>
                      </span>
                    ) : b.statut === 'retenu' || b.statut === 'refuse' ? (
                      <button style={btn} onClick={() => void decider(b, { statut: 'propose' })}>↺ Remettre à valider</button>
                    ) : (
                      <span style={{ display: 'flex', gap: 6 }}>
                        <button style={{ ...btnP, flex: 1 }} onClick={() => setValider(b)} title="Créer l’emplacement (Prospection) depuis ce bien ; le bien passe « Retenu »">✓ Valider → emplacement</button>
                        <button style={btn} onClick={() => setVisite({ id: b.id, jour: '', heure: '' })} title="Prévoir une visite">📅</button>
                        <button style={btn} onClick={() => setRefus(b)} title="Refuser ce bien">✗</button>
                      </span>
                    )}
                  </td>
                </tr>
              )
            })}
          </tbody>
        </table>
      </div>
      {refus && <RefusBien lang={expDe(refus.expansionId)?.lang ?? 'fr'} b={refus} onClose={() => setRefus(null)}
        onRefuser={async (p) => { if (await decider(refus, { statut: 'refuse', ...p })) { setRefus(null); onFlash(true, p.prevenir ? 'Bien refusé — l’agence est prévenue' : 'Bien refusé') } }} />}
      {valider && (
        <NouvelEmplacement kinds={KINDS} mapsKey={mapsKey} onClose={() => setValider(null)}
          initial={{ city: valider.ville || vValider?.communeLocale || vValider?.commune || '', postalCode: valider.cp || vValider?.cp || '', spot: valider.adresse,
            surface: valider.surface ? String(valider.surface) : '', lat: valider.lat ?? vValider?.lat ?? null, lng: valider.lng ?? vValider?.lng ?? null, kind: 'prospect', status: 'Prospection' } as Partial<Opportunity>}
          onCree={async (id) => {
            const r = await majBien(valider.id, { oppId: id, statut: 'retenu' })
            if (!r.d) onFlash(false, r.erreur)
            if (vValider && !vValider.oppId) {
              const x = await majExpansion(vValider.id, { oppId: id })
              if (x.d?.expansion) onLieuMaj(x.d.expansion)
            }
            onFlash(true, 'Emplacement créé depuis le bien — le bien passe « Retenu »'); await onMaj()
          }} />
      )}
    </>
  )
}

/* ----------------------------------------------------------------------------------- par lieu */

function TableLieux({ lieux, relanceJours, onLieu, onRelancer }: { lieux: ExpRetoursLieu[]; relanceJours: number; onLieu: (id: number) => void; onRelancer: (id: number) => void }) {
  if (!lieux.length) return <div style={{ ...carte, color: SEC }}>Aucun lieu n’a encore écrit aux agences.</div>
  const pct = (x: ExpRetoursLieu) => (x.ecrites ? Math.round(x.repondu / x.ecrites * 100) : 0)
  return (
    <div className="crm-ret-tab" style={{ overflowX: 'auto', border: `1px solid ${LIGNE}`, borderRadius: 12, background: '#fff' }}>
      <table style={{ width: '100%', minWidth: 1480, borderCollapse: 'collapse', tableLayout: 'fixed' }}>
        <colgroup><col style={{ minWidth: 130 }} /><col style={{ width: 52 }} /><col style={{ width: 64 }} /><col style={{ width: 60 }} /><col style={{ width: 150 }} /><col style={{ width: 104 }} /><col style={{ width: 120 }} /><col style={{ width: 52 }} />
          <col style={{ width: 100 }} /><col style={{ width: 104 }} /><col style={{ width: 140 }} />
          <col style={{ width: 104 }} /><col style={{ width: 56 }} /><col style={{ width: 80 }} /><col style={{ width: 80 }} /><col style={{ width: 80 }} /></colgroup>
        <thead><tr><th style={th}>Lieu</th><th style={th}>Langue</th><th style={th}>Envoyé</th><th style={{ ...th, textAlign: 'right' }}>Écrites</th><th style={th}>Réponses</th>
          <th style={th} title="Agences dont la messagerie a renvoyé l’accusé de lecture (sur celles à qui il a été demandé)">Accusé</th>
          <th style={th} title="Agences qui ont ouvert la brochure en lien (sur celles qui l’ont reçue en lien)">Brochure</th>
          <th style={{ ...th, textAlign: 'right' }}>Biens</th><th style={th}>À valider</th><th style={th}>Emplacements</th><th style={th} title={`Agences sans réponse depuis ${relanceJours} jours ou plus`}>Sans réponse</th>
          <th style={{ ...th, borderLeft: `1px solid ${LIGNE}` }} title="Publicité Meta (formulaire) de l’Assistant expansion">Pub Meta</th>
          <th style={{ ...th, textAlign: 'right' }} title="Prospects du formulaire, d’après Meta">Leads</th>
          <th style={{ ...th, textAlign: 'right' }} title="Fiches créées par la campagne du lieu (ouvertes / toutes)">Candidats</th>
          <th style={{ ...th, textAlign: 'right' }}>Dépense</th><th style={{ ...th, textAlign: 'right' }}>Coût/lead</th></tr></thead>
        <tbody>
          {lieux.map((x) => (
            <tr key={x.id} onClick={() => onLieu(x.id)} style={{ cursor: 'pointer' }} title="Voir les réponses de ce lieu">
              <td style={td}>{x.nom}</td>
              <td style={td}><span style={badge(GRIS, SEC, 32)}>{x.lang.toUpperCase()}</span></td>
              <td style={{ ...td, color: SEC }}>{jj(x.envoyeLe) || '—'}</td>
              <td style={{ ...td, textAlign: 'right' }}>{x.ecrites}</td>
              <td style={td}><span style={{ display: 'inline-block', width: 56, height: 6, background: GRIS, borderRadius: 3, overflow: 'hidden', verticalAlign: 'middle', marginRight: 8 }}>
                <i style={{ display: 'block', height: '100%', width: `${Math.min(100, pct(x))}%`, background: ACCENT }} /></span>{x.repondu} · {pct(x)} %</td>
              <td style={td}>{x.accuseDemande ? <span style={badge('#E6F0E8', '#3F7A52', 88)}>{x.lues ?? 0} · {Math.round((x.lues ?? 0) / x.accuseDemande * 100)} %</span> : <span style={{ color: MUT }}>—</span>}</td>
              <td style={td}>{x.lienEnvoye ? <span style={badge('#E6F0E8', '#3F7A52', 100)}>{x.brochure ?? 0} · {Math.round((x.brochure ?? 0) / x.lienEnvoye * 100)} %</span> : <span style={{ color: MUT }}>—</span>}</td>
              <td style={{ ...td, textAlign: 'right' }}>{x.biens || '—'}</td>
              <td style={td}>{x.aValider ? <span style={badge(OR_P, OR_F, 84)}>{x.aValider} à valider</span> : <span style={{ color: MUT }}>—</span>}</td>
              <td style={td}>{x.emplacements ? <span style={badge('#E7F1E8', VERT)}>✓ {x.emplacements}</span> : <span style={{ color: MUT }}>—</span>}</td>
              <td style={td} onClick={(ev) => ev.stopPropagation()}>{x.relancables
                ? <button style={{ ...btn, padding: '3px 9px' }} onClick={() => onRelancer(x.id)}>↻ Relancer les {x.relancables}</button>
                : <span style={{ color: MUT }}>{x.relancees ? `${x.relancees} relancée${x.relancees > 1 ? 's' : ''}` : x.ecrites ? 'trop tôt' : '—'}</span>}</td>
              <td style={{ ...td, borderLeft: `1px solid ${LIGNE}` }}><PubMeta x={x} /></td>
              <td style={{ ...td, textAlign: 'right' }}>{x.pub ? x.leads : <span style={{ color: MUT }}>—</span>}</td>
              <td style={{ ...td, textAlign: 'right' }} title={x.pub ? `${x.candidatsOuverts} ouvert${x.candidatsOuverts > 1 ? 's' : ''} sur ${x.candidats}` : undefined}>
                {x.pub ? (x.candidats ? <>{x.candidatsOuverts}<span style={{ color: MUT }}> / {x.candidats}</span></> : 0) : <span style={{ color: MUT }}>—</span>}</td>
              <td style={{ ...td, textAlign: 'right' }} title={x.pub && x.budgetJour ? `Budget : ${eur(x.budgetJour)} / jour pendant ${x.pubJours} jours` : undefined}>
                {x.pub ? eur(x.depense) : <span style={{ color: MUT }}>—</span>}</td>
              <td style={{ ...td, textAlign: 'right' }}>{x.pub && x.leads ? eur(x.depense / x.leads) : <span style={{ color: MUT }}>—</span>}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

const eur = (n: number) => `${n.toLocaleString('fr-BE', { minimumFractionDigits: n < 100 && n % 1 ? 2 : 0, maximumFractionDigits: n < 100 ? 2 : 0 })} €`

/** État de la publicité Meta du lieu : ✓ Active en vert, sinon son statut ; le détail au survol. */
function PubMeta({ x }: { x: ExpRetoursLieu }) {
  if (!x.pub) return <span style={{ color: MUT }} title="Aucune publicité Meta créée pour ce lieu">—</span>
  const s = x.metaStatut || 'Créée'
  const st = s === 'Active' ? badge('#E7F1E8', VERT, 86) : s === 'Refusée' ? badge('#F6E3E1', '#B3261E', 86) : s === 'En revue' ? badge(OR_P, OR_F, 86) : badge(GRIS, SEC, 86)
  const tip = [s === 'Active' ? 'Publicité active chez Meta' : `Publicité : ${s.toLowerCase()}`,
    x.pubDebut ? `début le ${jj(x.pubDebut)}${x.pubJours ? ` · ${x.pubJours} jours` : ''}` : '',
    x.budgetJour ? `${eur(x.budgetJour)} / jour` : '',
    x.impressions ? `${x.impressions.toLocaleString('fr-BE')} vues · ${x.clics.toLocaleString('fr-BE')} clics` : '',
    x.metaLuLe ? `relu chez Meta le ${jj(x.metaLuLe)}` : '', x.metaErreur].filter(Boolean).join('\n')
  return <span style={st} title={tip}>{s === 'Active' ? '✓ Active' : s}</span>
}

/* ------------------------------------------------------------------------------ fenêtres */

const fond: React.CSSProperties = { position: 'fixed', inset: 0, background: 'rgba(28,26,23,.35)', zIndex: 260, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16 }
function useEchap(fermer: () => void, actif = true) {
  useEffect(() => {
    if (!actif) return
    const k = (ev: KeyboardEvent) => { if (ev.key === 'Escape') { ev.stopPropagation(); fermer() } }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  }, [actif])
}

function RefusBien({ lang, b, onClose, onRefuser }: { lang: string; b: AgenceBien; onClose: () => void; onRefuser: (p: { motif: string; prevenir: boolean; objet: string; texte: string }) => Promise<void> }) {
  const L = lang === 'nl' ? 'nl' : 'fr'
  const [motif, setMotif] = useState(b.surface && b.surface < CRIT.surfMin ? 'petit' : b.loyer && b.loyer > CRIT.loyerMax ? 'cher' : 'autre')
  const [prevenir, setPrevenir] = useState(true)
  const [t, setT] = useState(() => texteRefus(L, b.adresse, motif))
  const [occupe, setOccupe] = useState(false)
  useEchap(onClose)
  const choisir = (k: string) => { setMotif(k); setT(texteRefus(L, b.adresse, k)) }
  return (
    <div className="crm-plein-fond" style={fond} onClick={onClose}>
      <div style={{ ...carte, width: 'min(520px, 100%)' }} onClick={(ev) => ev.stopPropagation()}>
        <div style={{ fontSize: 17, marginBottom: 10 }}>Refuser « {b.adresse || b.titre || b.ville} »</div>
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginBottom: 12 }}>
          {MOTIFS.map((m) => <button key={m.k} style={puce(motif === m.k)} onClick={() => choisir(m.k)}>{m.l}</button>)}
        </div>
        <label style={{ display: 'flex', gap: 8, alignItems: 'center', fontSize: 13.5, marginBottom: 8 }}>
          <input type="checkbox" checked={prevenir} onChange={(ev) => setPrevenir(ev.target.checked)} /> Prévenir l’agence ({L.toUpperCase()})</label>
        {prevenir && (
          <>
            <input value={t.objet} onChange={(ev) => setT({ ...t, objet: ev.target.value })} style={{ ...champ, marginBottom: 6 }} />
            <textarea value={t.texte} onChange={(ev) => setT({ ...t, texte: ev.target.value })} rows={9} style={{ ...champ, resize: 'vertical' }} />
          </>
        )}
        <div style={{ display: 'flex', gap: 6, justifyContent: 'flex-end', marginTop: 12 }}>
          <button style={btn} onClick={onClose}>Annuler</button>
          <button style={btnP} disabled={occupe || (prevenir && !t.texte.trim())} onClick={async () => {
            setOccupe(true); await onRefuser({ motif: MOTIFS.find((m) => m.k === motif)?.l ?? '', prevenir, objet: t.objet, texte: t.texte }); setOccupe(false)
          }}>{occupe ? '…' : prevenir ? 'Refuser et envoyer' : 'Refuser'}</button>
        </div>
      </div>
    </div>
  )
}

function RelanceAgences({ exp, liste, envoyeLe, onClose, onFlash, onFait }: {
  exp: Expansion; liste: ExpRelance[]; envoyeLe: string; onClose: () => void; onFlash: (ok: boolean, m: string) => void; onFait: () => void
}) {
  const lang = exp.lang === 'nl' ? 'nl' : 'fr'
  const [objet, setObjet] = useState(RELANCE[lang].objet)
  const [texte, setTexte] = useState(RELANCE[lang].texte)
  const [smsPret, setSmsPret] = useState(false)
  const [sms, setSms] = useState(false)
  const [apercu, setApercu] = useState<{ objet: string; texte: string } | null>(null)
  const [avance, setAvance] = useState('')
  useEffect(() => { void smsPretAgences().then((x) => { const p = !!x.d?.pret; setSmsPret(p); setSms(p) }) }, [])
  useEchap(onClose, !avance)
  const base = { expansionId: exp.id, mail: { objet, texte }, vars: { '{lieu}': exp.communeLocale || exp.commune, '{date}': jj(envoyeLe) }, brochure: true, relance: true as const, lang: lang as 'fr' | 'nl', ...lireSuiviEnvoi() }
  const voir = async () => {
    if (!liste[0]) return
    const x = await envoyerAgencesExpansion({ ...base, contacts: [liste[0].contactId], sms: false, apercu: true })
    const p = x.d?.resultats[0]
    if (p) setApercu({ objet: p.objet ?? '', texte: p.texte ?? '' }); else onFlash(false, x.erreur)
  }
  const envoyer = async () => {
    if (!window.confirm(`Relancer ${liste.length} agence${liste.length > 1 ? 's' : ''} pour « ${exp.nom} » ?`)) return
    let ok = 0, ko = 0
    for (let i = 0; i < liste.length; i += 5) {
      setAvance(`${i}/${liste.length}`)
      const x = await envoyerAgencesExpansion({ ...base, contacts: liste.slice(i, i + 5).map((c) => c.contactId), sms })
      if (!x.d) { onFlash(false, x.erreur); break }
      for (const y of x.d.resultats) { if (y.statut === 'envoye') ok++; else ko++ }
    }
    setAvance('')
    onFlash(ko === 0, `${ok} relance${ok > 1 ? 's' : ''} envoyée${ok > 1 ? 's' : ''}${ko ? ` · ${ko} non partie${ko > 1 ? 's' : ''}` : ''}`)
    onFait()
  }
  const mobiles = liste.filter((c) => c.mobile).length
  return (
    <div className="crm-plein-fond" style={fond} onClick={() => { if (!avance) onClose() }}>
      <div style={{ ...carte, width: 'min(600px, 100%)', maxHeight: '92vh', overflow: 'auto' }} onClick={(ev) => ev.stopPropagation()}>
        <div style={{ fontSize: 17 }}>Relancer {liste.length} agence{liste.length > 1 ? 's' : ''} · {exp.communeLocale || exp.nom}</div>
        <div style={{ color: MUT, fontSize: 12.5, margin: '2px 0 12px' }}>Écrites le {jj(envoyeLe)}, aucune réponse · e-mail en {lang.toUpperCase()} avec la brochure</div>
        <input value={objet} onChange={(ev) => setObjet(ev.target.value)} style={{ ...champ, marginBottom: 6 }} />
        <textarea value={texte} onChange={(ev) => setTexte(ev.target.value)} rows={10} style={{ ...champ, resize: 'vertical' }}
          title="{salutation}, {lieu}, {date} (le premier envoi) et {moi} sont remplis pour chaque agence" />
        <label style={{ display: 'flex', gap: 8, alignItems: 'center', fontSize: 13.5, margin: '8px 0' }} title={smsPret ? 'Le SMS « je vous ai envoyé un e-mail » de la prospection, aux mobiles seulement' : 'SMS non connecté (Paramètres → Connexions → SMS)'}>
          <input type="checkbox" disabled={!smsPret} checked={sms} onChange={(ev) => setSms(ev.target.checked)} /> + SMS aux mobiles ({mobiles})</label>
        <div style={{ maxHeight: 130, overflow: 'auto', fontSize: 12.5, color: SEC, borderTop: '1px solid rgba(34,34,34,.06)', paddingTop: 6 }}>
          {liste.map((c) => <div key={c.contactId} style={{ display: 'flex', gap: 8 }}><span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{c.agence} · {c.email}</span>
            <span style={{ width: 54, flex: '0 0 auto', color: MUT }}>{c.mobile ? 'mobile' : '—'}</span></div>)}
        </div>
        {apercu && <div style={{ background: PAN, borderRadius: 8, padding: 10, marginTop: 10, fontSize: 13, whiteSpace: 'pre-wrap' }}><div style={{ marginBottom: 6 }}>{apercu.objet}</div>{apercu.texte}</div>}
        <div style={{ display: 'flex', gap: 6, justifyContent: 'flex-end', marginTop: 12 }}>
          <button style={btn} disabled={!!avance} onClick={() => void voir()}>👁 Aperçu</button>
          <button style={btn} disabled={!!avance} onClick={onClose}>Annuler</button>
          <button style={btnP} disabled={!!avance || !liste.length || !texte.trim()} onClick={() => void envoyer()}>{avance ? `Envoi ${avance}…` : `Relancer les ${liste.length}`}</button>
        </div>
      </div>
    </div>
  )
}
