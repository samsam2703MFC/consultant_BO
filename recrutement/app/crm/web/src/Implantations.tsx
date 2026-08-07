import { useEffect, useMemo, useState } from 'react'
import {
  listImplantations, getImplantation, saveImplantation, saveImplReseau,
  type ImplListItem, type Implantation, type ImplFour, type ImplReseau,
} from './api'

/* Back-office des implantations — maquette v4 validée (livraison-implantations.zip).
 * Une seule vue « dossier » (le spécifique) ; le référentiel réseau (fixe pour
 * toutes les implantations) vit derrière l'icône ⚙️ en bas du menu, en tiroir.
 * Chaque champ affiche sa colonne crm_loc_… ; NULL dans « over » = hérité. */

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"
const card: React.CSSProperties = { background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '20px 24px', marginBottom: 14, scrollMarginTop: 14 }
const mono: React.CSSProperties = { fontFamily: 'ui-monospace,SFMono-Regular,Menlo,monospace', fontSize: '10.5px', color: '#B08A8F', fontWeight: 400 }
const introS: React.CSSProperties = { fontSize: '12px', color: '#8A847C', lineHeight: 1.55, margin: '6px 0 14px', maxWidth: '92ch' }
const inpS: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '13.5px', fontWeight: 600, color: '#232220', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 9, padding: '9px 11px' }
const th: React.CSSProperties = { fontSize: '9.5px', letterSpacing: '.08em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, textAlign: 'left', padding: '0 8px 7px 0', borderBottom: '1px solid #EFEAE2' }
const td: React.CSSProperties = { padding: '8px 8px 8px 0', borderBottom: '1px solid #F5F1EA', fontSize: '12.5px', verticalAlign: 'middle' }

type Champ = [string, string, 'text' | 'num' | 'money' | 'pct' | 'bool' | 'date' | 'select' | 'calc' | 'json', string, string, string[]?]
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
      ['candidat_id', 'Candidat rattaché', 'text', '', 'Nom de la fiche candidat / franchisé.'],
      ['responsable', 'Responsable réseau', 'text', '', 'Interlocuteur franchiseur qui suit le dossier.'],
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
  {
    id: 'calendrier', titre: 'Calendrier & formation', table: 'crm_loc',
    intro: "L'ouverture cible pilote le rétro-planning (58 semaines) ; l'option de formation hérite du réseau si non choisie.",
    champs: [
      ['date_ouverture_cible', 'Ouverture cible', 'date', '', ''],
      ['date_signature_bail', 'Signature du bail', 'date', '', ''],
      ['date_debut_travaux', 'Ouverture du chantier', 'date', '', ''],
      ['date_debut_formation', 'Départ de la formation', 'date', '', ''],
      ['formation_option', 'Option de formation', 'select', '', 'Vide = défaut réseau.', ['A_parcours_paye', 'B_heures_libres']],
      ['date_ouverture_reelle', 'Ouverture réelle', 'date', '', ''],
    ],
  },
]

/* Écarts au réseau : colonne, libellé, unité, règle courte. */
const ECARTS: [string, string, string, string][] = [
  ['food_cost_pct', 'Food cost', '% du CA', ''],
  ['emballage_pct', 'Emballages', '% du CA', ''],
  ['energie_pct', 'Énergie', '% du CA', ''],
  ['royalties_pct', 'Royalties', '% du CA', ''],
  ['marketing_pct', 'Redevance marketing', '% du CA', ''],
  ['maintenance_pct', 'Maintenance & nettoyage', '% du CA', ''],
  ['assurances_pct', 'Assurances & licences', '% du CA', ''],
  ['autres_pct', 'Autres frais généraux', '% du CA', ''],
  ['personnel_pct', 'Personnel', '% du CA', 'Gérant compris.'],
  ['credit_taux', 'Taux du crédit', '% / an', 'Négocié avec la banque de la zone.'],
  ['credit_duree_mois', 'Durée du crédit', 'mois', ''],
  ['leasing_taux', 'Taux du leasing', '% / an', ''],
  ['leasing_duree_mois', 'Durée du leasing', 'mois', ''],
  ['apport_credit_pct', 'Quotité d’apport — crédit', '%', ''],
  ['apport_leasing_pct', 'Quotité d’apport — leasing', '%', ''],
  ['pret_marque_pct', 'Prêt de la marque', '% invest.', ''],
  ['pret_marque_taux', 'Taux du prêt de la marque', '% / an', ''],
  ['pret_marque_duree_mois', 'Durée du prêt de la marque', 'mois', ''],
  ['ligne_credit_pct', 'Ligne de crédit opérationnelle', '% du CA', 'Assiette : CA plan.'],
  ['provision_pct', 'Provision pour imprévus', '% budget', ''],
  ['plafond_endettement', 'Plafond d’endettement', '%', "Seuil d'alerte."],
]

