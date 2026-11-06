/**
 * Développement → Assistant expansion (client, 5 nov. 2026 : « suivant les points décidés dans le plan
 * d'expansion, envoyer les mails aux agences immobilières de la région avec la brochure dans la langue
 * désirée, ensuite créer une publicité Meta (formulaire) — tout interlié » ; maquette v2 validée : « 1 toutes
 * 2 Social 3 ASIMA, go » + « le lien ou l'upload de la vidéo, ou via quel post elle est renvoyée »).
 * Cinq étapes par point : 1 Le lieu (rayon 15 km, langue du lieu, emplacement rattaché ou créé à la
 * demande — jamais tout seul) · 2 Agences du rayon (Google, e-mails des sites, fiches ; contactées il y a
 * moins de 90 jours = inactives) · 3 E-mail + brochure (langue du lieu, SMS) · 4 Publicité Meta (10 €/j ×
 * 60 j, image, vidéo ou publication de la Page, formulaire 3 questions + code postal, créée EN PAUSE puis
 * publiée) · 5 Retours (réponses des agences rangées par lieu, biens à valider →
 * emplacement, refus, relance ; la publicité et ses candidats ; tous les lieux — lib/expansion_retours.php). Serveur : lib/expansion.php,
 * lib/meta_ads.php.
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import {
  agencesExpansion, chercherEmailsAgences, chercherEmailsPistes, creerAgencesDepuisPistes, creerExpansions, creerPubExpansion, deposerFichierProjet, envoyerAgencesExpansion,
  lireModeleAgences, lirePubExpansion, listerExpansions, potentielExpansion, lireGoogleConcurrents, type ExpPotentiel, type ExpConcurrent, listFichiersProjet, listOpportunities, majExpansion, publicationsPage, rechercherAgences,
  reprendreClesSocial, smsPretAgences, statutPubExpansion, suiviExpansion, supprimerExpansion, urlBrochureAgences, urlFichierProjet,
  type EnvoiAgenceResultat, type ExpAgence, type Expansion, type ExpListe, type ExpMedia, type ExpPub, type ExpPublication, type ExpSuivi,
  type FichierProjet, type ModeleAgences, type Opportunity, type ZoneRetenue,
  retoursExpansion, retoursLieux, classerRetour, bienDepuisRetour, repondreRetour, deciderBien, majBien, localiserLieu,
  type ExpRetours, type ExpRetourMail, type ExpBien, type ExpRetoursLieu, type AgenceBien,
} from './api'
import { bienDepuisMail, etudierBien } from './VueAgences'
import { infoCp, useTableCp, type TableCp } from './cpBelgique'
import { chargerContours, type Contour } from './contoursCp'
import { coutSms } from './EcrireGroupe'
import NouvelEmplacement from './NouvelEmplacement'
import { KINDS } from './Emplacements'
import { scoutingUrl } from './data'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const AMBRE = '#A0610A'
const MUT = '#7A736A'
const SEC = '#5C5852'
const LIGNE = 'rgba(34,34,34,.12)'
const GRIS = '#EDE7DE'

const btn: React.CSSProperties = { border: '0.5px solid transparent', background: GRIS, color: '#1C1A17', borderRadius: 8, padding: '5px 11px', fontSize: 13, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }
const btnP: React.CSSProperties = { ...btn, background: ACCENT, color: '#fff' }
const btnHaut: React.CSSProperties = { ...btnP, padding: '8px 16px', borderRadius: 8, fontSize: 14 }
const champ: React.CSSProperties = { border: `0.5px solid ${LIGNE}`, borderRadius: 8, padding: '6px 9px', fontSize: 13.5, fontFamily: 'inherit', background: '#fff', minWidth: 0, width: '100%', boxSizing: 'border-box' }
const carte: React.CSSProperties = { border: `0.5px solid ${LIGNE}`, borderRadius: 10, padding: '14px 16px', background: '#fff', marginBottom: 14 }
const titreCarte: React.CSSProperties = { fontSize: 12, fontWeight: 400, letterSpacing: '.06em', textTransform: 'uppercase', color: SEC, marginBottom: 10 }
const etiq: React.CSSProperties = { fontSize: 12, color: SEC, marginBottom: 4, display: 'block' }
const badge = (bg: string, fg: string, w?: number): React.CSSProperties => ({ display: 'inline-flex', alignItems: 'center', justifyContent: 'center', height: 20, padding: '0 6px', borderRadius: 6, fontSize: 11.5, fontWeight: 400, background: bg, color: fg, whiteSpace: 'nowrap', flex: '0 0 auto', boxSizing: 'border-box', ...(w ? { width: w } : {}) })
const B_OK = badge('#E7F1E8', VERT), B_AMB = badge('#FBF1E1', AMBRE), B_RUB = badge('#F6E8EA', ACCENT), B_GR = badge(GRIS, SEC)
const puce = (on: boolean): React.CSSProperties => ({ ...btn, background: on ? ACCENT : GRIS, color: on ? '#fff' : '#1C1A17' })

const ETAPES = ['Le lieu', 'Agences', 'E-mail + brochure', 'Publicité Meta', 'Retours']
const jja = (d: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d || ''); return m ? `${m[3]}/${m[2]}/${m[1]}` : '' }
const jj = (d: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d || ''); return m ? `${m[3]}/${m[2]}` : '' }
const plusJours = (d: string, n: number) => { const x = new Date(d.slice(0, 10) + 'T12:00:00'); x.setDate(x.getDate() + n); return x.toISOString().slice(0, 10) }
const eur = (n: number) => n.toLocaleString('fr-BE', { maximumFractionDigits: n < 100 ? 2 : 0 }) + ' €'
function km(a: number, b: number, c: number, d: number) {
  const r = Math.PI / 180, x = Math.sin((c - a) * r / 2) ** 2 + Math.cos(a * r) * Math.cos(c * r) * Math.sin((d - b) * r / 2) ** 2
  return 6371 * 2 * Math.atan2(Math.sqrt(x), Math.sqrt(1 - x))
}
const langCp = (cp: string) => { const n = parseInt(cp, 10) || 0; return (n >= 1500 && n <= 3999) || (n >= 8000 && n <= 9999) ? 'nl' : 'fr' }

/** Les codes postaux dont le centre est dans le rayon, du plus proche au plus loin. */
function cpsDuRayon(e: Expansion, contours: Contour[]): { cp: string; km: number }[] {
  if (e.lat === null || e.lng === null) return []
  return contours.map((c) => ({ cp: c.cp, km: km(e.lat!, e.lng!, c.lat, c.lng) })).filter((x) => x.km <= e.rayon).sort((a, b) => a.km - b.km)
}
/** Une commune par nom (le code postal le plus proche) — ce que la recherche Google interroge. */
function communesDuRayon(cps: { cp: string; km: number }[], t: TableCp | null): { nom: string; cp: string }[] {
  const vu = new Map<string, string>()
  for (const x of cps) { const i = infoCp(t, x.cp); if (i && !vu.has(i.commune)) vu.set(i.commune, x.cp) }
  return [...vu].map(([nom, cp]) => ({ nom, cp }))
}

export type PointExpansion = { commune: string; lat: number; lng: number; score?: number; ca?: number; cp?: string }

