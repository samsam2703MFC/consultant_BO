import type { MediaAsset } from '../api/module'
import { socialApi } from './store'

/**
 * Ce qu'on fait d'un film de la médiathèque (01/01/2027, demandes de Sam : « récupérer des morceaux
 * de film dans la médiathèque et des illustrations dynamiques dans la médiathèque » et « générer
 * dans le social des posts et des animations et des mini-films en fonction des films de la
 * médiathèque ») — spec `docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md` §9.
 *
 * Trois sorties, et pas une de plus :
 *   un POST       l'image d'un instant devient le fond du visuel (la vraie photo du produit par-dessus) ;
 *   une ANIMATION le film glisse sous le SVG animé, à la régie ;
 *   un MINI-FILM  deux à quatre morceaux bout à bout, reversés dans la médiathèque.
 *
 * Ces routes FABRIQUENT et RANGENT. Elles ne publient rien : « rien ne part sans le clic » (§9.4).
 * Tous les appels sont ici, et nulle part ailleurs.
 */

export interface FilmDeLaMediatheque {
  id: string
  nom: string
  /** En secondes, arrondie au dixième ; nulle quand le serveur n'a pas su la lire. */
  duree: number | null
  largeur: number | null
  hauteur: number | null
  format: 'carre' | 'portrait' | 'paysage' | null
  mouvement: string | null
  apercu: string | null
}

export interface InstantDeFilm {
  /** La seconde où l'image est prise. */
  t: number
  /** L'image elle-même, en data URI : elle n'est versée que si on la choisit. */
  image: string
}

/** Les films de la médiathèque, du plus récent au plus ancien ; `mouvement` les restreint. */
export const filmsDeLaMediatheque = (mouvement?: string) =>
  socialApi<{ films: FilmDeLaMediatheque[]; mouvements: string[]; montage: { min: number; max: number; dureeMax: number } }>(
    'GET',
    `/siege/films${mouvement ? `?mouvement=${encodeURIComponent(mouvement)}` : ''}`,
  )

/** Une frise d'instants d'un film, pour en choisir un. Rien n'est versé : ce sont des images du moment. */
export const instantsDuFilm = (media: string, n = 6) =>
  socialApi<{ film: FilmDeLaMediatheque; instants: InstantDeFilm[] }>('GET', `/siege/films/${media}/instants?n=${n}`)

/** L'instant choisi, versé dans la médiathèque en photo (`image-de-film`) avec son origine. */
export const verserInstant = (media: string, t: number, nom?: string) =>
  socialApi<{ media: MediaAsset }>('POST', `/siege/films/${media}/instants`, { media, t, nom })

/** Un morceau du film, coupé par la régie et versé dans la médiathèque (`morceau`), avec ses bornes. */
export const couperMorceau = (media: string, de: number, a: number, nom?: string) =>
  socialApi<{ media: MediaAsset }>('POST', '/siege/films/morceaux', { media, de, a, nom })

/** Deux à quatre morceaux bout à bout : un mini-film neuf, versé dans la médiathèque. */
export const monterMiniFilm = (morceaux: Array<{ media: string; de: number; a: number }>, nom?: string) =>
  socialApi<{ media: MediaAsset }>('POST', '/siege/films/montages', { morceaux, nom })
