import { createContext, useContext, useEffect, useMemo, useState } from 'react'
import { createPortal } from 'react-dom'
import type { Implantation, ImplFile } from './api'
import type { Candidate } from './data'
import { OPT, SECTIONS, exploitLibelles, pnlLabels, SOURCE_LABEL, type Champ, type DossierCalc, type PnlCalcItem } from './implref'
import { useAnnexes } from './annexes'
import { LANGS, langOf, traduireLot, type Lang } from './langue'
import { TraductionsModele } from './Traductions'
import { dicoDossier, enDico, manquesDico } from './dossierLangue'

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
 * que le banquier reçoive un seul fichier — dossier + pièces.
 *
 * LANGUE (FR · NL · EN, au choix au moment d'imprimer) : deux sources de
 * texte, deux traitements, comme pour les e-mails.
 *  · Les textes FIXES du document (titres, paragraphes, libellés des champs,
 *    options, unités) : dictionnaire relu `dossierLangue.ts`, jamais d'IA.
 *  · Les textes SAISIS dans le CRM (postes, lignes du catalogue, rubriques
 *    du compte de résultat, corps de métier, légendes) : traduction par lot
 *    (`traduireLot`), mise en cache et relisible ici même (« Relire les
 *    traductions »). Ce qui n'a pas pu être traduit est DIT dans la barre.
 *  · Ne se traduisent pas : noms propres (projet, adresse, entreprises,
 *    références de modèles), et les annexes, reproduites telles quelles.
 * La barre d'outils, elle, reste en français : c'est l'écran du consultant.
 *
 * TROIS FORMES du même document (même objet `c`, mêmes chiffres) :
 *  · « complet » — toutes les pages + annexes (études de marché, devis) ;
 *  · « synthese » — UNE page ;
 *  · « type » — le DOSSIER TYPE d'une première présentation au candidat
 *    (demande client, oct. 2026) : couverture « L'Atelier By — Franchisé »
 *    sans nom de lieu, pas de fiche Implantation, pas de catalogue des
 *    postes, pas d'annexes (l'étude de marché complète, ils la reçoivent dans
 *    le DIP et aux étapes suivantes), pas de bloc « Fournisseurs imposés » —
 *    mais le compte d'exploitation projeté sur TROIS ANS, « essentiel dans la
 *    présentation ». */

const ACCENT = '#8D1D2C'
const APRICOT = '#E38A3C'
const INK = '#232220'
const MUTED = '#8A847C'
const FAINT = '#B8B2A8'
const RULE = '#EFEAE2'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

const NP = 6   // pages du dossier proprement dit (hors annexes)
/** Une ligne du compte d'exploitation imprimé : libellé, sous-texte, % du CA, € / an (plan), € / an par année de montée en charge, options. */
type LignePdf = [string, string, string, number, number[], { fort?: boolean; neg?: boolean; couleur?: string; retrait?: boolean }]

const num = (x: unknown) => { const n = Number(x); return isFinite(n) ? n : 0 }
const LOCALE: Record<Lang, string> = { fr: 'fr-BE', nl: 'nl-BE', en: 'en-GB' }

