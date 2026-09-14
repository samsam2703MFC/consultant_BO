import { useEffect, useState } from 'react'
import { createPortal } from 'react-dom'
import type { Implantation } from './api'
import type { Candidate } from './data'
import { OPT, SECTIONS, exploitLibelles, pnlLabels, fmtE, SOURCE_LABEL, type Champ, type DossierCalc } from './implref'
import { useAnnexes } from './annexes'

/* Dossier d'implantation — le document complet d'un emplacement, en A4.
 *
 * Deux règles ont dicté la forme :
 *  · RIEN ne se saisit ici. Chaque montant est relu de l'écran (mêmes SECTIONS,
 *    mêmes formules, même objet `c`) — le papier ne peut donc pas contredire
 *    le CRM, et un champ ajouté à l'écran apparaît d'office dans le document.
 *  · Un trou reste un trou : une valeur absente s'écrit « non renseigné » en
 *    gris plutôt que d'être remplacée par un zéro. Un dossier incomplet doit
 *    se voir, surtout quand il part chez un banquier.
 *
 * L'enregistrement PDF passe par la boîte d'impression du navigateur
 * (destination « Enregistrer au format PDF ») : le texte reste du texte —
 * sélectionnable, cherchable, net à l'impression — là où une conversion en
 * image donnerait une page floue et deux mégaoctets.
 *
 * Les ANNEXES (devis PDF joints au dossier) sont l'exception assumée : elles
 * sont rasterisées par pdf.js (`annexes.ts`) et s'impriment à la suite, pour
 * que le banquier reçoive un seul fichier — dossier + pièces. */

const ACCENT = '#8D1D2C'
const APRICOT = '#E38A3C'
const INK = '#232220'
const MUTED = '#8A847C'
const FAINT = '#B8B2A8'
const RULE = '#EFEAE2'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

const NP = 6   // pages du dossier proprement dit (hors annexes)
/** Une ligne du compte d'exploitation imprimé : libellé, sous-texte, % du CA, € / an, options. */
type LignePdf = [string, string, string, number, { fort?: boolean; neg?: boolean; couleur?: string; retrait?: boolean }]

const num = (x: unknown) => { const n = Number(x); return isFinite(n) ? n : 0 }
const nf = (n: number, dec = 0) => new Intl.NumberFormat('fr-BE', { minimumFractionDigits: dec, maximumFractionDigits: dec }).format(n)
const pct1 = (n: number) => nf(n, 1) + ' %'
/** Montant : à l'euro près, sauf s'il porte des centimes (un ticket moyen à
 *  9,80 € arrondi à 10 € fausserait le plan de CA qui en découle). */
const euro = (n: number) => (Number.isInteger(n) ? fmtE(n) : nf(n, 2) + ' €')
const dateFr = (v: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(v); return m ? `${m[3]}/${m[2]}/${m[1]}` : v }

/** Valeur manquante — jamais un zéro déguisé. */
const Vide = () => <span style={{ color: FAINT, fontStyle: 'italic', fontWeight: 400 }}>non renseigné</span>

/* — briques de mise en page — */
const H2 = ({ children }: { children: React.ReactNode }) => (
  <h2 style={{ fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: ACCENT, fontWeight: 700, margin: '0 0 10px', borderBottom: `1px solid ${RULE}`, paddingBottom: 6 }}>{children}</h2>
)
const H3 = ({ children }: { children: React.ReactNode }) => (
  <h3 style={{ fontSize: '12.5px', fontWeight: 700, color: INK, margin: '11px 0 6px' }}>{children}</h3>
)

/** Ligne libellé / valeur — la valeur dans SA colonne, alignée d'une ligne à l'autre. */
const Ligne = ({ lib, sub, val, fort, couleur, neg }: { lib: string; sub?: string; val: React.ReactNode; fort?: boolean; couleur?: string; neg?: boolean }) => (
  <div style={{ display: 'flex', alignItems: 'baseline', gap: 12, padding: fort ? '6px 0' : '3.5px 0', borderBottom: `1px solid ${fort ? RULE : '#F7F4EE'}` }}>
    <span style={{ flex: 1, minWidth: 0 }}>
      <span style={{ fontSize: fort ? '11.5px' : '11px', fontWeight: fort ? 700 : 500, color: couleur ?? INK }}>{lib}</span>
      {sub && <span style={{ display: 'block', fontSize: '9px', color: FAINT, lineHeight: 1.25 }}>{sub}</span>}
    </span>
    <span style={{ flex: '0 0 auto', width: 132, textAlign: 'right', fontSize: fort ? '12px' : '11px', fontWeight: 700, color: couleur ?? INK, fontVariantNumeric: 'tabular-nums' }}>{neg ? <>&minus;&nbsp;{val}</> : val}</span>
  </div>
)

function Page({ n, np = NP, titre, nom, flow, annexe, children }: { n: number; np?: number; titre: string; nom: string; flow?: boolean; annexe?: boolean; children: React.ReactNode }) {
  return (
    <section className={'dos-page' + (flow ? ' dos-page--flow' : '') + (annexe ? ' dos-page--annexe' : '')}>
      <div style={{ flex: 1, minHeight: 0, display: annexe ? 'flex' : undefined, flexDirection: annexe ? 'column' : undefined }}>
        {n > 1 && (
          <div style={{ display: 'flex', alignItems: 'baseline', gap: 10, borderBottom: `2px solid ${INK}`, paddingBottom: 7, marginBottom: 16 }}>
            <img src="img/logo.png" alt="" style={{ height: 13, width: 'auto', flex: '0 0 auto' }} />
            <span style={{ marginLeft: 'auto', minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', fontSize: '9.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: MUTED, fontWeight: 600 }}>{titre}</span>
          </div>
        )}
        {annexe ? <div style={{ flex: 1, minHeight: 0, position: 'relative' }}>{children}</div> : children}
      </div>
      <div style={{ display: 'flex', gap: 12, borderTop: `1px solid ${RULE}`, paddingTop: 6, marginTop: 14, fontSize: '8.5px', color: FAINT }}>
        <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>L'Atelier By — Dossier d'implantation · {nom}</span>
        <span style={{ flex: '0 0 auto' }}>{n} / {np}</span>
      </div>
    </section>
  )
}


