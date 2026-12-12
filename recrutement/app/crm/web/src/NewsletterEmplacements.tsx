/**
 * Emplacements → « ✉ Newsletter aux candidats de ces lieux » (client, 11 nov. 2026, maquette validée) : une newsletter
 * d'un TYPE de l'écran Newsletters, envoyée aux candidats reliés à la ville, à l'arrondissement ou à la province d'un ou
 * plusieurs emplacements. Candidat relié = sa commune (lieuCandidat, la règle de Localisations › Par province) dans la
 * zone, ou un candidat qui vise l'un de ces emplacements. Une édition PONCTUELLE du type est créée à l'envoi (ou au test,
 * ou pour « Ouvrir dans l'éditeur ») : l'envoi passe par la route des newsletters (sa langue, « Ne pas envoyer »,
 * désabonnés écartés, trace au fil). Portail z-index 250, Échap la ferme.
 */
import { useEffect, useMemo, useState } from 'react'
import { createPortal } from 'react-dom'
import { listNlTypes, apercuNl, creerNlEdition, envoyerNl, testNl, type NlType, type NlEdition, type NlEnvoi, type Opportunity } from './api'
import type { Candidate, Phase } from './data'
import { BadgeEtape } from './VueCandidats'
import { apercuEtroit } from './docmerge'
import { lieuCandidat, type GeoBe } from './geoBe'

const ACCENT = '#8D1D2C'
const MUT = '#7A736A'
const SEC = '#5C5852'
const FILET = '#E6E0D8'
export const btn: React.CSSProperties = { border: `1px solid ${FILET}`, background: '#fff', borderRadius: 8, padding: '8px 14px', fontFamily: 'inherit', fontSize: 13, color: '#1C1A17', cursor: 'pointer', whiteSpace: 'nowrap', fontWeight: 400 }
export const btnP: React.CSSProperties = { ...btn, background: ACCENT, borderColor: ACCENT, color: '#fff' }
export const lab: React.CSSProperties = { fontSize: 10.5, letterSpacing: '.08em', textTransform: 'uppercase', color: MUT, margin: '0 0 7px' }

export type Portee = 'ville' | 'arr' | 'prov'
const PORTEES: [Portee, string][] = [['ville', 'La ville'], ['arr', 'L’arrondissement'], ['prov', 'La province']]

/** La zone d'un emplacement à une portée : la commune, l'arrondissement ou la province (null = lieu illisible). */
export function zoneDe(geo: GeoBe, o: Opportunity, p: Portee): string | null {
  const i = geo.infoDe(o.postalCode, o.city)
  if (!i) return null
  return p === 'ville' ? i.commune : p === 'arr' ? geo.arrDe(i.commune) : i.province || null
}

/** Les candidats reliés à des emplacements (index dans la liste), arrêtés compris ou non. */
export function candidatsRelies(geo: GeoBe, opps: Opportunity[], p: Portee, cands: Candidate[], oppDe: (c: Candidate) => Opportunity | null, arretes: boolean): number[] {
  const zones = new Set(opps.map((o) => zoneDe(geo, o, p)).filter((z): z is string => !!z))
  const ids = new Set(opps.map((o) => o.id))
  const out: number[] = []
  cands.forEach((c, idx) => {
    if (c.nlChoix === 'retire') return
    if (!arretes && (c.closed || c.autoArchived)) return
    const o = oppDe(c)
    if (o && ids.has(o.id)) { out.push(idx); return }
    const i = lieuCandidat(geo, c, o)
    if (!i) return
    const z = p === 'ville' ? i.commune : p === 'arr' ? geo.arrDe(i.commune) : i.province
    if (z && zones.has(z)) out.push(idx)
  })
  return out
}

export const adr = (c: Candidate) => (c.email ?? '').trim().toLowerCase()
export const envoyable = (c: Candidate) => !!adr(c) && !c.nlStop && c.nlChoix !== 'non'

export type NlLieux = ReturnType<typeof useNlLieux>

