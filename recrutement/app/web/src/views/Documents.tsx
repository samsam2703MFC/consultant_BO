import { Fragment, useEffect, useState } from 'react'
import { RUBY, INK, MUT, FNT, FONT } from '../lib/theme'
import { DocIcon, Check, Lock, Clock } from '../components/Icons'
import BackButton from '../components/BackButton'
import type { Doc } from '../lib/types'
import { useLang, useT } from '../lib/i18n'
import { api, urlMonFichier, type MesFichiers } from '../lib/api'

/** Largeurs des colonnes « état » et « action » de la liste (alignement des pastilles). */
const PILL_COL = 96
const BTN_COL = 150

function StatusPill({ status }: { status: Doc['status'] }) {
  const T = useT()
  if (status === 'lu') {
    return (
      <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, padding: '5px 11px', borderRadius: 999, background: '#F3E7D8', color: '#6b4420', fontSize: '11px', fontWeight: 500, whiteSpace: 'nowrap' }}>
        <Check size={11} width={2.6} stroke="#6b4420" />{T.docRead}
      </span>
    )
  }
  return (
    <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, padding: '5px 11px', borderRadius: 999, background: '#F9EEF0', color: RUBY, fontSize: '11px', fontWeight: 500, whiteSpace: 'nowrap' }}>
      <span style={{ width: 6, height: 6, borderRadius: '50%', background: RUBY }} />{T.docToRead}
    </span>
  )
}

/** L'ordre des dossiers côté candidat : le business plan d'abord. */
const ORDRE = ['bp', 'photos', 'etudes', 'devis', 'autres', 'plans']

/**
 * « Documents de votre projet » — ce que l'équipe a rendu visible dans
 * « 📁 Fichiers » du CRM pour SON emplacement, le business plan le plus récent
 * en tête. Les plans restent verrouillés (raison écrite) jusqu'à la validation
 * de l'étape « Signature » : ils apparaissent ensuite d'eux-mêmes.
 */
