/**
 * Journal d'activité d'un dossier : qui a fait quoi, et quand.
 *
 * Le fil d'activité montre les échanges (e-mails, notes, rendez-vous) ; celui-ci
 * montre les ACTES — classement, conversion, accès portail, rappels, envois.
 * Deux questions différentes : « qu'est-ce qu'on s'est dit » et « qu'est-ce qui
 * a été fait, par qui ». La seconde n'avait de réponse que dans l'écran
 * d'administration, donc pour les seuls administrateurs.
 *
 * Les actions techniques sont traduites en français : un journal qu'il faut
 * décoder n'est pas consulté.
 */
import { useEffect, useState } from 'react'
import { listAudit, type AuditEntry } from './api'

const ACCENT = '#8D1D2C'

/** Libellés lisibles des actions journalisées. Une action inconnue s'affiche
 *  telle quelle plutôt que d'être masquée — mieux vaut brut que rien. */
const LIBELLES: Record<string, string> = {
  candidate_created: 'Fiche créée',
  candidate_renamed: 'Fiche renommée',
  candidate_priority: 'Priorité modifiée',
  candidate_converted: 'Devenu candidat',
  candidate_reminded: 'Relance envoyée',
  candidate_auto_archived: 'Archivé automatiquement',
  candidate_reactivated: 'Dossier réactivé',
  reminder_created: 'Rappel planifié',
  reminder_done: 'Rappel traité',
  form_link_issued: 'Lien du questionnaire émis',
  form_scored: 'Questionnaire dépouillé',
  form_filled_by_consultant: 'Questionnaire saisi au téléphone',
  portal_access_issued: 'Accès à l’espace candidat ouvert',
  portal_direct_link: 'Lien de connexion directe envoyé',
  sms_send: 'Message court envoyé',
  stage_pre_remind: 'Rappel avant échéance envoyé',
  persons_reconciled: 'Répartition contacts / candidats corrigée',
  appointment_saved: 'Rendez-vous planifié',
  appointment_updated: 'Rendez-vous modifié',
  document_saved: 'Document généré',
}

const ICONES: Record<string, string> = {
  candidate_priority: '◆', candidate_converted: '↗', reminder_done: '📞', reminder_created: '⏰',
  sms_send: '💬', form_scored: '📝', form_link_issued: '📝', appointment_saved: '📅',
  appointment_updated: '📅', portal_access_issued: '🔑', portal_direct_link: '🔑', document_saved: '📄',
  stage_pre_remind: '⏳', candidate_created: '＋',
}

const quand = (raw: string) => {
  const d = new Date(raw.replace(' ', 'T'))
  if (isNaN(d.getTime())) return raw
  return d.toLocaleString('fr-BE', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' })
}

/** Le détail JSON, réduit à ce qui se lit : « clé : valeur · clé : valeur ». */
const detailLisible = (raw: string): string => {
  if (!raw.trim()) return ''
  try {
    const o = JSON.parse(raw)
    if (o === null || typeof o !== 'object') return String(o)
    return Object.entries(o as Record<string, unknown>)
      .filter(([, v]) => v !== null && v !== '' && v !== false)
      .slice(0, 4)
      .map(([k, v]) => `${k} : ${typeof v === 'boolean' ? (v ? 'oui' : 'non') : String(v)}`)
      .join(' · ')
  } catch { return raw.slice(0, 160) }
}

export function ActivityLog({ candidate }: { candidate: string }) {
  const [rows, setRows] = useState<AuditEntry[] | null>(null)
  const [tout, setTout] = useState(false)

  useEffect(() => {
    let vivant = true
    setRows(null)
    void listAudit({ candidate, limit: 200 }).then((r) => { if (vivant) setRows(r) })
    return () => { vivant = false }
  }, [candidate])

  if (rows === null) return <div style={{ fontSize: '12.5px', color: '#B8B2A8' }}>Lecture du journal…</div>
  if (rows.length === 0) return (
    <div style={{ fontSize: '12.5px', color: '#7A736A', background: '#FBF9F5', border: '1px solid rgba(34,34,34,.09)', borderRadius: 10, padding: '11px 13px', lineHeight: 1.5 }}>
      Aucun acte enregistré sur ce dossier pour l'instant.
    </div>
  )

  const vues = tout ? rows : rows.slice(0, 8)
  return (
    <>
      <div style={{ border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, overflow: 'hidden', background: '#fff' }}>
        {vues.map((r, i) => {
          const detail = detailLisible(r.detail)
          return (
            <div key={r.id} style={{ display: 'flex', alignItems: 'flex-start', gap: 11, padding: '10px 13px', borderTop: i ? '1px solid rgba(34,34,34,.07)' : 'none' }}>
              <span style={{ width: 22, flex: '0 0 auto', textAlign: 'center', fontSize: 13, marginTop: 1 }}>{ICONES[r.action] ?? '·'}</span>
              <div style={{ flex: 1, minWidth: 0 }}>
                <div style={{ fontSize: '13px', fontWeight: 600 }}>{LIBELLES[r.action] ?? r.action}</div>
                {detail && <div style={{ fontSize: '11.5px', color: '#7A736A', marginTop: 1, lineHeight: 1.45, wordBreak: 'break-word' }}>{detail}</div>}
              </div>
              <div style={{ flex: '0 0 auto', textAlign: 'right' }}>
                {/* Par qui : c'est la moitié de la question que pose un journal. */}
                <div style={{ fontSize: '11.5px', fontWeight: 600, color: ACCENT, whiteSpace: 'nowrap' }}>{r.userName || '— système'}</div>
                <div style={{ fontSize: '10.5px', color: '#B8B2A8', whiteSpace: 'nowrap', marginTop: 1 }}>{quand(r.createdAt)}</div>
              </div>
            </div>
          )
        })}
      </div>
      {rows.length > 8 && (
        <button onClick={() => setTout((v) => !v)}
          style={{ marginTop: 9, border: 'none', background: 'none', color: '#7A736A', fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', padding: 0 }}>
          {tout ? 'Réduire' : `Voir les ${rows.length} actes`}
        </button>
      )}
    </>
  )
}
