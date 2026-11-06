/**
 * Légal → Documents de la marque : le registre des pièces que le réseau doit
 * tenir à jour (certificats de marque, extrait BCE, bilans, assurances,
 * RGPD…), chacune avec son fichier, sa date, son expiration et un rappel N
 * jours avant. État DÉDUIT : à déposer · ✗ expiré · ⚠ expire bientôt · ✓ à
 * jour (pastille du menu = expirés + à renouveler). « Annexe du DIP » : le
 * fichier devient la pièce jointe de l'annexe choisie (2 certificats, 3 état
 * du marché, 5 bilans…) et la suit à chaque nouvelle version déposée.
 * « Annexe du contrat » : de la même façon, le fichier devient l'annexe N du
 * contrat de franchise (pièce jointe du modèle, « Annexe N — <document> »).
 */
import { useEffect, useRef, useState } from 'react'
import ModelesLegaux from './ModelesLegaux'
import type { Candidate, Stage } from './data'
import {
  lireLegalDocs, creerLegalDoc, majLegalDoc, retirerLegalDoc, deposerLegalDoc, joindreLegalDoc, detacherLegalDoc, urlLegalDoc, retirerLegalDocNl,
  type LegalDoc, type LegalDocs, type LegalCategorie, type LegalEtat, type DocTemplate,
} from './api'

const MUT = '#7A736A'
const SEC = '#5C5852'
const LIGNE = 'rgba(34,34,34,.1)'
const ACCENT = '#8D1D2C'

export const CATEGORIES_LEGAL: Record<LegalCategorie, string> = {
  marque: 'Marque', societe: 'Société', finances: 'Finances', marche: 'Marché', assurances: 'Assurances',
  rgpd: 'RGPD', contrats: 'Contrats types', autre: 'Autre',
}
const ETATS: Record<LegalEtat, { label: string; bg: string; fg: string }> = {
  a_deposer: { label: 'À déposer', bg: '#FBEBD9', fg: '#A4520F' },
  expire: { label: '✗ Expiré', bg: '#FBEAEA', fg: '#9B2C2C' },
  bientot: { label: '⚠ À renouveler', bg: '#FBEBD9', fg: '#A4520F' },
  ok: { label: '✓ À jour', bg: '#E3F1E6', fg: '#1A6629' },
}
const champ: React.CSSProperties = { width: '100%', boxSizing: 'border-box', border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '6px 9px', fontSize: 12.5, fontFamily: 'inherit', background: '#fff', color: '#1C1A17' }
const bouton: React.CSSProperties = { border: '0.5px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '4px 8px', fontSize: 11.5, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }
const court = (s: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s); return m ? `${m[3]}/${m[2]}/${m[1].slice(2)}` : '' }
type Filtre = 'tous' | 'renouveler' | 'a_deposer' | 'ok'

