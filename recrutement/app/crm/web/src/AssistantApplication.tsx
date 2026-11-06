/**
 * Assistant « Créer l'application » (client, 6 nov. 2026 : « Pas encore de countdown — Créer le countdown › : il faut un
 * assistant qui demande toutes les données nécessaires pour créer l'application, le PIN et le lien QR code » ; maquette
 * validée : « parfait, allons-y, code tout »).
 *
 * Quatre étapes, un aperçu du téléphone à droite :
 *  1. Le dossier — candidat, emplacement, nom affiché dans l'app, langue de l'app, e-mail et mobile qui recevront l'accès ;
 *  2. L'ouverture — date (les points du modèle se datent depuis elle), consultant référent et contact affiché dans l'app ;
 *  3. Les formateurs — un par bloc (l'onglet Compétences), leurs e-mails, envoi de leur lien ;
 *  4. L'accès — PIN, lien direct, QR code (PNG, fiche A4), e-mail et SMS tels qu'ils partiront.
 * RIEN n'est créé avant « Créer l'application » : countdown (POST /countdown/projets avec toutes les données et le PIN
 * montré), formateurs (PUT /formation/formateur), accès (POST /countdown/projets/{id}/acces), liens des formateurs.
 */
import { useEffect, useMemo, useState } from 'react'
import { createPortal } from 'react-dom'
import qrcode from 'qrcode-generator'
import {
  apercuAcces, creerApplication, envoyerAccesApp, envoyerLienFormation, lireCdnModele, lireOpportunites, listEquipe, pinLibre, poserFormateur,
  type CdnModelePoint, type FmtCandidat, type FmtSuivi, type Membre, type Opportunity,
} from './api'
import type { Candidate } from './data'
import { coutSms } from './EcrireGroupe'
import { smsMobile } from './PremierMailGroupe'

const ACCENT = '#8D1D2C'
const VERT = '#3F7A52'
const MUT = '#7A736A'
const SEC = '#5C5852'
const LIGNE = '#E6E0D8'
const PAN = '#FBF9F5'
const GRIS = '#EDE7DE'
const OR_P = '#F6E7CE'
const OR_F = '#7A5207'

const btn: React.CSSProperties = { border: `1px solid ${LIGNE}`, background: '#fff', color: SEC, borderRadius: 8, padding: '7px 14px', fontSize: 13, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }
const btnP: React.CSSProperties = { ...btn, background: ACCENT, borderColor: ACCENT, color: '#fff' }
const champ: React.CSSProperties = { border: `1px solid ${LIGNE}`, borderRadius: 8, padding: '7px 10px', fontSize: 13.5, fontFamily: 'inherit', background: '#fff', minWidth: 0, width: '100%', boxSizing: 'border-box', color: '#1C1A17' }
const lbl: React.CSSProperties = { display: 'block', fontSize: 11.5, color: MUT, marginBottom: 4 }
const h3: React.CSSProperties = { fontSize: 15, fontWeight: 400, margin: '0 0 12px' }
const sep: React.CSSProperties = { height: 1, background: LIGNE, margin: '18px 0' }
const badge = (bg: string, fg: string, w?: number): React.CSSProperties => ({ display: 'inline-flex', alignItems: 'center', justifyContent: 'center', height: 20, padding: '0 6px', borderRadius: 6, fontSize: 11, background: bg, color: fg, whiteSpace: 'nowrap', flex: '0 0 auto', boxSizing: 'border-box', ...(w ? { width: w } : {}) })
const th: React.CSSProperties = { fontWeight: 400, color: MUT, fontSize: 11, textAlign: 'left', padding: '7px 8px', background: PAN, borderBottom: `1px solid ${LIGNE}`, whiteSpace: 'nowrap' }
const td: React.CSSProperties = { padding: '7px 8px', borderBottom: '1px solid rgba(34,34,34,.06)', fontSize: 12.5, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', verticalAlign: 'middle' }

const ETAPES: [string, string][] = [['Le dossier', 'candidat, lieu, langue'], ['L’ouverture', 'date, consultant'], ['Les formateurs', 'onglet Compétences'], ['L’accès', 'PIN, lien, QR code']]
const PHASE: Record<string, { t: string; bg: string; fg: string }> = {
  pre: { t: 'Pré-ouverture', bg: GRIS, fg: SEC }, ouv: { t: 'Ouverture', bg: '#F6EDEE', fg: ACCENT }, con: { t: 'Continu', bg: '#E7F1E8', fg: VERT },
}
const RESP: Record<string, string> = { franchise: 'Franchisé', atelier: 'L’Atelier By', ensemble: 'Ensemble' }

const pad = (n: number) => String(n).padStart(2, '0')
const iso = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
/** Le modèle compte en jours depuis l'ouverture : -120 = J-120, 0 = le jour J, +1 = le lendemain. */
const plus = (ouv: string, j: number) => { const d = new Date(ouv + 'T12:00:00'); d.setDate(d.getDate() + j); return iso(d) }
const libJ = (j: number) => (j < 0 ? `J${j}` : j === 0 ? 'J' : `J+${j}`)
const jj = (d: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d || ''); return m ? `${m[3]}/${m[2]}/${m[1]}` : '' }
const joursAvant = (ouv: string) => Math.round((new Date(ouv + 'T12:00:00').getTime() - new Date(iso(new Date()) + 'T12:00:00').getTime()) / 864e5)
const emailOk = (e: string) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(e.trim())
const pinLisible = (p: string) => p.replace(/^(\d{3})(\d{3})$/, '$1 $2')