/** Les outils de langue du document : textes fixes, nombres, montants, dates. */
function outils(lang: Lang, manques: Set<string>) {
  const loc = LOCALE[lang]
  const t = (fr: string, vars?: Record<string, string | number>) => {
    let s = dicoDossier(fr, lang)
    if (s === null) { manques.add(fr); s = fr }
    if (vars) for (const [k, v] of Object.entries(vars)) s = s.split('{' + k + '}').join(String(v))
    return s
  }
  const nf = (n: number, dec = 0) => new Intl.NumberFormat(loc, { minimumFractionDigits: dec, maximumFractionDigits: dec }).format(n)
  // Français : « 12,5 % » (espace) ; néerlandais et anglais : « 12,5% » / « 12.5% ».
  const pct = (n: number, dec = 1) => nf(n, dec) + (lang === 'fr' ? ' %' : '%')
  /** Montant à l'euro près — « 1 234 € », « € 1.234 », « €1,234 » selon la langue. */
  const fmtE = (n: number) => lang === 'fr'
    ? nf(Math.round(n)) + ' €'
    : new Intl.NumberFormat(loc, { style: 'currency', currency: 'EUR', maximumFractionDigits: 0, minimumFractionDigits: 0 }).format(Math.round(n))
  /** Montant : à l'euro près, sauf s'il porte des centimes (un ticket moyen à
   *  9,80 € arrondi à 10 € fausserait le plan de CA qui en découle). */
  const euro = (n: number) => Number.isInteger(n) ? fmtE(n)
    : lang === 'fr' ? nf(n, 2) + ' €' : new Intl.NumberFormat(loc, { style: 'currency', currency: 'EUR', minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(n)
  const dateCourte = (v: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(v); return m ? `${m[3]}/${m[2]}/${m[1]}` : v }
  const dateLongue = (d: Date) => d.toLocaleDateString(loc, { day: 'numeric', month: 'long', year: 'numeric' })
  return { lang, t, nf, pct, fmtE, euro, dateCourte, dateLongue }
}
type Outils = ReturnType<typeof outils>
const Ctx = createContext<Outils>(outils('fr', new Set()))

/** Valeur manquante — jamais un zéro déguisé. */
const Vide = () => { const { t } = useContext(Ctx); return <span style={{ color: FAINT, fontStyle: 'italic', fontWeight: 400 }}>{t('non renseigné')}</span> }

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

function Page({ n, np = NP, titre, nom, pied, flow, annexe, nue, children }: { n: number; np?: number; titre: string; nom: string; pied?: string; flow?: boolean; annexe?: boolean; nue?: boolean; children: React.ReactNode }) {
  const { t } = useContext(Ctx)
  // « nue » : la page de couverture — ni en-tête, ni pied de page, l'image remplit la zone utile.
  if (nue) return <section className="dos-page" style={{ display: 'block', position: 'relative' }}>{children}</section>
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
        <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{pied ?? <>{t("L'Atelier By — Dossier d'implantation")} · {nom}</>}</span>
        <span style={{ flex: '0 0 auto' }}>{n} / {np}</span>
      </div>
    </section>
  )
}


/* La langue des dossiers, choisie AVANT d'ouvrir l'aperçu (Emplacements,
 * Implantations) et retenue sur ce poste : un consultant qui prépare les
 * dossiers d'un bailleur flamand les veut tous en néerlandais, sans repasser
 * par la barre de chaque aperçu. Une préférence d'affichage, rien de plus. */
const CLE_LANG_DOSSIER = 'atelierby.crm.dossierLang'
export function useLangueDossier(): [Lang, (l: Lang) => void] {
  const [l, setL] = useState<Lang>(() => { try { return langOf(localStorage.getItem(CLE_LANG_DOSSIER)) } catch { return 'fr' } })
  const choisir = (x: Lang) => { setL(x); try { localStorage.setItem(CLE_LANG_DOSSIER, x) } catch { /* stockage indisponible : la langue vaut pour cet écran */ } }
  return [l, choisir]
}

/** « Dossiers en FR · NL · EN » — à côté des boutons qui ouvrent un dossier. */
export function ChoixLangueDossier({ lang, onChange }: { lang: Lang; onChange: (l: Lang) => void }) {
  return (
    <span style={{ display: 'inline-flex', alignItems: 'center', gap: 7, flex: '0 0 auto' }}>
      <span style={{ fontSize: '12px', color: '#5C5950', fontWeight: 500, whiteSpace: 'nowrap' }}>Dossiers en</span>
      <span role="radiogroup" aria-label="Langue des dossiers" style={{ display: 'inline-flex', background: '#F1ECE4', borderRadius: 6, padding: 3, gap: 2 }}>
        {LANGS.map((l) => (
          <button key={l.v} type="button" role="radio" aria-checked={lang === l.v} title={`Ouvrir les dossiers en ${l.nom.toLowerCase()}`} onClick={() => onChange(l.v)}
            style={{ width: 38, border: 'none', borderRadius: 6, padding: '5px 0', fontSize: '11.5px', fontWeight: 700, fontFamily: FONT, cursor: 'pointer', background: lang === l.v ? ACCENT : 'transparent', color: lang === l.v ? '#fff' : '#5C5950' }}>
            {l.court}
          </button>
        ))}
      </span>
    </span>
  )
}

export default function DossierImpl({ d, c, candidats, stages: _stages, editePar, onClose, mode = 'complet', langInitiale = 'fr', onLang }: {
  d: Implantation; c: DossierCalc; candidats: Candidate[]; stages: string[]; editePar: string; onClose: () => void
  /** La langue d'ouverture (choisie sur l'écran d'où l'on vient) ; la barre de l'aperçu permet d'en changer. */
  langInitiale?: Lang
  /** Prévenu quand la langue change dans la barre : l'écran d'origine la retient. */
  onLang?: (l: Lang) => void
  /** « complet » = toutes les pages + annexes ; « synthese » = UNE page : la couverture, avec les chiffres clés à la place du sommaire ;
   *  « type » = le dossier type de première présentation (sans lieu, sans Implantation, catalogue, annexes ni fournisseurs). */
  mode?: 'complet' | 'synthese' | 'type'
}) {
  const synthese = mode === 'synthese'
  const typeDoss = mode === 'type'
  const [imprime, setImprime] = useState(false)
  /* ---- Langue du document : choisie ici, au moment d'imprimer ---- */
  const [lang, setLang] = useState<Lang>(langInitiale)
  const [trad, setTrad] = useState<Record<string, string>>({})
  const [etatTrad, setEtatTrad] = useState<{ faits: number; total: number; fini: boolean; manquants: number } | null>(null)
  const [relire, setRelire] = useState(false)
  const [relance, setRelance] = useState(0)
  // Le fond de l'application ne doit pas défiler derrière l'aperçu, et
  // `dos-open` éteint à l'impression les blocs .crm-print des autres écrans.
  useEffect(() => {
    document.body.classList.add('dos-open')
    // @page ne se scope pas à une classe : on pose « marge 0 » le temps de
    // l'aperçu seulement, sinon les fiches candidat perdraient leur marge.
    // Marge 0 = plus d'en-tête ni de pied ajoutés par le navigateur (adresse,
    // date, titre, n° de page) — le client n'en veut pas sur le dossier.
    const st = document.createElement('style')
    st.id = 'dos-page-style'
    st.textContent = '@page { size: A4 portrait; margin: 0; }'
    document.head.appendChild(st)
    return () => { document.body.classList.remove('dos-open'); st.remove() }
  }, [])
  useEffect(() => {
    // Échap ferme d'abord le panneau de relecture (en appliquant ce qui a été
    // relu), puis l'aperçu.
    const esc = (e: KeyboardEvent) => { if (e.key !== 'Escape') return; if (relire) { setRelire(false); setRelance((x) => x + 1) } else onClose() }
    window.addEventListener('keydown', esc)
    return () => window.removeEventListener('keydown', esc)
  }, [onClose, relire])

  // Textes fixes sans entrée au dictionnaire : comptés, et dits dans la barre
  // (un oubli ne doit pas partir en français sans que personne le voie).
  const manques = useMemo(() => new Set<string>(), [lang])
  const o = useMemo(() => outils(lang, manques), [lang, manques])
  // Le compte se lit APRÈS le rendu : la barre est dessinée avant le document.
  const [nbManques, setNbManques] = useState(0)
  useEffect(() => { if (manques.size !== nbManques) setNbManques(manques.size) })
  const { t, nf, pct, fmtE, euro, dateCourte, dateLongue } = o
  /** Texte SAISI dans le CRM : le dictionnaire s'il le connaît (relu), sinon
   *  la traduction du lot (relue ou IA), sinon le français. */
  const tx = (s: string) => (lang === 'fr' || !s.trim() ? s : enDico(s) ? t(s) : (trad[s] ?? s))

  const v = d.v
  const eff = (k: string) => num(d.reseau.ref[k])
  const plafond = eff('plafond_endettement')
  const nom = String(v.nom || v.ville || v.code || 'Implantation')
  const statut = String(v.statut ?? '')
  const opt = (s: string) => (OPT[s] ? t(OPT[s]) : s)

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
    if (type === 'bool') return raw ? t('Oui') : t('Non')
    if (raw === null || raw === undefined || String(raw).trim() === '') return <Vide />
    const s = String(raw)
    if (type === 'select') return opt(s)
    if (type === 'date') return dateCourte(s)
    if (type === 'money') return euro(num(raw))
    if (type === 'pct') return pct(num(raw), 1)
    if (type === 'num') return nf(num(raw), Number.isInteger(num(raw)) ? 0 : 1) + (unit ? ' ' + t(unit) : '')
    return s
  }

  const finLbl: Record<string, string> = { credit: 'Crédit', leasing: 'Leasing', garantie: 'Garantie locative', ligne_credit: 'Ligne de crédit', pret_marque: 'Prêt de la marque' }
  const corpsLbl: Record<string, string> = Object.fromEntries(d.reseau.fournisseurs.map((f) => [f.corps, f.libelle]))
  const src = (s: keyof typeof SOURCE_LABEL) => t(SOURCE_LABEL[s])
  // Tout le chiffrage vient de `c` (calculerDossier) — le même objet que l'écran.
  const caA = c.caA
  const partCA = (x: number) => (caA > 0 ? pct(Math.abs(x) / caA * 100) : '—')
  const nbPostesAff = c.postes.filter((x) => x.ovr && !x.exclu).length
  const lbl = pnlLabels(d.reseau.pnl)
  /** La formule d'un sous-total, réécrite avec les libellés de la langue. */
  const formule = (it: Extract<PnlCalcItem, { kind: 'soustotal' }>) => {
    if (lang === 'fr') return it.formule
    const nomDe = (k: string) => tx(c.pnl.find((x) => x.key === k)?.libelle ?? k)
    return `${it.a === 'ca' ? t("chiffre d'affaires") : nomDe(it.a)} − ${it.b === 'all' ? t('toutes les rubriques') : nomDe(it.b)}`
  }

  /* Annexes : les PDF joints, rendus page à page. Le dossier compte une page
     de plus (le sommaire des annexes) dès qu'il y a une pièce. */
  // Les photos ont leur page (3) ; les autres pièces sont les annexes.
  const photos = (d.files ?? []).filter((f) => f.key === 'photo')
  // En synthèse, pas d'annexes : une page, c'est une page.
  // Dans le complet, les études de marché de l'emplacement (pré-étude, étude)
  // ouvrent les annexes, avant les devis : c'est ce qu'un banquier lit d'abord.
  // Le dossier type n'a pas d'annexes non plus : l'étude de marché complète,
  // le candidat la reçoit dans le DIP et aux étapes suivantes (client).
  const etudes: ImplFile[] = synthese || typeDoss ? [] : ([
    d.oppMarket?.pre ? { id: -1, key: 'etude', name: 'Pré-étude de marché', url: d.oppMarket.pre, size: 0, createdAt: '' } : null,
    d.oppMarket?.full ? { id: -2, key: 'etude', name: 'Étude de marché', url: d.oppMarket.full, size: 0, createdAt: '' } : null,
  ].filter(Boolean) as ImplFile[])
  const files = synthese || typeDoss ? [] : [...etudes, ...(d.files ?? []).filter((f) => f.key !== 'photo')]
  const ax = useAnnexes(files)
  /* Numéros de pages : la page « Photos » s'intercale après Implantation quand il
     y a des photos, et décale les suivantes — les numéros sont calculés, jamais
     écrits en dur, pour que le sommaire, les pieds de page ET les renvois du
     texte (« voir page 5 ») restent justes. */
  /* La couverture (page 1, photo de présentation) n'existe que dans le dossier
     complet : elle décale tout d'une page. La synthèse reste UNE feuille. */
  const cov = synthese ? 0 : 1
  const ph = photos.length ? 1 : 0
  /* Le dossier type saute la fiche Implantation et le catalogue des postes :
     les numéros se suivent quand même, calculés et non écrits en dur. */
  let nPage = cov
  const pg = { oeil: ++nPage, impl: typeDoss ? 0 : ++nPage, photos: ph ? ++nPage : 0, invest: ++nPage, exploit: ++nPage, ref: ++nPage, cat: typeDoss ? 0 : ++nPage }
  const nbBase = nPage
  const np = synthese ? 1 : nbBase + (files.length ? 1 : 0)
  // Photo de couverture : celle de la présentation de l'emplacement, sinon la première photo du dossier.
  const photoCouv = d.oppPhoto || photos[0]?.url || ''
  const adresse = [String(v.adresse ?? '').trim(), [String(v.code_postal ?? '').trim(), String(v.ville ?? '').trim()].filter(Boolean).join(' ')].filter(Boolean).join(', ')
  const dateEdition = dateLongue(new Date())
  const pgAnnexes = nbBase + 1
  /* Dossier type : pas de nom de lieu sur le papier — « L'Atelier By —
     Franchisé » (annotation client : « Dour » rayé, « … », « → franchisé »).
     L'implantation qui a servi de base reste dite en petit, en hypothèse. */
  const titreDoc = typeDoss ? t("L'Atelier By — Franchisé") : nom
  const kicker = typeDoss ? t('Dossier franchisé') : t('Emplacement')
  const libDoc = typeDoss ? t('Dossier type') : t("Dossier d'implantation")
  const pied = typeDoss ? `${t("L'Atelier By — Dossier type")} · ${t('première présentation')}` : undefined
  const posteLbl: Record<string, string> = Object.fromEntries([
    ...c.postes.map((x) => ['poste:' + x.p.code, x.p.libelle]),
    ...exploitLibelles(d.reseau.pnl).map(([k, lib]) => ['exploit:' + k, lib]),
  ])
  /** Ce qu'une pièce documente : le poste, son fournisseur et le n° du devis. */
  const pieceTitre = (f: { key: string }) => {
    const ov = f.key ? d.overrides?.[f.key] : undefined
    return { poste: f.key === 'etude' ? t("Étude de marché de l'emplacement") : f.key ? tx(posteLbl[f.key] ?? f.key) : t('Pièce du dossier'), fournisseur: ov?.fournisseur ?? '', devisNo: ov?.devisNo ?? '', source: ov ? src(ov.source) : '' }
  }
  const refDevis = (source: string, no: string) => t('{source} n° {no}', { source, no })

  // Provision pour imprévus à 0 % : ni ligne de poste, ni condition, ni « provision incluse ».
  const sansProv = !(eff('provision_pct') > 0)
  const groupesRef: [string, [string, string, string][]][] = [
    ['Conditions de financement', [['credit_taux', 'Taux du crédit', '% / an'], ['credit_duree_mois', 'Durée du crédit', 'mois'], ['leasing_taux', 'Taux du leasing', '% / an'], ['leasing_duree_mois', 'Durée du leasing', 'mois'], ['apport_credit_pct', 'Quotité d’apport — crédit', '%'], ['apport_leasing_pct', 'Quotité d’apport — leasing', '%'], ['pret_marque_pct', 'Prêt de la marque', '% invest.'], ['pret_marque_taux', 'Taux du prêt de la marque', '% / an'], ['pret_marque_duree_mois', 'Durée du prêt de la marque', 'mois'], ['ligne_credit_montant', 'Ligne de crédit opérationnelle', '€'], ['garantie_locative_ref', 'Garantie locative (sans bail)', '€'], ['provision_pct', 'Provision pour imprévus', '% budget'], ['plafond_endettement', 'Plafond d’endettement', '%']]],
  ]

  /* ---- Les textes SAISIS à traduire : tout ce qui vient de la base et se lit
     comme une phrase ou un libellé — jamais les noms propres. ---- */
  const aTraduire = useMemo(() => {
    const s = new Set<string>()
    const add = (x?: string | null) => { const y = (x ?? '').trim(); if (y && /\p{L}/u.test(y) && !enDico(y)) s.add(y) }
    for (const x of c.postes) { add(x.p.libelle); x.p.lignes.forEach((l) => add(l.produit)) }
    for (const it of c.pnl) {
      add(it.libelle)
      if (it.kind === 'rubrique') it.lignes.forEach((x) => { add(x.lib); add(x.poste.gestion) })
    }
    add(lbl.ebitda); add(lbl.resultat)
    d.reseau.fournisseurs.forEach((f) => add(f.libelle))
    photos.forEach((f) => add(f.name))
    return [...s]
  }, [c, d, lbl.ebitda, lbl.resultat, photos])
  // La liste se recalcule à chaque rendu (`photos`, `c` sont neufs) : l'effet
  // ne doit repartir que si son CONTENU change, sinon il se relance en boucle.
  const cleTrad = aTraduire.join('\u0001')

  useEffect(() => {
    if (lang === 'fr') { setTrad({}); setEtatTrad(null); return }
    let vivant = true
    setEtatTrad({ faits: 0, total: aTraduire.length, fini: false, manquants: 0 })
    void traduireLot(aTraduire, lang, (faits, total) => { if (vivant) setEtatTrad({ faits, total, fini: false, manquants: 0 }) }).then((r) => {
      if (!vivant) return
      const m: Record<string, string> = {}
      aTraduire.forEach((fr, i) => { m[fr] = r.textes[i] ?? fr })
      setTrad(m)
      setEtatTrad({ faits: aTraduire.length, total: aTraduire.length, fini: true, manquants: r.manquants })
    })
    return () => { vivant = false }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [lang, cleTrad, relance])
  const traductionPrete = lang === 'fr' || !!etatTrad?.fini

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
  const plur = (n: number, un: string, plusieurs: string, vars: Record<string, string | number> = {}) => t(n > 1 ? plusieurs : un, { n, ...vars })

  /* Le paragraphe « Comment lire ce dossier » porte du gras et de l'italique :
     une version par langue plutôt qu'une phrase découpée en morceaux. */
  const commentLire = lang === 'nl' ? (
    <><b style={{ color: INK }}>Hoe dit dossier te lezen.</b> De zes cijfers hierboven worden <b>berekend</b> uit de posten op de volgende pagina’s —
      ze worden niet ingevoerd en kunnen er dus niet mee in tegenspraak zijn. Een ontbrekend bedrag staat er als <i style={{ color: FAINT }}>niet ingevuld</i>,
      niet als nul: een onvolledig dossier moet zichtbaar zijn.</>
  ) : lang === 'en' ? (
    <><b style={{ color: INK }}>How to read this file.</b> The six figures above are <b>calculated</b> from the items on the following pages —
      they are never entered by hand and therefore cannot contradict them. A missing amount is shown as <i style={{ color: FAINT }}>not provided</i>
      rather than replaced by zero: an incomplete file must be visible.</>
  ) : (
    <><b style={{ color: INK }}>Comment lire ce dossier.</b> Les six chiffres ci-dessus sont <b>calculés</b> depuis les postes
      saisis dans les pages suivantes — ils ne se saisissent pas et ne peuvent donc pas les contredire. Un montant absent
      est écrit <i style={{ color: FAINT }}>non renseigné</i> plutôt que remplacé par zéro : un dossier incomplet doit se voir.</>
  )

  return createPortal(
    <Ctx.Provider value={o}>
    <div className="dos-wrap">
      <div className="dos-bar">
        <span style={{ fontSize: '12.5px', fontWeight: 600, color: '#fff' }}>{synthese ? 'Dossier 1 page' : typeDoss ? 'Dossier type' : "Dossier d'implantation"} — {nom}</span>
        <span style={{ fontSize: '11px', color: 'rgba(255,255,255,.6)' }}>
          {synthese ? '1 page A4' : `${np} pages A4`}{files.length > 0 && <> + {ax.pret ? `${ax.pages.length} page${ax.pages.length > 1 ? 's' : ''} d'annexes` : ax.total === null ? 'annexes en cours de lecture…' : `annexes : ${ax.rendues}/${ax.total} pages rendues…`}</>}
        </span>
        {/* Langue du document : le dossier part chez un banquier ou un bailleur
            flamand, ou chez un investisseur anglophone. */}
        <span role="radiogroup" aria-label="Langue du dossier" style={{ marginLeft: 'auto', display: 'inline-flex', background: 'rgba(255,255,255,.12)', borderRadius: 6, padding: 3, gap: 2 }}>
          {LANGS.map((l) => (
            <button key={l.v} type="button" role="radio" aria-checked={lang === l.v} title={l.nom} onClick={() => { setRelire(false); setLang(l.v); onLang?.(l.v) }}
              style={{ border: 'none', borderRadius: 6, padding: '6px 12px', fontSize: '12px', fontWeight: 700, fontFamily: FONT, cursor: 'pointer', background: lang === l.v ? '#fff' : 'transparent', color: lang === l.v ? ACCENT : '#fff' }}>
              {l.court}
            </button>
          ))}
        </span>
        <button onClick={enregistrer} disabled={imprime || !ax.pret || !traductionPrete} title={!ax.pret ? 'Les annexes se préparent — un instant' : !traductionPrete ? 'La traduction se prépare — un instant' : 'Destination : « Enregistrer au format PDF » (ou « Microsoft Print to PDF »)'} style={{ display: 'inline-flex', alignItems: 'center', gap: 8, background: '#fff', color: ACCENT, border: 'none', borderRadius: 9, padding: '9px 20px', fontSize: '12.5px', fontWeight: 700, fontFamily: FONT, cursor: 'pointer', opacity: imprime || !traductionPrete ? 0.6 : 1 }}>
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3" /></svg>
          {imprime ? 'Préparation…' : !traductionPrete ? 'Traduction…' : ax.pret ? 'Enregistrer en PDF' : 'Annexes en préparation…'}
        </button>
        <button onClick={onClose} style={{ background: 'none', border: '1px solid rgba(255,255,255,.35)', color: '#fff', borderRadius: 9, padding: '9px 16px', fontSize: '12.5px', fontWeight: 600, fontFamily: FONT, cursor: 'pointer' }}>Fermer</button>
      </div>
      {lang !== 'fr' && (
        <div className="dos-tr">
          <span style={{ flex: 1, minWidth: 0 }}>
            {!etatTrad?.fini
              ? <>Traduction des libellés saisis — {etatTrad?.faits ?? 0} / {etatTrad?.total ?? aTraduire.length}…</>
              : etatTrad.manquants > 0
                ? <b style={{ color: '#FFD9A8' }}>⚠ {etatTrad.manquants} libellé{etatTrad.manquants > 1 ? 's' : ''} saisi{etatTrad.manquants > 1 ? 's' : ''} n'{etatTrad.manquants > 1 ? 'ont' : 'a'} pas pu être traduit{etatTrad.manquants > 1 ? 's' : ''} (IA non configurée ou indisponible) : il{etatTrad.manquants > 1 ? 's restent' : ' reste'} en français.</b>
                : <>Dossier en {LANGS.find((l) => l.v === lang)!.nom.toLowerCase()} — {aTraduire.length} libellé{aTraduire.length > 1 ? 's' : ''} saisi{aTraduire.length > 1 ? 's' : ''} traduit{aTraduire.length > 1 ? 's' : ''}, à relire avant envoi.</>}
            {nbManques > 0 && <b style={{ color: '#FFD9A8' }}> ⚠ {nbManques} texte{nbManques > 1 ? 's' : ''} fixe{nbManques > 1 ? 's' : ''} du document sans traduction.</b>}
          </span>
          {aTraduire.length > 0 && etatTrad?.fini && (
            <button onClick={() => { if (relire) setRelance((x) => x + 1); setRelire((x) => !x) }}
              style={{ flex: '0 0 auto', background: 'none', border: '1px solid rgba(255,255,255,.35)', color: '#fff', borderRadius: 6, padding: '6px 14px', fontSize: '12px', fontWeight: 600, fontFamily: FONT, cursor: 'pointer' }}>
              {relire ? 'Fermer et appliquer' : '🌐 Relire les traductions'}
            </button>
          )}
        </div>
      )}
      {relire && lang !== 'fr' && (
        <div className="dos-relire">
          <TraductionsModele key={lang} langInitiale={lang} ouvertInitial
            intro="Libellés saisis dans le CRM"
            textes={aTraduire.map((fr) => ({ label: fr.length > 60 ? fr.slice(0, 60) + '…' : fr, fr, lignes: 1 }))} />
        </div>
      )}
      <div className="dos-doc" lang={lang} style={{ fontFamily: FONT, color: INK }}>

        {/* ————— 1 · Page de couverture (dossier complet) : le logo, la photo de
            présentation de l'emplacement dans un grand cadre, le nom du projet et
            l'adresse. Style « éditorial » retenu par le client (sept. 2026) parmi
            trois propositions — sobre, dans la ligne des pages suivantes. ————— */}
        {!synthese && (
          <Page n={1} np={np} titre="" nom={nom} pied={pied} nue>
            <div style={{ position: 'absolute', inset: '16mm', display: 'flex', flexDirection: 'column' }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 20, paddingBottom: 14, borderBottom: `2px solid ${INK}` }}>
                <img src="img/logo.png" alt="L'Atelier By" style={{ height: 30, width: 'auto' }} />
                <span style={{ marginLeft: 'auto', fontSize: '9.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: MUTED, fontWeight: 700 }}>{libDoc}</span>
              </div>
              <div style={{ flex: 1, minHeight: 0, margin: '22px 0 24px', borderRadius: 6, background: photoCouv ? `#F4EFE8 center/cover no-repeat url("${photoCouv}")` : '#F4EFE8', border: `1px solid ${RULE}` }} />
              <div style={{ fontSize: '10px', letterSpacing: '.2em', textTransform: 'uppercase', color: ACCENT, fontWeight: 700 }}>{kicker}</div>
              <div style={{ fontSize: '38px', fontWeight: 400, letterSpacing: '-.025em', lineHeight: 1.05, margin: '6px 0 8px' }}>{titreDoc}</div>
              <div style={{ fontSize: '12.5px', color: MUTED }}>{typeDoss ? t('Première présentation — investissement, financement et exploitation sur trois ans.') : (adresse || t('adresse non renseignée'))}</div>
              <div style={{ display: 'flex', gap: 14, marginTop: 18, paddingTop: 10, borderTop: `1px solid ${RULE}`, fontSize: '9.5px', letterSpacing: '.08em', textTransform: 'uppercase', color: FAINT }}>
                <span>{t('Édité le {date}', { date: dateEdition })}</span>{editePar && <span>· {t('par {nom}', { nom: editePar })}</span>}<span style={{ marginLeft: 'auto', color: INK }}>{statut ? opt(statut) : ''}</span>
              </div>
            </div>
          </Page>
        )}
        {/* ————— Le dossier en un œil (couverture de la synthèse) ————— */}
        <Page n={pg.oeil} np={np} titre="" nom={nom} pied={pied}>
          <div style={{ display: 'flex', alignItems: 'flex-start', gap: 20, borderBottom: `2px solid ${INK}`, paddingBottom: 14, marginBottom: 26 }}>
            <img src="img/logo.png" alt="L'Atelier By" style={{ height: 30, width: 'auto', flex: '0 0 auto' }} />
            <div style={{ marginLeft: 'auto', textAlign: 'right', fontSize: '9.5px', color: MUTED, lineHeight: 1.7 }}>
              <div style={{ letterSpacing: '.14em', textTransform: 'uppercase', fontWeight: 700 }}>{libDoc}</div>
              <div>{t('Édité le {date}', { date: dateEdition })}</div>
              {editePar && <div>{t('par {nom}', { nom: editePar })}</div>}
            </div>
          </div>

          <div style={{ fontSize: '9.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: FAINT, fontWeight: 700 }}>{kicker}</div>
          <h1 style={{ fontSize: '30px', fontWeight: 400, letterSpacing: '-.025em', margin: '5px 0 10px', lineHeight: 1.15 }}>{titreDoc}</h1>
          {typeDoss ? (
            <div style={{ fontSize: '12px', color: MUTED, lineHeight: 1.75 }}>
              {t('Première présentation — investissement, financement et exploitation sur trois ans.')}
              {/* Les chiffres viennent bien d'UNE implantation : on le dit, en
                  hypothèse, sans en faire le titre du document. */}
              <div style={{ fontSize: '10.5px', color: FAINT }}>{t('Hypothèses de calcul : {nom} — {surface} m², CA plan {ca} / an.', { nom, surface: nf(c.surface), ca: fmtE(caA) })}</div>
            </div>
          ) : (
          <div style={{ fontSize: '12px', color: MUTED, lineHeight: 1.75 }}>
            {[String(v.adresse ?? '').trim(), [String(v.code_postal ?? '').trim(), String(v.ville ?? '').trim()].filter(Boolean).join(' '), v.pays ? opt(String(v.pays)) : ''].filter(Boolean).join(', ') || <Vide />}
            {v.zone_type ? <> — {opt(String(v.zone_type))}</> : null}
            {/* Aucun nom de candidat sur le papier (demande client) : ce dossier
                part chez un banquier ou un bailleur, pas dans l'équipe. Seul le
                nombre de candidatures en cours reste, sans identité. */}
            <div>
              {(() => { const n = lies.filter((cd) => !(cd.closed || cd.autoArchived)).length; return n === 0 ? t('Aucune candidature en cours à ce jour.') : plur(n, '{n} candidature en cours sur cet emplacement.', '{n} candidatures en cours sur cet emplacement.') })()}
            </div>
          </div>
          )}

          <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr 1fr', border: `1px solid ${RULE}`, borderRight: 'none', borderBottom: 'none', margin: '22px 0 18px' }}>
            {kpi(t('Statut'), statut ? <span style={{ display: 'inline-block', background: '#F1ECE4', color: statut === 'ouvert' ? '#1A6629' : INK, borderRadius: 6, padding: '3px 13px', fontSize: '14px' }}>{opt(statut)}</span> : <Vide />, statut === 'prospect' ? t('Aucun bail signé à ce jour.') : t('Statut du dossier d’implantation.'))}
            {kpi(t('Surface'), c.surface > 0 ? <>{nf(c.surface)} m²</> : <Vide />, t('Concept : 120 à 200 m² hors modules.'))}
            {kpi(t('CA plan'), c.caM > 0 ? <>{fmtE(c.caM)}<span style={{ fontSize: '11px', fontWeight: 500, color: MUTED }}> {t('/ mois')}</span></> : <Vide />, caA > 0 ? fmtE(caA) + ' ' + t('/ an') : t('Plan de CA non renseigné.'))}
            {kpi(t('Investissement global'), c.global > 0 ? fmtE(c.global) : <Vide />, t('Postes du dossier et produits bancaires.'))}
            {kpi(t('Apport exigé'), c.apport > 0 ? fmtE(c.apport) : <Vide />, t('Part à financer sur fonds propres.'))}
            {kpi(t('Endettement'), <span style={{ color: c.endet > plafond ? ACCENT : '#1A6629' }}>{pct(c.endet)}</span>, (
              <>
                <span style={{ display: 'block', height: 4, borderRadius: 3, background: RULE, overflow: 'hidden', margin: '2px 0 5px' }}>
                  <span style={{ display: 'block', width: Math.min(100, plafond > 0 ? c.endet / plafond * 100 : 0) + '%', height: '100%', background: c.endet > plafond ? ACCENT : '#1A6629' }} />
                </span>
                {t('Plafond réseau : {x}', { x: pct(plafond, 0) })}
              </>
            ))}
          </div>

          {!synthese && (<div style={{ borderLeft: `3px solid ${APRICOT}`, background: '#FBF8F3', padding: '11px 15px', fontSize: '10.5px', lineHeight: 1.65, color: '#5C5950' }}>
            {commentLire}
          </div>)}

          {synthese ? (
            /* Le dossier en une page : à la place du sommaire, les deux tableaux
               qu'un banquier lit en premier — financement et compte de résultat —
               et les photos s'il y en a. Mêmes chiffres que le dossier complet. */
            <div style={{ marginTop: 14 }}>
              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', columnGap: 22 }}>
                <div>
                  <H2>{t('Plan de financement')}</H2>
                  <Ligne lib={t('Budget retenu')} sub={c.nbAffines ? plur(c.nbAffines, '{n} ligne sur devis ou facture', '{n} lignes sur devis ou facture') : t('référentiel réseau')} val={fmtE(c.budget)} fort />
                  <Ligne lib={t('Crédit bancaire')} val={fmtE(c.credit)} />
                  <Ligne lib={t('Leasing matériel')} val={fmtE(c.leasing)} />
                  <Ligne lib={t('Produits bancaires')} sub={t('garantie locative + ligne de crédit, sans apport')} val={fmtE(c.garantie + c.ligneCredit)} />
                  <Ligne lib={t('Investissement global')} val={fmtE(c.global)} fort />
                  <Ligne lib={t('Apport exigé')} val={fmtE(c.apport)} fort />
                  <Ligne lib={t('Apport du candidat')} val={v.apport_candidat == null || String(v.apport_candidat) === '' ? <Vide /> : fmtE(num(v.apport_candidat))} />
                  <Ligne lib={t('Prêt de la marque')} val={fmtE(c.pret)} />
                  <Ligne lib={t('Charge mensuelle')} sub={t('crédit + leasing + prêt de la marque')} val={fmtE(c.charge)} fort />
                  <Ligne lib={t('Taux d’endettement')} sub={t('plafond réseau : {x}', { x: pct(plafond, 0) })} val={pct(c.endet)} fort couleur={c.endet > plafond ? ACCENT : '#1A6629'} />
                </div>
                <div>
                  <H2>{t('Compte de résultat prévisionnel')}</H2>
                  {caA <= 0 ? <div style={{ fontSize: '10px', color: FAINT, padding: '6px 0' }}>{t('CA annuel plan non renseigné.')}</div> : (
                    <>
                      <Ligne lib={t('Chiffre d’affaires (plan)')} val={fmtE(caA)} fort />
                      {c.pnl.map((it) => it.kind === 'rubrique'
                        ? <Ligne key={it.key} lib={tx(it.libelle)} sub={partCA(it.retenuAn)} val={fmtE(it.retenuAn)} neg />
                        : <Ligne key={it.key} lib={tx(it.libelle)} sub={partCA(it.retenuAn)} val={fmtE(it.retenuAn)} fort couleur={ACCENT} />)}
                      <Ligne lib={tx(lbl.ebitda)} sub={partCA(c.ebitda)} val={fmtE(c.ebitda)} fort couleur={c.ebitda >= 0 ? '#1A6629' : ACCENT} />
                      <Ligne lib={t('Charge financière')} sub={partCA(c.finA)} val={fmtE(c.finA)} neg />
                      <Ligne lib={tx(lbl.resultat)} sub={partCA(c.resultat)} val={fmtE(Math.abs(c.resultat))} fort couleur={c.resultat >= 0 ? '#1A6629' : ACCENT} neg={c.resultat < 0} />
                    </>
                  )}
                </div>
              </div>
              {photos.length > 0 && (
                <div style={{ display: 'grid', gridTemplateColumns: `repeat(${Math.min(3, photos.length)}, 1fr)`, gap: '4mm', marginTop: 14 }}>
                  {photos.slice(0, 3).map((f) => (
                    <figure key={f.id} style={{ margin: 0 }}>
                      <div style={{ height: '34mm', background: `#F4EFE8 center/cover no-repeat url("${f.url}")`, borderRadius: 4, border: `1px solid ${RULE}` }} />
                      <figcaption style={{ fontSize: '8.5px', color: FAINT, marginTop: 3, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{tx(f.name)}</figcaption>
                    </figure>
                  ))}
                </div>
              )}
            </div>
          ) : (
          <div style={{ marginTop: 26 }}>
            <H2>{t('Ce que contient ce dossier')}</H2>
            {([...(typeDoss ? [] : [[t('Page {n} — {titre}', { n: pg.impl, titre: t('Implantation') }), t('Identification, adresse et zone de chalandise, surfaces, bail et occupation, plan de CA')] as const]),
               ...(photos.length ? [[t('Page {n} — {titre}', { n: pg.photos, titre: t('Photos') }), plur(photos.length, '{n} photo de l’emplacement', '{n} photos de l’emplacement')] as const] : []),
               [t('Page {n} — {titre}', { n: pg.invest, titre: t('Investissement') }), t('Le détail des postes, le budget reconstitué, le plan de financement')],
               [t('Page {n} — {titre}', { n: pg.exploit, titre: t('Exploitation') }), t('Le compte d’exploitation prévisionnel, du CA au résultat, projeté sur trois ans')],
               [t('Page {n} — {titre}', { n: pg.ref, titre: t('Référentiel') }), t('Les normes du réseau appliquées à ce calcul')],
               ...(typeDoss ? [] : [[t('Page {n} — {titre}', { n: pg.cat, titre: t('Catalogue des postes') }), t('Le détail ligne à ligne de chaque poste du budget')] as const]),
               ...(files.length ? [[t('Page {n} — {titre}', { n: pgAnnexes, titre: t('Annexes') }), plur(files.length, '{n} pièce jointe — devis, factures, documents — reproduite intégralement à la suite', '{n} pièces jointes — devis, factures, documents — reproduites intégralement à la suite')] as const] : [])] as readonly (readonly [string, string])[]).map(([g, dsc]) => (
              <div key={g} style={{ display: 'flex', gap: 16, padding: '7px 0', borderBottom: `1px solid ${RULE}`, fontSize: '10.5px' }}>
                <span style={{ flex: '0 0 auto', width: 190, color: MUTED }}>{g}</span>
                <span style={{ flex: 1, minWidth: 0, color: INK }}>{dsc}</span>
              </div>
            ))}
          </div>
          )}
        </Page>

        {synthese ? null : <>

        {/* ————— 2 · Implantation (pas dans le dossier type : le lieu n'y est pas nommé) ————— */}
        {!typeDoss && <Page n={pg.impl} np={np} titre={t('Implantation')} nom={nom}>
          <H2>{t('Implantation')}</H2>
          <p style={{ fontSize: '10px', color: MUTED, lineHeight: 1.6, margin: '0 0 4px', maxWidth: '92ch' }}>
            {t("La fiche du dossier, telle qu'elle est saisie dans le CRM. Les surfaces et le plan de CA sont les deux sources du reste du document : tout le budget et tout le compte d'exploitation en découlent.")}
          </p>
          {SECTIONS.map((s) => (
            <div key={s.id} style={{ breakInside: 'avoid' }}>
              <H3>{t(s.titre)}</H3>
              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', columnGap: 26 }}>
                {s.champs.map((ch) => <Ligne key={ch[0]} lib={t(ch[1])} val={valeur(ch)} />)}
              </div>
            </div>
          ))}
        </Page>}

        {/* ————— Photos de l'emplacement (seulement s'il y en a) ————— */}
        {photos.length > 0 && (
          <Page n={pg.photos} np={np} titre={t('Photos')} nom={nom} pied={pied}>
            <H2>{t("Photos de l'emplacement")}</H2>
            <p style={{ fontSize: '10px', color: MUTED, lineHeight: 1.6, margin: '0 0 10px', maxWidth: '92ch' }}>
              {t("Façade, intérieur, environnement : l'emplacement tel qu'il est aujourd'hui.")}
            </p>
            {/* Deux colonnes ; la hauteur des vignettes suit le nombre de photos pour
                que la page reste UNE page : 1-2 photos → grandes, 5-6 → compactes. */}
            {(() => {
              // Une photo de boutique est presque toujours en paysage : jusqu'à deux,
              // on les garde en pleine largeur l'une sous l'autre ; au-delà, deux colonnes.
              const cols = photos.length <= 2 ? 1 : 2
              const rows = Math.ceil(photos.length / cols)
              const h = cols === 1 ? (rows === 1 ? '150mm' : '112mm') : rows === 2 ? '96mm' : '64mm'
              return (
                <div style={{ display: 'grid', gridTemplateColumns: cols === 1 ? '1fr' : '1fr 1fr', gap: '6mm' }}>
                  {photos.map((f) => (
                    <figure key={f.id} style={{ margin: 0, breakInside: 'avoid' }}>
                      <div style={{ height: h, background: `#F4EFE8 center/cover no-repeat url("${f.url}")`, borderRadius: 4, border: `1px solid ${RULE}` }} />
                      <figcaption style={{ fontSize: '9.5px', color: MUTED, marginTop: 4, lineHeight: 1.3 }}>{tx(f.name)}</figcaption>
                    </figure>
                  ))}
                </div>
              )
            })()}
          </Page>
        )}

        {/* ————— Investissement ————— */}
        <Page n={pg.invest} np={np} titre={t('Investissement')} nom={nom} pied={pied}>
          <H2>{t('Investissement')}</H2>
          <p style={{ fontSize: '10px', color: MUTED, lineHeight: 1.6, margin: '0 0 4px', maxWidth: '92ch' }}>
            {t("Chaque poste vaut la somme de ses lignes de catalogue (quantité × prix net). Les postes d'un module non activé dans le compteur de surfaces sont barrés : ils ne comptent pas dans ce dossier.")}
          </p>
          <H3>{t('Détail des postes')}</H3>
          <div style={{ display: 'flex', gap: 10, fontSize: '8.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: FAINT, fontWeight: 700, paddingBottom: 4, borderBottom: `1px solid ${RULE}` }}>
            <span style={{ flex: 1 }}>{t('Poste')}</span>
            <span style={{ flex: '0 0 auto', width: 80, textAlign: 'center' }}>{t('Financement')}</span>
            <span style={{ flex: '0 0 auto', width: 84, textAlign: 'right' }}>{t('Référentiel')}</span>
            <span style={{ flex: '0 0 auto', width: 84, textAlign: 'right' }}>{t('Retenu')}</span>
            <span style={{ flex: '0 0 auto', width: 62, textAlign: 'right' }}>{t('Source')}</span>
          </div>
          {/* La provision à 0 % (référentiel) ne s'écrit pas : une ligne « 0 € » n'apprend rien. */}
          {c.postes.filter((x) => !(x.p.code === 'provision' && sansProv)).map(({ p, exclu, ref, retenu, ovr }) => {
            const isProv = p.code === 'provision'
            return (
              <div key={p.code} style={{ display: 'flex', alignItems: 'baseline', gap: 10, padding: '2px 0', borderBottom: '1px solid #F7F4EE', opacity: exclu ? 0.5 : 1 }}>
                <span style={{ flex: 1, minWidth: 0 }}>
                  <span style={{ fontSize: '11px', fontWeight: 600 }}>{tx(p.libelle)}</span>
                  <span style={{ display: 'block', fontSize: '9px', color: FAINT, lineHeight: 1.25, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                    {/* Le devis derrière le chiffre remplace « N lignes au catalogue » :
                        qui, quel numéro, et à quelle annexe le lire — sur UNE ligne,
                        la page n'a pas de marge pour une deuxième. */}
                    {(() => {
                      const iAnn = files.findIndex((f) => f.key === 'poste:' + p.code)
                      const devis = ovr && !exclu ? [ovr.fournisseur, ovr.devisNo ? refDevis(src(ovr.source), ovr.devisNo) : '', iAnn >= 0 ? t('annexe {n}', { n: iAnn + 1 }) : ''].filter(Boolean).join(' · ') : ''
                      if (devis) return <span style={{ color: MUTED }}>{devis}</span>
                      return isProv ? t('provision pour imprévus — {x} du budget', { x: pct(eff('provision_pct'), 1) }) : plur(p.lignes.length, '{n} ligne au catalogue', '{n} lignes au catalogue')
                    })()}
                    {exclu ? ' — ' + t('module non activé') : ''}
                  </span>
                </span>
                <span style={{ flex: '0 0 auto', width: 80, textAlign: 'center', fontSize: '9px', color: MUTED }}>{finLbl[p.financement] ? t(finLbl[p.financement]) : p.financement}</span>
                <span style={{ flex: '0 0 auto', width: 84, textAlign: 'right', fontSize: '10.5px', color: ovr ? FAINT : INK, fontWeight: ovr ? 400 : 700, fontVariantNumeric: 'tabular-nums', textDecoration: exclu ? 'line-through' : 'none' }}>{fmtE(ref)}</span>
                <span style={{ flex: '0 0 auto', width: 84, textAlign: 'right', fontSize: '11px', fontWeight: 700, fontVariantNumeric: 'tabular-nums', color: ovr ? ACCENT : INK, textDecoration: exclu ? 'line-through' : 'none' }}>{exclu ? '—' : fmtE(retenu)}</span>
                <span style={{ flex: '0 0 auto', width: 62, textAlign: 'right', fontSize: '9px', color: ovr ? ACCENT : FAINT }}>{exclu ? '' : ovr ? src(ovr.source) : isProv ? t('calculée') : t('référentiel')}</span>
              </div>
            )
          })}
          <div style={{ display: 'flex', alignItems: 'baseline', gap: 10, padding: '9px 0 0' }}>
            <b style={{ flex: 1, fontSize: '12px' }}>{sansProv ? t('Budget retenu (crédit + leasing)') : t('Budget retenu (crédit + leasing, provision incluse)')}</b>
            <span style={{ flex: '0 0 auto', width: 84, textAlign: 'right', fontSize: '10.5px', color: FAINT, fontVariantNumeric: 'tabular-nums' }}>{fmtE(c.budgetRef)}</span>
            <span style={{ flex: '0 0 auto', width: 84, textAlign: 'right', fontSize: '13.5px', fontWeight: 700, color: ACCENT, fontVariantNumeric: 'tabular-nums' }}>{fmtE(c.budget)}</span>
            <span style={{ flex: '0 0 auto', width: 62 }} />
          </div>
          {nbPostesAff > 0 && (
            <div style={{ fontSize: '9.5px', color: MUTED, marginTop: 4 }}>
              {plur(nbPostesAff, '{n} poste sur devis ou facture : le budget retenu s’écarte du référentiel de', '{n} postes sur devis ou facture : le budget retenu s’écarte du référentiel de')} <b style={{ color: c.budget - c.budgetRef < 0 ? '#1A6629' : ACCENT }}>{c.budget - c.budgetRef < 0 ? '−' : '+'} {fmtE(Math.abs(c.budget - c.budgetRef))}</b>. {t('Apport exigé et endettement sont calculés sur le retenu.')}
            </div>
          )}

          <div style={{ marginTop: 20, breakInside: 'avoid' }}>
            <H3>{t('Plan de financement')}</H3>
            <Ligne lib={t('Crédit bancaire')} sub={sansProv ? t('postes financés par emprunt') : t('postes financés par emprunt, provision incluse')} val={fmtE(c.credit)} />
            <Ligne lib={t('Leasing matériel')} sub={t('postes financés en leasing')} val={fmtE(c.leasing)} />
            <Ligne lib={t('Garantie locative')} sub={num(v.garantie_locative) > 0 ? t('produit bancaire, celle du bail') : t('produit bancaire, référentiel réseau')} val={fmtE(c.garantie)} />
            <Ligne lib={t('Ligne de crédit opérationnelle')} sub={t('produit bancaire, sans apport')} val={fmtE(c.ligneCredit)} />
            <Ligne lib={t('Investissement global du projet')} sub={t('budget retenu + produits bancaires — le total du DIP')} val={fmtE(c.global)} fort />
            <Ligne lib={t('Apport exigé')} sub={t('quotités du réseau : {a} sur le crédit, {b} sur le leasing', { a: pct(eff('apport_credit_pct'), 0), b: pct(eff('apport_leasing_pct'), 0) })} val={fmtE(c.apport)} fort />
            <Ligne lib={t('Apport du candidat')} sub={t('fonds propres annoncés')} val={v.apport_candidat == null || String(v.apport_candidat) === '' ? <Vide /> : fmtE(num(v.apport_candidat))} />
            {/* Sans sous-texte : la phrase « complément consenti par le réseau si
                l'apport ne couvre pas l'exigence » a été retirée de tous les
                dossiers (décision client, oct. 2026). */}
            <Ligne lib={t('Prêt de la marque')} val={fmtE(c.pret)} />
            <Ligne lib={t('Charge mensuelle')} sub={t('crédit + leasing + prêt de la marque')} val={fmtE(c.charge)} fort />
            {/* Le dépassement se dit DANS la ligne, pas dans un encart : la page
                doit tenir sur une feuille même quand tout y est. */}
            <Ligne lib={t('Taux d’endettement (leasing exclu)')}
              sub={c.endet > plafond ? t('DÉPASSE le plafond réseau de {x} — apport supérieur, budget revu ou dérogation écrite', { x: pct(plafond, 0) }) : t('plafond réseau : {x}', { x: pct(plafond, 0) })}
              val={pct(c.endet)} fort couleur={c.endet > plafond ? ACCENT : '#1A6629'} />
          </div>
        </Page>

        {/* ————— 4 · Exploitation ————— */}
        <Page n={pg.exploit} np={np} titre={t('Exploitation')} nom={nom} pied={pied}>
          <H2>{t("Compte d'exploitation prévisionnel")}</H2>
          <p style={{ fontSize: '10px', color: MUTED, lineHeight: 1.6, margin: '0 0 4px', maxWidth: '92ch' }}>
            {t("Les pourcentages viennent du référentiel réseau (page {ref}) et s'appliquent au CA annuel plan du dossier ; le loyer est celui du bail, la charge financière celle du plan de financement. Une ligne « réel du projet » remplace le % réseau quand un contrat ou un devis existe.", { ref: pg.ref })}
          </p>
          <p style={{ fontSize: '10px', color: MUTED, lineHeight: 1.6, margin: '0 0 4px', maxWidth: '92ch' }}>
            {t("Montée en charge du réseau : {a} du CA plan la première année, {b} la deuxième, {c} la troisième, le plan à partir de la quatrième. Les pourcentages suivent le CA de l'année ; le loyer du bail, les réels saisis en euros et la charge financière restent fixes.", { a: pct(c.annees[0]?.pct ?? 0, 0), b: pct(c.annees[1]?.pct ?? 0, 0), c: pct(c.annees[2]?.pct ?? 0, 0) })}
          </p>
          {caA <= 0 ? (
            <div style={{ marginTop: 12, borderLeft: `3px solid ${APRICOT}`, background: '#FBF8F3', padding: '11px 15px', fontSize: '10.5px', lineHeight: 1.65, color: '#5C5950' }}>
              {typeDoss ? t("Le CA annuel plan n'est pas renseigné sur l'implantation : le compte d'exploitation ne peut pas être projeté.") : t("Le CA annuel plan n'est pas renseigné (page {impl}, « Plan de CA ») : le compte d'exploitation ne peut pas être projeté.", { impl: pg.impl })}
            </div>
          ) : (
            <div style={{ marginTop: 10 }}>
              {/* Colonnes : % du CA · Plan (€ / an, vitesse de croisière) · Année 1 · 2 · 3.
                  Le « € / mois » a cédé sa place aux trois années (annotation client). */}
              <div style={{ display: 'flex', gap: 8, fontSize: '8.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: FAINT, fontWeight: 700, paddingBottom: 5, borderBottom: `1px solid ${RULE}` }}>
                <span style={{ flex: 1 }}>{t('Poste')}</span>
                <span style={{ flex: '0 0 auto', width: 50, textAlign: 'right' }}>{t('% du CA')}</span>
                <span style={{ flex: '0 0 auto', width: 86, textAlign: 'right' }}>{t('Plan')} <span style={{ textTransform: 'none', letterSpacing: 0 }}>{t('€ / an')}</span></span>
                {c.annees.map((a) => <span key={a.n} style={{ flex: '0 0 auto', width: 78, textAlign: 'right' }}>{t('Année {n}', { n: a.n })}<span style={{ display: 'block', textTransform: 'none', letterSpacing: 0, fontWeight: 500 }}>{t('{x} du plan', { x: pct(a.pct, 0) })}</span></span>)}
              </div>
              {([
                [t('Chiffre d’affaires (plan)'), t('CA annuel plan du dossier'), pct(100, 0), caA, c.annees.map((a) => a.caA), { fort: true }],
                // La structure du référentiel : rubrique (total), ses postes en retrait, sous-totaux par formule.
                ...c.pnl.flatMap((it): LignePdf[] => it.kind === 'rubrique'
                  ? [[tx(it.libelle), '', partCA(it.retenuAn), -it.retenuAn, c.annees.map((a) => -(a.parCle[it.key] ?? 0)), { neg: true, fort: true }],
                     ...it.lignes.map((x): LignePdf => [tx(x.lib),
                       x.poste.special === 'loyer'
                         ? (x.duBail ? t('bail du dossier (réel, pas un pourcentage)') : t('bail non renseigné — estimation au % réseau ({x})', { x: pct(x.refPct, 1) }))
                         : x.ovr ? t('réel du projet ({source}) — référentiel : {x} soit {y}', { source: src(x.ovr.source), x: pct(x.refPct, 1), y: fmtE(x.refAn) }) : t('{x} du CA — référentiel réseau', { x: pct(x.refPct, 1) }) + (x.poste.pcmn ? ` · ${t('PCMN')} ${x.poste.pcmn}` : ''),
                       partCA(x.retenuAn), -x.retenuAn, c.annees.map((a) => -(a.parCle[x.k] ?? 0)), { neg: true, retrait: true }])]
                  : [[tx(it.libelle), formule(it), partCA(it.retenuAn), it.retenuAn, c.annees.map((a) => a.parCle[it.key] ?? 0), { fort: true, couleur: ACCENT }]]),
                [tx(lbl.ebitda), t('chiffre d’affaires − toutes les rubriques — référentiel seul : {x}', { x: partCA(c.ebitdaRef) }), partCA(c.ebitda), c.ebitda, c.annees.map((a) => a.ebitda), { fort: true, couleur: c.ebitda >= 0 ? '#1A6629' : ACCENT }],
                [t('Charge financière'), t('crédit + leasing + prêt de la marque'), partCA(c.finA), -c.finA, c.annees.map((a) => -a.finA), { neg: true }],
                [tx(lbl.resultat), t('{ebitda} − charge financière', { ebitda: tx(lbl.ebitda) }), partCA(c.resultat), c.resultat, c.annees.map((a) => a.resultat), { fort: true, couleur: c.resultat >= 0 ? '#1A6629' : ACCENT }],
              ] as LignePdf[]).map(([lib, sub, pc, an, ans, op], i) => {
                const montant = (x: number, fort: boolean, couleur?: string) => (
                  <span style={{ fontSize: fort ? '10.5px' : '10px', fontWeight: fort ? 700 : 500, color: couleur ?? (fort ? INK : MUTED), fontVariantNumeric: 'tabular-nums' }}>{op.neg || x < 0 ? <>&minus;&nbsp;{fmtE(Math.abs(x))}</> : fmtE(Math.abs(x))}</span>
                )
                return (
                <div key={i} style={{ display: 'flex', alignItems: 'baseline', gap: 8, padding: op.fort ? '5px 0' : '3px 0', paddingLeft: op.retrait ? 14 : 0, borderBottom: `1px solid ${op.fort ? RULE : '#F7F4EE'}` }}>
                  <span style={{ flex: 1, minWidth: 0 }}>
                    <span style={{ fontSize: op.fort ? '11px' : '10.5px', fontWeight: op.fort ? 700 : 500, color: op.couleur ?? INK }}>{lib}</span>
                    {sub && <span style={{ display: 'block', fontSize: '8.5px', color: FAINT, lineHeight: 1.2, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{sub}</span>}
                  </span>
                  <span style={{ flex: '0 0 auto', width: 50, textAlign: 'right', fontSize: '9.5px', color: MUTED, fontVariantNumeric: 'tabular-nums' }}>{pc}</span>
                  <span style={{ flex: '0 0 auto', width: 86, textAlign: 'right', fontSize: op.fort ? '11.5px' : '10.5px', fontWeight: 700, color: op.couleur ?? INK, fontVariantNumeric: 'tabular-nums' }}>{op.neg || an < 0 ? <>&minus;&nbsp;{fmtE(Math.abs(an))}</> : fmtE(Math.abs(an))}</span>
                  {ans.map((x, j) => (
                    <span key={j} style={{ flex: '0 0 auto', width: 78, textAlign: 'right' }}>
                      {/* Un résultat qui bascule en négatif sur une année se voit : bordeaux. */}
                      {montant(x, !!op.fort, op.couleur && !op.neg ? (x >= 0 ? op.couleur : ACCENT) : undefined)}
                    </span>
                  ))}
                </div>
                )
              })}
            </div>
          )}
        </Page>

        {/* ————— 5 · Référentiel réseau ————— */}
        <Page n={pg.ref} np={np} titre={t('Référentiel réseau')} nom={nom} pied={pied}>
          <H2>{t('Référentiel réseau')}</H2>
          <p style={{ fontSize: '10px', color: MUTED, lineHeight: 1.6, margin: '0 0 4px', maxWidth: '92ch' }}>
            {t('Fixe pour toutes les implantations, réglé une fois : ce sont les normes appliquées au calcul des pages {a} et {b}. Elles ne se surchargent pas dossier par dossier — deux emplacements comparés le sont donc à conditions égales.', { a: pg.invest, b: pg.exploit })}
          </p>
          <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', columnGap: 26 }}>
            {groupesRef.map(([titre, items]) => (
              <div key={titre} style={{ breakInside: 'avoid' }}>
                <H3>{t(titre)}</H3>
                {items.filter(([k]) => !(k === 'provision_pct' && sansProv)).map(([k, lib, unit]) => <Ligne key={k} lib={t(lib)} val={<>{nf(eff(k), Number.isInteger(eff(k)) ? 0 : 1)} <span style={{ fontWeight: 500, color: MUTED, fontSize: '9.5px' }}>{t(unit)}</span></>} />)}
              </div>
            ))}
            {/* Le compte de résultat réseau : la structure en % du CA, rubrique par rubrique. */}
            <div style={{ breakInside: 'avoid' }}>
              <H3>{t('Compte de résultat réseau (% du CA)')}</H3>
              {c.pnl.map((it) => it.kind === 'rubrique' ? (
                <div key={it.key}>
                  <Ligne lib={tx(it.libelle)} val={caA > 0 ? pct(it.refAn / caA * 100) : pct(it.lignes.reduce((s, x) => s + x.refPct, 0))} fort />
                  {it.lignes.map((x) => <Ligne key={x.k} lib={tx(x.lib)} sub={[x.poste.pcmn ? `${t('PCMN')} ${x.poste.pcmn}` : '', x.poste.gestion ? tx(x.poste.gestion) : ''].filter(Boolean).join(' · ') || undefined} val={x.poste.special === 'loyer' ? <span style={{ fontWeight: 500, color: MUTED, fontSize: '9.5px' }}>{t('bail · {x} à défaut', { x: pct(x.refPct, 1) })}</span> : pct(x.refPct)} />)}
                </div>
              ) : (
                <Ligne key={it.key} lib={tx(it.libelle)} sub={formule(it)} val={caA > 0 ? pct(it.refAn / caA * 100) : '—'} fort couleur={ACCENT} />
              ))}
            </div>
          </div>
          {/* Pas dans le dossier type : neuf lignes « à nommer au dossier » n'apprennent
              rien au candidat, et le catalogue auquel elles renvoient n'y est pas. */}
          {!typeDoss && d.reseau.fournisseurs.length > 0 && (
            <div style={{ marginTop: 16, breakInside: 'avoid' }}>
              <H3>{t('Fournisseurs imposés du réseau')}</H3>
              <p style={{ fontSize: '9.5px', color: FAINT, lineHeight: 1.5, margin: '0 0 4px' }}>{t("Les lignes du catalogue (page {n}) s'y réfèrent corps de métier par corps de métier.", { n: pg.cat })}</p>
              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', columnGap: 26 }}>
                {d.reseau.fournisseurs.map((f) => (
                  <Ligne key={f.corps} lib={tx(f.libelle)} val={f.entreprise ? <>{f.entreprise}</> : <span style={{ color: FAINT, fontStyle: 'italic', fontWeight: 400 }}>{t('à nommer au dossier')}</span>} />
                ))}
              </div>
            </div>
          )}
        </Page>

        {/* ————— 6 · Catalogue des postes (pas dans le dossier type) ————— */}
        {!typeDoss && <Page n={pg.cat} np={np} titre={t('Catalogue des postes')} nom={nom} flow>
          <H2>{t('Catalogue des postes')}</H2>
          <p style={{ fontSize: '10px', color: MUTED, lineHeight: 1.6, margin: '0 0 4px', maxWidth: '92ch' }}>
            {t("Le détail ligne à ligne de chaque poste du budget de la page {n} : c'est ici que se lit d'où vient chaque euro.", { n: pg.invest })}
          </p>
          {c.postes.filter((r) => r.p.code !== 'provision').map(({ p, exclu, ref: brut }) => (
            <div key={p.code} style={{ marginTop: 13, breakInside: 'avoid', opacity: exclu ? 0.5 : 1 }}>
              <div style={{ display: 'flex', alignItems: 'baseline', gap: 10, borderBottom: `1px solid ${RULE}`, paddingBottom: 4 }}>
                <b style={{ flex: 1, minWidth: 0, fontSize: '11.5px' }}>{tx(p.libelle)}{exclu ? <span style={{ fontWeight: 500, color: FAINT }}> — {t('module non activé')}</span> : ''}</b>
                <span style={{ flex: '0 0 auto', width: 96, textAlign: 'right', fontSize: '11.5px', fontWeight: 700, fontVariantNumeric: 'tabular-nums' }}>{fmtE(brut)}</span>
              </div>
              {p.lignes.length === 0
                ? <div style={{ fontSize: '9.5px', color: FAINT, padding: '5px 0' }}>{t('Aucune ligne au catalogue — montant forfaitaire du poste.')}</div>
                : p.lignes.map((l) => (
                  <div key={l.id} style={{ display: 'flex', alignItems: 'baseline', gap: 10, padding: '3.5px 0', borderBottom: '1px solid #FAF8F4', fontSize: '10px' }}>
                    <span style={{ flex: 1, minWidth: 0 }}>
                      {tx(l.produit)}
                      {(l.modele || l.fournisseur) && <span style={{ color: FAINT }}> — {[l.modele, l.fournisseur ? tx(corpsLbl[l.fournisseur] ?? l.fournisseur) : ''].filter(Boolean).join(' · ')}</span>}
                    </span>
                    <span style={{ flex: '0 0 auto', width: 40, textAlign: 'right', color: MUTED, fontVariantNumeric: 'tabular-nums' }}>× {nf(l.qty, Number.isInteger(l.qty) ? 0 : 2)}</span>
                    <span style={{ flex: '0 0 auto', width: 78, textAlign: 'right', color: MUTED, fontVariantNumeric: 'tabular-nums' }}>{fmtE(l.prixNet)}</span>
                    <span style={{ flex: '0 0 auto', width: 88, textAlign: 'right', fontWeight: 700, fontVariantNumeric: 'tabular-nums' }}>{fmtE(l.qty * l.prixNet)}</span>
                  </div>
                ))}
            </div>
          ))}
        </Page>}

        {/* ————— 7 · Annexes : sommaire, puis chaque pièce page à page ————— */}
        {files.length > 0 && (
          <Page n={pgAnnexes} np={np} titre={t('Annexes')} nom={nom}>
            <H2>{t('Annexes')}</H2>
            <p style={{ fontSize: '10px', color: MUTED, lineHeight: 1.6, margin: '0 0 10px', maxWidth: '92ch' }}>
              {t('Les pièces jointes au dossier — devis, factures, documents — reproduites intégralement à la suite de cette page, dans l’ordre ci-dessous. Les montants retenus en page {n} renvoient à leur annexe.', { n: pg.invest })}
            </p>
            <div style={{ display: 'flex', gap: 10, fontSize: '8.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: FAINT, fontWeight: 700, paddingBottom: 4, borderBottom: `1px solid ${RULE}` }}>
              <span style={{ flex: '0 0 auto', width: 28 }}>{t('N°')}</span>
              <span style={{ flex: 1 }}>{t('Pièce')}</span>
              <span style={{ flex: '0 0 auto', width: 140 }}>{t('Fournisseur')}</span>
              <span style={{ flex: '0 0 auto', width: 130 }}>{t('Référence')}</span>
              <span style={{ flex: '0 0 auto', width: 44, textAlign: 'right' }}>{t('Pages')}</span>
            </div>
            {files.map((f, i) => {
              const ti = pieceTitre(f)
              const et = ax.etats.find((e) => e.fileId === f.id)
              return (
                <div key={f.id} style={{ display: 'flex', alignItems: 'baseline', gap: 10, padding: '4px 0', borderBottom: '1px solid #F7F4EE' }}>
                  <span style={{ flex: '0 0 auto', width: 28, fontSize: '11px', fontWeight: 700, color: ACCENT }}>{i + 1}</span>
                  <span style={{ flex: 1, minWidth: 0 }}>
                    <span style={{ fontSize: '11px', fontWeight: 600 }}>{ti.poste}</span>
                    <span style={{ display: 'block', fontSize: '9px', color: FAINT, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{f.id < 0 ? t(f.name) : f.name}{et?.erreur ? <span style={{ color: ACCENT }}> — {t('{e}, non reproduite', { e: t(et.erreur) })}</span> : ''}</span>
                  </span>
                  <span style={{ flex: '0 0 auto', width: 140, fontSize: '10.5px', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{ti.fournisseur || <span style={{ color: FAINT }}>—</span>}</span>
                  <span style={{ flex: '0 0 auto', width: 130, fontSize: '10.5px', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{ti.devisNo ? refDevis(ti.source, ti.devisNo) : <span style={{ color: FAINT }}>—</span>}</span>
                  <span style={{ flex: '0 0 auto', width: 44, textAlign: 'right', fontSize: '10.5px', fontVariantNumeric: 'tabular-nums', color: MUTED }}>{et ? (et.nbPages || '—') : '…'}</span>
                </div>
              )
            })}
            {!ax.pret && <div style={{ fontSize: '9.5px', color: FAINT, marginTop: 10 }}>{t('Lecture des pièces en cours — le bouton « Enregistrer en PDF » s’activera quand toutes les pages seront prêtes.')}</div>}
          </Page>
        )}
        {ax.pages.map((pa) => {
          const f = files.find((x) => x.id === pa.fileId)
          const ti = f ? pieceTitre(f) : { poste: '', fournisseur: '', devisNo: '', source: '' }
          const desc = [ti.poste, ti.fournisseur, ti.devisNo ? refDevis(ti.source, ti.devisNo) : ''].filter(Boolean).join(' · ')
          // Le numéro de page d'abord : si l'en-tête doit se tronquer, c'est la
          // description qui perd sa fin, jamais le repère « 3/3 ».
          const titre = t('Annexe {n} · page {p}/{total} — {desc}', { n: pa.annexe, p: pa.page, total: pa.nbPages, desc })
          return (
            <Page key={`${pa.fileId}-${pa.page}`} n={pgAnnexes} np={np} titre={titre} nom={nom} annexe>
              {pa.src
                ? <img src={pa.src} alt={titre} style={{ position: 'absolute', inset: 0, width: '100%', height: '100%', objectFit: 'contain', objectPosition: 'top center' }} />
                : <div style={{ fontSize: '10px', color: FAINT, padding: 20 }}>{t('Page {p} non rendue — consultez la pièce originale.', { p: pa.page })}</div>}
            </Page>
          )
        })}
        </>}
      </div>
    </div>
    </Ctx.Provider>,
    document.body,
  )
}