export type OngletRegistre = 'docs' | 'modeles'
export default function VueMarque({ onCompte, onglet = 'docs', onOnglet, templates = [], templatesLus = 'ok', onRelireModeles, layout, onOuvrir, onReglages, onConditions, stages, candidates, onModeles, integre }: {
  /** Dans Paramètres → Registre légal : le titre et les onglets sont ceux du sous-menu des Paramètres. */
  integre?: boolean
  /** Chaîne des contrats : étapes (déclencheurs), candidats (dossier simulé), relire les modèles après enregistrement. */
  stages?: Stage[]; candidates?: Candidate[]; onModeles?: () => void
  onCompte?: (n: number) => void
  /** « Documents de la marque » · « DIP et contrat » (#/registre-legal/dip-et-contrat). */
  onglet?: OngletRegistre
  onOnglet?: (o: OngletRegistre) => void
  templates?: DocTemplate[]
  /** Où en est la lecture des modèles (une lecture ratée n'est jamais « introuvables »). */
  templatesLus?: 'lecture' | 'ok' | 'echec'
  onRelireModeles?: () => void
  layout?: string
  onOuvrir?: (nom: string) => void
  onReglages?: () => void
  onConditions?: () => void
}) {
  const [d, setD] = useState<LegalDocs | null>(null)
  const [erreur, setErreur] = useState('')
  const [filtre, setFiltre] = useState<Filtre>('tous')
  const [edit, setEdit] = useState<Partial<LegalDoc> | null>(null)
  const [flash, setFlash] = useState<{ ok: boolean; t: string } | null>(null)
  const [occupe, setOccupe] = useState(0)
  const fichier = useRef<HTMLInputElement>(null)
  const pour = useRef<number>(0)
  // Le fichier déposé est la version française ou néerlandaise du document (registre bilingue).
  const pourLang = useRef<'fr' | 'nl'>('fr')
  // « ＋ PDF » : plusieurs fichiers pour la MÊME annexe du DIP (bilans de plusieurs exercices…) —
  // un document du registre par fichier, joint à la même annexe, dans l'ordre choisi.
  const plusieurs = useRef<HTMLInputElement>(null)
  const pourAjout = useRef<LegalDoc | null>(null)

  const poser = (x: LegalDocs | null, e = '') => { if (x) { setD(x); onCompte?.(x.aRenouveler) } setErreur(e) }
  useEffect(() => { void lireLegalDocs().then((r) => poser(r.d, r.erreur)) }, [])
  useEffect(() => { if (!flash) return; const t = window.setTimeout(() => setFlash(null), 5000); return () => window.clearTimeout(t) }, [flash])

  const docs = d?.docs ?? []
  const dans = (x: LegalDoc, f: Filtre) => f === 'tous' || (f === 'renouveler' ? x.etat === 'expire' || x.etat === 'bientot' : x.etat === f)
  const vues = docs.filter((x) => dans(x, filtre))
  const annexesPiece = (d?.annexes ?? []).filter((a) => a.piece)
  const annexeLabel = (code: string) => { const m = /dip-annexe-(\d+)/.exec(code); return m ? `Annexe ${m[1]}` : code }
  // UNE série d'annexes pour le DIP et le contrat : le numéro dit quelle annexe c'est ; ceux que le CRM produit sont grisés
  const serie = (d?.serie ?? []).filter((x) => x.n >= 1)
  const numerosContrat = serie.length ? serie : Array.from({ length: d?.contratMax ?? 30 }, (_, i) => ({ n: i + 1, nom: '', libre: true }))
  const libelleNo = (x: { n: number; nom: string; libre: boolean }, prise = false) =>
    `Annexe ${x.n}${prise ? ' · prise' : x.nom ? ' · ' + x.nom : ''}${x.libre ? '' : ' (CRM)'}`
  const contratNom = d?.contrat?.nom ?? 'Contrat de franchise'

  const deposer = async (f: File) => {
    const id = pour.current
    const lg = pourLang.current
    setOccupe(id)
    const r = await deposerLegalDoc(id, f, lg)
    setOccupe(0)
    if (!r.d) { setFlash({ ok: false, t: r.erreur }); return }
    poser(r.d)
    setFlash(r.d.avertissement ? { ok: false, t: `Fichier enregistré, mais la pièce jointe n’a pas suivi : ${r.d.avertissement}` } : { ok: true, t: `« ${f.name} » enregistré${lg === 'nl' ? ' comme version néerlandaise' : ''}.` })
  }
  const ajouterPdfs = async (files: File[]) => {
    const x = pourAjout.current
    if (!x || !files.length) return
    setOccupe(x.id)
    const base = x.nom.replace(/\s+—\s+.*$/, '').trim() || x.nom
    const ok: string[] = []; const ko: string[] = []
    for (const f of files) {
      const tige = f.name.replace(/\.[a-z0-9]+$/i, '')
      const an = /(?:19|20)\d{2}/.exec(tige)?.[0]
      const nom = `${base} — ${an ? `exercice ${an}` : tige}`.slice(0, 190)
      const c = await creerLegalDoc({ nom, categorie: x.categorie, annexe: x.annexe, rappelJours: x.rappelJours })
      if (!c.d || !c.d.id) { ko.push(`${f.name} (${c.erreur || 'non créé'})`); continue }
      poser(c.d)
      const r = await deposerLegalDoc(c.d.id, f, 'fr')
      if (!r.d) { ko.push(`${f.name} (${r.erreur})`); continue }
      poser(r.d); ok.push(f.name)
    }
    setOccupe(0)
    setFlash(ko.length
      ? { ok: false, t: `${ok.length ? `${ok.length} ajouté(s) ; ` : ''}non ajoutés : ${ko.join(', ')}` }
      : { ok: true, t: `${ok.length} fichier${ok.length > 1 ? 's' : ''} ajouté${ok.length > 1 ? 's' : ''} à l’${annexeLabel(x.annexe).toLowerCase()} du DIP.` })
  }
  const changerContrat = async (x: LegalDoc, n: number) => {
    const r = await majLegalDoc(x.id, { contratAnnexe: n || null })
    if (!r.d) { setFlash({ ok: false, t: r.erreur }); return }
    poser(r.d)
    if (r.d.avertissement) setFlash({ ok: false, t: r.d.avertissement })
    else if (n && x.taille) setFlash({ ok: true, t: `« ${x.nom} » est l’annexe ${n} du contrat.` })
    else if (n) setFlash({ ok: true, t: `Annexe ${n} du contrat — le fichier y sera joint dès son dépôt.` })
  }
  const changerAnnexe = async (x: LegalDoc, code: string) => {
    if (!code) {
      if (x.jointAuDip) { const r = await detacherLegalDoc(x.id); if (r.d) poser(r.d) }
      const r = await majLegalDoc(x.id, { annexe: '' }); if (r.d) poser(r.d)
      return
    }
    if (!x.taille) { const r = await majLegalDoc(x.id, { annexe: code }); if (r.d) poser(r.d); return }
    const r = await joindreLegalDoc(x.id, code)
    if (!r.d) { setFlash({ ok: false, t: r.erreur }); return }
    poser(r.d); setFlash({ ok: true, t: `« ${x.nom} » est joint à l’${annexeLabel(code).toLowerCase()} du DIP.` })
  }

  const chip = (k: Filtre, l: string, n: number) => (
    <button key={k} type="button" onClick={() => setFiltre(k)} aria-pressed={filtre === k}
      style={{ border: '0.5px solid transparent', background: filtre === k ? ACCENT : '#EDE7DE', color: filtre === k ? '#fff' : '#1C1A17', borderRadius: 8, padding: '4px 10px', fontSize: 12, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>
      {l} <span style={{ opacity: .75, marginLeft: 3 }}>{n}</span>
    </button>
  )
  let catPrec = ''
  return (
    <div>
      <input ref={fichier} type="file" accept=".pdf,.png,.jpg,.jpeg,.docx" style={{ display: 'none' }}
        onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) void deposer(f) }} />
      <input ref={plusieurs} type="file" multiple accept=".pdf,.png,.jpg,.jpeg" style={{ display: 'none' }}
        onChange={(e) => { const fs = Array.from(e.target.files ?? []); e.target.value = ''; void ajouterPdfs(fs) }} />
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 14, flexWrap: 'wrap' }}>
        {!integre && <h1 style={{ margin: 0, fontSize: 24, fontWeight: 400 }} title="Les documents de la marque à tenir à jour, le DIP et le contrat de franchise">Registre légal</h1>}
        {onglet === 'docs' && <span style={{ fontSize: 13, color: MUT }}>{docs.length}</span>}
        {onglet === 'docs' && <button type="button" onClick={() => setEdit({ categorie: 'autre', rappelJours: 30 })}
          style={{ marginLeft: 'auto', border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '7px 13px', fontSize: 13, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>＋ Document</button>}
      </div>
      <div style={{ display: integre ? 'none' : 'flex', gap: 6, marginBottom: 14 }}>
        {([['docs', 'Documents de la marque'], ['modeles', 'DIP et contrat']] as const).map(([k, l]) => (
          <button key={k} type="button" onClick={() => onOnglet?.(k)} aria-pressed={onglet === k}
            style={{ border: '0.5px solid transparent', background: onglet === k ? ACCENT : '#EDE7DE', color: onglet === k ? '#fff' : '#1C1A17', borderRadius: 8, padding: '7px 14px', fontSize: 13, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>{l}</button>
        ))}
      </div>
      {onglet === 'modeles' ? (
        <ModelesLegaux templates={templates} templatesLus={templatesLus} onRelireModeles={onRelireModeles} docsRegistre={docs} layout={layout}
          onOuvrir={(n) => onOuvrir?.(n)} onReglages={() => onReglages?.()} onConditions={() => onConditions?.()}
          stages={stages} candidates={candidates} onModeles={onModeles} />
      ) : <>
      {flash && <div style={{ fontSize: 12.5, fontWeight: 400, marginBottom: 10, color: flash.ok ? '#1A6629' : '#9B2C2C' }}>{flash.ok ? '✓ ' : '⚠ '}{flash.t}</div>}
      {erreur && <div style={{ fontSize: 13, color: '#9B2C2C', marginBottom: 10 }}>⚠ Le registre n'a pas pu être lu ({erreur}).</div>}
      <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginBottom: 12 }}>
        {chip('tous', 'Tous', docs.length)}
        {chip('renouveler', 'À renouveler', docs.filter((x) => dans(x, 'renouveler')).length)}
        {chip('a_deposer', 'À déposer', docs.filter((x) => x.etat === 'a_deposer').length)}
        {chip('ok', 'À jour', docs.filter((x) => x.etat === 'ok').length)}
      </div>
      {edit && !edit.id && <FormDoc init={edit} annexes={annexesPiece} numeros={d?.contrat ? numerosContrat : []} onAnnuler={() => setEdit(null)} onEnregistrer={async (x) => {
        const r = await creerLegalDoc(x); if (!r.d) return r.erreur
        poser(r.d); setEdit(null); setFlash({ ok: true, t: `« ${x.nom} » ajouté au registre — déposez son fichier.` }); return ''
      }} />}
      <div style={{ background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 12, overflow: 'hidden' }}>
        <div className="crm-lg-tete" style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '8px 14px', borderBottom: `1px solid ${LIGNE}`, fontSize: 10.5, fontWeight: 400, letterSpacing: '.06em', textTransform: 'uppercase', color: MUT }}>
          <span style={{ flex: '1 1 auto' }}>Document</span>
          <span style={{ width: 112, flex: '0 0 auto' }}>État</span>
          <span style={{ width: 80, flex: '0 0 auto' }} title="Date du document">Date</span>
          <span style={{ width: 84, flex: '0 0 auto' }}>Expire le</span>
          <span style={{ width: 166, flex: '0 0 auto' }} title="Le fichier devient la pièce jointe de cette annexe du DIP">Annexe du DIP</span>
          <span style={{ width: 166, flex: '0 0 auto' }} title={`Le fichier devient cette annexe du contrat (${contratNom}) et part avec lui`}>Annexe du contrat</span>
          <span style={{ width: 96, flex: '0 0 auto' }} title="La version néerlandaise du document : un candidat néerlandophone la reçoit, les autres la française">Version NL</span>
          <span style={{ width: 180, flex: '0 0 auto' }} />
        </div>
        {d === null && !erreur && <div style={{ padding: 16, fontSize: 13, color: MUT }}>Lecture du registre…</div>}
        {d !== null && vues.length === 0 && <div style={{ padding: 16, fontSize: 13, color: MUT }}>Aucun document.</div>}
        {vues.map((x) => {
          const sep = filtre === 'tous' && x.categorie !== catPrec
          catPrec = x.categorie
          const et = ETATS[x.etat]
          return (
            <div key={x.id}>
              {sep && <div style={{ padding: '9px 14px 5px', fontSize: 10.5, fontWeight: 400, letterSpacing: '.12em', textTransform: 'uppercase', color: MUT, background: '#FBF9F5', borderTop: `1px solid ${LIGNE}` }}>{CATEGORIES_LEGAL[x.categorie]}</div>}
              <div className="crm-lg-ligne" style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '9px 14px', borderTop: `1px solid ${LIGNE}`, fontSize: 12.5 }}>
                <span className="crm-lg-nom" style={{ flex: '1 1 auto', minWidth: 0 }}>
                  <span style={{ display: 'block', fontWeight: 400 }}>{x.nom}</span>
                  <span style={{ display: 'block', fontSize: 11.5, color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }} title={x.notes || undefined}>
                    {x.fichier ? `${x.fichier} · ${Math.max(1, Math.round(x.taille / 1024))} Ko · ${court(x.majLe)}${x.par ? ` · ${x.par}` : ''}` : 'aucun fichier'}
                  </span>
                </span>
                <span style={{ width: 112, flex: '0 0 auto', textAlign: 'center', fontSize: 10.5, fontWeight: 400, borderRadius: 6, padding: '3px 0', background: et.bg, color: et.fg }}
                  title={x.etat === 'bientot' ? `Expire le ${court(x.expireLe)} — rappel ${x.rappelJours} j avant` : undefined}>{et.label}</span>
                <span className="crm-lg-c" data-l="Date" style={{ width: 80, flex: '0 0 auto', color: x.dateDoc ? '#1C1A17' : '#B8B2A8' }}>{x.dateDoc ? court(x.dateDoc) : '—'}</span>
                <span className="crm-lg-c" data-l="Expire le" style={{ width: 84, flex: '0 0 auto', color: x.etat === 'expire' ? '#9B2C2C' : x.expireLe ? '#1C1A17' : '#B8B2A8', fontWeight: x.etat === 'expire' ? 400 : 400 }}>{x.expireLe ? court(x.expireLe) : '—'}</span>
                <span className="crm-lg-annexe" data-l="DIP" style={{ width: 166, flex: '0 0 auto', display: 'flex', alignItems: 'center', gap: 4 }}>
                  <select value={x.annexe} onChange={(e) => void changerAnnexe(x, e.target.value)} aria-label="Annexe du DIP"
                    title={x.annexeNom || 'Aucune annexe'}
                    style={{ ...champ, padding: '3px 4px', fontSize: 11.5, width: 110, flex: '0 0 auto' }}>
                    <option value="">—</option>
                    {annexesPiece.map((a) => <option key={a.code} value={a.code}>{annexeLabel(a.code)}</option>)}
                    {x.annexe && !annexesPiece.some((a) => a.code === x.annexe) && <option value={x.annexe}>{annexeLabel(x.annexe)}</option>}
                  </select>
                  <span style={{ width: 50, flex: '0 0 auto', display: 'flex' }}>
                    {x.jointAuDip && <span title={`Pièce jointe de ${x.annexeNom}`} style={{ fontSize: 10.5, fontWeight: 400, color: '#1A6629', background: '#E3F1E6', borderRadius: 6, padding: '3px 4px', whiteSpace: 'nowrap' }}>📎 joint</span>}
                    {x.annexe && !x.jointAuDip && x.taille > 0 && <button type="button" style={{ ...bouton, padding: '3px 5px' }} title={`Joindre à ${x.annexeNom}`} onClick={() => void changerAnnexe(x, x.annexe)}>📎</button>}
                  </span>
                </span>
                <span className="crm-lg-annexe" data-l="Contrat" style={{ width: 166, flex: '0 0 auto', display: 'flex', alignItems: 'center', gap: 4 }}>
                  <select value={x.contratAnnexe ?? 0} onChange={(e) => void changerContrat(x, Number(e.target.value))} aria-label="Annexe du contrat"
                    disabled={!d?.contrat} title={d?.contrat ? (x.contratAnnexe ? `Annexe ${x.contratAnnexe} — ${contratNom}` : 'Pas une annexe du contrat') : 'Le modèle du contrat de franchise est introuvable (Paramètres → Documents)'}
                    style={{ ...champ, padding: '3px 4px', fontSize: 11.5, width: 110, flex: '0 0 auto' }}>
                    <option value={0}>—</option>
                    {numerosContrat.map((s) => {
                      const autre = docs.find((y) => y.id !== x.id && y.contratAnnexe === s.n)
                      return <option key={s.n} value={s.n} disabled={!s.libre && x.contratAnnexe !== s.n}>{libelleNo(s, !!autre)}</option>
                    })}
                  </select>
                  <span style={{ width: 50, flex: '0 0 auto', display: 'flex' }}>
                    {x.jointAuContrat && <span title={`Annexe ${x.contratAnnexe} — ${contratNom}`} style={{ fontSize: 10.5, fontWeight: 400, color: '#1A6629', background: '#E3F1E6', borderRadius: 6, padding: '3px 4px', whiteSpace: 'nowrap' }}>📎 joint</span>}
                    {x.contratAnnexe && !x.jointAuContrat && x.taille > 0 && <button type="button" style={{ ...bouton, padding: '3px 5px' }} title={`Joindre au contrat comme annexe ${x.contratAnnexe}`} onClick={() => void changerContrat(x, x.contratAnnexe ?? 0)}>📎</button>}
                  </span>
                </span>
                <span className="crm-lg-annexe" data-l="NL" style={{ width: 96, flex: '0 0 auto', display: 'flex', alignItems: 'center', gap: 4 }}>
                  {x.tailleNl > 0
                    ? <>
                        <a href={urlLegalDoc(x.id, false, 'nl')} target="_blank" rel="noopener noreferrer" title={`${x.nomNl || x.nom} · ${x.fichierNl} · ${Math.max(1, Math.round(x.tailleNl / 1024))} Ko`}
                          style={{ fontSize: 10.5, fontWeight: 400, color: '#1A6629', background: '#E3F1E6', borderRadius: 6, padding: '3px 6px', whiteSpace: 'nowrap', textDecoration: 'none' }}>✓ NL</a>
                        <button type="button" style={{ ...bouton, padding: '3px 5px' }} disabled={occupe === x.id} title="Déposer une nouvelle version néerlandaise" onClick={() => { pour.current = x.id; pourLang.current = 'nl'; fichier.current?.click() }}>⬆</button>
                        <button type="button" style={{ ...bouton, padding: '3px 5px', color: '#9B2C2C' }} title="Retirer la version néerlandaise (la française part à tous)"
                          onClick={async () => { if (!window.confirm(`Retirer la version néerlandaise de « ${x.nom} » ?`)) return; const r = await retirerLegalDocNl(x.id); if (r.d) poser(r.d); else setFlash({ ok: false, t: r.erreur }) }}>✕</button>
                      </>
                    : <button type="button" style={{ ...bouton, color: x.taille ? '#A4520F' : '#1C1A17' }} disabled={occupe === x.id}
                        title={x.taille ? 'Pas de version néerlandaise : un candidat néerlandophone reçoit la française. Déposer la version NL' : 'Déposer la version néerlandaise'}
                        onClick={() => { pour.current = x.id; pourLang.current = 'nl'; fichier.current?.click() }}>⬆ NL</button>}
                </span>
                <span className="crm-lg-actions" style={{ width: 180, flex: '0 0 auto', display: 'flex', gap: 4, justifyContent: 'flex-end' }}>
                  {x.annexe && x.taille > 0 && <button type="button" style={bouton} disabled={occupe === x.id}
                    title={`Ajouter d’autres fichiers à l’${annexeLabel(x.annexe).toLowerCase()} du DIP (plusieurs exercices…) : un document de plus dans le registre par fichier`}
                    onClick={() => { pourAjout.current = x; plusieurs.current?.click() }}>＋ PDF</button>}
                  <button type="button" style={bouton} disabled={occupe === x.id} onClick={() => { pour.current = x.id; pourLang.current = 'fr'; fichier.current?.click() }}
                    title={x.fichier ? 'Déposer une nouvelle version' : 'Déposer le fichier'}>{occupe === x.id ? '…' : x.fichier ? '⬆ Remplacer' : '⬆ Déposer'}</button>
                  {x.fichier && <a href={urlLegalDoc(x.id)} target="_blank" rel="noopener noreferrer" style={{ ...bouton, textDecoration: 'none' }} title="Ouvrir">👁</a>}
                  <button type="button" style={bouton} title="Modifier" onClick={() => setEdit(edit?.id === x.id ? null : x)}>✎</button>
                </span>
              </div>
              {edit?.id === x.id && (
                <div style={{ padding: '0 14px 12px' }}>
                  <FormDoc init={edit} annexes={annexesPiece} onAnnuler={() => setEdit(null)}
                    onRetirer={async () => {
                      const pieces = [x.jointAuDip ? 'du DIP' : '', x.jointAuContrat ? 'du contrat' : ''].filter(Boolean).join(' et ')
                      if (!window.confirm(`Retirer « ${x.nom} » du registre${pieces ? ` (et sa pièce jointe ${pieces})` : ''} ?`)) return
                      const r = await retirerLegalDoc(x.id); if (r.d) { poser(r.d); setEdit(null) }
                    }}
                    onEnregistrer={async (v) => {
                      const r = await majLegalDoc(x.id, { nom: v.nom, nomNl: v.nomNl ?? '', categorie: v.categorie, dateDoc: v.dateDoc ?? '', expireLe: v.expireLe ?? '', rappelJours: v.rappelJours, notes: v.notes ?? '' })
                      if (!r.d) return r.erreur
                      poser(r.d); setEdit(null); return ''
                    }} />
                </div>
              )}
            </div>
          )
        })}
      </div>
      </>}
    </div>
  )
}

