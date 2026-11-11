/**
 * Emplacements → « ✦ Assistant nouveaux emplacements » (client, 11 nov. 2026 : « un assistant : générer les nouveaux
 * emplacements, valider les nouveaux emplacements, envoyer une newsletter aux candidats, avec ou sans SMS » ; maquette
 * validée, « oui code le »). Quatre étapes :
 *  1. Générer — des annonces dans les critères, des zones candidates du Scouting, des biens retenus des agences, ou à la
 *     main par code postal ; un code postal qui a déjà un emplacement n'est pas recréé ; rien n'est créé avant le clic.
 *  2. Valider — code postal, zone de chalandise, CA potentiel (estimé par le Scouting, corrigeable), score, pré-étude PDF,
 *     puis la validation du réseau (fiche → bloc Réseau : `validerReseau`, la même).
 *  3. Newsletter — la fenêtre « Newsletter aux candidats » des Emplacements (useNlLieux, NlReglages, NlApercu), plus
 *     « Prévenir aussi par SMS » (textes FIXES FR / NL / EN, modifiables ; mobiles seulement ; après l'e-mail).
 *  4. Envoyer — le récapitulatif, puis les e-mails (route des newsletters) et les SMS (`POST /sms`, fil de la fiche).
 * Portail z-index 230 ; Échap demande confirmation dès que quelque chose est créé ou saisi.
 */
import { useEffect, useMemo, useState } from 'react'
import { createPortal } from 'react-dom'
import {
  listerAnnonces, listerExpansions, listBiens, majBien, saveOpportunity, lireOpportunites, listZones, validerReseau, lireEstimationsLocalites,
  uploadOpportunityMarketFile, sendSms, type Opportunity, type OppKind, type LocEstimation, type NlEnvoi,
} from './api'
import type { Candidate, Phase } from './data'
import { criteresDe } from './VueAnnonces'
import { useGeoBe, type GeoBe } from './geoBe'
import { useNlLieux, NlReglages, NlApercu, BilanNl, adr, envoyable, btn, btnP, lab } from './NewsletterEmplacements'
import { e164, smsMobile } from './PremierMailGroupe'
import { coutSms } from './EcrireGroupe'
import { etudierZone, pdfZone } from './moteurScouting'

