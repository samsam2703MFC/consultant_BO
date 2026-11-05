import { useEffect, useRef, useState } from 'react'
import DocumentsEmplacement from './DocumentsEmplacement'
import BlocReseau, { type ReseauEd } from './BlocReseau'
import {
  listOpportunities, lireOpportunites, saveOpportunity, archiveOpportunity, libererOpportunity, deleteOpportunity,
  uploadOpportunityPhoto, uploadOpportunityMarketFile, clearOpportunityMarketFile,
  getSettings, listImplantations, validerReseau, retirerValidationReseau, getImplantation, localiserLieu, listZones, ecrireZone,
  type Opportunity, type OppKind, type EtudeSlot, type ImplListItem, type Implantation, type ZoneCp, type ZoneLieu,
} from './api'
import ZoneChalandise from './ZoneChalandise'
import NouvelEmplacement from './NouvelEmplacement'
import { scoutingUrl } from './data'
import AddressAutocomplete from './AddressAutocomplete'
import DossierImpl, { ChoixLangueDossier, useLangueDossier } from './DossierImpl'
import { calculerDossier } from './implref'

const ACCENT = '#8D1D2C'
const FONT = "'Inter',-apple-system,system-ui,sans-serif"

// list-box options for the `kind` enum — les MÊMES mots et couleurs que les statuts du Réseau
// (`STATUTS`, reseau.ts ; client, 1er nov. 2026 : « ouvert, en travaux, signé, prospection ») ;
// « Disponible » = prospection proposée sur la page franchise.
export const KINDS: { value: OppKind; label: string; bg: string; fg: string }[] = [
  { value: 'avail', label: 'Disponible', bg: '#EAF0FB', fg: '#2457A6' },
  { value: 'prospect', label: 'Prospection', bg: '#EAF0FB', fg: '#2457A6' },
  // « DIP signé » / « Contrat signé » (client, 5 nov. 2026 : « dans Éditer, Type (affiché), rajouter DIP / Contrat signé »).
  { value: 'dip', label: 'DIP signé', bg: '#FFF6E5', fg: '#A0610A' },
  { value: 'signed', label: 'Contrat signé', bg: '#FBF0DC', fg: '#A0610A' },
  { value: 'works', label: 'En travaux', bg: '#F6E3E6', fg: ACCENT },
  { value: 'open', label: 'Ouvert', bg: '#E3F1E6', fg: '#1A6629' },
]
const kindStyle = (k: string): React.CSSProperties => {
  const o = KINDS.find((x) => x.value === k)
  return { display: 'inline-flex', alignItems: 'center', borderRadius: 6, padding: '4px 11px', fontSize: '11.5px', fontWeight: 600, background: o?.bg ?? '#ECECF0', color: o?.fg ?? '#5A5A5F', whiteSpace: 'nowrap' }
}
const kindLabel = (k: string) => KINDS.find((x) => x.value === k)?.label ?? k

/** Langue d'un lieu (client, 5 nov. 2026 : « un petit badge avec la langue de la province ou de l'emplacement ») :
 * d'après le code postal — Bruxelles (1000-1299) bilingue, Flandre et Brabant flamand (1500-3999, 8000-9999) NL,
 * Communauté germanophone (4700-4791) DE, le reste FR ; sans code postal, le nom d'une province flamande ou wallonne. */
export function langueDuLieu(cp: string | null | undefined, nom: string): { code: string; titre: string } | null {
  const n = Number(String(cp ?? '').replace(/\D/g, '').slice(0, 4))
  if (n >= 1000 && n <= 9999) {
    if (n <= 1299) return { code: 'FR · NL', titre: 'Bruxelles-Capitale : bilingue français / néerlandais' }
    if ((n >= 1500 && n <= 3999) || n >= 8000) return { code: 'NL', titre: `Code postal ${n} : néerlandophone` }
    if (n >= 4700 && n <= 4791) return { code: 'DE', titre: `Code postal ${n} : germanophone (les documents partent en français)` }
    return { code: 'FR', titre: `Code postal ${n} : francophone` }
  }
  const t = nom.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
  if (/vlaanderen|vlaams|antwerpen|anvers|limbu?o?rg|flandre|brabant flamand/.test(t)) return { code: 'NL', titre: 'Province néerlandophone' }
  if (/bruxelles|brussel/.test(t)) return { code: 'FR · NL', titre: 'Bruxelles-Capitale : bilingue' }
  if (/hainaut|namur|liege|luxembourg|brabant wallon|wallonie/.test(t)) return { code: 'FR', titre: 'Province francophone' }
  return null
}

