/**
 * Newsletters → « Destinataires » : la liste de diffusion, en tableau (client,
 * oct. 2026 : « je dois pouvoir choisir l'entièreté des leads reçus, avec un
 * toggle envoyer / ne pas envoyer ou carrément effacer de la liste, avec aussi
 * une vue avec les candidats désabonnés — sous forme de tableau »).
 *
 * Une ligne par ADRESSE (deux fiches au même e-mail = une personne), tous les
 * leads reçus, dossiers arrêtés compris. Le choix de l'équipe vit sur la fiche
 * (`crm_candidates.nl_choix`, serveur seul, `POST /nl/liste`) : reçoit · ne
 * reçoit pas · retiré de la liste. Il vaut pour TOUTES les newsletters : l'envoi
 * l'écarte et le nomme. Le désabonnement (`nl_stop`) est celui du candidat :
 * on le montre, on ne le défait pas.
 */
import { useMemo, useState } from 'react'
import { arriveeDossier, clamp, type Candidate } from './data'

const ACCENT = '#8D1D2C'
const MUT = '#86868B'
const PALE = '#AEAEB2'
const LIGNE = 'rgba(60,60,67,.09)'
const VERT = '#1A6629'

export type NlChoix = '' | 'non' | 'retire'
type Etat = 'recoit' | 'non' | 'retire' | 'desabonne' | 'sans_email'
type Vue = 'tous' | 'recoit' | 'non' | 'desabonne' | 'retire'
type Ligne = { cle: string; email: string; c: Candidate; etat: Etat; arrivee: number }

const VUES: { k: Vue; label: string }[] = [
  { k: 'tous', label: 'Tous' },
  { k: 'recoit', label: 'Reçoivent' },
  { k: 'non', label: 'Ne reçoivent pas' },
  { k: 'desabonne', label: 'Désabonnés' },
  { k: 'retire', label: 'Retirés de la liste' },
]
const ETATS: Record<Etat, { label: string; fond: string; fg: string }> = {
  recoit: { label: 'Reçoit', fond: '#E3F1E5', fg: VERT },
  non: { label: 'Ne reçoit pas', fond: '#FFF4E0', fg: '#9A5B00' },
  retire: { label: 'Retiré', fond: '#F2F2F7', fg: MUT },
  desabonne: { label: 'Désabonné', fond: '#F8E5E5', fg: '#9B2C2C' },
  sans_email: { label: 'Sans e-mail', fond: '#FBF6EC', fg: '#8A6215' },
}
const jjmmaa = (ms: number) => Number.isFinite(ms) && ms > 0 ? new Date(ms).toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit', year: '2-digit' }) : ''

