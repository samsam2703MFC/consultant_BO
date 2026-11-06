/**
 * Exploitation → Manuel du réseau (client, 6 nov. 2026 : le Cockpit › Formation devient l'ÉDITEUR
 * UNIQUE des standards — SOP —, de leur classement et de la correspondance des compétences ; le CRM
 * LIT ce référentiel et garde seulement ce qui est propre à un dossier candidat).
 *
 * Deux onglets :
 * - « Classeur » : le référentiel commun lu dans le Cockpit (GET /manuel/referentiel → `GET
 *   /formation/ref` du Cockpit) — les 8 domaines D1–D8 du référentiel v25, leurs sous-catégories et,
 *   dans chacune, ses standards (code, titre FR | NL, statut, phases, postes, compétences, formations).
 *   Recherche, filtres phase et poste ; « Modifier dans le Cockpit ↗ » sur chaque standard et dans
 *   l'en-tête (nouvel onglet). Cockpit muet : la dernière copie lisible, bandeau ambre.
 * - « Tablettes » : un magasin = un code PIN ; appareils connectés, procédures faites aujourd'hui
 *   (inchangé — la tablette unique est un lot suivant).
 * L'ancien éditeur du CRM (procédures, chapitres, publier, reprise TF Buddy) a quitté l'écran : ses
 * procédures sont reprises dans le Cockpit. Ses routes serveur (lib/manuel.php) restent en place.
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import {
  creerMagasinMo, deconnecterAppareilMo, lienCockpit, lireBoutiquesMo, lireManuel, lireReferentielReseau, majMagasinMo, nouveauPinMo,
  type MoMagasin, type MoVue, type MrReferentiel, type MrStandard,
} from './api'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const AMBRE = '#A0610A'
const BLEU = '#2457A6'
const MUT = '#7A736A'
const SEC = '#5C5852'
const FILET = '#E6E0D8'
const LIGNE = '#EDE7DE'

export type OngletManuel = 'classeur' | 'tablettes'
type Lang = 'fr' | 'nl'

const btnG: React.CSSProperties = { border: '0.5px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '7px 13px', fontSize: 13, fontWeight: 500, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap', display: 'inline-flex', alignItems: 'center', gap: 6, textDecoration: 'none', boxSizing: 'border-box' }
const btnP: React.CSSProperties = { ...btnG, background: ACCENT, color: '#fff' }
const btnS: React.CSSProperties = { ...btnG, padding: '4px 9px', fontSize: 12, borderRadius: 8 }
const puce = (on: boolean): React.CSSProperties => ({ border: '0.5px solid transparent', background: on ? ACCENT : '#EDE7DE', color: on ? '#fff' : '#1C1A17', borderRadius: 8, padding: '5px 10px', fontSize: 12.5, fontWeight: 500, cursor: 'pointer', fontFamily: 'inherit', display: 'inline-flex', alignItems: 'center', gap: 6, whiteSpace: 'nowrap' })
const compte = (on: boolean): React.CSSProperties => ({ background: on ? 'rgba(255,255,255,.22)' : '#EDE7DE', color: on ? '#fff' : '#1C1A17', borderRadius: 4, padding: '0 5px', fontSize: 11, fontWeight: 600 })
const champ: React.CSSProperties = { width: '100%', boxSizing: 'border-box', border: `1px solid ${FILET}`, borderRadius: 8, padding: '6px 9px', fontSize: 13, fontFamily: 'inherit', color: '#1C1A17', background: '#fff', outline: 'none' }
const lbl: React.CSSProperties = { fontSize: 11, color: MUT, marginBottom: 4, fontWeight: 500 }
const titreSec: React.CSSProperties = { fontSize: 10.5, fontWeight: 600, letterSpacing: '.12em', textTransform: 'uppercase', color: MUT, margin: 0 }
const carte: React.CSSProperties = { border: `1px solid ${FILET}`, borderRadius: 12, background: '#fff' }
const badge = (bg: string, fg: string, w?: number): React.CSSProperties => ({ display: 'inline-flex', alignItems: 'center', justifyContent: 'center', height: 20, borderRadius: 999, fontSize: 11, fontWeight: 600, padding: '0 6px', background: bg, color: fg, flex: '0 0 auto', width: w, boxSizing: 'border-box', whiteSpace: 'nowrap' })
const codeTxt: React.CSSProperties = { fontSize: 11.5, fontWeight: 600, color: SEC, fontVariantNumeric: 'tabular-nums', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }

const heureCourte = (iso?: string | null) => (iso ? iso.slice(11, 16) : '')
const dateCourte = (iso?: string | null) => (iso ? new Date(iso.replace(' ', 'T')).toLocaleDateString('fr-BE', { day: 'numeric', month: 'short', year: 'numeric' }) : '')
const dateHeure = (iso: string) => { const d = new Date(iso); return isNaN(d.getTime()) ? '' : `${d.toLocaleDateString('fr-BE', { day: 'numeric', month: 'short', year: 'numeric' })} à ${d.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })}` }
const sansAccent = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()

/** Les quatre phases du référentiel : couleur et libellé court de leur case (fixe) sur chaque ligne. */
const PHASES_ORDRE = ['preouverture', 'ouverture', 'operationnel', 'formation']
const PHASE_STYLE: Record<string, { bg: string; fg: string; fr: string; nl: string }> = {
  preouverture: { bg: '#EAF0FA', fg: BLEU, fr: 'Pré', nl: 'Vóór' },
  ouverture: { bg: '#F8E9EB', fg: ACCENT, fr: 'Ouv.', nl: 'Open' },
  operationnel: { bg: '#F3EAF6', fg: '#6B2A86', fr: 'Opé.', nl: 'Oper.' },
  formation: { bg: '#E7F1E8', fg: VERT, fr: 'Cont.', nl: 'Perm.' },
}
const MOMENTS: Record<string, string> = { ouverture: 'Ouverture', journee: 'Journée', 'apres-midi': 'Après-midi', fermeture: 'Fermeture', service: 'Pendant le service' }

