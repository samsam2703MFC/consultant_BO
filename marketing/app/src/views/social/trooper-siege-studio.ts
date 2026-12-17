import { photoDetoureeSiege, photoLocale } from '../../lib/social/api-post'
import type { ControleStudio } from './StudioVisuel'
import type { PhotoVisuel } from './studio-ds'

/**
 * Le visuel de Trooper du siège passe par le studio (17/12/2026, maquette docs/maquettes/trooper-siege-studio ; Sam : « le
 * niveau visuel est 10 fois plus bas que celui du community manager du shop », « fais le passer par le studio », « pour
 * avoir une voie unique à développer ») : le serveur rend les réglages de chaque magasin (socVisReglages), dans la langue
 * de sa Page et à son prix ; ce module en fait le contrôle de `StudioVisuel`, celui de « Créer un post » › Moi-même.
 */

/** Ce que les réglages du serveur ne disent pas : les valeurs du studio, sans texte d'exemple. */
const BASE: ControleStudio = {
  style: 'epure',
  format: 'carre',
  textes: [],
  fondu: 60,
  logo: 'auto',
  cutMode: 'auto',
  showLogo: true,
  showEyebrow: false,
  showTitle: false,
  showPhrase: false,
  showPrice: false,
  showPromo: false,
  showSite: true,
  nl: { eyebrow: '', title: '', phrase: '', unit: 'Per stuk', promoSub: '' },
  eyebrow: '',
  title: '',
  phrase: '',
  price: '',
  unit: 'La pièce',
  promo: '',
  promoSub: '',
  site: 'www.latelierby.be',
  phraseFont: 'script',
  phraseColor: 'auto',
  photos: [],
  noEdit: [],
  txtSel: null,
  texteSel: null,
}

/** Le contrôle du studio pour un magasin : ses réglages, la photo préparée (détourée ou rapatriée). */
export function controleSiege(reglages: Record<string, unknown>, photos: PhotoVisuel[]): ControleStudio {
  return { ...BASE, ...(reglages as Partial<ControleStudio>), photos }
}

/** La clé d'un visuel : deux magasins aux mêmes réglages (même langue, même prix) partagent la même image. */
export const cleVisuel = (reglages: Record<string, unknown>) => JSON.stringify(reglages)

/**
 * La photo des réglages, prête pour le studio : la photo du webshop détourée et rognée (remove.bg, la même que celle des
 * boutiques) ; sans détourage possible, la photo avec son fond, rapatriée par le module (R2 n'a pas d'en-tête CORS : sans
 * elle, le visuel ne s'exporterait pas). Une illustration du catalogue (déjà détourée) est seulement rapatriée.
 */
export async function photosSiege(reglages: Record<string, unknown> | null): Promise<PhotoVisuel[]> {
  const ph = ((reglages?.photos as PhotoVisuel[] | undefined) ?? [])[0]
  const src = String(ph?.src ?? '')
  if (!src) return []
  const nom = String(reglages?.title ?? '')
  if (!ph?.cut && /^https:\/\//i.test(src)) {
    const d = await photoDetoureeSiege(src)
    if (d) return [{ src: d, cut: true, name: nom }]
  }
  let local = src
  try {
    local = await photoLocale(src)
  } catch {
    /* l'export dira que la photo n'a pas pu être lue */
  }
  return [{ src: local, cut: !!ph?.cut, name: nom }]
}
