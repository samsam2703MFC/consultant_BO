import { useEffect, useState } from 'react'
import { lireImplReseau, lireReferentielFormation, lireTfbuddy, type ImplPnl, type TfbReferentiel } from './api'
import { poserBudget, poserFormation, poserTfbuddy } from './docmerge'

/* Référentiel TF Buddy pour les documents (annexe 9 du DIP) : lu une fois par session
 * (le serveur le garde 6 h), posé dans docmerge — toute génération (fiche, Documents,
 * Générer le DIP, aperçu des Paramètres) remplace alors les blocs data-tfbuddy. */
let lecture: Promise<TfbReferentiel | null> | null = null
let lu = 0

export function chargerTfbuddy(force = false): Promise<TfbReferentiel | null> {
  if (force || !lecture || Date.now() - lu > 15 * 60_000) {
    lu = Date.now()
    // Le référentiel de formation du CRM (phases, niveaux visés) part avec : le Guide des formations
    // porte à la fois TF Buddy et les sections data-formation.
    lecture = Promise.all([lireTfbuddy(force), lireReferentielFormation()]).then(([r, f]) => {
      poserTfbuddy(r && r.ok ? r : null); poserFormation(f.d?.guide ?? null); return r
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
let luBud = 0
export function chargerBudget(force = false): Promise<ImplPnl | null> {
  if (force || !lectureBud || Date.now() - luBud > 15 * 60_000) {
    luBud = Date.now()
    lectureBud = lireImplReseau().then((r) => { const p = r?.pnl ?? null; poserBudget(p); return p })
  }
  return lectureBud
}
/** Le référentiel pour un écran qui génère : undefined pendant la lecture, null s'il manque. */
export function useBudget(actif: boolean): ImplPnl | null | undefined {
  const [r, setR] = useState<ImplPnl | null | undefined>(undefined)
  useEffect(() => { if (actif) void chargerBudget().then(setR) }, [actif])
  return r
}
