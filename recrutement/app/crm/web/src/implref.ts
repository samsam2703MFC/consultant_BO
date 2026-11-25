import type { ImplRefPoste, Implantation, ImplOverride, ImplPnl, PnlPoste } from './api'

/* Le référentiel de saisie du dossier d'implantation — sections, libellés
 * d'options et formules — vit ici plutôt que dans l'écran : le dossier
 * imprimable (DossierImpl.tsx) lit EXACTEMENT les mêmes définitions, si bien
 * qu'un champ ajouté à l'écran apparaît d'office dans le document. */

export type Champ = [string, string, 'text' | 'num' | 'money' | 'pct' | 'bool' | 'date' | 'select' | 'calc' | 'json' | 'consultant', string, string, string[]?]
export type Section = { id: string; titre: string; table: string; intro: string; champs: Champ[] }

export const OPT: Record<string, string> = {
  prospect: 'Prospect', signe: 'Signé', en_travaux: 'En travaux', ouvert: 'Ouvert', ferme: 'Fermé',
  centre_ville: 'Centre-ville', peripherie: 'Périphérie', retail_park: 'Retail park', gare: 'Gare', galerie: 'Galerie',
  casco: 'Casco', renover: 'À rénover', reprise: 'Reprise', commercial_9ans: 'Commercial 9 ans',
  commercial_3_6_9: 'Commercial 3-6-9', precaire: 'Précaire', gestion: 'Contrat de gestion',
  BE: 'Belgique', FR: 'France', LU: 'Luxembourg', NL: 'Pays-Bas',
  A_parcours_paye: 'A — parcours payé', B_heures_libres: 'B — heures libres',
  reseau_moyen: 'Moyenne réseau', boutique_comparable: 'Boutique comparable', etude_locale: 'Étude locale', manuel: 'Manuel',
}

