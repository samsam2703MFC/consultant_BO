import { BadgeLangue } from './langueLieu'
import { useEffect, useMemo, useRef, useState } from 'react'
import DocumentsEmplacement from './DocumentsEmplacement'
import BlocReseau, { type ReseauEd } from './BlocReseau'
import BlocBail, { type BailEd } from './BlocBail'
import {
  listOpportunities, lireOpportunites, saveOpportunity, archiveOpportunity, libererOpportunity, deleteOpportunity,
  uploadOpportunityPhoto, uploadOpportunityMarketFile, clearOpportunityMarketFile,
  getSettings, listImplantations, lireReseau, validerReseau, ecrireBail, retirerValidationReseau, localiserLieu, listZones, ecrireZone,
  type Opportunity, type OppKind, type EtudeSlot, type ImplListItem, type ZoneCp, type ZoneLieu,
} from './api'
import ZoneChalandise from './ZoneChalandise'
import NewsletterEmplacements, { candidatsRelies } from './NewsletterEmplacements'
import AssistantEmplacements from './AssistantEmplacements'
import { useGeoBe } from './geoBe'
import type { Candidate, Phase } from './data'
import NouvelEmplacement from './NouvelEmplacement'
import { scoutingUrl } from './data'
import AddressAutocomplete from './AddressAutocomplete'
import { ChoixLangueDossier, useLangueDossier } from './DossierImpl'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"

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
  return { display: 'inline-flex', alignItems: 'center', borderRadius: 8, padding: '4px 11px', fontSize: '11.5px', fontWeight: 400, background: o?.bg ?? '#E6E0D8', color: o?.fg ?? '#5C5852', whiteSpace: 'nowrap' }
}
const kindLabel = (k: string) => KINDS.find((x) => x.value === k)?.label ?? k


const eyebrow: React.CSSProperties = { fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 400, margin: 0 }
const h1: React.CSSProperties = { fontSize: '30px', fontWeight: 400, letterSpacing: '-.02em', margin: '4px 0 0' }
const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5852', fontWeight: 400, marginBottom: 6 }
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#1C1A17', background: '#FBF9F5', border: '1px solid rgba(34,34,34,.12)', borderRadius: 10, padding: '10px 12px' }

