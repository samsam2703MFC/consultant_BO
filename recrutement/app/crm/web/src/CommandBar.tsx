/**
 * Barre de commande — Ctrl/⌘ + K partout dans le CRM.
 *
 * Le CRM compte neuf écrans. Quelqu'un qui connaît un NOM ne devrait pas avoir
 * à savoir dans lequel le chercher, ni régler des filtres pour l'atteindre. On
 * tape trois lettres : on obtient la personne, puis les actions qu'on peut
 * faire sur elle — sans quitter l'écran où l'on se trouve.
 *
 * La liste d'actions est aussi le meilleur mode d'emploi : elle montre à un
 * nouvel utilisateur tout ce que le CRM sait faire d'un candidat.
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import { clamp, estFerme, isAbandoned, type Candidate, type Stage } from './data'
import type { Reminder } from './api'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"
const norm = (s: string) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')

export type CommandKind =
  | 'fiche' | 'etape' | 'mail' | 'compose' | 'rendezvous' | 'reminderDone' | 'stop'
  | 'goto-atraiter' | 'goto-nouveaux' | 'goto-questionnaires' | 'renvoi-etape1' | 'goto-parcours' | 'goto-fichiers' | 'goto-newsletters' | 'goto-leads' | 'goto-rendezvous' | 'goto-messagerie' | 'goto-locations' | 'goto-analyse' | 'goto-scouting' | 'goto-expansion' | 'goto-retours' | 'goto-commerciaux' | 'goto-agences' | 'goto-biens' | 'goto-reseau' | 'goto-countdown' | 'goto-appmobile' | 'goto-guides' | 'goto-suivi' | 'goto-portail' | 'goto-franchises' | 'goto-contrats' | 'goto-marque' | 'copier-lien' | 'rafraichir'

export type Command = { kind: CommandKind; candidate?: string; label: string; icon: string; hint?: string }

export default function CommandBar({ open, onClose, candidates, stages, reminders, onRun, suiviFranchise = false }: {
  /** Suivi franchisé basculé : Countdown, Application mobile et Pack et examen cèdent la place à « Suivi franchisé ↗ ». */
  suiviFranchise?: boolean
  open: boolean
  onClose: () => void
  candidates: Candidate[]
  stages: Stage[]
  reminders: Reminder[]
  onRun: (c: Command) => void
}) {
  const [q, setQ] = useState('')
  const [sel, setSel] = useState(0)
  const [picked, setPicked] = useState<string | null>(null)   // candidat retenu
  const inRef = useRef<HTMLInputElement>(null)
  const listRef = useRef<HTMLDivElement>(null)

  useEffect(() => {
    if (!open) return
    setQ(''); setSel(0); setPicked(null)
    const t = setTimeout(() => inRef.current?.focus(), 30)
    return () => clearTimeout(t)
  }, [open])

  const dueFor = (name: string) => {
    const end = new Date(); end.setHours(23, 59, 59, 999)
    return reminders.find((r) => r.candidate === name && new Date(r.dueAt.replace(' ', 'T')).getTime() <= end.getTime())
  }

  // Les candidats d'abord : c'est ce qu'on cherche neuf fois sur dix. Un nom
  // vide de résultat ne doit pas masquer les destinations, gardées en dessous.
  const hits = useMemo(() => {
    const n = norm(q.trim())
    if (!n) return []
    return candidates
      .map((c, i) => ({ c, i }))
      .filter(({ c }) => norm(c.name).includes(n) || norm(c.email ?? '').includes(n) || norm(c.zone ?? '').includes(n))
      .sort((a, b) => Number(isAbandoned(a.c)) - Number(isAbandoned(b.c)))
      .slice(0, 6)
  }, [q, candidates])

  const cand = picked ? candidates.find((c) => c.name === picked) : undefined
  const due = cand ? dueFor(cand.name) : undefined

  const GOTO: Command[] = useMemo(() => [
    // L'Accueil a été retiré : sa file vit dans le Parcours, filtre
    // « À traiter ». L'entrée y mène directement, filtre posé.
    { kind: 'goto-atraiter', label: 'À traiter', icon: '🚨', hint: 'Nouveaux leads, rappels échus, blocages, e-mails manquants' },
    // « Rafraîchir » a quitté le rail (17/12/2026, rail commun) : il reste ici, au clavier.
    { kind: 'rafraichir', label: 'Rafraîchir', icon: '↻', hint: 'Relève la boîte e-mail (candidats et agences), relit les leads Facebook / Instagram des 3 derniers jours, les candidats, les rappels et l’écran affiché' },
    { kind: 'goto-nouveaux', label: 'Nouveaux', icon: '✦', hint: 'Les nouveaux dossiers à qui envoyer le premier e-mail' },
    { kind: 'goto-questionnaires', label: 'Questionnaires', icon: '📝', hint: 'Les questionnaires que les candidats viennent de remplir' },
    { kind: 'renvoi-etape1', label: "Renvoyer l'étape 1", icon: '↻', hint: 'E-mail + SMS aux dossiers ouverts d’un lieu, aperçu d’abord' },
    { kind: 'goto-parcours', label: 'Parcours des candidats', icon: '👥' },
    { kind: 'goto-fichiers', label: 'Fichiers', icon: '📁', hint: 'Business plans, plans d’implantation, études, devis, photos — par lieu' },
    { kind: 'goto-newsletters', label: 'Newsletters', icon: '📰', hint: 'Types, calendrier de l’année, éditions à préparer' },
    { kind: 'goto-scouting', label: 'Étude de faisabilité', icon: '🔎', hint: 'Scouting : où ouvrir, ménages, concurrence, CA estimé, dossier PDF' },
    { kind: 'goto-expansion', label: 'Assistant expansion', icon: '✦', hint: 'Un point du plan d’expansion : agences du rayon, e-mail + brochure, publicité Meta, suivi' },
    { kind: 'goto-retours', label: 'Retours agences', icon: '↩', hint: 'Les réponses des agences par lieu : biens à valider, refus, relance' },
    { kind: 'goto-commerciaux', label: 'Commerciaux', icon: '💼', hint: 'Recrutement des commerciaux : postes, candidatures, entrevues, feuille de mission' },
    { kind: 'goto-agences', label: 'Agences', icon: '🏢', hint: 'Agences immobilières et promoteurs : contacts, biens proposés, e-mails' },
    { kind: 'goto-biens', label: 'Biens proposés', icon: '🏬', hint: 'Tous les locaux des agences : proposé, à étudier, visité, retenu' },
    { kind: 'goto-reseau', label: 'Réseau', icon: '🗺', hint: 'Magasins ouverts, en ouverture, en recherche : carte, CA par année — annexe 6 du DIP' },
    { kind: 'goto-franchises', label: 'Candidats franchisés', icon: '👥', hint: 'Où en est chaque candidat franchisé : DIP, remise, 31 jours, contrat, signé, countdown, ouverture — et l’assistant' },
    ...(suiviFranchise
      ? [{ kind: 'goto-suivi', label: 'Suivi franchisé ↗', icon: '🏁', hint: 'Les dossiers signés jusqu’à l’ouverture : countdown, application, formation, examen (nouvel onglet)' } as Command]
      : [{ kind: 'goto-countdown', label: 'Countdown', icon: '⏳', hint: 'Le compte à rebours de chaque ouverture : points, dates, app du franchisé' } as Command]),
    { kind: 'goto-portail', label: 'Portail de formation ↗', icon: '📘', hint: 'Manuel du réseau, tablettes des magasins, Guide pré-ouverture, Formations et compétences (nouvel onglet)' },
    ...(suiviFranchise ? [] : [
      { kind: 'goto-appmobile', label: 'Application mobile', icon: '📱', hint: 'Formation des candidats : liens et QR codes des formateurs, avancement, rapport PDF' } as Command,
      { kind: 'goto-guides', label: 'Pack et examen', icon: '📘', hint: 'Candidats franchisés : qui fait quoi par dossier, pack de signature, formateurs, équipe, examen et renouvellements' } as Command]),
    { kind: 'goto-contrats', label: 'Contrats', icon: '✍', hint: 'DIP remis, délai légal, contrat généré, envoyé, signé — conditions du contrat' },
    { kind: 'goto-marque', label: 'Registre légal', icon: '🛡', hint: 'Documents de la marque : certificats, société, bilans, assurances, RGPD — expirations' },
    { kind: 'copier-lien', label: 'Copier le lien de cet écran', icon: '🔗', hint: 'L’adresse de l’écran, de l’onglet et de la fiche ouverte (#/…)' },
    { kind: 'goto-leads', label: 'Leads', icon: '📣', hint: 'Facebook / Instagram : rafraîchir, formulaires à valider, derniers leads' },
    { kind: 'goto-rendezvous', label: 'Rendez-vous', icon: '📅' },
    { kind: 'goto-messagerie', label: 'Messagerie', icon: '✉' },
    { kind: 'goto-locations', label: 'Carte des emplacements', icon: '📍' },
    { kind: 'goto-analyse', label: 'Analyse', icon: '📊' },
  ], [reminders, suiviFranchise])

  // Deux modes : recherche (candidats + destinations), ou actions sur le
  // candidat retenu. Le second n'existe qu'une fois quelqu'un choisi.
  const rows: { group: string; cmd: Command; badge?: React.ReactNode; sub?: string }[] = useMemo(() => {
    if (cand) {
      const out: { group: string; cmd: Command; sub?: string }[] = []
      const g = `Actions sur ${cand.name}`
      if (due) out.push({ group: g, cmd: { kind: 'reminderDone', candidate: cand.name, label: 'Marquer le rappel comme traité', icon: '📞', hint: due.reason }, sub: due.reason })
      out.push({ group: g, cmd: { kind: 'fiche', candidate: cand.name, label: 'Ouvrir le dossier', icon: '📂' } })
      out.push({ group: g, cmd: { kind: 'compose', candidate: cand.name, label: 'Écrire…', icon: '✉' } })
      out.push({ group: g, cmd: { kind: 'rendezvous', candidate: cand.name, label: 'Planifier un rendez-vous', icon: '📅' } })
      // Pas d'« Arrêter » sur un dossier déjà clos — y compris un parcours abouti.
      if (!isAbandoned(cand) && !estFerme(cand)) out.push({ group: g, cmd: { kind: 'stop', candidate: cand.name, label: 'Arrêter le parcours…', icon: '⛔' } })
      return out
    }
    const n = norm(q.trim())
    const out: { group: string; cmd: Command; badge?: React.ReactNode; sub?: string }[] = []
    hits.forEach(({ c }) => {
      const d = dueFor(c.name)
      out.push({
        group: 'Candidats',
        cmd: { kind: 'fiche', candidate: c.name, label: c.name, icon: '' },
        sub: [c.zone, `étape ${clamp(c.stageIdx, stages.length) + 1}/${stages.length}`, isAbandoned(c) ? 'hors course' : d ? 'rappel échu' : ''].filter(Boolean).join(' · '),
      })
    })
    // La description d'une destination (hint) n'est plus écrite sous le
    // libellé, qui se suffit : elle reste en info-bulle.
    GOTO.filter((g) => !n || norm(g.label).includes(n)).forEach((g) => out.push({ group: 'Aller à', cmd: g }))
    return out
  }, [cand, hits, q, GOTO, stages, due])

  useEffect(() => { setSel(0) }, [q, picked])
  useEffect(() => {
    // Garde la ligne choisie dans le champ visible quand on descend au clavier.
    listRef.current?.querySelector<HTMLElement>('[data-sel="1"]')?.scrollIntoView({ block: 'nearest' })
  }, [sel])

  if (!open) return null

  const run = (c: Command) => {
    // Un candidat cliqué depuis la recherche ouvre ses actions au lieu de sauter
    // à sa fiche : c'est le geste qui rend la barre utile, pas seulement rapide.
    if (!picked && c.kind === 'fiche' && c.candidate) { setPicked(c.candidate); setQ(''); return }
    onRun(c); onClose()
  }

  const onKey = (e: React.KeyboardEvent) => {
    if (e.key === 'ArrowDown') { e.preventDefault(); setSel((i) => Math.min(rows.length - 1, i + 1)) }
    else if (e.key === 'ArrowUp') { e.preventDefault(); setSel((i) => Math.max(0, i - 1)) }
    else if (e.key === 'Enter') { e.preventDefault(); const r = rows[sel]; if (r) run(r.cmd) }
    else if (e.key === 'Escape') { e.preventDefault(); if (picked) { setPicked(null); setQ('') } else onClose() }
    else if (e.key === 'Backspace' && picked && q === '') { e.preventDefault(); setPicked(null) }
  }

  let lastGroup = ''
  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 300, display: 'flex', alignItems: 'flex-start', justifyContent: 'center', padding: '10vh 20px 20px' }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(34,34,34,.42)', backdropFilter: 'blur(3px)' }} />
      <div role="dialog" aria-label="Barre de commande"
        style={{ position: 'relative', width: 'min(620px,96vw)', background: '#FFFFFF', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, boxShadow: '0 24px 60px rgba(0,0,0,.3)', overflow: 'hidden', animation: 'crmUp .18s ease', fontFamily: FONT }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '14px 18px', borderBottom: '1px solid rgba(34,34,34,.08)' }}>
          <span style={{ color: '#B8B2A8', flex: '0 0 auto' }}>🔍</span>
          {picked && (
            <span style={{ flex: '0 0 auto', display: 'inline-flex', alignItems: 'center', gap: 6, background: '#F9EEF0', color: ACCENT, borderRadius: 8, padding: '4px 11px', fontSize: '12.5px', fontWeight: 400 }}>
              {picked}
              <button onClick={() => { setPicked(null); inRef.current?.focus() }} aria-label="Retirer le candidat"
                style={{ border: 'none', background: 'none', color: 'inherit', cursor: 'pointer', padding: 0, fontSize: '13px', lineHeight: 1, fontFamily: 'inherit' }}>✕</button>
            </span>
          )}
          <input ref={inRef} value={q} onChange={(e) => setQ(e.target.value)} onKeyDown={onKey}
            placeholder={picked ? 'Filtrer les actions…' : 'Un nom, une localisation, un écran…'}
            style={{ flex: 1, minWidth: 0, border: 'none', background: 'none', outline: 'none', fontFamily: 'inherit', fontSize: '16px', color: '#1C1A17' }} />
          <span style={{ flex: '0 0 auto', fontFamily: 'ui-monospace,monospace', fontSize: '10.5px', color: '#B8B2A8', border: '1px solid rgba(34,34,34,.14)', borderRadius: 6, padding: '2px 6px' }}>esc</span>
        </div>
        <div ref={listRef} style={{ maxHeight: '52vh', overflowY: 'auto', padding: '4px 0 8px' }}>
          {rows.length === 0 && (
            <div style={{ padding: '22px 18px', fontSize: '13px', color: '#B8B2A8', textAlign: 'center' }}>
              {q.trim() ? `Rien pour « ${q.trim()} ».` : 'Aucun résultat.'}
            </div>
          )}
          {rows.map((r, i) => {
            const head = r.group !== lastGroup ? r.group : null
            lastGroup = r.group
            const on = i === sel
            return (
              <div key={r.cmd.kind + (r.cmd.candidate ?? '') + i}>
                {head && <div style={{ fontSize: '10px', letterSpacing: '.12em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 400, padding: '10px 18px 5px' }}>{head}</div>}
                <button data-sel={on ? '1' : undefined} onMouseEnter={() => setSel(i)} onClick={() => run(r.cmd)} title={r.cmd.hint}
                  style={{ width: '100%', boxSizing: 'border-box', textAlign: 'left', display: 'flex', alignItems: 'center', gap: 11, border: 'none', background: on ? '#F9EEF0' : 'none', padding: '9px 18px', cursor: 'pointer', fontFamily: 'inherit', fontSize: '13px', color: '#1C1A17' }}>
                  {r.badge ?? <span style={{ width: 18, flex: '0 0 auto', textAlign: 'center' }}>{r.cmd.icon}</span>}
                  <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', fontWeight: r.group === 'Candidats' ? 400 : 400 }}>{r.cmd.label}</span>
                  {r.sub && <span style={{ flex: '0 0 auto', fontSize: '11.5px', color: '#7A736A', maxWidth: '46%', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{r.sub}</span>}
                  {on && <span style={{ flex: '0 0 auto', fontFamily: 'ui-monospace,monospace', fontSize: '10px', color: '#B8B2A8' }}>↵</span>}
                </button>
              </div>
            )
          })}
        </div>
      </div>
    </div>
  )
}
