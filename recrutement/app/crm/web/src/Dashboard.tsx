import { useMemo, useState } from 'react'
import type { Campaign } from './api'
import type { Candidate, Stage } from './data'
import { HomeTileGrid, TileDetail, useTileRoute, useHomeStats } from './HomeTiles'
import { LeadsParJour } from './LeadsParJour'

/*
 * L'ancien Accueil (salutation, quatre compteurs, « Actions requises »,
 * panneau Rendez-vous) a été retiré à la demande du client : « elle ne sert à
 * rien ». Ce qui servait vit ailleurs — la file « Nouveau lead / rappel échu /
 * bloqué / sans e-mail » est le filtre « À traiter » du Parcours (règles dans
 * `data.ts`), les e-mails non lus sont la pastille de l'onglet Messagerie, les
 * rendez-vous ont leur écran. Ne restent ici que les six indicateurs qui
 * ouvrent l'écran Analyse.
 */

const PERIODS: { key: string; label: string; days: number | null }[] = [
  { key: 'all', label: 'Toute la période', days: null },
  { key: '30', label: '30 derniers jours', days: 30 },
  { key: '90', label: '90 derniers jours', days: 90 },
  { key: '365', label: '12 derniers mois', days: 365 },
]
const fsel: React.CSSProperties = { fontFamily: "'Gotham UI',-apple-system,system-ui,sans-serif", fontSize: '12.5px', color: '#5C5852', background: '#fff', border: '1px solid rgba(34,34,34,.14)', borderRadius: 8, padding: '7px 10px', cursor: 'pointer', maxWidth: 200 }

/**
 * Les six indicateurs du recrutement (tuiles cliquables + vue détaillée), en
 * tête de l'écran Analyse, où l'on vient justement pour les chiffres. La vue
 * détaillée remplace l'écran (enfants compris) et se referme avec le retour
 * navigateur.
 */
export function Indicateurs({ candidates, stages, campaigns = [], ready = true, onOpenCandidate, children }: {
  candidates: Candidate[]; stages: Stage[]; campaigns?: Campaign[]; ready?: boolean
  onOpenCandidate: (idx: number) => void
  children?: React.ReactNode
}) {
  // --- Résumé du parcours candidat (filtrable : période / localisation / campagne) ---
  const [period, setPeriod] = useState('all')
  const [loc, setLoc] = useState('all')
  const [camp, setCamp] = useState('all')
  const locations = useMemo(() => [...new Set(candidates.map((c) => c.zone).filter(Boolean))].sort(), [candidates])

  const pDays = PERIODS.find((p) => p.key === period)?.days ?? null
  const stats = useHomeStats(candidates, stages, campaigns, pDays, loc, camp)
  // Tuile ouverte : routée par hash (#analyse/<tuile>) — le retour navigateur
  // referme la vue détaillée, les filtres restent en mémoire ici.
  const [tile, navTile] = useTileRoute()

  if (tile) {
    return <TileDetail tile={tile} stats={stats} periodDays={pDays} candidates={candidates} campaigns={campaigns}
      onBack={() => navTile(null)} onOpenCandidate={onOpenCandidate} />
  }
  return (
    <>
      <section style={{ marginBottom: 24 }}>
        <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap', marginBottom: 14 }}>
          <div>
            <p style={{ fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 600, margin: '0 0 10px' }}>Pilotage</p>
            <h1 style={{ fontWeight: 400, fontSize: '32px', lineHeight: 1.1, letterSpacing: '-.02em', margin: 0 }}>Analyse</h1>
          </div>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            <select value={period} onChange={(e) => setPeriod(e.target.value)} style={fsel} title="Période">{PERIODS.map((p) => <option key={p.key} value={p.key}>{p.label}</option>)}</select>
            <select value={loc} onChange={(e) => setLoc(e.target.value)} style={fsel} title="Localisation souhaitée"><option value="all">Toutes localisations</option>{locations.map((l) => <option key={l} value={l}>{l}</option>)}</select>
            <select value={camp} onChange={(e) => setCamp(e.target.value)} style={fsel} title="Campagne d'origine"><option value="all">Toutes campagnes</option>{campaigns.map((c) => <option key={c.id} value={String(c.id)}>{c.name}</option>)}</select>
          </div>
        </div>
        <HomeTileGrid stats={stats} ready={ready} periodDays={pDays} onOpen={(k) => navTile(k)} />
      </section>
      <LeadsParJour jours={Math.min(pDays ?? 90, 365)} candidates={candidates.filter((c) => (loc === 'all' || c.zone === loc) && (camp === 'all' || String(c.campaignId ?? '') === camp))} />

      {children}
    </>
  )
}
