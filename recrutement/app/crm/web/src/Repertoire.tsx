import { useMemo, useState } from 'react'
import type { AiSettings } from './api'
import EcrireGroupe from './EcrireGroupe'
import type { Candidate, Stage } from './data'

/** Même clé que le filtre du Parcours : « Namur », « namur » et « Namur — »
 *  désignent le même endroit, et doivent donc se regrouper. */
const zoneKey = (z: string) => (z || '').trim().replace(/\s*[—–-]\s*$/, '').toLowerCase()

const ACCENT = '#8D1D2C'

/**
 * Le répertoire : TOUS les candidats encodés, sans exception.
 *
 * Le Parcours ne montre que les dossiers vivants, les Archives que les
 * dossiers clos : personne ne voyait l'ensemble, alors que c'est l'ensemble
 * qu'on interroge quand on cherche « qui avons-nous déjà rencontré ». C'est
 * aussi depuis cette liste complète qu'on choisit à qui écrire.
 */
export default function Repertoire({ candidates, stages, settings, user, onOpen, onFlash }: {
  candidates: Candidate[]
  stages: Stage[]
  settings: AiSettings | null
  user: string
  onOpen: (idx: number) => void
  onFlash: (ok: boolean, text: string) => void
}) {
  const [q, setQ] = useState('')
  const [statut, setStatut] = useState<'tous' | 'encours' | 'sortis'>('tous')
  /** Filtre par lieu : on stocke la CLÉ, jamais le libellé (règle du projet). */
  const [lieu, setLieu] = useState('')
  const [notesOuvertes, setNotesOuvertes] = useState<Set<number>>(new Set())
  const [choisis, setChoisis] = useState<Set<string>>(new Set())
  const [lettre, setLettre] = useState(false)
  const lignes = useMemo(() => {
    const t = q.trim().toLowerCase()
    return candidates
      .map((c, idx) => ({ c, idx }))
      .filter(({ c }) => statut === 'tous' || (statut === 'sortis' ? !!c.closed : !c.closed))
      .filter(({ c }) => !lieu || zoneKey(c.zone) === lieu)
      .filter(({ c }) => {
        if (!t) return true
        // La recherche porte AUSSI sur les notes : c'est souvent la seule trace
        // de ce qu'on cherche (« a un local », « rappelé en mai »).
        const notes = [c.notesText ?? '', ...(c.notes ?? []).map((n) => n.text)].join(' ')
        return [c.name, c.email ?? '', c.phone ?? '', c.zone ?? '', notes].join(' ').toLowerCase().includes(t)
      })
      .sort((a, b) => a.c.name.localeCompare(b.c.name, 'fr'))
  }, [candidates, q, statut, lieu])

  /** Lieux réellement présents sur les fiches, dédoublonnés par clé. */
  const lieux = useMemo(() => {
    const m = new Map<string, { label: string; n: number }>()
    for (const c of candidates) {
      const k = zoneKey(c.zone)
      if (!k) continue
      const v = m.get(k)
      if (v) v.n++
      else m.set(k, { label: (c.zone || '').trim(), n: 1 })
    }
    return [...m.entries()].sort((a, b) => a[1].label.localeCompare(b[1].label, 'fr'))
  }, [candidates])

  const avecMail = lignes.filter(({ c }) => (c.email ?? '').trim() !== '')
  const tousChoisis = avecMail.length > 0 && avecMail.every(({ c }) => choisis.has(c.email!.toLowerCase()))
  const basculerTout = () => {
    const n = new Set(choisis)
    if (tousChoisis) avecMail.forEach(({ c }) => n.delete(c.email!.toLowerCase()))
    else avecMail.forEach(({ c }) => n.add(c.email!.toLowerCase()))
    setChoisis(n)
  }
  const basculer = (mail: string) => {
    const n = new Set(choisis)
    if (n.has(mail)) n.delete(mail); else n.add(mail)
    setChoisis(n)
  }

  const champ: React.CSSProperties = {
    width: '100%', boxSizing: 'border-box', border: '1px solid rgba(35,34,32,.16)', borderRadius: 10,
    padding: '10px 12px', fontSize: '13.5px', fontFamily: 'inherit', color: '#232220', background: '#fff',
  }
  const onglet = (on: boolean): React.CSSProperties => ({
    border: '1px solid ' + (on ? ACCENT : 'rgba(35,34,32,.16)'), background: on ? ACCENT : '#fff',
    color: on ? '#fff' : '#5C5950', borderRadius: 999, padding: '6px 14px', fontSize: '12.5px',
    fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit',
  })

  return (
    <div style={{ animation: 'crmUp .3s ease' }}>
      <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 16, flexWrap: 'wrap', marginBottom: 20 }}>
        <div>
          <p style={{ fontSize: '10.5px', letterSpacing: '.18em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, margin: 0 }}>Tous les candidats</p>
          <h1 style={{ fontSize: '30px', fontWeight: 400, letterSpacing: '-.02em', margin: '6px 0 0' }}>{lignes.length} fiche{lignes.length > 1 ? 's' : ''}</h1>
          <p style={{ fontSize: '13px', color: '#8A847C', margin: '6px 0 0', lineHeight: 1.6 }}>
            Encodés depuis le début, en cours comme sortis. La recherche porte aussi sur les notes.
          </p>
        </div>
        <button className="crm-cta" disabled={choisis.size === 0} onClick={() => setLettre(true)}
          style={{ flex: '0 0 auto', border: 'none', background: choisis.size ? ACCENT : '#D8D2C8', color: '#fff', borderRadius: 999, padding: '12px 20px', fontSize: '13.5px', fontWeight: 600, cursor: choisis.size ? 'pointer' : 'default', fontFamily: 'inherit' }}>
          ✉ Écrire à {choisis.size || 'la sélection'}{lieu && choisis.size > 0 ? ` · ${lieux.find(([k]) => k === lieu)?.[1].label ?? ''}` : ''}
        </button>
      </div>

      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'center', marginBottom: 14 }}>
        <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Nom, e-mail, téléphone, localisation, note…"
          style={{ ...champ, flex: '1 1 280px', maxWidth: 420 }} />
        {([['tous', 'Tous'], ['encours', 'En cours'], ['sortis', 'Sortis']] as const).map(([k, lbl]) => (
          <button key={k} onClick={() => setStatut(k)} style={onglet(statut === k)}>{lbl}</button>
        ))}
        {/* Un vrai sélecteur plutôt que la recherche libre : « Namur » tapé à
            la main ramenait aussi les notes qui contiennent le mot. */}
        {lieux.length > 0 && (
          <select value={lieu} onChange={(e) => { setLieu(e.target.value); setChoisis(new Set()) }} title="Filtrer par emplacement visé"
            style={{ ...champ, width: 'auto', minWidth: 190, padding: '9px 12px', fontSize: '12.5px', fontWeight: 600, appearance: 'auto', cursor: 'pointer' }}>
            <option value="">Tous les lieux ({candidates.length})</option>
            {lieux.map(([k, v]) => <option key={k} value={k}>{v.label} ({v.n})</option>)}
          </select>
        )}
        {avecMail.length > 0 && (
          <button onClick={basculerTout} style={onglet(false)}>{tousChoisis ? 'Tout décocher' : `Tout cocher (${avecMail.length})`}</button>
        )}
      </div>

      {lignes.length === 0 && <div style={{ fontSize: '13px', color: '#8A847C' }}>Aucune fiche ne correspond.</div>}

      <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
        {lignes.map(({ c, idx }) => {
          const mail = (c.email ?? '').trim().toLowerCase()
          const sorti = !!c.closed
          const notes = [...(c.notes ?? [])]
          const libre = (c.notesText ?? '').trim()
          const nbNotes = notes.length + (libre ? 1 : 0)
          const ouvert = notesOuvertes.has(idx)
          const etape = stages[Math.max(0, Math.min(stages.length - 1, c.stageIdx))]?.name ?? ''
          return (
            <div key={idx} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.11)', borderRadius: 12, padding: '12px 14px', boxShadow: sorti ? 'inset 3px 0 0 ' + ACCENT : undefined }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
                {/* Colonne fixe : la case ne bouge pas d'une ligne à l'autre. */}
                <span style={{ flex: '0 0 22px', width: 22, display: 'inline-flex', justifyContent: 'center' }}>
                  <input type="checkbox" disabled={!mail} checked={!!mail && choisis.has(mail)} onChange={() => mail && basculer(mail)}
                    title={mail ? 'Inclure dans la lettre' : "Pas d'e-mail sur cette fiche"} style={{ width: 15, height: 15, accentColor: ACCENT, cursor: mail ? 'pointer' : 'default' }} />
                </span>
                <button onClick={() => onOpen(idx)} style={{ flex: '1 1 220px', minWidth: 0, textAlign: 'left', border: 'none', background: 'none', padding: 0, cursor: 'pointer', fontFamily: 'inherit', color: 'inherit' }}>
                  <span style={{ display: 'block', fontSize: '14px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', color: sorti ? ACCENT : '#232220', textDecoration: sorti ? 'line-through' : undefined }}>{c.name}</span>
                  <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', marginTop: 2, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
                    {[c.email || 'sans e-mail', c.phone || null, c.zone || 'sans localisation'].filter(Boolean).join(' · ')}
                  </span>
                </button>
                <span style={{ flex: '0 0 150px', width: 150, fontSize: '11.5px', color: sorti ? ACCENT : '#5C5950', fontWeight: sorti ? 600 : undefined, textAlign: 'right', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
                  {sorti ? `Sorti${c.closureReason ? ' — ' + c.closureReason : ''}` : etape}
                </span>
                <span style={{ flex: '0 0 86px', width: 86, display: 'inline-flex', justifyContent: 'flex-end' }}>
                  {nbNotes > 0 && (
                    <button onClick={() => { const n = new Set(notesOuvertes); if (ouvert) n.delete(idx); else n.add(idx); setNotesOuvertes(n) }}
                      style={{ border: '1px solid rgba(35,34,32,.14)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '4px 10px', fontSize: '11.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>
                      {nbNotes} note{nbNotes > 1 ? 's' : ''} {ouvert ? '▴' : '▾'}
                    </button>
                  )}
                </span>
              </div>
              {ouvert && (
                <div style={{ borderTop: '1px dashed rgba(35,34,32,.14)', marginTop: 11, paddingTop: 10, display: 'flex', flexDirection: 'column', gap: 9 }}>
                  {libre && (
                    <div style={{ fontSize: '12.5px', color: '#3A3833', lineHeight: 1.55, whiteSpace: 'pre-wrap' }}>
                      <span style={{ fontSize: '11px', color: '#8A847C', display: 'block', marginBottom: 2 }}>Note d'encodage</span>{libre}
                    </div>
                  )}
                  {notes.map((n, i) => (
                    <div key={i} style={{ fontSize: '12.5px', color: '#3A3833', lineHeight: 1.55, whiteSpace: 'pre-wrap' }}>
                      <span style={{ fontSize: '11px', color: '#8A847C', display: 'block', marginBottom: 2 }}>{[n.author, n.date].filter(Boolean).join(' · ')}</span>{n.text}
                    </div>
                  ))}
                </div>
              )}
            </div>
          )
        })}
      </div>

      {lettre && (
        <EcrireGroupe
          destinataires={candidates.filter((c) => (c.email ?? '').trim() !== '' && choisis.has(c.email!.trim().toLowerCase()))}
          titre={lieu ? (lieux.find(([k]) => k === lieu)?.[1].label ?? 'la sélection') : 'la sélection'}
          settings={settings} user={user}
          onClose={() => { setLettre(false); setChoisis(new Set()) }}
          onFlash={onFlash}
        />
      )}
    </div>
  )
}
