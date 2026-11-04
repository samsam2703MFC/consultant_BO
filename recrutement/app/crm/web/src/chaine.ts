/**
 * Chaîne des contrats — règles partagées par le Registre légal (ModelesLegaux) et
 * l'assistant franchisé (AssistantContrat). Le réglage vit côté serveur
 * (`lib/chaine.php`, GET|PUT /contrats/chaine) ; ici : les libellés, la condition
 * d'un maillon pour un candidat, son étape (le lien du modèle à l'étape), son nom court.
 */
import type { CondChaine, DocTemplate, MaillonChaine } from './api'
import { tplStageLinks } from './DocSettings'

export const CONDS_CHAINE: { v: CondChaine; l: string; titre: string }[] = [
  { v: 'toujours', l: 'Toujours', titre: 'Pour chaque dossier' },
  { v: 'pret', l: 'Si prêt de la marque', titre: 'Prêt de la marque = oui (pacte_pret, assistant → Contrat)' },
  { v: 'associe', l: 'Si contrat d’associé', titre: 'Contrat d’associé = oui (associe_contrat, oui par défaut)' },
  { v: 'constituee', l: 'Si société constituée', titre: 'Société du franchisé = constituée (franchise_statut)' },
  { v: 'formation', l: 'Si société en formation', titre: 'Société du franchisé = en formation (franchise_statut, par défaut)' },
  { v: 'deux', l: 'Si deuxième personne', titre: 'Deuxième personne = oui (deuxieme_personne, Générer du DIP)' },
  { v: 'signe', l: 'Si le contrat est signé', titre: 'L’étape « Signature » est validée' },
]
export const libCond = (c: CondChaine) => CONDS_CHAINE.find((x) => x.v === c)?.l ?? c

/** Ce qu'un dossier dit des conditions : ses valeurs retenues (crm_doc_valeurs) et son parcours. */
export type DossierChaine = { pret: boolean; associe: boolean; constituee: boolean; deux: boolean; signe: boolean }
export const dossierDe = (vals: Record<string, string>, signe: boolean): DossierChaine => {
  const v = (k: string) => (vals[k] ?? '').trim().toLowerCase()
  return {
    pret: v('pacte_pret') === 'oui',
    associe: v('associe_contrat') !== 'non',
    constituee: /^constitu/.test(v('franchise_statut')),
    deux: v('deuxieme_personne') === 'oui',
    signe,
  }
}
export const condRemplie = (cond: CondChaine, d: DossierChaine) =>
  cond === 'toujours' ? true : cond === 'formation' ? !d.constituee : !!d[cond]

/** Le maillon qui porte l'étape (ou « à la demande ») d'un maillon généré « avec » un autre. */
export function racine(chaine: MaillonChaine[], code: string): MaillonChaine | null {
  const par = new Map(chaine.map((m) => [m.code, m]))
  let cur = par.get(code) ?? null
  for (let n = 0; cur && cur.dec === 'avec' && n < 50; n++) cur = par.get(cur.avec ?? '') ?? null
  return cur
}

/** L'étape où un modèle est relié EN PROPRE (pas celle où son modèle principal l'emmène). */
export function etapeDuModele(t: DocTemplate | undefined, templates: DocTemplate[]): string {
  if (!t) return ''
  const principal = t.annexeDe ? templates.find((p) => p.id === t.annexeDe) : undefined
  const duPrincipal = new Set(principal ? tplStageLinks(principal).map((l) => l.stageLabel) : [])
  const propres = tplStageLinks(t).filter((l) => !duPrincipal.has(l.stageLabel))
  return (propres[0] ?? tplStageLinks(t)[0])?.stageLabel ?? ''
}

/** Nom court d'un maillon (colonnes du tableau, badges). */
const COURTS: Record<string, string> = { dip: 'DIP', 'dip-annexe-7': 'Contrat', 'contrat-associe': 'Associé', 'convention-pret': 'Prêt', 'pacte-actionnaires': 'Pacte', 'avenant-contrat': 'Avenant', 'guide-pre-ouverture': 'Guide', 'guide-formations-competences': 'Formations' }
export const nomCourt = (code: string, t?: DocTemplate) => COURTS[code] ?? (t?.name ?? code).replace(/^DIP · /, '').split(/[—–-]/)[0].trim().slice(0, 14)
/** Nom lisible d'un maillon. */
const NOMS: Record<string, string> = { dip: 'DIP', 'dip-annexe-7': 'Contrat de franchise', 'contrat-associe': 'Contrat d’associé', 'convention-pret': 'Convention de prêt avec garantie', 'pacte-actionnaires': 'Pacte d’actionnaires', 'avenant-contrat': 'Avenant au contrat', 'guide-pre-ouverture': 'Guide pré-ouverture', 'guide-formations-competences': 'Guide des formations et compétences' }
export const nomMaillon = (code: string, t?: DocTemplate) => NOMS[code] ?? t?.name ?? code

/** Les maillons générés dans le même geste qu'un maillon racine (lui compris), dans l'ordre de la chaîne. */
export const geste = (chaine: MaillonChaine[], code: string) => chaine.filter((m) => racine(chaine, m.code)?.code === code)

/** La chaîne de départ (celle du serveur, `chaine_defaut`) : sert tant que la chaîne enregistrée n'est pas lue. */
export const CHAINE_DEFAUT: MaillonChaine[] = [
  { code: 'dip', dec: 'etape', cond: 'toujours', oblig: true },
  { code: 'dip-annexe-7', dec: 'etape', cond: 'toujours', oblig: true },
  { code: 'contrat-associe', dec: 'avec', avec: 'dip-annexe-7', cond: 'associe', oblig: true },
  { code: 'convention-pret', dec: 'avec', avec: 'dip-annexe-7', cond: 'pret', oblig: true },
  { code: 'pacte-actionnaires', dec: 'avec', avec: 'convention-pret', cond: 'pret', oblig: true },
  { code: 'guide-pre-ouverture', dec: 'etape', cond: 'signe', oblig: false },
  { code: 'guide-formations-competences', dec: 'etape', cond: 'signe', oblig: false },
  { code: 'avenant-contrat', dec: 'demande', cond: 'signe', oblig: false },
]
/** « si prêt », « si associé »… : l'état d'un document dont la condition n'est pas remplie (frise). */
export const siCond: Record<CondChaine, string> = { toujours: '', pret: 'si prêt', associe: 'si associé', constituee: 'si constituée', formation: 'si en formation', deux: 'si 2e personne', signe: 'si signé' }