export default function VueExpansion({ points, onPointsLus, mapsKey, onFlash, onScouting, onAgence, onReglages, onEtudier, onAValider }: {
  /** Points envoyés par le plan d'expansion du Scouting (à créer ici), puis oubliés (onPointsLus). */
  points: PointExpansion[] | null
  onPointsLus: () => void
  mapsKey: string
  onFlash: (ok: boolean, msg: string) => void
  onScouting: () => void
  onAgence: (id: number) => void
  onReglages: () => void
  /** Ouvre l'Étude de faisabilité sur un point (un bien proposé par une agence). */
  onEtudier: (lat: number, lng: number) => void
  /** Le nombre de biens à valider (pastille du rail). */
  onAValider: (n: number) => void
}) {
  const [liste, setListe] = useState<ExpListe | null>(null)
  const [retours, setRetours] = useState<Record<number, ExpRetoursLieu>>({})
  const lireRetours = () => { void retoursLieux().then((r) => {
    if (!r.d) return
    setRetours(Object.fromEntries(r.d.lieux.map((l) => [l.id, l])))
    onAValider(r.d.lieux.reduce((t, l) => t + l.aValider, 0))
  }) }
  const [erreur, setErreur] = useState('')
  const [selId, setSelId] = useState<number | null>(null)
  const [etape, setEtape] = useState(0)
  const [contours, setContours] = useState<Contour[]>([])
  const [opps, setOpps] = useState<Opportunity[]>([])
  const [coches, setCoches] = useState<Set<number>>(new Set())
  const [nouveau, setNouveau] = useState<string | null>(null)
  const table = useTableCp()

  const relire = async (choisir?: number) => {
    const r = await listerExpansions()
    if (!r.d) { setErreur(r.erreur); return }
    setErreur(''); setListe(r.d)
    if (choisir) setSelId(choisir)
    else if (selId === null && r.d.expansions[0]) setSelId(r.d.expansions.find((x) => !x.archive)?.id ?? null)
  }
  useEffect(() => { void relire(); lireRetours(); void chargerContours().then(setContours).catch(() => setContours([])); void listOpportunities().then(setOpps) }, [])

  // Les points du plan d'expansion : un code postal (le contour le plus proche), puis créés.
  useEffect(() => {
    if (!points?.length || !contours.length) return
    const avecCp = points.map((p) => {
      let best = '', d = 1e9
      for (const c of contours) { const k = km(p.lat, p.lng, c.lat, c.lng); if (k < d) { d = k; best = c.cp } }
      return { nom: p.commune, commune: p.commune, cp: p.cp || best, lat: p.lat, lng: p.lng, score: p.score ?? null, ca: p.ca ?? null }
    })
    void (async () => {
      let premier = 0, n = 0, deja = 0
      for (let i = 0; i < avecCp.length; i += 30) {
        const r = await creerExpansions(avecCp.slice(i, i + 30), 'scouting')
        if (!r.d) { onFlash(false, r.erreur); break }
        n += r.d.ids.length; deja += r.d.deja.length
        if (!premier) premier = r.d.ids[0] || r.d.deja[0] || 0
      }
      onPointsLus()
      onFlash(true, `${n} point${n > 1 ? 's' : ''} du plan ajouté${n > 1 ? 's' : ''}${deja ? ` · ${deja} déjà là` : ''}`)
      await relire(premier || undefined); setEtape(0)
    })()
  }, [points, contours.length])

  const e = liste?.expansions.find((x) => x.id === selId) ?? null
  useEffect(() => { setCoches(new Set()) }, [selId])
  const cps = useMemo(() => (e ? cpsDuRayon(e, contours) : []), [e?.id, e?.lat, e?.lng, e?.rayon, contours])
  const communes = useMemo(() => communesDuRayon(cps, table), [cps, table])
  const remplacer = (x: Expansion) => setListe((l) => (l ? { ...l, expansions: l.expansions.map((y) => (y.id === x.id ? x : y)) } : l))
  const maj = async (p: Parameters<typeof majExpansion>[1]) => {
    if (!e) return
    const r = await majExpansion(e.id, p)
    if (r.d?.expansion) remplacer(r.d.expansion); else onFlash(false, r.erreur)
  }

  // Partir d'une zone candidate retenue du Scouting : son code postal = le contour le plus proche de son centre.
  const depuisZone = async (z: ZoneRetenue) => {
    if (z.expansionId) { setSelId(z.expansionId); setEtape(0); return }
    let cp = '', d = 1e9
    for (const c of contours) { const k = km(z.lat, z.lng, c.lat, c.lng); if (k < d) { d = k; cp = c.cp } }
    const r = await creerExpansions([{ nom: z.nom, commune: z.commune || z.nom, cp, lat: z.lat, lng: z.lng, score: z.score, ca: z.ca, candId: z.id }], 'scouting')
    if (!r.d) { onFlash(false, r.erreur); return }
    await relire(r.d.ids[0] || r.d.deja[0]); setEtape(0)
  }
  const ajouterManuel = async (cp: string) => {
    const i = infoCp(table, cp)
    const c = contours.find((x) => x.cp === cp)
    if (!i || !c) { onFlash(false, 'Code postal inconnu'); return }
    const r = await creerExpansions([{ commune: i.commune, cp, lat: c.lat, lng: c.lng }], 'manuel')
    if (!r.d) { onFlash(false, r.erreur); return }
    setNouveau(null)
    await relire(r.d.ids[0] || r.d.deja[0]); setEtape(0)
  }

  const fait = (k: number): boolean => {
    if (!e) return false
    if (k === 0) return e.lat !== null
    if (k === 1 || k === 2) return e.envoyes > 0
    if (k === 3) return !!e.meta.campaignId
    return false
  }
  const sousTitre = (k: number): string => {
    if (!e) return ''
    if (k === 0) return `${e.rayon} km · ${e.lang.toUpperCase()}`
    if (k === 1) return coches.size ? `${coches.size} choisi${coches.size > 1 ? 's' : ''}` : e.envoyes ? `${e.envoyes} écrite${e.envoyes > 1 ? 's' : ''}` : 'à chercher'
    if (k === 2) return e.envoyes ? `${e.envoyes} parti${e.envoyes > 1 ? 's' : ''}` : `langue du lieu : ${e.lang.toUpperCase()}`
    if (k === 3) return e.meta.campaignId ? (e.metaStatut || 'créée') : `${e.pub.budgetJour} €/j · ${e.pub.jours} j`
    const st = retours[e.id]
    if (!st || !st.ecrites) return e.prospects ? `${e.prospects} prospect${e.prospects > 1 ? 's' : ''}` : '—'
    return st.reponses ? `${st.repondu} rép.${st.aValider ? ` · ${st.aValider} à valider` : ''}` : 'aucune réponse'
  }

  return (
    <div className="crm-exp" style={{ display: 'grid', gridTemplateColumns: '290px minmax(0, 1fr)', gap: 22, alignItems: 'start' }}>
      <aside className="crm-exp-rail" style={{ position: 'sticky', top: 12 }}>
        <div style={{ fontSize: 12, letterSpacing: '.06em', textTransform: 'uppercase', color: MUT }}>Assistant expansion</div>
        <div style={{ fontSize: 20, fontWeight: 400, margin: '2px 0 12px' }}>{e ? e.nom : '—'}</div>
        {e && ETAPES.map((t, k) => (
          <button key={k} onClick={() => setEtape(k)} style={{ display: 'flex', gap: 10, alignItems: 'center', width: '100%', textAlign: 'left', border: 0, cursor: 'pointer', fontFamily: 'inherit',
            background: etape === k ? '#F6EDEE' : 'transparent', borderRadius: 8, padding: '8px 10px', marginBottom: 2 }}>
            <span style={{ width: 24, height: 24, borderRadius: '50%', flex: '0 0 auto', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 12, fontWeight: 400,
              background: etape === k ? ACCENT : fait(k) ? '#E7F1E8' : GRIS, color: etape === k ? '#fff' : fait(k) ? VERT : SEC }}>{fait(k) && etape !== k ? '✓' : k + 1}</span>
            <span style={{ minWidth: 0 }}>
              <span style={{ display: 'block', fontSize: 14, color: '#1C1A17' }}>{k === 1 && e ? `Agences ${e.rayon} km` : t}</span>
              <span style={{ display: 'block', fontSize: 12, color: MUT }}>{sousTitre(k)}</span>
            </span>
            {k === 4 && !!retours[e.id]?.nonTraitees && <span style={{ marginLeft: 'auto', color: ACCENT, fontSize: 13 }} title="Réponses d’agences à traiter">{retours[e.id].nonTraitees}</span>}
          </button>
        ))}
        <div style={{ fontSize: 12, letterSpacing: '.06em', textTransform: 'uppercase', color: MUT, margin: '18px 0 6px' }}
          title="Les zones retenues dans l'Étude de faisabilité (Scouting → fiche d'une zone → « Retenir ») : l'assistant part de l'une d'elles">Zones candidates retenues</div>
        {liste && !(liste.zones ?? []).length && <div style={{ color: MUT, fontSize: 13, marginBottom: 6 }}>Aucune zone retenue. <button style={{ ...btn, padding: '3px 8px' }} onClick={onScouting}>Étude de faisabilité ›</button></div>}
        <div style={{ maxHeight: 300, overflow: 'auto' }}>
          {(liste?.zones ?? []).map((z) => {
            const lie = z.expansionId ? liste?.expansions.find((x) => x.id === z.expansionId) : undefined
            return (
              <div key={z.id} style={{ display: 'flex', gap: 8, alignItems: 'center', padding: '6px 10px', borderRadius: 8, background: lie && lie.id === selId ? '#F6EDEE' : 'transparent' }}>
                <span style={{ ...badge(z.score >= 70 ? '#E7F1E8' : z.score >= 50 ? '#FBF1E1' : GRIS, z.score >= 70 ? VERT : z.score >= 50 ? '#A0610A' : SEC, 34) }} title="Score d'opportunité du Scouting (sur 100)">{z.score}</span>
                <span style={{ minWidth: 0, flex: 1 }}>
                  <span style={{ display: 'block', fontSize: 14, color: '#1C1A17', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }} title={z.nom}>{z.nom}</span>
                  <span style={{ display: 'block', fontSize: 12, color: MUT, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                    {[z.commune !== z.nom ? z.commune : '', z.ca ? `${Math.round(z.ca / 1000)} k€` : '', lie ? (lie.meta.campaignId ? 'pub créée' : lie.envoyes ? `${lie.envoyes} agences` : 'en cours') : ''].filter(Boolean).join(' · ')}
                  </span>
                </span>
                <button style={{ ...(lie ? btn : btnP), padding: '4px 9px', flex: '0 0 auto' }} disabled={!contours.length && !lie}
                  title={lie ? 'Ouvrir le lieu de l’assistant parti de cette zone' : 'Démarrer l’assistant depuis cette zone (agences du rayon, e-mail, publicité)'}
                  onClick={() => void depuisZone(z)}>{lie ? 'Ouvrir ›' : 'Démarrer'}</button>
              </div>
            )
          })}
        </div>
        <div style={{ fontSize: 12, letterSpacing: '.06em', textTransform: 'uppercase', color: MUT, margin: '18px 0 6px' }}>Expansions</div>
        {!liste && !erreur && <div style={{ color: MUT, fontSize: 13 }}>Lecture…</div>}
        {erreur && <div style={{ color: ACCENT, fontSize: 13 }}>⚠ {erreur} <button style={btn} onClick={() => void relire()}>Réessayer</button></div>}
        {liste && liste.expansions.length === 0 && <div style={{ color: MUT, fontSize: 13, marginBottom: 8 }}>Aucun lieu.</div>}
        <div style={{ maxHeight: 360, overflow: 'auto' }}>
          {liste?.expansions.filter((x) => !x.archive).map((x) => (
            <button key={x.id} onClick={() => { setSelId(x.id); setEtape(x.meta.campaignId || retours[x.id]?.reponses ? 4 : x.envoyes ? 3 : 0) }} style={{ display: 'flex', gap: 10, alignItems: 'center', width: '100%', textAlign: 'left',
              border: 0, cursor: 'pointer', fontFamily: 'inherit', background: x.id === selId ? '#F6EDEE' : 'transparent', borderRadius: 8, padding: '6px 10px' }}>
              <span style={{ width: 24, height: 24, borderRadius: '50%', flex: '0 0 auto', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 12, fontWeight: 400,
                background: x.meta.campaignId ? '#E7F1E8' : x.id === selId ? ACCENT : GRIS, color: x.meta.campaignId ? VERT : x.id === selId ? '#fff' : SEC }}>{x.nom.slice(0, 1).toUpperCase()}</span>
              <span style={{ minWidth: 0, flex: 1 }}>
                <span style={{ display: 'block', fontSize: 14, color: '#1C1A17', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{x.nom}</span>
                <span style={{ display: 'block', fontSize: 12, color: MUT }}>
                  {retours[x.id]?.reponses ? `${retours[x.id].repondu} rép.${retours[x.id].aValider ? ` · ${retours[x.id].aValider} à valider` : ''}`
                    : x.meta.campaignId ? `pub ${x.metaStatut.toLowerCase() || 'créée'}${x.prospects ? ` · ${x.prospects} prospects` : ''}` : x.envoyes ? `${x.envoyes} agences écrites` : 'à faire'}
                </span>
              </span>
              <span style={badge(GRIS, SEC, 30)}>{x.lang.toUpperCase()}</span>
            </button>
          ))}
        </div>
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginTop: 10 }}>
          <button style={btn} onClick={onScouting} title="Ouvrir l'Étude de faisabilité : « Plan d'expansion » → « ✦ Assistant expansion » envoie ses points ici">＋ Depuis le plan d'expansion</button>
          {nouveau === null ? <button style={btn} onClick={() => setNouveau('')}>＋ Un lieu</button> : (
            <span style={{ display: 'flex', gap: 6, alignItems: 'center' }}>
              <input autoFocus value={nouveau} onChange={(ev) => setNouveau(ev.target.value.replace(/\D/g, '').slice(0, 4))} placeholder="Code postal" style={{ ...champ, width: 110 }}
                onKeyDown={(ev) => { if (ev.key === 'Enter' && nouveau.length === 4) void ajouterManuel(nouveau); if (ev.key === 'Escape') setNouveau(null) }} />
              <span style={{ fontSize: 12, color: SEC, minWidth: 0 }}>{nouveau.length === 4 ? infoCp(table, nouveau)?.commune ?? '?' : ''}</span>
              <button style={btnP} disabled={nouveau.length !== 4} onClick={() => void ajouterManuel(nouveau)}>Ajouter</button>
            </span>
          )}
        </div>
      </aside>

      <main style={{ minWidth: 0 }}>
        {!e ? (
          <div style={{ ...carte, color: SEC }}>Choisissez un lieu, ou ajoutez-en un depuis le plan d'expansion de l'Étude de faisabilité.</div>
        ) : etape === 0 ? (
          <EtapeLieu e={e} cps={cps} communes={communes} opps={opps} mapsKey={mapsKey} onMaj={maj} onSuite={() => setEtape(1)} onOpps={() => void listOpportunities().then(setOpps)}
            onSupprimer={async () => {
              if (!window.confirm(`Retirer « ${e.nom} » de l'assistant ?`)) return
              const r = e.meta.campaignId ? await majExpansion(e.id, { archive: true }) : await supprimerExpansion(e.id)
              if (!r.d) { onFlash(false, r.erreur); return }
              setSelId(null); await relire()
            }} />
        ) : etape === 1 ? (
          <EtapeAgences e={e} communes={communes} cps={cps.map((x) => x.cp)} coches={coches} setCoches={setCoches} onFlash={onFlash} onAgence={onAgence} onSuite={() => setEtape(2)} />
        ) : etape === 2 ? (
          <EtapeEmail e={e} coches={coches} onMaj={maj} onFlash={onFlash} onEnvoye={() => { setCoches(new Set()); void relire(e.id) }} onSuite={() => setEtape(3)} onAgences={() => setEtape(1)} />
        ) : etape === 3 ? (
          <EtapePub e={e} liste={liste!} onMaj={maj} onRemplacer={remplacer} onFlash={onFlash} onReglages={onReglages} onRelire={() => void relire(e.id)} onSuite={() => setEtape(4)} />
        ) : (
          <EtapeRetours e={e} onMaj={maj} onFlash={onFlash} onAgence={onAgence} onEtudier={onEtudier} onRemplacer={remplacer} onStats={lireRetours} mapsKey={mapsKey}
            onLieu={(id) => { setSelId(id) }} />
        )}
      </main>
    </div>
  )
}

/* ---------------------------------------------------------------------- 1. le lieu */

function CarteRayon({ lat, lng, rayon, nom, points, pins }: { lat: number; lng: number; rayon: number; nom: string; points?: { lat: number; lng: number; titre: string }[]
  /** Concurrents numérotés (étape 1), cerclés à la couleur de leur note Google. */
  pins?: { lat: number; lng: number; n: number; couleur: string; titre: string }[] }) {
  const boite = useRef<HTMLDivElement>(null)
  const carteRef = useRef<L.Map | null>(null)
  const calque = useRef<L.LayerGroup | null>(null)
  useEffect(() => {
    if (!boite.current || carteRef.current) return
    const m = L.map(boite.current, { preferCanvas: true, zoomControl: true, attributionControl: true }).setView([lat, lng], 11)
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18, attribution: '© OpenStreetMap', opacity: 0.85 }).addTo(m)
    carteRef.current = m; calque.current = L.layerGroup().addTo(m)
    return () => { m.remove(); carteRef.current = null }
  }, [])
  useEffect(() => {
    const m = carteRef.current, g = calque.current
    if (!m || !g) return
    g.clearLayers()
    L.circle([lat, lng], { radius: rayon * 1000, color: ACCENT, weight: 1.5, dashArray: '5 5', fillColor: ACCENT, fillOpacity: 0.07 }).addTo(g)
    L.circleMarker([lat, lng], { radius: 7, color: '#fff', weight: 2, fillColor: ACCENT, fillOpacity: 1 }).bindTooltip(nom, { permanent: true, direction: 'right', offset: [8, 0] }).addTo(g)
    for (const p of points ?? []) L.circleMarker([p.lat, p.lng], { radius: 4, color: '#1C1A17', weight: 1, fillColor: '#fff', fillOpacity: 1 }).bindTooltip(p.titre).addTo(g)
    for (const p of pins ?? []) L.marker([p.lat, p.lng], { icon: L.divIcon({ className: '', iconSize: [22, 22], iconAnchor: [11, 11],
      html: `<span style="display:flex;align-items:center;justify-content:center;width:22px;height:22px;box-sizing:border-box;border-radius:50%;background:#fff;border:2px solid ${p.couleur};color:#1C1A17;font:11px 'Gotham UI',system-ui">${p.n}</span>` }) }).bindTooltip(p.titre).addTo(g)
    m.fitBounds(L.latLng(lat, lng).toBounds(rayon * 2000), { padding: [10, 10] })
    setTimeout(() => m.invalidateSize(), 50)
  }, [lat, lng, rayon, nom, points?.length, pins?.map((p) => p.n + p.couleur).join()])
  return <div ref={boite} style={{ height: 320, borderRadius: 10, overflow: 'hidden', border: `0.5px solid ${LIGNE}`, background: '#EDE7DE' }} />
}