export default function NlListe({ candidats, lieuLabel, N, onChoix }: {
  candidats: Candidate[]
  lieuLabel: (c: Candidate) => string
  N: number
  /** Enregistre le choix pour ces adresses ; false = échec (dit par l'appelant). */
  onChoix: (emails: string[], choix: NlChoix) => Promise<boolean>
}) {
  const [vue, setVue] = useState<Vue>('tous')
  const [cherche, setCherche] = useState('')
  const [lieu, setLieu] = useState('')
  const [sel, setSel] = useState<Set<string>>(new Set())
  const [busy, setBusy] = useState(false)

  // Une ligne par adresse : la fiche ouverte d'abord (sinon la première).
  const lignes = useMemo((): Ligne[] => {
    const parCle = new Map<string, Candidate[]>()
    for (const c of candidats) {
      const e = (c.email ?? '').trim().toLowerCase()
      const k = e || 'nom:' + c.name
      parCle.set(k, [...(parCle.get(k) ?? []), c])
    }
    const out: Ligne[] = []
    for (const [cle, cs] of parCle) {
      const c = cs.find((x) => !x.closed) ?? cs[0]
      const email = cle.startsWith('nom:') ? '' : cle
      const stop = cs.some((x) => x.nlStop)
      const choix = cs.find((x) => x.nlChoix)?.nlChoix ?? ''
      const etat: Etat = !email ? 'sans_email' : stop ? 'desabonne' : choix === 'retire' ? 'retire' : choix === 'non' ? 'non' : 'recoit'
      out.push({ cle, email, c, etat, arrivee: Math.max(...cs.map((x) => arriveeDossier(x) || 0)) })
    }
    return out.sort((a, b) => b.arrivee - a.arrivee || a.c.name.localeCompare(b.c.name, 'fr'))
  }, [candidats])

  const dansVue = (l: Ligne, v: Vue) => v === 'tous' ? l.etat !== 'retire' : l.etat === v
  const compte = (v: Vue) => lignes.filter((l) => dansVue(l, v)).length
  const lieux = useMemo(() => Array.from(new Set(lignes.map((l) => lieuLabel(l.c)))).sort((a, b) => a.localeCompare(b, 'fr')), [lignes])
  const q = cherche.trim().toLowerCase()
  const affichees = lignes.filter((l) => dansVue(l, vue)
    && (!lieu || lieuLabel(l.c) === lieu)
    && (!q || l.c.name.toLowerCase().includes(q) || l.email.includes(q) || lieuLabel(l.c).toLowerCase().includes(q)))
  // Seules les adresses dont l'équipe décide se cochent (un désabonné a décidé seul).
  const choisissable = (l: Ligne) => l.etat !== 'sans_email' && l.etat !== 'desabonne'
  const cochables = affichees.filter(choisissable)
  const coches = cochables.filter((l) => sel.has(l.cle))
  const tout = cochables.length > 0 && coches.length === cochables.length

  const appliquer = async (emails: string[], choix: NlChoix) => {
    if (!emails.length || busy) return
    if (choix === 'retire' && emails.length > 1 && !window.confirm(`Retirer ${emails.length} adresses de la liste ? Elles ne recevront plus aucune newsletter (vue « Retirés de la liste » pour les remettre).`)) return
    setBusy(true)
    const ok = await onChoix(emails, choix)
    setBusy(false)
    if (ok) setSel(new Set())
  }

  const col = (w: number): React.CSSProperties => ({ width: w, flex: '0 0 auto', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' })
  const puce = (on: boolean): React.CSSProperties => ({ border: `1px solid ${on ? '#1D1D1F' : 'rgba(60,60,67,.16)'}`, background: on ? '#1D1D1F' : '#fff', color: on ? '#fff' : '#5A5A5F', borderRadius: 8, padding: '5px 11px', fontSize: 12.5, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', display: 'inline-flex', alignItems: 'center', gap: 6 })
  const seg = (on: boolean, couleur: string): React.CSSProperties => ({ border: 'none', background: on ? couleur : '#fff', color: on ? '#fff' : '#5A5A5F', padding: '4px 0', width: 94, fontSize: 11.5, fontWeight: 600, cursor: on || busy ? 'default' : 'pointer', fontFamily: 'inherit' })
  const action = (couleur: string, plein = true): React.CSSProperties => ({ border: plein ? 'none' : `1px solid ${couleur}`, background: plein ? couleur : '#fff', color: plein ? '#fff' : couleur, borderRadius: 8, padding: '6px 12px', fontSize: 12, fontWeight: 600, cursor: busy ? 'wait' : 'pointer', fontFamily: 'inherit' })
  const champ: React.CSSProperties = { border: '1px solid rgba(60,60,67,.16)', borderRadius: 8, padding: '7px 10px', fontSize: 12.5, fontFamily: 'inherit', background: '#fff', color: '#1D1D1F' }

  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap', marginBottom: 12 }}>
        {VUES.map((v) => (
          <button key={v.k} type="button" onClick={() => { setVue(v.k); setSel(new Set()) }} style={puce(vue === v.k)}>
            {v.label}<span style={{ fontSize: 11, fontWeight: 600, opacity: vue === v.k ? 0.85 : 0.6 }}>{compte(v.k)}</span>
          </button>
        ))}
        <span style={{ marginLeft: 'auto', display: 'inline-flex', gap: 8, flexWrap: 'wrap' }}>
          <select value={lieu} onChange={(e) => setLieu(e.target.value)} aria-label="Lieu" style={{ ...champ, maxWidth: 220 }}>
            <option value="">📍 Tous les lieux</option>
            {lieux.map((x) => <option key={x} value={x}>{x}</option>)}
          </select>
          <input value={cherche} onChange={(e) => setCherche(e.target.value)} placeholder="🔍 Nom, e-mail, lieu…" style={{ ...champ, width: 220 }} />
        </span>
      </div>

      {coches.length > 0 && (
        <div role="status" style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap', background: '#F5F5F7', border: `1px solid ${LIGNE}`, borderRadius: 10, padding: '8px 12px', marginBottom: 10, fontSize: 12.5 }}>
          <b>{coches.length} sélectionné{coches.length > 1 ? 's' : ''}</b>
          <span style={{ marginLeft: 'auto', display: 'inline-flex', gap: 8, flexWrap: 'wrap' }}>
            {vue === 'retire'
              ? <button type="button" disabled={busy} onClick={() => void appliquer(coches.map((l) => l.email), '')} style={action(VERT)}>↺ Remettre dans la liste</button>
              : <>
                  <button type="button" disabled={busy} onClick={() => void appliquer(coches.map((l) => l.email), '')} style={action(VERT)}>Envoyer</button>
                  <button type="button" disabled={busy} onClick={() => void appliquer(coches.map((l) => l.email), 'non')} style={action('#9A5B00')}>Ne pas envoyer</button>
                  <button type="button" disabled={busy} onClick={() => void appliquer(coches.map((l) => l.email), 'retire')} style={action('#9B2C2C', false)}>🗑 Retirer de la liste</button>
                </>}
          </span>
        </div>
      )}

      <div style={{ overflowX: 'auto' }}>
        <div className="crm-nll-table" style={{ minWidth: 1130 }}>
          <div className="crm-nll-tete" style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '0 8px 8px', borderBottom: `1px solid ${LIGNE}`, fontSize: 10.5, fontWeight: 600, letterSpacing: '.08em', textTransform: 'uppercase', color: PALE }}>
            <span style={col(22)}>
              <input type="checkbox" checked={tout} disabled={!cochables.length} aria-label="Tout sélectionner"
                onChange={() => setSel(tout ? new Set() : new Set(cochables.map((l) => l.cle)))} />
            </span>
            <span style={{ flex: '1 1 auto', minWidth: 140 }}>Nom</span>
            <span className="crm-nll-x" style={col(230)}>E-mail</span>
            <span className="crm-nll-x" style={col(170)}>Lieu</span>
            <span className="crm-nll-x" style={col(58)}>Étape</span>
            <span className="crm-nll-x" style={col(58)}>Langue</span>
            <span className="crm-nll-x" style={col(70)}>Arrivé</span>
            <span className="crm-nll-x" style={col(150)}>État</span>
            <span className="crm-nll-x" style={{ ...col(192), textAlign: 'center' }}>Newsletters</span>
            <span className="crm-nll-x" style={col(30)} />
          </div>
          {affichees.length === 0 && <div style={{ padding: '18px 8px', fontSize: 13, color: PALE }}>{q || lieu ? 'Personne ne correspond.' : vue === 'desabonne' ? 'Personne ne s’est désabonné.' : vue === 'retire' ? 'Personne n’a été retiré de la liste.' : 'Personne ici.'}</div>}
          {affichees.map((l) => {
            const e = ETATS[l.etat]
            const arrete = !!l.c.closed
            const libre = choisissable(l)
            return (
              <div key={l.cle} className="crm-nll-ligne" style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '7px 8px', borderBottom: `1px solid ${LIGNE}`, fontSize: 13, background: sel.has(l.cle) ? '#F8F8FA' : 'transparent' }}>
                <span style={col(22)}>
                  {libre && <input type="checkbox" checked={sel.has(l.cle)} aria-label={`Sélectionner ${l.c.name}`}
                    onChange={() => setSel((s) => { const n = new Set(s); if (n.has(l.cle)) n.delete(l.cle); else n.add(l.cle); return n })} />}
                </span>
                <span className="crm-nll-nom" style={{ flex: '1 1 auto', minWidth: 140, fontWeight: 600, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', color: l.etat === 'retire' ? MUT : '#1D1D1F' }}>{l.c.name}</span>
                <span className="crm-nll-mail" style={{ ...col(230), fontSize: 12.5, color: l.email ? '#3A3A3C' : PALE }} title={l.email}>{l.email || '—'}</span>
                <span className="crm-nll-info crm-nll-lieu" style={{ ...col(170), fontSize: 12.5, color: '#5A5A5F' }} title={lieuLabel(l.c)}>{lieuLabel(l.c)}</span>
                <span className="crm-nll-info" style={{ ...col(58), fontSize: 11.5, fontWeight: 600, color: arrete ? PALE : '#5A5A5F' }} title={arrete ? `Dossier arrêté${l.c.closureReason ? ` — ${l.c.closureReason}` : ''}` : undefined}>
                  {arrete ? 'arrêté' : `${clamp(l.c.stageIdx, N) + 1}/${N}`}
                </span>
                <span className="crm-nll-info" style={{ ...col(58), fontSize: 11, fontWeight: 600, color: MUT }}>{(l.c.lang || 'fr').toUpperCase()}</span>
                <span className="crm-nll-info" style={{ ...col(70), fontSize: 12, color: MUT }}>{jjmmaa(l.arrivee)}</span>
                <span className="crm-nll-etat" style={col(150)}>
                  <span style={{ display: 'inline-block', width: 140, textAlign: 'center', fontSize: 11, fontWeight: 600, background: e.fond, color: e.fg, borderRadius: 5, padding: '3px 0' }}
                    title={l.etat === 'desabonne' ? 'S’est désabonné lui-même (lien au pied d’une newsletter) : on ne le réinscrit pas.' : undefined}>
                    {l.etat === 'desabonne' && l.c.nlStopAt ? `Désabonné le ${jjmmaa(new Date(l.c.nlStopAt.replace(' ', 'T')).getTime())}` : e.label}
                  </span>
                </span>
                <span className="crm-nll-bascule" style={{ ...col(192), textAlign: 'center' }}>
                  {libre && l.etat !== 'retire' && (
                    <span style={{ display: 'inline-flex', border: '1px solid rgba(60,60,67,.16)', borderRadius: 8, overflow: 'hidden' }}>
                      <button type="button" disabled={busy} onClick={() => l.etat !== 'recoit' && void appliquer([l.email], '')} style={seg(l.etat === 'recoit', VERT)}>Envoyer</button>
                      <button type="button" disabled={busy} onClick={() => l.etat !== 'non' && void appliquer([l.email], 'non')} style={{ ...seg(l.etat === 'non', '#9A5B00'), borderLeft: '1px solid rgba(60,60,67,.12)' }}>Ne pas envoyer</button>
                    </span>
                  )}
                  {l.etat === 'retire' && (
                    <button type="button" disabled={busy} onClick={() => void appliquer([l.email], '')} style={action(VERT, false)}>↺ Remettre</button>
                  )}
                </span>
                <span className="crm-nll-sup" style={{ ...col(30), textAlign: 'center' }}>
                  {libre && l.etat !== 'retire' && (
                    <button type="button" disabled={busy} onClick={() => void appliquer([l.email], 'retire')} aria-label={`Retirer ${l.c.name} de la liste`} title="Retirer de la liste : ne reçoit plus aucune newsletter (vue « Retirés de la liste » pour le remettre)"
                      style={{ border: 'none', background: 'none', color: '#9B2C2C', fontSize: 14, cursor: 'pointer', padding: 0 }}>🗑</button>
                  )}
                </span>
              </div>
            )
          })}
        </div>
      </div>
    </div>
  )
}
