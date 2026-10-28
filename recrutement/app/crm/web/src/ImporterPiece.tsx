/**
 * « ＋ Importer un fichier » — l'annexe qu'on veut joindre n'est pas encore
 * dans la bibliothèque (client, oct. 2026 : « s'il n'est pas là, l'importer
 * avec le petit wizard, nom en français et néerlandais, et le mettre dans la
 * médiathèque des documents à envoyer ; ensuite demander s'il doit être dans
 * tous les mails »).
 *
 * 1. Le fichier, son nom en français, son nom (et au besoin son fichier) en
 *    néerlandais → document(s) GÉNÉRIQUE(S) de la bibliothèque : la version
 *    NL est un second document, nommé en néerlandais.
 * 2. Avec une étape : « Le joindre à tous les e-mails de l'étape ? » — oui =
 *    annexe(s) de l'étape (`/stage-files/depuis-document`), réservées à leur
 *    langue quand une version NL existe (`tr_annexes_langue` : un anglophone
 *    reçoit la française).
 *
 * Utilisé par « Écrire → Message libre » (`Compose`) et l'aperçu de l'e-mail
 * d'étape (`App.tsx`). Au-dessus des deux (270) ; Échap = lui seul.
 */
import { useEffect, useRef, useState } from 'react'
import { annexeDepuisDocument, importerDocument } from './api'
import type { Lang } from './langue'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

export type PieceImportee = { id: number; name: string }
export type ResultatImport = {
  fr: PieceImportee
  nl: PieceImportee | null
  /** Celle qui part avec CE message : la version de la langue du candidat. */
  pourEnvoi: PieceImportee
  /** Devenue annexe de l'étape (elle part alors d'office avec ses e-mails). */
  etape: boolean
}