const ACCENT = '#8D1D2C'
const MUT = '#7A736A'
const SEC = '#5C5852'
const FAINT = '#B8B2A8'
const FILET = '#E6E0D8'
const VERT = '#3F7A52'
const OR = '#B0792A'
const TONS = { ok: { background: '#E7F1E8', color: VERT }, am: { background: '#F6E7CE', color: '#7A5207' }, ko: { background: '#F6E2E0', color: '#B3261E' }, neu: { background: '#EDE7DE', color: MUT } }
const badge = (t: keyof typeof TONS, w: number): React.CSSProperties => ({ ...TONS[t], width: w, flex: '0 0 auto', display: 'inline-block', textAlign: 'center', borderRadius: 6, padding: '3px 6px', fontSize: 11, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', boxSizing: 'border-box' })
const nb = (n: number) => n.toLocaleString('fr-BE')
const kEuro = (n: number | null) => (n == null ? '—' : `${nb(Math.round(n / 1000))} k€`)
const scoreTon = (s: number | null): keyof typeof TONS => (s == null ? 'neu' : s >= 65 ? 'ok' : s >= 50 ? 'am' : 'ko')

const ETAPES: [string, string][] = [['Générer', 'les emplacements à créer'], ['Valider', 'code postal, CA, pré-étude'], ['Newsletter', 'candidats et SMS'], ['Envoyer', 'récapitulatif']]
type Source = 'annonce' | 'zone' | 'bien' | 'main'
const SOURCES: [Source, string][] = [['annonce', 'Annonces dans les critères'], ['zone', 'Zones candidates du Scouting'], ['bien', 'Biens retenus des agences']]
type Prop = {
  cle: string; source: Source; titre: string; cp: string; ville: string; adresse: string; info: string
  surface: number | null; loyer: number | null; score: number | null; caHt: number | null
  lat: number | null; lng: number | null; bienId?: number; surfOk?: keyof typeof TONS; loyerOk?: keyof typeof TONS
}
type Cree = { opp: Opportunity; caHt: number | null; score: number | null; source: Source }

/** SMS proposé : textes FIXES (relus), GSM-7, 1 SMS. {prenom} {ville} {moi}. */
export const SMS_EMPLACEMENT: Record<'fr' | 'nl' | 'en', string> = {
  fr: 'Bonjour {prenom}, nouvel emplacement L’Atelier By à {ville} : je viens de vous envoyer un e-mail (voir aussi vos spams). {moi}',
  nl: 'Hallo {prenom}, nieuwe locatie van L’Atelier By in {ville}: ik heb u net een e-mail gestuurd (kijk ook in uw spam). {moi}',
  en: 'Hello {prenom}, new L’Atelier By location in {ville}: I just sent you an e-mail (please also check your spam). {moi}',
}

export default function AssistantEmplacements({ opportunities, candidates, oppDe, nEtapes, phases, kinds, smsPret, moi, onFerme, onFlash, onMaj }: {
  opportunities: Opportunity[]; candidates: Candidate[]; oppDe: (c: Candidate) => Opportunity | null
  nEtapes: number; phases: Phase[]; kinds: { value: OppKind; label: string }[]
  smsPret: boolean; moi: string
  onFerme: () => void; onFlash: (ok: boolean, t: string) => void
  /** Un emplacement a été créé ou validé : la liste se relit. */
  onMaj: () => void
}) {
  const geo = useGeoBe()
  const [etape, setEtape] = useState(1)
  const [crees, setCrees] = useState<Cree[]>([])
  const [valides, setValides] = useState<Set<number>>(new Set())
  const [bilan, setBilan] = useState<{ mail: NlEnvoi | null; sms: { ok: number; ko: string[] } } | null>(null)
  const sale = crees.length > 0

  useEffect(() => {
    const k = (e: KeyboardEvent) => {
      if (e.key !== 'Escape') return
      e.stopPropagation()
      if (!sale || bilan || window.confirm('Fermer l’assistant ? Les emplacements déjà créés restent dans la liste.')) onFerme()
    }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  }, [sale, bilan, onFerme])

  const fermer = () => { if (!sale || bilan || window.confirm('Fermer l’assistant ? Les emplacements déjà créés restent dans la liste.')) onFerme() }
  const oppsValides = crees.filter((c) => valides.has(c.opp.id)).map((c) => c.opp)
  const provinces = [...new Set(crees.map((c) => (geo?.infoDe(c.opp.postalCode, c.opp.city)?.province ?? '')).filter(Boolean))]

  return createPortal(
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, background: 'rgba(28,26,23,.32)', zIndex: 230, display: 'flex', alignItems: 'flex-start', justifyContent: 'center', padding: '26px 16px', overflowY: 'auto' }}>
      <div role="dialog" aria-modal="true" aria-label="Assistant nouveaux emplacements" className="crm-aem"
        style={{ background: '#fff', borderRadius: 12, border: `1px solid ${FILET}`, width: 'min(1400px, 100%)', display: 'flex', flexDirection: 'column', fontFamily: "'Gotham UI', sans-serif", color: '#1C1A17' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '16px 24px', borderBottom: `1px solid ${FILET}`, flexWrap: 'wrap' }}>
          <span style={{ fontSize: 18 }}>Assistant · nouveaux emplacements</span>
          {provinces.length > 0 && <span style={{ ...badge('neu', 0), width: 'auto', fontSize: 11.5 }}>{provinces.join(' · ')}</span>}
          <span style={{ flex: 1 }} />
          <button type="button" aria-label="Fermer" onClick={fermer} style={{ border: 'none', background: 'none', fontSize: 18, color: MUT, cursor: 'pointer' }}>✕</button>
        </div>
        <div className="crm-aem-rail" style={{ display: 'flex', padding: '14px 24px', borderBottom: `1px solid ${FILET}`, background: '#FBF9F5', gap: 0, overflowX: 'auto' }}>
          {ETAPES.map(([t, st], i) => {
            const n = i + 1, fait = n < etape || (n === 4 && !!bilan), on = n === etape && !bilan
            const accessible = n === 1 || (n === 2 && crees.length > 0) || (n >= 3 && oppsValides.length > 0)
            return (
              <div key={t} style={{ flex: 1, display: 'flex', alignItems: 'center', gap: 10, minWidth: 170 }}>
                <button type="button" disabled={!accessible || !!bilan} onClick={() => setEtape(n)}
                  style={{ display: 'flex', alignItems: 'center', gap: 10, border: 'none', background: 'none', padding: 0, fontFamily: 'inherit', cursor: accessible && !bilan ? 'pointer' : 'default', textAlign: 'left', color: on ? '#1C1A17' : fait ? SEC : MUT }}>
                  <span style={{ width: 28, height: 28, borderRadius: '50%', flex: '0 0 auto', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 12, border: `1.5px solid ${on ? ACCENT : fait ? '#E7F1E8' : FAINT}`, background: on ? ACCENT : fait ? '#E7F1E8' : '#fff', color: on ? '#fff' : fait ? VERT : MUT }}>{fait ? '✓' : n}</span>
                  <span style={{ fontSize: 13.5 }}>{t}<small style={{ display: 'block', fontSize: 11, color: MUT }}>{st}</small></span>
                </button>
                {i < 3 && <span style={{ flex: 1, height: 1, background: FILET, margin: '0 10px' }} />}
              </div>
            )
          })}
        </div>
        {!geo ? <div style={{ padding: 24, color: MUT }}>Lecture des codes postaux…</div>
          : etape === 1 ? <Generer geo={geo} opportunities={opportunities} kinds={kinds} dejaCrees={crees}
              onCrees={(c) => { setCrees((x) => [...x, ...c]); onMaj(); setEtape(2) }} onFlash={onFlash} onAnnuler={fermer} />
          : etape === 2 ? <Valider crees={crees} valides={valides} onValide={(id) => { setValides((s) => new Set(s).add(id)); onMaj() }}
              onCa={(id, ca) => setCrees((x) => x.map((c) => (c.opp.id === id ? { ...c, caHt: ca } : c)))}
              onScore={(id, s) => setCrees((x) => x.map((c) => (c.opp.id === id ? { ...c, score: s } : c)))}
              onOpp={(o) => setCrees((x) => x.map((c) => (c.opp.id === o.id ? { ...c, opp: o } : c)))}
              onRetour={() => setEtape(1)} onSuite={() => setEtape(3)} onFermer={fermer} />
          : <EtapesNl opps={oppsValides} geo={geo} candidates={candidates} oppDe={oppDe} nEtapes={nEtapes} phases={phases} smsPret={smsPret} moi={moi}
              etape={etape} setEtape={setEtape} crees={crees.length} bilan={bilan} setBilan={setBilan} onFlash={onFlash} onFermer={onFerme} />}
      </div>
    </div>,
    document.body,
  )
}

