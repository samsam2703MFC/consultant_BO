/**
 * La recherche du rail (client, 6 nov. 2026 : « retravailler la barre de recherche, que je puisse retrouver n'importe
 * quel morceau de phrase ou titre dans l'entièreté du CRM »).
 *
 * · Tous les mots tapés, dans n'importe quel ordre, accents et majuscules ignorés.
 * · Le serveur (`GET /search`, `lib/recherche.php`) cherche dans les données : candidats, notes, e-mails et SMS,
 *   rendez-vous, rappels, réponses aux questionnaires, documents (leur TEXTE), modèles, étapes, questionnaires,
 *   emplacements, implantations, agences / contacts / biens, registre légal, newsletters, countdown, campagnes,
 *   fichiers, leads Meta, assistant expansion, formateurs. Chaque résultat porte un extrait et un lien.
 * · L'écran cherche lui-même dans les TITRES : les écrans du rail et les réglages des Paramètres (`ecrans`).
 * · Résultats groupés par sorte, mots surlignés ; ↑ ↓ pour choisir, Entrée pour ouvrir, Échap pour vider.
 */
import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { globalSearch, type SearchResult, type SearchType } from './api'

/** Un écran ou un réglage que l'écran cherche lui-même (titre + mots-clés). */
export type EcranCherchable = { titre: string; chemin: string; mots?: string; aller: () => void }

const GROUPES: { k: SearchType | 'ecran'; label: string }[] = [
  { k: 'ecran', label: 'Écrans et réglages' },
  { k: 'candidat', label: 'Candidats' },
  { k: 'note', label: 'Notes du fil' },
  { k: 'mail', label: 'E-mails et SMS' },
  { k: 'rdv', label: 'Rendez-vous' },
  { k: 'rappel', label: 'Rappels' },
  { k: 'reponse', label: 'Réponses aux questionnaires' },
  { k: 'lead', label: 'Leads Meta' },
  { k: 'document', label: 'Documents' },
  { k: 'modele', label: 'Modèles de documents' },
  { k: 'etape', label: 'Étapes du parcours' },
  { k: 'questionnaire', label: 'Questionnaires' },
  { k: 'emplacement', label: 'Emplacements' },
  { k: 'implantation', label: 'Dossiers d’implantation' },
  { k: 'agence', label: 'Agences, contacts et biens' },
  { k: 'expansion', label: 'Assistant expansion' },
  { k: 'legal', label: 'Registre légal' },
  { k: 'newsletter', label: 'Newsletters' },
  { k: 'countdown', label: 'Countdown' },
  { k: 'campagne', label: 'Campagnes' },
  { k: 'fichier', label: 'Fichiers' },
  { k: 'formateur', label: 'Formateurs' },
]

/** Minuscules sans accents, un caractère pour un caractère (les positions servent au surlignage). */
const SPECIAUX: Record<string, string> = { 'œ': 'o', 'æ': 'a', 'ß': 's', '’': "'", '‘': "'", '–': '-', '—': '-' }
function platChars(t: string): string[] {
  return Array.from(t).map((c) => {
    const l = c.toLowerCase()
    if (SPECIAUX[l]) return SPECIAUX[l]
    const d = l.normalize('NFD').replace(/[̀-ͯ]/g, '')
    return d ? Array.from(d)[0] : l
  })
}
const plat = (t: string) => platChars(t).join('')
const motsDe = (q: string) => plat(q.trim()).split(/\s+/).filter(Boolean).slice(0, 8)

/** Le texte avec les mots cherchés surlignés (accents ignorés). */
export function Surligne({ texte, mots }: { texte: string; mots: string[] }) {
  if (!texte || !mots.length) return <>{texte}</>
  const chars = Array.from(texte)
  const p = platChars(texte).join('')
  // repérer chaque occurrence (en points de code : p a autant de caractères que `chars`)
  const pc = Array.from(p)
  const marque = new Array(chars.length).fill(false)
  for (const m of mots) {
    const mc = Array.from(m)
    for (let i = 0; i + mc.length <= pc.length; i++) {
      let ok = true
      for (let j = 0; j < mc.length; j++) if (pc[i + j] !== mc[j]) { ok = false; break }
      if (ok) for (let j = 0; j < mc.length; j++) marque[i + j] = true
    }
  }
  const out: React.ReactNode[] = []
  let i = 0
  while (i < chars.length) {
    const m = marque[i]
    let j = i
    while (j < chars.length && marque[j] === m) j++
    const bout = chars.slice(i, j).join('')
    out.push(m ? <mark key={i} style={{ background: '#F6E7CE', color: 'inherit', borderRadius: 3, padding: '0 1px' }}>{bout}</mark> : bout)
    i = j
  }
  return <>{out}</>
}

