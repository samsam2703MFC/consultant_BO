/**
 * Écran « Leads » — les demandes arrivées par les formulaires de prospects
 * Facebook / Instagram (Meta Lead Ads). Demande client : « dans le menu mettre
 * Lead, là un bouton rafraîchir et mettre le mapping formulaire sous forme de
 * liste à valider ».
 *
 * Quatre blocs, du geste quotidien au geste unique :
 *  · « ↻ Rafraîchir » : le rattrapage horaire du cron, tout de suite (trois
 *    jours) — silencieux tant que le rattrapage automatique n'a pas démarré ;
 *  · « Formulaires à valider » : la langue et l'emplacement de chaque
 *    formulaire, ligne par ligne. Une suggestion n'est jamais enregistrée
 *    d'office : elle attend « Valider » ;
 *  · « Derniers leads reçus » : le journal, avec la fiche de chacun (clic =
 *    la fiche, seule surface où l'on agit sur un candidat) ;
 *  · « Importer l'historique » : une fois, au branchement.
 * La CONNEXION (jetons, adresse de rappel, destinataires) reste dans
 * Paramètres → Intégrations : un réglage, un seul endroit.
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import { metaRefresh, metaSync, metaJournal, metaForms, saveSettings, type AiSettings, type MetaBilan, type MetaLeadLog, type MetaForm, type MetaFormCfg, type MetaEmplacement } from './api'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

const eyebrow: React.CSSProperties = { fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: 0 }
const h1: React.CSSProperties = { fontSize: '30px', fontWeight: 400, letterSpacing: '-.02em', margin: '4px 0 0' }
const card: React.CSSProperties = { background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '18px 20px', marginBottom: 18 }
const titre: React.CSSProperties = { fontSize: '15.5px', fontWeight: 600, color: '#232220', margin: 0 }
const sousTitre: React.CSSProperties = { fontSize: '12.5px', color: '#8A847C', margin: '3px 0 0', lineHeight: 1.55 }
const groupe: React.CSSProperties = { fontSize: '11px', letterSpacing: '.12em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 700 }
const btn: React.CSSProperties = { background: '#fff', border: '1px solid rgba(35,34,32,.14)', color: '#5C5950', borderRadius: 8, padding: '7px 13px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }
const primary: React.CSSProperties = { background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '9px 18px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }
const lien: React.CSSProperties = { border: 'none', background: 'none', padding: 0, color: ACCENT, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', fontSize: 'inherit', textDecoration: 'underline' }
const mini: React.CSSProperties = { border: 'none', background: '#F1ECE4', borderRadius: 7, padding: '3px 9px', cursor: 'pointer', fontFamily: 'inherit', fontSize: '12px', color: '#5C5950' }
const sel: React.CSSProperties = { boxSizing: 'border-box', fontFamily: FONT, color: '#232220', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, flex: '0 0 auto', padding: '6px 8px', fontSize: '12.5px' }
/** Pastille de largeur fixe : toujours rendue, même vide, pour que les
 *  colonnes restent alignées d'une ligne à l'autre (règle d'interface). */
