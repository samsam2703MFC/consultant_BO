import { useEffect, useMemo, useState } from 'react'
import { estPageGarde, getDocument, listDocuments, rangAnnexe, telechargerPdf, type DocItem, type DocTemplate } from './api'
import { FitPreview, printAsPdf } from './Documents'
import { avecLieu } from './data'
import { dipOfficiel, estTraduction, memeVersion, traductionDe } from './dipTraduction'

/* Les documents GÉNÉRÉS pour un candidat, à lire et imprimer là où on les fabrique
 * (client, 31 oct. 2026 : « où je peux lire ou avoir le DIP une fois généré ? » — il ne se
 * lisait que dans l'écran Documents). Un DIP généré, ce sont 14 documents (le DIP et ses
 * annexes) : ils se regroupent en UN dossier — le document principal et ses annexes classés
 * à la même étape dans les dix minutes —, lu par onglets et imprimé d'un seul PDF.
 * Utilisé par la fiche (onglet Documents) et l'assistant franchisé. */

const ACCENT = '#8D1D2C'
const MUT = '#7A736A'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"
const bouton = (plein = false): React.CSSProperties => ({ border: '1px solid transparent', borderRadius: 8, padding: '6px 11px', fontSize: 12, fontWeight: 400, fontFamily: FONT, cursor: 'pointer', background: plein ? ACCENT : '#EDE7DE', color: plein ? '#fff' : '#1C1A17', flex: '0 0 auto' })

export type DossierGenere = { principal: DocItem; annexes: DocItem[]; tpl: DocTemplate | null; /** n° d'annexe de chaque document (id → n°). */ nos: Record<number, number>
  /** Les annexes placées AVANT le document principal (la page de garde du DIP) : les premières de `annexes`. */
  avant?: number }
/** Les documents d'un dossier dans l'ordre de lecture : page de garde, document principal, annexes. */
export const piecesDossier = (d: DossierGenere): DocItem[] => [...d.annexes.slice(0, d.avant ?? 0), d.principal, ...d.annexes.slice(d.avant ?? 0)]

