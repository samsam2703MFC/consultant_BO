/**
 * Écran « Candidats » de la refonte « visuel 3 » (client, oct. 2026 : menu à
 * gauche, liste au milieu, détail à droite ; « le plus avancé = l'étape la
 * plus haute » ; à l'arrivée, les candidats ET les localisations).
 *
 * Liste du milieu : classée par étape (la plus haute en tête), puis par
 * mouvement le plus récent — sauf « À traiter », qui garde l'ordre de ses
 * motifs. Volet de droite : la fiche du candidat choisi (FicheCandidat, la
 * même, rendue dans le volet), sinon la vue d'ensemble — l'entonnoir des
 * étapes et les localisations classées par leur candidat le plus avancé.
 * La règle « une seule surface pour le parcours » tient : la fiche est la
 * même, elle change seulement de place.
 */
import { useState } from 'react'
import type { Candidate, MotifATraiter, Phase, Stage } from './data'
import { clamp, GROUPES_NOUVEAU, groupeNouveau, phaseInk } from './data'

const ACCENT = '#8D1D2C'
/** L'or de l'onglet « Nouveaux » (menu) — repris en tête de sa liste. */
export const OR = '#B8862B'
const MUT = '#8A847C'
const LIGNE = 'rgba(35,34,32,.1)'

export type LigneCand = { c: Candidate; idx: number; motif: MotifATraiter | null }
export type Portee = 'atraiter' | 'nouveaux' | 'vivants' | 'dormants' | 'tous' | 'arretes'
export type ResumeLieu = { k: string; label: string; n: number; meilleur: number | null; aFaire: number }
/** Ce qu'il faut faire avec ce dossier, en clair — la 2e ligne de chaque candidat. */
export type ProchainGeste = { texte: string; ton: 'urgent' | 'prevu' | 'attente' | 'calme' }
const TON: Record<ProchainGeste['ton'], string> = { urgent: '#9B2C2C', prevu: '#3A3833', attente: '#B4690E', calme: '#8A847C' }

const phaseDe = (i: number, phases: Phase[]): Phase | null => {
  let p: Phase | null = null
  for (const ph of phases) if (ph.start <= i) p = ph
  return p
}
export const initialesDe = (nom: string) => nom.split(/\s+/).filter(Boolean).slice(0, 2).map((m) => m[0]?.toUpperCase() ?? '').join('')

const champ: React.CSSProperties = { border: '1px solid rgba(35,34,32,.16)', borderRadius: 9, padding: '6px 9px', fontSize: '12.5px', fontFamily: 'inherit', background: '#fff', color: '#232220', minWidth: 0 }
const lien: React.CSSProperties = { border: 'none', background: 'none', padding: 0, color: ACCENT, fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }
const icone: React.CSSProperties = { flex: '0 0 auto', width: 32, height: 31, border: '1px solid rgba(35,34,32,.16)', borderRadius: 9, background: '#fff', color: '#5C5950', fontSize: 14, cursor: 'pointer', fontFamily: 'inherit', padding: 0 }

/** Pastille d'étape « 3/14 » à la couleur de la phase — largeur fixe (règle client). */
export function BadgeEtape({ i, N, phases, gris }: { i: number; N: number; phases: Phase[]; gris?: boolean }) {
  const col = gris ? '#B8B2A8' : phaseDe(i, phases)?.color ?? ACCENT
  return <span style={{ display: 'inline-block', width: 44, flex: '0 0 auto', textAlign: 'center', fontSize: '10.5px', fontWeight: 700, background: col, color: phaseInk(col), borderRadius: 5, padding: '2px 0' }}>{i + 1}/{N}</span>
}

