/**
 * « Éditer l'emplacement » → les documents du point de vente (client, 31 oct. 2026) :
 *  - « Présentation du point de vente (DIP) » : les photos classées par vue —
 *    visualisation extérieure, situation, visualisation intérieure (deux au plus par
 *    vue partent dans la page du DIP, presentation.ts) ;
 *  - « Pré-plan d'architecte » (« rajouter le pré-plan d'architecte dans les documents
 *    liés à l'emplacement ») : dossier Plans d'implantation, jamais aux candidats avant
 *    leur signature (la règle des plans), pas dans le DIP.
 * Tout vit dans le Drive du projet (📁 Fichiers : crm_proj_files + la vue,
 * crm_proj_vues) et s'enregistre TOUT DE SUITE — ce n'est pas le bouton
 * « Enregistrer » de la fiche.
 */
import { useEffect, useRef, useState } from 'react'
import { deposerFichierProjet, listFichiersProjet, majFichierProjet, urlFichierProjet, type FichierProjet, type VueProjet } from './api'
import { PRES_MAX_PAR_VUE, premierePagePdf, VUES_PHOTO, type VuePhoto } from './presentation'
import RecadrerPhoto from './RecadrerPhoto'

const ACCENT = '#8D1D2C'
const MUT = '#7A736A'
const SEC = '#5C5852'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"
const btn: React.CSSProperties = { border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '6px 11px', fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT, whiteSpace: 'nowrap' }
const court = (s: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s ?? ''); return m ? `${m[3]}/${m[2]}/${m[1].slice(2)}` : '' }
const estImage = (f: FichierProjet) => /^image\//.test(f.mime) && !f.manquant

