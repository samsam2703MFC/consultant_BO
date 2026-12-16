/* Le DIP français est TOUJOURS l'officiel ; le DIP néerlandais généré à côté est une traduction
 * (marque `traduction` sur le document). Logique pure — aucun import hors `import type`, pour que
 * les tests (`node --test --experimental-strip-types`) la chargent telle quelle. */

/** Ce document est-il la traduction du DIP officiel (et non un document NL d'avant) ? */
export const estTraduction = (d: { traduction?: boolean }): boolean => d.traduction === true

type Version = { lang?: string; traduction?: boolean }

/** Même version du DIP : même marque traduction ET même langue (« » vaut français). */
export const memeVersion = (a: Version, b: Version): boolean =>
  estTraduction(a) === estTraduction(b) && (a.lang || 'fr') === (b.lang || 'fr')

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
