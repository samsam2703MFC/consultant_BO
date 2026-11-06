import { useEffect, useMemo, useState } from 'react'
import {
  saveOpportunity, uploadOpportunityPhoto, uploadOpportunityMarketFile, localiserLieu, ecrireZone, listZones,
  listTemplates, lireDocTermes, ecrireDocTermes,
  type Opportunity, type OppKind, type ZoneCp, type ZoneLieu, type DocTemplate, type DocTermes,
} from './api'
import ZoneChalandise from './ZoneChalandise'
import AddressAutocomplete from './AddressAutocomplete'
import { useTableCp, infoCp } from './cpBelgique'
import { texteTerritoire } from './contoursCp'
import { GROUPES, defsConditions } from './ConditionsContrat'
import { scoutingUrl } from './data'

/* Assistant « Nouvel emplacement » (client, oct. 2026 : « un super nice wizard lors de la
 * création de la localisation — mettre la zone de chalandise, toutes les variables
 * nécessaires »). Cinq étapes — le lieu, sa zone de chalandise, le projet, les conditions
 * du contrat pour ce lieu, la publication — et l'aperçu de la fiche à droite. Rien n'est
 * écrit avant « Créer l'emplacement » : puis la fiche, la photo, les études, la zone et les
 * conditions partent dans cet ordre, et l'écran final dit ce qui est enregistré. L'édition
 * d'un emplacement existant reste la fenêtre « Éditer ». */

const ACCENT = '#8D1D2C'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"
const VERT = '#1A6629'
const ETAPES = ['Le lieu', 'Zone de chalandise', 'Le projet', 'Conditions du contrat', 'Publication'] as const
/** Les variables du contrat propres au point de vente (le territoire vient de la zone). */
const CLES_LIEU = ['pdv_adresse', 'pdv_surface', 'pdv_surface_vente']