/** Le texte dans la langue choisie ; un NL absent laisse le français (dit par la couleur et l'info-bulle). */
const txt = (o: { fr: string; nl: string | null }, lang: Lang) => (lang === 'nl' && o.nl ? o.nl : o.fr)
const sansNl = (o: { nl: string | null }, lang: Lang) => lang === 'nl' && !o.nl

function Statut({ s }: { s: MrStandard }) {
  if (s.statut === 'publiee') return <span style={badge('#E8F3EA', VERT, 92)} title={`Publiée dans le Cockpit${s.version ? `, version ${s.version}` : ''}`}>Publiée{s.version ? ` v${s.version}` : ''}</span>
  if (s.statut === 'brouillon') return <span style={badge('#EDE7DE', SEC, 92)} title="Brouillon dans le Cockpit : pas encore publié">Brouillon</span>
  const l = s.statut ? s.statut.replace(/_/g, ' ').replace(/^a /, 'à ') : 'sans statut'
  return <span style={badge('#FBEFD9', AMBRE, 92)} title={`État dans le Cockpit : ${l}`}>{l.charAt(0).toUpperCase() + l.slice(1)}</span>
}

export default function VueManuel({ onglet, onOnglet, stdInitial, onStd, onFlash }: {
  onglet: OngletManuel; onOnglet: (o: OngletManuel) => void
  /** Le standard ouvert (id du Cockpit, #/manuel-du-reseau/<id>). */
  stdInitial: string | null; onStd: (id: string | null) => void
  onFlash: (ok: boolean, msg: string) => void
}) {
  const [ref, setRef] = useState<MrReferentiel | null>(null)
  const [erreur, setErreur] = useState('')
  const [lecture, setLecture] = useState(false)
  const [lang, setLangEtat] = useState<Lang>(() => (localStorage.getItem('atelierby.crm.manuelLang') === 'nl' ? 'nl' : 'fr'))
  const setLang = (l: Lang) => { setLangEtat(l); try { localStorage.setItem('atelierby.crm.manuelLang', l) } catch { /* poste sans stockage */ } }
  const [q, setQ] = useState('')
  const [phase, setPhase] = useState('')
  const [poste, setPoste] = useState('')
  const [domaine, setDomaine] = useState('')
  const [brouillons, setBrouillons] = useState(false)
  const [selId, setSelId] = useState<string | null>(stdInitial)

  const relire = async (frais = false) => {
    setLecture(true)
    const r = await lireReferentielReseau(frais)
    setLecture(false)
    if (r.d) { setRef(r.d); setErreur('') } else setErreur(r.erreur)
    if (frais && r.d && !r.d.perime) onFlash(true, 'Référentiel relu dans le Cockpit.')
  }
  useEffect(() => { if (onglet === 'classeur' && !ref) relire() }, [onglet])
  useEffect(() => { onStd(selId) }, [selId])
  useEffect(() => { if (stdInitial !== selId) setSelId(stdInitial) }, [stdInitial])

  // Un standard désigné par l'adresse : visible quels que soient les filtres, ouvert et amené à l'écran (au premier chargement).
  const premier = useRef(true)
  useEffect(() => {
    if (!ref || !premier.current) return
    premier.current = false
    if (!selId) return
    const s = ref.standards.find((x) => x.id === selId)
    if (!s) return
    setQ(''); setPhase(''); setPoste(''); setDomaine('')
    if (s.statut === 'brouillon') setBrouillons(true)
    window.setTimeout(() => document.getElementById(`mr-std-${selId}`)?.scrollIntoView({ block: 'center' }), 60)
  }, [ref])

  const tete = (
    <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
      <h1 style={{ margin: 0, fontSize: 24, letterSpacing: '-.01em' }}
        title="Les standards du réseau (SOP), leurs formations et compétences — écrits et publiés dans le Cockpit › Formation, lus ici">Manuel du réseau</h1>
      <div style={{ display: 'flex', gap: 4, background: '#EDE7DE', borderRadius: 8, padding: 3 }}>
        {([['classeur', 'Classeur'], ['tablettes', 'Tablettes']] as [OngletManuel, string][]).map(([k, l]) => (
          <button key={k} onClick={() => onOnglet(k)} style={{ border: 'none', borderRadius: 7, padding: '5px 12px', fontSize: 12.5, fontWeight: 500, cursor: 'pointer', fontFamily: 'inherit', background: onglet === k ? '#fff' : 'transparent', color: '#1C1A17', boxShadow: onglet === k ? '0 1px 2px rgba(0,0,0,.08)' : 'none' }}>{l}</button>
        ))}
      </div>
      <span style={{ flex: 1 }} />
      {onglet === 'classeur' && (
        <>
          <div style={{ display: 'flex', gap: 2, background: '#EDE7DE', borderRadius: 8, padding: 2 }} title="Langue des textes du référentiel">
            {(['fr', 'nl'] as Lang[]).map((l) => (
              <button key={l} onClick={() => setLang(l)} style={{ border: 'none', borderRadius: 7, padding: '3px 9px', fontSize: 12, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', background: lang === l ? '#1C1A17' : 'transparent', color: lang === l ? '#fff' : SEC }}>{l.toUpperCase()}</button>
            ))}
          </div>
          <button style={btnG} onClick={() => relire(true)} disabled={lecture} title={ref?.lu ? `Lu dans le Cockpit le ${dateHeure(ref.lu)}${ref.version ? ` · version ${ref.version}` : ''} — relire` : 'Relire le Cockpit'}>{lecture ? 'Lecture…' : '↻'}</button>
          {ref && <a style={btnP} href={lienCockpit(ref)} target="_blank" rel="noopener" title="Le Cockpit › Formation : écrire, traduire, classer et publier les standards">Modifier dans le Cockpit ↗</a>}
        </>
      )}
    </div>
  )

  if (onglet === 'tablettes') {
    return (
      <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
        {tete}
        <TablettesOnglet onFlash={onFlash} />
      </div>
    )
  }
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 12, minWidth: 0 }}>
      {tete}
      {!ref && erreur && <div style={{ fontSize: 13.5, color: ACCENT, display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap' }}>⚠ Le référentiel n'a pas pu être lu : {erreur} <button style={btnS} onClick={() => relire(true)}>↻ Réessayer</button></div>}
      {!ref && !erreur && <div style={{ color: MUT, fontSize: 13.5 }}>Lecture du référentiel…</div>}
      {ref && !ref.disponible && (
        <div style={{ fontSize: 13.5, color: ACCENT, display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap' }}>
          ⚠ Le référentiel du Cockpit n'a pas pu être lu : {ref.erreur} <button style={btnS} onClick={() => relire(true)} disabled={lecture}>↻ Réessayer</button>
        </div>
      )}
      {ref && ref.disponible && (
        <Classeur r={ref} lang={lang} q={q} onQ={setQ} phase={phase} onPhase={setPhase} poste={poste} onPoste={setPoste}
          domaine={domaine} onDomaine={setDomaine} brouillons={brouillons} onBrouillons={setBrouillons}
          selId={selId} onSel={(id) => setSelId(id === selId ? null : id)} lecture={lecture} onRelire={() => relire(true)} />
      )}
    </div>
  )
}

/* ------------------------------------------------------------------ classeur */

function Classeur({ r, lang, q, onQ, phase, onPhase, poste, onPoste, domaine, onDomaine, brouillons, onBrouillons, selId, onSel, lecture, onRelire }: {
  r: MrReferentiel; lang: Lang
  q: string; onQ: (s: string) => void; phase: string; onPhase: (p: string) => void; poste: string; onPoste: (p: string) => void
  domaine: string; onDomaine: (d: string) => void; brouillons: boolean; onBrouillons: (b: boolean) => void
  selId: string | null; onSel: (id: string) => void; lecture: boolean; onRelire: () => void
}) {
  const fo = useMemo(() => new Map(r.formations.map((f) => [f.code, f])), [r])
  const comp = useMemo(() => new Map(r.competences.map((c) => [c.code, c])), [r])
  const postes = useMemo(() => new Map(r.postes.map((p) => [p.code, p])), [r])
  const phases = useMemo(() => new Map(r.phases.map((p) => [p.cle, p])), [r])
  const souscats = useMemo(() => new Map(r.domaines.flatMap((d) => d.souscats.map((sc) => [sc.cle, { sc, d }] as const))), [r])
  const ordrePhases = [...PHASES_ORDRE.filter((k) => phases.has(k)), ...r.phases.map((p) => p.cle).filter((k) => !PHASES_ORDRE.includes(k))]
  const nomPhase = (k: string) => { const p = phases.get(k); return p ? txt(p, lang) : k }
  const nomFo = (c: string) => { const f = fo.get(c); return f ? txt(f, lang) : c }
  const nomComp = (c: string) => { const x = comp.get(c); return x ? txt(x, lang) : c }
  const nomPoste = (c: string) => { const p = postes.get(c); return p ? txt(p, lang) : c }
  const domaineDe = (s: MrStandard) => souscats.get(s.souscat)?.d.code ?? ''
  const nbBrouillons = r.standards.filter((s) => s.statut === 'brouillon').length

  const qn = sansAccent(q.trim())
  const correspond = (s: MrStandard) => {
    if (!qn) return true
    const sc = souscats.get(s.souscat)?.sc
    const h = [s.code, s.fr, s.nl ?? '', sc?.fr ?? '', sc?.nl ?? '', ...s.competences, ...s.competences.map(nomComp), ...s.formations, ...s.formations.map(nomFo), ...s.checklists].join(' ')
    return sansAccent(h).includes(qn)
  }
  /** Tous les filtres sauf celui qu'on compte (phase ou domaine). */
  const garde = (s: MrStandard, sauf: '' | 'phase' | 'domaine' = '') =>
    (brouillons || s.statut !== 'brouillon') && (!poste || s.postes.includes(poste)) && correspond(s)
    && (sauf === 'phase' || !phase || s.phases.includes(phase)) && (sauf === 'domaine' || !domaine || domaineDe(s) === domaine)
  const filtre = !!(qn || phase || poste)
  const visibles = r.standards.filter((s) => garde(s))
  const sansSouscat = visibles.filter((s) => !souscats.has(s.souscat))

  const domainesVus = r.domaines.filter((d) => !domaine || d.code === domaine)
  const stats = (codeDom: string) => {
    const d = r.domaines.find((x) => x.code === codeDom)
    const st = r.standards.filter((s) => domaineDe(s) === codeDom)
    const f = new Set([...(d?.souscats ?? []).flatMap((sc) => sc.formations), ...st.flatMap((s) => s.formations)])
    const c = new Set([...(d?.souscats ?? []).flatMap((sc) => sc.competences), ...st.flatMap((s) => s.competences)])
    return { standards: r.standards.filter((s) => domaineDe(s) === codeDom && garde(s, 'domaine')).length, formations: f.size, competences: c.size }
  }
  const tousStats = { standards: r.standards.filter((s) => garde(s, 'domaine')).length, formations: r.formations.length, competences: r.competences.length }

  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 12, minWidth: 0 }}>
      {r.perime && (
        <div style={{ background: '#FBF1E1', color: AMBRE, borderRadius: 10, padding: '8px 12px', fontSize: 13, display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap' }}>
          <span style={{ flex: '1 1 300px', minWidth: 0 }}>⚠ Cockpit injoignable — copie{r.lu ? ` du ${dateHeure(r.lu)}` : ' gardée'}. <span style={{ color: SEC }}>{r.erreur}</span></span>
          <button style={{ ...btnS, background: '#fff' }} onClick={onRelire} disabled={lecture}>{lecture ? 'Lecture…' : '↻ Réessayer'}</button>
        </div>
      )}

      <div className="crm-mr-filtres" style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
        <input value={q} onChange={(e) => onQ(e.target.value)} placeholder="Rechercher un standard, un code…" style={{ ...champ, width: 300, maxWidth: '100%' }} />
        <div style={{ display: 'flex', gap: 5, flexWrap: 'wrap' }}>
          <button style={puce(!phase)} onClick={() => onPhase('')}>Toutes les phases</button>
          {ordrePhases.map((k) => {
            const n = r.standards.filter((s) => s.phases.includes(k) && garde(s, 'phase')).length
            return <button key={k} style={puce(phase === k)} onClick={() => onPhase(phase === k ? '' : k)}>{nomPhase(k)}<span style={compte(phase === k)}>{n}</span></button>
          })}
        </div>
        <select value={poste} onChange={(e) => onPoste(e.target.value)} style={{ ...champ, width: 250, maxWidth: '100%' }} title="Les standards d'un poste">
          <option value="">Tous les postes</option>
          {r.postes.map((p) => <option key={p.code} value={p.code}>{p.code} · {txt(p, lang)}</option>)}
        </select>
        {nbBrouillons > 0 && (
          <button style={puce(brouillons)} onClick={() => onBrouillons(!brouillons)} title="Les standards encore en brouillon dans le Cockpit">Brouillons<span style={compte(brouillons)}>{nbBrouillons}</span></button>
        )}
      </div>

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(168px, 1fr))', gap: 8 }}>
        <CarteDomaine code="" nom="Tous les domaines" sous={`${r.domaines.length} domaines`} st={tousStats} on={!domaine} terne={false} onClick={() => onDomaine('')} />
        {r.domaines.map((d) => {
          const st = stats(d.code)
          return <CarteDomaine key={d.code} code={d.code} nom={txt(d, lang)} sous={`${d.code} · ${d.souscats.length} sous-cat.`} st={st} on={domaine === d.code}
            terne={filtre && st.standards === 0} onClick={() => onDomaine(domaine === d.code ? '' : d.code)} />
        })}
      </div>

      {filtre && !visibles.length && <div style={{ color: MUT, fontSize: 13.5, padding: '6px 2px' }}>Aucun standard ne correspond.</div>}

      {domainesVus.map((d) => {
        const scs = d.souscats.map((sc) => ({ sc, l: visibles.filter((s) => s.souscat === sc.cle) })).filter((x) => !filtre || x.l.length)
        if (!scs.length) return null
        const n = scs.reduce((a, x) => a + x.l.length, 0)
        return (
          <section key={d.code} style={{ ...carte, padding: '14px 16px 6px', minWidth: 0 }}>
            <div style={{ display: 'flex', alignItems: 'baseline', gap: 10, flexWrap: 'wrap', marginBottom: 4 }}>
              <h3 style={{ margin: 0, fontSize: 17, fontWeight: 600, letterSpacing: '-.01em' }}><span style={{ color: MUT, fontWeight: 500 }}>{d.code}</span> {txt(d, lang)}</h3>
              <span style={{ fontSize: 12.5, color: MUT }}>{d.souscats.length} sous-catégories · {n} standard{n > 1 ? 's' : ''}</span>
            </div>
            {n > 0 && <TeteColonnes />}
            {scs.map(({ sc, l }) => {
              const caches = !brouillons ? r.standards.filter((s) => s.souscat === sc.cle && s.statut === 'brouillon').length : 0
              const ref2 = [sc.formations.length ? `Formations ${sc.formations.join(' · ')}` : '', sc.competences.length ? `Compétences ${sc.competences.join(' · ')}` : '', sc.checklists.length ? `Contrôles ${sc.checklists.join(' · ')}` : ''].filter(Boolean).join('  ·  ')
              return (
                <div key={sc.cle} style={{ borderTop: `1px solid ${FILET}`, padding: '10px 0 6px' }}>
                  <div style={{ display: 'flex', alignItems: 'baseline', gap: 10, minWidth: 0 }}>
                    <span style={{ ...codeTxt, width: 44, flex: '0 0 44px', color: MUT }}>{sc.cle}</span>
                    <span style={{ flex: 1, minWidth: 0, fontSize: 14, fontWeight: 600, color: sansNl(sc, lang) ? SEC : '#1C1A17' }} title={[sc.description, sansNl(sc, lang) ? 'Pas encore de version néerlandaise' : ''].filter(Boolean).join(' — ')}>{txt(sc, lang)}</span>
                    {!l.length && (
                      <span style={{ width: 116, flex: '0 0 116px', display: 'flex', justifyContent: 'flex-end' }}>
                        <span style={{ ...badge('#FBEFD9', AMBRE, 116), fontWeight: 500 }} title={`Aucun standard n'est classé dans cette sous-catégorie : à écrire ou à classer dans le Cockpit${caches ? ` (${caches} brouillon${caches > 1 ? 's' : ''} masqué${caches > 1 ? 's' : ''})` : ''}`}>{caches ? `${caches} brouillon${caches > 1 ? 's' : ''}` : 'Aucun standard'}</span>
                      </span>
                    )}
                  </div>
                  {ref2 && <div className="crm-mr-ind" style={{ fontSize: 11.5, color: MUT, margin: '2px 0 4px 54px', lineHeight: 1.45, overflowWrap: 'anywhere' }}>{ref2}</div>}
                  {l.map((s) => <LigneStandard key={s.id} s={s} r={r} lang={lang} ouvert={selId === s.id} onSel={() => onSel(s.id)} ordrePhases={ordrePhases}
                    nomPhase={nomPhase} nomFo={nomFo} nomComp={nomComp} nomPoste={nomPoste} souscat={`${sc.cle} · ${txt(sc, lang)}`} />)}
                </div>
              )
            })}
          </section>
        )
      })}

      {sansSouscat.length > 0 && !domaine && (
        <section style={{ ...carte, padding: '14px 16px 6px' }}>
          <h3 style={{ margin: '0 0 4px', fontSize: 17, fontWeight: 600 }}>Sans sous-catégorie</h3>
          <TeteColonnes />
          <div style={{ borderTop: `1px solid ${FILET}`, padding: '6px 0' }}>
            {sansSouscat.map((s) => <LigneStandard key={s.id} s={s} r={r} lang={lang} ouvert={selId === s.id} onSel={() => onSel(s.id)} ordrePhases={ordrePhases}
              nomPhase={nomPhase} nomFo={nomFo} nomComp={nomComp} nomPoste={nomPoste} souscat={s.souscat ? `${s.souscat} (inconnue)` : 'à classer'} />)}
          </div>
        </section>
      )}

      {!filtre && !domaine && <Manques r={r} nomComp={nomComp} />}
    </div>
  )
}

function CarteDomaine({ code, nom, sous, st, on, terne, onClick }: {
  code: string; nom: string; sous: string; st: { standards: number; formations: number; competences: number }; on: boolean; terne: boolean; onClick: () => void
}) {
  const chiffre = (n: number, l: string) => (
    <span style={{ flex: '1 1 0', minWidth: 0, background: on ? '#fff' : '#FBF9F5', borderRadius: 8, padding: '4px 0', textAlign: 'center' }}>
      <span style={{ display: 'block', fontSize: 15, fontWeight: 600, fontVariantNumeric: 'tabular-nums', color: '#1C1A17' }}>{n}</span>
      <span style={{ display: 'block', fontSize: 10, color: MUT, letterSpacing: '.04em' }}>{l}</span>
    </span>
  )
  return (
    <button onClick={onClick} data-domaine={code || 'tous'}
      style={{ textAlign: 'left', border: `1px solid ${on ? ACCENT : FILET}`, background: on ? '#FBF6F7' : '#fff', borderRadius: 12, padding: '10px 10px 9px', cursor: 'pointer', fontFamily: 'inherit', color: '#1C1A17', opacity: terne ? 0.45 : 1, display: 'flex', flexDirection: 'column', gap: 4, minWidth: 0 }}>
      <span style={{ fontSize: 10.5, fontWeight: 600, letterSpacing: '.06em', textTransform: 'uppercase', color: on ? ACCENT : MUT }}>{sous}</span>
      <span style={{ fontSize: 14, fontWeight: 600, lineHeight: 1.25, minHeight: 35 }}>{nom}</span>
      <span style={{ display: 'flex', gap: 5 }}>{chiffre(st.standards, 'standards')}{chiffre(st.formations, 'FO')}{chiffre(st.competences, 'comp.')}</span>
    </button>
  )
}

/** Largeurs FIXES des colonnes d'une ligne de standard (en-têtes et lignes). */
const W = { code: 112, statut: 88, phase: 36, phases: 4 * 36 + 3 * 3, postes: 84, comp: 150, fo: 84, lien: 76 }

/** Libellés des colonnes (bureau) : les mêmes largeurs que LigneStandard. */
function TeteColonnes() {
  const t: React.CSSProperties = { ...titreSec, fontSize: 10 }
  return (
    <div className="crm-mr-tete" style={{ display: 'flex', gap: 10, padding: '6px 6px 4px 54px' }}>
      <span style={{ ...t, width: W.code, flex: `0 0 ${W.code}px` }}>Code</span>
      <span style={{ ...t, flex: '1 1 180px' }}>Standard</span>
      <span style={{ ...t, width: W.statut, flex: `0 0 ${W.statut}px` }}>Statut</span>
      <span style={{ ...t, width: W.phases, flex: `0 0 ${W.phases}px` }}>Phases</span>
      <span style={{ ...t, width: W.postes, flex: `0 0 ${W.postes}px` }}>Postes</span>
      <span style={{ ...t, width: W.comp, flex: `0 0 ${W.comp}px` }}>Compétences</span>
      <span style={{ ...t, width: W.fo, flex: `0 0 ${W.fo}px` }}>Formations</span>
      <span style={{ width: W.lien, flex: `0 0 ${W.lien}px` }} />
    </div>
  )
}

function LigneStandard({ s, r, lang, ouvert, onSel, ordrePhases, nomPhase, nomFo, nomComp, nomPoste, souscat }: {
  s: MrStandard; r: MrReferentiel; lang: Lang; ouvert: boolean; onSel: () => void; ordrePhases: string[]
  nomPhase: (k: string) => string; nomFo: (c: string) => string; nomComp: (c: string) => string; nomPoste: (c: string) => string; souscat: string
}) {
  const lien = lienCockpit(r, s.lien)
  const autre = lang === 'nl' ? s.fr : s.nl
  const panel = (c: string) => r.competences.find((x) => x.code === c)?.panel ?? null
  return (
    <div id={`mr-std-${s.id}`} className="crm-mr-std" style={{ borderRadius: 8, background: ouvert ? '#F6EDEE' : 'transparent', margin: '1px 0' }}>
      <div className="crm-mr-l" onClick={onSel} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '6px 6px 6px 54px', cursor: 'pointer', minWidth: 0 }}>
        <span className="crm-mr-code" style={{ ...codeTxt, width: W.code, flex: `0 0 ${W.code}px` }} title={s.code}>{s.code}</span>
        <span className="crm-mr-titre" style={{ flex: '1 1 180px', minWidth: 0, fontSize: 13, lineHeight: 1.3, fontWeight: ouvert ? 600 : 500, color: sansNl(s, lang) ? SEC : '#1C1A17', overflowWrap: 'anywhere' }}
          title={sansNl(s, lang) ? `${s.fr} — pas encore de version néerlandaise` : undefined}>{txt(s, lang)}</span>
        <span className="crm-mr-statut" style={{ width: W.statut, flex: `0 0 ${W.statut}px`, display: 'flex' }}><Statut s={s} /></span>
        <span className="crm-mr-b" style={{ display: 'flex', gap: 10, alignItems: 'center', flex: '0 0 auto' }}>
          <span style={{ width: W.phases, flex: `0 0 ${W.phases}px`, display: 'flex', gap: 3 }} title={s.phases.length ? s.phases.map(nomPhase).join(' · ') : 'Aucune phase'}>
            {ordrePhases.slice(0, 4).map((k) => {
              const st = PHASE_STYLE[k] ?? { bg: '#EDE7DE', fg: SEC, fr: k.slice(0, 4), nl: k.slice(0, 4) }
              return s.phases.includes(k) ? <span key={k} style={{ ...badge(st.bg, st.fg, W.phase), padding: 0 }}>{st[lang]}</span> : <span key={k} style={{ width: W.phase, flex: `0 0 ${W.phase}px` }} />
            })}
          </span>
          <span style={{ ...codeTxt, width: W.postes, flex: `0 0 ${W.postes}px`, fontWeight: 500 }} title={s.postes.map((p) => `${p} · ${nomPoste(p)}`).join('\n') || 'Aucun poste'}>{s.postes.join(' · ') || '—'}</span>
          <span style={{ width: W.comp, flex: `0 0 ${W.comp}px`, display: 'flex', flexDirection: 'column', minWidth: 0 }} title={s.competences.map((c) => `${c} · ${nomComp(c)}`).join('\n') || 'Aucune compétence reliée'}>
            {s.competences.length ? s.competences.map((c) => <span key={c} style={{ ...codeTxt, fontWeight: 500 }}>{c}</span>) : <span style={{ ...codeTxt, fontWeight: 500, color: AMBRE }}>aucune compétence</span>}
          </span>
          <span style={{ width: W.fo, flex: `0 0 ${W.fo}px`, display: 'flex', flexDirection: 'column', minWidth: 0 }} title={s.formations.map((c) => `${c} · ${nomFo(c)}`).join('\n') || 'Aucune formation'}>
            {s.formations.length ? s.formations.map((c) => <span key={c} style={{ ...codeTxt, fontWeight: 500 }}>{c}</span>) : <span style={{ ...codeTxt, fontWeight: 500 }}>—</span>}
          </span>
        </span>
        <span className="crm-mr-lien" style={{ width: W.lien, flex: `0 0 ${W.lien}px`, display: 'flex', justifyContent: 'flex-end' }}>
          <a href={lien} target="_blank" rel="noopener" onClick={(e) => e.stopPropagation()} style={{ ...btnS, padding: '3px 8px' }} title="Modifier dans le Cockpit (nouvel onglet)">Cockpit ↗</a>
        </span>
      </div>
      {ouvert && (
        <div className="crm-mr-detail" style={{ padding: '4px 12px 12px 54px', display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: '10px 18px', fontSize: 12.5 }}>
          <div>
            <div style={lbl}>Sous-catégorie</div>
            <div>{souscat}</div>
            {s.moment && <><div style={{ ...lbl, marginTop: 8 }}>Moment</div><div>{MOMENTS[s.moment] ?? s.moment}</div></>}
            {autre && <><div style={{ ...lbl, marginTop: 8 }}>{lang === 'nl' ? 'Français' : 'Néerlandais'}</div><div style={{ color: SEC }}>{autre}</div></>}
            <div style={{ ...lbl, marginTop: 8 }}>Postes</div>
            {s.postes.length ? s.postes.map((p) => <div key={p}><span style={{ ...codeTxt, display: 'inline-block', width: 34 }}>{p}</span>{nomPoste(p)}</div>) : <div style={{ color: MUT }}>—</div>}
          </div>
          <div>
            <div style={lbl}>Compétences</div>
            {s.competences.length ? s.competences.map((c) => {
              const p = panel(c)
              return (
                <div key={c} style={{ marginBottom: 3 }}>
                  <span style={codeTxt}>{c}</span> {nomComp(c)}
                  {p && (p.etat === 'valide' || p.etat === 'certain') && <div style={{ fontSize: 11.5, color: MUT }} title="La compétence du panel TF Buddy que coche « vu faire »">TF Buddy : {p.nom}</div>}
                  {p && p.etat === 'propose' && <div style={{ fontSize: 11.5, color: AMBRE }} title="Correspondance proposée, à trancher dans le Cockpit">TF Buddy : {p.nom} · à trancher</div>}
                </div>
              )
            }) : <div style={{ color: AMBRE }}>Aucune compétence reliée</div>}
          </div>
          <div>
            <div style={lbl}>Formations</div>
            {s.formations.length ? s.formations.map((c) => {
              const f = r.formations.find((x) => x.code === c)
              return <div key={c} style={{ marginBottom: 3 }}><span style={codeTxt}>{c}</span> {nomFo(c)}{f && (f.controleur || f.frequence) && <div style={{ fontSize: 11.5, color: MUT }}>{[f.controleur, f.frequence].filter(Boolean).join(' · ')}</div>}</div>
            }) : <div style={{ color: MUT }}>—</div>}
            {s.checklists.length > 0 && <><div style={{ ...lbl, marginTop: 8 }}>Contrôles</div><div>{s.checklists.join(' · ')}</div></>}
          </div>
          <div style={{ display: 'flex', alignItems: 'flex-start' }}>
            <a href={lien} target="_blank" rel="noopener" style={btnG}>Modifier dans le Cockpit ↗</a>
          </div>
        </div>
      )}
    </div>
  )
}

