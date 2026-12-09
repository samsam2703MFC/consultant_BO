import type { Catalogue } from '../../lib/api/module'
import { SUPPORT_NOUNS, supportOf } from './leaflet'

/**
 * Où arrive un imprimé de la marque côté franchisé (28/11/2026, Sam, devant « Mon catalogue » vide au dashboard de
 * Corbais : « ici doivent être les catalogues décidés par la marque » ; rien ne disait pourquoi la liste était vide).
 * La règle reste celle de l'API (`CatalogueShopRepository::received`) : un CATALOGUE de la marque, en « PDF prêt » ou
 * « imprimé », arrive dans « Mon catalogue » du dashboard de chaque boutique cochée. Un brouillon, un catalogue sans
 * boutique cochée, un leaflet ou un dépliant n'y arrive pas. On le dit à la marque là où elle règle l'état et les
 * boutiques : la liste des imprimés, l'éditeur, l'assistant.
 */
export interface DashboardReach {
  /** Les boutiques cochées le voient dans leur dashboard. */
  sent: boolean
  /** Quelques mots, pour la liste. */
  short: string
  /** La phrase entière, pour l'éditeur et l'assistant. */
  text: string
}

export function dashboardReach(
  cat: Pick<Catalogue, 'owner' | 'status' | 'shopIds' | 'support'>,
  shopName: (id: number) => string,
): DashboardReach | null {
  if (cat.owner !== 'marque') return null
  const support = supportOf(cat)
  if (support !== 'catalogue') {
    return { sent: false, short: 'pas au dashboard', text: `Un ${SUPPORT_NOUNS[support]} ne va pas au dashboard des franchisés : seul un catalogue y arrive.` }
  }
  const n = cat.shopIds.length
  if (n === 0) {
    return {
      sent: false,
      short: 'aucune boutique cochée',
      text: 'Aucune boutique cochée : ce catalogue n’arrive au dashboard d’aucune boutique. Cochez celles qui doivent le recevoir.',
    }
  }
  const names = cat.shopIds.map((id) => shopName(id)).join(', ')
  if (cat.status === 'brouillon') {
    return {
      sent: false,
      short: 'pas encore chez les boutiques',
      text: `En brouillon : ${names} ne le ${n > 1 ? 'voient' : 'voit'} pas encore. Il arrive dans « Mon catalogue » de leur dashboard dès qu’il passe en « PDF prêt ».`,
    }
  }
  return {
    sent: true,
    short: `chez ${n} boutique${n > 1 ? 's' : ''}`,
    text: `Dans « Mon catalogue » du dashboard de ${names} : chaque boutique le prend tel quel ou l’adapte.`,
  }
}