export default function Emplacements({ onOpenImplantation, onAssistant, editer, onEditerLu, nouveau, depuisReseau, candidates, oppDe, nEtapes, phases, onFlash, onEditeurNl, smsPret, moi }: {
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
  /** Newsletter aux candidats d'un ou plusieurs emplacements (ville · arrondissement · province). */
  candidates?: Candidate[]
  oppDe?: (c: Candidate) => Opportunity | null
  nEtapes?: number
  phases?: Phase[]
  onFlash?: (ok: boolean, t: string) => void
  onEditeurNl?: (editionId: number) => void
  smsPret?: boolean
  moi?: string
}) {
  const [items, setItems] = useState<Opportunity[]>([])
  // Dossiers d'implantation reliés (crm_loc_opp_id) : la modale lit leurs
  // chiffres au lieu de les ressaisir — zéro donnée redondante.
  const [impls, setImpls] = useState<ImplListItem[]>([])
  // FR · NL · EN : la langue des dossiers (préférence du poste, lue par l'assistant du dossier d'implantation).
  const [langDos, setLangDos] = useLangueDossier()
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
  const [bailEd, setBailEd] = useState<BailEd | null>(null)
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
  // Newsletter : emplacements cochés, validation « Réseau » de chaque fiche (null = pas encore lue)
  const geo = useGeoBe()
  const [coches, setCoches] = useState<Set<number>>(new Set())
  const [nlPour, setNlPour] = useState<Opportunity[] | null>(null)
  const [assistantNl, setAssistantNl] = useState(false)
  const [valides, setValides] = useState<Record<string, unknown> | null>(null)
  useEffect(() => { if (candidates) void lireReseau().then((r) => setValides(r?.valides ?? {})) }, [])
  const load = () => Promise.all([lireOpportunites().then((o) => { setLu(true); setLectureKo(o === null); if (o) setItems(o) }), listImplantations().then(setImpls)])
  useEffect(() => { void load() }, [])
  // Clé Google Maps (Paramètres) → active la recherche d'adresse géolocalisée.
  useEffect(() => { getSettings().then((s) => setMapsKey(s.mapsApiKey || '')) }, [])

  const set = (patch: Partial<Opportunity>) => setEditing((e) => (e ? { ...e, ...patch } : e))
  const resetFiles = () => { setPhotoFile(null); setPreFile(null); setFullFile(null) }
  const openNew = () => setAssistant(true)
  const openEdit = (o: Opportunity, reseau = false) => { setEditing({ ...o }); resetFiles(); setLocMsg(null); setReseauEd(null); setBailEd(null); setStoreNouveau(''); setValiderDefaut(reseau); void chargerZone(o.id) }
  const close = () => { setEditing(null); resetFiles(); setZoneEd(null); setReseauEd(null); setBailEd(null) }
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
    resetFiles(); setLocMsg(null); setReseauEd(null); setBailEd(null); setStoreNouveau(nouveau.storeId); setValiderDefaut(true); void chargerZone(undefined)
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
      const contact = { proprietaire: reseauEd.proprietaire.trim(), contactEmail: reseauEd.contactEmail.trim(), contactTel: reseauEd.contactTel.trim() }
      const r = reseauEd.valider
        ? await validerReseau({ cle, cp: (editing.postalCode ?? '').trim(), potentiel: pot, storeId: reseauEd.storeId, clients, statut: reseauEd.storeId ? '' : reseauEd.statut, ...contact })
        : await validerReseau({ cle, storeId: reseauEd.storeId, lienSeul: true, clients, statut: reseauEd.storeId ? '' : reseauEd.statut, ...contact })
      if (!r.d) echecs.push(`Réseau : ${r.erreur}`)
      else if (!reseauEd.valider && reseauEd.etaitValide && !(await retirerValidationReseau(cle))) echecs.push('Réseau : validation non retirée')
    }
    // Bail commercial : le même « Enregistrer » (sans date de prise d'effet = retiré).
    if (id != null && bailEd?.modifie && (bailEd.debut || bailEd.existait)) {
      const r = await ecrireBail(id, { debut: bailEd.debut, dureeAns: Number(bailEd.dureeAns) || 9, loyer: bailEd.loyer ? Number(bailEd.loyer) : null,
        preavisMois: Number(bailEd.preavisMois) || 6, indexation: bailEd.indexation, prevenir: bailEd.prevenir, note: bailEd.note })
      if (!r.d) echecs.push(`Bail : ${r.erreur}`)
      else setBailEd((b) => b && { ...b, modifie: false, existait: !!b.debut })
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
  // Newsletter (client, 11 nov. 2026) : un emplacement précis doit être VALIDÉ pour le réseau (code postal et CA,
  // fiche → bloc Réseau) ; une zone (province, région) s'écrit sans. Nombre de candidats = ceux de son arrondissement.
  const nlActif = !!(candidates && oppDe && geo)
  const nlValide = (o: Opportunity) => o.nature === 'zone' || !!(valides && (valides as Record<string, unknown>)[String(o.id)])
  const nCandArr = useMemo(() => {
    const m = new Map<number, number>()
    if (!candidates || !oppDe || !geo) return m
    for (const o of items) m.set(o.id, candidatsRelies(geo, [o], 'arr', candidates, oppDe, false).length)
    return m
  }, [items, candidates, oppDe, geo])
  const cochesOpps = items.filter((o) => coches.has(o.id))
  const nCoches = cochesOpps.length && geo && candidates && oppDe ? candidatsRelies(geo, cochesOpps, 'arr', candidates, oppDe, false).length : 0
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
          <label style={{ display: 'inline-flex', alignItems: 'center', gap: 7, fontSize: '12.5px', color: '#5C5852', cursor: 'pointer' }}>
            <input type="checkbox" checked={showArchived} onChange={(e) => setShowArchived(e.target.checked)} /> Voir les archivés
          </label>
          {candidates && oppDe && (
            <button type="button" onClick={() => setAssistantNl(true)} title="Générer de nouveaux emplacements, les valider et prévenir les candidats (e-mail, SMS)"
              style={{ ...btn(), padding: '10px 16px', fontSize: '13.5px' }}>✦ Assistant nouveaux emplacements</button>
          )}
          <button onClick={openNew} style={{ display: 'inline-flex', alignItems: 'center', gap: 7, background: ACCENT, color: '#fff', border: 'none', borderRadius: 8, padding: '10px 18px', fontSize: '13.5px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }}>+ Ajouter un emplacement</button>
        </div>
      </div>

      <div style={{ background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, overflow: 'hidden', boxShadow: 'none' }}>
        {items.some((o) => o.ready === false) && (
          <div style={{ background: '#F9EEF0', borderBottom: '1px solid rgba(141,29,44,.16)', padding: '12px 18px', fontSize: '12.5px', lineHeight: 1.5, color: '#5C5852' }}>
            <b style={{ color: ACCENT, fontWeight: 400 }}>Migration à passer.</b> Importez <code style={{ fontSize: '11.5px', background: '#EDE7DE', borderRadius: 4, padding: '1px 5px' }}>app/db/schema-reference.sql</code> (colonne <code style={{ fontSize: '11.5px' }}>on_landing</code> de <code style={{ fontSize: '11.5px' }}>crm_cd_opportunities</code>).
          </div>
        )}
        {lectureKo && (
          <div style={{ padding: '18px 22px', textAlign: 'center', color: '#9B2C2C', fontSize: '13.5px' }}>
            Les emplacements n'ont pas pu être lus — rien n'est perdu.{' '}
            <button type="button" onClick={() => void load()} style={{ border: 'none', background: 'none', padding: 0, color: '#8D1D2C', fontWeight: 400, textDecoration: 'underline', cursor: 'pointer', fontFamily: 'inherit', fontSize: 'inherit' }}>Réessayer</button>
          </div>
        )}
        {nlActif && cochesOpps.length > 0 && (
          <div className="crm-emp-selbar" style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '11px 18px', background: '#F6EDEE', borderBottom: '1px solid rgba(141,29,44,.16)', color: ACCENT, fontSize: 13, flexWrap: 'wrap' }}>
            <span style={{ flex: 1, minWidth: 0 }}>{cochesOpps.length} emplacement{cochesOpps.length > 1 ? 's' : ''} sélectionné{cochesOpps.length > 1 ? 's' : ''} · {cochesOpps.map((o) => o.city).join(', ')}</span>
            <button type="button" onClick={() => setCoches(new Set())} style={{ ...btn(), color: '#5C5852' }}>Tout désélectionner</button>
            <button type="button" onClick={() => setNlPour(cochesOpps)} style={{ ...btn(), background: ACCENT, color: '#fff', borderColor: ACCENT }}>✉ Newsletter aux candidats de ces lieux · {nCoches}</button>
          </div>
        )}
        {!lu && <div style={{ padding: '28px 22px', textAlign: 'center', color: '#7A736A', fontSize: '13.5px' }}>Lecture des emplacements…</div>}
        {lu && !lectureKo && visible.length === 0 && <div style={{ padding: '28px 22px', textAlign: 'center', color: '#B8B2A8', fontSize: '13.5px' }}>Aucun emplacement.</div>}
        {visible.map((o, i) => (
          <div key={o.id} className="crm-emp-row" style={{ display: 'flex', alignItems: 'center', gap: 14, padding: '13px 18px', borderTop: i ? '1px solid rgba(34,34,34,.06)' : 'none', opacity: o.archived && !o.assignedCandidateId ? 0.55 : 1 }}>
            {nlActif && (
              <input type="checkbox" className="crm-emp-cb" aria-label={`Choisir ${o.city}`} checked={coches.has(o.id)} disabled={!nlValide(o)}
                title={nlValide(o) ? 'Choisir pour une newsletter' : 'Validez d’abord le code postal et le CA potentiel (Éditer → Réseau)'}
                onChange={(e) => setCoches((s) => { const n = new Set(s); if (e.target.checked) n.add(o.id); else n.delete(o.id); return n })}
                style={{ width: 16, height: 16, flex: '0 0 auto', accentColor: ACCENT, cursor: nlValide(o) ? 'pointer' : 'default' }} />
            )}
            <span className="crm-emp-photo" style={{ width: 52, height: 52, flex: '0 0 auto', borderRadius: 10, background: o.photo ? `center/cover no-repeat url("${o.photo}")` : '#EDE7DE', display: 'flex', alignItems: 'center', justifyContent: 'center', color: '#B8B2A8', fontSize: '10px' }}>{o.photo ? '' : 'photo'}</span>
            <div className="crm-emp-txt" style={{ flex: 1, minWidth: 0 }}>
              <div className="crm-emp-nom" style={{ fontSize: '14.5px', fontWeight: 400, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{o.city} — {o.spot}</div>
              <div style={{ fontSize: '12px', color: '#7A736A', marginTop: 2 }}>{[o.surface, o.completion].filter(Boolean).join(' · ') || '—'}{o.archived && !o.assignedCandidateId ? ' · archivé' : ''}</div>
            </div>
            {/* Langue du lieu : colonne de largeur FIXE (les badges restent alignés d'une ligne à l'autre). */}
            <span style={{ width: 56, flex: '0 0 auto', display: 'inline-flex', justifyContent: 'center' }}><BadgeLangue cp={o.postalCode} nom={o.city} /></span>
            {/* Zone de développement ou emplacement précis (client, 5 nov. 2026) : l'interrupteur ; un emplacement a son
                dossier d'implantation, rempli par l'assistant (« Dossier d'implantation › »). Colonne de largeur FIXE. */}
            {(() => {
              const empl = (o.nature ?? 'emplacement') !== 'zone'
              const impl = impls.find((x) => x.oppId === o.id)
              return (
                <span className="crm-emp-nature" style={{ display: 'inline-flex', alignItems: 'center', gap: 10, flex: '0 0 auto', width: 300 }}>
                  <button role="switch" aria-checked={empl} onClick={() => void basculerNature(o)}
                    title={empl ? 'Emplacement précis : il a son dossier d’implantation. Cliquer pour en faire une zone de développement.' : 'Zone de développement (province, région…) : pas de dossier d’implantation. Cliquer pour en faire un emplacement précis.'}
                    style={{ position: 'relative', width: 46, height: 27, flex: '0 0 auto', borderRadius: 999, border: 'none', cursor: 'pointer', background: empl ? ACCENT : '#E6E0D8', transition: 'background .15s' }}>
                    <span style={{ position: 'absolute', top: 3, left: empl ? 22 : 3, width: 21, height: 21, borderRadius: '50%', background: '#fff', boxShadow: '0 1px 3px rgba(0,0,0,.2)', transition: 'left .15s' }} />
                  </button>
                  <span style={{ width: 82, flex: '0 0 auto', fontSize: '12px', fontWeight: 400, color: empl ? '#1C1A17' : '#7A736A' }}>{empl ? 'Emplacement' : 'Zone'}</span>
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
            <span style={{ width: 150, flex: '0 0 auto', display: 'flex', flexDirection: 'column', alignItems: 'center', gap: 4 }}>
              {o.assignedCandidateId
                ? <span title={`Attribué le ${(o.assignedAt || '').slice(0, 10)} — fermé aux autres candidats · ${o.assignedName || ''}`} style={{ fontSize: '11px', fontWeight: 400, color: '#1A6629', background: '#E7F2EA', borderRadius: 8, padding: '4px 11px', whiteSpace: 'nowrap', maxWidth: '100%', overflow: 'hidden', textOverflow: 'ellipsis' }}>★ {o.assignedName || 'Attribué'}</span>
                : <span style={kindStyle(o.kind)}>{kindLabel(o.kind)}</span>}
              {/* Réseau (validé ou non) et candidats de son arrondissement : sous le type, sans colonne de plus */}
              {nlActif && (
                <span className="crm-emp-nl" style={{ fontSize: 11, whiteSpace: 'nowrap', color: '#7A736A' }}
                  title="Code postal et CA potentiel validés pour le réseau (Éditer → Réseau) · candidats de son arrondissement (dossiers ouverts)">
                  {o.nature !== 'zone' && <span style={{ color: valides === null ? '#B8B2A8' : nlValide(o) ? '#3F7A52' : '#B0792A' }}>{valides === null ? '…' : nlValide(o) ? '✓ validé' : 'à valider'} · </span>}
                  {nCandArr.get(o.id) ?? 0} candidat{(nCandArr.get(o.id) ?? 0) > 1 ? 's' : ''}
                </span>
              )}
            </span>
            <span style={{ width: 104, flex: '0 0 auto' }}>
              {o.kind === 'avail' && !o.archived && (
                <label
                  title="Proposé dans la liste « Emplacement souhaité » du formulaire de la page franchise"
                  style={{ display: 'inline-flex', alignItems: 'center', gap: 7, cursor: o.ready === false ? 'default' : 'pointer', opacity: o.ready === false ? 0.5 : 1, whiteSpace: 'nowrap' }}
                >
                  <input type="checkbox" checked={!!o.onLanding} disabled={o.ready === false} onChange={() => toggleLanding(o)} style={{ width: 15, height: 15, accentColor: ACCENT, cursor: o.ready === false ? 'default' : 'pointer' }} />
                  <span style={{ fontSize: '12px', fontWeight: 400, color: o.onLanding ? '#1A6629' : '#7A736A' }}>Sur le site</span>
                </label>
              )}
            </span>
            <div className="crm-emp-actions" style={{ display: 'flex', gap: 6, flex: '0 0 auto', width: nlActif ? 266 : 226, justifyContent: 'flex-end', alignItems: 'center' }}>
              {nlActif && (
                <button type="button" disabled={!nlValide(o)} onClick={() => setNlPour([o])} aria-label={`Newsletter aux candidats de ${o.city}`}
                  title={nlValide(o) ? 'Newsletter aux candidats de la ville, de l’arrondissement ou de la province' : 'Validez d’abord le code postal et le CA potentiel (Éditer → Réseau)'}
                  style={{ width: 34, height: 32, flex: '0 0 auto', borderRadius: 8, border: `1px solid ${nlValide(o) ? ACCENT : '#E6E0D8'}`, background: '#fff', color: nlValide(o) ? ACCENT : '#B8B2A8', cursor: nlValide(o) ? 'pointer' : 'default', fontSize: 15, fontFamily: 'inherit', padding: 0 }}>✉</button>
              )}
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
          <div style={{ position: 'relative', width: '100%', maxWidth: 1240, background: '#FFFFFF', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: 26, boxShadow: '0 30px 60px -20px rgba(0,0,0,.4)' }}>
            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 18 }}>
              <div style={{ fontSize: '19px', fontWeight: 400 }}>{editing.id ? 'Éditer l’emplacement' : 'Nouvel emplacement'}</div>
              <button onClick={close} aria-label="Fermer" style={{ ...btn(), fontSize: '16px' }}>✕</button>
            </div>

            <div className="crm-empl-cols">
            <div>
            <div style={{ display: 'flex', gap: 14, marginBottom: 16 }}>
              <div style={{ width: 96, height: 96, flex: '0 0 auto', borderRadius: 12, border: '1px solid rgba(34,34,34,.12)', background: previewUrl ? `center/cover no-repeat url("${previewUrl}")` : '#EDE7DE', display: 'flex', alignItems: 'center', justifyContent: 'center', color: '#B8B2A8', fontSize: '11px' }}>{previewUrl ? '' : 'aperçu'}</div>
              <div style={{ flex: 1, minWidth: 0, display: 'flex', flexDirection: 'column', justifyContent: 'center', gap: 8 }}>
                <label style={label}>Photo</label>
                <input ref={fileRef} type="file" accept="image/*" onChange={(e) => setPhotoFile(e.target.files?.[0] ?? null)} style={{ fontSize: '12.5px' }} />
                <span style={{ fontSize: '11px', color: '#B8B2A8' }}>JPG/PNG/WebP, 5 Mo max.</span>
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
                  <div style={{ gridColumn: '1 / -1', background: '#FBF9F5', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: '13px 15px' }}>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 10 }}>
                      <span style={{ fontSize: '12px', fontWeight: 400, color: '#5C5852' }}>🏗 Chiffres du dossier d'implantation <span style={{ color: '#B8B2A8', fontWeight: 400 }}>· {impl.code}</span></span>
                      {onOpenImplantation && (
                        <button onClick={() => onOpenImplantation(impl.id)}
                          style={{ marginLeft: 'auto', border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '6px 14px', fontSize: '11.5px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT, flex: '0 0 auto' }}>
                          Ouvrir l'implantation →
                        </button>
                      )}
                    </div>
                    <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '8px 14px' }}>
                      {vals.map(([l, v]) => (
                        <div key={l} style={{ display: 'flex', justifyContent: 'space-between', gap: 8, fontSize: '12.5px' }}>
                          <span style={{ color: '#7A736A' }}>{l}</span><b style={{ whiteSpace: 'nowrap' }}>{v}</b>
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
                style={{ border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '7px 14px', fontSize: '12.5px', fontWeight: 400, cursor: locBusy ? 'default' : 'pointer', fontFamily: 'inherit', opacity: locBusy ? 0.6 : 1 }}>
                {locBusy ? 'Localisation…' : '📍 Localiser par le code postal'}
              </button>
              {locMsg && <span style={{ fontSize: '12px', fontWeight: 400, color: locMsg.ok ? '#1A6629' : '#9B2C2C' }}>{locMsg.t}</span>}
              {editing.lat != null && editing.lng != null && (
                <a href={`https://www.google.com/maps/search/?api=1&query=${editing.lat},${editing.lng}`} target="_blank" rel="noreferrer" style={{ fontSize: '12px', color: ACCENT, fontWeight: 400 }}>Voir sur Google Maps ↗</a>
              )}
            </div>

            {/* Réseau · annexe 6 du DIP : boutique du Cockpit, code postal et CA potentiel validés */}
            <div style={{ borderTop: '1px solid rgba(34,34,34,.08)', margin: '18px 0 0', paddingTop: 16 }}>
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
            {/* Bail commercial : dates de la loi de 1951 calculées, alertes (Réseau → Échéances des baux) */}
            <div style={{ borderTop: '1px solid rgba(34,34,34,.08)', margin: '18px 0 0', paddingTop: 16 }}>
              <BlocBail oppId={editing.id} valeur={bailEd} onChange={setBailEd} aExploitant={!!reseauEd?.contactEmail.trim()} />
            </div>
            {/* Études de marché (PDF) attachées à l'emplacement */}
            <div style={{ borderTop: '1px solid rgba(34,34,34,.08)', margin: '18px 0 0', paddingTop: 16 }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 10 }}>
                <span style={{ flex: 1, fontSize: '12px', color: '#5C5852', fontWeight: 400 }}>Études de marché (PDF)</span>
                <a href={scoutingUrl({ lat: editing.lat, lng: editing.lng, cp: editing.postalCode ?? '', lieu: [editing.city, editing.spot].filter(Boolean).join(' — ') })} target="_blank" rel="noopener noreferrer"
                  title="Ouvre l’Étude de faisabilité (Scouting) sur ce lieu dans un nouvel onglet : « PDF » télécharge le dossier d’implantation — à déposer ici comme pré-étude."
                  style={{ border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '6px 11px', fontSize: '12px', fontWeight: 400, textDecoration: 'none', whiteSpace: 'nowrap' }}>🔎 Étude de faisabilité ↗</a>
              </div>
              <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                <MarketFile title="Pré-étude de marché" tag="Annexe 4 du DIP" url={editing.marketPre} pending={preFile} onPick={setPreFile} onClear={() => clearMarket('pre')} />
                <MarketFile title="Étude de marché complète" url={editing.marketFull} pending={fullFile} onPick={setFullFile} onClear={() => clearMarket('full')} />
                <MarketFile title="Étude de marché certifiée" tag="Annexe du contrat" url={editing.marketCert} pending={certFile} onPick={setCertFile} onClear={() => clearMarket('cert')} />
              </div>
            </div>
            {/* Présentation du point de vente (photos pour le DIP) et pré-plan d'architecte : enregistrés tout de suite dans 📁 Fichiers */}
            {!!editing.id && (
              <div style={{ borderTop: '1px solid rgba(34,34,34,.08)', margin: '18px 0 0', paddingTop: 16 }}>
                <DocumentsEmplacement oppId={editing.id as number} />
              </div>
            )}
            </div>
            {zoneEd
              ? <ZoneChalandise nom={(editing.city ?? '').trim()} centre={editing.lat != null && editing.lng != null ? [editing.lat, editing.lng] : null}
                  cps={zoneEd.cps} exclusif={zoneEd.exclusif} autres={zones.filter((z) => z.oppId !== editing.id)}
                  onChange={(cps, exclusif) => setZoneEd({ cps, exclusif, modifiee: true })} />
              : <div style={{ border: '1px solid #E6E0D8', borderRadius: 12, padding: 16, fontSize: '12.5px', color: zoneKo ? '#9B2C2C' : '#7A736A' }}>
                  {zoneKo ? <>⚠ La zone de chalandise n’a pas pu être lue. <button onClick={() => void chargerZone(editing.id)} style={{ border: 'none', background: 'none', color: ACCENT, fontWeight: 400, cursor: 'pointer', fontFamily: FONT }}>Réessayer</button></> : 'Zone de chalandise…'}
                </div>}
            </div>

            <div style={{ display: 'flex', gap: 10, marginTop: 22 }}>
              <button onClick={save} disabled={busy} style={{ flex: 1, background: ACCENT, color: '#fff', border: 'none', borderRadius: 8, padding: 13, fontSize: '14px', fontWeight: 400, cursor: busy ? 'default' : 'pointer', opacity: busy ? 0.7 : 1, fontFamily: FONT }}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button>
              <button onClick={close} style={{ background: 'none', border: '1px solid rgba(34,34,34,.15)', color: '#5C5852', borderRadius: 8, padding: '13px 22px', fontSize: '14px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }}>Annuler</button>
            </div>
          </div>
        </div>
      )}
      {assistant && <NouvelEmplacement kinds={KINDS} mapsKey={mapsKey} onClose={() => setAssistant(false)} onCree={() => void load()} />}
      {assistantNl && candidates && oppDe && (
        <AssistantEmplacements opportunities={items} candidates={candidates} oppDe={oppDe} nEtapes={nEtapes ?? 14} phases={phases ?? []} kinds={KINDS}
          smsPret={!!smsPret} moi={moi ?? ''} onFerme={() => { setAssistantNl(false); void load(); void lireReseau().then((r) => setValides(r?.valides ?? {})) }}
          onFlash={(ok, t) => (onFlash ? onFlash(ok, t) : window.alert(t))} onMaj={() => void load()} />
      )}
      {nlPour && geo && candidates && oppDe && (
        <NewsletterEmplacements opps={nlPour} geo={geo} candidates={candidates} oppDe={oppDe} nEtapes={nEtapes ?? 14} phases={phases ?? []}
          onFerme={() => setNlPour(null)} onFlash={(ok, t) => (onFlash ? onFlash(ok, t) : window.alert(t))}
          onEditeur={onEditeurNl ? (id) => { setNlPour(null); onEditeurNl(id) } : undefined} />
      )}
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
    <div style={{ display: 'flex', alignItems: 'center', gap: 10, background: '#fff', border: '1px solid rgba(34,34,34,.12)', borderRadius: 12, padding: '10px 12px' }}>
      <span style={{ width: 34, height: 34, flex: '0 0 auto', borderRadius: 8, background: '#EDE7DE', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 15 }}>📄</span>
      <div style={{ flex: 1, minWidth: 0 }}>
        <div style={{ fontSize: '13px', fontWeight: 400, color: '#1C1A17', display: 'flex', alignItems: 'center', gap: 8 }}>{title}
          {tag && <span style={{ fontSize: 10.5, fontWeight: 400, color: '#5C5852', background: '#EDE7DE', borderRadius: 6, padding: '2px 6px', whiteSpace: 'nowrap' }}>{tag}</span>}</div>
        <div style={{ fontSize: '11.5px', color: '#7A736A', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
          {pending
            ? `${pending.name} — à enregistrer`
            : url
              ? <a href={url} target="_blank" rel="noreferrer" style={{ color: '#2E5FA6', fontWeight: 400, textDecoration: 'none' }}>Voir le PDF ↗</a>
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
  return { background: '#fff', border: '1px solid rgba(34,34,34,.14)', color: '#5C5852', borderRadius: 8, padding: '6px 11px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }
}