/** Ce qui manque au référentiel (calculé par le Cockpit) : à compléter là-bas. */
function Manques({ r, nomComp }: { r: MrReferentiel; nomComp: (c: string) => string }) {
  const m = r.manques
  const nomStd = (id: string) => { const s = r.standards.find((x) => x.id === id); return s ? `${s.code} · ${s.fr}` : id }
  const bloc = (titre: string, codes: string[], nom: (c: string) => string) => codes.length > 0 && (
    <div style={{ minWidth: 0 }}>
      <div style={{ fontSize: 12.5, fontWeight: 600, color: AMBRE, marginBottom: 6 }}>{codes.length} {titre}</div>
      <div style={{ display: 'flex', gap: 4, flexWrap: 'wrap' }}>
        {codes.map((c) => <span key={c} style={{ ...badge('#EDE7DE', SEC), fontWeight: 500 }} title={nom(c)}>{c}</span>)}
      </div>
    </div>
  )
  if (!m.competencesSansStandard.length && !m.standardsSansCompetence.length && !m.standardsSansSouscat.length) return null
  return (
    <section style={{ ...carte, padding: '14px 16px', display: 'flex', flexDirection: 'column', gap: 12 }}>
      <h3 style={{ margin: 0, fontSize: 15, fontWeight: 600 }} title="Calculé par le Cockpit : à compléter dans le Cockpit › Formation">À compléter dans le Cockpit</h3>
      {bloc('compétences sans standard', m.competencesSansStandard, nomComp)}
      {bloc('standards sans compétence', m.standardsSansCompetence, nomStd)}
      {bloc('standards sans sous-catégorie', m.standardsSansSouscat, nomStd)}
    </section>
  )
}