export const SECTIONS: Section[] = [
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

export const fmtE = (n: number) => new Intl.NumberFormat('fr-BE', { maximumFractionDigits: 0 }).format(Math.round(n)) + ' €'
/** Brut d'un poste = somme de ses lignes de catalogue (sinon le montant stocké). */
export const posteBrut = (p: ImplRefPoste) => (p.lignes.length ? p.lignes.reduce((s, l) => s + l.qty * l.prixNet, 0) : p.brut)
export const mens = (P: number, tauxPct: number, nMois: number) => { if (P <= 0 || nMois <= 0) return 0; const t = tauxPct / 100 / 12; return t === 0 ? P / nMois : P * t / (1 - Math.pow(1 + t, -nMois)) }


/* ---------------------------------------------------------------------------
 * LE calcul du dossier — écrit une fois, lu par l'écran Implantations et par le
 * dossier PDF. Deux implémentations finiraient par diverger, et c'est le papier
 * qui partirait chez le banquier avec le mauvais chiffre.
 *
 * Règle client (sept. 2026) : le référentiel est la base ; une surcharge de
 * projet (devis, facture) le remplace ligne à ligne, et TOUT se recalcule sur
 * l'affiné — budget, apport exigé, endettement, compte d'exploitation.
 * --------------------------------------------------------------------------- */

/** Les textes des deux lignes finales du compte de résultat, tels que réglés dans le Référentiel. */
export const pnlLabels = (pnl: ImplPnl | undefined) => ({
  ebitda: (pnl?.labels?.ebitda ?? '').trim() || 'EBITDA',
  resultat: (pnl?.labels?.resultat ?? '').trim() || 'Résultat avant impôt',
})
/** Libellés des lignes d'exploitation, lus de la structure réseau (pour nommer une surcharge « exploit:<key> »). */
export const exploitLibelles = (pnl: ImplPnl | undefined): [string, string][] =>
  (pnl?.items ?? []).flatMap((it) => (it.kind === 'rubrique' ? it.postes.map((p) => [p.key, p.libelle] as [string, string]) : []))

export const SOURCE_LABEL: Record<ImplOverride['source'], string> = { devis: 'devis', facture: 'facture', estimation: 'estimation' }

/** Montée en charge du réseau — la règle de l'étude de marché : trois ans pour
 *  arriver au plan, 70 % du CA prévu la première année, 80 % la deuxième, 90 %
 *  la troisième, le plan à partir de la quatrième. Le dossier projette le
 *  compte d'exploitation sur ces trois années (demande client, oct. 2026). */
export const RAMPE_PCT: readonly number[] = [70, 80, 90]

export type PosteCalc = {
  p: ImplRefPoste
  exclu: boolean            // module non activé dans le compteur
  ref: number               // montant référentiel (Σ lignes du catalogue, ou provision calculée)
  retenu: number            // ce qui compte : la surcharge si elle existe, sinon ref
  ovr: ImplOverride | null
}
export type ExploitCalc = {
  k: string; lib: string
  refPct: number            // % réseau
  refAn: number             // ce que donne le % réseau, en € / an
  retenuAn: number          // ce qui compte, en € / an
  ovr: ImplOverride | null
  poste: PnlPoste           // la définition réseau (description, gestion, PCMN, special)
  duBail: boolean           // ligne loyer lue du bail du dossier (pas un %)
}
/** Une ligne du compte de résultat, dans l'ordre d'affichage : rubrique (avec ses
 *  postes et son total), ou sous-total calculé par formule. */
export type PnlCalcItem =
  | { kind: 'rubrique'; key: string; libelle: string; lignes: ExploitCalc[]; refAn: number; retenuAn: number }
  | { kind: 'soustotal'; key: string; libelle: string; formule: string; refAn: number; retenuAn: number
      /** Termes de la formule « a − b » (clés), pour la réécrire dans une autre langue. */
      a: string; b: string }
/** Le compte d'exploitation d'UNE année de la montée en charge : le CA de
 *  l'année, puis chaque rubrique, poste et sous-total par sa clé. Les % du
 *  référentiel suivent le CA de l'année ; le loyer du bail, les réels saisis
 *  en € et la charge financière, eux, ne bougent pas. */
export type AnneeCalc = {
  n: number                 // 1, 2, 3
  pct: number               // part du plan (70, 80, 90)
  caA: number
  parCle: Record<string, number>   // rubriques, sous-totaux ET postes, en € / an (charges positives)
  totCharges: number; ebitda: number; finA: number; resultat: number
}
export type DossierCalc = {
  surface: number; labo: number; caA: number; caM: number
  postes: PosteCalc[]
  provisionRef: number; provision: number
  budgetRef: number; budget: number
  garantie: number; ligneCredit: number; global: number   // produits bancaires (sans apport) et investissement global du projet
  credit: number; leasing: number; apport: number; pret: number; charge: number; endet: number
  exploit: ExploitCalc[]    // toutes les lignes, à plat (loyer compris)
  pnl: PnlCalcItem[]        // la structure : rubriques + sous-totaux, dans l'ordre
  totChargesRef: number; ebitdaRef: number   // ce que donnerait le référentiel seul
  loyerA: number; totCharges: number; ebitda: number; finA: number; resultat: number
  annees: AnneeCalc[]       // la projection sur trois ans (RAMPE_PCT), mêmes règles que le plan
  nbAffines: number         // combien de lignes (postes + exploitation) portent une surcharge
}

const num = (x: unknown) => { const n = Number(x); return isFinite(n) ? n : 0 }

export function calculerDossier(d: Implantation): DossierCalc {
  const v = d.v
  const eff = (k: string) => num(d.reseau.ref[k])
  const ovr = d.overrides ?? {}
  const surface = num(v.surface_totale_m2) + (v.module_cafe ? 50 : 0) + (v.module_producteur ? 50 : 0)
  const labo = Math.max(0, num(v.surface_totale_m2) - num(v.surface_vente_m2) - num(v.surface_reserve_m2))
  const caA = num(v.ca_annuel_plan)
  const caM = caA / 12

  // --- Investissement ---
  let nbAffines = 0
  const postes: PosteCalc[] = d.reseau.postes.map((p) => {
    const exclu = (p.module === 'cafe' && !v.module_cafe) || (p.module === 'producteur' && !v.module_producteur)
    const o = ovr['poste:' + p.code] ?? null
    const ref = posteBrut(p)
    const retenu = o ? o.valeur : ref
    if (o && !exclu && p.code !== 'provision') nbAffines++
    return { p, exclu, ref, retenu, ovr: o }
  })
  let creditRef = 0, leasingRef = 0, credit = 0, leasing = 0
  for (const x of postes) {
    if (x.exclu || x.p.code === 'provision') continue
    if (x.p.financement === 'leasing') { leasingRef += x.ref; leasing += x.retenu } else { creditRef += x.ref; credit += x.retenu }
  }
  const provisionRef = (creditRef + leasingRef) * eff('provision_pct') / 100
  const provision = (credit + leasing) * eff('provision_pct') / 100
  // La provision se lit dans la liste comme les autres postes, avec sa valeur calculée.
  for (const x of postes) if (x.p.code === 'provision') { x.ref = provisionRef; x.retenu = provision; x.ovr = null }
  const budgetRef = creditRef + leasingRef + provisionRef
  credit += provision
  const budget = credit + leasing
  // Produits bancaires du décompte du DIP : la garantie locative (celle du bail, sinon le référentiel) et la ligne de
  // crédit opérationnelle. Sans apport, mais dans l'investissement global du projet — le même total que le DIP.
  const garantie = num(v.garantie_locative) > 0 ? num(v.garantie_locative) : eff('garantie_locative_ref')
  const ligneCredit = eff('ligne_credit_montant')
  const global = budget + garantie + ligneCredit
  const apport = credit * eff('apport_credit_pct') / 100 + leasing * eff('apport_leasing_pct') / 100
  const pret = Math.max(0, apport - num(v.apport_candidat))
  const mCred = mens(credit * (1 - eff('apport_credit_pct') / 100), eff('credit_taux'), eff('credit_duree_mois'))
  const mLeas = mens(leasing * (1 - eff('apport_leasing_pct') / 100), eff('leasing_taux'), eff('leasing_duree_mois'))
  const mPret = mens(pret, eff('pret_marque_taux'), eff('pret_marque_duree_mois'))
  const charge = mCred + mLeas + mPret
  const endet = caM > 0 ? ((mCred + mPret) / caM) * 100 : 0

  // --- Exploitation : la structure réseau (rubriques, postes, sous-totaux) ---
  // Le loyer n'est pas un % : c'est le bail. Sans bail renseigné, le % réseau
  // du poste « loyer » sert d'estimation — et le dossier le dit.
  const bail = (num(v.loyer_mensuel) + num(v.charges_mensuelles)) * 12
  const bailRenseigne = v.loyer_mensuel != null && String(v.loyer_mensuel) !== '' && num(v.loyer_mensuel) > 0
  const items = d.reseau.pnl?.items ?? []
  /** Une ligne d'exploitation pour un CA donné : le % réseau (référentiel), ou
   *  le retenu — surcharge en % (suit le CA) ou en € (fixe) — ; le loyer du bail
   *  est fixe quel que soit le CA. */
  const ligneAn = (p: PnlPoste, caX: number, retenu: boolean): number => {
    const pctAn = caX * num(p.pct) / 100
    if (p.special === 'loyer') return bailRenseigne ? bail : pctAn
    const o = retenu ? (ovr['exploit:' + p.key] ?? null) : null
    return o ? (o.unit === 'pct' ? caX * o.valeur / 100 : o.valeur) : pctAn
  }
  /** Toute la structure (rubriques, postes, sous-totaux) valorisée pour un CA :
   *  UNE fonction pour le référentiel, le retenu et chaque année de la montée en
   *  charge — trois calculs qui ne peuvent donc pas diverger. */
  const structure = (caX: number, retenu: boolean) => {
    const parCle: Record<string, number> = {}
    const rubTot: Record<string, number> = {}
    const subTot: Record<string, number> = {}
    let tot = 0
    for (const it of items) {
      if (it.kind === 'rubrique') {
        let r = 0
        for (const p of it.postes) { const x = ligneAn(p, caX, retenu); parCle[p.key] = x; r += x }
        rubTot[it.key] = r; parCle[it.key] = r; tot += r
      } else {
        const a = it.a === 'ca' ? caX : (subTot[it.a] ?? caX)
        const b = it.b === 'all' ? Object.values(rubTot).reduce((s, x) => s + x, 0) : (rubTot[it.b] ?? 0)
        subTot[it.key] = a - b; parCle[it.key] = a - b
      }
    }
    return { parCle, tot }
  }
  const R = structure(caA, false)
  const T = structure(caA, true)
  const exploit: ExploitCalc[] = []
  const pnl: PnlCalcItem[] = []
  let loyerA = 0
  for (const it of items) {
    if (it.kind === 'rubrique') {
      const lignes: ExploitCalc[] = it.postes.map((p) => {
        const refPct = num(p.pct)
        if (p.special === 'loyer') { loyerA += T.parCle[p.key]; return { k: p.key, lib: p.libelle, refPct, refAn: R.parCle[p.key], retenuAn: T.parCle[p.key], ovr: null, poste: p, duBail: bailRenseigne } }
        const o = ovr['exploit:' + p.key] ?? null
        if (o) nbAffines++
        return { k: p.key, lib: p.libelle, refPct, refAn: R.parCle[p.key], retenuAn: T.parCle[p.key], ovr: o, poste: p, duBail: false }
      })
      exploit.push(...lignes)
      pnl.push({ kind: 'rubrique', key: it.key, libelle: it.libelle, lignes, refAn: R.parCle[it.key], retenuAn: T.parCle[it.key] })
    } else {
      const nomA = it.a === 'ca' ? "chiffre d'affaires" : (pnl.find((x) => x.key === it.a)?.libelle ?? it.a)
      const nomB = it.b === 'all' ? 'toutes les rubriques' : (pnl.find((x) => x.key === it.b)?.libelle ?? it.b)
      pnl.push({ kind: 'soustotal', key: it.key, libelle: it.libelle, formule: `${nomA} − ${nomB}`, refAn: R.parCle[it.key], retenuAn: T.parCle[it.key], a: it.a, b: it.b })
    }
  }
  const totChargesRef = R.tot
  const totCharges = T.tot
  const ebitdaRef = caA - totChargesRef
  const ebitda = caA - totCharges
  const finA = charge * 12
  const resultat = ebitda - finA
  // La montée en charge : le même calcul, sur le CA de chaque année.
  const annees: AnneeCalc[] = RAMPE_PCT.map((pct, i) => {
    const caX = caA * pct / 100
    const S = structure(caX, true)
    const eb = caX - S.tot
    return { n: i + 1, pct, caA: caX, parCle: S.parCle, totCharges: S.tot, ebitda: eb, finA, resultat: eb - finA }
  })

  return { surface, labo, caA, caM, postes, provisionRef, provision, budgetRef, budget, garantie, ligneCredit, global, credit, leasing, apport, pret, charge, endet, exploit, pnl, totChargesRef, ebitdaRef, loyerA, totCharges, ebitda, finA, resultat, annees, nbAffines }
}
