/**
 * Réseau du DIP, chapitre I (client, 5 nov. 2026 : « B - Liste des entreprises appartenant au réseau » et « Nombre
 * d'exploitants faisant partie du réseau au titre d'un contrat de franchise, depuis ces trois dernières années » —
 * « doit être éditable dans un tableau, car les données reprises ne sont pas bonnes »).
 *
 * Saisi UNE fois pour le réseau dans Légal → Contrats → Conditions du contrat (bloc « Réseau du DIP »), rangé dans le
 * réglage du réseau `reseau_dip` (JSON, `crm_doc_termes`). À la génération, les sections du DIP
 * `<section data-reseau="filiales-be|filiales-autres|evolution">` sont remplacées par ces données (FR ou NL) ; sans
 * saisie, le texte du modèle reste. « Franchisés en Belgique » saisi l'emporte sur le compte du Cockpit.
 */
export type AnneeReseau = { an: string; membres: string; conclus: string; resilFr: string; resilMb: string; nonRenouv: string
  /** La raison des résiliations de l'année, en texte (client, 6 nov. 2026 : « une colonne à côté de résilié avec la raison : familiale »). */
  resilRaison?: string }
export type ReseauDip = { filialesBe: string; filialesAutres: string; franchises: string; annees: AnneeReseau[] }

export const RESEAU_DIP_CLE = 'reseau_dip'
export const INDICATEURS: { k: Exclude<keyof AnneeReseau, 'an' | 'resilRaison'>; fr: string; nl: string }[] = [
  { k: 'membres', fr: 'Membres du réseau', nl: 'Leden van het netwerk' },
  { k: 'conclus', fr: 'Accords conclus', nl: 'Gesloten overeenkomsten' },
  { k: 'resilFr', fr: 'Résiliés par L’ATELIER BY', nl: 'Beëindigd door L’ATELIER BY' },
  { k: 'resilMb', fr: 'Résiliés par membres', nl: 'Beëindigd door leden' },
  { k: 'nonRenouv', fr: 'Non-renouvelés', nl: 'Niet hernieuwd' },
]
/** Raisons proposées (liste du champ) et leur version néerlandaise ; une raison tapée autrement reste telle quelle. */
export const RAISONS_RESIL: { fr: string; nl: string }[] = [
  { fr: 'Familiale', nl: 'Familiale redenen' },
  { fr: 'Santé', nl: 'Gezondheid' },
  { fr: 'Financière', nl: 'Financiële redenen' },
  { fr: 'Accord mutuel', nl: 'Wederzijds akkoord' },
  { fr: 'Départ à la retraite', nl: 'Pensionering' },
  { fr: 'Déménagement', nl: 'Verhuizing' },
  { fr: 'Vente du fonds de commerce', nl: 'Verkoop van de handelszaak' },
  { fr: 'Manquement au contrat', nl: 'Tekortkoming aan het contract' },
]
const raisonDansLaLangue = (r: string, lang: 'fr' | 'nl') => {
  if (lang === 'fr') return r
  const k = r.trim().toLowerCase()
  return RAISONS_RESIL.find((x) => x.fr.toLowerCase() === k)?.nl ?? r
}

/** Ce que dit le modèle aujourd'hui (DIP v2.0) : le point de départ du tableau, à corriger. */
export const RESEAU_DIP_DEPART: ReseauDip = {
  filialesBe: '0', filialesAutres: '0', franchises: '',
  annees: [
    { an: '2025', membres: '2', conclus: '1', resilFr: '0', resilMb: '0', nonRenouv: '0' },
    { an: '2024', membres: '2', conclus: '0', resilFr: '0', resilMb: '0', nonRenouv: '0' },
    { an: '2023', membres: '2', conclus: '0', resilFr: '0', resilMb: '1', nonRenouv: '0', resilRaison: 'Familiale' },
  ],
}

const txt = (v: unknown) => (typeof v === 'string' ? v : typeof v === 'number' ? String(v) : '').trim().slice(0, 40)
/** Le réglage lu (null : rien de saisi — le texte du modèle reste). */
export function lireReseauDip(brut?: string | null): ReseauDip | null {
  if (!brut) return null
  try {
    const j = JSON.parse(brut) as Partial<ReseauDip>
    const annees = Array.isArray(j.annees) ? j.annees.slice(0, 10).map((a) => ({
      an: txt(a?.an), membres: txt(a?.membres), conclus: txt(a?.conclus), resilFr: txt(a?.resilFr), resilMb: txt(a?.resilMb), nonRenouv: txt(a?.nonRenouv),
      resilRaison: (typeof a?.resilRaison === 'string' ? a.resilRaison : '').trim().slice(0, 120),
    })).filter((a) => a.an) : []
    return { filialesBe: txt(j.filialesBe), filialesAutres: txt(j.filialesAutres), franchises: txt(j.franchises), annees }
  } catch { return null }
}
export const ecrireReseauDip = (r: ReseauDip): string => JSON.stringify({
  ...r, annees: [...r.annees].filter((a) => a.an.trim()).sort((a, b) => b.an.localeCompare(a.an)),
})