export default function DossierImpl({ d, c, candidats, stages, editePar, onClose }: {
  d: Implantation; c: DossierCalc; candidats: Candidate[]; stages: string[]; editePar: string; onClose: () => void
}) {
  const [imprime, setImprime] = useState(false)
  // Le fond de l'application ne doit pas défiler derrière l'aperçu, et
  // `dos-open` éteint à l'impression les blocs .crm-print des autres écrans.
  useEffect(() => {
    document.body.classList.add('dos-open')
    const esc = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose() }
    window.addEventListener('keydown', esc)
    return () => { document.body.classList.remove('dos-open'); window.removeEventListener('keydown', esc) }
  }, [onClose])

  const v = d.v
  const eff = (k: string) => num(d.reseau.ref[k])
  const plafond = eff('plafond_endettement')
  const nom = String(v.nom || v.ville || v.code || 'Implantation')
  const statut = String(v.statut ?? '')

  /* Même rattachement qu'à l'écran (par ville) : le papier et la fiche ne
     peuvent pas désigner des candidats différents. */
  const ville = String(v.ville ?? '').trim().toLowerCase()
  const lies = ville ? candidats.filter((cd) => (cd.zone || '').trim().toLowerCase().startsWith(ville)) : []

  /** Rend un champ du référentiel de saisie exactement comme l'écran le lit. */
  const valeur = (ch: Champ): React.ReactNode => {
    const [col, , type, unit] = ch
    if (type === 'calc') {
      if (col === 'surface_labo_m2') return nf(c.labo) + ' m²'
      if (col === 'ca_mensuel_plan') return fmtE(c.caM)
      return <Vide />
    }
    const raw = v[col]
    if (type === 'bool') return raw ? 'Oui' : 'Non'
    if (raw === null || raw === undefined || String(raw).trim() === '') return <Vide />
    const s = String(raw)
    if (type === 'select') return OPT[s] ?? s
    if (type === 'date') return dateFr(s)
    if (type === 'money') return euro(num(raw))
    if (type === 'pct') return nf(num(raw), 1) + ' %'
    if (type === 'num') return nf(num(raw), Number.isInteger(num(raw)) ? 0 : 1) + (unit ? ' ' + unit : '')
    return s
  }

  const finLbl: Record<string, string> = { credit: 'Crédit', leasing: 'Leasing', garantie: 'Garantie locative', ligne_credit: 'Ligne de crédit', pret_marque: 'Prêt de la marque' }
  const corpsLbl: Record<string, string> = Object.fromEntries(d.reseau.fournisseurs.map((f) => [f.corps, f.libelle]))
  // Tout le chiffrage vient de `c` (calculerDossier) — le même objet que l'écran.
  const caA = c.caA
  const partCA = (x: number) => (caA > 0 ? pct1(Math.abs(x) / caA * 100) : '—')
  const nbPostesAff = c.postes.filter((x) => x.ovr && !x.exclu).length

  /* Annexes : les PDF joints, rendus page à page. Le dossier compte une page
     de plus (le sommaire des annexes) dès qu'il y a une pièce. */
  const files = d.files ?? []
  const ax = useAnnexes(files)
  const np = NP + (files.length ? 1 : 0)
  const posteLbl: Record<string, string> = Object.fromEntries([
    ...c.postes.map((x) => ['poste:' + x.p.code, x.p.libelle]),
    ...exploitLibelles(d.reseau.pnl).map(([k, lib]) => ['exploit:' + k, lib]),
  ])
  /** Ce qu'une pièce documente : le poste, son fournisseur et le n° du devis. */
  const pieceTitre = (f: { key: string }) => {
    const o = f.key ? d.overrides?.[f.key] : undefined
    return { poste: f.key ? (posteLbl[f.key] ?? f.key) : 'Pièce du dossier', fournisseur: o?.fournisseur ?? '', devisNo: o?.devisNo ?? '', source: o ? SOURCE_LABEL[o.source] : '' }
  }

  const groupesRef: [string, [string, string, string][]][] = [
    ['Conditions de financement', [['credit_taux', 'Taux du crédit', '% / an'], ['credit_duree_mois', 'Durée du crédit', 'mois'], ['leasing_taux', 'Taux du leasing', '% / an'], ['leasing_duree_mois', 'Durée du leasing', 'mois'], ['apport_credit_pct', 'Quotité d’apport — crédit', '%'], ['apport_leasing_pct', 'Quotité d’apport — leasing', '%'], ['pret_marque_pct', 'Prêt de la marque', '% invest.'], ['pret_marque_taux', 'Taux du prêt de la marque', '% / an'], ['pret_marque_duree_mois', 'Durée du prêt de la marque', 'mois'], ['ligne_credit_pct', 'Ligne de crédit opérationnelle', '% du CA'], ['provision_pct', 'Provision pour imprévus', '% budget'], ['plafond_endettement', 'Plafond d’endettement', '%']]],
  ]

  const enregistrer = () => {
    // window.print() bloque le fil tant que la boîte est ouverte : on laisse
    // d'abord le navigateur peindre l'état « préparation ».
    setImprime(true)
    setTimeout(() => { window.print(); setTimeout(() => setImprime(false), 800) }, 120)
  }

  const kpi = (lib: string, val: React.ReactNode, sub: React.ReactNode) => (
    <div style={{ padding: '13px 15px', borderRight: `1px solid ${RULE}`, borderBottom: `1px solid ${RULE}`, boxSizing: 'border-box' }}>
      <div style={{ fontSize: '8.5px', letterSpacing: '.13em', textTransform: 'uppercase', color: MUTED, fontWeight: 700, marginBottom: 6 }}>{lib}</div>
      <div style={{ fontSize: '19px', fontWeight: 700, color: INK, letterSpacing: '-.02em', lineHeight: 1.1 }}>{val}</div>
      <div style={{ fontSize: '9px', color: FAINT, marginTop: 5, lineHeight: 1.4 }}>{sub}</div>
    </div>
  )

  return createPortal(
    <div className="dos-wrap">
      <div className="dos-bar">
        <span style={{ fontSize: '12.5px', fontWeight: 600, color: '#fff' }}>Dossier d'implantation — {nom}</span>
        <span style={{ fontSize: '11px', color: 'rgba(255,255,255,.6)' }}>
          {np} pages A4{files.length > 0 && <> + {ax.pret ? `${ax.pages.length} page${ax.pages.length > 1 ? 's' : ''} d'annexes` : ax.total === null ? 'annexes en cours de lecture…' : `annexes : ${ax.rendues}/${ax.total} pages rendues…`}</>}
        </span>
        <button onClick={enregistrer} disabled={imprime || !ax.pret} title={ax.pret ? undefined : 'Les annexes se préparent — un instant'} style={{ marginLeft: 'auto', display: 'inline-flex', alignItems: 'center', gap: 8, background: '#fff', color: ACCENT, border: 'none', borderRadius: 999, padding: '9px 20px', fontSize: '12.5px', fontWeight: 700, fontFamily: FONT, cursor: 'pointer', opacity: imprime ? 0.6 : 1 }}>
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3" /></svg>
          {imprime ? 'Préparation…' : ax.pret ? 'Enregistrer en PDF' : 'Annexes en préparation…'}
        </button>
        <button onClick={onClose} style={{ background: 'none', border: '1px solid rgba(255,255,255,.35)', color: '#fff', borderRadius: 999, padding: '9px 16px', fontSize: '12.5px', fontWeight: 600, fontFamily: FONT, cursor: 'pointer' }}>Fermer</button>
      </div>
      <div className="dos-hint">Dans la boîte d'impression, choisissez la destination <b>« Enregistrer au format PDF »</b> (ou « Microsoft Print to PDF »).</div>

      <div className="dos-doc" style={{ fontFamily: FONT, color: INK }}>

        {/* ————— 1 · Couverture + le dossier en un œil ————— */}
        <Page n={1} np={np} titre="" nom={nom}>
          <div style={{ display: 'flex', alignItems: 'flex-start', gap: 20, borderBottom: `2px solid ${INK}`, paddingBottom: 14, marginBottom: 26 }}>
            <img src="img/logo.png" alt="L'Atelier By" style={{ height: 30, width: 'auto', flex: '0 0 auto' }} />
            <div style={{ marginLeft: 'auto', textAlign: 'right', fontSize: '9.5px', color: MUTED, lineHeight: 1.7 }}>
              <div style={{ letterSpacing: '.14em', textTransform: 'uppercase', fontWeight: 700 }}>Dossier d'implantation</div>
              <div>Édité le {new Date().toLocaleDateString('fr-BE', { day: 'numeric', month: 'long', year: 'numeric' })}</div>
              {editePar && <div>par {editePar}</div>}
            </div>
          </div>

          <div style={{ fontSize: '9.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: FAINT, fontWeight: 700 }}>Emplacement</div>
          <h1 style={{ fontSize: '30px', fontWeight: 400, letterSpacing: '-.025em', margin: '5px 0 10px', lineHeight: 1.15 }}>{nom}</h1>
          <div style={{ fontSize: '12px', color: MUTED, lineHeight: 1.75 }}>
            {[String(v.adresse ?? '').trim(), [String(v.code_postal ?? '').trim(), String(v.ville ?? '').trim()].filter(Boolean).join(' '), OPT[String(v.pays ?? '')] ?? ''].filter(Boolean).join(', ') || <Vide />}
            {v.zone_type ? <> — {OPT[String(v.zone_type)] ?? String(v.zone_type)}</> : null}
            <div>
              {lies.length === 0
                ? <>Aucun candidat rattaché à ce jour.</>
                : <>Candidat{lies.length > 1 ? 's' : ''} rattaché{lies.length > 1 ? 's' : ''} : {lies.map((cd, i) => (
                    <span key={cd.name}>{i > 0 ? ' · ' : ''}<b style={{ color: INK }}>{cd.name}</b>{stages[cd.stageIdx] ? ` — étape ${cd.stageIdx + 1}/${stages.length} · ${stages[cd.stageIdx]}` : ''}{cd.closed ? ' (parcours arrêté)' : ''}</span>
                  ))}</>}
            </div>
          </div>

          <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr 1fr', border: `1px solid ${RULE}`, borderRight: 'none', borderBottom: 'none', margin: '22px 0 18px' }}>
            {kpi('Statut', statut ? <span style={{ display: 'inline-block', background: '#F1ECE4', color: statut === 'ouvert' ? '#1A6629' : INK, borderRadius: 999, padding: '3px 13px', fontSize: '14px' }}>{OPT[statut] ?? statut}</span> : <Vide />, statut === 'prospect' ? 'Aucun bail signé à ce jour.' : 'Statut du dossier d’implantation.')}
            {kpi('Surface', c.surface > 0 ? <>{nf(c.surface)} m²</> : <Vide />, 'Concept : 120 à 200 m² hors modules.')}
            {kpi('CA plan', c.caM > 0 ? <>{fmtE(c.caM)}<span style={{ fontSize: '11px', fontWeight: 500, color: MUTED }}> / mois</span></> : <Vide />, caA > 0 ? fmtE(caA) + ' / an' : 'Plan de CA non renseigné.')}
            {kpi('Budget reconstitué', c.budget > 0 ? fmtE(c.budget) : <Vide />, 'Somme des postes du dossier.')}
            {kpi('Apport exigé', c.apport > 0 ? fmtE(c.apport) : <Vide />, 'Part à financer sur fonds propres.')}
            {kpi('Endettement', <span style={{ color: c.endet > plafond ? ACCENT : '#1A6629' }}>{pct1(c.endet)}</span>, (
              <>
                <span style={{ display: 'block', height: 4, borderRadius: 3, background: RULE, overflow: 'hidden', margin: '2px 0 5px' }}>
                  <span style={{ display: 'block', width: Math.min(100, plafond > 0 ? c.endet / plafond * 100 : 0) + '%', height: '100%', background: c.endet > plafond ? ACCENT : '#1A6629' }} />
                </span>
                Plafond réseau : {nf(plafond, 0)} %
              </>
            ))}
          </div>

          <div style={{ borderLeft: `3px solid ${APRICOT}`, background: '#FBF8F3', padding: '11px 15px', fontSize: '10.5px', lineHeight: 1.65, color: '#5C5950' }}>
            <b style={{ color: INK }}>Comment lire ce dossier.</b> Les six chiffres ci-dessus sont <b>calculés</b> depuis les postes
            saisis dans les pages suivantes — ils ne se saisissent pas et ne peuvent donc pas les contredire. Un montant absent
            est écrit <i style={{ color: FAINT }}>non renseigné</i> plutôt que remplacé par zéro : un dossier incomplet doit se voir.
          </div>

          <div style={{ marginTop: 26 }}>
            <H2>Ce que contient ce dossier</H2>
            {([['Page 2 — Implantation', 'Identification, adresse et zone de chalandise, surfaces, bail et occupation, plan de CA'],
               ['Page 3 — Investissement', 'Le détail des postes, le budget reconstitué, le plan de financement'],
               ['Page 4 — Exploitation', 'Le compte d’exploitation prévisionnel, du CA au résultat'],
               ['Page 5 — Référentiel', 'Les normes du réseau appliquées à ce calcul'],
               ['Page 6 — Catalogue des postes', 'Le détail ligne à ligne de chaque poste du budget'],
               ...(files.length ? [['Page 7 — Annexes', `${files.length} pièce${files.length > 1 ? 's' : ''} jointe${files.length > 1 ? 's' : ''} — devis, factures, documents — reproduite${files.length > 1 ? 's' : ''} intégralement à la suite`] as const] : [])] as readonly (readonly [string, string])[]).map(([g, dsc]) => (
              <div key={g} style={{ display: 'flex', gap: 16, padding: '7px 0', borderBottom: `1px solid ${RULE}`, fontSize: '10.5px' }}>
                <span style={{ flex: '0 0 auto', width: 190, color: MUTED }}>{g}</span>
                <span style={{ flex: 1, minWidth: 0, color: INK }}>{dsc}</span>
              </div>
            ))}
          </div>
        </Page>

        {/* ————— 2 · Implantation ————— */}
        <Page n={2} np={np} titre="Implantation" nom={nom}>
          <H2>Implantation</H2>
          <p style={{ fontSize: '10px', color: MUTED, lineHeight: 1.6, margin: '0 0 4px', maxWidth: '92ch' }}>
            La fiche du dossier, telle qu'elle est saisie dans le CRM. Les surfaces et le plan de CA sont les deux sources
            du reste du document : tout le budget et tout le compte d'exploitation en découlent.
          </p>
          {SECTIONS.map((s) => (
            <div key={s.id} style={{ breakInside: 'avoid' }}>
              <H3>{s.titre}</H3>
              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', columnGap: 26 }}>
                {s.champs.map((ch) => <Ligne key={ch[0]} lib={ch[1]} val={valeur(ch)} />)}
              </div>
            </div>
          ))}
        </Page>

        {/* ————— 3 · Investissement ————— */}
        <Page n={3} np={np} titre="Investissement" nom={nom}>
          <H2>Investissement</H2>
          <p style={{ fontSize: '10px', color: MUTED, lineHeight: 1.6, margin: '0 0 4px', maxWidth: '92ch' }}>
            Chaque poste vaut la somme de ses lignes de catalogue (quantité × prix net). Les postes d'un module non activé
            dans le compteur de surfaces sont barrés : ils ne comptent pas dans ce dossier.
          </p>
          <H3>Détail des postes</H3>
          <div style={{ display: 'flex', gap: 10, fontSize: '8.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: FAINT, fontWeight: 700, paddingBottom: 4, borderBottom: `1px solid ${RULE}` }}>
            <span style={{ flex: 1 }}>Poste</span>
            <span style={{ flex: '0 0 auto', width: 80, textAlign: 'center' }}>Financement</span>
            <span style={{ flex: '0 0 auto', width: 84, textAlign: 'right' }}>Référentiel</span>
            <span style={{ flex: '0 0 auto', width: 84, textAlign: 'right' }}>Retenu</span>
            <span style={{ flex: '0 0 auto', width: 62, textAlign: 'right' }}>Source</span>
          </div>
          {c.postes.map(({ p, exclu, ref, retenu, ovr }) => {
            const isProv = p.code === 'provision'
            return (
              <div key={p.code} style={{ display: 'flex', alignItems: 'baseline', gap: 10, padding: '2px 0', borderBottom: '1px solid #F7F4EE', opacity: exclu ? 0.5 : 1 }}>
                <span style={{ flex: 1, minWidth: 0 }}>
                  <span style={{ fontSize: '11px', fontWeight: 600 }}>{p.libelle}</span>
                  <span style={{ display: 'block', fontSize: '9px', color: FAINT, lineHeight: 1.25, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                    {/* Le devis derrière le chiffre remplace « N lignes au catalogue » :
                        qui, quel numéro, et à quelle annexe le lire — sur UNE ligne,
                        la page 3 n'a pas de marge pour une deuxième. */}
                    {(() => {
                      const iAnn = files.findIndex((f) => f.key === 'poste:' + p.code)
                      const devis = ovr && !exclu ? [ovr.fournisseur, ovr.devisNo ? `${SOURCE_LABEL[ovr.source]} n° ${ovr.devisNo}` : '', iAnn >= 0 ? `annexe ${iAnn + 1}` : ''].filter(Boolean).join(' · ') : ''
                      if (devis) return <span style={{ color: MUTED }}>{devis}</span>
                      return isProv ? `provision pour imprévus — ${nf(eff('provision_pct'), 1)} % du budget` : `${p.lignes.length} ligne${p.lignes.length > 1 ? 's' : ''} au catalogue`
                    })()}
                    {exclu ? ' — module non activé' : ''}
                  </span>
                </span>
                <span style={{ flex: '0 0 auto', width: 80, textAlign: 'center', fontSize: '9px', color: MUTED }}>{finLbl[p.financement] ?? p.financement}</span>
                <span style={{ flex: '0 0 auto', width: 84, textAlign: 'right', fontSize: '10.5px', color: ovr ? FAINT : INK, fontWeight: ovr ? 400 : 700, fontVariantNumeric: 'tabular-nums', textDecoration: exclu ? 'line-through' : 'none' }}>{fmtE(ref)}</span>
                <span style={{ flex: '0 0 auto', width: 84, textAlign: 'right', fontSize: '11px', fontWeight: 700, fontVariantNumeric: 'tabular-nums', color: ovr ? ACCENT : INK, textDecoration: exclu ? 'line-through' : 'none' }}>{exclu ? '—' : fmtE(retenu)}</span>
                <span style={{ flex: '0 0 auto', width: 62, textAlign: 'right', fontSize: '9px', color: ovr ? ACCENT : FAINT }}>{exclu ? '' : ovr ? SOURCE_LABEL[ovr.source] : isProv ? 'calculée' : 'référentiel'}</span>
              </div>
            )
          })}
          <div style={{ display: 'flex', alignItems: 'baseline', gap: 10, padding: '9px 0 0' }}>
            <b style={{ flex: 1, fontSize: '12px' }}>Budget retenu (crédit + leasing, provision incluse)</b>
            <span style={{ flex: '0 0 auto', width: 84, textAlign: 'right', fontSize: '10.5px', color: FAINT, fontVariantNumeric: 'tabular-nums' }}>{fmtE(c.budgetRef)}</span>
            <span style={{ flex: '0 0 auto', width: 84, textAlign: 'right', fontSize: '13.5px', fontWeight: 700, color: ACCENT, fontVariantNumeric: 'tabular-nums' }}>{fmtE(c.budget)}</span>
            <span style={{ flex: '0 0 auto', width: 62 }} />
          </div>
          {nbPostesAff > 0 && (
            <div style={{ fontSize: '9.5px', color: MUTED, marginTop: 4 }}>
              {nbPostesAff} poste{nbPostesAff > 1 ? 's' : ''} sur devis ou facture : le budget retenu s'écarte du référentiel de <b style={{ color: c.budget - c.budgetRef < 0 ? '#1A6629' : ACCENT }}>{c.budget - c.budgetRef < 0 ? '−' : '+'} {fmtE(Math.abs(c.budget - c.budgetRef))}</b>. Apport exigé et endettement sont calculés sur le retenu.
            </div>
          )}

          <div style={{ marginTop: 20, breakInside: 'avoid' }}>
            <H3>Plan de financement</H3>
            <Ligne lib="Crédit bancaire" sub="postes financés par emprunt, provision incluse" val={fmtE(c.credit)} />
            <Ligne lib="Leasing matériel" sub="postes financés en leasing" val={fmtE(c.leasing)} />
            <Ligne lib="Apport exigé" sub={`quotités du réseau : ${nf(eff('apport_credit_pct'), 0)} % sur le crédit, ${nf(eff('apport_leasing_pct'), 0)} % sur le leasing`} val={fmtE(c.apport)} fort />
            <Ligne lib="Apport du candidat" sub="fonds propres annoncés" val={v.apport_candidat == null || String(v.apport_candidat) === '' ? <Vide /> : fmtE(num(v.apport_candidat))} />
            <Ligne lib="Prêt de la marque" sub="complément consenti par le réseau si l'apport ne couvre pas l'exigence" val={fmtE(c.pret)} />
            <Ligne lib="Charge mensuelle" sub="crédit + leasing + prêt de la marque" val={fmtE(c.charge)} fort />
            {/* Le dépassement se dit DANS la ligne, pas dans un encart : la page
                doit tenir sur une feuille même quand tout y est. */}
            <Ligne lib="Taux d’endettement (leasing exclu)"
              sub={c.endet > plafond ? `DÉPASSE le plafond réseau de ${nf(plafond, 0)} % — apport supérieur, budget revu ou dérogation écrite` : `plafond réseau : ${nf(plafond, 0)} %`}
              val={pct1(c.endet)} fort couleur={c.endet > plafond ? ACCENT : '#1A6629'} />
          </div>
        </Page>

        {/* ————— 4 · Exploitation ————— */}
        <Page n={4} np={np} titre="Exploitation" nom={nom}>
          <H2>Compte d'exploitation prévisionnel</H2>
          <p style={{ fontSize: '10px', color: MUTED, lineHeight: 1.6, margin: '0 0 4px', maxWidth: '92ch' }}>
            Les pourcentages viennent du référentiel réseau (page 5) et s'appliquent au CA annuel plan du dossier ;
            le loyer est celui du bail, la charge financière celle du plan de financement. Une ligne « réel du projet » remplace le % réseau quand un contrat ou un devis existe.
          </p>
          {caA <= 0 ? (
            <div style={{ marginTop: 12, borderLeft: `3px solid ${APRICOT}`, background: '#FBF8F3', padding: '11px 15px', fontSize: '10.5px', lineHeight: 1.65, color: '#5C5950' }}>
              Le <b>CA annuel plan</b> n'est pas renseigné (page 2, « Plan de CA ») : le compte d'exploitation ne peut pas être projeté.
            </div>
          ) : (
            <div style={{ marginTop: 10 }}>
              <div style={{ display: 'flex', gap: 12, fontSize: '8.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: FAINT, fontWeight: 700, paddingBottom: 5, borderBottom: `1px solid ${RULE}` }}>
                <span style={{ flex: 1 }}>Poste</span>
                <span style={{ flex: '0 0 auto', width: 62, textAlign: 'right' }}>% du CA</span>
                <span style={{ flex: '0 0 auto', width: 104, textAlign: 'right' }}>€ / an</span>
                <span style={{ flex: '0 0 auto', width: 88, textAlign: 'right' }}>€ / mois</span>
              </div>
              {([
                ['Chiffre d’affaires (plan)', 'CA annuel plan du dossier', '100 %', caA, { fort: true }],
                // La structure du référentiel : rubrique (total), ses postes en retrait, sous-totaux par formule.
                ...c.pnl.flatMap((it): LignePdf[] => it.kind === 'rubrique'
                  ? [[it.libelle, '', partCA(it.retenuAn), -it.retenuAn, { neg: true, fort: true }],
                     ...it.lignes.map((x): LignePdf => [x.lib,
                       x.poste.special === 'loyer'
                         ? (x.duBail ? 'bail du dossier (réel, pas un pourcentage)' : `bail non renseigné — estimation au % réseau (${nf(x.refPct, 1)} %)`)
                         : x.ovr ? `réel du projet (${SOURCE_LABEL[x.ovr.source]}) — référentiel : ${nf(x.refPct, 1)} % soit ${fmtE(x.refAn)}` : `${nf(x.refPct, 1)} % du CA — référentiel réseau${x.poste.pcmn ? ` · PCMN ${x.poste.pcmn}` : ''}`,
                       partCA(x.retenuAn), -x.retenuAn, { neg: true, retrait: true }])]
                  : [[it.libelle, it.formule, partCA(it.retenuAn), it.retenuAn, { fort: true, couleur: ACCENT }]]),
                [pnlLabels(d.reseau.pnl).ebitda, `chiffre d’affaires − toutes les rubriques — référentiel seul : ${partCA(c.ebitdaRef)}`, partCA(c.ebitda), c.ebitda, { fort: true, couleur: c.ebitda >= 0 ? '#1A6629' : ACCENT }],
                ['Charge financière', 'crédit + leasing + prêt de la marque', partCA(c.finA), -c.finA, { neg: true }],
                [pnlLabels(d.reseau.pnl).resultat, `${pnlLabels(d.reseau.pnl).ebitda} − charge financière`, partCA(c.resultat), c.resultat, { fort: true, couleur: c.resultat >= 0 ? '#1A6629' : ACCENT }],
              ] as LignePdf[]).map(([lib, sub, pc, an, o], i) => (
                <div key={i} style={{ display: 'flex', alignItems: 'baseline', gap: 12, padding: o.fort ? '5px 0' : '3px 0', paddingLeft: o.retrait ? 14 : 0, borderBottom: `1px solid ${o.fort ? RULE : '#F7F4EE'}` }}>
                  <span style={{ flex: 1, minWidth: 0 }}>
                    <span style={{ fontSize: o.fort ? '11px' : '10.5px', fontWeight: o.fort ? 700 : 500, color: o.couleur ?? INK }}>{lib}</span>
                    {sub && <span style={{ display: 'block', fontSize: '8.5px', color: FAINT, lineHeight: 1.2 }}>{sub}</span>}
                  </span>
                  <span style={{ flex: '0 0 auto', width: 62, textAlign: 'right', fontSize: '10px', color: MUTED, fontVariantNumeric: 'tabular-nums' }}>{pc}</span>
                  <span style={{ flex: '0 0 auto', width: 104, textAlign: 'right', fontSize: o.fort ? '12px' : '11px', fontWeight: 700, color: o.couleur ?? INK, fontVariantNumeric: 'tabular-nums' }}>{o.neg || an < 0 ? <>&minus;&nbsp;{fmtE(Math.abs(an))}</> : fmtE(Math.abs(an))}</span>
                  <span style={{ flex: '0 0 auto', width: 88, textAlign: 'right', fontSize: '10px', color: MUTED, fontVariantNumeric: 'tabular-nums' }}>{o.neg || an < 0 ? <>&minus;&nbsp;{fmtE(Math.abs(an) / 12)}</> : fmtE(Math.abs(an) / 12)}</span>
                </div>
              ))}
            </div>
          )}
        </Page>

        {/* ————— 5 · Référentiel réseau ————— */}
        <Page n={5} np={np} titre="Référentiel réseau" nom={nom}>
          <H2>Référentiel réseau</H2>
          <p style={{ fontSize: '10px', color: MUTED, lineHeight: 1.6, margin: '0 0 4px', maxWidth: '92ch' }}>
            Fixe pour toutes les implantations, réglé une fois : ce sont les normes appliquées au calcul des pages 3 et 4.
            Elles ne se surchargent pas dossier par dossier — deux emplacements comparés le sont donc à conditions égales.
          </p>
          <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', columnGap: 26 }}>
            {groupesRef.map(([titre, items]) => (
              <div key={titre} style={{ breakInside: 'avoid' }}>
                <H3>{titre}</H3>
                {items.map(([k, lib, unit]) => <Ligne key={k} lib={lib} val={<>{nf(eff(k), Number.isInteger(eff(k)) ? 0 : 1)} <span style={{ fontWeight: 500, color: MUTED, fontSize: '9.5px' }}>{unit}</span></>} />)}
              </div>
            ))}
            {/* Le compte de résultat réseau : la structure en % du CA, rubrique par rubrique. */}
            <div style={{ breakInside: 'avoid' }}>
              <H3>Compte de résultat réseau (% du CA)</H3>
              {c.pnl.map((it) => it.kind === 'rubrique' ? (
                <div key={it.key}>
                  <Ligne lib={it.libelle} val={caA > 0 ? pct1(it.refAn / caA * 100) : pct1(it.lignes.reduce((s, x) => s + x.refPct, 0))} fort />
                  {it.lignes.map((x) => <Ligne key={x.k} lib={x.lib} sub={[x.poste.pcmn ? `PCMN ${x.poste.pcmn}` : '', x.poste.gestion].filter(Boolean).join(' · ') || undefined} val={x.poste.special === 'loyer' ? <span style={{ fontWeight: 500, color: MUTED, fontSize: '9.5px' }}>bail · {nf(x.refPct, 1)} % à défaut</span> : pct1(x.refPct)} />)}
                </div>
              ) : (
                <Ligne key={it.key} lib={it.libelle} sub={it.formule} val={caA > 0 ? pct1(it.refAn / caA * 100) : '—'} fort couleur={ACCENT} />
              ))}
            </div>
          </div>
          {d.reseau.fournisseurs.length > 0 && (
            <div style={{ marginTop: 16, breakInside: 'avoid' }}>
              <H3>Fournisseurs imposés du réseau</H3>
              <p style={{ fontSize: '9.5px', color: FAINT, lineHeight: 1.5, margin: '0 0 4px' }}>Les lignes du catalogue (page 6) s'y réfèrent corps de métier par corps de métier.</p>
              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', columnGap: 26 }}>
                {d.reseau.fournisseurs.map((f) => (
                  <Ligne key={f.corps} lib={f.libelle} val={f.entreprise ? <>{f.entreprise}</> : <span style={{ color: FAINT, fontStyle: 'italic', fontWeight: 400 }}>à nommer au dossier</span>} />
                ))}
              </div>
            </div>
          )}
        </Page>

        {/* ————— 6 · Catalogue des postes ————— */}
        <Page n={6} np={np} titre="Catalogue des postes" nom={nom} flow>
          <H2>Catalogue des postes</H2>
          <p style={{ fontSize: '10px', color: MUTED, lineHeight: 1.6, margin: '0 0 4px', maxWidth: '92ch' }}>
            Le détail ligne à ligne de chaque poste du budget de la page 3 : c'est ici que se lit d'où vient chaque euro.
          </p>
          {c.postes.filter((r) => r.p.code !== 'provision').map(({ p, exclu, ref: brut }) => (
            <div key={p.code} style={{ marginTop: 13, breakInside: 'avoid', opacity: exclu ? 0.5 : 1 }}>
              <div style={{ display: 'flex', alignItems: 'baseline', gap: 10, borderBottom: `1px solid ${RULE}`, paddingBottom: 4 }}>
                <b style={{ flex: 1, minWidth: 0, fontSize: '11.5px' }}>{p.libelle}{exclu ? <span style={{ fontWeight: 500, color: FAINT }}> — module non activé</span> : ''}</b>
                <span style={{ flex: '0 0 auto', width: 96, textAlign: 'right', fontSize: '11.5px', fontWeight: 700, fontVariantNumeric: 'tabular-nums' }}>{fmtE(brut)}</span>
              </div>
              {p.lignes.length === 0
                ? <div style={{ fontSize: '9.5px', color: FAINT, padding: '5px 0' }}>Aucune ligne au catalogue — montant forfaitaire du poste.</div>
                : p.lignes.map((l) => (
                  <div key={l.id} style={{ display: 'flex', alignItems: 'baseline', gap: 10, padding: '3.5px 0', borderBottom: '1px solid #FAF8F4', fontSize: '10px' }}>
                    <span style={{ flex: 1, minWidth: 0 }}>
                      {l.produit}
                      {(l.modele || l.fournisseur) && <span style={{ color: FAINT }}> — {[l.modele, l.fournisseur ? (corpsLbl[l.fournisseur] ?? l.fournisseur) : ''].filter(Boolean).join(' · ')}</span>}
                    </span>
                    <span style={{ flex: '0 0 auto', width: 40, textAlign: 'right', color: MUTED, fontVariantNumeric: 'tabular-nums' }}>× {nf(l.qty, Number.isInteger(l.qty) ? 0 : 2)}</span>
                    <span style={{ flex: '0 0 auto', width: 78, textAlign: 'right', color: MUTED, fontVariantNumeric: 'tabular-nums' }}>{fmtE(l.prixNet)}</span>
                    <span style={{ flex: '0 0 auto', width: 88, textAlign: 'right', fontWeight: 700, fontVariantNumeric: 'tabular-nums' }}>{fmtE(l.qty * l.prixNet)}</span>
                  </div>
                ))}
            </div>
          ))}
        </Page>

        {/* ————— 7 · Annexes : sommaire, puis chaque pièce page à page ————— */}
        {files.length > 0 && (
          <Page n={7} np={np} titre="Annexes" nom={nom}>
            <H2>Annexes</H2>
            <p style={{ fontSize: '10px', color: MUTED, lineHeight: 1.6, margin: '0 0 10px', maxWidth: '92ch' }}>
              Les pièces jointes au dossier — devis, factures, documents — reproduites intégralement à la suite de cette page, dans l'ordre ci-dessous.
              Les montants retenus en page 3 renvoient à leur annexe.
            </p>
            <div style={{ display: 'flex', gap: 10, fontSize: '8.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: FAINT, fontWeight: 700, paddingBottom: 4, borderBottom: `1px solid ${RULE}` }}>
              <span style={{ flex: '0 0 auto', width: 28 }}>N°</span>
              <span style={{ flex: 1 }}>Pièce</span>
              <span style={{ flex: '0 0 auto', width: 140 }}>Fournisseur</span>
              <span style={{ flex: '0 0 auto', width: 130 }}>Référence</span>
              <span style={{ flex: '0 0 auto', width: 44, textAlign: 'right' }}>Pages</span>
            </div>
            {files.map((f, i) => {
              const t = pieceTitre(f)
              const et = ax.etats.find((e) => e.fileId === f.id)
              return (
                <div key={f.id} style={{ display: 'flex', alignItems: 'baseline', gap: 10, padding: '4px 0', borderBottom: '1px solid #F7F4EE' }}>
                  <span style={{ flex: '0 0 auto', width: 28, fontSize: '11px', fontWeight: 700, color: ACCENT }}>{i + 1}</span>
                  <span style={{ flex: 1, minWidth: 0 }}>
                    <span style={{ fontSize: '11px', fontWeight: 600 }}>{t.poste}</span>
                    <span style={{ display: 'block', fontSize: '9px', color: FAINT, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{f.name}{et?.erreur ? <span style={{ color: ACCENT }}> — {et.erreur}, non reproduite</span> : ''}</span>
                  </span>
                  <span style={{ flex: '0 0 auto', width: 140, fontSize: '10.5px', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{t.fournisseur || <span style={{ color: FAINT }}>—</span>}</span>
                  <span style={{ flex: '0 0 auto', width: 130, fontSize: '10.5px', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{t.devisNo ? `${t.source} n° ${t.devisNo}` : <span style={{ color: FAINT }}>—</span>}</span>
                  <span style={{ flex: '0 0 auto', width: 44, textAlign: 'right', fontSize: '10.5px', fontVariantNumeric: 'tabular-nums', color: MUTED }}>{et ? (et.nbPages || '—') : '…'}</span>
                </div>
              )
            })}
            {!ax.pret && <div style={{ fontSize: '9.5px', color: FAINT, marginTop: 10 }}>Lecture des pièces en cours — le bouton « Enregistrer en PDF » s'activera quand toutes les pages seront prêtes.</div>}
          </Page>
        )}
        {ax.pages.map((pg) => {
          const f = files.find((x) => x.id === pg.fileId)
          const t = f ? pieceTitre(f) : { poste: '', fournisseur: '', devisNo: '', source: '' }
          const desc = [t.poste, t.fournisseur, t.devisNo ? `${t.source} n° ${t.devisNo}` : ''].filter(Boolean).join(' · ')
          const titre = `Annexe ${pg.annexe} — ${desc}`
          // Le numéro de page d'abord : si l'en-tête doit se tronquer, c'est la
          // description qui perd sa fin, jamais le repère « 3/3 ».
          return (
            <Page key={`${pg.fileId}-${pg.page}`} n={7} np={np} titre={`Annexe ${pg.annexe} · page ${pg.page}/${pg.nbPages} — ${desc}`} nom={nom} annexe>
              {pg.src
                ? <img src={pg.src} alt={`${titre}, page ${pg.page}`} style={{ position: 'absolute', inset: 0, width: '100%', height: '100%', objectFit: 'contain', objectPosition: 'top center' }} />
                : <div style={{ fontSize: '10px', color: FAINT, padding: 20 }}>Page {pg.page} non rendue — consultez la pièce originale.</div>}
            </Page>
          )
        })}
      </div>
    </div>,
    document.body,
  )
}