/** L'état d'une newsletter aux candidats d'emplacements : type, portée, destinataires, aperçu, édition, envoi. */
export function useNlLieux({ opps, geo, candidates, oppDe, onFlash }: {
  opps: Opportunity[]; geo: GeoBe; candidates: Candidate[]; oppDe: (c: Candidate) => Opportunity | null; onFlash: (ok: boolean, t: string) => void
}) {
  const [types, setTypes] = useState<NlType[] | null>(null)
  const [typeId, setTypeIdBrut] = useState(0)
  const [portee, setPortee] = useState<Portee>('arr')
  const [arretes, setArretes] = useState(false)
  const [coches, setCoches] = useState<Set<string>>(new Set())
  const [lang, setLang] = useState<'fr' | 'nl'>('fr')
  const [html, setHtml] = useState<string | null>(null)
  const [edition, setEdition] = useState<NlEdition | null>(null)
  const [etat, setEtat] = useState<{ fait: number; total: number } | null>(null)
  const [occupe, setOccupe] = useState('')
  const [cherche, setCherche] = useState('')

  useEffect(() => {
    void listNlTypes().then((d) => {
      const t = (d?.types ?? []).filter((x) => x.actif)
      setTypes(t)
      setTypeIdBrut((t.find((x) => /emplacement|localisation/i.test(x.nom)) ?? t[0])?.id ?? 0)
    })
  }, [])
  const setTypeId = (id: number) => { setTypeIdBrut(id); setEdition(null) }
  const type = types?.find((t) => t.id === typeId) ?? null
  const villes = [...new Set(opps.map((o) => zoneDe(geo, o, 'ville') ?? o.city).filter(Boolean))]
  const contexte = { lieu: villes.join(', '), ville: villes.length <= 1 ? villes[0] ?? '' : villes.slice(0, -1).join(', ') + ' et ' + villes[villes.length - 1], oppId: opps[0]?.id }
  const nPortee = useMemo(() => Object.fromEntries(PORTEES.map(([p]) => [p, candidatsRelies(geo, opps, p, candidates, oppDe, arretes).length])) as Record<Portee, number>, [geo, opps, candidates, oppDe, arretes])
  const liste = useMemo(() => candidatsRelies(geo, opps, portee, candidates, oppDe, arretes).map((i) => candidates[i]), [geo, opps, portee, candidates, oppDe, arretes])
  useEffect(() => { setCoches(new Set(liste.filter(envoyable).map(adr))) }, [liste])
  const vises = liste.filter((c) => envoyable(c) && coches.has(adr(c)))

  // Aperçu : le type tel qu'il partira (ses blocs, le lieu des emplacements)
  useEffect(() => {
    if (!type) return
    setHtml(null)
    let vivant = true
    void apercuNl({ blocs: type.blocs, objet: type.objet, contexte, lang }).then((r) => { if (vivant) setHtml(r?.html ?? '') })
    return () => { vivant = false }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [typeId, lang, contexte.lieu])

  /** L'édition ponctuelle du type : créée une fois (test, éditeur ou envoi). */
  const editionPrete = async (): Promise<NlEdition | null> => {
    if (edition && edition.typeId === typeId) return edition
    if (!type) return null
    const r = await creerNlEdition({ typeId, cle: 'libre', titre: `${type.nom} — ${contexte.lieu}`.slice(0, 190), contexte })
    if (!r.d?.edition) { onFlash(false, r.message || 'L’édition n’a pas pu être créée.'); return null }
    setEdition(r.d.edition)
    return r.d.edition
  }
  const test = async () => {
    setOccupe('test')
    const ed = await editionPrete()
    if (ed) {
      const r = await testNl(ed.id, { lang, blocs: ed.blocs, objet: ed.objet })
      onFlash(!!r.d, r.d ? `Test envoyé à ${r.d.to}.` : r.message || 'Le test n’est pas parti.')
    }
    setOccupe('')
  }
  /** Envoie aux cochés, par lots de 40 ; null = rien n'est parti (édition impossible). */
  const envoyer = async (): Promise<NlEnvoi | null> => {
    const adrs = vises.map(adr)
    if (!adrs.length || etat || !type) return null
    const ed = await editionPrete()
    if (!ed) return null
    const tot: NlEnvoi = { ok: true, sent: 0, failed: 0, errors: [], untranslated: [], unsubscribed: [], exclus: [], deja: 0 }
    setEtat({ fait: 0, total: adrs.length })
    for (let i = 0; i < adrs.length; i += 40) {
      const r = await envoyerNl(ed.id, adrs.slice(i, i + 40), i + 40 >= adrs.length)
      if (!r.ok) { tot.ok = false; tot.message = r.message; break }
      tot.sent += r.sent; tot.failed += r.failed; tot.deja += r.deja
      tot.errors.push(...r.errors); tot.untranslated.push(...r.untranslated); tot.unsubscribed.push(...r.unsubscribed); tot.exclus?.push(...(r.exclus ?? []))
      setEtat({ fait: Math.min(adrs.length, i + 40), total: adrs.length })
    }
    setEtat(null)
    return tot
  }
  return { opps, geo, candidates, oppDe, types, typeId, setTypeId, type, portee, setPortee, arretes, setArretes, coches, setCoches, lang, setLang, html,
    edition, editionPrete, etat, occupe, setOccupe, cherche, setCherche, contexte, nPortee, liste, vises, test, envoyer }
}

export const etatNl = (c: Candidate): [string, React.CSSProperties] => !adr(c) ? ['Sans e-mail', { background: '#EDE7DE', color: MUT }]
  : c.nlStop ? ['Désabonné(e)', { background: '#F6E2E0', color: '#B3261E' }]
  : c.nlChoix === 'non' ? ['Ne reçoit pas', { background: '#EDE7DE', color: MUT }]
  : c.closed || c.autoArchived ? ['Arrêté · reçoit', { background: '#F6E7CE', color: '#7A5207' }]
  : ['Reçoit', { background: '#E7F1E8', color: '#3F7A52' }]

/** Le côté gauche : type, portée, ce que couvre chaque emplacement, destinataires (+ une colonne en plus, ex. SMS). */
export function NlReglages({ n, nEtapes, phases, colPlus }: {
  n: NlLieux; nEtapes: number; phases: Phase[]
  colPlus?: { titre: string; largeur: number; cell: (c: Candidate) => React.ReactNode }
}) {
  const { opps, geo, candidates, oppDe, types, typeId, portee, arretes, etat, liste, vises, coches, cherche } = n
  const q = cherche.trim().toLowerCase()
  const montres = q ? liste.filter((c) => [c.name, c.email].some((v) => (v ?? '').toLowerCase().includes(q))) : liste
  const vus = new Set<string>()
  return (
    <>
      <div style={{ marginBottom: 16 }}>
        <p style={lab}>Type de newsletter</p>
        {types === null ? <span style={{ fontSize: 13, color: MUT }}>Lecture des types…</span>
          : types.length === 0 ? <span style={{ fontSize: 13, color: '#B3261E' }}>Aucun type de newsletter : Newsletters → Types.</span>
          : <select value={typeId} onChange={(e) => n.setTypeId(Number(e.target.value))} disabled={!!etat} aria-label="Type de newsletter"
              style={{ ...btn, width: 'min(420px, 100%)', padding: '8px 10px' }}>
              {types.map((t) => <option key={t.id} value={t.id}>{t.nom}</option>)}
            </select>}
      </div>
      <div style={{ marginBottom: 12 }}>
        <p style={lab}>Candidats reliés</p>
        <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
          <span style={{ display: 'inline-flex', border: `1px solid ${FILET}`, borderRadius: 8, overflow: 'hidden' }}>
            {PORTEES.map(([k, l], i) => (
              <button key={k} type="button" aria-pressed={portee === k} disabled={!!etat} onClick={() => n.setPortee(k)}
                style={{ border: 'none', borderLeft: i ? `1px solid ${FILET}` : 'none', background: portee === k ? ACCENT : '#fff', color: portee === k ? '#fff' : SEC, padding: '7px 14px', fontFamily: 'inherit', fontSize: 12.5, cursor: 'pointer' }}>
                {l} <span style={{ opacity: .75, fontSize: 11, marginLeft: 4 }}>{n.nPortee[k]}</span>
              </button>
            ))}
          </span>
          <label style={{ display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: 12.5, color: SEC, cursor: 'pointer' }}>
            <input type="checkbox" checked={arretes} onChange={(e) => n.setArretes(e.target.checked)} style={{ accentColor: ACCENT }} /> Dossiers arrêtés aussi
          </label>
        </div>
      </div>
      <div style={{ border: `1px solid ${FILET}`, borderRadius: 8, marginBottom: 16 }}>
        {opps.map((o, i) => {
          const z = zoneDe(geo, o, portee)
          const inf = geo.infoDe(o.postalCode, o.city)
          const deja = z != null && vus.has(z)
          if (z) vus.add(z)
          const nb = candidatsRelies(geo, [o], portee, candidates, oppDe, arretes).length
          return (
            <div key={o.id} className="crm-nle-zone" style={{ display: 'flex', gap: 12, alignItems: 'center', padding: '8px 12px', borderTop: i ? '1px solid rgba(34,34,34,.06)' : 'none', fontSize: 12.5 }}>
              <span style={{ flex: '0 0 240px', minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{o.city}{o.spot ? ` — ${o.spot}` : ''}</span>
              <span style={{ flex: 1, color: z ? SEC : '#B3261E' }}>
                {z ? [inf?.commune, inf ? `Arrondissement ${/^[AEIOUYÉÈ]/i.test(geo.arrDe(inf.commune)) ? 'd’' : 'de '}${geo.arrDe(inf.commune)}` : '', inf?.province].filter(Boolean).join(' · ') : 'Lieu illisible : ajoutez le code postal sur la fiche'}
              </span>
              <span style={{ flex: '0 0 96px', textAlign: 'right' }}>{deja ? 'même zone' : `${nb} candidat${nb > 1 ? 's' : ''}`}</span>
            </div>
          )
        })}
      </div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 7, flexWrap: 'wrap' }}>
        <p style={{ ...lab, margin: 0 }}>Destinataires · {vises.length} coché{vises.length > 1 ? 's' : ''} sur {liste.length}</p>
        <span style={{ flex: 1 }} />
        {liste.length > 8 && <input value={cherche} onChange={(e) => n.setCherche(e.target.value)} placeholder="Rechercher…" aria-label="Chercher un candidat" style={{ ...btn, cursor: 'text', padding: '5px 9px', width: 160, fontSize: 12 }} />}
        <button type="button" onClick={() => n.setCoches(new Set(liste.filter(envoyable).map(adr)))} style={{ border: 'none', background: 'none', padding: 0, fontFamily: 'inherit', fontSize: 12, color: SEC, cursor: 'pointer' }}>Tout cocher</button>
        <button type="button" onClick={() => n.setCoches(new Set())} style={{ border: 'none', background: 'none', padding: 0, fontFamily: 'inherit', fontSize: 12, color: SEC, cursor: 'pointer' }}>Tout décocher</button>
      </div>
      <div style={{ border: `1px solid ${FILET}`, borderRadius: 8, maxHeight: 340, overflowY: 'auto' }}>
        <div className="crm-nle-th" style={{ display: 'flex', gap: 10, padding: '7px 12px', background: '#FBF9F5', fontSize: 10.5, letterSpacing: '.07em', textTransform: 'uppercase', color: MUT, position: 'sticky', top: 0 }}>
          <span style={{ width: 16 }} /><span style={{ flex: 1 }}>Candidat</span><span style={{ width: 150 }}>Localité</span><span style={{ width: 48 }}>Étape</span><span style={{ width: 52 }}>Langue</span><span style={{ width: 116 }}>E-mail</span>
          {colPlus && <span style={{ width: colPlus.largeur }}>{colPlus.titre}</span>}
        </div>
        {liste.length === 0 && <div style={{ padding: '14px 12px', fontSize: 13, color: MUT }}>Aucun candidat relié à cette zone.</div>}
        {montres.map((c) => {
          const [t, st] = etatNl(c)
          const ok = envoyable(c)
          const loc = lieuCandidat(geo, c, oppDe(c))
          return (
            <label key={c.name + (c.email ?? '')} className="crm-nle-dr" style={{ display: 'flex', gap: 10, alignItems: 'center', padding: '7px 12px', borderTop: '1px solid rgba(34,34,34,.06)', fontSize: 12.5, cursor: ok ? 'pointer' : 'default' }}>
              <input type="checkbox" disabled={!ok} checked={ok && coches.has(adr(c))} style={{ width: 16, height: 16, accentColor: ACCENT, flex: '0 0 auto' }}
                onChange={(e) => n.setCoches((s) => { const x = new Set(s); if (e.target.checked) x.add(adr(c)); else x.delete(adr(c)); return x })} />
              <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{c.name}</span>
              <span className="crm-nle-loc" style={{ width: 150, flex: '0 0 auto', color: SEC, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{loc?.commune ?? '—'}</span>
              <span style={{ width: 48, flex: '0 0 auto' }}><BadgeEtape i={c.stageIdx} N={nEtapes} phases={phases} gris={!!(c.closed || c.autoArchived)} /></span>
              <span style={{ width: 52, flex: '0 0 auto', color: SEC }}>{(c.lang || 'fr').toUpperCase()}</span>
              <span style={{ width: 116, flex: '0 0 auto', textAlign: 'center', borderRadius: 6, padding: '2px 0', fontSize: 11, ...st }}>{t}</span>
              {colPlus && <span style={{ width: colPlus.largeur, flex: '0 0 auto' }}>{colPlus.cell(c)}</span>}
            </label>
          )
        })}
      </div>
    </>
  )
}

/** Le côté droit : l'aperçu de l'e-mail FR | NL (+ ce que l'appelant ajoute dessous). */
export function NlApercu({ n, children }: { n: NlLieux; children?: React.ReactNode }) {
  const nNl = n.vises.filter((c) => c.lang === 'nl').length
  return (
    <>
      <div style={{ display: 'flex', alignItems: 'center', gap: 6, marginBottom: 8 }}>
        <p style={{ ...lab, margin: 0, flex: 1 }}>Aperçu · e-mail {n.lang.toUpperCase()}</p>
        {(['fr', 'nl'] as const).map((l) => (
          <button key={l} type="button" aria-pressed={n.lang === l} onClick={() => n.setLang(l)}
            style={{ border: `1px solid ${n.lang === l ? ACCENT : FILET}`, background: n.lang === l ? ACCENT : '#fff', color: n.lang === l ? '#fff' : SEC, borderRadius: 6, padding: '2px 9px', fontSize: 11.5, fontFamily: 'inherit', cursor: 'pointer' }}>{l.toUpperCase()}</button>
        ))}
      </div>
      {n.html === null ? <div style={{ fontSize: 12.5, color: MUT }}>Composition de l’aperçu…</div>
        : <iframe title="Aperçu de la newsletter" srcDoc={apercuEtroit(n.html)} sandbox="" style={{ width: '100%', height: 520, border: `1px solid ${FILET}`, borderRadius: 10, background: '#fff' }} />}
      {nNl > 0 && <p style={{ fontSize: 11.5, color: MUT, margin: '10px 0 0' }}>{nNl} en néerlandais : chacun reçoit sa langue (sans traduction : rien ne part, et c’est dit).</p>}
      {children}
    </>
  )
}

const noms = (xs: string[]) => xs.slice(0, 8).join(', ') + (xs.length > 8 ? `, +${xs.length - 8}` : '')
/** Le bilan d'un envoi de newsletter (lignes). */
export function BilanNl({ b }: { b: NlEnvoi }) {
  return (
    <>
      {b.sent > 0 && <div style={{ color: '#3F7A52' }}>✓ E-mail envoyé à {b.sent} candidat{b.sent > 1 ? 's' : ''}.</div>}
      {!b.ok && <div style={{ color: '#B3261E' }}>⚠ Envoi interrompu : {b.message}</div>}
      {b.failed > 0 && <div style={{ color: '#B3261E' }}>{b.failed} échec{b.failed > 1 ? 's' : ''} : {b.errors.slice(0, 6).map((e) => `${e.email} (${e.error})`).join(' · ')}</div>}
      {b.untranslated.length > 0 && <div style={{ color: '#B3261E' }}>Non envoyée faute de traduction : {noms(b.untranslated)}.</div>}
      {b.unsubscribed.length > 0 && <div style={{ color: MUT }}>Désinscrits, écartés : {noms(b.unsubscribed)}.</div>}
      {(b.exclus?.length ?? 0) > 0 && <div style={{ color: MUT }}>« Ne pas envoyer », écartés : {noms(b.exclus ?? [])}.</div>}
      {b.deja > 0 && <div style={{ color: MUT }}>{b.deja} l’avaient déjà reçue.</div>}
    </>
  )
}

export default function NewsletterEmplacements({ opps, geo, candidates, oppDe, nEtapes, phases, onFerme, onFlash, onEditeur }: {
  opps: Opportunity[]; geo: GeoBe; candidates: Candidate[]; oppDe: (c: Candidate) => Opportunity | null
  nEtapes: number; phases: Phase[]
  onFerme: () => void; onFlash: (ok: boolean, t: string) => void
  /** « Ouvrir dans l'éditeur › » : l'édition créée s'ouvre dans l'écran Newsletters. */
  onEditeur?: (editionId: number) => void
}) {
  const n = useNlLieux({ opps, geo, candidates, oppDe, onFlash })
  const [bilan, setBilan] = useState<NlEnvoi | null>(null)
  const { etat, type, vises, occupe } = n
  useEffect(() => {
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape' && !etat) { e.stopPropagation(); onFerme() } }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  }, [etat, onFerme])
  const editeur = async () => {
    n.setOccupe('editeur')
    const ed = await n.editionPrete()
    n.setOccupe('')
    if (ed && onEditeur) onEditeur(ed.id)
  }
  const envoyer = async () => {
    if (!type || !vises.length) return
    if (!window.confirm(`Envoyer « ${type.nom} » à ${vises.length} candidat${vises.length > 1 ? 's' : ''} (${PORTEES.find((x) => x[0] === n.portee)![1].toLowerCase()} de ${n.contexte.lieu}) ?`)) return
    const b = await n.envoyer()
    if (b) setBilan(b)
  }

  return createPortal(
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, background: 'rgba(28,26,23,.32)', zIndex: 250, display: 'flex', alignItems: 'flex-start', justifyContent: 'center', padding: '32px 16px', overflowY: 'auto' }}
      onClick={(e) => { if (e.target === e.currentTarget && !etat) onFerme() }}>
      <div role="dialog" aria-modal="true" aria-label="Newsletter aux candidats des emplacements" className="crm-nle"
        style={{ background: '#fff', borderRadius: 12, border: `1px solid ${FILET}`, width: 'min(1340px, 100%)', display: 'flex', flexDirection: 'column', fontFamily: "'Gotham UI', sans-serif", color: '#1C1A17' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '16px 22px', borderBottom: `1px solid ${FILET}`, flexWrap: 'wrap' }}>
          <span style={{ fontSize: 17 }}>Newsletter aux candidats de {opps.length > 1 ? `${opps.length} emplacements` : 'l’emplacement'}</span>
          {opps.map((o) => <span key={o.id} style={{ border: `1px solid ${FILET}`, borderRadius: 6, padding: '2px 8px', fontSize: 11.5, color: SEC }}>{o.city}</span>)}
          <span style={{ flex: 1 }} />
          {!etat && <button type="button" aria-label="Fermer" onClick={onFerme} style={{ border: 'none', background: 'none', fontSize: 18, color: MUT, cursor: 'pointer' }}>✕</button>}
        </div>

        {bilan ? (
          <div style={{ padding: '22px', fontSize: 13.5, lineHeight: 1.7 }}>
            <BilanNl b={bilan} />
            <div style={{ display: 'flex', justifyContent: 'flex-end', marginTop: 16 }}><button type="button" style={btnP} onClick={onFerme}>Fermer</button></div>
          </div>
        ) : <>
          <div className="crm-nle-corps" style={{ display: 'flex', minHeight: 0 }}>
            <div className="crm-nle-g" style={{ flex: 1, minWidth: 0, padding: '16px 22px' }}><NlReglages n={n} nEtapes={nEtapes} phases={phases} /></div>
            <div className="crm-nle-d" style={{ flex: '0 0 440px', padding: '16px 22px', background: '#FBF9F5', borderLeft: `1px solid ${FILET}`, borderBottomRightRadius: 12 }}><NlApercu n={n} /></div>
          </div>
          <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '14px 22px', borderTop: `1px solid ${FILET}`, flexWrap: 'wrap' }}>
            <button type="button" style={btn} disabled={!type || !!occupe || !!etat} onClick={() => void n.test()}>{occupe === 'test' ? 'Envoi du test…' : 'M’envoyer un test'}</button>
            {onEditeur && <button type="button" style={btn} disabled={!type || !!occupe || !!etat} onClick={() => void editeur()} title="Retoucher l’édition avant l’envoi">Ouvrir dans l’éditeur ›</button>}
            <span style={{ flex: 1 }} />
            {etat && <span style={{ fontSize: 12.5, color: SEC }}>Envoi… {etat.fait} / {etat.total}</span>}
            <button type="button" style={btn} disabled={!!etat} onClick={onFerme}>Annuler</button>
            <button type="button" style={{ ...btnP, opacity: !type || !vises.length || etat ? .5 : 1 }} disabled={!type || !vises.length || !!etat} onClick={() => void envoyer()}>
              ✉ Envoyer à {vises.length} candidat{vises.length > 1 ? 's' : ''}
            </button>
          </div>
        </>}
      </div>
    </div>,
    document.body,
  )
}