function EtapeLieu({ e, cps, communes, opps, mapsKey, onMaj, onSuite, onOpps, onSupprimer }: {
  e: Expansion; cps: { cp: string; km: number }[]; communes: { nom: string; cp: string }[]; opps: Opportunity[]; mapsKey: string
  onMaj: (p: Parameters<typeof majExpansion>[1]) => Promise<void>; onSuite: () => void; onOpps: () => void; onSupprimer: () => void
}) {
  const [creer, setCreer] = useState(false)
  // L'étude de potentiel déjà faite (client, 6 nov. 2026 — maquette C) : CA prévu, score expliqué, concurrents, photos.
  const [pot, setPot] = useState<ExpPotentiel | null>(null)
  const [potErr, setPotErr] = useState('')
  const [lecture, setLecture] = useState<{ fait: number; total: number; erreur?: string } | null>(null)
  const lirePot = async () => { const r = await potentielExpansion(e.id); if (r.d) { setPot(r.d); setPotErr('') } else setPotErr(r.erreur) }
  useEffect(() => { setPot(null); void lirePot() }, [e.id, e.rayon])   // eslint-disable-line react-hooks/exhaustive-deps
  const conc = pot?.concurrents ?? []
  const sansGoogle = conc.filter((c) => !c.googleLe && c.nom && !/sans nom/i.test(c.nom))
  const relireGoogle = async () => {
    const lot = sansGoogle.slice(0, 40)
    if (!lot.length || lecture) return
    setLecture({ fait: 0, total: lot.length })
    for (let i = 0; i < lot.length; i += 10) {
      const r = await lireGoogleConcurrents(lot.slice(i, i + 10).map((c) => ({ id: c.id, name: c.nom, lat: c.lat, lng: c.lng })))
      if (!r.d || r.d.erreur) { setLecture({ fait: i, total: lot.length, erreur: r.d?.erreur || r.erreur }); await lirePot(); return }
      setLecture({ fait: Math.min(lot.length, i + 10), total: lot.length })
    }
    await lirePot(); setLecture(null)
  }
  const couleurNote = (n?: number | null) => (n == null ? '#B8B2A8' : n >= 4.5 ? VERT : n >= 4 ? '#B0792A' : '#B3261E')
  const pins = conc.slice(0, 30).map((c, i) => ({ lat: c.lat, lng: c.lng, n: i + 1, couleur: couleurNote(c.note), titre: `${i + 1}. ${c.nom}${c.note != null ? ` — ★ ${(c.note ?? 0).toFixed(1).replace('.', ',')} (${c.avis ?? 0} avis)` : ''} · ${c.km.toFixed(1).replace('.', ',')} km` }))
  const z = pot?.zone ?? null
  const kEur = (n: number) => `${Math.round(n / 1000).toLocaleString('fr-BE')} k€`
  const rangTxt = (r: number) => (r === 1 ? '1re' : `${r}e`)
  const barres = z ? [
    { l: 'Ménages', v: z.menages.toLocaleString('fr-BE'), c: z.cmp.menages, tip: 'Ménages de la zone étudiée' },
    { l: 'Marché de la boulangerie', v: `${(z.marche / 1e6).toLocaleString('fr-BE', { maximumFractionDigits: 1 })} M€`, c: z.cmp.marche, tip: 'Dépense annuelle des ménages de la zone en boulangerie' },
    { l: `Concurrence (${z.boulangeries}, dont ${z.fortes} forte${z.fortes > 1 ? 's' : ''})`, v: z.cmp.fortes.part >= 67 ? 'faible' : z.cmp.fortes.part >= 34 ? 'modérée' : 'forte', c: z.cmp.fortes, tip: 'Moins il y a de boulangeries fortes, plus la barre est pleine' },
    { l: 'Emprise visée', v: `${z.emprise.toLocaleString('fr-BE', { maximumFractionDigits: 1 })} %`, c: z.cmp.emprise, tip: 'Part du marché de la zone que le magasin peut prendre' },
    { l: 'CA au m²', v: `${z.caM2.toLocaleString('fr-BE')} €`, c: z.cmp.caM2, tip: 'CA estimé rapporté à la surface' },
  ] : []
  const opp = opps.find((o) => o.id === e.oppId)
  const actifs = opps.filter((o) => !o.archived || o.id === e.oppId)
  return (
    <div>
      <h2 style={{ fontSize: 26, fontWeight: 400, margin: '0 0 4px' }}>Le lieu</h2>
      <div style={{ color: SEC, marginBottom: 16, fontSize: 14 }}>
        {[e.source === 'scouting' ? 'Point du plan d’expansion' : 'Lieu ajouté', `${e.communeLocale || e.commune} (${e.cp})`, z ? `CA prévu ${kEur(z.caHt)} HT` : e.ca ? `CA estimé ${Math.round(e.ca / 1.06 / 1000)} k€ HT` : '', z ? `score ${z.score}` : e.score !== null ? `score ${e.score}` : ''].filter(Boolean).join(' · ')}
      </div>
      <div className="crm-exp-2col" style={{ display: 'grid', gridTemplateColumns: 'minmax(0, 1.25fr) minmax(0, 1fr)', gap: 16, alignItems: 'start' }}>
        <div>
          <div style={carte}>
            <div style={titreCarte} title="Aucun emplacement n'est créé tout seul : rattachez le lieu à un emplacement existant, ou créez-le quand un bien se présente. Les leads de la publicité rejoignent alors cet emplacement.">Emplacement</div>
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
              <button style={puce(!e.oppId)} onClick={() => void onMaj({ oppId: null })}>Aucun pour l'instant</button>
              <select value={e.oppId ?? ''} onChange={(ev) => void onMaj({ oppId: ev.target.value ? Number(ev.target.value) : null })} style={{ ...champ, width: 'auto', maxWidth: 320 }}>
                <option value="">Rattacher à un emplacement existant…</option>
                {actifs.map((o) => <option key={o.id} value={o.id}>{o.city}{o.spot ? ' — ' + o.spot : ''}{o.postalCode ? ` (${o.postalCode})` : ''}</option>)}
              </select>
              <button style={btn} onClick={() => setCreer(true)}>＋ Créer l'emplacement</button>
            </div>
            {opp && <div style={{ marginTop: 10, fontSize: 13 }}><span style={B_OK} title="Les leads de la publicité rejoignent cet emplacement">📍 {opp.city}</span></div>}
          </div>
          <div style={carte}>
            <div style={titreCarte} title="Le rayon vaut pour les agences ET pour la publicité">Rayon</div>
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
              {[5, 10, 15, 20, 25].map((r) => <button key={r} style={puce(e.rayon === r)} onClick={() => void onMaj({ rayon: r, pub: { ...e.pub, rayon: r } })}>{r} km</button>)}
            </div>
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(3, minmax(0, 1fr))', gap: 10, marginTop: 14, fontSize: 13.5 }}>
              <div><span style={etiq}>Communes</span><b>{communes.length}</b></div>
              <div><span style={etiq}>Codes postaux</span><b>{cps.length}</b></div>
              <div>
                <span style={etiq} title="Langue de l'e-mail, de la brochure et de la publicité — d'après le code postal ; modifiable">Langue du lieu</span>
                <span style={{ display: 'inline-flex', gap: 4 }}>
                  {(['fr', 'nl'] as const).map((l) => <button key={l} style={{ ...puce(e.lang === l), padding: '2px 9px' }} onClick={() => void onMaj({ lang: l })}>{l.toUpperCase()}</button>)}
                </span>
                {e.lang !== langCp(e.cp) && <span style={{ ...B_AMB, marginLeft: 6 }} title={`Le code postal ${e.cp} dit ${langCp(e.cp).toUpperCase()}`}>≠ CP</span>}
              </div>
            </div>
          </div>
          {/* Le potentiel : CA prévu, score et ce qui le fait, comparé aux zones retenues */}
          <div style={carte}>
            {z ? (<>
              <div style={{ display: 'flex', alignItems: 'center', gap: 22, flexWrap: 'wrap' }}>
                <div title="Le CA du modèle de l’Étude de faisabilité (TTC) ramené hors TVA (÷ 1,06, TVA boulangerie)">
                  <div style={{ ...titreCarte, marginBottom: 4 }}>CA prévu</div>
                  <div style={{ fontSize: 32, fontWeight: 700, letterSpacing: '-.01em', fontVariantNumeric: 'tabular-nums' }}>{kEur(z.caHt)}</div>
                  <div style={{ fontSize: 12.5, color: MUT }}>HT / an · {kEur(z.caTtc)} TTC · {rangTxt(z.cmp.ca.rang)} des {z.zones} zones</div>
                </div>
                <div title={`Score de l’Étude de faisabilité — ${rangTxt(z.rangScore)} des ${z.zones} zones retenues`}
                  style={{ width: 92, height: 92, borderRadius: '50%', flex: '0 0 auto', background: `conic-gradient(${ACCENT} ${z.score}%, ${GRIS} 0)`, display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                  <div style={{ width: 72, height: 72, borderRadius: '50%', background: '#fff', display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'center' }}>
                    <span style={{ fontSize: 24, fontWeight: 700, lineHeight: 1 }}>{z.score}</span><span style={{ fontSize: 11, color: MUT }}>score</span>
                  </div>
                </div>
                <div style={{ flex: 1 }} />
                <a href={scoutingUrl({ lat: e.lat, lng: e.lng, cp: e.cp, lieu: e.commune })} target="_blank" rel="noopener noreferrer" style={{ ...btn, textDecoration: 'none', border: `1px solid ${LIGNE}`, background: '#fff' }}
                  title={`« ${z.nom} » — étude du ${z.le.split('-').reverse().join('/')}`}>⤢ Voir l’étude</a>
              </div>
              <div style={{ ...titreCarte, margin: '14px 0 4px' }} title="Chaque barre : la place de cette zone parmi les zones retenues (barre pleine = la meilleure)">Ce qui fait le score · comparé aux {z.zones} zones retenues</div>
              {barres.map((b) => (
                <div key={b.l} title={`${b.tip} — ${rangTxt(b.c.rang)} des ${z.zones} zones`} style={{ display: 'grid', gridTemplateColumns: 'minmax(0, 1fr) 96px minmax(0, 1.3fr) 46px', gap: 10, alignItems: 'center', padding: '7px 0', borderTop: '1px solid rgba(34,34,34,.06)', fontSize: 13 }}>
                  <span style={{ color: SEC }}>{b.l}</span>
                  <span style={{ textAlign: 'right', fontVariantNumeric: 'tabular-nums' }}>{b.v}</span>
                  <span style={{ height: 6, borderRadius: 3, background: GRIS, overflow: 'hidden' }}><span style={{ display: 'block', height: '100%', width: `${Math.max(3, b.c.part)}%`, background: ACCENT }} /></span>
                  <span style={{ fontSize: 11.5, color: MUT, textAlign: 'right' }}>{rangTxt(b.c.rang)}/{z.zones}</span>
                </div>
              ))}
            </>) : (
              <div style={{ fontSize: 13, color: MUT }}>{pot ? 'Aucune étude de potentiel pour ce point : faites-la dans l’Étude de faisabilité (zone retenue).' : potErr ? `⚠ ${potErr}` : 'Lecture de l’étude…'}
                {pot && e.lat !== null && <a href={scoutingUrl({ lat: e.lat, lng: e.lng, cp: e.cp, lieu: e.commune })} target="_blank" rel="noopener noreferrer" style={{ marginLeft: 8, color: ACCENT }}>Étude de faisabilité ↗</a>}</div>
            )}
          </div>
          <div style={{ display: 'flex', gap: 8, justifyContent: 'space-between' }}>
            <button style={{ ...btn, color: ACCENT }} onClick={onSupprimer}>{e.meta.campaignId ? 'Archiver ce lieu' : 'Retirer ce lieu'}</button>
            <button style={btnHaut} onClick={onSuite} disabled={e.lat === null}>Chercher les agences du rayon →</button>
          </div>
        </div>
        <div>
          {e.lat !== null && e.lng !== null ? <CarteRayon lat={e.lat} lng={e.lng} rayon={e.rayon} nom={e.communeLocale || e.commune} pins={pins} />
            : <div style={{ ...carte, color: ACCENT }}>⚠ Lieu non situé : code postal inconnu.</div>}
          {/* Les concurrents du rayon, numérotés comme sur la carte */}
          {pot && (
            <div style={{ ...carte, marginTop: 14 }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 6 }}>
                <span style={{ ...titreCarte, marginBottom: 0, flex: 1 }} title="Boulangeries et pâtisseries relevées par l’Étude de faisabilité (OpenStreetMap) dans le rayon, la plus proche d’abord">Concurrents sur la carte · {conc.length}</span>
                <span style={{ fontSize: 11, color: MUT, whiteSpace: 'nowrap' }}><span style={{ color: VERT }}>●</span> ≥ 4,5 <span style={{ color: '#B0792A' }}>●</span> 4–4,5 <span style={{ color: '#B3261E' }}>●</span> &lt; 4</span>
              </div>
              {!conc.length && <div style={{ fontSize: 13, color: MUT }}>Aucune boulangerie relevée dans {pot.rayon} km{pot.zone ? '' : ' (relevés de l’Étude de faisabilité absents pour ce secteur ?)'}.</div>}
              <div style={{ maxHeight: 380, overflowY: 'auto' }}>
                {conc.map((c, i) => (
                  <div key={c.id} title={c.extraits?.[0]?.texte ? `« ${c.extraits[0].texte} »` : c.adresse}
                    style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '7px 0', borderTop: '1px solid rgba(34,34,34,.06)', fontSize: 13, opacity: /CLOSED/i.test(c.statut ?? '') ? .5 : 1 }}>
                    <span style={{ width: 22, height: 22, borderRadius: '50%', boxSizing: 'border-box', border: `2px solid ${couleurNote(c.note)}`, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 11, flex: '0 0 auto' }}>{i + 1}</span>
                    <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                      {c.url ? <a href={c.url} target="_blank" rel="noopener noreferrer" style={{ color: '#1C1A17', textDecoration: 'none' }}>{c.nom}</a> : c.nom}
                      {/CLOSED/i.test(c.statut ?? '') && <span style={{ ...B_GR, marginLeft: 6 }}>fermé</span>}
                    </span>
                    <span style={{ width: 52, flex: '0 0 auto', textAlign: 'right' }}>{c.note != null ? <><span style={{ color: '#B0792A' }}>★</span> {(c.note ?? 0).toFixed(1).replace('.', ',')}</> : <span style={{ color: MUT }}>—</span>}</span>
                    <span style={{ width: 62, flex: '0 0 auto', textAlign: 'right', fontSize: 12, color: MUT }}>{c.avis != null ? `${c.avis} avis` : ''}</span>
                    <span style={{ width: 52, flex: '0 0 auto', textAlign: 'right', fontVariantNumeric: 'tabular-nums' }}>{c.km.toFixed(1).replace('.', ',')} km</span>
                  </div>
                ))}
              </div>
            </div>
          )}
        </div>
      </div>
      {/* Les photos des concurrents (Google), et la lecture de ceux que l'étude n'a pas encore lus */}
      {pot && conc.length > 0 && (
        <div style={carte}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 10, flexWrap: 'wrap' }}>
            <span style={{ ...titreCarte, marginBottom: 0, flex: 1 }}>Photos des concurrents · Google</span>
            {lecture && <span style={{ fontSize: 12, color: lecture.erreur ? ACCENT : MUT }}>{lecture.erreur ? `⚠ ${lecture.erreur}` : `Lecture ${lecture.fait}/${lecture.total}…`}</span>}
            {sansGoogle.length > 0 && (
              <button style={{ ...btn, border: `1px solid ${LIGNE}`, background: '#fff' }} disabled={!!lecture && !lecture.erreur || !pot.google} onClick={() => void relireGoogle()}
                title={pot.google ? 'Note, avis et photo de Google pour les concurrents que l’étude n’a pas encore lus (gardés 30 jours)' : 'Clé Google absente : Paramètres → Connexions → Données du réseau'}>
                ↻ Lire les avis et photos ({Math.min(40, sansGoogle.length)} concurrent{sansGoogle.length > 1 ? 's' : ''}, ≈ {Math.min(40, sansGoogle.length) * 2} appels)</button>
            )}
          </div>
          {conc.some((c) => c.photo)
            ? <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(170px, 1fr))', gap: 12 }}>
                {conc.map((c, i) => c.photo ? (
                  <div key={c.id} title={c.photoAuteur ? `Photo : ${c.photoAuteur} (Google)` : 'Photo Google'}>
                    <img src={c.photo} alt={c.nom} style={{ display: 'block', width: '100%', height: 110, objectFit: 'cover', borderRadius: 8, background: GRIS }} />
                    <div style={{ fontSize: 12, marginTop: 5, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{i + 1}. {c.nom}</div>
                    <div style={{ fontSize: 11.5, color: MUT }}>{c.note != null ? <><span style={{ color: '#B0792A' }}>★</span> {(c.note ?? 0).toFixed(1).replace('.', ',')} · {c.avis ?? 0} avis</> : '—'} · {c.km.toFixed(1).replace('.', ',')} km</div>
                  </div>
                ) : null)}
              </div>
            : <div style={{ fontSize: 13, color: MUT }}>{sansGoogle.length ? 'Pas encore de photo : lisez les avis et photos chez Google.' : 'Google n’a pas de photo de ces boulangeries.'}</div>}
        </div>
      )}
      {creer && (
        <NouvelEmplacement kinds={KINDS} mapsKey={mapsKey} onClose={() => setCreer(false)}
          initial={{ city: e.communeLocale || e.commune, postalCode: e.cp, lat: e.lat, lng: e.lng, kind: 'prospect', status: 'Prospection' } as Partial<Opportunity>}
          onCree={(id) => { void onMaj({ oppId: id }); onOpps() }} />
      )}
    </div>
  )
}

/* ------------------------------------------------------------------- 2. les agences */