/** Le QR d'une adresse : GIF en data: (affichage) ; PNG pour le téléchargement. */
function qrUrl(url: string, cell = 6): string { const q = qrcode(0, 'M'); q.addData(url); q.make(); return q.createDataURL(cell, 2) }
async function qrPng(url: string): Promise<string> {
  const src = qrUrl(url, 12)
  const img = await new Promise<HTMLImageElement>((ok, ko) => { const i = new Image(); i.onload = () => ok(i); i.onerror = ko; i.src = src })
  const c = document.createElement('canvas'); c.width = img.width; c.height = img.height
  const x = c.getContext('2d')!; x.imageSmoothingEnabled = false; x.drawImage(img, 0, 0)
  return c.toDataURL('image/png')
}

type Fini = { id: number; pin: string; lien: string; lignes: { ok: boolean; t: string }[] }

export default function AssistantApplication({ cand, fiche, suivi, smsPret, moi, onClose, onFait, onFlash }: {
  cand: FmtCandidat
  fiche: Candidate | undefined
  suivi: FmtSuivi
  smsPret: boolean
  moi: string
  onClose: () => void
  onFait: () => void
  onFlash: (ok: boolean, m: string) => void
}) {
  const [etape, setEtape] = useState(1)
  const [opps, setOpps] = useState<Opportunity[]>([])
  const [equipe, setEquipe] = useState<Membre[]>([])
  const [modele, setModele] = useState<CdnModelePoint[] | null>(null)
  // 1. Le dossier
  const [oppId, setOppId] = useState<number | null>(fiche?.oppId ?? null)
  const [nom, setNom] = useState('')
  const [nomTouche, setNomTouche] = useState(false)
  const [lang, setLang] = useState<'fr' | 'nl' | 'en'>(fiche?.lang === 'nl' || fiche?.lang === 'en' ? fiche.lang : 'fr')
  const [email, setEmail] = useState(fiche?.email || cand.email || '')
  const [tel, setTel] = useState(fiche?.phone || '')
  // 2. L'ouverture
  const [ouverture, setOuverture] = useState('')
  const [consultant, setConsultant] = useState(moi)
  const [cEmail, setCEmail] = useState('')
  const [cTel, setCTel] = useState('')
  // 3. Les formateurs
  const depart = useMemo(() => Object.fromEntries(cand.blocs.map((b) => [b.n, { nom: b.formateur, email: b.email }])), [cand])
  const [form, setForm] = useState<Record<number, { nom: string; email: string }>>(depart)
  const [envoiFormateurs, setEnvoiFormateurs] = useState(true)
  // 4. L'accès
  const [pin, setPin] = useState('')
  const [lien, setLien] = useState('')
  const [mail, setMail] = useState(true)
  const [sms, setSms] = useState(true)
  const [apercu, setApercu] = useState<{ objet: string; corps: string; sms: string } | null>(null)
  const [occupe, setOccupe] = useState(false)
  const [fini, setFini] = useState<Fini | null>(null)

  useEffect(() => {
    void lireOpportunites().then((o) => setOpps((o ?? []).filter((x) => !x.archived || x.id === fiche?.oppId)))
    void listEquipe().then((e) => setEquipe(e.filter((m) => m.active)))
    void lireCdnModele().then((r) => setModele(r.d?.points ?? []))
    void pinLibre().then((r) => { if (r.d) { setPin(r.d.pin); setLien(r.d.lien) } })
  }, [])   // eslint-disable-line react-hooks/exhaustive-deps
  const opp = opps.find((o) => o.id === oppId)
  const ville = (opp?.city || cand.zone || '').split('—')[0].trim()
  useEffect(() => { if (!nomTouche) setNom(ville ? `L’Atelier By ${ville}` : 'L’Atelier By') }, [ville, nomTouche])
  useEffect(() => {
    if (etape !== 4 || !pin) return
    void apercuAcces({ prospect: cand.nom, nom, consultant, lang, pin }).then((r) => setApercu(r.d))
  }, [etape, pin, nom, consultant, lang])   // eslint-disable-line react-hooks/exhaustive-deps
  const mobile = !!tel && smsMobile(tel)
  const smsPossible = smsPret && mobile
  useEffect(() => { if (!smsPossible) setSms(false) }, [smsPossible])
  useEffect(() => { if (!emailOk(email)) setMail(false); else setMail(true) }, [email])

  const modifie = etape > 1 || ouverture !== '' || nomTouche
  const fermer = () => { if (fini) { onFait(); return } if (!modifie || window.confirm('Fermer l’assistant ? Rien n’a été créé.')) onClose() }
  useEffect(() => {
    const k = (e: KeyboardEvent) => {
      if (e.key !== 'Escape') return
      const t = e.target as HTMLElement | null
      if (t && /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)) { t.blur(); e.stopPropagation(); return }
      e.stopPropagation(); fermer()
    }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  })

  // Les points du modèle datés depuis l'ouverture (aperçu de l'étape 2).
  const dates = useMemo(() => {
    if (!modele) return []
    return modele.filter((p) => p.jAvant !== null && p.type !== 'J')
      .map((p) => ({ p, j: Number(p.jAvant), d: ouverture ? plus(ouverture, Number(p.jAvant)) : '' }))
      .sort((a, b) => a.j - b.j)
  }, [modele, ouverture])
  const auj = iso(new Date())
  const passes = ouverture ? dates.filter((x) => x.d < auj).length : 0
  const designes = cand.blocs.filter((b) => (form[b.n]?.nom || '').trim()).length
  const formateursAvecMail = useMemo(() => {
    const m = new Map<string, string>()
    for (const b of cand.blocs) { const f = form[b.n]; if (f?.nom.trim() && emailOk(f.email)) m.set(f.nom.trim().toLowerCase(), f.nom.trim()) }
    return [...m.values()]
  }, [form, cand])
  const connus = useMemo(() => [...new Set([...suivi.formateurs.map((f) => f.nom), ...Object.values(form).map((f) => f.nom)].filter(Boolean))].sort(), [suivi, form])
  const emailDe = (n: string) => suivi.formateurs.find((f) => f.nom.toLowerCase() === n.trim().toLowerCase())?.email ?? ''

  const peutSuivre = etape === 1 ? nom.trim() !== '' : true
  const creer = async (envoyer: boolean) => {
    if (occupe) return
    if (envoyer && mail && !emailOk(email)) { onFlash(false, 'L’adresse e-mail du candidat est illisible.'); return }
    setOccupe(true)
    const lignes: Fini['lignes'] = []
    const r = await creerApplication({ prospect: cand.nom, oppId, nom: nom.trim(), ouverture, consultant, contactEmail: cEmail.trim(), contactTel: cTel.trim(), lang, pin })
    if (!r.d?.ok) { setOccupe(false); onFlash(false, `Création impossible : ${r.erreur}`); return }
    const id = r.d.id
    const pinFinal = r.d.pin || pin
    const lienFinal = r.d.lien || lien
    lignes.push({ ok: true, t: r.d.deja ? 'Ce dossier avait déjà un countdown : il est gardé tel quel.' : `Countdown créé : ${modele?.length ?? 0} points${ouverture ? `, datés depuis le ${jj(ouverture)}` : ', à dater'}.` })
    if (pinFinal !== pin && !r.d.deja) lignes.push({ ok: true, t: `Le PIN proposé venait d’être pris : nouveau PIN ${pinLisible(pinFinal)}.` })
    // Formateurs : seulement ce qui a changé.
    let fOk = 0, fKo = 0
    for (const b of cand.blocs) {
      const f = form[b.n], d = depart[b.n]
      if (!f || (f.nom.trim() === (d?.nom ?? '') && f.email.trim() === (d?.email ?? ''))) continue
      const w = await poserFormateur(cand.nom, b.n, f.nom.trim(), f.email.trim() || undefined)
      if (w.d?.ok) fOk++; else fKo++
    }
    if (fOk || fKo) lignes.push({ ok: !fKo, t: `Formateurs : ${fOk} bloc${fOk > 1 ? 's' : ''} enregistré${fOk > 1 ? 's' : ''}${fKo ? ` · ${fKo} en échec` : ''}.` })
    if (envoyer && (mail || sms)) {
      const a = await envoyerAccesApp(id, { email: email.trim(), tel: tel.trim(), mail, sms })
      if (!a.d) lignes.push({ ok: false, t: `Accès non envoyé : ${a.erreur}` })
      else {
        if (mail) lignes.push({ ok: a.d.mail === 'ok', t: a.d.mail === 'ok' ? `E-mail parti à ${email.trim()}.` : `E-mail non parti : ${a.d.mail}.` })
        if (sms) lignes.push({ ok: a.d.sms === 'ok', t: a.d.sms === 'ok' ? `SMS parti au ${tel.trim()}.` : `SMS non parti : ${a.d.sms}.` })
        if (a.d.avertissement) lignes.push({ ok: false, t: a.d.avertissement })
      }
    } else lignes.push({ ok: true, t: 'Accès pas encore envoyé (« ✉ » dans Application mobile).' })
    if (envoiFormateurs && formateursAvecMail.length) {
      let ok = 0
      for (const n of formateursAvecMail) { const e = await envoyerLienFormation({ role: 'f', nom: n }); if (e.d?.ok) ok++ }
      lignes.push({ ok: ok === formateursAvecMail.length, t: `Liens des formateurs : ${ok} / ${formateursAvecMail.length} envoyé${ok > 1 ? 's' : ''}.` })
    }
    setOccupe(false)
    setFini({ id, pin: pinFinal, lien: lienFinal, lignes })
  }

  const telecharger = async (url: string) => {
    const a = document.createElement('a'); a.href = await qrPng(url); a.download = `QR - ${nom || cand.nom}.png`; a.click()
  }
  const imprimer = (url: string, p: string) => {
    const w = window.open('', '_blank', 'width=820,height=1000')
    if (!w) { onFlash(false, 'La fenêtre d’impression a été bloquée par le navigateur.'); return }
    const logo = new URL('img/logo.png', location.href).href
    const nl = lang === 'nl'
    const T = nl ? { t: 'Uw openingsapp', s: 'Retroplanning, agenda en opleiding', scan: 'Scan deze QR-code met uw telefoon', pin: 'Pincode', adr: 'Of open', aj: 'Kies daarna « Zet op beginscherm » om de herinneringen te ontvangen.' }
      : { t: 'Votre application d’ouverture', s: 'Rétro-planning, agenda et formation', scan: 'Scannez ce code QR avec votre téléphone', pin: 'Code PIN', adr: 'Ou ouvrez', aj: 'Choisissez ensuite « Ajouter à l’écran d’accueil » pour recevoir les rappels.' }
    const esc = (x: string) => x.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c] as string))
    w.document.write(`<!doctype html><html lang="${nl ? 'nl' : 'fr'}"><head><meta charset="utf-8"><title>${esc(nom)}</title><style>
@page{size:A4;margin:18mm}body{font-family:Gotham,'Helvetica Neue',Arial,sans-serif;color:#1c1a17;text-align:center;margin:0}
img.l{height:16mm;margin:6mm 0 10mm}h1{font-weight:400;font-size:24pt;margin:0 0 2mm}p.s{color:#7a736a;margin:0 0 12mm;font-size:12pt}
img.q{width:80mm;height:80mm;image-rendering:pixelated}.k{color:#7a736a;font-size:11pt;margin-top:8mm}.pin{font-size:34pt;letter-spacing:.08em;margin:2mm 0 8mm;color:#8D1D2C}
.u{font-size:11pt;word-break:break-all}.n{margin-top:10mm;font-size:12pt}.aj{color:#5c5852;font-size:10.5pt;margin-top:4mm}</style></head><body>
<img class="l" src="${logo}" alt=""><h1>${T.t}</h1><p class="s">${esc(nom)} · ${T.s}</p>
<img class="q" src="${qrUrl(url, 10)}" alt="QR"><div class="k">${T.scan}</div>
<div class="k">${T.pin}</div><div class="pin">${pinLisible(p)}</div><div class="u">${T.adr} : ${esc(url)}</div>
<div class="n">${esc(cand.nom)}</div><div class="aj">${T.aj}</div>
<script>window.onload=function(){setTimeout(function(){window.print()},300)}<\/script></body></html>`)
    w.document.close()
  }

  // ---------- rendu ----------
  const rail = (
    <div className="crm-aa-rail" style={{ display: 'flex', padding: '12px 22px', borderBottom: `1px solid ${LIGNE}`, background: PAN }}>
      {ETAPES.map(([t, s], i) => {
        const k = i + 1, fait = fini || k < etape, on = !fini && k === etape
        return (
          <button key={k} disabled={!!fini || (k > etape && !peutSuivre)} onClick={() => setEtape(k)}
            style={{ display: 'flex', alignItems: 'center', gap: 8, flex: 1, border: 0, background: 'none', padding: 0, textAlign: 'left', fontFamily: 'inherit', cursor: fini ? 'default' : 'pointer', color: on ? '#1C1A17' : fait ? VERT : MUT, fontSize: 13 }}>
            <span style={{ width: 26, height: 26, borderRadius: '50%', flex: '0 0 auto', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 12,
              background: on ? ACCENT : fait ? '#E7F1E8' : '#fff', color: on ? '#fff' : fait ? VERT : MUT, border: `1px solid ${on ? ACCENT : fait ? '#E7F1E8' : LIGNE}`, fontWeight: on ? 700 : 400 }}>{fait ? '✓' : k}</span>
            <span className="crm-aa-et">{t}<span style={{ display: 'block', color: MUT, fontSize: 11 }}>{s}</span></span>
          </button>
        )
      })}
    </div>
  )

  const telephone = (onglet: 'retro' | 'comp') => (
    <div style={{ width: 290, margin: '0 auto', background: '#FCFBF8', border: `1px solid ${LIGNE}`, borderRadius: 28, padding: '14px 14px 0', height: 500, overflow: 'hidden', position: 'relative', fontSize: 12 }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
        <div style={{ width: 30, height: 30, borderRadius: 7, background: ACCENT, color: '#fff', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 15 }}>A</div>
        <div style={{ minWidth: 0 }}><div style={{ fontSize: 13, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{nom || 'L’Atelier By'}</div><div style={{ color: MUT, fontSize: 11 }}>{lang === 'nl' ? 'Mijn opening' : lang === 'en' ? 'My opening' : 'Mon ouverture'}</div></div>
        <div style={{ marginLeft: 'auto', width: 28, height: 28, borderRadius: '50%', background: GRIS, flex: '0 0 auto' }} />
      </div>
      {onglet === 'retro' ? <>
        <div style={{ display: 'flex', background: GRIS, borderRadius: 8, padding: 2, margin: '10px 0' }}>
          {['Frise', 'Agenda', 'Documents'].map((x, i) => <span key={x} style={{ flex: 1, textAlign: 'center', padding: 4, fontSize: 11, color: i ? SEC : '#1C1A17', background: i ? 'none' : '#FCFBF8', borderRadius: 6 }}>{x}</span>)}
        </div>
        {ouverture ? <>
          <div style={{ color: MUT, fontSize: 11 }}>Ouverture dans</div>
          <div style={{ fontSize: 30, letterSpacing: '-.02em', margin: '4px 0' }}>J-{Math.max(0, joursAvant(ouverture))}</div>
          <div style={{ color: MUT, fontSize: 11, marginBottom: 8 }}>{new Date(ouverture + 'T12:00:00').toLocaleDateString('fr-BE', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}</div>
        </> : <div style={{ fontSize: 22, margin: '6px 0 10px' }}>Date d’ouverture à fixer</div>}
        {dates.slice(0, 6).map(({ p, d, j }) => (
          <div key={p.id} style={{ display: 'flex', gap: 8, padding: '6px 0', borderBottom: `1px solid ${LIGNE}` }}>
            <span style={{ color: MUT, width: 44, flex: '0 0 auto' }}>{d ? d.slice(8, 10) + '/' + d.slice(5, 7) : libJ(j)}</span><span style={{ whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{p.titre}</span>
          </div>
        ))}
      </> : <div style={{ marginTop: 12 }}>
        <div style={{ fontSize: 30 }}>{cand.valides}<span style={{ fontSize: 15, color: MUT }}>/{cand.blocs.length}</span></div>
        <div style={{ color: MUT, fontSize: 11, marginBottom: 6 }}>blocs validés</div>
        {cand.blocs.slice(0, 7).map((b) => {
          const i = suivi.blocs.find((x) => x.n === b.n), f = form[b.n]?.nom.trim()
          return (
            <div key={b.n} style={{ display: 'flex', gap: 6, padding: '5px 0', borderBottom: `1px solid ${LIGNE}`, alignItems: 'center' }}>
              <span style={{ flex: 1, minWidth: 0, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{b.n}. {i?.titre}<br /><span style={{ fontSize: 10.5, color: f ? MUT : ACCENT }}>{f || 'Formateur à désigner'}</span></span>
              <span style={badge(GRIS, SEC, 52)}>à venir</span>
            </div>
          )
        })}
      </div>}
      <div style={{ position: 'absolute', left: 0, right: 0, bottom: 0, display: 'flex', borderTop: `1px solid ${LIGNE}`, background: '#fff', padding: '8px 0 14px' }}>
        <span style={{ flex: 1, textAlign: 'center', fontSize: 10.5, color: onglet === 'retro' ? ACCENT : MUT }}>Rétro-agenda</span>
        <span style={{ flex: 1, textAlign: 'center', fontSize: 10.5, color: onglet === 'comp' ? ACCENT : MUT }}>Compétences</span>
      </div>
    </div>
  )

  let gauche: React.ReactNode = null, droite: React.ReactNode = null
  if (fini) {
    gauche = <>
      <h3 style={h3}>✓ L’application de {cand.nom} est créée</h3>
      <BlocAcces lien={fini.lien} pin={fini.pin} onPng={() => telecharger(fini.lien)} onA4={() => imprimer(fini.lien, fini.pin)} onCopier={() => copier(fini.lien, onFlash)} />
      <div style={sep} />
      {fini.lignes.map((l, i) => <div key={i} style={{ fontSize: 13, padding: '4px 0', color: l.ok ? '#1C1A17' : OR_F }}>{l.ok ? '✓' : '⚠'} {l.t}</div>)}
    </>
    droite = <Recap />
  } else if (etape === 1) {
    gauche = <>
      <h3 style={h3}>Le dossier</h3>
      <div className="crm-aa-g" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '12px 16px' }}>
        <div><span style={lbl}>Candidat franchisé</span><div style={{ ...champ, display: 'flex', justifyContent: 'space-between', background: PAN }}>{cand.nom}<span style={{ color: VERT, fontSize: 11.5 }}>{cand.etapeNom}</span></div></div>
        <div><span style={lbl}>Emplacement</span>
          <select value={oppId ?? ''} onChange={(e) => setOppId(e.target.value ? +e.target.value : null)} style={champ}>
            <option value="">Aucun emplacement</option>
            {opps.map((o) => <option key={o.id} value={o.id}>{o.city}{o.spot ? ` — ${o.spot}` : ''}{o.id === fiche?.oppId ? ' (rattaché)' : ''}</option>)}
          </select></div>
        <div><span style={lbl}>Nom affiché dans l’app</span><input value={nom} onChange={(e) => { setNom(e.target.value); setNomTouche(true) }} style={champ} /></div>
        <div><span style={lbl} title="La langue de l’application, de l’e-mail et du SMS d’accès">Langue de l’app</span>
          <div style={{ display: 'flex', gap: 6, alignItems: 'center' }}>
            {(['fr', 'nl', 'en'] as const).map((l) => <button key={l} onClick={() => setLang(l)} style={lang === l ? { ...btnP, padding: '6px 14px' } : { ...btn, padding: '6px 14px' }}>{l.toUpperCase()}</button>)}
            {fiche?.lang && fiche.lang === lang && <span style={{ color: MUT, fontSize: 12 }}>langue de la fiche</span>}
          </div></div>
      </div>
      <div style={sep} />
      <h3 style={h3}>Où lui envoyer l’accès</h3>
      <div className="crm-aa-g" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '12px 16px' }}>
        <div><span style={lbl}>E-mail</span><input type="email" value={email} onChange={(e) => setEmail(e.target.value)} style={{ ...champ, borderColor: email && !emailOk(email) ? ACCENT : LIGNE }} /></div>
        <div><span style={lbl}>Mobile (SMS)</span>
          <div style={{ position: 'relative' }}>
            <input value={tel} onChange={(e) => setTel(e.target.value)} style={{ ...champ, paddingRight: 80 }} placeholder="+32 4…" />
            {tel && <span style={{ ...badge(mobile ? '#E7F1E8' : OR_P, mobile ? VERT : OR_F, 62), position: 'absolute', right: 8, top: 8 }}>{mobile ? 'mobile' : 'fixe'}</span>}
          </div></div>
      </div>
      <div style={sep} />
      <h3 style={h3}>Ce qui sera créé</h3>
      <table className="crm-aa-cree" style={{ width: '100%', borderCollapse: 'collapse', tableLayout: 'fixed' }}><colgroup><col style={{ width: 28 }} /><col /><col style={{ width: 170 }} /></colgroup><tbody>
        {([['Le countdown du dossier, copié du modèle', `${modele?.length ?? '…'} points`], ['Un code PIN à 6 chiffres et le lien direct (QR code)', 'à l’étape 4'],
          ['L’onglet Compétences : les blocs de formation', `${cand.blocs.length} blocs · étape 3`], ['Le QR code dans l’annexe 1 du Guide pré-ouverture', 'à la génération']] as [string, string][]).map(([a, b]) => (
          <tr key={a}><td style={td}>✓</td><td style={td}>{a}</td><td style={td}><span style={badge(GRIS, SEC, 160)}>{b}</span></td></tr>
        ))}
      </tbody></table>
    </>
    droite = <><span style={{ ...lbl, textAlign: 'center' }}>Aperçu de son application</span>{telephone('retro')}</>
  } else if (etape === 2) {
    gauche = <>
      <h3 style={h3}>La date d’ouverture</h3>
      <div className="crm-aa-g" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '12px 16px' }}>
        <div><span style={lbl}>Ouverture prévue</span>
          <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}><input type="date" value={ouverture} min={auj} onChange={(e) => setOuverture(e.target.value)} style={{ ...champ, width: 180 }} />
            {ouverture && <span style={badge('#E7F1E8', VERT, 64)}>J-{joursAvant(ouverture)}</span>}</div></div>
        <div style={{ alignSelf: 'end', color: MUT, fontSize: 12 }} title="Sans date, les points restent « à dater » ; l’équipe pose la date plus tard dans le countdown">{ouverture ? '' : 'Sans date : points à dater'}</div>
      </div>
      <div style={sep} />
      <h3 style={h3}>Les premiers points datés</h3>
      <table style={{ width: '100%', borderCollapse: 'collapse', tableLayout: 'fixed', border: `1px solid ${LIGNE}`, borderRadius: 10 }}>
        <colgroup><col style={{ width: 96 }} /><col style={{ width: 62 }} /><col /><col style={{ width: 106 }} /><col style={{ width: 120 }} /></colgroup>
        <thead><tr><th style={th}>Date</th><th style={th}>J-</th><th style={th}>Point</th><th style={th}>Qui</th><th style={th} /></tr></thead>
        <tbody>
          {dates.slice(0, 6).map(({ p, d, j }) => (
            <tr key={p.id}><td style={td}>{d ? jj(d) : '—'}</td><td style={td}>{libJ(j)}</td><td style={td} title={p.titre}>{p.titre}</td><td style={td}>{RESP[p.resp] ?? ''}</td>
              <td style={td}>{d && d < auj ? <span style={badge(OR_P, OR_F, 110)}>déjà passé</span> : null}</td></tr>
          ))}
          <tr><td style={{ ...td, color: MUT }} colSpan={5}>{modele ? `+ ${Math.max(0, dates.length - 6)} autres points${passes ? ` · ${passes} tombe${passes > 1 ? 'nt' : ''} avant aujourd’hui` : ''}` : 'Lecture du modèle…'}</td></tr>
        </tbody>
      </table>
      <div style={sep} />
      <h3 style={h3} title="Ce contact s’affiche dans les Paramètres de son application">Son consultant</h3>
      <div className="crm-aa-g" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr 1fr', gap: '12px 16px' }}>
        <div><span style={lbl}>Consultant référent</span>
          <select value={consultant} onChange={(e) => setConsultant(e.target.value)} style={champ}>
            {!equipe.some((m) => m.name === consultant) && <option value={consultant}>{consultant}</option>}
            {equipe.map((m) => <option key={m.id} value={m.name}>{m.name}</option>)}
          </select></div>
        <div><span style={lbl}>E-mail affiché</span><input type="email" value={cEmail} onChange={(e) => setCEmail(e.target.value)} placeholder="celui de son compte" style={champ} /></div>
        <div><span style={lbl}>Téléphone affiché</span><input value={cTel} onChange={(e) => setCTel(e.target.value)} placeholder="+32 …" style={champ} /></div>
      </div>
    </>
    droite = <><span style={{ ...lbl, textAlign: 'center' }}>Aperçu — Rétro-agenda</span>{telephone('retro')}</>
  } else if (etape === 3) {
    gauche = <>
      <h3 style={h3} title="L’onglet Compétences de son application : chaque formateur valide et signe ses blocs dans son application à lui">Qui forme et signe chaque bloc</h3>
      <table style={{ width: '100%', borderCollapse: 'collapse', tableLayout: 'fixed' }}>
        <colgroup><col /><col style={{ width: 104 }} /><col style={{ width: 190 }} /><col style={{ width: 200 }} /><col style={{ width: 92 }} /></colgroup>
        <thead><tr><th style={th}>Bloc</th><th style={th}>Phase</th><th style={th}>Formateur</th><th style={th}>E-mail du formateur</th><th style={th} /></tr></thead>
        <tbody>
          {cand.blocs.map((b) => {
            const i = suivi.blocs.find((x) => x.n === b.n), f = form[b.n] ?? { nom: '', email: '' }, ph = PHASE[i?.phase ?? 'pre']
            const etat = !f.nom.trim() ? ['à désigner', OR_P, OR_F] : f.nom.trim() === (depart[b.n]?.nom ?? '') && b.source === 'reseau' ? ['du réseau', GRIS, SEC] : ['choisi', '#E7F1E8', VERT]
            return (
              <tr key={b.n}>
                <td style={td} title={i?.titre}>{b.n}. {i?.titre}<span style={{ display: 'block', color: MUT, fontSize: 11.5 }}>{i?.role}</span></td>
                <td style={td}><span style={badge(ph.bg, ph.fg, 94)}>{ph.t}</span></td>
                <td style={td}><input list="aa-formateurs" value={f.nom} placeholder="à désigner"
                  onChange={(e) => { const v = e.target.value; setForm((x) => ({ ...x, [b.n]: { nom: v, email: x[b.n]?.email || emailDe(v) } })) }}
                  onBlur={(e) => { const v = e.target.value; if (v && !f.email) setForm((x) => ({ ...x, [b.n]: { nom: v, email: emailDe(v) } })) }}
                  style={{ ...champ, padding: '4px 8px', borderColor: f.nom.trim() ? LIGNE : 'rgba(141,29,44,.35)' }} /></td>
                <td style={td}><input type="email" value={f.email} placeholder="e-mail" disabled={!f.nom.trim()}
                  onChange={(e) => { const v = e.target.value; setForm((x) => ({ ...x, [b.n]: { nom: x[b.n]?.nom ?? '', email: v } })) }}
                  style={{ ...champ, padding: '4px 8px', opacity: f.nom.trim() ? 1 : 0.5, borderColor: f.email && !emailOk(f.email) ? ACCENT : LIGNE }} /></td>
                <td style={td}><span style={badge(etat[1], etat[2], 84)}>{etat[0]}</span></td>
              </tr>
            )
          })}
        </tbody>
      </table>
      <datalist id="aa-formateurs">{connus.map((n) => <option key={n} value={n} />)}</datalist>
      <label style={{ display: 'flex', alignItems: 'center', gap: 8, marginTop: 12, fontSize: 13 }}>
        <input type="checkbox" checked={envoiFormateurs} onChange={(e) => setEnvoiFormateurs(e.target.checked)} />
        Envoyer leur lien aux formateurs qui ont un e-mail ({formateursAvecMail.length})
      </label>
      {designes < cand.blocs.length && <div style={{ color: MUT, fontSize: 12, marginTop: 4 }}>{cand.blocs.length - designes} bloc{cand.blocs.length - designes > 1 ? 's' : ''} sans formateur : « Formateur à désigner » dans son app.</div>}
    </>
    droite = <><span style={{ ...lbl, textAlign: 'center' }}>Aperçu — Compétences</span>{telephone('comp')}</>
  } else {
    const prenom = cand.nom.split(' ')[0]
    const c = apercu ? coutSms(apercu.sms) : null
    gauche = <>
      <h3 style={h3}>Son accès</h3>
      {pin ? <BlocAcces lien={lien} pin={pin} onPng={() => telecharger(lien)} onA4={() => imprimer(lien, pin)} onCopier={() => copier(lien, onFlash)} />
        : <div style={{ color: MUT }}>Réservation d’un PIN…</div>}
      {lien.startsWith('/') && <div style={{ color: ACCENT, fontSize: 12.5, marginTop: 6 }}>⚠ L’adresse publique du CRM n’est pas encore connue : le lien et le QR seront complets après une connexion au CRM en https.</div>}
      <div style={sep} />
      <h3 style={h3}>L’envoyer à {prenom}</h3>
      <label style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13, margin: '4px 0' }} title={emailOk(email) ? '' : 'Pas d’adresse e-mail lisible (étape 1)'}>
        <input type="checkbox" checked={mail} disabled={!emailOk(email)} onChange={(e) => setMail(e.target.checked)} />E-mail à {email || '—'}</label>
      <label style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13, margin: '4px 0' }}
        title={!smsPret ? 'SMS non connecté (Paramètres › Connexions › SMS)' : !tel ? 'Pas de numéro (étape 1)' : !mobile ? 'Numéro fixe : pas de SMS' : ''}>
        <input type="checkbox" checked={sms} disabled={!smsPossible} onChange={(e) => setSms(e.target.checked)} />SMS au {tel || '—'}
        {!smsPossible && <span style={{ color: MUT, fontSize: 12 }}>{!smsPret ? '· SMS non connecté' : !tel ? '· aucun numéro' : '· numéro fixe'}</span>}</label>
      <div className="crm-aa-g" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 16, marginTop: 10 }}>
        <div><span style={lbl}>E-mail ({(apercu ? lang : lang).toUpperCase()})</span>
          <div style={{ background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 10, padding: '10px 12px', whiteSpace: 'pre-wrap', fontSize: 12.5, color: SEC, opacity: mail ? 1 : 0.5 }}>{apercu ? `Objet : ${apercu.objet}\n\n${apercu.corps}` : '…'}</div></div>
        <div><span style={lbl}>SMS{c ? ` · ${c.parts} SMS` : ''}</span>
          <div style={{ background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 10, padding: '10px 12px', whiteSpace: 'pre-wrap', fontSize: 12.5, color: SEC, opacity: sms ? 1 : 0.5 }}>{apercu?.sms ?? '…'}</div>
          <div style={{ color: MUT, fontSize: 12, marginTop: 8 }}>Le même QR code est imprimé en tête de l’annexe 1 « Rétro-planning de l’ouverture » du Guide pré-ouverture.</div></div>
      </div>
    </>
    droite = <Recap />
  }

  function Recap() {
    const lignes: [string, string][] = [['Candidat', cand.nom], ['Emplacement', opp ? `${opp.city}${opp.spot ? ` — ${opp.spot}` : ''}` : '—'], ['App', `${nom} · ${lang.toUpperCase()}`],
      ['Ouverture', ouverture ? `${jj(ouverture)} · J-${joursAvant(ouverture)}` : 'à fixer'], ['Points', `${modele?.length ?? '…'}${ouverture ? ' datés' : ' à dater'}${passes ? ` · ${passes} déjà passé${passes > 1 ? 's' : ''}` : ''}`],
      ['Consultant', consultant], ['Formateurs', `${designes} / ${cand.blocs.length} désignés${envoiFormateurs && formateursAvecMail.length ? ` · ${formateursAvecMail.length} liens` : ''}`],
      ['Accès', [mail ? 'e-mail' : '', sms ? 'SMS' : ''].filter(Boolean).join(' + ') || 'pas d’envoi']]
    return <>
      <span style={{ ...lbl, textAlign: 'center' }}>Récapitulatif</span>
      <table style={{ width: '100%', borderCollapse: 'collapse', tableLayout: 'fixed', background: '#fff', border: `1px solid ${LIGNE}` }}><colgroup><col style={{ width: 110 }} /><col /></colgroup><tbody>
        {lignes.map(([a, b]) => <tr key={a}><td style={{ ...td, color: MUT }}>{a}</td><td style={td} title={b}>{b}</td></tr>)}
      </tbody></table>
      {!fini && <div style={{ color: MUT, fontSize: 12, marginTop: 10 }}>Rien n’est créé avant « Créer l’application ».</div>}
    </>
  }

  const pied = fini
    ? <><span style={{ flex: 1 }} /><button style={btnP} onClick={onFait}>Fermer</button></>
    : <>
      {etape === 1 ? <button style={btn} onClick={fermer}>Annuler</button> : <button style={btn} onClick={() => setEtape(etape - 1)}>‹ Précédent</button>}
      <span style={{ flex: 1 }} />
      {etape === 3 && <button style={btn} onClick={() => { setForm(depart); setEtape(4) }} title="Garder les formateurs tels qu’ils sont ; ils se règlent plus tard dans Application mobile">Plus tard</button>}
      {etape < 4 && <button style={{ ...btnP, opacity: peutSuivre ? 1 : 0.5 }} disabled={!peutSuivre} onClick={() => setEtape(etape + 1)}>Suivant ›</button>}
      {etape === 4 && <>
        <button style={btn} disabled={occupe || !pin} onClick={() => void creer(false)}>Créer sans envoyer</button>
        <button style={{ ...btnP, opacity: occupe || !pin || (!mail && !sms) ? 0.6 : 1 }} disabled={occupe || !pin || (!mail && !sms)} onClick={() => void creer(true)}>
          {occupe ? 'Création…' : 'Créer l’application et envoyer l’accès'}</button>
      </>}
    </>

  return createPortal(
    <div className="crm-plein-fond" onClick={fermer} style={{ position: 'fixed', inset: 0, background: 'rgba(28,26,23,.35)', zIndex: 250, display: 'flex', alignItems: 'flex-start', justifyContent: 'center', padding: '32px 16px', overflowY: 'auto' }}>
      <div onClick={(e) => e.stopPropagation()} style={{ width: 'min(1180px, 100%)', background: '#fff', borderRadius: 12, border: `1px solid ${LIGNE}`, overflow: 'hidden' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 14, padding: '16px 22px', borderBottom: `1px solid ${LIGNE}` }}>
          <h2 style={{ fontSize: 19, fontWeight: 400, margin: 0 }}>Créer l’application de {cand.nom}</h2>
          <span className="crm-aa-sous" style={{ color: MUT, fontSize: 12.5 }}>Rétro-agenda · Compétences · PIN et QR code</span>
          <button onClick={fermer} aria-label="Fermer" style={{ marginLeft: 'auto', border: 0, background: 'none', fontSize: 18, color: MUT, cursor: 'pointer' }}>✕</button>
        </div>
        {rail}
        <div className="crm-aa-corps" style={{ display: 'flex', minHeight: 540 }}>
          <div style={{ flex: 1, padding: '20px 24px', minWidth: 0, overflowX: 'auto' }}>{gauche}</div>
          <div className="crm-aa-droite" style={{ width: 340, flex: '0 0 auto', borderLeft: `1px solid ${LIGNE}`, background: PAN, padding: 20 }}>{droite}</div>
        </div>
        <div style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '14px 22px', borderTop: `1px solid ${LIGNE}` }}>{pied}</div>
      </div>
    </div>, document.body)
}