export function DocumentsProjet({ cadre = false }: { cadre?: boolean }) {
  const T = useT()
  const lang = useLang()
  const [d, setD] = useState<MesFichiers | null>(null)
  useEffect(() => { api.mesFichiers().then(setD).catch(() => setD(null)) }, [])
  if (!d?.projet) return null
  const verrous = Object.entries(d.verrous ?? {}).filter(([, n]) => n > 0)
  if (!d.fichiers.length && !verrous.length) return null
  const fichiers = [...d.fichiers].sort((a, b) => ORDRE.indexOf(a.dossier) - ORDRE.indexOf(b.dossier) || b.at.localeCompare(a.at))
  const dernierBp = fichiers.find((f) => f.dossier === 'bp')?.ref
  const date = (s: string) => { const t = Date.parse(s.replace(' ', 'T')); return Number.isFinite(t) ? new Date(t).toLocaleDateString(lang === 'nl' ? 'nl-BE' : lang === 'en' ? 'en-GB' : 'fr-BE', { day: 'numeric', month: 'long', year: 'numeric' }) : '' }
  const taille = (n: number) => (n >= 1048576 ? `${(n / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(n / 1024))} KB`)
  const ligne = (last: boolean): React.CSSProperties => ({ display: 'flex', alignItems: 'center', gap: 16, padding: '16px 22px', ...(last ? {} : { borderBottom: '1px solid rgba(35,34,32,.06)' }) })
  const total = fichiers.length + verrous.length
  // `cadre` : sur la page principale, le bloc porte lui-même sa marge de page
  // (rien d'affiché = aucun espace vide).
  return (
    <div className={cadre ? 'la-pad' : undefined} style={cadre ? { maxWidth: 1180, margin: '0 auto', padding: '30px 28px 0' } : { marginBottom: 26 }}>
      <p style={{ fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 8px' }}>{T.projKicker} · {d.projet.nom}</p>
      <h2 style={{ fontWeight: 400, fontSize: '24px', letterSpacing: '-.01em', margin: '0 0 6px' }}>{T.projTitle}</h2>
      <p style={{ fontSize: '13.5px', lineHeight: 1.55, color: MUT, margin: '0 0 14px', maxWidth: '60ch' }}>{T.projLede}</p>
      <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, overflow: 'hidden', boxShadow: '0 1px 2px rgba(28,59,46,.04)' }}>
        {fichiers.map((f, i) => (
          <div key={f.ref} className="la-drow" style={ligne(i === total - 1)}>
            <span style={{ width: 42, height: 42, borderRadius: 11, background: '#F9EEF0', display: 'flex', alignItems: 'center', justifyContent: 'center', flex: '0 0 auto' }}>
              <DocIcon name={f.dossier === 'photos' ? 'image' : 'file'} size={19} stroke={RUBY} />
            </span>
            <div style={{ flex: 1, minWidth: 0 }}>
              <div style={{ fontSize: '14.5px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
                {f.ref === dernierBp ? `${T.projFolders.bp} — ${d.projet!.nom}` : f.nom}
              </div>
              <div style={{ fontSize: '12px', color: MUT }}>
                {[T.projFolders[f.dossier] ?? '', f.at ? T.projUpdated(date(f.at)) : '', taille(f.taille)].filter(Boolean).join(' · ')}
              </div>
            </div>
            <div className="la-dright" style={{ display: 'flex', alignItems: 'center', gap: 12, flex: '0 0 auto' }}>
              <span style={{ width: PILL_COL, flex: '0 0 auto', display: 'flex', justifyContent: 'flex-start' }}>
                {(f.ref === dernierBp || f.nouveau) && (
                  <span style={{ display: 'inline-flex', alignItems: 'center', padding: '5px 11px', borderRadius: 999, background: '#F6EBD3', color: '#7A5A1C', fontSize: '11px', fontWeight: 600, whiteSpace: 'nowrap' }}>{f.nouveau ? T.projNew : T.projLatest}</span>
                )}
              </span>
              <span style={{ width: BTN_COL, flex: '0 0 auto', display: 'flex', justifyContent: 'flex-end', gap: 6 }}>
                <a href={urlMonFichier(f.ref)} target="_blank" rel="noopener" className="la-ghost"
                  style={{ border: '1px solid rgba(35,34,32,.16)', borderRadius: 999, padding: '8px 14px', fontFamily: FONT, fontSize: '12px', color: INK, textDecoration: 'none', whiteSpace: 'nowrap' }}>{T.projView}</a>
                <a href={urlMonFichier(f.ref, true)} title={T.projDownload} aria-label={T.projDownload}
                  style={{ border: '1px solid rgba(35,34,32,.16)', borderRadius: 999, padding: '8px 11px', fontFamily: FONT, fontSize: '12px', color: INK, textDecoration: 'none' }}>⬇</a>
              </span>
            </div>
          </div>
        ))}
        {verrous.map(([dos, n], i) => (
          <div key={dos} className="la-drow" style={{ ...ligne(fichiers.length + i === total - 1), background: '#FBFAF7' }}>
            <span style={{ width: 42, height: 42, borderRadius: 11, background: '#F4EFE8', display: 'flex', alignItems: 'center', justifyContent: 'center', flex: '0 0 auto' }}>
              <Lock size={17} stroke="#B8B2A8" width={1.6} />
            </span>
            <div style={{ flex: 1, minWidth: 0 }}>
              <div style={{ fontSize: '14.5px', fontWeight: 600, color: MUT }}>{T.projFolders[dos] ?? T.projFolders.autres} · {T.projLockedN(n)}</div>
              <div style={{ fontSize: '12px', color: FNT }}>{T.projLocked}</div>
            </div>
          </div>
        ))}
      </div>
    </div>
  )
}

export default function Documents({ documents, onBack }: { documents: Doc[]; onBack: () => void }) {
  const T = useT()
  const rowBorder = (last: boolean): React.CSSProperties =>
    last ? {} : { borderBottom: '1px solid rgba(35,34,32,.06)' }

  return (
    <main className="la-pad" style={{ maxWidth: 920, margin: '0 auto', padding: '32px 28px 72px', animation: 'laUp .35s ease both' }}>
      <BackButton onClick={onBack} />
      <div style={{ marginBottom: 22 }}>
        <p style={{ fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 12px' }}>{T.yourFile}</p>
        <h1 style={{ fontWeight: 400, fontSize: '32px', letterSpacing: '-.02em', margin: '0 0 10px' }}>{T.myDocs}</h1>
        <p style={{ fontSize: '14.5px', lineHeight: 1.55, color: MUT, margin: 0, maxWidth: '52ch' }}>{T.docsLede}</p>
      </div>

      <DocumentsProjet />

      <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, overflow: 'hidden', boxShadow: '0 1px 2px rgba(28,59,46,.04)' }}>
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', padding: '13px 22px', background: '#F9F8F5', borderBottom: '1px solid rgba(35,34,32,.07)' }}>
          <span style={{ fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: MUT, fontWeight: 600 }}>{T.docCount(documents.length)}</span>
          <span style={{ fontSize: '11.5px', color: FNT }}>{T.docsUpdated}</span>
        </div>

        {documents.map((d, i) => {
          const last = i === documents.length - 1
          if (d.locked) {
            return (
              <div key={d.title} className="la-drow" style={{ display: 'flex', alignItems: 'center', gap: 16, padding: '16px 22px', ...rowBorder(last) }}>
                <span style={{ width: 42, height: 42, borderRadius: 11, background: '#F4EFE8', display: 'flex', alignItems: 'center', justifyContent: 'center', flex: '0 0 auto' }}>
                  <Lock size={17} stroke="#B8B2A8" width={1.6} />
                </span>
                <div style={{ flex: 1, minWidth: 0 }}>
                  <div style={{ fontSize: '14.5px', fontWeight: 600, color: MUT }}>{d.title}</div>
                  <div style={{ fontSize: '12px', color: FNT }}>{T.unlockAfter}</div>
                </div>
                {/* Mêmes colonnes fixes que les lignes ouvertes : la pastille
                    « Niveau 2 » s'aligne sur les pastilles d'état. */}
                <div style={{ display: 'flex', alignItems: 'center', gap: 12, flex: '0 0 auto' }}>
                  <span style={{ width: PILL_COL, flex: '0 0 auto', display: 'flex', justifyContent: 'flex-start' }}>
                    <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, padding: '5px 11px', borderRadius: 999, background: '#F2EFE9', color: MUT, fontSize: '11px', fontWeight: 500, whiteSpace: 'nowrap' }}>
                      <Lock size={10} stroke="#8A847C" width={2} />{T.level2}
                    </span>
                  </span>
                  <span style={{ width: BTN_COL, flex: '0 0 auto' }} />
                </div>
              </div>
            )
          }

          const isDip = !!d.legalNote
          return (
            <Fragment key={d.title}>
              <div className="la-drow" style={{ display: 'flex', alignItems: 'center', gap: 16, padding: '16px 22px', transition: 'background .2s', ...rowBorder(last && !isDip) }}>
                <span style={{ width: 42, height: 42, borderRadius: 11, background: '#F9EEF0', display: 'flex', alignItems: 'center', justifyContent: 'center', flex: '0 0 auto' }}>
                  <DocIcon name={d.icon} size={19} stroke={RUBY} />
                </span>
                <div style={{ flex: 1, minWidth: 0 }}>
                  <div style={{ fontSize: '14.5px', fontWeight: 600 }}>{d.title}</div>
                  <div style={{ fontSize: '12px', color: MUT }}>{d.meta}</div>
                </div>
                <div className="la-dright" style={{ display: 'flex', alignItems: 'center', gap: 12, flex: '0 0 auto' }}>
                  {/* Pastille et bouton dans des colonnes de largeur fixe : « Lu »,
                      « Gelezen » ou « To read » n'ont pas la même longueur, les
                      pastilles restent alignées d'une ligne à l'autre. */}
                  <span style={{ width: PILL_COL, flex: '0 0 auto', display: 'flex', justifyContent: 'flex-start' }}><StatusPill status={d.status} /></span>
                  <span style={{ width: BTN_COL, flex: '0 0 auto', display: 'flex', justifyContent: 'flex-end' }}>
                  {isDip ? (
                    <button className="la-cta" style={{ background: RUBY, color: '#fff', border: 'none', borderRadius: 999, padding: '8px 16px', fontFamily: FONT, fontSize: '12px', fontWeight: 600, cursor: 'pointer', transition: 'filter .2s,gap .25s', whiteSpace: 'nowrap' }}>
                      {T.readAck}
                    </button>
                  ) : (
                    <button className="la-ghost" style={{ background: 'none', border: '1px solid rgba(35,34,32,.16)', borderRadius: 999, padding: '8px 16px', fontFamily: FONT, fontSize: '12px', color: INK, cursor: 'pointer', transition: 'border-color .2s,color .2s', whiteSpace: 'nowrap' }}>
                      {T.open}
                    </button>
                  )}
                  </span>
                </div>
              </div>
              {isDip && (
                <div style={{ display: 'flex', alignItems: 'flex-start', gap: 9, padding: '12px 22px 16px 80px', ...rowBorder(last), background: '#FBF7F0' }}>
                  <Clock size={14} width={1.6} stroke={RUBY} style={{ flex: '0 0 auto', marginTop: 1 }} />
                  <span style={{ fontSize: '11.5px', color: '#6b4420', lineHeight: 1.5 }}>{d.legalNote}</span>
                </div>
              )}
            </Fragment>
          )
        })}
      </div>
    </main>
  )
}