function EtapeAgences({ e, communes, cps, coches, setCoches, onFlash, onAgence, onSuite }: {
  e: Expansion; communes: { nom: string; cp: string }[]; cps: string[]; coches: Set<number>; setCoches: (s: Set<number>) => void
  onFlash: (ok: boolean, m: string) => void; onAgence: (id: number) => void; onSuite: () => void
}) {
  const [ag, setAg] = useState<ExpAgence[] | null>(null)
  const [occupe, setOccupe] = useState('')
  const stop = useRef(false)
  const lire = async (cocherActifs = false) => {
    const r = await agencesExpansion(e.id, cps)
    if (!r.d) { onFlash(false, r.erreur); return }
    setAg(r.d.agences)
    if (cocherActifs) setCoches(new Set(r.d.agences.flatMap((a) => a.contacts.filter((c) => !c.inactif).map((c) => c.id))))
  }
  useEffect(() => { void lire(coches.size === 0) }, [e.id, e.rayon, cps.length])

  const chercher = async () => {
    stop.current = false
    let nouv = 0
    for (let i = 0; i < communes.length; i += 4) {
      if (stop.current) break
      setOccupe(`Google : ${Math.min(i + 4, communes.length)} / ${communes.length} communes`)
      const r = await rechercherAgences(communes.slice(i, i + 4))
      if (!r.d) { onFlash(false, r.erreur); break }
      nouv += r.d.nouvelles
      if (r.d.erreurs.length) onFlash(false, r.d.erreurs[0])
    }
    setOccupe(''); onFlash(true, `${nouv} nouvelle${nouv > 1 ? 's' : ''} agence${nouv > 1 ? 's' : ''} trouvée${nouv > 1 ? 's' : ''}`)
    await lire()
  }
  const sansFiche = (ag ?? []).filter((a) => a.agenceId === null)
  // « Rechercher les e-mails des agences sans e-mail » (client, 6 nov. 2026) : les pistes Google sans fiche (site lu
  // pour la première fois) ET les fiches déjà créées dont aucun contact n'a d'adresse (leur site, sinon l'adresse
  // générale de la fiche). « Relire » reprend celles où rien n'a été trouvé ou dont le site n'a pas répondu.
  const ficheSansMail = (a: ExpAgence) => a.agenceId !== null && !a.contacts.some((c) => (c.email ?? '').trim() !== '')
  const pisteALire = (a: ExpAgence, relire: boolean) => a.agenceId === null && !a.email && !!a.site && (relire ? a.emailEtat === 'absent' || a.emailEtat === 'erreur' : !a.emailEtat)
  const ficheALire = (a: ExpAgence, relire: boolean) => ficheSansMail(a) && (relire ? (a.emailEtat === 'absent' || a.emailEtat === 'erreur') && !!a.site : !a.emailEtat)
  const aChercher = (ag ?? []).filter((a) => pisteALire(a, false) || ficheALire(a, false))
  const aRelire = (ag ?? []).filter((a) => pisteALire(a, true) || ficheALire(a, true))
  const aCreer = sansFiche.filter((a) => a.email)
  const emails = async (liste: ExpAgence[]) => {
    stop.current = false
    const pistes = liste.filter((a) => a.agenceId === null).map((a) => a.placeId)
    const fiches = liste.filter((a) => a.agenceId !== null).map((a) => a.agenceId as number)
    let trouves = 0, fait = 0
    const total = pistes.length + fiches.length
    for (let i = 0; i < pistes.length && !stop.current; i += 6) {
      setOccupe(`E-mails des sites : ${fait + Math.min(6, pistes.length - i)} / ${total}`)
      const r = await chercherEmailsPistes(pistes.slice(i, i + 6))
      if (!r.d) { onFlash(false, r.erreur); stop.current = true; break }
      fait += r.d.resultats.length; trouves += r.d.resultats.filter((x) => x.email).length
    }
    for (let i = 0; i < fiches.length && !stop.current; i += 6) {
      setOccupe(`E-mails des sites : ${fait + Math.min(6, fiches.length - i)} / ${total}`)
      const r = await chercherEmailsAgences(fiches.slice(i, i + 6))
      if (!r.d) { onFlash(false, r.erreur); break }
      fait += r.d.resultats.length; trouves += r.d.resultats.filter((x) => x.email).length
    }
    setOccupe('')
    onFlash(trouves > 0, `${trouves} e-mail${trouves > 1 ? 's' : ''} trouvé${trouves > 1 ? 's' : ''} sur ${fait} agence${fait > 1 ? 's' : ''}${trouves && pistes.length ? ' — « Créer les fiches » pour les nouvelles' : ''}`)
    // Les contacts devenus joignables rejoignent les destinataires.
    const connus = new Set((ag ?? []).flatMap((a) => a.contacts.filter((c) => !c.inactif).map((c) => c.id)))
    const r2 = await agencesExpansion(e.id, cps)
    if (r2.d) {
      setAg(r2.d.agences)
      const s2 = new Set(coches)
      for (const a of r2.d.agences) for (const c of a.contacts) if (!c.inactif && !connus.has(c.id)) s2.add(c.id)
      setCoches(s2)
    }
  }
  const creer = async () => {
    setOccupe('Création des fiches…')
    const r = await creerAgencesDepuisPistes(aCreer.map((a) => a.placeId))
    setOccupe('')
    if (!r.d) { onFlash(false, r.erreur); return }
    onFlash(true, `${r.d.creees} fiche${r.d.creees > 1 ? 's' : ''} créée${r.d.creees > 1 ? 's' : ''}${r.d.deja ? ` · ${r.d.deja} déjà connue${r.d.deja > 1 ? 's' : ''}` : ''}`)
    const avant = new Set(coches)
    const r2 = await agencesExpansion(e.id, cps)
    if (r2.d) {
      setAg(r2.d.agences)
      for (const a of r2.d.agences) for (const c of a.contacts) if (!c.inactif && !(ag ?? []).some((x) => x.contacts.some((y) => y.id === c.id))) avant.add(c.id)
      setCoches(avant)
    }
  }
  const basculer = (id: number) => { const s = new Set(coches); if (s.has(id)) s.delete(id); else s.add(id); setCoches(s) }
  const actifs = (ag ?? []).flatMap((a) => a.contacts.filter((c) => !c.inactif))
  const inactifs = (ag ?? []).flatMap((a) => a.contacts.filter((c) => c.inactif)).length
  // Une liste trop longue (client, 6 nov. 2026 : « la liste est trop longue ») : chaque agence a UN état, un filtre en
  // puces avec son compteur, une recherche et 25 lignes à la fois.
  type EtatAg = 'joignable' | 'creer' | 'sans' | 'ecrite'
  const etatAg = (a: ExpAgence): EtatAg => {
    if (a.contacts.some((c) => !c.inactif)) return 'joignable'
    if (a.agenceId === null) return a.email ? 'creer' : 'sans'
    return a.contacts.some((c) => c.inactif && !/sans e-mail/i.test(c.raison ?? '')) ? 'ecrite' : 'sans'
  }
  const FILTRES: { k: EtatAg | 'toutes'; l: string; tip: string }[] = [
    { k: 'joignable', l: 'Joignables', tip: 'Un contact avec e-mail, pas écrit depuis 90 jours : il peut recevoir l’e-mail' },
    { k: 'creer', l: 'À créer', tip: 'Trouvées par Google, e-mail lu sur leur site : « Créer les fiches » les rend joignables' },
    { k: 'sans', l: 'Sans e-mail', tip: 'Pas de site, e-mail introuvable ou à chercher, contact sans adresse : « Chercher les e-mails manquants » lit leur site' },
    { k: 'ecrite', l: 'Déjà écrites', tip: 'Écrites il y a moins de 90 jours (ici ou pour un autre lieu), ou « Ne reçoit pas »' },
    { k: 'toutes', l: 'Toutes', tip: 'Toutes les agences du rayon' },
  ]
  const compte = (k: EtatAg | 'toutes') => (ag ?? []).filter((a) => k === 'toutes' || etatAg(a) === k).length
  const [filtre, setFiltre] = useState<EtatAg | 'toutes' | null>(null)
  const filtreEff: EtatAg | 'toutes' = filtre ?? (compte('joignable') ? 'joignable' : compte('creer') ? 'creer' : 'toutes')
  const [cherche, setCherche] = useState('')
  const [nbVus, setNbVus] = useState(25)
  useEffect(() => { setNbVus(25) }, [filtreEff, cherche])
  const q = cherche.trim().toLowerCase()
  const vues = (ag ?? []).filter((a) => (filtreEff === 'toutes' || etatAg(a) === filtreEff)
    && (!q || [a.nom, a.ville, a.cp, a.email, ...a.contacts.flatMap((c) => [c.nom, c.email])].some((x) => (x ?? '').toLowerCase().includes(q))))

  return (
    <div>
      <h2 style={{ fontSize: 26, fontWeight: 400, margin: '0 0 4px' }}>Agences à {e.rayon} km</h2>
      <div style={{ color: SEC, marginBottom: 16, fontSize: 14 }}>
        {communes.length} communes · {ag ? `${ag.length} agences` : 'lecture…'} · {actifs.length} contacts joignables{inactifs ? ` · ${inactifs} inactifs` : ''}
      </div>
      <div style={{ ...carte, display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
        <button style={btnP} disabled={!!occupe || !communes.length} onClick={() => void chercher()} title="Google Places, « agence immobilière à <commune> » / « immokantoor in <commune> » ; une commune cherchée il y a moins de 30 jours est passée">🔎 Chercher sur Google ({communes.length} communes)</button>
        <button style={btn} disabled={!!occupe || !aChercher.length} onClick={() => void emails(aChercher)} title="Lit la page d'accueil et la page contact du site de chaque agence sans e-mail : celles trouvées par Google et les fiches dont aucun contact n'a d'adresse">🔎 Chercher les e-mails manquants ({aChercher.length})</button>
        {aRelire.length > 0 && <button style={btn} disabled={!!occupe} onClick={() => void emails(aRelire)} title="Relit le site des agences où aucun e-mail n'a été trouvé ou dont le site n'a pas répondu">↻ Relire les introuvables ({aRelire.length})</button>}
        <button style={btn} disabled={!!occupe || !aCreer.length} onClick={() => void creer()}>＋ Créer les fiches ({aCreer.length})</button>
        {occupe && <><span style={{ fontSize: 13, color: SEC }}>{occupe}</span><button style={btn} onClick={() => { stop.current = true }}>■ Arrêter</button></>}
      </div>
      <div style={carte}>
        <div style={{ display: 'flex', gap: 8, alignItems: 'center', marginBottom: 8 }}>
          <div style={{ ...titreCarte, marginBottom: 0, flex: 1 }} title="Un contact écrit il y a moins de 90 jours (ici ou pour un autre lieu) est inactif : il ne reçoit pas deux fois la même demande">Destinataires</div>
          <button style={btn} onClick={() => setCoches(new Set(actifs.map((c) => c.id)))}>Tout cocher</button>
          <button style={btn} onClick={() => setCoches(new Set())}>Tout décocher</button>
        </div>
        {ag && ag.length > 0 && (
          <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', alignItems: 'center', marginBottom: 8 }}>
            {FILTRES.map((f) => {
              const n = compte(f.k), on = filtreEff === f.k
              return (
                <button key={f.k} title={f.tip} onClick={() => setFiltre(f.k)} disabled={!n && f.k !== 'toutes'}
                  style={{ ...btn, display: 'inline-flex', gap: 6, alignItems: 'center', background: on ? ACCENT : '#fff', color: on ? '#fff' : n ? '#1C1A17' : MUT, border: `1px solid ${on ? ACCENT : 'rgba(34,34,34,.12)'}` }}>
                  {f.l}<span style={{ fontSize: 12, opacity: .8, fontVariantNumeric: 'tabular-nums' }}>{n}</span>
                </button>
              )
            })}
            <input value={cherche} onChange={(ev) => setCherche(ev.target.value)} placeholder="Rechercher une agence, une ville, un e-mail…" style={{ ...champ, width: 260, marginLeft: 'auto' }} />
          </div>
        )}
        {!ag && <div style={{ color: MUT }}>Lecture…</div>}
        {ag && ag.length === 0 && <div style={{ color: MUT }}>Aucune agence dans le rayon : lancez la recherche Google.</div>}
        {ag && ag.length > 0 && !vues.length && <div style={{ color: MUT, padding: '8px 0' }}>Aucune agence {q ? 'ne correspond à la recherche' : 'dans ce filtre'}.</div>}
        {vues.slice(0, nbVus).map((a) => (
          <div key={(a.agenceId ?? '') + a.placeId} style={{ borderTop: `0.5px solid ${LIGNE}`, padding: '7px 0' }}>
            <div style={{ display: 'flex', gap: 10, alignItems: 'center' }}>
              <span style={{ width: 22, flex: '0 0 auto' }} />
              <span style={{ flex: 1, minWidth: 0, fontSize: 14, fontWeight: 400 }}>
                {a.agenceId ? <button onClick={() => onAgence(a.agenceId!)} style={{ border: 0, background: 'none', padding: 0, font: 'inherit', color: '#1C1A17', cursor: 'pointer', textAlign: 'left' }}>{a.nom}</button> : a.nom}
                <span style={{ color: MUT, fontWeight: 400, fontSize: 12.5 }}> · {[a.cp, a.ville].filter(Boolean).join(' ')}{a.note ? ` · ${a.note.toFixed(1)} ★` : ''}</span>
              </span>
              <span style={{ width: 60, flex: '0 0 auto', textAlign: 'right', fontSize: 12.5, color: SEC }}>{a.km !== null ? `${a.km.toFixed(1)} km` : ''}</span>
              <span style={{ width: 150, flex: '0 0 auto', display: 'flex', justifyContent: 'flex-end' }}>
                {a.agenceId === null && a.email ? <span style={badge(GRIS, SEC, 150)} title={a.email}>à créer · e-mail trouvé</span>
                  : (a.agenceId === null || ficheSansMail(a)) && (a.emailEtat === 'absent' ? <span style={badge(GRIS, MUT, 150)} title={a.site}>e-mail introuvable</span>
                    : a.emailEtat === 'erreur' ? <span style={badge(GRIS, MUT, 150)} title={a.site}>site illisible</span>
                      : a.site && !a.emailEtat ? <span style={badge(GRIS, SEC, 150)} title={a.site}>e-mail à chercher</span>
                        : a.agenceId !== null && !a.emailEtat ? <span style={badge(GRIS, SEC, 150)}>e-mail à chercher</span> : <span style={badge(GRIS, MUT, 150)}>pas de site</span>)}
              </span>
            </div>
            {a.contacts.map((c) => (
              <div key={c.id} style={{ display: 'flex', gap: 10, alignItems: 'center', padding: '4px 0', opacity: c.inactif ? 0.55 : 1 }}>
                <input type="checkbox" disabled={c.inactif} checked={coches.has(c.id)} onChange={() => basculer(c.id)} style={{ width: 22, flex: '0 0 auto', accentColor: ACCENT }} />
                <span style={{ flex: 1, minWidth: 0, fontSize: 13, color: SEC, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{[c.nom, c.email].filter(Boolean).join(' · ') || '—'}</span>
                <span style={{ width: 60, flex: '0 0 auto' }} />
                <span style={{ width: 150, flex: '0 0 auto', display: 'flex', justifyContent: 'flex-end' }}>
                  {c.inactif ? <span style={badge(GRIS, MUT, 150)} title={c.raison}>{c.raison}</span> : <span style={badge('#E7F1E8', VERT, 150)}>joignable</span>}
                </span>
              </div>
            ))}
          </div>
        ))}
        {vues.length > nbVus && (
          <div style={{ borderTop: `0.5px solid ${LIGNE}`, paddingTop: 10, display: 'flex', gap: 8, alignItems: 'center' }}>
            <span style={{ fontSize: 12.5, color: MUT, flex: 1 }}>{nbVus} sur {vues.length}</span>
            <button style={btn} onClick={() => setNbVus((n) => n + 25)}>Voir 25 de plus</button>
            <button style={btn} onClick={() => setNbVus(vues.length)}>Tout voir</button>
          </div>
        )}
      </div>
      <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
        <button style={btnHaut} onClick={onSuite}>E-mail + brochure aux {coches.size} →</button>
      </div>
    </div>
  )
}

/* ---------------------------------------------------------------- 3. e-mail + brochure */

function EtapeEmail({ e, coches, onMaj, onFlash, onEnvoye, onSuite, onAgences }: {
  e: Expansion; coches: Set<number>; onMaj: (p: Parameters<typeof majExpansion>[1]) => Promise<void>; onFlash: (ok: boolean, m: string) => void
  onEnvoye: () => void; onSuite: () => void; onAgences: () => void
}) {
  const [modele, setModele] = useState<ModeleAgences | null>(null)
  const [objet, setObjet] = useState(''); const [texte, setTexte] = useState(''); const [sms, setSms] = useState('')
  const [brochure, setBrochure] = useState(true); const [avecSms, setAvecSms] = useState(false); const [smsPret, setSmsPret] = useState(false)
  const [apercu, setApercu] = useState<EnvoiAgenceResultat | null>(null)
  const [envoi, setEnvoi] = useState<{ n: number; total: number; res: EnvoiAgenceResultat[] } | null>(null)
  const L2 = e.lang
  useEffect(() => {
    void lireModeleAgences().then((r) => {
      if (!r.d) return
      setModele(r.d)
      setObjet(e.mail?.objet || r.d.mail[L2].objet); setTexte(e.mail?.texte || r.d.mail[L2].texte.replace(/\{ville\}/g, '{lieu}')); setSms(e.mail?.sms || r.d.sms[L2].texte)
      if (e.mail?.brochure === false) setBrochure(false)
    })
    void smsPretAgences().then((r) => { const p = !!r.d?.pret; setSmsPret(p); setAvecSms(p && e.mail?.avecSms !== false) })
  }, [e.id, L2])
  const garder = () => void onMaj({ mail: { objet, texte, sms, brochure, avecSms } })
  const ids = [...coches]
  const vars = { '{lieu}': e.communeLocale || e.commune }
  const voir = async () => {
    if (!ids.length) return
    const r = await envoyerAgencesExpansion({ expansionId: e.id, contacts: ids.slice(0, 1), lang: L2, mail: { objet, texte }, vars, brochure, sms: avecSms, smsTexte: sms, apercu: true })
    if (!r.d) { onFlash(false, r.erreur); return }
    setApercu(r.d.resultats[0] ?? null)
  }
  const envoyer = async () => {
    if (!ids.length || !window.confirm(`Envoyer l'e-mail${brochure ? ' et la brochure' : ''} (${L2.toUpperCase()}) à ${ids.length} contact${ids.length > 1 ? 's' : ''}${avecSms ? ', puis le SMS' : ''} ?`)) return
    garder()
    const res: EnvoiAgenceResultat[] = []
    setEnvoi({ n: 0, total: ids.length, res })
    for (let i = 0; i < ids.length; i += 5) {
      const r = await envoyerAgencesExpansion({ expansionId: e.id, contacts: ids.slice(i, i + 5), lang: L2, mail: { objet, texte }, vars, brochure, sms: avecSms, smsTexte: sms })
      if (!r.d) { onFlash(false, r.erreur); break }
      res.push(...r.d.resultats)
      setEnvoi({ n: Math.min(i + 5, ids.length), total: ids.length, res: [...res] })
    }
    const ok = res.filter((x) => x.statut === 'envoye').length
    onFlash(ok > 0, `${ok} e-mail${ok > 1 ? 's' : ''} parti${ok > 1 ? 's' : ''}${res.length - ok ? ` · ${res.length - ok} non parti${res.length - ok > 1 ? 's' : ''}` : ''}`)
    onEnvoye()
  }
  const cout = coutSms(sms)
  return (
    <div>
      <h2 style={{ fontSize: 26, fontWeight: 400, margin: '0 0 4px' }}>E-mail + brochure</h2>
      <div style={{ color: SEC, marginBottom: 16, fontSize: 14 }}>
        Langue du lieu : <b>{L2 === 'nl' ? 'néerlandais' : 'français'}</b> · {ids.length} destinataire{ids.length > 1 ? 's' : ''}{e.envoyes ? ` · ${e.envoyes} déjà écrite${e.envoyes > 1 ? 's' : ''}` : ''}
      </div>
      {!modele ? <div style={{ color: MUT }}>Lecture du modèle…</div> : (
        <div className="crm-exp-2col" style={{ display: 'grid', gridTemplateColumns: 'minmax(0, 1.4fr) minmax(0, 1fr)', gap: 16, alignItems: 'start' }}>
          <div style={carte}>
            <div style={titreCarte} title="{salutation} {prenom} {nom} {agence} {ville} {moi} {lieu} — modifié ici pour ce lieu seulement ; le modèle se règle dans Agences → ✉ Envoi">E-mail · {L2.toUpperCase()}</div>
            <label style={etiq}>Objet</label>
            <input value={objet} onChange={(ev) => setObjet(ev.target.value)} onBlur={garder} style={{ ...champ, marginBottom: 10 }} />
            <label style={etiq}>Texte</label>
            <textarea value={texte} onChange={(ev) => setTexte(ev.target.value)} onBlur={garder} rows={14} style={{ ...champ, resize: 'vertical', lineHeight: 1.45 }} />
            <div style={{ display: 'flex', gap: 14, flexWrap: 'wrap', alignItems: 'center', marginTop: 10, fontSize: 13.5 }}>
              <label style={{ display: 'flex', gap: 6, alignItems: 'center' }}><input type="checkbox" checked={brochure} onChange={(ev) => { setBrochure(ev.target.checked) }} onBlur={garder} style={{ accentColor: ACCENT }} />Joindre la brochure ({L2.toUpperCase()})</label>
              <a href={urlBrochureAgences(L2)} target="_blank" rel="noreferrer" style={{ ...btn, textDecoration: 'none' }}>👁 Brochure</a>
            </div>
          </div>
          <div>
            <div style={carte}>
              <div style={titreCarte}>SMS après l'e-mail</div>
              <label style={{ display: 'flex', gap: 6, alignItems: 'center', fontSize: 13.5, marginBottom: 8, opacity: smsPret ? 1 : 0.5 }} title={smsPret ? '' : 'SMS non connecté (Paramètres → Connexions → SMS)'}>
                <input type="checkbox" disabled={!smsPret} checked={avecSms} onChange={(ev) => setAvecSms(ev.target.checked)} onBlur={garder} style={{ accentColor: ACCENT }} />Envoyer aussi le SMS (mobiles seulement)
              </label>
              <textarea value={sms} disabled={!avecSms} onChange={(ev) => setSms(ev.target.value)} onBlur={garder} rows={3} style={{ ...champ, resize: 'vertical' }} />
              <div style={{ fontSize: 12, color: cout.parts > 1 ? AMBRE : MUT, marginTop: 4 }}>{[...sms].length} caractères · {cout.parts} SMS{cout.unicode ? ' · accents hors GSM' : ''}</div>
            </div>
            <div style={carte}>
              <div style={titreCarte}>Envoi</div>
              {ids.length === 0 ? <div style={{ fontSize: 13.5, color: SEC, marginBottom: 10 }}>Aucun destinataire coché. <button style={btn} onClick={onAgences}>‹ Agences</button></div> : null}
              <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                <button style={btn} disabled={!ids.length} onClick={() => void voir()}>👁 Aperçu</button>
                <button style={btnP} disabled={!ids.length || !!(envoi && envoi.n < envoi.total)} onClick={() => void envoyer()}>Envoyer aux {ids.length}</button>
              </div>
              {envoi && (
                <div style={{ marginTop: 10, fontSize: 13 }}>
                  <div style={{ color: SEC, marginBottom: 6 }}>{envoi.n} / {envoi.total}</div>
                  {envoi.res.map((r) => (
                    <div key={r.id} style={{ display: 'flex', gap: 8, alignItems: 'center', padding: '2px 0' }}>
                      <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{r.agence}</span>
                      <span style={r.statut === 'envoye' ? badge('#E7F1E8', VERT, 84) : badge('#F6E8EA', ACCENT, 84)} title={r.erreur || ''}>{r.statut === 'envoye' ? 'parti' : r.statut === 'exclu' ? 'ne reçoit pas' : r.statut === 'sans_email' ? 'sans e-mail' : 'échec'}</span>
                      <span style={badge(GRIS, SEC, 70)}>{r.sms === 'envoye' ? 'SMS ✓' : r.sms === 'fixe' ? 'fixe' : r.sms ? 'SMS —' : '—'}</span>
                    </div>
                  ))}
                  {envoi.n >= envoi.total && <button style={{ ...btnHaut, marginTop: 10 }} onClick={onSuite}>Publicité Meta →</button>}
                </div>
              )}
            </div>
            {apercu && (
              <div style={carte}>
                <div style={{ ...titreCarte, display: 'flex' }}><span style={{ flex: 1 }}>Aperçu · {apercu.agence}</span><button style={btn} onClick={() => setApercu(null)}>✕</button></div>
                <div style={{ fontWeight: 400, fontSize: 14, marginBottom: 6 }}>{apercu.objet}</div>
                <div style={{ whiteSpace: 'pre-wrap', fontSize: 13, color: '#1C1A17', maxHeight: 280, overflow: 'auto' }}>{apercu.texte}</div>
              </div>
            )}
          </div>
        </div>
      )}
      {e.envoyes > 0 && !envoi && <div style={{ display: 'flex', justifyContent: 'flex-end' }}><button style={btnHaut} onClick={onSuite}>Publicité Meta →</button></div>}
    </div>
  )
}

/* ---------------------------------------------------------------- 4. la publicité Meta */

function EtapePub({ e, liste, onMaj, onRemplacer, onFlash, onReglages, onRelire, onSuite }: {
  e: Expansion; liste: ExpListe; onMaj: (p: Parameters<typeof majExpansion>[1]) => Promise<void>; onRemplacer: (x: Expansion) => void
  onFlash: (ok: boolean, m: string) => void; onReglages: () => void; onRelire: () => void; onSuite: () => void
}) {
  const [p, setP] = useState<ExpPub>(e.pub)
  const [occupe, setOccupe] = useState('')
  const [fichiers, setFichiers] = useState<FichierProjet[] | null>(null)
  const [posts, setPosts] = useState<ExpPublication[] | null>(null)
  const [progres, setProgres] = useState(0)
  useEffect(() => { setP(e.pub) }, [e.id])
  const cree = !!e.meta.campaignId
  const opp = e.oppId ?? 0
  const media = p.media ?? { type: '' }
  const fin = plusJours(p.debut, Math.max(1, p.jours) - 1)
  const garder = (n: ExpPub = p) => void onMaj({ pub: n })
  const changer = (x: Partial<ExpPub>, sauver = false) => { const n = { ...p, ...x }; setP(n); if (sauver) garder(n) }
  const choisirMedia = (m: ExpMedia) => changer({ media: m }, true)
  useEffect(() => {
    if (media.type === 'image' || media.type === 'video') void listFichiersProjet(opp).then(setFichiers)
    if (media.type === 'post' && posts === null) void publicationsPage().then((r) => { if (r.d) setPosts(r.d.publications); else { setPosts([]); onFlash(false, r.erreur) } })
  }, [media.type, opp])
  const deposer = async (f: File, type: 'image' | 'video') => {
    setProgres(1)
    const r = await deposerFichierProjet(opp, f, 'photos', (x) => setProgres(Math.max(1, x)))
    setProgres(0)
    if (!r.ok || !r.ref) { onFlash(false, r.error || 'dépôt impossible'); return }
    if (r.fichiers) setFichiers(r.fichiers)
    choisirMedia({ type, ref: r.ref, opp, nom: f.name })
  }
  const meta = liste.meta
  const reprendre = async () => {
    setOccupe('Reprise des clés…')
    const r = await reprendreClesSocial()
    setOccupe('')
    if (!r.d) { onFlash(false, r.erreur); return }
    onFlash(true, 'Clés de Social & Ads reprises dans le CRM'); onRelire()
  }
  const creer = async () => {
    garder()
    if (!window.confirm(`Créer chez Meta (EN PAUSE) : formulaire, campagne « Recrutement · ${e.nom} », ${p.budgetJour} €/jour du ${jja(p.debut)} au ${jja(fin)} (${eur(p.budgetJour * p.jours)}), rayon ${p.rayon} km ?`)) return
    setOccupe('Création chez Meta…')
    await majExpansion(e.id, { pub: p })
    const r = await creerPubExpansion(e.id)
    setOccupe('')
    if (!r.d) { onFlash(false, r.erreur); onRelire(); return }
    onRemplacer(r.d.expansion); onFlash(true, 'Publicité créée chez Meta, en pause')
  }
  const statut = async (actif: boolean) => {
    if (actif && !window.confirm(`Publier : la publicité passe en revue chez Meta puis dépense ${p.budgetJour} €/jour jusqu'au ${jja(e.meta.fin || fin)}.`)) return
    setOccupe(actif ? 'Publication…' : 'Mise en pause…')
    const r = await statutPubExpansion(e.id, actif)
    setOccupe('')
    if (!r.d) { onFlash(false, r.erreur); return }
    onRemplacer(r.d.expansion)
  }
  const qs = liste.questions[e.lang] ?? []
  const images = (fichiers ?? []).filter((f) => f.mime.startsWith('image/'))
  const videos = (fichiers ?? []).filter((f) => f.mime.startsWith('video/'))
  const lect = cree
  return (
    <div>
      <h2 style={{ fontSize: 26, fontWeight: 400, margin: '0 0 4px' }}>Publicité Meta</h2>
      <div style={{ color: SEC, marginBottom: 16, fontSize: 14 }}>Formulaire de prospects · {e.communeLocale || e.commune} · langue {e.lang.toUpperCase()} · DSA : {meta.dsaBeneficiaire}</div>
      {!meta.pret && (
        <div style={{ ...carte, borderColor: '#F0D9A8', background: '#FFFBF2' }}>
          <div style={{ fontWeight: 400, color: AMBRE, marginBottom: 6 }}>⚠ Publicités Meta non connectées</div>
          <div style={{ fontSize: 13.5, color: SEC, marginBottom: 10 }}>
            {[!meta.tokenSet && 'jeton de l’utilisateur système', !meta.act && 'compte publicitaire', !meta.pageId && 'Page Facebook'].filter(Boolean).join(', ')} à renseigner.
          </div>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            <button style={btnP} disabled={!!occupe} onClick={() => void reprendre()} title="Copie une fois l'application, la clé secrète, le jeton système, le compte publicitaire et la Page de Social & Ads dans le CRM (crm_keys)">⇄ Reprendre les clés de Social & Ads</button>
            <button style={btn} onClick={onReglages}>Paramètres → Publicités Meta</button>
          </div>
        </div>
      )}
      <div className="crm-exp-2col" style={{ display: 'grid', gridTemplateColumns: 'minmax(0, 1fr) 300px', gap: 16, alignItems: 'start' }}>
        <div>
          <div style={carte}>
            <div style={titreCarte}>Campagne</div>
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(4, minmax(0, 1fr))', gap: 10 }}>
              <div><label style={etiq}>Budget / jour (€)</label><input type="number" min={1} disabled={lect} value={p.budgetJour} onChange={(ev) => changer({ budgetJour: Number(ev.target.value) || 1 })} onBlur={() => garder()} style={champ} /></div>
              <div><label style={etiq}>Durée (jours)</label><input type="number" min={1} disabled={lect} value={p.jours} onChange={(ev) => changer({ jours: Number(ev.target.value) || 1 })} onBlur={() => garder()} style={champ} /></div>
              <div><label style={etiq}>Début</label><input type="date" disabled={lect} value={p.debut} onChange={(ev) => changer({ debut: ev.target.value }, true)} style={champ} /></div>
              <div><label style={etiq}>Total</label><div style={{ ...champ, background: GRIS }}>{eur(p.budgetJour * p.jours)}</div></div>
            </div>
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(4, minmax(0, 1fr))', gap: 10, marginTop: 10 }}>
              <div><label style={etiq}>Rayon (km)</label><input type="number" min={2} max={60} disabled={lect} value={p.rayon} onChange={(ev) => changer({ rayon: Number(ev.target.value) || 15 })} onBlur={() => garder()} style={champ} /></div>
              <div><label style={etiq}>Âge min.</label><input type="number" min={18} max={65} disabled={lect} value={p.ageMin} onChange={(ev) => changer({ ageMin: Number(ev.target.value) || 18 })} onBlur={() => garder()} style={champ} /></div>
              <div><label style={etiq}>Âge max.</label><input type="number" min={18} max={65} disabled={lect} value={p.ageMax} onChange={(ev) => changer({ ageMax: Number(ev.target.value) || 65 })} onBlur={() => garder()} style={champ} /></div>
              <div><label style={etiq}>Fin</label><div style={{ ...champ, background: GRIS }}>{jja(e.meta.fin || fin)}</div></div>
            </div>
          </div>

          <div style={carte}>
            <div style={titreCarte}>Annonce · {e.lang.toUpperCase()}</div>
            <label style={etiq}>Texte</label>
            <textarea disabled={lect} value={p.message} onChange={(ev) => changer({ message: ev.target.value })} onBlur={() => garder()} rows={4} style={{ ...champ, resize: 'vertical', marginBottom: 10 }} />
            <div style={{ display: 'grid', gridTemplateColumns: 'minmax(0, 1fr) minmax(0, 1fr)', gap: 10 }}>
              <div><label style={etiq}>Titre</label><input disabled={lect} value={p.titre} onChange={(ev) => changer({ titre: ev.target.value })} onBlur={() => garder()} style={champ} /></div>
              <div><label style={etiq}>Description</label><input disabled={lect} value={p.description} onChange={(ev) => changer({ description: ev.target.value })} onBlur={() => garder()} style={champ} /></div>
            </div>
            <label style={{ ...etiq, marginTop: 12 }}>Visuel</label>
            <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginBottom: 10 }}>
              {([['image', 'Image'], ['video', 'Vidéo'], ['post', 'Publication de la Page']] as const).map(([k, t]) => (
                <button key={k} disabled={lect} style={puce(media.type === k)} onClick={() => choisirMedia({ type: k })}>{t}</button>
              ))}
            </div>
            {media.type === 'image' && (
              <div>
                <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                  {images.map((f) => (
                    <button key={f.ref} disabled={lect} onClick={() => choisirMedia({ type: 'image', ref: f.ref, opp, nom: f.nom })} title={f.nom}
                      style={{ padding: 0, border: media.ref === f.ref ? `2px solid ${ACCENT}` : `0.5px solid ${LIGNE}`, borderRadius: 8, overflow: 'hidden', width: 112, height: 76, cursor: 'pointer', background: GRIS }}>
                      <img src={urlFichierProjet(opp, f.ref)} alt="" style={{ width: '100%', height: '100%', objectFit: 'cover' }} />
                    </button>
                  ))}
                  {fichiers && !images.length && <span style={{ fontSize: 13, color: MUT }}>Aucune image dans 📁 Fichiers{opp ? '' : ' → Réseau'}.</span>}
                </div>
                {!lect && <label style={{ ...btn, display: 'inline-block', marginTop: 8 }}>＋ Importer une image<input type="file" accept="image/jpeg,image/png,image/webp" hidden onChange={(ev) => { const f = ev.target.files?.[0]; if (f) void deposer(f, 'image'); ev.target.value = '' }} /></label>}
              </div>
            )}
            {media.type === 'video' && (
              <div>
                {videos.map((f) => (
                  <label key={f.ref} style={{ display: 'flex', gap: 8, alignItems: 'center', fontSize: 13.5, padding: '3px 0' }}>
                    <input type="radio" disabled={lect} checked={media.ref === f.ref} onChange={() => choisirMedia({ type: 'video', ref: f.ref, opp, nom: f.nom })} style={{ accentColor: ACCENT }} />{f.nom}
                    <span style={{ color: MUT, fontSize: 12 }}>{Math.round(f.taille / 1e6)} Mo</span>
                  </label>
                ))}
                {!lect && (
                  <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center', marginTop: 6 }}>
                    <label style={btn}>＋ Importer une vidéo (MP4, MOV)<input type="file" accept="video/mp4,video/quicktime" hidden onChange={(ev) => { const f = ev.target.files?.[0]; if (f) void deposer(f, 'video'); ev.target.value = '' }} /></label>
                    <span style={{ fontSize: 13, color: MUT }}>ou</span>
                    <input placeholder="Lien direct vers un .mp4 (https://…)" value={media.lien ?? ''} onChange={(ev) => changer({ media: { type: 'video', lien: ev.target.value } })} onBlur={() => garder()}
                      title="Un lien qui télécharge le fichier vidéo lui-même (pas une page YouTube)" style={{ ...champ, width: 320 }} />
                  </div>
                )}
                {progres > 0 && <div style={{ fontSize: 12.5, color: SEC, marginTop: 6 }}>Envoi : {progres} %</div>}
              </div>
            )}
            {media.type === 'post' && (
              <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(200px, 1fr))', gap: 8 }}>
                {posts === null && <span style={{ color: MUT, fontSize: 13 }}>Lecture des publications de la Page…</span>}
                {posts?.filter((x) => x.type !== 'texte').map((x) => (
                  <button key={x.id} disabled={lect} onClick={() => choisirMedia({ type: 'post', postId: x.id, videoId: x.videoId, image: x.image })}
                    style={{ textAlign: 'left', padding: 0, border: media.postId === x.id ? `2px solid ${ACCENT}` : `0.5px solid ${LIGNE}`, borderRadius: 8, overflow: 'hidden', cursor: 'pointer', background: '#fff', fontFamily: 'inherit' }}>
                    {x.image && <img src={x.image} alt="" style={{ width: '100%', height: 100, objectFit: 'cover', display: 'block' }} />}
                    <span style={{ display: 'block', padding: '6px 8px', fontSize: 12.5, color: '#1C1A17' }}>
                      <span style={{ ...badge(GRIS, SEC), marginRight: 6 }}>{x.type === 'video' ? 'Vidéo' : 'Photo'}</span>{jj(x.le)}
                      <span style={{ display: 'block', color: SEC, marginTop: 3, maxHeight: 34, overflow: 'hidden' }}>{x.texte}</span>
                    </span>
                  </button>
                ))}
                {posts && !posts.some((x) => x.type !== 'texte') && <span style={{ color: MUT, fontSize: 13 }}>Aucune publication avec photo ou vidéo.</span>}
              </div>
            )}
          </div>

          <div style={carte}>
            <div style={titreCarte} title="Les mêmes questions que les formulaires franchise : les réponses rejoignent « Réponses & tri »">Formulaire</div>
            <div style={{ fontSize: 13.5 }}>
              <div style={{ display: 'flex', gap: 10, padding: '6px 0', borderBottom: `0.5px solid ${LIGNE}` }}>
                <input type="checkbox" checked disabled style={{ width: 22, accentColor: ACCENT }} />
                <span style={{ flex: 1 }}>{e.lang === 'nl' ? 'Naam · e-mail · telefoon · postcode' : 'Nom · e-mail · téléphone · code postal'}</span>
                <span style={{ color: MUT, width: 280 }}>champs Meta</span>
              </div>
              {qs.map((q) => (
                <div key={q.key} style={{ display: 'flex', gap: 10, padding: '6px 0', borderBottom: `0.5px solid ${LIGNE}` }}>
                  <input type="checkbox" checked disabled style={{ width: 22, accentColor: ACCENT }} />
                  <span style={{ flex: 1 }}>{q.label}</span>
                  <span style={{ color: MUT, width: 280, fontSize: 12.5 }}>{q.options.join(' · ')}</span>
                </div>
              ))}
              {liste.apport[e.lang] && (
                <div style={{ display: 'flex', gap: 10, padding: '6px 0' }}>
                  <input type="checkbox" disabled={lect} checked={p.apport} onChange={(ev) => changer({ apport: ev.target.checked }, true)} style={{ width: 22, accentColor: ACCENT }} />
                  <span style={{ flex: 1, color: p.apport ? '#1C1A17' : MUT }}>{liste.apport[e.lang].label}</span>
                  <span style={{ color: MUT, width: 280, fontSize: 12.5 }}>{liste.apport[e.lang].options.join(' · ')}</span>
                </div>
              )}
            </div>
            <label style={{ ...etiq, marginTop: 10 }}>Message de remerciement</label>
            <input disabled={lect} value={p.merci} onChange={(ev) => changer({ merci: ev.target.value })} onBlur={() => garder()} style={champ} />
          </div>
        </div>

        <div style={{ position: 'sticky', top: 12 }}>
          <div style={carte}>
            <div style={titreCarte}>Chez Meta</div>
            {cree ? (
              <>
                <div style={{ display: 'flex', gap: 8, alignItems: 'center', marginBottom: 10 }}>
                  <span style={e.metaStatut === 'Active' ? B_OK : e.metaStatut === 'Refusée' ? B_RUB : e.metaStatut === 'En revue' ? B_AMB : B_GR}>{e.metaStatut || 'créée'}</span>
                  <span style={{ fontSize: 12.5, color: MUT }}>créée le {jja(e.meta.creeLe || '')}</span>
                </div>
                <div style={{ fontSize: 12.5, color: SEC, lineHeight: 1.6, marginBottom: 10 }}>
                  Campagne {e.meta.campaignId}<br />Formulaire {e.meta.formId} · validé dans le CRM ({e.lang.toUpperCase()}{e.oppId ? ', emplacement rattaché' : ''})
                </div>
                {e.metaStatut === 'En pause' || e.metaStatut === 'Terminée'
                  ? <button style={{ ...btnHaut, width: '100%' }} disabled={!!occupe} onClick={() => void statut(true)}>▶ Publier</button>
                  : <button style={{ ...btn, width: '100%', padding: '8px 0' }} disabled={!!occupe} onClick={() => void statut(false)}>⏸ Mettre en pause</button>}
                <button style={{ ...btn, width: '100%', marginTop: 8 }} onClick={onSuite}>Retours →</button>
              </>
            ) : (
              <>
                <ol style={{ margin: '0 0 12px', paddingLeft: 18, fontSize: 13, color: SEC, lineHeight: 1.6 }}>
                  <li>formulaire sur la Page</li><li>campagne « Prospects »</li><li>ensemble : {p.rayon} km, {p.budgetJour} €/j, DSA</li><li>créa + pub (bouton « S’inscrire »)</li>
                  <li>formulaire validé dans le CRM ({e.lang.toUpperCase()})</li><li>campagne ajoutée à « Campagnes »</li>
                </ol>
                <button style={{ ...btnHaut, width: '100%' }} disabled={!!occupe || !meta.pret || !media.type} onClick={() => void creer()}
                  title={!meta.pret ? 'Publicités Meta non connectées' : !media.type ? 'Choisissez le visuel' : ''}>Créer chez Meta (en pause)</button>
              </>
            )}
            {occupe && <div style={{ fontSize: 13, color: SEC, marginTop: 8 }}>{occupe}</div>}
            {e.metaErreur && <div style={{ fontSize: 13, color: ACCENT, marginTop: 10 }}>⚠ {e.metaErreur}</div>}
          </div>
        </div>
      </div>
    </div>
  )
}

/* ----------------------------------------------------------------------- 5. le suivi */

function EtapeSuivi({ e, onRemplacer, onFlash, onAgence }: { e: Expansion; onRemplacer: (x: Expansion) => void; onFlash: (ok: boolean, m: string) => void; onAgence: (id: number) => void }) {
  const [s, setS] = useState<ExpSuivi | null>(null)
  const [occupe, setOccupe] = useState(false)
  const lire = async () => { const r = await suiviExpansion(e.id); if (r.d) setS(r.d); else onFlash(false, r.erreur) }
  useEffect(() => { void lire() }, [e.id])
  const relireMeta = async () => {
    setOccupe(true)
    const r = await lirePubExpansion(e.id)
    setOccupe(false)
    if (!r.d) { onFlash(false, r.erreur); return }
    onRemplacer(r.d.expansion); await lire()
  }
  const dep = s ? s.jours.reduce((a, j) => a + j.depense, 0) : 0
  const pros = s ? s.jours.reduce((a, j) => a + j.prospects, 0) : 0
  const tuile = (t: string, v: string, sous = '') => (
    <div style={{ ...carte, marginBottom: 0 }}><div style={{ fontSize: 12, color: SEC }}>{t}</div><div style={{ fontSize: 24, fontWeight: 700, marginTop: 2 }}>{v}</div>{sous && <div style={{ fontSize: 12, color: MUT }}>{sous}</div>}</div>
  )
  return (
    <div>
      <div style={{ color: SEC, marginBottom: 16, fontSize: 14, display: 'flex', gap: 10, alignItems: 'center' }}>
        <span>{e.nom} · {e.metaStatut ? `pub ${e.metaStatut.toLowerCase()}` : 'pas de publicité'}{e.metaLuLe ? ` · relu le ${jja(e.metaLuLe)}` : ''}</span>
        {e.meta.campaignId && <button style={btn} disabled={occupe} onClick={() => void relireMeta()}>{occupe ? 'Lecture…' : '↻ Relire chez Meta'}</button>}
      </div>
      {!s ? <div style={{ color: MUT }}>Lecture…</div> : (
        <>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 12, marginBottom: 14 }}>
            {tuile('Agences écrites', String(s.agences.filter((a) => a.statut === 'envoye').length))}
            {tuile('Réponses d’agences', String(s.reponses))}
            {tuile('Dépense', eur(dep), e.pub ? `sur ${eur(e.pub.budgetJour * e.pub.jours)}` : '')}
            {tuile('Prospects Meta', String(pros), pros && dep ? `${eur(dep / pros)} / prospect` : '')}
            {tuile('Candidats', String(s.candidats.length), s.candidats.filter((c) => !c.arrete).length + ' ouverts')}
          </div>
          {e.metaErreur && <div style={{ ...carte, color: ACCENT }}>⚠ {e.metaErreur}</div>}
          <div className="crm-exp-2col" style={{ display: 'grid', gridTemplateColumns: 'minmax(0, 1fr) minmax(0, 1fr)', gap: 16, alignItems: 'start' }}>
            <div style={carte}>
              <div style={titreCarte}>Candidats venus de la publicité</div>
              {s.candidats.length === 0 && <div style={{ color: MUT, fontSize: 13 }}>Aucun pour l'instant.</div>}
              {s.candidats.map((c) => (
                <div key={c.email + c.le} style={{ display: 'flex', gap: 8, alignItems: 'center', padding: '4px 0', fontSize: 13.5 }}>
                  <span style={{ width: 44, flex: '0 0 auto', ...badge(GRIS, SEC, 44) }}>{c.etape + 1}</span>
                  <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{c.nom}</span>
                  <span style={{ width: 70, flex: '0 0 auto', textAlign: 'right', color: MUT, fontSize: 12.5 }}>{c.arrete ? 'arrêté' : jj(c.le)}</span>
                </div>
              ))}
              {s.jours.length > 0 && (
                <>
                  <div style={{ ...titreCarte, marginTop: 14 }}>Par jour</div>
                  {s.jours.slice(-14).reverse().map((j) => (
                    <div key={j.jour} style={{ display: 'flex', gap: 8, fontSize: 13, padding: '2px 0' }}>
                      <span style={{ width: 54 }}>{jj(j.jour)}</span><span style={{ width: 80, textAlign: 'right' }}>{eur(j.depense)}</span>
                      <span style={{ width: 90, textAlign: 'right', color: SEC }}>{j.impressions.toLocaleString('fr-BE')} vues</span>
                      <span style={{ width: 70, textAlign: 'right', color: SEC }}>{j.clics} clics</span><span style={{ width: 90, textAlign: 'right' }}>{j.prospects} prospects</span>
                    </div>
                  ))}
                </>
              )}
            </div>
            <div style={carte}>
              <div style={titreCarte}>Agences écrites</div>
              {s.agences.length === 0 && <div style={{ color: MUT, fontSize: 13 }}>Aucune.</div>}
              {s.agences.map((a, i) => (
                <div key={i} style={{ display: 'flex', gap: 8, alignItems: 'center', padding: '4px 0', fontSize: 13.5 }}>
                  <button onClick={() => onAgence(a.agenceId)} style={{ flex: 1, minWidth: 0, border: 0, background: 'none', padding: 0, font: 'inherit', textAlign: 'left', cursor: 'pointer', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{a.agence}<span style={{ color: MUT }}> · {a.email}</span></button>
                  <span style={a.statut === 'envoye' ? badge('#E7F1E8', VERT, 64) : badge('#F6E8EA', ACCENT, 64)}>{a.statut === 'envoye' ? jj(a.le) : 'échec'}</span>
                  <span style={badge(GRIS, SEC, 54)}>{a.sms === 'envoye' ? 'SMS ✓' : '—'}</span>
                </div>
              ))}
            </div>
          </div>
        </>
      )}
    </div>
  )
}

/* ----------------------------------------------------------------------- 5. les retours */

/** Ce que l'agence doit proposer (la brochure « Emplacements ») : rappelé sur chaque bien. */
const CRIT = { surfMin: 150, surfMax: 200, parking: 10, loyerMax: 4000 }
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
const quand = (le: string) => {
  const d = new Date(le.replace(' ', 'T'))
  if (Number.isNaN(d.getTime())) return jj(le)
  const auj = new Date().toDateString() === d.toDateString()
  return auj ? d.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' }) : jj(le)
}
const ETAT_RETOUR: Record<string, [string, string, string]> = {
  det: ['#F6E7CE', '#7A5207', '🏠 bien détecté'], '': ['#F6EDEE', ACCENT, 'à traiter'], rien: [GRIS, MUT, 'classée · rien'],
  repondu: ['#E7F1E8', VERT, '↩ répondu'], bien: ['#E7F1E8', VERT, '✓ bien créé'],
}

function EtapeRetours({ e, onMaj, onFlash, onAgence, onEtudier, onRemplacer, onStats, mapsKey, onLieu }: {
  e: Expansion; onMaj: (p: Parameters<typeof majExpansion>[1]) => Promise<void>; onFlash: (ok: boolean, m: string) => void; onAgence: (id: number) => void
  onEtudier: (lat: number, lng: number) => void; onRemplacer: (x: Expansion) => void; onStats: () => void; mapsKey: string; onLieu: (id: number) => void
}) {
  const [onglet, setOnglet] = useState<'reponses' | 'biens' | 'pub' | 'lieux'>('reponses')
  const [r, setR] = useState<ExpRetours | null>(null)
  const [erreur, setErreur] = useState('')
  const lire = async () => { const x = await retoursExpansion(e.id); if (x.d) { setR(x.d); setErreur('') } else setErreur(x.erreur) }
  useEffect(() => { setR(null); void lire() }, [e.id])
  const [relancer, setRelancer] = useState(false)
  const maj = async () => { await lire(); onStats() }
  const s = r?.stats
  const aValider = r ? r.biens.filter((b) => b.statut === 'propose' || b.statut === 'a_etudier').length : 0
  const tuile = (v: string, l: string, sous: React.ReactNode, k: number) => (
    <div key={k} style={{ flex: '1 1 140px', padding: '12px 16px', borderLeft: k ? `0.5px solid ${LIGNE}` : 0, minWidth: 0 }}>
      <div style={{ fontSize: 24, fontWeight: 700 }}>{v}</div><div style={{ color: MUT, fontSize: 12 }}>{l}</div><div style={{ color: SEC, fontSize: 11.5 }}>{sous}</div>
    </div>
  )
  return (
    <div>
      <h2 style={{ fontSize: 26, fontWeight: 400, margin: '0 0 12px' }}>Retours · {e.communeLocale || e.nom}</h2>
      {erreur && <div style={{ ...carte, color: ACCENT }}>⚠ {erreur} <button style={btn} onClick={() => void lire()}>Réessayer</button></div>}
      {s && (
        <div style={{ display: 'flex', flexWrap: 'wrap', background: '#fff', border: `0.5px solid ${LIGNE}`, borderRadius: 12, marginBottom: 14 }}>
          {tuile(String(s.ecrites), 'Agences écrites', s.envoyeLe ? `le ${jj(s.envoyeLe)}` : '', 0)}
          {tuile(String(s.repondu), 'Ont répondu', `${s.ecrites ? Math.round(s.repondu / s.ecrites * 100) : 0} %${s.delai !== null ? ` · délai moyen ${String(s.delai).replace('.', ',')} j` : ''}`, 1)}
          {tuile(String(s.biens), 'Biens proposés', s.refuses ? `${s.refuses} refusé${s.refuses > 1 ? 's' : ''}` : '', 2)}
          {tuile(String(s.aValider), 'À valider', s.visites ? `${s.visites} visite${s.visites > 1 ? 's' : ''} prévue${s.visites > 1 ? 's' : ''}` : '', 3)}
          {tuile(String(s.emplacements), s.emplacements > 1 ? 'Emplacements créés' : 'Emplacement créé', '', 4)}
          {tuile(String(s.sansReponse), `Sans réponse ≥ ${r!.relanceJours} j`, s.relancables
            ? <button style={{ ...btn, background: '#fff', border: `0.5px solid ${LIGNE}`, marginTop: 4, padding: '3px 9px' }} onClick={() => setRelancer(true)}>↻ Relancer les {s.relancables}</button>
            : s.relancees ? `${s.relancees} relancée${s.relancees > 1 ? 's' : ''}` : '', 5)}
        </div>
      )}
      <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginBottom: 12 }}>
        <button style={puce(onglet === 'reponses')} onClick={() => setOnglet('reponses')}>Réponses{r ? ` · ${r.mails.length}` : ''}</button>
        <button style={puce(onglet === 'biens')} onClick={() => setOnglet('biens')}>Biens à valider{r ? ` · ${aValider}` : ''}</button>
        <button style={puce(onglet === 'pub')} onClick={() => setOnglet('pub')} title="Dépense, prospects et candidats de la publicité Meta du lieu">Publicité &amp; candidats</button>
        <button style={puce(onglet === 'lieux')} onClick={() => setOnglet('lieux')}>Tous les lieux</button>
      </div>
      {!r && !erreur && onglet !== 'pub' && onglet !== 'lieux' && <div style={{ color: MUT }}>Lecture…</div>}
      {r && onglet === 'reponses' && <BoiteRetours e={e} r={r} onMaj={maj} onFlash={onFlash} onAgence={onAgence} onBiens={() => setOnglet('biens')} />}
      {r && onglet === 'biens' && <BiensRetours e={e} r={r} onMaj={maj} onMajLieu={onMaj} onFlash={onFlash} onAgence={onAgence} onEtudier={onEtudier} mapsKey={mapsKey} />}
      {onglet === 'pub' && <EtapeSuivi e={e} onRemplacer={onRemplacer} onFlash={onFlash} onAgence={onAgence} />}
      {onglet === 'lieux' && <TousLesLieux courant={e.id} onLieu={onLieu} />}
      {relancer && r && <RelanceAgences e={e} r={r} onClose={() => setRelancer(false)} onFlash={onFlash} onFait={() => { setRelancer(false); void maj() }} />}
    </div>
  )
}