const temps = (s: string) => new Date(s.replace(' ', 'T')).getTime()
const dateCourte = (s: string) => { const d = new Date(s.replace(' ', 'T')); return isNaN(d.getTime()) ? s : d.toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit', year: 'numeric' }) }

/** Regroupe les documents générés : chaque document principal avec les annexes de son modèle
 *  générées avec lui (même étape, dix minutes) ; le plus récent d'abord. */
export function dossiersDe(docs: DocItem[], templates: DocTemplate[]): DossierGenere[] {
  const tpl = new Map(templates.map((t) => [t.id, t]))
  const generes = docs.filter((d) => d.sourceKind !== 'televerse' && !d.fileUrl)
  const parent = (d: DocItem) => (d.templateId != null ? tpl.get(d.templateId)?.annexeDe ?? null : null)
  const principaux = generes.filter((d) => !parent(d))
  const dossiers = new Map<number, DossierGenere>(principaux.map((p) => [p.id, { principal: p, annexes: [], tpl: p.templateId != null ? tpl.get(p.templateId) ?? null : null, nos: {} }]))
  const seules: DocItem[] = []
  // Chaque annexe rejoint le document principal de son modèle généré JUSTE AVANT elle (même
  // étape, dix minutes au plus, même langue et même marque traduction : le DIP FR et sa traduction NL
  // gardent chacun leurs annexes) : deux DIP générés coup sur coup gardent chacun les leurs.
  for (const a of generes) {
    const pid = parent(a)
    if (!pid) continue
    const ta = temps(a.createdAt)
    const cands = principaux.filter((p) => p.templateId === pid && (p.stageLabel ?? '') === (a.stageLabel ?? '') && memeVersion(p, a) && Math.abs(ta - temps(p.createdAt)) <= 600_000)
    const avant = cands.filter((p) => temps(p.createdAt) <= ta + 1000).sort((x, y) => temps(y.createdAt) - temps(x.createdAt) || y.id - x.id)[0]
    const proche = avant ?? cands.sort((x, y) => Math.abs(ta - temps(x.createdAt)) - Math.abs(ta - temps(y.createdAt)))[0]
    const d = proche ? dossiers.get(proche.id) : undefined
    // Une même annexe deux fois pour un même DIP : la seconde reste à part (rien n'est caché).
    if (d && !d.annexes.some((x) => x.templateId === a.templateId)) { d.annexes.push(a); const n = tpl.get(a.templateId!)?.annexeNo; if (n != null) d.nos[a.id] = n }
    else seules.push(a)
  }
  for (const d of dossiers.values()) {
    d.annexes.sort((a, b) => rangAnnexe(tpl.get(a.templateId!)) - rangAnnexe(tpl.get(b.templateId!)))
    d.avant = d.annexes.filter((a) => estPageGarde(tpl.get(a.templateId!))).length
  }
  // Une annexe générée seule (le contrat de franchise = l'annexe 7) est un document à part.
  const out = [...dossiers.values(), ...seules.map((d) => ({ principal: d, annexes: [], tpl: d.templateId != null ? tpl.get(d.templateId) ?? null : null, nos: {} }))]
  return out.sort((a, b) => temps(b.principal.createdAt) - temps(a.principal.createdAt) || b.principal.id - a.principal.id)
}

/** Le nom du document sans « — <candidat> » ni la localisation qui le suit. */
const nomDossier = (d: DossierGenere, prospect = '') => {
  const t = d.tpl
  const i = prospect ? d.principal.name.lastIndexOf(` — ${prospect}`) : -1
  const nom = t?.code === 'dip' ? (estTraduction(d.principal) ? 'Traduction NL' : 'DIP') : i > 0 ? d.principal.name.slice(0, i) : d.principal.name.replace(/\s+—\s+[^—]+$/, '')
  return d.annexes.length ? `${nom} + ${d.annexes.length} annexe${d.annexes.length > 1 ? 's' : ''}` : nom
}
/** La localisation écrite dans le nom du document (« … — Claire Test — Tubize »), '' pour un ancien. */
const lieuDuDoc = (d: DossierGenere, prospect: string): string => {
  const k = ` — ${prospect} — `
  const i = d.principal.name.lastIndexOf(k)
  return i >= 0 ? d.principal.name.slice(i + k.length).trim() : ''
}
/** Le nom du fichier PDF : document, candidat, localisation. */
export const nomPdfDossier = (d: DossierGenere, prospect: string, lieu = ''): string =>
  avecLieu(`${nomDossier(d, prospect)} — ${prospect}`, lieuDuDoc(d, prospect) || lieu)

/** Plusieurs documents enregistrés (chacun avec sa mise en page) en UN fichier à imprimer :
 *  l'en-tête du premier, le corps de chacun, un saut de page entre eux, un seul pied
 *  « Paraphe des parties » (celui du premier — il se répète sur chaque feuille). */
export function fusionnerDocs(corps: string[]): string {
  if (corps.length <= 1) return corps[0] ?? ''
  const tete = /<head[^>]*>[\s\S]*?<\/head>/i.exec(corps[0])?.[0] ?? ''
  const dedans = (h: string) => /<body[^>]*>([\s\S]*)<\/body>/i.exec(h)?.[1] ?? h.replace(/<head[^>]*>[\s\S]*?<\/head>/i, '').replace(/<\/?(html|!doctype)[^>]*>/gi, '')
  let n = 0
  const parties = corps.map(dedans).map((c) => c.replace(/<div class="doc-paraphe"[^>]*>[\s\S]*?<\/table>\s*<\/div>/g, (m) => (n++ ? '' : m)))
  const saut = '<div style="break-before:page;page-break-before:always"></div>'
  return `<!doctype html><html lang="fr">${tete || '<head><meta charset="utf-8"></head>'}<body>${parties.join(saut)}</body></html>`
}

/** La fenêtre de lecture d'un dossier généré : un onglet par document, l'aperçu A4, le PDF. */
export function LectureDossier({ dossier, prospect, lieu = '', zIndex = 256, onClose }: { dossier: DossierGenere; prospect: string; lieu?: string; zIndex?: number; onClose: () => void }) {
  const docs = useMemo(() => piecesDossier(dossier), [dossier])
  const [corps, setCorps] = useState<Record<number, string>>({})
  const [onglet, setOnglet] = useState(0)
  const [erreur, setErreur] = useState(false)
  useEffect(() => {
    let vivant = true
    void Promise.all(docs.map((d) => getDocument(d.id))).then((l) => {
      if (!vivant) return
      const m: Record<number, string> = {}
      l.forEach((f, i) => { if (f) m[docs[i].id] = f.body })
      setCorps(m)
      setErreur(l.some((f) => !f))
    })
    return () => { vivant = false }
  }, [docs])
  // Échap ferme cette fenêtre seule (la fiche ou l'assistant restent dessous).
  useEffect(() => {
    const k = (e: KeyboardEvent) => { if (e.key !== 'Escape') return; e.stopImmediatePropagation(); e.preventDefault(); onClose() }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  }, [onClose])
  const pret = docs.every((d) => corps[d.id] != null)
  const [charge, setCharge] = useState<'tout' | 'un' | null>(null)
  const pdf = async (ids: number[], n: string, quoi: 'tout' | 'un') => {
    setCharge(quoi)
    const err = await telechargerPdf(ids, n)
    setCharge(null)
    if (err) window.alert('PDF impossible : ' + err)
  }
  const titre = (d: DocItem, i: number) => (i < (dossier.avant ?? 0) ? 'Page de garde' : d.id === dossier.principal.id ? (dossier.tpl?.code === 'dip' ? (estTraduction(dossier.principal) ? 'Traduction NL' : 'DIP') : 'Document') : dossier.nos[d.id] != null ? `Annexe ${dossier.nos[d.id]}` : d.name.replace(/\s+—\s+[^—]+$/, ''))
  const courant = docs[Math.min(onglet, docs.length - 1)]
  const nom = nomPdfDossier(dossier, prospect, lieu)
  return (
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: '20px 16px' }}>
      <div onClick={onClose} style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,.42)', backdropFilter: 'blur(2px)' }} />
      <div className="crm-modal-card" style={{ position: 'relative', width: '100%', maxWidth: 'min(1100px, 94vw)', height: 'min(940px, 92vh)', display: 'flex', flexDirection: 'column', background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: 20, boxShadow: '0 30px 60px -20px rgba(0,0,0,.4)', fontFamily: FONT }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 10, flexWrap: 'wrap' }}>
          <div style={{ flex: 1, minWidth: 200 }}>
            <div style={{ fontSize: 17, fontWeight: 400 }}>{nomDossier(dossier, prospect)} · {prospect}</div>
            <div style={{ fontSize: 12, color: MUT, marginTop: 2 }}>{[`généré le ${dateCourte(dossier.principal.createdAt)}`, dossier.principal.stageLabel, dossier.principal.createdBy].filter(Boolean).join(' · ')}</div>
          </div>
          <button disabled={!!charge} onClick={() => void pdf(docs.map((d) => d.id), nom, 'tout')} style={{ ...bouton(true), opacity: charge ? .55 : 1 }}
            title="Le PDF plat rendu par le serveur — celui qui part en pièce jointe et qu'on charge dans DocuSign">{charge === 'tout' ? 'PDF…' : `⬇ PDF${docs.length > 1 ? ` du dossier (${docs.length})` : ''}`}</button>
          {docs.length > 1 && (
            <button disabled={!!charge} onClick={() => void pdf([courant.id], courant.name, 'un')} style={{ ...bouton(), opacity: charge ? .55 : 1 }}>{charge === 'un' ? 'PDF…' : '⬇ Ce document'}</button>
          )}
          <button disabled={!pret} onClick={() => printAsPdf(nom, fusionnerDocs(docs.map((d) => corps[d.id] ?? '')))} style={{ ...bouton(), opacity: pret ? 1 : .55 }}
            title="Imprimer depuis le navigateur">🖨</button>
          <button onClick={onClose} aria-label="Fermer" style={{ ...bouton(), padding: '6px 11px', fontSize: 15 }}>✕</button>
        </div>
        {docs.length > 1 && (
          <div style={{ display: 'flex', gap: 5, flexWrap: 'wrap', marginBottom: 8 }}>
            {docs.map((d, i) => (
              <button key={d.id} onClick={() => setOnglet(i)} title={d.name}
                style={{ border: 'none', borderRadius: 8, padding: '5px 10px', fontSize: 12, fontWeight: 400, cursor: 'pointer', fontFamily: FONT, background: onglet === i ? ACCENT : '#EDE7DE', color: onglet === i ? '#fff' : '#1C1A17' }}>
                {titre(d, i)}
              </button>
            ))}
          </div>
        )}
        {erreur && <div style={{ fontSize: 12, color: ACCENT, marginBottom: 6 }}>⚠ Un document n’a pas pu être lu.</div>}
        <div style={{ flex: '1 1 auto', minHeight: 0 }}>
          {corps[courant.id] != null ? <FitPreview html={corps[courant.id]} /> : <div style={{ fontSize: 13, color: MUT, padding: 20 }}>Lecture…</div>}
        </div>
      </div>
    </div>
  )
}

