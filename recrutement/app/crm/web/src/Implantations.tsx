import { useEffect, useMemo, useState } from 'react'
import {
  listImplantations, getImplantation, saveImplantation, saveImplReseau, listConsultantNames,
  addImplLigne, updateImplLigne, deleteImplLigne, publishImplScenario, saveImplPoste,
  type ImplListItem, type Implantation, type ImplFour, type ImplReseau, type ImplRefPoste,
} from './api'
import type { Candidate } from './data'

/* Back-office des implantations — maquette v4 validée (livraison-implantations.zip).
 * Une seule vue « dossier » (le spécifique) ; le référentiel réseau (fixe pour
 * toutes les implantations) vit dans son onglet dédié (accès via la synthèse).
 * Chaque champ affiche sa colonne crm_loc_… — toutes les implantations
 * suivent le référentiel réseau (pas de surcharge locale). */

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"
const card: React.CSSProperties = { background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '20px 24px', marginBottom: 14, scrollMarginTop: 14 }
const mono: React.CSSProperties = { fontFamily: 'ui-monospace,SFMono-Regular,Menlo,monospace', fontSize: '10.5px', color: '#B08A8F', fontWeight: 400 }
const introS: React.CSSProperties = { fontSize: '12px', color: '#8A847C', lineHeight: 1.55, margin: '6px 0 14px', maxWidth: '92ch' }
const inpS: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '13.5px', fontWeight: 600, color: '#232220', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 9, padding: '9px 11px' }
const th: React.CSSProperties = { fontSize: '9.5px', letterSpacing: '.08em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, textAlign: 'left', padding: '0 8px 7px 0', borderBottom: '1px solid #EFEAE2' }
const td: React.CSSProperties = { padding: '8px 8px 8px 0', borderBottom: '1px solid #F5F1EA', fontSize: '12.5px', verticalAlign: 'middle' }

type Champ = [string, string, 'text' | 'num' | 'money' | 'pct' | 'bool' | 'date' | 'select' | 'calc' | 'json' | 'consultant', string, string, string[]?]
type Section = { id: string; titre: string; table: string; intro: string; champs: Champ[] }

const OPT: Record<string, string> = {
  prospect: 'Prospect', signe: 'Signé', en_travaux: 'En travaux', ouvert: 'Ouvert', ferme: 'Fermé',
  centre_ville: 'Centre-ville', peripherie: 'Périphérie', retail_park: 'Retail park', gare: 'Gare', galerie: 'Galerie',
  casco: 'Casco', renover: 'À rénover', reprise: 'Reprise', commercial_9ans: 'Commercial 9 ans',
  commercial_3_6_9: 'Commercial 3-6-9', precaire: 'Précaire', gestion: 'Contrat de gestion',
  BE: 'Belgique', FR: 'France', LU: 'Luxembourg', NL: 'Pays-Bas',
  A_parcours_paye: 'A — parcours payé', B_heures_libres: 'B — heures libres',
  reseau_moyen: 'Moyenne réseau', boutique_comparable: 'Boutique comparable', etude_locale: 'Étude locale', manuel: 'Manuel',
}

const SECTIONS: Section[] = [
  {
    id: 'identification', titre: 'Identification', table: 'crm_loc',
    intro: "Clé de l'implantation et rattachement au dossier candidat.",
    champs: [
      ['code', 'Code interne', 'text', '', 'Clé métier unique, format LAB-VILLE-NN.'],
      ['nom', 'Nom du point de vente', 'text', '', "Repris en tête du dossier d'investissement."],
      ['statut', 'Statut', 'select', '', '', ['prospect', 'signe', 'en_travaux', 'ouvert', 'ferme']],
      ['responsable', 'Responsable réseau', 'consultant', '', 'Interlocuteur franchiseur qui suit le dossier.'],
    ],
  },
  {
    id: 'adresse', titre: 'Adresse & zone de chalandise', table: 'crm_loc',
    intro: "Localisation physique et qualification de la zone.",
    champs: [
      ['adresse', 'Adresse', 'text', '', ''],
      ['code_postal', 'Code postal', 'text', '', ''],
      ['ville', 'Ville', 'text', '', ''],
      ['pays', 'Pays', 'select', '', '', ['BE', 'FR', 'LU', 'NL']],
      ['zone_type', 'Type d’emplacement', 'select', '', 'Détermine le benchmark de CA par défaut.', ['centre_ville', 'peripherie', 'retail_park', 'gare', 'galerie']],
      ['zone_habitants', 'Zone de chalandise', 'num', 'habitants', 'Population à dix minutes en voiture.'],
      ['flux_pietons', 'Flux piéton', 'num', '/ jour', ''],
      ['parking', 'Parking à moins de 100 m', 'bool', '', ''],
      ['concurrents_500m', 'Concurrents directs', 'num', '< 500 m', ''],
    ],
  },
  {
    id: 'surfaces', titre: 'Surfaces — le compteur', table: 'crm_loc',
    intro: "LA source des m², des modules et de l'état du local — saisis ici et nulle part ailleurs. Le simulateur reconstruit le budget depuis ces valeurs.",
    champs: [
      ['surface_totale_m2', 'Surface totale', 'num', 'm²', 'Fourchette du concept : 120 à 200 m² hors modules.'],
      ['surface_vente_m2', 'Salle de vente', 'num', 'm²', 'Plafonnée à 25 m² par le concept.'],
      ['surface_labo_m2', 'Laboratoire', 'calc', 'm²', 'Calculé : totale − vente − réserve.'],
      ['surface_reserve_m2', 'Réserve & vestiaires', 'num', 'm²', ''],
      ['terrasse_m2', 'Terrasse', 'num', 'm²', 'Zéro si aucune.'],
      ['module_cafe', 'Module AtelierCafé', 'bool', '', 'Ajoute 50 m² et active son poste budgétaire.'],
      ['module_producteur', 'Module Producteur Franchisé', 'bool', '', 'Ajoute 50 m² de laboratoire.'],
      ['etat_local', 'État du local', 'select', '', 'Préremplit le diagnostic des travaux.', ['casco', 'renover', 'reprise']],
      ['hauteur_plafond_m', 'Hauteur sous plafond', 'num', 'm', ''],
      ['vitrine_ml', 'Linéaire de vitrine', 'num', 'm', ''],
      ['puissance_elec_kva', 'Puissance électrique', 'num', 'kVA', 'Four + froid négatif : au moins 60 kVA.'],
      ['evacuation_ok', 'Évacuation aux normes', 'bool', '', ''],
      ['extraction_ok', 'Extraction aux normes', 'bool', '', ''],
    ],
  },
  {
    id: 'bail', titre: 'Bail & occupation', table: 'crm_loc',
    intro: "Le loyer entre dans le compte d'exploitation ; la garantie locative est relue par le financement — jamais ressaisie.",
    champs: [
      ['loyer_mensuel', 'Loyer mensuel', 'money', '€', 'Hors charges, hors TVA.'],
      ['charges_mensuelles', 'Charges locatives', 'money', '€', ''],
      ['garantie_locative', 'Garantie locative', 'money', '€', 'Produit bancaire, hors investissement.'],
      ['bail_type', 'Type de bail', 'select', '', '', ['commercial_9ans', 'commercial_3_6_9', 'precaire', 'gestion']],
      ['bail_debut', 'Début du bail', 'date', '', ''],
      ['bail_duree_mois', 'Durée du bail', 'num', 'mois', ''],
      ['indexation_pct', 'Indexation annuelle', 'pct', '%', ''],
      ['droit_au_bail', 'Droit au bail', 'money', '€', 'Zéro si local libre.'],
      ['pas_de_porte', 'Pas-de-porte', 'money', '€', 'Zéro si local libre.'],
    ],
  },
  {
    id: 'ca', titre: 'Plan de CA (benchmark)', table: 'crm_loc',
    intro: "LA source du chiffre d'affaires. Compte d'exploitation, ligne de crédit et endettement le lisent — jamais ressaisi.",
    champs: [
      ['benchmark_source', 'Source du benchmark', 'select', '', '', ['reseau_moyen', 'boutique_comparable', 'etude_locale', 'manuel']],
      ['benchmark_ref', 'Boutique de référence', 'text', '', 'Si source = boutique comparable.'],
      ['ca_m2_vente', 'CA par m² de vente', 'money', '€ / m² / an', ''],
      ['ticket_moyen', 'Ticket moyen', 'money', '€', ''],
      ['clients_jour', 'Clients par jour', 'num', '/ jour', ''],
      ['jours_ouverture_an', 'Jours d’ouverture', 'num', '/ an', 'Typiquement 310.'],
      ['ca_annuel_plan', 'CA annuel plan', 'money', '€', 'Assiette de tout le compte d’exploitation.'],
      ['ca_mensuel_plan', 'CA mensuel plan', 'calc', '€', 'Calculé : CA annuel ÷ 12.'],
      ['ca_rampe_mois', 'Montée en charge', 'num', 'mois', ''],
    ],
  },
  // « Calendrier & formation » et « Fournisseurs de la zone » retirés de
  // l'écran (décision client) — leurs colonnes crm_loc_* restent en base.
]

const fmtE = (n: number) => new Intl.NumberFormat('fr-BE', { maximumFractionDigits: 0 }).format(Math.round(n)) + ' €'
/** Brut d'un poste = somme de ses lignes de catalogue (sinon le montant stocké). */
const posteBrut = (p: ImplRefPoste) => (p.lignes.length ? p.lignes.reduce((s, l) => s + l.qty * l.prixNet, 0) : p.brut)
const mens = (P: number, tauxPct: number, nMois: number) => { if (P <= 0 || nMois <= 0) return 0; const t = tauxPct / 100 / 12; return t === 0 ? P / nMois : P * t / (1 - Math.pow(1 + t, -nMois)) }


/* Icônes au trait du design system (stroke, couleur courante) — pas d'emoji. */
const Ic = ({ d, size = 15 }: { d: string; size?: number }) => (
  <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.8} strokeLinecap="round" strokeLinejoin="round" style={{ flex: '0 0 auto' }}><path d={d} /></svg>
)
const IC_CHART = 'M3 3v18h18M7 14v3M12 9v8M17 5v12'
const IC_USERS = 'M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75'
const IC_GEAR = 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h0a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51h0a1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v0a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z'
const IC_SEND = 'M12 19V5M5 12l7-7 7 7'

