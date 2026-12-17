/**
 * Une étape du parcours dans un assistant (client, 12 déc. 2026 : « vérifie bien que toutes les actions — la
 * génération des mails, la génération du DIP, les liens — se font bien depuis l'assistant »).
 *
 * RIEN n'est recopié : chaque bouton appelle la prop de la fiche (`a`, le paquet de props que App passe à
 * `FicheCandidat` pour le dossier ouvert). Valider ouvre donc le même aperçu de l'e-mail d'étape (pièces, liens,
 * questionnaire, SMS), avec les mêmes blocages ; « Renvoyer », « Écrire », le rendez-vous, les questionnaires,
 * les cases et les documents sont ceux de la fiche.
 */
import { useEffect, useRef, useState } from 'react'
import type { Candidate, Stage } from './data'
import { clamp } from './data'
import { BlocModeles, CarteACocher, gesteSuivi, PanneauAppel, type FicheProps } from './FicheCandidat'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const AMBRE = '#8A6215'
const LIGNE = '#e6e0d8'
const MUT = '#7A736A'
const SEC = '#5C5852'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"

export const carteEtape: React.CSSProperties = { border: `1px solid ${LIGNE}`, borderRadius: 12, padding: '12px 14px', background: '#fff' }
export const surtitreEtape: React.CSSProperties = { fontSize: 11, letterSpacing: '.06em', textTransform: 'uppercase', color: MUT }
export const btnEtape = (plein = false, actif = true): React.CSSProperties => ({
  border: plein ? 'none' : `1px solid ${LIGNE}`, background: plein ? (actif ? ACCENT : '#B8B2A8') : '#fff', color: plein ? '#fff' : SEC,
  borderRadius: 8, padding: '7px 12px', fontSize: 12.5, fontWeight: 400, cursor: actif ? 'pointer' : 'default', fontFamily: FONT, whiteSpace: 'nowrap',
})

/**
 * Échap ferme l'assistant — seulement quand rien n'est ouvert par-dessus. `couvert` (les fenêtres tenues par App :
 * aperçu d'e-mail, Écrire, rendez-vous, fiche montrée par-dessus…) est lu en CAPTURE, avant qu'App ne referme la
 * fenêtre du dessus ; la décision se prend en BULLE, après les fenêtres internes (dictée de l'appel, lecture d'un
 * document…) qui écoutent en capture et marquent la touche (`preventDefault`) ou l'arrêtent.
 */
export function useEchapAssistant(couvert: boolean, onClose: () => void) {
  const couvertRef = useRef(couvert); couvertRef.current = couvert
  const fermer = useRef(onClose); fermer.current = onClose
  useEffect(() => {
    let couvertAvant = false
    const cap = (e: KeyboardEvent) => { if (e.key === 'Escape') couvertAvant = couvertRef.current }
    const bul = (e: KeyboardEvent) => {
      if (e.key !== 'Escape' || couvertAvant || e.defaultPrevented) return
      e.preventDefault()
      const t = e.target as HTMLElement | null
      if (t && /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)) { t.blur(); return }
      fermer.current()
    }
    window.addEventListener('keydown', cap, true)
    window.addEventListener('keydown', bul)
    return () => { window.removeEventListener('keydown', cap, true); window.removeEventListener('keydown', bul) }
  }, [])
}

