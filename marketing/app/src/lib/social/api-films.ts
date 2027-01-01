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

/* --- Déposer un film, le morceler, le taguer, l'envoyer (01/01/2027, §10) -------------------------
 *
 * Sam : « Rajoute la possibilité de uploader une vidéo, de la morceler, la taguer et l'envoyer
 * vers la médiathèque. » Le film arrive de l'ordinateur, et les quatre verbes se suivent.
 */

/** Ce qu'un film déposé devient : sa fiche dans la médiathèque, et sa source chez la régie. */
export interface FilmDepose {
  media: MediaAsset
  /** Le numéro de la source chez la régie ; vide si elle n'a pas pu la prendre. */
  source: string
  duplicate: boolean
  frisePas: number
  lotMax: number
  morceauMaxS: number
  /** Ce que la régie a répondu quand elle a refusé la source ; null si tout va bien. */
  regie: string | null
}

/** Un morceau qu'on veut tailler : ses bornes en secondes, son nom, et ses produits s'il en montre. */
export interface MorceauVoulu {
  de: number
  a: number
  nom: string
  produits?: string[]
}

/** Ce qu'un morceau est devenu : rangé ici, et envoyé (ou non) chez TF Buddy. */
export interface MorceauFait {
  rang: number
  ok: boolean
  nom: string
  media: MediaAsset | null
  erreur: string | null
  tfbuddy: { ok: boolean; tfbId: number | null; message: string } | null
}

/** Les étiquettes qui valent pour tout le lot. Le mouvement n'y est pas : c'est un morceau, point. */
export interface EtiquettesDuLot {
  usages?: string[]
  moments?: string[]
  seasons?: string[]
  freeTags?: string[]
  category?: string
  subcategory?: string
  shopId?: string
}

/**
 * Le film qui arrive de l'ordinateur. Il est rangé dans la médiathèque SANS mouvement (un film
 * entier n'est ni un mini-film, ni un morceau) et remis à la régie pour qu'elle puisse le couper.
 */
export const deposerUnFilm = (fichier: File, nom: string) =>
  socialApi<FilmDepose>(
    'POST',
    `/siege/films/depots?type=${encodeURIComponent(fichier.type || 'video/mp4')}&nom=${encodeURIComponent(nom)}`,
    fichier,
  )

/** La frise : une image par seconde, pour voir où l'on coupe. Rien n'est versé. */
export const friseDuFilm = (media: string) =>
  socialApi<{ film: FilmDeLaMediatheque; pas: number; duree: number; images: InstantDeFilm[] }>(
    'GET',
    `/siege/films/${media}/frise`,
  )

/**
 * Le lot : couper, taguer, ranger, et envoyer chez TF Buddy — en une fois.
 * Chaque morceau rend sa ligne : un refus n'arrête pas les autres.
 */
export const taillerLeLot = (media: string, morceaux: MorceauVoulu[], commun: EtiquettesDuLot, envoyer = true) =>
  socialApi<{ film: FilmDeLaMediatheque; morceaux: MorceauFait[]; faits: number; rates: number; envoye: boolean }>(
    'POST',
    '/siege/films/lots',
    { media, morceaux, commun, envoyer },
  )