/** Bulle d'aide — même composant que l'écran Candidats (App.tsx), redéfini
 *  ici localement (convention du fichier : pas de module d'UI partagé). */
function Help({ title, children }: { title?: string; children: React.ReactNode }) {
  const [open, setOpen] = useState(false)
  return (
    <span style={{ position: 'relative', display: 'inline-flex', verticalAlign: 'middle' }}>
      <button onClick={() => setOpen((v) => !v)} title="Aide" aria-label="Aide" style={{ width: 19, height: 19, borderRadius: '50%', border: '1px solid ' + (open ? ACCENT : 'rgba(35,34,32,.28)'), background: open ? ACCENT : '#fff', color: open ? '#fff' : '#8A847C', cursor: 'pointer', fontSize: '11.5px', fontWeight: 700, fontStyle: 'italic', fontFamily: 'Georgia,serif', lineHeight: 1, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', padding: 0 }}>i</button>
      {open && (
        <>
          <span onClick={() => setOpen(false)} style={{ position: 'fixed', inset: 0, zIndex: 79 }} />
          <span style={{ position: 'absolute', top: 'calc(100% + 8px)', left: 0, zIndex: 80, width: 'min(340px, 82vw)', background: '#fff', border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, boxShadow: '0 12px 32px rgba(28,26,24,.16)', padding: '13px 15px', fontSize: '12.5px', lineHeight: 1.6, color: '#5C5950', fontWeight: 400, textAlign: 'left' }}>
            {title && <span style={{ display: 'block', fontWeight: 700, color: '#232220', marginBottom: 5 }}>{title}</span>}
            {children}
          </span>
        </>
      )}
    </span>
  )
}

export default function Implantations({ isAdmin, candidates = [], stages = [], focusId = null, onFocusConsumed }: { isAdmin: boolean; candidates?: Candidate[]; stages?: string[]; focusId?: string | null; onFocusConsumed?: () => void }) {
  const [list, setList] = useState<ImplListItem[]>([])
  // « Ouvrir l'implantation » depuis un emplacement : on arrive directement
  // sur le bon dossier (le focus est consommé pour les visites suivantes).
  const [id, setId] = useState(focusId ?? '')
  useEffect(() => { if (focusId) onFocusConsumed?.() }, [])   // eslint-disable-line react-hooks/exhaustive-deps
  const [d, setD] = useState<Implantation | null>(null)
  const [dirty, setDirty] = useState(false)
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState('')
  const [tab, setTab] = useState<'impl' | 'invest' | 'exploit' | 'reseau' | 'catalogue'>('impl')
  const [pubBusy, setPubBusy] = useState(false)

  const [consultants, setConsultants] = useState<string[]>([])
  useEffect(() => { void listImplantations().then((l) => { setList(l); if (l.length && !id) setId(l[0].id) }); void listConsultantNames().then(setConsultants) }, [])   // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { if (id) { setD(null); setOpenSec(null); void getImplantation(id).then((x) => { setD(x); setDirty(false) }) } }, [id])   // eslint-disable-line react-hooks/exhaustive-deps

  const num = (x: unknown) => { const n = Number(x); return isFinite(n) ? n : 0 }
  // Pas de surcharge locale : toutes les implantations suivent le référentiel réseau.
  const eff = (k: string) => num(d?.reseau.ref[k])

  /* Mêmes formules que la documentation §6 (et le simulateur à terme). */
  const c = useMemo(() => {
    if (!d) return null
    const v = d.v
    const surfModules = (v.module_cafe ? 50 : 0) + (v.module_producteur ? 50 : 0)
    const surface = num(v.surface_totale_m2) + surfModules
    const labo = Math.max(0, num(v.surface_totale_m2) - num(v.surface_vente_m2) - num(v.surface_reserve_m2))
    const caM = num(v.ca_annuel_plan) / 12
    let credit = 0, leasing = 0
    for (const p of d.reseau.postes) {
      if (p.module === 'cafe' && !v.module_cafe) continue
      if (p.module === 'producteur' && !v.module_producteur) continue
      if (p.financement === 'leasing') leasing += posteBrut(p); else credit += posteBrut(p)
    }
    const provision = (credit + leasing) * eff('provision_pct') / 100
    credit += provision
    const budget = credit + leasing
    const apport = credit * eff('apport_credit_pct') / 100 + leasing * eff('apport_leasing_pct') / 100
    const pret = Math.max(0, apport - num(v.apport_candidat))
    const mCred = mens(credit * (1 - eff('apport_credit_pct') / 100), eff('credit_taux'), eff('credit_duree_mois'))
    const mLeas = mens(leasing * (1 - eff('apport_leasing_pct') / 100), eff('leasing_taux'), eff('leasing_duree_mois'))
    const mPret = mens(pret, eff('pret_marque_taux'), eff('pret_marque_duree_mois'))
    const endet = caM > 0 ? ((mCred + mPret) / caM) * 100 : 0
    return { surface, labo, caM, budget, credit, leasing, apport, pret, charge: mCred + mLeas + mPret, endet }
  }, [d])   // eslint-disable-line react-hooks/exhaustive-deps

  const patch = (fn: (x: Implantation) => void) => { setD((x) => { if (!x) return x; const y = { ...x, v: { ...x.v }, fours: [...x.fours] }; fn(y); return y }); setDirty(true) }

  /* Complétude par section (prop 3) : champs saisissables remplis / total —
   * les champs calculés et les cases oui/non ne comptent pas. */
  const compl = useMemo(() => {
    if (!d) return null
    const per: Record<string, { filled: number; total: number; missing: string[] }> = {}
    for (const s of SECTIONS) {
      const fs = s.champs.filter((ch) => ch[2] !== 'calc' && ch[2] !== 'bool')
      const missing = fs.filter((ch) => { const v = d.v[ch[0]]; return v === null || v === undefined || String(v).trim() === '' }).map((ch) => ch[1])
      per[s.id] = { filled: fs.length - missing.length, total: fs.length, missing }
    }
    let f = 0; let t = 0
    Object.values(per).forEach((p) => { f += p.filled; t += p.total })
    return { per, pct: t ? Math.round((f / t) * 100) : 0 }
  }, [d])

  // Accordéon : une section ouverte à la fois — la première incomplète à l'arrivée.
  const [openSec, setOpenSec] = useState<string | null>(null)
  useEffect(() => {
    if (!d || !compl) return
    setOpenSec((prev) => prev ?? (SECTIONS.find((s) => compl.per[s.id].filled < compl.per[s.id].total)?.id ?? 'identification'))
  }, [d, compl])
  const secBadge = (p: { filled: number; total: number }, suffix = '') => (
    <span style={{ marginLeft: 'auto', flex: '0 0 auto', fontSize: '10.5px', fontWeight: 700, borderRadius: 999, padding: '3px 10px', background: p.filled >= p.total ? '#E7F2EA' : '#FBF6EC', color: p.filled >= p.total ? '#1A6629' : '#8A6215' }}>
      {p.filled}/{p.total}{suffix}{p.filled >= p.total ? ' — complet' : ''}
    </span>
  )

  const save = async () => {
    if (!d || busy) return
    setBusy(true); setMsg('')
    const ok = await saveImplantation(d.v.id, { v: d.v, fours: d.fours })
    setBusy(false)
    setMsg(ok ? '✓ Enregistré' : "Échec de l'enregistrement — vérifiez la connexion.")
    if (ok) { setDirty(false); void listImplantations().then(setList) }
  }

  const plafond = eff('plafond_endettement')

  const field = (ch: Champ) => {
    const [col, lib, type, unit, help, opts] = ch
    const full = 'crm_loc_' + col
    const v = d?.v[col]
    let input: React.ReactNode
    if (type === 'calc') {
      let val = ''
      if (c) { if (col === 'surface_labo_m2') val = String(c.labo); if (col === 'ca_mensuel_plan') val = fmtE(c.caM) }
      input = <input readOnly value={val} style={{ ...inpS, background: '#F4F6F4', borderStyle: 'dashed', color: '#1A6629' }} />
    } else if (type === 'bool') {
      input = (
        <label style={{ ...inpS, display: 'flex', alignItems: 'center', gap: 8, cursor: 'pointer' }}>
          <input type="checkbox" checked={!!v} onChange={(e) => patch((x) => { x.v[col] = e.target.checked })} />
          {v ? 'Oui' : 'Non'}
        </label>
      )
    } else if (type === 'consultant') {
      // Drop-liste des consultants actifs ; la valeur existante reste proposée
      // même si le compte a été désactivé depuis.
      const names = consultants.includes(String(v ?? '')) || !v ? consultants : [String(v), ...consultants]
      input = (
        <select className="crm-in" value={String(v ?? '')} onChange={(e) => patch((x) => { x.v[col] = e.target.value })} style={{ ...inpS, appearance: 'auto', cursor: 'pointer' }}>
          <option value="">— choisir un consultant —</option>
          {names.map((n) => <option key={n} value={n}>{n}</option>)}
        </select>
      )
    } else if (type === 'select') {
      const list2 = col === 'formation_option' ? ['', ...(opts ?? [])] : (opts ?? [])
      input = (
        <select className="crm-in" value={String(v ?? '')} onChange={(e) => patch((x) => { x.v[col] = e.target.value })} style={{ ...inpS, appearance: 'auto', cursor: 'pointer' }}>
          {list2.map((o) => <option key={o} value={o}>{o === '' ? '— défaut réseau —' : OPT[o] ?? o}</option>)}
        </select>
      )
    } else if (type === 'date') {
      input = <input type="date" className="crm-in" value={String(v ?? '')} onChange={(e) => patch((x) => { x.v[col] = e.target.value })} style={inpS} />
    } else {
      const isNum = type !== 'text'
      input = (
        <div style={{ position: 'relative' }}>
          <input type={isNum ? 'number' : 'text'} step="any" className="crm-in" value={v == null ? '' : String(v)}
            onChange={(e) => patch((x) => { x.v[col] = e.target.value === '' ? null : (isNum ? Number(e.target.value) : e.target.value) })}
            style={{ ...inpS, paddingRight: unit ? 46 : 11 }} />
          {unit && <span style={{ position: 'absolute', right: 11, top: '50%', transform: 'translateY(-50%)', fontSize: '10.5px', color: '#B8B2A8', pointerEvents: 'none' }}>{unit}</span>}
        </div>
      )
    }
    return (
      <div key={col}>
        <label style={{ display: 'block', fontSize: '11px', color: '#8A847C', fontWeight: 600, marginBottom: 4 }}>{lib}<span style={{ ...mono, display: 'block', marginTop: 1 }}>{full}</span></label>
        {input}
        {help && <div style={{ fontSize: '10.5px', color: '#B8B2A8', lineHeight: 1.45, marginTop: 4 }}>{help}</div>}
      </div>
    )
  }

  const go = (sid: string) => { document.getElementById('impl-' + sid)?.scrollIntoView({ behavior: 'smooth', block: 'start' }) }

  return (
    <div style={{ animation: 'crmUp .3s ease' }}>
      {/* En-tête : le nom de la boutique EST la drop-liste (une seule source),
          Enregistrer à droite, les 3 onglets sur leur propre ligne dessous. */}
      <div style={{ display: 'flex', alignItems: 'flex-end', gap: 16, flexWrap: 'wrap', marginBottom: 12 }}>
        <div style={{ flex: '1 1 340px', minWidth: 0 }}>
          <p style={{ fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: '0 0 6px' }}>Implantations</p>
          {tab === 'impl' || tab === 'invest' || tab === 'exploit' ? (
            <div style={{ position: 'relative', display: 'inline-block', maxWidth: '100%' }}>
              <select className="crm-in" value={id} onChange={(e) => setId(e.target.value)} title="Changer d'implantation"
                style={{ appearance: 'none', WebkitAppearance: 'none', background: '#fff', border: '1px solid rgba(35,34,32,.14)', borderRadius: 13, padding: '10px 44px 10px 16px', fontSize: '19px', fontWeight: 600, letterSpacing: '-.01em', color: '#232220', fontFamily: 'inherit', cursor: 'pointer', maxWidth: '100%', textOverflow: 'ellipsis' }}>
                {list.map((l) => <option key={l.id} value={l.id}>{l.nom || l.ville}{l.adresse ? ' — ' + l.adresse : ''}</option>)}
              </select>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke={ACCENT} strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" style={{ position: 'absolute', right: 15, top: '50%', transform: 'translateY(-50%)', pointerEvents: 'none' }}><polyline points="6 9 12 15 18 9" /></svg>
            </div>
          ) : (
            <h1 style={{ fontSize: '24px', fontWeight: 400, letterSpacing: '-.02em', margin: 0 }}>{tab === 'reseau' ? 'Référentiel réseau' : 'Catalogue des postes'}</h1>
          )}
        </div>
        {(tab === 'impl' || tab === 'invest') && (
          <div style={{ marginLeft: 'auto', display: 'flex', alignItems: 'center', gap: 10, flex: '0 0 auto' }}>
            {msg && <span style={{ fontSize: '12px', fontWeight: 600, color: msg.startsWith('✓') ? '#1A6629' : '#9B2C2C' }}>{msg}</span>}
            <span style={{ fontSize: '11px', fontWeight: 600, color: dirty ? '#8A6215' : '#1A6629', background: dirty ? '#FBF6EC' : '#E7F2EA', borderRadius: 999, padding: '4px 11px' }}>{dirty ? 'Modifié' : 'À jour'}</span>
            <button onClick={save} disabled={busy || !d} style={{ background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '10px 22px', fontSize: '13px', fontWeight: 600, fontFamily: 'inherit', cursor: 'pointer', opacity: busy ? 0.6 : 1 }}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button>
          </div>
        )}
      </div>
      {/* Les 3 onglets, sur leur propre ligne. */}
      <div style={{ display: 'inline-flex', gap: 4, background: '#F1ECE4', borderRadius: 11, padding: 3, marginBottom: 16 }}>
        {([['impl', 'Implantation'], ['invest', 'Investissement'], ['exploit', 'Exploitation'], ['reseau', 'Référentiel'], ['catalogue', 'Catalogue des postes']] as const).map(([k, lb]) => (
          <button key={k} onClick={() => setTab(k)} style={{ border: 'none', cursor: 'pointer', fontFamily: FONT, fontSize: '12.5px', fontWeight: 600, padding: '8px 15px', borderRadius: 9, background: tab === k ? '#fff' : 'transparent', color: tab === k ? ACCENT : '#8A847C', boxShadow: tab === k ? '0 1px 3px rgba(35,34,32,.12)' : 'none' }}>{lb}</button>
        ))}
      </div>

      {tab === 'reseau' && d && <ReseauTab reseau={d.reseau} onSaved={(r) => setD((x) => (x ? { ...x, reseau: r } : x))} />}
      {tab === 'catalogue' && d && <CatalogueTab reseau={d.reseau} onReseau={(r) => setD((x) => (x ? { ...x, reseau: r } : x))} />}
      {(tab === 'reseau' || tab === 'catalogue') && !d && <div style={{ ...card, color: '#B8B2A8', fontSize: '13px' }}>Chargement…</div>}

      {/* Cockpit (prop 2) + complétude (prop 3) : synthèse fixe à gauche,
          accordéon des sections à droite avec badges x/y et « Manque : … ». */}
      {tab === 'impl' && (
      <div style={{ display: 'grid', gridTemplateColumns: 'minmax(260px, 320px) 1fr', gap: 16, alignItems: 'start' }} className="crm-msg-grid">
        <div style={{ position: 'sticky', top: 14, display: 'flex', flexDirection: 'column', gap: 12 }}>
          <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, padding: '16px 18px' }}>
            <div style={{ fontSize: '13px', fontWeight: 700, marginBottom: 8, display: 'flex', alignItems: 'center', gap: 8, color: '#232220' }}>
              <span style={{ color: '#8A847C', display: 'inline-flex' }}><Ic d={IC_CHART} /></span>Le dossier en un œil
              <Help title="Statut, Endettement, Apport, Plafond — en clair">
                <b>Statut</b> — où en est l'implantation : prospect, signé, en travaux, ouvert.<br /><br />
                <b>Budget reconstitué</b> — le coût total du projet (travaux, matériel, stock de départ…), calculé depuis les postes du dossier.<br /><br />
                <b>Apport exigé</b> — la part du budget que le candidat doit financer sur fonds propres, sans emprunt.<br /><br />
                <b>Endettement</b> — la part du budget couverte par de la dette (prêt bancaire, prêt subordonné…), en % du budget. Le <b>plafond</b> est la limite fixée par le réseau (réglée dans le Référentiel) : au-delà, le montage est jugé trop risqué.
              </Help>
            </div>
            {c && d && ([
              ['Statut', String(d.v.statut ?? '—'), ''],
              ['Surface', c.surface.toLocaleString('fr-BE') + ' m²', ''],
              ['CA plan', fmtE(c.caM) + ' / mois', ''],
              ['Budget reconstitué', fmtE(c.budget), ''],
              ['Apport exigé', fmtE(c.apport), ''],
              ['Endettement', c.endet.toFixed(1).replace('.', ',') + ' % / plafond ' + plafond + ' %', c.endet > plafond ? '#9B2C2C' : '#1A6629'],
            ] as const).map(([l, v, col]) => (
              <div key={l} style={{ display: 'flex', justifyContent: 'space-between', gap: 10, fontSize: '12.5px', padding: '7px 0', borderBottom: '1px dashed rgba(35,34,32,.08)' }}>
                <span style={{ color: '#8A847C' }}>{l}</span><b style={{ whiteSpace: 'nowrap', color: col || '#232220' }}>{v}</b>
              </div>
            ))}
            {/* L'investissement vit dans son propre onglet (séparation demandée) :
                ici, seulement l'état de publication + le raccourci. */}
            {d && (
              <div style={{ background: d.sim.scenario_publie_at ? '#F0F6F1' : '#FBF6EC', border: `1px solid ${d.sim.scenario_publie_at ? '#CDE3D2' : '#EAD9B8'}`, borderRadius: 11, padding: '10px 12px', marginTop: 12 }}>
                <div style={{ fontSize: '11px', lineHeight: 1.5, color: d.sim.scenario_publie_at ? '#1A6629' : '#8A6215' }}>
                  {d.sim.scenario_publie_at
                    ? <>✓ Scénario publié le <b>{String(d.sim.scenario_publie_at).slice(0, 16).replace('T', ' à ')}</b> — {fmtE(Number(d.sim.investissement_total ?? 0))}, lu par l'espace candidat.</>
                    : 'Aucun scénario publié : l’espace candidat ne voit pas encore ce montage.'}
                </div>
                <button onClick={() => setTab('invest')} style={{ display: 'block', width: '100%', marginTop: 9, background: 'none', border: '1px solid rgba(35,34,32,.18)', color: '#5C5950', borderRadius: 999, padding: 9, fontSize: '12px', fontWeight: 600, fontFamily: 'inherit', cursor: 'pointer' }}>
                  Ouvrir l'Investissement →
                </button>
              </div>
            )}
          </div>
          {/* Candidats rattachés — dans la synthèse, plus dans l'identification. */}
          {d && (() => {
            const ville = String(d.v.ville ?? '').trim().toLowerCase()
            const linked = ville ? candidates.filter((cd) => (cd.zone || '').trim().toLowerCase().startsWith(ville)) : []
            return (
              <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, padding: '16px 18px' }}>
                <div style={{ fontSize: '13px', fontWeight: 700, marginBottom: 10, display: 'flex', alignItems: 'center', gap: 8 }}><span style={{ color: '#8A847C', display: 'inline-flex' }}><Ic d={IC_USERS} /></span>Candidats rattachés ({linked.length})</div>
                {linked.length === 0
                  ? <div style={{ fontSize: '12px', color: '#B8B2A8', lineHeight: 1.5 }}>Aucun candidat n'a choisi cette localisation pour l'instant (d'après « Localisation souhaitée »).</div>
                  : (
                    <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                      {linked.map((cd) => (
                        <span key={cd.name} title={cd.closed ? 'Parcours arrêté' : (stages[cd.stageIdx] ? `Étape ${cd.stageIdx + 1} · ${stages[cd.stageIdx]}` : '')}
                          style={{ display: 'inline-flex', alignItems: 'center', gap: 6, background: cd.closed ? '#F1ECE4' : '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 999, padding: '5px 11px', fontSize: '11.5px', fontWeight: 600, color: cd.closed ? '#8A847C' : '#232220' }}>
                          {cd.name}
                          <small style={{ color: cd.closed ? '#9B2C2C' : '#B8B2A8', fontWeight: 600 }}>{cd.closed ? 'arch.' : `${cd.stageIdx + 1}/${Math.max(stages.length, cd.stageIdx + 1)}`}</small>
                        </span>
                      ))}
                    </div>
                  )}
              </div>
            )
          })()}
          <button onClick={() => setTab('reseau')} style={{ display: 'flex', alignItems: 'center', gap: 9, color: '#8A847C', cursor: 'pointer', background: 'none', border: 'none', textAlign: 'left', fontFamily: 'inherit', padding: '2px 6px' }}>
            <span style={{ width: 32, height: 32, borderRadius: 9, background: '#F1ECE4', display: 'flex', alignItems: 'center', justifyContent: 'center', color: '#8A847C', flex: '0 0 auto' }}><Ic d={IC_GEAR} /></span>
            <span style={{ fontSize: '11px', lineHeight: 1.35 }}><b style={{ display: 'block', color: '#5C5950', fontSize: '12px' }}>Référentiel réseau (verrouillé)</b>fixe pour toutes les implantations — réglé une fois</span>
          </button>
        </div>

        <main style={{ minWidth: 0 }}>
          {!d && <div style={{ ...card, color: '#B8B2A8', fontSize: '13px' }}>Chargement de l'implantation…</div>}
          {/* Barre de complétude globale : où en est le dossier, en un regard. */}
          {d && compl && (
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, margin: '2px 2px 14px' }}>
              <div style={{ flex: 1, height: 7, borderRadius: 6, background: '#EFEAE1', overflow: 'hidden' }}>
                <div style={{ width: compl.pct + '%', height: '100%', background: ACCENT, borderRadius: 6, transition: 'width .3s' }} />
              </div>
              <b style={{ fontSize: '12px', color: ACCENT, whiteSpace: 'nowrap' }}>Dossier complété à {compl.pct} %</b>
            </div>
          )}
          {d && compl && SECTIONS.map((s, i) => {
            const p = compl.per[s.id]
            const open = openSec === s.id
            return (
              <div key={s.id} id={'impl-' + s.id} style={{ ...card, padding: 0, overflow: 'hidden', marginBottom: 10 }}>
                <button onClick={() => setOpenSec(open ? '' : s.id)} style={{ width: '100%', display: 'flex', alignItems: 'center', gap: 10, padding: '14px 18px', border: 'none', background: 'none', cursor: 'pointer', fontFamily: FONT, textAlign: 'left' }}>
                  <span style={{ color: '#B8B2A8', width: 14, flex: '0 0 auto' }}>{open ? '▾' : '▸'}</span>
                  <b style={{ fontSize: '13.5px', color: '#232220' }}>{i + 1} · {s.titre}</b>
                  <span style={mono}>{s.table}</span>
                  {secBadge(p)}
                </button>
                {/* Fermée et incomplète : la ligne « Manque : … » dit quoi remplir. */}
                {!open && p.missing.length > 0 && (
                  <div style={{ padding: '0 18px 13px 42px', fontSize: '11.5px', color: '#8A6215' }}>
                    Manque : <b>{p.missing.slice(0, 4).join(' · ')}</b>{p.missing.length > 4 ? ` · +${p.missing.length - 4} autres` : ''}
                  </div>
                )}
                {open && (
                  <div style={{ padding: '0 18px 18px 42px', borderTop: '1px solid #F5F1EA', paddingTop: 14 }}>
                    <div style={introS}>{s.intro}</div>
                    <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(240px, 1fr))', gap: '14px 22px' }}>{s.champs.map(field)}</div>
                  </div>
                )}
              </div>
            )
          })}

        </main>
      </div>
      )}

      {/* Onglet Investissement : le simulateur du dossier, séparé de la fiche
          (décision client). Montants recalculés en direct, apport saisissable,
          publication vers l'espace candidat. */}
      {tab === 'invest' && d && c && (
        <>
        <div style={card}>
          <div style={introS}>Estimation recalculée en direct depuis le compteur de surfaces et le plan de CA du dossier (formules de la documentation §6). Seul l'apport du candidat se saisit ; « Publier le scénario » fige ces montants — c'est ce que lisent l'espace candidat et le simulateur.</div>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(240px, 1fr))', gap: '14px 22px' }}>
            {([['investissement_total', 'Investissement total', fmtE(c.budget)],
              ['credit_montant', 'Crédit bancaire', fmtE(c.credit)],
              ['leasing_montant', 'Leasing matériel', fmtE(c.leasing)],
              ['apport_exige', 'Apport exigé', fmtE(c.apport)],
              ['pret_marque', 'Prêt de la marque', fmtE(c.pret)],
              ['charge_mensuelle', 'Charge mensuelle', fmtE(c.charge)],
              ['taux_endettement', 'Taux d’endettement (leasing exclu)', c.endet.toFixed(1).replace('.', ',') + ' %']] as const).map(([colName, lib, val]) => (
              <div key={colName}>
                <label style={{ display: 'block', fontSize: '11px', color: '#8A847C', fontWeight: 600, marginBottom: 4 }}>{lib}<span style={{ ...mono, display: 'block', marginTop: 1 }}>crm_loc_{colName}</span></label>
                <input readOnly value={val} style={{ ...inpS, background: '#F4F6F4', borderStyle: 'dashed', color: c.endet > plafond && colName === 'taux_endettement' ? '#9B2C2C' : '#1A6629' }} />
              </div>
            ))}
            {field(['apport_candidat', 'Apport du candidat', 'money', '€', 'Seul champ saisissable de cet onglet.'])}
          </div>
          <div style={{ display: 'flex', alignItems: 'center', gap: 12, marginTop: 16, flexWrap: 'wrap', borderTop: '1px solid #F5F1EA', paddingTop: 14 }}>
            <span style={{ fontSize: '12px', color: d.sim.scenario_publie_at ? '#1A6629' : '#8A847C' }}>
              {d.sim.scenario_publie_at
                ? <>✓ Dernier scénario publié le <b>{String(d.sim.scenario_publie_at).slice(0, 16).replace('T', ' à ')}</b> — {fmtE(Number(d.sim.investissement_total ?? 0))} d'investissement, lu par l'espace candidat.</>
                : 'Aucun scénario publié : l’espace candidat ne voit pas encore ce montage.'}
            </span>
            <button disabled={pubBusy} onClick={async () => {
              if (dirty) { setMsg('Enregistrez d’abord vos modifications.'); return }
              setPubBusy(true)
              const sim = await publishImplScenario(String(d.v.id))
              setPubBusy(false)
              if (sim) { setD((x) => (x ? { ...x, sim } : x)); setMsg('✓ Scénario publié') }
              else setMsg('Échec de la publication.')
            }} style={{ marginLeft: 'auto', background: '#1A6629', color: '#fff', border: 'none', borderRadius: 999, padding: '9px 18px', fontSize: '12.5px', fontWeight: 600, fontFamily: 'inherit', cursor: 'pointer', opacity: pubBusy ? 0.6 : 1 }}>
              {pubBusy ? 'Publication…' : <span style={{ display: 'inline-flex', alignItems: 'center', gap: 7, justifyContent: 'center' }}><Ic d={IC_SEND} size={13} />Publier le scénario</span>}
            </button>
          </div>
        </div>

        {/* Détail des postes : la décomposition du budget de CE dossier. Les
            montants viennent du Catalogue (Σ qty × prix net) ; les modules ne
            comptent que si le compteur du dossier les active. Lecture seule —
            l'édition se fait dans l'onglet Catalogue des postes. */}
        <div style={card}>
          <h3 style={{ fontSize: '15px', fontWeight: 600, display: 'flex', alignItems: 'center', gap: 10, margin: 0, flexWrap: 'wrap' }}>
            Détail des postes du catalogue <span style={mono}>crm_loc_ref_postes · crm_loc_ref_lignes</span>
            <button onClick={() => setTab('catalogue')} style={{ marginLeft: 'auto', flex: '0 0 auto', border: '1px solid rgba(35,34,32,.18)', background: 'none', color: '#5C5950', borderRadius: 999, padding: '6px 14px', fontSize: '11.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
              Modifier dans le Catalogue des postes →
            </button>
          </h3>
          <div style={introS}>Chaque montant est la somme des lignes du poste (quantité × prix net). Les postes de module grisés ne comptent pas : leur module n'est pas activé dans le compteur de surfaces de ce dossier.</div>
          {(() => {
            const finLbl: Record<string, string> = { credit: 'Crédit', leasing: 'Leasing', garantie: 'Garantie locative', ligne_credit: 'Ligne de crédit', pret_marque: 'Prêt de la marque' }
            const rows = d.reseau.postes.map((p) => ({
              p,
              excluded: (p.module === 'cafe' && !d.v.module_cafe) || (p.module === 'producteur' && !d.v.module_producteur),
              brut: posteBrut(p),
            }))
            const base = rows.filter((r) => !r.excluded && r.p.code !== 'provision').reduce((s, r) => s + r.brut, 0)
            const provision = base * eff('provision_pct') / 100
            return (
              <div>
                {rows.map(({ p, excluded, brut }) => {
                  const isProv = p.code === 'provision'
                  const montant = isProv ? provision : brut
                  return (
                    <div key={p.code} style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '9px 2px', borderBottom: '1px solid #F5F1EA', opacity: excluded ? 0.45 : 1 }}>
                      <span style={{ flex: 1, minWidth: 0 }}>
                        <b style={{ fontSize: '12.5px', color: '#232220', display: 'block', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{p.libelle}</b>
                        <span style={{ fontSize: '10.5px', color: '#B8B2A8' }}>{isProv ? `provision_pct du référentiel (${eff('provision_pct')} %)` : `${p.lignes.length} ligne${p.lignes.length > 1 ? 's' : ''} au catalogue`}{excluded ? ' — module non activé' : ''}</span>
                      </span>
                      {/* Badges et montants en colonnes FIXES : alignés ligne à ligne. */}
                      <span style={{ width: 74, flex: '0 0 auto', textAlign: 'center' }}>{p.module ? <span style={{ fontSize: '10px', fontWeight: 600, background: '#F1ECE4', color: '#8A847C', borderRadius: 999, padding: '2px 9px' }}>module</span> : ''}</span>
                      <span style={{ width: 118, flex: '0 0 auto', textAlign: 'center' }}>
                        <span style={{ fontSize: '10.5px', fontWeight: 600, background: p.financement === 'leasing' ? '#EAF0F9' : '#F9EEF0', color: p.financement === 'leasing' ? '#2E5FA6' : ACCENT, borderRadius: 999, padding: '3px 10px', whiteSpace: 'nowrap' }}>{finLbl[p.financement] ?? p.financement}</span>
                      </span>
                      <span style={{ width: 104, flex: '0 0 auto', fontSize: '12.5px', fontWeight: 700, textAlign: 'right', fontVariantNumeric: 'tabular-nums', textDecoration: excluded ? 'line-through' : 'none' }}>{fmtE(montant)}</span>
                    </div>
                  )
                })}
                <div style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '11px 2px 2px' }}>
                  <b style={{ flex: 1, fontSize: '13px' }}>Budget reconstitué (crédit + leasing, provision incluse)</b>
                  <span style={{ width: 104, flex: '0 0 auto', fontSize: '14px', fontWeight: 700, textAlign: 'right', fontVariantNumeric: 'tabular-nums', color: ACCENT }}>{fmtE(c.budget)}</span>
                </div>
              </div>
            )
          })()}
        </div>
        </>
      )}
      {tab === 'invest' && (!d || !c) && <div style={{ ...card, color: '#B8B2A8', fontSize: '13px' }}>Chargement de l'implantation…</div>}

      {/* Onglet Exploitation : le compte d'exploitation prévisionnel du dossier —
          les % du référentiel réseau appliqués au CA annuel plan, le loyer réel
          du bail, puis la charge financière du scénario d'investissement. */}
      {tab === 'exploit' && d && c && (() => {
        const caA = num(d.v.ca_annuel_plan)
        const loyerA = (num(d.v.loyer_mensuel) + num(d.v.charges_mensuelles)) * 12
        const chargesPct: [string, string][] = [
          ['food_cost_pct', 'Food cost (matières)'],
          ['personnel_pct', 'Personnel'],
          ['emballage_pct', 'Emballages'],
          ['energie_pct', 'Énergie'],
          ['royalties_pct', 'Royalties'],
          ['marketing_pct', 'Redevance marketing'],
          ['maintenance_pct', 'Maintenance & nettoyage'],
          ['assurances_pct', 'Assurances & licences'],
          ['autres_pct', 'Autres frais généraux'],
        ]
        const totCharges = chargesPct.reduce((s, [k]) => s + caA * eff(k) / 100, 0) + loyerA
        const ebitda = caA - totCharges
        const finA = c.charge * 12
        const resultat = ebitda - finA
        const pctOf = (v: number) => (caA > 0 ? (v / caA * 100).toFixed(1).replace('.', ',') + ' %' : '—')
        const row = (lib: string, sub: string, pctTxt: string, an: number, opts?: { bold?: boolean; color?: string; neg?: boolean }) => (
          <div key={lib} style={{ display: 'flex', alignItems: 'center', gap: 12, padding: opts?.bold ? '11px 2px' : '8px 2px', borderBottom: '1px solid #F5F1EA' }}>
            <span style={{ flex: 1, minWidth: 0 }}>
              <span style={{ fontSize: opts?.bold ? '13px' : '12.5px', fontWeight: opts?.bold ? 700 : 600, color: opts?.color ?? '#232220', display: 'block' }}>{lib}</span>
              {sub && <span style={{ fontSize: '10.5px', color: '#B8B2A8' }}>{sub}</span>}
            </span>
            {/* Colonnes FIXES : % du CA, € / an, € / mois — alignées ligne à ligne. */}
            <span style={{ width: 74, flex: '0 0 auto', fontSize: '11.5px', color: '#8A847C', textAlign: 'right', fontVariantNumeric: 'tabular-nums' }}>{pctTxt}</span>
            <span style={{ width: 112, flex: '0 0 auto', fontSize: opts?.bold ? '13.5px' : '12.5px', fontWeight: 700, textAlign: 'right', fontVariantNumeric: 'tabular-nums', color: opts?.color ?? '#232220' }}>{(opts?.neg ? '− ' : '') + fmtE(Math.abs(an))}</span>
            <span style={{ width: 96, flex: '0 0 auto', fontSize: '11.5px', color: '#8A847C', textAlign: 'right', fontVariantNumeric: 'tabular-nums' }}>{fmtE(Math.abs(an) / 12)} / m</span>
          </div>
        )
        return (
          <div style={card}>
            <h3 style={{ fontSize: '15px', fontWeight: 600, display: 'flex', alignItems: 'center', gap: 10, margin: 0, flexWrap: 'wrap' }}>
              Compte d'exploitation prévisionnel <span style={mono}>référentiel réseau × plan de CA</span>
              <button onClick={() => setTab('reseau')} style={{ marginLeft: 'auto', flex: '0 0 auto', border: '1px solid rgba(35,34,32,.18)', background: 'none', color: '#5C5950', borderRadius: 999, padding: '6px 14px', fontSize: '11.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
                Régler les % dans le Référentiel →
              </button>
            </h3>
            <div style={introS}>Les pourcentages viennent du référentiel réseau (fixes pour toutes les implantations) et s'appliquent au CA annuel plan du dossier ; le loyer est celui du bail, la charge financière celle du scénario d'investissement. Tout est dérivé — rien ne se saisit ici.</div>
            {caA <= 0 ? (
              <div style={{ fontSize: '13px', color: '#8A6215', background: '#FBF6EC', border: '1px solid #EAD9B8', borderRadius: 11, padding: '12px 15px' }}>
                Renseignez le <b>CA annuel plan</b> (section « Plan de CA » du dossier) pour projeter le compte d'exploitation.
              </div>
            ) : (
              <div>
                {row('Chiffre d’affaires (plan)', 'CA annuel plan du dossier', '100 %', caA, { bold: true })}
                {chargesPct.map(([k, lib]) => row(lib, `crm_loc_ref_${k} — ${eff(k)} % du CA`, eff(k) + ' %', -(caA * eff(k) / 100), { neg: true }))}
                {row('Loyer & charges locatives', 'bail du dossier (réel, pas un %)', pctOf(loyerA), -loyerA, { neg: true })}
                {row('Résultat d’exploitation (EBITDA)', 'CA − charges d’exploitation', pctOf(ebitda), ebitda, { bold: true, color: ebitda >= 0 ? '#1A6629' : '#9B2C2C' })}
                {row('Charge financière', 'crédit + leasing + prêt marque (scénario d’investissement)', pctOf(finA), -finA, { neg: true })}
                {row('Résultat avant impôt', 'EBITDA − charge financière', pctOf(resultat), resultat, { bold: true, color: resultat >= 0 ? '#1A6629' : '#9B2C2C' })}
              </div>
            )}
          </div>
        )
      })()}
      {tab === 'exploit' && (!d || !c) && <div style={{ ...card, color: '#B8B2A8', fontSize: '13px' }}>Chargement de l'implantation…</div>}
    </div>
  )
}

/* Onglet « Référentiel » : le fixe réseau, réglé une fois. Défauts numériques
 * éditables par un administrateur ; prix au m² et fournisseurs réseau en lecture. */
function ReseauTab({ reseau, onSaved }: { reseau: ImplReseau; onSaved: (r: ImplReseau) => void }) {
  // Édition ouverte à tous les utilisateurs connectés (décision client) —
  // même règle que le catalogue des postes, l'audit serveur trace les écritures.
  const isAdmin = true
  const [ref, setRef] = useState<Record<string, number | string>>({ ...reseau.ref })
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState('')
  useEffect(() => { setRef({ ...reseau.ref }) }, [reseau])
  const save = async () => {
    setBusy(true); setMsg('')
    const r = await saveImplReseau(ref)
    setBusy(false)
    if (r) { onSaved(r); setMsg('✓ Défauts réseau enregistrés') } else setMsg("Échec de l'enregistrement — vérifiez la connexion.")
  }
  // Étiquettes d'unités en colonne fixe : champs et unités alignés verticalement.
  const numField = (k: string, lib: string, unit: string) => (
    <div key={k} style={{ display: 'grid', gridTemplateColumns: '1fr 82px 62px', gap: 8, alignItems: 'center', padding: '7px 0', borderBottom: '1px solid #F5F1EA', fontSize: '12.5px' }}>
      <span>{lib}<span style={{ ...mono, display: 'block' }}>crm_loc_ref_{k}</span></span>
      <input type="number" step="any" disabled={!isAdmin} value={Number(ref[k] ?? 0)} onChange={(e) => setRef((x) => ({ ...x, [k]: Number(e.target.value) }))}
        style={{ fontFamily: FONT, fontSize: '12.5px', fontWeight: 600, background: isAdmin ? '#F9F8F5' : '#F1ECE4', border: '1px solid rgba(35,34,32,.12)', borderRadius: 8, padding: '5px 9px', width: '100%', boxSizing: 'border-box', textAlign: 'right' }} />
      <span style={{ fontSize: '11px', color: '#8A847C', whiteSpace: 'nowrap' }}>{unit}</span>
    </div>
  )
  const groups: [string, [string, string, string][]][] = [
    ['Conditions de financement', [['credit_taux', 'Taux du crédit', '% / an'], ['credit_duree_mois', 'Durée du crédit', 'mois'], ['leasing_taux', 'Taux du leasing', '% / an'], ['leasing_duree_mois', 'Durée du leasing', 'mois'], ['apport_credit_pct', 'Quotité d’apport — crédit', '%'], ['apport_leasing_pct', 'Quotité d’apport — leasing', '%'], ['pret_marque_pct', 'Prêt de la marque', '% invest.'], ['pret_marque_taux', 'Taux du prêt de la marque', '% / an'], ['pret_marque_duree_mois', 'Durée du prêt de la marque', 'mois'], ['ligne_credit_pct', 'Ligne de crédit opérationnelle', '% du CA'], ['provision_pct', 'Provision pour imprévus', '% budget'], ['plafond_endettement', 'Plafond d’endettement', '%']]],
    ['Structure de coûts (% du CA)', [['food_cost_pct', 'Food cost', '%'], ['emballage_pct', 'Emballages', '%'], ['energie_pct', 'Énergie', '%'], ['royalties_pct', 'Royalties', '%'], ['marketing_pct', 'Redevance marketing', '%'], ['maintenance_pct', 'Maintenance & nettoyage', '%'], ['assurances_pct', 'Assurances & licences', '%'], ['autres_pct', 'Autres frais généraux', '%'], ['personnel_pct', 'Personnel', '%']]],
  ]
  return (
    <div>
      <div style={{ fontSize: '12px', color: '#8A847C', lineHeight: 1.55, margin: '0 0 14px', maxWidth: '92ch' }}>Fixe pour toutes les implantations — réglé une fois. Chaque dossier en hérite automatiquement. Les postes du budget et leurs lignes vivent dans l'onglet « Catalogue des postes ».</div>
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(360px, 1fr))', gap: 14, alignItems: 'start' }}>
        {groups.map(([titre, items]) => (
          <div key={titre} style={card}>
            <h3 style={{ fontSize: '14px', fontWeight: 600, margin: '0 0 8px' }}>{titre}</h3>
            {items.map(([k, lib, unit]) => numField(k, lib, unit))}
            {/* Marges dérivées de la structure (recalculées en direct pendant la
                saisie) : brute = 100 − (food cost + emballages) ; disponible pour
                rémunération = 100 − tous les frais SAUF le personnel. */}
            {titre.startsWith('Structure de coûts') && (() => {
              const n = (k: string) => Number(ref[k] ?? 0)
              // Disponible pour rémunération : CA − tous les frais SAUF le
              // personnel — c'est l'enveloppe qui paie l'équipe et le franchisé.
              const tot = ['food_cost_pct', 'emballage_pct', 'energie_pct', 'royalties_pct', 'marketing_pct', 'maintenance_pct', 'assurances_pct', 'autres_pct'].reduce((s, k) => s + n(k), 0)
              const brute = 100 - n('food_cost_pct') - n('emballage_pct')
              const nette = 100 - tot
              const pctTxt = (v: number) => v.toFixed(1).replace('.', ',').replace(',0', '') + ' %'
              const line = (lib: string, sub: string, v: number, warn = false) => (
                <div key={lib} style={{ display: 'grid', gridTemplateColumns: '1fr 82px 62px', gap: 8, alignItems: 'center', padding: '8px 0', borderBottom: '1px solid #F5F1EA' }}>
                  <span style={{ fontSize: '12.5px', fontWeight: 700 }}>{lib}<span style={{ display: 'block', fontSize: '10.5px', color: '#B8B2A8', fontWeight: 400 }}>{sub}</span></span>
                  <span style={{ fontSize: '13px', fontWeight: 700, textAlign: 'right', fontVariantNumeric: 'tabular-nums', color: warn ? '#9B2C2C' : '#1A6629' }}>{pctTxt(v)}</span>
                  <span style={{ fontSize: '11px', color: '#8A847C' }}>calculé</span>
                </div>
              )
              return (
                <div style={{ marginTop: 6, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.08)', borderRadius: 10, padding: '4px 12px' }}>
                  {line('Marge brute', '100 % − (food cost + emballages)', brute, brute < 0)}
                  {line('Disponible pour rémunération', `100 % − tous les frais sauf le personnel (${pctTxt(tot)}) — avant loyer et charge financière`, nette, nette < 0)}
                </div>
              )
            })()}
          </div>
        ))}
        <div style={card}>
          <h3 style={{ fontSize: '14px', fontWeight: 600, margin: '0 0 8px' }}>Prix de référence au m² <span style={mono}>crm_loc_ref_prix_m2</span></h3>
          <table style={{ width: '100%', borderCollapse: 'collapse' }}>
            <tbody>
              {reseau.prixM2.map((p) => (
                <tr key={p.ouvrage}><td style={{ ...td, fontSize: '12px' }}>{p.libelle}</td><td style={{ ...td, fontSize: '12px', textAlign: 'right', whiteSpace: 'nowrap' }}>{p.prixMin} – {p.prixNet} €/m²</td><td style={{ ...td, fontSize: '11px', color: '#8A847C', textAlign: 'right' }}>{p.surface}</td></tr>
              ))}
            </tbody>
          </table>
        </div>
        <div style={card}>
          <h3 style={{ fontSize: '14px', fontWeight: 600, margin: '0 0 8px' }}>Fournisseurs réseau <span style={mono}>crm_loc_ref_fournisseurs</span></h3>
          <table style={{ width: '100%', borderCollapse: 'collapse' }}>
            <tbody>
              {reseau.fournisseurs.map((f) => (
                <tr key={f.corps}><td style={{ ...td, fontSize: '12px' }}>{f.libelle}</td><td style={{ ...td, fontSize: '12px', textAlign: 'right', color: f.entreprise ? '#232220' : '#B8B2A8' }}>{f.entreprise ?? 'à nommer au dossier'}</td></tr>
              ))}
            </tbody>
          </table>
          <div style={{ fontSize: '11px', color: '#8A847C', marginTop: 8 }}>Les fournisseurs imposés du réseau — les lignes du catalogue des postes s'y réfèrent.</div>
        </div>
      </div>
      <div style={{ background: '#FBF6EC', border: '1px solid rgba(158,113,35,.25)', borderRadius: 10, padding: '10px 13px', fontSize: '11px', color: '#8A6215', lineHeight: 1.5, margin: '2px 0 12px' }}>⚠️ Modifier le référentiel change les valeurs de <b>toutes</b> les implantations.</div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
        {msg && <span style={{ fontSize: '12px', fontWeight: 600, color: msg.startsWith('✓') ? '#1A6629' : '#9B2C2C' }}>{msg}</span>}
        {isAdmin && <button onClick={save} disabled={busy} style={{ marginLeft: 'auto', background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '10px 20px', fontSize: '13px', fontWeight: 600, fontFamily: 'inherit', cursor: 'pointer', opacity: busy ? 0.6 : 1 }}>{busy ? 'Enregistrement…' : 'Enregistrer les défauts réseau'}</button>}
      </div>
    </div>
  )
}

/* Onglet « Catalogue des postes » : la base de l'investissement. Chaque poste
 * se déplie sur ses lignes (produit, fournisseur, prix net) ; le montant du
 * poste est la somme de ses lignes (les échelles ne s'appliquent plus). Le tag
 * Crédit / Leasing du poste se bascule d'un clic et s'enregistre aussitôt. */
function CatalogueTab({ reseau, onReseau }: { reseau: ImplReseau; onReseau: (r: ImplReseau) => void }) {
  const isAdmin = true   // édition ouverte à tous les consultants connectés (décision client)
  const [openPoste, setOpenPoste] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const run = async (p: Promise<ImplReseau | null>) => {
    if (busy) return
    setBusy(true)
    const r = await p
    setBusy(false)
    if (r) onReseau(r)
  }
  const totBrut = reseau.postes.reduce((s, p) => s + posteBrut(p), 0)
  const nLignes = reseau.postes.reduce((s, p) => s + p.lignes.length, 0)
  const finLbl: Record<string, string> = { credit: 'Crédit bancaire', leasing: 'Leasing matériel', garantie: 'Garantie locative', ligne_credit: 'Ligne de crédit', pret_marque: 'Prêt de la marque' }
  const cellIn: React.CSSProperties = { fontFamily: FONT, fontSize: '12.5px', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 8, padding: '5px 9px', width: '100%', boxSizing: 'border-box' }
  return (
    <div>
      <div style={{ fontSize: '12px', color: '#8A847C', lineHeight: 1.55, margin: '0 0 14px', maxWidth: '96ch' }}>
        La base de l'investissement : les {reseau.postes.length} postes du budget et leurs lignes de catalogue <span style={mono}>crm_loc_ref_postes · crm_loc_ref_lignes</span>.
        Le montant d'un poste est la somme de ses lignes ; le tag Crédit / Leasing choisit son mode de financement d'un clic. Les modules ne comptent que si le compteur de surfaces du dossier les active.
      </div>
      <div style={{ display: 'flex', gap: 10, marginBottom: 16, flexWrap: 'wrap' }}>
        {([['Postes', String(reseau.postes.length)], ['Lignes au catalogue', String(nLignes)], ['Total budget', fmtE(totBrut)]] as const).map(([l, v]) => (
          <div key={l} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '10px 16px' }}>
            <div style={{ fontSize: '9.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600 }}>{l}</div>
            <div style={{ fontSize: '17px', marginTop: 3, fontWeight: 600, whiteSpace: 'nowrap' }}>{v}</div>
          </div>
        ))}
      </div>
      {reseau.postes.map((p) => {
        const open = openPoste === p.code
        const brut = posteBrut(p)
        return (
          <div key={p.code} style={{ ...card, padding: 0, overflow: 'hidden', marginBottom: 10 }}>
            {/* Ligne du poste : libellé à gauche, badges et montants en COLONNES FIXES. */}
            <button onClick={() => setOpenPoste(open ? null : p.code)} style={{ width: '100%', display: 'flex', alignItems: 'center', gap: 12, padding: '13px 18px', border: 'none', background: 'none', cursor: 'pointer', fontFamily: FONT, textAlign: 'left' }}>
              <span style={{ color: '#B8B2A8', flex: '0 0 auto', width: 14 }}>{open ? '▾' : '▸'}</span>
              <span style={{ flex: 1, minWidth: 0 }}>
                <b style={{ fontSize: '13.5px', color: '#232220', display: 'block', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{p.libelle}</b>
                <span style={{ fontSize: '11px', color: '#8A847C' }}>{p.description}</span>
              </span>
              {/* Toggle Crédit / Leasing : un clic bascule le financement du poste et
                  l'enregistre aussitôt. Colonne fixe pour rester aligné ligne à ligne. */}
              <span style={{ width: 148, flex: '0 0 auto' }} onClick={(e) => e.stopPropagation()}>
                {p.financement === 'credit' || p.financement === 'leasing' ? (
                  <span style={{ display: 'inline-flex', border: '1px solid rgba(35,34,32,.14)', borderRadius: 999, overflow: 'hidden' }}>
                    {([['credit', 'Crédit'], ['leasing', 'Leasing']] as const).map(([k, lbl]) => (
                      <span key={k} role="button" title={`Financer ce poste en ${lbl.toLowerCase()}`}
                        onClick={() => { if (p.financement !== k && !busy) void run(saveImplPoste(p.code, { financement: k })) }}
                        style={{ fontSize: '10.5px', fontWeight: 600, padding: '3px 11px', cursor: 'pointer',
                          background: p.financement === k ? (k === 'leasing' ? '#2E5FA6' : ACCENT) : '#fff',
                          color: p.financement === k ? '#fff' : '#B8B2A8' }}>{lbl}</span>
                    ))}
                  </span>
                ) : (
                  <span style={{ fontSize: '10.5px', fontWeight: 600, background: '#F1ECE4', color: '#8A847C', borderRadius: 999, padding: '3px 10px' }}>{finLbl[p.financement] ?? p.financement}</span>
                )}
              </span>
              <span style={{ width: 74, flex: '0 0 auto', textAlign: 'center' }}>{p.module ? <span style={{ fontSize: '10.5px', fontWeight: 600, background: '#F1ECE4', color: '#8A847C', borderRadius: 999, padding: '3px 10px' }}>module</span> : ''}</span>
              <span style={{ width: 110, flex: '0 0 auto', fontSize: '13px', fontWeight: 700, textAlign: 'right', fontVariantNumeric: 'tabular-nums' }}>{p.code === 'provision' ? 'calculée' : fmtE(brut)}</span>
            </button>
            {open && (
              <div style={{ padding: '0 18px 16px 44px' }}>
                {p.lignes.length > 0 && (
                  <div style={{ overflowX: 'auto' }}>
                  <table style={{ width: '100%', borderCollapse: 'collapse', minWidth: 720 }}>
                    <thead><tr>
                      <th style={th}>Produit / service</th>
                      <th style={{ ...th, width: 150 }}>Modèle</th>
                      <th style={{ ...th, width: 150 }}>Fournisseur</th>
                      <th style={{ ...th, textAlign: 'right', width: 62 }}>Qté</th>
                      <th style={{ ...th, textAlign: 'right', width: 96 }}>Prix unitaire</th>
                      <th style={{ ...th, textAlign: 'right', width: 92 }}>Total net</th>
                      {isAdmin && <th style={{ ...th, width: 30 }}></th>}
                    </tr></thead>
                    <tbody>
                      {p.lignes.map((l) => (
                        <tr key={l.id}>
                          <td style={td}>{isAdmin ? <input defaultValue={l.produit} onBlur={(e) => { if (e.target.value.trim() !== l.produit) void run(updateImplLigne(l.id, { produit: e.target.value.trim() })) }} style={cellIn} /> : l.produit}</td>
                          <td style={td}>{isAdmin ? <input defaultValue={l.modele} placeholder="réf. / modèle" onBlur={(e) => { if (e.target.value.trim() !== l.modele) void run(updateImplLigne(l.id, { modele: e.target.value.trim() })) }} style={cellIn} /> : (l.modele || '—')}</td>
                          <td style={td}>{isAdmin ? <input defaultValue={l.fournisseur ?? ''} onBlur={(e) => { if ((e.target.value.trim() || null) !== (l.fournisseur ?? null)) void run(updateImplLigne(l.id, { fournisseur: e.target.value.trim() })) }} style={cellIn} /> : (l.fournisseur ?? '—')}</td>
                          <td style={{ ...td, textAlign: 'right' }}>{isAdmin
                            ? <input type="number" step="any" min={0} defaultValue={l.qty} onBlur={(e) => { const n = Number(e.target.value); if (isFinite(n) && n !== l.qty) void run(updateImplLigne(l.id, { qty: n })) }} style={{ ...cellIn, textAlign: 'right', width: 56 }} />
                            : <span style={{ fontVariantNumeric: 'tabular-nums' }}>{l.qty}</span>}</td>
                          <td style={{ ...td, textAlign: 'right' }}>{isAdmin
                            ? <input type="number" step="any" defaultValue={l.prixNet} onBlur={(e) => { const n = Number(e.target.value); if (isFinite(n) && n !== l.prixNet) void run(updateImplLigne(l.id, { prixNet: n })) }} style={{ ...cellIn, textAlign: 'right', width: 88 }} />
                            : <span style={{ fontVariantNumeric: 'tabular-nums' }}>{fmtE(l.prixNet)}</span>}</td>
                          <td style={{ ...td, textAlign: 'right', fontWeight: 700, fontVariantNumeric: 'tabular-nums', whiteSpace: 'nowrap' }}>{fmtE(l.qty * l.prixNet)}</td>
                          {isAdmin && <td style={{ ...td, textAlign: 'center' }}><button title="Supprimer la ligne" onClick={() => { if (window.confirm(`Supprimer « ${l.produit} » ?`)) void run(deleteImplLigne(l.id)) }} style={{ border: 'none', background: 'none', color: '#9B2C2C', cursor: 'pointer', fontSize: '13px', fontFamily: 'inherit' }}>✕</button></td>}
                        </tr>
                      ))}
                    </tbody>
                  </table>
                  </div>
                )}
                {p.lignes.length === 0 && <div style={{ fontSize: '12px', color: '#B8B2A8', padding: '6px 0' }}>{p.code === 'provision' ? 'Poste calculé (provision_pct du référentiel) — pas de ligne de catalogue.' : 'Aucune ligne au catalogue pour ce poste.'}</div>}
                {isAdmin && p.code !== 'provision' && (
                  <div style={{ marginTop: 12 }}>
                    <button onClick={() => void run(addImplLigne(p.code, { produit: 'Nouvelle ligne', qty: 1, prixNet: 0 }))} disabled={busy} style={{ border: '1px dashed rgba(35,34,32,.25)', background: 'none', color: '#5C5950', borderRadius: 999, padding: '6px 14px', fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>＋ Ajouter une ligne</button>
                  </div>
                )}
              </div>
            )}
          </div>
        )
      })}
    </div>
  )
}