const eyebrow: React.CSSProperties = { fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#AEAEB2', fontWeight: 600, margin: 0 }
const h1: React.CSSProperties = { fontSize: '30px', fontWeight: 400, letterSpacing: '-.02em', margin: '4px 0 0' }
const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5A5A5F', fontWeight: 500, marginBottom: 6 }
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#1D1D1F', background: '#F8F8FA', border: '1px solid rgba(60,60,67,.12)', borderRadius: 10, padding: '10px 12px' }

export default function Emplacements({ onOpenImplantation, onAssistant, editer, onEditerLu, nouveau, depuisReseau }: {
  onOpenImplantation?: (implId: string) => void
  /** L'assistant du dossier d'implantation d'un emplacement précis (interrupteur « Emplacement » de la ligne). */
  onAssistant?: (oppId: number) => void
  /** Réseau → une boutique du Cockpit sans emplacement : la fiche s'ouvre préremplie (ville, CP), reliée à la boutique. */
  nouveau?: { city: string; postalCode: string; storeId: string } | null
  /** Emplacement à ouvrir en édition à l'arrivée (Générer → « CA à maturité » d'un lieu sans dossier d'implantation). */
  editer?: number | null
  /** Ouvert depuis Développement → Réseau : la case « Valider pour le réseau » est cochée d'office. */
  depuisReseau?: boolean
  onEditerLu?: () => void
}) {
  const [items, setItems] = useState<Opportunity[]>([])
  // Dossiers d'implantation reliés (crm_loc_opp_id) : la modale lit leurs
  // chiffres au lieu de les ressaisir — zéro donnée redondante.
  const [impls, setImpls] = useState<ImplListItem[]>([])
  /* Imprimer depuis la ligne : on charge le dossier d'implantation complet (la
     liste n'en porte qu'un résumé) et on ouvre le même aperçu A4 que l'écran
     Implantations — un seul document, deux entrées. */
  const [print, setPrint] = useState<{ d: Implantation; mode: 'complet' | 'synthese' | 'type' } | null>(null)
  const [printBusy, setPrintBusy] = useState<string | null>(null)
  // FR · NL · EN : la langue dans laquelle les boutons de chaque ligne ouvrent le dossier.
  const [langDos, setLangDos] = useLangueDossier()
  const imprimer = async (implId: string, mode: 'complet' | 'synthese' | 'type') => {
    if (printBusy) return
    setPrintBusy(implId + mode)
    const d = await getImplantation(implId)
    setPrintBusy(null)
    if (!d) { alert("Le dossier d'implantation n'a pas pu être chargé — réessayez."); return }
    setPrint({ d, mode })
  }
  const [showArchived, setShowArchived] = useState(false)
  const [editing, setEditing] = useState<Partial<Opportunity> | null>(null)
  // Création : l'assistant en cinq étapes (lieu, zone, projet, conditions, publication).
  const [assistant, setAssistant] = useState(false)
  const [photoFile, setPhotoFile] = useState<File | null>(null)
  // Études de marché en attente d'envoi (jointes à l'enregistrement).
  const [preFile, setPreFile] = useState<File | null>(null)
  const [fullFile, setFullFile] = useState<File | null>(null)
  const [certFile, setCertFile] = useState<File | null>(null)
  const [busy, setBusy] = useState(false)
  // Réseau · annexe 6 du DIP : boutique du Cockpit, CA potentiel, validation (même « Enregistrer »).
  const [reseauEd, setReseauEd] = useState<ReseauEd | null>(null)
  const [storeNouveau, setStoreNouveau] = useState('')
  const [validerDefaut, setValiderDefaut] = useState(false)
  const [mapsKey, setMapsKey] = useState<string>('')
  // « 📍 Localiser » : coordonnées tirées du code postal (OpenStreetMap, sans clé).
  const [locMsg, setLocMsg] = useState<{ ok: boolean; t: string } | null>(null)
  const [locBusy, setLocBusy] = useState(false)
  const fileRef = useRef<HTMLInputElement>(null)
  // Zone de chalandise de l'emplacement édité ; celles des autres refusent leurs codes.
  const [zones, setZones] = useState<ZoneLieu[]>([])
  const [zoneEd, setZoneEd] = useState<{ cps: ZoneCp[]; exclusif: boolean; modifiee: boolean } | null>(null)
  const [zoneKo, setZoneKo] = useState(false)
  const chargerZone = async (id: number | undefined) => {
    setZoneEd(null); setZoneKo(false)
    const z = await listZones()
    if (!z) { setZones([]); setZoneKo(true); return }
    setZones(z)
    const sienne = id ? z.find((x) => x.oppId === id) : undefined
    setZoneEd({ cps: sienne?.cps ?? [], exclusif: sienne?.exclusif ?? true, modifiee: false })
  }

  // Les deux listes se rechargent ENSEMBLE : après une création, la fiche
  // d'implantation vient de naître côté serveur et doit apparaître tout de
  // suite dans le tiroir — pas au prochain passage sur l'écran.
  // Lecture ratée ≠ liste vide : l'écran disait « Aucun emplacement » quand le
  // serveur ne répondait pas, et on cherchait des lieux qui existaient.
  // Et tant que la PREMIÈRE lecture n'est pas revenue, on le dit : la liste
  // vide de départ affichait « Aucun emplacement » le temps de la requête.
  const [lectureKo, setLectureKo] = useState(false)
  const [lu, setLu] = useState(false)
  const load = () => Promise.all([lireOpportunites().then((o) => { setLu(true); setLectureKo(o === null); if (o) setItems(o) }), listImplantations().then(setImpls)])
  useEffect(() => { void load() }, [])
  // Clé Google Maps (Paramètres) → active la recherche d'adresse géolocalisée.
  useEffect(() => { getSettings().then((s) => setMapsKey(s.mapsApiKey || '')) }, [])

  const set = (patch: Partial<Opportunity>) => setEditing((e) => (e ? { ...e, ...patch } : e))
  const resetFiles = () => { setPhotoFile(null); setPreFile(null); setFullFile(null) }
  const openNew = () => setAssistant(true)
  const openEdit = (o: Opportunity, reseau = false) => { setEditing({ ...o }); resetFiles(); setLocMsg(null); setReseauEd(null); setStoreNouveau(''); setValiderDefaut(reseau); void chargerZone(o.id) }
  const close = () => { setEditing(null); resetFiles(); setZoneEd(null); setReseauEd(null) }
  // Ouvert depuis Générer : l'emplacement visé s'ouvre en édition dès la première lecture.
  useEffect(() => {
    if (!editer || !lu) return
    const o = items.find((x) => x.id === editer)
    if (o) openEdit(o, !!depuisReseau)
    onEditerLu?.()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [editer, lu, items])
  // Réseau → boutique sans emplacement : une fiche NOUVELLE préremplie, reliée à la boutique.
  useEffect(() => {
    if (!nouveau || !lu) return
    setEditing({ city: nouveau.city, postalCode: nouveau.postalCode, spot: '', kind: 'signed' as OppKind, archived: 1, onLanding: false } as Partial<Opportunity>)
    resetFiles(); setLocMsg(null); setReseauEd(null); setStoreNouveau(nouveau.storeId); setValiderDefaut(true); void chargerZone(undefined)
    onEditerLu?.()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [nouveau, lu])

  const save = async () => {
    if (!editing || busy) return
    setBusy(true)
    const id = await saveOpportunity(editing.id ?? null, editing)
    if (id != null && photoFile) await uploadOpportunityPhoto(id, photoFile)
    // Un envoi d'étude qui échoue (trop gros pour le serveur, réseau) était
    // avalé en silence : la fiche se fermait, l'étude n'était nulle part, et
    // le dossier complet sortait sans elle. On le dit, et on garde la fiche ouverte.
    const echecs: string[] = []
    if (id != null && preFile) { const r = await uploadOpportunityMarketFile(id, 'pre', preFile); if (!r.ok) echecs.push(`Pré-étude « ${preFile.name} » : ${r.error}`) }
    if (id != null && fullFile) { const r = await uploadOpportunityMarketFile(id, 'full', fullFile); if (!r.ok) echecs.push(`Étude « ${fullFile.name} » : ${r.error}`) }
    if (id != null && certFile) { const r = await uploadOpportunityMarketFile(id, 'cert', certFile); if (!r.ok) echecs.push(`Certifiée « ${certFile.name} » : ${r.error}`) }
    // La zone de chalandise part avec le même « Enregistrer ».
    if (id != null && zoneEd?.modifiee) {
      const r = await ecrireZone(id, zoneEd.cps, zoneEd.exclusif)
      if (!r.ok) echecs.push(r.conflits?.length
        ? `Zone de chalandise : ${r.conflits.map((c) => `${c.cp} est déjà dans la zone de « ${c.lieu} »`).join(' · ')}`
        : `Zone de chalandise non enregistrée (${r.error ?? 'erreur'})`)
      else setZoneEd((z) => z && { ...z, modifiee: false })
    }
    // Réseau : la boutique reliée, le CA potentiel et la validation (code postal = celui de la fiche).
    if (id != null && reseauEd?.modifie) {
      const pot = reseauEd.potentiel.trim() ? Number(reseauEd.potentiel) : null
      const clients = reseauEd.clients.trim() ? Number(reseauEd.clients) : null
      const cle = 'opp:' + id
      const contact = { proprietaire: reseauEd.proprietaire.trim(), contactEmail: reseauEd.contactEmail.trim() }
      const r = reseauEd.valider
        ? await validerReseau({ cle, cp: (editing.postalCode ?? '').trim(), potentiel: pot, storeId: reseauEd.storeId, clients, statut: reseauEd.storeId ? '' : reseauEd.statut, ...contact })
        : await validerReseau({ cle, storeId: reseauEd.storeId, lienSeul: true, clients, statut: reseauEd.storeId ? '' : reseauEd.statut, ...contact })
      if (!r.d) echecs.push(`Réseau : ${r.erreur}`)
      else if (!reseauEd.valider && reseauEd.etaitValide && !(await retirerValidationReseau(cle))) echecs.push('Réseau : validation non retirée')
    }
    setBusy(false)
    if (echecs.length) {
      alert("L'emplacement est enregistré, mais pas tout :\n\n" + echecs.join('\n') + (echecs.some((e) => !e.startsWith('Zone')) ? '\n\nRéessayez avec un PDF plus léger.' : ''))
      await load()
      const fresh = (await listOpportunities()).find((o) => o.id === id)
      if (fresh) { setEditing({ ...fresh }); setPhotoFile(null); if (!echecs.some((e) => e.startsWith('Pré-étude'))) setPreFile(null); if (!echecs.some((e) => e.startsWith('Étude'))) setFullFile(null); if (!echecs.some((e) => e.startsWith('Certifiée'))) setCertFile(null) }
      return
    }
    close()
    await load()
  }
  /** Détache une étude déjà enregistrée (emplacement existant). */
  const clearMarket = async (slot: EtudeSlot) => {
    const vider = () => (slot === 'pre' ? setPreFile : slot === 'cert' ? setCertFile : setFullFile)(null)
    if (!editing?.id) { vider(); return }
    if (await clearOpportunityMarketFile(editing.id, slot)) {
      set(slot === 'pre' ? { marketPre: null } : slot === 'cert' ? { marketCert: null } : { marketFull: null })
      vider()
    }
  }
  const toggleArchive = async (o: Opportunity) => { await archiveOpportunity(o.id, !o.archived); await load() }
  const liberer = async (o: Opportunity) => {
    if (!confirm(`Libérer « ${o.city} — ${o.spot} » ?\n\nIl redevient proposable à tous les candidats. Le dossier de ${o.assignedName || 'la personne retenue'} n'est pas modifié.`)) return
    await libererOpportunity(o.id); await load()
  }
  /** Propose (ou retire) l'emplacement dans la liste du formulaire de la page franchise. */
  const basculerNature = async (o: Opportunity) => {
    const nature = (o.nature ?? 'emplacement') === 'zone' ? 'emplacement' : 'zone'
    setItems((l) => l.map((x) => (x.id === o.id ? { ...x, nature } : x)))
    await saveOpportunity(o.id, { ...o, nature })
    await load()
  }
  const toggleLanding = async (o: Opportunity) => { await saveOpportunity(o.id, { ...o, onLanding: !o.onLanding }); await load() }
  const remove = async (o: Opportunity) => {
    if (window.confirm(`Supprimer définitivement « ${o.city} — ${o.spot} » ? Cette action est irréversible.`)) {
      await deleteOpportunity(o.id); await load()
    }
  }

  // Un emplacement attribué est archivé pour les propositions, mais reste visible ici : c'est un succès, pas un placard.
  const visible = items.filter((o) => (showArchived ? true : !o.archived || !!o.assignedCandidateId))
  const previewUrl = photoFile ? URL.createObjectURL(photoFile) : (editing?.photo || null)

  return (
    <div style={{ animation: 'crmUp .3s ease' }}>
      <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 16, flexWrap: 'wrap', marginBottom: 24 }}>
        <div>
          <p style={eyebrow}>Développement du réseau</p>
          <h1 style={h1}>Emplacements & opportunités</h1>
        </div>
        <div style={{ display: 'flex', alignItems: 'center', gap: 14, flexWrap: 'wrap' }}>
          <ChoixLangueDossier lang={langDos} onChange={setLangDos} />
          <label style={{ display: 'inline-flex', alignItems: 'center', gap: 7, fontSize: '12.5px', color: '#5A5A5F', cursor: 'pointer' }}>
            <input type="checkbox" checked={showArchived} onChange={(e) => setShowArchived(e.target.checked)} /> Voir les archivés
          </label>
          <button onClick={openNew} style={{ display: 'inline-flex', alignItems: 'center', gap: 7, background: ACCENT, color: '#fff', border: 'none', borderRadius: 9, padding: '10px 18px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }}>+ Ajouter un emplacement</button>
        </div>
      </div>

      <div style={{ background: '#fff', border: '1px solid rgba(60,60,67,.1)', borderRadius: 16, overflow: 'hidden', boxShadow: 'none' }}>
        {items.some((o) => o.ready === false) && (
          <div style={{ background: '#F9EEF0', borderBottom: '1px solid rgba(141,29,44,.16)', padding: '12px 18px', fontSize: '12.5px', lineHeight: 1.5, color: '#5A5A5F' }}>
            <b style={{ color: ACCENT, fontWeight: 600 }}>Migration à passer.</b> Importez <code style={{ fontSize: '11.5px', background: '#F2F2F7', borderRadius: 4, padding: '1px 5px' }}>app/db/landing-zones.sql</code> dans phpMyAdmin (emplacements de la page franchise).
          </div>
        )}
        {lectureKo && (
          <div style={{ padding: '18px 22px', textAlign: 'center', color: '#9B2C2C', fontSize: '13.5px' }}>
            Les emplacements n'ont pas pu être lus — rien n'est perdu.{' '}
            <button type="button" onClick={() => void load()} style={{ border: 'none', background: 'none', padding: 0, color: '#8D1D2C', fontWeight: 600, textDecoration: 'underline', cursor: 'pointer', fontFamily: 'inherit', fontSize: 'inherit' }}>Réessayer</button>
          </div>
        )}
        {!lu && <div style={{ padding: '28px 22px', textAlign: 'center', color: '#86868B', fontSize: '13.5px' }}>Lecture des emplacements…</div>}
        {lu && !lectureKo && visible.length === 0 && <div style={{ padding: '28px 22px', textAlign: 'center', color: '#AEAEB2', fontSize: '13.5px' }}>Aucun emplacement.</div>}
        {visible.map((o, i) => (
          <div key={o.id} className="crm-emp-row" style={{ display: 'flex', alignItems: 'center', gap: 14, padding: '13px 18px', borderTop: i ? '1px solid rgba(60,60,67,.06)' : 'none', opacity: o.archived && !o.assignedCandidateId ? 0.55 : 1 }}>
            <span className="crm-emp-photo" style={{ width: 52, height: 52, flex: '0 0 auto', borderRadius: 10, background: o.photo ? `center/cover no-repeat url("${o.photo}")` : '#F2F2F7', display: 'flex', alignItems: 'center', justifyContent: 'center', color: '#AEAEB2', fontSize: '10px' }}>{o.photo ? '' : 'photo'}</span>
            <div style={{ flex: 1, minWidth: 0 }}>
              <div style={{ fontSize: '14.5px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{o.city} — {o.spot}</div>
              <div style={{ fontSize: '12px', color: '#86868B', marginTop: 2 }}>{[o.surface, o.completion].filter(Boolean).join(' · ') || '—'}{o.archived && !o.assignedCandidateId ? ' · archivé' : ''}</div>
            </div>
            {/* Langue du lieu : colonne de largeur FIXE (les badges restent alignés d'une ligne à l'autre). */}
            {(() => {
              const lg = langueDuLieu(o.postalCode, o.city)
              return (
                <span style={{ width: 56, flex: '0 0 auto', display: 'inline-flex', justifyContent: 'center' }}>
                  {lg && <span title={lg.titre} style={{ display: 'inline-block', minWidth: 30, textAlign: 'center', boxSizing: 'border-box', borderRadius: 5, padding: '3px 6px', fontSize: '10.5px', fontWeight: 600, letterSpacing: '.03em', whiteSpace: 'nowrap',
                    background: lg.code === 'NL' ? '#EAF1FB' : lg.code === 'FR' ? '#F2F2F7' : '#F4EEF8', color: lg.code === 'NL' ? '#2457A6' : lg.code === 'FR' ? '#1D1D1F' : '#5B3A7A' }}>{lg.code}</span>}
                </span>
              )
            })()}
            {/* Zone de développement ou emplacement précis (client, 5 nov. 2026) : l'interrupteur ; un emplacement a son
                dossier d'implantation, rempli par l'assistant (« Dossier d'implantation › »). Colonne de largeur FIXE. */}
            {(() => {
              const empl = (o.nature ?? 'emplacement') !== 'zone'
              const impl = impls.find((x) => x.oppId === o.id)
              return (
                <span style={{ display: 'inline-flex', alignItems: 'center', gap: 10, flex: '0 0 auto', width: 300 }}>
                  <button role="switch" aria-checked={empl} onClick={() => void basculerNature(o)}
                    title={empl ? 'Emplacement précis : il a son dossier d’implantation. Cliquer pour en faire une zone de développement.' : 'Zone de développement (province, région…) : pas de dossier d’implantation. Cliquer pour en faire un emplacement précis.'}
                    style={{ position: 'relative', width: 46, height: 27, flex: '0 0 auto', borderRadius: 999, border: 'none', cursor: 'pointer', background: empl ? ACCENT : '#D1D1D6', transition: 'background .15s' }}>
                    <span style={{ position: 'absolute', top: 3, left: empl ? 22 : 3, width: 21, height: 21, borderRadius: '50%', background: '#fff', boxShadow: '0 1px 3px rgba(0,0,0,.2)', transition: 'left .15s' }} />
                  </button>
                  <span style={{ width: 82, flex: '0 0 auto', fontSize: '12px', fontWeight: 600, color: empl ? '#1D1D1F' : '#86868B' }}>{empl ? 'Emplacement' : 'Zone'}</span>
                  {empl && !o.archived && onAssistant
                    ? <button onClick={() => onAssistant(o.id)} title={impl ? 'Remplir le dossier d’implantation, étape par étape (fiche, photos, investissement, exploitation, dossier PDF)' : 'Le dossier d’implantation se crée à l’ouverture'}
                        style={{ ...btn(), padding: '6px 11px', fontSize: '11.5px', whiteSpace: 'nowrap', background: ACCENT, color: '#fff', borderColor: ACCENT }}>Dossier d’implantation ›</button>
                    : <span />}
                </span>
              )
            })()}
            {/* Colonnes de largeur FIXE quel que soit l'état de l'emplacement
                (règle client) : statut, « Sur le site », actions — chaque colonne
                existe sur chaque ligne, vide s'il n'y a rien à y mettre. */}
            <span style={{ width: 150, flex: '0 0 auto', display: 'flex', justifyContent: 'center' }}>
              {o.assignedCandidateId
                ? <span title={`Attribué le ${(o.assignedAt || '').slice(0, 10)} — fermé aux autres candidats · ${o.assignedName || ''}`} style={{ fontSize: '11px', fontWeight: 600, color: '#1A6629', background: '#E7F2EA', borderRadius: 6, padding: '4px 11px', whiteSpace: 'nowrap', maxWidth: '100%', overflow: 'hidden', textOverflow: 'ellipsis' }}>★ {o.assignedName || 'Attribué'}</span>
                : <span style={kindStyle(o.kind)}>{kindLabel(o.kind)}</span>}
            </span>
            <span style={{ width: 104, flex: '0 0 auto' }}>
              {o.kind === 'avail' && !o.archived && (
                <label
                  title="Proposé dans la liste « Emplacement souhaité » du formulaire de la page franchise"
                  style={{ display: 'inline-flex', alignItems: 'center', gap: 7, cursor: o.ready === false ? 'default' : 'pointer', opacity: o.ready === false ? 0.5 : 1, whiteSpace: 'nowrap' }}
                >
                  <input type="checkbox" checked={!!o.onLanding} disabled={o.ready === false} onChange={() => toggleLanding(o)} style={{ width: 15, height: 15, accentColor: ACCENT, cursor: o.ready === false ? 'default' : 'pointer' }} />
                  <span style={{ fontSize: '12px', fontWeight: 600, color: o.onLanding ? '#1A6629' : '#86868B' }}>Sur le site</span>
                </label>
              )}
            </span>
            <div className="crm-emp-actions" style={{ display: 'flex', gap: 6, flex: '0 0 auto', width: 226, justifyContent: 'flex-end' }}>
              <button onClick={() => openEdit(o)} style={btn()}>Éditer</button>
              {o.assignedCandidateId
                ? <button onClick={() => void liberer(o)} title="Rouvrir l'emplacement aux candidats" style={btn()}>Libérer</button>
                : <button onClick={() => toggleArchive(o)} style={btn()}>{o.archived ? 'Désarchiver' : 'Archiver'}</button>}
              <button onClick={() => remove(o)} title="Supprimer" style={{ ...btn(), color: ACCENT }}>✕</button>
            </div>
          </div>
        ))}
      </div>

      {editing && (
        <div style={{ position: 'fixed', inset: 0, zIndex: 200, display: 'flex', alignItems: 'flex-start', justifyContent: 'center', overflowY: 'auto', padding: '40px 16px' }}>
          <div onClick={close} style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,.42)', backdropFilter: 'blur(2px)' }} />
          <div style={{ position: 'relative', width: '100%', maxWidth: 1240, background: '#FFFFFF', border: '1px solid rgba(60,60,67,.1)', borderRadius: 18, padding: 26, boxShadow: '0 30px 60px -20px rgba(0,0,0,.4)' }}>
            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 18 }}>
              <div style={{ fontSize: '19px', fontWeight: 600 }}>{editing.id ? 'Éditer l’emplacement' : 'Nouvel emplacement'}</div>
              <button onClick={close} aria-label="Fermer" style={{ ...btn(), fontSize: '16px' }}>✕</button>
            </div>

            <div className="crm-empl-cols">
            <div>
            <div style={{ display: 'flex', gap: 14, marginBottom: 16 }}>
              <div style={{ width: 96, height: 96, flex: '0 0 auto', borderRadius: 12, border: '1px solid rgba(60,60,67,.12)', background: previewUrl ? `center/cover no-repeat url("${previewUrl}")` : '#F2F2F7', display: 'flex', alignItems: 'center', justifyContent: 'center', color: '#AEAEB2', fontSize: '11px' }}>{previewUrl ? '' : 'aperçu'}</div>
              <div style={{ flex: 1, minWidth: 0, display: 'flex', flexDirection: 'column', justifyContent: 'center', gap: 8 }}>
                <label style={label}>Photo</label>
                <input ref={fileRef} type="file" accept="image/*" onChange={(e) => setPhotoFile(e.target.files?.[0] ?? null)} style={{ fontSize: '12.5px' }} />
                <span style={{ fontSize: '11px', color: '#AEAEB2' }}>JPG/PNG/WebP, 5 Mo max.</span>
              </div>
            </div>

            <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 12 }}>
              <Field label="Ville"><input style={input} value={editing.city ?? ''} onChange={(e) => set({ city: e.target.value })} /></Field>
              <Field label="Code postal"><input style={input} inputMode="numeric" maxLength={12} value={editing.postalCode ?? ''} onChange={(e) => set({ postalCode: e.target.value })} placeholder="1435" /></Field>
              <Field label="Emplacement / adresse (Google)">
                <AddressAutocomplete value={editing.spot ?? ''} apiKey={mapsKey || undefined} style={input}
                  placeholder={mapsKey ? 'Rechercher une adresse…' : 'Adresse (clé Google Maps non configurée)'}
                  onChange={(v) => set({ spot: v })}
                  onPlace={(p) => set({ spot: p.address, lat: p.lat, lng: p.lng })} />
              </Field>
              <Field label="Type (affiché)">
                <select style={{ ...input, appearance: 'auto' }} value={editing.kind} onChange={(e) => set({ kind: e.target.value as OppKind })}>
                  {KINDS.map((k) => <option key={k.value} value={k.value}>{k.label}</option>)}
                </select>
              </Field>
              <Field label="Statut (texte libre)"><input style={input} value={editing.status ?? ''} onChange={(e) => set({ status: e.target.value })} placeholder="ex. Disponible" /></Field>
              <Field label="Ordre d'affichage"><input type="number" style={input} value={editing.position ?? 0} onChange={(e) => set({ position: parseInt(e.target.value, 10) || 0 })} /></Field>
              {/* Croisement avec le dossier d'implantation : quand il existe, les
                  chiffres viennent de LÀ (une seule saisie) — sinon, champs libres. */}
              {(() => {
                const impl = editing.id ? impls.find((x) => x.oppId === editing.id) : undefined
                if (!impl) {
                  return (
                    <>
                      <Field label="Surface"><input style={input} value={editing.surface ?? ''} onChange={(e) => set({ surface: e.target.value })} placeholder="ex. 95 m²" /></Field>
                      <Field label="Échéance / fin travaux"><input style={input} value={editing.completion ?? ''} onChange={(e) => set({ completion: e.target.value })} placeholder="ex. T4 2026" /></Field>
                      <Field label="CA prévu (an 2)"><input style={input} value={editing.revenue ?? ''} onChange={(e) => set({ revenue: e.target.value })} placeholder="ex. 640 k€" /></Field>
                      <Field label="Investissement"><input style={input} value={editing.investment ?? ''} onChange={(e) => set({ investment: e.target.value })} placeholder="ex. 220 k€" /></Field>
                    </>
                  )
                }
                const fmtE = (v: number) => v.toLocaleString('fr-BE', { maximumFractionDigits: 0 }) + ' €'
                const trim = (d: string) => { const m = /^(\d{4})-(\d{2})/.exec(d); return m ? `T${Math.ceil(Number(m[2]) / 3)} ${m[1]}` : '—' }
                const vals: [string, string][] = [
                  ['Surface', impl.surface ? `${impl.surface} m²` : '—'],
                  ['Échéance (ouverture cible)', impl.ouverture ? trim(impl.ouverture) : '—'],
                  ['CA prévu (plan)', impl.caPlan ? fmtE(impl.caPlan) : '—'],
                  ['Investissement (scénario publié)', impl.invest ? fmtE(impl.invest) : 'à publier'],
                ]
                return (
                  <div style={{ gridColumn: '1 / -1', background: '#F5F5F7', border: '1px solid rgba(60,60,67,.1)', borderRadius: 12, padding: '13px 15px' }}>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 10 }}>
                      <span style={{ fontSize: '12px', fontWeight: 600, color: '#5A5A5F' }}>🏗 Chiffres du dossier d'implantation <span style={{ color: '#AEAEB2', fontWeight: 400 }}>· {impl.code}</span></span>
                      {onOpenImplantation && (
                        <button onClick={() => onOpenImplantation(impl.id)}
                          style={{ marginLeft: 'auto', border: 'none', background: ACCENT, color: '#fff', borderRadius: 6, padding: '6px 14px', fontSize: '11.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT, flex: '0 0 auto' }}>
                          Ouvrir l'implantation →
                        </button>
                      )}
                    </div>
                    <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '8px 14px' }}>
                      {vals.map(([l, v]) => (
                        <div key={l} style={{ display: 'flex', justifyContent: 'space-between', gap: 8, fontSize: '12.5px' }}>
                          <span style={{ color: '#86868B' }}>{l}</span><b style={{ whiteSpace: 'nowrap' }}>{v}</b>
                        </div>
                      ))}
                    </div>
                  </div>
                )
              })()}
              <Field label="Latitude (carte du site)"><input type="number" step="any" style={input} value={editing.lat ?? ''} onChange={(e) => set({ lat: e.target.value === '' ? null : parseFloat(e.target.value) })} placeholder="ex. 50.5981" /></Field>
              <Field label="Longitude (carte du site)"><input type="number" step="any" style={input} value={editing.lng ?? ''} onChange={(e) => set({ lng: e.target.value === '' ? null : parseFloat(e.target.value) })} placeholder="ex. 4.3285" /></Field>
            </div>
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginTop: 10, flexWrap: 'wrap' }}>
              <button type="button" disabled={locBusy || !((editing.postalCode ?? '').trim() || (editing.city ?? '').trim())}
                title="Remplit la latitude et la longitude à partir du code postal (à défaut, de la ville) — OpenStreetMap, sans clé Google."
                onClick={async () => {
                  setLocBusy(true); setLocMsg(null)
                  const p = await localiserLieu({ city: editing.city ?? '', postalCode: editing.postalCode ?? '', spot: editing.spot ?? '' })
                  setLocBusy(false)
                  if (!p) { setLocMsg({ ok: false, t: 'Introuvable : vérifiez le code postal (ou la ville).' }); return }
                  setEditing((e) => e && { ...e, lat: p.lat, lng: p.lng })
                  setLocMsg({ ok: true, t: `Situé : ${p.lat.toFixed(4)}, ${p.lng.toFixed(4)} — à enregistrer.` })
                }}
                style={{ border: '1px solid transparent', background: '#F2F2F7', color: '#1D1D1F', borderRadius: 6, padding: '7px 14px', fontSize: '12.5px', fontWeight: 600, cursor: locBusy ? 'default' : 'pointer', fontFamily: 'inherit', opacity: locBusy ? 0.6 : 1 }}>
                {locBusy ? 'Localisation…' : '📍 Localiser par le code postal'}
              </button>
              {locMsg && <span style={{ fontSize: '12px', fontWeight: 500, color: locMsg.ok ? '#1A6629' : '#9B2C2C' }}>{locMsg.t}</span>}
              {editing.lat != null && editing.lng != null && (
                <a href={`https://www.google.com/maps/search/?api=1&query=${editing.lat},${editing.lng}`} target="_blank" rel="noreferrer" style={{ fontSize: '12px', color: ACCENT, fontWeight: 600 }}>Voir sur Google Maps ↗</a>
              )}
            </div>

            {/* Réseau · annexe 6 du DIP : boutique du Cockpit, code postal et CA potentiel validés */}
            <div style={{ borderTop: '1px solid rgba(60,60,67,.08)', margin: '18px 0 0', paddingTop: 16 }}>
              <BlocReseau opp={editing} storeInitial={storeNouveau} validerDefaut={validerDefaut} valeur={reseauEd} onChange={setReseauEd}
                cps={(zoneEd?.cps ?? []).map((c) => c.cp)} aPreEtude={!!editing.marketPre || !!preFile}
                onPreEtude={async (f) => {
                  // emplacement déjà créé : enregistrée tout de suite ; nouveau : part avec « Enregistrer »
                  if (editing.id == null) { setPreFile(f); return null }
                  const r = await uploadOpportunityMarketFile(editing.id, 'pre', f)
                  if (!r.ok) return `Pré-étude non enregistrée : ${r.error}`
                  set({ marketPre: r.file ?? editing.marketPre }); setPreFile(null)
                  return null
                }} />
            </div>
            {/* Études de marché (PDF) attachées à l'emplacement */}
            <div style={{ borderTop: '1px solid rgba(60,60,67,.08)', margin: '18px 0 0', paddingTop: 16 }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 10 }}>
                <span style={{ flex: 1, fontSize: '12px', color: '#5A5A5F', fontWeight: 600 }}>Études de marché (PDF)</span>
                <a href={scoutingUrl({ lat: editing.lat, lng: editing.lng, cp: editing.postalCode ?? '', lieu: [editing.city, editing.spot].filter(Boolean).join(' — ') })} target="_blank" rel="noopener noreferrer"
                  title="Ouvre l’Étude de faisabilité (Scouting) sur ce lieu dans un nouvel onglet : « PDF » télécharge le dossier d’implantation — à déposer ici comme pré-étude."
                  style={{ border: '1px solid transparent', background: '#F2F2F7', color: '#1D1D1F', borderRadius: 6, padding: '6px 11px', fontSize: '12px', fontWeight: 600, textDecoration: 'none', whiteSpace: 'nowrap' }}>🔎 Étude de faisabilité ↗</a>
              </div>
              <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                <MarketFile title="Pré-étude de marché" tag="Annexe 4 du DIP" url={editing.marketPre} pending={preFile} onPick={setPreFile} onClear={() => clearMarket('pre')} />
                <MarketFile title="Étude de marché complète" url={editing.marketFull} pending={fullFile} onPick={setFullFile} onClear={() => clearMarket('full')} />
                <MarketFile title="Étude de marché certifiée" tag="Annexe du contrat" url={editing.marketCert} pending={certFile} onPick={setCertFile} onClear={() => clearMarket('cert')} />
              </div>
            </div>
            {/* Présentation du point de vente (photos pour le DIP) et pré-plan d'architecte : enregistrés tout de suite dans 📁 Fichiers */}
            {!!editing.id && (
              <div style={{ borderTop: '1px solid rgba(60,60,67,.08)', margin: '18px 0 0', paddingTop: 16 }}>
                <DocumentsEmplacement oppId={editing.id as number} />
              </div>
            )}
            </div>
            {zoneEd
              ? <ZoneChalandise nom={(editing.city ?? '').trim()} centre={editing.lat != null && editing.lng != null ? [editing.lat, editing.lng] : null}
                  cps={zoneEd.cps} exclusif={zoneEd.exclusif} autres={zones.filter((z) => z.oppId !== editing.id)}
                  onChange={(cps, exclusif) => setZoneEd({ cps, exclusif, modifiee: true })} />
              : <div style={{ border: '1px solid #E5E5EA', borderRadius: 14, padding: 16, fontSize: '12.5px', color: zoneKo ? '#9B2C2C' : '#86868B' }}>
                  {zoneKo ? <>⚠ La zone de chalandise n’a pas pu être lue. <button onClick={() => void chargerZone(editing.id)} style={{ border: 'none', background: 'none', color: ACCENT, fontWeight: 600, cursor: 'pointer', fontFamily: FONT }}>Réessayer</button></> : 'Zone de chalandise…'}
                </div>}
            </div>

            <div style={{ display: 'flex', gap: 10, marginTop: 22 }}>
              <button onClick={save} disabled={busy} style={{ flex: 1, background: ACCENT, color: '#fff', border: 'none', borderRadius: 6, padding: 13, fontSize: '14px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', opacity: busy ? 0.7 : 1, fontFamily: FONT }}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button>
              <button onClick={close} style={{ background: 'none', border: '1px solid rgba(60,60,67,.15)', color: '#5A5A5F', borderRadius: 9, padding: '13px 22px', fontSize: '14px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }}>Annuler</button>
            </div>
          </div>
        </div>
      )}
      {assistant && <NouvelEmplacement kinds={KINDS} mapsKey={mapsKey} onClose={() => setAssistant(false)} onCree={() => void load()} />}
      {print && <DossierImpl d={print.d} c={calculerDossier(print.d)} mode={print.mode} langInitiale={langDos} onLang={setLangDos} candidats={[]} stages={[]} editePar="" onClose={() => setPrint(null)} />}
    </div>
  )
}