const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5852', fontWeight: 500, marginBottom: 6 }
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#1C1A17', background: '#fff', border: '1px solid rgba(34,34,34,.14)', borderRadius: 8, padding: '10px 12px' }
const gris: React.CSSProperties = { border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '10px 16px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }
const plein: React.CSSProperties = { ...gris, background: ACCENT, color: '#fff' }
const titreEtape: React.CSSProperties = { fontSize: '22px', fontWeight: 600, letterSpacing: '-.01em', margin: '0 0 18px' }
const bloc: React.CSSProperties = { border: '1px solid #E6E0D8', borderRadius: 12, padding: '16px 18px', background: '#fff' }

type Kind = { value: OppKind; label: string; bg: string; fg: string }

export default function NouvelEmplacement({ kinds, mapsKey, onClose, onCree, initial }: {
  kinds: Kind[]; mapsKey: string; onClose: () => void
  /** L'emplacement est créé (la liste se recharge) ; l'assistant montre encore le bilan. */
  onCree: (id: number) => void
  /** Préremplissage (un bien proposé par une agence : ville, CP, adresse, surface, position). */
  initial?: Partial<Opportunity>
}) {
  const [etape, setEtape] = useState(0)
  const [o, setO] = useState<Partial<Opportunity>>({
    position: 0, city: '', spot: '', postalCode: '', surface: '', revenue: '', investment: '', completion: '',
    status: 'Disponible', kind: 'avail', photo: null, archived: 0, lat: null, lng: null, onLanding: false,
    ...(initial ?? {}),
  })
  const set = (p: Partial<Opportunity>) => setO((x) => ({ ...x, ...p }))
  const [photo, setPhoto] = useState<File | null>(null)
  const [pre, setPre] = useState<File | null>(null)
  const [full, setFull] = useState<File | null>(null)
  // Coordonnées : de l'adresse Google, ou du code postal (à refaire si le code change).
  const [situe, setSitue] = useState<'' | 'adresse' | 'cp'>('')
  const [loc, setLoc] = useState<'' | 'busy' | 'ko'>('')
  const [zones, setZones] = useState<ZoneLieu[] | null | 'ko'>(null)
  const [zone, setZone] = useState<{ cps: ZoneCp[]; exclusif: boolean }>({ cps: [], exclusif: true })
  const [modeles, setModeles] = useState<DocTemplate[]>([])
  const [termes, setTermes] = useState<DocTermes | null>(null)
  /** Valeurs des conditions POUR CE LIEU ; une clé absente = la suggestion (point de vente) ou le réseau. */
  const [cond, setCond] = useState<Record<string, string>>({})
  const [reseauOuvert, setReseauOuvert] = useState(false)
  const [busy, setBusy] = useState(false)
  const [erreur, setErreur] = useState('')
  const [fini, setFini] = useState<{ ok: string[]; ko: string[] } | null>(null)
  const table = useTableCp()

  useEffect(() => {
    void listZones().then((z) => setZones(z ?? 'ko'))
    void listTemplates().then(setModeles)
    void lireDocTermes().then(setTermes)
  }, [])

  const ville = (o.city ?? '').trim()
  const cp = (o.postalCode ?? '').trim()
  const info = infoCp(table, cp)
  const kind = kinds.find((k) => k.value === o.kind) ?? kinds[0]
  const nom = [ville, (o.spot ?? '').trim()].filter(Boolean).join(' — ')
  const sale = !!(ville || cp || (o.spot ?? '').trim() || photo || zone.cps.length || Object.keys(cond).length)
  const photoUrl = useMemo(() => (photo ? URL.createObjectURL(photo) : null), [photo])
  useEffect(() => () => { if (photoUrl) URL.revokeObjectURL(photoUrl) }, [photoUrl])

  const fermer = () => { if (fini || !sale || window.confirm('Abandonner la création de cet emplacement ?')) onClose() }
  useEffect(() => {
    const k = (e: KeyboardEvent) => {
      if (e.key !== 'Escape') return
      const t = e.target as HTMLElement | null
      if (t && /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)) { t.blur(); return }
      fermer()
    }
    window.addEventListener('keydown', k)
    return () => window.removeEventListener('keydown', k)
  })

  /** Situe le lieu par son code postal (à défaut sa ville) — OpenStreetMap, sans clé. */
  const situer = async (): Promise<void> => {
    if (!cp && !ville) return
    setLoc('busy')
    const p = await localiserLieu({ city: ville, postalCode: cp, spot: o.spot ?? '' })
    if (!p) { setLoc('ko'); return }
    set({ lat: p.lat, lng: p.lng }); setSitue('cp'); setLoc('')
  }
  const changerCp = (v: string) => {
    const i = infoCp(table, v.trim())
    setO((x) => ({ ...x, postalCode: v, city: (x.city ?? '').trim() ? x.city : (i?.commune ?? x.city), ...(situe === 'cp' ? { lat: null, lng: null } : {}) }))
    if (situe === 'cp') setSitue('')
  }
  const suivant = async () => {
    if (etape === 0 && o.lat == null && (cp || ville)) await situer()
    setEtape((e) => Math.min(e + 1, ETAPES.length - 1))
  }

  // Conditions du contrat : libellés du DIP, valeurs du réseau, suggestions du point de vente.
  const defs = useMemo(() => defsConditions(modeles), [modeles])
  const reseau = termes?.reseau ?? {}
  const suggestion: Record<string, string> = {
    pdv_adresse: [(o.spot ?? '').trim(), [cp, ville].filter(Boolean).join(' ')].filter(Boolean).join(', '),
    pdv_surface: ((o.surface ?? '').match(/\d+(?:[.,]\d+)?/) ?? [''])[0],
  }
  const valeurLieu = (k: string) => (k in cond ? cond[k] : (suggestion[k] ?? ''))
  const clesLieu = CLES_LIEU.filter((k) => defs.has(k))
  const groupesReseau = GROUPES.filter((g) => g.titre !== 'Le lieu').map((g) => ({ ...g, cles: g.cles.filter((k) => defs.has(k)) })).filter((g) => g.cles.length)
  const adaptees = groupesReseau.flatMap((g) => g.cles).filter((k) => (cond[k] ?? '').trim())
  const territoire = texteTerritoire(zone.cps.map((c) => c.cp), (c) => table?.get(c)?.commune)
  const valeursAEcrire = () => {
    const v: Record<string, string> = {}
    for (const k of clesLieu) { const x = valeurLieu(k).trim(); if (x) v[k] = x }
    for (const k of adaptees) v[k] = cond[k].trim()
    return v
  }

  const creer = async () => {
    if (busy || !ville) return
    setBusy(true); setErreur('')
    const id = await saveOpportunity(null, { ...o, city: ville, postalCode: cp, status: kind.label, onLanding: o.kind === 'avail' && !!o.onLanding })
    if (id == null) { setBusy(false); setErreur('L’emplacement n’a pas pu être créé — rien n’est enregistré, réessayez.'); return }
    const ok = ['Fiche de l’emplacement'], ko: string[] = []
    if (photo) { if (await uploadOpportunityPhoto(id, photo)) ok.push('Photo'); else ko.push('Photo non envoyée — à ajouter dans « Éditer »') }
    for (const [slot, f, t] of [['pre', pre, 'Pré-étude de marché'], ['full', full, 'Étude de marché complète']] as const) {
      if (!f) continue
      const r = await uploadOpportunityMarketFile(id, slot, f)
      if (r.ok) ok.push(t); else ko.push(`${t} « ${f.name} » : ${r.error ?? 'non envoyée'}`)
    }
    if (zone.cps.length) {
      const r = await ecrireZone(id, zone.cps, zone.exclusif)
      if (r.ok) ok.push(`Zone de chalandise — ${zone.cps.length} ${zone.cps.length > 1 ? 'codes postaux' : 'code postal'}`)
      else ko.push(r.conflits?.length ? `Zone de chalandise : ${r.conflits.map((c) => `${c.cp} est déjà dans la zone de « ${c.lieu} »`).join(' · ')}` : `Zone de chalandise non enregistrée (${r.error ?? 'erreur'})`)
    }
    const v = valeursAEcrire()
    if (Object.keys(v).length) {
      if (await ecrireDocTermes(`opp:${id}`, v)) ok.push(`Conditions du contrat — ${Object.keys(v).length} pour ce lieu`)
      else ko.push('Conditions du contrat non enregistrées — Paramètres → Documents → Conditions du contrat')
    }
    if (o.kind === 'avail' && o.onLanding) ok.push('Proposé sur la page franchise')
    setBusy(false); setFini({ ok, ko }); onCree(id)
  }

  const peutAller = (i: number) => i === 0 || !!ville
  const autres = Array.isArray(zones) ? zones : []

  return (
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex: 200, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: '24px 16px' }}>
      <div onClick={fermer} style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,.42)', backdropFilter: 'blur(2px)' }} />
      <div className="crm-modal-card" style={{ position: 'relative', width: '100%', maxWidth: 1240, height: 'min(900px, 94vh)', display: 'flex', flexDirection: 'column', background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, boxShadow: '0 30px 60px -20px rgba(0,0,0,.4)', fontFamily: FONT, color: '#1C1A17', overflow: 'hidden' }}>
        {/* En-tête : titre et étapes */}
        <div style={{ padding: '18px 24px 0', flex: '0 0 auto' }}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
            <div style={{ fontSize: '18px', fontWeight: 600, flex: 1, minWidth: 0 }}>Nouvel emplacement{nom ? <span style={{ color: '#7A736A', fontWeight: 500 }}> · {nom}</span> : null}</div>
            <button onClick={fermer} aria-label="Fermer" style={{ ...gris, padding: '6px 11px', fontSize: '15px' }}>✕</button>
          </div>
          <div className="crm-ne-etapes" style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '18px 0 16px', borderBottom: '1px solid #E6E0D8' }}>
            {ETAPES.map((t, i) => {
              const fait = !!fini || i < etape, ici = !fini && i === etape
              return (
                <div key={t} style={{ display: 'flex', alignItems: 'center', gap: 8, flex: i < ETAPES.length - 1 ? '1 1 0' : '0 0 auto', minWidth: 0 }}>
                  <button type="button" disabled={!!fini || !peutAller(i)} onClick={() => setEtape(i)}
                    style={{ display: 'flex', alignItems: 'center', gap: 8, border: 'none', background: 'none', padding: 0, cursor: fini || !peutAller(i) ? 'default' : 'pointer', fontFamily: FONT, minWidth: 0 }}>
                    <span style={{ width: 26, height: 26, flex: '0 0 auto', borderRadius: '50%', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '12px', fontWeight: 600,
                      background: ici ? ACCENT : fait ? '#F6E7E9' : '#EDE7DE', color: ici ? '#fff' : fait ? ACCENT : '#7A736A' }}>{fait ? '✓' : i + 1}</span>
                    <span className={ici ? 'crm-ne-et-ici' : 'crm-ne-et-l'} style={{ fontSize: '13px', fontWeight: ici ? 600 : 500, color: ici ? '#1C1A17' : '#7A736A', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{t}</span>
                  </button>
                  {i < ETAPES.length - 1 && <span style={{ flex: 1, height: 2, minWidth: 12, borderRadius: 2, background: fait ? '#E8C9CE' : '#E6E0D8' }} />}
                </div>
              )
            })}
          </div>
        </div>

        <div style={{ flex: 1, minHeight: 0, display: 'flex' }}>
          {/* Contenu de l'étape */}
          <div style={{ flex: 1, minWidth: 0, overflowY: 'auto', padding: '22px 24px 28px' }}>
            {fini ? (
              <div style={{ maxWidth: 620, margin: '30px auto 0', textAlign: 'center' }}>
                <div style={{ width: 64, height: 64, borderRadius: '50%', background: fini.ko.length ? '#FBF3E6' : '#E7F2EA', color: fini.ko.length ? '#B4690E' : VERT, display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '30px', margin: '0 auto 16px' }}>{fini.ko.length ? '!' : '✓'}</div>
                <div style={{ fontSize: '22px', fontWeight: 600, marginBottom: 6 }}>{nom || ville} est créé</div>
                <div style={{ ...bloc, textAlign: 'left', marginTop: 20 }}>
                  {fini.ok.map((t) => <Ligne key={t} ok txt={t} />)}
                  {fini.ko.map((t) => <Ligne key={t} ok={false} txt={t} />)}
                </div>
                <button onClick={onClose} style={{ ...plein, marginTop: 22, padding: '12px 28px', fontSize: '14px' }}>Terminé</button>
              </div>
            ) : etape === 0 ? (
              <>
                <h2 style={titreEtape}>Le lieu</h2>
                <div style={{ display: 'grid', gridTemplateColumns: '120px minmax(0,1fr)', gap: 18, alignItems: 'start' }} className="crm-ne-lieu">
                  <label title="Photo de présentation (page franchise, dossier d'implantation) — JPG, PNG ou WebP, 5 Mo au plus"
                    style={{ width: 120, height: 120, borderRadius: 12, border: photoUrl ? '1px solid #E6E0D8' : '1.5px dashed #B8B2A8', background: photoUrl ? `center/cover no-repeat url("${photoUrl}")` : '#FBF9F5', display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'center', gap: 4, cursor: 'pointer', color: '#7A736A', fontSize: '12px', fontWeight: 500 }}>
                    {!photoUrl && <><span style={{ fontSize: '22px' }}>📷</span>Photo</>}
                    <input type="file" accept="image/jpeg,image/png,image/webp" style={{ display: 'none' }} onChange={(e) => { setPhoto(e.target.files?.[0] ?? null); e.currentTarget.value = '' }} />
                  </label>
                  <div style={{ display: 'grid', gridTemplateColumns: '150px minmax(0,1fr)', gap: 12 }}>
                    <div>
                      <label style={label}>Code postal</label>
                      <input style={input} inputMode="numeric" maxLength={12} value={o.postalCode ?? ''} onChange={(e) => changerCp(e.target.value)} placeholder="1480" autoFocus />
                    </div>
                    <div>
                      <label style={label}>Ville</label>
                      <input style={input} value={o.city ?? ''} onChange={(e) => set({ city: e.target.value })} placeholder="Tubize" />
                    </div>
                    <div style={{ gridColumn: '1 / -1', minHeight: 18, fontSize: '12.5px', color: '#5C5852', marginTop: -4 }}>
                      {info ? <>📍 {info.commune}{info.localites.length > 1 ? ` (${info.localites.join(', ')})` : ''} · <b style={{ fontWeight: 600 }}>{info.province}</b></> : cp.length >= 4 && table ? <span style={{ color: '#B4690E' }}>Code postal inconnu en Belgique</span> : null}
                    </div>
                    <div style={{ gridColumn: '1 / -1' }}>
                      <label style={label}>Adresse</label>
                      <AddressAutocomplete value={o.spot ?? ''} apiKey={mapsKey || undefined} style={input}
                        placeholder={mapsKey ? 'Rechercher une adresse…' : 'Rue et numéro'}
                        onChange={(v) => set({ spot: v })}
                        onPlace={(p) => { set({ spot: p.address, lat: p.lat, lng: p.lng }); if (p.lat != null) setSitue('adresse') }} />
                    </div>
                  </div>
                </div>
                <div style={{ marginTop: 22 }}>
                  <label style={label}>Type</label>
                  <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 8 }}>
                    {kinds.map((k) => {
                      const on = k.value === o.kind
                      return (
                        <button key={k.value} type="button" onClick={() => set({ kind: k.value, status: k.label, ...(k.value !== 'avail' ? { onLanding: false } : {}) })}
                          style={{ ...gris, textAlign: 'left', padding: '12px 14px', background: on ? ACCENT : '#EDE7DE', color: on ? '#fff' : '#1C1A17' }}>{k.label}</button>
                      )
                    })}
                  </div>
                </div>
                <div style={{ display: 'flex', alignItems: 'center', gap: 12, marginTop: 22, flexWrap: 'wrap' }}>
                  <button type="button" onClick={() => void situer()} disabled={loc === 'busy' || (!cp && !ville)}
                    title="Coordonnées tirées du code postal (à défaut de la ville) — OpenStreetMap"
                    style={{ ...gris, opacity: loc === 'busy' || (!cp && !ville) ? 0.55 : 1 }}>{loc === 'busy' ? 'Localisation…' : '📍 Situer sur la carte'}</button>
                  <span style={{ fontSize: '12.5px', color: o.lat != null ? VERT : loc === 'ko' ? '#9B2C2C' : '#7A736A' }}>
                    {o.lat != null && o.lng != null ? `✓ Situé ${situe === 'adresse' ? 'à l’adresse' : 'au code postal'} · ${o.lat.toFixed(4)}, ${o.lng.toFixed(4)}` : loc === 'ko' ? 'Introuvable : vérifiez le code postal' : 'Pas encore situé'}
                  </span>
                </div>
              </>
            ) : etape === 1 ? (
              <>
                {o.lat == null && <div style={{ fontSize: '12.5px', color: '#B4690E', marginBottom: 10 }}>⚠ Lieu non situé : le cercle autour du lieu est indisponible (commune, province et forme libre restent possibles). <button type="button" onClick={() => void situer()} style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontWeight: 600, cursor: 'pointer', fontFamily: FONT, fontSize: 'inherit' }}>📍 Situer</button></div>}
                {zones === null
                  ? <div style={{ ...bloc, color: '#7A736A', fontSize: '13px' }}>Lecture des zones…</div>
                  : <>
                      {zones === 'ko' && <div style={{ fontSize: '12.5px', color: '#9B2C2C', marginBottom: 10 }}>⚠ Les zones des autres emplacements n’ont pas pu être lues : un code déjà pris sera refusé à l’enregistrement.</div>}
                      <ZoneChalandise nom={ville} centre={o.lat != null && o.lng != null ? [o.lat, o.lng] : null}
                        cps={zone.cps} exclusif={zone.exclusif} autres={autres} onChange={(cps, exclusif) => setZone({ cps, exclusif })} />
                    </>}
              </>
            ) : etape === 2 ? (
              <>
                <h2 style={titreEtape}>Le projet</h2>
                <div style={{ display: 'grid', gridTemplateColumns: 'repeat(2, minmax(0,1fr))', gap: 14 }} className="crm-ne-2">
                  <Champ l="Surface" v={o.surface ?? ''} ph="ex. 95 m²" onChange={(v) => set({ surface: v })} />
                  <Champ l="Échéance / fin des travaux" v={o.completion ?? ''} ph="ex. T2 2027" onChange={(v) => set({ completion: v })} />
                  <Champ l="CA prévu (an 2)" v={o.revenue ?? ''} ph="ex. 640 k€" onChange={(v) => set({ revenue: v })} />
                  <Champ l="Investissement" v={o.investment ?? ''} ph="ex. 220 k€" onChange={(v) => set({ investment: v })} />
                </div>
                <div style={{ display: 'flex', alignItems: 'center', gap: 12, margin: '26px 0 10px' }}>
                  <span style={{ flex: 1, fontSize: '12px', color: '#5C5852', fontWeight: 600 }}>Études de marché (PDF)</span>
                  <a href={scoutingUrl({ lat: o.lat, lng: o.lng, cp, lieu: nom })} target="_blank" rel="noopener noreferrer"
                    title="Ouvre l’Étude de faisabilité (Scouting) sur ce lieu dans un nouvel onglet : « PDF » télécharge le dossier d’implantation — à déposer ici comme pré-étude."
                    style={{ ...gris, padding: '7px 12px', fontSize: '12.5px', textDecoration: 'none', whiteSpace: 'nowrap' }}>🔎 Étude de faisabilité ↗</a>
                </div>
                <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                  <Fichier titre="Pré-étude de marché" f={pre} onPick={setPre} />
                  <Fichier titre="Étude de marché complète" f={full} onPick={setFull} />
                </div>
              </>
            ) : etape === 3 ? (
              <>
                <h2 style={titreEtape} title="Les variables du DIP et du contrat propres à ce lieu. Vide = la valeur du réseau (Paramètres → Documents → Conditions du contrat).">Conditions du contrat</h2>
                {!defs.size
                  ? <div style={{ ...bloc, color: '#7A736A', fontSize: '13px' }}>{modeles.length ? 'Aucun modèle de DIP : rien à régler pour ce lieu.' : 'Lecture des modèles…'}</div>
                  : <>
                      <div style={bloc}>
                        <div style={{ fontSize: '13px', fontWeight: 600, marginBottom: 12 }}>Le point de vente</div>
                        <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
                          {clesLieu.map((k) => (
                            <div key={k} className="crm-ne-cond" style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
                              <span style={{ flex: '0 0 230px', fontSize: '12.5px', color: '#5C5852' }}>{defs.get(k)!.label}</span>
                              <input style={{ ...input, flex: 1 }} value={valeurLieu(k)} placeholder={reseau[k] || defs.get(k)!.defaut || '—'} onChange={(e) => setCond((c) => ({ ...c, [k]: e.target.value }))} />
                            </div>
                          ))}
                          {defs.has('territoire') && (
                            <div className="crm-ne-cond" style={{ display: 'flex', alignItems: 'flex-start', gap: 12 }}>
                              <span style={{ flex: '0 0 230px', fontSize: '12.5px', color: '#5C5852', paddingTop: 2 }}>{defs.get('territoire')!.label}</span>
                              <div style={{ flex: 1, fontSize: '12.5px', lineHeight: 1.5, background: '#FBF9F5', borderRadius: 8, padding: '10px 12px', color: territoire ? '#1C1A17' : '#7A736A' }}
                                title="Écrit à la génération depuis la zone de chalandise — il suit la zone quand elle change">
                                {territoire ? <>🗺 {territoire}</> : <>Sans zone : « {reseau.territoire || defs.get('territoire')!.defaut || '—'} »</>}
                              </div>
                            </div>
                          )}
                        </div>
                      </div>
                      <div style={{ ...bloc, marginTop: 14, padding: 0, overflow: 'hidden' }}>
                        <button type="button" onClick={() => setReseauOuvert((x) => !x)} style={{ width: '100%', display: 'flex', alignItems: 'center', gap: 10, border: 'none', background: '#FBF9F5', padding: '13px 18px', cursor: 'pointer', fontFamily: FONT, textAlign: 'left' }}>
                          <span style={{ fontSize: '13px', fontWeight: 600, flex: 1 }}>Conditions du réseau</span>
                          <span style={{ width: 110, textAlign: 'center', fontSize: '11px', fontWeight: 600, borderRadius: 999, padding: '3px 0', background: adaptees.length ? '#F6E7E9' : '#fff', color: adaptees.length ? ACCENT : '#7A736A' }}>{adaptees.length ? `📍 ${adaptees.length} adaptée${adaptees.length > 1 ? 's' : ''}` : '= réseau'}</span>
                          <span style={{ color: '#7A736A', fontSize: '12px', width: 14 }}>{reseauOuvert ? '▾' : '▸'}</span>
                        </button>
                        {reseauOuvert && groupesReseau.map((g) => (
                          <div key={g.titre} style={{ padding: '4px 18px 10px' }}>
                            <div style={{ fontSize: '11px', fontWeight: 600, color: '#5C5852', letterSpacing: '.06em', textTransform: 'uppercase', padding: '10px 0 6px' }}>{g.titre}</div>
                            {g.cles.map((k) => {
                              const v = cond[k] ?? '', d = defs.get(k)!
                              return (
                                <div key={k} className="crm-ne-cond" style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '4px 0' }}>
                                  <span style={{ flex: '0 0 230px', fontSize: '12.5px', color: '#1C1A17' }} title={k}>{d.label}</span>
                                  <input style={{ ...input, flex: 1, fontSize: '13px', padding: '8px 10px', borderColor: v.trim() ? 'rgba(141,29,44,.45)' : 'rgba(34,34,34,.14)' }} value={v}
                                    placeholder={reseau[k] || d.defaut || '—'} onChange={(e) => setCond((c) => ({ ...c, [k]: e.target.value }))} />
                                  <span style={{ width: 88, flex: '0 0 auto', textAlign: 'center', fontSize: '11px', fontWeight: 600, borderRadius: 999, padding: '3px 0', background: v.trim() ? '#F6E7E9' : '#EDE7DE', color: v.trim() ? ACCENT : '#7A736A' }}>{v.trim() ? '📍 adaptée' : reseau[k] ? '= réseau' : d.defaut ? 'défaut' : 'non fixée'}</span>
                                </div>
                              )
                            })}
                          </div>
                        ))}
                      </div>
                    </>}
              </>
            ) : (
              <>
                <h2 style={titreEtape}>Publication</h2>
                <div style={{ ...bloc, display: 'flex', alignItems: 'center', gap: 14, opacity: o.kind === 'avail' ? 1 : 0.6 }}
                  title={o.kind === 'avail' ? 'Proposé dans la liste « Emplacement souhaité » du formulaire de la page franchise' : 'Seul un emplacement « Disponible » se propose sur la page franchise'}>
                  <div style={{ flex: 1, fontSize: '14px', fontWeight: 600 }}>Proposer sur la page franchise</div>
                  <button type="button" role="switch" aria-checked={!!o.onLanding} disabled={o.kind !== 'avail'} onClick={() => set({ onLanding: !o.onLanding })}
                    style={{ width: 46, height: 27, flex: '0 0 auto', borderRadius: 999, border: 'none', padding: 3, background: o.onLanding ? VERT : '#E6E0D8', cursor: o.kind === 'avail' ? 'pointer' : 'default', display: 'flex', justifyContent: o.onLanding ? 'flex-end' : 'flex-start' }}>
                    <span style={{ width: 21, height: 21, borderRadius: '50%', background: '#fff', boxShadow: '0 1px 3px rgba(0,0,0,.25)' }} />
                  </button>
                </div>
                <div style={{ ...bloc, marginTop: 14 }}>
                  <div style={{ fontSize: '13px', fontWeight: 600, marginBottom: 8 }}>Récapitulatif</div>
                  <Ligne ok={!!ville} txt={nom || 'Ville à saisir'} detail={info ? `${cp} ${info.commune} · ${info.province}` : cp} onClick={() => setEtape(0)} />
                  <Ligne ok={o.lat != null} txt={o.lat != null ? 'Situé sur la carte' : 'Pas situé sur la carte'} onClick={() => setEtape(0)} />
                  <Ligne ok={!!photo} txt={photo ? 'Photo' : 'Sans photo'} onClick={() => setEtape(0)} />
                  <Ligne ok={zone.cps.length > 0} txt={zone.cps.length ? `Zone de chalandise — ${zone.cps.length} code${zone.cps.length > 1 ? 's' : ''} ${zone.cps.length > 1 ? 'postaux' : 'postal'}${zone.exclusif ? ', exclusive' : ''}` : 'Sans zone de chalandise'} onClick={() => setEtape(1)} />
                  <Ligne ok={!!(pre || full)} txt={[pre && 'Pré-étude', full && 'Étude complète'].filter(Boolean).join(' · ') || 'Sans étude de marché'} onClick={() => setEtape(2)} />
                  <Ligne ok={!!((o.surface ?? '').trim() || (o.revenue ?? '').trim())} txt={[o.surface, o.completion, o.revenue && `CA ${o.revenue}`, o.investment && `invest. ${o.investment}`].filter((x) => (x ?? '').toString().trim()).join(' · ') || 'Chiffres du projet à compléter'} onClick={() => setEtape(2)} />
                  {defs.size > 0 && <Ligne ok txt={`Conditions du contrat — ${Object.keys(valeursAEcrire()).length} pour ce lieu, le reste du réseau`} onClick={() => setEtape(3)} />}
                </div>
                {erreur && <div style={{ fontSize: '13px', color: '#9B2C2C', marginTop: 12 }}>⚠ {erreur}</div>}
              </>
            )}
          </div>

          {/* Aperçu de la fiche, mis à jour à chaque saisie */}
          <aside className="crm-ne-apercu" style={{ width: 300, flex: '0 0 auto', borderLeft: '1px solid #E6E0D8', background: '#FBF9F5', padding: '22px 20px', overflowY: 'auto' }}>
            <div style={{ fontSize: '10.5px', letterSpacing: '.12em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 600, marginBottom: 12 }}>Aperçu</div>
            <div style={{ borderRadius: 12, overflow: 'hidden', border: '1px solid #E6E0D8', background: '#fff' }}>
              <div style={{ height: 130, background: photoUrl ? `center/cover no-repeat url("${photoUrl}")` : '#EDE7DE', display: 'flex', alignItems: 'center', justifyContent: 'center', color: '#B8B2A8', fontSize: '28px' }}>{photoUrl ? '' : '🏪'}</div>
              <div style={{ padding: '12px 14px 14px' }}>
                <div style={{ fontSize: '15px', fontWeight: 600, lineHeight: 1.3 }}>{ville || 'Nouvel emplacement'}</div>
                <div style={{ fontSize: '12.5px', color: '#5C5852', marginTop: 2, minHeight: 17 }}>{(o.spot ?? '').trim()}</div>
                <div style={{ fontSize: '12px', color: '#7A736A', marginTop: 2, minHeight: 16 }}>{info ? `${cp} ${info.commune} · ${info.province}` : cp}</div>
                <span style={{ display: 'inline-block', marginTop: 10, borderRadius: 8, padding: '4px 11px', fontSize: '11.5px', fontWeight: 600, background: kind.bg, color: kind.fg }}>{kind.label}</span>
              </div>
            </div>
            <div style={{ marginTop: 14, display: 'flex', flexDirection: 'column', gap: 7 }}>
              <Info l="Carte" v={o.lat != null ? '✓ situé' : '—'} />
              <Info l="Zone" v={zone.cps.length ? `${zone.cps.length} CP${zone.exclusif ? ' · excl.' : ''}` : '—'} />
              <Info l="Surface" v={(o.surface ?? '').trim() || '—'} />
              <Info l="CA prévu" v={(o.revenue ?? '').trim() || '—'} />
              <Info l="Investissement" v={(o.investment ?? '').trim() || '—'} />
              <Info l="Études" v={[pre && 'pré', full && 'complète'].filter(Boolean).join(' · ') || '—'} />
              <Info l="Conditions" v={defs.size ? `${Object.keys(valeursAEcrire()).length} pour ce lieu` : '—'} />
              <Info l="Page franchise" v={o.kind === 'avail' && o.onLanding ? '✓ proposé' : '—'} />
            </div>
          </aside>
        </div>

        {/* Pied : navigation */}
        {!fini && (
          <div style={{ flex: '0 0 auto', display: 'flex', alignItems: 'center', gap: 10, padding: '14px 24px', borderTop: '1px solid #E6E0D8', background: '#fff' }}>
            {etape > 0 && <button onClick={() => setEtape((e) => e - 1)} style={gris}>‹ Retour</button>}
            <span style={{ flex: 1 }} />
            {etape < ETAPES.length - 1
              ? <button onClick={() => void suivant()} disabled={!ville || loc === 'busy'} title={!ville ? 'Saisissez la ville (ou un code postal belge)' : undefined}
                  style={{ ...plein, padding: '11px 22px', opacity: !ville || loc === 'busy' ? 0.5 : 1, cursor: !ville ? 'default' : 'pointer' }}>
                  {loc === 'busy' ? 'Localisation…' : etape === 1 && !zone.cps.length ? 'Continuer sans zone →' : 'Continuer →'}
                </button>
              : <button onClick={() => void creer()} disabled={busy || !ville} style={{ ...plein, padding: '11px 22px', opacity: busy ? 0.6 : 1 }}>{busy ? 'Création…' : 'Créer l’emplacement'}</button>}
          </div>
        )}
      </div>
    </div>
  )
}

