import { useEffect, useMemo, useRef, useState } from 'react'
import {
  chercherEmailsPistes, contactsAgencesNl, creerAgencesDepuisPistes, ecrireModeleAgences, envoyerAgences, lireModeleAgences,
  listerPistesAgences, majPisteAgence, rechercherAgences, smsPretAgences, urlBrochureAgences, nomBrochureAgences, deposerFichierProjet, urlFichierProjet, lireSuiviEnvoi, ecrireSuiviEnvoi,
  type AgenceContactNl, type EnvoiAgenceResultat, type ModeleAgences, type PisteAgence, type PistesAgences,
} from './api'
import { chargerCp } from './cpBelgique'
import { coutSms } from './EcrireGroupe'
import { e164, smsMobile } from './PremierMailGroupe'
import { BlocSuiviEnvoi } from './SuiviEnvoi'

/*
 * Développement → Agences : prospection (client, 1er nov. 2026 : « récupérer les agences
 * immobilières et créer les fiches », « même pour toute la Belgique » ; « leur envoyer un
 * mail type, français ou néerlandais, avec une annexe — brochure et ce qu'on cherche »).
 *  - TrouverAgences : Google commune par commune (table bpost), e-mails lus sur les sites,
 *    fiches créées sur coche ;
 *  - EnvoiAgences : e-mail type FR / NL selon la langue du contact + brochure PDF de SA langue.
 */