const pill = (w: number, bg: string, fg: string): React.CSSProperties => ({ flex: '0 0 auto', width: w, boxSizing: 'border-box', textAlign: 'center', fontSize: '10.5px', fontWeight: 700, background: bg, color: fg, borderRadius: 999, padding: '3px 6px', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' })
const vide = (w: number): React.CSSProperties => ({ flex: '0 0 auto', width: w, textAlign: 'center', color: '#CFC8BC', fontSize: '12px' })

/** Statut d'un lead au journal (table fl_meta_leads de l'API franchise). */
const META_STATUT: Record<string, [string, string, string]> = {
  ok: ['✓ fiche créée', '#E7F2EA', '#1A6629'],
  existant: ['déjà suivi', '#F1ECE4', '#5C5950'],
  erreur: ['erreur', '#FBEEEF', '#9B2C2C'],
  // Terminal : pas d'adresse valide, donc pas de fiche, et jamais retenté.
  // L'équipe a reçu le numéro par e-mail ; il est aussi rappelé ici.
  sans_email: ['sans e-mail', '#FBEEEF', '#9B2C2C'],
  recu: ['en cours', '#EEF3FA', '#2E5E8C'],
  encours: ['en cours', '#EEF3FA', '#2E5E8C'],
}
/** Langues qu'on peut imposer à un formulaire ('' = celle déclarée chez Meta). */
const META_LANGUES: [Exclude<MetaFormCfg['lang'], ''>, string][] = [['fr', 'Français'], ['nl', 'Nederlands'], ['en', 'English']]

/** « AAAA-MM-JJ HH:MM:SS » → « JJ/MM HH:MM ». */
const quand = (v: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(v); return m ? `${m[3]}/${m[2]} ${m[4]}:${m[5]}` : v }
const pl = (n: number, un: string, plusieurs: string) => (n > 1 ? plusieurs : un)

/**
 * Où en est un formulaire :
 *  · langue  — déclaré en anglais chez Meta et laissé à « Langue de Meta » :
 *    le cas des formulaires français déclarés en_US. Jamais vert, jamais dans
 *    « Tout valider » : la langue se choisit sur la ligne ;
 *  · nouveau — aucun réglage enregistré (la suggestion n'est pas retenue) ;
 *  · perdu   — l'emplacement enregistré n'est plus actif (archivé, attribué) ;
 *  · modifie — retouché depuis l'enregistrement ;
 *  · valide  — enregistré, inchangé.
 */
type Statut = 'langue' | 'nouveau' | 'perdu' | 'modifie' | 'valide'
const STATUT_PILL: Record<Statut, [string, string, string, string]> = {
  langue: ['à valider', '#FFF4E0', '#9A5B00', 'Déclaré en anglais chez Meta : choisissez la langue sur la ligne.'],
  nouveau: ['à valider', '#FFF4E0', '#9A5B00', "Rien d'enregistré : ses leads suivent la langue de Meta, sans emplacement."],
  perdu: ['à valider', '#FFF4E0', '#9A5B00', "Son emplacement n'est plus actif : choisissez-en un autre (ou « aucun ») puis validez."],
  modifie: ['modifié', '#F1ECE4', '#5C5950', 'Retouché depuis la dernière validation : pas encore enregistré.'],
  valide: ['✓ validé', '#E7F2EA', '#1A6629', 'Enregistré : ses prochains leads prennent ce réglage.'],
}

export default function Leads({ settings, onSettings, onOuvrirFiche, onReglages, onFichesChangees }: {
  settings: AiSettings
  onSettings: (s: AiSettings) => void
  /** Ouvre la fiche du candidat (e-mail) — la fiche reste la seule surface d'action. */
  onOuvrirFiche: (email: string) => void
  onReglages: (t: 'integrations' | 'general') => void
  /** Des fiches ont pu être créées côté serveur : relire l'état du CRM. */
  onFichesChangees: () => void
}) {
  const configure = !!settings.metaConfigured
  const rattrapageOuvert = !!settings.metaCronOuvert

  /* ---------- Derniers leads reçus ---------- */
  const [journal, setJournal] = useState<MetaLeadLog[] | null>(null)
  const [filtre, setFiltre] = useState<'tous' | 'rappeler' | 'erreurs'>('tous')
  const rechargerJournal = () => { void metaJournal().then(setJournal) }
  useEffect(() => { rechargerJournal() }, [])

  /* ---------- Rafraîchir ---------- */
  const [rafraichit, setRafraichit] = useState(false)
  const [bilan, setBilan] = useState<(MetaBilan & { a: string }) | null>(null)

  /* ---------- Formulaires à valider ---------- */
  const [data, setData] = useState<{ forms: MetaForm[]; emplacements: MetaEmplacement[] } | null>(null)
  const [lecture, setLecture] = useState(false)
  const [erreurForms, setErreurForms] = useState<string | null>(null)
  /** Réglage ENREGISTRÉ de chaque formulaire (null = jamais validé). */
  const [ref, setRef] = useState<Record<string, MetaFormCfg | null>>({})
  /** Ce que l'écran montre (suggestion comprise) — ce que « Valider » enverra. */
  const [choix, setChoix] = useState<Record<string, MetaFormCfg>>({})
  /** Emplacement enregistré devenu inactif : dit, jamais effacé en silence. */
  const [perdu, setPerdu] = useState<Record<string, string | null>>({})
  /** Lignes retouchées depuis la lecture : « Actualiser la liste » les garde. */
  const [touche, setTouche] = useState<Set<string>>(new Set())
  /** Emplacements refusés par le serveur depuis la lecture (attribués entre-temps). */
  const [inactifs, setInactifs] = useState<Set<number>>(new Set())
  // Un enregistrement à la fois : le serveur fusionne (lecture puis écriture du
  // réglage) ; deux « Valider » en vol, le second pouvait effacer le premier.
  const [valide, setValide] = useState(false)
  const [msgForms, setMsgForms] = useState<{ ok: boolean; text: string } | null>(null)
  const choixRef = useRef(choix); choixRef.current = choix
  const toucheRef = useRef(touche); toucheRef.current = touche

  const chargerFormulaires = async () => {
    setLecture(true); setErreurForms(null)
    const r = await metaForms()
    setLecture(false)
    if (!r.ok) { setErreurForms(r.error); return }
    const nRef: Record<string, MetaFormCfg | null> = {}
    const nChoix: Record<string, MetaFormCfg> = {}
    const nPerdu: Record<string, string | null> = {}
    for (const f of r.forms) {
      nRef[f.id] = f.saved ? { lang: f.lang, oppId: f.oppId } : null
      // Jamais validé : l'emplacement que son nom désigne est PRÉREMPLI, rien
      // n'est retenu avant « Valider ».
      nChoix[f.id] = !f.saved && f.suggestion ? { lang: f.lang, oppId: f.suggestion.oppId } : { lang: f.lang, oppId: f.oppId }
      nPerdu[f.id] = f.oppPerdu ?? null
    }
    // Relire la liste ne jette pas ce qu'on était en train de régler : les
    // lignes retouchées et toujours listées gardent leur saisie.
    const gardees = [...toucheRef.current].filter((id) => id in nChoix && choixRef.current[id])
    for (const id of gardees) nChoix[id] = choixRef.current[id]
    setData({ forms: r.forms, emplacements: r.emplacements })
    setRef(nRef); setChoix(nChoix); setPerdu(nPerdu); setTouche(new Set(gardees)); setInactifs(new Set())
    setMsgForms(gardees.length ? { ok: true, text: `Liste relue chez Meta — ${gardees.length} ${pl(gardees.length, 'modification non validée conservée', 'modifications non validées conservées')}.` } : null)
  }
  // Chargée d'office à l'ouverture : c'est la liste à valider, pas une option.
  useEffect(() => { if (configure) void chargerFormulaires() }, [configure])

  const statutDe = (f: MetaForm): Statut => {
    const c = choix[f.id] ?? { lang: '', oppId: null }
    const r = ref[f.id] ?? null
    if (/^en/i.test(f.locale) && c.lang === '') return 'langue'
    if (r === null) return 'nouveau'
    if (r.lang !== c.lang || (r.oppId ?? null) !== (c.oppId ?? null)) return 'modifie'
    if (perdu[f.id] && c.oppId === null) return 'perdu'
    return 'valide'
  }
  const archive = (f: MetaForm) => f.status === 'ARCHIVED' || f.status === 'DELETED'
  /** Groupe d'après l'état ENREGISTRÉ : une ligne qu'on retouche ne saute pas. */
  const aValiderEnregistre = (f: MetaForm) => {
    const r = ref[f.id] ?? null
    return r === null || !!perdu[f.id] || (/^en/i.test(f.locale) && r.lang === '')
  }

  const changer = (id: string, p: Partial<MetaFormCfg>) => {
    setChoix((c) => ({ ...c, [id]: { ...(c[id] ?? { lang: '', oppId: null }), ...p } }))
    setTouche((t) => new Set(t).add(id))
    setMsgForms(null)
  }

  const valider = async (ids: string[]) => {
    if (!data || valide || ids.length === 0) return
    const envoi: Record<string, MetaFormCfg> = {}
    for (const id of ids) envoi[id] = choix[id] ?? { lang: '', oppId: null }
    setValide(true); setMsgForms(null)
    const r = await saveSettings({ metaForms: envoi })
    setValide(false)
    if (!r) { setMsgForms({ ok: false, text: "Échec de l'enregistrement — rien n'a été validé." }); return }
    const { warning, metaFormsRefus, ...frais } = r
    onSettings(frais)
    const reg = frais.metaForms ?? {}
    const nom = (id: string) => { const f = data.forms.find((x) => x.id === id); return `« ${f?.name || `Formulaire ${id}`} »` }
    const libelle = (opp: number) => data.emplacements.find((o) => o.id === opp)?.label || `n° ${opp}`
    // Emplacement refusé (attribué ou archivé depuis la lecture) : le serveur
    // n'enregistre pas ce formulaire, qui garde son réglage d'avant. La ligne
    // ne passe pas au vert : elle garde la langue choisie, perd l'emplacement,
    // et dit lequel n'est plus actif — la saisie reste à valider.
    const refuses = ids.filter((id) => (metaFormsRefus ?? []).includes(id))
    const faits = ids.filter((id) => !refuses.includes(id) && reg[id])
    setRef((prev) => { const n = { ...prev }; for (const id of faits) n[id] = { lang: reg[id].lang, oppId: reg[id].oppId ?? null }; return n })
    setChoix((prev) => {
      const n = { ...prev }
      for (const id of faits) n[id] = { lang: reg[id].lang, oppId: reg[id].oppId ?? null }
      for (const id of refuses) n[id] = { lang: envoi[id].lang, oppId: null }
      return n
    })
    // L'équipe a tranché : l'avertissement « n'est plus actif » s'efface, quel
    // que soit l'emplacement choisi — sauf pour un emplacement refusé à l'instant.
    setPerdu((prev) => {
      const n = { ...prev }
      for (const id of faits) n[id] = null
      for (const id of refuses) n[id] = libelle(envoi[id].oppId as number)
      return n
    })
    setTouche((prev) => { const n = new Set(prev); for (const id of faits) n.delete(id); for (const id of refuses) n.add(id); return n })
    if (refuses.length) setInactifs((prev) => { const n = new Set(prev); for (const id of refuses) n.add(envoi[id].oppId as number); return n })
    if (refuses.length) {
      const lieux = [...new Set(refuses.map((id) => `« ${libelle(envoi[id].oppId as number)} »`))]
      setMsgForms({ ok: false, text: `Rien n'a été enregistré pour ${refuses.map(nom).join(', ')} : ${lieux.join(', ')} ${pl(lieux.length, "n'est plus actif", 'ne sont plus actifs')} (archivé, attribué ou supprimé). Choisissez un autre emplacement, puis validez.`
        + (faits.length ? ` ${faits.length} autre${faits.length > 1 ? 's' : ''} formulaire${faits.length > 1 ? 's' : ''} validé${faits.length > 1 ? 's' : ''}.` : '') })
    } else if (warning) setMsgForms({ ok: false, text: warning })
    else setMsgForms({ ok: true, text: ids.length > 1 ? `${ids.length} formulaires validés — leurs prochains leads prennent ces réglages.` : `${nom(ids[0])} validé — ses prochains leads prennent ce réglage.` })
  }

  const lignes = useMemo(() => {
    if (!data) return null
    const parNom = (a: MetaForm, b: MetaForm) => (a.name || a.id).localeCompare(b.name || b.id, 'fr')
    const actifs = data.forms.filter((f) => !archive(f))
    return {
      aValider: actifs.filter(aValiderEnregistre).sort(parNom),
      valides: actifs.filter((f) => !aValiderEnregistre(f)).sort(parNom),
      archives: data.forms.filter(archive).sort((a, b) => Number(!aValiderEnregistre(a)) - Number(!aValiderEnregistre(b)) || parNom(a, b)),
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [data, ref, perdu])

  // « Tout valider » : les lignes actives à valider et toute ligne retouchée
  // (archivée comprise : une saisie ne se perd pas). Jamais une ligne dont la
  // langue reste à choisir — valider en bloc confirmerait l'anglais déclaré
  // chez Meta pour des formulaires français, l'erreur même que cet écran
  // existe pour attraper.
  const statuts: Record<string, Statut> = data ? Object.fromEntries(data.forms.map((f) => [f.id, statutDe(f)])) : {}
  const aEnvoyer = data ? data.forms.filter((f) => { const st = statuts[f.id]; return st === 'modifie' || ((st === 'nouveau' || st === 'perdu') && !archive(f)) }).map((f) => f.id) : []
  const langueAChoisir = data ? data.forms.filter((f) => statuts[f.id] === 'langue' && !archive(f)).length : 0
  // Formulaires ACTIFS dont le réglage n'est pas validé : leurs leads
  // prendraient la langue de Meta, sans emplacement. Les archivés ne reçoivent
  // plus rien, ils n'entrent pas dans le compte.
  const actifsNonValides = data ? data.forms.filter((f) => !archive(f) && statuts[f.id] !== 'valide').length : 0
  const avertirNonValides = (geste: string) => actifsNonValides === 0 || window.confirm(
    `${actifsNonValides} ${pl(actifsNonValides, 'formulaire actif n’est pas validé', 'formulaires actifs ne sont pas validés')} : les leads ${geste} maintenant prendront la langue déclarée chez Meta et n'auront pas l'emplacement de leur formulaire.\n\nContinuer quand même ?`)

  const rafraichir = async () => {
    if (rafraichit) return
    // Tant que le rattrapage automatique n'a pas démarré, Rafraîchir est
    // silencieux : rien ne part, mais la fiche garde la langue et l'emplacement
    // du moment.
    if (!rattrapageOuvert && !avertirNonValides('récupérés')) return
    setRafraichit(true); setBilan(null)
    const r = await metaRefresh()
    const t = new Date()
    setRafraichit(false)
    setBilan({ ...r, a: `${String(t.getHours()).padStart(2, '0')}:${String(t.getMinutes()).padStart(2, '0')}` })
    if (r.settings && r.settings.metaVerifyToken !== undefined) onSettings(r.settings)
    rechargerJournal(); onFichesChangees()
  }

  /* ---------- Importer l'historique ---------- */
  const [jours, setJours] = useState(7)
  // Import d'historique silencieux par défaut (décision client) : des leads
  // vieux de plusieurs semaines ne doivent pas recevoir un « Dossier reçu »
  // aujourd'hui, ni l'équipe une alerte par fiche.
  const [prevenir, setPrevenir] = useState(false)
  const [importe, setImporte] = useState(false)
  const [bilanImport, setBilanImport] = useState<MetaBilan | null>(null)
  const importer = async () => {
    if (importe || !avertirNonValides('importés')) return
    setImporte(true); setBilanImport(null)
    const r = await metaSync(jours, !prevenir)
    setImporte(false); setBilanImport(r)
    // Un import complet peut avoir démarré le rattrapage horaire : l'écran le dit.
    if (r.settings && r.settings.metaVerifyToken !== undefined) onSettings(r.settings)
    rechargerJournal(); onFichesChangees()
  }

  /* ---------- Santé du cron ---------- */
  // Le rattrapage automatique (et la relève, et les leads sans réponse) ne
  // dépend que de lui. Arrêté, rien ne le montrait ailleurs.
  const cronDernier = (settings.cronLastRun ?? '').trim()
  const cronT = cronDernier ? new Date(cronDernier.replace(' ', 'T')).getTime() : NaN
  const cronArrete = !cronDernier || !Number.isFinite(cronT) || Date.now() - cronT > 2 * 3600 * 1000
  const cronEchec = settings.metaCronResult && !settings.metaCronResult.ok ? settings.metaCronResult : null
  // Rattrapage horaire pas encore démarré : il attend l'import de l'historique
  // (ou trois jours après la première connexion), sinon il prendrait les leads
  // d'avant la connexion pour des leads en direct — accusé et alerte compris.
  const connecteT = settings.metaConnecteLe ? new Date(settings.metaConnecteLe.replace(' ', 'T')).getTime() : NaN
  const cronOuvreLe = Number.isFinite(connecteT) ? new Date(connecteT + 3 * 86400 * 1000).toLocaleDateString('fr-BE', { day: 'numeric', month: 'long' }) : null

  /* ---------- Journal filtré ---------- */
  const tous = journal ?? []
  const nRappeler = tous.filter((l) => l.status === 'sans_email').length
  const nErreurs = tous.filter((l) => l.status === 'erreur').length
  const affiches = filtre === 'rappeler' ? tous.filter((l) => l.status === 'sans_email') : filtre === 'erreurs' ? tous.filter((l) => l.status === 'erreur') : tous

  const ligneFormulaire = (f: MetaForm) => {
    const c = choix[f.id] ?? { lang: '', oppId: null }
    const st = statuts[f.id] ?? 'nouveau'
    const arch = archive(f)
    const [txt, bg, fg, aide] = STATUT_PILL[st]
    const suggere = ref[f.id] == null && f.suggestion && c.oppId === f.suggestion.oppId
    return (
      <div key={f.id} className="crm-frow" style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '9px 12px', borderBottom: '1px solid rgba(35,34,32,.05)', fontSize: '12px', opacity: arch ? 0.72 : 1 }}>
        <span className="crm-frow-nom" style={{ flex: '1 1 200px', minWidth: 0 }}>
          <span style={{ display: 'block', fontWeight: 600, color: arch ? '#8A847C' : '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }} title={f.name}>{f.name || `Formulaire ${f.id}`}</span>
          <span style={{ display: 'block', color: '#B8B2A8', fontSize: '11px' }}>n° {f.id}{arch ? ` · ${f.status === 'DELETED' ? 'supprimé' : 'archivé'} chez Meta` : ''}</span>
          {/* Langue laissée à Meta alors que Meta dit « anglais » : le cas des
              formulaires français déclarés en_US. */}
          {st === 'langue' && <span style={{ display: 'block', color: '#B4690E', fontSize: '11.5px', lineHeight: 1.4 }}>Déclaré en anglais chez Meta — vérifiez la langue (choisissez « English » s'il l'est vraiment).</span>}
          {perdu[f.id] && c.oppId === null && (
            <span style={{ display: 'block', color: '#9B2C2C', fontSize: '11.5px', lineHeight: 1.4 }}>« {perdu[f.id]} » n'est plus actif (archivé ou attribué) : ses leads n'y vont plus — choisissez un autre emplacement.</span>
          )}
          {suggere && <span style={{ display: 'block', color: '#9A5B00', fontSize: '11.5px', lineHeight: 1.4 }}>Emplacement suggéré d'après le nom : {f.suggestion!.label} — à confirmer.</span>}
        </span>
        {/* Colonnes de largeur fixe : locale Meta, langue, emplacement, statut, action. */}
        <span title="Langue déclarée chez Meta" style={pill(56, '#F1ECE4', '#8A847C')}>{f.locale || '—'}</span>
        <select aria-label={`Langue du formulaire ${f.name}`} style={{ ...sel, width: 176 }} value={c.lang} onChange={(e) => changer(f.id, { lang: e.target.value as MetaFormCfg['lang'] })}>
          <option value="">Langue de Meta ({f.metaLang})</option>
          {META_LANGUES.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
        </select>
        <select aria-label={`Emplacement du formulaire ${f.name}`} style={{ ...sel, width: 220 }} value={c.oppId ?? ''} onChange={(e) => changer(f.id, { oppId: e.target.value ? Number(e.target.value) : null })}>
          <option value="">— aucun —</option>
          {data!.emplacements.map((o) => <option key={o.id} value={o.id} disabled={inactifs.has(o.id)}>{o.label}{inactifs.has(o.id) ? ' (plus actif)' : ''}</option>)}
        </select>
        <span title={aide} style={pill(92, bg, fg)}>{txt}</span>
        <span style={{ flex: '0 0 auto', width: 84, textAlign: 'right' }}>
          {st !== 'valide' && (
            <button type="button" style={{ ...btn, padding: '5px 11px', opacity: valide || st === 'langue' ? 0.5 : 1, cursor: valide || st === 'langue' ? 'default' : 'pointer' }}
              disabled={valide || st === 'langue'} title={st === 'langue' ? "Choisissez d'abord la langue de ce formulaire." : 'Enregistrer ce formulaire seulement'}
              onClick={() => void valider([f.id])}>Valider</button>
          )}
        </span>
      </div>
    )
  }

  const resume = (b: MetaBilan) => {
    const parts: string[] = []
    if (b.crees) parts.push(`${b.crees} ${pl(b.crees, 'nouveau lead', 'nouveaux leads')}`)
    if (b.existants) parts.push(`${b.existants} déjà ${pl(b.existants, 'suivi', 'suivis')}`)
    if (b.sansEmail) parts.push(`${b.sansEmail} sans e-mail (à rappeler)`)
    if (b.erreurs) parts.push(`${b.erreurs} en erreur`)
    if (b.restants) parts.push(`${b.restants} pas encore ${pl(b.restants, 'examiné', 'examinés')} — relancez`)
    return parts
  }

  return (
    <div style={{ animation: 'crmUp .3s ease', fontFamily: FONT }}>
      {/* ---------- En-tête : Rafraîchir et santé de la réception ---------- */}
      <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 16, flexWrap: 'wrap', marginBottom: 14 }}>
        <div>
          <p style={eyebrow}>Prospection</p>
          <h1 style={h1}>Leads Facebook / Instagram</h1>
          <p style={{ fontSize: '14.5px', lineHeight: 1.6, color: '#8A847C', margin: '8px 0 0', maxWidth: '62ch' }}>
            Chaque formulaire rempli sur une publicité Meta devient une fiche, avec la langue et l'emplacement de son formulaire.
          </p>
        </div>
        <button style={{ ...primary, opacity: !configure || rafraichit ? 0.6 : 1, cursor: !configure || rafraichit ? 'default' : 'pointer' }} disabled={!configure || rafraichit}
          title="Relire chez Meta les leads des trois derniers jours qui ne seraient pas arrivés (webhook perdu)" onClick={() => void rafraichir()}>
          {rafraichit ? 'Lecture chez Meta…' : '↻ Rafraîchir'}
        </button>
      </div>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 5, marginBottom: 20, fontSize: '12.5px', lineHeight: 1.55 }}>
        {!configure && (
          <div style={{ color: '#9B2C2C' }}>
            Connexion Meta non réglée — <button type="button" style={lien} onClick={() => onReglages('integrations')}>Paramètres → Intégrations</button>.
          </div>
        )}
        {bilan && (bilan.ok ? (
          <div style={{ color: bilan.error || bilan.restants ? '#B4690E' : resume(bilan).length ? '#1A6629' : '#5C5950' }}>
            {(() => {
              const parts = resume(bilan)
              const recus = (bilan.crees ?? 0) + (bilan.existants ?? 0) + (bilan.sansEmail ?? 0)
              return <>
                {parts.length ? parts.join(' · ') : <>Rien de nouveau{bilan.vus ? <> — {bilan.vus} {pl(bilan.vus, 'lead des trois derniers jours, déjà reçu', 'leads des trois derniers jours, tous déjà reçus')}</> : null}</>}
                {bilan.silencieux && recus > 0 ? <> — rattrapage silencieux : aucun e-mail n'est parti (le rattrapage automatique n'a pas encore démarré)</> : null}
                {bilan.error ? <> — {bilan.error}</> : null}
                <span style={{ color: '#B8B2A8' }}> · à {bilan.a}</span>
              </>
            })()}
          </div>
        ) : <div style={{ color: '#9B2C2C' }}>Rafraîchissement impossible : {bilan.error}</div>)}
        {configure && !rattrapageOuvert && (
          <div style={{ color: '#B4690E' }}>
            Rattrapage automatique pas encore démarré : « Rafraîchir » est silencieux (aucun e-mail) jusqu'à l'import de l'historique (au moins 3 jours, en bas de page){cronOuvreLe ? <> ou jusqu'au {cronOuvreLe}, trois jours après la première connexion</> : null}.
          </div>
        )}
        {cronArrete && (
          <div style={{ color: '#9B2C2C' }}>
            ⚠ Le cron du serveur ne tourne pas (dernier passage : {cronDernier ? `le ${quand(cronDernier)}` : 'jamais'}) — le rattrapage automatique des leads perdus est arrêté ; « Rafraîchir » le fait à la main. Adresse à appeler toutes les 5 minutes : <button type="button" style={lien} onClick={() => onReglages('general')}>Paramètres généraux → Notifications</button>.
          </div>
        )}
        {cronEchec && (
          <div style={{ color: '#9B2C2C' }}>
            Dernier rattrapage automatique en échec{cronEchec.at ? ` (le ${quand(cronEchec.at)})` : ''} : {cronEchec.error || 'raison inconnue'}
          </div>
        )}
        {(settings.metaLastSync || !cronArrete) && (
          <div style={{ color: '#B8B2A8', fontSize: '11.5px' }}>
            {[settings.metaLastSync ? `dernier rattrapage : ${quand(settings.metaLastSync)}` : '', !cronArrete ? `cron : ${quand(cronDernier)}` : ''].filter(Boolean).join(' · ')}
          </div>
        )}
      </div>

      {/* ---------- Formulaires à valider ---------- */}
      {configure && (
        <div style={card}>
          <div style={{ display: 'flex', alignItems: 'flex-start', gap: 12, flexWrap: 'wrap' }}>
            <div style={{ flex: '1 1 320px', minWidth: 0 }}>
              <h2 style={titre}>Formulaires à valider</h2>
              <p style={sousTitre}>Chaque lead prend la langue et l'emplacement de son formulaire. Une réponse du candidat à la question « Quel emplacement ? » l'emporte toujours. Rien n'est retenu avant « Valider ».</p>
            </div>
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, flex: '0 0 auto' }}>
              <button type="button" style={mini} disabled={lecture || valide} onClick={() => void chargerFormulaires()}>{lecture ? 'Lecture chez Meta…' : 'Actualiser la liste'}</button>
              {aEnvoyer.length > 0 && (
                <button style={{ ...primary, padding: '7px 15px', fontSize: '12.5px', opacity: valide ? 0.6 : 1 }} disabled={valide} onClick={() => void valider(aEnvoyer)}>
                  {valide ? 'Enregistrement…' : `Tout valider (${aEnvoyer.length})`}
                </button>
              )}
            </div>
          </div>
          {erreurForms && <div style={{ fontSize: '12.5px', color: '#9B2C2C', lineHeight: 1.5, marginTop: 10 }}>Lecture impossible : {erreurForms}</div>}
          {!data && !erreurForms && <div style={{ fontSize: '12.5px', color: '#8A847C', marginTop: 10 }}>Lecture des formulaires chez Meta…</div>}
          {langueAChoisir > 0 && (
            <div style={{ fontSize: '12px', color: '#B4690E', lineHeight: 1.5, marginTop: 10 }}>
              {langueAChoisir} {pl(langueAChoisir, 'formulaire déclaré', 'formulaires déclarés')} en anglais chez Meta {pl(langueAChoisir, 'attend', 'attendent')} votre choix de langue sur {pl(langueAChoisir, 'sa ligne', 'leur ligne')} — « Tout valider » ne le fait pas à votre place.
            </div>
          )}
          {msgForms && <div style={{ fontSize: '12.5px', fontWeight: 500, color: msgForms.ok ? '#1A6629' : '#9B2C2C', marginTop: 10 }}>{msgForms.ok ? '✓ ' : '⚠ '}{msgForms.text}</div>}
          {data && lignes && (data.forms.length === 0 ? <div style={{ fontSize: '12.5px', color: '#8A847C', marginTop: 10 }}>Aucun formulaire sur la Page pour l'instant.</div> : (
            <div style={{ marginTop: 12, display: 'flex', flexDirection: 'column', gap: 12 }}>
              {lignes.aValider.length > 0 && (
                <div>
                  <div style={{ ...groupe, marginBottom: 6 }}>À valider · {lignes.aValider.length}</div>
                  <div style={{ border: '1px solid rgba(35,34,32,.1)', borderRadius: 10, overflow: 'hidden' }}>{lignes.aValider.map(ligneFormulaire)}</div>
                </div>
              )}
              {lignes.aValider.length === 0 && lignes.valides.length > 0 && (
                <div style={{ fontSize: '12.5px', color: '#1A6629' }}>✓ Tous les formulaires actifs sont validés.</div>
              )}
              {/* Validés et archivés repliés : la liste ne montre d'office que
                  ce qui attend un geste. */}
              {lignes.valides.length > 0 && (
                <details>
                  <summary style={{ ...groupe, cursor: 'pointer', marginBottom: 6 }}>Validés · {lignes.valides.length}</summary>
                  <div style={{ border: '1px solid rgba(35,34,32,.1)', borderRadius: 10, overflow: 'hidden' }}>{lignes.valides.map(ligneFormulaire)}</div>
                </details>
              )}
              {lignes.archives.length > 0 && (
                <details>
                  <summary style={{ ...groupe, cursor: 'pointer', marginBottom: 6 }}>
                    Archivés ou supprimés chez Meta · {lignes.archives.length}
                    {(() => { const n = lignes.archives.filter(aValiderEnregistre).length; return n ? <span style={{ textTransform: 'none', letterSpacing: 0, fontWeight: 500 }}> — {n} à valider, hors « Tout valider » : ils ne reçoivent plus de leads</span> : null })()}
                  </summary>
                  <div style={{ border: '1px solid rgba(35,34,32,.1)', borderRadius: 10, overflow: 'hidden' }}>{lignes.archives.map(ligneFormulaire)}</div>
                </details>
              )}
            </div>
          ))}
        </div>
      )}

      {/* ---------- Derniers leads reçus ---------- */}
      <div style={card}>
        <div style={{ display: 'flex', alignItems: 'flex-start', gap: 12, flexWrap: 'wrap', marginBottom: 10 }}>
          <div style={{ flex: '1 1 320px', minWidth: 0 }}>
            <h2 style={titre}>Derniers leads reçus</h2>
            <p style={sousTitre}>Les 200 plus récents. Un clic sur une ligne ouvre la fiche du candidat.</p>
          </div>
          <button type="button" style={{ ...mini, flex: '0 0 auto' }} onClick={rechargerJournal}>Actualiser</button>
        </div>
        <div style={{ display: 'flex', alignItems: 'center', gap: 7, flexWrap: 'wrap', marginBottom: 10 }}>
          {([
            ['tous', 'Tous', tous.length, 'Tous les leads du journal.'],
            ['rappeler', 'À rappeler — sans e-mail', nRappeler, "Pas d'adresse valide, donc pas de fiche : le téléphone est le seul moyen de les joindre."],
            ['erreurs', 'Erreurs', nErreurs, 'Retentés au prochain rattrapage ; la raison est sur la ligne.'],
          ] as const).map(([k, lbl, n, aide]) => (
            <button key={k} onClick={() => setFiltre(k)} title={aide}
              style={{ display: 'inline-flex', alignItems: 'center', gap: 7, border: '1px solid ' + (filtre === k ? ACCENT : 'rgba(35,34,32,.16)'), background: filtre === k ? ACCENT : '#fff', color: filtre === k ? '#fff' : '#5C5950', borderRadius: 999, padding: '6px 13px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
              {lbl}
              <span style={{ fontSize: '11px', fontWeight: 700, background: filtre === k ? 'rgba(255,255,255,.22)' : k !== 'tous' && n > 0 ? '#FBEEEF' : '#F1ECE4', color: filtre === k ? '#fff' : k !== 'tous' && n > 0 ? '#9B2C2C' : '#8A847C', borderRadius: 999, padding: '1px 7px' }}>{n}</span>
            </button>
          ))}
        </div>
        {journal === null ? <div style={{ fontSize: '12.5px', color: '#8A847C' }}>Chargement…</div>
          : affiches.length === 0 ? <div style={{ fontSize: '12.5px', color: '#8A847C' }}>{filtre === 'tous' ? "Aucun lead reçu pour l'instant." : 'Aucun lead dans ce filtre.'}</div>
          : (
            <div style={{ border: '1px solid rgba(35,34,32,.1)', borderRadius: 10, overflow: 'hidden' }}>
              {affiches.map((l) => {
                const st = META_STATUT[l.status] ?? [l.status, '#F1ECE4', '#5C5950']
                const sansEmail = l.status === 'sans_email'
                const fiche = l.fiche ?? null
                const ouvrir = fiche && l.email ? () => onOuvrirFiche(l.email) : null
                const plateforme = /insta/i.test(l.platform) ? 'Instagram' : /face|fb/i.test(l.platform) ? 'Facebook' : l.platform
                return (
                  <div key={l.id} className="crm-lrow" role={ouvrir ? 'button' : undefined} tabIndex={ouvrir ? 0 : undefined}
                    title={ouvrir ? `Ouvrir la fiche de ${fiche!.name}` : undefined}
                    onClick={ouvrir ?? undefined}
                    onKeyDown={ouvrir ? (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); ouvrir() } } : undefined}
                    style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '9px 12px', borderBottom: '1px solid rgba(35,34,32,.05)', fontSize: '12px', cursor: ouvrir ? 'pointer' : 'default', background: '#fff' }}
                    onMouseEnter={ouvrir ? (e) => { e.currentTarget.style.background = '#FBF8F3' } : undefined}
                    onMouseLeave={ouvrir ? (e) => { e.currentTarget.style.background = '#fff' } : undefined}>
                    <span title={[l.createdTime ? `Rempli le ${quand(l.createdTime)}` : '', `reçu le ${quand(l.receivedAt)}`].filter(Boolean).join(' · ')}
                      style={{ flex: '0 0 auto', width: 84, whiteSpace: 'nowrap', color: '#8A847C', fontVariantNumeric: 'tabular-nums' }}>{quand(l.createdTime || l.receivedAt)}</span>
                    <span className="crm-lrow-qui" style={{ flex: '1 1 0', minWidth: 0 }}>
                      <span style={{ display: 'block', fontWeight: 600, color: '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{l.name || l.email || l.phone || `lead ${l.id}`}</span>
                      {(l.email && l.name) || l.via === 'rattrapage' ? (
                        <span style={{ display: 'block', color: '#8A847C', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                          {l.email && l.name ? l.email : null}
                          {l.via === 'rattrapage' && <span style={{ color: '#B8B2A8' }}>{l.email && l.name ? ' · ' : ''}récupéré au rattrapage</span>}
                        </span>
                      ) : null}
                      {/* Le numéro sur sa propre ligne : derrière l'e-mail, il
                          tombait dans les points de suspension. Sans e-mail, pas
                          de fiche : c'est le seul moyen de joindre ce lead — en gras. */}
                      {l.phone && l.phone !== l.name && (
                        <span style={{ display: 'block', whiteSpace: 'nowrap', color: sansEmail ? '#232220' : '#8A847C', fontWeight: sansEmail ? 700 : 400 }}>
                          📞 <a href={`tel:${l.phone}`} onClick={(e) => e.stopPropagation()} style={{ color: 'inherit' }}>{l.phone}</a>
                        </span>
                      )}
                      {(l.status === 'erreur' || sansEmail) && l.error && <span style={{ display: 'block', color: '#9B2C2C', lineHeight: 1.45 }}>{l.error}</span>}
                    </span>
                    {/* Colonnes de largeur fixe, rendues même vides : une ligne
                        en erreur (pas encore lue chez Meta) n'a ni plateforme ni
                        formulaire, et son statut doit rester dans l'alignement. */}
                    <span className="crm-lrow-cols" style={{ display: 'flex', alignItems: 'center', gap: 10, flex: '0 0 auto' }}>
                      {plateforme
                        ? <span style={pill(84, plateforme === 'Instagram' ? '#F6E8F1' : '#E8F0FB', plateforme === 'Instagram' ? '#8A2D6B' : '#1F4E8C')}>{plateforme}</span>
                        : <span style={vide(84)}>—</span>}
                      <span className="crm-hidecol" title={l.form || undefined} style={{ flex: '0 0 auto', width: 160, color: l.form ? '#5C5950' : '#CFC8BC', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{l.form || '—'}</span>
                      <span className="crm-hidecol" title={l.campaign ? `Campagne « ${l.campaign} »` : undefined} style={{ flex: '0 0 auto', width: 140, color: l.campaign ? '#5C5950' : '#CFC8BC', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{l.campaign || '—'}</span>
                      <span title={fiche ? `Fiche : ${fiche.name}${fiche.closed ? ' (dossier arrêté)' : ''}` : 'Aucune fiche pour cette adresse'}
                        style={{ flex: '0 0 auto', width: 140, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', color: !fiche ? '#CFC8BC' : fiche.closed ? '#8A847C' : '#232220', fontWeight: fiche && !fiche.closed ? 600 : 400 }}>
                        {fiche ? <>📍 {fiche.zone.trim() || 'En attente'}{fiche.closed ? <span style={{ fontWeight: 400 }}> · arrêté</span> : null}</> : '—'}
                      </span>
                    </span>
                    {/* Statut dans SA colonne de largeur fixe (règle d'interface). */}
                    <span className="crm-lrow-statut" style={pill(104, st[1], st[2])}>{st[0]}</span>
                  </div>
                )
              })}
            </div>
          )}
      </div>

      {/* ---------- Importer l'historique ---------- */}
      {configure && (
        <details style={{ ...card, padding: '14px 20px' }}>
          <summary style={{ cursor: 'pointer', fontSize: '14px', fontWeight: 600, color: '#232220' }}>Importer l'historique</summary>
          {/* APRÈS les formulaires : chaque fiche prend l'emplacement et la
              langue de son formulaire au moment de l'import. */}
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap', fontSize: '12.5px', color: '#5C5950', marginTop: 12 }}>
            Importer les leads des
            <select style={{ ...sel, width: 'auto' }} value={jours} onChange={(e) => setJours(Number(e.target.value))}>
              {[1, 3, 7, 30, 90].map((n) => <option key={n} value={n}>{n} dernier{n > 1 ? 's' : ''} jour{n > 1 ? 's' : ''}</option>)}
            </select>
            <button style={btn} disabled={importe} onClick={() => void importer()}>{importe ? 'Récupération…' : '↻ Importer'}</button>
            <label style={{ display: 'inline-flex', alignItems: 'center', gap: 6, cursor: 'pointer' }}>
              <input type="checkbox" checked={prevenir} onChange={(e) => setPrevenir(e.target.checked)} />
              Envoyer l'accusé et prévenir l'équipe
            </label>
          </div>
          <div style={{ fontSize: '11.5px', color: '#8A847C', margin: '6px 0 0', lineHeight: 1.5 }}>
            {prevenir
              ? "Chaque nouvelle fiche reçoit l'accusé de réception et l'équipe est prévenue, comme pour un lead en direct."
              : "Import silencieux : les fiches sont créées sans aucun e-mail (ni accusé au candidat, ni alerte à l'équipe), datées du jour où la personne a rempli le formulaire, avec une note qui dit qu'elles ont été importées."}
            {' '}Un lead déjà reçu n'est jamais recréé. Validez d'abord les formulaires : chaque fiche prend leur langue et leur emplacement. Un import complet d'au moins 3 jours démarre le rattrapage automatique (toutes les heures, sur trois jours), qui prévient, lui, comme un lead en direct.
          </div>
          {bilanImport && (
            <div style={{ marginTop: 12, fontSize: '12.5px', color: bilanImport.ok && !bilanImport.error ? (bilanImport.restants ? '#B4690E' : '#1A6629') : '#9B2C2C', lineHeight: 1.55 }}>
              {bilanImport.ok
                ? <>{bilanImport.formulaires} formulaire{(bilanImport.formulaires ?? 0) > 1 ? 's' : ''} lu{(bilanImport.formulaires ?? 0) > 1 ? 's' : ''}, {bilanImport.vus} lead{(bilanImport.vus ?? 0) > 1 ? 's' : ''} vu{(bilanImport.vus ?? 0) > 1 ? 's' : ''} : <b>{bilanImport.crees} fiche{(bilanImport.crees ?? 0) > 1 ? 's' : ''} créée{(bilanImport.crees ?? 0) > 1 ? 's' : ''}</b>, {bilanImport.existants} déjà suivi{(bilanImport.existants ?? 0) > 1 ? 's' : ''}, {bilanImport.deja} déjà traité{(bilanImport.deja ?? 0) > 1 ? 's' : ''}{bilanImport.sansEmail ? <>, <b>{bilanImport.sansEmail} sans e-mail</b> (à rappeler, voir la liste)</> : null}{bilanImport.erreurs ? <>, <b>{bilanImport.erreurs} en erreur</b> (voir la liste)</> : null}{bilanImport.restants ? <>, <b>{bilanImport.restants} pas encore examiné{bilanImport.restants > 1 ? 's' : ''}</b> (plafond de 150 fiches par passage) — relancez l'import pour les traiter</> : null}{bilanImport.silencieux ? <> — import silencieux : aucun e-mail n'est parti</> : null}.{bilanImport.error ? <> — {bilanImport.error}</> : null}</>
                : <>Récupération impossible : {bilanImport.error}</>}
            </div>
          )}
        </details>
      )}
    </div>
  )
}