const esc = (s: string) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]!))
const nombre = (s: string): number | null => { const n = parseInt((s || '').replace(/\D/g, ''), 10); return Number.isFinite(n) ? n : null }

function phraseFiliales(n: number, ou: 'be' | 'autres', lang: 'fr' | 'nl'): string {
  if (lang === 'nl') {
    if (ou === 'be') return n === 0 ? 'Er bestaat op dit ogenblik geen enkele dochteronderneming of geen enkel bijkantoor dat onder het uithangbord in België wordt geëxploiteerd.'
      : n === 1 ? 'Er bestaat op heden 1 dochteronderneming of bijkantoor dat onder het Uithangbord in België wordt geëxploiteerd.'
        : `Er bestaan op heden ${n} dochterondernemingen of bijkantoren die onder het Uithangbord in België worden geëxploiteerd.`
    return n === 0 ? 'Er bestaat geen enkele dochteronderneming of geen enkel bijkantoor dat onder het Uithangbord wordt geëxploiteerd in andere landen dan de hierboven bedoelde.'
      : n === 1 ? 'Er bestaat 1 dochteronderneming of bijkantoor dat onder het Uithangbord wordt geëxploiteerd in andere landen dan de hierboven bedoelde.'
        : `Er bestaan ${n} dochterondernemingen of bijkantoren die onder het Uithangbord worden geëxploiteerd in andere landen dan de hierboven bedoelde.`
  }
  if (ou === 'be') return n === 0 ? 'Il n’existe pour l’instant aucune entreprise filiale ou succursale exploitée sous l’enseigne en Belgique.'
    : n === 1 ? 'Il existe à ce jour 1 entreprise filiale ou succursale exploitée sous l’Enseigne en Belgique.'
      : `Il existe à ce jour ${n} entreprises filiales ou succursales exploitées sous l’Enseigne en Belgique.`
  return n === 0 ? 'Il n’existe aucune entreprise filiale ou succursale exploitée sous l’Enseigne dans d’autres pays que ceux visés ci-dessus.'
    : n === 1 ? 'Il existe 1 entreprise filiale ou succursale exploitée sous l’Enseigne dans d’autres pays que ceux visés ci-dessus.'
      : `Il existe ${n} entreprises filiales ou succursales exploitées sous l’Enseigne dans d’autres pays que ceux visés ci-dessus.`
}

export const MARQUE_RESEAU_DIP = /<section data-reseau="(filiales-be|filiales-autres|evolution)">([\s\S]*?)<\/section>/g
/** Remplace les sections du DIP par le tableau saisi (rien de saisi : le texte du modèle, sans la section). */
export function appliquerReseauDip(html: string, r: ReseauDip | null, lang: 'fr' | 'nl' = 'fr'): string {
  return html.replace(MARQUE_RESEAU_DIP, (_m, k: string, defaut: string) => {
    if (!r) return defaut
    if (k === 'filiales-be' || k === 'filiales-autres') {
      const n = nombre(k === 'filiales-be' ? r.filialesBe : r.filialesAutres)
      return n == null ? defaut : `<p>${phraseFiliales(n, k === 'filiales-be' ? 'be' : 'autres', lang)}</p>`
    }
    if (!r.annees.length) return defaut
    const nl = lang === 'nl'
    const td = (s: string) => `<td>${s}</td>`
    const lignes = [...r.annees].sort((a, b) => b.an.localeCompare(a.an)).map((a) =>
      `<tr>${td(`<strong>${esc(a.an)}</strong>`)}${td('')}</tr>`
      + INDICATEURS.map((i) => `<tr>${td(nl ? i.nl : i.fr)}${td(esc(a[i.k] || '0'))}</tr>`
        // la raison des résiliations, juste après « Résiliés par membres », seulement quand elle est saisie
        + (i.k === 'resilMb' && a.resilRaison?.trim() ? `<tr>${td(nl ? 'Reden van de beëindigingen' : 'Raison des résiliations')}${td(esc(raisonDansLaLangue(a.resilRaison, lang)))}</tr>` : '')).join('')).join('')
    return `<table><thead><tr><td><strong>${nl ? 'JAAR' : 'ANNEE'}</strong></td><td><strong>${nl ? 'BELGIË' : 'BELGIQUE'}</strong></td></tr></thead>${lignes}</table>`
  })
}
