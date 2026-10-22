import { useEffect, useMemo, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { apercuAccuse, envoyerPremierMail, urlPiece, type ApercuAccuse as Apercu, type PremierMailEnvoi } from './api'
import { importeEnSilence, type Candidate } from './data'
import ApercuQuestionnaire from './ApercuQuestionnaire'
import type { Lang } from './langue'

/**
 * Envoi groupé du PREMIER e-mail (« Dossier reçu ») aux dossiers qui n'ont
 * jamais rien reçu — client, oct. 2026 : « je ne sais pas qui a reçu le
 * premier et qui ne l'a pas reçu » (maquette B, avec l'envoi groupé de A).
 * Surtout les leads Facebook importés en silence : aucun accusé n'est parti.
 *
 * Aperçu d'abord : l'e-mail de CHAQUE candidat, tel qu'il partira — composé
 * par l'API de la page franchise, la fonction de l'accusé automatique
 * (fl_premier_mail → fl_accuse_composer) : sa langue, ses annexes, le lien
 * nominatif de son questionnaire. Pas de français en silence : une langue sans
 * traduction est décochée et NOMMÉE. Chaque envoi rejoint le fil du candidat,
 * au nom du consultant. Par lots de cinq.
 *
 * À droite (client, oct. 2026 : « rajouter à droite un visualiseur de pièces
 * jointes et un visualiseur de questionnaire, dans la bonne langue ») : ce que
 * le candidat OUVRIRA — chaque pièce jointe telle qu'elle part (le serveur a
 * déjà choisi celles de sa langue, `tr_annexes_langue`) et le questionnaire
 * dont l'e-mail porte le lien (`formId` de l'aperçu), dans sa langue
 * (`ApercuQuestionnaire`).
 */
const ACCENT = '#8D1D2C'
const MUT = '#8A847C'
const LIGNE = 'rgba(35,34,32,.1)'
const LOT = 5
const NOM_LANGUE: Record<string, string> = { fr: 'français', nl: 'néerlandais', en: 'anglais' }
const ko = (n: number) => n >= 1024 * 1024 ? (n / 1024 / 1024).toFixed(1).replace('.', ',') + ' Mo' : Math.max(1, Math.round(n / 1024)) + ' Ko'
const cle = (c: Candidate) => (c.email ?? '').trim().toLowerCase()

const RESULTAT: Record<PremierMailEnvoi['statut'], { label: string; bg: string; fg: string }> = {
  envoye: { label: '✓ Envoyé', bg: '#E7F2EA', fg: '#1A6629' },
  echec: { label: '✗ Échec', bg: '#FBEEEF', fg: '#9B2C2C' },
  deja: { label: 'Déjà parti', bg: '#F1ECE4', fg: '#5C5950' },
  non_traduit: { label: 'Pas traduit', bg: '#FBF1DE', fg: '#8A5A12' },
  arrete: { label: 'Arrêté', bg: '#F1ECE4', fg: '#5C5950' },
  introuvable: { label: 'Introuvable', bg: '#F1ECE4', fg: '#5C5950' },
  sans_smtp: { label: 'Non connecté', bg: '#FBEEEF', fg: '#9B2C2C' },
  adresse_invalide: { label: 'Adresse invalide', bg: '#FBEEEF', fg: '#9B2C2C' },
}

export default function PremierMailGroupe({ fiches, onClose, onTermine }: {
  fiches: Candidate[]
  onClose: () => void
  /** Après l'envoi : les résultats, pour mettre la liste à jour. */
  onTermine: (resultats: PremierMailEnvoi[]) => void
}) {
  // La liste est figée à l'ouverture : elle ne doit pas fondre sous les yeux
  // pendant l'envoi (chaque e-mail parti fait sortir son dossier de « Rien reçu »).
  const [liste] = useState(() => fiches.filter((c) => cle(c)))
  const [coches, setCoches] = useState<Set<string>>(() => new Set(liste.map(cle)))
  const [vue, setVue] = useState<string>(() => (liste[0] ? cle(liste[0]) : ''))
  const [apercus, setApercus] = useState<Record<string, Apercu>>({})
  const [rendu, setRendu] = useState(true)
  // Volet de droite : `pj:<n>` (la n-ième pièce jointe) ou `q` (le questionnaire).
  const [onglet, setOnglet] = useState('pj:0')
  // Par langue : la traduction existe-t-elle ? (aperçu du premier candidat de cette langue)
  const [langues, setLangues] = useState<Record<string, Apercu | 'charge'>>({})
  const [envoi, setEnvoi] = useState<{ fait: number; total: number } | null>(null)
  const [resultats, setResultats] = useState<Record<string, PremierMailEnvoi>>({})
  const [erreur, setErreur] = useState('')
  const [cherche, setCherche] = useState('')
  const enCours = useRef(false)
  // Un aperçu n'est demandé qu'une fois par candidat (langue et lecture
  // peuvent le demander en même temps).
  const demandes = useRef(new Map<string, Promise<Apercu>>())
  const charger = (k: string): Promise<Apercu> => {
    let p = demandes.current.get(k)
    if (!p) {
      p = apercuAccuse('fr', k)
      demandes.current.set(k, p)
      p.then((r) => setApercus((a) => ({ ...a, [k]: r })))
    }
    return p
  }

  const langDe = (c: Candidate) => (c.lang || 'fr') as string
  const parLangue = useMemo(() => {
    const m = new Map<string, Candidate>()
    for (const c of liste) if (!m.has(langDe(c))) m.set(langDe(c), c)
    return m
  }, [liste])

  // Une langue sans traduction : ses candidats ne partiront pas (le serveur
  // le refuserait aussi) — décochés et nommés d'emblée, pas après l'envoi.
  useEffect(() => {
    let vivant = true
    for (const [lg, c] of parLangue) {
      if (langues[lg]) continue
      setLangues((l) => ({ ...l, [lg]: 'charge' }))
      charger(cle(c)).then((r) => {
        if (!vivant) return
        setLangues((l) => ({ ...l, [lg]: r }))
        if (r.ok && r.traduit === false && lg !== 'fr') {
          setCoches((s) => { const n = new Set(s); for (const x of liste) if (langDe(x) === lg) n.delete(cle(x)); return n })
        }
      })
    }
    return () => { vivant = false }
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [parLangue])
  const sansTraduction = (c: Candidate) => {
    const l = langues[langDe(c)]
    return langDe(c) !== 'fr' && l && l !== 'charge' && l.ok && l.traduit === false
  }

  // L'aperçu du candidat choisi, composé pour lui.
  useEffect(() => { if (vue) void charger(vue) }, [vue])

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); if (!enCours.current) onClose() } }
    window.addEventListener('keydown', onKey, true)
    return () => window.removeEventListener('keydown', onKey, true)
  }, [onClose])

  const d = vue ? apercus[vue] : undefined
  // L'onglet demandé, ou le premier qui existe pour CE candidat.
  const annexes = d?.ok ? d.annexes ?? [] : []
  const aQuestionnaire = !!(d?.ok && d.formId)
  const ongletVu = (onglet === 'q' && aQuestionnaire) || (onglet.startsWith('pj:') && +onglet.slice(3) < annexes.length)
    ? onglet : annexes.length ? 'pj:0' : aQuestionnaire ? 'q' : ''
  const choisis = liste.filter((c) => coches.has(cle(c)) && !sansTraduction(c))
  const smtpKo = Object.values(langues).some((l) => l !== 'charge' && l.ok && l.smtp === false)
  const termine = Object.keys(resultats).length > 0 && !envoi
  const t = cherche.trim().toLowerCase()
  const affichees = t ? liste.filter((c) => (c.name + ' ' + (c.email ?? '')).toLowerCase().includes(t)) : liste
  const nonTraduits = liste.filter(sansTraduction)

  const envoyer = async () => {
    if (enCours.current || !choisis.length) return
    enCours.current = true
    setErreur('')
    const cibles = choisis.map(cle)
    setEnvoi({ fait: 0, total: cibles.length })
    const tous: PremierMailEnvoi[] = []
    for (let i = 0; i < cibles.length; i += LOT) {
      const r = await envoyerPremierMail(cibles.slice(i, i + LOT))
      if (!r.ok || !r.resultats) { setErreur(r.error || "L'envoi a été interrompu."); break }
      tous.push(...r.resultats)
      setResultats((x) => { const n = { ...x }; for (const y of r.resultats!) n[y.email] = y; return n })
      setEnvoi({ fait: Math.min(cibles.length, i + LOT), total: cibles.length })
      if (r.resultats.some((y) => y.statut === 'sans_smtp')) { setErreur("L'e-mail n'est pas connecté (Paramètres → Intégrations → E-mail) : rien n'est parti."); break }
    }
    setEnvoi(null)
    enCours.current = false
    onTermine(tous)
  }

  const onglets = (k: string, label: string) => (
    <button key={k} type="button" role="tab" aria-selected={ongletVu === k} onClick={() => setOnglet(k)} title={label}
      style={{ maxWidth: 230, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', border: '1px solid ' + (ongletVu === k ? ACCENT : 'rgba(35,34,32,.16)'), background: ongletVu === k ? ACCENT : '#fff', color: ongletVu === k ? '#fff' : '#3A3833', borderRadius: 999, padding: '5px 12px', fontSize: '12px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit' }}>{label}</button>
  )
  const n = (s: PremierMailEnvoi['statut']) => Object.values(resultats).filter((r) => r.statut === s).length
  const alerte = (txt: React.ReactNode, rouge = false) => (
    <div style={{ fontSize: '12.5px', lineHeight: 1.5, borderRadius: 10, padding: '9px 12px', marginBottom: 10,
      color: rouge ? '#9B2C2C' : '#8A5A12', background: rouge ? '#FBEEEF' : '#FBF1DE', border: '1px solid ' + (rouge ? 'rgba(155,44,44,.22)' : 'rgba(158,113,35,.25)') }}>{txt}</div>
  )

  return createPortal(
    <div style={{ position: 'fixed', inset: 0, zIndex: 250, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16, fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: '#232220', WebkitFontSmoothing: 'antialiased' }}>
      <div onClick={() => { if (!enCours.current) onClose() }} style={{ position: 'absolute', inset: 0, background: 'rgba(35,34,32,.5)', backdropFilter: 'blur(3px)' }} />
      <div style={{ position: 'relative', width: 'min(1500px, 97vw)', maxHeight: '94vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: 16, padding: '20px 22px 18px', boxShadow: '0 24px 60px rgba(28,59,46,.28)', boxSizing: 'border-box' }}>
        <button onClick={() => { if (!enCours.current) onClose() }} aria-label="Fermer" style={{ position: 'absolute', top: 12, right: 14, width: 32, height: 32, borderRadius: '50%', border: 'none', background: 'transparent', color: MUT, fontSize: 22, lineHeight: 1, cursor: 'pointer' }}>×</button>
        <div style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: MUT, fontWeight: 600, marginBottom: 4 }}>Premier e-mail de contact · aperçu avant l'envoi</div>
        <div style={{ fontSize: '18px', fontWeight: 600, marginBottom: 4, paddingRight: 30 }}>Envoyer le 1er e-mail à {liste.length} candidat{liste.length > 1 ? 's' : ''} qui n'ont rien reçu</div>
        <div style={{ fontSize: '12px', color: MUT, lineHeight: 1.5, marginBottom: 12, maxWidth: '86ch' }}>
          Le même e-mail « Dossier reçu » que reçoit automatiquement un nouveau candidat : dans <b style={{ color: '#5C5950' }}>sa langue</b>, avec les annexes de l'étape et le lien de <b style={{ color: '#5C5950' }}>son</b> questionnaire.
          Cliquez un nom pour lire son e-mail. Chaque envoi rejoint le fil du candidat, à votre nom ; le dossier quitte alors « Rien reçu ».
        </div>

        {smtpKo && alerte(<>L'e-mail n'est pas connecté (Paramètres → Intégrations → E-mail) : <b>rien ne peut partir</b> tant qu'il ne l'est pas.</>, true)}
        {nonTraduits.length > 0 && alerte(<>
          Pas de traduction en {[...new Set(nonTraduits.map((c) => NOM_LANGUE[langDe(c)] ?? langDe(c)))].join(' et ')} : <b>{nonTraduits.map((c) => c.name).join(', ')}</b> ne recevr{nonTraduits.length > 1 ? 'ont' : 'a'} rien
          (pas de français en silence). Ajoutez-la sous le modèle de l'étape 1, « 🌐 Traductions », puis rouvrez cette fenêtre.
        </>)}
        {erreur && alerte(erreur, true)}
        {termine && (
          <div style={{ fontSize: '13px', lineHeight: 1.5, borderRadius: 10, padding: '10px 12px', marginBottom: 10, background: '#E7F2EA', color: '#1A6629', border: '1px solid rgba(26,102,41,.2)' }}>
            <b>{n('envoye')} envoyé{n('envoye') > 1 ? 's' : ''}</b>
            {n('echec') > 0 && <> · <span style={{ color: '#9B2C2C' }}>{n('echec')} échec{n('echec') > 1 ? 's' : ''} (raison sur la ligne)</span></>}
            {n('deja') > 0 && <> · {n('deja')} avai{n('deja') > 1 ? 'en' : ''}t déjà reçu un e-mail entre-temps</>}
            {n('non_traduit') > 0 && <> · {n('non_traduit')} sans traduction</>}
            {n('arrete') + n('introuvable') + n('adresse_invalide') > 0 && <> · {n('arrete') + n('introuvable') + n('adresse_invalide')} non envoyé{n('arrete') + n('introuvable') + n('adresse_invalide') > 1 ? 's' : ''} (voir la ligne)</>}
          </div>
        )}

        <div style={{ display: 'flex', gap: 16, flexWrap: 'wrap', alignItems: 'flex-start' }}>
          {/* Destinataires : colonnes FIXES (case · nom · langue · état). */}
          <div style={{ flex: '0 1 310px', minWidth: 0, maxWidth: '100%' }}>
            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 8, marginBottom: 6, flexWrap: 'wrap' }}>
              <span style={{ fontSize: '12px', color: '#5C5950', fontWeight: 600 }}>{choisis.length} coché{choisis.length > 1 ? 's' : ''} sur {liste.length}</span>
              {!termine && !envoi && (
                <span style={{ display: 'inline-flex', gap: 10 }}>
                  <button type="button" onClick={() => setCoches(new Set(liste.filter((c) => !sansTraduction(c)).map(cle)))} style={lien}>Tout cocher</button>
                  <button type="button" onClick={() => setCoches(new Set())} style={lien}>Tout décocher</button>
                </span>
              )}
            </div>
            {liste.length > 8 && (
              <input value={cherche} onChange={(e) => setCherche(e.target.value)} placeholder="Chercher un nom…" aria-label="Chercher un destinataire"
                style={{ width: '100%', boxSizing: 'border-box', border: '1px solid rgba(35,34,32,.16)', borderRadius: 8, padding: '6px 10px', fontSize: '12.5px', fontFamily: 'inherit', marginBottom: 6, background: '#fff' }} />
            )}
            <div style={{ border: `1px solid ${LIGNE}`, borderRadius: 12, background: '#fff', maxHeight: '52vh', overflowY: 'auto' }}>
              {affichees.map((c) => {
                const k = cle(c)
                const r = resultats[k]
                const bloque = sansTraduction(c)
                const pm = c.premierMail
                return (
                  <div key={k} onClick={() => setVue(k)} role="button" tabIndex={0} onKeyDown={(e) => { if (e.key === 'Enter') setVue(k) }}
                    style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '7px 10px', borderTop: `1px solid ${LIGNE}`, cursor: 'pointer', background: vue === k ? '#F6F1EA' : '#fff' }}>
                    <input type="checkbox" checked={coches.has(k) && !bloque} disabled={bloque || !!envoi || termine} onClick={(e) => e.stopPropagation()}
                      onChange={() => setCoches((s) => { const x = new Set(s); if (x.has(k)) x.delete(k); else x.add(k); return x })}
                      aria-label={`Envoyer à ${c.name}`} style={{ flex: '0 0 auto', width: 16, height: 16, margin: 0, accentColor: ACCENT }} />
                    <span style={{ flex: '1 1 auto', minWidth: 0 }}>
                      <span style={{ display: 'block', fontSize: '12.5px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{c.name}</span>
                      <span style={{ display: 'block', fontSize: '11px', color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
                        {r?.erreur ? <span style={{ color: '#9B2C2C' }}>{r.erreur}</span> : <>{c.email}{importeEnSilence(c) ? ' · importé en silence' : ''}</>}
                      </span>
                    </span>
                    <span style={{ flex: '0 0 auto', width: 30, textAlign: 'center', fontSize: '10px', fontWeight: 700, color: '#5C5950', background: '#F1ECE4', borderRadius: 4, padding: '2px 0' }}>{langDe(c).toUpperCase()}</span>
                    <span style={{ flex: '0 0 auto', width: 84 }}>
                      {r ? <span title={r.erreur || undefined} style={{ ...badge, background: RESULTAT[r.statut].bg, color: RESULTAT[r.statut].fg }}>{RESULTAT[r.statut].label}</span>
                        : bloque ? <span style={{ ...badge, background: '#FBF1DE', color: '#8A5A12' }}>Pas traduit</span>
                        : pm?.statut === 'echec' ? <span title={pm.motif} style={{ ...badge, background: '#FBEEEF', color: '#9B2C2C' }}>✗ Échec</span>
                        : <span style={{ ...badge, background: '#fff', color: ACCENT, border: '1px solid #E5C9C9' }}>✉ Jamais</span>}
                    </span>
                  </div>
                )
              })}
            </div>
          </div>

          {/* L'e-mail du candidat choisi, tel qu'il partira. */}
          <div style={{ flex: '1 1 400px', minWidth: 0, maxWidth: '100%' }}>
            {!d && <div style={{ fontSize: '13px', color: MUT, padding: '24px 0' }}>Composition de l'e-mail…</div>}
            {d && !d.ok && alerte(<>L'aperçu n'a pas pu être composé : {d.error || 'erreur inconnue'}.</>, true)}
            {d?.ok && (
              <>
                <div style={{ fontSize: '11.5px', color: MUT, marginBottom: 6 }}>
                  E-mail de <b style={{ color: '#5C5950' }}>{d.exemple?.nom}</b> — en {NOM_LANGUE[d.lang ?? 'fr'] ?? d.lang}
                  {d.traduit === false && d.lang !== 'fr' && <span style={{ color: '#9B2C2C', fontWeight: 600 }}> · traduction manquante, il ne partira pas</span>}
                </div>
                {d.etape === false && alerte(<>L'étape 1 n'a <b>pas de modèle d'e-mail</b> : c'est l'ancien accusé générique qui part, sans annexe.</>)}
                {(d.manque ?? []).length > 0 && alerte(<>Ne partirai{(d.manque ?? []).length > 1 ? 'en' : ''}t pas : {(d.manque ?? []).join(', ')}.</>, true)}
                <div style={{ border: `1px solid rgba(35,34,32,.12)`, borderRadius: 12, overflow: 'hidden', background: '#fff' }}>
                  <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '9px 12px', borderBottom: `1px solid ${LIGNE}`, background: '#FBF9F5' }}>
                    <span style={{ fontSize: '11px', color: MUT, flex: '0 0 auto' }}>Objet</span>
                    <span style={{ fontSize: '13px', fontWeight: 700, flex: 1, minWidth: 0 }}>{d.subject}</span>
                    <span style={{ display: 'inline-flex', flex: '0 0 auto', border: '1px solid rgba(35,34,32,.14)', borderRadius: 999, overflow: 'hidden' }}>
                      {([[true, 'Rendu'], [false, 'Texte']] as const).map(([v, l]) => (
                        <button key={l} type="button" onClick={() => setRendu(v)} disabled={v && !d.html}
                          style={{ border: 'none', background: rendu === v ? ACCENT : '#fff', color: rendu === v ? '#fff' : '#5C5950', padding: '4px 11px', fontSize: '11.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>{l}</button>
                      ))}
                    </span>
                  </div>
                  {rendu && d.html
                    ? <iframe title="aperçu-premier-mail" srcDoc={d.html} sandbox="" style={{ width: '100%', height: '42vh', border: 'none', display: 'block', background: '#fff' }} />
                    : <pre style={{ margin: 0, padding: '12px 14px', whiteSpace: 'pre-wrap', fontFamily: 'inherit', fontSize: '12.5px', lineHeight: 1.6, maxHeight: '42vh', overflowY: 'auto' }}>{d.text}</pre>}
                </div>
                <div style={{ fontSize: '11px', color: MUT, marginTop: 5 }}>Le lien du questionnaire est montré en exemple : le sien, personnel, est créé à l'envoi.{aQuestionnaire ? ' Le questionnaire lui-même : à droite, « 📝 Questionnaire ».' : ''}</div>
                <div style={{ marginTop: 8, display: 'flex', flexDirection: 'column', gap: 5 }}>
                  {(d.annexes ?? []).length === 0 && <span style={{ fontSize: '12px', color: '#5C5950' }}>Aucune pièce jointe.</span>}
                  {(d.annexes ?? []).map((a, i) => (
                    <div key={a.key || i} style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                      {a.key
                        ? <button type="button" onClick={() => setOnglet('pj:' + i)} title="L'afficher à droite" style={{ width: 82, flex: '0 0 auto', boxSizing: 'border-box', textAlign: 'center', border: '1px solid rgba(141,29,44,.3)', color: ongletVu === 'pj:' + i ? '#fff' : ACCENT, background: ongletVu === 'pj:' + i ? ACCENT : '#fff', borderRadius: 6, padding: '3px 0', fontSize: '11.5px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit' }}>👁 Voir</button>
                        : <span style={{ width: 82, flex: '0 0 auto' }} />}
                      <span style={{ fontSize: '12.5px', fontWeight: 600, wordBreak: 'break-word' }}>📄 {a.name}</span>
                      <span style={{ fontSize: '11px', color: MUT }}>{ko(a.size)}</span>
                      {a.repli && <span style={{ fontSize: '11px', fontWeight: 600, color: '#B4690E' }}>version française — pas de version en {NOM_LANGUE[d.lang ?? 'fr']}</span>}
                    </div>
                  ))}
                </div>
              </>
            )}
          </div>

          {/* Ce que le candidat OUVRIRA : ses pièces jointes et son questionnaire, dans sa langue. */}
          <div style={{ flex: '1 1 400px', minWidth: 0, maxWidth: '100%' }}>
            {d?.ok && (
              <>
                <div role="tablist" aria-label="Pièces jointes et questionnaire" style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginBottom: 8 }}>
                  {annexes.map((a, i) => onglets('pj:' + i, '📄 ' + a.name))}
                  {aQuestionnaire && onglets('q', '📝 Questionnaire')}
                </div>
                {!ongletVu && <div style={{ fontSize: '12.5px', color: MUT, padding: '12px 0' }}>Ni pièce jointe ni lien de questionnaire dans cet e-mail.</div>}
                {ongletVu.startsWith('pj:') && (() => {
                  const a = annexes[+ongletVu.slice(3)]
                  if (!a) return null
                  const nom = NOM_LANGUE[d.lang ?? 'fr'] ?? d.lang
                  return (
                    <>
                      <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap', fontSize: '11.5px', color: MUT, marginBottom: 6 }}>
                        <span>{ko(a.size)}</span>
                        {a.repli ? <span style={{ fontWeight: 600, color: '#B4690E' }}>version française — pas de version en {nom}</span>
                          : a.lang ? <span style={{ fontWeight: 600, color: '#1A6629' }}>✓ version {a.lang.toUpperCase()}, sa langue</span>
                          : <span>même fichier pour toutes les langues</span>}
                        {a.key && <a href={urlPiece(a.key)} target="_blank" rel="noreferrer" style={{ marginLeft: 'auto', color: ACCENT, fontWeight: 700, textDecoration: 'none' }}>↗ Ouvrir dans un onglet</a>}
                      </div>
                      {a.key
                        ? <iframe key={a.key} title={'pièce jointe ' + a.name} src={urlPiece(a.key) + '#view=FitH'} style={{ width: '100%', height: '58vh', border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, display: 'block', background: '#fff' }} />
                        : <div style={{ fontSize: '12.5px', color: MUT }}>Cette pièce ne s'affiche pas ici.</div>}
                    </>
                  )
                })()}
                {ongletVu === 'q' && d.formId && (
                  <ApercuQuestionnaire formId={d.formId} lang={(d.lang ?? 'fr') as Lang} prenom={(d.exemple?.nom ?? '').trim().split(/\s+/)[0] ?? ''} />
                )}
              </>
            )}
          </div>
        </div>

        <div style={{ display: 'flex', justifyContent: 'flex-end', alignItems: 'center', gap: 10, marginTop: 16, flexWrap: 'wrap' }}>
          {envoi && <span style={{ fontSize: '12.5px', color: '#5C5950', fontWeight: 600 }}>Envoi… {envoi.fait}/{envoi.total}</span>}
          <button type="button" onClick={onClose} disabled={!!envoi}
            style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '9px 20px', fontSize: '13px', fontWeight: 600, cursor: envoi ? 'default' : 'pointer', fontFamily: 'inherit' }}>{termine ? 'Fermer' : 'Annuler'}</button>
          {!termine && (
            <button type="button" onClick={envoyer} disabled={!!envoi || !choisis.length || smtpKo}
              style={{ border: 'none', background: !!envoi || !choisis.length || smtpKo ? '#C9A9A9' : ACCENT, color: '#fff', borderRadius: 999, padding: '10px 22px', fontSize: '13px', fontWeight: 700, cursor: !!envoi || !choisis.length || smtpKo ? 'default' : 'pointer', fontFamily: 'inherit' }}>
              ✉ Envoyer à {choisis.length}
            </button>
          )}
        </div>
      </div>
    </div>,
    document.body
  )
}

const lien: React.CSSProperties = { border: 'none', background: 'none', padding: 0, color: ACCENT, fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }
const badge: React.CSSProperties = {
  display: 'inline-flex', alignItems: 'center', justifyContent: 'center', width: '100%', height: 20, boxSizing: 'border-box',
  borderRadius: 5, fontSize: '10.5px', fontWeight: 700, whiteSpace: 'nowrap', overflow: 'hidden', padding: '0 4px',
}