/* ----------------------------------------------------------------- 1. Générer */
function Generer({ geo, opportunities, kinds, dejaCrees, onCrees, onFlash, onAnnuler }: {
  geo: GeoBe; opportunities: Opportunity[]; kinds: { value: OppKind; label: string }[]; dejaCrees: Cree[]
  onCrees: (c: Cree[]) => void; onFlash: (ok: boolean, t: string) => void; onAnnuler: () => void
}) {
  const [props, setProps] = useState<Prop[] | null>(null)
  const [sources, setSources] = useState<Set<Source>>(new Set(['annonce', 'zone', 'bien', 'main']))
  const [coches, setCoches] = useState<Set<string>>(new Set())
  const [kind, setKind] = useState<OppKind>('prospect')
  const [cpMain, setCpMain] = useState('')
  const [occupe, setOccupe] = useState(false)
  const [est, setEst] = useState<Record<string, LocEstimation>>({})

  const estLoc = (commune: string) => { const e = est['c:' + commune]; return { score: e?.manuel?.score ?? e?.scouting?.score ?? null, ca: e?.manuel?.caHt ?? e?.scouting?.caHt ?? null } }
  useEffect(() => {
    void (async () => {
      const [an, ex, bi, es] = await Promise.all([listerAnnonces(), listerExpansions(), listBiens(), lireEstimationsLocalites()])
      setEst(es.d?.estimations ?? {})
      const out: Prop[] = []
      if (an.d) for (const a of an.d.annonces) {
        const c = criteresDe(a, an.d.criteres)
        if (a.statut !== 'nouvelle' || !c.dans) continue
        const i = geo.infoDe(a.cp, a.ville)
        out.push({ cle: 'a' + a.id, source: 'annonce', titre: `${i?.commune ?? a.ville}${a.adresse ? ` — ${a.adresse}` : ''}`, cp: i?.cp ?? a.cp, ville: i?.commune ?? a.ville, adresse: a.adresse,
          info: `Annonce · ${a.agence}`, surface: a.surface, loyer: a.loyer, score: null, caHt: null, lat: null, lng: null, surfOk: c.s[0], loyerOk: c.l[0] })
      }
      for (const z of ex.d?.zones ?? []) {
        const i = geo.infoDe(null, z.commune)
        out.push({ cle: 'z' + z.id, source: 'zone', titre: `${z.commune} — zone candidate`, cp: i?.cp ?? '', ville: z.commune, adresse: '', info: 'Scouting · zone retenue',
          surface: null, loyer: null, score: z.score ?? null, caHt: z.ca ? Math.round(z.ca / 1.06) : null, lat: z.lat, lng: z.lng })
      }
      for (const b of bi.d?.biens ?? []) {
        if (b.statut !== 'retenu' || b.oppId) continue
        const i = geo.infoDe(b.cp, b.ville)
        out.push({ cle: 'b' + b.id, source: 'bien', titre: `${i?.commune ?? b.ville}${b.adresse ? ` — ${b.adresse}` : ''}`, cp: i?.cp ?? b.cp, ville: i?.commune ?? b.ville, adresse: b.adresse,
          info: `Bien retenu · ${b.agence}`, surface: b.surface, loyer: b.loyer, score: null, caHt: null, lat: b.lat, lng: b.lng, bienId: b.id })
      }
      setProps(out)
    })()
  }, [geo])

  // un code postal qui a déjà un emplacement (ou qu'on vient de créer) n'est pas recréé
  const existe = (cp: string) => {
    if (!cp) return null
    const o = opportunities.find((x) => !x.archived && x.nature !== 'zone' && (x.postalCode ?? '') === cp)
    if (o) return o.city
    return dejaCrees.find((c) => (c.opp.postalCode ?? '') === cp)?.opp.city ?? null
  }
  const liste = (props ?? []).filter((p) => sources.has(p.source))
  useEffect(() => { if (props) setCoches(new Set(props.filter((p) => p.cp && !existe(p.cp)).map((p) => p.cle))) // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [props])
  // un même code postal coché deux fois (annonce + zone, par exemple) : le premier seulement
  const premierCp = new Map<string, string>()
  for (const p of liste) if (coches.has(p.cle) && p.cp && !existe(p.cp) && !premierCp.has(p.cp)) premierCp.set(p.cp, p.cle)
  const doublon = (p: Prop) => coches.has(p.cle) && !!p.cp && premierCp.has(p.cp) && premierCp.get(p.cp) !== p.cle
  const choisis = liste.filter((p) => premierCp.get(p.cp) === p.cle)
  const nSrc = (s: Source) => (props ?? []).filter((p) => p.source === s).length
  const ajouterMain = () => {
    const i = geo.infoDe(cpMain.trim(), null)
    if (!i) { onFlash(false, 'Code postal inconnu.'); return }
    const p: Prop = { cle: 'm' + i.cp + Date.now(), source: 'main', titre: i.commune, cp: i.cp, ville: i.commune, adresse: '', info: 'À la main', surface: null, loyer: null, score: null, caHt: null, lat: null, lng: null }
    setProps((x) => [...(x ?? []), p]); setCoches((s) => new Set(s).add(p.cle)); setCpMain('')
  }
  const creer = async () => {
    setOccupe(true)
    const faits: Cree[] = []
    const ko: string[] = []
    for (const p of choisis) {
      const l = estLoc(p.ville)
      const ca = p.caHt ?? l.ca
      const id = await saveOpportunity(null, {
        city: p.ville, spot: p.adresse, postalCode: p.cp, kind, surface: p.surface ? `${nb(p.surface)} m²` : '', revenue: ca ? kEuro(ca) : '',
        investment: '', completion: '', status: '', archived: 0, onLanding: false, nature: 'emplacement', lat: p.lat, lng: p.lng,
      } as Partial<Opportunity>)
      if (!id) { ko.push(p.titre); continue }
      if (p.bienId) await majBien(p.bienId, { oppId: id, statut: 'retenu' })
      faits.push({ opp: { id, city: p.ville, spot: p.adresse, postalCode: p.cp, kind, nature: 'emplacement', archived: 0, lat: p.lat, lng: p.lng } as Opportunity, caHt: ca, score: p.score ?? l.score, source: p.source })
    }
    setOccupe(false)
    if (ko.length) onFlash(false, `Non créé${ko.length > 1 ? 's' : ''} : ${ko.join(', ')}.`)
    if (faits.length) onCrees(faits)
  }

  return (
    <>
      <div style={{ padding: '18px 24px', minHeight: 420 }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 14, flexWrap: 'wrap' }}>
          <p style={{ ...lab, margin: '0 10px 0 0' }}>Partir de</p>
          {SOURCES.map(([k, l]) => {
            const on = sources.has(k)
            return (
              <button key={k} type="button" aria-pressed={on} onClick={() => setSources((s) => { const n = new Set(s); if (on) n.delete(k); else n.add(k); return n })}
                style={{ border: `1px solid ${on ? ACCENT : FILET}`, background: on ? ACCENT : '#fff', color: on ? '#fff' : SEC, borderRadius: 8, padding: '6px 11px', fontSize: 12, fontFamily: 'inherit', cursor: 'pointer' }}>
                {l} <span style={{ opacity: .75 }}>{props ? nSrc(k) : '…'}</span>
              </button>
            )
          })}
          <span style={{ flex: 1 }} />
          <input value={cpMain} onChange={(e) => setCpMain(e.target.value.replace(/\D/g, '').slice(0, 4))} onKeyDown={(e) => { if (e.key === 'Enter') ajouterMain() }}
            placeholder="Code postal" aria-label="Code postal à ajouter" inputMode="numeric" style={{ ...btn, cursor: 'text', width: 110, padding: '7px 9px' }} />
          <button type="button" style={btn} disabled={cpMain.length !== 4} onClick={ajouterMain}>＋ À la main</button>
        </div>
        {props === null ? <div style={{ fontSize: 13, color: MUT }}>Lecture des annonces, zones et biens…</div> : liste.length === 0
          ? <div style={{ fontSize: 13, color: MUT }}>Aucune proposition : ajoutez un lieu par son code postal.</div> : (
          <div style={{ border: `1px solid ${FILET}`, borderRadius: 10, overflow: 'hidden' }}>
            <div className="crm-aem-th" style={{ display: 'flex', gap: 12, padding: '8px 14px', background: '#FBF9F5', fontSize: 10.5, letterSpacing: '.07em', textTransform: 'uppercase', color: MUT }}>
              <span style={{ width: 16 }} /><span style={{ flex: 1 }}>Emplacement proposé</span><span style={{ width: 150 }}>Source</span><span style={{ width: 96 }}>Surface</span><span style={{ width: 96 }}>Loyer / mois</span><span style={{ width: 58, textAlign: 'center' }}>Score</span><span style={{ width: 96 }}>CA HT / an</span><span style={{ width: 140 }}>Déjà là ?</span>
            </div>
            {liste.map((p) => {
              const dej = existe(p.cp)
              const l = estLoc(p.ville)
              const score = p.score ?? l.score, ca = p.caHt ?? l.ca
              const inf = geo.infoDe(p.cp, p.ville)
              const ok = !!p.cp && !dej
              return (
                <label key={p.cle} className="crm-aem-tr" style={{ display: 'flex', gap: 12, alignItems: 'center', padding: '10px 14px', borderTop: '1px solid rgba(34,34,34,.06)', cursor: ok ? 'pointer' : 'default', opacity: ok ? 1 : .65 }}>
                  <input type="checkbox" disabled={!ok} checked={ok && coches.has(p.cle)} style={{ width: 16, height: 16, accentColor: ACCENT, flex: '0 0 auto' }}
                    onChange={(e) => setCoches((s) => { const n = new Set(s); if (e.target.checked) n.add(p.cle); else n.delete(p.cle); return n })} />
                  <span style={{ flex: 1, minWidth: 0 }}>
                    <span style={{ display: 'block', fontSize: 14, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{p.titre}</span>
                    <span style={{ display: 'block', fontSize: 12, color: MUT, marginTop: 2 }}>{inf ? [inf.cp, `Arrondissement ${/^[AEIOUYÉÈ]/i.test(geo.arrDe(inf.commune)) ? 'd’' : 'de '}${geo.arrDe(inf.commune)}`, inf.province].join(' · ') : 'Code postal illisible'}</span>
                  </span>
                  <span className="crm-aem-src" style={{ width: 150, flex: '0 0 auto', fontSize: 12, color: SEC, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{p.info}</span>
                  <span style={{ width: 96, flex: '0 0 auto', fontSize: 12.5 }}>{p.surface ? `${nb(p.surface)} m²` : '—'}{p.surfOk && <><br /><span style={badge(p.surfOk, 90)}>{p.surfOk === 'ok' ? '✓ critère' : 'hors critère'}</span></>}</span>
                  <span style={{ width: 96, flex: '0 0 auto', fontSize: 12.5 }}>{p.loyer ? `${nb(p.loyer)} €` : '—'}{p.loyerOk && <><br /><span style={badge(p.loyerOk, 90)}>{p.loyerOk === 'ok' ? '✓ critère' : 'trop cher'}</span></>}</span>
                  <span style={{ width: 58, flex: '0 0 auto', textAlign: 'center' }}><span style={badge(scoreTon(score), 46)}>{score ?? '—'}</span></span>
                  <span style={{ width: 96, flex: '0 0 auto', fontSize: 12.5, color: SEC }}>{kEuro(ca)}</span>
                  <span style={{ width: 140, flex: '0 0 auto' }}>{!p.cp ? <span style={badge('ko', 130)}>code postal ?</span> : doublon(p) ? <span style={badge('am', 130)} title="Un autre lieu coché a ce code postal : seul le premier est créé">même code postal</span> : dej ? <span style={badge('am', 130)} title="Un emplacement a déjà ce code postal : il n'est pas recréé">existe : {dej}</span> : <span style={badge('ok', 80)}>nouveau</span>}</span>
                </label>
              )
            })}
          </div>
        )}
        <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginTop: 12, fontSize: 12.5, color: SEC }}>
          Type à la création :
          <select value={kind} onChange={(e) => setKind(e.target.value as OppKind)} aria-label="Type à la création" style={{ ...btn, padding: '5px 8px' }}>
            {kinds.filter((k) => ['prospect', 'avail'].includes(k.value)).map((k) => <option key={k.value} value={k.value}>{k.label}</option>)}
          </select>
        </div>
      </div>
      <Pied>
        <span style={{ color: SEC, fontSize: 13 }}>{choisis.length} emplacement{choisis.length > 1 ? 's' : ''} coché{choisis.length > 1 ? 's' : ''}</span>
        <span style={{ flex: 1 }} />
        <button type="button" style={btn} onClick={onAnnuler}>Annuler</button>
        <button type="button" style={{ ...btnP, opacity: choisis.length && !occupe ? 1 : .5 }} disabled={!choisis.length || occupe} onClick={() => void creer()}>
          {occupe ? 'Création…' : `Créer ${choisis.length > 1 ? `les ${choisis.length} emplacements` : 'l’emplacement'} ›`}
        </button>
      </Pied>
    </>
  )
}

/* ----------------------------------------------------------------- 2. Valider */
function Valider({ crees, valides, onValide, onCa, onScore, onOpp, onRetour, onSuite, onFermer }: {
  crees: Cree[]; valides: Set<number>; onValide: (id: number) => void
  onCa: (id: number, ca: number | null) => void; onScore: (id: number, s: number) => void; onOpp: (o: Opportunity) => void
  onRetour: () => void; onSuite: () => void; onFermer: () => void
}) {
  const [zones, setZones] = useState<Map<number, number>>(new Map())
  const [encours, setEncours] = useState<{ id: number; msg: string } | null>(null)
  const [erreurs, setErreurs] = useState<Record<number, string>>({})
  const relire = async () => {
    const [z, o] = await Promise.all([listZones(), lireOpportunites()])
    setZones(new Map((z ?? []).map((x) => [x.oppId, x.cps.length])))
    if (o) for (const c of crees) { const r = o.find((x) => x.id === c.opp.id); if (r) onOpp(r) }
  }
  useEffect(() => { void relire() // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  /** Le Scouting sur le code postal (et sa zone de chalandise s'il en a une) : score et CA HT, puis, si demandé, la pré-étude. */
  const etudier = async (c: Cree, pdf: boolean) => {
    setEncours({ id: c.opp.id, msg: 'Chargement du Scouting…' })
    setErreurs((e) => ({ ...e, [c.opp.id]: '' }))
    try {
      const centre: [number, number] | null = c.opp.lat != null && c.opp.lng != null ? [c.opp.lat, c.opp.lng] : null
      const { sc, est } = await etudierZone([c.opp.postalCode ?? ''].filter(Boolean), centre, (t) => setEncours({ id: c.opp.id, msg: t }))
      onCa(c.opp.id, Math.round(est.caHt / 1000) * 1000); onScore(c.opp.id, est.score)
      if (pdf) {
        setEncours({ id: c.opp.id, msg: 'Pré-étude PDF…' })
        const r = await pdfZone(sc, 'fr', (t) => setEncours({ id: c.opp.id, msg: t }))
        const up = await uploadOpportunityMarketFile(c.opp.id, 'pre', new File([r.blob], r.nom, { type: 'application/pdf' }))
        if (!up.ok) throw new Error(up.error || 'enregistrement du PDF impossible')
        onOpp({ ...c.opp, marketPre: up.file ?? 'ok' })
      }
    } catch (e) { setErreurs((x) => ({ ...x, [c.opp.id]: e instanceof Error ? e.message : String(e) })) }
    setEncours(null)
  }
  const estimerTout = async () => { for (const c of crees) if (!valides.has(c.opp.id)) await etudier(c, false) }
  const [validant, setValidant] = useState<number | null>(null)
  const valider = async (c: Cree) => {
    setValidant(c.opp.id)
    const r = await validerReseau({ cle: `opp:${c.opp.id}`, cp: c.opp.postalCode ?? '', potentiel: c.caHt })
    setValidant(null)
    if (r.erreur) setErreurs((x) => ({ ...x, [c.opp.id]: r.erreur })); else onValide(c.opp.id)
  }
  const manques = crees.filter((c) => !valides.has(c.opp.id) && (!(zones.get(c.opp.id) ?? 0) || !c.opp.marketPre))

  return (
    <>
      <div style={{ padding: '18px 24px', minHeight: 420 }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 14 }}>
          <p style={{ ...lab, margin: 0 }}>{crees.length > 1 ? `Les ${crees.length} emplacements créés` : 'L’emplacement créé'}</p>
          <span style={{ flex: 1 }} />
          {encours && <span style={{ fontSize: 12, color: SEC }}>{encours.msg}</span>}
          <button type="button" style={btn} disabled={!!encours} onClick={() => void estimerTout()}>⚡ Estimer {crees.length > 1 ? `les ${crees.length}` : ''} (Scouting)</button>
          <button type="button" style={btn} disabled={!!encours} onClick={() => void relire()} title="Relire les zones de chalandise et les pré-études (après les avoir faites dans « Éditer »)">↻</button>
        </div>
        <div style={{ border: `1px solid ${FILET}`, borderRadius: 10, overflow: 'hidden' }}>
          <div className="crm-aem-th" style={{ display: 'flex', gap: 12, padding: '8px 14px', background: '#FBF9F5', fontSize: 10.5, letterSpacing: '.07em', textTransform: 'uppercase', color: MUT }}>
            <span style={{ flex: 1 }}>Emplacement</span><span style={{ width: 110 }}>Code postal</span><span style={{ width: 130 }}>Zone de chalandise</span><span style={{ width: 170 }}>CA potentiel HT / an</span><span style={{ width: 58, textAlign: 'center' }}>Score</span><span style={{ width: 160 }}>Pré-étude (annexe 4)</span><span style={{ width: 130 }}>Réseau</span>
          </div>
          {crees.map((c) => {
            const v = valides.has(c.opp.id)
            const nz = zones.get(c.opp.id) ?? 0
            const occ = encours?.id === c.opp.id
            return (
              <div key={c.opp.id} className="crm-aem-tr" style={{ borderTop: '1px solid rgba(34,34,34,.06)' }}>
                <div style={{ display: 'flex', gap: 12, alignItems: 'center', padding: '10px 14px' }}>
                  <span style={{ flex: 1, minWidth: 0, fontSize: 14, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{c.opp.city}{c.opp.spot ? ` — ${c.opp.spot}` : ''}</span>
                  <span style={{ width: 110, flex: '0 0 auto', fontSize: 12.5 }}>{c.opp.postalCode || '—'} {c.opp.postalCode && <span style={{ color: VERT }}>✓</span>}</span>
                  <span style={{ width: 130, flex: '0 0 auto', fontSize: 12, color: nz ? SEC : OR }} title="La zone se trace dans « Éditer l’emplacement »">{nz ? `${nz} code${nz > 1 ? 's' : ''}` : 'à tracer'}</span>
                  <span style={{ width: 170, flex: '0 0 auto' }}>
                    <input type="number" min={0} step={1000} value={c.caHt ?? ''} disabled={v} aria-label={`CA potentiel de ${c.opp.city}`}
                      onChange={(e) => onCa(c.opp.id, e.target.value === '' ? null : Math.max(0, Number(e.target.value)))}
                      style={{ ...btn, cursor: 'text', width: 120, padding: '6px 8px' }} /> <span style={{ fontSize: 12, color: SEC }}>€</span>
                  </span>
                  <span style={{ width: 58, flex: '0 0 auto', textAlign: 'center' }}><span style={badge(scoreTon(c.score), 46)}>{c.score ?? '—'}</span></span>
                  <span style={{ width: 160, flex: '0 0 auto' }}>
                    {c.opp.marketPre ? <span style={badge('ok', 110)}>✓ PDF</span>
                      : <button type="button" style={{ ...btn, padding: '4px 10px', fontSize: 11.5 }} disabled={!!encours || v} onClick={() => void etudier(c, true)}>{occ ? '…' : '📄 Créer le PDF'}</button>}
                  </span>
                  <span style={{ width: 130, flex: '0 0 auto' }}>
                    {v ? <span style={{ fontSize: 12.5, color: VERT }}>✓ Validé</span>
                      : <button type="button" style={{ ...btn, padding: '5px 10px', fontSize: 12, borderColor: ACCENT, color: ACCENT }} disabled={!c.opp.postalCode || !c.caHt || !!encours || validant != null}
                          title={!c.caHt ? 'Saisissez ou estimez le CA potentiel' : 'Valider le code postal et le CA potentiel pour le réseau'} onClick={() => void valider(c)}>{validant === c.opp.id ? 'Validation…' : 'Valider'}</button>}
                  </span>
                </div>
                {(erreurs[c.opp.id] || (occ && encours)) && (
                  <div style={{ padding: '0 14px 10px', fontSize: 12, color: erreurs[c.opp.id] ? '#B3261E' : SEC }}>{erreurs[c.opp.id] ? `⚠ ${erreurs[c.opp.id]}` : encours?.msg}</div>
                )}
              </div>
            )
          })}
        </div>
        {manques.length > 0 && (
          <p style={{ fontSize: 12, color: OR, margin: '10px 0 0' }}>
            ⚠ {manques.map((c) => `${c.opp.city} : ${[!(zones.get(c.opp.id) ?? 0) ? 'zone de chalandise à tracer (Éditer)' : '', !c.opp.marketPre ? 'pré-étude à créer' : ''].filter(Boolean).join(' et ')}`).join(' · ')}.
          </p>
        )}
      </div>
      <Pied>
        <button type="button" style={btn} onClick={onRetour}>‹ Générer</button>
        <span style={{ color: SEC, fontSize: 13 }}>{valides.size} sur {crees.length} validé{valides.size > 1 ? 's' : ''}</span>
        <span style={{ flex: 1 }} />
        <button type="button" style={btn} onClick={onFermer}>Enregistrer et fermer</button>
        <button type="button" style={{ ...btnP, opacity: valides.size ? 1 : .5 }} disabled={!valides.size} onClick={onSuite}>
          Newsletter pour {valides.size > 1 ? `les ${valides.size} validés` : 'le validé'} ›
        </button>
      </Pied>
    </>
  )
}

/* -------------------------------------------------------- 3. Newsletter · 4. Envoyer */
function EtapesNl({ opps, geo, candidates, oppDe, nEtapes, phases, smsPret, moi, etape, setEtape, crees, bilan, setBilan, onFlash, onFermer }: {
  opps: Opportunity[]; geo: GeoBe; candidates: Candidate[]; oppDe: (c: Candidate) => Opportunity | null; nEtapes: number; phases: Phase[]
  smsPret: boolean; moi: string; etape: number; setEtape: (n: number) => void; crees: number
  bilan: { mail: NlEnvoi | null; sms: { ok: number; ko: string[] } } | null
  setBilan: (b: { mail: NlEnvoi | null; sms: { ok: number; ko: string[] } }) => void
  onFlash: (ok: boolean, t: string) => void; onFermer: () => void
}) {
  const n = useNlLieux({ opps, geo, candidates, oppDe, onFlash })
  const [smsOn, setSmsOn] = useState(smsPret)
  const [textes, setTextes] = useState(SMS_EMPLACEMENT)
  const [langSms, setLangSms] = useState<'fr' | 'nl' | 'en'>('fr')
  const [smsEtat, setSmsEtat] = useState<{ fait: number; total: number } | null>(null)
  const prenomMoi = (moi || '').split(/\s+/)[0] || 'Pierre'
  const mobile = (c: Candidate) => { const t = e164(c.phone ?? ''); return t && smsMobile(t) ? t : '' }
  const smsDe = (c: Candidate) => (textes[(c.lang as 'fr' | 'nl' | 'en') || 'fr'] ?? textes.fr)
    .replace(/\{prenom\}/g, c.firstName || c.name.split(/\s+/)[0] || '').replace(/\{ville\}/g, n.contexte.ville).replace(/\{moi\}/g, prenomMoi)
  const smsVises = useMemo(() => (smsOn ? n.vises.filter((c) => mobile(c)) : []), [smsOn, n.vises]) // eslint-disable-line react-hooks/exhaustive-deps
  const exemple = n.vises.find((c) => mobile(c) && (c.lang || 'fr') === langSms) ?? n.vises.find((c) => mobile(c))
  const cout = coutSms(textes[langSms])
  const nLang = (l: string) => n.vises.filter((c) => (c.lang || 'fr') === l).length

  const envoyer = async () => {
    if (!n.type || !n.vises.length) return
    if (!window.confirm(`Envoyer « ${n.type.nom} » à ${n.vises.length} candidat${n.vises.length > 1 ? 's' : ''}${smsVises.length ? ` et ${smsVises.length} SMS` : ''} ?`)) return
    const mail = await n.envoyer()
    if (!mail) return
    const rates = new Set([...mail.errors.map((e) => e.email.toLowerCase()), ...mail.untranslated.map((x) => x.toLowerCase())])
    const sms = { ok: 0, ko: [] as string[] }
    const cibles = smsVises.filter((c) => !rates.has(adr(c)))
    setSmsEtat({ fait: 0, total: cibles.length })
    for (let i = 0; i < cibles.length; i++) {
      const r = await sendSms(cibles[i].name, smsDe(cibles[i]), 'sms', ['Newsletter', 'Nouvel emplacement'])
      if (r.ok) sms.ok++; else sms.ko.push(`${cibles[i].name} (${r.error || 'échec'})`)
      setSmsEtat({ fait: i + 1, total: cibles.length })
    }
    setSmsEtat(null)
    setBilan({ mail, sms })
  }

  if (bilan) return (
    <div style={{ padding: '22px 24px', fontSize: 13.5, lineHeight: 1.7 }}>
      {bilan.mail && <BilanNl b={bilan.mail} />}
      {bilan.sms.ok > 0 && <div style={{ color: VERT }}>✓ SMS envoyé à {bilan.sms.ok} mobile{bilan.sms.ok > 1 ? 's' : ''}.</div>}
      {bilan.sms.ko.length > 0 && <div style={{ color: '#B3261E' }}>SMS non partis : {bilan.sms.ko.slice(0, 8).join(', ')}{bilan.sms.ko.length > 8 ? `, +${bilan.sms.ko.length - 8}` : ''}.</div>}
      <div style={{ display: 'flex', justifyContent: 'flex-end', marginTop: 16 }}><button type="button" style={btnP} onClick={onFermer}>Fermer</button></div>
    </div>
  )

  const colSms = smsOn ? { titre: 'SMS', largeur: 120, cell: (c: Candidate) => {
    const t = e164(c.phone ?? '')
    return !t ? <span style={badge('neu', 114)}>— sans mobile</span> : !smsMobile(t) ? <span style={badge('am', 114)}>⚠ fixe</span> : <span style={badge('ok', 114)}>mobile</span>
  } } : undefined

  if (etape === 3) return (
    <>
      <div className="crm-nle-corps" style={{ display: 'flex', minHeight: 0 }}>
        <div className="crm-nle-g" style={{ flex: 1, minWidth: 0, padding: '16px 24px' }}>
          <NlReglages n={n} nEtapes={nEtapes} phases={phases} colPlus={colSms} />
          <div style={{ border: `1px solid ${FILET}`, borderRadius: 12, padding: '14px 16px', marginTop: 16 }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
              <button role="switch" aria-checked={smsOn} disabled={!smsPret} onClick={() => setSmsOn((v) => !v)}
                title={smsPret ? '' : 'SMS non connecté : Paramètres → Connexions → SMS'}
                style={{ position: 'relative', width: 46, height: 27, flex: '0 0 auto', borderRadius: 999, border: 'none', cursor: smsPret ? 'pointer' : 'default', background: smsOn ? ACCENT : '#E6E0D8' }}>
                <span style={{ position: 'absolute', top: 3, left: smsOn ? 22 : 3, width: 21, height: 21, borderRadius: '50%', background: '#fff', boxShadow: '0 1px 3px rgba(0,0,0,.2)', transition: 'left .15s' }} />
              </button>
              <div style={{ flex: 1 }}>
                <div style={{ fontSize: 14 }}>Prévenir aussi par SMS</div>
                <div style={{ fontSize: 12, color: smsPret ? MUT : '#B3261E' }}>
                  {smsPret ? `${n.vises.filter((c) => mobile(c)).length} mobiles sur ${n.vises.length} · le SMS part après l’e-mail` : 'SMS non connecté (Paramètres → Connexions → SMS)'}
                </div>
              </div>
              {smsOn && <span style={badge(cout.parts > 1 ? 'am' : 'ok', 120)}>{cout.parts} SMS · {textes[langSms].length} car.</span>}
            </div>
            {smsOn && <>
              <div style={{ display: 'flex', gap: 6, margin: '12px 0 6px' }}>
                {(['fr', 'nl', 'en'] as const).map((l) => (
                  <button key={l} type="button" aria-pressed={langSms === l} onClick={() => setLangSms(l)}
                    style={{ border: `1px solid ${langSms === l ? ACCENT : FILET}`, background: langSms === l ? ACCENT : '#fff', color: langSms === l ? '#fff' : SEC, borderRadius: 6, padding: '2px 9px', fontSize: 11.5, fontFamily: 'inherit', cursor: 'pointer' }}>
                    {l.toUpperCase()} <span style={{ opacity: .75 }}>{nLang(l)}</span>
                  </button>
                ))}
                <span style={{ flex: 1 }} />
                <button type="button" onClick={() => setTextes((t) => ({ ...t, [langSms]: SMS_EMPLACEMENT[langSms] }))} style={{ border: 'none', background: 'none', fontFamily: 'inherit', fontSize: 12, color: SEC, cursor: 'pointer' }}>↺ Texte proposé</button>
              </div>
              <textarea value={textes[langSms]} onChange={(e) => setTextes((t) => ({ ...t, [langSms]: e.target.value }))} rows={2} aria-label={`SMS en ${langSms.toUpperCase()}`}
                style={{ width: '100%', boxSizing: 'border-box', border: `1px solid ${FILET}`, borderRadius: 8, padding: '9px 11px', fontFamily: 'inherit', fontSize: 13, lineHeight: 1.45, resize: 'vertical' }} />
              <div style={{ fontSize: 11.5, color: MUT, marginTop: 4 }} title="{prenom} · {ville} (les villes des emplacements) · {moi}">Chacun reçoit le texte de sa langue · copie au numéro de supervision · accusé de réception.</div>
            </>}
          </div>
        </div>
        <div className="crm-nle-d" style={{ flex: '0 0 420px', padding: '16px 24px', background: '#FBF9F5', borderLeft: `1px solid ${FILET}` }}>
          <NlApercu n={n}>
            {smsOn && exemple && (
              <>
                <p style={{ ...lab, margin: '16px 0 8px' }}>Aperçu · SMS ({(exemple.lang || 'fr').toUpperCase()})</p>
                <div style={{ background: '#EDE7DE', borderRadius: '12px 12px 12px 4px', padding: '10px 12px', fontSize: 12.5, lineHeight: 1.45, maxWidth: 340 }}>{smsDe(exemple)}</div>
              </>
            )}
          </NlApercu>
        </div>
      </div>
      <Pied>
        <button type="button" style={btn} onClick={() => setEtape(2)}>‹ Valider</button>
        <button type="button" style={btn} disabled={!n.type || !!n.occupe} onClick={() => void n.test()}>{n.occupe === 'test' ? 'Envoi du test…' : 'M’envoyer un test'}</button>
        <span style={{ flex: 1 }} />
        <button type="button" style={{ ...btnP, opacity: n.type && n.vises.length ? 1 : .5 }} disabled={!n.type || !n.vises.length} onClick={() => setEtape(4)}>Récapitulatif ›</button>
      </Pied>
    </>
  )

  // 4. Envoyer
  const ecartes = n.liste.filter((c) => !envoyable(c)).length
  const ligne = (k: string, v: React.ReactNode, col?: string) => (
    <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12, padding: '8px 0', borderTop: '1px solid rgba(34,34,34,.06)', fontSize: 13 }}>
      <span style={{ color: SEC }}>{k}</span><span style={{ color: col, textAlign: 'right' }}>{v}</span>
    </div>
  )
  const occupe = !!n.etat || !!smsEtat
  return (
    <>
      <div className="crm-aem-recap" style={{ display: 'flex', gap: 22, padding: '18px 24px', minHeight: 380, flexWrap: 'wrap' }}>
        <div style={{ flex: '1 1 480px', minWidth: 0 }}>
          <div style={{ border: `1px solid ${FILET}`, borderRadius: 12, padding: '14px 16px' }}>
            <p style={lab}>Ce qui va se passer</p>
            {ligne('Emplacements créés', crees)}
            {ligne('Validés pour le réseau', `${opps.length} · ${opps.map((o) => o.city).join(', ')}`, VERT)}
            {ligne(`Newsletter « ${n.type?.nom ?? ''} »`, `${n.vises.length} candidat${n.vises.length > 1 ? 's' : ''} · ${['fr', 'nl', 'en'].map((l) => nLang(l) ? `${nLang(l)} ${l.toUpperCase()}` : '').filter(Boolean).join(' · ')}`)}
            {ligne('Portée', `${n.portee === 'ville' ? 'La ville' : n.portee === 'arr' ? 'L’arrondissement' : 'La province'} de ${n.contexte.lieu}`)}
            {ligne('SMS après l’e-mail', smsOn ? `${smsVises.length} mobile${smsVises.length > 1 ? 's' : ''} · ${cout.parts} SMS chacun · + copie de supervision` : 'non')}
            {ecartes > 0 && ligne('Écartés', `${ecartes} (désabonnés, « ne reçoit pas », sans e-mail)`, MUT)}
          </div>
        </div>
        <div style={{ flex: '0 0 300px', border: `1px solid ${FILET}`, borderRadius: 12, padding: '26px 16px', textAlign: 'center', alignSelf: 'flex-start' }}>
          <div style={{ fontSize: 26, fontWeight: 700 }}>{n.vises.length}</div><div style={{ color: SEC }}>e-mails</div>
          <div style={{ height: 14 }} />
          <div style={{ fontSize: 26, fontWeight: 700 }}>{smsVises.length}</div><div style={{ color: SEC }}>SMS</div>
        </div>
      </div>
      <Pied>
        <button type="button" style={btn} disabled={occupe} onClick={() => setEtape(3)}>‹ Newsletter</button>
        <button type="button" style={btn} disabled={!n.type || !!n.occupe || occupe} onClick={() => void n.test()}>M’envoyer un test</button>
        <span style={{ flex: 1 }} />
        {n.etat && <span style={{ fontSize: 12.5, color: SEC }}>E-mails… {n.etat.fait} / {n.etat.total}</span>}
        {smsEtat && <span style={{ fontSize: 12.5, color: SEC }}>SMS… {smsEtat.fait} / {smsEtat.total}</span>}
        <button type="button" style={btn} disabled={occupe} onClick={onFermer}>Enregistrer sans envoyer</button>
        <button type="button" style={{ ...btnP, opacity: occupe ? .5 : 1 }} disabled={occupe || !n.vises.length} onClick={() => void envoyer()}>
          ✉ Envoyer {n.vises.length} e-mail{n.vises.length > 1 ? 's' : ''}{smsVises.length ? ` et ${smsVises.length} SMS` : ''}
        </button>
      </Pied>
    </>
  )
}

function Pied({ children }: { children: React.ReactNode }) {
  return <div className="crm-aem-pied" style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '14px 24px', borderTop: `1px solid ${FILET}`, flexWrap: 'wrap' }}>{children}</div>
}