function Field({ label: l, children }: { label: string; children: React.ReactNode }) {
  return <div><label style={label}>{l}</label>{children}</div>
}

/** Ligne d'étude de marché : fichier existant (lien) ou en attente, + upload/remplacement/retrait. */
function MarketFile({ title, tag, url, pending, onPick, onClear }: {
  title: string; tag?: string; url?: string | null; pending: File | null; onPick: (f: File | null) => void; onClear: () => void
}) {
  const has = !!url || !!pending
  return (
    <div style={{ display: 'flex', alignItems: 'center', gap: 10, background: '#fff', border: '1px solid rgba(60,60,67,.12)', borderRadius: 12, padding: '10px 12px' }}>
      <span style={{ width: 34, height: 34, flex: '0 0 auto', borderRadius: 8, background: '#F2F2F7', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 15 }}>📄</span>
      <div style={{ flex: 1, minWidth: 0 }}>
        <div style={{ fontSize: '13px', fontWeight: 600, color: '#1D1D1F', display: 'flex', alignItems: 'center', gap: 8 }}>{title}
          {tag && <span style={{ fontSize: 10.5, fontWeight: 500, color: '#5A5A5F', background: '#F2F2F7', borderRadius: 5, padding: '2px 6px', whiteSpace: 'nowrap' }}>{tag}</span>}</div>
        <div style={{ fontSize: '11.5px', color: '#86868B', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
          {pending
            ? `${pending.name} — à enregistrer`
            : url
              ? <a href={url} target="_blank" rel="noreferrer" style={{ color: '#2E5FA6', fontWeight: 600, textDecoration: 'none' }}>Voir le PDF ↗</a>
              : 'Aucun fichier'}
        </div>
      </div>
      {has && <button type="button" onClick={onClear} title="Retirer" style={{ ...btn(), color: ACCENT }}>✕</button>}
      <label style={{ ...btn(), cursor: 'pointer', whiteSpace: 'nowrap' }}>
        {has ? 'Remplacer' : '+ Upload PDF'}
        <input type="file" accept="application/pdf,.pdf" onChange={(e) => { onPick(e.target.files?.[0] ?? null); e.currentTarget.value = '' }} style={{ display: 'none' }} />
      </label>
    </div>
  )
}

function btn(): React.CSSProperties {
  return { background: '#fff', border: '1px solid rgba(60,60,67,.14)', color: '#5A5A5F', borderRadius: 8, padding: '6px 11px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }
}