/* ------------------------------------------------------------------ tablettes (inchangé) */

/** L'onglet Tablettes lit les magasins et leur PIN (GET /manuel), comme avant. */
function TablettesOnglet({ onFlash }: { onFlash: (ok: boolean, msg: string) => void }) {
  const [vue, setVue] = useState<MoVue | null>(null)
  const [erreur, setErreur] = useState('')
  const lire = async () => { const r = await lireManuel(); if (r.d) { setVue(r.d); setErreur('') } else setErreur(r.erreur) }
  useEffect(() => { lire() }, [])
  if (erreur && !vue) return <div><p style={{ color: ACCENT, fontSize: 13.5 }}>⚠ Les tablettes n'ont pas pu être lues : {erreur}</p><button style={btnG} onClick={lire}>↻ Réessayer</button></div>
  if (!vue) return <div style={{ color: MUT, fontSize: 13.5 }}>Lecture des tablettes…</div>
  return <Tablettes vue={vue} onVue={setVue} onFlash={onFlash} />
}

function Tablettes({ vue, onVue, onFlash }: { vue: MoVue; onVue: (v: MoVue) => void; onFlash: (ok: boolean, msg: string) => void }) {
  const [nom, setNom] = useState('')
  const [boutiques, setBoutiques] = useState<{ id: number; nom: string; statut: string }[] | null>(null)
  const [store, setStore] = useState<number | null>(null)
  useEffect(() => { lireBoutiquesMo().then((r) => setBoutiques(r.d ? r.d.boutiques.filter((b) => b.statut !== 'Fermé') : [])) }, [])
  const url = useMemo(() => { try { return new URL('manuel/', window.location.href.split('#')[0]).href } catch { return vue.appUrl } }, [vue.appUrl])
  const poser = (m: MoMagasin[]) => onVue({ ...vue, magasins: m })
  async function creer() {
    const n = nom.trim()
    if (!n) return
    const r = await creerMagasinMo({ nom: n, storeId: store })
    if (!r.d) { onFlash(false, r.erreur); return }
    poser(r.d.magasins); setNom(''); setStore(null)
  }
  const copier = (m: MoMagasin) => {
    const t = `Manuel opératoire — ${m.nom}\n${url}\nCode PIN : ${m.pin}`
    navigator.clipboard?.writeText(t).then(() => onFlash(true, 'Adresse et PIN copiés.'), () => onFlash(false, 'Copie impossible.'))
  }
  const actifs = vue.magasins.filter((m) => !m.archive)
  const archives = vue.magasins.filter((m) => m.archive)
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 12, maxWidth: 1100 }}>
      <div style={{ ...carte, padding: '12px 14px', display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap' }}>
        <span style={{ fontSize: 13 }}>Adresse de l'app</span>
        <a href={url} target="_blank" rel="noopener" style={{ fontSize: 13, color: ACCENT, fontWeight: 500 }}>{url}</a>
        <span style={{ flex: 1 }} />
        <input value={nom} onChange={(e) => setNom(e.target.value)} placeholder="Nom du magasin (ex. L'Atelier By Corbais)" style={{ ...champ, width: 280 }}
          onKeyDown={(e) => { if (e.key === 'Enter') creer() }} />
        {boutiques && boutiques.length > 0 && (
          <select value={store ?? ''} onChange={(e) => { const id = e.target.value ? Number(e.target.value) : null; setStore(id); const b = boutiques.find((x) => x.id === id); if (b && !nom.trim()) setNom(b.nom) }} style={{ ...champ, width: 220 }} title="Boutique du Cockpit (facultatif)">
            <option value="">Boutique du Cockpit…</option>
            {boutiques.map((b) => <option key={b.id} value={b.id}>{b.nom}</option>)}
          </select>
        )}
        <button style={btnP} onClick={creer} disabled={!nom.trim()}>＋ Tablette de magasin</button>
      </div>
      {!actifs.length && <div style={{ color: MUT, fontSize: 13 }}>Aucune tablette de magasin.</div>}
      {actifs.map((m) => (
        <div key={m.id} style={{ ...carte, padding: '14px 16px', display: 'flex', gap: 18, alignItems: 'flex-start', flexWrap: 'wrap' }}>
          <div style={{ flex: '1 1 220px', minWidth: 0 }}>
            <input defaultValue={m.nom} onBlur={async (e) => { const n = e.target.value.trim(); if (n && n !== m.nom) { const r = await majMagasinMo(m.id, { nom: n }); if (r.d) poser(r.d.magasins); else onFlash(false, r.erreur) } }}
              style={{ ...champ, fontSize: 16, fontWeight: 600, border: '1px solid transparent', padding: '2px 4px' }} />
            <div style={{ fontSize: 12, color: MUT, padding: '2px 4px' }}>Créée le {dateCourte(m.creeLe)} · {m.faitsAujourdhui} procédure(s) faite(s) aujourd'hui</div>
          </div>
          <div style={{ width: 170, flex: '0 0 170px' }}>
            <div style={lbl}>Code PIN</div>
            <div style={{ fontSize: 24, fontWeight: 600, letterSpacing: '.12em', fontVariantNumeric: 'tabular-nums' }}>{m.pin.replace(/(\d{3})(\d{3})/, '$1 $2')}</div>
            <div style={{ display: 'flex', gap: 6, marginTop: 6 }}>
              <button style={btnS} onClick={() => copier(m)}>⧉ Copier</button>
              <button style={btnS} onClick={async () => { if (!window.confirm(`Nouveau PIN pour « ${m.nom} » ? Les ${m.appareils.length} appareil(s) connecté(s) seront déconnectés.`)) return; const r = await nouveauPinMo(m.id); if (r.d) poser(r.d.magasins); else onFlash(false, r.erreur) }}>↻ Nouveau PIN</button>
            </div>
          </div>
          <div style={{ flex: '1 1 280px', minWidth: 0 }}>
            <div style={lbl}>Appareils connectés · {m.appareils.length}</div>
            {m.appareils.length ? m.appareils.map((a) => (
              <div key={a.id} style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 12.5, padding: '4px 0', borderTop: `1px solid ${LIGNE}` }}>
                <span style={{ width: 110, flex: '0 0 110px', fontWeight: 500 }}>{a.appareil}</span>
                <span style={{ flex: 1, color: MUT }}>depuis le {dateCourte(a.depuis)}{a.vu ? ` · vu à ${heureCourte(a.vu)}` : ''}</span>
                <button style={btnS} onClick={async () => { const r = await deconnecterAppareilMo(a.id); if (r.d) poser(r.d.magasins); else onFlash(false, r.erreur) }}>Déconnecter</button>
              </div>
            )) : <div style={{ fontSize: 12.5, color: MUT }} title="Saisir le code PIN sur la tablette du magasin, à l'adresse de l'app">Aucun.</div>}
          </div>
          <button style={btnS} onClick={async () => { if (!window.confirm(`Archiver « ${m.nom} » ? Sa tablette est déconnectée.`)) return; const r = await majMagasinMo(m.id, { archive: true }); if (r.d) poser(r.d.magasins); else onFlash(false, r.erreur) }}>Archiver</button>
        </div>
      ))}
      {archives.length > 0 && (
        <div style={{ fontSize: 12.5, color: MUT }}>Archivées : {archives.map((m) => (
          <button key={m.id} style={{ ...btnS, marginLeft: 6 }} onClick={async () => { const r = await majMagasinMo(m.id, { archive: false }); if (r.d) poser(r.d.magasins); else onFlash(false, r.erreur) }} title="Réactiver (le PIN reste le même)">{m.nom} ↺</button>
        ))}</div>
      )}
    </div>
  )
}