function Champ({ l, v, ph, onChange }: { l: string; v: string; ph: string; onChange: (v: string) => void }) {
  return <div><label style={label}>{l}</label><input style={input} value={v} placeholder={ph} onChange={(e) => onChange(e.target.value)} /></div>
}

/** Ligne de récapitulatif ou de bilan : coche (colonne fixe), texte, détail. */
function Ligne({ ok, txt, detail, onClick }: { ok: boolean; txt: string; detail?: string; onClick?: () => void }) {
  return (
    <div onClick={onClick} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '7px 0', borderTop: '1px solid #EDE7DE', cursor: onClick ? 'pointer' : 'default' }}>
      <span style={{ width: 20, flex: '0 0 auto', textAlign: 'center', fontSize: '13px', fontWeight: 600, color: ok ? VERT : '#B4690E' }}>{ok ? '✓' : '○'}</span>
      <span style={{ flex: 1, minWidth: 0, fontSize: '13px', color: '#1C1A17' }}>{txt}</span>
      {detail && <span style={{ flex: '0 0 auto', fontSize: '12px', color: '#7A736A' }}>{detail}</span>}
    </div>
  )
}

function Info({ l, v }: { l: string; v: string }) {
  return (
    <div style={{ display: 'flex', alignItems: 'baseline', gap: 8, fontSize: '12.5px' }}>
      <span style={{ width: 104, flex: '0 0 auto', color: '#7A736A' }}>{l}</span>
      <span style={{ flex: 1, minWidth: 0, fontWeight: 500, color: v === '—' ? '#B8B2A8' : '#1C1A17', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{v}</span>
    </div>
  )
}

/** Un PDF à joindre : le nom choisi, ✕ pour le retirer. */
function Fichier({ titre, f, onPick }: { titre: string; f: File | null; onPick: (f: File | null) => void }) {
  return (
    <div style={{ display: 'flex', alignItems: 'center', gap: 12, border: '1px solid #E6E0D8', borderRadius: 12, padding: '10px 12px', background: '#fff' }}>
      <span style={{ width: 34, height: 34, flex: '0 0 auto', borderRadius: 8, background: '#EDE7DE', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 15 }}>📄</span>
      <div style={{ flex: 1, minWidth: 0 }}>
        <div style={{ fontSize: '13px', fontWeight: 600 }}>{titre}</div>
        <div style={{ fontSize: '11.5px', color: f ? VERT : '#7A736A', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{f ? `✓ ${f.name}` : 'Aucun fichier'}</div>
      </div>
      {f && <button type="button" onClick={() => onPick(null)} title="Retirer" style={{ ...gris, padding: '6px 10px', color: ACCENT }}>✕</button>}
      <label style={{ ...gris, padding: '7px 12px', fontSize: '12.5px', whiteSpace: 'nowrap' }}>
        {f ? 'Remplacer' : '＋ PDF'}
        <input type="file" accept="application/pdf,.pdf" style={{ display: 'none' }} onChange={(e) => { onPick(e.target.files?.[0] ?? null); e.currentTarget.value = '' }} />
      </label>
    </div>
  )
}
