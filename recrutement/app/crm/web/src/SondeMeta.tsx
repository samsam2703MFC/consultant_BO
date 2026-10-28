/**
 * Sonde Meta (client, oct. 2026 : « mettre une sonde pour la raison » du
 * blocage « (200) API access blocked »). Le serveur vérifie chaque maillon de
 * l'accès en GET seulement — clé de l'application, application, jeton de la
 * Page, Page, formulaires —, garde tout ce que Meta répond, en tire un verdict
 * et prévient l'équipe quand l'état change (`meta_sonde_passer`). Ici : le
 * verdict, depuis quand, ce que Meta dit mot pour mot, quoi faire, le détail
 * par maillon et l'historique des changements.
 */
import { useEffect, useState } from 'react'
import { lireSonde, type SondeEtat, type SondeMeta as Sonde } from './api'

const ACCENT = '#8D1D2C'
const LIBELLE: Record<SondeEtat, string> = {
  ok: 'accès vérifié', bloquee: "application bloquée par Meta", secret: "clé de l'application refusée",
  jeton: 'jeton de la Page expiré ou invalide', permission: 'permission manquante', limite: "limite d'appels atteinte",
  reseau: 'Meta injoignable', erreur: 'erreur', non_configure: 'non réglée',
}
const date = (s?: string) => {
  const d = s ? new Date(s.replace(' ', 'T')) : null
  return d && !isNaN(d.getTime()) ? d.toLocaleString('fr-BE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : '—'
}
/** Un texte dont les adresses web deviennent des liens. */
const avecLiens = (t: string) => t.split(/(https?:\/\/[^\s)]+)/g).map((m, i) => /^https?:\/\//.test(m)
  ? <a key={i} href={m} target="_blank" rel="noreferrer" style={{ color: ACCENT, fontWeight: 600 }}>{m.replace(/^https:\/\//, '').replace(/\/dashboard\/$/, '')}</a> : m)

export default function SondeMeta() {
  const [s, setS] = useState<Sonde | null>(null)
  const [busy, setBusy] = useState(false)
  const [detail, setDetail] = useState(false)
  const [rate, setRate] = useState(false)
  useEffect(() => { void lireSonde(false).then((r) => { if (r) setS(r); else setRate(true) }) }, [])
  const sonder = async () => { setBusy(true); const r = await lireSonde(true); setBusy(false); if (r) { setS(r); setRate(false) } else setRate(true) }

  if (rate && !s) return <div style={{ fontSize: '12px', color: '#9B2C2C', marginBottom: 12 }}>Sonde Meta illisible — <button type="button" onClick={() => void sonder()} style={lienBtn}>réessayer</button>.</div>
  if (!s || s.etat === 'non_configure') return null
  const ok = s.etat === 'ok'
  const btn = (plein: boolean): React.CSSProperties => ({ border: plein ? 'none' : '1px solid rgba(35,34,32,.16)', background: plein ? ACCENT : '#fff', color: plein ? '#fff' : '#5C5950', borderRadius: 999, padding: '6px 13px', fontSize: '12px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', fontFamily: 'inherit' })

  const tableau = detail && (
    <div style={{ marginTop: 12, borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 10 }}>
      {/* Un maillon par ligne, colonnes fixes : maillon · résultat · code · ce que Meta dit. */}
      {(s.etapes ?? []).map((e, i) => (
        <div key={i} style={{ display: 'flex', alignItems: 'flex-start', gap: 10, padding: '5px 0', fontSize: '12px', borderBottom: '1px solid rgba(35,34,32,.05)' }}>
          <span style={{ flex: '0 0 auto', width: 170, fontWeight: 600, color: '#232220' }}>{e.titre}</span>
          <span style={{ flex: '0 0 auto', width: 64, textAlign: 'center', fontSize: '10.5px', fontWeight: 700, borderRadius: 999, padding: '2px 0', background: e.ok ? '#E7F2EA' : '#FBEEEF', color: e.ok ? '#1A6629' : '#9B2C2C' }}>{e.ok ? 'OK' : 'refusé'}</span>
          <span style={{ flex: '0 0 auto', width: 92, color: '#8A847C', fontVariantNumeric: 'tabular-nums' }}>{e.ok ? `HTTP ${e.http}` : `${e.code ? `code ${e.code}` : `HTTP ${e.http}`}${e.error_subcode ? `/${e.error_subcode}` : ''}`}</span>
          <span style={{ flex: '1 1 0', minWidth: 0, color: e.ok ? '#5C5950' : '#232220', overflowWrap: 'anywhere' }}>
            {e.ok
              ? [e.nom ? `« ${e.nom} »` : '', e.nombre != null ? `${e.nombre} formulaire(s) lu(s)` : '', e.jeton ? `jeton ${e.jeton.type || '?'}, ${e.jeton.expire ? `expire le ${e.jeton.expire}` : "n'expire pas"}` : ''].filter(Boolean).join(' · ') || 'répond'
              : [e.error_user_title, e.error_user_msg, e.message, e.jeton?.erreur, e.reseau ? `injoignable : ${e.reseau}` : ''].filter(Boolean).join(' — ')}
            {e.fbtrace_id && <span style={{ display: 'block', color: '#B8B2A8', fontSize: '11px' }}>référence Meta (support) : {e.fbtrace_id}</span>}
            {e.entetes?.['x-app-usage'] && <span style={{ display: 'block', color: '#B8B2A8', fontSize: '11px' }}>usage annoncé : {e.entetes['x-app-usage']}</span>}
          </span>
        </div>
      ))}
      {(s.historique ?? []).length > 0 && (
        <div style={{ marginTop: 10 }}>
          <div style={{ fontSize: '11px', letterSpacing: '.12em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 700, marginBottom: 5 }}>Historique des changements</div>
          {(s.historique ?? []).slice(0, 10).map((h, i) => (
            <div key={i} style={{ display: 'flex', gap: 10, fontSize: '12px', padding: '3px 0' }}>
              <span style={{ flex: '0 0 auto', width: 110, color: '#8A847C', fontVariantNumeric: 'tabular-nums' }}>{date(h.at)}</span>
              <span style={{ flex: '0 0 auto', width: 200, fontWeight: 600, color: h.etat === 'ok' ? '#1A6629' : '#9B2C2C' }}>{h.etat === 'ok' ? '✓ ' : '⛔ '}{LIBELLE[h.etat] ?? h.etat}</span>
              <span style={{ flex: '1 1 0', minWidth: 0, color: '#5C5950' }}>{(h.meta ?? []).join(' · ')}</span>
            </div>
          ))}
        </div>
      )}
    </div>
  )

  if (ok) return (
    <div style={{ marginBottom: 14, fontSize: '12px', color: '#1A6629' }}>
      <span title="Clé, application, jeton, Page et formulaires répondent.">✓ Accès Meta vérifié le {date(s.at)}</span>
      {' '}<button type="button" onClick={() => setDetail((d) => !d)} style={lienBtn}>{detail ? 'masquer le détail' : 'détail'}</button>
      {' · '}<button type="button" disabled={busy} onClick={() => void sonder()} style={lienBtn}>{busy ? 'vérification…' : 'vérifier maintenant'}</button>
      {tableau}
    </div>
  )
  return (
    // Au téléphone, la raison et le remède se déplient avec le détail (`.crm-sonde-long`) : le bandeau occupait tout le premier écran.
    <div className={'crm-sonde' + (detail ? ' crm-sonde-ouvert' : '')} style={{ marginBottom: 18, border: '1px solid rgba(155,44,44,.35)', background: '#FDF6F6', borderRadius: 14, padding: '14px 16px' }}>
      <div style={{ display: 'flex', alignItems: 'baseline', gap: 10, flexWrap: 'wrap' }}>
        <span style={{ fontSize: '14.5px', fontWeight: 700, color: '#9B2C2C' }}>⛔ Sonde Meta : {LIBELLE[s.etat] ?? s.etat}</span>
        <span style={{ fontSize: '12px', color: '#8A847C' }}>depuis le {date(s.depuis)} · dernière vérification le {date(s.at)}</span>
      </div>
      <div className="crm-sonde-long" style={{ fontSize: '13px', color: '#232220', marginTop: 8, lineHeight: 1.55 }}>{s.raison}</div>
      {(s.meta ?? []).length > 0 && (
        <div className="crm-sonde-long" style={{ fontSize: '12.5px', color: '#5C5950', marginTop: 6, lineHeight: 1.55 }}>Ce que Meta répond, mot pour mot : <b>« {(s.meta ?? []).join(' » · « ')} »</b> — sans autre motif : Meta ne le donne que sur son tableau de bord.</div>
      )}
      {s.conseil && <div className="crm-sonde-long" style={{ fontSize: '12.5px', color: '#232220', marginTop: 8, lineHeight: 1.6, background: '#fff', border: '1px solid rgba(35,34,32,.08)', borderRadius: 10, padding: '9px 12px' }}><b>Que faire : </b>{avecLiens(s.conseil)}</div>}
      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginTop: 10, alignItems: 'center' }}>
        <button type="button" disabled={busy} onClick={() => void sonder()} title="Vérifiée chaque heure ; l'équipe reçoit un e-mail à chaque changement d'état." style={btn(true)}>{busy ? 'Vérification…' : '↻ Sonder maintenant'}</button>
        {s.lien && <a href={s.lien} target="_blank" rel="noreferrer" style={{ ...btn(false), textDecoration: 'none' }}>Ouvrir l'application chez Meta ↗</a>}
        <button type="button" onClick={() => setDetail((d) => !d)} style={btn(false)}>{detail ? 'Masquer le détail' : <><span className="crm-m-long">Détail par maillon et historique</span><span className="crm-m-court">Pourquoi · que faire</span></>}</button>
      </div>
      {tableau}
    </div>
  )
}

const lienBtn: React.CSSProperties = { border: 'none', background: 'none', padding: 0, color: ACCENT, fontWeight: 600, fontSize: 'inherit', cursor: 'pointer', fontFamily: 'inherit', textDecoration: 'underline' }