function copier(url: string, onFlash: (ok: boolean, m: string) => void) {
  void navigator.clipboard.writeText(url).then(() => onFlash(true, 'Lien copié.'), () => window.prompt('Copiez le lien :', url))
}

function BlocAcces({ lien, pin, onPng, onA4, onCopier }: { lien: string; pin: string; onPng: () => void; onA4: () => void; onCopier: () => void }) {
  return (
    <div style={{ display: 'flex', gap: 22, alignItems: 'center', background: PAN, border: `1px solid ${LIGNE}`, borderRadius: 12, padding: 16, flexWrap: 'wrap' }}>
      <img src={qrUrl(lien)} alt="QR code" style={{ width: 150, height: 150, imageRendering: 'pixelated', flex: '0 0 auto' }} />
      <div style={{ flex: 1, minWidth: 240 }}>
        <span style={lbl}>Code PIN du dossier</span>
        <div style={{ fontSize: 34, letterSpacing: '.08em', fontWeight: 700, margin: '2px 0 8px' }}>{pinLisible(pin)}</div>
        <span style={lbl}>Lien direct (s’ouvre déjà connecté)</span>
        <div style={{ ...champ, display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8 }}>
          <span style={{ overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', fontSize: 12.5 }}>{lien}</span>
          <button style={{ ...btn, padding: '3px 9px' }} onClick={onCopier}>⧉ Copier</button>
        </div>
        <div style={{ display: 'flex', gap: 6, marginTop: 10 }}>
          <button style={btn} onClick={onPng}>⬇ QR code (PNG)</button>
          <button style={btn} onClick={onA4}>🖨 Fiche d’accès A4</button>
        </div>
      </div>
    </div>
  )
}
