import type { ImplRefPoste } from './api'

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