/** La liste des documents générés d'un candidat (filtrée par codes de modèle), avec « Lire » et « PDF ».
 *  `maj` relit la liste (après une génération). `onMettreAJour` : « ↻ Mettre à jour » sur le DERNIER DIP
 *  (le régénérer avec la fiche d'aujourd'hui puis le télécharger) — absent quand le DIP est verrouillé. */
export function DocumentsGeneres({ prospect, lieu = '', templates, codes, titre, maj, zIndex, vide, onMettreAJour, onTraduire }: {
  prospect: string; lieu?: string; templates: DocTemplate[]; codes?: string[]; titre?: string; maj?: unknown; zIndex?: number; vide?: string
  onMettreAJour?: (d: DossierGenere) => void
  /** « Ajouter la traduction NL » : seulement sur le DIP officiel sans traduction — absent quand le DIP est remis. */
  onTraduire?: (d: DossierGenere) => void
}) {
  const [docs, setDocs] = useState<DocItem[] | null>(null)
  const [lu, setLu] = useState<DossierGenere | null>(null)
  const [tout, setTout] = useState(false)
  const [charge, setCharge] = useState<number | null>(null)
  useEffect(() => {
    let vivant = true
    if (!prospect.trim()) { setDocs([]); return }
    void listDocuments({ prospect }).then((l) => { if (vivant) setDocs(l) })
    return () => { vivant = false }
  }, [prospect, maj])
  const dossiers = useMemo(() => {
    const l = dossiersDe(docs ?? [], templates)
    const f = codes ? l.filter((d) => d.tpl?.code && codes.includes(d.tpl.code)) : l
    // La traduction NL du dernier DIP officiel se range juste sous lui.
    const fr = dipOfficiel(f), nl = fr ? traductionDe(f, fr) : null
    if (!fr || !nl) return f
    const reste = f.filter((d) => d !== nl)
    reste.splice(reste.indexOf(fr) + 1, 0, nl)
    return reste
  }, [docs, templates, codes])
  if (docs === null) return null
  if (!dossiers.length) return vide ? <div style={{ fontSize: 12.5, color: MUT }}>{vide}</div> : null
  const montres = tout ? dossiers : dossiers.slice(0, 4)
  // le dernier DIP officiel (français) généré ; une traduction n'est jamais « le dernier DIP »
  const dernierDip = dipOfficiel(dossiers)
  // pas sur un ancien DIP NL officiel (sans DIP français) : la traduction est celle d'un DIP français
  const sansTraduction = !!dernierDip && (dernierDip.principal.lang || 'fr') === 'fr' && !traductionDe(dossiers, dernierDip)
  return (
    <div>
      {titre && <div style={{ fontSize: 10.5, letterSpacing: '.14em', textTransform: 'uppercase', color: MUT, fontWeight: 400, marginBottom: 8 }}>{titre}</div>}
      <div style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
        {montres.map((d) => {
          const pieces = piecesDossier(d)
          return (
            <div key={d.principal.id} style={{ display: 'flex', alignItems: 'center', gap: 10, border: '1px solid rgba(34,34,34,.12)', borderRadius: 10, padding: '9px 12px', background: '#fff', fontSize: 13 }}>
              <span aria-hidden style={{ flex: '0 0 auto' }}>📄</span>
              <span style={{ flex: 1, minWidth: 0 }}>
                <span style={{ fontWeight: 400 }}>{nomDossier(d, prospect)}</span>
                <span style={{ display: 'block', fontSize: 11.5, color: MUT, marginTop: 1 }}>{[`généré le ${dateCourte(d.principal.createdAt)}`, d.principal.stageLabel].filter(Boolean).join(' · ')}</span>
              </span>
              {onMettreAJour && d === dernierDip && (
                <button onClick={() => onMettreAJour(d)} style={bouton()}
                  title="Régénérer le DIP et ses annexes avec la fiche d’aujourd’hui (date de naissance, adresse…), puis télécharger le PDF — possible tant que le DIP signé (DocuSign) n’est pas déposé">↻ Mettre à jour</button>
              )}
              {onTraduire && d === dernierDip && sansTraduction && (
                <button onClick={() => onTraduire(d)} style={{ ...bouton(), background: '#fff', border: '1px solid #e6e0d8' }}
                  title="Génère le dossier en néerlandais, marqué traduction ; le DIP français reste l’officiel">Ajouter la traduction NL</button>
              )}
              <button onClick={() => setLu(d)} style={bouton()}>👁 Lire</button>
              <button disabled={charge === d.principal.id} onClick={async () => {
                setCharge(d.principal.id)
                const err = await telechargerPdf(pieces.map((x) => x.id), nomPdfDossier(d, prospect, lieu))
                setCharge(null)
                if (err) window.alert('PDF impossible : ' + err)
              }} style={{ ...bouton(), opacity: charge === d.principal.id ? .55 : 1 }}
                title={pieces.length > 1 ? 'Le dossier entier en un PDF plat (celui qu’on charge dans DocuSign)' : 'Le PDF plat du document'}>{charge === d.principal.id ? 'PDF…' : '⬇ PDF'}</button>
            </div>
          )
        })}
        {dossiers.length > 4 && (
          <button onClick={() => setTout((x) => !x)} style={{ ...bouton(), alignSelf: 'flex-start', background: 'none', color: MUT, padding: '2px 0' }}>
            {tout ? 'Moins' : `+ ${dossiers.length - 4} autres`}
          </button>
        )}
      </div>
      {lu && <LectureDossier dossier={lu} prospect={prospect} lieu={lieu} zIndex={zIndex} onClose={() => setLu(null)} />}
    </div>
  )
}