const fmtE = (n: number) => new Intl.NumberFormat('fr-BE', { maximumFractionDigits: 0 }).format(Math.round(n)) + ' €'
const mens = (P: number, tauxPct: number, nMois: number) => { if (P <= 0 || nMois <= 0) return 0; const t = tauxPct / 100 / 12; return t === 0 ? P / nMois : P * t / (1 - Math.pow(1 + t, -nMois)) }

export default function Implantations({ isAdmin }: { isAdmin: boolean }) {
  const [list, setList] = useState<ImplListItem[]>([])
  const [id, setId] = useState('')
  const [d, setD] = useState<Implantation | null>(null)
  const [dirty, setDirty] = useState(false)
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState('')
  const [netOpen, setNetOpen] = useState(false)

  useEffect(() => { void listImplantations().then((l) => { setList(l); if (l.length && !id) setId(l[0].id) }) }, [])   // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { if (id) { setD(null); void getImplantation(id).then((x) => { setD(x); setDirty(false) }) } }, [id])

  const num = (x: unknown) => { const n = Number(x); return isFinite(n) ? n : 0 }
  const eff = (k: string) => { const o = d?.over[k]; return o !== undefined ? o : num(d?.reseau.ref[k]) }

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
      let retenu = p.brut * p.echelle
      if (p.code === 'gros_oeuvre') {
        const o = d.pm2.find((x) => x.ouvrage === 'gros_oeuvre')
        const net = d.reseau.prixM2.find((x) => x.ouvrage === 'gros_oeuvre')
        if (o && net && net.prixNet > 0) retenu = retenu * (o.prixNet / net.prixNet)
      }
      if (p.financement === 'leasing') leasing += retenu; else credit += retenu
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

  const patch = (fn: (x: Implantation) => void) => { setD((x) => { if (!x) return x; const y = { ...x, v: { ...x.v }, over: { ...x.over }, pm2: [...x.pm2], fours: [...x.fours] }; fn(y); return y }); setDirty(true) }

  const save = async () => {
    if (!d || busy) return
    setBusy(true); setMsg('')
    const ok = await saveImplantation(d.v.id, { v: d.v, over: d.over, pm2: d.pm2, fours: d.fours })
    setBusy(false)
    setMsg(ok ? '✓ Enregistré' : "Échec de l'enregistrement — vérifiez la connexion.")
    if (ok) { setDirty(false); void listImplantations().then(setList) }
  }

  const nEcarts = d ? Object.keys(d.over).length + d.pm2.length : 0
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
      <div style={{ display: 'flex', alignItems: 'center', gap: 16, flexWrap: 'wrap', marginBottom: 14 }}>
        <div>
          <p style={{ fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: 0 }}>Implantations</p>
          <h1 style={{ fontSize: '26px', fontWeight: 400, letterSpacing: '-.02em', margin: '4px 0 0' }}>{d ? String(d.v.nom || '—') : 'Chargement…'}</h1>
        </div>
        <select className="crm-in" value={id} onChange={(e) => setId(e.target.value)} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.14)', borderRadius: 11, padding: '9px 13px', fontSize: '13px', fontWeight: 600, fontFamily: 'inherit', cursor: 'pointer', appearance: 'auto' }}>
          {list.map((l) => <option key={l.id} value={l.id}>📍 {l.ville || l.nom}{l.adresse ? ' — ' + l.adresse : ''}</option>)}
        </select>
        <div style={{ marginLeft: 'auto', display: 'flex', alignItems: 'center', gap: 10 }}>
          {msg && <span style={{ fontSize: '12px', fontWeight: 600, color: msg.startsWith('✓') ? '#1A6629' : '#9B2C2C' }}>{msg}</span>}
          <span style={{ fontSize: '11px', fontWeight: 600, color: dirty ? '#8A6215' : '#1A6629', background: dirty ? '#FBF6EC' : '#E7F2EA', borderRadius: 999, padding: '4px 11px' }}>{dirty ? 'Modifié' : 'À jour'}</span>
          <button onClick={save} disabled={busy || !d} style={{ background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '10px 22px', fontSize: '13px', fontWeight: 600, fontFamily: 'inherit', cursor: 'pointer', opacity: busy ? 0.6 : 1 }}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button>
        </div>
      </div>

      {c && d && (
        <div style={{ display: 'flex', gap: 10, marginBottom: 16, flexWrap: 'wrap' }}>
          {([['Surface', c.surface.toLocaleString('fr-BE') + ' m²', ''],
            ['CA plan', fmtE(c.caM) + ' / mois', ''],
            ['Budget reconstitué', fmtE(c.budget), ''],
            ['Apport exigé', fmtE(c.apport), ''],
            ['Endettement', c.endet.toFixed(1).replace('.', ',') + ' %', c.endet > plafond ? '#9B2C2C' : '#1A6629'],
            ['Écarts au réseau', String(nEcarts), ACCENT]] as const).map(([l, v, col]) => (
            <div key={l} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '10px 16px', minWidth: 116 }}>
              <div style={{ fontSize: '9.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600 }}>{l}</div>
              <div style={{ fontSize: '17px', marginTop: 3, fontWeight: 600, color: col || '#232220', whiteSpace: 'nowrap' }}>{v}{l === 'Endettement' && <span style={{ fontSize: '10.5px', color: '#B8B2A8', fontWeight: 400 }}> / plafond {plafond} %</span>}</div>
            </div>
          ))}
        </div>
      )}

      <div style={{ display: 'grid', gridTemplateColumns: 'minmax(220px, 268px) 1fr', gap: 16, alignItems: 'start' }} className="crm-msg-grid">
        <nav style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, padding: 8, position: 'sticky', top: 14 }}>
          {SECTIONS.map((s, i) => (
            <button key={s.id} onClick={() => go(s.id)} style={{ display: 'flex', alignItems: 'center', gap: 8, width: '100%', padding: '9px 12px', borderRadius: 9, fontSize: '12.5px', fontWeight: 600, color: '#3A3833', border: 'none', background: 'none', textAlign: 'left', fontFamily: 'inherit', cursor: 'pointer' }}>
              {i + 1} · {s.titre}<small style={{ marginLeft: 'auto', fontWeight: 400, color: '#B8B2A8', fontSize: '11px' }}>{s.champs.length}</small>
            </button>
          ))}
          <button onClick={() => go('ecarts')} style={{ display: 'flex', alignItems: 'center', gap: 8, width: '100%', padding: '9px 12px', borderRadius: 9, fontSize: '12.5px', fontWeight: 600, color: '#3A3833', border: 'none', background: 'none', textAlign: 'left', fontFamily: 'inherit', cursor: 'pointer' }}>
            7 · Écarts au réseau<span style={{ marginLeft: 'auto', background: '#F9EEF0', border: '1px solid rgba(141,29,44,.35)', color: ACCENT, borderRadius: 999, padding: '2px 9px', fontSize: '10px', fontWeight: 600 }}>{nEcarts}</span>
          </button>
          <button onClick={() => go('fournisseurs')} style={{ display: 'flex', alignItems: 'center', gap: 8, width: '100%', padding: '9px 12px', borderRadius: 9, fontSize: '12.5px', fontWeight: 600, color: '#3A3833', border: 'none', background: 'none', textAlign: 'left', fontFamily: 'inherit', cursor: 'pointer' }}>
            8 · Fournisseurs de la zone<small style={{ marginLeft: 'auto', fontWeight: 400, color: '#B8B2A8', fontSize: '11px' }}>{d?.reseau.fournisseurs.length ?? 0}</small>
          </button>
          <button onClick={() => go('investissement')} style={{ display: 'flex', alignItems: 'center', gap: 8, width: '100%', padding: '9px 12px', borderRadius: 9, fontSize: '12.5px', fontWeight: 600, color: '#3A3833', border: 'none', background: 'none', textAlign: 'left', fontFamily: 'inherit', cursor: 'pointer' }}>
            9 · Investissement<span style={{ marginLeft: 'auto', background: '#EFF4F0', border: '1px solid rgba(26,102,41,.2)', color: '#1A6629', borderRadius: 999, padding: '2px 9px', fontSize: '10px', fontWeight: 600 }}>simulateur</span>
          </button>
          <button onClick={() => setNetOpen(true)} style={{ marginTop: 10, borderTop: '1px solid rgba(35,34,32,.09)', paddingTop: 12, display: 'flex', alignItems: 'center', gap: 9, color: '#8A847C', cursor: 'pointer', background: 'none', border: 'none', borderRadius: 0, width: '100%', textAlign: 'left', fontFamily: 'inherit', padding: '12px 10px 6px' }}>
            <span style={{ width: 32, height: 32, borderRadius: 9, background: '#F1ECE4', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '14px', flex: '0 0 auto' }}>⚙️</span>
            <span style={{ fontSize: '11px', lineHeight: 1.35 }}><b style={{ display: 'block', color: '#5C5950', fontSize: '12px' }}>Référentiel réseau 🔒</b>fixe pour toutes les implantations — réglé une fois</span>
          </button>
        </nav>

        <main style={{ minWidth: 0 }}>
          {!d && <div style={{ ...card, color: '#B8B2A8', fontSize: '13px' }}>Chargement de l'implantation…</div>}
          {d && SECTIONS.map((s, i) => (
            <div key={s.id} id={'impl-' + s.id} style={card}>
              <h3 style={{ fontSize: '15px', fontWeight: 600, display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', margin: 0 }}>{i + 1} · {s.titre} <span style={mono}>{s.table}</span></h3>
              <div style={introS}>{s.intro}</div>
              <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(240px, 1fr))', gap: '14px 22px' }}>{s.champs.map(field)}</div>
            </div>
          ))}

          {d && (
            <div id="impl-ecarts" style={{ ...card, borderColor: 'rgba(141,29,44,.2)' }}>
              <h3 style={{ fontSize: '15px', fontWeight: 600, display: 'flex', alignItems: 'center', gap: 10, margin: 0 }}>7 · Écarts au réseau <span style={mono}>NULL = hérité · saisi = ce dossier</span></h3>
              <div style={introS}>Le dossier n'affiche pas les valeurs du référentiel — seulement ce qui s'en écarte ici. Un champ vidé (↺) revient à la valeur réseau : zéro n'est pas vide.</div>
              {(Object.keys(d.over).length > 0 || d.pm2.length > 0) ? (
                <table style={{ width: '100%', borderCollapse: 'collapse' }}>
                  <thead><tr><th style={th}>Donnée</th><th style={{ ...th, textAlign: 'right' }}>Réseau</th><th style={{ ...th, textAlign: 'right' }}>Ce dossier</th><th style={th}></th></tr></thead>
                  <tbody>
                    {ECARTS.filter(([k]) => d.over[k] !== undefined).map(([k, lib, unit]) => (
                      <tr key={k}>
                        <td style={td}>{lib} <span style={mono}>crm_loc_{k}</span></td>
                        <td style={{ ...td, textAlign: 'right', color: '#8A847C' }}>{num(d.reseau.ref[k])} {unit}</td>
                        <td style={{ ...td, textAlign: 'right' }}>
                          <input type="number" step="any" value={d.over[k]} onChange={(e) => patch((x) => { if (e.target.value === '') delete x.over[k]; else x.over[k] = Number(e.target.value) })}
                            style={{ fontFamily: FONT, fontSize: '12.5px', fontWeight: 600, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 8, padding: '5px 9px', width: 82, textAlign: 'right' }} /> {unit}
                        </td>
                        <td style={td}><span style={{ background: '#F9EEF0', border: '1px solid rgba(141,29,44,.35)', color: ACCENT, borderRadius: 999, padding: '2px 9px', fontSize: '10px', fontWeight: 600 }}>local <button onClick={() => patch((x) => { delete x.over[k] })} title="Revenir à la valeur réseau" style={{ border: 'none', background: 'none', color: ACCENT, cursor: 'pointer', fontWeight: 700, fontSize: '11px', fontFamily: 'inherit' }}>↺</button></span></td>
                      </tr>
                    ))}
                    {d.pm2.map((p) => {
                      const net = d.reseau.prixM2.find((x) => x.ouvrage === p.ouvrage)
                      return (
                        <tr key={p.ouvrage}>
                          <td style={td}>Prix m² — {net?.libelle ?? p.ouvrage} <span style={mono}>crm_loc_prix_m2</span></td>
                          <td style={{ ...td, textAlign: 'right', color: '#8A847C' }}>{net?.prixNet ?? '—'} €</td>
                          <td style={{ ...td, textAlign: 'right' }}>
                            <input type="number" step="any" value={p.prixNet} onChange={(e) => patch((x) => { const q = x.pm2.find((y) => y.ouvrage === p.ouvrage); if (q) q.prixNet = Number(e.target.value) || 0 })}
                              style={{ fontFamily: FONT, fontSize: '12.5px', fontWeight: 600, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 8, padding: '5px 9px', width: 82, textAlign: 'right' }} /> €
                          </td>
                          <td style={td}><span style={{ background: '#F9EEF0', border: '1px solid rgba(141,29,44,.35)', color: ACCENT, borderRadius: 999, padding: '2px 9px', fontSize: '10px', fontWeight: 600 }}>local <button onClick={() => patch((x) => { x.pm2 = x.pm2.filter((y) => y.ouvrage !== p.ouvrage) })} style={{ border: 'none', background: 'none', color: ACCENT, cursor: 'pointer', fontWeight: 700, fontSize: '11px', fontFamily: 'inherit' }}>↺</button></span></td>
                        </tr>
                      )
                    })}
                  </tbody>
                </table>
              ) : <div style={{ fontSize: '12.5px', color: '#B8B2A8', padding: '4px 0 8px' }}>Aucun écart : ce dossier suit le référentiel réseau à 100 %.</div>}
              <div style={{ display: 'flex', alignItems: 'center', gap: 8, paddingTop: 10, fontSize: '12px', color: '#B8B2A8' }}>
                ＋ Ajouter un écart :
                <select value="" onChange={(e) => { const k = e.target.value; if (!k) return; if (k.startsWith('pm2:')) { const ouv = k.slice(4); const net = d.reseau.prixM2.find((x) => x.ouvrage === ouv); patch((x) => { x.pm2.push({ ouvrage: ouv, prixNet: net?.prixNet ?? 0 }) }) } else patch((x) => { x.over[k] = num(d.reseau.ref[k]) }) }}
                  style={{ fontFamily: FONT, fontSize: '12px', border: '1px dashed rgba(35,34,32,.25)', background: 'none', borderRadius: 8, padding: '6px 8px', color: '#5C5950' }}>
                  <option value="">— choisir la donnée réseau à surcharger —</option>
                  {ECARTS.filter(([k]) => d.over[k] === undefined).map(([k, lib, unit]) => <option key={k} value={k}>{lib} (réseau : {num(d.reseau.ref[k])} {unit})</option>)}
                  {d.reseau.prixM2.filter((p) => !d.pm2.some((x) => x.ouvrage === p.ouvrage)).map((p) => <option key={p.ouvrage} value={'pm2:' + p.ouvrage}>Prix m² — {p.libelle} (réseau : {p.prixNet} €)</option>)}
                </select>
              </div>
            </div>
          )}

          {d && (
            <div id="impl-fournisseurs" style={card}>
              <h3 style={{ fontSize: '15px', fontWeight: 600, display: 'flex', alignItems: 'center', gap: 10, margin: 0 }}>8 · Fournisseurs de la zone <span style={mono}>crm_loc_fournisseurs</span></h3>
              <div style={introS}>Les corps de métier viennent du référentiel ; on nomme ici le prestataire retenu sur CETTE zone et son interlocuteur.</div>
              <div style={{ overflowX: 'auto' }}>
                <table style={{ width: '100%', borderCollapse: 'collapse', minWidth: 620 }}>
                  <thead><tr><th style={th}>Corps de métier</th><th style={th}>Entreprise retenue</th><th style={th}>Interlocuteur</th><th style={th}>Téléphone</th><th style={{ ...th, textAlign: 'center' }}>Devis reçu</th></tr></thead>
                  <tbody>
                    {d.reseau.fournisseurs.map((rf) => {
                      const fixed = !!rf.entreprise
                      const f: ImplFour = d.fours.find((x) => x.corps === rf.corps) ?? { corps: rf.corps, entreprise: '', contact: '', tel: '', email: '', devisRecu: false }
                      const set = (k: keyof ImplFour, val: string | boolean) => patch((x) => {
                        const i2 = x.fours.findIndex((y) => y.corps === rf.corps)
                        const next = { ...f, [k]: val }
                        if (i2 >= 0) x.fours[i2] = next; else x.fours.push(next)
                      })
                      const cell: React.CSSProperties = { fontFamily: FONT, fontSize: '12.5px', background: fixed ? '#F1ECE4' : '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 8, padding: '5px 9px', width: '100%', boxSizing: 'border-box' }
                      return (
                        <tr key={rf.corps}>
                          <td style={{ ...td, fontWeight: 600, whiteSpace: 'nowrap' }}>{rf.libelle}{fixed && <span style={{ marginLeft: 6, background: '#F1ECE4', color: '#8A847C', borderRadius: 999, padding: '2px 8px', fontSize: '10px', fontWeight: 600 }}>réseau</span>}</td>
                          <td style={td}><input value={fixed ? `${rf.entreprise} (${rf.reference ?? 'réseau'})` : f.entreprise} readOnly={fixed} placeholder="à retenir…" onChange={(e) => set('entreprise', e.target.value)} style={cell} /></td>
                          <td style={td}><input value={fixed ? '' : f.contact} readOnly={fixed} onChange={(e) => set('contact', e.target.value)} style={cell} /></td>
                          <td style={td}><input value={fixed ? '' : f.tel} readOnly={fixed} onChange={(e) => set('tel', e.target.value)} style={cell} /></td>
                          <td style={{ ...td, textAlign: 'center' }}><input type="checkbox" disabled={fixed} checked={f.devisRecu} onChange={(e) => set('devisRecu', e.target.checked)} /></td>
                        </tr>
                      )
                    })}
                  </tbody>
                </table>
              </div>
            </div>
          )}

          {d && c && (
            <div id="impl-investissement" style={card}>
              <h3 style={{ fontSize: '15px', fontWeight: 600, display: 'flex', alignItems: 'center', gap: 10, margin: 0 }}>9 · Investissement <span style={mono}>crm_loc — écrit par le simulateur</span> <span style={{ background: '#EFF4F0', border: '1px solid rgba(26,102,41,.2)', color: '#1A6629', borderRadius: 999, padding: '2px 9px', fontSize: '10px', fontWeight: 600 }}>lecture seule</span></h3>
              <div style={introS}>Estimation recalculée en direct depuis le compteur, le plan de CA et les écarts (formules de la documentation §6). La publication d'un scénario du simulateur écrira ces champs (étape 3) ; seul l'apport du candidat se saisit.</div>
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
                {field(['apport_candidat', 'Apport du candidat', 'money', '€', 'Seul champ saisissable de cette section.'])}
              </div>
            </div>
          )}
        </main>
      </div>

      {netOpen && d && <ReseauDrawer reseau={d.reseau} isAdmin={isAdmin} onClose={() => setNetOpen(false)} onSaved={(r) => setD((x) => (x ? { ...x, reseau: r } : x))} />}
    </div>
  )
}

/* Tiroir « Référentiel réseau » : le fixe, réglé une fois. Les défauts numériques
 * sont éditables par un administrateur ; catalogues affichés en lecture. */
function ReseauDrawer({ reseau, isAdmin, onClose, onSaved }: { reseau: ImplReseau; isAdmin: boolean; onClose: () => void; onSaved: (r: ImplReseau) => void }) {
  const [ref, setRef] = useState<Record<string, number | string>>({ ...reseau.ref })
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState('')
  const save = async () => {
    setBusy(true); setMsg('')
    const r = await saveImplReseau(ref)
    setBusy(false)
    if (r) { onSaved(r); setMsg('✓ Défauts réseau enregistrés') } else setMsg('Échec (réservé aux administrateurs).')
  }
  const numField = (k: string, lib: string, unit: string) => (
    <div key={k} style={{ display: 'grid', gridTemplateColumns: '1fr auto', gap: 10, alignItems: 'center', padding: '7px 0', borderBottom: '1px solid #F5F1EA', fontSize: '12.5px' }}>
      <span>{lib}<span style={{ ...mono, display: 'block' }}>crm_loc_ref_{k}</span></span>
      <span style={{ whiteSpace: 'nowrap' }}>
        <input type="number" step="any" disabled={!isAdmin} value={Number(ref[k] ?? 0)} onChange={(e) => setRef((x) => ({ ...x, [k]: Number(e.target.value) }))}
          style={{ fontFamily: FONT, fontSize: '12.5px', fontWeight: 600, background: isAdmin ? '#F9F8F5' : '#F1ECE4', border: '1px solid rgba(35,34,32,.12)', borderRadius: 8, padding: '5px 9px', width: 82, textAlign: 'right' }} /> {unit}
      </span>
    </div>
  )
  const groups: [string, [string, string, string][]][] = [
    ['🏦 Conditions de financement', [['credit_taux', 'Taux du crédit', '% / an'], ['credit_duree_mois', 'Durée du crédit', 'mois'], ['leasing_taux', 'Taux du leasing', '% / an'], ['leasing_duree_mois', 'Durée du leasing', 'mois'], ['apport_credit_pct', 'Quotité d’apport — crédit', '%'], ['apport_leasing_pct', 'Quotité d’apport — leasing', '%'], ['pret_marque_pct', 'Prêt de la marque', '% invest.'], ['pret_marque_taux', 'Taux du prêt de la marque', '% / an'], ['pret_marque_duree_mois', 'Durée du prêt de la marque', 'mois'], ['ligne_credit_pct', 'Ligne de crédit opérationnelle', '% du CA'], ['provision_pct', 'Provision pour imprévus', '% budget'], ['plafond_endettement', 'Plafond d’endettement', '%']]],
    ['📊 Structure de coûts (% du CA)', [['food_cost_pct', 'Food cost', '%'], ['emballage_pct', 'Emballages', '%'], ['energie_pct', 'Énergie', '%'], ['royalties_pct', 'Royalties', '%'], ['marketing_pct', 'Redevance marketing', '%'], ['maintenance_pct', 'Maintenance & nettoyage', '%'], ['assurances_pct', 'Assurances & licences', '%'], ['autres_pct', 'Autres frais généraux', '%'], ['personnel_pct', 'Personnel', '%']]],
  ]
  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 240 }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(28,25,22,.38)', backdropFilter: 'blur(1px)' }} />
      <aside style={{ position: 'absolute', top: 0, right: 0, bottom: 0, width: 'min(520px, 94vw)', background: '#FCFBF8', boxShadow: '-18px 0 50px rgba(28,25,22,.3)', padding: '22px 24px', overflowY: 'auto', borderRadius: '18px 0 0 18px', animation: 'crmUp .2s ease', fontFamily: FONT }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 6 }}>
          <span style={{ width: 34, height: 34, borderRadius: 10, background: '#F1ECE4', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '15px' }}>⚙️</span>
          <h2 style={{ fontSize: '17px', fontWeight: 600, margin: 0 }}>Référentiel réseau</h2>
          <button onClick={onClose} aria-label="Fermer" style={{ marginLeft: 'auto', width: 30, height: 30, borderRadius: 999, border: '1px solid rgba(35,34,32,.15)', background: '#fff', color: '#5C5950', cursor: 'pointer', fontSize: '13px' }}>✕</button>
        </div>
        <div style={{ fontSize: '11.5px', color: '#8A847C', lineHeight: 1.5, marginBottom: 14 }}>🔒 Fixe pour toutes les implantations — réglé une fois{isAdmin ? '' : ' (lecture seule : réservé aux administrateurs)'}. Chaque dossier en hérite ; les écarts se font dans le dossier, jamais ici.</div>
        {groups.map(([titre, items]) => (
          <details key={titre} open={titre.includes('financement')} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.09)', borderRadius: 12, marginBottom: 9, padding: '4px 14px 8px' }}>
            <summary style={{ cursor: 'pointer', fontSize: '12.5px', fontWeight: 600, padding: '9px 0' }}>{titre}</summary>
            {items.map(([k, lib, unit]) => numField(k, lib, unit))}
          </details>
        ))}
        <details style={{ background: '#fff', border: '1px solid rgba(35,34,32,.09)', borderRadius: 12, marginBottom: 9, padding: '4px 14px 10px' }}>
          <summary style={{ cursor: 'pointer', fontSize: '12.5px', fontWeight: 600, padding: '9px 0' }}>📦 Catalogue des postes ({reseau.postes.length}) <span style={mono}>crm_loc_ref_postes</span></summary>
          <table style={{ width: '100%', borderCollapse: 'collapse' }}>
            <tbody>
              {reseau.postes.map((p) => (
                <tr key={p.code}>
                  <td style={{ ...td, fontSize: '11.5px' }}>{p.libelle}{p.module && <span style={{ marginLeft: 5, color: '#B8B2A8', fontSize: '10px' }}>module</span>}</td>
                  <td style={{ ...td, fontSize: '11px', color: '#8A847C', whiteSpace: 'nowrap' }}>{p.financement === 'leasing' ? 'Leasing' : 'Crédit'}</td>
                  <td style={{ ...td, fontSize: '11.5px', textAlign: 'right', whiteSpace: 'nowrap' }}>{p.brut > 0 ? fmtE(p.brut) : 'calculé'}</td>
                  <td style={{ ...td, fontSize: '11px', color: '#8A847C', textAlign: 'right' }}>× {p.echelle.toFixed(2).replace('.', ',')}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </details>
        <details style={{ background: '#fff', border: '1px solid rgba(35,34,32,.09)', borderRadius: 12, marginBottom: 9, padding: '4px 14px 10px' }}>
          <summary style={{ cursor: 'pointer', fontSize: '12.5px', fontWeight: 600, padding: '9px 0' }}>📐 Prix de référence au m² ({reseau.prixM2.length}) <span style={mono}>crm_loc_ref_prix_m2</span></summary>
          <table style={{ width: '100%', borderCollapse: 'collapse' }}>
            <tbody>
              {reseau.prixM2.map((p) => (
                <tr key={p.ouvrage}><td style={{ ...td, fontSize: '11.5px' }}>{p.libelle}</td><td style={{ ...td, fontSize: '11.5px', textAlign: 'right', whiteSpace: 'nowrap' }}>{p.prixMin} – {p.prixNet} €/m²</td><td style={{ ...td, fontSize: '11px', color: '#8A847C', textAlign: 'right' }}>{p.surface}</td></tr>
              ))}
            </tbody>
          </table>
        </details>
        <details style={{ background: '#fff', border: '1px solid rgba(35,34,32,.09)', borderRadius: 12, marginBottom: 9, padding: '4px 14px 10px' }}>
          <summary style={{ cursor: 'pointer', fontSize: '12.5px', fontWeight: 600, padding: '9px 0' }}>🤝 Fournisseurs réseau ({reseau.fournisseurs.length}) <span style={mono}>crm_loc_ref_fournisseurs</span></summary>
          <table style={{ width: '100%', borderCollapse: 'collapse' }}>
            <tbody>
              {reseau.fournisseurs.map((f) => (
                <tr key={f.corps}><td style={{ ...td, fontSize: '11.5px' }}>{f.libelle}</td><td style={{ ...td, fontSize: '11.5px', textAlign: 'right', color: f.entreprise ? '#232220' : '#B8B2A8' }}>{f.entreprise ?? 'à nommer au dossier'}</td></tr>
              ))}
            </tbody>
          </table>
        </details>
        <div style={{ background: '#FBF6EC', border: '1px solid rgba(158,113,35,.25)', borderRadius: 10, padding: '10px 13px', fontSize: '11px', color: '#8A6215', lineHeight: 1.5, margin: '8px 0 12px' }}>⚠️ Modifier le référentiel change les défauts de <b>toutes</b> les implantations qui n'ont pas d'écart local sur la valeur.</div>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
          {msg && <span style={{ fontSize: '12px', fontWeight: 600, color: msg.startsWith('✓') ? '#1A6629' : '#9B2C2C' }}>{msg}</span>}
          {isAdmin && <button onClick={save} disabled={busy} style={{ marginLeft: 'auto', background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '9px 18px', fontSize: '12.5px', fontWeight: 600, fontFamily: 'inherit', cursor: 'pointer', opacity: busy ? 0.6 : 1 }}>{busy ? 'Enregistrement…' : 'Enregistrer les défauts réseau'}</button>}
        </div>
      </aside>
    </div>
  )
}