export function VueCandidats(p: {
  lignes: LigneCand[]
  selection: number | null
  onOuvrir: (idx: number) => void
  stages: Stage[]; phases: Phase[]
  portee: Portee; onPortee: (p: Portee) => void; compteurs: Record<Portee, number>
  lieux: { k: string; label: string; n: number }[]; lieuFiltre: string; onLieu: (k: string) => void
  cherche: string; onCherche: (t: string) => void
  etapeFiltre: number | null; onEtape: (i: number | null) => void
  onNouveau: () => void
  onEcrire: (fiches: Candidate[]) => void
  onTableau: () => void
  /** Bandeau du 1er e-mail (dossiers de la 1re étape sans rien reçu, e-mails revenus). */
  bandeau: { rien: number; revenus: number; onVoir: () => void; onEnvoyer: () => void } | null
  /** Onglet « Nouveaux » : l'envoi groupé du 1er e-mail, en tête de la liste. */
  barreNouveaux: { envoyer: number; onEnvoyer: () => void } | null
  filtreMail: boolean; onFiltreMail: (v: boolean) => void
  /** Le prochain geste, en clair (« Appeler — nouveau lead », « Rappel jeu. 10:00 : … »). */
  geste: (l: LigneCand) => ProchainGeste
  /** Le lieu, court (« Tubize »). */
  lieuCourt: (c: Candidate) => string
  estNouveau: (c: Candidate) => boolean
  detail: React.ReactNode
  /** Le volet de droite porte la fiche (pas de marge, pas de défilement à lui). */
  detailFiche: boolean
}) {
  const [aide, setAide] = useState(false)
  const N = p.stages.length
  const nouveaux = p.portee === 'nouveaux'
  // Séparateurs : par étape (la liste est classée ainsi), sauf « À traiter »
  // (une file) et « Nouveaux » (tous à l'étape 1 : par geste à faire).
  const groupeDe = (c: Candidate): string => nouveaux ? (groupeNouveau(c) ?? '') : String(clamp(c.stageIdx, N))
  const titreGroupe = (g: string): string => nouveaux ? GROUPES_NOUVEAU[g as keyof typeof GROUPES_NOUVEAU]?.label ?? '' : `Étape ${+g + 1} · ${p.stages[+g]?.name ?? ''}`
  const groupes = p.portee !== 'atraiter'
  const parGroupe = new Map<string, number>()
  if (groupes) for (const l of p.lignes) { const g = groupeDe(l.c); parGroupe.set(g, (parGroupe.get(g) ?? 0) + 1) }
  let derniere = ''
  return (
    <div className="crm-volets">
      <section className="crm-vliste" aria-label="Liste des candidats">
        <div style={{ padding: '14px 14px 10px', borderBottom: `1px solid ${LIGNE}` }}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 10 }}>
            {nouveaux
              ? <h1 style={{ margin: 0, fontSize: 18, fontWeight: 700, color: OR }}>✦ Nouveaux</h1>
              : <h1 style={{ margin: 0, fontSize: 18, fontWeight: 700 }}>Candidats</h1>}
            <span style={{ fontSize: '12px', color: MUT }}>{p.lignes.length}</span>
            <button type="button" onClick={() => setAide((v) => !v)} aria-expanded={aide} title="Comment lire cette liste ?"
              style={{ width: 22, height: 22, borderRadius: '50%', border: '1px solid rgba(35,34,32,.2)', background: aide ? '#232220' : '#fff', color: aide ? '#fff' : MUT, fontSize: 12, fontWeight: 800, cursor: 'pointer', fontFamily: 'inherit', padding: 0 }}>?</button>
            <button type="button" onClick={p.onNouveau} style={{ marginLeft: 'auto', border: 'none', background: ACCENT, color: '#fff', borderRadius: 999, padding: '7px 13px', fontSize: '12px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit' }}>+ Candidat</button>
          </div>
          {aide && (
            <div style={{ background: '#FBF9F5', border: `1px solid ${LIGNE}`, borderRadius: 10, padding: '10px 12px', marginBottom: 10, fontSize: '12px', lineHeight: 1.55, color: '#3A3833' }}>
              <b>Chaque ligne</b> : le candidat, puis <b>ce qu'il faut faire</b> — <span style={{ color: TON.urgent, fontWeight: 700 }}>en rouge</span> s'il attend un geste de votre part, <span style={{ color: TON.attente, fontWeight: 700 }}>en orange</span> s'il n'a rien de prévu depuis longtemps — et son lieu.<br />
              <b>À droite</b> : son étape (« 3/14 »), à la couleur de la phase (Précontrat, Contrat, Formation). <span style={{ background: '#E38A3C', color: '#fff', borderRadius: 4, padding: '0 5px', fontWeight: 800, fontSize: '10.5px' }}>Nouveau</span> : arrivé il y a moins de 7 jours, aucun e-mail encore parti.<br />
              <b>À traiter</b> : ceux qui attendent un geste. <b>En cours</b> : tous les autres dossiers vivants, le plus avancé en haut.<br />
              <b style={{ color: OR }}>✦ Nouveaux</b> (menu) : les dossiers de la 1re étape que le premier e-mail n'a pas encore atteints — à envoyer, revenu, ou sans adresse.
            </div>
          )}
          <input value={p.cherche} onChange={(e) => p.onCherche(e.target.value)} placeholder="🔍 Nom, e-mail, téléphone, note…" aria-label="Chercher un candidat"
            style={{ ...champ, width: '100%', boxSizing: 'border-box', marginBottom: 8, background: '#FAF8F5' }} />
          {/* Les deux listes qu'on travaille, en puces ; les autres derrière « Plus ». */}
          <div style={{ display: 'flex', gap: 6, marginBottom: 8 }}>
            {(['atraiter', 'vivants'] as const).map((k) => {
              const on = p.portee === k
              const rouge = k === 'atraiter' && p.compteurs.atraiter > 0
              return (
                <button key={k} type="button" onClick={() => p.onPortee(k)} aria-pressed={on}
                  title={k === 'atraiter' ? 'Ceux qui attendent un geste de votre part, le plus urgent en haut' : 'Les dossiers vivants, le plus avancé en haut'}
                  style={{ flex: '1 1 0', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 6, border: '1px solid ' + (on ? ACCENT : 'rgba(35,34,32,.16)'), background: on ? ACCENT : '#fff', color: on ? '#fff' : '#3A3833', borderRadius: 9, padding: '6px 8px', fontSize: '12.5px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit' }}>
                  {k === 'atraiter' ? 'À traiter' : 'En cours'}
                  <span style={{ fontSize: '11px', fontWeight: 800, borderRadius: 6, padding: '0 6px', background: on ? 'rgba(255,255,255,.22)' : rouge ? '#9B2C2C' : '#F1ECE4', color: on || rouge ? '#fff' : MUT }}>{p.compteurs[k]}</span>
                </button>
              )
            })}
            <select value={p.portee === 'atraiter' || p.portee === 'vivants' || nouveaux ? '' : p.portee} onChange={(e) => { if (e.target.value) p.onPortee(e.target.value as Portee) }} aria-label="Autres listes"
              style={{ ...champ, flex: '1 1 0', fontWeight: 700, color: p.portee === 'atraiter' || p.portee === 'vivants' || nouveaux ? MUT : ACCENT, borderColor: p.portee === 'atraiter' || p.portee === 'vivants' || nouveaux ? 'rgba(35,34,32,.16)' : ACCENT }}>
              <option value="">Plus…</option>
              <option value="dormants">Dormants · sans nouvelles ({p.compteurs.dormants})</option>
              <option value="tous">Tous ({p.compteurs.tous})</option>
              <option value="arretes">Arrêtés ({p.compteurs.arretes})</option>
            </select>
          </div>
          <div style={{ display: 'flex', gap: 6, alignItems: 'center' }}>
            <select value={p.lieuFiltre} onChange={(e) => p.onLieu(e.target.value)} aria-label="Lieu" style={{ ...champ, flex: '1 1 auto' }}>
              <option value="">📍 Tous les lieux</option>
              {p.lieux.map((l) => <option key={l.k} value={l.k}>{l.label} ({l.n})</option>)}
            </select>
            {p.lignes.length > 0 && <button type="button" style={icone} onClick={() => p.onEcrire(p.lignes.map((l) => l.c))} title={`Écrire (e-mail ou SMS) aux ${p.lignes.length} de la liste affichée — les sans-adresse sont nommés avant l'envoi`} aria-label={`Écrire aux ${p.lignes.length}`}>✉</button>}
            <button type="button" style={icone} onClick={p.onTableau} title="Vue tableau : l'ancienne liste avec toutes ses colonnes" aria-label="Vue tableau">⊞</button>
          </div>
          {(p.etapeFiltre != null || p.filtreMail) && (
            <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginTop: 8, flexWrap: 'wrap' }}>
              {p.etapeFiltre != null && (
                <span style={{ display: 'inline-flex', alignItems: 'center', gap: 4, background: '#F6EEEE', color: ACCENT, borderRadius: 7, padding: '2px 4px 2px 8px', fontSize: '11.5px', fontWeight: 700 }}>
                  Étape {p.etapeFiltre + 1} · {p.stages[p.etapeFiltre]?.name}
                  <button type="button" onClick={() => p.onEtape(null)} aria-label="Toutes les étapes" style={{ border: 'none', background: 'none', color: ACCENT, cursor: 'pointer', fontSize: 14, lineHeight: 1, padding: '0 2px' }}>×</button>
                </span>
              )}
              {p.filtreMail && (
                <span style={{ display: 'inline-flex', alignItems: 'center', gap: 4, background: '#FBEEEF', color: '#9B2C2C', borderRadius: 7, padding: '2px 4px 2px 8px', fontSize: '11.5px', fontWeight: 700 }}>
                  1er e-mail jamais parti ou revenu
                  <button type="button" onClick={() => p.onFiltreMail(false)} aria-label="Retirer ce filtre" style={{ border: 'none', background: 'none', color: '#9B2C2C', cursor: 'pointer', fontSize: 14, lineHeight: 1, padding: '0 2px' }}>×</button>
                </span>
              )}
            </div>
          )}
        </div>
        {p.barreNouveaux && p.barreNouveaux.envoyer > 0 && (
          <div role="status" style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '8px 14px', background: '#FBF4E4', borderBottom: '1px solid rgba(184,134,43,.3)', fontSize: '12px', color: '#7A5A1C' }}>
            <span style={{ flex: 1, lineHeight: 1.4 }}>✉ <b>{p.barreNouveaux.envoyer} sans 1er e-mail</b></span>
            <button type="button" onClick={p.barreNouveaux.onEnvoyer} style={{ border: 'none', background: OR, color: '#fff', borderRadius: 999, padding: '4px 11px', fontSize: '11.5px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit' }}>Envoyer — aperçu d'abord</button>
          </div>
        )}
        {p.bandeau && (p.bandeau.rien > 0 || p.bandeau.revenus > 0) && (
          <div role="status" style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '8px 14px', background: '#FBEEEF', borderBottom: '1px solid rgba(155,44,44,.2)', fontSize: '12px', color: '#9B2C2C' }}>
            <span style={{ flex: 1, lineHeight: 1.4 }}>✉ {p.bandeau.rien > 0 && <b>{p.bandeau.rien} sans 1er e-mail</b>}{p.bandeau.rien > 0 && p.bandeau.revenus > 0 && ' · '}{p.bandeau.revenus > 0 && <b>{p.bandeau.revenus} revenu{p.bandeau.revenus > 1 ? 's' : ''}</b>}</span>
            <button type="button" onClick={p.bandeau.onVoir} style={{ ...lien, color: '#9B2C2C' }}>Voir</button>
            {p.bandeau.rien > 0 && <button type="button" onClick={p.bandeau.onEnvoyer} style={{ border: 'none', background: '#9B2C2C', color: '#fff', borderRadius: 999, padding: '4px 10px', fontSize: '11.5px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit' }}>Envoyer</button>}
          </div>
        )}
        <div className="crm-vliste-corps">
          {p.lignes.length === 0 && <div style={{ padding: 18, fontSize: '12.5px', color: MUT }}>{p.cherche.trim() ? `Personne ne correspond à « ${p.cherche.trim()} ».` : p.portee === 'atraiter' ? 'Rien à traiter — tout est à jour.' : nouveaux ? '✓ Le premier e-mail est parti à tous les nouveaux.' : 'Aucun dossier ici.'}</div>}
          {p.lignes.map((l) => {
            const { c } = l
            const i = clamp(c.stageIdx, N)
            const gr = groupeDe(c)
            const sep = groupes && gr !== derniere
            derniere = gr
            const g = p.geste(l)
            const lieu = p.lieuCourt(c)
            const on = p.selection === l.idx
            return (
              <div key={l.idx}>
                {sep && <div className="crm-vsep" style={nouveaux ? { color: '#7A5A1C', background: '#FBF4E4' } : undefined}><span>{titreGroupe(gr)}</span><span style={{ marginLeft: 'auto' }}>{parGroupe.get(gr)}</span></div>}
                <button type="button" onClick={() => p.onOuvrir(l.idx)} className={'crm-vit' + (on ? ' crm-vit-on' : '')} aria-current={on || undefined}>
                  {/* Une seule couleur porte un sens sur la ligne : celle de l'étape, à droite. */}
                  <span style={{ width: 32, height: 32, borderRadius: '50%', background: on ? '#8D1D2C' : '#EFEAE3', color: on ? '#fff' : '#5C5950', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '11px', fontWeight: 800, flex: '0 0 auto' }}>{initialesDe(c.name)}</span>
                  <span style={{ flex: '1 1 auto', minWidth: 0 }}>
                    <span style={{ display: 'block', fontSize: '13px', fontWeight: 700, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', color: c.closed ? MUT : '#232220' }}>{c.name}</span>
                    <span title={`${g.texte}${lieu ? ' · ' + lieu : ''}`} style={{ display: 'block', fontSize: '11.5px', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', color: MUT }}>
                      <span style={{ color: TON[g.ton], fontWeight: g.ton === 'calme' ? 500 : 700 }}>{g.ton === 'urgent' ? '→ ' : ''}{g.texte}</span>{lieu ? ` · ${lieu}` : ''}
                    </span>
                  </span>
                  {/* Colonne FIXE : l'étape, et « Nouveau » dessous (règle client : badges alignés). */}
                  <span style={{ flex: '0 0 auto', width: 50, display: 'flex', flexDirection: 'column', alignItems: 'center', gap: 3 }}>
                    <BadgeEtape i={i} N={N} phases={p.phases} gris={!!c.closed} />
                    {p.estNouveau(c) && <span style={{ width: 50, textAlign: 'center', fontSize: '9.5px', fontWeight: 800, background: '#E38A3C', color: '#fff', borderRadius: 4, padding: '1px 0' }}>Nouveau</span>}
                  </span>
                </button>
              </div>
            )
          })}
        </div>
      </section>
      <section className={'crm-vdetail crm-vdetail-large' + (p.detailFiche ? ' crm-vdetail-fiche' : '')}>{p.detail}</section>
    </div>
  )
}

/**
 * Le volet de droite quand aucun candidat n'est choisi : les DEUX entrées du
 * client — l'entonnoir des étapes (un clic filtre la liste) et les
 * localisations classées par leur candidat le plus avancé (un clic ouvre le
 * lieu).
 */
export function VueEnsemble({ stages, phases, parEtape, lieux, onEtape, onLieu, onTousLieux, urgents, totalUrgents, onOuvrir, onVoirUrgents }: {
  stages: Stage[]; phases: Phase[]
  /** « Commencer ici » : les premiers dossiers de « À traiter », dans son ordre. */
  urgents: { idx: number; nom: string; geste: ProchainGeste; lieu: string }[]
  totalUrgents: number
  onOuvrir: (idx: number) => void
  onVoirUrgents: () => void
  /** Dossiers OUVERTS par étape, et combien attendent un geste. */
  parEtape: { n: number; aFaire: number }[]
  lieux: ResumeLieu[]
  onEtape: (i: number) => void
  onLieu: (k: string) => void
  onTousLieux: () => void
}) {
  const N = stages.length
  const total = parEtape.reduce((a, b) => a + b.n, 0)
  const max = Math.max(1, ...parEtape.map((e) => e.n))
  const carte: React.CSSProperties = { background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 14, padding: '14px 16px' }
  const kick: React.CSSProperties = { fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: MUT, fontWeight: 700, margin: '0 0 10px' }
  return (
    <div className="crm-ens" style={{ padding: '22px 24px 40px' }}>
      <h2 style={{ margin: 0, fontSize: 20 }}>Vue d'ensemble</h2>
      <p style={{ margin: '4px 0 18px', fontSize: '12.5px', color: MUT }}>Commencez par ce qui attend un geste ; ou choisissez une étape, un lieu, un candidat.</p>
      {/* Commencer ici : le premier geste de la journée, sans chercher. */}
      <div className="crm-ens-grille">
      <div className="crm-ens-urg" style={{ ...carte, borderColor: totalUrgents ? 'rgba(155,44,44,.3)' : 'rgba(26,102,41,.3)' }}>
        <div style={{ display: 'flex', alignItems: 'baseline', gap: 10, marginBottom: totalUrgents ? 6 : 0 }}>
          <span style={{ fontSize: 15, fontWeight: 800, color: totalUrgents ? '#9B2C2C' : '#1A6629' }}>{totalUrgents ? `Commencer ici · ${totalUrgents} dossier${totalUrgents > 1 ? 's attendent' : ' attend'} un geste` : '✓ Rien en attente — tout est à jour'}</span>
          {totalUrgents > urgents.length && <button type="button" onClick={onVoirUrgents} style={{ ...lien, marginLeft: 'auto' }}>Voir les {totalUrgents} →</button>}
        </div>
        {urgents.map((u, k) => (
          <div key={u.idx} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '7px 0', borderTop: k ? `1px solid ${LIGNE}` : 'none' }}>
            <span style={{ width: 18, flex: '0 0 auto', fontSize: '12px', fontWeight: 800, color: '#9B2C2C' }}>{k + 1}</span>
            <span style={{ flex: 1, minWidth: 0 }}>
              <b style={{ fontSize: '13px' }}>{u.nom}</b>{u.lieu && <span style={{ fontSize: '11.5px', color: MUT }}> · {u.lieu}</span>}
              <span style={{ display: 'block', fontSize: '12px', color: TON[u.geste.ton], fontWeight: 600 }}>{u.geste.texte}</span>
            </span>
            <button type="button" onClick={() => onOuvrir(u.idx)} style={{ flex: '0 0 auto', border: 'none', background: ACCENT, color: '#fff', borderRadius: 999, padding: '5px 13px', fontSize: '12px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit' }}>Ouvrir</button>
          </div>
        ))}
      </div>
        <div style={carte}>
          <p style={kick}>Où en sont les {total} dossiers ouverts</p>
          {stages.map((st, i) => {
            const e = parEtape[i] ?? { n: 0, aFaire: 0 }
            const ph = phases.find((x) => x.start === i)
            const col = phaseDe(i, phases)?.color ?? ACCENT
            return (
              <div key={i}>
                {ph && <div style={{ fontSize: '9.5px', fontWeight: 800, letterSpacing: '.1em', textTransform: 'uppercase', color: ph.color, margin: i ? '8px 0 3px' : '0 0 3px' }}>{ph.name}</div>}
                <button type="button" disabled={!e.n} onClick={() => onEtape(i)} title={e.n ? `Afficher les ${e.n} dossiers de l'étape ${i + 1}` : undefined}
                  style={{ display: 'flex', alignItems: 'center', gap: 8, width: '100%', border: 'none', background: 'none', padding: '3px 2px', cursor: e.n ? 'pointer' : 'default', fontFamily: 'inherit', color: e.n ? '#232220' : '#B8B2A8', textAlign: 'left' }}>
                  <span style={{ width: 22, flex: '0 0 auto', fontSize: '11px', fontWeight: 800, color: MUT, textAlign: 'right' }}>{i + 1}</span>
                  <span style={{ width: 150, flex: '0 0 auto', fontSize: '12px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{st.name}</span>
                  <span style={{ flex: '1 1 auto', height: 14, display: 'flex', alignItems: 'center' }}>{e.n > 0 && <span style={{ display: 'block', height: 12, borderRadius: 3, background: col, width: `${Math.max(3, (e.n / max) * 100)}%` }} />}</span>
                  <span style={{ width: 28, flex: '0 0 auto', textAlign: 'right', fontSize: '12px', fontWeight: 800 }}>{e.n || ''}</span>
                  <span style={{ width: 30, flex: '0 0 auto', textAlign: 'center' }}>{e.aFaire > 0 && <span title={`${e.aFaire} attendent un geste`} style={{ display: 'inline-block', minWidth: 20, fontSize: '10px', fontWeight: 800, background: '#9B2C2C', color: '#fff', borderRadius: 999, padding: '1px 5px' }}>{e.aFaire}</span>}</span>
                </button>
              </div>
            )
          })}
        </div>
        <div style={carte}>
          <p style={kick}>Localisations · le plus avancé d'abord</p>
          {lieux.length === 0 && <div style={{ fontSize: '12.5px', color: MUT }}>Aucun lieu.</div>}
          {lieux.slice(0, 12).map((l) => (
            <button key={l.k} type="button" onClick={() => onLieu(l.k)}
              style={{ display: 'flex', alignItems: 'center', gap: 10, width: '100%', border: 'none', borderTop: `1px solid ${LIGNE}`, background: 'none', padding: '8px 2px', cursor: 'pointer', fontFamily: 'inherit', textAlign: 'left', color: '#232220' }}>
              <span style={{ flex: '1 1 auto', minWidth: 0 }}>
                <span style={{ display: 'block', fontSize: '13px', fontWeight: 700, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{l.label}</span>
                <span style={{ display: 'block', fontSize: '11px', color: MUT }}>{l.n ? `${l.n} candidat${l.n > 1 ? 's' : ''} en cours` : 'aucun candidat en cours'}</span>
              </span>
              {l.meilleur != null ? <BadgeEtape i={l.meilleur} N={N} phases={phases} /> : <span style={{ width: 44, flex: '0 0 auto' }} />}
              <span style={{ width: 30, flex: '0 0 auto', textAlign: 'center' }}>{l.aFaire > 0 && <span style={{ display: 'inline-block', minWidth: 20, fontSize: '10px', fontWeight: 800, background: '#9B2C2C', color: '#fff', borderRadius: 999, padding: '1px 5px' }}>{l.aFaire}</span>}</span>
            </button>
          ))}
          <button type="button" onClick={onTousLieux} style={{ ...lien, marginTop: 8 }}>Toutes les localisations →</button>
        </div>
      </div>
    </div>
  )
}