const champ: React.CSSProperties = {
  width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '13.5px', color: '#232220',
  background: '#fff', border: '1px solid rgba(35,34,32,.16)', borderRadius: 10, padding: '9px 11px',
}
const lbl: React.CSSProperties = { display: 'block', fontSize: '10.5px', letterSpacing: '.06em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 700, marginBottom: 5 }
const ACCEPT = '.pdf,.png,.jpg,.jpeg,.webp'
const sansExt = (n: string) => n.replace(/\.[a-z0-9]{2,5}$/i, '')

export default function ImporterPiece({ etape, langue, onClose, onTermine, onActiverAnnexes }: {
  /** L'étape dont on proposera de faire une annexe ; absente = pas de question. */
  etape?: { idx: number; nom: string; annexesActives: boolean } | null
  /** Langue du candidat : la version jointe à ce message. */
  langue?: Lang
  onClose: () => void
  onTermine: (r: ResultatImport) => void
  /** Réactive « Annexes de l'étape » (Paramètres) si elles sont éteintes. */
  onActiverAnnexes?: () => void
}) {
  const [fichier, setFichier] = useState<File | null>(null)
  const [nomFr, setNomFr] = useState('')
  const [nomNl, setNomNl] = useState('')
  const [fichierNl, setFichierNl] = useState<File | null>(null)
  const [enCours, setEnCours] = useState<string | null>(null)
  const [erreur, setErreur] = useState<string | null>(null)
  const [importe, setImporte] = useState<{ fr: PieceImportee; nl: PieceImportee | null } | null>(null)

  const choix = (fr: PieceImportee, nl: PieceImportee | null) => (langue === 'nl' && nl ? nl : fr)
  const terminer = (etapeFaite: boolean) => {
    if (!importe) { onClose(); return }
    onTermine({ ...importe, pourEnvoi: choix(importe.fr, importe.nl), etape: etapeFaite })
  }
  // Échap : cette fenêtre seule (capture), jamais l'aperçu ou la fiche dessous.
  // Après l'import, fermer = « seulement ce message » : le fichier est déjà
  // dans la bibliothèque, il ne doit pas disparaître de l'envoi.
  const terminerRef = useRef(terminer); terminerRef.current = terminer
  useEffect(() => {
    const h = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); terminerRef.current(false) } }
    window.addEventListener('keydown', h, true)
    return () => window.removeEventListener('keydown', h, true)
  }, [])

  const importer = async () => {
    if (!fichier || enCours) return
    const fr = nomFr.trim() || sansExt(fichier.name)
    const nl = nomNl.trim()
    setErreur(null); setEnCours('Import…')
    const a = await importerDocument(fichier, fr)
    if (!a.id) { setEnCours(null); setErreur(a.error ?? "Échec de l'import."); return }
    let versionNl: PieceImportee | null = null
    // Version néerlandaise : son fichier, sinon le même sous son nom NL.
    if (nl || fichierNl) {
      const b = await importerDocument(fichierNl ?? fichier, nl || fr)
      if (!b.id) { setEnCours(null); setImporte({ fr: { id: a.id, name: fr }, nl: null }); setErreur(`Version française importée ; la version néerlandaise a échoué : ${b.error ?? 'erreur'}.`); return }
      versionNl = { id: b.id, name: nl || fr }
    }
    setEnCours(null)
    const r = { fr: { id: a.id, name: fr }, nl: versionNl }
    if (!etape) { onTermine({ ...r, pourEnvoi: choix(r.fr, r.nl), etape: false }); return }
    setImporte(r)
  }

  const versEtape = async () => {
    if (!importe || !etape || enCours) return
    setErreur(null); setEnCours("Ajout à l'étape…")
    // Avec une version NL, chacune sert sa langue ; sinon une seule pour toutes.
    const a = await annexeDepuisDocument(importe.fr.id, etape.idx, importe.nl ? 'fr' : '')
    const b = a.ok && importe.nl ? await annexeDepuisDocument(importe.nl.id, etape.idx, 'nl') : { ok: true as const }
    setEnCours(null)
    if (!a.ok || !b.ok) { setErreur(`Pas ajouté à l'étape : ${(a.ok ? (b as { error?: string }).error : a.error) ?? 'erreur'}.`); return }
    if (!etape.annexesActives) onActiverAnnexes?.()
    terminer(true)
  }

  const bouton = (actif: boolean): React.CSSProperties => ({
    border: 'none', background: actif ? ACCENT : '#C7C1B6', color: '#fff', borderRadius: 999, padding: '11px 18px',
    fontSize: '13px', fontWeight: 600, cursor: actif ? 'pointer' : 'default', fontFamily: FONT,
  })
  const fantome: React.CSSProperties = { border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '11px 18px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }

  return (
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex: 270, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
      <div onClick={() => terminer(false)} style={{ position: 'absolute', inset: 0, background: 'rgba(35,34,32,.4)', backdropFilter: 'blur(2px)' }} />
      <div role="dialog" aria-label="Importer un fichier" style={{ position: 'relative', width: 'min(480px,96vw)', maxHeight: '88vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: 16, boxShadow: '0 24px 60px rgba(28,59,46,.28)', padding: '20px 22px', fontFamily: FONT, color: '#232220', boxSizing: 'border-box' }}>
        {!importe ? (
          <>
            <div style={{ fontSize: '19px', fontWeight: 400, letterSpacing: '-.01em', marginBottom: 14 }}
              title="Le fichier entre dans la bibliothèque des documents (générique) : il pourra être joint à tout e-mail.">Importer un fichier</div>
            <div style={{ marginBottom: 12 }}>
              <label style={lbl}>Fichier</label>
              <input type="file" accept={ACCEPT} onChange={(e) => { const f = e.target.files?.[0] ?? null; setFichier(f); if (f && !nomFr.trim()) setNomFr(sansExt(f.name)) }} style={{ fontSize: '12.5px', fontFamily: FONT }} />
            </div>
            <div style={{ marginBottom: 12 }}>
              <label style={lbl}>Nom en français</label>
              <input value={nomFr} onChange={(e) => setNomFr(e.target.value)} placeholder="ex. Brochure candidat" style={champ} />
            </div>
            <div style={{ marginBottom: 12 }}>
              <label style={lbl} title="Le nom que lit un candidat néerlandophone.">Nom en néerlandais <span style={{ textTransform: 'none', letterSpacing: 0, fontWeight: 500 }}>· facultatif</span></label>
              <input value={nomNl} onChange={(e) => setNomNl(e.target.value)} placeholder="ex. Brochure kandidaat" style={champ} />
            </div>
            <div style={{ marginBottom: 16 }}>
              <label style={lbl} title="Sans fichier ici : le même fichier, sous son nom néerlandais.">Fichier en néerlandais <span style={{ textTransform: 'none', letterSpacing: 0, fontWeight: 500 }}>· facultatif</span></label>
              <input type="file" accept={ACCEPT} onChange={(e) => setFichierNl(e.target.files?.[0] ?? null)} style={{ fontSize: '12.5px', fontFamily: FONT }} />
            </div>
            {erreur && <div role="alert" style={{ fontSize: '12.5px', color: '#9B2C2C', lineHeight: 1.5, marginBottom: 12 }}>⚠ {erreur}</div>}
            <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
              <button type="button" onClick={onClose} style={fantome}>Annuler</button>
              <button type="button" onClick={() => void importer()} disabled={!fichier || !!enCours} style={{ ...bouton(!!fichier && !enCours), flex: 1 }}>
                {enCours ?? 'Importer dans la bibliothèque'}
              </button>
            </div>
          </>
        ) : (
          <>
            <div style={{ fontSize: '13px', color: '#1A6629', fontWeight: 600, lineHeight: 1.5, marginBottom: 14 }}>
              ✓ « {importe.fr.name} »{importe.nl ? <> et « {importe.nl.name} » (NL)</> : null} {importe.nl ? 'sont' : 'est'} dans la bibliothèque.
            </div>
            <div style={{ fontSize: '17px', fontWeight: 400, letterSpacing: '-.01em', lineHeight: 1.4, marginBottom: 12 }}
              title="Oui : il devient une annexe de l'étape et part d'office avec chaque e-mail de cette étape, pour tous les candidats. Non : il part seulement avec ce message.">
              Le joindre à tous les e-mails de l'étape « {etape?.nom} » ?
            </div>
            {etape && !etape.annexesActives && (
              <div style={{ fontSize: '12px', color: '#B4690E', lineHeight: 1.5, marginBottom: 12 }}>
                ⚠ Les annexes sont désactivées sur cette étape : « Oui » les réactive.
              </div>
            )}
            {erreur && <div role="alert" style={{ fontSize: '12.5px', color: '#9B2C2C', lineHeight: 1.5, marginBottom: 12 }}>⚠ {erreur}</div>}
            <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
              <button type="button" onClick={() => terminer(false)} style={fantome}>Non, seulement ce message</button>
              <button type="button" onClick={() => void versEtape()} disabled={!!enCours} style={{ ...bouton(!enCours), flex: 1 }}>
                {enCours ?? "Oui, à chaque e-mail de l'étape"}
              </button>
            </div>
          </>
        )}
      </div>
    </div>
  )
}
