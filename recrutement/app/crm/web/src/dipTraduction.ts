/* Le DIP français est TOUJOURS l'officiel ; le DIP néerlandais généré à côté est une traduction
 * (marque `traduction` sur le document). Logique pure — aucun import hors `import type`, pour que
 * les tests (`node --test --experimental-strip-types`) la chargent telle quelle. */

/** Ce document est-il la traduction du DIP officiel (et non un document NL d'avant) ? */
export const estTraduction = (d: { traduction?: boolean }): boolean => d.traduction === true

type Version = { lang?: string; traduction?: boolean }

/** Même version du DIP : même marque traduction. La langue ne compte pas : les annexes d'un DIP NL d'avant le 12/12/2026
 *  sont enregistrées en `fr` (pas de corps NL) mais restent avec leur principal NL. */
export const memeVersion = (a: Version, b: Version): boolean => estTraduction(a) === estTraduction(b)

type Dossier = { principal: { traduction?: boolean; createdAt?: string }; tpl?: { code?: string } | null }

/** Le DIP officiel : le premier dossier `dip` non traduit (la liste va du plus récent au plus ancien). */
export function dipOfficiel<T extends Dossier>(l: T[]): T | null {
  return l.find((d) => d.tpl?.code === 'dip' && !estTraduction(d.principal)) ?? null
}

const temps = (s?: string) => new Date((s ?? '').replace(' ', 'T')).getTime()

/** La traduction du DIP `fr` : le dossier `dip` traduit le plus récent, créé APRÈS lui. */
export function traductionDe<T extends Dossier>(l: T[], fr: T): T | null {
  const t0 = temps(fr.principal.createdAt)
  return l
    .filter((d) => d !== fr && d.tpl?.code === 'dip' && estTraduction(d.principal) && temps(d.principal.createdAt) > t0)
    .sort((a, b) => temps(b.principal.createdAt) - temps(a.principal.createdAt))[0] ?? null
}

/** Encadré de la traduction (texte fixe, jamais d'IA) : en tête du DIP et sur la page de garde. */
export const MENTION_TRADUCTION_NL =
  'Dit document is een vertaling van ons oorspronkelijk en officieel precontractueel informatiedocument (PID), opgesteld in het Frans. Alleen de Franse versie is rechtsgeldig; bij verschil tussen beide versies primeert de Franse tekst.'
/** Pied de chaque page : le moteur PDF extrait ce paragraphe (classe `doc-traduction-pied`) et l'imprime en bas de chaque page. */
export const PIED_TRADUCTION_NL = 'Vertaling — alleen de Franse versie van het PID is officieel.'

/** Nom d'un document traduit : son nom NL habituel + « (vertaling) » (sans doublon). */
export const nomTraduit = (nom: string): string => (/\(vertaling\)\s*$/.test(nom) ? nom : `${nom} (vertaling)`)

/** La mention de traduction dans le HTML du document (même style que la version adaptée) : page de garde → avant la
 *  mention confidentielle (sinon en tête) ; DIP → après le premier titre (sinon en tête) ; autre document → rien en tête.
 *  Dans tous les cas, le paragraphe-marqueur du pied de page est ajouté à la fin. */
export function avecMentionTraduction(code: string, h: string): string {
  const garde = `<p class="dip-couv-conf" style="color:#8D1D2C;">${MENTION_TRADUCTION_NL}</p>\n`
  const cadre = `<p style="border-left:2.5pt solid #8D1D2C;padding:2mm 0 2mm 4mm;margin:0 0 5mm;font-size:10pt;">${MENTION_TRADUCTION_NL}</p>\n`
  let r = h
  if (code === 'dip-page-garde') r = h.includes('<p class="dip-couv-conf">') ? h.replace('<p class="dip-couv-conf">', () => garde + '<p class="dip-couv-conf">') : garde + h
  else if (code === 'dip') r = /<h1[^>]*>[\s\S]*?<\/h1>/.test(h) ? h.replace(/(<h1[^>]*>[\s\S]*?<\/h1>)/, (m) => m + '\n' + cadre) : cadre + h
  return r + `<p class="doc-traduction-pied">${PIED_TRADUCTION_NL}</p>`
}
