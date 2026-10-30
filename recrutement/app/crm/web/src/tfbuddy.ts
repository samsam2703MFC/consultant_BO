import { useEffect, useState } from 'react'
import { lireTfbuddy, type TfbReferentiel } from './api'
import { poserTfbuddy } from './docmerge'

/* Référentiel TF Buddy pour les documents (annexe 9 du DIP) : lu une fois par session
 * (le serveur le garde 6 h), posé dans docmerge — toute génération (fiche, Documents,
 * Générer le DIP, aperçu des Paramètres) remplace alors les blocs data-tfbuddy. */
let lecture: Promise<TfbReferentiel | null> | null = null
let lu = 0

export function chargerTfbuddy(force = false): Promise<TfbReferentiel | null> {
  if (force || !lecture || Date.now() - lu > 15 * 60_000) {
    lu = Date.now()
    lecture = lireTfbuddy(force).then((r) => { poserTfbuddy(r && r.ok ? r : null); return r })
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