export default function DocumentsEmplacement({ oppId }: { oppId: number }) {
  const [fichiers, setFichiers] = useState<FichierProjet[] | null>(null)
  const [erreur, setErreur] = useState('')
  const [occupe, setOccupe] = useState('')
  const lire = () => void listFichiersProjet(oppId).then((f) => { if (f) setFichiers(f); else setErreur('Les documents de l’emplacement n’ont pas pu être lus.') })
  useEffect(() => { setFichiers(null); setErreur(''); lire() }, [oppId])   // eslint-disable-line react-hooks/exhaustive-deps

  // Une photo choisie passe d'abord par le recadrage (format, puis 1600 px au plus) ; plusieurs : une à une.
  const [aRecadrer, setARecadrer] = useState<{ vue: VuePhoto; files: File[]; i: number } | null>(null)
  // Un plan livré en PDF : sa première page devient une image, puis passe au recadrage comme une photo.
  const preparer = async (fl: FileList | null, vue: VuePhoto) => {
    if (!fl?.length) return
    setErreur('')
    const files: File[] = []
    for (const f of Array.from(fl)) {
      if (!/pdf$/i.test(f.type) && !/\.pdf$/i.test(f.name)) { files.push(f); continue }
      setOccupe(vue)
      try { files.push(await premierePagePdf(f)) } catch { setErreur(`« ${f.name} » : PDF illisible (protégé par mot de passe ?).`) }
      setOccupe('')
    }
    if (files.length) setARecadrer({ vue, files, i: 0 })
  }
  const deposer = async (files: FileList | File[] | null, vue: VueProjet) => {
    if (!files?.length) return
    setErreur('')
    for (const f of Array.from(files)) {
      setOccupe(vue)
      const r = await deposerFichierProjet(oppId, f, vue === 'preplan' || vue === 'plan' ? 'plans' : 'photos', undefined, vue)
      if (!r.ok) { setErreur(`« ${f.name} » non déposé : ${r.error ?? 'erreur'}`); break }
      if (r.fichiers) setFichiers(r.fichiers.map((x) => x))
    }
    setOccupe('')
    lire()
  }
  const poserVue = async (ref: string, vue: VueProjet | '') => {
    setErreur('')
    const l = await majFichierProjet(oppId, { ref, vue })
    if (l) setFichiers(l); else setErreur('Modification non enregistrée — réessayez.')
  }

  if (!fichiers) return <div style={{ fontSize: '12.5px', color: erreur ? '#9B2C2C' : MUT }}>{erreur || 'Documents de l’emplacement…'}</div>
  const photosLibres = fichiers.filter((f) => estImage(f) && !f.vue)
  const preplans = fichiers.filter((f) => f.vue === 'preplan').sort((a, b) => b.at.localeCompare(a.at))
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
      <span style={{ fontSize: '12px', color: SEC, fontWeight: 600 }}
        title="Les photos partent dans la page « Présentation du point de vente proposé » du DIP (deux au plus par vue). Enregistrées tout de suite dans 📁 Fichiers → Photos.">
        Présentation du point de vente (DIP)
      </span>
      {VUES_PHOTO.map(({ v, l }) => {
        const ps = fichiers.filter((f) => f.vue === v && estImage(f)).sort((a, b) => a.at.localeCompare(b.at))
        return <LigneVue key={v} oppId={oppId} vue={v} libelle={l} photos={ps} libres={photosLibres} occupe={occupe === v}
          onDeposer={(fl) => void preparer(fl, v)} onRetirer={(ref) => void poserVue(ref, '')} onChoisir={(ref) => void poserVue(ref, v)} />
      })}

      <span style={{ fontSize: '12px', color: SEC, fontWeight: 600, marginTop: 6 }}
        title="Rangé dans 📁 Fichiers → Plans d’implantation : comme tout plan, il ne part à un candidat qu’après sa signature. Il n’est pas dans le DIP.">
        Pré-plan d’architecte
      </span>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
        {preplans.map((f, i) => (
          <div key={f.ref} style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: '12.5px' }}>
            <span style={{ width: 64, flex: '0 0 auto', textAlign: 'center', fontSize: '10.5px', fontWeight: 600, borderRadius: 999, padding: '3px 0', background: i === 0 ? '#E3F1E6' : '#EDE7DE', color: i === 0 ? '#1A6629' : MUT }}>{i === 0 ? '★ Dernier' : court(f.at)}</span>
            <a href={urlFichierProjet(oppId, f.ref)} target="_blank" rel="noopener noreferrer" style={{ flex: '1 1 auto', minWidth: 0, color: ACCENT, fontWeight: 600, textDecoration: 'none', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }} title={`Ouvrir — déposé le ${court(f.at)}${f.par ? ' par ' + f.par : ''}`}>📐 {f.nom}</a>
            <span style={{ width: 64, flex: '0 0 auto', fontSize: '11.5px', color: MUT }}>{court(f.at)}</span>
            <button type="button" onClick={() => void poserVue(f.ref, '')} title="Ne plus le compter comme pré-plan (il reste dans 📁 Fichiers → Plans d’implantation)"
              style={{ width: 22, flex: '0 0 auto', border: 'none', background: 'none', color: MUT, cursor: 'pointer', fontSize: '13px', padding: 0 }}>✕</button>
          </div>
        ))}
        <Depot accept=".pdf,image/jpeg,image/png,image/webp,.dwg,.dxf" occupe={occupe === 'preplan'} onFichiers={(fl) => void deposer(fl, 'preplan')}
          libelle={preplans.length ? '↻ Nouvelle version du pré-plan' : '＋ Déposer le pré-plan'} />
      </div>
      {erreur && <div style={{ fontSize: '12px', color: '#9B2C2C' }}>⚠ {erreur}</div>}
      {aRecadrer && (
        <RecadrerPhoto key={`${aRecadrer.vue}-${aRecadrer.i}`} fichier={aRecadrer.files[aRecadrer.i]} titre={VUES_PHOTO.find((x) => x.v === aRecadrer.vue)?.l ?? ''}
          format={aRecadrer.vue === 'plan' ? 'libre' : aRecadrer.vue === 'situation' ? '4:3' : '3:2'} coteMax={aRecadrer.vue === 'plan' ? 2000 : 1600} position={aRecadrer.files.length > 1 ? `Photo ${aRecadrer.i + 1} sur ${aRecadrer.files.length}` : undefined}
          onAnnuler={() => setARecadrer(null)}
          onValider={(f) => {
            const { vue, files, i } = aRecadrer
            setARecadrer(i + 1 < files.length ? { vue, files, i: i + 1 } : null)
            void deposer([f], vue)
          }} />
      )}
    </div>
  )
}