function BoiteRetours({ e, r, onMaj, onFlash, onAgence, onBiens }: { e: Expansion; r: ExpRetours; onMaj: () => Promise<void>; onFlash: (ok: boolean, m: string) => void; onAgence: (id: number) => void; onBiens: () => void }) {
  const [filtre, setFiltre] = useState<'traiter' | 'det' | 'classees' | 'toutes'>('traiter')
  const dets = useMemo(() => new Map(r.mails.map((m) => [m.id, detecter(m.objet, m.texte)])), [r])
  const cat = (m: ExpRetourMail) => (m.etat === '' && dets.get(m.id) ? 'det' : m.etat)
  const n = { traiter: r.mails.filter((m) => m.etat === '').length, det: r.mails.filter((m) => cat(m) === 'det').length,
    classees: r.mails.filter((m) => m.etat !== '').length, toutes: r.mails.length }
  const liste = r.mails.filter((m) => filtre === 'toutes' || (filtre === 'traiter' ? m.etat === '' : filtre === 'det' ? cat(m) === 'det' : m.etat !== ''))
  const [sel, setSel] = useState<number | null>(null)
  const m = liste.find((x) => x.id === sel) ?? liste[0] ?? null
  const [lus, setLus] = useState<Set<number>>(new Set())
  useEffect(() => { if (m && !m.lu && !lus.has(m.id)) { setLus((x) => new Set(x).add(m.id)); void classerRetour(e.id, { msgId: m.id, lu: true }) } }, [m?.id])
  const [champs, setChamps] = useState<Detecte | null>(null)
  const [rep, setRep] = useState<string | null>(null)
  useEffect(() => { setChamps(m ? (dets.get(m.id) ?? null) : null); setRep(null) }, [m?.id])
  const [occupe, setOccupe] = useState(false)
  const classer = async (etat: '' | 'rien') => {
    if (!m) return
    const x = await classerRetour(e.id, { msgId: m.id, etat })
    if (!x.d) { onFlash(false, x.erreur); return }
    await onMaj()
  }
  const deplacer = async (id: number) => {
    if (!m || !id || id === e.id) return
    const x = await classerRetour(e.id, { msgId: m.id, expansionId: id })
    if (!x.d) { onFlash(false, x.erreur); return }
    onFlash(true, `Réponse rangée sous « ${r.lieux.find((l) => l.id === id)?.nom ?? ''} »`); await onMaj()
  }
  const enBien = async () => {
    if (!m) return
    // rien de lisible dans la réponse : d'abord les champs à remplir
    if (!champs) { setChamps({ ...bienDepuisMail(m.objet, m.texte), parking: '', dispo: '' }); return }
    const c = champs
    setOccupe(true)
    const pos = c.adresse || c.cp ? await localiserLieu({ city: c.ville || m.villeAgence || e.commune, postalCode: c.cp || '', spot: c.adresse || '' }) : null
    const x = await bienDepuisRetour(e.id, { msgId: m.id, titre: c.titre, adresse: c.adresse, cp: c.cp, ville: c.ville, surface: c.surface ?? null, loyer: c.loyer ?? null,
      prix: c.prix ?? null, lien: c.lien, parking: c.parking, dispo: c.dispo, lat: pos?.lat ?? null, lng: pos?.lng ?? null })
    setOccupe(false)
    if (!x.d) { onFlash(false, x.erreur); return }
    onFlash(true, 'Bien ajouté aux biens à valider'); await onMaj()
  }
  const repondre = async () => {
    if (!m || !rep?.trim()) return
    setOccupe(true)
    const x = await repondreRetour(e.id, { msgId: m.id, texte: rep })
    setOccupe(false)
    if (!x.d) { onFlash(false, x.erreur); return }
    onFlash(true, `Réponse envoyée à ${m.agence}`); setRep(null); await onMaj()
  }
  const ch = (k: keyof Detecte, l: string, num = false) => (
    <label style={{ minWidth: 0 }}><span style={{ display: 'block', fontSize: 11, color: '#7A5207' }}>{l}</span>
      <input value={champs?.[k] == null ? '' : String(champs[k])} style={{ ...champ, padding: '3px 7px', fontSize: 12.5 }}
        onChange={(ev) => setChamps((c) => ({ ...(c ?? { parking: '', dispo: '' }), [k]: num ? (parseInt(ev.target.value.replace(/\D/g, ''), 10) || null) : ev.target.value }))} /></label>
  )
  if (!r.mails.length) return <div style={{ ...carte, color: SEC }}>{r.stats?.ecrites ? 'Aucune réponse d’agence pour l’instant.' : 'Aucune agence écrite pour ce lieu.'}</div>
  return (
    <div className="crm-exp-2col" style={{ display: 'grid', gridTemplateColumns: 'minmax(0, 1fr) minmax(0, 1fr)', gap: 16, alignItems: 'start' }}>
      <div style={{ ...carte, padding: '10px 10px' }}>
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginBottom: 8 }}>
          {([['traiter', 'À traiter'], ['det', 'Biens détectés'], ['classees', 'Classées'], ['toutes', 'Toutes']] as const).map(([k, l]) => (
            <button key={k} style={puce(filtre === k)} onClick={() => { setFiltre(k); setSel(null) }}>{l} <span style={{ opacity: 0.75 }}>{n[k]}</span></button>
          ))}
        </div>
        {!liste.length && <div style={{ color: MUT, fontSize: 13, padding: 6 }}>Rien ici.</div>}
        {liste.map((x) => {
          const et = ETAT_RETOUR[cat(x)]
          return (
            <button key={x.id} onClick={() => setSel(x.id)} style={{ display: 'flex', gap: 10, alignItems: 'flex-start', width: '100%', textAlign: 'left', border: 0, cursor: 'pointer', fontFamily: 'inherit',
              background: m?.id === x.id ? '#FBF9F5' : 'transparent', borderRadius: 8, padding: '9px 6px', borderTop: '0.5px solid rgba(34,34,34,.06)' }}>
              <span style={{ width: 8, height: 8, borderRadius: '50%', marginTop: 6, flex: '0 0 auto', background: x.lu || lus.has(x.id) ? 'transparent' : ACCENT }} />
              <span style={{ flex: 1, minWidth: 0 }}>
                <span style={{ display: 'flex', gap: 8 }}><span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', fontSize: 13.5, color: '#1C1A17' }}>{x.agence}</span>
                  <span style={{ width: 52, flex: '0 0 auto', textAlign: 'right', color: MUT, fontSize: 12 }}>{quand(x.le)}</span></span>
                <span style={{ display: 'block', fontSize: 12.5, color: SEC, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{x.objet}</span>
                <span style={{ display: 'block', fontSize: 12, color: MUT, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{x.texte.replace(/\s+/g, ' ').slice(0, 140)}</span>
              </span>
              <span style={{ ...badge(et[0], et[1], 110), marginTop: 2 }}>{et[2]}</span>
            </button>
          )
        })}
      </div>
      {m && (
        <div style={carte}>
          <div style={{ fontSize: 16, marginBottom: 2 }}>{m.objet || '(sans objet)'}</div>
          <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap', color: MUT, fontSize: 12.5, marginBottom: 10 }}>
            <span style={{ minWidth: 0 }}>{m.agence} · {m.de} · {jja(m.le)} {m.le.slice(11, 16)}</span>
            <button style={{ ...btn, background: '#fff', border: `0.5px solid ${LIGNE}`, padding: '2px 8px' }} onClick={() => onAgence(m.agenceId)}>↗ Fiche agence</button>
          </div>
          <div style={{ whiteSpace: 'pre-wrap', fontSize: 13.5, lineHeight: 1.5, maxHeight: 300, overflow: 'auto', borderTop: '0.5px solid rgba(34,34,34,.06)', paddingTop: 10 }}>{m.texte}</div>
          {m.etat === 'bien' ? (
            <div style={{ ...B_OK, height: 'auto', padding: '8px 10px', margin: '12px 0', justifyContent: 'space-between', display: 'flex', fontSize: 12.5 }}>
              <span>✓ Bien créé depuis cette réponse</span><button style={{ ...btn, padding: '2px 8px' }} onClick={onBiens}>Biens à valider ›</button></div>
          ) : !champs ? <div style={{ height: 12 }} /> : (
            <div style={{ background: '#F6E7CE', borderRadius: 10, padding: '10px 12px', margin: '12px 0', color: '#7A5207' }}
              title="Lu dans le texte de la réponse : à vérifier avant d’en faire un bien">
              <div style={{ fontSize: 12.5 }}>{dets.get(m.id) ? '🏠 Bien détecté dans la réponse — à vérifier' : '🏠 Le bien proposé — à compléter'}</div>
              {(
                <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(130px, 1fr))', gap: '6px 12px', marginTop: 6 }}>
                  {ch('adresse', 'Adresse')}{ch('cp', 'Code postal')}{ch('ville', 'Localité')}{ch('surface', 'Surface (m²)', true)}{ch('loyer', 'Loyer (€ / mois)', true)}
                  {ch('parking', 'Parking')}{ch('dispo', 'Disponible')}
                </div>
              )}
            </div>
          )}
          {rep !== null && (
            <div style={{ marginBottom: 10 }}>
              <textarea autoFocus value={rep} onChange={(ev) => setRep(ev.target.value)} rows={6} style={{ ...champ, resize: 'vertical' }} />
              <div style={{ display: 'flex', gap: 6, marginTop: 6 }}>
                <button style={btnP} disabled={occupe || !rep.trim()} onClick={() => void repondre()}>{occupe ? 'Envoi…' : `Envoyer à ${exAdresse(m.de)}`}</button>
                <button style={btn} onClick={() => setRep(null)}>Annuler</button>
              </div>
            </div>
          )}
          <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', alignItems: 'center' }}>
            {m.etat !== 'bien' && <button style={btnP} disabled={occupe} onClick={() => void enBien()}>{occupe ? '…' : champs ? '🏠 En faire un bien à valider' : '🏠 Un bien proposé…'}</button>}
            {m.etat === '' && <button style={btn} onClick={() => void classer('rien')}>✗ Rien pour nous</button>}
            {(m.etat === 'rien' || m.etat === 'repondu') && <button style={btn} onClick={() => void classer('')}>↺ Remettre à traiter</button>}
            {rep === null && <button style={btn} onClick={() => setRep(e.lang === 'nl' ? 'Beste,\n\n\n\nMet vriendelijke groeten,\nL’Atelier By' : 'Bonjour,\n\n\n\nBien à vous,\nL’Atelier By')}>↩ Répondre</button>}
            <select value="" onChange={(ev) => void deplacer(Number(ev.target.value))} style={{ ...champ, width: 'auto', padding: '4px 6px' }} title="Ranger cette réponse sous un autre lieu de l’assistant">
              <option value="">⇄ Autre lieu…</option>
              {r.lieux.filter((l) => l.id !== e.id).map((l) => <option key={l.id} value={l.id}>{l.nom}</option>)}
            </select>
          </div>
        </div>
      )}
    </div>
  )
}
const exAdresse = (s: string) => (/[^\s<>"]+@[^\s<>"]+/.exec(s)?.[0] ?? s)

function BiensRetours({ e, r, onMaj, onMajLieu, onFlash, onAgence, onEtudier, mapsKey }: {
  e: Expansion; r: ExpRetours; onMaj: () => Promise<void>; onMajLieu: (p: Parameters<typeof majExpansion>[1]) => Promise<void>; onFlash: (ok: boolean, m: string) => void
  onAgence: (id: number) => void; onEtudier: (lat: number, lng: number) => void; mapsKey: string
}) {
  const [filtre, setFiltre] = useState<'valider' | 'visite' | 'retenu' | 'refuse'>('valider')
  const de = (b: ExpBien) => (b.statut === 'propose' || b.statut === 'a_etudier' ? 'valider' : b.statut)
  const n = (k: string) => r.biens.filter((b) => de(b) === k).length
  const liste = r.biens.filter((b) => de(b) === filtre)
  const [refus, setRefus] = useState<ExpBien | null>(null)
  const [visite, setVisite] = useState<{ id: number; jour: string; heure: string } | null>(null)
  const [valider, setValider] = useState<ExpBien | null>(null)
  const decider = async (b: ExpBien, p: Parameters<typeof deciderBien>[2]) => {
    const x = await deciderBien(e.id, b.id, p)
    if (!x.d) { onFlash(false, x.erreur); return false }
    await onMaj(); return true
  }
  const etudier = async (b: ExpBien) => {
    const x = await etudierBien(b, b.villeAgence)
    if (!x) { onFlash(false, 'Adresse introuvable : complétez l’adresse ou le code postal du bien'); return }
    onEtudier(x.lat, x.lng)
  }
  const drapeau = (ok: boolean, t: string) => (ok ? null : <span style={{ ...B_AMB, height: 18, marginLeft: 6 }}>{t}</span>)
  const parkingN = (p: string) => parseInt(p, 10) || 0
  return (
    <div>
      <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', alignItems: 'center', marginBottom: 12 }}>
        {([['valider', 'À valider'], ['visite', 'Visite prévue'], ['retenu', 'Validés'], ['refuse', 'Refusés']] as const).map(([k, l]) => (
          <button key={k} style={puce(filtre === k)} onClick={() => setFiltre(k)}>{l} <span style={{ opacity: 0.75 }}>{n(k)}</span></button>
        ))}
        <span style={{ color: MUT, fontSize: 12.5, marginLeft: 6 }} title="Les critères de la brochure « Emplacements » envoyée aux agences">
          Critères : {CRIT.surfMin}–{CRIT.surfMax} m² · {CRIT.parking} places · ≤ {CRIT.loyerMax.toLocaleString('fr-BE')} €/mois</span>
      </div>
      {!liste.length && <div style={{ ...carte, color: SEC }}>{r.biens.length ? 'Aucun bien ici.' : 'Aucun bien : ouvrez une réponse d’agence et « 🏠 En faire un bien à valider ».'}</div>}
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(270px, 1fr))', gap: 14 }}>
        {liste.map((b) => {
          const dist = b.lat !== null && b.lng !== null && e.lat !== null && e.lng !== null ? km(e.lat, e.lng, b.lat, b.lng) : null
          const titre = b.adresse ? `${b.adresse}${b.ville ? `, ${b.ville}` : ''}` : b.titre || b.ville || 'Bien'
          return (
            <div key={b.id} style={{ ...carte, marginBottom: 0, display: 'flex', flexDirection: 'column' }}>
              <div style={{ fontSize: 15 }}>{titre}</div>
              <button onClick={() => onAgence(b.agenceId)} style={{ border: 0, background: 'none', padding: 0, font: 'inherit', fontSize: 12.5, color: MUT, textAlign: 'left', cursor: 'pointer' }}>
                {b.agence} · {jj(b.creeLe)}</button>
              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '6px 10px', margin: '10px 0', fontSize: 13 }}>
                <div><span style={{ display: 'block', color: MUT, fontSize: 11 }}>Surface</span>{b.surface ? `${b.surface} m²` : '—'}
                  {b.surface ? drapeau(b.surface >= CRIT.surfMin && b.surface <= CRIT.surfMax, b.surface < CRIT.surfMin ? `< ${CRIT.surfMin}` : `> ${CRIT.surfMax}`) : null}</div>
                <div><span style={{ display: 'block', color: MUT, fontSize: 11 }}>Loyer</span>{b.loyer ? `${b.loyer.toLocaleString('fr-BE')} €/mois` : b.prix ? `${b.prix.toLocaleString('fr-BE')} € (vente)` : '—'}
                  {b.loyer ? drapeau(b.loyer <= CRIT.loyerMax, '> max') : null}</div>
                <div><span style={{ display: 'block', color: MUT, fontSize: 11 }}>Parking</span>{b.parking || '—'}{b.parking && parkingN(b.parking) ? drapeau(parkingN(b.parking) >= CRIT.parking, `< ${CRIT.parking}`) : null}</div>
                <div><span style={{ display: 'block', color: MUT, fontSize: 11 }}>Distance au point</span>{dist !== null ? `${dist.toFixed(1).replace('.', ',')} km` : '—'}</div>
                {b.dispo && <div style={{ gridColumn: '1 / -1' }}><span style={{ display: 'block', color: MUT, fontSize: 11 }}>Disponible</span>{b.dispo}</div>}
              </div>
              {b.statut === 'visite' && b.notes && <div style={{ fontSize: 12.5, color: SEC, marginBottom: 8 }}>📅 {b.notes.split('\n')[0]}</div>}
              {b.statut === 'refuse' && <div style={{ fontSize: 12.5, color: MUT, marginBottom: 8 }}>Refusé{b.motif ? ` · ${b.motif}` : ''}</div>}
              {b.statut === 'retenu' && <div style={{ fontSize: 12.5, color: VERT, marginBottom: 8 }}>✓ Validé{b.oppId ? ' · emplacement créé' : ''}</div>}
              <div style={{ marginTop: 'auto' }}>
                <button style={{ ...btn, background: '#FBF9F5', width: '100%', marginBottom: 8 }} onClick={() => void etudier(b)}
                  title="Ouvrir l’Étude de faisabilité sur ce bien : ménages, concurrence, CA estimé">🔎 Étudier dans le Scouting</button>
                {visite?.id === b.id ? (
                  <div style={{ display: 'flex', gap: 6, alignItems: 'center' }}>
                    <input type="date" value={visite.jour} onChange={(ev) => setVisite({ ...visite, jour: ev.target.value })} style={{ ...champ, width: 'auto', flex: 1 }} />
                    <input type="time" value={visite.heure} onChange={(ev) => setVisite({ ...visite, heure: ev.target.value })} style={{ ...champ, width: 90 }} />
                    <button style={btnP} disabled={!visite.jour} onClick={async () => { if (await decider(b, { statut: 'visite', visite: `${jja(visite.jour)}${visite.heure ? ` à ${visite.heure}` : ''}` })) setVisite(null) }}>OK</button>
                    <button style={btn} onClick={() => setVisite(null)}>✕</button>
                  </div>
                ) : b.statut === 'retenu' || b.statut === 'refuse' ? (
                  <button style={btn} onClick={() => void decider(b, { statut: 'propose' })}>↺ Remettre à valider</button>
                ) : (
                  <div style={{ display: 'flex', gap: 6 }}>
                    <button style={{ ...btnP, flex: 1 }} onClick={() => setValider(b)} title="Créer l’emplacement (Prospection) depuis ce bien ; le bien passe « Retenu »">✓ Valider → emplacement</button>
                    <button style={btn} onClick={() => setVisite({ id: b.id, jour: '', heure: '' })}>📅 Visiter</button>
                    <button style={btn} onClick={() => setRefus(b)} title="Refuser ce bien">✗</button>
                  </div>
                )}
              </div>
            </div>
          )
        })}
      </div>
      {refus && <RefusBien e={e} b={refus} onClose={() => setRefus(null)} onRefuser={async (p) => { if (await decider(refus, { statut: 'refuse', ...p })) { setRefus(null); onFlash(true, p.prevenir ? 'Bien refusé — l’agence est prévenue' : 'Bien refusé') } }} />}
      {valider && (
        <NouvelEmplacement kinds={KINDS} mapsKey={mapsKey} onClose={() => setValider(null)}
          initial={{ city: valider.ville || e.communeLocale || e.commune, postalCode: valider.cp || e.cp, spot: valider.adresse, surface: valider.surface ? String(valider.surface) : '',
            lat: valider.lat ?? e.lat, lng: valider.lng ?? e.lng, kind: 'prospect', status: 'Prospection' } as Partial<Opportunity>}
          onCree={async (id) => {
            const x = await majBien(valider.id, { oppId: id, statut: 'retenu' })
            if (!x.d) onFlash(false, x.erreur)
            if (!e.oppId) await onMajLieu({ oppId: id })
            onFlash(true, 'Emplacement créé depuis le bien — le bien passe « Retenu »'); await onMaj()
          }} />
      )}
    </div>
  )
}