type Ligne = { cle: string; groupe: SearchType | 'ecran'; titre: string; sous: string; extrait: string; ouvrir: () => void }

export default function RechercheGlobale({ ecrans, onResultat }: {
  ecrans: EcranCherchable[]
  /** Ouvre un résultat du serveur (fiche, écran, onglet). */
  onResultat: (r: SearchResult) => void
}) {
  const [q, setQ] = useState('')
  const [res, setRes] = useState<SearchResult[]>([])
  const [plus, setPlus] = useState<Record<string, boolean>>({})
  const [lecture, setLecture] = useState(false)
  const [actif, setActif] = useState(0)
  const [ouvert, setOuvert] = useState(false)
  const boite = useRef<HTMLDivElement>(null)
  const panneau = useRef<HTMLDivElement>(null)
  // Le panneau vit dans <body> : le rail coupe ce qui dépasse de ses 280 px.
  const [place, setPlace] = useState<{ left: number; top: number; width: number; maxH: number } | null>(null)
  const liste = useRef<HTMLDivElement>(null)
  const tour = useRef(0)

  const mots = useMemo(() => motsDe(q), [q])
  const assez = q.trim().length >= 2

  // Données : une requête après 250 ms sans frappe ; seule la DERNIÈRE réponse compte.
  useEffect(() => {
    if (!assez) { setRes([]); setPlus({}); setLecture(false); return }
    const n = ++tour.current
    setLecture(true)
    const t = setTimeout(() => {
      void globalSearch(q.trim()).then((d) => {
        if (n !== tour.current) return
        setRes(d.results); setPlus(d.plus); setLecture(false)
      })
    }, 250)
    return () => clearTimeout(t)
  }, [q, assez])

  // Écrans et réglages : tous les mots dans le titre, le chemin ou les mots-clés.
  const ecransTrouves = useMemo(() => {
    if (!assez) return []
    return ecrans.filter((e) => { const h = plat(`${e.titre} ${e.chemin} ${e.mots ?? ''}`); return mots.every((m) => h.includes(m)) }).slice(0, 8)
  }, [ecrans, mots, assez])

  const lignes: Ligne[] = useMemo(() => {
    const l: Ligne[] = ecransTrouves.map((e, i) => ({ cle: 'e' + i, groupe: 'ecran', titre: e.titre, sous: e.chemin, extrait: '', ouvrir: e.aller }))
    res.forEach((r, i) => l.push({ cle: 'r' + i, groupe: r.type, titre: r.title, sous: r.sub, extrait: r.extrait ?? '', ouvrir: () => onResultat(r) }))
    const rang = (g: string) => { const k = GROUPES.findIndex((x) => x.k === g); return k < 0 ? 99 : k }
    return l.sort((a, b) => rang(a.groupe) - rang(b.groupe))
  }, [ecransTrouves, res, onResultat])

  useEffect(() => { setActif(0) }, [lignes.length, q])
  useEffect(() => {
    const el = liste.current?.querySelector<HTMLElement>(`[data-i="${actif}"]`)
    el?.scrollIntoView({ block: 'nearest' })
  }, [actif])
  const montre = ouvert && assez
  useLayoutEffect(() => {
    if (!montre) return
    const caler = () => {
      const r = boite.current?.getBoundingClientRect()
      if (!r) return
      const vw = window.innerWidth
      const width = Math.min(640, vw - 24)
      const left = Math.max(12, Math.min(r.left, vw - width - 12))
      const top = r.bottom + 6
      setPlace({ left, top, width, maxH: Math.min(680, window.innerHeight - top - 16) })
    }
    caler()
    window.addEventListener('resize', caler)
    window.addEventListener('scroll', caler, true)
    return () => { window.removeEventListener('resize', caler); window.removeEventListener('scroll', caler, true) }
  }, [montre])
  // Un clic ailleurs ferme le panneau (la saisie reste).
  useEffect(() => {
    if (!ouvert) return
    const f = (e: MouseEvent) => {
      const t = e.target as Node
      if (boite.current?.contains(t) || panneau.current?.contains(t)) return
      setOuvert(false)
    }
    document.addEventListener('mousedown', f)
    return () => document.removeEventListener('mousedown', f)
  }, [ouvert])

  const choisir = (l: Ligne) => { setOuvert(false); setQ(''); setRes([]); l.ouvrir() }
  const onKey = (e: React.KeyboardEvent<HTMLInputElement>) => {
    if (e.key === 'ArrowDown') { e.preventDefault(); setOuvert(true); setActif((a) => Math.min(a + 1, Math.max(0, lignes.length - 1))) }
    else if (e.key === 'ArrowUp') { e.preventDefault(); setActif((a) => Math.max(a - 1, 0)) }
    else if (e.key === 'Enter') { const l = lignes[actif]; if (l) { e.preventDefault(); choisir(l) } }
    else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); if (q) setQ(''); else (e.target as HTMLInputElement).blur(); setOuvert(false) }
  }

  let dernier = ''
  return (
    <div ref={boite} style={{ position: 'relative' }}>
      <input value={q} onChange={(e) => { setQ(e.target.value); setOuvert(true) }} onFocus={() => setOuvert(true)} onKeyDown={onKey}
        placeholder="🔎 Rechercher…" aria-label="Rechercher dans tout le CRM" role="combobox" aria-expanded={montre} aria-controls="crm-recherche-liste"
        title="Un nom, un mot, un morceau de phrase : candidats, notes, e-mails, documents, modèles, emplacements, agences, réglages… — Ctrl+K pour la barre de commande" />
      {montre && place && createPortal(
        <div ref={panneau} className="crm-rech" style={{ position: 'fixed', top: place.top, left: place.left, width: place.width, maxHeight: place.maxH, background: '#fff', border: '1px solid #E6E0D8', borderRadius: 12, boxShadow: '0 12px 32px rgba(34,34,34,.14)', zIndex: 235, display: 'flex', flexDirection: 'column', fontFamily: "'Gotham UI',-apple-system,system-ui,sans-serif" }}>
          <div style={{ padding: '8px 14px', fontSize: 12, color: '#7A736A', borderBottom: '1px solid rgba(34,34,34,.06)', display: 'flex', gap: 8, alignItems: 'center' }}>
            <span style={{ flex: 1, minWidth: 0 }}>{lecture ? 'Recherche…' : `${lignes.length} résultat${lignes.length > 1 ? 's' : ''}`}</span>
            <span style={{ flex: '0 0 auto', color: '#B8B2A8' }}>↑ ↓ · Entrée · Échap</span>
          </div>
          <div ref={liste} id="crm-recherche-liste" role="listbox" style={{ overflowY: 'auto', padding: '4px 6px 8px' }}>
            {!lecture && lignes.length === 0 && <div style={{ padding: '12px 10px', fontSize: 13, color: '#7A736A' }}>Rien pour « {q.trim()} ».</div>}
            {lignes.map((l, i) => {
              const tete = l.groupe !== dernier
              dernier = l.groupe
              const g = GROUPES.find((x) => x.k === l.groupe)
              return (
                <div key={l.cle}>
                  {tete && (
                    <div style={{ padding: '10px 10px 4px', fontSize: 10, letterSpacing: '.06em', textTransform: 'uppercase', color: '#7A736A' }}>
                      {g?.label ?? l.groupe}{plus[l.groupe] ? ' · les premiers' : ''}
                    </div>
                  )}
                  <button type="button" data-i={i} role="option" aria-selected={i === actif} onMouseEnter={() => setActif(i)} onClick={() => choisir(l)}
                    style={{ width: '100%', textAlign: 'left', display: 'block', border: 'none', borderRadius: 8, padding: '7px 10px', cursor: 'pointer', fontFamily: 'inherit', background: i === actif ? '#F6EDEE' : 'transparent' }}>
                    <span style={{ display: 'block', fontSize: 13.5, color: '#1C1A17', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}><Surligne texte={l.titre} mots={mots} /></span>
                    {l.sous && <span style={{ display: 'block', fontSize: 11.5, color: '#7A736A', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}><Surligne texte={l.sous} mots={mots} /></span>}
                    {l.extrait && <span style={{ fontSize: 12, color: '#5C5852', marginTop: 2, lineHeight: 1.4, overflow: 'hidden', display: '-webkit-box', WebkitLineClamp: 2, WebkitBoxOrient: 'vertical' } as React.CSSProperties}><Surligne texte={l.extrait} mots={mots} /></span>}
                  </button>
                </div>
              )
            })}
          </div>
        </div>,
        document.body,
      )}
    </div>
  )
}