function LigneVue({ oppId, vue, libelle, photos, libres, occupe, onDeposer, onRetirer, onChoisir }: {
  oppId: number; vue: VuePhoto; libelle: string; photos: FichierProjet[]; libres: FichierProjet[]; occupe: boolean
  onDeposer: (f: FileList | null) => void; onRetirer: (ref: string) => void; onChoisir: (ref: string) => void
}) {
  const plein = photos.length >= PRES_MAX_PAR_VUE
  return (
    <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
      <span style={{ width: 150, flex: '0 0 auto', fontSize: '12.5px' }}>{libelle}</span>
      <span style={{ display: 'flex', gap: 6, flex: '1 1 auto', minWidth: 0, flexWrap: 'wrap' }}>
        {photos.map((f, i) => (
          <span key={f.ref} style={{ position: 'relative', width: 72, height: 54, flex: '0 0 auto' }} title={`${f.nom}${i >= PRES_MAX_PAR_VUE ? ' — pas dans le DIP (deux par vue)' : ''}`}>
            <img src={urlFichierProjet(oppId, f.ref)} alt={f.nom} style={{ width: 72, height: 54, objectFit: 'cover', borderRadius: 999, display: 'block', opacity: i >= PRES_MAX_PAR_VUE ? 0.4 : 1, border: '1px solid rgba(34,34,34,.12)' }} />
            <button type="button" onClick={() => onRetirer(f.ref)} aria-label={`Retirer « ${f.nom} » de la présentation`} title="Retirer de la présentation (la photo reste dans 📁 Fichiers → Photos)"
              style={{ position: 'absolute', top: 2, right: 2, width: 18, height: 18, border: 'none', borderRadius: '50%', background: 'rgba(0,0,0,.55)', color: '#fff', fontSize: '10px', lineHeight: '18px', padding: 0, cursor: 'pointer' }}>✕</button>
          </span>
        ))}
        {!photos.length && <span style={{ fontSize: '12px', color: MUT, alignSelf: 'center' }}>{vue === 'exterieur' ? 'à défaut : la photo de présentation' : '—'}</span>}
      </span>
      <span style={{ display: 'flex', gap: 6, flex: '0 0 auto' }}>
        {!plein && libres.length > 0 && (
          <select value="" onChange={(e) => { if (e.target.value) onChoisir(e.target.value) }} aria-label={`${libelle} : choisir une photo du projet`}
            style={{ ...btn, appearance: 'auto', maxWidth: 170, fontWeight: 500 }}>
            <option value="">Photos du projet…</option>
            {libres.map((f) => <option key={f.ref} value={f.ref}>{f.nom}</option>)}
          </select>
        )}
        <Depot accept={vue === 'plan' ? 'image/jpeg,image/png,image/webp,.pdf,application/pdf' : 'image/jpeg,image/png,image/webp'} multiple occupe={occupe} onFichiers={onDeposer} libelle="＋ Ajouter" desactive={plein} titre={plein ? `${PRES_MAX_PAR_VUE} photos au plus par vue dans le DIP` : undefined} />
      </span>
    </div>
  )
}

function Depot({ accept, multiple, occupe, onFichiers, libelle, desactive, titre }: {
  accept: string; multiple?: boolean; occupe: boolean; onFichiers: (f: FileList | null) => void; libelle: string; desactive?: boolean; titre?: string
}) {
  const ref = useRef<HTMLInputElement>(null)
  return (
    <>
      <input ref={ref} type="file" accept={accept} multiple={multiple} hidden onChange={(e) => { onFichiers(e.target.files); e.target.value = '' }} />
      <button type="button" onClick={() => ref.current?.click()} disabled={occupe || desactive} title={titre}
        style={{ ...btn, alignSelf: 'flex-start', opacity: occupe || desactive ? 0.5 : 1, cursor: occupe || desactive ? 'default' : 'pointer' }}>
        {occupe ? 'Envoi…' : libelle}
      </button>
    </>
  )
}