function RefusBien({ e, b, onClose, onRefuser }: { e: Expansion; b: ExpBien; onClose: () => void; onRefuser: (p: { motif: string; prevenir: boolean; objet: string; texte: string }) => Promise<void> }) {
  const lang = e.lang === 'nl' ? 'nl' : 'fr'
  const [motif, setMotif] = useState(b.surface && b.surface < CRIT.surfMin ? 'petit' : b.loyer && b.loyer > CRIT.loyerMax ? 'cher' : 'autre')
  const [prevenir, setPrevenir] = useState(true)
  const [t, setT] = useState(() => texteRefus(lang, b.adresse, motif))
  const [occupe, setOccupe] = useState(false)
  useEffect(() => { const k = (ev: KeyboardEvent) => { if (ev.key === 'Escape') { ev.stopPropagation(); onClose() } }; window.addEventListener('keydown', k, true); return () => window.removeEventListener('keydown', k, true) }, [])
  const choisir = (k: string) => { setMotif(k); setT(texteRefus(lang, b.adresse, k)) }
  return (
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, background: 'rgba(28,26,23,.35)', zIndex: 260, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16 }} onClick={onClose}>
      <div style={{ ...carte, width: 'min(520px, 100%)', marginBottom: 0, borderRadius: 12 }} onClick={(ev) => ev.stopPropagation()}>
        <div style={{ fontSize: 17, marginBottom: 10 }}>Refuser « {b.adresse || b.titre || b.ville} »</div>
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginBottom: 12 }}>
          {MOTIFS.map((m) => <button key={m.k} style={puce(motif === m.k)} onClick={() => choisir(m.k)}>{m.l}</button>)}
        </div>
        <label style={{ display: 'flex', gap: 8, alignItems: 'center', fontSize: 13.5, marginBottom: 8 }}>
          <input type="checkbox" checked={prevenir} onChange={(ev) => setPrevenir(ev.target.checked)} /> Prévenir l’agence ({lang.toUpperCase()})</label>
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