const ACCENT = '#8D1D2C'
const MUT = '#7A736A'
const SEC = '#5C5852'
const LIGNE = 'rgba(34,34,34,.1)'
const VERT = '#1A6629'
const AMBRE = '#A0610A'
const champ: React.CSSProperties = { width: '100%', boxSizing: 'border-box', border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '6px 9px', fontSize: '12.5px', fontFamily: 'inherit', background: '#fff', color: '#1C1A17' }
const bouton: React.CSSProperties = { border: '0.5px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '6px 11px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }
const boutonPlein: React.CSSProperties = { ...bouton, background: ACCENT, color: '#fff' }
const badge = (bg: string, fg: string, w: number): React.CSSProperties => ({ display: 'inline-block', width: w, flex: '0 0 auto', boxSizing: 'border-box', textAlign: 'center', fontSize: '10.5px', fontWeight: 400, borderRadius: 6, padding: '3px 4px', background: bg, color: fg, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' })
const col = (w: number): React.CSSProperties => ({ width: w, flex: '0 0 auto', minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' })

function Fenetre({ titre, onClose, children, large = 1280 }: { titre: string; onClose: () => void; children: React.ReactNode; large?: number }) {
  useEffect(() => {
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); onClose() } }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  }, [onClose])
  return (
    <div className="crm-plein-fond" onClick={onClose} style={{ position: 'fixed', inset: 0, background: 'rgba(29,29,31,.32)', zIndex: 210, display: 'flex', alignItems: 'flex-start', justifyContent: 'center', padding: '28px 16px', overflowY: 'auto' }}>
      <div onClick={(e) => e.stopPropagation()} role="dialog" aria-label={titre}
        style={{ background: '#fff', borderRadius: 12, width: '100%', maxWidth: large, boxShadow: '0 20px 60px rgba(0,0,0,.18)', display: 'flex', flexDirection: 'column', maxHeight: 'calc(100vh - 56px)' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '14px 18px', borderBottom: `1px solid ${LIGNE}` }}>
          <h3 style={{ margin: 0, fontSize: 17, fontWeight: 400 }}>{titre}</h3>
          <button type="button" onClick={onClose} aria-label="Fermer" style={{ marginLeft: 'auto', border: 'none', background: '#EDE7DE', width: 28, height: 28, borderRadius: 8, cursor: 'pointer', fontSize: 14 }}>✕</button>
        </div>
        {children}
      </div>
    </div>
  )
}

type Commune = { nom: string; cp: string; province: string }
const sansAccent = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim()
const cleCommune = (nom: string, cp: string) => sansAccent(nom) + '|' + cp

/* ============================================================ Trouver */

export function TrouverAgences({ onClose, onCreees }: { onClose: () => void; onCreees: (n: number) => void }) {
  const [communes, setCommunes] = useState<Commune[] | null>(null)
  const [data, setData] = useState<PistesAgences | null>(null)
  const [erreur, setErreur] = useState('')
  const [zone, setZone] = useState('')   // '' = toute la Belgique, sinon une province
  const [forcer, setForcer] = useState(false)
  const [encours, setEncours] = useState<null | { quoi: string; fait: number; total: number }>(null)
  const stop = useRef(false)
  const [bilan, setBilan] = useState('')
  const [coche, setCoche] = useState<Set<string>>(new Set())
  const [filtre, setFiltre] = useState<'tous' | 'email' | 'sans' | 'creees' | 'ecartees'>('tous')
  const [prov, setProv] = useState('')
  const [cherche, setCherche] = useState('')
  const [voir, setVoir] = useState(300)
  const [edite, setEdite] = useState<string | null>(null)

  const relire = async () => { const r = await listerPistesAgences(); if (r.d) { setData(r.d); setErreur('') } else setErreur(r.erreur) }
  useEffect(() => {
    void relire()
    void chargerCp().then((t) => {
      const par = new Map<string, Commune>()
      for (const i of t.values()) {
        const k = sansAccent(i.commune)
        const deja = par.get(k)
        if (!deja || i.cp < deja.cp) par.set(k, { nom: i.commune, cp: i.cp, province: i.province })
      }
      setCommunes([...par.values()].sort((a, b) => a.cp.localeCompare(b.cp)))
    }).catch(() => setCommunes([]))
  }, [])

  const provinces = useMemo(() => [...new Set((communes ?? []).map((c) => c.province))].sort((a, b) => a.localeCompare(b, 'fr')), [communes])
  const faites = useMemo(() => new Set((data?.recherches.communes ?? []).filter((c) => !c.erreur && Date.now() - new Date(c.le.replace(' ', 'T')).getTime() < 30 * 86400_000).map((c) => cleCommune(c.commune, c.cp))), [data])
  const cible = useMemo(() => (communes ?? []).filter((c) => !zone || c.province === zone), [communes, zone])
  const restantes = useMemo(() => cible.filter((c) => forcer || !faites.has(cleCommune(c.nom, c.cp))), [cible, faites, forcer])

  const lancer = async () => {
    if (!restantes.length) return
    stop.current = false
    let nouv = 0, trouv = 0
    const errs: string[] = []
    setBilan('')
    for (let i = 0; i < restantes.length && !stop.current; i += 4) {
      setEncours({ quoi: `Recherche Google : ${restantes[i].nom}…`, fait: i, total: restantes.length })
      const r = await rechercherAgences(restantes.slice(i, i + 4).map((c) => ({ cp: c.cp, nom: c.nom })), forcer)
      if (!r.d) { errs.push(r.erreur); break }
      nouv += r.d.nouvelles; trouv += r.d.trouvees
      errs.push(...r.d.erreurs)
      if (r.d.erreurs.some((e) => /Clé|API key|PERMISSION|billing/i.test(e))) break
      if (i % 20 === 0) void relire()
    }
    setEncours(null)
    await relire()
    setBilan(`${trouv} agence${trouv > 1 ? 's' : ''} lue${trouv > 1 ? 's' : ''}, ${nouv} nouvelle${nouv > 1 ? 's' : ''}` + (stop.current ? ' · arrêté' : '') + (errs.length ? ` · ⚠ ${errs.length} erreur${errs.length > 1 ? 's' : ''} : ${errs.slice(0, 2).join(' · ')}` : ''))
  }

  const pistes = data?.pistes ?? []
  const t = sansAccent(cherche)
  const vue = useMemo(() => pistes.filter((p) => {
    if (prov && p.province !== prov) return false
    if (filtre === 'ecartees') { if (!p.ecarte) return false } else if (p.ecarte) return false
    if (filtre === 'email' && !p.email) return false
    if (filtre === 'sans' && p.email) return false
    if (filtre === 'creees' && !p.agenceId) return false
    if (t && !sansAccent([p.nom, p.ville, p.cp, p.email, p.site].join(' ')).includes(t)) return false
    return true
  }), [pistes, prov, filtre, t])
  const n = (f: typeof filtre) => pistes.filter((p) => (!prov || p.province === prov) && (f === 'ecartees' ? p.ecarte : !p.ecarte && (f === 'tous' || (f === 'email' ? !!p.email : f === 'sans' ? !p.email : !!p.agenceId)))).length
  const cochees = vue.filter((p) => coche.has(p.id))
  const aChercher = (cochees.length ? cochees : vue).filter((p) => !p.email && p.site && p.emailEtat === '')
  const aCreer = cochees.filter((p) => !p.agenceId)

  const chercherEmails = async () => {
    stop.current = false
    const liste = aChercher
    for (let i = 0; i < liste.length && !stop.current; i += 6) {
      setEncours({ quoi: `E-mails lus sur les sites : ${liste[i].nom}…`, fait: i, total: liste.length })
      const r = await chercherEmailsPistes(liste.slice(i, i + 6).map((p) => p.id))
      if (r.d) {
        const m = new Map(r.d.resultats.map((x) => [x.id, x]))
        setData((d) => d && { ...d, pistes: d.pistes.map((p) => { const x = m.get(p.id); return x ? { ...p, email: x.email, emailsAutres: x.emailsAutres, emailEtat: x.emailEtat } : p }) })
      } else { setBilan('⚠ ' + r.erreur); break }
    }
    setEncours(null)
  }
  const creer = async () => {
    const ids = aCreer.map((p) => p.id)
    if (!ids.length) return
    const sans = aCreer.filter((p) => !p.email).length
    if (!window.confirm(`Créer ${ids.length} fiche${ids.length > 1 ? 's' : ''} d’agence (statut « à contacter »)${sans ? ` — dont ${sans} sans e-mail` : ''} ?`)) return
    setEncours({ quoi: 'Création des fiches…', fait: 0, total: ids.length })
    let creees = 0, deja = 0
    for (let i = 0; i < ids.length; i += 100) {
      const r = await creerAgencesDepuisPistes(ids.slice(i, i + 100))
      if (r.d) { creees += r.d.creees; deja += r.d.deja } else { setBilan('⚠ ' + r.erreur); break }
    }
    setEncours(null)
    setCoche(new Set())
    await relire()
    setBilan(`${creees} fiche${creees > 1 ? 's' : ''} créée${creees > 1 ? 's' : ''}` + (deja ? ` · ${deja} déjà connue${deja > 1 ? 's' : ''}` : ''))
    if (creees) onCreees(creees)
  }
  const ecarter = async (ids: string[], v: boolean) => {
    for (const id of ids) await majPisteAgence(id, { ecarte: v })
    setData((d) => d && { ...d, pistes: d.pistes.map((p) => (ids.includes(p.id) ? { ...p, ecarte: v } : p)) })
    setCoche(new Set())
  }
  const poserEmail = async (p: PisteAgence, email: string) => {
    const r = await majPisteAgence(p.id, { email })
    if (!r.d) { window.alert(r.erreur); return }
    setData((d) => d && { ...d, pistes: d.pistes.map((x) => (x.id === p.id ? { ...x, email: email.trim().toLowerCase(), emailEtat: email.trim() ? 'manuel' : 'absent' } : x)) })
    setEdite(null)
  }

  const etatEmail = (p: PisteAgence) => {
    if (edite === p.id) return (
      <form onSubmit={(e) => { e.preventDefault(); void poserEmail(p, (e.currentTarget.elements.namedItem('e') as HTMLInputElement).value) }} style={{ display: 'flex', gap: 4 }}>
        <input name="e" defaultValue={p.email} autoFocus placeholder="info@agence.be" style={{ ...champ, padding: '3px 6px', fontSize: '12px' }} onKeyDown={(e) => { if (e.key === 'Escape') { e.stopPropagation(); setEdite(null) } }} />
        <button type="submit" style={{ ...bouton, padding: '3px 7px', fontSize: '11.5px' }}>✓</button>
      </form>
    )
    const libre = (contenu: React.ReactNode, titre: string) => <button type="button" onClick={() => setEdite(p.id)} title={titre + ' · cliquer pour corriger'} style={{ border: 'none', background: 'transparent', padding: 0, cursor: 'pointer', fontFamily: 'inherit', fontSize: '12px', textAlign: 'left', maxWidth: '100%', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', color: 'inherit' }}>{contenu}</button>
    if (p.email) return libre(<span>{p.email}</span>, p.emailsAutres ? `Autres adresses du site : ${p.emailsAutres}` : p.emailEtat === 'manuel' ? 'Saisi à la main' : 'Lu sur le site')
    if (p.emailEtat === 'absent') return libre(<span style={{ color: AMBRE }}>introuvable sur le site</span>, 'Aucune adresse sur la page d’accueil ni la page contact')
    if (p.emailEtat === 'erreur') return libre(<span style={{ color: AMBRE }}>site illisible</span>, 'Le site n’a pas répondu')
    if (!p.site || p.emailEtat === 'sans_site') return libre(<span style={{ color: MUT }}>pas de site</span>, 'Google ne connaît pas son site')
    return libre(<span style={{ color: MUT }}>à chercher</span>, 'Pas encore lu sur le site')
  }
  const etat = (p: PisteAgence) => p.ecarte ? <span style={badge('#EDE7DE', MUT, 92)}>Écartée</span>
    : p.creee ? <span style={badge('#E3F1E6', VERT, 92)}>✓ Fiche créée</span>
      : p.agenceId ? <span style={badge('#EEF2FA', '#2457A6', 92)} title="Une fiche existe déjà (même site, même nom ou même fiche Google)">Déjà connue</span>
        : <span style={badge('#EDE7DE', SEC, 92)}>À créer</span>

  const chip = (k: typeof filtre, l: string) => (
    <button key={k} type="button" onClick={() => setFiltre(k)} aria-pressed={filtre === k}
      style={{ ...bouton, padding: '4px 9px', fontSize: '12px', ...(filtre === k ? { background: ACCENT, color: '#fff' } : {}) }}>
      {l} <span style={{ opacity: .75, marginLeft: 3 }}>{n(k)}</span>
    </button>
  )
  const toutCoche = vue.length > 0 && vue.slice(0, voir).every((p) => coche.has(p.id))

  return (
    <Fenetre titre="🔎 Trouver des agences immobilières" onClose={() => { stop.current = true; onClose() }} large={1320}>
      <div style={{ padding: '14px 18px', borderBottom: `1px solid ${LIGNE}`, display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: 10 }}>
        {data && !data.google && <div style={{ width: '100%', color: '#9B2C2C', fontSize: '12.5px' }}>⚠ Clé Google absente : Paramètres → Connexions → « Étude de faisabilité (Scouting) ».</div>}
        <label style={{ fontSize: '12.5px', color: SEC }}>Où</label>
        <select value={zone} onChange={(e) => setZone(e.target.value)} style={{ ...champ, width: 'auto', minWidth: 210 }} disabled={!!encours}>
          <option value="">Toute la Belgique</option>
          {provinces.map((p) => <option key={p} value={p}>{p}</option>)}
        </select>
        <span style={{ fontSize: '12.5px', color: SEC }} title="Chaque commune : une recherche Google (60 agences au plus). Une commune cherchée il y a moins de 30 jours est passée.">
          {communes === null ? 'Lecture des communes…' : `${cible.length} communes · ${cible.length - restantes.length} déjà cherchées`}
        </span>
        <label style={{ fontSize: '12px', color: SEC, display: 'inline-flex', alignItems: 'center', gap: 5 }}>
          <input type="checkbox" checked={forcer} onChange={(e) => setForcer(e.target.checked)} disabled={!!encours} /> Refaire les communes déjà cherchées
        </label>
        <span style={{ marginLeft: 'auto', display: 'inline-flex', gap: 6 }}>
          {encours
            ? <button type="button" onClick={() => { stop.current = true }} style={bouton}>■ Arrêter</button>
            : <button type="button" onClick={() => void lancer()} disabled={!restantes.length || !data?.google} style={{ ...boutonPlein, opacity: !restantes.length || !data?.google ? .45 : 1 }}
                title={`Environ ${restantes.length} à ${restantes.length * 3} appels à Google (facturés par Google à la clé du Scouting)`}>
                Chercher dans {restantes.length} commune{restantes.length > 1 ? 's' : ''}
              </button>}
        </span>
        {encours && (
          <div style={{ width: '100%' }}>
            <div style={{ fontSize: '12px', color: SEC, marginBottom: 4 }}>{encours.quoi} {encours.fait}/{encours.total}</div>
            <div style={{ height: 6, background: '#EDE7DE', borderRadius: 3, overflow: 'hidden' }}><div style={{ width: `${Math.round(100 * encours.fait / Math.max(1, encours.total))}%`, height: '100%', background: ACCENT }} /></div>
          </div>
        )}
        {bilan && !encours && <div style={{ width: '100%', fontSize: '12.5px', color: bilan.includes('⚠') ? AMBRE : VERT }}>{bilan}</div>}
        {erreur && <div style={{ width: '100%', fontSize: '12.5px', color: '#9B2C2C' }}>⚠ {erreur}</div>}
      </div>

      <div style={{ padding: '10px 18px', display: 'flex', flexWrap: 'wrap', gap: 6, alignItems: 'center', borderBottom: `1px solid ${LIGNE}` }}>
        {chip('tous', 'Trouvées')}{chip('email', 'Avec e-mail')}{chip('sans', 'Sans e-mail')}{chip('creees', 'Fiches')}{chip('ecartees', 'Écartées')}
        <select value={prov} onChange={(e) => setProv(e.target.value)} style={{ ...champ, width: 'auto' }} aria-label="Province">
          <option value="">Toutes les provinces</option>
          {[...new Set(pistes.map((p) => p.province).filter(Boolean))].sort().map((p) => <option key={p} value={p}>{p}</option>)}
        </select>
        <input value={cherche} onChange={(e) => setCherche(e.target.value)} placeholder="🔍 Nom, ville, e-mail…" style={{ ...champ, width: 200 }} />
        <span style={{ marginLeft: 'auto', display: 'inline-flex', gap: 6, flexWrap: 'wrap' }}>
          <button type="button" disabled={!!encours || !aChercher.length} onClick={() => void chercherEmails()} style={{ ...bouton, opacity: encours || !aChercher.length ? .45 : 1 }}
            title={cochees.length ? 'Les agences cochées' : 'Toutes les agences affichées qui ont un site'}>🔎 Chercher les e-mails ({aChercher.length})</button>
          <button type="button" disabled={!cochees.length || !!encours} onClick={() => void ecarter(cochees.map((p) => p.id), filtre !== 'ecartees')} style={{ ...bouton, opacity: !cochees.length ? .45 : 1 }}>
            {filtre === 'ecartees' ? '↺ Remettre' : 'Écarter'}</button>
          <button type="button" disabled={!aCreer.length || !!encours} onClick={() => void creer()} style={{ ...boutonPlein, opacity: !aCreer.length || encours ? .45 : 1 }}>＋ Créer {aCreer.length} fiche{aCreer.length > 1 ? 's' : ''}</button>
        </span>
      </div>

      <div style={{ overflow: 'auto', flex: '1 1 auto', minHeight: 200 }}>
        <div style={{ minWidth: 1100 }}>
          <div style={{ display: 'flex', gap: 10, alignItems: 'center', padding: '7px 18px', fontSize: '10.5px', fontWeight: 400, letterSpacing: '.06em', textTransform: 'uppercase', color: MUT, borderBottom: `1px solid ${LIGNE}`, position: 'sticky', top: 0, background: '#fff', zIndex: 1 }}>
            <span style={col(22)}><input type="checkbox" checked={toutCoche} onChange={() => setCoche(toutCoche ? new Set() : new Set(vue.slice(0, voir).map((p) => p.id)))} aria-label="Tout cocher" /></span>
            <span style={{ flex: '1 1 auto', minWidth: 0 }}>Agence</span>
            <span style={col(170)}>Localité</span>
            <span style={col(36)}>Lg</span>
            <span style={col(56)}>Note</span>
            <span style={col(116)}>Téléphone</span>
            <span style={col(250)}>E-mail</span>
            <span style={col(92)}>Fiche</span>
          </div>
          {!data ? <div style={{ padding: 18, color: MUT, fontSize: '13px' }}>Lecture…</div>
            : vue.length === 0 ? <div style={{ padding: 18, color: MUT, fontSize: '13px' }}>{pistes.length ? 'Aucune agence dans ce filtre.' : 'Aucune agence trouvée pour l’instant.'}</div>
              : vue.slice(0, voir).map((p) => (
                <div key={p.id} style={{ display: 'flex', gap: 10, alignItems: 'center', padding: '6px 18px', borderBottom: `1px solid ${LIGNE}`, fontSize: '12.5px', background: coche.has(p.id) ? '#F6EDEE' : undefined, opacity: p.ecarte ? .55 : 1 }}>
                  <span style={col(22)}><input type="checkbox" checked={coche.has(p.id)} onChange={() => setCoche((s) => { const x = new Set(s); if (x.has(p.id)) x.delete(p.id); else x.add(p.id); return x })} aria-label={p.nom} /></span>
                  <span style={{ flex: '1 1 auto', minWidth: 0 }}>
                    <span style={{ display: 'block', fontWeight: 400, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }} title={p.adresse}>{p.nom}</span>
                    {p.site && <a href={p.site} target="_blank" rel="noreferrer" style={{ fontSize: '11px', color: MUT, display: 'block', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{p.site.replace(/^https?:\/\/(www\.)?/, '').replace(/\/$/, '')}</a>}
                  </span>
                  <span style={col(170)} title={p.adresse}>{p.cp} {p.ville}<span style={{ display: 'block', fontSize: '11px', color: MUT }}>{p.province}</span></span>
                  <span style={col(36)}><span style={badge(p.lang === 'nl' ? '#FFF4D6' : '#EEF2FA', p.lang === 'nl' ? '#8A5A00' : '#2457A6', 30)}>{p.lang.toUpperCase()}</span></span>
                  <span style={{ ...col(56), color: SEC }} title={p.avis ? `${p.avis} avis Google` : undefined}>{p.note != null ? `★ ${String(p.note).replace('.', ',')}` : '—'}</span>
                  <span style={{ ...col(116), color: SEC }}>{p.telephone || '—'}</span>
                  <span style={col(250)}>{etatEmail(p)}</span>
                  <span style={col(92)}>{etat(p)}</span>
                </div>
              ))}
          {vue.length > voir && <div style={{ padding: 12, textAlign: 'center' }}><button type="button" onClick={() => setVoir((v) => v + 300)} style={bouton}>Afficher 300 de plus ({vue.length - voir} restantes)</button></div>}
        </div>
      </div>
    </Fenetre>
  )
}

/* ============================================================== Envoi */

const PROSPECTE_JOURS = 90

export function EnvoiAgences({ onClose, onEnvoye }: { onClose: () => void; onEnvoye: (n: number) => void }) {
  const [contacts, setContacts] = useState<AgenceContactNl[] | null>(null)
  const [modele, setModele] = useState<ModeleAgences | null>(null)
  const [erreur, setErreur] = useState('')
  const [coche, setCoche] = useState<Set<number>>(new Set())
  const [filtre, setFiltre] = useState<'jamais' | 'deja' | 'tous'>('jamais')
  const [prov, setProv] = useState('')
  const [lg, setLg] = useState<'' | 'fr' | 'nl'>('')
  const [cherche, setCherche] = useState('')
  const [onglet, setOnglet] = useState<'fr' | 'nl'>('fr')
  const [editBrochure, setEditBrochure] = useState(false)
  const [brochure, setBrochure] = useState(true)
  const [suivi, setSuiviEtat] = useState(lireSuiviEnvoi)
  const setSuivi = (v: { lien: boolean; accuse: boolean }) => { setSuiviEtat(v); ecrireSuiviEnvoi(v) }
  const [smsPret, setSmsPret] = useState<boolean | null>(null)
  const [avecSms, setAvecSms] = useState(true)
  const [modifie, setModifie] = useState(false)
  const [apercu, setApercu] = useState<EnvoiAgenceResultat | null>(null)
  const [encours, setEncours] = useState<null | { fait: number; total: number }>(null)
  const [resultats, setResultats] = useState<EnvoiAgenceResultat[] | null>(null)
  const stop = useRef(false)

  useEffect(() => {
    void contactsAgencesNl().then((r) => { if (r.d) setContacts(r.d.contacts); else setErreur(r.erreur) })
    void lireModeleAgences().then((r) => { if (r.d) setModele(r.d); else setErreur(r.erreur) })
    void smsPretAgences().then((r) => setSmsPret(!!r.d?.pret))
  }, [])

  const exclu = (c: AgenceContactNl) => !c.email ? 'sans e-mail' : c.nlStop ? 'désinscrit' : c.nlChoix === 'non' ? 'ne reçoit pas' : ''
  /** Le numéro du SMS : celui du contact, sinon celui de l'agence ; 'mobile' | 'fixe' | ''. */
  const tel = (c: AgenceContactNl) => { const n = e164(c.telephone || c.agenceTel || ''); return { n, etat: !n ? '' : smsMobile(n) ? 'mobile' : 'fixe' } }
  const sms = avecSms && !!smsPret
  const recent = (c: AgenceContactNl) => !!c.prospecteLe && Date.now() - new Date(c.prospecteLe.replace(' ', 'T')).getTime() < PROSPECTE_JOURS * 86400_000
  const t = sansAccent(cherche)
  const vue = useMemo(() => (contacts ?? []).filter((c) => {
    if (filtre === 'jamais' && c.prospecteLe) return false
    if (filtre === 'deja' && !c.prospecteLe) return false
    if (prov && (c.agenceProvince ?? '') !== prov) return false
    if (lg && (c.lang === 'nl' ? 'nl' : 'fr') !== lg) return false
    if (t && !sansAccent([c.agence, c.email, c.agenceVille, c.prenom, c.nom].join(' ')).includes(t)) return false
    return true
  }), [contacts, filtre, prov, lg, t])
  const cochables = vue.filter((c) => !exclu(c))
  const choisis = (contacts ?? []).filter((c) => coche.has(c.id))
  const nFr = choisis.filter((c) => c.lang !== 'nl').length
  const nNl = choisis.length - nFr
  const toutCoche = cochables.length > 0 && cochables.every((c) => coche.has(c.id))

  const majMail = (k: 'objet' | 'texte', v: string) => { setModifie(true); setModele((m) => m && { ...m, mail: { ...m.mail, [onglet]: { ...m.mail[onglet], [k]: v } } }) }
  const majSms = (v: string) => { setModifie(true); setModele((m) => m && { ...m, sms: { ...m.sms, [onglet]: { texte: v } } }) }
  const majBro = (k: keyof ModeleAgences['brochure']['fr'], v: string) => { setModifie(true); setModele((m) => m && { ...m, brochure: { ...m.brochure, [onglet]: { ...m.brochure[onglet], [k]: v } } }) }
  const majLien = (k: keyof ModeleAgences['liens'], v: string) => { setModifie(true); setModele((m) => m && { ...m, liens: { ...m.liens, [k]: v } }) }
  const basculerPhoto = (ref: string) => {
    setModifie(true)
    setModele((m) => m && { ...m, photos: m.photos.includes(ref) ? m.photos.filter((x) => x !== ref) : [...m.photos, ref].slice(0, 4) })
  }
  const [depot, setDepot] = useState<string | null>(null)
  const ajouterPhoto = async (f: File | undefined) => {
    if (!f) return
    setDepot('Envoi de la photo…')
    const r = await deposerFichierProjet(0, f, 'photos')
    if (!r.ok) { setDepot(null); setErreur(r.error || 'Photo non enregistrée'); return }
    const n = await lireModeleAgences()
    setDepot(null)
    if (n.d) setModele((m) => m && { ...m, photosDispo: n.d!.photosDispo, photos: r.ref && !m.photos.includes(r.ref) && m.photos.length < 4 ? [...m.photos, r.ref] : m.photos })
    if (r.ref) setModifie(true)
  }
  const enregistrer = async (): Promise<boolean> => {
    if (!modele || !modifie) return true
    const r = await ecrireModeleAgences(modele)
    if (!r.d) { setErreur(r.erreur); return false }
    setModifie(false)
    return true
  }
  const voirApercu = async () => {
    const c = choisis.find((x) => (x.lang === 'nl' ? 'nl' : 'fr') === onglet) ?? choisis[0]
    if (!c || !(await enregistrer())) return
    const r = await envoyerAgences([c.id], brochure, true, sms, suivi)
    if (r.d?.resultats[0]) setApercu(r.d.resultats[0]); else setErreur(r.erreur)
  }
  const envoyer = async () => {
    const ids = choisis.filter((c) => !exclu(c)).map((c) => c.id)
    if (!ids.length) return
    const dejaRecents = choisis.filter(recent).length
    const mobiles = choisis.filter((c) => !exclu(c) && tel(c).etat === 'mobile').length
    if (!window.confirm(`Envoyer l’e-mail à ${ids.length} contact${ids.length > 1 ? 's' : ''} d’agence (${nFr} en français, ${nNl} en néerlandais)${brochure ? (suivi.lien ? ', brochure en lien suivi' : ', brochure jointe') : ''}${suivi.accuse ? ', accusé de lecture demandé' : ''}${sms ? `, puis un SMS aux ${mobiles} mobile${mobiles > 1 ? 's' : ''}` : ''} ?` + (dejaRecents ? `\n\n${dejaRecents} ont déjà reçu cet e-mail ces ${PROSPECTE_JOURS} derniers jours.` : ''))) return
    if (!(await enregistrer())) return
    stop.current = false
    const tous: EnvoiAgenceResultat[] = []
    for (let i = 0; i < ids.length && !stop.current; i += 5) {
      setEncours({ fait: i, total: ids.length })
      const r = await envoyerAgences(ids.slice(i, i + 5), brochure, false, sms, suivi)
      if (!r.d) { setErreur(r.erreur); break }
      tous.push(...r.d.resultats)
    }
    setEncours(null)
    setResultats(tous)
    const ok = tous.filter((x) => x.statut === 'envoye')
    const quand = new Date().toISOString().slice(0, 19).replace('T', ' ')
    setContacts((cs) => cs && cs.map((c) => (ok.some((x) => x.id === c.id) ? { ...c, prospecteLe: quand } : c)))
    setCoche(new Set())
    if (ok.length) onEnvoye(ok.length)
  }

  const chip = (k: typeof filtre, l: string, nb: number) => (
    <button key={k} type="button" onClick={() => setFiltre(k)} aria-pressed={filtre === k}
      style={{ ...bouton, padding: '4px 9px', fontSize: '12px', ...(filtre === k ? { background: ACCENT, color: '#fff' } : {}) }}>
      {l} <span style={{ opacity: .75, marginLeft: 3 }}>{nb}</span>
    </button>
  )
  const m = modele
  const lbl: React.CSSProperties = { display: 'block', fontSize: '11px', fontWeight: 400, color: MUT, margin: '10px 0 4px' }

  return (
    <Fenetre titre="✉ Envoi aux agences" onClose={() => { stop.current = true; onClose() }} large={1400}>
      <div className="crm-envag" style={{ display: 'grid', gridTemplateColumns: 'minmax(0,1.15fr) minmax(0,1fr)', minHeight: 0, flex: '1 1 auto', overflow: 'hidden' }}>
        {/* destinataires */}
        <div style={{ display: 'flex', flexDirection: 'column', minHeight: 0, borderRight: `1px solid ${LIGNE}` }}>
          <div style={{ padding: '12px 16px', borderBottom: `1px solid ${LIGNE}`, display: 'flex', flexWrap: 'wrap', gap: 6, alignItems: 'center' }}>
            {chip('jamais', 'Jamais contactées', (contacts ?? []).filter((c) => !c.prospecteLe).length)}
            {chip('deja', 'Déjà contactées', (contacts ?? []).filter((c) => !!c.prospecteLe).length)}
            {chip('tous', 'Toutes', (contacts ?? []).length)}
            <select value={prov} onChange={(e) => setProv(e.target.value)} style={{ ...champ, width: 'auto' }} aria-label="Province">
              <option value="">Toutes les provinces</option>
              {[...new Set((contacts ?? []).map((c) => c.agenceProvince ?? '').filter(Boolean))].sort().map((p) => <option key={p} value={p}>{p}</option>)}
            </select>
            <select value={lg} onChange={(e) => setLg(e.target.value as typeof lg)} style={{ ...champ, width: 'auto' }} aria-label="Langue">
              <option value="">FR et NL</option><option value="fr">Français</option><option value="nl">Néerlandais</option>
            </select>
            <input value={cherche} onChange={(e) => setCherche(e.target.value)} placeholder="🔍 Agence, ville, e-mail…" style={{ ...champ, width: 170 }} />
          </div>
          <div style={{ display: 'flex', gap: 8, alignItems: 'center', padding: '6px 16px', fontSize: '10.5px', fontWeight: 400, letterSpacing: '.06em', textTransform: 'uppercase', color: MUT, borderBottom: `1px solid ${LIGNE}` }}>
            <span style={col(22)}><input type="checkbox" checked={toutCoche} onChange={() => setCoche((s) => { const x = new Set(s); cochables.forEach((c) => (toutCoche ? x.delete(c.id) : x.add(c.id))); return x })} aria-label="Tout cocher" /></span>
            <span style={{ flex: '1 1 auto', minWidth: 0 }}>Agence</span>
            <span style={col(200)}>E-mail</span>
            <span style={col(34)}>Lg</span>
            <span style={col(54)} title="Le SMS ne part que vers un mobile (numéro du contact, sinon de l'agence)">SMS</span>
            <span style={col(86)}>Contactée</span>
          </div>
          <div style={{ overflow: 'auto', flex: '1 1 auto' }}>
            {!contacts ? <div style={{ padding: 16, color: MUT, fontSize: '13px' }}>Lecture…</div>
              : vue.length === 0 ? <div style={{ padding: 16, color: MUT, fontSize: '13px' }}>Aucun contact dans ce filtre.</div>
                : vue.slice(0, 600).map((c) => {
                  const x = exclu(c)
                  return (
                    <label key={c.id} style={{ display: 'flex', gap: 8, alignItems: 'center', padding: '5px 16px', borderBottom: `1px solid ${LIGNE}`, fontSize: '12.5px', cursor: x ? 'default' : 'pointer', opacity: x ? .5 : 1, background: coche.has(c.id) ? '#F6EDEE' : undefined }}>
                      <span style={col(22)}><input type="checkbox" disabled={!!x} checked={coche.has(c.id)} onChange={() => setCoche((s) => { const y = new Set(s); if (y.has(c.id)) y.delete(c.id); else y.add(c.id); return y })} /></span>
                      <span style={{ flex: '1 1 auto', minWidth: 0 }}>
                        <span style={{ display: 'block', fontWeight: 400, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{c.agence}</span>
                        <span style={{ display: 'block', fontSize: '11px', color: MUT, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{[`${c.prenom} ${c.nom}`.trim(), c.agenceVille, c.agenceProvince].filter(Boolean).join(' · ')}</span>
                      </span>
                      <span style={{ ...col(200), color: x ? AMBRE : SEC }}>{x && !c.email ? x : c.email}{x && c.email ? ` · ${x}` : ''}</span>
                      <span style={col(34)}><span style={badge(c.lang === 'nl' ? '#FFF4D6' : '#EEF2FA', c.lang === 'nl' ? '#8A5A00' : '#2457A6', 30)}>{c.lang === 'nl' ? 'NL' : 'FR'}</span></span>
                      <span style={col(54)} title={tel(c).n || 'Aucun numéro'}>{tel(c).etat === 'mobile' ? <span style={badge('#E3F1E6', VERT, 50)}>mobile</span> : tel(c).etat === 'fixe' ? <span style={badge('#EDE7DE', MUT, 50)}>fixe</span> : <span style={{ color: MUT, fontSize: '11.5px' }}>—</span>}</span>
                      <span style={{ ...col(86), fontSize: '11.5px', color: recent(c) ? AMBRE : MUT }}>{c.prospecteLe ? new Date(c.prospecteLe.replace(' ', 'T')).toLocaleDateString('fr-BE') : '—'}</span>
                    </label>
                  )
                })}
            {vue.length > 600 && <div style={{ padding: 10, fontSize: '12px', color: MUT, textAlign: 'center' }}>600 premières lignes affichées : affinez par province ou recherche.</div>}
          </div>
        </div>

        {/* e-mail type et brochure */}
        <div style={{ overflow: 'auto', padding: '12px 18px' }}>
          {!m ? <div style={{ color: MUT, fontSize: '13px' }}>Lecture du modèle…</div> : (
            <>
              <div style={{ display: 'flex', gap: 6, alignItems: 'center', marginBottom: 6 }}>
                {(['fr', 'nl'] as const).map((l) => (
                  <button key={l} type="button" onClick={() => { setOnglet(l); setApercu(null) }} aria-pressed={onglet === l}
                    style={{ ...bouton, padding: '4px 12px', ...(onglet === l ? { background: ACCENT, color: '#fff' } : {}) }}>{l === 'fr' ? 'Français' : 'Nederlands'} {l === 'fr' ? nFr : nNl}</button>
                ))}
                {modifie && <span style={{ fontSize: '11.5px', color: AMBRE, marginLeft: 6 }} title="Enregistré à l’envoi, ou avec « Enregistrer »">● modifié</span>}
                {modifie && <button type="button" onClick={() => void enregistrer()} style={{ ...bouton, padding: '4px 9px', fontSize: '12px', marginLeft: 'auto' }}>Enregistrer le modèle</button>}
              </div>
              <label style={lbl}>Objet</label>
              <input value={m.mail[onglet].objet} onChange={(e) => majMail('objet', e.target.value)} style={champ} />
              <label style={lbl} title="{salutation} = « Bonjour Marie, » ou « Madame, Monsieur, » (NL : « Beste Marie, » / « Geachte heer, mevrouw, ») · {agence} · {ville} · {prenom} · {nom} · {moi} = vous">Texte</label>
              <textarea value={m.mail[onglet].texte} onChange={(e) => majMail('texte', e.target.value)} rows={14} style={{ ...champ, resize: 'vertical', lineHeight: 1.5 }} />

              <div style={{ marginTop: 12, border: `1px solid ${LIGNE}`, borderRadius: 10, padding: '10px 12px' }}>
                <label style={{ display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: '13px', fontWeight: 400, opacity: smsPret === false ? .5 : 1 }}
                  title="Un SMS part juste après l’e-mail, seulement vers un numéro mobile">
                  <input type="checkbox" checked={sms} disabled={!smsPret} onChange={(e) => setAvecSms(e.target.checked)} /> + SMS « je vous ai envoyé un e-mail »
                </label>
                {smsPret === false && <div style={{ fontSize: '12px', color: AMBRE, marginTop: 4 }}>⚠ SMS non connecté : Paramètres → Connexions → SMS.</div>}
                {sms && (() => {
                  const k = coutSms(m.sms[onglet].texte)
                  return (
                    <div style={{ marginTop: 6 }}>
                      <textarea value={m.sms[onglet].texte} onChange={(e) => majSms(e.target.value)} rows={3} style={{ ...champ, resize: 'vertical' }} />
                      <div style={{ fontSize: '11.5px', color: k.parts > 1 ? AMBRE : MUT, marginTop: 3 }}>
                        {m.sms[onglet].texte.length} caractères · {k.parts} SMS{k.unicode ? ' (un caractère spécial fait passer à 70 par SMS)' : ''} · {choisis.filter((c) => !exclu(c) && tel(c).etat === 'mobile').length} mobile(s) parmi les cochés
                      </div>
                    </div>
                  )
                })()}
              </div>

              <div style={{ marginTop: 12, border: `1px solid ${LIGNE}`, borderRadius: 10, padding: '10px 12px' }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                  <label style={{ display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: '13px', fontWeight: 400 }}>
                    <input type="checkbox" checked={brochure} onChange={(e) => setBrochure(e.target.checked)} /> Joindre la brochure PDF
                  </label>
                  <span style={{ display: 'inline-flex', gap: 4, marginLeft: 6 }}>
                    {([['fichier', 'Emplacements (PDF)'], ['crm', 'Générée par le CRM']] as const).map(([k, l]) => {
                      const on = (m.source ?? 'fichier') === k
                      const manque = k === 'fichier' && !!m.fichiers && (!m.fichiers.fr || !m.fichiers.nl)
                      return <button key={k} type="button" disabled={manque} title={k === 'fichier' ? 'La brochure « Emplacements » de la marque, FR ou NL selon la langue du contact' : 'La brochure de deux pages composée par le CRM (textes ci-dessous, photos, villes recherchées)'}
                        onClick={() => { setModifie(true); setModele((x) => x && { ...x, source: k }) }}
                        style={{ ...bouton, padding: '4px 9px', fontSize: '12px', borderRadius: 8, ...(on ? { background: '#8D1D2C', color: '#fff', borderColor: '#8D1D2C' } : {}), opacity: manque ? .5 : 1 }}>{l}</button>
                    })}
                  </span>
                  <span style={{ marginLeft: 'auto', display: 'inline-flex', gap: 6 }}>
                    {(['fr', 'nl'] as const).map((lg) => {
                      const u = urlBrochureAgences(lg, false, m.source ?? 'fichier')
                      return <a key={lg} href={u} target="_blank" rel="noreferrer" onClick={(e) => { if (modifie) { e.preventDefault(); void enregistrer().then((ok) => ok && window.open(u, '_blank')) } }} style={{ ...bouton, textDecoration: 'none', padding: '4px 9px', fontSize: '12px' }}>👁 PDF {lg.toUpperCase()}</a>
                    })}
                    {(m.source ?? 'fichier') === 'crm' && <button type="button" onClick={() => setEditBrochure((v) => !v)} style={{ ...bouton, padding: '4px 9px', fontSize: '12px' }}>{editBrochure ? '▾' : '✎'} Texte de la brochure</button>}
                  </span>
                </div>
                <div style={{ marginTop: 10, paddingTop: 10, borderTop: `1px solid ${LIGNE}` }}><BlocSuiviEnvoi valeur={suivi} onChange={setSuivi} brochure={brochure} /></div>
                {(m.source ?? 'fichier') === 'crm' && <div style={{ fontSize: '12px', color: SEC, marginTop: 6 }} title="Les emplacements Disponible ou Prospection, ni archivés ni attribués, avec leur zone de chalandise">
                  {m.emplacements?.length ?? 0} emplacement{(m.emplacements?.length ?? 0) > 1 ? 's' : ''} recherché{(m.emplacements?.length ?? 0) > 1 ? 's' : ''} : {(m.emplacements ?? []).map((o) => o.ville).join(', ') || '—'}
                </div>}
                {editBrochure && (m.source ?? 'fichier') === 'crm' && (
                  <div>
                    <label style={lbl}>Titre ({onglet.toUpperCase()})</label>
                    <input value={m.brochure[onglet].titre} onChange={(e) => majBro('titre', e.target.value)} style={champ} />
                    <label style={lbl}>Présentation</label>
                    <textarea value={m.brochure[onglet].intro} onChange={(e) => majBro('intro', e.target.value)} rows={3} style={{ ...champ, resize: 'vertical' }} />
                    <label style={lbl}>Ce que nous cherchons (un critère par ligne)</label>
                    <textarea value={m.brochure[onglet].criteres} onChange={(e) => majBro('criteres', e.target.value)} rows={6} style={{ ...champ, resize: 'vertical' }} />
                    <label style={lbl}>Nos candidats (bandeau de la page 1)</label>
                    <textarea value={m.brochure[onglet].candidats} onChange={(e) => majBro('candidats', e.target.value)} rows={2} style={{ ...champ, resize: 'vertical' }} />
                    <label style={lbl}>Conclusion</label>
                    <textarea value={m.brochure[onglet].conclusion} onChange={(e) => majBro('conclusion', e.target.value)} rows={3} style={{ ...champ, resize: 'vertical' }} />
                    <label style={lbl} title="Vide = le nom et l’adresse d’envoi du CRM">Contact</label>
                    <textarea value={m.brochure[onglet].contact} onChange={(e) => majBro('contact', e.target.value)} rows={2} placeholder="Nom · téléphone · e-mail" style={{ ...champ, resize: 'vertical' }} />
                    <label style={lbl} title="Les mêmes pour le FR et le NL ; un lien vide n’est pas affiché">Liens (page 2)</label>
                    <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: 6 }}>
                      {([['site', 'Site', 'https://atelierby.be'], ['franchise', 'Page franchise', 'https://franchise.atelierby.be'], ['facebook', 'Facebook', 'https://www.facebook.com/…'], ['instagram', 'Instagram', 'https://www.instagram.com/…']] as const).map(([k, l, ph]) => (
                        <div key={k}>
                          <div style={{ fontSize: '11px', color: MUT, marginBottom: 2 }}>{l}</div>
                          <input value={m.liens?.[k] ?? ''} onChange={(e) => majLien(k, e.target.value)} placeholder={ph} style={champ} />
                        </div>
                      ))}
                    </div>
                    <label style={lbl} title="Quatre au plus, dans l’ordre choisi. Aucune cochée : les photos extérieur puis intérieur, d’office. Photos des emplacements « Ouvert » et du projet « Réseau » (📁 Fichiers).">Photos de nos boulangeries (page 2) · {m.photos?.length ? `${m.photos.length}/4 choisies` : 'choisies d’office'}</label>
                    {(m.photosDispo ?? []).length === 0 && <div style={{ fontSize: '12px', color: AMBRE, marginBottom: 6 }}>Aucune photo de boulangerie dans les Fichiers : la page 2 montre nos produits.</div>}
                    <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6 }}>
                      {(m.photosDispo ?? []).map((p) => {
                        const i = (m.photos ?? []).indexOf(p.ref)
                        return (
                          <button key={p.ref} type="button" onClick={() => basculerPhoto(p.ref)} title={`${p.nom}${p.ville ? ' · ' + p.ville : ''}${p.vue ? ' · ' + p.vue : ''}`}
                            style={{ position: 'relative', width: 96, height: 64, padding: 0, border: i >= 0 ? '2px solid #8D1D2C' : `1px solid ${LIGNE}`, borderRadius: 8, overflow: 'hidden', cursor: 'pointer', background: '#EDE7DE', flex: '0 0 auto' }}>
                            <img src={urlFichierProjet(p.opp, p.ref)} alt="" style={{ width: '100%', height: '100%', objectFit: 'cover', display: 'block' }} />
                            {i >= 0 && <span style={{ position: 'absolute', top: 3, left: 3, background: '#8D1D2C', color: '#fff', borderRadius: 6, fontSize: '10.5px', fontWeight: 400, padding: '0 5px' }}>{i + 1}</span>}
                            <span style={{ position: 'absolute', left: 0, right: 0, bottom: 0, background: 'rgba(255,255,255,.85)', fontSize: '10px', color: '#1C1A17', padding: '1px 4px', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', textAlign: 'left' }}>{p.ville || 'Réseau'}{p.vue ? ' · ' + p.vue : ''}</span>
                          </button>
                        )
                      })}
                      <label style={{ ...bouton, width: 96, height: 64, boxSizing: 'border-box', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '12px', cursor: 'pointer', flex: '0 0 auto' }} title="JPEG, PNG ou WEBP : rangée dans 📁 Fichiers → Réseau → Photos">
                        {depot ? '…' : '＋ Photo'}
                        <input type="file" accept="image/jpeg,image/png,image/webp" style={{ display: 'none' }} onChange={(e) => { void ajouterPhoto(e.target.files?.[0]); e.target.value = '' }} />
                      </label>
                    </div>
                  </div>
                )}
              </div>

              {apercu && (
                <div style={{ marginTop: 12, border: `1px solid ${LIGNE}`, borderRadius: 10, padding: '10px 12px', background: '#FBF9F5' }}>
                  <div style={{ fontSize: '11px', color: MUT, marginBottom: 4 }}>Aperçu pour {apercu.agence} · {apercu.email || 'sans e-mail'} · {apercu.lang.toUpperCase()}</div>
                  <div style={{ fontWeight: 400, fontSize: '13px', marginBottom: 6 }}>{apercu.objet}</div>
                  <div style={{ whiteSpace: 'pre-wrap', fontSize: '12.5px', lineHeight: 1.5 }}>{apercu.texte}</div>
                  {brochure && !suivi.lien && <div style={{ marginTop: 8, fontSize: '12px', color: SEC }}>📎 {nomBrochureAgences(apercu.lang === 'nl' ? 'nl' : 'fr', modele?.source ?? 'fichier')}</div>}
                  {suivi.accuse && <div style={{ marginTop: 8 }}><span style={{ fontSize: '11px', color: SEC, background: '#EDE7DE', borderRadius: 6, padding: '3px 8px' }}>Accusé de lecture demandé</span></div>}
                  {sms && (
                    <div style={{ marginTop: 10, borderTop: `1px solid ${LIGNE}`, paddingTop: 8 }}>
                      <div style={{ fontSize: '11px', color: MUT, marginBottom: 4 }}>SMS · {apercu.smsEtat === 'pret' ? apercu.smsNum : apercu.smsEtat === 'fixe' ? `${apercu.smsNum} est un fixe : pas de SMS` : 'aucun numéro : pas de SMS'}</div>
                      {apercu.smsEtat === 'pret' && <div style={{ display: 'inline-block', background: '#E6E0D8', borderRadius: 12, padding: '7px 11px', fontSize: '12.5px', maxWidth: 360 }}>{apercu.smsTexte}</div>}
                    </div>
                  )}
                </div>
              )}
            </>
          )}
        </div>
      </div>

      <div style={{ padding: '12px 18px', borderTop: `1px solid ${LIGNE}`, display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
        {erreur && <span style={{ color: '#9B2C2C', fontSize: '12.5px' }}>⚠ {erreur}</span>}
        {encours && <span style={{ fontSize: '12.5px', color: SEC }}>Envoi {encours.fait}/{encours.total}…</span>}
        {resultats && !encours && (() => {
          const ok = resultats.filter((r) => r.statut === 'envoye').length
          const ko = resultats.filter((r) => r.statut === 'echec')
          const autres = resultats.filter((r) => r.statut === 'sans_email' || r.statut === 'exclu')
          const smsOk = resultats.filter((r) => r.sms === 'envoye').length
          const smsKo = resultats.filter((r) => r.sms === 'echec').length
          return <span style={{ fontSize: '12.5px', color: ko.length ? AMBRE : VERT }} title={ko.map((r) => `${r.agence} : ${r.erreur}`).join('\n')}>
            ✓ {ok} envoyé{ok > 1 ? 's' : ''}{ko.length ? ` · ⚠ ${ko.length} échec${ko.length > 1 ? 's' : ''} (${ko.slice(0, 3).map((r) => r.agence).join(', ')})` : ''}{autres.length ? ` · ${autres.length} écarté${autres.length > 1 ? 's' : ''}` : ''}{sms ? ` · ${smsOk} SMS${smsKo ? `, ⚠ ${smsKo} SMS en échec` : ''}` : ''}
          </span>
        })()}
        <span style={{ marginLeft: 'auto', display: 'inline-flex', gap: 8 }}>
          <button type="button" onClick={() => void voirApercu()} disabled={!choisis.length || !!encours} style={{ ...bouton, opacity: !choisis.length ? .45 : 1 }}>👁 Aperçu</button>
          {encours
            ? <button type="button" onClick={() => { stop.current = true }} style={bouton}>■ Arrêter</button>
            : <button type="button" onClick={() => void envoyer()} disabled={!choisis.length} style={{ ...boutonPlein, opacity: !choisis.length ? .45 : 1 }}>
                Envoyer à {choisis.length} agence{choisis.length > 1 ? 's' : ''}{choisis.length ? ` (${nFr} FR · ${nNl} NL)` : ''}
              </button>}
        </span>
      </div>
    </Fenetre>
  )
}
