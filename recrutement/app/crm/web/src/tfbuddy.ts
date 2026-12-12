import { useEffect, useState } from 'react'
import { lireImplReseau, lireReferentielFormation, lireTfbuddy, type ImplPnl, type ImplReseau, type TfbReferentiel } from './api'
import { poserAmenagement, poserBudget, poserFormation, poserTfbuddy } from './docmerge'

/* Référentiel TF Buddy pour les documents (annexe 9 du DIP) : lu une fois par session
 * (le serveur le garde 6 h), posé dans docmerge — toute génération (fiche, Documents,
 * Générer le DIP, aperçu des Paramètres) remplace alors les blocs data-tfbuddy. */
let lecture: Promise<TfbReferentiel | null> | null = null
let lu = 0
let sansNl: string[] = []
/** Les textes du référentiel de formation restés en français dans le guide NL (dernière lecture). */
export const formationSansNl = () => sansNl

export function chargerTfbuddy(force = false): Promise<TfbReferentiel | null> {
  if (force || !lecture || Date.now() - lu > 15 * 60_000) {
    lu = Date.now()
    // Le référentiel de formation du CRM (phases, niveaux visés) part avec : le Guide des formations
    // porte à la fois TF Buddy et les sections data-formation.
    lecture = Promise.all([lireTfbuddy(force), lireReferentielFormation()]).then(([r, f]) => {
      poserTfbuddy(r && r.ok ? r : null); poserFormation(f.d?.guide ?? null); sansNl = f.d?.manquantsNl ?? []; return r
    })
  }
  return lecture
}

/** Le référentiel pour un écran qui génère : undefined pendant la lecture. `actif` = un
 *  document du lot a un bloc TF Buddy (sinon rien n'est lu). */
export function useTfbuddy(actif: boolean): TfbReferentiel | null | undefined {
  const [r, setR] = useState<TfbReferentiel | null | undefined>(undefined)
  useEffect(() => { if (actif) void chargerTfbuddy().then(setR) }, [actif])
  return r
}

/* Compte de résultat du référentiel pour l'annexe « Budget indicatif sur cinq ans » (bloc
 * data-budget) : lu une fois par session (15 min), posé dans docmerge, comme TF Buddy. */
let lectureBud: Promise<ImplPnl | null> | null = null
let lectureRef: Promise<ImplReseau | null> | null = null
let luBud = 0
/** Le référentiel réseau entier (postes du catalogue : annexe 8 ; compte de résultat : annexe 11). */
export function chargerReferentiel(force = false): Promise<ImplReseau | null> {
  if (force || !lectureRef || Date.now() - luBud > 15 * 60_000) {
    luBud = Date.now()
    lectureRef = lireImplReseau().then((r) => { poserAmenagement(r); return r })
    lectureBud = lectureRef.then((r) => { const p = r?.pnl ?? null; poserBudget(p); return p })
  }
  return lectureRef
}
export function chargerBudget(force = false): Promise<ImplPnl | null> {
  void chargerReferentiel(force)
  return lectureBud!
}
/** Le référentiel (annexe 8) pour un écran qui génère : undefined pendant la lecture. */
export function useReferentiel(actif: boolean): ImplReseau | null | undefined {
  const [r, setR] = useState<ImplReseau | null | undefined>(undefined)
  useEffect(() => { if (actif) void chargerReferentiel().then(setR) }, [actif])
  return r
}
/** Le référentiel pour un écran qui génère : undefined pendant la lecture, null s'il manque. */
export function useBudget(actif: boolean): ImplPnl | null | undefined {
  const [r, setR] = useState<ImplPnl | null | undefined>(undefined)
  useEffect(() => { if (actif) void chargerBudget().then(setR) }, [actif])
  return r
}