function RelanceAgences({ e, r, onClose, onFlash, onFait }: { e: Expansion; r: ExpRetours; onClose: () => void; onFlash: (ok: boolean, m: string) => void; onFait: () => void }) {
  const lang = e.lang === 'nl' ? 'nl' : 'fr'
  const cibles = r.relance.filter((x) => x.pret)
  const [objet, setObjet] = useState(RELANCE[lang].objet)
  const [texte, setTexte] = useState(RELANCE[lang].texte)
  const [smsPret, setSmsPret] = useState(false)
  const [sms, setSms] = useState(false)
  const [apercu, setApercu] = useState<{ objet: string; texte: string } | null>(null)
  const [avance, setAvance] = useState<string>('')
  useEffect(() => { void smsPretAgences().then((x) => { const p = !!x.d?.pret; setSmsPret(p); setSms(p) }) }, [])
  useEffect(() => { const k = (ev: KeyboardEvent) => { if (ev.key === 'Escape' && !avance) { ev.stopPropagation(); onClose() } }; window.addEventListener('keydown', k, true); return () => window.removeEventListener('keydown', k, true) }, [avance])
  const base = { expansionId: e.id, lang, mail: { objet, texte }, vars: { '{lieu}': e.communeLocale || e.commune, '{date}': jj(r.stats?.envoyeLe || '') }, brochure: true, relance: true } as const
  const voir = async () => {
    if (!cibles[0]) return
    const x = await envoyerAgencesExpansion({ ...base, contacts: [cibles[0].contactId], sms: false, apercu: true })
    const p = x.d?.resultats[0]
    if (p) setApercu({ objet: p.objet ?? '', texte: p.texte ?? '' }); else onFlash(false, x.erreur)
  }
  const envoyer = async () => {
    if (!window.confirm(`Relancer ${cibles.length} agence${cibles.length > 1 ? 's' : ''} pour « ${e.nom} » ?`)) return
    let ok = 0, ko = 0
    for (let i = 0; i < cibles.length; i += 5) {
      setAvance(`${i}/${cibles.length}`)
      const x = await envoyerAgencesExpansion({ ...base, contacts: cibles.slice(i, i + 5).map((c) => c.contactId), sms })
      if (!x.d) { onFlash(false, x.erreur); break }
      for (const y of x.d.resultats) { if (y.statut === 'envoye') ok++; else ko++ }
    }
    setAvance('')
    onFlash(ko === 0, `${ok} relance${ok > 1 ? 's' : ''} envoyée${ok > 1 ? 's' : ''}${ko ? ` · ${ko} non partie${ko > 1 ? 's' : ''}` : ''}`)
    onFait()
  }
  const mobiles = cibles.filter((c) => c.mobile).length
  return (
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, background: 'rgba(28,26,23,.35)', zIndex: 260, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16 }} onClick={() => { if (!avance) onClose() }}>
      <div style={{ ...carte, width: 'min(600px, 100%)', marginBottom: 0, borderRadius: 12, maxHeight: '92vh', overflow: 'auto' }} onClick={(ev) => ev.stopPropagation()}>
        <div style={{ fontSize: 17 }}>Relancer {cibles.length} agence{cibles.length > 1 ? 's' : ''} · {e.communeLocale || e.nom}</div>
        <div style={{ color: MUT, fontSize: 12.5, margin: '2px 0 12px' }}>Écrites le {jj(r.stats?.envoyeLe || '')}, aucune réponse · e-mail en {lang.toUpperCase()} avec la brochure</div>
        <input value={objet} onChange={(ev) => setObjet(ev.target.value)} style={{ ...champ, marginBottom: 6 }} />
        <textarea value={texte} onChange={(ev) => setTexte(ev.target.value)} rows={10} style={{ ...champ, resize: 'vertical' }}
          title="{salutation}, {lieu}, {date} (le premier envoi) et {moi} sont remplis pour chaque agence" />
        <label style={{ display: 'flex', gap: 8, alignItems: 'center', fontSize: 13.5, margin: '8px 0' }} title={smsPret ? 'Le SMS « je vous ai envoyé un e-mail » de la prospection, aux mobiles seulement' : 'SMS non connecté (Paramètres → Connexions → SMS)'}>
          <input type="checkbox" disabled={!smsPret} checked={sms} onChange={(ev) => setSms(ev.target.checked)} /> + SMS aux mobiles ({mobiles})</label>
        <div style={{ maxHeight: 130, overflow: 'auto', fontSize: 12.5, color: SEC, borderTop: '0.5px solid rgba(34,34,34,.06)', paddingTop: 6 }}>
          {cibles.map((c) => <div key={c.contactId} style={{ display: 'flex', gap: 8 }}><span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{c.agence} · {c.email}</span>
            <span style={{ width: 54, flex: '0 0 auto', color: MUT }}>{c.mobile ? 'mobile' : '—'}</span></div>)}
        </div>
        {apercu && <div style={{ background: '#FBF9F5', borderRadius: 8, padding: 10, marginTop: 10, fontSize: 13, whiteSpace: 'pre-wrap' }}><div style={{ marginBottom: 6 }}>{apercu.objet}</div>{apercu.texte}</div>}
        <div style={{ display: 'flex', gap: 6, justifyContent: 'flex-end', marginTop: 12 }}>
          <button style={btn} disabled={!!avance} onClick={() => void voir()}>👁 Aperçu</button>
          <button style={btn} disabled={!!avance} onClick={onClose}>Annuler</button>
          <button style={btnP} disabled={!!avance || !cibles.length || !texte.trim()} onClick={() => void envoyer()}>{avance ? `Envoi ${avance}…` : `Relancer les ${cibles.length}`}</button>
        </div>
      </div>
    </div>
  )
}