function FormDoc({ init, annexes, numeros = [], onEnregistrer, onAnnuler, onRetirer }: {
  init: Partial<LegalDoc>; annexes: { code: string; nom: string }[]; numeros?: { n: number; nom: string; libre: boolean }[]
  onEnregistrer: (d: Partial<LegalDoc>) => Promise<string>; onAnnuler: () => void; onRetirer?: () => void
}) {
  const [v, setV] = useState<Partial<LegalDoc>>(init)
  const [err, setErr] = useState('')
  const set = (p: Partial<LegalDoc>) => setV((x) => ({ ...x, ...p }))
  const lab = (t: string, titre?: string) => <span style={{ display: 'block', fontSize: 11.5, color: SEC, fontWeight: 400, marginBottom: 3 }} title={titre}>{t}</span>
  return (
    <div style={{ background: '#FBF9F5', borderRadius: 12, padding: 12, marginBottom: 12, display: 'grid', gap: 10 }}>
      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
        <label style={{ flex: '2 1 260px' }}>{lab('Nom')}<input value={v.nom ?? ''} onChange={(e) => set({ nom: e.target.value })} style={champ} placeholder="Attestation d’assurance…" /></label>
        <label style={{ flex: '2 1 220px' }}>{lab('Nom en néerlandais', 'Le nom de la version néerlandaise jointe aux documents d’un candidat néerlandophone')}<input lang="nl" value={v.nomNl ?? ''} onChange={(e) => set({ nomNl: e.target.value })} style={champ} placeholder={v.nom || 'Verzekeringsattest…'} /></label>
        <label style={{ flex: '1 1 150px' }}>{lab('Catégorie')}
          <select value={v.categorie ?? 'autre'} onChange={(e) => set({ categorie: e.target.value as LegalCategorie })} style={champ}>
            {(Object.keys(CATEGORIES_LEGAL) as LegalCategorie[]).map((k) => <option key={k} value={k}>{CATEGORIES_LEGAL[k]}</option>)}
          </select>
        </label>
        {!init.id && (
          <label style={{ flex: '1 1 150px' }}>{lab('Annexe du DIP', 'Le fichier deviendra la pièce jointe de cette annexe')}
            <select value={v.annexe ?? ''} onChange={(e) => set({ annexe: e.target.value })} style={champ}>
              <option value="">—</option>
              {annexes.map((a) => <option key={a.code} value={a.code}>{a.nom}</option>)}
            </select>
          </label>
        )}
        {!init.id && numeros.length > 0 && (
          <label style={{ flex: '1 1 130px' }}>{lab('Annexe du contrat', 'Le fichier deviendra cette annexe du contrat de franchise')}
            <select value={v.contratAnnexe ?? 0} onChange={(e) => set({ contratAnnexe: Number(e.target.value) || null })} style={champ}>
              <option value={0}>—</option>
              {numeros.map((s) => <option key={s.n} value={s.n} disabled={!s.libre}>{`Annexe ${s.n}${s.nom ? ' · ' + s.nom : ''}${s.libre ? '' : ' (CRM)'}`}</option>)}
            </select>
          </label>
        )}
      </div>
      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
        <label style={{ flex: '1 1 140px' }}>{lab('Date du document')}<input type="date" value={v.dateDoc ?? ''} onChange={(e) => set({ dateDoc: e.target.value })} style={champ} /></label>
        <label style={{ flex: '1 1 140px' }}>{lab('Expire le')}<input type="date" value={v.expireLe ?? ''} onChange={(e) => set({ expireLe: e.target.value })} style={champ} /></label>
        <label style={{ flex: '0 1 150px' }}>{lab('Rappel (jours avant)', 'Le document passe « À renouveler » ce nombre de jours avant son expiration')}
          <input type="number" min={0} max={365} value={v.rappelJours ?? 30} onChange={(e) => set({ rappelJours: Number(e.target.value) || 0 })} style={champ} /></label>
      </div>
      <label style={{ display: 'block' }}>{lab('Notes')}<textarea value={v.notes ?? ''} onChange={(e) => set({ notes: e.target.value })} rows={2} style={{ ...champ, resize: 'vertical' }} /></label>
      {err && <div style={{ fontSize: 12.5, color: '#9B2C2C' }}>⚠ {err}</div>}
      <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
        {onRetirer && <button type="button" onClick={onRetirer} style={{ ...bouton, padding: '6px 11px', fontSize: 12.5, color: '#9B2C2C' }}>Retirer du registre</button>}
        <span style={{ flex: 1 }} />
        <button type="button" onClick={onAnnuler} style={{ ...bouton, padding: '6px 11px', fontSize: 12.5 }}>Annuler</button>
        <button type="button" disabled={!String(v.nom ?? '').trim()} title={!String(v.nom ?? '').trim() ? 'Le nom est requis' : undefined}
          style={{ ...bouton, padding: '6px 11px', fontSize: 12.5, background: ACCENT, color: '#fff', opacity: String(v.nom ?? '').trim() ? 1 : .5 }}
          onClick={async () => { setErr(''); const e = await onEnregistrer(v); if (e) setErr(e) }}>{init.id ? 'Enregistrer' : 'Ajouter'}</button>
      </div>
    </div>
  )
}