/** Les gestes d'une étape, tels que la fiche les propose. `contact` : appel, écrire, renvoyer (étapes de contact). */
export function PanneauEtape({ c, stages, i, a, dedie, contact = true, finale }: {
  c: Candidate
  stages: Stage[]
  /** L'étape affichée (index du parcours). */
  i: number
  /** Les props de la fiche pour ce dossier (App). */
  a: FicheProps
  /** Panneau propre à l'étape (immersion, formation…), en tête. */
  dedie?: React.ReactNode
  contact?: boolean
  /** Remplace « Valider l'étape » à la dernière étape d'un assistant (ex. : passer à l'assistant suivant). */
  finale?: { libelle: string; apres: () => void }
}) {
  const N = stages.length
  const ici = clamp(c.stageIdx, N)
  const st = stages[i]
  const suivante = ici + 1 < N ? stages[ici + 1] : null
  const enCours = i === ici && !c.closed
  const [appel, setAppel] = useState(false)
  const [ouvertes, setOuvertes] = useState<Record<string, boolean>>({})
  const qui = a.qui?.(i) ?? ''
  const forms = a.forms ?? []
  const tel = (c.phone ?? '').trim()
  const bloque = a.bloque ?? ''
  const busy = !!a.busy
  // Suivi franchisé basculé : à la Signature, « Envoyer au Suivi franchisé » ; passé, l'ouvrir au cockpit.
  const gs = gesteSuivi(a.suivi, ici, !!c.closed)
  if (!st) return null

  const valider = () => {
    a.onEncore()
    if (finale && !bloque) finale.apres()
  }

  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
      <div>
        <div style={surtitreEtape}>Parcours · étape {i + 1} sur {N}{i < ici ? ' · franchie' : i > ici ? ' · à venir' : c.closed ? ' · parcours arrêté' : ' · en cours'}</div>
        <h3 style={{ margin: '2px 0 0', fontSize: 20, fontWeight: 400 }}>{st.name}</h3>
        {qui && <div style={{ fontSize: 12.5, color: SEC, marginTop: 2 }}>👤 {qui}</div>}
      </div>

      {dedie}

      {contact && (
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 12 }}>
          <div style={carteEtape}>
            <div style={{ ...surtitreEtape, marginBottom: 6 }}>Appel</div>
            <div style={{ fontSize: 14 }}>{tel || <span style={{ color: MUT }}>Pas de numéro sur la fiche</span>}</div>
            <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginTop: 8 }}>
              {tel && <a href={`tel:${tel.replace(/[^\d+]/g, '')}`} style={{ ...btnEtape(true), textDecoration: 'none' }}>📞 Appeler</a>}
              {a.onRappelTraite && <button type="button" onClick={() => setAppel((x) => !x)} style={btnEtape()}>Consigner un appel</button>}
            </div>
            {appel && a.onRappelTraite && <PanneauAppel nom={c.name} cases={a.cases ?? []} busy={busy} onRappelTraite={a.onRappelTraite} resumeAppel={a.resumeAppel} onFermer={() => setAppel(false)} />}
            {a.rappel && <div style={{ fontSize: 12, marginTop: 8, color: a.rappel.retard ? ACCENT : SEC }}>⏰ {a.rappel.quand} · {a.rappel.motif}</div>}
          </div>
          <div style={carteEtape}>
            <div style={{ ...surtitreEtape, marginBottom: 6 }}>E-mail et SMS</div>
            <div style={{ fontSize: 13, color: SEC, overflowWrap: 'anywhere' }}>{(c.email ?? '').trim() || 'Pas d’adresse sur la fiche'}</div>
            <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginTop: 8 }}>
              <button type="button" onClick={a.onEcrire} style={btnEtape()} title="Message libre : e-mail ou SMS, avec les modèles">✉ Écrire</button>
              <button type="button" onClick={a.onRenvoyer} disabled={busy} style={btnEtape()} title="L’e-mail de cette étape (aperçu : pièces jointes, liens, questionnaire, SMS)">↻ E-mail de l’étape</button>
              <button type="button" onClick={a.onRdv} style={btnEtape()}>📅 Rendez-vous</button>
            </div>
          </div>
        </div>
      )}

      {forms.length > 0 && (
        <div style={carteEtape}>
          <div style={{ ...surtitreEtape, marginBottom: 6 }}>Questionnaires</div>
          {forms.map((q, k) => {
            const cle = `${q.formId ?? k}|${q.nom}`
            const ouvert = !!ouvertes[cle]
            return (
              <div key={cle} style={{ borderTop: k ? `1px solid ${LIGNE}` : 'none', padding: '7px 0' }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                  <span style={{ flex: '1 1 160px', minWidth: 0, fontSize: 13 }}>{q.nom}</span>
                  <span style={{ width: 120, flex: '0 0 auto', textAlign: 'center', fontSize: 11.5, borderRadius: 6, padding: '2px 0', background: q.attendu ? '#F6E7CE' : '#E3EFE6', color: q.attendu ? '#7A5207' : '#3f7a52' }}>
                    {q.attendu ? 'en attente' : `✓ ${q.quand ?? 'rempli'}`}</span>
                  {q.attendu && q.formId != null && a.onRenvoyerForm && <button type="button" onClick={() => a.onRenvoyerForm!(q.formId!, q.nom)} style={btnEtape()} title="Son lien nominatif, par e-mail et SMS">↻ Renvoyer</button>}
                  {q.attendu && q.formId != null && <button type="button" onClick={() => a.onRemplir(q.formId!)} style={btnEtape()}>📞 Remplir avec lui</button>}
                  {!q.attendu && <button type="button" onClick={() => { setOuvertes((o) => ({ ...o, [cle]: !ouvert })); if (!ouvert) a.onQuestionnairesLus?.() }} style={btnEtape()}>{ouvert ? 'Masquer' : 'Voir les réponses'}</button>}
                </div>
                {ouvert && q.detail && (
                  <div style={{ display: 'grid', gridTemplateColumns: 'minmax(140px, 38%) 1fr', gap: '4px 12px', marginTop: 8, fontSize: 12.5 }}>
                    {q.detail.flatMap((r, n) => [<span key={'l' + n} style={{ color: MUT }}>{r.label}</span>, <span key={'v' + n} style={{ overflowWrap: 'anywhere', whiteSpace: 'pre-wrap' }}>{r.value || '—'}</span>])}
                  </div>
                )}
              </div>
            )
          })}
        </div>
      )}

      {((a.cases ?? []).length > 0 || a.delai) && (
        <CarteACocher key={c.name + '|' + i} cases={a.cases ?? []} onCase={c.closed ? undefined : a.onCase} delai={a.delai ?? null}
          no={i + 1} nom={st.name} busy={busy} onRdv={a.onRdv} onRenvoyer={a.onRenvoyer} onEcrire={a.onEcrire} onFranchises={a.onFranchises} />
      )}

      {(a.modeles ?? []).length > 0 && (
        <div style={carteEtape}>
          <div style={surtitreEtape}>Documents de l’étape</div>
          <BlocModeles modeles={a.modeles ?? []} onGenerer={a.onGenerer} busy={busy} />
          {a.generes && <div style={{ marginTop: 10 }}>{a.generes}</div>}
        </div>
      )}

      <div style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap', borderTop: `1px solid ${LIGNE}`, paddingTop: 14 }}>
        {c.closed ? (
          <>
            <span style={{ fontSize: 12.5, color: ACCENT, flex: '1 1 200px' }}>⛔ Parcours arrêté{c.closureReason ? ` — ${c.closureReason}` : ''}</span>
            {a.onRouvrir && <button type="button" onClick={a.onRouvrir} disabled={busy} style={btnEtape(true, !busy)}>↺ Rouvrir le parcours</button>}
          </>
        ) : (
          <>
            {a.onRamener && ici > 0 && i === ici && (
              <button type="button" onClick={() => a.onRamener!(ici - 1)} disabled={busy} style={btnEtape()} title="Rien n’est envoyé au candidat">↩ Étape précédente</button>
            )}
            {i < ici && a.onRamener && (
              <button type="button" onClick={() => a.onRamener!(i)} disabled={busy} style={btnEtape()} title="Rien n’est envoyé au candidat">↩ Ramener le dossier à cette étape</button>
            )}
            {enCours && gs && (gs.ouvrir
              ? <button type="button" onClick={a.suivi!.onOuvrir} style={btnEtape(true)}>{gs.libelle}</button>
              : <button type="button" onClick={() => a.suivi!.onEnvoyer(gs.valider)} disabled={busy || a.suivi!.enCours || (gs.valider && !!bloque)}
                  title={(gs.valider && bloque) || 'Le contrat est signé : le dossier passe au Suivi franchisé du cockpit (rien n’est envoyé au candidat)'}
                  style={btnEtape(true, !busy && !a.suivi!.enCours && !(gs.valider && bloque))}>{gs.libelle}</button>)}
            {enCours && gs?.message && <span style={{ fontSize: 12, color: a.suivi?.erreur ? ACCENT : MUT, flex: '1 1 160px', minWidth: 0 }}>{gs.message}</span>}
            {enCours && !gs && (suivante ? (
              <button type="button" onClick={valider} disabled={busy || !!bloque} title={bloque || undefined} style={btnEtape(true, !busy && !bloque)}>
                {finale && !bloque ? finale.libelle : `✓ Valider l’étape ${ici + 1} → ${suivante.name}`}</button>
            ) : (
              <button type="button" onClick={a.onCloturer} disabled={busy || !a.onCloturer || !!bloque} title={bloque || undefined}
                style={{ ...btnEtape(true, !busy && !bloque), background: bloque ? '#B8B2A8' : VERT }}>🏁 Clôturer — parcours abouti</button>
            ))}
            {i > ici && <span style={{ fontSize: 12, color: MUT }}>Étape à venir : le dossier est à l’étape {ici + 1} · {stages[ici]?.name}</span>}
            {enCours && bloque && (!gs || gs.valider) && !gs?.message && <span style={{ fontSize: 12, color: AMBRE, flex: '1 1 160px', minWidth: 0 }}>{bloque}</span>}
            <span style={{ flex: '1 1 auto' }} />
            {a.retenir && !a.retenir.deja && <button type="button" onClick={a.retenir.onRetenir} disabled={busy} style={{ ...btnEtape(), color: VERT }}>★ Retenir</button>}
            <button type="button" onClick={a.onStop} disabled={busy} style={{ ...btnEtape(), color: ACCENT, borderColor: 'rgba(141,29,44,.32)' }}>⛔ Arrêter le parcours</button>
          </>
        )}
      </div>
    </div>
  )
}