function TousLesLieux({ courant, onLieu }: { courant: number; onLieu: (id: number) => void }) {
  const [l, setL] = useState<ExpRetoursLieu[] | null>(null)
  const [erreur, setErreur] = useState('')
  useEffect(() => { void retoursLieux().then((x) => { if (x.d) setL(x.d.lieux); else setErreur(x.erreur) }) }, [])
  if (erreur) return <div style={{ ...carte, color: ACCENT }}>⚠ {erreur}</div>
  if (!l) return <div style={{ color: MUT }}>Lecture…</div>
  if (!l.length) return <div style={{ ...carte, color: SEC }}>Aucun lieu n’a encore écrit aux agences.</div>
  const t = l.reduce((a, x) => ({ e: a.e + x.ecrites, r: a.r + x.repondu, b: a.b + x.biens, v: a.v + x.aValider, m: a.m + x.emplacements }), { e: 0, r: 0, b: 0, v: 0, m: 0 })
  const col = (w: number, align: 'left' | 'right' | 'center' = 'left'): React.CSSProperties => ({ width: w, flex: '0 0 auto', textAlign: align })
  return (
    <div>
      <div style={{ display: 'flex', flexWrap: 'wrap', background: '#fff', border: `0.5px solid ${LIGNE}`, borderRadius: 12, marginBottom: 14 }}>
        {[[t.e, 'Agences écrites'], [t.r, `Ont répondu · ${t.e ? Math.round(t.r / t.e * 100) : 0} %`], [t.b, 'Biens proposés'], [t.v, 'À valider'], [t.m, 'Emplacements créés']].map(([v, lb], k) => (
          <div key={k} style={{ flex: '1 1 130px', padding: '12px 16px', borderLeft: k ? `0.5px solid ${LIGNE}` : 0 }}><div style={{ fontSize: 24, fontWeight: 700 }}>{v}</div><div style={{ color: MUT, fontSize: 12 }}>{lb}</div></div>
        ))}
      </div>
      <div style={{ ...carte, padding: 0, overflowX: 'auto' }}>
        <div style={{ minWidth: 860 }}>
          <div style={{ display: 'flex', gap: 10, padding: '7px 12px', background: '#FBF9F5', borderBottom: `0.5px solid ${LIGNE}`, color: MUT, fontSize: 11.5, borderRadius: '10px 10px 0 0' }}>
            <span style={{ flex: 1, minWidth: 120 }}>Lieu</span><span style={col(52)}>Langue</span><span style={col(70)}>Envoyé le</span><span style={col(56, 'right')}>Écrites</span>
            <span style={col(150)}>Réponses</span><span style={col(50, 'right')}>Biens</span><span style={col(96)}>À valider</span><span style={col(100)}>Emplacements</span><span style={col(150)}>Sans réponse ≥ 7 j</span>
          </div>
          {l.map((x) => (
            <div key={x.id} onClick={() => onLieu(x.id)} style={{ display: 'flex', gap: 10, alignItems: 'center', padding: '9px 12px', borderBottom: '0.5px solid rgba(34,34,34,.06)', cursor: 'pointer', fontSize: 13.5,
              background: x.id === courant ? '#F6EDEE' : 'transparent' }}>
              <span style={{ flex: 1, minWidth: 120, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{x.nom}</span>
              <span style={col(52)}><span style={badge(GRIS, SEC, 34)}>{x.lang.toUpperCase()}</span></span>
              <span style={{ ...col(70), color: SEC }}>{jj(x.envoyeLe) || '—'}</span>
              <span style={col(56, 'right')}>{x.ecrites}</span>
              <span style={{ ...col(150), display: 'flex', alignItems: 'center', gap: 8 }}>
                <span style={{ width: 70, height: 6, background: GRIS, borderRadius: 3, overflow: 'hidden', flex: '0 0 auto' }}><i style={{ display: 'block', height: '100%', width: `${x.ecrites ? Math.min(100, x.repondu / x.ecrites * 100) : 0}%`, background: ACCENT }} /></span>
                <span>{x.repondu} · {x.ecrites ? Math.round(x.repondu / x.ecrites * 100) : 0} %</span></span>
              <span style={col(50, 'right')}>{x.biens || '—'}</span>
              <span style={col(96)}>{x.aValider ? <span style={badge('#F6E7CE', '#7A5207', 90)}>{x.aValider} à valider</span> : <span style={{ color: MUT }}>—</span>}</span>
              <span style={col(100)}>{x.emplacements ? <span style={B_OK}>✓ {x.emplacements}</span> : <span style={{ color: MUT }}>—</span>}</span>
              <span style={{ ...col(150), color: x.relancables ? SEC : MUT }}>{x.relancables ? `${x.relancables} à relancer` : x.sansReponse ? `${x.relancees} relancée${x.relancees > 1 ? 's' : ''}` : 'trop tôt'}</span>
            </div>
          ))}
        </div>
      </div>
    </div>
  )
}
